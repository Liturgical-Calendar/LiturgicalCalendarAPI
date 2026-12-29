<?php

namespace LiturgicalCalendar\Api\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\LitSeason;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\LatinUtils;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Map\LiturgicalEventsMap;
use LiturgicalCalendar\Api\Map\SolemnitiesLordBVMMap;
use LiturgicalCalendar\Api\Map\SolemnitiesMap;
use LiturgicalCalendar\Api\Map\FeastsLordMap;
use LiturgicalCalendar\Api\Map\FeastsMap;
use LiturgicalCalendar\Api\Map\MemorialsMap;
use LiturgicalCalendar\Api\Map\SundaysAdventMap;
use LiturgicalCalendar\Api\Map\SundaysLentMap;
use LiturgicalCalendar\Api\Map\SundaysEasterMap;
use LiturgicalCalendar\Api\Map\SundaysOrdinaryMap;
use LiturgicalCalendar\Api\Map\WeekdaysOrdinaryMap;
use LiturgicalCalendar\Api\Map\WeekdaysAdventBeforeDec17Map;
use LiturgicalCalendar\Api\Map\WeekdaysAdventAfterDec17Map;
use LiturgicalCalendar\Api\Map\WeekdaysChristmasMap;
use LiturgicalCalendar\Api\Map\WeekdaysEpiphanyMap;
use LiturgicalCalendar\Api\Map\WeekdaysLentMap;
use LiturgicalCalendar\Api\Map\WeekdaysEasterMap;
use LiturgicalCalendar\Api\Map\SuppressedEventsMap;
use LiturgicalCalendar\Api\Map\ReinstatedEventsMap;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsAbstract;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsChristmas;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsCommons;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsFerial;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsFestive;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsFestiveWithVigil;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsMultipleSchemas;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsSeasonal;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsWithEvening;

/**
 * Represents the collections of liturgical events that will be output in a final liturgical calendar.
 *
 * @phpstan-type StdClassLiturgicalEvent \stdClass&object{key:string,grade_lcl:string,event:LiturgicalEvent}
 */
final class LiturgicalEventCollection
{
    /** @var LiturgicalEventsMap<string, LiturgicalEvent> */
    private LiturgicalEventsMap $liturgicalEvents;

    /** @var SolemnitiesLordBVMMap<string, LiturgicalEvent> */
    private SolemnitiesLordBVMMap $solemnitiesLordBVM;

    /** @var SolemnitiesMap<string, LiturgicalEvent> */
    private SolemnitiesMap $solemnities;

    /** @var FeastsLordMap<string, LiturgicalEvent> */
    private FeastsLordMap $feastsLord;

    /** @var FeastsMap<string, LiturgicalEvent> */
    private FeastsMap $feasts;

    /** @var MemorialsMap<string, LiturgicalEvent> */
    private MemorialsMap $memorials;

    /** @var SundaysAdventMap<string, LiturgicalEvent> */
    private SundaysAdventMap $sundaysAdvent;

    /** @var SundaysLentMap<string, LiturgicalEvent> */
    private SundaysLentMap $sundaysLent;

    /** @var SundaysEasterMap<string, LiturgicalEvent> */
    private SundaysEasterMap $sundaysEaster;

    /** @var SundaysOrdinaryMap<string, LiturgicalEvent> */
    private SundaysOrdinaryMap $sundaysOrdinary;

    /** @var WeekdaysAdventBeforeDec17Map<string, LiturgicalEvent> */
    private WeekdaysAdventBeforeDec17Map $weekdaysAdventBeforeDec17;

    /** @var WeekdaysAdventAfterDec17Map<string, LiturgicalEvent> */
    private WeekdaysAdventAfterDec17Map $weekdaysAdventAfterDec17;

    /** @var WeekdaysChristmasMap<string, LiturgicalEvent> */
    private WeekdaysChristmasMap $weekdaysChristmas;

    /** @var WeekdaysLentMap<string, LiturgicalEvent> */
    private WeekdaysLentMap $weekdaysLent;

    /** @var WeekdaysEasterMap<string, LiturgicalEvent> */
    private WeekdaysEasterMap $weekdaysEaster;

    /** @var WeekdaysOrdinaryMap<string, LiturgicalEvent> */
    private WeekdaysOrdinaryMap $weekdaysOrdinary;

    /** @var WeekdaysEpiphanyMap<string, LiturgicalEvent> */
    private WeekdaysEpiphanyMap $weekdaysEpiphany;

    /** @var SuppressedEventsMap<string, LiturgicalEvent> */
    private SuppressedEventsMap $suppressedEvents;

    /** @var ReinstatedEventsMap<string, LiturgicalEvent> */
    private ReinstatedEventsMap $reinstatedEvents;

    /**
     * The keys of the celebrations whose name {@see self::setProperty()} was asked to set, even to the name they already
     * had: those a decree or a calendar layer has named (#1309).
     *
     * @var array<string,true>
     */
    private array $namedKeys = [];

    /**
     * The date of the Baptism of the Lord, kept when the celebration is added. It ends Christmas Time and begins
     * Ordinary Time, so the engine still needs it when a proper Solemnity has replaced the celebration on its day.
     */
    private ?DateTime $baptismLordDate = null;

    /** @var array<string,string> Translation map */
    private readonly array $T;

    /** @var list<CalendarMessage> The messages, each with the day of the celebration it is about. */
    private array $Messages;

    private \IntlDateFormatter $dayOfTheWeek;
    private CalendarParams $CalendarParams;

    public static ReadingsGeneralRoman $lectionary;


    /** @var string[] */
    public const array SUNDAY_CYCLE = [ 'A', 'B', 'C' ];

    /** @var string[] */
    public const array WEEKDAY_CYCLE = [ 'I', 'II' ];

    /**
     * The Commemoration of All the Faithful Departed ranks with the Solemnities in the Table of Liturgical Days, yet on a
     * Saturday its evening is Evening Prayer I of the Sunday that follows (Notitiae 20 [1984] 605): it never takes
     * Evening Prayer I away from the next day.
     */
    private const string ALL_SOULS_YIELDS_ITS_EVENING = 'AllSouls';

    /**
     * The celebrations with a Vigil Mass of their own, said even when its evening is a Sunday
     * (Notitiae 10 [1974] 223, n. 3, which names these four from the Missal of 1970).
     *
     * @var string[]
     */
    private const array PROPER_VIGIL_MASSES = ['Christmas', 'NativityJohnBaptist', 'StsPeterPaulAp', 'Assumption'];

    /**
     * The celebrations that gained a Vigil Mass of their own in the third typical edition of the Roman Missal (2002),
     * from the year it was promulgated: the Epiphany ("Ad Missam in Vigilia"). The Ascension gained one too, but its
     * eve is never a day of precept before it: it is a Wednesday, or a Saturday when the Ascension is kept on Sunday.
     *
     * @var array<string,int>
     */
    private const array PROPER_VIGIL_MASSES_SINCE = ['Epiphany' => 2002];

    /** @var string[] */
    private const array SOLEMNITIES_LORD_BVM = [
        'Easter',
        'Christmas',
        'Ascension',
        'Pentecost',
        'Trinity',
        'CorpusChristi',
        'SacredHeart',
        'ChristKing',
        'MaryMotherOfGod',
        'Annunciation',
        'ImmaculateConception',
        'Assumption',
        'StJoseph',
        'NativityJohnBaptist'
    ];

    /**
     * Constructs a new instance of the LiturgicalEventCollection class.
     *
     * Initializes various maps and settings required for generating
     * the liturgical calendar based on the provided CalendarParams.
     *
     * @param CalendarParams $CalendarParams The parameters used to define the context
     *                                        for the liturgical events, including locale
     *                                        and other configurations.
     */
    public function __construct(CalendarParams $CalendarParams)
    {
        $this->CalendarParams = $CalendarParams;
        $dowFormatter         = \IntlDateFormatter::create(
            $this->CalendarParams->Locale,
            \IntlDateFormatter::FULL,
            \IntlDateFormatter::NONE,
            'UTC',
            \IntlDateFormatter::GREGORIAN,
            'EEEE'
        );
        if (false === $dowFormatter instanceof \IntlDateFormatter) {
            throw new \InvalidArgumentException('Failed to create IntlDateFormatter');
        }
        $this->dayOfTheWeek = $dowFormatter;

        $this->T = [
            /**translators: in reference to the cycle of liturgical years (A, B, C; I, II) */
            'YEAR'       => _('YEAR'),
            'Vigil Mass' => _('Vigil Mass')
        ];

        $this->liturgicalEvents          = new LiturgicalEventsMap();
        $this->solemnitiesLordBVM        = new SolemnitiesLordBVMMap();
        $this->solemnities               = new SolemnitiesMap();
        $this->feastsLord                = new FeastsLordMap();
        $this->feasts                    = new FeastsMap();
        $this->memorials                 = new MemorialsMap();
        $this->sundaysAdvent             = new SundaysAdventMap();
        $this->sundaysLent               = new SundaysLentMap();
        $this->sundaysEaster             = new SundaysEasterMap();
        $this->sundaysOrdinary           = new SundaysOrdinaryMap();
        $this->weekdaysAdventBeforeDec17 = new WeekdaysAdventBeforeDec17Map();
        $this->weekdaysAdventAfterDec17  = new WeekdaysAdventAfterDec17Map();
        $this->weekdaysChristmas         = new WeekdaysChristmasMap();
        $this->weekdaysLent              = new WeekdaysLentMap();
        $this->weekdaysEaster            = new WeekdaysEasterMap();
        $this->weekdaysOrdinary          = new WeekdaysOrdinaryMap();
        $this->weekdaysEpiphany          = new WeekdaysEpiphanyMap();
        $this->suppressedEvents          = new SuppressedEventsMap();
        $this->reinstatedEvents          = new ReinstatedEventsMap();
        $this->Messages                  = [];
        // Kept for the process, but only while the locale is the same: another one has other citations.
        $overridesLocale = $this->CalendarParams->lectionaryOverridesLocale();
        if (!isset(self::$lectionary) || !self::$lectionary->isFor(LitLocale::$PRIMARY_LANGUAGE, $overridesLocale)) {
            self::$lectionary = new ReadingsGeneralRoman(LitLocale::$PRIMARY_LANGUAGE, $overridesLocale);
        }
    }

    /**
     * Returns true if the given DateTime object represents a Sunday.
     *
     * @param DateTime $dt
     * @return bool True if the given date is a Sunday, false otherwise.
     */
    public static function dateIsSunday(DateTime $dt): bool
    {
        return (int) $dt->format('N') === 7;
    }

    /**
     * Returns true if the given DateTime object does not represent a Sunday.
     *
     * @param DateTime $dt The date to check.
     * @return bool True if the given date is not a Sunday, false otherwise.
     */
    public static function dateIsNotSunday(DateTime $dt): bool
    {
        return (int) $dt->format('N') !== 7;
    }

    /**
     * Adds a LiturgicalEvent to the collection and categorizes it based on its grade and key.
     *
     * This method organizes liturgical events into different categories such as solemnities,
     * feasts, memorials, weekdays of Advent, Christmas, Lent, and Epiphany, as well as
     * Sundays of Advent, Lent, and Easter. It updates the liturgical event's display grade and
     * psalter week as necessary.
     *
     * A celebration kept only where it applies ({@see LiturgicalEvent::$only_where_applicable}) is added to the calendar
     * and to no other category, so it never counts in the rank of its day and no precedence check sees it.
     *
     * @param string $key The key associated with the liturgical event.
     * @param LiturgicalEvent $litEvent The LiturgicalEvent object to be added.
     * @return void
     */
    public function addLiturgicalEvent(string $key, LiturgicalEvent $litEvent): void
    {
        $litEvent->event_key = $key;
        if ($key === 'BaptismLord') {
            $this->baptismLordDate = clone $litEvent->date;
        }
        if ($litEvent->grade === LitGrade::HIGHER_SOLEMNITY) {
            $litEvent->grade_display = '';
        }

        if ($litEvent->takesNoPartInPrecedence()) {
            $this->liturgicalEvents->addEvent($litEvent);
            return;
        }

        if (in_array($key, self::SOLEMNITIES_LORD_BVM, true)) {
            $this->solemnitiesLordBVM->addEvent($litEvent);
        }

        $this->addToRankedBag($litEvent);
        $this->addToSundayBag($key, $litEvent);
        $this->addToWeekdayBag($key, $litEvent);
        $this->liturgicalEvents->addEvent($litEvent);
    }

    /**
     * Files a liturgical event in the ranked bag of its grade: `solemnities` (SOLEMNITY and HIGHER_SOLEMNITY),
     * `feastsLord`, `feasts` or `memorials`. Grades below MEMORIAL carry no rank and are filed in none, and neither is a
     * celebration kept only where it applies, whatever its grade.
     *
     * @param LiturgicalEvent $litEvent The liturgical event to file.
     */
    private function addToRankedBag(LiturgicalEvent $litEvent): void
    {
        if ($litEvent->takesNoPartInPrecedence()) {
            return;
        }

        if ($litEvent->grade->value >= LitGrade::SOLEMNITY->value) {
            $this->solemnities->addEvent($litEvent);
        } elseif ($litEvent->grade === LitGrade::FEAST_LORD) {
            $this->feastsLord->addEvent($litEvent);
        } elseif ($litEvent->grade === LitGrade::FEAST) {
            $this->feasts->addEvent($litEvent);
        } elseif ($litEvent->grade === LitGrade::MEMORIAL) {
            $this->memorials->addEvent($litEvent);
        }
    }

    /**
     * Removes a liturgical event from every ranked bag (`solemnities`, `feastsLord`, `feasts`, `memorials`).
     *
     * @param string $key The key of the liturgical event.
     */
    private function removeFromRankedBags(string $key): void
    {
        $this->solemnities->removeEvent($key);
        $this->feastsLord->removeEvent($key);
        $this->feasts->removeEvent($key);
        $this->memorials->removeEvent($key);
    }

    /**
     * Files a Sunday of Advent, Lent, Easter or Ordinary Time in its Sunday bag, by key, and sets its psalter week.
     *
     * @param string $key The key of the liturgical event.
     * @param LiturgicalEvent $litEvent The liturgical event to file.
     */
    private function addToSundayBag(string $key, LiturgicalEvent $litEvent): void
    {
        // Sundays of Advent, Lent, Easter
        if (preg_match('/(Advent|Lent|Easter)([1-7])/', $key, $matches) === 1) {
            $litEvent->psalter_week = self::psalterWeek(intval($matches[2]));
            if ($matches[1] === 'Advent') {
                $this->sundaysAdvent->addEvent($litEvent);
            }
            if ($matches[1] === 'Lent') {
                $this->sundaysLent->addEvent($litEvent);
            }
            if ($matches[1] === 'Easter') {
                $this->sundaysEaster->addEvent($litEvent);
            }
        }

        // Pentecost is the Eighth Sunday of Easter, and the Ascension, where it is kept on Sunday, takes the place of the
        // Seventh: both are Sundays of Easter for the transfer of a Solemnity that falls on them (GNLY 5, #1196). An
        // Ascension that replaces one already in the calendar first leaves its place, which may have been the Sunday.
        if ($key === 'Ascension') {
            $this->sundaysEaster->removeEvent($key);
        }
        if ($key === 'Pentecost' || ( $key === 'Ascension' && self::dateIsSunday($litEvent->date) )) {
            $this->sundaysEaster->addEvent($litEvent);
        }

        // Sundays of Ordinary Time (also calculate Psalter Week)
        if (preg_match('/OrdSunday([1-9][0-9]*)/', $key, $matches) === 1) {
            $litEvent->psalter_week = self::psalterWeek(intval($matches[1]));
            $this->sundaysOrdinary->addEvent($litEvent);
        }
    }

    /**
     * Files a weekday of Advent, Christmas, Epiphany, Lent, Easter or Ordinary Time in its weekday bag, by key.
     *
     * @param string $key The key of the liturgical event.
     * @param LiturgicalEvent $litEvent The liturgical event to file.
     */
    private function addToWeekdayBag(string $key, LiturgicalEvent $litEvent): void
    {
        if (str_starts_with($key, 'AdventWeekday')) {
            if ($litEvent->date->format('j') < 17) {
                // before 17 Dec
                $this->weekdaysAdventBeforeDec17->addEvent($litEvent);
            } else {
                // from 17 to 24 Dec.
                $this->weekdaysAdventAfterDec17->addEvent($litEvent);
            }
        } elseif (str_starts_with($key, 'ChristmasWeekday')) {
            $this->weekdaysChristmas->addEvent($litEvent);
        } elseif (str_starts_with($key, 'DayAfterEpiphany')) {
            $this->weekdaysEpiphany->addEvent($litEvent);
        } elseif (str_starts_with($key, 'LentWeekday') || preg_match('/^(Thursday|Friday|Saturday)AfterAshWednesday$/', $key) === 1) {
            $this->weekdaysLent->addEvent($litEvent);
        } elseif (str_starts_with($key, 'EasterWeekday')) {
            $this->weekdaysEaster->addEvent($litEvent);
        } elseif (str_starts_with($key, 'OrdWeekday')) {
            $this->weekdaysOrdinary->addEvent($litEvent);
        }
    }

