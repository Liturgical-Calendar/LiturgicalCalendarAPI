# Public client keys for browser components, with websites recorded by Origin

**Status:** draft, awaiting approval (2026-12-06).
**Size:** a project: full design.
**Issue:** #1090. Follow-ups: #1091 (site owners claim their website), #707 (enforcement phases).

## Why

The browser components (`liturgy-of-the-day-react`, `liturgy-components-js`, the jQuery plugin, the Frontend) run in
visitors' browsers, so they cannot hold a secret API key. Today we cannot tell which websites embed them, and the
only lever against a misbehaving site is the per-IP limit, which a site's visitors each get separately. Once #707
starts requiring keys, these components need a sanctioned way in.

BibleGet's v4 design (`BibleGet-I-O/endpoint`, `docs/superpowers/specs/2026-11-17-api-keys-installations-design.md`)
solves this for its plugins with public client keys plus per-installation tokens. In a browser a token is readable by
anyone, so this design keeps the public client key and identifies the website by the `Origin` header, which a browser
sets itself and page scripts cannot change.

## How it works today

- `ApiKeyMiddleware` reads a secret key from `X-Api-Key` (or the deprecated `api_key` query parameter), validates it
  against `api_keys` (SHA-256 hash, 20-character prefix) and attaches it to the request. No key or an invalid key
  continues anonymously: there is no enforcement yet.
- `ApiKeyRateLimitMiddleware` limits per key (`rate_limit_per_hour`) or per client IP (`UNAUTHENTICATED_RATE_LIMIT`,
  default 10 an hour), using the file-based `RateLimiter`, which stores one timestamp per request in a sliding window.
  Preflight `OPTIONS` requests are charged like any other.
- The key check skips `auth`, `admin`, `applications`, `_ops` and `health`; `/health` still gets the per-IP limit.
- `X-RateLimit-*` headers are set but not listed in `Access-Control-Expose-Headers` (`Router.php`), so browser code
  cannot read them.
- Redis is already in production use (outbox streams, `Health`, several admin handlers) through `RedisConnection`.
- Two existing defects found on the way: the audit log of key usage never runs (an `is_int` guard in
  `ApiKeyMiddleware` against UUID string ids), and `ApiKeyRepository::validate()` writes `last_used_at` on every
  request.

## Goals

- Each released browser component carries a public client key; the API records every public website that uses it,
  with first and last seen dates and daily request counts per key.
- An administrator can revoke a client key, block a website, and bulk-revoke the websites a key registered in a time
  window (the response to a registration burst).
- A per-website ceiling stops one site from draining the API, without ever limiting a normal site's visitors.
- Visitors of a site using a valid client key get a per-visitor allowance suited to browsing, above the anonymous 10
  an hour.
- Browser code can read the rate-limit headers; preflights stop counting against the quota.

## Non-goals

