<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Schemas;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Swaggest\JsonSchema\Schema;
use Swaggest\JsonSchema\InvalidValue;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Router;

/**
 * Every row of a source calendar may cite the decree it rests on, and say why (#1256).
 *
 * Each case starts from a minimal valid calendar, adds one row of the action under test, and validates the whole
 * calendar against the real schema (Swaggest resolves the relative `./CommonDef.json` references).
 */
#[Group('Schemas')]
class RowDecreeSchemaTest extends TestCase
{
    private const FIXTURES_PATH = __DIR__ . '/../fixtures/payloads';

    private const DECREE = [
        'authority'   => 'dicastery',
        'protocol'    => '291/15',
        'date'        => '2015-06',
        'register_id' => 'N2015-291-15',
    ];

    protected function setUp(): void
    {
        Router::getApiPaths();
    }

    /** @return \stdClass */
    private static function fixture(string $file): \stdClass
    {
        $json = file_get_contents(self::FIXTURES_PATH . '/' . $file);
        if ($json === false) {
            throw new \RuntimeException("Cannot read fixture $file");
        }
        $data = json_decode($json);
        if (!$data instanceof \stdClass) {
            throw new \RuntimeException("Fixture $file is not an object");
        }
        return $data;
    }

    /**
     * @param array<string,mixed> $liturgicalEvent
     * @param array<string,mixed> $metadata
     */
    private static function row(array $liturgicalEvent, array $metadata): \stdClass
    {
        $row = json_decode(json_encode(['liturgical_event' => $liturgicalEvent, 'metadata' => $metadata], JSON_THROW_ON_ERROR));
        if (!$row instanceof \stdClass) {
            throw new \RuntimeException('Cannot build a row');
        }
        return $row;
    }

