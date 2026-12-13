# PROGRESS

**Branch:** `feature/interactive-demo-sandbox` (from deploy branch @ 3.701.61). Not merged, not deployed.

**Current phase:** 2–8 implemented (infra, engine, 7 templates, Zernio/AI simulators, selection page, demo bar, tours).

**Done & tested (local):** isolation (DB, session, network, visitor-vs-visitor), 7 industries × 34 pages load, data targets, cleanup/pool, seed-version rebuild.

**Implemented, untested:** guided tour, reset in browser, simulated account connect, upload interception, publishDue.

**Remaining:** phase 9–17 (integration stubs per page, action coverage, Demo Management admin, analytics dashboard, load tests, screenshots per industry, final report).

**Blockers:** none locally. Deploy needs a demo DB + user created in Plesk (owner action).

**Exact next step:** exercise write actions page by page in Playwright (compose→schedule, inbox reply, ad pause, lead stage change, workflow test), fix gaps, then build Demo Management.
