<?php
/**
 * أداة الإرسال من واتساب ويب في إضافة المتصفح: ما يحتاجه المتصفح من المنصة.
 * الإرسال نفسه يتم من واتساب ويب عند المستخدم، لمن يملك صلاحية الإرسال الجماعي وبمفتاح يسمح بالكتابة. هنا: العملاء، وتصحيح الأرقام، وقائمة «لا تراسل» نفسها في صفحات واتساب، وسجل العميل.
 */

function ext_wa_setup(array $a): array
{
    $st = []; foreach (crm_pipelines() as $p => $pn) foreach (crm_stages_in((string)$p) as $k => $v) $st[] = ['p' => (string)$p, 'k' => (string)$k, 'n' => (string)$pn . ' · ' . (is_array($v) ? (string)($v[0] ?? $k) : (string)$v)];
    $all = mcp_lead_uid() === 0;
    return ['ws' => (string)ws('name'), 'stages' => $st, 'members' => $all ? array_map(fn($m) => ['id' => (int)$m['id'], 'n' => (string)$m['name']], crm_members()) : [],
        'replies' => array_map(fn($r) => ['k' => (string)$r['shortcut'], 't' => (string)$r['body']], array_slice(saved_replies((int)ws('id')), 0, 200))];
}

/** عملاء لهم رقم، ضمن ما يحق لصاحب المفتاح رؤيته */
function ext_wa_leads(array $a): array
{
    $w = ["workspace_id = ?", "phone IS NOT NULL", "phone <> ''"]; $v = [(int)ws('id')];
    $s = ext_clip($a['stage'] ?? '', 60); $p = ext_clip($a['pipe'] ?? '', 60); $q = ext_clip($a['q'] ?? '', 80); $o = (int)($a['owner'] ?? 0);
    if ($p !== '') { $w[] = "COALESCE(NULLIF(pipeline, ''), 'sales') = ?"; $v[] = $p; } if ($s !== '') { $w[] = 'stage = ?'; $v[] = $s; }
    if ($o > 0) { $w[] = 'owner_id = ?'; $v[] = $o; }
    if ($q !== '') { $l = '%' . addcslashes($q, '%_\\') . '%'; $w[] = '(name LIKE ? OR company LIKE ?)'; array_push($v, $l, $l); }
    $c = implode(' AND ', $w) . mcp_lead_sql(); $n = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE $c"); $n->execute($v);
    $r = db()->prepare("SELECT id, name, company, title, phone FROM crm_leads WHERE $c ORDER BY id DESC LIMIT 500"); $r->execute($v);
    return ['total' => (int)$n->fetchColumn(), 'items' => array_map(fn($l) => ['id' => (int)$l['id'], 'name' => (string)$l['name'], 'company' => (string)$l['company'], 'title' => (string)$l['title'], 'phone' => (string)$l['phone']], $r->fetchAll())];
}

