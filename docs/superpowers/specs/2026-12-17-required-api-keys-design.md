# Required API keys and usage statistics (v6.0)

**Status:** approved (2026-12-17).
**Size:** a project: full design.
**Issues:** #707 (enforcement), #630 (usage analytics, partly), liturgy-components-js#94. Builds on #1090 (client keys) and the open pull requests #1094 and
LiturgicalCalendarFrontend#660 (websites per component).

## Why

Anyone can call the API without saying who they are, so we cannot tell which applications use it, warn their developers before a breaking change, or stop one abuser
without harming others. BibleGet solved this by requiring a key on every data request. LitCal does the same from v6.0, which is released once this works. The maintainer
also wants to see how many applications have registered and how many requests the API serves by month and year.

## Goals

- From v6.0, every data request carries a key, except calendar subscriptions and the requests listed under "What stays open".
- Subscribing to a calendar stays as it is: copy an address, paste it into a calendar app. No key, no account.
- The frontend, the test interface, and local development each have their own key.
- A public page shows registered applications, websites, and requests by month and year. An administrators' page adds names and the heaviest users.

## Non-goals

- Changes to v5. It stays online, open, and uncounted.
- Read permissions per resource for keys (#1050), or writing with a key: writes keep requiring a signed-in user.
- Paid plans, latency or error metrics, usage per calendar or country.
- Site owners claiming their website (#1091).
- Moving other consumers (Alexa, WordPress and so on) to v6. Each does so in its own issue, with its own project key.

## Anti-goals

- A subscription in somebody's calendar that stops updating because of keys or limits.
- A secret key reaching a browser.
- Storing IP addresses to produce statistics.
- A visitor to the website meeting a key error.
- Breaking, without notice, the websites that use `/api/dev` today.

## How it works today

- `ApiKeyMiddleware` reads a secret key (`X-Api-Key`, or the deprecated `api_key` query parameter). A missing or invalid key continues anonymously.
- `ClientKeyMiddleware` reads a public key (`?client_key=litclient_…`) from browser components and records the website from `Origin`. Without an `Origin`, the key is
  ignored and the request is anonymous.
- `ApiKeyRateLimitMiddleware` limits per secret key, per IP for client keys (300 an hour), or per IP for anonymous requests (default 10 an hour, 100 on staging).
- These run on every route except `auth`, `admin`, `applications`, `_ops` and `health`. `/health` has a per-IP limit of its own (`HEALTH_RATE_LIMIT`,
  600 an hour), apart from the anonymous allowance, so monitors and the deploy check cannot use that up.
- Developers register applications in the frontend's developer dashboard; an administrator approves them; they then create keys.
- `scripts/mint-official-key.php` creates system keys (`is_system`). The test interface already uses one, through its own small server-side relay (`api-proxy.php`).
- Website requests are counted per day in Redis and flushed to `installation_usage_daily` by a `litcal-jobs` job. Secret-key requests write one `audit_log` row each,
  with the IP address. Anonymous requests are not counted.
- `/api/dev` is the staging deployment, but it is also in public use: both component libraries default to it and their READMEs recommend it. Two days of logs show
  requests from parish websites, apps and scripts there.

## Approaches

### How the frontend's pages identify themselves

The frontend's pages call the API from the visitor's browser, where a key cannot be secret.

1. **A public client key in the browser, a system key on the server (chosen).** Pages use a `frontend` client key; the frontend's own PHP calls
   use its system key. Client keys fail today on the production site only because the site and the API share an address, and browsers omit `Origin` on such `GET`
   requests. They do send `Sec-Fetch-Site: same-origin`, so the API can accept that instead. One small API change and nothing new to run.
2. **A server-side relay that adds the system key.** This was proposed in the conversation before the `Sec-Fetch-Site` option was found. The key stays secret, but the
   relay itself is open to anybody, so it needs its own limits; it adds a PHP request to every API call; and links shown to visitors must bypass it.

Both need the pages' requests adapted. The first protects just as well, because in both cases what a visitor can do is limited per IP address.

### How requests are counted

1. **Daily totals per key, route and kind (chosen).** Small, no IP addresses, months and years are sums. Cannot answer questions not planned for.
2. **One row per request, summarised monthly (BibleGet).** Most detail, but large tables and a clean-up job.
3. **The web server's logs.** Would include v5, but only about two days are kept and they do not say who holds a key.

### Calendar subscriptions

Decided by the maintainer: **no key**. A shared key in the address adds nothing, and personal addresses would force subscribers to create an account. Accepted cost: a
program can read calendars without a key by asking for the calendar format. Subscriptions are counted separately, so this would show.

## Design

### The switch

`REQUIRE_API_KEY` (default `false`). Off: exactly today's behaviour. On: the rules below. It needs a database: switched on with none configured, data routes answer `503`
naming the missing setting, so a misconfigured release is noticed at once instead of launching open.

| Deployment  | Setting                                                                                   |
|-------------|-------------------------------------------------------------------------------------------|
| `/api/v6`   | On from its first day. Nobody uses v6 yet, so nobody is cut off                           |
| `/api/dev`  | Off until a date announced when v6.0 is released, three months later (see "Moving `dev`") |
| `/api/v5`   | Does not have it                                                                          |
| Local stack | Off unless the developer turns it on                                                      |

Two health checks call `/calendars` and would fail with the switch on: the one at the end of the API's deploy workflow, and the API container's in the frontend's
`docker-compose.yml`. Both move to `/health`.

### What counts as a key

| Request carries                               | Accepted when                                                          |
|-----------------------------------------------|------------------------------------------------------------------------|
| Project or system key in `X-Api-Key`          | active, and its application is approved                                |
| Client key in `client_key`                    | active, the method reads, and the request comes from a browser (below) |
| A signed-in user's `PUT`, `PATCH` or `DELETE` | as today: the sign-in and permission checks decide; no key needed      |

The `api_key` query parameter is removed in v6: it put secret keys in addresses and logs, and subscriptions, its only good use, need no key. When sent it is ignored.

Anything else gets `401` as `application/problem+json`, with the usual CORS headers. The text distinguishes "no key" from "unknown, revoked or expired key", says how to
get one, and links to the developer dashboard. An invalid key is refused even if the request would otherwise be open, except on
subscriptions, where it is ignored. A valid key on a subscription request is used as anywhere else (its own limit, counted under the key), because the test interface
fetches many calendars in that format.

### What stays open

- **Calendar subscriptions:** `GET` on the calendar routes when the response format resolves to ICS, whether by `return_type=ICS` or by `Accept`. The same code
  that picks the format decides, so the two cannot disagree. All other formats need a key.
- **`/schemas`:** JSON Schema tools fetch these addresses directly.
- `OPTIONS` preflights, `/health`, `/auth`, `/admin`, `/applications`, `/_ops`: unchanged, they have their own checks.

Requests from loopback need a key like any other, although the rate limiter exempts them: with proxy headers trusted, a caller could claim to be `127.0.0.1`. The API's
request handlers no longer call the API over HTTP, and the WebSocket test server has its own key.

Blocking a website (#1090) applies to open requests too.

### Client keys without `Origin`

When `Origin` is absent, a client key is accepted if the browser's own headers say where the request came from:

- `Sec-Fetch-Site: same-origin`: the website is the API's own configured host, recorded like any other website.
- `Sec-Fetch-Mode: navigate` (somebody opened a link, such as the API explorer's "Open in API" button): accepted and counted under the key, with no website.
- No `Sec-Fetch-*` headers at all (browsers from before about 2023): `Referer` is used if its host is the API's own, as for `same-origin`.

Otherwise it is refused when keys are required, and anonymous when not. Like `Origin`, a non-browser program can forge these. That risk was accepted in #1090; the limits
per IP still hold.

If a key's hourly registration cap for new websites is reached, the request is served under the key with no website recorded, rather than refused: a burst of fake
websites must not lock out real ones.

### Limits

| Who                                                     | Limit an hour                                                         |
|---------------------------------------------------------|-----------------------------------------------------------------------|
| Project key                                             | the key's own: 1 000 by default, as BibleGet (see below)              |
| System key                                              | effectively none, as today                                            |
| Client key                                              | 300 per IP, 20 000 per website, as today                              |
| Subscriptions                                           | new: `SUBSCRIPTION_RATE_LIMIT`, default 300 per IP, in its own bucket |
| `/schemas` and, with the switch off, anonymous requests | `UNAUTHENTICATED_RATE_LIMIT` per IP                                   |

Today a developer can ask for any hourly limit when creating a key. From now on `API_KEY_DEFAULT_RATE_LIMIT` (1 000) is also the most a developer can choose, and only an
administrator can set a higher one, through a new `PATCH /admin/api-keys/{id}`. Existing keys keep their limit.

Subscriptions need their own limit because services such as Google Calendar fetch many people's subscriptions from a few addresses. In two days of logs the busiest address
made 8 subscription requests in an hour.

### When the database is down

A key that cannot be checked is not an invalid key. Reads are then served under the anonymous per-IP limit, and the failure is logged. The data is public, and an outage
must not take every consumer down.

### Counting

One table, `usage_daily`: `day` (UTC), `source`, `credential_id`, `route`, `requests`; unique on the first four.

- `source`: `project`, `system`, `client`, `subscription`, or `anonymous`. `credential_id` is the key's id, or empty for the last two.
- `route`: the first path segment (`calendar`, `events`, …), never parameters.
- Counted: requests that were answered, including `304`. Not counted: `OPTIONS`, refusals (`401`, `403`, `429`), server errors, and the API's calls to itself.
- It uses the existing Redis hash and flush job, next to `installation_usage_daily`, which keeps the split by website. Without Redis nothing is counted, and `/health`
  says so.
- Counting does not depend on the switch, so staging shows figures as soon as it is deployed.

The `audit_log` row written for every secret-key request is removed, because these totals replace it without the IP address. Existing `api_request` rows are deleted by the
migration. All other audit entries stay.

Figures belong to one database: production starts at v6.0 with none, and staging's are never mixed in.

### Statistics routes

| Route                   | Who            | Returns                                                                                                                                                                                                   |
|-------------------------|----------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `GET /statistics`       | any key        | `since` (first counted day); `applications` (approved, not counting our own); `websites` (total, active in 30 days, blocked ones left out); `requests.monthly`: month, `external`, `own`, `subscriptions` |
| `GET /admin/statistics` | administrators | the window's requests per application, per component and per route, with names, owners' ids and last use                                                                                                  |

`own` is the project's own traffic: system keys and the `frontend` client key. Showing it apart keeps the public figure honest. With the switch off, anonymous requests
count as `external`. Names of applications and websites never appear in the public answer. Both answers may be cached for an hour. `GET /admin/installations/summary`
(#1094) stays as it is.

### Frontend

- **Server-side calls:** `LITCAL_API_KEY` (the system key) in the environment, sent as `X-Api-Key` by `src/ApiClient.php` and by any other server-side call that reads a
  keyed route. The embedded PHP example passes it through the HTTP client it injects into the components library. It must never reach a page's source.
- **Browser calls:** `LITCAL_CLIENT_KEY`, printed in the page configuration. The library receives it from its new option; the pages' own `fetch` calls to keyed read routes
  add it through one shared helper. Calls to `auth`, `admin` and `applications`, and writes, do not need it.
- **API explorer (homepage):** the address shown to visitors has no key and says that one is needed, linking to the developer dashboard. The button that opens it adds the
  client key.
- **Subscription addresses (usage page):** unchanged, without a key.
- **Examples:** the browser examples use a client key of their own (`examples`), with a comment telling developers to replace it.
- **Public page `statistics.php`**, linked from the menu: three figures (applications, websites, requests since the start), a chart by month, totals by year, and the same
  figures as tables. Subscriptions and our own traffic are shown apart. Translated like the other pages.
- **Admin page (#660):** adds applications and their requests, the heaviest users first.

### Component libraries

- `liturgy-components-js`: an optional `clientKey` when the API client is created, added to every request as `client_key`. The documentation says that this key is public
  and that a secret key must never be put there (#94). A new minor release.
- `liturgy-components-php`: already accepts an HTTP client, so a project key can be sent today. Add an `apiKey` option and document it.
- **The key is built into each release** as the default, so a site only has to upgrade; `clientKey` overrides it. Nothing to register: the website is recorded
  automatically.
- **One key, every deployment.** A release is used against `dev` and v6, which have separate databases. `scripts/mint-client-key.php` gains a way to register an existing
  key, so the same public key is valid in both. The same goes for the examples' key, as one commit is deployed to staging and production.
- **Default address:** the releases with key support default to `/api/v6`, not `/api/dev`. They are therefore published right after v6.0, and tested before it with the
  address set by hand.

### Local development

- **Local stack:** it creates its own system and client keys on first start and passes them to the frontend and the test interface, so a fresh checkout works with the
  switch on or off. They exist only in that database.
- **Calling staging from a local machine:** a system key named for the purpose, kept outside the repositories like BibleGet's. Client keys already work from `localhost`.

### Documentation

OpenAPI gains both key types, the `401` answers and the new routes. The README and the changelog explain how to get a key and what needs none. The developer dashboard
explains which of the two kinds a developer needs.

## Moving `dev`

1. v6.0 is released, and the libraries' new releases default to it.
2. The date is announced in the changelog, on the website and in the libraries' READMEs. From then until the date, keyless answers from `/api/dev` carry a `Deprecation`
   and a `Sunset` header with the date.
3. The websites seen in the logs are contacted where an address can be found.
4. On the date, the switch is turned on for `dev`.

## Order of work

Each step is a pull request (or a few) that can go live on its own, because the switch stays off on `dev`.

1. **API:** finish and merge #1094; then counting, the switch, the browser-header rules, the limits, the statistics routes, the health checks.
2. **`liturgy-components-js` and `-php`:** key options, as pre-releases.
3. **Frontend and test interface:** keys in the environment and in the pages, the explorer, the local stack, the examples.
4. **Statistics pages:** the public page, and #660 extended.
5. **Rehearsal:** deploy a `v6.0-rc1` tag by hand to `/api/v6`, with the switch on and production's own database, sign-in, permissions and jobs, as the release checklist
   describes. Point the staging frontend at it for the tests below.
6. **Release v6.0** and the production frontend, then the library releases, then "Moving `dev`".

Developers get v6 keys from the production site's dashboard, which opens with v6.0. There is no overlap to manage: they keep using v5 until they have one.

## Done when

- With the switch on: each data route answers `401` without a key, and `200` with a project key, a system key, or a client key from a browser.
- A subscription address without a key works in Google Calendar and in an Apple calendar app.
- Every page of the frontend works signed out and signed in, on staging (different address from the API) and on an address shared with the API, as production is.
- A site with an already released library version still works against `/api/dev`.
- The same client key works against `dev` and v6.
- No system key appears in any page or script sent to the browser.
- The public totals equal the sum of the daily counts for a test run of known size.
- With the switch off, existing tests pass unchanged, except those for the removed `api_key` parameter and audit rows.

## Accepted risks

- Public client keys can be copied, and `Origin` and `Sec-Fetch-*` forged outside a browser. The answer is operational: limits, blocking, and a new key in the next release.
- Calendars can be read without a key in the calendar format.

## Left to the builder

- Class names, whether the check is its own middleware, and how the resolved format reaches it.
- How the usage hash and its flush are shared with the existing website counts.
- The chart's implementation, reusing what the frontend already loads.
- How the local stack hands the created keys to the other containers.
