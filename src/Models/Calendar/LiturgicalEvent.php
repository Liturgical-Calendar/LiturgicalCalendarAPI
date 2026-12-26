<?php

namespace LiturgicalCalendar\Api\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitSeason;
use LiturgicalCalendar\Api\Enum\LitMassVariousNeeds;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\LatinUtils;
use LiturgicalCalendar\Api\Models\DerivesLiturgicalFieldsTrait;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsAbstract;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsChristmas;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsCommons;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsFestiveWithVigil;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsMultipleSchemas;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsWithEvening;
use LiturgicalCalendar\Api\Models\PropriumDeSanctisEvent;
use LiturgicalCalendar\Api\Models\PropriumDeTemporeEvent;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemCreateNewMobile;

final class LiturgicalEvent implements \JsonSerializable
{
    /**
     * `$color_lcl`, `$grade_lcl`, `$grade_abbr` and `$common_lcl` — the fields derived from
     * `$color`, `$grade` and `$common` — together with `$locale` and the one implementation of
     * each derivation, shared with the `/events` catalog model so the two endpoints cannot
     * describe the same event differently (#872).
     */
    use DerivesLiturgicalFieldsTrait;

    public int $event_idx;

    /** The following properties are generally passed in the constructor */
    public string $event_key;
    public string $name;
    public DateTime $date;
    /** @var LitColor[] */
    public array $color = [];
    public LitEventType $type;
    public LitGrade $grade;
    public ?string $grade_display;
    /** @var LitCommons|LitMassVariousNeeds[] */
    public LitCommons|array $common;  //["Proper"] or one or more Commons
    public private(set) ReadingsAbstract|ReadingsMultipleSchemas|ReadingsChristmas|ReadingsWithEvening|ReadingsFestiveWithVigil|ReadingsCommons $readings;

    /** The following properties are set externally, but may be optional and therefore may remain null */
    public ?int $psalter_week    = null;
    public ?bool $is_vigil_mass  = null;
    public ?bool $has_vigil_mass = null;
    public ?bool $is_dominical   = null;
    public ?bool $is_aliturgical = null;
    /**
     * Whether the event is a celebration of the Blessed Virgin Mary.
     *
     * Carried over from source data that classifies it (the Ambrosian proprium de tempore and
     * the Ambrosian comune sanctorale); `null` — meaning "the source does not classify this" —
     * everywhere else, including all Roman-rite data.
     *
     * This is an INTERNAL precedence-classification input, read only by
     * {@see \LiturgicalCalendar\Api\Models\Calendar\Precedence\AmbrosianLiturgicalDayRank::rankOf()}
     * to rank a memorial of the BVM above a memorial of a saint within the comune memorial tier.
     * It is deliberately NOT emitted by {@see self::jsonSerialize()} (and therefore absent from
     * `LitCal.json`): the flag tracks the source data's `common: ["Blessed Virgin Mary"]` marker,
     * which does not cover every Marian celebration (the Assumption and the Annunciation, for
     * instance, carry `common: ["Proper"]`), so publishing it as an API property would advertise
     * a "this is/is not a Marian celebration" claim the data does not actually support.
     */
    public ?bool $is_bvm                 = null;
    public ?bool $is_proper              = null;
    public ?bool $has_vesper_i           = null;
    public ?bool $has_vesper_ii          = null;
    public ?string $is_vigil_for         = null;
    public ?string $liturgical_year      = null;
    public ?LitSeason $liturgical_season = null;
    public bool $holy_day_of_obligation  = false;

    /**
     * Whether the celebration is kept only in the churches it concerns, such as the anniversary of the dedication of
     * churches whose date is unknown, or an observance offered beside the celebration of the day, such as the Mass of a
     * civic holiday (Thanksgiving Day, Remembrance Day): it is shown in the calendar, but takes no part in precedence, so
     * {@see LiturgicalEventCollection::addLiturgicalEvent()} files it in no ranked, Sunday or weekday bag.
     * Serialized only when true.
     */
    public bool $only_where_applicable = false;

    /**
     * Curator notes (#1270): where the name departs from the national Missal edition in use, what it follows instead.
     * Serialized only when there is one.
     *
     * @var list<EventNote>
     */
    private array $notes = [];

    /**
     * Whether the celebration is one member diocese's, in the calendar of a group of dioceses: it is shown beside the
     * national calendar, labelled, and like a celebration kept only where it applies it takes no part in precedence
     * ({@see self::takesNoPartInPrecedence()}), so it neither displaces a national celebration nor a Vigil Mass, nor
     * keeps another member's celebration out. Set before the event is added to the collection; never serialized.
     */
    public bool $beside_group_member = false;

    /** The event's readings page on a bishops' conference site (#1074), set by CalendarHandler; null when no source covers the event. */
    public ?string $readings_source_url = null;

    private static \IntlDateFormatter $dayOfTheWeekShort;
    private static \IntlDateFormatter $dayOfTheWeekLong;
    private static \IntlDateFormatter $monthShort;
    private static \IntlDateFormatter $monthLong;
    private static int $internal_index = 0;

