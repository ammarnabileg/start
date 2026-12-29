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

/** الدور تلقائي: موزّع إن رُبط بمورد، ومورد إن كانت له خدمات أو موزعون. وما دام بلا خدمات ولا روابط يبقى على دور التبويب الذي أُضيف منه */
function vendors_roles_sync(int $id): void
{
    $r = db()->prepare('SELECT services, is_vendor, is_dist, (SELECT COUNT(*) FROM vendor_links WHERE dist_id = v.id) asd, (SELECT COUNT(*) FROM vendor_links WHERE vendor_id = v.id) asv FROM vendors v WHERE id = ?'); $r->execute([$id]); $x = $r->fetch(); if (!$x) return;
    $svc = count(json_decode((string)$x['services'], true) ?: []);
    $v = ($svc || (int)$x['asv']) ? 1 : 0; $d = (int)$x['asd'] ? 1 : 0; if (!$v && !$d) return;
    db()->prepare('UPDATE vendors SET is_vendor = ?, is_dist = ? WHERE id = ?')->execute([$v, $d, $id]);
}

/** تسعير RFQ: يستخرج بنود الملف بالذكاء الاصطناعي ويرشّح موردي مساحة العمل لكل بند */
function vendors_rfq_analyze(int $wid, string $path, string $name, string $mime, array $kbSvc, ?array $client = null): array
{
        $pg = $GLOBALS['rfq_prog'] ?? null; if ($pg) $pg(['ph' => 'read']);
        try { [$txt] = kb_extract($path, $name, $mime, $client); } catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
        $txt = trim((string)$txt); if (mb_strlen($txt) < 10) return ['ok' => false, 'error' => t('لم يتم العثور على نص في الملف.')];
        $vs = db()->prepare('SELECT id, name, domain, status, rating, services, email, phone, (SELECT COUNT(*) FROM vendor_contacts c WHERE c.vendor_id = vendors.id) ppl FROM vendors WHERE workspace_id = ?'); $vs->execute([$wid]); $vs = $vs->fetchAll();
        $bySvc = []; $byName = [];
        foreach ($vs as $v) { $byName[mb_strtolower($v['name'])] = $v; foreach ((array)json_decode((string)$v['services'], true) as $x) { $sn = trim(is_array($x) ? (string)($x['name'] ?? '') : (string)$x); if ($sn !== '') $bySvc[$sn][] = $v; } }
        $svcList = array_values(array_unique(array_merge($kbSvc, array_keys($bySvc))));
        if ($pg) $pg(vendors_rfq_scan($txt, $vs, $svcList)); // ما وجدناه في الملف بقراءة سريعة، يظهر للمستخدم أثناء عمل الذكاء الاصطناعي
        $sys = "You analyze a Request for Quotation (RFQ) document for a B2B technology integrator.\n"
            . "1) Extract every line item that needs pricing (hardware, software, licenses, services). Merge obvious duplicates. Keep item names short and in the document's language; keep quantities and key specs.\n"
            . "2) For each item, choose 1-3 matching services ONLY from the SERVICES list (exact names), most relevant first.\n"
            . "3) If the item names or clearly implies a brand/manufacturer, put it in brands using the exact name from the VENDORS list when it exists.\n"
            . "Write title, client, item and spec in English (translate them if the file is in Arabic), and keep brand names, model and part numbers exactly as written.\n"
            . "Reply with JSON only: {\"title\":\"short RFQ title\",\"client\":\"issuing organization or empty\",\"deadline\":\"submission deadline or empty\",\"items\":[{\"item\":\"\",\"qty\":\"\",\"spec\":\"one short line\",\"services\":[\"\"],\"brands\":[\"\"]}]}\n"
            . "SERVICES:\n- " . implode("\n- ", $svcList) . "\nVENDORS: " . implode(', ', array_column($vs, 'name'));
        $GLOBALS['__kb_skip'] = 1;
        // سباق بين 3 مجموعات موديلات، ولا يُقبل إلا رد فيه بنود بصيغة JSON صحيحة
        $GLOBALS['ai_race'] = 3; $GLOBALS['ai_race_ok'] = function ($t) { $d = agent_json_extract($t); return $d && !empty($d['items']); };
        try { $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => mb_substr($txt, 0, 40000)]], 4000, 'analyze'); }
        catch (Throwable $e) { unset($GLOBALS['ai_race'], $GLOBALS['ai_race_ok']); return ['ok' => false, 'error' => $e->getMessage()]; }
        unset($GLOBALS['ai_race'], $GLOBALS['ai_race_ok']);
        $d = agent_json_extract((string)($r['text'] ?? '')); if (!$d || empty($d['items'])) return ['ok' => false, 'error' => t('لم يتمكن الذكاء الاصطناعي من استخراج بنود من الملف.')];
        $svcSet = array_flip($svcList); $lc = []; foreach ($svcList as $sn) $lc[mb_strtolower($sn)] = $sn;
        $rank = ['active' => 0, 'review' => 1, 'potential' => 1, 'paused' => 2];
        $items = []; $all = [];
        foreach (array_slice((array)$d['items'], 0, 80) as $it) {
            $sv = []; foreach ((array)($it['services'] ?? []) as $x) { $x = trim((string)$x); $x = isset($svcSet[$x]) ? $x : ($lc[mb_strtolower($x)] ?? ''); if ($x !== '' && !in_array($x, $sv, true)) $sv[] = $x; }
            $cand = []; // id => [vendor, score]
            foreach ((array)($it['brands'] ?? []) as $b) { $v = $byName[mb_strtolower(trim((string)$b))] ?? null; if ($v) $cand[$v['id']] = [$v, 100]; }
            foreach ($sv as $i => $sn) foreach ($bySvc[$sn] ?? [] as $v) { $sc = 10 - $i * 3; $cand[$v['id']] = [$v, ($cand[$v['id']][1] ?? 0) + $sc]; }
            uasort($cand, function ($x, $y) use ($rank) { return [$y[1], $rank[$x[0]['status']] ?? 3, -(int)$x[0]['rating']] <=> [$x[1], $rank[$y[0]['status']] ?? 3, -(int)$y[0]['rating']]; });
            $vl = []; foreach ($cand as $c) { $v = $c[0]; $vl[] = ['id' => (int)$v['id'], 'name' => $v['name'], 'domain' => (string)$v['domain'], 'status' => (string)$v['status'], 'brand' => $c[1] >= 100, 'reach' => vendors_rfq_emails($v) ? 1 : 0]; $all[$v['id']] = 1; }
            $items[] = ['item' => mb_substr(trim((string)($it['item'] ?? '')), 0, 200), 'qty' => mb_substr(trim((string)($it['qty'] ?? '')), 0, 40), 'spec' => mb_substr(trim((string)($it['spec'] ?? '')), 0, 300), 'services' => $sv, 'vendors' => $vl];
        }
        if ($all) { // موزّعو كل مورد مرشّح، ليظهروا تحته
            $ids = array_keys($all); $in = implode(',', array_fill(0, count($ids), '?'));
            $dq = db()->prepare("SELECT l.vendor_id, d.id, d.name, d.status, (d.email IS NOT NULL AND d.email <> '') OR EXISTS (SELECT 1 FROM vendor_contacts c WHERE c.vendor_id = d.id AND c.email <> '') reach FROM vendor_links l JOIN vendors d ON d.id = l.dist_id WHERE d.workspace_id = ? AND l.vendor_id IN ($in) ORDER BY d.name");
            $dq->execute(array_merge([$wid], $ids)); $dm = []; foreach ($dq->fetchAll() as $r) $dm[(int)$r['vendor_id']][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'status' => (string)$r['status'], 'reach' => (int)$r['reach']];
            foreach ($items as &$it2) foreach ($it2['vendors'] as &$v2) $v2['dists'] = $dm[$v2['id']] ?? []; unset($it2, $v2);
        }
        return ['ok' => true, 'title' => mb_substr((string)($d['title'] ?? ''), 0, 200), 'client' => mb_substr((string)($d['client'] ?? ''), 0, 200), 'deadline' => mb_substr((string)($d['deadline'] ?? ''), 0, 100), 'items' => $items, 'nv' => count($all), 'file' => $name];
}

