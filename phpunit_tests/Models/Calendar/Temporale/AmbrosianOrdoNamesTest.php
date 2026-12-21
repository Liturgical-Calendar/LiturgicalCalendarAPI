<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar\Temporale;

use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\Temporale\AmbrosianTemporale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The Ambrosian weekday and Sunday names the engine composes must be the titles the Archdiocese of Milan's daily ordo
 * prints (chiesadimilano.it/almanacco/letture-rito-ambrosiano/), day by day, for every year the snapshot covers.
 *
 * The fixture holds one title per day, July 2021 to December 2026, with the URL it was read from. Names that come
 * from source data (the proper temporale, the sanctorale) are not compared here: for those the Missal wins (#1221).
 */
#[CoversClass(AmbrosianTemporale::class)]
#[Group('slow')]
final class AmbrosianOrdoNamesTest extends TestCase
{
    use AmbrosianTemporaleHarnessTrait;

    private const string FIXTURE = __DIR__ . '/../../../fixtures/ambrosian/ordo-titles-2021-2026.json';

    private const string WEEKDAY = '(Lunedì|Martedì|Mercoledì|Giovedì|Venerdì|Sabato)';

    /**
     * Each family of names the engine composes, as the regular expression its (normalised) ordo title matches.
     *
     * @var array<string, string>
     */
    private const array FAMILIES = [
        'advent-weekdays'          => '/^' . self::WEEKDAY . ' della [IVX]+ settimana di Avvento$/u',
        'prenatal-ferie'           => '/^[IVX]+ Feria prenatalizia «dell’Accolto»$/u',
        'christmas-time'           => '/^([IVX]+ Giorno dell’Ottava del Natale del Signore|' . self::WEEKDAY . ' del tempo di Natale|'
            . 'Domenica dopo il Natale del Signore|[IVX]+ Feria dopo l’Epifania|' . self::WEEKDAY . ' dopo l’Epifania)$/u',
        'after-epiphany-weekdays'  => '/^' . self::WEEKDAY . ' della settimana (della [IVX]+|della penultima|dell’ultima) Domenica dopo l’Epifania$/u',
        'sundays-after-epiphany'   => '/^([IVX]+|Penultima|Ultima) Domenica dopo l’Epifania$/u',
        'lent-weekdays'            => '/^' . self::WEEKDAY . ' della [IVX]+ settimana di Quaresima$/u',
        'holy-week'                => '/^(Lunedì|Martedì|Mercoledì) della Settimana autentica$/u',
        'easter-weekdays'          => '/^(' . self::WEEKDAY . ' della [IVX]+ settimana di Pasqua|' . self::WEEKDAY . ' dopo l’Ascensione)$/u',
        'after-pentecost'          => '/^' . self::WEEKDAY . ' della settimana (dopo Pentecoste|della [IVX]+ Domenica dopo Pentecoste)$/u',
        'sundays-after-pentecost'  => '/^[IVX]+ Domenica dopo Pentecoste$/u',
        'martyrdom'                => '/^' . self::WEEKDAY . ' della settimana della (Domenica che precede il|[IVX]+ Domenica dopo il) Martirio di san Giovanni il Precursore$/u',
        'sundays-after-martyrdom'  => '/^(Domenica che precede il|[IVX]+ Domenica dopo il) Martirio di san Giovanni il Precursore$/u',
        'dedication'               => '/^' . self::WEEKDAY . ' della settimana (dopo la Dedicazione|della [IVX]+ Domenica dopo la Dedicazione)$/u',
        'sundays-after-dedication' => '/^[IVX]+ Domenica dopo la Dedicazione$/u',
        'last-week'                => '/^' . self::WEEKDAY . ' dell’ultima settimana dell’anno liturgico$/u',
    ];

    /**
     * The families whose names already match the ordo. Each task of the #1221 plan adds the families it fixes, so the
     * suite stays green at every commit; with AMBROSIAN_ORDO_ALL=1 every family is checked.
     *
     * @var list<string>
     */
    private const array FAMILIES_DONE = [
        'advent-weekdays',
        'prenatal-ferie',
        'christmas-time',
        'after-epiphany-weekdays',
        'sundays-after-epiphany',
        'lent-weekdays',
        'holy-week',
        'easter-weekdays',
        'after-pentecost',
        'sundays-after-pentecost',
        'martyrdom',
        'sundays-after-martyrdom',
        'dedication',
        'sundays-after-dedication',
        'last-week',
    ];

    /**
     * Titles that look temporal but are not composed by the engine: their names come from source data, where the
     * Missal wins over the ordo (#1221). Listed so that a composed title no family matches cannot hide among them.
     *
     * @var list<string>
     */
    private const array FROM_DATA = [
        '/^[IVX]+ Domenica di (Avvento|Quaresima|Pasqua)$/u',
        '/^Domenica (dell’Incarnazione|delle Palme|di Pasqua|di Pentecoste|dopo l’Ascensione|in albis depositis|all’inizio di Quaresima|di inizio Quaresima)$/u',
        '/^Domenica (della Samaritana|di Abramo|del cieco|di Lazzaro|della [Dd]ivina [Cc]lemenza|del [Pp]erdono)$/u',
        '/^(Ottava del Natale del Signore|Epifania del Signore|Ascensione del Signore|Messa domenicale prenatalizia)$/u',
        '/^(' . self::WEEKDAY . ' in albis( depositis)?|[IVX]+ Giorno dell’Ottava di Pasqua)$/u',
        '/^(Giovedì|Venerdì|Sabato) della Settimana autentica$/u',
    ];

    /**
     * Days the comparison leaves out, by title pattern, each for the reason given.
     *
     * @var array<string, string>
     */
    private const array EXCLUDED = [
        // 26–28 December: the ordo heads the day with the octave day and gives the saint below; the engine places the
        // saint's feast on the day. A precedence question, filed separately (#1221).
        '/^(II|III|IV) Giorno (dell’Ottava )?del Natale del Signore$/u'                              => 'octave days 26–28 December',
        // One-off slips the ordo itself contradicts on the neighbouring days.
        '/^' . self::WEEKDAY . ' della [IVX]+ Domenica di (Quaresima|Pentecoste|dopo Pentecoste)$/u' => 'slip: "settimana della" missing',
        '/^' . self::WEEKDAY . ' della [IVX]+ Domenica dopo Pentecoste$/u'                           => 'slip: "settimana della" missing',
        '/Tempo Ordinario/u'                                                                         => 'slip: Roman-rite wording',
        // Forms of single years that the ordo has since dropped, with no counterpart to normalise them to.
        '/^' . self::WEEKDAY . ' della [IVX]+ settimana dopo la Dedicazione$/u'                      => 'November 2024 only',
        '/^' . self::WEEKDAY . ' dell’ultima settimana dopo l’Epifania$/u'                           => 'February 2024 only',
        '/^' . self::WEEKDAY . ' prima della Dedicazione$/u'                                         => '2021–2022 only',
        // A Sunday from 29 to 31 December: the engine places no event on it yet. Filed with the octave days (#1221).
        '/^Domenica nell’Ottava del Natale del Signore$/u'                                           => 'Sunday within the Christmas octave',
        // 24 December: the ordo heads the morning Mass, not the day.
        '/^Messa feriale al mattino$/u'                                                              => '24 December morning Mass',
    ];

    /**
     * Single days the ordo heads wrongly, by date, each for the reason given.
     *
     * @var array<string, string>
     */
    private const array EXCLUDED_DATES = [
        '2023-02-03' => 'a Friday the ordo heads "Mercoledì"',
        '2023-05-13' => 'an Easter Saturday the ordo heads "… di Quaresima"',
        '2021-08-22' => 'Sunday XIII headed "XII"; the week around it is XII before, XIII after',
        '2021-11-06' => '"dopo Pentecoste" in the weeks after the Dedication; the day before reads "dopo la Dedicazione"',
        '2022-08-11' => 'headed week "X" between days of week IX',
        '2022-09-24' => '"dopo Pentecoste" in the weeks after the Martyrdom; the days around read "dopo il martirio"',
        '2022-09-28' => '"dopo Pentecoste" in the weeks after the Martyrdom; the days around read "dopo il martirio"',
        '2025-07-30' => 'headed week "VIII" between days of week VII',
        '2026-08-16' => 'a Sunday carrying the next day\'s title ("Lunedì …"), repeated on 17 August',
    ];

    /**
     * Events whose names come from the Missal's data, not from the engine: on their days the ordo's title is not
     * compared, because for data the Missal wins (#1221). Differences between the two are reported separately.
     *
     * @var list<string>
     */
    private const array FROM_DATA_KEYS = [
        'AshesMonday',
        'SabatoTradSymb',
        'MaryMotherChurch',
        'ImmaculateHeart',
    ];

    /** @var array<int, array<string, list<LiturgicalEvent>>> events of each year, by date */
    private static array $byDate = [];

    /**
     * The ordo's spelling varies between years and days; these rewrite each variant to the current form (#1221 spec,
     * "Where the ordo is inconsistent").
     */
    private static function normalise(string $date, string $title): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        $title = rtrim($title, '.');
        $title = str_replace('setimana', 'settimana', $title);
        // Earlier years spell some week numbers in words.
        $title = (string) preg_replace_callback(
            '/della (prima|seconda|terza|quarta|quinta|sesta) settimana/u',
            static fn (array $m): string => 'della ' . ['prima' => 'I', 'seconda' => 'II', 'terza' => 'III', 'quarta' => 'IV', 'quinta' => 'V', 'sesta' => 'VI'][$m[1]] . ' settimana',
            $title
        );
        $title = str_replace('di avvento', 'di Avvento', $title);
        $title = (string) preg_replace('/[Mm]artirio di san Giovanni il [Pp]recursore/u', 'Martirio di san Giovanni il Precursore', $title);
        $title = (string) preg_replace('/ ([IVX]+) domenica /u', ' $1 Domenica ', $title);
        $title = (string) preg_replace('/settimana [Aa]utentica/u', 'Settimana autentica', $title);
        $title = str_replace('in Albis', 'in albis', $title);
        $title = (string) preg_replace('/ [Ff]eria prenatalizia [“«]dell’Accolto[”»]/u', ' Feria prenatalizia «dell’Accolto»', $title);
        $title = str_replace('feria dopo l’Epifania', 'Feria dopo l’Epifania', $title);
        $title = (string) preg_replace('/[Gg]iorno dell’[Oo]ttava (di Natale|del Natale del Signore|del Natale)$/u', 'Giorno dell’Ottava del Natale del Signore', $title);
        $title = str_replace('settimana che precede il Martirio', 'settimana della Domenica che precede il Martirio', $title);
        $title = str_replace('settimana della Dedicazione', 'settimana dopo la Dedicazione', $title);
        // Until 2025 the Sunday after the octave was "dopo l’Ottava del Natale"; since 2026 "dopo il Natale".
        $title = str_replace('Domenica dopo l’Ottava del Natale del Signore', 'Domenica dopo il Natale del Signore', $title);
        // In 2022 the Saturday after Epiphany was numbered with the ferie ("II feria"); since 2023 it is named.
        if (1 === preg_match('/^[IVX]+ Feria dopo l’Epifania$/u', $title) && '6' === ( new \DateTimeImmutable($date) )->format('w')) {
            $title = 'Sabato dopo l’Epifania';
        }
        // In 2023 alone the Friday and Saturday after the Ascension kept the week ("della VI settimana di Pasqua").
        $title = (string) preg_replace('/^(Venerdì|Sabato) della VI settimana di Pasqua$/u', '$1 dopo l’Ascensione', $title);
        if ('Feria del tempo di Natale' === $title) {
            // Until 2025 the ordo wrote "Feria"; since then the weekday.
            $weekday = ['Domenica', 'Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato'][(int) ( new \DateTimeImmutable($date) )->format('w')];
            $title   = $weekday . ' del tempo di Natale';
        }
        return $title;
    }

    /**
     * @return list<array{date: string, title: string, url: string}>
     */
    private static function fixture(): array
    {
        $json = file_get_contents(self::FIXTURE);
        self::assertIsString($json);
        /** @var list<array{date: string, title: string, url: string}> $rows */
        $rows = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        return $rows;
    }

    private static function familyOf(string $title): ?string
    {
        foreach (self::FAMILIES as $family => $pattern) {
            if (1 === preg_match($pattern, $title)) {
                return $family;
            }
        }
        return null;
    }

    private static function isExcluded(string $date, string $title): bool
    {
        if (array_key_exists($date, self::EXCLUDED_DATES)) {
            return true;
        }
        foreach (array_keys(self::EXCLUDED) as $pattern) {
            if (1 === preg_match($pattern, $title)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function families(): array
    {
        $families = '1' === getenv('AMBROSIAN_ORDO_ALL') ? array_keys(self::FAMILIES) : self::FAMILIES_DONE;
        if ([] === $families) {
            return ['no family done yet' => ['']];
        }
        $cases = [];
        foreach ($families as $family) {
            $cases[$family] = [$family];
        }
        return $cases;
    }

    #[DataProvider('families')]
    public function testGeneratedNamesMatchTheOrdo(string $family): void
    {
        if ('' === $family) {
            self::assertSame([], array_diff(self::FAMILIES_DONE, array_keys(self::FAMILIES)));
            return;
        }
        self::assertArrayHasKey($family, self::FAMILIES);

        $mismatches = [];
        $compared   = 0;
        foreach (self::fixture() as $row) {
            $title = self::normalise($row['date'], $row['title']);
            if ($family !== self::familyOf($title) || self::isExcluded($row['date'], $title)) {
                continue;
            }
            $year   = (int) substr($row['date'], 0, 4);
            $events = $this->eventsOn($year, $row['date']);
            if (1 === count($events) && in_array($events[0]->event_key, self::FROM_DATA_KEYS, true)) {
                continue;
            }
            ++$compared;
            if (1 !== count($events)) {
                $mismatches[] = sprintf('%s: %s | %d events: %s', $row['date'], $title, count($events), implode(' / ', array_map(static fn (LiturgicalEvent $e): string => $e->event_key, $events)));
                continue;
            }
            if ($events[0]->name !== $title) {
                $mismatches[] = sprintf('%s: %s | %s (%s)', $row['date'], $title, $events[0]->name, $events[0]->event_key);
            }
        }
        self::assertGreaterThan(0, $compared, "No ordo day of the family {$family} was compared.");
        self::assertSame([], $mismatches, sprintf('%d of %d days of %s differ from the ordo (expected | actual)', count($mismatches), $compared, $family));
    }

    /**
     * Every title that looks like a temporal day is either a composed family, a name from data, or excluded with a
     * reason: a composed day no family matches would otherwise go unchecked.
     */
    public function testEveryTemporalTitleIsClassified(): void
    {
        $unclassified = [];
        foreach (self::fixture() as $row) {
            $title = self::normalise($row['date'], $row['title']);
            if (1 !== preg_match('/settimana|Domenica|Feria|Giorno|albis|Ottava/u', $title)) {
                continue;
            }
            if (null !== self::familyOf($title) || self::isExcluded($row['date'], $title)) {
                continue;
            }
            foreach (self::FROM_DATA as $pattern) {
                if (1 === preg_match($pattern, $title)) {
                    continue 2;
                }
            }
            $unclassified[] = $row['date'] . ': ' . $title;
        }
        self::assertSame([], $unclassified);
    }

    /**
     * The temporale events the engine places on a day, without vigil Masses.
     *
     * @return list<LiturgicalEvent>
     */
    private function eventsOn(int $year, string $date): array
    {
        if (!isset(self::$byDate[$year])) {
            self::$byDate[$year] = [];
            foreach ($this->runEngineEvents($year) as $event) {
                if (true === $event->is_vigil_mass) {
                    continue;
                }
                self::$byDate[$year][$event->date->format('Y-m-d')][] = $event;
            }
        }
        return self::$byDate[$year][$date] ?? [];
    }
}
