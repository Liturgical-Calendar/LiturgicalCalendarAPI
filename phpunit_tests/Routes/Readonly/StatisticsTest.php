<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Routes\Readonly;

use LiturgicalCalendar\Tests\ApiTestCase;

/**
 * Live HTTP test for GET /statistics.
 */
final class StatisticsTest extends ApiTestCase
{
    public function testStatisticsAnswersTotals(): void
    {
        if (!self::isDatabaseConfigured()) {
            $this->markTestSkipped('Database not configured: usage totals are stored in the database');
        }

        $response = self::$http->get('/statistics', ['http_errors' => false]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('private, max-age=3600', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string) $response->getBody(), true);
        self::assertIsArray($body);
        foreach (['since', 'applications', 'websites', 'requests'] as $key) {
            self::assertArrayHasKey($key, $body);
        }
        self::assertArrayHasKey('monthly', $body['requests']);
    }

    public function testStatisticsRefusesPost(): void
    {
        $response = self::$http->post('/statistics', ['http_errors' => false]);

        self::assertSame(405, $response->getStatusCode());
    }

    public function testAdminStatisticsNeedsSignIn(): void
    {
        $response = self::$http->get('/admin/statistics', ['http_errors' => false]);

        self::assertSame(401, $response->getStatusCode());
    }
}
