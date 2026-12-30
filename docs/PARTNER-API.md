# Partner API, version 1

An outside system (a partner) opens a company for each of its own customers and runs publishing from its own screens.
Off by default: nothing answers until a platform admin adds a partner in **Platform admin > Partners** and switches it on.

- **Address:** `POST /index.php?p=partner_api`, JSON body, `Authorization: Bearer <key>` (header only, server to server).
- **Partner key** (`aip_partner_...`): opens companies and changes their switch and limits. **Treat it as a master key:** `company.create` on an existing `ref` returns a new key for that company. Keep it on the partner's server only. A staging system needs its own partner, or it would take over the live companies' keys.
- **Company key** (`aip_company_...`): works for that company only. Returned once by `company.create`; calling it again issues a new key and stops the old one.
- **Answers:** `{"ok": true, "data": {...}}` or `{"ok": false, "error": {"code", "message"}}`.

| Key | `op` | Fields | Data |
|---|---|---|---|
| Partner | `company.create` | `ref`, `name`, `timezone`, optional `max_accounts`, `max_posts`, `max_ai` | company + `company_key` |
| Partner | `company.set` | `ref`, optional `active` and the three limits | company + `cancelled_posts` |
| Partner | `company.close` | `ref` | as `company.set`, + `disconnected`: switched off, scheduled posts cancelled, all accounts disconnected |
| Company | `status` | | company, limits, used this month (UTC), `platforms` |
| Company | `accounts.list` | | `accounts` |
| Company | `accounts.connect` | `platform`, `return_url` (https, on one of the partner's return domains) | `url` to open in the browser |
| Company | `accounts.confirm` | `account_id` as it came back to the browser, `platform` | `account` |
| Company | `accounts.disconnect` | `account_id` | |
| Company | `ai.write` | `idea`, optional `business`, `language` (`ar`, `en`), `tone` (`friendly`, `formal`, `short`) | `text` |
| Company | `media.upload` | `data`: base64 JPG, PNG or WebP, up to 8 MB | `id`, `url` |
| Company | `posts.create` | `request_id`, `text`, `account_ids`, `media_ids`, `when` (`now`, `schedule`), `time` (`2026-01-31T18:00:00Z`) | `post` |
| Company | `posts.list` | | `posts` created here, latest first |
| Company | `posts.delete` | `post_id` (not yet published) | |

## Rules
- **A new account must be confirmed.** Someone other than the person who asked may open a connect link, and their account would land in this company. So a new account is hidden and unusable until `accounts.confirm` is called with the `accountId` that the provider adds to `return_url` in the browser that approved. The partner must also put its own one-time random value in `return_url`, keep it on its server, and call `accounts.confirm` only when that value comes back in the signed-in session and company that asked. An account nobody confirms is disconnected after 4 hours, at the next call that reads accounts. Ten wrong ids an hour stop further attempts.
- **`company.set` with `active: false` cancels the posts still scheduled.** They do not come back when the company is switched on again. `company.create` never switches a stopped company on; only `company.set` does. A post that was being sent at that moment is cancelled too: `posts.create` answers `company_off`, or the hourly job removes it if its answer was lost. The same job disconnects accounts that nobody confirmed within 4 hours. On `provider_error` the company is already off; call again to finish cancelling.
- **Suspending or deleting a company in Platform admin** closes its API at once; the hourly job then cancels its scheduled posts and leaves it off until `company.set` switches it on.
- **`posts.create` never publishes twice.** The same `request_id` returns the first answer. `unconfirmed` (409) means the answer was lost and the post may be live: show the list, do not send it again under a new id without asking the person.
- **Each company has its own provider key.** `company.create` issues a Zernio key limited to that company's profile and to accounts and publishing, and stores it encrypted. Every company call uses that key only, so Zernio itself refuses anything of another company. The account key saved for the partner only opens profiles and issues or deletes these keys; it needs full access. There is no fallback: without its own key a company answers `not_ready`, and `company.create` on the same `ref` issues a new one. Stopping or closing a company from before these keys issues one first, so nothing stays scheduled or connected. A company key deleted at Zernio by hand is replaced only by `company.create`; until then calls answer `provider_error`. `company.close` deletes the key. The people of a company work through the partner's screens and get no login here.
- `post_rejected` and other clear refusals free the `request_id`.
- 60 calls a minute per company. Every call is a row in `partner_calls` (operation, result, time), without the text of failed posts. The text of the others is erased after 90 days. Use a Zernio account that serves this partner only.
- All companies of a partner share one Zernio account. Each has its own Zernio profile, and every account returned is checked against it here as well.
- **Stability:** add fields or operations freely. Do not rename, remove or change the meaning of an existing one; that is version 2.
- Tests: `TEST_DB_USER=... TEST_DB_PASS=... app/tests/run.sh` (local MySQL, mock services). Run them before every release that touches `app/zernio.php`, `app/ai.php` or these files.
