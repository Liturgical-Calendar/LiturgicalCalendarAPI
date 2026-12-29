<?php

namespace LiturgicalCalendar\Api\Enum;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Models\MissalsPath\MissalMetadata;
use LiturgicalCalendar\Api\Router;

/**
 * Enum class for the different Roman Missals that are used in the Liturgical Calendar API.
 * This class provides methods to check if a given missal_id is valid, get the name of a Roman Missal,
 * get the path to the JSON file containing the sanctorale data for a Roman Missal,
 * get the path to the i18n directory for the sanctorale of a Roman Missal,
 * and get the year limits for a Roman Missal.
 *
 * @phpstan-type RomanMissalMetadata array{
 *     missal_id:string,
 *     name:string,
 *     region:string,
 *     locales:string[],
 *     year_limits:array{since_year:int,until_year?:int},
 *     year_published:int
 * }
 */
class RomanMissal
{
    public const EDITIO_TYPICA_1970                 = 'EDITIO_TYPICA_1970';
    public const REIMPRESSIO_EMENDATA_1971          = 'EDITIO_TYPICA_1971';
    public const EDITIO_TYPICA_SECUNDA_1975         = 'EDITIO_TYPICA_1975';
    public const EDITIO_TYPICA_TERTIA_2002          = 'EDITIO_TYPICA_2002';
    public const EDITIO_TYPICA_TERTIA_EMENDATA_2008 = 'EDITIO_TYPICA_2008';

    public const USA_EDITION_1974         = 'US_1974';
    public const USA_EDITION_1985         = 'US_1985';
    public const USA_EDITION_2011         = 'US_2011';
    public const ITALY_EDITION_1983       = 'IT_1983';
    public const ITALY_EDITION_2020       = 'IT_2020';
    public const NETHERLANDS_EDITION_1978 = 'NL_1978';
    public const CANADA_EDITION_2011      = 'CA_2011';
    public const CANADA_EDITION_2016      = 'CA_2016';
    public const FRANCE_EDITION_2021      = 'FR_2021';
    public const POLAND_EDITION_1986      = 'PL_1986';

    /**
     * The values of the Roman Missal enumeration constants.
     * This array is used to check if a given missal_id is a valid Roman Missal enumeration constant.
     * @static
     * @var string[]
     * @see \LiturgicalCalendar\Api\Enum\RomanMissal::isValid()
     */
    private static array $values = [
        'EDITIO_TYPICA_1970',
        'EDITIO_TYPICA_1971',
        'EDITIO_TYPICA_1975',
        'EDITIO_TYPICA_2002',
        'EDITIO_TYPICA_2008',
        'US_1974',
        'US_1985',
        'US_2011',
        'IT_1983',
        'IT_2020',
        'NL_1978',
        'CA_2011',
        'CA_2016',
        'FR_2021',
        'PL_1986'
    ];

    /**
     * An associative array of the Roman Missal names, where the key is the value of a Roman Missal constant.
     * This array is used to get the name of a Roman Missal given its id.
     * @static
     * @var array<string,string>
     * @see \LiturgicalCalendar\Api\Enum\RomanMissal::getName()
     */
    private static array $names = [
        self::EDITIO_TYPICA_1970                 => 'Editio Typica 1970',
        self::REIMPRESSIO_EMENDATA_1971          => 'Reimpressio Emendata 1971',
        self::EDITIO_TYPICA_SECUNDA_1975         => 'Editio Typica Secunda 1975',
        self::EDITIO_TYPICA_TERTIA_2002          => 'Editio Typica Tertia 2002',
        self::EDITIO_TYPICA_TERTIA_EMENDATA_2008 => 'Editio Typica Tertia Emendata 2008',
        self::USA_EDITION_1974                   => '1974 Sacramentary issued by the NCCB',
        self::USA_EDITION_1985                   => '1985 Sacramentary issued by the NCCB',
        self::USA_EDITION_2011                   => '2011 Roman Missal issued by the USCCB',
        self::ITALY_EDITION_1983                 => 'Messale Romano ed. 1983 pubblicata dalla CEI',
        self::ITALY_EDITION_2020                 => 'Messale Romano ed. 2020 pubblicata dalla CEI',
        self::NETHERLANDS_EDITION_1978           => 'Romeins Missaal ed. 1978 goedgekeurd door de Nederlandse bisschoppenconferentie',
        self::CANADA_EDITION_2011                => '2011 Roman Missal issued by the CCCB',
        self::CANADA_EDITION_2016                => '2016 Roman Missal issued by the CCCB',
        self::FRANCE_EDITION_2021                => 'Missel romain éd. 2021 approuvé par la Conférence des évêques de France',
        self::POLAND_EDITION_1986                => 'Mszał rzymski dla diecezji polskich, wyd. 1986'
    ];

