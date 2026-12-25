<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Handlers\RegionalDataHandler;
use LiturgicalCalendar\Api\Repositories\OutboxBatchInsertInterface;
use LiturgicalCalendar\Api\Repositories\SourceDataChangeRequestRepository;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\ChangeRequestReview;
use LiturgicalCalendar\Api\Services\SourceData\ChangeRequestSourceDataWriter;
use LiturgicalCalendar\Api\Services\SourceData\SourceDataWriteMode;
use LiturgicalCalendar\Tests\Support\RequiresQueueMode;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The diocesan and wider-region write paths, driven end to end in queue mode.
 *
 * `RegionalDataHandlerTest` deliberately stops short of a completed write: finishing one in
 * disk mode would create real files under `jsondata/sourcedata`. Queue mode is the way to
 * exercise the rest of the path — staging, commit, and the response merge — without the
 * handler touching the filesystem at all, which these tests also assert.
 */
#[CoversClass(RegionalDataHandler::class)]
#[CoversClass(ChangeRequestSourceDataWriter::class)]
#[CoversClass(SourceDataChangeRequestRepository::class)]
#[CoversClass(SourceDataWriteMode::class)]
#[CoversClass(ChangeRequestReview::class)]
final class RegionalDataQueueModeTest extends AbstractHandlerTestCase
{
    use RequiresQueueMode;

    // Declared so a host with no DB_* configuration SKIPS this class rather than erroring out of
    // setUp() on the TRUNCATE below — and, with assertQueueModeIsActive(), so the two ways this
    // suite can lose its safety net are both handled explicitly (#945).
    protected static bool $requiresDatabase = true;

    /** @var array<string, string|false> */
    private array $originalEnv = [];

