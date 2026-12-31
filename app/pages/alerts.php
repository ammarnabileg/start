<?php
/** مركز التنبيهات (الجرس): تنبيهات العملاء (CRM) + تنبيهات الأداء وقواعدها - مكان واحد بدل اتنين */
$wid = (int)ws('id');
$uid = (int)(current_user()['id'] ?? 0);
$canManage = can('settings.manage');
$canAn = can('analytics.view') && module_enabled('analytics');
$canCrm = can('crm.view') && module_enabled('crm') && function_exists('crm_notifs');
if (!$canAn && !$canCrm && !function_exists('sys_notifs') && !isset($_GET['feed']) && $_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('dashboard'));
$catalog = rp_alert_rules();

// قائمة الجرس المنسدلة: أحدث التنبيهات من كل المصادر (JSON)
if (isset($_GET['feed'])) {
    $out = []; $ago = function ($ts) { $d = max(0, time() - $ts); return $d < 60 ? t('الآن') : ($d < 3600 ? t('منذ %s د', (int)($d / 60)) : ($d < 86400 ? t('منذ %s س', (int)($d / 3600)) : t('منذ %s ي', (int)($d / 86400)))); };
    $sysT = ['team' => t('الفريق'), 'settings' => t('إعدادات الشركة'), 'approval' => t('الموافقات'), 'handoff' => t('الرسائل'), 'move' => t('نقل العملاء'), 'ads' => t('الإعلانات'), 'adapp' => t('اعتماد الحملات'), 'ai' => t('المساعد الذكي'), 'kb' => t('قاعدة المعرفة'), 'review' => t('تقييمات Google'), 'call' => t('المكالمات'), 'bc' => t('الرسائل الجماعية'), 'tender' => t('المنافسات'), 'post' => t('المنشورات'), 'mail' => t('البريد'), 'vendor' => t('الموردون')]; $bcU = function (array $n) { $a = (array)json_decode((string)($n['args'] ?? ''), true); return can('whatsapp.view') ? url('broadcasts', array_filter(['id' => (string)end($a)])) : url('alerts'); }; $rvU = can('gmb.view') ? url('gmb_reviews') : url('alerts'); $kbU = can('knowledge.view') ? url('knowledge') . '#care' : url('alerts'); $aiU = can('ai.use') ? url('assistant', ['tab' => 'usage']) : url('alerts'); $aaU = can('ads.view') ? url('ad_builder', ['view' => 'approvals']) : url('dashboard'); $adU = can('ads.view') ? url('ad_builder', ['mine' => 1]) : url('dashboard'); $apU = !page_permission('approvals') || can(page_permission('approvals')) ? url('approvals') : url('dashboard');
    if (!$canCrm && function_exists('sys_notifs')) foreach (sys_notifs($uid, 15) as $n) $out[] = ['id' => 'c' . (int)$n['id'], 't' => strtotime((string)$n['created_at']), 'k' => 'crm', 'kind' => (string)$n['kind'], 'title' => $sysT[$n['kind']] ?? t('الفريق'), 'body' => "\u{2068}" . ($n['kind'] === 'settings' ? settings_change_text((string)$n['body']) : (string)$n['body']) . "\u{2069}" . ($n['n'] > 1 ? ' (×' . $n['n'] . ')' : ''), 'new' => !(int)$n['seen'], 'href' => notif_vendor_url($n) ?: ($n['kind'] === 'mail' ? url('mail', ['f' => 'mine']) : (in_array($n['kind'], ['tender', 'post'], true) ? ($n['kind'] === 'post' ? notif_post_url($n) : notif_tender_url($n)) : ($n['kind'] === 'kb' ? $kbU : (in_array($n['kind'], ['review', 'bc'], true) ? ($n['kind'] === 'bc' ? $bcU($n) : $rvU) : ($n['kind'] === 'approval' ? $apU : (in_array($n['kind'], ['adapp', 'ai'], true) ? ($n['kind'] === 'ai' ? $aiU : $aaU) : ($n['kind'] === 'ads' ? $adU : ($n['kind'] === 'handoff' ? url(can('inbox.reply') ? 'inbox' : 'dashboard') : url($n['kind'] === 'team' ? (can('team.manage') ? 'team' : 'workspaces') : (can('settings.manage') ? 'settings' : 'workspaces'))))))))))]; // من تغيّر دوره قد لا يملك فتح صفحة الفريق
    if ($canCrm) foreach (crm_notifs($uid, 15) as $n) { $ts = strtotime((string)$n['created_at']);
        $out[] = ['id' => 'c' . (int)$n['id'], 't' => $ts, 'k' => 'crm', 'kind' => (string)$n['kind'], 'title' => (string)($n['name'] ?: ($sysT[$n['kind']] ?? t('عميل'))), 'body' => "\u{2068}" . ($n['kind'] === 'settings' ? settings_change_text((string)$n['body']) : (string)$n['body']) . "\u{2069}" . ($n['n'] > 1 ? ' (×' . $n['n'] . ')' : ''), 'new' => !(int)$n['seen'],
            'href' => notif_vendor_url($n) ?: notif_quote_url($n) ?: ($n['kind'] === 'mail' ? url('mail', ['f' => 'mine']) : (in_array($n['kind'], ['tender', 'post'], true) ? ($n['kind'] === 'post' ? notif_post_url($n) : notif_tender_url($n)) : ($n['kind'] === 'kb' ? $kbU : ($n['kind'] === 'call' && !$n['lead_id'] ? url(can('phone.view') ? 'calls' : 'alerts') : (in_array($n['kind'], ['review', 'bc'], true) ? ($n['kind'] === 'bc' ? $bcU($n) : $rvU) : ($n['lead_id'] || $n['kind'] === 'form' ? ($n['lead_id'] ? url('prospects', ['lead' => (int)$n['lead_id']]) : url('forms')) : (in_array($n['kind'], ['adapp', 'ai'], true) ? ($n['kind'] === 'ai' ? $aiU : $aaU) : ($n['kind'] === 'ads' ? $adU : ($n['kind'] === 'approval' ? $apU : ($n['kind'] === 'handoff' && can('inbox.reply') ? url('inbox') : ($n['kind'] === 'settings' && can('settings.manage') ? url('settings') : ($n['kind'] === 'team' && can('team.manage') ? url('team') : url('alerts')))))))))))))]; }
    if ($canAn) {
        foreach (rp_alerts_list($wid, 15) as $a) { $ts = strtotime($a['created_at'] . ' UTC'); $d = $a['d'];
            $out[] = ['id' => 'a' . (int)$a['id'], 't' => $ts, 'k' => 'an', 'kind' => (string)$a['rule'], 'title' => rp_alert_label((string)$a['rule']), 'body' => rp_alert_text((string)$a['rule'], $d), 'new' => !(int)$a['seen'], 'href' => !empty($d['cid']) ? url('ad_campaign', array_filter(['id' => (string)$d['cid'], 'pf' => (string)($d['platform'] ?? '')])) : url('alerts')]; } }
    if (can('posts.manage')) { try { $st = db()->prepare("SELECT id, created_at FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving')" . acc_approvals_sql($wid, 'id', true) . " ORDER BY id DESC LIMIT 5"); $st->execute([$wid]);
        foreach ($st->fetchAll() as $a) $out[] = ['t' => strtotime((string)$a['created_at']), 'k' => 'ap', 'kind' => 'approval', 'title' => t('منشور ينتظر موافقتك'), 'body' => t('راجعه ووافق عليه أو ارفضه.'), 'new' => true, 'href' => url('approvals')]; } catch (Throwable $e) {} }
    usort($out, function ($a, $b) { return $b['t'] <=> $a['t']; });
    $out = array_slice($out, 0, 20); foreach ($out as &$o) $o['ago'] = $ago($o['t']); unset($o);
    header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'items' => $out], JSON_UNESCAPED_UNICODE); exit;
}

