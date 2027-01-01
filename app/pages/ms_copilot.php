<?php
/** Copilot داخل نافذة الذكاء الاصطناعي الجانبية: أسئلة عن بريد العضو وملفاته واجتماعاته في Microsoft 365 برخصته هو. لا صفحة مستقلة له */
$uid = (int)(current_user()['id'] ?? 0); $post = $_SERVER['REQUEST_METHOD'] === 'POST'; $act = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$out = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
header('Cache-Control: no-store, private');
if (imp_lim()) { $m = t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.'); if ($post) $out(['error' => $m], 403); flash('error', $m); redirect(url('dashboard')); }
if ($post) {
    if ($act === 'link') { if (!uc_ms_ready()) $out(['error' => t('لم تفعّل شركتك تكامل Microsoft بعد.')]); $u = uc_ms_auth_url($uid); $_SESSION['ms_cop'] = 1; $out(['url' => $u]); }
    if ($act === 'on') { try { mc_on($uid, is_string($_POST['em'] ?? null) ? $_POST['em'] : ''); $out(['ok' => true]); } catch (RuntimeException $e) { $out(['error' => uc_ms_say($e), 'need' => $e->getCode()]); } }
    if ($act === 'unlink') { mc_forget($uid); log_activity('account.copilot_off', 'Microsoft Copilot'); $out(['ok' => true]); }
    if ($act !== 'ask') $out(['error' => t('طلب غير صحيح.')]);
    $q = is_string($_POST['q'] ?? null) ? trim($_POST['q']) : ''; $cv = is_string($_POST['conv'] ?? null) ? $_POST['conv'] : '';
    if ($q === '') $out(['error' => t('اكتب سؤالك أولًا.')]); if (mb_strlen($q) > 4000) $out(['error' => t('السؤال طويل. الحد 4000 حرف.')]); if ($cv !== '' && !preg_match('/^[A-Za-z0-9_-]{8,120}$/', $cv)) $out(['error' => t('طلب غير صحيح.')]);
    session_write_close(); @set_time_limit(230); if (!ai_lock('mc', $uid, 0)) $out(['error' => t('ما زال Copilot يجيب عن سؤالك السابق. انتظر حتى يكتمل.')]);
    try { $r = ['ok' => true] + mc_ask($uid, $cv, $q, !empty($_POST['web'])); } catch (RuntimeException $e) { $r = ['error' => uc_ms_say($e)] + ($e->getCode() === 3 ? ['lic' => (array)($GLOBALS['mc_lic'] ?? [])] : []); } catch (Throwable $e) { error_log('ms_copilot: ' . get_class($e)); $r = ['error' => t('تعذّر الحصول على رد من Copilot. حاول مرة أخرى.')]; }
    ai_unlock('mc', $uid); $out($r);
}
if (($_GET['panel'] ?? '') !== '1') redirect(url('dashboard') . '#copilot'); // الروابط القديمة والعودة من Microsoft تفتح النافذة الجانبية
$me = mc_get($uid); $rdy = uc_ms_ready(); $bx = mc_boxes($uid);
$T = ['csrf' => csrf_token(), 'ws' => (int)ws('id'), 'err' => t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.'), 'uid' => $uid, 'we' => t('لم يجب Copilot عن سؤالك'), 'wr' => t('السبب'), 'wn' => t('رخص حسابك الآن'), 'w0' => t('لا توجد رخص'), 'wd' => t('الحل'), 'wl' => t('يخصص لك مسؤول Microsoft 365 في شركتك رخصة Microsoft 365 Copilot. قد يستغرق تفعيلها بضع ساعات.'), 'wc' => t('نسخ رسالة للمسؤول'), 'wcd' => t('نُسخت الرسالة. أرسلها إلى المسؤول.'), 'wm' => $me ? t("مرحبًا،\n\nأحتاج إلى تخصيص رخصة Microsoft 365 Copilot لحسابي %s، مع إبقاء رخصتي الحالية.\n\nالخطوات: admin.microsoft.com، ثم Users، ثم Active users، ثم اختيار حسابي، ثم Licenses and apps، ثم تفعيل Microsoft 365 Copilot وحفظ التغييرات.\n\nشكرًا لك.", (string)$me['email']) : '', 'src' => t('المصادر'), 'copy' => t('نسخ'), 'copied' => t('نُسخ الرد.'), 'wait' => t('يبحث Copilot في بياناتك. قد يستغرق ذلك دقيقة.'), 'you' => t('أنت'), 'again' => t('إعادة المحاولة'), 'off' => t('يتوقف Copilot في المنصة فقط، ويبقى بريدك مربوطًا. تستطيع تفعيله مرة أخرى بضغطة.'), 'offb' => t('إيقاف Copilot'), 'new' => t('ستُمسح هذه المحادثة. هل تريد البدء من جديد؟'), 'newb' => t('محادثة جديدة'), 'lc' => t('نُسخ الرابط.'), 'stop' => t('إيقاف'), 'send' => t('إرسال')]; ?>
  <div id="mcp" data-private data-u="<?= e(url('ms_copilot')) ?>">
  <?php if (!$rdy && !$me && !$bx): ?>
    <div><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('plug', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e(t('يحتاج Copilot إلى تكامل Microsoft 365 في شركتك أولًا.')) ?></div><?php if (can('integrations.manage')): ?><a class="btn-primary mt-3" href="<?= e(url('connectors')) ?>#microsoft"><?= e(t('ربط Microsoft 365')) ?></a><?php else: ?><p class="mc-mu mt-2"><?= e(t('اطلب من مدير شركتك في المنصة تفعيله.')) ?></p><?php endif; ?></div></div>
  <?php elseif (!$me): ?>
    <div class="mcp-set">
      <?php if ($bx): ?><h2><?= e(t('فعّله بحساب Microsoft المربوط لديك')) ?></h2><p><?= e(t('لن تسجّل الدخول مرة أخرى. يجيبك Copilot بما تسمح به صلاحياتك فقط، ولا يرى زملاؤك أسئلتك.')) ?></p>
        <?php if (count($bx) > 1): ?><select class="input mcp-em" dir="ltr" aria-label="<?= e(t('حساب Microsoft')) ?>"><?php foreach ($bx as $b): ?><option><?= e($b['email']) ?></option><?php endforeach; ?></select><?php else: ?><p><bdi dir="ltr"><b><?= e($bx[0]['email']) ?></b></bdi></p><?php endif; ?>
        <button type="button" class="btn-primary mt-2" data-mc-on><?= e(t('تفعيل Copilot')) ?></button>
      <?php else: ?><h2><?= e(t('اربط حساب Microsoft مرة واحدة')) ?></h2><p><?= e(t('الربط نفسه يشغّل بريدك في المنصة ويفعّل Copilot. يجيبك Copilot بما تسمح به صلاحياتك فقط، ولا يرى زملاؤك أسئلتك.')) ?></p><button type="button" class="btn-primary mt-2" data-mc-link><?= e(t('ربط حساب Microsoft')) ?></button><?php endif; ?>
      <p class="mcp-er" role="alert" hidden></p><button type="button" class="btn-ghost mt-2" data-mc-link hidden><?= e(t('ربط الحساب من جديد')) ?></button>
      <details class="mt-4"<?= $rdy ? '' : ' hidden' ?>><summary><?= e(t('موافقة المسؤول، مرة واحدة للشركة كلها')) ?></summary><p><?= e(t('أرسل هذا الرابط إلى مسؤول Microsoft 365 في شركتك، أو افتحه بنفسك إن كنت المسؤول. بعد الموافقة قد تظهر له صفحة تسجيل الدخول إلى المنصة، ويستطيع إغلاقها.')) ?></p>
        <?php if ($rdy): ?><div class="flex flex-wrap gap-2 mt-2"><button type="button" class="btn-ghost" data-mc-copy="<?= e(mc_admin_url()) ?>"><?= e(t('نسخ رابط الموافقة')) ?></button><a class="btn-ghost" href="<?= e(mc_admin_url()) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('فتح صفحة الموافقة')) ?></a></div><?php endif; ?>
        <p class="mt-3"><?= e(t('هذا الرابط طلب واحد لكل مزايا Microsoft في المنصة: قراءة البريد والملفات والمحادثات ونصوص الاجتماعات، وإرسال البريد ورسائل Teams، وتعديل التقويم ونقل الرسائل وحذفها. صلاحيات Copilot نفسها للقراءة فقط:')) ?></p><p class="cnd-perm" dir="ltr"><?php foreach (MC_PERMS as $p): ?><code><?= e($p) ?></code><?php endforeach; ?></p></details>
      <p class="mc-mu mt-4"><?= e(t('يجب أن تكون رخصة Microsoft 365 Copilot المدفوعة مخصصة لحسابك أنت.')) ?></p></div>
  <?php else: ?>
    <div class="mcp-top"><span><bdi dir="ltr"><?= e($me['email']) ?></bdi></span><button type="button" class="link" data-mc-off><?= e(t('إيقاف Copilot')) ?></button></div>
    <div class="mcp-c"><div class="mcp-l" tabindex="0" role="log" aria-live="polite" aria-label="<?= e(t('المحادثة')) ?>"><div class="mcp-e"><h2><?= e(t('عمّ تريد أن تسأل؟')) ?></h2><p class="mc-mu"><?= e(t('يجيب من بريدك وملفاتك واجتماعاتك في Microsoft 365، دون استهلاك رصيد الذكاء الاصطناعي في المنصة.')) ?></p><div><?php foreach ([t('لخّص الرسائل المهمة التي وصلتني اليوم'), t('ما الرسائل التي تنتظر ردي منذ أكثر من يومين؟'), t('ابحث عن آخر عرض سعر وصلني واذكر المورد والإجمالي'), t('ما اجتماعاتي غدًا وما الذي أحتاج إلى تحضيره؟')] as $s): ?><button type="button" data-mc-s><?= e($s) ?></button><?php endforeach; ?></div></div></div>
      <form class="mcp-f"><textarea class="input" rows="2" maxlength="4000" required dir="auto" aria-label="<?= e(t('سؤالك')) ?>" placeholder="<?= e(t('اسأل عن بريدك أو ملفاتك أو اجتماعاتك')) ?>"></textarea><div><label><input type="checkbox" name="web"> <?= e(t('البحث في الويب أيضًا')) ?></label><button class="btn-primary"><?= e(t('إرسال')) ?></button></div><p class="mc-mu"><?= e(t('قد يخطئ Copilot، فراجع المصادر. لا نحفظ المحادثة في المنصة، وتبقى في متصفحك حتى تغلق هذا التبويب أو تسجّل الخروج.')) ?></p></form></div>
  <?php endif; ?>
  <script type="application/json" id="mcp-j"><?= json_encode($T, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?></script></div>