    /**
     * @param string $name
     * @param DateTime $date
     * @param LitColor|LitColor[] $color
     * @param LitEventType $type
     * @param LitGrade $grade
     * @param LitCommons|LitCommon|LitCommon[]|LitMassVariousNeeds|LitMassVariousNeeds[] $common
     * @param string|null $displayGrade
     */
    public function __construct(
        string $name,
        DateTime $date,
        LitColor|array $color = LitColor::GREEN,
        LitEventType $type = LitEventType::FIXED,
        LitGrade $grade = LitGrade::WEEKDAY,
        LitCommons|LitCommon|LitMassVariousNeeds|array $common = LitCommon::NONE,
        ?string $displayGrade = null
    ) {
        $litMassVariousNeedsArray = false;
        if (is_array($common)) {
            if (count($common) === 0) {
                $litMassVariousNeedsArray = false;
            } else {
                // get_debug_type(), not gettype(): every enum case is an 'object' to gettype(), so a
                // LitCommon mixed into a LitMassVariousNeeds array would otherwise pass as coherent.
                $uniqueValueTypes = array_values(array_unique(array_map('get_debug_type', $common)));
                if (count($uniqueValueTypes) > 1) {
                    throw new \InvalidArgumentException(
                        'Incoherent liturgical common value types provided to create LiturgicalEvent: found multiple types ' . implode(', ', $uniqueValueTypes)
                    );
                }
                $litMassVariousNeedsArray = $common[0] instanceof LitMassVariousNeeds;
            }
        }

        $this->event_idx = self::$internal_index++;
        $this->name      = $name;
        $this->date      = $date; //DateTime object
        $this->color     = is_array($color) ? $color : [$color];
        $this->type      = $type;
        $this->grade     = $grade;

        // Assigned raw: an explicit display override is not derivable from the grade. deriveAllFields()
        // below applies the one rule that IS grade-coupled, clearing it for a HIGHER_SOLEMNITY.
        $this->grade_display = $displayGrade;

        $commons = $common instanceof LitCommons || $common instanceof LitMassVariousNeeds || $litMassVariousNeedsArray
                    ? $common
                    : ( is_array($common) ? LitCommons::create($common) : LitCommons::create([$common]) );
        if ($commons instanceof LitCommons) {
            $this->common = $commons;
        } elseif ($commons instanceof LitMassVariousNeeds) {
            $this->common = [$commons];
        } elseif ($litMassVariousNeedsArray && is_array($commons)) {
            // The coherence check above guarantees every element is a LitMassVariousNeeds; the filter
            // keeps them all, and states that guarantee in a form the type checker can follow.
            $this->common = array_values(array_filter($commons, static fn ($c): bool => $c instanceof LitMassVariousNeeds));
        } else {
            // Defensive: LitCommons::create() only returns null for a LitMassVariousNeeds array,
            // which the branch above already caught, so this is unreachable for the declared types.
            /** @var LitCommons $commons */
            $commons      = LitCommons::create([LitCommon::NONE]);
            $this->common = $commons;
        }

        // Derive color_lcl / grade_lcl / grade_abbr / grade_display / common_lcl from the properties
        // just assigned. The same call re-runs after any later write to one of them, so a constructed
        // event and a mutated one describe themselves identically.
        $this->deriveAllFields();
    }

    /**
     * A copy of this event under another key and name, with an index of its own: everything else, readings, cycle,
     * season and psalter week included, is this event's.
     */
    public function copyAs(string $eventKey, string $name): self
    {
        $copy            = clone $this;
        $copy->event_idx = self::$internal_index++;
        $copy->event_key = $eventKey;
        $copy->name      = $name;
        $copy->date      = clone $this->date;

        return $copy;
    }

    /**
     * The index the next event will take. With {@see self::restoreIndex()}, a calendar calculated only to be compared
     * with another (a member of a group of dioceses) gives back the indexes it used, so that the indexes of the calendar
     * served stay a sequence from 0.
     */
    public static function indexCheckpoint(): int
    {
        return self::$internal_index;
    }

    /**
     * Gives back the indexes taken since {@see self::indexCheckpoint()}. The events created since must not be served.
     */
    public static function restoreIndex(int $checkpoint): void
    {
        self::$internal_index = $checkpoint;
    }

    /**
     * Sets the readings for this liturgical event.
     *
     * @param ReadingsAbstract|ReadingsMultipleSchemas|ReadingsChristmas|ReadingsWithEvening|ReadingsFestiveWithVigil|ReadingsCommons $readings The readings for this liturgical event.
     * @return void
     */
    public function setReadings(ReadingsAbstract|ReadingsMultipleSchemas|ReadingsChristmas|ReadingsWithEvening|ReadingsFestiveWithVigil|ReadingsCommons $readings): void
    {
        $this->readings = $readings;
    }

    /**
     * Whether the celebration stays out of the rank of its day and of every precedence check: one kept only where it
     * applies, or a member diocese's in the calendar of a group of dioceses.
     */
    public function takesNoPartInPrecedence(): bool
    {
        return $this->only_where_applicable || $this->beside_group_member;
    }

