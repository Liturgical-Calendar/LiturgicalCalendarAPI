<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Four celebrations have one set of readings for every year, and a second one that may be used instead
 * (ad libitum) in Years B and C: OLM 17, 21, 58 and 63. The entries of those years list the general
 * reading first, which is the one of Year A, and then the year's own.
 */
#[CoversNothing]
final class LectionaryGeneralReadingsTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../jsondata/sourcedata/rite/roman/lectionary/dominicale_et_festivum_';

    /** Event key => the fields for which the OLM gives a second set. */
    private const array FIELDS = [
        'HolyFamily'  => ['first_reading', 'responsorial_psalm', 'second_reading', 'gospel_acclamation'],
        'BaptismLord' => ['first_reading', 'responsorial_psalm', 'second_reading', 'gospel_acclamation'],
        'Ascension'   => ['second_reading'],
        'Pentecost'   => ['second_reading', 'gospel']
    ];

    /** @return \Generator<string, array{0: string, 1: string}> */
    public static function corpora(): \Generator
    {
        foreach (['la', 'it', 'en', 'hr', 'fr', 'nl'] as $locale) {
            foreach (['B', 'C'] as $year) {
                yield "$locale, Year $year" => [$locale, $year];
            }
        }
    }

    #[DataProvider('corpora')]
    public function testTheGeneralReadingComesFirstAndThenThatOfTheYear(string $locale, string $year): void
    {
        $general = self::read("A/$locale.json");
        $entries = self::read("$year/$locale.json");
        foreach (self::FIELDS as $eventKey => $fields) {
            foreach ($fields as $field) {
                $alternatives = explode('|', self::citation($entries, $eventKey, $field));
                $message      = "$eventKey/$field";
                self::assertSame(self::citation($general, $eventKey, $field), $alternatives[0], $message);
                // The Ascension of Year B has the year's own reading in a long and a short form.
                self::assertCount('Ascension' === $eventKey && 'B' === $year ? 3 : 2, $alternatives, $message);
                self::assertNotContains('', $alternatives, $message);
                self::assertSame(array_unique($alternatives), $alternatives, $message);
            }
        }
    }

    /** The CEI books for Years B and C print only the year's own set. */
    #[DataProvider('years')]
    public function testItalyKeepsOnlyTheSetOfTheYear(string $year): void
    {
        $entries = LectionaryOverrides::merge(self::read("$year/it.json"), self::read("$year/overrides/it_IT.json"));
        foreach (self::FIELDS as $eventKey => $fields) {
            foreach ($fields as $field) {
                self::assertStringNotContainsString('|', self::citation($entries, $eventKey, $field), "$eventKey/$field");
            }
        }
    }

    /** @return array<string, array{0: string}> */
    public static function years(): array
    {
        return ['Year B' => ['B'], 'Year C' => ['C']];
    }

    /** @return array<mixed> */
    private static function read(string $file): array
    {
        $data = json_decode((string) file_get_contents(self::FOLDER . $file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    /** @param array<mixed> $entries */
    private static function citation(array $entries, string $eventKey, string $field): string
    {
        $entry = $entries[$eventKey];
        self::assertIsArray($entry);
        $readings = $entry['day'] ?? $entry;
        self::assertIsArray($readings);
        self::assertIsString($readings[$field]);
        return $readings[$field];
    }
}
