<?php
/** توقيعات البريد: لكل بريد توقيعاته، ومعها توقيعات الشركة التي تُملأ ببيانات من يرسل */
const SGM_N = 10;    // لكل بريد
const SGM_CO = 100;  // أرقام توقيعات الشركة تبدأ بعد هذا الرقم
const SGM_VARS = ['name', 'title', 'phone', 'email', 'company'];

function sgm_name(int $me, string $k): string { return 'mi_sgm_' . $me . '_' . $k; }
/** التوقيع الأول يبقى في مكانه القديم، وما بعده بجانبه */
function sgm_box(string $k, int $i): string { return $i > 1 ? $k . '#' . $i : $k; }
function sgm_cok(int $wid): string { return 'co' . $wid; }
/** من يعدّل توقيعات الشركة: مدير إعداداتها */
function sgm_can(): bool { return can('settings.manage'); }
function sgm_list($l): array { $o = []; foreach ((array)$l as $x) if (is_array($x) && ($i = (int)($x['i'] ?? 0)) > 0) $o[$i] = ['i' => $i, 'n' => (string)($x['n'] ?? '')] + (isset($x['b']) ? ['b' => (string)$x['b']] : []); ksort($o); return $o; }
/** توقيعات العضو في هذا البريد. ما أُنشئ ولم يُكتب لا يظهر */
function sgm_own(int $me, string $k): array
{
    $r = json_decode((string)setting(sgm_name($me, $k), ''), true) ?: []; $l = sgm_list($r['l'] ?? []) + [1 => ['i' => 1, 'n' => '']]; ksort($l);
    $st = db()->prepare("SELECT box FROM mail_sigs WHERE user_id = ? AND html <> '' AND (box = ? OR box LIKE ?)"); $st->execute([$me, $k, addcslashes($k, '%_\\') . '#%']); $has = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    foreach ($l as $i => $x) if (!isset($has[sgm_box($k, $i)]) && !($i === 1 && sig_get($me, $k) !== '')) unset($l[$i]);
    return ['l' => $l, 'nw' => isset($r['nw']) ? (int)$r['nw'] : null, 're' => isset($r['re']) ? (int)$r['re'] : null];
}
/** توقيعات الشركة. b: بريد مشترك بعينه، وفارغة = كل بريد يستعمله أعضاؤها هنا */
function sgm_co(int $wid): array { $r = $wid > 0 ? json_decode((string)setting(sgm_name(0, sgm_cok($wid)), ''), true) ?: [] : []; return ['l' => sgm_list($r['l'] ?? []), 'nw' => (int)($r['nw'] ?? 0), 're' => (int)($r['re'] ?? 0)]; }
/** بيانات العضو التي تملأ توقيعات الشركة */
function sgm_me(int $me, int $wid): array
{
    $r = json_decode((string)setting('mi_sgme_' . $me . '_' . $wid, ''), true) ?: []; $n = trim((string)($r['n'] ?? '')); if ($n === '') { $st = db()->prepare('SELECT name FROM users WHERE id = ?'); $st->execute([$me]); $n = (string)$st->fetchColumn(); }
    return ['name' => $n, 'title' => (string)($r['t'] ?? ''), 'phone' => (string)($r['p'] ?? '')];
}
function sgm_vars(int $me, int $wid, string $em): array { return sgm_me($me, $wid) + ['email' => $em, 'company' => (string)(ws('name') ?? '')]; }
/** كل ما يظهر لهذا البريد: توقيعاته ثم توقيعات الشركة، والمختار تلقائيًا */
function sgm_get(int $me, int $wid, string $k): array
{
    $m = sgm_own($me, $k); $c = sgm_co($wid); $l = $m['l']; foreach ($c['l'] as $i => $x) if (($x['b'] ?? '') === '' || $x['b'] === $k) $l[$i] = ['i' => $i, 'n' => $x['n'], 'co' => 1, 'b' => $x['b'] ?? ''];
    $d = function (string $w) use ($m, $c, $l): int { $v = $m[$w]; if ($v === 0 || ($v !== null && isset($l[$v]))) return $v; if ($c[$w] && isset($l[$c[$w]])) return $c[$w]; $f = array_key_first($m['l']); return $f === null ? 0 : (int)$f; };
    return ['l' => array_values($l), 'nw' => $d('nw'), 're' => $d('re')];
}
/** التوقيع كما يُرسل: ببيانات العضو، وبلا بانر انتهى موعده */
function sgm_html(int $me, int $wid, string $k, int $i, string $em, bool $raw = false): string
{
    $co = $i > SGM_CO; $kk = $co ? sgm_cok($wid) : $k; $h = sig_get($co ? 0 : $me, sgm_box($kk, $i)); if ($raw || $h === '') return $h;
    $e = (string)(sgm_card($co ? 0 : $me, $kk, $i)['be'] ?? ''); if ($e !== '' && $e < (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d')) $h = sig_nobanner($h);
    return $co ? sig_fill($h, sgm_vars($me, $wid, $em)) : $h;
}
/** ما تحتاجه الصفحة: الأسماء، ونص الافتراضي منها فقط لأن الصور داخله */
function sgm_page(int $me, int $wid, array $b): array { $m = sgm_get($me, $wid, (string)$b['k']); foreach ($m['l'] as $n => $x) $m['l'][$n]['h'] = in_array($x['i'], [$m['nw'], $m['re']], true) ? sgm_html($me, $wid, (string)$b['k'], $x['i'], (string)$b['em']) : null; return $m; }
function sgm_has(int $me, int $wid, string $k, int $i): bool { return in_array($i, array_column(sgm_get($me, $wid, $k)['l'], 'i'), true); }

/* ---------- بيانات التصميم، لتعديله لاحقًا ---------- */
function sgm_cname(int $me, string $k): string { return 'mi_sgc_' . $me . '_' . $k; }
function sgm_card(int $me, string $k, int $i): array
{
    $c = json_decode((string)setting(sgm_cname($me, $k), ''), true) ?: []; if (array_key_exists($i, $c)) return is_array($c[$i]) ? $c[$i] : [];
    // تصميم حُفظ قبل أن يكون لكل توقيع بياناته
    $o = $me > 0 ? json_decode((string)setting('mi_card_' . $me, ''), true) ?: [] : []; if (!in_array($k . '#' . $i, (array)($o['k'] ?? []), true)) return [];
    $r = ['old' => 1, 'st' => (int)($o['st'] ?? 0), 'col' => (string)($o['col'] ?? '')]; foreach (['n' => 'n', 't' => 't', 'c' => 'c', 'p' => 'p', 'm' => 'm', 'w' => 'w', 'a' => 'a', 'l' => 'li', 'h' => 'wa'] as $a => $b) $r[$b] = (string)($o[$a] ?? ''); return $r;
}
function sgm_card_clean($j): ?array
{
    $p = is_string($j) && strlen($j) < 20000 ? json_decode($j, true) : null; if (!is_array($p)) return null; $o = [];
    foreach (['n' => 120, 't' => 120, 'c' => 120, 'p' => 60, 'p2' => 60, 'm' => 160, 'w' => 200, 'a' => 200, 'li' => 300, 'x' => 300, 'ig' => 300, 'fb' => 300, 'yt' => 300, 'wa' => 60, 'ct' => 60, 'cu' => 500, 'bl' => 500, 'lt' => 700] as $k => $n) $o[$k] = is_string($p[$k] ?? null) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub($p[$k], 'UTF-8'))), 0, $n) : '';
    foreach (['st' => 7, 'fn' => 4, 'sz' => 2, 'sq' => 1, 'ib' => 1, 'dr' => 2] as $k => $n) $o[$k] = max(0, min($n, (int)(is_scalar($p[$k] ?? 0) ? $p[$k] ?? 0 : 0)));
    $o['col'] = is_string($p['col'] ?? null) && preg_match('/^#[0-9a-f]{6}$/', $p['col']) ? $p['col'] : ''; $o['be'] = is_string($p['be'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $p['be']) ? $p['be'] : ''; return $o;
}
function sgm_card_put(int $me, string $k, int $i, ?array $c): void { setting_json_edit(sgm_cname($me, $k), function (array $s) use ($i, $c) { if ($c) $s[$i] = $c; else $s[$i] = 0; return $s; }); }

