<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\MessageTexts;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The celebrations of a wider region or of a nation obey the Table of Liturgical Days once all their rows are applied:
 * every day such a layer touches is settled once, at the end (#1155, #1168, #1174).
 *
 * The calendars are built from a shadow copy of the project root. Its data is the real data, except that the
 * Netherlands gain four rows. Two are for the Martyrs of Gorcum (a Feast on 9 July): in 2025 a later row lowers the
 * Feast to an optional memorial, and from 2026 another moves it to 8 July. Both leave 9 July to St Augustine Zhao Rong and
 * companions, which the Feast used to remove as soon as it was created (#1168). From 2027 Titus Brandsma is also created
 * as a Feast on 8 July, where it meets the Martyrs of Gorcum. From 2028 the Proclaimers of the faith become a Solemnity
 * on 9 November, the Dedication of the Lateran Basilica, a Feast of the Lord of the General Roman Calendar. From 2029
 * the Netherlands rename the Transfiguration, and create a Feast on its day, 6 August, and an obligatory memorial on
 * 5 December, a weekday of Advent before 17 December.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarHandlerProperPrecedenceTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    private static string $root = '';

    /** @var array<string, mixed> */
    private static array $savedServer = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Pin the 'calendar' logger to the real logs/ folder before repointing the root
        // (see WiderRegionLayerOrderTest::setUpBeforeClass()).
        $realLogs = Router::$apiFilePath . 'logs';
        if (!is_dir($realLogs)) {
            mkdir($realLogs, 0755, true);
        }
        LoggerFactory::create('calendar', $realLogs, 30, false, true, false);

        self::$root          = self::createShadowProjectRoot(Router::$apiFilePath, 'litcal-proper-precedence');
        Router::$apiFilePath = self::$root . DIRECTORY_SEPARATOR;

        $nlFile   = strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => 'NL']);
        $calendar = json_decode((string) file_get_contents($nlFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($calendar) || !is_array($calendar['litcal'] ?? null)) {
            throw new \RuntimeException("No litcal in {$nlFile}");
        }
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'MartelarenGorcum', 'grade' => LitGrade::MEMORIAL_OPT->value],
            'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2025, 'until_year' => 2026],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'MartelarenGorcum', 'day' => 8, 'month' => 7],
            'metadata'         => ['action' => 'moveEvent', 'since_year' => 2026, 'missal' => 'NL_1978', 'reason' => 'test'],
        ];
        // From 2027 Titus Brandsma is also created as a Feast on 8 July, where the Martyrs of Gorcum already are
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'Brandsma', 'color' => ['red'], 'grade' => LitGrade::FEAST->value, 'day' => 8, 'month' => 7, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2027],
        ];
        // From 2028 the Proclaimers of the faith are a Solemnity on 9 November, the Dedication of the Lateran Basilica
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'Verkondigers', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 9, 'month' => 11, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2028],
        ];
        // From 2029 a row only renames the Transfiguration, and a Feast is created on its day
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'Transfiguration', 'name' => 'Gedaanteverandering van de Heer (test)'],
            'metadata'         => ['action' => 'setProperty', 'property' => 'name', 'since_year' => 2029],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestFeastAug6', 'color' => ['white'], 'grade' => LitGrade::FEAST->value, 'day' => 6, 'month' => 8, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2029],
        ];
        // From 2029 an obligatory memorial on 5 December, a weekday of Advent before 17 December
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestAdventMemorial', 'color' => ['white'], 'grade' => LitGrade::MEMORIAL->value, 'day' => 5, 'month' => 12, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2029],
        ];
        // From 2030 St Stanislaus, a Memorial on 11 April in the General Roman Calendar, is a national Solemnity on 29 June,
        // where it always meets the Solemnity of Sts Peter and Paul and cannot be added (#1199)
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'StStanislaus', 'color' => ['red'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 29, 'month' => 6, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2030],
        ];
        // In 2031 two national Solemnities on 15 July, and a later row that lowers the first to an optional memorial (#1202)
        foreach (['TestSolemnityA', 'TestSolemnityB'] as $key) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => $key, 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 15, 'month' => 7, 'common' => ['Proper']],
                'metadata'         => ['action' => 'createNew', 'since_year' => 2031, 'until_year' => 2032],
            ];
        }
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestSolemnityA', 'grade' => LitGrade::MEMORIAL_OPT->value],
            'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2031, 'until_year' => 2032],
        ];
        // In 2041 a Feast on Monday 15 July that a conditional rule moves to Tuesday 16 July, where a Solemnity is, with a
        // later row that lowers that Solemnity: the Feast is applied again after it, and the notice of its move is given once (#1202)
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestSolemnityC', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 16, 'month' => 7, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2041, 'until_year' => 2042],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestFeastMoved', 'color' => ['white'], 'grade' => LitGrade::FEAST->value, 'day' => 15, 'month' => 7, 'common' => ['Proper']],
            'metadata'         => [
                'action'     => 'createNew',
                'since_year' => 2041,
                'until_year' => 2042,
                'rules'      => [['condition' => ['if_weekday' => 'monday'], 'then' => ['move' => 'P1D']]],
            ],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestSolemnityC', 'grade' => LitGrade::MEMORIAL_OPT->value],
            'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2041, 'until_year' => 2042],
        ];
        // In 2042 a Feast refused on 15 July beside a Solemnity, and a later row that creates it on 16 July instead (#1202)
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestSolemnityD', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 15, 'month' => 7, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2042, 'until_year' => 2043],
        ];
        foreach ([15, 16] as $day) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => 'TestFeastD', 'color' => ['white'], 'grade' => LitGrade::FEAST->value, 'day' => $day, 'month' => 7, 'common' => ['Proper']],
                'metadata'         => ['action' => 'createNew', 'since_year' => 2042, 'until_year' => 2043],
            ];
        }
        // In 2043 a memorial and a Feast on Thursday 10 September; a later row creates the Feast again on 22 September,
        // where a Solemnity refuses it until a still later row lowers that Solemnity (#1202)
        foreach (['TestMemorialE' => LitGrade::MEMORIAL, 'TestFeastY' => LitGrade::FEAST] as $eventKey => $grade) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => $eventKey, 'color' => ['white'], 'grade' => $grade->value, 'day' => 10, 'month' => 9, 'common' => ['Proper']],
                'metadata'         => ['action' => 'createNew', 'since_year' => 2043, 'until_year' => 2044],
            ];
        }
        foreach (['TestSolemnityF' => LitGrade::SOLEMNITY, 'TestFeastY' => LitGrade::FEAST] as $eventKey => $grade) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => $eventKey, 'color' => ['white'], 'grade' => $grade->value, 'day' => 22, 'month' => 9, 'common' => ['Proper']],
                'metadata'         => ['action' => 'createNew', 'since_year' => 2043, 'until_year' => 2044],
            ];
        }
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestSolemnityF', 'grade' => LitGrade::MEMORIAL_OPT->value],
            'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2043, 'until_year' => 2044],
        ];
        // In 2044, 2047 and 2048 a Feast on 9 July, created again on 15 July where a Solemnity refuses it, and a later row
        // that acts on it or on its first day: a new name (2044), the Solemnity lowered and then the Feast too (2047), a
        // celebration moved to 9 July (2048). Only the row that lowers the Solemnity unblocks the Feast (#1202)
        foreach (['TestFeastH' => ['TestSolemnityG', 2044], 'TestFeastI' => ['TestSolemnityJ', 2047], 'TestFeastK' => ['TestSolemnityL', 2048]] as $feastKey => [$solemnityKey, $year]) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => $feastKey, 'color' => ['white'], 'grade' => LitGrade::FEAST->value, 'day' => 9, 'month' => 7, 'common' => ['Proper']],
                'metadata'         => ['action' => 'createNew', 'since_year' => $year, 'until_year' => $year + 1],
            ];
            foreach ([$solemnityKey => LitGrade::SOLEMNITY, $feastKey => LitGrade::FEAST] as $eventKey => $grade) {
                $calendar['litcal'][] = [
                    'liturgical_event' => ['event_key' => $eventKey, 'color' => ['white'], 'grade' => $grade->value, 'day' => 15, 'month' => 7, 'common' => ['Proper']],
                    'metadata'         => ['action' => 'createNew', 'since_year' => $year, 'until_year' => $year + 1],
                ];
            }
        }
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestFeastH', 'name' => 'Testfeest H (nieuwe naam)'],
            'metadata'         => ['action' => 'setProperty', 'property' => 'name', 'since_year' => 2044, 'until_year' => 2045],
        ];
        foreach (['TestSolemnityJ' => LitGrade::MEMORIAL_OPT, 'TestFeastI' => LitGrade::MEMORIAL] as $eventKey => $grade) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => $eventKey, 'grade' => $grade->value],
                'metadata'         => ['action' => 'setProperty', 'property' => 'grade', 'since_year' => 2047, 'until_year' => 2048],
            ];
        }
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'StCamillusDeLellis', 'day' => 9, 'month' => 7],
            'metadata'         => ['action' => 'moveEvent', 'since_year' => 2048, 'until_year' => 2049, 'missal' => 'NL_1978', 'reason' => 'test'],
        ];
        array_push($calendar['litcal'], ...self::rowsThatDoNotUnblockFixture());
        // From 2031 St Francis Xavier (3 December, in Advent) and St John (27 December, in the Octave of Christmas) are
        // national Solemnities on 29 June too, and so cannot be added either (#1199)
        // and from 2030 Sts Basil and Gregory (2 January, a weekday of Christmas time) are as well
        foreach (['StFrancisXavier' => 2031, 'StJohnEvangelist' => 2031, 'StsBasilGreg' => 2030] as $eventKey => $sinceYear) {
            $calendar['litcal'][] = [
                'liturgical_event' => ['event_key' => $eventKey, 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 29, 'month' => 6, 'common' => ['Proper']],
                'metadata'         => ['action' => 'createNew', 'since_year' => $sinceYear],
            ];
        }
        // In 2029 the Nativity of St John the Baptist, on Sunday 24 June in the General Roman Calendar, is a national
        // Solemnity on 29 June too, and so cannot be added either (#1199)
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'NativityJohnBaptist', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 29, 'month' => 6, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2029, 'until_year' => 2030],
        ];
        // and a later row creates a Feast on 24 June, free once the Solemnity is left out, but a Sunday that year
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestFeastJun24', 'color' => ['white'], 'grade' => LitGrade::FEAST->value, 'day' => 24, 'month' => 6, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2029, 'until_year' => 2030],
        ];
        // In 2033, when Christmas is on a Sunday, the Holy Family is on Friday 30 December; a row makes it a national
        // Solemnity on 29 June, where it cannot be added, and a later one creates an obligatory memorial on 30 December
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'HolyFamily', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 29, 'month' => 6, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2033, 'until_year' => 2034],
        ];
        // In 2030, when Christmas is on a Wednesday, the Holy Family is on Sunday 29 December, which has nothing to give
        // back if it is left out
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'HolyFamily', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 29, 'month' => 6, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2030, 'until_year' => 2031],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestOptionalMemorialDec30', 'color' => ['white'], 'grade' => LitGrade::MEMORIAL_OPT->value, 'day' => 30, 'month' => 12, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2033, 'until_year' => 2034],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestMemorialDec30', 'color' => ['white'], 'grade' => LitGrade::MEMORIAL->value, 'day' => 30, 'month' => 12, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2033, 'until_year' => 2034],
        ];
        // In 2039, also with Christmas on a Sunday, the same, but the obligatory memorial is created before the optional one
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'HolyFamily', 'color' => ['white'], 'grade' => LitGrade::SOLEMNITY->value, 'day' => 29, 'month' => 6, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2039, 'until_year' => 2040],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestMemorialDec30', 'color' => ['white'], 'grade' => LitGrade::MEMORIAL->value, 'day' => 30, 'month' => 12, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2039, 'until_year' => 2040],
        ];
        $calendar['litcal'][] = [
            'liturgical_event' => ['event_key' => 'TestOptionalMemorialDec30', 'color' => ['white'], 'grade' => LitGrade::MEMORIAL_OPT->value, 'day' => 30, 'month' => 12, 'common' => ['Proper']],
            'metadata'         => ['action' => 'createNew', 'since_year' => 2039, 'until_year' => 2040],
        ];
        file_put_contents($nlFile, json_encode($calendar, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $names    = [
            'Transfiguration'           => 'Gedaanteverandering van de Heer (test)',
            'TestFeastAug6'             => 'Testfeest op 6 augustus',
            'TestAdventMemorial'        => 'Testgedachtenis op 5 december',
            'StStanislaus'              => 'H. Stanislaus (test)',
            'TestSolemnityA'            => 'Testhoogfeest A',
            'TestSolemnityB'            => 'Testhoogfeest B',
            'StFrancisXavier'           => 'H. Franciscus Xaverius (test)',
            'StJohnEvangelist'          => 'H. Johannes (test)',
            'StsBasilGreg'              => 'HH. Basilius en Gregorius (test)',
            'NativityJohnBaptist'       => 'Geboorte van de H. Johannes de Doper (test)',
            'TestFeastJun24'            => 'Testfeest op 24 juni',
            'HolyFamily'                => 'De Heilige Familie (test)',
            'TestMemorialDec30'         => 'Testgedachtenis op 30 december',
            'TestOptionalMemorialDec30' => 'Facultatieve testgedachtenis op 30 december',
            'TestSolemnityC'            => 'Testhoogfeest C',
            'TestFeastMoved'            => 'Verplaatst testfeest',
            'TestSolemnityD'            => 'Testhoogfeest D',
            'TestFeastD'                => 'Testfeest D',
            'TestMemorialE'             => 'Testgedachtenis E',
            'TestFeastY'                => 'Testfeest Y',
            'TestSolemnityF'            => 'Testhoogfeest F',
            'TestFeastH'                => 'Testfeest H',
            'TestSolemnityG'            => 'Testhoogfeest G',
            'TestFeastI'                => 'Testfeest I',
            'TestSolemnityJ'            => 'Testhoogfeest J',
            'TestFeastK'                => 'Testfeest K',
            'TestSolemnityL'            => 'Testhoogfeest L',
            'TestMemorialM'             => 'Testgedachtenis M',
            'TestSolemnityN'            => 'Testhoogfeest N',
            'TestFeastO'                => 'Testfeest O',
            'TestSolemnityX'            => 'Testhoogfeest X',
            'TestFeastLordZ'            => 'Testfeest van de Heer Z',
            'TestFeastLordW'            => 'Testfeest van de Heer W',
            'TestMemorialK'             => 'Testgedachtenis K',
            'TestFeastF'                => 'Testfeest F'
        ];
        $i18nFile = strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => 'NL', '{locale}' => 'nl_NL']);
        $i18n     = json_decode((string) file_get_contents($i18nFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($i18n)) {
            throw new \RuntimeException("No translations in {$i18nFile}");
        }
        file_put_contents($i18nFile, json_encode($i18n + $names, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $lectionaryFile = strtr(JsonData::NATIONAL_CALENDAR_LECTIONARY_FILE->path(), ['{nation}' => 'NL', '{locale}' => 'nl_NL']);
        $lectionary     = json_decode((string) file_get_contents($lectionaryFile), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($lectionary)) {
            throw new \RuntimeException("No readings in {$lectionaryFile}");
        }
        $readings    = ['first_reading' => '', 'responsorial_psalm' => '', 'second_reading' => '', 'gospel_acclamation' => '', 'gospel' => ''];
        $lectionary += ['TestFeastAug6' => $readings, 'TestAdventMemorial' => $readings, 'StStanislaus' => $readings, 'StFrancisXavier' => $readings, 'StJohnEvangelist' => $readings, 'StsBasilGreg' => $readings, 'NativityJohnBaptist' => $readings, 'TestFeastJun24' => $readings, 'HolyFamily' => $readings, 'TestMemorialDec30' => $readings, 'TestOptionalMemorialDec30' => $readings];
        $lectionary += ['TestSolemnityA' => $readings, 'TestSolemnityB' => $readings];
        foreach (['TestSolemnityC', 'TestFeastMoved', 'TestSolemnityD', 'TestFeastD', 'TestMemorialE', 'TestFeastY', 'TestSolemnityF', 'TestFeastH', 'TestSolemnityG', 'TestFeastI', 'TestSolemnityJ', 'TestFeastK', 'TestSolemnityL', 'TestMemorialM', 'TestSolemnityN', 'TestFeastO', 'TestSolemnityX', 'TestFeastLordZ', 'TestFeastLordW', 'TestMemorialK', 'TestFeastF'] as $eventKey) {
            $lectionary += [$eventKey => $readings];
        }
        file_put_contents($lectionaryFile, json_encode($lectionary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Rows for 2049–2063, each year a Feast refused on 20 July (a weekday) beside a Solemnity, then later rows that do not
     * unblock it, or no longer need to (#1202):
     * - 2049: an obligatory memorial on the same day until it is settled, then a row that lowers only the memorial;
     * - 2050: a row that gives the Solemnity the grade it already has;
     * - 2051: a Solemnity kept only where it applies, which takes no part in precedence, then a row that lowers it;
     * - 2052: the Feast created again on Wednesday 24 July, then a row that makes the Solemnity a patron at its own grade;
     * - 2054: a row that lowers the Solemnity to a memorial, then one that lowers it again;
     * - 2055: instead, a Feast of the Lord refused beside another Feast of the Lord and the Solemnity, created again on
     *   21 July, then a row that lowers only the Solemnity;
     * - 2056: a Feast of the Lord, which does not impede a Feast, the Feast created again on 21 July, then a row that
     *   lowers only the Feast of the Lord;
     * - 2057: as 2055, but the other Feast of the Lord is lowered and raised back before the Solemnity is lowered;
     * - 2060: a row of grade Higher Solemnity, which a national row never adds, created again on 21 July as a Feast of
     *   the Lord, then a row that lowers the Solemnity;
     * - 2061: as 2055, but the other Feast of the Lord is moved to 21 July, then given a grade, before the Solemnity is
     *   lowered: the refused row is added once the Solemnity is lowered;
     * - 2062: a Memorial refused on 20 July beside a Feast while it is on Monday 24 July, created again on 24 July, then a
     *   Solemnity on 20 July and a row that lowers the Feast: the Memorial created again stays on 24 July;
     * - 2063: as 2062, but the Memorial is moved from 24 to Friday 27 July instead: it stays on 27 July.
     *
     * @return list<array<string,array<string,mixed>>>
     */
    private static function rowsThatDoNotUnblockFixture(): array
    {
        $create  = static function (int $year, string $eventKey, LitGrade $grade, int $day = 20, bool $onlyWhereApplicable = false): array {
            $event = ['event_key' => $eventKey, 'color' => ['white'], 'grade' => $grade->value, 'day' => $day, 'month' => 7, 'common' => ['Proper']];
            if ($onlyWhereApplicable) {
                $event['only_where_applicable'] = true;
            }
            return ['liturgical_event' => $event, 'metadata' => ['action' => 'createNew', 'since_year' => $year, 'until_year' => $year + 1]];
        };
        $grade   = static fn (int $year, string $eventKey, LitGrade $grade, string $action = 'setProperty'): array => [
            'liturgical_event' => ['event_key' => $eventKey, 'grade' => $grade->value],
            'metadata'         => ['action' => $action, 'since_year' => $year, 'until_year' => $year + 1] + ( $action === 'setProperty' ? ['property' => 'grade'] : [] ),
        ];
        $refused = static fn (int $year): array => [$create($year, 'TestSolemnityN', LitGrade::SOLEMNITY), $create($year, 'TestFeastO', LitGrade::FEAST)];
        return [
            $create(2049, 'TestMemorialM', LitGrade::MEMORIAL),
            ...$refused(2049),
            $grade(2049, 'TestMemorialM', LitGrade::MEMORIAL_OPT),
            ...$refused(2050),
            $grade(2050, 'TestSolemnityN', LitGrade::SOLEMNITY),
            $create(2051, 'TestSolemnityX', LitGrade::SOLEMNITY, 20, true),
            ...$refused(2051),
            $grade(2051, 'TestSolemnityX', LitGrade::MEMORIAL_OPT),
            ...$refused(2052),
            $create(2052, 'TestFeastO', LitGrade::FEAST, 24),
            $grade(2052, 'TestSolemnityN', LitGrade::SOLEMNITY, 'makePatron'),
            ...$refused(2054),
            $grade(2054, 'TestSolemnityN', LitGrade::MEMORIAL),
            $grade(2054, 'TestSolemnityN', LitGrade::MEMORIAL_OPT),
            $create(2055, 'TestFeastLordZ', LitGrade::FEAST_LORD),
            $create(2055, 'TestSolemnityN', LitGrade::SOLEMNITY),
            $create(2055, 'TestFeastLordW', LitGrade::FEAST_LORD),
            $create(2055, 'TestFeastLordW', LitGrade::FEAST_LORD, 21),
            $grade(2055, 'TestSolemnityN', LitGrade::MEMORIAL),
            $create(2056, 'TestFeastLordZ', LitGrade::FEAST_LORD),
            ...$refused(2056),
            $create(2056, 'TestFeastO', LitGrade::FEAST, 21),
            $grade(2056, 'TestFeastLordZ', LitGrade::MEMORIAL),
            $create(2057, 'TestFeastLordZ', LitGrade::FEAST_LORD),
            $create(2057, 'TestSolemnityN', LitGrade::SOLEMNITY),
            $create(2057, 'TestFeastLordW', LitGrade::FEAST_LORD),
            $grade(2057, 'TestFeastLordZ', LitGrade::MEMORIAL),
            $grade(2057, 'TestFeastLordZ', LitGrade::FEAST_LORD),
            $create(2057, 'TestFeastLordW', LitGrade::FEAST_LORD, 21),
            $grade(2057, 'TestSolemnityN', LitGrade::MEMORIAL),
            $create(2060, 'TestSolemnityN', LitGrade::SOLEMNITY),
            $create(2060, 'TestFeastLordW', LitGrade::HIGHER_SOLEMNITY),
            $create(2060, 'TestFeastLordW', LitGrade::FEAST_LORD, 21),
            $grade(2060, 'TestSolemnityN', LitGrade::MEMORIAL),
            $create(2061, 'TestFeastLordZ', LitGrade::FEAST_LORD),
            $create(2061, 'TestSolemnityN', LitGrade::SOLEMNITY),
            $create(2061, 'TestFeastLordW', LitGrade::FEAST_LORD),
            [
                'liturgical_event' => ['event_key' => 'TestFeastLordZ', 'day' => 21, 'month' => 7],
                'metadata'         => ['action' => 'moveEvent', 'since_year' => 2061, 'until_year' => 2062, 'missal' => 'NL_1978', 'reason' => 'test'],
            ],
            $grade(2061, 'TestFeastLordZ', LitGrade::FEAST_LORD),
            $grade(2061, 'TestSolemnityN', LitGrade::MEMORIAL),
            $create(2062, 'TestMemorialK', LitGrade::MEMORIAL, 24),
            $create(2062, 'TestFeastF', LitGrade::FEAST),
            $create(2062, 'TestMemorialK', LitGrade::MEMORIAL),
            $create(2062, 'TestMemorialK', LitGrade::MEMORIAL, 24),
            $create(2062, 'TestSolemnityN', LitGrade::SOLEMNITY),
            $grade(2062, 'TestFeastF', LitGrade::MEMORIAL_OPT),
            $create(2063, 'TestMemorialK', LitGrade::MEMORIAL, 24),
            $create(2063, 'TestFeastF', LitGrade::FEAST),
            $create(2063, 'TestMemorialK', LitGrade::MEMORIAL),
            [
                'liturgical_event' => ['event_key' => 'TestMemorialK', 'day' => 27, 'month' => 7],
                'metadata'         => ['action' => 'moveEvent', 'since_year' => 2063, 'until_year' => 2064, 'missal' => 'NL_1978', 'reason' => 'test'],
            ],
            $create(2063, 'TestSolemnityN', LitGrade::SOLEMNITY),
            $grade(2063, 'TestFeastF', LitGrade::MEMORIAL_OPT),
        ];
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$root !== '') {
            self::removeTree(self::$root);
            self::$root = '';
        }
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Router::isLocalhost() bypasses the engine cache.
        self::$savedServer      = $_SERVER;
        $_SERVER['SERVER_NAME'] = 'localhost';
    }

    protected function tearDown(): void
    {
        $_SERVER = self::$savedServer;
        parent::tearDown();
    }

    /** @return array{days:array<string,list<string>>,events:array<string,array<string,mixed>>,messages:list<string>,suppressed:list<string>,raw:array<mixed>} */
    private function calendar(string $nation, int $year, string $query = ''): array
    {
        $handler = new CalendarHandler(['nation', $nation, (string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle(
            $this->requestFor('GET', "/calendar/nation/{$nation}/{$year}{$query}", ['Accept' => 'application/json'])
        );
        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertIsArray($body['litcal'] ?? null);
        self::assertIsArray($body['messages'] ?? null);

        $days = $events = [];
        foreach ($body['litcal'] as $event) {
            self::assertIsArray($event);
            self::assertIsString($event['event_key']);
            self::assertIsString($event['date']);
            $events[$event['event_key']]           = $event;
            $days[substr($event['date'], 0, 10)][] = $event['event_key'];
        }
        /** @var list<string> $messages */
        $messages = MessageTexts::of($body['messages']);
        $metadata = $body['metadata'] ?? null;
        self::assertIsArray($metadata);
        self::assertIsArray($metadata['suppressed_events_keys'] ?? null);
        /** @var list<string> $suppressed */
        $suppressed = array_values(array_filter($metadata['suppressed_events_keys'], 'is_string'));
        return ['days' => $days, 'events' => $events, 'messages' => $messages, 'suppressed' => $suppressed, 'raw' => $body['messages']];
    }

    /**
     * @param list<string> $messages
     */
    private static function assertSomeMessageContains(array $messages, string ...$needles): void
    {
        foreach ($messages as $message) {
            $plain = strip_tags($message);
            if (array_all($needles, static fn (string $needle): bool => str_contains($plain, $needle))) {
                self::assertTrue(true);
                return;
            }
        }
        self::fail('No message contains all of: ' . implode(' | ', $needles));
    }

    /**
     * @param list<string> $messages
     */
    private static function assertNoMessageContains(array $messages, string ...$needles): void
    {
        foreach ($messages as $message) {
            $plain = strip_tags($message);
            self::assertFalse(
                array_all($needles, static fn (string $needle): bool => str_contains($plain, $needle)),
                'Unexpected message: ' . $plain
            );
        }
    }

    /**
     * #1199: a national Solemnity that cannot be added does not leave the saint on the General Roman Calendar's day. The
     * nation moved the celebration to its own day, so the General Calendar's day does not come back.
     */
    public function testARefusedNationalSolemnityDoesNotLeaveTheGeneralCalendarDay(): void
    {
        $calendar = $this->calendar('NL', 2030);
        self::assertArrayNotHasKey('StStanislaus', $calendar['events'], 'kept on 11 April at the General Calendar grade');
        self::assertContains('StsPeterPaulAp', $calendar['days']['2030-06-29'] ?? []);
        self::assertSomeMessageContains($calendar['messages'], 'Stanislaus', '11 april', '29 juni');
    }

    /** #1202: a row refused for what an earlier row made of its day is judged again once a later row has changed it. */
    public function testASolemnityRefusedForAnotherIsAddedWhenALaterRowLowersIt(): void
    {
        $calendar = $this->calendar('NL', 2031);
        self::assertContains('TestSolemnityB', $calendar['days']['2031-07-15'] ?? []);
        self::assertSame(LitGrade::SOLEMNITY->value, $calendar['events']['TestSolemnityB']['grade']);
        self::assertNoMessageContains($calendar['messages'], 'Testhoogfeest B', 'niet toegevoegd');
        self::assertNoMessageContains($calendar['messages'], 'Testhoogfeest B', 'IMPORTANT');
    }

    /** #1202: a row still refused once all the rows are applied is reported once, not once for each attempt. */
    public function testARowStillRefusedIsReportedOnce(): void
    {
        $cases = [
            [2030, 'Stanislaus', 'niet toegevoegd'],
            [2030, 'Stanislaus', 'IMPORTANT'],
            [2027, 'Brandsma', 'niet toegevoegd'],
            [2027, 'Brandsma', 'IMPORTANT'],
        ];
        foreach ($cases as [$year, $name, $needle]) {
            // The messages of the civil year asked for; a liturgical year would add the previous one's
            $messages = array_filter(
                $this->calendar('NL', $year)['messages'],
                static fn (string $m): bool => str_contains(strip_tags($m), $name) && str_contains(strip_tags($m), $needle) && str_contains($m, (string) $year)
            );
            self::assertCount(1, $messages, "{$year} {$name} {$needle}: " . implode(' | ', $messages));
        }
    }

    /** #1202: what a postponed row says before it is postponed, such as a conditional move, is said once, not twice. */
    public function testAPostponedRowGivesItsConditionalMoveNoticeOnce(): void
    {
        $messages = array_filter(
            $this->calendar('NL', 2041)['messages'],
            static fn (string $m): bool => str_contains($m, 'TestFeastMoved')
        );
        self::assertCount(1, $messages, implode(' | ', $messages));
        self::assertContains('TestFeastMoved', $this->calendar('NL', 2041)['days']['2041-07-16'] ?? []);
    }

    /**
     * #1303: taking back what a postponed row said removes only its own messages: the messages of 16 July 2041 are
     * those of the rows applied, once each and in order, each with its kind.
     */
    public function testARolledBackRowLeavesTheOtherMessagesIntact(): void
    {
        $ofTheDay = array_values(array_filter(
            $this->calendar('NL', 2041)['raw'],
            static fn (mixed $m): bool => is_array($m) && '2041-07-16T00:00:00+00:00' === ( $m['date'] ?? null )
        ));
        self::assertSame(
            [
                MessageKind::GRADE_CHANGED->value,
                MessageKind::MOVED->value,
                MessageKind::ADDED->value,
                MessageKind::SUPPRESSED->value,
                MessageKind::SUPPRESSED->value,
                MessageKind::SUPPRESSED->value
            ],
            array_column($ofTheDay, 'kind'),
            implode(' | ', array_column($ofTheDay, 'text'))
        );
        self::assertStringContainsString('Testhoogfeest C', MessageTexts::of($ofTheDay)[0]);
        self::assertStringContainsString('TestFeastMoved', MessageTexts::of($ofTheDay)[1]);
        self::assertStringContainsString('Verplaatst testfeest', MessageTexts::of($ofTheDay)[2]);
    }

    /** #1202: a refused row that no later row unblocks is refused at once, so a later row on its celebration stands. */
    /**
     * A refused row is reported where it is written, unless a later row unblocks it.
     *
     * @return array<string,array{int,string}>
     */
    public static function rowsThatDoNotUnblockProvider(): array
    {
        return [
            'a later row lowers a memorial that never impeded the Feast' => [2049, "'Testgedachtenis M'"],
            'a later row gives the Solemnity the grade it already has'   => [2050, "'Testhoogfeest N'"],
            'a later row lowers a Solemnity kept only where it applies'  => [2051, "'Testhoogfeest X'"],
        ];
    }

    #[DataProvider('rowsThatDoNotUnblockProvider')]
    public function testARefusedRowIsNotPostponedForARowThatDoesNotUnblockIt(int $year, string $laterRow): void
    {
        $messages = array_values($this->calendar('NL', $year)['messages']);
        $refusal  = array_find_key($messages, static fn (string $m): bool => str_contains($m, "'Testfeest O'"));
        $later    = array_find_key($messages, static fn (string $m): bool => str_contains($m, $laterRow) && str_contains($m, "'NL'"));
        self::assertIsInt($refusal, implode(' | ', $messages));
        self::assertIsInt($later, implode(' | ', $messages));
        self::assertLessThan($later, $refusal, 'The Feast is refused before the later row: ' . implode(' | ', $messages));
    }

    public function testARowOnABlockerAlreadyLoweredDoesNotDelayARefusedRow(): void
    {
        $messages = array_values($this->calendar('NL', 2054)['messages']);
        $added    = array_find_key($messages, static fn (string $m): bool => str_contains($m, "'Testfeest O'"));
        $rows     = array_keys(array_filter($messages, static fn (string $m): bool => str_contains($m, "'Testhoogfeest N'") && str_contains($m, "'NL'")));
        self::assertIsInt($added, implode(' | ', $messages));
        self::assertCount(2, $rows, implode(' | ', $messages));
        self::assertGreaterThan($rows[0], $added, implode(' | ', $messages));
        self::assertLessThan($rows[1], $added, 'The Feast is added before the second row: ' . implode(' | ', $messages));
    }

    /**
     * @return array<string,array{int,string}>
     */
    public static function blockersLeftProvider(): array
    {
        return [
            'one of two blockers lowered'                              => [2055, 'TestFeastLordW'],
            'a Feast of the Lord lowered, which never impeded a Feast' => [2056, 'TestFeastO'],
            'a blocker lowered, then raised back'                      => [2057, 'TestFeastLordW'],
            'a Higher Solemnity, never added'                          => [2060, 'TestFeastLordW'],
        ];
    }

    #[DataProvider('blockersLeftProvider')]
    public function testARowStillBlockedIsNotAppliedAgainOverALaterCreation(int $year, string $eventKey): void
    {
        self::assertContains($eventKey, $this->calendar('NL', $year)['days']["{$year}-07-21"] ?? []);
    }

    public function testABlockerRaisedBackKeepsTheRefusalWhereItIsWritten(): void
    {
        $messages = array_values($this->calendar('NL', 2057)['messages']);
        $refusal  = array_find_key($messages, static fn (string $m): bool => str_contains($m, "'Testfeest van de Heer W'"));
        $lowered  = array_find_key($messages, static fn (string $m): bool => str_contains($m, "'Testfeest van de Heer Z'") && str_contains($m, "'NL'"));
        self::assertIsInt($refusal, implode(' | ', $messages));
        self::assertIsInt($lowered, implode(' | ', $messages));
        self::assertLessThan($lowered, $refusal, 'The Feast of the Lord is refused where it is written: ' . implode(' | ', $messages));
    }

    public function testABlockerMovedAwayDoesNotBlockAgainWhenItsGradeIsSet(): void
    {
        self::assertContains('TestFeastLordW', $this->calendar('NL', 2061)['days']['2061-07-20'] ?? []);
    }

    public function testAPostponedRowStillRefusedKeepsTheCelebrationCreatedAgainOnItsDay(): void
    {
        self::assertContains('TestMemorialK', $this->calendar('NL', 2062)['days']['2062-07-24'] ?? []);
    }

    public function testAPostponedRowStillRefusedKeepsTheCelebrationMovedSince(): void
    {
        self::assertContains('TestMemorialK', $this->calendar('NL', 2063)['days']['2063-07-27'] ?? []);
    }

    public function testAPatronRowAtTheSameGradeDoesNotUndoALaterCreation(): void
    {
        self::assertContains('TestFeastO', $this->calendar('NL', 2052)['days']['2052-07-24'] ?? []);
    }

    public function testALaterRowOnTheSameCelebrationStandsAfterARefusedRow(): void
    {
        $calendar = $this->calendar('NL', 2042);
        self::assertContains('TestFeastD', $calendar['days']['2042-07-16'] ?? []);
        self::assertNotContains('TestFeastD', $calendar['days']['2042-07-15'] ?? []);
    }

    /** #1202: a later row that only renames a refused celebration does not unblock it, nor keep it on its earlier day. */
    public function testALaterNameRowDoesNotKeepARefusedCelebrationOnItsEarlierDay(): void
    {
        $calendar = $this->calendar('NL', 2044);
        self::assertNotContains('TestFeastH', $calendar['days']['2044-07-09'] ?? []);
        self::assertNotContains('TestFeastH', $calendar['days']['2044-07-15'] ?? []);
    }

    /** #1202: a row after the one that unblocks a postponed celebration applies to it once it is added. */
    public function testALaterGradeRowAppliesToAPostponedCelebrationOnceAdded(): void
    {
        $calendar = $this->calendar('NL', 2047);
        self::assertContains('TestFeastI', $calendar['days']['2047-07-15'] ?? []);
        self::assertNotContains('TestFeastI', $calendar['days']['2047-07-09'] ?? []);
        // The row makes it a memorial on the day of the memorial of St Bonaventure, so both are optional memorials
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['TestFeastI']['grade']);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['StBonaventure']['grade']);
    }

    /** #1202: a later row that moves a celebration to the day a refused row leaves out moves it there. */
    public function testALaterMoveOntoARefusedCelebrationsEarlierDayIsApplied(): void
    {
        $calendar = $this->calendar('NL', 2048);
        self::assertContains('StCamillusDeLellis', $calendar['days']['2048-07-09'] ?? []);
        self::assertNotContains('TestFeastK', $calendar['days']['2048-07-09'] ?? []);
    }

    /** #1202: the day a postponed row's celebration leaves keeps the memorials it would have suppressed there. */
    public function testTheDayAPostponedRowLeavesKeepsItsMemorials(): void
    {
        $calendar = $this->calendar('NL', 2043);
        self::assertContains('TestFeastY', $calendar['days']['2043-09-22'] ?? []);
        self::assertContains('TestMemorialE', $calendar['days']['2043-09-10'] ?? []);
        self::assertNotContains('TestMemorialE', $calendar['suppressed']);
    }

    /**
     * #1199: the day in Advent that a refused national Solemnity leaves empty has its weekday again, as a day of Easter,
     * Lent or Ordinary Time does.
     */
    public function testTheDayLeftEmptyInAdventHasItsWeekday(): void
    {
        // Liturgical year 2032 begins with Advent 2031
        $calendar = $this->calendar('NL', 2032);
        self::assertArrayNotHasKey('StFrancisXavier', $calendar['events']);
        // The First Sunday of Advent 2031 is on 30 November, so 3 December is its Wednesday
        self::assertSame(['AdventWeekday1Wednesday'], $calendar['days']['2031-12-03'] ?? []);
    }

    /**
     * #1199: the Sunday of Ordinary Time that the left-out Solemnity had superseded is kept again, and its day is settled
     * again: the national Feast created on it gives way to the Sunday.
     */
    public function testTheSundayLeftEmptyIsKeptAgain(): void
    {
        $calendar = $this->calendar('NL', 2029, '?year_type=CIVIL');
        self::assertArrayNotHasKey('NativityJohnBaptist', $calendar['events']);
        // Easter 2029 is on 1 April and Christ the King on 25 November, so 24 June is the 12th Sunday
        self::assertSame(['OrdSunday12'], $calendar['days']['2029-06-24'] ?? []);
        // The calendar of the Netherlands speaks Dutch: the Sunday is no longer said to be replaced by the Solemnity
        self::assertNoMessageContains($calendar['messages'], 'Twaalfde zondag door het jaar', 'wordt vervangen');
    }

    /**
     * #1199: a privileged weekday given back is given back beneath the obligatory memorial that a later row created on
     * its day, and the memorial is reduced to a Commemoration, as when the weekday had been there all along.
     */
    public function testAPrivilegedWeekdayComesBackBeneathAMemorial(): void
    {
        $calendar = $this->calendar('NL', 2033, '?year_type=CIVIL');
        self::assertArrayNotHasKey('HolyFamily', $calendar['events']);
        $day = $calendar['days']['2033-12-30'] ?? [];
        self::assertContains('ChristmasWeekdayDec30', $day);
        self::assertContains('TestMemorialDec30', $day);
        self::assertSame(LitGrade::COMMEMORATION->value, $calendar['events']['TestMemorialDec30']['grade'] ?? null);
        // An optional memorial created on that day before it is not lost to the obligatory one: both are Commemorations
        self::assertContains('TestOptionalMemorialDec30', $day);
        self::assertSame(LitGrade::COMMEMORATION->value, $calendar['events']['TestOptionalMemorialDec30']['grade'] ?? null);
    }

    /**
     * #1199: on a privileged weekday an optional memorial is not refused because of an obligatory one created before it,
     * when the weekday comes back only after both rows: both are Commemorations there.
     */
    public function testAPrivilegedWeekdayComesBackBeneathMemorialsInEitherOrder(): void
    {
        $calendar = $this->calendar('NL', 2039, '?year_type=CIVIL');
        self::assertArrayNotHasKey('HolyFamily', $calendar['events']);
        $day = $calendar['days']['2039-12-30'] ?? [];
        self::assertContains('ChristmasWeekdayDec30', $day);
        self::assertContains('TestMemorialDec30', $day);
        self::assertContains('TestOptionalMemorialDec30', $day);
        self::assertSame(LitGrade::COMMEMORATION->value, $calendar['events']['TestMemorialDec30']['grade'] ?? null);
        self::assertSame(LitGrade::COMMEMORATION->value, $calendar['events']['TestOptionalMemorialDec30']['grade'] ?? null);
    }

    /** #1199: a weekday that comes back is no longer listed among the suppressed celebrations. */
    public function testARestoredWeekdayIsNotAlsoSuppressed(): void
    {
        $calendar = $this->calendar('NL', 2031, '?year_type=CIVIL');
        self::assertSame(['AdventWeekday1Wednesday'], $calendar['days']['2031-12-03'] ?? []);
        self::assertNotContains('AdventWeekday1Wednesday', $calendar['suppressed']);
    }

    /** #1199: the notice that a memorial superseded a weekday is withdrawn when the weekday comes back. */
    public function testARestoredWeekdayIsNoLongerSaidToBeSuperseded(): void
    {
        $calendar = $this->calendar('NL', 2031, '?year_type=CIVIL');
        $weekday  = $calendar['events']['AdventWeekday1Wednesday']['name'] ?? null;
        self::assertIsString($weekday);
        self::assertNoMessageContains($calendar['messages'], strip_tags($weekday), 'Xaverius');
    }

    /** #1199: a celebration on a Sunday of Christmas time stays when its row is refused: the Sunday has nothing to give back. */
    public function testACelebrationOnASundayOfChristmasTimeStaysWhenItsSolemnityIsRefused(): void
    {
        $calendar = $this->calendar('NL', 2030, '?year_type=CIVIL');
        self::assertSame(['HolyFamily'], $calendar['days']['2030-12-29'] ?? []);
    }

    /** #1199: the weekday of Christmas time that a refused national Solemnity leaves empty in January comes back. */
    public function testTheDayLeftEmptyInJanuaryHasItsWeekday(): void
    {
        $calendar = $this->calendar('NL', 2030, '?year_type=CIVIL');
        self::assertArrayNotHasKey('StsBasilGreg', $calendar['events']);
        self::assertSame(['ChristmasWeekdayJan2'], $calendar['days']['2030-01-02'] ?? []);
        self::assertNotContains('ChristmasWeekdayJan2', $calendar['suppressed']);
    }

    /**
     * #1199: 27 December has no weekday of the Octave of Christmas in the Missal or the Lectionary, so the Feast of
     * St John stays on it when the nation's Solemnity of him cannot be added.
     */
    public function testAFeastOfTheOctaveOfChristmasStaysWhenItsSolemnityIsRefused(): void
    {
        $calendar = $this->calendar('NL', 2032);
        // 28 December 2031 is a Sunday, so the vigil Mass of the Holy Family is on the 27th too
        self::assertContains('StJohnEvangelist', $calendar['days']['2031-12-27'] ?? []);
        self::assertSame(LitGrade::FEAST->value, $calendar['events']['StJohnEvangelist']['grade'] ?? null);
    }

    /** #1155: a new national Feast on a Sunday in Ordinary Time is omitted that year. */
    public function testANationalFeastOnAnOrdinarySundayIsOmitted(): void
    {
        $calendar = $this->calendar('NL', 2023);

        self::assertSame(['OrdSunday14'], array_values(array_filter(
            $calendar['days']['2023-07-09'],
            static fn (string $key): bool => !str_ends_with($key, '_vigil')
        )));
        self::assertArrayNotHasKey('MartelarenGorcum', $calendar['events']);
        // The calendar of the Netherlands speaks Dutch: "is omitted in the year 2023, because it falls on the Sunday"
        self::assertSomeMessageContains($calendar['messages'], 'In het jaar 2023 vervalt de viering van', 'Gorcum', 'omdat die samenvalt met de zondag');
        // The calendar of the Netherlands speaks Dutch: a Feast that is omitted is not said to have been added
        self::assertNoMessageContains($calendar['messages'], 'Gorcum', 'is toegevoegd op', 'in het jaar 2023');
    }

    /** #1155: a patron that is a Feast is not reinstated on a Sunday in Ordinary Time. */
    public function testAPatronThatIsAFeastIsNotReinstatedOnAnOrdinarySunday(): void
    {
        $calendar = $this->calendar('IT', 2026);

        self::assertArrayNotHasKey('StFrancisAssisi', $calendar['events']);
        self::assertContains('OrdSunday27', $calendar['days']['2026-10-04']);
        // The calendar of Italy speaks Italian: "...it has not been reinstated"
        self::assertSomeMessageContains($calendar['messages'], 'Francesco', 'non è stata reintegrata');
    }

    /** #1174: an obligatory national memorial takes the day of the weekday, as in the General Roman Calendar. */
    public function testAnObligatoryNationalMemorialRemovesTheWeekday(): void
    {
        $calendar = $this->calendar('US', 2025);

        self::assertSame(['KateriTekakwitha'], $calendar['days']['2025-07-14']);
        self::assertArrayNotHasKey('OrdWeekday15Monday', $calendar['events']);
        // The Day of Prayer is created by a row, St Kateri comes from the Missal of the United States
        self::assertSame(['PrayerUnborn'], $calendar['days']['2025-01-22']);
    }

    /**
     * Thanksgiving Day is an optional memorial (USCCB Liturgical Calendar: "When the rank of the celebration is not
     * indicated, it is an Optional Memorial"): in 2023 the weekday and the optional memorials of 23 November stay
     * beside it.
     */
    public function testThanksgivingDayKeepsTheWeekdayAndTheOptionalMemorials(): void
    {
        $calendar = $this->calendar('US', 2023);

        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['ThanksgivingDay']['grade']);
        foreach (['ThanksgivingDay', 'OrdWeekday33Thursday', 'StClementIPope', 'StColumban', 'MiguelPro'] as $key) {
            self::assertContains($key, $calendar['days']['2023-11-23']);
        }
    }

    /**
     * #1174: a weekday of Advent before 17 December gives way to a national Feast. As in the General Roman Calendar,
     * where only a memorial takes the psalter week of the weekday (removeWeekdaysAdventOverridenByMemorials()), the
     * Feast does not take it: it has psalter week 0, like St Andrew, a Feast of the General Roman Calendar in Advent.
     */
    public function testANationalFeastInAdventTakesTheWeekdayButNotItsPsalterWeek(): void
    {
        $calendar = $this->calendar('CA', 2025);

        self::assertSame(['OurLadyOfGuadalupe'], $calendar['days']['2024-12-12']);
        // A celebration without a psalter week of its own is given 0, as the feasts of the General Roman Calendar are
        self::assertSame(0, $calendar['events']['OurLadyOfGuadalupe']['psalter_week']);
    }

    /** #1174: a national obligatory memorial on a weekday of Advent before 17 December takes its psalter week. */
    public function testANationalMemorialInAdventTakesTheWeekdayAndItsPsalterWeek(): void
    {
        // The First Sunday of Advent is 2 December 2029: 5 December is in its week
        $calendar = $this->calendar('NL', 2030);

        self::assertSame(['TestAdventMemorial'], $calendar['days']['2029-12-05']);
        self::assertSame(1, $calendar['events']['TestAdventMemorial']['psalter_week']);
    }

    /**
     * Lent: a Feast (Table of Liturgical Days, n. 8) precedes a weekday of Lent (n. 9), as the Chair of St Peter does in
     * the General Roman Calendar. St Casimir is a Feast in Poland, on 4 March: a Saturday of Lent in 2023, the Friday
     * after Ash Wednesday in 2022.
     */
    public function testANationalFeastRemovesTheWeekdayOfLent(): void
    {
        $calendar2023 = $this->calendar('PL', 2023);
        self::assertContains('StCasimir', $calendar2023['days']['2023-03-04']);
        self::assertSame(LitGrade::FEAST->value, $calendar2023['events']['StCasimir']['grade']);
        self::assertNotContains('LentWeekday1Saturday', $calendar2023['days']['2023-03-04']);

        $calendar2022 = $this->calendar('PL', 2022);
        self::assertContains('StCasimir', $calendar2022['days']['2022-03-04']);
        self::assertNotContains('FridayAfterAshWednesday', $calendar2022['days']['2022-03-04']);
    }

    /** @return array<string,array{string,int,string,string,list<string>}> */
    public static function obligatoryNationalMemorialsBesideOptionalMemorials(): array
    {
        return [
            'Croatia, St Leopold Mandić'       => ['HR', 2023, '2023-05-12', 'StLeopoldMandic', ['StsNereusAchilleus', 'StPancras']],
            'United States, the Day of Prayer' => ['US', 2023, '2023-01-23', 'PrayerUnborn', ['StVincentDeacon']],
        ];
    }

    /**
     * An obligatory national memorial suppresses the optional memorials of its day: only optional memorials allow
     * other optional memorials, and the weekday, beside them.
     *
     * @param list<string> $optionalMemorials
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('obligatoryNationalMemorialsBesideOptionalMemorials')]
    public function testAnObligatoryNationalMemorialSuppressesTheOptionalMemorials(string $nation, int $year, string $date, string $memorial, array $optionalMemorials): void
    {
        $calendar = $this->calendar($nation, $year);

        self::assertSame([$memorial], $calendar['days'][$date]);
        foreach ($optionalMemorials as $key) {
            self::assertContains($key, $calendar['suppressed']);
        }
    }

    /**
     * Remembrance Day is offered beside the celebration of the day (CCCB calendar): on 11 November it stands beside
     * St Martin of Tours, who stays an obligatory memorial, and is never refused.
     */
    public function testRemembranceDayStandsBesideStMartinOfTours(): void
    {
        $calendar = $this->calendar('CA', 2025);

        self::assertContains('RemembranceDay', $calendar['days']['2025-11-11']);
        self::assertContains('StMartinTours', $calendar['days']['2025-11-11']);
        self::assertSame(LitGrade::MEMORIAL->value, $calendar['events']['StMartinTours']['grade']);
        self::assertNoMessageContains($calendar['messages'], 'Remembrance Day', 'was not added');
    }

    /**
     * On a Sunday (11 November 2029) Remembrance Day stands beside the Sunday with its own readings, and has no Vigil
     * Mass: only a Solemnity kept where it applies has one. The Sunday keeps its readings and its Vigil Mass.
     */
    public function testRemembranceDayOnASundayHasNoVigilMass(): void
    {
        $calendar = $this->calendar('CA', 2029);

        self::assertContains('RemembranceDay', $calendar['days']['2029-11-11']);
        self::assertContains('OrdSunday32', $calendar['days']['2029-11-11']);
        self::assertArrayNotHasKey('RemembranceDay_vigil', $calendar['events']);
        self::assertArrayHasKey('readings', $calendar['events']['RemembranceDay']);
        self::assertArrayHasKey('OrdSunday32_vigil', $calendar['events']);
    }

    /** #1174: the weekday stays beside a national optional memorial. */
    public function testTheWeekdayStaysBesideANationalOptionalMemorial(): void
    {
        $calendar = $this->calendar('CA', 2025);

        self::assertContains('BlDinaBelanger', $calendar['days']['2025-09-04']);
        self::assertContains('OrdWeekday22Thursday', $calendar['days']['2025-09-04']);
    }

    /** Review Focus 1: a Solemnity kept only where it applies takes nothing from an Ordinary Sunday. */
    public function testAFlaggedSolemnityOnAnOrdinarySundayLeavesTheSunday(): void
    {
        $calendar = $this->calendar('FR', 2025);

        self::assertContains('OrdSunday30', $calendar['days']['2025-10-26']);
        self::assertContains('DedicationUnknown', $calendar['days']['2025-10-26']);
    }

    /** Review Focus 2, #1168: a memorial impeded by a national Feast that a later row lowers is there at the end. */
    public function testAMemorialComesBackWhenALaterRowLowersTheFeast(): void
    {
        $calendar = $this->calendar('NL', 2025);

        self::assertContains('MartelarenGorcum', $calendar['days']['2025-07-09']);
        self::assertSame(LitGrade::MEMORIAL_OPT->value, $calendar['events']['MartelarenGorcum']['grade']);
        // Lowered to an optional memorial, it stands beside the other optional memorial and the weekday; an obligatory
        // memorial would suppress both
        self::assertContains('StAugustineZhaoRong', $calendar['days']['2025-07-09']);
        self::assertContains('OrdWeekday14Wednesday', $calendar['days']['2025-07-09']);
    }

    /** Review Focus 2, #1168: a memorial impeded by a national Feast that a later row moves away is there at the end. */
    public function testAMemorialComesBackWhenALaterRowMovesTheFeast(): void
    {
        $calendar = $this->calendar('NL', 2026);

        self::assertSame(['MartelarenGorcum'], $calendar['days']['2026-07-08']);
        self::assertContains('StAugustineZhaoRong', $calendar['days']['2026-07-09']);
        self::assertNotContains('MartelarenGorcum', $calendar['days']['2026-07-09']);
    }

    /** Review Focus 3: a privileged weekday of Advent stays beside a national memorial, reduced to a commemoration. */
    public function testAPrivilegedWeekdayStaysBesideANationalMemorial(): void
    {
        $calendar = $this->calendar('NL', 2025);

        self::assertContains('StPeterCanisius', $calendar['days']['2024-12-21']);
        self::assertSame(LitGrade::COMMEMORATION->value, $calendar['events']['StPeterCanisius']['grade']);
        self::assertContains('AdventWeekdayDec21', $calendar['days']['2024-12-21']);
    }

    /** #1155: "has been added" is said only of a celebration that is in the calendar. */
    public function testAFeastRefusedForACoincidenceIsNotSaidToHaveBeenAdded(): void
    {
        $calendar = $this->calendar('NL', 2027);

        self::assertSame(['MartelarenGorcum'], $calendar['days']['2027-07-08']);
        // The calendar of the Netherlands speaks Dutch: "has been added on" / "was not added to the calendar"
        $added = array_filter(
            $calendar['messages'],
            static fn (string $message): bool => str_contains($message, 'Brandsma') && str_contains($message, 'is toegevoegd op') && str_contains($message, '2027')
        );
        // The row that moves Titus Brandsma to 8 July cannot be applied, and his memorial of 27 July is not kept either
        // (#1199): no message says he has been added
        self::assertSame([], array_values($added));
        self::assertArrayNotHasKey('Brandsma', $calendar['events']);
        self::assertSomeMessageContains($calendar['messages'], 'Brandsma', 'is niet toegevoegd aan de kalender op 8 juli');
        // A row that cannot be applied this year is not applied (#1303)
        self::assertSame(MessageKind::NOT_APPLIED->value, MessageTexts::kindOf($calendar['raw'], 'Brandsma', 'is niet toegevoegd aan de kalender op 8 juli'));
        self::assertSomeMessageContains($calendar['messages'], 'Brandsma', '27 juli', '8 juli');
    }

    /** Rule 2 (#1155): a national Solemnity on a Sunday in Ordinary Time replaces the Sunday. */
    public function testANationalSolemnityReplacesAnOrdinarySunday(): void
    {
        // 7 November 2027, St Willibrord, is the 32nd Sunday in Ordinary Time
        $calendar = $this->calendar('NL', 2027);

        self::assertSame(['Willibrord'], array_values(array_filter(
            $calendar['days']['2027-11-07'],
            static fn (string $key): bool => !str_ends_with($key, '_vigil')
        )));
        self::assertSame(LitGrade::SOLEMNITY->value, $calendar['events']['Willibrord']['grade']);
        self::assertArrayNotHasKey('OrdSunday32', $calendar['events']);
        self::assertContains('OrdSunday32', $calendar['suppressed']);
        // The calendar of the Netherlands speaks Dutch: "the Sunday … is replaced by the Solemnity … in the year 2027"
        self::assertSomeMessageContains($calendar['messages'], 'In het jaar 2027 wordt de zondag', 'vervangen door', 'Willibrord');
    }

    /** Rule 2 (#1155): a national Solemnity on a Feast of the Lord of the General Roman Calendar replaces it. */
    public function testANationalSolemnityReplacesAFeastOfTheLord(): void
    {
        // 9 November 2028, the Dedication of the Lateran Basilica, is a Thursday
        $calendar = $this->calendar('NL', 2028);

        self::assertSame(['Verkondigers'], array_values(array_filter(
            $calendar['days']['2028-11-09'],
            static fn (string $key): bool => !str_ends_with($key, '_vigil')
        )));
        self::assertSame(LitGrade::SOLEMNITY->value, $calendar['events']['Verkondigers']['grade']);
        self::assertArrayNotHasKey('DedicationLateran', $calendar['events']);
        self::assertContains('DedicationLateran', $calendar['suppressed']);
        // The calendar of the Netherlands speaks Dutch: "is superseded by the Solemnity ..."
        $name = $calendar['events']['Verkondigers']['name'];
        self::assertIsString($name);
        self::assertSomeMessageContains($calendar['messages'], 'vervangen door', $name, '2028');
    }

    /**
     * Ruling 1: a row that only renames a Feast of the Lord of the General Roman Calendar does not make it proper, so a
     * national Feast on its day is still omitted. 6 August 2029, the Transfiguration, is a Monday.
     */
    public function testARenamedFeastOfTheLordStillOmitsANationalFeast(): void
    {
        $calendar = $this->calendar('NL', 2029);

        self::assertSame(['Transfiguration'], $calendar['days']['2029-08-06']);
        self::assertSame('Gedaanteverandering van de Heer (test)', $calendar['events']['Transfiguration']['name']);
        self::assertArrayNotHasKey('TestFeastAug6', $calendar['events']);
        self::assertContains('TestFeastAug6', $calendar['suppressed']);
    }

    /**
     * Rule 3: a national Feast suppresses the memorials of its day. No memorial can stand on a Sunday or on a Feast of
     * the Lord, so this is shown on a weekday: 9 July 2024, the Martyrs of Gorcum and St Augustine Zhao Rong.
     */
    public function testANationalFeastSuppressesTheMemorialsOfItsDay(): void
    {
        $calendar = $this->calendar('NL', 2024);

        self::assertSame(['MartelarenGorcum'], $calendar['days']['2024-07-09']);
        self::assertContains('StAugustineZhaoRong', $calendar['suppressed']);
        self::assertSomeMessageContains($calendar['messages'], 'In het jaar 2024', 'Augustinus Zhao Rong', 'Martelaren van Gorcum');
    }
}
