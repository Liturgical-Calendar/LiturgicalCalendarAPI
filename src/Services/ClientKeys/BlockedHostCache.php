<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use Psr\Log\LoggerInterface;

/**
 * Blocked websites cached in a {@see KeyValueStore} hash (website => reason, plus a `__loaded` marker so an
 * empty block list is cached too). Without a store, or when it errors, every lookup goes to the repository.
 */
class BlockedHostCache
{
    public const KEY     = 'litcal:client-blocked-hosts';
    public const TTL     = 300;
    private const LOADED = '__loaded';

    private static bool $logged = false;

    public function __construct(
        private readonly InstallationRepository $repo,
        private readonly ?KeyValueStore $store,
        private readonly ?LoggerInterface $logger = null
    ) {
    }

    public function reasonFor(string $website): ?string
    {
        if ($this->store === null) {
            return $this->repo->blockReason($website);
        }

        try {
            $hosts = $this->store->hGetAll(self::KEY);
            if ($hosts === []) {
                $hosts = $this->repo->blockedHosts();
                $this->store->hMSet(self::KEY, [self::LOADED => '1'] + $hosts);
                $this->store->expire(self::KEY, self::TTL);
            }
        } catch (KeyValueStoreException $e) {
            $this->logOnce($e);

            return $this->repo->blockReason($website);
        }

        return $website !== self::LOADED ? ( $hosts[$website] ?? null ) : null;
    }

    public function invalidate(): void
    {
        if ($this->store === null) {
            return;
        }
        try {
            $this->store->del(self::KEY);
        } catch (KeyValueStoreException $e) {
            $this->logOnce($e);
        }
    }

    /** @internal For the test suite. */
    public static function resetLoggedState(): void
    {
        self::$logged = false;
    }

    private function logOnce(KeyValueStoreException $e): void
    {
        if (self::$logged) {
            return;
        }
        self::$logged = true;
        $message      = 'Blocked-website cache unavailable, reading the database instead: ' . $e->getMessage();
        if ($this->logger !== null) {
            $this->logger->warning($message);

            return;
        }
        error_log($message);
    }
}
