# Deploy sentinel: php-fpm reload, WebSocket and job runner restart

How a deploy to `catholicdigitalcommons.org` takes effect, why it needs a root-owned
helper, and the trap that made an entire protocol change land on disk and do nothing.

## The problem it solves

The deploy user is chrooted and cannot `sudo`. But two things have to happen at root
after files land:

- **php-fpm must be reloaded.** Workers cache compiled PHP and, more stubbornly, gettext
  `.mo` translations. Without a reload, new translations do not appear.
- **The WebSocket server must be restarted.** `bin/LitCalTestServer.php` is a
  long-running ReactPHP process. It loads `src/` into memory once, at start, and never
  re-reads it.
- **The job runner must be restarted** (when `JOBS_UNIT` is set). Its supervisor and the
  consumer jobs it keeps running are long-lived PHP processes with the same problem: on
  2026-09-29 both consumers were still running code from before that day's deploy. See
  `docs/ops/openfga-outbox-runbook.md`, "The job runner".

So the deploy drops a sentinel file and a root-owned systemd path unit does the rest.

> **Path change — run `sudo deploy/install.sh` BEFORE the deploy that carries it.**
>
> The WebSocket entrypoint moved from `public/LitCalTestServer.php` to `bin/LitCalTestServer.php`.
> `deploy/systemd/litcal-websocket.service.in` is updated to match, but `deploy/` is excluded from
> the rsync deploy, so the *installed* unit under `/etc/systemd` keeps pointing at the old path
> until `install.sh` is re-run from the checkout on the host.
>
> This is not a "next time someone restarts it" problem. The sentinel restarts
> `litcal-websocket.service` on **every** API deploy, so a deploy carrying the move would land
> `bin/LitCalTestServer.php`, delete the `public/` copy, drop the sentinel, and then restart a unit
> still pointing at a file that no longer exists — logging `restart FAILED; sentinels kept for
> retry` and leaving the WebSocket server down.
>
> Running `install.sh` first means the unit already references `bin/` when the sentinel fires, so
> the deploy's own restart succeeds and nothing is needed afterwards.
>
> Expect `install.sh` itself to exit non-zero when run first: it ends with
> `systemctl restart`, and at that point the new path is not on the vhost yet. That is harmless and
> does **not** need re-running — the unit is rendered, `daemon-reload` run and the service enabled
> well before that final restart, so everything the deploy depends on is already in place. The
> WebSocket server stays down only for the gap between running `install.sh` and the deploy landing.

## The pieces

| file                                       | installed at                                    | role                                    |
|--------------------------------------------|-------------------------------------------------|-----------------------------------------|
| `deploy/systemd/litcal-fpm-reload.path`    | `/etc/systemd/system/litcal-fpm-reload.path`    | watches the four sentinels              |
| `deploy/systemd/litcal-fpm-reload.service` | `/etc/systemd/system/litcal-fpm-reload.service` | oneshot, runs the script                |
| `deploy/sbin/litcal-fpm-reload.sh`         | `/usr/local/sbin/litcal-fpm-reload.sh`          | reloads php-fpm, restarts the WS server |
| `deploy/systemd/litcal-websocket.service`  | `/etc/systemd/system/litcal-websocket.service`  | the WebSocket server itself             |
| `deploy/systemd/litcal-jobs.service`       | `/etc/systemd/system/${JOBS_UNIT}`              | the job runner (optional)               |

The watched sentinels, one per deployed app:

```text
${FRONTEND_STAGING_ROOT}/tmp/restart.txt   frontend, staging
${FRONTEND_ROOT}/tmp/restart.txt           frontend, production
${API_ROOT}/tmp/restart.txt                the API  ← also restarts the WebSocket server and the job runner
${TESTS_ROOT}/tmp/restart.txt              the test interface
```

Those variables come from `/etc/litcal-deploy.env`, which is **not** in this repository.
See "Configuration" below.

## The trap: a deploy used to update the API and not the WebSocket endpoint

Until 2026-08-21 the script only reloaded php-fpm. Nothing restarted
`litcal-websocket.service` — not the deploy, not anything else — so it kept serving
whatever it loaded at boot.

Measured on 2026-08-21, before the fix:

|                                  |                                             |
|----------------------------------|---------------------------------------------|
| `api/dev/src/Health.php` on disk | modified 07:33 UTC that morning             |
| `litcal-websocket` process       | started 2026-08-20 06:31 UTC, `NRestarts=0` |

The REST API was current and the WebSocket endpoint was **25 hours stale**. All of
API#806 section G — a new message contract, schema validation, typed error frames — was
on disk and inert. `git pull` genuinely deploys only half of any change that touches
`src/Health.php`.

The same shape bites locally: `composer start` re-reads source per request, `composer
ws:start` does not. After changing `Health.php`, restart the WebSocket server or you are
testing the old one.

