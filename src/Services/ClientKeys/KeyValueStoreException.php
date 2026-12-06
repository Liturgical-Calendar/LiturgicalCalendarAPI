<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

/**
 * Any backend failure of a {@see KeyValueStore}. {@see self::isConnectionFailure()} tells a lost or refused connection
 * (worth not trying again for the rest of the request) from an error reply to one command.
 */
final class KeyValueStoreException extends \RuntimeException
{
    private bool $connectionFailure = false;

    public static function connectionFailure(string $message, ?\Throwable $previous = null): self
    {
        $e                    = new self($message, 0, $previous);
        $e->connectionFailure = true;

        return $e;
    }

    public function isConnectionFailure(): bool
    {
        return $this->connectionFailure;
    }
}
