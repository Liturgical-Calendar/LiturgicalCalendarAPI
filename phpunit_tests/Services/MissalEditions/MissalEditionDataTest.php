<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\MissalEditions;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Enum\RomanMissal;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\MissalEditions\MissalEditionData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Schema;

/**
 * Which national Missal edition is in use on a date, and the names and notes it carries (#1262, #1270).
 */
#[CoversClass(MissalEditionData::class)]
final class MissalEditionDataTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../fixtures/missal-editions';

    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    private static function italy(string $locale = 'it_IT'): MissalEditionData
    {
        return new MissalEditionData([RomanMissal::ITALY_EDITION_1983, RomanMissal::ITALY_EDITION_2020], $locale, self::FIXTURES);
    }

    private static function date(string $ymd): \DateTimeImmutable
    {
        return new \DateTimeImmutable($ymd, new \DateTimeZone('UTC'));
    }

    public function testEditionOnTheSwitchDate(): void
    {
        self::assertSame(RomanMissal::ITALY_EDITION_1983, self::italy()->editionOn(self::date('2021-04-03')));
        self::assertSame(RomanMissal::ITALY_EDITION_2020, self::italy()->editionOn(self::date('2021-04-04')));
        // The first listed edition covers the years before it too: the 1973 first edition is not a source.
        self::assertSame(RomanMissal::ITALY_EDITION_1983, self::italy()->editionOn(self::date('1975-01-01')));
    }

    public function testOverrideOnlyBeforeTheCurrentEdition(): void
    {
        self::assertSame('Nome 1983', self::italy()->overrideName('StA', self::date('2019-06-01')));
        self::assertNull(self::italy()->overrideName('StA', self::date('2021-04-04')));
        self::assertNull(self::italy()->overrideName('StUnknown', self::date('2019-06-01')));
    }

    public function testOverrideEndsOnTheCanonization(): void
    {
        self::assertSame('Beato B', self::italy()->overrideName('StB', self::date('1984-05-05')));
        self::assertNull(self::italy()->overrideName('StB', self::date('1984-05-06')));
    }

    public function testNoFileMeansNoData(): void
    {
        self::assertNull(self::italy('en_US')->overrideName('StA', self::date('2019-06-01')));
        self::assertSame([], self::italy('en_US')->notes('StsPaulMiki', self::date('2022-02-06')));
    }

    public function testNotesBelongToTheEditionInUse(): void
    {
        $notes = self::italy()->notes('StsPaulMiki', self::date('2022-02-06'));
        self::assertCount(1, $notes);
        self::assertSame('Nota di prova.', $notes[0]->text);
        self::assertSame(RomanMissal::ITALY_EDITION_2020, $notes[0]->missal);
        self::assertSame('N1969-047-p89-1', $notes[0]->sourceRegisterId);
        self::assertSame([], self::italy()->notes('StsPaulMiki', self::date('2019-02-06')));
        self::assertSame([], self::italy()->notes('StA', self::date('2022-02-06')));
    }

    public function testInUseFrom(): void
    {
        self::assertSame('2021-04-04', RomanMissal::getInUseFrom(RomanMissal::ITALY_EDITION_2020)->format('Y-m-d'));
        self::assertSame('2011-11-27', RomanMissal::getInUseFrom(RomanMissal::USA_EDITION_2011)->format('Y-m-d'));
        self::assertSame('1979-01-01', RomanMissal::getInUseFrom(RomanMissal::NETHERLANDS_EDITION_1978)->format('Y-m-d'));
    }

    public function testAnEditionFolderLiesOutsideTheMissalsTree(): void
    {
        // the missals tree holds only folders with a sanctorale of their own (composer lint:missals), and IT_2020 has none
        self::assertSame(JsonData::MISSAL_EDITIONS_FOLDER->path() . '/IT_2020', RomanMissal::getEditionFolder(RomanMissal::ITALY_EDITION_2020));
        self::assertStringNotContainsString(JsonData::MISSALS_FOLDER->path() . '/', RomanMissal::getEditionFolder(RomanMissal::ITALY_EDITION_1983));
    }

    public function testTheFixturesFollowTheSchemas(): void
    {
        $overrides = json_decode((string) file_get_contents(self::FIXTURES . '/IT_1983/name_overrides/it_IT.json'));
        $notes     = json_decode((string) file_get_contents(self::FIXTURES . '/IT_2020/notes/it_IT.json'));
        Schema::import(LitSchema::MISSAL_NAME_OVERRIDES->path())->in($overrides);
        Schema::import(LitSchema::MISSAL_NOTES->path())->in($notes);
        $this->addToAssertionCount(2);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function malformedRoots(): array
    {
        return [
            'overrides null'  => [MissalEditionData::NAME_OVERRIDES_FOLDER, 'null'],
            'overrides false' => [MissalEditionData::NAME_OVERRIDES_FOLDER, 'false'],
            'notes null'      => [MissalEditionData::NOTES_FOLDER, 'null'],
            'notes string'    => [MissalEditionData::NOTES_FOLDER, '"x"'],
        ];
    }

    #[DataProvider('malformedRoots')]
    public function testAFileThatIsNotAJsonContainerIsRefused(string $folder, string $json): void
    {
        $base = sys_get_temp_dir() . '/missal-editions-' . bin2hex(random_bytes(4));
        $dir  = $base . '/IT_1983/' . $folder;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/it_IT.json', $json);
        try {
            $data = new MissalEditionData([RomanMissal::ITALY_EDITION_1983, RomanMissal::ITALY_EDITION_2020], 'it_IT', $base);
            $this->expectException(\UnexpectedValueException::class);
            $date = new \DateTimeImmutable('2019-02-06', new \DateTimeZone('UTC'));
            $folder === MissalEditionData::NOTES_FOLDER ? $data->notes('StsPaulMiki', $date) : $data->overrideName('StsPaulMiki', $date);
        } finally {
            unlink($dir . '/it_IT.json');
            rmdir($dir);
            rmdir(dirname($dir));
            rmdir($base);
        }
    }

    public function testTheRealDataFilesFollowTheSchemas(): void
    {
        $editions = JsonData::MISSAL_EDITIONS_FOLDER->path();
        $files    = [
            LitSchema::MISSAL_NAME_OVERRIDES->path() => glob($editions . '/*/' . MissalEditionData::NAME_OVERRIDES_FOLDER . '/*.json') ?: [],
            LitSchema::MISSAL_NOTES->path()          => glob($editions . '/*/' . MissalEditionData::NOTES_FOLDER . '/*.json') ?: [],
        ];
        self::assertNotEmpty($files[LitSchema::MISSAL_NAME_OVERRIDES->path()]);
        self::assertNotEmpty($files[LitSchema::MISSAL_NOTES->path()]);
        foreach ($files as $schema => $paths) {
            foreach ($paths as $path) {
                Schema::import($schema)->in(json_decode((string) file_get_contents($path), false, 512, JSON_THROW_ON_ERROR));
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheSchemasRejectMalformedEntries(): void
    {
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        Schema::import(LitSchema::MISSAL_NAME_OVERRIDES->path())->in(json_decode('{"StA": {"name": "X", "until": "1984"}}'));
    }

    /**
     * @return array<string,array{LitSchema,string}>
     */
    public static function controlCharacters(): array
    {
        $note = static fn (string $text, string $label, string $id, string $printed): string => sprintf(
            '[{"event_key": "StA", "kind": "name_differs_from_missal", "printed": "%s", "text": "%s", "source": {"label": "%s", "register_id": "%s"}}]',
            $printed,
            $text,
            $label,
            $id
        );
        return [
            'note text'          => [LitSchema::MISSAL_NOTES, $note('a\\u0007b', 'L', 'R', 'P')],
            'note label'         => [LitSchema::MISSAL_NOTES, $note('T', 'a\\u0007b', 'R', 'P')],
            'note label newline' => [LitSchema::MISSAL_NOTES, $note('T', 'a\\nb', 'R', 'P')],
            'note register id'   => [LitSchema::MISSAL_NOTES, $note('T', 'L', 'a\\u0007b', 'P')],
            'note printed'       => [LitSchema::MISSAL_NOTES, $note('T', 'L', 'R', 'a\\u0007b')],
            'override name'      => [LitSchema::MISSAL_NAME_OVERRIDES, '{"StA": "a\\u0007b"}'],
            'bounded name'       => [LitSchema::MISSAL_NAME_OVERRIDES, '{"StA": {"name": "a\\nb", "until": "1984-05-06"}}'],
        ];
    }

    #[DataProvider('controlCharacters')]
    public function testAControlCharacterXmlAndIcsCannotCarryIsRejected(LitSchema $schema, string $json): void
    {
        // XML 1.0 cannot carry U+0007, and the ICS escapers keep it as it is; a name or citation is one line
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        Schema::import($schema->path())->in(json_decode($json));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function emptyNoteFields(): array
    {
        return [
            'printed' => ['[{"event_key": "StA", "kind": "name_differs_from_missal", "printed": "", "text": "T", "source": {"label": "L"}}]'],
            'label'   => ['[{"event_key": "StA", "kind": "name_differs_from_missal", "printed": "P", "text": "T", "source": {"label": ""}}]'],
        ];
    }

    #[DataProvider('emptyNoteFields')]
    public function testAnEmptyPrintedNameOrCitationLabelIsRejected(string $json): void
    {
        // In draft-07 a $ref ignores the keywords beside it, so minLength must not sit next to one
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        Schema::import(LitSchema::MISSAL_NOTES->path())->in(json_decode($json));
    }

    public function testANoteTextMayHaveLineBreaks(): void
    {
        Schema::import(LitSchema::MISSAL_NOTES->path())->in(json_decode(
            '[{"event_key": "StA", "kind": "name_differs_from_missal", "printed": "P", "text": "a\\nb\\tc", "source": {"label": "L"}}]'
        ));
        $this->addToAssertionCount(1);
    }
}
