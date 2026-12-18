<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Repositories;

/**
 * A key being registered was stored or deleted by another process while the registration ran, so that neither its
 * presence nor the application's state explains why nothing was inserted. Running the registration again settles it.
 */
final class ConcurrentKeyChangeException extends \RuntimeException
{
}