- Enforcing keys (#707). This design only makes client keys ready to count as credentials when #707 lands.
- Site owners claiming a website, contacts, custom per-site limits (#1091).
- Changing the components. Each consumer adopts the key in its own issue (react #26, and the others).
- Identifying websites from `Referer` when `Origin` is missing.

## Anti-goals

- Any caller that works today getting an error it did not get before, except a website an administrator blocked.
- A popular parish site's visitors hitting the per-website ceiling in normal use.
- A database write on every request to record usage.
- Changing how secret `api_keys` behave.

## Approaches

1. **Separate `client_keys` and `installations` tables, ported from BibleGet (chosen).** Client keys have their own
   lifecycle (one per component release, minted by an administrator, revoked when abused), and an installation is a
   website, not an application owned by a developer. Most of BibleGet's code ports almost unchanged (`SiteUrl` and
   its tests, the throttled touch, the admin handlers). Cost: a second key table next to `api_keys`.
2. **A public kind of `api_keys` under an `is_system` application.** Reuses the developer pages and key admin.
   But `rate_limit_per_hour` would then cap every website together, `validate()`'s per-request write would hit the
   hottest key in the system, and websites would still need their own table. Rejected.
3. **No keys: record the `Origin` of all anonymous requests.** Simplest, but it cannot tell our components from any
   other script, gives no per-release lever, and nothing for #707 to accept as a credential. Rejected.

**Key transport (decided).** The component sends the key as a query parameter, `?client_key=litclient_live_…`, not in
`X-Api-Key`. A custom header makes the browser send a preflight for every distinct URL (calendar × year × locale) per
visitor, roughly doubling traffic. A query parameter keeps the request "simple", so there is no preflight, and the
browser still sends `Origin`. The key is public by design, so its appearing in URLs and logs costs nothing. `api_key`
stays reserved for secret keys, with its deprecation warning. This saves the preflight only for components that send
simple `GET`s (liturgy-of-the-day-react, the jQuery plugin); `liturgy-components-js`'s `ApiClient` `POST`s JSON, so it is
preflighted anyway, and for it what matters is that preflights stop counting against the quota.

## Design

### Keys

- Format `litclient_{live|test}_` + 64 lowercase hex characters, stored as SHA-256 hash plus the first 20 characters,
  like `api_keys`.
- One key per component release: the row records `component` (for example `liturgy-of-the-day-react`) and
  `component_version`.
- `live` keys work everywhere. `test` keys are ignored when `APP_ENV=production`, so a key leaked from a test build
  cannot register production websites.
- Minted by `scripts/mint-client-key.php --component=… --version=… [--test]` (modelled on `mint-official-key.php`) or
  the admin route; the plaintext is shown once.

### Schema (one Doctrine migration, raw SQL like the others)

- `client_keys`: `id` UUID, `key_hash` unique, `key_prefix`, `environment` (`live`|`test`), `component`,
  `component_version`, `notes`, `is_active`, `created_at`, `created_by`, `revoked_at`, `revoked_by`,
  `revoked_reason`, `registration_cap_per_hour` (nullable, default from env).
- `installations` (one row per website): `id` UUID, `host` unique (the website's host name, see below),
  `first_client_key_id`, `last_client_key_id`, `first_seen_at`, `last_seen_at`, `is_blocked`, `blocked_at`,
  `blocked_by`, `blocked_reason`.
- `installation_usage_daily`: `installation_id`, `client_key_id`, `day`, `request_count`; primary key on the first
  three. This is where "which component version does this site use" and the usage stats come from.
- `installation_origins`: `installation_id`, `origin` (normalised `scheme://host[:port]`), `first_seen_at`,
  `last_seen_at`; unique on `origin`. The exact origins a website was seen under, for the admin view.

**A website is a host name (decided).** The host from `Origin`, lowercased, IDN to punycode, with one leading `www.`
removed; scheme and port are ignored. So `https://parish.org`, `http://parish.org` and `https://www.parish.org` are
one website, `parish.org`. Other subdomains stay separate: `diocese.org` and `parish.diocese.org` are two websites, as
a diocese hosting parish subsites would want. A website is one row whatever key or origin it uses, so blocking it
holds across its origins and across component releases.

### Request flow (`ClientKeyMiddleware`, right after `ApiKeyMiddleware`, same skipped prefixes)

1. If a secret key was attached, or there is no `client_key` parameter, do nothing.
2. Validate the format, then look the key up. Unknown, revoked, or `test` in production: log at info and continue
   anonymously, exactly as an invalid secret key does today.
3. Only read requests count: `GET` and `HEAD` on every route the key check runs on (all but `auth`, `admin`,
   `applications`, `_ops`, `health`), including `/lectionary`, `/tests`, `/metadata`, `/temporale` and `/`, plus `POST`
   where a route uses it to read (`/calendar…`, `/data`, and any other whose `POST` is a read). `PUT`, `PATCH`,
   `DELETE` and write `POST`s ignore the key. *(My call: a fixed list would miss reads the Frontend already makes.)*
4. Read `Origin`. Missing or `null`: continue anonymously. Otherwise normalise it with the ported `SiteUrl`
   (lowercase host, IDN to punycode, default ports dropped) and derive the website's host as above.
5. Non-public origins (`localhost`, single-label names, non-public TLDs, `home.arpa`, non-global IP literals) are
   served with the client-key allowance but never recorded or counted per website, so local development works.
6. Public origin: find or create the installation for its host, and record the origin in `installation_origins`.
   Creating an installation is subject to the key's registration cap (default `CLIENT_KEY_REGISTRATION_CAP=200` new
   websites an hour per key); over the cap, the request is served anonymously and a warning is logged with the key
   prefix. Update `last_seen_at` / `last_client_key_id`, and the origin's `last_seen_at`, at most once a minute
   (conditional `UPDATE … WHERE last_seen_at < now() - interval '1 minute'`, as in BibleGet).
7. Attach `client_key` (`id`, `component`, `component_version`) and `installation` (`id`, `host`, `origin`) to
   the request.

**Blocking.** A blocked website is refused with `403` and a JSON problem body naming the reason, for every request
whose `Origin` has that website's host, with or without a client key: otherwise the site could just drop the key.
For a request without a key this is the only new error; a keyed request can also get `429` from the client-key limits
(below). The check runs on every request with a public `Origin`, so the blocked-host set is
cached (Redis set, or APCu; builder's call), not queried per request. *(My calls:)* the block applies on the routes the
key check runs on; `OPTIONS` preflights are never blocked, so the browser makes the real request and the page's code can
read the `403` body (which carries the usual CORS headers); with no database configured there are no installations and
so no blocks.

### Rate limits

- **Per visitor.** A request with a valid client key is limited per IP at `CLIENT_KEY_PER_IP_LIMIT` (default 300 an
  hour), in a bucket separate from the anonymous one. Requests without a key keep `UNAUTHENTICATED_RATE_LIMIT`.
- **Per website.** A ceiling of `CLIENT_KEY_PER_SITE_LIMIT` (default 20 000 an hour) against abuse, counted in
  Redis as a fixed hourly window (`INCR` + `EXPIRE`). It counts only requests with a valid key from that website,
  so a keyless caller never gets a new `429` *(my call, from the anti-goals; a site that drops the key falls back to
  the anonymous per-visitor limit)*. It does not use the file-based `RateLimiter`, whose one-timestamp-per-request
  storage does not scale to that count. Over the ceiling: `429` with `Retry-After`. If Redis is unavailable,
  the per-website ceiling is skipped (logged once per process) and the per-visitor limit still applies.
- **Preflights.** `OPTIONS` requests are no longer counted in any bucket.
- **Headers.** `X-RateLimit-Limit`, `-Remaining`, `-Reset` describe the per-visitor bucket (the one a browser can act
  on) and are added to `Access-Control-Expose-Headers`.

### Usage counts

Each served request with an installation (not one refused with `403` or `429`) increments a Redis hash field
(`litcal:client-usage:{YYYY-MM-DD}` → `{installation_id}:{client_key_id}`). A `litcal-jobs` job flushes the hashes
into `installation_usage_daily` every five minutes with an upsert, and drops hashes older than two days once
flushed. Without Redis, counts are not collected (logged once); installations are still recorded.

### Admin (OIDC admin, under `/admin`, in the existing Router admin block)

| Route                                         | Does                                                                     |
|-----------------------------------------------|--------------------------------------------------------------------------|
| `GET /admin/client-keys`                      | List keys with component, version, status, website count                 |
| `POST /admin/client-keys`                     | Mint a key; returns the plaintext once                                   |
| `POST /admin/client-keys/{id}/revoke`         | Revoke a key (reason required)                                           |
| `GET /admin/installations`                    | List websites; filter by key, component, blocked, first seen since/until |
| `POST /admin/installations/{id}/block`        | Block a website (reason required)                                        |
| `POST /admin/installations/{id}/unblock`      | Unblock it                                                               |
| `POST /admin/installations/bulk-block`        | Block the websites a key first registered between two times              |
| `GET /admin/installations/{id}/usage`         | Daily counts, per key                                                    |
| `GET /admin/client-keys/{id}/usage`           | Daily counts summed over its websites                                    |

Every mutation writes to `audit_log`. An admin page in the Frontend is out of scope.

### Documentation

- OpenAPI: the `client_key` query parameter on the public read routes, the `403` for blocked websites, the admin
  routes.
- README: a section on client keys for component authors and on what a site owner sees.

## Related fixes (separate commits in the same PR)

- The audit-log guard in `ApiKeyMiddleware`: accept the UUID string ids, so secret-key usage is logged.
- Throttle `api_keys.last_used_at` to once a minute, as installations are.

## Accepted risks

- Non-browser callers can send any `Origin` and copy any public key, so website counts can be inflated and the
  per-website ceiling evaded. The response is operational, as in BibleGet: watch for registration bursts, bulk-block,
  and ship a new key with the next release.
- Same-origin requests carry no `Origin`, so a component served from the API's own host is not recorded. None is today.

## Delivery

Branch `feat/client-keys` off `development`, one PR. Verified by unit tests (`SiteUrl`, key format, middleware
decisions, registration cap, blocking, rate-limit buckets, usage flush) and route tests for the admin endpoints and
the read routes with and without a key, plus `composer analyse`, `composer lint`, `composer lint:openapi`.

## Left to the builder

- Whether `ClientKeyMiddleware` is its own class or the client-key branch of `ApiKeyMiddleware`.
- How the blocked-host set is cached and invalidated on block or unblock.
- That `client_key` never changes calculation parameters or engine cache keys, and is stripped from the canonical
  `Link` URL (`Router::canonicalRiteUrl()` copies the raw query string today); verify the read routes do not reject
  the unknown parameter.
- Exact repository and handler class names, following `ApiKeyRepository` and the existing admin handlers.