/* ---------- تسعير RFQ: حفظ الملف مؤقتًا، المستلمون، المرسِل، الإرسال ---------- */
function vendors_rfq_dir(): string { $d = sys_get_temp_dir() . '/aipush_rfq'; if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }
function vendors_rfq_store(int $wid, string $path, string $name, string $mime): string
{
    foreach (glob(vendors_rfq_dir() . '/*') ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old); // أقدم من يوم
    $tok = bin2hex(random_bytes(12)); $base = vendors_rfq_dir() . '/' . $wid . '_' . $tok;
    if (!@copy($path, $base . '.bin')) return '';
    file_put_contents($base . '.json', json_encode(['name' => $name, 'mime' => $mime ?: 'application/octet-stream'], JSON_UNESCAPED_UNICODE));
    return $tok;
}
function vendors_rfq_file(int $wid, string $tok): ?array
{
    if (!preg_match('/^[a-f0-9]{24}$/', $tok)) return null; $base = vendors_rfq_dir() . '/' . $wid . '_' . $tok;
    if (!is_file($base . '.bin')) $base = vendors_rfq_pin_base($wid, $tok); // ملف مثبّت لمسودة: لا يُحذف بعد يوم
    if (!is_file($base . '.bin')) return null; $m = json_decode((string)@file_get_contents($base . '.json'), true) ?: [];
    return ['path' => $base . '.bin', 'name' => (string)($m['name'] ?? 'rfq'), 'mime' => (string)($m['mime'] ?? 'application/octet-stream')];
}
/** سجل طلبات التسعير المرسلة (التسعيرات السابقة) */
function vendors_db8(): void
{
    vendors_db7(); if (setting('vendors_db_v9', '') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS vendor_rfqs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL,
        title VARCHAR(255) NULL, client VARCHAR(190) NULL, deadline VARCHAR(60) NULL, file_name VARCHAR(255) NULL, file_path VARCHAR(255) NULL, sender VARCHAR(12) NULL,
        items MEDIUMTEXT NULL, results MEDIUMTEXT NULL, sent_n INT NOT NULL DEFAULT 0, total_n INT NOT NULL DEFAULT 0, status VARCHAR(12) NOT NULL DEFAULT 'waiting',
        note VARCHAR(2000) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX w (workspace_id, created_at)) DEFAULT CHARSET=utf8mb4");
    save_setting('vendors_db_v9', '1');
}
/** ينقل ملف الطلب من المجلد المؤقت إلى التخزين الدائم ويرجّع مساره النسبي */
function vendors_rfq_keep(int $wid, string $tok): array
{
    $f = vendors_rfq_file($wid, $tok); if (!$f) return ['', ''];
    $ext = strtolower(preg_replace('/[^a-z0-9]/i', '', pathinfo($f['name'], PATHINFO_EXTENSION))); $ext = $ext !== '' ? mb_substr($ext, 0, 5) : 'bin';
    $dir = UPLOADS_DIR . '/rfq/' . $wid; if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $rel = $wid . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    return @copy($f['path'], UPLOADS_DIR . '/rfq/' . $rel) ? [$rel, $f['name']] : ['', $f['name']];
}

