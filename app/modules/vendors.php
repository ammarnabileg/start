<?php
/** الموردون: الجداول (تُنشأ مرة واحدة عند أول فتح) */
function vendors_db(): void
{
    if (setting('vendors_db_v1', '') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS vendors (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, name VARCHAR(190) NOT NULL, domain VARCHAR(190) NULL, country VARCHAR(80) NULL, city VARCHAR(80) NULL,
        services TEXT NULL, status VARCHAR(12) NOT NULL DEFAULT 'potential', rating TINYINT NOT NULL DEFAULT 0, notes TEXT NULL, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX w (workspace_id)) DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS vendor_contacts (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, vendor_id INT UNSIGNED NOT NULL, workspace_id INT UNSIGNED NOT NULL, name VARCHAR(160) NOT NULL, title VARCHAR(160) NULL,
        email VARCHAR(190) NULL, phone VARCHAR(40) NULL, linkedin VARCHAR(255) NULL, notes VARCHAR(1000) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX v (vendor_id)) DEFAULT CHARSET=utf8mb4");
    save_setting('vendors_db_v1', '1');
}
function vendors_db2(): void
{
    vendors_db(); if (setting('vendors_db_v2', '') === '1') return;
    try { db()->exec('ALTER TABLE vendors ADD COLUMN email VARCHAR(190) NULL, ADD COLUMN phone VARCHAR(40) NULL'); } catch (Throwable $e) {}
    try { db()->exec('ALTER TABLE vendors MODIFY domain VARCHAR(190) NULL'); } catch (Throwable $e) {}
    save_setting('vendors_db_v2', '1');
}

function vendors_db3(): void
{
    vendors_db2(); if (setting('vendors_db_v3', '') === '1') return;
    try { db()->exec('ALTER TABLE vendors ADD COLUMN parent_id INT UNSIGNED NULL, ADD INDEX p (parent_id)'); } catch (Throwable $e) {}
    save_setting('vendors_db_v3', '1');
}

function vendors_db4(): void
{
    vendors_db3(); if (setting('vendors_db_v4', '') === '1') return;
    try { db()->exec('ALTER TABLE vendor_contacts ADD COLUMN ext_id VARCHAR(64) NULL, ADD INDEX e (ext_id)'); } catch (Throwable $e) {}
    save_setting('vendors_db_v4', '1');
}

/** v5: الموزّع شركة مستقلة يمكن ربطها بأكثر من مورد (جدول ربط) */
function vendors_db5(): void
{
    vendors_db4(); if (setting('vendors_db_v5', '') === '1') return;
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_links (vendor_id INT UNSIGNED NOT NULL, dist_id INT UNSIGNED NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (vendor_id, dist_id), KEY d (dist_id)) DEFAULT CHARSET=utf8mb4');
    try { db()->exec('ALTER TABLE vendors ADD COLUMN is_dist TINYINT(1) NOT NULL DEFAULT 0, ADD INDEX isd (is_dist)'); } catch (Throwable $e) {}
    db()->exec('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) SELECT parent_id, id FROM vendors WHERE parent_id IS NOT NULL');
    db()->exec('UPDATE vendors SET is_dist = 1, parent_id = NULL WHERE parent_id IS NOT NULL');
    save_setting('vendors_db_v5', '1');
}

/** v6: الشركة يمكن أن تكون موردًا وموزّعًا معًا (is_vendor + is_dist) */
function vendors_db6(): void
{
    vendors_db5();
    if (setting('vendors_db_v6') === '1') return;
    try { db()->exec('ALTER TABLE vendors ADD COLUMN is_vendor TINYINT(1) NOT NULL DEFAULT 1, ADD INDEX isv (is_vendor)'); } catch (Throwable $e) {}
    db()->exec('UPDATE vendors SET is_vendor = 1 - is_dist');
    db()->exec('UPDATE vendors SET is_dist = 1 WHERE id IN (SELECT dist_id FROM (SELECT DISTINCT dist_id FROM vendor_links) x)');
    db()->exec('UPDATE vendors SET is_vendor = 1 WHERE id IN (SELECT vendor_id FROM (SELECT DISTINCT vendor_id FROM vendor_links) x)');
    save_setting('vendors_db_v6', '1');
}
function vendors_db7(): void
{
    vendors_db6(); if (setting('vendors_db_v7') === '1') return;
    foreach (db()->query('SELECT id FROM vendors')->fetchAll(PDO::FETCH_COLUMN) as $i) vendors_roles_sync((int)$i);
    save_setting('vendors_db_v7', '1');
}

/** الدور تلقائي: موزّع إن رُبط بمورد، ومورد إن كانت له خدمات أو موزعون */
function vendors_roles_sync(int $id): void
{
    $r = db()->prepare('SELECT services, is_vendor, is_dist, (SELECT COUNT(*) FROM vendor_links WHERE dist_id = v.id) asd, (SELECT COUNT(*) FROM vendor_links WHERE vendor_id = v.id) asv FROM vendors v WHERE id = ?'); $r->execute([$id]); $x = $r->fetch(); if (!$x) return;
    $svc = count(json_decode((string)$x['services'], true) ?: []);
    $v = ($svc || (int)$x['asv']) ? 1 : 0; $d = (int)$x['asd'] ? 1 : 0;
    if (!$v && !$d) { $v = (int)$x['is_vendor']; $d = (int)$x['is_dist']; if (!$v && !$d) $v = 1; }
    db()->prepare('UPDATE vendors SET is_vendor = ?, is_dist = ? WHERE id = ?')->execute([$v, $d, $id]);
}
