<?php
/** قائمة الموردين وسجل التسعير من الخادم، وسلة محذوفات 30 يومًا، ونسخة السجل لمنع الكتابة فوق تعديل زميل */
const VENDORS_KEEP_DAYS = 30;
/** المسح النهائي بعد 30 يومًا متوقف حتى يوافق صاحب المنصة (الإعداد vendor_trash_auto = 1). وهو متوقف تبقى المحذوفات قابلة للاستعادة دائمًا */
function vendors_trash_auto(): bool { return setting('vendor_trash_auto', '0') === '1'; }
function vendors_trash_live(string $c): string { return vendors_trash_auto() ? " AND $c >= NOW() - INTERVAL " . VENDORS_KEEP_DAYS . ' DAY' : ''; }

/** تصفية وترتيب صفوف القائمة بالقواعد نفسها التي يطبّقها mk-list في المتصفح. $f: q, st, svc[], re, co, so, d */
function vendors_pick(array $rows, array $rq, array $f): array
{
    $s = function ($k) use ($f): string { return is_string($f[$k] ?? null) ? trim($f[$k]) : ''; };
    $nz = function (string $x): string { return strtr(preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', mb_strtolower($x)) ?? '', ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']); }; // نظير window.arNorm
    $q = $nz(mb_substr($s('q'), 0, 100)); $st = $s('st'); $re = $s('re'); $co = $s('co'); $so = $s('so'); $d = (int)($f['d'] ?? 1) < 0 ? -1 : 1;
    $svc = array_filter((array)($f['svc'] ?? []), 'is_string');
    $loc = function (array $r): string { return implode(lang() === 'en' ? ', ' : '، ', array_filter([$r['city'], vendors_country_name($r['country'])])); };
    $rows = array_values(array_filter($rows, function (array $r) use ($q, $nz, $st, $re, $co, $svc, $loc, $f) {
        if (!vendors_ui_hit($r, $f)) return false;
        if ($st !== '' && !(['active' => $r['status'] === 'active', 'potential' => $r['status'] === 'potential', 'review' => $r['status'] === 'review', 'none' => !(int)$r['ppl'], 'multi' => count($r['ofl']) > 1, 'orphan' => !$r['ofl']][$st] ?? true)) return false;
        $em = $r['email'] || (int)$r['emails']; $ph = $r['phone'] || (int)$r['phones'];
        if ($re === 'em' && !$em || $re === 'ph' && !$ph || $re === 'no' && ($em || $ph)) return false;
        if ($co !== '' && mb_strtolower(vendors_country_key($r['country'])) !== mb_strtolower(vendors_country_key($co))) return false;
        if ($svc && !array_intersect($svc, array_map('mb_strtolower', $r['svc']))) return false;
        return $q === '' || mb_strpos($nz(implode(' ', array_merge([$r['name'], (string)$r['domain'], (string)$r['email'], (string)$r['phone'], $loc($r), (string)$r['country'], (string)$r['notes']], $r['svc']))), $q) !== false; }));
    $key = ['name' => function ($r) { return mb_strtolower((string)$r['name']); }, 'loc' => function ($r) use ($loc) { return mb_strtolower($loc($r)); }, 'st' => function ($r) { return (int)array_search($r['status'], array_keys(vendors_st()), true); }, 'last' => function ($r) { return ($r['last'] ?? '') !== '' ? (int)strtotime($r['last'] . ' UTC') : 0; },
        'of' => function ($r) { return count($r['ofl']); }, 'ppl' => function ($r) { return (int)$r['ppl']; }, 'rfq' => function ($r) use ($rq) { return (int)($rq[(int)$r['id']]['n'] ?? 0); }][$so] ?? null;
    if ($key) { $k = array_map($key, $rows); $c = class_exists('Collator') ? new Collator('ar') : null; $o = array_keys($rows);
        usort($o, function ($a, $b) use ($k, $c, $d) { $x = $k[$a]; $y = $k[$b]; $v = is_int($x) ? $x <=> $y : ($c ? (int)$c->compare($x, $y) : strcmp($x, $y)); return $v * $d ?: $a <=> $b; });
        $rows = array_map(function ($i) use ($rows) { return $rows[$i]; }, $o); }
    else usort($rows, function ($a, $b) { return ($b['star'] ?? 0) <=> ($a['star'] ?? 0); }); // بلا ترتيب مختار: المفضلة أولًا، والبقية كما هي
    $g = $s('gr'); if (in_array($g, ['sector', 'country', 'status'], true)) { $m = []; foreach ($rows as $r) $m[(int)$r['id']] = vendors_ui_group($r, $g); usort($rows, function ($a, $b) use ($m) { $x = $m[(int)$a['id']]; $y = $m[(int)$b['id']]; return [$x[0], $x[1]] <=> [$y[0], $y[1]]; }); }
    return $rows;
}

