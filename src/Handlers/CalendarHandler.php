<?php

namespace LiturgicalCalendar\Api\Handlers;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\LatinUtils;
use LiturgicalCalendar\Api\LocaleDateFormatter;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Utilities;
use LiturgicalCalendar\Api\WeekdayNameBuilder;
use LiturgicalCalendar\Api\Enum\AmbrosianMissal;
use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\CalEventAction;
use LiturgicalCalendar\Api\Enum\CorpusChristi;
use LiturgicalCalendar\Api\Enum\DateRelation;
use LiturgicalCalendar\Api\Enum\DiocesanLayerMode;
use LiturgicalCalendar\Api\Enum\Epiphany;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Enum\SundayTransfer;
use LiturgicalCalendar\Api\Enum\ImpededSolemnityTransfer;
use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Enum\RomanMissal;
use LiturgicalCalendar\Api\Enum\YearType;
use LiturgicalCalendar\Api\Enum\GrammaticalGender;
use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Http\Enum\AcceptabilityLevel;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Enum\StatusCode;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Exception\InternalServerErrorException;
use LiturgicalCalendar\Api\Http\Exception\NotAcceptableException;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Http\Exception\YamlException;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Yaml\Exception\DumpException;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Http\Negotiator;
use LiturgicalCalendar\Api\Models\LitCalItem;
use LiturgicalCalendar\Api\Models\LitCalItemCollection;
use LiturgicalCalendar\Api\Models\MissalsMap;
use LiturgicalCalendar\Api\Models\PropriumDeSanctisEvent;
use LiturgicalCalendar\Api\Models\PropriumDeSanctisMap;
use LiturgicalCalendar\Api\Models\PropriumDeTemporeMap;
use LiturgicalCalendar\Api\Models\PropriumDeTemporeEvent;
use LiturgicalCalendar\Api\Models\RelativeLiturgicalDate;
use LiturgicalCalendar\Api\Models\Calendar\CalendarMessage;
use LiturgicalCalendar\Api\Models\Calendar\GroupMemberSettingsLayer;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Lectionary\LectionarySources;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Calendar\Missal\AmbrosianMissalResolver;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\AmbrosianPrecedenceResolver;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\PrecedenceContext;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\RomanDaySettler;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\SettleOutcome;
use LiturgicalCalendar\Api\Models\Calendar\Rite\RiteProfileFactory;
use LiturgicalCalendar\Api\Models\Calendar\Sanctorale\AmbrosianSanctoraleLoader;
use LiturgicalCalendar\Api\Models\Calendar\Temporale\PropriumDeTemporeEventFactory;
use LiturgicalCalendar\Api\Models\Calendar\Temporale\TemporaleContext;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItem;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemCollection;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemCreateNewMetadata;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemMakeDoctor;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemMakeDoctorMetadata;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemSetPropertyGrade;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemSetPropertyGradeMetadata;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemSetPropertyName;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemSetPropertyNameMetadata;
use LiturgicalCalendar\Api\Models\Lectionary\AmbrosianReadings;
use LiturgicalCalendar\Api\Models\ConditionalRule;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanData;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItem;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanGroupData;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemMakePatron;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemSetPropertyCommon;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemSetPropertyGrade;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemSetPropertyGradeMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemSetPropertyName;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\NationalData;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMakePatron;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMakePatronMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMoveEvent;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMoveEventMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemSetPropertyGrade;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemSetPropertyGradeMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemSetPropertyName;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemSetPropertyNameMetadata;
use LiturgicalCalendar\Api\Models\CatholicDiocesesLatinRite\CatholicDiocesesMap;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Services\CalendarMetadataProvider;
use LiturgicalCalendar\Api\Services\DiocesanGroupRepository;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use LiturgicalCalendar\Api\Services\MissalEditions\MissalEditionData;
use LiturgicalCalendar\Api\Models\Calendar\EventNote;
use LiturgicalCalendar\Api\Services\EngineCache\WorkerCatalogue;
use LiturgicalCalendar\Api\Services\LocaleConfigurator;
use LiturgicalCalendar\Api\Services\WiderRegionLayer;
use LiturgicalCalendar\Api\Services\WiderRegionLayers;
use LiturgicalCalendar\Api\Services\WiderRegionNaming;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Calendar request handler
 *
 * This class is responsible for generating the Liturgical Calendar.
 *
 * @phpstan-type CatholicDioceseLatinRiteItem object{
 *      diocese_name: string,
 *      diocese_id: string,
 *      province?: string
 * }
 * @phpstan-type CatholicDioceseLatinRiteCountryItem object{
 *      country_iso: string,
 *      country_name_english: string,
 *      dioceses: CatholicDioceseLatinRiteItem[]
 * }
 * @phpstan-type CatholicDiocesesLatinRite CatholicDioceseLatinRiteCountryItem[]
 * @phpstan-type GitHubReleaseInfoSuccess \stdClass&object{status:'success',obj:\stdClass}
 * @phpstan-type GitHubReleaseInfoError \stdClass&object{status:'error',message:string}
 * @phpstan-import-type CalendarParamsData from CalendarParams
 * @phpstan-import-type DecreeItemFromObject from \LiturgicalCalendar\Api\Models\Decrees\DecreeItem
 */
final class CalendarHandler extends AbstractHandler
{
    /** @var ReturnTypeParam[] */
    private array $allowedReturnTypes = [];
    private static CatholicDiocesesMap $worldDiocesesLatinRite; // can only be set once, after which it will be read-only
    private CalendarParams $CalendarParams;
    private Rite $rite = Rite::ROMAN;

    /**
     * The request being handled, kept so the locale decision can be re-taken against the
     * requested calendar's own declared locales once that calendar is known — which happens
     * well after {@see self::handle()}'s first, calendar-agnostic negotiation. Only the
     * original `Accept-Language` header carries enough information to do that (#845);
     * see {@see self::resolveCalendarLocale()}.
     */
    private ?ServerRequestInterface $request = null;

    /**
     * True when this request carried an explicit `locale` parameter (query string or body),
     * as opposed to having its locale derived from the `Accept-Language` header. The two are
     * deliberately treated differently (#761): a header states a preference and is
     * negotiated, a parameter names a dataset and is matched exactly.
     */
    private bool $localeExplicitlyRequested = false;

    /**
     * The explicit `locale` parameter as the client wrote it, only canonicalised (`en-us` → `en_US`),
     * or null when there was none. The params object expands a language-only tag to its likely
     * region (`ba` → `ba_RU`), which loses the dataset a calendar declaring a bare `ba` was named
     * by (#1063); see {@see self::resolveCalendarLocale()}.
     */
    private ?string $explicitLocale = null;
    private \IntlDateFormatter $dayOfTheWeekEnglish;
    private LocaleDateFormatter $localeDateFormatter;
    private WeekdayNameBuilder $weekdayNames;
    private LiturgicalEventCollection $Cal;
    private int $startTime;
    private int $endTime;
    private string $BaptismLordFmt;
    private string $BaptismLordMod;

    public const API_VERSION = '5.7';

    /**
     * Path to the cache directory. Initialized by handle() before any cache operations.
     * Must be set before calling ensureCachePathExists() or prepareResponseBody().
     */
    private string $CachePath = '';
    private string $CacheFile = '';
    /** Per-process memo of the lectionary sources sidecar. {@see self::setReadingsSourceUrls()} */
    private static ?LectionarySources $lectionarySources = null;

    /** Memo of the engine cache digest (source data, translations, code). {@see self::engineCacheDataVersion()} */
    private static ?string $engineCacheDataVersion = null;
    private ?string $DioceseName                   = null;
    private ?DiocesanData $DiocesanData            = null;

    /**
     * The members of the requested group of dioceses that have a calendar, in the order of the group file, which is
     * authoritative for what is served ({@see self::loadDiocesanGroupMembers()}).
     *
     * @var list<array{id:string,name:string,nation:string,data:DiocesanData}>
     */
    private array $GroupMembers = [];

    /** Whether the holy days of obligation of the group's members have been compared with the nation's. */
    private bool $groupHolyDaysChecked = false;

    /** @var list<string> The members of the requested group whose own calculation failed and has been reported. */
    private array $groupMemberFailuresReported = [];

    /**
     * Set on the calendar of a single member calculated for a group ({@see self::calculateGroupMemberCalendar()}):
     * the calculation is needed in-process, so the engine cache is neither read nor written.
     */
    private bool $engineCacheBypassed   = false;
    private ?NationalData $NationalData = null;

    /** The national calendar's Missal editions and their name overrides and notes (#1262, #1270), built on first use. */
    private ?MissalEditionData $missalEditionData = null;
    /**
     * The sanctorale names chosen by the usual date, per civil year and event key: the plain name and the one given
     * (#1309). {@see self::settleMissalEditionNames()} chooses again once the celebration's date is settled.
     *
     * @var array<int,array<string,array{plain:string,given:string}>>
     */
    private array $missalEditionNames = [];
    /** @var list<WiderRegionLayer> In the nation's declared order; built with the locale in applyCalendarI18nData(). */
    private array $WiderRegionLayers = [];
    private PropriumDeTemporeMap $PropriumDeTempore;
    private MissalsMap $missalsMap;
    private DecreeItemCollection $decreeItems;
    /**
     * The messages of the calendar, in the order they are given ({@see self::message()}).
     *
     * @var list<CalendarMessage>
     */
    private array $Messages = [];

    /**
     * The days that the rows of the wider regions and of the nation touched, by `Y-m-d`: settled once, after all of
     * them are applied ({@see self::settleTouchedDays()}).
     *
     * @var array<string,DateTime>
     */
    private array $touchedDays = [];

    /**
     * The celebrations that a layer's grade rows made, or may have made, obligatory memorials, in the order of the rows:
     * once every row of the layer is applied, an obligatory memorial among them that shares its day with another is
     * reduced with it ({@see self::reduceCoincidingObligatoryMemorials()}).
     *
     * @var array<string,true>
     */
    private array $memorialCoincidenceKeys = [];

    /**
     * The rows of the layers that obligatory memorials kept off a day: an optional memorial a row creates, or a
     * celebration a row moves there. Once the memorials of the layers that coincide are reduced
     * ({@see self::reduceCoincidingObligatoryMemorials()}), a row whose day now admits it is applied again in place of its
     * refusal ({@see self::applyRowsTheirDaysNowAdmit()}). A later row on the same celebration takes its place
     * ({@see self::dropMemorialRefusals()}).
     *
     * A later row that only changes the grade, the name or the patronage of a celebration a refusal kept out waits with the
     * refusal, and is applied after it ({@see self::holdRowForRefusal()}).
     *
     * @var list<array{admits:\Closure():bool,apply:\Closure():void,key:string,date:string,byMemorials:bool,messages:list<CalendarMessage>,restore:?LiturgicalEvent,followers:list<\Closure():void>}>
     */
    private array $memorialRefusals = [];

    /**
     * The celebrations that the wider regions and the nation created, regraded or placed on their day: the proper
     * celebrations of {@see RomanDaySettler::settle()}. A row that only renames a celebration does not make it proper.
     *
     * @var array<string,true>
     */
    private array $properKeys = [];

    /**
     * How a celebration created by a wider region or national row was announced, for the message about a memorial it
     * suppresses.
     *
     * @var array<string,array{dateStr:string,sinceYear:?int,infoSource:string}>
     */
    private array $properOrigins = [];

    /**
     * While the rows of one wider region or of the nation are applied, those rows in order and the position of the one
     * being applied; null otherwise. A `createNew` row refused for a celebration that a later row of the same layer
     * lowers, moves or makes patron is applied again right after the last such row, instead of being refused (#1202).
     *
     * @var ?list<LitCalItem>
     */
    private ?array $layerRows = null;

    private int $layerRowIndex = 0;

    /**
     * The refused `createNew` rows to apply again right after a later row of the layer, by that row's position.
     *
     * @var array<int,list<LitCalItem>>
     */
    private array $postponedRows = [];

    /**
     * For each postponed row, by the id of its celebration object, the celebration of the same key the calendar had when
     * the row was refused, or null if it had none. A row still refused when applied again leaves out only that one, not
     * one a row written in between created since, on another day or the same one, nor one a row moved since.
     *
     * @var array<int,?array{event:LiturgicalEvent,date:DateTime}>
     */
    private array $postponedEarlierEvents = [];

    /**
     * The celebrations a decree adds that are superseded on their day in the year being calculated, by key: they are not
     * in the calendar, and not among its suppressed celebrations either ({@see self::handleCoincidenceDecree()}), so a
     * later row about one of them finds its day and name here. Reset with the calendar of each civil year.
     *
     * @var array<string,array{date:DateTime,name:string}>
     */
    private array $supersededDecreeEvents = [];

    /**
     * The memorials that settling a day removed because a Feast or higher was on it, by the key of that celebration,
     * each with the messages that reported it ({@see self::settleTouchedDays()}): a diocese that lowers the celebration
     * below a Feast gives them back ({@see self::restoreSettledAwayMemorials()}). Reset with the calendar of each civil
     * year.
     *
     * @var array<string,list<array{key:string,event:LiturgicalEvent,messages:list<CalendarMessage>}>>
     */
    private array $settledAwayMemorials = [];

    /**
     * The messages that say a Sunday or a weekday is superseded or replaced, by the key of that Sunday or weekday: if it
     * is kept after all, because a row left out the celebration that superseded it (#1199), they are withdrawn.
     *
     * @var array<string,list<CalendarMessage>>
     */
    private array $supersededMessages = [];

    /**
     * The year from which the Immaculate Heart of Mary is an obligatory memorial.
     *
     * The decree of the Congregation for Divine Worship of 1 January 1996 (Prot. 2376/95/L, Notitiae 32 [1996] 654-656)
     * entered it in the General Roman Calendar as an obligatory memorial, "loco memoriae ad libitum";
     * from 1970 until then it was an optional memorial.
     */
    private const IMMACULATE_HEART_OBLIGATORY_SINCE = 1996;

    /** In the order, and with the spelling, of the RequestHeaders sequence of LiturgicalCalendar.xsd. */
    private const ONLY_USEFUL_HEADERS = [
        'Accept-Language',
        'Accept',
        'Origin',
        'X-Requested-With'
    ];

    /** @var array<string,string> */
    private array $requestHeaders = [];

    /**
     * Vary for successful calendar answers: metadata.request_headers echoes Origin and X-Requested-With
     * as well as Accept and Accept-Language, so a cached body must not be reused across them.
     */
    private const VARY = 'Accept, Accept-Language, Origin, X-Requested-With';

    /** The longest a browser may reuse a successful calendar answer without revalidating. */
    private const MAX_AGE = 86400;

    /**
     * Cache-Control for successful calendar answers (200 and 304), never for errors.
     *
     * `private` because the body echoes request headers (see {@see self::VARY}) and a shared cache
     * must not hand one caller's echo to another. A browser may keep it for a day, then revalidates
     * with the ETag. A request without a year gets the current year, so its freshness stops at the
     * 1 January after the year the request selected (`$selectedYear`), 00:00 in the PHP default timezone, the one that decides the current year. The selected year is passed in rather than read from the clock again, so a request that selected the old year just before midnight is not given a full day after it.
     *
     * A worker that may still translate with the previous release's catalogues (#1227) does not store its answer in the
     * engine cache, and the browser must not keep it either (`$catalogueMayBeStale`): it revalidates every time, and
     * gets this release's names once php-fpm has reloaded.
     */
    public static function cacheControl(bool $yearExplicit, int $selectedYear, ?\DateTimeImmutable $now = null, bool $catalogueMayBeStale = false): string
    {
        if ($catalogueMayBeStale) {
            return 'private, no-cache';
        }
        $maxAge = self::MAX_AGE;
        if (!$yearExplicit) {
            $now      = $now ?? new \DateTimeImmutable('now');
            $boundary = new \DateTimeImmutable(( $selectedYear + 1 ) . '-01-01 00:00:00', $now->getTimezone());
            $maxAge   = max(0, min($maxAge, $boundary->getTimestamp() - $now->getTimestamp()));
        }
        return 'private, max-age=' . $maxAge;
    }



    /**
     * @param string[] $requestPathParams
     */
    public function __construct(array $requestPathParams = [], Rite $rite = Rite::ROMAN)
    {
        parent::__construct($requestPathParams);
        $this->rite      = $rite;
        $this->startTime = hrtime(true);
    }


    /**
     * Updates the CalendarParams object based on the settings defined in the NationalData object for the
     * NationalCalendar that has been requested. If the NationalCalendar is 'VA', it will use the default
     * settings for the Vatican, otherwise it will use the settings defined in the NationalData object for the requested year.
     *
     * @return void
     */
    private function updateSettingsBasedOnNationalCalendar(): void
    {
        // We don't check if ($this->NationalData === null) because in the case of the Vatican, we won't have $this->NationalData
        if ($this->CalendarParams->NationalCalendar === null) {
            return;
        }

        if ($this->CalendarParams->NationalCalendar === 'VA') {
            $this->CalendarParams->Epiphany                 = Epiphany::JAN6;
            $this->CalendarParams->Ascension                = Ascension::THURSDAY;
            $this->CalendarParams->CorpusChristi            = CorpusChristi::THURSDAY;
            $this->CalendarParams->Locale                   = LitLocale::LATIN;
            $this->CalendarParams->EternalHighPriest        = false;
            $this->CalendarParams->ImpededSolemnityTransfer = null;
            $this->CalendarParams->ChrismMass               = null;
            $this->CalendarParams->HolyDaysOfObligation     = [
                'Christmas'            => true,
                'Epiphany'             => true,
                'Ascension'            => true,
                'CorpusChristi'        => true,
                'MaryMotherOfGod'      => true,
                'ImmaculateConception' => true,
                'Assumption'           => true,
                'StJoseph'             => true,
                'StsPeterPaulAp'       => true,
                'AllSaints'            => true
            ];
        } else {
            if ($this->NationalData === null) {
                throw new ServiceUnavailableException(
                    '“Leave behind the senses and the operations of the intellect, and all things sensible and intelligible, and all things in the realm of being and non-being, and be raised up to the divine ray of the darkness that surpasses being.”'
                    . ' — Pseudo-Dionysius the Areopagite, Mystical Theology, Chapter 1'
                );
            }
            $settings                                       = $this->NationalData->settingsFor($this->CalendarParams->Year);
            $this->CalendarParams->Epiphany                 = $settings->epiphany;
            $this->CalendarParams->Ascension                = $settings->ascension;
            $this->CalendarParams->CorpusChristi            = $settings->corpus_christi;
            $this->CalendarParams->Assumption               = $settings->assumption;
            $this->CalendarParams->AllSaints                = $settings->all_saints;
            $this->CalendarParams->ImpededSolemnityTransfer = $settings->impeded_solemnity_transfer;
            $this->CalendarParams->ChrismMass               = $settings->chrism_mass;
            $this->CalendarParams->EternalHighPriest        = $settings->eternal_high_priest;
            $this->CalendarParams->HolyDaysOfObligation     = $settings->holydays_of_obligation;
        }
    }

    /**
     * The holy days of obligation from the First Sunday of Advent of the year being calculated, when the next liturgical
     * year begins: a national calendar's settings belong to liturgical years (#1153).
     *
     * The other settings are read for the civil year being calculated. For the days of Advent that open a liturgical
     * year, which are calculated with the civil year before, `impeded_solemnity_transfer` is therefore the setting of
     * that civil year; the others concern celebrations between January and November, never Advent.
     *
     * @return array<string,bool>|null null when no national calendar is applied, and the requested holy days are kept.
     */
    private function holyDaysOfObligationFromAdvent(): ?array
    {
        return null === $this->CalendarParams->NationalCalendar
            ? null
            : $this->NationalData?->settingsFor($this->CalendarParams->Year + 1)->holydays_of_obligation;
    }

    /**
     * Overwrites the settings the requested rite fixes, after the national and diocesan
     * layers have had their say (issue #776).
     *
     * The values come from {@see \LiturgicalCalendar\Api\Models\Calendar\Rite\RiteProfile::fixedCalendarSettings()} — the single authority
     * that {@see \LiturgicalCalendar\Api\Services\CalendarMetadataProvider::buildAmbrosianCalendarData()}
     * also reads to announce them on `/calendars`. Applying them here, before the params hash
     * that keys the engine cache is computed and before the `settings` block is echoed, is
     * what makes the announced values and the applied values the same values by construction.
     *
     * The Ambrosian temporale has no Chrism Mass, so `chrism_mass` is cleared as well, and neither applied nor echoed.
     *
     * The Roman rite fixes nothing at rite level, so this is a no-op for it and the existing
     * General Roman / national / diocesan precedence is untouched.
     *
     * For the Ambrosian rite this also *corrects* the echoed block: `epiphany`, `ascension`
     * and `corpus_christi` are already documented in the OpenAPI schema as accepted but
     * ignored under this rite (the Ambrosian temporale hardcodes all three), yet the response
     * used to echo whatever had been requested — telling a client its parameter had been
     * honoured when the calculation had ignored it. Likewise `holydays_of_obligation` used to
     * echo the Roman Can. 1246 §1 keys, several of which (`CorpusChristi`, `MaryMotherOfGod`,
     * `StJoseph`, `StsPeterPaulAp`) name days that do not exist in the Ambrosian calendar,
     * while the days actually flagged on the events were the Ambrosian ones.
     *
     * @return void
     */
    private function applyRiteFixedSettings(): void
    {
        $fixedSettings = RiteProfileFactory::forRite($this->CalendarParams->Rite)->fixedCalendarSettings();

        if (null === $fixedSettings) {
            return;
        }

        $this->CalendarParams->Epiphany                 = $fixedSettings->epiphany;
        $this->CalendarParams->Ascension                = $fixedSettings->ascension;
        $this->CalendarParams->CorpusChristi            = $fixedSettings->corpus_christi;
        $this->CalendarParams->Assumption               = null;
        $this->CalendarParams->AllSaints                = null;
        $this->CalendarParams->ImpededSolemnityTransfer = null;
        $this->CalendarParams->ChrismMass               = null;
        $this->CalendarParams->EternalHighPriest        = $fixedSettings->eternal_high_priest;
        $this->CalendarParams->HolyDaysOfObligation     = $fixedSettings->holydays_of_obligation;
    }

    /**
     * The locale to serve for a calendar that declares its own `metadata->locales`.
     *
     * Returns the locale already in hand whenever the calendar declares it. Otherwise the
     * request has asked for something this calendar has no dataset under, and what happens
     * next depends on *how* it asked (#845, and the #761 asymmetry the negotiation block in
     * {@see self::handle()} describes):
     *
     * - An explicit `locale` **parameter** is an exact selector naming a dataset. Regional
     *   calendars store their data under regional variants, so `fr` on its own does not name
     *   one of Canada's; it keeps its historical treatment and lands on the calendar's first
     *   declared locale. The match is made against the parameter as written as well as its
     *   expanded form, so a calendar that declares the bare `fr` is selected by `fr` (#1063).
     * - An **`Accept-Language` header** is a language *range*, and RFC 4647 §3.3.1 basic
     *   filtering applies: the range `fr` matches the tag `fr-CA`. The *original header* is
     *   re-negotiated here — not the tag it was already negotiated down to — because that
     *   earlier negotiation ran before the calendar was known, against the rite's candidate
     *   set (empty, i.e. the API-wide set, for the Roman rite), and widening its answer after
     *   the fact cannot recover the quality ordering or the alternatives it discarded.
     *
     * `Negotiator::pickLanguage()` answers null (rather than the fallback) when a non-empty
     * header matches nothing supported, so the coalesce below is what actually implements
     * "a range matching nothing the calendar declares lands on `locales[0]`".
     *
     * When a range matches several declared locales at equal quality — `fr` against
     * `['fr_CA', 'fr_FR']` — the negotiator keeps the first candidate to reach the winning
     * score, so the calendar's declaration order decides, the same order that supplies the
     * `locales[0]` default. An exact match still outranks any prefix match.
     *
     * @param string[] $declaredLocales The calendar's `metadata->locales`, in declaration order.
     * @return string One of `$declaredLocales`.
     */
    private function resolveCalendarLocale(array $declaredLocales): string
    {
        // An explicit parameter is matched as the client wrote it: `locale=ba` names the bare
        // `ba` dataset of a calendar declaring `["en_FR", "ba"]`, though the params object has
        // expanded it to `ba_RU` (#1063). It is checked first because the locale in hand may no
        // longer be the client's: a diocese is resolved after its nation, which may already have
        // replaced it with one of the nation's own locales.
        if (null !== $this->explicitLocale && in_array($this->explicitLocale, $declaredLocales, true)) {
            return $this->explicitLocale;
        }

        if (in_array($this->CalendarParams->Locale, $declaredLocales, true)) {
            return $this->CalendarParams->Locale;
        }

        if ($this->localeExplicitlyRequested || null === $this->request) {
            return $declaredLocales[0];
        }

        return Negotiator::pickLanguage($this->request, $declaredLocales, $declaredLocales[0])
            ?? $declaredLocales[0];
    }

    /**
     * If a Diocesan calendar is specified, we need to check if any of the settings for Epiphany, Ascension, Corpus Christi
     * have been overridden. If so, we update the CalendarParams object with the new values.
     *
     * @return void
     */
    private function updateSettingsBasedOnDiocesanCalendar(): void
    {
        if ($this->CalendarParams->DiocesanCalendar === null || $this->DiocesanData === null) {
            return;
        }

        $settings = $this->DiocesanData->settingsFor($this->CalendarParams->Year);
        if (null !== $settings) {
            foreach ($settings as $key => $value) {
                switch ($key) {
                    case 'epiphany':
                        /** @var Epiphany $value */
                        $this->CalendarParams->Epiphany = $value;
                        break;
                    case 'ascension':
                        /** @var Ascension $value */
                        $this->CalendarParams->Ascension = $value;
                        break;
                    case 'corpus_christi':
                        /** @var CorpusChristi $value */
                        $this->CalendarParams->CorpusChristi = $value;
                        break;
                    case 'assumption':
                        /** @var SundayTransfer $value */
                        $this->CalendarParams->Assumption = $value;
                        break;
                    case 'all_saints':
                        /** @var SundayTransfer $value */
                        $this->CalendarParams->AllSaints = $value;
                        break;
                    case 'chrism_mass':
                        /** @var ChrismMass $value */
                        $this->CalendarParams->ChrismMass = $value;
                        break;
                }
            }
        }

        if (count($this->DiocesanData->metadata->locales) === 1) {
            $this->CalendarParams->Locale = $this->DiocesanData->metadata->locales[0];
        } else {
            // If multiple locales are available for the diocesan calendar,
            // the desired locale should be set in the Accept-Language header.
            // That header is negotiated against this diocese's own declared locales
            // here — see self::resolveCalendarLocale() — rather than merely tested for
            // literal membership in them (#845).
            $this->CalendarParams->Locale = $this->resolveCalendarLocale($this->DiocesanData->metadata->locales);
        }
    }


    /**
     * Loads the JSON data for the specified Diocesan calendar.
     *
     * @return void
     */
    private function loadDiocesanCalendarData(): void
    {
        if ($this->CalendarParams->DiocesanCalendar === null) {
            return;
        }

        $idTransform = self::worldDioceses()->dioceseNameAndNationFromId($this->CalendarParams->DiocesanCalendar);
        if (null === $idTransform) {
            $this->message(MessageKind::DATA_ISSUE, sprintf(
                _('The name of the diocese could not be derived from the diocese ID "%s".'),
                $this->CalendarParams->DiocesanCalendar
            ));
            return;
        }

        ['diocese_name' => $dioceseName, 'country_iso' => $nation] = $idTransform;
        $this->DioceseName                                         = $dioceseName;

        if ($this->CalendarParams->Rite === Rite::AMBROSIAN) {
            // Ambrosian dioceses are not layered on top of a national calendar: the Ambrosian
            // rite has no national calendars, and CalendarParams::validateRiteCompatibility()
            // throws if NationalCalendar is set for the Ambrosian rite. Leave it null and load
            // the diocese file from the Ambrosian tree instead of the Roman tree.
            $diocesanDataFile = strtr(
                JsonData::AMBROSIAN_DIOCESAN_CALENDAR_FILE->path(),
                [
                    '{nation}'       => strtoupper($nation),
                    '{diocese}'      => $this->CalendarParams->DiocesanCalendar,
                    '{diocese_name}' => $dioceseName
                ]
            );

            $diocesanDataJson   = Utilities::jsonFileToObject($diocesanDataFile);
            $this->DiocesanData = DiocesanData::fromObject($diocesanDataJson);
            return;
        }

        $this->CalendarParams->NationalCalendar = strtoupper($nation);
        $diocesanDataFile                       = strtr(
            JsonData::DIOCESAN_CALENDAR_FILE->path(),
            [
                '{nation}'       => $this->CalendarParams->NationalCalendar,
                '{diocese}'      => $this->CalendarParams->DiocesanCalendar,
                '{diocese_name}' => $dioceseName
            ]
        );

        $diocesanDataJson   = Utilities::jsonFileToObject($diocesanDataFile);
        $this->DiocesanData = DiocesanData::fromObject($diocesanDataJson);
    }

    /**
     * The Latin-rite dioceses of the world, read once per process.
     */
    private static function worldDioceses(): CatholicDiocesesMap
    {
        if (false === isset(self::$worldDiocesesLatinRite)) {
            $worldDiocesesFile            = JsonData::FOLDER->path() . '/world_dioceses.json';
            $worldDiocesesData            = Utilities::jsonFileToObject($worldDiocesesFile);
            self::$worldDiocesesLatinRite = CatholicDiocesesMap::fromObject($worldDiocesesData);
        }

        return self::$worldDiocesesLatinRite;
    }

    /**
     * The locale of a group of dioceses: the requested one if every member and the nation, whose calendar the group is,
     * declare it ({@see DiocesanGroupRepository::sharedLocales()}), otherwise the first locale they share, as a diocese
     * falls back to its first declared locale ({@see self::resolveCalendarLocale()}). When they share none, the nation's
     * locale stays, and the group's consistency errors, reported in the calendar's messages and in `/validations`, say so.
     */
    private function resolveDiocesanGroupLocale(): void
    {
        $group = $this->CalendarParams->diocesanGroup();
        if (null === $group || null === $this->NationalData) {
            return;
        }

        $candidates = ( new DiocesanGroupRepository() )->sharedLocales($group);
        if ([] !== $candidates) {
            $this->CalendarParams->Locale = $this->resolveCalendarLocale($candidates);
        }
    }

    /**
     * Loads the calendars of the members of the requested group of dioceses, in the order of the group file.
     *
     * The group file decides who is served: a member that names another group, or none, is still served, and a diocese
     * that names this group without being listed is not. Every disagreement between the file and its members is
     * reported in a message ({@see DiocesanGroupRepository::consistencyErrors()}), and a listed diocese that has no
     * calendar, or no translation in the group's locale, is left out with a message; none of them fails the request.
     */
    private function loadDiocesanGroupMembers(): void
    {
        $group = $this->CalendarParams->diocesanGroup();
        if (null === $group) {
            return;
        }

        $repository = new DiocesanGroupRepository();
        // A listed diocese without a calendar is reported once, by the consistency errors
        $missing = $repository->missingMembers($group);
        foreach ($repository->consistencyErrors($group) as $error) {
            $this->message(MessageKind::DATA_ISSUE, sprintf(
                /**translators: 1: id of a group of dioceses, 2: what does not agree (in English) */
                _('The diocesan group %1$s does not agree with the calendars of its members: %2$s.'),
                '<b>' . $group->id . '</b>',
                $error
            ));
        }

        foreach ($group->dioceses as $dioceseId) {
            if (in_array($dioceseId, $missing, true)) {
                continue;
            }
            $this->loadDiocesanGroupMember($group, $dioceseId);
        }
    }

    /**
     * Loads the calendar of one listed member of the requested group of dioceses ({@see self::loadDiocesanGroupMembers()}),
     * or leaves the member out with a message when it has no calendar, or no translation in the group's locale.
     *
     * @param DiocesanGroupData $group The requested group of dioceses.
     * @param string $dioceseId The id of the listed diocese.
     * @return void
     */
    private function loadDiocesanGroupMember(DiocesanGroupData $group, string $dioceseId): void
    {
        $idTransform = self::worldDioceses()->dioceseNameAndNationFromId($dioceseId);
        $dataFile    = null === $idTransform ? null : strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), [
            '{nation}'       => strtoupper($idTransform['country_iso']),
            '{diocese}'      => $dioceseId,
            '{diocese_name}' => $idTransform['diocese_name']
        ]);
        if (null === $idTransform || null === $dataFile || false === is_file($dataFile)) {
            $this->message(MessageKind::DATA_ISSUE, sprintf(
                /**translators: 1: id of a diocese, 2: id of a group of dioceses */
                _('The diocese %1$s is listed in the diocesan group %2$s, but has no calendar: it is left out of the calendar of the group.'),
                '<b>' . $dioceseId . '</b>',
                '<b>' . $group->id . '</b>'
            ));
            return;
        }

        $nation   = strtoupper($idTransform['country_iso']);
        $i18nFile = strtr(
            JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(),
            ['{nation}' => $nation, '{diocese}' => $dioceseId, '{locale}' => $this->CalendarParams->Locale]
        );
        if (false === is_file($i18nFile)) {
            $this->message(MessageKind::DATA_ISSUE, sprintf(
                /**translators: 1: id of a diocese, 2: a locale, 3: id of a group of dioceses */
                _('The calendar of the diocese %1$s has no translation in the locale %2$s: it is left out of the calendar of the group %3$s.'),
                '<b>' . $dioceseId . '</b>',
                $this->CalendarParams->Locale,
                '<b>' . $group->id . '</b>'
            ));
            return;
        }

        $this->GroupMembers[] = [
            'id'     => $dioceseId,
            'name'   => $idTransform['diocese_name'],
            'nation' => $nation,
            'data'   => DiocesanData::fromObject(Utilities::jsonFileToObject($dataFile))
        ];
    }

    /**
     * Names the celebrations of a member of the group in the group's locale, and adds the member's lectionary.
     *
     * @param array{id:string,name:string,nation:string,data:DiocesanData} $member
     */
    private function applyGroupMemberI18nData(array $member): void
    {
        $tokens = ['{nation}' => $member['nation'], '{diocese}' => $member['id'], '{locale}' => $this->CalendarParams->Locale];
        $names  = Utilities::jsonFileToArray(strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), $tokens));
        if (array_filter(array_keys($names), 'is_string') !== array_keys($names) || array_filter($names, 'is_string') !== $names) {
            throw new \Exception('We expected the translations of the diocese ' . $member['id'] . ' to map strings to strings.');
        }
        /** @var array<string,string> $names */
        $member['data']->setNames($names);

        // Under the prefixed key: members may share a key with different readings, and each keeps its own
        $lectionaryFile = strtr(JsonData::DIOCESAN_CALENDAR_LECTIONARY_FILE->path(), $tokens);
        if (file_exists($lectionaryFile) && is_readable($lectionaryFile)) {
            $this->Cal::$lectionary->addSanctoraleReadingsFromFile($lectionaryFile, $member['id'] . '_');
        }
    }

    /**
     * Adds the celebrations of each member of the requested group beside those of the nation, in the order of the group
     * file: labelled, prefixed, displacing nothing ({@see DiocesanLayerMode::BESIDE}).
     */
    private function applyDiocesanGroupMembers(): void
    {
        foreach ($this->GroupMembers as $member) {
            $this->applyDiocesanCalendar($member['data'], $member['id'], $member['name'], DiocesanLayerMode::BESIDE);
        }
    }

    /**
     * For each member of the requested group whose own settings move a celebration of the Proper of Time, adds beside
     * the others, for that member only, the celebrations of the Proper of Time that its own calendar keeps on another
     * day ({@see GroupMemberSettingsLayer}). Called once per civil year calculated, after the year is complete, so that
     * the member's calendar of the same civil year is compared with it. A member whose calendar cannot be calculated
     * adds nothing, with a message: the client asked for the group, not for that diocese.
     *
     * The first time, it also reports every member whose holy days of obligation differ from the group's.
     */
    private function addGroupMembersDifferingTemporale(): void
    {
        if ([] === $this->GroupMembers) {
            return;
        }

        $temporaleKeys = array_keys(iterator_to_array($this->PropriumDeTempore));
        foreach ($this->GroupMembers as $member) {
            $memberHolyDays = null;
            $settings       = $member['data']->settingsFor($this->CalendarParams->Year);
            if (GroupMemberSettingsLayer::settingsDiffer($this->CalendarParams, $settings)) {
                $calculated = $this->calculateGroupMemberCalendar($member['id']);
                if (null !== $calculated) {
                    $layer = new GroupMemberSettingsLayer($member['id'], $member['name'], $temporaleKeys);
                    foreach ($layer->differingTemporale($this->Cal, $calculated['events']) as $key => $event) {
                        $this->Cal->addLiturgicalEvent($key, $event);
                    }
                    $memberHolyDays = $calculated['holyDays'];
                }
            }

            if (false === $this->groupHolyDaysChecked) {
                $memberHolyDays ??= $this->holyDaysOfObligationOfNation($member['nation']);
                $differing        = null === $memberHolyDays
                    ? []
                    : GroupMemberSettingsLayer::differingHolyDays($this->CalendarParams->HolyDaysOfObligation, $memberHolyDays);
                if ([] !== $differing) {
                    $this->message(MessageKind::SETTINGS, $member['id'] . ': ' . sprintf(
                        /**translators: 1: Name of the diocese, 2: comma separated keys of the holy days of obligation */
                        _('In the %1$s the holy days of obligation differ from those of the national calendar: %2$s.'),
                        $member['name'],
                        implode(', ', $differing)
                    ));
                }
            }
        }
        $this->groupHolyDaysChecked = true;
    }

    /**
     * The holy days of obligation of a member that is not calculated on its own: a diocese has none of its own, so they
     * are its nation's, which is the group's nation unless the group file lists a diocese of another nation.
     *
     * @return array<string,bool>|null null when that nation has no calendar.
     */
    private function holyDaysOfObligationOfNation(string $nation): ?array
    {
        if ($nation === $this->CalendarParams->NationalCalendar) {
            return $this->CalendarParams->HolyDaysOfObligation;
        }

        $nationalFile = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => $nation]);
        if (false === is_file($nationalFile)) {
            return null;
        }

        return NationalData::fromObject(Utilities::jsonFileToObject($nationalFile))
            ->settingsFor($this->CalendarParams->Year)->holydays_of_obligation;
    }

    /**
     * The calendar of one member of the requested group, calculated on its own with its own settings, for the civil
     * year being calculated, in the group's locale: a fresh handler for `/calendar/diocese/{id}/{year}`, which neither
     * reads nor writes the engine cache. A member is never a group, so this does not recurse.
     *
     * The member's calculation leaves nothing behind that the group's could read: it runs on a lectionary of its own,
     * and the event indexes it takes are given back (so the events it returns must be copied with
     * {@see LiturgicalEvent::copyAs()} to be served). Whatever it throws is reported in a message, and null returned.
     *
     * @return array{events:array<LiturgicalEvent>,holyDays:array<string,bool>}|null
     */
    private function calculateGroupMemberCalendar(string $dioceseId): ?array
    {
        $year       = (string) $this->CalendarParams->Year;
        $checkpoint = LiturgicalEvent::indexCheckpoint();
        $lectionary = LiturgicalEventCollection::$lectionary;
        $member     = new self(['diocese', $dioceseId, $year], Rite::ROMAN);
        $member->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $member->engineCacheBypassed = true;

        $query   = ['year_type' => YearType::CIVIL->value, 'locale' => $this->CalendarParams->Locale];
        $request = ( new ServerRequest('GET', '/calendar/diocese/' . $dioceseId . '/' . $year . '?' . http_build_query($query), ['Accept' => AcceptHeader::JSON->value]) )
            ->withQueryParams($query);
        $failure = null;
        try {
            // The member loads its own lectionary files; the group's lectionary must not see them
            LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman(LitLocale::$PRIMARY_LANGUAGE, $this->CalendarParams->lectionaryOverridesLocale());
            $response                              = $member->handle($request);
            if ($response->getStatusCode() !== StatusCode::OK->value) {
                throw new \RuntimeException('HTTP status ' . $response->getStatusCode());
            }
            $calculated = [
                'events'   => $member->Cal->getLiturgicalEventsCollection(),
                'holyDays' => $member->CalendarParams->HolyDaysOfObligation
            ];
        } catch (\Throwable $e) {
            // Whatever the member throws must not fail the group
            $failure    = $e;
            $calculated = null;
        } finally {
            LiturgicalEvent::restoreIndex($checkpoint);
            LiturgicalEventCollection::$lectionary = $lectionary;
            // The member may have been served in another locale: the group's gettext, locale and formatters are its own
            $this->prepareL10N();
        }

        if (null !== $failure) {
            // Once per member, though a liturgical year calculates it once for each civil year
            if (false === in_array($dioceseId, $this->groupMemberFailuresReported, true)) {
                $this->groupMemberFailuresReported[] = $dioceseId;
                $this->message(MessageKind::SETTINGS, $dioceseId . ': ' . sprintf(
                    /**translators: %s: id of a diocese */
                    _('The calendar of the diocese %s could not be calculated with its own settings, so the celebrations they move are not shown for it.'),
                    '<b>' . $dioceseId . '</b>'
                ));
            }
            // The reason can name paths of the server: it is logged, never published. Logging is best-effort:
            // a logs folder that cannot be written must not cost the group its calendar.
            try {
                LoggerFactory::create('calendar', null, 30, false, true, false)->error(
                    'The calendar of a member of a group of dioceses could not be calculated on its own',
                    ['diocese' => $dioceseId, 'group' => $this->CalendarParams->DiocesanGroup, 'exception' => $failure]
                );
            } catch (\Throwable) {
                // Nothing more can be done with the reason
            }
        }

        return $calculated;
    }

    /**
     * Determines if a cache file is available for the current request.
     *
     * This function will determine if a cache file is available for the current request.
     * This is done by checking if a file exists in the engine cache directory with the
     * name of the md5 hash of the serialized CalendarParams object, followed by the
     * ReturnType of the request. Invalidation is handled by the cache directory itself,
     * which is keyed by the API version and a hash of the source data (see handle()).
     *
     * @return bool true if a cache file is available, false otherwise
     */
    private function cacheFileIsAvailable(): bool
    {
        if (null === $this->CalendarParams->ReturnType) {
            throw new \InvalidArgumentException('CalendarParams->ReturnType is null.');
        }

        $paramsHash              = md5(serialize($this->CalendarParams));
        Utilities::$HASH_REQUEST = $paramsHash;
        $cacheFileName           = $paramsHash . '.' . strtolower($this->CalendarParams->ReturnType->value);
        $this->CacheFile         = $this->CachePath . $cacheFileName;
        return file_exists($this->CacheFile);
    }

    /**
     * Creates the IntlDateFormatter objects used to format dates and ordinals in output.
     *
     * This method creates the objects used to format dates and ordinals in the output of the
     * Liturgical Calendar API. The objects are configured according to the locale specified
     * in the CalendarParams object passed to the constructor of this class.
     *
     * @return void
     */
    private function createFormatters(): void
    {
        try {
            $dayOfTheWeekEnglish = \IntlDateFormatter::create(
                'en',
                \IntlDateFormatter::FULL,
                \IntlDateFormatter::NONE,
                'UTC',
                \IntlDateFormatter::GREGORIAN,
                'EEEE'
            );
        } catch (\ValueError $e) {
            // PHP 8.4+ throws ValueError for invalid locales
            throw new ServiceUnavailableException(
                sprintf(
                    'Invalid locale "%s": %s',
                    LitLocale::$PRIMARY_LANGUAGE,
                    $e->getMessage()
                )
            );
        }

        if (null === $dayOfTheWeekEnglish) {
            throw new ServiceUnavailableException(
                '"Time is like a river made up of the events which happen, and a violent stream;'
                . ' for as soon as a thing has been seen, it is carried away, and another comes in its place, and this will be carried away too."'
                . ' — Marcus Aurelius, Meditations 4.43'
            );
        }

        $this->dayOfTheWeekEnglish = $dayOfTheWeekEnglish;

        // Create the localized date formatter
        $this->localeDateFormatter = new LocaleDateFormatter(LitLocale::$RUNTIME_LOCALE);
        $this->weekdayNames        = new WeekdayNameBuilder(LitLocale::$RUNTIME_LOCALE);
    }

    /**
     * Ensure the cache directory exists and is writable.
     *
     * Creates the cache directory if it doesn't exist and normalizes $this->CachePath
     * to always have a trailing directory separator for consistent usage by call sites.
     *
     * Note: $this->CachePath must be initialized by handle() before calling this method.
     * This is used by both getGithubReleaseInfo() and prepareResponseBody().
     *
     * @throws ServiceUnavailableException If the cache directory cannot be created
     * @return void
     */
    private function ensureCachePathExists(): void
    {
        // Normalize and validate the cache path
        $cachePath = rtrim($this->CachePath, DIRECTORY_SEPARATOR);
        if ($cachePath === '') {
            throw new ServiceUnavailableException('Cache path has not been initialized.');
        }

        $resolved = realpath($cachePath);
        if ($resolved !== false) {
            // Cache directory exists - verify it's writable and fail early if not
            if (false === is_writable($resolved)) {
                throw new ServiceUnavailableException(sprintf(
                    'The cache folder %s exists but is not writable.',
                    $resolved
                ));
            }
            // Normalize CachePath with trailing separator for consistent usage
            $this->CachePath = $resolved . DIRECTORY_SEPARATOR;
            return;
        }

        // Directory doesn't exist - walk up from the target directory to find the nearest existing ancestor
        $existingAncestor = dirname($cachePath);
        while ($existingAncestor !== '' && $existingAncestor !== '.' && false === is_dir($existingAncestor)) {
            $existingAncestor = dirname($existingAncestor);
        }
        // Fall back to current directory if we walked all the way up
        if ($existingAncestor === '' || false === is_dir($existingAncestor)) {
            $existingAncestor = '.';
        }

        if (false === is_writable($existingAncestor)) {
            $description = sprintf(
                'The cache folder %s does not exist, but we cannot create it because the parent folder %s is not writable.',
                $cachePath,
                $existingAncestor
            );
            throw new ServiceUnavailableException($description);
        }

        $created = mkdir($cachePath, 0755, true);
        if (false === $created && false === is_dir($cachePath)) {
            $description = sprintf(
                'Could not create cache folder: %s. Please ensure the path is writable.',
                $cachePath
            );
            throw new ServiceUnavailableException($description);
        }

        // A freshly-created versioned dir means the source-data version (or API
        // version) changed; sibling vN-* dirs are now stale (their key will never
        // be requested again), so prune them to bound cache growth across deploys.
        if (true === $created) {
            self::pruneStaleEngineCacheVersions($cachePath);
        }

        // Normalize CachePath with trailing separator for consistent usage
        $this->CachePath = $cachePath . DIRECTORY_SEPARATOR;
    }

    /**
     * Non-throwing counterpart to {@see self::ensureCachePathExists()}, for callers
     * whose caching is a best-effort optimization rather than a hard requirement
     * (currently {@see self::getGithubReleaseInfo()}).
     *
     * Returns true when the cache directory exists (or was created) and is writable,
     * false when it cannot be prepared. A false result must never abort the response:
     * the caller keeps its in-memory data and simply skips persisting it.
     *
     * @return bool Whether the cache directory is available for writing
     */
    private function cacheDirectoryIsAvailable(): bool
    {
        try {
            $this->ensureCachePathExists();
            return true;
        } catch (ServiceUnavailableException $e) {
            $logger = LoggerFactory::create('calendar', null, 30, false, true, false);
            $logger->warning('Cache directory unavailable; proceeding without caching', [
                'reason' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * The name of the engine cache's current versioned directory, `v<API_VERSION>-<dataDigest>`, relative to
     * {@see EngineCache::DIRECTORY}. Public so the engine-cache-prune job can leave the directory requests are
     * writing to in place even when it is momentarily empty.
     */
    public static function engineCacheVersionDirectory(): string
    {
        return 'v' . str_replace('.', '_', self::API_VERSION) . '-' . self::engineCacheDataVersion();
    }

    /**
     * Short content fingerprint of everything that determines calendar output, appended to the
     * engine cache path: the source JSON (jsondata/sourcedata), the compiled gettext catalogs
     * (i18n .mo files, whose translated names are baked into the cached body), the PHP source
     * that computes the calendar (src), and composer.lock for the libraries it runs on. A deploy
     * that changes none of them keeps the cache; one that changes any of them, a code-only fix
     * included, starts a fresh directory. Until the code was part of it, a precedence or
     * serialization fix kept serving the calendars the old code had cached.
     *
     * Memoised in a static, so it is computed once per request under PHP-FPM or `php -S`
     * (about 10 ms for the whole set) and once per process in long-running workers.
     */
    private static function engineCacheDataVersion(): string
    {
        if (null === self::$engineCacheDataVersion) {
            $root                         = Router::$apiFilePath;
            self::$engineCacheDataVersion = self::computeEngineCacheDataVersion(self::engineCacheInputs($root), $root);
        }
        return self::$engineCacheDataVersion;
    }

    /**
     * What the engine cache digest covers, as {@see self::computeEngineCacheDataVersion()} takes it:
     * a directory or a single file under $root, mapped to the extension of the files to hash.
     *
     * @return array<string,string>
     */
    public static function engineCacheInputs(string $root): array
    {
        return [
            $root . 'jsondata/sourcedata' => 'json',
            $root . 'i18n'                => 'mo',
            $root . 'src'                 => 'php',
            $root . 'composer.lock'       => 'lock',
        ];
    }

    /**
     * Pure, deterministic 12-hex digest of every file with the given extension
     * under each directory (or of the file itself, when a path names a file),
     * keyed by its path relative to $root (so the digest is stable across deploy
     * locations such as api/dev vs api/v5).
     *
     * Exposed for testing; production callers use {@see self::engineCacheDataVersion()}.
     *
     * @param array<string,string> $dirsByExtension absolute directory or file => file extension to include
     */
    public static function computeEngineCacheDataVersion(array $dirsByExtension, string $root): string
    {
        $entries = [];
        foreach ($dirsByExtension as $dir => $extension) {
            if (is_file($dir)) {
                $iterator = [new \SplFileInfo($dir)];
            } elseif (is_dir($dir)) {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
                );
            } else {
                continue;
            }
            foreach ($iterator as $fileInfo) {
                if (false === ( $fileInfo instanceof \SplFileInfo ) || false === $fileInfo->isFile()) {
                    continue;
                }
                if (strtolower($fileInfo->getExtension()) !== $extension) {
                    continue;
                }
                $absolute = $fileInfo->getPathname();
                $digest   = hash_file('sha256', $absolute);
                if (false === $digest) {
                    continue;
                }
                $relative           = str_starts_with($absolute, $root)
                    ? substr($absolute, strlen($root))
                    : $absolute;
                $entries[$relative] = $digest;
            }
        }
        ksort($entries);
        $payload = '';
        foreach ($entries as $relative => $digest) {
            $payload .= $relative . ':' . $digest . "\n";
        }
        return substr(hash('sha256', $payload), 0, 12);
    }

    /**
     * Create a versioned engine cache directory for a handler other than this one (`/easter`
     * caches in its `easter/` folder), with the sweep {@see self::ensureCachePathExists()} runs:
     * whichever request creates the directory removes the stale sibling versions. A handler that
     * made the directory with its own `mkdir()` would leave the siblings behind, since a later
     * calendar request finds the directory there and skips the sweep. Best-effort: returns
     * whether the directory exists afterwards, and never throws.
     */
    public static function createEngineCacheVersionDirectory(string $versionDir): bool
    {
        if (is_dir($versionDir)) {
            return true;
        }
        $created = @mkdir($versionDir, 0755, true);
        if ($created) {
            self::pruneStaleEngineCacheVersions($versionDir);
        }
        return $created || is_dir($versionDir);
    }

    /**
     * Remove sibling versioned engine-cache dirs (vN-*) other than $currentVersionDir.
     * Best-effort: concurrent workers may race, so filesystem errors are ignored.
     */
    private static function pruneStaleEngineCacheVersions(string $currentVersionDir): void
    {
        $keep     = basename($currentVersionDir);
        $siblings = glob(dirname($currentVersionDir) . DIRECTORY_SEPARATOR . 'v*', GLOB_ONLYDIR);
        if (false === $siblings) {
            return;
        }
        foreach ($siblings as $sibling) {
            if (basename($sibling) !== $keep && is_dir($sibling)) {
                self::removeDirectoryTree($sibling);
            }
        }
    }

    /**
     * Recursively delete a directory tree. Best-effort (filesystem errors suppressed).
     */
    private static function removeDirectoryTree(string $dir): void
    {
        // The iterator throws, rather than warns, on a folder it cannot open: an unreadable one,
        // or one another worker removed first. The sweep runs on the response path (a calendar
        // or `/easter` request that created a version directory), so it gives up on that tree
        // instead; the engine-cache-prune job will meet whatever is left.
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $fileInfo) {
                if (false === ( $fileInfo instanceof \SplFileInfo )) {
                    continue;
                }
                if ($fileInfo->isDir()) {
                    @rmdir($fileInfo->getPathname());
                } else {
                    @unlink($fileInfo->getPathname());
                }
            }
        } catch (\UnexpectedValueException) {
            return;
        }
        @rmdir($dir);
    }

    /**
     * Validate whether the year requested is earlier than 1970
     *
     * 1970 is the year in which the Prima Editio Typica of the Roman Missal was published
     *   and the General Norms were promulgated with the Motu Proprio "Mysterii Paschali".
     *   See {@link https://w2.vatican.va/content/paul-vi/en/motu_proprio/documents/hf_p-vi_motu-proprio_19690214_mysterii-paschalis.html}.
     * This method will set the response status code to **400 Bad Request error** if the year
     *   is earlier than 1970.
     */
    private function validateMinMaxYear(): void
    {
        if ($this->CalendarParams->Year < 1970) {
            $message = sprintf(
                _('Only years from 1970 and after are supported. You tried requesting the year %d.'),
                $this->CalendarParams->Year
            );
            throw new ValidationException($message);
        }
        if ($this->CalendarParams->Year > 9999) {
            $message = sprintf(
                _('Only years until 9999 are supported. You tried requesting the year %d.'),
                $this->CalendarParams->Year
            );
            throw new ValidationException($message);
        }
    }

    /**
     * Loads localization data stored in JSON format from a file in the
     * `{JsonData::MISSALS_FOLDER}/propriumdetempore/i18n` directory, named according to the locale
     * specified in LitLocale::$PRIMARY_LANGUAGE.
     *
     * If the file does not exist, or if there is an error decoding the
     * JSON data, a 503 Service Unavailable error is thrown.
     *
     * @return array<string,string> The loaded data, or null if there was an error.
     */
    private function loadPropriumDeTemporeI18nData(): array
    {
        $locale                    = LitLocale::$PRIMARY_LANGUAGE;
        $propriumDeTemporeI18nFile = strtr(
            JsonData::MISSAL_I18N_FILE->path(),
            ['{missal_folder}' => 'propriumdetempore', '{locale}' => $locale]
        );

        $propriumDeTemporeI18nArr = Utilities::jsonFileToArray($propriumDeTemporeI18nFile);
        if (array_filter(array_keys($propriumDeTemporeI18nArr), 'is_string') !== array_keys($propriumDeTemporeI18nArr)) {
            throw new \Exception('We expected all the keys of the array to be strings.');
        }
        if (array_filter($propriumDeTemporeI18nArr, 'is_string') !== $propriumDeTemporeI18nArr) {
            throw new \Exception('We expected all the values of the array to be strings.');
        }
        /** @var array<string,string> $propriumDeTemporeI18nArr */
        return $propriumDeTemporeI18nArr;
    }

    /**
     * Retrieve Higher Ranking Solemnities from Proprium de Tempore
     */
    private function loadPropriumDeTemporeData(): void
    {
        if ($this->CalendarParams->Rite === Rite::AMBROSIAN) {
            $this->loadAmbrosianPropriumDeTemporeData();
            return;
        }

        $propriumDeTemporeFile = strtr(
            JsonData::MISSAL_FILE->path(),
            ['{missal_folder}' => 'propriumdetempore']
        );

        $PropriumDeTempore       = Utilities::jsonFileToObjectArray($propriumDeTemporeFile);
        $PropriumDeTemporeI18n   = $this->loadPropriumDeTemporeI18nData();
        $this->PropriumDeTempore = PropriumDeTemporeMap::fromObject($PropriumDeTempore);
        $this->PropriumDeTempore->setNames($PropriumDeTemporeI18n);
    }

    /**
     * Loads localization data stored in JSON format from a file in the
     * `{JsonData::AMBROSIAN_TEMPORALE_I18N_FOLDER}` directory, named according to
     * the given locale.
     *
     * If the file does not exist, or if there is an error decoding the
     * JSON data, a 503 Service Unavailable error is thrown.
     *
     * @param string $locale The locale to load the i18n data for (must be one of the
     *                       locales the Ambrosian Proprium de Tempore i18n data ships with).
     * @return array<string,string> The loaded data.
     */
    private function loadAmbrosianPropriumDeTemporeI18nData(string $locale): array
    {
        $ambrosianPropriumDeTemporeI18nFile = strtr(
            JsonData::AMBROSIAN_TEMPORALE_I18N_FILE->path(),
            ['{locale}' => $locale]
        );

        $ambrosianPropriumDeTemporeI18nArr = Utilities::jsonFileToArray($ambrosianPropriumDeTemporeI18nFile);
        if (array_filter(array_keys($ambrosianPropriumDeTemporeI18nArr), 'is_string') !== array_keys($ambrosianPropriumDeTemporeI18nArr)) {
            throw new \Exception('We expected all the keys of the array to be strings.');
        }
        if (array_filter($ambrosianPropriumDeTemporeI18nArr, 'is_string') !== $ambrosianPropriumDeTemporeI18nArr) {
            throw new \Exception('We expected all the values of the array to be strings.');
        }
        /** @var array<string,string> $ambrosianPropriumDeTemporeI18nArr */
        return $ambrosianPropriumDeTemporeI18nArr;
    }

    /**
     * Retrieve the Ambrosian Proprium de Tempore data, along with its i18n data.
     *
     * The Ambrosian Proprium de Tempore i18n data only ships `it` and `la` locales
     * (see `jsondata/sourcedata/rite/ambrosian/missals/propriumdetempore/i18n`). If the
     * requested primary language isn't one of those, we fall back to Italian (`it`)
     * rather than failing the request, mirroring how the Vatican/General Roman
     * Calendar distinction elsewhere in this handler defaults to a sensible locale
     * instead of forcing an unavailable one.
     */
    private function loadAmbrosianPropriumDeTemporeData(): void
    {
        $ambrosianPropriumDeTemporeFile = JsonData::AMBROSIAN_TEMPORALE_FILE->path();

        $locale = LitLocale::$PRIMARY_LANGUAGE;
        if (false === in_array($locale, ['it', 'la'], true)) {
            $locale = 'it';
        }

        $PropriumDeTempore       = Utilities::jsonFileToObjectArray($ambrosianPropriumDeTemporeFile);
        $PropriumDeTemporeI18n   = $this->loadAmbrosianPropriumDeTemporeI18nData($locale);
        $this->PropriumDeTempore = PropriumDeTemporeMap::fromObject($PropriumDeTempore);
        $this->PropriumDeTempore->setNames($PropriumDeTemporeI18n);
    }

    /**
     * Adds every comune Ambrosian sanctorale event to `$this->Cal`.
     *
     * Unlike the Roman check-before-add convention (`hasRankAtLeast()` / `handleCoincidence()`),
     * the Ambrosian assembly model adds every sanctorale row unconditionally and defers
     * coincidence resolution to a later precedence-resolution pass (Plan 7, Task 5). The only
     * thing guarded here is an `event_key` collision against an event already present in
     * `$this->Cal` — i.e. one added by the Proprium de Tempore load/engine that runs earlier in
     * the pipeline — because `LiturgicalEventCollection::addLiturgicalEvent()` is keyed by
     * `event_key` and would otherwise silently overwrite the earlier (temporale) definition.
     *
     * Audit finding (Plan 7 Task 4, Step 1): three keys are declared in BOTH
     * `propriumdesanctis_2024/propriumdesanctis_2024.json` and `propriumdetempore/propriumdetempore.json`
     * — `Christmas`, `Circoncisione`, `Epiphany` — and all three remain present in
     * `$this->Cal` after `AmbrosianTemporale::buildTemporale()` runs (verified: none of them are
     * later removed/renamed by the temporale engine). So the skip branch below is not merely
     * defensive: for a real Ambrosian request it is expected to trigger on exactly these three
     * keys, with the temporale definition (added earlier in the pipeline) winning each time.
     *
     * Every added event is given the Task 2 empty-readings placeholder
     * ({@see AmbrosianReadings::empty()}), since there is currently no Ambrosian lectionary data
     * source in this codebase and the response schema requires every `LiturgicalEvent` to carry
     * a `readings` property.
     *
     * Not called from `calculateUniversalCalendar()` (that method is Roman-only and Task 4 must
     * not touch it) — called from Plan 7 Task 9's `calculateAmbrosianCalendar()` orchestrator,
     * assembled together with Tasks 3, 5-8. Also exercised directly (via reflection) by
     * `CalendarHandlerAmbrosianSanctoraleLoadTest`.
     */
    private function addAmbrosianSanctoraleToCalendar(): void
    {
        $year      = $this->CalendarParams->Year;
        $selection = ( new AmbrosianMissalResolver() )->selectSanctoraleEdition($year);
        $edition   = $selection->effective;

        if ($selection->isSubstituted()) {
            $this->message(MessageKind::INFO, sprintf(
                /**translators:
                 * 1. Requested civil year
                 * 2. Name of the Ambrosian Missal edition in force for that year
                 * 3. Name of the Ambrosian Missal edition the sanctorale was actually read from
                 */
                _('The sanctorale for the year %1$d was taken from the %3$s: this API does not yet hold the proper of the %2$s, which is the edition in force for that year.'),
                $year,
                AmbrosianMissal::getName($selection->requested),
                AmbrosianMissal::getName($selection->effective)
            ));
        }

        $locale = LitLocale::$PRIMARY_LANGUAGE;
        if (false === in_array($locale, ['it', 'la'], true)) {
            $locale = 'it';
        }

        $sanctoraleMap = ( new AmbrosianSanctoraleLoader() )->load($edition, $locale);

        foreach ($sanctoraleMap as $key => $propriumDeSanctisEvent) {
            if (null !== $this->Cal->getLiturgicalEvent($key)) {
                $this->message(MessageKind::DATA_ISSUE, eventKeys: [$key], text: sprintf(
                    /**translators:
                     * 1. Event key of the Ambrosian comune sanctorale event that was skipped
                     * 2. Name of the Ambrosian Missal edition the sanctorale event was read from
                     */
                    _('The Ambrosian comune sanctorale event `%1$s` from the %2$s was skipped because a liturgical event with the same key was already defined by the Proprium de Tempore, which takes precedence.'),
                    $key,
                    AmbrosianMissal::getName($edition)
                ));
                continue;
            }

            $propriumDeSanctisEvent->setDate(
                DateTime::fromFormat($propriumDeSanctisEvent->day . '-' . $propriumDeSanctisEvent->month . '-' . $year)
            );

            // Must run after setDate() and before the LiturgicalEvent is built: the conditions
            // are date-dependent, and LiturgicalEvent::__construct() derives `color_lcl` from
            // whatever `color` it is handed (issue #781). A no-op for events with no ad libitum
            // colours, which is every event but the Ambrosian AllSouls today.
            $propriumDeSanctisEvent->resolveAdLibitumColors();

            $litEvent = LiturgicalEvent::fromObject($propriumDeSanctisEvent);
            $litEvent->setReadings(AmbrosianReadings::empty());
            $this->Cal->addLiturgicalEvent($key, $litEvent);
        }
    }

    /**
     * Overlays a requested Ambrosian diocesan calendar onto `$this->Cal`.
     *
     * Unlike the Roman diocesan model (`applyDiocesanCalendar()`), which prefixes both the
     * `event_key` and the `name` with the diocese so diocesan events coexist alongside the
     * national/comune event of the same underlying feast, the Ambrosian assembly model dispatches
     * each row in `$this->DiocesanData->litcal` (within its `since_year`/`until_year` window) by
     * its action:
     *
     * - A `createNew` row is built into a `LiturgicalEvent` under its own plain `event_key`,
     *   stamped with the readings placeholder matching its own grade
     *   ({@see AmbrosianReadings::forGrade()}), and added to `$this->Cal` — unless that key is
     *   already occupied (typically by a comune sanctorale event), in which case the row is a
     *   data-authoring error: it is skipped and a message is recorded naming the diocese, the
     *   event key, and the year, pointing the author at `setProperty` instead. `createNew` is for
     *   celebrations that do not already exist in the calendar; overriding one that does is what
     *   `setProperty` is for.
     * - A `setProperty` row (`DiocesanLitCalItemSetPropertyGrade`/`Name`/`Common`) is dispatched to
     *   {@see self::applyAmbrosianDiocesanSetProperty()}, which mutates an event a previous stage
     *   already placed in `$this->Cal` — normally a comune sanctorale definition added a few lines
     *   earlier by {@see self::addAmbrosianSanctoraleToCalendar()} — in place via
     *   `LiturgicalEventCollection::setProperty()`, rather than removing and re-adding it.
     *
     * **Names:** `handle()`'s Ambrosian branch does not call `applyCalendarI18nData()` (that method
     * is wired only into the Roman branch), so diocesan event names would otherwise never be set —
     * `LiturgicalEventData::$name` is a non-nullable typed property with no default, and
     * `LiturgicalEvent::fromObject()` reads it unconditionally, so leaving it unset would be a
     * fatal error, not merely a blank name. The Ambrosian diocesan source tree ships the same
     * shape as the Roman one: a flat `event_key => name` translations file per locale under
     * `.../{nation}/{diocese}/i18n/{locale}.json` (confirmed on disk for `milano_it`, `lugano_ch`,
     * `bergam_it`, `novara_it` — no `i18n` block is embedded in the main calendar JSON itself, so
     * `DiocesanData::applyTranslations()`, which reads from `DiocesanData->i18n`, is not usable
     * here; `DiocesanData->i18n` is left uninitialized). This mirrors
     * `applyCalendarI18nData()`'s Roman diocesan branch: load that file for the resolved locale and
     * call `DiocesanData::setNames()`, which sets `->liturgical_event->name` on every item in the
     * collection directly from the flat translations array.
     *
     * The locale is resolved the same way {@see self::addAmbrosianSanctoraleToCalendar()} resolves
     * the sanctorale locale — from `LitLocale::$PRIMARY_LANGUAGE` (`it`/`la`) — but then mapped to
     * the full locale string the diocesan i18n filenames actually use (`it` → `it_IT`, `la` →
     * `la_VA`), since (unlike the sanctorale/temporale i18n files, which are named `it.json`/
     * `la.json`) the diocesan i18n files reuse the Roman diocesan-calendar i18n naming convention.
     * If the mapped locale isn't one of the diocese's declared `metadata->locales`, falls back to
     * the first declared locale (mirroring `updateSettingsBasedOnDiocesanCalendar()`'s fallback).
     *
     * Every event this method adds or modifies is given the placeholder matching its own grade
     * ({@see AmbrosianReadings::forGrade()}) — festive (5-field) from FEAST upward, ferial
     * (4-field) below — rather than unconditionally stamping the festive shape regardless of
     * grade.
     *
     * Early-returns when `$this->DiocesanData === null` (no diocese requested), so comune-only
     * Ambrosian calendars are entirely unaffected — this is required for output stability on
     * every existing comune-only Ambrosian test/response.
     *
     * Not called from `calculateUniversalCalendar()` (that method is Roman-only) — called from
     * Plan 8b Task 9's `calculateAmbrosianCalendar()` orchestrator, sequenced immediately after
     * `addAmbrosianSanctoraleToCalendar()` (so the comune definitions this overlay may replace are
     * already in `$this->Cal`) and before `backfillAmbrosianReadingsPlaceholder()` (which only
     * backfills events that don't yet carry a `readings` property — moot here since every event
     * this method touches already gets one, but keeping the call before that backfill keeps the
     * "every event has readings by the end of this block" invariant easy to reason about). Also
     * exercised directly (via reflection) by `CalendarHandlerAmbrosianDiocesanTest`.
     */
    private function applyAmbrosianDiocesanCalendar(): void
    {
        if (null === $this->DiocesanData) {
            return;
        }
        // Captured once into a local so PHPStan's null-narrowing survives the intervening method
        // calls below (interpretStrtotime(), DateTime::fromFormat(), etc. invalidate narrowing of
        // the $this->DiocesanData property itself, the same reason applyAmbrosianDiocesanSetProperty()
        // re-checks for null rather than relying on the caller's guard).
        $diocesanData = $this->DiocesanData;

        $locale = self::ambrosianDiocesanLocale($diocesanData);

        $i18nFile = strtr(
            JsonData::AMBROSIAN_DIOCESAN_CALENDAR_I18N_FILE->path(),
            [
                '{nation}'  => $diocesanData->metadata->nation,
                '{diocese}' => $diocesanData->metadata->diocese_id,
                '{locale}'  => $locale
            ]
        );

        $diocesanData->setNames(self::namesFromI18nFile($i18nFile));

        $year = $this->CalendarParams->Year;

        foreach ($diocesanData->litcal as $litCalItem) {
            $this->applyAmbrosianDiocesanRow($litCalItem, $diocesanData, $year);
        }
    }

    /**
     * Ambrosian rite only: applies one row of a diocesan calendar, when it applies to the requested year: a
     * `setProperty` row changes a celebration of the calendar, a `createNew` row adds one, and a `makePatron` row is
     * refused.
     *
     * @param DiocesanLitCalItem $litCalItem The row.
     * @param DiocesanData $diocesanData The Ambrosian diocese's data.
     * @param int $year The requested calendar year.
     * @return void
     * @throws InternalServerErrorException For a `makePatron` row.
     */
    private function applyAmbrosianDiocesanRow(DiocesanLitCalItem $litCalItem, DiocesanData $diocesanData, int $year): void
    {
        $meta = $litCalItem->metadata;
        // until_year is exclusive, as in every layer: the row no longer applies from that year
        if ($year < $meta->since_year || ( null !== $meta->until_year && $year >= $meta->until_year )) {
            return;
        }

        $liturgicalEvent = $litCalItem->liturgical_event;

        if (
            $liturgicalEvent instanceof DiocesanLitCalItemSetPropertyGrade
            || $liturgicalEvent instanceof DiocesanLitCalItemSetPropertyName
            || $liturgicalEvent instanceof DiocesanLitCalItemSetPropertyCommon
        ) {
            $this->applyAmbrosianDiocesanSetProperty($liturgicalEvent);
            return;
        }

        if ($liturgicalEvent instanceof DiocesanLitCalItemMakePatron) {
            throw new InternalServerErrorException(
                'The `makePatron` action is not supported for Ambrosian rite diocesan calendars. Offending event key: ' . $liturgicalEvent->event_key
            );
        }

        $this->createAmbrosianDiocesanEvent($liturgicalEvent, $diocesanData, $year);
    }

    /**
     * Ambrosian rite only: the locale of a diocese's translated names, `it_IT` or, when the primary language is Latin,
     * `la_VA`; or the diocese's first declared locale when it does not declare that one.
     *
     * @param DiocesanData $diocesanData The Ambrosian diocese's data.
     * @return string
     */
    private static function ambrosianDiocesanLocale(DiocesanData $diocesanData): string
    {
        $locale = match (LitLocale::$PRIMARY_LANGUAGE) {
            'la'    => 'la_VA',
            default => 'it_IT',
        };
        if (false === in_array($locale, $diocesanData->metadata->locales, true)) {
            $locale = $diocesanData->metadata->locales[0];
        }
        return $locale;
    }

    /**
     * Ambrosian rite only: adds the celebration a diocesan `createNew` row declares, with the Ambrosian readings of its
     * grade, unless its date cannot be computed or an event with its key is already in the calendar, which is reported.
     *
     * @param DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent The row's celebration.
     * @param DiocesanData $diocesanData The Ambrosian diocese's data.
     * @param int $year The requested calendar year.
     * @return void
     */
    private function createAmbrosianDiocesanEvent(
        DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent,
        DiocesanData $diocesanData,
        int $year
    ): void {
        if ($liturgicalEvent->isMobile()) {
            /** @var DiocesanLitCalItemCreateNewMobile $liturgicalEvent */
            $currentLitEventDate = $this->interpretStrtotime($liturgicalEvent);
        } else {
            /** @var DiocesanLitCalItemCreateNewFixed $liturgicalEvent */
            $currentLitEventDate = DateTime::fromFormat($liturgicalEvent->day . '-' . $liturgicalEvent->month . '-' . $year);
        }

        if (false === $currentLitEventDate) {
            // interpretStrtotime() already pushed an explanatory message onto $this->Messages.
            return;
        }

        $liturgicalEvent->setDate($currentLitEventDate);

        if (null !== $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key)) {
            $this->message(MessageKind::DATA_ISSUE, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                /**translators: 1. Diocese name, 2. Event key, 3. Requested calendar year */
                _('The diocesan calendar of %1$s tried to declare a new liturgical event `%2$s` for the year %3$d, but an event with that key already exists in the calendar. To override an existing celebration, use a `setProperty` row (`grade`, `name`, or `common`) instead of re-declaring it with `createNew`. The declaration was skipped.'),
                $diocesanData->metadata->diocese_name,
                $liturgicalEvent->event_key,
                $year
            ));
            return;
        }

        $litEvent = LiturgicalEvent::fromObject($liturgicalEvent);
        $litEvent->setReadings(AmbrosianReadings::forGrade($litEvent->grade));
        $this->Cal->addLiturgicalEvent($liturgicalEvent->event_key, $litEvent);
    }

    /**
     * Applies a single Ambrosian diocesan `setProperty` row to `$this->Cal`.
     *
     * Unlike a createNew row, this modifies an event that a previous stage already placed in the
     * calendar — normally a comune sanctorale definition added by
     * {@see self::addAmbrosianSanctoraleToCalendar()}. The grade change flows through
     * `LiturgicalEventCollection::setProperty()`, which keeps the per-grade sub-collections
     * consistent, so nothing has to be removed and re-added and the comune event never surfaces
     * as a suppressed celebration.
     *
     * A grade change also re-stamps the readings placeholder, since the festive/ferial shape is
     * derived from the grade ({@see AmbrosianReadings::forGrade()}).
     *
     * When the target key is not in this year's calendar the row is a no-op and an explanatory
     * message is recorded, rather than the whole request failing on that particular row.
     * This only covers a key absent from *this year's calendar*: `applyAmbrosianDiocesanCalendar()`
     * calls `DiocesanData::setNames()` over every row in `$litcal` before the dispatch loop that
     * reaches this method runs, and `setNames()` throws an uncaught `\ValueError` for any
     * `event_key` with no entry in the diocese's i18n file — so a typo'd `event_key` (one that
     * exists nowhere at all) still fatals the request before this method's own guard is ever
     * reached.
     */
    private function applyAmbrosianDiocesanSetProperty(
        DiocesanLitCalItemSetPropertyGrade|DiocesanLitCalItemSetPropertyName|DiocesanLitCalItemSetPropertyCommon $liturgicalEvent
    ): void {
        if (null === $this->DiocesanData) {
            // Defensive only: the sole caller (applyAmbrosianDiocesanCalendar()) already returns
            // early when $this->DiocesanData is null, so this method is never reached without it.
            return;
        }

        $key                     = $liturgicalEvent->event_key;
        $existingLiturgicalEvent = $this->Cal->getLiturgicalEvent($key);

        if (null === $existingLiturgicalEvent) {
            $this->message(MessageKind::DATA_ISSUE, eventKeys: [$key], text: sprintf(
                /**translators: 1. Diocese name, 2. Event key, 3. Requested calendar year */
                _('The diocesan calendar of %1$s tried to modify the liturgical event `%2$s`, but no such event exists in the calendar for the year %3$d. The modification was skipped.'),
                $this->DiocesanData->metadata->diocese_name,
                $key,
                $this->CalendarParams->Year
            ));
            return;
        }

        // No `default` arm, deliberately: PHPStan proves the three conditions below are exhaustive
        // over the closed union type declared for $liturgicalEvent, so a `default => throw` would be
        // reported as unreachable dead code. Omitting it keeps today's exhaustiveness proof
        // error-free while still failing loudly the moment it stops being true: if a fourth
        // DiocesanLitCalItemSetProperty* subtype ever joins the union without a matching arm here,
        // PHPStan re-flags this match as non-exhaustive (`match.unhandled`) at analysis time, and at
        // runtime `match` itself throws `\UnhandledMatchError` rather than silently falling through
        // to (mis-applying) whichever branch happened to be written last.
        match (true) {
            $liturgicalEvent instanceof DiocesanLitCalItemSetPropertyGrade => $this->applySetPropertyGrade($key, $liturgicalEvent, $existingLiturgicalEvent),
            $liturgicalEvent instanceof DiocesanLitCalItemSetPropertyCommon => $this->applySetPropertyCommon($key, $liturgicalEvent),
            $liturgicalEvent instanceof DiocesanLitCalItemSetPropertyName => $this->applySetPropertyName($key, $liturgicalEvent),
        };
    }

    /**
     * Applies a `setProperty:grade` row's grade change and its readings re-stamp together.
     *
     * Pulled out of the `match` in {@see self::applyAmbrosianDiocesanSetProperty()} because a
     * `match` arm must be a single expression, and this branch is the only one of the three that
     * needs two statements (the property write and the readings re-stamp).
     *
     * `LiturgicalEventCollection::setProperty()` returns `false` (and leaves the event untouched)
     * when the requested grade is already the event's current grade, so the readings re-stamp is
     * gated on that return value: re-stamping unconditionally would decouple the readings shape
     * from whether the grade write it is supposed to follow actually happened. A `false` return
     * here means the diocesan override was redundant, so it is surfaced as a message rather than
     * silently doing nothing.
     */
    private function applySetPropertyGrade(
        string $key,
        DiocesanLitCalItemSetPropertyGrade $liturgicalEvent,
        LiturgicalEvent $existingLiturgicalEvent
    ): void {
        if (null === $this->DiocesanData) {
            // Defensive only: the sole caller (applyAmbrosianDiocesanSetProperty()) is only ever
            // reached when $this->DiocesanData is non-null.
            return;
        }

        if ($this->Cal->setProperty($key, 'grade', $liturgicalEvent->grade)) {
            $existingLiturgicalEvent->setReadings(AmbrosianReadings::forGrade($liturgicalEvent->grade));
        } else {
            $this->message(MessageKind::DATA_ISSUE, date: $this->Cal->getLiturgicalEvent($key)?->date, eventKeys: [$key], text: sprintf(
                /**translators: 1. Diocese name, 2. Event key, 3. Requested calendar year */
                _('The diocesan calendar of %1$s declared a `setProperty:grade` override for the liturgical event `%2$s` for the year %3$d, but the grade was already set to that value. The override had no effect.'),
                $this->DiocesanData->metadata->diocese_name,
                $key,
                $this->CalendarParams->Year
            ));
        }
    }

    /**
     * Applies a `setProperty:common` row's Common change.
     *
     * A redundant override — one whose Common the event already carries — is surfaced as a message
     * rather than silently doing nothing, matching {@see self::applySetPropertyGrade()} and the
     * absent-key branch in {@see self::applyAmbrosianDiocesanSetProperty()}.
     *
     * That redundancy is `LiturgicalEventCollection::setProperty()`'s `false` return, exactly as it
     * is for the grade and name arms. It used to need a serialized-value comparison here instead,
     * because `setProperty()` compared object values by identity and so reported success for a
     * freshly built `LitCommons` carrying exactly the same Commons; it now compares by value (#872).
     */
    private function applySetPropertyCommon(
        string $key,
        DiocesanLitCalItemSetPropertyCommon $liturgicalEvent
    ): void {
        if (null === $this->DiocesanData) {
            // Defensive only: the sole caller (applyAmbrosianDiocesanSetProperty()) is only ever
            // reached when $this->DiocesanData is non-null.
            return;
        }

        if (false === $this->Cal->setProperty($key, 'common', $liturgicalEvent->common)) {
            $this->message(MessageKind::DATA_ISSUE, date: $this->Cal->getLiturgicalEvent($key)?->date, eventKeys: [$key], text: sprintf(
                /**translators: 1. Diocese name, 2. Event key, 3. Requested calendar year */
                _('The diocesan calendar of %1$s declared a `setProperty:common` override for the liturgical event `%2$s` for the year %3$d, but the Common was already set to that value. The override had no effect.'),
                $this->DiocesanData->metadata->diocese_name,
                $key,
                $this->CalendarParams->Year
            ));
        }
    }

    /**
     * Applies a `setProperty:name` row's name change.
     *
     * `LiturgicalEventCollection::setProperty()` returns `false` when the requested name is
     * already the event's current name; that is surfaced as a message rather than silently
     * doing nothing, matching {@see self::applySetPropertyGrade()} and the absent-key branch in
     * {@see self::applyAmbrosianDiocesanSetProperty()}.
     */
    private function applySetPropertyName(string $key, DiocesanLitCalItemSetPropertyName $liturgicalEvent): void
    {
        if (null === $this->DiocesanData) {
            // Defensive only: the sole caller (applyAmbrosianDiocesanSetProperty()) is only ever
            // reached when $this->DiocesanData is non-null.
            return;
        }

        if (false === $this->Cal->setProperty($key, 'name', $liturgicalEvent->name)) {
            $this->message(MessageKind::DATA_ISSUE, date: $this->Cal->getLiturgicalEvent($key)?->date, eventKeys: [$key], text: sprintf(
                /**translators: 1. Diocese name, 2. Event key, 3. Requested calendar year */
                _('The diocesan calendar of %1$s declared a `setProperty:name` override for the liturgical event `%2$s` for the year %3$d, but the name was already set to that value. The override had no effect.'),
                $this->DiocesanData->metadata->diocese_name,
                $key,
                $this->CalendarParams->Year
            ));
        }
    }

    /**
     * Runs Ambrosian same-day precedence resolution (coincidence ranking, suppression, and the
     * Tabella dei giorni liturgici transfer rules) over `$this->Cal`.
     *
     * Builds a `PrecedenceContext` wrapping `$this->Cal`, `$this->CalendarParams`,
     * `$this->localeDateFormatter`, and the by-ref `$this->Messages` sink, and hands it to
     * `AmbrosianPrecedenceResolver::resolve()` (Plan 4).
     *
     * **Ordering:** this MUST run AFTER `LiturgicalEventCollection::stampAmbrosianSeasonOnSanctorale()`
     * (Plan 7 Task 6) — the resolver's season-gated transfer rules (e.g. the privileged-Sunday
     * checks that gate the Advent/Lent/Easter Solemnity transfer branches) read `liturgical_season`,
     * which is `null` on every comune sanctorale event until that pass stamps it from a co-located
     * temporale event.
     *
     * Not called from `calculateUniversalCalendar()` (that method is Roman-only) — called from
     * Plan 7 Task 9's `calculateAmbrosianCalendar()` orchestrator, sequenced after Tasks 3/4/6
     * (Proprium de Tempore load, temporale engine, comune sanctorale, season stamping). Also
     * exercised directly (via reflection) by `CalendarHandlerAmbrosianPrecedenceResolverTest`.
     */
    private function resolveAmbrosianPrecedence(): void
    {
        $ctx = new PrecedenceContext(
            $this->Cal,
            $this->CalendarParams,
            $this->localeDateFormatter,
            $this->Messages
        );

        ( new AmbrosianPrecedenceResolver() )->resolve($ctx);
    }

    /**
     * Ambrosian rite only: orchestrates the full Ambrosian calendar calculation for
     * `$this->CalendarParams->Year`, assembling the passes built by Plan 7 Tasks 3-8 into the
     * single call `handle()` makes for an Ambrosian request (see the {@see Rite::AMBROSIAN}
     * branch in `handle()`).
     *
     * Call order (load-bearing — do not reorder):
     *
     * 1. {@see self::loadPropriumDeTemporeData()} (Task 3, rite-aware): loads the Ambrosian
     *    Proprium de Tempore into `$this->PropriumDeTempore` because `$this->CalendarParams->Rite`
     *    is {@see Rite::AMBROSIAN}.
     * 2. Builds a {@see TemporaleContext} over `$this->Cal` and runs
     *    `RiteProfileFactory::forRite(AMBROSIAN)->temporaleEngine()->buildTemporale()` (mirrors the
     *    Roman temporale seam in {@see self::calculateUniversalCalendar()}), which self-stamps
     *    `liturgical_season` on every temporale event it produces.
     * 3. {@see self::addAmbrosianSanctoraleToCalendar()} (Task 4): adds every comune Ambrosian
     *    sanctorale event, skipping any `event_key` already added by the temporale engine.
     * 3a. {@see self::applyAmbrosianDiocesanCalendar()} (Plan 8b Task 9): overlays the requested
     *    diocesan calendar, if any, onto `$this->Cal` — add-all-then-resolve, diocesan-wins, so any
     *    comune event just added by step 3 sharing an `event_key` with a diocesan row is removed
     *    and replaced. No-op when `$this->DiocesanData === null` (no diocese requested).
     * 3b. {@see self::backfillAmbrosianReadingsPlaceholder()}: a gap discovered while wiring this
     *    orchestrator (not one of the originally scoped Task 3-8 passes) — see that method's
     *    docblock for why it is load-bearing here.
     * 4. {@see LiturgicalEventCollection::stampAmbrosianSeasonOnSanctorale()} (Task 6): copies
     *    `liturgical_season` onto sanctorale events from a co-located temporale event. MUST run
     *    before resolution — the resolver's season-gated transfer rules read `liturgical_season`.
     * 5. {@see self::resolveAmbrosianPrecedence()} (Task 5): same-day coincidence ranking,
     *    suppression, and transfer per the Tabella dei giorni liturgici.
     * 6. {@see LiturgicalEventCollection::setAmbrosianHolyDaysOfObligation()} (Task 6).
     * 7. {@see LiturgicalEventCollection::setAmbrosianYearCyclesAndVigils()} (Task 7): festive
     *    (A/B/C) and ferial (I/II) cycles, plus first-vespers vigil Masses.
     * 8. {@see LiturgicalEventCollection::calculatePsalterWeek()} (rite-agnostic gap-filler,
     *    validated against the assembled Ambrosian collection in Task 8).
     * 9. {@see LiturgicalEventCollection::sortLiturgicalEvents()}.
     *
     * Does NOT call {@see self::calculateUniversalCalendar()} (the Roman pipeline) and does not
     * modify any Roman method. `$this->Cal` must already be initialized by the caller (mirroring
     * how `calculateUniversalCalendar()` is only ever called after `$this->Cal = new
     * LiturgicalEventCollection(...)` in `handle()`).
     *
     * Called from `handle()` (Plan 7 Task 10) as the per-run generator for the Ambrosian branch,
     * once for the requested year, and — when `YearType::LITURGICAL` — once more for the
     * previous year, exactly mirroring the Roman branch's two-run + splice structure. Also
     * exercised directly (via reflection) by `CalendarHandlerAmbrosianOrchestratorTest`.
     *
     * @return void
     */
    private function calculateAmbrosianCalendar(): void
    {
        $this->loadPropriumDeTemporeData();

        $riteProfile      = RiteProfileFactory::forRite($this->CalendarParams->Rite);
        $temporaleContext = new TemporaleContext(
            $this->Cal,
            $this->CalendarParams,
            $this->PropriumDeTempore,
            $this->localeDateFormatter,
            $this->Messages
        );
        $riteProfile->temporaleEngine()->buildTemporale($temporaleContext);

        $this->addAmbrosianSanctoraleToCalendar();

        $this->applyAmbrosianDiocesanCalendar();

        $this->backfillAmbrosianReadingsPlaceholder();

        $this->Cal->stampAmbrosianSeasonOnSanctorale();

        $this->resolveAmbrosianPrecedence();

        $this->Cal->setAmbrosianHolyDaysOfObligation();

        $this->Cal->setAmbrosianYearCyclesAndVigils();

        $this->Cal->calculatePsalterWeek();

        $this->Cal->sortLiturgicalEvents();
    }

    /**
     * Ambrosian rite only: backfills the Task 2/4 empty-readings placeholder
     * ({@see AmbrosianReadings::empty()}) onto every temporale-origin event in `$this->Cal` that
     * does not yet carry a `readings` property.
     *
     * `addAmbrosianSanctoraleToCalendar()` (Task 4) already stamps this placeholder onto every
     * comune sanctorale event it adds, but the Ambrosian temporale engine
     * (`AmbrosianTemporale::buildTemporale()`, Plan 3) does not — there is currently no Ambrosian
     * lectionary data source for the temporale either. `LiturgicalEvent::$readings` is a typed
     * property with no default, so any read of it before `setReadings()` is called throws a fatal
     * `Error`. `LiturgicalEventCollection::createVigilMassFor()` (reused verbatim by
     * `calculateAmbrosianVigilMass()`, Task 7, itself called from
     * `setAmbrosianYearCyclesAndVigils()`) reads `->readings` unconditionally for any
     * Sunday/Solemnity-grade event eligible for a vigil — which includes temporale-origin Sundays
     * and fixed solemnities (Advent Sundays, Easter, Christmas, ...). This backfill MUST therefore
     * run before `setAmbrosianYearCyclesAndVigils()`, and is placed immediately after
     * `addAmbrosianSanctoraleToCalendar()` so every event already in `$this->Cal` — temporale and
     * sanctorale alike — carries a `readings` property from this point onward (the response schema
     * also requires every `LiturgicalEvent` to carry one).
     *
     * This gap was not caught by the per-task tests (Task 5/6/7/8) because each of those tests
     * hand-assembles only the events it needs and/or (Task 8) applies its own
     * `withReadingsPlaceholder()` test-only helper before calling
     * `setAmbrosianYearCyclesAndVigils()`. Running the real, single `calculateAmbrosianCalendar()`
     * orchestrator surfaced it.
     *
     * @return void
     */
    private function backfillAmbrosianReadingsPlaceholder(): void
    {
        foreach ($this->Cal->getLiturgicalEvents() as $event) {
            if (false === isset($event->readings)) {
                $event->setReadings(AmbrosianReadings::empty());
            }
        }
    }

    /**
     * Loads the Proprium de Sanctis (Sanctorale) data from JSON files for the given Roman Missal,
     * along with its i18n data and lectionary data.
     *
     * Will produce an Http Status code of 503 Service Unavailable for the API response if it encounters an error
     * while parsing the JSON data.
     *
     * @param string $missal The name of the Roman Missal to load the data for.
     */
    private function loadPropriumDeSanctisData(string $missal): void
    {
        $propriumdesanctisFile           = RomanMissal::getSanctoraleFileName($missal);
        $propriumdesanctisI18nPath       = RomanMissal::getSanctoraleI18nFilePath($missal);
        $propriumdesanctisLectionaryPath = RomanMissal::getLectionaryFilePath($missal);
        $i18nData                        = null;

        if (false === $propriumdesanctisFile || false === $propriumdesanctisI18nPath) {
            if (str_starts_with($missal, 'EDITIO_TYPICA_')) {
                throw new \Exception('RomanMissal enum did not give the file with Proprium de Sanctis data for the sanctorale from ' . RomanMissal::getName($missal));
            }
            // If a language edition Roman Missal has no associated data or translation data,
            // we just skip it, nothing to do
            return;
        }

        /**
         * Load the Sanctorale data for the Roman Missal
         */
        $propriumDeSanctis = Utilities::jsonFileToObjectArray($propriumdesanctisFile);

        if (false === isset($this->missalsMap)) {
            // Initialize this->missalsMap if not yet initialized
            $missalsMap          = [];
            $missalsMap[$missal] = PropriumDeSanctisMap::fromObject($propriumDeSanctis);
            $this->missalsMap    = MissalsMap::initWithMissals($missalsMap);
        } else {
            $this->missalsMap[$missal] = PropriumDeSanctisMap::fromObject($propriumDeSanctis);
        }

        /**
         * If the Roman Missal has sanctorale data, we must ensure that translation data is also available,
         * even if only for a single language.
         * For latin edition Roman Missals, the language data is not specific to any country,
         * so the language files are named by the primary language without any kind of country identifier.
         * For language edition Roman Missals, the language data is specific to the country,
         * so the language files aare named with both primary language and country identifier.
         */
        if (str_starts_with($missal, 'EDITIO_TYPICA_')) {
            $propriumdesanctisI18nFile = $propriumdesanctisI18nPath . LitLocale::$PRIMARY_LANGUAGE . '.json';
        } else {
            $propriumdesanctisI18nFile = $propriumdesanctisI18nPath . $this->CalendarParams->Locale . '.json';
        }

        $i18nData = Utilities::jsonFileToArray($propriumdesanctisI18nFile);
        if (array_filter(array_keys($i18nData), 'is_string') !== array_keys($i18nData)) {
            throw new \Exception('We expected all the keys of the array to be strings.');
        }
        if (array_filter($i18nData, 'is_string') !== $i18nData) {
            throw new \Exception('We expected all the values of the array to be strings.');
        }
        /** @var array<string,string> $i18nData */
        $this->missalsMap[$missal]->setNames($this->withMissalEditionNames($missal, $i18nData));

        /**
         * If the Roman Missal has lectionary data, we load that too.
         * Latin edition Roman Missals do not have lectionary data,
         * because that is taken care already by the `jsondata/sourcedata/rite/roman/lectionary` folder,
         * which corresponds to the most recent edition of the Lectionaries
         * (at least as published in Italy, which is kind of the main reference when it comes to Lectionaries?).
         * Therefore we can safely use the fully identified locale (primary language with country identifier)
         * when looking up the lectionary file.
         */
        if ($propriumdesanctisLectionaryPath !== false) {
            $lectionary = $propriumdesanctisLectionaryPath . $this->CalendarParams->Locale . '.json';
            if (file_exists($lectionary)) {
                $this->Cal::$lectionary->addSanctoraleReadingsFromFile($lectionary);
            }
        }
    }

    /**
     * The national calendar's Missal editions, or null for a calendar without a nation (#1262). Built on first use,
     * once the calendar's locale is settled.
     */
    private function missalEditionData(): ?MissalEditionData
    {
        if ($this->NationalData === null) {
            return null;
        }
        return $this->missalEditionData ??= new MissalEditionData(
            array_values($this->NationalData->metadata->missals),
            $this->CalendarParams->Locale
        );
    }

    /**
     * The sanctorale names of a Missal, with the names the national edition in use on each celebration's date prints
     * differently from the current wording (#1262). Decrees and the calendar layers, applied later, still win.
     *
     * @param array<string,string> $names
     * @return array<string,string>
     */
    private function withMissalEditionNames(string $missal, array $names): array
    {
        $editions = $this->missalEditionData();
        if ($editions === null) {
            return $names;
        }
        foreach ($this->missalsMap[$missal] as $event) {
            if (false === checkdate($event->month, $event->day, $this->CalendarParams->Year)) {
                continue;
            }
            $date = new \DateTimeImmutable(
                sprintf('%04d-%02d-%02d', $this->CalendarParams->Year, $event->month, $event->day),
                new \DateTimeZone('UTC')
            );
            if (false === array_key_exists($event->event_key, $names)) {
                continue;
            }
            $plain    = $names[$event->event_key];
            $override = $editions->overrideName($event->event_key, $date);
            if ($override !== null) {
                $names[$event->event_key] = $override;
            }
            $this->missalEditionNames[$this->CalendarParams->Year][$event->event_key] = [
                'plain' => $plain,
                'given' => $names[$event->event_key],
            ];
        }
        return $names;
    }

    /**
     * Chooses the edition's name again by the date each sanctorale celebration settled on (#1309): a celebration
     * transferred across an edition's switch or across a name's cut-off takes the name in force on its new date.
     * A name a decree or a calendar layer has set since is left alone, even one that restores the text the edition gave.
     * Called before a group's members are shown beside the celebrations and before the vigils are made, since both
     * take their celebration's name; a member, shown beside, moves no celebration.
     */
    private function settleMissalEditionNames(): void
    {
        $editions = $this->missalEditionData();
        $given    = $this->missalEditionNames[$this->CalendarParams->Year] ?? [];
        if ($editions === null || $given === []) {
            return;
        }
        foreach ($this->Cal->getLiturgicalEventsCollection() as $event) {
            $names = $given[$event->event_key] ?? null;
            // left alone: a name a decree or a layer has set, even back to the edition's earlier wording, and one
            // written outside setProperty(), such as a diocese's prefix
            if ($names === null || $this->Cal->nameWasSet($event->event_key) || $event->name !== $names['given']) {
                continue;
            }
            $date = new \DateTimeImmutable($event->date->format('Y-m-d'), new \DateTimeZone('UTC'));
            $name = $editions->overrideName($event->event_key, $date) ?? $names['plain'];
            if ($name !== $event->name) {
                $event->name = $name;
            }
        }
    }

    /**
     * Gives each celebration of the finished calendar the curator notes of the national Missal edition in use on its
     * date (#1270). Called once every layer is applied, and after both passes of a liturgical year.
     */
    private function attachMissalEditionNotes(): void
    {
        $editions = $this->missalEditionData();
        if ($editions === null) {
            return;
        }
        // the collection, not the map: after the two passes of a liturgical year are merged, the map is not iterable
        foreach ($this->Cal->getLiturgicalEventsCollection() as $event) {
            $date = new \DateTimeImmutable($event->date->format('Y-m-d'), new \DateTimeZone('UTC'));
            foreach ($editions->notes($event->event_key, $date) as $note) {
                $event->addNote($note);
            }
        }
    }

    /**
     * Loads the Decrees of the Dicastery for Divine Worship and the Discipline of the Sacraments from the relative JSON file.
     *
     * Decrees establish new memorials, optional memorials, or modify existing liturgical events.
     * Decrees can also declare Doctors of the Church, whether as new liturgical events,
     * or modifying existing liturgical events.
     */
    private function loadMemorialsFromDecreesData(): void
    {
        $locale          = LitLocale::$PRIMARY_LANGUAGE;
        $decreesI18nFile = strtr(
            JsonData::DECREES_I18N_FILE->path(),
            ['{locale}' => $locale]
        );

        /** @var DecreeItemFromObject[] $decrees */
        $decrees = Utilities::jsonFileToObjectArray(JsonData::DECREES_FILE->path());
        $names   = Utilities::jsonFileToArray($decreesI18nFile);
        if (array_filter(array_keys($names), 'is_string') !== array_keys($names)) {
            throw new \Exception('We expected all the keys of the array to be strings.');
        }
        if (array_filter($names, 'is_string') !== $names) {
            throw new \Exception('We expected all the values of the array to be strings.');
        }
        /** @var array<string,string> $names */
        DecreeItemCollection::setNames($decrees, $names);
        $this->decreeItems = DecreeItemCollection::fromObject($decrees);
    }

    /**
     * Dates an entry of the Proprium de Tempore, creates the LiturgicalEvent from it
     * and adds it to the calendar, in one guarded call.
     *
     * Thin delegation to the shared {@see PropriumDeTemporeEventFactory::create()},
     * which the temporale engines reach through {@see TemporaleContext::createPropriumDeTemporeEvent()}.
     *
     * @param ?string   $key  The key of the LiturgicalEvent in the Proprium de Tempore
     * @param ?DateTime $date The event's date; `null` when the entry is dated elsewhere
     * @return LiturgicalEvent The new LiturgicalEvent object
     */
    private function createPropriumDeTemporeLiturgicalEventByKey(?string $key = null, ?DateTime $date = null): LiturgicalEvent
    {
        return PropriumDeTemporeEventFactory::create($this->PropriumDeTempore, $this->Cal, $key, $date);
    }

    /**
     * Weekdays from Jan. 2 to the day before Epiphany are called "*day before Epiphany" (in which calendar? England?)
     * Actually in Latin they are "Feria II temporis Nativitatis",
     *  in English "Monday - Christmas Weekday",
     *  in Italian "Feria propria del 3 gennaio" etc.
     *
     * We have to make sure to skip any Sunday that might fall between Jan. 2 and Epiphany when Epiphany is on Jan 6
     *
     * III. 13. ***Weekdays of Christmas season from 2 Jan. until the Saturday after Epiphany***
     * @return void
     */
    /**
     * Adds a weekday to the calendar, unless its key is already there.
     *
     * The weekday builders run again once the rows of the wider regions and of the nation are applied, to give back the
     * weekday of a day whose celebration a row lowered, moved away or left out (#1199). A weekday that a celebration had
     * suppressed is then reinstated, so it is not reported as suppressed as well.
     *
     * @param string $eventKey The key of the weekday.
     * @param LiturgicalEvent $litEvent The weekday.
     * @return bool Whether the weekday was added.
     */
    private function addWeekday(string $eventKey, LiturgicalEvent $litEvent): bool
    {
        if (null !== $this->Cal->getLiturgicalEvent($eventKey)) {
            return false;
        }
        $this->Cal->addLiturgicalEvent($eventKey, $litEvent);
        if ($this->Cal->isSuppressed($eventKey)) {
            $this->Cal->reinstateEvent($eventKey);
        }
        $this->withdrawSupersededDayMessages($eventKey);
        return true;
    }

    private function calculateChristmasWeekdaysThroughEpiphany(): void
    {
        $Epiphany = $this->Cal->getLiturgicalEvent('Epiphany');
        if (null === $Epiphany) {
            throw new ServiceUnavailableException('The liturgical event "Epiphany" is missing');
        }

        $DayOfEpiphany = (int) $Epiphany->date->format('j');
        for ($i = 2; $i < $DayOfEpiphany; $i++) {
            $dateTime = DateTime::fromFormat($i . '-1-' . $this->CalendarParams->Year);
            if (false === LiturgicalEventCollection::dateIsSunday($dateTime) && !$this->Cal->hasRankAtLeast($dateTime, LitGrade::MEMORIAL)) {
                $name          = $this->weekdayNames->christmasWeekday($dateTime);
                $dayOfTheMonth = $dateTime->format('j');
                $event_key     = 'ChristmasWeekdayJan' . $dayOfTheMonth;
                $litEvent      = new LiturgicalEvent(
                    $name,
                    $dateTime,
                    LitColor::WHITE,
                    LitEventType::MOBILE,
                    LitGrade::WEEKDAY,
                    LitCommon::NONE,
                    null
                );
                $this->addWeekday($event_key, $litEvent);
            }
        }
    }

    /**
     * Weekdays after Epiphany until the Baptism of the Lord are called "*day after Epiphany" (in which calendar? England?)
     * Actually in Latin they are still "Feria II temporis Nativitatis",
     *   in English "Monday - Christmas Weekday",
     *   in Italian "Feria propria del 3 gennaio" etc.
     *
     * III. 13. ***Weekdays of Christmas season from 2 Jan. until the Saturday after Epiphany***
     * @return void
     */
    private function calculateChristmasWeekdaysAfterEpiphany(): void
    {
        $Epiphany = $this->Cal->getLiturgicalEvent('Epiphany');
        // A national Solemnity may have replaced the Baptism of the Lord by the time this runs again after the rows:
        // Christmas time still ends on its day
        $BaptismLordDate = $this->Cal->getBaptismLordDate();
        if (null === $Epiphany || null === $BaptismLordDate) {
            throw new ServiceUnavailableException('The liturgical events "Epiphany" and/or the liturgical event "Baptism of the Lord" is/are missing');
        }

        $DayOfEpiphany    = (int) $Epiphany->date->format('j');
        $DayOfBaptismLord = (int) $BaptismLordDate->format('j');
        for ($i = $DayOfEpiphany + 1; $i < $DayOfBaptismLord; $i++) {
            $dateTime = DateTime::fromFormat($i . '-1-' . $this->CalendarParams->Year);
            if (!$this->Cal->hasRankAtLeast($dateTime, LitGrade::MEMORIAL)) {
                $dayOfTheWeekEn = $this->dayOfTheWeekEnglish->format($dateTime->format('U'));
                $name           = $this->weekdayNames->christmasWeekday($dateTime);
                $dayOfTheMonth  = $dateTime->format('j');
                $event_key      = $this->CalendarParams->Epiphany === Epiphany::SUNDAY_JAN2_JAN8 ? 'DayAfterEpiphany' . $dayOfTheWeekEn : 'DayAfterEpiphanyJan' . $dayOfTheMonth;
                $litEvent       = new LiturgicalEvent(
                    $name,
                    $dateTime,
                    LitColor::WHITE,
                    LitEventType::MOBILE,
                    LitGrade::WEEKDAY,
                    LitCommon::NONE,
                    null
                );
                $this->addWeekday($event_key, $litEvent);
            }
        }
    }

    /**
     * The day on which a calendar celebrates the Assumption, All Saints or All Souls (#1151).
     *
     * A bishops' conference can have the Assumption and All Saints celebrated on the Sunday after their date. When
     * 1 November is a Saturday, All Saints is then on 2 November, and All Souls moves to Monday 3 November.
     *
     * It is applied before the weekdays and memorials are calculated, so that they take the day left free.
     */
    private function transferToSunday(string $eventKey, string $name, DateTime $fixedDate): DateTime
    {
        $setting = match ($eventKey) {
            'Assumption' => $this->CalendarParams->Assumption,
            'AllSaints'  => $this->CalendarParams->AllSaints,
            default      => null
        };
        $newDate = clone $fixedDate;
        if (null !== $setting) {
            $newDate->modify($setting->dateFor($fixedDate)->format('Y-m-d'));
        } elseif (
            $eventKey === 'AllSouls'
            && $this->CalendarParams->AllSaints === SundayTransfer::SUNDAY_AFTER
            && $fixedDate->format('N') === '7'
        ) {
            $newDate->modify('+1 day');
        }

        if ($newDate != $fixedDate) {
            // All Souls moves to make room for All Saints, kept on the Sunday after
            $eventKeys = 'AllSouls' === $eventKey ? [$eventKey, 'AllSaints'] : [$eventKey];
            $this->message(MessageKind::MOVED, date: $newDate, eventKeys: $eventKeys, text: sprintf(
                /**translators: 1: Name of the celebration, 2: Its usual date, 3: The date to which it is transferred, 4: Requested calendar year */
                _('\'%1$s\' is transferred from %2$s to %3$s in the year %4$d, according to the settings of the calendar.'),
                $name,
                $this->localeDateFormatter->formatLocalizedDate($fixedDate),
                $this->localeDateFormatter->formatLocalizedDate($newDate),
                $this->CalendarParams->Year
            ));
        }
        return $newDate;
    }

    /**
     * Calculates the dates for fixed date Solemnities and creates the corresponding LiturgicalEvents in the calendar.
     *
     * Solemnities are celebrations of the highest rank in the Liturgical Calendar. They are days of special importance
     * in the Roman Rite, and are usually observed with a Vigil, proper readings, and a special Mass formulary.
     * Fixed date Solemnities, as the name implies, are Solemnities that fall on the same date every year.
     *
     * **General Norms for the Liturgical Year and the Calendar**
     *
     * I.
     * 1. Easter Triduum of the Lord's Passion and Resurrection
     * 2. Christmas, Epiphany, Ascension, and Pentecost
     * 3. ***Solemnities of the Lord, of the Blessed Virgin Mary, and of saints listed in the General Calendar***
     *
     * @return void
     */
    private function calculateFixedSolemnities(): void
    {
        // Even though Mary Mother of God is a fixed date solemnity,
        // it is however found in the Proprium de Tempore and not in the Proprium de Sanctis
        $this->createPropriumDeTemporeLiturgicalEventByKey('MaryMotherOfGod', DateTime::fromFormat('1-1-' . $this->CalendarParams->Year));

        $propriumDeSanctisSolemnities = $this->missalsMap[RomanMissal::EDITIO_TYPICA_1970]->filterByGrade(LitGrade::SOLEMNITY);

        foreach ($propriumDeSanctisSolemnities as $propriumDeSanctisEvent) {
            $currentLitEventDate = DateTime::fromFormat($propriumDeSanctisEvent->day . '-' . $propriumDeSanctisEvent->month . '-' . $this->CalendarParams->Year);
            $currentLitEventDate = $this->transferToSunday($propriumDeSanctisEvent->event_key, $propriumDeSanctisEvent->name, $currentLitEventDate);
            $propriumDeSanctisEvent->setDate($currentLitEventDate);
            $tempLiturgicalEvent = LiturgicalEvent::fromObject($propriumDeSanctisEvent);

            /**
             * A Solemnity impeded in any given year is transferred to the nearest day following designated in nn. 1-8 of the Tables given above ( LY 60 )
             * However if a solemnity is impeded by a Sunday of Advent, Lent or Easter Time, the solemnity is transferred to the Monday following,
             *   or to the nearest free day, as laid down by the General Norms.
             * This affects Joseph, Husband of Mary ( Mar 19 ), Annunciation ( Mar 25 ), and Immaculate Conception ( Dec 8 ).
             * It is not possible for a fixed date Solemnity to fall on a Sunday of Easter.

             * However, if a solemnity is impeded by Palm Sunday or by Easter Sunday, it is transferred to the first free day ( Monday? )
             *   after the Second Sunday of Easter ( decision of the Dicastery for Divine Worship, dated 22 April 1990,
             *   in Notitiæ vol. 26 [ 1990 ] num. 3/4, p. 160, Prot. CD 500/89 ).
             * Any other celebrations that are impeded are omitted for that year.
             *
             * <<
             * Quando vero sollemnitates in his dominicis ( i.e. Adventus, Quadragesimae et Paschae ),
             *   iuxta n.5 "Normarum universalium de anno liturgico et de calendario" sabbato anticipari debent.
             * Experientia autem pastoralis ostendit quod solutio huiusmodi nonnullas praebet difficultates praesertim quoad occurrentiam
             *   celebrationis Missae vespertinae et II Vesperarum Liturgiae Horarum cuiusdam sollemnitatis
             *   cum celebratione Missae vespertinae et I Vesperarum diei dominicae.
             * [ ... Perciò facciamo la seguente modifica al n. 5 delle norme universali: ]
             * Sollemnitates autem in his dominicis occurrentes ad feriam secundam sequentem transferuntur,
             *   nisi agatur de occurrentia in Dominica in Palmis aut in Dominica Resurrectionis Domini.
             * >>
             *
             * http://www.cultodivino.va/content/cultodivino/it/rivista-notitiae/indici-annate/1990/284-285.html
             * https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/1990/notitiae-26-(1990)/Notitiae-284-285-1990.pdf
             *
             * In the year 2024, an exemption was decreed by the Dicastery for Divine Worship upon the request of Cardinal Zuppi,
             *   to maintain the celebration of the Immaculate Conception on December 8th notwithstanding the coincidence with the
             *   Second Sunday of Advent, rather than transfer it to the Monday following the Second Sunday of Lent.
             * https://liturgico.chiesacattolica.it/solennita-dellimmacolata-concezione-2024/
             */

            if ($this->Cal->hasRankAtLeast($currentLitEventDate, LitGrade::SOLEMNITY)) {
                /**
                 * If Joseph, Husband of Mary ( Mar 19 ) falls on Palm Sunday or during Holy Week, it is moved to the Saturday preceding Palm Sunday
                 * This is correct and the reason for this is that, in this case, Annunciation will also fall during Holy Week,
                 *   and the Annunciation will be transferred to the Monday following the Second Sunday of Easter
                 * Notitiæ vol. 42 [ 2006 ] num. 3/4, 475-476, p. 96
                 * http://www.cultodivino.va/content/cultodivino/it/rivista-notitiae/indici-annate/2006/475-476.html
                 * https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/2000/notitiae-42-(2006)/Notitiae-475-476-2006.pdf
                 */
                $PalmSun = $this->Cal->getLiturgicalEvent('PalmSun');
                $Easter  = $this->Cal->getLiturgicalEvent('Easter');
                $Easter2 = $this->Cal->getLiturgicalEvent('Easter2');
                if (null === $PalmSun || null === $Easter || null === $Easter2) {
                    throw new \Exception('Palm Sunday, Easter, and/or Second Sunday of Easter are not defined');
                }

                if (
                    $propriumDeSanctisEvent->event_key === 'StJoseph'
                    && $currentLitEventDate >= $PalmSun->date
                    && $currentLitEventDate <= $Easter->date
                ) {
                    $tempLiturgicalEvent->date = Utilities::calcGregEaster($this->CalendarParams->Year)->sub(new \DateInterval('P8D'));
                    $coincidingSolemnity       = $this->Cal->solemnityFromDate($currentLitEventDate);
                    if (null === $coincidingSolemnity) {
                        throw new ServiceUnavailableException('No coinciding Solemnity found for ' . $currentLitEventDate->format('Y-m-d'));
                    }

                    $this->message(MessageKind::MOVED, date: $tempLiturgicalEvent->date, eventKeys: [$propriumDeSanctisEvent->event_key, $coincidingSolemnity->event_key], text: sprintf(
                        /**translators: 1: Solemnity name, 2: Coinciding Solemnity name, 3: Requested calendar year, 4: Description of the reason for the transferral (ex. the Saturday preceding Palm Sunday), 5: actual date for the transferral, 6: Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments  */
                        _('The Solemnity \'%1$s\' falls on %2$s in the year %3$d, the celebration has been transferred to %4$s (%5$s) as per the %6$s.'),
                        $tempLiturgicalEvent->name,
                        $coincidingSolemnity->name,
                        $this->CalendarParams->Year,
                        _('the Saturday preceding Palm Sunday'),
                        $this->localeDateFormatter->formatLocalizedDate($tempLiturgicalEvent->date),
                        '<a href="https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/2000/notitiae-42-(2006)/Notitiae-475-476-2006.pdf" target="_blank">'
                            . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                        . '</a>'
                    ));
                } elseif ($propriumDeSanctisEvent->event_key === 'Annunciation' && $currentLitEventDate >= $PalmSun->date && $currentLitEventDate <= $Easter2->date) {
                    //if the Annunciation falls during Holy Week or within the Octave of Easter, it is transferred to the Monday after the Second Sunday of Easter.
                    $tempLiturgicalEvent->date = Utilities::calcGregEaster($this->CalendarParams->Year)->add(new \DateInterval('P8D'));
                    $coincidingSolemnity       = $this->Cal->solemnityFromDate($currentLitEventDate);
                    if (null === $coincidingSolemnity) {
                        throw new ServiceUnavailableException('No coinciding Solemnity found for ' . $currentLitEventDate->format('Y-m-d'));
                    }

                    $this->message(MessageKind::MOVED, date: $tempLiturgicalEvent->date, eventKeys: [$propriumDeSanctisEvent->event_key, $coincidingSolemnity->event_key], text: sprintf(
                        /**translators: 1: Solemnity name, 2: Coinciding Solemnity name, 3: Requested calendar year, 4: Explicatory string for the transferral (ex. the Saturday preceding Palm Sunday), 5: actual date for the transferral, 6: Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments */
                        _('The Solemnity \'%1$s\' falls on %2$s in the year %3$d, the celebration has been transferred to %4$s (%5$s) as per the %6$s.'),
                        $tempLiturgicalEvent->name,
                        $coincidingSolemnity->name,
                        $this->CalendarParams->Year,
                        _('the Monday following the Second Sunday of Easter'),
                        $this->localeDateFormatter->formatLocalizedDate($tempLiturgicalEvent->date),
                        '<a href="https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/2000/notitiae-42-(2006)/Notitiae-475-476-2006.pdf" target="_blank">'
                            . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                        . '</a>'
                    ));

                    //In some German churches it was the custom to keep the office of the Annunciation on the Saturday before Palm Sunday
                    // if the 25th of March fell in Holy Week.
                    // source: https://www.newadvent.org/cathen/01542a.htm
                    /*
                            else if( $tempLiturgicalEvent->date == $this->Cal->getLiturgicalEvent( "PalmSun" )->date ){
                            $tempLiturgicalEvent->date->add( new \DateInterval( 'P15D' ) );
                            //$tempLiturgicalEvent->date->sub( new \DateInterval( 'P1D' ) );
                            }
                    */
                } elseif (
                    in_array($propriumDeSanctisEvent->event_key, [ 'Annunciation', 'StJoseph', 'ImmaculateConception' ])
                    && $this->Cal->isSundayAdventLentEaster($currentLitEventDate)
                ) {
                    // Take into account the exemption made for Italy since 2024, when the Immaculate Conception coincides with the Second Sunday of Advent
                    // TODO: Should this be handled in an automated fashion?
                    if ($this->CalendarParams->Year >= 2024 && $propriumDeSanctisEvent->event_key === 'ImmaculateConception' && $this->CalendarParams->NationalCalendar === 'IT') {
                        // We actually suppress the Second Sunday of Advent in this case
                        $this->Cal->removeLiturgicalEvent('Advent2');
                        $this->message(MessageKind::SUPPRESSED, date: $currentLitEventDate, eventKeys: ['Advent2', 'ImmaculateConception'], text: sprintf(
                            'La solennità dell\'Immacolata Concezione\' coincide con la Seconda Domenica dell\'Avvento nell\'anno %1$d, e per <a href="%2$s" target="_blank">decreto della Congregazione per il Culto Divino</a> del 6 ottobre 2023 viene fatta deroga alla regola del trasferimento al lunedì seguente per tutte le diocesi dell\'Italia, per le quali verrà celebrata comunque il giorno 8 dicembre.',
                            $this->CalendarParams->Year,
                            'https://liturgico.chiesacattolica.it/solennita-dellimmacolata-concezione-2024/'
                        ));
                    } else {
                        $tempLiturgicalEvent->date = clone( $currentLitEventDate );
                        $tempLiturgicalEvent->date->add(new \DateInterval('P1D'));
                        $coincidingSolemnity = $this->Cal->solemnityFromDate($currentLitEventDate);
                        if (null === $coincidingSolemnity) {
                            throw new ServiceUnavailableException('No Solemnity found for ' . $currentLitEventDate->format('Y-m-d'));
                        }

                        $this->message(MessageKind::MOVED, date: $tempLiturgicalEvent->date, eventKeys: [$propriumDeSanctisEvent->event_key, $coincidingSolemnity->event_key], text: sprintf(
                            /**translators:
                             * 1: Solemnity name,
                             * 2: Coinciding Solemnity name,
                             * 3: Requested calendar year,
                             * 4: Explicatory string for the transferral,
                             * 5: actual date for the transferral,
                             * 6: Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments
                             */
                            _('The Solemnity \'%1$s\' falls on %2$s in the year %3$d, the celebration has been transferred to %4$s (%5$s) as per the %6$s.'),
                            $tempLiturgicalEvent->name,
                            $coincidingSolemnity->name,
                            $this->CalendarParams->Year,
                            _('the following Monday'),
                            $this->localeDateFormatter->formatLocalizedDate($tempLiturgicalEvent->date),
                            '<a href="https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/1990/notitiae-26-(1990)/Notitiae-284-285-1990.pdf" target="_blank">' . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments') . '</a>'
                        ));
                    }
                } elseif (
                    $propriumDeSanctisEvent->event_key === 'StsPeterPaulAp'
                    && $this->Cal->solemnityKeyFromDate($currentLitEventDate) === 'SacredHeart'
                ) {
                    /**
                     * In years when Easter falls on 22 April (e.g. 1973, 1984, 2057, 2068, 2114),
                     *   the movable Solemnity of the Most Sacred Heart of Jesus (the Friday after the
                     *   Second Sunday after Pentecost) falls on 29 June, impeding the fixed Solemnity
                     *   of Saints Peter and Paul, Apostles.
                     *
                     * Both are ranked I.3 in the Table of Liturgical Days
                     *   ( << Sollemnitates Domini, beatae Mariae Virginis, Sanctorum in calendario generali
                     *     inscriptae; commemoratio omnium fidelium defunctorum >> ),
                     *   but within that rank the Solemnities of the Lord precede those of the Saints, so the
                     *   Sacred Heart is observed and Saints Peter and Paul, being impeded, is transferred to
                     *   the nearest free day per the Universal Norms on the Liturgical Year and the Calendar, n. 60:
                     *   << Attamen sollemnitas, quae impeditur a die liturgico, qui praecedentia gaudeat,
                     *      ad proximiorem diem transferatur qui sit liber a diebus sub nn. 1-8
                     *      in tabula praecedentiae recensitis, servatis de quibus n. 5. >>
                     *
                     * 29 June is flanked by two equidistant free days: 28 June (memorial of St Irenaeus) and
                     *   30 June (optional memorial of the First Martyrs of the Church of Rome, plus, in years
                     *   such as 1973, the memorial of the Immaculate Heart of Mary). All of these are memorials
                     *   (ranks 10-12, i.e. below nn. 1-8) and so are freely superseded. Since n. 60 does not itself
                     *   resolve the direction, and no Dicastery dubium addresses this specific pairing (cf. the
                     *   analogous Nativity of John the Baptist case handled below, which was *anticipated* per the
                     *   2020 Responsa ad dubia), the impeded Solemnity is *postponed* to the following day, 30 June:
                     *   postponement is the ordinary preference over anticipation, and the First Martyrs of the
                     *   Church of Rome on 30 June are the liturgical companions of the Apostles.
                     *
                     * See https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/564
                     */
                    $coincidingSolemnity = $this->Cal->solemnityFromDate($currentLitEventDate);
                    if (null === $coincidingSolemnity) {
                        throw new ServiceUnavailableException('No coinciding Solemnity found for ' . $currentLitEventDate->format('Y-m-d'));
                    }

                    $StsPeterPaulNewDate = clone( $currentLitEventDate );
                    $StsPeterPaulNewDate->add(new \DateInterval('P1D'));
                    if (false === $this->Cal->hasRankAtLeast($StsPeterPaulNewDate, LitGrade::SOLEMNITY)) {
                        $tempLiturgicalEvent->date = $StsPeterPaulNewDate;
                        $this->message(MessageKind::MOVED, date: $tempLiturgicalEvent->date, eventKeys: [$propriumDeSanctisEvent->event_key, $coincidingSolemnity->event_key], text: sprintf(
                            /**translators: 1: Solemnity name, 2: Coinciding Solemnity name, 3: Requested calendar year, 4: Explicatory string for the transferral, 5: actual date for the transferral, 6: Reference to the norm that governs the transferral */
                            _('The Solemnity \'%1$s\' falls on %2$s in the year %3$d, the celebration has been transferred to %4$s (%5$s) as per the %6$s.'),
                            $tempLiturgicalEvent->name,
                            $coincidingSolemnity->name,
                            $this->CalendarParams->Year,
                            _('the following day'),
                            $this->localeDateFormatter->formatLocalizedDate($tempLiturgicalEvent->date),
                            _('General Norms for the Liturgical Year and the Calendar') . ', n. 60'
                        ));
                    } else {
                        $this->message(MessageKind::COINCIDING, date: $StsPeterPaulNewDate, eventKeys: [$propriumDeSanctisEvent->event_key, $coincidingSolemnity->event_key], text: '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> ' . sprintf(
                            /**translators: 1: Solemnity name, 2: Coinciding Solemnity name, 3: Requested calendar year */
                            _('The Solemnity \'%1$s\' coincides with the Solemnity \'%2$s\' in the year %3$d. We should ask the Dicastery for Divine Worship and the Discipline of the Sacraments what to do about this!'),
                            $propriumDeSanctisEvent->name,
                            $coincidingSolemnity->name,
                            $this->CalendarParams->Year
                        ));
                    }
                } else {
                    //In all other cases, let's make a note of what's happening and ask the Congegation for Divine Worship
                    $coincidingSolemnity = $this->Cal->solemnityFromDate($currentLitEventDate);
                    if (null === $coincidingSolemnity) {
                        throw new ServiceUnavailableException('No Solemnity found for ' . $currentLitEventDate->format('Y-m-d'));
                    }

                    $this->message(MessageKind::COINCIDING, date: $currentLitEventDate, eventKeys: [$propriumDeSanctisEvent->event_key, $coincidingSolemnity->event_key], text: '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> ' . sprintf(
                        /**translators: 1: Solemnity name, 2: Coinciding Solemnity name, 3: Requested calendar year */
                        _('The Solemnity \'%1$s\' coincides with the Solemnity \'%2$s\' in the year %3$d. We should ask the Dicastery for Divine Worship and the Discipline of the Sacraments what to do about this!'),
                        $propriumDeSanctisEvent->name,
                        $coincidingSolemnity->name,
                        $this->CalendarParams->Year
                    ));
                }

                //In the year 2022, the Solemnity Nativity of John the Baptist coincides with the Solemnity of the Sacred Heart
                // Nativity of John the Baptist anticipated by one day to June 23
                // ( except in cases where John the Baptist is patron of a nation, diocese, city or religious community,
                // then the Sacred Heart can be anticipated by one day to June 23 )
                // http://www.cultodivino.va/content/cultodivino/it/documenti/responsa-ad-dubia/2020/de-calendario-liturgico-2022.html
                // https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/2020/notitiae-56-(2020)/Notitiae-597-NS-005-2020.pdf
                // This will happen again in 2033 and 2044
                if ($propriumDeSanctisEvent->event_key === 'NativityJohnBaptist' && $this->Cal->solemnityKeyFromDate($currentLitEventDate) === 'SacredHeart') {
                    $SacredHeart = $this->Cal->getLiturgicalEvent('SacredHeart');
                    if (null === $SacredHeart) {
                        throw new ServiceUnavailableException('The Solemnity of the Sacred Heart was not found');
                    }

                    $NativityJohnBaptistNewDate = clone( $SacredHeart->date );
                    if (!$this->Cal->hasRankAtLeast($NativityJohnBaptistNewDate->sub(new \DateInterval('P1D')), LitGrade::SOLEMNITY)) {
                        $tempLiturgicalEvent->date->sub(new \DateInterval('P1D'));
                        $decree = '<a href="'
                            . 'https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/2020/notitiae-56-(2020)/Notitiae-597-NS-005-2020.pdf'
                            . '" target="_blank">'
                            . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                            . '</a>';

                        $this->message(
                            MessageKind::MOVED,
                            date: $tempLiturgicalEvent->date,
                            eventKeys: [$propriumDeSanctisEvent->event_key, 'SacredHeart'],
                            text: '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> '
                            . sprintf(
                            /**translators:
                             * 1: LiturgicalEvent name,
                             * 2: Coinciding LiturgicalEvent name,
                             * 3: Requested calendar year,
                             * 4: Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments
                             */
                                _('Seeing that the Solemnity \'%1$s\' coincides with the Solemnity \'%2$s\' in the year %3$d, '
                                . 'it has been anticipated by one day as per %4$s.'),
                                $tempLiturgicalEvent->name,
                                $SacredHeart->name,
                                $this->CalendarParams->Year,
                                $decree
                            )
                        );
                    }
                }
            }
            $this->Cal->addLiturgicalEvent($propriumDeSanctisEvent->event_key, $tempLiturgicalEvent);
        }

        //let's add a displayGrade property for AllSouls so applications don't have to worry about fixing it
        $this->Cal->setProperty('AllSouls', 'grade_display', ''); //LitGrade::i18n(LitGrade::COMMEMORATION, $this->CalendarParams->Locale, false)
    }


    /**
     * Calculates the dates for the Baptism of the Lord, Holy Family, and the other feasts of the Lord
     * (Presentation, Transfiguration, Triumph of the Holy Cross and Dedication of the Lateran Basilica)
     * and creates the corresponding LiturgicalEvents in the calendar.
     *
     * Also creates the LiturgicalEvent for Christ the Eternal High Priest for those areas that have adopted this liturgical event
     *
     * **General Norms for the Liturgical Year and the Calendar**
     *
     * II.
     * 5. ***Feasts of the Lord***
     *
     * @return void
     */
    private function calculateFeastsOfTheLord(): void
    {
        //Baptism of the Lord is celebrated the Sunday after Epiphany, for exceptions see immediately below...
        $this->BaptismLordFmt = '6-1-' . $this->CalendarParams->Year;
        $this->BaptismLordMod = 'next Sunday';
        //If Epiphany is celebrated on Sunday between Jan. 2 - Jan 8, and Jan. 7 or Jan. 8 is Sunday,
        // then the Baptism of the Lord is celebrated on the Monday immediately following that Sunday
        if ($this->CalendarParams->Epiphany === Epiphany::SUNDAY_JAN2_JAN8) {
            $dateJan7 = DateTime::fromFormat('7-1-' . $this->CalendarParams->Year);
            $dateJan8 = DateTime::fromFormat('8-1-' . $this->CalendarParams->Year);
            if (LiturgicalEventCollection::dateIsSunday($dateJan7)) {
                $this->BaptismLordFmt = '7-1-' . $this->CalendarParams->Year;
                $this->BaptismLordMod = 'next Monday';
            } elseif (LiturgicalEventCollection::dateIsSunday($dateJan8)) {
                $this->BaptismLordFmt = '8-1-' . $this->CalendarParams->Year;
                $this->BaptismLordMod = 'next Monday';
            }
        }
        $this->createPropriumDeTemporeLiturgicalEventByKey('BaptismLord', DateTime::fromFormat($this->BaptismLordFmt)
            ->modify($this->BaptismLordMod));

        // the other feasts of the Lord ( Presentation, Transfiguration and Triumph of the Holy Cross) are fixed date feasts
        // and are found in the Proprium de Sanctis
        // :DedicationLateran is a specific case, we consider it a Feast of the Lord even though it is displayed as FEAST
        //  source: in the Missale Romanum, in the section Index Alphabeticus Celebrationum,
        //    under Iesus Christus D. N., the Dedicatio Basilicae Lateranensis is also listed
        $propriumDeSanctisEvents = $this->missalsMap[RomanMissal::EDITIO_TYPICA_1970]->filterByGrade(LitGrade::FEAST_LORD);

        foreach ($propriumDeSanctisEvents as $propriumDeSanctisEvent) {
            $propriumDeSanctisEvent->setDate(DateTime::fromFormat($propriumDeSanctisEvent->day . '-' . $propriumDeSanctisEvent->month . '-' . $this->CalendarParams->Year));
            // $propriumDeSanctisEvent->type = LitEventType::FIXED;
            $litEvent = LiturgicalEvent::fromObject($propriumDeSanctisEvent);
            if ($propriumDeSanctisEvent->event_key === 'DedicationLateran') {
                $litEvent->grade_display = LitGrade::FEAST->i18n($this->CalendarParams->Locale, false);
                $litEvent->setGradeAbbreviation(LitGrade::FEAST->i18n($this->CalendarParams->Locale, false, true));
            }
            $this->Cal->addLiturgicalEvent($propriumDeSanctisEvent->event_key, $litEvent);
        }

        //Holy Family is celebrated the Sunday after Christmas, unless Christmas falls on a Sunday, in which case it is celebrated Dec. 30
        $Christmas = $this->Cal->getLiturgicalEvent('Christmas');
        if (null === $Christmas) {
            throw new ServiceUnavailableException('Christmas was not found among the LiturgicalEvents');
        }

        if (LiturgicalEventCollection::dateIsSunday($Christmas->date)) {
            $HolyFamily = $this->createPropriumDeTemporeLiturgicalEventByKey('HolyFamily', DateTime::fromFormat('30-12-' . $this->CalendarParams->Year));
            $this->message(MessageKind::MOVED, date: $HolyFamily->date, eventKeys: ['HolyFamily', 'Christmas'], text: sprintf(
                /**translators: 1: LiturgicalEvent name (Christmas), 2: Requested calendar year, 3: LiturgicalEvent name (Holy Family), 4: New date for Holy Family */
                _('\'%1$s\' falls on a Sunday in the year %2$d, therefore the Feast \'%3$s\' is celebrated on %4$s rather than on the Sunday after Christmas.'),
                $Christmas->name,
                $this->CalendarParams->Year,
                $HolyFamily->name,
                $this->localeDateFormatter->formatLocalizedDate($HolyFamily->date)
            ));
        } else {
            $this->createPropriumDeTemporeLiturgicalEventByKey('HolyFamily', DateTime::fromFormat('25-12-' . $this->CalendarParams->Year)->modify('next Sunday'));
        }

        // In 2012, Pope Benedict XVI gave faculty to the Episcopal Conferences
        //  to insert the Feast of Our Lord Jesus Christ, the Eternal High Priest
        //  in their own liturgical calendars on the Thursday after Pentecost,
        //  see https://notitiae.ipsissima-verba.org/pdf/notitiae-2012-335-368.pdf
        if ($this->CalendarParams->Year >= 2012 && true === $this->CalendarParams->EternalHighPriest) {
            $Pentecost = $this->Cal->getLiturgicalEvent('Pentecost');
            if (null === $Pentecost) {
                throw new ServiceUnavailableException('Pentecost was not found among the LiturgicalEvents');
            }

            $EternalHighPriestDate = clone( $Pentecost->date );
            $EternalHighPriestDate->modify('next Thursday');
            /**translators: You can ignore this translation if the Feast has not been inserted by the Episcopal Conference */
            $EternalHighPriestName = _('Our Lord Jesus Christ, The Eternal High Priest');
            $litEvent              = new LiturgicalEvent(
                $EternalHighPriestName,
                $EternalHighPriestDate,
                LitColor::WHITE,
                LitEventType::FIXED,
                LitGrade::FEAST_LORD,
                LitCommon::PROPRIO
            );
            $this->Cal->addLiturgicalEvent('JesusChristEternalHighPriest', $litEvent);
            $this->message(MessageKind::INFO, date: $EternalHighPriestDate, eventKeys: ['JesusChristEternalHighPriest'], text: sprintf(
                /**translators: 1: National Calendar, 2: Requested calendar year, 3: source of the rule */
                _('In 2012, Pope Benedict XVI gave faculty to the Episcopal Conferences' .
                   ' to insert the Feast of Our Lord Jesus Christ the Eternal High Priest in their own liturgical calendars' .
                   ' on the Thursday after Pentecost: applicable to the calendar \'%1$s\' in the year \'%2$d\' (%3$s).'),
                $this->CalendarParams->NationalCalendar,
                $this->CalendarParams->Year,
                '<a href="https://notitiae.ipsissima-verba.org/pdf/notitiae-2012-335-368.pdf" target="_blank">notitiae-2012-335-368.pdf</a>'
            ));
        }
    }

    /**
     * Calculates the dates for Sundays of Christmas and Ordinary Time and creates the corresponding LiturgicalEvents in the calendar
     *
     * Sundays of Ordinary Time in the First part of the year are numbered from after the Baptism of the Lord
     * ( which begins the 1st week of Ordinary Time ) until Ash Wednesday
     * Sundays of Ordinary Time in the Latter part of the year are numbered backwards from Christ the King ( 34th ) to Pentecost
     *
     * II. 6. ***Sundays of Christmas Time and Sundays of Ordinary Time***
     *
     * Called again once the rows of the wider regions and of the nation are applied, with $onlyMissing, it creates only
     * the Sundays that are missing, and says nothing of those still superseded: the Sunday of a day whose Solemnity a
     * row left out (#1199).
     *
     * @param bool $onlyMissing Whether to create only the Sundays that are not in the calendar, without messages.
     * @return list<DateTime> The days whose Sunday was created.
     */
    private function calculateSundaysChristmasOrdinaryTime(bool $onlyMissing = false): array
    {
        $created = [];
        // If a fixed date Solemnity occurs on a Sunday of Ordinary Time or on a Sunday of Christmas,
        //  the Solemnity is celebrated in place of the Sunday. ( e.g., Birth of John the Baptist, 1990 )
        // If a fixed date Feast of the Lord occurs on a Sunday in Ordinary Time, the feast is celebrated in place of the Sunday

        // Sundays of Ordinary Time in the first part of the year are numbered from after the Baptism of the Lord
        //  ( which begins the 1st week of Ordinary Time ) until Ash Wednesday
        $firstOrdinaryDate = DateTime::fromFormat($this->BaptismLordFmt)->modify($this->BaptismLordMod);
        // Basically we take Ash Wednesday as the limit...
        // Here is ( Ash Wednesday - 7 ) since one more cycle will complete...
        $firstOrdinaryLimit = Utilities::calcGregEaster($this->CalendarParams->Year)->sub(new \DateInterval('P53D'));
        $ordSun             = 1;
        // Run again after the rows, a national Solemnity may have replaced the Baptism of the Lord: Christmas time still ends
        // on its day
        $BaptismLordDate = $this->Cal->getBaptismLordDate();
        if (null === $BaptismLordDate) {
            throw new ServiceUnavailableException('Baptism of the Lord was not found among the LiturgicalEvents');
        }

        while ($firstOrdinaryDate >= $BaptismLordDate && $firstOrdinaryDate < $firstOrdinaryLimit) {
            $firstOrdinaryDate = DateTime::fromFormat($this->BaptismLordFmt)->modify($this->BaptismLordMod)->modify('next Sunday')->add(new \DateInterval('P' . ( ( $ordSun - 1 ) * 7 ) . 'D'));
            $ordSun++;
            if (!$this->Cal->hasRankAtLeast($firstOrdinaryDate, LitGrade::FEAST_LORD)) {
                if ($onlyMissing && !$this->keepSundayAgain('OrdSunday' . $ordSun)) {
                    continue;
                }
                $this->Cal->addLiturgicalEvent('OrdSunday' . $ordSun, new LiturgicalEvent(
                    $this->PropriumDeTempore['OrdSunday' . $ordSun]->name,
                    $firstOrdinaryDate,
                    LitColor::GREEN,
                    LitEventType::MOBILE,
                    LitGrade::FEAST_LORD,
                    LitCommon::NONE,
                    ''
                ));
                $created[] = clone $firstOrdinaryDate;
            } elseif (!$onlyMissing) {
                $litEvent = $this->Cal->solemnityFromDate($firstOrdinaryDate) ?? $this->Cal->feastLordFromDate($firstOrdinaryDate);
                if (null === $litEvent) {
                    throw new ServiceUnavailableException(
                        'We were expecting to find either a Solemnity or a Feast of the Lord on ' . $firstOrdinaryDate->format('Y-m-d') . ' but no LiturgicalEvent was found'
                    );
                }

                $message = sprintf(
                    /**translators: 1: LiturgicalEvent name, 2: Superseding LiturgicalEvent grade, 3: Superseding LiturgicalEvent name, 4: Requested calendar year */
                    _('\'%1$s\' is superseded by the %2$s \'%3$s\' in the year %4$d.'),
                    $this->PropriumDeTempore['OrdSunday' . $ordSun]->name,
                    $litEvent->grade->value > LitGrade::SOLEMNITY->value
                        ? '<i>' . $litEvent->grade->i18n($this->CalendarParams->Locale, false) . '</i>'
                        : $litEvent->grade->i18n($this->CalendarParams->Locale, false),
                    $litEvent->name,
                    $this->CalendarParams->Year
                );
                $this->addSupersededDayMessage('OrdSunday' . $ordSun, $litEvent->event_key, $firstOrdinaryDate, $message);
            }
        }

        //Sundays of Ordinary Time in the Latter part of the year are numbered backwards from Christ the King ( 34th ) to Pentecost
        $lastOrdinaryDate = DateTime::fromFormat('25-12-' . $this->CalendarParams->Year)->modify('last Sunday')->sub(new \DateInterval('P' . ( 4 * 7 ) . 'D'));
        //We take Trinity Sunday as the limit...
        //Here is ( Trinity Sunday + 7 ) since one more cycle will complete...
        $lastOrdinaryLowerLimit = Utilities::calcGregEaster($this->CalendarParams->Year)->add(new \DateInterval('P' . ( 7 * 9 ) . 'D'));
        $ordSun                 = 34;
        $ordSunCycle            = 4;
        $ChristKing             = $this->Cal->getLiturgicalEvent('ChristKing');
        if (null === $ChristKing) {
            throw new ServiceUnavailableException('Christ the King was not found among the LiturgicalEvents');
        }

        while ($lastOrdinaryDate <= $ChristKing->date && $lastOrdinaryDate > $lastOrdinaryLowerLimit) {
            $lastOrdinaryDate = DateTime::fromFormat('25-12-' . $this->CalendarParams->Year)->modify('last Sunday')->sub(new \DateInterval('P' . ( ++$ordSunCycle * 7 ) . 'D'));
            $ordSun--;
            if (!$this->Cal->hasRankAtLeast($lastOrdinaryDate, LitGrade::FEAST_LORD)) {
                if ($onlyMissing && !$this->keepSundayAgain('OrdSunday' . $ordSun)) {
                    continue;
                }
                $this->Cal->addLiturgicalEvent('OrdSunday' . $ordSun, new LiturgicalEvent(
                    $this->PropriumDeTempore['OrdSunday' . $ordSun]->name,
                    $lastOrdinaryDate,
                    LitColor::GREEN,
                    LitEventType::MOBILE,
                    LitGrade::FEAST_LORD,
                    LitCommon::NONE,
                    ''
                ));
                $created[] = clone $lastOrdinaryDate;
            } elseif (!$onlyMissing) {
                $litEvent = $this->Cal->solemnityFromDate($lastOrdinaryDate) ?? $this->Cal->feastLordFromDate($lastOrdinaryDate);
                if (null === $litEvent) {
                    throw new ServiceUnavailableException(
                        'We were expecting to find either a Solemnity or a Feast of the Lord on ' . $lastOrdinaryDate->format('Y-m-d') . ' but no LiturgicalEvent was found'
                    );
                }

                $message = sprintf(
                    /**translators: 1: LiturgicalEvent name, 2: Superseding LiturgicalEvent grade, 3: Superseding LiturgicalEvent name, 4: Requested calendar year */
                    _('\'%1$s\' is superseded by the %2$s \'%3$s\' in the year %4$d.'),
                    $this->PropriumDeTempore['OrdSunday' . $ordSun]->name,
                    $litEvent->grade->value > LitGrade::SOLEMNITY->value
                        ? '<i>' . $litEvent->grade->i18n($this->CalendarParams->Locale, false) . '</i>'
                        : $litEvent->grade->i18n($this->CalendarParams->Locale, false),
                    $litEvent->name,
                    $this->CalendarParams->Year
                );
                $this->addSupersededDayMessage('OrdSunday' . $ordSun, $litEvent->event_key, $lastOrdinaryDate, $message);
            }
        }
        return $created;
    }

    /**
     * Whether a Sunday of Ordinary Time missing from the calendar is to be created again; if so the message that said it
     * was superseded is withdrawn. Its place is kept, empty, so that the dated messages keep their positions, and the
     * empty messages are dropped from the response.
     *
     * @param string $eventKey The key of the Sunday.
     */
    private function keepSundayAgain(string $eventKey): bool
    {
        if (null !== $this->Cal->getLiturgicalEvent($eventKey)) {
            return false;
        }
        // A Sunday that a celebration had suppressed is reinstated, so it is not reported as suppressed as well (#1250),
        // as a weekday given back is ({@see self::addWeekday()})
        if ($this->Cal->isSuppressed($eventKey)) {
            $this->Cal->reinstateEvent($eventKey);
        }
        $this->withdrawSupersededDayMessages($eventKey);
        return true;
    }

    /**
     * Adds a message, dated on its day, that a Sunday or a weekday is superseded or replaced, and remembers it under the
     * key of that Sunday or weekday, so that it can be withdrawn if the day is given back (#1199).
     *
     * @param string $eventKey The key of the superseded Sunday or weekday.
     * @param string $byEventKey The key of the celebration that supersedes or replaces it.
     * @param DateTime $date The day.
     * @param string $message The message.
     */
    private function addSupersededDayMessage(string $eventKey, string $byEventKey, DateTime $date, string $message): void
    {
        $this->supersededMessages[$eventKey][] = $this->message(MessageKind::SUPPRESSED, $message, $date, [$eventKey, $byEventKey]);
    }

    /**
     * Withdraws the messages that said a Sunday or a weekday was superseded or replaced, now that it is kept.
     *
     * @param string $eventKey The key of the Sunday or the weekday.
     */
    private function withdrawSupersededDayMessages(string $eventKey): void
    {
        $this->withdrawMessages($this->supersededMessages[$eventKey] ?? []);
        unset($this->supersededMessages[$eventKey]);
    }

    /**
     * Calculates the dates for Feasts of Mary and Saints and creates the corresponding LiturgicalEvents in the calendar
     *
     * If a Feast ( not of the Lord ) occurs on a Sunday in Ordinary Time, the Sunday is celebrated.  ( e.g., St. Luke, 1992 )
     * obviously solemnities also have precedence
     * The Dedication of the Lateran Basilica is an exceptional case, where it is treated as a Feast of the Lord, even if it is displayed as a Feast
     *  source: in the Missale Romanum, in the section Index Alphabeticus Celebrationum,
     *    under Iesus Christus D. N., the Dedicatio Basilicae Lateranensis is also listed
     *  so we give it a grade of 5 === FEAST_LORD but a displayGrade of FEAST
     *  it should therefore have already been handled in $this->calculateFeastsOfTheLord(), see :DedicationLateran
     *
     * II. 7. ***Feasts of the Blessed Virgin Mary and of the Saints in the General Calendar***
     * @return void
     */
    private function calculateFeastsMarySaints(): void
    {
        $propriumDeSanctisEvents = $this->missalsMap[RomanMissal::EDITIO_TYPICA_1970]->filterByGrade(LitGrade::FEAST);

        foreach ($propriumDeSanctisEvents as $propriumDeSanctisEvent) {
            $propriumDeSanctisEvent->setDate(DateTime::fromFormat($propriumDeSanctisEvent->day . '-' . $propriumDeSanctisEvent->month . '-' . $this->CalendarParams->Year));
            // If a Feast ( not of the Lord ) occurs on a Sunday in Ordinary Time, the Sunday is celebrated.  ( e.g., St. Luke, 1992 )
            // obviously solemnities also have precedence
            // The Dedication of the Lateran Basilica is an exceptional case, where it is treated as a Feast of the Lord, even if it is displayed as a Feast
            //  source: in the Missale Romanum, in the section Index Alphabeticus Celebrationum,
            //    under Iesus Christus D. N., the Dedicatio Basilicae Lateranensis is also listed
            //  so we give it a grade of 5 === FEAST_LORD but a displayGrade of FEAST
            //  It should therefore have already been handled in $this->calculateFeastsOfTheLord(), see :DedicationLateran
            if (self::dateIsNotSunday($propriumDeSanctisEvent->date) && !$this->Cal->hasRankAtLeast($propriumDeSanctisEvent->date, LitGrade::FEAST)) {
                //$propriumDeSanctisEvent->type = LitEventType::FIXED;
                $litEvent = LiturgicalEvent::fromObject($propriumDeSanctisEvent);
                $this->Cal->addLiturgicalEvent($propriumDeSanctisEvent->event_key, $litEvent);
            } else {
                $this->handleCoincidence($propriumDeSanctisEvent, RomanMissal::EDITIO_TYPICA_1970);
            }
        }

        // With the decree Apostolorum Apostola ( June 3rd 2016 ), the Dicastery for Divine Worship and the Discipline of the Sacraments
        // with the approval of Pope Francis elevated the memorial of Saint Mary Magdalen to a Feast
        // source: https://www.vatican.va/roman_curia/congregations/ccdds/documents/articolo-roche-maddalena_it.pdf
        // This is taken care of ahead when the "memorials from decrees" are applied
        // see :MEMORIALS_FROM_DECREES
    }

    /**
     * Calculates all weekdays of Advent, but gives a certain importance to the weekdays of Advent from 17 Dec. to 24 Dec.
     *
     * The same will be true of the Octave of Christmas and weekdays of Lent,
     * on which days obligatory memorials can only be celebrated in partial form
     *
     * II. 9. ***Weekdays of Advent from 17 December to 24 December inclusive***
     *
     * Called again once the rows of the wider regions and of the nation are applied, it creates only the weekdays that
     * are missing: the weekday of a day whose celebration a row lowered, moved away or left out.
     *
     * @return list<DateTime> The days whose weekday of Advent was created.
     */
    private function calculateWeekdaysAdvent(): array
    {
        $created = [];
        // We start calculating the weekdays of Advent from the First Sunday of Advent
        $Advent1   = $this->Cal->getLiturgicalEvent('Advent1');
        $Christmas = $this->Cal->getLiturgicalEvent('Christmas');
        if (null === $Advent1 || null === $Christmas) {
            throw new ServiceUnavailableException('The First Sunday of Advent and/or Christmas were not found among the Liturgical Events');
        }

        $DoMAdvent1       = $Advent1->date->format('j'); // j = Day of the Month (DoM) on which the first Sunday of Advent falls
        $MonthAdvent1     = $Advent1->date->format('n'); // n = Month in which the first Sunday of Advent falls
        $weekdayAdvent    = DateTime::fromFormat($DoMAdvent1 . '-' . $MonthAdvent1 . '-' . $this->CalendarParams->Year);
        $weekdayAdventCnt = 1;

        while ($weekdayAdvent >= $Advent1->date && $weekdayAdvent < $Christmas->date) {
            // We start calculating from the First Sunday of Advent, but incrementally adding a day
            $weekdayAdvent = DateTime::fromFormat($DoMAdvent1 . '-' . $MonthAdvent1 . '-' . $this->CalendarParams->Year)->add(new \DateInterval('P' . $weekdayAdventCnt . 'D'));

            // We just double check to make sure we are not going beyond the bounds of Advent
            // (we can check against Christmas inclusive on Dec. 25th because being a Solemnity a weekday for Dec. 25th will not be calculated)
            if ((int) $weekdayAdvent->format('n') === 12 && (int) $weekdayAdvent->format('j') > 25) {
                throw new \Exception('the weekdays of Advent must be calculated from 17 Dec. to 24 Dec., you are trying to calculate the ' . $weekdayAdventCnt . 'th weekday of Advent which is ' . $weekdayAdvent->format('Y-m-d'));
            }

            //if we're not dealing with a sunday or a solemnity or an obligatory memorial, then create the weekday
            // Only a feast precedes a weekday of Advent from 17 December (Table of Liturgical Days, n. 9): a memorial on it
            // is then reduced to a Commemoration
            $privileged = (int) $weekdayAdvent->format('n') === 12 && (int) $weekdayAdvent->format('j') >= 17;
            if (!$this->Cal->hasRankAtLeast($weekdayAdvent, $privileged ? LitGrade::FEAST : LitGrade::MEMORIAL) && self::dateIsNotSunday($weekdayAdvent)) {
                $upper                  = (int) $weekdayAdvent->format('z');
                $diff                   = $upper - (int) $Advent1->date->format('z'); //day count between current day and First Sunday of Advent
                $currentAdvWeek         = ( ( $diff - $diff % 7 ) / 7 ) + 1; //week count between current day and First Sunday of Advent
                $dayOfTheWeekEn         = $this->dayOfTheWeekEnglish->format($weekdayAdvent->format('U'));
                $name                   = $this->weekdayNames->adventWeekday($currentAdvWeek, (int) $weekdayAdvent->format('w'));
                $dayOfTheMonth          = $weekdayAdvent->format('j');
                $event_key              = ( (int) $weekdayAdvent->format('n') === 12 && (int) $dayOfTheMonth >= 17 )
                                            ? 'AdventWeekdayDec' . $dayOfTheMonth
                                            : 'AdventWeekday' . $currentAdvWeek . $dayOfTheWeekEn;
                $litEvent               = new LiturgicalEvent(
                    $name,
                    $weekdayAdvent,
                    LitColor::PURPLE,
                    LitEventType::MOBILE,
                    LitGrade::WEEKDAY,
                    LitCommon::NONE
                );
                $litEvent->psalter_week = $this->Cal::psalterWeek($currentAdvWeek);
                if ($event_key === 'AdventWeekday3Saturday') {
                    throw new \Exception(
                        'You are trying to calculate the 3rd Saturday of Advent which is ' . $weekdayAdvent->format('Y-m-d')
                        . ', however this cannot exist, because it should on or beyond Dec. 17th which cannot happen.'
                        . ' Month = ' . $dayOfTheMonth . ', Day of the week = ' . $weekdayAdvent->format('j')
                    );
                }
                if ($this->addWeekday($event_key, $litEvent)) {
                    $created[] = clone $weekdayAdvent;
                }
            }

            ++$weekdayAdventCnt;
        }
        return $created;
    }


    /**
     * Calculates all weekdays of the Octave of Christmas, but gives a certain importance to the weekdays of Christmas from 25 Dec. to 31 Dec.
     *
     * The same will be true of the Octave of Easter and weekdays of Advent.
     *
     * II. 9. ***Weekdays of the Octave of Christmas***
     *
     * Called again once the rows of the wider regions and of the nation are applied, it creates only the weekdays that
     * are missing: the weekday of a day whose celebration a row lowered, moved away or left out.
     *
     * @return list<DateTime> The days whose weekday of the Octave of Christmas was created.
     */
    private function calculateWeekdaysChristmasOctave(): array
    {
        $created             = [];
        $weekdayChristmas    = DateTime::fromFormat('25-12-' . $this->CalendarParams->Year);
        $weekdayChristmasCnt = 1;
        $Christmas           = $this->Cal->getLiturgicalEvent('Christmas');
        if (null === $Christmas) {
            throw new ServiceUnavailableException('There is no Christmas in this calendar! Saint Nicholas seems to be on vacation...');
        }

        while (
            $weekdayChristmas >= $Christmas->date
            && $weekdayChristmas < DateTime::fromFormat('31-12-' . $this->CalendarParams->Year)
        ) {
            $weekdayChristmas = DateTime::fromFormat('25-12-' . $this->CalendarParams->Year)->add(new \DateInterval('P' . $weekdayChristmasCnt . 'D'));
            if (
                !self::hasNoWeekdayOfTheOctaveOfChristmas($weekdayChristmas)
                // Only a feast precedes a weekday of the Octave (Table of Liturgical Days, n. 9)
                && !$this->Cal->hasRankAtLeast($weekdayChristmas, LitGrade::FEAST)
                && self::dateIsNotSunday($weekdayChristmas)
            ) {
                $name          = $this->weekdayNames->christmasOctaveDay($weekdayChristmasCnt + 1);
                $dayOfTheMonth = $weekdayChristmas->format('j');
                $event_key     = 'ChristmasWeekdayDec' . $dayOfTheMonth;
                $litEvent      = new LiturgicalEvent(
                    $name,
                    $weekdayChristmas,
                    LitColor::WHITE,
                    LitEventType::MOBILE,
                    LitGrade::WEEKDAY,
                    LitCommon::NONE,
                    null
                );
                if ($this->addWeekday($event_key, $litEvent)) {
                    $created[] = clone $weekdayChristmas;
                }
            }
            $weekdayChristmasCnt++;
        }
        return $created;
    }

    /**
     * Whether the day is 26, 27 or 28 December, which the Missal and the Lectionary give no weekday of the Octave of
     * Christmas: they always keep the Feasts of St Stephen, St John and the Holy Innocents.
     *
     * @param DateTime $date The day.
     */
    private static function hasNoWeekdayOfTheOctaveOfChristmas(DateTime $date): bool
    {
        return (int) $date->format('n') === 12 && in_array((int) $date->format('j'), [26, 27, 28], true);
    }

    /**
     * Whether the day is a privileged weekday by its place in the year, whether or not its weekday is in the calendar: a
     * weekday of Advent from 17 December, of the Octave of Christmas from 29 December, or of Lent before Palm Sunday
     * (Table of Liturgical Days, n. 9).
     *
     * @param DateTime $date The day.
     */
    private function isPrivilegedWeekdayDate(DateTime $date): bool
    {
        if (!self::dateIsNotSunday($date)) {
            return false;
        }
        if ((int) $date->format('n') === 12) {
            $day = (int) $date->format('j');
            return ( $day >= 17 && $day <= 24 ) || $day >= 29;
        }
        $ashWednesday = $this->Cal->getLiturgicalEvent('AshWednesday');
        $palmSunday   = $this->Cal->getLiturgicalEvent('PalmSun');
        return null !== $ashWednesday && null !== $palmSunday && $date > $ashWednesday->date && $date < $palmSunday->date;
    }

    /**
     * Whether the day is a Sunday of Christmas time, from Christmas to the Baptism of the Lord: the Holy Family, the
     * Second Sunday after Christmas, the Epiphany or the Baptism, none of which the weekday builders give back.
     *
     * @param DateTime $date The day.
     */
    private function isSundayOfChristmasTime(DateTime $date): bool
    {
        if (self::dateIsNotSunday($date)) {
            return false;
        }
        if ((int) $date->format('n') === 12) {
            return (int) $date->format('j') >= 25;
        }
        $baptism = $this->Cal->getBaptismLordDate();
        return null !== $baptism && $date <= $baptism;
    }

    /**
     * Calculates all weekdays of Lent, but gives a certain importance to the weekdays of Lent from Ash Wednesday to the day before Palm Sunday.
     *
     * The same will be true of the Octave of Christmas and weekdays of Advent from 17 Dec. to 24 Dec.
     *
     * II. 9. ***Weekdays of Lent***
     *
     * Called again once the rows of the wider regions and of the nation are applied, it creates only the weekdays that
     * are missing: the weekday of a day whose feast a row lowered, or moved away.
     *
     * @return list<DateTime> The days whose weekday of Lent was created.
     */
    private function calculateWeekdaysLent(): array
    {
        $created      = [];
        $AshWednesday = $this->Cal->getLiturgicalEvent('AshWednesday');
        $Lent1        = $this->Cal->getLiturgicalEvent('Lent1');
        $PalmSun      = $this->Cal->getLiturgicalEvent('PalmSun');
        if (null === $AshWednesday || null === $Lent1 || null === $PalmSun) {
            throw new \Exception('It seems that for this year, the ashes of Ash Wednesday have vanished into thin air, and so has Lent. No Lenten fast for you this year! And sorry, folks, but nobody is getting a palm branch, either. I guess you could say that Christ\'s triumphal entry into Jerusalem is going to have to wait another year...');
        }

        //Day of the Month of Ash Wednesday
        $DoMAshWednesday   = $AshWednesday->date->format('j');
        $MonthAshWednesday = $AshWednesday->date->format('n');
        $weekdayLent       = DateTime::fromFormat($DoMAshWednesday . '-' . $MonthAshWednesday . '-' . $this->CalendarParams->Year);
        $weekdayLentCnt    = 1;
        while ($weekdayLent >= $AshWednesday->date && $weekdayLent < $PalmSun->date) {
            $weekdayLent = DateTime::fromFormat($DoMAshWednesday . '-' . $MonthAshWednesday . '-' . $this->CalendarParams->Year)->add(new \DateInterval('P' . $weekdayLentCnt . 'D'));
            // A feast precedes a weekday of Lent (Table of Liturgical Days, nn. 5, 7, 8 and 9): the Chair of St Peter
            if (
                !$this->Cal->hasRankAtLeast($weekdayLent, LitGrade::FEAST)
                && self::dateIsNotSunday($weekdayLent)
                && false === $this->Cal->inWeekdaysLent($weekdayLent)
            ) {
                [$event_key, $litEvent] = $this->createLentWeekday($weekdayLent, $Lent1);
                if ($this->addWeekday($event_key, $litEvent)) {
                    $created[] = clone $weekdayLent;
                }
            }
            $weekdayLentCnt++;
        }
        return $created;
    }

    /**
     * The key and the liturgical event of a weekday of Lent: from the First Sunday of Lent on, a weekday of its week of
     * Lent, with the psalter week of that week; before it, a weekday after Ash Wednesday.
     *
     * @param DateTime $weekdayLent The weekday.
     * @param LiturgicalEvent $Lent1 The First Sunday of Lent.
     * @return array{0:string,1:LiturgicalEvent}
     */
    private function createLentWeekday(DateTime $weekdayLent, LiturgicalEvent $Lent1): array
    {
        if ($weekdayLent > $Lent1->date) {
            $upper                  =  (int) $weekdayLent->format('z');
            $diff                   = $upper -  (int) $Lent1->date->format('z'); //day count between current day and First Sunday of Lent
            $currentLentWeek        = ( ( $diff - $diff % 7 ) / 7 ) + 1; //week count between current day and First Sunday of Lent
            $name                   = $this->weekdayNames->lentWeekday($currentLentWeek, (int) $weekdayLent->format('w'));
            $dayOfTheWeekEn         = $this->dayOfTheWeekEnglish->format($weekdayLent->format('U'));
            $event_key              = 'LentWeekday' . $currentLentWeek . $dayOfTheWeekEn;
            $litEvent               = new LiturgicalEvent(
                $name,
                $weekdayLent,
                LitColor::PURPLE,
                LitEventType::MOBILE,
                LitGrade::WEEKDAY,
                LitCommon::NONE,
                null
            );
            $litEvent->psalter_week = $this->Cal::psalterWeek($currentLentWeek);
        } else {
            $name           = $this->weekdayNames->afterAshWednesday((int) $weekdayLent->format('w'));
            $dayOfTheWeekEn = $this->dayOfTheWeekEnglish->format($weekdayLent->format('U'));
            $event_key      = $dayOfTheWeekEn . 'AfterAshWednesday';
            $litEvent       = new LiturgicalEvent(
                $name,
                $weekdayLent,
                LitColor::PURPLE,
                LitEventType::MOBILE,
                LitGrade::WEEKDAY,
                LitCommon::NONE,
                null
            );
        }
        return [$event_key, $litEvent];
    }

    /**
     * Adds a message to the API response indicating that a given memorial has been added to the calendar
     *
     * @param PropriumDeSanctisEvent $propriumDeSanctisEvent A JSON object representing data for the liturgical event in question
     */
    private function addMissalMemorialMessage(PropriumDeSanctisEvent $propriumDeSanctisEvent, string $missal): void
    {
        /**translators:
         * 1. Grade or rank of the liturgical event
         * 2. Name of the liturgical event
         * 3. Day of the liturgical event
         * 4. Day from which the edition of the Roman Missal that added the liturgical event is in force
         * 5. Source of the information
         * 6. Requested calendar year
         */
        $message = _('The %1$s \'%2$s\' has been added on %3$s since %4$s (%5$s), applicable to the year %6$d.');
        $this->message(MessageKind::ADDED, date: $propriumDeSanctisEvent->date, eventKeys: [$propriumDeSanctisEvent->event_key], text: sprintf(
            $message,
            $propriumDeSanctisEvent->grade->i18n($this->CalendarParams->Locale, false),
            $propriumDeSanctisEvent->name,
            $this->localeDateFormatter->formatLocalizedDate($propriumDeSanctisEvent->date),
            $this->localeDateFormatter->formatLocalizedFullDate(DateTime::fromFormat(RomanMissal::getInUseFrom($missal)->format('j-n-Y'))),
            $propriumDeSanctisEvent->decree,
            $this->CalendarParams->Year
        ));
    }

    /**
     * Calculates memorials to add to the calendar, following the rules of the Roman Missal.
     *
     * III. 10. ***Obligatory memorials in the General Calendar***
     *
     * III. 12. ***Optional memorials in the General Calendar***
     *
     * @param LitGrade $grade the grade of the liturgical event (e.g. 'memorial', 'feast', etc.)
     * @param string $missal the edition of the Roman Missal
     */
    private function calculateMemorials(LitGrade $grade = LitGrade::MEMORIAL, string $missal = RomanMissal::EDITIO_TYPICA_1970): void
    {
        // The Immaculate Heart of Mary is created with the obligatory memorials from 1996,
        // and with the optional memorials before then, when it was an optional memorial
        if ($missal === RomanMissal::EDITIO_TYPICA_1970 && $grade === $this->immaculateHeartGrade()) {
            $this->createImmaculateHeart();
        }

        $propriumDeSanctisEvents = $this->missalsMap[$missal]->filterByGrade($grade);

        foreach ($propriumDeSanctisEvents as $propriumDeSanctisEvent) {
            //If it doesn't occur on a Sunday or a Solemnity or a Feast of the Lord or a Feast, then go ahead and create the memorial
            $propriumDeSanctisEvent->setDate(DateTime::fromFormat($propriumDeSanctisEvent->day . '-' . $propriumDeSanctisEvent->month . '-' . $this->CalendarParams->Year));
            // A celebration of a later edition applies only from the day the edition is in force (#1325)
            if ($missal !== RomanMissal::EDITIO_TYPICA_1970 && false === RomanMissal::isInForceOn($missal, $propriumDeSanctisEvent->date)) {
                continue;
            }
            if (self::dateIsNotSunday($propriumDeSanctisEvent->date) && !$this->Cal->hasRankAtLeast($propriumDeSanctisEvent->date, LitGrade::MEMORIAL)) {
                //$propriumDeSanctisEvent->type          = LitEventType::FIXED;
                $newLiturgicalEvent = LiturgicalEvent::fromObject($propriumDeSanctisEvent);

                $this->Cal->addLiturgicalEvent($propriumDeSanctisEvent->event_key, $newLiturgicalEvent);

                $this->reduceMemorialsInAdventLentToCommemoration($propriumDeSanctisEvent);

                if ($missal === RomanMissal::EDITIO_TYPICA_TERTIA_2002) {
                    $propriumDeSanctisEvent->setSinceYear((int) RomanMissal::getInUseFrom($missal)->format('Y'));
                    $propriumDeSanctisEvent->setDecree(
                        '<a href="https://press.vatican.va/content/salastampa/it/bollettino/pubblico/2002/03/22/0150/00449.html" target="_blank">'
                        . _('Vatican Press conference: Presentation of the Editio Typica Tertia of the Roman Missal')
                        . '</a>'
                    );
                    $this->addMissalMemorialMessage($propriumDeSanctisEvent, $missal);
                } elseif ($missal === RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008) {
                    $propriumDeSanctisEvent->setSinceYear((int) RomanMissal::getInUseFrom($missal)->format('Y'));
                    switch ($propriumDeSanctisEvent->event_key) {
                        case 'StPioPietrelcina':
                            $propriumDeSanctisEvent->setDecree(RomanMissal::getName($missal));
                            break;
                        /**both of the following event keys refer to the same decree, no need for a break between them */
                        case 'OurLadyOfGuadalupe':
                        case 'JuanDiego':
                            $langs = ['la' => 'lt', 'es' => 'es'];
                            $lang  = in_array(LitLocale::$PRIMARY_LANGUAGE, array_keys($langs)) ? $langs[LitLocale::$PRIMARY_LANGUAGE] : 'lt';

                            $propriumDeSanctisEvent->setDecree(
                                "<a href=\"https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000628_guadalupe_$lang.html\" target=\"_blank\">"
                                . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                                . '</a>'
                            );
                            break;
                    }
                    $this->addMissalMemorialMessage($propriumDeSanctisEvent, $missal);
                }
                $sanctoraleLiturgicalEvent = $this->Cal->getLiturgicalEvent($propriumDeSanctisEvent->event_key);
                if (null === $sanctoraleLiturgicalEvent) {
                    throw new \Exception('Liturgical event ' . $propriumDeSanctisEvent->event_key . ' not found');
                }

                if ($grade === LitGrade::MEMORIAL && $sanctoraleLiturgicalEvent->grade->value > LitGrade::MEMORIAL_OPT->value) {
                    $this->removeWeekdaysEpiphanyOverridenByMemorials($propriumDeSanctisEvent->event_key);
                    $this->removeWeekdaysAdventOverridenByMemorials($propriumDeSanctisEvent->event_key);
                }
            } else {
                // checkImmaculateHeartCoincidence will take care of the case of the Immaculate Heart, reducing both memorials to optional memorials in case of coincidence
                if (false === $this->checkImmaculateHeartCoincidence($propriumDeSanctisEvent)) {
                    $this->handleCoincidence($propriumDeSanctisEvent, $missal);
                }
            }
        }
        if ($missal === RomanMissal::EDITIO_TYPICA_TERTIA_2002 && $grade === LitGrade::MEMORIAL_OPT) {
            $this->handleSaintJaneFrancesDeChantal();
        }
    }


    /**
     * If a fixed date optional memorial falls between 17 Dec. to 24 Dec., the Octave of Christmas or weekdays of the Lenten season,
     * it is reduced in rank to a Commemoration ( only the collect can be used )
     *
     * @param PropriumDeSanctisEvent|DecreeItemCreateNewFixed $propriumDeSanctisEvent the row of data comprising the event_key and grade of the memorial
     */
    private function reduceMemorialsInAdventLentToCommemoration(PropriumDeSanctisEvent|DecreeItemCreateNewFixed $propriumDeSanctisEvent): void
    {
        //If a fixed date optional memorial falls between 17 Dec. to 24 Dec., the Octave of Christmas or weekdays of the Lenten season,
        //it is reduced in rank to a Commemoration ( only the collect can be used )
        if ($this->Cal->inWeekdaysAdventChristmasLent($propriumDeSanctisEvent->date)) {
            $this->Cal->setProperty($propriumDeSanctisEvent->event_key, 'grade', LitGrade::COMMEMORATION);
            /**translators:
             * 1. Grade or rank of the liturgical event
             * 2. Name of the liturgical event
             * 3. Requested calendar year
             */
            $message = _(
                'The %1$s \'%2$s\' either falls between 17 Dec. and 24 Dec., or during the Octave of Christmas, or on the weekdays of the Lenten season in the year %3$d, rank reduced to Commemoration.'
            );
            $this->message(MessageKind::GRADE_CHANGED, date: $propriumDeSanctisEvent->date, eventKeys: [$propriumDeSanctisEvent->event_key], text: sprintf(
                $message,
                $propriumDeSanctisEvent->grade->i18n($this->CalendarParams->Locale, false),
                $propriumDeSanctisEvent->name,
                $this->CalendarParams->Year
            ));
        }
    }

    /**
     * Reduces a memorial or optional memorial of a national or wider-region calendar to a Commemoration
     * when it falls between 17 Dec. and 24 Dec., during the Octave of Christmas, or on a weekday of Lent,
     * as {@see CalendarHandler::reduceMemorialsInAdventLentToCommemoration()} does for the General Roman Calendar
     * (Table of Liturgical Days, no. 12; GIRM 355a).
     *
     * It is called after a national or wider-region calendar has created a liturgical event or changed its grade,
     * and does nothing if the event is not in the calendar, is not a memorial or optional memorial,
     * or does not fall on one of those weekdays.
     *
     * @param string $eventKey The event key of the liturgical event to check.
     */
    private function reduceRegionalOrNationalMemorialInAdventLentToCommemoration(string $eventKey): void
    {
        $litEvent = $this->Cal->getLiturgicalEvent($eventKey);
        if (null === $litEvent) {
            return;
        }

        if ($litEvent->grade !== LitGrade::MEMORIAL && $litEvent->grade !== LitGrade::MEMORIAL_OPT) {
            return;
        }

        // LiturgicalEventCollection::inWeekdaysAdventChristmasLent() also counts the weekdays of Christmas time from 2 January,
        // which are not privileged: by the time national calendars are applied they are already in the calendar,
        // so of the Christmas weekdays only those of the Octave, in December, are checked here
        $date                = $litEvent->date;
        $inOctaveOfChristmas = (int) $date->format('n') === 12 && $this->Cal->inWeekdaysChristmas($date);
        if ($this->Cal->inWeekdaysAdventAfterDec17($date) || $inOctaveOfChristmas || $this->Cal->inWeekdaysLent($date)) {
            $grade = $litEvent->grade;
            $this->Cal->setProperty($eventKey, 'grade', LitGrade::COMMEMORATION);
            /**translators:
             * 1. Grade or rank of the liturgical event
             * 2. Name of the liturgical event
             * 3. Requested calendar year
             */
            $message = _(
                'The %1$s \'%2$s\' either falls between 17 Dec. and 24 Dec., or during the Octave of Christmas, or on the weekdays of the Lenten season in the year %3$d, rank reduced to Commemoration.'
            );
            $this->message(MessageKind::GRADE_CHANGED, date: $date, eventKeys: [$eventKey], text: sprintf(
                $message,
                $grade->i18n($this->CalendarParams->Locale, false),
                $litEvent->name,
                $this->CalendarParams->Year
            ));
        }
    }

    /**
     * If a weekday of Epiphany is overridden by a Memorial, remove the weekday of Epiphany
     *
     * @param string $event_key the event_key of the liturgical event that may be overriding a weekday of Epiphany
     */
    private function removeWeekdaysEpiphanyOverridenByMemorials(string $event_key): void
    {
        $litEvent = $this->Cal->getLiturgicalEvent($event_key);
        if (null === $litEvent) {
            throw new \Exception('Liturgical event ' . $event_key . ' seems to have been beamed up by Scotty');
        }

        if ($this->Cal->inWeekdaysEpiphany($litEvent->date)) {
            $key = $this->Cal->weekdayEpiphanyKeyFromDate($litEvent->date);
            if (null !== $key) {
                $weekdayEpiphany = $this->Cal->getLiturgicalEvent($key);
                if (null === $weekdayEpiphany) {
                    throw new ServiceUnavailableException('The weekday of Epiphany ' . $key . ' has been lost; as long as Paradise has not we will survive');
                }

                /**translators:
                 * 1. Grade or rank of the liturgical event that has been superseded
                 * 2. Name of the liturgical event that has been superseded
                 * 3. Grade or rank of the liturgical event that is superseding
                 * 4. Name of the liturgical event that is superseding
                 * 5. Requested calendar year
                 */
                $message = _('The %1$s \'%2$s\' is superseded by the %3$s \'%4$s\' in the year %5$d.');
                $this->addSupersededDayMessage($key, $event_key, $weekdayEpiphany->date, sprintf(
                    $message,
                    $weekdayEpiphany->grade->i18n($this->CalendarParams->Locale),
                    $weekdayEpiphany->name,
                    $litEvent->grade->i18n($this->CalendarParams->Locale, false),
                    $litEvent->name,
                    $this->CalendarParams->Year
                ));
                $this->Cal->removeLiturgicalEvent($key);
            }
        }
    }


    /**
     * If a weekday of Advent is overridden by a Memorial, remove the weekday of Advent
     * and assign the psalter week of the weekday of Advent to the Memorial.
     *
     * @param string $event_key the event_key of the liturgical event that may be overriding a weekday of Advent
     */
    private function removeWeekdaysAdventOverridenByMemorials(string $event_key): void
    {
        $litEvent = $this->Cal->getLiturgicalEvent($event_key);
        $Advent1  = $this->Cal->getLiturgicalEvent('Advent1');
        if (null === $litEvent || null === $Advent1) {
            throw new \Exception($event_key . ' and/or First Sunday of Advent where are you? Said God to the man in the garden. But he was ashamed and he hid himself.');
        }

        $Dec17Date = DateTime::fromFormat('17-12-' . $this->CalendarParams->Year);
        if (
            $litEvent->date > $Advent1->date
            && $litEvent->date < $Dec17Date
        ) {
            $key = $this->Cal->weekdayAdventBeforeDec17KeyFromDate($litEvent->date);
            if (null !== $key) {
                $weekdayAdvent = $this->Cal->getLiturgicalEvent($key);
                if (null === $weekdayAdvent) {
                    throw new ServiceUnavailableException('The weekday of Advent ' . $key . ' was nowhere to be found; perhaps it ascended like Elijah.');
                }

                /**translators:
                 * 1. Grade or rank of the liturgical event that has been superseded
                 * 2. Name of the liturgical event that has been superseded
                 * 3. Grade or rank of the liturgical event that is superseding
                 * 4. Name of the liturgical event that is superseding
                 * 5. Requested calendar year
                 */
                $message = _('The %1$s \'%2$s\' is superseded by the %3$s \'%4$s\' in the year %5$d.');
                $this->addSupersededDayMessage($key, $event_key, $weekdayAdvent->date, sprintf(
                    $message,
                    $weekdayAdvent->grade->i18n($this->CalendarParams->Locale),
                    $weekdayAdvent->name,
                    $litEvent->grade->i18n($this->CalendarParams->Locale, false),
                    $litEvent->name,
                    $this->CalendarParams->Year
                ));
                $psalter_week = $weekdayAdvent->psalter_week;
                if (null === $psalter_week) {
                    throw new ServiceUnavailableException('No psalter week for the weekday of Advent ' . $key . ', you will just have to figure out for yourself which breviary to use.');
                }
                $this->Cal->setProperty($event_key, 'psalter_week', $psalter_week);
                $this->Cal->removeLiturgicalEvent($key);
            }
        }
    }

    /**
     * Handles a coincidence of a liturgical event with a Sunday Solemnity or Feast.
     *
     * @param PropriumDeTemporeEvent|PropriumDeSanctisEvent $potentialEvent the liturgical event that may be coinciding with a Sunday Solemnity or Feast
     * @param string $missal the edition of the Roman Missal to check against
     */
    private function handleCoincidence(PropriumDeTemporeEvent|PropriumDeSanctisEvent $potentialEvent, string $missal = RomanMissal::EDITIO_TYPICA_1970): void
    {
        $coincidingLiturgicalEvent = $this->Cal->determineSundaySolemnityOrFeast($potentialEvent->date, $potentialEvent->event_key);
        switch ($missal) {
            case RomanMissal::EDITIO_TYPICA_1970:
                $year   = 1970;
                $lang   = in_array(LitLocale::$PRIMARY_LANGUAGE, ['de', 'en', 'it', 'la', 'pt']) ? LitLocale::$PRIMARY_LANGUAGE : 'en';
                $decree = "<a href=\"https://www.vatican.va/content/paul-vi/$lang/apost_constitutions/documents/hf_p-vi_apc_19690403_missale-romanum.html\" target=\"_blank\">"
                    . _('Apostolic Constitution Missale Romanum')
                    . '</a>';
                break;
            case RomanMissal::EDITIO_TYPICA_TERTIA_2002:
                $year   = 2002;
                $decree = '<a href="https://press.vatican.va/content/salastampa/it/bollettino/pubblico/2002/03/22/0150/00449.html" target="_blank">'
                    . _('Vatican Press conference: Presentation of the Editio Typica Tertia of the Roman Missal')
                    . '</a>';
                break;
            case RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008:
                $year   = 2008;
                $decree = '';
                break;
            default:
                $year   = 0; // Default value, should not be used
                $decree = '';
        }

        $grade_str = $potentialEvent->grade->i18n($this->CalendarParams->Locale, false);
        if ($missal === RomanMissal::EDITIO_TYPICA_1970) {
            /**translators:
             * 1. Grade or rank of the liturgical event that has been superseded
             * 2. Name of the liturgical event that has been superseded
             * 3. Edition of the Roman Missal
             * 4. Year in which the Edition of the Roman Missal was published
             * 5. Any possible decrees or sources about the edition of the Roman Missal
             * 6. Date in which the superseded liturgical event is usually celebrated
             * 7. Grade or rank of the liturgical event that is superseding
             * 8. Name of the liturgical event that is superseding
             * 9. Requested calendar year
             */
            $message = _('The %1$s \'%2$s\', added in the %3$s of the Roman Missal since the year %4$d (%5$s) and usually celebrated on %6$s, is suppressed by the %7$s \'%8$s\' in the year %9$d.');
            $since   = $year;
        } else {
            /**translators:
             * 1. Grade or rank of the liturgical event that has been superseded
             * 2. Name of the liturgical event that has been superseded
             * 3. Edition of the Roman Missal
             * 4. Day from which the edition of the Roman Missal is in force
             * 5. Any possible decrees or sources about the edition of the Roman Missal
             * 6. Date in which the superseded liturgical event is usually celebrated
             * 7. Grade or rank of the liturgical event that is superseding
             * 8. Name of the liturgical event that is superseding
             * 9. Requested calendar year
             */
            $message = _('The %1$s \'%2$s\', added in the %3$s of the Roman Missal since %4$s (%5$s) and usually celebrated on %6$s, is suppressed by the %7$s \'%8$s\' in the year %9$d.');
            // The day the edition is in force, not its year (#1325)
            $since = $this->localeDateFormatter->formatLocalizedFullDate(DateTime::fromFormat(RomanMissal::getInUseFrom($missal)->format('j-n-Y')));
        }
        $this->message(MessageKind::SUPPRESSED, date: $potentialEvent->date, eventKeys: [$potentialEvent->event_key, $coincidingLiturgicalEvent->event->event_key], text: sprintf(
            $message,
            $grade_str,
            $potentialEvent->name,
            RomanMissal::getName($missal),
            $since,
            $decree,
            $this->localeDateFormatter->formatLocalizedDate($potentialEvent->date),
            $coincidingLiturgicalEvent->grade_lcl,
            $coincidingLiturgicalEvent->event->name,
            $this->CalendarParams->Year
        ));

        // Add the celebration to LiturgicalEventCollection::suppressedEvents
        $suppressedEvent            = LiturgicalEvent::fromObject($potentialEvent);
        $suppressedEvent->event_key = $potentialEvent->event_key;
        $this->Cal->addSuppressedEvent($suppressedEvent);
    }

    /**
     * Adds a message to the list of messages for the calendar indicating that
     * a liturgical event that would have been added to the calendar via a Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments
     * is however superseded by a Sunday Solemnity or Feast.
     *
     * @param DecreeItem $decreeItem A decree has established a liturgical event with grade of memoriale,
     *                                  which however coincides with a Sunday Solemnity or Feast
     * @return void
     */
    private function handleCoincidenceDecree(DecreeItem $decreeItem): void
    {
        /** @var DecreeItemCreateNewFixed $liturgicalEvent */
        $liturgicalEvent                                           = $decreeItem->liturgical_event;
        $coincidingLiturgicalEvent                                 = $this->Cal->determineSundaySolemnityOrFeast($liturgicalEvent->date, $liturgicalEvent->event_key);
        $this->supersededDecreeEvents[$liturgicalEvent->event_key] = ['date' => clone $liturgicalEvent->date, 'name' => $liturgicalEvent->name];
        $this->message(MessageKind::SUPPRESSED, date: $liturgicalEvent->date, eventKeys: [$liturgicalEvent->event_key, $coincidingLiturgicalEvent->event->event_key], text: sprintf(
            /**translators:
             * 1. Grade or rank of the liturgical event
             * 2. Name of the liturgical event
             * 3. Day of the liturgical event
             * 4. Year from which the liturgical event has been added
             * 5. Source of the information
             * 6. Grade or rank of the superseding liturgical event
             * 7. Name of the superseding liturgical event
             * 8. Requested calendar year
             */
            _('The %1$s \'%2$s\', added on %3$s since the year %4$d (%5$s), is however superseded by the %6$s \'%7$s\' in the year %8$d.'),
            $liturgicalEvent->grade->i18n($this->CalendarParams->Locale),
            $liturgicalEvent->name,
            $this->localeDateFormatter->formatLocalizedDate($liturgicalEvent->date),
            $decreeItem->metadata->since_year,
            $decreeItem->metadata->getUrl(),
            $coincidingLiturgicalEvent->grade_lcl,
            $coincidingLiturgicalEvent->event->name,
            $this->CalendarParams->Year
        ));
    }

    /**
     * Checks if the liturgical event in $row coincides with the Immaculate Heart of Mary.
     * If it does, it reduces both in rank to optional memorials.
     *
     * @param PropriumDeSanctisEvent $propriumDeSanctisEvent The row of data of the liturgical event to check
     * @return bool True if the liturgical event coincides with the Immaculate Heart of Mary, false otherwise
     */
    private function checkImmaculateHeartCoincidence(PropriumDeSanctisEvent $propriumDeSanctisEvent): bool
    {
        $coincidence = false;
        //IMMACULATEHEART: in years when the memorial of the Immaculate Heart of Mary coincides with another obligatory memorial,
        //as happened in 2014 [ 28 June, Saint Irenaeus ] and 2015 [ 13 June, Saint Anthony of Padua ], both must be considered optional for that year
        //source: https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000630_memoria-immaculati-cordis-mariae-virginis_lt.html
        //This applies only while the Immaculate Heart is an obligatory memorial, that is from 1996:
        //before then it is an optional memorial, and it simply gives way to an obligatory memorial on the same day
        if ($this->CalendarParams->Year < self::IMMACULATE_HEART_OBLIGATORY_SINCE) {
            return false;
        }

        $ImmaculateHeart = $this->Cal->getLiturgicalEvent('ImmaculateHeart');
        if ($ImmaculateHeart !== null) {
            if ($propriumDeSanctisEvent->grade === LitGrade::MEMORIAL) {
                if ($propriumDeSanctisEvent->date->format('U') === $ImmaculateHeart->date->format('U')) {
                    $this->Cal->setProperty('ImmaculateHeart', 'grade', LitGrade::MEMORIAL_OPT);
                    $litEvent = $this->Cal->getLiturgicalEvent($propriumDeSanctisEvent->event_key);
                    if ($litEvent === null) {
                        $propriumDeSanctisEvent->setGrade(LitGrade::MEMORIAL_OPT);
                        //$propriumDeSanctisEvent->type  = LitEventType::FIXED;
                        $this->Cal->addLiturgicalEvent(
                            $propriumDeSanctisEvent->event_key,
                            LiturgicalEvent::fromObject($propriumDeSanctisEvent)
                        );
                    } else {
                        $this->Cal->setProperty($propriumDeSanctisEvent->event_key, 'grade', LitGrade::MEMORIAL_OPT);
                    }
                    $this->message(MessageKind::COINCIDING, date: $propriumDeSanctisEvent->date, eventKeys: ['ImmaculateHeart', $propriumDeSanctisEvent->event_key], text: sprintf(
                        /**translators:
                         * 1. Name of the first coinciding Memorial
                         * 2. Name of the second coinciding Memorial
                         * 3. Requested calendar year
                         * 4. Source of the information
                         */
                        _('The Memorial \'%1$s\' coincides with another Memorial \'%2$s\' in the year %3$d. They are both reduced in rank to optional memorials (%4$s).'),
                        $ImmaculateHeart->name,
                        $propriumDeSanctisEvent->name,
                        $this->CalendarParams->Year,
                        '<a href="https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000630_memoria-immaculati-cordis-mariae-virginis_lt.html" target="_blank">'
                            . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                            . '</a>'
                    ));
                    $coincidence = true;
                }
            }
        }
        return $coincidence;
    }

    /**
     * Handle a mobile liturgical event whose date is specified using the "strtotime" property
     *
     * @param DecreeItem $decreeItem
     * @return void
     */
    private function handleLiturgicalEventDecreeTypeMobile(DecreeItem $decreeItem): void
    {
        /** @var DecreeItemCreateNewMobile $decreeItemLiturgicalEvent */
        $decreeItemLiturgicalEvent = $decreeItem->liturgical_event;

        if (is_string($decreeItemLiturgicalEvent->strtotime)) {
            $decreeItemLiturgicalEvent->setDate(new DateTime($decreeItemLiturgicalEvent->strtotime . ' ' . $this->CalendarParams->Year, new \DateTimeZone('UTC')));
            if (true === $this->canCreateNewMobileDecreeEvent($decreeItem)) {
                $this->createMobileLiturgicalEvent($decreeItem);
            }
        } elseif ($decreeItemLiturgicalEvent->strtotime instanceof RelativeLiturgicalDate) {
            // For example, 'Pentecost' for 'Monday after Pentecost' (Mary Mother of the Church)
            $litEvent = $this->Cal->getLiturgicalEvent($decreeItemLiturgicalEvent->strtotime->event_key);
            if ($litEvent !== null) {
                // Set the date for the Decree to the date of the liturgical event (e.g. Pentecost)
                $decreeItemLiturgicalEvent->setDate(clone( $litEvent->date ));
                switch ($decreeItemLiturgicalEvent->strtotime->relative_time) {
                    case DateRelation::Before:
                        // Modify the date based on the given day of the week that falls before the date of the given liturgical event
                        $decreeItemLiturgicalEvent->date->modify("previous {$decreeItemLiturgicalEvent->strtotime->day_of_the_week}");
                        break;
                    case DateRelation::After:
                        // Modify the date based on the given day of the week that falls after the date of the given liturgical event
                        $decreeItemLiturgicalEvent->date->modify("next {$decreeItemLiturgicalEvent->strtotime->day_of_the_week}");
                        break;
                    default:
                        $this->message(MessageKind::DATA_ISSUE, eventKeys: [$decreeItemLiturgicalEvent->event_key], text: sprintf(
                            /**translators: 1. Name of the mobile liturgical event being created, 2. Name of the liturgical event that it is relative to */
                            _('Cannot create mobile liturgical event \'%1$s\': can only be relative to liturgical event with key \'%2$s\' using keywords %3$s'),
                            $decreeItemLiturgicalEvent->name,
                            $decreeItemLiturgicalEvent->strtotime->event_key,
                            implode(', ', ['\'before\'', '\'after\''])
                        ));
                        break;
                }

                if (true === $this->canCreateNewMobileDecreeEvent($decreeItem)) {
                    $this->createMobileLiturgicalEvent($decreeItem);
                }
            } else {
                $this->message(MessageKind::DATA_ISSUE, eventKeys: [$decreeItemLiturgicalEvent->event_key], text: sprintf(
                    /**translators: 1. Name of the mobile liturgical event being created, 2. Name of the liturgical event that it is relative to */
                    _('Cannot create mobile liturgical event \'%1$s\' relative to liturgical event with key \'%2$s\''),
                    $decreeItemLiturgicalEvent->name,
                    $decreeItemLiturgicalEvent->strtotime->event_key
                ));
            }
        }
    }

    /**
     * Gives an event created by a decree its readings from the decrees lectionary.
     *
     * Where the language has none for it, the readings stay unset:
     * {@see LiturgicalEventCollection::setYearCyclesAndVigils()} then refers the event to its Common.
     */
    private function setDecreeReadings(string $eventKey, LiturgicalEvent $litEvent): void
    {
        if ($this->Cal::$lectionary->lacksDecreeReadings($eventKey)) {
            return;
        }
        $litEvent->setReadings($this->Cal::$lectionary->getReadingsForDecreedEvent($eventKey, $this->Cal->sundayCycleFor($litEvent->date)));
    }

    /**
     * Handle a fixed liturgical event whose date is specified using the "day" and "month" properties
     *
     * @param DecreeItem $decreeItem
     * @return void
     */
    private function handleLiturgicalEventDecreeTypeFixed(DecreeItem $decreeItem): void
    {
        /** @var DecreeItemCreateNewFixed $liturgicalEvent */
        $liturgicalEvent = $decreeItem->liturgical_event;
        $date            = DateTime::fromFormat("{$liturgicalEvent->day}-{$liturgicalEvent->month}-{$this->CalendarParams->Year}");
        $liturgicalEvent->setDate($date);

        // An obligatory memorial as well as an optional one: the memorials inserted in the 1980s, before the 2002
        // Missal printed them (#1306). Neither takes a day that has a Sunday or a Memorial or higher.
        if ($liturgicalEvent->grade === LitGrade::MEMORIAL_OPT || $liturgicalEvent->grade === LitGrade::MEMORIAL) {
            if (self::dateIsNotSunday($date) && !$this->Cal->hasRankAtLeast($date, LitGrade::MEMORIAL)) {
                $litEvent = LiturgicalEvent::fromObject($liturgicalEvent);
                $this->setDecreeReadings($liturgicalEvent->event_key, $litEvent);
                $this->Cal->addLiturgicalEvent($liturgicalEvent->event_key, $litEvent);
                $this->message(MessageKind::ADDED, date: $date, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                    /**translators:
                     * 1. Grade or rank of the liturgical event
                     * 2. Name of the liturgical event
                     * 3. Day of the liturgical event
                     * 4. Year from which the liturgical event has been added
                     * 5. Source of the information
                     * 6. Requested calendar year
                     */
                    _('The %1$s \'%2$s\' has been added on %3$s since the year %4$d (%5$s), applicable to the year %6$d.'),
                    $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                    $liturgicalEvent->name,
                    $this->localeDateFormatter->formatLocalizedDate($date),
                    $decreeItem->metadata->since_year,
                    $decreeItem->metadata->getUrl(),
                    $this->CalendarParams->Year
                ));
                $this->reduceMemorialsInAdventLentToCommemoration($liturgicalEvent);
                if ($liturgicalEvent->grade === LitGrade::MEMORIAL && $litEvent->grade === LitGrade::MEMORIAL) {
                    $this->removeWeekdaysEpiphanyOverridenByMemorials($liturgicalEvent->event_key);
                    $this->removeWeekdaysAdventOverridenByMemorials($liturgicalEvent->event_key);
                }
            } else {
                $this->handleCoincidenceDecree($decreeItem);
            }
        }
    }


    /**
     * Creates a LiturgicalEvent object based on information from a Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments
     * and adds it to the calendar.
     * @param DecreeItem $decreeItem
     * @return void
     */
    private function createLiturgicalEventFromDecree(DecreeItem $decreeItem): void
    {
        if ($decreeItem->liturgical_event instanceof DecreeItemCreateNewFixed) {
            $this->handleLiturgicalEventDecreeTypeFixed($decreeItem);
        } else {
            $this->handleLiturgicalEventDecreeTypeMobile($decreeItem);
        }
    }

    /**
     * Sets a property of a liturgical event (name, grade) based on a Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments
     * and adds a message to the list of messages for the calendar indicating that the property has been changed.
     * @param DecreeItem $decreeItem
     * @return void
     */
    private function setPropertyBasedOnDecree(DecreeItem $decreeItem): void
    {
        /** @var DecreeItemSetPropertyGrade|DecreeItemSetPropertyName $decreeLiturgicalEvent */
        $decreeLiturgicalEvent = $decreeItem->liturgical_event;
        /** @var DecreeItemSetPropertyGradeMetadata|DecreeItemSetPropertyNameMetadata $decreeMetadata */
        $decreeMetadata = $decreeItem->metadata;

        $existingLiturgicalEvent = $this->Cal->getLiturgicalEvent($decreeLiturgicalEvent->event_key);
        if ($existingLiturgicalEvent !== null) {
            if ($decreeLiturgicalEvent instanceof DecreeItemSetPropertyName) {
                //example: StMartha becomes Martha, Mary and Lazarus in 2021
                $this->Cal->setProperty($decreeLiturgicalEvent->event_key, 'name', $decreeLiturgicalEvent->name);
                /**translators:
                 * 1. Grade or rank of the liturgical event
                 * 2. Name of the liturgical event
                 * 3. New name of the liturgical event
                 * 4. Year from which the grade has been changed
                 * 5. Requested calendar year
                 * 6. Source of the information
                 */
                $message = _('The name of the %1$s \'%2$s\' has been changed to %3$s since the year %4$d, applicable to the year %5$d (%6$s).');
                $this->message(MessageKind::RENAMED, date: $existingLiturgicalEvent->date, eventKeys: [$decreeLiturgicalEvent->event_key], text: sprintf(
                    $message,
                    $existingLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                    '<i>' . $existingLiturgicalEvent->name . '</i>',
                    '<i>' . $decreeLiturgicalEvent->name . '</i>',
                    $decreeMetadata->since_year,
                    $this->CalendarParams->Year,
                    $decreeMetadata->getUrl()
                ));
            } elseif ($decreeMetadata instanceof DecreeItemSetPropertyGradeMetadata) {
                /** @var DecreeItemSetPropertyGrade $decreeLiturgicalEvent */
                if ($decreeLiturgicalEvent->grade->value > $existingLiturgicalEvent->grade->value) {
                    //example: StMaryMagdalene raised to Feast in 2016
                    /**translators:
                     * 1. Grade or rank of the liturgical event
                     * 2. Name of the liturgical event
                     * 3. New grade of the liturgical event
                     * 4. Year from which the grade has been changed
                     * 5. Requested calendar year
                     * 6. Source of the information
                     */
                    $message = _('The %1$s \'%2$s\' has been raised to the rank of %3$s since the year %4$d, applicable to the year %5$d (%6$s).');
                } else {
                    /**translators:
                     * 1. Grade or rank of the liturgical event
                     * 2. Name of the liturgical event
                     * 3. New grade of the liturgical event
                     * 4. Year from which the grade has been changed
                     * 5. Requested calendar year
                     * 6. Source of the information
                     */
                    $message = _('The %1$s \'%2$s\' has been lowered to the rank of %3$s since the year %4$d, applicable to the year %5$d (%6$s).');
                }
                $this->message(MessageKind::GRADE_CHANGED, date: $existingLiturgicalEvent->date, eventKeys: [$decreeLiturgicalEvent->event_key], text: sprintf(
                    $message,
                    $existingLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                    $existingLiturgicalEvent->name,
                    $decreeLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                    $decreeMetadata->since_year,
                    $this->CalendarParams->Year,
                    $decreeMetadata->getUrl()
                ));
                $this->Cal->setProperty($decreeLiturgicalEvent->event_key, 'grade', $decreeLiturgicalEvent->grade);
            }
        }
    }

    /**
     * The message that a saint has been declared a Doctor of the Church, agreeing with the saint's gender (#1109).
     *
     * The masculine message keeps the context-free msgid it always had, so its existing translations stay valid; the
     * feminine one is the same English text under the `(SING_FEMM)` context. Until a language translates the feminine
     * entry, pgettext() returns the English msgid, so the masculine translation is used instead rather than English.
     *
     * @param GrammaticalGender $gender The saint's grammatical gender
     * @return string The translated message, with placeholders for the name, the year of the declaration,
     *                the requested year and the source
     */
    private function doctorDeclaredMessage(GrammaticalGender $gender): string
    {
        /**translators:
         * 1. Name of the liturgical event (a man)
         * 2. Year in which was declared Doctor
         * 3. Requested calendar year
         * 4. Source of the information
         */
        $masculine = _('\'%1$s\' has been declared a Doctor of the Church since the year %2$d, applicable to the year %3$d (%4$s).');
        if (GrammaticalGender::MASCULINE === $gender) {
            return $masculine;
        }

        $msgid = '\'%1$s\' has been declared a Doctor of the Church since the year %2$d, applicable to the year %3$d (%4$s).';
        /**translators:
         * 1. Name of the liturgical event (a woman)
         * 2. Year in which was declared Doctor
         * 3. Requested calendar year
         * 4. Source of the information
         */
        $feminine = pgettext('(SING_FEMM)', '\'%1$s\' has been declared a Doctor of the Church since the year %2$d, applicable to the year %3$d (%4$s).');

        return $feminine === $msgid ? $masculine : $feminine;
    }

    /**
     * This function takes the list of Decrees of the Dicastery for Divine Worship and the Discipline of the Sacraments
     * which have elevated a liturgical event to the rank of Doctor of the Church and
     * updates the calendar accordingly.
     *
     * In particular, it checks if the year of the decree is not later than
     * the year of the calendar being generated, and if the liturgical event is
     * already present in the calendar. If so, it updates the name of the
     * liturgical event and adds a message to the list of messages for the calendar
     * indicating that the property has been changed.
     *
     * @return void
     */
    private function createDoctorsFromDecrees(): void
    {
        /** @var array<DecreeItem> */
        $doctorDecrees = $this->decreeItems->getDoctorDecrees();
        if (count($doctorDecrees) === 0) {
            throw new \InvalidArgumentException('There are no Decrees of the Dicastery for Divine Worship and the Discipline of the Sacraments for Doctors of the Church.');
        }

        foreach ($doctorDecrees as $doctorDecree) {
            /** @var DecreeItemMakeDoctor $doctorDecreeLiturgicalEvent */
            $doctorDecreeLiturgicalEvent = $doctorDecree->liturgical_event;

            /** @var DecreeItemMakeDoctorMetadata */
            $doctorDecreeMetadata = $doctorDecree->metadata;

            if ($this->CalendarParams->Year >= $doctorDecreeMetadata->since_year) {
                $existingLitEvent = $this->Cal->getLiturgicalEvent($doctorDecreeLiturgicalEvent->event_key);
                if ($existingLitEvent !== null) {
                    $message = $this->doctorDeclaredMessage($doctorDecreeLiturgicalEvent->gender);
                    $this->message(MessageKind::RENAMED, date: $existingLitEvent->date, eventKeys: [$doctorDecreeLiturgicalEvent->event_key], text: sprintf(
                        $message,
                        '<i>' . $existingLitEvent->name . '</i>',
                        $doctorDecreeMetadata->since_year,
                        $this->CalendarParams->Year,
                        $doctorDecreeMetadata->getUrl()
                    ));

                    // The decree's own name, in the requested language: its Latin already names the saint Doctor of the Church.
                    $etDoctor    = $doctorDecreeLiturgicalEvent->name;
                    $propertySet = $this->Cal->setProperty($doctorDecreeLiturgicalEvent->event_key, 'name', $etDoctor);
                    if (false === $propertySet) {
                        throw new \Exception('Could not set name for liturgical event ' . $doctorDecreeLiturgicalEvent->event_key . ' to ' . $etDoctor);
                    }
                }
            }
        }
    }


    /**
     * Applies memorials based on Decrees of the Dicastery for Divine Worship and the Discipline of the Sacraments to the calendar.
     *
     * @param LitGrade $grade The grade of the liturgical event (e.g. 'memorial', 'feast', etc.)
     *                               Defaults to LitGrade::MEMORIAL if not provided.
     * @param bool $applyDecree2009 Whether to also apply the 2009 optional memorial decree.
     * @return void
     */
    private function applyDecrees(LitGrade $grade = LitGrade::MEMORIAL, bool $applyDecree2009 = true): void
    {
        if (count($this->decreeItems) === 0) {
            throw new ServiceUnavailableException('We seem to be missing data for Decrees of the Dicastery for Divine Worship and the Discipline of the Sacraments: no data found!');
        }

        // filterByGrade excludes Doctors of the Church through the `makeDoctor` action
        $decreeItems = $this->decreeItems->filterByGrade($grade);
        if (count($decreeItems) === 0) {
            throw new ServiceUnavailableException('We seem to be missing data for Decrees that handle liturgical events of grade ' . $grade->value);
        }
        foreach ($decreeItems as $decreeItem) {
            // A decree that creates a celebration may stop adding it once a later book carries it (#1306)
            if ($decreeItem->metadata instanceof DecreeItemCreateNewMetadata && false === $decreeItem->metadata->appliesTo($this->CalendarParams->Year)) {
                continue;
            }
            if ($this->CalendarParams->Year >= $decreeItem->metadata->since_year) {
                switch ($decreeItem->metadata->action) {
                    case CalEventAction::CreateNew:
                        //example: MaryMotherChurch in 2018
                        $this->createLiturgicalEventFromDecree($decreeItem);
                        break;
                    case CalEventAction::SetProperty:
                        $this->setPropertyBasedOnDecree($decreeItem);
                        break;
                }
            }
        }

        if ($applyDecree2009 && $this->CalendarParams->Year === 2009) {
            //Conversion of St. Paul falls on a Sunday in the year 2009
            //Faculty to celebrate as optional memorial
            $this->applyOptionalMemorialDecree2009();
        }
    }

    /**
     * Creates a mobile LiturgicalEvent object based on information from a Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments
     * and adds it to the calendar.
     * @param DecreeItem $decreeItem The row from the database containing the information about the liturgical event
     * @return void
     */
    private function createMobileLiturgicalEvent(DecreeItem $decreeItem): void
    {
        /** @var DecreeItemCreateNewMobile $liturgicalEvent */
        $liturgicalEvent = $decreeItem->liturgical_event;
        $litEvent        = LiturgicalEvent::fromObject($liturgicalEvent);
        $this->setDecreeReadings($liturgicalEvent->event_key, $litEvent);
        $this->Cal->addLiturgicalEvent($liturgicalEvent->event_key, $litEvent);

        $this->message(MessageKind::ADDED, date: $litEvent->date, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
            /**translators:
             * 1. Grade or rank of the liturgical event being created
             * 2. Name of the liturgical event being created
             * 3. Indication of the mobile date for the liturgical event being created
             * 4. Year from which the liturgical event has been added
             * 5. Source of the information
             * 6. Requested calendar year
             */
            _('The %1$s \'%2$s\' has been added on %3$s since the year %4$d (%5$s), applicable to the year %6$d.'),
            $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
            $liturgicalEvent->name,
            $liturgicalEvent->strtotime,
            $decreeItem->metadata->since_year,
            $decreeItem->metadata->getUrl(),
            $this->CalendarParams->Year
        ));
    }

    /**
     * Whether a mobile liturgical event can be added to the calendar.
     *
     * A mobile liturgical event can be added to the calendar if it does not conflict with a Solemnity or Feast.
     *
     * If it does, we return false.
     *
     * If it only coincides with a liturgical event that is lesser or equal to memorial,
     * then we remove the coinciding liturgical event from the calendar
     * and add a message indicating what has happened, and we return true.
     *
     * @param DecreeItem $decreeItem
     * @return bool True if the mobile liturgical event can be added to the calendar, false if it has been
     *              superseded by a Solemnity or Feast.
     */
    private function canCreateNewMobileDecreeEvent(DecreeItem $decreeItem): bool
    {
        /** @var DecreeItemCreateNewMobile $decreeItemLiturgicalEvent */
        $decreeItemLiturgicalEvent = $decreeItem->liturgical_event;
        if ($decreeItemLiturgicalEvent->grade === LitGrade::MEMORIAL) {
            // A Memorial is superseded by Solemnities and Feasts, but not by Memorials of Saints
            if ($this->Cal->hasRankAtLeast($decreeItemLiturgicalEvent->date, LitGrade::FEAST)) {
                if ($this->Cal->hasRankAtLeast($decreeItemLiturgicalEvent->date, LitGrade::SOLEMNITY)) {
                    $coincidingLiturgicalEvent = $this->Cal->solemnityFromDate($decreeItemLiturgicalEvent->date);
                } elseif ($this->Cal->inFeastsLord($decreeItemLiturgicalEvent->date)) {
                    $coincidingLiturgicalEvent = $this->Cal->feastLordFromDate($decreeItemLiturgicalEvent->date);
                } else {
                    $coincidingLiturgicalEvent = $this->Cal->feastFromDate($decreeItemLiturgicalEvent->date);
                }

                if (null === $coincidingLiturgicalEvent) {
                    throw new \UnexpectedValueException('Whatever happened to the solemnity or feast that we were expecting to find for the date ' . $decreeItemLiturgicalEvent->date->format('Y-m-d') . '?');
                }

                $this->message(MessageKind::SUPPRESSED, date: $decreeItemLiturgicalEvent->date, eventKeys: [$decreeItemLiturgicalEvent->event_key, $coincidingLiturgicalEvent->event_key], text: sprintf(
                    /**translators:
                     * 1. Grade or rank of the liturgical event being created
                     * 2. Name of the liturgical event being created
                     * 3. Indication of the mobile date for the liturgical event being created
                     * 4. Year from which the liturgical event has been added
                     * 5. Source of the information
                     * 6. Grade or rank of superseding liturgical event
                     * 7. Name of superseding liturgical event
                     * 8. Requested calendar year
                     */
                    _('The %1$s \'%2$s\', added on %3$s since the year %4$d (%5$s), is however superseded by the %6$s \'%7$s\' in the year %8$d.'),
                    $decreeItemLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                    '<i>' . $decreeItemLiturgicalEvent->name . '</i>',
                    $decreeItemLiturgicalEvent->strtotime,
                    $decreeItem->metadata->since_year,
                    $decreeItem->metadata->getUrl(),
                    $coincidingLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                    '<i>' . $coincidingLiturgicalEvent->name . '</i>',
                    $this->CalendarParams->Year
                ));
                return false;
            } else {
                if ($this->Cal->inCalendar($decreeItemLiturgicalEvent->date)) {
                    $coincidingLiturgicalEvents = $this->Cal->getCalEventsFromDate($decreeItemLiturgicalEvent->date);
                    if (count($coincidingLiturgicalEvents) > 0) {
                        foreach ($coincidingLiturgicalEvents as $coincidingLiturgicalEventKey => $coincidingLiturgicalEvent) {
                            $this->message(MessageKind::SUPPRESSED, date: $decreeItemLiturgicalEvent->date, eventKeys: [$coincidingLiturgicalEventKey, $decreeItemLiturgicalEvent->event_key], text: sprintf(
                                /**translators:
                                 * 1. Requested calendar year
                                 * 2. Grade or rank of suppressed liturgical event
                                 * 3. Name of suppressed liturgical event
                                 * 4. Grade or rank of the liturgical event being created
                                 * 5. Name of the liturgical event being created
                                 * 6. Indication of the mobile date for the liturgical event being created
                                 * 7. Year from which the liturgical event has been added
                                 * 8. Source of the information
                                 */
                                _('In the year %1$d, the %2$s \'%3$s\' has been suppressed by the %4$s \'%5$s\', added on %6$s since the year %7$d (%8$s).'),
                                $this->CalendarParams->Year,
                                $coincidingLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                                '<i>' . $coincidingLiturgicalEvent->name . '</i>',
                                $decreeItemLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                                '<i>' . $decreeItemLiturgicalEvent->name . '</i>',
                                $decreeItemLiturgicalEvent->strtotime,
                                $decreeItem->metadata->since_year,
                                $decreeItem->metadata->getUrl()
                            ));
                            $this->Cal->removeLiturgicalEvent($coincidingLiturgicalEventKey);
                        }
                    }
                }
                return true;
            }
        }
        return false;
    }

    /**
     * The grade of the Immaculate Heart of Mary in the requested year:
     * an optional memorial until 1995, an obligatory memorial from 1996.
     *
     * @return LitGrade
     */
    private function immaculateHeartGrade(): LitGrade
    {
        return $this->CalendarParams->Year >= self::IMMACULATE_HEART_OBLIGATORY_SINCE
            ? LitGrade::MEMORIAL
            : LitGrade::MEMORIAL_OPT;
    }

    /**
     * Creates the memorial of the Immaculate Heart of Mary, if it does not fall on a Solemnity, Feast or Memorial.
     * From 1996, when it is an obligatory memorial, a coincidence with another obligatory memorial is handled
     * by {@see CalendarHandler::checkImmaculateHeartCoincidence()}, which reduces both to optional memorials.
     * Before 1996 it is an optional memorial, created with the other optional memorials, and it gives way
     * to an obligatory memorial on the same day.
     *
     * @return void
     *
     * @see https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000630_memoria-immaculati-cordis-mariae-virginis_lt.html
     */
    private function createImmaculateHeart()
    {
        //Immaculate Heart of Mary fixed on the Saturday following the second Sunday after Pentecost
        //( see Calendarium Romanum Generale in Missale Romanum Editio Typica 1970 )
        //Pentecost = Utilities::calcGregEaster( $this->CalendarParams->Year )->add( new \DateInterval( 'P'.( 7*7 ).'D' ) )
        //Second Sunday after Pentecost = Utilities::calcGregEaster( $this->CalendarParams->Year )->add( new \DateInterval( 'P'.( 7*9 ).'D' ) )
        //Following Saturday = Utilities::calcGregEaster( $this->CalendarParams->Year )->add( new \DateInterval( 'P'.( 7*9+6 ).'D' ) )
        $this->PropriumDeTempore['ImmaculateHeart']->setDate(Utilities::calcGregEaster($this->CalendarParams->Year)->add(new \DateInterval('P' . ( 7 * 9 + 6 ) . 'D')));
        $immaculateHeart = $this->PropriumDeTempore['ImmaculateHeart'];
        if ($immaculateHeart->grade !== $this->immaculateHeartGrade()) {
            $immaculateHeart = $immaculateHeart->withGrade($this->immaculateHeartGrade());
        }

        if (!$this->Cal->hasRankAtLeast($immaculateHeart->date, LitGrade::MEMORIAL)) {
            $this->Cal->addLiturgicalEvent(
                'ImmaculateHeart',
                LiturgicalEvent::fromObject($immaculateHeart)
            );

            //In years when this memorial coincides with another obligatory memorial, as happened in 2014 [ 28 June, Saint Irenaeus ] and 2015 [ 13 June, Saint Anthony of Padua ],
            // both must be considered optional for that year
            //source: https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000630_memoria-immaculati-cordis-mariae-virginis_lt.html
            //This is taken care of in the next code cycle, see tag IMMACULATEHEART: in the code comments ahead
        } else {
            $this->handleCoincidence($immaculateHeart, RomanMissal::EDITIO_TYPICA_1970);
        }
    }

    /**
     * In the Tertia Editio Typica (2002),
     * Saint Jane Frances de Chantal was moved from December 12 to August 12,
     * probably to allow local bishop's conferences to insert Our Lady of Guadalupe as an optional memorial on December 12
     * seeing that with the decree of March 25th 1999 of the Dicastery for Divine Worship and the Discipline of the Sacraments,
     * Our Lady of Guadalupe was granted as a Feast day for all dioceses and territories of the Americas
     * source: https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000628_guadalupe_lt.html
     */
    private function handleSaintJaneFrancesDeChantal(): void
    {
        $StJaneFrancesNewDate = DateTime::fromFormat('12-8-' . $this->CalendarParams->Year);
        // The transfer comes with the 2002 edition, and applies from the day it is in force (#1325)
        if (false === RomanMissal::isInForceOn(RomanMissal::EDITIO_TYPICA_TERTIA_2002, $StJaneFrancesNewDate)) {
            return;
        }
        $inForceFrom = $this->localeDateFormatter->formatLocalizedFullDate(
            DateTime::fromFormat(RomanMissal::getInUseFrom(RomanMissal::EDITIO_TYPICA_TERTIA_2002)->format('j-n-Y'))
        );

        $langs = ['la' => 'lt', 'es' => 'es'];
        $lang  = in_array(LitLocale::$PRIMARY_LANGUAGE, array_keys($langs)) ? $langs[LitLocale::$PRIMARY_LANGUAGE] : 'lt';

        if (self::dateIsNotSunday($StJaneFrancesNewDate) && !$this->Cal->hasRankAtLeast($StJaneFrancesNewDate, LitGrade::MEMORIAL)) {
            $litEvent = $this->Cal->getLiturgicalEvent('StJaneFrancesDeChantal');
            if ($litEvent !== null) {
                $this->Cal->moveLiturgicalEventDate('StJaneFrancesDeChantal', $StJaneFrancesNewDate);
                $this->message(MessageKind::MOVED, date: $StJaneFrancesNewDate, eventKeys: ['StJaneFrancesDeChantal'], text: sprintf(
                    /**translators: 1: LiturgicalEvent name, 2: Source of the information, 3: Requested calendar year, 4: Day from which the transfer applies  */
                    _('The optional memorial \'%1$s\' has been transferred from Dec. 12 to Aug. 12 since %4$s (%2$s), applicable to the year %3$d.'),
                    $litEvent->name,
                    "<a href=\"https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000628_guadalupe_$lang.html\" target=\"_blank\">"
                        . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                        . '</a>',
                    $this->CalendarParams->Year,
                    $inForceFrom
                ));
            } else {
                //perhaps it wasn't created on December 12th because it was superseded by a Sunday, Solemnity or Feast
                //but seeing that there is no problem for August 12th, let's go ahead and try creating it again
                $propriumDeSanctisEvent = $this->missalsMap[RomanMissal::EDITIO_TYPICA_1970]['StJaneFrancesDeChantal'];
                $propriumDeSanctisEvent->setDate($StJaneFrancesNewDate);
                $litEvent = LiturgicalEvent::fromObject($propriumDeSanctisEvent);
                $this->Cal->addLiturgicalEvent('StJaneFrancesDeChantal', $litEvent);
                $this->message(MessageKind::MOVED, date: $StJaneFrancesNewDate, eventKeys: ['StJaneFrancesDeChantal'], text: sprintf(
                    /**translators: 1: LiturgicalEvent name, 2: Source of the information, 3: Requested calendar year, 4: Day from which the transfer applies  */
                    _('The optional memorial \'%1$s\', which would have been superseded this year by a Sunday or Solemnity were it on Dec. 12, has however been transferred to Aug. 12 since %4$s (%2$s), applicable to the year %3$d.'),
                    $litEvent->name,
                    "<a href=\"https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000628_guadalupe_$lang.html\" target=\"_blank\">"
                        . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                        . '</a>',
                    $this->CalendarParams->Year,
                    $inForceFrom
                ));
            }
        } else {
            $coincidingLiturgicalEvent = $this->Cal->determineSundaySolemnityOrFeast($StJaneFrancesNewDate, 'StJaneFrancesDeChantal');
            $litEvent                  = $this->Cal->getLiturgicalEvent('StJaneFrancesDeChantal');
            // we can't keep it, but we still need to remove it from Dec 12th if it's there!!! It is kept on record as
            // suppressed on Aug 12th, its day from now on, so that a layer restoring it finds it there
            if ($litEvent !== null) {
                $this->Cal->moveLiturgicalEventDate('StJaneFrancesDeChantal', $StJaneFrancesNewDate);
                $this->Cal->removeLiturgicalEvent('StJaneFrancesDeChantal');
            }
            $row = $this->missalsMap[RomanMissal::EDITIO_TYPICA_1970]['StJaneFrancesDeChantal'];
            $this->message(MessageKind::SUPPRESSED, date: $StJaneFrancesNewDate, eventKeys: ['StJaneFrancesDeChantal', $coincidingLiturgicalEvent->event->event_key], text: sprintf(
                /**translators: 1: LiturgicalEvent name, 2: Source of the information, 3: Requested calendar year, 4: Coinciding LiturgicalEvent grade, 5: Coinciding LiturgicalEvent name, 6: Day from which the transfer applies */
                _('The optional memorial \'%1$s\' has been transferred from Dec. 12 to Aug. 12 since %6$s (%2$s), applicable to the year %3$d. However, it is superseded by the %4$s \'%5$s\' in the year %3$d.'),
                $row->name,
                "<a href=\"https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20000628_guadalupe_$lang.html\" target=\"_blank\">"
                    . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                    . '</a>',
                $this->CalendarParams->Year,
                $coincidingLiturgicalEvent->grade_lcl,
                $coincidingLiturgicalEvent->event->name,
                $inForceFrom
            ));
        }
    }


    /**
     * The Conversion of St. Paul falls on a Sunday in the year 2009.
     * However, considering that it is the Year of Saint Paul,
     * with decree of Jan 25 2008 the Dicastery for Divine Worship and the Discipline of the Sacraments gave faculty to the single churches
     * to celebrate the Conversion of St. Paul anyways. So let's re-insert it as an optional memorial?
     * https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20080125_san-paolo_la.html
     */
    private function applyOptionalMemorialDecree2009(): void
    {
        $litEvent = $this->Cal->getLiturgicalEvent('ConversionStPaul');
        if ($litEvent === null) {
            $propriumDeSanctisEvent = $this->missalsMap[RomanMissal::EDITIO_TYPICA_1970]['ConversionStPaul'];
            $litEvent               = new LiturgicalEvent(
                $propriumDeSanctisEvent->name,
                DateTime::fromFormat('25-1-2009'),
                LitColor::WHITE,
                LitEventType::FIXED,
                LitGrade::MEMORIAL_OPT,
                LitCommon::PROPRIO,
                null
            );
            $this->Cal->addLiturgicalEvent('ConversionStPaul', $litEvent);
            $langs = ['fr' => 'fr', 'en' => 'en', 'it' => 'it', 'la' => 'lt', 'pt' => 'pt', 'es' => 'sp', 'de' => 'ge'];
            $lang  = in_array(LitLocale::$PRIMARY_LANGUAGE, array_keys($langs)) ? $langs[LitLocale::$PRIMARY_LANGUAGE] : 'en';
            $this->message(MessageKind::REINSTATED, date: $litEvent->date, eventKeys: ['ConversionStPaul'], text: sprintf(
                /**translators: 1: LiturgicalEvent name, 2: Source of the information  */
                _('The Feast \'%1$s\' would have been suppressed this year ( 2009 ) since it falls on a Sunday, however being the Year of the Apostle Paul, as per the %2$s it has been reinstated so that local churches can optionally celebrate the memorial.'),
                '<i>' . $propriumDeSanctisEvent->name . '</i>',
                "<a href=\"https://www.vatican.va/roman_curia/congregations/ccdds/documents/rc_con_ccdds_doc_20080125_san-paolo_$lang.html\" target=\"_blank\">"
                    . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments')
                    . '</a>'
            ));
        }
    }

    /**
     * Calculates the liturgical events for Weekdays of Easter, from the Monday of the Octave of Easter to the Saturday before Pentecost.
     *
     * The events are keyed as "EasterWeekdayXMonday" where X is the week number (1, 2, 3, etc.) and Monday is the day of the week (Monday, Tuesday, Wednesday, etc.).
     *
     * The dates for the Weekdays of Easter are calculated starting from Easter Sunday itself, and then counting up one day at a time until the Saturday before Pentecost.
     * For each weekday, the event name is generated as follows:
     * - For the Latin locale, the name is in the format "Feria II Hebdomadæ X Paschæ" (from the Latin catalogue), where X is the week number in ordinal form (Primæ, Secundæ, etc.).
     * - For all other locales, the name is in the format "Monday of the X Week of Easter", where X is the week number in ordinal form, according to the current locale.
     * - The event color is always white.
     * - The event type is always MOBILE.
     * - The event grade is always WEEKDAY.
     * - The event psalter_week is set to the week number.
     *
     * III. 13. ***Weekdays of the Easter season, from the Monday after the Octave of Easter to the Saturday before Pentecost***
     * Weekdays that are already in the calendar are left as they are, so that this can be called again
     * to fill the days that a national calendar has freed.
     *
     * @return void
     */
    private function calculateWeekdaysEaster(): void
    {
        $Easter    = $this->Cal->getLiturgicalEvent('Easter');
        $Pentecost = $this->Cal->getLiturgicalEvent('Pentecost');
        if (null === $Easter || null === $Pentecost) {
            throw new ServiceUnavailableException('For had He not died, He would not have risen again; and had He not risen again, no one would have believed in Him; and had no one believed in Him, no one would have been redeemed. (St. Augustine, Sermon 213)');
        }

        $DoMEaster   = $Easter->date->format('j');    // day of the month of Easter
        $MonthEaster = $Easter->date->format('n');    // month of Easter
        //let's start cycling dates one at a time starting from Easter itself
        $weekdayEasterDate = DateTime::fromFormat($DoMEaster . '-' . $MonthEaster . '-' . $this->CalendarParams->Year);
        $weekdayEasterCnt  = 1;
        while ($weekdayEasterDate >= $Easter->date && $weekdayEasterDate < $Pentecost->date) {
            $weekdayEasterDate = DateTime::fromFormat($DoMEaster . '-' . $MonthEaster . '-' . $this->CalendarParams->Year)->add(new \DateInterval('P' . $weekdayEasterCnt . 'D'));
            if (!$this->Cal->hasRankAtLeast($weekdayEasterDate, LitGrade::MEMORIAL) && self::dateIsNotSunday($weekdayEasterDate)) {
                $upper                  = (int) $weekdayEasterDate->format('z');
                $diff                   = $upper - (int) $Easter->date->format('z'); //day count between current day and Easter Sunday
                $currentEasterWeek      = ( ( $diff - $diff % 7 ) / 7 ) + 1; //week count between current day and Easter Sunday
                $name                   = $this->weekdayNames->easterWeekday($currentEasterWeek, (int) $weekdayEasterDate->format('w'));
                $dayOfTheWeekEnglish    = $this->dayOfTheWeekEnglish->format($weekdayEasterDate->format('U'));
                $event_key              = 'EasterWeekday' . $currentEasterWeek . $dayOfTheWeekEnglish;
                $litEvent               = new LiturgicalEvent(
                    $name,
                    $weekdayEasterDate,
                    LitColor::WHITE,
                    LitEventType::MOBILE,
                    LitGrade::WEEKDAY,
                    LitCommon::NONE,
                    null
                );
                $litEvent->psalter_week = $this->Cal::psalterWeek($currentEasterWeek);
                $this->addWeekday($event_key, $litEvent);
            }
            $weekdayEasterCnt++;
        }
    }

    /**
     * Calculates the dates for weekdays of Ordinary Time throughout the liturgical year
     * and creates the corresponding LiturgicalEvents in the calendar.
     *
     * Weekdays of Ordinary Time are divided into two parts:
     * - The first part begins the day after the Baptism of the Lord and ends with Ash Wednesday.
     * - The second part begins the day after Pentecost and ends with the Feast of Christ the King.
     *
     * For each weekday, the event name is generated in the format:
     * - For the Latin locale, "Feria II Hebdomadæ X per annum" (from the Latin catalogue), where X is the week number in ordinal form (Primæ, Secundæ, etc).
     * - For all other locales, "Monday of the X Week of Ordinary Time", where X is the week number in ordinal form according to the current locale.
     *
     * The event color is green, and the event type is MOBILE, with a grade of WEEKDAY.
     *
     * III. 13. ***Weekdays of Ordinary time***
     * Weekdays that are already in the calendar are left as they are, so that this can be called again
     * to fill the days that a national calendar has freed.
     *
     * @return void
     */
    private function calculateWeekdaysOrdinaryTime(): void
    {
        // A proper Solemnity may have replaced the Baptism of the Lord on its day: its date still ends Christmas Time
        $BaptismLord  = $this->Cal->getBaptismLordDate();
        $AshWednesday = $this->Cal->getLiturgicalEvent('AshWednesday');
        if (null === $BaptismLord || null === $AshWednesday) {
            throw new ServiceUnavailableException('The Lord was baptized, not to be cleansed Himself, but to cleanse the waters, so that those waters, cleansed by the flesh of Christ who knew no sin, might have the power of baptism. (St. Ambrose of Milan - On the Mysteries, 4.20)');
        }
        // In the first part of the year, weekdays of ordinary time begin the day after the Baptism of the Lord
        $FirstWeekdaysLowerLimit = $BaptismLord;
        // and end with Ash Wednesday
        $FirstWeekdaysUpperLimit = $AshWednesday->date;

        $ordWeekday        = 1;
        $currentOrdWeek    = 1;
        $firstOrdinaryDate = DateTime::fromFormat($this->BaptismLordFmt)->modify($this->BaptismLordMod);
        $firstSundayDate   = DateTime::fromFormat($this->BaptismLordFmt)->modify($this->BaptismLordMod)->modify('next Sunday');
        $dayFirstSunday    = (int) $firstSundayDate->format('z');

        while ($firstOrdinaryDate >= $FirstWeekdaysLowerLimit && $firstOrdinaryDate < $FirstWeekdaysUpperLimit) {
            $firstOrdinaryDate = DateTime::fromFormat($this->BaptismLordFmt)->modify($this->BaptismLordMod)->add(new \DateInterval('P' . $ordWeekday . 'D'));
            if (!$this->Cal->hasRankAtLeast($firstOrdinaryDate, LitGrade::MEMORIAL)) {
                // The Baptism of the Lord is the First Sunday, so the weekdays following are of the First Week of Ordinary Time
                // After the Second Sunday, let's calculate which week of Ordinary Time we're in
                if ($firstOrdinaryDate > $firstSundayDate) {
                    $upper          = (int) $firstOrdinaryDate->format('z');
                    $diff           = $upper - $dayFirstSunday;
                    $currentOrdWeek = ( ( $diff - $diff % 7 ) / 7 ) + 2;
                }
                $name                   = $this->weekdayNames->ordinaryTimeWeekday($currentOrdWeek, (int) $firstOrdinaryDate->format('w'));
                $dayOfTheWeekEnglish    = $this->dayOfTheWeekEnglish->format($firstOrdinaryDate->format('U'));
                $event_key              = 'OrdWeekday' . $currentOrdWeek . $dayOfTheWeekEnglish;
                $litEvent               = new LiturgicalEvent(
                    $name,
                    $firstOrdinaryDate,
                    LitColor::GREEN,
                    LitEventType::MOBILE,
                    LitGrade::WEEKDAY,
                    LitCommon::NONE,
                    null
                );
                $litEvent->psalter_week = $this->Cal::psalterWeek($currentOrdWeek);
                $this->addWeekday($event_key, $litEvent);
            }
            $ordWeekday++;
        }

        $Pentecost = $this->Cal->getLiturgicalEvent('Pentecost');
        if (null === $Pentecost) {
            throw new ServiceUnavailableException('Where the Church is, there is the Spirit of God; and where the Spirit of God is, there is the Church and every kind of grace. (St. Irenaeus of Lyons - Against Heresies III.17.2)');
        }

        // In the second part of the year, weekdays of ordinary time begin the day after Pentecost
        $secondWeekdaysLowerLimit = $Pentecost->date;
        // and end with the Feast of Christ the King (four Sundays before Christmas)
        $secondWeekdaysUpperLimit = DateTime::fromFormat('25-12-' . $this->CalendarParams->Year)->modify('last Sunday')->sub(new \DateInterval('P' . ( 3 * 7 ) . 'D'));

        //$currentOrdWeek = 1;
        $ordWeekday       = 1;
        $lastOrdinaryDate = Utilities::calcGregEaster($this->CalendarParams->Year)->add(new \DateInterval('P' . ( 7 * 7 ) . 'D'));
        $dayLastSunday    = (int) DateTime::fromFormat('25-12-' . $this->CalendarParams->Year)->modify('last Sunday')->sub(new \DateInterval('P' . ( 3 * 7 ) . 'D'))->format('z');

        while ($lastOrdinaryDate >= $secondWeekdaysLowerLimit && $lastOrdinaryDate < $secondWeekdaysUpperLimit) {
            $lastOrdinaryDate = Utilities::calcGregEaster($this->CalendarParams->Year)->add(new \DateInterval('P' . ( 7 * 7 + $ordWeekday ) . 'D'));
            if (!$this->Cal->hasRankAtLeast($lastOrdinaryDate, LitGrade::MEMORIAL)) {
                $lower               = (int) $lastOrdinaryDate->format('z');
                $diff                = $dayLastSunday - $lower; //day count between current day and Christ the King Sunday
                $weekDiff            = ( ( $diff - $diff % 7 ) / 7 ); //week count between current day and Christ the King Sunday;
                $currentOrdWeek      = 34 - $weekDiff;
                $name                = $this->weekdayNames->ordinaryTimeWeekday($currentOrdWeek, (int) $lastOrdinaryDate->format('w'));
                $dayOfTheWeekEnglish = $this->dayOfTheWeekEnglish->format($lastOrdinaryDate->format('U'));
                $event_key           = 'OrdWeekday' . $currentOrdWeek . $dayOfTheWeekEnglish;
                $litEvent            = new LiturgicalEvent(
                    $name,
                    $lastOrdinaryDate,
                    LitColor::GREEN,
                    LitEventType::MOBILE,
                    LitGrade::WEEKDAY,
                    LitCommon::NONE,
                    null
                );

                $litEvent->psalter_week = $this->Cal::psalterWeek($currentOrdWeek);
                $this->addWeekday($event_key, $litEvent);
            }
            $ordWeekday++;
        }
    }

    /**
     * On Saturdays in Ordinary Time when there is no obligatory memorial, an optional memorial of the Blessed Virgin Mary is allowed.
     *
     * We cycle through all Saturdays of the year checking that it falls in Ordinary Time and that there isn't an obligatory memorial.
     * First we find the first Saturday of the civil year ( to do this we actually have to find the last Saturday of the previous year,
     * so that our cycle using "next Saturday" logic will actually start from the first Saturday of the year ),
     * and then continue for every next Saturday until we reach the last Saturday of the year.
     *
     * III. 15. ***Saturday Memorial of the Blessed Virgin Mary: On Saturdays in Ordinary Time when there is no obligatory memorial, an optional memorial of the Blessed Virgin Mary is allowed.***
     *
     * @param bool $onlyMissing Once a diocese's rows are applied: add it only on the Saturdays that do not have it yet
     *                          (a row lowered their memorial), under keys that name no other occurrence, active or
     *                          suppressed.
     */
    private function calculateSaturdayMemorialBVM(bool $onlyMissing = false): void
    {
        $currentSaturdayDate = new DateTime("previous Saturday January {$this->CalendarParams->Year}", new \DateTimeZone('UTC'));
        $lastSaturdayDate    = new DateTime("last Saturday December {$this->CalendarParams->Year}", new \DateTimeZone('UTC'));
        $SatMemBVM_cnt       = 0;
        while ($currentSaturdayDate <= $lastSaturdayDate) {
            $currentSaturdayDate = DateTime::fromFormat($currentSaturdayDate->format('j-n-Y'))->modify('next Saturday');
            if ($this->Cal->inOrdinaryTime($currentSaturdayDate) && !$this->Cal->hasRankAtLeast($currentSaturdayDate, LitGrade::MEMORIAL)) {
                if ($onlyMissing && [] !== array_filter(array_keys($this->Cal->getCalEventsFromDate($currentSaturdayDate)), static fn (int|string $key): bool => str_starts_with((string) $key, 'SatMemBVM'))) {
                    continue;
                }
                do {
                    $memID = 'SatMemBVM' . ++$SatMemBVM_cnt;
                } while ($onlyMissing && ( null !== $this->Cal->getLiturgicalEvent($memID) || $this->Cal->isSuppressed($memID) ));
                $name     = _('Saturday Memorial of the Blessed Virgin Mary');
                $litEvent = new LiturgicalEvent(
                    $name,
                    $currentSaturdayDate,
                    LitColor::WHITE,
                    LitEventType::MOBILE,
                    LitGrade::MEMORIAL_OPT,
                    LitCommon::BEATAE_MARIAE_VIRGINIS
                );
                $this->Cal->addLiturgicalEvent($memID, $litEvent);
            }
        }
    }

    /**
     * Loads the JSON data for the specified National calendar.
     *
     * @return void
     */
    private function loadNationalCalendarData(): void
    {
        if (null === $this->CalendarParams->NationalCalendar) {
            return;
        }

        if ('VA' === $this->CalendarParams->NationalCalendar) {
            return;
        }

        $NationalDataFile = strtr(
            JsonData::NATIONAL_CALENDAR_FILE->path(),
            [ '{nation}' => $this->CalendarParams->NationalCalendar ]
        );

        $nationalDataJson   = Utilities::jsonFileToObject($NationalDataFile);
        $this->NationalData = NationalData::fromObject($nationalDataJson);

        if (count($this->NationalData->metadata->locales) === 1) {
            $this->CalendarParams->Locale = $this->NationalData->metadata->locales[0];
        } else {
            // If multiple locales are available for the national calendar,
            // the desired locale should be set in the Accept-Language header.
            // That header is negotiated against this nation's own declared locales
            // here — see self::resolveCalendarLocale() — rather than merely tested for
            // literal membership in them: Canada declares ['en_CA', 'fr_CA'], and the
            // range `fr` matches `fr_CA` under RFC 4647 basic filtering (#845).
            $this->CalendarParams->Locale = $this->resolveCalendarLocale($this->NationalData->metadata->locales);
        }
    }

    /**
     * Applies conditional rules to a liturgical event date
     *
     * @param DateTime $originalDate The original date of the liturgical event
     * @param ConditionalRule[] $rules The conditional rules to apply
     * @param string $eventKey The event key for logging purposes
     * @return DateTime The potentially modified date
     */
    private function applyConditionalRules(DateTime $originalDate, array $rules, string $eventKey): DateTime
    {
        $currentDate = clone $originalDate;

        foreach ($rules as $rule) {
            if ($rule->condition->matches($currentDate, $this->Cal)) {
                $previousDate = clone $currentDate;
                $newDate      = $rule->then->apply($currentDate);

                // Add a message about the rule application
                $previousDateStr = $this->localeDateFormatter->formatLocalizedDate($previousDate);
                $newDateStr      = $this->localeDateFormatter->formatLocalizedDate($newDate);
                $this->message(MessageKind::MOVED, date: $newDate, eventKeys: [$eventKey], text: sprintf(
                    /**translators: 1: Event key, 2: Original date, 3: New date, 4: Requested calendar year */
                    _('The liturgical event \'%1$s\' has been moved from %2$s to %3$s due to conditional rules in the year %4$d.'),
                    $eventKey,
                    $previousDateStr,
                    $newDateStr,
                    $this->CalendarParams->Year
                ));

                $currentDate = $newDate;
            }
        }

        return $currentDate;
    }

    /**
     * The grade a celebration has as a patron: the grade of the row, unless the celebration already has a higher one,
     * which it keeps, since a patronage never lowers a celebration (*Normae circa Patronos constituendos*, 1973; #1256).
     * When it keeps its own, a message dated on its day names the row.
     *
     * @param LitGrade $rowGrade The grade the `makePatron` row gives.
     * @param LiturgicalEvent $celebration The celebration the row names, as it is this year.
     * @param string $patronName The name of the celebration as a patron.
     * @param string $calendarName The calendar whose patron it is: the id of a national calendar, or the name of a diocese.
     * @return LitGrade
     */
    private function patronGrade(string $eventKey, LitGrade $rowGrade, LiturgicalEvent $celebration, string $patronName, string $calendarName): LitGrade
    {
        if ($rowGrade->value >= $celebration->grade->value) {
            return $rowGrade;
        }
        $this->message(MessageKind::DATA_ISSUE, date: $celebration->date, eventKeys: [$eventKey], text: sprintf(
            /**translators:
             * 1. Name of the celebration, as a patron
             * 2. The calendar: the id of a national calendar, or the name of a diocese
             * 3. Grade the patronage gives
             * 4. Grade the celebration has
             * 5. Requested calendar year
             */
            _('The row that makes \'%1$s\' a patron of %2$s gives it the grade of %3$s, lower than its own grade of %4$s: a patronage does not lower a celebration, which keeps its grade in the year %5$d.'),
            $patronName,
            $calendarName,
            $rowGrade->i18n($this->CalendarParams->Locale, false),
            $celebration->grade->i18n($this->CalendarParams->Locale, false),
            $this->CalendarParams->Year
        ));
        return $celebration->grade;
    }

    /**
     * Handles a liturgical event for a National calendar that is missing from the calendar.
     * If the liturgical event is suppressed by a Sunday or a Solemnity,
     * a message is added to the Messages array, indicating what has happened.
     *
     * If the liturgical event coincides with another liturgical event, it is added to the calendar,
     * but the message is still added to the Messages array.
     *
     * @param LitCalItemMakePatron|DiocesanLitCalItemMakePatron $liturgicalEvent the row that makes the liturgical event a patron
     * @param string $calendarName the calendar whose patron it is: the id of a national calendar, or the name of a diocese
     * @return void
     */
    private function handleMissingPatronEvent(LitCalItemMakePatron|DiocesanLitCalItemMakePatron $liturgicalEvent, string $calendarName): void
    {
        if ($this->Cal->isSuppressed($liturgicalEvent->event_key)) {
            $suppressedEvent = $this->Cal->getSuppressedEventByKey($liturgicalEvent->event_key);
            if (null === $suppressedEvent) {
                throw new ServiceUnavailableException('Suppressed event not found, we expected to find it by its key ' . $liturgicalEvent->event_key . '.');
            }

            // A diocese that gives the celebration no title of its own keeps its name
            $patronName = $liturgicalEvent instanceof DiocesanLitCalItemMakePatron && false === $liturgicalEvent->hasOwnName()
                ? $suppressedEvent->name
                : $liturgicalEvent->name;

            // A patronage never lowers a celebration (#1256)
            $grade = $this->patronGrade($liturgicalEvent->event_key, $liturgicalEvent->grade, $suppressedEvent, $patronName, $calendarName);

            // A patron raised to a Solemnity, on a Sunday of Advent, Lent or Easter, is transferred as any proper
            // Solemnity is (General Norms for the Liturgical Year and the Calendar, n. 5)
            $transferDate = $grade->value >= LitGrade::SOLEMNITY->value
                ? $this->sundayTransferDateFor($suppressedEvent->date)
                : null;
            if (null !== $transferDate) {
                $this->Cal->addLiturgicalEvent(
                    $liturgicalEvent->event_key,
                    new LiturgicalEvent($patronName, $transferDate, $suppressedEvent->color, LitEventType::FIXED, $grade, LitCommon::PROPRIO)
                );
                $this->Cal->reinstateEvent($liturgicalEvent->event_key, $transferDate);
                $this->addSundayTransferMessage($liturgicalEvent->event_key, $patronName, $suppressedEvent->date, $transferDate);
                return;
            }

            $this->reportOrReinstateSuppressedPatron($liturgicalEvent, $grade, $suppressedEvent, $patronName, $calendarName);
        }
    }

    /**
     * For a patron that is suppressed on its day and not transferred ({@see self::handleMissingPatronEvent()}): when a
     * Solemnity, Feast, Memorial or Sunday suppressed it, reinstates it if what suppressed it is a Feast or a Memorial
     * (unless the patron is a Feast that is omitted on that day), and reports either outcome.
     *
     * @param LitCalItemMakePatron|DiocesanLitCalItemMakePatron $liturgicalEvent the row that makes the liturgical event a patron
     * @param LitGrade $grade the grade of the patron: the row's, or the celebration's own when it is higher
     * @param LiturgicalEvent $suppressedEvent the suppressed liturgical event
     * @param string $patronName the name the patron is celebrated with
     * @param string $calendarName the calendar whose patron it is: the id of a national calendar, or the name of a diocese
     * @return void
     */
    private function reportOrReinstateSuppressedPatron(
        LitCalItemMakePatron|DiocesanLitCalItemMakePatron $liturgicalEvent,
        LitGrade $grade,
        LiturgicalEvent $suppressedEvent,
        string $patronName,
        string $calendarName
    ): void {
        // Let's check if it was suppressed by a Solemnity, Feast, Memorial or Sunday,
        // so we can give some feedback and maybe even recreate the liturgical event if applicable
        if ($this->Cal->hasRankAtLeast($suppressedEvent->date, LitGrade::MEMORIAL) || LiturgicalEventCollection::dateIsSunday($suppressedEvent->date)) {
            $coincidingLiturgicalEvent = $this->Cal->determineSundaySolemnityOrFeast($suppressedEvent->date, $liturgicalEvent->event_key);
            // If it was suppressed by a Feast or Memorial, we should be able to create it
            // so we'll get the required properties back from the suppressed event;
            // but a patron that is only a Feast is omitted on a Sunday of Ordinary Time or Christmas Time,
            // or on a Feast of the Lord (Universal Norms, nn. 59-60; Notitiae 102 [1975], p. 61)
            $omittedFeast = $grade->value <= LitGrade::FEAST->value
                && $this->Cal->hasRankAtLeast($suppressedEvent->date, LitGrade::FEAST_LORD);
            if (false === $omittedFeast && $this->Cal->inFeastsOrMemorials($suppressedEvent->date)) {
                $this->Cal->addLiturgicalEvent(
                    $liturgicalEvent->event_key,
                    new LiturgicalEvent(
                        $patronName,
                        $suppressedEvent->date,
                        $suppressedEvent->color,
                        LitEventType::FIXED,
                        $grade,
                        LitCommon::PROPRIO
                    )
                );
                // No longer suppressed: the metadata says it was reinstated
                $this->Cal->reinstateEvent($liturgicalEvent->event_key);
                $kind    = MessageKind::REINSTATED;
                $message = '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> ' . sprintf(
                    /**translators:
                     * 1. Grade of the liturgical event
                     * 2. Name of the liturgical event
                     * 3. Date on which the liturgical event is usually celebrated
                     * 4. Grade of the superseding liturgical event
                     * 5. Name of the superseding liturgical event
                     * 6. Requested calendar year
                     * 7. National or wider region calendar, or name of the diocese
                     */
                    _('The %1$s \'%2$s\', usually celebrated on %3$s, was suppressed by the %4$s \'%5$s\' in the year %6$d, however being elevated to a Patronal festivity for the Calendar %7$s, it has been reinstated.'),
                    $grade->i18n($this->CalendarParams->Locale, false),
                    $patronName,
                    $this->localeDateFormatter->formatLocalizedDate($suppressedEvent->date),
                    $coincidingLiturgicalEvent->grade_lcl,
                    $coincidingLiturgicalEvent->event->name,
                    $this->CalendarParams->Year,
                    $calendarName
                );
            } else {
                $kind    = MessageKind::SUPPRESSED;
                $message = '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> ' . sprintf(
                    /**translators:
                     * 1. Grade of the liturgical event
                     * 2. Name of the liturgical event
                     * 3. Date on which the liturgical event is usually celebrated
                     * 4. Grade of the superseding liturgical event
                     * 5. Name of the superseding liturgical event
                     * 6. Requested calendar year
                     * 7. National or wider region calendar, or name of the diocese
                     */
                    _('The %1$s \'%2$s\', usually celebrated on %3$s, was suppressed by the %4$s \'%5$s\' in the year %6$d, and though it would be elevated to a Patronal festivity for the Calendar %7$s, it has not been reinstated.'),
                    $grade->i18n($this->CalendarParams->Locale, false),
                    $patronName,
                    $this->localeDateFormatter->formatLocalizedDate($suppressedEvent->date),
                    $coincidingLiturgicalEvent->grade_lcl,
                    $coincidingLiturgicalEvent->event->name,
                    $this->CalendarParams->Year,
                    $calendarName
                );
            }
            $this->message($kind, date: $suppressedEvent->date, eventKeys: [$liturgicalEvent->event_key, $coincidingLiturgicalEvent->event->event_key], text: $message);
        }
    }

    /**
     * Checks if a LiturgicalEvent can be created on a given date
     * This means that the LiturgicalEvent is not superseded by a Solemnity or a Feast of higher rank
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent the row of data from the JSON file containing the information about the liturgical event
     * @return bool true if the liturgical event can be created, false if it is superseded by a Solemnity or a Feast
     */
    private function liturgicalEventCanBeCreated(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent): bool
    {
        // A celebration kept only where it applies takes no part in precedence, at any grade: it is shown, never refused
        if ($liturgicalEvent->only_where_applicable) {
            return true;
        }
        switch ($liturgicalEvent->grade) {
            case LitGrade::MEMORIAL_OPT:
                // On a privileged weekday every memorial is only a Commemoration, so an obligatory one does not exclude
                // it, whether or not the weekday is already there: a row may give it back only later (#1199)
                return !$this->Cal->hasRankAtLeast(
                    $liturgicalEvent->date,
                    $this->isPrivilegedWeekdayDate($liturgicalEvent->date) ? LitGrade::FEAST : LitGrade::MEMORIAL
                );
            case LitGrade::MEMORIAL:
                return !$this->Cal->hasRankAtLeast($liturgicalEvent->date, LitGrade::FEAST);
                //however we still have to handle possible coincidences with another memorial
            case LitGrade::FEAST:
            case LitGrade::FEAST_LORD:
                return !$this->Cal->hasRankAtLeast($liturgicalEvent->date, LitGrade::SOLEMNITY);
                //however we still have to handle possible coincidences with another feast
            case LitGrade::SOLEMNITY:
                return true;
                //however we still have to handle possible coincidences with another solemnity
        }
        return false;
    }

    /**
     * Checks if a LiturgicalEvent does not coincide with another LiturgicalEvent of equal or higher rank
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent the row of data from the JSON file containing the information about the liturgical event
     * @return bool true if the liturgical event does not coincide with another liturgical event of equal or higher rank, false if it does
     */
    private function liturgicalEventDoesNotCoincide(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent): bool
    {
        // A celebration kept only where it applies takes no part in precedence, at any grade: it is added beside what it meets
        if ($liturgicalEvent->only_where_applicable) {
            return true;
        }
        switch ($liturgicalEvent->grade) {
            case LitGrade::MEMORIAL_OPT:
                return true;
                //optional memorials never have problems as regards coincidence with another optional memorial
            case LitGrade::MEMORIAL:
                return $this->Cal->notInMemorials($liturgicalEvent->date);
            case LitGrade::FEAST:
                return $this->Cal->notInFeasts($liturgicalEvent->date);
            case LitGrade::FEAST_LORD:
                return $this->Cal->notInFeastsLord($liturgicalEvent->date);
            case LitGrade::SOLEMNITY:
                return !$this->Cal->hasRankAtLeast($liturgicalEvent->date, LitGrade::SOLEMNITY);
        }
        return true;
    }

    /**
     * Handles a liturgical event that coincides with another liturgical event of equal or higher rank in the calendar.
     * Two coinciding memorials are reduced to optional memorials only once every row of the layer is applied
     * ({@see self::reduceCoincidingObligatoryMemorials()}). If the coinciding liturgical event is a Feast, a message is
     * added to the Messages array.
     * A Solemnity is handled by {@see self::transferProperSolemnityFromASunday()} and {@see self::reportImpededProperSolemnity()}.
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent the row of data from the JSON file containing the information about the liturgical event
     * @param ?string $calendarId The calendar the row belongs to, for the message about two Feasts: the national calendar when null.
     * @return void
     */
    private function handleLiturgicalEventCreationWithCoincidence(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent, ?string $calendarId = null): void
    {
        switch ($liturgicalEvent->grade) {
            case LitGrade::FEAST:
            case LitGrade::FEAST_LORD:
                //there seems to be a coincidence with a different Feast on the same day!
                //what should we do about this? perhaps move one of them?
                $coincidingLiturgicalEvents = $this->Cal->getCalEventsFromDate($liturgicalEvent->date);
                $coincidingFeasts           = array_filter($coincidingLiturgicalEvents, function ($el) use ($liturgicalEvent) {
                    return $el->grade === $liturgicalEvent->grade;
                });
                foreach ($coincidingFeasts as $key => $value) {
                    $this->message(MessageKind::COINCIDING, date: $liturgicalEvent->date, eventKeys: [$liturgicalEvent->event_key, $key], text: '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> '
                        . ( $calendarId ?? $this->CalendarParams->NationalCalendar ) . ': '
                        . sprintf(
                            /**translators: 1. LiturgicalEvent name, 2. LiturgicalEvent date, 3. Coinciding liturgical event name, 4. Requested calendar year */
                            _('The Feast \'%1$s\', usually celebrated on %2$s, coincides with another Feast \'%3$s\' in the year %4$d! Does something need to be done about this?'),
                            '<b>' . $liturgicalEvent->name . '</b>',
                            '<b>' . $this->localeDateFormatter->formatLocalizedDate($liturgicalEvent->date) . '</b>',
                            '<b>' . $value->name . '</b>',
                            $this->CalendarParams->Year
                        ));
                }
                break;
        }
    }

    /**
     * Reports a proper Solemnity of a wider region or a nation whose day already ranks as a Solemnity or higher, and
     * that cannot be transferred off a Sunday ({@see self::transferProperSolemnityFromASunday()}).
     *
     * On a Sunday of Advent, Lent or Easter, other than Palm Sunday and Easter Sunday, it is transferred to the Monday
     * after, or where the national calendar says so to the Saturday before (General Norms for the Liturgical Year and
     * the Calendar, n. 5), when that day is free of the celebrations of nn. 1–8 of the Table of Liturgical Days.
     * Otherwise nothing moves: by n. 60 an impeded Solemnity goes to the nearest free day, before or after, and since
     * the Bishops' Conference or the diocesan Bishop determines which, a message names both and the Solemnity is not
     * added. The same Solemnity meeting itself is not a conflict, and is handled by the `makePatron` action.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $solemnity The Solemnity, on the day it would have.
     */
    private function reportImpededProperSolemnity(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $solemnity): void
    {
        $impededOn     = $solemnity->date;
        $impedingEvent = $this->impedingSolemnity($impededOn);

        $dayBefore = $this->nearestDayFreeOfTableNn1To8($impededOn, false);
        $dayAfter  = $this->nearestDayFreeOfTableNn1To8($impededOn, true);
        $this->message(MessageKind::COINCIDING, date: $impededOn, eventKeys: [$solemnity->event_key, $impedingEvent->event_key], text: '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> '
            . $this->CalendarParams->NationalCalendar . ': '
            . sprintf(
                /**translators:
                 * 1. Name of the impeded Solemnity
                 * 2. Name of the Sunday or Solemnity that impedes it
                 * 3. Requested calendar year
                 * 4. The nearest free day before (localized date)
                 * 5. The nearest free day after (localized date)
                 */
                _('The Solemnity \'%1$s\' falls on \'%2$s\' in the year %3$d. By the General Norms for the Liturgical Year and the Calendar, n. 60, an impeded solemnity is transferred to the nearest day free of the celebrations listed in nn. 1–8 of the Table of Liturgical Days (%4$s or %5$s); the Bishops\' Conference or the diocesan Bishop determines which.'),
                '<i>' . $solemnity->name . '</i>',
                '<i>' . $impedingEvent->name . '</i>',
                $this->CalendarParams->Year,
                null === $dayBefore ? '—' : '<b>' . $this->localeDateFormatter->formatLocalizedDate($dayBefore) . '</b>',
                null === $dayAfter ? '—' : '<b>' . $this->localeDateFormatter->formatLocalizedDate($dayAfter) . '</b>'
            ));
    }

    /**
     * Transfers a proper Solemnity that falls on a Sunday of Advent, Lent or Easter, other than Palm Sunday and Easter
     * Sunday, to the Monday after, or where the national calendar says so to the Saturday before (General Norms for the
     * Liturgical Year and the Calendar, n. 5), when that day is free of the celebrations of nn. 1–8 of the Table of
     * Liturgical Days. A diocese follows the setting of its nation.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $solemnity The Solemnity, on the day it would have.
     * @return bool true if the Solemnity has been transferred, and its date changed.
     */
    private function transferProperSolemnityFromASunday(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $solemnity): bool
    {
        $newDate = $this->sundayTransferDateFor($solemnity->date);
        if (null === $newDate) {
            return false;
        }

        $this->addSundayTransferMessage($solemnity->event_key, $solemnity->name, $solemnity->date, $newDate);
        $solemnity->setDate($newDate);
        return true;
    }

    /**
     * The day a proper Solemnity falling on a Sunday of Advent, Lent or Easter is transferred to
     * ({@see self::transferProperSolemnityFromASunday()}), or null when it is not such a Sunday or that day is not free.
     *
     * @param DateTime $impededOn The Sunday.
     */
    private function sundayTransferDateFor(DateTime $impededOn): ?DateTime
    {
        // The Sunday bags hold neither Palm Sunday nor Easter Sunday
        if (false === $this->Cal->isSundayAdventLentEaster($impededOn)) {
            return null;
        }

        $transfer = $this->CalendarParams->ImpededSolemnityTransfer ?? ImpededSolemnityTransfer::MONDAY_AFTER;
        $newDate  = $transfer->dateFor($impededOn);
        return $this->isFreeOfTableNn1To8($newDate) ? $newDate : null;
    }

    /**
     * The note, about the day it is transferred to, that a proper Solemnity is moved off a Sunday of Advent, Lent or Easter.
     *
     * @param string $name The name of the Solemnity.
     * @param DateTime $impededOn The Sunday.
     * @param DateTime $newDate The day it is transferred to.
     */
    private function addSundayTransferMessage(string $eventKey, string $name, DateTime $impededOn, DateTime $newDate): void
    {
        $transfer      = $this->CalendarParams->ImpededSolemnityTransfer ?? ImpededSolemnityTransfer::MONDAY_AFTER;
        $impedingEvent = $this->impedingSolemnity($impededOn);
        $this->message(MessageKind::MOVED, date: $newDate, eventKeys: [$eventKey, $impedingEvent->event_key], text: sprintf(
            /**translators: 1: Solemnity name, 2: Coinciding Solemnity name, 3: Requested calendar year, 4: Explicatory string for the transferral, 5: actual date for the transferral, 6: Reference to the norm that governs the transferral */
            _('The Solemnity \'%1$s\' falls on %2$s in the year %3$d, the celebration has been transferred to %4$s (%5$s) as per the %6$s.'),
            $name,
            $impedingEvent->name,
            $this->CalendarParams->Year,
            $transfer === ImpededSolemnityTransfer::MONDAY_AFTER ? _('the following Monday') : _('the preceding Saturday'),
            $this->localeDateFormatter->formatLocalizedDate($newDate),
            _('General Norms for the Liturgical Year and the Calendar') . ', n. 5'
        ));
    }

    /**
     * The Sunday or Solemnity that impedes a proper Solemnity on a day that already ranks as a Solemnity or higher.
     *
     * @param DateTime $date The day.
     */
    private function impedingSolemnity(DateTime $date): LiturgicalEvent
    {
        $impedingEvent = $this->Cal->solemnityFromDate($date);
        if (null === $impedingEvent) {
            throw new ServiceUnavailableException('No Solemnity found for ' . $date->format('Y-m-d') . '; this was not expected, where did it go?');
        }
        return $impedingEvent;
    }

    /**
     * Whether a day is free of the celebrations listed in nn. 1–8 of the Table of Liturgical Days: it is not a Sunday,
     * and nothing on it ranks as a Feast or higher. Memorials and privileged weekdays (n. 9 and below) do not impede it.
     */
    private function isFreeOfTableNn1To8(DateTime $date): bool
    {
        return false === LiturgicalEventCollection::dateIsSunday($date) && false === $this->Cal->hasRankAtLeast($date, LitGrade::FEAST);
    }

    /**
     * The nearest day before or after a given day that is free of the celebrations listed in nn. 1–8 of the Table of
     * Liturgical Days (General Norms for the Liturgical Year and the Calendar, n. 60).
     *
     * The search stops at the boundary of the civil year being calculated: a day beyond it is not in the collection,
     * so whether it is free cannot be checked, and it is never offered.
     *
     * @param DateTime $date The impeded day.
     * @param bool $after true for the nearest free day after, false for the nearest free day before.
     * @return DateTime|null null if the boundary of the civil year comes first, or there is none within thirty days.
     */
    private function nearestDayFreeOfTableNn1To8(DateTime $date, bool $after): ?DateTime
    {
        $day      = clone $date;
        $interval = new \DateInterval('P1D');
        for ($i = 0; $i < 30; $i++) {
            $after ? $day->add($interval) : $day->sub($interval);
            if ((int) $day->format('Y') !== $this->CalendarParams->Year) {
                return null;
            }
            if ($this->isFreeOfTableNn1To8($day)) {
                return $day;
            }
        }
        return null;
    }

    /**
     * Before a wider region, national or diocesan celebration is added on a day where it meets nothing it yields to,
     * suppresses the Feasts it outranks there ({@see self::suppressFeastsImpededByHigherRankingCelebration()}), when
     * it ranks as a Feast of the Lord or higher. A celebration kept only where it applies never removes anything from
     * the calendar.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $celebration
     * @return void
     */
    private function suppressFeastsOutrankedByNewCelebration(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $celebration): void
    {
        if ($celebration->grade->value >= LitGrade::FEAST_LORD->value && false === $celebration->only_where_applicable) {
            $this->suppressFeastsImpededByHigherRankingCelebration($celebration);
        }
    }

    /**
     * Removes the Feasts that fall on the date of a Feast of the Lord or a Solemnity that is about to be created.
     *
     * These take precedence over the other Feasts, as they do when the engine itself places one
     * ({@see CalendarHandler::calculateFeastsMarySaints()}). A Feast kept only where it applies is left: it takes no
     * part in precedence.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $celebration
     * @return void
     */
    private function suppressFeastsImpededByHigherRankingCelebration(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $celebration): void
    {
        foreach ($this->Cal->getCalEventsFromDate($celebration->date) as $key => $impededEvent) {
            // A Feast kept only where it applies takes no part in precedence, and is never removed
            if ($impededEvent->grade !== LitGrade::FEAST || $impededEvent->only_where_applicable) {
                continue;
            }
            $this->message(MessageKind::SUPPRESSED, date: $celebration->date, eventKeys: [$key, $celebration->event_key], text: sprintf(
                /**translators: 1. Grade of the superseded event, 2. Name of the superseded event, 3. Grade of the superseding event, 4. Name of the superseding event, 5. Requested calendar year */
                _('The %1$s \'%2$s\' is superseded by the %3$s \'%4$s\' in the year %5$d.'),
                $impededEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $impededEvent->name . '</i>',
                $celebration->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $celebration->name . '</i>',
                $this->CalendarParams->Year
            ));
            $this->Cal->removeLiturgicalEvent($key);
        }
    }

    /**
     * Creates a new regional or national liturgical event and adds it to the calendar.
     *
     * @param LitCalItem $litEvent The row from the database containing the information about the liturgical event
     * @param bool $dateIsSet Whether the row keeps the date it was given when it was refused: it is applied again on that
     *                        day, without working it out again ({@see self::applyRowsTheirDaysNowAdmit()}).
     *
     * @return void
     */
    private function createNewRegionalOrNationalLiturgicalEvent(LitCalItem $litEvent, bool $dateIsSet = false): void
    {
        /** @var LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|LitCalItemMakePatron $liturgicalEvent */
        $liturgicalEvent = $litEvent->liturgical_event;
        // What the row says before it is postponed, such as a conditional move, is said again when it is applied again.
        // The rollback is by count ({@see self::postponeRefusedRow()}): no message may be withdrawn while the row is applied.
        $messageMark = count($this->Messages);

        // The celebration is proper to the layer whether or not it is added; the day it may already have is touched too
        $this->properKeys[$liturgicalEvent->event_key] = true;
        $this->touchDayOf($liturgicalEvent->event_key);

        if (false === $dateIsSet && false === $this->setDateOfNewCelebration($litEvent)) {
            return;
        }
        /** @var LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent */
        // What working out the date said, such as a conditional move, is kept when the row is applied again on that date
        $refusalMark = count($this->Messages);

        $this->touchDay($liturgicalEvent->date);

        $dateStr = $this->newCelebrationDateString($liturgicalEvent);

        if ($this->liturgicalEventCanBeCreated($liturgicalEvent)) {
            $doesNotCoincide = $this->liturgicalEventDoesNotCoincide($liturgicalEvent);
            if (false === $doesNotCoincide && $liturgicalEvent->grade === LitGrade::SOLEMNITY) {
                // A Solemnity that meets a Sunday or a Solemnity is either transferred to a free day, or not added
                if (false === $this->transferProperSolemnityFromASunday($liturgicalEvent)) {
                    $this->refuseNewCelebration($litEvent, $messageMark, $refusalMark, $dateStr, true);
                    return;
                }
                // The day it is transferred to is settled like any other day a row touches, and named in its messages
                $this->touchDay($liturgicalEvent->date);
                $dateStr         = $this->localeDateFormatter->formatLocalizedDate($liturgicalEvent->date);
                $doesNotCoincide = true;
            }

            if ($doesNotCoincide) {
                $this->suppressFeastsOutrankedByNewCelebration($liturgicalEvent);
                $newLitEvent = LiturgicalEvent::fromObject($liturgicalEvent);
                // The celebration may already be in the calendar, with another date or grade: St Stanislaus is a Memorial
                // on 11 April in the General Roman Calendar, and a Solemnity on 8 May in Poland
                $this->Cal->forgetRankOfLiturgicalEvent($liturgicalEvent->event_key);
                $this->Cal->addLiturgicalEvent($liturgicalEvent->event_key, $newLitEvent);
            } elseif ($liturgicalEvent->grade === LitGrade::MEMORIAL) {
                // Two coinciding memorials are both kept, and reduced to optional memorials once every row of the layer
                // is applied, if a later row has not separated them by then (#1304)
                $this->Cal->forgetRankOfLiturgicalEvent($liturgicalEvent->event_key);
                $this->Cal->addLiturgicalEvent($liturgicalEvent->event_key, LiturgicalEvent::fromObject($liturgicalEvent));
                $this->memorialCoincidenceKeys[$liturgicalEvent->event_key] = true;
            } else {
                if ($this->postponeRefusedRow($litEvent, $messageMark)) {
                    return;
                }
                // A Feast that meets another one is not added, and the message about the coincidence does not say which
                // of the two was left out
                $this->handleLiturgicalEventCreationWithCoincidence($liturgicalEvent);
                $this->reportNewCelebrationNotAdded($liturgicalEvent, $dateStr);
                return;
            }

            $infoSource = $this->newCelebrationInfoSource($litEvent);

            // The memorials of its day are settled once all the rows are applied (#1168), see settleTouchedDays()
            $this->properOrigins[$liturgicalEvent->event_key] = [
                'dateStr'    => $dateStr,
                'sinceYear'  => $litEvent->metadata->since_year,
                'infoSource' => $infoSource
            ];

            // Dropped again if the day, once settled, leaves the celebration out (#1155)
            $this->message(MessageKind::ADDED, date: $liturgicalEvent->date, eventKeys: [$liturgicalEvent->event_key], appliesWhile: $liturgicalEvent->event_key, text: sprintf(
                /**translators:
                 * 1. Grade or rank of the liturgical event
                 * 2. Name of the liturgical event
                 * 3. Date of the liturgical event (localized date for fixed events, or mobile date expression for some mobile events)
                 * 4. Year from which the liturgical event has been added
                 * 5. Source of the information
                 * 6. Requested calendar year
                 */
                _('The %1$s \'%2$s\' has been added on %3$s since the year %4$d (%5$s), applicable to the year %6$d.'),
                $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                $liturgicalEvent->name,
                $dateStr,
                $litEvent->metadata->since_year,
                $infoSource,
                $this->CalendarParams->Year
            ));

            // Once the liturgical event has been created, a memorial that falls on a privileged weekday is reduced to a commemoration
            $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($liturgicalEvent->event_key);
        } else {
            $this->refuseNewCelebration($litEvent, $messageMark, $refusalMark, $dateStr);
        }
    }

    /**
     * Sets the date of the celebration a wider region or national `createNew` row creates: from its `strtotime` for a
     * mobile celebration, or from its month and day, and its conditional rules, for a fixed one.
     *
     * @param LitCalItem $litEvent the row
     * @return bool false if the date cannot be set: a message says why
     */
    private function setDateOfNewCelebration(LitCalItem $litEvent): bool
    {
        /** @var LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent */
        $liturgicalEvent = $litEvent->liturgical_event;
        if (
            property_exists($liturgicalEvent, 'strtotime')
            && $liturgicalEvent->strtotime !== ''
        ) {
            /** @var LitCalItemCreateNewMobile $liturgicalEvent */
            $mobileEventDate = $this->interpretStrtotime($liturgicalEvent);
            if (false === $mobileEventDate) {
                // interpretStrtotime() has already added a message that explains why.
                return false;
            }
            $liturgicalEvent->setDate($mobileEventDate);
        } elseif (
            property_exists($liturgicalEvent, 'month')
            && property_exists($liturgicalEvent, 'day')
        ) {
            /** @var LitCalItemCreateNewMetadata */
            $liturgicalEventMetadata = $litEvent->metadata;

            /** @var LitCalItemCreateNewFixed $liturgicalEvent */
            return $this->setFixedDateOfNewCelebration($liturgicalEvent, $liturgicalEventMetadata);
        } else {
            ob_start();
            var_dump($litEvent);
            $a = ob_get_contents();
            ob_end_clean();
            $this->message(MessageKind::DATA_ISSUE, eventKeys: [$liturgicalEvent->event_key], text: _('We should be creating a new liturgical event, however we do not seem to have the correct date information in order to proceed') . ' :: ' . $a);
            return false;
        }

        return true;
    }

    /**
     * Refuses a `createNew` row, unless a later row of the layer may unblock it ({@see self::postponeRefusedRow()}): it is
     * reported, and the day the celebration may already have is left out ({@see self::reportNewCelebrationNotAdded()}).
     *
     * @param LitCalItem $litEvent the row
     * @param int $messageMark the number of messages before the row was applied
     * @param int $refusalMark the number of messages once the date of the row was worked out
     * @param string $dateStr the date, as it is shown in the messages about the celebration
     * @param bool $impededSolemnity whether the row is a Solemnity that cannot be transferred (GNLY n. 60)
     * @return void
     */
    private function refuseNewCelebration(LitCalItem $litEvent, int $messageMark, int $refusalMark, string $dateStr, bool $impededSolemnity = false): void
    {
        if ($this->postponeRefusedRow($litEvent, $messageMark)) {
            return;
        }
        /** @var LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent */
        $liturgicalEvent = $litEvent->liturgical_event;
        if ($impededSolemnity) {
            $this->reportImpededProperSolemnity($liturgicalEvent);
        }
        $earlier = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
        $this->reportNewCelebrationNotAdded($liturgicalEvent, $dateStr);
        // Applied again on the day it was refused, which its admission is checked for: its date is not worked out again
        if ($liturgicalEvent->grade === LitGrade::MEMORIAL_OPT) {
            $this->recordMemorialRefusal(
                $liturgicalEvent->event_key,
                $liturgicalEvent->date,
                $refusalMark,
                fn (): bool => $this->liturgicalEventCanBeCreated($liturgicalEvent),
                fn () => $this->createNewRegionalOrNationalLiturgicalEvent($litEvent, true),
                null === $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key) ? $earlier : null
            );
        }
    }

    /**
     * Reports that a celebration was not added, and leaves out the day it may already have.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent
     * @param string $dateStr the date, as it is shown in the messages about the celebration
     * @return void
     */
    private function reportNewCelebrationNotAdded(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent, string $dateStr): void
    {
        $this->reportLiturgicalEventNotAdded($liturgicalEvent, $dateStr);
        // St Paul VI is on 29 May in the General Roman Calendar, and on 27 May in Poland
        $this->leaveOutTheEarlierDay($liturgicalEvent, $dateStr);
    }

    /**
     * Sets the date of a celebration a wider region or national `createNew` row gives on a fixed day, after the
     * conditional rules of its metadata; a day the month of the requested year does not have is reported instead.
     *
     * @param LitCalItemCreateNewFixed $liturgicalEvent The row's celebration.
     * @param LitCalItemCreateNewMetadata $liturgicalEventMetadata The row's metadata.
     * @return bool False when the month has no such day, and the celebration cannot be created.
     */
    private function setFixedDateOfNewCelebration(LitCalItemCreateNewFixed $liturgicalEvent, LitCalItemCreateNewMetadata $liturgicalEventMetadata): bool
    {
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $liturgicalEvent->month, $this->CalendarParams->Year);
        if ($liturgicalEvent->day > $daysInMonth) {
            $this->message(MessageKind::DATA_ISSUE, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                _('Cannot create liturgical event with key "%1$s": the day (%2$d) of the liturgical event is greater than the number of days (%3$d) in the month (%4$d) of the liturgical event year (%5$d).'),
                $liturgicalEvent->event_key,
                $liturgicalEvent->day,
                $daysInMonth,
                $liturgicalEvent->month,
                $this->CalendarParams->Year
            ));
            return false;
        }

        $liturgicalEvent->setDate(DateTime::fromFormat("{$liturgicalEvent->day}-{$liturgicalEvent->month}-{$this->CalendarParams->Year}"));

        // Apply any conditional rules to the date
        if (!empty($liturgicalEventMetadata->rules)) {
            $newDate = $this->applyConditionalRules($liturgicalEvent->date, $liturgicalEventMetadata->rules, $liturgicalEvent->event_key);
            if ($newDate != $liturgicalEvent->date) {
                // If the date has changed, we need to update the date in the liturgical event
                $liturgicalEvent->setDate($newDate);
            }
        }

        return true;
    }

    /**
     * The date of a new celebration as its messages name it: the mobile date expression of a mobile celebration that
     * has one, otherwise the localized date.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent The row's celebration, with its date set.
     * @return string
     */
    private function newCelebrationDateString(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent): string
    {
        $hasStrToTime = property_exists($liturgicalEvent, 'strtotime')
            && is_string($liturgicalEvent->strtotime)
            && $liturgicalEvent->strtotime !== '';

        $formattedDateStr = $this->localeDateFormatter->formatLocalizedDate($liturgicalEvent->date);
        $dateStr          = ( $liturgicalEvent instanceof LitCalItemCreateNewMobile ) && $hasStrToTime
            ? '<i>' . $liturgicalEvent->strtotime . '</i>'
            : $formattedDateStr;

        return $dateStr;
    }

    /**
     * The source a message names for a celebration a wider region or national row creates: the document or decree of a
     * `createNew` row, the decree of a `makePatron` row, the Missal of a `moveEvent` row, or none known.
     *
     * @param LitCalItem $litEvent The row.
     * @return string
     */
    private function newCelebrationInfoSource(LitCalItem $litEvent): string
    {
        $infoSource = 'unknown #createNewRegionalOrNationalLiturgicalEvent';
        if ($litEvent->metadata instanceof LitCalItemCreateNewMetadata) {
            $source = $litEvent->metadata->source($this->CalendarParams->Locale);
            if ($source !== null) {
                $infoSource = $source . ' #createNewRegionalOrNationalLiturgicalEvent';
            }
        } elseif ($litEvent->metadata instanceof LitCalItemMakePatronMetadata) {
            $infoSource = $litEvent->metadata->getUrl($this->CalendarParams->Locale) . ' #createNewRegionalOrNationalLiturgicalEvent';
        } elseif ($litEvent->metadata instanceof LitCalItemMoveEventMetadata) {
            $infoSource = $litEvent->metadata->citation() . ' #createNewRegionalOrNationalLiturgicalEvent';
        }

        return $infoSource;
    }

    /**
     * Adds a message that says that a regional or national liturgical event was left out of the calendar.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent
     * @param string $dateStr the date, as it is shown in the messages about this event
     * @return void
     */
    private function reportLiturgicalEventNotAdded(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent, string $dateStr): void
    {
        $this->message(MessageKind::NOT_APPLIED, date: $liturgicalEvent->date, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
            /**translators:
             * 1. Grade or rank of the liturgical event
             * 2. Name of the liturgical event
             * 3. Date of the liturgical event (localized date for fixed events, or mobile date expression for some mobile events)
             * 4. Requested calendar year
             */
            _('The %1$s \'%2$s\' was not added to the calendar on %3$s because it conflicts with an existing liturgical event in the year %4$d.'),
            $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
            $liturgicalEvent->name,
            $dateStr,
            $this->CalendarParams->Year
        ));
    }

    /**
     * Postpones a refused `createNew` row when a later row of the same layer lowers, moves or makes patron a celebration
     * on the day the row asks for: the row is applied again right after the last of those rows ({@see self::$layerRows}).
     * The messages the row added since it began to be applied are taken back, since it says them again then.
     *
     * @param LitCalItem $litEvent the row
     * @param int $messageMark the number of messages before the row was applied
     * @return bool true if the row is postponed; false if it is refused now
     */
    private function postponeRefusedRow(LitCalItem $litEvent, int $messageMark): bool
    {
        if (null === $this->layerRows) {
            return false;
        }
        /** @var LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent */
        $liturgicalEvent = $litEvent->liturgical_event;
        $blockingKeys    = $this->blockingKeys($liturgicalEvent);
        // A Higher Solemnity is never added by a national row, whatever the later rows do
        if ($blockingKeys === [] || $liturgicalEvent->grade === LitGrade::HIGHER_SOLEMNITY) {
            return false;
        }

        $unblockingIndex = null;
        $rowCount        = count($this->layerRows);
        $clearedKeys     = [];
        // A row on a celebration already lowered or moved away does not delay the row again, unless it raises it back
        for ($index = $this->layerRowIndex + 1; $index < $rowCount && $blockingKeys !== []; $index++) {
            $laterRow = $this->layerRows[$index];
            $laterKey = $laterRow->liturgical_event->event_key;
            // A later row on the same celebration decides about it: the row is not applied again after it
            if ($laterKey === $liturgicalEvent->event_key) {
                return false;
            }
            if ($this->unblocksRefusedRow($laterRow, $blockingKeys, $liturgicalEvent)) {
                $unblockingIndex = $index;
                $blockingKeys    = array_values(array_diff($blockingKeys, [$laterKey]));
                // A celebration moved to another day is no longer on the refused day, whatever its grade becomes
                if (false === $laterRow->liturgical_event instanceof LitCalItemMoveEvent) {
                    $clearedKeys[] = $laterKey;
                }
            } elseif (in_array($laterKey, $clearedKeys, true) && $this->reblocksRefusedRow($laterRow, $liturgicalEvent)) {
                $blockingKeys[] = $laterKey;
                $clearedKeys    = array_values(array_diff($clearedKeys, [$laterKey]));
            }
        }
        // A row still refused once applied again would only undo what the rows written in between did
        if (null === $unblockingIndex || $blockingKeys !== []) {
            return false;
        }

        $this->postponedRows[$unblockingIndex][] = $litEvent;
        $earlier                                 = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
        if (false === array_key_exists(spl_object_id($liturgicalEvent), $this->postponedEarlierEvents)) {
            $this->postponedEarlierEvents[spl_object_id($liturgicalEvent)] = null === $earlier ? null : ['event' => $earlier, 'date' => clone $earlier->date];
        }
        // By count: the messages added since the mark are the row's own, as none is withdrawn in between
        $this->Messages = array_slice($this->Messages, 0, $messageMark);
        return true;
    }

    /**
     * The celebrations that keep a new one off its day, by {@see self::gradeImpedes()}, of those that take part in
     * precedence. A Memorial kept beside a Solemnity until its day is settled does not, nor does a celebration kept only
     * where it applies.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent the new celebration
     * @return list<string> the keys of the celebrations
     */
    private function blockingKeys(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent): array
    {
        $blockingKeys = [];
        foreach ($this->Cal->getCalEventsFromDate($liturgicalEvent->date) as $key => $event) {
            if ($key !== $liturgicalEvent->event_key && false === $event->takesNoPartInPrecedence() && $this->gradeImpedes($liturgicalEvent, $event->grade)) {
                $blockingKeys[] = $key;
            }
        }
        return $blockingKeys;
    }

    /**
     * Whether a later row of the layer takes a blocking celebration out of the way: a grade row or a patron row that puts
     * it at a grade that no longer impedes the refused row, or a move to another day.
     *
     * @param LitCalItem $laterRow the later row
     * @param list<string> $blockingKeys the keys from {@see self::blockingKeys()}
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent the celebration of the refused row
     */
    private function unblocksRefusedRow(LitCalItem $laterRow, array $blockingKeys, LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent): bool
    {
        $later = $laterRow->liturgical_event;
        if (false === in_array($later->event_key, $blockingKeys, true)) {
            return false;
        }
        if ($later instanceof LitCalItemSetPropertyGrade || $later instanceof LitCalItemMakePatron) {
            return false === $this->gradeImpedes($liturgicalEvent, $later->grade);
        }
        if ($later instanceof LitCalItemMoveEvent) {
            return $later->day !== (int) $liturgicalEvent->date->format('j') || $later->month !== (int) $liturgicalEvent->date->format('n');
        }
        return false;
    }

    /**
     * Whether a later row raises a celebration already out of the way of a refused row back to a grade that impedes it.
     *
     * @param LitCalItem $laterRow the later row
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent the celebration of the refused row
     */
    private function reblocksRefusedRow(LitCalItem $laterRow, LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent): bool
    {
        $later = $laterRow->liturgical_event;
        return ( $later instanceof LitCalItemSetPropertyGrade || $later instanceof LitCalItemMakePatron )
            && $this->gradeImpedes($liturgicalEvent, $later->grade);
    }

    /**
     * Whether a celebration of the given grade keeps a new one off its day, by {@see self::liturgicalEventCanBeCreated()}
     * and {@see self::liturgicalEventDoesNotCoincide()}: an Optional Memorial meets a Memorial or higher (a Feast or
     * higher on a privileged weekday), a Memorial a Feast or higher, a Feast another Feast or a Solemnity, a Feast of the
     * Lord another Feast of the Lord or a Solemnity, and a Solemnity another Solemnity.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent the new celebration
     * @param LitGrade $grade the grade of the celebration it meets
     */
    private function gradeImpedes(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent, LitGrade $grade): bool
    {
        if ($grade->value >= LitGrade::SOLEMNITY->value) {
            return true;
        }
        return match ($liturgicalEvent->grade) {
            LitGrade::MEMORIAL_OPT => $grade->value >= ( $this->isPrivilegedWeekdayDate($liturgicalEvent->date) ? LitGrade::FEAST : LitGrade::MEMORIAL )->value,
            LitGrade::MEMORIAL => $grade->value >= LitGrade::FEAST->value,
            LitGrade::FEAST, LitGrade::FEAST_LORD => $grade === $liturgicalEvent->grade,
            default => false
        };
    }

    /**
     * When a row's celebration cannot be added, the celebration of the same saint that the calendar already has on another
     * day is left out too (#1199). The row moved the saint to its own day: St Stanislaus is a Memorial on 11 April in the
     * General Roman Calendar and a Solemnity on 8 May in Poland, so a year in which Poland cannot keep 8 May does not
     * bring back 11 April. The day is named in a message, dated on that day. A Feast on 26, 27 or 28 December stays,
     * as those days have no weekday of the Octave of Christmas to take its place, and so does a celebration on a Sunday
     * of Christmas time.
     *
     * @param LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent the celebration that was not added
     * @param string $dateStr the day of the row, as it is shown in the messages about it
     */
    private function leaveOutTheEarlierDay(LitCalItemCreateNewFixed|LitCalItemCreateNewMobile $liturgicalEvent, string $dateStr): void
    {
        $earlier = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
        // DateTime objects cannot use strict comparison
        if (null === $earlier || $earlier->date == $liturgicalEvent->date) {
            return;
        }
        // A day of the Octave of Christmas with no weekday of its own, or a Sunday of Christmas time, which no builder
        // gives back, would be left with no celebration at all
        if (self::hasNoWeekdayOfTheOctaveOfChristmas($earlier->date) || $this->isSundayOfChristmasTime($earlier->date)) {
            return;
        }
        // A postponed row still refused leaves out only the day the celebration had when the row was refused: a row written
        // in between may have created it on another day since (#1202)
        $id       = spl_object_id($liturgicalEvent);
        $recorded = $this->postponedEarlierEvents[$id] ?? null;
        // DateTime objects cannot use strict comparison
        if (array_key_exists($id, $this->postponedEarlierEvents) && ( null === $recorded || $recorded['event'] !== $earlier || $recorded['date'] != $earlier->date )) {
            return;
        }
        $this->message(MessageKind::SUPPRESSED, date: $earlier->date, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
            /**translators:
             * 1. Grade or rank of the liturgical event where it was
             * 2. Name of the liturgical event
             * 3. The day it was on
             * 4. Requested calendar year
             * 5. The day this calendar celebrates it on, where it could not be added that year
             */
            _('The %1$s \'%2$s\' is not kept on %3$s in the year %4$d either, because this calendar celebrates it on %5$s.'),
            $earlier->grade->i18n($this->CalendarParams->Locale, false),
            $earlier->name,
            $this->localeDateFormatter->formatLocalizedDate($earlier->date),
            $this->CalendarParams->Year,
            $dateStr
        ));
        $this->Cal->removeLiturgicalEvent($liturgicalEvent->event_key);
    }

    /**
     * Handles an array of rows from the national calendar JSON file that
     * describe changes to the calendar that should be applied.
     *
     * These changes may be:
     * - create a new regional or national liturgical event
     * - change the grade of a liturgical event
     * - change the name of a liturgical event
     * - move a liturgical event to a different date
     *
     * Each row in the array is processed in the order in which it appears in
     * the JSON file. If the row describes a change that is outside the
     * applicable year, the row is skipped.
     *
     * @param LitCalItemCollection $litItemCollection The array of rows from the national calendar JSON file
     */
    private function handleNationalCalendarEvents(LitCalItemCollection $litItemCollection): void
    {
        $rows = [];
        foreach ($litItemCollection as $litEventItem) {
            // Until year is exclusive with this logic
            if (
                $this->CalendarParams->Year >= $litEventItem->metadata->since_year
                && ( $litEventItem->metadata->until_year === null || $this->CalendarParams->Year < $litEventItem->metadata->until_year )
            ) {
                $rows[] = $litEventItem;
            }
        }

        // A refused row that a later row unblocks is applied again right after it, and may be postponed again (#1202)
        $this->layerRows              = $rows;
        $this->postponedRows          = [];
        $this->postponedEarlierEvents = [];
        foreach ($rows as $index => $litEventItem) {
            $this->layerRowIndex = $index;
            $key                 = $litEventItem->liturgical_event->event_key;
            $changesProperty     = $litEventItem->liturgical_event instanceof LitCalItemSetPropertyGrade
                || $litEventItem->liturgical_event instanceof LitCalItemSetPropertyName
                || $litEventItem->liturgical_event instanceof LitCalItemMakePatron;
            if (false === $changesProperty || false === $this->holdRowForRefusal([$key], fn () => $this->applyNationalRow($litEventItem))) {
                $this->dropMemorialRefusals($key);
                $this->applyNationalRow($litEventItem);
            }
            while (( $this->postponedRows[$index] ?? [] ) !== []) {
                $this->createNewRegionalOrNationalLiturgicalEvent(array_shift($this->postponedRows[$index]));
            }
        }
        $this->layerRows              = null;
        $this->postponedRows          = [];
        $this->postponedEarlierEvents = [];
    }

    /**
     * Applies one row of a wider region or of the nation.
     *
     * @param LitCalItem $litEventItem the row
     * @return void
     */
    private function applyNationalRow(LitCalItem $litEventItem): void
    {
        /** @var LitCalItemCreateNewMetadata|LitCalItemMakePatronMetadata|LitCalItemSetPropertyGradeMetadata|LitCalItemSetPropertyNameMetadata|LitCalItemMoveEventMetadata $litEventItemMetadata */
        $litEventItemMetadata = $litEventItem->metadata;
        switch ($litEventItemMetadata->action) {
            case CalEventAction::MakePatron:
                $this->applyNationalMakePatron($litEventItem);
                break;
            case CalEventAction::CreateNew:
                $this->createNewRegionalOrNationalLiturgicalEvent($litEventItem);
                break;
            case CalEventAction::SetProperty:
                $this->applyNationalSetProperty($litEventItem);
                break;
            case CalEventAction::MoveEvent:
                $this->applyNationalMoveEvent($litEventItem);
                break;
        }
    }


    /**
     * Applies a wider region or national `makePatron` row: the celebration takes the patron's grade and name where it
     * is in the calendar, and otherwise is handled as a missing patron ({@see self::handleMissingPatronEvent()}); a
     * celebration whose grade the row changes is proper to its day.
     *
     * @param LitCalItem $litEventItem The row.
     * @return void
     */
    private function applyNationalMakePatron(LitCalItem $litEventItem): void
    {
        /** @var LitCalItemMakePatron $liturgicalEvent  */
        $liturgicalEvent  = $litEventItem->liturgical_event;
        $existingLitEvent = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
        if ($existingLitEvent !== null) {
            $this->touchDay($existingLitEvent->date);
            $grade = $this->patronGrade($liturgicalEvent->event_key, $liturgicalEvent->grade, $existingLitEvent, $liturgicalEvent->name, (string) $this->CalendarParams->NationalCalendar);
            if ($existingLitEvent->grade !== $grade) {
                $this->Cal->setProperty($liturgicalEvent->event_key, 'grade', $grade);
                $this->properKeys[$liturgicalEvent->event_key] = true;
            }
            $this->Cal->setProperty($liturgicalEvent->event_key, 'name', $liturgicalEvent->name);
            $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($liturgicalEvent->event_key);
        } else {
            $suppressedGrade = $this->Cal->getSuppressedEventByKey($liturgicalEvent->event_key)?->grade;
            /** @var LitCalItemMakePatron $liturgicalEvent */
            $this->handleMissingPatronEvent($liturgicalEvent, (string) $this->CalendarParams->NationalCalendar);
            $reinstatedLitEvent = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
            if (null !== $reinstatedLitEvent) {
                $this->touchDay($reinstatedLitEvent->date);
                if ($suppressedGrade !== $reinstatedLitEvent->grade) {
                    $this->properKeys[$liturgicalEvent->event_key] = true;
                }
            }
        }
    }

    /**
     * Applies a wider region or national `setProperty` row, which changes the name or the grade of a celebration of
     * the calendar, and reports the change, or that the celebration was not found.
     *
     * @param LitCalItem $litEventItem The row.
     * @return void
     */
    private function applyNationalSetProperty(LitCalItem $litEventItem): void
    {
        /** @var LitCalItemSetPropertyGradeMetadata|LitCalItemSetPropertyNameMetadata $litEventItemMetadata */
        $litEventItemMetadata = $litEventItem->metadata;
        switch ($litEventItemMetadata->property) {
            case 'name':
                /** @var LitCalItemSetPropertyName $liturgicalEvent */
                $liturgicalEvent         = $litEventItem->liturgical_event;
                $existingLiturgicalEvent = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
                if (null !== $existingLiturgicalEvent) {
                    $this->touchDay($existingLiturgicalEvent->date);
                    $this->message(MessageKind::RENAMED, date: $existingLiturgicalEvent->date, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                        /**translators:
                         * 1. Liturgical grade
                         * 2. Original name of the liturgical event
                         * 3. New name of the liturgical event
                         * 4. ID of the national calendar
                         * 5. Year from which the name has been changed
                         * 6. Requested calendar year
                         */
                        _('The name of the %1$s \'%2$s\' has been changed to \'%3$s\' in the national calendar \'%4$s\' since the year %5$d, applicable to the year %6$d.'),
                        $existingLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                        $existingLiturgicalEvent->name,
                        $liturgicalEvent->name,
                        $this->CalendarParams->NationalCalendar,
                        $litEventItemMetadata->since_year,
                        $this->CalendarParams->Year
                    ));
                    $this->Cal->setProperty($liturgicalEvent->event_key, 'name', $liturgicalEvent->name);
                } else {
                    $this->message(MessageKind::NOT_APPLIED, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                        /**translators:
                         * 1. Event key of the liturgical event
                         * 2. New name of the liturgical event
                         * 3. ID of the national calendar
                         * 4. Year from which the name has been changed
                         * 5. Requested calendar year
                         */
                        _('The name of the celebration \'%1$s\' has been changed to \'%2$s\' in the national calendar \'%3$s\' since the year %4$d, but could not be applied to the year %5$d because the celebration was not found.'),
                        $liturgicalEvent->event_key,
                        $liturgicalEvent->name,
                        $this->CalendarParams->NationalCalendar,
                        $litEventItemMetadata->since_year,
                        $this->CalendarParams->Year
                    ));
                }
                break;
            case 'grade':
                /** @var LitCalItemSetPropertyGrade $liturgicalEvent */
                $liturgicalEvent = $litEventItem->liturgical_event;
                /** @var LitCalItemSetPropertyGradeMetadata $metadata */
                $metadata                = $litEventItem->metadata;
                $existingLiturgicalEvent = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
                // The URL is escaped again at the point of interpolation as defence in depth:
                // `double_encode: false` keeps the value idempotent with the escaping already applied when the model was hydrated.
                $escapedUrl = $metadata->url !== null ? htmlspecialchars($metadata->url, ENT_QUOTES, 'UTF-8', false) : null;
                $url        = $escapedUrl !== null ? '<a href="' . $escapedUrl . '" target="_blank">' . $escapedUrl . '</a>' : 'source unknown #handleNationalCalendarEvents';
                if (null !== $existingLiturgicalEvent) {
                    $this->message(MessageKind::GRADE_CHANGED, date: $existingLiturgicalEvent->date, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                        /**translators:
                         * 1. Original liturgical grade
                         * 2. Name of the liturgical event
                         * 3. New liturgical grade
                         * 4. ID of the national calendar
                         * 5. Year from which the grade has been changed
                         * 6. Source of the information
                         * 7. Requested calendar year
                         */
                        _('The grade of the %1$s \'%2$s\' has been changed to \'%3$s\' in the national calendar \'%4$s\' since the year %5$d (%6$s), applicable to the year %7$d.'),
                        $existingLiturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                        $existingLiturgicalEvent->name,
                        $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                        $this->CalendarParams->NationalCalendar,
                        $litEventItem->metadata->since_year,
                        $url,
                        $this->CalendarParams->Year
                    ));
                    $this->Cal->setProperty($liturgicalEvent->event_key, 'grade', $liturgicalEvent->grade);
                    $this->properKeys[$liturgicalEvent->event_key] = true;
                    $this->touchDay($existingLiturgicalEvent->date);
                    $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($liturgicalEvent->event_key);
                    $this->memorialCoincidenceKeys[$liturgicalEvent->event_key] = true;
                } else {
                    $this->message(MessageKind::NOT_APPLIED, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                        /**translators:
                         * 1. Event key of the liturgical event
                         * 2. New name of the liturgical event
                         * 3. ID of the national calendar
                         * 4. Year from which the name has been changed
                         * 5. Requested calendar year
                         */
                        _('The grade of the celebration \'%1$s\' has been changed to \'%2$s\' in the national calendar \'%3$s\' since the year %4$d (%5$s), but could not be applied to the year %6$d because the celebration was not found.'),
                        $liturgicalEvent->event_key,
                        $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                        $this->CalendarParams->NationalCalendar,
                        $litEventItem->metadata->since_year,
                        $url,
                        $this->CalendarParams->Year
                    ));
                }
                break;
        }
    }

    /**
     * Whether a row moves an obligatory memorial to a non-Sunday whose highest rank is a memorial: it is then kept there,
     * and reduced with the memorials of that day once the layer's rows are applied, as a memorial created there would be,
     * whatever the order of the rows (#1304).
     *
     * @param string $key The key of the celebration the row moves.
     * @param ?LiturgicalEvent $existing The celebration, if it is in the calendar.
     * @param DateTime $date The day the row moves it to.
     */
    private function movesBesideMemorials(string $key, ?LiturgicalEvent $existing, DateTime $date): bool
    {
        $moved = $existing ?? $this->Cal->getSuppressedEventByKey($key);
        return null !== $moved
            && LitGrade::MEMORIAL === $moved->grade
            && false === $moved->only_where_applicable
            && LitGrade::MEMORIAL === $this->Cal->highestRankOn($date);
    }

    /**
     * Moves a celebration that a national row moves but that is not in the calendar: one suppressed on its day is moved
     * to the new day, with a message; one the Missal does not give is reported as not applied.
     *
     * @param LitCalItem $litEventItem The row.
     * @param DateTime $litEventNewDate The day the row moves it to.
     * @param bool $besideMemorial Whether it is kept beside the memorials of that day ({@see self::movesBesideMemorials()}).
     */
    private function moveNationalEventAbsentFromItsDay(LitCalItem $litEventItem, DateTime $litEventNewDate, bool $besideMemorial): void
    {
        /** @var LitCalItemMoveEventMetadata $litEventItemMetadata */
        $litEventItemMetadata = $litEventItem->metadata;
        /** @var LitCalItemMoveEvent $liturgicalEvent */
        $liturgicalEvent = $litEventItem->liturgical_event;
        if ($this->Cal->isSuppressed($liturgicalEvent->event_key)) {
            $existingLitEvent = $this->Cal->getSuppressedEventByKey($liturgicalEvent->event_key);
            if (null === $existingLitEvent) {
                throw new ServiceUnavailableException('eh daje. Hemo provato a recuperare l\'evento dal calendario, e non c\'era. Hemo provato a recuperarlo dagli eventi soppressi, e non c\'era. Ma \'ndo è andato a fini\'?');
            }
            $decree = $litEventItemMetadata->missal === null ? $litEventItemMetadata->decree : null;
            $this->message(MessageKind::MOVED, date: $litEventNewDate, eventKeys: $litEventItemMetadata->eventKeys($liturgicalEvent->event_key), text: sprintf(
                null === $decree
                    /**translators:
                     * 1. Liturgical grade
                     * 2. Name of the liturgical event
                     * 3. Original date of the liturgical event
                     * 4. New date of the liturgical event
                     * 5. Year from which the date has been changed
                     * 6. ID of the national calendar
                     * 7. Requested calendar year
                     */
                    ? _('The %1$s \'%2$s\' has been moved from %3$s to %4$s since the year %5$d in the national calendar \'%6$s\', applicable to the year %7$d.')
                    /**translators:
                     * 1. Liturgical grade
                     * 2. Name of the liturgical event
                     * 3. Original date of the liturgical event
                     * 4. New date of the liturgical event
                     * 5. Year from which the date has been changed
                     * 6. ID of the national calendar
                     * 7. Requested calendar year
                     * 8. Decree that authorizes the move, already worded, e.g. "a decree of the Bishops' Conference (Prot. N. 1/16)"
                     */
                    : _('The %1$s \'%2$s\' has been moved from %3$s to %4$s since the year %5$d in the national calendar \'%6$s\' as per %8$s, applicable to the year %7$d.'),
                $existingLitEvent->grade->i18n($this->CalendarParams->Locale, false),
                $existingLitEvent->name,
                $this->localeDateFormatter->formatLocalizedDate($existingLitEvent->date),
                $this->localeDateFormatter->formatLocalizedDate($litEventNewDate),
                $litEventItemMetadata->since_year,
                $this->CalendarParams->NationalCalendar,
                $this->CalendarParams->Year,
                $decree?->citation() ?? ''
            ));
            $this->moveLiturgicalEventDate($liturgicalEvent->event_key, $litEventNewDate, $litEventItemMetadata, $besideMemorial);
        } else {
            $this->message(MessageKind::NOT_APPLIED, date: $litEventNewDate, eventKeys: $litEventItemMetadata->eventKeys($liturgicalEvent->event_key), text: sprintf(
                /**translators:
                 * 1. Name of the liturgical event
                 * 2. New date of the liturgical event
                 * 3. Year from which the date has been changed
                 * 4. ID of the national calendar
                 * 5. Requested calendar year
                 */
                _('The liturgical event \'%1$s\' has been moved to %2$s since the year %3$d in the national calendar \'%4$s\', but cannot be applied in the year %5$d simply because we could not find the data for it from the Roman Missal events.'),
                $liturgicalEvent->event_key,
                $this->localeDateFormatter->formatLocalizedDate($litEventNewDate),
                $litEventItemMetadata->since_year,
                $this->CalendarParams->NationalCalendar,
                $this->CalendarParams->Year
            ));
        }
    }

    /**
     * Applies a wider region or national `moveEvent` row: the celebration moves to its new day when that day is not a
     * Sunday and has no Memorial or higher (a suppressed celebration is brought back on it), and is otherwise removed;
     * a celebration that ends on its new day is proper to it.
     *
     * @param LitCalItem $litEventItem The row.
     * @return void
     */
    private function applyNationalMoveEvent(LitCalItem $litEventItem): void
    {
        /** @var LitCalItemMoveEventMetadata $litEventItemMetadata */
        $litEventItemMetadata = $litEventItem->metadata;
        /** @var LitCalItemMoveEvent $liturgicalEvent */
        $liturgicalEvent  = $litEventItem->liturgical_event;
        $existingLitEvent = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
        $litEventNewDate  = DateTime::fromFormat($liturgicalEvent->day . '-' . $liturgicalEvent->month . '-' . $this->CalendarParams->Year);
        $messageMark      = count($this->Messages);
        $this->touchDayOf($liturgicalEvent->event_key);
        $this->touchDay($litEventNewDate);
        $besideMemorial = $this->movesBesideMemorials($liturgicalEvent->event_key, $existingLitEvent, $litEventNewDate);
        if (null !== $existingLitEvent && $existingLitEvent->date == $litEventNewDate) {
            // Already on that day: the celebration is not an obstacle to itself
        } elseif (self::dateIsNotSunday($litEventNewDate) && ( $besideMemorial || !$this->Cal->hasRankAtLeast($litEventNewDate, LitGrade::MEMORIAL) )) {
            if (null === $existingLitEvent) {
                $this->moveNationalEventAbsentFromItsDay($litEventItem, $litEventNewDate, $besideMemorial);
            } else {
                // The event is still present in the calendar on its original date
                // (its replacement did not suppress it, e.g. a memorial replacing an
                // optional memorial that it coexists with): simply move it.
                // moveLiturgicalEventDate() also emits the "is transferred from ... to ..."
                // message for this case.
                $this->moveLiturgicalEventDate(
                    $liturgicalEvent->event_key,
                    $litEventNewDate,
                    $litEventItemMetadata,
                    $besideMemorial
                );
            }
        } else {
            $this->refuseNationalMove($litEventItem, $existingLitEvent, $litEventNewDate, $messageMark);
        }
        // A celebration that the layer has placed on a new day is proper to that day
        $movedLitEvent = $this->Cal->getLiturgicalEvent($liturgicalEvent->event_key);
        if (null !== $movedLitEvent && $movedLitEvent->date == $litEventNewDate) {
            $this->properKeys[$liturgicalEvent->event_key] = true;
            if ($besideMemorial) {
                $this->memorialCoincidenceKeys[$liturgicalEvent->event_key] = true;
            }
            $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($liturgicalEvent->event_key);
        }
    }

    /**
     * Refuses a wider region or national `moveEvent` row whose new day is a Sunday or has a Memorial or higher: the
     * celebration is removed, with a message, and the row is recorded to be applied again if the obligatory memorials
     * that keep the day are reduced ({@see self::applyRowsTheirDaysNowAdmit()}).
     *
     * @param LitCalItem $litEventItem The row.
     * @param ?LiturgicalEvent $existingLitEvent The celebration, if it is in the calendar.
     * @param DateTime $litEventNewDate The day the row moves it to.
     * @param int $messageMark The number of messages before the row was applied.
     */
    private function refuseNationalMove(LitCalItem $litEventItem, ?LiturgicalEvent $existingLitEvent, DateTime $litEventNewDate, int $messageMark): void
    {
        /** @var LitCalItemMoveEventMetadata $litEventItemMetadata */
        $litEventItemMetadata = $litEventItem->metadata;
        /** @var LitCalItemMoveEvent $liturgicalEvent */
        $liturgicalEvent = $litEventItem->liturgical_event;
        if (null !== $existingLitEvent) {
            $decree = $litEventItemMetadata->missal === null ? $litEventItemMetadata->decree : null;
            $this->message(MessageKind::NOT_APPLIED, date: $litEventNewDate, eventKeys: $litEventItemMetadata->eventKeys($liturgicalEvent->event_key), text: sprintf(
                null === $decree
                    /**translators:
                     * 1. event_key of the liturgical event
                     * 2. New date of the liturgical event
                     * 3. Year from which the date has been changed
                     * 4. ID of the national calendar
                     * 5. Requested calendar year
                     */
                    ? _('The liturgical event \'%1$s\' has been moved to %2$s since the year %3$d in the national calendar \'%4$s\', but this could not take place in the year %5$d since the new date %2$s seems to be a Sunday or a liturgical event of greater rank.')
                    /**translators:
                     * 1. event_key of the liturgical event
                     * 2. New date of the liturgical event
                     * 3. Year from which the date has been changed
                     * 4. ID of the national calendar
                     * 5. Requested calendar year
                     * 6. Decree that authorizes the move, already worded, e.g. "a decree of the Bishops' Conference (Prot. N. 1/16)"
                     */
                    : _('The liturgical event \'%1$s\' has been moved to %2$s since the year %3$d in the national calendar \'%4$s\' as per %6$s, but this could not take place in the year %5$d since the new date %2$s seems to be a Sunday or a liturgical event of greater rank.'),
                $litEventItem->liturgical_event->event_key,
                $this->localeDateFormatter->formatLocalizedDate($litEventNewDate),
                $litEventItemMetadata->since_year,
                $this->CalendarParams->NationalCalendar,
                $this->CalendarParams->Year,
                $decree?->citation() ?? ''
            ));
            $this->Cal->removeLiturgicalEvent($litEventItem->liturgical_event->event_key);
        }
        // A celebration already suppressed is brought back by the move, when its new day admits it
        if (self::dateIsNotSunday($litEventNewDate) && ( null !== $existingLitEvent || $this->Cal->isSuppressed($liturgicalEvent->event_key) )) {
            $this->recordMemorialRefusal(
                $liturgicalEvent->event_key,
                $litEventNewDate,
                $messageMark,
                fn (): bool => !$this->Cal->hasRankAtLeast($litEventNewDate, LitGrade::MEMORIAL),
                fn () => $this->applyNationalMoveEvent($litEventItem),
                $existingLitEvent
            );
        }
    }

    /**
     * Applies any national calendar celebrations from the national calendar JSON file,
     * including any data from a wider region that the national calendar might belong to,
     * and any language edition Roman Missals proper to the national calendar
     *
     * @return void
     */
    private function applyNationalCalendar(): void
    {
        // The calendar of the previous year (liturgical year type) is built by the same handler
        $this->touchedDays             = [];
        $this->memorialCoincidenceKeys = [];
        $this->memorialRefusals        = [];
        $this->properKeys              = [];
        $this->properOrigins           = [];

        // Apply any new celebrations that the National Calendar introduces via it's Missals
        $this->applyNationalMissals();

        // Apply each wider region's layer in the nation's declared order, most general first, so a more specific
        // region acts after a more general one and the nation, below, after all of them (#1005).
        foreach ($this->WiderRegionLayers as $layer) {
            $this->handleNationalCalendarEvents($layer->data->litcal);
        }

        // Apply any actions that modify celebrations from the General Roman Calendar for the National Calendar
        if ($this->NationalData !== null && property_exists($this->NationalData, 'litcal')) {
            $this->handleNationalCalendarEvents($this->NationalData->litcal);
        }

        // Once every row is applied, each day they touched follows the Table of Liturgical Days (#1155, #1168, #1174), a
        // privileged weekday that a row gave back taking precedence over the memorials on it
        $this->applyRowsTheirDaysNowAdmit($this->reduceCoincidingObligatoryMemorials());
        $this->restorePrivilegedWeekdays();
        $this->settleTouchedDays();
        $this->recalculateWeekdaysAfterSettling();
    }

    /**
     * Adds the celebrations of the sanctorale of each Missal of the requested nation that applies to the requested year
     * and has a sanctorale data file, and reports each Missal that has none.
     *
     * @return void
     */
    private function applyNationalMissals(): void
    {
        if ($this->NationalData === null) {
            return;
        }

        $NationalMetadata = $this->NationalData->metadata;
        $Nation           = $NationalMetadata->nation;
        // If the national calendar has any proper language edition Roman Missals,
        // we get the sanctorale data for those Missals (if defined)
        foreach ($NationalMetadata->missals as $missal) {
            // Skip editions not in force on any day of the requested year (#1325)
            if (false === RomanMissal::isInForceDuringYear($missal, $this->CalendarParams->Year)) {
                continue;
            }

            if (RomanMissal::getSanctoraleFileName($missal) !== false) {
                $this->applyNationalMissalSanctorale($missal, $Nation);
            } else {
                $this->message(MessageKind::DATA_ISSUE, sprintf(
                    /**translators: Name of the Roman Missal */
                    _('Could not find a sanctorale data file for %s'),
                    RomanMissal::getName($missal)
                ));
            }
        }
    }

    /**
     * Adds the celebrations of the sanctorale of a national Missal to the calendar, each on a day that has no Feast
     * or higher, and reports each one that is superseded instead.
     *
     * @param string $missal The national Missal.
     * @param string $Nation The id of the nation.
     * @return void
     * @throws ServiceUnavailableException When a celebration of the sanctorale data file lacks a required field.
     */
    private function applyNationalMissalSanctorale(string $missal, string $Nation): void
    {
        $requiredProps = ['calendar', 'day', 'month', 'name', 'color', 'grade', 'common', 'grade_display', 'event_key'];

        $this->loadPropriumDeSanctisData($missal);

        foreach ($this->missalsMap[$missal] as $propriumDeSanctisEvent) {
            // A row a reprint of the Missal added, from the year its celebration was inserted (#1306)
            if (false === $propriumDeSanctisEvent->appliesTo($this->CalendarParams->Year)) {
                continue;
            }
            $keys        = array_keys(get_object_vars($propriumDeSanctisEvent));
            $missingKeys = array_diff($requiredProps, $keys);
            if (count($missingKeys) > 0) {
                throw new ServiceUnavailableException(sprintf(
                    'The sanctorale data file for the %1$s does not contain the required fields to create a liturgical event: missing keys %2$s in event %3$s.',
                    RomanMissal::getName($missal),
                    implode(', ', $missingKeys),
                    json_encode($propriumDeSanctisEvent)
                ));
            }
            $currentLitEventDate = DateTime::fromFormat($propriumDeSanctisEvent->day . '-' . $propriumDeSanctisEvent->month . '-' . $this->CalendarParams->Year);
            // A celebration applies only on a day the edition is in force (#1325)
            if (false === RomanMissal::isInForceOn($missal, $currentLitEventDate)) {
                continue;
            }
            if (false === $this->Cal->hasRankAtLeast($currentLitEventDate, LitGrade::FEAST)) {
                $propriumDeSanctisEvent->setName("[ {$Nation} ] " . $propriumDeSanctisEvent->name);
                $propriumDeSanctisEvent->setDate($currentLitEventDate);
                //$propriumDeSanctisEvent->type = LitEventType::FIXED;
                $litEvent = LiturgicalEvent::fromObject($propriumDeSanctisEvent);
                $this->Cal->addLiturgicalEvent($propriumDeSanctisEvent->event_key, $litEvent);
                $this->properKeys[$propriumDeSanctisEvent->event_key] = true;
                $this->touchDay($currentLitEventDate);
                $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($propriumDeSanctisEvent->event_key);
            } else {
                $coincidingLiturgicalEvent = $this->Cal->determineSundaySolemnityOrFeast($currentLitEventDate, $propriumDeSanctisEvent->event_key);
                $this->message(MessageKind::SUPPRESSED, date: $currentLitEventDate, eventKeys: [$propriumDeSanctisEvent->event_key, $coincidingLiturgicalEvent->event->event_key], text: sprintf(
                    /**translators:
                     * 1. LiturgicalEvent grade
                     * 2. LiturgicalEvent name
                     * 3. LiturgicalEvent date
                     * 4. Edition of the Roman Missal
                     * 5. Superseding liturgical event grade
                     * 6. Superseding liturgical event name
                     * 7. Requested calendar year
                     */
                    $Nation . ': ' . _('The %1$s \'%2$s\' (%3$s), added to the national calendar in the %4$s, is superseded by the %5$s \'%6$s\' in the year %7$d'),
                    $propriumDeSanctisEvent->grade->i18n($this->CalendarParams->Locale, false),
                    '<i>' . $propriumDeSanctisEvent->name . '</i>',
                    $this->localeDateFormatter->formatLocalizedDate($currentLitEventDate),
                    RomanMissal::getName($missal),
                    $coincidingLiturgicalEvent->grade_lcl,
                    $coincidingLiturgicalEvent->event->name,
                    $this->CalendarParams->Year
                ));
            }
        }
    }

    /**
     * Restores the weekdays that a layer's rows left without a celebration, once its days are settled: a day whose
     * memorial was moved away or lowered in rank is a weekday again.
     */
    private function recalculateWeekdaysAfterSettling(): void
    {
        // First the Sunday of Ordinary Time of a day whose Solemnity a row left out (#1199), so that no weekday is built on
        // it; its day is settled again, as a proper Feast created on it gives way to the Sunday
        $sundays = $this->calculateSundaysChristmasOrdinaryTime(onlyMissing: true);
        if ([] !== $sundays) {
            $this->touchedDays = [];
            foreach ($sundays as $date) {
                $this->touchDay($date);
            }
            $this->settleTouchedDays();
        }

        // The weekdays of Christmas time in January are not privileged: nothing on them is reduced
        $this->calculateChristmasWeekdaysThroughEpiphany();
        $this->calculateChristmasWeekdaysAfterEpiphany();
        $this->calculateWeekdaysEaster();
        $this->calculateWeekdaysOrdinaryTime();

        // A privileged weekday the settlement itself gave back, if any
        $this->restorePrivilegedWeekdays();
    }

    /**
     * Gives back a weekday of Advent, of the Octave of Christmas or of Lent whose feast a row moved away, lowered in rank
     * or left out (#1199). It runs before the touched days are settled, so that the weekday takes precedence over the
     * memorials on its day: each is reduced to a Commemoration, as it would have been had the weekday been there when
     * the rows were applied, and none is then suppressed by another.
     */
    private function restorePrivilegedWeekdays(): void
    {
        $restored = [...$this->calculateWeekdaysAdvent(), ...$this->calculateWeekdaysChristmasOctave(), ...$this->calculateWeekdaysLent()];
        foreach ($restored as $date) {
            foreach (array_keys($this->Cal->getCalEventsFromDate($date)) as $key) {
                $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration((string) $key);
            }
        }
    }

    /**
     * Records a day touched by a wider region or national row, to be settled once all the rows are applied.
     *
     * @param DateTime $date The day.
     */
    private function touchDay(DateTime $date): void
    {
        // A copy: moving a suppressed celebration changes the date of the very object it was suppressed with
        $this->touchedDays[$date->format('Y-m-d')] = clone $date;
    }

    /**
     * Records the day that a celebration has now, in the calendar or among the suppressed celebrations, if any.
     *
     * @param string $eventKey The key of the celebration.
     */
    private function touchDayOf(string $eventKey): void
    {
        $litEvent = $this->Cal->getLiturgicalEvent($eventKey) ?? $this->Cal->getSuppressedEventByKey($eventKey);
        if (null !== $litEvent) {
            $this->touchDay($litEvent->date);
        }
    }

    /**
     * Settles, once, every day that the rows of the wider regions and of the nation touched, by the Table of
     * Liturgical Days ({@see RomanDaySettler}): a proper Feast is omitted on a Sunday of Ordinary Time or Christmas
     * Time or on a Feast of the Lord, a proper Solemnity replaces such a Sunday, the memorials of a day that ends with a
     * Feast or a Solemnity are suppressed, and the weekday of a day that ends with an obligatory memorial or higher
     * is removed.
     *
     * It runs after all the rows, so a row that later moves or lowers a celebration has already done so (#1168).
     * A memorial on a privileged weekday has already been reduced to a commemoration, which keeps the weekday.
     */
    private function settleTouchedDays(): void
    {
        $settler    = new RomanDaySettler($this->Cal);
        $properKeys = array_keys($this->properKeys);
        ksort($this->touchedDays);

        foreach ($this->touchedDays as $date) {
            foreach ($settler->settle($date, $properKeys) as $action) {
                $litEvent = $this->Cal->getLiturgicalEvent($action->eventKey);
                $byEvent  = null !== $action->byEventKey ? $this->Cal->getLiturgicalEvent($action->byEventKey) : null;
                if (null === $litEvent || null === $byEvent) {
                    throw new ServiceUnavailableException('The celebrations of ' . $date->format('Y-m-d') . ' changed while their day was being settled.');
                }

                $reported = count($this->Messages);
                $this->reportSettledAction($action->outcome, $action->eventKey, $litEvent, $byEvent, $action->byEventKey, $date);
                if (SettleOutcome::MEMORIAL_SUPPRESSED === $action->outcome) {
                    $this->settledAwayMemorials[$action->byEventKey][] = [
                        'key'      => $action->eventKey,
                        'event'    => $litEvent,
                        'messages' => array_values(array_slice($this->Messages, $reported))
                    ];
                }

                $this->Cal->removeLiturgicalEvent($action->eventKey);
            }
        }

        // "Has been added" is said only of a celebration that is still in the calendar once its day is settled (#1155)
        $this->Messages = self::cropDatedMessages($this->Cal, $this->Messages);
    }

    /**
     * Reports one decision of the day settler ({@see self::settleTouchedDays()}) in the calendar's messages, and, when
     * an obligatory memorial removes a weekday of Advent before 17 December, gives the memorial the weekday's psalter
     * week. The caller then removes the celebration acted on.
     *
     * @param SettleOutcome $outcome What the settler decided.
     * @param string $eventKey The key of the celebration acted on.
     * @param LiturgicalEvent $litEvent The celebration acted on.
     * @param LiturgicalEvent $byEvent The celebration that causes it.
     * @param string $byEventKey The key of the celebration that causes it.
     * @param DateTime $date The day being settled.
     * @return void
     */
    private function reportSettledAction(SettleOutcome $outcome, string $eventKey, LiturgicalEvent $litEvent, LiturgicalEvent $byEvent, string $byEventKey, DateTime $date): void
    {
        switch ($outcome) {
            case SettleOutcome::OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD:
                $this->addOmittedMessage($eventKey, $litEvent, $byEventKey, $byEvent, $date);
                break;
            case SettleOutcome::SUNDAY_REPLACED_BY_SOLEMNITY:
                $this->addSupersededDayMessage($eventKey, $byEventKey, $date, sprintf(
                    /**translators:
                     * 1. Name of the Sunday
                     * 2. Grade or rank of the liturgical event that replaces it
                     * 3. Name of the liturgical event that replaces it
                     * 4. Requested calendar year
                     */
                    _('The Sunday \'%1$s\' is replaced by the %2$s \'%3$s\' in the year %4$d.'),
                    '<i>' . $litEvent->name . '</i>',
                    $byEvent->grade->i18n($this->CalendarParams->Locale, false),
                    '<i>' . $byEvent->name . '</i>',
                    $this->CalendarParams->Year
                ));
                break;
            case SettleOutcome::MEMORIAL_SUPPRESSED:
                $this->addMemorialSuppressedMessage($eventKey, $litEvent, $byEvent, $date, $byEventKey);
                break;
            case SettleOutcome::WEEKDAY_REMOVED:
                // As in the General Roman Calendar (removeWeekdaysAdventOverridenByMemorials()), an obligatory
                // memorial on a weekday of Advent before 17 December takes the psalter week of the weekday
                if (
                    $byEvent->grade === LitGrade::MEMORIAL
                    && $this->Cal->inWeekdaysAdventBeforeDec17($date)
                    && null !== $litEvent->psalter_week
                ) {
                    $this->Cal->setProperty($byEventKey, 'psalter_week', $litEvent->psalter_week);
                }
                $this->addSupersededDayMessage($eventKey, $byEventKey, $date, $this->supersededMessage($litEvent, $byEvent));
                break;
            case SettleOutcome::FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY:
                $this->addSupersededMessage($eventKey, $litEvent, $byEventKey, $byEvent, $date);
                break;
        }
    }

    /**
     * Reports a proper celebration omitted on its day: by the Sunday it falls on, or by a Feast of the Lord.
     *
     * @param LiturgicalEvent $litEvent The omitted celebration.
     * @param LiturgicalEvent $byEvent The Sunday or the Feast of the Lord.
     * @param DateTime $date The day.
     * @return void
     */
    private function addOmittedMessage(string $eventKey, LiturgicalEvent $litEvent, string $byEventKey, LiturgicalEvent $byEvent, DateTime $date): void
    {
        if (LiturgicalEventCollection::dateIsSunday($date)) {
            $this->message(MessageKind::SUPPRESSED, date: $date, eventKeys: [$eventKey, $byEventKey], text: sprintf(
                /**translators:
                 * 1. Grade or rank of the omitted liturgical event
                 * 2. Name of the omitted liturgical event
                 * 3. Requested calendar year
                 * 4. Name of the Sunday
                 */
                _('The %1$s \'%2$s\' is omitted in the year %3$d, because it falls on the Sunday \'%4$s\'.'),
                $litEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $litEvent->name . '</i>',
                $this->CalendarParams->Year,
                '<i>' . $byEvent->name . '</i>'
            ));
        } else {
            $this->message(MessageKind::SUPPRESSED, date: $date, eventKeys: [$eventKey, $byEventKey], text: sprintf(
                /**translators:
                 * 1. Grade or rank of the omitted liturgical event
                 * 2. Name of the omitted liturgical event
                 * 3. Requested calendar year
                 * 4. Grade or rank of the Feast of the Lord
                 * 5. Name of the Feast of the Lord
                 */
                _('The %1$s \'%2$s\' is omitted in the year %3$d, because it falls on the %4$s \'%5$s\'.'),
                $litEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $litEvent->name . '</i>',
                $this->CalendarParams->Year,
                $byEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $byEvent->name . '</i>'
            ));
        }
    }

    /**
     * Reports a memorial suppressed by a proper celebration: with the date and source the celebration was added with,
     * when a row of the wider regions or of the nation added it, and otherwise as superseded.
     *
     * @param LiturgicalEvent $litEvent The suppressed memorial.
     * @param LiturgicalEvent $byEvent The celebration that suppresses it.
     * @param DateTime $date The day.
     * @param string $byEventKey The key of the celebration that suppresses it.
     * @return void
     */
    private function addMemorialSuppressedMessage(string $eventKey, LiturgicalEvent $litEvent, LiturgicalEvent $byEvent, DateTime $date, string $byEventKey): void
    {
        $origin = $this->properOrigins[$byEventKey] ?? null;
        if (null !== $origin) {
            $this->message(MessageKind::SUPPRESSED, date: $date, eventKeys: [$eventKey, $byEventKey], text: sprintf(
                /**translators:
                 * 1. Requested calendar year
                 * 2. Grade or rank of suppressed liturgical event
                 * 3. Name of suppressed liturgical event
                 * 4. Grade or rank of the liturgical event being created
                 * 5. Name of the liturgical event being created
                 * 6. Indication of the mobile date for the liturgical event being created
                 * 7. Year from which the liturgical event has been added
                 * 8. Source of the information
                 */
                _('In the year %1$d, the %2$s \'%3$s\' has been suppressed by the %4$s \'%5$s\', added on %6$s since the year %7$d (%8$s).'),
                $this->CalendarParams->Year,
                $litEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $litEvent->name . '</i>',
                $byEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $byEvent->name . '</i>',
                $origin['dateStr'],
                $origin['sinceYear'],
                $origin['infoSource']
            ));
            return;
        }
        $this->addSupersededMessage($eventKey, $litEvent, $byEventKey, $byEvent, $date);
    }

    /**
     * Adds a message to the calendar. Every message the handler writes itself is built and added here; those of the
     * temporale and precedence engines reach `$this->Messages` through their contexts' sinks, and the vigil messages of
     * the collection are folded in once the vigils are set. A message about one day carries the day: every message
     * that describes what happens to a celebration on a given day, in any layer, so that a liturgical year keeps only
     * those about its own days (#1207). They are the messages that a celebration has been added, moved, reduced or
     * was not added, and the notices of settling a day (omitted, replaced, superseded, suppressed); the messages about the
     * calendar as a whole have none.
     *
     * A message that says a celebration of a wider region, national or diocesan row has been added names it in
     * `$appliesWhile`: it is dropped if the celebration is not in the calendar on that day once its day is settled
     * ({@see self::settleTouchedDays()}).
     *
     * @param MessageKind $kind What the message is about.
     * @param string $text The message.
     * @param ?DateTime $date The day the message is about, if any.
     * @param string[] $eventKeys The keys of the celebrations the message is about: the celebration the message is about
     *                            first, then the one that causes it.
     * @param ?string $appliesWhile For a message that says a celebration has been added, the key of the celebration.
     * @return CalendarMessage The message added, for a caller that may have to withdraw it.
     */
    private function message(MessageKind $kind, string $text, ?DateTime $date = null, array $eventKeys = [], ?string $appliesWhile = null): CalendarMessage
    {
        $message          = new CalendarMessage($kind, $text, $date, $eventKeys, $appliesWhile);
        $this->Messages[] = $message;
        return $message;
    }

    /**
     * Drops the messages about one day that no longer apply to a calendar: a message that says a celebration has been
     * added, when the celebration is not in the calendar on that day (it was left out when its day was settled, or a
     * later row moved it); and, when a liturgical year is cropped from two civil years, every message whose day is
     * outside the part of the liturgical year this calendar gives. A notice of settling a day is kept even though the
     * celebration it removes is gone.
     *
     * @param LiturgicalEventCollection $cal The calendar the messages are about.
     * @param list<CalendarMessage> $messages The messages.
     * @param ?DateTime $from The first day kept, or null.
     * @param ?DateTime $until The day after the last day kept, or null.
     * @return list<CalendarMessage> The messages that are kept.
     */
    private static function cropDatedMessages(LiturgicalEventCollection $cal, array $messages, ?DateTime $from = null, ?DateTime $until = null): array
    {
        return array_values(array_filter(
            $messages,
            static fn (CalendarMessage $message): bool => self::datedMessageApplies($cal, $message, $from, $until)
        ));
    }

    /**
     * Whether a message still applies to a calendar ({@see self::cropDatedMessages()}): a message with no day always
     * does; one about a day does when the day is within the part of the liturgical year the calendar gives, and, for a
     * message that says a celebration has been added, the celebration is in the calendar on that day.
     *
     * @param LiturgicalEventCollection $cal The calendar the message is about.
     * @param CalendarMessage $message The message.
     * @param ?DateTime $from The first day kept, or null.
     * @param ?DateTime $until The day after the last day kept, or null.
     * @return bool
     */
    private static function datedMessageApplies(LiturgicalEventCollection $cal, CalendarMessage $message, ?DateTime $from, ?DateTime $until): bool
    {
        $date = $message->date;
        if (null === $date) {
            return true;
        }
        if (( null !== $from && $date < $from ) || ( null !== $until && $date >= $until )) {
            return false;
        }
        if (null !== $message->appliesWhile) {
            $litEvent = $cal->getLiturgicalEvent($message->appliesWhile);
            // DateTime objects cannot use strict comparison
            if (null === $litEvent || $litEvent->date != $date) {
                return false;
            }
        }
        return true;
    }

    /**
     * Adds the message that a liturgical event is superseded by another one in the requested year.
     *
     * @param LiturgicalEvent $litEvent The superseded liturgical event.
     * @param LiturgicalEvent $byEvent  The superseding liturgical event.
     * @param DateTime        $date     The day it is superseded on.
     */
    private function addSupersededMessage(string $eventKey, LiturgicalEvent $litEvent, string $byEventKey, LiturgicalEvent $byEvent, DateTime $date): void
    {
        $this->message(MessageKind::SUPPRESSED, $this->supersededMessage($litEvent, $byEvent), $date, [$eventKey, $byEventKey]);
    }

    /**
     * The message that a liturgical event is superseded by another one in the requested year.
     *
     * @param LiturgicalEvent $litEvent The superseded liturgical event.
     * @param LiturgicalEvent $byEvent  The superseding liturgical event.
     */
    private function supersededMessage(LiturgicalEvent $litEvent, LiturgicalEvent $byEvent): string
    {
        return sprintf(
            /**translators:
             * 1. Grade or rank of the liturgical event that has been superseded
             * 2. Name of the liturgical event that has been superseded
             * 3. Grade or rank of the liturgical event that is superseding
             * 4. Name of the liturgical event that is superseding
             * 5. Requested calendar year
             */
            _('The %1$s \'%2$s\' is superseded by the %3$s \'%4$s\' in the year %5$d.'),
            $litEvent->grade->i18n($this->CalendarParams->Locale, false),
            '<i>' . $litEvent->name . '</i>',
            $byEvent->grade->i18n($this->CalendarParams->Locale, false),
            '<i>' . $byEvent->name . '</i>',
            $this->CalendarParams->Year
        );
    }

    /**
     * Moves a liturgical event to a new date in the calendar. If the liturgical event doesn't exist at the original date
     * (because it was suppressed by a higher-ranking celebration), it will be recreated on the new date.
     * However, if the new date is already covered by a Solemnity, Feast or Memorial, the liturgical event will be
     * suppressed instead.
     *
     * @param string $event_key The liturgical event key to move
     * @param DateTime $newDate The new date to move the liturgical event to
     * @param LitCalItemMoveEventMetadata $metadata The row's metadata: the reason (the liturgical event that is taking over the
     *                                              original date) and the authority, a Roman Missal edition or else a decree
     * @param bool $besideMemorial Whether an obligatory memorial is moved to a day of memorials, and is kept there with them
     */
    private function moveLiturgicalEventDate(string $event_key, DateTime $newDate, LitCalItemMoveEventMetadata $metadata, bool $besideMemorial = false): void
    {
        $inFavorOf  = $metadata->reason;
        $litEvent   = $this->Cal->getLiturgicalEvent($event_key);
        $newDateStr = $this->localeDateFormatter->formatLocalizedDate($newDate);

        if ($besideMemorial || !$this->Cal->hasRankAtLeast($newDate, LitGrade::MEMORIAL)) {
            $oldDateStr = '';
            // If the liturgical event exists, we can simply move it to the new date
            // If it does not exist, we should recreate it on the new date
            if ($litEvent !== null) {
                $oldDateStr = $this->localeDateFormatter->formatLocalizedDate($litEvent->date);
                $this->Cal->moveLiturgicalEventDate($event_key, $newDate);
            } else {
                // If it was suppressed on the original date because of a higher ranking celebration,
                //    we should recreate it on the new date.
                // This holds even when another celebration will later be created on the new date:
                //    e.g. when January 22 falls on a Sunday, both the National Day of Prayer for the
                //    Unborn (moved forward per GIRM 373 US adaptation) and the optional memorial of
                //    Saint Vincent Deacon are observed on January 23 (cf. the USCCB ordo for 2023).
                if ($this->Cal->isSuppressed($event_key)) {
                    $suppressedEvent = $this->Cal->getSuppressedEventByKey($event_key);
                    if (null === $suppressedEvent) {
                        throw new ServiceUnavailableException(
                            'He who was lost, ' . $event_key . ', and was suppressed, ' .
                            'somehow has now been found. Miracle of miracles.'
                        );
                    }

                    $oldDate               = clone($suppressedEvent->date);
                    $suppressedEvent->date = $newDate;
                    $suppressedEvent->type = LitEventType::FIXED;
                    $this->Cal->addLiturgicalEvent($event_key, $suppressedEvent);
                    // if it was suppressed previously (which it should have been), we should remove from the suppressed events collection
                    $this->Cal->reinstateEvent($event_key);
                    $oldDateStr = $this->localeDateFormatter->formatLocalizedDate($oldDate);
                } else {
                    throw new ServiceUnavailableException("This is strange, {$event_key} is not suppressed? Where is it?");
                }
            }

            //If the liturgical event has been successfully recreated, let's make a note about that
            if ($litEvent !== null) {
                $this->message(MessageKind::MOVED, date: $newDate, eventKeys: $metadata->eventKeys($event_key), text: sprintf(
                    $metadata->missal !== null
                        ? /**translators: 1. LiturgicalEvent grade, 2. LiturgicalEvent name, 3. New liturgical event name, 4: Requested calendar year, 5. Old date, 6. New date, 7. Roman Missal edition */
                          _('The %1$s \'%2$s\' is transferred from %5$s to %6$s as per the %7$s, to make room for \'%3$s\': applicable to the year %4$d.')
                        : /**translators: 1. LiturgicalEvent grade, 2. LiturgicalEvent name, 3. New liturgical event name, 4: Requested calendar year, 5. Old date, 6. New date, 7. Decree that authorizes the transfer, already worded, e.g. "a decree of the Bishops' Conference (Prot. N. 1/16)" */
                          _('The %1$s \'%2$s\' is transferred from %5$s to %6$s as per %7$s, to make room for \'%3$s\': applicable to the year %4$d.'),
                    $litEvent->grade->i18n($this->CalendarParams->Locale),
                    '<i>' . $litEvent->name . '</i>',
                    '<i>' . $inFavorOf . '</i>',
                    $this->CalendarParams->Year,
                    $oldDateStr,
                    $newDateStr,
                    $metadata->citation()
                ));
                //$this->Cal->setProperty( $event_key, "name", "[ USA ] " . $litEvent->name );
            }
        } else {
            if ($litEvent !== null) {
                $oldDateStr                = $this->localeDateFormatter->formatLocalizedDate($litEvent->date);
                $coincidingLiturgicalEvent = $this->Cal->determineSundaySolemnityOrFeast($newDate, $event_key);
                //If the new date is already covered by a Solemnity, Feast or Memorial, then we can't move the celebration, so we simply suppress it
                $this->message(MessageKind::SUPPRESSED, date: $newDate, eventKeys: $metadata->eventKeys($event_key, $coincidingLiturgicalEvent->event->event_key), text: sprintf(
                    $metadata->missal !== null
                        ? /**translators: 1. LiturgicalEvent grade, 2. LiturgicalEvent name, 3. Old date, 4. New date, 5. Roman Missal edition, 6. New liturgical event name, 7. Superseding liturgical event grade, 8. Superseding liturgical event name, 9: Requested calendar year */
                          _('The %1$s \'%2$s\' would have been transferred from %3$s to %4$s as per the %5$s, to make room for \'%6$s\', however it is suppressed by the %7$s \'%8$s\' in the year %9$d.')
                        : /**translators: 1. LiturgicalEvent grade, 2. LiturgicalEvent name, 3. Old date, 4. New date, 5. Decree that authorizes the transfer, already worded, e.g. "a decree of the Bishops' Conference (Prot. N. 1/16)", 6. New liturgical event name, 7. Superseding liturgical event grade, 8. Superseding liturgical event name, 9: Requested calendar year */
                          _('The %1$s \'%2$s\' would have been transferred from %3$s to %4$s as per %5$s, to make room for \'%6$s\', however it is suppressed by the %7$s \'%8$s\' in the year %9$d.'),
                    $litEvent->grade->i18n($this->CalendarParams->Locale),
                    '<i>' . $litEvent->name . '</i>',
                    $oldDateStr,
                    $newDateStr,
                    $metadata->citation(),
                    '<i>' . $inFavorOf . '</i>',
                    $coincidingLiturgicalEvent->grade_lcl,
                    $coincidingLiturgicalEvent->event->name,
                    $this->CalendarParams->Year
                ));
                $this->Cal->removeLiturgicalEvent($event_key);
            }
        }
    }


    /**
     * Returns true if the given date is not a Sunday.
     *
     * @param DateTime $dt The date to check.
     * @return bool True if the given date is not a Sunday, false otherwise.
     */
    private static function dateIsNotSunday(DateTime $dt): bool
    {
        return (int) $dt->format('N') !== 7;
    }

    /**
     * The note that the Chrism Mass is celebrated on an earlier day of Holy Week than Holy Thursday, as the calendar's
     * `chrism_mass` setting (or the request) says (#1263). The temporale has already dated it there, beside the weekday
     * of Holy Week, which keeps its own entry. Nothing is said when it stays on Holy Thursday.
     */
    private function addChrismMassMessage(): void
    {
        $chrismMass = $this->CalendarParams->ChrismMass ?? ChrismMass::HOLY_THURSDAY;
        if ($chrismMass === ChrismMass::HOLY_THURSDAY) {
            return;
        }

        $weekdayKey = match ($chrismMass) {
            ChrismMass::HOLY_WEDNESDAY => 'WedHolyWeek',
            ChrismMass::HOLY_TUESDAY   => 'TueHolyWeek',
            ChrismMass::HOLY_MONDAY    => 'MonHolyWeek',
        };
        $event   = $this->Cal->getLiturgicalEvent('HolyThursChrism');
        $weekday = $this->Cal->getLiturgicalEvent($weekdayKey);
        if (null === $event || null === $weekday) {
            return;
        }

        $this->message(MessageKind::SETTINGS, date: $event->date, eventKeys: ['HolyThursChrism'], text: sprintf(
            /**translators: 1: Name of the Chrism Mass, 2: Name of the weekday of Holy Week on which it is celebrated, 3: Date on which it is celebrated, 4: Requested calendar year */
            _('\'%1$s\' is celebrated on %2$s (%3$s) in the year %4$d, instead of Holy Thursday, as set by the calendar.'),
            $event->name,
            $weekday->name,
            $this->localeDateFormatter->formatLocalizedDate($event->date),
            $this->CalendarParams->Year
        ));
    }

    /**
     * Calculates the liturgical events based on the order of precedence of liturgical days
     * as per the General Norms for the Liturgical Year and the Calendar ( issued on Feb. 14 1969 )
     *
     * The following events are calculated:
     * 1. Easter Triduum of the Lord's Passion and Resurrection
     * 2. Christmas, Epiphany, Ascension, and Pentecost
     * 3. Solemnities of the Lord, of the Blessed Virgin Mary, and of saints listed in the General Calendar
     * 4. Sundays of Advent, Lent, and Easter Time
     * 5. Weekdays of Advent from 17 December to 24 December inclusive
     * 6. Weekdays of the Octave of Christmas
     * 7. Weekdays of Lent
     * 8. Obligatory memorials in the General Calendar
     * 9. Weekdays of Ordinary Time
     *
     * @return void
     */
    private function calculateUniversalCalendar(): void
    {
        $this->loadPropriumDeTemporeData();
        /**
         *  CALCULATE LITURGICAL EVENTS BASED ON THE ORDER OF PRECEDENCE OF LITURGICAL DAYS ( LY 59 )
         *  General Norms for the Liturgical Year and the Calendar ( issued on Feb. 14 1969 )
         */

        //I.
        //1. Easter Triduum of the Lord's Passion and Resurrection
        //2. Christmas, Epiphany, Ascension, and Pentecost
        //   Sundays of Advent, Lent, and Easter Time
        //3. Solemnities of the Lord, of the Blessed Virgin Mary, and of saints listed in the General Calendar
        //
        // The contiguous Roman temporale block (Easter Triduum through the mobile
        // Solemnities of the Lord) is delegated to the rite's temporale engine,
        // obtained via the RiteProfile seam, which mutates the shared calendar
        // and message sink through the context. This is only ever reached for
        // Rite::ROMAN: handle() routes an Ambrosian request to
        // calculateAmbrosianCalendar() instead, which drives AmbrosianTemporale
        // through this same RiteProfile seam.
        $riteProfile      = RiteProfileFactory::forRite($this->CalendarParams->Rite);
        $temporaleContext = new TemporaleContext(
            $this->Cal,
            $this->CalendarParams,
            $this->PropriumDeTempore,
            $this->localeDateFormatter,
            $this->Messages
        );
        $riteProfile->temporaleEngine()->buildTemporale($temporaleContext);
        $this->addChrismMassMessage();

        $this->loadPropriumDeSanctisData(RomanMissal::EDITIO_TYPICA_1970);
        $this->calculateFixedSolemnities(); //this will also handle All Souls Day

        //4. PROPER SOLEMNITIES:
        //these will be dealt with later when loading Local Calendar Data

        //II.
        //5. FEASTS OF THE LORD IN THE GENERAL CALENDAR
        $this->calculateFeastsOfTheLord();
        //6. SUNDAYS OF CHRISTMAS TIME AND SUNDAYS IN ORDINARY TIME
        $this->calculateSundaysChristmasOrdinaryTime();
        //7. FEASTS OF THE BLESSED VIRGIN MARY AND OF THE SAINTS IN THE GENERAL CALENDAR
        $this->calculateFeastsMarySaints();

        //8. PROPER FEASTS:
        //a ) feast of the principal patron of the Diocese - for pastoral reasons can be celebrated as a solemnity ( PC 8, 9 )
        //b ) feast of the anniversary of the Dedication of the cathedral church
        //c ) feast of the principal Patron of the region or province, of a nation or a wider territory - for pastoral reasons can be celebrated as a solemnity ( PC 8, 9 )
        //d ) feast of the titular, of the founder, of the principal patron of an Order or Congregation and of the religious province, without prejudice to the prescriptions of n. 4 d
        //e ) other feasts proper to an individual church
        //f ) other feasts inscribed in the calendar of a diocese or of a religious order or congregation
        //these will be dealt with later when loading Local Calendar Data, {@see \LiturgicalCalendar\Api\Handlerss\CalendarHandler::applyNationalCalendarData()}

        //9. WEEKDAYS of ADVENT FROM 17 DECEMBER TO 24 DECEMBER INCLUSIVE
        $this->calculateWeekdaysAdvent();
        //WEEKDAYS of the Octave of Christmas
        $this->calculateWeekdaysChristmasOctave();
        //WEEKDAYS of LENT
        $this->calculateWeekdaysLent();
        //III.
        //10. Obligatory memorials in the General Calendar
        $this->calculateMemorials(LitGrade::MEMORIAL, RomanMissal::EDITIO_TYPICA_1970);

        if (RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_2002, $this->CalendarParams->Year)) {
            $this->loadPropriumDeSanctisData(RomanMissal::EDITIO_TYPICA_TERTIA_2002);
            $this->calculateMemorials(LitGrade::MEMORIAL, RomanMissal::EDITIO_TYPICA_TERTIA_2002);
        }

        if (RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008, $this->CalendarParams->Year)) {
            $this->loadPropriumDeSanctisData(RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008);
            $this->calculateMemorials(LitGrade::MEMORIAL, RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008);
        }

        // :MEMORIALS_FROM_DECREES
        $this->loadMemorialsFromDecreesData();
        $this->applyDecrees(LitGrade::MEMORIAL);
        // Decrees that raise an existing memorial to a feast (e.g. StMaryMagdalene, 2016)
        $this->applyDecrees(LitGrade::FEAST, false);

        //11. Proper obligatory memorials, and that is:
        //a ) obligatory memorial of the seconday Patron of a place, of a diocese, of a region or religious province
        //b ) other obligatory memorials in the calendar of a single diocese, order or congregation
        //these will be dealt with later when loading Local Calendar Data

        //12. Optional memorials ( a proper memorial is to be preferred to a general optional memorial ( PC, 23 c ) )
        //  which however can be celebrated even in those days listed at n. 9,
        //  in the special manner described by the General Instructions of the Roman Missal and of the Liturgy of the Hours ( cf pp. 26-27, n. 10 )

        $this->calculateMemorials(LitGrade::MEMORIAL_OPT, RomanMissal::EDITIO_TYPICA_1970);

        if (RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_2002, $this->CalendarParams->Year)) {
            $this->calculateMemorials(LitGrade::MEMORIAL_OPT, RomanMissal::EDITIO_TYPICA_TERTIA_2002);
        }

        if (RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008, $this->CalendarParams->Year)) {
            $this->calculateMemorials(LitGrade::MEMORIAL_OPT, RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008);
        }

        $this->applyDecrees(LitGrade::MEMORIAL_OPT);

        //Doctors will often have grade of Memorial, but not always
        //so let's go ahead and just apply these decrees after all memorials and optional memorials have been defined
        //so that we're sure they all exist
        $this->createDoctorsFromDecrees();

        //13. Weekdays of Advent up until Dec. 16 included ( already calculated and defined together with weekdays 17 Dec. - 24 Dec. )
        //    Weekdays of Christmas season from 2 Jan. until the Saturday after Epiphany
        //    Weekdays of the Easter season, from the Monday after the Octave of Easter to the Saturday before Pentecost
        //    Weekdays of Ordinary time
        $this->calculateChristmasWeekdaysThroughEpiphany();
        $this->calculateChristmasWeekdaysAfterEpiphany();
        $this->calculateWeekdaysEaster();
        $this->calculateWeekdaysOrdinaryTime();

        //15. On Saturdays in Ordinary Time when there is no obligatory memorial, an optional memorial of the Blessed Virgin Mary is allowed.
        // We will handle this after having set National and Diocesan calendar data
        // see :SATURDAY_MEMORIAL_BVM
    }


    /**
     * Handles a mobile liturgical event whose date is relative to another liturgical event
     *
     * The strtotime object must have the following properties:
     *  - day_of_the_week (e.g. 'monday', 'tuesday', etc.)
     *  - relative_time (either 'before' or 'after')
     *  - event_key (the key of the liturgical event that this mobile liturgical event is relative to)
     *
     * If the strtotime object is invalid, or if the liturgical event that it is relative to does not exist,
     * an error message will be added to the Messages array and false will be returned.
     *
     * @param LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewMobile $mobileLiturgicalEvent the unit of data for the mobile liturgical event from the JSON file
     * @return DateTime|false the date of the mobile liturgical event, or false if there was an error
     */
    private function handleMobileEventRelativeToLiturgicalEvent(LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewMobile $mobileLiturgicalEvent): DateTime|false
    {
        /** @var RelativeLiturgicalDate $strtotime */
        $strtotime = $mobileLiturgicalEvent->strtotime;

        $relativeToLiturgicalEvent = $this->Cal->getLiturgicalEvent($strtotime->event_key);
        if (null === $relativeToLiturgicalEvent) {
            $this->message(MessageKind::DATA_ISSUE, eventKeys: [$mobileLiturgicalEvent->event_key], text: sprintf(
                /**translators: 1. Name of the mobile liturgical event being created, 2. Name of the liturgical event that it is relative to */
                _('Cannot create mobile liturgical event \'%1$s\' relative to liturgical event with key \'%2$s\', liturgical event does not exist.'),
                $mobileLiturgicalEvent->name,
                $strtotime->event_key
            ));
            return false;
        }

        $relativeToDate = clone($relativeToLiturgicalEvent->date);
        switch ($strtotime->relative_time) {
            case DateRelation::Before:
                return $relativeToDate->modify("previous {$strtotime->day_of_the_week}");
            case DateRelation::After:
                return $relativeToDate->modify("next {$strtotime->day_of_the_week}");
            default:
                $this->message(MessageKind::DATA_ISSUE, eventKeys: [$mobileLiturgicalEvent->event_key], text: sprintf(
                    /**translators: 1. Name of the mobile liturgical event being created, 2. event_key of the liturgical event that it is relative to, 3. List of valid keywords */
                    _('Cannot create mobile liturgical event \'%1$s\': the `strtotime.relative_time` property can only express relativity to the liturgical event with key \'%2$s\' using keywords %3$s.'),
                    $mobileLiturgicalEvent->name,
                    $strtotime->event_key,
                    implode(', ', DateRelation::values())
                ));
                return false;
        }
    }


    /**
     * Handle a mobile liturgical event whose date is specified using the "strtotime" property
     *
     * The "strtotime" property should generally be a string that can be interpreted by PHP's strtotime function.
     * Since however PHP's strtotime function does not handle strings such as "wednesday after March 12",
     * we create our own logic to parse this kind of string and handle it accordingly.
     *
     * @param LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewMobile $mobileLiturgicalEvent the row containing data for the mobile liturgical event from the JSON file
     * @return DateTime the date of the mobile liturgical event, or false if there was an error
     */
    private function handleMobileEventRelativeToCalendarDate(LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewMobile $mobileLiturgicalEvent): DateTime|false
    {
        /** @var string $strtotime */
        $strtotime = $mobileLiturgicalEvent->strtotime;

        if (preg_match('/(before|after)/', $strtotime)) {
            // Example: "wednesday after March 12" for the Miracle of the Holy Eucharist in Amsterdam
            $match = preg_split('/(before|after)/', $strtotime, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (false === $match || count($match) !== 3) {
                $this->message(MessageKind::DATA_ISSUE, eventKeys: [$mobileLiturgicalEvent->event_key], text: sprintf(
                    /**translators: Do not translate 'strtotime'. 1. The value of the 'strtotime' property, 2. The result of preg_split */
                    'Could not interpret the \'strtotime\' property with value %1$s into a timestamp. Splitting failed: %2$s',
                    $strtotime,
                    json_encode($match)
                ));
                return false;
            }

            $mobileEventDate = new DateTime($match[2] . ' ' . $this->CalendarParams->Year, new \DateTimeZone('UTC'));
            if ($match[1] === DateRelation::Before->value) {
                $mobileEventDate->modify("previous {$match[0]}");
            } elseif ($match[1] === DateRelation::After->value) {
                $mobileEventDate->modify("next {$match[0]}");
            }
            return $mobileEventDate;
        } else {
            // Example: "fourth thursday of November" (for Thanksgiving in the United States)
            return new DateTime($strtotime . ' ' . $this->CalendarParams->Year, new \DateTimeZone('UTC'));
        }
    }

    /**
     * Interpret the 'strtotime' property of a mobile liturgical event into a date.
     *
     * The 'strtotime' property can be either an object or a string.
     * If it is an object, it must have the following properties:
     *  - day_of_the_week (e.g. 'monday', 'tuesday', etc.)
     *  - relative_time (either 'before' or 'after')
     *  - event_key (the key of the liturgical event that this mobile liturgical event is relative to)
     * If it is a string, it must be a string that can be interpreted by PHP's strtotime function.
     * If the string contains the word 'before' or 'after', it will be interpreted as being relative to
     * another liturgical event. If it does not contain either of these words, it will be interpreted as an
     * absolute date.
     *
     * If the 'strtotime' property is invalid, an error message will be added to the Messages array and false will be returned.
     *
     * @param LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewMobile $liturgicalEvent An item from a collection of liturgical events, containing data for the mobile liturgical event from the JSON file
     * @return DateTime|false The date of the mobile liturgical event, or false if there was an error
     */
    private function interpretStrtotime(LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewMobile $liturgicalEvent): DateTime|false
    {
        if ($liturgicalEvent->strtotime instanceof RelativeLiturgicalDate) {
            return $this->handleMobileEventRelativeToLiturgicalEvent($liturgicalEvent);
        } elseif (gettype($liturgicalEvent->strtotime) === 'string') {
            try {
                return $this->handleMobileEventRelativeToCalendarDate($liturgicalEvent);
            } catch (\DateMalformedStringException) {
                $this->message(MessageKind::DATA_ISSUE, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                    /**translators: Do not translate 'strtotime'! 1. Name of the mobile liturgical event being created, 2. Value of the 'strtotime' property */
                    _('Cannot create mobile liturgical event \'%1$s\': the \'strtotime\' property with value \'%2$s\' is not a valid date expression.'),
                    $liturgicalEvent->name,
                    $liturgicalEvent->strtotime
                ));
                return false;
            }
        } else {
            $this->message(MessageKind::DATA_ISSUE, eventKeys: [$liturgicalEvent->event_key], text: sprintf(
                /**translators: Do not translate 'strtotime'! 1. Name of the mobile liturgical event being created */
                _('Cannot create mobile liturgical event \'%1$s\': \'strtotime\' property must be either an object or a string, instead it is of type \'%2$s\'.'),
                $liturgicalEvent->name,
                gettype($liturgicalEvent->strtotime)
            ));
            return false;
        }
    }

    /**
     * Applies the celebrations of a diocese to the calendar of its nation.
     *
     * Each row applies to the requested year if its `since_year` and `until_year` allow it (a missing, null or zero value
     * does not restrict it). A mobile row is dated by interpretStrtotime(), a fixed row by its day and month. The
     * celebration is keyed `{diocese_id}_{event_key}` and named "[ Diocese ] name", so that it stands apart from the
     * celebrations of the nation and of the General Roman Calendar. The rows are copied before they are dated and named:
     * a liturgical year applies them once for each of its two civil years.
     *
     * How a celebration meets the others of its day depends on the mode ({@see DiocesanLayerMode}):
     *  - `SETTLED` (the diocese is requested on its own): the rows are created like the rows of a nation, and once they
     *    are all applied every day they touched is settled by the Table of Liturgical Days ({@see self::settleTouchedDays()});
     *    see {@see self::createSettledDiocesanLiturgicalEvent()}.
     *  - `BESIDE` (the diocese is one member of a group): the celebrations are shown beside the others and displace
     *    nothing; see {@see self::addDiocesanLiturgicalEventBeside()}.
     *
     * A `makePatron` row names a celebration that already exists its patronal celebration: the same celebration is not a
     * conflict. `SETTLED` renames (and regrades) the existing celebration ({@see self::makeSettledDiocesanPatron()});
     * `BESIDE` shows the patronal celebration beside it ({@see self::addDiocesanPatronBeside()}).
     *
     * A `setProperty` row with `property: grade` changes the grade of a celebration that is not a patron of the diocese,
     * such as a memorial raised or lowered (#1256). `SETTLED` regrades the celebration and settles its day
     * ({@see self::setSettledDiocesanGrade()}); `BESIDE` shows a raised celebration beside the one it names, and a lowered
     * one not at all ({@see self::addDiocesanGradeBeside()}). Any other `setProperty` row is not supported for Roman rite
     * dioceses.
     *
     * @param DiocesanData $data The calendar data of the diocese.
     * @param string $dioceseId The id of the diocese, which prefixes the keys of its celebrations.
     * @param string $dioceseName The name of the diocese, which labels its celebrations.
     * @param DiocesanLayerMode $mode Whether the celebrations are settled with the others, or shown beside them.
     */
    private function applyDiocesanCalendar(DiocesanData $data, string $dioceseId, string $dioceseName, DiocesanLayerMode $mode): void
    {
        if ($mode === DiocesanLayerMode::SETTLED) {
            // The days and celebrations of the national layer were settled with it: only the diocese's are settled now
            $this->touchedDays             = [];
            $this->memorialCoincidenceKeys = [];
            $this->memorialRefusals        = [];
            $this->properKeys              = [];
            $this->properOrigins           = [];
        }

        foreach ($data->litcal as $litCalItem) {
            if (
                $litCalItem->liturgical_event instanceof DiocesanLitCalItemSetPropertyName
                || $litCalItem->liturgical_event instanceof DiocesanLitCalItemSetPropertyCommon
            ) {
                throw new InternalServerErrorException(
                    'The `setProperty` action is supported for Roman rite diocesan calendars only with `property: grade`; the name and the common are scoped to the Ambrosian overlay. Offending event key: '
                    . $litCalItem->liturgical_event->event_key
                );
            }

            // If sinceYear is undefined or null or empty, let's go ahead and create the event in any case.
            // Creation will be restricted only if explicitly defined by the sinceYear property.
            if (
                false === (
                    $litCalItem->metadata->since_year === null
                    || $litCalItem->metadata->since_year === 0
                    || $this->CalendarParams->Year >= $litCalItem->metadata->since_year
                )
                ||
                false === (
                    $litCalItem->metadata->until_year === null
                    || $litCalItem->metadata->until_year === 0
                    // until_year is exclusive, as in every layer: the row no longer applies from that year
                    || $this->CalendarParams->Year < $litCalItem->metadata->until_year
                )
            ) {
                continue;
            }
            if ($mode === DiocesanLayerMode::SETTLED) {
                $keys  = [$litCalItem->liturgical_event->event_key, $dioceseId . '_' . $litCalItem->liturgical_event->event_key];
                $apply = $this->settledDiocesanPropertyRow($litCalItem, $dioceseName);
                if (null !== $apply && $this->holdRowForRefusal($keys, $apply)) {
                    continue;
                }
                $this->dropMemorialRefusals(...$keys);
            }

            if ($litCalItem->liturgical_event instanceof DiocesanLitCalItemMakePatron) {
                if ($mode === DiocesanLayerMode::SETTLED) {
                    $this->makeSettledDiocesanPatron($litCalItem->liturgical_event, $dioceseName);
                } else {
                    $this->addDiocesanPatronBeside($litCalItem->liturgical_event, $dioceseId, $dioceseName);
                }
                continue;
            }

            if ($litCalItem->liturgical_event instanceof DiocesanLitCalItemSetPropertyGrade) {
                if ($mode === DiocesanLayerMode::SETTLED) {
                    /** @var DiocesanLitCalItemSetPropertyGradeMetadata $gradeMetadata */
                    $gradeMetadata = $litCalItem->metadata;
                    $this->setSettledDiocesanGrade($litCalItem->liturgical_event, $gradeMetadata, $dioceseName);
                } else {
                    $this->addDiocesanGradeBeside($litCalItem->liturgical_event, $dioceseId, $dioceseName);
                }
                continue;
            }

            // A copy, dated and named for this year only: a liturgical year applies the rows once for each civil year
            $liturgicalEvent = clone $litCalItem->liturgical_event;
            if ($liturgicalEvent instanceof DiocesanLitCalItemCreateNewMobile) {
                $currentLitEventDate = $this->interpretStrtotime($liturgicalEvent);
            } else {
                $currentLitEventDate = DateTime::fromFormat($liturgicalEvent->day . '-' . $liturgicalEvent->month . '-' . $this->CalendarParams->Year);

                /**
                // Apply conditional rules if they exist
                if (!empty($liturgicalEvent->rules)) {
                    $currentLitEventDate = $this->applyConditionalRules($currentLitEventDate, $liturgicalEvent->rules, $liturgicalEvent->event_key);
                }
                **/
            }
            // When the date is false, interpretStrtotime() has already added a message that explains why.
            if ($currentLitEventDate === false) {
                continue;
            }
            $liturgicalEvent->setDate($currentLitEventDate);

            if ($mode === DiocesanLayerMode::SETTLED) {
                $this->createSettledDiocesanLiturgicalEvent($liturgicalEvent, $dioceseId, $dioceseName);
            } else {
                $this->addDiocesanLiturgicalEventBeside($liturgicalEvent, $dioceseId, $dioceseName);
            }
        }

        if ($mode === DiocesanLayerMode::SETTLED) {
            // Once every row is applied, each day they touched follows the Table of Liturgical Days, as for a nation
            $this->applyRowsTheirDaysNowAdmit($this->reduceCoincidingObligatoryMemorials());
            $this->restorePrivilegedWeekdays();
            $this->settleTouchedDays();
            $this->recalculateWeekdaysAfterSettling();
            // A Saturday memorial a row lowered leaves the day free for the Saturday memorial of Our Lady, which was
            // calculated before this layer, while the day still had its memorial
            $this->calculateSaturdayMemorialBVM(onlyMissing: true);
        }
    }

    /**
     * The row of a settled diocesan layer that only makes a celebration patron or changes its grade, as a closure that
     * applies it, so that it may wait with the refusal of the celebration ({@see self::holdRowForRefusal()}).
     *
     * @param DiocesanLitCalItem $litCalItem The row.
     * @param string $dioceseName The name of the diocese.
     * @return ?\Closure():void The closure, or null for a row of another kind.
     */
    private function settledDiocesanPropertyRow(DiocesanLitCalItem $litCalItem, string $dioceseName): ?\Closure
    {
        $liturgicalEvent = $litCalItem->liturgical_event;
        if ($liturgicalEvent instanceof DiocesanLitCalItemMakePatron) {
            return fn () => $this->makeSettledDiocesanPatron($liturgicalEvent, $dioceseName);
        }
        if ($liturgicalEvent instanceof DiocesanLitCalItemSetPropertyGrade) {
            /** @var DiocesanLitCalItemSetPropertyGradeMetadata $gradeMetadata */
            $gradeMetadata = $litCalItem->metadata;
            return fn () => $this->setSettledDiocesanGrade($liturgicalEvent, $gradeMetadata, $dioceseName);
        }
        return null;
    }

    /**
     * Creates a celebration of a diocese requested on its own, as a row of a nation is created
     * ({@see self::createNewRegionalOrNationalLiturgicalEvent()}), and records its day to be settled.
     *
     * - A celebration that its day does not admit (a memorial on a Feast, a Feast on a Solemnity) is not added, with a
     *   message; one kept only where it applies is always added, and displaces nothing.
     * - A Feast that meets another Feast is not added; two obligatory memorials are both reduced to optional memorials.
     * - A Solemnity on a Sunday of Advent, Lent or Easter is transferred as its nation transfers its own (General Norms
     *   for the Liturgical Year and the Calendar, n. 5). A Solemnity that cannot be transferred so, or meets another
     *   Solemnity, is kept beside it with a note: dropping the principal patron of a diocese would be worse.
     * - A Feast on a Sunday of Ordinary Time or Christmas Time is omitted, a Solemnity replaces it, and memorials and
     *   weekdays give way, when the day is settled.
     *
     * @param DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent The row, a copy, dated.
     * @param string $dioceseId The id of the diocese.
     * @param string $dioceseName The name of the diocese.
     */
    private function createSettledDiocesanLiturgicalEvent(
        DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent,
        string $dioceseId,
        string $dioceseName
    ): void {
        $pristine    = clone $liturgicalEvent;
        $messageMark = count($this->Messages);
        $sourceKey   = $liturgicalEvent->event_key;
        $plainName   = $liturgicalEvent->name;
        $key         = $dioceseId . '_' . $sourceKey;
        $liturgicalEvent->setKey($key);
        $liturgicalEvent->name = '[ ' . $dioceseName . ' ] ' . $plainName;

        $this->properKeys[$key] = true;
        $this->touchDay($liturgicalEvent->date);

        if (false === $this->liturgicalEventCanBeCreated($liturgicalEvent)) {
            $coincidingEvent = $this->Cal->determineSundaySolemnityOrFeast($liturgicalEvent->date, $key);
            $this->message(MessageKind::SUPPRESSED, date: $liturgicalEvent->date, eventKeys: [$key, $coincidingEvent->event->event_key], text: $dioceseId . ': ' . sprintf(
                /**translators: 1: LiturgicalEvent grade, 2: LiturgicalEvent name, 3: Name of the diocese, 4: LiturgicalEvent date, 5: Grade of the coinciding liturgical event, 6: Coinciding liturgical event name, 7: Requested calendar year */
                _('The %1$s \'%2$s\', proper to the calendar of the %3$s and usually celebrated on %4$s, is suppressed by the %5$s %6$s in the year %7$d.'),
                $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $plainName . '</i>',
                $dioceseName,
                '<b>' . $this->localeDateFormatter->formatLocalizedDate($liturgicalEvent->date) . '</b>',
                $coincidingEvent->grade_lcl,
                '<i>' . $coincidingEvent->event->name . '</i>',
                $this->CalendarParams->Year
            ));
            // Its date was worked out before, and the copy applied again keeps it
            if ($liturgicalEvent->grade === LitGrade::MEMORIAL_OPT) {
                $this->recordMemorialRefusal(
                    $key,
                    $liturgicalEvent->date,
                    $messageMark,
                    fn (): bool => $this->liturgicalEventCanBeCreated($liturgicalEvent),
                    fn () => $this->createSettledDiocesanLiturgicalEvent(clone $pristine, $dioceseId, $dioceseName)
                );
            }
            return;
        }

        $doesNotCoincide = $this->liturgicalEventDoesNotCoincide($liturgicalEvent);
        if (false === $doesNotCoincide && $liturgicalEvent->grade === LitGrade::SOLEMNITY) {
            // The same Solemnity on its own day is not a conflict
            if ($sourceKey !== $this->Cal->solemnityKeyFromDate($liturgicalEvent->date)) {
                if ($this->transferProperSolemnityFromASunday($liturgicalEvent)) {
                    // The day it is transferred to is settled like any other day a row touches
                    $this->touchDay($liturgicalEvent->date);
                } else {
                    $this->addDiocesanSolemnityCoincidenceMessage($key, $liturgicalEvent->date, $plainName, $dioceseId, $dioceseName);
                }
            }
            $doesNotCoincide = true;
        }

        if ($doesNotCoincide) {
            $this->suppressFeastsOutrankedByNewCelebration($liturgicalEvent);
            // A row creating the celebration again replaces it: the rank it had on its first day is forgotten
            $this->Cal->forgetRankOfLiturgicalEvent($key);
            $this->Cal->addLiturgicalEvent($key, LiturgicalEvent::fromObject($liturgicalEvent));
        } elseif ($liturgicalEvent->grade === LitGrade::MEMORIAL) {
            // Two coinciding memorials are both kept, and reduced to optional memorials once every row of the diocese is
            // applied, if a later row has not separated them by then (#1304)
            $this->Cal->forgetRankOfLiturgicalEvent($key);
            $this->Cal->addLiturgicalEvent($key, LiturgicalEvent::fromObject($liturgicalEvent));
            $this->memorialCoincidenceKeys[$key] = true;
        } else {
            $this->handleLiturgicalEventCreationWithCoincidence($liturgicalEvent, $dioceseId);
            $this->reportLiturgicalEventNotAdded($liturgicalEvent, $this->localeDateFormatter->formatLocalizedDate($liturgicalEvent->date));
            return;
        }

        // A memorial that falls on a privileged weekday is reduced to a commemoration
        $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($key);
    }

    /**
     * Adds a celebration of a diocese that is one member of a group beside the celebrations of its day, displacing
     * nothing.
     *
     *  - A Solemnity is always added; if it meets a different Sunday or Solemnity, a message says so.
     *  - A Feast, a memorial or an optional memorial is added unless its day is a Sunday or a Solemnity, in which case
     *    a message says it is suppressed.
     *
     * @param DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent The row, a copy, dated.
     * @param string $dioceseId The id of the diocese.
     * @param string $dioceseName The name of the diocese.
     */
    private function addDiocesanLiturgicalEventBeside(
        DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $liturgicalEvent,
        string $dioceseId,
        string $dioceseName
    ): void {
        $currentLitEventDate = $liturgicalEvent->date;
        if ($liturgicalEvent->grade->value > LitGrade::FEAST->value) {
            if ($this->Cal->hasRankAtLeast($currentLitEventDate, LitGrade::SOLEMNITY) && $liturgicalEvent->event_key !== $this->Cal->solemnityKeyFromDate($currentLitEventDate)) {
                // There seems to be a coincidence with a different Solemnity on the same day!
                $this->addDiocesanSolemnityCoincidenceMessage($dioceseId . '_' . $liturgicalEvent->event_key, $currentLitEventDate, $liturgicalEvent->name, $dioceseId, $dioceseName);
            }
            $liturgicalEvent->name = '[ ' . $dioceseName . ' ] ' . $liturgicalEvent->name;
            $this->addGroupMemberEvent($dioceseId . '_' . $liturgicalEvent->event_key, LiturgicalEvent::fromObject($liturgicalEvent));
        } elseif ($liturgicalEvent->grade->value <= LitGrade::FEAST->value && !$this->Cal->hasRankAtLeast($currentLitEventDate, LitGrade::SOLEMNITY) && $this->Cal->dateIsNotSunday($currentLitEventDate)) {
            $liturgicalEvent->name = '[ ' . $dioceseName . ' ] ' . $liturgicalEvent->name;
            $this->addGroupMemberEvent($dioceseId . '_' . $liturgicalEvent->event_key, LiturgicalEvent::fromObject($liturgicalEvent));
        } else {
            $coincidingEvent = $this->Cal->determineSundaySolemnityOrFeast($currentLitEventDate, $liturgicalEvent->event_key);
            $this->message(MessageKind::SUPPRESSED, date: $currentLitEventDate, eventKeys: [$dioceseId . '_' . $liturgicalEvent->event_key, $coincidingEvent->event->event_key], text: $dioceseId . ': ' . sprintf(
                /**translators: 1: LiturgicalEvent grade, 2: LiturgicalEvent name, 3: Name of the diocese, 4: LiturgicalEvent date, 5: Grade of the coinciding liturgical event, 6: Coinciding liturgical event name, 7: Requested calendar year */
                _('The %1$s \'%2$s\', proper to the calendar of the %3$s and usually celebrated on %4$s, is suppressed by the %5$s %6$s in the year %7$d.'),
                $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $liturgicalEvent->name . '</i>',
                $dioceseName,
                '<b>' . $this->localeDateFormatter->formatLocalizedDate($currentLitEventDate) . '</b>',
                $coincidingEvent->grade_lcl,
                '<i>' . $coincidingEvent->event->name . '</i>',
                $this->CalendarParams->Year
            ));
        }
    }

    /**
     * Changes the grade of a celebration for a diocese requested on its own, with a message dated on its day, and records
     * the day to be settled, as a nation's grade row does ({@see self::applyNationalSetProperty()}): a lowered celebration
     * may give back its day's Sunday or weekday. A celebration that already has the grade is left as it is, with a
     * message; one that is not in the calendar this year is reported.
     *
     * @param DiocesanLitCalItemSetPropertyGrade $row The row.
     * @param DiocesanLitCalItemSetPropertyGradeMetadata $metadata The row's metadata.
     * @param string $dioceseName The name of the diocese.
     */
    private function setSettledDiocesanGrade(DiocesanLitCalItemSetPropertyGrade $row, DiocesanLitCalItemSetPropertyGradeMetadata $metadata, string $dioceseName): void
    {
        $key      = $row->event_key;
        $existing = $this->Cal->getLiturgicalEvent($key);
        if (null === $existing) {
            // A celebration superseded on its day is not kept that year: the message is about that day, so it is dated,
            // and cropped with the day when a liturgical year leaves it out
            $suppressedEvent = $this->Cal->getSuppressedEventByKey($key);
            $suppressed      = null !== $suppressedEvent
                ? ['date' => $suppressedEvent->date, 'name' => $suppressedEvent->name]
                : $this->supersededDecreeEvents[$key] ?? null;
            if (null !== $suppressed) {
                $this->message(MessageKind::NOT_APPLIED, date: $suppressed['date'], eventKeys: [$key], text: sprintf(
                    /**translators:
                     * 1. Name of the liturgical event
                     * 2. New liturgical grade
                     * 3. Name of the diocese
                     * 4. Year from which the grade has been changed
                     * 5. Requested calendar year
                     */
                    _('The grade of the celebration \'%1$s\' has been changed to \'%2$s\' in the calendar of the %3$s since the year %4$d, but the celebration is superseded on its day in the year %5$d.'),
                    $suppressed['name'],
                    $row->grade->i18n($this->CalendarParams->Locale, false),
                    $dioceseName,
                    $metadata->since_year,
                    $this->CalendarParams->Year
                ));
                return;
            }
            $this->message(MessageKind::NOT_APPLIED, eventKeys: [$key], text: sprintf(
                /**translators:
                 * 1. Event key of the liturgical event
                 * 2. New liturgical grade
                 * 3. Name of the diocese
                 * 4. Year from which the grade has been changed
                 * 5. Requested calendar year
                 */
                _('The grade of the celebration \'%1$s\' has been changed to \'%2$s\' in the calendar of the %3$s since the year %4$d, but could not be applied to the year %5$d because the celebration was not found.'),
                $key,
                $row->grade->i18n($this->CalendarParams->Locale, false),
                $dioceseName,
                $metadata->since_year,
                $this->CalendarParams->Year
            ));
            return;
        }

        if ($existing->grade === $row->grade) {
            $this->message(MessageKind::DATA_ISSUE, date: $existing->date, eventKeys: [$key], text: sprintf(
                /**translators: 1. Diocese name, 2. Event key, 3. Requested calendar year */
                _('The diocesan calendar of %1$s declared a `setProperty:grade` override for the liturgical event `%2$s` for the year %3$d, but the grade was already set to that value. The override had no effect.'),
                $dioceseName,
                $key,
                $this->CalendarParams->Year
            ));
            return;
        }

        $this->message(MessageKind::GRADE_CHANGED, date: $existing->date, eventKeys: [$key], text: sprintf(
            null === $metadata->decree
                /**translators:
                 * 1. Original liturgical grade
                 * 2. Name of the liturgical event
                 * 3. New liturgical grade
                 * 4. Name of the diocese
                 * 5. Year from which the grade has been changed
                 * 6. Requested calendar year
                 */
                ? _('The grade of the %1$s \'%2$s\' has been changed to \'%3$s\' in the calendar of the %4$s since the year %5$d, applicable to the year %6$d.')
                /**translators:
                 * 1. Original liturgical grade
                 * 2. Name of the liturgical event
                 * 3. New liturgical grade
                 * 4. Name of the diocese
                 * 5. Year from which the grade has been changed
                 * 6. Requested calendar year
                 * 7. Decree of the change, already worded, e.g. "a decree of the local Ordinary (Prot. N. 1/16)"
                 */
                : _('The grade of the %1$s \'%2$s\' has been changed to \'%3$s\' in the calendar of the %4$s since the year %5$d as per %7$s, applicable to the year %6$d.'),
            $existing->grade->i18n($this->CalendarParams->Locale, false),
            $existing->name,
            $row->grade->i18n($this->CalendarParams->Locale, false),
            $dioceseName,
            $metadata->since_year,
            $this->CalendarParams->Year,
            $metadata->decree?->citation() ?? ''
        ));
        $this->Cal->setProperty($key, 'grade', $row->grade);
        $this->properKeys[$key] = true;
        $this->touchDay($existing->date);
        $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($key);
        if ($row->grade->value < LitGrade::FEAST->value) {
            $this->restoreSettledAwayMemorials($key);
        }
        $this->memorialCoincidenceKeys[$key] = true;
    }

    /**
     * Once every row of a layer is applied, reduces each celebration that its grade rows left an obligatory memorial, and
     * every other obligatory memorial of its day, to optional memorials, with a message for each, as when a memorial is
     * created on the day of another ({@see self::handleLiturgicalEventCreationWithCoincidence()}): grade rows that raise
     * memorials, or lower a celebration to one, must not leave two obligatory memorials on one day. The day of each is
     * read only now, so that a celebration a later row moves away meets the memorials of its new day, and every
     * obligatory memorial of a day is reduced together, whatever the order of the rows. Memorials kept only where they
     * apply take no part in precedence and keep their grade.
     *
     * @return array<string,string> The days reduced, by `Y-m-d`, each with the key of the memorial the others were reduced with.
     */
    private function reduceCoincidingObligatoryMemorials(): array
    {
        $isObligatory = static fn (LiturgicalEvent $el): bool => LitGrade::MEMORIAL === $el->grade && false === $el->only_where_applicable;
        $reducedDays  = [];
        foreach (array_keys($this->memorialCoincidenceKeys) as $key) {
            $event = $this->Cal->getLiturgicalEvent($key);
            if (null === $event || false === $isObligatory($event) || isset($reducedDays[$event->date->format('Y-m-d')])) {
                continue;
            }
            $coincidingMemorials = array_filter(
                $this->Cal->getCalEventsFromDate($event->date),
                static fn (LiturgicalEvent $el, string $elKey): bool => $elKey !== $key && $isObligatory($el),
                ARRAY_FILTER_USE_BOTH
            );
            if ([] === $coincidingMemorials) {
                continue;
            }
            $reducedDays[$event->date->format('Y-m-d')] = $key;
            $this->Cal->setProperty($key, 'grade', LitGrade::MEMORIAL_OPT);
            foreach ($coincidingMemorials as $coincidingKey => $coinciding) {
                $this->Cal->setProperty($coincidingKey, 'grade', LitGrade::MEMORIAL_OPT);
                $this->message(MessageKind::COINCIDING, date: $event->date, eventKeys: [$key, $coincidingKey], text: sprintf(
                    /**translators:
                     * 1. Name of the first coinciding Memorial
                     * 2. Name of the second coinciding Memorial
                     * 3. Requested calendar year
                     * 4. Source of the information
                     */
                    _('The Memorial \'%1$s\' coincides with another Memorial \'%2$s\' in the year %3$d. They are both reduced in rank to optional memorials.'),
                    $event->name,
                    $coinciding->name,
                    $this->CalendarParams->Year
                ));
            }
        }
        $this->memorialCoincidenceKeys = [];
        return $reducedDays;
    }

    /**
     * Records a row that a day kept off it, with the messages it added since it began to be applied, to be applied again
     * once the memorials of the layers that coincide are reduced, if its day admits it then.
     *
     * @param string $key The key of the celebration the row creates or moves.
     * @param DateTime $date The day the row asks for.
     * @param int $messageMark The number of messages before the row was applied.
     * @param \Closure():bool $admits Whether the day now admits the row.
     * @param \Closure():void $apply Applies the row again.
     * @param ?LiturgicalEvent $restore The celebration the refusal removed from the calendar, if any.
     */
    private function recordMemorialRefusal(string $key, DateTime $date, int $messageMark, \Closure $admits, \Closure $apply, ?LiturgicalEvent $restore = null): void
    {
        $this->memorialRefusals[] = [
            'admits'      => $admits,
            'apply'       => $apply,
            'key'         => $key,
            'date'        => $date->format('Y-m-d'),
            // Whether only obligatory memorials kept the day, whose grades a later row or layer may still lower
            'byMemorials' => LitGrade::MEMORIAL === $this->Cal->highestRankOn($date),
            'messages'    => array_slice($this->Messages, $messageMark),
            'restore'     => $restore,
            'followers'   => []
        ];
    }

    /**
     * Drops the refusals of the celebrations a later row acts on, in the same layer or a later one: that row decides
     * about the celebration, and an earlier row applied again after it would undo what it does.
     *
     * @param string ...$keys The keys the row acts on.
     */
    private function dropMemorialRefusals(string ...$keys): void
    {
        if ($this->memorialRefusals === []) {
            return;
        }
        $dropped                = array_filter($this->memorialRefusals, static fn (array $refusal): bool => in_array($refusal['key'], $keys, true));
        $this->memorialRefusals = array_values(array_diff_key($this->memorialRefusals, $dropped));
        // The rows that waited with a refusal are applied where the row that takes its place is, as they would have been
        foreach ($dropped as $refusal) {
            self::applyFollowers($refusal['followers']);
        }
    }

    /**
     * Holds a row that only changes the grade, the name or the patronage of a celebration that a refusal still keeps out
     * of the calendar, to be applied once the refused row is applied again, or where it would have been if it is not: it
     * would otherwise find no celebration, and take the refusal's place.
     *
     * @param list<string> $keys The keys the row acts on.
     * @param \Closure():void $apply Applies the row.
     * @return bool Whether the row is held.
     */
    private function holdRowForRefusal(array $keys, \Closure $apply): bool
    {
        foreach ($keys as $key) {
            if (null !== $this->Cal->getLiturgicalEvent($key)) {
                return false;
            }
        }
        $index = array_key_last(array_filter($this->memorialRefusals, static fn (array $refusal): bool => in_array($refusal['key'], $keys, true)));
        if (null === $index) {
            return false;
        }
        $this->memorialRefusals[$index]['followers'][] = $apply;
        return true;
    }

    /**
     * @param list<\Closure():void> $followers The rows that waited with a refusal.
     */
    private static function applyFollowers(array $followers): void
    {
        foreach ($followers as $follower) {
            $follower();
        }
    }

    /**
     * Applies again each row that a day kept off it, when that day now admits the row (#1304) and was kept from it by
     * memorials that were then reduced, or by obligatory memorials only, which later rows or layers may have lowered:
     * what the refusal did is undone, its messages are withdrawn, and the row is applied, on the day it asked for, as
     * though it had not been refused. An obligatory memorial it brings to a day whose memorials were reduced is reduced
     * with them, as it would have been had it come before them. A row the day still refuses stays refused.
     *
     * @param array<string,string> $reducedDays The days reduced, by `Y-m-d`, each with the key of the memorial the
     *                                          others were reduced with ({@see self::reduceCoincidingObligatoryMemorials()}).
     */
    private function applyRowsTheirDaysNowAdmit(array $reducedDays): void
    {
        $refusals               = $this->memorialRefusals;
        $this->memorialRefusals = [];
        foreach ($refusals as $refusal) {
            if (( false === isset($reducedDays[$refusal['date']]) && false === $refusal['byMemorials'] ) || false === $refusal['admits']()) {
                self::applyFollowers($refusal['followers']);
                continue;
            }
            $this->withdrawMessages($refusal['messages']);
            if (null !== $refusal['restore']) {
                $this->Cal->forgetSuppressedEvent($refusal['key']);
                $this->Cal->addLiturgicalEvent($refusal['key'], $refusal['restore']);
            }
            $refusal['apply']();
            $this->reduceWithTheReducedMemorials($refusal['key'], $reducedDays);
            self::applyFollowers($refusal['followers']);
        }
        $this->memorialRefusals = [];
    }

    /**
     * Reduces an obligatory memorial that a row applied again brought to a day whose memorials were reduced, with them.
     *
     * @param string $key The key of the celebration.
     * @param array<string,string> $reducedDays The days reduced, by `Y-m-d`, each with the key of the first memorial.
     */
    private function reduceWithTheReducedMemorials(string $key, array $reducedDays): void
    {
        $event = $this->Cal->getLiturgicalEvent($key);
        if (null === $event || LitGrade::MEMORIAL !== $event->grade || $event->only_where_applicable) {
            return;
        }
        $firstKey = $reducedDays[$event->date->format('Y-m-d')] ?? null;
        $first    = null === $firstKey ? null : $this->Cal->getLiturgicalEvent($firstKey);
        if (null === $first) {
            return;
        }
        $this->Cal->setProperty($key, 'grade', LitGrade::MEMORIAL_OPT);
        $this->message(MessageKind::COINCIDING, date: $event->date, eventKeys: [$firstKey, $key], text: sprintf(
            /**translators:
             * 1. Name of the first coinciding Memorial
             * 2. Name of the second coinciding Memorial
             * 3. Requested calendar year
             * 4. Source of the information
             */
            _('The Memorial \'%1$s\' coincides with another Memorial \'%2$s\' in the year %3$d. They are both reduced in rank to optional memorials.'),
            $first->name,
            $event->name,
            $this->CalendarParams->Year
        ));
    }

    /**
     * Gives back the memorials that settling a day removed because of a celebration a diocese has now lowered below a
     * Feast, no longer listed as suppressed, and withdraws the messages that reported their suppression, so that the day
     * is as it would be had the celebration had the lower grade from the start. A celebration lowered to a memorial and
     * a memorial given back beside it are then both reduced to optional memorials
     * ({@see self::reduceCoincidingObligatoryMemorials()}). The diocese's own settling of the day decides about the rest.
     *
     * @param string $byEventKey The key of the lowered celebration.
     */
    private function restoreSettledAwayMemorials(string $byEventKey): void
    {
        foreach ($this->settledAwayMemorials[$byEventKey] ?? [] as $settled) {
            if (null !== $this->Cal->getLiturgicalEvent($settled['key'])) {
                continue;
            }
            $this->Cal->addLiturgicalEvent($settled['key'], $settled['event']);
            if ($this->Cal->isSuppressed($settled['key'])) {
                $this->Cal->reinstateEvent($settled['key']);
            }
            $this->withdrawMessages($settled['messages']);
        }
        unset($this->settledAwayMemorials[$byEventKey]);
    }

    /**
     * Removes messages from the calendar's messages: each the very message given, not another with the same text.
     *
     * @param list<CalendarMessage> $withdrawn The messages to remove.
     */
    private function withdrawMessages(array $withdrawn): void
    {
        foreach ($withdrawn as $message) {
            $index = array_search($message, $this->Messages, true);
            if (is_int($index)) {
                array_splice($this->Messages, $index, 1);
            }
        }
    }

    /**
     * Shows, for a diocese that is one member of a group, a celebration its grade row raises beside the one it names,
     * labelled ({@see self::addDiocesanCelebrationBeside()}). A row that keeps or lowers the grade shows nothing: a group
     * displaces nothing, and the celebration of the calendar is already there.
     *
     * @param DiocesanLitCalItemSetPropertyGrade $row The row.
     * @param string $dioceseId The id of the diocese.
     * @param string $dioceseName The name of the diocese.
     */
    private function addDiocesanGradeBeside(DiocesanLitCalItemSetPropertyGrade $row, string $dioceseId, string $dioceseName): void
    {
        $named = $this->Cal->getLiturgicalEvent($row->event_key) ?? $this->Cal->getSuppressedEventByKey($row->event_key);
        if (null === $named || $row->grade->value <= $named->grade->value) {
            return;
        }
        $this->addDiocesanCelebrationBeside($row->event_key, $named, $named->name, $row->grade, $dioceseId, $dioceseName);
    }

    /**
     * Makes a celebration that already exists the patronal celebration of a diocese requested on its own, as a nation's
     * `makePatron` row does ({@see self::handleNationalCalendarEvents()}): the celebration takes the diocese's name for
     * it and, if the row ranks it differently, the row's grade, and its day is settled with the others the diocese
     * touched. A celebration suppressed this year is reinstated when a patron of its grade may be
     * ({@see self::handleMissingPatronEvent()}).
     *
     * @param DiocesanLitCalItemMakePatron $patron The row, named from the diocese's translations.
     * @param string $dioceseName The name of the diocese.
     */
    private function makeSettledDiocesanPatron(DiocesanLitCalItemMakePatron $patron, string $dioceseName): void
    {
        $key      = $patron->event_key;
        $existing = $this->Cal->getLiturgicalEvent($key);
        if (null !== $existing) {
            $this->touchDay($existing->date);
            $grade = $this->patronGrade($key, $patron->grade, $existing, $patron->hasOwnName() ? $patron->name : $existing->name, $dioceseName);
            if ($existing->grade !== $grade) {
                $this->Cal->setProperty($key, 'grade', $grade);
                $this->properKeys[$key] = true;
            }
            if ($patron->hasOwnName()) {
                $this->Cal->setProperty($key, 'name', $patron->name);
            }
            $this->reduceRegionalOrNationalMemorialInAdventLentToCommemoration($key);
            return;
        }

        $suppressedGrade = $this->Cal->getSuppressedEventByKey($key)?->grade;
        $this->handleMissingPatronEvent($patron, $dioceseName);
        $reinstated = $this->Cal->getLiturgicalEvent($key);
        if (null !== $reinstated) {
            $this->touchDay($reinstated->date);
            if ($suppressedGrade !== $reinstated->grade) {
                $this->properKeys[$key] = true;
            }
        }
    }

    /**
     * Shows the patronal celebration of a diocese that is one member of a group beside the celebration it names, which
     * keeps its own name and grade: a group displaces nothing. The patronal celebration has the day, colour and common
     * of the celebration it names, the row's grade, the key `{diocese_id}_{event_key}` and the name "[ Diocese ] " +
     * the diocese's name for it; it is admitted beside the others as any other row of a member is
     * ({@see self::addDiocesanLiturgicalEventBeside()}). The same celebration is not a conflict, so a patronal
     * Solemnity on the Solemnity it names carries no note.
     *
     * A celebration that is neither in the calendar nor suppressed this year has nothing to be shown beside.
     *
     * @param DiocesanLitCalItemMakePatron $patron The row, named from the diocese's translations.
     * @param string $dioceseId The id of the diocese.
     * @param string $dioceseName The name of the diocese.
     */
    private function addDiocesanPatronBeside(DiocesanLitCalItemMakePatron $patron, string $dioceseId, string $dioceseName): void
    {
        $named = $this->Cal->getLiturgicalEvent($patron->event_key) ?? $this->Cal->getSuppressedEventByKey($patron->event_key);
        if (null === $named) {
            return;
        }

        $date = clone $named->date;
        $name = $patron->hasOwnName() ? $patron->name : $named->name;
        // A patronage never lowers a celebration (#1256): the patronal celebration has at least the grade of the one it names
        $grade = $this->patronGrade($patron->event_key, $patron->grade, $named, $name, $dioceseName);
        $this->addDiocesanCelebrationBeside($patron->event_key, $named, $name, $grade, $dioceseId, $dioceseName);
    }

    /**
     * Shows a celebration of a diocese that is one member of a group beside the celebration of the calendar it names,
     * which keeps its own name and grade: a group displaces nothing. The diocese's celebration has the day, colour and
     * common of the one it names, the given grade, the key `{diocese_id}_{event_key}` and the name "[ Diocese ] " + its
     * name; it is admitted beside the others as any other row of a member is ({@see self::addDiocesanLiturgicalEventBeside()}).
     *
     * @param string $eventKey The key of the celebration named.
     * @param LiturgicalEvent $named The celebration named, in the calendar or suppressed this year.
     * @param string $name The diocese's name for it.
     * @param LitGrade $grade The diocese's grade for it.
     * @param string $dioceseId The id of the diocese.
     * @param string $dioceseName The name of the diocese.
     */
    private function addDiocesanCelebrationBeside(string $eventKey, LiturgicalEvent $named, string $name, LitGrade $grade, string $dioceseId, string $dioceseName): void
    {
        $date = clone $named->date;
        if ($grade->value > LitGrade::FEAST->value) {
            $admitted = true;
            if ($this->Cal->hasRankAtLeast($date, LitGrade::SOLEMNITY) && $eventKey !== $this->Cal->solemnityKeyFromDate($date)) {
                $this->addDiocesanSolemnityCoincidenceMessage($dioceseId . '_' . $eventKey, $date, $name, $dioceseId, $dioceseName);
            }
        } else {
            $admitted = false === $this->Cal->hasRankAtLeast($date, LitGrade::SOLEMNITY) && $this->Cal->dateIsNotSunday($date);
        }

        if (false === $admitted) {
            $coincidingEvent = $this->Cal->determineSundaySolemnityOrFeast($date, $eventKey);
            $this->message(MessageKind::SUPPRESSED, date: $date, eventKeys: [$dioceseId . '_' . $eventKey, $coincidingEvent->event->event_key], text: $dioceseId . ': ' . sprintf(
                /**translators: 1: LiturgicalEvent grade, 2: LiturgicalEvent name, 3: Name of the diocese, 4: LiturgicalEvent date, 5: Grade of the coinciding liturgical event, 6: Coinciding liturgical event name, 7: Requested calendar year */
                _('The %1$s \'%2$s\', proper to the calendar of the %3$s and usually celebrated on %4$s, is suppressed by the %5$s %6$s in the year %7$d.'),
                $grade->i18n($this->CalendarParams->Locale, false),
                '<i>' . $name . '</i>',
                $dioceseName,
                '<b>' . $this->localeDateFormatter->formatLocalizedDate($date) . '</b>',
                $coincidingEvent->grade_lcl,
                '<i>' . $coincidingEvent->event->name . '</i>',
                $this->CalendarParams->Year
            ));
            return;
        }

        $this->addGroupMemberEvent(
            $dioceseId . '_' . $eventKey,
            new LiturgicalEvent(
                '[ ' . $dioceseName . ' ] ' . $name,
                $date,
                $named->color,
                $named->type,
                $grade,
                $named->common
            )
        );
    }

    /**
     * Adds a celebration of a member of the requested group beside the others. It takes no part in precedence
     * ({@see LiturgicalEvent::$beside_group_member}): every member is admitted against the national calendar alone,
     * whatever the members listed before it added, and no national celebration or Vigil Mass gives way to it.
     *
     * @param string $key The key, `{diocese_id}_{event_key}`.
     * @param LiturgicalEvent $event The labelled celebration.
     */
    private function addGroupMemberEvent(string $key, LiturgicalEvent $event): void
    {
        $event->beside_group_member = true;
        $this->Cal->addLiturgicalEvent($key, $event);
    }

    /**
     * Adds the note, about its day, that a diocesan Solemnity meets a different Sunday or Solemnity, beside which it
     * is kept.
     *
     * @param DateTime $date The day of the diocesan Solemnity.
     * @param string $name The name of the diocesan Solemnity, without the label of the diocese.
     * @param string $dioceseId The id of the diocese.
     * @param string $dioceseName The name of the diocese.
     */
    private function addDiocesanSolemnityCoincidenceMessage(string $eventKey, DateTime $date, string $name, string $dioceseId, string $dioceseName): void
    {
        $coincidingSolemnity = $this->Cal->solemnityFromDate($date);
        if (null === $coincidingSolemnity) {
            throw new ServiceUnavailableException('You tell me there\'s a solemnity on ' . $date->format('Y-m-d') . ', but alas, no solemnity to be found! “What we see is merely a shadow of what is hidden.” (Plato, The Republic)');
        }
        $message = '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> '
            . $dioceseId . ': '
            . sprintf(
                /**translators: 1: LiturgicalEvent name, 2: Name of the diocese, 3: LiturgicalEvent date, 4: Coinciding liturgical event name, 5: Requested calendar year */
                _('The Solemnity \'%1$s\', proper to the calendar of the %2$s and usually celebrated on %3$s, coincides with the Sunday or Solemnity \'%4$s\' in the year %5$d! Does something need to be done about this?'),
                '<i>' . $name . '</i>',
                $dioceseName,
                '<b>' . $this->localeDateFormatter->formatLocalizedDate($date) . '</b>',
                '<i>' . $coincidingSolemnity->name . '</i>',
                $this->CalendarParams->Year
            );
        // About its day, so that it is dropped with a day outside the liturgical year ({@see self::cropDatedMessages()})
        $this->message(MessageKind::COINCIDING, date: $date, eventKeys: [$eventKey, $coincidingSolemnity->event_key], text: $message);
    }

    /**
     * Returns the latest release information from the Liturgical Calendar API
     * on Github. The response is cached under the versioned engine cache dir, so
     * it is refreshed whenever the API version or source-data hash changes.
     *
     * If the cache file does not exist, it will make a GET request to the Github
     * API to retrieve the latest release. The response is then cached to the
     * file.
     *
     * @return GitHubReleaseInfoSuccess|GitHubReleaseInfoError containing the status of the operation and either the
     *         Github API response or an error message.
     */
    private function getGithubReleaseInfo(): \stdClass
    {
        $returnObj          = new \stdClass();
        $ghReleaseCacheFile = $this->CachePath . 'GHRelease.json';

        $cachedRelease = null;
        if (file_exists($ghReleaseCacheFile)) {
            try {
                $cachedRelease = Utilities::jsonFileToObject($ghReleaseCacheFile);
            } catch (ServiceUnavailableException $e) {
                // Deleted between the check and the read (the daily engine-cache-prune job): a cache miss, so fall
                // through and fetch it again. A file that is still there but cannot be read is reported as the
                // non-essential lookup failure it is, so resolveIcalReleaseObject() applies its fallback.
                clearstatcache(true, $ghReleaseCacheFile);
                if (file_exists($ghReleaseCacheFile)) {
                    /** @var GitHubReleaseInfoError $returnObj */
                    $returnObj->status  = 'error';
                    $returnObj->message = $e->getMessage();

                    return $returnObj;
                }
            }
        }

        if (null !== $cachedRelease) {
            /** @var GitHubReleaseInfoSuccess $returnObj */
            $returnObj->status = 'success';
            $returnObj->obj    = $cachedRelease;
        } else {
            // We try to cache the GitHub Release, even for localhost development,
            // to avoid sending too many requests. Caching is a non-essential
            // optimization, though: if the cache directory cannot be created
            // (e.g. a read-only deployment) we must still fetch and return the
            // release info rather than 503 the whole ICS response.
            $cacheAvailable = $this->cacheDirectoryIsAvailable();

            $GithubReleasesAPI = 'https://api.github.com/repos/Liturgical-Calendar/LiturgicalCalendarAPI/releases/latest';

            $client = new Client([
                'base_uri'        => 'https://api.github.com',
                'headers'         => [
                    'Accept'               => 'application/vnd.github+json',
                    'User-Agent'           => 'LiturgicalCalendar', // required by GitHub
                    'X-GitHub-Api-Version' => '2022-11-28',
                ],
                'timeout'         => 5.0,   // total request timeout
                'connect_timeout' => 2.0,   // TCP connect timeout
            ]);

            try {
                $response             = $client->get($GithubReleasesAPI);
                $ghCurrentReleaseInfo = $response->getBody()->getContents();
                $GitHubReleasesObj    = json_decode($ghCurrentReleaseInfo);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    /** @var GitHubReleaseInfoError $returnObj */
                    $returnObj->status  = 'error';
                    $returnObj->message = json_last_error_msg();
                } else {
                    /** @var \stdClass $GitHubReleasesObj */
                    /** @var GitHubReleaseInfoSuccess $returnObj */
                    $returnObj->status    = 'success';
                    $returnObj->obj       = $GitHubReleasesObj;
                    $GitHubReleaseEncoded = json_encode($GitHubReleasesObj, JSON_PRETTY_PRINT);
                    if (false === $GitHubReleaseEncoded) {
                        throw new \Exception('Could not re-encode JSON object');
                    }
                    // Only attempt the write when the cache directory is available;
                    // we still have the data in memory regardless, so ICS output
                    // succeeds even when caching is impossible. The unavailable
                    // case is already logged by cacheDirectoryIsAvailable(), so we
                    // only warn here when an available directory unexpectedly
                    // rejects the write (e.g. a race or disk error).
                    if ($cacheAvailable && false === EngineCache::writeAtomic($ghReleaseCacheFile, $GitHubReleaseEncoded)) {
                        $logger = LoggerFactory::create('calendar', null, 30, false, true, false);
                        $logger->warning('Could not write GitHub release cache file', [
                            'cache_file' => $ghReleaseCacheFile
                        ]);
                    }
                }
            } catch (GuzzleException $e) {
                /** @var GitHubReleaseInfoError $returnObj */
                $returnObj->status  = 'error';
                $returnObj->message = $e->getMessage();
            }
        }

        return $returnObj;
    }


    /**
     * Resolve the GitHub release object whose `published_at` becomes each ICS
     * VEVENT's CREATED timestamp.
     *
     * The release lookup is non-essential metadata: when it failed (GitHub
     * unreachable or rate-limited with HTTP 403), it must not take the whole
     * calendar down with a 503. Return null and log a warning; {@see self::produceIcal()} decides
     * what an unknown release means for each field.
     *
     * @param GitHubReleaseInfoSuccess|GitHubReleaseInfoError $infoObj result of {@see self::getGithubReleaseInfo()}
     * @return ?\stdClass an object exposing a `published_at` string, or null when the release is
     *         unknown — see the note in the body for why the fallback is not chosen here
     */
    private function resolveIcalReleaseObject(\stdClass $infoObj): ?\stdClass
    {
        if ($infoObj->status === 'success') {
            /** @var GitHubReleaseInfoSuccess $infoObj */
            return $infoObj->obj;
        }

        /** @var GitHubReleaseInfoError $infoObj */
        $logger = LoggerFactory::create('calendar', null, 30, false, true, false);
        $logger->warning('GitHub release info unavailable; ICS CREATED falls back to generation time', [
            'reason' => $infoObj->message,
        ]);

        // Null means "unknown", not "use now". The choice of fallback belongs to the caller,
        // because it is not the same for every field: {@see self::produceIcal()} dates CREATED from
        // the release when it has one and falls back to generation time, while LAST-MODIFIED is
        // taken from the versioned cache directory's mtime and never from this value at all.
        //
        // Answering `gmdate()` here — which this method used to do — collapsed that distinction and
        // handed the same invented instant to both fields. See #849.
        return null;
    }


    /**
     * Re-injects the current request's headers into an already-serialized (and cached)
     * response body so that `metadata.request_headers` always reflects the actual caller.
     *
     * The calendar cache is keyed by request parameters (calendar + year + return type),
     * NOT by request headers, so a single shared cache entry is served to many clients.
     * Without this step the headers of whichever client first populated a given entry would
     * be echoed to every later client for that key (issue #684).
     *
     * A full decode + re-encode would be prohibitively expensive on every cache hit
     * (measured ~235 ms to round-trip a year of YAML, ~2.5 ms for JSON), so instead we do a
     * targeted textual splice of just the request_headers section (~0.04 ms). ICS output
     * carries no request_headers and is returned unchanged. Null means the JSON splice could not be done
     * reliably, so the cached body must not be served (the caller treats it as a cache miss).
     */
    private function injectRequestHeaders(string $responseBody): ?string
    {
        switch ($this->CalendarParams->ReturnType) {
            case ReturnTypeParam::YAML:
                return $this->spliceRequestHeadersYaml($responseBody);
            case ReturnTypeParam::XML:
                return $this->spliceRequestHeadersXml($responseBody);
            case ReturnTypeParam::ICS:
                return $responseBody;
            case ReturnTypeParam::JSON:
            default:
                return $this->spliceRequestHeadersJson($responseBody);
        }
    }

    /**
     * Splices request_headers into a JSON body. Header values may contain braces, so the
     * request_headers object (a flat map of strings) is matched string-aware: runs of non-brace,
     * non-quote characters or whole JSON strings, inside an atomic group; or `[]` when empty.
     * The replacement is emitted via a callback so its backslashes/`$` are not reinterpreted.
     */
    private function spliceRequestHeadersJson(string $responseBody): ?string
    {
        $encoded = json_encode($this->requestHeaders, JSON_THROW_ON_ERROR);
        $count   = 0;
        // Possessive quantifiers keep the match from backtracking, which PCRE's JIT stack cannot always afford on a
        //   long header value; the result is checked anyway, because stale headers must never be served.
        $spliced = preg_replace_callback(
            '/"request_headers":(?:\{(?>[^{}"]++|"(?:[^"\\\\]++|\\\\.)*+")*+\}|\[\])/',
            static fn (): string => '"request_headers":' . $encoded,
            $responseBody,
            1,
            $count
        );
        if (null !== $spliced && 1 === $count && PREG_NO_ERROR === preg_last_error()) {
            return $spliced;
        }

        // The textual splice failed or found nothing: rewrite the field through a decode and re-encode instead.
        try {
            $data = json_decode($responseBody, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!$data instanceof \stdClass || !isset($data->metadata) || !$data->metadata instanceof \stdClass) {
            return null;
        }
        $data->metadata->request_headers = $this->requestHeaders;

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    /**
     * Blank out the generation stamps a representation embeds about itself, so that the ETag
     * identifies the calendar rather than the moment it was serialized.
     *
     * Every representation carries the same stamp under a different spelling: `timestamp` /
     * `date_time` in JSON and YML, and `<Timestamp>` / `<DateTime>` in XML. All of them change on
     * every generation while saying nothing about the calendar. Hashing the raw body therefore
     * handed an unchanged calendar a fresh validator on every regeneration — every request where
     * the server cache is bypassed, and every cache rebuild otherwise — so a conditional request
     * re-sent the whole body for nothing.
     *
     * ICS carries three such stamps rather than one, and all three must go. `DTSTAMP` is always
     * generation time; `CREATED` is the release date but falls back to generation time when the
     * release lookup fails; `LAST-MODIFIED` is the engine-cache directory's mtime but falls back
     * to generation time whenever that directory cannot be resolved — which is the ordinary case
     * on localhost, where the cache is deliberately bypassed so `ensureCachePathExists()` never
     * runs and `CachePath` stays a relative path resolved against the server's working directory.
     * Neutralising only `DTSTAMP` therefore left the ICS validator changing on every request in
     * exactly the deployments the stable validator was introduced for ({@see self::produceIcal()}).
     *
     * Two bodies reduced to the same source may still differ in those stamps, which is exactly why
     * the resulting validator is weak at the call sites (RFC 9110 §8.8.1).
     */
    private function validatorSource(string $responseBody): string
    {
        $substitutions = match ($this->CalendarParams->ReturnType) {
            ReturnTypeParam::XML => [
                '#<Timestamp>[^<]*</Timestamp>#' => '<Timestamp></Timestamp>',
                '#<DateTime>[^<]*</DateTime>#'   => '<DateTime></DateTime>'
            ],
            ReturnTypeParam::ICS => [
                '/DTSTAMP:\d{8}T\d{6}Z/'       => 'DTSTAMP:',
                '/CREATED:\d{8}T\d{6}Z/'       => 'CREATED:',
                '/LAST-MODIFIED:\d{8}T\d{6}Z/' => 'LAST-MODIFIED:'
            ],
            ReturnTypeParam::YAML => [
                '/^(\s*)timestamp:\s*\d+$/m'     => '$1timestamp:',
                "/^(\s*)date_time:\s*'[^']*'$/m" => '$1date_time:'
            ],
            default => [
                '/"timestamp":\s*\d+/'     => '"timestamp":',
                '/"date_time":\s*"[^"]*"/' => '"date_time":'
            ]
        };

        return preg_replace(array_keys($substitutions), array_values($substitutions), $responseBody) ?? $responseBody;
    }

    /**
     * Whether an `If-None-Match` header selects the given validator.
     *
     * `If-None-Match` uses the weak comparison function (RFC 9110 §8.8.3.2), so a `W/` prefix on
     * either side is ignored, and the field may carry `*` or a comma-separated list rather than a
     * single entity-tag.
     *
     * The list is tokenised on the quotes rather than split on commas: an entity-tag's opaque
     * value may itself contain a comma (`etagc` admits any visible character except `"`, RFC 9110
     * §8.8.3), so splitting on commas can carve a fragment equal to `$validator` out of one
     * unrelated tag and answer `304` to a client that does not hold the representation at all.
     */
    private static function ifNoneMatchSatisfiedBy(string $headerLine, string $validator): bool
    {
        if ('' === trim($headerLine)) {
            return false;
        }

        if ('*' === trim($headerLine)) {
            return true;
        }

        if (preg_match_all('/(?:W\/)?"([^"]*)"/i', $headerLine, $matches) < 1) {
            return false;
        }

        return in_array($validator, $matches[1], true);
    }

    /**
     * Splices request_headers into a YAML body. Only the tiny request_headers map is
     * (re)dumped — cheap and byte-identical to Symfony's own scalar quoting — then indented
     * two spaces to sit under `metadata` and spliced over the existing entry. The pattern
     * matches both a non-empty block (`request_headers:` + 4-space-indented children) and the
     * inline empty form Symfony emits for a header-less caller (`request_headers: {  }`).
     */
    private function spliceRequestHeadersYaml(string $responseBody): string
    {
        $dumped = Yaml::dump(['request_headers' => $this->requestHeaders], 10, 2);
        $block  = ( preg_replace('/^/m', '  ', rtrim($dumped, "\n")) ?? $dumped ) . "\n";
        return preg_replace_callback(
            '/^  request_headers:.*\n(?:    .*(?:\n|$))*/m',
            static fn (): string => $block,
            $responseBody,
            1
        ) ?? $responseBody;
    }

    /**
     * Splices request_headers into an XML body. The <RequestHeaders> element is contiguous
     * and cannot nest, so a non-greedy match bounds it exactly; the pattern also matches the
     * self-closing <RequestHeaders/> that a header-less caller produces. The useful header
     * names contain no underscores, so they map to element names unchanged (mirroring
     * Utilities::convertArray2XML), and values are XML-escaped the same way.
     */
    private function spliceRequestHeadersXml(string $responseBody): string
    {
        $children = '';
        foreach ($this->requestHeaders as $name => $value) {
            $tag       = (string) $name;
            $children .= "\n      <$tag>" . htmlspecialchars((string) $value) . "</$tag>";
        }
        $replacement = '<RequestHeaders>' . $children . "\n    </RequestHeaders>";
        return preg_replace_callback(
            '#<RequestHeaders(?:\s*/>|>.*?</RequestHeaders>)#s',
            static fn (): string => $replacement,
            $responseBody,
            1
        ) ?? $responseBody;
    }

    /**
     * Give each event of a national or diocesan calendar its readings page on the bishops'
     * conference site that follows that nation's calendar (#1074): the USCCB for the US, the CEI
     * for Italy. Events of other calendars, other rites, or dates outside a site's published range
     * get none; see {@see LectionarySources::urlFor()}.
     *
     * The sidecar lives under jsondata/sourcedata, so the engine cache digest covers it: a change
     * to a site's range or pages rebuilds every cached calendar.
     */
    private function setReadingsSourceUrls(): void
    {
        $nation = $this->CalendarParams->NationalCalendar;
        if ($nation === null) {
            return;
        }
        self::$lectionarySources ??= LectionarySources::fromFile(JsonData::LECTIONARY_SOURCES_FILE->path());
        // The map only finds a vigil's celebration: a key may occur on two dates of one response
        // (a saint at both ends of a liturgical year), so every occurrence is stamped from the list.
        $allEvents = $this->Cal->getLiturgicalEventsCollection();
        $events    = [];
        foreach ($allEvents as $event) {
            $events[$event->event_key] ??= $event;
        }
        foreach ($allEvents as $event) {
            // A vigil that takes its celebration's readings (a Sunday's Saturday evening Mass) links
            // the celebration's page; one with readings of its own does not. createVigilMassFor()
            // gives such a vigil its celebration's very readings object, so identity tells them
            // apart, not content: two sets of readings still empty in a locale compare equal.
            $celebration                = $event->is_vigil_mass === true && $event->is_vigil_for !== null ? ( $events[$event->is_vigil_for] ?? null ) : null;
            $sharesReadingsOf           = $celebration !== null && isset($celebration->readings, $event->readings) && $celebration->readings === $event->readings
                ? $celebration->event_key
                : null;
            $event->readings_source_url = self::$lectionarySources->urlFor(
                $nation,
                $this->CalendarParams->Rite,
                $event->event_key,
                $event->date,
                $event->is_vigil_mass === true,
                $event->grade === LitGrade::COMMEMORATION,
                $sharesReadingsOf
            );
        }
    }

    /**
     * This function generates the response for the requested Liturgical Calendar.
     *
     * Depending on the value of $this->CalendarParams->ReturnType, it will either return a JSON object,
     * a string containing an XML representation of the Liturgical Calendar, a YAML representation of the
     * Liturgical Calendar, or an iCal representation of the Liturgical Calendar.
     *
     * The response is cached under a directory keyed by the API version and a hash of the source data
     * (jsondata/sourcedata + i18n .mo), so the same request returns the cached response until that data
     * changes. If the cache file does not exist, the function re-calculates the Liturgical Calendar and
     * caches the response.
     */
    private function prepareResponseBody(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->setReadingsSourceUrls();
        $SerializeableLitCal           = new \stdClass();
        $SerializeableLitCal->litcal   = $this->Cal->getLiturgicalEventsCollection();
        $SerializeableLitCal->settings = $this->serializableSettings();
        $SerializeableLitCal->metadata = $this->serializableMetadata();
        $SerializeableLitCal->messages = $this->Messages;

        // Ensure cache folder exists, except for localhost
        if (false === Router::isLocalhost() && false === $this->engineCacheBypassed) {
            $this->ensureCachePathExists();
        }

        $responseBody = $this->serializeCalendar($SerializeableLitCal);

        // Every branch of serializeCalendar() assigns $responseBody; only DOMDocument::saveXML() can leave it false.
        if (false === $responseBody) {
            $message = _('Error serializing Liturgical Calendar.');
            throw new ServiceUnavailableException($message);
        }

        // write the response body to the cache file, unless this worker may still hold the previous release's
        // catalogues: under this release's key, its English for a string the old catalogue lacks would be served by
        // every worker (#1227). The response is still served.
        $catalogueMayBeStale = WorkerCatalogue::mayBeStaleUnder(Router::$apiFilePath);
        if (
            false === Router::isLocalhost()
            && false === $this->engineCacheBypassed
            && false === $catalogueMayBeStale
        ) {
            if (false === EngineCache::writeAtomic($this->CacheFile, $responseBody)) {
                throw new ServiceUnavailableException(sprintf('Could not write cache file: %s.', $this->CacheFile));
            }
        }

        $responseHash  = md5($this->validatorSource($responseBody));
        $etag          = 'W/"' . $responseHash . '"';
        $this->endTime = hrtime(true);
        $executionTime = $this->endTime - $this->startTime;
        $response      = $response->withHeader('X-LitCal-Starttime', $this->startTime . '')
                                  ->withHeader('X-LitCal-Endtime', $this->endTime . '')
                                  ->withHeader('X-LitCal-Executiontime', $executionTime . '')
                                  ->withHeader('Etag', $etag)
                                  ->withHeader('Cache-Control', self::cacheControl($this->CalendarParams->YearExplicit, $this->CalendarParams->Year, null, $catalogueMayBeStale))
                                  ->withHeader('Vary', self::VARY);

        if (self::ifNoneMatchSatisfiedBy($request->getHeaderLine('If-None-Match'), $responseHash)) {
            return $response->withStatus(StatusCode::NOT_MODIFIED->value, StatusCode::NOT_MODIFIED->reason())
                                 ->withHeader('Content-Length', '0')
                                 ->withHeader('X-LitCal-Generated', 'ClientCache');
        } else {
            return $response
                ->withStatus(StatusCode::OK->value, StatusCode::OK->reason())
                ->withHeader('X-LitCal-Generated', 'Calculation')
                ->withBody(Stream::create($responseBody));
        }
    }

    /**
     * The `settings` of the response: the parameters the calendar was built with, each optional one only when the
     * calendar has it.
     *
     * @return \stdClass
     */
    private function serializableSettings(): \stdClass
    {
        $settings                 = new \stdClass();
        $settings->year           = $this->CalendarParams->Year;
        $settings->epiphany       = $this->CalendarParams->Epiphany;
        $settings->ascension      = $this->CalendarParams->Ascension;
        $settings->corpus_christi = $this->CalendarParams->CorpusChristi;
        // Only echoed for a calendar that has these settings
        if (null !== $this->CalendarParams->Assumption) {
            $settings->assumption = $this->CalendarParams->Assumption;
        }
        if (null !== $this->CalendarParams->AllSaints) {
            $settings->all_saints = $this->CalendarParams->AllSaints;
        }
        if (null !== $this->CalendarParams->ImpededSolemnityTransfer) {
            $settings->impeded_solemnity_transfer = $this->CalendarParams->ImpededSolemnityTransfer;
        }
        if (null !== $this->CalendarParams->ChrismMass) {
            $settings->chrism_mass = $this->CalendarParams->ChrismMass;
        }
        $settings->locale                 = LitLocale::$RUNTIME_LOCALE;
        $settings->return_type            = $this->CalendarParams->ReturnType;
        $settings->year_type              = $this->CalendarParams->YearType;
        $settings->eternal_high_priest    = $this->CalendarParams->EternalHighPriest;
        $settings->holydays_of_obligation = $this->CalendarParams->HolyDaysOfObligation;
        // Echoed for every rite, `roman` included, so consumers can branch on it without a presence check.
        // A rite-level Ambrosian calendar sets neither national_calendar nor diocesan_calendar, so this is
        // the only thing that tells it apart from the General Roman Calendar by payload alone.
        $settings->rite = $this->CalendarParams->Rite;
        if ($this->CalendarParams->NationalCalendar !== null) {
            $settings->national_calendar = $this->CalendarParams->NationalCalendar;
        }
        if ($this->CalendarParams->DiocesanCalendar !== null) {
            $settings->diocesan_calendar = $this->CalendarParams->DiocesanCalendar;
        }
        if ($this->CalendarParams->DiocesanGroup !== null) {
            $settings->diocesan_group = $this->CalendarParams->DiocesanGroup;
        }

        return $settings;
    }

    /**
     * The `metadata` of the response: the API version, the time, the request headers, the celebrations of the calendar
     * by rank, the suppressed and reinstated celebrations, and, for a diocesan calendar, the name of the diocese.
     *
     * @return \stdClass
     */
    private function serializableMetadata(): \stdClass
    {
        $metadata                            = new \stdClass();
        $metadata->version                   = self::API_VERSION;
        $metadata->timestamp                 = time();
        $metadata->date_time                 = date(DATE_ATOM);
        $metadata->request_headers           = $this->requestHeaders;
        $metadata->solemnities_lord_bvm      = $this->Cal->getSolemnitiesLordBVM();
        $metadata->solemnities_lord_bvm_keys = $this->Cal->getSolemnitiesLordBVMKeys();
        $metadata->solemnities               = $this->Cal->getSolemnities();
        $metadata->solemnities_keys          = $this->Cal->getSolemnitiesKeys();
        $metadata->feasts_lord               = $this->Cal->getFeastsLord();
        $metadata->feasts_lord_keys          = $this->Cal->getFeastsLordKeys();
        $metadata->feasts                    = $this->Cal->getFeasts();
        $metadata->feasts_keys               = $this->Cal->getFeastsKeys();
        $metadata->memorials                 = $this->Cal->getMemorials();
        $metadata->memorials_keys            = $this->Cal->getMemorialsKeys();
        $metadata->suppressed_events         = $this->Cal->getSuppressedEvents();
        $metadata->suppressed_events_keys    = $this->Cal->getSuppressedKeys();
        $metadata->reinstated_events         = $this->Cal->getReinstatedEvents();
        $metadata->reinstated_events_keys    = $this->Cal->getReinstatedKeys();
        if ($this->CalendarParams->DiocesanCalendar !== null) {
            $metadata->diocese_name = $this->DioceseName;
        }

        return $metadata;
    }

    /**
     * Serializes the calendar in the requested return type: JSON, XML, YAML or iCalendar.
     *
     * @param \stdClass $SerializeableLitCal The calendar, its settings, metadata and messages.
     * @return string|false False only when the XML could not be pretty printed.
     * @throws ServiceUnavailableException When the calendar cannot be converted to XML.
     * @throws YamlException When the calendar cannot be converted to YAML.
     */
    private function serializeCalendar(\stdClass $SerializeableLitCal): string|false
    {
        switch ($this->CalendarParams->ReturnType) {
            case ReturnTypeParam::JSON:
                $responseBody = json_encode($SerializeableLitCal, JSON_THROW_ON_ERROR);
                break;
            case ReturnTypeParam::XML:
                $responseBody = self::serializeToXml($SerializeableLitCal);
                break;
            case ReturnTypeParam::YAML:
                $jsonArr = Utilities::objectToArray($SerializeableLitCal);
                try {
                    $responseBody = Yaml::dump($jsonArr, 10, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
                } catch (DumpException $e) {
                    throw new YamlException($e->getMessage(), StatusCode::UNPROCESSABLE_CONTENT->value, $e);
                }
                break;
            case ReturnTypeParam::ICS:
                $releaseObj   = $this->resolveIcalReleaseObject($this->getGithubReleaseInfo());
                $responseBody = $this->produceIcal($SerializeableLitCal, $releaseObj);
                break;
            default:
                $responseBody = json_encode($SerializeableLitCal, JSON_THROW_ON_ERROR);
        }

        return $responseBody;
    }

    /**
     * Converts the calendar to pretty printed XML whose root names the LiturgicalCalendar XML schema (xsi:schemaLocation);
     * the document is not validated against it.
     *
     * @param \stdClass $SerializeableLitCal The calendar, its settings, metadata and messages.
     * @return string|false False when DOMDocument::saveXML() fails.
     * @throws ServiceUnavailableException When the calendar cannot be converted to XML.
     */
    private static function serializeToXml(\stdClass $SerializeableLitCal): string|false
    {
        $ns             = 'http://www.bibleget.io/catholicliturgy';
        $schemaLocation = JsonData::SCHEMAS_FOLDER->path() . '/LiturgicalCalendar.xsd';
        $xml            = new \SimpleXMLElement(
            '<?xml version="1.0" encoding="UTF-8"?' . '><LiturgicalCalendar xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . " xsi:schemaLocation=\"$ns $schemaLocation\""
            . " xmlns=\"$ns\""
            . " xmlns:cl=\"$ns\""
            . '/>'
        );

        $jsonArr = Utilities::objectToArray($SerializeableLitCal);
        Utilities::convertArray2XML($jsonArr, $xml);
        $rawXML = $xml->asXML(); //this gives us non pretty XML, basically a single long string
        if (false === $rawXML) {
            $message = _('Error converting Liturgical Calendar to XML.');
            throw new ServiceUnavailableException($message);
        }

        // finally let's pretty print the XML to make the cached file more readable
        /** @var string $rawXML */
        $dom                     = new \DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput       = true;
        $dom->loadXML($rawXML);

        // in the response we return the pretty printed version
        return $dom->saveXML();
    }


    /**
     * Set up the locale for this API request.
     *
     * Delegates process-global locale/LANGUAGE/ICU setup to the shared
     * LocaleConfigurator (deterministic + leak-free, #745), then sets the
     * LitLocale statics, the LiturgicalEvent locale, the date/ordinal formatters,
     * and binds the gettext text domain.
     */
    private function prepareL10N(): void
    {
        $baseLocale = \Locale::getPrimaryLanguage($this->CalendarParams->Locale);
        if (null === $baseLocale) {
            throw new ServiceUnavailableException('“Pride was the reason for the division of tongues, humility the reason they were reunited.” - St. Augustine, The City of God, Book XVI, Chapter 4');
        }

        // configure() publishes LitLocale::$PRIMARY_LANGUAGE and $RUNTIME_LOCALE itself (#865).
        $configured = LocaleConfigurator::configure($this->CalendarParams->Locale);

        LiturgicalEvent::setLocale($configured->runtimeLocale);

        $this->createFormatters();

        if (false === is_dir(Router::$apiFilePath . 'i18n')) {
            throw new ServiceUnavailableException('The i18n folder does not exist at path: ' . Router::$apiFilePath . 'i18n' . '.');
        }

        if (false === bindtextdomain('litcal', Router::$apiFilePath . 'i18n')) {
            throw new ServiceUnavailableException('Could not bind text domain for translations to path: ' . Router::$apiFilePath . 'i18n' . '.');
        } else {
            bind_textdomain_codeset('litcal', 'UTF-8');
            $textDomain = textdomain('litcal');
        }

        if ($textDomain !== 'litcal') {
            throw new ServiceUnavailableException('Could not set text domain for translations to \'litcal\'.');
        }
    }


    /**
     * Set the allowed return types.
     *
     * The allowed return types are used to determine which types of responses
     * can be returned by the API.
     *
     * @param array<ReturnTypeParam> $returnTypes The return types to allow.
     */
    public function setAllowedReturnTypes(array $returnTypes = [ReturnTypeParam::JSON]): void
    {
        if (false === empty($this->allowedReturnTypes)) {
            return; //if we have already set the allowed return types, do not change them
        } else {
            $this->allowedReturnTypes = array_values(array_filter(
                ReturnTypeParam::cases(),
                function (ReturnTypeParam $returnType) use ($returnTypes): bool {
                    return in_array($returnType, $returnTypes);
                }
            ));
        }
    }


    /**
     * Applies the i18n data for the current calendar and the current locale,
     * determined either by the Accept-Language header or the first valid locale
     * for the calendar requested.
     *
     * If we are requesting a national calendar,
     * this method will apply the i18n data for the national calendar.
     *
     * If the national calendar belongs to a wider region,
     * this method will apply the i18n data for the wider region.
     *
     * If we are requesting a diocesan calendar, this method will apply the i18n
     * data for the diocesan calendar and for the related national calendar (and wider region if applicable).
     *
     * @return void
     */
    private function applyCalendarI18nData(): void
    {
        $this->applyDiocesanI18nData();

        foreach ($this->GroupMembers as $member) {
            $this->applyGroupMemberI18nData($member);
        }

        $this->applyNationalI18nData();
    }

    /**
     * Applies the requested diocese's translated names, and loads its lectionary when it has one in the locale.
     *
     * @return void
     */
    private function applyDiocesanI18nData(): void
    {
        if ($this->CalendarParams->DiocesanCalendar === null || $this->DiocesanData === null) {
            return;
        }

        $DiocesanDataI18nFile = strtr(
            JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(),
            [
                '{nation}'  => $this->CalendarParams->NationalCalendar,
                '{diocese}' => $this->CalendarParams->DiocesanCalendar,
                '{locale}'  => $this->CalendarParams->Locale
            ]
        );

        $this->DiocesanData->setNames(self::namesFromI18nFile($DiocesanDataI18nFile));

        $diocesanLectionaryFile = strtr(
            JsonData::DIOCESAN_CALENDAR_LECTIONARY_FILE->path(),
            [
                '{nation}'  => $this->CalendarParams->NationalCalendar,
                '{diocese}' => $this->CalendarParams->DiocesanCalendar,
                '{locale}'  => $this->CalendarParams->Locale
            ]
        );

        if (file_exists($diocesanLectionaryFile) && is_readable($diocesanLectionaryFile)) {
            $this->Cal::$lectionary->addSanctoraleReadingsFromFile($diocesanLectionaryFile);
        }
    }

    /**
     * Loads the lectionaries of the requested nation's wider regions, then applies the nation's translated names and
     * loads its own lectionary when it has one in the locale.
     *
     * @return void
     */
    private function applyNationalI18nData(): void
    {
        if ($this->CalendarParams->NationalCalendar === null || $this->NationalData === null) {
            return;
        }

        $this->WiderRegionLayers = WiderRegionLayers::for($this->NationalData, $this->CalendarParams->Locale, WiderRegionNaming::Strict);
        // Region lectionaries load before the nation's own, because a later file overrides an earlier one
        // (ReadingsMap::offsetSet), and the nation must win over its regions.
        foreach ($this->WiderRegionLayers as $layer) {
            if (null !== $layer->lectionaryFile) {
                $this->Cal::$lectionary->addSanctoraleReadingsFromFile($layer->lectionaryFile);
            }
        }

        $NationalDataI18nFile = strtr(
            JsonData::NATIONAL_CALENDAR_I18N_FILE->path(),
            [
                '{nation}' => $this->CalendarParams->NationalCalendar,
                '{locale}' => $this->CalendarParams->Locale
            ]
        );

        $this->NationalData->setNames(self::namesFromI18nFile($NationalDataI18nFile));

        $nationalLectionaryFile = strtr(
            JsonData::NATIONAL_CALENDAR_LECTIONARY_FILE->path(),
            [
                '{nation}' => $this->CalendarParams->NationalCalendar,
                '{locale}' => $this->CalendarParams->Locale
            ]
        );

        if (file_exists($nationalLectionaryFile) && is_readable($nationalLectionaryFile)) {
            $this->Cal::$lectionary->addSanctoraleReadingsFromFile($nationalLectionaryFile);
        }
    }

    /**
     * The translated names of a national or diocesan i18n file, by event key.
     *
     * @param string $i18nFile The path of the i18n file.
     * @return array<string,string>
     * @throws \Exception When a key or a value of the file is not a string.
     */
    private static function namesFromI18nFile(string $i18nFile): array
    {
        $i18nJson = Utilities::jsonFileToArray($i18nFile);
        if (array_filter(array_keys($i18nJson), 'is_string') !== array_keys($i18nJson)) {
            throw new \Exception('We expected all the keys of the array to be strings.');
        }
        if (array_filter($i18nJson, 'is_string') !== $i18nJson) {
            throw new \Exception('We expected all the values of the array to be strings.');
        }
        /** @var array<string,string> $i18nJson */
        return $i18nJson;
    }

    /**
     * Given a SerializeableLitCal object and a GithubReleases object,
     * constructs and returns a string representing the contents of an iCal
     * file for the requested Liturgical Calendar for the given year.
     *
     * Each event in the iCal file is specific to the requested year and
     * calendar type, so the UID is constructed by hashing the name of the
     * liturgical event, the year, and the date of the liturgical event. This ensures that
     * next year's event will not cancel this year's event.
     *
     * The event created in the calendar is specific to this year, next year
     * it may be different. So UID must take into account the year
     *
     * @param \stdClass $SerializeableLitCal
     * @param ?\stdClass $GitHubReleasesObj release whose `published_at` dates the events, or null when unknown
     *
     * @return string
     */
    private function produceIcal(\stdClass $SerializeableLitCal, ?\stdClass $GitHubReleasesObj): string
    {
        // The three stamps every VEVENT carries, resolved once rather than per event.
        //
        // They are not interchangeable, and the serialized ICS is cached per params hash and return
        // type (engineCache/v<API_VERSION>-<dataDigest>/<hash>.ics), so whatever is written here is
        // frozen for the life of that cache entry rather than recomputed per request. That is what
        // makes a generation-time value safe in the first two cases below.
        $now = gmdate('Ymd\THis\Z');

        // DTSTAMP — this object declares METHOD:PUBLISH, and RFC 5545 3.8.7.2 defines DTSTAMP for a
        // METHOD-bearing object as when THIS INSTANCE was created. Generation time is therefore the
        // correct value, and it is additionally excluded from the ETag by
        // {@see self::validatorSource()}.
        //
        // Built with gmdate(), not date(). The previous spelling was
        // `date('Ymd') . 'T' . date('His') . 'Z'` — server-LOCAL time carrying a literal `Z`, which
        // on this Europe/Vatican host was two hours ahead of the instant it claimed: a malformed UTC
        // date-time under RFC 5545 3.3.5. The events themselves are all-day
        // (`DTSTART;VALUE=DATE`) and carry no timezone at all; only these metadata stamps do.
        $dtstamp = $now;

        // CREATED — the release the calendar data belongs to. Anchoring it to the GitHub release
        // keeps it stable across regenerations of the same version.
        $created = $now;
        if (null !== $GitHubReleasesObj && is_string($GitHubReleasesObj->published_at ?? null)) {
            $publishedAt = strtotime($GitHubReleasesObj->published_at);
            if (false !== $publishedAt) {
                $created = gmdate('Ymd\THis\Z', $publishedAt);
            }
        }

        // LAST-MODIFIED — when this API version + source-data digest was last materialised here.
        //
        // The release date is the wrong answer for this field on a rapidly-moving deployment: it
        // reports the latest STABLE release while `dev` may be many commits past it. The versioned
        // cache directory is named for API_VERSION plus a digest of jsondata/sourcedata and the
        // compiled translations, so its mtime moves when — and only when — that combination is
        // rebuilt, which is much closer to what "last modified" claims.
        //
        // Note the honest limit: a directory's mtime also advances when a new file is written into
        // it, so this tracks "last written to" rather than "first created". Each cached body still
        // carries whatever value was current when it was generated, and stays byte-stable
        // thereafter, so per-resource ETags remain stable either way.
        $lastModified = $now;
        $cacheDir     = rtrim($this->CachePath, DIRECTORY_SEPARATOR);
        if ('' !== $cacheDir && is_dir($cacheDir)) {
            $cacheDirMtime = filemtime($cacheDir);
            if (false !== $cacheDirMtime) {
                $lastModified = gmdate('Ymd\THis\Z', $cacheDirMtime);
            }
        }

        $ical  = "BEGIN:VCALENDAR\r\n";
        $ical .= "PRODID:-//John Romano D'Orazio//Liturgical Calendar V1.0//EN\r\n";
        $ical .= "VERSION:2.0\r\n";
        $ical .= "CALSCALE:GREGORIAN\r\n";
        $ical .= "METHOD:PUBLISH\r\n";
        $ical .= "X-MS-OLK-FORCEINSPECTOROPEN:FALSE\r\n";
        $ical .= 'X-WR-CALNAME:Roman Catholic Liturgical Calendar ' . strtoupper(substr($this->CalendarParams->Locale, 0, 2)) . "\r\n";
        $ical .= "X-WR-TIMEZONE:Europe/Vatican\r\n"; //perhaps allow this to be set through a GET or POST?
        $ical .= "X-PUBLISHED-TTL:PT1D\r\n";

        /** @var LiturgicalEvent[] $litcalArray */
        $litcalArray = $SerializeableLitCal->litcal;
        foreach ($litcalArray as $liturgicalEvent) {
            $displayGrade     = '';
            $displayGradeHTML = '';

            if ($liturgicalEvent->event_key === 'DedicationLateran' || $liturgicalEvent->event_key === 'DedicationLateran_vigil') {
                $displayGrade     = LitGrade::FEAST->i18n($this->CalendarParams->Locale, false);
                $displayGradeHTML = LitGrade::FEAST->i18n($this->CalendarParams->Locale, true);
            } elseif ($liturgicalEvent->grade_display === null) {
                $displayGrade     = $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, false);
                $displayGradeHTML = $liturgicalEvent->grade->i18n($this->CalendarParams->Locale, true);
            } else {
                $displayGrade = $liturgicalEvent->grade_display;
                if ($liturgicalEvent->grade_display === '') {
                    $displayGradeHTML = '';
                } elseif ($liturgicalEvent->grade->value >= LitGrade::FEAST->value) {
                    $displayGradeHTML = '<B>' . $liturgicalEvent->grade_display . '</B>';
                } else {
                    $displayGradeHTML = $liturgicalEvent->grade_display;
                }
            }

            // Build the description with real newlines between the non-empty parts:
            // escapeIcal() takes care of converting them to the '\n' sequences
            // required by RFC 5545.
            $descriptionParts = array_filter([
                $liturgicalEvent->getCommonLcl(),
                $displayGrade,
                count($liturgicalEvent->color) > 0
                    ? Utilities::parseColorToString($liturgicalEvent->color, $this->CalendarParams->Locale, false)
                    : '',
                $liturgicalEvent->liturgical_year ?? '',
                // the curator notes (#1270) close the description
                ...array_map(static fn (EventNote $note): string => $note->text, $liturgicalEvent->notes),
            ], static fn (string $part): bool => $part !== '');
            $description      = implode("\n", $descriptionParts);
            $notesHTML        = implode('', array_map(
                static fn (EventNote $note): string => self::icalHtmlNote($note->text),
                $liturgicalEvent->notes
            ));

            $htmlDescription  = '<P DIR=LTR>' . $liturgicalEvent->getCommonLcl();
            $htmlDescription .=  '<BR>' . $displayGradeHTML;
            $htmlDescription .= ( count($liturgicalEvent->color) > 0 )
                ? '<BR>' . Utilities::parseColorToString($liturgicalEvent->color, $this->CalendarParams->Locale, true)
                : '';
            $htmlDescription .= (
                    isset($liturgicalEvent->liturgical_year) // no need to check for null value, isset will fail for a null value
                    && $liturgicalEvent->liturgical_year != ''
                )
                ? '<BR>' . $liturgicalEvent->liturgical_year . $notesHTML . '</P>'
                : $notesHTML . '</P>';

            $ical .= "BEGIN:VEVENT\r\n";
            $ical .= "CLASS:PUBLIC\r\n";

            $ical .= 'DTSTART;VALUE=DATE:' . $liturgicalEvent->date->format('Ymd') . "\r\n";// . "T" . $liturgicalEvent->date->format( 'His' ) . "Z\r\n";
            //$liturgicalEvent->date->add( new \DateInterval( 'P1D' ) );
            //$ical .= "DTEND:" . $liturgicalEvent->date->format( 'Ymd' ) . "T" . $liturgicalEvent->date->format( 'His' ) . "Z\r\n";
            $ical .= 'DTSTAMP:' . $dtstamp . "\r\n";
            /**
             * The event created in the calendar is specific to this civil year, next year it may be different.
             * So UID must take into account the civil year.
             * Next civil year's event should not cancel this civil year's event, they are different events.
             * We will never have the same event_key twice in the same civil year.
             * The event could occur twice in the same liturgical year, but will be treated as a separate event since we have identified it with the civil year.
             */
            $ical .= 'UID:' . md5('LITCAL-' . $liturgicalEvent->event_key . '-' . $liturgicalEvent->date->format('Y')) . "\r\n";
            $ical .= 'CREATED:' . $created . "\r\n";

            $desc  = 'DESCRIPTION:' . self::escapeIcal($description);
            $ical .= strlen($desc) > 75 ? rtrim(chunk_split($desc, 71, "\r\n\t")) . "\r\n" : "$desc\r\n";
            $ical .= 'LAST-MODIFIED:' . $lastModified . "\r\n";

            $normalizedLocale = str_replace('_', '-', $this->CalendarParams->Locale);
            $summaryLang      = ';LANGUAGE=' . $normalizedLocale;
            $summary          = 'SUMMARY' . $summaryLang . ':' . self::escapeIcal(str_replace("\r\n", ' ', $liturgicalEvent->name));

            $ical .= strlen($summary) > 75 ? rtrim(chunk_split($summary, 75, "\r\n\t")) . "\r\n" : $summary . "\r\n";
            $ical .= "TRANSP:TRANSPARENT\r\n";
            $ical .= "X-MICROSOFT-CDO-ALLDAYEVENT:TRUE\r\n";
            $ical .= "X-MICROSOFT-DISALLOW-COUNTER:TRUE\r\n";

            $xAltDesc  = 'X-ALT-DESC;FMTTYPE=text/html:<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 3.2//EN">\n<HTML>\n<BODY>\n\n';
            $xAltDesc .= str_replace(',', '\,', $htmlDescription);
            $xAltDesc .= '\n\n</BODY>\n</HTML>';

            $ical .= strlen($xAltDesc) > 75 ? rtrim(chunk_split($xAltDesc, 71, "\r\n\t")) . "\r\n" : "$xAltDesc\r\n";
            $ical .= "END:VEVENT\r\n";
        }
        $ical .= 'END:VCALENDAR';
        return $ical;
    }

    /**
     * The return type that corresponds to the media type negotiated from the `Accept` header.
     */
    private static function returnTypeForMime(string $mime): ReturnTypeParam
    {
        return AcceptHeader::from(explode(';', $mime)[0])->toReturnTypeParam();
    }

    /**
     * The format a GET request will be answered in, decided exactly as {@see self::handle()} decides it and without
     * throwing: the `Accept` header (lax) gives the default, and a scalar `return_type` query parameter overrides it.
     * An array `return_type` is ignored, as it is there.
     *
     * Used by the router to tell calendar subscriptions (ICS) from other requests.
     *
     * @return ReturnTypeParam|null null where the handler would refuse the request for its format
     *                              (an unacceptable `Accept` header, or a `return_type` that is not allowed)
     */
    public function requestedReturnType(ServerRequestInterface $request): ?ReturnTypeParam
    {
        try {
            $returnType = self::returnTypeForMime($this->validateAcceptHeader($request, AcceptabilityLevel::LAX));
        } catch (NotAcceptableException) {
            return null;
        }

        $queryParams = $this->getScalarQueryParams($request);
        if (!array_key_exists('return_type', $queryParams)) {
            return $returnType;
        }

        $value = $queryParams['return_type'];
        if (!is_string($value)) {
            return null;
        }

        $requested = ReturnTypeParam::tryFrom($value);
        return $requested !== null && in_array($requested, $this->allowedReturnTypes, true) ? $requested : null;
    }

    /**
     * Whether the request is a calendar subscription: a GET this handler accepts for the path (an invalid path is
     * configured with no methods, and is answered 405) that it will answer in the ICS format.
     */
    public function isSubscription(ServerRequestInterface $request): bool
    {
        return $request->getMethod() === 'GET'
            && $this->allowsRequestMethod('GET')
            && $this->requestedReturnType($request) === ReturnTypeParam::ICS;
    }

    /**
     * @inheritDoc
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

        // Keep track of a few useful header values
        $this->requestHeaders = self::usefulRequestHeaders($request);

        // Initialize any parameters set in the request.
        // If there are any:
        //   - for a GET request method, we expect them to be set in the URL
        //   - for any other request methods, we expect them to be set in the body of the request
        // Considering that this endpoint is readonly,
        //   we will never have a payload in the request body,
        //   only request parameters, and we should validate the body Content-Type
        //   and ensure that we have only scalar values for each parameter.

        /** @var CalendarParamsData $params */
        $params = [];

        // First of all we validate that the Content-Type requested in the Accept header is supported by the endpoint:
        //   if set we negotiate the best Content-Type, if not set we default to the first supported by the current handler
        switch ($method) {
            case RequestMethod::GET:
                $mime = $this->validateAcceptHeader($request, AcceptabilityLevel::LAX);
                break;
            default:
                $mime = $this->validateAcceptHeader($request, AcceptabilityLevel::INTERMEDIATE);
        }

        // In this case we don't set the Content-Type on the response just yet,
        //   because we may have a 'return_type' parameter that overrides this value,
        //   so we just use the best mime type as a default 'return_type' value
        // For GET the default is the format the request will be answered in, as decided by requestedReturnType()
        //   (which is also what the router uses to recognise calendar subscriptions); when that is null the
        //   `return_type` parameter is invalid, so we start from the header's pick and let CalendarParams refuse it below.
        $returnType            = $method === RequestMethod::GET ? $this->requestedReturnType($request) : null;
        $params['return_type'] = ( $returnType ?? self::returnTypeForMime($mime) )->value;

        // Second of all, we check if an Accept-Language header was set in the request.
        // The header is negotiated against the locales the requested rite actually has
        // liturgical books for (empty for the Roman rite, which restricts nothing), so a
        // rite with a narrow locale set degrades gracefully here instead of tripping the
        // rejection in CalendarParams::validateRiteCompatibility(): a header only states a
        // preference, and a browser pointed at /calendar/ambrosian must not get a 400
        // because its UI language happens to be Dutch (issue #761). When nothing in the
        // header is acceptable, `locale` is left unset and the request falls through to
        // the API-wide Latin default, exactly as if no header had been sent. An explicit
        // `locale` parameter, merged in below, still overrides — and is still rejected
        // when the rite has no books for it.
        // This is a calendar-agnostic first pass: the requested national or diocesan
        // calendar is not known yet, so the header is re-negotiated against that
        // calendar's own declared locales once it loads (#845). The request is kept on
        // the handler for that second pass — see self::resolveCalendarLocale(), reached
        // from loadNationalCalendarData() and updateSettingsBasedOnDiocesanCalendar().
        $this->request = $request;
        $locale        = $this->localeFromAcceptLanguage($request);
        if (null !== $locale) {
            $params['locale'] = $locale;
        }

        $requestParams = $this->scalarRequestParams($request, $method);

        // Whether the locale about to be applied came from the client's own words or from
        // the header negotiation above, which decides how it is treated when the requested
        // calendar turns out not to declare it (#845/#761).
        $this->recordExplicitLocale($requestParams);

        /** @var CalendarParamsData $params */
        $params = array_merge($params, $requestParams);

        $this->CalendarParams = new CalendarParams();
        $this->CalendarParams->setAllowedReturnTypes($this->allowedReturnTypes);
        $this->CalendarParams->setRite($this->rite);
        $this->CalendarParams->setParams($params);
        if ($this->CalendarParams->ReturnType !== null) {
            $responseContentType = $this->CalendarParams->ReturnType->toResponseContentType();
            $response            = $response->withHeader('Content-Type', $responseContentType->value);
        }

        // Finally we set the parameters from the request path,
        //   which include either the year, or the national calendar / diocesan calendar to produce
        //   (perhaps also with the year)
        // If a national calendar or diocesan calendar is requested, these will override
        //   most of the other parameters (taken care of by the updateSettingsBasedOn[National|Diocesan]Calendar methods)
        $this->CalendarParams->initParamsFromRequestPath($this->requestPathParams);
        $this->CalendarParams->validateRiteCompatibility();

        $this->validateRequestMethod($request);

        $this->loadDiocesanCalendarData();
        $this->loadNationalCalendarData();
        $this->resolveDiocesanGroupLocale();
        $this->updateSettingsBasedOnNationalCalendar();
        $this->updateSettingsBasedOnDiocesanCalendar();
        $this->applyRiteFixedSettings();
        $this->CachePath = EngineCache::DIRECTORY . '/' . self::engineCacheVersionDirectory() . '/';

        $responseBody = $this->cachedResponseBody();
        if (null !== $responseBody) {
            return $this->serveCachedResponse($request, $response, $responseBody);
        }

        $this->validateMinMaxYear();

        // event_idx numbers the events of this calendar from 0, however many calendars this process built before (#1197).
        // A group member calendar is built through here too; the group restores its own checkpoint afterwards.
        LiturgicalEvent::restoreIndex(0);

        $this->prepareL10N();

        $this->loadDiocesanGroupMembers();

        if ($this->CalendarParams->Rite === Rite::AMBROSIAN) {
            return $this->ambrosianCalendarResponse($request, $response);
        }

        return $this->romanCalendarResponse($request, $response);
    }

    /**
     * The headers of the request that are worth echoing in the response metadata ({@see self::ONLY_USEFUL_HEADERS}),
     * each with its values joined, in the order and spelling of {@see self::ONLY_USEFUL_HEADERS} whatever the request's:
     * header names are case-insensitive, and HTTP/2 sends them all lowercase, but an XML element is not.
     *
     * @param ServerRequestInterface $request The request.
     * @return array<string,string>
     */
    private static function usefulRequestHeaders(ServerRequestInterface $request): array
    {
        /** @var array<string,string> */
        $usefulHeaders = [];
        foreach (self::ONLY_USEFUL_HEADERS as $header) {
            if ($request->hasHeader($header)) {
                $usefulHeaders[$header] = implode(', ', $request->getHeader($header));
            }
        }
        return $usefulHeaders;
    }

    /**
     * The locale the Accept-Language header asks for, negotiated against the locales the requested rite has
     * liturgical books for, or null when there is no header or nothing in it is acceptable.
     *
     * @param ServerRequestInterface $request The request.
     * @return string|null
     */
    private function localeFromAcceptLanguage(ServerRequestInterface $request): ?string
    {
        if ($request->getHeaderLine('Accept-Language') === '') {
            return null;
        }
        $locale = Negotiator::pickLanguage($request, CalendarMetadataProvider::negotiableLocalesForRite($this->rite), null);
        if ($locale && LitLocale::isValid($locale)) {
            return $locale;
        }
        return null;
    }

    /**
     * The scalar parameters of the request: from the query string for GET, otherwise from the body.
     *
     * @param ServerRequestInterface $request The request.
     * @param RequestMethod $method The request method.
     * @return array<string,scalar|null>
     */
    private function scalarRequestParams(ServerRequestInterface $request, RequestMethod $method): array
    {
        /** @var array<string,scalar|null> $requestParams */
        $requestParams = [];
        switch ($method) {
            case RequestMethod::GET:
                $requestParams = $this->getScalarQueryParams($request);
                break;
            default:
                $parsedBodyParams = $this->parseBodyParams($request, false);

                if (null !== $parsedBodyParams) {
                    /** @var array<string,scalar|null> $requestParams */
                    $requestParams = $parsedBodyParams;
                }
        }

        return $requestParams;
    }

    /**
     * Records whether the client named a locale in its own parameters, and which one, canonicalized
     * ({@see self::$localeExplicitlyRequested}, {@see self::$explicitLocale}).
     *
     * @param array<string,scalar|null> $requestParams The scalar parameters of the request.
     * @return void
     */
    private function recordExplicitLocale(array $requestParams): void
    {
        $this->localeExplicitlyRequested = array_key_exists('locale', $requestParams);
        $this->explicitLocale            = null;
        if ($this->localeExplicitlyRequested && is_string($requestParams['locale']) && '' !== trim($requestParams['locale'])) {
            $this->explicitLocale = \Locale::canonicalize($requestParams['locale']) ?: null;
        }
    }

    /**
     * The cached answer to this request, with this request's headers spliced in, or null when there is none to serve:
     * on localhost, when the engine cache is bypassed, when no cache file is available, or when the headers cannot be
     * spliced in reliably.
     *
     * @return string|null
     */
    private function cachedResponseBody(): ?string
    {
        // A cache entry deleted between the existence check and the read (the daily engine-cache-prune job, or a
        //   sibling version being retired) reads as null: that is a cache miss, so the response is regenerated.
        $cachedBody = false === Router::isLocalhost() && false === $this->engineCacheBypassed && $this->cacheFileIsAvailable()
            ? EngineCache::readIfPresent($this->CacheFile)
            : null;
        // The entry is shared across clients, so this request's headers must be spliced in before it is served; when
        //   that cannot be done reliably the entry is treated as a miss and the answer is regenerated.
        $responseBody = null === $cachedBody ? null : $this->injectRequestHeaders($cachedBody);

        return $responseBody;
    }

    /**
     * Answers the request from the server cache, or with 304 Not Modified when the client's copy is current.
     *
     * @param ServerRequestInterface $request The request.
     * @param ResponseInterface $response The response so far.
     * @param string $responseBody The cached body, with this request's headers spliced in.
     * @return ResponseInterface
     */
    private function serveCachedResponse(ServerRequestInterface $request, ResponseInterface $response, string $responseBody): ResponseInterface
    {
        // If we already have done the calculation
        //  and stored the results in a cache file
        //  then we're done, just output this and die;
        //  or even better, make the client use it's own cache copy!
        // The cache entry is shared across clients (keyed by calendar params, not by
        //   request headers), so re-inject THIS request's headers into
        //   metadata.request_headers before serving; see injectRequestHeaders() and #684.
        $responseHash  = md5($this->validatorSource($responseBody));
        $etag          = 'W/"' . $responseHash . '"';
        $this->endTime = hrtime(true);
        $executionTime = $this->endTime - $this->startTime;
        $response      = $response
            ->withHeader('X-LitCal-Starttime', $this->startTime . '')
            ->withHeader('X-LitCal-Endtime', $this->endTime . '')
            ->withHeader('X-LitCal-Executiontime', $executionTime . '')
            ->withHeader('Etag', $etag)
            ->withHeader('Cache-Control', self::cacheControl($this->CalendarParams->YearExplicit, $this->CalendarParams->Year))
            ->withHeader('Vary', self::VARY);

        if (self::ifNoneMatchSatisfiedBy($request->getHeaderLine('If-None-Match'), $responseHash)) {
            return $response
                ->withStatus(StatusCode::NOT_MODIFIED->value, StatusCode::NOT_MODIFIED->reason())
                ->withHeader('Content-Length', '0')
                ->withHeader('X-LitCal-Generated', 'ClientCache');
        } else {
            return $response->withStatus(StatusCode::OK->value, StatusCode::OK->reason())
                ->withHeader('X-LitCal-Generated', 'ServerCache')
                ->withBody(Stream::create($responseBody));
        }
    }

    /**
     * Calculates the Ambrosian calendar (for a liturgical year, from the two civil years it spans, with the messages
     * about one day cropped to it) and answers with it.
     *
     * @param ServerRequestInterface $request The request.
     * @param ResponseInterface $response The response so far.
     * @return ResponseInterface
     */
    private function ambrosianCalendarResponse(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        // Ambrosian rite has no national calendar layer, but diocesan calendars are
        // supported (Plan 8b): $this->DiocesanData is already populated by
        // loadDiocesanCalendarData() (called unconditionally by handle() before this method), and
        // calculateAmbrosianCalendar() overlays it internally via
        // applyAmbrosianDiocesanCalendar() when a diocese was requested (no-op otherwise).
        // calculateAmbrosianCalendar() is the entire per-run generator: it already runs
        // setAmbrosianHolyDaysOfObligation(), setAmbrosianYearCyclesAndVigils(),
        // calculatePsalterWeek(), and sortLiturgicalEvents() internally (see its docblock),
        // so none of those Roman-branch calls are repeated here.
        $this->Cal = new LiturgicalEventCollection($this->CalendarParams);

        $this->calculateAmbrosianCalendar();

        if ($this->CalendarParams->YearType === YearType::LITURGICAL) {
            // Save the state of the current Calendar calculation
            $CalBackup      = clone( $this->Cal );
            $Messages       = $this->Messages;
            $this->Messages = [];

            // Calculate the calendar for the previous year
            $this->CalendarParams->Year--;
            $this->Cal = new LiturgicalEventCollection($this->CalendarParams);

            $this->calculateAmbrosianCalendar();

            // The Ambrosian liturgical year runs from the First Sunday of Ambrosian Advent of the previous civil year
            // to the day before the First Sunday of Ambrosian Advent of the requested one
            $firstDay     = $this->Cal->getLiturgicalEvent('Advent1')?->date;
            $dayAfterLast = $CalBackup->getLiturgicalEvent('Advent1')?->date;
            if (null === $firstDay || null === $dayAfterLast) {
                throw new \RuntimeException('Missing liturgical event: Advent1.');
            }
            $firstDay     = clone $firstDay;
            $dayAfterLast = clone $dayAfterLast;

            $this->Cal->purgeDataBeforeAdvent();
            $CalBackup->purgeDataAdventChristmas();

            // The messages of either civil year about one day must be about a day of the liturgical year, as in the
            // Roman rite ({@see self::romanCalendarResponse()})
            $this->Messages = self::cropDatedMessages($this->Cal, $this->Messages, $firstDay);
            $Messages       = self::cropDatedMessages($CalBackup, $Messages, null, $dayAfterLast);

            // Now we have to combine the two.
            // The backup (which represents the main portion) should be appended to the calendar that was just generated
            $this->Cal->merge($CalBackup);

            // Reset the year back to the original request before outputting results
            $this->CalendarParams->Year++;

            // Append the messages from the backup calendar (current year) to the current messages (previous year).
            // The messages about one day were cropped to the liturgical year above (cropDatedMessages()); the others,
            //   about the calendar as a whole, are kept.
            array_push($this->Messages, ...$Messages);

            $response = $this->prepareResponseBody($request, $response);
        } else {
            $response = $this->prepareResponseBody($request, $response);
        }

        return $response;
    }

    /**
     * Calculates the Roman calendar, with its national, diocesan and group layers (for a liturgical year, from the two
     * civil years it spans, with the messages about one day cropped to it), and answers with it.
     *
     * @param ServerRequestInterface $request The request.
     * @param ResponseInterface $response The response so far.
     * @return ResponseInterface
     */
    private function romanCalendarResponse(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->Cal = new LiturgicalEventCollection($this->CalendarParams);

        $this->calculateUniversalCalendar();

        // Prepare the localization data for national and diocesan calendars, if applicable
        $this->applyCalendarI18nData();

        $this->applyRomanLayersAndCycles();

        if ($this->CalendarParams->YearType === YearType::LITURGICAL) {
            // Save the state of the current Calendar calculation
            $this->Cal->sortLiturgicalEvents();
            $CalBackup                    = clone( $this->Cal );
            $Messages                     = $this->Messages;
            $this->Messages               = [];
            $this->supersededDecreeEvents = [];
            $this->settledAwayMemorials   = [];

            // Calculate the calendar for the previous year
            $this->CalendarParams->Year--;
            $this->Cal = new LiturgicalEventCollection($this->CalendarParams);

            $this->calculateUniversalCalendar();

            $this->applyRomanLayersAndCycles();
            $this->Cal->sortLiturgicalEvents();

            // The liturgical year runs from the First Sunday of Advent of the previous civil year
            // to the day before the First Sunday of Advent of the requested one
            $firstDay     = $this->Cal->getLiturgicalEvent('Advent1')?->date;
            $dayAfterLast = $CalBackup->getLiturgicalEvent('Advent1')?->date;
            if (null === $firstDay || null === $dayAfterLast) {
                throw new \RuntimeException('Missing liturgical event: Advent1.');
            }
            $firstDay     = clone $firstDay;
            $dayAfterLast = clone $dayAfterLast;

            $this->Cal->purgeDataBeforeAdvent();
            $CalBackup->purgeDataAdventChristmas();

            // The messages of either civil year about one day must be about a day of the liturgical year, and
            // a celebration said to have been added must be in it
            $this->Messages = self::cropDatedMessages($this->Cal, $this->Messages, $firstDay);
            $Messages       = self::cropDatedMessages($CalBackup, $Messages, null, $dayAfterLast);

            // Now we have to combine the two.
            // The backup (which represents the main portion) should be appended to the calendar that was just generated
            $this->Cal->merge($CalBackup);

            // Reset the year back to the original request before outputting results
            $this->CalendarParams->Year++;

            // Append the messages from the backup calendar (current year) to the current messages (previous year).
            // The messages about one day were cropped to the liturgical year above (cropDatedMessages()); the others,
            //   about the calendar as a whole (its settings, its data, the Missals it applies), are kept (#1207).
            array_push($this->Messages, ...$Messages);

            $this->attachMissalEditionNotes();
            $response = $this->prepareResponseBody($request, $response);
        } else {
            $this->Cal->sortLiturgicalEvents();
            $this->attachMissalEditionNotes();
            $response = $this->prepareResponseBody($request, $response);
        }

        return $response;
    }

    /**
     * Roman rite: applies, over the universal calendar of one civil year, the national calendar, the Saturday memorial
     * of the Blessed Virgin Mary, the diocesan calendar and the group members, then sets the seasons, holy days of
     * obligation, year cycles, vigils and psalter weeks, and adds the temporale that group members differ on.
     *
     * @return void
     */
    private function applyRomanLayersAndCycles(): void
    {
        if ($this->CalendarParams->NationalCalendar !== null && $this->NationalData !== null) {
            $this->applyNationalCalendar();
        }

        // :SATURDAY_MEMORIAL_BVM
        $this->calculateSaturdayMemorialBVM();

        if ($this->CalendarParams->DiocesanCalendar !== null && $this->DiocesanData !== null) {
            $this->applyDiocesanCalendar(
                $this->DiocesanData,
                $this->CalendarParams->DiocesanCalendar,
                $this->DioceseName ?? $this->CalendarParams->DiocesanCalendar,
                DiocesanLayerMode::SETTLED
            );
        }
        // the celebrations' dates are settled now: a group's members, shown beside them, and the vigils take their names
        $this->settleMissalEditionNames();

        $this->applyDiocesanGroupMembers();

        $this->Cal->setSeasonsAndHolyDaysOfObligation($this->holyDaysOfObligationFromAdvent());

        $this->Cal->setYearCyclesAndVigils();
        // Dated, so that a liturgical year keeps only the messages about its own days (cropDatedMessages())
        array_push($this->Messages, ...$this->Cal->getMessages());

        // For any celebrations that do not yet have a psalter_week property, make an attempt to calculate the value if applicable
        $this->Cal->calculatePsalterWeek();

        $this->addGroupMembersDifferingTemporale();
    }

    /**
     * A curator note (#1270) as a line of the ICS `X-ALT-DESC` HTML: HTML-escaped without touching apostrophes, then
     * with `\\` and `;` escaped and line breaks written `\\n`, as RFC 5545 asks of a TEXT value (the whole value's commas are escaped afterwards).
     * Exposed for testing.
     */
    public static function icalHtmlNote(string $text): string
    {
        return '<BR>' . strtr(htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML401), [
            '\\'   => '\\\\',
            ';'    => '\;',
            "\r\n" => '\\n',
            "\r"   => '\\n',
            "\n"   => '\\n',
        ]);
    }

    private static function escapeIcal(string $s): string
    {
        $escaped = preg_replace("/\r\n|\r|\n/", '\\n', strtr($s, [
            '\\' => '\\\\',
            ';'  => '\;',
            ','  => '\,',
        ]));
        if (null === $escaped) {
            throw new ServiceUnavailableException('Unable to escape string: ' . $s . ' for ICAL value');
        }
        return $escaped;
    }
}
