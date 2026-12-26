<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Enum\CorpusChristi;
use LiturgicalCalendar\Api\Enum\Epiphany;
use LiturgicalCalendar\Api\Enum\SundayTransfer;
use LiturgicalCalendar\Api\Models\Calendar\GroupMemberSettingsLayer;
use LiturgicalCalendar\Api\Models\Metadata\MetadataDiocesanCalendarSettings;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which members of a group of dioceses have their own calendar calculated, and which holy days they disagree on. What
 * is added beside the group calendar is tested through the group route (`CalendarHandlerDiocesanGroupTest`).
 */
#[CoversClass(GroupMemberSettingsLayer::class)]
final class GroupMemberSettingsLayerTest extends TestCase
{
    private static string $savedApiPath     = '';
    private static string $savedApiFilePath = '';

    public static function setUpBeforeClass(): void
    {
        // CalendarParams builds the calendars metadata index from the bundled source data (see CalendarParamsTest)
        self::$savedApiPath     = isset(Router::$apiPath) ? Router::$apiPath : '';
        self::$savedApiFilePath = isset(Router::$apiFilePath) ? Router::$apiFilePath : '';
        Router::$apiPath        = '';
        Router::$apiFilePath    = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiPath     = self::$savedApiPath;
        Router::$apiFilePath = self::$savedApiFilePath;
    }

    private static function nationalParams(): CalendarParams
    {
        $params                = new CalendarParams();
        $params->Epiphany      = Epiphany::SUNDAY_JAN2_JAN8;
        $params->Ascension     = Ascension::SUNDAY;
        $params->CorpusChristi = CorpusChristi::SUNDAY;

        return $params;
    }

    public function testAMemberWithoutSettingsFollowsTheNation(): void
    {
        self::assertFalse(GroupMemberSettingsLayer::settingsDiffer(self::nationalParams(), null));
        self::assertFalse(GroupMemberSettingsLayer::settingsDiffer(self::nationalParams(), new MetadataDiocesanCalendarSettings()));
    }

    public function testAMemberWithTheNationsSettingsFollowsTheNation(): void
    {
        $same = new MetadataDiocesanCalendarSettings(Epiphany::SUNDAY_JAN2_JAN8, Ascension::SUNDAY, CorpusChristi::SUNDAY);

        self::assertFalse(GroupMemberSettingsLayer::settingsDiffer(self::nationalParams(), $same));
    }

    public function testEachOfTheThreeTemporaleSettingsMakesAMemberDiffer(): void
    {
        $national = self::nationalParams();

        self::assertTrue(GroupMemberSettingsLayer::settingsDiffer($national, new MetadataDiocesanCalendarSettings(Epiphany::JAN6)));
        self::assertTrue(GroupMemberSettingsLayer::settingsDiffer($national, new MetadataDiocesanCalendarSettings(null, Ascension::THURSDAY)));
        self::assertTrue(GroupMemberSettingsLayer::settingsDiffer($national, new MetadataDiocesanCalendarSettings(null, null, CorpusChristi::THURSDAY)));
    }

    /**
     * The Chrism Mass is a celebration of the Proper of Time: a member keeping it on another day than the nation is
     * calculated on its own. The nation that does not say keeps it on Holy Thursday.
     */
    public function testTheDayOfTheChrismMassMakesAMemberDiffer(): void
    {
        $national = self::nationalParams();
        $onDay    = static fn (ChrismMass $day): MetadataDiocesanCalendarSettings => new MetadataDiocesanCalendarSettings(null, null, null, null, null, $day);

        self::assertTrue(GroupMemberSettingsLayer::settingsDiffer($national, $onDay(ChrismMass::HOLY_TUESDAY)));
        self::assertFalse(GroupMemberSettingsLayer::settingsDiffer($national, $onDay(ChrismMass::HOLY_THURSDAY)));

        $national->ChrismMass = ChrismMass::HOLY_TUESDAY;
        self::assertFalse(GroupMemberSettingsLayer::settingsDiffer($national, $onDay(ChrismMass::HOLY_TUESDAY)));
        self::assertTrue(GroupMemberSettingsLayer::settingsDiffer($national, $onDay(ChrismMass::HOLY_THURSDAY)));
    }

    /**
     * The Assumption and All Saints are celebrations of the Proper of Saints: the member's own calendar would not be
     * compared for them.
     */
    public function testSundayTransfersOfSaintsDoNotMakeAMemberDiffer(): void
    {
        $transfers = new MetadataDiocesanCalendarSettings(null, null, null, SundayTransfer::SUNDAY_AFTER, SundayTransfer::SUNDAY_AFTER);

        self::assertFalse(GroupMemberSettingsLayer::settingsDiffer(self::nationalParams(), $transfers));
    }

    public function testDifferingHolyDaysNameEachDayTheTwoDisagreeOn(): void
    {
        $national = ['Christmas' => true, 'Epiphany' => false, 'Ascension' => true];
        $member   = ['Christmas' => true, 'Epiphany' => true, 'Ascension' => true, 'StJoseph' => true];

        self::assertSame(['Epiphany', 'StJoseph'], GroupMemberSettingsLayer::differingHolyDays($national, $member));
        self::assertSame([], GroupMemberSettingsLayer::differingHolyDays($national, $national));
    }
}
