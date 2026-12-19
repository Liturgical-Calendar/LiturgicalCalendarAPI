<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanGroupData;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\CalendarMetadataProvider;
use LiturgicalCalendar\Api\Services\DiocesanGroupRepository;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Schema;

#[CoversClass(DiocesanGroupRepository::class)]
final class DiocesanGroupRepositoryTest extends TestCase
{
    use ShadowProjectRootTrait;

    private static string $root      = '';
    private static string $savedPath = '';

    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
        self::$savedPath     = Router::$apiFilePath;
        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-diocesan-groups');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiFilePath = self::$savedPath;
        self::removeTree(self::$root);
    }

    /**
     * @param array<string, string> $labels
     * @param list<string> $dioceses
     */
    private static function group(string $id = 'it-test', string $nation = 'IT', array $labels = ['en' => 'Test'], array $dioceses = ['romamo_it', 'socaap_it']): DiocesanGroupData
    {
        return new DiocesanGroupData($id, $nation, $labels, $dioceses);
    }

    public function testFindLoadsTheLazioGroup(): void
    {
        $group = ( new DiocesanGroupRepository() )->find('it-lazio');

        self::assertNotNull($group);
        self::assertSame(['romamo_it', 'socaap_it'], $group->dioceses);
        self::assertNull(( new DiocesanGroupRepository() )->find('it-nowhere'));
        self::assertNull(( new DiocesanGroupRepository() )->find('../etc'));
    }

    public function testAllIsKeyedById(): void
    {
        $all = ( new DiocesanGroupRepository() )->all();

        self::assertArrayHasKey('it-lazio', $all);
        self::assertSame('it-lazio', $all['it-lazio']->id);
    }

    public function testLazioIsConsistent(): void
    {
        $repo  = new DiocesanGroupRepository();
        $group = $repo->find('it-lazio');
        self::assertNotNull($group);

        self::assertSame([], $repo->consistencyErrors($group));
        self::assertSame(['it_IT'], $repo->sharedLocales($group));
    }

    public function testAMemberWithNoCalendarIsReported(): void
    {
        $errors = ( new DiocesanGroupRepository() )->consistencyErrors(self::group(dioceses: ['romamo_it', 'nowhere_it']));

        self::assertCount(1, array_filter($errors, static fn (string $e): bool => str_contains($e, '`nowhere_it`') && str_contains($e, 'no diocesan calendar')));
    }

    public function testAMemberNamingAnotherGroupIsReported(): void
    {
        // romamo_it names it-lazio, not it-test.
        $errors = ( new DiocesanGroupRepository() )->consistencyErrors(self::group(dioceses: ['romamo_it']));

        self::assertCount(1, array_filter($errors, static fn (string $e): bool => str_contains($e, 'names group `it-lazio`')));
    }

    public function testADioceseNamingAGroupThatDoesNotListItIsReported(): void
    {
        // Both Lazio dioceses name it-lazio; this one lists only Sora.
        $errors = ( new DiocesanGroupRepository() )->consistencyErrors(self::group(id: 'it-lazio', dioceses: ['socaap_it']));

        self::assertContains('Diocese `romamo_it` names group `it-lazio` in `metadata.group`, but the group does not list it', $errors);
        self::assertCount(0, array_filter($errors, static fn (string $e): bool => str_contains($e, '`socaap_it`')));
    }

    /**
     * A diocese is announced as a member of the group whose file lists it, as the group calendar serves it, whatever its
     * own `metadata.group` says.
     */
    public function testADioceseIsAnnouncedInTheGroupThatListsIt(): void
    {
        $groupFile     = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'it-lazio']);
        $originalGroup = (string) file_get_contents($groupFile);
        $soraFile      = $this->memberFile('socaap_it');
        $originalSora  = (string) file_get_contents($soraFile);
        file_put_contents($groupFile, json_encode(
            ['id' => 'it-lazio', 'nation' => 'IT', 'labels' => ['en' => 'Dioceses of Lazio'], 'dioceses' => ['socaap_it']],
            JSON_THROW_ON_ERROR
        ));
        $sora = json_decode($originalSora, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($sora);
        self::assertIsArray($sora['metadata']);
        $sora['metadata']['group'] = 'it-other';
        file_put_contents($soraFile, json_encode($sora, JSON_THROW_ON_ERROR));

        try {
            $metadata = CalendarMetadataProvider::create('en_us');
            $byId     = [];
            foreach ($metadata->diocesan_calendars as $diocese) {
                $byId[$diocese->calendar_id] = $diocese;
            }
            self::assertNull($byId['romamo_it']->group_id, 'Rome names it-lazio, which no longer lists it');
            self::assertNull($byId['romamo_it']->group);
            self::assertSame('it-lazio', $byId['socaap_it']->group_id, 'Sora names it-other, but it-lazio lists it');
            self::assertSame('Dioceses of Lazio', $byId['socaap_it']->group);
            self::assertSame(['socaap_it'], $metadata->diocesan_groups[0]->dioceses);
        } finally {
            file_put_contents($groupFile, $originalGroup);
            file_put_contents($soraFile, $originalSora);
        }
    }

    public function testAMemberOfAnotherNationIsReported(): void
    {
        $errors = ( new DiocesanGroupRepository() )->consistencyErrors(self::group(id: 'us-test', nation: 'US', dioceses: ['romamo_it']));

        self::assertCount(1, array_filter($errors, static fn (string $e): bool => str_contains($e, 'nation `IT`, not `US`')));
    }

    public function testNoSharedLocaleIsReported(): void
    {
        $file     = $this->memberFile('socaap_it');
        $original = (string) file_get_contents($file);
        $data     = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $data['metadata']['locales'] = ['en_US'];
        file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        try {
            $repo  = new DiocesanGroupRepository();
            $group = $repo->find('it-lazio');
            self::assertNotNull($group);

            self::assertSame([], $repo->sharedLocales($group));
            self::assertContains('The members of group `it-lazio` share no locale', $repo->consistencyErrors($group));
        } finally {
            file_put_contents($file, $original);
        }
    }

    public function testALabelOutsideTheSharedLanguagesIsReported(): void
    {
        $repo   = new DiocesanGroupRepository();
        $errors = $repo->consistencyErrors(self::group(id: 'it-lazio', labels: ['en' => 'L', 'fr' => 'L'], dioceses: ['romamo_it', 'socaap_it']));

        self::assertCount(1, array_filter($errors, static fn (string $e): bool => str_contains($e, 'label for `fr`')));
    }

    public function testADioceseInTwoGroupsIsReported(): void
    {
        $dir = dirname(strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'x']));
        file_put_contents(
            $dir . '/it-second.json',
            '{"id":"it-second","nation":"IT","labels":{"en":"Second"},"dioceses":["romamo_it"]}'
        );

        try {
            $repo  = new DiocesanGroupRepository();
            $group = $repo->find('it-lazio');
            self::assertNotNull($group);

            self::assertContains(
                'Diocese `romamo_it` is a member of both group `it-lazio` and group `it-second`',
                $repo->consistencyErrors($group)
            );
        } finally {
            unlink($dir . '/it-second.json');
        }
    }

    public function testSharedLocalesFollowTheFirstMembersOrder(): void
    {
        $repo = new DiocesanGroupRepository();

        self::assertSame(['it_IT'], $repo->sharedLocales(self::group(dioceses: ['socaap_it', 'romamo_it'])));
        self::assertSame([], $repo->sharedLocales(self::group(dioceses: ['nowhere_it'])));
    }

    public function testAMissingMemberDoesNotEmptyTheSharedLocales(): void
    {
        $repo  = new DiocesanGroupRepository();
        $group = self::group(dioceses: ['romamo_it', 'nowhere_it', 'socaap_it']);

        self::assertSame(['it_IT'], $repo->sharedLocales($group));
        self::assertSame(['nowhere_it'], $repo->missingMembers($group));
        self::assertSame([], $repo->missingMembers(self::group(dioceses: ['romamo_it', 'socaap_it'])));
    }

    public function testAnotherMalformedGroupFileDoesNotThrow(): void
    {
        $dir = dirname(strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'x']));
        file_put_contents($dir . '/it-broken.json', '{"id":"it-broken"');

        try {
            $repo  = new DiocesanGroupRepository();
            $group = $repo->find('it-lazio');
            self::assertNotNull($group);

            $errors = $repo->consistencyErrors($group);
            self::assertCount(1, $errors);
            self::assertStringContainsString('`it-broken.json` could not be read', $errors[0]);
        } finally {
            unlink($dir . '/it-broken.json');
        }
    }

    public function testSharedLocalesKeepTheFirstMembersOrder(): void
    {
        $paths    = [];
        $original = [];
        foreach (['romamo_it' => ['la_VA', 'it_IT'], 'socaap_it' => ['it_IT', 'la_VA']] as $id => $locales) {
            $file          = $this->memberFile($id);
            $paths[$id]    = $file;
            $original[$id] = (string) file_get_contents($file);
            $data          = json_decode($original[$id], true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            $data['metadata']['locales'] = $locales;
            file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        try {
            $repo = new DiocesanGroupRepository();
            self::assertSame(['la_VA', 'it_IT'], $repo->sharedLocales(self::group(dioceses: ['romamo_it', 'socaap_it'])));
            self::assertSame(['it_IT', 'la_VA'], $repo->sharedLocales(self::group(dioceses: ['socaap_it', 'romamo_it'])));
        } finally {
            foreach ($paths as $id => $file) {
                file_put_contents($file, $original[$id]);
            }
        }
    }

    public function testAMalformedGroupFileDoesNotTakeTheIndexDown(): void
    {
        $file     = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'it-lazio']);
        $original = (string) file_get_contents($file);
        file_put_contents($file, '{"id":"it-lazio","nation":"IT","labels":{},"dioceses":[]}');

        try {
            $metadata = CalendarMetadataProvider::create();
            self::assertSame([], $metadata->diocesan_groups, 'a group whose file does not load is not announced');
            $roma = array_find($metadata->diocesan_calendars, static fn ($d): bool => $d->calendar_id === 'romamo_it');
            self::assertNotNull($roma);
            self::assertNull($roma->group_id, 'a group that is neither announced nor served is not named by its members');
        } finally {
            file_put_contents($file, $original);
        }
    }

    public function testAGroupIsAnnouncedWithOnlyTheMembersThatHaveACalendar(): void
    {
        $file     = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'it-lazio']);
        $original = (string) file_get_contents($file);
        file_put_contents($file, json_encode(
            ['id' => 'it-lazio', 'nation' => 'IT', 'labels' => ['en' => 'Dioceses of Lazio'], 'dioceses' => ['nonexi_it', 'romamo_it']],
            JSON_THROW_ON_ERROR
        ));
        $savedApiPath    = Router::$apiPath;
        Router::$apiPath = 'http://localhost:8000';

        try {
            $metadata = CalendarMetadataProvider::create('en_us');
            self::assertCount(1, $metadata->diocesan_groups);
            self::assertSame(['romamo_it'], $metadata->diocesan_groups[0]->dioceses);

            $body = json_decode(json_encode(['litcal_metadata' => $metadata], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
            Schema::import(LitSchema::METADATA->path())->in($body);

            // A group left with no member is not announced.
            file_put_contents($file, json_encode(
                ['id' => 'it-lazio', 'nation' => 'IT', 'labels' => ['en' => 'Dioceses of Lazio'], 'dioceses' => ['nonexi_it']],
                JSON_THROW_ON_ERROR
            ));
            self::assertSame([], CalendarMetadataProvider::create('en_us')->diocesan_groups);
        } finally {
            Router::$apiPath = $savedApiPath;
            file_put_contents($file, $original);
        }
    }

    private function memberFile(string $dioceseId): string
    {
        $files = glob(JsonData::DIOCESAN_CALENDARS_FOLDER->path() . "/*/{$dioceseId}/*.json");
        self::assertIsArray($files);
        self::assertCount(1, $files);

        return $files[0];
    }
}
