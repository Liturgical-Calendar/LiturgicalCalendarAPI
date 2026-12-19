<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Health;
use LiturgicalCalendar\Api\Models\ValidationsPath\CheckableInventory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\AuthorizedHealthTrait;
use LiturgicalCalendar\Tests\Support\HealthQueueIsolationTrait;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Ratchet\ConnectionInterface;

/**
 * A diocesan group file can be well formed and still disagree with the files of its members: `validateSource` on a
 * `diocesangroup:` item fails its `validates` step when a member names another group in `metadata.group`, and names
 * the member. The check runs on a shadow copy of the project root, whose Sora names another group.
 */
#[CoversClass(Health::class)]
final class HealthDiocesanGroupValidationTest extends TestCase
{
    use AuthorizedHealthTrait;
    use HealthQueueIsolationTrait;
    use ShadowProjectRootTrait;

    private const SORA = 'Diocesi di Sora - Cassino - Aquino - Pontecorvo';

    private static string $root = '';

    private static string $savedRoot = '';

    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
        self::$savedRoot     = Router::$apiFilePath;
        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-group-validation');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;
        CheckableInventory::reset();
    }

    public static function tearDownAfterClass(): void
    {
        Router::$apiFilePath = self::$savedRoot;
        if (self::$root !== '') {
            self::removeTree(self::$root);
            self::$root = '';
        }
        CheckableInventory::reset();
    }

    /**
     * @return list<\stdClass>
     */
    private function framesFor(string $id): array
    {
        return $this->framesOf(['action' => 'validateSource', 'target' => ['id' => $id]]);
    }

    /**
     * @param array<string, mixed> $message
     * @return list<\stdClass>
     */
    private function framesOf(array $message): array
    {
        $conn = new class (1) implements ConnectionInterface {
            /** @var list<string> */
            public array $sent = [];

            public function __construct(public int $resourceId)
            {
            }

            public function send($data)
            {
                $this->sent[] = (string) $data;

                return $this;
            }

            public function close()
            {
            }
        };

        ob_start();
        $this->newHealth()->onMessage($conn, (string) json_encode($message));
        ob_end_clean();

        return array_map(static fn (string $raw): \stdClass => (object) json_decode($raw), $conn->sent);
    }

    public function testAGroupWhoseMembersAgreeValidates(): void
    {
        $frames = $this->framesFor('diocesangroup:roman:it-lazio');

        self::assertCount(3, $frames);
        foreach ($frames as $frame) {
            self::assertSame('success', $frame->type, (string) $frame->text);
        }
    }

    public function testAMemberNamingAnotherGroupFailsTheValidatesStep(): void
    {
        $file     = strtr(JsonData::DIOCESAN_CALENDAR_FILE->path(), ['{nation}' => 'IT', '{diocese}' => 'socaap_it', '{diocese_name}' => self::SORA]);
        $original = (string) file_get_contents($file);
        $data     = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['metadata']);
        $data['metadata']['group'] = 'it-other';
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        try {
            $frames = $this->framesFor('diocesangroup:roman:it-lazio');
        } finally {
            file_put_contents($file, $original);
        }

        self::assertCount(3, $frames, 'one frame per published step');
        self::assertSame('success', $frames[0]->type);
        self::assertSame('success', $frames[1]->type);
        self::assertNotSame('success', $frames[2]->type);
        self::assertStringContainsString('`socaap_it`', (string) $frames[2]->text);
        self::assertStringContainsString('group `it-other`', (string) $frames[2]->text);
    }

    public function testADioceseNamingTheGroupUnlistedFailsTheValidatesStep(): void
    {
        $file     = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'it-lazio']);
        $original = (string) file_get_contents($file);
        $data     = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $data['dioceses'] = ['socaap_it'];
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        try {
            $frames = $this->framesFor('diocesangroup:roman:it-lazio');
        } finally {
            file_put_contents($file, $original);
        }

        self::assertCount(3, $frames, 'one frame per published step');
        self::assertNotSame('success', $frames[2]->type);
        self::assertStringContainsString('Diocese `romamo_it` names group `it-lazio`', (string) $frames[2]->text);
    }

    /**
     * The schema refuses makePatron only where `metadata.rite` says `ambrosian`, so a file in the Ambrosian folder must
     * say so: a missing or different rite fails the validates step, whatever the schema allows.
     *
     * @return array<string, array{0:?string, 1:string}>
     */
    public static function ambrosianRites(): array
    {
        return [
            'missing' => [null, 'is missing'],
            'roman'   => ['roman', 'is `roman`'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('ambrosianRites')]
    public function testAnAmbrosianCalendarMustDeclareItsRite(?string $rite, string $expected): void
    {
        $files = glob(JsonData::AMBROSIAN_DIOCESAN_CALENDARS_FOLDER->path() . '/IT/milano_it/*.json');
        self::assertIsArray($files);
        self::assertCount(1, $files);
        $file = $files[0];

        $frames = $this->framesFor('diocese:ambrosian:milano_it');
        self::assertSame('success', $frames[2]->type, 'Milan as it is validates');

        $original = (string) file_get_contents($file);
        $data     = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['metadata']);
        if (null === $rite) {
            unset($data['metadata']['rite']);
        } else {
            $data['metadata']['rite'] = $rite;
        }
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        try {
            $frames = $this->framesFor('diocese:ambrosian:milano_it');
        } finally {
            file_put_contents($file, $original);
        }

        self::assertCount(3, $frames, 'one frame per published step');
        self::assertNotSame('success', $frames[2]->type);
        self::assertStringContainsString('Ambrosian diocesan calendar whose `metadata.rite` ' . $expected, (string) $frames[2]->text);
    }

    /**
     * A source file named relative to the project root is judged by where it is, as one named by its absolute path.
     */
    public function testAnAmbrosianCalendarNamedByARelativePathMustDeclareItsRite(): void
    {
        $files = glob(JsonData::AMBROSIAN_DIOCESAN_CALENDARS_FOLDER->path() . '/IT/milano_it/*.json');
        self::assertIsArray($files);
        self::assertCount(1, $files);
        $file     = $files[0];
        $relative = substr($file, strlen(Router::$apiFilePath));
        self::assertStringStartsWith('jsondata/', $relative);

        $original = (string) file_get_contents($file);
        $data     = json_decode($original, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['metadata']);
        unset($data['metadata']['rite']);
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        try {
            $frames = $this->framesOf(['action' => 'executeValidation', 'category' => 'universalcalendar', 'validate' => 'milano', 'sourceFile' => $relative]);
        } finally {
            file_put_contents($file, $original);
        }

        $texts = implode("\n", array_map(static fn (\stdClass $f): string => (string) ( $f->text ?? '' ), $frames));
        self::assertStringContainsString('Ambrosian diocesan calendar whose `metadata.rite` is missing', $texts);
    }
}
