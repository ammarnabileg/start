<?php
/**
 * مكتب الوكيل: تشغيله وإيقافه، والموافقة قبل التنفيذ، وما غيّره (قبل وبعد) مع التراجع، والتعثر وإعادة المحاولة،
 * والوقت الموفَّر، والاقتراح اليومي، وجدول المراجعة، والملخص المسائي. لا شيء هنا يستعمل رصيد الذكاء الاصطناعي.
 */

/** جدول ما غيّرته الأدوات: يُنشأ مرة واحدة تحت قفل */
function adk_db(): void
{
    static $ok = false; if ($ok || setting('agent_ops_v1', '') === '1') { $ok = true; return; }
    if (!ps_lock('agent_ops_v1')) return;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS agent_ops (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL DEFAULT 0, agent VARCHAR(20) NOT NULL, tool VARCHAR(60) NOT NULL, src VARCHAR(12) NOT NULL, status VARCHAR(8) NOT NULL, item VARCHAR(190) NOT NULL DEFAULT '', args MEDIUMTEXT NULL, diff MEDIUMTEXT NULL, back MEDIUMTEXT NULL, err VARCHAR(400) NOT NULL DEFAULT '', by_user INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX w (workspace_id, status, created_at), INDEX a (workspace_id, agent, id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        save_setting('agent_ops_v1', '1'); $ok = true;
    } finally { ps_unlock('agent_ops_v1'); }
}

/** يربط الطلب بالشركة التي فُتحت عليها الصفحة، بعد التحقق من عضوية صاحبه فيها. لا تتغير الشركة المفتوحة في الجلسة */
function adk_bind(int $w): void
{
    if (!$w || $w === (int)ws('id')) return;
    if (empty($_SESSION['pv'])) foreach (user_workspaces() as $x) if ((int)$x['id'] === $w && ws_access_state($x)['ok']) { $GLOBALS['__ws_override'] = $x; $GLOBALS['conn_cache_drop'] = true; return; }
    http_response_code(409); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode(['ok' => 0, 'msg' => t('تم تغيير الشركة المفتوحة من تبويب آخر. حدّث الصفحة ثم أعد المحاولة؛ لم يُحفظ أي شيء.')], JSON_UNESCAPED_UNICODE));
}

/* ---------- الإيقاف والموافقة ---------- */
/** قراءة مباشرة: الإيقاف يسري على الأمر التالي فورًا ولو كانت الإعدادات محمّلة من قبل */
function adk_ctl(int $wid): array
{
    try { $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute(['agent_ctl_' . $wid]); $c = json_decode((string)$q->fetchColumn(), true); } catch (Throwable $e) { $c = null; }
    return (is_array($c) ? $c : []) + ['off' => [], 'ask' => []];
}
function adk_external(string $src): bool { return in_array($src, ['chatgpt', 'claude', 'other', 'task'], true); }
/** قبل تنفيذ الأداة. null = نفّذ. غير ذلك [رسالة للمساعد، هل هي خطأ] */
function adk_gate(string $tool, array $args, int $tokenId): ?array
{
    $k = ai_team_tool_agent($tool); $wid = (int)(ws('id') ?? 0); if (!$k || !$wid) return null; $c = adk_ctl($wid);
    if (!empty($c['off'][$k])) return ['This agent (' . $k . ') is paused by the company in the platform, so nothing was done. Tell the user they can resume it from the Agents section on the dashboard.', true];
    if (empty($c['ask'][$k]) || !empty($GLOBALS['__adk_user']) || cpok_label($tool, $args) === null || !adk_external($src = ail_source($tool, $tokenId))) return null;
    adk_db(); $j = json_encode($args, JSON_UNESCAPED_UNICODE); $w = db()->prepare("SELECT id FROM agent_ops WHERE workspace_id = ? AND status = 'wait' AND tool = ? AND args = ? LIMIT 1"); $w->execute([$wid, $tool, $j]);
    if (!($id = (int)$w->fetchColumn())) {
        db()->prepare("INSERT INTO agent_ops (workspace_id, user_id, agent, tool, src, status, item, args) VALUES (?, ?, ?, ?, ?, 'wait', ?, ?)")->execute([$wid, mcp_actor_id(), $k, $tool, $src, adk_item($args), $j]); $id = (int)db()->lastInsertId();
        try { $n = db()->prepare("SELECT COUNT(*) FROM agent_ops WHERE workspace_id = ? AND status = 'wait'"); $n->execute([$wid]); if ((int)$n->fetchColumn() === 1) crm_notify(null, null, 'approval', ['عمل من المساعد ينتظر موافقتك في فريق الوكلاء']); } catch (Throwable $e) {}
    }
    return ['Held for approval (request ' . $id . '). It was NOT carried out yet. A person in the company must approve it in the Agents section on the dashboard. Do not send the same request again.', false];
}

