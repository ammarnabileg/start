<?php
/* بطاقات العمل: نص البطاقة إلى خانات، ومطابقتها بالشركات المسجّلة، وحفظها. الصور تُقرأ في المتصفح ولا تصل إلى هنا */
const VCD_MAX = 60;
const VCD_FREE = '/^(gmail|googlemail|yahoo|ymail|hotmail|outlook|live|msn|icloud|me|aol|proton|protonmail)\./i';

function vcd_host(string $em): string { $h = strtolower((string)substr((string)strrchr($em, '@'), 1)); return $h !== '' && !preg_match(VCD_FREE, $h) ? (string)vendors_dom($h) : ''; }
/** اسم النطاق دون اللاحقة: watad من mail.watad.com.sa */
function vcd_base(string $d): string { $p = explode('.', preg_replace('~\.(com|net|org|co|gov|edu)?\.?[a-z]{2,}$~i', '', $d)); return (string)end($p); }

/** نص البطاقة إلى خانات. بلا ذكاء اصطناعي */
function vcd_parse(string $txt): array
{
    $o = ['company' => '', 'domain' => '', 'person' => '', 'title' => '', 'email' => '', 'phone' => ''];
    $txt = strtr(mb_scrub($txt, 'UTF-8'), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']); $q = [];
    // رمز QR على البطاقة يحمل البيانات كما كتبها صاحبها، فيتقدّم على القراءة
    if (preg_match('/BEGIN:VCARD(.*?)END:VCARD/is', $txt, $m)) {
        foreach (preg_split('/\R/', $m[1]) as $l) if (preg_match('/^(?:item\d+\.)?(FN|ORG|TITLE|EMAIL|TEL|URL)(?:;[^:]*)?:(.+)$/i', trim($l), $x)) { $k = strtoupper($x[1]); $v = trim(strtr($x[2], ['\\,' => ',', '\\;' => ';', '\\n' => ' '])); if ($k === 'ORG') $v = trim(explode(';', $v)[0]); if ($v !== '' && (!isset($q[$k]) || ($k === 'TEL' && stripos($l, 'CELL')))) $q[$k] = $v; }
        $txt = str_replace($m[0], '', $txt);
    }
    $txt = preg_replace(['/\s*@\s*/u', '/www\s*\.\s*/i'], ['@', 'www.'], (string)preg_replace('/[\x{200e}\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', '', $txt));
    // (0) بعد مفتاح الدولة أو (o) للمكتب ليست من الرقم، والمفتاح الواقع في آخر السطر يعود إلى أوله. والبريد الملتصق بغيره يُفصل في سطر
    $txt = preg_replace(['/[()]\s*[o0]\s*[()]/i', '/(?<![\d+])(\d{1,3})\+ ?(?=\d{5})/', '/(?<![\d+])(\d[\d \-]{6,14}\d) (\d{1,3})\+(?![\d(])/', '/([a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,})/i'], [' ', '+$1 ', '+$2 $1', "\n$1\n"], $txt); $ls = array_values(array_filter(array_map(function ($x) { return trim($x, " \t|•·-_~=*"); }, preg_split('/\R/u', $txt)), function ($x) { return mb_strlen($x) >= 2; }));
    $ph = $dm = []; $ti = -1; $free = [];
    foreach ($ls as $i => $l) {
        if (preg_match('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $l, $m)) { if ($o['email'] === '') $o['email'] = mb_strtolower(rtrim($m[0], '.')); continue; }
        if (preg_match_all('~(?:https?://|www\.)?((?:[a-z0-9-]+\.)+(?:com|net|org|co|io|ai|sa|eg|ae|qa|kw|bh|om|jo|lb|iq|biz|info|me|tech|cloud)(?:\.[a-z]{2})?)\b~i', $l, $m)) { foreach ($m[1] as $x) if ($d = (string)vendors_dom($x)) $dm[] = $d; continue; }
        if (preg_match_all('/(?<![\w\/])\+?\(?\d[\d \-().]{6,18}\d(?!\w)/', $l, $mm, PREG_OFFSET_CAPTURE)) { $end = 0; foreach ($mm[0] as $z => [$c, $at]) { $lb = substr($l, $end, $at - $end); $end = $at + strlen($c); $nx = $mm[0][$z + 1][1] ?? strlen($l); $af = substr($l, $end, $nx - $end); if (preg_match('/fax|فاكس|\bf\b/iu', $lb) || preg_match('/^\s*\(f(ax)?\)/i', $af)) continue; $d = preg_replace('/\D/', '', $c); if (strlen($d) < 8 || strlen($d) > 15) continue; $s = preg_match('/^(00)?(9665|9715|9745|9656|9689|9733|201|9627)|^05\d{8}$|^01[0125]\d{8}$/', $d) ? 3 : 0; if (preg_match('/\bm(ob|obile)?\b|cell|جوال|موبايل|محمول/iu', $lb) || preg_match('/^\s*(\(m(ob|obile)?\)|جوال|موبايل|محمول)/iu', $af)) $s += 2; $ph[] = [$s, (strpos(trim($c), '+') === 0 ? '+' : '') . $d]; } continue; }
        if (preg_match('/\d{4,}/', $l)) continue;
        if ($o['title'] === '' && preg_match('/\b(manager|director|ceo|cto|cfo|coo|cio|president|founder|owner|partner|sales|engineer|consultant|head|supervisor|executive|officer|specialist|coordinator|representative|developer|architect|analyst|lead|accountant|designer)\b|مدير|مؤسس|مهندس|مستشار|مسؤول|رئيس|مندوب|مشرف|أخصائي|منسق|محاسب|شريك/iu', $l)) { $o['title'] = mb_substr($l, 0, 160); $ti = $i; continue; }
        if ($o['company'] === '' && preg_match('/\b(company|ltd|llc|inc|corp|group|est|trading|solutions|systems|technology|technologies|services|contracting|industries|international)\b|شركة|مؤسسة|مجموعة|للتجارة|للمقاولات|لتقنية|المحدودة/iu', $l)) { $o['company'] = mb_substr($l, 0, 190); continue; }
        if (mb_strlen($l) <= 45 && preg_match("/^[\p{L}\p{M}\s.,'’\-]+$/u", $l)) $free[$i] = $l;
    }
    if ($ph) { usort($ph, function ($a, $b) { return $b[0] <=> $a[0]; }); $o['phone'] = $ph[0][1]; }
    // أكثر من موقع على البطاقة: المطابق لبريد صاحبها هو موقع شركته
    $eh = vcd_host($o['email']); foreach ($dm as $d) if ($eh !== '' && ($d === $eh || substr($eh, -strlen($d) - 1) === '.' . $d)) { $o['domain'] = $d; break; } if ($o['domain'] === '') $o['domain'] = $dm[0] ?? $eh; $b = $o['domain'] !== '' ? strtolower(vcd_base($o['domain'])) : ''; $loc = strtolower((string)strstr($o['email'], '@', true)); $best = 0; $pi = -1;
    foreach ($free as $i => $l) { $w = array_values(array_filter(preg_split('/[\s.,]+/u', mb_strtolower($l)))); $s = count($w) >= 2 && count($w) <= 5 ? 2 : -1; foreach ($w as $x) if (mb_strlen($x) >= 3 && $loc !== '' && strpos($loc, $x) !== false) $s += 3; if ($ti >= 0 && abs($i - $ti) === 1) $s += $i < $ti ? 2 : 1; if ($b !== '' && strlen($b) >= 3 && strpos(vdb_name_key($l), $b) !== false) $s -= 5; if ($s > $best) { $best = $s; $pi = $i; } }
    if ($pi >= 0) { $o['person'] = trim($free[$pi], " .,"); unset($free[$pi]); }
    if ($o['company'] === '' && $b !== '') { foreach ($free as $l) if (($k = vdb_name_key($l)) !== '' && (strpos($k, $b) !== false || strpos($b, $k) !== false)) { $o['company'] = $l; break; } if ($o['company'] === '') $o['company'] = ucfirst($b); }
    if ($q) { foreach (['FN' => 'person', 'ORG' => 'company', 'TITLE' => 'title'] as $k => $f) if (isset($q[$k])) $o[$f] = mb_substr($q[$k], 0, 160); if (isset($q['EMAIL']) && filter_var($q['EMAIL'], FILTER_VALIDATE_EMAIL)) $o['email'] = mb_strtolower($q['EMAIL']); if (isset($q['TEL']) && ($p = vendors_phone_in($q['TEL']))) $o['phone'] = $p; if (isset($q['URL']) && ($d = vendors_dom($q['URL']))) $o['domain'] = $d; elseif ($o['domain'] === '') $o['domain'] = vcd_host($o['email']); }
    return $o;
}

/** خانات واردة من المتصفح إلى قيم سليمة. النص الثاني خطأ يُعرض، والثالث خانته */
function vcd_clean($in): array
{
    $in = is_array($in) ? $in : []; $g = function (string $k, int $n) use ($in) { return is_scalar($in[$k] ?? null) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub((string)$in[$k], 'UTF-8'))), 0, $n) : ''; };
    $o = ['company' => $g('company', 190), 'domain' => $g('domain', 190), 'person' => $g('person', 160), 'title' => $g('title', 160), 'email' => mb_strtolower($g('email', 190)), 'phone' => $g('phone', 40)]; $d = vendors_dom($o['domain']); $p = vendors_phone_in($o['phone']);
    $e = $d === null ? [t('اكتب الدومين بشكل صحيح، مثل company.com'), 'domain'] : ($o['email'] !== '' && !filter_var($o['email'], FILTER_VALIDATE_EMAIL) ? [t('اكتب البريد الإلكتروني بشكل صحيح.'), 'email'] : ($p === null ? [t('اكتب رقم الهاتف بشكل صحيح.'), 'phone'] : ['', '']));
    $o['domain'] = (string)$d; $o['phone'] = (string)$p; return [$o, $e[0], $e[1]];
}
function vcd_tail(string $p): string { $d = (string)preg_replace('/\D/', '', $p); return strlen($d) >= 8 ? substr($d, -8) : ''; }