/** موعد مكتوب نصًّا في الملف (2026-03-01 أو 01/03/2026) كرقم يصلح للترتيب، والمجهول في الآخر */
function vendors_deadline_key(string $s): int
{
    if (preg_match('~(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})~', $s, $m)) return (int)sprintf('%04d%02d%02d', $m[1], $m[2], $m[3]);
    if (preg_match('~(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})~', $s, $m)) return (int)sprintf('%04d%02d%02d', $m[3], $m[2], $m[1]);
    $t = trim($s) === '' ? false : strtotime($s); return $t ? (int)date('Ymd', $t) : PHP_INT_MAX;
}

/** صفحة من سجل التسعير. $f: q, st, so (new|old|dl), off. $lim = 0 يعني الكل (للتصدير) */
function vendors_rfq_ids(int $wid, array $f, int $lim): array
{
    $s = function ($k) use ($f): string { return is_string($f[$k] ?? null) ? trim($f[$k]) : ''; };
    $st = $s('st'); $so = $s('so'); $q = mb_strtolower(mb_substr($s('q'), 0, 100)); $w = 'r.workspace_id = ?'; $v = [$wid];
    if ($st !== '') { $w .= ' AND r.status = ?'; $v[] = $st; }
    $sql = "FROM vendor_rfqs r LEFT JOIN users u ON u.id = r.user_id WHERE $w";
    if ($q !== '') { vendors_rfq_sync($wid); // أسماء الشركات من الملخص، لا من نص الردود كله
        $p = db()->prepare("SELECT r.id, r.status, r.deadline, r.title, r.client, r.file_name, u.name AS by_name, r.brief $sql ORDER BY r.id DESC"); $p->execute($v); $all = [];
        while ($r = $p->fetch()) { $n = (array)((json_decode((string)$r['brief'], true) ?: [])['names'] ?? []);
            if (mb_strpos(mb_strtolower(implode(' ', array_merge([$r['title'], $r['client'], $r['file_name'], $r['by_name']], array_filter($n, 'is_string')))), $q) !== false) $all[] = ['id' => (int)$r['id'], 'status' => $r['status'], 'deadline' => (string)$r['deadline']]; }
    } else { $p = db()->prepare("SELECT r.id, r.status, r.deadline $sql ORDER BY r.id DESC"); $p->execute($v); $all = $p->fetchAll(); }
    if ($so === 'old') $all = array_reverse($all);
    if ($so === 'dl') { $op = function ($r) { return in_array($r['status'], ['waiting', 'quoted'], true) ? 0 : 1; };
        usort($all, function ($a, $b) use ($op) { return $op($a) <=> $op($b) ?: vendors_deadline_key((string)$a['deadline']) <=> vendors_deadline_key((string)$b['deadline']) ?: (int)$b['id'] <=> (int)$a['id']; }); }
    $ids = array_map('intval', array_column($all, 'id'));
    return [$lim ? array_slice($ids, max(0, (int)($f['off'] ?? 0)), $lim) : $ids, count($ids)];
}