    /**
     * {@inheritDoc}
     *
     * Finalizes the output of the liturgical event for serialization as a JSON string.
     * Returns an associative array with the following keys:
     * - event_key: a unique key for the liturgical event
     * - event_idx: the index of the event in the array of liturgical events
     * - name: the name of the liturgical event
     * - date: an RFC 3339 (ISO 8601) formatted date string representing the date of the liturgical event
     * - color: the liturgical color of the liturgical event
     * - color_lcl: the color of the liturgical event, translated according to the current locale
     * - type: the type of the liturgical event (mobile or fixed)
     * - grade: the grade of the liturgical event (0=weekday, 1=commemoration, 2=optional memorial, 3=memorial, 4=feast, 5=feast of the Lord, 6=solemnity, 7=higher solemnity)
     * - grade_lcl: the grade of the liturgical event, translated according to the current locale
     * - grade_abbr: the abbreviated grade of the liturgical event, translated according to the current locale
     * - grade_display: a nullable string which, when not null, takes precedence over `grade_lcl` or `grade_abbr` for how the liturgical grade should be displayed
     * - common: an array of common prayers associated with the liturgical event
     * - common_lcl: an array of common prayers associated with the liturgical event, translated according to the current locale
     * - day_of_the_week_iso8601: the day of the week of the liturgical event, in the ISO 8601 format (1 for Monday, 7 for Sunday)
     * - month: the month of the liturgical event, in the ISO 8601 format (1 for January, 12 for December)
     * - day: the day of the month of the liturgical event
     * - year: the year of the liturgical event
     * - month_short: the short month name for the liturgical event, translated according to the current locale
     * - month_long: the long month name for the liturgical event, translated according to the current locale
     * - day_of_the_week_short: the short day of the week name for the liturgical event, translated according to the current locale
     * - day_of_the_week_long: the long day of the week name for the liturgical event, translated according to the current locale
     * - readings: the lectionary readings associated with the liturgical event
     * - readings_source_url: the event's readings page on the USCCB or CEI website, if applicable
     * - liturgical_year: the liturgical year of the liturgical event, if applicable
     * - is_vigil_mass: a boolean indicating whether the liturgical event is a vigil mass, if applicable
     * - is_dominical: a boolean indicating whether the liturgical event is "of the Lord" (dominical), if applicable
     * - is_aliturgical: a boolean indicating whether the liturgical event is aliturgical (no Mass celebrated), if applicable
     * - is_proper: a boolean indicating whether the liturgical event is proper to a particular calendar
     *   (as opposed to "comune", i.e. taken from the General Calendar), if applicable
     * - is_vigil_for: the liturgical event that the current liturgical event is a vigil for, if applicable
     * - has_vigil_mass: a boolean indicating whether the liturgical event has a vigil mass, if applicable
     * - has_vesper_i: a boolean indicating whether the liturgical event has a first vespers, if applicable
     * - has_vesper_ii: a boolean indicating whether the liturgical event has a second vespers, if applicable
     * - psalter_week: the psalter week of the liturgical event, if applicable
     * - liturgical_season: the liturgical season of the liturgical event, if applicable
     * - liturgical_season_lcl: the liturgical season of the liturgical event, translated according to the current locale
     * - holy_day_of_obligation: a boolean value of true indicating that the liturgical event is a holy day of obligation, if applicable
     * - only_where_applicable: a boolean value of true indicating that the celebration is kept only in the churches it concerns, if applicable
     *
     * @return array{
     *      event_key: string,
     *      event_idx: int,
     *      name: string,
     *      date: string,
     *      color: array<'green'|'rose'|'purple'|'red'|'white'|'morello'|'black'>,
     *      color_lcl: string[],
     *      type: 'fixed'|'mobile',
     *      grade: -1|0|1|2|3|4|5|6|7,
     *      grade_lcl: string,
     *      grade_abbr: string,
     *      grade_display: ?string,
     *      common: string[],
     *      common_lcl: string,
     *      day_of_the_week_iso8601: int,
     *      month: int,
     *      day: int,
     *      year: int,
     *      month_short: string|false,
     *      month_long: string|false,
     *      day_of_the_week_short: string|false,
     *      day_of_the_week_long: string|false,
     *      readings_source_url?: string,
     *      liturgical_year?: ?string,
     *      is_vigil_mass?: ?bool,
     *      is_dominical?: ?bool,
     *      is_aliturgical?: ?bool,
     *      is_proper?: ?bool,
     *      is_vigil_for?: ?string,
     *      has_vigil_mass?: ?bool,
     *      has_vesper_i?: ?bool,
     *      has_vesper_ii?: ?bool,
     *      psalter_week?: ?int,
     *      liturgical_season?: ?string,
     *      liturgical_season_lcl?: string,
     *      holy_day_of_obligation?: bool,
     *      only_where_applicable?: true
     * }
     */
    public function jsonSerialize(): array
    {
        if (false === isset($this->readings)) {
            throw new ValidationException('Readings not set for liturgical event `' . $this->name . '` with event_key: ' . $this->event_key);
        }
        $dateLabels = $this->localizedDateLabels();
        $returnArr  = [
            'event_key'               => $this->event_key,
            'event_idx'               => $this->event_idx,
            'name'                    => $this->name,
            'color'                   => array_map(fn ($color) => $color->value, $this->color),
            'color_lcl'               => $this->color_lcl,
            'grade'                   => $this->grade->value,
            'grade_lcl'               => $this->grade_lcl,
            'grade_abbr'              => $this->grade_abbr,
            'grade_display'           => $this->grade_display,
            'common'                  => $this->common instanceof LitCommons
                                            ? $this->common->jsonSerialize()
                                            : array_map(fn (LitMassVariousNeeds $litMassVariousNeeds) => $litMassVariousNeeds->value, $this->common),
            'common_lcl'              => $this->common_lcl,
            'type'                    => $this->type->value,
            //'timestamp'               => (int) $this->date->format('U'),        // PHP timestamp (seconds since the Unix Epoch)
            //'timestamp_ms'            => (int) $this->date->format('U') * 1000, // JavaScript timestamp (milliseconds since the Unix Epoch)
            'date'                    => $this->date->format('c'),                // serialize the DateTime object as an ISO-8601 (RFC 3339) date string
            'year'                    => (int) $this->date->format('Y'),
            'month'                   => (int) $this->date->format('n'), // 1 for January, 12 for December
            'month_short'             => $dateLabels['month_short'],
            'month_long'              => $dateLabels['month_long'],
            'day'                     => (int) $this->date->format('j'),
            'day_of_the_week_iso8601' => (int) $this->date->format('N'), // 1 for Monday, 7 for Sunday
            'day_of_the_week_short'   => $dateLabels['day_of_the_week_short'],
            'day_of_the_week_long'    => $dateLabels['day_of_the_week_long'],
            'readings'                => $this->readings->jsonSerialize()
        ];

        if ($this->readings_source_url !== null) {
            $returnArr['readings_source_url'] = $this->readings_source_url;
        }

        if ($this->liturgical_year !== null) {
            $returnArr['liturgical_year'] = $this->liturgical_year;
        }

        $returnArr = [...$returnArr, ...$this->vigilAndOfficeFlags()];

        if ($this->psalter_week !== null) {
            $returnArr['psalter_week'] = $this->psalter_week;
        }

        if ($this->liturgical_season !== null) {
            $returnArr['liturgical_season']     = $this->liturgical_season->value;
            $returnArr['liturgical_season_lcl'] = $this->liturgical_season->i18n(self::$locale);
        }

        if ($this->holy_day_of_obligation) {
            $returnArr['holy_day_of_obligation'] = true;
        }

        if ($this->only_where_applicable) {
            $returnArr['only_where_applicable'] = true;
        }

        if ($this->notes !== []) {
            $returnArr['notes'] = array_map(static fn (EventNote $note): array => $note->jsonSerialize(), $this->notes);
        }

        return $returnArr;
    }

