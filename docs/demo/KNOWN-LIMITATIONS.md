# Known Limitations (honest list)

* Posts per industry capped at ~1,500 published (+50 scheduled/draft/failed) for speed; targets like 4,800 are not met literally. KPIs are scaled so 30-day totals match targets.
* Default UI language follows the demo DB setting (currently English); Arabic works via the AR toggle.
* AI simulator fills JSON shapes heuristically; pages expecting strict schemas may show a parse error instead of a result (not verified on every page).
* Tenders / tender awards, Apollo company search (`crm_find`), phone-number purchase, payments: external calls are blocked, so these pages show their normal empty/“no data yet” state — no simulated data.
* `crm_capture` loads a static library from cdn.jsdelivr.net (same as production). It is a public JS file, not an API call, and carries no visitor data.
* Capacity cap (`demo_max_active`) can be overshot slightly under a burst (observed 531 vs cap 500) — the count check and the claim are not one atomic step.
* Visitors seeded before seed version 3 can show stale ads numbers until reset; new visitors are correct.
* `competitors.php` line 163 undefined `$wid` warning — pre-existing production bug, not demo-specific.
* All performance numbers come from PHP's built-in server (8 workers, 4 cores); real Apache/PHP-FPM on Plesk will differ.