    /**
     * An associative array of the JSON file paths, where the key is the value of a Roman Missal constant.
     * This array is used to get the path to the JSON file containing the sanctorale data for a Roman Missal.
     * @static
     * @var array<string,string|false>
     * @see \LiturgicalCalendar\Api\Enum\RomanMissal::getSanctoraleFileName()
     */
    private static array $jsonFiles = [
        self::EDITIO_TYPICA_1970                 => '/propriumdesanctis_1970/propriumdesanctis_1970.json',
        self::REIMPRESSIO_EMENDATA_1971          => false,
        self::EDITIO_TYPICA_SECUNDA_1975         => false,
        self::EDITIO_TYPICA_TERTIA_2002          => '/propriumdesanctis_2002/propriumdesanctis_2002.json',
        self::EDITIO_TYPICA_TERTIA_EMENDATA_2008 => '/propriumdesanctis_2008/propriumdesanctis_2008.json',
        self::USA_EDITION_1974                   => '/propriumdesanctis_US_1974/propriumdesanctis_US_1974.json',
        self::USA_EDITION_1985                   => '/propriumdesanctis_US_1985/propriumdesanctis_US_1985.json',
        self::USA_EDITION_2011                   => '/propriumdesanctis_US_2011/propriumdesanctis_US_2011.json',
        self::ITALY_EDITION_1983                 => '/propriumdesanctis_IT_1983/propriumdesanctis_IT_1983.json',
        self::ITALY_EDITION_2020                 => false,
        self::NETHERLANDS_EDITION_1978           => false,
        self::CANADA_EDITION_2011                => false,
        self::CANADA_EDITION_2016                => false,
        self::FRANCE_EDITION_2021                => false,
        self::POLAND_EDITION_1986                => false
    ];

    /**
     * An associative array of the i18n file paths, where the key is the value of a Roman Missal constant.
     * This array is used to get the path to the i18n directory for the sanctorale of a Roman Missal.
     * @static
     * @var array<string,string|false>
     * @see \LiturgicalCalendar\Api\Enum\RomanMissal::getSanctoraleI18nFilePath()
     */
    private static array $i18nPath = [
        self::EDITIO_TYPICA_1970                 => '/propriumdesanctis_1970/i18n/',
        self::REIMPRESSIO_EMENDATA_1971          => false,
        self::EDITIO_TYPICA_SECUNDA_1975         => false,
        self::EDITIO_TYPICA_TERTIA_2002          => '/propriumdesanctis_2002/i18n/',
        self::EDITIO_TYPICA_TERTIA_EMENDATA_2008 => '/propriumdesanctis_2008/i18n/',
        self::USA_EDITION_1974                   => '/propriumdesanctis_US_1974/i18n/',
        self::USA_EDITION_1985                   => '/propriumdesanctis_US_1985/i18n/',
        self::USA_EDITION_2011                   => '/propriumdesanctis_US_2011/i18n/',
        self::ITALY_EDITION_1983                 => '/propriumdesanctis_IT_1983/i18n/',
        self::ITALY_EDITION_2020                 => false,
        self::NETHERLANDS_EDITION_1978           => false,
        self::CANADA_EDITION_2011                => false,
        self::CANADA_EDITION_2016                => false,
        self::FRANCE_EDITION_2021                => false,
        self::POLAND_EDITION_1986                => false
    ];

