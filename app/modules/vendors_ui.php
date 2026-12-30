<?php
/** واجهة قائمة الموردين: الحالات، والنجمة، والوسوم، والأعمدة، والعروض المحفوظة، والمعاينة */

/** v16: وسوم الشركة، ونجمة كل عضو. إضافة عمود وجدول صغير، ولا تُقرأ الصفوف ولا تُكتب */
function vendors_db14(): void
{
    vendors_db13(); if (setting('vendors_db_v16', '') === '1') return;
    ai_lock('vendors_db', 0, 20); unset($GLOBALS['__settings']); if (setting('vendors_db_v16', '') === '1') { ai_unlock('vendors_db', 0); return; } // طلبان معًا بعد التحديث: ينتظر الثاني اكتمال الأول
    $q = db()->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vendors' AND column_name = 'tags' LIMIT 1");
    if (!$q->fetchColumn()) db()->exec('ALTER TABLE vendors ADD COLUMN tags VARCHAR(255) NULL');
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_stars (user_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, workspace_id INT UNSIGNED NOT NULL, PRIMARY KEY (user_id, vendor_id), INDEX w (workspace_id, user_id)) DEFAULT CHARSET=utf8mb4');
    save_setting('vendors_db_v16', '1'); ai_unlock('vendors_db', 0);
}

/** حالات الشركة بترتيب مراحلها: [الاسم، لون الشارة] */
function vendors_st(): array
{
    return ['potential' => [t('محتمل'), 'vd-st-pot'], 'review' => [t('تحت التقييم'), 'vd-st-review'], 'active' => [t('نتعامل معه'), 'bg-lime-50 text-lime-800'], 'paused' => [t('متوقف'), 'bg-ink-100 text-ink-600']];
}
function vendors_st_names(): array { return array_map(function ($x) { return $x[0]; }, vendors_st()); }

/* ---------- الوسوم: تعريفها للشركة كلها، وعلى كل مورد أرقامها ---------- */
const VENDORS_TAG_COLORS = ['blue', 'green', 'amber', 'red', 'violet', 'gray'];
/** [رقم => ['n' => الاسم، 'c' => اللون]]. ثلاثة وسوم جاهزة حتى يعدّلها الفريق */
function vendors_tags(int $wid): array
{
    $v = json_decode((string)setting('vendor_tags_' . $wid, ''), true);
    if (!is_array($v)) return [1 => ['n' => t('استراتيجي'), 'c' => 'violet'], 2 => ['n' => t('بديل'), 'c' => 'gray'], 3 => ['n' => t('عاجل'), 'c' => 'red']];
    $o = []; foreach ($v as $x) if (is_array($x) && !empty($x['i'])) $o[(int)$x['i']] = ['n' => (string)$x['n'], 'c' => in_array($x['c'] ?? '', VENDORS_TAG_COLORS, true) ? $x['c'] : 'gray'];
    return $o;
}
function vendors_tag_ids($raw): array { return array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$raw))))); }
/** حفظ وسم جديد أو تعديل اسمه ولونه أو حذفه. نص فارغ يعني نجاحًا */
function vendors_tag_edit(int $wid, int $id, string $name, string $color, bool $del): string
{
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 24); $err = '';
    if (!$del && preg_replace('/[\p{Z}\p{C}]/u', '', $name) === '') return t('اكتب اسم الوسم.');
    $seed = vendors_tags($wid);
    setting_json_edit('vendor_tags_' . $wid, function (array $v) use ($wid, $seed, $id, $name, $color, $del, &$err) {
        if (!$v && setting('vendor_tags_' . $wid, '') === '') foreach ($seed as $i => $x) $v[] = ['i' => $i] + $x; // أول تعديل: تُحفظ الوسوم الجاهزة معه
        foreach ($v as $x) if (!$del && (int)$x['i'] !== $id && mb_strtolower($x['n']) === mb_strtolower($name)) { $err = t('يوجد وسم بهذا الاسم.'); return $v; }
        $c = in_array($color, VENDORS_TAG_COLORS, true) ? $color : 'gray';
        if ($id) { foreach ($v as $k => $x) if ((int)$x['i'] === $id) { if ($del) unset($v[$k]); else $v[$k] = ['i' => $id, 'n' => $name, 'c' => $c]; return array_values($v); } $err = t('لم يعد هذا الوسم موجودًا.'); return $v; }
        if (count($v) >= 20) { $err = t('الحد الأقصى 20 وسمًا.'); return $v; }
        $v[] = ['i' => ($v ? max(array_column($v, 'i')) : 0) + 1 + (int)($v === [] ? count($seed) : 0), 'n' => $name, 'c' => $c]; return $v;
    });
    unset($GLOBALS['__settings']);
    if ($err === '' && $del) { // يُزال من الشركات التي تحمله
        $q = db()->prepare('SELECT id, tags FROM vendors WHERE workspace_id = ? AND FIND_IN_SET(?, tags)'); $q->execute([$wid, $id]); $u = db()->prepare('UPDATE vendors SET tags = ? WHERE id = ? AND workspace_id = ?');
        foreach ($q->fetchAll() as $r) $u->execute([implode(',', array_diff(vendors_tag_ids($r['tags']), [$id])) ?: null, (int)$r['id'], $wid]);
    }
    return $err;
}

