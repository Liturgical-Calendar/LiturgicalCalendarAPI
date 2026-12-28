<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\MissalsPath;

use LiturgicalCalendar\Api\ApcuCache;
use LiturgicalCalendar\Api\ApcuShimStore;
use LiturgicalCalendar\Api\Enum\RomanMissal;
use LiturgicalCalendar\Api\Enum\Rite;
use LiturgicalCalendar\Api\Models\MissalsPath\MissalMetadata;
use LiturgicalCalendar\Api\Models\MissalsPath\MissalMetadataMap;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An index cached by a revision before #1325 holds MissalMetadata objects whose `in_force_from` and `in_force_until`
 * were never initialized: unserialized, they must not be served (reading them throws), but rebuilt.
 *
 * Drives `phpunit_tests/Support/ApcuShim.php`, as `MissalMetadataMapOrderTest::testACacheHitIsSortedRatherThanTrusted()`
 * does, and skips when ApcuCache is bound to a real ext-apcu in this process.
 */
#[CoversClass(MissalMetadataMap::class)]
final class MissalMetadataMapStaleCacheTest extends TestCase
{
    public function testAnEntryFromBeforeTheInForceDaysIsRebuilt(): void
    {
        Router::getApiPaths();
        require_once dirname(__DIR__, 2) . '/Support/ApcuShim.php';

        $usableProperty = new \ReflectionProperty(ApcuCache::class, 'usable');
        $usableBefore   = $usableProperty->getValue();
        $key            = 'litcal_missals_index_' . Rite::ROMAN->value;
        $probeKey       = $key . '_binding_probe';
        $usableProperty->setValue(null, true);

        try {
            ApcuShimStore::store($probeKey, 'bound', 10);
            $probe = ApcuCache::fetch($probeKey, $found);
            ApcuShimStore::delete($probeKey);
            if (true !== $found || 'bound' !== $probe) {
                self::markTestSkipped('ApcuCache is not bound to phpunit_tests/Support/ApcuShim.php in this process');
            }

            ApcuShimStore::delete($key);
            $fresh = new MissalMetadataMap(Rite::ROMAN);
            $fresh->buildIndex();
            $missalsProperty = new \ReflectionProperty(MissalMetadataMap::class, 'missals');
            $allProperty     = new \ReflectionProperty(MissalMetadataMap::class, 'allMissals');
            /** @var array<string,MissalMetadata> $built */
            $built = $missalsProperty->getValue($fresh);
            /** @var array<string,MissalMetadata> $catalogue */
            $catalogue = $allProperty->getValue($fresh);

            ApcuShimStore::store($key, ['missals' => array_map(self::stale(...), $built), 'allMissals' => array_map(self::stale(...), $catalogue)], 600);

            $fromCache = new MissalMetadataMap(Rite::ROMAN);
            $fromCache->buildIndex();
            $json = json_decode((string) json_encode($fromCache), true);
            self::assertIsArray($json);
            self::assertIsArray($json['litcal_missals']);
            $byId = array_column($json['litcal_missals'], null, 'missal_id');
            self::assertIsArray($byId[RomanMissal::EDITIO_TYPICA_TERTIA_2002]);
            self::assertSame('2000-06-22', $byId[RomanMissal::EDITIO_TYPICA_TERTIA_2002]['in_force_from']);
        } finally {
            ApcuShimStore::delete($key);
            ApcuShimStore::delete($probeKey);
            $usableProperty->setValue(null, $usableBefore);
        }
    }

    /**
     * A copy of the entry as the previous revision would have unserialized it: every property but the in-force days.
     */
    private static function stale(MissalMetadata $current): MissalMetadata
    {
        $class = new \ReflectionClass(MissalMetadata::class);
        $old   = $class->newInstanceWithoutConstructor();
        foreach (['missal_id', 'name', 'region', 'locales', 'api_path', 'year_published', 'year_limits'] as $name) {
            $class->getProperty($name)->setValue($old, $class->getProperty($name)->getValue($current));
        }
        return $old;
    }
}
