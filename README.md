<table class="validations">
    <thead>
        <tr>
            <th colspan="2" scope="col" style="text-align: center; background-color: silver; color: black;">Code quality</th>
            <th scope="col" style="text-align: center; background-color: silver; color: black;">Translation status</th>
            <th scope="col" style="text-align: center; background-color: silver; color: black;">OpenAPI validation</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <th style="text-align: center; background-color: lightgray; color: black;" scope="row">
                <a href="https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/tree/stable">stable branch</a>
            </th>
            <td style="text-align:center; background-color: whitesmoke;">
                <a href="https://www.codefactor.io/repository/github/liturgical-calendar/liturgicalcalendarapi/overview/stable">
                    <img src="https://www.codefactor.io/repository/github/liturgical-calendar/liturgicalcalendarapi/badge/stable" title="CodeFactor" alt="CodeFactor" />
                </a>
            </td>
            <td rowspan="2" style="text-align:center; background-color: whitesmoke;">
                <a href="https://translate.johnromanodorazio.com/engage/liturgical-calendar/">
                    <img src="https://translate.johnromanodorazio.com/widgets/liturgical-calendar/-/287x66-white.png" alt="Translation status" />
                </a>
            </td>
            <td style="text-align:center; background-color: whitesmoke;">
                <a href="https://validator.swagger.io/validator?url=https://raw.githubusercontent.com/Liturgical-Calendar/LiturgicalCalendarAPI/stable/jsondata/schemas/openapi.json">
                    <img src="https://validator.swagger.io/validator?url=https://raw.githubusercontent.com/Liturgical-Calendar/LiturgicalCalendarAPI/stable/jsondata/schemas/openapi.json"
                         alt="OpenAPI validation result" />
                </a>
            </td>
        </tr>
        <tr>
            <th style="text-align: center; background-color: lightgray; color: black;" scope="row">
                <a href="https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/tree/development">dev branch</a>
            </th>
            <td style="text-align: center; background-color: whitesmoke;">
                <a href="https://www.codefactor.io/repository/github/liturgical-calendar/liturgicalcalendarapi/overview/development">
                    <img src="https://www.codefactor.io/repository/github/liturgical-calendar/liturgicalcalendarapi/badge/development" title="CodeFactor" alt="CodeFactor" />
                </a>
            </td>
            <td style="text-align: center; background-color: whitesmoke;">
                <a href="https://validator.swagger.io/validator?url=https://raw.githubusercontent.com/Liturgical-Calendar/LiturgicalCalendarAPI/development/jsondata/schemas/openapi.json">
                    <img src="https://validator.swagger.io/validator?url=https://raw.githubusercontent.com/Liturgical-Calendar/LiturgicalCalendarAPI/development/jsondata/schemas/openapi.json"
                         alt="OpenAPI validation result" />
                </a>
            </td>
        </tr>
    </tbody>
</table>

