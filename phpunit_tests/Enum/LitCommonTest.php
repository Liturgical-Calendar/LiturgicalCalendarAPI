<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Enum;

use LiturgicalCalendar\Api\Enum\LitCommon;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LitCommon::class)]
final class LitCommonTest extends TestCase
{
    use GettextLocaleTrait;

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
    }

    public function testCaseValuesMatchEnglish(): void
    {
        self::assertSame('Proper', LitCommon::PROPRIO->value);
        self::assertSame('Blessed Virgin Mary', LitCommon::BEATAE_MARIAE_VIRGINIS->value);
        self::assertSame('', LitCommon::NONE->value);
    }

    public function testGeneralCommonsConstantContents(): void
    {
        self::assertContains(LitCommon::PROPRIO, LitCommon::COMMUNES_GENERALIS);
        self::assertContains(LitCommon::DEDICATIONIS_ECCLESIAE, LitCommon::COMMUNES_GENERALIS);
        self::assertContains(LitCommon::SANCTORUM_ET_SANCTARUM, LitCommon::COMMUNES_GENERALIS);
        self::assertCount(8, LitCommon::COMMUNES_GENERALIS);
    }

    public function testSubCommonGroupings(): void
    {
        self::assertContains(LitCommon::PRO_UNO_MARTYRE, LitCommon::COMMUNE_MARTYRUM);
        self::assertContains(LitCommon::PRO_PAPA, LitCommon::COMMUNE_PASTORUM);
        self::assertContains(LitCommon::PRO_UNA_VIRGINE, LitCommon::COMMUNE_VIRGINUM);
        self::assertContains(LitCommon::PRO_ABBATE, LitCommon::COMMUNE_SANCTORUM);
    }

    public function testTranslateReturnsStrings(): void
    {
        foreach (LitCommon::cases() as $case) {
            $translated = $case->translate();
            self::assertIsString($translated);
        }
        // NONE always translates to empty string.
        self::assertSame('', LitCommon::NONE->translate());
    }

    /**
     * A general common's label is its whole phrase: a bare name ("Martyrs") is not printed anywhere, and offering it
     * to translators would ask for a string the output never shows.
     */
    public function testAGeneralCommonTranslatesToItsWholePhrase(): void
    {
        // English, whatever locale another test left behind (#1197).
        $this->useGettextLocale('en_US');
        foreach (LitCommon::COMMUNES_GENERALIS as $common) {
            if (LitCommon::PROPRIO === $common) {
                continue;
            }
            self::assertSame($common->fromTheCommon(), $common->translate(), $common->name);
        }
        self::assertSame('Proper', LitCommon::PROPRIO->translate());
    }

    public function testEveryGeneralCommonButTheProperHasBothPhrases(): void
    {
        // The English wording, of The Roman Missal (2011): an earlier test may have left another catalogue active
        $this->useGettextLocale('en_US');
        $expected = [
            'DEDICATIONIS_ECCLESIAE' => 'the Dedication of a Church',
            'BEATAE_MARIAE_VIRGINIS' => 'the Blessed Virgin Mary',
            'MARTYRUM'               => 'Martyrs',
            'PASTORUM'               => 'Pastors',
            'DOCTORUM'               => 'Doctors of the Church',
            'VIRGINUM'               => 'Virgins',
            'SANCTORUM_ET_SANCTARUM' => 'Holy Men and Women',
        ];
        foreach (LitCommon::COMMUNES_GENERALIS as $common) {
            if (LitCommon::PROPRIO === $common) {
                continue;
            }
            self::assertSame('From the Common of ' . $expected[$common->name], $common->fromTheCommon());
            self::assertSame('or from the Common of ' . $expected[$common->name], $common->orFromTheCommon());
        }
    }

    public function testASpecificCommonHasNoContinuationPhrase(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('PRO_PAPA');
        LitCommon::PRO_PAPA->orFromTheCommon();
    }
}
