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