/** إيميلات شركة: إيميل الشركة ثم إيميلات أشخاصها (حتى 3) */
function vendors_rfq_emails(array $row): array
{
    $out = []; if (filter_var(trim((string)$row['email']), FILTER_VALIDATE_EMAIL)) $out[] = strtolower(trim((string)$row['email']));
    $st = db()->prepare("SELECT email FROM vendor_contacts WHERE vendor_id = ? AND email IS NOT NULL AND email <> '' ORDER BY id"); $st->execute([(int)$row['id']]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $e) { $e = strtolower(trim((string)$e)); if (filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $out, true)) $out[] = $e; }
    return array_slice($out, 0, 3);
}
/** لكل مورد: إلى الموزعين ونسخة للمورد، وإن لم يكن له موزّع بإيميل فإلى المورد نفسه */
function vendors_rfq_recipients(int $wid, array $vids): array
{
    $vids = array_values(array_unique(array_filter(array_map('intval', $vids)))); if (!$vids) return [];
    $in = implode(',', array_fill(0, count($vids), '?'));
    $st = db()->prepare("SELECT id, name, email FROM vendors WHERE workspace_id = ? AND id IN ($in)"); $st->execute(array_merge([$wid], $vids));
    $dq = db()->prepare('SELECT d.id, d.name, d.email FROM vendor_links l JOIN vendors d ON d.id = l.dist_id WHERE l.vendor_id = ? AND d.workspace_id = ? ORDER BY d.name');
    $out = [];
    foreach ($st->fetchAll() as $v) {
        $ve = vendors_rfq_emails($v); $to = []; $dn = []; $dq->execute([(int)$v['id'], $wid]);
        foreach ($dq->fetchAll() as $d) { $de = vendors_rfq_emails($d); if ($de) { $dn[] = $d['name']; foreach ($de as $e) if (!in_array($e, $to, true)) $to[] = $e; } }
        if ($to) $out[] = ['id' => (int)$v['id'], 'name' => $v['name'], 'mode' => 'dist', 'dists' => $dn, 'to' => array_slice($to, 0, 10), 'cc' => array_values(array_diff($ve, $to))];
        elseif ($ve) $out[] = ['id' => (int)$v['id'], 'name' => $v['name'], 'mode' => 'vendor', 'dists' => [], 'to' => $ve, 'cc' => []];
        else $out[] = ['id' => (int)$v['id'], 'name' => $v['name'], 'mode' => 'none', 'dists' => [], 'to' => [], 'cc' => []];
    }
    return $out;
}
/** المرسِل المتاح: إيميل الشركة من التكاملات، وإيميل المستخدم الشخصي من «حسابي» */
function vendors_rfq_senders(int $wid, int $uid): array
{
    $co = null; if (function_exists('connector') && ($w = connector('smtp', $wid)) && trim((string)($w['credentials']['host'] ?? '')) !== '') { $c = smtp_config($wid); $co = ($c['from'] ?? '') ?: ($c['user'] ?? ''); }
    $pe = null; if (function_exists('uc_mail_get') && ($m = uc_mail_get($uid))) $pe = (string)($m['email'] ?? ($m['user'] ?? '')) ?: t('إيميلك الشخصي');
    $o = ['company' => $co ?: null, 'personal' => $pe ?: null]; foreach (uc_mail_all(uc_shared_id($wid)) as $m) $o['m:' . uc_mail_key((string)$m['email'])] = (string)$m['email']; // بريد Microsoft المشترك
    return $o;
}
/** إرسال رسالة واحدة لعدة مستلمين مع نسخة ومرفق */
/** شعار الشركة من ملف الشركة، لإدراجه داخل رسائل التسعير (صورة مضمّنة cid) */
function vendors_rfq_logo(int $wid, array $c = []): ?array
{
    if (!empty($c['off'])) return null;
    if (!empty($c['out'])) { // شعار عُدّل من نافذة التسعير (تأثير أو خلفية أو صورة أخرى): الصورة نفسها التي ظهرت في المعاينة
        $f = vendors_rfq_lg_path($wid, (string)$c['out']); if (!$f || !is_file($f)) throw new RuntimeException(t('لم نجد ملف الشعار المعدّل. افتح «تعديل الشعار» واختر التأثير من جديد.'));
        return ['cid' => 'logo.' . $c['out'] . '@rfq', 'mime' => 'image/png', 'name' => 'logo.png', 'data' => (string)file_get_contents($f), 'id' => 0] + vendors_rfq_logo_box($f, (string)($c['sz'] ?? 'm'));
    }
    $lg = function_exists('kb_logo') ? kb_logo($wid) : null; if (!$lg || !function_exists('media_file_path')) return null;
    $f = media_file_path($wid, $lg); if (!is_file($f) || filesize($f) > 700 * 1024) return null;
    return ['cid' => 'logo.' . (int)$lg['id'] . '@rfq', 'mime' => (string)$lg['mime'], 'name' => 'logo' . (strrchr((string)$lg['path'], '.') ?: '.png'), 'data' => (string)file_get_contents($f), 'id' => (int)$lg['id']] + vendors_rfq_logo_box($f, 'm');
}
/** أبعاد عرض الشعار في الرسالة بالبكسل: Outlook يتجاهل max-height فنحدّد العرض والارتفاع صراحةً */
function vendors_rfq_logo_box(string $file, string $sz): array
{
    [$mw, $mh] = ['s' => [140, 36], 'm' => [200, 56], 'l' => [300, 84]][$sz] ?? [200, 56]; $i = @getimagesize($file); if (!$i || !$i[0] || !$i[1]) return ['w' => 0, 'h' => 0];
    $k = min($mw / $i[0], $mh / $i[1]); return ['w' => max(1, (int)round($i[0] * $k)), 'h' => max(1, (int)round($i[1] * $k))];
}
/** صور الشعار المعدّل: PNG اسمها من محتواها، ولا تُحذف مع المسودات لأن أكثر من طلب قد يستخدمها */
function vendors_rfq_lg_path(int $wid, string $h): ?string { return preg_match('/^[a-f0-9]{24}$/', $h) ? UPLOADS_DIR . '/rfq/' . $wid . '/l_' . $h . '.png' : null; }
function vendors_rfq_lg_put(int $wid, string $tmp): string
{
    $i = @getimagesize($tmp); if (!$i || $i[2] !== IMAGETYPE_PNG || $i[0] > 2400 || $i[1] > 2400 || filesize($tmp) > 4 * 1024 * 1024) return '';
    $h = substr(sha1_file($tmp), 0, 24); $f = vendors_rfq_lg_path($wid, $h); if (is_file($f)) return $h;
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true); return @copy($tmp, $f) ? $h : '';
}
/** إعدادات الشعار كما يرسلها المتصفح: نقبل الحقول المعروفة فقط */
function vendors_rfq_lg_clean(int $wid, $c): ?array
{
    if (!is_array($c)) return null; $hx = function ($v) use ($wid) { $f = vendors_rfq_lg_path($wid, (string)$v); return $f && is_file($f) ? (string)$v : ''; };
    return ['src' => $hx($c['src'] ?? ''), 'kid' => (int)($c['kid'] ?? 0), 'fx' => in_array($c['fx'] ?? '', ['gray', 'w2b', 'b2w', 'invert', 'black', 'white'], true) ? $c['fx'] : 'none', 'bg' => preg_match('/^#[0-9a-f]{6}$/i', (string)($c['bg'] ?? '')) ? (string)$c['bg'] : '',
        'ab' => empty($c['ab']) ? 0 : 1, 'rm' => empty($c['rm']) ? 0 : 1, 'sz' => in_array($c['sz'] ?? '', ['s', 'l'], true) ? $c['sz'] : 'm', 'off' => empty($c['off']) ? 0 : 1, 'out' => $hx($c['out'] ?? '')];
}

