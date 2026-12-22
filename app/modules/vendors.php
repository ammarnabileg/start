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