/** أرقام أعلى السجل من كل الطلبات، لا من المعروض */
function vendors_rfq_sum(int $wid): array
{
    vendors_rfq_sync($wid); $o = ['cnt' => [], 'sent' => 0, 'replied' => 0];
    $q = db()->prepare('SELECT status, COUNT(*) n, SUM(sent_n) s FROM vendor_rfqs WHERE workspace_id = ? GROUP BY status'); $q->execute([$wid]); foreach ($q->fetchAll() as $x) { $o['cnt'][$x['status']] = (int)$x['n']; if ($x['status'] !== 'draft') $o['sent'] += (int)$x['s']; }
    $q = db()->prepare("SELECT COUNT(*) FROM vendor_rfq_co c JOIN vendor_rfqs r ON r.id = c.rfq_id WHERE c.workspace_id = ? AND c.reply = 'replied' AND r.status <> 'draft'"); $q->execute([$wid]); $o['replied'] = (int)$q->fetchColumn();
    return $o;
}

/** بصمة الخانات التي يعدّلها النموذج: تتغيّر إذا حفظ زميل قبلك */
function vendors_rev(array $v): string
{
    $s = json_decode((string)($v['services'] ?? ''), true); $s = is_array($s) ? array_values($s) : [];
    return substr(sha1(json_encode([array_map(function ($k) use ($v) { return (string)($v[$k] ?? ''); }, ['name', 'domain', 'email', 'phone', 'country', 'city', 'status', 'rating', 'notes']), $s], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 16);
}
/** ما حفظه الزميل ويختلف عما كتبته: [[الخانة، قيمته، قيمتك، المفتاح]] */
function vendors_diff(array $cur, array $new): array
{
    $l = ['name' => t('اسم الشركة'), 'domain' => t('الدومين'), 'email' => t('الإيميل'), 'phone' => t('الهاتف'), 'country' => t('الدولة'), 'city' => t('المدينة'), 'services' => t('الخدمات والمنتجات'), 'status' => t('الحالة'), 'rating' => t('التقييم'), 'notes' => t('ملاحظات')];
    $sn = vendors_st_names(); $o = [];
    foreach ($new as $k => $v) { if (!isset($l[$k])) continue; $a = $cur[$k] ?? ''; if ($k === 'services') { $a = implode('، ', vendors_svc_names($a)); $v = implode('، ', vendors_svc_names($v)); } if ($k === 'status') { $a = $sn[$a] ?? $a; $v = $sn[$v] ?? $v; }
        if ((string)$a !== (string)$v) $o[] = [$l[$k], mb_substr((string)$a, 0, 160), mb_substr((string)$v, 0, 160), $k]; }
    return $o;
}

/** نقل شركة أو طلب تسعير إلى سلة المحذوفات. يُستدعى داخل معاملة، ويعيد رقم السجل في السلة */
function vendors_trash_put(int $wid, string $kind, int $id, int $uid): int
{
    $all = function (string $sql, array $v) { $q = db()->prepare($sql); $q->execute($v); return $q->fetchAll(PDO::FETCH_ASSOC); };
    $row = $all('SELECT * FROM ' . ($kind === 'rfq' ? 'vendor_rfqs' : 'vendors') . ' WHERE id = ? AND workspace_id = ? FOR UPDATE', [$id, $wid])[0] ?? null; if (!$row) return 0;
    if ($kind === 'rfq') $snap = ['row' => $row, 'vendor_rfq_quotes' => $all('SELECT * FROM vendor_rfq_quotes WHERE rfq_id = ? AND workspace_id = ?', [$id, $wid]), 'vendor_rfq_mail_skip' => $all('SELECT * FROM vendor_rfq_mail_skip WHERE rfq_id = ? AND workspace_id = ?', [$id, $wid])];
    else $snap = ['row' => $row, 'vendor_contacts' => $all('SELECT * FROM vendor_contacts WHERE vendor_id = ?', [$id]), 'vendor_links' => $all('SELECT vendor_id, dist_id, created_at FROM vendor_links WHERE vendor_id = ? OR dist_id = ?', [$id, $id])];
    $nm = $kind === 'rfq' ? ((string)$row['title'] ?: (string)$row['file_name']) : (string)$row['name'];
    db()->prepare('INSERT INTO vendor_trash (workspace_id, kind, ref_id, name, data, deleted_by) VALUES (?, ?, ?, ?, ?, ?)')->execute([$wid, $kind, $id, mb_substr($nm, 0, 255), json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), $uid ?: null]); $tid = (int)db()->lastInsertId();
    if ($kind === 'rfq') { foreach (['vendor_rfq_quotes', 'vendor_rfq_mail_skip'] as $tb) db()->prepare("DELETE FROM $tb WHERE rfq_id = ? AND workspace_id = ?")->execute([$id, $wid]); db()->prepare('DELETE FROM vendor_rfq_co WHERE rfq_id = ?')->execute([$id]); db()->prepare('DELETE FROM vendor_rfqs WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]); return $tid; }
    db()->prepare('DELETE FROM vendor_links WHERE vendor_id = ? OR dist_id = ?')->execute([$id, $id]);
    foreach ($snap['vendor_links'] as $l) vendors_roles_sync((int)$l['vendor_id'] === $id ? (int)$l['dist_id'] : (int)$l['vendor_id']);
    db()->prepare('DELETE FROM vendor_contacts WHERE vendor_id = ?')->execute([$id]); db()->prepare('DELETE FROM vendors WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]);
    return $tid;
}

/** نقل شخص واحد من ملف شركته إلى سلة المحذوفات */
function vendors_trash_person(int $wid, int $id, int $uid): int
{
    $pdo = db(); $in = $pdo->inTransaction(); if (!$in) $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT c.*, v.name co_nm FROM vendor_contacts c JOIN vendors v ON v.id = c.vendor_id WHERE c.id = ? AND c.workspace_id = ? AND v.workspace_id = ? FOR UPDATE'); $q->execute([$id, $wid, $wid]); $c = $q->fetch(PDO::FETCH_ASSOC); $t = 0;
        if ($c) { $nm = ((string)$c['name'] !== '' ? $c['name'] : ($c['email'] ?: $c['phone'])) . ' · ' . $c['co_nm']; unset($c['co_nm']);
            $pdo->prepare('INSERT INTO vendor_trash (workspace_id, kind, ref_id, name, data, deleted_by) VALUES (?, ?, ?, ?, ?, ?)')->execute([$wid, 'person', $id, mb_substr($nm, 0, 255), json_encode(['row' => $c], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), $uid ?: null]); $t = (int)$pdo->lastInsertId();
            $pdo->prepare('DELETE FROM vendor_contacts WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]); }
        if (!$in) $pdo->commit(); return $t;
    } catch (Throwable $e) { if (!$in && $pdo->inTransaction()) $pdo->rollBack(); error_log('person trash: ' . $e->getMessage()); return 0; }
}

/** ما في السلة لهذا العضو: مدير العملاء يرى الكل، وغيره يرى ما حذفه */
function vendors_trash_list(int $wid, int $uid, bool $mgr, int $off = 0, int $lim = 50): array
{
    $w = 'x.workspace_id = ?' . vendors_trash_live('x.created_at'); $auto = vendors_trash_auto(); $v = [$wid]; if (!$mgr) { $w .= ' AND x.deleted_by = ?'; $v[] = $uid; }
    $n = db()->prepare("SELECT COUNT(*) FROM vendor_trash x WHERE $w"); $n->execute($v);
    $q = db()->prepare("SELECT x.id, x.kind, x.name, u.name AS who, x.created_at, GREATEST(1, " . VENDORS_KEEP_DAYS . " - TIMESTAMPDIFF(DAY, x.created_at, NOW())) AS days FROM vendor_trash x LEFT JOIN users u ON u.id = x.deleted_by WHERE $w ORDER BY x.id DESC LIMIT $lim OFFSET " . max(0, $off)); $q->execute($v);
    return ['n' => (int)$n->fetchColumn(), 'items' => array_map(function ($x) use ($auto) { return ['id' => (int)$x['id'], 'kind' => (string)$x['kind'], 'name' => (string)$x['name'], 'who' => (string)$x['who'], 'at' => fmt_date((string)$x['created_at'], 'Y-m-d'), 'days' => $auto ? (int)$x['days'] : 0]; }, $q->fetchAll())];
}

/** إعادة سجل من السلة. نص فارغ يعني نجاحًا، وإلا سبب الرفض */
function vendors_trash_back(int $wid, int $tid, int $uid, bool $mgr): string
{
    if (!ai_lock('vendor_dom', $wid, 5)) return t('يحفظ زميل شركة أخرى الآن. أعد المحاولة بعد لحظات.'); // لا تُضاف شركة بالدومين نفسه أثناء الإعادة
    $pdo = db(); $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT * FROM vendor_trash WHERE id = ? AND workspace_id = ?' . vendors_trash_live('created_at') . ' FOR UPDATE'); $q->execute([$tid, $wid]); $x = $q->fetch();
        $no = function (string $m) use ($pdo) { $pdo->rollBack(); return $m; };
        if (!$x || (!$mgr && (int)$x['deleted_by'] !== $uid)) return $no(t('لم يعد هذا السجل في المحذوفات.'));
        $s = json_decode((string)$x['data'], true); if (!is_array($s) || empty($s['row'])) return $no(t('تعذّرت الاستعادة.'));
        if ($x['kind'] === 'person') { $c = $s['row']; $v = $pdo->prepare('SELECT name FROM vendors WHERE id = ? AND workspace_id = ?'); $v->execute([(int)$c['vendor_id'], $wid]); $nm = $v->fetchColumn(); if ($nm === false) return $no(t('شركة هذا الشخص لم تعد موجودة. استعد الشركة أولًا.'));
            $e = mb_strtolower(trim((string)$c['email'])); if ($e !== '') { $v = $pdo->prepare('SELECT 1 FROM vendor_contacts WHERE workspace_id = ? AND vendor_id = ? AND LOWER(TRIM(email)) = ? LIMIT 1'); $v->execute([$wid, (int)$c['vendor_id'], $e]); if ($v->fetchColumn()) return $no(t('هذا الشخص مسجّل بالفعل في «%s».', (string)$nm)); }
            $v = $pdo->prepare('SELECT 1 FROM vendor_contacts WHERE id = ?'); $v->execute([(int)$x['ref_id']]); if ($v->fetchColumn()) unset($c['id']); if (!empty($c['is_main'])) { $v = $pdo->prepare('SELECT 1 FROM vendor_contacts WHERE vendor_id = ? AND is_main = 1'); $v->execute([(int)$c['vendor_id']]); if ($v->fetchColumn()) $c['is_main'] = 0; }
            crm_row_in('vendor_contacts', $c, $wid); $pdo->prepare('DELETE FROM vendor_trash WHERE id = ?')->execute([$tid]); $pdo->commit(); log_activity('vendors.contact', '#' . (int)$c['vendor_id'] . ' · ' . $x['name']); return ''; }
        $rfq = $x['kind'] === 'rfq'; $tb = $rfq ? 'vendor_rfqs' : 'vendors'; $old = (int)$x['ref_id'];
        if (!$rfq && (string)$s['row']['domain'] !== '') { $d = $pdo->prepare('SELECT name FROM vendors WHERE workspace_id = ? AND domain = ? LIMIT 1'); $d->execute([$wid, $s['row']['domain']]); $n = $d->fetchColumn(); if ($n !== false) return $no(t('الدومين مسجّل بالفعل لشركة «%s».', (string)$n)); }
        $t = $pdo->prepare("SELECT 1 FROM $tb WHERE id = ?"); $t->execute([$old]); if ($t->fetchColumn()) unset($s['row']['id']); // الرقم أخذه سجل آخر بعد إعادة تشغيل قاعدة البيانات
        crm_row_in($tb, $s['row'], $wid); $id = isset($s['row']['id']) ? $old : (int)$pdo->lastInsertId();
        foreach (['vendor_contacts' => 'vendor_id', 'vendor_rfq_quotes' => 'rfq_id', 'vendor_rfq_mail_skip' => 'rfq_id'] as $t2 => $k) foreach ((array)($s[$t2] ?? []) as $r) { $r[$k] = $id; if ($id !== $old) unset($r['id']); crm_row_in($t2, $r, $wid, 'IGNORE'); }
        if (!$rfq && $id !== $old) foreach (['vendor_notes', 'vendor_docs', 'vendor_deliv'] as $t2) $pdo->prepare("UPDATE $t2 SET vendor_id = ? WHERE vendor_id = ? AND workspace_id = ?")->execute([$id, $old, $wid]);
        foreach ((array)($s['vendor_links'] ?? []) as $l) { $v = (int)$l['vendor_id'] === $old ? $id : (int)$l['vendor_id']; $d = (int)$l['dist_id'] === $old ? $id : (int)$l['dist_id']; $o = $v === $id ? $d : $v; // الطرف الآخر قد يكون حُذف أيضًا
            $c = $pdo->prepare('SELECT 1 FROM vendors WHERE id = ? AND workspace_id = ?'); $c->execute([$o, $wid]); if ($c->fetchColumn()) { $pdo->prepare('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) VALUES (?, ?)')->execute([$v, $d]); vendors_roles_sync($o); } }
        if ($rfq && $id !== $old) foreach (['vendor_rfq_ask', 'vendor_rfq_pub'] as $t2) $pdo->prepare("UPDATE $t2 SET rfq_id = ? WHERE rfq_id = ? AND workspace_id = ?")->execute([$id, $old, $wid]);
        if (!$rfq) vendors_roles_sync($id);
        if ($rfq) vendors_rfq_dirty($id); $pdo->prepare('DELETE FROM vendor_trash WHERE id = ?')->execute([$tid]); $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('vendor restore: ' . $e->getMessage()); return t('تعذّرت الاستعادة.'); }
    log_activity($rfq ? 'vendors.rfq_restore' : 'vendors.restore', '#' . $id . ' ' . $x['name']); return '';
}

/** ما مضى عليه أكثر من 30 يومًا يُمسح نهائيًا مع ملفاته. يُستدعى من التنظيف اليومي */
function vendors_trash_purge(int $wid, int $lim = 200): int
{
    if (!vendors_trash_auto()) return 0;
    $q = db()->prepare('SELECT id, kind, ref_id, data FROM vendor_trash WHERE workspace_id = ? AND created_at < NOW() - INTERVAL ' . VENDORS_KEEP_DAYS . ' DAY ORDER BY id LIMIT ' . $lim); $q->execute([$wid]); $n = 0;
    foreach ($q->fetchAll() as $x) { $s = json_decode((string)$x['data'], true) ?: [];
        if ($x['kind'] === 'rfq') { if (!empty($s['row']['state'])) vendors_rfq_unpin($wid, (string)$s['row']['state']);
            foreach (['vendor_rfq_ask', 'vendor_rfq_pub'] as $t2) db()->prepare("DELETE FROM $t2 WHERE rfq_id = ? AND workspace_id = ?")->execute([(int)$x['ref_id'], $wid]);
            foreach (array_merge([$s['row']['file_path'] ?? ''], array_column((array)($s['vendor_rfq_quotes'] ?? []), 'file_path')) as $p) if ($p && preg_match('#^' . $wid . '/(q_)?[a-f0-9]{32}\.[a-z0-9]{1,5}$#', (string)$p)) @unlink(UPLOADS_DIR . '/rfq/' . $p); }
        elseif ($x['kind'] !== 'person') vendors_file_purge($wid, (int)$x['ref_id']);
        db()->prepare('DELETE FROM vendor_trash WHERE id = ?')->execute([(int)$x['id']]); $n++; }
    return $n;
}

/** رقم كما كُتب بعد توحيد الأرقام العربية. '' إن كان فارغًا، وnull إن لم يكن رقم هاتف (من 7 إلى 15 رقمًا، ومعه تحويلة اختيارية) */
function vendors_phone_in($raw): ?string
{
    $s = trim(is_scalar($raw) ? (string)$raw : ''); if ($s === '') return '';
    $s = mb_substr(strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']), 0, 40);
    $m = trim((string)preg_replace('~[\s,;]*(ext\.?|extension|x|تحويلة)\s*[:.]?\s*\d{1,6}$~iu', '', $s)); $n = strlen((string)preg_replace('/\D/', '', $m));
    return preg_match('~^\+?[\d\s().\-/\x{200E}\x{200F}\x{00A0}]+$~u', $m) && $n >= 7 && $n <= 15 ? $s : null;
}
/** رابط LinkedIn موحّد (شخص أو شركة). '' إن كان فارغًا، وnull إن لم يكن رابط صفحة */
function vendors_linkedin_in($raw): ?string
{
    $s = trim(is_scalar($raw) ? (string)$raw : ''); if ($s === '') return '';
    if (!preg_match('~^(?:https?://)?(?:[a-z]{2,3}\.)?linkedin\.com/(in|company|pub|school|showcase)/([^\s/?#<>"\']{2,150})(?:[/?#]\S*)?$~iu', $s, $m)) return null;
    return mb_substr('https://www.linkedin.com/' . strtolower($m[1]) . '/' . $m[2], 0, 255);
}
/** دولة واحدة مهما اختلفت كتابتها: السعودية وKSA وSA مفتاحها SA، والمجهول يبقى كما كُتب */
function vendors_country_key($raw): string { static $c = []; $r = trim((string)$raw); return $r === '' ? '' : ($c[$r] = $c[$r] ?? (crm_country_code($r) ?: (crm_country_iso($r) ?: mb_strtolower($r)))); }
function vendors_country_name($raw): string { static $c = []; $r = trim((string)$raw); if ($r === '') return ''; if (!isset($c[$r])) { $x = countries()[vendors_country_key($r)] ?? null; $c[$r] = $x ? (string)$x[lang() === 'en' ? 'en' : 'ar'] : $r; } return $c[$r]; }

/** رسالة خطأ يفهمها المستخدم: رسائلنا تظهر كما هي، وما فيه نص تقني من مزوّد أو من الخادم يُسجَّل ويظهر بدله $say */
function vendors_err(Throwable $e, string $say): string
{
    error_log('vendors: ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 500)); $c = (int)$e->getCode();
    if ($e instanceof CrmPlanException) return t('خطة Apollo الحالية لا تسمح بهذه العملية. جرّب مفتاحًا رئيسيًّا (Master Key) أو رقِّ الخطة.');
    if ($e instanceof CrmException && $c === 401) return t('مفتاح Apollo غير صحيح أو أُلغي. حدّثه من التكاملات.');
    if ($e instanceof CrmException && $c === 402) return t('انتهى رصيد Apollo. اشحن الحساب أو اربط حسابًا آخر من التكاملات.');
    if ($c === 429) return t('طلبات كثيرة في وقت قصير. انتظر دقيقة ثم أعد المحاولة.');
    if ($e instanceof AiException && $c === 402) return t('انتهى رصيد الذكاء الاصطناعي المربوط. اشحنه أو اربط مزوّدًا آخر من التكاملات.');
    if ($e instanceof AiException && $c === 422) return t('اربط مزوّد ذكاء اصطناعي من التكاملات أولًا.');
    return $say;
}
/** إيميلات عدة شركات باستعلام واحد: [الرقم => [إيميل، …]] بالترتيب نفسه في vendors_rfq_emails */
function vendors_emails_of(array $rows): array
{
    $out = []; $ok = function ($e): string { $e = strtolower(trim((string)$e)); return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : ''; };
    foreach ($rows as $r) { $e = $ok($r['email']); $out[(int)$r['id']] = $e !== '' ? [$e] : []; }
    foreach (array_chunk(array_keys($out), 500) as $ch) { $st = db()->query("SELECT vendor_id, email FROM vendor_contacts WHERE vendor_id IN (" . implode(',', array_map('intval', $ch)) . ") AND email IS NOT NULL AND email <> '' ORDER BY id");
        foreach ($st->fetchAll() as $c) { $e = $ok($c['email']); $v = (int)$c['vendor_id']; if ($e !== '' && count($out[$v]) < 3 && !in_array($e, $out[$v], true)) $out[$v][] = $e; } }
    return $out;
}
/** أرقام وصلت من Apollo قبل حفظ الشخص أو بعده: استعلامان لكل الشركات مهما كثر الأشخاص */
function vendors_phones_fill(int $wid, array $vids): void
{
    $vids = array_values(array_unique(array_filter(array_map('intval', $vids)))); if (!$vids) return;
    $st = db()->prepare('SELECT id, ext_id FROM vendor_contacts WHERE workspace_id = ? AND vendor_id IN (' . implode(',', $vids) . ") AND ext_id IS NOT NULL AND (phone IS NULL OR phone = '')"); $st->execute([$wid]); $by = [];
    foreach ($st->fetchAll() as $c) $by['crm_ph_' . $wid . '_' . $c['ext_id']][] = (int)$c['id'];
    foreach (array_chunk(array_keys($by), 300) as $ch) { $q = db()->prepare('SELECT name, value FROM settings WHERE name IN (' . implode(',', array_fill(0, count($ch), '?')) . ") AND value <> ''"); $q->execute($ch);
        foreach ($q->fetchAll() as $x) foreach ($by[$x['name']] ?? [] as $id) db()->prepare('UPDATE vendor_contacts SET phone = ? WHERE id = ?')->execute([mb_substr((string)$x['value'], 0, 40), $id]); }
}
/** أشخاص عدة شركات باستعلام واحد */
// هل طُلب هاتف الشخص من Apollo من قبل؟ يُحفظ حتى لا يُطلب ويُحتسب مرتين
function vendors_ph_db(): void
{
    if (setting('vendors_db_v21', '') === '1') return;
    ai_lock('vendors_db', 0, 20); unset($GLOBALS['__settings']); if (setting('vendors_db_v21', '') === '1') { ai_unlock('vendors_db', 0); return; }
    if (!db()->query("SHOW COLUMNS FROM vendor_contacts LIKE 'ph_req'")->fetch()) db()->exec('ALTER TABLE vendor_contacts ADD ph_req TINYINT(1) NOT NULL DEFAULT 0');
    db()->exec("UPDATE vendor_contacts SET ph_req = 1 WHERE ext_id IS NOT NULL AND ext_id <> ''");
    save_setting('vendors_db_v21', '1'); ai_unlock('vendors_db', 0);
}
function vendors_people_of(int $wid, array $co): array
{
    $out = array_fill_keys(array_keys($co), []); if (!$co) return []; vendors_ph_db();
    $st = db()->prepare('SELECT vendor_id, id, name, title, email, phone, linkedin, notes, is_main, ext_id, ph_req FROM vendor_contacts WHERE workspace_id = ? AND vendor_id IN (' . implode(',', array_map('intval', array_keys($co))) . ') ORDER BY is_main DESC, id'); $st->execute([$wid]);
    foreach ($st->fetchAll() as $x) { $v = (int)$x['vendor_id']; unset($x['vendor_id']); $x['rp'] = (string)$x['ext_id'] !== '' && (string)$x['phone'] === '' && !(int)$x['ph_req'] ? (string)$x['ext_id'] : ''; unset($x['ext_id'], $x['ph_req']); if ($x['name'] === '-') $x['name'] = ''; $x['wa'] = vendors_wa($x['phone'], $co[$v]); $out[$v][] = $x; }
    return $out;
}
