<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\RegionalData;

use LiturgicalCalendar\Api\Models\RegionalData\CalendarSettingsHistory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarSettingsHistory::class)]
final class CalendarSettingsHistoryTest extends TestCase
{
    public function testEachSettingIsLookedUpOnItsOwn(): void
    {
        // Deliberately not in chronological order
        $history = CalendarSettingsHistory::fromSource([
            ['until_year' => 2016, 'ascension' => 'THURSDAY', 'holydays_of_obligation' => ['Assumption' => false]],
            ['until_year' => 1990, 'ascension' => 'SUNDAY'],
            ['until_year' => 2007, 'holydays_of_obligation' => ['MaryMotherOfGod' => true]]
        ], CalendarSettingsHistory::NATIONAL_SETTINGS);

        self::assertSame([], $history->settingsIn(2016));
        self::assertSame(['ascension' => 'THURSDAY', 'holydays_of_obligation' => ['Assumption' => false]], $history->settingsIn(2015));
        self::assertSame($history->settingsIn(2015), $history->settingsIn(2007));
        self::assertSame(
            ['ascension' => 'THURSDAY', 'holydays_of_obligation' => ['Assumption' => false, 'MaryMotherOfGod' => true]],
            $history->settingsIn(2006)
        );
        self::assertSame('THURSDAY', $history->settingsIn(1990)['ascension'] ?? null);
        self::assertSame('SUNDAY', $history->settingsIn(1989)['ascension'] ?? null);
    }

    /** @return array<string,array{mixed}> */
    public static function malformedHistories(): array
    {
        return [
            'not a list'          => [['until_year' => 2004, 'ascension' => 'SUNDAY']],
            'no until_year'       => [[['ascension' => 'SUNDAY']]],
            'no setting'          => [[['until_year' => 2004]]],
            'unknown value'       => [[['until_year' => 2004, 'ascension' => 'MONDAY']]],
            'not a boolean'       => [[['until_year' => 2004, 'holydays_of_obligation' => ['Assumption' => 'no']]]],
            'the same year twice' => [[['until_year' => 2004, 'ascension' => 'SUNDAY'], ['until_year' => 2004, 'epiphany' => 'JAN6']]]
        ];
    }

    #[DataProvider('malformedHistories')]
    public function testAMalformedHistoryIsRefused(mixed $entries): void
    {
        $this->expectException(\ValueError::class);
        CalendarSettingsHistory::fromSource($entries, CalendarSettingsHistory::NATIONAL_SETTINGS);
    }

    public function testADioceseCannotSetHolyDaysOfObligation(): void
    {
        $this->expectException(\ValueError::class);
        CalendarSettingsHistory::fromSource(
            [['until_year' => 2004, 'holydays_of_obligation' => ['Assumption' => true]]],
            CalendarSettingsHistory::DIOCESAN_SETTINGS
        );
    }

    public function testANationCanHaveHadAnotherTransferOfImpededSolemnities(): void
    {
        $history = CalendarSettingsHistory::fromSource(
            [['until_year' => 2030, 'impeded_solemnity_transfer' => 'MONDAY_AFTER']],
            CalendarSettingsHistory::NATIONAL_SETTINGS
        );

        self::assertSame(['impeded_solemnity_transfer' => 'MONDAY_AFTER'], $history->settingsIn(2029));
        self::assertSame([], $history->settingsIn(2030));
    }

    public function testAnUnknownTransferOfImpededSolemnitiesIsRefused(): void
    {
        $this->expectException(\ValueError::class);
        CalendarSettingsHistory::fromSource(
            [['until_year' => 2030, 'impeded_solemnity_transfer' => 'TUESDAY_AFTER']],
            CalendarSettingsHistory::NATIONAL_SETTINGS
        );
    }

    public function testADioceseCannotSetTheTransferOfImpededSolemnities(): void
    {
        $this->expectException(\ValueError::class);
        CalendarSettingsHistory::fromSource(
            [['until_year' => 2030, 'impeded_solemnity_transfer' => 'SATURDAY_BEFORE']],
            CalendarSettingsHistory::DIOCESAN_SETTINGS
        );
    }

    /** @return array<string,array{string[]}> */
    public static function nationsAndDioceses(): array
    {
        return ['a nation' => [CalendarSettingsHistory::NATIONAL_SETTINGS], 'a diocese' => [CalendarSettingsHistory::DIOCESAN_SETTINGS]];
    }

    /** @param string[] $allowedSettings */
    #[DataProvider('nationsAndDioceses')]
    public function testANationOrADioceseCanHaveHadAnotherDayForTheChrismMass(array $allowedSettings): void
    {
        $history = CalendarSettingsHistory::fromSource([['until_year' => 2030, 'chrism_mass' => 'HOLY_TUESDAY']], $allowedSettings);

        self::assertSame(['chrism_mass' => 'HOLY_TUESDAY'], $history->settingsIn(2029));
        self::assertSame([], $history->settingsIn(2030));
    }

    public function testADayOutsideHolyWeekForTheChrismMassIsRefused(): void
    {
        $this->expectException(\ValueError::class);
        CalendarSettingsHistory::fromSource(
            [['until_year' => 2030, 'chrism_mass' => 'PALM_SUNDAY']],
            CalendarSettingsHistory::DIOCESAN_SETTINGS
        );
    }
}
