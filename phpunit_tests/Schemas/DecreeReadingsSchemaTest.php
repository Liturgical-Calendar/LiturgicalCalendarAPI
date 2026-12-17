<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Exception as SchemaException;
use Swaggest\JsonSchema\Schema;

/**
 * A decree may give its event only the readings the calendar can resolve for a decreed event.
 *
 * `ReadingsGeneralRoman::getReadingsForDecreedEvent()` returns a ferial or festive set, picking the
 * year first when the set is by cycle. Any other source shape would be accepted, stored in the
 * decrees lectionary, and then break calendar generation: a Christmas or seasonal set fails its
 * `ReadingsAbstract` check, and a vigil pair whose vigil is ferial cannot even be loaded. So the
 * write payload and the `/decrees` response, which echoes what was stored, both use
 * `CommonDef.json#/definitions/DecreeReadings`.
 */
final class DecreeReadingsSchemaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    /** @return array<string,string> */
    private static function ferial(): array
    {
        return [
            'first_reading'      => 'Genesis 1:1',
            'responsorial_psalm' => 'Psalm 1',
            'gospel_acclamation' => 'John 1:1',
            'gospel'             => 'John 1:1-14',
        ];
    }

    /** @return array<string,string> */
    private static function festive(): array
    {
        return self::ferial() + ['second_reading' => 'Romans 1:1-7'];
    }

    /** @return array<string,array{0:array<string,mixed>}> */
    public static function accepted(): array
    {
        return [
            'ferial'            => [self::ferial()],
            'festive'           => [self::festive()],
            'by cycle, ferial'  => [['year_a' => self::ferial(), 'year_b' => self::ferial(), 'year_c' => self::ferial()]],
            'by cycle, festive' => [['year_a' => self::festive(), 'year_b' => self::festive(), 'year_c' => self::festive()]],
        ];
    }

    /** @return array<string,array{0:array<string,mixed>}> */
    public static function refused(): array
    {
        return [
            'vigil, ferial'  => [['vigil' => self::ferial(), 'day' => self::ferial()]],
            'vigil, festive' => [['vigil' => self::festive(), 'day' => self::festive()]],
            'Christmas'      => [['vigil' => self::festive(), 'night' => self::festive(), 'dawn' => self::festive(), 'day' => self::festive()]],
            'seasonal'       => [['easter_season' => self::ferial(), 'outside_easter_season' => self::ferial()]],
        ];
    }

    /** @param array<string,mixed> $set */
    private static function keyed(array $set): \stdClass
    {
        $obj = json_decode((string) json_encode(['en' => $set]));
        assert($obj instanceof \stdClass);
        return $obj;
    }

    /** @return array<string,Schema> */
    private static function schemas(): array
    {
        return [
            'write payload'    => Schema::import(LitSchema::DECREE_WRITE->path() . '#/definitions/Readings'),
            'decrees response' => Schema::import(LitSchema::DECREES->path() . '#/definitions/SingleDecreeReadings'),
        ];
    }

    /** @param array<string,mixed> $set */
    #[DataProvider('accepted')]
    public function testADecreeAcceptsTheShapesTheCalendarResolves(array $set): void
    {
        foreach (self::schemas() as $schema) {
            $schema->in(self::keyed($set));
            $this->addToAssertionCount(1);
        }
    }

    /** @param array<string,mixed> $set */
    #[DataProvider('refused')]
    public function testADecreeRefusesTheShapesTheCalendarCannotResolve(array $set): void
    {
        foreach (self::schemas() as $name => $schema) {
            try {
                $schema->in(self::keyed($set));
            } catch (SchemaException) {
                $this->addToAssertionCount(1);
                continue;
            }
            self::fail("The $name schema accepted a decree readings shape the calendar cannot resolve");
        }
    }
}
