# Known Limitations (honest list)

* Posts per industry capped at ~1,500 published (+50 scheduled/draft/failed) for speed; targets like 4,800 are not met literally. KPIs are scaled so 30-day totals match targets.
* Ads page "Results" card shows fewer results than the generated conversions (ecommerce 471 vs 1,276 in DB) — cause not yet traced.
* Default UI language follows the demo DB setting (currently English); Arabic works via the AR toggle.
* AI simulator fills JSON shapes heuristically; pages expecting strict schemas may show a parse error instead of a result (Unverified per page).
* `competitors.php` line 163 undefined `$wid` warning — pre-existing production bug, not demo-specific.
* Apollo/company search, tenders, phone numbers purchase, payments: not yet simulated page-by-page.
* Demo Management admin section: not built yet.
* Load testing not done; numbers in docs are single-user timings.
