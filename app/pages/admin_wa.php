<?php
/** إدارة المنصة: محادثات وكيل ungiz.com على واتساب (مثل صندوق واتساب في vital) */
$phone = is_string($_GET['c'] ?? '') ? (preg_match('/^lid\d{1,30}$/', (string)($_GET['c'] ?? '')) ? (string)$_GET['c'] : preg_replace('/\D+/', '', (string)($_GET['c'] ?? ''))) : ''; // lid… = محادثة لا يكشف واتساب رقم صاحبها
$mine = (int)($GLOBALS['wa_mine'] ?? 0); $P = $mine ? 'my_wa' : 'admin_wa';
$myLs = $mine ? uc_wa_mine($mine) : []; // أرقام صاحب الصفحة، والرئيسي أولها
$okL = function ($v): string { return is_string($v) && preg_match('/^[1-9]\d*(_[2-9])?$/', $v) ? $v : ''; };
$line = $mine ? uc_wa_own_line($mine, $_GET['l'] ?? '') : $okL($_GET['l'] ?? ''); // فارغ = رقم ungiz.com، وإلا خط مستخدم مربوط
if ($mine) {
    if (!$myLs) { flash('error', t('اربط واتسابك من «حسابي» أولًا.')); redirect(url('account') . '#uc'); }
    $my = uc_wa_my_line($line); $lines = $my ? [$my] : [];
    if ((!$my || !$my['open']) && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['media'])) render(t('واتساب الشخصي'), $P, function () use ($my, $myLs, $line) { // عطل أو انقطاع ليس «لم تربط رقمك»
        wa_state_box('alert', $my ? t('انقطع اتصال رقمك بواتساب') : t('خدمة واتساب لا ترد الآن'), $my ? t('أعد مسح رمز QR من «حسابي» لتعود محادثاتك.') : t('محادثاتك محفوظة على هاتفك. أعد المحاولة بعد دقائق.'),
            $my ? '<a class="btn-primary" href="' . e(url('account')) . '#uc">' . e(t('إعادة الربط')) . '</a>' . implode('', array_map(function ($x) use ($line) { return $x['id'] === $line ? '' : ' <a class="btn-ghost" dir="ltr" href="' . e(url('my_wa', ['l' => $x['id']])) . '">+' . e($x['number']) . '</a>'; }, $myLs)) : '<a class="btn-ghost" href="' . e(url('my_wa')) . '">' . e(t('إعادة المحاولة')) . '</a>');
    });
} else $lines = function_exists('uc_wa_lines') ? uc_wa_lines() : [];
$curLine = null; foreach ($lines as $ln) if ($ln['uid'] === $line) $curLine = $ln; if (!$curLine && !$mine) $line = '';
if ($line && !$mine && (int)($_SESSION['wx_log'][$line] ?? 0) < time() - 600) { $_SESSION['wx_log'][$line] = time(); log_activity('admin.wa_open_line', $line); } // فتح واتساب مستخدم يُسجَّل دائمًا