/** لكل بطاقة: الشركة المسجّلة المطابقة، أو أسماء قريبة، ومن سُجّل من قبل. الموقع أقوى دليل، ثم البريد، ثم الاسم */
function vcd_match(int $wid, array $cards): array
{
    $q = db()->prepare('SELECT id, name, domain FROM vendors WHERE workspace_id = ? ORDER BY id'); $q->execute([$wid]); $vs = $q->fetchAll(); $dm = $nk = $nm = [];
    foreach ($vs as $v) { $id = (int)$v['id']; $nm[$id] = [(string)$v['name'], strtolower((string)$v['domain'])]; if ((string)$v['domain'] !== '') $dm[strtolower((string)$v['domain'])] = $id; if (($k = vdb_name_key((string)$v['name'])) !== '') $nk[$k][] = $id; }
    $q = db()->prepare('SELECT vendor_id, name, LOWER(TRIM(email)) em, phone FROM vendor_contacts WHERE workspace_id = ?'); $q->execute([$wid]); $ct = []; $ce = [];
    foreach ($q->fetchAll() as $c) { if (!isset($nm[(int)$c['vendor_id']])) continue; $ct[(int)$c['vendor_id']][] = $c; if ((string)$c['em'] !== '') $ce[$c['em']] = (int)$c['vendor_id']; }
    $out = []; $seen = [];
    foreach ($cards as $i => $c) {
        $id = 0; $by = ''; $may = []; $k = vdb_name_key($c['company']); $hs = array_unique(array_filter([$c['domain'], vcd_host($c['email'])]));
        foreach ($hs as $h) { for ($x = $h; substr_count($x, '.') >= 1 && !$id; $x = (string)substr((string)strstr($x, '.'), 1)) if (isset($dm[$x])) { $id = $dm[$x]; $by = 'domain'; } if ($id) break; }
        if (!$id && $c['email'] !== '' && isset($ce[$c['email']])) { $id = $ce[$c['email']]; $by = 'email'; }
        if (!$id && $k !== '' && isset($nk[$k])) { $l = $nk[$k]; if (count($l) === 1 && (!$hs || $nm[$l[0]][1] === '')) { $id = $l[0]; $by = 'name'; } else $may = $l; }
        if (!$id && $k !== '') { foreach ($nk as $n => $l) { $n = (string)$n; if ($n === $k) continue; similar_text($n, $k, $pc); if ($pc >= 84 || (min(strlen($n), strlen($k)) >= 5 && (strpos($n, $k) === 0 || strpos($k, $n) === 0))) $may = array_merge($may, $l); if (count($may) > 4) break; } }
        $tw = null; if ($id) foreach ($ct[$id] ?? [] as $p) if (($c['email'] !== '' && $p['em'] === $c['email']) || ($c['email'] === '' && ($t = vcd_tail($c['phone'])) !== '' && vcd_tail((string)$p['phone']) === $t)) { $tw = trim((string)$p['name']) ?: (string)$p['em']; break; }
        // بطاقتان لشركة جديدة واحدة: الثانية تُضاف إلى الأولى
        $sm = null; if (!$id) { foreach (array_merge($hs, $k !== '' ? ['n:' . $k] : []) as $s) if (isset($seen[$s])) { $sm = $seen[$s]; break; } foreach (array_merge($hs, $k !== '' ? ['n:' . $k] : []) as $s) $seen[$s] = $seen[$s] ?? $i; }
        $f = function (int $x) use ($nm) { return ['id' => $x, 'n' => $nm[$x][0], 'd' => $nm[$x][1]]; }; $out[$i] = ['v' => $id ? $f($id) : null, 'by' => $by, 'may' => array_map($f, array_slice(array_values(array_unique($may)), 0, 4)), 'twin' => $tw, 'same' => $sm];
    }
    return $out;
}

