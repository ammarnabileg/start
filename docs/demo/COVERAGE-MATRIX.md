# Coverage Matrix

Legend: Passed = HTTP 200 + no PHP warnings from demo code, in all 7 industries (local, `php -S`). Actions not yet exercised are **Unverified**.

| Page | Loads (7 ind.) | Data | Write actions |
|---|---|---|---|
| dashboard | Passed | Simulated + seeded | Unverified |
| posts (list/cal/status tabs) | Passed | Simulated | create via API Passed (isolation test); UI Unverified |
| compose | Passed | – | Unverified |
| analytics | Passed | computed from posts | n/a |
| ads | Passed | computed from daily metrics | pause/budget Unverified |
| inbox | Passed | Simulated | reply Unverified |
| comments | Passed | Simulated | reply/hide Unverified |
| prospects / crm / crm_reports | Passed | Seeded (DB) | Unverified |
| workflows / sequences / broadcasts | Passed | Simulated | Unverified |
| contacts / wa_templates / calls / queue | Passed | Simulated | Unverified |
| accounts | Passed | Simulated | connect = simulated (`demo_connect`) |
| settings / team / workspaces / approvals | Passed | Seeded | Unverified |
| competitors / goals / knowledge / media / designer / content_plan / content_bank / alerts / post_log / search | Passed | Seeded / empty | Unverified |
| calendar, reports | redirect (302) — merged pages in the app | – | – |
| admin*, system, cron, mcp, hooks, forgot, reset, invite, connect_ai, ai_tick | Blocked by design | – | – |
