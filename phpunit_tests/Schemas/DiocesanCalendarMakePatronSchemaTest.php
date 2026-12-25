<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Exception as SchemaException;
use Swaggest\JsonSchema\InvalidValue;
use Swaggest\JsonSchema\Schema;

/**
 * Pins the `makePatron` branch of DiocesanCalendar.json.
 */
final class DiocesanCalendarMakePatronSchemaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    /**
     * @param array<string,mixed> $event
     * @param array<string,mixed> $metadata
     */
    private function document(array $event, array $metadata): \stdClass
    {
        return (object) [
            'litcal'   => [(object) ['liturgical_event' => (object) $event, 'metadata' => (object) $metadata]],
            'metadata' => (object) [
                'diocese_id'   => 'roermo_nl',
                'diocese_name' => 'Roermond',
                'nation'       => 'NL',
                'locales'      => ['nl_NL'],
                'timezone'     => 'Europe/Amsterdam',
            ],
        ];
    }

    public function testMakePatronRowValidates(): void
    {
        $schema = Schema::import(LitSchema::DIOCESAN->path());

        $schema->in($this->document(
            ['event_key' => 'ImmaculateConception', 'grade' => 6],
            ['action' => 'makePatron', 'since_year' => 1979, 'form_rownum' => 0, 'reason' => 'Principal patron of the diocese.']
        ));

        self::assertTrue(true, 'A makePatron row must validate.');
    }

    public function testMakePatronRowWithoutAGradeIsRejected(): void
    {
        $schema = Schema::import(LitSchema::DIOCESAN->path());

        $this->expectException(InvalidValue::class);
        $schema->in($this->document(
            ['event_key' => 'ImmaculateConception'],
            ['action' => 'makePatron', 'since_year' => 1979, 'form_rownum' => 0, 'reason' => 'Principal patron of the diocese.']
        ));
    }

    public function testMakePatronRowWithADateIsRejected(): void
    {
        $schema = Schema::import(LitSchema::DIOCESAN->path());

        $this->expectException(SchemaException::class);
        $schema->in($this->document(
            ['event_key' => 'ImmaculateConception', 'grade' => 6, 'day' => 8, 'month' => 12],
            ['action' => 'makePatron', 'since_year' => 1979, 'form_rownum' => 0, 'reason' => 'Principal patron of the diocese.']
        ));
    }
}