/** يحفظ بطاقة واحدة: يضيف الشخص إلى شركته المسجّلة، أو يضيف الشركة ثم الشخص. $to رقم شركة اختارها العضو، أو new */
function vcd_save(int $wid, int $uid, $in, string $to): array
{
    [$c, $e, $f] = vcd_clean($in); if ($e !== '') return ['ok' => false, 'error' => $e, 'field' => $f, '_c' => 422];
    if ($c['company'] === '' && $c['domain'] === '') return ['ok' => false, 'error' => t('اكتب اسم الشركة أو دومينها على الأقل.'), 'field' => 'company', '_c' => 422]; $has = $c['email'] !== '' || $c['phone'] !== '';
    if ($c['person'] !== '' && !$has) return ['ok' => false, 'error' => t('أضف بريد الشخص أو رقمه.'), 'field' => 'email', '_c' => 422];
    if (!ai_lock('vendor_dom', $wid, 8)) return ['ok' => false, 'error' => t('يحفظ زميل شركة أخرى الآن. أعد المحاولة بعد لحظات.'), '_c' => 429];
    try {
        $m = vcd_match($wid, [$c])[0]; $id = 0; $new = false; $pdo = db();
        if (ctype_digit($to)) { $q = $pdo->prepare('SELECT id FROM vendors WHERE id = ? AND workspace_id = ?'); $q->execute([(int)$to, $wid]); $id = (int)$q->fetchColumn(); if (!$id) return ['ok' => false, 'error' => t('هذه الشركة لم تعد موجودة. اختر غيرها.'), '_c' => 404]; }
        // الموقع نفسه لا يُسجّل لشركتين حتى إن اختار «شركة جديدة»
        elseif ($m['v'] && ($to !== 'new' || $m['by'] === 'domain')) $id = (int)$m['v']['id'];
        $pdo->beginTransaction();
        try {
            if (!$id) {
                $n = $c['company'] !== '' ? $c['company'] : ucfirst(vcd_base($c['domain'])); $ppl = $c['person'] !== '';
                $pdo->prepare("INSERT INTO vendors (workspace_id, name, domain, services, status, rating, email, phone, created_by, is_dist, is_vendor) VALUES (?, ?, ?, '[]', 'potential', 0, ?, ?, ?, 0, 1)")->execute([$wid, $n, $c['domain'] ?: null, $ppl ? null : ($c['email'] ?: null), $ppl ? null : ($c['phone'] ?: null), $uid ?: null]); $id = (int)$pdo->lastInsertId(); $new = true;
            }
            $p = 'none';
            if ($has && ($c['person'] !== '' || !$new)) {
                $q = $pdo->prepare('SELECT id, name, title, LOWER(TRIM(email)) em, email, phone FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? ORDER BY id'); $q->execute([$id, $wid]); $tw = null; $tl = vcd_tail($c['phone']);
                foreach ($q->fetchAll() as $x) if (($c['email'] !== '' && $x['em'] === $c['email']) || (($c['email'] === '' || (string)$x['em'] === '') && $tl !== '' && vcd_tail((string)$x['phone']) === $tl)) { $tw = $x; break; }
                if ($tw) { $u = []; foreach (['name' => 'person', 'title' => 'title', 'email' => 'email', 'phone' => 'phone'] as $k => $s) if (trim((string)$tw[$k]) === '' && $c[$s] !== '') $u[$k] = $c[$s]; if ($u) $pdo->prepare('UPDATE vendor_contacts SET ' . implode(' = ?, ', array_keys($u)) . ' = ? WHERE id = ?')->execute(array_merge(array_values($u), [(int)$tw['id']])); $p = $u ? 'fill' : 'had'; }
                else { $pdo->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $wid, $c['person'], $c['title'] ?: null, $c['email'] ?: null, $c['phone'] ?: null]); $p = 'new'; }
            }
            $pdo->commit();
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('vendor card: ' . $x->getMessage()); return ['ok' => false, 'error' => t('تعذّر الحفظ. حاول مرة أخرى.'), '_c' => 500]; }
    } finally { ai_unlock('vendor_dom', $wid); }
    if ($new) log_activity('vendors.save', '#' . $id); if ($p === 'new' || $p === 'fill') log_activity('vendors.contact', '#' . $id . ' · ' . ($c['person'] ?: ($c['email'] ?: $c['phone'])));
    $q = db()->prepare('SELECT name FROM vendors WHERE id = ?'); $q->execute([$id]); return ['ok' => true, 'id' => $id, 'name' => (string)$q->fetchColumn(), 'new' => $new, 'p' => $p];
}