/** حفظ توقيع جديد أو تعديل موجود. $h منظّف. يعيد رقمه */
function sgm_save(int $me, int $wid, string $k, array $p, string $h, ?array $card): int
{
    $co = ($p['co'] ?? '') === '1'; if ($co && !sgm_can()) throw new RuntimeException(t('توقيعات الشركة يعدّلها مدير إعدادات الشركة.')); if ($h === '') throw new RuntimeException(t('التوقيع فارغ. اكتب بياناتك أو الصق توقيعك.'));
    $own = $co ? 0 : $me; $kk = $co ? sgm_cok($wid) : $k; $id = (int)(is_string($p['sid'] ?? null) ? $p['sid'] : 0); $n = mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub(is_string($p['name'] ?? null) ? $p['name'] : '', 'UTF-8'))), 0, 40); $sc = $co && is_string($p['sc'] ?? null) && preg_match('/^s[\w.@-]{1,120}$/', $p['sc']) ? $p['sc'] : '';
    if ($n === '') throw new RuntimeException(t('اكتب اسم التوقيع.')); $seen = $co ? sgm_co($wid)['l'] : sgm_own($me, $k)['l'];
    setting_json_edit(sgm_name($own, $kk), function (array $s) use (&$id, $n, $co, $sc, $p, $seen) {
        $l = sgm_list($s['l'] ?? []); foreach ($seen as $i => $x) $l += [$i => $x]; if (!$co) $l = array_intersect_key($l, $seen);
        foreach ($l as $x) if ($x['i'] !== $id && $x['n'] !== '' && mb_strtolower($x['n']) === mb_strtolower($n)) throw new RuntimeException(t('يوجد توقيع بهذا الاسم.'));
        if ($id) { if (!isset($l[$id])) throw new RuntimeException(t('لم نجد هذا التوقيع. ربما حُذف.')); }
        else { if (count($l) >= SGM_N) throw new RuntimeException(t('الحد الأقصى 10 توقيعات.')); $id = $co ? max(SGM_CO, ...array_keys($l + [0 => 0]), ...[(int)($s['mx'] ?? 0)]) + 1 : (function () use ($l) { for ($i = 1; isset($l[$i]); $i++); return $i; })(); if ($co) $s['mx'] = $id; }
        $l[$id] = ['i' => $id, 'n' => $n] + ($co ? ['b' => $sc] : []); ksort($l); $s['l'] = array_values($l);
        if (($p['df'] ?? '') === '1' || (!$co && !$seen && !isset($s['dn']))) { $s['nw'] = $id; $s['re'] = $id; }
        return $s;
    });
    sig_put($own, sgm_box($kk, $id), $h); sgm_card_put($own, $kk, $id, $card); return $id;
}
function sgm_edit(int $me, int $wid, string $k, array $p): void
{
    $op = is_string($p['op'] ?? null) ? $p['op'] : ''; $id = (int)(is_string($p['sid'] ?? null) ? $p['sid'] : 0); $co = ($p['co'] ?? '') === '1' || ($op === 'del' && $id > SGM_CO); $miss = t('لم نجد هذا التوقيع. ربما حُذف.');
    if ($op === 'me') { $o = []; foreach (['n' => 'name', 't' => 'title', 'p' => 'phone'] as $a => $b) $o[$a] = mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub(is_string($p[$b] ?? null) ? $p[$b] : '', 'UTF-8'))), 0, 120); save_setting('mi_sgme_' . $me . '_' . $wid, json_encode($o, JSON_UNESCAPED_UNICODE)); return; }
    if ($co && !sgm_can()) throw new RuntimeException(t('توقيعات الشركة يعدّلها مدير إعدادات الشركة.')); $own = $co ? 0 : $me; $kk = $co ? sgm_cok($wid) : $k;
    if ($op === 'del') {
        if (!isset(($co ? sgm_co($wid)['l'] : sgm_own($me, $k)['l'])[$id])) throw new RuntimeException($miss);
        setting_json_edit(sgm_name($own, $kk), function (array $s) use ($id) { $l = sgm_list($s['l'] ?? []); unset($l[$id]); $s['l'] = array_values($l); foreach (['nw', 're'] as $d) if ((int)($s[$d] ?? 0) === $id) unset($s[$d]); return $s; });
        db()->prepare('DELETE FROM mail_sigs WHERE user_id = ? AND box = ?')->execute([$own, sgm_box($kk, $id)]); if (!$co && $id === 1) save_setting(mi_sig_key($me, $k), ''); sgm_card_put($own, $kk, $id, null); return;
    }
    if ($op !== 'def') throw new RuntimeException($miss); $ok = $co ? array_keys(sgm_co($wid)['l']) : array_column(sgm_get($me, $wid, $k)['l'], 'i'); $v = [];
    foreach (['nw', 're'] as $d) { $v[$d] = (int)(is_string($p[$d] ?? null) ? $p[$d] : 0); if ($v[$d] !== 0 && !in_array($v[$d], $ok, true)) throw new RuntimeException($miss); }
    setting_json_edit(sgm_name($own, $kk), function (array $s) use ($v) { return $v + ['dn' => 1] + $s; });
}

