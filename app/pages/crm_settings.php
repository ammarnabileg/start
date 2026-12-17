<?php
/** إعدادات العملاء: المراحل (#66)، الـ Pipelines (#65)، الحقول المخصصة (#64)، التاجات الأوتوماتيك (#62)، وقواعد الخطط (#78 #79 #80) */
$wid = (int)ws('id');
$mgr = can('crm.manage') || is_ws_owner();
$back = function (string $h) { redirect(url('crm_settings') . '#' . $h); };
$slug = function (string $s, string $pre) { $k = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($s)), '_'); return $k !== '' ? substr($k, 0, 18) : $pre . substr(bin2hex(random_bytes(3)), 0, 5); };
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$mgr) { flash('error', t('مالكش صلاحية.')); redirect(url('crm_settings')); }
    $a = (string)($_POST['action'] ?? ''); $pal = crm_stage_palette();
    if ($a === 'seq_sync') { $r = crm_seq_sync(true); flash($r['error'] ? 'error' : 'success', $r['error'] ?: t('تمت المزامنة: %s حدثًا جديدًا، منها %s ردًا.', $r['events'], $r['replies'])); redirect(url('crm_settings') . '#apollo'); }
    if ($a === 'jobtrack') {
        save_setting('crm_jobtrack_' . $wid, !empty($_POST['on']) ? '1' : '0');
        save_setting('crm_jobtrack_cap_' . $wid, (string)max(1, min(100, (int)($_POST['cap'] ?? 10))));
        flash('success', t('اتحفظ ✓')); $back('apollo');
    }
    if ($a === 'stages') {
        $c = crm_stage_cfg(); $c['labels'] = []; $c['colors'] = []; $c['en'] = [];
        // الاسم بيتحفظ بس لو اتغير فعلًا عن الاسم الافتراضي بنفس اللغة
        $defs = crm_stage_defaults('ar'); $defsEn = crm_stage_defaults('en');
        foreach ((array)($_POST['label'] ?? []) as $k => $v) { $v = mb_substr(trim((string)$v), 0, 40); if ($v !== '' && ($defs[$k] ?? null) !== $v) $c['labels'][(string)$k] = $v; }
        foreach ((array)($_POST['label_en'] ?? []) as $k => $v) { $v = mb_substr(trim((string)$v), 0, 40); if ($v !== '' && ($defsEn[$k] ?? null) !== $v) $c['en'][(string)$k] = $v; }
        foreach ((array)($_POST['color'] ?? []) as $k => $v) if (isset($pal[$v])) $c['colors'][(string)$k] = $v;
        $cust = [];
        foreach ((array)$c['custom'] as $x) {
            if (!empty($_POST['del'][$x['key']])) {
                $st = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND stage = ?'); $st->execute([$wid, $x['key']]);
                if ((int)$st->fetchColumn()) { flash('error', t('المرحلة "%s" فيها عملاء. انقلهم لمرحلة تانية الأول.', $x['label'])); $back('stages'); }
                continue;
            }
            $x['label'] = $c['labels'][$x['key']] ?? $x['label']; $x['label_en'] = $c['en'][$x['key']] ?? ''; unset($c['en'][$x['key']]); $x['color'] = $c['colors'][$x['key']] ?? $x['color']; unset($c['labels'][$x['key']]); $cust[] = $x;
        }
        $nl = mb_substr(trim((string)($_POST['new_label'] ?? '')), 0, 40);
        if ($nl !== '' && count($cust) < 4) $cust[] = ['key' => 'c' . substr(bin2hex(random_bytes(3)), 0, 5), 'label' => $nl, 'label_en' => mb_substr(trim((string)($_POST['new_label_en'] ?? '')), 0, 40), 'color' => isset($pal[$_POST['new_color'] ?? '']) ? $_POST['new_color'] : 'teal'];
        $c['custom'] = $cust;
        save_setting('crm_stages_' . $wid, json_encode($c, JSON_UNESCAPED_UNICODE)); log_activity('crm.stages', (string)count($cust));
        flash('success', t('اتحفظ ✓')); $back('stages');
    }
    if ($a === 'pipes') {
        $o = []; $pa = crm_pipelines('ar');
        foreach ((array)($_POST['pl'] ?? []) as $k => $v) {
            $k = (string)$k; $v = mb_substr(trim((string)$v), 0, 40); $ve = mb_substr(trim((string)($_POST['pl_en'][$k] ?? '')), 0, 40);
            if (!empty($_POST['pdel'][$k]) && $k !== 'sales') continue;
            if ($v === '') $v = (string)($pa[$k] ?? ''); // الاسم اتمسح بالغلط: يفضل
            if ($v === '' && $k !== 'sales') continue;
            $o[] = ['key' => $k, 'label' => $v, 'label_en' => $ve];
        }
        foreach ((array)($_POST['pdel'] ?? []) as $k => $_) if ($k !== 'sales') db()->prepare("UPDATE crm_leads SET pipeline = 'sales' WHERE workspace_id = ? AND pipeline = ?")->execute([$wid, (string)$k]);
        $n = mb_substr(trim((string)($_POST['new_pipe'] ?? '')), 0, 40);
        if ($n !== '' && count($o) < 8) $o[] = ['key' => $slug('', 'p'), 'label' => $n, 'label_en' => mb_substr(trim((string)($_POST['new_pipe_en'] ?? '')), 0, 40)];
        save_setting('crm_pipes_' . $wid, json_encode($o, JSON_UNESCAPED_UNICODE)); flash('success', t('اتحفظ ✓')); $back('pipes');
    }
    if ($a === 'fields') {
        $o = [];
        foreach (crm_custom_fields() as $f) {
            if (!empty($_POST['fdel'][$f['key']])) continue;
            $f['label'] = mb_substr(trim((string)($_POST['flabel'][$f['key']] ?? $f['label'])), 0, 40) ?: $f['label'];
            if ($f['type'] === 'select') $f['opts'] = array_values(array_filter(array_map('trim', preg_split('/[,،]/u', (string)($_POST['fopts'][$f['key']] ?? implode(',', $f['opts'])))), 'strlen'));
            $o[] = $f;
        }
        $nl = mb_substr(trim((string)($_POST['new_label'] ?? '')), 0, 40); $ty = in_array($_POST['new_type'] ?? '', ['text', 'number', 'select'], true) ? $_POST['new_type'] : 'text';
        if ($nl !== '' && count($o) < 12) $o[] = ['key' => 'f' . substr(bin2hex(random_bytes(3)), 0, 5), 'label' => $nl, 'type' => $ty, 'opts' => $ty === 'select' ? array_values(array_filter(array_map('trim', preg_split('/[,،]/u', (string)($_POST['new_opts'] ?? ''))), 'strlen')) : []];
        save_setting('crm_fields_' . $wid, json_encode($o, JSON_UNESCAPED_UNICODE)); flash('success', t('اتحفظ ✓')); $back('fields');
    }
    if ($a === 'tagrules' || $a === 'tagrun') {
        if ($a === 'tagrules') {
            $o = []; $fs = (array)($_POST['field'] ?? []); $hs = (array)($_POST['has'] ?? []); $ts = (array)($_POST['tag'] ?? []);
            foreach ($hs as $i => $h) { $h = mb_substr(trim((string)$h), 0, 60); $tg = mb_substr(trim((string)($ts[$i] ?? '')), 0, 30); if ($h !== '' && $tg !== '') $o[] = ['field' => in_array($fs[$i] ?? '', ['any', 'name', 'company', 'title', 'country', 'note', 'email', 'phone', 'custom'], true) ? $fs[$i] : 'any', 'has' => $h, 'tag' => $tg]; }
            save_setting('crm_tagrules_' . $wid, json_encode(array_slice($o, 0, 30), JSON_UNESCAPED_UNICODE));
        }
        $n = 0; if ($a === 'tagrun' || !empty($_POST['apply'])) { $st = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? LIMIT 5000'); $st->execute([$wid]); foreach ($st->fetchAll() as $l) if (crm_auto_tag($l)) $n++; }
        flash('success', $n ? t('اتحطت تاجات على %s عميل ✓', $n) : t('اتحفظ ✓')); $back('tags');
    }
    if ($a === 'mailtpl') {
        save_setting('crm_mail_tpl_' . $wid, json_encode(['on' => !empty($_POST['on']) ? 1 : 0, 'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($_POST['color'] ?? '')) ? $_POST['color'] : '#078A4C',
            'logo' => preg_match('~^https?://~i', trim((string)($_POST['logo'] ?? ''))) ? mb_substr(trim((string)$_POST['logo']), 0, 500) : '', 'sig' => mb_substr(trim((string)($_POST['sig'] ?? '')), 0, 500), 'footer' => mb_substr(trim((string)($_POST['footer'] ?? '')), 0, 300)], JSON_UNESCAPED_UNICODE));
        flash('success', t('اتحفظ ✓')); $back('mail');
    }
}

