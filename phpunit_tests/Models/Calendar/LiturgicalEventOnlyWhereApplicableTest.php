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
use LiturgicalCalendar\Api\Models\LitCalItem;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A celebration marked `only_where_applicable` (the anniversary of the dedication of churches whose date is unknown)
 * is kept only in the churches it concerns: it is shown in the calendar, but takes no part in precedence.
 *
 * 26 October 2025 is the 30th Sunday in Ordinary Time, which ranks as a Feast of the Lord.
 */
#[CoversClass(LiturgicalEvent::class)]
#[CoversClass(LiturgicalEventCollection::class)]
final class LiturgicalEventOnlyWhereApplicableTest extends TestCase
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

    private function makeEvent(string $key, string $date, LitGrade $grade, bool $onlyWhereApplicable = false): LiturgicalEvent
    {
        $common = LitCommons::create([LitCommon::NONE]);
        self::assertNotNull($common);

        $event                        = new LiturgicalEvent($key, new DateTime($date), LitColor::WHITE, LitEventType::FIXED, $grade, $common);
        $event->event_key             = $key;
        $event->only_where_applicable = $onlyWhereApplicable;
        $event->setReadings(new ReadingsCommons($common));
        return $event;
    }

    public function testFlagDefaultsToFalseAndIsOmittedFromSerialization(): void
    {
        $event = $this->makeEvent('OrdSunday30', '2025-10-26', LitGrade::FEAST_LORD);

        self::assertFalse($event->only_where_applicable);
        self::assertArrayNotHasKey('only_where_applicable', $event->jsonSerialize());
    }

    public function testFlagIsSerializedWhenTrue(): void
    {
        $event = $this->makeEvent('DedicationUnknown', '2025-10-26', LitGrade::SOLEMNITY, true);

        self::assertTrue($event->jsonSerialize()['only_where_applicable'] ?? null);
    }

    public function testFlagIsCarriedFromTheCreateNewRow(): void
    {
        $item = LitCalItem::fromObject((object) [
            'liturgical_event' => (object) [
                'event_key'             => 'DedicationUnknown',
                'day'                   => 25,
                'month'                 => 10,
                'color'                 => ['white'],
                'grade'                 => 6,
                'common'                => [],
                'only_where_applicable' => true,
            ],
            'metadata'         => (object) ['action' => 'createNew', 'since_year' => 2025],
        ]);
        $item->setName('Dedication of churches whose date is unknown');
        $row = $item->liturgical_event;
        self::assertInstanceOf(LitCalItemCreateNewFixed::class, $row);
        $row->setDate(new DateTime('2025-10-25'));

        self::assertTrue(LiturgicalEvent::fromObject($row)->only_where_applicable);
    }

    public function testFlaggedSolemnityTakesNoPartInPrecedence(): void
    {
        $cal  = $this->makeCollection();
        $date = new DateTime('2025-10-26');
        $cal->addLiturgicalEvent('OrdSunday30', $this->makeEvent('OrdSunday30', '2025-10-26', LitGrade::FEAST_LORD));
        $cal->addLiturgicalEvent('DedicationUnknown', $this->makeEvent('DedicationUnknown', '2025-10-26', LitGrade::SOLEMNITY, true));

        self::assertSame(LitGrade::FEAST_LORD, $cal->highestRankOn($date));
        self::assertFalse($cal->inSolemnities($date));
        self::assertNull($cal->solemnityKeyFromDate($date));
        self::assertNotContains('DedicationUnknown', $cal->getSolemnitiesKeys());
        self::assertNotNull($cal->getLiturgicalEvent('DedicationUnknown'));
        self::assertArrayHasKey('DedicationUnknown', $cal->getCalEventsFromDate($date));
    }

    public function testFlaggedCelebrationStaysUnrankedAfterARegrade(): void
    {
        $cal  = $this->makeCollection();
        $date = new DateTime('2025-10-25');
        $cal->addLiturgicalEvent('DedicationUnknown', $this->makeEvent('DedicationUnknown', '2025-10-25', LitGrade::SOLEMNITY, true));

        self::assertTrue($cal->setProperty('DedicationUnknown', 'grade', LitGrade::FEAST));

        self::assertNull($cal->highestRankOn($date));
        self::assertNotContains('DedicationUnknown', $cal->getFeastsKeys());
    }

    /**
     * Builds the Vigil Mass of `$event` the way setYearCyclesAndVigils() does, in a 2025 calendar that has Palm Sunday,
     * Easter and the Second Sunday of Easter (the vigil rules read them).
     */
    private function calculateVigilMass(LiturgicalEventCollection $cal, LiturgicalEvent $event): void
    {
        $cal->addLiturgicalEvent('PalmSun', $this->makeEvent('PalmSun', '2025-04-13', LitGrade::HIGHER_SOLEMNITY));
        $cal->addLiturgicalEvent('Easter', $this->makeEvent('Easter', '2025-04-20', LitGrade::HIGHER_SOLEMNITY));
        $cal->addLiturgicalEvent('Easter2', $this->makeEvent('Easter2', '2025-04-27', LitGrade::HIGHER_SOLEMNITY));
        ( new \ReflectionMethod($cal, 'calculateVigilMass') )->invoke($cal, $event);
    }

    /**
     * A flagged Solemnity on the day after another Solemnity has no Vigil Mass: its vigil gives way, and the other
     * Solemnity keeps Vespers II.
     */
    public function testTheVigilOfAFlaggedSolemnityGivesWayToAnotherSolemnity(): void
    {
        $cal     = $this->makeCollection();
        $peter   = $this->makeEvent('StsPeterPaulAp', '2025-06-29', LitGrade::SOLEMNITY);
        $flagged = $this->makeEvent('DedicationUnknown', '2025-06-30', LitGrade::SOLEMNITY, true);
        $cal->addLiturgicalEvent('StsPeterPaulAp', $peter);
        $cal->addLiturgicalEvent('DedicationUnknown', $flagged);
        $peter->has_vesper_ii = true;

        $this->calculateVigilMass($cal, $flagged);

        self::assertNull($cal->getLiturgicalEvent('DedicationUnknown_vigil'));
        self::assertFalse($flagged->has_vigil_mass);
        self::assertFalse($flagged->has_vesper_i);
        self::assertTrue($peter->has_vesper_ii);
    }

    /**
     * Even when it would otherwise take precedence (here as a higher Solemnity), the vigil of a flagged celebration
     * never takes Vespers II from the Solemnity of the day before.
     */
    public function testTheVigilOfAFlaggedCelebrationNeverTakesVespersIIFromAnotherSolemnity(): void
    {
        $cal     = $this->makeCollection();
        $peter   = $this->makeEvent('StsPeterPaulAp', '2025-06-29', LitGrade::SOLEMNITY);
        $flagged = $this->makeEvent('DedicationUnknown', '2025-06-30', LitGrade::HIGHER_SOLEMNITY, true);
        $cal->addLiturgicalEvent('StsPeterPaulAp', $peter);
        $cal->addLiturgicalEvent('DedicationUnknown', $flagged);
        $peter->has_vesper_ii = true;

        $this->calculateVigilMass($cal, $flagged);

        self::assertTrue($peter->has_vesper_ii);
        self::assertNull($cal->getLiturgicalEvent('DedicationUnknown_vigil'));
    }
}
