<?php

namespace LiturgicalCalendar\Api\Params;

use LiturgicalCalendar\Api\Enum\YearType;
use LiturgicalCalendar\Api\Enum\Epiphany;
use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Enum\CorpusChristi;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Enum\SundayTransfer;
use LiturgicalCalendar\Api\Enum\ImpededSolemnityTransfer;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Models\Metadata\MetadataCalendars;
use LiturgicalCalendar\Api\Models\Metadata\MetadataDiocesanCalendarItem;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanGroupData;
use LiturgicalCalendar\Api\Services\CalendarMetadataProvider;
use LiturgicalCalendar\Api\Services\DiocesanGroupRepository;
use LiturgicalCalendar\Api\Services\LikelySubtags;

/**
 * This class is responsible for handling the parameters provided to the {@see \LiturgicalCalendar\Api\Handlers\CalendarHandler} class.
 *
 * The class is initialized with a set of parameters passed in from the API request.
 * Some parameters come from the path itself, while others come either from the URL query parameters (GET) or from the request body (POST).
 * These parameters are used to determine how the liturgical calendar should be generated.
 *
 * @phpstan-type CalendarParamsData array{
 *     year?: int,
 *     epiphany?: string,
 *     ascension?: string,
 *     corpus_christi?: string,
 *     chrism_mass?: string,
 *     locale?: string,
 *     return_type?: string,
 *     national_calendar?: string,
 *     diocesan_calendar?: string,
 *     year_type?: string,
 *     eternal_high_priest?: bool
 * }
 * @package LiturgicalCalendar\Api\Params
 */
class CalendarParams implements ParamsInterface
{
    public int $Year;

    /** Whether the request named a year; without one, `Year` is the current year. */
    public bool $YearExplicit = false;
    public string $Locale;
    public YearType $YearType           = YearType::LITURGICAL;
    public ?ReturnTypeParam $ReturnType = null;
    public ?string $NationalCalendar    = null;
    public ?string $DiocesanCalendar    = null;

    /**
     * The group of dioceses requested at `/calendar/group/{group_id}`: the calendar of its nation, with the celebrations
     * of each member beside it. Part of the params, so a group never shares an engine cache entry with its nation.
     */
    public ?string $DiocesanGroup                 = null;
    public Rite $Rite                             = Rite::ROMAN;
    private ?DiocesanGroupData $diocesanGroupData = null;
    private ?MetadataCalendars $calendars         = null;

    public Epiphany $Epiphany           = Epiphany::JAN6;
    public Ascension $Ascension         = Ascension::THURSDAY;
    public CorpusChristi $CorpusChristi = CorpusChristi::THURSDAY;
    public bool $EternalHighPriest      = false;

    /** Set by a national or diocesan calendar, not by a request parameter. null is the fixed date. */
    public ?SundayTransfer $Assumption = null;

    /** Set by a national or diocesan calendar, not by a request parameter. null is the fixed date. */
    public ?SundayTransfer $AllSaints = null;

    /**
     * Set by a national calendar, not by a request parameter: where a proper Solemnity on a Sunday of Advent, Lent or
     * Easter is transferred. null is the Monday after.
     */
    public ?ImpededSolemnityTransfer $ImpededSolemnityTransfer = null;

    /**
     * The day of Holy Week on which the Chrism Mass is celebrated: set by the `chrism_mass` request parameter for the
     * General Roman Calendar, by a national calendar for its dioceses, or by a diocesan calendar. null is Holy Thursday.
     */
    public ?ChrismMass $ChrismMass = null;