    /**
     * Adds an array of keys to the SolemnitiesLordBVM array.
     * This is used to store the solemnities of the Lord and the BVM.
     * @param string[] $keys The keys to add to the array.
     * @return void
     */
    public function addSolemnitiesLordBVM(array $keys): void
    {
        foreach ($keys as $key) {
            $litEvent = $this->liturgicalEvents->getEvent($key);
            if (null === $litEvent) {
                throw new \InvalidArgumentException('Invalid key: ' . $key . ' for Solemnities of the Lord and of the Blessed Virgin Mary, valid keys are: ' . implode(', ', $this->liturgicalEvents->getKeys()));
            }
            $this->solemnitiesLordBVM->addEvent($litEvent);
        }
    }

    /**
     * Adds an array of keys to the FeastsLordBVM array.
     * This is used to store the feasts of the Lord and the BVM.
     * @param string[] $keys The keys to add to the array.
     * @return void
     */
    public function addFeastsLord(array $keys): void
    {
        foreach ($keys as $key) {
            $litEvent = $this->liturgicalEvents->getEvent($key);
            if (null === $litEvent) {
                throw new \InvalidArgumentException('Invalid key: ' . $key . ' for Feasts of the Lord, valid keys are: ' . implode(', ', $this->liturgicalEvents->getKeys()));
            }
            if ($litEvent->grade === LitGrade::FEAST_LORD) {
                $this->feastsLord->addEvent($litEvent);
            } else {
                throw new \InvalidArgumentException('Trying to add a non feast: ' . $key . ' to Feasts of the Lord, liturgical event has grade: ' . $litEvent->grade->i18n($this->CalendarParams->Locale, false, false));
            }
        }
    }

    /**
     * The messages about decisions taken while calculating the calendar (the Vigil Masses that coincide with another
     * celebration), in the order they were taken, for the response's `messages`. Each carries the day of the
     * celebration whose vigil it is about, so that a liturgical year calculated from two civil years keeps only the
     * messages about its own days.
     *
     * @return list<CalendarMessage>
     */
    public function getMessages(): array
    {
        return $this->Messages;
    }

    /**
     * Adds a message about the vigil of a celebration.
     *
     * @param LiturgicalEvent $litEvent The celebration whose vigil the message is about.
     * @param MessageKind $kind What the message is about.
     * @param string $message The message.
     * @param list<string> $eventKeys The vigil's key, or the celebration's when it is left without a vigil, then the key
     *                                 of the celebration the vigil coincides with (#1303).
     * @return void
     */
    private function addVigilMessage(LiturgicalEvent $litEvent, MessageKind $kind, string $message, array $eventKeys): void
    {
        $this->Messages[] = new CalendarMessage($kind, $message, $litEvent->date, $eventKeys);
    }

    /**
     * Gets a LiturgicalEvent object by key.
     *
     * @param string $key The key of the liturgical event to retrieve.
     * @return LiturgicalEvent|null The LiturgicalEvent object if found, otherwise null.
     */
    public function getLiturgicalEvent(string $key): ?LiturgicalEvent
    {
        return $this->liturgicalEvents->getEvent($key);
    }

    /**
     * Retrieves all events that occur on the specified date.
     *
     * This method filters the event map and returns an array of events
     * whose date matches the given DateTime object.
     *
     * @param DateTime $date The date for which to retrieve events.
     * @return array<string,LiturgicalEvent> An array of events occurring on the specified date.
     */
    public function getCalEventsFromDate(DateTime $date): array
    {
        // important: DateTime objects cannot use strict comparison!
        return $this->liturgicalEvents->getEventsByDate($date);
    }

    /**
     * Checks if a given key is in the solemnities map for a solemnity of the Lord or the Blessed Virgin Mary.
     *
     * @param string $key The key to check.
     * @return bool True if the key is a solemnity of the Lord or the BVM, otherwise false.
     */
    public function isSolemnityLordBVM(string $key): bool
    {
        return $this->solemnitiesLordBVM->hasEvent($key);
    }

    /**
     * Checks if a given date falls on a Sunday during the seasons of Advent, Lent, or Easter: Pentecost and the Ascension
     * kept on Sunday included, Palm Sunday and Easter Sunday not.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is a Sunday in Advent, Lent, or Easter, otherwise false.
     */
    public function isSundayAdventLentEaster(DateTime $date): bool
    {
        // The bags hold the celebrations themselves, so a celebration moved off its Sunday would still be found on its
        // new day: only a Sunday is one
        return self::dateIsSunday($date)
            && ( $this->sundaysAdvent->hasDate($date) || $this->sundaysLent->hasDate($date) || $this->sundaysEaster->hasDate($date) );
    }

    /**
     * Checks if a given date is in the solemnities map.
     *
     * These include Solemnities of the Lord and of the Blessed Virgin Mary.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is a solemnity, otherwise false.
     * @deprecated Use hasRankAtLeast()
     */
    public function inSolemnities(DateTime $date): bool
    {
        return $this->solemnities->hasDate($date);
    }

    /**
     * Checks if a given date is not in the solemnities map.
     *
     * These include Solemnities of the Lord and of the Blessed Virgin Mary.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is not a solemnity, otherwise false.
     * @deprecated Use hasRankAtLeast()
     */
    public function notInSolemnities(DateTime $date): bool
    {
        return !$this->solemnities->hasDate($date);
    }

    /**
     * Checks if a given date is in the feasts of the Lord map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is a feast of the Lord, otherwise false.
     */
    public function inFeastsLord(DateTime $date): bool
    {
        return $this->feastsLord->hasDate($date);
    }

    /**
     * Checks if a given date is not in the feasts of the Lord map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is not a feast of the Lord, otherwise false.
     */
    public function notInFeastsLord(DateTime $date): bool
    {
        return !$this->feastsLord->hasDate($date);
    }

    /**
     * Checks if a given date is in the feasts map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is a feast, otherwise false.
     */
    public function inFeasts(DateTime $date): bool
    {
        return $this->feasts->hasDate($date);
    }

    /**
     * Checks if a given date is not in the feasts map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is not a feast, otherwise false.
     */
    public function notInFeasts(DateTime $date): bool
    {
        return !$this->feasts->hasDate($date);
    }

    /**
     * Checks if a given date is in either the solemnities map or in the feasts map.
     *
     * Solemnities include Solemnities of the Lord and of the Blessed Virgin Mary.
     * Feasts inlude Feasts of the Lord.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the a solemnity or a feast falls on the given date, otherwise false.
     * @deprecated Use hasRankAtLeast()
     */
    public function inSolemnitiesOrFeasts(DateTime $date): bool
    {
        return $this->hasRankAtLeast($date, LitGrade::FEAST);
    }

    /**
     * Checks if a given date is neither in the solemnities map nor in the feasts map.
     *
     * Solemnities include Solemnities of the Lord and of the Blessed Virgin Mary.
     * Feasts inlude Feasts of the Lord.
     *
     * @param DateTime $date The date to check.
     * @return bool True if no solemnity or feast falls on the given date, otherwise false.
     * @deprecated Use hasRankAtLeast()
     */
    public function notInSolemnitiesOrFeasts(DateTime $date): bool
    {
        return !$this->hasRankAtLeast($date, LitGrade::FEAST);
    }

    /**
     * Checks if a given date is in the memorials map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a memorial falls on the given date, otherwise false.
     */
    public function inMemorials(DateTime $date): bool
    {
        return $this->memorials->hasDate($date);
    }

    /**
     * Checks if a given date is not in the memorials map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if no memorial falls on the given date, otherwise false.
     */
    public function notInMemorials(DateTime $date): bool
    {
        return !$this->memorials->hasDate($date);
    }

    /**
     * Checks if a given date is in the Feasts of the Lord map, in the feasts map or in the memorials map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a feast or a memorial falls on the given date, otherwise false.
     */
    public function inFeastsOrMemorials(DateTime $date): bool
    {
        return $this->inFeastsLord($date) || $this->inFeasts($date) || $this->inMemorials($date);
    }

    /**
     * Checks if a given date is neither in the feasts map nor in the memorials map.
     *
     * @param DateTime $date The date to check.
     * @return bool True if no feast or memorial falls on the given date, otherwise false.
     */
    public function notInFeastsOrMemorials(DateTime $date): bool
    {
        return !$this->inFeastsOrMemorials($date);
    }

    /**
     * Checks if a given date is either in the solemnities map, or in the feasts map, or in the memorials map.
     *
     * Solemnities include Solemnities of the Lord and of the Blessed Virgin Mary.
     * Feasts inlude Feasts of the Lord.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a solemnity, feast, or memorial falls on the given date, otherwise false.
     * @deprecated Use hasRankAtLeast()
     */
    public function inSolemnitiesFeastsOrMemorials(DateTime $date): bool
    {
        return $this->hasRankAtLeast($date, LitGrade::MEMORIAL);
    }

    /**
     * Checks if a given date is neither in the solemnities map, nor in the feasts map, nor in the memorials map, i.e., it is not a solemnity, feast, or memorial.
     *
     * @param DateTime $date The date to check.
     * @return bool True if no solemnity, feast, or memorial falls on the given date, otherwise false.
     * @deprecated Use hasRankAtLeast()
     */
    public function notInSolemnitiesFeastsOrMemorials(DateTime $date): bool
    {
        return !$this->hasRankAtLeast($date, LitGrade::MEMORIAL);
    }

    /**
     * Returns the highest liturgical rank among the events held on a given date.
     *
     * The rank comes from bag membership, so it matches the composite `in…()` checks exactly. Sundays of Ordinary Time
     * and Christmas Time rank as `FEAST_LORD`; Sundays of Advent, Lent and Easter rank as `HIGHER_SOLEMNITY`.
     * Optional memorials, commemorations and weekdays are not held in any ranked bag and give no rank.
     *
     * @param DateTime $date The date to check.
     * @return LitGrade|null `HIGHER_SOLEMNITY`, `SOLEMNITY`, `FEAST_LORD`, `FEAST` or `MEMORIAL`; null if no ranked event falls on the date.
     */
    public function highestRankOn(DateTime $date): ?LitGrade
    {
        $solemnities = $this->solemnities->getEventsByDate($date);
        if (count($solemnities) > 0) {
            foreach ($solemnities as $solemnity) {
                if ($solemnity->grade === LitGrade::HIGHER_SOLEMNITY) {
                    return LitGrade::HIGHER_SOLEMNITY;
                }
            }
            return LitGrade::SOLEMNITY;
        }

        if ($this->feastsLord->hasDate($date)) {
            return LitGrade::FEAST_LORD;
        }

        if ($this->feasts->hasDate($date)) {
            return LitGrade::FEAST;
        }

        if ($this->memorials->hasDate($date)) {
            return LitGrade::MEMORIAL;
        }

        return null;
    }

    /**
     * Checks whether the highest rank on a given date is at least the given grade.
     *
     * Only `MEMORIAL` and above are ever reached: optional memorials, commemorations and weekdays carry no rank, so a
     * day holding only those has none, and asking for a grade below `MEMORIAL` is the same as asking for `MEMORIAL`.
     *
     * @param DateTime $date The date to check.
     * @param LitGrade $grade The minimum rank.
     * @return bool True if a ranked event falls on the date and its rank is not lower than `$grade`.
     */
    public function hasRankAtLeast(DateTime $date, LitGrade $grade): bool
    {
        $rank = $this->highestRankOn($date);
        return null !== $rank && $rank->value >= $grade->value;
    }

    /**
     * Checks if a given date is in the map of weekdays in the season of Advent before December 17th.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a weekday in Advent before December 17th falls on the given date, otherwise false.
     */
    public function inWeekdaysAdventBeforeDec17(DateTime $date): bool
    {
        return $this->weekdaysAdventBeforeDec17->hasDate($date);
    }

    /**
     * Checks if a given date is in the map of weekdays in the season of Advent on or after December 17th.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a weekday in Advent on or after December 17th falls on the given date, otherwise false.
     */
    public function inWeekdaysAdventAfterDec17(DateTime $date): bool
    {
        return $this->weekdaysAdventAfterDec17->hasDate($date);
    }

    /**
     * Checks if a given date is in the map of weekdays in the season of Advent (whether before or after December 17th).
     *
     * @param DateTime $date The date to check.
     * @return bool True if a weekday in Advent (on or after December 17th) falls on the given date, otherwise false.
     */
    public function inWeekdaysAdvent(DateTime $date): bool
    {
        return $this->weekdaysAdventBeforeDec17->hasDate($date) || $this->weekdaysAdventAfterDec17->hasDate($date);
    }

    /**
     * Checks if a given date is in the map of weekdays in the seasons of Advent (on or after December 17th), Christmas, or Lent.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a weekday in Advent (on or after December 17th), or a weekday of Christmas, or a weekday of Lent falls on the given date, otherwise false.
     */
    public function inWeekdaysAdventChristmasLent(DateTime $date): bool
    {
        return $this->weekdaysAdventAfterDec17->hasDate($date) || $this->weekdaysChristmas->hasDate($date) || $this->weekdaysLent->hasDate($date);
    }

    public function inWeekdaysChristmas(DateTime $date): bool
    {
        return $this->weekdaysChristmas->hasDate($date) || $this->weekdaysEpiphany->hasDate($date);
    }

    /**
     * Checks if a given date is in the map of weekdays in the season of Epiphany.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a weekday in Epiphany falls on the given date, otherwise false.
     */
    public function inWeekdaysEpiphany(DateTime $date): bool
    {
        return $this->weekdaysEpiphany->hasDate($date);
    }

    public function inWeekdaysLent(DateTime $date): bool
    {
        return $this->weekdaysLent->hasDate($date);
    }

    /**
     * Checks if a given date is in the map of weekdays in the season of Easter.
     *
     * @param DateTime $date The date to check.
     * @return bool True if a weekday in Easter falls on the given date, otherwise false.
     */
    public function inWeekdaysEaster(DateTime $date): bool
    {
        return $this->weekdaysEaster->hasDate($date);
    }

    /**
     * Checks if a given date exists in the map of all liturgical events in the current calculated Liturgical calendar.
     * This is useful for checking coincidences between mobile liturgical events.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is found in the calendar, otherwise false.
     */
    public function inCalendar(DateTime $date): bool
    {
        // important: DateTime objects cannot use strict comparison!
        return $this->liturgicalEvents->hasDate($date);
    }

    /**
     * Given a date, find the corresponding solemnity in the current calculated Liturgical calendar.
     * Solemnities include Solemnities of the Lord and of the Blessed Virgin Mary.
     * If no solemnity is found, returns null.
     *
     * @param DateTime $date The date to find the solemnity for.
     * @return LiturgicalEvent|null The solemnity at the given date, or null if none exists.
     */
    public function solemnityFromDate(DateTime $date): ?LiturgicalEvent
    {
        return $this->solemnities->getEventByDate($date);
    }

    /**
     * Given a date, find the corresponding Feast of the Lord in the current calculated Liturgical calendar.
     * If no Feast of the Lord is found, returns null.
     *
     * @param DateTime $date The date to find the feast of the Lord for.
     * @return LiturgicalEvent|null The feast of the Lord at the given date, or null if none exists.
     */
    public function feastLordFromDate(DateTime $date): ?LiturgicalEvent
    {
        return $this->feastsLord->getEventByDate($date);
    }

    /**
     * Given a date, find the corresponding Feast in the current calculated Liturgical calendar.
     * If no Feast is found, returns null.
     *
     * @param DateTime $date The date to find the feast for.
     * @return LiturgicalEvent|null The feast at the given date, or null if none exists.
     */
    public function feastFromDate(DateTime $date): ?LiturgicalEvent
    {
        return $this->feasts->getEventByDate($date);
    }

    /**
     * Given a date, find the corresponding key for the solemnity in the current calculated Liturgical calendar.
     * If no solemnity is found, returns null.
     *
     * @param DateTime $date The date for which to find the key for the solemnity.
     * @return string|null The key for the solemnity at the given date, or null if none exists.
     */
    public function solemnityKeyFromDate(DateTime $date): ?string
    {
        return $this->solemnities->getEventKeyByDate($date);
    }

    /**
     * Given a date, find the corresponding key for the weekday in the Epiphany season in the current calculated Liturgical calendar.
     * If no weekday in the Epiphany season is found, returns null.
     *
     * @param DateTime $date The date for which to find the key for the weekday in the Epiphany season.
     * @return string|null The key for the weekday in the Epiphany season key at the given date, or null if none exists.
     */
    public function weekdayEpiphanyKeyFromDate(DateTime $date): ?string
    {
        return $this->weekdaysEpiphany->getEventKeyByDate($date);
    }

    /**
     * Given a date, find the corresponding key for the weekday in the Advent season before December 17th in the current calculated Liturgical calendar.
     * If no weekday in the Advent season before December 17th is found, returns null.
     *
     * @param DateTime $date The date for which to find the key for the weekday in the Advent season before December 17th.
     * @return string|null The key for the weekday in the Advent season before December 17th at the given date, or null if none exists.
     */
    public function weekdayAdventBeforeDec17KeyFromDate(DateTime $date): ?string
    {
        return $this->weekdaysAdventBeforeDec17->getEventKeyByDate($date);
    }

