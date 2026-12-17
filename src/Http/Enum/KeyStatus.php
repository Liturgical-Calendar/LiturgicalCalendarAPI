<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Http\Enum;

use Psr\Http\Message\ServerRequestInterface;

/**
 * What the key middlewares concluded about the key a request carried.
 *
 * `NONE` means no key was sent. `UNVERIFIABLE` means one was sent but the database could not be asked, which is not the
 * same as the key being wrong. Read from the {@see self::ATTRIBUTE} request attribute with {@see self::of()}.
 */
enum KeyStatus: string
{
    case NONE         = 'none';
    case VALID        = 'valid';
    case INVALID      = 'invalid';
    case UNVERIFIABLE = 'unverifiable';

    public const ATTRIBUTE = 'key_status';

    /** The status the key middlewares recorded on the request; `NONE` when none did. */
    public static function of(ServerRequestInterface $request): self
    {
        $status = $request->getAttribute(self::ATTRIBUTE);

        return $status instanceof self ? $status : self::NONE;
    }
}
