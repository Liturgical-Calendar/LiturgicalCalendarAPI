<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsCommons;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A celebration that is removed or regraded must leave no stale entry in any of the collection's bags: the rank of
 * a day, and whether it is a privileged Sunday or weekday, are read from bag membership.
 *
 * Dates are consistent with 2025 where the key implies a season.
 */
#[CoversClass(LiturgicalEventCollection::class)]
final class LiturgicalEventCollectionBagsTest extends TestCase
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

    private function add(LiturgicalEventCollection $cal, string $key, string $date, LitGrade $grade): void
    {
        $common = LitCommons::create(['Martyrs:For Several Martyrs']);
        self::assertNotNull($common);

        $event = new LiturgicalEvent($key, new DateTime($date), LitColor::RED, LitEventType::FIXED, $grade, $common);
        $event->setReadings(new ReadingsCommons(LitCommons::create([LitCommon::NONE])));
        $cal->addLiturgicalEvent($key, $event);
    }

    public function testRemovedSundayLeavesNoTrace(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);
        self::assertSame(LitGrade::FEAST_LORD, $cal->highestRankOn(new DateTime('2025-02-09')));

        $cal->removeLiturgicalEvent('OrdSunday5');

        self::assertNull($cal->highestRankOn(new DateTime('2025-02-09')));
        self::assertNotContains('OrdSunday5', $cal->getFeastsLordKeys());
    }

    public function testRemovedAdventSundayIsNoLongerSunday(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Advent2', '2025-12-07', LitGrade::HIGHER_SOLEMNITY);
        self::assertTrue($cal->isSundayAdventLentEaster(new DateTime('2025-12-07')));

        $cal->removeLiturgicalEvent('Advent2');

        self::assertFalse($cal->isSundayAdventLentEaster(new DateTime('2025-12-07')));
        self::assertNull($cal->highestRankOn(new DateTime('2025-12-07')));
    }

    /** #1196: the Ascension is a Sunday of Easter only while it is on a Sunday. In 2025 it is on 29 May or 1 June. */
    public function testTheAscensionMovedOffASundayIsNoLongerOne(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Ascension', '2025-06-01', LitGrade::HIGHER_SOLEMNITY);
        self::assertTrue($cal->isSundayAdventLentEaster(new DateTime('2025-06-01')));

        $cal->moveLiturgicalEventDate('Ascension', new DateTime('2025-05-29'));

        self::assertFalse($cal->isSundayAdventLentEaster(new DateTime('2025-05-29')));
        self::assertFalse($cal->isSundayAdventLentEaster(new DateTime('2025-06-01')));
    }

    /** #1196: an Ascension added again on its Thursday, replacing the one on the Sunday, is no longer a Sunday of Easter. */
    public function testTheAscensionReplacedOnItsThursdayIsNoLongerASundayOfEaster(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Ascension', '2025-06-01', LitGrade::HIGHER_SOLEMNITY);
        self::assertTrue($cal->isSundayAdventLentEaster(new DateTime('2025-06-01')));

        $this->add($cal, 'Ascension', '2025-05-29', LitGrade::HIGHER_SOLEMNITY);
        self::assertFalse($cal->isSundayAdventLentEaster(new DateTime('2025-06-01')));
    }

    /** #1196: an Ascension moved onto the Sunday is then a Sunday of Easter. */
    public function testTheAscensionMovedOntoASundayIsOne(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Ascension', '2025-05-29', LitGrade::HIGHER_SOLEMNITY);
        self::assertFalse($cal->isSundayAdventLentEaster(new DateTime('2025-05-29')));

        $cal->moveLiturgicalEventDate('Ascension', new DateTime('2025-06-01'));

        self::assertTrue($cal->isSundayAdventLentEaster(new DateTime('2025-06-01')));
    }

    public function testRemovedWeekdayLeavesNoTrace(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OrdWeekday5Monday', '2025-02-10', LitGrade::WEEKDAY);
        $this->add($cal, 'LentWeekday1Monday', '2025-03-10', LitGrade::WEEKDAY);
        $this->add($cal, 'AdventWeekday2Monday', '2025-12-08', LitGrade::WEEKDAY);
        $this->add($cal, 'AdventWeekday3Wednesday', '2025-12-17', LitGrade::WEEKDAY);
        $this->add($cal, 'ChristmasWeekday1', '2025-12-29', LitGrade::WEEKDAY);
        $this->add($cal, 'DayAfterEpiphanyMonday', '2025-01-06', LitGrade::WEEKDAY);
        $this->add($cal, 'EasterWeekday2Monday', '2025-04-28', LitGrade::WEEKDAY);

        foreach (['OrdWeekday5Monday', 'LentWeekday1Monday', 'AdventWeekday2Monday', 'AdventWeekday3Wednesday', 'ChristmasWeekday1', 'DayAfterEpiphanyMonday', 'EasterWeekday2Monday'] as $key) {
            $cal->removeLiturgicalEvent($key);
        }

        self::assertSame([], $cal->getCalEventsFromDate(new DateTime('2025-02-10')));
        self::assertFalse($cal->inWeekdaysLent(new DateTime('2025-03-10')));
        self::assertFalse($cal->inWeekdaysAdvent(new DateTime('2025-12-08')));
        self::assertFalse($cal->inWeekdaysAdventAfterDec17(new DateTime('2025-12-17')));
        self::assertFalse($cal->inWeekdaysChristmas(new DateTime('2025-12-29')));
        self::assertFalse($cal->inWeekdaysEpiphany(new DateTime('2025-01-06')));
        self::assertFalse($cal->inWeekdaysEaster(new DateTime('2025-04-28')));
    }

    public function testRemovedSolemnityLordBVMIsForgotten(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'ImmaculateConception', '2025-12-08', LitGrade::SOLEMNITY);
        self::assertTrue($cal->isSolemnityLordBVM('ImmaculateConception'));

        $cal->removeLiturgicalEvent('ImmaculateConception');

        self::assertFalse($cal->isSolemnityLordBVM('ImmaculateConception'));
        self::assertNotContains('ImmaculateConception', $cal->getSolemnitiesLordBVMKeys());
        self::assertContains('ImmaculateConception', $cal->getSuppressedKeys());
    }

    public function testRegradeToFeastLordLandsInFeastsLord(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'SomeFeast', '2025-03-04', LitGrade::FEAST);

        self::assertTrue($cal->setProperty('SomeFeast', 'grade', LitGrade::FEAST_LORD));

        self::assertSame(LitGrade::FEAST_LORD, $cal->highestRankOn(new DateTime('2025-03-04')));
        self::assertContains('SomeFeast', $cal->getFeastsLordKeys());
        self::assertNotContains('SomeFeast', $cal->getFeastsKeys());
        self::assertNotContains('SomeFeast', $cal->getSolemnitiesKeys());
    }

    public function testRegradeFromFeastLordToFeastLeavesFeastsLord(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'SomeFeastLord', '2025-03-05', LitGrade::FEAST_LORD);

        self::assertTrue($cal->setProperty('SomeFeastLord', 'grade', LitGrade::FEAST));

        self::assertSame(LitGrade::FEAST, $cal->highestRankOn(new DateTime('2025-03-05')));
        self::assertNotContains('SomeFeastLord', $cal->getFeastsLordKeys());
        self::assertContains('SomeFeastLord', $cal->getFeastsKeys());
    }

    public function testRegradeSolemnityToMemorialLeavesSolemnities(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'SomeSolemnity', '2025-03-06', LitGrade::SOLEMNITY);

        self::assertTrue($cal->setProperty('SomeSolemnity', 'grade', LitGrade::MEMORIAL));

        self::assertSame(LitGrade::MEMORIAL, $cal->highestRankOn(new DateTime('2025-03-06')));
        self::assertNotContains('SomeSolemnity', $cal->getSolemnitiesKeys());
        self::assertContains('SomeSolemnity', $cal->getMemorialsKeys());
    }

    public function testRegradeBelowMemorialLeavesEveryRankedBag(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'SomeFeast', '2025-03-07', LitGrade::FEAST);

        self::assertTrue($cal->setProperty('SomeFeast', 'grade', LitGrade::MEMORIAL_OPT));

        self::assertNull($cal->highestRankOn(new DateTime('2025-03-07')));
        self::assertNotContains('SomeFeast', $cal->getFeastsKeys());
    }

    public function testRegradeKeepsSolemnityLordBVMMembership(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Assumption', '2025-08-15', LitGrade::SOLEMNITY);

        self::assertTrue($cal->setProperty('Assumption', 'grade', LitGrade::FEAST));

        self::assertTrue($cal->isSolemnityLordBVM('Assumption'));
        self::assertSame(LitGrade::FEAST, $cal->highestRankOn(new DateTime('2025-08-15')));
    }

    public function testRegradeToHigherSolemnityLandsInSolemnities(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'SomeFeastLord', '2025-03-08', LitGrade::FEAST_LORD);

        self::assertTrue($cal->setProperty('SomeFeastLord', 'grade', LitGrade::HIGHER_SOLEMNITY));

        self::assertSame(LitGrade::HIGHER_SOLEMNITY, $cal->highestRankOn(new DateTime('2025-03-08')));
        self::assertContains('SomeFeastLord', $cal->getSolemnitiesKeys());
        self::assertNotContains('SomeFeastLord', $cal->getFeastsLordKeys());
    }

    /**
     * Whether a celebration is kept only where it applies decides, when it is added, whether it ranks its day at all:
     * a later write would leave the bags describing the other value, so the collection refuses it.
     */
    public function testTheApplicabilityFlagCannotBeChangedAfterInsertion(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'SomeSolemnity', '2025-03-04', LitGrade::SOLEMNITY);

        try {
            $cal->setProperty('SomeSolemnity', 'only_where_applicable', true);
            self::fail('The applicability flag was written after insertion');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('only_where_applicable', $e->getMessage());
        }

        self::assertFalse($cal->getLiturgicalEvent('SomeSolemnity')?->only_where_applicable);
        self::assertSame(LitGrade::SOLEMNITY, $cal->highestRankOn(new DateTime('2025-03-04')));
    }
}
