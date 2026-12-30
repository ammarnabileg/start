<?php
/* تتبع إيميلات الـ CRM (عام): o=1 → بكسل الفتح، u=… → تسجيل الضغطة وتحويل للرابط الأصلي */
$k = preg_replace('/[^0-9a-f]/', '', (string)($_GET['k'] ?? ''));
$st = strlen($k) === 32 ? db()->prepare('SELECT * FROM crm_mails WHERE token = ?') : null;
$m = null; if ($st) { $st->execute([$k]); $m = $st->fetch(); }
$u = (string)($_GET['u'] ?? '');
// صفحات إلغاء الاشتراك يفتحها العميل لا عضو الشركة: بلغة الشركة التي راسلته، وإن لم تُعرف فبلغة متصفحه
if (!empty($_GET['x']) && !isset($_COOKIE['lang'])) { $wl = $m ? (string)setting('ws_lang_' . (int)$m['workspace_id'], '') : (stripos((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 'ar') === 0 ? 'ar' : ''); if ($wl !== '') $_COOKIE['lang'] = $wl === 'en' ? 'en' : 'ar'; }
$page = function (int $code, string $h, string $body, string $icon = '') {
    http_response_code($code); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    exit('<!doctype html><html lang="' . lang() . '" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta name="color-scheme" content="light dark"><title>' . e($h) . '</title><style>'
        . ':root{--bg:#F0F4F1;--card:#fff;--line:#DDE5E0;--ink:#081510;--mut:#424E48;--btn:#081510;--on:#fff}@media(prefers-color-scheme:dark){:root{--bg:#0B120F;--card:#141D19;--line:#2A3630;--ink:#F1F5F3;--mut:#B4C0BA;--btn:#F1F5F3;--on:#081510}}'
        . '*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:16px;background:var(--bg);color:var(--ink);font:16px/1.7 system-ui,Tahoma,sans-serif}main{width:100%;max-width:440px;background:var(--card);border:1px solid var(--line);border-radius:16px;padding:32px 24px;text-align:center}h1{margin:0 0 8px;font-size:22px;line-height:1.4}p{margin:0;color:var(--mut);overflow-wrap:anywhere}svg{display:block;margin:0 auto 12px}form{margin-top:24px}button{min-height:44px;padding:10px 20px;border:0;border-radius:10px;background:var(--btn);color:var(--on);font:inherit;font-weight:600;cursor:pointer}button:focus-visible{outline:3px solid #0A9A56;outline-offset:3px}'
        . '</style></head><body><main>' . $icon . '<h1>' . e($h) . '</h1>' . $body . '</main></body></html>');
};
$dead = '<p>' . e(t('الرابط ده مش صالح. رد على الإيميل واطلب إلغاء الاشتراك.')) . '</p>';
if ($m && function_exists('ws_closed') && ws_closed((int)$m['workspace_id'])) { if (!empty($_GET['x'])) $page(410, t('رابط غير صالح'), $dead); if (!empty($_GET['o'])) { http_response_code(410); exit; } $m = null; } // الشركة اتحذفت: مانكتبش حاجة
// #73 إلغاء الاشتراك
if (!empty($_GET['x']) && $_SERVER['REQUEST_METHOD'] !== 'POST' && $m) { // خطوة تأكيد: برامج فحص الإيميل بتفتح كل الروابط لوحدها
    $yes = 'index.php?' . http_build_query(['p' => 'crm_t', 'k' => $k, 'x' => 1, 'y' => 1]);
    $w = db()->prepare('SELECT name FROM workspaces WHERE id = ?'); $w->execute([(int)$m['workspace_id']]); $co = trim((string)$w->fetchColumn());
    $page(200, t('إلغاء الاشتراك في الرسائل'), '<p>' . ($co !== '' ? '<bdi>' . e($co) . '</bdi><br>' : '') . e(t('هل تريد إلغاء الاشتراك في رسائلنا؟')) . '</p><form method="post" action="' . e($yes) . '"><button type="submit">' . e(t('نعم، ألغِ الاشتراك')) . '</button></form>');
}
if (!empty($_GET['x']) && !$m) $page(404, t('رابط غير صالح'), $dead);
if (!empty($_GET['x'])) {
    if ($m) ai_as_workspace((int)$m['workspace_id'], function () use ($m) {
        $uq = db()->prepare('UPDATE crm_leads SET unsub = 1 WHERE id = ? AND workspace_id = ? AND unsub = 0'); $uq->execute([(int)$m['lead_id'], (int)$m['workspace_id']]);
        if ($uq->rowCount()) crm_act_add((int)$m['lead_id'], 'note', note_list(['🚫 ', note('لغى الاشتراك في الإيميلات')], ''));
    });
    $page(200, t('أُلغي اشتراكك'), '<p>' . e(t('لن تصلك منا رسائل بريدية بعد الآن.')) . '</p>', '<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#0A9A56" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12.5l2.7 2.7L16 9.8"/></svg>');
}
if ($u !== '') {
    if (!preg_match('~^https?://~i', $u)) { http_response_code(400); exit('bad link'); }
    if (!$m) { http_response_code(404); exit('link expired'); }
    if (!hash_equals(crm_url_sig((int)$m['workspace_id'], $u), (string)($_GET['s'] ?? ''))) { http_response_code(404); exit('link expired'); } // الرابط لازم يكون نفس اللي في الإيميل // من غير إيميل حقيقي: مانحوّلش لأي موقع (محوّل مفتوح)
    if ($m) {
        $fc = db()->prepare('UPDATE crm_mails SET clicked_at = NOW() WHERE id = ? AND clicked_at IS NULL'); $fc->execute([(int)$m['id']]); $first = $fc->rowCount() === 1; // أول ضغطة: مرة واحدة حتى لو الفاحص فتح كل الروابط مرة واحدة
        db()->prepare('UPDATE crm_mails SET clicks = clicks + 1, opens = GREATEST(opens, 1), opened_at = COALESCE(opened_at, NOW()) WHERE id = ?')->execute([(int)$m['id']]);
        if ($first) ai_as_workspace((int)$m['workspace_id'], function () use ($m, $u) {
            crm_act_add((int)$m['lead_id'], 'note', note_list(['🔗 ', note('ضغط على رابط في الإيميل "%s"', note_raw((string)$m['subject'])), "\n" . mb_substr($u, 0, 300)], ''));
            db()->prepare('UPDATE crm_leads SET next_at = COALESCE(next_at, NOW()), next_note = COALESCE(next_note, ?) WHERE id = ?')->execute([note('ضغط على رابط في إيميلك، كلّمه دلوقتي'), (int)$m['lead_id']]);
        });
    }
    header('Location: ' . $u, true, 302); exit;
}
if ($m) db()->prepare('UPDATE crm_mails SET opens = opens + 1, opened_at = COALESCE(opened_at, NOW()) WHERE id = ?')->execute([(int)$m['id']]);
header('Content-Type: image/gif'); header('Cache-Control: no-store, max-age=0');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
exit;
