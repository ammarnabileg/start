<?php
/** إدارة المنصة: محادثات وكيل AIPush على واتساب (مثل صندوق واتساب في vital) */
$phone = preg_replace('/\D+/', '', (string)($_GET['c'] ?? ''));
$line = (int)($_GET['l'] ?? 0); // 0 = رقم AIPush، وإلا رقم مستخدم مربوط
$lines = function_exists('uc_wa_lines') ? uc_wa_lines() : [];
$curLine = null; foreach ($lines as $ln) if ($ln['uid'] === $line) $curLine = $ln; if (!$curLine) $line = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send') {
    $to = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? ''));
    $txt = trim((string)($_POST['text'] ?? ''));
    if ($to !== '' && $txt !== '') {
        $ll = (int)($_POST['l'] ?? 0);
        try { if ($ll) { uc_wa_send($ll, $to, $txt); log_activity('admin.wa_send_line', $ll . ' ' . $to); } else { wa_agent_send($to, $txt, 'staff'); log_activity('admin.wa_send', $to); } }
        catch (Throwable $e) { flash('error', t('تعذّر الإرسال:') . ' ' . mb_substr($e->getMessage(), 0, 200)); }
    }
    redirect(url('admin_wa', array_filter(['c' => $to, 'l' => (int)($_POST['l'] ?? 0)])) . '#end');
}

$q = trim((string)($_GET['q'] ?? ''));
$onlyUnread = !empty($_GET['u']);
if ($line) {
    $convs = array_map(function ($c) { return ['phone' => $c['phone'], 'name' => $c['name'], 'body' => $c['body'], 'role' => $c['fromMe'] ? 'staff' : 'user', 'failed' => 0, 'wss' => '', 'created_at' => date('Y-m-d H:i:s', $c['ts']), 'unread' => $c['unread']]; }, uc_wa_chats($line, $q));
    if ($onlyUnread) $convs = array_values(array_filter($convs, function ($c) { return $c['unread'] > 0; }));
    $thread = $phone !== '' ? array_map(function ($m) { return ['role' => $m['role'], 'body' => $m['body'], 'failed' => 0, 'created_at' => date('Y-m-d H:i:s', $m['ts'] ?: time())]; }, uc_wa_messages($line, $phone)) : [];
} else {
$convs = wa_agent_convs($q, $onlyUnread);
$thread = $phone !== '' ? wa_agent_thread($phone) : [];
}
$cur = null; foreach ($convs as $c) if ($c['phone'] === $phone) $cur = $c;
if ($phone !== '' && !$cur && !$line) { $all = wa_agent_convs(); foreach ($all as $c) if ($c['phone'] === $phone) $cur = $c; }
$cfg = wa_agent_cfg();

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