    /**
     * **1983 Code of Canon Law**
     *
     * **Can. 1246. §1.**
     * Sunday, on which—by apostolic tradition—the paschal mystery is celebrated,
     * must be observed in the universal Church as the primordial holy day of obligation.
     * The following days must also be observed:
     *  - the Nativity of our Lord Jesus Christ,
     *  - the Epiphany,
     *  - the Ascension,
     *  - the Body and Blood of Christ,
     *  - Holy Mary the Mother of God,
     *  - her Immaculate Conception,
     *  - her Assumption,
     *  - Saint Joseph,
     *  - Saint Peter and Saint Paul the Apostles,
     *  - and All Saints.
     *
     * **§2.**
     * With the prior approval of the Apostolic See, however,
     * the conference of bishops can suppress some of the holy days of obligation or transfer them to a Sunday.
     * @var array<string,bool>
     */
    public array $HolyDaysOfObligation = [
        'Christmas'            => true,
        'Epiphany'             => true,
        'Ascension'            => true,
        'CorpusChristi'        => true,
        'MaryMotherOfGod'      => true,
        'ImmaculateConception' => true,
        'Assumption'           => true,
        'StJoseph'             => true,
        'StsPeterPaulAp'       => true,
        'AllSaints'            => true
    ];

    /** @var ReturnTypeParam[] */
    private array $allowedReturnTypes;

    public const ALLOWED_PARAMS = [
        'year',
        'year_type',
        'epiphany',
        'ascension',
        'corpus_christi',
        'chrism_mass',
        'eternal_high_priest',
        'holydays_of_obligation',
        'locale',
        'return_type',
        'national_calendar',
        'diocesan_calendar'
    ];

    // If we can get more data from 1582 (year of the Gregorian reform) to 1969
    //  perhaps we can lower the limit to the year of the Gregorian reform
    //  public const YEAR_LOWER_LIMIT          = 1583;
    // For now we'll just deal with the Liturgical Calendar from the Editio Typica 1970
    public const YEAR_LOWER_LIMIT = 1970;

    // The Ambrosian rite is only available from 1976 onward (the first reformed Ambrosian Missal).
    public const AMBROSIAN_YEAR_LOWER_LIMIT = 1976;

    //The upper limit is determined by the limit of PHP in dealing with DateTime objects
    public const YEAR_UPPER_LIMIT = 9999;


    /**
     * Constructor for CalendarParams
     *
     * - loads calendars metadata
     * - sets the response status code to 503 Service Unavailable if the API was unable to load calendars metadata
     */
    public function __construct()
    {
        // First of all we need the metadata about calendars that are available on the API,
        // in order to check parameters against those supported by each calendar,
        // whether General Roman, or national, or diocesan
        $this->allowedReturnTypes = ReturnTypeParam::cases();
        $this->Year               = (int) date('Y');
        $this->YearExplicit       = false;
        $this->Locale             = LitLocale::LATIN;

        // Build the calendars metadata index in-process from local source data
        // (single source of truth) instead of looping back through GET /calendars.
        // Map a build failure (e.g. unreadable source data) to the documented
        // 503 contract rather than letting it surface as a generic 500.
        try {
            $this->calendars = CalendarMetadataProvider::create();
        } catch (ServiceUnavailableException $e) {
            // Already the documented 503 (e.g. a missing source file) — preserve
            // its specific message rather than re-wrapping it generically.
            throw $e;
        } catch (\RuntimeException $e) {
            throw new ServiceUnavailableException('Unable to load calendars metadata', $e);
        }
    }

    /**
     * Sets the allowed 'return_type' parameter values for the calendar.
     *
     * @param ReturnTypeParam[] $allowedReturnTypes An array of allowed 'return_type' parameter values.
     */
    public function setAllowedReturnTypes(array $allowedReturnTypes): void
    {
        $this->allowedReturnTypes = $allowedReturnTypes;
    }