    /**
     * An associative array of the lectionary file paths, where the key is the value of a Roman Missal constant.
     * This array is used to get the path to the JSON file containing the lectionary data for a Roman Missal.
     * @static
     * @var array<string,string|false>
     * @see \LiturgicalCalendar\Api\Enum\RomanMissal::getLectionaryFilePath()
     */
    private static array $lectionaryPath = [
        self::EDITIO_TYPICA_1970                 => false,
        self::REIMPRESSIO_EMENDATA_1971          => false,
        self::EDITIO_TYPICA_SECUNDA_1975         => false,
        self::EDITIO_TYPICA_TERTIA_2002          => false,
        self::EDITIO_TYPICA_TERTIA_EMENDATA_2008 => false,
        self::USA_EDITION_1974                   => false,
        self::USA_EDITION_1985                   => false,
        self::USA_EDITION_2011                   => '/propriumdesanctis_US_2011/lectionary/',
        self::ITALY_EDITION_1983                 => '/propriumdesanctis_IT_1983/lectionary/',
        self::ITALY_EDITION_2020                 => false,
        self::NETHERLANDS_EDITION_1978           => false,
        self::CANADA_EDITION_2011                => false,
        self::CANADA_EDITION_2016                => false,
        self::FRANCE_EDITION_2021                => false,
        self::POLAND_EDITION_1986                => false
    ];

    /**
     * An associative array of the year limits, where the key is the value of a Roman Missal constant
     * and the value is an associative array with the properties 'since_year' and optionally 'until_year'.
     * This array is used to get the year limits for a Roman Missal.
     * @static
     * @var array<string,array{since_year:int,until_year?:int}>
     * @see \LiturgicalCalendar\Api\Enum\RomanMissal::getYearLimits()
     */
    private static array $yearLimits = [
        self::EDITIO_TYPICA_1970                 => [ 'since_year' => 1970 ],
        self::REIMPRESSIO_EMENDATA_1971          => [ 'since_year' => 1971 ],
        self::EDITIO_TYPICA_SECUNDA_1975         => [ 'since_year' => 1975 ],
        self::EDITIO_TYPICA_TERTIA_2002          => [ 'since_year' => 2002 ],
        self::EDITIO_TYPICA_TERTIA_EMENDATA_2008 => [ 'since_year' => 2008 ],
        self::USA_EDITION_1974                   => [ 'since_year' => 1974, 'until_year' => 1986 ],
        self::USA_EDITION_1985                   => [ 'since_year' => 1985, 'until_year' => 2012 ],
        self::USA_EDITION_2011                   => [ 'since_year' => 2011 ],
        //the liturgical events applied in the '83 edition were incorporated into the Latin 2002 edition,
        //therefore we no longer need to apply them after the year 2002 since the Latin edition takes precedence
        self::ITALY_EDITION_1983                 => [ 'since_year' => 1983, 'until_year' => 2002 ],
        self::ITALY_EDITION_2020                 => [ 'since_year' => 2020 ],
        self::NETHERLANDS_EDITION_1978           => [ 'since_year' => 1979 ],
        self::CANADA_EDITION_2011                => [ 'since_year' => 2011 ],
        self::CANADA_EDITION_2016                => [ 'since_year' => 2016 ],
        //in use since Advent 2021, obligatory since Palm Sunday 2022
        self::FRANCE_EDITION_2021                => [ 'since_year' => 2022 ],
        self::POLAND_EDITION_1986                => [ 'since_year' => 1986 ]
    ];

    /**
     * The day from which an edition is in force (#1325): the day its decree makes it binding or, where the decree only
     * allows its use "as soon as published", the First Sunday of Advent after its confirmation. Each sanctorale
     * celebration of the edition applies when its own date is in force, and from that day the edition's names apply
     * and the previous edition's name overrides and notes stop (#1262). An edition not listed here is taken to be in
     * force from 1 January of its `since_year`.
     *
     * - EDITIO_TYPICA_1970: Prot. 166/70; its sanctorale is the Calendarium Romanum (1969), in force from 1 January 1970.
     * - EDITIO_TYPICA_TERTIA_2002: Prot. 143/00/L, "incipere autem vigebit in Sollemnitate Corporis et Sanguinis Domini
     *   anno 2000" (Thursday 22 June 2000).
     * - EDITIO_TYPICA_TERTIA_EMENDATA_2008: Prot. N. 652/08/L of 8 June 2008 (Notitiae 44 [2008], pp. 175-176),
     *   "vigere autem incipiet a die 1 mensis novembris 2008".
     * - USA_EDITION_1974: neither the decree nor the copyright page gives a day it enters into use, so it is in force from
     *   its publication, dated by the latest day its copyright page prints: the confirmation of the Congregation for
     *   Divine Worship of 4 February 1974 (Prot. 1762/73) (#1331).
     * - USA_EDITION_1985: likewise, from the day of the revision to the Latin 1975 edition its copyright page prints,
     *   1 March 1985 (#1331).
     * - USA_EDITION_2011: USCCB decree of publication of 15 August 2010, "enters into use [...] as of the First Sunday of
     *   Advent, November 27, 2011".
     * - ITALY_EDITION_1983: CEI Prot. 745/83, "si potrà adoperare appena pubblicato", confirmed by Prot. CD 1045/83 of
     *   29 June 1983: the First Sunday of Advent 1983.
     * - ITALY_EDITION_2020: CEI Prot. 551/19, "diventerà obbligatorio dal 4 aprile 2021" (Easter 2021).
     *
     * @var array<string,string>
     */
    private static array $inUseFrom = [
        self::EDITIO_TYPICA_1970                 => '1970-01-01',
        self::EDITIO_TYPICA_TERTIA_2002          => '2000-06-22',
        self::EDITIO_TYPICA_TERTIA_EMENDATA_2008 => '2008-11-01',
        self::USA_EDITION_1974                   => '1974-02-04',
        self::USA_EDITION_1985                   => '1985-03-01',
        self::USA_EDITION_2011                   => '2011-11-27',
        self::ITALY_EDITION_1983                 => '1983-11-27',
        self::ITALY_EDITION_2020                 => '2021-04-04'
    ];

