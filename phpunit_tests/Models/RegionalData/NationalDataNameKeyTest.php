<?php

namespace LiturgicalCalendar\Tests\Models\RegionalData;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemSetPropertyName;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\NationalData;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A national createNew or setProperty name row may name its event under a key of its own (`name_key`), so that
 * a celebration can change its name over the years (#1331): Blessed Katharine Drexel became a saint in 2000.
 */
#[CoversClass(LitCalItemCreateNewFixed::class)]
#[CoversClass(LitCalItemCreateNewMobile::class)]
#[CoversClass(LitCalItemSetPropertyName::class)]
#[CoversClass(NationalData::class)]
final class NationalDataNameKeyTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // Read-only: the US calendar's metadata and settings are read from the project's own jsondata/.
        Router::$apiFilePath = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
    }

    public function testCreateNewFixedTakesItsNameFromItsNameKey(): void
    {
        $us = self::usWith(self::fixedRow(['name_key' => 'PrayerUnborn_2003']));
        $us->setNames(['PrayerUnborn' => 'A', 'PrayerUnborn_2003' => 'B']);

        self::assertSame('B', self::firstEvent($us)->name);
    }

    public function testCreateNewMobileTakesItsNameFromItsNameKey(): void
    {
        $us = self::usWith(self::mobileRow(['name_key' => 'ThanksgivingDay_1970']));
        $us->setNames(['ThanksgivingDay' => 'A', 'ThanksgivingDay_1970' => 'B']);

        self::assertSame('B', self::firstEvent($us)->name);
    }

    public function testSetPropertyNameTakesItsNameFromItsNameKey(): void
    {
        $us = self::usWith(self::nameRow(['name_key' => 'StKatharineDrexel_2001']));
        $us->setNames(['StKatharineDrexel' => 'Blessed', 'StKatharineDrexel_2001' => 'Saint']);

        self::assertSame('Saint', self::firstEvent($us)->name);
    }

    public function testWithoutNameKeyTheEventKeyNamesTheRow(): void
    {
        $us = self::usWith(self::fixedRow([]), self::mobileRow([]), self::nameRow([]));
        $us->setNames(['PrayerUnborn' => 'P', 'ThanksgivingDay' => 'T', 'StKatharineDrexel' => 'K']);

        $names = [];
        foreach ($us->litcal as $item) {
            $names[] = $item->liturgical_event->name;
        }
        self::assertSame(['P', 'T', 'K'], $names);
    }

    public function testAMissingNameKeyEntryFails(): void
    {
        $us = self::usWith(self::nameRow(['name_key' => 'StKatharineDrexel_2001']));

        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('StKatharineDrexel_2001');
        $us->setNames(['StKatharineDrexel' => 'Blessed']);
    }

    public function testANonStringNameKeyIsRefused(): void
    {
        foreach ([self::fixedRow(['name_key' => 5]), self::mobileRow(['name_key' => 5]), self::nameRow(['name_key' => 5])] as $row) {
            try {
                self::usWith($row);
                self::fail('A non-string name_key was accepted for ' . $row['metadata']['action']);
            } catch (\ValueError $e) {
                self::assertStringContainsString('`name_key` must be a string', $e->getMessage());
            }
        }
    }

    public function testTheI18nCheckLooksForTheNameKey(): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('translation for event key StKatharineDrexel_2001 not found in locale en_US');
        self::build([self::nameRow(['name_key' => 'StKatharineDrexel_2001'])], ['en_US' => ['StKatharineDrexel' => 'Blessed']]);
    }

    /**
     * @param array<string,mixed> $extra
     * @return array{liturgical_event:array<string,mixed>,metadata:array<string,mixed>}
     */
    private static function fixedRow(array $extra): array
    {
        return [
            'liturgical_event' => ['event_key' => 'PrayerUnborn', 'day' => 22, 'month' => 1, 'grade' => 2, 'color' => ['purple'], 'common' => []] + $extra,
            'metadata'         => ['action' => 'createNew', 'since_year' => 2003],
        ];
    }

    /**
     * @param array<string,mixed> $extra
     * @return array{liturgical_event:array<string,mixed>,metadata:array<string,mixed>}
     */
    private static function mobileRow(array $extra): array
    {
        return [
            'liturgical_event' => ['event_key' => 'ThanksgivingDay', 'strtotime' => 'fourth thursday of november', 'grade' => 3, 'color' => ['white'], 'common' => ['Proper']] + $extra,
            'metadata'         => ['action' => 'createNew', 'since_year' => 1970],
        ];
    }

    /**
     * @param array<string,mixed> $extra
     * @return array{liturgical_event:array<string,mixed>,metadata:array<string,mixed>}
     */
    private static function nameRow(array $extra): array
    {
        return [
            'liturgical_event' => ['event_key' => 'StKatharineDrexel', 'name' => 'x'] + $extra,
            'metadata'         => ['action' => 'setProperty', 'property' => 'name', 'since_year' => 2001],
        ];
    }

    /**
     * The US calendar with only the given rows.
     *
     * @param array{liturgical_event:array<string,mixed>,metadata:array<string,mixed>} ...$rows
     */
    private static function usWith(array ...$rows): NationalData
    {
        return self::build(array_values($rows), null);
    }

    /**
     * @param list<array{liturgical_event:array<string,mixed>,metadata:array<string,mixed>}> $rows
     * @param array<string,array<string,string>>|null $i18n
     */
    private static function build(array $rows, ?array $i18n): NationalData
    {
        $file = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'US']);
        /** @var array<string,mixed> $data */
        $data           = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $data['litcal'] = $rows;
        if (null !== $i18n) {
            $data['i18n'] = $i18n;
        }

        /** @phpstan-ignore argument.type */
        return NationalData::fromArray($data);
    }

    private static function firstEvent(NationalData $us): \LiturgicalCalendar\Api\Models\LiturgicalEventData
    {
        foreach ($us->litcal as $item) {
            return $item->liturgical_event;
        }
        self::fail('No row');
    }
}
