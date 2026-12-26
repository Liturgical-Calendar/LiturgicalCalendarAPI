<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\RegionalData;

use LiturgicalCalendar\Api\Models\RegionalData\RowDecree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A row's decree names its authority and at least one way of finding the document, and words itself for a message.
 * With no translation loaded, gettext returns the msgid, so the English wording is asserted.
 */
#[CoversClass(RowDecree::class)]
final class RowDecreeTest extends TestCase
{
    public function testCitationNamesTheAuthorityAndProtocol(): void
    {
        self::assertSame(
            'a decree of the Apostolic See (Prot. N. 291/15)',
            RowDecree::fromObject((object) ['authority' => 'dicastery', 'protocol' => '291/15'])->citation()
        );
        self::assertSame(
            'a decree of the Bishops\' Conference',
            RowDecree::fromObject((object) ['authority' => 'bishops_conference', 'date' => '2016-01'])->citation()
        );
        self::assertSame(
            'a decree of the diocesan Bishop (Prot. N. 12/2021)',
            RowDecree::fromArray(['authority' => 'local_ordinary', 'protocol' => '12/2021'])->citation()
        );
    }

    public function testCitationEscapesTheProtocolForTheHtmlOfAMessage(): void
    {
        self::assertSame(
            'a decree of the Apostolic See (Prot. N. 1/15&lt;b&gt; &amp; &quot;x&quot;)',
            RowDecree::fromArray(['authority' => 'dicastery', 'protocol' => '1/15<b> & "x"'])->citation()
        );
    }

    public function testAnAuthorityAloneIsRefused(): void
    {
        $this->expectException(\ValueError::class);
        RowDecree::fromObject((object) ['authority' => 'dicastery']);
    }

    public function testAnUnknownAuthorityIsRefused(): void
    {
        $this->expectException(\ValueError::class);
        RowDecree::fromObject((object) ['authority' => 'pope', 'protocol' => '1/15']);
    }
}
