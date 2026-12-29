<?php

namespace LiturgicalCalendar\Api\Models;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\AdLibitumColorCondition;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitMassVariousNeeds;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;

final class PropriumDeSanctisEvent extends AbstractJsonSrcData
{
    private const REQUIRED_PROPS = [
        'event_key',
        'day',
        'month',
        'color',
        'common',
        'grade'
    ];

    public readonly string $event_key;
    public readonly int $day;
    public readonly int $month;
    /**
     * The liturgical colours licit for this celebration.
     *
     * `private(set)` rather than `readonly` because {@see self::resolveAdLibitumColors()}
     * may append an *ad libitum* colour once the date is known (issue #781). Every other
     * writer is outside the class and unaffected.
     *
     * @var LitColor[] $color
     */
    public private(set) array $color;
    /** @var LitCommons|LitMassVariousNeeds[] $common */
    public readonly LitCommons|array $common;
    public private(set) LitGrade $grade;
    public readonly ?string $grade_display;
    public readonly LitEventType $type;
    public readonly string $calendar;
    public private(set) DateTime $date;
    public private(set) string $name;
    public private(set) string $decree;
    public private(set) int $since_year;
    /** The first year the celebration is no longer kept (exclusive), for a row a later layer replaces (#1331). */
    public private(set) int $until_year;
    /**
     * Whether the event is "of the Lord" (dominical), if applicable to the source data.
     * Absent/null for source data that does not classify dominical events (e.g. the Roman proprium).
     */
    public readonly ?bool $is_dominical;
    /**
     * Whether the event is a celebration of the Blessed Virgin Mary, if applicable to the source data.
     * Absent/null for source data that does not classify BVM celebrations (e.g. the Roman propriums).
     */
    public readonly ?bool $is_bvm;
    /**
     * Colours admitted *ad libitum*, each gated by a named condition evaluated against the
     * computed date (issue #781). Empty for every event whose colours are unconditional.
     *
     * @var AdLibitumColor[]
     */
    public readonly array $color_ad_libitum;

    /**
     * Constructor for the PropriumDeSanctisEvent class.
     *
     * @param string $event_key The key identifying the event.
     * @param int $day The day of the month when the event occurs.
     * @param int $month The month when the event occurs.
     * @param LitColor[] $color An array of liturgical colors associated with the event.
     * @param LitCommons|LitMassVariousNeeds[] $common The liturgical common for the event.
     * @param LitGrade $grade The liturgical grade of the event.
     * @param LitEventType $type The type of the event, with a default value of LitEventType::FIXED.
     * @param string $calendar The calendar for the event, with a default value of 'GENERAL ROMAN'.
     * @param bool|null $is_dominical Whether the event is "of the Lord" (dominical), if applicable.
     * @param bool|null $is_bvm Whether the event is a celebration of the Blessed Virgin Mary, if applicable.
     * @param AdLibitumColor[] $color_ad_libitum Colours admitted ad libitum, gated by a date-dependent condition.
     */
    public function __construct(
        string $event_key,
        int $day,
        int $month,
        array $color,
        LitCommons|array $common,
        LitGrade $grade,
        ?string $grade_display,
        LitEventType $type = LitEventType::FIXED,
        string $calendar = 'GENERAL ROMAN',
        ?bool $is_dominical = null,
        ?bool $is_bvm = null,
        array $color_ad_libitum = []
    ) {
        $this->event_key        = $event_key;
        $this->day              = $day;
        $this->month            = $month;
        $this->color            = $color;
        $this->common           = $common;
        $this->grade            = $grade;
        $this->grade_display    = $grade_display;
        $this->type             = $type;
        $this->calendar         = $calendar;
        $this->is_dominical     = $is_dominical;
        $this->is_bvm           = $is_bvm;
        $this->color_ad_libitum = $color_ad_libitum;
    }

    /**
     * Appends every *ad libitum* colour whose condition holds for this event's date.
     *
     * Must be called after {@see self::setDate()}: the conditions are date-dependent, which
     * is the whole reason they cannot be expressed as extra entries in `color` in the source
     * data. Idempotent — a colour already present is not appended twice.
     *
     * The proper colour(s) keep their leading position and the *ad libitum* one is appended,
     * so `color[0]` remains the colour proper to the celebration.
     */
    public function resolveAdLibitumColors(): void
    {
        foreach ($this->color_ad_libitum as $adLibitumColor) {
            if (
                $adLibitumColor->when->isSatisfiedBy($this->date)
                && false === in_array($adLibitumColor->color, $this->color, true)
            ) {
                $this->color = [...$this->color, $adLibitumColor->color];
            }
        }
    }