render(t('محادثات واتساب'), 'admin_wa', function () use ($convs, $thread, $phone, $cur, $q, $onlyUnread, $cfg, $lines, $line, $curLine) { $L = $line ? ['l' => $line] : []; ?>
  <div class="waa<?= $phone !== '' ? ' has-c' : '' ?>">
    <aside class="waa-side">
      <div class="waa-sh">
        <h1><?= e(t('المحادثات')) ?></h1>
        <?php if ($lines): ?><label class="waa-line"><span><?= e(t('الرقم')) ?></span><select onchange="location.href=this.value">
          <option value="<?= e(url('admin_wa')) ?>"<?= !$line ? ' selected' : '' ?>><?= e('AIPush' . ($cfg['number'] !== '' ? ' · +' . $cfg['number'] : '')) ?></option>
          <?php foreach ($lines as $ln): ?><option value="<?= e(url('admin_wa', ['l' => $ln['uid']])) ?>"<?= $line === $ln['uid'] ? ' selected' : '' ?><?= $ln['open'] ? '' : ' disabled' ?>><?= e($ln['name'] . ($ln['number'] ? ' · +' . $ln['number'] : '') . ($ln['ws'] ? ' · ' . $ln['ws'] : '') . ($ln['open'] ? '' : ' (' . t('غير متصل') . ')')) ?></option><?php endforeach; ?>
        </select></label><?php endif; ?>
        <form class="waa-f" method="get">
          <input type="hidden" name="p" value="admin_wa"><?php if ($line): ?><input type="hidden" name="l" value="<?= (int)$line ?>"><?php endif; ?>
          <a href="<?= e(url('admin_wa', $L)) ?>" class="waa-pill<?= !$onlyUnread ? ' on' : '' ?>"><?= e(t('الكل')) ?></a>
          <a href="<?= e(url('admin_wa', $L + ['u' => 1])) ?>" class="waa-pill<?= $onlyUnread ? ' on' : '' ?>"><?= e(t('غير مقروءة')) ?></a>
          <input name="q" value="<?= e($q) ?>" class="waa-q" placeholder="<?= e(t('بحث بالاسم أو الرقم أو الشركة')) ?>">
        </form>
      </div>
      <div class="waa-list">
        <?php if (!$convs): ?><p class="waa-none"><?= e(t('لا توجد محادثات بعد.')) ?></p><?php endif; ?>
        <?php foreach ($convs as $c): ?>
          <a href="<?= e(url('admin_wa', $L + ['c' => $c['phone']])) ?>" class="waa-it<?= $c['phone'] === $phone ? ' on' : '' ?>">
            <?= waa_av($c['name'], $c['phone']) ?>
            <span class="waa-mid">
              <b><?= e($c['name'] ?: '+' . $c['phone']) ?></b>
              <span class="waa-last"><?= $c['role'] !== 'user' ? ($c['failed'] ? '<i class="waa-x">!</i> ' : '✓ ') : '' ?><?= e(mb_substr(preg_replace('/\s+/', ' ', (string)$c['body']), 0, 70)) ?></span>
              <span class="waa-tags"><?php if ($line): ?><?php elseif ($c['wss']): ?><span class="waa-tag"><?= e(mb_substr($c['wss'], 0, 40)) ?></span><?php else: ?><span class="waa-tag off"><?= e(t('غير مربوط')) ?></span><?php endif; ?></span>
            </span>
            <span class="waa-end"><small><?= e(waa_time($c['created_at'])) ?></small><?php if ((int)$c['unread'] > 0): ?><i class="waa-n"><?= (int)$c['unread'] ?></i><?php endif; ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </aside>

    <section class="waa-main">
      <?php if ($phone === ''): ?>
        <div class="waa-empty">
          <span class="waa-big"><?= ui_icon('chat', 'w-10 h-10') ?></span>
          <h2><?= e($curLine ? t('واتساب %s', $curLine['name']) : t('واتساب AIPush')) ?></h2>
          <p><?= e(t('اختر محادثة من القائمة لعرض الرسائل والرد عليها. الرسائل الجديدة تظهر هنا تلقائيًا.')) ?></p>
          <?php $nn = $curLine ? $curLine['number'] : $cfg['number']; if ($nn !== ''): ?><span class="waa-num" dir="ltr">+<?= e($nn) ?></span><?php endif; ?>
        </div>
      <?php else: ?>
        <header class="waa-hd">
          <a href="<?= e(url('admin_wa', $L)) ?>" class="waa-back">→</a>
          <?= waa_av($cur['name'] ?? null, $phone) ?>
          <div class="min-w-0"><b><?= e(($cur['name'] ?? '') ?: '+' . $phone) ?></b>
            <small dir="ltr">+<?= e($phone) ?></small><?php if (!empty($cur['wss'])): ?><small> · <?= e($cur['wss']) ?></small><?php endif; ?></div>
          <a class="waa-open" target="_blank" rel="noopener" href="https://wa.me/<?= e($phone) ?>"><?= e(t('فتح في واتساب')) ?></a>
        </header>
        <div class="waa-msgs" id="waa-msgs">
          <?php $lastDay = ''; foreach ($thread as $m): $d = date('Y-m-d', strtotime($m['created_at'])); if ($d !== $lastDay): $lastDay = $d; ?>
            <div class="waa-day"><span><?= e($d === date('Y-m-d') ? t('اليوم') : ($d === date('Y-m-d', strtotime('-1 day')) ? t('أمس') : $d)) ?></span></div>
          <?php endif; ?>
            <div class="waa-b <?= $m['role'] === 'user' ? 'in' : 'out' ?><?= $m['role'] === 'staff' ? ' staff' : '' ?>">
              <?php if ($m['role'] !== 'user'): ?><span class="waa-who"><?= e($line ? ($curLine['name'] ?? '') : ($m['role'] === 'staff' ? t('فريق الدعم') : t('الوكيل'))) ?></span><?php endif; ?>
              <div dir="auto"><?= nl2br(e($m['body'])) ?></div>
              <small><?= e(date('H:i', strtotime($m['created_at']))) ?><?php if ($m['role'] !== 'user'): ?> <?= $m['failed'] ? '<i class="waa-x" title="' . e(t('فشل الإرسال')) . '">!</i>' : '✓' ?><?php endif; ?></small>
            </div>
          <?php endforeach; ?>
          <span id="end"></span>
        </div>
        <form method="post" class="waa-cmp">
          <?= csrf_field() ?><input type="hidden" name="action" value="send"><input type="hidden" name="phone" value="<?= e($phone) ?>"><input type="hidden" name="l" value="<?= (int)$line ?>">
          <textarea name="text" rows="2" dir="auto" required placeholder="<?= e($curLine ? t('اكتب ردًّا يُرسل من رقم %s…', $curLine['name']) : t('اكتب ردًّا يُرسل من رقم AIPush…')) ?>" onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();this.form.requestSubmit()}"></textarea>
          <button class="btn-primary"><?= e(t('إرسال')) ?></button>
        </form>
      <?php endif; ?>
    </section>
  </div>
  <script>
  (function () {
    var m = document.getElementById('waa-msgs'); if (m) m.scrollTop = m.scrollHeight;
    // تحديث تلقائي كل 15 ثانية ما لم يكن المستخدم يكتب
    setInterval(function () { var t = document.querySelector('.waa-cmp textarea'); if (document.hidden || (t && t.value.trim())) return; location.reload(); }, 15000);
  })();
  </script>
<?php });
