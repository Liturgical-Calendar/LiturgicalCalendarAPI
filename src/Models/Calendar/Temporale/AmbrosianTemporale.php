<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Calendar\Temporale;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitEventType;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\LitSeason;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\LatinUtils;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Utilities;

/**
 * Ambrosian-rite temporale engine (2024 edition, major mobile-anchor block).
 *
 * Mirrors RomanTemporale's scope: it dates the contiguous major mobile block of
 * the Ambrosian liturgical year (Advent through Christ the King) drawn from the
 * Ambrosian Proprium de Tempore, and adds the events to the shared calendar.
 * The after-Epiphany / after-Pentecost Sunday-numbering and weekday fill are
 * handler-level (like Roman Ordinary-Time numbering) and are NOT computed here.
 *
 * Re-runnable per civil year; holds no per-request state between calls.
 */
final class AmbrosianTemporale implements TemporaleEngine
{
    /** The feast that divides the weeks after Pentecost, as the Milan ordo names it. */
    private const string MARTYRDOM_IT = 'Martirio di san Giovanni il Precursore';

    /**
     * Event keys whose Ambrosian season differs from the rite-agnostic
     * {@see LitSeason::forEventKey()} classification and must be stamped
     * AFTER_PENTECOST locally.
     *
     * `ChristKing` is the last Sunday after the Dedication in the Ambrosian rite but the
     * last Sunday of Ordinary Time in the Roman. The five Pentecost-anchored celebrations
     * fall in the Ambrosian tempo dopo Pentecoste, while `forEventKey()`'s default branch
     * returns ORDINARY_TIME for them (correctly, for the Roman rite). `forEventKey()` is
     * shared with the Roman /temporale endpoint and must not be changed.
     */
    private const array AFTER_PENTECOST_SEASON_OVERRIDES = [
        'ChristKing',
        'MaryMotherChurch',
        'Trinity',
        'CorpusChristi',
        'SacredHeart',
        'ImmaculateHeart',
    ];

    public function buildTemporale(TemporaleContext $ctx): void
    {
        $this->calculateAdvent($ctx);
        $this->calculateChristmasEpiphany($ctx);
        $this->calculateLent($ctx);
        $this->calculateEasterCycle($ctx);
        $this->calculateAfterPentecostAnchors($ctx);
        $this->calculateAfterEpiphanySundays($ctx);
        $this->calculateAfterEpiphanyWeekdays($ctx);
        $this->calculateAfterPentecostSundays($ctx);
        $this->calculateAfterPentecostWeekdays($ctx);
        $this->calculateAdventWeekdays($ctx);
        $this->calculateChristmasWeekdays($ctx);
        $this->calculateChristmasSundayAfterOctave($ctx);
        $this->calculateChristmasJanuaryWeekdays($ctx);
        $this->calculateLentWeekdays($ctx);
        $this->calculateEasterWeekdays($ctx);
    }

    /**
     * Dates an entry of the Ambrosian Proprium de Tempore, creates the
     * LiturgicalEvent and adds it to the calendar, then stamps the Ambrosian
     * season onto it.
     *
     * The create itself is the shared {@see TemporaleContext::createPropriumDeTemporeEvent()};
     * this wrapper exists only for the `stampSeason()` step, which the Roman
     * engine has no equivalent of. The stamp must stay *after* the event is
     * added, exactly as in the pre-fold code.
     *
     * @param ?string   $key  The key of the event in the Ambrosian Proprium de Tempore
     * @param ?DateTime $date The event's date; `null` when the entry is dated elsewhere
     * @param TemporaleContext $ctx The shared temporale context
     * @return LiturgicalEvent The newly created LiturgicalEvent
     */
    private function createPropriumDeTemporeLiturgicalEventByKey(?string $key, ?DateTime $date, TemporaleContext $ctx): LiturgicalEvent
    {
        $event = $ctx->createPropriumDeTemporeEvent($key, $date);
        $this->stampSeason($event);
        return $event;
    }

    /**
     * Stamp the Ambrosian liturgical season onto an event from its key. Called on
     * every event the engine creates, because the Roman
     * `LiturgicalEventCollection::setSeasonsAndHolyDaysOfObligation()` cannot run
     * for the Ambrosian rite (it requires an AshWednesday event and knows only the
     * six Roman seasons).
     *
     * Event keys listed in {@see self::AFTER_PENTECOST_SEASON_OVERRIDES} are
     * locally reclassified to AFTER_PENTECOST because their Ambrosian season
     * differs from the rite-agnostic `LitSeason::forEventKey()` default (which is
     * correct for the Roman rite and must not be changed there).
     */
    private function stampSeason(LiturgicalEvent $event): void
    {
        $event->liturgical_season = in_array($event->event_key, self::AFTER_PENTECOST_SEASON_OVERRIDES, true)
            ? LitSeason::AFTER_PENTECOST
            : LitSeason::forEventKey($event->event_key);
    }

    /**
     * Advent I anchor: the Sunday strictly after Nov 11 (St Martin).
     * Single source of truth so calculateAdvent() and the Christ-the-King
     * anchor cannot drift when the deferred Nov-11-on-Sunday edge is implemented.
     */
    private function adventOne(int $year): DateTime
    {
        return DateTime::fromFormat('11-11-' . $year)->modify('next Sunday');
    }

    /**
     * Advent — 6 Sundays. Advent I = the Sunday strictly after Nov 11 (St Martin);
     * Advent II–VI follow at weekly intervals. Advent VI = "dell'Incarnazione /
     * della Divina Maternità". The Nov-11-on-Sunday edge is deferred (spec §4).
     */
    private function calculateAdvent(TemporaleContext $ctx): void
    {
        $year    = $ctx->params->Year;
        $advent1 = $this->adventOne($year);
        for ($i = 1; $i <= 6; $i++) {
            $key  = 'Advent' . $i;
            $date = ( clone $advent1 )->add(new \DateInterval('P' . ( ( $i - 1 ) * 7 ) . 'D'));
            $this->createPropriumDeTemporeLiturgicalEventByKey($key, $date, $ctx);
        }
    }

