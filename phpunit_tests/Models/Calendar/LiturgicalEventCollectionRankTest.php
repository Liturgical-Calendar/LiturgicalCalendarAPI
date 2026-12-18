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
 * `highestRankOn()` and `hasRankAtLeast()` answer "how high does this day rank" from bag membership, so they must
 * agree exactly with the composite `in…()` checks they are meant to replace.
 *
 * Dates are chosen to be consistent with 2025 where the key implies a season (Advent 2 is 7 Dec 2025, the 5th Sunday
 * of Ordinary Time is 9 Feb 2025), although the collection does not itself validate dates against keys.
 */
#[CoversClass(LiturgicalEventCollection::class)]
final class LiturgicalEventCollectionRankTest extends TestCase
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

    public function testEmptyDayHasNoRank(): void
    {
        $cal  = $this->makeCollection();
        $date = new DateTime('2025-03-03');

        self::assertNull($cal->highestRankOn($date));
        self::assertFalse($cal->hasRankAtLeast($date, LitGrade::MEMORIAL));
    }

    public function testOptionalMemorialHasNoRank(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'OptMem', '2025-03-03', LitGrade::MEMORIAL_OPT);

        self::assertNull($cal->highestRankOn(new DateTime('2025-03-03')));
    }

    public function testMemorialFeastAndFeastLordRanks(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Mem', '2025-03-03', LitGrade::MEMORIAL);
        $this->add($cal, 'Fea', '2025-03-04', LitGrade::FEAST);
        $this->add($cal, 'FeaLord', '2025-03-05', LitGrade::FEAST_LORD);

        self::assertSame(LitGrade::MEMORIAL, $cal->highestRankOn(new DateTime('2025-03-03')));
        self::assertSame(LitGrade::FEAST, $cal->highestRankOn(new DateTime('2025-03-04')));
        self::assertSame(LitGrade::FEAST_LORD, $cal->highestRankOn(new DateTime('2025-03-05')));
    }

    public function testOrdinarySundayRanksAsFeastLord(): void
    {
        $cal  = $this->makeCollection();
        $date = new DateTime('2025-02-09');
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);

        self::assertSame(LitGrade::FEAST_LORD, $cal->highestRankOn($date));
        self::assertTrue($cal->hasRankAtLeast($date, LitGrade::FEAST));
        self::assertFalse($cal->hasRankAtLeast($date, LitGrade::SOLEMNITY));
    }

    public function testRemovedFeastLordLeavesNoRank(): void
    {
        $cal  = $this->makeCollection();
        $date = new DateTime('2025-02-09');
        $this->add($cal, 'OrdSunday5', '2025-02-09', LitGrade::FEAST_LORD);

        $cal->removeLiturgicalEvent('OrdSunday5');

        self::assertNull($cal->highestRankOn($date));
        self::assertNotContains('OrdSunday5', $cal->getFeastsLordKeys());
    }

    public function testSundayOfAdventOutranksSolemnity(): void
    {
        $date = new DateTime('2025-12-07');

        $higherFirst = $this->makeCollection();
        $this->add($higherFirst, 'Advent2', '2025-12-07', LitGrade::HIGHER_SOLEMNITY);
        $this->add($higherFirst, 'Sol', '2025-12-07', LitGrade::SOLEMNITY);
        self::assertSame(LitGrade::HIGHER_SOLEMNITY, $higherFirst->highestRankOn($date));

        $solemnityFirst = $this->makeCollection();
        $this->add($solemnityFirst, 'Sol', '2025-12-07', LitGrade::SOLEMNITY);
        $this->add($solemnityFirst, 'Advent2', '2025-12-07', LitGrade::HIGHER_SOLEMNITY);
        self::assertSame(LitGrade::HIGHER_SOLEMNITY, $solemnityFirst->highestRankOn($date));
    }

    public function testLoneSolemnityRanksAsSolemnity(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Sol', '2025-12-08', LitGrade::SOLEMNITY);

        self::assertSame(LitGrade::SOLEMNITY, $cal->highestRankOn(new DateTime('2025-12-08')));
    }

    public function testTwoBagsOnOneDayGiveTheHighest(): void
    {
        $date = new DateTime('2025-03-03');

        $memorialFirst = $this->makeCollection();
        $this->add($memorialFirst, 'Mem', '2025-03-03', LitGrade::MEMORIAL);
        $this->add($memorialFirst, 'Sol', '2025-03-03', LitGrade::SOLEMNITY);
        self::assertSame(LitGrade::SOLEMNITY, $memorialFirst->highestRankOn($date));

        $solemnityFirst = $this->makeCollection();
        $this->add($solemnityFirst, 'Sol', '2025-03-03', LitGrade::SOLEMNITY);
        $this->add($solemnityFirst, 'Mem', '2025-03-03', LitGrade::MEMORIAL);
        self::assertSame(LitGrade::SOLEMNITY, $solemnityFirst->highestRankOn($date));
    }

    public function testRegradedEventTakesItsNewRank(): void
    {
        $cal  = $this->makeCollection();
        $date = new DateTime('2025-03-04');
        $this->add($cal, 'Fea', '2025-03-04', LitGrade::FEAST);
        self::assertSame(LitGrade::FEAST, $cal->highestRankOn($date));

        self::assertTrue($cal->setProperty('Fea', 'grade', LitGrade::MEMORIAL));

        self::assertSame(LitGrade::MEMORIAL, $cal->highestRankOn($date));
    }

    public function testEquivalentToCompositeChecks(): void
    {
        $cal = $this->makeCollection();
        $this->add($cal, 'Mem', '2025-03-03', LitGrade::MEMORIAL);
        $this->add($cal, 'Fea', '2025-03-04', LitGrade::FEAST);
        $this->add($cal, 'FeaLord', '2025-03-05', LitGrade::FEAST_LORD);
        $this->add($cal, 'Sol', '2025-03-06', LitGrade::SOLEMNITY);
        $this->add($cal, 'Advent2', '2025-12-07', LitGrade::HIGHER_SOLEMNITY);
        $this->add($cal, 'OptMem', '2025-03-08', LitGrade::MEMORIAL_OPT);
        $this->add($cal, 'MemB', '2025-03-09', LitGrade::MEMORIAL);
        $this->add($cal, 'SolB', '2025-03-09', LitGrade::SOLEMNITY);

        $date = new DateTime('2025-03-01');
        $end  = new DateTime('2025-03-12');
        $dec  = new DateTime('2025-12-06');
        $days = [];
        while ($date <= $end) {
            $days[] = clone $date;
            $date->modify('+1 day');
        }
        $days[] = $dec;
        $days[] = new DateTime('2025-12-07');
        $days[] = new DateTime('2025-12-08');

        foreach ($days as $d) {
            $label = $d->format('Y-m-d');
            self::assertSame($cal->inSolemnities($d), $cal->hasRankAtLeast($d, LitGrade::SOLEMNITY), $label . ' SOLEMNITY');
            self::assertSame($cal->inSolemnitiesOrFeasts($d), $cal->hasRankAtLeast($d, LitGrade::FEAST), $label . ' FEAST');
            self::assertSame($cal->inSolemnitiesFeastsOrMemorials($d), $cal->hasRankAtLeast($d, LitGrade::MEMORIAL), $label . ' MEMORIAL');
            self::assertSame($cal->inSolemnities($d) || $cal->inFeastsLord($d), $cal->hasRankAtLeast($d, LitGrade::FEAST_LORD), $label . ' FEAST_LORD');
        }
    }
}