/** يعيد معرّف الرسالة (Message-ID) إن عُرف، ليُطابَق به ردّ المورد */
function vendors_rfq_mail(string $sender, int $uid, int $wid, array $to, array $cc, string $subject, string $html, array $atts = [], ?array $inline = null, string $shared = ''): string
{
    if (defined('DEMO_MODE') && DEMO_MODE) { demo_sim_log('email', $subject); return ''; }
    $files = []; $tot = 0;
    foreach ($atts as $a) { if (!$a || !is_file($a['path'])) continue; $sz = filesize($a['path']); if ($tot + $sz > 20 * 1024 * 1024) throw new MailException(t('مجموع المرفقات أكبر من 20 ميجابايت. أزل بعضها ثم أعد الإرسال.')); $tot += $sz; $files[] = $a + ['data' => (string)file_get_contents($a['path'])]; }
    $mu = $shared !== '' ? uc_shared_id($wid) : $uid; // $shared: بصمة البريد المشترك المختار
    if ($shared !== '' && !uc_mail_get($mu, $shared)) throw new MailException(t('لم يعد هذا البريد مشتركًا في شركتك.'));
    if (($shared !== '' || $sender === 'personal') && ($mm = uc_mail_get($mu, $shared)) && ($mm['type'] ?? '') === 'ms') {
        $msg = ['subject' => $subject, 'body' => ['contentType' => 'HTML', 'content' => $html], 'toRecipients' => array_map(function ($e) { return ['emailAddress' => ['address' => $e]]; }, $to), 'ccRecipients' => array_map(function ($e) { return ['emailAddress' => ['address' => $e]]; }, $cc)];
        if ($inline) $msg['attachments'][] = ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $inline['name'], 'contentType' => $inline['mime'], 'contentBytes' => base64_encode($inline['data']), 'isInline' => true, 'contentId' => $inline['cid']];
        $gs = 0; foreach ($files as $f) { if ($gs + strlen($f['data']) > 3 * 1024 * 1024) throw new MailException(t('بريد Microsoft لا يرسل مرفقات مجموعها أكبر من 3 ميجابايت. صغّرها أو أرسل من إيميل الشركة.')); $gs += strlen($f['data']); $msg['attachments'][] = ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $f['name'], 'contentType' => $f['mime'], 'contentBytes' => base64_encode($f['data'])]; }
        uc_ms_graph('POST', uc_ms_root($mm) . '/sendMail', uc_ms_access($mu, $shared), ['message' => $msg + uc_ms_from($mm), 'saveToSentItems' => true]); return '';
    }
    $c = $sender === 'personal' ? uc_mail_config($uid) : smtp_config($wid);
    if (!$c || ($sender === 'company' && ($c['scope'] ?? '') !== 'workspace')) throw new MailException($sender === 'personal' ? t('اربط إيميلك من «حسابي» أولًا.') : t('اربط إيميل الشركة من التكاملات أولًا.'));
    $from = ($c['from'] ?? '') ?: $c['user']; $enc = function ($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; }; $b = 'b_' . bin2hex(random_bytes(10));
    $h = ['MIME-Version: 1.0', 'From: ' . (($c['from_name'] ?? '') !== '' ? $enc($c['from_name']) . ' ' : '') . '<' . $from . '>', 'Date: ' . date('r'),
        'Message-ID: <' . ($mid = bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@') ?: '@local', 1)) . '>', 'Subject: ' . $enc($subject),
        'To: ' . implode(', ', array_map(function ($e) { return '<' . $e . '>'; }, $to))];
    if ($cc) $h[] = 'Cc: ' . implode(', ', array_map(function ($e) { return '<' . $e . '>'; }, $cc));
    $htmlPart = "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
    if ($inline) { $rb = 'r_' . bin2hex(random_bytes(10)); // النص + الشعار المضمّن
        $htmlPart = "Content-Type: multipart/related; boundary=\"$rb\"\r\n\r\n--$rb\r\n" . $htmlPart . "--$rb\r\nContent-Type: " . $inline['mime'] . "\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <" . $inline['cid'] . ">\r\nContent-Disposition: inline; filename=\"" . $inline['name'] . "\"\r\n\r\n" . chunk_split(base64_encode($inline['data'])) . "--$rb--\r\n"; }
    if (!$files) { [$hh, $body] = explode("\r\n\r\n", $htmlPart, 2); foreach (explode("\r\n", $hh) as $x) $h[] = $x; }
    else { $h[] = 'Content-Type: multipart/mixed; boundary="' . $b . '"';
        $body = "--$b\r\n" . $htmlPart;
        foreach ($files as $f) $body .= "--$b\r\nContent-Type: " . $f['mime'] . '; name="' . $enc($f['name']) . "\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"" . $enc($f['name']) . "\"\r\n\r\n" . chunk_split(base64_encode($f['data']));
        $body .= "--$b--\r\n"; }
    // كل مستلم رسالة SMTP مستقلة: إن قبل الخادم بعضهم ورفض غيرهم فالرسالة أُرسلت فعلًا، ولا تُعاد لمن وصلته
    $bad = []; $n = 0; $err = null; foreach (array_values(array_unique(array_merge($to, $cc))) as $r) { try { smtp_send($c, $from, $r, $h, $body); $n++; } catch (Throwable $e) { $bad[] = $r; $err = $e; if (!$n) break; } }
    if (!$n && $err) throw $err;
    $GLOBALS['rfq_mail_bad'] = $bad;
    return $mid;
}

/** v10: مسودات التسعير. كل ملف يُرفع يصبح مسودة في السجل عند الخطوة التي وقف عندها المستخدم */
function vendors_db9(): void
{
    vendors_db8(); if (setting('vendors_db_v10', '') === '1') return;
    try { db()->exec('ALTER TABLE vendor_rfqs ADD COLUMN state MEDIUMTEXT NULL, ADD COLUMN step VARCHAR(12) NULL'); } catch (Throwable $e) {}
    save_setting('vendors_db_v10', '1');
}
function vendors_rfq_pin_base(int $wid, string $tok): string { return UPLOADS_DIR . '/rfq/' . $wid . '/t_' . $tok; }
/** ينسخ ملفًا مؤقتًا (الملف الأصلي أو مرفقًا) إلى تخزين دائم حتى تبقى المسودة كاملة بعد أيام */
function vendors_rfq_pin(int $wid, string $tok): bool
{
    if (!preg_match('/^[a-f0-9]{24}$/', $tok)) return false; $dst = vendors_rfq_pin_base($wid, $tok); if (is_file($dst . '.bin')) return true;
    $src = vendors_rfq_dir() . '/' . $wid . '_' . $tok; if (!is_file($src . '.bin')) return false;
    if (!is_dir(dirname($dst))) @mkdir(dirname($dst), 0775, true);
    return @copy($src . '.bin', $dst . '.bin') && @copy($src . '.json', $dst . '.json');
}
function vendors_rfq_unpin(int $wid, string $state): void
{
    preg_match_all('/"tok":"([a-f0-9]{24})"/', $state, $m); foreach (array_unique($m[1]) as $t) { $b = vendors_rfq_pin_base($wid, $t); @unlink($b . '.bin'); @unlink($b . '.json'); @unlink($b . '.txt'); }
}

