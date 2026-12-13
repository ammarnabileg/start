# Deployment (Plesk) — DRAFT, do not deploy before owner approval

1. **Create a separate DB + user** in Plesk (Databases → Add): e.g. `aipush_demo` / user `aipush_demo_u`. Grant only on that DB. Never reuse the production user.
2. **Add to `config.php`** (server only, not in git):
```php
'demo' => ['enabled' => true, 'db_host' => 'localhost', 'db_port' => 3306,
           'db_name' => 'aipush_demo', 'db_user' => 'aipush_demo_u', 'db_pass' => '…'],
```
3. Open `https://<domain>/demo/ecommerce` once: migrations run on the demo DB automatically and the first workspace is seeded.
4. **Cron** (Plesk → Scheduled Tasks), every 10 minutes:
```
php /var/www/vhosts/<domain>/httpdocs/app/demo/cleanup.php
```
5. Kill switch: Admin → Demo environment → "Disable demo" (stored in demo DB), or remove `enabled` from config. Production unaffected.
6. Admin page `?p=admin_demo`: per-industry toggles, TTL, max active, pool size, rebuild templates, end all trials.

## Rollback
Remove the `demo` block from config (instant off). Code rollback = revert the merge commit; the demo DB can be dropped independently. No production tables are altered by the demo.
