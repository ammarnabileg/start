<?php
/**
 * فورم الموقع (عام، من غير تسجيل دخول): index.php?p=lead_form&w=ID&t=TOKEN
 * GET  → فورم صغير يتحط في iframe على موقعك (أو يتفتح كصفحة لوحده)
 * POST → يضيف Lead (فورم عادي، أو JSON من أي أداة فورمز زي Elementor/WPForms/Zapier)
 * الحماية: توكن سري لكل شركة + خانة فخ للروبوتات + حد للطلبات من نفس الـ IP.
 */
$wid = (int)($_GET['w'] ?? 0);
// الفورم المضمّن يتبع لغة مساحة العمل (عربي/إنجليزي) ما لم يختر الزائر لغة صراحةً
if (!isset($_COOKIE['lang']) && $wid) { $wl = (string)setting('ws_lang_' . $wid, ''); if ($wl !== '') $_COOKIE['lang'] = $wl === 'en' ? 'en' : 'ar'; }
if (ws_closed($wid)) { http_response_code(410); header('Content-Type: text/html; charset=utf-8'); exit('<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif;padding:40px;text-align:center">' . e(t('هذه الصفحة لم تعد متاحة.')) . '</p>'); } // الشركة اتحذفت
$tok = (string)($_GET['t'] ?? '');
$real = $wid ? (string)setting('crm_form_token_' . $wid, '') : '';
$isJson = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json') !== false || ($_GET['format'] ?? '') === 'json';
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
$fail = function (int $code, string $msg) use ($isJson) {
    http_response_code($code);
    if ($isJson || $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['_ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE); }
    else echo '<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif;color:#b91c1c">' . e($msg) . '</p>';
    exit;
};
if ($real === '' || $tok === '' || !hash_equals($real, $tok)) $fail(403, 'Form is not available.');
// نظام النماذج: كل نموذج له أسئلته وإعداداته (بدون f = النموذج الأول)
$F = null;
if (function_exists('frm_all')) {
    $F = ai_as_workspace($wid, function () use ($wid) { frm_bootstrap($wid); $fid = (string)($_GET['f'] ?? ''); if ($fid !== '') return frm_get($wid, $fid); $a = frm_all($wid); return $a ? frm_norm($a[0]) : null; });
    if (!$F && !empty($_GET['f'])) $fail(404, t('هذا النموذج غير موجود.'));
}
if (!$F && setting('crm_form_on_' . $wid, '1') !== '1') $fail(403, 'Form is not available.');
$closed = $F ? ai_as_workspace($wid, function () use ($wid, $F) { return frm_closed_reason($wid, $F); }) : '';
$cfg = json_decode((string)setting('crm_form_cfg_' . $wid, ''), true) ?: [];
$cfg += ['title' => '', 'thanks' => '', 'company' => 1, 'message' => 1, 'color' => '#078A4C', 'qualify' => 0, 'budgets' => ''];
$mode = ($_GET['m'] ?? '') === 'call' ? 'call' : 'form'; // #58 "اتصل بيا"
$ref = (string)($_GET['ref'] ?? ''); // #54 إحالة
$refLead = 0; if ($ref !== '') $refLead = crm_lead_from_token($wid, $ref);
$questions = $cfg['qualify'] ? ai_as_workspace($wid, function () use ($cfg) { return cap_questions($cfg); }) : [];
$contact = 'req';
if ($F) { $cfg['title'] = $F['title']; $cfg['thanks'] = $F['thanks']; $cfg['color'] = $F['color']; $cfg['company'] = 0; $cfg['message'] = 0; $cfg['desc'] = $F['desc']; $questions = $F['q']; $contact = 'off'; }
// النموذج الموحّد: المواعيد تظهر داخله إذا كان الحجز مفعّلًا
$slotQi = null; foreach ($questions as $i => $qq) if (($qq['t'] ?? '') === 'slot') { $slotQi = $i; break; }
$bookOn = $F ? $slotQi !== null : (setting('crm_book_on_' . $wid, '0') === '1' && (($_GET['m'] ?? '') !== 'call'));
$bk = $bookOn ? ai_as_workspace($wid, function () use ($F, $questions, $slotQi) { $c = ($F && $slotQi !== null) ? frm_slot_cfg($questions[$slotQi], (string)$F['color']) + crm_book_cfg() : crm_book_cfg(); return ['cfg' => $c, 'slots' => crm_book_slots($c), 'tz' => site_timezone()]; }) : null;
$slots = $bk ? $bk['slots'] : [];
$color = preg_match('/^#[0-9a-f]{6}$/i', (string)$cfg['color']) ? $cfg['color'] : '#078A4C';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($closed !== '') $fail(410, $closed);
    $in = $_POST;
    if ($isJson) { $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) $fail(400, 'bad json'); }
    // أدوات الفورمز بتبعت أسماء خانات مختلفة؛ بندوّر بالأسماء الشائعة
    $pick = function (array $keys) use ($in) {
        $norm = []; foreach ($in as $k => $v) if (!is_array($v) && substr((string)$k, 0, 1) !== '_') $norm[mb_strtolower(preg_replace('/[\s_\-\[\]]+/u', '', (string)$k))] = trim((string)$v);
        foreach ($keys as $want) if (isset($norm[$want]) && $norm[$want] !== '') return $norm[$want]; // اسم الخانة بالظبط الأول
        foreach ($norm as $kk => $v) { if ($v === '' || ($keys[0] === 'name' && preg_match('/company|org|شركة|user/u', $kk))) continue; foreach ($keys as $want) if (mb_strpos($kk, $want) !== false) return $v; }
        return '';
    };
    if (trim((string)($in['website_url'] ?? '')) !== '') $fail(400, 'spam'); // خانة الفخ
    $name = mb_substr($pick(['name', 'fullname', 'الاسم', 'اسم']), 0, 255);
    $phone = mb_substr($pick(['phone', 'mobile', 'tel', 'whatsapp', 'رقم', 'موبايل', 'هاتف', 'جوال']), 0, 40);
    $email = mb_substr($pick(['email', 'mail', 'ايميل', 'إيميل', 'البريد']), 0, 255);
    $company = mb_substr($pick(['company', 'organization', 'الشركة', 'شركة']), 0, 255);
    $msg = mb_substr($pick(['message', 'msg', 'comment', 'notes', 'details', 'رسالة', 'ملاحظات', 'تفاصيل']), 0, 1500);
    $page = mb_substr((string)($in['_page'] ?? $_SERVER['HTTP_REFERER'] ?? ''), 0, 500);
    if ($phone === '' && $email === '' && $contact === 'req') $fail(422, t('اكتب رقمك أو إيميلك.'));
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $st = db()->prepare('SELECT COUNT(*) FROM crm_form_log WHERE workspace_id = ? AND ip = ? AND created_at > ?');
    $st->execute([$wid, $ip, date('Y-m-d H:i:s', time() - 3600)]);
    if ((int)$st->fetchColumn() >= 8) $fail(429, t('طلبات كتير. جرّب كمان شوية.'));
    db()->prepare('INSERT INTO crm_form_log (workspace_id, ip) VALUES (?, ?)')->execute([$wid, $ip]);
    $utm = [];
    parse_str((string)parse_url($page, PHP_URL_QUERY), $q);
    foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $u) if (!empty($q[$u]) || !empty($in[$u])) $utm[] = $u . '=' . mb_substr((string)($in[$u] ?? $q[$u]), 0, 60);
    if (strpos($page, 'p=lead_form') !== false) $page = ''; // الفورم اتفتح لوحده: مانسجلش رابطه (فيه التوكن)
    $qb = ''; $qw = ''; $ans = [];
    foreach ($questions as $qi => $qq) {
        $t = $qq['t'] ?? 'select'; $raw = $in['q_' . $qi] ?? ''; $v = '';
        if ($t === 'multi') { $arr = array_values(array_intersect(array_map('strval', (array)$raw), $qq['o'])); $v = implode('، ', $arr); }
        elseif (in_array($t, ['choice', 'select'], true)) { $v = in_array((string)$raw, $qq['o'], true) ? (string)$raw : ''; }
        elseif ($t === 'bool') { $v = in_array((string)$raw, ['yes', 'no'], true) ? ((string)$raw === 'yes' ? t('نعم') : t('لا')) : ''; }
        elseif ($t === 'number') { $v = is_numeric($raw) ? (string)(0 + $raw) : ''; }
        elseif ($t === 'date') { $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$raw) ? (string)$raw : ''; }
        elseif ($t === 'email') { $v = filter_var(trim((string)$raw), FILTER_VALIDATE_EMAIL) ? trim((string)$raw) : ''; }
        elseif ($t === 'phone') { $pv = trim((string)$raw); $v = preg_match('/^\+?[\d\s()-]{6,20}$/', $pv) ? $pv : ''; if ($pv !== '' && $v === '') $fail(422, t('رقم الجوال غير صحيح: %s', $qq['q'])); if ($v !== '' && $phone === '') $phone = $v; }
        elseif ($t === 'name') { $v = mb_substr(trim((string)$raw), 0, 120); if ($v !== '' && $name === '') $name = $v; }
        elseif ($t === 'slot') { $v = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', (string)($in['slot'] ?? '')) ? (string)$in['slot'] : ''; }
        else { $v = mb_substr(trim((string)$raw), 0, $t === 'para' ? 2000 : 300); }
        if ($v !== '') $ans[] = $qq['q'] . ': ' . $v;
        elseif (!empty($qq['r']) && ($in['_mode'] ?? '') !== 'call' && !$isJson) $fail(422, t('أجب عن: %s', $qq['q']));
    }
    $slot = (string)($in['slot'] ?? '');
    if ($slot !== '' && (!$bk || !in_array($slot, array_merge(...array_values($slots) ?: [[]]), true))) $fail(409, t('الموعد ده اتحجز أو مش متاح. اختار موعدًا آخر.'));
    $isCall = ($in['_mode'] ?? '') === 'call';
    if ($isCall && $phone === '') $fail(422, t('اكتب رقمك.'));
    // بيانات التواصل تُؤخذ من أسئلة النموذج نفسها (لا خانات ثابتة)
    if ($F) foreach ($questions as $qi => $qq) { $v = trim((string)($in['q_' . $qi] ?? '')); if ($v === '' || is_array($in['q_' . $qi] ?? null)) continue; $qt = mb_strtolower((string)($qq['q'] ?? ''));
        if (($qq['t'] ?? '') === 'email' && $email === '' && filter_var($v, FILTER_VALIDATE_EMAIL)) $email = $v;
        elseif ($phone === '' && preg_match('/جوال|هاتف|موبايل|تليفون|واتس|رقم|phone|mobile|whatsapp/u', $qt) && preg_match('/^\+?[\d\s()-]{6,20}$/', $v)) $phone = $v;
        elseif ($name === '' && ($qq['t'] ?? '') === 'text' && preg_match('/اسم|name/u', $qt) && !preg_match('/شرك|company/u', $qt)) $name = mb_substr($v, 0, 120);
        elseif ($company === '' && ($qq['t'] ?? '') === 'text' && preg_match('/شرك|مؤسس|company/u', $qt)) $company = mb_substr($v, 0, 150); }
    $noLead = $F && (empty($F['lead']) || ($phone === '' && $email === ''));
    if ($noLead && $slot !== '') $fail(422, t('لحجز موعد يلزم سؤال عن رقم الجوال أو البريد في النموذج.'));
    if ($F) foreach ($questions as $qi => $qq) if (($qq['t'] ?? '') === 'email' && $email === '') { $ev = trim((string)($in['q_' . $qi] ?? '')); if (filter_var($ev, FILTER_VALIDATE_EMAIL)) $email = $ev; }
    $lead = $noLead ? ['id' => 0] : ai_as_workspace($wid, function () use ($name, $phone, $email, $company, $msg, $page, $utm, $qb, $qw, $isCall, $refLead, $ans, $slot, $bk, $wid, $fail, $F) {
        $bid = 0;
        if ($slot !== '') {
            $tz = new DateTimeZone($bk['tz']); $start = (new DateTime($slot, $tz))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
            try { db()->prepare('INSERT INTO crm_bookings (workspace_id, start_at, len) VALUES (?, ?, ?)')->execute([$wid, $start, max(15, min(240, (int)($bk['cfg']['len'] ?? 30)))]); $bid = (int)db()->lastInsertId(); }
            catch (PDOException $e) { $fail(409, t('الموعد ده اتحجز حالًا. اختار موعدًا آخر.')); }
        }
        $l = crm_lead_upsert(['public' => 1, 'source' => 'form', 'name' => $name !== '' ? $name : ($email ?: $phone), 'phone' => $phone, 'email' => $email, 'company' => $company, 'owner_id' => null]);
        if (!$l) return null;
        if ($page !== '' && empty($l['src_url'])) db()->prepare('UPDATE crm_leads SET src_url = ? WHERE id = ?')->execute([$page, (int)$l['id']]);
        $camp = ''; foreach ($utm as $u) if (strpos($u, 'utm_campaign=') === 0) $camp = preg_replace('/[^A-Za-z0-9]/', '', substr($u, 13));
        if ($camp !== '') db()->prepare('UPDATE crm_leads SET link_code = COALESCE(link_code, ?) WHERE id = ?')->execute([substr($camp, 0, 16), (int)$l['id']]);
        db()->prepare('UPDATE crm_leads SET next_at = COALESCE(next_at, NOW()), next_note = COALESCE(next_note, ?) WHERE id = ?')->execute([$isCall ? t('📞 طلب مكالمة، اتصل بيه دلوقتي') : t('ملا فورم الموقع، كلّمه'), (int)$l['id']]);
        if ($qb !== '' || $qw !== '') db()->prepare('UPDATE crm_leads SET q_budget = COALESCE(q_budget, ?), q_when = COALESCE(q_when, ?) WHERE id = ?')->execute([$qb ?: null, $qw ?: null, (int)$l['id']]);
        // الإحالة بتتحسب بس لعميل جديد فعلًا، والبرنامج شغال، والمُحيل لسه موجود (مش لكل إرسال ولا لعميل قديم)
        $rn = $refLead && $refLead !== (int)$l['id'] && empty($l['merged']) && !empty(cap_ref_cfg($wid)['on']) ? crm_lead($refLead) : null;
        if ($rn) { $ru = db()->prepare('UPDATE crm_leads SET referred_by = ? WHERE id = ? AND referred_by IS NULL'); $ru->execute([$refLead, (int)$l['id']]); if (!$ru->rowCount()) $rn = null; }
        if ($rn) { crm_act_add((int)$l['id'], 'note', '🤝 ' . t('جه بإحالة من %s', (string)($rn['name'] ?? '')));
            crm_act_add($refLead, 'note', '🤝 ' . t('جاب عميل جديد: %s', $name !== '' ? $name : $phone));
        }
        if ($ans) crm_act_add((int)$l['id'], 'note', '🎯 ' . (!empty($F["title"]) ? (string)$F["title"] : t('أسئلة التأهيل')) . "\n" . implode("\n", $ans));
        if ($bid) {
            $when = (new DateTime($slot, new DateTimeZone($bk['tz'])))->format('d/m h:i A'); $start = db()->query('SELECT start_at FROM crm_bookings WHERE id = ' . $bid)->fetchColumn();
            db()->prepare('UPDATE crm_bookings SET lead_id = ? WHERE id = ?')->execute([(int)$l['id'], $bid]);
            db()->prepare('UPDATE crm_leads SET next_note = ?, next_at = ? WHERE id = ?')->execute([mb_substr('🤝 ' . t('اجتماع محجوز %s', $when), 0, 255), $start, (int)$l['id']]);
            crm_act_add((int)$l['id'], 'meet', '📅 ' . t('حجز اجتماع: %s (%s دقيقة)', $when, $bk['cfg']['len']));
            if (empty($l['merged'])) db()->prepare("UPDATE crm_leads SET stage = IF(stage IN ('new','contacted'), 'qualified', stage) WHERE id = ?")->execute([(int)$l['id']]);
        }
        crm_act_add((int)$l['id'], 'note', trim('🌐 ' . t('فورم الموقع') . ($msg !== '' ? ': “' . $msg . '”' : '') . ($page !== '' ? "\n" . $page : '') . ($utm ? "\n" . implode(' · ', $utm) : '')));
        return $l;
    });
    if (!$lead) $fail(500, 'error');
    if ($F) { $resp = []; foreach ($questions as $qi => $qq) { foreach ($ans as $a) if (strpos($a, $qq['q'] . ': ') === 0) { $resp[$qq['q']] = mb_substr($a, mb_strlen($qq['q']) + 2); break; } }
        if ($contact !== 'off') { if ($name !== '') $resp[t('الاسم')] = $name; if ($phone !== '') $resp[t('الهاتف')] = $phone; if ($email !== '') $resp[t('البريد')] = $email; }
        if ($company !== '') $resp[t('الشركة')] = $company; if ($msg !== '') $resp[t('الرسالة')] = $msg; if ($slot !== '') $resp[t('الموعد')] = $slot;
        ai_as_workspace($wid, function () use ($wid, $F, $lead, $resp) { frm_add_response($wid, (string)$F['id'], (int)($lead['id'] ?? 0), $resp); }); }
    $thanks = trim((string)$cfg['thanks']) ?: t('شكرًا! هنكلمك قريب.');
    if ($isJson || !empty($in['_ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'message' => $thanks], JSON_UNESCAPED_UNICODE); exit; }
    $done = $thanks;
}
$lang = is_rtl() ? 'ar' : 'en';
?><!doctype html>
<html lang="<?= e($lang) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($cfg['title'] ?: t('تواصل معانا')) ?></title>
<style>
:root{--c:<?= e($color) ?>}*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:transparent;color:#081510}
form,.done{max-width:440px;margin:0 auto;padding:16px;display:grid;gap:10px}h2{margin:0 0 4px;font-size:18px}
input,textarea,select{width:100%;border:1px solid #CCD7D0;border-radius:10px;padding:10px 12px;font:inherit;font-size:15px;background:#fff}input:focus,textarea:focus{outline:2px solid var(--c);border-color:transparent}
button{border:0;border-radius:10px;padding:11px;font:inherit;font-weight:600;color:#fff;background:var(--c);cursor:pointer}button:disabled{opacity:.6}
.bk{display:grid;gap:8px;border:1px solid #DDE5E0;border-radius:12px;padding:12px}.bk b{font-size:14px}
.days{display:flex;gap:6px;overflow-x:auto;padding-bottom:2px}.day{flex:none;display:grid;gap:2px;justify-items:center;min-width:58px;padding:7px 8px;border:1px solid #DDE5E0;border-radius:10px;background:#fff;color:#081510;font-size:13px;font-weight:600}.day small{font-weight:400;color:#5C6862}.day.on{border-color:var(--c);background:var(--c);color:#fff}.day.on small{color:#fff}
.slots{display:grid;grid-template-columns:repeat(auto-fill,minmax(84px,1fr));gap:6px}.slots[hidden]{display:none}.slots label{border:1px solid #DDE5E0;border-radius:9px;padding:7px;text-align:center;font-size:13px;cursor:pointer;background:#fff}.slots input{display:none}.slots label:has(input:checked){background:var(--c);border-color:var(--c);color:#fff}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}.err{color:#b91c1c;font-size:13px;min-height:1em}.done{text-align:center;font-size:16px;padding:32px 16px}
.lfd{margin:-2px 0 6px;font-size:13px;opacity:.75;line-height:1.7}.lfq{display:flex;flex-direction:column;gap:6px;text-align:start}.lfq-l{font-weight:600;font-size:14px}.lfq-req{color:#dc2626}.lfq-h{font-size:12px;opacity:.7}.lfq-opts{display:flex;flex-direction:column;gap:6px}.lfq-row{flex-direction:row}.lfq-o{display:flex;align-items:center;gap:8px;border:1px solid #e3e8e5;border-radius:12px;padding:10px 12px;cursor:pointer;font-size:14px}.lfq-o input{width:auto!important;margin:0;accent-color:var(--c,#078A4C)}.lfq-o:has(input:checked){border-color:var(--c,#078A4C);background:color-mix(in srgb,var(--c,#078A4C) 8%,#fff)}.lfq-row .lfq-o{flex:1}
</style></head><body>
<?php if (!empty($done)): ?><div class="done">✓ <?= e($done) ?></div><?php elseif ($closed !== ''): ?><div class="done"><?= e($closed) ?></div><?php else: ?>
<form method="post" id="f">
  <?php if (trim((string)$cfg['title']) !== ''): ?><h2><?= e($cfg['title']) ?></h2><?php endif; ?><?php if (trim((string)($cfg['desc'] ?? '')) !== ''): ?><p class="lfd"><?= nl2br(e($cfg['desc'])) ?></p><?php endif; ?>
  <?php if ($refLead): $rc = cap_ref_cfg($wid); $rl = ai_as_workspace($wid, function () use ($refLead) { return crm_lead($refLead); }); if (!empty($rc['on']) && $rl): ?>
    <div style="margin:0 0 14px;padding:12px 14px;border-radius:14px;background:linear-gradient(120deg,<?= e($color) ?>1a,<?= e($color) ?>0d);border:1px solid <?= e($color) ?>40"><b style="display:block">🤝 <?= e(t('%s رشّحك لينا', preg_split('/\s+/u', trim((string)$rl['name']))[0] ?? '')) ?></b><?php if (trim((string)$rc['get']) !== ''): ?><span style="font-size:14px"><?= e(t('هدية ليك: %s', $rc['get'])) ?></span><?php endif; ?></div>
  <?php endif; endif; ?>
  <?php if ($contact !== 'off'): ?><input name="name" maxlength="255" placeholder="<?= e(t('الاسم')) ?>" autocomplete="name">
  <input name="phone" type="tel" maxlength="40" dir="ltr" placeholder="<?= e(t('رقم الموبايل / واتساب')) ?>" autocomplete="tel"><?php endif; ?>
  <?php if ($mode === 'call'): ?><input type="hidden" name="_mode" value="call"><?php else: ?>
  <?php if ($contact !== 'off'): ?><input name="email" type="email" maxlength="255" dir="ltr" placeholder="<?= e(t('الإيميل')) ?>" autocomplete="email"><?php endif; ?>
  <?php foreach ($questions as $qi => $qq): $t = $qq['t'] ?? 'select'; $rq = !empty($qq['r']) ? ' required' : ''; $nm = 'q_' . $qi; ?>
  <div class="lfq">
    <div class="lfq-l"><?= e($qq['q']) ?><?php if (!empty($qq['r'])): ?> <span class="lfq-req">*</span><?php endif; ?></div>
    <?php if (!empty($qq['h'])): ?><div class="lfq-h"><?= e($qq['h']) ?></div><?php endif; ?>
    <?php if ($t === 'select'): ?><select name="<?= $nm ?>"<?= $rq ?>><option value=""><?= e(t('اختر')) ?></option><?php foreach ($qq['o'] as $o): ?><option><?= e($o) ?></option><?php endforeach; ?></select>
    <?php elseif ($t === 'choice' || $t === 'multi'): ?><div class="lfq-opts"><?php foreach ($qq['o'] as $k => $o): ?><label class="lfq-o"><input type="<?= $t === 'multi' ? 'checkbox' : 'radio' ?>" name="<?= $nm . ($t === 'multi' ? '[]' : '') ?>" value="<?= e($o) ?>"<?= ($t === 'choice' && $k === 0) ? $rq : '' ?>><span><?= e($o) ?></span></label><?php endforeach; ?></div>
    <?php elseif ($t === 'bool'): ?><div class="lfq-opts lfq-row"><label class="lfq-o"><input type="radio" name="<?= $nm ?>" value="yes"<?= $rq ?>><span><?= e(t('نعم')) ?></span></label><label class="lfq-o"><input type="radio" name="<?= $nm ?>" value="no"><span><?= e(t('لا')) ?></span></label></div>
    <?php elseif ($t === 'slot'): ?><?php if ($bk && $slots): $btz = new DateTimeZone($bk['tz']); ?><div class="bk">
    <div class="days" id="days"><?php $i = 0; foreach ($slots as $d => $list): $dt = new DateTime($d, $btz); ?><button type="button" class="day<?= $i++ ? '' : ' on' ?>" data-d="<?= e($d) ?>"><?= e(fmt_date_loc($dt, 'D')) ?><small><?= e($dt->format('d/m')) ?></small></button><?php endforeach; ?></div>
    <?php $i = 0; foreach ($slots as $d => $list): ?><div class="slots" data-for="<?= e($d) ?>" <?= $i++ ? 'hidden' : '' ?>><?php foreach ($list as $k => $sl): ?><label><input type="radio" name="slot" value="<?= e($sl) ?>"<?= (!$k && !empty($qq['r'])) ? ' required' : '' ?>><span><?= e((new DateTime($sl, $btz))->format('h:i A')) ?></span></label><?php endforeach; ?></div><?php endforeach; ?>
    </div><?php else: ?><div class="lfq-h"><?= e(t('لا توجد مواعيد متاحة حاليًا.')) ?></div><?php endif; ?>
    <?php elseif ($t === 'para'): ?><textarea name="<?= $nm ?>" rows="3" maxlength="2000"<?= $rq ?>></textarea>
    <?php elseif ($t === 'phone'): ?><input name="<?= $nm ?>" type="tel" maxlength="20" dir="ltr" autocomplete="tel" inputmode="tel" placeholder="+966 5x xxx xxxx"<?= $rq ?>>
    <?php elseif ($t === 'name'): ?><input name="<?= $nm ?>" type="text" maxlength="120" dir="auto" autocomplete="name"<?= $rq ?>>
    <?php else: ?><input name="<?= $nm ?>" type="<?= $t === 'number' ? 'number' : ($t === 'date' ? 'date' : ($t === 'email' ? 'email' : 'text')) ?>" maxlength="300" dir="auto"<?= $rq ?>>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if (!empty($cfg['company'])): ?><input name="company" maxlength="255" placeholder="<?= e(t('الشركة (اختياري)')) ?>" autocomplete="organization"><?php endif; ?>
  <?php if (!empty($cfg['message'])): ?><textarea name="message" rows="3" maxlength="1500" placeholder="<?= e(t('محتاج إيه؟ (اختياري)')) ?>"></textarea><?php endif; ?>
  <?php endif; ?>
  <?php if (!$F && $bk && $slots): $btz = new DateTimeZone($bk['tz']); ?>
  <div class="bk"><b>📅 <?= e(t('احجز موعدًا (اختياري)')) ?></b>
    <div class="days" id="days"><?php $i = 0; foreach ($slots as $d => $list): $dt = new DateTime($d, $btz); ?><button type="button" class="day<?= $i++ ? '' : ' on' ?>" data-d="<?= e($d) ?>"><?= e(fmt_date_loc($dt, 'D')) ?><small><?= e($dt->format('d/m')) ?></small></button><?php endforeach; ?></div>
    <?php $i = 0; foreach ($slots as $d => $list): ?><div class="slots" data-for="<?= e($d) ?>" <?= $i++ ? 'hidden' : '' ?>><?php foreach ($list as $sl): ?><label><input type="radio" name="slot" value="<?= e($sl) ?>"><span><?= e((new DateTime($sl, $btz))->format('h:i A')) ?></span></label><?php endforeach; ?></div><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="hp" aria-hidden="true"><input name="website_url" tabindex="-1" autocomplete="off"></div>
  <input type="hidden" name="_page" id="pg">
  <button><?= $mode === 'call' ? '📞 ' . e(t('اتصلوا بيا')) : e(t('ابعت')) ?></button><div class="err" id="er"></div>
</form>
<script>
(function(){var f=document.getElementById('f'),pg=document.getElementById('pg');try{pg.value=/utm_campaign=/.test(location.search)?location.href:(document.referrer||location.href);}catch(e){}
var dy=document.getElementById('days');if(dy)dy.addEventListener('click',function(e){var d=e.target.closest('.day');if(!d)return;dy.querySelectorAll('.day').forEach(function(x){x.classList.toggle('on',x===d);});f.querySelectorAll('.slots').forEach(function(x){x.hidden=x.dataset.for!==d.dataset.d;});});
f.addEventListener('submit',function(e){e.preventDefault();var b=f.querySelector('button'),er=document.getElementById('er');er.textContent='';
if(<?= $contact === 'req' ? 'true' : 'false' ?>&&f.phone&&!f.phone.value.trim()&&(!f.email||!f.email.value.trim())){er.textContent=<?= json_encode(t('اكتب رقمك أو إيميلك.'), JSON_UNESCAPED_UNICODE) ?>;return;}
var fd=new FormData(f);fd.append('_ajax','1');b.disabled=true;
fetch(location.href,{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(r){if(!r.ok){b.disabled=false;er.textContent=r.error||'Error';return;}
f.outerHTML='<div class="done">✓ '+String(r.message).replace(/[<>&]/g,'')+'</div>';try{parent.postMessage({aipushLead:true},'*');}catch(e){}}).catch(function(){b.disabled=false;er.textContent='Error';});});})();
</script>
<?php endif; ?>
</body></html>
<?php exit;