/* ---------- ما يختاره كل عضو لنفسه: الأعمدة والعروض المحفوظة ---------- */
const VENDORS_COLS = ['svc' => [1, 1], 'loc' => [1, 1], 'ppl' => [1, 1], 'rfq' => [1, 1], 'last' => [0, 1], 'st' => [1, 1]]; // [ظاهر، العرض: 0 ضيق و1 عادي و2 عريض]
function vendors_ui_key(int $wid, int $uid): string { return 'vendor_ui_' . $wid . '_' . $uid; }
function vendors_ui(int $wid, int $uid): array { $v = json_decode((string)setting(vendors_ui_key($wid, $uid), ''), true); $v = is_array($v) ? $v : []; return ['cols' => vendors_cols($v['cols'] ?? null), 'views' => array_values((array)($v['views'] ?? []))]; }
/** أعمدة صالحة دائمًا: المجهول يُهمل، والناقص يُضاف في آخرها */
function vendors_cols($raw): array
{
    $o = []; foreach (is_array($raw) ? $raw : [] as $c) { $k = is_array($c) ? (string)($c[0] ?? '') : ''; if (isset(VENDORS_COLS[$k]) && !isset($o[$k])) $o[$k] = [$k, empty($c[1]) ? 0 : 1, max(0, min(2, (int)($c[2] ?? 1)))]; }
    foreach (VENDORS_COLS as $k => $d) if (!isset($o[$k])) $o[$k] = [$k, $d[0], $d[1]];
    return array_values($o);
}
/** قواعد الشبكة حسب اختيار العضو. ما ليس فيه بيانات عند الشركة ($has) لا يأخذ مكانًا */
function vendors_cols_css(array $cols, array $has): string
{
    $w = ['svc' => ['minmax(0,1.2fr)', 'minmax(110px,1.8fr)', 'minmax(0,2.8fr)'], 'loc' => ['minmax(0,.7fr)', 'minmax(64px,.9fr)', 'minmax(0,1.5fr)'], 'ppl' => ['64px', '78px', '120px'], 'rfq' => ['84px', '96px', '160px'], 'last' => ['80px', '92px', '140px'], 'st' => ['96px', '104px', '150px']];
    $nth = ['svc' => 3, 'loc' => 4, 'ppl' => 5, 'rfq' => 6, 'last' => 7, 'st' => 8]; $g = '#vd:not(.vd-cards) .vd-grid'; $tpl = '22px minmax(200px,1.7fr)'; $r = ''; $n = 2; $hide = [];
    foreach ($cols as [$k, $on, $z]) { if (!$on || !($has[$k] ?? true)) { $hide[] = $g . '>:nth-child(' . $nth[$k] . ')'; continue; } $tpl .= ' ' . $w[$k][$z]; $r .= $g . '>:nth-child(' . $nth[$k] . '){order:' . $n++ . '}'; }
    return '@media (min-width:768px){#vd:not(.vd-cards) .mk-head.vd-grid,#vd:not(.vd-cards) .mk-row.vd-grid{grid-template-columns:' . $tpl . ' 84px}' . $g . '>:nth-child(9){order:9}' . $r . ($hide ? implode(',', $hide) . '{display:none!important}' : '') . '}';
}
/** حالة عرض محفوظ: مفاتيح التصفية المعروفة وحدها */
function vendors_view_state($raw): array
{
    $o = []; foreach (['q' => 100, 'st' => 12, 's2' => 12, 're' => 4, 'co' => 80, 'rt' => 1, 'la' => 4, 'tg' => 6, 'sr' => 1, 'gr' => 8, 'so' => 8, 'd' => 2] as $k => $n) { $x = is_array($raw) && is_scalar($raw[$k] ?? null) ? mb_substr(trim((string)$raw[$k]), 0, $n) : ''; if ($x !== '') $o[$k] = $x; }
    $s = is_array($raw) ? array_values(array_filter((array)($raw['svc'] ?? []), 'is_string')) : []; if ($s) $o['svc'] = array_map(function ($x) { return mb_substr($x, 0, 120); }, array_slice($s, 0, 30));
    return $o;
}