    /**
     * Adds a curator note (#1270).
     */
    public function addNote(EventNote $note): void
    {
        $this->notes[] = $note;
    }

    /**
     * The curator notes (#1270).
     *
     * @return list<EventNote>
     */
    public function getNotes(): array
    {
        return $this->notes;
    }

    /**
     * The month and weekday names of the event's date in the current locale: the Latin names when the
     * primary language is Latin (ICU has no Latin data), otherwise the ICU formatters' names.
     *
     * @return array{month_short: string|false, month_long: string|false, day_of_the_week_short: string|false, day_of_the_week_long: string|false}
     */
    private function localizedDateLabels(): array
    {
        if (LitLocale::$PRIMARY_LANGUAGE === LitLocale::LATIN_PRIMARY_LANGUAGE) {
            return [
                'month_short'           => LatinUtils::LATIN_MONTHS_ABBR[(int) $this->date->format('n')],
                'month_long'            => LatinUtils::LATIN_MONTHS[(int) $this->date->format('n')],
                'day_of_the_week_short' => LatinUtils::LATIN_WEEKDAYS_ABBR[$this->date->format('w')],
                'day_of_the_week_long'  => LatinUtils::LATIN_DAYOFTHEWEEK[$this->date->format('w')],
            ];
        }
        return [
            'month_short'           => self::$monthShort->format($this->date->format('U')),
            'month_long'            => self::$monthLong->format($this->date->format('U')),
            'day_of_the_week_short' => self::$dayOfTheWeekShort->format($this->date->format('U')),
            'day_of_the_week_long'  => self::$dayOfTheWeekLong->format($this->date->format('U')),
        ];
    }

    /**
     * The serialized vigil and office flags the event carries (vigil Mass, dominical, aliturgical, proper, the
     * event a vigil is for, and first and second Vespers), each omitted while it is null, in serialization order.
     *
     * @return array{is_vigil_mass?: bool, is_dominical?: bool, is_aliturgical?: bool, is_proper?: bool, is_vigil_for?: string, has_vigil_mass?: bool, has_vesper_i?: bool, has_vesper_ii?: bool}
     */
    private function vigilAndOfficeFlags(): array
    {
        $flags = [];

        if ($this->is_vigil_mass !== null) {
            $flags['is_vigil_mass'] = $this->is_vigil_mass;
        }

        if ($this->is_dominical !== null) {
            $flags['is_dominical'] = $this->is_dominical;
        }

        if ($this->is_aliturgical !== null) {
            $flags['is_aliturgical'] = $this->is_aliturgical;
        }

        if ($this->is_proper !== null) {
            $flags['is_proper'] = $this->is_proper;
        }

        if ($this->is_vigil_for !== null) {
            $flags['is_vigil_for'] = $this->is_vigil_for;
        }

        if ($this->has_vigil_mass !== null) {
            $flags['has_vigil_mass'] = $this->has_vigil_mass;
        }

        if ($this->has_vesper_i !== null) {
            $flags['has_vesper_i'] = $this->has_vesper_i;
        }

        if ($this->has_vesper_ii !== null) {
            $flags['has_vesper_ii'] = $this->has_vesper_ii;
        }

        return $flags;
    }

    /**
     * Sets the locale for this LiturgicalEvent class, affecting the translations of
     * common liturgical texts and the formatting of dates.
     *
     * @param string $locale A valid locale string.
     * @return void
     */
    public static function setLocale(string $locale): void
    {
        if (LitLocale::isValid($locale)) {
            self::$locale     = $locale;
            $dowShortFormat   = \IntlDateFormatter::create($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'EEE');
            $dowLongFormat    = \IntlDateFormatter::create($locale, \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'EEEE');
            $monthShortFormat = \IntlDateFormatter::create($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'MMM');
            $monthLongFormat  = \IntlDateFormatter::create($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'MMMM');
            if (
                false === $dowShortFormat instanceof \IntlDateFormatter
                || false === $dowLongFormat instanceof \IntlDateFormatter
                || false === $monthShortFormat instanceof \IntlDateFormatter
                || false === $monthLongFormat instanceof \IntlDateFormatter
            ) {
                throw new \InvalidArgumentException('The provided locale could not be used to format the day of the week or the month: ' . $locale . '.');
            }
            self::$dayOfTheWeekShort = $dowShortFormat;
            self::$dayOfTheWeekLong  = $dowLongFormat;
            self::$monthShort        = $monthShortFormat;
            self::$monthLong         = $monthLongFormat;
        } else {
            throw new \InvalidArgumentException('The provided locale is not valid: ' . $locale . '.');
        }
    }