/* ---------- المتغيرات والبانر ---------- */
function sig_out(array $x): string { $o = ''; foreach ($x[1]->childNodes as $c) $o .= $x[0]->saveHTML($c); return $o; }
function sig_up(?DOMNode $n, string $t): ?DOMElement { while ($n && !($n instanceof DOMElement && strtolower($n->tagName) === $t)) $n = $n->parentNode; return $n; }
function sig_nobanner(string $h): string
{
    if (strpos($h, 'ci-ban') === false || !($x = sig_doc($h))) return $h; foreach (iterator_to_array($x[1]->getElementsByTagName('img')) as $i) if (strpos($i->getAttribute('data-ci'), 'ci-ban') === 0) { $n = sig_up($i, 'table') ?: $i; if ($n->parentNode) $n->parentNode->removeChild($n); }
    return sig_out($x);
}
/** [name] وأخواتها. ما لا قيمة له عند العضو يُحذف مع سطره، فلا يصل قوس ولا سطر فارغ */
function sig_fill(string $h, array $v): string
{
    $rx = '/(?:\[|%5B)\s*(' . implode('|', SGM_VARS) . ')\s*(?:\]|%5D)/iu'; if (!preg_match($rx, $h) || !($x = sig_doc($h))) return $h; [$d, $r] = $x;
    foreach (iterator_to_array($r->getElementsByTagName('a')) as $a) { $u = $a->getAttribute('href'); if (!preg_match($rx, $u)) continue; $no = false; $u = (string)preg_replace_callback($rx, function ($m) use ($v, $u, &$no) { $z = trim((string)($v[strtolower($m[1])] ?? '')); if ($z === '') $no = true; return stripos($u, 'tel:') === 0 ? (string)preg_replace('/[^\d+]/', '', $z) : (stripos($u, 'mailto:') === 0 ? $z : rawurlencode($z)); }, $u); if ($no) $a->removeAttribute('href'); else $a->setAttribute('href', $u); }
    foreach (iterator_to_array((new DOMXPath($d))->query('.//text()', $r)) as $n) {
        $s = $n->data; if (!preg_match($rx, $s)) continue; $s = (string)preg_replace_callback('/(\s*(?:،|,|·|\||-)\s*)?' . substr($rx, 1, -3) . '(\s*(?:،|,|·|\||-)\s*)?/iu', function ($m) use ($v) { $z = trim((string)($v[strtolower($m[2])] ?? '')); $a = $m[1] ?? ''; $b = $m[3] ?? ''; return $z !== '' ? $a . $z . $b : ($a !== '' && $b !== '' ? $a : ''); }, $s);
        if (trim($s) !== '') { $n->data = $s; continue; }
        $e = $n->parentNode; $n->parentNode->removeChild($n); $emp = function (DOMElement $q): bool { return trim($q->textContent, " \n\r\t\u{a0}") === '' && !$q->getElementsByTagName('img')->length; };
        while ($e instanceof DOMElement && $e !== $r && $emp($e) && strtolower($e->tagName) !== 'td') { $q = $e->parentNode; foreach (['nextSibling', 'previousSibling'] as $w) if (($z = $e->$w) && preg_match('/^[\s\x{a0}|·]+$/u', $z->textContent)) { $q->removeChild($z); break; } $q->removeChild($e); $e = $q; }
        if ($e instanceof DOMElement && strtolower($e->tagName) === 'td' && $emp($e) && ($tr = sig_up($e, 'tr')) && $tr->parentNode && !$tr->getElementsByTagName('table')->length && !$tr->getElementsByTagName('img')->length && $tr->getElementsByTagName('td')->length <= 2) $tr->parentNode->removeChild($tr);
    }
    return sig_out($x);
}