/** ما تحتاجه القائمة فوق بيانات الشركة: نجمة العضو، وآخر طلب تسعير، وطلب بلا رد من شهر، والقطاع */
function vendors_ui_rows(int $wid, int $uid, array &$rows, array $rq, array $kbSec): void
{
    $q = db()->prepare('SELECT vendor_id FROM vendor_stars WHERE workspace_id = ? AND user_id = ?'); $q->execute([$wid, $uid]); $s = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
    $q = db()->prepare("SELECT DISTINCT c.vendor_id FROM vendor_rfq_co c JOIN vendor_rfqs r ON r.id = c.rfq_id WHERE c.workspace_id = ? AND c.ok = 1 AND c.reply = '' AND r.status IN ('waiting', 'quoted') AND r.created_at < NOW() - INTERVAL 30 DAY"); $q->execute([$wid]); $nr = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
    foreach ($rows as &$r) { $i = (int)$r['id']; $r['star'] = isset($s[$i]) ? 1 : 0; $r['nr'] = isset($nr[$i]) ? 1 : 0; $r['last'] = (string)($rq[$i]['at'] ?? ''); $r['tg'] = vendors_tag_ids($r['tags'] ?? '');
        $c = []; foreach ((array)json_decode((string)$r['services'], true) as $x) if (is_string($x)) foreach ($kbSec[mb_strtolower($x, 'UTF-8')] ?? [] as $sc) $c[$sc] = ($c[$sc] ?? 0) + 1; arsort($c); $r['sec'] = $c ? (string)array_key_first($c) : ''; }
    unset($r);
}
/** شروط التصفية المضافة: الحالة s2، والتقييم rt، وآخر تعامل la، والوسم tg، والمفضلة sr */
function vendors_ui_hit(array $r, array $f): bool
{
    $s = function ($k) use ($f): string { return is_string($f[$k] ?? null) ? $f[$k] : ''; };
    if ($s('s2') !== '' && $r['status'] !== $s('s2')) return false;
    if ($s('rt') !== '' && ($s('rt') === '0' ? (int)$r['rating'] > 0 : (int)$r['rating'] < (int)$s('rt'))) return false;
    if ($s('sr') === '1' && empty($r['star'])) return false;
    if ((int)$s('tg') && !in_array((int)$s('tg'), $r['tg'] ?? [], true)) return false;
    $la = $s('la'); if ($la === '') return true;
    $t = ($r['last'] ?? '') !== '' ? strtotime($r['last'] . ' UTC') : 0;
    return ['30' => $t && $t >= time() - 30 * 86400, '90' => $t && $t < time() - 90 * 86400, 'nr' => !empty($r['nr']), 'no' => !$t][$la] ?? true;
}
/** مفتاح المجموعة واسمها: [ترتيب، مفتاح، اسم] */
function vendors_ui_group(array $r, string $g): array
{
    if ($g === 'status') { $k = array_keys(vendors_st()); $i = (int)array_search($r['status'], $k, true); return [$i, (string)$r['status'], vendors_st()[$r['status']][0] ?? vendors_st()['potential'][0]]; }
    if ($g === 'country') { $k = vendors_country_key($r['country']); return [$k === '' ? 1 : 0, mb_strtolower($k), $k === '' ? t('بلا دولة') : vendors_country_name($r['country'])]; }
    $k = (string)($r['sec'] ?? ''); return [$k === '' ? 1 : 0, mb_strtolower($k), $k === '' ? t('بلا قطاع') : $k];
}