    /**
     * Refuses an object that lacks, or leaves null, any of the properties every liturgical event requires:
     * `name`, `date` and `grade`.
     *
     * @param object $obj The source object.
     * @return void
     * @throws \InvalidArgumentException When a required property is missing or null.
     */
    private static function assertRequiredProperties(object $obj): void
    {
        $requiredProps = ['name', 'date', 'grade'];
        $currentProps  = array_keys(get_object_vars($obj));
        $missingKeys   = array_diff($requiredProps, $currentProps);

        if (count($missingKeys) > 0) {
            throw new \InvalidArgumentException('Invalid object provided to create LiturgicalEvent, missing required keys: ' . implode(', ', $missingKeys));
        }

        if (!isset($obj->name) || !isset($obj->date) || !isset($obj->grade)) {
            throw new \InvalidArgumentException('Invalid object provided to create LiturgicalEvent');
        }
    }

    /**
     * Whether the object is a wider-region, national or diocesan createNew row, the only sources that say
     * whether a celebration is kept only where it applies.
     *
     * @param object $obj The source object.
     * @return bool
     * @phpstan-assert-if-true LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile $obj
     */
    private static function isCreateNewRow(object $obj): bool
    {
        return $obj instanceof LitCalItemCreateNewFixed
            || $obj instanceof LitCalItemCreateNewMobile
            || $obj instanceof DiocesanLitCalItemCreateNewFixed
            || $obj instanceof DiocesanLitCalItemCreateNewMobile;
    }

    /**
     * Parses the RFC 3339 date-time string of a source object.
     *
     * Every RFC 3339 spelling is accepted: `T` or `t`, `Z`, `z` or a numeric offset, with or without a fraction of
     * a second, which is ignored. A date or time that does not exist (30 February, 24:00, an offset of +24:00) is
     * refused. The result is the API's own DateTime, converted to UTC like every date the API calculates, so that its
     * day and the localized labels of that day agree.
     *
     * @param string $date The date-time string.
     * @return DateTime
     * @throws \InvalidArgumentException When the string is not a valid RFC 3339 date-time.
     */
    private static function parseRfc3339Date(string $date): DateTime
    {
        $invalid = new \InvalidArgumentException('Property `date` must be a valid RFC 3339 (ISO 8601) date-time string');
        if (1 !== preg_match('/^(\d{4}-\d{2}-\d{2})[Tt](\d{2}:\d{2}:\d{2})(?:\.\d+)?([Zz]|[+-](?:[01]\d|2[0-3]):[0-5]\d)\z/', $date, $m)) {
            throw $invalid;
        }

        // `Z` and `-00:00` (UTC, local offset unknown: RFC 3339 § 4.3) both name UTC
        $offset    = strtoupper($m[3]) === 'Z' || $m[3] === '-00:00' ? '+00:00' : $m[3];
        $canonical = $m[1] . 'T' . $m[2] . $offset;
        $parsed    = DateTime::createFromFormat(\DateTime::ATOM, $canonical);
        if (false === $parsed || $parsed->format(\DateTime::ATOM) !== $canonical) {
            throw $invalid;
        }

        $parsed->setTimezone(new \DateTimeZone('UTC'));
        return $parsed;
    }

    /**
     * The liturgical colors of an object read from a JSON source file: a single color string, a list of color
     * strings, or green when the object declares none.
     *
     * @param \stdClass $obj The source object.
     * @return LitColor[]
     * @throws \InvalidArgumentException When the colors are not strings, or not all of one type.
     */
    private static function colorFromSourceObject(\stdClass $obj): array
    {
        if (false === property_exists($obj, 'color')) {
            // We ensure a default value
            return [LitColor::GREEN];
        }

        return self::colorsFrom($obj->color);
    }

    /**
     * The liturgical colors given as a color name or a LitColor case, or a non-empty list of either (not mixed).
     *
     * @param mixed $color The colors as given.
     * @return LitColor[] A list, in the order given.
     * @throws \InvalidArgumentException When a value is neither a color name nor a LitColor case, or the list is empty or mixed.
     */
    private static function colorsFrom(mixed $color): array
    {
        if (false === is_array($color)) {
            $color = [$color];
        }
        if ([] === $color) {
            throw new \InvalidArgumentException('Invalid color value provided to create LiturgicalEvent: the list is empty');
        }

        $valueTypes = array_values(array_unique(array_map('get_debug_type', $color)));
        if (count($valueTypes) > 1) {
            throw new \InvalidArgumentException('Incoherent color value types provided to create LiturgicalEvent: found multiple types ' . implode(', ', $valueTypes));
        }

        return array_map(
            static function (mixed $value): LitColor {
                if ($value instanceof LitColor) {
                    return $value;
                }
                $litColor = is_string($value) ? LitColor::tryFrom($value) : null;
                if (null === $litColor) {
                    throw new \InvalidArgumentException('Invalid color value provided to create LiturgicalEvent. Expected a color name or LitColor, found ' . get_debug_type($value));
                }
                return $litColor;
            },
            array_values($color)
        );
    }

    /**
     * The LitEventType a string names.
     *
     * @param string $type The name of the type.
     * @return LitEventType
     * @throws \InvalidArgumentException When the string names no type.
     */
    private static function eventTypeFrom(string $type): LitEventType
    {
        return LitEventType::tryFrom($type)
            ?? throw new \InvalidArgumentException('Invalid type provided to create LiturgicalEvent: ' . $type);
    }