    /**
     * Given a date, find the corresponding key for the weekday in the Advent (on or after December 17th), Christmas, or Lent season in the current calculated Liturgical calendar.
     * If no weekday in the Advent, Christmas, or Lent season is found, returns null.
     *
     * @param DateTime $date The date for which to find the key for the weekday in the Advent (on or after December 17th), Christmas, or Lent season.
     * @return string|null The key for the weekday in the Advent (on or after December 17th), Christmas, or Lent season at the given date, or null if none exists.
     */
    public function weekdayAdventChristmasLentKeyFromDate(DateTime $date): ?string
    {
        return $this->weekdaysAdventAfterDec17->getEventKeyByDate($date) ?? $this->weekdaysChristmas->getEventKeyByDate($date) ?? $this->weekdaysLent->getEventKeyByDate($date);
    }

    /**
     * Given a date, find the corresponding Feast or Memorial in the current calculated Liturgical calendar.
     * If no Feast or Memorial is found, returns null.
     *
     * @param DateTime $date The date to find the Feast or Memorial for.
     * @return LiturgicalEvent|null The Feast or Memorial at the given date, or null if none exists.
     */
    public function feastOrMemorialFromDate(DateTime $date): ?LiturgicalEvent
    {
        return $this->feastsLord->getEventByDate($date) ?? $this->feasts->getEventByDate($date) ?? $this->memorials->getEventByDate($date);
    }

    /**
     * Given a date, find the corresponding key for the Feast or Memorial in the current calculated Liturgical calendar.
     * If no Feast or Memorial is found, returns null.
     *
     * @param DateTime $date The date for which to find the key for the Feast or Memorial.
     * @return string|null The key for the Feast or Memorial at the given date, or null if none exists.
     */
    public function feastOrMemorialKeyFromDate(DateTime $date): ?string
    {
        return $this->feastsLord->getEventKeyByDate($date) ?? $this->feasts->getEventKeyByDate($date) ?? $this->memorials->getEventKeyByDate($date);
    }

    /**
     * Given a key and a new date, moves the corresponding liturgical event to the new date
     *
     * @param string $key The key of the liturgical event to move
     * @param DateTime $newDate The new date for the liturgical event
     * @return void
     */
    public function moveLiturgicalEventDate(string $key, DateTime $newDate): void
    {
        $this->liturgicalEvents->moveEventDateByKey($key, $newDate);

        // The Ascension is a Sunday of Easter only while it is on a Sunday (#1196)
        if ($key === 'Ascension') {
            $this->sundaysEaster->removeEvent($key);
            $litEvent = $this->liturgicalEvents->getEvent($key);
            if (null !== $litEvent && self::dateIsSunday($litEvent->date)) {
                $this->sundaysEaster->addEvent($litEvent);
            }
        }
    }

    /**
     * Refiles a liturgical event in the ranked bag of its new grade after its grade has changed.
     *
     * This is the COLLECTION-level consequence of a grade write, and the only one left here: the
     * event's own grade-derived fields (`grade_lcl`, `grade_abbr`, `grade_display`) are re-derived
     * by the model itself, from the locale the model was constructed with (#872).
     *
     * The event is removed from every ranked bag, then filed by its new grade exactly as
     * {@see LiturgicalEventCollection::addLiturgicalEvent()} would file it: SOLEMNITY and
     * HIGHER_SOLEMNITY in `solemnities`, FEAST_LORD in `feastsLord`, FEAST in `feasts`, MEMORIAL in
     * `memorials`, anything lower in none. Membership of `solemnitiesLordBVM`, and of the Sunday and
     * weekday bags, is decided by key, not grade, and is left as it is.
     *
     * @param string $key The key associated with the liturgical event.
     * @return void
     */
    private function recategorizeByGrade(string $key): void
    {
        $litEvent = $this->liturgicalEvents->getEvent($key);
        if (null === $litEvent) {
            throw new \InvalidArgumentException('Invalid key: ' . $key . ' for LiturgicalEvents, valid keys are: ' . implode(', ', $this->liturgicalEvents->getKeys()));
        }

        $this->removeFromRankedBags($key);
        $this->addToRankedBag($litEvent);
    }

    /**
     * Sets a property of a liturgical event in the collection if it exists and matches the expected type.
     *
     * Uses reflection to ensure the property exists on the LiturgicalEvent object and checks the type
     * of the value against the expected type of the property. After a successful write, every field
     * the model DERIVES from that property is re-derived — see {@see \LiturgicalCalendar\Api\Models\DerivedField} for the mapping —
     * so a serialized event can never describe itself with a label belonging to a value it no longer
     * carries. Writing `grade` additionally refiles the event in the ranked bag of its new grade
     * (solemnities, feasts of the Lord, feasts or memorials, or none). `only_where_applicable` is refused: it decides,
     * when the event is added, whether the event ranks its day at all.
     *
     * @param string $key The key of the liturgical event to modify.
     * @param string $property The property name to be set.
     * @param string|int|bool|array<int, mixed>|LitGrade|LitCommons $newValue The new value for the property.
     * @return bool True if the property was actually changed, false if the key is unknown or the
     *              event already carries an equivalent value.
     */
    public function setProperty(string $key, string $property, string|int|bool|array|LitGrade|LitCommons $newValue): bool
    {
        $reflect = new \ReflectionClass(new LiturgicalEvent('test', new DateTime('NOW')));
        if ($this->liturgicalEvents->hasKey($key)) {
            $litEvent = $this->liturgicalEvents->getEvent($key);
            if (null === $litEvent) {
                // Defensive only: hasKey() has just reported the key is present.
                throw new \InvalidArgumentException(__METHOD__ . ": liturgical event `{$key}` disappeared from the collection between the key check and the lookup.");
            }
            if ($reflect->hasProperty($property)) {
                if ($property === 'name') {
                    $this->namedKeys[$key] = true;
                }
                $oldValue        = $litEvent->{$property};
                $reflectProperty = $reflect->getProperty($property);

                self::assertWritableProperty($reflectProperty, $property);

                if (
                    self::propertyAcceptsValue($reflectProperty, $newValue)
                    && false === self::isEquivalentValue($oldValue, $newValue)
                ) {
                    $litEvent->{$property} = $newValue;
                } else {
                    return false;
                }

                // Bring the written property's dependent fields with it. Unconditional: a property
                // with no dependents re-derives nothing, so this cannot be forgotten for the next
                // derived field the way an `if ($property === ...)` branch could.
                $litEvent->rederiveDependentsOf($property);

                // A grade change also moves the event between the collection's grade buckets, which
                // is the collection's business rather than the event's.
                if ($property === 'grade') {
                    $this->recategorizeByGrade($key);
                }
                return true;
            } else {
                throw new \InvalidArgumentException(__METHOD__ . ": property `{$property}` does not exist on the LiturgicalEvent object.");
            }
        }
        return false;
    }

    /**
     * Refuses a write to a property that {@see self::setProperty()} may not change: one that is not public, or one
     * that decided, when the event was added, whether it ranks its day at all.
     *
     * @param \ReflectionProperty $reflectProperty The property of LiturgicalEvent about to be written.
     * @param string $property The property name.
     * @return void
     * @throws \InvalidArgumentException When the property may not be written.
     */
    private static function assertWritableProperty(\ReflectionProperty $reflectProperty, string $property): void
    {
        if (false === $reflectProperty->isPublic()) {
            throw new \InvalidArgumentException(__CLASS__ . "::setProperty: property `{$property}` is not public.");
        }

        // Whether a celebration ranks its day at all is decided when it is added (addToRankedBag()): a later
        // write would leave the ranked bags describing the other value
        if ($property === 'only_where_applicable' || $property === 'beside_group_member') {
            throw new \InvalidArgumentException(__CLASS__ . "::setProperty: property `{$property}` cannot change once the liturgical event is in the collection.");
        }
    }

    /**
     * Whether the declared type of a property admits the type of a new value: the property's own named type,
     * or one of the named members of its union type.
     *
     * @param \ReflectionProperty $reflectProperty The property of LiturgicalEvent about to be written.
     * @param mixed $newValue The value to be written.
     * @return bool
     */
    private static function propertyAcceptsValue(\ReflectionProperty $reflectProperty, mixed $newValue): bool
    {
        $reflectPropertyType = $reflectProperty->getType();
        if ($reflectPropertyType instanceof \ReflectionNamedType) {
            return $reflectPropertyType->getName() === get_debug_type($newValue);
        }
        if ($reflectPropertyType instanceof \ReflectionUnionType) {
            $memberTypeNames = array_map(
                static fn (\ReflectionNamedType $memberType): string => $memberType->getName(),
                array_filter(
                    $reflectPropertyType->getTypes(),
                    static fn (\ReflectionType $memberType): bool => $memberType instanceof \ReflectionNamedType
                )
            );
            return in_array(get_debug_type($newValue), $memberTypeNames, true);
        }
        return false;
    }

    /**
     * Whether a write would be a no-op, i.e. whether the event already carries this value.
     *
     * `===` is the wrong question for an OBJECT: it asks whether this is the same instance, not
     * whether it means the same thing. `grade` (a `LitGrade` enum case, so a singleton) and `name`
     * (a string) happen to answer correctly, but a freshly built `LitCommons` carrying exactly the
     * same Commons is never `===` the stored one, so `setProperty()` used to report a change that
     * had not happened — leaving each caller to compare serialized values itself before delegating
     * (#872). Object and array values are therefore compared by VALUE (`==`, which recurses into
     * properties and elements); scalars keep the strict comparison, so no `0 == ''` surprises.
     */
    private static function isEquivalentValue(mixed $oldValue, mixed $newValue): bool
    {
        if (is_object($oldValue) || is_array($oldValue)) {
            return $oldValue == $newValue;
        }

        return $oldValue === $newValue;
    }

    /**
     * Removes a liturgical event from the collection and from every bag that files it.
     *
     * The event leaves the ranked bags, `solemnitiesLordBVM`, and the Sunday and weekday bags, so
     * no rank or seasonal privilege is read for its day any more. The liturgical event is then
     * unset from the collection, after being added to the suppressedEvents map.
     *
     * @param string $key The key of the liturgical event to remove.
     */
    public function removeLiturgicalEvent(string $key): void
    {
        $this->removeFromRankedBags($key);
        $this->solemnitiesLordBVM->removeEvent($key);
        $this->sundaysAdvent->removeEvent($key);
        $this->sundaysLent->removeEvent($key);
        $this->sundaysEaster->removeEvent($key);
        $this->sundaysOrdinary->removeEvent($key);
        $this->weekdaysAdventBeforeDec17->removeEvent($key);
        $this->weekdaysAdventAfterDec17->removeEvent($key);
        $this->weekdaysChristmas->removeEvent($key);
        $this->weekdaysLent->removeEvent($key);
        $this->weekdaysEaster->removeEvent($key);
        $this->weekdaysOrdinary->removeEvent($key);
        $this->weekdaysEpiphany->removeEvent($key);

        if ($this->liturgicalEvents->hasKey($key)) {
            /** @var LiturgicalEvent $event */
            $event = $this->liturgicalEvents->getEvent($key);
            $this->suppressedEvents->addEvent($event);
            $this->liturgicalEvents->removeEvent($key);
        }
    }

    /**
     * Removes a liturgical event from the solemnities, feasts and memorials, without removing it from the calendar.
     *
     * To be used before an event is replaced by another with the same key: {@see LiturgicalEventCollection::addLiturgicalEvent()}
     * files the new one by its own grade, and would otherwise leave the old one on record on its old day.
     *
     * @param string $key The key of the liturgical event.
     */
    public function forgetRankOfLiturgicalEvent(string $key): void
    {
        $this->removeFromRankedBags($key);
    }

    /**
     * Adds a LiturgicalEvent to the collection of suppressed events.
     *
     * This method does not perform any checks and simply adds the liturgical event to the
     * suppressedEvents collection with the given key.
     *
     * @param LiturgicalEvent $litEvent The liturgical event to be added.
     * @return void
     */
    public function addSuppressedEvent(LiturgicalEvent $litEvent): void
    {
        $this->suppressedEvents->addEvent($litEvent);
    }

    /**
     * Forgets that an event was suppressed, without recording it as reinstated: for a suppression that is undone, as
     * though it had not happened.
     *
     * @param string $key The key of the suppressed event.
     */
    public function forgetSuppressedEvent(string $key): void
    {
        $this->suppressedEvents->removeEvent($key);
    }

    /**
     * Checks if a given key is associated with a suppressed event.
     *
     * @param string $key The key to check.
     * @return bool True if the key is associated with a suppressed event, otherwise false.
     */
    public function isSuppressed(string $key): bool
    {
        return $this->suppressedEvents->hasKey($key);
    }

    /**
     * Retrieves a suppressed event by its key.
     *
     * @param string $key The key of the suppressed event.
     * @return LiturgicalEvent The suppressed event.
     */
    public function getSuppressedEventByKey(string $key): ?LiturgicalEvent
    {
        return $this->suppressedEvents->getEvent($key);
    }

    /**
     * Reinstates a suppressed event by moving it from the suppressedEvents collection to the reinstatedEvents collection.
     *
     * The event is removed from the suppressedEvents collection and added to the reinstatedEvents collection.
     *
     * @param string $key The key of the suppressed event.
     * @param ?DateTime $date The day it is reinstated on, when it is not the day it was suppressed on (a transfer).
     */
    public function reinstateEvent(string $key, ?DateTime $date = null): void
    {
        if ($this->suppressedEvents->hasKey($key)) {
            /** @var LiturgicalEvent $event */
            $event = $this->suppressedEvents->getEvent($key);
            if (null !== $date) {
                $event       = clone $event;
                $event->date = clone $date;
            }
            $this->reinstatedEvents->addEvent($event);
            $this->suppressedEvents->removeEvent($key);
        } else {
            throw new \InvalidArgumentException(__METHOD__ . ": key `{$key}` does not exist in the suppressedEvents collection.");
        }
    }

    /**
     * Retrieves the keys of all suppressed events.
     * @return string[] An array of event keys, each representing a suppressed event.
     */
    public function getSuppressedKeys(): array
    {
        return $this->suppressedEvents->getKeys();
    }

    /**
     * Retrieves an array of suppressed events.
     *
     * The array contains LiturgicalEvent objects that were previously in the collection
     * but have been removed. The keys of the array are the event keys of the
     * suppressed events.
     *
     * @return SuppressedEventsMap<string, LiturgicalEvent> The map of suppressed events, where each event key maps to a LiturgicalEvent object.
     */
    public function getSuppressedEvents(): SuppressedEventsMap
    {
        return $this->suppressedEvents;
    }

    /**
     * Retrieves the keys of all reinstated events.
     *
     * @return string[] An array of event keys, each representing a reinstated event.
     */
    public function getReinstatedKeys(): array
    {
        return $this->reinstatedEvents->getKeys();
    }

    /**
     * Retrieves an array of reinstated events.
     *
     * The array contains LiturgicalEvent objects that were previously suppressed
     * and have been moved back into the collection as reinstated events.
     *
     * @return ReinstatedEventsMap<string, LiturgicalEvent> A map of reinstated events, where each event key maps to a LiturgicalEvent object.
     */
    public function getReinstatedEvents(): ReinstatedEventsMap
    {
        return $this->reinstatedEvents;
    }

    /**
     * The date of the Baptism of the Lord, whether or not the celebration is still in the calendar: a proper Solemnity
     * may have replaced it on its day ({@see self::$baptismLordDate}).
     *
     * @return DateTime|null Null if the Baptism of the Lord was never added (the Ambrosian rite has none).
     */
    public function getBaptismLordDate(): ?DateTime
    {
        return null === $this->baptismLordDate ? null : clone $this->baptismLordDate;
    }

    /**
     * Determines if a given date falls within Ordinary Time.
     *
     * Ordinary Time is defined as the period after the Baptism of the Lord
     * until Ash Wednesday, and from after Pentecost until the start of Advent.
     *
     * @param DateTime $date The date to check.
     * @return bool True if the date is in Ordinary Time, otherwise false.
     */
    public function inOrdinaryTime(DateTime $date): bool
    {
        $BaptismLord  = $this->baptismLordDate;
        $AshWednesday = $this->liturgicalEvents->getEvent('AshWednesday');
        $Pentecost    = $this->liturgicalEvents->getEvent('Pentecost');
        $Advent1      = $this->liturgicalEvents->getEvent('Advent1');

        if (null === $BaptismLord || null === $AshWednesday || null === $Pentecost || null === $Advent1) {
            throw new \InvalidArgumentException('Missing liturgical events: Baptism of the Lord, Ash Wednesday, Pentecost, or Advent1.');
        }

        return (
            ( $date > $BaptismLord && $date < $AshWednesday->date )
            ||
            ( $date > $Pentecost->date && $date < $Advent1->date )
        );
    }

