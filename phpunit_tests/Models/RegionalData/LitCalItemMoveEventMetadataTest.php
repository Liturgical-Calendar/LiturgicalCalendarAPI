<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\RegionalData;

use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemMoveEventMetadata;
use LiturgicalCalendar\Api\Models\RegionalData\RowDecree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A national move rests on a Missal or on a decree; it needs one of the two.
 */
#[CoversClass(LitCalItemMoveEventMetadata::class)]
final class LitCalItemMoveEventMetadataTest extends TestCase
{
    private const BASE   = ['since_year' => 2016, 'reason' => 'make way for a test'];
    private const DECREE = ['authority' => 'bishops_conference', 'protocol' => '1/16'];

    public function testAMissalAndNoDecree(): void
    {
        $fromObject = LitCalItemMoveEventMetadata::fromObject((object) ( self::BASE + ['missal' => 'CA_2016'] ));
        $fromArray  = LitCalItemMoveEventMetadata::fromArray(self::BASE + ['missal' => 'CA_2016']);
        foreach ([$fromObject, $fromArray] as $metadata) {
            self::assertSame('CA_2016', $metadata->missal);
            self::assertNull($metadata->decree);
        }
    }

    public function testADecreeAndNoMissal(): void
    {
        $fromObject = LitCalItemMoveEventMetadata::fromObject((object) ( self::BASE + ['decree' => (object) self::DECREE] ));
        $fromArray  = LitCalItemMoveEventMetadata::fromArray(self::BASE + ['decree' => self::DECREE]);
        foreach ([$fromObject, $fromArray] as $metadata) {
            self::assertNull($metadata->missal);
            self::assertInstanceOf(RowDecree::class, $metadata->decree);
            self::assertSame('bishops_conference', $metadata->decree->authority);
            self::assertSame('a decree of the Bishops\' Conference (Prot. N. 1/16)', $metadata->citation());
        }
    }

    public function testNeitherIsRefusedFromAnObject(): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessageMatches('/missal.*decree/');
        LitCalItemMoveEventMetadata::fromObject((object) self::BASE);
    }

    public function testNeitherIsRefusedFromAnArray(): void
    {
        $this->expectException(\ValueError::class);
        $this->expectExceptionMessageMatches('/missal.*decree/');
        LitCalItemMoveEventMetadata::fromArray(self::BASE);
    }
}