    /**
     * One row per (schema, action) pair, with the metadata that action needs.
     *
     * @return array<string,array{0:LitSchema,1:string,2:array<string,mixed>,3:array<string,mixed>}>
     */
    public static function rowProvider(): array
    {
        $fixed  = ['event_key' => 'TestEvent', 'day' => 5, 'month' => 5, 'color' => ['white'], 'grade' => 3, 'common' => []];
        $mobile = ['event_key' => 'TestEvent', 'strtotime' => 'first Monday of May', 'color' => ['white'], 'grade' => 3, 'common' => []];
        $url    = ['url' => 'https://example.com/decree', 'url_lang_map' => ['en' => 'en']];
        $dio    = ['form_rownum' => 5];

        return [
            'national createNew fixed'    => [LitSchema::NATIONAL, 'litcal', $fixed, ['action' => 'createNew', 'since_year' => 2000]],
            'national createNew mobile'   => [LitSchema::NATIONAL, 'litcal', $mobile, ['action' => 'createNew', 'since_year' => 2000]],
            'national setProperty grade'  => [
                LitSchema::NATIONAL,
                'litcal',
                ['event_key' => 'StJoseph', 'grade' => 4],
                ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2000],
            ],
            'national setProperty name'   => [
                LitSchema::NATIONAL,
                'litcal',
                ['event_key' => 'StJoseph', 'name' => 'Saint Joseph'],
                ['action' => 'setProperty', 'property' => 'name', 'since_year' => 2000],
            ],
            'national makePatron'         => [
                LitSchema::NATIONAL,
                'litcal',
                ['event_key' => 'StJoseph', 'grade' => 6],
                ['action' => 'makePatron', 'since_year' => 2000],
            ],
            'national moveEvent'          => [
                LitSchema::NATIONAL,
                'litcal',
                ['event_key' => 'StJoseph', 'month' => 4, 'day' => 28],
                ['action' => 'moveEvent', 'since_year' => 2000, 'missal' => 'EDITIO_TYPICA_2008', 'reason' => 'Impeded.'],
            ],
            'diocesan createNew fixed'    => [LitSchema::DIOCESAN, 'litcal', $fixed, ['action' => 'createNew', 'since_year' => 2000] + $dio],
            'diocesan createNew mobile'   => [LitSchema::DIOCESAN, 'litcal', $mobile, ['action' => 'createNew', 'since_year' => 2000] + $dio],
            'diocesan makePatron'         => [
                LitSchema::DIOCESAN,
                'litcal',
                ['event_key' => 'StJoseph', 'grade' => 6],
                [
                    'action'     => 'makePatron',
                    'since_year' => 2000
                ] + $dio,
            ],
            'diocesan setProperty grade'  => [
                LitSchema::DIOCESAN,
                'litcal',
                ['event_key' => 'StJoseph', 'grade' => 4],
                [
                    'action'     => 'setProperty',
                    'property'   => 'grade',
                    'since_year' => 2000
                ] + $dio,
            ],
            'diocesan setProperty name'   => [
                LitSchema::DIOCESAN,
                'litcal',
                ['event_key' => 'StJoseph', 'name' => 'Saint Joseph'],
                [
                    'action'     => 'setProperty',
                    'property'   => 'name',
                    'since_year' => 2000
                ] + $dio,
            ],
            'diocesan setProperty common' => [
                LitSchema::DIOCESAN,
                'litcal',
                ['event_key' => 'StJoseph', 'common' => ['Proper']],
                [
                    'action'     => 'setProperty',
                    'property'   => 'common',
                    'since_year' => 2000
                ] + $dio,
            ],
            'wider region createNew'      => [LitSchema::WIDERREGION, 'litcal', $fixed, ['action' => 'createNew', 'since_year' => 2000] + $url],
            'wider region makePatron'     => [
                LitSchema::WIDERREGION,
                'litcal',
                ['event_key' => 'StJoseph', 'grade' => 6],
                [
                    'action'     => 'makePatron',
                    'since_year' => 2000
                ] + $url,
            ],
        ];
    }

    private static function baseFixture(LitSchema $schema): \stdClass
    {
        return match ($schema) {
            LitSchema::NATIONAL   => self::fixture('valid_national_calendar.json'),
            LitSchema::DIOCESAN   => self::fixture('valid_diocesan_calendar.json'),
            LitSchema::WIDERREGION => self::fixture('valid_wider_region_calendar.json'),
            default               => throw new \LogicException('Not a calendar schema'),
        };
    }

    /** A grade row or a patron row must say why; every other row may. @param array<string,mixed> $metadata */
    private static function needsAReason(array $metadata): bool
    {
        return $metadata['action'] === 'makePatron' || ( $metadata['action'] === 'setProperty' && ( $metadata['property'] ?? null ) === 'grade' );
    }

    /**
     * @param array<string,mixed> $liturgicalEvent
     * @param array<string,mixed> $metadata
     * @param array<string,mixed> $extra
     */
    private static function validate(
        LitSchema $schema,
        array $liturgicalEvent,
        array $metadata,
        array $extra,
        bool $dropUrl = false,
        bool $dropReason = false
    ): void {
        $calendar = self::baseFixture($schema);
        $metadata = $extra + $metadata;
        if (self::needsAReason($metadata) && !$dropReason) {
            $metadata += ['reason' => 'Principal patron of the diocese.'];
        }
        if ($dropReason && self::needsAReason($metadata)) {
            unset($metadata['reason']);
        }
        if ($dropUrl) {
            unset($metadata['url']);
        }
        $calendar->litcal = [self::row($liturgicalEvent, $metadata)];
        Schema::import($schema->path())->in($calendar);
    }

    /**
     * @param array<string,mixed> $liturgicalEvent
     * @param array<string,mixed> $metadata
     */
    #[DataProvider('rowProvider')]
    public function testEveryRowActionAcceptsADecree(LitSchema $schema, string $key, array $liturgicalEvent, array $metadata): void
    {
        self::validate($schema, $liturgicalEvent, $metadata, ['decree' => self::DECREE]);
        $this->addToAssertionCount(1);
    }

    /**
     * @param array<string,mixed> $liturgicalEvent
     * @param array<string,mixed> $metadata
     */
    #[DataProvider('rowProvider')]
    public function testEveryRowActionAcceptsAReason(LitSchema $schema, string $key, array $liturgicalEvent, array $metadata): void
    {
        self::validate($schema, $liturgicalEvent, $metadata, ['reason' => 'Principal patron of the diocese.']);
        $this->addToAssertionCount(1);
    }

    /**
     * @param array<string,mixed> $liturgicalEvent
     * @param array<string,mixed> $metadata
     */
    #[DataProvider('rowProvider')]
    public function testARowWithoutADecreeStillValidates(LitSchema $schema, string $key, array $liturgicalEvent, array $metadata): void
    {
        self::validate($schema, $liturgicalEvent, $metadata, []);
        $this->addToAssertionCount(1);
    }

    /**
     * @param array<string,mixed> $liturgicalEvent
     * @param array<string,mixed> $metadata
     */
    #[DataProvider('rowProvider')]
    public function testGradeAndPatronRowsNeedAReason(LitSchema $schema, string $key, array $liturgicalEvent, array $metadata): void
    {
        if (!self::needsAReason($metadata)) {
            // Every other action keeps `reason` optional.
            self::validate($schema, $liturgicalEvent, $metadata, [], false, true);
            $this->addToAssertionCount(1);
            return;
        }

        try {
            self::validate($schema, $liturgicalEvent, $metadata, [], false, true);
            $this->fail("The row '$key' validated without a reason");
        } catch (InvalidValue $e) {
            $this->assertStringContainsString('reason', $e->getMessage());
        }
    }

    /** @return array<string,array{0:array<string,mixed>}> */
    public static function badDecreeProvider(): array
    {
        return [
            'an authority alone'                     => [['authority' => 'dicastery']],
            'an unknown authority'                   => [['authority' => 'pope', 'protocol' => '1/15']],
            'an unknown field'                       => [['authority' => 'dicastery', 'prot' => '1/15']],
            'a day-first date'                       => [['authority' => 'dicastery', 'date' => '19-03-1975']],
            'a malformed register id'                => [['authority' => 'dicastery', 'register_id' => '2015-291']],
            'no authority'                           => [['protocol' => '1/15']],
            'a protocol with its Prot. N. prefix'    => [['authority' => 'dicastery', 'protocol' => 'Prot. N. 291/15']],
            'a protocol with its prot. prefix'       => [['authority' => 'dicastery', 'protocol' => 'prot. 291/15']],
            'a protocol with its PROT. N. prefix'    => [['authority' => 'dicastery', 'protocol' => 'PROT. N. 291/15']],
            'a protocol with a space and its prefix' => [['authority' => 'dicastery', 'protocol' => ' Prot. N. 291/15']],
        ];
    }

    /** @param array<string,mixed> $decree */
    #[DataProvider('badDecreeProvider')]
    public function testABadDecreeIsRejected(array $decree): void
    {
        $this->expectException(InvalidValue::class);
        self::validate(
            LitSchema::NATIONAL,
            ['event_key' => 'StJoseph', 'grade' => 6],
            ['action' => 'makePatron', 'since_year' => 2000],
            ['decree' => $decree]
        );
    }

    public function testADecreeNeedsMoreThanAnAuthority(): void
    {
        $this->expectException(InvalidValue::class);
        self::validate(
            LitSchema::DIOCESAN,
            ['event_key' => 'StJoseph', 'grade' => 6],
            ['action' => 'makePatron', 'since_year' => 2000, 'form_rownum' => 0],
            ['decree' => ['authority' => 'dicastery']]
        );
    }

    /** @return array<string,array{0:string,1:bool}> */
    public static function dateProvider(): array
    {
        return [
            'a year'           => ['1975', true],
            'a month'          => ['1975-03', true],
            'a day'            => ['1975-03-19', true],
            'a day-first date' => ['19-03-1975', false],
            'a two-digit year' => ['75-03', false],
        ];
    }

    #[DataProvider('dateProvider')]
    public function testDecreeDatesMayBePartial(string $date, bool $valid): void
    {
        if (!$valid) {
            $this->expectException(InvalidValue::class);
        }
        self::validate(
            LitSchema::NATIONAL,
            ['event_key' => 'StJoseph', 'grade' => 6],
            ['action' => 'makePatron', 'since_year' => 2000],
            ['decree' => ['authority' => 'bishops_conference', 'date' => $date]]
        );
        $this->addToAssertionCount(1);
    }

    public function testAMoveNeedsAMissalOrADecree(): void
    {
        $event = ['event_key' => 'StJoseph', 'month' => 4, 'day' => 28];
        $base  = ['action' => 'moveEvent', 'since_year' => 2000, 'reason' => 'Impeded.'];

        self::validate(LitSchema::NATIONAL, $event, $base, ['decree' => self::DECREE]);
        self::validate(LitSchema::NATIONAL, $event, $base, ['missal' => 'EDITIO_TYPICA_2008']);

        $this->expectException(InvalidValue::class);
        self::validate(LitSchema::NATIONAL, $event, $base, []);
    }

    public function testAMoveMayNameTheKeyOfTheCelebrationItMakesRoomFor(): void
    {
        $event = ['event_key' => 'StRayPenyafort', 'month' => 1, 'day' => 8];
        $base  = ['action' => 'moveEvent', 'since_year' => 2016, 'missal' => 'CA_2016', 'reason' => 'St. André Bessette, Religious'];

        self::validate(LitSchema::NATIONAL, $event, $base, ['makes_room_for' => 'StAndreBessette']);

        $this->expectException(InvalidValue::class);
        self::validate(LitSchema::NATIONAL, $event, $base, ['makes_room_for' => 'St. André Bessette']);
    }

    /** A wider region row needs no url (#1271), but a url_lang_map maps the languages of one. */
    public function testAWiderRegionRowNeedsNoUrlButItsLanguageMapDoes(): void
    {
        self::validate(
            LitSchema::WIDERREGION,
            ['event_key' => 'StJoseph', 'grade' => 6],
            ['action' => 'makePatron', 'since_year' => 2000],
            ['decree' => self::DECREE]
        );

        $this->expectException(InvalidValue::class);
        self::validate(
            LitSchema::WIDERREGION,
            ['event_key' => 'StJoseph', 'grade' => 6],
            ['action' => 'makePatron', 'since_year' => 2000, 'url' => 'https://example.com/x', 'url_lang_map' => ['en' => 'en']],
            ['decree' => self::DECREE],
            true
        );
    }
}