    /**
     * Sets the liturgical seasons for each liturgical event in the collection;
     * also sets a marker on Holy Days of Obligation as per the current requested calendar.
     *
     * - iterates through all liturgical events and assigns them to a liturgical season based on their date
     *   in relation to markers such as Ash Wednesday and Pentecost
     *
     * The liturgical seasons are defined as:
     * - Advent: from Advent1 up to Christmas (excluded)
     * - Christmas: from Christmas up to Baptism of the Lord (included)
     * - Lent: from Ash Wednesday up to Holy Thursday (excluded)
     * - Easter Triduum: from Holy Thursday up to Easter (excluded)
     * - Easter: from Easter up to Pentecost (included)
     * - Ordinary Time: all other dates
     *
     * Holy Days of Obligation are defined in Can. 1246 of the Code of Canon Law but can be adapted based on local episcopal conference decisions
     * (and even on a more local level such as diocesan concessions).
     *
     * @param array<string,bool>|null $holyDaysFromAdvent The holy days of obligation from the First Sunday of Advent, when the next
     *                                                    liturgical year begins, if they can differ from those of the requested year.
     * @return void
     */
    public function setSeasonsAndHolyDaysOfObligation(?array $holyDaysFromAdvent = null): void
    {
        $Advent1      = $this->liturgicalEvents->getEvent('Advent1');
        $Christmas    = $this->liturgicalEvents->getEvent('Christmas');
        $BaptismLord  = $this->baptismLordDate;
        $AshWednesday = $this->liturgicalEvents->getEvent('AshWednesday');
        $HolyThurs    = $this->liturgicalEvents->getEvent('HolyThurs');
        $Easter       = $this->liturgicalEvents->getEvent('Easter');
        $Pentecost    = $this->liturgicalEvents->getEvent('Pentecost');

        if (null === $Advent1 || null === $Christmas || null === $BaptismLord || null === $AshWednesday || null === $HolyThurs || null === $Easter || null === $Pentecost) {
            throw new \InvalidArgumentException('Missing liturgical events: Advent1, Christmas, Baptism of the Lord, Ash Wednesday, Holy Thursday, Easter, or Pentecost.');
        }

        // Since we are filtering for true values only, we can just take the keys of the resulting array
        $HolyDaysofObligation = array_keys(array_filter($this->CalendarParams->HolyDaysOfObligation));
        $holyDaysFromAdvent   = null === $holyDaysFromAdvent ? $HolyDaysofObligation : array_keys(array_filter($holyDaysFromAdvent));

        $anchors = [
            'Advent1'      => $Advent1->date,
            'Christmas'    => $Christmas->date,
            'BaptismLord'  => $BaptismLord,
            'AshWednesday' => $AshWednesday->date,
            'HolyThurs'    => $HolyThurs->date,
            'Easter'       => $Easter->date,
            'Pentecost'    => $Pentecost->date,
        ];

        // DEFINE LITURGICAL SEASONS and set HDOB markers
        foreach ($this->liturgicalEvents as $litEvent) {
            $litEvent->liturgical_season = self::romanSeasonFor($litEvent, $anchors);

            if (in_array($litEvent->event_key, $litEvent->date >= $Advent1->date ? $holyDaysFromAdvent : $HolyDaysofObligation, true)) {
                $litEvent->holy_day_of_obligation = true;
            }
        }
    }

    /**
     * Roman rite: the liturgical season a liturgical event falls in, given the dates of the events that bound the seasons.
     *
     * @param LiturgicalEvent $litEvent The liturgical event.
     * @param array{Advent1:DateTime,Christmas:DateTime,BaptismLord:DateTime,AshWednesday:DateTime,HolyThurs:DateTime,Easter:DateTime,Pentecost:DateTime} $anchors
     * @return LitSeason
     */
    private static function romanSeasonFor(LiturgicalEvent $litEvent, array $anchors): LitSeason
    {
        $date = $litEvent->date;
        if ($date >= $anchors['Advent1'] && $date < $anchors['Christmas']) {
            return LitSeason::ADVENT;
        }
        if ($date >= $anchors['Christmas'] || $date <= $anchors['BaptismLord']) {
            // This condition uses an "or" because Christmas season spans the end of one year and the beginning of the next,
            // but we are calculating the calendar for a single civil year at a time
            return LitSeason::CHRISTMAS;
        }
        return self::romanPaschalSeasonFor($litEvent, $anchors) ?? LitSeason::ORDINARY_TIME;
    }

    /**
     * Roman rite: the season of the paschal cycle (Lent, the Easter Triduum or Easter) a liturgical event falls in,
     * or null when it falls in none of them.
     *
     * @param LiturgicalEvent $litEvent The liturgical event.
     * @param array{Advent1:DateTime,Christmas:DateTime,BaptismLord:DateTime,AshWednesday:DateTime,HolyThurs:DateTime,Easter:DateTime,Pentecost:DateTime} $anchors
     * @return LitSeason|null
     */
    private static function romanPaschalSeasonFor(LiturgicalEvent $litEvent, array $anchors): ?LitSeason
    {
        $date = $litEvent->date;
        if ($date >= $anchors['AshWednesday'] && $date < $anchors['HolyThurs']) {
            return LitSeason::LENT;
        }
        if ($date >= $anchors['HolyThurs'] && $date < $anchors['Easter']) {
            // The Chrism Mass is celebrated on Holy Thursday morning, before the Triduum begins
            // (the Triduum starts with the Evening Mass of the Lord's Supper)
            return $litEvent->event_key === 'HolyThursChrism' ? LitSeason::LENT : LitSeason::EASTER_TRIDUUM;
        }
        if ($date >= $anchors['Easter'] && $date <= $anchors['Pentecost']) {
            return LitSeason::EASTER;
        }
        return null;
    }

    /**
     * Ambrosian rite only: stamps a `liturgical_season` on every liturgical event that doesn't
     * already have one.
     *
     * Unlike the Roman rite, where `setSeasonsAndHolyDaysOfObligation()` derives the season
     * purely from the date (relative to `AshWednesday`, `Pentecost`, etc. — none of which exist
     * as such in the Ambrosian calendar), the Ambrosian `AmbrosianTemporale` engine (Plan 7 Task
     * 3/5) already self-stamps `liturgical_season` on every temporale event it produces, via
     * `LitSeason::forEventKey()`. That engine is gap-free: it produces a ferial or festive
     * temporale event for essentially every date of the year. The Ambrosian comune sanctorale
     * (Plan 7 Task 4, `CalendarHandler::addAmbrosianSanctoraleToCalendar()`), by contrast, carries
     * no season information at all — sanctorale source data has no `liturgical_season` field.
     *
     * This method fills that gap: for every event with a null `liturgical_season`, it looks for
     * another event already occupying the same date (via `getCalEventsFromDate()`) that DOES carry
     * a season, and copies that season over. This works for the overwhelming majority of dates
     * because the temporale engine already covers them.
     *
     * The one known exception is the Ambrosian n.32 rule (deferred, not yet implemented): when a
     * Sunday falls within the Christmas octave (Dec 26-31), the Ambrosian temporale engine does
     * not currently produce a Sunday event for that date (the rule that would replace the ferial
     * `ChristmasWeekday*` entry with a proper Sunday-within-the-octave celebration hasn't been
     * implemented yet), so no seasoned event exists on that date to copy from. For that narrow gap
     * this method falls back to `LitSeason::CHRISTMAS`, since Dec 26-31 always falls within the
     * Christmas octave regardless of which weekday Dec 25 lands on.
     *
     * Must run before any coincidence/precedence resolution that depends on `liturgical_season`
     * being populated (e.g. a future `resolve()` step), and does not touch Holy-Day-of-Obligation
     * markers (see `setAmbrosianHolyDaysOfObligation()`).
     *
     * @return void
     */
    public function stampAmbrosianSeasonOnSanctorale(): void
    {
        foreach ($this->liturgicalEvents as $litEvent) {
            if (null !== $litEvent->liturgical_season) {
                continue;
            }

            $season = null;
            foreach ($this->getCalEventsFromDate($litEvent->date) as $coincidingEvent) {
                if (null !== $coincidingEvent->liturgical_season) {
                    $season = $coincidingEvent->liturgical_season;
                    break;
                }
            }

            // Fallback for the deferred n.32 Christmas-octave-Sunday gap (Dec 26-31): no
            // seasoned temporale event exists on that date yet, but the date is still
            // unambiguously within the Christmas season.
            $litEvent->liturgical_season = $season ?? LitSeason::CHRISTMAS;
        }
    }

    /**
     * Ambrosian rite only: marks Holy Days of Obligation.
     *
     * Mirrors the rite-agnostic HDoO half of the Roman `setSeasonsAndHolyDaysOfObligation()`
     * (`in_array($event_key, $HolyDaysOfObligation)`, plus marking every Sunday), reading the
     * same `CalendarParams::$HolyDaysOfObligation` property the Roman path reads — which, for
     * an Ambrosian request, `CalendarHandler::applyRiteFixedSettings()` has already replaced
     * with the rite's own set (ultimately `AmbrosianHolyDaysOfObligation::DEFAULT`, declared by
     * `AmbrosianRiteProfile::fixedCalendarSettings()`). The two rites do not share event keys
     * for their days of precept; see `AmbrosianHolyDaysOfObligation` for the provisional,
     * ordo-validation-pending set and its rationale.
     *
     * Going through `CalendarParams` rather than reading the enum directly is what keeps the
     * flags on the events, the `settings` block echoed by `/calendar/ambrosian`, and the
     * `settings` block announced by `/calendars` all sourced from one authority (issue #776).
     *
     * As in the Roman rite, every Sunday is also a holy day of obligation regardless of
     * `event_key`.
     *
     * @return void
     */
    public function setAmbrosianHolyDaysOfObligation(): void
    {
        $holyDaysOfObligation = array_keys(array_filter($this->CalendarParams->HolyDaysOfObligation));

        foreach ($this->liturgicalEvents as $litEvent) {
            if (in_array($litEvent->event_key, $holyDaysOfObligation, true) || (int) $litEvent->date->format('N') === 7) {
                $litEvent->holy_day_of_obligation = true;
            }
        }
    }

    /**
     * The year of the Sunday cycle (A, B or C) of the liturgical year a date falls in.
     *
     * The liturgical year begins on the First Sunday of Advent, so a date before it belongs to the cycle of the
     * previous civil year, and a date from it onward to the next. Weekday and sanctorale readings that depend on
     * the Sunday cycle ({@see \LiturgicalCalendar\Api\Models\Lectionary\ReadingsByCycle}) are resolved with it.
     *
     * @param DateTime $date The date of the liturgical event.
     * @return string 'A', 'B' or 'C'
     */
    public function sundayCycleFor(DateTime $date): string
    {
        $firstSundayOfAdvent = $this->liturgicalEvents->getEvent('Advent1');
        if (null === $firstSundayOfAdvent) {
            throw new \Exception('we would not expect the first Sunday of Advent to be null');
        }
        return $date < $firstSundayOfAdvent->date
            ? self::SUNDAY_CYCLE[( $this->CalendarParams->Year - 1 ) % 3]
            : self::SUNDAY_CYCLE[$this->CalendarParams->Year % 3];
    }

    /**
     * Sets the festive and ferial year cycles, and vigil masses (where applicable) for each liturgical event in the collection.
     * Also sets the Lectionary readings for each event based on its cycle (and liturgical grade etc.).
     *
     * The festive and ferial year cycles are determined based on whether the liturgical event falls on a weekday or a Sunday/solemnity/feast.
     *
     * Vigil masses are calculated for eligible liturgical events.
     *
     * @return void
     */
    public function setYearCyclesAndVigils()
    {
        // DEFINE YEAR CYCLES, LECTIONARY READINGS, and VIGIL MASSES
        // This has to be a separate iteration compared to the iteration that sets liturgical seasons,
        // because in order to correctly create Vigil Masses, we need to have already set the liturgical seasons,
        // seeing that Vigil Masses inherit the season, year cycle and HDOB status from their "parent" events
        foreach ($this->liturgicalEvents as $litEvent) {
            if (self::dateIsNotSunday($litEvent->date) && $litEvent->grade === LitGrade::WEEKDAY) {
                // STEP 1: First we deal with weekdays
                $this->setWeekdayCycleAndReadings($litEvent);
            } elseif (self::dateIsSunday($litEvent->date) || $litEvent->grade->value > LitGrade::FEAST->value) {
                // STEP 2: Then we deal with Sundays and Feasts of the Lord and Solemnities
                $this->setSundayOrSolemnityCycleReadingsAndVigil($litEvent);
            } elseif (self::$lectionary->hasSanctoraleReadings($litEvent->event_key)) {
                // STEP 3: If it's not a weekday or a Sunday or a Feast or the Lord or a Solemnity,
                //         then it's probably a Sanctorale event; if so we retrieve the lectionary readings
                //         from the Lectionary for the Sanctorale
                $litEvent->setReadings($this->sanctoraleReadingsFor($litEvent->event_key, $litEvent));
            } elseif (isset($litEvent->readings) && self::$lectionary->isDecreeCycleReadings($litEvent->event_key, $litEvent->readings)) {
                // STEP 3b: An event created by a decree took its readings when it was created, picking the year of
                //          the Sunday cycle by the date it had then. A national calendar may since have moved it
                //          (moveEvent), possibly into another liturgical year, so pick the year again by its final
                //          date. Only the decree's own by-cycle sets are re-picked; readings set in their place stay.
                $litEvent->setReadings(self::$lectionary->getReadingsForDecreedEvent($litEvent->event_key, $this->sundayCycleFor($litEvent->date)));
            }

            // STEP 4: If the readings haven't been set from all of the above logic, and the liturgical event
            //         is only a memorial or optional memorial (or even a Feast)
            //         and there are no lectionary readings available in the Sanctorale,
            //         then we take the readings from the Commons that the liturgical event is associated with
            if (false === isset($litEvent->readings) && $litEvent->grade->value <= LitGrade::FEAST->value) {
                $this->setSanctoraleOrCommonsReadings($litEvent);
            }
        }
    }

    /**
     * Roman rite: the readings of a liturgical event from the Lectionary for the Sanctorale, looked up under the given key.
     * Readings that differ in and outside of Easter time are resolved by the season of the liturgical event.
     *
     * @param string $eventKey The key the readings are found under in the Sanctorale.
     * @param LiturgicalEvent $litEvent The liturgical event the readings are for.
     * @return ReadingsAbstract|ReadingsMultipleSchemas
     */
    private function sanctoraleReadingsFor(string $eventKey, LiturgicalEvent $litEvent): ReadingsAbstract|ReadingsMultipleSchemas
    {
        $readings = self::$lectionary->getSanctoraleReadings($eventKey, $this->sundayCycleFor($litEvent->date));
        if ($readings instanceof ReadingsSeasonal) {
            if ($litEvent->liturgical_season === LitSeason::EASTER) {
                $readings = $readings->easter_season;
            } else {
                $readings = $readings->outside_easter_season;
            }
        }
        return $readings;
    }

    /**
     * Roman rite: the readings of a liturgical event from one of the cycles of the Lectionary
     * (A, B or C for Sundays and Solemnities, I or II for weekdays of Ordinary Time).
     *
     * @param string $cycle The cycle of the Lectionary to take the readings from.
     * @param LiturgicalEvent $litEvent The liturgical event the readings are for.
     * @return ReadingsAbstract|ReadingsMultipleSchemas|ReadingsChristmas|ReadingsWithEvening
     */
    private function cycleReadingsFor(string $cycle, LiturgicalEvent $litEvent): ReadingsAbstract|ReadingsMultipleSchemas|ReadingsChristmas|ReadingsWithEvening
    {
        $readings = self::$lectionary->getCycle($cycle)->getReadings($litEvent->event_key, $this->sundayCycleFor($litEvent->date));
        if ($readings instanceof ReadingsSeasonal) {
            throw new \Exception('we would not expect a readings object from the Sundays and Solemnities of Ordinary Time to be of type seasonal');
        }
        return $readings;
    }

    /**
     * Roman rite, STEP 1 of {@see self::setYearCyclesAndVigils()}: the weekday cycle and the readings of a weekday.
     *
     * @param LiturgicalEvent $litEvent A weekday that is not a Sunday.
     * @return void
     */
    private function setWeekdayCycleAndReadings(LiturgicalEvent $litEvent): void
    {
        if ($this->inOrdinaryTime($litEvent->date)) {
            // We only need to set the weekday cycle for weekdays of Ordinary Time;
            // weekdays of Advent, Christmas, Lent and Easter don't follow a cycle
            $weekdayCycle              = self::WEEKDAY_CYCLE[( $this->CalendarParams->Year - 1 ) % 2];
            $litEvent->liturgical_year = $this->T['YEAR'] . ' ' . $weekdayCycle;
            $litEvent->setReadings($this->cycleReadingsFor($weekdayCycle, $litEvent));
        } elseif (
            // However we do need to set the lectionary readings for weekdays of Advent, Christmas, Lent and Easter
            $this->inWeekdaysAdvent($litEvent->date)
        ) {
            $litEvent->setReadings(self::$lectionary->getWeekdaysAdventReadings($litEvent->event_key, $this->sundayCycleFor($litEvent->date)));
        } elseif ($this->inWeekdaysChristmas($litEvent->date)) {
            $litEvent->setReadings(self::$lectionary->getWeekdaysChristmasReadings($litEvent->event_key, $this->sundayCycleFor($litEvent->date)));
        } elseif ($this->inWeekdaysLent($litEvent->date)) {
            $litEvent->setReadings(self::$lectionary->getWeekdaysLentReadings($litEvent->event_key, $this->sundayCycleFor($litEvent->date)));
        } elseif ($this->inWeekdaysEaster($litEvent->date)) {
            $litEvent->setReadings(self::$lectionary->getWeekdaysEasterReadings($litEvent->event_key, $this->sundayCycleFor($litEvent->date)));
        }
    }

