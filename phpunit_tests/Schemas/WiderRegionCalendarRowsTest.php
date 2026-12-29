<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Schema;

/**
 * A wider region may hold the proper calendar of a bishops' conference that spans several nations (#1271): besides new
 * celebrations and patrons, its rows may change a grade or move a celebration, with the same requirements as a national
 * row, and they need not link a document of the Apostolic See.
 */
final class WiderRegionCalendarRowsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // LitSchema::path() depends on Router::$apiFilePath; initialize it.
        Router::getApiPaths();
    }

    /**
     * @param array<string,mixed> $row
     */
    private static function regionWith(array $row): \stdClass
    {
        $document = json_decode((string) json_encode([
            'litcal'             => [$row],
            'national_calendars' => ['South Africa' => 'ZA'],
            'metadata'           => ['locales' => ['en_ZA'], 'wider_region' => 'southern-africa', 'labels' => ['en' => 'Southern Africa']],
        ], JSON_THROW_ON_ERROR));
        self::assertInstanceOf(\stdClass::class, $document);
        return $document;
    }

    /**
     * @return array<string,array{array<string,mixed>}>
     */
    public static function acceptedRows(): array
    {
        return [
            'createNew without a url'  => [
                [
                    'liturgical_event' => ['event_key' => 'StOnuphrius', 'color' => ['white'], 'grade' => 2, 'day' => 12, 'month' => 6, 'common' => ['Proper']],
                    'metadata'         => ['action' => 'createNew', 'since_year' => 1970],
                ]
            ],
            'makePatron without a url' => [
                [
                    'liturgical_event' => ['event_key' => 'Assumption', 'grade' => 6],
                    'metadata'         => ['action' => 'makePatron', 'since_year' => 1970, 'reason' => 'Patroness of the region.'],
                ]
            ],
            'setProperty grade'        => [
                [
                    'liturgical_event' => ['event_key' => 'BlBenedictDaswa', 'grade' => 3],
                    'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2017, 'reason' => 'Kept as a memorial.'],
                ]
            ],
            'moveEvent with a decree'  => [
                [
                    'liturgical_event' => ['event_key' => 'StPiusV', 'day' => 28, 'month' => 4],
                    'metadata'         => [
                        'action'         => 'moveEvent',
                        'since_year'     => 1970,
                        'reason'         => 'Our Lady, Mother of Africa',
                        'makes_room_for' => 'OurLadyMotherOfAfrica',
                        'decree'         => ['authority' => 'bishops_conference', 'date' => '2026'],
                    ],
                ]
            ],
        ];
    }

    /**
     * @param array<string,mixed> $row
     */
    #[DataProvider('acceptedRows')]
    public function testARegionAcceptsTheRow(array $row): void
    {
        Schema::import(LitSchema::WIDERREGION->path())->in(self::regionWith($row));
        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string,array{array<string,mixed>}>
     */
    public static function refusedRows(): array
    {
        return [
            'makePatron without a reason'        => [
                [
                    'liturgical_event' => ['event_key' => 'Assumption', 'grade' => 6],
                    'metadata'         => ['action' => 'makePatron', 'since_year' => 1970],
                ]
            ],
            'setProperty grade without a reason' => [
                [
                    'liturgical_event' => ['event_key' => 'BlBenedictDaswa', 'grade' => 3],
                    'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2017],
                ]
            ],
            'moveEvent without missal or decree' => [
                [
                    'liturgical_event' => ['event_key' => 'StPiusV', 'day' => 28, 'month' => 4],
                    'metadata'         => ['action' => 'moveEvent', 'since_year' => 1970, 'reason' => 'Our Lady, Mother of Africa'],
                ]
            ],
        ];
    }

    /**
     * @param array<string,mixed> $row
     */
    #[DataProvider('refusedRows')]
    public function testARegionRefusesTheRow(array $row): void
    {
        $this->expectException(\Swaggest\JsonSchema\Exception::class);
        Schema::import(LitSchema::WIDERREGION->path())->in(self::regionWith($row));
    }
}
