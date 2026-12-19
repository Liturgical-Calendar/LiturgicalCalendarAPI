<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanGroupData;
use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swaggest\JsonSchema\Exception as SchemaException;
use Swaggest\JsonSchema\Schema;

#[CoversClass(DiocesanGroupData::class)]
final class DiocesanGroupDataTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        Router::getApiPaths();
    }

    private static function object(string $json): \stdClass
    {
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $data);

        return $data;
    }

    private const LAZIO = '{"id":"it-lazio","nation":"IT","labels":{"it":"Diocesi del Lazio","en":"Dioceses of Lazio"},"dioceses":["romamo_it","socaap_it"]}';

    public function testTheLazioFileLoads(): void
    {
        $file  = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'it-lazio']);
        $group = DiocesanGroupData::fromObject(self::object((string) file_get_contents($file)));

        self::assertSame('it-lazio', $group->id);
        self::assertSame('IT', $group->nation);
        self::assertSame(['it' => 'Diocesi del Lazio', 'en' => 'Dioceses of Lazio'], $group->labels);
        self::assertSame(['romamo_it', 'socaap_it'], $group->dioceses);
    }

    public function testTheLazioFileValidatesAgainstItsSchema(): void
    {
        $file = strtr(JsonData::DIOCESAN_GROUP_FILE->path(), ['{group_id}' => 'it-lazio']);
        Schema::import(LitSchema::DIOCESAN_GROUP->path())->in(self::object((string) file_get_contents($file)));
        $this->addToAssertionCount(1);
    }

    /** @return array<string, array{0: string}> */
    public static function schemaRejections(): array
    {
        return [
            'uppercase id'      => ['{"id":"It-Lazio","nation":"IT","labels":{"en":"L"},"dioceses":["a"]}'],
            'empty dioceses'    => ['{"id":"it-lazio","nation":"IT","labels":{"en":"L"},"dioceses":[]}'],
            'missing en label'  => ['{"id":"it-lazio","nation":"IT","labels":{"it":"L"},"dioceses":["a"]}'],
            'unknown property'  => ['{"id":"it-lazio","nation":"IT","labels":{"en":"L"},"dioceses":["a"],"x":1}'],
            'id without a name' => ['{"id":"it","nation":"IT","labels":{"en":"L"},"dioceses":["a"]}'],
        ];
    }

    #[DataProvider('schemaRejections')]
    public function testTheSchemaRejects(string $json): void
    {
        $this->expectException(SchemaException::class);
        Schema::import(LitSchema::DIOCESAN_GROUP->path())->in(self::object($json));
    }

    /** @return array<string, array{0: string}> */
    public static function modelRejections(): array
    {
        return [
            'uppercase id'            => ['{"id":"It-Lazio","nation":"IT","labels":{"en":"L"},"dioceses":["a"]}'],
            'id of another nation'    => ['{"id":"fr-lazio","nation":"IT","labels":{"en":"L"},"dioceses":["a"]}'],
            'empty dioceses'          => ['{"id":"it-lazio","nation":"IT","labels":{"en":"L"},"dioceses":[]}'],
            'repeated diocese'        => ['{"id":"it-lazio","nation":"IT","labels":{"en":"L"},"dioceses":["a","a"]}'],
            'missing en label'        => ['{"id":"it-lazio","nation":"IT","labels":{"it":"L"},"dioceses":["a"]}'],
            'label key a full locale' => ['{"id":"it-lazio","nation":"IT","labels":{"en":"L","it_IT":"L"},"dioceses":["a"]}'],
            'empty label'             => ['{"id":"it-lazio","nation":"IT","labels":{"en":" "},"dioceses":["a"]}'],
        ];
    }

    #[DataProvider('modelRejections')]
    public function testFromObjectRejects(string $json): void
    {
        $this->expectException(\ValueError::class);
        DiocesanGroupData::fromObject(self::object($json));
    }

    public function testLabelsAreTrimmed(): void
    {
        $group = DiocesanGroupData::fromObject(self::object(str_replace('"Dioceses of Lazio"', '"  Dioceses of Lazio "', self::LAZIO)));
        self::assertSame('Dioceses of Lazio', $group->labels['en']);
    }
}