    /**
     * Roman rite, STEP 2 of {@see self::setYearCyclesAndVigils()}: the festive cycle, the readings and the Vigil Mass
     * of a Sunday, a Feast of the Lord or a Solemnity.
     *
     * @param LiturgicalEvent $litEvent A Sunday, or a celebration ranked above a Feast.
     * @return void
     */
    private function setSundayOrSolemnityCycleReadingsAndVigil(LiturgicalEvent $litEvent): void
    {
        $festiveCycle = $this->sundayCycleFor($litEvent->date);

        // According to the Lectionary for Sundays and Solemnities, we calculate the festive liturgical cycle for:
        //   - Sundays of Advent, Christmas, Lent, and Easter, and Ordinary Time
        //
        // We do not calculate the festive liturgical cycle for:
        //   - Christmas (but we do calculate a Vigil Mass)
        //   - Mother of God (but we do calculate a Vigil Mass)
        //   - Second Sunday of Christmas (but we do calculate a Vigil Mass)
        //   - Epiphany (but we do calculate a Vigil MAss)
        //   - Easter Triduum (we also exclude Vigil Masses)
        //   - Easter Sunday (we also exclude Vigil Mass, Easter Vigil already defined in it's own right)
        //   - Easter Octave (we also exclude Vigil Masses)
        //   - Ash Wednesday (we also exclude Vigil Masses)
        //   - celebrations from the Sanctorale
        // In any case, for all of the above except the Sanctorale, we can still use the liturgical cycle to retrieve the readings,
        //   seeing that the readings are found in all three lectionaries even if they're the same
        $HolyThurs = $this->liturgicalEvents->getEvent('HolyThurs');
        $Easter2   = $this->liturgicalEvents->getEvent('Easter2');

        if (null === $HolyThurs || null === $Easter2) {
            throw new \Exception('we would not expect either the Holy Thursday or the second Sunday of Easter to be null');
        }

        $inEasterTriduumOrOctave = $litEvent->date >= $HolyThurs->date && $litEvent->date < $Easter2->date;

        if ($litEvent->only_where_applicable) {
            // A celebration kept only where it applies stands beside the day, and has its own readings or those
            // of its Commons: the Lectionary for Sundays and Solemnities has none for it, even when it falls on a Sunday.
            // Only a Solemnity has a Vigil Mass, and none within the Easter Triduum or the Octave of Easter.
            $this->setSanctoraleOrCommonsReadings($litEvent);
            if (false === $inEasterTriduumOrOctave && $litEvent->grade->value >= LitGrade::SOLEMNITY->value) {
                $this->calculateVigilMass($litEvent);
            }
            return;
        }

        // The Chrism Mass moved to an earlier day of Holy Week (the `chrism_mass` setting) is still the Mass of
        // Holy Thursday: the same readings in every cycle, so no cycle shown, and no Vigil Mass.
        if ($inEasterTriduumOrOctave || 'HolyThursChrism' === $litEvent->event_key) {
            // Here we deal with anything that falls within the Easter Triduum, Easter Sunday, and Easter Octave:
            // no Vigil Mass is calculated for any of it
            $this->setEasterTriduumOrOctaveReadings($litEvent, $festiveCycle);
            return;
        }

        $this->setSanctoraleOrTemporaleReadings($litEvent, $festiveCycle);

        // We calculate Vigil Masses for all solemnities and Sundays
        // except for Ash Wednesday (Easter Triduum, Easter Sunday, and Easter Octave are already excluded)
        if ($litEvent->event_key !== 'AshWednesday') {
            $this->calculateVigilMass($litEvent);
        }
    }

    /**
     * Roman rite: the readings of a Sunday, Feast of the Lord or Solemnity outside of the Easter Triduum and the
     * Octave of Easter. A celebration with readings of its own in the Sanctorale takes them (reduced to ferial
     * readings for a Feast of the Lord on a weekday); any other takes the festive cycle and the readings of the
     * Temporale.
     *
     * @param LiturgicalEvent $litEvent The liturgical event.
     * @param string $festiveCycle The festive cycle of the event's date.
     * @return void
     */
    private function setSanctoraleOrTemporaleReadings(LiturgicalEvent $litEvent, string $festiveCycle): void
    {
        $sanctoraleKey = self::sanctoraleKeyFor($litEvent->event_key);
        if (null === $sanctoraleKey) {
            $this->setTemporaleCycleAndReadings($litEvent, $festiveCycle);
            return;
        }

        // If the event is from the Sanctorale (this includes national and diocesan created events),
        // we get the readings from the Sanctorale
        $readings = $this->sanctoraleReadingsFor($sanctoraleKey, $litEvent);

        if (self::dateIsNotSunday($litEvent->date) && $litEvent->grade === LitGrade::FEAST_LORD && $readings instanceof ReadingsFestive) {
            // When Feasts of the Lord fall on weekdays, the Festive readings are reduced to Ferial readings
            // (the second reading is appended as a second option for the first reading).
            /** @var ReadingsFerial */
            $readings = $readings->reduceToFerial();
        }
        $litEvent->setReadings($readings);
    }

    /**
     * The key under which a liturgical event finds its readings in the Sanctorale, or null when it has none there.
     *
     * A diocesan event (its key carries the diocese id) finds its readings under the bare key when the diocese is
     * requested alone, under the prefixed key when it is a member of a group: either way it reads as a celebration
     * of the Sanctorale, with no festive cycle, as it would for the diocese alone.
     *
     * @param string $eventKey The key of the liturgical event.
     * @return string|null
     */
    private static function sanctoraleKeyFor(string $eventKey): ?string
    {
        if (0 !== preg_match('/^[a-z]{6}_[a-z]{2}_/', $eventKey)) {
            return self::diocesanSanctoraleKey($eventKey);
        }
        return self::$lectionary->hasSanctoraleReadings($eventKey) ? $eventKey : null;
    }

    /**
     * Roman rite: the festive cycle and the readings of a Sunday, Feast of the Lord or Solemnity outside of
     * the Easter Triduum and the Octave of Easter that has no readings of its own in the Sanctorale.
     *
     * @param LiturgicalEvent $litEvent The liturgical event.
     * @param string $festiveCycle The festive cycle (A, B or C) of the liturgical event.
     * @return void
     */
    private function setTemporaleCycleAndReadings(LiturgicalEvent $litEvent, string $festiveCycle): void
    {
        // We set the liturgical cycle for all Temporale events except for:
        // Christmas, Mother of God, Second Sunday of Christmas, Epiphany, Ash Wednesday.
        // These liturgical events have the same readings every year and do not follow a cycle,
        // so the liturgical cycle should not be set / displayed on the final event output
        // A diocesan celebration (its key carries the diocese id) is of the Sanctorale: it follows no cycle either
        if (
            false === in_array($litEvent->event_key, ['Christmas', 'MaryMotherOfGod', 'Christmas2', 'Epiphany', 'AshWednesday'])
            && 0 === preg_match('/^[a-z]{6}_[a-z]{2}_/', $litEvent->event_key)
        ) {
            $litEvent->liturgical_year = $this->T['YEAR'] . ' ' . $festiveCycle;
        }

        // We do however use the liturgical cycle to retrieve the readings for Temporale events,
        // even for Christmas, Mother of God, Second Sunday of Christmas and Epiphany,
        // seeing that the readings are found in the lectionaries for Sundays and Solemnities
        // even if they're the same in all three lectionaries.
        if (in_array($litEvent->event_key, ['AshWednesday', 'MonHolyWeek', 'TueHolyWeek', 'WedHolyWeek'])) {
            // However for Ash Wednesday, the weekdays of Holy Week, and the weekdays of the Octave of Easter,
            // the lectionary readings are taken from the Lectionary for Weekdays of 'Tempi Forti' (Advent, Christmas, Lent, and Easter).
            // We don't explicitly check against the Octave of Easter because it's already excluded.
            $litEvent->setReadings(self::$lectionary->getWeekdaysLentReadings($litEvent->event_key, $this->sundayCycleFor($litEvent->date)));
        } elseif (null !== ( $diocesanKey = self::diocesanSanctoraleKey($litEvent->event_key) )) {
            // A diocesan celebration with readings of its own: they come before any Common, the dedication's included
            $litEvent->setReadings($this->sanctoraleReadingsFor($diocesanKey, $litEvent));
        } elseif ($litEvent->common instanceof LitCommons && $litEvent->common->has(LitCommon::DEDICATIONIS_ECCLESIAE)) {
            // Some national or diocesan celebrations might fall into this section of logic, if they have a rank of Solemnity,
            // and they don't have specific lectionary readings (e.g. the anniversary of the Dedication of the Church).
            $commonsReadings = new ReadingsCommons($litEvent->common);
            $litEvent->setReadings($commonsReadings);
        } elseif (preg_match('/^[a-z]{6}_[a-z]{2}_/', $litEvent->event_key)) {
            throw new \InvalidArgumentException('event_key: ' . $litEvent->event_key . ' not found in Sanctorale, valid keys are: ' . implode(', ', self::$lectionary->getSanctoraleKeys()));
        } else {
            // In all other cases we retrieve the Temporale event readings from the Lectionary for Sundays and Solemnities,
            // using the liturgical cycle (kind of redundant, but that's where the readings are found in the lectionaries).
            $litEvent->setReadings($this->cycleReadingsFor($festiveCycle, $litEvent));
        }
    }

    /**
     * The key a diocesan celebration's readings are found under in the Sanctorale, or null when it is not a diocesan
     * celebration or has no readings of its own. Diocesan calendar events have the diocese id prepended to the
     * event_key: a diocese requested on its own pushes its readings to the Sanctorale map under the bare key, so the
     * diocese id is removed; the members of a group push theirs under the prefixed key, so that each member keeps its own.
     *
     * @param string $eventKey The key of the liturgical event.
     */
    private static function diocesanSanctoraleKey(string $eventKey): ?string
    {
        if (0 === preg_match('/^[a-z]{6}_[a-z]{2}_/', $eventKey)) {
            return null;
        }
        if (self::$lectionary->hasSanctoraleReadings($eventKey)) {
            return $eventKey;
        }
        $bareKey = substr($eventKey, 10);
        return self::$lectionary->hasSanctoraleReadings($bareKey) ? $bareKey : null;
    }

    /**
     * Roman rite: the readings of a celebration within the Easter Triduum, on Easter Sunday or within the Octave of Easter.
     *
     * @param LiturgicalEvent $litEvent The liturgical event.
     * @param string $festiveCycle The festive cycle (A, B or C) of the liturgical event.
     * @return void
     */
    private function setEasterTriduumOrOctaveReadings(LiturgicalEvent $litEvent, string $festiveCycle): void
    {
        if (in_array($litEvent->event_key, ['MonOctaveEaster', 'TueOctaveEaster', 'WedOctaveEaster', 'ThuOctaveEaster', 'FriOctaveEaster', 'SatOctaveEaster'])) {
            // The weekdays of the Octave of Easter are not found in the Lectionaries for Sundays and Solemnities,
            // even if they have a liturgical rank of Solemnity (they share the liturgical importance of Easter itself),
            // so we have to retrieve their readings from the Lectionary for Weekdays of 'Tempi Forti' (Advent, Christmas, Lent, and Easter).
            $litEvent->setReadings(self::$lectionary->getWeekdaysEasterReadings($litEvent->event_key, $this->sundayCycleFor($litEvent->date)));
        } else {
            // The readings for the Easter Triduum, Easter Vigil and Easter Sunday are found in the Lectionary for Sundays and Solemnities,
            // so we use the liturgical cycle to retrieve them from one of the three lectionaries.
            // Again, the readings are the same in all three lectionaries, but we have to choose one to get the readings.
            $litEvent->setReadings($this->cycleReadingsFor($festiveCycle, $litEvent));
        }
    }

    /**
     * Roman rite, STEP 4 of {@see self::setYearCyclesAndVigils()}: readings for a Feast, Memorial or lower that has none yet,
     * from the Sanctorale (looked up without a diocese prefix) or else from its Commons.
     *
     * @param LiturgicalEvent $litEvent The liturgical event.
     * @return void
     */
    private function setSanctoraleOrCommonsReadings(LiturgicalEvent $litEvent): void
    {
        if (preg_match('/^[a-z]{6}_[a-z]{2}_/', $litEvent->event_key) && false === self::$lectionary->hasSanctoraleReadings($litEvent->event_key)) {
            // A member of a group has its readings under the prefixed key; a diocese requested on its own, under the bare one
            $event_key = substr($litEvent->event_key, 10);
        } else {
            $event_key = $litEvent->event_key;
        }

        if (self::$lectionary->hasSanctoraleReadings($event_key)) {
            $litEvent->setReadings($this->sanctoraleReadingsFor($event_key, $litEvent));
        } elseif ($litEvent->common instanceof LitCommons) {
            $commonsReadings = new ReadingsCommons($litEvent->common);
            // With no Common to refer to either (the Immaculate Heart of Mary), the readings are blank.
            $litEvent->setReadings('' === $commonsReadings->jsonSerialize() ? ReadingsFerial::blank() : $commonsReadings);
        } else {
            throw new \InvalidArgumentException('No readings found or able to be set for liturgical event: ' . $litEvent->event_key);
        }
    }

    /**
     * Ambrosian rite only: sets the festive (A/B/C) and ferial (I/II) year cycles, and computes
     * first-vespers vigil Masses, for each liturgical event in the collection.
     *
     * Mirrors the rite-agnostic arithmetic half of the Roman `setYearCyclesAndVigils()`:
     *
     * - The A/B/C festive cycle and I/II ferial cycle formulas (keyed off `Advent1`'s date and
     *   `$this->CalendarParams->Year`, using the same {@see self::SUNDAY_CYCLE} /
     *   {@see self::WEEKDAY_CYCLE} constants) are rite-agnostic and are reused verbatim.
     * - The weekday-cycle guard, however, cannot reuse `inOrdinaryTime()`: that method requires an
     *   `AshWednesday` event, which does not exist in the Ambrosian temporale. Instead, this method
     *   only assigns a weekday cycle to events whose `liturgical_season` is
     *   {@see LitSeason::AFTER_EPIPHANY} or {@see LitSeason::AFTER_PENTECOST} — the Ambrosian
     *   analogue of Roman "Ordinary Time" (see `stampAmbrosianSeasonOnSanctorale()` for how
     *   `liturgical_season` is populated).
     * - The ~150 lines of Roman lectionary-readings retrieval (`ReadingsGeneralRoman`,
     *   `getSanctoraleReadings()`, `getCycle()`, etc.) are deliberately OMITTED: there is no
     *   Ambrosian lectionary source yet, and every Ambrosian event already carries the
     *   empty-readings placeholder set by `AmbrosianReadings::empty()` (Plan 7 Task 2/4).
     * - As in the Roman method, the fixed-date temporale events that share their readings/cycle
     *   every year do not get a `liturgical_year` string: the Roman exclusion list
     *   (`Christmas`, `MaryMotherOfGod`, `Christmas2`, `Epiphany`, `AshWednesday`) is adapted to
     *   its Ambrosian equivalents (`Christmas`, `Circoncisione`, `Epiphany`).
     * - Vigil Mass computation ({@see self::calculateAmbrosianVigilMass()}) is attempted for every
     *   Sunday/solemnity/feast-of-the-Lord-grade event, exactly mirroring where the Roman method
     *   calls `calculateVigilMass()`.
     *
     * Must run after `stampAmbrosianSeasonOnSanctorale()` (which this method depends on for the
     * weekday-cycle guard) and `setAmbrosianHolyDaysOfObligation()`.
     *
     * @return void
     */
    public function setAmbrosianYearCyclesAndVigils(): void
    {
        $Advent1 = $this->liturgicalEvents->getEvent('Advent1');
        if (null === $Advent1) {
            throw new \InvalidArgumentException('Missing liturgical event: Advent1.');
        }

        foreach ($this->liturgicalEvents as $litEvent) {
            if (self::dateIsNotSunday($litEvent->date) && $litEvent->grade === LitGrade::WEEKDAY) {
                // Ambrosian "Ordinary Time" analogue: only weekdays after Epiphany or after
                // Pentecost follow a ferial (I/II) cycle; weekdays of Advent, Christmas, Lent
                // and Easter (and the various de Exceptato / Martyrdom / Dedication sub-blocks,
                // which are NOT after-Epiphany/after-Pentecost) do not.
                if ($litEvent->liturgical_season === LitSeason::AFTER_EPIPHANY || $litEvent->liturgical_season === LitSeason::AFTER_PENTECOST) {
                    $weekdayCycle              = self::WEEKDAY_CYCLE[( $this->CalendarParams->Year - 1 ) % 2];
                    $litEvent->liturgical_year = $this->T['YEAR'] . ' ' . $weekdayCycle;
                }
            } elseif (self::dateIsSunday($litEvent->date) || $litEvent->grade->value > LitGrade::FEAST->value) {
                if (false === in_array($litEvent->event_key, ['Christmas', 'Circoncisione', 'Epiphany'], true)) {
                    $festiveCycle              = $litEvent->date < $Advent1->date
                        ? self::SUNDAY_CYCLE[( $this->CalendarParams->Year - 1 ) % 3]
                        : self::SUNDAY_CYCLE[$this->CalendarParams->Year % 3];
                    $litEvent->liturgical_year = $this->T['YEAR'] . ' ' . $festiveCycle;
                }

                $this->calculateAmbrosianVigilMass($litEvent);
            }
        }
    }

