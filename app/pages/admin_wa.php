<?php
/** إدارة المنصة: محادثات وكيل AIPush على واتساب (مثل صندوق واتساب في vital) */
$phone = preg_replace('/\D+/', '', (string)($_GET['c'] ?? ''));
$mine = (int)($GLOBALS['wa_mine'] ?? 0); $P = $mine ? 'my_wa' : 'admin_wa';
$line = $mine ?: (int)($_GET['l'] ?? 0); // 0 = رقم AIPush، وإلا رقم مستخدم مربوط
$lines = function_exists('uc_wa_lines') ? uc_wa_lines() : [];
if ($mine) $lines = array_values(array_filter($lines, function ($l) use ($mine) { return $l['uid'] === $mine; }));
$curLine = null; foreach ($lines as $ln) if ($ln['uid'] === $line) $curLine = $ln; if (!$curLine) { if ($mine) { flash('error', t('اربط واتسابك من «حسابي» أولًا.')); redirect(url('account') . '#uc'); } $line = 0; }

$aiInst = (string)setting('wa_agent_instance', '');
if (!empty($_GET['media']) && ($line || ($aiInst !== '' && !$mine))) {
    $md = uc_wa_media($line ?: $aiInst, (string)$_GET['media']);
    if (!$md) { http_response_code(404); exit; }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $md['mime']); header('Content-Length: ' . strlen($md['bytes'])); header('Cache-Control: private, max-age=604800'); header('Accept-Ranges: none'); echo $md['bytes']; exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send') {
    $to = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? ''));
    $txt = trim((string)($_POST['text'] ?? ''));
    if ($to !== '' && $txt !== '') {
        $ll = $mine ?: (int)($_POST['l'] ?? 0);
        try { if ($ll) { uc_wa_send($ll, $to, $txt); log_activity('admin.wa_send_line', $ll . ' ' . $to); } else { wa_agent_send($to, $txt, 'staff'); log_activity('admin.wa_send', $to); } }
        catch (Throwable $e) { flash('error', t('تعذّر الإرسال:') . ' ' . mb_substr($e->getMessage(), 0, 200)); }
    }
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') { header('Content-Type: application/json'); $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); echo json_encode(['ok' => !$f || ($f['type'] ?? '') !== 'error', 'error' => $f['msg'] ?? ($f['message'] ?? '')], JSON_UNESCAPED_UNICODE); exit; }
    redirect(url($P, array_filter(['c' => $to, 'l' => $mine ? 0 : (int)($_POST['l'] ?? 0)])) . '#end');
}

