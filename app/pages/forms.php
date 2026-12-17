<?php
/** النماذج: بناء نماذج كاملة (بديل نماذج جوجل) + ردودها */
$wid = (int)ws('id');
$mgr = can('crm.manage') || is_ws_owner();
$me = (int)(current_user()['id'] ?? 0);
$id = (string)($_GET['id'] ?? '');
// تنزيل ملف مرفوع في رد (لأعضاء مساحة العمل فقط)
if (isset($_GET['file'])) {
    $fp = (string)$_GET['file'];
    if (!preg_match('#^(\d+)/([a-f0-9]{32}\.[a-z0-9]{2,5})$#', $fp, $m) || (int)$m[1] !== $wid || !is_file(UPLOADS_DIR . '/forms/' . $fp)) { http_response_code(404); exit(t('الملف غير موجود.')); }
    $ext = pathinfo($m[2], PATHINFO_EXTENSION); $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][$ext] ?? 'application/octet-stream';
    header('Content-Type: ' . $mime); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: ' . (strpos($mime, 'image/') === 0 || $ext === 'pdf' ? 'inline' : 'attachment') . '; filename="file.' . $ext . '"');
    readfile(UPLOADS_DIR . '/forms/' . $fp); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    $tgt = $a === 'new' ? null : frm_get($wid, $a === 'save' ? $id : (string)($_POST['id'] ?? ''));
    if ($a !== 'new' && $a !== 'dup' && (!$tgt || !frm_can_edit($tgt))) { flash('error', t('ليس لديك صلاحية على هذا النموذج.')); redirect(url('forms')); }
    if ($a === 'new') {
        $f = frm_put($wid, ['owner' => $me, 'title' => t('نموذج بدون عنوان'), 'q' => [['q' => t('سؤال بدون عنوان'), 't' => 'choice', 'o' => [t('الخيار 1')], 'r' => true]]]);
        log_activity('form.create', $f['id']); redirect(url('forms', ['id' => $f['id']]));
    }
    if ($a === 'dup' && ($src = frm_get($wid, (string)($_POST['id'] ?? '')))) {
        unset($src['id']); $src['title'] = t('نسخة من %s', $src['title']); $src['created'] = time(); $src['owner'] = $me;
        $f = frm_put($wid, $src); flash('success', t('تم نسخ النموذج.')); redirect(url('forms', ['id' => $f['id']]));
    }
    if ($a === 'delete' && frm_get($wid, (string)($_POST['id'] ?? ''))) {
        frm_delete($wid, (string)$_POST['id']); log_activity('form.delete', (string)$_POST['id']); flash('success', t('تم حذف النموذج.')); redirect(url('forms'));
    }
    if ($a === 'toggle' && ($f = frm_get($wid, (string)($_POST['id'] ?? '')))) {
        $f['on'] = empty($f['on']) ? 1 : 0; frm_put($wid, $f); redirect(url('forms'));
    }
    if ($a === 'save' && ($f = frm_get($wid, $id))) {
        $P = $_POST;
        $f['title'] = mb_substr(trim((string)($P['title'] ?? '')), 0, 150) ?: t('نموذج بدون عنوان');
        $f['desc'] = mb_substr(trim((string)($P['desc'] ?? '')), 0, 1500);
        $f['thanks'] = mb_substr(trim((string)($P['thanks'] ?? '')), 0, 500);
        $f['color'] = (string)($P['color'] ?? '#078A4C');
        $f['on'] = !empty($P['on']) ? 1 : 0;
        $f['contact'] = (string)($P['contact'] ?? 'req');
        $f['lead'] = !empty($P['lead']) ? 1 : 0;
        $f['company'] = !empty($P['company']) ? 1 : 0;
        $f['message'] = !empty($P['message']) ? 1 : 0;
        $f['book'] = !empty($P['book']) ? 1 : 0;
        $f['bk_days'] = array_values(array_filter(array_map('intval', (array)($P['bk_days'] ?? [])), function ($d) { return $d >= 0 && $d <= 6; })) ?: [0, 1, 2, 3, 4];
        foreach (['bk_from' => '10:00', 'bk_to' => '17:00'] as $k => $d) $f[$k] = preg_match('/^\d{2}:\d{2}$/', (string)($P[$k] ?? '')) ? (string)$P[$k] : $d;
        $f['bk_len'] = max(15, min(240, (int)($P['bk_len'] ?? 30))); $f['bk_ahead'] = max(1, min(60, (int)($P['bk_ahead'] ?? 14))); $f['bk_notice'] = max(0, min(168, (int)($P['bk_notice'] ?? 3)));
        if ($mgr && isset($P['owner'])) $f['owner'] = (int)$P['owner'];
        $f['limit'] = max(0, min(100000, (int)($P['limit'] ?? 0)));
        $f['close_at'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($P['close_at'] ?? '')) ? (string)$P['close_at'] : '';
        $q = json_decode((string)($P['questions'] ?? '[]'), true);
        $f['q'] = is_array($q) ? $q : $f['q'];
        frm_put($wid, $f); log_activity('form.update', $f['id']);
        if (!empty($P['_ajax'])) { header('Content-Type: application/json'); exit(json_encode(['ok' => true])); }
        flash('success', t('تم حفظ النموذج.')); redirect(url('forms', ['id' => $f['id']]));
    }
    redirect(url('forms'));
}

