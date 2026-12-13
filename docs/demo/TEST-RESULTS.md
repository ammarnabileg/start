# Test Results (local: PHP built-in server + MariaDB 10.11, 2026-12-13)

| Test | Result |
|---|---|
| `/demo` selection page renders | Passed |
| `/demo/<ind>` provisions + redirects, 7 industries | Passed (0.07–0.12 s with warm pool) |
| 34 pages × 7 industries return 200 | Passed |
| Two visitors: A's new post invisible to B | Passed (A: 3 hits, B: 0) |
| Demo DB user cannot read production DB (`SELECT … FROM aip.users`) | Passed (access denied) |
| Production DB row counts unchanged after demo runs | Passed (0/0/0/0 before & after) |
| Production login page unaffected | Passed (200) |
| cURL to external host (even with later CURLOPT_URL) | Passed (blocked, 127.0.0.1:9) |
| `file_get_contents('https://…')` | Passed (blocked) |
| Seed-version bump purges stale pool and rebuilds | Passed |
| Template build time per industry | 58–376 ms (agency incl. 8 clients) |
| Cleanup run (7 templates + 21 pool workspaces) | 4.3 s |
| Browser console errors on dashboard/ads (Playwright) | none |

Not yet tested: UI write actions per page, guided tour in browser, reset flow in browser, expiry purge with real expired rows, load tests, Apache `.htaccess` rules on Plesk.