    /**
     * The date of a liturgical event in UTC, like every date the API calculates, so that its day and the localized
     * labels of that day agree. A date whose timezone is UTC is returned as it is; any other is converted on a copy, leaving
     * the caller's object untouched.
     *
     * @param DateTime $date The date.
     * @return DateTime
     */
    private static function inUtc(DateTime $date): DateTime
    {
        // The timezone, not its current offset: Europe/London has offset zero in January, and not in July
        if (in_array($date->getTimezone()->getName(), ['UTC', '+00:00', 'Z'], true)) {
            return $date;
        }
        $utc = clone $date;
        $utc->setTimezone(new \DateTimeZone('UTC'));
        return $utc;
    }

    /**
     * Sets the `type` of an object read from a JSON source file to a LitEventType: the case its string names,
     * or FIXED when the object declares none.
     *
     * @param \stdClass $obj The source object, whose `type` is rewritten in place.
     * @return void
     * @throws \InvalidArgumentException When the type is neither a string nor a LitEventType.
     */
    private static function normalizeSourceObjectType(\stdClass $obj): void
    {
        if (false === property_exists($obj, 'type')) {
            // We ensure a default value
            $obj->type = LitEventType::FIXED;
            return;
        }
        if (false === $obj->type instanceof LitEventType && false === is_string($obj->type)) {
            throw new \InvalidArgumentException('Invalid type provided to create LiturgicalEvent');
        }
        if (is_string($obj->type)) {
            $obj->type = self::eventTypeFrom($obj->type);
        }
    }

    /**
     * The Commons of an object read from a JSON source file: those its `common` names, as a single value or a
     * list, or no Commons at all when it names none.
     *
     * @param \stdClass $obj The source object.
     * @return LitCommons|LitMassVariousNeeds[]
     */
    private static function commonsFromSourceObject(\stdClass $obj): LitCommons|array
    {
        if (property_exists($obj, 'common') && ( is_array($obj->common) || is_string($obj->common) )) {
            if (is_array($obj->common)) {
                /** @var array<LitCommon|LitMassVariousNeeds|string> $common */
                $common = $obj->common;
            } else {
                $common = [$obj->common];
            }
            return self::transformCommons($common);
        }
        // We ensure a default value
        /** @var LitCommons $commons */
        $commons = LitCommons::create([]);
        return $commons;
    }

