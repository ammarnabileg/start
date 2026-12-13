# Industry Templates

Defined in `app/demo/industries.php` (`demo_industries()`). Bump `DEMO_SEED_VERSION` after any change: old pool entries are purged and templates rebuilt by the next cleanup.

Keys per industry: `label/label_ar, name/name_ar, persona, color/color2, mono, city, desc/desc_ar, card (selection page targets), accounts [platform, handle, followers], pillars, products, post_tpl, campaigns, workflows, msgs [incoming, reply], comments, stages (CRM pipeline), roles, orgs, competitors, kpi {followers, reach30, er, spend30, roas, leads30, orders30, aov, growth}, leads_n, companies_n, posts_n, tour, clients (agency only)`.

`kpi` values are **generation targets**. The UI computes everything from records with the platform's own formulas. Local check (30 days):

| Industry | Target | Generated |
|---|---|---|
| E-commerce | 1,280 orders · ROAS 6.4 · spend 240k | 1,276 · 6.45 · 244k |
| Real estate | 2,840 leads · spend 320k | 2,901 · 332k |
| Technology | 1,860 leads · 38 deals · ROAS 16 | 1,887 · 35 · 16.1 |
| Education | 6,420 leads · ROAS 7.98 · spend 196k | 6,581 · 7.85 · 204k |

Agency: 8 client workspaces (`agency:c0..c7`), each derived from a sub-industry template with its own brand, visible only to that visitor.

Healthcare: synthetic only, no records, diagnoses or treatment advice; posts are general awareness with "consult your doctor".
