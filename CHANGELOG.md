# CHANGELOG

<!--
## [v6.0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v6.0) (unreleased)

* the United States has two earlier editions (#1331): the 1974 _Sacramentary_ (`US_1974`), in force from 4 February
  1974, and its 1985 revision (`US_1985`), from 1 March 1985 until the 2011 Missal on 27 November 2011. Their US proper
  (Seton, Neumann, Isidore, Independence Day, Peter Claver, Cabrini and Our Lady of Guadalupe, and from 1985 Bessette,
  Kateri Tekakwitha and Durocher) now appears in US calendars from 1974, where it was missing before 2011. A sanctorale
  row may give an `until_year` (exclusive). The US moves of St Paul of the Cross to 20 October and of St Camillus to
  18 July apply from 2012, not 1970: both Sacramentaries keep them on 19 October and 14 July.
* add the national calendars of Botswana (`BW`, `en_BW`) and Eswatini (`SZ`, `en_SZ`) (#1271). They share the proper calendar of the
  Southern African Catholic Bishops' Conference with South Africa (`ZA`) through a new wider region, `southern-africa`, which now holds
  it, and keep the Ascension on Thursday, as a holy day of obligation (SACBC Ordo 2026-2027, pp. 280-284). A locale glibc does not
  install, such as `en_SZ`, falls back to its language's likely region (`en_US`) for the system locale, and is still reported as asked.
  A wider region's rows may now also be `setProperty` grade and `moveEvent` rows, and its `createNew` and `makePatron` rows need no `url`
* each Roman Missal edition applies from the day its decree puts it in force, not from 1 January of its year (#1325), and
  each of its celebrations applies when its own date is in force: the Latin 2002 edition from 22 June 2000 (Corpus Christi),
  the 2008 reprint from 1 November 2008, the US 2011 edition from 27 November 2011, the Italian 1983 edition from
  27 November 1983 until 22 June 2000, and the Italian 2020 edition from 4 April 2021. Other editions still start on 1 January.
  St Jane Frances de Chantal moves to 12 August from 2000, and in the United States St Elizabeth of Portugal moves to
  5 July from 2012, the first full year of the 2011 edition, which moves her. The messages about celebrations an edition
  added or that are superseded give that day ("since June 22, 2000") instead of a year, and `/missals` gives `in_force_from` and, for an edition no longer in force,
  `in_force_until` (`Y-m-d`) for the Roman editions
* Italian national and diocesan calendars dated before Easter 2021 (4 April, when the 2020 Italian Missal became obligatory) give the saints the names of the
  1983 Italian Missal where they differ from today's wording (#1262), from `missal_editions/<EDITION>/name_overrides/` files kept outside Weblate.
  The names of the IT_1983 proper (1983-2001) are corrected to the Missal's wording. See `docs/missal-editions.md`
* calendar events may carry curator `notes` (#1270): where the API departs from the national Missal edition in use, what
  it follows instead, in JSON, YAML, XML (`<Notes>`, in `LiturgicalCalendar.xsd`) and ICS. The first is on St Paul Miki in
  Italy from Easter 2021
* **breaking (when switched on):** `REQUIRE_API_KEY` (default off) requires a key on data requests. A request without
  one, or with a key that is unknown, revoked or expired, or a client key sent from outside a web page, gets `401` as
  `application/problem+json`, readable from any page. Calendar subscriptions (ICS), `GET` and `HEAD` on `/schemas` without a key
  (a keyless `POST /schemas` is refused), signed-in writes and preflights stay open, and a key that cannot be checked because
  the database is down is served (a malformed client key, or a `test` client key in production, is still refused). Refused
  requests use up no rate limit and are not counted. Switched on without a database configured, data requests and
  `GET /health` get `503`. While it is off, `API_KEY_REQUIRED_FROM` (`YYYY-MM-DD`) adds `Deprecation` and `Sunset` headers with that date to
  the answers it would refuse (including a `429` from the rate limit), and `DEVELOPER_DASHBOARD_URL` is quoted in the refusals.
  `GET /health` reports both settings in `api_keys.required` and `api_keys.required_from` (`misconfigured` for a value it
  cannot read). The deploy workflow now checks `/health` instead of `/calendars`, and prints its `api_keys` block
* **breaking:** each entry of a `/calendar` response's `messages` is now an object `{text, kind, date?, event_keys}` instead of a string (in XML, a
  `Message` element with `kind` and `date` attributes and `Text` and `EventKeys` children). `kind` is one of `added`, `moved`, `suppressed`,
  `reinstated`, `coinciding`, `grade_changed`, `renamed`, `not_applied`, `settings`, `data_issue`, `info`; `event_keys` names the celebrations the
  message is about. Three log messages about missals and sanctorale files are gone ("Did not find any Missals for region", "Found Missals for
  region" and "Found a sanctorale data file for"), and an Ambrosian liturgical year now drops the dated messages outside it, as a Roman one does
* a national `moveEvent` row may give the key of the celebration it makes room for in `metadata.makes_room_for` (#1312), and the messages
  about the move name it in `event_keys`, after the celebration moved. Every existing row that makes room for a single celebration has it, and
  the Canadian and French rows' `reason` is now that celebration's name as the national calendar prints it (the Canadian feast of the martyrs,
  printed in capitals, in title case), not a sentence
* the co-patrons of Europe are feasts from the years the Congregation's circular letters give (#1282): Sts Cyril and
  Methodius from 1981, not 1980 (Prot. CD 199/81), and St Bridget and St Catherine of Siena from 2000, not 1999
  (Prot. N. 2350/99/L). St Teresa Benedicta of the Cross (Edith Stein) is added to the calendars of Europe from 2000 by
  the same letter, no longer in 1999. Italy keeps St Catherine, and Rome St Bridget, with its own grade until then
* the Korean, Philippine and Vietnamese martyrs are kept from the years of the decrees that inserted them into the General
  Roman Calendar (#1306): Sts Andrew Kim Taegon, Paul Chong Hasang and companions on 20 September from 1985 (Prot. N.
  570/85), Sts Lawrence Ruiz and companions on 28 September from 1988 (Prot. N. 1215/87), Sts Andrew Dung-Lac and
  companions on 24 November from 1989 (Prot. N. CD 154/89). Until 1999 the decrees add them, from 2000 the Missal does, the
  2002 edition being in force from 22 June 2000 (#1325); Italy's 1983 Missal no longer adds them from 1983. A decree that creates a celebration may give an `until_year`
  (which `/decrees` returns, and a write rejects with 400 unless it is later than `since_year`), a row of a national
  Missal a `since_year`, and a decree may now add an obligatory memorial on a fixed day
* the obligatory memorials of a wider region, a nation or a diocese that coincide are reduced to optional memorials once,
  after all its rows, whatever their order (#1304). A memorial a row creates on the day of another is no longer reduced
  at once, so a later row that moves it away or lowers the other leaves it obligatory; its message gives the grade of the
  row ("Memorial"), and the message about the two reduced follows the layer's other messages, as in Croatia's calendar for
  Bl. Aloysius Stepinac and Poland's for St Hedwig the Queen and St Florian. An optional memorial created on a day, or a
  celebration moved to a day, whose memorials are reduced in this way, or lowered by a later row or layer, is added there
  instead of refused, on the day it asked for, unless a later row acts on the same celebration; an obligatory memorial
  moved there is reduced with them. A refused row is no longer applied again after a later row on the same celebration,
  and a row moving a celebration to the day it already has leaves it there
* **breaking:** `/events/ambrosian/diocese/{diocese_id}` lists the diocese's own celebrations under their bare keys and with their printed
  names, as `/calendar/ambrosian/diocese/{diocese_id}` gives them (#1313): `SanDanieleComboni`, "S. Daniele Comboni, vescovo", no longer
  `milano_it_SanDanieleComboni`, "[ Arcidiocesi di Milano ] S. Daniele Comboni, vescovo". Roman dioceses are unchanged
* **behaviour change:** `GET /health` now has its own per-IP allowance, `HEALTH_RATE_LIMIT` (default 600 requests an hour), independent of
  `UNAUTHENTICATED_RATE_LIMIT`: monitors can no longer use up the anonymous allowance, nor be refused by it. Before, `/health` shared the
  anonymous allowance (10 an hour by default), which also bounded the database and outbox work each `/health` request does. A deployment that
  relied on a low `UNAUTHENTICATED_RATE_LIMIT` for that bound should set `HEALTH_RATE_LIMIT` lower, or limit `/health` upstream
* add `GET /statistics` (usage totals open to anyone holding a key: applications, websites, monthly requests; no names, `503` without a database) and
  `GET /admin/statistics?days=` (administrators: requests per application, per client-key component and per route)
* **breaking:** a developer may set a key's `rate_limit` at most to `API_KEY_DEFAULT_RATE_LIMIT`; a larger value is refused with `400` "rate_limit may be at
  most …". `API_KEY_DEFAULT_RATE_LIMIT` is a ceiling a deployment may raise (default 100, see below)
* calendar answers (`200` and `304`, JSON, YAML, XML and ICS, both freshly calculated and from the server cache) now carry
  `Cache-Control: private, max-age=86400`, so browsers reuse a calendar for a day and then revalidate with the existing `ETag`. It is `private` because
  `metadata.request_headers` echoes `Origin` and `X-Requested-With`, so those answers now also `Vary` on both.
  A request without a `year` is fresh only until the next 1 January. Error responses carry no `Cache-Control`
* **behaviour change:** `API_KEY_DEFAULT_RATE_LIMIT` (a project key's default hourly limit, and the most a developer may choose) defaults to 100 requests an
  hour, in code, `.env.example` and the docs. Servers and scripts should cache their results; administrators raise an individual key with
  `PATCH /admin/api-keys/{id}`
* **behaviour change:** the default per-website ceiling for client keys, `CLIENT_KEY_PER_SITE_LIMIT`, is now 5000 requests an hour (it was 20000).
  Websites should rely on browser caching (calendar answers now carry `Cache-Control: private, max-age=86400`), and 5000 still leaves room for
  busy sites; a deployment can set the variable higher
* add `PATCH /admin/api-keys/{id}` (body `{"rate_limit": n}`, administrators only, up to 2147483647) to raise a key above the developer cap; the change is
  audited with the old and new limits
* **breaking:** rotating an API key that is revoked (already rotated, say) or expired now gets `409`; it used to issue another active key.
  `PATCH /admin/api-keys/{id}` on such a key also gets `409`: its limit governs nothing, and a rotated key's successor holds the limit
* a rotated key's successor records it in the new `api_keys.rotated_from` (migration `Version20261217130000`). Each entry of `keys` on
  `GET /admin/applications/{uuid}` now also has `active` (not revoked, not expired) and `rotated_from`, and the owner's key lists have
  `rotated_from`; the `409` for a revoked or expired key names the successor as the active key whose `rotated_from` is its id
* with `REQUIRE_API_KEY` on, a request whose project key is refused no longer registers the website of a client key it also carries, so a
  refused request uses none of that client key's registration allowance
* `GET /admin/applications/{uuid}` now lists the application's `keys` (`id`, `key_prefix`, `name`, `rate_limit_per_hour`, `active`, `rotated_from`)
* `scripts/mint-client-key.php --key=litclient_...` registers an existing client key in another database instead of minting one, and the script now rejects
  unknown arguments and options given without `=value`. `GET /health` answers `503` when `REQUIRE_API_KEY` has an unrecognised value
* `scripts/mint-official-key.php --key=litcal_...` registers an existing project key under the official application instead of minting one (never printed
  back), and both mint scripts take `--if-absent` with `--key`, so a setup can run them on every start: it exits 0, changing
  nothing, only when the key is already registered and usable (active, not revoked, not expired) and is the one meant (under the official application; for a client
  key, for the same `--component`, a different version being noted but accepted). Otherwise it exits 1 saying why (revoked or expired, another application, another
  component). `mint-official-key.php` now also rejects unknown arguments and options given without `=value`
* **breaking:** remove the `api_key` query parameter. It put secret keys in addresses and logs; send the key in the
  `X-Api-Key` header. A request that still carries the parameter is treated as having no key. The API also no longer
  writes an `audit_log` row for each request made with a secret key.
* say whether a request's key is good: the key middlewares now record `valid`, `invalid`, `unverifiable` (the database
  could not be asked) or `none` on the request. A client key is now accepted only from a browser: `Origin` decides, and
  without one the `Sec-Fetch-*` headers do (`same-origin` is the API's own site, `navigate` is a link followed), with
  `Referer` for browsers that send none. When a key's hourly cap for new websites is reached, or a website cannot be
  recorded, the request is served under the key with no website recorded rather than anonymously.
* count answered requests per day, caller kind, credential and route in `usage_daily`, with no IP address. A new hourly
  `api-request-audit-purge` job deletes any `api_request` rows in `audit_log`, so rows written during a rollback are
  removed automatically after a forward deploy. While the database is down, websites cached as blocked in Redis are
  still refused.
-->

<!--
## [v5.8](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.8) (unreleased)

* implement `filter` parameter for limited sets of calendar events, see issue [#43](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/43)
* add an opt-in source-data change request queue: with `SOURCEDATA_CHANGE_REQUESTS` enabled (and Postgres
  and OpenFGA configured), `PUT`/`PATCH`/`POST`/`DELETE` requests under `/data`, `/decrees` and `/tests`
  from a caller who does not administer the resource are recorded as a reviewable change request instead
  of being written to disk; a resource admin approves or rejects the batch via the new
  `/admin/change-requests` endpoints, and the submitter can list and withdraw their own via the new
  `/auth/change-requests` endpoints. Every write response now carries a `disposition` field
  (`applied`/`submitted`/`approved`) so a client can tell which happened. Deployments that do not set the
  flag are unaffected: every write still goes straight to disk, and every response body is unchanged apart
  from the added `disposition: "applied"` — except `DELETE /tests/{rite}/{test_name}`, which now returns
  `200` with that body instead of `204 No Content`, in disk mode too. Phase 1 stops at approval — nothing
  is published to GitHub yet, see `docs/ops/change-request-runbook.md`.
* add the source-data change request publisher (phase 2): once a GitHub App is registered and configured,
  a cron-driven runner turns each approved batch into a single commit on a per-resource branch plus a
  rolling pull request, preserving the submitting editor as the commit author while the App is the
  committer. `GET /health`'s new `source_data_publisher` block reports whether the publisher is actually
  configured. Deployments that do not configure the GitHub App are unaffected: approved batches continue
  to accumulate unpublished exactly as in phase 1. Known limitation: deleting a calendar or test through a
  change request does not yet purge its OpenFGA authorization tuples — that purge is deferred to phase 3,
  merge detection — see `docs/ops/change-request-runbook.md`. A batch that fails to publish is retried on
  the next tick and, after five consecutive failed attempts, parked: no longer attempted, so one
  unpublishable batch cannot block every other editor's approved work. Parked batches are reported by
  `GET /health`'s `source_data_publisher` block (`parked_batches`) and by each run's summary line, and are
  retried by clearing `publish_attempts` — see the runbook's "Parked batches".
* add source-data merge detection (phase 3): a new `scripts/poll-sourcedata-merges.php` cron job polls the
  rolling pull requests phase 2 opens and records whether each carried batch merged, closed unmerged, or
  merged without a batch that shared its pull request number (a review that landed concurrently with a
  publish — containment is verified with the GitHub compare API rather than assumed, and an unverified
  batch is republished under a fresh pull request rather than marked merged, so its content is never lost
  silently). This closes the phase 2 known limitation: a merged batch that deleted a calendar or test
  definition now has its OpenFGA editor/viewer tuples purged automatically, keyed on
  `metadata.deletes_resource` (never `operation = 'delete'`, which also fires for an ordinary locale
  removal on a calendar that still exists) and requiring every row of the batch to agree, or nothing is
  purged; `admin` tuples deliberately survive so a recreated resource id keeps its owner. **`GET
  /auth/notifications`'s `items` is now a discriminated list:** alongside the existing
  `access_request_reviewed` items it now also carries `change_request_published` items (a submitter's own
  batch merged or closed on GitHub), and the two shapes share only `type` and `unread` — clients must
  switch on `type` before reading any other key. **The OpenAPI schema formerly named
  `UserNotification` is renamed `AccessRequestNotification`**, alongside the new `ChangeRequestNotification`
  schema for the second shape — a codegen-breaking change for any client generated from `openapi.json`
  under the old schema name. Publishing can additionally be driven by an optional
  Redis stream (`REDIS_SOURCEDATA_PUBLISH_STREAM`/`_GROUP`/`_CONSUMER`) via the new
  `bin/publish-sourcedata-consumer`, which wakes on an approved batch and polls merges on its idle tick;
  this is a latency accelerator only — a deployment with no Redis configured still publishes and detects
  merges correctly, just on the next cron tick rather than in under a second. `GET /health`'s
  `source_data_publisher` block gains two keys, `open_batches` and `oldest_open_age_seconds`, warning once
  the oldest open pull request has waited 30 days — a signal an operator should read as either a slow
  reviewer or a stopped poller, since an undetected merge is indistinguishable from an unreviewed one from
  this side. See `docs/ops/change-request-runbook.md`'s "Merge detection (phase 3)" section for the full
  operator playbook.
* **notify a change request's submitter on the review decision, not only on publication**, see issue
  [#925](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/925). Phase 3 announced a batch
  only once it settled on GitHub, so an approval arrived late and a **rejection arrived never**: a rejected
  batch is never published, so no notification was generated at all, and the only way an editor learned their
  work was refused was to notice a status change on `GET /auth/change-requests`. `GET /auth/notifications`
  now carries a third item shape, `change_request_reviewed`, whose `review_status` (`approved`/`rejected`)
  and `rejected_reason` let a client tell the two outcomes apart without a second request. It is additive:
  the `items` list was already a discriminated union and clients were already required to switch on `type`.
  One item per batch, keyed on a new `sourcedata_change_requests.review_decision` column that records the
  outcome AS DECIDED — deliberately not `review_status`, which merge detection rewrites to `rejected` when a
  published batch's pull request closes unmerged, on a batch a human approved. A decision an editor made on
  their own batch (the auto-approval a resource admin's own write receives inline) produces no notification:
  the write response already answered `disposition: "approved"`. Historical decisions are backfilled, so they
  become visible the first time a user opens their inbox.
* **document the `data` key the `/data/*` write responses have always emitted**, see issue
  [#933](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/933). All fourteen `PUT`/`PATCH`
  response schemas were `additionalProperties: false` and declared only `success`, `disposition` and
  `change_request`, while `RegionalDataHandler` also sets `data` — so a strict response validator rejected a
  response the API is designed to return, and a client generated from the spec did not know the key existed.
  No behaviour changes: `data` is documented rather than removed, because removing it is a contract change
  the frontend must land first. The documentation states the trap explicitly — `data` is set from the raw
  payload **unconditionally**, in both write modes, so under a `submitted` or `approved` disposition nothing
  was written and it is the *proposed* payload rather than a stored resource. Clients must branch on
  `disposition` before trusting it. A new test drives the real handler and validates its response against the
  documented schema, so the two cannot drift again.
* **`PATCH` on the seven `/data/*` calendar routes now answers `200 OK` instead of `201 Created`**, see
  issue [#913](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/913). The affected
  routes are `/data/nation/{key}`, `/data/roman/nation/{key}`, `/data/diocese/{key}`,
  `/data/roman/diocese/{key}`, `/data/ambrosian/diocese/{key}`, `/data/widerregion/{key}` and
  `/data/roman/widerregion/{key}`. `PATCH` updates an existing calendar, and the `201` was returned
  unconditionally and without a `Location` header, so it never carried the "a resource was created"
  meaning that would justify it; every other `PATCH` in the API already answered `200`. `PUT` is
  unchanged and still answers `201 Created` on creation. The response body is identical in both cases,
  so a client that checks for any `2xx` (or reads `disposition`) needs no change — but a third-party
  client that compares the status to the literal `201` must be updated. `openapi.json` is updated to
  match.
* define the officially supported locales as a curated resource, `jsondata/supportedLocales.json`, and stop
  answering `500` for the rest, see issue [#904](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/904).
  The list (`en`, `fr`, `it`, `la`, `nl`) previously lived in a private constant referenced once; it is now the
  single source of truth for both hosted and self-hosted deployments, and it changes behaviour rather than
  labelling it: an **official** locale is served strictly, so a missing readings entry throws as the genuine data
  defect it is, while any other locale degrades to an empty readings object — byte-identical to an explicitly
  blank entry. That is what fixes `?locale=hr` answering `500`. Two new guards keep the promise honest: a
  `LocaleReadinessChecker` probing whether a locale has everything an official locale needs (gettext catalogue,
  all ten lectionary corpora, a readings entry for every newly created decreed event, a non-empty name for every
  named one, and the four universal missals), wired into CI as `composer lint:locales` so an official locale that
  loses a resource fails the build; and a new `locale_readiness` block on `GET /health` reporting the same drift
  on a running deployment, where source data and the curated list can diverge without a commit. As with the other
  nested blocks, a `warning` there does not change `/health`'s top-level `status` or its HTTP status code —
  monitoring must parse `.locale_readiness.status`. Croatian remains deliberately unofficial: its lectionary is
  complete, but `StJohnNewman` has no Croatian name, and the resource records why.
* keep a genuine per-file `base_sha` on every source-data change request row, see issue
  [#917](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/917). Submitting a change
  request now records the git blob sha of the file the edit was authored against, and an accumulating
  submission inherits its ancestor's rather than re-reading disk. The publisher's batch-level branch-head
  commit sha, which used to be written over that column on every row of a published batch, moves to a new
  `publish_base_sha` column; a migration backfills it from the existing values. Nothing an API client sees
  changes — neither column is exposed by any endpoint — but a `base_sha` can now answer "did this file move
  underneath this proposal?", which no row could previously. The rebase check that consumes it is not built
  yet; see the runbook's "`base_sha` and `publish_base_sha` are two different shas".
* re-validate a source-data change request against the **current** JSON schemas at the moment of approval,
  see issue [#918](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/918). Content was
  previously checked only when it was submitted, so a batch approved after its schema had tightened
  produced a pull request that failed CI — the failure landing after the human decision rather than at it.
  `POST /admin/change-requests/{batchId}/approve` now answers **422** when any still-`submitted` row no
  longer validates, naming each offending file, the schema that refused it, and the violation; the batch is
  left completely untouched, so its submitter can withdraw and re-submit, or a reviewer can reject it
  (rejection is deliberately not gated on validation). Rows carrying no content — a delete — have nothing
  to validate and are skipped; the predicate is the absence of content, never `operation = 'delete'`, which
  also fires for an ordinary locale removal on a calendar that still exists. A path no schema governs is
  treated as not validated rather than invalid, so a batch nothing has found fault with can never jam the
  reviewer's queue. Auto-approved batches (a submitter who already administers the resource) are unaffected:
  they are approved in the same request that just validated the payload.
* support Redis over TLS, and warn when `REDIS_PASSWORD` would cross an unencrypted TCP connection, see
  issue [#919](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/919). `REDIS_HOST` now
  accepts a `tls://` (or `ssl://`) scheme prefix, and `REDIS_TLS=true` does the same without one;
  `REDIS_TLS_CA_FILE` and `REDIS_TLS_VERIFY_PEER` cover a managed Redis behind a private CA. When
  `REDIS_PASSWORD` is set and the endpoint is neither a UNIX socket, nor loopback, nor TLS, the process
  logs a warning once per process — it warns, it does not refuse, so no running deployment is broken on
  upgrade. Internally the eleven hand-rolled Redis connect/auth blocks are replaced by a single
  `RedisConnection` helper, which also reconciles two divergences those copies had accumulated: the
  2-second connect timeout now reaches all eleven (five previously inherited PHP's 60-second
  `default_socket_timeout`), and all eleven now read their configuration from the process environment as
  well as `$_ENV`, so a systemd `Environment=`/`EnvironmentFile=` setting is no longer silently ignored
  under a CLI `variables_order` that excludes `E`. Redis remains an accelerator everywhere it was one: a
  deployment with neither `REDIS_SOCKET` nor `REDIS_HOST` set, or without `ext-redis`, still degrades to
  the cron/disk path exactly as before. See `docs/ops/openfga-outbox-runbook.md`'s "Redis connection
  settings".
* pace source-data publish retries per batch rather than per cron tick, see issue
  [#920](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/920). A new
  `sourcedata_change_requests.next_attempt_at` column (migration `Version20260831120000`) holds the
  earliest time a failed batch may be claimed again; `releaseClaim()` sets it from `PublishBackoff` —
  5 minutes, then 10, 20, 40, capped at 80 — and the claim predicate honours it. A stale-claim reclaim
  deliberately does not schedule: the grace period it already waited out is coarser than any backoff step,
  so a batch stranded by a crashed publisher stays claimable in the same run that reclaimed it.
  Deliberately NOT the outbox's curve: that schedule is budgeted across ten attempts, and spending the
  publisher's five of it would park a batch fifteen seconds into a GitHub outage. With the spacing now on
  the row instead of in the interval between cron ticks, `bin/publish-sourcedata-consumer`'s idle tick
  runs a publish of its own once a minute, so a stranded `queued` batch is reclaimed and a failed batch
  retried without waiting for cron; the coarse post-failure suppression window that stood in for this is
  removed, along with its habit of pausing batches that had never failed. Operators: cron is now a safety
  net for a dead worker rather than the retry mechanism, and hand-retrying a parked batch must clear
  `next_attempt_at` alongside `publish_attempts` or the retry appears to do nothing — see the runbook's
  "Parked batches".
* let a reviewer see what a change request actually proposes, see issue
  [#923](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/923). Two new routes,
  `GET /admin/change-requests/{batchId}` and `GET /auth/change-requests/{batchId}`, return a batch together
  with every file it stages: the proposed bytes and the bytes currently at the same path, so a client
  renders a diff rather than a blob. Approval is the only human gate in the workflow — everything
  downstream of it is automatic — so a reviewer who could see only a resource id and a list of file paths
  was being asked to approve a change nobody had read. Authorization is re-checked on the specific batch id
  through the same OpenFGA path `approve`/`reject` use, never inherited from the filtered listing, and
  answers `404` rather than `403` so a refusal cannot confirm that a batch exists. The submitter-facing
  route is scoped to the caller's own `sub` in SQL and returns an identical body. `include_content=false`
  suppresses the file bodies while keeping their byte counts, for a client sizing a large batch (the
  decrees corpus batches 22 files); `content_included` on the response says which shape came back, so a
  null `content` from suppression is never mistaken for the null a `delete` row carries by table
  constraint.
* expose the change request columns that were stored but unreadable, see issue
  [#924](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/924). `ChangeRequestBatch`
  gains `rejected_reason`, `pr_number`, `branch`, `commit_sha`, `merge_commit_sha` and
  `publication_settled_at` on both `GET /admin/change-requests` and `GET /auth/change-requests`.
  `rejected_reason` is the defect rather than the gap: `POST /admin/change-requests/{batchId}/reject`
  deliberately collects a human explanation and stored it where no read path returned it, so a submitter
  could never learn why they were refused. All six are returned to submitters as well as reviewers — none
  identifies a reviewer, and the rejection reason exists precisely for the person it was written for.
  `publication_settled_at` is written once and is therefore the timestamp a history view should display for
  a settled batch, rather than `updated_at`. **`ChangeRequestBatch` is `additionalProperties: false` and is
  used to generate client code**, so a client regenerated from `openapi.json` will see six new required
  fields; every one of them is nullable and null on a batch that has not reached the phase that writes it.
* stop two saints sharing one `event_key`, see issue
  [#939](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/939). `StIsidore` denoted both
  Isidore of Seville (4 April, `propriumdesanctis_1970`) and Isidore the Farmer (15 May,
  `propriumdesanctis_US_2011`). Missals are delta layers merged by `event_key`, so the US row silently
  overwrote Seville's: **the US national calendar carried no 4 April Isidore at all**, and the US missal's
  empty lectionary placeholder erased Seville's readings from the rite-level sanctorale lectionary into the
  bargain. The US row is now `StIsidoreFarmer`, in the missal structure file and in its `i18n/` and
  `lectionary/` sidecars. **`StIsidore` on 15 May is a renamed `event_key` in the `US` calendar response** —
  a client that pins that key sees it move to `StIsidoreFarmer`, and sees a new `StIsidore` appear on
  4 April in the years where it is not suppressed.
* restore the missal naming convention, see issue
  [#940](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/940). The Ambrosian sanctorale
  is renamed `propriumdesanctis_2024/propriumdesanctis_2024.json`, so all eight missal directories now obey
  `{missal_folder}/{missal_folder}.json` — the rule that `JsonData::MISSAL_FILE` already encoded and that
  every tree-walking consumer resolves against. `JsonData` gains `AMBROSIAN_MISSALS_FOLDER`,
  `AMBROSIAN_MISSAL_FILE` and the `missalsFolderFor()`/`missalFileFor()` rite resolvers.
* add `composer lint:missals` (CI job `missals_lint`) as the build gate for both of the above: it asserts
  the `{missal_folder}/{missal_folder}.json` convention, that an `event_key` declared by more than one
  sanctorale missal of a rite carries the same `month`/`day` in each (the enforceable proxy for "the same
  saint" — re-declaring a key to restate a saint's grade for a national calendar stays legal), and that no
  `i18n/` or `lectionary/` sidecar declares a key its structure file does not, which is what a
  half-finished rename looks like. The conventions are written up under "Missal folder conventions" in
  `CLAUDE.md`, including why editio typica missals name their i18n by bare language (`i18n/en.json`) and
  national missals by full locale (`i18n/en_US.json`).
* prune the engine cache in the background: a new `engine-cache-prune` job in the job runner
  (`litcal-jobs.service`) runs once a day and deletes files under `public/engineCache/` whose mtime is older
  than `ENGINE_CACHE_MAX_AGE_DAYS` days (default `30`), then removes the directories that leaves empty. Old
  `v<API_VERSION>-<dataDigest>/` directories and the Easter cache were otherwise never cleaned, and a
  production cache had reached 1.9 GB in 4300 files. Every entry is regenerated on demand, and a request whose
  cache entry is pruned between its existence check and its read now regenerates the response instead of
  answering 503. The job does not follow symbolic links and re-checks, before every deletion, that the directory
  it is deleting in still resolves inside the cache; that narrows but cannot fully close the race with a process
  that can write to the cache and swaps a directory for a link mid-run (PHP has no `unlinkat()`). It never
  removes the cache root or the directories requests are writing to, supports `bin/litcal-jobs run engine-cache-prune --dry-run`, and reports in
  `GET /health`'s `jobs` block like every other job. `ENGINE_CACHE_MAX_AGE_DAYS=0` disables pruning; an
  invalid value fails the run with a message naming the variable. See `docs/ops/openfga-outbox-runbook.md`,
  "Pruning the engine cache".
-->

## [v5.7](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.7) (December 15th 2025)

* implement "Remember Me" functionality for login, see issue [#439](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/439)
* add production security features: login rate limiting, HTTPS enforcement, and APP_ENV validation, see issue [#428](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/428)
* add Redis cache with APCu fallback for improved performance, see issue [#420](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/420)
* implement cookie-only authentication (Phase 2.5) with HttpOnly cookies for enhanced security
* add JWT authentication for /tests PUT/PATCH/DELETE endpoints, see issue [#443](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/443)
* improve CORS handling for authenticated requests with proper origin validation, see issue [#426](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/426)
* standardize dotenv configuration and add .env.test support

O Oriens, splendor lucis æternæ, veni! 🌅

## [v5.6](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.6) (November 28th 2025)

* fix bug [PUT/PATCH requests to /data serializing incorrectly](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/411)

## [v5.5](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.5) (November 27th 2025)

* fix bug with decrees serialization, see issue [#408](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/408)

Happy Thanksgiving! 🦃

## [v5.4](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.4) (November 27th 2025)

* implement JWT authentication for PUT/PATCH/DELETE requests, see issue [#262](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/262)
* fix Accept-Language header parsing for Latin locale (`la`, `la-VA`, `la_VA`), see issue [#396](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/396)

Happy Thanksgiving! 🦃

## [v5.3](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.3) (November 15th 2025)

* refactor the `date` property in liturgical events to be an RFC 3339 (ISO 8601) formatted date-time rather than a Unix timestamp, see issue [#333](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/333)

Saint Albert the Great, pray for us! 📖

## [v5.2](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.2) (October 4th 2025)

* implement conditional rules for national calendar liturgical events (was previously hardcoded into the API for USA National Day of Prayer for the Unborn), see issue [#206](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/206)
* implement Holy Days of Obligation (can be set on a per Bishops Conference basis), see issue [#296](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/296)

Saint Francis of Assisi, pray for us! 🕊️

## [v5.1](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.1) (October 2nd 2025)

* implement PSR-3 Logger Interface
* fix OpenAPI validation, see issue [#373](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/373)

Holy Guardian Angels, be our protection! 🪽🪽

## [v5.0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v5.0) (September 7th 2025)

* add support for `PUT`, `PATCH` and `DELETE` requests, see issues:
  * [#284](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/284)
  * [#265](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/265)
  * [#220](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/220)
* fix "Feria VII is a bad translation for Sabbato", see issue [#310](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/310)
* refactor "festivity" to "liturgical_event", see issue [#239](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/239)
* implement lectionary readings, see issues:
  * [#321](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/321)
  * [#324](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/324)
  * [#326](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/326)
* fix Feasts of the Lord not suppressing Sundays, see issues [#324](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/324), [#327](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/327)
* implement PSR-7 HTTP Message Interfaces, PSR-15 HTTP Server Request Handlers (including Middleware), and PSR-17 HTTP Factories, see issue [#337](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/337)

Saints Carlos Acutis 🧑‍💻 and Piergiorgio Frassati ⛰️, pray for us! Released on the day of the canonizations of these saints.

## [v4.5](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v4.5) (March 25th 2025)

* restore wider region calendar `PUT`, `PATCH` and `DELETE` requests with full support for all i18n languages, see issues:
  * [#284](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/284)
  * [#265](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/265)
  * [#220](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/220)

Happy Feast of the Annunciation! 🪽

## [v4.4](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v4.4) (March 22nd 2025)

* restore national calendar `PUT`, `PATCH` and `DELETE` requests with full support for all i18n languages, see issues:
  * [#284](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/284)
  * [#265](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/265)
  * [#220](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/220)

## [v4.3](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v4.3) (January 26th 2025)

* realign XML output with latest developments, see issue [#290](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/290)

## [v4.2](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v4.2) (January 25th 2025)

* realign ICS output with latest developments, see issue [#288](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/288)

Conversion of Saint Paul 🤺 🏇 🤯

## [v4.1](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v4.1) (January 22nd 2025)

* restore diocesan calendar `PUT`, `PATCH` and `DELETE` requests with full support for all i18n languages, see issue [#284](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/284)

Saint Vincent deacon and martyr, pray for us! 🧣🩸

## [v4.0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v4.0) (January 3rd 2025)

* package the API source as a composer library for autoload functionality
* move the endpoints from PHP scripts to resource paths, and create a router
* add `YAML` as a response media type
* use JSON resource files for the Tests server in place of PHP Unit defs (remove dependency on PHP Unit)
* fix bug where liturgical commons were not getting localized correctly
* fix XML response, implement XML and ICS validation
* update the OpenAPI schema
* add timing to response output and to response headers
* refactor responses to use snake_case properties and collections (this also fixes `SaintAndrewAp` bug for `year_type=LITURGICAL` in `year=2023`, see issue #249)
* add Calendars for Netherlands and for Canada, kudos to Steven van Roode and to Fr. @chrissherren for the contributions
* add a Dockerfile to easily spin up a Docker container with a local instance of the API
* fix for cases in which Immaculate Heart of Mary is suppressed, see commit 6f16f130fb2df88488f8ad9ddcc5c8961380f387
* fix calculation of weekdays between Epiphany and Baptism of the Lord, see issue [#237](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/237)
* fix Christmas weekdays should not be created when there is an obligatory memorial, see commit a8ca47744582d89aaed195658a40a22145659eee
* fix moving of celebrations by a National Calendar that were suppressed in the General Roman Calendar, see issue [#271](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/271)
* add abbreviated form of the liturgical rank / grade to the `Festivity` output, see issue [#251](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/251)
* use ISO 3166-1 Alpha-2 codes to identify nations, see issue [#231](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/231)
* created an interface that allows to create Unit Tests, see issue [#205](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/205)
* added an index of all dioceses of Latin rite, kudos to Gabriel Chow of gcatholic.org for the contribution
* add Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments for Italy: Immaculate Conception suppresses 2nd Sunday of Advent, see commit 191d3247838a4da18ce1ab7c0ca2f16a1b2d516e
* add Decree of the Dicastery for Divine Worship and the Discipline of the Sacraments for Italy: Saint Nicholas obligatory memorial since 2020, see issue [#248](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/248)
* feature: discoverability of supported locales, see issue [#240](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/240)
* feature: all national and diocesan calendars are now multilingual by default, see issue [#150](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/150)
* and a number of other bugfixes, features, and improvements

Most Holy Name of Jesus

## [v3.9](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.9) (April 9th 2024)

* update PHP dependencies (`swaggest/json-schema`, `phpunit/phpunit`)
* add swagger validation badge to README
* [remove deprecated LitLocale enums](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/38c04753f3a0e9e7e5815c763029b379d94f9a73)
* better locale handling:
  * [implement Locale::getPrimaryLanguage](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/dec41a1f0a119c21819b3b6ddd66c6d8112ffb6c)
  * [simplify locale validity check](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/21a7b38381e234a577450381ec9a6c3caa7617d5)
  * [fix Locale class letter case](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/61f93879297704208dc388be50a7206d80639884)
* fix: wrong liturgical color for feast of Our Lord Jesus Christ King of the Universe
* add `liturgicalSeason` to `Festivity` output, and `DateTime` and `Timestamp` to the `Metadata` output
* remove unneeded request headers from `Metadata` output
* [avoid defining year cycle for holy week and octave easter](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/2adcd8f9bfab7532a0aa5fa1c8a8cbcec210670d)
* [make sure sat mem BVM only Ordinary Time](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/925241da0bde2b6f532f217412f22867ca70bd41)
* [add isVigilFor key to vigil Masses](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/f1ab902606736ae596480ace6a33479940ad5be9)
* [implement YearType with types LITURGICAL and CIVIL](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/1e3ed76cd273939039baf07d74e27334112d8253)
* output Liturgical Calendar as default (from first Sunday of Advent until Saturday of the 34th Week of Ordinary Time)
* track timing of calculations or read operations for pre-calculated / cached calendars, and add headers to Response:
  * [add X-LitCal-ExecutionTime header](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/0965b8c462447954c1c87f7ee174965c66f34420)
  * [add X-LitCal-Startime and -Endtime headers](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/870dd95d4978cb676db7f37972e8f43754d888cd)
  * [add X-LitCal-Generated header](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/482e641395ef355ae536ab10ebbe6834877bc8ec)
* fix rank Dedication Lateran Basilica
* allow national calendars to adhere to Feast of Jesus Christ Eternal High Priest:
  * [fix issue](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/200b4ddbf8b7e1c5f3f22f3b8e24961a2e1e545a)
  * [issue #96](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/issues/96)
  * [enable Feast Eternal High Priest](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/200b4ddbf8b7e1c5f3f22f3b8e24961a2e1e545a)
  * [update EternalHighPriest setting based on national calendar](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/256409be041825a1acc22dcc6c204e0d760578eb)
* update schemas to account for new settings and new properties in response output

## [v3.8](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.8) (February 1st 2023)

* fix language for iCal / ICS format
* fix bug in LitColor enum (static class variable)
* add empty `displayGrade` property for higher solemnities
* add localized info to Festivity output for liturgical color, common, grade...
* define Divine Mercy Sunday starting from the year 2000
* update OpenAPI schema to v3.1

## [v3.7](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.7) (December 14th 2022)

* fix support for correct ordinal number spelling for any language
* fix "Year I", "Year II" references which should only concern weekdays of Ordinary Time
* fix: in cases where the diocesancalendar parameter was set, but the nationalcalendar parameter was not, the national calendar settings were not being picked up correctly
* fix for Netherlands national calendar data (Ascension on Thursday)

Saint John of the Cross, priest and doctor of the Church, pray for us! ✝

## [v3.6](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.6) (December 13th 2022)

* allow Diocesan calendars to define mobile festivities
* allow Diocesan calendars to define `untilYear` properties for festivities that may have changes after a given year
* remove hardcoding of English, Latin and the 5 main European languages and allow for any possible language
* allow for geographic locales, in order to better identify source data for a given national or diocesan calendar
* remove hardcoding of supported national calendars, and automate the scan for existing calendars

Saint Lucy of Syracuse, Virgin and Martyr, pray for us! 👀🗡

## [v3.5](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.5) (December 4th 2022)

* Fix days before / after Epiphany (handled differently in different national calendars!)
* Add Dutch translation for Netherlands, thanks to Steven van Roode

## [v3.4](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.4) (June 6th 2022)

* Fix issue with Saint Vincent deacon in national calendar for USA • [c27289f](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/c27289f3c893a184d605e8b1a495a48e2e76669d)
* simplify calculation of Vigil Masses • [0afa39b](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/0afa39b838611554d32fd0d1c2a80a11a92ec696)
* add cache-control headers to the Metadata enpoint • [3d77f60](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/3d77f602f29d6a3afaacefb43b3b147ca1dedaef)
* complete move from MySQL tables to JSON source files • [d9c7344](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/d9c73447da1f9997eb0716a6591badc2a0e928ab)
* add DiocesanGroups info to the Metadata endpoint • [a378f16](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a378f16e5072c4c298b5bf31263222f159148fbb)
* move National Calendar data and Wider Region calendar data to JSON source files:
  • [1716486](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/1716486704a51eca41cdc066e66744c9c832f05b)
  • [4e29877](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/4e298779201e49ab820453be2e8c3f1083082935)
  • [15f16c3](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/15f16c38cd4c1ba0ded4805760f8c369b9584b49)
  • [5b27417](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/5b27417ed32f782c50527f4d7a33df1318f60767)
  • [1247b98](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/1247b98d309a7d7eb936740a4094213b826a9ef5)
  • [cdf8bdb](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/cdf8bdb99f8ddaff52382259ec600a6ec33058a2)
  • [62ad946](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/62ad9461757c4e7e6b7c22a2ed5b0567f6052bd7)
  • [7395ef4](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/7395ef4e75ef0548fcf5dff916cc9b2e77d9f8f6)
  • [e5d010f](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/e5d010f093da4599d9b378396a0b89e7d2763a1f)
  • [9ada5aa](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/9ada5aa092888a1c5ab1df31bc19c185273634f5)
  • [c9646a6](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/c9646a6b24ee9998aed74d077b455231f67183de)
  • [25aa01a](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/25aa01a8ffd4abf2df97f4fd7ce035361310c6bb)
  • [ea5beac](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/ea5beacd4d21c050aaf0629596feef430f4faa5b)
  • [b81b868](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/b81b8681c1d2307d3ad95c0aefc15fca3cb92aa2)
  • [a837f7b](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a837f7b739e215af6eba2337b513200af778d71c)
  • [7e9e894](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/7e9e894e5320ace19eadcdd656e90f5a7ac5e911)
  • [4d1eca2](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/4d1eca213b11a8231cfa4938908cbcca617b88df)
  • [e86ccda](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/e86ccdace21b6545a2f5c6ea6328ddafe849ba39)
  • [445d22c](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/445d22c865709f5621f1b4a3098d8471109650e0)
  • [a0e693f](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a0e693f2abdd458c85d0526fbde09e85850be74c)
* add cache-control headers to the Main endpoint
  • [d2ae04d](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/d2ae04de03a2b08360c7ab62e04830c41a34a0f7)
  • [df7e17d](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/df7e17da9e9e331cfb84f6b7ccb4af4c5632bd41)
* add WiderRegions info to the Metadata endpoint  • [b3f567f](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/b3f567f71a7566da8ba20cc943bd4578534c3ac4)
* add methods to FestivityCollection • [a9e1760](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a9e176092f44da4fe0fe505097bd69ddc5ea614a)
* add year limits to Roman Missals • [0f939ba](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/0f939ba6dcca1866b13721bafc5f519c47d8ed16)
* fix enum validations • [4c595c1](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/4c595c17e1bbf41e6c87e25aa043b97664cbb577) • [c3d2492](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/c3d2492f926faeaca5819e27e0b829369669b16a)
* various fixes
  • [8330fa0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/8330fa096b7e0a4154dcc6e00a3d7100d81f1896)
  • [6cf80da](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/6cf80da677a203ccfdd0d6b0a97aeebd63b3e011)
  • [a7e85de](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a7e85de029fec3f2952129b97fc0428c740232cc)
  • [4e0a597](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/4e0a5979552a79382f74edb052f4578333d2a007)
  • [8ee7065](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/8ee7065c334aa93e6fe0a078b312256cad7cf061)
  • [44df76f](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/44df76f230d2595c57a0abe44539efb543f0dc4f)
  • [5638ec6](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/5638ec6950ac5742175d7e6656c18af873b43cfd)
  • [4f7c11f](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/4f7c11f106496a7d31c504444927182676b567c4)
  • [4decc12](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/4decc12dd019a11c2fb0d632df9c34298750f5fa)
  • [5450010](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/54500104b1276c826796542919c53b86fb32c4e6)
  • [e2c1f6c](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/e2c1f6c71b5fbda4757ecd8cef82dda5c570d8f7)
  • [fcb1108](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/fcb11085ca5c7f3bf82b5dc36808e2e57b4cbbdb)
  • [ec772a0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/ec772a0b228b76d652436ba2c221f4824808b6a6)
  • [d804c7e](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/d804c7e5d686e59d633ee50df76553291df477e9)
  • [a52019e](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a52019ed070436b5d271b05591d5d2e7f5d93477)
  • [8eadab7](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/8eadab79ea5200535b21a6f7a37257a7a13305e7)
* add Roman Missal info to the Metadata endpoint • [715c28a](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/715c28ac7b8113df0aa2c8ad81092828a13c619b)
* output 404 error for unavailable resources • [0bcbd3b](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/0bcbd3b09bbe4f8e6d6ddae9cdc1c732a824091a)
* define JSON schemas
  • [b66f4d2](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/b66f4d243834a6e19d33505f7ce123ddee651c51)
  • [0db16a7](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/0db16a7748e4d10bd6c10e3491cf5325232080ca)
  • [1574c01](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/1574c01ab4c66bdbcad1f050ea9e2aa580e2d7a1)
  • [a70f383](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a70f38350e6eca9e44979ad900c1b8e75787bd92)
  • [a9ac10e](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a9ac10eb96a3a5c409d306812d4d65e98d4b4dd6)
  • [bd2ba8b](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/bd2ba8ba4a8ff99a25002cc6835b44280ee00e60)
  • [fabf7b6](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/fabf7b65a2996695e510768272d84741c2bf8c3e)
  • [8b8ae2a](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/8b8ae2a50ad926b4ebcb932aacc0d66d26eb969b)
  • [85066b8](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/85066b8e946117609c5a944987c943b127d084ea)
  • [8a66bf4](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/8a66bf4ab497f3c0e9dff64262c737a0f12bbb55)
  • [3f79b05](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/3f79b058b666061b71a44b8c3bc7a710c0a25f95)
  • [5e82f30](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/5e82f30e2ca0386a8445080a5173d36a7675dff3)
  • [552eaa3](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/552eaa3a8a08e1872865b030e6006a7d2e3f2ca9)
  • [f682300](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/f6823001940c4fb2b7bc8ad84c26073cc031c1ae)
  • [b48bb72](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/b48bb7274b3dd436ad22fb2187724cec3e665319)
  • [289f4c2](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/289f4c2caf21de6b646b699d6a2e7ae5af054fe1)
  • [1245cfc](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/1245cfcaf9b2014a3cdc63c9d021bd09a2525e31)
  • [a4d8bc4](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a4d8bc42692d5609e0d4b4057d7f4c8c2ca2dbb7)
  • [1257b9b](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/1257b9b839408f9a7abb665828a2d5bae46ec356)
  • [baef32b](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/baef32b45f91bd7abc05845f1fcb0a91ec62ec3c)
  • [09edca1](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/09edca182dfb11dfd0ab81310a20e3494c931688)
  • [228af9c](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/228af9cbc07ec41004046af44b37101fab410f1f)
* create JSON schema validation
  • [3938a27](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/3938a278a7fe78bdda30d5d77de6766baa9c7ea1)
  • [85702b0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/85702b023e78159d140cdb301f06d22f0cad4efe)
  • [a296cc5](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a296cc556ef5d166e5cea4b66c2ddd2fd83334f0)
  • [21f2540](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/21f254090b4be79fef871ca02fb9c7fb4b2f5ebb)
  • [765bac9](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/765bac9eba97910f200d6cc6f0030f0ada17975f)
  • [10d7619](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/10d7619811bef7f55a6498cf3c3351ddfe1f6ae6)
  • [4828724](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/4828724ff4ce90ed66e1572ccec5ede20aa21004)
  • [9cbb8e6](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/9cbb8e637b3785ae2839a75c0eb63434b1232bcb)
  • [16809cb](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/16809cbc78ee9aa2b9155f0347f49af81f7322c3)
  • [a1de05c](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/a1de05c641b6d103b89577ca225da3d95073bb65)
* add more data for National Calendars to the Metadata endpoint • [34ef54f](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/commit/34ef54f06d5183b463cce0305f649c182edca2b3)
* update translations

Blessed Virgin Mary Mother of the Church, pray for us! ⛪

## [v3.3](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.3) (January 27th 2022)

* move liturgical event data from the 2008 Editio Typica Tertia emendata out from the `LitCalAPI.php`, to a JSON file
* move data for festivities from Decrees of the Dicastery for Divine Worship out from the `LitCalAPI.php`, to a JSON file

Saint Angela Merici, Virgin, pray for us! 🌼

## [v3.2](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.2) (January 23rd 2022)

* allow full CORS requests from enabled domains
* allow Diocesan overrides for Epiphany, Ascension and Corpus Christi

## [v3.1](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.1) (December 26th 2021)

* bugfix which was missed in the v3.0 release: 86ee62ad68d58736880da2b5b39117dec7386dfc

Holy Family of Jesus, Mary and Joseph, pray for us! 👨‍👩‍👦

## [v3.0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v3.0) (December 26th 2021)

* all calendar data moved from a MySQL database to JSON files, that can be tracked in the repository
* the Calendar data for the Universal Calendar, as contained in the JSON files, is now translatable to other languages through a Weblate project
* the frontend and any implementations of the API have been moved to their own separate repositories,
   only the API code remains in this repository
* the PHP source code for the API has been completely rewritten, using classes and enum type classes
* all translatable strings in the PHP source code have been ported to `gettext`, and are now managed in a Weblate project
* parameters `diocesanpreset` and `nationalpreset` have been renamed to `diocesancalendar` and `nationalcalendar`
* API now supports POST requests that send JSON in the body instead of Form Data
* Data type can be set through the `Accept` header rather than the `returntype` parameter
* Language can be set through the `Accept-Language` header rather than the `locale` parameter

Holy Family of Jesus, Mary and Joseph, pray for us! 👨‍👩‍👦

## [v2.9](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v2.9) (November 12th 2020)

* adds Vigil Masses for Sundays and Solemnities, including occasional notes by the Dicastery for Divine Worship and the Discipline of the Sacraments
* add Patron Saints of Europe, applicable for Italian Calendar (and eventually any other national calendar in Europe that may be added in the future)
* add Saturday Memorial of the Blessed Virgin Mary

Saint Josaphat, Bishop and Martyr, pray for us! ☦️✝️

## [v2.8](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v2.8) (August 11th 2020)

* adds `diocesanpreset` and `nationalpreset` parameters with relative calendar data
* adds all of the data from the recent Decrees of the Dicastery for Divine Worship and the Discipline of the Sacraments and verifies integrity with past Decrees
* ensures `Messages` returned are as specific as possible, while trying to keep the code as clean as possible
* adds FullCalendar example

Saint Clare, Virgin, pray for us! 🌟

## [v2.7](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v2.7) (July 28th 2020)

* adds `Messages` array to the data that is generated by the endpoint, justifying the calculations made for the generation of the requested calendar
* fixes an issue with the memorial Saint Jane Frances de Chantal after 1999, when it was decided to move the memorial from Dec. 12 to Aug. 12
  in order to allow Our Lady of Guadalupe on Dec. 12
  (if another more important celebration took place on Dec. 12, Saint Jane Frances was being removed before it could be moved, this is now handled correctly)
* add translations for the Messages array in Italian, English and Latin (please forgive my macaronic latin, it's not at all perfect, it's mostly conjecture,
  I hope to have it proofread at some point)
* update PHP example to display `Messages` array in a table below the generated calendar
* update PHP example to fix parsing of Liturgical colors for memorials with more than one possible Common and more than one possible liturgical color
* fix a few errors in the database as regards liturgical colors for some memorials with more than one possible Common

## [v2.6](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v2.6) (July 26th 2020)

* integrate the calculation of the liturgical cycle (YEAR A,B,C for festivities and YEAR I,II for weekdays) directly into the engine,
  so that applications that take care of elaborating the data for display don't have to worry about it
* update both examples, PHP and Javascript, to use the new `liturgicalyear` property returned in the JSON data,
  and bring Javascript example up to par with the PHP example (add month cell that spans all events for that month)

## [v2.5](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v2.5) (July 25th 2020)

* make sure all endpoint parameters can have values with either uppercase or lowercase characters
* fix a few small issues with the ICS data generation

Saint James, Apostle, pray for us! 👨‍🦯‍➡️

## [v2.4](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/v2.4) (July 24th 2020)

* move as many festivities as possible to the MySQL tables to allow for localization (mobile feasts will be calculated in the script, but still need to be localized)
* add ICS data generation (requires more localization strings, because it is already a form of final display of the data)

Saint Sharbel Makhluf, Hermit, pray for us! 🧙‍♂️

## [v2.0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/2.0) (January 8th 2018)

* separate the display logic from the engine, so that the engine can act as an endpoint
* make the engine return JSON or XML data that the display logic can use to generate a user-friendly representation of the data

Feast of the Baptism of the Lord 🌊

## [v1.0](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/releases/tag/1.0) (July 26th 2017)

* proof of concept for the correct generation of a liturgical calendar
* create MySQL table for the Proper of the Saints

Saints Joachim and Anne, Parents of the Blessed Virgin Mary, pray for us! 👴👵
