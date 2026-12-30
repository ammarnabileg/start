<?php /** قسم «الدخول من نظام آخر» في إعدادات الشركة. خارج نموذج الإعدادات حتى لا يختلط حفظهما */
$xw = (int)$w['id']; $st = db()->prepare('SELECT l.*, s.name sys_name, s.active sys_active FROM xl_links l JOIN xl_systems s ON s.id = l.system_id WHERE l.workspace_id = ? ORDER BY l.id'); $st->execute([$xw]); $xl = $st->fetchAll();
$busy = array_column(array_filter($xl, function ($l) { return in_array($l['status'], ['pending', 'approved'], true); }), 'system_id');
$sy = array_values(array_filter(db()->query('SELECT id, name FROM xl_systems WHERE active = 1 ORDER BY name')->fetchAll(), function ($s) use ($busy) { return !in_array($s['id'], $busy); })); ?>
<section class="card p-6 stx-sec stx-xl" id="stx-xl">
  <h2 class="font-bold text-ink-900 mb-1"><?= e(t('الدخول من نظام آخر')) ?></h2>
  <p class="text-xs text-ink-500 mb-4"><?= e(t('يفتح موظفو شركتك هذه المساحة من نظامهم بضغطة، دون كلمة مرور ثانية. كل واحد عضو كامل بدوره، وتصله كل ميزة جديدة. يبدأ بعد موافقة إدارة المنصة.')) ?></p>
  <?php foreach ($xl as $l): $on = $l['status'] === 'approved'; ?>
  <div class="xl-row">
    <div class="flex flex-wrap items-center gap-2"><b class="text-ink-900"><?= e($l['sys_name']) ?></b><?= xl_status_badge($on && !(int)$l['sys_active'] ? 'stopped' : $l['status']) ?>
      <?php if ($on || $l['status'] === 'pending'): ?><form method="post" class="ms-auto" data-confirm-danger data-confirm="<?= e($on ? t('إيقاف الدخول من نظام %s؟ يخرج كل من دخل منه فورًا. يبقى الأعضاء في صفحة الفريق.', $l['sys_name']) : t('سحب طلب الربط مع نظام %s؟', $l['sys_name'])) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="btn-ghost text-rose-700" name="action" value="<?= $on ? 'xl_stop' : 'xl_cancel' ?>"><?= e($on ? t('إيقاف') : t('سحب الطلب')) ?></button></form><?php endif; ?></div>
    <?php if ($l['status'] === 'rejected'): ?><p class="text-sm text-ink-600 mt-1"><?= e($l['note'] !== '' ? t('سبب الرفض: %s', $l['note']) : t('رفضت إدارة المنصة الطلب. يمكنك إرساله من جديد.')) ?></p><?php endif; ?>
    <?php if ($l['status'] === 'pending'): ?><p class="text-sm text-ink-600 mt-1"><?= e(t('وصل طلبك إلى إدارة المنصة، ولا يعمل شيء قبل موافقتها.')) ?></p><?php endif; ?>
    <?php if ($on): ?>
      <label class="block mt-3 max-w-md"><span class="label"><?= e(t('رمز شركتك. ضعه في النظام الآخر')) ?></span><input class="input" dir="ltr" readonly value="<?= e($l['code']) ?>" onclick="this.select()"></label>
      <?php $us = db()->prepare("SELECT x.*, wu.role wrole FROM xl_users x LEFT JOIN workspace_users wu ON wu.user_id = x.user_id AND wu.workspace_id = ? AND wu.status = 'active' WHERE x.link_id = ? ORDER BY x.id LIMIT 200"); $us->execute([$xw, (int)$l['id']]); $us = $us->fetchAll(); ?>
      <h3 class="text-sm font-bold text-ink-900 mt-4 mb-1"><?= e(t('المستخدمون')) ?> <span class="text-ink-500 font-normal"><?= count($us) ?><?= $l['max_users'] !== null ? ' / ' . (int)$l['max_users'] : '' ?></span></h3>
      <?php if (!$us): ?><p class="text-sm text-ink-500"><?= e(t('لم يدخل أحد بعد. يظهر المستخدم هنا عند أول دخول.')) ?></p><?php endif; ?>
      <?php foreach ($us as $u): $gone = ($u['user_id'] && !$u['wrole']) || (!$u['user_id'] && (int)$u['created']); $off = $u['status'] !== 'on' || $gone; ?>
      <div class="xl-u"><span class="min-w-0"><b><?= e($u['name']) ?></b><span dir="ltr"><?= e($u['email']) ?></span></span>
        <span class="xl-m"><?= e($off ? ($u['wrole'] ? t('عضو، ودخوله من النظام ممنوع') : t('ممنوع')) : (!$u['user_id'] ? t('ينتظر موافقته') : role_label((string)$u['wrole'], $xw))) ?></span>
        <span class="xl-m"><?= e($u['last_at'] ? t('آخر دخول %s', fmt_date($u['last_at'])) : t('لم يدخل بعد')) ?></span>
        <?php if ($u['wrole'] !== 'owner'): ?><form method="post"<?= $off ? '' : ' data-confirm-danger data-confirm="' . e(t('منع %s من الدخول؟', $u['name'])) . '"' ?>><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn-ghost" name="action" value="<?= $off ? 'xl_user_on' : 'xl_user_off' ?>"><?= e($off ? t('السماح') : t('منع')) ?></button></form><?php endif; ?></div>
      <?php endforeach; ?>
    <?php endif; ?>
    <?php $lg = db()->prepare('SELECT g.op, g.detail, g.created_at, u.name FROM xl_log g LEFT JOIN users u ON u.id = g.user_id WHERE g.link_id = ? ORDER BY g.id DESC LIMIT 20'); $lg->execute([(int)$l['id']]); if ($lg = $lg->fetchAll()): ?>
    <details class="mt-3"><summary class="text-sm link cursor-pointer"><?= e(t('السجل')) ?></summary><?php foreach ($lg as $g): ?><div class="xl-lg"><span><?= e(xl_op_label($g['op'])) ?><?= $g['name'] ? ' · ' . e($g['name']) : '' ?></span><span><?= e(fmt_date($g['created_at'])) ?></span></div><?php endforeach; ?></details><?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if ($sy): ?>
  <form method="post" class="grid sm:grid-cols-2 gap-3 items-end"><?= csrf_field() ?>
    <label class="block"><span class="label"><?= e(t('النظام')) ?></span><select class="input" name="system"><?php foreach ($sy as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
    <label class="block"><span class="label"><?= e(t('دور المستخدمين الجدد')) ?></span><select class="input" name="role" required><option value=""><?= e(t('اختر الدور')) ?></option><?php foreach (role_options($xw) as $k => $n): if ($k === 'owner') continue; ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
    <p class="text-xs text-ink-500 sm:col-span-2"><?= e(t('يمكنك تغيير دور أي مستخدم بعد دخوله من صفحة الفريق.')) ?></p>
    <div class="sm:col-span-2"><button class="btn-primary" name="action" value="xl_request"><?= e(t('إرسال طلب الربط')) ?></button></div>
  </form>
  <?php elseif (!$xl): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد أنظمة متاحة للربط الآن. اطلب من إدارة المنصة إضافة نظامك.')) ?></p><?php endif; ?>
</section>
