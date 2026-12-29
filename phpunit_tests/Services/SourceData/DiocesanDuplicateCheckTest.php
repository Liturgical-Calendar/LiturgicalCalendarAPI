<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\SourceData;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\SourceData\DiocesanDuplicateCheck;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The check behind `composer lint:diocesan-duplicates`, run against a shadow copy of the project root whose diocese of
 * Charlottetown (Canada) gains crafted rows.
 */
#[CoversClass(DiocesanDuplicateCheck::class)]
final class DiocesanDuplicateCheckTest extends TestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    private static string $savedRoot = '';

    /** @var array{failures:list<string>,warnings:list<string>,skipped:list<string>,checked:int}|null */
    private static ?array $report = null;

    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
        self::$savedRoot     = Router::$apiFilePath;
        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-diocesan-duplicates');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        // Canada, in the shadow copy: St Athanasius moved from 2 to 4 May for 2026 only (until_year 2027), and a
        // celebration whose name changes in 2010 (two rows of one key, each with its own name_key)
        $nationFile = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'CA']);
        $nation     = json_decode((string) file_get_contents($nationFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($nation) || !is_array($nation['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$nationFile}");
        }
        $nation['litcal'][] = [
            'liturgical_event' => ['event_key' => 'StAthanasius', 'day' => 4, 'month' => 5],
            'metadata'         => ['action' => 'moveEvent', 'since_year' => 2026, 'until_year' => 2027, 'missal' => 'CA_2011', 'reason' => 'test']
        ];
        foreach ([['TestRenamed_2000', 2000, 2010], ['TestRenamed_2010', 2010, null]] as [$nameKey, $since, $until]) {
            $metadata = ['action' => 'createNew', 'since_year' => $since];
            if (null !== $until) {
                $metadata['until_year'] = $until;
            }
            $nation['litcal'][] = [
                'liturgical_event' => ['event_key' => 'TestRenamed', 'name_key' => $nameKey, 'day' => 9, 'month' => 9, 'color' => ['white'], 'grade' => 2, 'common' => ['Proper']],
                'metadata'         => $metadata
            ];
        }
        file_put_contents($nationFile, json_encode($nation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'CA', '{locale}' => $locale]);
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            $i18n['TestRenamed_2000'] = 'Saint Testius of Exampleton';
            $i18n['TestRenamed_2010'] = 'Saint Testius Benincasa of Exampleton';
            file_put_contents($i18nFile, json_encode($i18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        $dioceseFile = strtr(
            JsonData::DIOCESAN_CALENDAR_FILE->path(),
            ['{nation}' => 'CA', '{diocese}' => 'charlo_ca', '{diocese_name}' => 'Charlottetown']
        );
        $diocese     = json_decode((string) file_get_contents($dioceseFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($diocese) || !is_array($diocese['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$dioceseFile}");
        }
        $rows = [
            // A decree's celebration (St John Paul II, 22 October, from 2014) under a key of the diocese's own
            'TestPopeJohnPaul'       => [22, 10, 2015, null, 'Saint John Paul II, Pope'],
            // The same, but only in years before the decree
            'TestPopeJohnPaulOld'    => [22, 10, 1990, 2013, 'Saint John Paul II, Pope'],
            // The general key with a diocesan suffix
            'StCajetan_charlo'       => [7, 8, 1970, null, 'Cajetan of the diocese'],
            // A name only like the general one
            'TestCajetanThiene'      => [7, 8, 1970, null, 'Saint Cajetan of Thiene'],
            // St Jane Frances de Chantal, whom the engine moves from 12 December to 12 August from 2002
            'TestJaneFrancesMoved'   => [12, 8, 2010, null, 'Saint Jane Frances de Chantal, Religious'],
            // The 2002 edition is in force from 22 June 2000 (#1325): St Jane Frances is on 12 August from 2000, but
            // St Adalbert (23 April) only from 2001
            'TestJaneFrances2000'    => [12, 8, 2000, 2001, 'Saint Jane Frances de Chantal, Religious'],
            'TestAdalbert2000'       => [23, 4, 2000, 2001, 'Saint Adalbert, Bishop and Martyr'],
            'TestAdalbert2001'       => [23, 4, 2001, 2002, 'Saint Adalbert, Bishop and Martyr'],
            // Only like her in English, the first locale, but named exactly as she is in French
            'TestJaneFrancesLocales' => [12, 8, 2010, null, ['en_CA' => 'Saint Jane Frances de Chantal and her companions', 'fr_CA' => 'Sainte Jeanne-Françoise de Chantal, religieuse']],
            // St Raymond of Penyafort, whom Canada moves from 7 to 8 January from 2011
            'TestRaymondMoved'       => [8, 1, 2015, null, 'Saint Raymond of Penyafort, Priest'],
            // St Athanasius: on 4 May in the one year of the move, and on 2 May again after it
            'TestAthanasiusMoved'    => [4, 5, 2026, 2027, 'Saint Athanasius, Bishop and Doctor of the Church'],
            'TestAthanasiusBack'     => [2, 5, 2027, null, 'Saint Athanasius, Bishop and Doctor of the Church'],
            'TestAthanasiusAfter'    => [4, 5, 2027, null, 'Saint Athanasius, Bishop and Doctor of the Church'],
            // Across both of the national celebration's names, with the later one (the earlier only resembles it)
            'TestRenamedDiocesan'    => [9, 9, 2005, null, 'Saint Testius Benincasa of Exampleton'],
        ];
        $names = [];
        foreach ($rows as $key => [$day, $month, $since, $until, $name]) {
            $metadata = ['since_year' => $since, 'form_rownum' => 99];
            if (null !== $until) {
                $metadata['until_year'] = $until;
            }
            $diocese['litcal'][] = [
                'liturgical_event' => ['event_key' => $key, 'color' => ['white'], 'grade' => 2, 'common' => ['Proper'], 'day' => $day, 'month' => $month],
                'metadata'         => $metadata
            ];
            $names[$key]         = $name;
        }
        // Dated by strtotime: on 22 October in 2012, but the decree's St John Paul II is only from 2014, when the row
        // falls on 20 October
        $diocese['litcal'][]     = [
            'liturgical_event' => ['event_key' => 'TestPopeMobile', 'color' => ['white'], 'grade' => 2, 'common' => ['Proper'], 'strtotime' => 'monday after October 15'],
            'metadata'         => ['since_year' => 2012, 'until_year' => 2015, 'form_rownum' => 99]
        ];
        $names['TestPopeMobile'] = 'Saint John Paul II, Pope';
        // Canada's Labour Day is itself dated by strtotime, from 2016
        $diocese['litcal'][]    = [
            'liturgical_event' => ['event_key' => 'TestLabourDay', 'color' => ['white'], 'grade' => 2, 'common' => ['Proper'], 'strtotime' => 'first monday of september'],
            'metadata'         => ['since_year' => 2017, 'form_rownum' => 99]
        ];
        $names['TestLabourDay'] = 'Labour Day';
        // The same, in years only an explicitly bounded row reaches: the national row must be dated in them too
        $diocese['litcal'][]          = [
            'liturgical_event' => ['event_key' => 'TestLabourDayFuture', 'color' => ['white'], 'grade' => 2, 'common' => ['Proper'], 'strtotime' => 'first monday of september'],
            'metadata'         => ['since_year' => 2100, 'until_year' => 2104, 'form_rownum' => 99]
        ];
        $names['TestLabourDayFuture'] = 'Labour Day';
        // St Cajetan on 7 August, in years beyond any horizon the check could assume
        $diocese['litcal'][]        = [
            'liturgical_event' => ['event_key' => 'TestCajetanFuture', 'color' => ['white'], 'grade' => 2, 'common' => ['Proper'], 'strtotime' => 'August 7'],
            'metadata'         => ['since_year' => 2100, 'until_year' => 2102, 'form_rownum' => 99]
        ];
        $names['TestCajetanFuture'] = 'Saint Cajetan, Priest';
        file_put_contents($dioceseFile, json_encode($diocese, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => 'CA', '{diocese}' => 'charlo_ca', '{locale}' => $locale]);
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            $localeNames = array_map(static fn (string|array $name): string => is_array($name) ? $name[$locale] : $name, $names);
            file_put_contents($i18nFile, json_encode($i18n + $localeNames, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        // A national Missal applies from the day it is in force (#1325): the US 2011 edition from 27 November 2011,
        // so its St Damien de Veuster (10 May) only from 2012; the Italian 1983 edition until 22 June 2000, so its
        // celebrations after 22 June for the last time in 1999. Every saint of its own after 22 June is also in a
        // general edition or the national calendar, so the shadow copy gains one
        $missalFile = strtr(JsonData::MISSAL_FILE->path(), ['{missal_folder}' => 'propriumdesanctis_IT_1983']);
        $missal     = json_decode((string) file_get_contents($missalFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($missal)) {
            throw new \RuntimeException("No rows in {$missalFile}");
        }
        $missal[] = ['month' => 9, 'day' => 1, 'event_key' => 'TestItalianSaint', 'grade' => 2, 'grade_display' => null, 'common' => ['Proper'], 'calendar' => 'IT', 'color' => ['white']];
        file_put_contents($missalFile, json_encode($missal, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $missalI18nFile = dirname($missalFile) . '/i18n/it_IT.json';
        $missalI18n     = json_decode((string) file_get_contents($missalI18nFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($missalI18n)) {
            throw new \RuntimeException("No translations in {$missalI18nFile}");
        }
        $missalI18n['TestItalianSaint'] = 'San Testio di Esempio, sacerdote';
        file_put_contents($missalI18nFile, json_encode($missalI18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        self::addDiocesanRows('US', 'boston_us', 'Archdiocese of Boston (Massachusetts)', 'en_US', [
            // St Damien de Veuster is in the 2011 edition only (the 1985 Sacramentary gives St Elizabeth Ann Seton in 2011);
            // before 27 November 2011 the US calendar's own decree row gives him (#1331)
            'TestDamien2011'    => [10, 5, 2011, 2012, 'Saint Damien de Veuster, Priest'],
            'TestDamien2012'    => [10, 5, 2012, 2013, 'Saint Damien de Veuster, Priest'],
            // The 1985 Sacramentary's Our Lady of Guadalupe ends with its row's until_year, 1999
            'TestGuadalupe1990' => [12, 12, 1990, 1991, 'Our Lady of Guadalupe'],
            'TestGuadalupe2005' => [12, 12, 2005, 2006, 'Our Lady of Guadalupe'],
        ]);
        self::addDiocesanRows('IT', 'romamo_it', 'Diocesi di Roma', 'it_IT', [
            'TestItalian1999' => [1, 9, 1999, 2000, 'San Testio di Esempio, sacerdote'],
            'TestItalian2000' => [1, 9, 2000, 2001, 'San Testio di Esempio, sacerdote'],
            // A row of the edition with a `since_year` of its own: St Andrew Dung-Lac from 1989
            'TestDungLac1985' => [24, 11, 1985, 1986, 'Santi Andrea Dung-Lac, sacerdote, e compagni, martiri'],
            'TestDungLac1990' => [24, 11, 1990, 1991, 'Santi Andrea Dung-Lac, sacerdote, e compagni, martiri'],
        ]);
    }

    /**
     * Adds fixed-date createNew rows, each named in the diocese's one locale, to a diocese of the shadow copy.
     *
     * @param array<string,array{0:int,1:int,2:int,3:int,4:string}> $rows Day, month, since_year, until_year, name.
     */
    private static function addDiocesanRows(string $nation, string $dioceseId, string $dioceseName, string $locale, array $rows): void
    {
        $file    = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => $nation, '{diocese}' => $dioceseId, '{diocese_name}' => $dioceseName]);
        $diocese = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($diocese) || !is_array($diocese['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$file}");
        }
        $i18nFile = strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => $nation, '{diocese}' => $dioceseId, '{locale}' => $locale]);
        $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($i18n)) {
            throw new \RuntimeException("No translations in {$i18nFile}");
        }
        foreach ($rows as $key => [$day, $month, $since, $until, $name]) {
            $diocese['litcal'][] = [
                'liturgical_event' => ['event_key' => $key, 'color' => ['white'], 'grade' => 2, 'common' => ['Proper'], 'day' => $day, 'month' => $month],
                'metadata'         => ['since_year' => $since, 'until_year' => $until, 'form_rownum' => 99]
            ];
            $i18n[$key]          = $name;
        }
        file_put_contents($file, json_encode($diocese, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        file_put_contents($i18nFile, json_encode($i18n, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Runs the check on first use, inside a test method rather than in setUpBeforeClass(),
     * because PHPUnit records no coverage for code that runs during class set-up.
     *
     * @return array{failures:list<string>,warnings:list<string>,skipped:list<string>,checked:int}
     */
    private static function report(): array
    {
        return self::$report ??= ( new DiocesanDuplicateCheck() )->run();
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiFilePath = self::$savedRoot;
        self::$report        = null;
        if (self::$root !== '') {
            self::removeTree(self::$root);
            self::$root = '';
        }
    }

    /**
     * @param list<string> $messages
     * @return list<string>
     */
    private static function about(array $messages, string $key): array
    {
        return array_values(array_filter($messages, static fn (string $message): bool => str_contains($message, "row `{$key}`")));
    }

    public function testARowRepeatingADecreesCelebrationFails(): void
    {
        $failures = self::about(self::report()['failures'], 'TestPopeJohnPaul');
        self::assertCount(1, $failures);
        self::assertStringContainsString('`StJohnPaulII` of the decrees', $failures[0]);
        self::assertStringContainsString('make it a `makePatron` row of `StJohnPaulII`', $failures[0]);
    }

    public function testARowWhoseYearsDoNotOverlapPasses(): void
    {
        self::assertSame([], self::about(self::report()['failures'], 'TestPopeJohnPaulOld'));
        self::assertSame([], self::about(self::report()['warnings'], 'TestPopeJohnPaulOld'));
    }

    public function testAGeneralKeyWithADiocesanSuffixFails(): void
    {
        $failures = self::about(self::report()['failures'], 'StCajetan_charlo');
        self::assertCount(1, $failures);
        self::assertStringContainsString('has the key of `StCajetan`', $failures[0]);
    }

    public function testAMerelySimilarNameIsAWarning(): void
    {
        self::assertSame([], self::about(self::report()['failures'], 'TestCajetanThiene'));
        $warnings = self::about(self::report()['warnings'], 'TestCajetanThiene');
        self::assertNotEmpty($warnings);
        self::assertStringContainsString('`StCajetan`', $warnings[0]);
    }

    public function testARowOnTheDayACelebrationIsMovedToFails(): void
    {
        self::assertCount(1, self::about(self::report()['failures'], 'TestJaneFrancesMoved'));
        self::assertStringContainsString('`StJaneFrancesDeChantal`', self::about(self::report()['failures'], 'TestJaneFrancesMoved')[0]);
        self::assertCount(1, self::about(self::report()['failures'], 'TestRaymondMoved'));
        self::assertStringContainsString('`StRayPenyafort`', self::about(self::report()['failures'], 'TestRaymondMoved')[0]);
    }

    public function testTheEditionsCountFromTheYearTheyAreInForce(): void
    {
        self::assertCount(1, self::about(self::report()['failures'], 'TestJaneFrances2000'));
        self::assertSame([], self::about(self::report()['failures'], 'TestAdalbert2000'), '23 April 2000 is before 22 June 2000');
        self::assertCount(1, self::about(self::report()['failures'], 'TestAdalbert2001'));
        self::assertStringContainsString('`StAdalbert`', self::about(self::report()['failures'], 'TestAdalbert2001')[0]);
    }

    public function testANationalMissalCountsFromAndUntilTheDaysItIsInForce(): void
    {
        // 10 May 2011 is before 27 November 2011: the row meets the national calendar's decree row, not the 2011 edition (#1331)
        $damien2011 = implode("\n", self::about(self::report()['failures'], 'TestDamien2011'));
        self::assertStringContainsString('of the national calendar US', $damien2011);
        self::assertStringNotContainsString('propriumdesanctis_US_2011', $damien2011, '10 May 2011 is before 27 November 2011');
        self::assertCount(1, self::about(self::report()['failures'], 'TestDamien2012'));
        self::assertStringContainsString('`StDamienVeuster`', self::about(self::report()['failures'], 'TestDamien2012')[0]);
        self::assertStringContainsString('of the propriumdesanctis_US_1985', implode("\n", self::about(self::report()['failures'], 'TestGuadalupe1990')));
        self::assertStringNotContainsString('propriumdesanctis_US_1985', implode("\n", self::about(self::report()['failures'], 'TestGuadalupe2005')), 'the row ends in 1999');
        self::assertCount(1, self::about(self::report()['failures'], 'TestItalian1999'));
        self::assertStringContainsString('`TestItalianSaint`', self::about(self::report()['failures'], 'TestItalian1999')[0]);
        self::assertSame([], self::about(self::report()['failures'], 'TestItalian2000'), '1 September 2000 is after 22 June 2000');
        self::assertSame([], self::about(self::report()['failures'], 'TestDungLac1985'), 'the row gives St Andrew Dung-Lac from 1989');
        // In 1990 the decree gives him too, so the row meets both
        self::assertStringContainsString('of the propriumdesanctis_IT_1983', implode("\n", self::about(self::report()['failures'], 'TestDungLac1990')));
    }

    public function testAnExactNameInALaterLocaleFailsThoughAnEarlierOneOnlyResembles(): void
    {
        $failures = self::about(self::report()['failures'], 'TestJaneFrancesLocales');
        self::assertCount(1, $failures);
        self::assertStringContainsString('(fr_CA)', $failures[0]);
    }

    public function testAMobileRowIsComparedOnlyInTheYearsOfEachOfItsDays(): void
    {
        self::assertSame([], self::about(self::report()['failures'], 'TestPopeMobile'));
    }

    public function testARowMatchingANationalCelebrationDatedByStrtotimeFails(): void
    {
        self::assertCount(1, self::about(self::report()['failures'], 'TestLabourDay'));
        self::assertStringContainsString('`LabourDay`', self::about(self::report()['failures'], 'TestLabourDay')[0]);
    }

    public function testAMobileRowIsComparedInItsOwnYearsBeyond2099(): void
    {
        self::assertCount(1, self::about(self::report()['failures'], 'TestCajetanFuture'));
    }

    public function testAnOpenEndedNationalMobileRowIsDatedInTheYearsOfABoundedDiocesanOne(): void
    {
        self::assertCount(1, self::about(self::report()['failures'], 'TestLabourDayFuture'));
    }

    public function testAMoveBoundedByItsUntilYearEndsThere(): void
    {
        self::assertCount(1, self::about(self::report()['failures'], 'TestAthanasiusMoved'), 'on the new day in the year of the move');
        self::assertCount(1, self::about(self::report()['failures'], 'TestAthanasiusBack'), 'on the old day after it');
        self::assertSame([], self::about(self::report()['failures'], 'TestAthanasiusAfter'), 'not on the new day after it');
    }

    public function testAnExactMatchWithALaterNameIsAFailureThoughAnEarlierNameOnlyResembles(): void
    {
        self::assertCount(1, self::about(self::report()['failures'], 'TestRenamedDiocesan'));
        self::assertSame([], self::about(self::report()['warnings'], 'TestRenamedDiocesan'), 'one finding per celebration, the strongest');
    }

    public function testTheRealDataHasNoFailures(): void
    {
        $others = array_filter(
            self::report()['failures'],
            static fn (string $message): bool => 0 === preg_match('/`(TestPopeJohnPaul|StCajetan_charlo|TestJaneFrances\w+|TestRaymondMoved|TestLabourDay\w*|TestCajetanFuture|TestAthanasius\w+|TestRenamedDiocesan|TestAdalbert\w+|TestDamien\w+|TestGuadalupe\d+|TestItalian\d+|TestDungLac\d+)`/', $message)
        );
        self::assertSame([], array_values($others));
        self::assertGreaterThan(100, self::report()['checked']);
    }
}
