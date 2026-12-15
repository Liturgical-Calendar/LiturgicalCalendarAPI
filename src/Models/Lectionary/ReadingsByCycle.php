<?php

namespace LiturgicalCalendar\Api\Models\Lectionary;

/**
 * Readings that depend on the year of the Sunday cycle (A, B or C), in a lectionary section that is not itself
 * divided by Sunday cycle.
 *
 * A weekday or sanctorale entry is otherwise one set of readings for every year. A few are not: the Ordo
 * Lectionum Missae gives Monday of the 1st week of Advent another first reading in Year A, when Isaiah 2:1-5 has
 * just been read on the Sunday; it gives the Transfiguration a gospel of its own in each year. This is the
 * SOURCE shape of such an entry: one full set of readings per year, each of the shape the entry would otherwise
 * have. It never reaches output: {@see ReadingsMap::getReadings()} resolves it to the set for the year asked for.
 *
 * @phpstan-import-type ReadingsFerialArray from ReadingsMap
 * @phpstan-import-type ReadingsFestiveArray from ReadingsMap
 */
final class ReadingsByCycle implements \JsonSerializable
{
    /** The Sunday cycles, in the order of {@see \LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection::SUNDAY_CYCLE}. */
    public const array CYCLES = ['A' => 'year_a', 'B' => 'year_b', 'C' => 'year_c'];

    public function __construct(
        public readonly ReadingsFerial|ReadingsFestive $year_a,
        public readonly ReadingsFerial|ReadingsFestive $year_b,
        public readonly ReadingsFerial|ReadingsFestive $year_c
    ) {
        if ($year_a::class !== $year_b::class || $year_a::class !== $year_c::class) {
            throw new \InvalidArgumentException('The three years of a ReadingsByCycle entry must have the same shape of readings');
        }
    }

    /**
     * @param array{year_a:ReadingsFerialArray|ReadingsFestiveArray,year_b:ReadingsFerialArray|ReadingsFestiveArray,year_c:ReadingsFerialArray|ReadingsFestiveArray} $readings
     */
    public static function fromArray(array $readings): self
    {
        return new self(
            self::yearFromArray($readings['year_a']),
            self::yearFromArray($readings['year_b']),
            self::yearFromArray($readings['year_c'])
        );
    }

    /**
     * @param ReadingsFerialArray|ReadingsFestiveArray $readings
     */
    private static function yearFromArray(array $readings): ReadingsFerial|ReadingsFestive
    {
        $keys = array_keys($readings);
        sort($keys);
        $festive = ReadingsMap::FESTIVE_KEYS;
        sort($festive);
        if ($keys === $festive) {
            /** @var ReadingsFestiveArray $readings */
            return ReadingsFestive::fromArray($readings);
        }
        $ferial = ReadingsMap::FERIAL_KEYS;
        sort($ferial);
        if ($keys === $ferial) {
            /** @var ReadingsFerialArray $readings */
            return ReadingsFerial::fromArray($readings);
        }
        throw new \InvalidArgumentException("Each year of a ReadingsByCycle entry must hold ferial or festive readings:\n" . json_encode($readings, JSON_PRETTY_PRINT));
    }

    /**
     * The readings for one year of the Sunday cycle.
     *
     * @param string $cycle 'A', 'B' or 'C'
     */
    public function forCycle(string $cycle): ReadingsFerial|ReadingsFestive
    {
        return match ($cycle) {
            'A'     => $this->year_a,
            'B'     => $this->year_b,
            'C'     => $this->year_c,
            default => throw new \InvalidArgumentException("Invalid Sunday cycle: $cycle")
        };
    }

    /**
     * @return array{year_a:array<string,string>,year_b:array<string,string>,year_c:array<string,string>}
     */
    public function jsonSerialize(): array
    {
        return [
            'year_a' => $this->year_a->jsonSerialize(),
            'year_b' => $this->year_b->jsonSerialize(),
            'year_c' => $this->year_c->jsonSerialize()
        ];
    }
}