$aiInst = (string)setting('wa_agent_instance', '');
if (!empty($_GET['media']) && ($line || ($aiInst !== '' && !$mine))) {
    $md = uc_wa_media($line ?: $aiInst, is_string($_GET['media']) ? $_GET['media'] : '');
    if (!$md) { http_response_code(404); header('Cache-Control: private, max-age=3600'); exit; }
    while (ob_get_level()) ob_end_clean();
    $inl = uc_wa_inline_mime($md['mime']);
    header('Content-Type: ' . ($inl ? $md['mime'] : 'application/octet-stream')); header('X-Content-Type-Options: nosniff'); if ($md['mime'] !== 'application/pdf') header("Content-Security-Policy: sandbox; default-src 'none'; media-src 'self'; img-src 'self'"); header('Content-Disposition: ' . ($inl ? 'inline' : 'attachment')); header('Content-Length: ' . strlen($md['bytes'])); header('Cache-Control: private, max-age=604800'); header('Accept-Ranges: none'); echo $md['bytes']; exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send') {
    $to = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? ''));
    $txt = trim((string)($_POST['text'] ?? ''));
    $res = ['ok' => false, 'error' => t('اكتب رسالة وحدّد المحادثة.')];
    if (is_string($_POST['phone'] ?? '') && strpos((string)($_POST['phone'] ?? ''), 'lid') === 0) { $res['error'] = t('لا يكشف واتساب رقم صاحب هذه المحادثة، فالرد عليها من هاتفك.'); $to = ''; } // أرقام المعرّف ليست رقم هاتف: الإرسال إليها يصل إلى شخص آخر
    if ($to !== '' && $txt !== '') {
        $ll = $mine ? uc_wa_own_line($mine, $_POST['l'] ?? '') : $okL($_POST['l'] ?? '');
        if ($mine && $ll !== (string)($_POST['l'] ?? '')) { $ll = ''; $txt = ''; $res['error'] = t('لم يعد هذا الرقم مربوطًا بحسابك. أعد تحميل الصفحة.'); } // لا تُرسل من رقم غير المفتوح أمامك
        if ($txt === '') { if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { header('Content-Type: application/json'); echo json_encode($res, JSON_UNESCAPED_UNICODE); exit; } flash('error', $res['error']); redirect(url($P)); }
        // المعرّف نفسه = إعادة محاولة للرسالة نفسها: لا تُرسل مرتين
        $cid = preg_replace('/[^A-Za-z0-9]/', '', is_string($_POST['cid'] ?? '') ? (string)($_POST['cid'] ?? '') : ''); $seen = (array)($_SESSION['wx_cid'] ?? []);
        if ($cid !== '' && isset($seen[$cid])) $res = $seen[$cid] === 'ok' ? ['ok' => true] : ['ok' => false, 'maybe' => true, 'error' => t('انقطع الاتصال أثناء الإرسال، وربما وصلت الرسالة. راجع المحادثة قبل إعادتها.')];
        else {
            unset($GLOBALS['uc_wa_http']);
            try {
                if ($ll) { uc_wa_send($ll, $to, $txt); $mine ? log_activity('my_wa.send') : log_activity('admin.wa_send_line', $ll . ' ' . $to); } else { wa_agent_send($to, $txt, 'staff'); log_activity('admin.wa_send', $to); }
                $res = ['ok' => true]; $mk = 'ok';
            } catch (Throwable $e) {
                $mb = $ll && (($hc = (int)($GLOBALS['uc_wa_http'] ?? -1)) === 0 || $hc >= 500); $mk = $mb ? 'maybe' : ''; // رد 5xx قد يأتي بعد الإرسال
                error_log('wa send: ' . mb_substr($e->getMessage(), 0, 200));
                $res = $mb ? ['ok' => false, 'maybe' => true, 'error' => t('انقطع الاتصال أثناء الإرسال، وربما وصلت الرسالة. راجع المحادثة قبل إعادتها.')] : ['ok' => false, 'error' => $ll && isset($GLOBALS['uc_wa_http']) ? t('لم تُرسل الرسالة. تأكد أن الرقم على واتساب وأن رقمك متصل.') : t('لم تُرسل الرسالة: %s', mb_substr($e->getMessage(), 0, 200))];
            }
            if ($cid !== '' && $mk !== '') $_SESSION['wx_cid'] = array_slice($seen, -50, null, true) + [$cid => $mk];
        }
    }
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { header('Content-Type: application/json'); echo json_encode($res, JSON_UNESCAPED_UNICODE); exit; }
    if (!$res['ok']) flash('error', $res['error']);
    redirect(url($P, array_filter(['c' => $to, 'l' => $mine ? uc_wa_own_line($mine, $_POST['l'] ?? '') : $okL($_POST['l'] ?? '')])) . '#end');
}

