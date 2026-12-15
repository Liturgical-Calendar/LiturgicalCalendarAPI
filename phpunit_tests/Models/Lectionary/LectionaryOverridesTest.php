<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Lectionary;

use LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides;
use LiturgicalCalendar\Api\Services\Lectionary\LectionaryOverridesLinter;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Schema;

#[CoversClass(LectionaryOverrides::class)]
#[CoversClass(LectionaryOverridesLinter::class)]
final class LectionaryOverridesTest extends TestCase
{
    use ShadowProjectRootTrait;

    private string $section = '';

    protected function setUp(): void
    {
        $this->section = sys_get_temp_dir() . '/litcal-overrides-' . bin2hex(random_bytes(6)) . '/sanctorum';
        mkdir($this->section . '/overrides', 0755, true);
        $this->put('it.json', [
            'StA' => ['first_reading' => 'Isaia 1, 1', 'gospel' => 'Marco 9, 6'],
            'StB' => ['year_a' => ['gospel' => 'Matteo 1, 1'], 'year_b' => ['gospel' => 'Marco 1, 1']],
        ]);
    }

    protected function tearDown(): void
    {
        self::removeTree(dirname($this->section));
    }

    /** @param array<mixed> $data */
    private function put(string $file, array $data): void
    {
        file_put_contents($this->section . '/' . $file, json_encode($data, JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    private function lint(): array
    {
        $linter = new LectionaryOverridesLinter();
        $linter->lint([$this->section]);
        return $linter->failures();
    }

    public function testMergeReplacesOnlyTheFieldsNamedAtAnyDepth(): void
    {
        $base = ['StA' => ['first_reading' => 'x', 'gospel' => 'y'], 'StB' => ['year_a' => ['gospel' => 'a'], 'year_b' => ['gospel' => 'b']]];

        self::assertSame(
            ['StA' => ['first_reading' => 'x', 'gospel' => 'Y'], 'StB' => ['year_a' => ['gospel' => 'a'], 'year_b' => ['gospel' => '']]],
            LectionaryOverrides::merge($base, ['StA' => ['gospel' => 'Y'], 'StB' => ['year_b' => ['gospel' => '']]])
        );
    }

    public function testMergeNeverChangesTheShapeOfTheBase(): void
    {
        $base = ['StA' => ['gospel' => 'y']];

        self::assertSame($base, LectionaryOverrides::merge($base, [
            'Unknown' => ['gospel' => 'z'],
            'StA'     => ['second_reading' => 'z', 'gospel' => ['nested' => 'z']],
        ]));
        self::assertSame($base, LectionaryOverrides::merge($base, ['StA' => 'a string where a set of readings belongs']));
    }

    public function testOnlyAFullLocaleHasAnOverridesFile(): void
    {
        $this->put('overrides/it_IT.json', []);
        $base     = $this->section . '/it.json';
        $expected = $this->section . '/overrides/it_IT.json';

        self::assertSame($expected, LectionaryOverrides::fileFor($base, 'it_IT'));
        self::assertSame($expected, LectionaryOverrides::fileFor($base, 'it-IT'));
        self::assertNull(LectionaryOverrides::fileFor($base, 'it'));
        self::assertNull(LectionaryOverrides::fileFor($base, 'it_CH'));
    }

    public function testLintAcceptsAnOverrideThatChangesWhatTheBaseHas(): void
    {
        $this->put('overrides/it_IT.json', ['StA' => ['gospel' => 'Marco 9, 7'], 'StB' => ['year_b' => ['gospel' => 'Marco 1, 1-2']]]);

        self::assertSame([], $this->lint());
    }

    public function testLintReportsWhatTheCalendarWouldIgnoreOrWhatRepeatsTheBase(): void
    {
        $this->put('overrides/it_IT.json', [
            'StA' => ['second_reading' => 'x', 'gospel' => 'Marco 9, 6', 'first_reading' => ['x' => 'y']],
            'StC' => ['gospel' => 'x'],
        ]);

        $failures = implode("\n", $this->lint());
        self::assertStringContainsString('StA/second_reading — the base file has nothing here', $failures);
        self::assertStringContainsString('StA/gospel — "Marco 9, 6" repeats the base', $failures);
        self::assertStringContainsString('StA/first_reading — an override may not change the shape', $failures);
        self::assertStringContainsString('StC — the base file has nothing here', $failures);
        self::assertCount(4, $this->lint());
    }

    public function testLintReportsAMisnamedFileAndAMissingBase(): void
    {
        $this->put('overrides/it.json', []);
        $this->put('overrides/it-IT.json', []);
        $this->put('overrides/it_IT@calendar=gregorian.json', []);
        $this->put('overrides/de_DE.json', []);
        $this->put('overrides/it_ZZ.json', []);

        $failures = $this->lint();
        self::assertCount(5, $failures);
        self::assertStringContainsString('the section has no de.json', implode("\n", $failures));
        self::assertStringContainsString("'it_ZZ' is not a locale a calendar can be requested in", implode("\n", $failures));
    }

    public function testLintReportsAnEntryThatOverridesNothing(): void
    {
        file_put_contents($this->section . '/overrides/it_IT.json', '{"StA":{}}');

        self::assertSame(['sanctorum/overrides/it_IT.json: StA — overrides nothing; remove it'], $this->lint());
    }

    public function testLintReportsAFileThatIsNotAJsonObject(): void
    {
        file_put_contents($this->section . '/overrides/it_IT.json', '{"StA": ');

        self::assertSame(['sanctorum/overrides/it_IT.json: not a JSON object'], $this->lint());
    }

    public function testLintCountsWhatItChecked(): void
    {
        $this->put('overrides/it_IT.json', ['StA' => ['gospel' => 'Marco 9, 7', 'first_reading' => 'Isaia 1, 1-2']]);
        $linter = new LectionaryOverridesLinter();
        $linter->lint([$this->section]);

        self::assertSame(1, $linter->fileCount());
        self::assertSame(2, $linter->citationCount());
    }

    public function testSchemaAdmitsPartialEntriesAndRefusesUnknownFields(): void
    {
        $schema = Schema::import(dirname(__DIR__, 3) . '/jsondata/schemas/LectionaryOverrides.json');
        $schema->in(json_decode('{"Lent2":{"gospel_acclamation":""},"Transfiguration":{"year_a":{"gospel":"Matteo 17, 1-9"}}}'));

        foreach (['{"Lent2":{"gospell":"x"}}', '{"Lent2":{}}', '{"Lent2":{"year_a":{}}}', '{"Lent2":{"year_a":{"gospel":"x"},"gospel":"x"}}'] as $bad) {
            try {
                $schema->in(json_decode($bad));
                $admitted = true;
            } catch (\Swaggest\JsonSchema\Exception) {
                $admitted = false;
            }
            self::assertFalse($admitted, "the schema admitted {$bad}");
        }
    }
}