    /**
     * Determines if a given liturgical event can have a vigil mass.
     *
     * This function evaluates whether a liturgical event, identified by its key and date, is eligible for a vigil mass.
     * It excludes specific liturgical events and date ranges, such as 'AllSouls', 'AshWednesday', and the period
     * between Palm Sunday and Easter.
     *
     * @param LiturgicalEvent|StdClassLiturgicalEvent $litEvent The liturgical event object or a standard class instance representing the liturgical event.
     * @return bool True if the liturgical event can have a vigil mass, false otherwise.
     */
    private function liturgicalEventCanHaveVigil(LiturgicalEvent|\stdClass $litEvent): bool
    {
        $PalmSun = $this->liturgicalEvents->getEvent('PalmSun');
        $Easter  = $this->liturgicalEvents->getEvent('Easter');
        $Easter2 = $this->liturgicalEvents->getEvent('Easter2');

        if (null === $PalmSun || null === $Easter || null === $Easter2) {
            throw new \InvalidArgumentException('Missing liturgical events: Palm Sunday, Easter, or Easter2.');
        }

        if ($litEvent instanceof LiturgicalEvent) {
            return (
                false === ( $litEvent->event_key === 'AllSouls' )
                && false === ( $litEvent->event_key === 'AshWednesday' )
                && false === ( $litEvent->date > $PalmSun->date && $litEvent->date < $Easter->date )
                && false === ( $litEvent->date > $Easter->date && $litEvent->date < $Easter2->date )
            );
        }
        else {
            return (
                false === ( $litEvent->event->date > $PalmSun->date && $litEvent->event->date < $Easter->date )
                && false === ( $litEvent->event->date > $Easter->date && $litEvent->event->date < $Easter2->date )
            );
        }
    }

    /**
     * Ambrosian rite only: determines if a given liturgical event should have a first-vespers
     * vigil Mass.
     *
     * **PROVISIONAL — flagged for Plan 9 ordo validation.** This is a deliberately simplified
     * adaptation of the Roman `liturgicalEventCanHaveVigil()`, not a faithful transcription of the
     * actual Ambrosian rubrics governing First/Second Vespers, which have not yet been reviewed
     * against a real Ambrosian ordo:
     *
     * - Eligibility is `dateIsSunday() || grade >= LitGrade::SOLEMNITY`, i.e. every Sunday plus
     *   every Solemnity (comune or proper), regardless of `is_dominical`. The Roman
     *   `SOLEMNITIES_LORD_BVM` precedence list and the one-off `Year === 2022` decree special case
     *   (both used only to resolve *coincidences* between a vigil and another Solemnity landing on
     *   the same date) are intentionally NOT ported: this method (and
     *   {@see self::calculateAmbrosianVigilMass()}) does not attempt coincidence resolution at all
     *   — it unconditionally creates the vigil event once eligibility is established. `is_dominical`
     *   is available on `LiturgicalEvent` (see `AmbrosianLiturgicalDayRank::isDominicalSunday()`)
     *   should a future Plan 9 pass need to distinguish "of the Lord" solemnities from others when
     *   resolving such coincidences.
     * - The Roman `AllSouls` and `AshWednesday` key exclusions do not apply: the Ambrosian
     *   calendar has no `AshWednesday`, and `AllSouls` is not itself excluded from a vigil in the
     *   Ambrosian rite (unlike Roman, where it is excluded because it is not, in the Roman rite, a
     *   day that has Vespers I).
     * - The Triduum exclusion window is adapted to the Ambrosian anchors `PalmSun`/`Easter`/
     *   `Easter2` (which, unlike Roman's `AshWednesday`, DO exist in the Ambrosian temporale), but
     *   only excludes dates *strictly inside* `PalmSun`..`Easter` and *strictly inside*
     *   `Easter`..`Easter2` — exactly mirroring the Roman method's own boundary semantics. Unlike
     *   Roman, this method is not additionally guarded by a caller-side split on `HolyThurs`..
     *   `Easter2` (Roman's `setYearCyclesAndVigils()` only calls `calculateVigilMass()` for events
     *   strictly before `HolyThurs` or at/after `Easter2`), so `Easter` and `Easter2` themselves
     *   would otherwise remain nominally "eligible" here (they are Sundays with grade
     *   `HIGHER_SOLEMNITY`, and `date > X->date` is false when the date IS `X->date`), generating a
     *   redundant `Easter_vigil`/`Easter2_vigil` event alongside the already-anchored `EasterVigil`
     *   temporale event. They are therefore excluded explicitly by key below; the remaining
     *   eligibility rules stay provisional pending Plan 9 ordo validation.
     *
     * @param LiturgicalEvent $litEvent The liturgical event object to test for vigil eligibility.
     * @return bool True if the liturgical event should have a vigil mass, false otherwise.
     */
    private function ambrosianEventCanHaveVigil(LiturgicalEvent $litEvent): bool
    {
        $PalmSun = $this->liturgicalEvents->getEvent('PalmSun');
        $Easter  = $this->liturgicalEvents->getEvent('Easter');
        $Easter2 = $this->liturgicalEvents->getEvent('Easter2');

        if (null === $PalmSun || null === $Easter || null === $Easter2) {
            throw new \InvalidArgumentException('Missing liturgical events: PalmSun, Easter, or Easter2.');
        }

        // `Easter` and `Easter2` are themselves anchored temporale events (Easter Sunday is
        // preceded by its own `EasterVigil`; Easter II is the octave day of Easter — its eve is
        // itself the Saturday within the Easter octave, not a vigil), so they must
        // not receive a synthesized replacement vigil. The strict-inequality window checks
        // below exclude the days *inside* the octave but not these two boundary dates, so
        // exclude them explicitly by key.
        if ('Easter' === $litEvent->event_key || 'Easter2' === $litEvent->event_key) {
            return false;
        }

        return (
            ( self::dateIsSunday($litEvent->date) || $litEvent->grade->value >= LitGrade::SOLEMNITY->value )
            && false === ( $litEvent->date > $PalmSun->date && $litEvent->date < $Easter->date )
            && false === ( $litEvent->date > $Easter->date && $litEvent->date < $Easter2->date )
        );
    }

    /**
     * Creates a Vigil Mass event for a given liturgical event.
     *
     * The method creates a new LiturgicalEvent object with the same properties as the given LiturgicalEvent,
     * except for its name, which is suffixed with " Vigil Mass". The new liturgical event's date is set to the VigilDate.
     * The method also sets the has_vigil_mass, has_vesper_i, and has_vesper_ii properties to true for the given liturgical event,
     * and the is_vigil_mass and is_vigil_for properties to true and the given key, respectively, for the new liturgical event.
     *
     * @param LiturgicalEvent $eventForWhichIsVigilMass The LiturgicalEvent object for which a Vigil Mass is to be created.
     * @param DateTime $VigilDate The date of the Vigil Mass.
     */
    private function createVigilMassFor(LiturgicalEvent $eventForWhichIsVigilMass, DateTime $VigilDate): void
    {
        $key = $eventForWhichIsVigilMass->event_key;

        $litEvent = new LiturgicalEvent(
            $eventForWhichIsVigilMass->name . ' ' . $this->T['Vigil Mass'],
            $VigilDate,
            $eventForWhichIsVigilMass->color,
            $eventForWhichIsVigilMass->type,
            $eventForWhichIsVigilMass->grade,
            $eventForWhichIsVigilMass->common,
            $eventForWhichIsVigilMass->grade_display
        );

        $litEvent->event_key              = $key . '_vigil';
        $litEvent->is_vigil_mass          = true;
        $litEvent->is_vigil_for           = $key;
        $litEvent->liturgical_year        = $eventForWhichIsVigilMass->liturgical_year;
        $litEvent->liturgical_season      = $eventForWhichIsVigilMass->liturgical_season;
        $litEvent->holy_day_of_obligation = $eventForWhichIsVigilMass->holy_day_of_obligation;
        $litEvent->only_where_applicable  = $eventForWhichIsVigilMass->only_where_applicable;
        $litEvent->beside_group_member    = $eventForWhichIsVigilMass->beside_group_member;

        // An event whose lectionary entry has a vigil (Pentecost, NativityJohnBaptist, StsPeterPaulAp,
        // Assumption) already carries only its day Mass by the time its vigil is created, so the
        // vigil's own readings are looked up in the lectionary; falling back to the event's readings
        // served the day Mass at the vigil (e.g. Psalm 139 instead of 71 on the eve of the Nativity
        // of John the Baptist).
        // A diocesan event's readings may have been found under its key without the diocese prefix
        // (see setYearCyclesAndVigils()), so the vigil lookup tries that key as well; the identity
        // check in getVigilReadingsFor() still pairs a vigil only with its own day Mass.
        $readings = ( $eventForWhichIsVigilMass->readings instanceof ReadingsFestiveWithVigil || $eventForWhichIsVigilMass->readings instanceof ReadingsChristmas )
                                        ? $eventForWhichIsVigilMass->readings->vigil
                                        : ( self::$lectionary->getVigilReadingsFor($key, $eventForWhichIsVigilMass->readings)
                                            ?? ( preg_match('/^[a-z]{6}_[a-z]{2}_/', $key)
                                                ? self::$lectionary->getVigilReadingsFor(substr($key, 10), $eventForWhichIsVigilMass->readings)
                                                : null )
                                            ?? $eventForWhichIsVigilMass->readings );
        $litEvent->setReadings($readings);
        $this->liturgicalEvents->addEvent($litEvent);

        $eventForWhichIsVigilMass->has_vigil_mass = true;
        $eventForWhichIsVigilMass->has_vesper_i   = true;
        // Evening Prayer II may already have gone to the day after, when that day's vigil was decided first
        $eventForWhichIsVigilMass->has_vesper_ii ??= true;
    }

    /**
     * Whether a celebration keeps Evening Prayer I when the day before is itself a celebration with an evening of its
     * own (GNLY n. 61): the one ranked higher keeps it, and, ranked alike, a Solemnity of the Lord or of the Blessed
     * Virgin Mary over one that is not, otherwise the current day.
     *
     * The Commemoration of All the Faithful Departed always gives its evening to the Sunday that follows it: Evening
     * Prayer is I Vespers of the Sunday (Notitiae 20 [1984] 605, with LH IV, 1250 for Vespers of the dead with the people).
     *
     * @param LiturgicalEvent $litEvent The celebration whose Vigil Mass and Evening Prayer I fall on the coinciding day.
     * @param StdClassLiturgicalEvent $coincidingEvent The celebration of the day before.
     * @return bool True if the celebration keeps Evening Prayer I, false if the day before keeps Evening Prayer II.
     */
    private function nextDayKeepsEveningPrayer(LiturgicalEvent $litEvent, \stdClass $coincidingEvent): bool
    {
        if ($coincidingEvent->key === self::ALL_SOULS_YIELDS_ITS_EVENING) {
            return true;
        }

        $next    = $litEvent->grade->value;
        $current = $coincidingEvent->event->grade->value;
        if ($next !== $current) {
            return $next > $current;
        }

        return $this->isSolemnityLordBVM($litEvent->event_key) && false === $this->isSolemnityLordBVM($coincidingEvent->key);
    }

    /**
     * Whether a celebration has its Vigil Mass on the evening of the day before, when that day is itself a celebration
     * with an evening of its own.
     *
     * The evening Mass belongs to the day of precept, whatever the grades of the two days (Notitiae 20 [1984] 603,
     * after can. 1248 § 1): a Sunday, or a holy day of obligation. When neither is of precept, the Mass follows Evening
     * Prayer (Notitiae 10 [1974] 223, n. 2). When both are, it is the Mass of the Sunday, as on Saturday 8 December
     * 1984, the Immaculate Conception, before the Second Sunday of Advent, and on Saturday 29 June 1985, Saints Peter
     * and Paul, before the Thirteenth Sunday (Notitiae 20 [1984] 604); but a proper Vigil Mass is said on the evening of
     * a Sunday (Notitiae 10 [1974] 223, n. 3), as for the Assumption on a Monday.
     *
     * @param LiturgicalEvent $litEvent The celebration whose Vigil Mass falls on the coinciding day.
     * @param StdClassLiturgicalEvent $coincidingEvent The celebration of the day before.
     * @param bool $nextKeepsEveningPrayer Whether the celebration keeps Evening Prayer I.
     * @return bool True if the evening Mass is the Vigil Mass of the celebration, false if it is the Mass of the day before.
     */
    private function nextDayHasEveningMass(LiturgicalEvent $litEvent, \stdClass $coincidingEvent, bool $nextKeepsEveningPrayer): bool
    {
        $nextIsOfPrecept    = self::isDayOfPrecept($litEvent);
        $currentIsOfPrecept = self::isDayOfPrecept($coincidingEvent->event);

        if ($nextIsOfPrecept !== $currentIsOfPrecept) {
            return $nextIsOfPrecept;
        }

        if ($nextIsOfPrecept) {
            if (self::dateIsSunday($litEvent->date)) {
                return true;
            }
            if (self::dateIsSunday($coincidingEvent->event->date)) {
                return $this->hasProperVigilMass($litEvent->event_key);
            }
        }

        return $nextKeepsEveningPrayer;
    }

    /**
     * Whether a celebration has a Vigil Mass of its own in the Roman Missal, said even on the evening of a Sunday
     * (Notitiae 10 [1974] 223, n. 3), in the year calculated. A diocesan celebration is recognized by the key it has
     * without the diocese prefix.
     *
     * @param string $eventKey The key of the celebration.
     * @return bool
     */
    private function hasProperVigilMass(string $eventKey): bool
    {
        $key = preg_match('/^[a-z]{6}_[a-z]{2}_/', $eventKey) ? substr($eventKey, 10) : $eventKey;
        return in_array($key, self::PROPER_VIGIL_MASSES, true)
            || $this->CalendarParams->Year >= ( self::PROPER_VIGIL_MASSES_SINCE[$key] ?? PHP_INT_MAX );
    }

    /**
     * Whether the faithful are bound to take part in Mass on the day of a celebration: every Sunday, and every holy day
     * of obligation.
     *
     * @param LiturgicalEvent $litEvent The celebration.
     * @return bool
     */
    private static function isDayOfPrecept(LiturgicalEvent $litEvent): bool
    {
        return $litEvent->holy_day_of_obligation || self::dateIsSunday($litEvent->date);
    }

    /**
     * Gives the evening of the day before a celebration to one or the other: the evening Mass, and Evening Prayer,
     * which need not go to the same day. The Vigil Mass is removed when the evening Mass is that of the day before.
     *
     * @param LiturgicalEvent $litEvent The celebration whose Vigil Mass falls on the coinciding day.
     * @param string $litEventGradeLcl The localized grade of the celebration.
     * @param StdClassLiturgicalEvent $coincidingEvent The celebration of the day before.
     * @param bool $eveningMass Whether the evening Mass is the Vigil Mass of the celebration.
     * @param bool $eveningPrayer Whether Evening Prayer is I Vespers of the celebration.
     * @param bool $leftToTheOrdinary Whether both days are of precept: such an evening "solvi non potest per normam
     *                                universalem", and the Ordinary indicates the practice to follow
     *                                (Notitiae 10 [1974] 222-223, n. 4).
     * @return void
     */
    private function giveVigilEvening(
        LiturgicalEvent $litEvent,
        string $litEventGradeLcl,
        \stdClass $coincidingEvent,
        bool $eveningMass,
        bool $eveningPrayer,
        bool $leftToTheOrdinary = false
    ): void {
        $litEvent->has_vigil_mass              = $eveningMass;
        $litEvent->has_vesper_i                = $eveningPrayer;
        $coincidingEvent->event->has_vesper_ii = !$eveningPrayer;
        if (false === $eveningMass) {
            $this->liturgicalEvents->removeEvent($litEvent->event_key . '_vigil');
        }

        $intro = sprintf(
            _('The Vigil Mass for the %1$s \'%2$s\' coincides with the %3$s \'%4$s\' in the year %5$d.'),
            $litEventGradeLcl,
            $litEvent->name,
            $coincidingEvent->grade_lcl,
            $coincidingEvent->event->name,
            $this->CalendarParams->Year
        );

        if ($eveningMass && $eveningPrayer) {
            $outcome = sprintf(
                _('The first has precedence: it will have Vespers I and a Vigil Mass, whereas \'%s\' will have neither Vespers II nor an evening Mass.'),
                $coincidingEvent->event->name
            );
        } elseif (false === $eveningMass && false === $eveningPrayer) {
            $outcome = sprintf(
                _('The last has precedence: it will keep Vespers II and the evening Mass, whereas \'%s\' will have neither a Vigil Mass nor Vespers I.'),
                $litEvent->name
            );
        } elseif ($eveningMass) {
            $outcome = sprintf(
                _('The evening Mass is the Vigil Mass of \'%1$s\', the day of precept, whereas Vespers are Vespers II of \'%2$s\', which ranks higher.'),
                $litEvent->name,
                $coincidingEvent->event->name
            );
        } else {
            $outcome = sprintf(
                _('Vespers are Vespers I of \'%1$s\', which ranks higher, whereas the evening Mass is that of \'%2$s\', the day of precept.'),
                $litEvent->name,
                $coincidingEvent->event->name
            );
        }

        // The evening Mass is the vigil's when it has one; otherwise the celebration is left without a vigil
        $eventKeys = [$eveningMass ? $litEvent->event_key . '_vigil' : $litEvent->event_key, $coincidingEvent->key];
        $this->addVigilMessage($litEvent, MessageKind::COINCIDING, '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> '
            . $intro . ' ' . $outcome . ' (' . sprintf(
                '<a href="%s" target="_blank">Notitiae 20 (1984) 603-605</a>',
                'https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/1980/notitiae-20-(1984)/Notitiae-219-1984.pdf'
            ) . ')', $eventKeys);

        if ($leftToTheOrdinary) {
            $this->addVigilMessage($litEvent, MessageKind::COINCIDING, '<span style="padding:3px 6px; font-weight: bold; background-color: #F33;color:#FFF;border-radius:6px;">'
                . _('TO BE DECIDED BY THE ORDINARY') . '</span> ' . sprintf(
                    /**translators: 1: name of the celebration whose evening it is, 2: name of the celebration of the following day, 3: year */
                    _('\'%1$s\' and \'%2$s\', the day after, are both of precept in the year %3$d. No universal norm settles which Mass is celebrated on that evening: this calendar follows the general indications given above, and the local Ordinary indicates the practice to follow in the diocese at the beginning of the year, departing from them if pastoral reasons call for it.'),
                    $coincidingEvent->event->name,
                    $litEvent->name,
                    $this->CalendarParams->Year
                ) . ' (' . sprintf(
                    '<a href="%s" target="_blank">Notitiae 10 (1974) 222-223, n. 4</a>',
                    'https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/1970/notitiae-10-(1974)/Notitiae-093-094-1974.pdf'
                ) . ')', $eventKeys);
        }
    }

