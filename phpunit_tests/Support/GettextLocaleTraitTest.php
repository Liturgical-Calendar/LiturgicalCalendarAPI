<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * The trait must hand back the `litcal` domain as it found it: its directory and codeset bindings are process-global,
 * and pgettext() reads `litcal` explicitly, so a binding left behind would steer every later test's lookups.
 */
final class GettextLocaleTraitTest extends TestCase
{
    use GettextLocaleTrait;

    public function testRestoreHandsBackTheDomainBindings(): void
    {
        $directory = bindtextdomain('litcal', null);
        $codeset   = bind_textdomain_codeset('litcal', null);
        $elsewhere = sys_get_temp_dir();
        bindtextdomain('litcal', $elsewhere);
        bind_textdomain_codeset('litcal', 'ISO-8859-1');
        try {
            $this->useGettextLocale('it_IT');
            $this->restoreGettextLocale();
            self::assertSame(realpath($elsewhere), realpath((string) bindtextdomain('litcal', null)));
            self::assertSame('ISO-8859-1', bind_textdomain_codeset('litcal', null));
        } finally {
            // A failure before the explicit restore above must not leave the locale or Router's path behind either.
            $this->restoreGettextLocale();
            if (is_string($directory)) {
                bindtextdomain('litcal', $directory);
            }
            bind_textdomain_codeset('litcal', is_string($codeset) ? $codeset : 'UTF-8');
        }
    }
}
