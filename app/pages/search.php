<?php
/** بحث سريع (Ctrl+K): العملاء بالاسم أو الرقم أو البريد أو الشركة أو الملاحظات. بحث نصي بلا ذكاء اصطناعي. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store'); // بيانات عملاء: لا تبقى في ذاكرة المتصفح
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!mb_check_encoding($q, 'UTF-8')) $q = '';
$q = mb_substr((string)preg_replace('/\s+/u', ' ', $q), 0, 80);
$out = ['leads' => []];
if (mb_strlen($q) >= 2 && module_enabled('crm') && can('crm.view')) {
    session_write_close(); // طلب مع كل حرف: لا يوقف بقية الصفحات
    try {
        $wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $mgr = can('crm.manage');
        $esc = function (string $s): string { return addcslashes($s, '\\%_'); };
        // حرف واحد بدل صور الهمزة والتاء المربوطة والياء: «احمد» تجد «أحمد» و«شركه» تجد «شركة»
        $like = '%' . str_replace(['أ', 'إ', 'آ', 'ا', 'ة', 'ه', 'ى', 'ي'], '_', $esc($q)) . '%'; if (preg_match('/^[%_]+$/', $like)) $like = '%' . $esc($q) . '%';
        $digits = (string)preg_replace('/\D/', '', strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        $digits = ltrim($digits, '0'); if (strlen($digits) < 4 || preg_match('/\p{L}/u', $q)) $digits = '';
        $own = $mgr ? '' : ' AND (l.owner_id = ? OR l.owner_id IS NULL)'; $oa = $mgr ? [] : [$uid];
        $cols = 'l.id, l.name, l.company, l.phone, l.email, l.stage';
        $args = array_merge([$wid, $like, $like, $like], $digits !== '' ? ['%' . $digits . '%'] : [], $oa, [$esc($q) . '%']);
        // الرقم محفوظ بمسافات أو شرطات أحيانًا: نقارن الأرقام وحدها
        $st = db()->prepare("SELECT $cols FROM crm_leads l WHERE l.workspace_id = ? AND (l.name LIKE ? OR l.company LIKE ? OR l.email LIKE ?" . ($digits !== '' ? " OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(l.phone, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '') LIKE ?" : '') . ")$own ORDER BY (l.name LIKE ?) DESC, l.id DESC LIMIT 8");
        $st->execute($args); $rows = $st->fetchAll(); $seen = array_flip(array_column($rows, 'id'));
        if (mb_strlen($q) >= 3 && count($rows) < 8) foreach ([ // نص الملاحظات والسجل أبطأ: عند الحاجة فقط
            "SELECT $cols, l.note hit FROM crm_leads l WHERE l.workspace_id = ? AND l.note LIKE ?$own ORDER BY l.id DESC LIMIT 8",
            "SELECT $cols, a.body hit FROM crm_acts a JOIN crm_leads l ON l.id = a.lead_id AND l.workspace_id = a.workspace_id WHERE a.workspace_id = ? AND a.body LIKE ?$own ORDER BY a.id DESC LIMIT 20",
        ] as $sql) {
            $s2 = db()->prepare($sql); $s2->execute(array_merge([$wid, $like], $oa));
            foreach ($s2->fetchAll() as $r) { if (count($rows) >= 12) break 2; if (isset($seen[$r['id']])) continue; $seen[$r['id']] = 1; $rows[] = $r; }
        }
        $stg = crm_stages();
        foreach ($rows as $r) {
            $hit = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($r['hit'] ?? ''))));
            if ($hit !== '') { $pos = max(0, (int)mb_stripos($hit, $q) - 25); $sub = '«' . ($pos ? '…' : '') . mb_substr($hit, $pos, 70) . (mb_strlen($hit) > $pos + 70 ? '…' : '') . '»'; }
            else $sub = implode(' · ', array_filter([(string)$r['company'], (string)($stg[$r['stage']] ?? ''), (string)($r['phone'] ?: $r['email'])], 'strlen'));
            $out['leads'][] = ['id' => (int)$r['id'], 'name' => trim((string)$r['name']) !== '' ? $r['name'] : ((string)$r['company'] ?: t('بلا اسم')), 'sub' => $sub];
        }
    } catch (Throwable $e) { error_log('search: ' . $e->getMessage()); http_response_code(500); $out = ['leads' => [], 'error' => t('تعذر البحث في العملاء. حاول مرة أخرى.')]; }
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
exit;
