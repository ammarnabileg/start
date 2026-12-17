<?php
/** النماذج: بناء نماذج كاملة (بديل نماذج جوجل) + ردودها */
$wid = (int)ws('id');
$mgr = can('crm.manage') || is_ws_owner();
frm_bootstrap($wid);
$id = (string)($_GET['id'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$mgr) { flash('error', t('ليس لديك صلاحية.')); redirect(url('forms')); }
    $a = (string)($_POST['action'] ?? '');
    if ($a === 'new') {
        $f = frm_put($wid, ['title' => t('نموذج بدون عنوان'), 'q' => [['q' => t('سؤال بدون عنوان'), 't' => 'choice', 'o' => [t('الخيار 1')], 'r' => true]]]);
        log_activity('form.create', $f['id']); redirect(url('forms', ['id' => $f['id']]));
    }
    if ($a === 'dup' && ($src = frm_get($wid, (string)($_POST['id'] ?? '')))) {
        unset($src['id']); $src['title'] = t('نسخة من %s', $src['title']); $src['created'] = time();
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
$bookGlobal = setting('crm_book_on_' . $wid, '0') === '1';

render(t('النماذج'), 'forms', function () use ($forms, $cur, $resp, $counts, $mgr, $wid, $bookGlobal) {
    $TYPES = ['text' => t('إجابة قصيرة'), 'para' => t('فقرة'), 'choice' => t('اختيار من متعدد'), 'multi' => t('مربعات اختيار'), 'select' => t('قائمة منسدلة'), 'bool' => t('نعم / لا'), 'number' => t('رقم'), 'date' => t('تاريخ'), 'email' => t('بريد إلكتروني')];
    if (!$cur): ?>
  <div class="fm-top">
    <div><h2 class="fm-h"><?= e(t('النماذج')) ?></h2><p class="fm-sub"><?= e(t('أنشئ نماذج بأي أسئلة، وشارك رابطها، واستقبل الردود هنا وفي سجل العملاء.')) ?></p></div>
    <?php if ($mgr): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="new"><button class="btn-primary">＋ <?= e(t('نموذج جديد')) ?></button></form><?php endif; ?>
  </div>
  <div class="fm-grid">
    <?php foreach ($forms as $f): $f = frm_norm($f); $u = frm_url($wid, $f['id']); ?>
    <div class="fm-card">
      <a class="fm-cover" href="<?= e(url('forms', ['id' => $f['id']])) ?>" style="--fc:<?= e($f['color']) ?>"><b><?= e($f['title']) ?></b><span><?= e(t('%s سؤال', count($f['q']))) ?></span></a>
      <div class="fm-meta">
        <span class="fm-st <?= $f['on'] ? 'on' : '' ?>"><i></i><?= e($f['on'] ? t('يستقبل الردود') : t('متوقف')) ?></span>
        <b class="fm-n"><?= (int)($counts[$f['id']] ?? 0) ?> <small><?= e(t('رد')) ?></small></b>
      </div>
      <div class="fm-acts">
        <a class="btn-ghost !py-1 !text-xs" href="<?= e(url('forms', ['id' => $f['id']])) ?>"><?= e(t('تعديل')) ?></a>
        <button type="button" class="btn-ghost !py-1 !text-xs" data-copy="<?= e($u) ?>"><?= e(t('نسخ الرابط')) ?></button>
        <a class="btn-ghost !py-1 !text-xs" href="<?= e($u) ?>" target="_blank"><?= e(t('فتح')) ?> ↗</a>
        <?php if ($mgr): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="dup"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="btn-ghost !py-1 !text-xs"><?= e(t('نسخ')) ?></button></form>
        <form method="post" data-confirm="<?= e(t('حذف هذا النموذج؟ الردود المحفوظة لن تظهر بعد الحذف.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="btn-ghost !py-1 !text-xs !text-red-600"><?= e(t('حذف')) ?></button></form>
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
      <?php if ($mgr): ?><div class="fm-addrow"><?php foreach (['choice', 'text', 'bool', 'multi', 'select', 'para', 'number', 'date', 'email'] as $tk): ?><button type="button" data-add="<?= $tk ?>">＋ <?= e($TYPES[$tk]) ?></button><?php endforeach; ?></div><?php endif; ?>

      <section id="fm-set" class="fm-box">
        <h3><?= e(t('الإعدادات')) ?></h3>
        <label class="fm-sw"><input type="checkbox" name="on" value="1" <?= $f['on'] ? 'checked' : '' ?>><span></span><div><b><?= e(t('يستقبل الردود')) ?></b><small><?= e(t('أوقفه لإغلاق النموذج مع رسالة للزائر.')) ?></small></div></label>
        <div class="fm-row">
          <label class="fm-f"><span><?= e(t('بيانات التواصل')) ?></span><select name="contact" class="input"><option value="req" <?= $f['contact'] === 'req' ? 'selected' : '' ?>><?= e(t('مطلوبة (الهاتف أو البريد)')) ?></option><option value="opt" <?= $f['contact'] === 'opt' ? 'selected' : '' ?>><?= e(t('اختيارية')) ?></option><option value="off" <?= $f['contact'] === 'off' ? 'selected' : '' ?>><?= e(t('بدون (نموذج مجهول)')) ?></option></select></label>
          <label class="fm-f"><span><?= e(t('اللون')) ?></span><input type="color" name="color" value="<?= e($f['color']) ?>" class="input fm-color"></label>
        </div>
        <label class="fm-sw"><input type="checkbox" name="lead" value="1" <?= $f['lead'] ? 'checked' : '' ?>><span></span><div><b><?= e(t('إضافة المُرسِل إلى العملاء')) ?></b><small><?= e(t('يُنشأ عميل جديد (أو يُحدَّث) وتُحفظ إجاباته في سجله.')) ?></small></div></label>
        <label class="fm-sw"><input type="checkbox" name="company" value="1" <?= $f['company'] ? 'checked' : '' ?>><span></span><div><b><?= e(t('خانة اسم الشركة')) ?></b></div></label>
        <label class="fm-sw"><input type="checkbox" name="message" value="1" <?= $f['message'] ? 'checked' : '' ?>><span></span><div><b><?= e(t('خانة رسالة حرة')) ?></b></div></label>
        <label class="fm-sw"><input type="checkbox" name="book" value="1" <?= $f['book'] ? 'checked' : '' ?>><span></span><div><b><?= e(t('حجز موعد داخل النموذج')) ?></b><small><?= e($bookGlobal ? t('تظهر المواعيد المتاحة من إعدادات الحجز.') : t('الحجز متوقف من إعدادات الحجز في صفحة المصادر.')) ?></small></div></label>
        <div class="fm-row">
          <label class="fm-f"><span><?= e(t('أقصى عدد للردود (0 = بلا حد)')) ?></span><input type="number" name="limit" min="0" class="input" value="<?= (int)$f['limit'] ?>"></label>
          <label class="fm-f"><span><?= e(t('آخر موعد لاستقبال الردود')) ?></span><input type="date" name="close_at" class="input" value="<?= e($f['close_at']) ?>"></label>
        </div>
        <label class="fm-f"><span><?= e(t('رسالة الشكر بعد الإرسال')) ?></span><input name="thanks" class="input" dir="auto" maxlength="500" value="<?= e($f['thanks']) ?>" placeholder="<?= e(t('شكرًا! سنتواصل معك قريبًا.')) ?>"></label>
      </section>

      <section id="fm-res" class="fm-box">
        <div class="fm-resh"><h3><?= e(t('الردود')) ?> <small><?= count($resp) ?></small></h3><?php if ($resp): ?><a class="btn-ghost !py-1 !text-xs" href="<?= e(url('forms', ['id' => $f['id'], 'export' => 'csv'])) ?>"><?= e(t('تصدير CSV')) ?></a><?php endif; ?></div>
        <?php if (!$resp): ?><p class="fm-empty"><?= e(t('لا توجد ردود بعد. شارك رابط النموذج لتبدأ الردود في الظهور هنا.')) ?></p>
        <?php else: $cols = []; foreach ($f['q'] as $qq) $cols[$qq['q']] = 1; foreach ($resp as $r) foreach (array_keys($r['answers']) as $k) $cols[$k] = 1; $cols = array_keys($cols);
          // ملخص سريع لأسئلة الاختيارات
          $sum = []; foreach ($f['q'] as $qq) if (in_array($qq['t'], ['choice', 'select', 'bool', 'multi'], true)) { $c = []; foreach ($resp as $r) { $v = (string)($r['answers'][$qq['q']] ?? ''); if ($v === '') continue; foreach (($qq['t'] === 'multi' ? explode('، ', $v) : [$v]) as $vv) $c[$vv] = ($c[$vv] ?? 0) + 1; } if ($c) { arsort($c); $sum[$qq['q']] = $c; } } ?>
          <?php if ($sum): ?><div class="fm-sum"><?php foreach ($sum as $qt => $c): $tot = array_sum($c); ?><div class="fm-sumc"><b><?= e($qt) ?></b><?php foreach (array_slice($c, 0, 6, true) as $k => $n): ?><div class="fm-bar1"><span><?= e($k) ?></span><i style="width:<?= round($n / max(1, $tot) * 100) ?>%"></i><em><?= $n ?></em></div><?php endforeach; ?></div><?php endforeach; ?></div><?php endif; ?>
          <div class="fm-tbl"><table><thead><tr><th><?= e(t('التاريخ')) ?></th><?php foreach ($cols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
          <?php foreach ($resp as $r): ?><tr><td class="fm-d"><?= e(substr((string)$r['created_at'], 0, 16)) ?></td><?php foreach ($cols as $c): ?><td><?= e((string)($r['answers'][$c] ?? '')) ?></td><?php endforeach; ?><td><?php if ($r['lead_id']): ?><a href="<?= e(url('crm_leads', ['lead' => (int)$r['lead_id']])) ?>" class="text-brand-700 text-xs"><?= e(t('العميل')) ?></a><?php endif; ?></td></tr><?php endforeach; ?>
          </tbody></table></div>
        <?php endif; ?>
      </section>
    </div>
    <aside class="fm-pv"><div class="fm-pvh"><b><?= e(t('معاينة حية')) ?></b><button type="button" class="btn-ghost !py-1 !text-xs" id="fm-rl"><?= e(t('تحديث')) ?></button></div><div class="fm-phone"><iframe id="fm-if" src="<?= e($u . '&pv=1') ?>" title="preview"></iframe></div></aside>
  </div>
  </form>
  <script>window.FM = <?= json_encode(['types' => $TYPES, 'ro' => !$mgr, 'L' => ['q' => t('السؤال'), 'h' => t('وصف السؤال (اختياري)'), 'o' => t('الخيار'), 'addO' => t('إضافة خيار'), 'req' => t('إجابة مطلوبة'), 'up' => t('أعلى'), 'down' => t('أسفل'), 'dup' => t('نسخ'), 'del' => t('حذف'), 'none' => t('لا توجد أسئلة بعد. أضف سؤالك الأول من الأزرار بالأسفل.'), 'saved' => t('تم الحفظ ✓'), 'unsaved' => t('تعديلات غير محفوظة'), 'yes' => t('نعم'), 'no' => t('لا'), 'ans' => t('إجابة المستخدم'), 'untitled' => t('سؤال بدون عنوان')]], JSON_UNESCAPED_UNICODE) ?>;</script>
<?php endif; ?>
  <script src="assets/forms.js?v=<?= asset_v('assets/forms.js') ?>"></script>
<?php
}, ['full' => true]);
