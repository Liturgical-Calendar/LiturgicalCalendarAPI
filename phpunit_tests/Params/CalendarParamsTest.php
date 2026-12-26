<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Params;

use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\ChrismMass;
use LiturgicalCalendar\Api\Enum\CorpusChristi;
use LiturgicalCalendar\Api\Enum\Epiphany;
use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Enum\YearType;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CalendarParams::class)]
final class CalendarParamsTest extends TestCase
{
    use ShadowProjectRootTrait;

    private static string $savedApiPath     = '';
    private static string $savedApiFilePath = '';

    public static function setUpBeforeClass(): void
    {
        // CalendarParams builds the calendars metadata index in-process from
        // local source data (no HTTP self-call), so pin Router::$apiPath/
        // $apiFilePath to the real project root the way the production Router
        // does, making JsonData::*->path() resolve to the bundled sourcedata.
        self::$savedApiPath     = isset(Router::$apiPath) ? Router::$apiPath : '';
        self::$savedApiFilePath = isset(Router::$apiFilePath) ? Router::$apiFilePath : '';
        Router::$apiPath        = '';
        Router::$apiFilePath    = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiPath     = self::$savedApiPath;
        Router::$apiFilePath = self::$savedApiFilePath;
    }

    public function testConstructorAppliesDefaults(): void
    {
        $params = new CalendarParams();

        self::assertSame((int) date('Y'), $params->Year);
        self::assertSame(LitLocale::LATIN, $params->Locale);
        self::assertSame(YearType::LITURGICAL, $params->YearType);
        self::assertSame(Epiphany::JAN6, $params->Epiphany);
        self::assertSame(Ascension::THURSDAY, $params->Ascension);
        self::assertSame(CorpusChristi::THURSDAY, $params->CorpusChristi);
        self::assertNull($params->ReturnType);
        self::assertNull($params->NationalCalendar);
        self::assertNull($params->DiocesanCalendar);
        self::assertFalse($params->EternalHighPriest);
    }

    public function testEmptyParamsLeavesDefaultsUnchanged(): void
    {
        $params = new CalendarParams();
        $params->setParams([]);

        self::assertSame((int) date('Y'), $params->Year);
    }

    public function testValidYearAsIntegerIsApplied(): void
    {
        $params = new CalendarParams();
        $params->setParams(['year' => 2030]);

        self::assertSame(2030, $params->Year);
    }

    public function testValidYearAsFourDigitStringIsApplied(): void
    {
        $params = new CalendarParams();
        $params->setParams(['year' => '2025']);

        self::assertSame(2025, $params->Year);
    }

    public function testYearStringWithWrongLengthIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('numeric String with 4 digits');

