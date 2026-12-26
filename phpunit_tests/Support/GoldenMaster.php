<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use LiturgicalCalendar\Api\Enum\Rite;

/**
 * Shared helpers for the Roman-calendar golden-master regression suite.
 * The MATRIX straddles the missal-edition year gates (years on either
 * side of 2002 and 2008, though missal edition affects the sanctorale,
 * not the temporale this gate primarily protects), covers the two
 * national editions used by existing calendars, a diocesan overlay, and
 * the LITURGICAL year type — both implicitly (the API default) and via
 * the explicit `year_type=LITURGICAL` query parameter — which drives the
 * double-year clone/merge pass. There is no CIVIL-year case in this
 * matrix.
 *
 * `CalendarParams::initParamsFromRequestPath()` reads path segments from
 * the handler's constructor argument, not from the request URI — so each
 * case carries both the `uri` (for query-string parsing, e.g. `year_type`)
 * and the explicit `pathParams` that must be passed to
 * `new CalendarHandler($pathParams, $rite)` (the optional `rite` defaults to Rite::ROMAN), mirroring
 * `CalendarHandlerTest::makeHandler()`.
 */
final class GoldenMaster
{
    /**
     * @var list<array{
     *     label: string,
     *     method: string,
     *     uri: string,
     *     headers: array<string,string>,
     *     pathParams: array<int,string>,
     *     rite?: Rite
     * }>
     */
    public const MATRIX = [
        [
            'label'      => 'general-1997',
            'method'     => 'GET',
            'uri'        => '/calendar/1997',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['1997'],
        ],
        [
            'label'      => 'general-2001',
            'method'     => 'GET',
            'uri'        => '/calendar/2001',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['2001'],
        ],
        [
            'label'      => 'general-2005',
            'method'     => 'GET',
            'uri'        => '/calendar/2005',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['2005'],
        ],
        [
            'label'      => 'general-2020',
            'method'     => 'GET',
            'uri'        => '/calendar/2020',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['2020'],
        ],
        [
            'label'      => 'general-2024',
            'method'     => 'GET',
            'uri'        => '/calendar/2024',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['2024'],
        ],
        [
            'label'      => 'general-2025-litur',
            'method'     => 'GET',
            'uri'        => '/calendar/2025?year_type=LITURGICAL',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['2025'],
        ],
        [
            'label'      => 'nation-US-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/US/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'US', '2023'],
        ],
        [
            'label'      => 'nation-IT-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/IT/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'IT', '2023'],
        ],
        [
            'label'      => 'diocese-romamo-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/romamo_it/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'romamo_it', '2023'],
        ],
        // The 1983 Italian Missal's names before Advent 2020, the current ones from then (#1262)
        [
            'label'      => 'nation-IT-2019',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/IT/2019',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'IT', '2019'],
        ],
        [
            'label'      => 'nation-IT-2021-litur',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/IT/2021?year_type=LITURGICAL',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'IT', '2021'],
        ],
        [
            'label'      => 'diocese-romamo-2019',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/romamo_it/2019',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'romamo_it', '2019'],
        ],
        [
            'label'      => 'nation-CA-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/CA/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'CA', '2025'],
        ],
        [
            'label'      => 'nation-FR-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/FR/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'FR', '2025'],
        ],
        [
            'label'      => 'nation-HR-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/HR/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'HR', '2025'],
        ],
        [
            'label'      => 'nation-IT-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/IT/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'IT', '2025'],
        ],
        [
            'label'      => 'nation-NL-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/NL/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'NL', '2025'],
        ],
        [
            'label'      => 'nation-PL-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/PL/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'PL', '2025'],
        ],
        [
            'label'      => 'nation-US-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/US/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'US', '2025'],
        ],
        [
            'label'      => 'nation-VA-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/VA/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'VA', '2025'],
        ],
        [
            'label'      => 'nation-CA-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/CA/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'CA', '2023'],
        ],
        [
            'label'      => 'nation-FR-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/FR/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'FR', '2023'],
        ],
        [
            'label'      => 'nation-HR-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/HR/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'HR', '2023'],
        ],
        [
            'label'      => 'nation-NL-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/NL/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'NL', '2023'],
        ],
        [
            'label'      => 'nation-PL-2023',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/PL/2023',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'PL', '2023'],
        ],
        [
            'label'      => 'nation-FR-2026-litur',
            'method'     => 'GET',
            'uri'        => '/calendar/nation/FR/2026?year_type=LITURGICAL',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['nation', 'FR', '2026'],
        ],
        [
            'label'      => 'diocese-agrige-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/agrige_it/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'agrige_it', '2025'],
        ],
        [
            'label'      => 'diocese-socaap-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/socaap_it/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'socaap_it', '2025'],
        ],
        [
            'label'      => 'diocese-grolee-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/grolee_nl/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'grolee_nl', '2025'],
        ],
        [
            'label'      => 'diocese-haaams-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/haaams_nl/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'haaams_nl', '2025'],
        ],
        [
            'label'      => 'diocese-rotter-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/rotter_nl/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'rotter_nl', '2025'],
        ],
        [
            'label'      => 'diocese-sherto-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/sherto_nl/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'sherto_nl', '2025'],
        ],
        [
            'label'      => 'diocese-utrech-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/utrech_nl/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'utrech_nl', '2025'],
        ],
        [
            'label'      => 'diocese-roermo-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/roermo_nl/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'roermo_nl', '2025'],
        ],
        [
            'label'      => 'diocese-bredad-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/bredad_nl/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'bredad_nl', '2025'],
        ],
        [
            'label'      => 'diocese-boston-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/boston_us/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'boston_us', '2025'],
        ],
        [
            'label'      => 'diocese-charlo-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/diocese/charlo_ca/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'charlo_ca', '2025'],
        ],
        [
            'label'      => 'group-it-lazio-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/group/it-lazio/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['group', 'it-lazio', '2025'],
        ],
        [
            'label'      => 'ambrosian-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/ambrosian/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['2025'],
            'rite'       => Rite::AMBROSIAN,
        ],
        [
            'label'      => 'ambrosian-2025-litur',
            'method'     => 'GET',
            'uri'        => '/calendar/ambrosian/2025?year_type=LITURGICAL',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['2025'],
            'rite'       => Rite::AMBROSIAN,
        ],
        [
            'label'      => 'diocese-milano-ambrosian-2025',
            'method'     => 'GET',
            'uri'        => '/calendar/ambrosian/diocese/milano_it/2025',
            'headers'    => ['Accept' => 'application/json'],
            'pathParams' => ['diocese', 'milano_it', '2025'],
            'rite'       => Rite::AMBROSIAN,
        ],
    ];