    /**
     * The day from which an edition is no longer in force, exclusive (#1325). An edition not listed here ends on
     * 1 January of its `until_year`, if it has one.
     *
     * - ITALY_EDITION_1983: its sanctorale ends where the Latin 2002 edition starts, which took its celebrations into
     *   the General Roman Calendar.
     * - USA_EDITION_1974, USA_EDITION_1985: each ends where the next US edition starts (#1331).
     *
     * @var array<string,string>
     */
    private static array $inUseUntil = [
        self::USA_EDITION_1974   => '1985-03-01',
        self::USA_EDITION_1985   => '2011-11-27',
        self::ITALY_EDITION_1983 => '2000-06-22'
    ];

    /**
     * The editions that ARE typical editions: the normative bases from which the national editions
     * are computed as deltas.
     *
     * Declared, not inferred. This used to be `str_starts_with($missal_id, 'EDITIO_TYPICA_')`, which
     * made the id spelling load-bearing — the same coupling that let a folder name decide a missal's
     * identity (#953). The list happens to agree with the prefix today; that is a fact about these
     * five ids, not a rule to rely on.
     *
     * @var string[]
     */
    private static array $editioTypicaIds = [
        self::EDITIO_TYPICA_1970,
        self::REIMPRESSIO_EMENDATA_1971,
        self::EDITIO_TYPICA_SECUNDA_1975,
        self::EDITIO_TYPICA_TERTIA_2002,
        self::EDITIO_TYPICA_TERTIA_EMENDATA_2008,
    ];


    /**
     * Check if a given missal_id is a valid Roman Missal enumeration constant.
     *
     * @param string $missal_id the missal_id to check
     * @return bool true if the missal_id is a valid Roman Missal enumeration constant, false otherwise
     */
    public static function isValid(string $missal_id): bool
    {
        return in_array($missal_id, self::$values);
    }

    /**
     * Checks if a given value is an editio typica: the normative base edition of a rite,
     * from which regional missals of that rite are computed as deltas. This is a statement
     * about authority, not language.
     *
     * @param string $missal_id the value to check
     * @return bool true if the value is an editio typica, false otherwise
     */
    public static function isEditioTypica(string $missal_id): bool
    {
        return in_array($missal_id, self::$values, true) && in_array($missal_id, self::$editioTypicaIds, true);
    }

    /**
     * The region a missal's events are filed under.
     *
     * `VA` for a typical edition (it is not nation-specific); otherwise the nation code that
     * prefixes the id. Previously duplicated inline in produceMetadata() and in
     * MissalsHandler::resolveSanctoraleTarget().
     *
     * @param string $missal_id the id of the Roman Missal
     * @return string the region the Roman Missal is filed under
     * @throws ValidationException if missal_id is not valid
     */
    public static function regionFor(string $missal_id): string
    {
        if (false === self::isValid($missal_id)) {
            throw new ValidationException('Invalid missal_id: ' . $missal_id);
        }

        return self::isEditioTypica($missal_id) ? 'VA' : explode('_', $missal_id)[0];
    }