/** لكل رقم: صيغته الدولية، وهل طلب عدم المراسلة، والعميل المسجل به. الرقم غير المؤكد يعود فارغًا ولا يُراسل */
function ext_wa_check(array $a): array
{
    $z = ['lead' => 0, 'known' => false, 'last' => 0]; $in = array_slice(is_array($a['phones'] ?? null) ? array_values($a['phones']) : [], 0, 500); $outs = wa_optouts(); $o = []; $by = [];
    foreach ($in as $x) { $p = is_scalar($x) ? wa_phone(ext_clip($x, 40)) : ''; $o[] = ['p' => ltrim($p, '+'), 'out' => $p !== '' && wa_opted_out($p, $outs)] + $z; if ($p !== '') $by[substr(ltrim($p, '+'), -9)] = 1; }
    if ($by) {
        $k = array_map('strval', array_keys($by)); $q = db()->prepare("SELECT id, phone, last_contact_at FROM crm_leads WHERE workspace_id = ? AND RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), ')', ''), 9) IN (" . implode(',', array_fill(0, count($k), '?')) . ')' . mcp_lead_sql() . ' ORDER BY id'); $q->execute(array_merge([(int)ws('id')], $k));
        $m = []; foreach ($q->fetchAll() as $l) { $d = ltrim(wa_phone((string)$l['phone']), '+'); if ($d !== '') $m[$d] = ['lead' => (int)$l['id'], 'known' => !empty($l['last_contact_at']), 'last' => 0]; }
        // آخر رسالة واتساب مسجلة لهذا العميل من أي زميل، بالأيام
        if ($m) { $ids = array_column($m, 'lead'); $q = db()->prepare("SELECT lead_id, GREATEST(1, DATEDIFF(NOW(), MAX(created_at)) + 1) d FROM crm_acts WHERE workspace_id = ? AND kind = 'wa' AND lead_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY lead_id'); $q->execute(array_merge([(int)ws('id')], $ids)); $ds = array_column($q->fetchAll(), 'd', 'lead_id'); foreach ($m as &$x) $x['last'] = (int)($ds[$x['lead']] ?? 0); unset($x); }
        foreach ($o as &$r) if ($r['p'] !== '' && isset($m[$r['p']])) $r = $m[$r['p']] + $r; unset($r);
    }
    return ['items' => $o];
}

/** رسالة أُرسلت: تُسجل في ملف العميل مرة واحدة */
function ext_wa_log(array $a): array
{
    $l = mcp_lead((int)($a['lead_id'] ?? 0)); if (!$l) throw new RuntimeException(t('هذا العميل غير متاح لك.'));
    $b = mb_substr(trim((string)(is_scalar($a['text'] ?? null) ? $a['text'] : '')), 0, 1900); $f = ext_clip($a['file'] ?? '', 120); if ($f !== '') $b = trim($b . "\n[" . $f . ']');
    if ($b === '') throw new RuntimeException(t('الرسالة فارغة.'));
    if (crm_act_again((int)$l['id'], 'wa', $b)) return ['ok' => true, 'again' => true];
    crm_act_add((int)$l['id'], 'wa', $b); db()->prepare('UPDATE crm_leads SET last_contact_at = NOW() WHERE id = ? AND workspace_id = ?')->execute([(int)$l['id'], (int)ws('id')]); return ['ok' => true];
}

/** إضافة رقم إلى «لا تراسل». الإزالة من صفحة جهات واتساب فقط */
function ext_wa_stop(array $a): array
{
    $p = wa_phone(ext_clip($a['phone'] ?? '', 40)); if ($p === '') throw new RuntimeException(t('الرقم غير صالح.'));
    wa_optout_set($p, true); log_activity('ext.wa_optout', 'extension'); return ['ok' => true];
}

/** عميل ردّ على الحملة: يُسجل الرد مرة واحدة، ويُنقل إلى المرحلة التي اختارها المستخدم للحملة إن اختار */
function ext_wa_reply(array $a): array
{
    $l = mcp_lead((int)($a['lead_id'] ?? 0)); if (!$l) throw new RuntimeException(t('هذا العميل غير متاح لك.')); $id = (int)$l['id'];
    $b = trim(t('ردّ على رسالة واتساب') . (ext_clip($a['text'] ?? '', 200) !== '' ? ': ' . ext_clip($a['text'], 200) : '')); if (!crm_act_again($id, 'wa', $b)) crm_act_add($id, 'wa', $b);
    db()->prepare('UPDATE crm_leads SET last_contact_at = NOW() WHERE id = ? AND workspace_id = ?')->execute([$id, (int)ws('id')]);
    $s = ext_clip($a['stage'] ?? '', 60); $x = crm_lead($id); $was = (string)($x['stage'] ?? ''); if ($s === '' || $s === $was || in_array($was, ['won', 'lost'], true)) return ['ok' => true, 'moved' => false];
    if ((string)($x['pipeline'] ?? '' ?: 'sales') !== ext_clip($a['pipe'] ?? 'sales', 60) || !isset(crm_stages_in((string)($x['pipeline'] ?? ''))[$s])) return ['ok' => true, 'moved' => false];
    db()->prepare('UPDATE crm_leads SET stage = ? WHERE id = ? AND workspace_id = ?')->execute([$s, $id, (int)ws('id')]); crm_act_stage($id, $was, $s); return ['ok' => true, 'moved' => true];
}

/** ملف من مكتبة الوسائط لإرفاقه، بلا رابط عام */
function ext_wa_file(array $a): array
{
    $r = media_get((int)ws('id'), (int)($a['id'] ?? 0)); $p = $r ? media_file_path((int)ws('id'), $r) : ''; if (!$r || !is_file($p)) throw new RuntimeException(t('الملف غير موجود.'));
    if (filesize($p) > 12 * 1048576) throw new RuntimeException(t('الملف أكبر من 12 ميجابايت. نزّله وأرفقه من جهازك.'));
    return ['name' => (string)$r['name'], 'type' => (string)$r['mime'], 'data' => base64_encode((string)file_get_contents($p))];
}

function ext_wa_db(): void
{
    if (setting('ext_wa_db', '') === '1') return; ai_lock('ext_wa_db', 0, 20); unset($GLOBALS['__settings']); if (setting('ext_wa_db', '') === '1') { ai_unlock('ext_wa_db', 0); return; }
    db()->exec('CREATE TABLE IF NOT EXISTS wa_links (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, camp VARCHAR(40) NOT NULL, code VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, url VARCHAR(1500) NOT NULL, opens INT UNSIGNED NOT NULL DEFAULT 0, last_open DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY c (code), INDEX w (workspace_id, camp)) DEFAULT CHARSET=utf8mb4');
    save_setting('ext_wa_db', '1'); ai_unlock('ext_wa_db', 0);
}

/** رابط قصير لكل مستلم. لا يُحفظ الرقم مع الرابط: المتصفح وحده يعرف صاحبه */
function ext_wa_links(array $a): array
{
    $u = trim((string)(is_scalar($a['url'] ?? null) ? $a['url'] : '')); $n = max(1, min(500, (int)($a['n'] ?? 1))); $c = (string)preg_replace('/[^a-z0-9]/i', '', ext_clip($a['camp'] ?? '', 40));
    if ($c === '' || strlen($u) > 1500 || !preg_match('~^https?://[^\s<>"]+$~i', $u) || !parse_url($u, PHP_URL_HOST)) throw new RuntimeException(t('الرابط غير صحيح.'));
    ext_wa_db(); $o = []; $st = db()->prepare('INSERT INTO wa_links (workspace_id, user_id, camp, code, url) VALUES (?, ?, ?, ?, ?)');
    while (count($o) < $n) { $k = 'w' . substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 9); $st->execute([(int)ws('id'), mcp_actor_id() ?: null, $c, $k, $u]); $o[] = $k; }
    return ['base' => clean_url(base_url() . '/index.php?p=go&c='), 'codes' => $o];
}
function ext_wa_opens(array $a): array
{
    ext_wa_db(); $q = db()->prepare('SELECT code FROM wa_links WHERE workspace_id = ? AND camp = ? AND opens > 0'); $q->execute([(int)ws('id'), ext_clip($a['camp'] ?? '', 40)]); return ['codes' => $q->fetchAll(PDO::FETCH_COLUMN)];
}
