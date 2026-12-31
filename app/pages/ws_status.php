<?php
/** صفحة حالة طلب الشركة: رقم الطلب، تاريخه، حالته، وإمكانية الإلغاء أو المتابعة. */
$pdo = db();
$me = current_user();

// الشركة من ?id= بشرط إن المستخدم عضو فيها، وإلا نرجّعه لشركاته
$id = (int)(in_str($_GET, 'id', 12) ?: ($_SESSION['ws'] ?? 0));
$w = null;
if ($id) {
    $st = $pdo->prepare("SELECT w.*, wu.role AS my_role FROM workspaces w
        JOIN workspace_users wu ON wu.workspace_id = w.id
        WHERE w.id = ? AND wu.user_id = ? AND wu.status = 'active' AND COALESCE(w.status,'active') <> 'deleted'");
    $st->execute([$id, $me['id']]);
    $w = $st->fetch() ?: null;
}
if (!$w) { redirect(url('workspaces')); }

$gate = ws_access_state($w);
// لو الشركة بقت متاحة فعلاً، مفيش داعي لصفحة الحالة: افتحها
if ($gate['ok']) { // رابط من خارج المنصة لا يبدّل الشركة المفتوحة: التبديل بزر من صفحة الشركات
    if (empty($_SESSION['ws'])) $_SESSION['ws'] = (int)$w['id'];
    if ((int)$_SESSION['ws'] === (int)$w['id']) redirect(url('dashboard'));
    flash('info', t('شركة %s مفعّلة. افتحها من القائمة.', $w['name'])); redirect(url('workspaces'));
}

$meta = json_decode((string)($w['request_meta'] ?? ''), true) ?: [];
$cs = countries(); $cc = strtoupper((string)($meta['country'] ?? '')) ?: strtoupper((string)setting('country_' . (int)$w['id'], ''));
$reason = $gate['reason']; $owner = $w['my_role'] === 'owner';
// المرحلة الجارية: 0 مراجعة، 1 اعتماد وبانتظار الدفع، 2 مفعّلة. الرفض والإيقاف والانتهاء ليست مراحل فلا نعرض معها شريط التقدّم
$stage = ['pending_review' => 0, 'pending_payment' => 1][$reason] ?? -1;
$sup = function_exists('wa_agent_cfg') ? (string)wa_agent_cfg()['number'] : '';
$no = ws_request_no($w);

render(t('حالة الشركة'), 'ws_status', function () use ($w, $gate, $meta, $no, $stage, $cs, $cc, $reason, $owner, $sup) {
    [$tone, $ico] = ['pending_review' => ['warn', 'clock'], 'rejected' => ['danger', 'x'], 'suspended' => ['danger', 'lock'], 'expired' => ['warn', 'clock'], 'pending_payment' => ['info', 'wallet']][$reason] ?? ['warn', 'alert'];
    $title = ['pending_review' => t('طلبك قيد المراجعة'), 'rejected' => t('لم يُعتمد الطلب'), 'suspended' => t('الشركة موقوفة'), 'expired' => t('انتهى الاشتراك'), 'pending_payment' => t('بانتظار تأكيد الدفع')][$reason] ?? t('الشركة غير متاحة الآن');
    $next = ['pending_review' => t('نراجع الطلب، وتصل النتيجة إلى بريد مالك الشركة وتظهر في هذه الصفحة.'), 'rejected' => $owner ? t('راجع السبب، ثم قدّم طلبًا جديدًا ببيانات صحيحة أو تواصل معنا.') : t('تواصل مع مالك الشركة لمعرفة التفاصيل.'),
        'suspended' => t('توقف وصول الفريق، وبياناتكم محفوظة. تواصل معنا لإعادة التشغيل.'), 'expired' => t('بياناتكم محفوظة. جدّد الاشتراك ليعود وصول الفريق.'), 'pending_payment' => t('اعتُمدت الشركة، ويبدأ الفريق فور تأكيد الدفع.')][$reason] ?? $gate['label'];
    $row = function (string $k, string $v, bool $ltr = false) { if ($v !== '') echo '<div><dt class="text-ink-500 text-xs">' . e($k) . '</dt><dd class="font-medium text-ink-900">' . ($ltr ? '<bdi dir="ltr">' . e($v) . '</bdi>' : e($v)) . '</dd></div>'; };
    ?>
    <div class="max-w-2xl mx-auto">
      <header class="ui-head"><div><h1><?= e($w['name']) ?></h1><p><bdi dir="ltr"><?= e($no) ?></bdi></p></div><div><a href="<?= e(url('workspaces')) ?>" class="btn-ghost"><?= e(t('العودة إلى شركاتي')) ?></a></div></header>
      <div class="card p-6 sm:p-8">
        <div class="flex items-start gap-4" role="status"><span class="ds-status ds-status--<?= $tone ?> !p-3 !rounded-2xl"><?= ui_icon($ico, 'w-6 h-6') ?></span><div class="min-w-0 flex-1"><h2 class="text-lg font-bold text-ink-900"><?= e($title) ?></h2><p class="text-sm text-ink-600 mt-1"><?= e($next) ?></p></div></div>
        <?php if ($stage >= 0): ?><ol class="grid grid-cols-3 gap-2 mt-6 text-xs"><?php foreach ([t('مراجعة الطلب'), t('الاعتماد وتأكيد الدفع'), t('بدء العمل')] as $i => $l): $done = $i < $stage; $cur = $i === $stage; ?>
          <li <?= $cur ? 'aria-current="step"' : '' ?> style="border-top-width:4px" class="pt-2 <?= $done || $cur ? 'border-brand-600 text-ink-900' : 'border-ink-200 text-ink-500' ?>"><span class="font-semibold"><?= e($l) ?></span><span class="block"><?= e($done ? t('تم') : ($cur ? t('الخطوة الحالية') : t('لاحقًا'))) ?></span></li><?php endforeach; ?></ol><?php endif; ?>
        <?php if ($reason === 'rejected' && $owner && !empty($w['reject_reason'])): ?><div class="mt-5 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-700"><b><?= e(t('سبب الرفض:')) ?></b> <span dir="auto"><?= e($w['reject_reason']) ?></span></div><?php endif; ?>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 mt-6 text-sm"><?php
          $sub = is_string($meta['submitted_at'] ?? null) && $meta['submitted_at'] !== '' ? $meta['submitted_at'] : (string)$w['created_at'];
          $row(t('تاريخ التقديم'), adm_time($sub, 'd/m/Y')); if (!empty($w['reviewed_at'])) $row(t('تاريخ المراجعة'), adm_time((string)$w['reviewed_at'], 'd/m/Y'));
          if (is_string($meta['admin_name'] ?? null)) $row(t('المسؤول'), $meta['admin_name']);
          if ($cc && isset($cs[$cc])) $row(t('الدولة'), trim($cs[$cc]['flag'] . ' ' . $cs[$cc][lang() === 'ar' ? 'ar' : 'en']));
          if (is_string($meta['biz_type'] ?? null)) $row(t('نوع النشاط'), $meta['biz_type']);
          $row(t('الخطة'), ws_plan_name((string)$w['plan'])); if (!empty($w['sub_end'])) $row(t('نهاية الاشتراك'), adm_day((string)$w['sub_end'])); ?></dl>
        <?php if ($stage >= 0 && $owner && ($kp = gr_kept((int)current_user()['id'])) && in_array($kp[1], [0, (int)$w['id']], true)): ?><p class="mt-6 text-sm text-ink-600"><?= e(t('تقريرك المجاني محفوظ، وتنقله إلى الشركة بعد تفعيلها.')) ?> <a class="link" href="<?= e(url('grow')) ?>"><?= e(t('عرض التقرير')) ?></a></p><?php endif; ?>
        <div class="mt-6 flex flex-wrap gap-3">
          <?php if ($sup !== ''): ?><a class="btn-primary" target="_blank" rel="noopener" href="https://wa.me/<?= e($sup) ?>?text=<?= rawurlencode(t('استفسار عن الطلب %s', $no)) ?>"><?= e(t('تواصل معنا على واتساب')) ?></a><?php endif; ?>
          <?php if ($reason === 'rejected' && $owner): ?><a class="btn-ghost" href="<?= e(url('workspaces')) ?>"><?= e(t('تقديم طلب جديد')) ?></a><?php endif; ?>
          <button type="button" class="btn-ghost" onclick="location.reload()"><?= e(t('تحديث الحالة')) ?></button>
          <?php if ($reason === 'pending_review' && $owner && empty($_SESSION['impersonator'])): ?><form method="post" action="<?= e(url('workspaces')) ?>" data-confirm="<?= e(t('إلغاء الطلب نهائيًا؟ لا يمكن التراجع، ويمكنك تقديم طلب جديد لاحقًا.')) ?>" data-confirm-danger><?= csrf_field() ?><input type="hidden" name="action" value="cancel_request"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn-danger-ghost"><?= e(t('إلغاء الطلب')) ?></button></form><?php endif; ?>
        </div>
      </div>
    </div>
    <?php
}, ['hideTitle' => true]);
