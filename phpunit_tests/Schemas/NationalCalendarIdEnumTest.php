<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Enum\JsonDataConstants;
use PHPUnit\Framework\TestCase;

/**
 * The schemas list the national calendar ids, and the lists are kept by hand. The one in CommonDef.json stopped at
 * IT, US, NL and VA, so no test could name Canada, France, Croatia or Poland in `applies_to` or `excludes`.
 */
final class NationalCalendarIdEnumTest extends TestCase
{
    /** @return list<string> */
    private static function nationsWithACalendar(): array
    {
        $root    = dirname(__DIR__, 2);
        $folders = glob($root . '/' . JsonDataConstants::NATIONAL_CALENDARS_FOLDER . '/*', GLOB_ONLYDIR) ?: [];
        // The Vatican is served by the General Roman Calendar and has no folder of its own.
        $ids = [...array_map('basename', $folders), 'VA'];
        sort($ids);

        return $ids;
    }

    /** @return list<string> */
    private static function sorted(mixed $enum): array
    {
        self::assertIsArray($enum);
        $ids = array_values(array_map('strval', $enum));
        sort($ids);

        return $ids;
    }

    public function testCommonDefListsEveryNationalCalendar(): void
    {
        $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/jsondata/schemas/CommonDef.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);
        self::assertSame(self::nationsWithACalendar(), self::sorted($schema['definitions']['NationalCalendarId']['enum'] ?? null));
    }

    public function testOpenApiListsEveryNationalCalendar(): void
    {
        $schema = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/jsondata/schemas/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);
        self::assertSame(self::nationsWithACalendar(), self::sorted($schema['components']['parameters']['NationalCalendarIdPathParam']['schema']['enum'] ?? null));
    }
}