        $params->setParams(['year' => '202']);
    }

    public function testYearBelowLowerLimitIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('out of bounds');

        $params->setParams(['year' => 1969]);
    }

    public function testYearAboveUpperLimitIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('out of bounds');

        $params->setParams(['year' => 10000]);
    }

    public function testEpiphanyAscensionAndCorpusChristiAreApplied(): void
    {
        $params = new CalendarParams();
        $params->setParams([
            'epiphany'       => 'SUNDAY_JAN2_JAN8',
            'ascension'      => 'SUNDAY',
            'corpus_christi' => 'SUNDAY',
        ]);

        self::assertSame(Epiphany::SUNDAY_JAN2_JAN8, $params->Epiphany);
        self::assertSame(Ascension::SUNDAY, $params->Ascension);
        self::assertSame(CorpusChristi::SUNDAY, $params->CorpusChristi);
    }

    public function testInvalidEpiphanyIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `epiphany`');

        $params->setParams(['epiphany' => 'NOPE']);
    }

    public function testInvalidAscensionIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `ascension`');

        $params->setParams(['ascension' => 'NOPE']);
    }

    public function testInvalidCorpusChristiIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `corpus_christi`');

        $params->setParams(['corpus_christi' => 'NOPE']);
    }

    public function testChrismMassIsHolyThursdayUnlessRequested(): void
    {
        $params = new CalendarParams();
        self::assertNull($params->ChrismMass);

        $params->setParams(['chrism_mass' => 'HOLY_TUESDAY']);
        self::assertSame(ChrismMass::HOLY_TUESDAY, $params->ChrismMass);
    }

    public function testInvalidChrismMassIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `chrism_mass`');

        $params->setParams(['chrism_mass' => 'HOLY_FRIDAY']);
    }

    public function testYearTypeIsApplied(): void
    {
        $params = new CalendarParams();
        $params->setParams(['year_type' => 'CIVIL']);

        self::assertSame(YearType::CIVIL, $params->YearType);
    }

    public function testInvalidYearTypeIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `year_type`');

        $params->setParams(['year_type' => 'lunar']);
    }

    public function testEternalHighPriestAcceptsBoolean(): void
    {
        $params = new CalendarParams();
        $params->setParams(['eternal_high_priest' => true]);

        self::assertTrue($params->EternalHighPriest);
    }

    public function testEternalHighPriestAcceptsBooleanishString(): void
    {
        $params = new CalendarParams();
        $params->setParams(['eternal_high_priest' => 'true']); // @phpstan-ignore-line

        self::assertTrue($params->EternalHighPriest);
    }

    public function testEternalHighPriestRejectsGarbage(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('eternal_high_priest');

        $params->setParams(['eternal_high_priest' => 'maybe']); // @phpstan-ignore-line
    }

    public function testLocaleIsCanonicalisedAndAccepted(): void
    {
        $params = new CalendarParams();
        $params->setParams(['locale' => 'en-us']);

        self::assertSame('en_US', $params->Locale);
    }

    public function testInvalidLocaleIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `locale`');

        $params->setParams(['locale' => 'xx_YY']);
    }

    public function testEmptyLocaleStringIsRejected(): void
    {
        // Rejected deterministically by an explicit empty/whitespace guard,
        // independent of the ambient ICU default (\Locale::getDefault()), which
        // other requests/tests can mutate via \Locale::setDefault().
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `locale`');

        $params->setParams(['locale' => '']);
    }

    public function testWhitespaceOnlyLocaleStringIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `locale`');

        $params->setParams(['locale' => '   ']);
    }

    public function testReturnTypeIsApplied(): void
    {
        $params = new CalendarParams();
        $params->setParams(['return_type' => 'YML']);

        self::assertSame(ReturnTypeParam::YAML, $params->ReturnType);
    }

    public function testReturnTypeRespectsAllowedSubset(): void
    {
        $params = new CalendarParams();
        $params->setAllowedReturnTypes([ReturnTypeParam::JSON]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameter `return_type`');

        $params->setParams(['return_type' => 'XML']);
    }

    public function testNationalCalendarIsAcceptedFromMetadata(): void
    {
        $params = new CalendarParams();
        $params->setParams(['national_calendar' => 'IT']);

        self::assertSame('IT', $params->NationalCalendar);
    }

    public function testVaticanIsAcceptedAsImplicitNationalCalendar(): void
    {
        // 'VA' is the General Roman Calendar — accepted even when not present
        // in the metadata's national_calendars_keys list.
        $params = new CalendarParams();
        $params->setParams(['national_calendar' => 'VA']);

        self::assertSame('VA', $params->NationalCalendar);
    }

    public function testUnknownNationalCalendarIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('national_calendar');

        $params->setParams(['national_calendar' => 'ZZ']);
    }

    public function testDiocesanCalendarIsAcceptedFromMetadata(): void
    {
        $params = new CalendarParams();
        $params->setParams(['diocesan_calendar' => 'romamo_it']);

        self::assertSame('romamo_it', $params->DiocesanCalendar);
    }

    public function testUnknownDiocesanCalendarIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Diocesan calendar');

        $params->setParams(['diocesan_calendar' => 'nowhere']);
    }

    public function testAmbrosianRiteAcceptsMatchingAmbrosianDiocese(): void
    {
        $params = new CalendarParams();
        $params->setRite(Rite::AMBROSIAN);
        $params->setParams(['diocesan_calendar' => 'milano_it']);

        self::assertSame('milano_it', $params->DiocesanCalendar);
    }

    public function testRomanRiteRejectsAmbrosianDiocese(): void
    {
        $params = new CalendarParams();
        $params->setRite(Rite::ROMAN);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('belongs to the ambrosian rite, not the requested roman rite');

        $params->setParams(['diocesan_calendar' => 'milano_it']);
    }

    public function testAmbrosianRiteRejectsRomanDiocese(): void
    {
        $params = new CalendarParams();
        $params->setRite(Rite::AMBROSIAN);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('belongs to the roman rite, not the requested ambrosian rite');

        $params->setParams(['diocesan_calendar' => 'agrige_it']);
    }

    public function testRomanRiteAcceptsRomanDioceseUnchanged(): void
    {
        // Guards against regressions to the pre-existing Roman diocese
        // validation path while adding rite-scoped enforcement above.
        $params = new CalendarParams();
        $params->setRite(Rite::ROMAN);
        $params->setParams(['diocesan_calendar' => 'agrige_it']);

        self::assertSame('agrige_it', $params->DiocesanCalendar);
    }

    public function testHolyDaysOfObligationOverride(): void
    {
        $params = new CalendarParams();
        $params->setParams([
            'holydays_of_obligation' => [
                'Christmas'            => true,
                'Epiphany'             => false,
                'Ascension'            => true,
                'CorpusChristi'        => true,
                'MaryMotherOfGod'      => true,
                'ImmaculateConception' => true,
                'Assumption'           => true,
                'StJoseph'             => true,
                'StsPeterPaulAp'       => true,
                'AllSaints'            => true,
            ],
        ]);

        self::assertFalse($params->HolyDaysOfObligation['Epiphany']);
        self::assertTrue($params->HolyDaysOfObligation['Christmas']);
    }

    public function testHolyDaysOfObligationMissingRequiredKeyIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('missing required keys');

        $params->setParams([
            'holydays_of_obligation' => [
                'Christmas'            => true,
                'Epiphany'             => true,
                'Ascension'            => true,
                'CorpusChristi'        => true,
                'MaryMotherOfGod'      => true,
                'ImmaculateConception' => true,
                'Assumption'           => true,
                'StJoseph'             => true,
                'StsPeterPaulAp'       => true,
                // AllSaints intentionally missing
            ],
        ]);
    }

    public function testHolyDaysOfObligationUnknownKeyIsRejected(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Invalid key');

        $params->setParams([
            'holydays_of_obligation' => [
                'Christmas'            => true,
                'Epiphany'             => true,
                'Ascension'            => true,
                'CorpusChristi'        => true,
                'MaryMotherOfGod'      => true,
                'ImmaculateConception' => true,
                'Assumption'           => true,
                'StJoseph'             => true,
                'StsPeterPaulAp'       => true,
                'AllSaints'            => true,
                'NotAHoliday'          => true,
            ],
        ]);
    }

    public function testNonStringValueRejectedForStringParam(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Expected value of type String');

        $params->setParams(['locale' => 123]); // @phpstan-ignore-line
    }

    public function testInitParamsFromRequestPathYearOnly(): void
    {
        $params = new CalendarParams();
        $params->initParamsFromRequestPath(['2024']);

        self::assertSame(2024, $params->Year);
    }

    public function testInitParamsFromRequestPathRequiresNumericYear(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Year value');

        $params->initParamsFromRequestPath(['notayear']);
    }

    public function testInitParamsFromRequestPathNationFormat(): void
    {
        $params = new CalendarParams();
        $params->initParamsFromRequestPath(['nation', 'IT', '2024']);

        self::assertSame('IT', $params->NationalCalendar);
        self::assertSame(2024, $params->Year);
    }

    public function testInitParamsFromRequestPathDioceseFormat(): void
    {
        $params = new CalendarParams();
        $params->initParamsFromRequestPath(['diocese', 'romamo_it']);

        self::assertSame('romamo_it', $params->DiocesanCalendar);
    }

    public function testInitParamsFromRequestPathRejectsBadCategory(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('first parameter');

        $params->initParamsFromRequestPath(['planet', 'mars']);
    }

    public function testInitParamsFromRequestPathRejectsTooManyParts(): void
    {
        $params = new CalendarParams();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at most three');

        $params->initParamsFromRequestPath(['nation', 'IT', '2024', 'extra']);
    }

    public function testInitParamsFromRequestPathGroupFormat(): void
    {
        $params = new CalendarParams();
        $params->initParamsFromRequestPath(['group', 'it-lazio', '2024']);

        self::assertSame('it-lazio', $params->DiocesanGroup);
        self::assertSame('IT', $params->NationalCalendar);
        self::assertNull($params->DiocesanCalendar);
        self::assertSame(2024, $params->Year);
        self::assertSame(['romamo_it', 'socaap_it'], $params->diocesanGroup()?->dioceses);
    }

    public function testInitParamsFromRequestPathUnknownGroupIsNotFound(): void
    {
        $params = new CalendarParams();

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('it-nowhere');

        $params->initParamsFromRequestPath(['group', 'it-nowhere']);
    }

    /**
     * The client asked for the group, not for its nation: a group file naming a nation with no calendar is our error.
     */
    public function testAGroupOfAnUnknownNationIsADataErrorNotAClientError(): void
    {
        $saved = Router::$apiFilePath;
        $root  = self::createShadowProjectRoot($saved, 'litcal-params-group');
        try {
            Router::$apiFilePath = $root . DIRECTORY_SEPARATOR;
            file_put_contents(
                strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'xx-test']),
                json_encode(['id' => 'xx-test', 'nation' => 'XX', 'labels' => ['en' => 'Test'], 'dioceses' => ['romamo_it']], JSON_THROW_ON_ERROR)
            );

            $this->expectException(ServiceUnavailableException::class);
            $this->expectExceptionMessage('`XX`');
            ( new CalendarParams() )->initParamsFromRequestPath(['group', 'xx-test']);
        } finally {
            Router::$apiFilePath = $saved;
            self::removeTree($root);
        }
    }

    public function testInitParamsFromRequestPathMalformedGroupIdIsNotFound(): void
    {
        $params = new CalendarParams();

        $this->expectException(NotFoundException::class);

        $params->initParamsFromRequestPath(['group', 'Diocesi del Lazio']);
    }

    public function testInitParamsFromRequestPathGroupUnderTheAmbrosianRiteIsRejected(): void
    {
        $params = new CalendarParams();
        $params->setRite(Rite::AMBROSIAN);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Roman rite');

        $params->initParamsFromRequestPath(['group', 'it-lazio']);
    }
}
