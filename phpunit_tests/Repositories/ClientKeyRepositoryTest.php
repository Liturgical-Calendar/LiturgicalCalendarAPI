<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ClientKeyRepository::class)]
final class ClientKeyRepositoryTest extends RepositoryTestCase
{
    private ClientKeyRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = new ClientKeyRepository(self::$pdo);
    }

    public function testGeneratedKeyIsWellFormedAndFound(): void
    {
        $result = $this->repo->generate('liturgy-components-js', '1.2.3', 'live', 'notes', 'cli');

        self::assertTrue(ClientKeyRepository::isWellFormed($result['key']));
        self::assertMatchesRegularExpression('/^litclient_live_[0-9a-f]{64}$/', $result['key']);
        self::assertSame(substr($result['key'], 0, 20), $result['record']['key_prefix']);
        self::assertArrayNotHasKey('key_hash', $result['record']);

        $found = $this->repo->findActive($result['key']);
        self::assertNotNull($found);
        self::assertSame('live', $found['environment']);
        self::assertSame('liturgy-components-js', $found['component']);
        self::assertSame('1.2.3', $found['component_version']);
        self::assertNull($found['registration_cap_per_hour']);
        self::assertSame($result['record']['id'], $found['id']);
    }

    public function testRevokedKeyIsNotFound(): void
    {
        $result = $this->repo->generate('c', '1', 'test', null, 'cli');
        $id     = (string) $result['record']['id'];

        self::assertTrue($this->repo->revoke($id, 'admin', 'leaked'));
        self::assertNull($this->repo->findActive($result['key']));
        self::assertFalse($this->repo->revoke($id, 'admin', 'again'));

        $row = $this->repo->getById($id);
        self::assertNotNull($row);
        self::assertFalse($row['is_active']);
        self::assertSame('leaked', $row['revoked_reason']);
    }

    public function testEnvironmentIsReadFromTheKeysForm(): void
    {
        self::assertSame('live', ClientKeyRepository::environmentOf('litclient_live_' . str_repeat('a', 64)));
        self::assertSame('test', ClientKeyRepository::environmentOf('litclient_test_' . str_repeat('a', 64)));
        self::assertNull(ClientKeyRepository::environmentOf('litclient_prod_' . str_repeat('a', 64)));
        self::assertNull(ClientKeyRepository::environmentOf('litclient_test_abc'));
    }

    public function testMalformedKeyIsNotLookedUp(): void
    {
        self::assertFalse(ClientKeyRepository::isWellFormed('litclient_live_abc'));
        self::assertFalse(ClientKeyRepository::isWellFormed('litcal_live_' . str_repeat('a', 64)));
        self::assertNull($this->repo->findActive('nonsense'));
        self::assertNull($this->repo->findActive('litclient_live_' . str_repeat('a', 64)));
    }

    public function testListHasNoHashesAndCountsWebsites(): void
    {
        $result = $this->repo->generate('c', '1', 'test', null, 'cli');
        $list   = $this->repo->list();

        self::assertCount(1, $list);
        self::assertArrayNotHasKey('key_hash', $list[0]);
        self::assertSame(0, $list[0]['website_count']);
        self::assertSame($result['record']['id'], $list[0]['id']);
    }

    public function testRegisteredKeyIsFoundAndEnvironmentComesFromTheKey(): void
    {
        $key    = 'litclient_test_' . str_repeat('ab', 32);
        $record = $this->repo->register($key, 'liturgy-components-js', '2.0.0', 'second db', 'cli');

        self::assertSame('test', $record['environment']);
        self::assertSame(substr($key, 0, 20), $record['key_prefix']);
        self::assertArrayNotHasKey('key_hash', $record);

        $found = $this->repo->findActive($key);
        self::assertNotNull($found);
        self::assertSame('test', $found['environment']);
        self::assertSame($record['id'], $found['id']);

        $live = 'litclient_live_' . str_repeat('cd', 32);
        self::assertSame('live', $this->repo->register($live, 'c', '1', null, 'cli')['environment']);
    }

    public function testRegisteringAMalformedKeyThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->repo->register('litclient_live_abc', 'c', '1', null, 'cli');
    }

    /**
     * `$` also matches before a final LF; the pattern must not. A key with a trailing newline would otherwise be stored
     * under the hash of the key plus LF, which the key itself never finds.
     */
    public function testAKeyFollowedByANewlineIsMalformedAndNotRegistered(): void
    {
        $key = 'litclient_live_' . str_repeat('ab', 32);
        self::assertTrue(ClientKeyRepository::isWellFormed($key));
        self::assertFalse(ClientKeyRepository::isWellFormed($key . "\n"));
        self::assertNull(ClientKeyRepository::environmentOf($key . "\n"));

        try {
            $this->repo->register($key . "\n", 'c', '1', null, 'cli');
            self::fail('A key followed by a newline must be refused');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, (int) self::$pdo->query('SELECT COUNT(*) FROM client_keys')->fetchColumn());
        }
    }

    public function testRegisteringAnExistingKeyThrowsAndLeavesTheRowAlone(): void
    {
        $key   = 'litclient_live_' . str_repeat('ef', 32);
        $first = $this->repo->register($key, 'original', '1.0.0', 'first', 'cli');

        try {
            $this->repo->register($key, 'other', '9.9.9', 'second', 'someone');
            self::fail('Expected ConflictException');
        } catch (ConflictException $e) {
            self::assertStringNotContainsString($key, $e->getMessage());
        }

        self::assertSame($first, $this->repo->getById((string) $first['id']));
        self::assertCount(1, $this->repo->list());
    }

    public function testRegisteringARevokedKeyThrowsAndKeepsItRevoked(): void
    {
        $key   = 'litclient_live_' . str_repeat('12', 32);
        $first = $this->repo->register($key, 'original', '1.0.0', null, 'cli');
        $id    = (string) $first['id'];
        self::assertTrue($this->repo->revoke($id, 'admin', 'leaked'));
        $before = $this->repo->getById($id);

        $this->expectException(ConflictException::class);
        try {
            $this->repo->register($key, 'other', '2', null, 'cli');
        } finally {
            self::assertSame($before, $this->repo->getById($id));
            self::assertNull($this->repo->findActive($key));
        }
    }

    public function testDuplicateInsertGivesConflictViaOnConflictWithoutAbortingTheTransaction(): void
    {
        $key = 'litclient_test_' . str_repeat('9f', 32);
        $this->repo->register($key, 'c', '1', null, 'cli');

        self::assertTrue(self::$pdo->beginTransaction());
        try {
            $this->repo->register($key, 'c', '1', null, 'cli');
            self::fail('Expected ConflictException');
        } catch (ConflictException) {
            // ON CONFLICT DO NOTHING does not abort the surrounding transaction, so this still works.
            self::assertCount(1, $this->repo->list());
        } finally {
            self::$pdo->rollBack();
        }
    }
}