![Codesniffer PHPStan POTs update](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/actions/workflows/main.yml/badge.svg?branch=development)
![PHPStan level](https://img.shields.io/badge/phpstan-level%2010-brightgreen?style=flat-square&logo=php "PHPStan level 10")
![PHPUnit](https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI/actions/workflows/phpunit.yml/badge.svg?branch=development)
[![codecov](https://codecov.io/gh/Liturgical-Calendar/LiturgicalCalendarAPI/graph/badge.svg?token=I6IUMRJ30M)](https://codecov.io/gh/Liturgical-Calendar/LiturgicalCalendarAPI)
![CodeRabbit Pull Request Reviews](https://img.shields.io/coderabbit/prs/github/Liturgical-Calendar/LiturgicalCalendarAPI?utm_source=oss&utm_medium=github&utm_campaign=Liturgical-Calendar%2FLiturgicalCalendarAPI&labelColor=171717&color=FF570A&link=https%3A%2F%2Fcoderabbit.ai&label=CodeRabbit+Reviews)

# Liturgical Calendar

An API (PSR‑7/15/17 compliant) written in PHP that will generate the liturgical calendar for any given year, based on the General Roman Calendar,
calculating the mobile festivities and the precedence of solemnities, feasts, memorials...
Can also produce calendar data for nations, dioceses, or groups of dioceses.
This calendar data can be served in various formats such as JSON, YAML, XML, or ICS.
More information [on the website](https://litcal.johnromanodorazio.com/).

OpenAPI documentation [can be found here](https://litcal.johnromanodorazio.com/dist/) (kudos to @MichaelRShelton for generating the docs from the Swagger docker image).

The API is packaged as a composer library: run `composer install` to setup the autoload functionality.

Some characteristics of this API:

* **The data is based on official sources**, not copied from random internet sources.
  Sources used are the various editions of the **Roman Missal** in Latin, English, and Italian, **Magisterial documents**,
  and the **Decrees of the Dicastery for Divine Worship and the Discipline of the Sacraments**
  * Missale Romanum, Editio typica, 1970
  * Missale Romanum, Reimpressio emendata, 1971
  * Missale Romanum, Editio typica secunda, 1975
  * Missale Romanum, Editio typica tertia, 2002
  * Missale Romanum, Editio typica tertia emendata, 2008
  * [Mysterii Paschalis, PAULUS PP. VI, 1969](http://www.vatican.va/content/paul-vi/la/motu_proprio/documents/hf_p-vi_motu-proprio_19690214_mysterii-paschalis.html)
  * [Decrees of the Dicastery for Divine Worship](https://www.vatican.va/roman_curia/congregations/ccdds/index_it.htm)
  * [*Notitiae*](https://www.cultodivino.va/it/rivista-notitiae.html), the Dicastery's own review (1965–), where those decrees are published in
    full, together with the concessions granted to individual calendars and the *responsa ad dubia* by which the Dicastery answers questions
    about how a celebration ranks, when it is kept and how it is transferred. Three general norms printed there govern how the national,
    diocesan and religious calendars under `jsondata/sourcedata/` come to exist at all:

    * Instruction *Calendaria particularia*, 24 June 1970 (Notitiae 6 [1970] 348) — how a particular calendar is drawn up
    * *Normae circa Patronos constituendos*, 19 March 1973 (Notitiae 9 [1973] 263) — who may be a patron, and at what rank
    * Letter *De Calendariis particularibus atque Missarum et Officiorum propriis recognoscendis*, February 1974 (Notitiae 10 [1974] 87–88) —
      the approval chain every calendar follows (national conference, regional conference, local Ordinary or supreme moderator, then
      confirmation by the Dicastery) and the 16 April 1976 term by which each one was to have been revised against the new Missal

    Every calendar-relevant act in the 1965–2022 volumes is catalogued in
    [`docs/decrees/notitiae-register.json`](docs/decrees/notitiae-register.json); [`docs/decrees/`](docs/decrees/) holds its schema, the
    transcription guide and the surveys' own accounts of themselves. The register can be read as pages, country by country, with a checklist
    of which acts the API applies, at <https://liturgical-calendar.github.io/LiturgicalCalendarAPI/>. The register is a survey, not source
    data: an entry reaches a calendar only when a PR lands it in `jsondata/`.
* **The data is historically accurate**, *i.e.* the liturgical calendar produced for the year 1979 will reflect the calendar as it was in that year,
  and not as it would be today (obviously future years will reflect the calendar as it is generated in the current year;
  as new decrees are issued by the Dicastery for Divine Worship and the Discipline of the Sacraments or new editions of the Roman Missal are published,
  the script will need to be updated to account for any new criteria)
* **HTTP method semantics follow [RFC 9110](https://www.rfc-editor.org/rfc/rfc9110)**:
  `PUT` is create-or-replace at the resource's own URI (idempotent, returning `409 Conflict` when attempting to create a resource that already exists),
  and `PATCH`/`DELETE` likewise address resources by path (e.g. `PUT /data/nation/IT`, `PATCH /tests/roman/MaryMotherChurchTest`).
  One deliberate exception: on read endpoints this API uses `POST` as a body-parameterized synonym of `GET` (not as collection-create),
  pending possible adoption of the [`QUERY` method](https://datatracker.ietf.org/doc/draft-ietf-httpbis-safe-method-w-body/) when it becomes standard.
* **The explicit rite segment is the canonical URL form**: `/calendar/roman/{year}` states the rite outright, symmetric with `/calendar/ambrosian/{year}`, and
  the explicit Roman form is accepted everywhere the bare form is, across all three route families that take the segment — `/calendar/roman/nation/{calendar_id}`,
  `/events/roman/diocese/{calendar_id}`, `/data/roman/widerregion/{key}`, and so on. The bare paths (`/calendar/{year}`, `/events`, `/data/nation/{key}`, …) are
  retained for backwards compatibility and return an identical response; they are marked `deprecated` in the OpenAPI description wherever the explicit form is
  documented. They are deliberately **not** redirected: these routes accept `POST`, so a redirect would both downgrade `POST` to `GET`
  (dropping the request body) and, per the [Fetch standard](https://fetch.spec.whatwg.org/#http-redirect-fetch), turn any preflighted cross-origin request into
  a network error. Instead, responses to the bare form carry an [RFC 6596](https://www.rfc-editor.org/rfc/rfc6596) `Link: <...>; rel="canonical"` header naming
  the canonical URL (query string preserved), exposed to browser clients via `Access-Control-Expose-Headers`. The header is emitted on read methods only —
  `GET` and `POST` — so a `/data` write (`PUT`, `PATCH`, `DELETE`) carries none: it names a canonical representation of the resource, and a write request is
  not one.
* **Response headers are readable by cross-origin browser clients**: only the CORS-safelisted headers are visible to JavaScript by default, so the API names
  its own in `Access-Control-Expose-Headers` — always `X-Request-Id` (so a browser client can quote it in a bug report), plus `ETag` (so a client can echo it
  back as `If-None-Match`) and the canonical `Link`, each named only on the responses that actually carry them.
* **The calendar `ETag` is a weak validator** (`W/"..."`): every calendar representation embeds its own generation stamp — `timestamp` / `date_time` in JSON
  and YML, `<Timestamp>` / `<DateTime>` in XML, `DTSTAMP` in ICS — which changes on every regeneration while saying nothing about the calendar. The validator
  is computed with those stamps neutralised, so an unchanged calendar keeps the same `ETag` across regenerations and a conditional request actually revalidates
  into a `304` instead of re-sending the whole body. It is weak precisely because two bodies sharing a validator may still differ in those stamps
  ([RFC 9110 §8.8.1](https://www.rfc-editor.org/rfc/rfc9110#name-validator-fields)).
* **Calendar answers can be cached by the browser for a day**: a successful `200` or `304` from `/calendar` carries `Cache-Control: private, max-age=86400`, so a
  browser reuses it without asking again for a day and then revalidates with the `ETag` (`If-None-Match`), which still counts against the rate limit. Clients
  and websites should cache a calendar (a full year changes rarely) instead of requesting it on every page view. It is `private` rather than `public` because
  `metadata.request_headers` echoes some request headers, so the answer also varies on `Origin` and `X-Requested-With`.
  A request without a `year` gets the current year, so its `max-age` stops at the next 1 January. Error responses carry no `Cache-Control`.
* **Ambrosian rite support is live**: `GET/POST /calendar/ambrosian` and `/calendar/ambrosian/{year}` calculate the calendar for the Ambrosian rite as
  celebrated in common (the *comune ambrosiano*), while `/calendar/ambrosian/diocese/{calendar_id}` and `/calendar/ambrosian/diocese/{calendar_id}/{year}`
  layer the proper of one of the four Ambrosian dioceses — Milano (`milano_it`), Bergamo (`bergam_it`), Novara (`novara_it`) and Lugano (`lugano_ch`) —
  directly over it. `/events/ambrosian` and `/events/ambrosian/diocese/{calendar_id}` return the corresponding event catalogs, and the `/calendars`
  discovery endpoint announces all of them under `ambrosian_calendars`. A few notes on the current state of this data:
  * **The Ambrosian rite has no national calendar layer.** Its dioceses depend directly on the rite, so there is no `/calendar/ambrosian/nation/…` route:
    combining the Ambrosian rite with a national calendar returns `400 Bad Request`, as does requesting a Roman diocese under the Ambrosian rite (or vice versa).
  * **Readings are a placeholder**: the Ambrosian rite does not yet have its own lectionary wired up, so `readings` is always empty for Ambrosian events.
  * **Year cycles, first-vespers vigils, and psalter-week numbering are provisional**, pending validation against the official Ambrosian ordo.
  * The Ambrosian rite is only available from **1976 onward** (the first reformed Ambrosian Missal); earlier years return `400 Bad Request`.
  * The temporale includes the five celebrations the Missal anchors to Pentecost: Mary Mother of the Church (Monday after Pentecost, from 2018 onward),
    the Most Holy Trinity (I Sunday after Pentecost), Corpus Domini (the following Thursday), the Sacred Heart of Jesus (Friday after the II Sunday after
    Pentecost), and the Immaculate Heart of Mary (the following Saturday).

# Example applications

There are a few proof of concept example applications for usage of the API at [LitCal Usage](https://litcal.johnromanodorazio.com/usage.php),
which demonstrate generating an HTML representation of the Liturgical Calendar.

* The [first example](https://litcal.johnromanodorazio.com/examples.php?example=PHP) uses cURL in PHP to make a request to the endpoint and handle the results.
* The [second example](https://litcal.johnromanodorazio.com/examples.php?example=JavaScript) uses `fetch` in Javascript to make the request to the endpoint and handle the results.
* The [third example](https://litcal.johnromanodorazio.com/examples.php?example=FullCalendar) makes use of the [FullCalendar javascript framework](https://github.com/fullcalendar/fullcalendar)
  to display the results from the `fetch` request in a nicely formatted calendar view.
* The [fourth example](https://litcal.johnromanodorazio.com/examples.php?example=FullCalendarMessages) is the same as the third
  except that it outputs the Messages first and the [FullCalendar](https://github.com/fullcalendar/fullcalendar) calendar view after.

All of these examples request `JSON` as the data exchange format generated by the endpoint.
Any application could use the endpoint in a similar manner: an Android App, a plugin for a Desktop Publishing App...

## Using the endpoint as a calendar URL for Calendar Apps

*(See [usage.php#calSubscription](https://litcal.johnromanodorazio.com/usage.php#calSubscription "https://litcal.johnromanodorazio.com/usage.php#calSubscription").)*

* **GOOGLE CALENDAR ON A DESKTOP COMPUTER**: you can only *add a calendar by URL* using Google Calendar on a computer, I don't believe it is possible from smartphone / Android devices.
  At the bottom left corner of the screen, next to **`Other calendars`**, click on the **`+`** to add a new calendar and choose **`From URL`**.
  Paste in the URL of the endpoint with the desired parameters, (make sure you use **`ICS`** as value of the *`return_type`* parameter).
  And remember, if you omit the *`year`* parameter, it will use the current year.
  This should mean that as Google Calendar continues to poll the calendar URL (supposedly every 8 hours),
  on the turn of a new year new events should be created automatically for the new year.
  Once the calendar has been added from a computer, it should become available for the same gmail account on the Google Calendar app on a smartphone.
* **CALENDAR APPS ON AN ANDROID DEVICE**: after you have *added a calendar by URL* in your Google Calendar on a Desktop Computer,
  you should then find that calendar synchronized with your Google account,
  so the calendar should become available to any Android Calendar apps that have access to your Google account to synchronize calendars.
* **IPHONE**: go to **`Phone Settings`** -> **`Accounts`** -> **`Add account`** -> **`Other`** -> **`Add Calendar`**, and paste in the endpoint URL with the desired parameters,
  (make sure you use **`ICS`** as value of the *`return_type`* parameter). And remember, if you omit the *`year`* parameter, it will use the current year.
  This should mean that as the iPhone Calendar continues to poll the calendar URL, on the turn of a new year new events should be created automatically for the new year.
* **MICROSOFT OUTLOOK** *(tested with Outlook 2013)*: at the bottom of the screen, switch from **`Email`** view to **`Calendar`** view.
  On the ribbon of the **`Home`** menu item, click on **`Open calendar`** -> **`From the internet`**.
  Paste the endpoint URL with the desired parameters, (make sure you use **`ICS`** as value of the *`return_type`* parameter).
  And remember, if you omit the *`year`* parameter, it will use the current year.
  On the following screen, check the checkbox along the lines of "Poll this calendar in the interval suggested by the creator",
  which would mean that Outlook Calendar should poll the calendar URL once a day.
  This means that without the *`year`* parameter, on the turn of a new year new events should be created automatically for the new year.
  Make sure the Calendar is created in the **`Other calendars`** folder;
  if you find it under the **`Personal calendars`** folder, drag it and drop it onto the **`Other calendars`** folder,
  this should ensure that it is treated as a subscription internet calendar.
  You can manually trigger an update against the calendar URL by clicking on **`Send/receive all`** (from the **`SEND/RECEIVE`** menu item).
  One highlight of the calendar in Outlook is that it supports a minimal amount of HTML in the event description,
  so the event descriptions in the Liturgical Calendar are a little bit more "beautified" for Outlook.

# Testing locally

System requirements:

* PHP >= 8.4 (we make use of more modern PHP functions such as `array_find`)
* PHP modules installed and enabled: `intl` • `zip` • `calendar` • `yaml` • `gettext`
* System package `gettext` and language packs for all the supported languages
* PHP module `apcu` is optional and currently under testing.
  If enabled, it is also possible to test usage for the WebSocket server by setting `apc.enable_cli=1` in `php.ini`.

## Using PHP's built-in server

To test the API locally, you can use PHP's built-in server.
However, you will need to spawn at least a couple of workers, since some routes will make a request internally to another route.
For example, a request to the `/calendar` route will make a request internally to the `/calendars` route.
To be on the safe side, you should spawn up to 6 workers.

```bash
PHP_CLI_SERVER_WORKERS=6 php -S localhost:8000 -t public
```

For convenience when using VSCode, a `tasks.json` has been defined so that you can simply type <kbd>CTRL</kbd>+<kbd>SHIFT</kbd>+<kbd>B</kbd>
(<kbd>CMD</kbd>+<kbd>SHIFT</kbd>+<kbd>B</kbd> on macOS) to start the PHP built-in server and open the browser
(`litcal-api-with-browser`, or `api-server-no-browser` to just start the server without opening the browser).

The `composer.json` file also defines a couple scripts to simplify this process:

* `composer start`: spawns six workers via `start-server.sh`
* `composer stop`: stops the server via `stop-server.sh`

You can also use the `start-server.sh` and `stop-server.sh` scripts directly to spawn and stop the server. Please ensure that both scripts are executable (`chmod +x`).
The **start** script writes the server PID to `server.pid` in the current directory,
and the **stop** script terminates the process by its PID and removes `server.pid`.

## Using a docker container

To further simplify your setup, without having to worry about getting all the system requirements in place, you can also launch the API in a docker container using the repo `Dockerfile`:

```bash
# If you haven't cloned the repo locally, you can build directly from the remote repo (replace `{branch}` with the branch or tag from which you want to build):
DOCKER_BUILDKIT=1 docker build -t liturgy-api:{branch} https://github.com/Liturgical-Calendar/LiturgicalCalendarAPI.git#{branch}
# If instead you have cloned the repo locally, you can build from the local repo (replace `{branch}` with the branch or tag that you have checked out locally):
DOCKER_BUILDKIT=1 docker build -t liturgy-api:{branch} .
docker run -p 8000:8000 -d liturgy-api:{branch}
```

This typically results in a Docker image of ~1.1 GB (subject to change). Unfortunately this cannot be reduced by means of an alpine image,
if we want to install system locales in order for `gettext` to work properly with all supported languages.

# Configuration

Environment variables should be set in a `.env` or `.env.local` file.
You can copy the `.env.example` file to `.env` or `.env.local` (or `.env.development`, `.env.test`, `.env.staging`, `.env.production`) and edit it as needed.
The defaults are suitable for development and testing, but may need to be overridden for staging or production environments.

## General Settings

* `APP_ENV`: Application environment (**required in non-localhost environments**). Must be one of: `development`, `test`, `staging`, `production`

## API Server Configuration

* `API_PROTOCOL`: The protocol to use for the API (default: `http`). Example: `API_PROTOCOL=https`
* `API_HOST`: The hostname or IP address to use for the API (default: `localhost`). Example: `API_HOST=mydomain.com`
* `API_PORT`: The port to use for the API (default: `8000`). Example: `API_PORT=8080`
* `API_BASE_PATH`: The base path to use for the API (empty by default for local development). Example: `API_BASE_PATH=/api/v1/` for production

## JWT Authentication Configuration

The API supports JWT authentication for protected write operations. Configure the following environment variables:

* `JWT_SECRET`: Secret key for signing tokens (minimum 32 characters). Generate with: `php -r "echo bin2hex(random_bytes(32));"`
* `JWT_ALGORITHM`: Algorithm for signing tokens (default: `HS256`)
* `JWT_EXPIRY`: Access token expiry in seconds (default: `3600` = 1 hour)
* `JWT_REFRESH_EXPIRY`: Refresh token expiry in seconds (default: `604800` = 7 days)
* `ADMIN_USERNAME`: Admin username for authentication (default: `admin`)
* `ADMIN_PASSWORD_HASH`: Argon2id password hash. Generate with: `php -r "echo password_hash('yourpassword', PASSWORD_ARGON2ID);"`

**Environment-Specific Security Behavior:**

The API implements fail-closed authentication that requires `APP_ENV` to be explicitly set:

* **`development`** and **`test`**: Allow default password (`password`) if `ADMIN_PASSWORD_HASH` is not set (for convenience in testing)
* **`staging`** and **`production`**: Require `ADMIN_PASSWORD_HASH` to be a valid password hash (throws `RuntimeException` if missing)
* **Invalid or unset `APP_ENV`**: Throws `RuntimeException` and denies authentication

This ensures that production environments cannot accidentally use weak default credentials.

## CORS Configuration

* `CORS_ALLOWED_ORIGINS`: Comma-separated list of allowed origins for credentialed CORS requests (auth endpoints).
  Use `*` to allow all origins (not recommended for production with cookie-based auth).
  Example: `CORS_ALLOWED_ORIGINS=https://example.com,https://admin.example.com`

## Example Production Configuration

```bash
APP_ENV=production
API_PROTOCOL=https
API_HOST=mydomain.com
API_PORT=443
API_BASE_PATH=/api/v1/
JWT_ALGORITHM=HS256
JWT_EXPIRY=3600
JWT_REFRESH_EXPIRY=604800
JWT_SECRET=change-this-to-a-secure-random-string-in-production-minimum-32-chars
ADMIN_PASSWORD_HASH=CHANGE_ME_GENERATE_WITH_password_hash
ADMIN_USERNAME=admin
CORS_ALLOWED_ORIGINS=https://mydomain.com,https://admin.mydomain.com
```

## Authentication Endpoints and Protected Routes

**Protected Routes** (require JWT authentication via HttpOnly cookie or `Authorization: Bearer <token>` header):

* `PUT /data/{category}/{calendar}` - Create calendar data
* `PATCH /data/{category}/{calendar}` - Update calendar data
* `DELETE /data/{category}/{calendar}` - Delete calendar data

**Authentication Endpoints:**

* `POST /auth/login` - Authenticate with username/password, returns access and refresh tokens (also sets HttpOnly cookies)
* `POST /auth/refresh` - Refresh access token using refresh token (from cookie or request body)
* `POST /auth/logout` - Logout and clear HttpOnly cookies (stateless; clients should also discard any stored tokens)
* `GET /auth/me` - Get current authenticated user info (requires valid access token)

**Cookie-Based Authentication Details:**

* **Token precedence**: HttpOnly cookies are checked first; the `Authorization` header is used only as a fallback when no cookie is present
* **Cookie handling**: Browsers automatically send cookies with same-site requests when `credentials: 'include'` is set in fetch options.
  For cross-origin requests, the server must also return appropriate CORS headers (`Access-Control-Allow-Credentials: true`)
* **Cookie attributes**:
  * Access token: `SameSite=Lax`, `HttpOnly`, `Secure` (HTTPS only), path `/`
  * Refresh token: `SameSite=Strict`, `HttpOnly`, `Secure` (HTTPS only), path `/auth`
* **CSRF protection**: The `SameSite` attribute provides baseline CSRF protection by restricting when cookies are sent cross-site.
  `Lax` allows same-site requests and top-level cross-site navigations; `Strict` (used for refresh tokens) only allows same-site requests.
  For enhanced security in cross-origin scenarios, consider implementing additional CSRF tokens

For detailed implementation information, see [docs/enhancements/AUTHENTICATION_ROADMAP.md](docs/enhancements/AUTHENTICATION_ROADMAP.md).

## Client keys for browser components

Browser components (the React, jQuery and `liturgy-components-js` widgets, the Frontend) run in visitors' browsers and cannot hold a secret API key.
Each released component instead carries a **public client key**, which identifies the component and its version rather than a person.
It is safe to expose in page source, URLs and logs.

**What to send.** Add the key to read requests as the `client_key` query parameter:

```text
GET /calendar/nation/IT/2027?client_key=litclient_live_<64 lowercase hex characters>
```

Do not send it in a header: a custom header makes the browser preflight every distinct URL, while a query parameter keeps the request "simple".
The browser itself adds the `Origin` header, which page scripts cannot change; the API uses it to tell which website made the request.
`X-Api-Key` keeps its meaning for secret keys, and a secret key always wins over a client key. The `api_key` query parameter was removed in v6: it put secret keys
in addresses and logs, so it is now ignored. Send secret keys in the `X-Api-Key` header.

**Requests without `Origin`.** A client key is accepted only from a browser. When there is no `Origin` header, the browser's own headers say where the request came from:
`Sec-Fetch-Site: same-origin` is the API's own website (configured with `API_PROTOCOL`, `API_HOST` and `API_PORT`), and is recorded like any other website;
`Sec-Fetch-Mode: navigate` (somebody followed a link, such as an "Open in API" button) is accepted under the key with no website recorded; a browser that sends no
`Sec-Fetch-*` headers at all is accepted when its `Referer` names the API's own website. Anything else, including an `Origin` of `null`, is not a browser request for this purpose,
and its client key counts as invalid. A navigation from a page on the API's own host (`Sec-Fetch-Site: same-origin`) is recorded under that host's website, like other
same-origin requests; only cross-site navigations are recorded with no website. The WebSocket test server's requests are counted as `system` when it has a key.
A program can forge these headers, as it can `Origin`; the limits per IP still hold.

**Which requests count.** The key is read on `GET`, `HEAD` and `POST` (every `POST` on these routes is a read) on every route except `auth`, `admin`, `applications`,
`_ops` and `health`. `PUT`, `PATCH` and `DELETE` ignore it. A missing, unknown or revoked key, a request that does not look like it came from a browser, and a `test` key
when `APP_ENV=production` are all served anonymously while `REQUIRE_API_KEY` is off, exactly as before: none of these causes an error
(see "Requiring a key" below). A valid key can meet only the per-visitor
and per-website limits below (`429`), and any request from a blocked website gets `403`.

**Websites are recorded by host.** For a request with a valid key and a public `Origin`, the API records the website: the `Origin` host, lowercased, converted
to punycode, with a trailing dot and one leading `www.` removed. Scheme and port are ignored, so `https://parish.org`, `http://parish.org` and `https://www.parish.org`
are one website, while `parish.diocese.org` and `diocese.org` are two. Non-public origins (`localhost`, single-label names, private or reserved addresses) are served
with the client key allowance but never recorded. Each key may register at most `CLIENT_KEY_REGISTRATION_CAP` new websites an hour (default 200);
beyond that the request is still served under the key, with no website recorded, and a warning is logged. First and last seen times are kept, updated at most once a minute.

**Limits.** All limits are per hour, and the defaults can be changed in `.env`:

| Limit                         | Applies to                                                                                                                       | Default             |
|-------------------------------|----------------------------------------------------------------------------------------------------------------------------------|---------------------|
| `UNAUTHENTICATED_RATE_LIMIT`  | each IP address, without a key                                                                                                   | 10                  |
| `HEALTH_RATE_LIMIT`           | each IP address, for `GET /health` (a separate bucket)                                                                           | 600                 |
| `CLIENT_KEY_PER_IP_LIMIT`     | each IP address, with a valid client key (a separate bucket)                                                                     | 300                 |
| `SUBSCRIPTION_RATE_LIMIT`     | each IP address, for calendar subscriptions (ICS), without a key                                                                 | 300                 |
| `CLIENT_KEY_PER_SITE_LIMIT`   | each website, requests with a valid key only                                                                                     | 5000 (needs Redis)  |
| `CLIENT_KEY_REGISTRATION_CAP` | new websites one key may register                                                                                                | 200                 |
| `API_KEY_DEFAULT_RATE_LIMIT`  | each project key: the default, and the most a developer may choose; administrators raise a key with `PATCH /admin/api-keys/{id}` | 100                 |

Over a limit the API answers `429` with a `Retry-After` header. The `X-RateLimit-Limit`, `X-RateLimit-Remaining` and `X-RateLimit-Reset` headers describe the
per-visitor bucket and, like `Retry-After`, are listed in `Access-Control-Expose-Headers` so that browser code can read them. `OPTIONS` preflights are never counted.
A request without a key never meets the per-website ceiling; a site that drops the key falls back to the anonymous per-IP limit.
`GET /health` has its own per-IP allowance (`HEALTH_RATE_LIMIT`, default 600 an hour), independent of `UNAUTHENTICATED_RATE_LIMIT`, so monitors and the deploy check
neither use up the anonymous allowance nor are refused by it. Each `/health` request queries the database, and the anonymous allowance no longer bounds that load:
for a tighter bound, set `HEALTH_RATE_LIMIT` lower or limit `/health` upstream. Requests from a loopback address skip every rate limit, `HEALTH_RATE_LIMIT`
included: behind a proxy on the same host with `TRUST_PROXY_HEADERS=false`, all traffic arrives from loopback, so lowering it bounds nothing. There, set
`TRUST_PROXY_HEADERS=true` (so the client's forwarded address is used) or limit `/health` at the proxy.

**Blocking.** An administrator can block a website, or bulk-block the websites a key registered in a time window (the response to a registration burst), and can
revoke a key. A blocked website gets `403` on every request from its `Origin` on the key-checked routes, with or without a key. Apart from the `429` of the
client-key limits, which only requests with a valid key can meet, this is the only new error a caller can get. `OPTIONS` preflights are never blocked, and the `403`
is readable by the page: an origin listed in `CORS_ALLOWED_ORIGINS` has it reflected in `Access-Control-Allow-Origin`, with credentials; any other origin gets `*`.
The admin routes are documented in the OpenAPI schema under the "Admin - Client Keys" tag:

* `GET /admin/client-keys`, `POST /admin/client-keys`, `POST /admin/client-keys/{id}/revoke`, `GET /admin/client-keys/{id}/usage`
* `GET /admin/installations`, `POST /admin/installations/{id}/block`, `POST /admin/installations/{id}/unblock`, `POST /admin/installations/bulk-block`,
  `GET /admin/installations/{id}/usage`

**Minting a key.** Use the script (or `POST /admin/client-keys`); the plaintext key is shown once and stored only as a SHA-256 hash:

```bash
php scripts/mint-client-key.php --component=liturgy-components-js --version=1.2.0 [--test] [--notes="text"]
```

To use one key against several databases (for example `dev` and v6), register the existing key in each of them. The environment is read from the key,
so `--test` is refused alongside `--key`; a malformed key, or one already present (active or revoked), exits with code 1 and changes nothing. Only the key prefix
is printed, never the key. A key passed on the command line lands in your shell history, so prefer reading it from an environment variable:

```bash
php scripts/mint-client-key.php --component=liturgy-components-js --version=1.2.0 --key="$LITCAL_CLIENT_KEY"
```

Keys have the form `litclient_live_` or `litclient_test_` followed by 64 lowercase hex characters. `test` keys are ignored when `APP_ENV=production`,
so a key leaked from a test build cannot register production websites.

**Project keys.** The project's own UIs use a secret key (`litcal_live_` or `litcal_test_` plus 32 lowercase hex characters) held by the system application
"LitCal Official UIs". `scripts/mint-official-key.php --name=LABEL` mints one (printed once). Like the client script, `--key` registers an existing key instead
(never printed back; `--owner` is stored as the application's owner, needed only when the application does not exist yet), and `--if-absent` lets a setup run it on
every start: when the key is already registered and usable (active, not revoked, not expired) and is the one meant, it says so and exits 0, changing nothing. "The one
meant" is a key under the official application, or for the client script a key registered for the same `--component` (a different `--version` is noted, not an error).
A key that is revoked or expired, under another application, or for another component exits 1 with the reason; so does any key already present without `--if-absent`.
`--if-absent` is accepted with `--key` only, on both scripts:

```bash
php scripts/mint-official-key.php --name=local-stack --owner=local-stack --key="$LITCAL_API_KEY" --if-absent
php scripts/mint-client-key.php --component=local-stack --version=dev --key="$LITCAL_CLIENT_KEY" --if-absent
```

**Redis is optional.** Recording websites, blocking and the per-visitor limit need only the database (and the file-based rate limiter). With Redis available
through `ext-redis` (phpredis 5 or later), the API also enforces the per-website ceiling and collects daily usage counts, which are flushed to the database every five
minutes. Without Redis there is no per-website ceiling and no usage counts (each is logged once per process); everything else works.

**Usage statistics.** `GET /statistics` gives anyone holding a key the project's usage totals: the first day counted, the number of applications and of
websites (with those seen in the last 30 days), and requests per month split into `external`, `own` (the project's own pages) and `subscriptions`. It names no
application, website or owner and is served with `Cache-Control: private, max-age=3600`; without a database it answers `503`. `GET /admin/statistics?days=`
(1 to 365, default 30) is for administrators: requests per application (heaviest first), per client-key component and per route, plus subscriptions, anonymous
requests and those counted under keys that no longer exist.

## Requiring a key

From v6, a deployment can require a key on data requests by setting `REQUIRE_API_KEY=true` (`1`, `yes` and `on` work too).
Unset, empty, `false`, `0`, `no` and `off` leave it off, the default.
Get a key from the developer dashboard:

* a **project key**, secret, for servers and scripts: send it in the `X-Api-Key` header. Its hourly limit defaults to `API_KEY_DEFAULT_RATE_LIMIT` (100), which
  is also the most a developer may choose (a larger value is refused with `400`); an administrator can set a higher one with `PATCH /admin/api-keys/{id}`
  (body `{"rate_limit": n}`, up to 2147483647), and finds the key's id in `keys` on `GET /admin/applications/{uuid}`;
* a **client key**, public, for code running in a web page: send it in the `client_key` query parameter (see above).

With the switch on, every request on the key-checked routes needs one of them, except:

| Request                                                                                      | Why it stays open                                                      |
|----------------------------------------------------------------------------------------------|------------------------------------------------------------------------|
| A calendar subscription: `GET` on a calendar route as ICS                                    | calendar apps cannot send a key; an invalid key sent anyway is ignored |
| `GET` or `HEAD` on `/schemas` without a key                                                  | JSON Schema tools fetch these addresses directly                       |
| `PUT`, `PATCH`, `DELETE` without a key on `data`, `tests`, `temporale`, `missals`, `decrees` | writes there need a signed-in user instead, as before                  |
| `OPTIONS`, `/health`, `/auth`, `/admin`, `/applications`, `/_ops`                            | they have their own checks                                             |

Anything else without a key, or with a key that is unknown, revoked or expired, or with a client key sent from outside a web page, gets `401` as
`application/problem+json`, readable from any page. If `DEVELOPER_DASHBOARD_URL` is set, the message ends with "Get a key at" that address.
A refused request uses up no rate limit and is not counted. Requests from the loopback address need a key like any other.
A key that cannot be checked because the database is down is served, under the per-IP limit: an outage must not take every consumer down.
What can be checked without the database still is: a client key that is malformed, sent from outside a web page, or a `test` key in production, is refused.
The switch needs a database: switched on without `DB_HOST`, `DB_NAME`, `DB_USER` or `DB_PASSWORD`, every data request gets `503`, and so does `GET /health`,
so a misconfigured deployment is noticed at once.

**Announcing the date.** While the switch is off, `API_KEY_REQUIRED_FROM=YYYY-MM-DD` (midnight UTC) adds `Deprecation: @<Unix time>` and
`Sunset: <HTTP date>` headers with that date to the answers the switch would refuse, and to no others. Both are listed in `Access-Control-Expose-Headers`.

`GET /health` reports the settings in its `api_keys` block: `required` is `true` or `false`, and `required_from` the date or `null`. A value that
cannot be read is reported as `misconfigured`, and is treated as off (for the switch) or ignored (for the date). A `misconfigured` switch also makes
`GET /health` answer `503`, so that a release meant to require keys does not go out open unnoticed.

# Translations

<a href="https://translate.johnromanodorazio.com/engage/liturgical-calendar/">
    <img src="https://translate.johnromanodorazio.com/widgets/liturgical-calendar/-/open-graph.png" alt="Translation status" />
</a>

# Testing

To test the API locally, first install all package dependencies with `composer install`.

## Static analysis

To run static analysis tests, run `composer analyse`. You can even run this within VSCode's terminal,
and have clickable links to the interested lines in the source code, if you create a `phpstan.neon` file in the root directory
alongside the `phpstan.neon.dist` file. For VSCode running under WSL, `phpstan.neon` should look like this:

```yaml
includes:
    - phpstan.neon.dist

parameters:
    editorUrl: 'vscode://vscode-remote/wsl+Ubuntu-24.04/%%file%%:%%line%%'
```

Replace `Ubuntu-24.04` with the name of your WSL distribution.
For other code editors, see the [PHPStan documentation here](https://phpstan.org/user-guide/output-format#opening-file-in-an-editor).

## Integrity checks web interface

There is a web interface that allows to run a number of integrity checks on the data output by the various routes.
This interface has its own repository [Liturgical-Calendar/UnitTestInterface](https://github.com/Liturgical-Calendar/UnitTestInterface).

You should clone this repository, and run `composer install` within the cloned repository folder.

This web interface communicates with a Web Socket backend included in the API repository.
In order to launch the WebSocket server, you can use <kbd>CTRL</kbd>+<kbd>SHIFT</kbd>+<kbd>B</kbd> (`litcal-tests-websockets`) from VSCode,
in the Liturgical Calendar API repository.

Then launch the web interface with <kbd>CTRL</kbd>+<kbd>SHIFT</kbd>+<kbd>B</kbd> (`litcal-tests-webui`) from VSCode,
in the UnitTestInterface repository.

To have all of the launch tasks available without having to open separate instances of VSCode,
it can be convenient to create a `LiturgicalCalendar.code-workspace` file outside of either repository folder,
and add both repository folders to it. For example:

```json
{
        "folders": [
                {
                        "name": "LiturgicalCalendarAPI",
                        "path": "LiturgicalCalendarAPI"
                },
                {
                        "name": "LiturgicalCalendarFrontend",
                        "path": "LiturgicalCalendarFrontend"
                },
                {
                        "name": "UnitTestInterface",
                        "path": "UnitTestInterface"
                }
        ]
}
```

This will include the API repository, the frontend website repository, and the test interface repository all in the same workspace.
If you run `code LiturgicalCalendar.code-workspace` from the command line in WSL, you will open the whole workspace in VSCode,
with all of the folders for each repository and all of the launch tasks available in a single VSCode instance.

## Unit tests

A few Unit Tests are available for testing the various API routes and their available operations and parameters.

To run unit tests, run `composer test`.

# Changelog

See [CHANGELOG.md](CHANGELOG.md).