    /**
     * Christmas (Dec 25), Circoncisione (Jan 1, octave day), Epiphany (fixed Jan 6),
     * and Baptism of the Lord (Sunday after Jan 6). Ambrosian Epiphany has no
     * date-option logic; the Dec 26–28 vigil shift is deferred (spec §4).
     */
    private function calculateChristmasEpiphany(TemporaleContext $ctx): void
    {
        $year = $ctx->params->Year;

        $this->createPropriumDeTemporeLiturgicalEventByKey('Christmas', DateTime::fromFormat('25-12-' . $year), $ctx);

        $this->createPropriumDeTemporeLiturgicalEventByKey('Circoncisione', DateTime::fromFormat('1-1-' . $year), $ctx);

        $epiphany = DateTime::fromFormat('6-1-' . $year);
        $this->createPropriumDeTemporeLiturgicalEventByKey('Epiphany', $epiphany, $ctx);

        $this->createPropriumDeTemporeLiturgicalEventByKey('BaptismLord', ( clone $epiphany )->modify('next Sunday'), $ctx);
    }

    /**
     * Lent — begins on a Sunday (Lent I = Easter − 42d); NO Ash Wednesday. Ashes
     * are imposed the Monday after Lent I. Lent II–V are the named Sundays
     * (Samaritana / Abramo / Cieco / Lazzaro, naming from data). Palm Sunday =
     * Easter − 7d; Sabato "in traditione symboli" = the Saturday before it
     * (Easter − 8d). Aliturgical Lenten Fridays are weekday-fill (deferred).
     */
    private function calculateLent(TemporaleContext $ctx): void
    {
        $year = $ctx->params->Year;

        $lent1 = Utilities::calcGregEaster($year)->sub(new \DateInterval('P' . ( 6 * 7 ) . 'D'));
        for ($i = 1; $i <= 5; $i++) {
            $key  = 'Lent' . $i;
            $date = ( clone $lent1 )->add(new \DateInterval('P' . ( ( $i - 1 ) * 7 ) . 'D'));
            $this->createPropriumDeTemporeLiturgicalEventByKey($key, $date, $ctx);
        }

        $this->createPropriumDeTemporeLiturgicalEventByKey('AshesMonday', ( clone $lent1 )->add(new \DateInterval('P1D')), $ctx);

        $this->createPropriumDeTemporeLiturgicalEventByKey('PalmSun', Utilities::calcGregEaster($year)->sub(new \DateInterval('P7D')), $ctx);

        $this->createPropriumDeTemporeLiturgicalEventByKey('SabatoTradSymb', Utilities::calcGregEaster($year)->sub(new \DateInterval('P8D')), $ctx);
    }

    /**
     * Easter cycle: Triduum (Easter − 3..−1), Easter, the octave "in albis"
     * (Easter + 1..6), Easter Sundays II–VII (Easter + 1..6 weeks), Ascension
     * (Easter + 39d, Thursday) and Pentecost (Easter + 49d). The Ambrosian rite
     * keeps Ascension on Thursday; the Ascension request param has no effect.
     */
    private function calculateEasterCycle(TemporaleContext $ctx): void
    {
        $year = $ctx->params->Year;

        $this->createPropriumDeTemporeLiturgicalEventByKey('HolyThurs', Utilities::calcGregEaster($year)->sub(new \DateInterval('P3D')), $ctx);
        $this->createPropriumDeTemporeLiturgicalEventByKey('GoodFri', Utilities::calcGregEaster($year)->sub(new \DateInterval('P2D')), $ctx);
        $this->createPropriumDeTemporeLiturgicalEventByKey('EasterVigil', Utilities::calcGregEaster($year)->sub(new \DateInterval('P1D')), $ctx);
        $this->createPropriumDeTemporeLiturgicalEventByKey('Easter', Utilities::calcGregEaster($year), $ctx);

        $octaveKeys = ['MonOctaveEaster', 'TueOctaveEaster', 'WedOctaveEaster', 'ThuOctaveEaster', 'FriOctaveEaster', 'SatOctaveEaster'];
        foreach ($octaveKeys as $offset => $key) {
            $this->createPropriumDeTemporeLiturgicalEventByKey($key, Utilities::calcGregEaster($year)->add(new \DateInterval('P' . ( $offset + 1 ) . 'D')), $ctx);
        }

        for ($i = 2; $i <= 7; $i++) {
            $key = 'Easter' . $i;
            $this->createPropriumDeTemporeLiturgicalEventByKey($key, Utilities::calcGregEaster($year)->add(new \DateInterval('P' . ( 7 * ( $i - 1 ) ) . 'D')), $ctx);
        }

        $this->createPropriumDeTemporeLiturgicalEventByKey('Ascension', Utilities::calcGregEaster($year)->add(new \DateInterval('P39D')), $ctx);

        $this->createPropriumDeTemporeLiturgicalEventByKey('Pentecost', Utilities::calcGregEaster($year)->add(new \DateInterval('P49D')), $ctx);
    }

    /**
     * After-Pentecost anchors: Dedication of the Duomo di Milano (3rd Sunday of
     * October), Christ the King (the Sunday before Advent I = the last Sunday
     * after the Dedication), and the five Pentecost-anchored celebrations --
     * Mary Mother of the Church, the Most Holy Trinity, Corpus Christi, the
     * Sacred Heart, and the Immaculate Heart of Mary -- each placed as an
     * Easter-offset anchor via {@see self::placeEasterOffsetAnchor()}. The
     * after-Pentecost Sunday-numbering / sub-block fill is handler-level and
     * deferred (see plan Global Constraints).
     */
    private function calculateAfterPentecostAnchors(TemporaleContext $ctx): void
    {
        $year = $ctx->params->Year;

        // 3rd Sunday of October = 1st Sunday on/after Oct 1, plus 2 weeks.
        $firstSundayOct = DateTime::fromFormat('1-10-' . $year);
        if (false === LiturgicalEventCollection::dateIsSunday($firstSundayOct)) {
            $firstSundayOct = $firstSundayOct->modify('next Sunday');
        }
        $dedication = ( clone $firstSundayOct )->add(new \DateInterval('P14D'));
        $this->createPropriumDeTemporeLiturgicalEventByKey('DedicationDuomo', $dedication, $ctx);

        // Christ the King = the Sunday before Advent I (Advent I = Sunday after Nov 11).
        $advent1    = $this->adventOne($year);
        $christKing = ( clone $advent1 )->sub(new \DateInterval('P7D'));
        $this->createPropriumDeTemporeLiturgicalEventByKey('ChristKing', $christKing, $ctx);

        // Pentecost-anchored celebrations (calendario ambrosiano, praenotanda pp. LXXV, LXXVII).
        // Placed here, before calculateAfterPentecostSundays() and calculateAfterPentecostWeekdays(),
        // so both passes see these days as occupied: numberSundayBlock() skips an occupied Sunday
        // while still incrementing its ordinal (Trinity therefore consumes the I domenica dopo
        // Pentecoste and the later numbering is unaffected), and fillFerialWeekdays() skips
        // occupied weekdays. Offsets are from Easter; Pentecost itself is Easter + 49.
        $this->placeEasterOffsetAnchor('MaryMotherChurch', 50, $ctx); // Lunedì dopo Pentecoste
        $this->placeEasterOffsetAnchor('Trinity', 56, $ctx);          // I domenica dopo Pentecoste
        $this->placeEasterOffsetAnchor('CorpusChristi', 60, $ctx);    // Giovedì successivo
        $this->placeEasterOffsetAnchor('SacredHeart', 68, $ctx);      // Venerdì dopo la II domenica
        $this->placeEasterOffsetAnchor('ImmaculateHeart', 69, $ctx);  // Sabato dopo la II domenica
    }

