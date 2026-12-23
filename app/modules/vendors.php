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
    vendors_db6(); if (setting('vendors_db_v8') === '1') return;
    foreach (db()->query('SELECT id FROM vendors')->fetchAll(PDO::FETCH_COLUMN) as $i) vendors_roles_sync((int)$i);
    save_setting('vendors_db_v8', '1');
}

/** الدور تلقائي: موزّع إن رُبط بمورد، ومورد إن كانت له خدمات أو موزعون */
function vendors_roles_sync(int $id): void
{
    $r = db()->prepare('SELECT services, is_vendor, is_dist, (SELECT COUNT(*) FROM vendor_links WHERE dist_id = v.id) asd, (SELECT COUNT(*) FROM vendor_links WHERE vendor_id = v.id) asv FROM vendors v WHERE id = ?'); $r->execute([$id]); $x = $r->fetch(); if (!$x) return;
    $svc = count(json_decode((string)$x['services'], true) ?: []);
    $v = ($svc || (int)$x['asv']) ? 1 : 0; $d = (int)$x['asd'] ? 1 : 0;
    db()->prepare('UPDATE vendors SET is_vendor = ?, is_dist = ? WHERE id = ?')->execute([$v, $d, $id]);
}

/** تسعير RFQ: يستخرج بنود الملف بالذكاء الاصطناعي ويرشّح موردي مساحة العمل لكل بند */
function vendors_rfq_analyze(int $wid, string $path, string $name, string $mime, array $kbSvc): array
{
        try { [$txt] = kb_extract($path, $name, $mime); } catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
        $txt = trim((string)$txt); if (mb_strlen($txt) < 10) return ['ok' => false, 'error' => t('لم يتم العثور على نص في الملف.')];
        $vs = db()->prepare('SELECT id, name, domain, status, rating, services, email, phone, (SELECT COUNT(*) FROM vendor_contacts c WHERE c.vendor_id = vendors.id) ppl FROM vendors WHERE workspace_id = ?'); $vs->execute([$wid]); $vs = $vs->fetchAll();
        $bySvc = []; $byName = [];
        foreach ($vs as $v) { $byName[mb_strtolower($v['name'])] = $v; foreach ((array)json_decode((string)$v['services'], true) as $x) { $sn = trim(is_array($x) ? (string)($x['name'] ?? '') : (string)$x); if ($sn !== '') $bySvc[$sn][] = $v; } }
        $svcList = array_values(array_unique(array_merge($kbSvc, array_keys($bySvc))));
        $sys = "You analyze a Request for Quotation (RFQ) document for a B2B technology integrator.\n"
            . "1) Extract every line item that needs pricing (hardware, software, licenses, services). Merge obvious duplicates. Keep item names short and in the document's language; keep quantities and key specs.\n"
            . "2) For each item, choose 1-3 matching services ONLY from the SERVICES list (exact names), most relevant first.\n"
            . "3) If the item names or clearly implies a brand/manufacturer, put it in brands using the exact name from the VENDORS list when it exists.\n"
            . "Reply with JSON only: {\"title\":\"short RFQ title\",\"client\":\"issuing organization or empty\",\"deadline\":\"submission deadline or empty\",\"items\":[{\"item\":\"\",\"qty\":\"\",\"spec\":\"one short line\",\"services\":[\"\"],\"brands\":[\"\"]}]}\n"
            . "SERVICES:\n- " . implode("\n- ", $svcList) . "\nVENDORS: " . implode(', ', array_column($vs, 'name'));
        $GLOBALS['__kb_skip'] = 1;
        try { $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => mb_substr($txt, 0, 40000)]], 4000, 'analyze'); }
        catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
        $d = agent_json_extract((string)($r['text'] ?? '')); if (!$d || empty($d['items'])) return ['ok' => false, 'error' => t('لم يتمكن الذكاء الاصطناعي من استخراج بنود من الملف.')];
        $svcSet = array_flip($svcList); $lc = []; foreach ($svcList as $sn) $lc[mb_strtolower($sn)] = $sn;
        $rank = ['active' => 0, 'potential' => 1, 'paused' => 2];
        $items = []; $all = [];
        foreach (array_slice((array)$d['items'], 0, 80) as $it) {
            $sv = []; foreach ((array)($it['services'] ?? []) as $x) { $x = trim((string)$x); $x = isset($svcSet[$x]) ? $x : ($lc[mb_strtolower($x)] ?? ''); if ($x !== '' && !in_array($x, $sv, true)) $sv[] = $x; }
            $cand = []; // id => [vendor, score]
            foreach ((array)($it['brands'] ?? []) as $b) { $v = $byName[mb_strtolower(trim((string)$b))] ?? null; if ($v) $cand[$v['id']] = [$v, 100]; }
            foreach ($sv as $i => $sn) foreach ($bySvc[$sn] ?? [] as $v) { $sc = 10 - $i * 3; $cand[$v['id']] = [$v, ($cand[$v['id']][1] ?? 0) + $sc]; }
            uasort($cand, function ($x, $y) use ($rank) { return [$y[1], $rank[$x[0]['status']] ?? 3, -(int)$x[0]['rating']] <=> [$x[1], $rank[$y[0]['status']] ?? 3, -(int)$y[0]['rating']]; });
            $vl = []; foreach ($cand as $c) { $v = $c[0]; $vl[] = ['id' => (int)$v['id'], 'name' => $v['name'], 'domain' => (string)$v['domain'], 'status' => (string)$v['status'], 'brand' => $c[1] >= 100, 'reach' => ($v['email'] || $v['phone'] || $v['ppl']) ? 1 : 0]; $all[$v['id']] = 1; }
            $items[] = ['item' => mb_substr(trim((string)($it['item'] ?? '')), 0, 200), 'qty' => mb_substr(trim((string)($it['qty'] ?? '')), 0, 40), 'spec' => mb_substr(trim((string)($it['spec'] ?? '')), 0, 300), 'services' => $sv, 'vendors' => $vl];
        }
        return ['ok' => true, 'title' => mb_substr((string)($d['title'] ?? ''), 0, 200), 'client' => mb_substr((string)($d['client'] ?? ''), 0, 200), 'deadline' => mb_substr((string)($d['deadline'] ?? ''), 0, 100), 'items' => $items, 'nv' => count($all), 'file' => $name];
}
