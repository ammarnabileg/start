# Implementation Plan (17 phases)

| # | Phase | Status |
|---|---|---|
| 1 | Audit (pages, actions, external calls) | Implemented |
| 2 | Isolated infra: boot, demo DB config, session, network/AI/mail/zernio intercepts | Implemented, Tested |
| 3 | Demo engine: provisioning, pool, TTL, reset, purge | Implemented, Tested (local) |
| 4 | Industry templates (7) + generator (18 months, dynamic dates) | Implemented, Tested (local) |
| 5 | Zernio simulator (CoW) | Implemented, partially tested |
| 6 | AI simulator | Implemented, Unverified per page |
| 7 | Selection page `/demo` + demo bar | Implemented, Tested |
| 8 | Guided tours per industry | Implemented, Tested (browser, healthcare 6 steps) |
| 9 | Remaining integrations (Apollo, WhatsApp send, SMS, payments, OAuth flows per page) | Partially: network-level block covers all; tenders/Apollo/phone purchase show empty state, not simulated data |
| 10 | Page-by-page action coverage (≈926 actions) | Tested by automated click crawler (see TEST-RESULTS); not every form submitted with valid data |
| 11 | Demo Management (admin, production side) | Implemented, Tested (local) — `?p=admin_demo` |
| 12 | Privacy-safe analytics dashboard | Implemented (counters only: starts, modules, CTA, resets, sims) |
| 13 | Performance & load tests (10/50/100/500) | Tested locally up to 250 simultaneous; 500 not run as one burst (see TEST-RESULTS) |
| 14 | Security tests (session sharing, IDOR, admin access) | Tested (local) |
| 15 | Screenshots per industry | Partially done (local) |
| 16 | Plesk deployment guide | Draft |
| 17 | Final report | In progress |