$sc = crm_stage_cfg(); $stages = crm_stages(); $pal = crm_stage_palette(); $colors = crm_stage_colors();
$st = db()->prepare('SELECT stage, COUNT(*) n FROM crm_leads WHERE workspace_id = ? GROUP BY stage'); $st->execute([$wid]); $cnt = array_column($st->fetchAll(), 'n', 'stage');
$st = db()->prepare('SELECT pipeline, COUNT(*) n FROM crm_leads WHERE workspace_id = ? GROUP BY pipeline'); $st->execute([$wid]); $pcnt = array_column($st->fetchAll(), 'n', 'pipeline');
$custKeys = array_column((array)$sc['custom'], 'key');

render(t('إعدادات العملاء'), 'crm_settings', function () use ($mgr, $sc, $stages, $pal, $colors, $cnt, $pcnt, $custKeys) {
    $dis = $mgr ? '' : 'disabled'; $sec = 'card p-5 scroll-mt-24';
    $palSel = function (string $name, string $cur) use ($pal, $dis) { $h = '<select name="' . e($name) . '" class="input !mt-0 !py-1 !w-28 text-xs" ' . $dis . '>'; foreach ($pal as $k => $cls) $h .= '<option value="' . e($k) . '"' . ($k === $cur ? ' selected' : '') . '>' . e($k) . '</option>'; return $h . '</select>'; };
    $curColor = function (string $k) use ($colors, $pal) { $c = $colors[$k] ?? ''; foreach ($pal as $n => $cls) if ($cls === $c) return $n; return 'teal'; };
    ?>
  <?php if (!$mgr): ?><div class="mb-4 rounded-xl bg-amber-50 border border-amber-200 p-3 text-sm text-amber-800"><?= e(t('الإعدادات دي بيعدّلها مدير العملاء بس.')) ?></div><?php endif; ?>
  <div class="mb-4 flex flex-wrap gap-1.5 text-xs"><?php foreach (['stages' => ['sliders', t('المراحل')], 'pipes' => ['route', 'Pipelines'], 'mail' => ['mail', t('قالب الإيميل')]] as $k => [$ic, $v]): ?><a href="#<?= $k ?>" class="chip inline-flex items-center gap-1.5"><?= ui_icon($ic, 'w-4 h-4') ?><?= e($v) ?></a><?php endforeach; ?></div>
  <?php if (crm_has_key()): $ls = json_decode((string)setting('crm_seqsync_last_' . (int)ws('id'), ''), true) ?: []; ?>
  <section id="apollo" class="card p-5 scroll-mt-24 mb-4">
    <div class="flex flex-wrap items-start gap-3">
      <div class="flex-1 min-w-[16rem]"><h2 class="font-semibold text-ink-900 mb-1"><?= e(t('نتائج سلاسل Apollo')) ?></h2>
        <p class="text-xs text-ink-500"><?= e(t('كل ساعة نسحب نتائج إيميلات السلاسل إلى ملفات العملاء: الردود، والفتح، والنقر، والارتداد، وطلبات إلغاء الاشتراك. من يرد ويطلب اجتماعًا يصل إشعاره لمسؤوله فورًا، وتُحدَّد متابعته الآن. لا تستهلك أي رصيد.')) ?></p>
        <p class="text-xs mt-2 <?= !empty($ls['error']) ? 'text-red-600' : 'text-ink-600' ?>"><?= empty($ls['at']) ? e(t('لم تتم أي مزامنة بعد.')) : (!empty($ls['error']) ? e($ls['error']) : e(t('آخر مزامنة: %s · %s حدثًا · %s ردًا', fmt_date(date('Y-m-d H:i:s', (int)$ls['at']), 'd/m h:i A'), (int)($ls['events'] ?? 0), (int)($ls['replies'] ?? 0)))) ?></p></div>
      <?php if ($mgr): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="seq_sync"><button class="btn-ghost"><?= e(t('مزامنة الآن')) ?></button></form><?php endif; ?>
    </div>
    <div class="mt-4 pt-4 border-t border-ink-100">
      <h3 class="font-semibold text-ink-900 mb-1 flex items-center gap-1.5"><?= ui_icon('route', 'w-4 h-4') ?><?= e(t('تتبّع تغيّر الوظائف')) ?></h3>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('مرة في اليوم نفحص عملاءك اللي من Apollo، ولو حد غيّر شركته أو منصبه نحدّث بياناته، نسجّلها في تايم لاين العميل، ونبّه مسؤوله — فرصة تتواصل من جديد.')) ?>
        <span class="text-amber-700 font-medium"><?= e(t('بيصرف كريديت Apollo: كل فحص = كريديت، فحدد سقف يومي.')) ?></span></p>
      <?php $jcOn = crm_jobtrack_on(); $jcCap = crm_jobtrack_cap(); $jcDay = (string)setting('crm_jobtrack_day_' . (int)ws('id'), ''); ?>
      <form method="post" class="flex flex-wrap items-end gap-3"><?= csrf_field() ?><input type="hidden" name="action" value="jobtrack">
        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="on" value="1" <?= $jcOn ? 'checked' : '' ?> <?= $dis ?>><?= e(t('فعّل التتبّع')) ?></label>
        <label class="text-xs text-ink-600"><?= e(t('أقصى فحص في اليوم')) ?><input type="number" name="cap" min="1" max="100" value="<?= (int)$jcCap ?>" class="input !mt-1 !py-1 !w-24 text-sm" <?= $dis ?>></label>
        <?php if ($mgr): ?><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ')) ?></button><?php endif; ?>
        <?php if ($jcOn): ?><span class="text-[11px] text-ink-400"><?= $jcDay === gmdate('Y-m-d') ? e(t('اتفحص النهارده ✓')) : e(t('هيتفحص في التشغيل اليومي الجاي')) ?></span><?php endif; ?>
      </form>
    </div>
  </section>
  <?php endif; ?>
  <div class="grid xl:grid-cols-2 gap-4">
    <section id="stages" class="<?= $sec ?>"><h2 class="font-semibold text-ink-900 mb-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M16 4v4M8 10v4M16 16v4"/></svg> <?= e(t('المراحل')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('غيّر الأسماء والألوان، وضيف لحد 4 مراحل زيادة (بتتحط قبل "بقى عميل"). "جديد" و"بقى عميل" و"مش مناسب" أساسيين في التقارير فمابيتمسحوش.')) ?></p>
      <?php $tot = max(1, array_sum(array_map('intval', array_intersect_key($cnt ?? [], $stages)))); ?><div class="st-flow"><?php $i = 0; foreach ($stages as $k => $v): $n = (int)($cnt[$k] ?? 0); ?><div class="st-step"><span class="st-dot <?= e($colors[$k]) ?>"><?= ++$i ?></span><b><?= e($v) ?></b><em><?= $n ?></em><i style="--w:<?= (int)round(100 * $n / $tot) ?>%"></i></div><?php endforeach; ?></div>
      <form method="post" class="space-y-1.5 st-form" data-confirm="<?= e(t('سيتم حذف العناصر المحددة نهائيًا. متابعة؟')) ?>" data-confirm-if="[name^=del]:checked,[name^=pdel]:checked,[name^=fdel]:checked"><?= csrf_field() ?><input type="hidden" name="action" value="stages">
        <?php $stAr = crm_stages('ar'); $stEn = crm_stages('en'); $stDefEn = crm_stage_defaults('en'); ?>
        <div class="st-langh flex items-center gap-2 text-[11px] text-ink-500 font-medium"><span class="w-24 shrink-0"></span><span class="flex-1">العربية</span><span class="flex-1" dir="ltr" style="text-align:start">English</span><span class="w-[150px]"></span></div>
        <?php foreach ($stages as $k => $v): $isC = in_array($k, $custKeys, true); ?>
          <div class="st-row flex items-center gap-2 text-sm"><span class="st-pill w-24 shrink-0 text-center text-[11px] px-2 py-0.5 rounded-full <?= e($colors[$k]) ?>"><?= e($v) ?></span>
            <input name="label[<?= e($k) ?>]" value="<?= e($stAr[$k] ?? $v) ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" lang="ar" placeholder="الاسم بالعربية" <?= $dis ?>><input name="label_en[<?= e($k) ?>]" value="<?= e($stEn[$k] ?? '') ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" lang="en" placeholder="<?= e($stDefEn[$k] ?? 'English name') ?>" <?= $dis ?>><?= $palSel('color[' . $k . ']', $curColor($k)) ?>
            <span class="st-cnt w-10 text-[11px] text-ink-400 text-center"><b><?= (int)($cnt[$k] ?? 0) ?></b> <?= e(t('عميل')) ?></span>
            <?php if ($isC): ?><label class="text-[11px] text-red-600 flex items-center gap-1"><input type="checkbox" name="del[<?= e($k) ?>]" value="1" <?= $dis ?>><?= ui_icon('trash', 'w-3.5 h-3.5') ?> <?= e(t('حذف')) ?></label><?php else: ?><span class="w-6"></span><?php endif; ?></div>
        <?php endforeach; ?>
        <?php if (count($custKeys) < 4): ?><div class="flex items-center gap-2 pt-2 border-t border-ink-100"><input name="new_label" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" placeholder="+ مرحلة جديدة (مثلًا: تفاوض)" <?= $dis ?>><input name="new_label_en" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" placeholder="+ New stage (e.g. Negotiation)" <?= $dis ?>><?= $palSel('new_color', 'teal') ?></div><?php endif; ?>
        <?php if ($mgr): ?><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ')) ?></button><?php endif; ?></form>
      <p class="text-[11px] text-ink-400 mt-2"><?= e(t('احتمال الإغلاق لكل مرحلة وتوقع الإيراد في نافذة الإعدادات في صفحة العملاء، والنتيجة في تقارير المبيعات.')) ?></p></section>

    <section id="pipes" class="<?= $sec ?>"><h2 class="font-semibold text-ink-900 mb-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 19a2 2 0 100-4 2 2 0 000 4zM18 9a2 2 0 100-4 2 2 0 000 4zM6 15V9a4 4 0 014-4h6M18 9v6a4 4 0 01-4 4H8"/></svg> <?= e(t('أكتر من Pipeline')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('افصل المبيعات عن التوظيف أو الشراكات. كل Pipeline ليه قايمته ولوحته في صفحة العملاء، والعميل تقدر تنقله من تفاصيله.')) ?></p>
      <form method="post" class="space-y-1.5 st-form" data-confirm="<?= e(t('سيتم حذف العناصر المحددة نهائيًا. متابعة؟')) ?>" data-confirm-if="[name^=del]:checked,[name^=pdel]:checked,[name^=fdel]:checked"><?= csrf_field() ?><input type="hidden" name="action" value="pipes">
        <?php $plAr = crm_pipelines('ar'); $plRaw = []; foreach ((json_decode((string)setting('crm_pipes_' . (int)ws('id'), ''), true) ?: []) as $x) if (!empty($x['key'])) $plRaw[$x['key']] = (string)($x['label_en'] ?? ''); ?>
        <div class="flex items-center gap-2 text-[11px] text-ink-500 font-medium"><span class="flex-1">العربية</span><span class="flex-1" dir="ltr" style="text-align:start">English</span><span class="w-[110px]"></span></div>
        <?php foreach ($plAr as $k => $v): ?><div class="pl-row flex items-center gap-2 text-sm"><input name="pl[<?= e($k) ?>]" value="<?= e($v) ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" placeholder="الاسم بالعربية" <?= $dis ?>><input name="pl_en[<?= e($k) ?>]" value="<?= e($plRaw[$k] ?? '') ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" placeholder="<?= e($k === 'sales' ? 'Sales' : 'English name') ?>" <?= $dis ?>><span class="text-[11px] text-ink-400 w-16 text-center"><?= e(t('%s عميل', (int)($pcnt[$k] ?? 0))) ?></span>
          <?php if ($k !== 'sales'): ?><label class="text-[11px] text-red-600 flex items-center gap-1" title="<?= e(t('عملاءه هيرجعوا للمبيعات')) ?>"><input type="checkbox" name="pdel[<?= e($k) ?>]" value="1" <?= $dis ?>><?= ui_icon('trash', 'w-3.5 h-3.5') ?> <?= e(t('حذف')) ?></label><?php else: ?><span class="w-6"></span><?php endif; ?></div><?php endforeach; ?>
        <div class="flex items-center gap-2"><input name="new_pipe" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" placeholder="+ Pipeline جديد (مثلًا: توظيف)" <?= $dis ?>><input name="new_pipe_en" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" placeholder="+ New pipeline (e.g. Hiring)" <?= $dis ?>></div>
        <?php if ($mgr): ?><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ')) ?></button><?php endif; ?></form></section>

    <section id="fields" hidden class="hidden <?= $sec ?>"><h2 class="font-semibold text-ink-900 mb-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h6v6H4zM14 14h6v6h-6zM10 7h4a3 3 0 013 3v4M7 10v4a3 3 0 003 3h4"/></svg> <?= e(t('حقول مخصصة')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('خانات زيادة بتظهر في تفاصيل كل عميل، زي الميزانية أو المنتج المطلوب أو المدينة. التاجات الأوتوماتيك تقدر تقراها.')) ?></p>
      <form method="post" class="space-y-1.5" data-confirm="<?= e(t('سيتم حذف العناصر المحددة نهائيًا. متابعة؟')) ?>" data-confirm-if="[name^=del]:checked,[name^=pdel]:checked,[name^=fdel]:checked"><?= csrf_field() ?><input type="hidden" name="action" value="fields">
        <?php foreach (crm_custom_fields() as $f): ?><div class="flex flex-wrap items-center gap-2 text-sm"><input name="flabel[<?= e($f['key']) ?>]" value="<?= e($f['label']) ?>" class="input !mt-0 !py-1 text-sm flex-1 min-w-[120px]" <?= $dis ?>><span class="text-[11px] rounded bg-ink-100 px-1.5"><?= e(['text' => t('نص'), 'number' => t('رقم'), 'select' => t('اختيارات')][$f['type']]) ?></span>
          <?php if ($f['type'] === 'select'): ?><input name="fopts[<?= e($f['key']) ?>]" value="<?= e(implode('، ', $f['opts'])) ?>" class="input !mt-0 !py-1 text-xs flex-1 min-w-[140px]" <?= $dis ?>><?php endif; ?>
          <label class="text-[11px] text-red-600 flex items-center gap-1"><input type="checkbox" name="fdel[<?= e($f['key']) ?>]" value="1" <?= $dis ?>><?= ui_icon('trash', 'w-3.5 h-3.5') ?> <?= e(t('حذف')) ?></label></div><?php endforeach; ?>
        <div class="flex flex-wrap gap-2 pt-2 border-t border-ink-100"><input name="new_label" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1 min-w-[120px]" placeholder="<?= e(t('+ حقل جديد (مثلًا: المدينة)')) ?>" <?= $dis ?>>
          <select name="new_type" class="input !mt-0 !py-1 !w-28 text-xs" <?= $dis ?>><option value="text"><?= e(t('نص')) ?></option><option value="number"><?= e(t('رقم')) ?></option><option value="select"><?= e(t('اختيارات')) ?></option></select>
          <input name="new_opts" class="input !mt-0 !py-1 text-xs w-full" placeholder="<?= e(t('للاختيارات: الرياض، جدة، الدمام')) ?>" <?= $dis ?>></div>
        <?php if ($mgr): ?><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ')) ?></button><?php endif; ?></form></section>

    <section id="tags" hidden class="hidden <?= $sec ?>"><h2 class="font-semibold text-ink-900 mb-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4h8l10 10-8 8zM7.5 8.5h.01"/></svg> <?= e(t('تاجات أوتوماتيك')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('لو الخانة فيها الكلمة دي، العميل ياخد التاج ده لوحده أول ما يتضاف. مثلًا: الشركة فيها "مطعم" ← مطاعم، أو الرقم يبدأ بـ 966 ← السعودية.')) ?></p>
      <?php $fl = ['any' => t('أي خانة'), 'company' => t('الشركة'), 'title' => t('المسمى'), 'name' => t('الاسم'), 'country' => t('الدولة'), 'phone' => t('الرقم يبدأ بـ'), 'email' => t('الإيميل'), 'note' => t('الملاحظات'), 'custom' => t('الحقول المخصصة')]; $rules = crm_tag_rules(); $rules[] = ['field' => 'any', 'has' => '', 'tag' => '']; $rules[] = ['field' => 'any', 'has' => '', 'tag' => '']; ?>
      <form method="post" class="space-y-1.5"><?= csrf_field() ?><input type="hidden" name="action" value="tagrules">
        <?php foreach ($rules as $r): ?><div class="grid grid-cols-[110px_1fr_1fr] gap-1.5 text-sm"><select name="field[]" class="input !mt-0 !py-1 text-xs" <?= $dis ?>><?php foreach ($fl as $k => $v): ?><option value="<?= $k ?>" <?= $r['field'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
          <input name="has[]" value="<?= e($r['has']) ?>" class="input !mt-0 !py-1 text-sm" dir="auto" placeholder="<?= e(t('فيها…')) ?>" <?= $dis ?>><input name="tag[]" value="<?= e($r['tag']) ?>" class="input !mt-0 !py-1 text-sm" dir="auto" placeholder="<?= e(t('← التاج')) ?>" <?= $dis ?>></div><?php endforeach; ?>
        <?php if ($mgr): ?><div class="flex flex-wrap items-center gap-2"><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ')) ?></button><label class="flex items-center gap-1 text-xs"><input type="checkbox" name="apply" value="1"> <?= e(t('وطبّقها على العملاء الموجودين')) ?></label></div><?php endif; ?></form></section>

    <?php $mt = crm_mail_tpl(); ?>
    <section id="mail" class="<?= $sec ?> xl:col-span-2"><h2 class="font-semibold text-ink-900 mb-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v12H3zM3 7l9 7 9-7"/></svg> <?= e(t('قالب الإيميل')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('شكل موحد لكل إيميلات العملاء (من التفاصيل، والخطط، والإيميل الجماعي): لوجو ولون وتوقيع. كل إيميل فيه رابط إلغاء اشتراك، واللي يلغي مابيوصلوش حاجة تاني.')) ?></p>
      <div class="grid lg:grid-cols-2 gap-4 mt-wrap"><form method="post" class="space-y-2 text-sm mt-pro" id="mt-form"><?= csrf_field() ?><input type="hidden" name="action" value="mailtpl">
        <label class="mt-on flex items-center gap-2"><input type="checkbox" name="on" value="1" <?= $mt['on'] ? 'checked' : '' ?> <?= $dis ?>> <b><?= e(t('استخدم القالب')) ?></b></label>
        <fieldset class="mt-grp"><legend><?= e(t('هوية العلامة')) ?></legend><div class="grid grid-cols-[1fr_90px] gap-2"><label class="text-xs text-ink-600"><?= e(t('اللوجو')) ?><input name="logo" value="<?= e($mt['logo']) ?>" class="input text-sm" dir="ltr" <?= $dis ?>></label><label class="text-xs text-ink-600"><?= e(t('اللون')) ?><input type="color" name="color" value="<?= e($mt['color']) ?>" class="input !h-10 !p-1" <?= $dis ?>></label></div>
        </fieldset><fieldset class="mt-grp"><legend><?= e(t('التوقيع والتذييل')) ?></legend><label class="block text-xs text-ink-600"><?= e(t('التوقيع')) ?><textarea name="sig" data-ai="auto_msg,improve" rows="3" class="input text-sm" dir="auto" <?= $dis ?>><?= e($mt['sig']) ?></textarea></label>
        <label class="block text-xs text-ink-600"><?= e(t('سطر تحت (العنوان، الرقم الضريبي…)')) ?><input name="footer" value="<?= e($mt['footer']) ?>" class="input text-sm" dir="auto" <?= $dis ?>></label>
        </fieldset><?php if ($mgr): ?><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ')) ?></button><?php endif; ?></form>
        <div class="mt-side"><div class="mt-pvbar"><b><?= e(t('معاينة')) ?></b><span class="mt-dev"><button type="button" class="on" data-dev="d"><?= e(t('حاسوب')) ?></button><button type="button" data-dev="m"><?= e(t('جوال')) ?></button></span></div>
        <div class="mt-client"><div class="mt-mhead"><span class="mt-av"><?= e(mb_substr((string)(ws('name') ?? 'A'), 0, 1)) ?></span><div><b><?= e((string)(ws('name') ?? '')) ?></b><small><?= e(t('إلى: أحمد')) ?></small></div><em><?= e(t('الآن')) ?></em></div><div class="mt-subj"><?= e(t('عرضنا الخاص لك')) ?></div><div class="rounded-xl border border-ink-200 overflow-hidden"><?= crm_mail_wrap(nl2br(e(t("أهلًا أحمد،
ده مثال لشكل الإيميل اللي هيوصل لعملائك."))), '#') ?></div></div></div></div></section>


  </div>
  <script>window.CSET = <?= json_encode(['mgr' => $mgr, 'pal' => $pal, 'ws' => (string)(ws('name') ?? ''), 'brand' => ['#078A4C', '#078A4C', '#078A4C', '#147A4D', '#147A4D', '#ea580c', '#078A4C', '#081510'],
    'T' => ['del' => t('احذف'), 'leads' => t('عدد العملاء'), 'main' => t('الأساسي'), 'text' => t('نص'), 'num' => t('رقم'), 'sel' => t('اختيارات'), 'textEx' => t('اكتب هنا…'), 'optAdd' => t('اختيار + Enter'), 'fPrev' => t('هيظهر في ملف العميل كده:'),
      'if' => t('لو'), 'has' => t('فيها'), 'tag' => t('تاج'), 'addRule' => t('ضيف قاعدة'), 'tryT' => t('جرّب القواعد'), 'tryCo' => t('اسم شركة أو مسمى… مثلًا: مطعم الشام'), 'tryPh' => t('رقم… مثلًا: 9665…'), 'noTag' => t('مفيش تاج هيتحط'),
      'mailBody' => t("أهلًا أحمد،\nده مثال لشكل الإيميل اللي هيوصل لعملائك."), 'unsub' => t('مش عاوز إيميلات تاني'), 'cta' => t('احجز ميعاد'), 'logoUp' => t('ارفع اللوجو أو اختاره من المكتبة'), 'logoCh' => t('غيّر اللوجو'), 'logoRm' => t('شيله')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
  <script>document.addEventListener("click",function(e){var b=e.target.closest("[data-dev]");if(!b)return;var w=b.closest(".mt-side");w.querySelectorAll("[data-dev]").forEach(function(x){x.classList.toggle("on",x===b)});w.classList.toggle("mob",b.dataset.dev==="m");});</script>
  <script src="assets/crm-set-ux.js?v=<?= asset_v('assets/crm-set-ux.js') ?>"></script>
<?php });