    /**
     * Sets the name of the PropriumDeSanctisEvent.
     *
     * @param string $name The name to set for the event.
     */
    public function setName(string $name): void
    {
        $this->name = $name;
    }

    /**
     * Sets the liturgical grade of the PropriumDeSanctisEvent.
     *
     * @param LitGrade $grade The new grade to set for the event.
     * @return void
     */
    public function setGrade(LitGrade $grade): void
    {
        $this->grade = $grade;
    }

    /**
     * Sets the date for the PropriumDeSanctisEvent.
     *
     * @param DateTime $date The date to set for the event.
     * @return void
     */
    public function setDate(DateTime $date): void
    {
        $this->date = $date;
    }

    /**
     * Sets the decree that introduced the PropriumDeSanctisEvent in the calendar,
     * or modified it in some way.
     *
     * @param string $decree The decree that introduced or modified the event.
     * @return void
     */
    public function setDecree(string $decree): void
    {
        $this->decree = $decree;
    }

    /**
     * Sets the year since which the PropriumDeSanctisEvent has been applicable or modified.
     *
     * Usually would be the year the Missal was published.
     *
     * @param int $since_year The year to set as the starting point for the event's applicability.
     * @return void
     */
    public function setSinceYear(int $since_year): void
    {
        $this->since_year = $since_year;
    }

    /**
     * Sets the first year the PropriumDeSanctisEvent is no longer kept (exclusive).
     *
     * @param int $until_year The year from which the row no longer applies.
     * @return void
     */
    public function setUntilYear(int $until_year): void
    {
        $this->until_year = $until_year;
    }

    /**
     * Whether the celebration is kept in the given year: always, unless its row gives a `since_year`, as a row a
     * reprint of a national Missal added does, from the year the celebration was inserted (#1306), or an `until_year`
     * (exclusive), as a row a later layer replaces does (#1331).
     */
    public function appliesTo(int $year): bool
    {
        return ( false === isset($this->since_year) || $year >= $this->since_year )
            && ( false === isset($this->until_year) || $year < $this->until_year );
    }

    /**
     * Creates an instance of PropriumDeSanctisEvent from an associative array.
     *
     * The array should have the following keys:
     * - event_key (string): The key of the event
     * - day (int): The day of the event
     * - month (int): The month of the event
     * - color (string[]): The liturgical color(s) of the event, as an array of strings
     * - common (string[]): The liturgical common of the event, as an array of strings
     * - grade (int): The liturgical grade of the event
     *
     * @param array{event_key:string,day:int,month:int,color:string[],common:string[],grade:int,grade_display?:string|null,type?:string|null,calendar?:string|null,is_dominical?:bool|null,is_bvm?:bool|null,since_year?:int,until_year?:int} $data
     * @return static
     */
    protected static function fromArrayInternal(array $data): static
    {
        static::validateRequiredKeys($data, static::REQUIRED_PROPS);

        $litCommons = LitCommons::create($data['common']) ?? array_values(array_map(
            function (string $value): LitMassVariousNeeds {
                return LitMassVariousNeeds::from($value);
            },
            $data['common']
        ));

        $is_dominical = null;
        if (array_key_exists('is_dominical', $data) && is_bool($data['is_dominical'])) {
            $is_dominical = $data['is_dominical'];
        }

        $is_bvm = null;
        if (array_key_exists('is_bvm', $data) && is_bool($data['is_bvm'])) {
            $is_bvm = $data['is_bvm'];
        }

        $color_ad_libitum = [];
        if (array_key_exists('color_ad_libitum', $data) && is_array($data['color_ad_libitum'])) {
            foreach ($data['color_ad_libitum'] as $adLibitumColor) {
                if (false === is_array($adLibitumColor) || false === is_string($adLibitumColor['color'] ?? null) || false === is_string($adLibitumColor['when'] ?? null)) {
                    throw new \InvalidArgumentException('Each `color_ad_libitum` entry must be an object with string `color` and `when` properties.');
                }
                $color_ad_libitum[] = new AdLibitumColor(
                    LitColor::from($adLibitumColor['color']),
                    AdLibitumColorCondition::from($adLibitumColor['when'])
                );
            }
        }

        $event = new static(
            $data['event_key'],
            $data['day'],
            $data['month'],
            array_values(array_map(
                function (string $color): LitColor {
                    return LitColor::from($color);
                },
                $data['color']
            )),
            $litCommons,
            LitGrade::from($data['grade']),
            isset($data['grade_display']) ? $data['grade_display'] : null,
            isset($data['type']) ? LitEventType::from($data['type']) : LitEventType::FIXED,
            isset($data['calendar']) ? $data['calendar'] : 'GENERAL ROMAN',
            $is_dominical,
            $is_bvm,
            $color_ad_libitum
        );
        if (isset($data['since_year'])) {
            $event->setSinceYear($data['since_year']);
        }
        if (isset($data['until_year'])) {
            $event->setUntilYear($data['until_year']);
        }
        return $event;
    }