/** ما تحتاجه واجهة التوقيعات */
function sgm_js(int $uid, int $wid, array $boxes): array
{
    $ic = platform_icons(); $pi = ['li' => 'linkedin', 'x' => 'twitter', 'ig' => 'instagram', 'fb' => 'facebook', 'yt' => 'youtube', 'wa' => 'whatsapp']; $I = []; $N = []; foreach ($pi as $k => $p) { $I[$k] = array_slice(array_values($ic[$p]), 0, 2); $N[$k] = platform_label($p); }
    return ['h' => t('التوقيع'), 'tt' => t('توقيعات البريد'), 'bx' => array_map(function ($b) { return ['k' => $b['k'], 'e' => $b['em'], 't' => $b['sh'] ? t('مشترك للشركة') : t('شخصي'), 'sh' => $b['sh'] ? 1 : 0]; }, $boxes), 'can' => sgm_can() ? 1 : 0, 'cn' => (string)ws('name'), 'me' => sgm_me($uid, $wid) + ['un' => (string)(current_user()['name'] ?? '')], 'lg' => vendors_rfq_logo($wid) ? 1 : 0, 'lib' => can('posts.view') ? 1 : 0, 'ic' => $I, 'sn' => $N,
        'one' => t('التوقيع %s'), 'non' => t('بلا توقيع'), 'co' => t('توقيعات الشركة'), 'mg' => t('إدارة التوقيعات'), 'mk' => t('إنشاء توقيع'), 'bxs' => t('لكل بريد توقيعاته'), 'cnt' => t('التوقيعات: %s'), 'c0' => t('بلا توقيعات'), 'my' => t('توقيعات هذا البريد'), 'my0' => t('لا توقيع لهذا البريد بعد.'), 'co0' => t('توقيع واحد يظهر لكل الأعضاء، ويحمل اسم من يرسل.'), 'nw' => t('توقيع جديد'), 'nwc' => t('توقيع جديد للشركة'), 'au' => t('يُضاف تلقائيًا'), 'b1' => t('الرسائل الجديدة'), 'b2' => t('الردود'), 'dn' => t('للرسائل الجديدة'), 'dr' => t('للردود وإعادة التوجيه'), 'ds' => t('حُفظ التوقيع التلقائي لهذا البريد.'),
        'lq' => t('لديك تعديل لم يُحفظ في هذا التوقيع. هل تتركه؟'), 'lo' => t('ترك التعديل'), 'bk' => t('رجوع'), 'e0' => t('ابدأ بتوقيع احترافي'), 'e1' => t('صمّم توقيعًا لبريد %s، أو الصق توقيعك الحالي كما هو.'), 'e2' => t('تصميم توقيع'), 'e3' => t('لصق توقيعي الحالي'), 'ro' => t('يعدّل هذا التوقيع مدير إعدادات الشركة. بياناتك أدناه تملأه عند الإرسال.'), 'nm' => t('اسم التوقيع'), 'nmp' => t('مثل: الرسمي، أو المختصر'), 'nmc' => t('مثل: توقيع الشركة'), 'nmr' => t('اكتب اسم التوقيع.'), 'nr' => t('اكتب الاسم الذي يظهر في التوقيع.'), 'lk' => t('الرابط غير صحيح. اكتبه كاملًا مثل https://company.com'),
        'dup' => t('تكرار التوقيع'), 'cpy' => t('نسخة من %s'), 'del' => t('حذف التوقيع'), 'dq' => t('حذف توقيع «%s»؟'), 'dqc' => t('حذف توقيع الشركة «%s»؟ سيختفي من رسائل كل الأعضاء القادمة.'), 'dd' => t('حُذف التوقيع.'), 'cp' => t('نسخ إلى بريد آخر'), 'cp0' => t('اختر البريد'), 'cpd' => t('نُسخ إلى %s. راجعه ثم احفظه.'), 'sc' => t('يظهر في'), 'sca' => t('كل بريد يستعمله أعضاء الشركة هنا'),
        'vh' => t('متغيرات تُملأ ببيانات من يرسل'), 'vp' => t('اضغط على المتغير لإضافته. إن لم تكن للعضو قيمة حُذف سطرها ولا يظهر القوس.'), 'vn' => ['name' => t('اسم صاحب الحساب'), 'title' => t('المسمى الوظيفي'), 'phone' => t('الجوال'), 'email' => t('عنوان البريد المرسل'), 'company' => t('اسم الشركة')],
        'mh' => t('بياناتك في توقيعات الشركة'), 'mp' => t('لك وحدك، وتملأ المتغيرات في كل توقيع مشترك.'), 'mf' => ['name' => t('الاسم'), 'title' => t('المسمى الوظيفي'), 'phone' => t('الجوال')], 'ms' => t('حفظ بياناتي'), 'md' => t('حُفظت بياناتك.'),
        'mdl' => t('طريقة التوقيع'), 'm1' => t('تصميم جاهز'), 'm0' => t('لصق توقيعي'), 'ph' => t('انسخ توقيعك من Outlook أو Gmail والصقه هنا. يُحفظ كما هو بصوره وألوانه وجدوله وروابطه.'), 'ai' => t('إضافة صورة'), 'frl' => t('من المكتبة'), 'hp' => t('الصق كود HTML هنا. سيحل محل التوقيع الحالي.'),
        'tb' => ['st' => t('شكل التوقيع'), 'da' => t('البيانات'), 'so' => t('حسابات التواصل'), 'ex' => t('إضافات')], 'nm8' => [t('كلاسيكي'), t('شريط علوي'), t('سطر واحد'), t('بطاقة'), t('في المنتصف'), t('اسم ملوّن'), t('الشعار أولًا'), t('شريط سفلي')], 'cl0' => t('لون التوقيع'), 'oc' => t('لون آخر'), 'fn' => t('الخط'), 'dir' => t('الاتجاه'), 'dirs' => [t('حسب اللغة'), t('من اليمين'), t('من اليسار')], 'sz' => t('حجم الكتابة'), 'szs' => [t('صغير'), t('متوسط'), t('كبير')], 'sq' => t('شكل الصورة'), 'sqs' => [t('دائرة'), t('مربع')], 'ib' => t('ألوان الأيقونات'), 'ibs' => [t('لون التوقيع'), t('لون كل منصة')],
        'im' => ['ph' => t('صورتك'), 'lg' => t('شعار الشركة'), 'bn' => t('بانر ترويجي')], 'ih' => ['ph' => t('صورة واضحة للوجه'), 'lg' => t('PNG بخلفية شفافة أفضل'), 'bn' => t('عرض أو فعالية أسفل التوقيع')], 'up' => t('رفع صورة'), 'chg' => t('تغيير'), 'cl' => t('شعار الشركة المحفوظ'), 'rm' => t('إزالة'), 'nlg' => t('تعذّر جلب شعار الشركة. ارفعه من جهازك.'),
        'f' => ['n' => t('الاسم'), 't' => t('المسمى الوظيفي'), 'c' => t('الشركة'), 'p' => t('الجوال'), 'p2' => t('هاتف المكتب'), 'm' => t('البريد الإلكتروني'), 'w' => t('الموقع الإلكتروني'), 'a' => t('العنوان'), 'ct' => t('نص الزر'), 'cu' => t('رابط الزر'), 'bl' => t('رابط البانر')], 'soh' => t('ما تتركه فارغًا لا تظهر أيقونته.'), 'cta' => t('زر دعوة'), 'ctp' => t('مثل: احجز اجتماعًا'), 'be' => t('يختفي بعد'), 'beh' => t('اترك التاريخ فارغًا ليبقى البانر دائمًا.'), 'lt' => t('نص قانوني أو ملاحظة'), 'lth' => t('يظهر بخط صغير أسفل التوقيع، مثل إخلاء المسؤولية'),
        'lb' => ['ar' => ['الجوال', 'البريد', 'الموقع', 'العنوان', 'الهاتف'], 'en' => ['Mobile', 'Email', 'Web', 'Address', 'Phone']],
        'pv' => t('المعاينة'), 'fr' => t('المرسل'), 'pv0' => t('يظهر التوقيع هنا أثناء الكتابة.'), 'pvc' => t('المعاينة ببياناتك أنت. كل عضو يظهر باسمه.'), 'dfp' => t('أضفه تلقائيًا إلى رسائل هذا البريد'), 'dfc' => t('اجعله التلقائي لكل عضو لم يختر توقيعًا'), 'sv' => t('حفظ التوقيع'), 'ca' => t('إلغاء'), 'ok' => t('حُفظ التوقيع.')];
}
