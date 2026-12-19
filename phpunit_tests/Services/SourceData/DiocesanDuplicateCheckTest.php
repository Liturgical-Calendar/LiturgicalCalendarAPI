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
            'TestPopeJohnPaul'    => [22, 10, 2015, null, 'Saint John Paul II, Pope'],
            // The same, but only in years before the decree
            'TestPopeJohnPaulOld' => [22, 10, 1990, 2013, 'Saint John Paul II, Pope'],
            // The general key with a diocesan suffix
            'StCajetan_charlo'    => [7, 8, 1970, null, 'Cajetan of the diocese'],
            // A name only like the general one
            'TestCajetanThiene'   => [7, 8, 1970, null, 'Saint Cajetan of Thiene'],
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
        file_put_contents($dioceseFile, json_encode($diocese, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        foreach (['en_CA', 'fr_CA'] as $locale) {
            $i18nFile = strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => 'CA', '{diocese}' => 'charlo_ca', '{locale}' => $locale]);
            $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($i18n)) {
                throw new \RuntimeException("No translations in {$i18nFile}");
            }
            file_put_contents($i18nFile, json_encode($i18n + $names, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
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

    public function testTheRealDataHasNoFailures(): void
    {
        $others = array_filter(
            self::report()['failures'],
            static fn (string $message): bool => !str_contains($message, 'TestPopeJohnPaul') && !str_contains($message, 'StCajetan_charlo')
        );
        self::assertSame([], array_values($others));
        self::assertGreaterThan(100, self::report()['checked']);
    }
}
