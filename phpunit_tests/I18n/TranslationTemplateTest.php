<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\I18n;

use PHPUnit\Framework\TestCase;

/**
 * The template Weblate translates must hold only strings the API emits. A test's gettext calls are not among them:
 * once extracted they become translation units in every catalogue, and a translator (or auto-translate) who fills
 * one in can turn the test that relies on it being untranslated red after the next Weblate merge.
 */
final class TranslationTemplateTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../';

    public function testTheTemplateHoldsNoStringFromTheTests(): void
    {
        $template = file_get_contents(self::ROOT . 'i18n/litcal.pot');
        self::assertIsString($template);
        self::assertDoesNotMatchRegularExpression('~^#: phpunit_tests/~m', $template);
    }

    public function testCiExtractsTheTemplateWithoutTheTests(): void
    {
        $workflow = file_get_contents(self::ROOT . '.github/workflows/main.yml');
        self::assertIsString($workflow);
        self::assertStringContainsString("-o i18n/litcal.pot $(git ls-files '*.php' ':!phpunit_tests')", $workflow);
    }
}
