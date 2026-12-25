<?php

namespace LiturgicalCalendar\Api\Handlers;

use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\InvalidValue;
use LiturgicalCalendar\Api\Enum\ChangeOperation;
use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Services\CalendarMetadataProvider;
use LiturgicalCalendar\Api\Handlers\Auth\ClientIpTrait;
use LiturgicalCalendar\Api\Handlers\Concerns\ResolvesOutboxTooling;
use LiturgicalCalendar\Api\Handlers\Concerns\WritesSourceData;
use LiturgicalCalendar\Api\Repositories\OutboxRepository;
use LiturgicalCalendar\Api\Services\ChangeResource;
use LiturgicalCalendar\Api\Services\OpenFgaClient;
use LiturgicalCalendar\Api\Services\RiteScopedObjectId;
use LiturgicalCalendar\Api\Services\SupportedLocales;
use LiturgicalCalendar\Api\Services\Locale\LocaleReadinessChecker;
use LiturgicalCalendar\Api\Services\Outbox\OutboxProcessor;
use LiturgicalCalendar\Api\Services\WiderRegionMembershipSync;
use LiturgicalCalendar\Api\JsonFormatter;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use Monolog\Logger;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\StatusCode;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Enum\PathCategory;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Http\Enum\AcceptabilityLevel;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\ResourceConflictException;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Http\Negotiator;
use LiturgicalCalendar\Api\Models\CatholicDiocesesLatinRite\CatholicDiocesesMap;
use LiturgicalCalendar\Api\Models\Metadata\MetadataCalendars;
use LiturgicalCalendar\Api\Models\Metadata\MetadataDiocesanCalendarItem;
use LiturgicalCalendar\Api\Models\Metadata\MetadataNationalCalendarItem;
use LiturgicalCalendar\Api\Models\Calendar\Rite\RiteProfileFactory;
use LiturgicalCalendar\Api\Models\Metadata\MetadataWiderRegionItem;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanData;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\NationalData;
use LiturgicalCalendar\Api\Models\RegionalData\WiderRegionData\WiderRegionData;
use LiturgicalCalendar\Api\Models\RegionalData\WiderRegionId;
use LiturgicalCalendar\Api\Models\RegionalData\WiderRegionLabels;
use LiturgicalCalendar\Api\Params\RegionalDataParams;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Utilities;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Nyholm\Psr7\Stream;

/**
 * Handles the `/data` path of the API
 *
 * This is the path that handles source data for national and diocesan calendars.
 * The source data for these calendars can be created (PUT), or updated (PATCH),
 * or retrieved (GET), or deleted (DELETE).
 *
 * @phpstan-import-type LitCalItemObject from \LiturgicalCalendar\Api\Models\LitCalItem
 * @phpstan-import-type DiocesanLitCalItemObject from \LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItem
 * @phpstan-import-type NationalCalendarDataObject from \LiturgicalCalendar\Api\Models\RegionalData\NationalData\NationalData
 * @phpstan-import-type DiocesanCalendarDataObject from \LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanData
 * @phpstan-import-type WiderRegionCalendarDataObject from \LiturgicalCalendar\Api\Models\RegionalData\WiderRegionData\WiderRegionData
 * @phpstan-import-type LitCalItemCreateNewFixedObject from \LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed
 * @phpstan-import-type LitCalItemCreateNewMobileObject from \LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile
 */
final class RegionalDataHandler extends AbstractHandler
{
    use ClientIpTrait;
    use ResolvesOutboxTooling;
    use WritesSourceData;

    private readonly MetadataCalendars $CalendarsMetadata;

    /**
     * The rite selected by the optional leading rite segment on `/data`.
     *
     * Only the diocesan tier exists under more than one rite; `RegionalDataParams::validateRiteCompatibility()`
     * rejects a national or wider-region request under a non-Roman rite before any path is built.
     */
    private readonly Rite $rite;
    private RegionalDataParams $params;
    private Logger $auditLogger;
    private string $clientIp = 'unknown';

    /** @param string[] $requestPathParams */
    /**
     * @param string[] $requestPathParams
     * @param Rite     $rite The rite selected by the optional leading `/data` rite segment.
     */
    public function __construct(array $requestPathParams = [], Rite $rite = Rite::ROMAN)
    {
        parent::__construct($requestPathParams);
        $this->rite = $rite;
        // Allow credentials for cross-origin cookie requests (required for authenticated PUT/PATCH/DELETE)
        $this->allowCredentials = true;
        // Build the calendars metadata index in-process from local source data
        // (single source of truth) instead of looping back through GET /calendars.
        $this->CalendarsMetadata = CalendarMetadataProvider::create();
        // Initialize the list of available locales
        LitLocale::init();
        // Initialize audit logger for write operations
        $this->auditLogger = LoggerFactory::create('audit', null, 90, false, true, false);
    }

    /**
     * Handle the request method.
     *
     * Depending on the request method, it will call the appropriate class method to handle the request.
     */
    private function handleRequestMethod(RequestMethod $method, ResponseInterface $response): ResponseInterface
    {
        switch ($method) {
            case RequestMethod::GET:
                // no break (intentional fallthrough)
            case RequestMethod::POST:
                if (null !== $this->params->i18nRequest) {
                    // If a simple i18n data request was made, retrieve the i18n data
                    return $this->getI18nData($response);
                } else {
                    // Else retrieve the calendar data
                    return $this->getCalendar($response);
                }
                // no break (always terminates)
            case RequestMethod::PUT:
                return $this->createCalendar($response);
                // no break (always terminates)
            case RequestMethod::PATCH:
                return $this->updateCalendar($response);
                // no break (always terminates)
            case RequestMethod::DELETE:
                return $this->deleteCalendar($response);
                // no break (always terminates)
            default:
                throw new MethodNotAllowedException();
        }
    }

