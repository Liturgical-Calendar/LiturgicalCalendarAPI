<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use Psr\Log\LoggerInterface;

/**
 * Blocked websites cached in a {@see KeyValueStore} hash (website => reason, plus a `__loaded` marker so an
 * empty block list is cached too). A lookup reads only the marker and the one website (HMGET), never the whole hash.
 * Without a store, or when it errors, every lookup goes to the repository.
 *
 * A rebuild is written to a temporary key and RENAMEd over the live one, so readers never see a half-written hash and
 * no stale field survives it. {@see self::invalidate()} bumps a generation counter before deleting the hash; a rebuild
 * that sees the generation change while it ran (an admin blocked or unblocked meanwhile, so what it read from the
 * database may be stale) deletes what it wrote instead of leaving it cached for {@see self::TTL} seconds.
 */
class BlockedHostCache
{
    public const KEY            = 'litcal:client-blocked-hosts';
    public const GENERATION_KEY = self::KEY . ':generation';
    public const TTL            = 300;
    private const LOADED        = '__loaded';
    private const GENERATION    = 'v';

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

        if ($website === self::LOADED) {
            return null;
        }

        try {
            $fields = $this->store->hMGet(self::KEY, [self::LOADED, $website]);
            if ($fields[self::LOADED] !== null) {
                return $fields[$website];
            }

            return $this->rebuild($this->store)[$website] ?? null;
        } catch (KeyValueStoreException $e) {
            $this->logOnce($e);

            return $this->repo->blockReason($website);
        }
    }

    /**
     * The block reason as the cache alone knows it, for when the database cannot be asked.
     *
     * @return ?string Null when the website is not blocked, and also when the cache is cold or cannot be read:
     *                 without the database there is no way to tell, and reads stay served.
     */
    public static function cachedReason(?KeyValueStore $store, string $website): ?string
    {
        if ($store === null || $website === self::LOADED) {
            return null;
        }
        try {
            return $store->hMGet(self::KEY, [self::LOADED, $website])[$website] ?? null;
        } catch (KeyValueStoreException) {
            return null;
        }
    }

    public function invalidate(): void
    {
        if ($this->store === null) {
            return;
        }
        try {
            $this->store->hIncrBy(self::GENERATION_KEY, self::GENERATION, 1);
            $this->store->del(self::KEY);
        } catch (KeyValueStoreException $e) {
            $this->logOnce($e);
        }
    }

    /**
     * @return array<string, string> The block list read from the repository.
     * @throws KeyValueStoreException
     */
    private function rebuild(KeyValueStore $store): array
    {
        $generation = $store->hMGet(self::GENERATION_KEY, [self::GENERATION])[self::GENERATION];
        $hosts      = $this->repo->blockedHosts();

        $temporary = self::KEY . ':rebuild:' . bin2hex(random_bytes(6));
        $store->hMSet($temporary, [self::LOADED => '1'] + $hosts);
        $store->expire($temporary, self::TTL);
        $store->rename($temporary, self::KEY);

        if ($store->hMGet(self::GENERATION_KEY, [self::GENERATION])[self::GENERATION] !== $generation) {
            $store->del(self::KEY);
        }

        return $hosts;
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