    /**
     * Gets the name of the Roman Missal corresponding to the given Missal id.
     *
     * @param string $missal_id the id of the Roman Missal
     * @return string the name of the Roman Missal
     * @throws ValidationException if missal_id is not valid
     */
    public static function getName(string $missal_id): string
    {
        if (false === self::isValid($missal_id)) {
            throw new ValidationException('Invalid missal_id: ' . $missal_id);
        }
        return self::$names[$missal_id];
    }

    /**
     * Gets the path to the JSON file containing the sanctorale data for the given Roman Missal.
     *
     * @param string $missal_id the id of the Roman Missal
     * @return string|false the path to the JSON file, or false if the Roman Missal does not have any JSON data, or null if missal_id not valid
     */
    public static function getSanctoraleFileName(string $missal_id): string|false
    {
        if (false === self::isValid($missal_id)) {
            throw new ValidationException('Invalid missal_id: ' . $missal_id);
        }
        return is_string(self::$jsonFiles[$missal_id])
            ? JsonData::MISSALS_FOLDER->path() . self::$jsonFiles[$missal_id]
            : false;
    }

    /**
     * Gets the path to the i18n directory for the sanctorale of the given Roman Missal.
     *
     * @param string $missal_id the id of the Roman Missal
     * @return string|false the path to the i18n directory, or false if the Roman Missal does not have any i18n data, or null if missal_id not valid
     */
    public static function getSanctoraleI18nFilePath(string $missal_id): string|false
    {
        if (false === self::isValid($missal_id)) {
            throw new ValidationException('Invalid missal_id: ' . $missal_id);
        }
        return is_string(self::$i18nPath[$missal_id])
            ? JsonData::MISSALS_FOLDER->path() . self::$i18nPath[$missal_id]
            : false;
    }

    /**
     * Gets the path to the lectionary directory for the given Roman Missal.
     *
     * @param string $missal_id the id of the Roman Missal
     * @return string|false the path to the lectionary directory, or false if the Roman Missal does not have any lectionary data, or null if missal_id not valid
     */
    public static function getLectionaryFilePath(string $missal_id): string|false
    {
        if (false === self::isValid($missal_id)) {
            throw new ValidationException('Invalid missal_id: ' . $missal_id);
        }
        return is_string(self::$lectionaryPath[$missal_id])
            ? JsonData::MISSALS_FOLDER->path() . self::$lectionaryPath[$missal_id]
            : false;
    }

    /**
     * Gets the year limits for the given Roman Missal.
     *
     * @param string $missal_id the id of the Roman Missal
     * @return array{since_year:int,until_year?:int} an associative array of the year limits
     *   for the given Roman Missal, with properties named 'since_year' and optionally 'until_year',
     *   or null if missal_id not valid
     */
    public static function getYearLimits(string $missal_id): array
    {
        if (false === self::isValid($missal_id)) {
            throw new ValidationException('Invalid missal_id: ' . $missal_id);
        }
        return self::$yearLimits[$missal_id];
    }

    /**
     * The day from which an edition is in force, at midnight UTC: the day listed in {@see self::$inUseFrom}, or else
     * 1 January of its `since_year`.
     */
    public static function getInUseFrom(string $missal_id): \DateTimeImmutable
    {
        return self::utcDay(self::$inUseFrom[$missal_id] ?? sprintf('%04d-01-01', self::getYearLimits($missal_id)['since_year']));
    }

    /**
     * The day from which an edition is no longer in force (exclusive), at midnight UTC: the day listed in
     * {@see self::$inUseUntil}, or else 1 January of its `until_year`; null when it is still in force.
     */
    public static function getInUseUntil(string $missal_id): ?\DateTimeImmutable
    {
        if (array_key_exists($missal_id, self::$inUseUntil)) {
            return self::utcDay(self::$inUseUntil[$missal_id]);
        }
        $untilYear = self::getYearLimits($missal_id)['until_year'] ?? null;
        return $untilYear === null ? null : self::utcDay(sprintf('%04d-01-01', $untilYear));
    }

    /**
     * Whether an edition is in force on a day (its calendar day in UTC): from its first day, and before its end.
     */
    public static function isInForceOn(string $missal_id, \DateTimeInterface $date): bool
    {
        $day   = self::utcDay(( new \DateTimeImmutable('@' . $date->getTimestamp()) )->format('Y-m-d'));
        $until = self::getInUseUntil($missal_id);
        return self::getInUseFrom($missal_id) <= $day && ( $until === null || $day < $until );
    }