    /**
     * Place one Easter-anchored celebration `$easterOffset` days after Easter Sunday,
     * unless the Proprium de Tempore entry's `since_year`/`until_year` gate excludes
     * the requested year.
     */
    private function placeEasterOffsetAnchor(string $key, int $easterOffset, TemporaleContext $ctx): void
    {
        if (false === $this->isInForce($key, $ctx)) {
            return;
        }

        $date = Utilities::calcGregEaster($ctx->params->Year)
            ->add(new \DateInterval('P' . $easterOffset . 'D'));
        $this->createPropriumDeTemporeLiturgicalEventByKey($key, $date, $ctx);
    }

    /**
     * True when the Proprium de Tempore entry for `$key` is in force for the requested
     * year, i.e. when its optional `since_year`/`until_year` limits admit it.
     */
    private function isInForce(string $key, TemporaleContext $ctx): bool
    {
        if (false === $ctx->propriumDeTempore->offsetExists($key)) {
            throw new ServiceUnavailableException("isInForce requires a key from the Proprium de Tempore, instead got $key");
        }

        $event = $ctx->propriumDeTempore[$key];
        $year  = $ctx->params->Year;

        if (null !== $event->since_year && $year < $event->since_year) {
            return false;
        }

        // until_year is exclusive, as in every layer
        return null === $event->until_year || $year < $event->until_year;
    }

    /**
     * Martyrdom of St John the Baptist (n. 42a): Aug 29, postponed to Sep 1 when
     * Aug 29 falls on a Sunday.
     */
    private function martyrdomAnchor(int $year): DateTime
    {
        $aug29 = DateTime::fromFormat('29-8-' . $year);
        return LiturgicalEventCollection::dateIsSunday($aug29) ? DateTime::fromFormat('1-9-' . $year) : $aug29;
    }

    /**
     * Shared boundary anchors for the three after-Pentecost sub-blocks (n. 42),
     * consumed by both the Sunday numbering and the ferial fill so their block
     * boundaries stay aligned: Pentecost (Easter + 49d), the 1st Sunday after the
     * Martyrdom (Aug 29, postponed to Sep 1 when Aug 29 is a Sunday), the Dedication
     * of the Duomo (must already be placed), and Advent I. Each call returns fresh
     * DateTime objects.
     *
     * @return array{pentecost: DateTime, martyrdomSun: DateTime, dedication: DateTime, advent1: DateTime}
     */
    private function afterPentecostSubBlockBoundaries(TemporaleContext $ctx): array
    {
        $year = $ctx->params->Year;
        return [
            'pentecost'    => Utilities::calcGregEaster($year)->add(new \DateInterval('P49D')),
            'martyrdomSun' => ( clone $this->martyrdomAnchor($year) )->modify('next Sunday'),
            'dedication'   => $ctx->cal->getLiturgicalEvent('DedicationDuomo')->date
                ?? throw new ServiceUnavailableException('DedicationDuomo anchor must be placed before the after-Pentecost sub-blocks'),
            'advent1'      => $this->adventOne($year),
        ];
    }

    /**
     * After-Pentecost Sundays (n. 42), in three sub-blocks with per-block numbering:
     *   (a) dopo Pentecoste     — 1st Sunday after Pentecost … Sat before the 1st Sunday after the Martyrdom
     *   (b) dopo il Martirio    — that Sunday … Sat before the Dedication (3rd Sunday of October)
     *   (c) dopo la Dedicazione — 1st Sunday after the Dedication … Sat before Advent I (ends at Christ the King)
     * DedicationDuomo and ChristKing are anchors already placed; Sundays already in
     * the calendar are skipped, so those two are not re-emitted as numbered Sundays.
     */
    private function calculateAfterPentecostSundays(TemporaleContext $ctx): void
    {
        ['pentecost' => $pentecost, 'martyrdomSun' => $martyrdomSun, 'dedication' => $dedication, 'advent1' => $advent1]
            = $this->afterPentecostSubBlockBoundaries($ctx);

        // (a) dopo Pentecoste
        $this->numberSundayBlock(
            $ctx,
            'AfterPentecost',
            ( clone $pentecost )->modify('next Sunday'),
            $martyrdomSun,
            fn (int $ordinal, DateTime $sunday): string => $this->afterPentecostSundayName($ordinal, $sunday, $martyrdomSun)
        );
        // (b) dopo il Martirio
        $this->numberSundayBlock(
            $ctx,
            'AfterPentecostMartyrdom',
            clone $martyrdomSun,
            $dedication,
            fn (int $ordinal, DateTime $sunday): string => $this->numberedSundayName($ordinal, 'dopo il ' . self::MARTYRDOM_IT, 'post Decollationem')
        );
        // (c) dopo la Dedicazione
        $this->numberSundayBlock(
            $ctx,
            'AfterPentecostDedication',
            ( clone $dedication )->modify('next Sunday'),
            $advent1,
            fn (int $ordinal, DateTime $sunday): string => $this->numberedSundayName($ordinal, 'dopo la Dedicazione', 'post Dedicationem')
        );
    }

    /**
     * Emit consecutive numbered Sundays [$firstSunday, $endExclusive) under $keyStem,
     * numbering from 1, skipping Sundays already occupied by an anchor. $nameBuilder
     * is the per-block localized name builder (see below), invoked with the ordinal.
     *
     * @param \Closure(int, DateTime): string $nameBuilder
     */
    private function numberSundayBlock(TemporaleContext $ctx, string $keyStem, DateTime $firstSunday, DateTime $endExclusive, \Closure $nameBuilder): void
    {
        $ordinal = 1;
        $sunday  = clone $firstSunday;
        while ($sunday < $endExclusive) {
            if (false === $ctx->cal->inCalendar($sunday)) {
                $this->synthesizeSunday($ctx, $keyStem . $ordinal, clone $sunday, $nameBuilder($ordinal, clone $sunday));
            }
            $ordinal++;
            $sunday = ( clone $sunday )->modify('next Sunday');
        }
    }

