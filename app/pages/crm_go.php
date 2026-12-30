<?php
/* رابط متتبع: بيسجّل إن العميل فتحه، وبيحوّله لموقعك ومعاه ?ap= عشان كود الموقع يتابع باقي الصفحات */
$wid = (int)($_GET['w'] ?? 0); $k = (string)($_GET['k'] ?? ''); $u = (string)($_GET['u'] ?? '');
if (!preg_match('~^https?://~i', $u)) lv_dead(400);
if ($wid && function_exists('ws_closed') && ws_closed($wid)) lv_dead(410, $wid);
$lead = $wid && hash_equals(crm_url_sig($wid, $u), (string)($_GET['s'] ?? '')) ? crm_lead_from_token($wid, $k) : 0; // الرابط لازم يكون نفس اللي اتبعت
if (!$lead) lv_dead(404); // مايبقاش محوّل مفتوح لأي موقع
if ($lead && lv_real($wid)) {
    $st = db()->prepare('SELECT id FROM crm_leads WHERE id = ? AND workspace_id = ?'); $st->execute([$lead, $wid]);
    if ($st->fetchColumn()) {
        $lk = ai_lock('crm_go_' . $lead, $wid, 3); // نقرتان معًا لا تكتبان ملاحظتين
        $fs = db()->prepare('SELECT 1 FROM crm_visits WHERE workspace_id = ? AND lead_id = ? LIMIT 1'); $fs->execute([$wid, $lead]); $first = !$fs->fetchColumn();
        crm_track_visit($wid, $lead, $u); if ($lk) ai_unlock('crm_go_' . $lead, $wid);
        if ($first) ai_as_workspace($wid, function () use ($lead, $u) { crm_act_add($lead, 'note', note_list(['🔗 ', note('فتح الرابط اللي بعتهوله'), "\n" . $u], '')); });
        $u .= (strpos($u, '?') === false ? '?' : '&') . 'ap=' . rawurlencode($k);
    }
}
header('Location: ' . $u, true, 302); exit;
