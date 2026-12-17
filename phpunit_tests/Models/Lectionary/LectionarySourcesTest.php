<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Lectionary;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Models\Lectionary\LectionarySources;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\TestCase;

/**
 * The resolver from an event to its readings page on a bishops' conference site (#1074).
 */
final class LectionarySourcesTest extends TestCase
{
    private const USCCB_DAY = 'https://bible.usccb.org/bible/readings/';
    private const CEI_DAY   = 'https://www.chiesacattolica.it/liturgia-del-giorno/?data-liturgia=';

    private static function sources(): LectionarySources
    {
        return LectionarySources::fromArray(self::data());
    }

    /**
     * @return array<string, array{day_page:string, linked_page:string, first_date:string, last_date:string, calendars:list<string>, pages:array<string,string|array<string,string>>}>
     */
    private static function data(): array
    {
        return [
            'usccb' => [
                'day_page'    => 'https://bible.usccb.org/bible/readings/{MM}{DD}{YY}.cfm',
                'linked_page' => 'https://bible.usccb.org/bible/readings/{page}',
                'first_date'  => '2013-01-01',
                'last_date'   => '2027-12-01',
                'calendars'   => ['US'],
                'pages'       => [
                    'StGregoryGreat'   => '0903-memorial-gregory.cfm',
                    'Assumption_vigil' => '{day}-Vigil.cfm',
                    'Advent1_vigil'    => ['A' => 'vigil-a.cfm', 'C' => 'vigil-c.cfm'],
                ],
            ],
            'cei'   => [
                'day_page'    => 'https://www.chiesacattolica.it/liturgia-del-giorno/?data-liturgia={YYYY}{MM}{DD}',
                'linked_page' => 'https://www.chiesacattolica.it/liturgia-del-giorno/?data-liturgia={YYYY}{MM}{DD}#{page}',
                'first_date'  => '2016-01-01',
                'last_date'   => '2027-02-03',
                'calendars'   => ['IT'],
                'pages'       => [
                    'StBlase'     => ['I' => '607', 'II' => '119'],
                    'StAmbrose'   => ['II' => '29'],
                    'OrdSunday13' => ['A' => '847'],
                    'StAnsgar'    => ['II' => '120'],
                ],
            ],
        ];
    }

    private static function d(string $ymd): \DateTimeImmutable
    {
        return new \DateTimeImmutable($ymd . 'T00:00:00+00:00');
    }

    public function testUsDayPage(): void
    {
        $this->assertSame(
            self::USCCB_DAY . '100625.cfm',
            self::sources()->urlFor('US', Rite::ROMAN, 'OrdWeekday27Monday', self::d('2025-10-06'), false)
        );
    }

    public function testUsMemorialPage(): void
    {
        $this->assertSame(
            self::USCCB_DAY . '0903-memorial-gregory.cfm',
            self::sources()->urlFor('US', Rite::ROMAN, 'StGregoryGreat', self::d('2025-09-03'), false)
        );
    }

    public function testItSectionFragmentByWeekdayCycle(): void
    {
        $this->assertSame(self::CEI_DAY . '20250203#607', self::sources()->urlFor('IT', Rite::ROMAN, 'StBlase', self::d('2025-02-03'), false));
        $this->assertSame(self::CEI_DAY . '20240203#119', self::sources()->urlFor('IT', Rite::ROMAN, 'StBlase', self::d('2024-02-03'), false));
    }

    public function testAdventDateUsesNextLiturgicalYear(): void
    {
        $this->assertSame(self::CEI_DAY . '20251207#29', self::sources()->urlFor('IT', Rite::ROMAN, 'StAmbrose', self::d('2025-12-07'), false));
        $this->assertSame(2026, LectionarySources::liturgicalYearOf(self::d('2025-12-07')));
        $this->assertSame(2025, LectionarySources::liturgicalYearOf(self::d('2025-11-29')));
        $this->assertSame(2026, LectionarySources::liturgicalYearOf(self::d('2025-11-30')));
        $this->assertSame(2023, LectionarySources::liturgicalYearOf(self::d('2022-11-27')));
        $this->assertSame(2022, LectionarySources::liturgicalYearOf(self::d('2022-11-26')));
    }

    public function testSundayCycle(): void
    {
        $this->assertSame(self::CEI_DAY . '20230702#847', self::sources()->urlFor('IT', Rite::ROMAN, 'OrdSunday13', self::d('2023-07-02'), false));
        $this->assertSame(self::CEI_DAY . '20240630', self::sources()->urlFor('IT', Rite::ROMAN, 'OrdSunday13', self::d('2024-06-30'), false));
    }

