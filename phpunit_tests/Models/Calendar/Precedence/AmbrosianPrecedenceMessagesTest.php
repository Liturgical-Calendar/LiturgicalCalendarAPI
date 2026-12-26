<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar\Precedence;

use LiturgicalCalendar\Api\Models\Calendar\CalendarMessage;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\LitSeason;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\AmbrosianPrecedenceResolver;
use LiturgicalCalendar\Api\Models\Calendar\Precedence\PrecedenceContext;
use LiturgicalCalendar\Api\LocaleDateFormatter;
use LiturgicalCalendar\Api\Params\CalendarParams;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Tests\Models\Calendar\Sanctorale\AmbrosianRealYearHarnessTrait;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The messages the Ambrosian precedence resolver adds to a calendar response are translatable frames (#1221): each
 * goes through gettext with numbered placeholders and a translators' comment, shows each celebration by its quoted
 * name and a date in the request's language, and leaves out event keys and ISO dates. The resolver's own loop-cap
 * diagnostic is not a liturgical message: it goes to the log.
 */
#[CoversClass(AmbrosianPrecedenceResolver::class)]
final class AmbrosianPrecedenceMessagesTest extends TestCase
{
    use AmbrosianRealYearHarnessTrait;
    use AmbrosianEventFactoryTrait;

    private const string RESOLVER = __DIR__ . '/../../../../src/Models/Calendar/Precedence/AmbrosianPrecedenceResolver.php';

    public function testEveryFrameIsTranslatable(): void
    {
        if (null === shell_exec('command -v xgettext')) {
            self::markTestSkipped('xgettext is not installed');
        }
        $pot = (string) shell_exec(
            'xgettext --from-code=UTF-8 --add-comments=' . escapeshellarg('translators:') . ' -o - ' . escapeshellarg(self::RESOLVER)
        );
        // One entry per frame: its comment lines, then its msgid (possibly split over several lines).
        preg_match_all('/((?:#\. [^\n]*\n)*)(?:#:[^\n]*\n)*(?:#,[^\n]*\n)*msgid ((?:"[^\n]*"\n)+)/', $pot, $entries, PREG_SET_ORDER);
        $frames = [];
        foreach ($entries as $entry) {
            $msgid = implode('', array_map(static fn (string $line): string => substr($line, 1, -1), explode("\n", trim($entry[2]))));
            if ('' === $msgid) {
                continue; // the header
            }
            $frames[$msgid] = $entry[1];
        }

        self::assertCount(11, $frames, 'Expected the eleven liturgical frames, got: ' . implode(' | ', array_keys($frames)));
        foreach ($frames as $msgid => $comment) {
            self::assertStringContainsString('translators:', $comment, "No translators' comment for: {$msgid}");
            // Every conversion, whatever its flags, width or precision, needs a position a translation can reorder; a
            // literal "%%" is not a conversion.
            self::assertSame(0, preg_match('/%(?!\d+\$)/', str_replace('%%', '', $msgid)), "Unnumbered placeholder in: {$msgid}");
            self::assertSame(0, preg_match('/\(%\d+\$s\)/', $msgid), "An event key in parentheses in: {$msgid}");
        }

        $source = (string) file_get_contents(self::RESOLVER);
        self::assertSame(0, preg_match('/addMessage\(sprintf\(\s*[\'"]/', $source), 'A message frame outside _()');
        self::assertStringNotContainsString('re-resolution cap', implode("\n", array_keys($frames)));
    }

    public function testSuppressionMessageShowsNamesAndALocalizedDate(): void
    {
        $cal      = $this->assembleAmbrosianYear(2025);
        $messages = [];
        ( new AmbrosianPrecedenceResolver() )->resolve($this->buildContextFor($cal, 2025, $messages));

        $texts = array_map(static fn (CalendarMessage $m): string => $m->text, $messages);
        $roch  = array_values(array_filter($texts, static fn (string $m): bool => str_contains($m, 'S. Rocco')));
        self::assertCount(1, $roch, 'Expected one message about St Roch in 2025: ' . implode("\n", $texts));
        self::assertStringContainsString("'S. Rocco'", $roch[0]);
        // With the year: an Ambrosian calendar is a liturgical year by default and spans two civil years.
        self::assertStringContainsString('16 agosto 2025', $roch[0]);
        self::assertStringNotContainsString('StRoch', $roch[0]);
        self::assertStringNotContainsString('2025-08-16', $roch[0]);
    }

    public function testANameWithAnApostropheOrAPercentIsAnArgumentNotAFormat(): void
    {
        $params = new CalendarParams();
        $params->setParams(['year' => 2026]);
        $params->setRite(Rite::AMBROSIAN);
        $cal      = new LiturgicalEventCollection($params);
        $messages = [];
        // An Italian formatter of its own: the harness reads the process locale, which only an earlier test sets.
        $ctx = new PrecedenceContext($cal, $params, new LocaleDateFormatter('it_IT'), $messages);

        $winner       = $this->makeEvent([
            'key'       => 'SomeSaintSolemnity',
            'date'      => '2026-07-20',
            'grade'     => LitGrade::HIGHER_SOLEMNITY,
            'season'    => LitSeason::ORDINARY_TIME,
            'dominical' => false,
            'proper'    => false,
        ]);
        $loser        = $this->makeEvent(['key' => 'SomeSaintMemorial', 'date' => '2026-07-20', 'grade' => LitGrade::MEMORIAL, 'proper' => false]);
        $winner->name = 'Sant’Ambrogio e sant\'Agostino';
        $loser->name  = 'Memoria al 100%s %1$s';
        $ctx->cal->addLiturgicalEvent('SomeSaintSolemnity', $winner);
        $ctx->cal->addLiturgicalEvent('SomeSaintMemorial', $loser);

        ( new AmbrosianPrecedenceResolver() )->resolve($ctx);

        self::assertCount(1, $messages);
        self::assertStringContainsString("'Memoria al 100%s %1\$s'", $messages[0]->text);
        self::assertStringContainsString("'Sant’Ambrogio e sant'Agostino'", $messages[0]->text);
        self::assertStringContainsString('20 luglio 2026', $messages[0]->text);
    }

    public function testLoopCapGoesToTheLogNotTheResponse(): void
    {
        $params = new CalendarParams();
        $params->setParams(['year' => 2026]);
        $params->setRite(Rite::AMBROSIAN);
        $messages = [];
        $ctx      = $this->buildContextFor(new LiturgicalEventCollection($params), 2026, $messages);
        $log      = new TestHandler();

        // A cap of no passes reaches the cap at once.
        ( new AmbrosianPrecedenceResolver(new Logger('precedence', [$log]), 0) )->resolve($ctx);

        self::assertSame([], $messages);
        self::assertTrue($log->hasWarningThatContains('re-resolution cap'));
    }
}
