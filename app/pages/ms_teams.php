<?php
/** Teams: محادثات العضو في Microsoft Teams بحسابه هو. القراءة والرد من هنا، ولا يُحفظ شيء في المنصة */
$uid = (int)(current_user()['id'] ?? 0); $aj = is_string($_GET['ajax'] ?? null) ? $_GET['ajax'] : ''; $post = $_SERVER['REQUEST_METHOD'] === 'POST';
$out = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
header('Cache-Control: no-store, private');
if (!empty($_SESSION['impersonator'])) { $m = t('محادثات Teams لا تُفتح أثناء الدخول بحساب شخص آخر.'); if ($post || $aj !== '') $out(['error' => $m], 403); flash('error', $m); redirect(url('dashboard')); }
$s = function (array $a, string $k): string { return is_string($a[$k] ?? null) ? $a[$k] : ''; };
$safe = function (callable $f) use ($out) { try { $out(['ok' => true] + $f()); } catch (RuntimeException $e) { $out(['error' => $e->getMessage(), 'off' => $e->getCode() === 401, 'maybe' => $e->getCode() === 1]); } catch (Throwable $e) { error_log('ms_teams: ' . get_class($e)); $out(['error' => t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')]); } };
if ($post) {
    $act = $s($_POST, 'action');
    if ($act === 'on') { try { $u = tm_on($uid); } catch (Throwable $e) { $out(['error' => $e->getMessage()]); } $out(['ok' => true, 'url' => $u]); }
    if ($act === 'off') { tm_forget($uid); log_activity('account.teams_off', 'Microsoft Teams'); $out(['ok' => true]); }
    if ($act !== 'send') $out(['error' => t('طلب غير صحيح.')]);
    $nc = $s($_POST, 'nonce'); if (!preg_match('/^[a-z0-9]{12,40}$/', $nc)) $out(['error' => t('طلب غير صحيح.')]);
    if (isset($_SESSION['tm_sent'][$nc])) $out(['error' => t('انقطع الاتصال أثناء الإرسال، وقد تكون الرسالة وصلت. حدّث المحادثة قبل أن تعيد الإرسال.'), 'maybe' => true]); // الضغطة نفسها لا تُرسل مرتين
    $lg = array_filter((array)($_SESSION['tm_log'] ?? []), function ($x) { return $x > time() - 60; }); if (count($lg) >= 20) $out(['error' => t('أرسلت رسائل كثيرة خلال دقيقة. انتظر قليلًا ثم حاول مرة أخرى.')]);
    $_SESSION['tm_sent'] = array_slice((array)($_SESSION['tm_sent'] ?? []), -30, null, true) + [$nc => 1]; $_SESSION['tm_log'] = array_merge(array_values($lg), [time()]);
    ignore_user_abort(true); session_write_close(); $safe(function () use ($uid, $s) { return ['m' => tm_send($uid, $s($_POST, 'id'), $s($_POST, 'text'))]; });
}
if ($aj !== '') { session_write_close(); if ($aj === 'chats') $safe(function () use ($uid, $s) { return tm_chats($uid, $s($_GET, 'skip')); }); if ($aj === 'chat') $safe(function () use ($uid, $s) { return tm_messages($uid, $s($_GET, 'id'), $s($_GET, 'skip')); }); $out(['error' => t('طلب غير صحيح.')], 400); }
$me = tm_get($uid); $rdy = uc_ms_ready();
$T = ['csrf' => csrf_token(), 'ws' => (int)ws('id'), 'err' => t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.'), 'retry' => t('حاول مرة أخرى'), 'none' => t('لا توجد محادثات في Teams.'), 'nof' => t('لا توجد محادثات مطابقة ضمن ما حُمّل.'), 'more' => t('عرض المزيد'), 'old' => t('عرض رسائل أقدم'), 'un' => t('غير مقروءة'), 'empty' => t('لا رسائل في هذه المحادثة.'), 'del' => t('حُذفت هذه الرسالة.'), 'ed' => t('عُدّلت'), 'img' => t('صورة. افتح المحادثة في Teams لعرضها.'), 'you' => t('أنت'), 'offq' => t('هل تريد إلغاء ربط Teams؟ لن تتأثر محادثاتك ولا ربط بريدك.'), 'offb' => t('إلغاء الربط'), 'open' => t('فتح في Teams'), 'send' => t('إرسال'), 'unsure' => t('انقطع الاتصال أثناء الإرسال، وقد تكون الرسالة وصلت. حدّث المحادثة قبل أن تعيد الإرسال.'), 'copied' => t('نُسخ الرابط.')];
render('Teams', 'ms_teams', function () use ($me, $rdy, $T) { ?>
  <div class="ui-head"><div><h1>Teams</h1><p><?php if ($me): ?><bdi dir="ltr"><?= e($me['email']) ?></bdi> · <?php endif; ?><?= e(t('محادثاتك في Microsoft Teams. لا يراها غيرك، ولا نحفظها في المنصة.')) ?></p></div>
    <?php if ($me): ?><div class="flex gap-2 flex-wrap"><button type="button" class="btn-ghost" data-tm-off><?= e(t('إلغاء الربط')) ?></button><button type="button" class="btn-ghost" data-tm-re><?= e(t('تحديث')) ?></button></div><?php endif; ?></div>
  <div id="tm" data-private data-u="<?= e(url('ms_teams')) ?>">
  <?php if (!$me && !$rdy): ?>
    <div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('chat', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('يحتاج Teams إلى تكامل Microsoft 365 في شركتك أولًا.')) ?></div><?php if (can('integrations.manage')): ?><a class="btn-primary mt-3" href="<?= e(url('connectors')) ?>#microsoft"><?= e(t('ربط Microsoft 365')) ?></a><?php else: ?><p class="mi-mu mt-2"><?= e(t('اطلب من مدير شركتك في المنصة تفعيله.')) ?></p><?php endif; ?></div></div>
  <?php elseif (!$me): ?>
    <div class="card tm-set"><h2><?= e(t('اربط حسابك في Teams')) ?></h2><p><?= e(t('اقرأ محادثاتك ورد عليها من هنا. نطلب قراءة المحادثات والإرسال فيها باسمك، ولا نرسل شيئًا إلا بضغطة منك.')) ?></p><button type="button" class="btn-primary" data-tm-on><?= e(t('ربط Teams')) ?></button><p class="mi-er" role="alert" hidden></p>
      <details><summary><?= e(t('هل طلبت Microsoft موافقة المسؤول؟')) ?></summary><p><?= e(t('أرسل هذا الرابط إلى مسؤول Microsoft 365 في شركتك ليوافق مرة واحدة للجميع، أو افتحه إن كنت المسؤول.')) ?></p><div class="flex flex-wrap gap-2"><button type="button" class="btn-ghost" data-tm-copy="<?= e(tm_admin_url()) ?>"><?= e(t('نسخ رابط الموافقة')) ?></button><a class="btn-ghost" href="<?= e(tm_admin_url()) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('فتح صفحة الموافقة')) ?></a></div></details></div>
  <?php else: ?>
    <div class="tm-w"><section class="card tm-l" aria-label="<?= e(t('المحادثات')) ?>"><div class="tm-f"><input type="search" class="input" dir="auto" placeholder="<?= e(t('ابحث بالاسم أو آخر رسالة')) ?>" aria-label="<?= e(t('ابحث بالاسم أو آخر رسالة')) ?>"><div class="mi-seg" role="group" aria-label="<?= e(t('تصفية المحادثات')) ?>"><?php foreach (['' => t('الكل'), 'u' => t('غير مقروءة'), 'group' => t('مجموعات'), 'meeting' => t('اجتماعات')] as $k => $l): ?><button type="button" data-k="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>"><?= e($l) ?></button><?php endforeach; ?></div></div><div class="tm-i" aria-busy="true"></div></section>
      <section class="card tm-c" aria-label="<?= e(t('المحادثة')) ?>"><div class="ds-state tm-0"><div class="ds-state-ico"><?= ui_icon('chat', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('اختر محادثة لقراءتها والرد عليها.')) ?></div></div>
        <div class="tm-v" hidden><header><button type="button" class="btn-ghost tm-b"><?= e(t('المحادثات')) ?></button><h2 dir="auto" tabindex="-1"></h2><a class="btn-ghost" target="_blank" rel="noopener noreferrer" hidden><?= e(t('فتح في Teams')) ?></a></header><div class="tm-m" tabindex="0" role="log" aria-label="<?= e(t('الرسائل')) ?>"></div>
          <form data-no-ajax novalidate><p class="mi-er" role="alert" hidden></p><div><textarea class="input" rows="2" maxlength="8000" dir="auto" aria-label="<?= e(t('اكتب ردك')) ?>" placeholder="<?= e(t('اكتب ردك')) ?>"></textarea><button class="btn-primary"><?= e(t('إرسال')) ?></button></div></form></div></section></div>
    <p class="mi-mu tm-n"><?= e(t('قراءة المحادثة هنا لا تجعلها مقروءة في Teams. تُحدَّث المحادثات عند العودة إلى الصفحة أو بزر «تحديث».')) ?></p>
  <?php endif; ?>
  <script type="application/json" id="tm-j"><?= json_encode($T, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?></script></div>
  <script src="<?= e(base_url() . '/assets/ms-teams.js?v=' . asset_v('assets/ms-teams.js')) ?>" defer></script>
<?php }, ['hideTitle' => true]);
