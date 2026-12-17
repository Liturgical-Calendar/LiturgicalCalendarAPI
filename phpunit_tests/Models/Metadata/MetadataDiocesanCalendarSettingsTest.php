<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Metadata;

use LiturgicalCalendar\Api\Enum\Ascension;
use LiturgicalCalendar\Api\Enum\SundayTransfer;
use LiturgicalCalendar\Api\Models\Metadata\MetadataDiocesanCalendarSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MetadataDiocesanCalendarSettings::class)]
final class MetadataDiocesanCalendarSettingsTest extends TestCase
{
    public function testOnlyTheSettingsOfTheDioceseAreKept(): void
    {
        $source = ['ascension' => 'THURSDAY', 'assumption' => 'SUNDAY_AFTER', 'all_saints' => 'FIXED_DATE'];

        foreach ([MetadataDiocesanCalendarSettings::fromArray($source), MetadataDiocesanCalendarSettings::fromObject((object) $source)] as $settings) {
            self::assertSame($source, $settings->jsonSerialize());
            self::assertSame(
                ['ascension' => Ascension::THURSDAY, 'assumption' => SundayTransfer::SUNDAY_AFTER, 'all_saints' => SundayTransfer::FIXED_DATE],
                iterator_to_array($settings)
            );
        }
    }
}