    /**
     * The Vigil Mass and Evening Prayer I of the celebrations named by the 2022 decree of the Dicastery stand, whatever
     * coincides with them.
     *
     * @param LiturgicalEvent $litEvent The celebration named by the decree.
     * @param string $litEventGradeLcl The localized grade of the celebration.
     * @param StdClassLiturgicalEvent $coincidingEvent The celebration of the day before.
     * @return void
     */
    private function keepVigilByDecree2022(LiturgicalEvent $litEvent, string $litEventGradeLcl, \stdClass $coincidingEvent): void
    {
        $litEvent->has_vigil_mass              = true;
        $litEvent->has_vesper_i                = true;
        $coincidingEvent->event->has_vesper_ii = false;

        $this->addVigilMessage($litEvent, MessageKind::COINCIDING, '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> ' . sprintf(
            _('The Vigil Mass for the %1$s \'%2$s\' coincides with the %3$s \'%4$s\' in the year %5$d. As per %6$s, the first has precedence, therefore the Vigil Mass is confirmed as are I Vespers.'),
            $litEventGradeLcl,
            $litEvent->name,
            $coincidingEvent->grade_lcl,
            $coincidingEvent->event->name,
            $this->CalendarParams->Year,
            '<a href="https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/2020/notitiae-56-(2020)/Notitiae-597-NS-005-2020.pdf" target="_blank">' . _('Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments') . '</a>'
        ), [$litEvent->event_key . '_vigil', $coincidingEvent->key]);
    }

    /**
     * Given a liturgical event, calculate whether it should have a vigil or not, and eventually create the Vigil Mass liturgical event.
     *
     * If the Vigil falls on a Solemnity, a Feast of the Lord or a Sunday, the evening goes to one day or the other.
     *
     * @param LiturgicalEvent $litEvent The liturgical event object.
     */
    private function calculateVigilMass(LiturgicalEvent $litEvent): void
    {
        //Not only will we create new events, we will also add metadata to existing events
        $VigilDate = clone( $litEvent->date );
        $VigilDate->sub(new \DateInterval('P1D'));
        $litEventGradeLcl = $this->vigilCoincidenceGradeLabel($litEvent->date, $litEvent->grade);

        //conditions for which the liturgical event SHOULD have a vigil
        if (false === ( self::dateIsSunday($litEvent->date) || $litEvent->grade->value >= LitGrade::SOLEMNITY->value )) {
            return;
        }

        //filter out cases in which the liturgical event should NOT have a vigil
        if (false === $this->liturgicalEventCanHaveVigil($litEvent)) {
            $litEvent->has_vigil_mass = false;
            $litEvent->has_vesper_i   = false;
            return;
        }

        $this->createVigilMassFor($litEvent, $VigilDate);
        //if however the Vigil coincides with a day that has an evening of its own, let's make a note of it!
        if ($this->inSolemnities($VigilDate) || $this->inFeastsLord($VigilDate)) {
            $coincidingEvent = $this->celebrationCoincidingWithVigil($litEvent, $VigilDate);
            $this->resolveVigilCoincidence($litEvent, $litEventGradeLcl, $coincidingEvent);
        }
    }

    /**
     * The name of the day of the week, as it labels a Sunday that coincides with another celebration. Latin takes the
     * weekday form from {@see LatinUtils::LATIN_DAYOFTHEWEEK} ("Dominica"), since ICU has no Latin; other languages
     * take it from the date formatter.
     *
     * @param DateTime $date The date to name.
     * @return string
     */
    private function dayOfTheWeekLabel(DateTime $date): string
    {
        if (LitLocale::isLatin($this->CalendarParams->Locale)) {
            return LatinUtils::LATIN_DAYOFTHEWEEK[$date->format('w')];
        }
        return ucfirst($this->dayOfTheWeek->format($date->format('U')) ?: 'N/A');
    }

    /**
     * The localized label of a celebration's grade, as named in the messages about a Vigil Mass that coincides
     * with another Solemnity: the day of the week for a Sunday ranked below a Solemnity ("Dominica" in Latin),
     * otherwise the grade itself, in italics when it is above a Solemnity.
     *
     * @param DateTime $date The date the label is for.
     * @param LitGrade $grade The grade of the celebration.
     * @return string
     */
    private function vigilCoincidenceGradeLabel(DateTime $date, LitGrade $grade): string
    {
        if (self::dateIsSunday($date) && $grade->value < LitGrade::SOLEMNITY->value) {
            //it's a Sunday
            return $this->dayOfTheWeekLabel($date);
        }

        //it's a Feast of the Lord or a Solemnity
        return $grade->value > LitGrade::SOLEMNITY->value
            ? '<i>' . $grade->i18n($this->CalendarParams->Locale, false) . '</i>'
            : $grade->i18n($this->CalendarParams->Locale, false);
    }

    /**
     * The celebration with an evening of its own that falls on the day of the Vigil Mass of a liturgical event:
     * a Solemnity, or else a Feast of the Lord or a Sunday of Ordinary Time or of Christmas Time.
     *
     * @param LiturgicalEvent $litEvent The liturgical event whose Vigil Mass coincides with the celebration.
     * @param DateTime $VigilDate The date of the Vigil Mass.
     * @return StdClassLiturgicalEvent
     */
    private function celebrationCoincidingWithVigil(LiturgicalEvent $litEvent, DateTime $VigilDate): \stdClass
    {
        /** @var StdClassLiturgicalEvent $coincidingEvent */
        $coincidingEvent            = new \stdClass();
        $coincidingEvent->grade_lcl = '';
        $coincidingEvent->key       = $this->solemnityKeyFromDate($VigilDate) ?? $this->feastsLord->getEventKeyByDate($VigilDate);
        if (null === $coincidingEvent->key) {
            throw new \Exception('Could not find the celebration that seems to coincide with the Vigil Mass for ' . $litEvent->event_key);
        }

        $coincidingLitEvent = $this->liturgicalEvents->getEvent($coincidingEvent->key);

        if (null === $coincidingLitEvent) {
            throw new \Exception(
                'Could not find the celebration ' . $coincidingEvent->key . ' that seems to coincide with the Vigil Mass for ' . $litEvent->event_key
            );
        }

        $coincidingEvent->event     = $coincidingLitEvent;
        $coincidingEvent->grade_lcl = $this->vigilCoincidenceGradeLabel($VigilDate, $coincidingEvent->event->grade);
        return $coincidingEvent;
    }

    /**
     * Gives the evening of the day before a celebration either to the celebration, which then has its Vigil Mass and
     * Evening Prayer I, or to the day before, or the evening Mass to one and Evening Prayer to the other.
     *
     * A celebration kept only where it applies takes nothing away from the day before, and gives way to a Solemnity.
     * A Higher Solemnity keeps its
     * evening, unless the day before is itself one that has no Vigil Mass (Holy Week, the Octave of Easter). The
     * celebrations named by the 2022 decree of the Dicastery keep theirs when ranked alike. Otherwise Evening Prayer
     * goes by rank ({@see self::nextDayKeepsEveningPrayer()}) and the evening Mass by precept
     * ({@see self::nextDayHasEveningMass()}).
     *
     * @param LiturgicalEvent $litEvent The liturgical event whose Vigil Mass coincides with the celebration.
     * @param string $litEventGradeLcl The localized grade of the liturgical event.
     * @param StdClassLiturgicalEvent $coincidingEvent The celebration of the day before.
     * @return void
     */
    private function resolveVigilCoincidence(LiturgicalEvent $litEvent, string $litEventGradeLcl, \stdClass $coincidingEvent): void
    {
        if ($litEvent->takesNoPartInPrecedence()) {
            // It yields to a Solemnity; before a Feast of the Lord or a Sunday its Vigil Mass stands beside the other
            // day's evening, which keeps all it has
            if ($coincidingEvent->event->grade->value >= LitGrade::SOLEMNITY->value) {
                $this->yieldVigilKeptOnlyWhereApplicable($litEvent, $litEventGradeLcl, $coincidingEvent);
            }
            return;
        }

        if ($litEvent->grade === LitGrade::HIGHER_SOLEMNITY) {
            if ($this->liturgicalEventCanHaveVigil($coincidingEvent)) {
                // Evening Prayer is the Higher Solemnity's (GNLY n. 61); the Mass goes by precept, so a Sunday keeps
                // it unless the Higher Solemnity has a Vigil Mass of its own (Christmas, the Epiphany since 2002)
                $eveningMass       = $this->nextDayHasEveningMass($litEvent, $coincidingEvent, true);
                $leftToTheOrdinary = self::isDayOfPrecept($litEvent) && self::isDayOfPrecept($coincidingEvent->event);
                $this->giveVigilEvening($litEvent, $litEventGradeLcl, $coincidingEvent, $eveningMass, true, $leftToTheOrdinary);
            }
            return;
        }

        $key           = $litEvent->event_key;
        $rankedAlike   = $litEvent->grade === $coincidingEvent->event->grade
            && $this->isSolemnityLordBVM($key) === $this->isSolemnityLordBVM($coincidingEvent->key);
        $namedByDecree = $this->CalendarParams->Year === 2022 && ( $key === 'SacredHeart' || $key === 'Lent3' || $key === 'Assumption' );
        if ($rankedAlike && $namedByDecree) {
            $this->keepVigilByDecree2022($litEvent, $litEventGradeLcl, $coincidingEvent);
            return;
        }

        $eveningPrayer     = $this->nextDayKeepsEveningPrayer($litEvent, $coincidingEvent);
        $eveningMass       = $this->nextDayHasEveningMass($litEvent, $coincidingEvent, $eveningPrayer);
        $leftToTheOrdinary = self::isDayOfPrecept($litEvent) && self::isDayOfPrecept($coincidingEvent->event);
        $this->giveVigilEvening($litEvent, $litEventGradeLcl, $coincidingEvent, $eveningMass, $eveningPrayer, $leftToTheOrdinary);
    }

    /**
     * The Vigil Mass of a celebration kept only where it applies gives way to the Solemnity it coincides with.
     *
     * @param LiturgicalEvent $litEvent The liturgical event kept only where it applies.
     * @param string $litEventGradeLcl The localized grade of the liturgical event.
     * @param StdClassLiturgicalEvent $coincidingEvent The coinciding Solemnity.
     * @return void
     */
    private function yieldVigilKeptOnlyWhereApplicable(LiturgicalEvent $litEvent, string $litEventGradeLcl, \stdClass $coincidingEvent): void
    {
        // A celebration kept only where it applies takes nothing away from another one:
        // its vigil gives way, and the other Solemnity is left as it is
        $this->liturgicalEvents->removeEvent($litEvent->event_key . '_vigil');
        $litEvent->has_vigil_mass = false;
        $litEvent->has_vesper_i   = false;
        $this->addVigilMessage($litEvent, MessageKind::COINCIDING, '<span style="padding:3px 6px; font-weight: bold; background-color: #FFC;color:Red;border-radius:6px;">IMPORTANT</span> ' . sprintf(
            _('The Vigil Mass for the %1$s \'%2$s\' coincides with the %3$s \'%4$s\' in the year %5$d. This last Solemnity takes precedence, therefore it will maintain Vespers II and an evening Mass, while the first Solemnity will not have a Vigil Mass or Vespers I.'),
            $litEventGradeLcl,
            $litEvent->name,
            $coincidingEvent->grade_lcl,
            $coincidingEvent->event->name,
            $this->CalendarParams->Year
        ), [$litEvent->event_key, $coincidingEvent->key]);
    }

    /**
     * Ambrosian rite only: given a liturgical event, determines whether it should have a
     * first-vespers vigil Mass and, if so, creates it.
     *
     * Unlike the Roman `calculateVigilMass()`, this method does NOT attempt to resolve a
     * coincidence between the newly-created vigil and another Solemnity that might already occupy
     * the vigil date (no `SOLEMNITIES_LORD_BVM` precedence list, no `Year === 2022` decree special
     * case — see {@see self::ambrosianEventCanHaveVigil()}'s docblock for the full rationale).
     * It reuses the Roman `createVigilMassFor()` verbatim for the actual event creation and
     * field-stamping (new `{key}_vigil` event, `is_vigil_mass`/`is_vigil_for` on the vigil,
     * `has_vigil_mass`/`has_vesper_i`/`has_vesper_ii` on the parent, and the readings placeholder
     * copied across), keeping this a thin day-granularity wrapper around the shared mechanism.
     *
     * **PROVISIONAL — flagged for Plan 9 ordo validation**, per
     * {@see self::ambrosianEventCanHaveVigil()}.
     *
     * @param LiturgicalEvent $litEvent The liturgical event object to (potentially) create a vigil for.
     * @return void
     */
    private function calculateAmbrosianVigilMass(LiturgicalEvent $litEvent): void
    {
        if (false === $this->ambrosianEventCanHaveVigil($litEvent)) {
            return;
        }

        $VigilDate = clone( $litEvent->date );
        $VigilDate->sub(new \DateInterval('P1D'));

        $this->createVigilMassFor($litEvent, $VigilDate);
    }

    /**
     * Sorts the liturgical events by date and by liturgical grade, while maintaining their association with their keys.
     *
     * The LiturgicalEventsMap contains an associative array of liturgical event keys to LiturgicalEvent objects.
     * In order to sort by date (and by liturgical grade) while preserving the key association, the LiturgicalEventsMap implements the uasort function.
     */
    public function sortLiturgicalEvents(): void
    {
        $this->liturgicalEvents->sort();
    }

    /**
     * Retrieves all liturgical events from the LiturgicalEventsMap.
     *
     * @return LiturgicalEventsMap<string, LiturgicalEvent> A map of liturgical event keys to their corresponding LiturgicalEvent objects.
     */
    public function getLiturgicalEvents(): LiturgicalEventsMap
    {
        return $this->liturgicalEvents;
    }

    /**
     * Retrieves all solemnities of the Lord and of the Blessed Virgin Mary from the SolemnitiesLordBVMMap.
     *
     * @return SolemnitiesLordBVMMap<string, LiturgicalEvent> A map of solemnity keys to their corresponding LiturgicalEvent objects.
     */
    public function getSolemnitiesLordBVM(): SolemnitiesLordBVMMap
    {
        return $this->solemnitiesLordBVM;
    }

    /**
     * Retrieves the keys of all solemnities of the Lord and the Blessed Virgin Mary.
     *
     * @return string[] An array of keys, each representing a solemnity of the Lord or the BVM in the collection.
     */
    public function getSolemnitiesLordBVMKeys(): array
    {
        return $this->solemnitiesLordBVM->getKeys();
    }

    /**
     * Retrieves all solemnities from the SolemenitiesMap.
     *
     * @return SolemnitiesMap<string, LiturgicalEvent> A map of solemnity keys to their corresponding LiturgicalEvent objects.
     */
    public function getSolemnities(): SolemnitiesMap
    {
        return $this->solemnities;
    }

    /**
     * Retrieves the keys of all solemnities from the SolemnitiesMap.
     *
     * @return string[] An array of keys, each representing a solemnity in the collection.
     */
    public function getSolemnitiesKeys(): array
    {
        return $this->solemnities->getKeys();
    }

    /**
     * Retrieves all feasts of the Lord and of the Blessed Virgin Mary from the FeastsLordBVMMap.
     *
     * @return FeastsLordMap<string, LiturgicalEvent> A map of feast keys to their corresponding LiturgicalEvent objects.
     */
    public function getFeastsLord(): FeastsLordMap
    {
        return $this->feastsLord;
    }

    /**
     * Retrieves the keys of all feasts of the Lord and the Blessed Virgin Mary.
     *
     * @return string[] An array of keys, each representing a feast of the Lord or the BVM in the collection.
     */
    public function getFeastsLordKeys(): array
    {
        return $this->feastsLord->getKeys();
    }

