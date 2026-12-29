<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Schema;

/**
 * A sanctorale row's own `since_year` and `until_year` belong to the rows of a national Missal only
 * (#1331): the General Roman and Ambrosian calendars never read them, so PropriumDeSanctis.json
 * refuses them on those rows, as MissalsHandler and lint:missals do.
 */
final class SanctoraleRowYearsSchemaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // LitSchema::path() depends on Router::$apiFilePath; initialize it.
        Router::getApiPaths();
    }

    private static function row(string $calendar, string $yearProperty): \stdClass
    {
        $row = json_decode(json_encode([
            'month'         => 12,
            'day'           => 12,
            'event_key'     => 'OurLadyOfGuadalupe',
            $yearProperty   => 1999,
            'grade'         => 3,
            'grade_display' => null,
            'common'        => ['Blessed Virgin Mary'],
            'calendar'      => $calendar,
            'color'         => ['white'],
        ], JSON_THROW_ON_ERROR));
        assert($row instanceof \stdClass);
        return $row;
    }

    /** @return array<string, array{string}> */
    public static function yearProperties(): array
    {
        return ['since_year' => ['since_year'], 'until_year' => ['until_year']];
    }

    #[DataProvider('yearProperties')]
    public function testANationalRowMayGiveItsOwnYears(string $yearProperty): void
    {
        Schema::import(LitSchema::PROPRIUMDESANCTIS->path())->in([self::row('US', $yearProperty)]);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('yearProperties')]
    public function testAGeneralRomanRowMayNotGiveYearsOfItsOwn(string $yearProperty): void
    {
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        Schema::import(LitSchema::PROPRIUMDESANCTIS->path())->in([self::row('GENERAL ROMAN', $yearProperty)]);
    }

    #[DataProvider('yearProperties')]
    public function testAnAmbrosianRowMayNotGiveYearsOfItsOwn(string $yearProperty): void
    {
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        Schema::import(LitSchema::PROPRIUMDESANCTIS->path())->in([self::row('AMBROSIAN', $yearProperty)]);
    }
}
