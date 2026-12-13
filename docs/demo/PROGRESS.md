# PROGRESS

**Branch:** `feature/interactive-demo-sandbox`. Not merged, not deployed.

**Done & tested (local):**
* Isolation: DB, session, storage (`UPLOADS_DIR` → `uploads/demo/_store`), temp files, network (all outbound blocked + every known call path routed to simulators), visitor-vs-visitor, admin access.
* Synthetic data: tenders (360) + awards (140); Apollo people/companies with filters, reveal, credits; competitors (10–13, 12 months social/ads/maps/reviews); phone numbers search/buy/release; SMS, queue, GBP, connectors, team, media (real PNGs), KB, content plan, CRM mails/visits/bookings, campaigns, AI usage.
* Empty-state audit, 7 industries: remaining hits are UI labels/hints or genuinely unconnected integrations.
* Hard cap: atomic slot table; 60 concurrent vs cap 20 → exactly 20 in; expiry reuse; deadlock retry.
* Performance: seed 0.56–0.92 s → 0.25 s per company; 100 / 250 / 500 load tests.
* Functional: 147/147 checks across 7 industries; 105 pages × 7 smoke-tested.

**Blockers:** demo DB + user must be created in Plesk (owner action); owner approval to merge.

**Next step:** owner review → Plesk demo DB → set `demo_pool_size` for expected traffic → merge → verify on production URLs.
