<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Services\Schema\LitCalXmlSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The `LitCalXML` component of openapi.json is generated from LiturgicalCalendar.xsd (#1200), so it cannot fall behind
 * the XSD again unnoticed.
 */
#[CoversClass(LitCalXmlSchema::class)]
final class OpenApiLitCalXmlTest extends TestCase
{
    private const SCHEMAS = __DIR__ . '/../../jsondata/schemas';

    /**
     * @return array<string, mixed>
     */
    private static function generated(): array
    {
        return LitCalXmlSchema::fromFiles(self::SCHEMAS . '/LiturgicalCalendar.xsd', self::SCHEMAS . '/LitCal.json');
    }

    public function testTheComponentIsWhatTheXsdGenerates(): void
    {
        $openApi = json_decode((string) file_get_contents(self::SCHEMAS . '/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($openApi);
        self::assertEquals(
            self::generated(),
            $openApi['components']['schemas']['LitCalXML'] ?? null,
            'Run php scripts/generate-openapi-xml.php --write'
        );
    }

    /**
     * The fields #1200 found missing, and the shape a consumer relies on.
     */
    public function testTheComponentDescribesTheXmlResponse(): void
    {
        $schema = self::generated();
        self::assertSame(['name' => 'LiturgicalCalendar', 'namespace' => 'http://www.bibleget.io/catholicliturgy'], $schema['xml'] ?? null);

        // Closed like the XSD: an undeclared element is not admitted
        self::assertFalse($schema['additionalProperties'] ?? null);
        $properties = $schema['properties'] ?? null;
        self::assertIsArray($properties);
        // The root admits the xsi:schemaLocation the server writes on it
        self::assertSame(['name' => 'schemaLocation', 'prefix' => 'xsi', 'namespace' => 'http://www.w3.org/2001/XMLSchema-instance', 'attribute' => true], $properties['schemaLocation']['xml'] ?? null);
        $settings = $properties['Settings']['properties'] ?? null;
        self::assertIsArray($settings);
        foreach (['Assumption', 'AllSaints', 'ImpededSolemnityTransfer', 'ChrismMass', 'Rite', 'HolydaysOfObligation'] as $name) {
            self::assertArrayHasKey($name, $settings);
        }

        $events = $properties['LitCal']['properties']['LitCalEvent'] ?? null;
        self::assertIsArray($events);
        self::assertSame('array', $events['type'] ?? null);
        self::assertSame(1, $events['minItems'] ?? null, 'LitCalEvent has the default minOccurs of 1');
        self::assertFalse($events['items']['additionalProperties'] ?? null);
        $event = $events['items']['properties'] ?? null;
        self::assertIsArray($event);
        foreach (['EventKey', 'PsalterWeek', 'OnlyWhereApplicable', 'ReadingsSourceUrl', 'HolyDayOfObligation'] as $name) {
            self::assertArrayHasKey($name, $event);
        }
        $eventIdx = $event['EventIdx'] ?? null;
        self::assertIsArray($eventIdx);
        self::assertSame(['type' => 'integer', 'minimum' => 0, 'maximum' => 65535], array_intersect_key($eventIdx, ['type' => 1, 'minimum' => 1, 'maximum' => 1]));
        self::assertSame(['string', 'null'], $event['GradeDisplay']['type'] ?? null);
        self::assertIsString($event['GradeDisplay']['description'] ?? null);
        self::assertStringContainsString('xsi:nil="true"', $event['GradeDisplay']['description']);
        self::assertIsString($event['Name']['description'] ?? null, 'descriptions come from LitCal.json');
        self::assertIsString($event['Color']['description'] ?? null, 'a $ref takes the CommonDef.json description');

        $readings = $event['Readings']['oneOf'] ?? null;
        self::assertIsArray($readings);
        $kinds = array_map(static fn (array $variant): mixed => $variant['properties']['readingsType']['const'] ?? null, $readings);
        self::assertSame(['ferial', 'festive', 'palmSunday', 'easterVigil', 'christmas', 'multipleSchemas', 'withEveningMass', 'fromCommons'], $kinds);
        // The ferial readings are an xs:sequence: their order is kept, which object properties do not have
        self::assertSame(['FirstReading', 'ResponsorialPsalm', 'GospelAcclamation', 'Gospel'], $readings[0]['x-xml-order'] ?? null);
        // Each variant admits the xsi:type the server writes on it, although the closed variants admit nothing undeclared
        $xsiTypes = array_map(static fn (array $variant): mixed => $variant['properties']['type']['const'] ?? null, $readings);
        self::assertSame('cl:ReadingsFerialType', $xsiTypes[0]);
        self::assertSame('cl:ReadingsCommonsType', $xsiTypes[7]);
        self::assertSame(['name' => 'type', 'prefix' => 'xsi', 'namespace' => 'http://www.w3.org/2001/XMLSchema-instance', 'attribute' => true], $readings[0]['properties']['type']['xml'] ?? null);
        // So do the nested readings, of a concrete type: the Christmas Masses
        self::assertSame('cl:ReadingsFestiveType', $readings[4]['properties']['Night']['properties']['type']['const'] ?? null);
        // Only the readings taken from a Common carry text, the name of the Common
        $text = array_map(static fn (array $variant): bool => isset($variant['x-xml-text']), $readings);
        self::assertSame([false, false, false, false, false, false, false, true], $text);
        self::assertSame(['type' => 'string'], $readings[7]['x-xml-text']);
    }
}