// تعليم كل تنبيهات الأداء كمقروءة: العضو المقيّد يعلّم ما يراه فقط، لا تنبيهات غيره
$seenAll = function () use ($wid) {
    $al = function_exists('acc_allowed') ? acc_allowed() : null;
    if ($al === null) { db()->prepare('UPDATE alerts SET seen = 1 WHERE workspace_id = ? AND seen = 0')->execute([$wid]); return; }
    $u = db()->prepare('UPDATE alerts SET seen = 1 WHERE workspace_id = ? AND id = ?');
    foreach (rp_alerts_list($wid) as $a) if (!(int)$a['seen']) $u->execute([$wid, (int)$a['id']]);
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!$canAn && !in_array($action, ['crm_seen', 'all_seen', 'seen_ids'], true)) redirect(url('alerts'));
    if ($action === 'seen_ids') { // ما عُرض في قائمة الجرس وحده. التنبيه المكرر يُعرض سطرًا واحدًا، فتُعلَّم نسخه معه
        $c = $al = []; foreach (array_slice((array)json_decode(is_string($_POST['ids'] ?? null) ? $_POST['ids'] : '', true), 0, 40) as $i) if (is_string($i) && preg_match('/^([ac])(\d+)$/', $i, $m)) { if ($m[1] === 'c') $c[] = (int)$m[2]; else $al[] = (int)$m[2]; }
        if ($c) db()->prepare('UPDATE crm_notifs n JOIN crm_notifs s ON s.id IN (' . implode(',', $c) . ') AND s.workspace_id = n.workspace_id AND s.user_id = n.user_id AND s.kind = n.kind AND s.lead_id <=> n.lead_id AND s.body <=> n.body AND s.args <=> n.args AND n.id <= s.id SET n.seen = 1 WHERE n.workspace_id = ? AND n.user_id = ? AND n.seen = 0' . ($canCrm ? '' : ' AND n.kind IN (' . sys_notif_kinds() . ')'))->execute([$wid, $uid]);
        if ($al && $canAn) { $al = array_intersect($al, array_map('intval', array_column(rp_alerts_list($wid), 'id'))); if ($al) db()->prepare('UPDATE alerts SET seen = 1 WHERE workspace_id = ? AND id IN (' . implode(',', $al) . ')')->execute([$wid]); }
        header('Content-Type: application/json'); echo json_encode(['ok' => true]); exit;
    }
    if ($action === 'all_seen') { // من قائمة الجرس: علّم الكل مقروءًا
        if ($canCrm) db()->prepare('UPDATE crm_notifs SET seen = 1 WHERE workspace_id = ? AND user_id = ?')->execute([$wid, $uid]);
        if (!$canCrm) { try { db()->prepare("UPDATE crm_notifs SET seen = 1 WHERE workspace_id = ? AND user_id = ? AND kind IN (" . sys_notif_kinds() . ")")->execute([$wid, $uid]); } catch (Throwable $e) {} }
        if ($canAn) $seenAll();
        header('Content-Type: application/json'); echo json_encode(['ok' => true]); exit;
    }
    if ($action === 'crm_seen') {
        if ($canCrm) db()->prepare('UPDATE crm_notifs SET seen = 1 WHERE workspace_id = ? AND user_id = ?')->execute([$wid, $uid]);
        if (!$canCrm) { try { db()->prepare("UPDATE crm_notifs SET seen = 1 WHERE workspace_id = ? AND user_id = ? AND kind IN (" . sys_notif_kinds() . ")")->execute([$wid, $uid]); } catch (Throwable $e) {} }
    } elseif ($action === 'seen_all') {
        $seenAll();
    } elseif ($action === 'seen') {
        $id = (int)($_POST['id'] ?? 0); $al = function_exists('acc_allowed') ? acc_allowed() : null;
        if ($al === null || in_array($id, array_map('intval', array_column(rp_alerts_list($wid), 'id')), true)) db()->prepare("UPDATE alerts SET seen = 1 WHERE workspace_id = ? AND id = ?")->execute([$wid, $id]);
        if (!empty($_POST['ajax'])) { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'unseen' => alerts_unseen_count($wid, true)]); exit; }
    } elseif ($action === 'check') {
        $wait = (int)setting('alerts_eval_' . $wid, 0) + 60 - time();
        if ($wait > 0) { flash('error', t('جرى الفحص قبل أقل من دقيقة. أعد المحاولة بعد %s ثانية.', $wait)); redirect(url('alerts')); }
        $errs = []; $n = rp_evaluate_alerts($wid, true, $errs);
        // «لا تنبيهات جديدة» والخدمة معطلة كانت طمأنة كاذبة
        if ($errs) flash('error', t('تعذّر فحص بعض القواعد: %s', implode(is_rtl() ? '، ' : ', ', array_map('rp_alert_label', array_keys($errs)))) . ($n ? ' ' . t('التنبيهات الجديدة: %s', $n) : ''));
        else flash('success', $n ? t('التنبيهات الجديدة: %s', $n) : t('اتراجعت القواعد. مفيش تنبيهات جديدة.'));
    } elseif ($action === 'rules') {
        if (!$canManage) {
            flash('error', t('مالكش صلاحية تعدل الإعدادات دي.'));
            redirect(url('alerts'));
        }
        $st = db()->prepare("INSERT INTO alert_rules (workspace_id, rule, enabled, threshold) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), threshold = VALUES(threshold)");
        $was = rp_rules_for($wid); $chg = []; $bad = [];
        foreach ($catalog as $k => $r) {
            $en = empty($_POST['enabled'][$k]) ? 0 : 1; $raw = trim((string)($_POST['threshold'][$k] ?? ''));
            // خانة فارغة أو خارج الحدود: نحتفظ بالقيمة السابقة ونقول ذلك (كانت تصير صفرًا فيعمل التنبيه دائمًا)
            $th = $r['unit'] === '' ? 0.0 : (is_numeric($raw) && (float)$raw >= $r['min'] && (float)$raw <= $r['max'] ? (float)$raw : null);
            if ($th === null) { if ($en) $bad[] = $r['label'] . ' (' . $r['min'] . '-' . $r['max'] . ')'; $th = $was[$k]['threshold']; }
            $st->execute([$wid, $k, $en, $th]);
            if ($en !== (int)$was[$k]['enabled'] || $th != $was[$k]['threshold']) $chg[] = $k . ': ' . ($en ? 'on' : 'off') . ' ' . $th;
        }
        save_setting('alerts_eval_' . $wid, '0');
        if ($chg) log_activity('alerts.rules', implode('; ', $chg));
        if ($bad) flash('error', t('حُفظت القواعد، وبقي الحد السابق لأن القيمة خارج المسموح في: %s', implode(is_rtl() ? '، ' : ', ', $bad)));
        else flash('success', t('حُفظت قواعد التنبيهات.'));
    } elseif ($action === 'clear') {
        if ($canManage) {
            // ما يراه العضو وحده: تنبيهات حساب لا يصل إليه تبقى
            $ids = []; foreach (rp_alerts_list($wid, 100000) as $x) if (!empty($x['seen'])) $ids[] = (int)$x['id']; $dn = 0;
            foreach (array_chunk($ids, 500) as $ch) { $del = db()->prepare('DELETE FROM alerts WHERE workspace_id = ? AND seen = 1 AND id IN (' . implode(',', $ch) . ')'); $del->execute([$wid]); $dn += $del->rowCount(); }
            log_activity('alerts.clear', (string)$dn);
            flash('success', t('حُذفت التنبيهات المقروءة: %s', $dn));
        } else flash('error', t('مالكش صلاحية تعدل الإعدادات دي.'));
    }
    redirect(url('alerts'));
}

