<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Routes\Readonly;

use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisKeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use LiturgicalCalendar\Tests\ApiTestCase;

/**
 * Live HTTP integration test for public client keys in the request pipeline.
 */
final class ClientKeyTest extends ApiTestCase
{
    /** @var list<string> ids of client keys created by a test */
    private array $keyIds = [];

    /** @var list<string> hosts of installations created by a test */
    private array $hosts = [];

    protected function tearDown(): void
    {
        if (self::isDatabaseConfigured() && ( $this->hosts !== [] || $this->keyIds !== [] )) {
            $db = \LiturgicalCalendar\Api\Database\Connection::getInstance();
            foreach ($this->hosts as $host) {
                $db->prepare('DELETE FROM installations WHERE host = ?')->execute([$host]);
            }
            foreach ($this->keyIds as $id) {
                $db->prepare('DELETE FROM installations WHERE first_client_key_id = ? OR last_client_key_id = ?')->execute([$id, $id]);
                $db->prepare('DELETE FROM client_keys WHERE id = ?')->execute([$id]);
            }
            // A blocked host deleted above must not stay in the server's Redis copy of the block list.
            $this->invalidateBlockedHosts(new InstallationRepository($db));
        }
        $this->keyIds = [];
        $this->hosts  = [];
        parent::tearDown();
    }

    /**
     * Invalidate the block list through the same Redis the API server uses. Without ext-redis or a configured Redis
     * the store is null, and then the server has no Redis copy either.
     */
    private function invalidateBlockedHosts(InstallationRepository $repo): void
    {
        new BlockedHostCache($repo, RedisKeyValueStore::fromEnv())->invalidate();
    }

    /**
     * @return array{key: string, id: string}
     */
    private function mintKey(): array
    {
        if (!self::isDatabaseConfigured()) {
            $this->markTestSkipped('Database not configured — client keys are stored in the database');
        }
        $result         = new ClientKeyRepository()->generate('route-test', '1.0.0', 'test', null, 'phpunit');
        $id             = $result['record']['id'];
        $this->keyIds[] = is_string($id) ? $id : '';

        return ['key' => $result['key'], 'id' => (string) $id];
    }

    public function testCalendarWithClientKeyMatchesWithout(): void
    {
        $minted = $this->mintKey();

        $without       = self::$http->get('/calendar/roman/2026', []);
        $with          = self::$http->get('/calendar/roman/2026', [
            'query'   => ['client_key' => $minted['key']],
            'headers' => ['Origin' => 'https://client-key-route-test.example.com'],
        ]);
        $this->hosts[] = 'client-key-route-test.example.com';

        self::assertSame(200, $without->getStatusCode());
        self::assertSame(200, $with->getStatusCode());
        // metadata carries a timestamp and the request headers, so compare the calendar itself.
        $bodyWithout = json_decode((string) $without->getBody(), true);
        $bodyWith    = json_decode((string) $with->getBody(), true);
        self::assertIsArray($bodyWithout);
        self::assertIsArray($bodyWith);
        self::assertSame($bodyWithout['litcal'], $bodyWith['litcal']);
    }

    public function testRateLimitHeadersAreExposed(): void
    {
        $response = self::$http->get('/calendar/roman/2026', []);

        self::assertSame(200, $response->getStatusCode());
        $exposed = strtolower($response->getHeaderLine('Access-Control-Expose-Headers'));
        foreach (['x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset'] as $name) {
            self::assertStringContainsString($name, $exposed);
        }
    }

    public function testBlockedWebsite403CarriesCorsHeaders(): void
    {
        $minted = $this->mintKey();
        $host   = 'blocked-route-test.example.com';
        $origin = 'https://' . $host;

        $siteOrigin = SiteOrigin::fromHeader($origin);
        self::assertNotNull($siteOrigin);
        $repo = new InstallationRepository();
        $inst = $repo->findOrRegister($siteOrigin, $minted['id'], 1000);
        self::assertNotNull($inst);
        $this->hosts[] = $host;
        $repo->block($inst['id'], 'phpunit', 'abuse-for-route-test');
        // The live server caches the block list in Redis when it has one: drop that copy so the block is seen.
        $this->invalidateBlockedHosts($repo);

        $response = self::$http->get('/calendar/roman/2026', [
            'headers'     => ['Origin' => $origin],
            'http_errors' => false,
        ]);

        self::assertSame(403, $response->getStatusCode());
        // Whether the origin is listed (reflected, with credentials) or not (public read route: '*'), a page can read it.
        self::assertNotSame('', $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertContains($response->getHeaderLine('Access-Control-Allow-Origin'), [$origin, '*']);
        $body = json_decode((string) $response->getBody(), true);
        self::assertIsArray($body);
        self::assertStringContainsString('abuse-for-route-test', (string) json_encode($body));
    }
}