    /**
     * Retrieves all feasts from the FeastsMap.
     *
     * @return FeastsMap<string, LiturgicalEvent> A map of event keys to their corresponding LiturgicalEvent objects, each representing a feast.
     */
    public function getFeasts(): FeastsMap
    {
        return $this->feasts;
    }

    /**
     * Retrieves the keys of all feasts from the FeastsMap.
     *
     * @return string[] An array of keys, each representing a feast in the collection.
     */
    public function getFeastsKeys(): array
    {
        return $this->feasts->getKeys();
    }

    /**
     * Retrieves all memorials from the MemorialsMap.
     *
     * @return MemorialsMap<string, LiturgicalEvent> A map of event keys to their corresponding LiturgicalEvent objects, each representing a memorial.
     */
    public function getMemorials(): MemorialsMap
    {
        return $this->memorials;
    }

    /**
     * Retrieves the keys of all memorials from the MemorialsMap.
     *
     * @return string[] An array of keys, each representing a memorial in the map.
     */

    public function getMemorialsKeys(): array
    {
        return $this->memorials->getKeys();
    }


    /**
     * Retrieves all liturgical events from the collection
     * in a format that can be easily converted to JSON.
     *
     * This method returns a collection of liturgical events or celebrations,
     * each with properties such as event_key, name, date, etc.
     *
     * @return LiturgicalEvent[]
     */
    public function getLiturgicalEventsCollection(): array
    {
        return $this->liturgicalEvents->toCollection();
    }



    /**
     * Given a date, returns the coinciding Sunday solemnity or feast, or the coinciding feast or memorial.
     *
     * If the date is a Sunday, it returns the Sunday solemnity or feast.
     * If the date is a Feast of the Lord or a Solemnity, it returns the Feast of the Lord or Solemnity.
     * If the date is a feast or memorial, it returns the feast or memorial.
     *
     * The returned object contains two properties: 'event' and 'grade'.
     * The 'event' property is the coinciding Sunday solemnity or feast, or the coinciding feast or memorial.
     * The 'grade' property is the grade of the coinciding event, formatted as a string.
     *
     * @param DateTime $currentLitEventDate The date to check for coinciding events.
     * @param string $key The key of the event that seems to coincide with a Sunday, Solemnity or feast.
     * @return \stdClass&object{grade_lcl:string,event:LiturgicalEvent} An object containing the coinciding event and its grade.
     */
    public function determineSundaySolemnityOrFeast(DateTime $currentLitEventDate, string $key): \stdClass
    {
        $coincidingEvent            = new \stdClass();
        $coincidingEvent->grade_lcl = '';
        if (self::dateIsSunday($currentLitEventDate) && $this->inFeastsLord($currentLitEventDate)) {
            //it's a Sunday (which is also considered a Feast of the Lord)
            $liturgicalEvent = $this->feastLordFromDate($currentLitEventDate);
            if (null === $liturgicalEvent) {
                throw new \RuntimeException('No Feast of the Lord found for ' . $currentLitEventDate->format('Y-m-d'));
            }
            $coincidingEvent->event     = $liturgicalEvent;
            $coincidingEvent->grade_lcl = $this->dayOfTheWeekLabel($currentLitEventDate);
        } elseif ($this->hasRankAtLeast($currentLitEventDate, LitGrade::FEAST_LORD)) {
            //it's a Feast of the Lord or a Solemnity (that may or may not fall on a Sunday)
            $liturgicalEvent = $this->solemnityFromDate($currentLitEventDate) ?? $this->feastLordFromDate($currentLitEventDate);
            if (null === $liturgicalEvent) {
                throw new \RuntimeException('No Solemnity or Feast of the Lord found for ' . $currentLitEventDate->format('Y-m-d'));
            }
            $coincidingEvent->event     = $liturgicalEvent;
            $coincidingEvent->grade_lcl = ( $coincidingEvent->event->grade->value > LitGrade::SOLEMNITY->value
                ? '<i>' . $coincidingEvent->event->grade->i18n($this->CalendarParams->Locale, false) . '</i>'
                : $coincidingEvent->event->grade->i18n($this->CalendarParams->Locale, false) );
        } elseif ($this->inFeastsOrMemorials($currentLitEventDate)) {
            $liturgicalEvent = $this->feastOrMemorialFromDate($currentLitEventDate);
            if (null === $liturgicalEvent) {
                throw new \RuntimeException('No Feast or Memorial found for ' . $currentLitEventDate->format('Y-m-d'));
            }
            $coincidingEvent->event     = $liturgicalEvent;
            $coincidingEvent->grade_lcl = $coincidingEvent->event->grade->i18n($this->CalendarParams->Locale, false);
        } else {
            // DEBUG START
            $isSunday = self::dateIsSunday($currentLitEventDate);
            $msg      = 'Is Sunday? ' . ( $isSunday ? 'yes' : 'no' );
            $msg     .= "\n" . print_r($this->getCalEventsFromDate($currentLitEventDate), true);
            throw new \Exception('No liturgical event found for ' . $currentLitEventDate->format('Y-m-d') . ', coinciding event key: ' . $key . ".\n" . $msg);
            // DEBUG END
        }
        /** @var \stdClass&object{grade_lcl:string,event:LiturgicalEvent} $coincidingEvent */
        return $coincidingEvent;
    }

    /**
     * Returns the psalter week number for a given week of Ordinary Time or a seasonal week.
     *
     * The psalter week number is a number from 1 to 4, where 1 is the first week of Ordinary Time,
     * of Advent, of Christmas, of Lent, or of Easter; 2 is the second week, and so on.
     * If the given week number is a multiple of 4, the psalter week is 4.
     * Otherwise, the psalter week is the remainder of the week number divided by 4.
     *
     * @param int $weekOfOrdinaryTimeOrSeason The week number of Ordinary Time or a seasonal week.
     * @return int The psalter week number.
     */
    public static function psalterWeek(int $weekOfOrdinaryTimeOrSeason): int
    {
        return $weekOfOrdinaryTimeOrSeason % 4 === 0 ? 4 : $weekOfOrdinaryTimeOrSeason % 4;
    }


    /**
     * Iterate over all liturgical events and check if the psalter_week property is set.
     * If it is not set, then:
     * - if the liturgical event is a Vigil Mass, check if the corresponding event for which it is a Vigil Mass has a psalter_week property and set the Vigil Mass to the same value.
     * - if the liturgical event is a Commemoration or an Optional Memorial, check if there is a ferial event on the same day with a psalter_week property and set the Commemoration or Optional Memorial to the same value.
     * - otherwise, set the psalter_week property to 0.
     */
    public function calculatePsalterWeek(): void
    {
        //$messages = [];
        foreach ($this->liturgicalEvents as $litEvent) {
            //$messages[] = "Checking entry $litEvent->event_key...";
            if (null === $litEvent->psalter_week) {
                //$messages[] = "***** The {$litEvent->grade_lcl} of {$litEvent->name} does not have a psalter_week property *****";

                if ($litEvent->is_vigil_mass) {
                    // Vigils can inherit the value from the corresponding event for which they are vigils
                    $vigilFor = $litEvent->is_vigil_for;
                    if (null === $vigilFor) {
                        throw new \RuntimeException('No corresponding event found for Vigil Mass ' . $litEvent->event_key);
                    }
                    $eventForWhichIsVigil = $this->liturgicalEvents->getEvent($vigilFor);
                    if (null === $eventForWhichIsVigil) {
                        throw new \RuntimeException('No corresponding event found for Vigil Mass ' . $litEvent->event_key);
                    }
                    if (null !== $eventForWhichIsVigil->psalter_week) {
                        //$messages[] = "The {$eventForWhichIsVigil->grade_lcl} of {$eventForWhichIsVigil->name} for which it is a Vigil Mass DOES have a psalter_week property with value {$eventForWhichIsVigil->psalter_week}";
                        $litEvent->psalter_week = $eventForWhichIsVigil->psalter_week;
                        //$messages[] = "The psalter_week for the {$litEvent->grade_lcl} of {$litEvent->name} was set to {$litEvent->psalter_week}";
                    } else {
                        //$messages[] = "The {$eventForWhichIsVigil->grade_lcl} of {$eventForWhichIsVigil->name} for which it is a Vigil Mass DOES NOT have a psalter_week property, setting both to 0";
                        $litEvent->psalter_week             = 0;
                        $eventForWhichIsVigil->psalter_week = 0;
                    }
                } elseif ($litEvent->grade === LitGrade::COMMEMORATION || $litEvent->grade === LitGrade::MEMORIAL_OPT) {
                    // Commemorations and Optional memorials can inherit the value from a same day event
                    //$messages[] = "^^^^^ The {$litEvent->grade_lcl} of {$litEvent->name} does not have a psalter_week property, checking in ferial events on the same day ^^^^^";
                    $ferialEventSameDay = $this->liturgicalEvents->getSameDayFerialEvent($litEvent->date);
                    //$messages[] = $ferialEventSameDay;
                    if (null !== $ferialEventSameDay && null !== $ferialEventSameDay->psalter_week) {
                        //$messages[] = "Found a ferial event on the same day that has a psalter_week property with value {$ferialEventSameDay[0]->psalter_week}";
                        $litEvent->psalter_week = $ferialEventSameDay->psalter_week;
                    } else {
                        //$messages[] = "No ferial event on the same day that has a psalter_week property, setting value to 0...";
                        $litEvent->psalter_week = 0;
                    }
                    //$messages[] = "The psalter_week property for the {$litEvent->grade_lcl} of {$litEvent->name} was set to {$litEvent->psalter_week}";
                } else {
                    $litEvent->psalter_week = 0;
                    //$messages[] = "The psalter_week value for the {$litEvent->grade_lcl} of {$litEvent->name} was set to 0";
                }
            }
        }
        //die(json_encode($messages));
    }

    /**
     * Removes all liturgical events with a date before the First Sunday of Advent,
     * except for the Vigil Mass for the First Sunday of Advent.
     *
     * This method is used to clear out liturgical events that are not relevant to the
     * current liturgical year, such as liturgical events that occur before the First
     * Sunday of Advent.
     */
    public function purgeDataBeforeAdvent(): void
    {
        $Advent1 = $this->liturgicalEvents->getEvent('Advent1');
        if (null === $Advent1) {
            throw new \InvalidArgumentException('Missing liturgical event: Advent1.');
        }
        foreach ($this->liturgicalEvents as $key => $litEvent) {
            if ($litEvent->date < $Advent1->date) {
                //remove all except the Vigil Mass for the first Sunday of Advent
                if (
                    ( null === $litEvent->is_vigil_mass )
                    ||
                    ( $litEvent->is_vigil_mass && $litEvent->is_vigil_for !== 'Advent1' )
                ) {
                    $this->liturgicalEvents->removeEvent($key);
                    $this->solemnitiesLordBVM->removeEvent($key);
                    $this->solemnities->removeEvent($key);
                    $this->feastsLord->removeEvent($key);
                    $this->feasts->removeEvent($key);
                    $this->memorials->removeEvent($key);
                    $this->sundaysEaster->removeEvent($key);
                    $this->sundaysLent->removeEvent($key);
                    $this->sundaysOrdinary->removeEvent($key);
                    $this->weekdaysEaster->removeEvent($key);
                    $this->weekdaysChristmas->removeEvent($key);
                    $this->weekdaysEpiphany->removeEvent($key);
                    $this->weekdaysOrdinary->removeEvent($key);
                    // No need to remove anything related to Advent.
                }
            }
        }

        // The suppressed and reinstated celebrations are cropped by their own dates, not by the keys of the
        // celebrations removed above: a record inside the liturgical year stays, even when its key is also used
        // outside it, and a record outside it never reaches the merge, where it could overwrite one inside it
        $this->cropSuppressedAndReinstatedEvents(static fn (DateTime $date): bool => $date < $Advent1->date);
    }

    /**
     * Removes all liturgical events with a date after the First Sunday of Advent,
     * including the Vigil Mass for the first Sunday of Advent, and the First
     * Sunday of Advent itself.
     *
     * This method is used to clear out liturgical events that are not relevant to the
     * current liturgical year, such as liturgical events that occur on or after the First
     * Sunday of Advent.
     */
    public function purgeDataAdventChristmas(): void
    {
        $Advent1 = $this->liturgicalEvents->getEvent('Advent1');
        if (null === $Advent1) {
            throw new \InvalidArgumentException('Missing liturgical event: Advent1.');
        }
        foreach ($this->liturgicalEvents as $key => $litEvent) {
            if ($litEvent->date > $Advent1->date) {
                $this->liturgicalEvents->removeEvent($key);
                // make sure it isn't still contained in another collection
                $this->solemnitiesLordBVM->removeEvent($key);
                $this->solemnities->removeEvent($key);
                $this->feastsLord->removeEvent($key);
                $this->feasts->removeEvent($key);
                $this->memorials->removeEvent($key);
                $this->sundaysAdvent->removeEvent($key);
                $this->sundaysOrdinary->removeEvent($key);
                $this->weekdaysAdventBeforeDec17->removeEvent($key);
                $this->weekdaysAdventAfterDec17->removeEvent($key);
                $this->weekdaysChristmas->removeEvent($key);
                $this->weekdaysOrdinary->removeEvent($key);
                // No need to remove anything related to Lent or Easter.
            }
            // also remove the Vigil Mass for the first Sunday of Advent
            // unfortunately we cannot keep it, because it would have the same key as for the other calendar year
            if (
                null !== $litEvent->is_vigil_mass
                && $litEvent->is_vigil_mass
                && $litEvent->is_vigil_for === 'Advent1'
            ) {
                $this->liturgicalEvents->removeEvent($key);
            }
        }
        //lastly remove First Sunday of Advent
        $this->liturgicalEvents->removeEvent('Advent1');
        $this->sundaysAdvent->removeEvent('Advent1');
        $this->solemnities->removeEvent('Advent1');

        // The suppressed and reinstated celebrations are cropped by their own dates (see purgeDataBeforeAdvent()):
        // from the First Sunday of Advent on, they belong to the next liturgical year
        $this->cropSuppressedAndReinstatedEvents(static fn (DateTime $date): bool => $date >= $Advent1->date);
    }

    /**
     * Removes from the suppressed and reinstated celebrations every record whose own date falls outside the
     * liturgical year being kept, as the given predicate decides.
     *
     * @param \Closure(DateTime): bool $isOutside Whether a record's date lies outside the liturgical year being kept.
     * @return void
     */
    private function cropSuppressedAndReinstatedEvents(\Closure $isOutside): void
    {
        foreach ([$this->suppressedEvents, $this->reinstatedEvents] as $map) {
            foreach ($map->getEvents() as $key => $litEvent) {
                if ($isOutside($litEvent->date)) {
                    $map->removeEvent($key);
                }
            }
        }
    }

    /**
     * Merges the current LiturgicalEventCollection with another LiturgicalEventCollection.
     *
     * This method merges the given collection into the current one by combining their respective
     * internal maps of liturgical events, solemnities, feasts, memorials, weekdays of Advent,
     * Christmas and Lent, weekdays of Epiphany, solemnities of Lord and BVM,
     * Sundays of Advent, Lent, and Easter.
     *
     * For the main liturgicalEvents map, this uses mergeCollections() to preserve events with
     * the same event_key but different dates (e.g., St. Andrew Apostle on Nov 30 appearing
     * twice when a liturgical year spans two civil years).
     *
     * @param LiturgicalEventCollection $litEvents The LiturgicalEventCollection to merge with the current one.
     * @return void
     */
    public function merge(LiturgicalEventCollection $litEvents): void
    {
        $this->solemnitiesLordBVM->merge($litEvents->solemnitiesLordBVM);
        $this->solemnities->merge($litEvents->solemnities);
        $this->feastsLord->merge($litEvents->feastsLord);
        $this->feasts->merge($litEvents->feasts);
        $this->memorials->merge($litEvents->memorials);
        $this->sundaysAdvent->merge($litEvents->sundaysAdvent);
        $this->sundaysLent->merge($litEvents->sundaysLent);
        $this->sundaysEaster->merge($litEvents->sundaysEaster);
        $this->sundaysOrdinary->merge($litEvents->sundaysOrdinary);
        $this->weekdaysAdventBeforeDec17->merge($litEvents->weekdaysAdventBeforeDec17);
        $this->weekdaysAdventAfterDec17->merge($litEvents->weekdaysAdventAfterDec17);
        $this->weekdaysChristmas->merge($litEvents->weekdaysChristmas);
        $this->weekdaysLent->merge($litEvents->weekdaysLent);
        $this->weekdaysEpiphany->merge($litEvents->weekdaysEpiphany);
        $this->weekdaysOrdinary->merge($litEvents->weekdaysOrdinary);
        // Use mergeCollections() to preserve duplicate event_keys with different dates
        $this->liturgicalEvents->mergeCollections($litEvents->liturgicalEvents);
        $this->suppressedEvents->merge($litEvents->suppressedEvents);
        $this->reinstatedEvents->merge($litEvents->reinstatedEvents);
        $this->namedKeys += $litEvents->namedKeys;
    }

    /**
     * Whether {@see self::setProperty()} was asked to set the name of the celebration with this key, even to the name it
     * already had (#1309).
     */
    public function nameWasSet(string $key): bool
    {
        return isset($this->namedKeys[$key]);
    }
}
