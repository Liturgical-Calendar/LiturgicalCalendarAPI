<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Handlers\EasterHandler;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(EasterHandler::class)]
final class EasterHandlerTest extends AbstractHandlerTestCase
{
    /** The handler's cache folder, without its trailing slash. */
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheDir = rtrim(EasterHandler::cacheDir(), '/');

        // testAnUnwritableCacheDoesNotCostTheClientItsResponse simulates an unwritable cache by
        // putting a regular FILE where this directory belongs, and removes it in a `finally`. A run
        // that never reaches that `finally` — a fatal, an OOM kill, a `timeout`, a Ctrl-C — leaves
        // the file behind, and from then on the handler silently cannot cache anything until
        // somebody notices and deletes it by hand. Nothing tracked is at risk (`engineCache/**` is
        // gitignored), so the fix is to make the next run self-healing rather than to fence the
        // write off (#945).
        if (is_file($this->cacheDir)) {
            unlink($this->cacheDir);
        }

        // Each test starts from a cold cache — the handler's ETag and 304
        // branches only run on cache misses.
        if (is_dir($this->cacheDir)) {
            foreach ((array) glob($this->cacheDir . '/*') as $file) {
                if (is_string($file) && is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * A cache that cannot be written costs the client a cache entry, not its answer.
     *
     * This handler is the only one of its family that caches serialised output to disk, and it used
     * to `throw new ServiceUnavailableException('Failed to write cache file')` when the write failed
     * — so on a read-only rootfs (a hardened deployment, or the API's own docker image) `/easter`
     * alone answered **500**, and only for a representation with no pre-warmed file beside it. The
     * shipped image carries `en.json` and `la.json`, which is exactly why JSON looked healthy while
     * `Accept: application/yaml` did not: the first YAML request tried to create `la.yml` and died
     * with "Failed to open stream: Read-only file system".
     *
     * The unwritable directory is simulated by putting a *file* where the cache directory belongs,
     * which makes both `mkdir()` and `file_put_contents()` fail without needing root or a real
     * read-only mount, and without depending on the test runner's uid.
     */
    public function testAnUnwritableCacheDoesNotCostTheClientItsResponse(): void
    {
        $cacheDir = $this->cacheDir;
        if (is_dir($cacheDir)) {
            foreach ((array) glob($cacheDir . '/*') as $file) {
                if (is_string($file) && is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($cacheDir);
        }
        // A regular file where the directory should be: mkdir() fails, and so does every write into it.
        if (!is_dir(dirname($cacheDir))) {
            mkdir(dirname($cacheDir), 0777, true);
        }
        file_put_contents($cacheDir, 'not a directory');

        try {
            $response = @( new EasterHandler() )->handle(
                $this->requestFor('GET', '/easter', ['Accept-Language' => 'la'])
            );

            self::assertSame(200, $response->getStatusCode(), 'an unwritable cache must not become a 5xx');
            $body = $this->decodeJsonBody($response);
            self::assertArrayHasKey('litcal_easter', $body);
            self::assertNotEmpty($body['litcal_easter'], 'the response must be fully computed, not truncated');
            self::assertNotEmpty($response->getHeaderLine('ETag'), 'the ETag is computed from the body, not from the cache');
        } finally {
            if (is_file($cacheDir)) {
                unlink($cacheDir);
            }
        }
    }

    public function testOptionsPreflightSucceeds(): void
    {
        $response = ( new EasterHandler() )->handle(
            $this->requestFor('OPTIONS', '/easter', [
                'Origin'                        => 'https://app.example.test',
                'Access-Control-Request-Method' => 'GET',
            ])
        );

        self::assertSame(204, $response->getStatusCode());
    }

    public function testGetReturnsEasterDatesAndEtag(): void
    {
        // Latin path: avoids the IntlDateFormatter setup; uses LatinUtils.
        // Locale via Accept-Language so EasterParams picks it up.
        $response = ( new EasterHandler() )->handle(
            $this->requestFor('GET', '/easter', ['Accept-Language' => 'la'])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertNotEmpty($response->getHeaderLine('ETag'));
        $body = $this->decodeJsonBody($response);
        self::assertArrayHasKey('litcal_easter', $body);
        self::assertNotEmpty($body['litcal_easter']);
        // 1583..9999 inclusive — exactly 8417 entries.
        self::assertCount(8417, $body['litcal_easter']);
        self::assertArrayHasKey('lastCoincidence', $body);
        self::assertArrayHasKey('lastCoincidenceString', $body);

        // Sanity-check one well-known date: Easter 2025 (Gregorian) is Apr 20.
        $entry2025 = $body['litcal_easter'][2025 - 1583];
        self::assertSame(
            ( new \DateTime('2025-04-20') )->format('U'),
            (string) $entry2025['gregorianEaster']
        );
    }

    /**
     * `/easter` caches inside the calendar engine cache's versioned directory, so a change to the
     * code that computes the dates, which that digest covers, starts a fresh cache.
     */
    public function testCachesInsideTheVersionedEngineCacheDirectory(): void
    {
        self::assertSame(
            'engineCache/' . CalendarHandler::engineCacheVersionDirectory() . '/easter/',
            EasterHandler::cacheDir()
        );
        ( new EasterHandler() )->handle($this->requestFor('GET', '/easter', ['Accept-Language' => 'la']));
        self::assertFileExists(EasterHandler::cacheDir() . 'la.json');
    }

    /**
     * When `/easter` is the first request after the digest changes, it creates the new version
     * directory, and must sweep the stale versions as a calendar request would: a later calendar
     * request finds the directory there and does not sweep.
     */
    public function testCreatingTheVersionDirectorySweepsStaleVersions(): void
    {
        $versionDir = dirname($this->cacheDir);
        $stale      = dirname($versionDir) . '/v0_0-stale';
        $this->removeTree($versionDir);
        if (!is_dir($stale)) {
            mkdir($stale, 0777, true);
        }
        file_put_contents($stale . '/a.json', 'x');

        ( new EasterHandler() )->handle($this->requestFor('GET', '/easter', ['Accept-Language' => 'la']));

        self::assertDirectoryDoesNotExist($stale);
        self::assertFileExists($this->cacheDir . '/la.json');
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item instanceof \SplFileInfo) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
        }
        rmdir($dir);
    }

    public function testConditionalGetWithMatchingEtagReturns304(): void
    {
        // First (cold) call to learn the ETag. Important: the handler only
        // checks If-None-Match on the cache-miss path, so we must clear the
        // cache between the two calls to keep both runs cold.
        $first = ( new EasterHandler() )->handle(
            $this->requestFor('GET', '/easter', ['Accept-Language' => 'la'])
        );
        $etag  = trim($first->getHeaderLine('ETag'), ' "');
        self::assertNotEmpty($etag);

        unlink($this->cacheDir . '/la.json');

        $second = ( new EasterHandler() )->handle(
            $this->requestFor('GET', '/easter', [
                'Accept-Language' => 'la',
                'If-None-Match'   => '"' . $etag . '"',
            ])
        );

        self::assertSame(304, $second->getStatusCode());
        self::assertSame('0', $second->getHeaderLine('Content-Length'));
    }
}