    /**
     * Creates an instance of the class from a stdClass object.
     *
     * The stdClass object must have the following properties:
     * - event_key (string): The event key.
     * - day (int): The day of the event.
     * - month (int): The month of the event.
     * - color (array): The liturgical colors for the event.
     * - common (array): The liturgical common for the event.
     * - grade (int): The liturgical grade of the event.
     * - grade_display (string): The liturgical grade display of the event.
     *
     * `grade_display`, `type` and `calendar` are read through `isset()` and so may be absent, but
     * they are spelled required-nullable here rather than optional: PHPStan widens an optional
     * property of an object shape to `mixed`, which would cost the value types at every use.
     *
     * @param \stdClass&object{event_key:string,day:int,month:int,color:string[],common:string[],grade:int,grade_display:?string,type:?string,calendar:?string,is_dominical?:bool|null,is_bvm?:bool|null,since_year?:int,until_year?:int} $data The stdClass object or array containing event data.
     * @return static The newly created instance(s).
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        static::validateRequiredProps($data, static::REQUIRED_PROPS);

        $litCommons = LitCommons::create($data->common) ?? array_values(array_map(
            function (string $value): LitMassVariousNeeds {
                return LitMassVariousNeeds::from($value);
            },
            $data->common
        ));

        $is_dominical = null;
        if (property_exists($data, 'is_dominical') && is_bool($data->is_dominical)) {
            $is_dominical = $data->is_dominical;
        }

        $is_bvm = null;
        if (property_exists($data, 'is_bvm') && is_bool($data->is_bvm)) {
            $is_bvm = $data->is_bvm;
        }

        $color_ad_libitum = [];
        if (property_exists($data, 'color_ad_libitum') && is_array($data->color_ad_libitum)) {
            foreach ($data->color_ad_libitum as $adLibitumColor) {
                if (false === $adLibitumColor instanceof \stdClass || false === is_string($adLibitumColor->color ?? null) || false === is_string($adLibitumColor->when ?? null)) {
                    throw new \InvalidArgumentException('Each `color_ad_libitum` entry must be an object with string `color` and `when` properties.');
                }
                $color_ad_libitum[] = new AdLibitumColor(
                    LitColor::from($adLibitumColor->color),
                    AdLibitumColorCondition::from($adLibitumColor->when)
                );
            }
        }

        $event = new static(
            $data->event_key,
            $data->day,
            $data->month,
            array_values(array_map(
                function (string $color): LitColor {
                    return LitColor::from($color);
                },
                $data->color
            )),
            $litCommons,
            LitGrade::from($data->grade),
            isset($data->grade_display) ? $data->grade_display : null,
            isset($data->type) ? LitEventType::from($data->type) : LitEventType::FIXED,
            isset($data->calendar) ? $data->calendar : 'GENERAL ROMAN',
            $is_dominical,
            $is_bvm,
            $color_ad_libitum
        );
        if (isset($data->since_year)) {
            $event->setSinceYear($data->since_year);
        }
        if (isset($data->until_year)) {
            $event->setUntilYear($data->until_year);
        }
        return $event;
    }
}