    /**
     * Create a synthesized numbered Sunday (not drawn from the Proprium de Tempore
     * data file): a dominical FEAST_LORD in green, season-stamped from its key.
     * Used for the after-Epiphany and after-Pentecost Sunday blocks whose exact
     * names/numbering are validated against a published ordo in a later plan.
     */
    private function synthesizeSunday(TemporaleContext $ctx, string $key, DateTime $date, string $name): LiturgicalEvent
    {
        $event               = new LiturgicalEvent($name, $date, LitColor::GREEN, LitEventType::MOBILE, LitGrade::FEAST_LORD);
        $event->is_dominical = true;
        $ctx->cal->addLiturgicalEvent($key, $event);
        $this->stampSeason($event);
        return $event;
    }

    /**
     * After-Epiphany Sundays (n. 40): every Sunday strictly after BaptismLord
     * (the Sunday after Jan 6) and strictly before Lent I (Easter − 42d).
     * Numbered from 2 — BaptismLord is the block's 1st Sunday.
     */
    private function calculateAfterEpiphanySundays(TemporaleContext $ctx): void
    {
        $year    = $ctx->params->Year;
        $baptism = DateTime::fromFormat('6-1-' . $year)->modify('next Sunday');
        $lent1   = Utilities::calcGregEaster($year)->sub(new \DateInterval('P' . ( 6 * 7 ) . 'D'));

        $ordinal = 2;
        $sunday  = ( clone $baptism )->modify('next Sunday');
        while ($sunday < $lent1) {
            $key = 'AfterEpiphany' . $ordinal;
            $this->synthesizeSunday($ctx, $key, clone $sunday, $this->afterEpiphanySundayName($sunday, $ordinal, $lent1));
            $ordinal++;
            $sunday = ( clone $sunday )->modify('next Sunday');
        }
    }

    /**
     * Localized display name for an after-Epiphany Sunday, e.g. (it) "II domenica
     * dopo l'Epifania", (la) "Dominica II post Epiphaniam". Exact ordo wording is
     * validated in a later plan.
     */
    private function afterEpiphanySundayName(DateTime $sunday, int $ordinal, DateTime $lent1): string
    {
        $last = $this->lastSundaysBeforeLent($sunday, $lent1);
        if (LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE) {
            return 'Dominica ' . ( $last ?? LatinUtils::romanNumeral($ordinal) ) . ' post Epiphaniam';
        }
        return match ($last) {
            'penultima' => 'Penultima Domenica dopo l’Epifania',
            'ultima'    => 'Ultima Domenica dopo l’Epifania',
            default     => LatinUtils::romanNumeral($ordinal) . ' Domenica dopo l’Epifania',
        };
    }

    /**
     * The ordo names the last two Sundays after Epiphany by their place before Lent, not by number: 'penultima' for
     * the second Sunday before Lent I, 'ultima' for the Sunday before it, null for the others.
     */
    private function lastSundaysBeforeLent(DateTime $sunday, DateTime $lent1): ?string
    {
        return match (intdiv((int) $sunday->diff($lent1)->days, 7)) {
            2       => 'penultima',
            1       => 'ultima',
            default => null,
        };
    }

    /**
     * An after-Epiphany feria, named after the Sunday that opens its week, as the Milan ordo names it: "Sabato della
     * settimana della IV Domenica dopo l’Epifania", "… della penultima Domenica …", "… dell’ultima Domenica …". The
     * Baptism of the Lord is Sunday I. The Latin is derived in the 1981 Missal's frame: "Sabbato post Dominicam IV
     * post Epiphaniam", "Feria II post Dominicam ultimam post Epiphaniam".
     */
    private function afterEpiphanyWeekdayName(DateTime $date, DateTime $baptism, DateTime $lent1, TemporaleContext $ctx): string
    {
        $sunday   = ( clone $date )->modify('last Sunday');
        $last     = $this->lastSundaysBeforeLent($sunday, $lent1);
        $ordinal  = LatinUtils::romanNumeral($this->afterEpiphanyWeekNumber($date, $baptism) - 1);
        $sundayIt = match ($last) {
            'penultima' => 'della penultima',
            'ultima'    => 'dell’ultima',
            default     => 'della ' . $ordinal,
        };
        $sundayLa = null === $last ? $ordinal : $last . 'm'; // post Dominicam penultimam, ultimam
        return $this->weekOfSundayName($date, $sundayIt . ' Domenica dopo l’Epifania', $sundayLa . ' post Epiphaniam', $ctx);
    }

    /**
     * Fill ferial weekdays over [$from, $to), skipping Sundays and any date already
     * occupied (Sundays, anchors). Each free ferial day becomes a WEEKDAY event,
     * season-stamped from its key. $keyBuilder(DateTime $date): string produces the
     * event key; $nameBuilder(DateTime $date): string the display name. On Lenten
     * Fridays, when $lentenAliturgicalFridays is true, is_aliturgical is set.
     *
     * @param callable(DateTime):string $keyBuilder
     * @param callable(DateTime):string $nameBuilder
     */
    private function fillFerialWeekdays(TemporaleContext $ctx, DateTime $from, DateTime $to, LitColor $color, callable $keyBuilder, callable $nameBuilder, bool $lentenAliturgicalFridays = false): void
    {
        $day = clone $from;
        while ($day < $to) {
            $isSunday = (int) $day->format('N') === 7;
            if (false === $isSunday && false === $ctx->cal->inCalendar($day)) {
                $key   = $keyBuilder($day);
                $name  = $nameBuilder($day);
                $event = new LiturgicalEvent($name, clone $day, $color, LitEventType::MOBILE, LitGrade::WEEKDAY);
                if ($lentenAliturgicalFridays && (int) $day->format('N') === 5) {
                    $event->is_aliturgical = true;
                }
                $ctx->cal->addLiturgicalEvent($key, $event);
                $this->stampSeason($event);
            }
            $day = ( clone $day )->add(new \DateInterval('P1D'));
        }
    }

    /** English weekday name (Monday…Saturday) for locale-independent keys. */
    private function englishWeekday(DateTime $date): string
    {
        return match ((int) $date->format('N')) {
            1       => 'Monday',
            2       => 'Tuesday',
            3       => 'Wednesday',
            4       => 'Thursday',
            5       => 'Friday',
            6       => 'Saturday',
            default => 'Sunday',
        };
    }

