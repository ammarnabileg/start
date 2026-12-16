# Known Limitations (honest list)

* **No payments module exists in the platform.** There is no billing, subscription or invoice code to simulate. Phone-number purchase in production goes through Zernio's own checkout link; in the demo it activates a fake number directly with no card step. Virtual balance / invoices were not invented because the platform has no such pages.
* **Competitors: 10–13 per industry, not 10–20.** The platform caps competitors at 15 per company; seeding more would block the visitor's own "add competitor" action.
* **Performance depends on the pool.** Opening a trial from a ready company: ~0.08 s. Building one on demand: ~0.25 s (single company) to ~2 s (agency, 9 companies). Bursts larger than the pool queue on CPU (see TEST-RESULTS).
* **Background pool refill after each visitor uses `fastcgi_finish_request` (PHP-FPM only)** — not testable locally (no FPM here). Without FPM the cron refill still works.
* **Sessions created before slot accounting (schema 5) hold no capacity slot.** Irrelevant for first production deploy (no demo sessions exist yet), noted for completeness.
* `kb-big.js` / `extract.js` still load zip.js, pdf.js and tesseract from jsdelivr (same as production, only when a visitor uses file import). `crm_capture`'s QR library is now local (`assets/vendor/qrcode-generator-1.4.4.js`, MIT).
* AI simulator fills JSON shapes heuristically; not every AI action was checked page by page.
* **Shared production files touched** (needed for isolation, behaviour unchanged outside demo): `app/core.php` (`UPLOADS_DIR`), uploads paths in 11 files, `zernio.php` (demo guard on prefetch/validateBatch/upload), `ai.php` + `modules/ai_image.php` (demo model list), `modules/tenders.php`, `modules/comp_*.php`, `modules/crm.php`, `pages/crm_capture.php` (local QR lib), and a real pre-existing bug fix in `pages/competitors.php:163` (undefined `$wid`).
* All numbers are from PHP's built-in server; Apache/PHP-FPM on Plesk will differ.
