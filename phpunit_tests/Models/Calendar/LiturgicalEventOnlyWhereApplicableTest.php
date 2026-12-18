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
}
