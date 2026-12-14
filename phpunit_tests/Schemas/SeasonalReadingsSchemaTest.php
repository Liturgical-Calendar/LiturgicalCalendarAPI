<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Exception as SchemaException;
use Swaggest\JsonSchema\Schema;

/**
 * The seasonal readings shape (`easter_season` / `outside_easter_season`) is SOURCE data only.
 *
 * The engine resolves it to one of its two sets before a calendar is output
 * (`LiturgicalEventCollection`, by `liturgical_season`), so `CommonDef.json#/definitions/Readings`,
 * which describes OUTPUT, must reject it: admitting it would let `LitCal.json` validate a response
 * the API cannot emit. `SourceReadings` must accept it, and so must every schema that stores or
 * echoes source readings: a lectionary file (one diocesan lectionary uses the shape), a diocesan
 * calendar, a decree write payload, and the `/decrees` response, which returns a decree's
 * lectionary entries as stored.
 */
final class SeasonalReadingsSchemaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    private static function seasonal(): \stdClass
    {
        $ferial = [
            'first_reading'      => 'Isaia 11, 1-5.10',
            'responsorial_psalm' => 'Salmo 44 (45)',
            'gospel_acclamation' => '',
            'gospel'             => 'Giovanni 2, 1-11',
        ];
        $obj    = json_decode((string) json_encode(['easter_season' => $ferial, 'outside_easter_season' => $ferial]));
        assert($obj instanceof \stdClass);
        return $obj;
    }

    private static function commonDef(string $definition): Schema
    {
        return Schema::import(dirname(LitSchema::LITCAL->path()) . '/CommonDef.json#/definitions/' . $definition);
    }

    public function testTheOutputReadingsRejectTheSeasonalShape(): void
    {
        $this->expectException(SchemaException::class);
        self::commonDef('Readings')->in(self::seasonal());
    }

    public function testTheOutputEventRejectsTheSeasonalShape(): void
    {
        $schema = Schema::import(LitSchema::LITCAL->path() . '#/definitions/LiturgicalEvent/properties/readings');
        $this->expectException(SchemaException::class);
        $schema->in(self::seasonal());
    }

    public function testTheSourceReadingsAcceptTheSeasonalShape(): void
    {
        self::commonDef('SourceReadings')->in(self::seasonal());
        $this->addToAssertionCount(1);
    }

    public function testALectionaryFileAcceptsTheSeasonalShape(): void
    {
        $file                 = new \stdClass();
        $file->MaterEcclesiae = self::seasonal();
        Schema::import(LitSchema::LECTIONARY->path())->in($file);
        $this->addToAssertionCount(1);
    }

    public function testADecreeWritePayloadAcceptsTheSeasonalShape(): void
    {
        $readings     = new \stdClass();
        $readings->it = self::seasonal();
        Schema::import(LitSchema::DECREE_WRITE->path() . '#/definitions/Readings')->in($readings);
        $this->addToAssertionCount(1);
    }

    public function testTheDecreesResponseAcceptsTheSeasonalShape(): void
    {
        $readings     = new \stdClass();
        $readings->it = self::seasonal();
        Schema::import(LitSchema::DECREES->path() . '#/definitions/SingleDecreeReadings')->in($readings);
        $this->addToAssertionCount(1);
    }
}