/** قراءة سريعة للملف دون ذكاء اصطناعي: حجمه، والموردون والخدمات المذكورة فيه، والتواريخ، والعناوين */
function vendors_rfq_scan(string $txt, array $vs, array $svcList): array
{
    $low = mb_strtolower($txt); $fv = []; $fs = [];
    foreach ($vs as $v) { $n = trim((string)$v['name']); if (mb_strlen($n) >= 3 && preg_match('/(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($n), '/') . '(?![\p{L}\p{N}])/u', $low)) $fv[$n] = substr_count($low, mb_strtolower($n)); }
    arsort($fv);
    foreach ($svcList as $sn) { $sn = trim((string)$sn); if (mb_strlen($sn) >= 4 && preg_match('/(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($sn), '/') . '(?![\p{L}\p{N}])/u', $low)) $fs[] = $sn; }
    $mo = 'Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec';
    preg_match_all('/\b(?:\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{4}|(?:' . $mo . ')[a-z]*\.? \d{1,2},? \d{4}|\d{1,2} (?:' . $mo . ')[a-z]* \d{4})\b/i', $txt, $dm);
    $heads = [];
    foreach (preg_split('/\R/u', $txt) as $l) { $l = trim(preg_replace('/\s+/u', ' ', $l)); $n = mb_strlen($l);
        if ($n < 6 || $n > 80 || isset($heads[$l])) continue;
        if (preg_match('/^(\d+(\.\d+)*[.)]?\s+\p{L}|[A-Z][A-Z0-9 &\/\-,]{5,}$)/u', $l) || (mb_substr($l, -1) === ':' && $n < 60)) $heads[$l] = 1;
        if (count($heads) >= 10) break; }
    return ['ph' => 'ai', 'chars' => mb_strlen($txt), 'words' => count(preg_split('/\s+/u', trim($txt))), 'vendors' => array_slice(array_keys($fv), 0, 14), 'nv' => count($fv), 'v_total' => count($vs),
        'services' => array_slice($fs, 0, 14), 'ns' => count($fs), 's_total' => count($svcList), 'dates' => array_slice(array_values(array_unique($dm[0])), 0, 4), 'heads' => array_keys($heads)];
}

/** أسماء خدمات (تخصصات) الشركة من عمود services: نص أو {name} */
function vendors_svc_names($json): array
{
    $o = []; foreach ((array)json_decode((string)$json, true) as $x) { $n = trim(is_array($x) ? (string)($x['name'] ?? '') : (string)$x); if ($n !== '' && $n !== '[]') $o[] = $n; } return array_values(array_unique($o));
}

/** شركات تقدّم تخصصات (خدمات) معيّنة، بترتيب ترشيح التحليل نفسه: الأقرب للتخصص الأول، ثم من نتعامل معهم، ثم التقييم */
function vendors_rfq_by_svc(int $wid, array $svc): array
{
    $want = []; foreach (array_slice($svc, 0, 6) as $x) { $x = is_scalar($x) ? mb_strtolower(trim((string)$x)) : ''; if ($x !== '' && !isset($want[$x])) $want[$x] = 10 - count($want) * 3; } if (!$want) return [];
    $q = db()->prepare("SELECT v.id, v.name, v.domain, v.status, v.rating, v.services, (v.email IS NOT NULL AND v.email <> '') OR EXISTS (SELECT 1 FROM vendor_contacts c WHERE c.vendor_id = v.id AND c.email <> '') reach FROM vendors v WHERE v.workspace_id = ?"); $q->execute([$wid]);
    $rk = ['active' => 0, 'review' => 1, 'potential' => 1, 'paused' => 2]; $c = [];
    foreach ($q->fetchAll() as $v) { $n = vendors_svc_names($v['services']); $sc = 0; $hit = false; foreach ($n as $x) if (isset($want[mb_strtolower($x)])) { $sc += $want[mb_strtolower($x)]; $hit = true; }
        if ($hit) $c[(int)$v['id']] = ['k' => [-$sc, $rk[$v['status']] ?? 3, -(int)$v['rating'], $v['name']], 'v' => ['id' => (int)$v['id'], 'name' => $v['name'], 'domain' => (string)$v['domain'], 'status' => (string)$v['status'], 'brand' => false, 'reach' => (int)$v['reach'], 'svc' => $n, 'dists' => []]]; }
    if (!$c) return []; uasort($c, function ($a, $b) { return $a['k'] <=> $b['k']; }); $in = implode(',', array_fill(0, count($c), '?'));
    $dq = db()->prepare("SELECT l.vendor_id, d.id, d.name, d.status, (d.email IS NOT NULL AND d.email <> '') OR EXISTS (SELECT 1 FROM vendor_contacts c WHERE c.vendor_id = d.id AND c.email <> '') reach FROM vendor_links l JOIN vendors d ON d.id = l.dist_id WHERE d.workspace_id = ? AND l.vendor_id IN ($in) ORDER BY d.name");
    $dq->execute(array_merge([$wid], array_keys($c))); foreach ($dq->fetchAll() as $r) $c[(int)$r['vendor_id']]['v']['dists'][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'status' => (string)$r['status'], 'reach' => (int)$r['reach']];
    return array_values(array_column($c, 'v'));
}

/** عروض الأسعار المستلمة ردًّا على طلب تسعير: ملف كل شركة وأسعار بنودها */
function vendors_db10(): void
{
    vendors_db9(); if (setting('vendors_db_v11', '') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS vendor_rfq_quotes (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, rfq_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL,
        file_name VARCHAR(255) NULL, file_path VARCHAR(255) NULL, total DECIMAL(17,3) NULL, cur VARCHAR(3) NULL, valid VARCHAR(60) NULL, `lead` VARCHAR(40) NULL, items MEDIUMTEXT NULL, txt MEDIUMTEXT NULL,
        src VARCHAR(10) NOT NULL DEFAULT 'upload', created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX r (workspace_id, rfq_id, vendor_id)) DEFAULT CHARSET=utf8mb4");
    save_setting('vendors_db_v11', '1');
}
/** رقم واتساب الدولي (أرقام فقط) من رقم الشركة ودولتها، أو '' إن تعذّر */
function vendors_wa($phone, $country): string
{
    $p = trim((string)$phone); if ($p === '') return '';
    $d = preg_replace('/\D/', '', crm_norm_phone($p, (string)$country)); return strlen($d) >= 8 && strlen($d) <= 15 ? $d : '';
}
/**
 * سعر كما كتبه المستخدم إلى نص عشري: «1,234.50» و«1.234,50» و«١٢٣٤٫٥» كلها 1234.5.
 * '' إن كان فارغًا، وnull إن كان سالبًا أو غير مفهوم أو ملتبسًا (1.234 قد تعني 1234 أو 1.23).
 */
/** دنانير وريال عُمان بثلاث خانات عشرية: 125.750 فيها كسر لا آلاف */
function vendors_dec3(string $cur): bool { return in_array(strtoupper($cur), ['KWD', 'BHD', 'OMR', 'JOD', 'TND', 'IQD', 'LYD'], true); }
function vendors_price($s, string $cur = ''): ?string
{
    $d3 = vendors_dec3($cur);
    $s = strtr(trim((string)$s), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٬' => "'", '’' => "'", '،' => ',']);
    if ($s === '') return ''; if (!preg_match('/^([^\d]*)(\d(?:[\d.,٫\'\s]*\d)?)([^\d]*)$/u', $s, $m) || preg_match('/[-−–(]/u', $m[1])) return null;
    $n = preg_replace('/\s+/u', "'", $m[2]);
    if (preg_match('/^\d+$/', $n) || ($d3 && preg_match('/^\d+\.\d{3}$/', $n))) return (string)round((float)$n, 3);
    if (preg_match('/^(\d{1,3}(?:\'\d{3})+|\d+)(?:[.,٫](\d+))?$/u', $n, $x) && !(preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/', $n))) $v = str_replace("'", '', $x[1]) . '.' . ($x[2] ?? '0');
    elseif (preg_match('/^\d{1,3}(?:,\d{3})+(?:[.٫](\d+))?$/u', $n, $x)) $v = str_replace(',', '', preg_replace('/[.٫]\d+$/u', '', $n)) . '.' . ($x[1] ?? '0'); // 1,234 و1,234.50
    elseif (preg_match('/^\d{1,3}(?:\.\d{3})+[,٫](\d+)$/u', $n, $x) || preg_match('/^\d{1,3}(?:\.\d{3}){2,}$/', $n)) $v = str_replace('.', '', preg_replace('/[,٫]\d+$/u', '', $n)) . '.' . ($x[1] ?? '0'); // 1.234,50 و1.234.567
    else return null;
    return (string)round((float)$v, $d3 ? 3 : 2);
}
/** رقم مكتوب بأي صيغة إلى نص عشري، أو '' إن كان فارغًا أو غير مفهوم */
function vendors_q_num($s, string $cur = ''): string { return (string)vendors_price($s, $cur); }
/** قراءة أولية من نص عرض السعر دون ذكاء اصطناعي: الإجمالي والعملة ومدة التوريد وصلاحية العرض. تُعرض على المستخدم ليعتمدها، ولا تُحفظ تلقائيًّا. */
function vendors_q_guess(string $txt): array
{
    $g = ['total' => '', 'cur' => '', 'lead' => '', 'valid' => '']; if ($txt === '') return $g;
    $curs = ['SAR' => 'SAR|SR\b|ر\.?\s?س|ريال', 'USD' => 'USD|US\$|\$|دولار', 'EUR' => 'EUR|€|يورو', 'AED' => 'AED|درهم', 'EGP' => 'EGP|جنيه', 'KWD' => 'KWD|د\.?\s?ك', 'QAR' => 'QAR', 'BHD' => 'BHD', 'OMR' => 'OMR', 'GBP' => 'GBP|£'];
    $best = 0; foreach ($curs as $c => $re) { $n = preg_match_all('/' . $re . '/iu', $txt); if ($n > $best) { $best = $n; $g['cur'] = $c; } }
    $num = '(\d(?:[\d.,٬٫]*\d)?)'; $tot = [];
    foreach ([['/(?:grand\s*total|total\s*(?:incl[a-z.]*\s*vat|with\s*vat|amount\s*due|payable)|net\s*(?:total|amount)|الإجمالي\s*(?:الكلي|النهائي|شامل[^\n\d]{0,25})|المبلغ\s*الإجمالي|الصافي)[^\d\n]{0,40}' . $num . '/iu', 2], ['/(?:\btotal\b|الإجمالي|الاجمالي|المجموع)[^\d\n]{0,40}' . $num . '/iu', 1]] as [$re, $w])
        if (preg_match_all($re, $txt, $m)) foreach ($m[1] as $x) { $v = (float)vendors_q_num($x, (string)$g['cur']); if ($v > 0) $tot[] = [$w, $v]; }
    if ($tot) { usort($tot, function ($a, $b) { return [$b[0], $b[1]] <=> [$a[0], $a[1]]; }); $g['total'] = (string)round($tot[0][1], vendors_dec3((string)$g['cur']) ? 3 : 2); }
    $per = '(\d{1,3}\s*(?:(?:-|to|–|إلى)\s*\d{1,3}\s*)?(?:working\s+|business\s+|calendar\s+)?(?:days?|weeks?|months?|يوم(?:ًا)?|أيام|ايام|أسبوع|أسابيع|اسابيع|شهر|أشهر))';
    if (preg_match('/(?:delivery|lead\s*time|ETA|التوريد|التسليم)[^\n]{0,50}?' . $per . '/iu', $txt, $m)) $g['lead'] = mb_substr(trim(preg_replace('/\s+/u', ' ', $m[1])), 0, 40);
    if (preg_match('/(?:valid(?:ity)?|صلاحية|ساري)[^\n]{0,50}?' . $per . '/iu', $txt, $m)) $g['valid'] = mb_substr(trim(preg_replace('/\s+/u', ' ', $m[1])), 0, 60);
    return $g;
}
/** عروض طلب تسعير (الأحدث أولًا)، دون النص المستخرج */
function vendors_q_list(int $wid, int $rid): array
{
    if (function_exists('vendors_db11')) vendors_db11();
    $q = db()->prepare('SELECT q.id, q.vendor_id, q.file_name, q.file_path, q.total, q.cur, q.valid, q.`lead`, q.items, q.src, q.created_at, q.from_addr, q.created_by, q.guess, IF(q.file_path IS NULL AND q.src = \'mail\', LEFT(q.txt, 1500), NULL) body, u.name by_name FROM vendor_rfq_quotes q LEFT JOIN users u ON u.id = q.created_by WHERE q.workspace_id = ? AND q.rfq_id = ? ORDER BY q.id DESC');
    $q->execute([$wid, $rid]); $o = [];
    foreach ($q->fetchAll() as $r) $o[] = ['id' => (int)$r['id'], 'cid' => (int)$r['vendor_id'], 'uid' => (int)$r['created_by'], 'file' => (string)$r['file_name'], 'has_file' => (bool)$r['file_path'], 'total' => $r['total'] === null ? '' : (string)(float)$r['total'], 'cur' => (string)$r['cur'], 'valid' => (string)$r['valid'], 'lead' => (string)$r['lead'],
        'items' => json_decode((string)$r['items'], true) ?: [], 'src' => (string)$r['src'], 'at' => (string)$r['created_at'], 'by' => (string)$r['by_name'], 'from' => (string)$r['from_addr'], 'guess' => json_decode((string)$r['guess'], true) ?: null, 'body' => (string)$r['body'], 'dl' => url('vendors', ['rfq_qfile' => (int)$r['id']])];
    return $o;
}
/** وصول عرض من شركة يحدّث ردّها في سجل الطلب (بنفس قواعد التسجيل اليدوي)، فتبقى المؤشرات وأقل سعر والتصدير صحيحة */
function vendors_q_sync(int $wid, int $rid, int $cid, array $set = []): ?array
{
    return vendors_rfq_edit($wid, $rid, function (array &$rs, string &$st) use ($cid, $set) { $hit = false;
        foreach ($rs as $k => $x) { if ((int)($x['id'] ?? 0) !== $cid) continue; $hit = true; $rs[$k]['reply'] = 'replied';
            foreach (['price', 'cur', 'lead'] as $f) if (isset($set[$f]) && $set[$f] !== '') $rs[$k][$f] = $set[$f]; }
        if ($hit && $st === 'waiting') $st = 'quoted';
        return $hit; });
}
/**
 * تعديل ردود الطلب وحالته داخل معاملة تحجز صفه: رسالتان تُرسلان معًا، أو رد يصل أثناء الإرسال، لا يمحو أحدهما الآخر.
 * تأخذ $fn الردود والحالة بالمرجع وتعيد false لإلغاء التعديل. النتيجة [الردود، الحالة] أو null إن لم يوجد الطلب أو أُلغي.
 */
function vendors_rfq_edit(int $wid, int $rid, callable $fn): ?array
{
    $pdo = db(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $q = $pdo->prepare("SELECT results, status, total_n FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft' FOR UPDATE"); $q->execute([$rid, $wid]); $row = $q->fetch();
        $rs = $row ? (json_decode((string)$row['results'], true) ?: []) : []; $st = (string)($row['status'] ?? '');
        if (!$row || $fn($rs, $st) === false) { if ($own) $pdo->rollBack(); return null; }
        $okN = count(array_filter($rs, function ($x) { return !empty($x['ok']); }));
        $pdo->prepare('UPDATE vendor_rfqs SET results = ?, status = ?, sent_n = ?, total_n = GREATEST(total_n, ?) WHERE id = ? AND workspace_id = ?')->execute([json_encode($rs, JSON_UNESCAPED_UNICODE), $st, $okN, count($rs), $rid, $wid]); vendors_rfq_dirty($rid);
        if ($own) $pdo->commit(); return [$rs, $st];
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
/** شركة يجري الإرسال إليها الآن (محاولة أقدم من 3 دقائق تُعد منقطعة) */
function vendors_rfq_sending(array $x): bool { return empty($x['ok']) && (int)($x['sending'] ?? 0) > time() - 180; }
/** الدومين بلا بروتوكول ولا www ولا مسار؛ null إن كان مكتوبًا بشكل غير صحيح */
function vendors_dom($s): ?string
{
    $d = strtolower(preg_replace('~[/?#:].*$~', '', preg_replace('~^(https?://)?(www\.)?~i', '', mb_substr(trim((string)$s), 0, 190))));
    return $d === '' || preg_match('~^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$~', $d) ? $d : null;
}
/** بحث LIKE حرفي: علامات % و_ و\ في نص المستخدم تُطابق نفسها */
function vendors_like(string $s): string { return '%' . addcslashes($s, '\\%_') . '%'; }
/** معرّف نسخة المسودة: حفظ من نافذة قديمة لا يمحو ما حُفظ من نافذة أحدث */
function vendors_rfq_rev(string $state): string { return substr(sha1($state), 0, 12); }
/** أنواع ملفات طلب التسعير ومرفقاته */
function vendors_rfq_ext_ok(string $name, bool $att = false): bool
{
    return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), array_merge(['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'png', 'jpg', 'jpeg'], $att ? ['webp', 'gif', 'ppt', 'pptx', 'zip', 'rar', '7z', 'dwg', 'dxf', 'eml', 'msg', 'rtf', 'odt', 'ods', 'xml', 'json'] : []), true);
}
/** نص ملف العرض دون أي ذكاء اصطناعي: الصور وملفات PDF الممسوحة ضوئيًّا تُحفظ ولا تُقرأ */
function vendors_q_text(string $path, string $name): string
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION)); $t = '';
    try {
        if (in_array($ext, ['txt', 'csv'], true)) $t = (string)file_get_contents($path);
        elseif (in_array($ext, ['docx', 'xlsx'], true) && function_exists('kb_office')) $t = kb_office($path, $ext);
        elseif ($ext === 'pdf') {
            if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) { $bin = trim((string)@shell_exec('command -v pdftotext 2>/dev/null')); if ($bin !== '') $t = (string)@shell_exec(escapeshellarg($bin) . ' -layout -enc UTF-8 ' . escapeshellarg($path) . ' - 2>/dev/null'); }
            if (mb_strlen(preg_replace('/\s+/u', '', $t)) < 8 && is_file(__DIR__ . '/../vendor/autoload.php')) { require_once __DIR__ . '/../vendor/autoload.php'; $t = (string)(new \Smalot\PdfParser\Parser())->parseFile($path)->getText(); }
        }
    } catch (Throwable $e) { $t = ''; }
    if (function_exists('kb_clean')) $t = kb_clean($t);
    return mb_strlen(preg_replace('/\s+/u', '', $t)) >= 8 ? mb_substr(trim($t), 0, 60000) : '';
}
/** الكمية الرقمية من نص الكمية: أول رقم فقط («1200 m» = 1200، «10-12» = 10)، و1 إن لم يوجد رقم */
function vendors_q_qty($s): float
{
    $s = strtr((string)$s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    if (!preg_match('/\d[\d,٬]*(?:\.\d+)?/u', $s, $m)) return 1.0; $v = (float)str_replace([',', '٬'], '', $m[0]); return $v > 0 ? $v : 1.0;
}
function vendors_q_sum(array $all, array $lines, string $cur = ''): ?float
{
    $s = 0.0; $any = false; foreach ($lines as $x) { $i = (int)($x['i'] ?? -1); if (!isset($all[$i]) || ($x['p'] ?? '') === '') continue; $any = true; $s += (float)$x['p'] * vendors_q_qty($all[$i]['qty'] ?? ''); }
    return $any ? round($s, vendors_dec3($cur) ? 3 : 2) : null;
}
/** آخر سعر وحدة قدّمته كل شركة للبند نفسه أو لبند مشابه: [اسم البند => [شركة => [السعر، العملة، الشهر، الاسم إن كان مشابهًا، عنوان الطلب]]] */
function vendors_prev_prices(int $wid, array $names, int $skip = 0): array
{
    $tok = function ($s) { return array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$s)), fn($x) => $x !== ''))); };
    $want = []; foreach ($names as $n) if (is_string($n) && ($k = $tok($n))) $want[$n] = $k; if (!$want) return [];
    $q = db()->prepare("SELECT q.vendor_id, q.items ql, q.cur, q.created_at, r.items rl, r.title FROM vendor_rfq_quotes q JOIN vendor_rfqs r ON r.id = q.rfq_id AND r.workspace_id = q.workspace_id WHERE q.workspace_id = ? AND q.rfq_id <> ? AND q.items IS NOT NULL AND q.items <> '[]' ORDER BY q.id DESC LIMIT 1000"); $q->execute([$wid, $skip]); $o = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $all = json_decode((string)$r['rl'], true) ?: []; $v = (int)$r['vendor_id'];
        foreach (json_decode((string)$r['ql'], true) ?: [] as $l) { $p = (string)($l['p'] ?? ''); $nm = trim((string)($all[(int)($l['i'] ?? -1)]['item'] ?? '')); if ($p === '' || (float)$p <= 0 || $nm === '') continue; $k = $tok($nm);
            foreach ($want as $n => $w) { $same = !array_diff($w, $k) && !array_diff($k, $w); [$a, $b] = count($w) <= count($k) ? [$w, $k] : [$k, $w];
                if (!$same && (count($a) < 2 || !preg_grep('/\d/', $a) || array_diff($a, $b))) continue; // المشابه: كل كلمات الأقصر داخل الأطول، وفيها رقم طراز
                $c = $o[$n][$v] ?? null; if ($c && ($c[3] === '' || !$same)) continue; // الأحدث أولًا، والمطابق يغلب المشابه
                $o[$n][$v] = [(float)$p, (string)$r['cur'], fmt_date((string)$r['created_at'], 'm/Y'), $same ? '' : $nm, (string)$r['title']]; } } }
    return $o;
}
/** الحد الفعلي لحجم الرفع بالميجابايت (لا يتجاوز 10) */
function vendors_q_max_mb(): int
{
    $mb = function ($v) { $v = trim((string)$v); if ($v === '') return 10; $n = (float)$v; $u = strtolower(substr($v, -1)); if ($u === 'g') $n *= 1024; elseif ($u === 'k') $n /= 1024; elseif ($u !== 'm') $n /= 1048576; return $n > 0 ? $n : 10; };
    return (int)max(1, floor(min(10, $mb(ini_get('upload_max_filesize')), $mb(ini_get('post_max_size')))));
}
/** حفظ أسعار شركة على آخر عرض مستلم منها (أو عرض يدوي جديد). $d: total, cur, valid, lead, items[{i,p,n}] */
function vendors_q_save(int $wid, int $rid, int $cid, array $d, int $uid = 0): ?array
{
    $q = db()->prepare("SELECT items, results FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$rid, $wid]); $row = $q->fetch(); if (!$row) return null;
    $all = json_decode((string)$row['items'], true) ?: []; $ln = [];
    foreach (array_slice((array)($d['items'] ?? []), 0, 200) as $x) { $i = (int)($x['i'] ?? -1); if (!isset($all[$i]) || isset($ln[$i])) continue; $p = vendors_q_num($x['p'] ?? '', (string)($d['cur'] ?? '')); $nt = mb_substr(trim((string)($x['n'] ?? '')), 0, 200); if ($p === '' && $nt === '') continue; $ln[$i] = ['i' => $i, 'p' => $p, 'n' => $nt]; }
    $ln = array_values($ln); $sum = vendors_q_sum($all, $ln, (string)($d['cur'] ?? ''));
    $q = db()->prepare('SELECT id, items, cur FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? ORDER BY id DESC LIMIT 1'); $q->execute([$wid, $rid, $cid]); $old = $q->fetch();
    $oldSum = $old ? vendors_q_sum($all, json_decode((string)$old['items'], true) ?: [], (string)$old['cur']) : null;
    // الإجمالي المسجَّل يتبع مجموع البنود ما دام فارغًا أو مساويًا لمجموعها السابق؛ وإن كتبه المستخدم بنفسه (مثلًا شاملًا الضريبة) يبقى كما هو
    $tot = vendors_q_num($d['total'] ?? '', (string)($d['cur'] ?? '')); if ($sum !== null && ($tot === '' || ($oldSum !== null && abs((float)$tot - $oldSum) < (vendors_dec3((string)($d['cur'] ?? '')) ? 0.0005 : 0.005)))) $tot = (string)$sum;
    $cur = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)($d['cur'] ?? '')), 0, 3)); $valid = mb_substr(trim((string)($d['valid'] ?? '')), 0, 60); $lead = mb_substr(trim((string)($d['lead'] ?? '')), 0, 40);
    $sy = vendors_q_sync($wid, $rid, $cid, ['price' => $tot, 'cur' => $cur, 'lead' => $lead]); if (!$sy) return null;
    $vals = [$tot === '' ? null : $tot, $cur ?: null, $valid ?: null, $lead ?: null, json_encode($ln, JSON_UNESCAPED_UNICODE)];
    if ($old) db()->prepare('UPDATE vendor_rfq_quotes SET total = ?, cur = ?, valid = ?, `lead` = ?, items = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge($vals, [(int)$old['id'], $wid]));
    else db()->prepare("INSERT INTO vendor_rfq_quotes (total, cur, valid, `lead`, items, workspace_id, rfq_id, vendor_id, src, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'manual', ?)")->execute(array_merge($vals, [$wid, $rid, $cid, $uid ?: null]));
    try { db()->prepare('UPDATE vendor_rfq_quotes SET guess = NULL WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ?')->execute([$wid, $rid, $cid]); } catch (Throwable $e) {} // القراءة المعلّقة حُسمت
    log_activity('vendors.rfq_quote', '#' . $rid . ' · ' . $cid);
    return $sy;
}