    /**
     * The grade display an object declares, or null when it declares none.
     *
     * @param object $obj The source object.
     * @return string|null
     * @throws \Exception When the grade display is neither a string nor null.
     */
    private static function gradeDisplayFromObject(object $obj): ?string
    {
        if (false === property_exists($obj, 'grade_display')) {
            return null;
        }
        if (false === is_string($obj->grade_display) && false === is_null($obj->grade_display)) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent: grade_display is not a string or null');
        }
        return $obj->grade_display;
    }

    /**
     * A boolean flag an object carries over from source data, or null when the object does not declare the
     * property or leaves it null.
     *
     * @param object $obj The source object.
     * @param 'is_dominical'|'is_aliturgical'|'is_bvm' $property The name of the flag.
     * @return bool|null
     * @throws \Exception When the flag is neither a boolean nor null.
     */
    private static function optionalSourceBool(object $obj, string $property): ?bool
    {
        if (false === property_exists($obj, $property) || null === $obj->{$property}) {
            return null;
        }
        if (false === is_bool($obj->{$property})) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent: ' . $property . ' is not a boolean or null');
        }
        return $obj->{$property};
    }

    /**
     * Creates a new LiturgicalEvent object from an object containing the required properties.
     *
     * The provided object must have the following properties:
     * - name: The name of the liturgical event, as a string.
     * - date: The date of the liturgical event, as a DateTime object or as an RFC 3339 formatted string.
     * - grade: The grade of the liturgical event, as a LitGrade object or as an integer.
     *
     * Optional properties are:
     * - color: The liturgical color of the liturgical event, as an array of strings or LitColor cases, or as a single string or single LitColor case.
     *   If not provided, defaults to LitColor::GREEN.
     * - common: The liturgical common of the liturgical event, as an array of strings or LitCommon cases, or as a single string or single LitCommon case.
     *   If not provided, defaults to LitCommon::NONE.
     * - type: The type of the liturgical event, as a LitEventType object or as a string.
     *   If not provided, defaults to LitEventType::FIXED.
     * - grade_display: The grade display of the liturgical event, as a string. If not provided, defaults to null.
     * - is_dominical: whether the liturgical event is "of the Lord" (dominical), as a boolean, if the source object
     *   declares the property (e.g. PropriumDeTemporeEvent). If not provided (property absent) or null, defaults to null.
     * - is_aliturgical: whether the liturgical event is aliturgical (no Mass celebrated), as a boolean, if the source object
     *   declares the property (e.g. PropriumDeTemporeEvent). If not provided (property absent) or null, defaults to null.
     * - is_bvm: whether the liturgical event is a celebration of the Blessed Virgin Mary, as a boolean, if the source object
     *   declares the property (e.g. PropriumDeTemporeEvent, PropriumDeSanctisEvent). If not provided (property absent) or null,
     *   defaults to null. Internal precedence input only; never serialized.
     * - only_where_applicable: whether the celebration is kept only in the churches it concerns, as a boolean; carried
     *   over from a wider-region, national or diocesan createNew row (LitCalItemCreateNewFixed, LitCalItemCreateNewMobile,
     *   DiocesanLitCalItemCreateNewFixed, DiocesanLitCalItemCreateNewMobile) only.
     *   Defaults to false.
     *
     * @param \stdClass|LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile|DecreeItemCreateNewFixed|DecreeItemCreateNewMobile|PropriumDeTemporeEvent|PropriumDeSanctisEvent $obj
     * @return LiturgicalEvent A new LiturgicalEvent object.
     * @throws \InvalidArgumentException If the provided object does not contain the required properties or if the properties have invalid types.
     */
    public static function fromObject(\stdClass|LitCalItemCreateNewFixed|LitCalItemCreateNewMobile|DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile|DecreeItemCreateNewFixed|DecreeItemCreateNewMobile|PropriumDeTemporeEvent|PropriumDeSanctisEvent $obj): LiturgicalEvent
    {
        self::assertRequiredProperties($obj);

        if (false === is_string($obj->name)) {
            throw new \InvalidArgumentException('Invalid name provided to create LiturgicalEvent');
        }
        // Read once here: the helpers below receive $obj, after which its narrowed property types are forgotten
        $name = $obj->name;

        if (false === $obj->date instanceof DateTime && false === is_string($obj->date)) {
            throw new \InvalidArgumentException('Invalid date provided to create LiturgicalEvent');
        }

        if (false === $obj->grade instanceof LitGrade && false === is_int($obj->grade)) {
            throw new \InvalidArgumentException('Invalid grade provided to create LiturgicalEvent');
        }

        // When we read data from a JSON file, $obj will be an instance of stdClass,
        // and we need to cast the values to types that will be accepted by the LiturgicalEvent constructor
        if ($obj instanceof \stdClass) {
            // No source file carries a date today, but a string date is accepted and must be RFC 3339
            if (is_string($obj->date)) {
                $obj->date = self::parseRfc3339Date($obj->date);
            }

            $color = self::colorFromSourceObject($obj);

            self::normalizeSourceObjectType($obj);

            if (is_int($obj->grade)) {
                $obj->grade = LitGrade::tryFrom($obj->grade) ?? LitGrade::WEEKDAY;
            }

            $commons = self::commonsFromSourceObject($obj);

            if (false === isset($obj->grade_display)) {
                $obj->grade_display = null;
            }
        } else {
            if (isset($obj->common)) {
                /** @var LitCommons|LitMassVariousNeeds[] $commons */
                $commons = $obj->common;
            } else {
                // We ensure a default value
                /** @var LitCommons $commons */
                $commons = LitCommons::create([LitCommon::NONE]);
            }
            if (isset($obj->color)) {
                $color = $obj->color;
            } else {
                // We ensure a default value
                $color = [LitColor::GREEN];
            }
        }

        if (false === isset($obj->date)) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent: missing date. ' . var_export($obj, true));
        }

        if (false === $obj->date instanceof DateTime) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent: date is not an instance of DateTime. ' . var_export($obj, true));
        }

        if (false === $obj->grade instanceof LitGrade) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent: grade is not an instance of LitGrade');
        }

        if (false === $obj->type instanceof LitEventType) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent: type is not an instance of LitEventType');
        }

        if (false === self::isValidCommonsConstructorValue($commons)) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent...');
        }

        $grade_display = self::gradeDisplayFromObject($obj);

        $litEvent = new self(
            $name,
            self::inUtc($obj->date),
            $color,
            $obj->type,
            $obj->grade,
            $commons,
            $grade_display
        );

        // Carry over `is_dominical` from source data (e.g. PropriumDeTemporeEvent) when present and non-null.
        // Most source types do not declare this property at all, so optionalSourceBool() guards with property_exists() first.
        $isDominical = self::optionalSourceBool($obj, 'is_dominical');
        if (null !== $isDominical) {
            $litEvent->is_dominical = $isDominical;
        }

        // Carry over `is_aliturgical` from source data (e.g. PropriumDeTemporeEvent) when present and non-null.
        $isAliturgical = self::optionalSourceBool($obj, 'is_aliturgical');
        if (null !== $isAliturgical) {
            $litEvent->is_aliturgical = $isAliturgical;
        }

        // Carry over `is_bvm` from source data (PropriumDeTemporeEvent / PropriumDeSanctisEvent) when
        // present and non-null. Internal only: never serialized -- see the property's docblock.
        $isBvm = self::optionalSourceBool($obj, 'is_bvm');
        if (null !== $isBvm) {
            $litEvent->is_bvm = $isBvm;
        }

        // Carry over `only_where_applicable` from a wider-region, national or diocesan createNew row
        if (self::isCreateNewRow($obj)) {
            $litEvent->only_where_applicable = $obj->only_where_applicable;
        }

        return $litEvent;
    }


    /**
     * Create a new LiturgicalEvent object from an associative array.
     *
     * The array must contain the following keys:
     * - name: The name of the liturgical event, as a string.
     * - date: The date of the liturgical event, as a DateTime object or as an RFC 3339 (ISO 8601) formatted string.
     * - grade: The grade of the liturgical event, as a LitGrade object or as an integer.
     *
     * Optional keys are:
     * - color: The liturgical color of the liturgical event, as an array of strings or LitColor cases, or as a single string or single LitColor case.
     *   If not provided, defaults to LitColor::GREEN.
     * - type: The type of the liturgical event, as a LitEventType object or as a string.
     *   If not provided, defaults to LitEventType::FIXED.
     * - common: The liturgical common of the liturgical event, as an array of strings or LitCommon cases, or as a single string or single LitCommon case.
     *   If not provided, defaults to LitCommon::NONE.
     * - grade_display: The grade display of the liturgical event, as a string. If not provided, defaults to null.
     *
     * @param array{
     *     name: string,
     *     date: DateTime|string,
     *     grade: LitGrade|integer,
     *     color?: LitColor|LitColor[]|string|string[],
     *     type?: LitEventType|string,
     *     common?: LitCommons|LitCommon[]|LitMassVariousNeeds[]|string[],
     *     grade_display?: string|null,
     * } $arr The associative array containing the required properties.
     * @return LiturgicalEvent A new LiturgicalEvent object.
     * @throws \InvalidArgumentException If the provided array does not contain the required properties or if the properties have invalid types.
     */
    public static function fromArray(array $arr): LiturgicalEvent
    {
        if (!isset($arr['name']) || !isset($arr['date']) || !isset($arr['grade'])) {
            throw new \InvalidArgumentException('Invalid array provided to create LiturgicalEvent');
        }

        if (false === is_string($arr['name'])) {
            throw new \InvalidArgumentException('Invalid name provided to create LiturgicalEvent');
        }

        if (false === $arr['date'] instanceof DateTime && false === is_string($arr['date'])) {
            throw new \InvalidArgumentException('Invalid date provided to create LiturgicalEvent');
        }

        if (false === $arr['grade'] instanceof LitGrade && false === is_int($arr['grade'])) {
            throw new \InvalidArgumentException('Invalid grade provided to create LiturgicalEvent');
        }

        if (is_string($arr['date'])) {
            $arr['date'] = self::parseRfc3339Date($arr['date']);
        }

        $colors = array_key_exists('color', $arr) ? self::colorsFrom($arr['color']) : [LitColor::GREEN];

        if (array_key_exists('type', $arr)) {
            if (false === $arr['type'] instanceof LitEventType && false === is_string($arr['type'])) {
                throw new \InvalidArgumentException('Invalid type provided to create LiturgicalEvent');
            }
            if (is_string($arr['type'])) {
                $arr['type'] = self::eventTypeFrom($arr['type']);
            }
        } else {
            $arr['type'] = LitEventType::FIXED;
        }

        if (is_int($arr['grade'])) {
            $arr['grade'] = LitGrade::tryFrom($arr['grade']) ?? LitGrade::WEEKDAY;
        }

        if (array_key_exists('common', $arr)) {
            $commons = self::transformCommons($arr['common']);
        } else {
            /** @var LitCommons $commons */
            $commons = LitCommons::create([LitCommon::NONE]);
        }

        if (false === self::isValidCommonsConstructorValue($commons)) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent...');
        }

        $grade_display = null;
        if (array_key_exists('grade_display', $arr)) {
            if (false === is_string($arr['grade_display']) && false === is_null($arr['grade_display'])) {
                throw new \Exception('Invalid object provided to create LiturgicalEvent: grade_display is not a string or null');
            }
            $grade_display = $arr['grade_display'];
        }

        return new self(
            $arr['name'],
            self::inUtc($arr['date']),
            $colors,
            $arr['type'],
            $arr['grade'],
            $commons,
            $grade_display
        );
    }

    /**
     * @param LitCommons|LitMassVariousNeeds[]|LitCommon[]|string[] $common
     * @return LitCommons|LitMassVariousNeeds[]
     */
    private static function transformCommons(LitCommons|array $common): LitCommons|array
    {
        if ($common instanceof LitCommons) {
            return $common;
        }

        if (count($common) === 0) {
            /** @var LitCommons $commons */
            $commons = LitCommons::create([LitCommon::NONE]);
            return $commons;
        }

        $valueTypes = array_values(array_unique(array_map('gettype', $common)));

        if (count($valueTypes) > 1) {
            throw new \InvalidArgumentException('Incoherent liturgical common value types provided to create LiturgicalEvent: found multiple types ' . implode(', ', $valueTypes));
        }

        if ($valueTypes[0] === 'string') {
            /** @var string[] $common */
            return LitCommons::create($common) ?? array_map(
                function (string $value): LitMassVariousNeeds {
                    return LitMassVariousNeeds::from($value);
                },
                $common
            );
        }

        if (self::allInstancesOf($common, LitCommon::class)) {
            /** @var LitCommons $commons */
            $commons = LitCommons::create($common);
            return $commons;
        }

        if (self::allInstancesOf($common, LitMassVariousNeeds::class)) {
            /** @var LitMassVariousNeeds[] $common */
            return $common;
        }

        throw new \InvalidArgumentException('Invalid common value type provided to create LiturgicalEvent: expected an array of string, of LitCommon cases, or of LitMassVariousNeeds cases');
    }

    /**
     * @template T
     * @param array<mixed> $array
     * @param class-string<T> $className
     * @return bool
     */
    private static function allInstancesOf(array $array, string $className): bool
    {
        foreach ($array as $item) {
            if (!$item instanceof $className) {
                return false;
            }
        }
        return true;
    }

    /**
     * Checks if the given value is a valid "Commons" value for construction of a LiturgicalEvent.
     * A valid "Commons" value is one of the following:
     * - An instance of LitCommons
     * - An instance of LitCommon
     * - An instance of LitMassVariousNeeds
     * - An array containing one or more LitCommon and/or LitMassVariousNeeds instances
     * If the value is not valid, an exception is thrown.
     * @param mixed $commons The value to test.
     * @return bool True if the value is valid, otherwise false.
     */
    private static function isValidCommonsConstructorValue(mixed $commons): bool
    {
        $isValid =
            $commons instanceof LitCommons
            || $commons instanceof LitCommon
            || $commons instanceof LitMassVariousNeeds
            || (
                is_array($commons)
                && array_is_list($commons)
                && count($commons) > 0
                && (
                    self::allInstancesOf($commons, LitCommon::class)
                    || self::allInstancesOf($commons, LitMassVariousNeeds::class)
                )
            );

        if (false === $isValid) {
            throw new \Exception('Invalid object provided to create LiturgicalEvent...');
        }
        return $isValid;
    }
}
