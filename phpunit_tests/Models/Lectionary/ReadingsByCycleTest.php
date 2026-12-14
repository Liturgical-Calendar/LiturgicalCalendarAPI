<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Lectionary;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsByCycle;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsFerial;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsFestive;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsMap;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Schema;

/**
 * The source shape for readings that depend on the year of the Sunday cycle (CommonDef.json `ReadingsByCycle`).
 *
 * It is a SOURCE shape: `SourceReadings` admits it and the OUTPUT definition `Readings` must not, because the
 * calendar resolves it before anything is emitted (see CLAUDE.md, "Schema roles").
 */
#[CoversClass(ReadingsByCycle::class)]
#[CoversClass(ReadingsMap::class)]
final class ReadingsByCycleTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // LitSchema / JsonData path resolution depends on Router::$apiFilePath.
        Router::getApiPaths();
    }

    /**
     * @return array<string, string>
     */
    private static function ferial(string $gospel): array
    {
        return ['first_reading' => 'Numbers 11:4b-15', 'responsorial_psalm' => 'Psalm 81:12-13, 14-15, 16-17', 'gospel_acclamation' => 'Matthew 4:4b', 'gospel' => $gospel];
    }

    /**
     * @return array<string, string>
     */
    private static function festive(string $gospel): array
    {
        return ['first_reading' => 'Daniel 7:9-10, 13-14', 'responsorial_psalm' => 'Psalm 97:1-2, 5-6, 9', 'second_reading' => '2 Peter 1:16-19', 'gospel_acclamation' => 'Matthew 17:5', 'gospel' => $gospel];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function transfiguration(): array
    {
        return ['year_a' => self::festive('Matthew 17:1-9'), 'year_b' => self::festive('Mark 9:2-10'), 'year_c' => self::festive('Luke 9:28b-36')];
    }

    private static function schema(string $definition): Schema
    {
        return Schema::import(JsonData::SCHEMAS_FOLDER->path() . '/CommonDef.json#/definitions/' . $definition);
    }

    private static function toObject(mixed $value): mixed
    {
        return json_decode(json_encode($value, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
    }

    public function testEachYearResolvesToItsOwnReadings(): void
    {
        $readings = ReadingsByCycle::fromArray(self::transfiguration());

        self::assertInstanceOf(ReadingsFestive::class, $readings->forCycle('A'));
        self::assertSame('Matthew 17:1-9', $readings->forCycle('A')->gospel);
        self::assertSame('Mark 9:2-10', $readings->forCycle('B')->gospel);
        self::assertSame('Luke 9:28b-36', $readings->forCycle('C')->gospel);
    }

    public function testFerialYearsStayFerial(): void
    {
        $readings = ReadingsByCycle::fromArray(['year_a' => self::ferial('Matthew 14:22-36'), 'year_b' => self::ferial('Matthew 14:13-21'), 'year_c' => self::ferial('Matthew 14:13-21')]);

        self::assertInstanceOf(ReadingsFerial::class, $readings->forCycle('B'));
        self::assertSame('Matthew 14:22-36', $readings->forCycle('A')->gospel);
    }

    public function testTheThreeYearsMustShareOneShape(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ReadingsByCycle::fromArray(['year_a' => self::festive('Matthew 17:1-9'), 'year_b' => self::ferial('Mark 9:2-10'), 'year_c' => self::festive('Luke 9:28b-36')]);
    }

    public function testAWeekdayCycleIsNotASundayCycle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ReadingsByCycle::fromArray(self::transfiguration())->forCycle('I');
    }

    public function testTheMapResolvesTheEntryForTheCycleAskedFor(): void
    {
        $map = new ReadingsMap();
        $map->addFromArray(['Transfiguration' => self::transfiguration()]);

        self::assertInstanceOf(ReadingsByCycle::class, $map['Transfiguration']);
        $resolved = $map->getReadings('Transfiguration', 'B');
        self::assertInstanceOf(ReadingsFestive::class, $resolved);
        self::assertSame('Mark 9:2-10', $resolved->gospel);
    }

    /**
     * An entry that depends on the cycle, asked for without one, is a caller's mistake: no year is a safe guess.
     */
    public function testTheMapRefusesToGuessACycle(): void
    {
        $map = new ReadingsMap();
        $map->addFromArray(['Transfiguration' => self::transfiguration()]);

        $this->expectException(\LogicException::class);
        $map->getReadings('Transfiguration');
    }

    public function testSourceReadingsAdmitsTheShape(): void
    {
        self::schema('SourceReadings')->in(self::toObject(self::transfiguration()));
        self::schema('ReadingsByCycle')->in(self::toObject(['year_a' => self::ferial('a'), 'year_b' => self::ferial('b'), 'year_c' => self::ferial('c')]));
        $this->addToAssertionCount(2);
    }

    /**
     * Output never carries the shape, so the output definition must not admit it.
     */
    public function testOutputReadingsRejectTheShape(): void
    {
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        self::schema('Readings')->in(self::toObject(self::transfiguration()));
    }

    public function testAYearMissingIsRejected(): void
    {
        $entry = self::transfiguration();
        unset($entry['year_c']);

        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        self::schema('SourceReadings')->in(self::toObject($entry));
    }

    /**
     * The model takes three years of one shape, so the schema must too: a festive, ferial, festive set would validate
     * and then stop the locale's lectionary from loading.
     */
    public function testYearsOfDifferentShapesAreRejected(): void
    {
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        self::schema('SourceReadings')->in(self::toObject(['year_a' => self::festive('a'), 'year_b' => self::ferial('b'), 'year_c' => self::festive('c')]));
    }
}