$waGroups = $mine && ws('id') && can('crm.view') && module_enabled('crm') ? uc_wa_lead_groups((int)ws('id')) : []; // أرقام العميل نفسه في الشركة الحالية
if ($mine && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['join', 'split'], true)) {
    $id = function ($k) { $v = $_POST[$k] ?? ''; return is_string($v) && preg_match('/^(lid)?\d{1,30}$/', $v) ? $v : ''; };
    $ll = uc_wa_own_line($mine, $_POST['l'] ?? ''); $a = $id('a'); $b = $id('b'); $go = $a;
    if ($ll !== (string)($_POST['l'] ?? '')) flash('error', t('لم يعد هذا الرقم مربوطًا بحسابك. أعد تحميل الصفحة.'));
    else {
        $of = []; foreach (uc_wa_chats($ll, '', $waGroups) as $rc) foreach ($rc['members'] as $m) $of[$m] = $rc['phone'];
        if (!isset($of[$a], $of[$b])) flash('error', t('لم تعد إحدى المحادثتين موجودة. أعد تحميل الصفحة.'));
        elseif ($_POST['action'] === 'join') { if ($of[$a] !== $of[$b]) { $go = uc_wa_join($ll, (string)$of[$a], (string)$of[$b]); log_activity('my_wa.join'); flash('success', t('دُمجت المحادثتان. يمكنك فصلهما من معلومات جهة الاتصال.')); } }
        elseif ($of[$b] === $b) flash('error', t('هذه هي المحادثة الأساسية. افصل الأرقام الأخرى عنها.'));
        else { uc_wa_split($ll, $b); log_activity('my_wa.split'); flash('success', t('فُصلت المحادثة، وستظهر وحدها في القائمة.')); }
    }
    redirect(url($P, ['c' => $go, 'l' => $ll]));
}
$q = is_string($_GET['q'] ?? '') ? trim((string)($_GET['q'] ?? '')) : '';
$onlyUnread = !empty($_GET['u']); $members = []; $others = []; $replyTo = $phone;
if ($line) {
    $raw = uc_wa_chats($line, $q, $waGroups); if (strpos($phone, 'lid') === 0) $phone = uc_wa_lid_phone($line, substr($phone, 3) . '@lid') ?: $phone; $jidOf = []; $memOf = []; $full = $raw; if ($phone !== '' && $q !== '') $full = uc_wa_chats($line, '', $waGroups);
    foreach ($full as $rc) { $jidOf[$rc['phone']] = $rc['jids']; $memOf[$rc['phone']] = $rc['members']; }
    if ($phone !== '' && !isset($jidOf[$phone])) foreach ($memOf as $k0 => $ms) if (in_array($phone, $ms, true)) { $phone = (string)$k0; break; } // رابط لرقم دُمج في غيره يفتح المحادثة الكاملة
    $members = $memOf[$phone] ?? []; if ($mine && $phone !== '') foreach ($full as $rc) if ($rc['phone'] !== $phone) $others[] = ['id' => $rc['phone'], 'name' => $rc['name']];
    $convs = array_map(function ($c) { return ['phone' => $c['phone'], 'name' => $c['name'], 'body' => $c['body'], 'role' => $c['fromMe'] ? 'staff' : 'user', 'failed' => 0, 'wss' => '', 'created_at' => date('Y-m-d H:i:s', $c['ts']), 'unread' => $c['unread'], 'members' => $c['members']]; }, $raw);
    if ($onlyUnread) $convs = array_values(array_filter($convs, function ($c) { return $c['unread'] > 0; }));
    $thread = $phone !== '' ? array_map(function ($m) { return $m + ['failed' => 0, 'created_at' => date('Y-m-d H:i:s', $m['ts'] ?: time())]; }, uc_wa_messages_all($line, $jidOf[$phone] ?? [strpos($phone, 'lid') === 0 ? substr($phone, 3) . '@lid' : $phone])) : [];
    $replyTo = $phone; $sendTo = array_values(array_filter($members, function ($p) { return strpos((string)$p, 'lid') !== 0; }));
    if (count($sendTo) > 1) foreach (array_reverse($thread) as $m) if ($m['role'] === 'user') { $j0 = (string)($m['jid'] ?? ''); $p0 = uc_wa_jid_phone($j0) ?: uc_wa_lid_phone($line, $j0); if (in_array($p0, $sendTo, true)) $replyTo = $p0; break; } // الرد على الرقم الذي كتب منه آخر مرة
} else {
$srv = $aiInst !== '' && function_exists('uc_wa_ready') && uc_wa_ready() ? uc_wa_chats($aiInst) : []; // كل محادثات الرقم على واتساب، لا ما سجّله الوكيل وحده
if (strpos($phone, 'lid') === 0) $phone = uc_wa_lid_phone($aiInst, substr($phone, 3) . '@lid') ?: $phone;
$convs = wa_agent_convs($q, $onlyUnread); $inDb = $srv ? array_flip(array_map('strval', array_column(wa_agent_convs(), 'phone'))) : []; $jids = [];
foreach ($srv as $c) {
    if ((string)$c['phone'] === $phone) $jids = $c['jids'];
    if (isset($inDb[(string)$c['phone']]) || ($onlyUnread && !$c['unread']) || !$c['ts']) continue;
    if ($q !== '' && mb_stripos($c['name'] . ' ' . (strpos((string)$c['phone'], 'lid') === 0 ? '' : $c['phone']), $q) === false) continue;
    $convs[] = ['phone' => (string)$c['phone'], 'name' => $c['name'], 'body' => $c['body'], 'role' => $c['fromMe'] ? 'staff' : 'user', 'failed' => 0, 'wss' => '', 'created_at' => gmdate('Y-m-d H:i:s', $c['ts']), 'unread' => (string)$c['phone'] === $phone ? 0 : $c['unread']];
}
if ($srv) usort($convs, function ($a, $b) { return strcmp((string)$b['created_at'], (string)$a['created_at']); });
$thread = $phone !== '' ? wa_agent_thread($phone) : [];
if ($jids) { // ما سبق سجل الوكيل من رسائل المحادثة نفسها
    $t0 = $thread ? (int)strtotime($thread[0]['created_at'] . ' UTC') : PHP_INT_MAX; $ids = array_flip(array_filter(array_map(function ($m) { return (string)($m['msg_id'] ?? ''); }, $thread))); $old = [];
    foreach (uc_wa_messages_all($aiInst, $jids) as $m) if (($m['ts'] ?: 0) < $t0 - 5 && !isset($ids[$m['id']])) $old[] = $m + ['failed' => 0, 'created_at' => gmdate('Y-m-d H:i:s', $m['ts'] ?: time())];
    $thread = array_merge($old, $thread);
}
// وسائط رقم ungiz.com: نطابق رسائل القاعدة مع رسائل الخادم بمعرّف الرسالة
if ($thread && $aiInst !== '' && function_exists('uc_wa_ready') && uc_wa_ready()) {
    // بعض جهات الاتصال يحفظها واتساب بمعرّف @lid لا بالرقم: نعرفه من أي رسالة محفوظة
    $jid = $phone; foreach (array_reverse($thread) as $tm0) if (!empty($tm0['msg_id'])) { try { $fr = uc_wa_api('POST', '/chat/findMessages/' . $aiInst, ['where' => ['key' => ['id' => $tm0['msg_id']]], 'limit' => 1]); $fm = ($fr['messages']['records'] ?? $fr)[0] ?? []; if (!empty($fm['key']['remoteJid'])) $jid = (string)$fm['key']['remoteJid']; } catch (Throwable $e) {} break; }
    $ev = []; foreach (uc_wa_messages($aiInst, $jid) as $em) if ($em['id'] !== '') $ev[$em['id']] = $em;
    foreach ($thread as &$tm) { $em = $ev[$tm['msg_id'] ?? ''] ?? null; if (!$em) continue; $tm['ack'] = $em['ack']; if ($em['type'] === 'text') continue;
        $tm['type'] = $em['type']; $tm['id'] = $em['id']; $tm['dur'] = $em['dur']; $tm['file'] = $em['file'];
        if ($em['type'] === 'audio') { $tm['body'] = trim(preg_replace('/^🎤\s*/u', '', (string)$tm['body'])); $tm['transcript'] = $tm['body']; }
        elseif ($em['type'] === 'image' || $em['type'] === 'video') $tm['body'] = $em['body']; else $tm['body'] = ''; }
    unset($tm);
}
}
$cur = null; foreach ($convs as $c) if ($c['phone'] === $phone) $cur = $c;
if ($phone !== '' && !$cur && !$line) { $all = wa_agent_convs(); foreach ($all as $c) if ($c['phone'] === $phone) $cur = $c; }
$cfg = wa_agent_cfg();
// بطاقة العميل: من العملاء في أي شركة على المنصة
$lead = null; $anon = strpos($phone, 'lid') === 0;
// الصندوق الشخصي يعرض عملاء الشركة الحالية فقط: البحث في كل الشركات كشف بيانات عملاء شركات أخرى
$inWs = $mine ? ' AND l.workspace_id = ' . (int)ws('id') : ($line ? ' AND l.workspace_id IN (SELECT workspace_id FROM workspace_users WHERE user_id = ' . (int)$line . " AND status = 'active')" : '');
if (!$anon && strlen($phone) >= 8 && (!$mine || (ws('id') && can('crm.view') && module_enabled('crm')))) { try { $st = db()->prepare("SELECT l.id, l.name, l.title, l.company, l.email, l.country, l.workspace_id, w.name AS ws FROM crm_leads l LEFT JOIN workspaces w ON w.id = l.workspace_id WHERE REPLACE(REPLACE(REPLACE(l.phone,'+',''),' ',''),'-','') LIKE ?" . $inWs . " ORDER BY l.id DESC LIMIT 1"); $st->execute(['%' . substr($phone, -9)]); $lead = $st->fetch() ?: null; } catch (Throwable $e) {} }
if ($line) foreach ($convs as &$c0) if ($c0['phone'] === $phone) $c0['unread'] = 0; unset($c0); // المفتوحة أمامك ليست غير مقروءة
$unreadAll = 0; foreach ($convs as $c) $unreadAll += (int)$c['unread'];