    protected function setUp(): void
    {
        parent::setUp();

        // AbstractHandlerTestCase does not open a connection of its own here, so this must
        // use the same one the handler writes through or it silently truncates nothing.
        Connection::getInstance()->exec('TRUNCATE TABLE sourcedata_change_requests RESTART IDENTITY CASCADE');

        foreach ([SourceDataWriteMode::FLAG, 'OPENFGA_API_URL', 'OPENFGA_STORE_ID', 'OPENFGA_MODEL_ID'] as $key) {
            $this->originalEnv[$key] = $_ENV[$key] ?? false;
        }

        // A store id that does not exist, so every FGA check fails fast and
        // ChangeRequestReview::administers() returns false. Submissions therefore stay
        // `submitted` rather than being auto-approved, which is what these assertions read.
        $_ENV[SourceDataWriteMode::FLAG] = 'true';
        $_ENV['OPENFGA_API_URL']         = 'http://localhost:8083';
        $_ENV['OPENFGA_STORE_ID']        = 'no-such-store-regional-queue-test';
        $_ENV['OPENFGA_MODEL_ID']        = 'no-such-model-regional-queue-test';

        // Every "the file is still on disk" assertion below depends on this, and one of these
        // tests DELETEs a real tracked national calendar. Confirm the mode before any of them
        // can act on it, rather than after (#945).
        self::assertQueueModeIsActive();
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnv as $key => $value) {
            if (false === $value) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $value;
            }
        }
        $this->originalEnv = [];

        parent::tearDown();
    }

    /**
     * A diocese with a schema-valid name (the enum in CommonDef.json lists real dioceses)
     * that has no calendar in the tree yet, so PUT is a genuine create rather than a conflict.
     *
     * @return array<string,mixed>
     */
    private static function newDiocesanPayload(): array
    {
        return [
            'litcal'   => [
                [
                    'liturgical_event' => [
                        'event_key' => 'StsProtaseGervase',
                        'color'     => ['red'],
                        'grade'     => 3,
                        'common'    => ['Proper'],
                        'day'       => 19,
                        'month'     => 6,
                    ],
                    'metadata'         => ['since_year' => 2024, 'form_rownum' => 0],
                ],
            ],
            'metadata' => [
                'nation'       => 'US',
                'diocese_id'   => 'albany_us',
                'diocese_name' => 'Diocese of Albany (New York)',
                'locales'      => ['en_US'],
                'timezone'     => 'America/New_York',
                'rite'         => 'roman',
            ],
            'i18n'     => [
                'en_US' => ['StsProtaseGervase' => 'Saints Gervase and Protase'],
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function diocesanPayload(): array
    {
        return [
            'litcal'   => [
                [
                    'liturgical_event' => [
                        'event_key' => 'StsProtaseGervase',
                        'color'     => ['morello'],
                        'grade'     => 3,
                        'common'    => ['Proper'],
                        'day'       => 19,
                        'month'     => 6,
                    ],
                    'metadata'         => ['since_year' => 2024, 'form_rownum' => 0],
                ],
            ],
            'metadata' => [
                'nation'       => 'IT',
                'diocese_id'   => 'novara_it',
                'diocese_name' => 'Diocesi di Novara',
                'locales'      => ['it_IT'],
                'timezone'     => 'Europe/Rome',
                'rite'         => 'ambrosian',
            ],
            'i18n'     => [
                'it_IT' => ['StsProtaseGervase' => 'Santi Protaso e Gervaso'],
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function widerRegionPayload(string $region = 'europe'): array
    {
        return [
            'litcal'             => [
                [
                    'liturgical_event' => ['event_key' => 'StBenedict', 'grade' => 4],
                    'metadata'         => [
                        'action'       => 'makePatron',
                        'since_year'   => 1964,
                        'url'          => 'https://www.vatican.va/',
                        'url_lang_map' => ['it' => 'it', 'la' => 'la'],
                        'reason'       => 'Recorded as a patron of Europe.',
                    ],
                ],
            ],
            'national_calendars' => ['Italy' => 'IT', 'France' => 'FR'],
            'metadata'           => [
                'wider_region' => $region,
                'locales'      => ['it_IT'],
            ],
            'i18n'               => [
                'it_IT' => ['StBenedict' => 'San Benedetto'],
            ],
        ];
    }

    /**
     * A schema-valid national-calendar PUT payload for Malta (MT), which has no calendar in the
     * bundled source data. Declares `wider_regions: ['Europe']`.
     *
     * @return array<string,mixed>
     */
    private static function newNationalPayload(): array
    {
        return [
            'litcal'   => [
                [
                    'liturgical_event' => ['event_key' => 'StGeorgeMartyr', 'grade' => 4],
                    'metadata'         => [
                        'action'     => 'makePatron',
                        'since_year' => 1868,
                        'url'        => 'https://www.vatican.va/',
                        'reason'     => 'Recorded as a patron of the nation.',
                    ],
                ],
            ],
            'settings' => [
                'epiphany'               => 'JAN6',
                'ascension'              => 'SUNDAY',
                'corpus_christi'         => 'SUNDAY',
                'eternal_high_priest'    => false,
                'holydays_of_obligation' => [
                    'Christmas'            => true,
                    'Epiphany'             => false,
                    'Ascension'            => false,
                    'CorpusChristi'        => false,
                    'MaryMotherOfGod'      => true,
                    'ImmaculateConception' => true,
                    'Assumption'           => true,
                    'StJoseph'             => false,
                    'StsPeterPaulAp'       => false,
                    'AllSaints'            => false,
                ],
            ],
            'metadata' => [
                'nation'        => 'MT',
                'wider_regions' => ['europe'],
                'missals'       => ['IT_1983'],
                'locales'       => ['en_MT'],
            ],
            'i18n'     => [
                'en_MT' => ['StGeorgeMartyr' => 'Saint George, Martyr, Patron of Malta'],
            ],
        ];
    }

    /**
     * Builds a handler with a mock outbox repository that captures every inserted row without
     * processing it (#1005).
     *
     * @param array<int,string> $path
     * @return array{0: RegionalDataHandler, 1: \ArrayObject<int, array<string,mixed>>}
     */
    private function handlerCapturingOutbox(array $path): array
    {
        $handler  = new RegionalDataHandler($path);
        $captured = new \ArrayObject();
        // A stub, not a mock: nothing here asserts on the call itself — only the rows it
        // captures, which the calling test inspects afterwards.
        $repo = $this->createStub(OutboxBatchInsertInterface::class);
        $repo->method('insertBatch')->willReturnCallback(static function (array $rows) use ($captured): array {
            foreach ($rows as $row) {
                $captured->append($row);
            }
            return range(1, count($rows));
        });
        $handler->setOutboxRepository($repo);

        return [$handler, $captured];
    }

    /** @return array<int, array<string, mixed>> */
    private function pendingRows(): array
    {
        $stmt = Connection::getInstance()->query(
            'SELECT path, resource_type, resource_id, review_status FROM sourcedata_change_requests ORDER BY path'
        );

        /** @var array<int, array<string, mixed>> $rows */
        $rows = false === $stmt ? [] : $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param array<string,mixed> $body
     */
    private static function assertQueued(array $body, string $expectedResourceId): void
    {
        self::assertSame('submitted', $body['disposition'] ?? null);
        self::assertIsArray($body['change_request'] ?? null);
        /** @var array<string,mixed> $changeRequest */
        $changeRequest = $body['change_request'];
        self::assertArrayHasKey('batch_id', $changeRequest);
        self::assertIsArray($changeRequest['resource'] ?? null);
        /** @var array<string,mixed> $resource */
        $resource = $changeRequest['resource'];
        self::assertSame($expectedResourceId, $resource['id'] ?? null);
    }

    public function testCreatingADiocesanCalendarIsQueuedAndWritesNothingToDisk(): void
    {
        $onDisk = 'jsondata/sourcedata/rite/roman/calendars/dioceses/US/albany_us';
        self::assertDirectoryDoesNotExist($onDisk, 'fixture assumption: this diocese has no calendar yet');

        $response = ( new RegionalDataHandler(['diocese', 'albany_us']) )
            ->handle($this->withOidcUser($this->requestFor('PUT', '/data/diocese/albany_us', [], self::newDiocesanPayload()), 'editor-1'));

        $body = $this->decodeJsonBody($response);

        self::assertSame(201, $response->getStatusCode());
        // The pre-existing success body survives; the change-request keys are merged onto it.
        self::assertArrayHasKey('success', $body);
        self::assertArrayHasKey('data', $body);
        self::assertQueued($body, 'roman/albany_us');

        // Queue mode must not have touched the filesystem — not even the directory tree,
        // which the handler used to create up front before the writer took that over.
        self::assertDirectoryDoesNotExist($onDisk);

        $rows = $this->pendingRows();
        self::assertNotSame([], $rows, 'the calendar and its i18n file must both be queued');
        foreach ($rows as $row) {
            self::assertSame('diocesan_calendar', $row['resource_type']);
            self::assertSame('submitted', $row['review_status']);
        }
    }

    public function testUpdatingADiocesanCalendarIsQueued(): void
    {
        $response = ( new RegionalDataHandler(['diocese', 'novara_it'], Rite::AMBROSIAN) )
            ->handle($this->withOidcUser($this->requestFor('PATCH', '/data/diocese/novara_it', ['Accept-Language' => 'it-IT'], self::diocesanPayload()), 'editor-1'));

        $body = $this->decodeJsonBody($response);

        // PATCH updates an existing calendar, so it answers 200 OK; only PUT answers 201.
        self::assertSame(200, $response->getStatusCode());
        self::assertQueued($body, 'ambrosian/novara_it');
        self::assertNotSame([], $this->pendingRows());
    }

    /**
     * A settings history that is still awaiting review is not on disk yet, and the same editor's next save, from a
     * client that doesn't know of it, must not drop it (#1153).
     */
    public function testAPendingSettingsHistorySurvivesTheSameEditorsNextSave(): void
    {
        $history = [['until_year' => 2004, 'ascension' => 'SUNDAY']];
        $patch   = function (array $payload): mixed {
            $response = ( new RegionalDataHandler(['diocese', 'novara_it'], Rite::AMBROSIAN) )
                ->handle($this->withOidcUser($this->requestFor('PATCH', '/data/diocese/novara_it', ['Accept-Language' => 'it-IT'], $payload), 'editor-1'));
            self::assertSame(200, $response->getStatusCode());

            $stmt = Connection::getInstance()->query(
                "SELECT content FROM sourcedata_change_requests WHERE path NOT LIKE '%/i18n/%' AND review_status = 'submitted'"
            );
            self::assertNotFalse($stmt);
            $contents = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            self::assertCount(1, $contents);
            $queued = json_decode((string) $contents[0], true);
            self::assertIsArray($queued);
            return $queued['settings_history'] ?? null;
        };

        self::assertSame($history, $patch(self::diocesanPayload() + ['settings_history' => $history]));
        self::assertSame($history, $patch(self::diocesanPayload()));
        self::assertSame([], $patch(self::diocesanPayload() + ['settings_history' => []]));
        self::assertSame([], $patch(self::diocesanPayload()), 'a pending removal must hold too');
    }

    public function testCreatingAWiderRegionCalendarIsQueued(): void
    {
        // Americas, Asia and Europe are in the tree; Africa is a valid name with no resource.
        $response = ( new RegionalDataHandler(['widerregion', 'africa']) )
            ->handle($this->withOidcUser($this->requestFor('PUT', '/data/widerregion/africa', [], self::widerRegionPayload('africa')), 'editor-1'));

        $body = $this->decodeJsonBody($response);

        self::assertSame(201, $response->getStatusCode());
        // widerRegion() takes no Rite: a wider region is a layer above national calendars,
        // and its object id is qualified with the Roman rite by construction.
        self::assertQueued($body, 'roman/africa');

        foreach ($this->pendingRows() as $row) {
            self::assertSame('wider_region', $row['resource_type']);
        }
    }

    public function testUpdatingAWiderRegionCalendarIsQueued(): void
    {
        $response = ( new RegionalDataHandler(['widerregion', 'europe']) )
            ->handle($this->withOidcUser($this->requestFor('PATCH', '/data/widerregion/europe', ['Accept-Language' => 'it-IT'], self::widerRegionPayload()), 'editor-1'));

        $body = $this->decodeJsonBody($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertQueued($body, 'roman/europe');
        self::assertNotSame([], $this->pendingRows());
    }

    /**
     * The handler-level counterpart to
     * RegionalDataChangeRequestTest::testDeletingACalendarFlagsTheBatchAsAResourceDeletion(): this
     * proves `RegionalDataHandler::deleteCalendar()` itself passes `deletesResource: true` through
     * to the writer, not merely that the writer honours the flag when handed it directly.
     *
     * Croatia (HR) is reused from RegionalDataHandlerTest's disk-mode delete fixtures: it has no
     * diocesan calendars in the bundled source data, so the "diocesan calendars depend on this
     * nation" pre-check passes cleanly. Unlike those disk-mode tests, queue mode never touches the
     * filesystem, so there is nothing to back up or restore here.
     */
    public function testDeletingANationalCalendarIsQueuedAndFlaggedAsAResourceDeletion(): void
    {
        $onDisk = Router::$apiFilePath . 'jsondata/sourcedata/rite/roman/calendars/nations/HR/HR.json';
        self::assertFileExists($onDisk, 'fixture assumption: HR has a national calendar on disk');

        $response = ( new RegionalDataHandler(['nation', 'HR']) )
            ->handle($this->withOidcUser($this->requestFor('DELETE', '/data/nation/HR'), 'editor-1'));

        $body = $this->decodeJsonBody($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertQueued($body, 'roman/HR');

        // Queue mode must not have touched the filesystem.
        self::assertFileExists($onDisk);

        $rows = $this->pendingRows();
        self::assertNotSame([], $rows, 'the calendar and its i18n file must both be queued');
        foreach ($rows as $row) {
            self::assertSame('national_calendar', $row['resource_type']);
        }

        self::assertIsArray($body['change_request'] ?? null);
        /** @var array<string,mixed> $changeRequest */
        $changeRequest = $body['change_request'];
        self::assertIsString($changeRequest['batch_id'] ?? null);

        $repo = new SourceDataChangeRequestRepository();
        foreach ($repo->getBatch($changeRequest['batch_id']) as $batchRow) {
            self::assertTrue(
                $batchRow['metadata']['deletes_resource'] ?? false,
                'every row of a resource-deletion batch must carry the flag'
            );
        }
    }

    /**
     * A queued national PUT has not been applied — the calendar and its wider-region
     * membership do not exist yet, only a pending change request does — so it must not
     * enqueue any `member_nation` outbox rows. MergePollRunner syncs membership once the
     * change request is later merged (#1005).
     *
     * Unlike the disk-mode outbox-capturing tests in RegionalDataHandlerTest, this call is
     * NOT wrapped in withoutEnv() for the OPENFGA_* vars: queue mode itself
     * (SourceDataWriteMode::changeRequestsEnabled()) requires OpenFgaClient::isConfigured()
     * to be true to engage at all (see stackAvailable()). Clearing those vars for the
     * duration of the request would silently fall back to disk mode and write a real MT
     * calendar into the tracked source tree instead of queuing it — confirmed by
     * `git status` after an earlier draft of this test did exactly that. setUp() already
     * points OPENFGA_STORE_ID at a nonexistent store, which keeps isConfigured() true (so
     * queue mode engages) while making every live FGA check fail closed (so the request is
     * never auto-approved) — nothing here reaches syncWiderRegionMembership() in the first
     * place, since it is gated on `disposition === 'applied'` and a queued write is
     * 'submitted'.
     */
    public function testQueuedNationalCreateEnqueuesNoOutboxRows(): void
    {
        [$handler, $rows] = $this->handlerCapturingOutbox(['nation', 'MT']);

        $response = $handler->handle($this->withOidcUser($this->requestFor('PUT', '/data/nation/MT', [], self::newNationalPayload()), 'editor-1'));

        $body = $this->decodeJsonBody($response);
        self::assertSame(201, $response->getStatusCode());
        self::assertQueued($body, 'roman/MT');

        self::assertCount(0, $rows);
    }
}