// تصدير الردود CSV
if ($id !== '' && ($_GET['export'] ?? '') === 'csv' && ($f = frm_get($wid, $id))) {
    $rows = frm_responses($wid, $id, 5000); $cols = [];
    foreach ($f['q'] as $qq) $cols[$qq['q']] = 1; foreach ($rows as $r) foreach (array_keys($r['answers']) as $k) $cols[$k] = 1; $cols = array_keys($cols);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="form-' . $id . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, array_merge([t('التاريخ')], $cols));
    foreach ($rows as $r) { $line = [(string)$r['created_at']]; foreach ($cols as $c) $line[] = (string)($r['answers'][$c] ?? ''); fputcsv($o, $line); }
    fclose($o); exit;
}

$forms = frm_all($wid);
$cur = $id !== '' ? frm_get($wid, $id) : null;
if ($id !== '' && !$cur) { flash('error', t('هذا النموذج غير موجود.')); redirect(url('forms')); }
$resp = $cur ? frm_responses($wid, $id, 300) : [];
$counts = []; foreach ($forms as $x) $counts[$x['id']] = frm_count($wid, (string)$x['id']);
$bookGlobal = true; $names = frm_user_names();
if ($cur) { $mgr = frm_can_edit($cur); }

render(t('النماذج'), 'forms', function () use ($forms, $cur, $resp, $counts, $mgr, $wid, $bookGlobal, $names, $me) {
    $TYPES = ['name' => t('الاسم'), 'phone' => t('رقم الجوال'), 'slot' => t('موعد'), 'text' => t('إجابة قصيرة'), 'para' => t('فقرة'), 'choice' => t('اختيار من متعدد'), 'multi' => t('مربعات اختيار'), 'select' => t('قائمة منسدلة'), 'bool' => t('نعم / لا'), 'number' => t('رقم'), 'date' => t('تاريخ'), 'email' => t('بريد إلكتروني'), 'file' => t('رفع ملف')];
    if (!$cur): ?>
  <div class="fm-top">
    <div><h2 class="fm-h"><?= e(t('النماذج')) ?></h2><p class="fm-sub"><?= e(t('أنشئ نماذج بأي أسئلة، وشارك رابطها، واستقبل الردود هنا وفي سجل العملاء.')) ?></p></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="new"><button class="btn-primary">＋ <?= e(t('نموذج جديد')) ?></button></form>
  </div>
  <div class="fm-grid">
    <?php if (!$forms): ?><div class="fm-blank"><b><?= e(t('لا توجد نماذج بعد')) ?></b><p><?= e(t('ابدأ نموذجًا فارغًا وأضف أسئلتك كما في نماذج جوجل: استبيان، تسجيل فعالية، طلب عرض سعر، حجز موعد، أو أي استخدام آخر.')) ?></p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="new"><button class="btn-primary">＋ <?= e(t('نموذج فارغ')) ?></button></form></div><?php endif; ?>
    <?php foreach ($forms as $f): $f = frm_norm($f); $u = frm_url($wid, $f['id']); $ce = frm_can_edit($f); $on = (string)($names[(int)$f['owner']] ?? ''); ?>
    <div class="fm-card">
      <a class="fm-cover" href="<?= e(url('forms', ['id' => $f['id']])) ?>" style="--fc:<?= e($f['color']) ?>"><b><?= e($f['title']) ?></b><span><?= e(t('%s سؤال', count($f['q']))) ?></span></a>
      <div class="fm-meta">
        <span class="fm-st <?= $f['on'] ? 'on' : '' ?>"><i></i><?= e($f['on'] ? t('يستقبل الردود') : t('متوقف')) ?></span>
        <b class="fm-n"><?= (int)($counts[$f['id']] ?? 0) ?> <small><?= e(t('رد')) ?></small></b>
      </div>
      <div class="fm-own"><span class="fm-qr" data-qr="<?= e($u) ?>"></span><div><small><?= e(t('المالك')) ?></small><b><?= e($on !== '' ? $on : t('غير محدد')) ?></b><small><?= e(date('Y-m-d', (int)$f['updated'])) ?></small></div></div>
      <div class="fm-acts">
        <a class="btn-ghost !py-1 !text-xs" href="<?= e(url('forms', ['id' => $f['id']])) ?>"><?= e(t('تعديل')) ?></a>
        <button type="button" class="btn-ghost !py-1 !text-xs" data-copy="<?= e($u) ?>"><?= e(t('نسخ الرابط')) ?></button>
        <a class="btn-ghost !py-1 !text-xs" href="<?= e($u) ?>" target="_blank"><?= e(t('فتح')) ?> ↗</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dup"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="btn-ghost !py-1 !text-xs"><?= e(t('نسخ')) ?></button></form>
        <?php if ($ce): ?><form method="post" data-confirm="<?= e(t('حذف هذا النموذج؟ الردود المحفوظة لن تظهر بعد الحذف.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="btn-ghost !py-1 !text-xs !text-red-600"><?= e(t('حذف')) ?></button></form>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
<?php else: $f = $cur; $u = frm_url($wid, $f['id']); ?>
  <form method="post" id="fm-ed" class="fm-ed"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="questions" id="fm-q" value="<?= e(json_encode($f['q'], JSON_UNESCAPED_UNICODE)) ?>">
  <div class="fm-bar">
    <a href="<?= e(url('forms')) ?>" class="btn-ghost !py-1.5 !text-xs">→ <?= e(t('كل النماذج')) ?></a>
    <nav class="fm-nav"><a href="#fm-qs"><?= e(t('الأسئلة')) ?></a><a href="#fm-set"><?= e(t('الإعدادات')) ?></a><a href="#fm-res"><?= e(t('الردود')) ?> <b><?= count($resp) ?></b></a></nav>
    <span class="fm-saved" id="fm-saved"></span>
    <button type="button" class="btn-ghost !py-1.5 !text-xs" data-copy="<?= e($u) ?>"><?= e(t('نسخ الرابط')) ?></button>
    <a class="btn-ghost !py-1.5 !text-xs" href="<?= e($u) ?>" target="_blank"><?= e(t('معاينة')) ?> ↗</a>
    <?php if ($mgr): ?><button class="btn-primary !py-1.5"><?= e(t('حفظ')) ?></button><?php endif; ?>
  </div>
  <div class="fm-layout">
    <div class="fm-col">
      <div class="fm-head" style="--fc:<?= e($f['color']) ?>">
        <input name="title" class="fm-title" dir="auto" maxlength="150" value="<?= e($f['title']) ?>" placeholder="<?= e(t('عنوان النموذج')) ?>">
        <textarea name="desc" class="fm-desc" dir="auto" rows="2" maxlength="1500" placeholder="<?= e(t('وصف النموذج (اختياري)')) ?>"><?= e($f['desc']) ?></textarea>
      </div>
      <div id="fm-qs" class="fm-qs"></div>
      <?php if ($mgr): ?><div class="fm-addrow"><?php foreach (['name', 'phone', 'slot', 'choice', 'text', 'bool', 'multi', 'select', 'para', 'number', 'date', 'email', 'file'] as $tk): $pre = in_array($tk, ['name', 'phone', 'slot'], true); ?><button type="button" data-add="<?= $tk ?>"<?= $pre ? ' class="fm-pre" title="' . e(t('سؤال جاهز بإعداد مسبق')) . '"' : '' ?>><?= $pre ? '★' : '＋' ?> <?= e($TYPES[$tk]) ?></button><?php endforeach; ?></div><?php endif; ?>

      <section id="fm-set" class="fs-wrap">
        <?php $isMgr = can('crm.manage') || is_ws_owner(); $own = (string)($names[(int)$f['owner']] ?? '');
          $IC = function ($d) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>'; };
          $sw = function ($n, $on, $title, $hint) { return '<label class="fs-tg"><span class="fs-tgt"><b>' . e($title) . '</b><small>' . e($hint) . '</small></span><input type="checkbox" name="' . $n . '" value="1"' . ($on ? ' checked' : '') . '><i></i></label>'; }; ?>
        <div class="fs-card fs-share">
          <div class="fs-qr"><span class="fm-qr fm-qr-lg" data-qr="<?= e($u) ?>"></span></div>
          <div class="fs-sh">
            <div class="fs-hd"><span class="fs-ic"><?= $IC('<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>') ?></span><div><b><?= e(t('المشاركة')) ?></b><small><?= e(t('شارك الرابط أو اطبع رمز QR ليصل الناس إلى النموذج مباشرة.')) ?></small></div>
              <span class="fs-pill <?= $f['on'] ? 'on' : '' ?>"><i></i><?= e($f['on'] ? t('يستقبل الردود') : t('متوقف')) ?></span></div>
            <div class="fs-url"><code dir="ltr"><?= e($u) ?></code><button type="button" class="fs-btn fs-pri" data-copy="<?= e($u) ?>"><?= e(t('نسخ الرابط')) ?></button></div>
            <div class="fs-acts"><button type="button" class="fs-btn" data-qrdl="<?= e($f['title']) ?>">⬇ <?= e(t('تنزيل QR')) ?></button><a class="fs-btn" href="<?= e($u) ?>" target="_blank">↗ <?= e(t('فتح النموذج')) ?></a>
              <a class="fs-btn" href="https://wa.me/?text=<?= rawurlencode($f['title'] . ' ' . $u) ?>" target="_blank">💬 <?= e(t('واتساب')) ?></a>
              <button type="button" class="fs-btn" data-copy="<?= e('<iframe src="' . $u . '" style="width:100%;height:720px;border:0" loading="lazy"></iframe>') ?>">&lt;/&gt; <?= e(t('نسخ كود التضمين')) ?></button></div>
          </div>
        </div>

        <div class="fs-grid">
          <div class="fs-card">
            <div class="fs-hd"><span class="fs-ic"><?= $IC('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>') ?></span><div><b><?= e(t('الملكية')) ?></b><small><?= e(t('المالك يعدّل النموذج ويحذفه، ويتابع ردوده.')) ?></small></div></div>
            <?php if ($isMgr): ?><select name="owner" class="input"><option value="0"><?= e(t('غير محدد')) ?></option><?php foreach ($names as $ui => $un): ?><option value="<?= (int)$ui ?>" <?= (int)$f['owner'] === (int)$ui ? 'selected' : '' ?>><?= e($un) ?></option><?php endforeach; ?></select>
            <?php else: ?><div class="fs-own"><span><?= e(mb_substr($own !== '' ? $own : '?', 0, 1)) ?></span><b><?= e($own !== '' ? $own : t('غير محدد')) ?></b></div><?php endif; ?>
          </div>
          <div class="fs-card">
            <div class="fs-hd"><span class="fs-ic"><?= $IC('<circle cx="13.5" cy="6.5" r="1.5"/><circle cx="17.5" cy="10.5" r="1.5"/><circle cx="8.5" cy="7.5" r="1.5"/><circle cx="6.5" cy="12.5" r="1.5"/><path d="M12 22a10 10 0 110-20c5.5 0 10 4 10 9a5 5 0 01-5 5h-1.8a1.7 1.7 0 00-1.2 2.9A1.7 1.7 0 0112 22z"/>') ?></span><div><b><?= e(t('المظهر')) ?></b><small><?= e(t('لون الشريط والأزرار في النموذج.')) ?></small></div></div>
            <div class="fs-sw"><?php foreach (['#078A4C', '#0F766E', '#1D4ED8', '#7C3AED', '#DB2777', '#EA580C', '#111827'] as $sc): ?><button type="button" data-sc="<?= $sc ?>" style="--s:<?= $sc ?>" class="<?= strcasecmp($sc, $f['color']) === 0 ? 'on' : '' ?>"></button><?php endforeach; ?><label class="fs-cc" title="<?= e(t('لون مخصص')) ?>"><input type="color" name="color" value="<?= e($f['color']) ?>"><span>＋</span></label></div>
          </div>
        </div>

        <div class="fs-card">
          <div class="fs-hd"><span class="fs-ic"><?= $IC('<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1L2 12v6a2 2 0 002 2h16a2 2 0 002-2v-6l-3.5-6.9A2 2 0 0016.7 4H7.3a2 2 0 00-1.8 1.1z"/>') ?></span><div><b><?= e(t('استقبال الردود')) ?></b><small><?= e(t('تحكّم في متى يتوقف النموذج عن الاستقبال.')) ?></small></div></div>
          <?= $sw('on', $f['on'], t('يستقبل الردود'), t('عند إيقافه يرى الزائر رسالة بأن النموذج مغلق.')) ?>
          <div class="fs-row">
            <label class="fs-f"><span><?= e(t('أقصى عدد للردود')) ?></span><input type="number" name="limit" min="0" class="input" value="<?= (int)$f['limit'] ?>"><small><?= e(t('0 = بلا حد')) ?></small></label>
            <label class="fs-f"><span><?= e(t('يُغلق تلقائيًا في')) ?></span><input type="date" name="close_at" class="input" value="<?= e($f['close_at']) ?>"><small><?= e(t('اتركه فارغًا ليبقى مفتوحًا')) ?></small></label>
          </div>
        </div>

        <div class="fs-card">
          <div class="fs-hd"><span class="fs-ic"><?= $IC('<path d="M20 6L9 17l-5-5"/>') ?></span><div><b><?= e(t('بعد الإرسال')) ?></b><small><?= e(t('ماذا يحدث عندما يرسل أحدهم النموذج.')) ?></small></div></div>
          <?= $sw('lead', $f['lead'], t('إضافة المُرسِل إلى العملاء'), t('يُنشأ عميل من أسئلة الاسم والجوال والبريد، وتُحفظ إجاباته في سجله.')) ?>
          <label class="fs-f"><span><?= e(t('رسالة الشكر')) ?></span><textarea name="thanks" class="input" rows="2" dir="auto" maxlength="500" placeholder="<?= e(t('شكرًا! سنتواصل معك قريبًا.')) ?>"><?= e($f['thanks']) ?></textarea></label>
        </div>
      </section>

      <section id="fm-res" class="fr-wrap">
        <?php $now = time(); $n7 = 0; $nT = 0; $nL = 0; $days = [];
          for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', $now - $i * 86400)] = 0;
          foreach ($resp as $r) { $ts = strtotime((string)$r['created_at']); if ($ts >= $now - 7 * 86400) $n7++; if (date('Y-m-d', $ts) === date('Y-m-d', $now)) $nT++; if ((int)$r['lead_id']) $nL++; $dk = date('Y-m-d', $ts); if (isset($days[$dk])) $days[$dk]++; }
          $mx = max(1, max($days));
          $RJ = array_map(function ($r) { return ['id' => (int)$r['id'], 'at' => substr((string)$r['created_at'], 0, 16), 'lead' => (int)$r['lead_id'] ? url('crm_leads', ['lead' => (int)$r['lead_id']]) : '', 'a' => $r['answers']]; }, $resp); ?>
        <div class="fr-kpis">
          <div class="fr-k"><small><?= e(t('إجمالي الردود')) ?></small><b><?= count($resp) ?></b></div>
          <div class="fr-k"><small><?= e(t('اليوم')) ?></small><b><?= $nT ?></b></div>
          <div class="fr-k"><small><?= e(t('آخر 7 أيام')) ?></small><b><?= $n7 ?></b></div>
          <div class="fr-k"><small><?= e(t('تحوّلوا إلى عملاء')) ?></small><b><?= $nL ?><em><?= $resp ? round($nL / count($resp) * 100) : 0 ?>%</em></b></div>
          <div class="fr-k fr-spark"><small><?= e(t('آخر 14 يومًا')) ?></small><div><?php foreach ($days as $dk => $dn): ?><i style="height:<?= max(6, round($dn / $mx * 100)) ?>%" title="<?= e($dk . ': ' . $dn) ?>" class="<?= $dn ? 'on' : '' ?>"></i><?php endforeach; ?></div></div>
        </div>
        <?php if (!$resp): ?>
        <div class="fr-empty"><span>📭</span><b><?= e(t('لا توجد ردود بعد')) ?></b><p><?= e(t('شارك رابط النموذج أو رمز QR من تبويب الإعدادات، وستظهر الردود هنا لحظة وصولها.')) ?></p><button type="button" class="fs-btn fs-pri" data-copy="<?= e($u) ?>"><?= e(t('نسخ رابط النموذج')) ?></button></div>
        <?php else: ?>
        <div class="fr-bar">
          <div class="fr-seg" id="fr-seg"><button type="button" data-v="sum" class="on"><?= e(t('ملخص')) ?></button><button type="button" data-v="one"><?= e(t('فردي')) ?></button><button type="button" data-v="tbl"><?= e(t('جدول')) ?></button></div>
          <input type="search" id="fr-q" class="input fr-search" placeholder="<?= e(t('ابحث في الردود…')) ?>">
          <a class="fs-btn" href="<?= e(url('forms', ['id' => $f['id'], 'export' => 'csv'])) ?>">⬇ <?= e(t('تصدير CSV')) ?></a>
        </div>
        <div id="fr-view"></div>
        <script>window.FR = <?= json_encode(['R' => $RJ, 'Q' => array_map(function ($q) { return ['q' => $q['q'], 't' => $q['t'], 'o' => $q['o']]; }, $f['q']),
          'L' => ['of' => t('من'), 'resp' => t('رد'), 'prev' => t('السابق'), 'next' => t('التالي'), 'lead' => t('فتح العميل'), 'none' => t('لا توجد نتائج'), 'empty' => t('بدون إجابة'), 'answers' => t('إجابة'), 'date' => t('التاريخ'), 'latest' => t('أحدث الإجابات'), 'file' => t('ملف')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        <?php endif; ?>
      </section>
    </div>
    <aside class="fm-pv"><div class="fm-pvh"><b><?= e(t('معاينة حية')) ?></b><button type="button" class="btn-ghost !py-1 !text-xs" id="fm-rl"><?= e(t('تحديث')) ?></button></div><div class="fm-phone"><iframe id="fm-if" src="<?= e($u . '&pv=1') ?>" title="preview"></iframe></div></aside>
  </div>
  </form>
  <script>window.FM = <?= json_encode(['types' => $TYPES, 'ro' => !$mgr, 'L' => ['pre' => t('إعداد مسبق'), 'days' => [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')], 'bf' => t('من'), 'bt' => t('إلى'), 'blen' => t('مدة الموعد (دقيقة)'), 'bah' => t('متاح لعدد أيام قادمة'), 'bnt' => t('أقل مهلة قبل الموعد (ساعات)'), 'bhint' => t('يختار الزائر يومًا ووقتًا من المواعيد المتاحة، ولا تتعارض مع مواعيد النماذج الأخرى.'), 'q' => t('السؤال'), 'h' => t('وصف السؤال (اختياري)'), 'o' => t('الخيار'), 'addO' => t('إضافة خيار'), 'req' => t('إجابة مطلوبة'), 'up' => t('أعلى'), 'down' => t('أسفل'), 'dup' => t('نسخ'), 'del' => t('حذف'), 'none' => t('لا توجد أسئلة بعد. أضف سؤالك الأول من الأزرار بالأسفل.'), 'saved' => t('تم الحفظ ✓'), 'unsaved' => t('تعديلات غير محفوظة'), 'yes' => t('نعم'), 'no' => t('لا'), 'ans' => t('إجابة المستخدم'), 'untitled' => t('سؤال بدون عنوان')]], JSON_UNESCAPED_UNICODE) ?>;</script>
<?php endif; ?>
  <script src="assets/vendor/qrcode-generator-1.4.4.js"></script>
  <script src="assets/forms.js?v=<?= asset_v('assets/forms.js') ?>"></script>
<?php
}, ['full' => true]);
