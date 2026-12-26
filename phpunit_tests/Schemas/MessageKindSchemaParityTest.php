<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Enum\MessageKind;
use PHPUnit\Framework\TestCase;

/**
 * The kinds of the messages of a `/calendar` response (#1303) are one closed list, spelled out in the PHP enum, in
 * `LitCal.json`, in `LiturgicalCalendar.xsd` and in the XML response that `openapi.json` describes: all of them must
 * carry the same values. Sets are compared, not order.
 */
final class MessageKindSchemaParityTest extends TestCase
{
    private static function schemasDir(): string
    {
        return dirname(__DIR__, 2) . '/jsondata/schemas';
    }

    /**
     * @param array<mixed> $values
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        $strings = array_values(array_unique(array_filter($values, 'is_string')));
        self::assertCount(count($values), $strings, 'Every kind is a string, given once');
        sort($strings);
        return $strings;
    }

    /** @return list<string> */
    private static function phpKinds(): array
    {
        return self::sorted(MessageKind::values());
    }

    public function testLitCalJsonKindsMatchThePhpEnum(): void
    {
        $decoded = json_decode((string) file_get_contents(self::schemasDir() . '/LitCal.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $enum = $decoded['definitions']['CalendarMessage']['properties']['kind']['enum'] ?? null;
        self::assertIsArray($enum, 'LitCal.json: no definitions.CalendarMessage.properties.kind.enum');
        self::assertSame(self::phpKinds(), self::sorted($enum));
        self::assertSame(['$ref' => '#/definitions/CalendarMessage'], $decoded['properties']['messages']['items'] ?? null);
    }

    public function testXsdKindsMatchThePhpEnum(): void
    {
        $dom = new \DOMDocument();
        self::assertTrue($dom->load(self::schemasDir() . '/LiturgicalCalendar.xsd'));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('xs', 'http://www.w3.org/2001/XMLSchema');
        $nodes = $xpath->query('//xs:simpleType[@name="MessageKindEnumType"]/xs:restriction/xs:enumeration/@value');
        self::assertNotFalse($nodes);
        self::assertGreaterThan(0, $nodes->length, 'LiturgicalCalendar.xsd: MessageKindEnumType not found');
        $values = [];
        foreach ($nodes as $node) {
            $values[] = $node->nodeValue ?? '';
        }
        self::assertSame(self::phpKinds(), self::sorted($values));

        $kind = $xpath->query('//xs:element[@name="Message"]//xs:attribute[@name="kind"]/@type');
        self::assertNotFalse($kind);
        self::assertSame(1, $kind->length, 'The kind attribute of a Message');
        self::assertSame('cl:MessageKindEnumType', $kind->item(0)?->nodeValue);
    }

    /** The XML response that `openapi.json` describes is generated from the XSD (scripts/generate-openapi-xml.php). */
    public function testOpenApiXmlKindsMatchThePhpEnum(): void
    {
        $decoded = json_decode((string) file_get_contents(self::schemasDir() . '/openapi.json'), true, 1024, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $enum = $decoded['components']['schemas']['LitCalXML']['properties']['Messages']['properties']['Message']['items']['properties']['kind']['enum'] ?? null;
        self::assertIsArray($enum, 'openapi.json: no kind enum on the Message of LitCalXML');
        self::assertSame(self::phpKinds(), self::sorted($enum));
    }
}
