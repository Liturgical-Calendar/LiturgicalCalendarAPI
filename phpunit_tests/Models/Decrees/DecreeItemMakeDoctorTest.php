<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Decrees;

use LiturgicalCalendar\Api\Enum\GrammaticalGender;
use LiturgicalCalendar\Api\Models\Decrees\DecreeItemMakeDoctor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A makeDoctor decree carries the saint's grammatical gender, so that the calendar's Doctor message agrees
 * with the saint in gendered languages (#1109). Both the object and the array forms require it.
 */
#[CoversClass(DecreeItemMakeDoctor::class)]
#[CoversClass(GrammaticalGender::class)]
final class DecreeItemMakeDoctorTest extends TestCase
{
    /** @return array{event_key:string,name:string,calendar:string,common:string[],gender:string} */
    private static function catherine(string $gender = 'feminine'): array
    {
        return [
            'event_key' => 'StCatherineSiena',
            'name'      => 'Saint Catherine of Siena, Virgin',
            'calendar'  => 'GENERAL ROMAN',
            'common'    => ['Doctors'],
            'gender'    => $gender,
        ];
    }

    /** @return array<string,array{string,GrammaticalGender}> */
    public static function genders(): array
    {
        return [
            'feminine'  => ['feminine', GrammaticalGender::FEMININE],
            'masculine' => ['masculine', GrammaticalGender::MASCULINE],
        ];
    }

    #[DataProvider('genders')]
    public function testBothFormsReadTheGender(string $value, GrammaticalGender $expected): void
    {
        $fromArray  = DecreeItemMakeDoctor::fromArray(self::catherine($value));
        $fromObject = DecreeItemMakeDoctor::fromObject((object) self::catherine($value));

        self::assertSame($expected, $fromArray->gender);
        self::assertSame($expected, $fromObject->gender);
        self::assertSame('StCatherineSiena', $fromArray->event_key);
    }

    public function testFromArrayRequiresAGender(): void
    {
        $data = self::catherine();
        unset($data['gender']);

        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('gender');
        /** @phpstan-ignore argument.type */
        DecreeItemMakeDoctor::fromArray($data);
    }

    public function testFromObjectRequiresAGender(): void
    {
        $data = (object) self::catherine();
        unset($data->gender);

        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('gender');
        DecreeItemMakeDoctor::fromObject($data);
    }

    public function testFromArrayRejectsAnUnknownGender(): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('`gender` must be one of: feminine, masculine');
        DecreeItemMakeDoctor::fromArray(self::catherine('neuter'));
    }

    public function testFromObjectRejectsAnUnknownGender(): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessage('`gender` must be one of: feminine, masculine');
        DecreeItemMakeDoctor::fromObject((object) self::catherine('neuter'));
    }
}
