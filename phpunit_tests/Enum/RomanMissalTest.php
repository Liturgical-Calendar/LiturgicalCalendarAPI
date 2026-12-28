<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Enum;

use LiturgicalCalendar\Api\Enum\RomanMissal;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RomanMissal::class)]
final class RomanMissalTest extends TestCase
{
    private static string $savedApiPath;
    private static string $savedApiFilePath;

    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
        self::$savedApiPath     = Router::$apiPath;
        self::$savedApiFilePath = Router::$apiFilePath;
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiPath     = self::$savedApiPath;
        Router::$apiFilePath = self::$savedApiFilePath;
    }

    public function testIsValid(): void
    {
        self::assertTrue(RomanMissal::isValid(RomanMissal::EDITIO_TYPICA_1970));
        self::assertTrue(RomanMissal::isValid(RomanMissal::USA_EDITION_2011));
        self::assertFalse(RomanMissal::isValid('nope'));
    }

    public function testIsEditioTypica(): void
    {
        self::assertTrue(RomanMissal::isEditioTypica(RomanMissal::EDITIO_TYPICA_1970));
        self::assertTrue(RomanMissal::isEditioTypica(RomanMissal::EDITIO_TYPICA_TERTIA_2002));
        self::assertFalse(RomanMissal::isEditioTypica(RomanMissal::USA_EDITION_2011));
        self::assertFalse(RomanMissal::isEditioTypica('not-a-missal'));
    }

    public function testGetNameKnown(): void
    {
        self::assertSame('Editio Typica 1970', RomanMissal::getName(RomanMissal::EDITIO_TYPICA_1970));
        self::assertSame(
            '2011 Roman Missal issued by the USCCB',
            RomanMissal::getName(RomanMissal::USA_EDITION_2011)
        );
    }

    public function testGetNameUnknownThrows(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Invalid missal_id: nope');
        RomanMissal::getName('nope');
    }

    public function testGetSanctoraleFileNameForKnownEditionReturnsPath(): void
    {
        $path = RomanMissal::getSanctoraleFileName(RomanMissal::EDITIO_TYPICA_1970);
        self::assertIsString($path);
        self::assertStringContainsString('propriumdesanctis_1970/propriumdesanctis_1970.json', $path);
    }

    public function testGetSanctoraleFileNameReturnsFalseWhenNotAvailable(): void
    {
        self::assertFalse(RomanMissal::getSanctoraleFileName(RomanMissal::REIMPRESSIO_EMENDATA_1971));
    }

    public function testGetSanctoraleFileNameRejectsInvalidId(): void
    {
        $this->expectException(ValidationException::class);
        RomanMissal::getSanctoraleFileName('nope');
    }

    public function testGetSanctoraleI18nFilePath(): void
    {
        $path = RomanMissal::getSanctoraleI18nFilePath(RomanMissal::EDITIO_TYPICA_1970);
        self::assertIsString($path);
        self::assertStringContainsString('propriumdesanctis_1970/i18n/', $path);
        self::assertFalse(RomanMissal::getSanctoraleI18nFilePath(RomanMissal::ITALY_EDITION_2020));
    }

    public function testGetSanctoraleI18nFilePathRejectsInvalidId(): void
    {
        $this->expectException(ValidationException::class);
        RomanMissal::getSanctoraleI18nFilePath('nope');
    }

    public function testGetLectionaryFilePath(): void
    {
        // USA 2011 has lectionary; 1970 does not.
        $path = RomanMissal::getLectionaryFilePath(RomanMissal::USA_EDITION_2011);
        self::assertIsString($path);
        self::assertStringContainsString('propriumdesanctis_US_2011/lectionary/', $path);
        self::assertFalse(RomanMissal::getLectionaryFilePath(RomanMissal::EDITIO_TYPICA_1970));
    }

    public function testGetLectionaryFilePathRejectsInvalidId(): void
    {
        $this->expectException(ValidationException::class);
        RomanMissal::getLectionaryFilePath('nope');
    }

    public function testGetYearLimits(): void
    {
        $limits = RomanMissal::getYearLimits(RomanMissal::ITALY_EDITION_1983);
        self::assertSame(1983, $limits['since_year']);
        self::assertSame(2002, $limits['until_year']);
        $limits2 = RomanMissal::getYearLimits(RomanMissal::EDITIO_TYPICA_1970);
        self::assertSame(1970, $limits2['since_year']);
        self::assertArrayNotHasKey('until_year', $limits2);
    }

    public function testGetYearLimitsRejectsInvalidId(): void
    {
        $this->expectException(ValidationException::class);
        RomanMissal::getYearLimits('nope');
    }

    public function testGetMissalIdsIncludesEverything(): void
    {
        $ids = RomanMissal::getMissalIds();
        self::assertContains(RomanMissal::EDITIO_TYPICA_1970, $ids);
        self::assertContains(RomanMissal::USA_EDITION_2011, $ids);
        self::assertContains(RomanMissal::CANADA_EDITION_2016, $ids);
    }

    public function testGetEditioTypicaIdsOnlyContainsEditioTypica(): void
    {
        $editioTypica = RomanMissal::getEditioTypicaIds();
        foreach ($editioTypica as $id) {
            self::assertStringStartsWith('EDITIO_TYPICA_', $id);
        }
        self::assertNotContains(RomanMissal::USA_EDITION_2011, $editioTypica);
        self::assertNotContains(RomanMissal::ITALY_EDITION_1983, $editioTypica);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function inForceDays(): array
    {
        return [
            'Latin 1970'    => [RomanMissal::EDITIO_TYPICA_1970, '1970-01-01'],
            'Latin 2002'    => [RomanMissal::EDITIO_TYPICA_TERTIA_2002, '2000-06-22'],
            'Latin 2008'    => [RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008, '2008-11-01'],
            'United States' => [RomanMissal::USA_EDITION_2011, '2011-11-27'],
            'Italy 1983'    => [RomanMissal::ITALY_EDITION_1983, '1983-11-27'],
            'Italy 2020'    => [RomanMissal::ITALY_EDITION_2020, '2021-04-04'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inForceDays')]
    public function testInUseFromGivesEachDecreeDay(string $missal, string $day): void
    {
        self::assertSame($day, RomanMissal::getInUseFrom($missal)->format('Y-m-d'));
    }

    public function testInUseFromFallsBackToJanuaryFirst(): void
    {
        self::assertSame('1979-01-01', RomanMissal::getInUseFrom(RomanMissal::NETHERLANDS_EDITION_1978)->format('Y-m-d'));
    }

    public function testInUseUntil(): void
    {
        self::assertSame('2000-06-22', RomanMissal::getInUseUntil(RomanMissal::ITALY_EDITION_1983)?->format('Y-m-d'));
        self::assertNull(RomanMissal::getInUseUntil(RomanMissal::EDITIO_TYPICA_TERTIA_2002));
    }

    public function testIsInForceOnBoundaries(): void
    {
        $day = static fn (string $ymd): \DateTimeImmutable => new \DateTimeImmutable($ymd, new \DateTimeZone('UTC'));
        self::assertFalse(RomanMissal::isInForceOn(RomanMissal::USA_EDITION_2011, $day('2011-11-26')));
        self::assertTrue(RomanMissal::isInForceOn(RomanMissal::USA_EDITION_2011, $day('2011-11-27')));
        self::assertTrue(RomanMissal::isInForceOn(RomanMissal::ITALY_EDITION_1983, $day('2000-06-21')));
        self::assertFalse(RomanMissal::isInForceOn(RomanMissal::ITALY_EDITION_1983, $day('2000-06-22')));
        self::assertFalse(RomanMissal::isInForceOn(RomanMissal::EDITIO_TYPICA_TERTIA_2002, $day('2000-06-21')));
        self::assertTrue(RomanMissal::isInForceOn(RomanMissal::EDITIO_TYPICA_TERTIA_2002, $day('2000-06-22')));
    }

    public function testIsInForceDuringYear(): void
    {
        self::assertFalse(RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_2002, 1999));
        self::assertTrue(RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_2002, 2000));
        self::assertFalse(RomanMissal::isInForceDuringYear(RomanMissal::ITALY_EDITION_1983, 1982));
        self::assertTrue(RomanMissal::isInForceDuringYear(RomanMissal::ITALY_EDITION_1983, 1983));
        self::assertTrue(RomanMissal::isInForceDuringYear(RomanMissal::ITALY_EDITION_1983, 2000));
        self::assertFalse(RomanMissal::isInForceDuringYear(RomanMissal::ITALY_EDITION_1983, 2001));
        self::assertFalse(RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008, 2007));
        self::assertTrue(RomanMissal::isInForceDuringYear(RomanMissal::EDITIO_TYPICA_TERTIA_EMENDATA_2008, 2008));
    }

    public function testTheUsSacramentariesFollowOneAnother(): void
    {
        $day = static fn (string $ymd): \DateTimeImmutable => new \DateTimeImmutable($ymd, new \DateTimeZone('UTC'));
        self::assertSame('1974-02-04', RomanMissal::getInUseFrom('US_1974')->format('Y-m-d'));
        self::assertSame('1985-03-01', RomanMissal::getInUseUntil('US_1974')?->format('Y-m-d'));
        self::assertSame('1985-03-01', RomanMissal::getInUseFrom('US_1985')->format('Y-m-d'));
        self::assertSame('2011-11-27', RomanMissal::getInUseUntil('US_1985')?->format('Y-m-d'));
        self::assertTrue(RomanMissal::isInForceOn('US_1974', $day('1985-02-28')));
        self::assertFalse(RomanMissal::isInForceOn('US_1974', $day('1985-03-01')));
        self::assertTrue(RomanMissal::isInForceOn('US_1985', $day('2011-11-26')));
        self::assertFalse(RomanMissal::isInForceOn('US_1985', $day('2011-11-27')));
        self::assertFalse(RomanMissal::isInForceOn('US_1974', $day('1974-02-03')));
        self::assertSame(['since_year' => 1974, 'until_year' => 1986], RomanMissal::getYearLimits('US_1974'));
        self::assertSame(['since_year' => 1985, 'until_year' => 2012], RomanMissal::getYearLimits('US_1985'));
        self::assertFalse(RomanMissal::getLectionaryFilePath('US_1974'));
        self::assertFalse(RomanMissal::getLectionaryFilePath('US_1985'));
    }
}