    /**
     * Localized ferial name with the week in Roman numerals, as the Milan ordo and the Missale Ambrosianum (1981) print
     * it: (it) "Martedì della I settimana di Quaresima", (la) "Feria III hebdomadæ I Quadragesimæ". When $weekNumber is
     * null the week clause is omitted.
     */
    private function weekdayName(DateTime $date, string $seasonPhraseIt, string $seasonPhraseLa, ?int $weekNumber, TemporaleContext $ctx): string
    {
        if (LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE) {
            $feria = LatinUtils::LATIN_DAYOFTHEWEEK[$date->format('w')]; // e.g. "Feria II"
            if (null === $weekNumber) {
                return sprintf('%s %s', $feria, $seasonPhraseLa);
            }
            return sprintf('%s hebdomadæ %s %s', $feria, LatinUtils::romanNumeral($weekNumber), $seasonPhraseLa);
        }
        $weekday = $ctx->localeDateFormatter->getDayOfTheWeekFormatter()->format($date->format('U'));
        $weekday = Utilities::ucfirst($weekday);
        if (null === $weekNumber) {
            return sprintf('%s %s', $weekday, $seasonPhraseIt);
        }
        return sprintf('%s della %s settimana %s', $weekday, LatinUtils::romanNumeral($weekNumber), $seasonPhraseIt);
    }

    /**
     * After-Epiphany ferie: Monday after Baptism … Saturday before Lent I. First
     * caller of `fillFerialWeekdays()`; keys as `AfterEpiphanyWeekday{N}{EnglishDay}`
     * where N matches the after-Epiphany Sunday numbering (BaptismLord = week 1).
     */
    private function calculateAfterEpiphanyWeekdays(TemporaleContext $ctx): void
    {
        $year    = $ctx->params->Year;
        $baptism = DateTime::fromFormat('6-1-' . $year)->modify('next Sunday');
        $lent1   = Utilities::calcGregEaster($year)->sub(new \DateInterval('P' . ( 6 * 7 ) . 'D'));
        $from    = ( clone $baptism )->add(new \DateInterval('P1D')); // Monday after Baptism
        $this->fillFerialWeekdays(
            $ctx,
            $from,
            $lent1,
            LitColor::GREEN,
            fn (DateTime $d): string => 'AfterEpiphanyWeekday' . $this->afterEpiphanyWeekNumber($d, $baptism) . $this->englishWeekday($d),
            fn (DateTime $d): string => $this->afterEpiphanyWeekdayName($d, $baptism, $lent1, $ctx)
        );
    }

    /**
     * Week number of a ferial day in the after-Epiphany block: the ordinal of the
     * Sunday that closes its week, matching the Sunday numbering (BaptismLord = week 1,
     * so the first Monday after Baptism is week 2).
     */
    private function afterEpiphanyWeekNumber(DateTime $date, DateTime $baptism): int
    {
        $daysSinceBaptism = (int) $baptism->diff($date)->format('%a');
        return (int) floor(( $daysSinceBaptism - 1 ) / 7) + 2;
    }

    /** Advent ferie: Monday after Advent I … Saturday before Christmas; Dec 17(18)–23 are de Exceptáto (n. 39). */
    private function calculateAdventWeekdays(TemporaleContext $ctx): void
    {
        $year = $ctx->params->Year;
        $from = ( clone $this->adventOne($year) )->add(new \DateInterval('P1D'));
        $to   = DateTime::fromFormat('25-12-' . $year); // Christmas (exclusive)
        $this->fillFerialWeekdays(
            $ctx,
            $from,
            $to,
            LitColor::MORELLO,
            // Advent runs Nov->Dec, so day-of-month alone collides (e.g. both Nov 17
            // and Dec 17 fall inside the block); key on month+day ('md') instead so
            // every ferial day gets a distinct key. Season classification only needs
            // the 'AdventWeekday' prefix (LitSeason::ADVENT_PATTERNS), so the exact
            // suffix shape is free.
            fn (DateTime $d): string => 'AdventWeekday' . $d->format('md'),
            fn (DateTime $d): string => $this->adventWeekdayName($d, $ctx)
        );
    }

    /**
     * Ferial name for an Advent weekday, as the Milan ordo and the Missale Ambrosianum (1981) print it:
     * "Martedì della V settimana di Avvento", "Feria III hebdomadæ V Adventus". From 17 to 23 December the ferie
     * before Christmas are numbered I–VI, the Sunday not counted: "IV Feria prenatalizia «dell’Accolto»",
     * "In feriis ante Nativitatem IV" (Missale Ambrosianum 1981, pp. 75–85).
     */
    private function adventWeekdayName(DateTime $date, TemporaleContext $ctx): string
    {
        $isLatin = LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE;
        $md      = (int) $date->format('nd'); // e.g. 1217 for Dec 17
        if ($md >= 1217 && $md <= 1223) {
            $feria = LatinUtils::romanNumeral($this->prenatalFeriaNumber($date));
            return $isLatin
                ? 'In feriis ante Nativitatem ' . $feria
                : $feria . ' Feria prenatalizia «dell’Accolto»';
        }
        $week = intdiv((int) $this->adventOne($ctx->params->Year)->diff($date)->days, 7) + 1;
        return $this->weekdayName($date, 'di Avvento', 'Adventus', $week, $ctx);
    }

    /**
     * The number of a feria before Christmas: the weekdays from 17 December up to this one, the Sunday not counted.
     */
    private function prenatalFeriaNumber(DateTime $date): int
    {
        $number = 0;
        for ($day = DateTime::fromFormat('17-12-' . $date->format('Y')); $day <= $date; $day->modify('+1 day')) {
            if ('0' !== $day->format('w')) {
                ++$number;
            }
        }
        return $number;
    }

    /**
     * The Italian weekday with an initial capital ("Martedì").
     */
    private function italianWeekday(DateTime $date, TemporaleContext $ctx): string
    {
        return Utilities::ucfirst($ctx->localeDateFormatter->getDayOfTheWeekFormatter()->format($date->format('U')));
    }

