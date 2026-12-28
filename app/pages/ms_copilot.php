<?php
/** اسأل Copilot: أسئلة عن بريد العضو وملفاته واجتماعاته في Microsoft 365 برخصته هو */
$uid = (int)(current_user()['id'] ?? 0); $post = $_SERVER['REQUEST_METHOD'] === 'POST'; $act = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$out = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
header('Cache-Control: no-store, private');
if (!empty($_SESSION['impersonator'])) { $m = t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.'); if ($post) $out(['error' => $m], 403); flash('error', $m); redirect(url('dashboard')); }
if ($post) {
    if ($act === 'link') { if (!uc_ms_ready()) $out(['error' => t('لم تفعّل شركتك تكامل Microsoft بعد.')]); $out(['url' => mc_auth_url($uid)]); }
    if ($act === 'unlink') { mc_forget($uid); log_activity('account.copilot_off', 'Microsoft Copilot'); $out(['ok' => true]); }
    if ($act !== 'ask') $out(['error' => t('طلب غير صحيح.')]);
    $q = is_string($_POST['q'] ?? null) ? trim($_POST['q']) : ''; $cv = is_string($_POST['conv'] ?? null) ? $_POST['conv'] : '';
    if ($q === '') $out(['error' => t('اكتب سؤالك أولًا.')]); if (mb_strlen($q) > 4000) $out(['error' => t('السؤال طويل. الحد 4000 حرف.')]); if ($cv !== '' && !preg_match('/^[A-Za-z0-9_-]{8,120}$/', $cv)) $out(['error' => t('طلب غير صحيح.')]);
    session_write_close(); @set_time_limit(230); if (!ai_lock('mc', $uid, 0)) $out(['error' => t('ما زال Copilot يجيب عن سؤالك السابق. انتظر حتى يكتمل.')]);
    try { $r = ['ok' => true] + mc_ask($uid, $cv, $q, !empty($_POST['web'])); } catch (RuntimeException $e) { $r = ['error' => $e->getMessage()]; } catch (Throwable $e) { error_log('ms_copilot: ' . get_class($e)); $r = ['error' => t('تعذّر الحصول على رد من Copilot. حاول مرة أخرى.')]; }
    ai_unlock('mc', $uid); $out($r);
}
$me = mc_get($uid); $rdy = uc_ms_ready();
render(t('اسأل Copilot'), 'ms_copilot', function () use ($me, $rdy) { $T = ['csrf' => csrf_token(), 'ws' => (int)ws('id'), 'err' => t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.'), 'src' => t('المصادر'), 'copy' => t('نسخ'), 'copied' => t('نُسخ الرد.'), 'wait' => t('يبحث Copilot في بياناتك. قد يستغرق ذلك دقيقة.'), 'you' => t('أنت'), 'again' => t('إعادة المحاولة'), 'off' => t('لن تستطيع سؤال Copilot من هنا حتى تربط حسابك مرة أخرى. بريدك المربوط لا يتأثر.'), 'offb' => t('إلغاء الربط'), 'new' => t('ستُمسح هذه المحادثة من الصفحة. هل تريد البدء من جديد؟'), 'newb' => t('محادثة جديدة'), 'lc' => t('نُسخ الرابط.')]; ?>
  <div class="ui-head"><div><h1><?= e(t('اسأل Copilot')) ?></h1><p><?php if ($me): ?><bdi dir="ltr"><?= e($me['email']) ?></bdi> · <?php endif; ?><?= e(t('يجيب من بريدك وملفاتك واجتماعاتك في Microsoft 365، دون استهلاك رصيد الذكاء الاصطناعي في المنصة.')) ?></p></div>
    <?php if ($me): ?><div class="flex gap-2"><button type="button" class="btn-ghost" data-mc-off><?= e(t('إلغاء الربط')) ?></button><button type="button" class="btn-ghost" data-mc-new hidden><?= e(t('محادثة جديدة')) ?></button></div><?php endif; ?></div>
  <div id="mcp" data-private data-u="<?= e(url('ms_copilot')) ?>">
  <?php if (!$rdy && !$me): ?>
    <div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('plug', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('يحتاج Copilot إلى تكامل Microsoft 365 في شركتك أولًا.')) ?></div><?php if (can('integrations.manage')): ?><a class="btn-primary mt-3" href="<?= e(url('connectors')) ?>#microsoft"><?= e(t('ربط Microsoft 365')) ?></a><?php else: ?><p class="mc-mu mt-2"><?= e(t('اطلب من مدير شركتك في المنصة تفعيله.')) ?></p><?php endif; ?></div></div>
  <?php elseif (!$me): ?>
    <div class="card mcp-set"><ol>
      <li><b><?= e(t('رخصة Copilot')) ?></b><p><?= e(t('يجب أن تكون رخصة Microsoft 365 Copilot المدفوعة مخصصة لحسابك أنت.')) ?></p></li>
      <li><b><?= e(t('موافقة المسؤول، مرة واحدة للشركة كلها')) ?></b><p><?= e(t('أرسل هذا الرابط إلى مسؤول Microsoft 365 في شركتك، أو افتحه بنفسك إن كنت المسؤول. بعد الموافقة قد تظهر له صفحة تسجيل الدخول إلى المنصة، ويستطيع إغلاقها.')) ?></p>
        <div class="flex flex-wrap gap-2 mt-2"><button type="button" class="btn-ghost" data-mc-copy="<?= e(mc_admin_url()) ?>"><?= e(t('نسخ رابط الموافقة')) ?></button><a class="btn-ghost" href="<?= e(mc_admin_url()) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('فتح صفحة الموافقة')) ?></a></div>
        <details class="mt-3"><summary><?= e(t('الصلاحيات المطلوبة')) ?></summary><p><?= e(t('كلها للقراءة فقط، وتشترطها Microsoft معًا. تشمل البريد والملفات ومحادثات Teams ونصوص الاجتماعات.')) ?></p><p class="cnd-perm" dir="ltr"><?php foreach (MC_PERMS as $p): ?><code><?= e($p) ?></code><?php endforeach; ?></p></details></li>
      <li><b><?= e(t('اربط حسابك')) ?></b><p><?= e(t('سجّل الدخول بحساب عملك. يجيبك Copilot بما تسمح به صلاحياتك فقط، ولا يرى زملاؤك أسئلتك.')) ?></p><button type="button" class="btn-primary mt-2" data-mc-link><?= e(t('ربط حسابي بـ Copilot')) ?></button></li></ol></div>
  <?php else: ?>
    <div class="card mcp-c"><div class="mcp-l" tabindex="0" role="log" aria-live="polite" aria-label="<?= e(t('المحادثة')) ?>"><div class="mcp-e"><h2><?= e(t('عمّ تريد أن تسأل؟')) ?></h2><div><?php foreach ([t('لخّص الرسائل المهمة التي وصلتني اليوم'), t('ما الرسائل التي تنتظر ردي منذ أكثر من يومين؟'), t('ابحث عن آخر عرض سعر وصلني واذكر المورد والإجمالي'), t('ما اجتماعاتي غدًا وما الذي أحتاج إلى تحضيره؟')] as $s): ?><button type="button" data-mc-s><?= e($s) ?></button><?php endforeach; ?></div></div></div>
      <form class="mcp-f"><textarea class="input" rows="2" maxlength="4000" required dir="auto" aria-label="<?= e(t('سؤالك')) ?>" placeholder="<?= e(t('اسأل عن بريدك أو ملفاتك أو اجتماعاتك')) ?>"></textarea><div><label><input type="checkbox" name="web"> <?= e(t('البحث في الويب أيضًا')) ?></label><button class="btn-primary"><?= e(t('إرسال')) ?></button></div></form></div>
    <p class="mc-mu mt-2"><?= e(t('قد يخطئ Copilot، فراجع المصادر. لا نحفظ أسئلتك ولا الردود في المنصة، وتُمسح من الصفحة عند إغلاقها.')) ?></p>
  <?php endif; ?>
  <script type="application/json" id="mcp-j"><?= json_encode($T, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?></script></div>
  <script src="assets/ms-copilot.js?v=<?= asset_v('assets/ms-copilot.js') ?>"></script>
<?php }, ['hideTitle' => true]);