/** إجراءات الواجهة. ترجع الرد، أو null إن لم يكن الإجراء من هنا */
function vendors_ui_act(string $a, int $wid, int $uid, bool $edit, callable $getV): ?array
{
    $s = function (string $k): string { return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : ''; }; $no = function (string $m, int $c = 422): array { return ['ok' => false, 'error' => $m, '_c' => $c]; };
    if ($a === 'star') { $v = $getV((int)$s('id')); if (!$v) return $no(t('الشركة غير موجودة.'), 404);
        db()->prepare($s('on') === '1' ? 'INSERT IGNORE INTO vendor_stars (user_id, vendor_id, workspace_id) VALUES (?, ?, ?)' : 'DELETE FROM vendor_stars WHERE user_id = ? AND vendor_id = ? AND workspace_id = ?')->execute([$uid, (int)$v['id'], $wid]); return ['ok' => true]; }
    if ($a === 'cols') { $c = vendors_cols(json_decode($s('cols'), true)); setting_json_edit(vendors_ui_key($wid, $uid), function (array $v) use ($c) { $v['cols'] = $c; return $v; }); return ['ok' => true, 'cols' => $c, '_css' => 1]; }
    if ($a === 'view') { $id = (int)$s('id'); $n = mb_substr($s('name'), 0, 40); $del = $s('del') === '1'; $st = vendors_view_state(json_decode($s('state'), true)); $err = '';
        if (!$del && preg_replace('/[\p{Z}\p{C}]/u', '', $n) === '') return $no(t('اكتب اسم العرض.')); if (!$del && !$st) return $no(t('اختر تصفية أو ترتيبًا أولًا، ثم احفظ العرض.'));
        $r = setting_json_edit(vendors_ui_key($wid, $uid), function (array $v) use ($id, $n, $del, $st, &$err) { $l = array_values((array)($v['views'] ?? []));
            if ($del) $l = array_values(array_filter($l, function ($x) use ($id) { return (int)$x['i'] !== $id; }));
            else { $hit = 0; foreach ($l as $k => $x) if (mb_strtolower($x['n']) === mb_strtolower($n)) { $l[$k]['s'] = $st; $hit = 1; } // الاسم نفسه: يُحدّث العرض ولا يتكرر
                if (!$hit) { if (count($l) >= 15) $err = t('الحد الأقصى 15 عرضًا. احذف عرضًا لا تستعمله.'); else $l[] = ['i' => ($l ? max(array_column($l, 'i')) : 0) + 1, 'n' => $n, 's' => $st]; } }
            $v['views'] = $l; return $v; });
        return $err !== '' ? $no($err) : ['ok' => true, 'views' => $r['views']]; }
    if (!in_array($a, ['set', 'tag', 'tag_def'], true)) return null;
    if (!$edit) return $no(t('ليست لديك صلاحية تعديل الموردين.'), 403);
    if ($a === 'set') { $v = $getV((int)$s('id')); if (!$v) return $no(t('الشركة غير موجودة.'), 404); $k = $s('k'); $x = $s('v');
        if ($k === 'status' && !isset(vendors_st()[$x]) || !in_array($k, ['status', 'country'], true)) return $no(t('طلب غير صحيح.'));
        if ($k === 'country') $x = mb_substr($x, 0, 80);
        // لا يُكتب فوق تعديل زميل: التحديث مشروط بالقيمة التي رآها صاحب الصفحة
        $q = db()->prepare("UPDATE vendors SET $k = ? WHERE id = ? AND workspace_id = ? AND COALESCE($k, '') = ?"); $q->execute([$k === 'country' ? ($x ?: null) : $x, (int)$v['id'], $wid, $s('old')]);
        if (!$q->rowCount()) { $now = (string)($getV((int)$v['id'])[$k] ?? ''); if ($now !== $x) return $no(t('عدّل زميلك هذه الشركة قبل قليل. حدّثنا الصف بآخر قيمة.'), 409) + ['now' => $now]; return ['ok' => true]; }
        log_activity('vendors.save', '#' . $v['id'] . ' · ' . vendors_log_diff($v, [$k => $x])); return ['ok' => true]; }
    if ($a === 'tag_def') { $e = vendors_tag_edit($wid, (int)$s('id'), $s('name'), $s('color'), $s('del') === '1'); return $e !== '' ? $no($e) : ['ok' => true, 'tags' => vendors_tags_js($wid)]; }
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $s('ids')))))), 0, 500); if (!$ids) return $no(t('حدّد شركة واحدة على الأقل.'));
    $def = vendors_tags($wid); $add = array_filter(vendors_tag_ids($s('add')), function ($i) use ($def) { return isset($def[$i]); }); $rm = vendors_tag_ids($s('rm')); $n = 0; db()->beginTransaction();
    try { $q = db()->prepare('SELECT id, tags FROM vendors WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ') FOR UPDATE'); $q->execute([$wid]); $u = db()->prepare('UPDATE vendors SET tags = ? WHERE id = ? AND workspace_id = ?');
        foreach ($q->fetchAll() as $r) { $o = vendors_tag_ids($r['tags']); $w = array_values(array_intersect(array_unique(array_merge(array_diff($o, $rm), $add)), array_keys($def))); if ($w === $o) continue; $u->execute([$w ? implode(',', $w) : null, (int)$r['id'], $wid]); $n++; } db()->commit(); }
    catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('vendor tags: ' . $e->getMessage()); return $no(t('تعذّر الحفظ، ولم يتغيّر شيء.'), 500); }
    return ['ok' => true, 'n' => $n];
}
function vendors_tags_js(int $wid): array { $o = []; foreach (vendors_tags($wid) as $i => $x) $o[] = ['i' => $i] + $x; return $o; }
/** أي الأعمدة فيها بيانات عند الشركة، حتى لا يظهر عمود فارغ */
function vendors_has(int $wid): array
{
    $q = db()->prepare("SELECT EXISTS (SELECT 1 FROM vendors WHERE workspace_id = ? AND (city <> '' OR country <> '')) l, EXISTS (SELECT 1 FROM vendor_contacts WHERE workspace_id = ?) p, EXISTS (SELECT 1 FROM vendor_rfq_co WHERE workspace_id = ? AND ok = 1) r"); $q->execute([$wid, $wid, $wid]); $x = $q->fetch();
    return ['loc' => (bool)$x['l'], 'ppl' => (bool)$x['p'] || crm_has_key(), 'rfq' => (bool)$x['r'], 'last' => (bool)$x['r']];
}
/** نصوص واجهة القائمة للمتصفح */
function vendors_ui_words(): array
{
    return ['fav' => t('المفضلة'), 'nr' => t('بلا رد من شهر'), 'noq' => t('لم يصلها طلب تسعير'), 'save' => t('احفظ العرض'), 'saveT' => t('اسم العرض'), 'saveH' => t('يحفظ التصفية والترتيب والتجميع الحالي، ويظهر لك وحدك.'), 'saved' => t('حُفظ العرض.'), 'delV' => t('حذف العرض «%s»؟'), 'delVb' => t('حذف العرض %s'), 'ok' => t('حفظ'), 'del' => t('حذف'), 'cancel' => t('إلغاء'), 'clear' => t('مسح الكل'), 'rmF' => t('إزالة التصفية: %s'),
        'q' => t('بحث: %s'), 'sort' => t('الترتيب: %s'), 'grp' => t('مجمّعة حسب: %s'), 'g' => ['' => t('بلا تجميع'), 'sector' => t('القطاع'), 'country' => t('الدولة'), 'status' => t('الحالة')], 'more' => t('تصفية أكثر'), 'status' => t('الحالة'), 'any' => t('الكل'), 'rate' => t('التقييم'), 'rt' => ['3' => t('3 نجوم فأكثر'), '4' => t('4 نجوم فأكثر'), '5' => t('5 نجوم'), '0' => t('بلا تقييم')],
        'last' => t('آخر تعامل'), 'la' => ['30' => t('خلال 30 يومًا'), '90' => t('قبل أكثر من 90 يومًا'), 'nr' => t('بلا رد من شهر'), 'no' => t('لم يصلها طلب تسعير')], 'tag' => t('الوسم'), 'favOnly' => t('المفضلة فقط'), 'shape' => t('شكل القائمة'), 'group' => t('التجميع'), 'tight' => t('صفوف مضغوطة'), 'cols' => t('الأعمدة'), 'col' => ['svc' => t('الخدمات والمنتجات'), 'loc' => t('الدولة والمدينة'), 'ppl' => t('الأشخاص'), 'rfq' => t('التسعير'), 'last' => t('آخر تعامل'), 'st' => t('الحالة')], 'w' => [t('ضيق'), t('عادي'), t('عريض')], 'wT' => t('عرض عمود %s'), 'up' => t('قدّم عمود %s'), 'down' => t('أخّر عمود %s'), 'reset' => t('الشكل الأصلي'), 'keys' => t('اختصارات لوحة المفاتيح'),
        'tags' => t('الوسوم'), 'tagsFor' => t('الوسوم: %s'), 'tagNew' => t('وسم جديد'), 'tagMng' => t('تعديل الوسوم'), 'tagOk' => t('حُفظت الوسوم.'), 'tagDel' => t('حذف الوسم «%s» من كل الشركات؟'), 'tagNo' => t('لا توجد وسوم بعد.'), 'color' => t('اللون'), 'colors' => ['blue' => t('أزرق'), 'green' => t('أخضر'), 'amber' => t('أصفر'), 'red' => t('أحمر'), 'violet' => t('بنفسجي'), 'gray' => t('رمادي')], 'back' => t('رجوع'), 'some' => t('على بعض الشركات'),
        'country' => t('الدولة'), 'stars' => t('%s من 5'), 'noRate' => t('بلا تقييم'), 'sc' => ['q' => t('الجودة'), 'p' => t('السعر'), 'c' => t('الالتزام'), 'm' => t('سهولة التواصل')], 'star' => t('%1$s: %2$s من 5'), 'avg' => t('التقييم العام'), 'avgH' => t('متوسط ما قيّمته هنا'), 'clr' => t('مسح التقييم'), 'open' => t('افتح الملف الكامل'), 'close' => t('إغلاق'), 'call' => t('اتصال'), 'mail' => t('إيميل'), 'rfq' => t('طلب تسعير'), 'site' => t('الموقع'), 'ppl' => t('الأشخاص'), 'svc' => t('الخدمات والمنتجات'), 'req' => t('طلبات التسعير'), 'notes' => t('ملاحظات'), 'none' => t('لا يوجد'), 'peek' => t('معاينة الشركة'), 'loadErr' => t('تعذّر التحميل.'), 'retry' => t('أعد المحاولة'), 'plus' => t('و%s أخرى'),
        'move' => t('انقل %s إلى حالة أخرى'), 'moved' => t('نُقلت «%1$s» إلى «%2$s».'), 'bEmpty' => t('لا شركات هنا'), 'bMore' => t('و%s أخرى. استعمل البحث أو التصفية للوصول إليها.'),
        'k' => [['/', t('الانتقال إلى البحث')], ['J K', t('التنقل بين الشركات')], ['Enter', t('معاينة الشركة المحددة')], ['O', t('فتح الملف الكامل')], ['X', t('تحديد الشركة')], ['S', t('إضافة إلى المفضلة أو إزالتها')], ['T', t('وسوم الشركة')], ['N', t('شركة جديدة')], ['V', t('تبديل العرض: جدول، بطاقات، لوحة')], ['C', t('صفوف مضغوطة أو عادية')], ['Esc', t('إغلاق المعاينة')], ['?', t('هذه القائمة')]]];
}