    /**
     * Sets the parameters for the Calendar class using the provided associative array of values.
     *
     * The array keys can be any of the following:
     * - year: the year for which to calculate the calendar
     * - epiphany: whether Epiphany should be calculated on January 6th or on the Sunday between January 2nd and January 8th
     * - ascension: whether Ascension should be calculated on Thursday or on Sunday
     * - corpus_christi: whether Corpus Christi should be calculated on Thursday or on Sunday
     * - chrism_mass: the day of Holy Week on which the Chrism Mass is celebrated
     * - locale: the language in which to calculate the calendar
     * - return_type: the format in which to return the calendar, either JSON, XML, ICS, or YML
     * - national_calendar: the national calendar to use for the calculation
     * - diocesan_calendar: the diocesan calendar to use for the calculation
     * - year_type: whether to calculate the calendar based on the Civil year or the Liturgical year
     * - eternal_high_priest: whether to include the eternal high priest in the calendar
     *
     * All parameters are optional, and default values will be used if they are not provided.
     * @param CalendarParamsData $params an associative array of parameter keys to values
     */
    public function setParams(array $params): void
    {
        if (count($params) === 0) {
            // If no parameters are provided, we can just return
            return;
        }
        foreach ($params as $key => $value) {
            if (in_array($key, self::ALLOWED_PARAMS)) {
                if (!in_array($key, ['year', 'eternal_high_priest', 'holydays_of_obligation'], true)) {
                    // all other parameters expect a string value
                    $value = $this->validateStringValue($key, $value);
                }
                switch ($key) {
                    case 'year':
                        /** @var int $value */
                        $this->validateYearParam($value);
                        $this->YearExplicit = true;
                        break;
                    case 'epiphany':
                        /** @var string $value */
                        $this->validateEpiphanyParam($value);
                        break;
                    case 'ascension':
                        /** @var string $value */
                        $this->validateAscensionParam($value);
                        break;
                    case 'corpus_christi':
                        /** @var string $value */
                        $this->validateCorpusChristiParam($value);
                        break;
                    case 'chrism_mass':
                        /** @var string $value */
                        $this->validateChrismMassParam($value);
                        break;
                    case 'locale':
                        /** @var string $value */
                        $this->validateLocaleParam($value);
                        break;
                    case 'return_type':
                        /** @var string $value */
                        $this->validateReturnTypeParam($value);
                        break;
                    case 'national_calendar':
                        /** @var string $value */
                        $this->validateNationalCalendarParam($value);
                        break;
                    case 'diocesan_calendar':
                        /** @var string $value */
                        $this->validateDiocesanCalendarParam($value);
                        break;
                    case 'year_type':
                        /** @var string $value */
                        $this->validateYearTypeParam($value);
                        break;
                    case 'eternal_high_priest':
                        /** @var bool $value */
                        $this->validateEternalHighPriestParam($value);
                        break;
                    case 'holydays_of_obligation':
                        /** @var array<string,bool> $value */
                        $this->validateHolyDaysOfObligationParam($value);
                        break;
                }
            }
        }
    }

    /**
     * Validate the year parameter.
     *
     * The year parameter must be a 4 digit numeric string or an integer
     * between {@see \LiturgicalCalendar\Api\Params\CalendarParams::YEAR_LOWER_LIMIT} and {@see \LiturgicalCalendar\Api\Params\CalendarParams::YEAR_UPPER_LIMIT}.
     * If the year parameter is invalid, a 400 Bad Request error will be produced.
     *
     * @param int|string $value the value of the year parameter
     *
     * @return void
     */
    private function validateYearParam(int|string $value): void
    {
        if (gettype($value) === 'string') {
            if (is_numeric($value) && ctype_digit($value) && strlen($value) === 4) {
                $this->Year = (int) $value;
            } else {
                throw new ValidationException('Year parameter is of type String, but is not a numeric String with 4 digits');
            }
        } else {
            $this->Year = $value;
        }

        if ($this->Year < self::YEAR_LOWER_LIMIT || $this->Year > self::YEAR_UPPER_LIMIT) {
            throw new ValidationException('Parameter `year` out of bounds, must have a value betwen ' . self::YEAR_LOWER_LIMIT . ' and ' . self::YEAR_UPPER_LIMIT);
        }
    }

    /**
     * Validate the epiphany parameter.
     *
     * @param string $value a string indicating whether Epiphany should be calculated on Jan 6th or on the Sunday between Jan 2nd and Jan 8th.
     *
     * Produces a 400 Bad Request error if the value is not one of the valid values in {@see \LiturgicalCalendar\Api\Enum\Epiphany}::values().
     */
    private function validateEpiphanyParam(string $value): void
    {
        if (false === Epiphany::isValid($value)) {
            throw new ValidationException("Invalid value `{$value}` for parameter `epiphany`, valid values are: " . implode(', ', Epiphany::values()));
        }
        $this->Epiphany = Epiphany::from($value);
    }

