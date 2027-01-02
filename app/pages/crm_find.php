<?php
/** إدارة العملاء ← ابحث عن أشخاص: بحث مباشر في قاعدة Apollo بفلاتر، وكشف بالجملة يضيف للـ Leads. بيظهر بس لو Apollo مربوط */
if (!crm_apollo_connected()) redirect(url(can('crm.manage') ? 'crm' : 'prospects')); // مش مربوط خالص: رجّعه. مربوط بس المفتاح محتاج إصلاح: الصفحة تفتح وتشرح
$wid = (int)ws('id');
$uid = (int)(current_user()['id'] ?? 0);
$prefs = crm_prefs();
$canReveal = can('crm.reveal');
$json = function (array $a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
$bad = function (Throwable $ex) use ($json) { /* تفاصيل الأعطال في السجل، ورسالة مفهومة للمستخدم */
    if (!($ex instanceof CrmException)) error_log('crm_find: ' . $ex->getMessage());
    $json(['ok' => false, 'error' => $ex instanceof CrmException ? $ex->getMessage() : t('تعذّر الاتصال بـ Apollo. حاول مرة أخرى.'), 'plan' => $ex instanceof CrmPlanException]);
};
$seniorL = ['owner' => t('مالك'), 'founder' => t('مؤسس'), 'c_suite' => 'C-Level', 'partner' => t('شريك'), 'vp' => 'VP', 'head' => t('رئيس قسم'), 'director' => t('مدير إدارة'), 'manager' => t('مدير')];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $txt = function (string $k, int $n) { return mb_substr(trim(is_scalar($_POST[$k] ?? '') ? (string)($_POST[$k] ?? '') : ''), 0, $n); };
    $arr = function (string $k, array $ok) { return array_values(array_intersect(array_map('strval', array_filter((array)($_POST[$k] ?? []), 'is_scalar')), $ok)); };
    $filters = ['titles' => $txt('titles', 300), 'seniorities' => $arr('seniorities', array_map('strval', array_keys($seniorL))), 'locations' => $txt('locations', 300),
        'sizes' => $arr('sizes', array_map('strval', array_keys(crm_sizes()))), 'keywords' => $txt('keywords', 200), 'domains' => $txt('domains', 1000), 'rev_min' => '', 'rev_max' => ''];
    if (in_array($action, ['search', 'save_search'], true)) {
        foreach (['rev_min', 'rev_max'] as $k) { $v = crm_num($txt($k, 30)); if ($v === false) $json(['ok' => false, 'error' => t('اكتب الإيرادات أرقامًا فقط.')]); $filters[$k] = $v === null ? '' : (string)(int)$v; }
        if ($filters['rev_min'] !== '' && $filters['rev_max'] !== '' && (int)$filters['rev_min'] > (int)$filters['rev_max']) $json(['ok' => false, 'error' => t('الحد الأدنى للإيرادات أكبر من الحد الأقصى.')]);
        if (!array_filter($filters, function ($x) { return $x !== '' && $x !== []; })) $json(['ok' => false, 'error' => t('اختر فلترًا واحدًا على الأقل.')]); /* بحث بلا فلاتر = قاعدة Apollo كلها */
    }
    if ($action === 'lookalike') { try { $json(crm_lookalike() + ['ok' => false]); } catch (Throwable $ex) { $bad($ex); } }
    if ($action === 'save_search') {
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        if ($name === '') $json(['ok' => false, 'error' => t('اكتب اسم للبحث.')]);
        $st = db()->prepare('SELECT name FROM crm_searches WHERE workspace_id = ?'); $st->execute([$wid]); $names = $st->fetchAll(PDO::FETCH_COLUMN);
        if (count($names) >= 30) $json(['ok' => false, 'error' => t('الحد الأقصى 30 بحثًا محفوظًا. احذف بحثًا أولًا.')]); /* الزائد كان يختفي من القائمة ويظل يعمل يوميًا */
        if (in_array(mb_strtolower($name), array_map('mb_strtolower', $names), true)) $json(['ok' => false, 'error' => t('يوجد بحث محفوظ بهذا الاسم.')]);
        db()->prepare('INSERT INTO crm_searches (workspace_id, user_id, name, filters) VALUES (?, ?, ?, ?)')->execute([$wid, $uid ?: null, $name, json_encode($filters, JSON_UNESCAPED_UNICODE)]);
        $id = (int)db()->lastInsertId();
        try { crm_search_run($id, true); } catch (Throwable $ex) { db()->prepare('DELETE FROM crm_searches WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]); $bad($ex); } /* فشل التشغيل لا يترك بحثًا معطلًا */
        log_activity('crm.search_save', $name);
        $json(['ok' => true, 'searches' => crm_searches()]);
    }
    if ($action === 'del_search') {
        $st = db()->prepare('SELECT * FROM crm_searches WHERE id = ? AND workspace_id = ?'); $st->execute([(int)($_POST['id'] ?? 0), $wid]); $s = $st->fetch();
        if (!$s) $json(['ok' => false, 'error' => t('البحث ده مش موجود.')]);
        if (!crm_search_mine($s)) $json(['ok' => false, 'error' => t('يحذف البحث صاحبه أو مدير العملاء فقط.')]);
        db()->prepare('DELETE FROM crm_searches WHERE id = ? AND workspace_id = ?')->execute([(int)$s['id'], $wid]); log_activity('crm.search_del', (string)$s['name']);
        $json(['ok' => true, 'searches' => crm_searches()]);
    }
    if ($action === 'run_search') {
        try { $r = crm_search_run((int)($_POST['id'] ?? 0)); } catch (Throwable $ex) { $bad($ex); }
        $json(['ok' => true, 'new' => $r['new'], 'searches' => crm_searches()]);
    }
    $onlyNew = null;
    if ($action === 'show_new') {
        // الجداد بس من بحث محفوظ، وبعدها بيتعلّموا إنهم اتشافوا
        $st = db()->prepare('SELECT user_id, filters, new_ids FROM crm_searches WHERE id = ? AND workspace_id = ?'); $st->execute([(int)($_POST['id'] ?? 0), $wid]);
        $s = $st->fetch(); if (!$s) $json(['ok' => false, 'error' => t('البحث ده مش موجود.')]);
        $filters = json_decode((string)$s['filters'], true) ?: [];
        $onlyNew = array_flip((array)json_decode((string)$s['new_ids'], true));
        $clearNew = crm_search_mine($s) ? (int)$_POST['id'] : 0; /* الزميل يرى الجديد دون أن يصفّره عن صاحبه */
        $action = 'search';
    }
    if ($action === 'search') {
        try {
            $r = crm_people_search($filters, (int)($_POST['page'] ?? 1));
            if ($onlyNew !== null) {
                $more = (count($r['people']) >= 25) ? crm_people_search($filters, 2)['people'] : [];
                $r['people'] = array_values(array_filter(array_merge($r['people'], $more), function ($p) use ($onlyNew) { return isset($onlyNew[$p['id']]); }));
                $left = array_values(array_diff(array_map('strval', array_keys($onlyNew)), array_map('strval', array_column($r['people'], 'id')))); /* ما لم يظهر يبقى جديدًا */
                $r['total'] = count($r['people']); $r['onlyNew'] = true;
                if (!empty($clearNew)) db()->prepare('UPDATE crm_searches SET new_ids = ?, new_count = ? WHERE id = ? AND workspace_id = ?')->execute([$r['people'] && $left ? json_encode($left) : null, $r['people'] ? count($left) : 0, $clearNew, $wid]);
            }
        } catch (Throwable $ex) { $bad($ex); }
        // مين اتكشف قبل كده
        $ids = array_column($r['people'], 'id');
        $known = [];
        if ($ids) {
            $st = db()->prepare('SELECT id, ext_id, owner_id FROM crm_leads WHERE workspace_id = ? AND ext_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $st->execute(array_merge([$wid], $ids));
            foreach ($st->fetchAll() as $x) $known[$x['ext_id']] = crm_can_edit($x) ? (int)$x['id'] : -1; /* -1: عند زميل، بلا رابط */
        }
        foreach ($r['people'] as &$p) $p['lead'] = $known[$p['id']] ?? 0; unset($p);
        $json(['ok' => true] + $r + ['left' => max(0, (int)$prefs['daily_limit'] - crm_reveals_today($uid)), 'searches' => $onlyNew !== null ? crm_searches() : null, 'filters' => $filters]);
    }
    if ($action === 'reveal') {
        if (!$canReveal) $json(['ok' => false, 'error' => t('مالكش صلاحية الكشف.')]);
        $people = json_decode((string)($_POST['people'] ?? ''), true); $people = is_array($people) ? array_values(array_filter($people, 'is_array')) : [];
        if (!$people) $json(['ok' => false, 'error' => t('لم تحدد أي شخص.')]);
        if (count($people) > 25) $json(['ok' => false, 'error' => t('الحد الأقصى 25 شخصًا في المرة الواحدة.')]);
        @set_time_limit(300);
        $list = $txt('list', 30); $str = function ($v) { return is_scalar($v) ? (string)$v : ''; };
        $done = []; $err = null; $skip = 0; $fresh = 0;
        $tag = function (int $id) use ($list, &$err) { if ($list === '') return; try { crm_add_tag($id, $list); } catch (CrmException $ex) { $err = $ex->getMessage(); } };
        foreach ($people as $p) {
            $pid = $str($p['id'] ?? ''); if (!preg_match('/^[\w-]{1,64}$/', $pid)) { $skip++; continue; }
            $st = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND ext_id = ? LIMIT 1');
            $st->execute([$wid, $pid]);
            if ($xl = $st->fetch()) { if (!crm_can_edit($xl)) { $skip++; $done[$pid] = -1; continue; } $done[$pid] = (int)$xl['id']; $tag((int)$xl['id']); continue; } // مانصرفش كريديت تاني
            try {
                $l = crm_reveal_guard($prefs, function () use ($p, $pid, $prefs, $str) { return crm_reveal(['id' => 0, 'name' => mb_substr($str($p['company'] ?? ''), 0, 255), 'country' => $str($p['country'] ?? '')], $pid, $prefs); });
                $done[$pid] = (int)$l['id']; $fresh++; $tag((int)$l['id']);
            } catch (CrmLockedException $ex) { $skip++; $done[$pid] = -1; continue; } catch (CrmException $ex) { $err = $ex->getMessage(); break; } catch (Throwable $ex) { error_log('crm_find reveal: ' . $ex->getMessage()); $err = t('تعذّر الاتصال بـ Apollo. حاول مرة أخرى.'); break; }
        }
        $json(['ok' => true, 'done' => $done, 'fresh' => $fresh, 'skip' => $skip, 'error' => $err, 'left' => max(0, (int)$prefs['daily_limit'] - crm_reveals_today($uid))]);
    }
    $json(['ok' => false, 'error' => t('بيانات ناقصة')]);
}

$icp = (array)($prefs['icp'] ?? []);
render(t('ابحث عن أشخاص'), 'crm_find', function () use ($icp, $seniorL, $canReveal, $prefs, $uid, $wid) {
    $left = max(0, (int)$prefs['daily_limit'] - crm_reveals_today($uid));
    ?>
    <?= crm_key_banner() ?>
    <div class="grid lg:grid-cols-[300px,1fr] gap-5">
      <form id="fd-form" data-no-ajax class="card p-4 space-y-3 self-start lg:sticky lg:top-20 lg:max-h-[calc(100vh-6rem)] lg:overflow-y-auto">
        <h2 class="text-xs font-semibold text-ink-600"><?= e(t('الشخص')) ?></h2>
        <label class="block"><span class="label"><?= e(t('المسمى الوظيفي')) ?></span><input class="input" name="titles" value="<?= e($icp['titles'] ?? '') ?>" placeholder="<?= e(t('مثلاً: Owner, Marketing Manager')) ?>"></label>
        <fieldset><legend class="label"><?= e(t('المستوى')) ?></legend><div class="flex flex-wrap gap-1.5">
          <?php foreach ($seniorL as $k => $v): ?><label class="cursor-pointer"><input type="checkbox" name="seniorities[]" value="<?= e($k) ?>" class="peer sr-only"><span class="inline-block px-2.5 py-1.5 rounded-lg border border-ink-200 text-xs text-ink-600 peer-checked:bg-brand-600 peer-checked:text-white peer-checked:border-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500"><?= e($v) ?></span></label><?php endforeach; ?></div></fieldset>
        <h2 class="text-xs font-semibold text-ink-600 pt-2 border-t border-ink-100"><?= e(t('الموقع الجغرافي')) ?></h2>
        <label class="block"><span class="label"><?= e(t('الدولة أو المدينة')) ?></span><input class="input" name="locations" dir="auto" value="<?= e(implode(', ', (array)($icp['locations'] ?? []))) ?>" maxlength="300" placeholder="<?= e(t('مثال: Egypt, Riyadh')) ?>"></label>
        <h2 class="text-xs font-semibold text-ink-600 pt-2 border-t border-ink-100"><?= e(t('الشركة')) ?></h2>
        <fieldset><legend class="label"><?= e(t('حجم الشركة')) ?></legend><div class="flex flex-wrap gap-1.5">
          <?php foreach (crm_sizes() as $k => $v): ?><label class="cursor-pointer"><input type="checkbox" name="sizes[]" value="<?= e($k) ?>" class="peer sr-only" <?= in_array($k, (array)($icp['sizes'] ?? []), true) ? 'checked' : '' ?>><span class="inline-block px-2.5 py-1.5 rounded-lg border border-ink-200 text-xs text-ink-600 peer-checked:bg-brand-600 peer-checked:text-white peer-checked:border-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500" dir="ltr"><?= e($v) ?></span></label><?php endforeach; ?></div></fieldset>
        <fieldset><legend class="label"><?= e(t('إيرادات الشركة السنوية ($)')) ?></legend><div class="grid grid-cols-2 gap-2"><input class="input" name="rev_min" inputmode="numeric" dir="ltr" aria-label="<?= e(t('الحد الأدنى للإيرادات')) ?>" placeholder="<?= e(t('الحد الأدنى')) ?>"><input class="input" name="rev_max" inputmode="numeric" dir="ltr" aria-label="<?= e(t('الحد الأقصى للإيرادات')) ?>" placeholder="<?= e(t('الحد الأقصى')) ?>"></div></fieldset>
        <label class="block"><span class="label"><?= e(t('مجال أو كلمات')) ?></span><input class="input" name="keywords" value="<?= e($icp['keywords'] ?? '') ?>" placeholder="<?= e(t('مثلاً: restaurants')) ?>"></label>
        <label class="block"><span class="label"><?= e(t('نطاقات شركات محددة (اختياري)')) ?></span><input class="input" name="domains" dir="ltr" placeholder="company.com, other.com"></label>
        <button type="button" id="fd-look" class="btn-ghost w-full text-sm" title="<?= e(t('يملأ الفلاتر بالصفات الأكثر تكرارًا بين العملاء الذين كسبتهم')) ?>"><?= ui_icon('spark', 'w-4 h-4') ?> <?= e(t('أشخاص يشبهون أفضل عملائي')) ?></button>
        <div class="flex gap-2"><button class="btn-primary flex-1" id="fd-go"><?= ui_icon('search', 'w-4 h-4') ?> <?= e(t('ابحث')) ?></button><button type="button" id="fd-save" class="btn-ghost" title="<?= e(t('احفظ البحث ليُعاد تشغيله يوميًا')) ?>"><?= ui_icon('star', 'w-4 h-4') ?> <?= e(t('احفظ')) ?></button></div>
        <p class="text-[11px] text-ink-500"><?= e(t('البحث لا يستهلك رصيدًا. يُستهلك الرصيد عند كشف رقم أو بريد إلكتروني.')) ?></p>
      </form>
      <div>
        <div id="fd-saved" class="mb-4"></div>
        <div id="fd-bar" class="sticky top-16 z-20 flex flex-wrap items-center gap-2 mb-3 rounded-2xl border border-ink-200 bg-white px-3 py-2 shadow-sm">
          <label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" id="fd-all" class="rounded"><span id="fd-total" aria-live="polite" class="text-ink-700 font-medium"><?= e(t('تحديد الكل')) ?></span></label>
          <span class="text-xs rounded-full bg-ink-100 text-ink-600 px-2.5 py-1 ms-auto"><?= e(t('المتبقي لك اليوم')) ?>: <b id="fd-left"><?= (int)$left ?></b></span>
          <?php if ($canReveal): ?><input id="fd-list-name" list="fd-lists" class="input !w-40 !py-1.5 text-sm" maxlength="30" aria-label="<?= e(t('أضفهم إلى قائمة (اختياري)')) ?>" placeholder="<?= e(t('أضفهم إلى قائمة (اختياري)')) ?>"><datalist id="fd-lists"><?php foreach (crm_tag_names() as $tg): ?><option value="<?= e($tg) ?>"><?php endforeach; ?></datalist>
          <button type="button" id="fd-reveal" class="btn-primary" disabled><?= e(t('كشف وإضافة إلى العملاء')) ?></button><?php endif; ?>
        </div>
        <div id="fd-list" class="card divide-y divide-ink-100 overflow-hidden" aria-busy="false"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('search', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e(t('ابحث عن صنّاع القرار')) ?></div><div class="ds-state-text"><?= e(t('اختر الفلاتر ثم اضغط «ابحث»، أو ابدأ بأشخاص يشبهون أفضل عملائك.')) ?></div></div></div>
        <div class="flex justify-center gap-2 mt-3"><button type="button" id="fd-prev" class="btn-ghost hidden" aria-label="<?= e(t('السابق')) ?>">‹</button><span id="fd-page" class="text-sm text-ink-500 self-center"></span><button type="button" id="fd-next" class="btn-ghost hidden" aria-label="<?= e(t('التالي')) ?>">›</button></div>
      </div>
    </div>
    <script<?= csp_nz() ?>>window.FD = <?= json_encode(['searches' => crm_searches(), 'url' => url('crm_find'), 'csrf' => csrf_token(), 'leads' => url('prospects', ['lead' => 0]), 'store' => 'fd-f-' . $wid . '-' . $uid, 'left' => $left, 'canReveal' => $canReveal,
        'tr' => ['hPerson' => t('الشخص'), 'hCompany' => t('الشركة'), 'hPlace' => t('الموقع الجغرافي'), 'hData' => t('البيانات المتاحة'), 'total' => t('%s شخص'), 'none' => t('لا توجد نتائج. وسّع الفلاتر.'), 'reveal' => t('كشف %s وإضافتهم إلى العملاء'), 'revealing' => t('جارٍ الكشف…'), 'inLeads' => t('ضمن عملائك'),
            'email' => t('إيميل'), 'phone' => t('رقم'), 'done' => t('كُشف %s وأُضيفوا إلى العملاء. قد يستغرق وصول الأرقام بضع دقائق.'), 'err' => t('حدث خطأ. حاول مرة أخرى.'), 'searching' => t('جارٍ البحث…'),
            'plan' => t('خطة Apollo الحالية لا تسمح بهذا البحث. تأكد من ترقية الخطة ومن أن المفتاح Master Key.'), 'emp' => t('موظف'), 'confirm' => t('سيُستهلك حتى %s من رصيد Apollo. هل تريد المتابعة؟'),
            'lookNo' => t('يلزم عميلان على الأقل في مرحلة الفوز أو الاهتمام لتحديد من يشبههم.'), 'lookWon' => t('مُلئت الفلاتر من %s عميل كسبتهم. عدّلها إن أردت ثم اضغط «ابحث».'), 'lookWarm' => t('مُلئت الفلاتر من %s عميل مهتم، لأن العملاء الذين كسبتهم غير كافين بعد.'),
            'saved' => t('بحوث محفوظة · تُعاد يوميًا وتعرض الجديد'), 'newN' => t('%s جديد'), 'noNew' => t('لا جديد'), 'askName' => t('اسم البحث (مثال: مديرو التسويق في الرياض)'),
            'del' => t('هل تريد حذف هذا البحث؟'), 'run' => t('حدّث'), 'newOnly' => t('الجديد فقط من: %s'), 'last' => t('آخر تحديث: %s'), 'load' => t('افتح الفلاتر'), 'delL' => t('احذف البحث: %s'), 'runL' => t('حدّث البحث: %s'), 'locked' => t('لدى زميل'), 'retry' => t('أعد المحاولة'), 'max' => t('الحد الأقصى 25 شخصًا في المرة الواحدة.'), 'left0' => t('استنفدت حد الكشف اليومي. يتجدد غدًا.'), 'skipped' => t('تُخطّي %s لأنهم لدى زملاء.'), 'pick' => t('حدد %s'), 'all' => t('تحديد الكل'), 'upd' => t('حُدّث البحث.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-crm_find.js?v=<?= asset_v('assets/ui-crm_find.js') ?>"></script>
    <?php
}, ['full' => true]);
