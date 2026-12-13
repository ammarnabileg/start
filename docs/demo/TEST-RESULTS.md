# Test Results (local: PHP built-in server + MariaDB 10.11, 2026-12-13)

## Isolation & security
| Test | Result |
|---|---|
| Two visitors: A's new post invisible to B | Passed |
| Demo DB user cannot read production DB (`SELECT … FROM aip.users`) | Passed (access denied) |
| Production DB row counts unchanged after all demo runs (incl. load tests) | Passed |
| Production login page unaffected | Passed (200) |
| cURL to external host (even with later CURLOPT_URL) / `file_get_contents('https://…')` | Passed (blocked) |
| Visitor opens `admin`, `admin_users`, `admin_demo` | Passed (redirect to dashboard) |
| Visitor A opens visitor B's lead by id | Passed (404) |
| Visitor A switches to visitor B's workspace | Passed (refused, not a member) |
| Copy link returns only the public `/demo/<industry>` URL (no session) | Passed |

## Functional
| Test | Result |
|---|---|
| `/demo` + `/demo/<ind>` for 7 industries; 34 pages × 7 return 200 | Passed (0.07–0.12 s, warm pool) |
| Guided tour (browser, healthcare): 6 steps → register CTA | Passed |
| Reset in browser | Passed (new workspace, old one purged) |
| Admin Demo Management page renders, toggles save to demo DB | Passed |
| Usage tracking: start/module/cta counters, no content stored | Passed |
| Click crawler, ecommerce (47 pages, 547 clicks) | 0 JS errors, 0 HTTP 500, 0 PHP errors in pages |
| Click crawler, other 6 industries | see section below |

## Load (8 PHP workers, 4 cores, 16 GB)
| Scenario | Errors | Avg start | Max start |
|---|---|---|---|
| 10 visitors, warm pool | 0 | 0.23 s | — |
| 50 visitors, warm pool | 0 | 0.67 s | — |
| 50 visitors, cold pool | 0 | 1.19 s | 2.82 s |
| 100 visitors, cold pool | 0 | 1.96 s | 3.93 s |
| 250 simultaneous | 0 | 6.36 s | 12.86 s |
| 500 | Not run as a single burst; cap 503s hit at ~500 active as designed |

Bug found & fixed by load test: two visitors could claim the same freshly provisioned workspace (122 duplicates at N=100). Fix: on-demand provisioning creates rows as `claimed`. Retest: 0 duplicates.
Demo DB size: ~356 MB at ~460 active visitors + pool (~0.65 MB per visitor).

Not yet tested: Apache `.htaccess` rules on Plesk, cron on Plesk, real expiry with 24h-old rows (purge logic tested with forced timestamps only).

---
## Round 2 (seed v9) — local, PHP built-in server 8 workers, 4 vCPU, 16 GB, MariaDB

### Provisioning cost (one company, before → after)
| Step | Before | After | Change |
|---|---|---|---|
| seed_workspace (ecommerce) | 559–920 ms | ~250–300 ms | competitors/extras batched into multi-row INSERTs, no DELETEs on fresh seed |
| competitors section | 294–368 ms | ~150 ms | |
| statements per company | ~550 | ~250 | |
| agency (9 companies) | ~5–8 s | ~2.0 s | |
| visitor password hash | 61 ms bcrypt | 0 | visitors never log in by password |
| Open trial from ready pool | — | 0.08 s total, 76 queries | |

### Capacity (atomic slots)
| Test | Result |
|---|---|
| cap=20, 60 simultaneous starts | exactly 20 × 302, 40 × 503; slots_used = 20 |
| 5 slots expired, 12 simultaneous starts | exactly 5 in, 7 × 503, total stays 20 |
| Bug found: MariaDB deadlock (1213) on slot UPDATE under 500 burst → 1 HTTP 500 | fixed with retry; rerun 0/500 errors |
| Visitors sharing a company (all tests, 1,181 visitors) | 0 |

### Load — all visitors arrive in the same second (start + dashboard)
| N | Pool ready | Avg | P50 | P95 | P99 | Max | Errors | CPU avg/peak | DB threads max |
|---|---|---|---|---|---|---|---|---|---|
| 100 | 105 | 1.13 s | 1.15 | 1.81 | 1.94 | 4.12 | 0% | 62% / 99% | 10 |
| 250 | 105 | 14.98 s | 21.08 | 23.15 | 23.27 | 24.57 | 0% | 89% / 100% | 10 |
| 500 | 105 | 70.69 s | 86.88 | 89.48 | 89.72 | 90.04 | 0% | 90% / 100% | 10 |
| 500 | 525 | 6.71 s | 7.42 | 9.24 | 9.46 | 13.60 | 0% | 93% / 100% | 10 |

Steady arrival, 5 visitors/second for 60 s (300 visitors), pool 15/industry: Avg 1.50 s, P50 0.51 s, P95 6.83 s, P99 10.58 s, Max 14.90 s, errors 0, CPU avg 58%. P95 rises once the 105 ready companies are used (~20 s in).
Memory never a constraint (≥13.7 GB free). Demo DB size 1.4 GB after ~1,700 provisioned companies (~0.6–0.8 MB each).

**Conclusion:** the < 3 s target holds when the pool has a ready company (0.08 s) and for bursts up to the pool size. It does NOT hold on 4 cores when hundreds of visitors arrive in the same second beyond the pool — that is CPU-bound by provisioning. Mitigation: size `demo_pool_size` to expected peak; PHP-FPM refills one company after each visitor (post-response).

### Bugs found & fixed in this round
* Knowledge page fatal (TypeError) for demo visitors — wrong KB section shape in seed.
* `comp_norm()` undefined in cron/CLI pool fill — pool warming crashed.
* Zernio `prefetch()`/`validateBatch()` bypassed the simulator (dashboard/posts made blocked real calls).
* OpenRouter model-list calls (assistant/compose/connectors/knowledge) and GCC tenders tick/pull-all — now short-circuited in demo.
* Technology ads showed "spend with no results" (rounding) — per-campaign floor.
* Empty "this week" schedule — first 8 scheduled posts cover today + 7 days.
* Competitor seed (up to 16) exceeded platform cap 15 → visitor couldn't add one; now 10–13.

### Functional (all 7 industries) — 147/147 checks passed, 0 outbound calls, 0 PHP errors. See COVERAGE-MATRIX.md.
