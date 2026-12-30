<?php
/** المساعد داخل الموقع: ما يحذف أو ينشر أو يرسل أو يصرف لا يُنفّذ بقرار النموذج، بل ببطاقة يضغطها المستخدم */
function cpok_db(): void
{
    if (setting('copilot_acts_v1', '') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS copilot_acts (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, conv_id INT UNSIGNED NOT NULL DEFAULT 0, msg_id INT UNSIGNED NOT NULL DEFAULT 0, tool VARCHAR(60) NOT NULL, args MEDIUMTEXT NOT NULL, card MEDIUMTEXT NOT NULL, status VARCHAR(8) NOT NULL DEFAULT 'wait', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX c (conv_id, msg_id)) DEFAULT CHARSET=utf8mb4");
    save_setting('copilot_acts_v1', '1');
}
/** اسم العملية إن كانت تحتاج ضغطة المستخدم، وإلا null */
function cpok_label(string $tool, array $a): ?string
{
    switch ($tool) {
        case 'delete_post': return t('حذف منشور نهائيًا');
        case 'delete_content_plan': return t('حذف خطة محتوى نهائيًا');
        case 'delete_vendor': return empty($a['contact_id']) ? t('حذف مورد مع كل أشخاصه') : t('حذف شخص من مورد');
        case 'delete_automation': return t('حذف قاعدة رد تلقائي');
        case 'delete_form': return t('حذف نموذج');
        case 'crm_delete_lead': return t('حذف عميل نهائيًا');
        case 'remove_target_company': return t('إزالة شركة من الشركات المستهدفة');
        case 'remove_competitor': return t('إزالة منافس من المتابعة');
        case 'manage_design': return ($a['action'] ?? '') === 'delete' ? t('حذف تصميم') : null;
        case 'launch_ad_campaign': case 'auto_launch_ad_campaign': return t('إطلاق حملة إعلانية بصرف حقيقي');
        case 'schedule_post': case 'publish_content_bank_item':
            return ($a['when'] ?? '') === 'now' ? t('نشر الآن على حساباتك') : t('جدولة منشور على حساباتك');
        case 'update_post': return t('تعديل منشور لم يُنشر');
        case 'schedule_content_bank': return t('جدولة مجموعة من مخزون المحتوى');
        case 'reply_message': return t('إرسال رد إلى عميل');
        case 'reply_comment': return t('نشر رد علني على تعليق');
        case 'update_settings': return t('تغيير إعدادات الشركة');
        case 'toggle_automation': return empty($a['enabled']) ? t('إيقاف قاعدة رد تلقائي') : t('تشغيل قاعدة رد تلقائي');
        case 'create_content_plan': return t('إنشاء خطة محتوى من رصيد الذكاء الاصطناعي');
        case 'generate_plan_media': return t('توليد وسائط خطة من رصيد الذكاء الاصطناعي');
        case 'linkedin_lookup': return empty($a['peek']) ? t('كشف بيانات شخص من رصيد الكشف') : null;
        case 'run_task': return t('تشغيل مهمة متعددة الخطوات');
        case 'plan_task': return empty($a['run']) ? null : t('تخطيط مهمة وتشغيلها');
    }
    // أداة حذف أو نشر أضيفت لاحقًا ولم تُسمَّ هنا: تُطلب الموافقة أيضًا
    return preg_match('/(^|_)(delete|remove|launch|publish|send|reply|purge|clear)(_|$)/', $tool) ? t('تنفيذ عملية: %s', $tool) : null;
}
/** ما سيحدث بالضبط من بيانات المنصة نفسها، لا من وصف النموذج: [[العنوان، القيمة]…] */
function cpok_rows(string $tool, array $a): array
{
    $wid = (int)ws('id'); $r = []; $tid = (int)($a['task_id'] ?? 0);
    $one = function (string $sql, $id) use ($wid) { try { $q = db()->prepare($sql); $q->execute([$id, $wid]); return trim((string)$q->fetchColumn()); } catch (Throwable $e) { return ''; } };
    $sql = ['crm_delete_lead' => ["SELECT CONCAT_WS(' · ', NULLIF(name, ''), NULLIF(company, '')) FROM crm_leads WHERE id = ? AND workspace_id = ?", 'lead_id'], 'delete_vendor' => ['SELECT name FROM vendors WHERE id = ? AND workspace_id = ?', 'vendor_id'],
        'remove_target_company' => ['SELECT name FROM crm_companies WHERE id = ? AND workspace_id = ?', 'id'], 'remove_competitor' => ['SELECT name FROM competitors WHERE id = ? AND workspace_id = ?', 'id'],
        'manage_design' => ['SELECT name FROM designs WHERE id = ? AND workspace_id = ?', 'id'], 'launch_ad_campaign' => ['SELECT name FROM ad_builds WHERE id = ? AND workspace_id = ?', 'campaign_id'], 'auto_launch_ad_campaign' => ['SELECT name FROM ad_builds WHERE id = ? AND workspace_id = ?', 'campaign_id'],
        'delete_content_plan' => ["SELECT COALESCE(NULLIF(name, ''), goal) FROM cp_plans WHERE id = ? AND workspace_id = ?", 'plan_id'], 'generate_plan_media' => ["SELECT COALESCE(NULLIF(name, ''), goal) FROM cp_plans WHERE id = ? AND workspace_id = ?", 'plan_id'], 'run_task' => ['SELECT goal FROM agent_tasks WHERE id = ? AND workspace_id = ?', 'task_id'],
        'publish_content_bank_item' => ["SELECT COALESCE(NULLIF(linkedin, ''), topic) FROM cp_items WHERE id = ? AND workspace_id = ?", 'item_id']];
    if (isset($sql[$tool])) { $k = $sql[$tool][1]; $v = $one($sql[$tool][0], (int)($a[$k] ?? 0)); $r[] = [t('العنصر'), $v !== '' ? mb_substr($v, 0, 400) : '#' . (int)($a[$k] ?? 0)]; unset($a[$k]); }
    if ($tool === 'delete_vendor' && !empty($a['contact_id'])) { $v = $one('SELECT c.name FROM vendor_contacts c JOIN vendors v ON v.id = c.vendor_id WHERE c.id = ? AND v.workspace_id = ?', (int)$a['contact_id']); $r[] = [t('الشخص'), $v !== '' ? $v : '#' . (int)$a['contact_id']]; unset($a['contact_id']); }
    if ($tool === 'delete_form' && function_exists('frm_get') && ($f = frm_get($wid, (string)($a['form_id'] ?? '')))) { $r[] = [t('العنصر'), (string)($f['title'] ?? '')]; unset($a['form_id']); }
    if (in_array($tool, ['delete_automation', 'toggle_automation'], true) && function_exists('acr_all')) foreach (acr_all($wid) as $x) if (($x['id'] ?? '') === (string)($a['id'] ?? '')) { $r[] = [t('العنصر'), (string)($x['name'] ?? $x['id'])]; unset($a['id']); }
    if ($tool === 'run_task') { try { $q = db()->prepare('SELECT s.action, s.args FROM agent_task_steps s JOIN agent_tasks k ON k.id = s.task_id WHERE k.id = ? AND k.workspace_id = ? ORDER BY s.seq'); $q->execute([$tid, $wid]);
        foreach ($q->fetchAll() as $i => $s) { $sa = (array)json_decode((string)$s['args'], true); $r[] = [t('الخطوة %s', $i + 1), (cpok_label($s['action'], $sa) ?? $s['action']) . ' ' . mb_substr(json_encode($sa, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 600)]; } } catch (Throwable $e) {} }
    if (!empty($a['account_ids']) || !empty($a['account_id'])) { $ids = array_map('strval', array_filter((array)($a['account_ids'] ?? $a['account_id']), 'is_scalar')); $nm = [];
        try { $z = zernio_or_null($e); if ($z) foreach ($z->accounts(zernio_profile()) as $x) $nm[(string)($x['_id'] ?? '')] = trim(platform_label((string)($x['platform'] ?? '')) . ' ' . ($x['displayName'] ?? $x['username'] ?? '')); } catch (Throwable $e) {}
        $r[] = [t('الحسابات'), implode('، ', array_map(function ($i) use ($nm) { return $nm[$i] ?? $i; }, $ids))]; unset($a['account_ids'], $a['account_id']); }
    $lb = ['text' => t('النص'), 'when' => t('الموعد'), 'time' => t('الوقت'), 'media_ids' => t('المرفقات'), 'max_daily_budget' => t('أقصى ميزانية يومية'), 'currency' => t('العملة'), 'url' => t('الرابط'), 'goal' => t('الهدف'), 'count' => t('العدد'), 'limit' => t('العدد'), 'per_day' => t('في اليوم'), 'start_date' => t('يبدأ في'), 'name' => t('الاسم'), 'country' => t('الدولة'), 'timezone' => t('المنطقة الزمنية'), 'language' => t('اللغة'), 'enable' => t('أقسام تُشغّل'), 'disable' => t('أقسام تُوقف'), 'post_id' => t('المنشور'), 'conversation_id' => t('المحادثة'), 'comment_id' => t('التعليق'), 'media' => t('المرفقات')];
    $wh = ['now' => t('الآن'), 'queue' => t('أقرب موعد في الطابور'), 'schedule' => t('موعد محدد')];
    foreach ($a as $k => $v) { if ($v === null || $v === '' || $v === [] || in_array($k, ['action', 'enabled', 'run', 'task_id'], true)) continue; $s = is_scalar($v) ? (is_bool($v) ? ($v ? t('نعم') : t('لا')) : (string)$v) : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); if ($k === 'when') $s = $wh[$s] ?? $s; $r[] = [$lb[$k] ?? (string)$k, mb_substr($s, 0, 3000)]; }
    return $r;
}
/** يحفظ العملية بانتظار الضغطة ويرجع بطاقتها */
function cpok_hold(int $uid, string $tool, array $args): array
{
    cpok_db(); $wid = (int)ws('id'); $card = ['label' => cpok_label($tool, $args), 'rows' => cpok_rows($tool, $args), 'red' => (bool)preg_match('/delete|remove|launch/', $tool . ' ' . (string)($args['action'] ?? ''))];
    db()->prepare('DELETE FROM copilot_acts WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)')->execute();
    db()->prepare('INSERT INTO copilot_acts (workspace_id, user_id, tool, args, card) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $uid, mb_substr($tool, 0, 60), json_encode($args, JSON_UNESCAPED_UNICODE), json_encode($card, JSON_UNESCAPED_UNICODE)]);
    return ['id' => (int)db()->lastInsertId()] + $card;
}
/** ينفّذ عملية ضغط المستخدم «نفّذ» عليها: مرة واحدة، خلال 30 دقيقة، وبصلاحياته لحظة الضغط */
function cpok_run(int $uid, int $id, bool $yes, ?callable $exec = null): array
{
    cpok_db(); $wid = (int)ws('id');
    $q = db()->prepare("UPDATE copilot_acts SET status = ? WHERE id = ? AND workspace_id = ? AND user_id = ? AND status = 'wait' AND created_at > DATE_SUB(NOW(), INTERVAL 30 MINUTE)"); $q->execute([$yes ? 'run' : 'no', $id, $wid, $uid]);
    if (!$q->rowCount()) return ['error' => t('انتهت صلاحية هذه الخطوة أو نُفّذت من قبل. اطلبها من المساعد مرة أخرى.')];
    $q = db()->prepare('SELECT * FROM copilot_acts WHERE id = ?'); $q->execute([$id]); $r = $q->fetch(); $label = (string)(json_decode($r['card'], true)['label'] ?? $r['tool']);
    if (!$yes) return ['text' => t('أُلغيت: %s', $label), 'conv' => (int)$r['conv_id']];
    try {
        $res = $exec ? $exec((string)$r['tool'], (array)json_decode($r['args'], true)) : mcp_as_actor(array_values(array_filter(all_permissions(), 'can')), function () use ($r) { return copilot_tool_ok($r['tool']) ? mcp_call($r['tool'], (array)json_decode($r['args'], true), copilot_scope(), 0) : ['content' => [['text' => t('لم تعد لديك صلاحية لهذه العملية.')]], 'isError' => true]; });
    } catch (Throwable $e) { error_log('copilot_act ' . $r['tool'] . ': ' . $e->getMessage()); $res = ['content' => [['text' => t('تعذّر تنفيذ الطلب الآن. حاول مرة أخرى.')]], 'isError' => true]; }
    $bad = !empty($res['isError']); db()->prepare('UPDATE copilot_acts SET status = ? WHERE id = ?')->execute([$bad ? 'fail' : 'done', $id]);
    $x = trim((string)($res['content'][0]['text'] ?? '')); $x = $x !== '' && $x[0] !== '{' && $x[0] !== '[' ? mb_substr($x, 0, 1500) : '';
    return ['text' => ($bad ? t('لم تُنفّذ: %s', $label) : t('نُفّذت: %s', $label)) . ($x !== '' ? "\n\n" . $x : ''), 'conv' => (int)$r['conv_id'], 'bad' => $bad];
}
/* ---- واتساب: الموافقة نفسها برسالة من الرقم المربوط، لا بقرار النموذج ---- */
/** يحفظ العملية ويرجع نص السؤال */
function cpok_wa_ask(string $phone, int $uid, string $tool, array $args): string
{
    $c = cpok_hold($uid, $tool, $args); save_setting('wa_act_' . $phone, json_encode(['id' => $c['id'], 'wid' => (int)ws('id'), 'uid' => $uid])); save_setting('wa_li_' . $phone, '');
    $o = '*' . $c['label'] . '*'; foreach ($c['rows'] as $r) $o .= "\n" . $r[0] . ': ' . mb_substr((string)$r[1], 0, 700);
    return mb_substr($o, 0, 3000) . "\n\nللتنفيذ أرسل: *نفّذ*\nللإلغاء أرسل: *إلغاء*\n(خلال 30 دقيقة)";
}
/** رد صاحب الرقم على السؤال. null: ليست ردًا عليه، فتُعامل كرسالة عادية ويسقط السؤال حتى لا تُنفَّذ عملية قديمة بكلمة لاحقة */
function cpok_wa_answer(string $phone, string $text, int $uid, callable $exec): ?string
{
    $k = 'wa_act_' . $phone; $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([$k]); $p = json_decode((string)$q->fetchColumn(), true); if (empty($p['id'])) return null;
    save_setting($k, ''); if ((int)$p['wid'] !== (int)ws('id') || (int)$p['uid'] !== $uid) return null;
    $n = trim(preg_replace('/[^\p{L}\s]+/u', '', strtr((string)preg_replace('/\p{Mn}+/u', '', mb_strtolower($text)), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه'])));
    $yes = in_array($n, ['نفذ', 'نفذها', 'نفذه', 'نعم', 'نعم نفذ', 'ايوه', 'ايوه نفذ', 'اه', 'تمام نفذ', 'موافق', 'yes', 'run', 'do it', 'confirm'], true); $no = in_array($n, ['الغاء', 'الغ', 'الغي', 'لا', 'لا تنفذ', 'no', 'cancel', 'stop'], true);
    if (!$yes && !$no) return null;
    $r = cpok_run($uid, (int)$p['id'], $yes, $exec); return isset($r['error']) ? 'انتهت صلاحية هذه الخطوة. اطلبها مرة أخرى.' : (empty($r['bad']) ? ($yes ? '✅ ' : '') : '⚠️ ') . mb_substr($r['text'], 0, 3000);
}
