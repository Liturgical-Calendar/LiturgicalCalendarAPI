<?php

namespace LiturgicalCalendar\Tests\Models\RegionalData;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMakePatron;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\NationalData;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Utilities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A makePatron row may name its event under a key of its own (`name_key`), so that two rows for one
 * event carry different names in different years.
 */
#[CoversClass(LitCalItemMakePatron::class)]
#[CoversClass(NationalData::class)]
final class LitCalItemMakePatronTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // Read-only: the Italian calendar and its names are read from the project's own jsondata/.
        Router::$apiFilePath = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
    }

    public function testWithoutANameKeyTheRowIsNamedByItsEventKey(): void
    {
        $fromObject = LitCalItemMakePatron::fromObject((object) ['event_key' => 'StCatherineSiena', 'grade' => 6]);
        $fromArray  = LitCalItemMakePatron::fromArray(['event_key' => 'StCatherineSiena', 'grade' => 6]);

        foreach ([$fromObject, $fromArray] as $row) {
            self::assertNull($row->name_key);
            self::assertSame('StCatherineSiena', $row->nameKey());
            self::assertSame(LitGrade::from(6), $row->grade);
        }
    }

    public function testANameKeyNamesTheRow(): void
    {
        $fromObject = LitCalItemMakePatron::fromObject((object) ['event_key' => 'StCatherineSiena', 'grade' => 6, 'name_key' => 'StCatherineSiena_1970']);
        $fromArray  = LitCalItemMakePatron::fromArray(['event_key' => 'StCatherineSiena', 'grade' => 6, 'name_key' => 'StCatherineSiena_1970']);

        foreach ([$fromObject, $fromArray] as $row) {
            self::assertSame('StCatherineSiena_1970', $row->name_key);
            self::assertSame('StCatherineSiena_1970', $row->nameKey());
            self::assertSame('StCatherineSiena', $row->event_key);
        }
    }

    public function testFromObjectRejectsANameKeyThatIsNotAString(): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('`name_key` must be a string');
        LitCalItemMakePatron::fromObject((object) ['event_key' => 'StCatherineSiena', 'grade' => 6, 'name_key' => 1970]);
    }

    public function testFromArrayRejectsANameKeyThatIsNotAString(): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('`name_key` must be a string');
        /** @phpstan-ignore argument.type */
        LitCalItemMakePatron::fromArray(['event_key' => 'StCatherineSiena', 'grade' => 6, 'name_key' => 1970]);
    }

    public function testSetNamesRefusesARowWhoseNameKeyHasNoTranslation(): void
    {
        $italy        = self::italy();
        $translations = self::italianNames();
        unset($translations['StCatherineSiena_1970']);

        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('translation for event key StCatherineSiena_1970 not found');
        $italy->setNames($translations);
    }

    public function testSetNamesNamesEachPatronRowByItsOwnKey(): void
    {
        $italy        = self::italy();
        $translations = self::italianNames();
        $italy->setNames($translations);

        $names = [];
        foreach ($italy->litcal as $item) {
            if ($item->liturgical_event instanceof LitCalItemMakePatron && 'StCatherineSiena' === $item->liturgical_event->event_key) {
                $names[] = $item->liturgical_event->name;
            }
        }

        self::assertContains($translations['StCatherineSiena_1970'], $names);
        self::assertContains($translations['StCatherineSiena'], $names);
    }

    public function testTranslationsMustNameEveryRowInEveryLocale(): void
    {
        $it       = Utilities::jsonFileToObject(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'IT']));
        $complete = (object) self::italianNames();
        $it->i18n = (object) ['it_IT' => $complete];
        self::assertInstanceOf(NationalData::class, NationalData::fromObject(clone $it));

        $missing = clone $complete;
        unset($missing->StCatherineSiena_1970);
        $it->i18n = (object) ['it_IT' => $missing];

        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('translation for event key StCatherineSiena_1970 not found in locale it_IT');
        NationalData::fromObject($it);
    }

    public function testAnEmptyTranslationMapIsAcceptedWhenNoRowNeedsAName(): void
    {
        $it = Utilities::jsonFileToObject(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'IT']));
        /** @var array<string,mixed> $data */
        $data           = json_decode(json_encode($it, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $data['litcal'] = [];
        $data['i18n']   = ['it_IT' => []];

        /** @phpstan-ignore argument.type */
        self::assertInstanceOf(NationalData::class, NationalData::fromArray($data));
    }

    public function testAnEmptyTranslationMapIsRefusedWhenARowNeedsAName(): void
    {
        $it = Utilities::jsonFileToObject(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'IT']));
        /** @var array<string,mixed> $data */
        $data         = json_decode(json_encode($it, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $data['i18n'] = ['it_IT' => []];

        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('not found in locale it_IT');
        /** @phpstan-ignore argument.type */
        NationalData::fromArray($data);
    }

    private static function italy(): NationalData
    {
        $it = Utilities::jsonFileToObject(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'IT']));

        return NationalData::fromObject($it);
    }

    /** @return array<string,string> */
    private static function italianNames(): array
    {
        $file = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'IT', '{locale}' => 'it_IT']);
        /** @var array<string,string> $names */
        $names = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        return $names;
    }
}