/** الخادم يعمل بتوقيت UTC: نعرض بتوقيت الشركة */
function waa_date(string $dt, string $f): string
{
    try { return (new DateTime($dt, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(site_timezone()))->format($f); } catch (Throwable $e) { return ''; }
}
function waa_time(string $dt): string
{
    $d = waa_date($dt, 'Y-m-d'); if ($d === '') return '';
    if ($d === waa_date('now', 'Y-m-d')) return waa_date($dt, 'H:i');
    if ($d === waa_date('-1 day', 'Y-m-d')) return t('أمس');
    return waa_date($dt, 'Y/m/d');
}
function waa_av(?string $name, string $phone): string
{
    $n = trim((string)$name); $ch = $n !== '' ? mb_substr($n, 0, 1) : (strpos($phone, 'lid') === 0 ? '؟' : mb_substr($phone, -2));
    $pal = ['#15803d', '#0369a1', '#b45309', '#0f766e', '#6d28d9', '#b91c1c']; $c = $pal[crc32($phone) % count($pal)];
    return '<span class="waa-av" style="background:' . $c . '">' . e($ch) . '</span>';
}

render($mine ? t('واتساب الشخصي') : t('محادثات واتساب'), $P, function () use ($members, $others, $replyTo, $anon, $myLs, $mine, $P, $convs, $thread, $phone, $cur, $q, $onlyUnread, $cfg, $lines, $line, $curLine, $lead, $unreadAll) { $L = $line && (!$mine || count($myLs) > 1) ? ['l' => $line] : []; $title = ($cur['name'] ?? '') ?: ($lead['name'] ?? '') ?: ($anon ? t('جهة اتصال بلا رقم') : '+' . $phone); ?>
  <div class="wx<?= $phone !== '' ? ' has-c' : '' ?><?= $mine ? ' mine' : '' ?>" id="wx" data-line="<?= e((string)$line) ?>" data-u="<?= (int)(current_user()['id'] ?? 0) ?>" data-c="<?= e($phone) ?>">
    <?php if (!$mine): ?><nav class="wx-rail" aria-label="<?= e(t('الأرقام')) ?>">
      <a href="<?= e(url('admin_wa')) ?>" class="wx-ln<?= !$line ? ' on' : '' ?>" title="<?= e('ungiz.com' . ($cfg['number'] !== '' ? ' · +' . $cfg['number'] : '')) ?>"><span class="wx-lav wx-lav-ai">AI</span><i class="wx-dot on"></i></a>
      <?php foreach ($lines as $ln): ?>
        <a href="<?= $ln['open'] ? e(url('admin_wa', ['l' => $ln['uid']])) : '#' ?>" class="wx-ln<?= $line === $ln['uid'] ? ' on' : '' ?><?= $ln['open'] ? '' : ' off' ?>"<?= $ln['open'] ? '' : ' data-off="' . e(t('رقم %s غير متصل بواتساب، فلا تُفتح محادثاته. يعيد صاحبه ربطه من «حسابي» ثم «البريد وواتساب».', $ln['name'])) . '"' ?> title="<?= e($ln['name'] . ($ln['number'] ? ' · +' . $ln['number'] : '') . ($ln['ws'] ? ' · ' . $ln['ws'] : '') . ($ln['open'] ? '' : ' · ' . t('غير متصل'))) ?>"><?= waa_av($ln['name'], (string)$ln['uid']) ?><i class="wx-dot<?= $ln['open'] ? ' on' : '' ?>"></i></a>
      <?php endforeach; ?>
    </nav><?php endif; ?>

    <aside class="wx-side">
      <div class="wx-sh">
        <?php if (count($myLs) > 1): ?><nav class="wx-my" aria-label="<?= e(t('أرقامك')) ?>"><?php foreach ($myLs as $x): ?><a href="<?= e(url('my_wa', ['l' => $x['id']])) ?>" dir="ltr" class="<?= $x['id'] === $line ? 'on' : '' ?>"<?= $x['id'] === $line ? ' aria-current="page"' : '' ?>><?= $x['main'] ? '<i title="' . e(t('الرئيسي')) . '">★</i>' : '' ?>+<?= e($x['number']) ?></a><?php endforeach; ?></nav><?php endif; ?>
        <div class="wx-sh-t"><div><h2><?= e(t('المحادثات')) ?></h2><small><?= e($curLine ? $curLine['name'] . ($curLine['ws'] ? ' · ' . $curLine['ws'] : '') : 'ungiz.com') ?><?php $nn = $curLine ? $curLine['number'] : $cfg['number']; if ($nn): ?> · <span dir="ltr">+<?= e($nn) ?></span><?php endif; ?></small></div>
          <?php if ($unreadAll): ?><span class="wx-badge"><?= (int)$unreadAll ?></span><?php endif; ?></div>
        <form class="wx-search" method="get" onsubmit="return false">
          <?= ui_icon('search', 'w-4 h-4') ?><input id="wx-q" aria-label="<?= e(t('بحث بالاسم أو الرقم')) ?>" value="<?= e($q) ?>" placeholder="<?= e(t('بحث بالاسم أو الرقم')) ?>" autocomplete="off">
        </form>
        <div class="wx-tabs">
          <a href="<?= e(url($P, $L)) ?>" class="<?= !$onlyUnread ? 'on' : '' ?>"><?= e(t('الكل')) ?></a>
          <a href="<?= e(url($P, $L + ['u' => 1])) ?>" class="<?= $onlyUnread ? 'on' : '' ?>"><?= e(t('غير مقروءة')) ?><?php if ($unreadAll): ?> <b><?= (int)$unreadAll ?></b><?php endif; ?></a>
        </div>
      </div>
      <div class="wx-list" id="wx-list">
        <?php if (!$convs): ?><div class="wx-none"><?= ui_icon('chat', 'w-8 h-8') ?><p><?= e(!empty($GLOBALS['uc_wa_err']) ? t('تعذّر تحميل المحادثات. ستُعاد المحاولة تلقائيًا.') : ($onlyUnread ? t('لا توجد رسائل غير مقروءة.') : ($q !== '' ? t('لا توجد نتائج') : t('لا توجد محادثات بعد.')))) ?></p></div><?php endif; ?>
        <?php foreach ($convs as $c): ?>
          <a href="<?= e(url($P, $L + ['c' => $c['phone']])) ?>" class="wx-it<?= $c['phone'] === $phone ? ' on' : '' ?><?= (int)$c['unread'] > 0 ? ' un' : '' ?>" data-k="<?= e(mb_strtolower(($c['name'] ?? '') . ' ' . implode(' ', array_filter($c['members'] ?? [(string)$c['phone']], function ($p) { return strpos((string)$p, 'lid') !== 0; })) . ' ' . ($c['wss'] ?? ''))) ?>">
            <?= waa_av($c['name'], $c['phone']) ?>
            <span class="wx-mid">
              <span class="wx-r1"><b><?= e($c['name'] ?: (strpos((string)$c['phone'], 'lid') === 0 ? t('جهة اتصال بلا رقم') : '+' . $c['phone'])) ?></b><small><?= e(waa_time($c['created_at'])) ?></small></span>
              <span class="wx-r2"><span class="wx-last"><?= $c['role'] !== 'user' ? ($c['failed'] ? '<i class="waa-x">!</i> ' : '' . uc_wa_tick(2) . ' ') : '' ?><?= e(mb_substr(preg_replace('/\s+/', ' ', (string)$c['body']), 0, 70)) ?></span><?php if ((int)$c['unread'] > 0): ?><i class="wx-n"><?= (int)$c['unread'] ?></i><?php endif; ?></span>
              <?php if (strpos((string)$c['phone'], 'lid') === 0): ?><span class="wx-tag off"><?= e(t('الرقم غير معروف')) ?></span><?php endif; ?>
              <?php if (!$line): ?><span class="wx-tag<?= $c['wss'] ? '' : ' off' ?>"><?= e($c['wss'] ? mb_substr($c['wss'], 0, 34) : t('غير مربوط')) ?></span><?php endif; ?>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    </aside>

    <section class="wx-main">
      <?php if ($phone === ''): ?>
        <div class="wx-empty">
          <span class="wx-big"><?= ui_icon('chat', 'w-10 h-10') ?></span>
          <h2><?= e($mine ? t('واتساب الشخصي') : ($curLine ? t('واتساب %s', $curLine['name']) : t('واتساب ungiz.com'))) ?></h2>
          <?php if ($mine): ?><p><?= e(t('هذه محادثاتك أنت من رقمك المربوط، ولا تظهر لزملائك في الشركة.')) ?></p><?php endif; ?>
          <p><?= e(t('اختر محادثة من القائمة لعرض الرسائل والرد عليها. الرسائل الجديدة تظهر هنا تلقائيًا.')) ?></p>
          <?php if ($nn): ?><span class="wx-num" dir="ltr">+<?= e($nn) ?></span><?php endif; ?>
          <div class="wx-keys"><span><kbd>/</kbd> <?= e(t('بحث')) ?></span><span><kbd>Esc</kbd> <?= e(t('إغلاق المحادثة')) ?></span><span><kbd>Enter</kbd> <?= e(t('إرسال')) ?></span></div>
        </div>
      <?php else: ?>
        <header class="wx-hd">
          <a href="<?= e(url($P, $L)) ?>" class="wx-back" aria-label="<?= e(t('رجوع')) ?>"><svg class="w-5 h-5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></a>
          <button type="button" class="wx-who" data-info><?= waa_av($title, $phone) ?><span><b><?= e($title) ?></b><small><?php if ($anon): ?><?= e(t('الرقم غير معروف')) ?><?php else: ?><span dir="ltr">+<?= e($phone) ?></span> · <?= e(t('انقر لمعلومات جهة الاتصال')) ?><?php endif; ?></small></span></button>
          <div class="wx-acts">
            <?php if (!$anon): ?><a class="wx-ib" target="_blank" rel="noopener" href="https://wa.me/<?= e($phone) ?>" aria-label="<?= e(t('فتح في واتساب')) ?>" title="<?= e(t('فتح في واتساب')) ?>"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M14 3h7v7h-2V6.4l-9.3 9.3-1.4-1.4L17.6 5H14zM5 5h6v2H5v12h12v-6h2v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg></a>
            <button type="button" class="wx-ib" data-copy="+<?= e($phone) ?>" aria-label="<?= e(t('نسخ الرقم')) ?>" title="<?= e(t('نسخ الرقم')) ?>"><?= ui_icon('copy', 'w-4 h-4') ?></button><?php endif; ?>
            <button type="button" class="wx-ib" data-info aria-label="<?= e(t('بيانات العميل')) ?>" title="<?= e(t('بيانات العميل')) ?>"><?= ui_icon('user', 'w-4 h-4') ?></button>
          </div>
        </header>
        <div class="wx-body">
          <div class="wx-msgs" id="wx-msgs">
            <?php $lastDay = ''; $prevRole = ''; foreach ($thread as $m): $first = $m['role'] !== $prevRole; $prevRole = $m['role']; $d = waa_date($m['created_at'], 'Y-m-d'); if ($d !== $lastDay): $lastDay = $d; ?>
              <div class="wx-day"><span><?= e($d === waa_date('now', 'Y-m-d') ? t('اليوم') : ($d === waa_date('-1 day', 'Y-m-d') ? t('أمس') : $d)) ?></span></div>
            <?php $first = true; endif; ?>
              <div class="wx-b <?= $first ? 'first ' : '' ?><?= $m['role'] === 'user' ? 'in' : 'out' ?><?= in_array($m['type'] ?? '', ['sticker'], true) ? ' bare' : '' ?><?= $m['role'] === 'staff' && !$line ? ' staff' : '' ?>">
                <?php if ($m['role'] !== 'user' && !$line && !isset($m['ts'])): ?><span class="wx-bw"><?= e($m['role'] === 'staff' ? t('فريق الدعم') : t('الوكيل')) ?></span><?php endif; ?>
                <?php $tp = $m['type'] ?? 'text'; $mu = ($tp !== 'text' && !empty($m['id'])) ? url($P, $L + ($line ? ['l' => $line] : []) + ['media' => $m['id']]) : ''; ?>
                <?php if ($tp === 'sticker' && $mu): ?><img class="wx-stk" src="<?= e($mu) ?>" loading="lazy" alt="<?= e(t('ملصق')) ?>">
                <?php elseif ($tp === 'image' && $mu): ?><a href="<?= e($mu) ?>" data-zoom><img class="wx-img" src="<?= e($mu) ?>" loading="lazy" alt="<?= e(t('صورة في المحادثة')) ?>"></a>
                <?php elseif ($tp === 'video' && $mu): ?><video class="wx-img" src="<?= e($mu) ?>" preload="none" controls playsinline></video>
                <?php elseif ($tp === 'audio' && $mu): ?><div class="wx-au" data-src="<?= e($mu) ?>"><button type="button" class="wx-play" aria-label="<?= e(t('تشغيل الرسالة الصوتية')) ?>"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></button><span class="wx-wave"><i style="--p:0%"></i></span><small class="wx-dur"><?= (int)($m['dur'] ?? 0) ? sprintf('%d:%02d', intdiv((int)$m['dur'], 60), (int)$m['dur'] % 60) : '0:00' ?></small><span class="wx-mic">🎤</span></div>
                <?php elseif ($tp === 'document' && $mu): ?><a class="wx-doc" href="<?= e($mu) ?>" target="_blank" rel="noopener"><span><?= ui_icon('file', 'w-5 h-5') ?></span><b dir="auto"><?= e(($m['file'] ?? '') ?: t('ملف')) ?></b></a>
                <?php endif; ?>
                <?php if (!empty($m['transcript'])): ?><div class="wx-tr" dir="auto"><?= e($m['transcript']) ?></div><?php endif; ?>
                <?php $cap = $tp === 'text' ? $m['body'] : (in_array($tp, ['image', 'video'], true) ? (string)$m['body'] : ''); if ($cap !== '' && !($tp !== 'text' && preg_match('/^(🎤|🖼️|📄|📎)/u', $cap))): ?><div dir="auto"><?= nl2br(e($cap)) ?></div><?php endif; ?>
                <small><?= e(waa_date($m['created_at'], 'H:i')) ?><?php if ($m['role'] !== 'user'): ?> <?= uc_wa_tick((int)($m['ack'] ?? 2), !empty($m['failed'])) ?><?php endif; ?></small>
              </div>
            <?php endforeach; ?>
            <?php if (!$thread): ?><div class="wx-day"><span><?= e(!empty($GLOBALS['uc_wa_err']) ? t('تعذّر تحميل الرسائل. ستُعاد المحاولة تلقائيًا.') : t('لا توجد رسائل بعد.')) ?></span></div><?php endif; ?>
            <span id="end"></span>
          </div>
          <button type="button" class="wx-down" id="wx-down" hidden aria-label="<?= e(t('إلى الأسفل')) ?>"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M7.4 8.6 12 13.2l4.6-4.6L18 10l-6 6-6-6z"/></svg></button>
          <aside class="wx-info" id="wx-info" hidden>
            <button type="button" class="wx-x" data-info aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
            <div class="wx-ic"><?= waa_av($title, $phone) ?><b><?= e($title) ?></b><small dir="<?= $anon ? 'auto' : 'ltr' ?>"><?= e($anon ? t('الرقم غير معروف') : '+' . $phone) ?></small></div>
            <?php if ($lead): ?>
              <dl class="wx-dl">
                <?php foreach ([t('المنصب') => $lead['title'], t('الشركة') => $lead['company'], t('الإيميل') => $lead['email'], t('الدولة') => $lead['country'], t('مساحة العمل') => $lead['ws']] as $k => $v): if (trim((string)$v) === '') continue; ?>
                  <dt><?= e($k) ?></dt><dd dir="auto"><?= e($v) ?></dd>
                <?php endforeach; ?>
              </dl>
              <span class="wx-ok"><?= e(t('مسجّل في العملاء')) ?></span>
            <?php else: ?>
              <p class="wx-mut"><?= e($anon ? t('يخفي واتساب رقم صاحب هذه المحادثة. حين يُعرف تُضاف إلى محادثته تلقائيًا.') : t('هذا الرقم غير مسجّل في العملاء.')) ?></p>
            <?php endif; ?>
            <?php $idN = function ($p) { return strpos((string)$p, 'lid') === 0 ? t('الرقم غير معروف') : '+' . $p; };
            if (count($members) > 1): ?><div class="wx-jn"><b><?= e(t('محادثات الشخص نفسه')) ?></b>
              <?php foreach ($members as $mb): ?><div><span dir="ltr"><?= e($idN($mb)) ?></span><?php if ((string)$mb === $phone): ?><small><?= e(t('الأساسية')) ?></small><?php elseif ($mine): ?><form method="post" data-no-ajax data-confirm="<?= e(t('ستظهر رسائل %s في محادثة وحدها. لا تُحذف أي رسالة.', $idN($mb))) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="split"><input type="hidden" name="l" value="<?= e((string)$line) ?>"><input type="hidden" name="a" value="<?= e($phone) ?>"><input type="hidden" name="b" value="<?= e((string)$mb) ?>"><button class="link"><?= e(t('فصل المحادثة')) ?></button></form><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
            <?php if ($mine && $others): ?><details class="wx-jn"><summary><?= e(t('دمج مع محادثة أخرى')) ?></summary>
              <form method="post" data-no-ajax data-confirm="<?= e(t('ستظهر رسائل المحادثتين معًا هنا. واتساب على هاتفك لا يتغير، ويمكنك الفصل لاحقًا.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="join"><input type="hidden" name="l" value="<?= e((string)$line) ?>"><input type="hidden" name="a" value="<?= e($phone) ?>">
                <p class="wx-mut"><?= e(t('ادمج محادثتين للشخص نفسه فقط.')) ?></p>
                <input type="search" class="input" data-jq aria-label="<?= e(t('بحث بالاسم أو الرقم')) ?>" placeholder="<?= e(t('بحث بالاسم أو الرقم')) ?>">
                <div class="wx-jl"><?php foreach ($others as $o): ?><label data-k="<?= e(mb_strtolower($o['name'] . ' ' . $o['id'])) ?>"><input type="radio" name="b" required value="<?= e((string)$o['id']) ?>"><span><b dir="auto"><?= e($o['name'] ?: t('جهة اتصال بلا اسم')) ?></b><small dir="ltr"><?= e($idN($o['id'])) ?></small></span></label><?php endforeach; ?></div>
                <button class="btn-primary !text-sm"><?= e(t('دمج')) ?></button></form></details><?php endif; ?>
            <?php if (!empty($cur['wss'])): ?><p class="wx-mut"><?= e(t('مربوط بـ')) ?> <b><?= e($cur['wss']) ?></b></p><?php endif; ?>
          </aside>
        </div>
        <?php if ($anon): ?><p class="wx-cmp wx-noreply" role="note"><?= e(t('لا يكشف واتساب رقم صاحب هذه المحادثة، فالرد عليها من هاتفك.')) ?></p><?php else: ?>
        <form method="post" class="wx-cmp" id="wx-cmp">
          <?= csrf_field() ?><input type="hidden" name="action" value="send"><?php $sTo = array_values(array_filter($members, function ($p) { return strpos((string)$p, 'lid') !== 0; })); if (count($sTo) > 1): ?><label class="wx-to"><?= e(t('الرد إلى')) ?> <select name="phone" dir="ltr"><?php foreach ($sTo as $p): ?><option value="<?= e((string)$p) ?>"<?= (string)$p === (string)$replyTo ? ' selected' : '' ?>>+<?= e((string)$p) ?></option><?php endforeach; ?></select></label><?php else: ?><input type="hidden" name="phone" value="<?= e($phone) ?>"><?php endif; ?><input type="hidden" name="l" value="<?= e((string)$line) ?>">
          <div class="wx-qr" id="wx-qr"></div><div class="wx-emo" id="wx-emo"></div>
          <div class="wx-row">
            <button type="button" class="wx-ib" id="wx-ebtn" aria-label="<?= e(t('رموز تعبيرية')) ?>" title="<?= e(t('رموز تعبيرية')) ?>"><svg viewBox="0 0 24 24" width="24" height="24"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm-3.5-9a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm7 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zM12 17.5a5.5 5.5 0 0 0 5-3.2H7a5.5 5.5 0 0 0 5 3.2z"/></svg></button>
            <button type="button" class="wx-ib" id="wx-qbtn" aria-label="<?= e(t('ردود سريعة')) ?>" title="<?= e(t('ردود سريعة')) ?>"><?= ui_icon('zap', 'w-5 h-5') ?></button>
            <textarea name="text" rows="1" dir="auto" required maxlength="4096" aria-label="<?= e(t('نص الرسالة')) ?>" placeholder="<?= e($mine ? t('اكتب ردًّا يُرسل من رقمك الشخصي…') : ($curLine ? t('اكتب ردًّا يُرسل من رقم %s…', $curLine['name']) : t('اكتب ردًّا يُرسل من رقم ungiz.com…'))) ?>"></textarea>
            <button class="wx-send" aria-label="<?= e(t('إرسال')) ?>"><svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M3.4 20.4 21 12 3.4 3.6 3.4 10l12 2-12 2z"/></svg></button>
          </div>
        </form>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  </div>
  <script src="<?= e(base_url() . '/assets/admin-wa.js?v=' . asset_v('assets/admin-wa.js')) ?>" defer></script>
<?php });