/** عمليات البطاقات. null إن لم تكن منها */
function vcd_act(string $a, int $wid, int $uid, bool $edit): ?array
{
    if (!in_array($a, ['c_read', 'c_match', 'c_save'], true)) return null; if (!$edit) return ['ok' => false, 'error' => t('دورك يسمح بعرض الموردين فقط. اطلب صلاحية التعديل من مالك الشركة.'), '_c' => 403];
    if ($a === 'c_read') return ['ok' => true, 'd' => vcd_parse(mb_substr(is_string($_POST['text'] ?? null) ? $_POST['text'] : '', 0, 4000))];
    if ($a === 'c_save') return vcd_save($wid, $uid, json_decode(is_string($_POST['d'] ?? null) ? $_POST['d'] : '', true), is_string($_POST['to'] ?? null) ? $_POST['to'] : '');
    $l = json_decode(is_string($_POST['l'] ?? null) ? $_POST['l'] : '', true); if (!is_array($l) || !array_is_list($l) || count($l) > VCD_MAX) return ['ok' => false, 'error' => t('طلب غير صحيح.'), '_c' => 422];
    return ['ok' => true, 'm' => vcd_match($wid, array_map(function ($x) { return vcd_clean($x)[0]; }, $l))];
}

function vcd_words(): array
{
    return ['h' => t('بطاقات العمل'), 'cam' => t('الكاميرا'), 'pic' => t('صور'), 'rev' => t('المراجعة'), 'close' => t('إغلاق'), 'hint' => t('ضع بطاقة أو عدة بطاقات أمام الكاميرا'), 'see' => t('بطاقات ظاهرة: %s'), 'shot' => t('التقاط'), 'flip' => t('تبديل الكاميرا'),
        'drop' => t('اختر صورة أو أكثر'), 'dropP' => t('أو اسحبها هنا، أو الصقها بمفتاحَي Ctrl+V. الصورة الواحدة قد تضم عدة بطاقات.'), 'upN' => t('رفع صورة جديدة'), 'lib' => t('من مكتبة الوسائط'), 'libE' => t('تعذّر فتح الصور من المكتبة. أعد المحاولة.'), 'priv' => t('تُقرأ الصور على جهازك ولا تُرفع إلى الخادم.'), 'no' => t('لم نتمكن من فتح الكاميرا. اسمح بها من إعدادات المتصفح، أو ارفع صورًا.'), 'up' => t('رفع صور'),
        'bad' => t('اختر صورًا أصغر من 15 ميجابايت.'), 'max' => t('الحد الأقصى 60 بطاقة في المرة الواحدة.'), 'read' => t('نقرأ البطاقة…'), 'wait' => t('في الانتظار'), 'poor' => t('لم نقرأها جيدًا. اكتب البيانات، أو دوّرها، أو اضبط القص.'), 'prog' => t('قُرئت %1$s من %2$s'),
        'f' => ['company' => t('اسم الشركة'), 'domain' => t('الموقع الإلكتروني'), 'person' => t('اسم الشخص'), 'title' => t('المسمى الوظيفي'), 'email' => t('البريد الإلكتروني'), 'phone' => t('الهاتف')], 'to' => t('تُضاف إلى'), 'nw' => t('شركة جديدة'),
        'mOld' => t('مسجّلة. سيُضاف الشخص إلى فريقها.'), 'mNew' => t('غير مسجّلة. ستُضاف الشركة مع الشخص.'), 'mMay' => t('توجد شركة باسم قريب. اختر الصحيحة.'), 'mTwin' => t('«%s» مسجّل في هذه الشركة من قبل. لن يتكرر.'), 'mSame' => t('شركة جديدة، ومعها بطاقة أخرى هنا. ستُسجّل مرة واحدة.'),
        'rot' => t('تدوير'), 'crop' => t('ضبط القص'), 'rm' => t('استبعاد البطاقة'), 'cropH' => t('حدّد البطاقات في الصورة'), 'cropP' => t('اسحب فوق كل بطاقة لتحديدها، واحذف التحديد الخاطئ.'), 'cropOk' => t('اقرأ المحدد'), 'back' => t('رجوع'), 'del' => t('حذف التحديد'),
        'more' => t('إضافة بطاقات'), 'save' => t('حفظ البطاقات: %s'), 'saving' => t('نحفظ %1$s من %2$s…'), 'none' => t('لا توجد بطاقات بعد. صوّر بطاقة أو ارفع صورة.'), 'sNew' => t('أُضيفت الشركة والشخص'), 'sCo' => t('أُضيفت الشركة'), 'sP' => t('أُضيف الشخص إلى «%s»'), 'sFill' => t('استُكملت بيانات الشخص في «%s»'), 'sHad' => t('مسجّل من قبل في «%s»'),
        'done' => t('شركات جديدة: %1$s · أشخاص: %2$s'), 'doneX' => t('بطاقات لم تُحفظ: %s'), 'open' => t('فتح الشركة'), 'fin' => t('إنهاء'), 'lq' => t('لديك بطاقات لم تُحفظ. هل تغلق النافذة؟'), 'lo' => t('إغلاق دون حفظ'), 'err' => t('تعذّر الاتصال. حاول مرة أخرى.')];
}