    /**
     * Christmas ferie: Dec 26 … Dec 31 of the same civil year.
     *
     * The norm's upper bound is "the Saturday before Baptism", but within a
     * single-civil-year engine call Baptism/Circoncisione/Epiphany are always
     * dated in *January of this same $year* (see `calculateChristmasEpiphany()`),
     * i.e. structurally *before* Dec 26 of that same $year, not after it —
     * RomanTemporale's `Epiphany`/`Christmas` follow the identical same-$year
     * convention, and `CalendarHandler::calculateWeekdaysChristmasOctave()`
     * mirrors this exact boundary by stopping its own Christmas-octave weekday
     * fill at `31-12-$year` rather than reaching into January. So the true
     * Dec 26->Baptism span only exists once a caller merges this engine's
     * output for $year with the *next* call's output for $year+1 (whose
     * Circoncisione/Epiphany/BaptismLord anchors land on the correct forward
     * dates) — real cross-year continuity is out of scope here and deferred,
     * like the rest of the handler-level year semantics, to Plan 7. Bounding
     * at Dec 31 keeps this call's output correct and self-contained: it never
     * touches (or spuriously duplicates) the Jan 1 / Jan 6 anchors already
     * placed by `calculateChristmasEpiphany()` for this same $year.
     */
    private function calculateChristmasWeekdays(TemporaleContext $ctx): void
    {
        $year = $ctx->params->Year;
        $from = DateTime::fromFormat('26-12-' . $year);
        $to   = DateTime::fromFormat('1-1-' . ( $year + 1 )); // Dec 31 $year inclusive, exclusive bound
        $this->fillFerialWeekdays(
            $ctx,
            $from,
            $to,
            LitColor::WHITE,
            // Bounded to a single month (Dec), so day-of-month alone would not
            // collide here, but 'md' matches the Advent fill's key shape for
            // consistency and stays collision-safe if the bound ever changes.
            fn (DateTime $d): string => 'ChristmasWeekday' . $d->format('md'),
            fn (DateTime $d): string => $this->christmasOctaveDayName($d)
        );
    }

    /**
     * A day within the octave of Christmas, numbered from Christmas as I: "V Giorno dell’Ottava del Natale del Signore"
     * (Milan ordo), "De V die infra octavam Nativitatis Domini" (Missale Ambrosianum 1981, pp. 107-111).
     */
    private function christmasOctaveDayName(DateTime $date): string
    {
        $day = LatinUtils::romanNumeral((int) $date->format('j') - 24);
        return LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE
            ? 'De ' . $day . ' die infra octavam Nativitatis Domini'
            : $day . ' Giorno dell’Ottava del Natale del Signore';
    }

    /**
     * The n.33 "Domenica dopo l'ottava di Natale" (ambrosian.txt L4749-4750):
     * "L'eventuale domenica tra il 2 e il 5 gennaio è la domenica dopo l'ottava
     * di Natale." Computes the Sunday, if any, in the inclusive window
     * [Jan 2, Jan 5] of the civil year — it exists only when Jan 1 falls on
     * Wed/Thu/Fri/Sat; when Jan 1 is Sun/Mon/Tue there is no such Sunday and no
     * event is created ("eventuale" = possible, not guaranteed). Unlike the
     * other synthesized numbered Sundays this one is WHITE, not GREEN, so it is
     * built directly (like `synthesizeSunday()`) rather than through it. Must
     * run before `calculateChristmasJanuaryWeekdays()` so that helper's
     * `inCalendar()` guard skips this date when it exists.
     */
    private function calculateChristmasSundayAfterOctave(TemporaleContext $ctx): void
    {
        $year = $ctx->params->Year;
        $jan2 = DateTime::fromFormat('2-1-' . $year);
        $jan5 = DateTime::fromFormat('5-1-' . $year);
        $sun  = LiturgicalEventCollection::dateIsSunday($jan2) ? $jan2 : ( clone $jan2 )->modify('next Sunday');
        if ($sun > $jan5) {
            // No Sunday falls within [Jan 2, Jan 5] this year -- "eventuale" not realized.
            return;
        }

        $name = LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE
            ? 'Dominica II post Nativitatem Domini' // Missale Ambrosianum 1981, p. 115
            : 'Domenica dopo il Natale del Signore'; // Milan ordo, 4 January 2026

        $event               = new LiturgicalEvent($name, clone $sun, LitColor::WHITE, LitEventType::MOBILE, LitGrade::FEAST_LORD);
        $event->is_dominical = true;
        $ctx->cal->addLiturgicalEvent('ChristmasSundayAfterOctave', $event);
        $this->stampSeason($event);
    }

    /**
     * January Christmas ferie: Jan 2 … Baptism of the Lord (Sunday after Jan 6),
     * exclusive. `Circoncisione` (Jan 1, before this range), `Epiphany` (Jan 6),
     * `BaptismLord`, and the n.33 `ChristmasSundayAfterOctave` Sunday (when it
     * exists) are all anchors already placed and are skipped by
     * `fillFerialWeekdays()`'s Sunday/`inCalendar()` guards. Must run after
     * `calculateChristmasSundayAfterOctave()` for that skip to take effect.
     */
    private function calculateChristmasJanuaryWeekdays(TemporaleContext $ctx): void
    {
        $year    = $ctx->params->Year;
        $from    = DateTime::fromFormat('2-1-' . $year);
        $baptism = DateTime::fromFormat('6-1-' . $year)->modify('next Sunday');
        $this->fillFerialWeekdays(
            $ctx,
            $from,
            $baptism,
            LitColor::WHITE,
            // Bounded to January, so day-of-month alone would not collide here,
            // but 'md' matches calculateChristmasWeekdays()'s (Dec) key shape for
            // consistency, and the two never collide since the months differ.
            fn (DateTime $d): string => 'ChristmasWeekday' . $d->format('md'),
            fn (DateTime $d): string => $this->christmasJanuaryWeekdayName($d, $ctx)
        );
    }

    /**
     * A January feria of Christmas time. The Milan ordo names those before Epiphany by weekday ("Venerdì del tempo di
     * Natale") and numbers those after it ("III Feria dopo l’Epifania"), except Saturday ("Sabato dopo l’Epifania").
     * The Missale Ambrosianum 1981 has one formulary for each weekday from 2 January, before Epiphany and after it
     * ("IN FERIIS TEMPORIS NATIVITATIS DOMINI", pp. 123-135): "Feria III temporis Nativitatis Domini".
     */
    private function christmasJanuaryWeekdayName(DateTime $date, TemporaleContext $ctx): string
    {
        if (LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE) {
            return LatinUtils::LATIN_DAYOFTHEWEEK[(int) $date->format('w')] . ' temporis Nativitatis Domini';
        }
        $day = (int) $date->format('j');
        if ($day < 7) {
            return $this->italianWeekday($date, $ctx) . ' del tempo di Natale';
        }
        return '6' === $date->format('w')
            ? 'Sabato dopo l’Epifania'
            : LatinUtils::romanNumeral($day - 6) . ' Feria dopo l’Epifania';
    }