    /**
     * Whether an edition is in force on at least one day of a civil year.
     */
    public static function isInForceDuringYear(string $missal_id, int $year): bool
    {
        $until = self::getInUseUntil($missal_id);
        return (int) self::getInUseFrom($missal_id)->format('Y') <= $year
            && ( $until === null || self::utcDay(sprintf('%04d-01-01', $year)) < $until );
    }

    /**
     * The in-force days of an edition as the `/missals` response gives them (#1325): `in_force_from`, and
     * `in_force_until` once the edition has an end, each as Y-m-d.
     *
     * @return array{in_force_from:string,in_force_until?:string}
     */
    public static function inForceDays(string $missal_id): array
    {
        $days  = ['in_force_from' => self::getInUseFrom($missal_id)->format('Y-m-d')];
        $until = self::getInUseUntil($missal_id);
        if ($until !== null) {
            $days['in_force_until'] = $until->format('Y-m-d');
        }
        return $days;
    }

    private static function utcDay(string $ymd): \DateTimeImmutable
    {
        return new \DateTimeImmutable($ymd, new \DateTimeZone('UTC'));
    }

    /**
     * The folder of a national edition's data, whether or not it has a sanctorale of its own: its name overrides
     * (`name_overrides/`) and curator notes (`notes/`) live there (#1262, #1270). It is outside the missals tree,
     * whose folders each hold a sanctorale (composer lint:missals).
     */
    public static function getEditionFolder(string $missal_id): string
    {
        if (false === self::isValid($missal_id) || str_starts_with($missal_id, 'EDITIO_TYPICA_')) {
            throw new ValidationException('Not a national Roman Missal edition: ' . $missal_id);
        }
        return JsonData::MISSAL_EDITIONS_FOLDER->path() . '/' . $missal_id;
    }

    /**
     * Gets an array of all the valid Roman Missal enumeration constants.
     *
     * @return string[] an array of all the valid Roman Missal enumeration constants
     */
    public static function getMissalIds(): array
    {
        return self::$values;
    }

    /**
     * Gets an array of all the editio typica enumeration constants: the normative base
     * editions from which regional missals of the same rite are computed as deltas.
     *
     * @return string[] an array of all the editio typica enumeration constants
     */
    public static function getEditioTypicaIds(): array
    {
        return array_values(array_filter(self::$values, static fn (string $missal_id): bool => self::isEditioTypica($missal_id)));
    }

    /**
     * This method was used by the /calendars route, to add metadata about the Roman Missals,
     * however we have created the /missals route which also produces this metadata
     * using however a different approach, by globbing the data directory.
     *
     * @param bool $obj whether to return an array of metadata objects or an array of associative arrays
     *
     * @return array<string,MissalMetadata|RomanMissalMetadata> an array of metadata objects or associative arrays each describing a Roman Missal,
     *      with the following properties:
     *      - `missal_id`: the value of the enumeration constant for the Roman Missal
     *      - `name`: the name of the Roman Missal
     *      - `region`: the region for which the Roman Missal is intended
     *      - `locales`: an array of the locales for which i18n data is available
     *      - `year_limits`: an object with two properties:
     *          - `since_year`: the year since when the Roman Missal is to be used
     *          - `until_year`: the year until when the Roman Missal is to be used (null if no end year is specified)
     *      - `year_published`: the year when the Roman Missal was published
     */
    public static function produceMetadata($obj = true): array
    {
        $metadata = [];
        foreach (self::getMissalIds() as $missal_id) {
            $i18n_path = self::getSanctoraleI18nFilePath($missal_id);
            $locales   = [];
            if ($i18n_path) {
                $iterator = new \DirectoryIterator("glob://$i18n_path*.json");
                foreach ($iterator as $file) {
                    $locales[] = $file->getBasename('.json');
                }
            }

            $region = self::regionFor($missal_id);

            $metadata[$missal_id] = [
                'missal_id'      => $missal_id,
                'name'           => self::getName($missal_id),
                'region'         => $region,
                'locales'        => $locales,
                'year_limits'    => self::$yearLimits[$missal_id],
                'year_published' => self::$yearLimits[$missal_id]['since_year'],
                'api_path'       => self::getSanctoraleFileName($missal_id) ? Router::$apiPath . "/missals/$missal_id" : null
            ] + self::inForceDays($missal_id);

            if ($obj) {
                $metadata[$missal_id] = MissalMetadata::fromArray($metadata[$missal_id]);
            }
        }
        return $metadata;
    }
}
