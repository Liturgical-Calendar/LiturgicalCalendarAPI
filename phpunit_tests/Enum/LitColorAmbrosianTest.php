<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Enum;

use LiturgicalCalendar\Api\Enum\LitColor;
use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LitColor::class)]
final class LitColorAmbrosianTest extends TestCase
{
    use GettextLocaleTrait;

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
    }

    public function testMorelloAndBlackCasesExist(): void
    {
        $this->assertSame('morello', LitColor::MORELLO->value);
        $this->assertSame('black', LitColor::BLACK->value);
    }

    public function testMorelloAndBlackAreValidFromValue(): void
    {
        $this->assertSame(LitColor::MORELLO, LitColor::from('morello'));
        $this->assertSame(LitColor::BLACK, LitColor::from('black'));
    }

    /**
     * The test loads the Italian catalogue itself. It used to assume that none was loaded and assert the English source
     * strings, which held only until another test left Italian set (#1197).
     */
    public function testI18nItalian(): void
    {
        $this->useGettextLocale('it_IT');
        $this->assertSame('morello', LitColor::MORELLO->i18n('it_IT'));
        $this->assertSame('nero', LitColor::BLACK->i18n('it_IT'));
    }

    public function testI18nLatin(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        $this->assertSame('violaceus', LitColor::MORELLO->i18n(LitLocale::LATIN));
        $this->assertSame('niger', LitColor::BLACK->i18n(LitLocale::LATIN));
    }

    public function testExistingColorsUnchanged(): void
    {
        $this->assertSame('green', LitColor::GREEN->value);
        $this->assertSame('purple', LitColor::PURPLE->value);
    }
}