    public function testMissingCycleFallsBackToDayPage(): void
    {
        $this->assertSame(self::CEI_DAY . '20250203', self::sources()->urlFor('IT', Rite::ROMAN, 'StAnsgar', self::d('2025-02-03'), false));
    }

    public function testVigilWithoutPageHasNoLink(): void
    {
        $this->assertNull(self::sources()->urlFor('US', Rite::ROMAN, 'Christmas_vigil', self::d('2026-12-24'), true));
    }

    /**
     * A vigil that takes its celebration's readings links what the celebration links, in the
     * celebration's cycle: the Saturday evening Mass before the 13th Sunday of year A links the
     * Sunday's page and its section.
     */
    public function testVigilSharingItsCelebrationsReadingsLinksTheCelebration(): void
    {
        $s = self::sources();
        $this->assertSame(
            self::CEI_DAY . '20230702#847',
            $s->urlFor('IT', Rite::ROMAN, 'OrdSunday13_vigil', self::d('2023-07-01'), true, false, 'OrdSunday13')
        );
        $this->assertSame(
            self::USCCB_DAY . '081626.cfm',
            $s->urlFor('US', Rite::ROMAN, 'OrdSunday20_vigil', self::d('2026-08-15'), true, false, 'OrdSunday20')
        );
        // An entry of the vigil's own wins over its celebration's.
        $this->assertSame(
            self::USCCB_DAY . '081526-Vigil.cfm',
            $s->urlFor('US', Rite::ROMAN, 'Assumption_vigil', self::d('2026-08-14'), true, false, 'Assumption')
        );
    }

    public function testVigilPageUsesNextDay(): void
    {
        $this->assertSame(
            self::USCCB_DAY . '081526-Vigil.cfm',
            self::sources()->urlFor('US', Rite::ROMAN, 'Assumption_vigil', self::d('2026-08-14'), true)
        );
    }

    /**
     * A vigil Mass is dated the evening before its celebration, but it belongs to the
     * celebration: the vigil of the First Sunday of Advent already takes the new Sunday cycle.
     */
    public function testVigilTakesTheCycleOfItsCelebration(): void
    {
        $this->assertSame(
            self::USCCB_DAY . 'vigil-a.cfm',
            self::sources()->urlFor('US', Rite::ROMAN, 'Advent1_vigil', self::d('2025-11-29'), true)
        );
    }

    /**
     * The range is the range of the days the site publishes, and a vigil's readings are on its
     * celebration's day.
     */
    public function testVigilRangeIsItsCelebrationsDay(): void
    {
        $s = self::sources();
        $this->assertNull($s->urlFor('US', Rite::ROMAN, 'Assumption_vigil', self::d('2027-12-01'), true));
        $this->assertSame(self::USCCB_DAY . '010113-Vigil.cfm', $s->urlFor('US', Rite::ROMAN, 'Assumption_vigil', self::d('2012-12-31'), true));
    }

    public function testValidDataHasNoProblems(): void
    {
        $this->assertSame([], LectionarySources::problems(self::data()));
    }

    public function testANationFollowedByTwoSourcesIsAProblem(): void
    {
        $data                       = self::data();
        $data['cei']['calendars'][] = 'US';
        $this->assertSame(['US is followed by more than one source: usccb, cei'], LectionarySources::problems($data));
    }

    public function testAnInvertedRangeIsAProblem(): void
    {
        $data                      = self::data();
        $data['cei']['first_date'] = '2027-02-04';
        $this->assertSame(['cei: first_date 2027-02-04 is after last_date 2027-02-03'], LectionarySources::problems($data));
    }