    /**
     * Validate the ascension parameter.
     *
     * @param string $value a string indicating whether Ascension should be calculated on a Thursday or on a Sunday.
     *
     * Produces a 400 Bad Request error if the value is not one of the valid values in {@see \LiturgicalCalendar\Api\Enum\Ascension}::values().
     */
    private function validateAscensionParam(string $value): void
    {
        if (false === Ascension::isValid($value)) {
            throw new ValidationException("Invalid value `{$value}` for parameter `ascension`, valid values are: " . implode(', ', Ascension::values()));
        }
        $this->Ascension = Ascension::from($value);
    }

    /**
     * Validate the corpus_christi parameter.
     *
     * @param string $value a string indicating whether Corpus Christi should be calculated on a Sunday or on a Thursday.
     *
     * @throws ValidationException if the value is not one of the valid values in {@see \LiturgicalCalendar\Api\Enum\CorpusChristi}::values().
     */
    private function validateCorpusChristiParam(string $value): void
    {
        if (false === CorpusChristi::isValid($value)) {
            throw new ValidationException("Invalid value `{$value}` for parameter `corpus_christi`, valid values are: " . implode(', ', CorpusChristi::values()));
        }
        $this->CorpusChristi = CorpusChristi::from($value);
    }

    /**
     * Validate the chrism_mass parameter.
     *
     * @param string $value the day of Holy Week on which the Chrism Mass is celebrated.
     *
     * @throws ValidationException if the value is not one of the valid values in {@see \LiturgicalCalendar\Api\Enum\ChrismMass}::values().
     */
    private function validateChrismMassParam(string $value): void
    {
        if (false === ChrismMass::isValid($value)) {
            throw new ValidationException("Invalid value `{$value}` for parameter `chrism_mass`, valid values are: " . implode(', ', ChrismMass::values()));
        }
        $this->ChrismMass = ChrismMass::from($value);
    }

    /**
     * Validate the locale parameter.
     *
     * @param string $value a valid locale string that can be used to set the language of the response
     *
     * @throws ValidationException
     */
    private function validateLocaleParam(string $value): void
    {
        $normalized        = self::normalizeLocale($value);
        $primaryLanguage   = \Locale::getPrimaryLanguage($normalized);
        $region            = \Locale::getRegion($normalized);
        $languageAndRegion = $primaryLanguage . ( $region ? '_' . $region : '' );

        if (LitLocale::isValid($normalized)) {
            $this->Locale = $normalized;
            return;
        }

        if ($languageAndRegion !== '' && LitLocale::isValid($languageAndRegion)) {
            $this->Locale = $languageAndRegion;
            return;
        }
        throw new ValidationException("Invalid value `{$normalized}` for parameter `locale`, valid values are: la, la_VA, " . implode(', ', LitLocale::$AllAvailableLocales));
    }

    /**
     * The locale whose lectionary overrides apply to this calendar, or null when it takes the base
     * lectionary of its language ({@see \LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides}).
     *
     * Only a national or diocesan calendar belongs to a bishops' conference. The General Roman Calendar always
     * takes the base, also when the request names a region: a browser set to US English sends `en-US` without
     * anyone having asked for the lectionary of the United States.
     */
    public function lectionaryOverridesLocale(): ?string
    {
        $isGeneralCalendar = null === $this->NationalCalendar && null === $this->DiocesanCalendar;

        return $isGeneralCalendar ? null : $this->Locale;
    }