$crmList = $canCrm ? crm_notifs($uid, 31) : (function_exists('sys_notifs') ? sys_notifs($uid, 31) : []); // بلا CRM: إشعارات الفريق والموافقات تصل الجرس، فلا بد أن تظهر هنا
$crmMore = count($crmList) > 30; $crmList = array_slice($crmList, 0, 30);
$hasApi = $canAn && (bool)rp_clients($wid);
if ($hasApi) rp_evaluate_alerts($wid);
$rules = rp_rules_for($wid);
$alerts = $canAn ? rp_alerts_list($wid, 101) : [];
$alMore = count($alerts) > 100; $alerts = array_slice($alerts, 0, 100);
$unseen = $canAn ? alerts_unseen_count($wid, true) : 0;
$lastEval = (int)setting('alerts_ok_' . $wid, 0); // آخر فحص نجح فعلًا
$lastTry = (int)setting('alerts_eval_' . $wid, 0);
// كل قاعدة اشتغلت كام مرة آخر 30 يوم وآخر مرة امتى - عشان تظبط الحد
$stats = [];
$al = function_exists('acc_allowed') ? acc_allowed() : null;
$st = db()->prepare("SELECT rule, data, created_at FROM alerts WHERE workspace_id = ? AND created_at > ? ORDER BY created_at DESC LIMIT 5000");
$st->execute([$wid, gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
foreach ($st->fetchAll() as $r) {
    if (!rp_alert_visible(json_decode((string)$r['data'], true) ?: [], $al)) continue;
    $x = $stats[$r['rule']] ?? ['n' => 0, 'n7' => 0, 'last_at' => $r['created_at']];
    $x['n']++; if (strtotime($r['created_at'] . ' UTC') > time() - 7 * 86400) $x['n7']++;
    $stats[$r['rule']] = $x;
}

render(t('التنبيهات'), 'alerts', function () use ($alerts, $alMore, $rules, $catalog, $canManage, $hasApi, $unseen, $lastEval, $lastTry, $stats, $crmList, $crmMore, $canCrm, $canAn) {
    echo '<div class="ui-head"><p class="!mt-0">' . e($canAn ? t('ما يحتاج انتباهك في الحسابات والعملاء، والقواعد التي تطلق كل تنبيه.') : t('إشعارات الفريق والموافقات في مكان واحد.')) . '</p></div>';
    if (can('posts.manage')) { try { $aq = db()->prepare("SELECT COUNT(*) FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving')" . acc_approvals_sql((int)ws('id'), 'id', true)); $aq->execute([(int)ws('id')]); $apN = (int)$aq->fetchColumn(); if ($apN) echo '<a href="' . e(url('approvals')) . '" class="card p-4 mb-4 flex items-center gap-3 border-amber-200 bg-amber-50 text-amber-900">' . ui_icon('clock', 'w-5 h-5') . '<b class="flex-1">' . e(t('منشورات بانتظار موافقتك: %s', $apN)) . '</b><span class="text-sm">' . e(t('راجعها الآن')) . '</span></a>'; } catch (Throwable $e) {} } // الجرس بيعدّها: لازم تبان هنا
    try { $iv = db()->prepare("SELECT COUNT(*) FROM workspace_users WHERE user_id = ? AND status = 'pending' AND created_at > NOW() - INTERVAL 30 DAY"); $iv->execute([(int)(current_user()['id'] ?? 0)]); $ivN = (int)$iv->fetchColumn(); if ($ivN) echo '<a href="' . e(url('workspaces')) . '" class="card p-4 mb-4 flex items-center gap-3 border-brand-200 bg-brand-50 text-brand-900">' . ui_icon('users', 'w-5 h-5') . '<b class="flex-1">' . e(t('دعوات بانتظار ردك: %s', $ivN)) . '</b><span class="text-sm">' . e(t('اعرضها')) . '</span></a>'; } catch (Throwable $e) {}
    ob_start(); if ($canCrm || $crmList || !$canAn): $cu = count(array_filter($crmList, function ($x) { return !(int)$x['seen']; })); ?>
    <div class="card p-5 mb-5" id="notifs">
      <div class="flex flex-wrap items-center gap-2 mb-3">
        <h2 class="font-bold text-ink-900"><?= e($canCrm ? t('إشعارات العملاء والفريق') : t('إشعارات الفريق والموافقات')) ?></h2>
        <?php if ($cu): ?><span class="bg-red-600 text-white text-[11px] rounded-full px-2 py-0.5"><?= (int)$cu ?></span>
          <form method="post" data-fx-reload class="ms-auto"><?= csrf_field() ?><input type="hidden" name="action" value="crm_seen"><button class="btn-ghost text-sm"><?= e(t('علّم الكل كمقروء')) ?></button></form><?php endif; ?>
      </div>
      <?php if (!$crmList): ?><p class="text-sm text-ink-500"><?= e($canCrm ? t('لا توجد إشعارات.') : t('لا توجد إشعارات.')) ?></p>
      <?php else: ?><ul class="divide-y divide-ink-100">
        <?php $crmTop = $canAn ? max(5, min(10, $cu)) : 30; foreach (array_values($crmList) as $ci => $n): // الأداء والقواعد تحتها: القائمة الطويلة تُطوى ?>
          <li class="py-2.5 flex gap-3 items-start <?= (int)$n['seen'] ? 'adx-read' : '' ?>"<?= $ci >= $crmTop ? ' data-xtra hidden' : '' ?>>
            <span class="w-2 h-2 mt-2 rounded-full shrink-0 <?= (int)$n['seen'] ? 'bg-ink-200' : 'bg-brand-600' ?>"></span>
            <div class="min-w-0 flex-1"><p class="text-sm text-ink-800 break-words <?= (int)$n['seen'] ? '' : 'font-semibold' ?>"><?= e("\u{2068}" . ($n['kind'] === 'settings' ? settings_change_text((string)$n['body']) : (string)$n['body']) . "\u{2069}" . ($n['n'] > 1 ? ' (×' . $n['n'] . ')' : '')) ?></p>
              <p class="text-xs text-ink-500 mt-0.5"><?= e(fmt_date($n['created_at'], 'd/m h:i A')) ?><?php if (!empty($n['lead_id'])): ?> · <a class="link" href="<?= e(url('prospects', ['lead' => (int)$n['lead_id']])) ?>"><?= e(($n['name'] ?? '') ?: t('فتح العميل')) ?></a><?php if (($qu = notif_quote_url($n)) !== ''): ?> · <a class="link" href="<?= e($qu) ?>"><?= e(t('فتح العرض')) ?></a><?php endif; ?><?php elseif ($n['kind'] === 'vendor' && can('vendors.view')): ?> · <a class="link" href="<?= e(notif_vendor_url($n)) ?>"><?= e(t('فتح المورد')) ?></a><?php elseif ($n['kind'] === 'tender' && can('tenders.view') && module_enabled('tenders')): ?> · <a class="link" href="<?= e(notif_tender_url($n)) ?>"><?= e(t('فتح المنافسات')) ?></a><?php elseif ($n['kind'] === 'post' && can('posts.view')): ?> · <a class="link" href="<?= e(notif_post_url($n)) ?>"><?= e(t('فتح المنشور')) ?></a><?php elseif ($n['kind'] === 'call' && can('phone.view')): ?> · <a class="link" href="<?= e(url('calls')) ?>"><?= e(t('فتح المكالمات')) ?></a><?php elseif ($n['kind'] === 'review' && can('gmb.view')): ?> · <a class="link" href="<?= e(url('gmb_reviews')) ?>"><?= e(t('فتح التقييمات')) ?></a><?php elseif ($n['kind'] === 'bc' && can('whatsapp.view') && ($ba = (array)json_decode((string)($n['args'] ?? ''), true))): ?> · <a class="link" href="<?= e(url('broadcasts', ['id' => (string)end($ba)])) ?>"><?= e(t('فتح الحملة')) ?></a><?php elseif ($n['kind'] === 'kb' && can('knowledge.view')): ?> · <a class="link" href="<?= e(url('knowledge')) ?>#care"><?= e(t('افتح المراجعة')) ?></a><?php elseif ($n['kind'] === 'mail'): ?> · <a class="link" href="<?= e(url('mail', ['f' => 'mine'])) ?>"><?= e(t('فتح البريد')) ?></a><?php elseif ($n['kind'] === 'form'): ?> · <a class="link" href="<?= e(url('forms')) ?>"><?= e(t('النماذج')) ?></a><?php elseif ($n['kind'] === 'ai' && can('ai.use')): ?> · <a class="link" href="<?= e(url('assistant', ['tab' => 'usage'])) ?>"><?= e(t('فتح المساعد الذكي')) ?></a><?php elseif ($n['kind'] === 'approval' && can((string)page_permission('approvals'))): ?> · <a class="link" href="<?= e(url('approvals')) ?>"><?= e(t('الموافقات')) ?></a><?php elseif ($n['kind'] === 'adapp' && can('ads.view')): ?> · <a class="link" href="<?= e(url('ad_builder', ['view' => 'approvals'])) ?>"><?= e(t('اعتماد الحملات')) ?></a><?php elseif ($n['kind'] === 'ads' && can('ads.view')): ?> · <a class="link" href="<?= e(url('ad_builder', ['mine' => 1])) ?>"><?= e(t('الحملات المسندة إليّ')) ?></a><?php elseif ($n['kind'] === 'settings' && can('settings.manage')): ?> · <a class="link" href="<?= e(url('settings')) ?>"><?= e(t('إعدادات الشركة')) ?></a><?php endif; ?></p></div>
          </li>
        <?php endforeach; ?></ul>
        <?php if (count($crmList) > $crmTop): ?><button type="button" class="btn-ghost text-sm mt-3" onclick="document.querySelectorAll('#notifs [data-xtra]').forEach(function (x) { x.hidden = false; }); this.remove();"><?= e(t('عرض كل التنبيهات (%s)', count($crmList))) ?></button><?php endif; ?>
        <?php if ($crmMore): ?><p class="text-xs text-ink-500 mt-3"><?= e(t('المعروض أحدث 30 إشعارًا.')) ?></p><?php endif; ?>
      <?php endif; ?>
    </div>
    <?php endif; $nt = (string)ob_get_clean(); // الأرقام أولًا ثم القائمة
    if (!$canAn) { echo $nt; return; }
    $look = ['ai_anomaly' => ['spark', 'bg-brand-50 text-brand-700', url('analytics')], 'post_above' => ['trend_up', 'bg-lime-100 text-lime-700', url('analytics', ['tab' => 'posts'])], 'post_below' => ['trend_down', 'bg-amber-100 text-amber-700', url('analytics', ['tab' => 'posts'])],
        'post_failed' => ['alert', 'bg-red-100 text-red-700', url('posts', ['status' => 'failed'])], 'impressions_drop' => ['trend_down', 'bg-red-100 text-red-700', url('analytics')], 'follower_drop' => ['users', 'bg-amber-100 text-amber-700', url('analytics', ['tab' => 'audience'])],
        'reconnect' => ['plug', 'bg-amber-100 text-amber-700', url('accounts')], 'unread_old' => ['chat', 'bg-cyan-100 text-cyan-700', url('inbox')],
        'ad_cost_up' => ['money', 'bg-amber-100 text-amber-700', ''], 'ad_ctr_drop' => ['trend_down', 'bg-amber-100 text-amber-700', ''], 'ad_no_result' => ['alert', 'bg-red-100 text-red-700', ''], 'ad_rejected' => ['ban', 'bg-red-100 text-red-700', '']];
    $need = ['post_failed' => 'posts', 'reconnect' => 'accounts', 'unread_old' => 'inbox']; // لا رابط لصفحة لا يستطيع فتحها
    foreach ($need as $rk => $pgk) { $pp = page_permission($pgk); if ($pp && !can((string)$pp)) $look[$rk][2] = ''; }
    ?>
    <?php if (!$hasApi): ?><div class="mb-5"><?php no_api_box(); ?></div><?php endif; ?>
    <?php
    $n7 = array_sum(array_column($stats, 'n7'));
    $top = null; foreach ($stats as $k => $r) if (!$top || $r['n'] > $stats[$top]['n']) $top = $k;
    $on = count(array_filter($rules, function ($r) { return !empty($r['enabled']); }));
    ?>
    <div class="ui-kpis">
      <div class="ui-kpi"><b id="al-unseen" class="<?= $unseen ? '!text-red-600' : '' ?>"><?= (int)$unseen ?></b><span><?= e(t('مش مقروءة')) ?></span></div>
      <div class="ui-kpi"><b><?= (int)$n7 ?></b><span><?= e(t('تنبيهات آخر 7 أيام')) ?></span></div>
      <?php if ($top): ?><div class="ui-kpi"><b><?= (int)$stats[$top]['n'] ?></b><span><?= e(t('الأكثر تكرارًا في 30 يومًا: %s', rp_alert_label($top))) ?></span></div><?php endif; ?>
      <div class="ui-kpi"><b><bdi dir="ltr"><?= $on ?> / <?= count($catalog) ?></bdi></b><span><?= e(t('قواعد شغالة')) ?></span></div>
    </div>
    <?= $nt ?>
    <div class="grid lg:grid-cols-3 gap-5">
      <div class="lg:col-span-2 card p-5">
        <div class="flex flex-wrap items-center gap-2 mb-4">
          <h2 class="font-bold text-ink-900"><?= e(t('آخر التنبيهات')) ?></h2>
          <?php if ($unseen): ?><span id="al-hb" class="bg-red-600 text-white text-[11px] rounded-full px-2 py-0.5"><?= (int)$unseen ?></span><?php endif; ?>
          <div class="ms-auto flex gap-2">
            <?php if ($hasApi): ?>
              <form method="post" data-fx-reload><?= csrf_field() ?><input type="hidden" name="action" value="check"><button class="btn-ghost text-sm"><?= e(t('افحص دلوقتي')) ?></button></form>
            <?php endif; ?>
            <?php if ($unseen): ?>
              <form method="post" data-fx-reload><?= csrf_field() ?><input type="hidden" name="action" value="seen_all"><button class="btn-ghost text-sm"><?= e(t('علّم الكل كمقروء')) ?></button></form>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($lastEval > 0): ?><p class="text-xs text-ink-500 mb-3"><?= e(t('آخر فحص: %s', rp_fmt(gmdate('c', $lastEval), site_timezone(), 'd/m h:i A'))) ?></p><?php endif; ?>
        <?php if ($hasApi && $lastTry > $lastEval + 60): ?><p class="text-xs text-amber-700 mb-3"><?= e(t('آخر محاولة فحص لم تكتمل لأن خدمة النشر لم ترد على بعض الطلبات.')) ?></p><?php endif; ?>
        <?php if (!$alerts): ?>
          <?= an_empty(t('مفيش تنبيهات'), t('أول ما حاجة من القواعد تحصل هتلاقيها هنا.'), 'bell') ?>
        <?php else: $cnt = []; foreach ($alerts as $a) $cnt[$a['rule']] = ($cnt[$a['rule']] ?? 0) + 1; ?>
          <div id="al-chips" class="flex flex-wrap gap-1.5 mb-3 text-xs" role="group" aria-label="<?= e(t('تصفية التنبيهات')) ?>">
            <button type="button" data-r="" aria-pressed="true" class="rounded-full px-3 py-1.5 bg-brand-600 text-white"><?= e(t('الكل')) ?> <span><?= count($alerts) ?></span></button>
            <button type="button" data-r="unseen" aria-pressed="false" class="rounded-full px-3 py-1.5 bg-ink-50 text-ink-700 hover:bg-ink-100"><?= e(t('مش مقروءة')) ?></button>
            <?php foreach ($cnt as $rk => $n): ?><button type="button" data-r="<?= e($rk) ?>" aria-pressed="false" class="rounded-full px-3 py-1.5 bg-ink-50 text-ink-700 hover:bg-ink-100"><?= e(rp_alert_label($rk)) ?> <span><?= $n ?></span></button><?php endforeach; ?>
          </div>
          <ul class="divide-y divide-ink-100<?= count($alerts) > 14 ? ' adx-cap' : '' ?>" id="al-list">
            <?php $lastDay = ''; foreach ($alerts as $a): $d = $a['d']; $lk = $look[$a['rule']] ?? ['bell', 'bg-ink-100 text-ink-600', url('dashboard')]; if (!empty($d['cid'])) $lk[2] = url('ad_campaign', array_filter(['id' => (string)$d['cid'], 'pf' => (string)($d['platform'] ?? '')])); $day = fmt_date($a['created_at'] . 'Z', 'Y-m-d'); ?>
              <?php if ($day !== $lastDay): $lastDay = $day; ?><li class="al-day pt-3 pb-1 text-xs font-semibold text-ink-600" data-day="<?= e($day) ?>"><?= e($day === fmt_date(gmdate('c'), 'Y-m-d') ? t('النهارده') : ($day === fmt_date(gmdate('c', time() - 86400), 'Y-m-d') ? t('امبارح') : fmt_date($a['created_at'] . 'Z', 'd/m/Y'))) ?></li><?php endif; ?>
              <li class="al py-3 flex gap-3 <?= $a['seen'] ? 'adx-read' : '' ?>" data-r="<?= e($a['rule']) ?>" data-seen="<?= $a['seen'] ? 1 : 0 ?>" data-day="<?= e($day) ?>">
                <span class="w-9 h-9 shrink-0 rounded-xl flex items-center justify-center <?= $lk[1] ?>"><?= ui_icon($lk[0], 'w-[18px] h-[18px]') ?></span>
                <div class="min-w-0 flex-1">
                  <p class="text-sm text-ink-800 <?= $a['seen'] ? '' : 'font-semibold' ?> break-words"><?= e(rp_alert_text((string)$a['rule'], $d)) ?></p>
                  <p class="text-xs text-ink-500 mt-0.5">
                    <?= e(fmt_date($a['created_at'] . 'Z', 'h:i A')) ?><?php if ($u = an_safe_url($d['url'] ?? '')): ?> · <a class="link" href="<?= e($u) ?>" target="_blank" rel="noopener"><?= e(t('فتح ↗')) ?></a><?php elseif ($lk[2] !== ''): ?> · <a class="link" href="<?= e($lk[2]) ?>"><?= e(t('افتح')) ?></a><?php endif; ?>
                  </p>
                </div>
                <?php if (!$a['seen']): ?>
                  <form method="post" class="al-seen shrink-0"><?= csrf_field() ?><input type="hidden" name="action" value="seen"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button class="text-xs rounded-full border border-ink-200 px-3 min-h-[40px] hover:bg-ink-50"><?= e(t('اتشاف')) ?></button></form>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php if (count($alerts) > 14): // القائمة الطويلة تدفع «القواعد» إلى أسفل الصفحة ?><button type="button" class="btn-ghost text-sm mt-3" id="al-all"><?= e(t('عرض كل التنبيهات (%s)', count($alerts))) ?></button>
          <script>(function () { var b = document.getElementById('al-all'), l = document.getElementById('al-list'), o = function () { l.classList.remove('adx-cap'); b.hidden = true; }; b.onclick = o; b.closest('.card').addEventListener('click', function (e) { if (e.target.closest('[data-r][aria-pressed],[data-u]')) o(); }); })();</script><?php endif; ?>
          <p id="al-none" class="text-sm text-ink-500 py-6 text-center" hidden><?= e(t('لا توجد تنبيهات بهذه التصفية.')) ?></p>
          <?php if ($alMore): ?><p class="text-xs text-ink-500 mt-3"><?= e(t('المعروض أحدث 100 تنبيه، والأعداد أعلى القائمة تخصها وحدها.')) ?></p><?php endif; ?>
          <?php if ($canManage && array_filter($alerts, function ($a) { return (int)$a['seen']; })): ?>
            <form method="post" data-fx-reload class="mt-3" data-confirm="<?= e(t('نمسح التنبيهات المقروءة؟')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="clear">
              <button class="text-xs text-ink-500 hover:text-red-600"><?= e(t('امسح التنبيهات المقروءة')) ?></button></form>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <div class="card p-5">
        <h2 class="font-bold text-ink-900 mb-1"><?= e(t('القواعد')) ?></h2>
        <p class="text-xs text-ink-500 mb-4"><?= e(t('القواعد بتتراجع لما تفتح الصفحة دي (كل 15 دقيقة بالكتير) ومع كل تشغيل للـ Cron.')) ?></p>
        <form method="post" data-fx-reload class="space-y-4" id="al-rules">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="rules">
          <?php foreach ($catalog as $k => $r): $cur = $rules[$k]; ?>
            <?php $sx = $stats[$k] ?? null; ?>
            <div class="al-rule rounded-xl border border-ink-200 p-3 has-[:checked]:border-brand-200 has-[:checked]:bg-brand-50/30 transition">
              <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" name="enabled[<?= e($k) ?>]" value="1" <?= $cur['enabled'] ? 'checked' : '' ?> <?= $canManage ? '' : 'disabled' ?> class="peer sr-only">
                <span class="relative w-10 h-6 shrink-0 rounded-full bg-ink-200 peer-checked:bg-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 transition-colors after:content-[''] after:absolute after:top-1 after:start-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:start-5"></span>
                <span class="text-sm font-semibold text-ink-800 flex-1"><?= e($r['label']) ?></span>
              </label>
              <p class="text-xs text-ink-500 mt-1"><?= e($r['hint']) ?></p>
              <p class="text-[11px] mt-1 <?= $sx && $sx['n'] > 20 ? 'text-amber-700' : 'text-ink-500' ?>"><?= e($sx ? t('عدد المرات في 30 يومًا: %s · آخر مرة %s', (int)$sx['n'], fmt_date($sx['last_at'] . 'Z', 'd/m')) . ($sx['n'] > 20 ? ($r['unit'] !== '' ? ' - ' . t('كتير؟ ارفع الحد') : '') : '') : t('ما اشتغلتش في آخر 30 يوم')) ?></p>
              <?php if ($r['unit'] !== ''): ?>
                <div class="flex items-center gap-2 mt-2">
                  <input type="number" min="<?= (int)$r['min'] ?>" max="<?= (int)$r['max'] ?>" step="1" required name="threshold[<?= e($k) ?>]" value="<?= e(rtrim(rtrim(number_format($cur['threshold'], 2, '.', ''), '0'), '.')) ?>" class="input py-1.5 w-24" dir="ltr" <?= $canManage ? '' : 'disabled' ?> aria-label="<?= e($r['label'] . ' - ' . $r['unit']) ?>">
                  <span class="text-xs text-ink-600"><?= e($r['unit']) ?></span>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if ($canManage): ?>
            <button class="btn-primary w-full"><?= e(t('حفظ القواعد')) ?></button>
          <?php else: ?>
            <p class="text-xs text-ink-500"><?= e(t('صاحب الشركة بس اللي يقدر يغير القواعد.')) ?></p>
          <?php endif; ?>
        </form>
      </div>
    </div>
    <script>
    (function () { // قواعد عُدّلت ولم تُحفظ: لا تضيع بصمت
      var f = document.getElementById('al-rules'); if (!f || !f.querySelector('.btn-primary')) return;
      var snap = function () { return new URLSearchParams(new FormData(f)).toString(); }, was = snap(), sent = false;
      var note = document.createElement('p'); note.className = 'text-xs text-amber-800 text-center'; note.setAttribute('role', 'status'); note.hidden = true; note.textContent = <?= json_encode(t('لديك تعديلات لم تُحفظ.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>; f.appendChild(note);
      f.addEventListener('input', function () { sent = false; note.hidden = snap() === was; });
      f.addEventListener('submit', function () { sent = true; });
      window.addEventListener('beforeunload', function (e) { if (!sent && document.contains(f) && snap() !== was) { e.preventDefault(); e.returnValue = ''; } });
    })();
    (function () {
      var list = document.getElementById('al-list'); if (!list) return;
      var mode = '', U = document.getElementById('al-unseen');
      function filt() {
        var days = {};
        list.querySelectorAll('.al').forEach(function (li) { var ok = !mode || (mode === 'unseen' ? li.dataset.seen === '0' : li.dataset.r === mode); li.style.display = ok ? '' : 'none'; if (ok) days[li.dataset.day] = 1; });
        list.querySelectorAll('.al-day').forEach(function (d) { d.style.display = days[d.dataset.day] ? '' : 'none'; });
        var none = document.getElementById('al-none'); if (none) none.hidden = Object.keys(days).length > 0;
      }
      document.getElementById('al-chips').addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) return; mode = b.dataset.r;
        this.querySelectorAll('button').forEach(function (x) { x.className = 'rounded-full px-3 py-1.5 ' + (x === b ? 'bg-brand-600 text-white' : 'bg-ink-50 text-ink-700 hover:bg-ink-100'); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        filt();
      });
      // "اتشاف" من غير ما الصفحة تتحمل تاني
      list.addEventListener('submit', function (e) {
        var f = e.target.closest('.al-seen'); if (!f) return; e.preventDefault();
        var fd = new FormData(f); fd.append('ajax', '1');
        fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) {
          var li = f.closest('.al'); li.dataset.seen = '1'; li.classList.add('adx-read'); li.querySelector('p').classList.remove('font-semibold'); f.remove();
          if (U) { U.textContent = d.unseen; if (!d.unseen) U.classList.remove('!text-red-600'); } var hb = document.getElementById('al-hb'); if (hb) { if (d.unseen) hb.textContent = d.unseen; else hb.remove(); }
          var badge = document.querySelector('[data-bell-badge]'); if (badge && d.unseen != null) { var n = (+badge.dataset.other || 0) + (+d.unseen || 0); if (n > 0) badge.textContent = n; else badge.remove(); }
          filt();
        }).catch(function () { f.submit(); });
      });
    })();
    </script>
    <?php
});