    public function testTheRealSidecarHasNoProblems(): void
    {
        $path = dirname(__DIR__, 3) . '/jsondata/sourcedata/rite/roman/lectionary_sources.json';
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);
        $this->assertSame([], LectionarySources::problems($data));
    }

    public function testRangeIsInclusive(): void
    {
        $s = self::sources();
        $this->assertSame(self::USCCB_DAY . '120127.cfm', $s->urlFor('US', Rite::ROMAN, 'AdventWeekday1Wednesday', self::d('2027-12-01'), false));
        $this->assertNull($s->urlFor('US', Rite::ROMAN, 'AdventWeekday1Thursday', self::d('2027-12-02'), false));
        $this->assertSame(self::USCCB_DAY . '010113.cfm', $s->urlFor('US', Rite::ROMAN, 'MotherGod', self::d('2013-01-01'), false));
        $this->assertNull($s->urlFor('US', Rite::ROMAN, 'Christmas7', self::d('2012-12-31'), false));
    }

    public function testOtherNationOrRiteHasNoLink(): void
    {
        $this->assertNull(self::sources()->urlFor('CA', Rite::ROMAN, 'OrdWeekday27Monday', self::d('2025-10-06'), false));
        $this->assertNull(self::sources()->urlFor('IT', Rite::AMBROSIAN, 'StBlase', self::d('2025-02-03'), false));
    }

    /**
     * A memorial reduced to a commemoration (St John of God on a Lenten weekday) is celebrated
     * with the weekday's readings, which are on the day page, not on the memorial's own page.
     */
    public function testCommemorationLinksTheDayPage(): void
    {
        $this->assertSame(
            self::USCCB_DAY . '090323.cfm',
            self::sources()->urlFor('US', Rite::ROMAN, 'StGregoryGreat', self::d('2023-09-03'), false, true)
        );
    }

    public function testFromFileReadsTheRealSidecar(): void
    {
        $path = dirname(__DIR__, 3) . '/jsondata/sourcedata/rite/roman/lectionary_sources.json';
        $this->assertSame(
            self::USCCB_DAY . '0903-memorial-gregory.cfm',
            LectionarySources::fromFile($path)->urlFor('US', Rite::ROMAN, 'StGregoryGreat', self::d('2025-09-03'), false)
        );
    }

    public function testFromFileRejectsAMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        LectionarySources::fromFile('/nonexistent/lectionary_sources.json');
    }

    public function testWriteAtomicallyReplacesTheFileAndKeepsItsMode(): void
    {
        $folder = sys_get_temp_dir() . '/litcal-sources-' . bin2hex(random_bytes(4));
        mkdir($folder);
        $path = $folder . '/lectionary_sources.json';
        try {
            file_put_contents($path, '{"old":true}');
            chmod($path, 0644);
            self::assertTrue(LectionarySources::writeAtomically($path, '{"new":true}'));
            self::assertSame('{"new":true}', file_get_contents($path));
            clearstatcache();
            self::assertSame(0644, fileperms($path) & 0777);
            self::assertSame(['lectionary_sources.json'], array_values(array_diff((array) scandir($folder), ['.', '..'])), 'no temporary file is left behind');
        } finally {
            @unlink($path);
            @rmdir($folder);
        }
    }

    /**
     * A write that cannot complete leaves the original intact, rather than truncated.
     */
    public function testWriteAtomicallyKeepsTheOriginalWhenTheFolderIsNotWritable(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('root ignores folder permissions');
        }
        $folder = sys_get_temp_dir() . '/litcal-sources-' . bin2hex(random_bytes(4));
        mkdir($folder);
        $path = $folder . '/lectionary_sources.json';
        file_put_contents($path, '{"old":true}');
        chmod($folder, 0555);
        try {
            self::assertFalse(LectionarySources::writeAtomically($path, '{"new":true}'));
            self::assertSame('{"old":true}', file_get_contents($path));
        } finally {
            chmod($folder, 0755);
            @unlink($path);
            @rmdir($folder);
        }
    }

    /**
     * The scripts validate what they are about to write: a `pages` value that is neither a page
     * nor a map of cycles is refused, and the real sidecar passes.
     */
    public function testSchemaViolationCatchesAMalformedPagesValue(): void
    {
        // Pin the project root the schema and the sidecar resolve against: run alone nothing has
        // set it, and another test may have left it pointing elsewhere. Restored afterwards.
        $rootProperty        = new \ReflectionProperty(Router::class, 'apiFilePath');
        $savedRoot           = $rootProperty->isInitialized() ? Router::$apiFilePath : null;
        Router::$apiFilePath = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
        try {
            $this->assertSchemaViolationCatchesAMalformedPagesValue();
        } finally {
            if ($savedRoot !== null) {
                Router::$apiFilePath = $savedRoot;
            }
        }
    }

    private function assertSchemaViolationCatchesAMalformedPagesValue(): void
    {
        $data                            = self::data();
        $data['cei']['pages']['StBlase'] = 42;
        $violation                       = LectionarySources::schemaViolation((string) json_encode($data));
        self::assertNotNull($violation);
        self::assertStringContainsString('StBlase', $violation);

        $real = (string) file_get_contents(JsonData::LECTIONARY_SOURCES_FILE->path());
        self::assertNull(LectionarySources::schemaViolation($real));
    }
}