    /**
     * A Sunday after Pentecost: "XII Domenica dopo Pentecoste", "Dominica XII post Pentecosten" (Missale Ambrosianum
     * 1981, index of readings). The last one before the Martyrdom of St John is named after it: "Domenica che precede
     * il Martirio di san Giovanni il Precursore" (Milan ordo), "Dominica ante Decollationem" (derived).
     */
    private function afterPentecostSundayName(int $ordinal, DateTime $sunday, DateTime $martyrdomSun): string
    {
        if ($this->isSundayBeforeMartyrdom($sunday, $martyrdomSun)) {
            return $this->isLatin() ? 'Dominica ante Decollationem' : 'Domenica che precede il ' . self::MARTYRDOM_IT;
        }
        return $this->numberedSundayName($ordinal, 'dopo Pentecoste', 'post Pentecosten');
    }

    /** "I Domenica dopo la Dedicazione", "Dominica I post Dedicationem". */
    private function numberedSundayName(int $ordinal, string $phraseIt, string $phraseLa): string
    {
        $numeral = LatinUtils::romanNumeral($ordinal);
        return $this->isLatin() ? 'Dominica ' . $numeral . ' ' . $phraseLa : $numeral . ' Domenica ' . $phraseIt;
    }

    private function isSundayBeforeMartyrdom(DateTime $sunday, DateTime $martyrdomSun): bool
    {
        return ( clone $sunday )->modify('+7 days')->format('Y-m-d') === $martyrdomSun->format('Y-m-d');
    }

    /**
     * A feria named after the Sunday that opens its week: "Sabato della settimana della XII Domenica dopo Pentecoste"
     * (Milan ordo), "Sabbato post Dominicam XII post Pentecosten" (the frame of the Missale Ambrosianum 1981: "Feria VI
     * post dominicam II post Pentecosten", "Feria II post Dominicam II Paschæ"). $sundayIt carries its article
     * ("della XII Domenica …", "dell’ultima Domenica …"); $sundayLa follows "post Dominicam" ("XII post Pentecosten").
     */
    private function weekOfSundayName(DateTime $date, string $sundayIt, string $sundayLa, TemporaleContext $ctx): string
    {
        return $this->isLatin()
            ? $this->latinWeekday($date) . ' post Dominicam ' . $sundayLa
            : $this->italianWeekday($date, $ctx) . ' della settimana ' . $sundayIt;
    }

    /** A feria of the week a feast opens: "Martedì della settimana dopo Pentecoste", "Feria III post Pentecosten". */
    private function weekAfterFeastName(DateTime $date, string $phraseIt, string $phraseLa, TemporaleContext $ctx): string
    {
        return $this->isLatin()
            ? $this->latinWeekday($date) . ' ' . $phraseLa
            : $this->italianWeekday($date, $ctx) . ' della settimana ' . $phraseIt;
    }

    private function isLatin(): bool
    {
        return LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE;
    }

    private function latinWeekday(DateTime $date): string
    {
        return LatinUtils::LATIN_DAYOFTHEWEEK[(int) $date->format('w')];
    }




    /**
     * After-Pentecost ferie (n. 42), across the same three sub-blocks as
     * `calculateAfterPentecostSundays()`, green (`LitColor::GREEN`), from the
     * Monday after Pentecost to the Saturday before Advent I:
     *   (a) dopo Pentecoste     — Monday after Pentecost … Sat before the 1st Sunday after the Martyrdom
     *   (b) dopo il Martirio    — that Sunday's Monday … Sat before the Dedication
     *   (c) dopo la Dedicazione — Monday after the Dedication … Sat before Advent I
     * `DedicationDuomo`, `ChristKing`, and the after-Pentecost Sundays are all
     * anchors already placed and are skipped by `inCalendar()`.
     */
    private function calculateAfterPentecostWeekdays(TemporaleContext $ctx): void
    {
        ['pentecost' => $pentecost, 'martyrdomSun' => $martyrdomSun, 'dedication' => $dedication, 'advent1' => $advent1]
            = $this->afterPentecostSubBlockBoundaries($ctx);

        // (a) dopo Pentecoste — anchored on Pentecost
        $this->fillFerialBlock(
            $ctx,
            ( clone $pentecost )->add(new \DateInterval('P1D')),
            $martyrdomSun,
            $pentecost,
            'AfterPentecostWeekday',
            fn (DateTime $d, int $week): string => match (true) {
                1 === $week => $this->weekAfterFeastName($d, 'dopo Pentecoste', 'post Pentecosten', $ctx),
                $this->isSundayBeforeMartyrdom(( clone $d )->modify('last Sunday'), $martyrdomSun)
                    => $this->weekOfSundayName($d, 'della Domenica che precede il ' . self::MARTYRDOM_IT, 'ante Decollationem', $ctx),
                default => $this->weekOfSundayName($d, 'della ' . LatinUtils::romanNumeral($week - 1) . ' Domenica dopo Pentecoste', LatinUtils::romanNumeral($week - 1) . ' post Pentecosten', $ctx),
            }
        );
        // (b) dopo il Martirio — anchored on the 1st Sunday after the Martyrdom
        $this->fillFerialBlock(
            $ctx,
            ( clone $martyrdomSun )->add(new \DateInterval('P1D')),
            $dedication,
            $martyrdomSun,
            'AfterPentecostMartyrdomWeekday',
            fn (DateTime $d, int $week): string => $this->weekOfSundayName($d, 'della ' . LatinUtils::romanNumeral($week) . ' Domenica dopo il ' . self::MARTYRDOM_IT, LatinUtils::romanNumeral($week) . ' post Decollationem', $ctx)
        );
        // (c) dopo la Dedicazione — anchored on the Dedication Sunday
        $this->fillFerialBlock(
            $ctx,
            ( clone $dedication )->add(new \DateInterval('P1D')),
            $advent1,
            $dedication,
            'AfterPentecostDedicationWeekday',
            fn (DateTime $d, int $week): string => match (true) {
                ( clone $d )->modify('next Sunday')->format('Y-m-d') === $advent1->format('Y-m-d') => $this->isLatin()
                    ? $this->latinWeekday($d) . ' hebdomadæ ultimæ anni liturgici'
                    : $this->italianWeekday($d, $ctx) . ' dell’ultima settimana dell’anno liturgico',
                1 === $week => $this->weekAfterFeastName($d, 'dopo la Dedicazione', 'post Dedicationem', $ctx),
                default     => $this->weekOfSundayName($d, 'della ' . LatinUtils::romanNumeral($week - 1) . ' Domenica dopo la Dedicazione', LatinUtils::romanNumeral($week - 1) . ' post Dedicationem', $ctx),
            }
        );
    }