    /**
     * Handle GET and POST requests for i18n data.
     *
     * The request params should include the following values:
     * - `category`: the category of regional data to retrieve (DIOCESANCALENDAR, WIDERREGIONCALENDAR or NATIONALCALENDAR)
     * - `key`: the ID of the regional calendar to retrieve i18n data for
     * - `i18nRequest`: the locale to retrieve the i18n data for
     *
     * The method will return the i18n data for the requested calendar in the requested locale.
     * If the requested resource exists, it will be returned as JSON.
     * If the resource does not exist, a 404 error will be returned.
     */
    private function getI18nData(ResponseInterface $response): ResponseInterface
    {
        $i18nDataFile = null;
        switch ($this->params->category) {
            case PathCategory::DIOCESE:
                $dioceseEntry = array_find($this->CalendarsMetadata->diocesan_calendars, function ($el) {
                    return $el->calendar_id === $this->params->key;
                });
                if (null === $dioceseEntry) {
                    $description = "The requested resource {$this->params->key} was not found in the index";
                    throw new NotFoundException($description);
                }
                $i18nDataFile = strtr(JsonData::diocesanCalendarI18nFileFor($this->rite)->path(), [
                    '{nation}'  => $dioceseEntry->nation,
                    '{diocese}' => $this->params->key,
                    '{locale}'  => $this->params->i18nRequest
                ]);
                break;
            case PathCategory::WIDERREGION:
                $i18nDataFile = strtr(JsonData::WIDER_REGION_I18N_FILE->path(), [
                    '{wider_region}' => $this->params->key,
                    '{locale}'       => $this->params->i18nRequest
                ]);
                break;
            case PathCategory::NATION:
                $i18nDataFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), [
                    '{nation}' => $this->params->key,
                    '{locale}' => $this->params->i18nRequest
                ]);
                break;
        }
        if (file_exists($i18nDataFile)) {
            $i18nDataFileContents = Utilities::rawContentsFromFile($i18nDataFile);
            if ($response->getHeaderLine('Content-Type') === AcceptHeader::JSON->value) {
                return $response
                    ->withStatus(StatusCode::OK->value, StatusCode::OK->reason())
                    ->withBody(Stream::create($i18nDataFileContents));
            } else {
                /** @var array<string,string> $responseObj */
                $responseObj = json_decode($i18nDataFileContents, true, 512, JSON_THROW_ON_ERROR);
                return $this->encodeResponseBody($response, $responseObj);
            }
        } else {
            $description = "The requested resource {$i18nDataFile} was not found";
            throw new NotFoundException($description);
        }
    }

    /**
     * Handle GET and POST requests to retrieve a Regional Calendar data resource.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::handleRequestMethod()}.
     *
     * The `category` parameter is required and must be a valid case from the `PathCategory` enum.
     *
     * The `key` parameter is required and must be a valid key for the requested category.
     *
     * The `locale` parameter is optional.
     * If present, it must be a valid locale listed in the metadata of the requested calendar.
     * If not present, the first valid locale for the requested category will be used.
     *
     * If the requested resource exists, it will be returned as JSON.
     * If the resource does not exist, a 404 error will be returned.
     * If the `category` or `locale` parameters are invalid, a 400 error will be returned.
     */
    private function getCalendar(ResponseInterface $response): ResponseInterface
    {
        $calendarDataFile = null;
        $dioceseEntry     = null;
        switch ($this->params->category) {
            case PathCategory::DIOCESE:
                $dioceseEntry = array_find($this->CalendarsMetadata->diocesan_calendars, function ($el) {
                    return $el->calendar_id === $this->params->key;
                });
                if (null === $dioceseEntry) {
                    $description = "The requested resource {$this->params->key} was not found in the index";
                    throw new NotFoundException($description);
                }

                $calendarDataFile = strtr(JsonData::diocesanCalendarFileFor($this->rite)->path(), [
                    '{nation}'       => $dioceseEntry->nation,
                    '{diocese}'      => $this->params->key,
                    '{diocese_name}' => $dioceseEntry->diocese
                ]);
                break;
            case PathCategory::WIDERREGION:
                $calendarDataFile = strtr(JsonData::WIDER_REGION_FILE->path(), [
                    '{wider_region}' => $this->params->key
                ]);
                break;
            case PathCategory::NATION:
                $calendarDataFile = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), [
                    '{nation}' => $this->params->key
                ]);
                break;
        }

        if (file_exists($calendarDataFile)) {
            /** @var NationalCalendarDataObject|DiocesanCalendarDataObject|WiderRegionCalendarDataObject $CalendarData */
            $CalendarData = Utilities::jsonFileToObject($calendarDataFile);

            // If a locale was not requested, use the first valid locale for the current requested calendar data
            // Else if a locale was requested, make sure it is a valid locale for the current requested calendar data
            if (null === $this->params->locale) {
                $this->params->locale = $CalendarData->metadata->locales[0];
            } elseif (false === in_array($this->params->locale, $CalendarData->metadata->locales, true)) {
                $description = "Invalid value `{$this->params->locale}` for param `locale`. Valid values for current requested Wider region calendar data `{$this->params->key}` are: "
                        . implode(', ', $CalendarData->metadata->locales);
                throw new ValidationException($description);
            }

            // Based on the locale requested, retrieve the appropriate locale data
            switch ($this->params->category) {
                case PathCategory::DIOCESE:
                    /** @var MetadataDiocesanCalendarItem $dioceseEntry */
                    $CalendarDataI18nFile = strtr(JsonData::diocesanCalendarI18nFileFor($this->rite)->path(), [
                        '{nation}'  => $dioceseEntry->nation,
                        '{diocese}' => $this->params->key,
                        '{locale}'  => $this->params->locale
                    ]);
                    break;
                case PathCategory::WIDERREGION:
                    $CalendarDataI18nFile = strtr(JsonData::WIDER_REGION_I18N_FILE->path(), [
                        '{wider_region}' => $this->params->key,
                        '{locale}'       => $this->params->locale
                    ]);
                    break;
                case PathCategory::NATION:
                    $CalendarDataI18nFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), [
                        '{nation}' => $this->params->key,
                        '{locale}' => $this->params->locale
                    ]);
                    break;
                default:
                    $CalendarDataI18nFile = null;
            }

            if (null !== $CalendarDataI18nFile) {
                $localeData = Utilities::jsonFileToObject($CalendarDataI18nFile);
                /** @var array<LitCalItemObject|DiocesanLitCalItemObject> $litCalItems */
                $litCalItems = $CalendarData->litcal;
                foreach ($litCalItems as $litCalItem) {
                    /** @var LitCalItemCreateNewFixedObject|LitCalItemCreateNewMobileObject $liturgicalEvent */
                    $liturgicalEvent = $litCalItem->liturgical_event;
                    // A national makePatron row may take its name from a key of its own (`name_key`), so
                    // that two rows for one event can carry different names in different years.
                    /** @var string $nameKey */
                    $nameKey = property_exists($liturgicalEvent, 'name_key') && is_string($liturgicalEvent->name_key)
                        ? $liturgicalEvent->name_key
                        : $liturgicalEvent->event_key;
                    if (property_exists($localeData, $nameKey)) {
                        $liturgicalEvent->name = $localeData->{$nameKey};
                    }
                }
            } else {
                $description = "Requested file {$CalendarDataI18nFile} does not exist";
                throw new NotFoundException($description);
            }

            // Transition (#1005): today's frontend reads a nation's region from `metadata.wider_region`. Emit it
            // beside the list while the nation declares exactly one region; the stored file is not changed.
            if (
                $this->params->category === PathCategory::NATION
                && is_array($CalendarData->metadata->wider_regions ?? null)
                && count($CalendarData->metadata->wider_regions) === 1
            ) {
                $CalendarData->metadata->wider_region = $CalendarData->metadata->wider_regions[0];
            }

            return $this->encodeResponseBody($response, $CalendarData);
        } else {
            $description = "Requested file {$calendarDataFile} does not exist";
            throw new NotFoundException($description);
        }
    }

    /**
     * Handle PUT requests to create a diocesan calendar data resource.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::createCalendar()}.
     *
     * The diocesan calendar data resource is created in the rite's diocesan tree
     * ({@see \LiturgicalCalendar\Api\Enum\JsonData::diocesanCalendarsFolderFor()}).
     *
     * This method ensures the necessary directories for storing diocesan calendar data are created.
     * It processes the internationalization (i18n) data provided in the payload, saving it to the appropriate
     * locale-specific files within the diocesan calendar directory structure.
     *
     * After processing and saving the i18n data, it removes it from the payload and writes the diocesan
     * calendar data to a JSON file named after the diocese, within a folder named after the diocese identifier,
     * within a folder named after the nation identifier.
     *
     * If the resource to create is not writable or the write was not successful,
     * a 503 Service Unavailable response is sent.
     *
     * On success, a 201 Created response is sent containing a success message.
     */
    private function createDiocesanCalendar(ResponseInterface $response): ResponseInterface
    {
        $payload    = $this->params->payload;
        $rawPayload = $this->params->rawPayload;
        if (false === $payload instanceof DiocesanData) {
            throw new UnprocessableContentException('Payload is not an instance of DiocesanData');
        }
        $this->assertPayloadRiteIsTheRoutesRite($payload);

        // Before creating a diocesan calendar, we verify that the diocese_id is a valid diocese identifier
        //  from our JSON database of Catholic dioceses of Latin Rite
        $diocese_id                = $payload->metadata->diocese_id;
        $nation                    = $payload->metadata->nation;
        $diocese_name              = $payload->metadata->diocese_name;
        $rawDiocesesCollection     = Utilities::jsonFileToObject(JsonData::CATHOLIC_DIOCESES_LATIN_RITE->path());
        $catholicDiocesesLatinRite = CatholicDiocesesMap::fromObject($rawDiocesesCollection);

        // Verify that the country ISO is valid
        if (false === $catholicDiocesesLatinRite->hasKey($nation)) {
            $description = "Invalid nation identifier $nation. Valid identifiers are: " . implode(', ', $catholicDiocesesLatinRite->getKeys());
            throw new UnprocessableContentException($description);
        }

        // Verify that the diocese identifier is valid for the given country ISO
        if (false === $catholicDiocesesLatinRite->isValidDioceseIdForCountry($nation, $diocese_id)) {
            $description = "Invalid diocese identifier: $diocese_id for diocese $diocese_name in nation $nation. Valid identifiers are: " . implode(', ', $catholicDiocesesLatinRite->getValidDioceseIdsForCountry($nation));
            throw new UnprocessableContentException($description);
        }

        // A diocesan calendar inherits from its national calendar, so it cannot be created before
        // that exists (#993). Only the Roman rite has a national tier.
        if ($payload->metadata->rite === Rite::ROMAN && false === in_array($nation, $this->CalendarsMetadata->national_calendars_keys, true)) {
            throw new UnprocessableContentException(
                "Cannot create a diocesan calendar for {$diocese_name} ({$diocese_id}): it depends on the national calendar of {$nation}, which does not exist yet. Create the national calendar first."
            );
        }

        // Write i18n files and capture locales for audit logging
        $i18nLocales = $this->writeI18nFiles(
            $rawPayload,
            JsonData::diocesanCalendarI18nFileFor($this->rite),
            ['{nation}' => $nation, '{diocese}' => $diocese_id]
        );

        $diocesanCalendarFile = strtr(
            JsonData::diocesanCalendarFileFor($this->rite)->path(),
            [
                '{nation}'       => $nation,
                '{diocese}'      => $diocese_id,
                '{diocese_name}' => $diocese_name
            ]
        );

        // Use raw payload for json_encode to preserve schema-compliant structure
        $calendarData = JsonFormatter::encode($rawPayload);
        $this->stageFile($diocesanCalendarFile, ChangeOperation::CREATE, $calendarData . PHP_EOL);
        $changeRequest = $this->commitStagedFiles(ChangeResource::diocesanCalendar($this->rite, $diocese_id));

        // Log successful creation
        $this->auditLogger->info('Diocesan calendar created', [
            'operation'    => 'PUT',
            'category'     => 'diocese',
            'diocese_id'   => $diocese_id,
            'diocese_name' => $diocese_name,
            'nation'       => $nation,
            'client_ip'    => $this->clientIp,
            'files'        => [
                'calendar' => $diocesanCalendarFile,
                'i18n'     => $i18nLocales
            ]
        ]);

        $responseObj          = new \stdClass();
        $responseObj->success = "Calendar data created for Diocese \"{$diocese_name}\" (Nation: \"{$nation}\")";
        $responseObj->data    = $rawPayload;
        foreach ($changeRequest as $key => $value) {
            $responseObj->{$key} = $value;
        }
        return $this->encodeResponseBody($response, $responseObj, StatusCode::CREATED);
    }

    /**
     * Handle PUT requests to create or update a national calendar data resource.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::createCalendar()}.
     *
     * The national calendar data resource is created in the `jsondata/sourcedata/rite/roman/calendars/nations/` directory.
     *
     * This method ensures the necessary directories for storing national calendar data are created.
     * It processes the internationalization (i18n) data provided in the payload, saving it to the appropriate
     * locale-specific files within the national calendar directory structure.
     *
     * After processing and saving the i18n data, it removes it from the payload and writes the national
     * calendar data to a JSON file named after the nation identifier.
     *
     * On successful creation of the national calendar data,
     * a 201 Created response is sent containing a success message.
     */
    private function createNationalCalendar(ResponseInterface $response): ResponseInterface
    {
        $payload    = $this->params->payload;
        $rawPayload = $this->params->rawPayload;
        if (false === $payload instanceof NationalData) {
            throw new UnprocessableContentException('Payload is not an instance of NationalData');
        }

        $nation = $payload->metadata->nation;

        // Write i18n files and capture locales for audit logging
        $i18nLocales = $this->writeI18nFiles(
            $rawPayload,
            JsonData::NATIONAL_CALENDAR_I18N_FILE,
            ['{nation}' => $nation]
        );

        $nationalCalendarFile = strtr(
            JsonData::NATIONAL_CALENDAR_FILE->path(),
            [
                '{nation}' => $nation
            ]
        );

        // Use raw payload for json_encode to preserve schema-compliant structure
        $calendarData = JsonFormatter::encode($rawPayload);
        $this->stageFile($nationalCalendarFile, ChangeOperation::CREATE, $calendarData . PHP_EOL);
        $changeRequest = $this->commitStagedFiles(ChangeResource::nationalCalendar($this->rite, $nation));

        // get the nation name in English from the two letter iso code
        $nationEnglish = \Locale::getDisplayRegion('-' . $nation, 'en');

        $membershipWarning = ( $changeRequest['disposition'] ?? null ) === 'applied'
            ? $this->syncWiderRegionMembershipAfterWrite($nation, [], $payload->metadata->wider_regions)
            : null;

        // Log successful creation
        $this->auditLogger->info('National calendar created', [
            'operation'   => 'PUT',
            'category'    => 'nation',
            'nation'      => $nation,
            'nation_name' => $nationEnglish,
            'client_ip'   => $this->clientIp,
            'files'       => [
                'calendar' => $nationalCalendarFile,
                'i18n'     => $i18nLocales
            ]
        ]);

        $responseObj          = new \stdClass();
        $responseObj->success = "Calendar data created for Nation \"{$nationEnglish}\" (\"{$nation}\")";
        $warnings             = [];
        if ($payload->metadata->usedLegacyWiderRegion) {
            $warnings[] = '`metadata.wider_region` is deprecated: send `metadata.wider_regions`, a list of wider regions, most general first.';
        }
        if ($payload->metadata->usedLegacyWiderRegionName) {
            $warnings[] = 'Wider region names are deprecated: `metadata.wider_regions` now takes ids such as `europe`; the names sent were stored as ids.';
        }
        if (null !== $membershipWarning) {
            $warnings[] = $membershipWarning;
        }
        if ($warnings !== []) {
            $responseObj->warnings = $warnings;
        }
        $responseObj->data = $rawPayload;
        foreach ($changeRequest as $key => $value) {
            $responseObj->{$key} = $value;
        }
        return $this->encodeResponseBody($response, $responseObj, StatusCode::CREATED);
    }

    /**
     * {@see self::syncWiderRegionMembership()} for an applied PUT or PATCH, which by now has written the calendar.
     *
     * A failure here must not turn that completed write into a 500: the client would retry a write that already
     * happened (and a retried PUT would then conflict). So it is logged, the response says so, and the membership
     * is left for the reconcile to repair. Undoing the write instead would mean either a transaction spanning the
     * file write and the change-request database writes on a shared connection, or a new mechanism to restore
     * files already written; both are riskier than the failure they would guard against, which only a failed
     * outbox insert can cause (OpenFGA errors are retried inside the outbox itself).
     *
     * @param list<string> $before
     * @param list<string> $after
     * @return string|null A warning for the response, or null when the membership was recorded.
     */
    private function syncWiderRegionMembershipAfterWrite(string $nation, array $before, array $after): ?string
    {
        try {
            $this->syncWiderRegionMembership($nation, $before, $after);

            return null;
        } catch (\Throwable $e) {
            try {
                $this->auditLogger->error(
                    'Wider-region membership sync failed after an applied national calendar write; run the membership reconcile',
                    ['nation' => $nation, 'error' => $e->getMessage()]
                );
            } catch (\Throwable) {
                // Logging is best-effort too; never fail a completed write.
            }

            return 'The calendar was saved, but its wider region membership could not be recorded for access control; '
                . 'an operator must run `php scripts/seed-wider-region-membership.php --apply` to repair it.';
        }
    }

    /**
     * Enqueue a nation's membership diff and, when OpenFGA is configured, process it synchronously (#1005).
     *
     * Only for a write that was applied: a queued change request has changed nothing yet, and its membership is synced
     * by MergePollRunner once it merges.
     *
     * @param list<string> $before
     * @param list<string> $after
     */
    private function syncWiderRegionMembership(string $nation, array $before, array $after): void
    {
        $rows = WiderRegionMembershipSync::rowsFor($nation, $before, $after, WiderRegionMembershipSync::newEpisode());
        if ($rows === [] || !( OpenFgaClient::isConfigured() || $this->outboxRepository !== null )) {
            return;
        }

        $repo = $this->getOutboxRepository();
        $pdo  = OpenFgaClient::isConfigured() ? $this->getOutboxPdo() : null;
        if ($pdo !== null) {
            $pdo->beginTransaction();
        }
        try {
            $ids = $repo->insertBatch($rows);
            if ($pdo !== null) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($pdo !== null && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if (OpenFgaClient::isConfigured()) {
            $processor = new OutboxProcessor(new OutboxRepository($this->getOutboxPdo()), $this->getFgaClient());
            foreach ($ids as $id) {
                $processor->processSync($id);
            }
        }
    }

    /**
     * Handle PUT requests to create a wider region calendar data resource.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::createCalendar()}.
     *
     * The resource is created in the `jsondata/sourcedata/rite/roman/calendars/wider_regions/` directory.
     *
     * This method ensures the necessary directories for storing wider region calendar data are created.
     * It processes the internationalization (i18n) data provided in the payload, saving it to the appropriate
     * locale-specific files within the wider region calendar directory structure.
     *
     * After processing and saving the i18n data, it removes it from the payload and writes the wider region
     * calendar data to a JSON file named after the wider region identifier.
     *
     * On successful creation of the wider region calendar data,
     * a 201 Created response is sent containing a success message.
     */
    private function createWiderRegionCalendar(ResponseInterface $response): ResponseInterface
    {
        $payload    = $this->params->payload;
        $rawPayload = $this->params->rawPayload;
        if (false === $payload instanceof WiderRegionData) {
            $description = 'Payload is not an instance of WiderRegionData';
            throw new UnprocessableContentException($description);
        }

        $widerRegion = $payload->metadata->wider_region;

        // Write i18n files and capture locales for audit logging
        $i18nLocales = $this->writeI18nFiles(
            $rawPayload,
            JsonData::WIDER_REGION_I18N_FILE,
            ['{wider_region}' => $widerRegion]
        );

        $widerRegionFile = strtr(
            JsonData::WIDER_REGION_FILE->path(),
            [
                '{wider_region}' => $widerRegion
            ]
        );

        // Use raw payload for json_encode to preserve schema-compliant structure
        $calendarData = JsonFormatter::encode($rawPayload);
        $this->stageFile($widerRegionFile, ChangeOperation::CREATE, $calendarData . PHP_EOL);
        $changeRequest = $this->commitStagedFiles(ChangeResource::widerRegion($widerRegion));

        // Log successful creation
        $this->auditLogger->info('Wider region calendar created', [
            'operation'    => 'PUT',
            'category'     => 'wider_region',
            'wider_region' => $widerRegion,
            'client_ip'    => $this->clientIp,
            'files'        => [
                'calendar' => $widerRegionFile,
                'i18n'     => $i18nLocales
            ]
        ]);

        $responseObj          = new \stdClass();
        $responseObj->success = "Calendar data created for Wider Region \"{$widerRegion}\"";
        $responseObj->data    = $rawPayload;
        foreach ($changeRequest as $key => $value) {
            $responseObj->{$key} = $value;
        }
        return $this->encodeResponseBody($response, $responseObj, StatusCode::CREATED);
    }

    /**
     * Handle PUT requests to create a regional calendar data resource.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::handleRequestMethod()}.
     *
     * The resource is created in the `jsondata/sourcedata/rite/roman/calendars/` directory; if it already exists, a 409 Conflict is returned.
     *
     * If the payload is invalid, the response will be a JSON error response with a 422 Unprocessable Content status code.
     *
     * If the payload is valid according to the associated schema,
     * the resource creation will continue according to the calendar type.
     */
    private function createCalendar(ResponseInterface $response): ResponseInterface
    {
        switch ($this->params->category) {
            case PathCategory::DIOCESE:
                return $this->createDiocesanCalendar($response);
                // no break (always terminates)
            case PathCategory::NATION:
                return $this->createNationalCalendar($response);
                // no break (always terminates)
            case PathCategory::WIDERREGION:
                return $this->createWiderRegionCalendar($response);
                // no break (always terminates)
            default:
                throw new UnprocessableContentException('unknown calendar category');
        }
    }

    /**
     * Handle PATCH requests to create or update a national calendar data resource.
     *
     * It is private as it is called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::updateCalendar()}.
     *
     * The resource is updated in the `jsondata/sourcedata/rite/roman/calendars/nations/` directory.
     *
     * If the resource to update is not found in the national calendars index, the response will be a JSON error response with a status code of 404 Not Found.
     * If the resource to update is not writable or the write was not successful, the response will be a JSON error response with a status code of 503 Service Unavailable.
     *
     * If the update is successful, the response will be a JSON success response with a status code of 200 OK (creation is a separate operation: `PUT` answers 201 Created).
     */
    private function updateNationalCalendar(ResponseInterface $response): ResponseInterface
    {
        $payload    = $this->params->payload;
        $rawPayload = $this->params->rawPayload;
        if (false === $payload instanceof NationalData) {
            $description = 'Payload is not an instance of NationalData';
            throw new UnprocessableContentException($description);
        }

        $nationEntry = array_find($this->CalendarsMetadata->national_calendars, function ($item) {
            return $item->calendar_id === $this->params->key;
        });

        if (null === $nationEntry) {
            $description = "Cannot update unknown national calendar resource {$this->params->key}.";
            throw new NotFoundException($description);
        }

        // Update i18n files and clean up removed locales
        /** @var string $key Already validated to exist */
        $key         = $this->params->key;
        $i18nLocales = $this->updateI18nFiles(
            $rawPayload,
            JsonData::NATIONAL_CALENDAR_I18N_FILE,
            JsonData::NATIONAL_CALENDAR_I18N_FOLDER,
            ['{nation}' => $key],
            $payload->metadata->locales,
            "national calendar {$key}"
        );

        $calendarFile = strtr(
            JsonData::NATIONAL_CALENDAR_FILE->path(),
            [
                '{nation}' => $this->params->key
            ]
        );

        if (false === file_exists($calendarFile)) {
            $description = "Cannot update unknown national calendar resource {$this->params->key}, file {$calendarFile} does not exist.";
            throw new NotFoundException($description);
        }

        if (false === is_writable($calendarFile)) {
            $description = "Cannot update national calendar resource {$this->params->key}, file {$calendarFile} is not writable.";
            throw new ServiceUnavailableException($description);
        }

        $this->carryOverStoredSettingsHistory($rawPayload, $calendarFile);

        // Use raw payload for json_encode to preserve schema-compliant structure
        $calendarData = JsonFormatter::encode($rawPayload);
        $this->stageFile($calendarFile, ChangeOperation::UPDATE, $calendarData . PHP_EOL);
        $changeRequest = $this->commitStagedFiles(ChangeResource::nationalCalendar($this->rite, $key));

        $membershipWarning = ( $changeRequest['disposition'] ?? null ) === 'applied'
            ? $this->syncWiderRegionMembershipAfterWrite($key, $nationEntry->wider_regions, $payload->metadata->wider_regions)
            : null;

        // get the nation name in English from the two letter iso code
        $nationEnglish = \Locale::getDisplayRegion('-' . $this->params->key, 'en');

        // Log successful update
        $this->auditLogger->info('National calendar updated', [
            'operation'   => 'PATCH',
            'category'    => 'nation',
            'nation'      => $this->params->key,
            'nation_name' => $nationEnglish,
            'client_ip'   => $this->clientIp,
            'files'       => [
                'calendar' => $calendarFile,
                'i18n'     => $i18nLocales
            ]
        ]);

        $responseObj          = new \stdClass();
        $responseObj->success = "Calendar data updated for Nation \"{$nationEnglish}\" (\"{$this->params->key}\")";
        $warnings             = [];
        if ($payload->metadata->usedLegacyWiderRegion) {
            $warnings[] = '`metadata.wider_region` is deprecated: send `metadata.wider_regions`, a list of wider regions, most general first.';
        }
        if ($payload->metadata->usedLegacyWiderRegionName) {
            $warnings[] = 'Wider region names are deprecated: `metadata.wider_regions` now takes ids such as `europe`; the names sent were stored as ids.';
        }
        if (null !== $membershipWarning) {
            $warnings[] = $membershipWarning;
        }
        if ($warnings !== []) {
            $responseObj->warnings = $warnings;
        }
        $responseObj->data = $rawPayload;
        foreach ($changeRequest as $crKey => $crValue) {
            $responseObj->{$crKey} = $crValue;
        }
        return $this->encodeResponseBody($response, $responseObj, StatusCode::OK);
    }

    /**
     * Handle PATCH requests to update a wider region calendar data resource.
     *
     * It is private as it is called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::updateCalendar()}.
     *
     * The resource is updated in the `jsondata/sourcedata/wider_regions/` directory.
     *
     * If the resource to update is not found in the wider region calendars index, the response will be a JSON error response with a status code of 404 Not Found.
     * If the resource to update is not writable or the write was not successful, the response will be a JSON error response with a status code of 503 Service Unavailable.
     *
     * If the update is successful, the response will be a JSON success response with a status code of 200 OK (creation is a separate operation: `PUT` answers 201 Created).
     */
    private function updateWiderRegionCalendar(ResponseInterface $response): ResponseInterface
    {
        $payload    = $this->params->payload;
        $rawPayload = $this->params->rawPayload;
        if (false === $payload instanceof WiderRegionData) {
            $description = 'Payload is not an instance of WiderRegionData';
            throw new UnprocessableContentException($description);
        }

        $widerRegionEntry = array_find($this->CalendarsMetadata->wider_regions, function ($item) {
            return $item->name === $this->params->key;
        });

        if (null === $widerRegionEntry) {
            $description = "Cannot update unknown wider region calendar resource {$this->params->key}.";
            throw new NotFoundException($description);
        }

        // Update i18n files and clean up removed locales
        /** @var string $key Already validated to exist */
        $key         = $this->params->key;
        $i18nLocales = $this->updateI18nFiles(
            $rawPayload,
            JsonData::WIDER_REGION_I18N_FILE,
            JsonData::WIDER_REGION_I18N_FOLDER,
            ['{wider_region}' => $key],
            $payload->metadata->locales,
            "wider region calendar {$key}"
        );

        $widerRegionFile = strtr(
            JsonData::WIDER_REGION_FILE->path(),
            [
                '{wider_region}' => $this->params->key
            ]
        );

        if (false === file_exists($widerRegionFile)) {
            $description = "Cannot update wider region calendar resource for {$this->params->key} at {$widerRegionFile}, file does not exist.";
            throw new NotFoundException($description);
        }

        if (false === is_writable($widerRegionFile)) {
            $description = "Cannot update wider region calendar resource for {$this->params->key} at {$widerRegionFile}, file is not writable.";
            throw new ServiceUnavailableException($description);
        }

        self::carryOverStoredLabels($rawPayload, $widerRegionFile, $payload->metadata->locales);

        // Use raw payload for json_encode to preserve schema-compliant structure
        $calendarData = JsonFormatter::encode($rawPayload);
        $this->stageFile($widerRegionFile, ChangeOperation::UPDATE, $calendarData . PHP_EOL);
        $changeRequest = $this->commitStagedFiles(ChangeResource::widerRegion($key));

        // Log successful update
        $this->auditLogger->info('Wider region calendar updated', [
            'operation'    => 'PATCH',
            'category'     => 'wider_region',
            'wider_region' => $this->params->key,
            'client_ip'    => $this->clientIp,
            'files'        => [
                'calendar' => $widerRegionFile,
                'i18n'     => $i18nLocales
            ]
        ]);

        $responseObj          = new \stdClass();
        $responseObj->success = "Calendar data updated for Wider Region \"{$this->params->key}\"";
        $responseObj->data    = $rawPayload;
        foreach ($changeRequest as $crKey => $crValue) {
            $responseObj->{$crKey} = $crValue;
        }
        return $this->encodeResponseBody($response, $responseObj, StatusCode::OK);
    }

    /**
     * Handle `PUT /data/widerregion/{region}/{locale}`: create or replace one locale's
     * translations of a wider region.
     *
     * The write twin of the GET on the same path. It exists so that a national calendar
     * editor can maintain their own nation's translations of a wider region — `en_CA`
     * and `fr_CA` of the Americas for Canada — without holding rights on the region
     * itself; the authorization is `OpenFgaAuthorizationMiddleware::forWiderRegionLocale()`.
     * So it touches nothing else: the region's events are not writable here, and a
     * locale can be added but never removed (that stays with the region's own PATCH).
     *
     * The body is the same map the GET returns: every event key of the region to its
     * name in this locale. A locale the region does not list yet is added to its
     * `metadata.locales`, and its translation file is created.
     */
    private function putWiderRegionLocale(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        // This path returns before RegionalDataParams, whose validateRiteCompatibility()
        // is where every other wider region request is held to the Roman rite.
        if ($this->rite !== Rite::ROMAN) {
            throw new ValidationException(
                "The {$this->rite->value} rite has no wider regions; wider regions are a layer over national calendars, which exist only in the Roman rite."
            );
        }

        $region = $this->requestPathParams[1];
        $locale = $this->requestPathParams[2];

        $widerRegionEntry = array_find($this->CalendarsMetadata->wider_regions, fn ($item) => $item->name === $region);
        if (null === $widerRegionEntry) {
            throw new NotFoundException("Cannot update unknown wider region calendar resource {$region}.");
        }

        $nation = \Locale::getRegion($locale);
        if (false === LitLocale::isValid($locale) || !is_string($nation) || preg_match('/^[A-Z]{2}$/', $nation) !== 1) {
            throw new ValidationException(
                "Invalid locale {$locale}: a wider region's translations are per nation, so the locale must name a language and a nation, e.g. es_VE."
            );
        }

        $widerRegionFile = strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => $region]);
        if (false === file_exists($widerRegionFile)) {
            throw new NotFoundException("Cannot update wider region calendar resource for {$region} at {$widerRegionFile}, file does not exist.");
        }
        // Rebuilt below when the locale is new, so a change of this submitter's that is
        // still awaiting review must be what it is rebuilt from, not the file on disk.
        $widerRegionData = json_decode(
            $this->unpublishedSourceContent($widerRegionFile) ?? Utilities::rawContentsFromFile($widerRegionFile),
            false,
            512,
            JSON_THROW_ON_ERROR
        );
        if (
            !$widerRegionData instanceof \stdClass
            || !isset($widerRegionData->litcal, $widerRegionData->metadata)
            || !is_array($widerRegionData->litcal)
            || !$widerRegionData->metadata instanceof \stdClass
        ) {
            throw new ServiceUnavailableException("The wider region calendar resource for {$region} is not readable.");
        }
        $metadata = $widerRegionData->metadata;

        $eventKeys = [];
        foreach ($widerRegionData->litcal as $row) {
            if ($row instanceof \stdClass && ( $row->liturgical_event ?? null ) instanceof \stdClass) {
                $eventKey = $row->liturgical_event->event_key ?? null;
                if (is_string($eventKey)) {
                    $eventKeys[] = $eventKey;
                }
            }
        }

        $payload = $this->parseBodyPayload($request, false);
        if (!$payload instanceof \stdClass) {
            throw new ValidationException('Invalid payload: expected an object mapping each event key to its name.');
        }
        $names = get_object_vars($payload);
        foreach ($names as $eventKey => $name) {
            if (!is_string($name) || trim($name) === '') {
                throw new UnprocessableContentException("The name for {$eventKey} must be a non-empty string.");
            }
        }
        $missing = array_values(array_diff($eventKeys, array_keys($names)));
        $unknown = array_values(array_diff(array_keys($names), $eventKeys));
        if ($missing !== [] || $unknown !== []) {
            throw new UnprocessableContentException(sprintf(
                'The translations must name every event of the wider region %1$s and nothing else. Missing: %2$s. Unknown: %3$s.',
                $region,
                $missing === [] ? 'none' : implode(', ', $missing),
                $unknown === [] ? 'none' : implode(', ', $unknown)
            ));
        }

        $i18nFile  = strtr(JsonData::WIDER_REGION_I18N_FILE->path(), ['{wider_region}' => $region, '{locale}' => $locale]);
        $isNewFile = false === file_exists($i18nFile) && null === $this->unpublishedSourceContent($i18nFile);
        if (!$isNewFile && file_exists($i18nFile) && false === is_writable($i18nFile)) {
            throw new ServiceUnavailableException("Cannot update wider region calendar {$region} i18n resource, file {$i18nFile} is not writable.");
        }
        $this->stageFile(
            $i18nFile,
            $isNewFile ? ChangeOperation::CREATE : ChangeOperation::UPDATE,
            JsonFormatter::encode($payload) . PHP_EOL
        );

        /** @var string[] $locales */
        $locales     = is_array($metadata->locales ?? null) ? $metadata->locales : [];
        $localeAdded = false === in_array($locale, $locales, true);
        if ($localeAdded) {
            if (false === is_writable($widerRegionFile)) {
                throw new ServiceUnavailableException("Cannot update wider region calendar resource for {$region} at {$widerRegionFile}, file is not writable.");
            }
            $locales[]         = $locale;
            $metadata->locales = $locales;
            // The locale's nation joins the region's member nations if it is not one yet,
            // named in English as the frontend's whole-region save names them.
            if (!isset($widerRegionData->national_calendars) || !$widerRegionData->national_calendars instanceof \stdClass) {
                $widerRegionData->national_calendars = new \stdClass();
            }
            if (false === in_array($nation, get_object_vars($widerRegionData->national_calendars), true)) {
                $nationName                                         = \Locale::getDisplayRegion('-' . $nation, 'en');
                $widerRegionData->national_calendars->{$nationName} = $nation;
            }
            $this->stageFile($widerRegionFile, ChangeOperation::UPDATE, JsonFormatter::encode($widerRegionData) . PHP_EOL);
        }

        $changeRequest = $this->commitStagedFiles(ChangeResource::widerRegion($region));

        $this->auditLogger->info('Wider region calendar locale written', [
            'operation'    => 'PUT',
            'category'     => 'wider_region',
            'wider_region' => $region,
            'locale'       => $locale,
            'locale_added' => $localeAdded,
            'client_ip'    => $this->clientIp,
            'files'        => ['i18n' => $i18nFile, 'calendar' => $localeAdded ? $widerRegionFile : null]
        ]);

        $responseObj          = new \stdClass();
        $responseObj->success = $localeAdded
            ? "Locale {$locale} added to Wider Region \"{$region}\""
            : "Translations for {$locale} updated for Wider Region \"{$region}\"";
        $responseObj->data    = $payload;
        foreach ($changeRequest as $crKey => $crValue) {
            $responseObj->{$crKey} = $crValue;
        }
        return $this->encodeResponseBody($response, $responseObj, $isNewFile ? StatusCode::CREATED : StatusCode::OK);
    }

    /**
     * Handle PATCH requests to update a diocesan calendar data resource.
     *
     * It is private as it is called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::updateCalendar()}.
     *
     * The resource is updated in the rite's diocesan tree
     * ({@see \LiturgicalCalendar\Api\Enum\JsonData::diocesanCalendarsFolderFor()}).
     *
     * If the resource to update is not found in the diocesan calendars index, the response will be a JSON error response with a status code of 404 Not Found.
     * If the resource to update is not writable or the write was not successful, the response will be a JSON error response with a status code of 503 Service Unavailable.
     *
     * If the update is successful, the response will be a JSON success response with a status code of 200 OK (creation is a separate operation: `PUT` answers 201 Created).
     */
    private function updateDiocesanCalendar(ResponseInterface $response): ResponseInterface
    {
        $payload    = $this->params->payload;
        $rawPayload = $this->params->rawPayload;
        if (false === $payload instanceof DiocesanData) {
            $description = 'Payload is not an instance of DiocesanData';
            throw new UnprocessableContentException($description);
        }
        $this->assertPayloadRiteIsTheRoutesRite($payload);

        $dioceseEntry = array_find($this->CalendarsMetadata->diocesan_calendars, function ($item) {
            return $item->calendar_id === $this->params->key;
        });

        if (null === $dioceseEntry) {
            $description = "Cannot update unknown diocesan calendar resource {$this->params->key}.";
            throw new NotFoundException($description);
        }

        // Update i18n files and clean up removed locales
        /** @var string $key Already validated to exist */
        $key         = $this->params->key;
        $i18nLocales = $this->updateI18nFiles(
            $rawPayload,
            JsonData::diocesanCalendarI18nFileFor($this->rite),
            JsonData::diocesanCalendarI18nFolderFor($this->rite),
            ['{nation}' => $dioceseEntry->nation, '{diocese}' => $key],
            $payload->metadata->locales,
            "diocesan calendar {$key}"
        );

        $DiocesanCalendarFile = strtr(
            JsonData::diocesanCalendarFileFor($this->rite)->path(),
            [
                '{nation}'       => $dioceseEntry->nation,
                '{diocese}'      => $this->params->key,
                '{diocese_name}' => $dioceseEntry->diocese
            ]
        );

        if (false === file_exists($DiocesanCalendarFile)) {
            $description = "Cannot update diocesan calendar resource at {$DiocesanCalendarFile}, file not found.";
            throw new NotFoundException($description);
        }

        if (false === is_writable($DiocesanCalendarFile)) {
            $description = "Cannot update diocesan calendar resource for {$this->params->key} at {$DiocesanCalendarFile}, check file and folder permissions.";
            throw new ServiceUnavailableException($description);
        }

        $this->carryOverStoredSettingsHistory($rawPayload, $DiocesanCalendarFile);

        // Use raw payload for json_encode to preserve schema-compliant structure
        $calendarData = JsonFormatter::encode($rawPayload);
        $this->stageFile($DiocesanCalendarFile, ChangeOperation::UPDATE, $calendarData . PHP_EOL);
        $changeRequest = $this->commitStagedFiles(ChangeResource::diocesanCalendar($this->rite, $key));

        // Log successful update
        $this->auditLogger->info('Diocesan calendar updated', [
            'operation'    => 'PATCH',
            'category'     => 'diocese',
            'diocese_id'   => $this->params->key,
            'diocese_name' => $dioceseEntry->diocese,
            'nation'       => $dioceseEntry->nation,
            'client_ip'    => $this->clientIp,
            'files'        => [
                'calendar' => $DiocesanCalendarFile,
                'i18n'     => $i18nLocales
            ]
        ]);

        $responseObj          = new \stdClass();
        $responseObj->success = "Calendar data updated for Diocese \"{$dioceseEntry->diocese}\" (Nation: \"{$dioceseEntry->nation}\")";
        $responseObj->data    = $rawPayload;
        foreach ($changeRequest as $crKey => $crValue) {
            $responseObj->{$crKey} = $crValue;
        }
        return $this->encodeResponseBody($response, $responseObj, StatusCode::OK);
    }

    /**
     * Handle PATCH requests to create or update a regional calendar data resource.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::handleRequestMethod()}.
     *
     * If the payload is invalid, the response will be a JSON error response with a 422 Unprocessable Content status code.
     *
     * If the payload is valid, the update process will continue according to the calendar type.
     */
    private function updateCalendar(ResponseInterface $response): ResponseInterface
    {
        switch ($this->params->category) {
            case PathCategory::DIOCESE:
                return $this->updateDiocesanCalendar($response);
                // no break (always terminates)
            case PathCategory::NATION:
                return $this->updateNationalCalendar($response);
                // no break (always terminates)
            case PathCategory::WIDERREGION:
                return $this->updateWiderRegionCalendar($response);
                // no break (always terminates)
            default:
                throw new ValidationException('Unknown calendar category');
        }
    }

    /**
     * Map the delete path category to its FGA object type string.
     *
     * Every valid {@see PathCategory} maps to an FGA object type; the match
     * is exhaustive so this always returns a non-empty string.
     */
    private function fgaObjectTypeForCategory(): string
    {
        return match ($this->params->category) {
            PathCategory::NATION      => 'national_calendar',
            PathCategory::DIOCESE     => 'diocesan_calendar',
            PathCategory::WIDERREGION => 'wider_region',
        };
    }

    /**
     * The full rite-qualified FGA object (`<type>:<rite>/<key>`) for this request.
     *
     * A bare calendar id does not identify a calendar — the source tree is partitioned
     * by rite — so every object that names one carries its rite (issue #786).
     */
    private function fgaObjectForRequest(): string
    {
        return $this->fgaObjectTypeForCategory()
            . ':'
            . RiteScopedObjectId::qualify($this->params->rite, (string) $this->params->key);
    }

    /**
     * The {@see ChangeResource} matching the tier being deleted, for staging the
     * delete batch and, in disk mode, for the FGA tuple purge below.
     */
    private function changeResourceForRequest(): ChangeResource
    {
        $key = (string) $this->params->key;

        return match ($this->params->category) {
            PathCategory::NATION      => ChangeResource::nationalCalendar($this->rite, $key),
            PathCategory::DIOCESE     => ChangeResource::diocesanCalendar($this->rite, $key),
            PathCategory::WIDERREGION => ChangeResource::widerRegion($key),
        };
    }

    /**
     * Get the paths for deleting a regional calendar data resource.
     *
     * The return value is an array with two elements:
     * - The first element is the path to the JSON file containing the calendar data.
     * - The second element is the path to the folder containing the i18n data for the calendar.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::deleteCalendar()}.
     *
     * If the calendar for which deletion is requested is a diocesan calendar,
     * but a correponding entry is not found in the `/calendars` metadata index,
     * a 404 Not Found error response will be produced.
     *
     * @return string[] The paths for deleting a regional calendar data resource.
     */
    private function getPathsForCalendarDelete(): array
    {
        switch ($this->params->category) {
            case PathCategory::DIOCESE:
                $dioceseEntry = array_find($this->CalendarsMetadata->diocesan_calendars, function ($el) {
                    return $el->calendar_id === $this->params->key;
                });
                if (null === $dioceseEntry) {
                    $description = "The resource requested for deletion {$this->params->key} is not known.";
                    throw new NotFoundException($description);
                }
                $calendarDataFile   = strtr(
                    JsonData::diocesanCalendarFileFor($this->rite)->path(),
                    [
                        '{nation}'       => $dioceseEntry->nation,
                        '{diocese}'      => $dioceseEntry->calendar_id,
                        '{diocese_name}' => $dioceseEntry->diocese
                    ]
                );
                $calendarI18nFolder = strtr(
                    JsonData::diocesanCalendarI18nFolderFor($this->rite)->path(),
                    [
                        '{nation}'  => $dioceseEntry->nation,
                        '{diocese}' => $dioceseEntry->calendar_id
                    ]
                );
                break;
            case PathCategory::WIDERREGION:
                $calendarDataFile   = strtr(
                    JsonData::WIDER_REGION_FILE->path(),
                    [
                        '{wider_region}' => $this->params->key
                    ]
                );
                $calendarI18nFolder = strtr(
                    JsonData::WIDER_REGION_I18N_FOLDER->path(),
                    [
                        '{wider_region}' => $this->params->key
                    ]
                );
                break;
            case PathCategory::NATION:
                $calendarDataFile   = strtr(
                    JsonData::NATIONAL_CALENDAR_FILE->path(),
                    [
                        '{nation}' => $this->params->key
                    ]
                );
                $calendarI18nFolder = strtr(
                    JsonData::NATIONAL_CALENDAR_I18N_FOLDER->path(),
                    [
                        '{nation}' => $this->params->key
                    ]
                );
                break;
            default:
                throw new \RuntimeException('Stupefy yourselves and stay stupid; blind yourselves and stay blind! - Isaiah 29:9');
        }

        return [$calendarDataFile, $calendarI18nFolder];
    }

    /**
     * Handle DELETE requests to delete a regional calendar data resource.
     *
     * This is a private method and should only be called from {@see \LiturgicalCalendar\Api\Handlers\RegionalDataHandler::handleRequestMethod()}.
     *
     * The resource is deleted from the `jsondata/sourcedata/rite/roman/calendars/` directory.
     *
     * If the resource is successfully deleted, the response will be a JSON object
     * containing a success message.
     *
     * If the resource does not exist, a 404 error will be returned.
     */
    private function deleteCalendar(ResponseInterface $response): ResponseInterface
    {
        $dioceseNationFolder = null;

        [$calendarDataFile, $calendarI18nFolder] = $this->getPathsForCalendarDelete();

        if (file_exists($calendarDataFile) && file_exists($calendarI18nFolder)) {
            if (false === is_writable($calendarDataFile)) {
                $description = "The resource '{$this->params->key}' requested for deletion is not writable.";
                throw new ServiceUnavailableException($description);
            }

            // We want to make sure to also remove the containing folder, let's get the parent folder for later removal
            $calendarDataFolder = dirname($calendarDataFile);

            // And in the case of a diocesan calendar, if the parent `nation_id` folder is empty, remove it as well
            // so let's get a reference to the parent folder to check later
            if ($this->params->category === PathCategory::DIOCESE) {
                $dioceseNationFolder = dirname($calendarDataFolder);
            }

            $this->stageFile($calendarDataFile, ChangeOperation::DELETE, null);

            $calendarI18nFiles = glob($calendarI18nFolder . '/*.json');
            if (false === $calendarI18nFiles) {
                $description = "Unable to list i18n files from the folder {$calendarI18nFolder}.";
                throw new ServiceUnavailableException($description);
            }

            foreach ($calendarI18nFiles as $file) {
                if (false === is_writable($file)) {
                    $description = "The i18n file '{$file}' is not writable, cannot remove.";
                    throw new ServiceUnavailableException($description);
                }
                $this->stageFile($file, ChangeOperation::DELETE, null);
            }

            $changeRequest = $this->commitStagedFiles($this->changeResourceForRequest(), deletesResource: true);

            // The physical files (and therefore the folders that contain them) are
            // only actually gone once the deletion lands on disk. In queue mode the
            // calendar and i18n files staged above are still present pending review,
            // so removing their now-would-be-empty directories here would either fail
            // (rmdir on a non-empty directory) or, worse, delete a folder still holding
            // the very files a pending change request refers to.
            if (( $changeRequest['disposition'] ?? null ) === 'applied') {
                if (false === rmdir($calendarI18nFolder)) {
                    $description = "The i18n folder '{$calendarI18nFolder}' could not be removed.";
                    throw new ServiceUnavailableException($description);
                }
                if (false === rmdir($calendarDataFolder)) {
                    $description = "The resource '{$this->params->key}' requested for deletion was not removed successfully, data folder could not be removed.";
                    throw new ServiceUnavailableException($description);
                }
                if ($this->params->category === PathCategory::DIOCESE && $dioceseNationFolder !== null) {
                    // Check if the parent `nation_id` folder is empty, if it is, remove it too
                    if (count(scandir($dioceseNationFolder)) === 2) { // only . and ..
                        if (false === rmdir($dioceseNationFolder)) {
                            $description = "The resource '{$this->params->key}' requested for deletion was not removed successfully, diocese nation folder could not be removed.";
                            throw new ServiceUnavailableException($description);
                        }
                    }
                }
            }
        } else {
            $description = "The resource '{$this->params->key}' requested for deletion (or the relative i18n folder) was not found on this server.";
            throw new NotFoundException($description);
        }

        // Purge operational (editor/viewer) FGA tuples orphaned by the file
        // deletion. The admin (governance) tuple is intentionally retained so
        // the resource can be recreated without losing ownership. Gated the same
        // way as the folder cleanup above: in queue mode the resource has not
        // actually been removed yet, so stripping editor/viewer access to it now
        // would revoke permissions on a calendar that is still being served.
        if (( $changeRequest['disposition'] ?? null ) === 'applied') {
            if ($this->params->category === PathCategory::NATION) {
                // Best-effort, like the purge just below: the calendar file is already gone, so an
                // outbox/OpenFGA error here must NOT fail the completed deletion — the reconciler
                // sweep cleans up any stragglers.
                try {
                    $stored = array_find($this->CalendarsMetadata->national_calendars, fn (MetadataNationalCalendarItem $n) => $n->calendar_id === $this->params->key);
                    $this->syncWiderRegionMembership((string) $this->params->key, $stored->wider_regions ?? [], []);
                } catch (\Throwable $e) {
                    try {
                        $this->auditLogger->warning(
                            'Post-delete wider-region membership sync failed; reconciler will retry',
                            ['nation' => $this->params->key, 'error' => $e->getMessage()]
                        );
                    } catch (\Throwable) {
                        // Logging is best-effort too; never fail a completed deletion.
                    }
                }
            }

            $fgaObject = $this->fgaObjectForRequest();
            $purge     = $this->getPurgeService();
            if ($purge !== null) {
                // Best-effort: the calendar files are already deleted, so an
                // OpenFGA/outbox error must NOT fail the completed deletion —
                // the reconciler sweep cleans up any stragglers.
                try {
                    $purge->purgeForObject($fgaObject);
                } catch (\Throwable $e) {
                    try {
                        $this->auditLogger->warning(
                            'Post-delete tuple purge failed; reconciler will retry',
                            ['object' => $fgaObject, 'error' => $e->getMessage()]
                        );
                    } catch (\Throwable) {
                        // Logging is best-effort too; never fail a completed deletion.
                    }
                }
            }
        }

        // Log successful deletion
        $this->auditLogger->info('Calendar deleted', [
            'operation' => 'DELETE',
            'category'  => $this->params->category->value,
            'key'       => $this->params->key,
            'client_ip' => $this->clientIp,
            'files'     => [
                'calendar'    => $calendarDataFile,
                'i18n_folder' => $calendarI18nFolder
            ]
        ]);

        // RFC 9110 Section 9.3.5: "a 200 (OK) status code if the action has been enacted
        // and the response message includes a representation describing the status."
        // We use 200 (not 204) because we include a success message in the response body.
        // 204 No Content cannot have content per RFC 9110 Section 15.3.5.
        $responseObj          = new \stdClass();
        $responseObj->success = "Calendar data \"{$this->params->category->value}/{$this->params->key}\" deletion successful.";
        foreach ($changeRequest as $crKey => $crValue) {
            $responseObj->{$crKey} = $crValue;
        }
        return $this->encodeResponseBody($response, $responseObj, StatusCode::OK);
    }


    /**
     * Stage i18n data from raw payload as locale-specific files.
     *
     * Extracts i18n data from the raw payload and stages each locale's translations
     * as a separate JSON file via {@see WritesSourceData::stageFile()}, then removes
     * the i18n property from the payload. Nothing is written or recorded until the
     * caller stages the calendar file too and calls
     * {@see WritesSourceData::commitStagedFiles()} — both must land in the same
     * batch, whether that batch is a disk write or a change request.
     *
     * @param \stdClass $rawPayload The raw payload containing i18n data
     * @param JsonData $i18nFileEnum The JsonData enum case for the i18n file path pattern
     * @param array<string, string> $baseSubstitutions Substitutions for the file path (without {locale})
     * @return string[] Array of locale codes that were staged
     */
    private function writeI18nFiles(\stdClass $rawPayload, JsonData $i18nFileEnum, array $baseSubstitutions): array
    {
        /** @var array<string, \stdClass> $rawI18n */
        $rawI18n = (array) $rawPayload->i18n;

        foreach ($rawI18n as $locale => $litCalEventsI18n) {
            $substitutions             = $baseSubstitutions;
            $substitutions['{locale}'] = $locale;
            $i18nFile                  = strtr($i18nFileEnum->path(), $substitutions);

            $this->stageFile($i18nFile, ChangeOperation::CREATE, JsonFormatter::encode($litCalEventsI18n) . PHP_EOL);
        }

        // Remove i18n from raw payload before writing calendar file
        unset($rawPayload->i18n);

        return array_keys($rawI18n);
    }

    /**
     * Update i18n files for a calendar resource (PATCH operations).
     *
     * This helper handles the more complex i18n update logic required for PATCH:
     * 1. Iterates over rawPayload->i18n and updates each locale's file, creating it for a locale
     *    `metadata.locales` announces that has no file yet
     * 2. Cleans up removed locale files by comparing existing files with metadata->locales
     * 3. Removes i18n from the raw payload before returning
     *
     * @param \stdClass $rawPayload The raw payload containing i18n data
     * @param JsonData $i18nFileEnum The JsonData enum case for the i18n file path pattern
     * @param JsonData $i18nFolderEnum The JsonData enum case for the i18n folder path pattern
     * @param array<string, string> $baseSubstitutions Substitutions for the file path (without {locale})
     * @param string[] $metadataLocales The locales from metadata (to determine which files to keep)
     * @param string $resourceDescription Description of the resource for error messages
     * @return string[] Array of locale codes that were written
     * @throws UnprocessableContentException If a locale with no file is not in metadata.locales
     * @throws ServiceUnavailableException If a file is not writable or write/delete fails
     */
    private function updateI18nFiles(
        \stdClass $rawPayload,
        JsonData $i18nFileEnum,
        JsonData $i18nFolderEnum,
        array $baseSubstitutions,
        array $metadataLocales,
        string $resourceDescription
    ): array {
        /** @var array<string, \stdClass> $rawI18n */
        $rawI18n = (array) $rawPayload->i18n;

        // Update existing i18n files
        foreach ($rawI18n as $locale => $i18nData) {
            $substitutions             = $baseSubstitutions;
            $substitutions['{locale}'] = $locale;
            $i18nFile                  = strtr($i18nFileEnum->path(), $substitutions);

            $i18nContent = JsonFormatter::encode($i18nData);

            // A locale the calendar now announces for the first time has no file yet: the
            // save that adds it creates it. Refusing with a 404 left no way to add a
            // language to an existing calendar at all. The payload models have already
            // required `i18n` to key exactly the locales `metadata.locales` announces, so
            // this cannot create a file for a locale the calendar does not declare.
            if (false === file_exists($i18nFile) && null === $this->unpublishedSourceContent($i18nFile)) {
                if (false === in_array($locale, $metadataLocales, true)) {
                    throw new UnprocessableContentException(
                        "Cannot create {$resourceDescription} i18n resource for {$locale}: the locale is not listed in metadata.locales."
                    );
                }
                $this->stageFile($i18nFile, ChangeOperation::CREATE, $i18nContent . PHP_EOL);
                continue;
            }

            if (file_exists($i18nFile) && false === is_writable($i18nFile)) {
                throw new ServiceUnavailableException(
                    "Cannot update {$resourceDescription} i18n resource, file {$i18nFile} is not writable."
                );
            }

            $this->stageFile($i18nFile, ChangeOperation::UPDATE, $i18nContent . PHP_EOL);
        }

        // Clean up removed locale files
        $i18nFolder = strtr($i18nFolderEnum->path(), $baseSubstitutions);
        $jsonFiles  = glob("{$i18nFolder}/*.json");

        if (false === $jsonFiles) {
            throw new ServiceUnavailableException(
                "Unable to list {$resourceDescription} i18n files in folder {$i18nFolder}."
            );
        }

        foreach ($jsonFiles as $jsonFile) {
            $filename = pathinfo($jsonFile, PATHINFO_FILENAME);
            if (false === in_array($filename, $metadataLocales)) {
                $this->stageFile($jsonFile, ChangeOperation::DELETE, null);
            }
        }

        // Remove i18n from raw payload before writing calendar file
        unset($rawPayload->i18n);

        return array_keys($rawI18n);
    }

    /**
     * Translate a payload \ValueError from the RegionalData model layer into a 422.
     *
     * The models validate invariants the JSON schema cannot express — chiefly that
     * `i18n` keys exactly the locales `metadata.locales` announces — and signal a
     * breach with a plain \ValueError. Uncaught that is a 500, which misreports a
     * client-data problem as a server fault (issue #462).
     *
     * The translation lives here rather than in the models because the very same
     * DTOs load calendars from disk. There, a mismatch is OUR bug in stored data,
     * not the caller's, and must stay a server error — so only the request path may
     * reinterpret it as unprocessable content.
     *
     * @param \ValueError $e The error raised while building the DTO
     * @return UnprocessableContentException Ready to throw at the call site
     */
    /**
     * A region PATCH that sends no `metadata.labels` keeps the stored ones (#1018).
     *
     * A client written before labels existed (the current Frontend) rebuilds a region's metadata as
     * `{locales, wider_region}`, and the raw payload is what is written: without this, every save from it would wipe the
     * labels. An explicit `labels`, including `{}`, replaces them. A stored label in a language the payload no longer
     * declares is dropped, as validation would refuse it: the file written must stay valid.
     *
     * @param string[] $locales The locales the payload declares.
     */
    private static function carryOverStoredLabels(\stdClass $rawPayload, string $widerRegionFile, array $locales): void
    {
        if (!( $rawPayload->metadata ?? null ) instanceof \stdClass || property_exists($rawPayload->metadata, 'labels')) {
            return;
        }
        $raw    = file_get_contents($widerRegionFile);
        $stored = $raw === false ? null : json_decode($raw);
        if (!$stored instanceof \stdClass || !( $stored->metadata ?? null ) instanceof \stdClass) {
            return;
        }
        $labels = $stored->metadata->labels ?? null;
        if (!$labels instanceof \stdClass) {
            return;
        }
        $allowed = WiderRegionLabels::allowedKeys(array_values($locales));
        $kept    = array_filter(get_object_vars($labels), static fn (string $key): bool => in_array($key, $allowed, true), ARRAY_FILTER_USE_KEY);
        if ($kept !== []) {
            $rawPayload->metadata->labels = (object) $kept;
        }
    }

    /**
     * A national or diocesan PATCH that sends no `settings_history` keeps the stored one (#1153).
     *
     * The raw payload is what is written, so a client that does not know of the history (the current Frontend) would
     * otherwise erase it with every save. An explicit `settings_history`, including `[]`, replaces it. "Stored" includes a
     * change of this submitter's that is still awaiting review.
     */
    private function carryOverStoredSettingsHistory(\stdClass $rawPayload, string $calendarFile): void
    {
        if (property_exists($rawPayload, 'settings_history')) {
            return;
        }
        $stored = json_decode($this->unpublishedSourceContent($calendarFile) ?? Utilities::rawContentsFromFile($calendarFile));
        if ($stored instanceof \stdClass && is_array($stored->settings_history ?? null)) {
            $rawPayload->settings_history = $stored->settings_history;
        }
    }

    private static function payloadValueError(\ValueError $e): UnprocessableContentException
    {
        return new UnprocessableContentException($e->getMessage());
    }

    /**
     * The payload as its schema should see it: deprecated capitalised wider region names (#1018) mapped to their ids.
     *
     * The source schemas describe what is stored, and only ids are stored. A legacy name is an input alias that the
     * models map and flag (for the deprecation warning), and that the write path then stores as the id; so it must
     * not fail schema validation first. The payload itself is left untouched, for the models to see what was sent.
     *
     * @return \stdClass $payload itself when nothing needs mapping, otherwise a copy with a mapped `metadata`
     */
    private static function withWiderRegionIdsForSchema(\stdClass $payload): \stdClass
    {
        $metadata = $payload->metadata ?? null;
        if (false === $metadata instanceof \stdClass) {
            return $payload;
        }

        $toId = static fn (mixed $v): mixed => is_string($v) && WiderRegionId::isLegacy($v)
            ? ( WiderRegionId::normalize($v)[0] ?? $v )
            : $v;

        $single = property_exists($metadata, 'wider_region') ? $toId($metadata->wider_region) : null;
        $list   = property_exists($metadata, 'wider_regions') && is_array($metadata->wider_regions)
            ? array_map($toId, $metadata->wider_regions)
            : null;

        $changed = ( property_exists($metadata, 'wider_region') && $single !== $metadata->wider_region )
            || ( null !== $list && $list !== $metadata->wider_regions );
        if (false === $changed) {
            return $payload;
        }

        $copy           = clone $payload;
        $copy->metadata = clone $metadata;
        if (property_exists($metadata, 'wider_region')) {
            $copy->metadata->wider_region = $single;
        }
        if (null !== $list) {
            $copy->metadata->wider_regions = $list;
        }

        return $copy;
    }

    /**
     * Reject a diocesan or wider-region payload whose `litcal` is an empty array (#414).
     *
     * Runs before schema validation, so that the client gets this plain sentence rather than the
     * validator's report from {@see validateDataAgainstSchema()}. A missing
     * or wrong-typed `litcal` is left to the schema. National calendars are exempt: they are
     * meaningful with settings alone, and their events may come later (#990).
     *
     * @param \stdClass $payload The raw write payload.
     *
     * @throws UnprocessableContentException If `litcal` is present and empty.
     */
    private static function assertLitcalNotEmpty(\stdClass $payload): void
    {
        if (property_exists($payload, 'litcal') && is_array($payload->litcal) && [] === $payload->litcal) {
            throw new UnprocessableContentException('The litcal array must contain at least one liturgical event');
        }
    }

    /**
     * Validate payload data against a schema
     *
     * @param \stdClass $data Data to validate
     * @param string $schemaUrl  Schema to validate against
     *
     * @return boolean
     */
    private static function validateDataAgainstSchema(\stdClass $data, string $schemaUrl): bool
    {
        $schema = Schema::import($schemaUrl);
        try {
            $schema->in($data);
            return true;
        } catch (InvalidValue | \Exception $e) {
            $litSchema = LitSchema::fromURL($schemaUrl);
            // The validator's message names the failing field. It also names the schema file it read, so the
            // folder is stripped: the client has no use for a path on this server.
            $reason = str_replace(dirname($schemaUrl) . '/', '', $e->getMessage());
            throw new UnprocessableContentException(
                $litSchema->error() . '. ' . $reason,
                $e
            );
        }
    }

    /**
     * Reject a write payload that carries a liturgical color illicit in the rite it declares.
     *
     * The JSON Schemas enumerate the *union* of the colors of both rites, because neither
     * JSON Schema nor XML Schema can condition a `color` facet on the value of
     * `metadata.rite` elsewhere in the document tree. The write path is the one place where
     * both the payload and its rite are in hand at the same time, so this is where the
     * rite-scoping is enforced (issue #771).
     *
     * The licit palette per rite is stated once, in {@see RiteProfile::colors()}; this method
     * only compares against it. The payload has already passed schema validation by the time
     * this runs, so every `color` entry found here is a valid {@see LitColor} value — what is
     * being decided is whether it belongs to *this* rite.
     *
     * @param \stdClass $payload The raw (schema-valid) write payload.
     * @param Rite      $rite    The rite the payload declares (or inherits by default).
     *
     * @throws UnprocessableContentException If any color is not licit in the given rite.
     */
    private static function validateColorsForRite(\stdClass $payload, Rite $rite): void
    {
        $licit = array_map(
            static fn ($color): string => $color->value,
            RiteProfileFactory::forRite($rite)->colors()
        );

        $offenders = [];
        self::collectIllicitColors($payload, $licit, $offenders);

        if ([] !== $offenders) {
            $offenders = array_values(array_unique($offenders));
            sort($offenders);
            throw new UnprocessableContentException(
                'The following liturgical color(s) are not licit in the ' . $rite->value . ' rite: '
                . implode(', ', $offenders) . '. Licit colors for this rite are: ' . implode(', ', $licit) . '.'
            );
        }
    }

    /**
     * Walk an arbitrarily nested payload and record every `color` entry outside the licit set.
     *
     * The `color` key sits at different depths across the three payload shapes (and across the
     * several national-calendar action types), so the walk is structural rather than keyed to
     * any one schema.
     *
     * @param mixed             $node      The node currently being visited.
     * @param string[]          $licit     The licit color values for the rite.
     * @param array<int,string> $offenders Accumulator for the offending color values.
     */
    private static function collectIllicitColors(mixed $node, array $licit, array &$offenders): void
    {
        if ($node instanceof \stdClass) {
            $node = get_object_vars($node);
        }

        if (!is_array($node)) {
            return;
        }

        foreach ($node as $key => $value) {
            if ($key === 'color') {
                // On a liturgical event `color` is an array; inside a `color_ad_libitum`
                // entry it is a bare string (issue #781). A colour admitted only ad libitum
                // is still bound by the rite's palette, so both shapes are checked.
                foreach (is_array($value) ? $value : [$value] as $color) {
                    if (is_string($color) && !in_array($color, $licit, true)) {
                        $offenders[] = $color;
                    }
                }
                if (is_array($value)) {
                    continue;
                }
            }
            self::collectIllicitColors($value, $licit, $offenders);
        }
    }



    /**
     * Validate the request path parts for the RegionalData resource.
     *
     * @throws ValidationException When the request path is invalid
     */
    private function validateRequestPath(ServerRequestInterface $request): void
    {
        $method = RequestMethod::from($request->getMethod());

        switch ($method) {
            case RequestMethod::GET:
                // no break (intentional fallthrough)
            case RequestMethod::POST:
                if (count($this->requestPathParams) < 2 || count($this->requestPathParams) > 3) {
                    $description = 'Expected at least two and at most three path params for GET and POST requests, received ' . count($this->requestPathParams);
                    throw new ValidationException($description);
                }
                break;
            case RequestMethod::PUT:
                // PUT /data/widerregion/{region}/{locale} writes one locale's translations
                // (see putWiderRegionLocale()); every other PUT addresses a whole calendar.
                if (count($this->requestPathParams) === 3 && $this->requestPathParams[0] === PathCategory::WIDERREGION->value) {
                    break;
                }
                // no break (intentional fallthrough)
            case RequestMethod::PATCH:
                // no break (intentional fallthrough)
            case RequestMethod::DELETE:
                if (count($this->requestPathParams) !== 2) {
                    $description = 'Expected two path params for PUT, PATCH and DELETE requests, received ' . count($this->requestPathParams);
                    throw new ValidationException($description);
                }
                break;
        }

        // In all cases, we check if the category param is valid
        if (false === PathCategory::isValid($this->requestPathParams[0])) {
            $description = "Unexpected path param {$this->requestPathParams[0]}, acceptable values are: "
                . implode(', ', PathCategory::values());
            throw new ValidationException($description);
        }
    }

    /**
     * Validate the parameters provided to the RegionalData class for a National Calendar.
     *
     * The method checks the following, given that the `category` parameter is "NATIONALCALENDAR":
     * - The `key` parameter is a valid nation.
     * - The `locale` parameter is a valid locale for the given nation.
     * - If the request method is PUT, the National Calendar data does not already exist.
     * - If the request method is DELETE, the National Calendar data is not in use by a Diocesan calendar.
     *
     * If any of the checks fail, the method will produce an error response with a 400 status code.
     */
    private function checkNationalCalendarConditions(RequestMethod $method, RegionalDataParams $params): void
    {
        if ($method === RequestMethod::PUT) {
            // Cannot PUT National calendar data if it already exists
            if (in_array($params->key, $this->CalendarsMetadata->national_calendars_keys)) {
                $description = 'National calendar data already exists for nation with ID: ' . $params->key;
                throw new ResourceConflictException($description);
            }

            $uniqueRegions = array_values(array_unique(array_filter(
                array_map(static function (string $locale): string {
                    $region = \Locale::getRegion($locale);
                    if (null === $region) {
                        throw new ServiceUnavailableException('Unable to determine region for locale ' . $locale);
                    }
                    return $region;
                }, LitLocale::$AllAvailableLocales),
                static fn (string $r): bool => $r !== ''
            )));
            if (false === in_array($params->key, $uniqueRegions, true)) {
                $description = "Cannot PUT National Calendar data for invalid nation ID {$params->key}. Valid nation IDs (as supported by the current server configuration) are: " . implode(', ', $uniqueRegions);
                throw new UnprocessableContentException($description);
            }
        } elseif ($method === RequestMethod::DELETE) {
            // Cannot DELETE a National calendar data if it is still in use by a Diocesan calendar
            foreach ($this->CalendarsMetadata->diocesan_calendars as $diocesanCalendar) {
                if ($diocesanCalendar->nation === $params->key) {
                    $description = "Cannot DELETE National Calendar data while there are Diocesan calendars that depend on it. Currently, {$params->key} is in use by Diocesan calendar {$diocesanCalendar->calendar_id}.";
                    throw new UnprocessableContentException($description);
                }
            }
        }

        // We must verify the `key` parameter for any request that is not PUT
        $currentNation = null;
        if ($method !== RequestMethod::PUT) {
            if (false === in_array($params->key, $this->CalendarsMetadata->national_calendars_keys)) {
                $validVals   = implode(', ', $this->CalendarsMetadata->national_calendars_keys);
                $description = "Invalid value {$params->key} for param `key`, valid values are: {$validVals}";
                throw new UnprocessableContentException($description);
            } else {
                $currentNation = array_find($this->CalendarsMetadata->national_calendars, fn (MetadataNationalCalendarItem $el) => $el->calendar_id === $params->key);
                if (null === $currentNation) {
                    $description = "Invalid value {$params->key} for param `key`, valid values are: "
                        . implode(', ', $this->CalendarsMetadata->national_calendars_keys);
                    throw new UnprocessableContentException($description);
                }
            }
        }


        // Before the request locale is validated: a PATCH sent in the locale it adds must be told
        // what that locale's language is missing, not that the calendar does not declare it.
        $declaredLocales = [];
        if (in_array($method, [RequestMethod::PUT, RequestMethod::PATCH], true) && $params->payload instanceof NationalData) {
            $declaredLocales = $params->payload->metadata->locales;
            self::assertNewLocalesAreOfficial($params->payload->metadata->nation, $declaredLocales, $currentNation->locales ?? []);
        }

        // we don't care about locale for DELETE or PUT requests
        if (false === in_array($method, [RequestMethod::DELETE, RequestMethod::PUT], true)) {
            /** @var MetadataNationalCalendarItem $currentNation */
            // A PATCH may be sent in a locale it adds: having passed the check above, it is official.
            $this->validateLocaleForCalendar($params, array_values(array_unique([...$currentNation->locales, ...$declaredLocales])));
        }

        if (in_array($method, [RequestMethod::PUT, RequestMethod::PATCH], true) && $params->payload instanceof NationalData) {
            $this->assertWiderRegionsDeclarable($params->payload, $currentNation->wider_regions ?? []);
        }
    }

    /**
     * Refuse wider regions a nation may not declare (#1005).
     *
     * Each declared region must exist and must list the nation in its own `national_calendars` roster. A PATCH in the
     * deprecated single-string form is refused for a nation that currently declares two or more regions: today's
     * frontend sends one string, and accepting it would silently drop every region but one.
     *
     * @param list<string> $stored The regions the stored file declares; [] on PUT.
     * @throws UnprocessableContentException
     */
    private function assertWiderRegionsDeclarable(NationalData $payload, array $stored): void
    {
        $nation = $payload->metadata->nation;

        if ($payload->metadata->usedLegacyWiderRegion && count($stored) > 1) {
            throw new UnprocessableContentException(sprintf(
                'National calendar %s declares the wider regions %s; send `metadata.wider_regions` (a list) instead of the deprecated `metadata.wider_region`, which can name only one.',
                $nation,
                implode(', ', $stored)
            ));
        }

        foreach ($payload->metadata->wider_regions as $region) {
            if (false === in_array($region, $this->CalendarsMetadata->wider_regions_keys, true)) {
                throw new UnprocessableContentException(sprintf(
                    'Unknown wider region %s. Known wider regions: %s.',
                    $region,
                    implode(', ', $this->CalendarsMetadata->wider_regions_keys)
                ));
            }
            $roster = WiderRegionData::fromObject(Utilities::jsonFileToObject(strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => $region])))->national_calendars;
            if (false === in_array($nation, $roster, true)) {
                throw new UnprocessableContentException(sprintf(
                    'Wider region %s does not list %s among its nations (`national_calendars`); add the nation to the region first.',
                    $region,
                    $nation
                ));
            }
        }
    }

    /**
     * Reject a national calendar declaring a locale whose language is not officially supported (#994).
     *
     * A national calendar can only be created in a language whose General Roman Calendar and Decrees
     * are translated, or it is served with untranslated event names. "Officially supported"
     * ({@see SupportedLocales::isOfficial()}, compared on the base language) is the test: promotion to
     * official already requires passing {@see LocaleReadinessChecker}, and it is the list the
     * frontend's own gate compares against, so the two agree.
     *
     * Only locales the calendar does not already declare are checked, so an existing calendar that
     * predates the rule keeps working and can still be updated. Every failing locale is named, each
     * with what its language is missing, so one response is enough to fix the payload.
     *
     * @param string   $nation          The nation the calendar is for, for the message.
     * @param string[] $locales         The locales the payload declares.
     * @param string[] $alreadyDeclared The locales the stored calendar declares; empty on PUT.
     * @throws UnprocessableContentException If any newly declared locale is not officially supported.
     */
    private static function assertNewLocalesAreOfficial(string $nation, array $locales, array $alreadyDeclared): void
    {
        $failing = array_values(array_filter(
            array_diff($locales, $alreadyDeclared),
            static fn (string $locale): bool => false === SupportedLocales::isOfficial($locale)
        ));
        if ($failing === []) {
            return;
        }

        $checker = new LocaleReadinessChecker();
        $details = array_map(static function (string $locale) use ($checker): string {
            $language = \Locale::getPrimaryLanguage($locale) ?? $locale;
            $report   = $checker->check($language);
            $missing  = $report->ready()
                ? 'its translations pass the readiness checks, but it has not been promoted to an officially supported locale'
                : implode('; ', array_map(static fn ($check): string => $check->summary, $report->failures()));
            return "{$locale} ({$language}): {$missing}";
        }, $failing);

        throw new UnprocessableContentException(sprintf(
            'Cannot declare %s for national calendar %s: a national calendar can only use a language whose '
            . 'General Roman Calendar and Decrees are translated, and %s not officially supported (officially supported: %s). %s.',
            implode(', ', $failing),
            $nation,
            count($failing) === 1 ? 'it is' : 'they are',
            implode(', ', SupportedLocales::official()),
            implode('. ', $details)
        ));
    }

    /**
     * Validate the parameters provided to the RegionalData class for a Diocesan Calendar.
     *
     * The method checks the following, given that the `category` parameter is "DIOCESANCALENDAR":
     * - The `key` parameter is a valid diocesan calendar key.
     * - The `locale` parameter is a valid locale for the given diocesan calendar. ::TODO::
     * - If the request method is PUT, the Diocesan Calendar data does not already exist.
     *
     * If any of the checks fail, the method will produce an error response with a 400 status code.
     */
    /**
     * A diocesan calendar is stored in the tree of the route's rite, and read there as a calendar of that rite, so the
     * rite it declares (Roman when it declares none) must be the route's. Otherwise an Ambrosian file could omit its rite
     * and pass the schema with rows the Ambrosian calendar refuses (such as `makePatron`), or a Roman one be stored
     * under the Ambrosian tree.
     *
     * @throws UnprocessableContentException When the two differ.
     */
    private function assertPayloadRiteIsTheRoutesRite(DiocesanData $payload): void
    {
        if ($payload->metadata->rite !== $this->rite) {
            throw new UnprocessableContentException(sprintf(
                'The payload declares the %s rite (`metadata.rite`%s), but is written to the %s rite: declare `"rite": "%s"`, or write it to the %s route.',
                $payload->metadata->rite->value,
                $payload->metadata->rite === Rite::ROMAN ? ', or none' : '',
                $this->rite->value,
                $this->rite->value,
                $payload->metadata->rite->value
            ));
        }
    }

    private function checkDiocesanCalendarConditions(RequestMethod $method, RegionalDataParams $params): void
    {
        if ($method === RequestMethod::PUT) {
            // Cannot PUT Diocesan calendar data if it already exists
            if (in_array($params->key, $this->CalendarsMetadata->diocesan_calendars_keys)) {
                $description = 'Diocesan calendar data already exists for diocese with ID: ' . $params->key;
                throw new ResourceConflictException($description);
            }
        }

        // For all requests other than PUT, we expect the diocese_id to exist
        $currentDiocese = null;
        if ($method !== RequestMethod::PUT) {
            if (false === in_array($params->key, $this->CalendarsMetadata->diocesan_calendars_keys)) {
                $validVals   = implode(', ', $this->CalendarsMetadata->diocesan_calendars_keys);
                $description = "Invalid value {$params->key} for param `key`, valid values are: {$validVals}";
                throw new UnprocessableContentException($description);
            } else {
                $currentDiocese = array_find($this->CalendarsMetadata->diocesan_calendars, fn (MetadataDiocesanCalendarItem $el) => $el->calendar_id === $params->key);
                if (null === $currentDiocese) {
                    $description = "Invalid value {$params->key} for param `key`, valid values are: "
                        . implode(', ', $this->CalendarsMetadata->diocesan_calendars_keys);
                    throw new UnprocessableContentException($description);
                }

                // The rite segment must agree with the rite the diocese is actually defined
                // under, or the handler would read and write the wrong partition of the source
                // tree. Mirrors EventsParams::validateRiteCompatibility(); done here rather than
                // in the params object because it needs the /calendars metadata lookup above.
                if ($currentDiocese->rite !== $params->rite) {
                    $description = "Diocesan calendar `{$params->key}` belongs to the {$currentDiocese->rite->value} rite, not the requested {$params->rite->value} rite.";
                    throw new UnprocessableContentException($description);
                }
            }
        }

        // we don't care about locale for DELETE or PUT requests
        if (false === in_array($method, [RequestMethod::DELETE, RequestMethod::PUT], true)) {
            /** @var MetadataDiocesanCalendarItem $currentDiocese */
            $this->validateLocaleForCalendar($params, $currentDiocese->locales);
        }
    }

    /**
     * Validate the parameters provided to the RegionalData class for a Wider Region Calendar.
     *
     * The method checks the following, given that the `category` parameter is "WIDERREGIONCALENDAR":
     * - The `key` parameter is a valid wider region calendar key.
     * - The `locale` parameter is a valid locale for the given wider region calendar.
     * - If the request method is PUT, the Wider Region Calendar data does not already exist. ::TODO::
     * - If the request method is DELETE, there are no national calendars that depend on the wider region calendar.
     *
     * If any of the checks fail, the method will produce an error response with a 400 status code.
     */
    private function checkWiderRegionCalendarConditions(RequestMethod $method, RegionalDataParams $params): void
    {
        if ($method === RequestMethod::PUT) {
            // Cannot PUT Wider Region calendar data if it already exists
            if (in_array($params->key, $this->CalendarsMetadata->wider_regions_keys)) {
                $description = "Cannot create Wider Region calendar with id: {$params->key}, since there is already a resource with that id. Perhaps you meant to use PATCH?";
                throw new ResourceConflictException($description);
            }
        } elseif ($method === RequestMethod::DELETE) {
            // Cannot DELETE Wider Region calendar data if there are national calendars that depend on it
            $national_calendars_within_wider_region = array_values(array_filter(
                $this->CalendarsMetadata->national_calendars,
                fn ($el) => in_array($params->key, $el->wider_regions, true)
            ));
            if (count($national_calendars_within_wider_region) > 0) {
                $description = 'Cannot DELETE Wider Region calendar data while there are National calendars that depend on it. '
                    . "Currently {$params->key} is in use by the National Calendars: " . implode(', ', array_map(fn ($el) => \Locale::getDisplayRegion('-' . $el->calendar_id, 'en'), $national_calendars_within_wider_region));
                throw new UnprocessableContentException($description);
            }
        }

        // For methods other than PUT, check that the key is valid
        $currentWiderRegion = null;
        if ($method !== RequestMethod::PUT) {
            if (
                false === in_array($params->key, $this->CalendarsMetadata->wider_regions_keys, true)
            ) {
                $validVals   = implode(', ', $this->CalendarsMetadata->wider_regions_keys);
                $description = "Invalid value {$params->key} for param `key`, valid values are: {$validVals}";
                throw new UnprocessableContentException($description);
            } else {
                $currentWiderRegion = array_find($this->CalendarsMetadata->wider_regions, fn (MetadataWiderRegionItem $el) => $el->name === $params->key);
                if (null === $currentWiderRegion) {
                    $description = "Could not find Wider Region metadata for wider region {$params->key}.";
                    throw new UnprocessableContentException($description);
                }
            }
        }

        // we don't care about locale for DELETE or PUT requests
        if (false === in_array($method, [RequestMethod::DELETE, RequestMethod::PUT], true)) {
            /** @var MetadataWiderRegionItem $currentWiderRegion */
            $this->validateLocaleForCalendar($params, $currentWiderRegion->locales);
        }
    }

    /**
     * Validate the locale parameter for a regional calendar request.
     *
     * Checks that the locale is valid for the given calendar, unless this is an i18n request.
     * Also validates that locale is present when required for i18n requests.
     *
     * @param RegionalDataParams $params The request parameters containing locale and key.
     * @param string[] $validLangs The valid locales for the calendar.
     * @throws UnprocessableContentException If locale validation fails.
     */
    private function validateLocaleForCalendar(RegionalDataParams $params, array $validLangs): void
    {
        if (isset($params->locale)) {
            if (
                null === $params->i18nRequest // short circuit for i18n requests
                && false === in_array($params->locale, $validLangs, true)
            ) {
                $message = "Invalid value {$params->locale} for param `locale`, valid values for calendar {$params->key} are: "
                            . implode(', ', $validLangs);
                throw new UnprocessableContentException($message);
            }
        } else {
            if (null !== $params->i18nRequest) {
                $description = 'Missing param `locale`';
                throw new UnprocessableContentException($description);
            }
        }
    }

    /**
     * Initializes the RegionalData class.
     *
     * This method will:
     * - Initialize the instance of the Core class
     * - If the $requestPathParts argument is not empty, it will set the request path parts
     * - It will validate the request content type
     * - It will set the request headers
     * - It will load the Diocesan Calendars index
     * - It will handle the request method
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // We instantiate a Response object with minimum state
        $response = static::initResponse($request);

        $method = RequestMethod::from($request->getMethod());

        // OPTIONS method for CORS preflight requests is always allowed
        if ($method === RequestMethod::OPTIONS) {
            return $this->handlePreflightRequest($request, $response);
        } else {
            $response = $this->setAccessControlAllowOriginHeader($request, $response);
        }

        // Capture client IP for audit logging
        /** @var array<string, mixed> $serverParams */
        $serverParams   = $request->getServerParams();
        $this->clientIp = $this->getClientIp($request, $serverParams);

        // Capture the authenticated identity for change request authorship, the same
        // way the client IP is captured just above for audit logging.
        $this->captureSubmitter($request);

        // First of all we validate that the Content-Type requested in the Accept header is supported by the endpoint:
        //   if set we negotiate the best Content-Type, if not set we default to the first supported by the current handler
        switch ($method) {
            case RequestMethod::GET:
                $mime = $this->validateAcceptHeader($request, AcceptabilityLevel::LAX);
                break;
            default:
                $mime = $this->validateAcceptHeader($request, AcceptabilityLevel::INTERMEDIATE);
        }

        $response = $response->withHeader('Content-Type', $mime);

        // Initialize any parameters set in the request.
        // If there are any:
        //   - for a GET request method, we expect them to be set in the URL
        //   - for any other request methods, we expect them to be set in the body of the request
        // Considering that this endpoint is both read and write:
        //   - for POST requests we will never have a payload in the request body,
        //       only request parameters
        //   - for PUT and PATCH requests we will have a payload in the request body
        //   - for DELETE requests we will have neither payload nor request parameters, only path parameters

        /** @var array{category:PathCategory,key:string,i18n?:string,locale?:string,payload?:DiocesanData|NationalData|WiderRegionData} $params */
        $params = [];

        // We always expect the category to be set in the request path
        // We expect the key to be set in the request path for all request methods
        $this->validateRequestPath($request);

        // A legacy wider region key is the region's id (#1018). The Router already rewrites it, but the handler does too,
        // so that its lookups and writes use the id whoever built it.
        $pathParams = array_values($this->requestPathParams);
        Router::canonicaliseWiderRegionKey($pathParams);
        $this->requestPathParams = $pathParams;

        // One locale's translations of a wider region: its own payload shape and its own
        // write, so it leaves the whole-calendar flow below before any of it applies.
        if ($method === RequestMethod::PUT && count($this->requestPathParams) === 3) {
            $this->validateRequestMethod($request);
            return $this->putWiderRegionLocale($request, $response);
        }

        $params['category'] = PathCategory::from($this->requestPathParams[0]);
        $params['rite']     = $this->rite;
        if (in_array($method, [RequestMethod::GET, RequestMethod::POST, RequestMethod::PUT, RequestMethod::PATCH, RequestMethod::DELETE], true)) {
            $params['key'] = $this->requestPathParams[1];
        }

        // Second of all, we check if an Accept-Language header was set in the request
        $locale = Negotiator::pickLanguage($request, [], LitLocale::LATIN);
        if ($locale && LitLocale::isValid($locale)) {
            $params['locale'] = $locale;
        } else {
            $params['locale'] = LitLocale::LATIN;
        }

        if ($method === RequestMethod::GET) {
            /** @var array{category:PathCategory,key:string,i18n?:string,locale:string,payload?:DiocesanData|NationalData|WiderRegionData} $params */
            $params = array_merge($params, $this->getScalarQueryParams($request));
        } elseif ($method === RequestMethod::POST) {
            $parsedBodyParams = $this->parseBodyParams($request, false);

            if (null !== $parsedBodyParams) {
                /** @var array{category:PathCategory,key:string,i18n?:string,locale:string,payload?:DiocesanData|NationalData|WiderRegionData} $params */
                $params = array_merge($params, $parsedBodyParams);
            }
        } elseif ($method === RequestMethod::PUT || $method === RequestMethod::PATCH) {
            $payload = $this->parseBodyPayload($request, false);
            if (false === ( $payload instanceof \stdClass )) {
                throw new ValidationException('Invalid payload');
            }
            switch ($params['category']) {
                case PathCategory::DIOCESE:
                    self::assertLitcalNotEmpty($payload);
                    if (RegionalDataHandler::validateDataAgainstSchema($payload, LitSchema::DIOCESAN->path())) {
                        // Schema marks i18n as optional (for stored files), but it's required for PUT/PATCH
                        if (!property_exists($payload, 'i18n')) {
                            throw new UnprocessableContentException('The i18n property is required for PUT/PATCH operations');
                        }
                        $params['rawPayload'] = $payload;  // Store raw for writing to disk
                        // DTO for property access. See payloadValueError() for why the
                        // model layer's \ValueError has to be translated here.
                        try {
                            $params['payload'] = DiocesanData::fromObject($payload);
                        } catch (\ValueError $e) {
                            throw self::payloadValueError($e);
                        }
                        $key = $params['payload']->metadata->diocese_id;
                    }
                    break;
                case PathCategory::NATION:
                    if (RegionalDataHandler::validateDataAgainstSchema(self::withWiderRegionIdsForSchema($payload), LitSchema::NATIONAL->path())) {
                        // Schema marks i18n as optional (for stored files), but it's required for PUT/PATCH
                        if (!property_exists($payload, 'i18n')) {
                            throw new UnprocessableContentException('The i18n property is required for PUT/PATCH operations');
                        }
                        $params['rawPayload'] = $payload;  // Store raw for writing to disk
                        try {
                            $params['payload'] = NationalData::fromObject($payload);
                        } catch (\ValueError $e) {
                            throw self::payloadValueError($e);
                        }
                        // Whatever form was sent, store the list (#1005), of ids, never a legacy name the model mapped (#1018).
                        if ($payload->metadata instanceof \stdClass) {
                            unset($payload->metadata->wider_region);
                            $payload->metadata->wider_regions = $params['payload']->metadata->wider_regions;
                        }
                        $key = $params['payload']->metadata->nation;
                    }
                    break;
                case PathCategory::WIDERREGION:
                    self::assertLitcalNotEmpty($payload);
                    if (RegionalDataHandler::validateDataAgainstSchema(self::withWiderRegionIdsForSchema($payload), LitSchema::WIDERREGION->path())) {
                        // Schema marks i18n as optional (for stored files), but it's required for PUT/PATCH
                        if (!property_exists($payload, 'i18n')) {
                            throw new UnprocessableContentException('The i18n property is required for PUT/PATCH operations');
                        }
                        $params['rawPayload'] = $payload;  // Store raw for writing to disk
                        try {
                            $params['payload'] = WiderRegionData::fromObject($payload);
                        } catch (\ValueError $e) {
                            throw self::payloadValueError($e);
                        }
                        // #1018: store the id, never a legacy name the model accepted and mapped.
                        if ($params['payload']->metadata->usedLegacyId && $payload->metadata instanceof \stdClass) {
                            $payload->metadata->wider_region = $params['payload']->metadata->wider_region;
                        }
                        $key = $params['payload']->metadata->wider_region;
                    }
                    break;
                default:
                    throw new ValidationException("Invalid category: {$this->requestPathParams[0]}");
            }
            // Rite-scoped color validation (issue #771). `metadata.rite` is carried only by
            // diocesan calendars — national and wider-region calendars have no rite field and
            // live exclusively under the Roman source tree, so they are Roman by construction.
            // Diocesan payloads default to Roman when `rite` is absent, matching DiocesanMetadata.
            $riteForPayload = ( $params['payload'] ?? null ) instanceof DiocesanData
                ? $params['payload']->metadata->rite
                : Rite::ROMAN;
            self::validateColorsForRite($payload, $riteForPayload);

            if (false === isset($key)) {
                throw new ValidationException('Invalid payload, could not extract diocese_id, nation or wider_region accordingly');
            }
            // Both sides are ids: a wider region's path key was canonicalised above, and its payload id is normalized (#1018).
            if ($params['key'] !== $key) {
                throw new UnprocessableContentException('The key in the request path does not match the key in the payload');
            }
            /** @var array{category:PathCategory,key:string,i18n?:string,locale:string,payload:DiocesanData|NationalData|WiderRegionData,rawPayload:\stdClass} $params */
        }

        if (in_array($method, [RequestMethod::GET, RequestMethod::POST], true)) {
            if (isset($this->requestPathParams[2])) {
                $params['i18n']        = $this->requestPathParams[2];
                $params['i18nRequest'] = $params['i18n'];
            }
            /** @var array{category:PathCategory,key:string,i18n:string,locale:string,payload?:DiocesanData|NationalData|WiderRegionData} $params */
        }
        $this->params = new RegionalDataParams($params);

        switch ($this->params->category) {
            case PathCategory::NATION:
                $this->checkNationalCalendarConditions($method, $this->params);
                break;
            case PathCategory::DIOCESE:
                $this->checkDiocesanCalendarConditions($method, $this->params);
                break;
            case PathCategory::WIDERREGION:
                $this->checkWiderRegionCalendarConditions($method, $this->params);
                break;
        }

        $this->validateRequestMethod($request);

        return $this->handleRequestMethod($method, $response);
    }
}
