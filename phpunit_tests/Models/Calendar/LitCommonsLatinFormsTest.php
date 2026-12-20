<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar;

use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * `LitCommons::fullTranslate()` must render wholly in Latin for either accepted Latin form, never as a mixture (#865).
 *
 * Given `la_VA` the result was once half Latin and half English: "From the Common Martyrum: … ; or …", because the
 * pieces of the string did not all test for Latin the same way. Latin now reads the Latin catalogue like any other
 * language, so the question is whether both forms select it.
 */
#[CoversClass(LitCommons::class)]
final class LitCommonsLatinFormsTest extends TestCase
{
    use GettextLocaleTrait;

    /** Missale Romanum (2002): "De Communi martyrum (…), vel de Communi pastorum". */
    private const MARTYRS_OR_PASTORS = 'De Communi martyrum, vel de Communi pastorum';

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
    }

    /**
     * Two commons, so the opening phrase, the separator and the continuation phrase are all exercised.
     */
    private function multipleCommons(): LitCommons
    {
        $commons = LitCommons::create([LitCommon::MARTYRUM, LitCommon::PASTORUM]);
        self::assertNotNull($commons);
        return $commons;
    }

    public function testBothLatinFormsRenderTheMissalPhrase(): void
    {
        foreach ([LitLocale::LATIN_PRIMARY_LANGUAGE, LitLocale::LATIN] as $latin) {
            $this->useGettextLocale($latin);
            self::assertSame(self::MARTYRS_OR_PASTORS, $this->multipleCommons()->fullTranslate($latin), "{$latin} (#865)");
        }
    }

    /**
     * The complement: a non-Latin locale must still take its own catalogue, so the Latin path cannot be mistaken for
     * "always Latin".
     */
    public function testNonLatinLocaleIsNotRenderedInLatin(): void
    {
        $this->useGettextLocale('en_US');
        self::assertSame('From the Common of Martyrs, or from the Common of Pastors', $this->multipleCommons()->fullTranslate('en_US'));
    }
}