/* ---------- سجل ما تغيّر ---------- */
/** عنوان قصير لما عملت عليه الأداة */
function adk_item(array $a): string
{
    foreach (['name', 'title', 'text', 'company', 'goal', 'keyword'] as $k) if (is_scalar($a[$k] ?? null) && trim((string)$a[$k]) !== '') return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)$a[$k])), 0, 120);
    foreach (['post_id', 'lead_id', 'tender_id', 'item_id', 'id'] as $k) if (is_scalar($a[$k] ?? null) && (string)$a[$k] !== '') return '#' . mb_substr((string)$a[$k], 0, 40); return '';
}
function adk_writes(string $tool, array $a): bool
{
    if ($tool === 'linkedin_lookup' && !empty($a['peek'])) return false;
    return cpok_label($tool, $a) !== null || (bool)preg_match('/(^|_)(update|add|save|create|set|move|mark|toggle|log|generate|upload|backfill|record)(_|$)/', $tool);
}
/** الحالة قبل التعديل: ['item' => عنوان، 'diff' => [[الاسم، قبل، بعد]…]، 'undo' => [أداة، وسائطها]] */
function adk_before(string $tool, array $a): array
{
    $wid = (int)ws('id');
    if ($tool === 'crm_update_lead') {
        $l = mcp_lead((int)($a['lead_id'] ?? 0)); if (!$l) return []; $d = []; $u = ['lead_id' => (int)$l['id']]; $nm = ['name' => t('الاسم'), 'title' => t('المسمى الوظيفي'), 'company' => t('الشركة'), 'email' => t('البريد'), 'phone' => t('الجوال'), 'country' => t('الدولة'), 'notes' => t('ملاحظات')];
        foreach ($nm as $k => $t) if (array_key_exists($k, $a) && ($o = (string)($l[$k === 'notes' ? 'note' : $k] ?? '')) !== trim((string)$a[$k])) { $d[] = [$t, $o, trim((string)$a[$k])]; $u[$k] = $o; }
        return ['item' => trim(($l['name'] ?? '') . ' · ' . ($l['company'] ?? ''), ' ·'), 'diff' => $d, 'undo' => $d ? [$tool, $u] : null];
    }
    if ($tool === 'crm_move_stage') {
        $l = mcp_lead((int)($a['lead_id'] ?? 0)); if (!$l) return []; $ps = crm_stages_in((string)($l['pipeline'] ?? 'sales')); $o = (string)$l['stage']; $n = (string)($a['stage'] ?? '');
        return ['item' => trim(($l['name'] ?? '') . ' · ' . ($l['company'] ?? ''), ' ·'), 'diff' => $o !== $n ? [[t('المرحلة'), (string)($ps[$o] ?? $o), (string)($ps[$n] ?? $n)]] : [], 'undo' => $o !== $n && isset($ps[$o]) ? [$tool, ['lead_id' => (int)$l['id'], 'stage' => $o]] : null];
    }
    if ($tool === 'toggle_automation') foreach (acr_all($wid) as $r) if ((string)($r['id'] ?? '') === (string)($a['id'] ?? '')) {
        $o = (bool)(acr_as_item($r)['isActive'] ?? false); $n = !empty($a['enabled']); $w = [t('متوقفة'), t('تعمل')]; return ['item' => (string)($r['name'] ?? ''), 'diff' => $o !== $n ? [[t('الحالة'), $w[(int)$o], $w[(int)$n]]] : [], 'undo' => $o !== $n ? [$tool, ['id' => (string)$r['id'], 'enabled' => $o]] : null];
    }
    if ($tool === 'set_goal') {
        $m = (string)($a['month'] ?? '') ?: date('Y-m'); $x = preg_replace('/[^a-z_]/', '', strtolower((string)($a['metric'] ?? ''))); $x = $x === 'leads' ? 'leads_new' : $x; $q = db()->prepare('SELECT target FROM report_goals WHERE workspace_id = ? AND month = ? AND metric = ?'); $q->execute([$wid, $m, $x]); $o = (float)$q->fetchColumn(); $n = (float)($a['target'] ?? 0);
        return ['item' => $x . ' ' . $m, 'diff' => $o !== $n ? [[t('الهدف'), $o ? (string)$o : '', $n ? (string)$n : '']] : [], 'undo' => $o !== $n ? [$tool, ['metric' => $x, 'month' => $m, 'target' => $o]] : null];
    }
    return [];
}
/** بعد انتهاء الأداة. القراءة لا تُسجَّل، والنص الكامل يُحفظ 30 يومًا للمقارنة والتراجع */
function adk_log(string $tool, array $a, string $agent, string $src, bool $ok, string $err, array $b): void
{
    if (!empty($GLOBALS['__adk_skip'])) return; adk_db(); $wid = (int)ws('id'); $diff = array_slice((array)($b['diff'] ?? []), 0, 12); $cut = function ($d) { return array_map(function ($v) { return mb_substr((string)$v, 0, 6000); }, $d); };
    $row = [$ok ? 'done' : 'fail', mb_substr((string)($b['item'] ?? '') ?: adk_item($a), 0, 180), $ok ? null : json_encode($a, JSON_UNESCAPED_UNICODE), $diff && $ok ? json_encode(array_map($cut, $diff), JSON_UNESCAPED_UNICODE) : null, $ok && !empty($b['undo']) ? json_encode($b['undo'], JSON_UNESCAPED_UNICODE) : null, mb_substr($ok ? '' : $err, 0, 390)];
    if ($id = (int)($GLOBALS['__adk_op'] ?? 0)) { db()->prepare('UPDATE agent_ops SET status = ?, item = ?, args = ?, diff = ?, back = ?, err = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge($row, [$id, $wid])); return; }
    db()->prepare('INSERT INTO agent_ops (status, item, args, diff, back, err, workspace_id, user_id, agent, tool, src) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge($row, [$wid, mcp_actor_id(), $agent, $tool, $src]));
    // الفاشل نفسه نجح الآن: لا يبقى في قائمة التعثر
    if ($ok) db()->prepare("UPDATE agent_ops SET status = 'fixed', args = NULL WHERE workspace_id = ? AND tool = ? AND status = 'fail' AND item = ?")->execute([$wid, $tool, $row[1]]);
    if (random_int(1, 60) === 1) db()->prepare('DELETE FROM agent_ops WHERE workspace_id = ? AND created_at < NOW() - INTERVAL 30 DAY')->execute([$wid]);
}

/* ---------- ما يراه العضو وما ينفّذه بصلاحياته ---------- */
function adk_perms(): array { return array_values(array_filter(all_permissions(), 'can')); }
/** تفاصيل العملية لمن له صلاحية الأداة نفسها. تفاصيل العملاء لمن طلبها أو لمن يدير كل العملاء */
function adk_full(array $r): bool
{
    if (!mcp_perms_allow((string)$r['tool'], adk_perms())) return false;
    return $r['agent'] !== 'crm' || can('crm.manage') || (int)$r['user_id'] === (int)(current_user()['id'] ?? 0);
}
function adk_row(int $id, string $status): array
{
    adk_db(); $q = db()->prepare('SELECT * FROM agent_ops WHERE id = ? AND workspace_id = ? AND status = ?'); $q->execute([$id, (int)ws('id'), $status]); $r = $q->fetch();
    if (!$r || !in_array($r['agent'], ail_agents(), true) || !adk_full($r)) throw new RuntimeException(t('هذه العملية لم تعد متاحة. حدّث الصفحة.')); return $r;
}
function adk_run(string $tool, array $args): array
{
    $GLOBALS['__ail_src'] = 'panel'; $GLOBALS['__adk_user'] = 1;
    try { $res = mcp_as_actor(adk_perms(), function () use ($tool, $args) { return copilot_tool_ok($tool) ? mcp_call($tool, $args, copilot_scope(), 0) : ['content' => [['type' => 'text', 'text' => t('لم تعد لديك صلاحية لهذه العملية.')]], 'isError' => true]; }); }
    finally { unset($GLOBALS['__ail_src'], $GLOBALS['__adk_user']); }
    [$x, $bad] = mcp_result_text($res); return [!$bad, $x];
}
/** تنفيذ ضغطة العضو. الحجز بتغيير الحالة أولًا: ضغطتان لا تنفّذان العملية مرتين */
function adk_act(string $do, array $p): array
{
    $wid = (int)ws('id'); $me = (int)(current_user()['id'] ?? 0); $k = in_str($p, 'k', 20); $id = (int)($p['id'] ?? 0);
    if (in_array($do, ['off', 'ask'], true)) {
        if (!can('settings.manage')) throw new RuntimeException(t('ليست لديك صلاحية.')); if (!in_array($k, ail_agents(), true)) throw new RuntimeException(t('اختيار غير صحيح.')); $on = !empty($p['on']);
        setting_json_edit('agent_ctl_' . $wid, function (array $c) use ($do, $k, $on) { if ($on) $c[$do][$k] = time(); else unset($c[$do][$k]); return $c; });
        log_activity('agent.' . ($do === 'off' ? ($on ? 'pause' : 'resume') : 'approval'), $k . ($do === 'ask' ? ($on ? ' on' : ' off') : '')); return ['msg' => $do === 'off' ? ($on ? t('توقّف الوكيل. لن ينفّذ أي أمر حتى تستأنفه.') : t('عاد الوكيل إلى العمل.')) : ($on ? t('سينتظر الوكيل موافقتك قبل كل نشر أو إرسال أو حذف أو صرف.') : t('سينفّذ الوكيل الأوامر مباشرة.'))];
    }
    if ($do === 'plan') {
        if (!in_array($k, ail_agents(), true)) throw new RuntimeException(t('اختيار غير صحيح.')); $h = in_str($p, 'h', 2);
        setting_json_edit('agent_plan_' . $wid, function (array $c) use ($me, $k, $h) { if ($h === '') unset($c[$me][$k]); else $c[$me][$k] = max(0, min(23, (int)$h)); if (empty($c[$me])) unset($c[$me]); return $c; });
        return ['msg' => $h === '' ? t('أُلغيت المراجعة اليومية.') : t('ستصلك مراجعة الوكيل في إشعاراتك كل يوم.')];
    }
    if ($do === 'eve') {
        $h = in_str($p, 'h', 2); if ($h !== '' && !mv_phones($me)) throw new RuntimeException(t('اربط رقم واتساب في «حسابي» أولًا.'));
        setting_json_edit('agent_eve_' . $wid, function (array $c) use ($me, $h) { if ($h === '') unset($c[$me]); else $c[$me] = max(0, min(23, (int)$h)); return $c; });
        return ['msg' => $h === '' ? t('أُوقف الملخص المسائي.') : t('سيصلك ملخص الفريق على رقمك المربوط كل مساء.')];
    }
    $claim = function (string $from, string $to) use ($id, $wid, $me) { $q = db()->prepare('UPDATE agent_ops SET status = ?, by_user = ? WHERE id = ? AND workspace_id = ? AND status = ?'); $q->execute([$to, $me, $id, $wid, $from]); if (!$q->rowCount()) throw new RuntimeException(t('هذه العملية لم تعد متاحة. حدّث الصفحة.')); };
    if ($do === 'no' || $do === 'yes') {
        $r = adk_row($id, 'wait'); if ($do === 'no') { $claim('wait', 'no'); return ['msg' => t('رُفضت العملية ولم يُنفَّذ شيء.')]; }
        $claim('wait', 'run'); return adk_exec($r, $id);
    }
    if ($do === 'retry') { $r = adk_row($id, 'fail'); if (!$r['args']) throw new RuntimeException(t('هذه العملية لم تعد متاحة. حدّث الصفحة.')); $claim('fail', 'run'); return adk_exec($r, $id); }
    if ($do === 'skip') { adk_row($id, 'fail'); $claim('fail', 'skip'); return ['msg' => t('أُزيلت من القائمة.')]; }
    if ($do === 'undo') {
        $r = adk_row($id, 'done'); $u = json_decode((string)$r['back'], true); if (!is_array($u) || !is_array($u[1] ?? null)) throw new RuntimeException(t('لا يمكن التراجع عن هذه العملية.'));
        // تعديل أحدث على العنصر نفسه: التراجع عن الأقدم يمحو الأحدث
        $n = db()->prepare("SELECT back FROM agent_ops WHERE workspace_id = ? AND tool = ? AND status = 'done' AND id > ? AND back IS NOT NULL ORDER BY id DESC LIMIT 400"); $n->execute([$wid, $r['tool'], $id]); $idk = ['post_id', 'lead_id', 'id', 'metric']; $same = array_intersect_key($u[1], array_flip($idk)) + ['m' => $u[1]['month'] ?? ''];
        foreach ($n->fetchAll(PDO::FETCH_COLUMN) as $j) { $o = (array)(json_decode((string)$j, true)[1] ?? []); if (array_intersect_key($o, array_flip($idk)) + ['m' => $o['month'] ?? ''] == $same) throw new RuntimeException(t('عُدّل هذا العنصر مرة أخرى بعد ذلك. تراجع عن التعديل الأحدث أولًا.')); }
        $claim('done', 'run'); $GLOBALS['__adk_skip'] = 1; $ok = false; $x = '';
        try { [$ok, $x] = adk_run((string)$u[0], $u[1]); } finally { unset($GLOBALS['__adk_skip']); db()->prepare('UPDATE agent_ops SET status = ? WHERE id = ?')->execute([$ok ? 'undone' : 'done', $id]); }
        if (!$ok) throw new RuntimeException(adk_why($x)); log_activity('agent.undo', $r['tool'] . ' #' . $id); return ['msg' => t('تم التراجع، وعاد كل شيء كما كان.')];
    }
    throw new RuntimeException(t('اختيار غير صحيح.'));
}
function adk_exec(array $r, int $id): array
{
    $GLOBALS['__adk_op'] = $id; $ok = false; $x = '';
    try { [$ok, $x] = adk_run((string)$r['tool'], (array)json_decode((string)$r['args'], true)); }
    finally { unset($GLOBALS['__adk_op']); db()->prepare("UPDATE agent_ops SET status = ?, err = ? WHERE id = ? AND status = 'run'")->execute([$ok ? 'done' : 'fail', $ok ? '' : mb_substr($x, 0, 390), $id]); }
    if (!$ok) throw new RuntimeException(adk_why($x)); return ['msg' => t('نُفّذت العملية.')];
}
/** سبب التعثر بعبارة يفهمها صاحب الشركة */
function adk_why(string $e): string
{
    foreach (['/too many|rate limit|busy right now|429/i' => t('ضغط مؤقت على خدمة النشر. أعد المحاولة بعد دقيقة.'), '/permission|not allow|Needs a|admin token|write token/i' => t('الصلاحية لا تسمح بهذا الإجراء.'), '/not found|not in this post/i' => t('العنصر غير موجود أو حُذف.'), '/already live|can be edited/i' => t('المنشور نُشر بالفعل، فلا يمكن تعديله.'), '/no future time|future|المستقبل/iu' => t('وقت النشر مضى. اختر موعدًا قادمًا.'), '/No publishing provider|not connected/i' => t('حساب النشر غير مربوط.'), '/switched off/i' => t('هذا القسم متوقف في إعدادات الشركة.')] as $re => $m) if (preg_match($re, $e)) return $m;
    return $e !== '' && preg_match('/\p{Arabic}/u', $e) === (int)(lang() === 'ar') ? mb_substr($e, 0, 220) : t('لم تكتمل العملية. راجع البيانات ثم أعد المحاولة.');
}

/* ---------- الأداء والوقت الموفَّر ---------- */
/** تقدير الدقائق التي يأخذها الشخص للعملية نفسها يدويًّا */
function adk_min(string $tool): float
{
    foreach (['/^create_content_plan$/' => 90, '/^(create_ad_campaign|launch_ad_campaign|auto_launch_ad_campaign)$/' => 25, '/^(sales_report|market_index|workspace_overview|daily_brief)$/' => 12, '/^(ext_insight|linkedin_lookup)$/' => 8, '/^(schedule_post|reply_message|ext_message|record_rfq_quote)$/' => 4, '/^(update_post|reply_comment|save_vendor|save_vendor_contact|crm_add_lead|ext_lead|linkedin_add|tender_details)$/' => 2.5, '/(^|_)(update|add|save|create|set|move|mark|toggle|delete|remove|log|publish|schedule)(_|$)/' => 1.5] as $re => $m) if (preg_match($re, $tool)) return $m;
    return .5;
}
/** آخر 7 أيام لوكيل: [عمليات، نسبة النجاح أو null، دقائق] */
function adk_week(int $wid, string $k): array
{
    $s = json_decode((string)@file_get_contents(ail_file($wid)), true); $n = $b = 0; $m = 0.0; $from = (new DateTime(ail_day()))->modify('-6 days')->format('Y-m-d');
    foreach ((array)($s['h'] ?? []) as $d => $x) if ((string)$d >= $from && isset($x[$k])) { $n += (int)$x[$k][0]; $b += (int)$x[$k][1]; $m += (float)$x[$k][2]; } return [$n, $n ? (int)round(($n - $b) / $n * 100) : null, (int)round($m)];
}
function adk_dur(int $m): string { return $m < 60 ? t('%s د', $m) : t('%s س', rtrim(rtrim(number_format($m / 60, 1), '0'), '.')); }

/* ---------- اقتراح اليوم من بيانات الشركة ---------- */
/** @return array|null [النص، الرابط، اسم الزر] */
function adk_tip(string $k): ?array
{
    $wid = (int)ws('id'); $n = function (string $sql, array $p = []) use ($wid) { try { $q = db()->prepare($sql); $q->execute(array_merge([$wid], $p)); return (int)$q->fetchColumn(); } catch (Throwable $e) { return 0; } };
    switch ($k) {
        case 'content':
            if ($c = $n("SELECT COUNT(*) FROM cp_items i JOIN cp_plans p ON p.id = i.plan_id WHERE i.workspace_id = ? AND i.status = 'draft' AND i.linkedin IS NOT NULL")) return [t('%s منشور مكتوب ينتظر مراجعتك قبل دخوله المخزون.', $c), url('content_plan'), t('راجعها')];
            return $n("SELECT COUNT(*) FROM cp_items WHERE workspace_id = ? AND status = 'approved'") < 5 ? [t('مخزون المحتوى يوشك أن ينتهي. جهّز خطة جديدة لأسبوعك القادم.'), url('content_plan'), t('خطة جديدة')] : null;
        case 'publishing':
            if ($c = $n("SELECT COUNT(*) FROM cp_items WHERE workspace_id = ? AND status = 'approved'")) return [t('لديك %s منشور معتمد في المخزون بلا موعد. جدولها على أيام الأسبوع.', $c), url('content_bank'), t('افتح المخزون')]; return null;
        case 'tenders':
            $ids = array_map('intval', array_column(mi_match()['ids'] ?? [], 0)); if (!$ids) return null;
            $c = $n('SELECT COUNT(*) FROM tenders x LEFT JOIN tender_marks m ON m.tender_id = x.id AND m.workspace_id = ? WHERE x.id IN (' . implode(',', array_slice($ids, 0, 3000)) . ") AND x.deadline BETWEEN NOW() AND NOW() + INTERVAL 5 DAY AND COALESCE(m.status, '') = ''");
            return $c ? [t('%s مناقصة تناسبك تُغلق خلال 5 أيام ولم تحدّد موقفك منها.', $c), url('tenders'), t('راجعها الآن')] : null;
        case 'crm':
            $me = can('crm.manage') ? 0 : (int)(current_user()['id'] ?? 0); $c = $n('SELECT COUNT(*) FROM crm_tasks WHERE workspace_id = ? AND done_at IS NULL AND due_at < NOW()' . ($me ? ' AND user_id = ' . $me : ''));
            return $c ? [t('%s متابعة تأخّرت عن موعدها. ابدأ بالأقدم.', $c), url('prospects', ['stat' => 'due']), t('افتح المتابعات')] : null;
        case 'ads':
            $c = $n("SELECT COUNT(*) FROM ad_builds WHERE workspace_id = ? AND status = 'draft'"); return $c ? [t('%s مسودة حملة لم تكتمل. أكملها أو احذفها.', $c), url('ads'), t('افتح الحملات')] : null;
        case 'analytics':
            return $n('SELECT COUNT(*) FROM report_goals WHERE workspace_id = ? AND month = ?', [date('Y-m')]) ? null : [t('لا يوجد هدف لهذا الشهر. هدف واضح يجعل التقارير تقيس التقدّم.'), url('goals'), t('حدّد هدفًا')];
        case 'automation':
            $on = count(array_filter(acr_all($wid), function ($r) { return !empty(acr_as_item($r)['isActive']); })); return $on ? null : [t('لا توجد أتمتة تعمل. ابدأ برد تلقائي على الأسئلة المتكررة.'), url('automations'), t('أنشئ أتمتة')];
        case 'communications':
            $c = $n("SELECT COUNT(*) FROM crm_notifs WHERE workspace_id = ? AND kind = 'handoff' AND seen = 0 AND user_id = ?", [(int)(current_user()['id'] ?? 0)]); return $c ? [t('%s محادثة حوّلها الرد الذكي إليك ولم تفتحها.', $c), url('inbox'), t('افتح الرسائل')] : null;
    }
    return null;
}

/* ---------- بيانات المكتب والمشهد ---------- */
function adk_op_view(array $r): array
{
    $full = adk_full($r); $src = ail_sources(); $o = ['id' => (int)$r['id'], 'l' => ail_label((string)$r['tool']), 's' => $src[$r['src']][0] ?? '', 't' => strtotime($r['created_at']), 'st' => $r['status'], 'item' => $full ? (string)$r['item'] : ''];
    if ($r['status'] === 'fail') $o['why'] = adk_why((string)$r['err']);
    if ($full && $r['status'] === 'wait') { $a = (array)json_decode((string)$r['args'], true); $o['ttl'] = cpok_label((string)$r['tool'], $a); $o['rows'] = array_map(function ($x) { $x[1] = preg_replace('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d)(:\d\d)?$/', '$1 $2', (string)$x[1]); return $x; }, cpok_rows((string)$r['tool'], $a)); $o['red'] = (bool)preg_match('/delete|remove|launch/', (string)$r['tool']); }
    if ($full && $r['diff']) $o['diff'] = json_decode((string)$r['diff'], true); if ($full && $r['back'] && $r['status'] === 'done') $o['undo'] = 1; $o['act'] = $full ? 1 : 0; return $o;
}
function adk_ops(string $k, string $where, int $lim, string $ord = 'id DESC'): array
{
    adk_db(); $q = db()->prepare("SELECT * FROM agent_ops WHERE workspace_id = ?" . ($k !== '' ? ' AND agent = ?' : '') . " AND $where ORDER BY $ord LIMIT $lim"); $q->execute($k !== '' ? [(int)ws('id'), $k] : [(int)ws('id')]); $see = ail_agents();
    return array_values(array_map(function ($r) { return ['k' => $r['agent']] + adk_op_view($r); }, array_filter($q->fetchAll(), function ($r) use ($see) { return in_array($r['agent'], $see, true); })));
}
function adk_desk(string $k): array
{
    if (!in_array($k, ail_agents(), true)) throw new RuntimeException(t('ليست لديك صلاحية.')); $wid = (int)ws('id'); $me = (int)(current_user()['id'] ?? 0); $c = adk_ctl($wid); [$n, $r, $m] = adk_week($wid, $k); $st = ail_state($wid); $tip = null; try { $tip = adk_tip($k); } catch (Throwable $e) {}
    $pl = json_decode((string)setting('agent_plan_' . $wid, ''), true);
    return ['k' => $k, 'name' => ai_team_overlay_names()[$k], 'desc' => t((string)(agent_meta()[$k][2] ?? '')), 'url' => url((string)agent_meta()[$k][1]), 'today' => (int)(((array)$st['ag'])[$k] ?? 0), 'week' => $n, 'rate' => $r, 'saved' => $m ? adk_dur($m) : null, 'tip' => $tip,
        'off' => !empty($c['off'][$k]), 'ask' => !empty($c['ask'][$k]), 'boss' => can('settings.manage'), 'plan' => $pl[$me][$k] ?? null, 'wait' => adk_ops($k, "status = 'wait'", 20, 'id'), 'fail' => adk_ops($k, "status = 'fail' AND created_at > NOW() - INTERVAL 2 DAY", 10), 'ops' => adk_ops($k, "status IN ('done','undone','no') AND created_at > NOW() - INTERVAL 7 DAY", 15), 'now' => time()];
}
/** أعداد المشهد: ما ينتظر الموافقة، وما تعثّر اليوم، والمتوقف، والمهام المشتركة */
function adk_live(int $wid, array $see): array
{
    $o = ['wait' => 0, 'fail' => 0, 'off' => array_values(array_intersect($see, array_keys((array)adk_ctl($wid)['off'])))]; if (setting('agent_ops_v1', '') !== '1' || !$see) return $o + ['tasks' => adk_tasks($wid)];
    $q = db()->prepare("SELECT status, agent, COUNT(*) n FROM agent_ops WHERE workspace_id = ? AND (status = 'wait' OR (status = 'fail' AND created_at > NOW() - INTERVAL 1 DAY)) GROUP BY status, agent"); $q->execute([$wid]);
    foreach ($q->fetchAll() as $r) if (in_array($r['agent'], $see, true)) { $o[$r['status']] += (int)$r['n']; $o['by'][$r['agent']][$r['status']] = (int)$r['n']; } return $o + ['tasks' => adk_tasks($wid)];
}
/** ما يظهر على شاشة كل وكيل: آخر ما عمل عليه فعلًا، أو أعمدة أسبوعه */
function adk_screens(int $wid, array $see): array
{
    $o = []; $s = json_decode((string)@file_get_contents(ail_file($wid)), true); $day = ail_day();
    foreach (['ads', 'analytics', 'communications', 'automation'] as $k) if (in_array($k, $see, true)) { $b = []; for ($i = 6; $i >= 0; $i--) $b[] = (int)($s['h'][(new DateTime($day))->modify("-$i days")->format('Y-m-d')][$k][0] ?? 0); if (array_sum($b)) $o[$k] = $b; }
    if (setting('agent_ops_v1', '') === '1') { $q = db()->prepare("SELECT agent, tool, item, user_id FROM agent_ops WHERE id IN (SELECT MAX(id) FROM agent_ops WHERE workspace_id = ? AND status = 'done' AND item <> '' AND item NOT LIKE '#%' AND created_at > NOW() - INTERVAL 1 DAY GROUP BY agent)"); $q->execute([$wid]);
        foreach ($q->fetchAll() as $r) if (in_array($r['agent'], $see, true) && adk_full($r)) $o[$r['agent']] = mb_substr((string)$r['item'], 0, 46); }
    return $o;
}
/** إنجاز كبير اليوم: صفقة رابحة، أو 100 عملية نشر فأكثر. المفتاح ثابت فيُحتفل به مرة واحدة على كل جهاز */
function adk_wins(int $wid, array $see, array $ag): array
{
    $o = [];
    if (in_array('crm', $see, true)) try { $q = db()->prepare("SELECT MAX(id) i, COUNT(*) n FROM crm_deals WHERE workspace_id = ? AND status = 'won' AND closed_at > NOW() - INTERVAL 1 DAY" . (can('crm.manage') ? '' : ' AND owner_id = ' . (int)(current_user()['id'] ?? 0))); $q->execute([$wid]); $r = $q->fetch(); if ((int)$r['n']) $o[] = ['w' . $r['i'], t('صفقة جديدة أُغلقت بنجاح!')]; } catch (Throwable $e) {}
    foreach ([500, 250, 100] as $n) if (in_array('publishing', $see, true) && (int)($ag['publishing'] ?? 0) >= $n) { $o[] = ['p' . $n . ail_day(), t('أنجز وكيل النشر %s عملية اليوم!', $n)]; break; }
    return $o;
}
/** المهام متعددة الخطوات في آخر يوم، وكل خطوة بوكيلها */
function adk_tasks(int $wid): array
{
    if (!can('ai.use')) return []; $o = [];
    try { $q = db()->prepare("SELECT id, goal, status FROM agent_tasks WHERE workspace_id = ? AND created_at > NOW() - INTERVAL 1 DAY AND status <> 'canceled' ORDER BY id DESC LIMIT 3"); $q->execute([$wid]); $s = db()->prepare('SELECT action, status FROM agent_task_steps WHERE task_id = ? ORDER BY seq LIMIT 12');
        foreach ($q->fetchAll() as $r) { if (!mcp_task_ok((int)$r['id'])) continue; $s->execute([$r['id']]); $o[] = ['id' => (int)$r['id'], 'g' => mb_substr((string)$r['goal'], 0, 140), 'st' => $r['status'], 'steps' => array_map(function ($x) { return ['k' => (string)ai_team_tool_agent((string)$x['action']), 'l' => ail_label((string)$x['action']), 'st' => $x['status']]; }, $s->fetchAll())]; } } catch (Throwable $e) {}
    return $o;
}
/** طلبات الصفحة: مكتب وكيل، أو كل المنتظر والمتعثر، أو يوم الفريق للإعادة */
function adk_ajax(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') $r = adk_act(in_str($_POST, 'do', 10), $_POST);
        else { $k = in_str($_GET, 'k', 20); $wid = (int)ws('id');
            if ($k === '_wait') $r = ['rows' => adk_ops('', "status = 'wait'", 60, 'id')]; elseif ($k === '_fail') $r = ['rows' => adk_ops('', "status = 'fail' AND created_at > NOW() - INTERVAL 1 DAY", 40)];
            elseif ($k === '_day') { $s = json_decode((string)@file_get_contents(ail_file($wid)), true); $see = array_flip(ail_agents()); $r = ['tl' => ($s['d'] ?? '') === ail_day() ? array_filter(array_map(function ($x) use ($see) { return array_intersect_key((array)$x, $see); }, (array)($s['tl'] ?? []))) : []]; $r['tl'] = (object)$r['tl']; }
            elseif ($k === '_eve') { $e = json_decode((string)setting('agent_eve_' . $wid, ''), true); $me = (int)current_user()['id']; $r = ['h' => $e[$me] ?? null, 'phone' => (bool)mv_phones($me), 'text' => adk_eve_text($wid), 'url' => url('account')]; }
            else $r = adk_desk($k); }
        echo json_encode(['ok' => 1] + $r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (RuntimeException $e) { echo json_encode(['ok' => 0, 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
    catch (Throwable $e) { error_log('agent_desk: ' . $e->getMessage() . ' @' . $e->getLine()); echo json_encode(['ok' => 0, 'msg' => t('تعذّر تنفيذ الطلب الآن. حاول مرة أخرى.')], JSON_UNESCAPED_UNICODE); }
    exit;
}

/* ---------- المراجعة اليومية والملخص المسائي (كل ساعة) ---------- */
/** نص الملخص بصلاحيات العضو الحالي: أعداد فقط بلا أسماء ولا محتوى */
function adk_eve_text(int $wid): string
{
    $st = ail_state($wid); $ag = (array)$st['ag']; $nm = ai_team_overlay_names(); $today = agent_today($wid); $see = ail_agents(); $L = []; $m = 0; $s = json_decode((string)@file_get_contents(ail_file($wid)), true); $d = (array)($s['h'][ail_day()] ?? []); $by = [];
    foreach ($today['lines'] as $x) if (in_array($x['agent'], $see, true)) $by[$x['agent']][] = t($x['text'], $x['n']);
    foreach ($see as $k) { $m += (float)($d[$k][2] ?? 0); $x = $by[$k] ?? []; if (!empty($ag[$k])) $x[] = t('%s عملية بطلب من المساعدين', $ag[$k]); if ($x) $L[] = '*' . $nm[$k] . '* ' . implode('، ', $x); }
    $v = adk_live($wid, $see); $o = '*' . t('ملخص فريق الوكلاء اليوم') . '*' . "\n" . (string)ws('name') . "\n\n" . ($L ? implode("\n", $L) : t('لم يعمل الوكلاء اليوم.'));
    if ($m >= 1) $o .= "\n\n" . t('وقت موفَّر تقديرًا %s', adk_dur((int)round($m))); if ($v['wait']) $o .= "\n" . t('ينتظر موافقتك %s', $v['wait']); if ($v['fail']) $o .= "\n" . t('لم يكتمل %s', $v['fail']); return $o;
}
/** سياق العضو نفسه: دوره في الشركة وقت الإرسال. من خرج من الشركة أو أُوقف لا يصله شيء */
function adk_as_member(int $wid, int $uid, callable $fn)
{
    $role = mcp_user_role($wid, $uid); if ($role === null || !is_array($GLOBALS['__ws_override'] ?? null)) return null; $p = $GLOBALS['__ws_override']; $u = $GLOBALS['__mcp_uid'] ?? null; $GLOBALS['__ws_override']['my_role'] = $role; $GLOBALS['__mcp_uid'] = $uid;
    try { return $fn(); } finally { $GLOBALS['__ws_override'] = $p; if ($u === null) unset($GLOBALS['__mcp_uid']); else $GLOBALS['__mcp_uid'] = $u; }
}
function adk_tick(int $wid): int
{
    $pl = json_decode((string)setting('agent_plan_' . $wid, ''), true); $ev = json_decode((string)setting('agent_eve_' . $wid, ''), true); if (!$pl && !$ev) return 0;
    $now = new DateTime('now', new DateTimeZone(site_timezone())); $h = (int)$now->format('G'); $day = $now->format('Y-m-d'); $n = 0;
    // الحجز قبل الإرسال: تشغيلان معًا لا يرسلان مرتين
    $take = function (string $x) use ($wid, $day) { $ok = false; setting_json_edit('agent_sent_' . $wid, function (array $s) use ($x, $day, &$ok) { $s = array_filter($s, function ($d) use ($day) { return $d === $day; }); if (!isset($s[$x])) { $s[$x] = $day; $ok = true; } return $s; }); return $ok; };
    foreach ((array)$pl as $uid => $ks) foreach ((array)$ks as $k => $at) if ($h >= (int)$at && $h < (int)$at + 4 && $take('p' . $uid . $k)) adk_as_member($wid, (int)$uid, function () use ($wid, $uid, $k, &$n) {
        if (!in_array($k, ail_agents(), true)) return; $tip = null; try { $tip = adk_tip((string)$k); } catch (Throwable $e) {} $l = array_values(array_filter(agent_today($wid)['lines'], function ($x) use ($k) { return $x['agent'] === $k; }));
        notif_add($wid, (int)$uid, null, 'ai', ['مراجعة وكيل %s: %s', ai_team_overlay_names()[$k], $tip[0] ?? ($l ? t($l[0]['text'], $l[0]['n']) : t('كل شيء على ما يرام، ولا يوجد ما يحتاجك.'))]); $n++;
    });
    if ($ev && wa_agent_ready()) foreach ((array)$ev as $uid => $at) if ($h >= (int)$at && $h < (int)$at + 4 && ($ph = array_key_first(mv_phones((int)$uid))) && $take('e' . $uid)) adk_as_member($wid, (int)$uid, function () use ($wid, $ph, &$n) {
        try { wa_agent_send((string)$ph, adk_eve_text($wid) . "\n\n" . t('لإيقاف هذا الملخص افتح الرئيسية ثم «الملخص المسائي».'), 'agent', 'ملخص فريق الوكلاء المسائي'); $n++; } catch (Throwable $e) { error_log('agent_eve: send failed'); }
    });
    return $n;
}

/** النافذة الجانبية وكلماتها */
function adk_shell(): string
{
    $J = ['u' => url('dashboard', ['ajax' => 'desk', 'w' => (int)ws('id')]), 'csrf' => csrf_token(), 'chat' => can('ai.use') && ai_feature_on('assistant') && (bool)ai_connection(), 'w' => [
        'today' => t('عملية اليوم'), 'week' => t('آخر 7 أيام'), 'rate' => t('نسبة النجاح'), 'saved' => t('وقت موفَّر (تقدير)'), 'none' => t('لا يوجد بعد'), 'assign' => t('كلّف الوكيل'), 'ph' => t('اكتب ما تريده بجملة واحدة…'), 'send' => t('كلّفه الآن'), 'noai' => t('المساعد الذكي متوقف في إعدادات الشركة، أو لا تملك صلاحيته.'),
        'tip' => t('اقتراح اليوم'), 'wait' => t('ينتظر موافقتك'), 'fail' => t('لم يكتمل'), 'ops' => t('آخر ما غيّره'), 'ops0' => t('لم يغيّر شيئًا في آخر 7 أيام.'), 'wait0' => t('لا يوجد ما ينتظر موافقتك.'), 'waitH' => t('فعّل «اطلب موافقتي» من مكتب أي وكيل ليصلك كل نشر أو إرسال هنا قبل تنفيذه.'), 'fail0' => t('كل العمليات اكتملت اليوم.'),
        'yes' => t('وافق ونفّذ'), 'no' => t('ارفض'), 'retry' => t('أعد المحاولة'), 'skip' => t('تجاهل'), 'undo' => t('تراجع'), 'undoQ' => t('التراجع عن هذا التعديل وإعادة ما كان قبله؟'), 'delQ' => t('هذه العملية لا يمكن التراجع عنها بعد تنفيذها. تنفيذها الآن؟'), 'before' => t('قبل'), 'after' => t('بعد'), 'diff' => t('ما الذي تغيّر'), 'empty' => t('فارغ'), 'undone' => t('تم التراجع'), 'refused' => t('مرفوضة'), 'hid' => t('التفاصيل لمن يملك صلاحية هذا القسم.'),
        'ctl' => t('التحكم'), 'off' => t('الوكيل يعمل'), 'offH' => t('أوقفه لتتوقف كل أدواته في ChatGPT وClaude وواتساب والمساعد.'), 'ask' => t('اطلب موافقتي قبل التنفيذ'), 'askH' => t('كل نشر أو إرسال أو حذف أو صرف من ChatGPT أو Claude ينتظر موافقتك هنا.'), 'boss' => t('يغيّرها من يدير إعدادات الشركة.'), 'plan' => t('مراجعة يومية'), 'planH' => t('يراجع بياناتك في الساعة التي تختارها ويرسل ما يحتاجك إلى إشعاراتك.'), 'never' => t('متوقفة'), 'open' => t('افتح صفحته'), 'paused' => t('متوقف'),
        'eve' => t('الملخص المسائي على واتساب'), 'eveH' => t('ما أنجزه الفريق في اليوم وما ينتظرك، على رقمك المربوط في «حسابي».'), 'eveP' => t('هكذا سيصلك اليوم'), 'eveN' => t('اربط رقم واتساب في «حسابي» أولًا.'), 'link' => t('افتح حسابي'), 'close' => t('إغلاق'), 'err' => t('تعذّر الاتصال. حاول مرة أخرى.'), 'day0' => t('لا توجد عمليات اليوم لعرضها بعد.'), 'day' => t('يوم الفريق في 30 ثانية'), 'pause' => t('إيقاف مؤقت'), 'go' => t('متابعة'), 'of' => t('%s من %s'), 'opsN' => t('%s عملية'), 'plan2' => t('مهمة مشتركة'), 'st' => ['pending' => t('بانتظار دوره'), 'running' => t('يعمل الآن'), 'done' => t('تم'), 'failed' => t('لم تكتمل'), 'waiting' => t('ينتظر الموافقة'), 'approved' => t('بانتظار دوره')]]];
    return '<link rel="stylesheet" href="assets/ai-desk.css?v=' . asset_v('assets/ai-desk.css') . '"><dialog id="adk" aria-labelledby="adk-t"><div class="adk-h"><h2 id="adk-t" tabindex="-1"></h2><a class="btn-ghost btn-sm" id="adk-o" hidden></a><button type="button" class="adk-x" aria-label="' . e(t('إغلاق')) . '">' . ui_icon('x', 'w-5 h-5') . '</button></div><div class="adk-b" id="adk-b"></div></dialog><script>window.ADK=' . json_encode($J, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script><script src="assets/ai-desk.js?v=' . asset_v('assets/ai-desk.js') . '"></script>';
}
