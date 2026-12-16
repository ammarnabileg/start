# Interactive Demo — Architecture (Option B2)

## Goal
Public visitors try the **real AIPush code and UI** (no rewrite, no WASM) with industry sample data, fully isolated from production.

## Request flow
```
/demo                -> .htaccess -> index.php?__demo_entry=      -> app/demo/select.php (industry picker)
/demo/<industry>     -> index.php?__demo_entry=<industry>         -> demo_start() -> 302 /demo/app/index.php?p=dashboard
/demo/app/index.php  -> same index.php, DEMO_MODE=true             -> real pages
/demo/app/assets/*   -> assets/* (shared, read-only)
/demo/app/uploads/demo/* -> uploads/demo/* (visitor files only)
```
`DEMO_MODE` is decided **only** by the request path (`/demo...`) in `app/demo/boot.php`, loaded before `core.php`.
It can only *reduce* access: it swaps the DB to the demo DB. Nothing in the demo path can open the production DB.

## Isolation layers
| Layer | Production | Demo |
|---|---|---|
| Database | `config.php` db_* | `config.php['demo']` db_* (different DB **and** different MySQL user, granted on the demo DB only). Same name+host or same user => refused (503). |
| Encryption key | `app_key` | derived `sha256('aipush-demo|'+app_key)` or `demo.app_key` |
| Session | cookie `ZSESS`, path `/` | cookie `AIPDEMO`, path `/demo/`, separate save dir `*_demo`. The real user's session is never read or changed. |
| Storage | `uploads/…` | `uploads/demo/w<workspace>/` |
| Zernio cache | temp cache dir | not used: `DemoZernio` answers in-process |
| Network | normal | `net_curl_init()` routes every cURL handle to `127.0.0.1:9` via `CURLOPT_CONNECT_TO` + dead proxy; http/https/ftp stream wrappers unregistered; SMTP/mail return early |
| AI | providers | `demo_ai_chat()` local generator, 0 tokens |
| Config writes | `write_config()` | no-op |
| Jobs/cron | `cron.php` | blocked page in demo; demo has its own `app/demo/cleanup.php` |
| Stats | real tables | `demo_events` in the demo DB (aggregated counters only, no visitor content) |

DB unavailable => `index.php` returns 500 "DB unavailable" (demo config) or `demo_unavailable()` 503. There is **no fallback** to production.

## Tenancy model
Each visitor = one `users` row (`visitor-xxxx@demo.invalid`, role `editor`, random unusable password) + one `workspaces` row (+8 child workspaces for the agency) in the demo DB, linked via `workspace_users` as owner. Existing multi-tenancy (`workspace_id` scoping) isolates visitors from each other.

## Zernio simulator (Copy-on-Write)
Table `demo_z(scope, coll, zid, ts, status, deleted, data)`.
* `t:<template>` — shared, read-only industry data, rebuilt once per day so all dates stay relative to today.
* `w:<workspace>` — visitor overlay: inserts/edits/tombstones.
Read = template ∪ overlay (overlay wins, tombstones hide). Writes go only to the overlay. One template serves every visitor of an industry => cheap provisioning.

## Lifecycle
1. `demo_claim()` takes a pre-seeded workspace from the pool (`FOR UPDATE SKIP LOCKED`), else seeds one on the fly.
2. `demo_attach()` sets owner + `expires_at = NOW()+TTL`.
3. Each request: expiry check, `last_seen`, scheduled posts due -> published (simulated).
4. Reset = new workspace for the same industry, old one purged.
5. `cleanup.php` (cron) deletes expired workspaces from **every** table with `workspace_id` (information_schema), their overlay rows, settings and upload folder; refills the pool; rebuilds today's templates.