    private static function hasRegion(string $locale): bool
    {
        $parts = explode('_', $locale);

        // language only
        if (count($parts) === 1) {
            return false;
        }

        // check each subtag for region pattern
        foreach ($parts as $part) {
            if (preg_match('/^[A-Z]{2}$/', $part) || preg_match('/^[0-9]{3}$/', $part)) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeLocale(string $input): string
    {
        // Reject empty/whitespace-only locales explicitly. Otherwise
        // \Locale::canonicalize('') resolves to the ambient ICU default
        // (\Locale::getDefault()), which a prior request in the same worker may
        // have mutated via \Locale::setDefault() — making an empty locale param
        // non-deterministically "valid".
        if (trim($input) === '') {
            throw new ValidationException('Invalid empty value for parameter `locale`');
        }
        $locale = \Locale::canonicalize($input);
        if (null === $locale || '' === $locale) {
            throw new ValidationException('Invalid locale string: ' . $input . '. “If they were scattered abroad into foreign tongues, it was because their intention was profane. But now, by the distribution of tongues, the impiety is dissolved and the unity of the Spirit is restored.”
— St. Gregory of Nazianzus, Oration 41 (On Pentecost), §11');
        }

        if (!self::hasRegion($locale)) {
            $locale = LikelySubtags::maximize($locale);
        }

        return $locale;
    }

    /**
     * Validate the return_type parameter.
     *
     * @param string $value a string indicating the desired MIME type of the Response.
     *
     * Produces a 400 Bad Request error if the value is not one of the valid values in {@see \LiturgicalCalendar\Api\Http\Enum\ReturnType}::values().
     */
    private function validateReturnTypeParam(string $value): void
    {
        $allowedReturnTypeValues = array_column($this->allowedReturnTypes, 'value');
        if (false === ReturnTypeParam::isValid($value) || false === in_array($value, $allowedReturnTypeValues, true)) {
            throw new ValidationException("Invalid value `{$value}` for parameter `return_type`, valid values are: " . implode(', ', $allowedReturnTypeValues));
        }
        $this->ReturnType = ReturnTypeParam::from($value);
    }

    /**
     * Validate the national_calendar parameter.
     *
     * @param string $value a valid national calendar key as listed in {@see \LiturgicalCalendar\Api\Params\CalendarParams::$calendars}::$national_calendars_keys
     *
     * Produces a 400 Bad Request error if the value of the national_calendar parameter is invalid
     */
    private function validateNationalCalendarParam(string $value): void
    {
        if (null === $this->calendars) {
            throw new ServiceUnavailableException('Calendars metadata is not initialized.');
        }

        if (
            false === in_array($value, $this->calendars->national_calendars_keys)
            && false === ( $value === 'VA' )
        ) {
            $validVals = implode(', ', $this->calendars->national_calendars_keys);
            throw new ValidationException("Invalid value `{$value}` for parameter `national_calendar`, valid values are: " . $validVals);
        }
        $this->NationalCalendar = $value;
    }

    /**
     * Validate the diocesan_calendar parameter.
     *
     * @param string $value a valid diocesan calendar key as listed in {@see \LiturgicalCalendar\Api\Params\CalendarParams::$calendars}::$diocesan_calendars_keys
     *
     * Produces a 400 Bad Request error if the value of the diocesan_calendar parameter is invalid,
     * or if the diocese's declared rite does not match the requested rite (see {@see CalendarParams::$Rite}).
     */
    private function validateDiocesanCalendarParam(string $value): void
    {
        if (null === $this->calendars) {
            throw new ServiceUnavailableException('Calendars metadata is not initialized.');
        }

        if (false === in_array($value, $this->calendars->diocesan_calendars_keys)) {
            throw new ValidationException("Invalid Diocesan calendar `{$value}`, valid diocesan calendars are: "
                . implode(', ', $this->calendars->diocesan_calendars_keys));
        }

        $dioceseItem = array_find(
            $this->calendars->diocesan_calendars,
            fn (MetadataDiocesanCalendarItem $item): bool => $item->calendar_id === $value
        );

        if (null !== $dioceseItem && $dioceseItem->rite !== $this->Rite) {
            throw new ValidationException(
                "Diocesan calendar `{$value}` belongs to the {$dioceseItem->rite->value} rite, not the requested {$this->Rite->value} rite."
            );
        }

        $this->DiocesanCalendar = $value;
    }

    /**
     * Validate the year_type parameter.
     *
     * @param string $value a string indicating whether the calendar should be calculated for a civil or liturgical year.
     *
     * Produces a 400 Bad Request error if the value is not one of the valid values in {@see \LiturgicalCalendar\Api\Enum\YearType}::values().
     */
    private function validateYearTypeParam(string $value): void
    {
        if (false === YearType::isValid($value)) {
            throw new ValidationException("Invalid value `{$value}` for parameter `year_type`, valid values are: " . implode(', ', YearType::values()));
        }
        $this->YearType = YearType::from($value);
    }

    /**
     * Validate the eternal_high_priest parameter.
     *
     * @param mixed $value a boolean value, or a value that can be interpreted as a boolean
     *
     * Produces a 400 Bad Request error if the value is not a boolean
     */
    private function validateEternalHighPriestParam(mixed $value): void
    {
        if (gettype($value) !== 'boolean') {
            $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if (null === $value) {
                throw new ValidationException('Invalid value for parameter `eternal_high_priest`, valid values are boolean `true` and `false`');
            }
        }
        /** @var bool $value */
        $this->EternalHighPriest = $value;
    }

    /**
     * Validate the holydays_of_obligation parameter.
     *
     * @param array<string,bool> $value an associative array where the keys are valid holydays_of_obligation keys and the values are booleans
     *
     * @throws ValidationException if any of the keys or values are invalid.
     *
     * Produces a 400 Bad Request error if the value is not an associative array
     * with valid holydays_of_obligation keys and boolean values.
     * TODO: national calendars might add additional holy days of obligation, so we shouldn't exclude those keys,
     *       we will however need access to those keys to validate them
     *       Examples:
     *          - Bahrain with StThomasAp and NativityVirginMary;
     *          - Dominican Republic with OurLadyAltagracia and OurLadyOfMercy;
     *          - Germany with StStephen;
     *          - India with StThomasAp;
     *          - Indonesia with GoodFriday;
     *          - Ireland with StPatrick;
     *          - Kuwait with StThomas and NativityVirginMary;
     *          - Malta with ShipwreckOfStPaul;
     *          - Mexico with OurLadyOfGuadalupe;
     *          - Moldova with StStephen;
     *          - Peru with StRoseLima;
     *          - Qatar with StThomasAp and NativityVirginMary;
     *          - Spain with StJamesAp;
     *          - Switzerland with EasterMonday and WhitMonday and StStephen;
     *          - Ukraine with PresentationLord, Annunciation, Transfiguration, ExaltationCross, PresentationMary
     */
    private function validateHolyDaysOfObligationParam(array $value): void
    {
        // Any calendar that specifies holydays_of_obligation must specify at least the keys indicated in Canon 1246 §1.
        // Additional keys may be specified, but the following keys must be present (with boolean values)
        $requiredKeys = [
            'Christmas',
            'Epiphany',
            'Ascension',
            'CorpusChristi',
            'MaryMotherOfGod',
            'ImmaculateConception',
            'Assumption',
            'StJoseph',
            'StsPeterPaulAp',
            'AllSaints'
        ];

        $missingKeys = array_diff($requiredKeys, array_keys($value));
        if (!empty($missingKeys)) {
            throw new ValidationException('Parameter `holydays_of_obligation` is missing required keys: ' . implode(', ', $missingKeys));
        }

        foreach ($value as $key => $val) {
            // TODO: allow additional keys that are valid event_keys in the calendar being used
            if (false === array_key_exists($key, $this->HolyDaysOfObligation)) {
                throw new ValidationException("Invalid key `{$key}` in parameter `holydays_of_obligation`, valid keys are: " . implode(', ', array_keys($this->HolyDaysOfObligation)));
            }

            if (gettype($val) !== 'boolean') {
                $val = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if (null === $val) {
                    throw new ValidationException("Invalid value for key `{$key}` in parameter `holydays_of_obligation`, valid values are boolean `true` and `false`");
                }
            }

            /** @var bool $val */
            $this->HolyDaysOfObligation[$key] = $val;
        }
    }

    /**
     * Validates parameter values that are expected to be strings.
     * Produces a 400 Bad Request error if the value is not a string
     */
    private function validateStringValue(string $key, mixed $value): string
    {
        if (gettype($value) !== 'string') {
            throw new ValidationException("Expected value of type String for parameter `{$key}`, instead found type " . gettype($value));
        }

        $filteredValue = filter_var($value, FILTER_SANITIZE_SPECIAL_CHARS);
        if (!$filteredValue) {
            throw new ValidationException("Could not correctly sanitize the value for parameter `{$key}`");
        }

        /** @var string */
        return $filteredValue;
    }

    /**
     * Initialize the CalendarParams object from the path parameters of the request.
     * Expected path parameters are:
     * 1) nation, diocese, group or year: a string indicating whether a national or diocesan calendar or a group of dioceses is requested, or an integer indicating the year for which the General Roman calendar should be calculated
     * 2) (when 1 is a string) a string indicating the national or diocesan calendar or the group of dioceses to produce
     * 3) (when 1 is a string) an integer indicating the year for which the national or diocesan calendar should be calculated
     * @param string[] $requestPathParams
     */
    public function initParamsFromRequestPath(array $requestPathParams): void
    {
        $numPathParts = count($requestPathParams);
        if ($numPathParts > 0) {
            $params = [];
            if ($numPathParts === 1) {
                if (
                    false === is_numeric($requestPathParams[0])
                    || false === ctype_digit($requestPathParams[0])
                ) {
                    throw new ValidationException('path parameter expected to represent Year value but did not have type Integer or numeric String');
                } else {
                    $params['year'] = (int) $requestPathParams[0];
                }
            } elseif ($numPathParts > 3) {
                throw new ValidationException('Expected at least one and at most three path parameters, instead found ' . $numPathParts);
            } else {
                if (false === in_array($requestPathParams[0], ['nation', 'diocese', 'group'])) {
                    throw new ValidationException("Invalid value `{$requestPathParams[0]}` for path parameter in position 1,"
                        . ' the first parameter should have a value of `nation`, `diocese` or `group`');
                } else {
                    if ($requestPathParams[0] === 'nation') {
                        $params['national_calendar'] = (string) $requestPathParams[1];
                    } elseif ($requestPathParams[0] === 'diocese') {
                        $params['diocesan_calendar'] = (string) $requestPathParams[1];
                    } else {
                        $this->validateDiocesanGroupPathParam((string) $requestPathParams[1]);
                    }
                }
                if ($numPathParts === 3) {
                    if (
                        false === in_array(gettype($requestPathParams[2]), ['string', 'integer'])
                        || (
                            gettype($requestPathParams[2]) === 'string'
                            && (
                                false === is_numeric($requestPathParams[2])
                                || false === ctype_digit($requestPathParams[2])
                            )
                        )
                    ) {
                        throw new ValidationException('path parameter expected to represent Year value but did not have type Integer or numeric String: found type ' . gettype($requestPathParams[2]));
                    } else {
                        $params['year'] = (int) $requestPathParams[2];
                    }
                }
            }
            if (count($params)) {
                $this->setParams($params);
            }
        }
    }

    /**
     * Validate the group id of a `/calendar/group/{group_id}` path, and set the group's nation as the national calendar.
     *
     * Groups belong to the Roman rite only. The group file is authoritative for what is served; whether its members
     * agree with it is reported by the handler, not refused here.
     *
     * @throws ValidationException When the requested rite is not the Roman rite (400).
     * @throws NotFoundException When there is no group with that id, or the id is not a group id (404).
     * @throws ServiceUnavailableException When the group file cannot be read (503).
     */
    private function validateDiocesanGroupPathParam(string $value): void
    {
        if ($this->Rite !== Rite::ROMAN) {
            throw new ValidationException(
                "Diocesan groups belong to the Roman rite; there is no group `{$value}` in the {$this->Rite->value} rite."
            );
        }

        try {
            $group = ( new DiocesanGroupRepository() )->find($value);
        } catch (\ValueError | \RuntimeException | \JsonException $e) {
            throw new ServiceUnavailableException("The file of the diocesan group `{$value}` could not be read.", $e);
        }

        if (null === $group) {
            throw new NotFoundException("There is no diocesan group `{$value}`.");
        }

        try {
            $this->validateNationalCalendarParam($group->nation);
        } catch (ValidationException $e) {
            // The client asked for the group, not for its nation: a nation the API does not know is an error in our data
            throw new ServiceUnavailableException("The diocesan group `{$value}` belongs to the nation `{$group->nation}`, which has no national calendar.", $e);
        }
        $this->DiocesanCalendar  = null;
        $this->DiocesanGroup     = $group->id;
        $this->diocesanGroupData = $group;
    }

    /**
     * The group of dioceses requested, or null when the request is not for a group.
     */
    public function diocesanGroup(): ?DiocesanGroupData
    {
        return $this->diocesanGroupData;
    }

    /**
     * Sets the liturgical rite for which the calendar should be calculated.
     *
     * @param Rite $rite the liturgical rite (ROMAN or AMBROSIAN)
     */
    public function setRite(Rite $rite): void
    {
        $this->Rite = $rite;
    }

    /**
     * Cross-field validation of the rite against the requested calendar, year, and
     * locale. Roman accepts every calendar shape, the full year range, and every
     * locale the API supports. The Ambrosian rite has no national layer, starts at
     * 1976 (the first reformed Ambrosian Missal), and has liturgical books in only
     * the locales its `/calendars` metadata declares. Diocese/rite mismatches (e.g.
     * requesting a Roman diocese under the Ambrosian rite, or vice versa) are
     * rejected earlier, by {@see CalendarParams::validateDiocesanCalendarParam()},
     * which is rite-scoped against the diocese's declared `rite` metadata rather than
     * a hardcoded whitelist. Throws ValidationException (HTTP 400) on
     * mismatch. Must be called after the rite, calendar, year, and locale are all set.
     *
     * @throws ValidationException
     */
    public function validateRiteCompatibility(): void
    {
        if ($this->Rite === Rite::ROMAN) {
            return;
        }

        if ($this->NationalCalendar !== null) {
            throw new ValidationException(
                'The Ambrosian rite has no national calendars; request the comune ambrosiano (`/calendar/ambrosian`) or one of its dioceses.'
            );
        }

        if ($this->Year < self::AMBROSIAN_YEAR_LOWER_LIMIT) {
            throw new ValidationException(sprintf(
                'The Ambrosian rite is only available from %d onward (the first reformed Ambrosian Missal); requested year %d.',
                self::AMBROSIAN_YEAR_LOWER_LIMIT,
                $this->Year
            ));
        }

        $this->validateLocaleAgainstRite();
    }

    /**
     * Rejects a `locale` the requested rite has no liturgical books for (issue #761).
     *
     * `validateLocaleParam()` above can only check the API-wide {@see LitLocale} set,
     * since it runs before the calendar is known; this is the rite-scoped half, and it
     * makes the endpoint honour what `/calendars` already declares. Applies equally to
     * the comune (`/calendar/ambrosian`) and the diocesan routes
     * (`/calendar/ambrosian/diocese/{id}`), which declare the same locales — the
     * diocesan route previously downgraded an unsupported locale to the diocese's first
     * declared locale in {@see \LiturgicalCalendar\Api\Handlers\CalendarHandler::updateSettingsBasedOnDiocesanCalendar()}
     * rather than saying so.
     *
     * Only an explicit `locale` parameter reaches this check as a rejection: an
     * `Accept-Language` header is negotiated against the same set in
     * {@see \LiturgicalCalendar\Api\Handlers\CalendarHandler::handle()} before it is
     * folded into the parameters, so a header that asks for an unsupported language
     * degrades to the Latin default instead of failing the request.
     *
     * @throws ValidationException
     */
    private function validateLocaleAgainstRite(): void
    {
        if (CalendarMetadataProvider::riteSupportsLocale($this->Rite, $this->Locale)) {
            return;
        }

        throw new ValidationException(sprintf(
            'Invalid value `%s` for parameter `locale`: the `%s` rite has liturgical books only in: %s.',
            $this->Locale,
            $this->Rite->value,
            implode(', ', CalendarMetadataProvider::localesForRite($this->Rite))
        ));
    }
}