    /**
     * Fills one after-Pentecost sub-block; $nameBuilder receives each day and its week number within the block (the
     * week the anchor Sunday opens is 1).
     *
     * @param \Closure(DateTime, int): string $nameBuilder
     */
    private function fillFerialBlock(TemporaleContext $ctx, DateTime $from, DateTime $to, DateTime $blockAnchorSunday, string $keyStem, \Closure $nameBuilder): void
    {
        $this->fillFerialWeekdays(
            $ctx,
            $from,
            $to,
            LitColor::GREEN,
            fn (DateTime $d): string => $keyStem . $this->blockWeekNumber($d, $blockAnchorSunday) . $this->englishWeekday($d),
            fn (DateTime $d): string => $nameBuilder($d, $this->blockWeekNumber($d, $blockAnchorSunday))
        );
    }

    /** Week number within an after-Pentecost sub-block: week 1 opens the Monday after $anchorSunday. */
    private function blockWeekNumber(DateTime $date, DateTime $anchorSunday): int
    {
        $daysSince = (int) $anchorSunday->diff($date)->format('%a');
        return (int) floor(( $daysSince - 1 ) / 7) + 1;
    }

    /**
     * Lenten ferie: Lent I (excl.) … Wednesday of Holy Week (excl.); Fridays are
     * aliturgical (nn. 24–27). The upper bound reaches past Palm Sunday through
     * the Holy Week Monday/Tuesday/Wednesday ("settimana autentica"), which are
     * still Lent-season ferie: Palm Sunday itself is a Sunday (skipped by
     * `fillFerialWeekdays()`'s Sunday guard) and `SabatoTradSymb` is an anchor
     * already placed (skipped by `inCalendar()`). Holy Week Mon–Wed contains no
     * Friday, so `lentenAliturgicalFridays` never fires for them; Holy Thursday
     * itself opens the Triduum and is excluded as the upper bound.
     */
    private function calculateLentWeekdays(TemporaleContext $ctx): void
    {
        $year      = $ctx->params->Year;
        $lent1     = Utilities::calcGregEaster($year)->sub(new \DateInterval('P' . ( 6 * 7 ) . 'D'));
        $holyThurs = Utilities::calcGregEaster($year)->sub(new \DateInterval('P3D'));
        $from      = ( clone $lent1 )->add(new \DateInterval('P1D'));
        $this->fillFerialWeekdays(
            $ctx,
            $from,
            clone $holyThurs, // up to (not incl.) Holy Thursday; PalmSun (Sunday) and SabatoTradSymb anchor are skipped
            LitColor::MORELLO,
            fn (DateTime $d): string => 'LentWeekday' . $this->lentWeekNumber($d, $lent1) . $this->englishWeekday($d),
            fn (DateTime $d): string => $this->lentWeekdayName($d, $this->lentWeekNumber($d, $lent1), $ctx),
            true
        );
    }

    /**
     * A Lenten feria: "Martedì della I settimana di Quaresima", "Feria III hebdomadæ I Quadragesimæ". Monday to
     * Wednesday of Holy Week (week VI) belong to the Settimana autentica: "Lunedì della Settimana autentica" (Milan
     * ordo), "Feria II hebdomadæ in Authentica" (Missale Ambrosianum 1981, p. 213).
     */
    private function lentWeekdayName(DateTime $date, int $week, TemporaleContext $ctx): string
    {
        if (6 !== $week) {
            return $this->weekdayName($date, 'di Quaresima', 'Quadragesimæ', $week, $ctx);
        }
        return LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE
            ? LatinUtils::LATIN_DAYOFTHEWEEK[(int) $date->format('w')] . ' hebdomadæ in Authentica'
            : $this->italianWeekday($date, $ctx) . ' della Settimana autentica';
    }

    /** Lenten week number: Lent I is week 1; the following Monday begins week 1's ferie. */
    private function lentWeekNumber(DateTime $date, DateTime $lent1): int
    {
        $daysSince = (int) $lent1->diff($date)->format('%a');
        return (int) floor(( $daysSince - 1 ) / 7) + 1;
    }

    /**
     * Easter ferie after the octave (n. 21): the Easter octave weekdays
     * (`Mon..SatOctaveEaster`) are already anchors placed by `calculateEasterCycle()`,
     * so this fill starts strictly after Easter II — Monday after Easter II …
     * Saturday before Pentecost. Ascension (Thursday, Easter + 39d) is an anchor
     * and is skipped by `inCalendar()`.
     */
    private function calculateEasterWeekdays(TemporaleContext $ctx): void
    {
        $year      = $ctx->params->Year;
        $easter    = Utilities::calcGregEaster($year);
        $easter2   = ( clone $easter )->add(new \DateInterval('P7D'));   // Easter II
        $pentecost = ( clone $easter )->add(new \DateInterval('P49D'));
        $from      = ( clone $easter2 )->add(new \DateInterval('P1D'));  // Monday after Easter II
        $this->fillFerialWeekdays(
            $ctx,
            $from,
            clone $pentecost, // up to (not incl.) Pentecost Sunday
            LitColor::WHITE,
            fn (DateTime $d): string => 'EasterWeekday' . $this->easterWeekNumber($d, $easter) . $this->englishWeekday($d),
            fn (DateTime $d): string => $this->easterWeekdayName($d, $this->easterWeekNumber($d, $easter), $ctx)
        );
    }

    /**
     * An Easter feria after the octave. Italian (Milan ordo): "Martedì della II settimana di Pasqua", and the Friday
     * and Saturday after the Ascension "Venerdì dopo l’Ascensione". Latin (Missale Ambrosianum 1981, pp. 292 ff.):
     * "Feria III post Dominicam II Paschæ", the frame kept after the Ascension too.
     */
    private function easterWeekdayName(DateTime $date, int $week, TemporaleContext $ctx): string
    {
        if (LitLocale::LATIN_PRIMARY_LANGUAGE === LitLocale::$PRIMARY_LANGUAGE) {
            return LatinUtils::LATIN_DAYOFTHEWEEK[(int) $date->format('w')] . ' post Dominicam ' . LatinUtils::romanNumeral($week) . ' Paschæ';
        }
        if (6 === $week && (int) $date->format('w') >= 5) {
            return $this->italianWeekday($date, $ctx) . ' dopo l’Ascensione';
        }
        return $this->weekdayName($date, 'di Pasqua', 'Paschæ', $week, $ctx);
    }

    /** Easter week number: the octave is week 1; Easter II opens week 2. */
    private function easterWeekNumber(DateTime $date, DateTime $easter): int
    {
        $daysSince = (int) $easter->diff($date)->format('%a');
        return (int) floor($daysSince / 7) + 1;
    }
}
