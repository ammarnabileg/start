# Coverage Matrix

Environment: local, PHP built-in server (8 workers, 4 cores), MariaDB, seed version 9.
"Passed" means tested by script, with the result read back from the DB, not just a page load.

## 1. Pages (105 PHP files in `app/pages`), loaded in all 7 industries

| Class | Count | Pages | Result |
|---|---|---|---|
| User-facing, renders (200) | 65 | account accounts ad_audiences ad_builder ad_create ads alerts analytics analyze appicon approvals assistant automations broadcasts bulk calls comments competitors compose connectors contacts content_bank content_plan crm crm_brief crm_capture crm_find crm_js crm_leads crm_reports crm_settings crm_t crm_v dashboard designer gmb_location gmb_media gmb_reviews goals grow inbox knowledge leads manifest media phone_kyc phone_numbers post_edit post_log posts prospects queue report_print search sequences settings sms sms_mine team tender_awards tenders wa_profile wa_templates workflows workspaces | 455/455 = 200, 0 PHP errors, 0 outbound calls |
| Merged into another page (302 by app design) | 4 | calendar→posts, inbox_analytics→analytics, reports→analytics, ad_campaign (no id)→ads | as production |
| Platform admin (blocked for visitors → dashboard) | 7 | admin admin_activity admin_compare admin_demo admin_users admin_workspaces system | blocked ✓ |
| Auth / hooks / cron / internal (blocked → dashboard) | 18 | ai_tick connect_ai crm_hook cron forgot home impersonate_stop invite login mcp pref register reset smsgate_hook styleguide switch ws_status zernio_hook | blocked ✓ (`register` → real sign-up CTA) |
| Public token endpoints (4xx without a valid token, correct) | 10 | ai_task crm_book crm_doc crm_go go lead_form lp share tender thumb | as production |
| Session end | 1 | logout → /demo | ✓ |

The earlier report's "47 pages" was only the main-navigation list the click crawler visited. All 105 files have now been requested in every industry (logout last).

## 2. Operations verified per industry (`func.php`, 21 checks × 7 = 147/147 Passed)

| Check | ecom | real-est | rest | edu | health | tech | agency |
|---|---|---|---|---|---|---|---|
| Start trial | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Lead add / counter +1 / stage / edit value / task / detail page | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Lead persists after refresh (search finds it) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Lead delete / counter back | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Visitor B can't see or edit A's lead; can't switch to A's company | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Competitor add / detail / delete | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Post draft create (simulator) / persists / delete | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Apollo search (synthetic) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Phone number search (fake 555 range) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Zero outbound network attempts in server log | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Zero PHP errors | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |

Also verified earlier (one industry, manual script): Apollo reveal → CRM leads + credits deducted (cost 0); phone purchase → active number; release → released; tenders/awards detail pages.

## 3. Not verified (honest)
* Inbox reply, comment reply/hide, broadcasts send, workflow edit, ads pause/budget, designer export, media upload — load fine, writes not scripted.
* Anything on Plesk/Apache/PHP-FPM (all of the above is local).