    /**
     * Strip fields that vary between otherwise-identical runs (timestamps,
     * the running API version, the echoed request headers, each event's
     * process-lifetime `event_idx` — a static counter in
     * {@see \LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent} that
     * increments across every calendar computed in the same PHP process, so
     * its value depends on test execution order, not on calendar content —
     * and each event's `readings`) so only deterministic calendar content
     * remains.
     *
     * `readings` is excluded because it derives from
     * `LiturgicalEventCollection::$lectionary`, a STATIC property that
     * accumulates across handler invocations within one PHP process: a
     * weekday event's `readings` come out empty when this generator runs in
     * isolation but populated when it runs after another test that already
     * loaded the lectionary. That makes `readings` order-dependent, not
     * calendar-dependent. The temporale/rite refactor this gate protects
     * never touches reading-lookup logic, so dropping `readings` from the
     * comparison keeps the gate deterministic without weakening its actual
     * purpose. The gate still covers `event_key`, `date`, `grade`, `color`,
     * `liturgical_season`, `psalter_week`, the precedence buckets in
     * `metadata`, and, for English calendars, `messages`.
     *
     * `messages` is dropped for every calendar whose locale is not English.
     * Their wording comes from the Weblate catalogues, so each translation
     * update changed it and broke the gate without any change in calendar
     * content. The English calendars keep it: their messages are the source
     * strings, which only a code change can alter, so they still catch a
     * message that appears, disappears or changes in the logic.
     *
     * @param array<string,mixed> $decoded
     * @return array<string,mixed>
     */
    public static function normalize(array $decoded): array
    {
        $settings = $decoded['settings'] ?? null;
        $locale   = is_array($settings) ? ( $settings['locale'] ?? null ) : null;
        if (!is_string($locale) || !str_starts_with(strtolower($locale), 'en')) {
            unset($decoded['messages']);
        }

        unset(
            $decoded['metadata']['date_time'],
            $decoded['metadata']['request_headers'],
            $decoded['metadata']['version'],
            $decoded['metadata']['timestamp']
        );
        unset($decoded['settings']['timestamp']);

        if (isset($decoded['litcal']) && is_array($decoded['litcal'])) {
            foreach ($decoded['litcal'] as &$event) {
                if (is_array($event)) {
                    unset($event['event_idx'], $event['readings']);
                }
            }
            unset($event);
        }

        return $decoded;
    }

    public static function fixturePath(string $label): string
    {
        return __DIR__ . '/../fixtures/golden-master/' . $label . '.json';
    }
}
