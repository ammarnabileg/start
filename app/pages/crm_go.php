<?php
/* رابط متتبع: بيسجّل إن العميل فتحه، وبيحوّله لموقعك ومعاه ?ap= عشان كود الموقع يتابع باقي الصفحات */
$wid = (int)($_GET['w'] ?? 0); $k = (string)($_GET['k'] ?? ''); $u = (string)($_GET['u'] ?? '');
if (!preg_match('~^https?://~i', $u)) { http_response_code(400); exit('bad link'); }
if ($wid && function_exists('ws_closed') && ws_closed($wid)) { http_response_code(410); exit('link expired'); }
$lead = $wid && hash_equals(crm_url_sig($wid, $u), (string)($_GET['s'] ?? '')) ? crm_lead_from_token($wid, $k) : 0; // الرابط لازم يكون نفس اللي اتبعت
if (!$lead) { http_response_code(404); exit('link expired'); } // مايبقاش محوّل مفتوح لأي موقع
if ($lead) {
    $st = db()->prepare('SELECT id FROM crm_leads WHERE id = ? AND workspace_id = ?'); $st->execute([$lead, $wid]);
    if ($st->fetchColumn()) {
        $first = !(int)db()->query('SELECT COUNT(*) FROM crm_visits WHERE lead_id = ' . (int)$lead)->fetchColumn();
        crm_track_visit($wid, $lead, $u);
        if ($first) ai_as_workspace($wid, function () use ($lead, $u) { crm_act_add($lead, 'note', note_list(['🔗 ', note('فتح الرابط اللي بعتهوله'), "\n" . $u], '')); });
        $u .= (strpos($u, '?') === false ? '?' : '&') . 'ap=' . rawurlencode($k);
    }
}
header('Location: ' . $u, true, 302); exit;
