<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * The texts of the messages of a decoded `/calendar` response (#1303): each message is an object with its `text`, its
 * `kind`, an optional `date` and its `event_keys`. A message of another shape fails the test that reads it, so that a
 * filter on the texts cannot pass because it found nothing to filter.
 */
final class MessageTexts
{
    /**
     * @param mixed $messages The `messages` of a response decoded as associative arrays.
     * @return list<string>
     */
    public static function of(mixed $messages): array
    {
        Assert::assertIsArray($messages);
        $texts = [];
        foreach ($messages as $message) {
            Assert::assertIsArray($message, 'A message is an object: ' . var_export($message, true));
            Assert::assertIsString($message['text'] ?? null, 'A message has a text');
            Assert::assertIsString($message['kind'] ?? null, 'A message has a kind');
            $texts[] = $message['text'];
        }
        return $texts;
    }

    /**
     * The kind of the one message whose plain text contains every needle.
     *
     * @param mixed $messages The `messages` of a response decoded as associative arrays.
     */
    public static function kindOf(mixed $messages, string ...$needles): string
    {
        Assert::assertIsArray($messages);
        $found = array_values(array_filter(
            $messages,
            static fn (mixed $m): bool => is_array($m) && is_string($m['text'] ?? null)
                && array_all($needles, static fn (string $needle): bool => str_contains(strip_tags($m['text']), $needle))
        ));
        Assert::assertCount(1, $found, 'One message contains all of: ' . implode(' | ', $needles));
        Assert::assertIsArray($found[0]);
        Assert::assertIsString($found[0]['kind'] ?? null);
        return $found[0]['kind'];
    }
}
