<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Saints to whom the Roman Missal gives no title, in every language of every missal that names them.
 *
 * A data-integrity test. Each entry records a name that someone has already "corrected" by adding a title
 * the liturgical books do not print, usually copied from a secondary source that does. Read the reason
 * before changing an expectation here: the Missal, not a website or a hagiography, decides the title.
 *
 * Two checks are made on every translated name, because languages write titles differently:
 *
 *  - no comma: most languages append the title after a comma ("Saint Agatha, Virgin and Martyr");
 *  - none of the title words in {@see self::TITLE_WORDS}: Hungarian, among others, appends it without one
 *    ("Szent Ágota szűz és vértanú").
 */
#[CoversNothing]
final class MissalUntitledSaintsTest extends TestCase
{
    /**
     * event_key => why the name carries no title, with the sources to check it against.
     *
     * @var array<string, string>
     */
    private const array UNTITLED = [
        'StJeromeEmiliani' => 'The Missal gives Saint Jerome Emiliani (8 February) no title: The Roman Missal (USCCB, 2011),'
            . ' p. 824, "Saint Jerome Emiliani", while titling "Saint Josephine Bakhita, Virgin" on the same day; Missale'
            . ' Romanum 2002 "S. Hieronymi Emiliani"; Messale Romano, 3rd ed., p. 533 "San Girolamo Emiliani". He takes'
            . ' the Common for Educators, not of Pastors. The USCCB daily-readings website adds "Priest", which is not'
            . ' in the Missal (#1082).',
    ];

    /**
     * Words that title a saint as a priest or a confessor, in the languages of the corpus. "Confessor" is listed
     * because the 1969 Calendar abolished the category, and a pre-1969 source still carries it.
     *
     * @var list<string>
     */
    private const array TITLE_WORDS = [
        'priest',
        'priester',
        'prêtre',
        'presbyter',
        'presbyteri',
        'presbítero',
        'sacerdote',
        'sacerdotis',
        'kapłan',
        'prezbiter',
        'svećenik',
        'kňaz',
        'linh mục',
        'imam',
        'pap',
        'áldozópap',
        'confessor',
        'confessoris',
        'confessore',
        'confesor',
        'confesseur',
        'bekenner',
        'belijder',
        'hitvalló',
    ];

    /**
     * Every missal translation file under jsondata/sourcedata, keyed by its path relative to that folder.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function missalTranslations(): array
    {
        $root  = dirname(__DIR__) . '/jsondata/sourcedata';
        $files = glob($root . '/rite/*/missals/*/i18n/*.json');
        self::assertIsArray($files);

        $translations = [];
        foreach ($files as $file) {
            $json = file_get_contents($file);
            self::assertIsString($json);
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            /** @var array<string, mixed> $decoded */
            $translations[substr($file, strlen($root) + 1)] = $decoded;
        }
        ksort($translations);
        return $translations;
    }

    /** @return array<string, array{string, string}> */
    public static function untitledSaints(): array
    {
        $cases = [];
        foreach (self::UNTITLED as $eventKey => $reason) {
            $cases[$eventKey] = [$eventKey, $reason];
        }
        return $cases;
    }

    #[DataProvider('untitledSaints')]
    public function testTheMissalGivesNoTitle(string $eventKey, string $reason): void
    {
        $names = [];
        foreach (self::missalTranslations() as $path => $translation) {
            $name = $translation[$eventKey] ?? null;
            if (is_string($name) && $name !== '') {
                $names[$path] = $name;
            }
        }

        // Guard against a vacuous pass: a renamed key or a moved folder would otherwise check nothing.
        self::assertGreaterThanOrEqual(10, count($names), "Expected {$eventKey} in at least 10 missal translations, found " . count($names) . '.');

        // Collect every offending name before asserting, so one run reports every locale to fix.
        $pattern    = '/(?<![\p{L}])(' . implode('|', array_map(static fn (string $w): string => preg_quote($w, '/'), self::TITLE_WORDS)) . ')(?![\p{L}])/iu';
        $violations = [];
        foreach ($names as $path => $name) {
            if (str_contains($name, ',') || preg_match($pattern, $name) === 1) {
                $violations[] = "{$path}: \"{$name}\"";
            }
        }

        self::assertSame([], $violations, "{$eventKey} carries a title in these translations.\n{$reason}");
    }
}