$q = trim((string)($_GET['q'] ?? ''));
$onlyUnread = !empty($_GET['u']);
if ($line) {
    $raw = uc_wa_chats($line, $q); $jidOf = []; foreach ($raw as $rc) $jidOf[$rc['phone']] = $rc['jid'];
    if ($phone !== '' && !isset($jidOf[$phone])) foreach (uc_wa_chats($line) as $rc) $jidOf[$rc['phone']] = $rc['jid'];
    $convs = array_map(function ($c) { return ['phone' => $c['phone'], 'name' => $c['name'], 'body' => $c['body'], 'role' => $c['fromMe'] ? 'staff' : 'user', 'failed' => 0, 'wss' => '', 'created_at' => date('Y-m-d H:i:s', $c['ts']), 'unread' => $c['unread']]; }, $raw);
    if ($onlyUnread) $convs = array_values(array_filter($convs, function ($c) { return $c['unread'] > 0; }));
    $thread = $phone !== '' ? array_map(function ($m) { return $m + ['failed' => 0, 'created_at' => date('Y-m-d H:i:s', $m['ts'] ?: time())]; }, uc_wa_messages($line, $jidOf[$phone] ?? $phone)) : [];
} else {
$convs = wa_agent_convs($q, $onlyUnread);
$thread = $phone !== '' ? wa_agent_thread($phone) : [];
// وسائط رقم AIPush: نطابق رسائل القاعدة مع رسائل الخادم بمعرّف الرسالة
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
$lead = null;
if ($phone !== '') { try { $st = db()->prepare("SELECT l.id, l.name, l.title, l.company, l.email, l.country, l.workspace_id, w.name AS ws FROM crm_leads l LEFT JOIN workspaces w ON w.id = l.workspace_id WHERE REPLACE(REPLACE(REPLACE(l.phone,'+',''),' ',''),'-','') LIKE ? ORDER BY l.id DESC LIMIT 1"); $st->execute(['%' . substr($phone, -9)]); $lead = $st->fetch() ?: null; } catch (Throwable $e) {} }
$unreadAll = 0; foreach ($convs as $c) $unreadAll += (int)$c['unread'];

function waa_time(string $dt): string
{
    $ts = strtotime($dt); if (!$ts) return '';
    if (date('Y-m-d', $ts) === date('Y-m-d')) return date('H:i', $ts);
    if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day'))) return t('أمس');
    return date('Y/m/d', $ts);
}
function waa_av(?string $name, string $phone): string
{
    $n = trim((string)$name); $ch = $n !== '' ? mb_substr($n, 0, 1) : mb_substr($phone, -2);
    $pal = ['#22c55e', '#0ea5e9', '#f59e0b', '#14b8a6', '#8b5cf6', '#ef4444']; $c = $pal[crc32($phone) % count($pal)];
    return '<span class="waa-av" style="background:' . $c . '">' . e($ch) . '</span>';
}

render($mine ? t('واتساب الشخصي') : t('محادثات واتساب'), $P, function () use ($mine, $P, $convs, $thread, $phone, $cur, $q, $onlyUnread, $cfg, $lines, $line, $curLine, $lead, $unreadAll) { $L = ($line && !$mine) ? ['l' => $line] : []; $title = ($cur['name'] ?? '') ?: ($lead['name'] ?? '') ?: '+' . $phone; ?>
  <div class="wx<?= $phone !== '' ? ' has-c' : '' ?><?= $mine ? ' mine' : '' ?>" id="wx" data-line="<?= (int)$line ?>">
    <?php if (!$mine): ?><nav class="wx-rail" aria-label="<?= e(t('الأرقام')) ?>">
      <a href="<?= e(url('admin_wa')) ?>" class="wx-ln<?= !$line ? ' on' : '' ?>" title="<?= e('AIPush' . ($cfg['number'] !== '' ? ' · +' . $cfg['number'] : '')) ?>"><span class="wx-lav wx-lav-ai">AI</span><i class="wx-dot on"></i></a>
      <?php foreach ($lines as $ln): ?>
        <a href="<?= $ln['open'] ? e(url('admin_wa', ['l' => $ln['uid']])) : '#' ?>" class="wx-ln<?= $line === $ln['uid'] ? ' on' : '' ?><?= $ln['open'] ? '' : ' off' ?>" title="<?= e($ln['name'] . ($ln['number'] ? ' · +' . $ln['number'] : '') . ($ln['ws'] ? ' · ' . $ln['ws'] : '') . ($ln['open'] ? '' : ' · ' . t('غير متصل'))) ?>"><?= waa_av($ln['name'], (string)$ln['uid']) ?><i class="wx-dot<?= $ln['open'] ? ' on' : '' ?>"></i></a>
      <?php endforeach; ?>
    </nav><?php endif; ?>

    <aside class="wx-side">
      <div class="wx-sh">
        <div class="wx-sh-t"><div><h1><?= e(t('المحادثات')) ?></h1><small><?= e($curLine ? $curLine['name'] . ($curLine['ws'] ? ' · ' . $curLine['ws'] : '') : 'AIPush') ?><?php $nn = $curLine ? $curLine['number'] : $cfg['number']; if ($nn): ?> · <span dir="ltr">+<?= e($nn) ?></span><?php endif; ?></small></div>
          <?php if ($unreadAll): ?><span class="wx-badge"><?= (int)$unreadAll ?></span><?php endif; ?></div>
        <form class="wx-search" method="get" onsubmit="return false">
          <?= ui_icon('search', 'w-4 h-4') ?><input id="wx-q" value="<?= e($q) ?>" placeholder="<?= e(t('بحث بالاسم أو الرقم')) ?>" autocomplete="off">
        </form>
        <div class="wx-tabs">
          <a href="<?= e(url($P, $L)) ?>" class="<?= !$onlyUnread ? 'on' : '' ?>"><?= e(t('الكل')) ?></a>
          <a href="<?= e(url($P, $L + ['u' => 1])) ?>" class="<?= $onlyUnread ? 'on' : '' ?>"><?= e(t('غير مقروءة')) ?><?php if ($unreadAll): ?> <b><?= (int)$unreadAll ?></b><?php endif; ?></a>
        </div>
      </div>
      <div class="wx-list" id="wx-list">
        <?php if (!$convs): ?><div class="wx-none"><?= ui_icon('chat', 'w-8 h-8') ?><p><?= e(t('لا توجد محادثات بعد.')) ?></p></div><?php endif; ?>
        <?php foreach ($convs as $c): ?>
          <a href="<?= e(url($P, $L + ['c' => $c['phone']])) ?>" class="wx-it<?= $c['phone'] === $phone ? ' on' : '' ?><?= (int)$c['unread'] > 0 ? ' un' : '' ?>" data-k="<?= e(mb_strtolower(($c['name'] ?? '') . ' ' . $c['phone'] . ' ' . ($c['wss'] ?? ''))) ?>">
            <?= waa_av($c['name'], $c['phone']) ?>
            <span class="wx-mid">
              <span class="wx-r1"><b><?= e($c['name'] ?: '+' . $c['phone']) ?></b><small><?= e(waa_time($c['created_at'])) ?></small></span>
              <span class="wx-r2"><span class="wx-last"><?= $c['role'] !== 'user' ? ($c['failed'] ? '<i class="waa-x">!</i> ' : '' . uc_wa_tick(2) . ' ') : '' ?><?= e(mb_substr(preg_replace('/\s+/', ' ', (string)$c['body']), 0, 70)) ?></span><?php if ((int)$c['unread'] > 0): ?><i class="wx-n"><?= (int)$c['unread'] ?></i><?php endif; ?></span>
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
          <h2><?= e($curLine ? t('واتساب %s', $curLine['name']) : t('واتساب AIPush')) ?></h2>
          <p><?= e(t('اختر محادثة من القائمة لعرض الرسائل والرد عليها. الرسائل الجديدة تظهر هنا تلقائيًا.')) ?></p>
          <?php if ($nn): ?><span class="wx-num" dir="ltr">+<?= e($nn) ?></span><?php endif; ?>
          <div class="wx-keys"><span><kbd>/</kbd> <?= e(t('بحث')) ?></span><span><kbd>Esc</kbd> <?= e(t('إغلاق المحادثة')) ?></span><span><kbd>Enter</kbd> <?= e(t('إرسال')) ?></span></div>
        </div>
      <?php else: ?>
        <header class="wx-hd">
          <a href="<?= e(url($P, $L)) ?>" class="wx-back" aria-label="<?= e(t('رجوع')) ?>">→</a>
          <button type="button" class="wx-who" data-info><?= waa_av($title, $phone) ?><span><b><?= e($title) ?></b><small><span dir="ltr">+<?= e($phone) ?></span> · <?= e(t('انقر لمعلومات جهة الاتصال')) ?></small></span></button>
          <div class="wx-acts">
            <a class="wx-ib" target="_blank" rel="noopener" href="https://wa.me/<?= e($phone) ?>" title="<?= e(t('فتح في واتساب')) ?>"><svg viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M14 3h7v7h-2V6.4l-9.3 9.3-1.4-1.4L17.6 5H14zM5 5h6v2H5v12h12v-6h2v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg></a>
            <button type="button" class="wx-ib" data-copy="+<?= e($phone) ?>" title="<?= e(t('نسخ الرقم')) ?>"><?= ui_icon('copy', 'w-4 h-4') ?></button>
            <button type="button" class="wx-ib" data-info title="<?= e(t('بيانات العميل')) ?>"><?= ui_icon('user', 'w-4 h-4') ?></button>
          </div>
        </header>
        <div class="wx-body">
          <div class="wx-msgs" id="wx-msgs">
            <?php $lastDay = ''; $prevRole = ''; foreach ($thread as $m): $first = $m['role'] !== $prevRole; $prevRole = $m['role']; $d = date('Y-m-d', strtotime($m['created_at'])); if ($d !== $lastDay): $lastDay = $d; ?>
              <div class="wx-day"><span><?= e($d === date('Y-m-d') ? t('اليوم') : ($d === date('Y-m-d', strtotime('-1 day')) ? t('أمس') : $d)) ?></span></div>
            <?php $first = true; endif; ?>
              <div class="wx-b <?= $first ? 'first ' : '' ?><?= $m['role'] === 'user' ? 'in' : 'out' ?><?= in_array($m['type'] ?? '', ['sticker'], true) ? ' bare' : '' ?><?= $m['role'] === 'staff' && !$line ? ' staff' : '' ?>">
                <?php if ($m['role'] !== 'user' && !$line): ?><span class="wx-bw"><?= e($m['role'] === 'staff' ? t('فريق الدعم') : t('الوكيل')) ?></span><?php endif; ?>
                <?php $tp = $m['type'] ?? 'text'; $mu = ($tp !== 'text' && !empty($m['id'])) ? url($P, $L + ($line ? ['l' => $line] : []) + ['media' => $m['id']]) : ''; ?>
                <?php if ($tp === 'sticker' && $mu): ?><img class="wx-stk" src="<?= e($mu) ?>" loading="lazy" alt="sticker">
                <?php elseif ($tp === 'image' && $mu): ?><a href="<?= e($mu) ?>" data-zoom><img class="wx-img" src="<?= e($mu) ?>" loading="lazy" alt=""></a>
                <?php elseif ($tp === 'video' && $mu): ?><video class="wx-img" src="<?= e($mu) ?>" preload="none" controls playsinline></video>
                <?php elseif ($tp === 'audio' && $mu): ?><div class="wx-au" data-src="<?= e($mu) ?>"><button type="button" class="wx-play" aria-label="play"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M8 5v14l11-7z"/></svg></button><span class="wx-wave"><i style="--p:0%"></i></span><small class="wx-dur"><?= (int)($m['dur'] ?? 0) ? sprintf('%d:%02d', intdiv((int)$m['dur'], 60), (int)$m['dur'] % 60) : '0:00' ?></small><span class="wx-mic">🎤</span></div>
                <?php elseif ($tp === 'document' && $mu): ?><a class="wx-doc" href="<?= e($mu) ?>" target="_blank" rel="noopener"><span>📄</span><b dir="auto"><?= e(($m['file'] ?? '') ?: t('ملف')) ?></b></a>
                <?php endif; ?>
                <?php if (!empty($m['transcript'])): ?><div class="wx-tr" dir="auto"><?= e($m['transcript']) ?></div><?php endif; ?>
                <?php $cap = $tp === 'text' ? $m['body'] : (in_array($tp, ['image', 'video'], true) ? (string)$m['body'] : ''); if ($cap !== '' && !($tp !== 'text' && preg_match('/^(🎤|🖼️|📄|📎)/u', $cap))): ?><div dir="auto"><?= nl2br(e($cap)) ?></div><?php endif; ?>
                <small><?= e(date('H:i', strtotime($m['created_at']))) ?><?php if ($m['role'] !== 'user'): ?> <?= uc_wa_tick((int)($m['ack'] ?? 2), !empty($m['failed'])) ?><?php endif; ?></small>
              </div>
            <?php endforeach; ?>
            <?php if (!$thread): ?><div class="wx-day"><span><?= e(t('لا توجد رسائل بعد.')) ?></span></div><?php endif; ?>
            <span id="end"></span>
          </div>
          <button type="button" class="wx-down" id="wx-down" hidden aria-label="<?= e(t('إلى الأسفل')) ?>"><svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M7.4 8.6 12 13.2l4.6-4.6L18 10l-6 6-6-6z"/></svg></button>
          <aside class="wx-info" id="wx-info" hidden>
            <button type="button" class="wx-x" data-info aria-label="<?= e(t('إغلاق')) ?>">✕</button>
            <div class="wx-ic"><?= waa_av($title, $phone) ?><b><?= e($title) ?></b><small dir="ltr">+<?= e($phone) ?></small></div>
            <?php if ($lead): ?>
              <dl class="wx-dl">
                <?php foreach ([t('المنصب') => $lead['title'], t('الشركة') => $lead['company'], t('الإيميل') => $lead['email'], t('الدولة') => $lead['country'], t('مساحة العمل') => $lead['ws']] as $k => $v): if (trim((string)$v) === '') continue; ?>
                  <dt><?= e($k) ?></dt><dd dir="auto"><?= e($v) ?></dd>
                <?php endforeach; ?>
              </dl>
              <span class="wx-ok"><?= e(t('مسجّل في العملاء')) ?></span>
            <?php else: ?>
              <p class="wx-mut"><?= e(t('هذا الرقم غير مسجّل في العملاء.')) ?></p>
            <?php endif; ?>
            <?php if (!empty($cur['wss'])): ?><p class="wx-mut"><?= e(t('مربوط بـ')) ?> <b><?= e($cur['wss']) ?></b></p><?php endif; ?>
          </aside>
        </div>
        <form method="post" class="wx-cmp" id="wx-cmp">
          <?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="phone" value="<?= e($phone) ?>"><input type="hidden" name="l" value="<?= (int)$line ?>">
          <div class="wx-qr" id="wx-qr"></div><div class="wx-emo" id="wx-emo"></div>
          <div class="wx-row">
            <button type="button" class="wx-ib" id="wx-ebtn" title="<?= e(t('رموز تعبيرية')) ?>"><svg viewBox="0 0 24 24" width="24" height="24"><path fill="currentColor" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm-3.5-9a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm7 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zM12 17.5a5.5 5.5 0 0 0 5-3.2H7a5.5 5.5 0 0 0 5 3.2z"/></svg></button>
            <button type="button" class="wx-ib" id="wx-qbtn" title="<?= e(t('ردود سريعة')) ?>">⚡</button>
            <textarea name="text" rows="1" dir="auto" required placeholder="<?= e($curLine ? t('اكتب ردًّا يُرسل من رقم %s…', $curLine['name']) : t('اكتب ردًّا يُرسل من رقم AIPush…')) ?>"></textarea>
            <button class="wx-send" aria-label="<?= e(t('إرسال')) ?>"><svg viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M3.4 20.4 21 12 3.4 3.6 3.4 10l12 2-12 2z"/></svg></button>
          </div>
        </form>
      <?php endif; ?>
    </section>
  </div>
  <script src="<?= e(base_url() . '/assets/admin-wa.js?v=' . asset_v('assets/admin-wa.js')) ?>" defer></script>
<?php });
