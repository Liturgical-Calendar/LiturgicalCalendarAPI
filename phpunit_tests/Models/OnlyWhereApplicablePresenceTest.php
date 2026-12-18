<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models;

use LiturgicalCalendar\Api\Models\LiturgicalEventData;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewFixed;
use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `only_where_applicable` is optional in a createNew row, and a boolean when present (the source schemas say
 * `"type": "boolean"`): an absent property means false, and a present one that is not a boolean, `null` included, is
 * refused. Both factories of all four createNew models are held to it.
 */
#[CoversClass(LiturgicalEventData::class)]
#[CoversClass(LitCalItemCreateNewFixed::class)]
#[CoversClass(LitCalItemCreateNewMobile::class)]
#[CoversClass(DiocesanLitCalItemCreateNewFixed::class)]
#[CoversClass(DiocesanLitCalItemCreateNewMobile::class)]
final class OnlyWhereApplicablePresenceTest extends TestCase
{
    /** @return array<string,array{class-string<LiturgicalEventData>,array<string,mixed>}> */
    public static function createNewModels(): array
    {
        $fixed  = ['event_key' => 'DedicationUnknown', 'day' => 25, 'month' => 10, 'color' => ['white'], 'grade' => 3, 'common' => []];
        $mobile = ['event_key' => 'DedicationUnknown', 'strtotime' => 'last sunday of october', 'color' => ['white'], 'grade' => 3, 'common' => []];

        return [
            'national fixed'  => [LitCalItemCreateNewFixed::class, $fixed],
            'national mobile' => [LitCalItemCreateNewMobile::class, $mobile],
            'diocesan fixed'  => [DiocesanLitCalItemCreateNewFixed::class, $fixed],
            'diocesan mobile' => [DiocesanLitCalItemCreateNewMobile::class, $mobile]
        ];
    }

    /**
     * @param class-string<LiturgicalEventData> $class
     * @param array<string,mixed> $row
     */
    #[DataProvider('createNewModels')]
    public function testAnAbsentFlagIsFalse(string $class, array $row): void
    {
        $fromObject = $class::fromObject((object) $row);
        $fromArray  = $class::fromArray($row);
        self::assertTrue(property_exists($fromObject, 'only_where_applicable'));
        self::assertTrue(property_exists($fromArray, 'only_where_applicable'));
        self::assertFalse($fromObject->only_where_applicable);
        self::assertFalse($fromArray->only_where_applicable);
    }

    /**
     * @param class-string<LiturgicalEventData> $class
     * @param array<string,mixed> $row
     */
    #[DataProvider('createNewModels')]
    public function testAnExplicitNullIsRefusedFromAnObject(string $class, array $row): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('only_where_applicable');
        $class::fromObject((object) ( $row + ['only_where_applicable' => null] ));
    }

    /**
     * @param class-string<LiturgicalEventData> $class
     * @param array<string,mixed> $row
     */
    #[DataProvider('createNewModels')]
    public function testAnExplicitNullIsRefusedFromAnArray(string $class, array $row): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('only_where_applicable');
        $class::fromArray($row + ['only_where_applicable' => null]);
    }

    /**
     * @param class-string<LiturgicalEventData> $class
     * @param array<string,mixed> $row
     */
    #[DataProvider('createNewModels')]
    public function testAnExplicitTrueIsKept(string $class, array $row): void
    {
        $withFlag   = $row + ['only_where_applicable' => true];
        $fromObject = $class::fromObject((object) $withFlag);
        $fromArray  = $class::fromArray($withFlag);
        self::assertTrue(property_exists($fromObject, 'only_where_applicable') && $fromObject->only_where_applicable);
        self::assertTrue(property_exists($fromArray, 'only_where_applicable') && $fromArray->only_where_applicable);
    }
}
