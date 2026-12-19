<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar\Precedence;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\RomanDaySettler;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\SettleAction;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\SettleOutcome;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsCommons;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * `RomanDaySettler` decides what a layer's proper celebrations do to the rest of their day, by the Table of Liturgical
 * Days, and only decides: it returns actions and never changes the collection.
 *
 * Dates are consistent with 2025: the 5th Sunday of Ordinary Time is 9 Feb, the Second Sunday after Christmas 5 Jan,
 * the Holy Family 28 Dec, the Transfiguration a Wednesday (6 Aug), the Second Sunday of Advent 7 Dec, and 18 Dec a
 * Thursday of Advent.
 */
#[CoversClass(RomanDaySettler::class)]
#[CoversClass(SettleAction::class)]
final class RomanDaySettlerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    private function makeCollection(): LiturgicalEventCollection
    {
        $params = new CalendarParams();
        $params->setParams(['year' => 2025, 'locale' => 'en']);

        return new LiturgicalEventCollection($params);
    }

    private function add(
        LiturgicalEventCollection $cal,
        string $key,
        string $date,
        LitGrade $grade,
        bool $onlyWhereApplicable = false
    ): void {
        $common = LitCommons::create(['Martyrs:For Several Martyrs']);
        self::assertNotNull($common);

        $event = new LiturgicalEvent($key, new DateTime($date), LitColor::RED, LitEventType::FIXED, $grade, $common);
        $event->setReadings(new ReadingsCommons(LitCommons::create([LitCommon::NONE])));
        $event->only_where_applicable = $onlyWhereApplicable;
        $cal->addLiturgicalEvent($key, $event);
    }

    /**
     * @param list<SettleAction> $actions
     * @return list<array{string, string, ?string}>
     */
    private static function flatten(array $actions): array
    {
        return array_map(
            static fn (SettleAction $a): array => [$a->outcome->name, $a->eventKey, $a->byEventKey],
            $actions
        );
    }

    /**
     * @param list<string> $properKeys
     * @return list<array{string, string, ?string}>
     */
    private static function settle(LiturgicalEventCollection $cal, string $date, array $properKeys): array
    {
        return self::flatten(( new RomanDaySettler($cal) )->settle(new DateTime($date), $properKeys));
    }

    // Rule 1

    public function testProperFeastOnOrdinarySundayIsOmitted(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeast', '2025-02-09', LitGrade::FEAST);

        self::assertSame(
            [['OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD', 'ProperFeast', 'OrdSunday5']],
            self::settle($cal, '2025-02-09', ['ProperFeast'])
        );
    }

    public function testProperFeastOnSundayOfChristmasTimeIsOmitted(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Christmas2', '2025-01-05', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeast', '2025-01-05', LitGrade::FEAST);

        self::assertSame(
            [['OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD', 'ProperFeast', 'Christmas2']],
            self::settle($cal, '2025-01-05', ['ProperFeast'])
        );
    }

    public function testProperFeastOnGeneralFeastOfTheLordIsOmitted(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Transfiguration', '2025-08-06', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeast', '2025-08-06', LitGrade::FEAST);

        self::assertSame(
            [['OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD', 'ProperFeast', 'Transfiguration']],
            self::settle($cal, '2025-08-06', ['ProperFeast'])
        );
    }

    /** A proper feast of the Lord ranks with the proper feasts (Table, n. 8), below a Sunday of Ordinary Time (n. 6). */
    public function testProperFeastOfTheLordOnOrdinarySundayIsOmitted(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeastLord', '2025-02-09', LitGrade::FEAST_LORD);

        self::assertSame(
            [['OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD', 'ProperFeastLord', 'OrdSunday5']],
            self::settle($cal, '2025-02-09', ['ProperFeastLord'])
        );
    }

    /** A proper feast of the Lord (Table, n. 8) gives way to a feast of the Lord of the General Calendar (n. 5). */
    public function testProperFeastOfTheLordOnGeneralFeastOfTheLordIsOmitted(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Transfiguration', '2025-08-06', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeastLord', '2025-08-06', LitGrade::FEAST_LORD);

        self::assertSame(
            [['OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD', 'ProperFeastLord', 'Transfiguration']],
            self::settle($cal, '2025-08-06', ['ProperFeastLord'])
        );
    }

    /** On a weekday both are proper feasts (Table, n. 8): neither omits the other. */
    public function testProperFeastBesideProperFeastOfTheLordIsNotOmitted(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'ProperFeastLord', '2025-08-06', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeast', '2025-08-06', LitGrade::FEAST);

        self::assertSame([], self::settle($cal, '2025-08-06', ['ProperFeastLord', 'ProperFeast']));
    }

    // Rule 2

    public function testProperSolemnityReplacesOrdinarySunday(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperSolemnity', '2025-02-09', LitGrade::SOLEMNITY);

        self::assertSame(
            [['SUNDAY_REPLACED_BY_SOLEMNITY', 'OrdSunday5', 'ProperSolemnity']],
            self::settle($cal, '2025-02-09', ['ProperSolemnity'])
        );
    }

    public function testProperSolemnityReplacesSundayOfChristmasTime(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Christmas2', '2025-01-05', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperSolemnity', '2025-01-05', LitGrade::SOLEMNITY);

        self::assertSame(
            [['SUNDAY_REPLACED_BY_SOLEMNITY', 'Christmas2', 'ProperSolemnity']],
            self::settle($cal, '2025-01-05', ['ProperSolemnity'])
        );
    }

    public function testProperSolemnityReplacesFeastOfTheLord(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Transfiguration', '2025-08-06', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperSolemnity', '2025-08-06', LitGrade::SOLEMNITY);

        self::assertSame(
            [['FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY', 'Transfiguration', 'ProperSolemnity']],
            self::settle($cal, '2025-08-06', ['ProperSolemnity'])
        );
    }

    /**
     * The Holy Family is a feast of the Lord that keeps a Sunday, not a Sunday: a solemnity replaces it as a feast of
     * the Lord.
     */
    public function testProperSolemnityReplacesHolyFamilyAsFeastOfTheLord(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'HolyFamily', '2025-12-28', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperSolemnity', '2025-12-28', LitGrade::SOLEMNITY);

        self::assertSame(
            [['FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY', 'HolyFamily', 'ProperSolemnity']],
            self::settle($cal, '2025-12-28', ['ProperSolemnity'])
        );
    }

    // Rule 3

    public function testProperFeastSuppressesMemorialsAndRemovesWeekday(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdWeekday8Tuesday', '2025-03-04', LitGrade::WEEKDAY);
        $this->add($cal, 'GeneralMemorial', '2025-03-04', LitGrade::MEMORIAL);
        $this->add($cal, 'GeneralOptionalMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);
        $this->add($cal, 'GeneralCommemoration', '2025-03-04', LitGrade::COMMEMORATION);
        $this->add($cal, 'ProperFeast', '2025-03-04', LitGrade::FEAST);

        self::assertSame(
            [
                ['MEMORIAL_SUPPRESSED', 'GeneralMemorial', 'ProperFeast'],
                ['MEMORIAL_SUPPRESSED', 'GeneralOptionalMemorial', 'ProperFeast'],
                ['MEMORIAL_SUPPRESSED', 'GeneralCommemoration', 'ProperFeast'],
                ['WEEKDAY_REMOVED', 'OrdWeekday8Tuesday', 'ProperFeast'],
            ],
            self::settle($cal, '2025-03-04', ['ProperFeast'])
        );
    }

    public function testProperMemorialOnGeneralFeastIsSuppressed(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'GeneralFeast', '2025-03-04', LitGrade::FEAST);
        $this->add($cal, 'ProperMemorial', '2025-03-04', LitGrade::MEMORIAL);

        self::assertSame(
            [['MEMORIAL_SUPPRESSED', 'ProperMemorial', 'GeneralFeast']],
            self::settle($cal, '2025-03-04', ['ProperMemorial'])
        );
    }

    // Rule 4

    /**
     * Rule 3 for an obligatory memorial: only optional memorials allow other optional memorials and the weekday beside
     * them, so a proper obligatory memorial suppresses the optional memorials of its day, and rule 4 removes the weekday.
     */
    public function testProperMemorialSuppressesOptionalMemorialsAndRemovesTheWeekday(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdWeekday8Tuesday', '2025-03-04', LitGrade::WEEKDAY);
        $this->add($cal, 'GeneralOptionalMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);
        $this->add($cal, 'OtherOptionalMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);
        $this->add($cal, 'ProperMemorial', '2025-03-04', LitGrade::MEMORIAL);

        self::assertSame(
            [
                ['MEMORIAL_SUPPRESSED', 'GeneralOptionalMemorial', 'ProperMemorial'],
                ['MEMORIAL_SUPPRESSED', 'OtherOptionalMemorial', 'ProperMemorial'],
                ['WEEKDAY_REMOVED', 'OrdWeekday8Tuesday', 'ProperMemorial']
            ],
            self::settle($cal, '2025-03-04', ['ProperMemorial'])
        );
    }

    /**
     * Two obligatory memorials that coincide are both reduced to optional memorials when the second is created: the
     * settler then leaves both, and the weekday beside them.
     */
    public function testTwoMemorialsReducedToOptionalMemorialsAreBothLeft(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdWeekday8Tuesday', '2025-03-04', LitGrade::WEEKDAY);
        $this->add($cal, 'GeneralMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);
        $this->add($cal, 'ProperMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);

        self::assertSame([], self::settle($cal, '2025-03-04', ['ProperMemorial']));
    }

    /**
     * Rule 3 acts only from an obligatory memorial up: on a privileged weekday a proper memorial is a commemoration, which
     * has no rank, so a day topped by commemorations suppresses nothing (18 December 2025, a Thursday of Advent).
     */
    public function testADayToppedByCommemorationsSuppressesNothing(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'AdventWeekday3Thursday', '2025-12-18', LitGrade::WEEKDAY);
        $this->add($cal, 'GeneralCommemoration', '2025-12-18', LitGrade::COMMEMORATION);
        $this->add($cal, 'ProperMemorial', '2025-12-18', LitGrade::COMMEMORATION);

        self::assertSame([], self::settle($cal, '2025-12-18', ['ProperMemorial']));
    }

    /** A proper optional memorial suppresses nothing: optional memorials stand beside one another. */
    public function testProperOptionalMemorialBesideOptionalMemorialNoActions(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdWeekday8Tuesday', '2025-03-04', LitGrade::WEEKDAY);
        $this->add($cal, 'GeneralOptionalMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);
        $this->add($cal, 'ProperOptionalMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);

        self::assertSame([], self::settle($cal, '2025-03-04', ['ProperOptionalMemorial']));
    }

    // Rule 4 on the privileged weekdays: as the General Roman Calendar does in each period

    /**
     * A feast (Table, n. 8) precedes a weekday of Lent (n. 9): a proper feast removes it, as the Chair of St Peter does
     * in the General Roman Calendar. 8 March 2025 is the Saturday after Ash Wednesday.
     */
    public function testWeekdayAfterAshWednesdayGivesWayToProperFeast(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'SaturdayAfterAshWednesday', '2025-03-08', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperFeast', '2025-03-08', LitGrade::FEAST);

        self::assertSame(
            [['WEEKDAY_REMOVED', 'SaturdayAfterAshWednesday', 'ProperFeast']],
            self::settle($cal, '2025-03-08', ['ProperFeast'])
        );
    }

    public function testWeekdayOfLentGivesWayToProperFeastAndItsCommemorationIsSuppressed(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'LentWeekday1Thursday', '2025-03-13', LitGrade::WEEKDAY);
        $this->add($cal, 'GeneralCommemoration', '2025-03-13', LitGrade::COMMEMORATION);
        $this->add($cal, 'ProperFeast', '2025-03-13', LitGrade::FEAST);

        self::assertSame(
            [
                ['MEMORIAL_SUPPRESSED', 'GeneralCommemoration', 'ProperFeast'],
                ['WEEKDAY_REMOVED', 'LentWeekday1Thursday', 'ProperFeast']
            ],
            self::settle($cal, '2025-03-13', ['ProperFeast'])
        );
    }

    /**
     * A privileged weekday (n. 9) precedes an obligatory memorial (n. 10): should a proper memorial reach a weekday of
     * Lent unreduced, the weekday stays.
     */
    public function testWeekdayOfLentStaysBesideAnObligatoryMemorial(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'LentWeekday1Thursday', '2025-03-13', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperMemorial', '2025-03-13', LitGrade::MEMORIAL);

        self::assertSame([], self::settle($cal, '2025-03-13', ['ProperMemorial']));
    }

    /** Likewise a weekday of Advent from 17 December. */
    public function testWeekdayOfAdventFrom17DecemberStaysBesideAnObligatoryMemorial(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'AdventWeekdayDec18', '2025-12-18', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperMemorial', '2025-12-18', LitGrade::MEMORIAL);

        self::assertSame([], self::settle($cal, '2025-12-18', ['ProperMemorial']));
    }

    /** A proper solemnity removes a weekday of Lent too. */
    public function testWeekdayOfLentGivesWayToProperSolemnity(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'LentWeekday1Thursday', '2025-03-13', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperSolemnity', '2025-03-13', LitGrade::SOLEMNITY);

        self::assertSame(
            [['WEEKDAY_REMOVED', 'LentWeekday1Thursday', 'ProperSolemnity']],
            self::settle($cal, '2025-03-13', ['ProperSolemnity'])
        );
    }

    /**
     * A feast precedes a weekday of Advent from 17 December (Table, nn. 8 and 9): a proper feast removes the weekday.
     */
    public function testWeekdayOfAdventFrom17DecemberGivesWayToProperFeast(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'AdventWeekdayDec18', '2025-12-18', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperFeast', '2025-12-18', LitGrade::FEAST);

        self::assertSame(
            [['WEEKDAY_REMOVED', 'AdventWeekdayDec18', 'ProperFeast']],
            self::settle($cal, '2025-12-18', ['ProperFeast'])
        );
    }

    /** Likewise a day within the Octave of Christmas (calculateWeekdaysChristmasOctave()). */
    public function testDayWithinTheOctaveOfChristmasGivesWayToProperFeast(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'ChristmasWeekdayDec29', '2025-12-29', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperFeast', '2025-12-29', LitGrade::FEAST);

        self::assertSame(
            [['WEEKDAY_REMOVED', 'ChristmasWeekdayDec29', 'ProperFeast']],
            self::settle($cal, '2025-12-29', ['ProperFeast'])
        );
    }

    // Order: later rules see what earlier rules left

    public function testProperSolemnityOnOrdinarySundaySuppressesMemorialAndNothingElse(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'GeneralMemorial', '2025-02-09', LitGrade::MEMORIAL);
        $this->add($cal, 'ProperSolemnity', '2025-02-09', LitGrade::SOLEMNITY);

        self::assertSame(
            [
                ['SUNDAY_REPLACED_BY_SOLEMNITY', 'OrdSunday5', 'ProperSolemnity'],
                ['MEMORIAL_SUPPRESSED', 'GeneralMemorial', 'ProperSolemnity'],
            ],
            self::settle($cal, '2025-02-09', ['ProperSolemnity'])
        );
    }

    public function testOmittedFeastDoesNotSuppressTheMemorialTheSundaySuppresses(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeast', '2025-02-09', LitGrade::FEAST);
        $this->add($cal, 'GeneralMemorial', '2025-02-09', LitGrade::MEMORIAL);

        self::assertSame(
            [
                ['OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD', 'ProperFeast', 'OrdSunday5'],
                ['MEMORIAL_SUPPRESSED', 'GeneralMemorial', 'OrdSunday5'],
            ],
            self::settle($cal, '2025-02-09', ['ProperFeast'])
        );
    }

    // No actions

    public function testNoProperKeysNoActions(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'SomeFeast', '2025-02-09', LitGrade::FEAST);
        $this->add($cal, 'SomeMemorial', '2025-02-09', LitGrade::MEMORIAL);

        self::assertSame([], self::settle($cal, '2025-02-09', []));
    }

    public function testOnlyWhereApplicableSolemnityOnSundayNoActions(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday30', '2025-10-26', LitGrade::FEAST_LORD);
        $this->add($cal, 'DedicationUnknown', '2025-10-26', LitGrade::SOLEMNITY, true);

        self::assertSame([], self::settle($cal, '2025-10-26', ['DedicationUnknown']));
    }

    public function testOnlyWhereApplicableMemorialIsNeverActedOn(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdWeekday8Tuesday', '2025-03-04', LitGrade::WEEKDAY);
        $this->add($cal, 'LocalMemorial', '2025-03-04', LitGrade::MEMORIAL, true);
        $this->add($cal, 'ProperFeast', '2025-03-04', LitGrade::FEAST);

        self::assertSame(
            [['WEEKDAY_REMOVED', 'OrdWeekday8Tuesday', 'ProperFeast']],
            self::settle($cal, '2025-03-04', ['ProperFeast'])
        );
    }

    public function testProperOptionalMemorialOnWeekdayNoActions(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdWeekday8Tuesday', '2025-03-04', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperOptionalMemorial', '2025-03-04', LitGrade::MEMORIAL_OPT);

        self::assertSame([], self::settle($cal, '2025-03-04', ['ProperOptionalMemorial']));
    }

    public function testProperMemorialReducedToCommemorationOn18DecemberNoActions(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'AdventWeekday3Thursday', '2025-12-18', LitGrade::WEEKDAY);
        $this->add($cal, 'ProperMemorial', '2025-12-18', LitGrade::COMMEMORATION);

        self::assertSame([], self::settle($cal, '2025-12-18', ['ProperMemorial']));
    }

    public function testSundayOfAdventIsNeverTouched(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Advent2', '2025-12-07', LitGrade::HIGHER_SOLEMNITY);
        $this->add($cal, 'ProperFeast', '2025-12-07', LitGrade::FEAST);
        $this->add($cal, 'ProperSolemnity', '2025-12-07', LitGrade::SOLEMNITY);

        self::assertSame([], self::settle($cal, '2025-12-07', ['ProperFeast', 'ProperSolemnity']));
    }

    // A celebration never omits or replaces itself

    /** A row that regrades a Sunday of Ordinary Time makes it proper: rule 1 must not omit it for meeting itself. */
    public function testAProperSundayIsNotOmittedByItself(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);

        self::assertSame([], self::settle($cal, '2025-02-09', ['OrdSunday5']));
    }

    /** The same, when the Sunday is regraded to a Feast. */
    public function testAProperSundayGradedAsAFeastIsNotOmittedByItself(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST);

        self::assertSame([], self::settle($cal, '2025-02-09', ['OrdSunday5']));
    }

    /** A Sunday regraded to a Solemnity is the proper Solemnity of rule 2, and does not replace itself. */
    public function testASundayRegradedToASolemnityDoesNotReplaceItself(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::SOLEMNITY);

        self::assertSame([], self::settle($cal, '2025-02-09', ['OrdSunday5']));
    }

    /** A distinct proper Feast still gives way to the Sunday, even when the Sunday is proper too. */
    public function testADistinctProperFeastStillGivesWayToAProperSunday(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperFeast', '2025-02-09', LitGrade::FEAST);

        self::assertSame(
            [['OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD', 'ProperFeast', 'OrdSunday5']],
            self::settle($cal, '2025-02-09', ['OrdSunday5', 'ProperFeast'])
        );
    }

    /** A distinct proper Solemnity still replaces the Sunday, even when the Sunday is proper too. */
    public function testADistinctProperSolemnityStillReplacesAProperSunday(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'ProperSolemnity', '2025-02-09', LitGrade::SOLEMNITY);

        self::assertSame(
            [['SUNDAY_REPLACED_BY_SOLEMNITY', 'OrdSunday5', 'ProperSolemnity']],
            self::settle($cal, '2025-02-09', ['OrdSunday5', 'ProperSolemnity'])
        );
    }

    public function testSettleDoesNotChangeTheCollection(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        $this->add($cal, 'GeneralMemorial', '2025-02-09', LitGrade::MEMORIAL);
        $this->add($cal, 'ProperSolemnity', '2025-02-09', LitGrade::SOLEMNITY);
        $date = new DateTime('2025-02-09');

        $actions = ( new RomanDaySettler($cal) )->settle($date, ['ProperSolemnity']);

        self::assertCount(2, $actions);
        self::assertSame(
            ['OrdSunday5', 'GeneralMemorial', 'ProperSolemnity'],
            array_keys($cal->getCalEventsFromDate($date))
        );
        self::assertContains('OrdSunday5', $cal->getFeastsLordKeys());
        self::assertContains('GeneralMemorial', $cal->getMemorialsKeys());
        self::assertSame(LitGrade::SOLEMNITY, $cal->highestRankOn($date));
    }

    public function testSettleActionCarriesItsValues(): void
    {
        $action = new SettleAction(SettleOutcome::WEEKDAY_REMOVED, 'OrdWeekday8Tuesday', 'ProperMemorial');

        self::assertSame(SettleOutcome::WEEKDAY_REMOVED, $action->outcome);
        self::assertSame('OrdWeekday8Tuesday', $action->eventKey);
        self::assertSame('ProperMemorial', $action->byEventKey);
    }
}