## What the script does now

1. Records whether the **api/dev** sentinel is the one that fired, before doing anything
   that clears sentinels.
2. `systemctl reload plesk-php84-fpm` — for any sentinel. One reload covers all pools.
3. If api/dev deployed: `systemctl restart litcal-websocket.service`, then, when `JOBS_UNIT`
   is set, the job runner's unit the same way.
4. **After each restart, waits 8 seconds and compares `NRestarts`.** A unit that restarts
   on failure does not report a process that dies at startup — it respawns every 5 seconds
   until somebody reads the journal. Comparing the counter turns a silent crash-loop
   into a logged error at deploy time. A failure at either unit stops the run.
5. Clears the sentinels only on success, so a failure retries on the next deploy.

Step 4 exists because of a real near-miss. PR #828 introduced a fatal in
`Health::__construct()` — the WebSocket server could not start at all. It stayed up only
because nothing ever restarted it. Had a restart happened in that window, the unit would
have crash-looped every 5 seconds indefinitely, with no failed state to alert on. #829
fixed the fatal; this check is what would have caught it.

## Configuration

**This repository is public, so it contains no real path, account or unit name.** The
units are templates (`deploy/systemd/*.in`) with `@PLACEHOLDER@` tokens, and the reload
script reads everything from a config file that lives only on the host:

```bash
sudo install -m 0640 -o root -g root deploy/litcal-deploy.env.example /etc/litcal-deploy.env
sudo editor /etc/litcal-deploy.env
```

It defines `API_ROOT`, the other app roots (any of which may be empty to drop it from the
watch list), `PHP_BIN`, `RUN_USER`, `RUN_GROUP`, `FPM_UNIT`, `WS_UNIT`, and the optional
`JOBS_UNIT`. The script refuses to run if the file is missing rather than guessing.

Keeping the values out of the repository is the same rule the WebSocket frames now
follow: #827 stripped the server's filesystem root from every frame precisely so an
unauthenticated client could not learn the deployment layout. Committing that layout to a
public repo would have handed it over by another route.

## Installing or updating

```bash
sudo deploy/install.sh
```

`install.sh` renders `deploy/systemd/*.in` against `/etc/litcal-deploy.env`, writes the
units, installs the script, enables both units and **restarts** them. The restart is not
redundant: `systemctl enable --now` starts a stopped unit and does nothing to a running
one, so updating a unit file without it leaves the old definition live.

## Verifying

```bash
# The commands below use the deployment's own values.
. /etc/litcal-deploy.env

systemctl status litcal-fpm-reload.path        # expect: active (waiting)
systemctl status "$WS_UNIT"                    # expect: active (running)

# Is the running process older than the code it is supposed to be running?
systemctl show "$WS_UNIT" -p ActiveEnterTimestamp -p NRestarts
stat -c '%y %n' "$API_ROOT/src/Health.php"

# Exercise the deploy path end to end
touch "$API_ROOT/tmp/restart.txt"
journalctl -t litcal-fpm-reload -n 20
```

A healthy API deploy logs: `sentinel seen … (api=1)`, `restarting
litcal-websocket.service`, `restarted and stable`, `reload OK; sentinels cleared`.

The deploy checks the reload too. Its step "Wait for workers with the new translations" polls
`/health` until five answers in a row report `translations.worker_catalogue_current: true`, and fails
after 30 tries. A worker that started before the `.mo` files last changed may still translate with
the previous release's catalogues. Such a worker serves calendars but does not write them to the
engine cache, which would otherwise keep its strings for every worker under the new release's key
(#1227). So a deploy whose reload never comes is slower and partly untranslated, but it does not
poison the cache, and the deploy run fails, naming `litcal-fpm-reload.path`. To check by hand:

```bash
curl -s "https://<host>/<api-path>/health" | jq .translations
```

## Troubleshooting

**`… is CRASH-LOOPING after deploy`** — the newly deployed code cannot construct a
`Health`. `journalctl -u litcal-websocket -n 50` shows the fatal. The sentinel is kept,
so the next deploy retries. Roll back or fix forward; the endpoint is down until then.

**`reload FAILED; sentinels kept for retry`** — php-fpm did not reload; the WebSocket
restart is skipped deliberately, since a broken deploy should not also drop connections.

**Sentinel present but nothing in the journal** — the path unit is not running
(`systemctl status litcal-fpm-reload.path`), or the deploy wrote to a path not in the
watch list. `PathChanged` only fires on modification, so a sentinel left behind by an
earlier failure does not retrigger until it is touched again.

**The WebSocket endpoint answers, but with the old protocol** — the process is stale.
Confirm with the timestamp check above, then `sudo systemctl restart litcal-websocket`.
If a deploy should have done it, check `api=1` appeared in the log line.