/** البطاقات في صفحة العملاء: القراءة نفسها، والمطابقة بالعملاء وشركاتهم. عميل الزميل لا يُذكر اسمه */
function vcd_lead_act(string $a, int $wid): array
{
    if ($a === 'c_read') return ['ok' => true, 'd' => vcd_parse(mb_substr(is_string($_POST['text'] ?? null) ? $_POST['text'] : '', 0, 4000))];
    $l = json_decode(is_string($_POST['l'] ?? null) ? $_POST['l'] : '', true); if (!is_array($l) || !array_is_list($l) || count($l) > VCD_MAX) return ['ok' => false, 'error' => t('طلب غير صحيح.')];
    $m = []; $seen = []; $cs = [];
    foreach ($l as $x) {
        $c = vcd_clean($x)[0]; $ph = crm_norm_phone($c['phone']); $em = filter_var($c['email'], FILTER_VALIDATE_EMAIL) ? $c['email'] : ''; $p = $ph !== '' ? crm_dup_lead(0, $ph, '') : null; $e = $em !== '' ? crm_dup_lead(0, '', $em) : null; $d = $p ?: $e; $r = ['k' => 'new', 'no' => 0];
        $ks = array_filter([$ph, $em]); $sm = (bool)array_intersect($ks, $seen); $seen = array_merge($seen, $ks);
        if (!$ks) $r['t'] = t('اكتب رقم الهاتف أو البريد لحفظ العميل.');
        elseif ($p && $e && (int)$p['id'] !== (int)$e['id'] && (crm_can_edit($p) || crm_can_edit($e))) $r = ['k' => 'may', 'no' => 0, 't' => t('الرقم مسجّل لعميل، والبريد لعميل آخر. ستختار عند الحفظ.')];
        elseif ($d && !crm_can_edit($d)) $r = ['k' => 'may', 'no' => 1, 't' => t('مسجّل لدى زميل آخر، ولن يُحفظ.')];
        elseif ($d) $r = ['k' => 'old', 'no' => 0, 't' => t('«%s» مسجّل من قبل. ستُستكمل بياناته دون تكرار.', (string)$d['name'])];
        elseif ($sm) $r['t'] = t('معها بطاقة أخرى للشخص نفسه. سيُسجّل مرة واحدة.');
        else {
            $dom = tg_domain($c['domain']); if ($dom === '' || tg_free_mail($dom)) $dom = tg_email_domain($em); $k = $dom !== '' ? $dom : mb_strtolower($c['company']); $id = $k === '' ? 0 : ($cs[$k] ?? ($cs[$k] = tg_card_co($wid, $c['company'], $dom)));
            if ($id) { $q = db()->prepare('SELECT name FROM crm_companies WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); $r = ['k' => 'old', 'no' => 0, 't' => t('عميل جديد. شركته «%s» مسجّلة وسيُربط بها.', (string)$q->fetchColumn())]; }
            else $r['t'] = $k !== '' ? t('عميل جديد. ستُضاف شركته ويُربط بها.') : t('عميل جديد.');
        }
        $m[] = $r;
    }
    return ['ok' => true, 'm' => $m];
}
function vcd_lead_words(): array
{
    return ['open' => t('فتح ملف العميل'), 'done' => t('شركات جديدة: %1$s · عملاء جدد: %2$s'), 'upd' => t('عملاء محدّثون: %s'), 'ev' => t('مكان اللقاء'), 'evP' => t('معرض، اجتماع، مناسبة…'), 'evK' => t('تذكّر المكان للبطاقات القادمة')] + vcd_words();
}
