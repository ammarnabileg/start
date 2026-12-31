<?php
/* Apollo بيبعت أرقام التليفون هنا بعد الكشف (ممكن ياخد دقايق). الحماية: توكن سري لكل شركة في الرابط. */
header('Content-Type: application/json; charset=utf-8');
$deny = function (int $code, string $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $deny(405, 'POST only');
$wid = (int)($_GET['w'] ?? 0);
if (ws_closed($wid)) { http_response_code(200); exit('closed'); } // الشركة اتحذفت: مانشتغلش (والخدمة ماتعيدش المحاولة)
$tok = (string)($_GET['t'] ?? '');
$st = db()->prepare('SELECT hook_token FROM crm_prefs WHERE workspace_id = ?');
$st->execute([$wid]);
$real = (string)$st->fetchColumn();
if ($real === '' || $tok === '' || !hash_equals($real, $tok)) $deny(403, 'bad token');
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 512 * 1024) $deny(413, 'too large');
$j = json_decode($raw, true);
if (!is_array($j)) $deny(400, 'bad json');

// شكل الرد مش ثابت: بندور على أي شخص فيه id و phone_numbers
$people = [];
$walk = function ($n) use (&$walk, &$people) {
    if (!is_array($n)) return;
    if (isset($n['id']) && (is_string($n['id']) || is_int($n['id'])) && isset($n['phone_numbers'])) { $n['id'] = (string)$n['id']; $people[] = $n; return; }
    foreach ($n as $v) $walk($v);
};
$walk($j);
$n = 0;
/** إعادة تسليم الإشعار نفسه لا تكرر ملاحظة «مكرر» */
function crm_hook_noted(int $wid, int $lead, int $dup): bool { $q = db()->prepare("SELECT 1 FROM crm_acts WHERE workspace_id = ? AND lead_id = ? AND kind = 'note' AND (body LIKE ? OR body LIKE ?) LIMIT 1"); $q->execute([$wid, $lead, '%(#' . $dup . ')%', '{"t":"رقم الهاتف %,' . $dup . ']}']); return (bool)$q->fetchColumn(); }
foreach ($people as $p) {
    try { $phone = (string)crm_intl_phone(crm_pick_phone($p), ws_country($wid)); } catch (Throwable $e) { $phone = ''; }
    $dg = strlen((string)preg_replace('/\D/', '', $phone)); if ($dg < 7 || $dg > 15) $phone = ''; // رقم غير صالح: يُعامل كأنه لم يصل، ولا يوقف بقية الدفعة
    if ($phone) { try { $dq = db()->prepare('SELECT d.id, d.name, l.id AS me FROM crm_leads d JOIN crm_leads l ON l.workspace_id = d.workspace_id AND l.ext_id = ? WHERE d.workspace_id = ? AND d.phone = ? AND d.id <> l.id LIMIT 1'); $dq->execute([mb_substr($p['id'], 0, 64), $wid, $phone]); if (($dup = $dq->fetch()) && !crm_hook_noted($wid, (int)$dup['me'], (int)$dup['id'])) { db()->prepare('INSERT INTO crm_acts (workspace_id, lead_id, kind, body) VALUES (?, ?, \'note\', ?)')->execute([$wid, (int)$dup['me'], note('رقم الهاتف %s مسجّل أيضًا لدى العميل «%s» (#%s). قد يكون مكررًا، راجعه وادمجه.', $phone, note_raw((string)$dup['name']), (int)$dup['id'])]); } } catch (Throwable $e) {} }
    $q = db()->prepare('UPDATE crm_leads SET phone = COALESCE(phone, ?), phone_pending = 0 WHERE workspace_id = ? AND ext_id = ?');
    $q->execute([$phone ?: null, $wid, mb_substr($p['id'], 0, 64)]);
    $hit = $q->rowCount();
    if ($phone) { $nq = db()->prepare('SELECT id, phone, phones FROM crm_leads WHERE workspace_id = ? AND ext_id = ?'); $nq->execute([$wid, mb_substr($p['id'], 0, 64)]); // رقم مصحح وصل بعد الأول: يُضاف إلى أرقام العميل ولا يستبدل ما اعتمده الفريق
        foreach ($nq->fetchAll() as $nl) { $ps = array_values(array_filter((array)json_decode((string)$nl['phones'], true), 'is_string')); if ((string)$nl['phone'] === $phone || in_array($phone, $ps, true) || count($ps) >= 10) continue;
            $ps[] = $phone; db()->prepare('UPDATE crm_leads SET phones = ? WHERE id = ? AND workspace_id = ?')->execute([json_encode($ps, JSON_UNESCAPED_UNICODE), (int)$nl['id'], $wid]); } }
    if (!$hit && $phone) { // العميل اتسجّل بمعرّف تاني (إيميل/مصدر تاني): نلاقيه من سجل الكشف المعلّق
        $map = json_decode((string)setting('crm_pend_' . $wid, ''), true); $lid = is_array($map) ? (int)($map[(string)$p['id']] ?? 0) : 0;
        if ($lid) { $u = db()->prepare('UPDATE crm_leads SET phone = COALESCE(phone, ?), phone_pending = 0 WHERE workspace_id = ? AND id = ?'); $u->execute([$phone, $wid, $lid]); $hit = $u->rowCount(); }
    }
    if (!$phone) { $z = db()->prepare('UPDATE crm_leads SET phone_pending = 0 WHERE workspace_id = ? AND ext_id = ?'); $z->execute([$wid, mb_substr($p['id'], 0, 64)]); } // Apollo مالقاش رقم: نوقف "جاري"
    if (!$phone) { $hk0 = crm_hold_key((string)$p['id'], $wid); $h0 = json_decode((string)setting($hk0, ''), true); // كشف من واتساب ولم يُعثر على رقم: نخبر المستخدم بدل الانتظار
        if ($h0 && !empty($h0['pending'])) { $h0['pending'] = 0; save_setting($hk0, json_encode($h0, JSON_UNESCAPED_UNICODE));
            if (!empty($h0['wa']) && !empty($h0['sent']) && function_exists('wa_agent_send')) { try { wa_agent_send($h0['wa'], '📱 لم نعثر على رقم جوال لـ *' . ($h0['name'] ?: '-') . '*.'); } catch (Throwable $e) {} } } }
    if ($phone) save_setting('crm_ph_' . $wid . '_' . mb_substr($p['id'], 0, 64), $phone); // يُقرأ لاحقًا إن وصل الرقم قبل حفظ الشخص
    if ($phone) { try { $vu = db()->prepare('UPDATE vendor_contacts SET phone = COALESCE(phone, ?) WHERE workspace_id = ? AND ext_id = ?'); $vu->execute([$phone, $wid, mb_substr($p['id'], 0, 64)]); $hit = max($hit, $vu->rowCount()); } catch (Throwable $e) {} } // أشخاص الموردين
    if ($phone) { $hk = crm_hold_key((string)$p['id'], $wid); $h = json_decode((string)setting($hk, ''), true); // كشف دون إضافة (من واتساب)
        if ($h) { $again = ($h['phone'] ?? '') === $phone && empty($h['pending']); $h['phone'] = $phone; $h['pending'] = 0; save_setting($hk, json_encode($h, JSON_UNESCAPED_UNICODE)); $hit = max($hit, 1);
            if (!$again && !empty($h['wa']) && !empty($h['sent']) && function_exists('wa_agent_send')) { try { wa_agent_send($h['wa'], '📱 وصل رقم *' . ($h['name'] ?: '-') . "*:\n" . $phone); } catch (Throwable $e) {} } } }
    $n += $hit;
}
try { $row = ['at' => gmdate('c'), 'people' => count($people), 'phones' => count(array_filter(array_map('crm_pick_phone', $people))), 'updated' => $n, 'bytes' => strlen($raw)]; setting_json_edit('crm_hook_log_' . $wid, function (array $lg) use ($row) { array_unshift($lg, $row); return array_slice($lg, 0, 30); }); } catch (Throwable $e) {}
echo json_encode(['ok' => true, 'updated' => $n]);
exit;
