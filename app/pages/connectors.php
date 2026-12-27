<?php
/** التكاملات: ربط الشركة بالخدمات الخارجية. الخدمة الواحدة ممكن يبقى ليها أكتر من اتصال. (لصاحب الشركة) */
$pdo = db();
$wid = (int)ws('id');
$registry = connector_registry();

// وكيل AIPush على واتساب: توليد كود ربط / إلغاء ربط رقم
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['wa_code', 'wa_unlink'], true)) {
    if ($_POST['action'] === 'wa_code') {
        $sc = in_array($_POST['scopes'] ?? '', ['read', 'write', 'publish'], true) ? (string)$_POST['scopes'] : 'read'; // قيمة غير معروفة: أقل صلاحية
        if ($sc === 'publish' && !can('posts.manage')) $sc = 'write'; // لا يمنح العضو الرقم ما لا يملكه هو
        $_SESSION['wa_agent_code'] = wa_agent_code_new($wid, (int)(current_user()['id'] ?? 0), $sc); log_activity('wa_agent.code', $sc);
    } else {
        foreach (wa_agent_links_ws($wid) as $l) if ((int)$l['id'] === (int)($_POST['link'] ?? 0)) { wa_agent_unlink((int)$l['id']); log_activity('wa_agent.unlink', '…' . substr((string)$l['phone'], -4)); flash('success', t('أُلغي ربط الرقم.')); }
    }
    redirect(url('connectors') . '#wa-agent');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $provider = (string)($_POST['provider'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    $cid = (int)($_POST['cid'] ?? 0);
    if (!isset($registry[$provider])) {
        redirect(url('connectors'));
    }
    $def = $registry[$provider];
    if (!empty($def['owner_only']) && !is_ws_owner()) {
        flash('error', t('هذا الاتصال يعدّله مالك الشركة فقط.'));
        redirect(url('connectors') . '#' . $provider);
    }
    $existing = null;
    foreach (connections($provider, null, true) as $c) {
        if ((int)$c['id'] === $cid) $existing = $c;
    }

    $znDrop = function (int $id) { save_setting('zn_det_' . $id, ''); };
    if ($cid && !$existing) { flash('error', t('هذا الاتصال حُذف أو لم يعد متاحًا. حدّث الصفحة.')); redirect(url('connectors') . '#' . $provider); }
    if ($action === 'save' && !ai_lock('conn_' . $provider, $wid, 15)) { flash('error', t('يُحفظ اتصال آخر الآن. أعد المحاولة بعد لحظات.')); redirect(url('connectors') . '#' . $provider); }
    if ($action === 'save') $GLOBALS['conn_cache_drop'] = true; // بعد القفل: نرى ما حفظه الطلب السابق
    if ($action === 'save' && !$existing && !empty($def['single']) && connections($provider, null, true)) { flash('error', t('هذا التكامل يقبل اتصالًا واحدًا فقط. عدّل الاتصال الموجود.')); redirect(url('connectors') . '#' . $provider); }
    if ($action === 'save') {
        $label = trim((string)($_POST['label'] ?? ''));
        $creds = [];
        foreach ($def['fields'] as $f) {
            $v = trim((string)($_POST['f'][$f['key']] ?? ''));
            if ($v === '' && $existing && !empty($f['secret']) && empty($_POST['clr'][$f['key']])) {
                $v = (string)($existing['credentials'][$f['key']] ?? ''); // خانة سرية فاضية = سيب القديمة
            }
            if (($f['type'] ?? '') === 'select' && !isset($f['options'][$v])) $v = (string)($f['default'] ?? array_key_first($f['options']));
            if ($v === '' && empty($f['optional'])) {
                flash('error', t('اكتب %s.', $f['label']));
                redirect(url('connectors') . '#' . $provider);
            }
            $creds[$f['key']] = $v;
        }
        // من لصق المفتاح في خانة الاسم: لا نحفظه اسمًا، لأن الاسم يظهر في الصفحة بلا تشفير
        foreach ($creds as $v) if (strlen((string)$v) >= 12 && $label !== '' && strpos($label, (string)$v) !== false) $label = (string)$def['name'];
        foreach (connections($provider, null, true) as $c) {
            if ((int)$c['id'] !== $cid && $c['credentials'] == $creds) {
                flash('error', t('هذا المفتاح مضاف بالفعل باسم «%s».', $c['label']));
                redirect(url('connectors') . '#' . $provider);
            }
        }
        $models = null;
        try {
            if (!empty($def['ai_models'])) {
                $models = ai_test_key($provider, $creds['api_key']);
                $info = t('%s موديل متاح', count($models));
            } else {
                $info = (string)$def['test']($creds);
            }
        } catch (Throwable $ex) {
            flash('error', t('لم يقبل %s بيانات الربط، ولم يُحفظ شيء: %s', $def['name'], connector_err_clean($ex->getMessage(), $creds)));
            redirect(url('connectors') . '#' . $provider);
        }
        // إعدادات الاتصال كما هي الآن في القاعدة: الاختبار قد يستغرق ثواني غيّر خلالها عضو آخر شيئًا
        if ($existing) { $fq = $pdo->prepare('SELECT settings FROM connectors WHERE id = ? AND workspace_id = ?'); $fq->execute([(int)$existing['id'], $wid]); $fr = $fq->fetchColumn(); if ($fr === false) { flash('error', t('هذا الاتصال حُذف أو لم يعد متاحًا. حدّث الصفحة.')); redirect(url('connectors') . '#' . $provider); } $existing['settings'] = json_decode((string)$fr, true) ?: []; }
        $same = $existing && $existing['credentials'] == $creds;
        $settings = $same ? $existing['settings'] : array_intersect_key((array)($existing['settings'] ?? []), array_flip(['primary', 'disabled', 'tier', 'profile_id', 'or_model', 'model', 'hook_token'])); // المفاتيح تغيّرت: تُجلب الموديلات من جديد ويبقى غيرها
        unset($settings['last_error']);
        if ($models !== null) {
            $settings['models'] = $models;
            if (!in_array($settings['model'] ?? '', $models, true)) $settings['model'] = ai_default_model($models);
            if (!ai_connections() || !array_filter(ai_provider_keys(), function ($p) { foreach (connections($p, null, true) as $c) if (!empty($c['settings']['primary'])) return true; return false; })) $settings['primary'] = true;
        }
        $nid = save_connector($pdo, $wid, $provider, $creds, $settings, $info, $label !== '' ? mb_substr($label, 0, 120) : ($existing ? null : $def['name']), $existing ? (int)$existing['id'] : null);
        $znDrop($nid); log_activity('connector.save', $provider . ' ' . $label);
        flash('success', $existing ? t('حُفظ الاتصال.') : t('أُضيف الاتصال وهو يعمل.'));
    }

    if ($action === 'tier' && $existing && $provider === 'openrouter') {
        $tv = in_array($_POST['tier'] ?? '', ['free', 'cheap', 'any'], true) ? $_POST['tier'] : 'cheap';
        connector_edit($wid, (int)$existing['id'], function ($s) use ($tv) { $s['tier'] = $tv; return $s; }); log_activity('connector.tier', $provider . ' ' . $tv);
        flash('success', t('تم الحفظ.'));
    }

    if ($action === 'vid_model' && $existing && $provider === 'openrouter') {
        $m = trim((string)($_POST['vid_model'] ?? ''));
        $ok = $m === '' || (function_exists('vid_or_models') && in_array($m, array_column(vid_or_models($existing), 'id'), true));
        $rs = trim((string)($_POST['vid_res'] ?? '')); if ($rs !== '' && !preg_match('/^[0-9]{3,4}p$|^[124]K$|^4k$/', $rs)) $rs = '';
        if ($ok && $m !== (string)setting('vid_or_model_' . (int)ws('id'), '')) $rs = ''; // موديل جديد: جودته الافتراضية
        if ($ok) { save_setting('vid_or_model_' . (int)ws('id'), $m); save_setting('vid_or_res_' . (int)ws('id'), $rs); log_activity('connector.model', 'video ' . $m); flash('success', t('تم الحفظ.')); } else flash('error', t('الموديل غير متاح.'));
    }
    if ($action === 'img_model' && $existing && $provider === 'openrouter') {
        $m = trim((string)($_POST['img_model'] ?? ''));
        $ok = $m === '' || (function_exists('img_or_models') && in_array($m, array_column(img_or_models($existing), 'id'), true));
        if ($ok) { save_setting('img_or_model_' . (int)ws('id'), $m); log_activity('connector.model', 'image ' . $m); flash('success', t('تم الحفظ.')); } else flash('error', t('الموديل غير متاح.'));
    }

    if ($action === 'model' && $existing && !empty($def['ai_models'])) {
        $m = (string)($_POST['model'] ?? ''); $okM = false;
        connector_edit($wid, (int)$existing['id'], function ($s) use ($m, &$okM) { if (in_array($m, $s['models'] ?? [], true)) { $s['model'] = $m; $okM = true; } return $s; });
        if ($okM) { log_activity('connector.model', $provider . ' ' . $m); flash('success', t('سيتم استخدام %s.', $m)); } else flash('error', t('الموديل غير متاح.'));
    }

    if ($action === 'retest' && $existing) {
        $nowL = connector_when(gmdate('Y-m-d H:i:s') . ' UTC');
        try {
            $mods = null;
            if (!empty($def['ai_models'])) {
                $mods = ai_test_key($provider, $existing['credentials']['api_key']);
                $info = t('%s موديل متاح', count($mods));
            } else {
                $info = (string)$def['test']($existing['credentials']);
            }
            connector_edit($wid, (int)$existing['id'], function ($s) use ($mods) { unset($s['last_error']); if ($mods !== null) { $s['models'] = $mods; if (!in_array($s['model'] ?? '', $mods, true)) $s['model'] = ai_default_model($mods); } return $s; }, ['info' => $info, 'checked' => true]); $znDrop((int)$existing['id']);
            if (!empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => true, 'info' => $info, 'at' => $nowL], JSON_UNESCAPED_UNICODE)); }
            flash('success', t('الاتصال يعمل: %s', $info));
        } catch (Throwable $ex) {
            $em = connector_err_clean($ex->getMessage(), $existing['credentials']);
            try { connector_edit($wid, (int)$existing['id'], function ($s) use ($em) { $s['last_error'] = $em; return $s; }, ['checked' => true]); } catch (Throwable $e2) {}
            if (!empty($_POST['ajax'])) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $em, 'at' => $nowL], JSON_UNESCAPED_UNICODE)); }
            flash('error', t('الاختبار فشل: %s', $em));
        }
    }




    if ($action === 'toggle' && $existing) {
        // الحالة المطلوبة صريحة: ضغطتان أو نافذتان لا تعكس إحداهما الأخرى
        $off = isset($_POST['on']) ? empty($_POST['on']) : empty($existing['settings']['disabled']);
        $settings = connector_edit($wid, (int)$existing['id'], function ($s) use ($off) { $s['disabled'] = $off; return $s; }) ?: ['disabled' => $off];
        log_activity('connector.toggle', $provider . ' ' . ($settings['disabled'] ? 'off' : 'on'));
        flash('success', $settings['disabled'] ? t('تم إيقاف "%s". لن يُستخدم في أي مكان حتى تعيد تفعيله.', $existing['label']) : t('تم تفعيل "%s".', $existing['label']));
    }

    if ($action === 'primary' && $existing && ($def['category'] ?? '') === 'ai') {
        ai_lock('conn_primary', $wid, 10); $pdo->beginTransaction(); // مزود أساسي واحد دائمًا
        foreach (ai_provider_keys() as $p) {
            foreach (connections($p, null, true) as $c) {
                $on1 = (int)$c['id'] === (int)$existing['id'];
                connector_edit($wid, (int)$c['id'], function ($s) use ($on1) { $s['primary'] = $on1; return $s; });
            }
        }
        $pdo->commit(); log_activity('connector.primary', $provider);
        flash('success', t('%s أصبح المزود المختار للمساعد.', $def['name']));
    }

    if ($action === 'profile' && $existing) {
        $pid = trim((string)($_POST['profile_id'] ?? '')) ?: null; $okP = $pid === null;
        if (!$okP) try { $okP = in_array($pid, array_map('strval', array_column((new Zernio($existing['credentials']['api_key'] ?? ''))->profiles(), '_id')), true); } catch (Throwable $ex) { $okP = null; }
        if ($okP) { connector_edit($wid, (int)$existing['id'], function ($s) use ($pid) { $s['profile_id'] = $pid; return $s; }); $znDrop((int)$existing['id']); log_activity('connector.profile', $provider . ' ' . (string)$pid); flash('success', t('تم الحفظ.')); }
        else flash('error', $okP === null ? t('تعذّر التحقق من البروفايل الآن. أعد المحاولة بعد قليل.') : t('هذا البروفايل ليس ضمن الاتصال.'));
    }

    if ($action === 'delete' && $existing) {
        $pdo->prepare("DELETE FROM connectors WHERE id = ? AND workspace_id = ?")->execute([$existing['id'], $wid]);
        $znDrop((int)$existing['id']); log_activity('connector.delete', $provider . ' ' . $existing['label']);
        if ($provider === 'openrouter') { $lq = $pdo->prepare("SELECT COUNT(*) FROM connectors WHERE workspace_id = ? AND provider = 'openrouter'"); $lq->execute([$wid]); if (!(int)$lq->fetchColumn()) foreach (['img_or_model_', 'vid_or_model_', 'vid_or_res_'] as $sk) save_setting($sk . $wid, ''); }
        if (!empty($def['ai_models']) && !empty($existing['settings']['primary'])) { // حُذف المزود الأساسي: ينتقل الدور إلى أول اتصال فعّال بدل أن يبقى المساعد بلا اختيار واضح
            foreach (ai_provider_keys() as $p) foreach (connections($p, null, true) as $c) if ((int)$c['id'] !== (int)$existing['id'] && empty($c['settings']['disabled'])) { connector_edit($wid, (int)$c['id'], function ($s) { $s['primary'] = true; return $s; }); flash('success', t('%s أصبح المزود المختار للمساعد.', $registry[$p]['name'] ?? $p)); break 2; }
        }
        flash('success', t('فُصل الاتصال «%s». لن تظهر حساباته هنا بعد الآن.', $existing['label']));
    }
    redirect(url('connectors') . '#' . $provider);
}

// لكل اتصال: البروفايلات وعدد الحسابات
$details = [];
foreach (connections('zernio') as $c) {
    $d = ['profiles' => [], 'accounts' => null, 'error' => null];
    // خمس دقائق من الذاكرة: فتح الصفحة لا ينتظر المزوّد في كل مرة
    $zc = json_decode((string)setting('zn_det_' . (int)$c['id'], ''), true); if (is_array($zc) && (int)($zc['at'] ?? 0) > time() - (empty($zc['d']['error']) ? 300 : 60)) { $details[(int)$c['id']] = (array)$zc['d'] + $d; continue; }
    try {
        $cl = new Zernio($c['credentials']['api_key'] ?? '');
        $d['profiles'] = array_map(function ($p) { return ['_id' => (string)($p['_id'] ?? ''), 'name' => (string)($p['name'] ?? ''), 'accountCount' => (int)($p['accountCount'] ?? 0)]; }, (array)$cl->profiles());
        $d['accounts'] = count($cl->request('GET', '/v1/accounts', array_filter(['profileId' => $c['settings']['profile_id'] ?? null]))['accounts'] ?? []);
    } catch (Throwable $ex) {
        $d['error'] = connector_err_clean($ex->getMessage(), $c['credentials']);
    }
    save_setting('zn_det_' . (int)$c['id'], json_encode(['at' => time(), 'd' => $d], JSON_UNESCAPED_UNICODE));
    $details[(int)$c['id']] = $d;
}

/** وقت الفحص بتوقيت الشركة وبصيغة واحدة في الصفحة وفي رد الاختبار */
function connector_when(?string $iso): string
{
    if (!$iso) return ''; $x = fmt_date($iso, 'd/m/Y h:i A');
    return lang() !== 'en' ? strtr($x, ['AM' => 'ص', 'PM' => 'م']) : $x;
}

/** خانة إعداد واحدة: سرية (password)، أو قائمة، أو نص عادي بقيمته الحالية */
function connector_field(array $f, ?array $c, bool $isNew): string
{
    $name = 'f[' . e($f['key']) . ']';
    $cur = $c['credentials'][$f['key']] ?? ($f['default'] ?? '');
    if (($f['type'] ?? '') === 'select') {
        $h = '<select name="' . $name . '" class="input">';
        foreach ($f['options'] as $ov => $ol) $h .= '<option value="' . e($ov) . '"' . ((string)$cur === (string)$ov ? ' selected' : '') . '>' . e($ol) . '</option>';
        return $h . '</select>';
    }
    if (!empty($f['secret'])) {
        return '<div class="relative"><input name="' . $name . '" type="password" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" dir="ltr" class="input pe-10" placeholder="' . e($isNew ? ($f['placeholder'] ?? '') : t('•••••••••• محفوظ (اكتب قيمة جديدة لتغييره)')) . '"' . ($isNew && empty($f['optional']) ? ' required' : '') . '>'
            . '<button type="button" data-reveal class="absolute end-2 top-1/2 -translate-y-1/2 mt-0.5 p-1.5 rounded-lg text-ink-400 hover:text-ink-700 hover:bg-ink-100" title="' . e(t('إظهار')) . '" aria-label="' . e(t('إظهار أو إخفاء ما كتبته')) . '" aria-pressed="false"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></div>'
            . (!$isNew && !empty($f['optional']) && (string)$cur !== '' ? '<span class="flex items-center gap-2 mt-1 text-xs text-ink-600"><input type="checkbox" name="clr[' . e($f['key']) . ']" value="1" id="clr-' . (int)$c['id'] . '-' . e($f['key']) . '"><span>' . e(t('امسح القيمة المحفوظة')) . '</span></span>' : '');
    }
    return '<input name="' . $name . '" type="text" autocomplete="off" data-lpignore="true" data-1p-ignore="true" dir="ltr" class="input" value="' . e($isNew ? ($f['default'] ?? '') : (string)$cur) . '" placeholder="' . e($f['placeholder'] ?? '') . '"' . ($isNew && empty($f['optional']) ? ' required' : '') . '>';
}


$cats = ['social' => t('السوشيال ميديا'), 'ai' => t('الذكاء الاصطناعي'), 'creative' => t('التصميم والصور'), 'phone' => t('التليفون والـ SMS'), 'email' => t('الإيميل'), 'sales' => t('المبيعات والعملاء')];

render(t('التكاملات'), 'connectors', function () use ($registry, $details, $cats) {
    $all = [];
    foreach ($registry as $key => $def) $all[$key] = connections($key, null, true);
    $primaryId = 0;
    foreach (ai_provider_keys() as $p) foreach ($all[$p] ?? [] as $c) if (!empty($c['settings']['primary'])) $primaryId = (int)$c['id'];
    $hid = function ($key, $c, $action) { return csrf_field() . '<input type="hidden" name="provider" value="' . e($key) . '"><input type="hidden" name="cid" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="' . $action . '">'; };
    $ok = function ($c) { return '<span class="inline-flex items-center gap-1.5"><span class="relative flex w-2 h-2"><span class="absolute inline-flex h-full w-full rounded-full bg-lime-400 opacity-60 animate-ping"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-lime-500"></span></span>' . e($c) . '</span>'; };
    ?>
    <div id="intg" class="space-y-6">
      <!-- الترويسة والمؤشرات -->
      <?php $stOf = []; $stErr = []; $stN = ['ok' => 0, 'err' => 0, 'paused' => 0, 'off' => 0];
        foreach ($all as $k0 => $cs) { $act0 = array_filter((array)$cs, function ($c) { return empty($c['settings']['disabled']); }); $e0 = '';
            foreach ($act0 as $c) { $m0 = (string)(($details[(int)$c['id']]['error'] ?? '') ?: ($c['settings']['last_error'] ?? '')); if ($m0 !== '') { $e0 = $m0; break; } }
            $stOf[$k0] = !$cs ? 'off' : (!$act0 ? 'paused' : ($e0 !== '' ? 'err' : 'ok')); $stErr[$k0] = $e0; $stN[$stOf[$k0]]++; }
        $rank = ['ok' => 1, 'err' => 0, 'paused' => 2, 'off' => 3]; $ordK = array_keys($registry); $pos = array_flip($ordK);
        usort($ordK, function ($a, $b) use ($stOf, $rank, $pos) { return ($rank[$stOf[$a]] <=> $rank[$stOf[$b]]) ?: ($pos[$a] <=> $pos[$b]); });
        $registryS = []; foreach ($ordK as $k0) $registryS[$k0] = $registry[$k0];
        $nice = 'connector_when';
        ?>
      <div class="ui-head">
        <p><?= e(t('اربط خدماتك بالمنصة من مكان واحد. المفاتيح تُخزَّن مشفّرة، ويُختبر كل اتصال تلقائيًا.')) ?></p>
        <a href="<?= e(url('assistant', ['tab' => 'models'])) ?>" class="btn-ghost"><?= ai_icon('spark', 'w-4 h-4') ?> <?= e(t('إعدادات الذكاء الاصطناعي')) ?></a>
      </div>
      <div class="ui-kpis" role="group" aria-label="<?= e(t('تصفية حسب الحالة')) ?>">
        <button type="button" class="ui-kpi" aria-pressed="false" data-kst="ok"><span><?= e(t('تعمل')) ?></span><b><?= $stN['ok'] ?></b></button>
        <button type="button" class="ui-kpi<?= $stN['err'] ? ' ix-bad' : '' ?>" aria-pressed="false" data-kst="err"><span><?= e(t('تحتاج انتباهًا')) ?></span><b><?= $stN['err'] ?></b></button>
        <button type="button" class="ui-kpi" aria-pressed="false" data-kst="paused" title="<?= e(t('اتصال محفوظ لكنه موقوف يدويًّا، ولا يُستخدم حتى تعيد تشغيله من «إدارة».')) ?>"><span><?= e(t('متوقفة')) ?></span><b><?= $stN['paused'] ?></b></button>
        <button type="button" class="ui-kpi" aria-pressed="false" data-kst="off"><span><?= e(t('غير مربوطة')) ?></span><b><?= $stN['off'] ?></b></button>
      </div>

      <div data-pane="services" class="space-y-6">
      <!-- البحث والفلاتر -->
      <div class="flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-[220px] max-w-md">
          <svg class="w-4 h-4 absolute start-3.5 top-1/2 -translate-y-1/2 text-ink-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
          <input id="intg-q" type="search" aria-label="<?= e(t('ابحث عن خدمة...')) ?>" class="input !mt-0 ps-10" placeholder="<?= e(t('ابحث عن خدمة...')) ?>">
        </div>
        <div class="flex gap-2 overflow-x-auto" id="intg-cats">
          <button type="button" class="chip on" aria-pressed="true" data-cat=""><?= e(t('الكل')) ?> <span class="text-ink-400"><?= count($registry) ?></span></button>
          <?php foreach ($cats as $ck => $cl): $n = count(array_filter($registry, function ($d) use ($ck) { return ($d['category'] ?? '') === $ck; })); if (!$n) continue; ?>
            <button type="button" class="chip" aria-pressed="false" data-cat="<?= e($ck) ?>"><?= e($cl) ?> <span class="text-ink-400"><?= $n ?></span></button>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- وكيل AIPush على واتساب -->
      <?php $waC = wa_agent_cfg(); $waLinks = wa_agent_links_ws((int)ws('id')); $waCode = $_SESSION['wa_agent_code'] ?? ''; unset($_SESSION['wa_agent_code']); ?>
      <details id="wa-agent" class="wag"<?= !$waLinks || $waCode !== '' || !wa_agent_ready() ? ' open' : '' ?>>
        <summary class="wag-h">
          <span class="wag-ic"><?= ui_icon('chat', 'w-6 h-6') ?></span>
          <div class="flex-1 min-w-0"><h2><?= e(t('AIPush على واتساب')) ?></h2>
            <p><?= e(t('تحدّث مع وكيل AIPush من واتساب بالنص أو بالرسائل الصوتية: اسأل عن أرقامك، وأنشئ منشورات، وتابع العملاء والمنافسات.')) ?></p></div>
          <?php if ($waLinks): $nl = count($waLinks); ?><span class="wag-on"><?= e($nl === 1 ? t('رقم واحد مربوط') : ($nl === 2 ? t('رقمان مربوطان') : t('%s أرقام مربوطة', $nl))) ?></span><?php endif; ?>
          <?= ui_icon('chevron-down', 'w-4 h-4 text-ink-400 wag-chev') ?>
        </summary>
        <?php if (!wa_agent_ready()): ?>
          <p class="wag-note"><?= e(t('لم يُضبط رقم واتساب الدعم بعد في إعدادات المنصة.')) ?></p>
        <?php elseif ($waCode !== ''): ?>
          <div class="wag-code">
            <div><span class="label"><?= e(t('أرسل هذا الكود إلى رقمنا على واتساب')) ?></span>
              <div class="wag-big" dir="ltr"><?= e($waCode) ?></div>
              <span class="text-xs text-ink-500"><?= e(t('صالح لمدة 30 دقيقة، ولمرة واحدة.')) ?> · <span dir="ltr">+<?= e($waC['number']) ?></span></span></div>
            <a class="btn-primary" target="_blank" rel="noopener" href="https://wa.me/<?= e($waC['number']) ?>?text=<?= rawurlencode($waCode) ?>"><?= e(t('افتح واتساب وأرسل الكود')) ?></a>
          </div>
        <?php else: ?>
          <form method="post" class="wag-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="wa_code">
            <span class="label"><?= e(t('صلاحية الرقم الجديد: ما الذي يستطيع الوكيل فعله؟')) ?></span>
            <div class="wag-sc">
              <label><input type="radio" name="scopes" value="read"><b><?= e(t('قراءة فقط')) ?></b><small><?= e(t('يجيب عن الأسئلة والأرقام')) ?></small></label>
              <label><input type="radio" name="scopes" value="write" checked><b><?= e(t('قراءة وتعديل')) ?></b><small><?= e(t('ينشئ مسودات ومهام وعملاء')) ?></small></label>
              <label><input type="radio" name="scopes" value="publish"><b><?= e(t('قراءة وتعديل ونشر')) ?></b><small><?= e(t('ينشر ويجدول المنشورات')) ?></small></label>
            </div>
            <button class="btn-primary"><?= e(t('ربط رقم واتساب')) ?></button><?php if ($waLinks): ?><span class="text-xs text-ink-500"><?= e(t('لا يغيّر هذا صلاحيات الأرقام المربوطة.')) ?></span><?php endif; ?>
          </form>
        <?php endif; ?>
        <?php if ($waLinks): ?>
          <div class="wag-list">
            <?php foreach ($waLinks as $l): ?>
              <form method="post" class="wag-row"><?= csrf_field() ?><input type="hidden" name="action" value="wa_unlink"><input type="hidden" name="link" value="<?= (int)$l['id'] ?>">
                <span dir="ltr" class="font-semibold">+<?= e($l['phone']) ?></span>
                <span class="text-xs text-ink-500"><?= e(['read' => t('قراءة فقط'), 'write' => t('قراءة وتعديل'), 'publish' => t('قراءة وتعديل ونشر')][(string)($l['scopes'] ?? '')] ?? (string)($l['scopes'] ?? '')) ?> · <span dir="ltr"><?= e($nice($l['created_at'] ?? '')) ?></span></span>
                <button class="wag-x" data-confirm="<?= e(t('إلغاء ربط هذا الرقم؟')) ?>"><?= e(t('إلغاء الربط')) ?></button>
              </form>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <p class="wag-tip"><?= e(t('من المحادثة نفسها: «شركاتي» لعرض الشركات المربوطة، و«شركة 2» للتبديل، و«إلغاء الربط» لفصل الشركة الحالية.')) ?></p>
      </details>

      <!-- الكروت -->
      <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4" id="intg-grid">
        <?php foreach ($registryS as $key => $def): $conns = $all[$key]; $active = array_filter($conns, function ($c) { return empty($c['settings']['disabled']); }); $err = false; foreach ($active as $c) if (!empty($details[(int)$c['id']]['error'])) $err = true; $isPrimary = $primaryId && in_array($primaryId, array_map(function ($c) { return (int)$c['id']; }, $active), true); ?>
          <button type="button" data-open="<?= e($key) ?>" aria-haspopup="dialog" data-cat="<?= e($def['category'] ?? '') ?>" data-st="<?= $stOf[$key] ?>" data-q="<?= e(mb_strtolower($def['name'] . ' ' . $def['description'] . ' ' . ($cats[$def['category'] ?? ''] ?? ''))) ?>"
            class="intg-card group card p-5 text-start transition duration-200 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-ink-900/5 hover:border-brand-300 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-500/20 relative">
            <div class="flex items-start gap-3.5">
              <?= connector_logo($def) ?>
              <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                  <b class="text-ink-900 intg-nm" dir="auto"><?= e($def['name']) ?></b>
                  <?php if ($isPrimary): ?><span class="badge !bg-brand-50 !text-brand-700" title="<?= e(t('المزود الأساسي للمساعد')) ?>">★ <?= e(t('أساسي')) ?></span><?php endif; ?>
                </div>
                <div class="text-xs text-ink-400 mt-0.5"><?= e($cats[$def['category'] ?? ''] ?? '') ?></div>
              </div>
              <svg class="w-5 h-5 text-ink-300 group-hover:text-brand-600 transition rtl:rotate-180 group-hover:translate-x-0.5 rtl:group-hover:-translate-x-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
            </div>
            <p class="text-sm text-ink-500 mt-3 line-clamp-2 min-h-[2.5rem]"><?= e($def['description']) ?></p>
            <div class="mt-4 pt-3 border-t border-ink-100 flex items-center justify-between text-xs">
              <?php if ($conns && !$active): ?><span class="inline-flex items-center gap-1.5 text-amber-700" title="<?= e(t('اتصال محفوظ لكنه موقوف يدويًّا، ولا يُستخدم حتى تعيد تشغيله من «إدارة».')) ?>"><span class="w-2 h-2 rounded-full bg-amber-500"></span><?= e(t('متوقف يدويًّا')) ?></span>
              <?php elseif ($err): ?><span class="inline-flex items-center gap-1.5 text-red-600 min-w-0" title="<?= e($stErr[$key]) ?>"><span class="w-2 h-2 rounded-full bg-red-500 shrink-0"></span><span class="truncate"><?= e(t('يحتاج مراجعة')) ?><?= $stErr[$key] !== '' ? ': ' . e(mb_strimwidth($stErr[$key], 0, 46, '…')) : '' ?></span></span>
              <?php elseif ($conns): ?><span class="text-lime-700"><?= $ok(count($conns) > 1 ? t('%s اتصال', count($conns)) : t('متصل')) ?></span>
              <?php else: ?><span class="text-ink-400"><?= e(t('غير متصل')) ?></span><?php endif; ?>
              <span class="intg-go <?= $conns ? '' : 'pri' ?>"><?= $conns ? e(t('إدارة')) : e(t('ربط')) ?></span>
            </div>
          </button>
        <?php endforeach; ?>
      </div>
      <div id="intg-empty" class="hidden" role="status"><?= ui_empty(t('لا توجد خدمات مطابقة.'), t('غيّر كلمة البحث أو أزل التصفية.'), 'search', '<button type="button" class="btn-ghost" data-clear>' . e(t('عرض كل الخدمات')) . '</button>') ?></div>
      </div>

    </div>

    <!-- اللوحة الجانبية -->
    <div id="intg-overlay" class="fixed inset-0 z-[55] bg-ink-900/40 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-200"></div>
    <?php foreach ($registry as $key => $def): $conns = $all[$key]; $locked = !empty($def['owner_only']) && !is_ws_owner(); ?>
    <aside id="drawer-<?= e($key) ?>" data-drawer="<?= e($key) ?>" role="dialog" aria-modal="true" aria-labelledby="dh-<?= e($key) ?>" tabindex="-1" inert
      class="intg-drawer fixed top-0 bottom-0 end-0 z-[60] w-full max-w-lg bg-white border-s border-ink-200 flex flex-col translate-x-full rtl:-translate-x-full transition-transform duration-300 ease-out">
      <div class="p-5 border-b border-ink-200 flex items-start gap-3.5">
        <?= connector_logo($def) ?>
        <div class="flex-1 min-w-0">
          <h3 id="dh-<?= e($key) ?>" class="font-semibold text-lg text-ink-900"><?= e($def['name']) ?></h3>
          <p class="text-sm text-ink-500"><?= e($def['description']) ?></p>
        </div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
      </div>
      <div class="flex-1 overflow-y-auto p-5 space-y-4">
        <?php foreach ($conns as $i => $c): $d = $details[(int)$c['id']] ?? ['profiles' => [], 'accounts' => null, 'error' => null]; $isAi = !empty($def['ai_models']); ?>
          <div class="rounded-2xl border border-ink-200 p-4 space-y-4">
            <div class="flex items-start gap-3">
              <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2">
                  <b class="text-ink-900 truncate"><?= e(mb_strtolower(trim((string)$c['label'])) === mb_strtolower((string)$key) ? $def['name'] : $c['label']) ?></b>
                  <?php if ($isAi ? !empty($c['settings']['primary']) : ($c['id'] === (array_values(array_filter($conns, function ($x) { return empty($x['settings']['disabled']); }))[0]['id'] ?? 0) && count($conns) > 1)): ?><span class="badge !bg-brand-50 !text-brand-700" title="<?= e($isAi ? t('المزود المختار للمساعد') : t('يُستخدم أولًا')) ?>">★ <?= e(t('الأساسي')) ?></span><?php endif; ?>
                  
                  <?php if (!empty($c['settings']['disabled'])): ?><span class="badge !bg-amber-100 !text-amber-700"><?= e(t('متوقف')) ?></span><?php endif; ?>
                </div>
                <p class="text-xs mt-1 <?= ($d['error'] || !empty($c['settings']['last_error'])) ? 'text-red-600' : 'text-ink-500' ?>" data-ct-st="<?= (int)$c['id'] ?>">
                  <?php if ($d['error']): ?><?= e($d['error']) ?>
                  <?php elseif (!empty($c['settings']['last_error'])): ?>✕ <?= e(t('الاختبار فشل: %s', $c['settings']['last_error'])) ?>
                  <?php elseif ($key === 'zernio'): ?><?= $ok(t('يعمل')) ?> · <?= e(t('%s حساب مربوط', (int)$d['accounts'])) ?>
                  <?php elseif ($isAi && !empty($c['settings']['models'])): ?><?= $ok(t('%s موديل متاح', count($c['settings']['models']))) ?>
                  <?php else: ?><?= $ok($c['info'] ?: t('يعمل')) ?><?php endif; ?>
                </p>
                <p class="text-[11px] text-ink-400 mt-0.5" data-ct-at="<?= (int)$c['id'] ?>"><?= !empty($c['checked_at']) ? e(t('آخر فحص: %s', $nice($c['checked_at']))) : '' ?></p>
              </div>
              <?php $on = empty($c['settings']['disabled']); ?>
              <form method="post" title="<?= !$locked ? ($on ? e(t('إيقاف')) : e(t('تفعيل'))) : e(t('هذا الاتصال يعدّله مالك الشركة فقط.')) ?>"><?= $hid($key, $c, 'toggle') ?><input type="hidden" name="on" value="<?= $on ? 0 : 1 ?>">
                <button type="submit" role="switch" aria-label="<?= e(t('تشغيل الاتصال %s', $c['label'])) ?>" aria-checked="<?= $on ? 'true' : 'false' ?>" data-switch <?= !$locked ? '' : 'disabled' ?> class="relative inline-flex w-11 h-6 rounded-full transition disabled:opacity-50 disabled:cursor-not-allowed <?= $on ? 'bg-lime-500' : 'bg-ink-300' ?>">
                  <span class="absolute top-0.5 start-0.5 w-5 h-5 rounded-full bg-[#fff] shadow transition-transform <?= $on ? 'translate-x-5 rtl:-translate-x-5' : '' ?>"></span></button></form>
            </div>

            <?php if (!$locked): ?>
            <div class="flex flex-wrap gap-2">
              <form method="post" data-autotest="<?= (int)$c['id'] ?>" data-age="<?= !empty($c['checked_at']) ? max(0, time() - (int)strtotime((string)$c['checked_at'])) : 999999 ?>" data-off="<?= empty($c['settings']['disabled']) ? 0 : 1 ?>"><?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="retest">
                <button class="btn-ghost !py-1.5 !px-2.5 !text-xs" title="<?= e(t('يُختبر الاتصال تلقائيًا عند فتح الصفحة. اضغط لإعادة الاختبار الآن.')) ?>"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4v6h6M20 20v-6h-6M5 13a7 7 0 0012.9 3M19 11A7 7 0 006.1 8"/></svg><?= e(t('إعادة الاختبار')) ?></button></form>

              <?php if ($isAi && empty($c['settings']['primary']) && empty($c['settings']['disabled'])): ?>
              <form method="post"><?= $hid($key, $c, 'primary') ?><button class="btn-ghost !py-1.5 !px-3 !text-xs" title="<?= e(t('يستخدم المساعد هذا المزود أولًا')) ?>">★ <?= e(t('اجعله الأساسي')) ?></button></form>
              <?php endif; ?>

              <form method="post" class="ms-auto" data-fx-reload data-confirm="<?= e(t('فصل الاتصال «%s»؟ تُحذف مفاتيحه من المنصة وتختفي حساباته منها، ولا يُحذف شيء لدى المزوّد نفسه.', $c['label'])) ?>">
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="delete">
                <button class="!py-1.5 !px-3 !text-xs btn text-red-600 hover:bg-red-50"><?= e(t('فصل')) ?></button>
              </form>
            </div>
            <?php endif; ?>

            <?php if ($isAi && !empty($c['settings']['models'])): $curM = $c['settings']['model'] ?? ai_default_model($c['settings']['models']); ?>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="model">
                <label class="block"><span class="label"><?= e(t('الموديل')) ?></span>
                  <select name="model" class="input" dir="ltr" onchange="this.form.requestSubmit()" <?= $locked ? 'disabled' : '' ?>>
                    <?php foreach ($c['settings']['models'] as $m): ?><option value="<?= e($m) ?>" <?= $m === $curM ? 'selected' : '' ?>><?= e($m) ?> · <?= e(ai_fmt_cost(ai_question_cost(ai_model_price($m)))) ?><?= $m === ai_default_model($c['settings']['models']) ? '  · ' . e(t('مقترح')) : '' ?></option><?php endforeach; ?>
                  </select></label>
                <?php $mp = ai_model_price($curM); ?>
                <div class="mt-2 grid grid-cols-3 gap-2 text-center">
                  <div class="rounded-xl bg-ink-50 border border-ink-200 px-2 py-2"><div class="text-[11px] text-ink-500"><?= e(t('المدخلات / مليون')) ?></div><div class="text-sm font-medium text-ink-900" dir="ltr"><?= $mp ? '$' . e(rtrim(rtrim(number_format($mp['in'], 3), '0'), '.')) : '-' ?></div></div>
                  <div class="rounded-xl bg-ink-50 border border-ink-200 px-2 py-2"><div class="text-[11px] text-ink-500"><?= e(t('المخرجات / مليون')) ?></div><div class="text-sm font-medium text-ink-900" dir="ltr"><?= $mp ? '$' . e(rtrim(rtrim(number_format($mp['out'], 3), '0'), '.')) : '-' ?></div></div>
                  <div class="rounded-xl bg-brand-50 border border-brand-200 px-2 py-2"><div class="text-[11px] text-brand-700"><?= e(t('السؤال الواحد')) ?></div><div class="text-sm font-semibold text-brand-700" dir="ltr">≈ <?= e(ai_fmt_cost(ai_question_cost($mp))) ?></div></div>
                </div>
                <p class="text-xs text-ink-400 mt-1.5"><?= e(t('مرتبة من الأرخص بالأسعار الرسمية. السؤال الواحد محسوب على 3000 توكن داخلة و800 خارجة.')) ?></p>
              </form>
            <?php endif; ?>

            <?php if ($key === 'openrouter'): $tier = $c['settings']['tier'] ?? 'cheap'; ?>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="provider" value="openrouter"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="tier">
                <span class="label"><?= e(t('الموديلات المسموحة')) ?></span>
                <div class="grid gap-2 mt-2">
                  <?php foreach (['free' => [t('المجانية فقط'), t('بلا أي تكلفة، وقد تكون أبطأ أو مزدحمة أحيانًا.')], 'cheap' => [t('المجانية أولًا، ثم الرخيصة'), t('إن كانت المجانية مزدحمة استُخدم موديل رخيص (أقل من نصف سنت للسؤال).')], 'any' => [t('أي موديل'), t('يبدأ بالأرخص أيضًا، وقد ينتقل إلى موديلات أغلى إن فشل ما قبلها.')]] as $tk => [$tl, $td]): ?>
                    <label class="flex items-start gap-2 rounded-xl border border-ink-200 px-3 py-2 cursor-pointer transition hover:border-brand-300 <?= $tier === $tk ? 'bg-brand-50 border-brand-300' : '' ?>">
                      <input type="radio" name="tier" value="<?= $tk ?>" <?= $tier === $tk ? 'checked' : '' ?> onchange="this.form.requestSubmit()" class="mt-1">
                      <span><span class="block text-sm text-ink-900"><?= e($tl) ?></span><span class="block text-xs text-ink-500"><?= e($td) ?></span></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </form>
              <?php $imL = []; try { $imL = function_exists('img_or_models') ? img_or_models($c) : []; usort($imL, function ($a, $b) { return ($a['usd'] ?? 99) <=> ($b['usd'] ?? 99); }); } catch (Throwable $e) {} $imCur = (string)setting('img_or_model_' . (int)ws('id'), ''); $imAuto = function_exists('img_or_model') && $imL ? img_or_model($c) : ''; ?>
              <form method="post" class="mt-4">
                <?= csrf_field() ?><input type="hidden" name="provider" value="openrouter"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="img_model">
                <span class="label"><?= e(t('موديل توليد الصور')) ?></span>
                <?php if ($imL): ?>
                <select name="img_model" class="input mt-2" onchange="this.form.requestSubmit()" dir="ltr">
                  <option value=""><?= e(t('تلقائي')) ?><?= $imCur === '' && $imAuto !== '' ? ' - ' . e($imAuto) : '' ?></option>
                  <?php foreach ($imL as $im): ?><option value="<?= e($im['id']) ?>" <?= $imCur === $im['id'] ? 'selected' : '' ?>><?= e($im['name'] . (strpos((string)$im['id'], ':batch') !== false && stripos((string)$im['name'], 'batch') === false ? ' (batch)' : '') . (isset($im['usd']) && $im['usd'] !== null ? ' · ≈ $' . rtrim(rtrim(number_format($im['usd'], 3), '0'), '.') . ' ' . t('للصورة') : '') . ($im['img_in'] ? '' : ' · ' . t('بدون صور مرجعية'))) ?></option><?php endforeach; ?>
                </select>
                <p class="text-xs text-ink-500 mt-1"><?= e(t('يُستخدم في تصميم الصور واستوديو المحتوى والمصمم. لو OpenAI مربوط، يُستخدم OpenAI أولًا.')) ?></p>
                <?php else: ?><p class="text-xs text-amber-700 mt-2"><?= e(t('تعذّر جلب موديلات الصور من OpenRouter الآن.')) ?></p><?php endif; ?>
              </form>
              <?php $vL = []; try { $vL = function_exists('vid_or_models') ? vid_or_models($c) : []; usort($vL, function ($a, $b) { return ($a['usd_s'] ?? 99) <=> ($b['usd_s'] ?? 99); }); } catch (Throwable $e) {} $vCur = (string)setting('vid_or_model_' . (int)ws('id'), ''); $hasHf = (bool)connector('higgsfield'); ?>
              <form method="post" class="mt-4">
                <?= csrf_field() ?><input type="hidden" name="provider" value="openrouter"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="vid_model">
                <span class="label"><?= e(t('موديل توليد الفيديو')) ?></span>
                <?php if ($vL): ?>
                <select name="vid_model" class="input mt-2" onchange="this.form.requestSubmit()" dir="ltr">
                  <option value=""><?= e($hasHf ? t('Higgsfield (الافتراضي)') : t('تلقائي')) ?></option>
                  <?php foreach ($vL as $vm): ?><option value="<?= e($vm['id']) ?>" <?= $vCur === $vm['id'] ? 'selected' : '' ?>><?= e($vm['name'] . ' (' . $vm['id'] . ')' . (isset($vm['usd_s']) && $vm['usd_s'] !== null ? ' · ≈ $' . rtrim(rtrim(number_format($vm['usd_s'], 3), '0'), '.') . t('/ثانية') . ' (' . t('8 ثوانٍ ≈ $%s', rtrim(rtrim(number_format($vm['usd_s'] * 8, 2), '0'), '.')) . ')' : '') . ($vm['durations'] ? ' · ' . min($vm['durations']) . '-' . max($vm['durations']) . 's' : '')) ?></option><?php endforeach; ?>
                </select>
                <?php $vSel = null; foreach ($vL as $vm) if ($vm['id'] === ($vCur !== '' ? $vCur : (function_exists('vid_or_model') ? vid_or_model($c) : ''))) $vSel = $vm; $vRes = (string)setting('vid_or_res_' . (int)ws('id'), ''); ?>
                <?php if ($vSel && !empty($vSel['res'])): ?>
                <label class="block mt-3"><span class="label"><?= e(t('جودة الفيديو')) ?> <span class="text-ink-400 font-normal" dir="ltr">(<?= e($vSel['id']) ?>)</span></span>
                  <select name="vid_res" class="input mt-1" onchange="this.form.requestSubmit()" dir="ltr">
                    <option value=""><?= e(t('الافتراضية للموديل')) ?></option>
                    <?php foreach ($vSel['res'] as $rk => $rv): ?><option value="<?= e($rk) ?>" <?= $vRes === $rk ? 'selected' : '' ?>><?= e($rk . ($rv !== null ? ' · ≈ $' . rtrim(rtrim(number_format($rv, 3), '0'), '.') . t('/ثانية') . ' (' . t('8 ثوانٍ ≈ $%s', rtrim(rtrim(number_format($rv * 8, 2), '0'), '.')) . ')' : '')) ?></option><?php endforeach; ?>
                  </select></label>
                <?php endif; ?>
                <p class="text-xs text-ink-500 mt-1"><?= e(t('الأسعار تقريبية بدقة 720p من OpenRouter، والسعر النهائي يظهر في سجل الاستهلاك.')) ?> <?= e(t('الفيديو يُولَّد في الخلفية وقد يستغرق عدة دقائق، ثم يُحفظ في مكتبة الوسائط. تكلفته أعلى بكثير من الصور.')) ?></p>
                <?php else: ?><p class="text-xs text-amber-700 mt-2"><?= e(t('تعذّر جلب موديلات الفيديو من OpenRouter الآن.')) ?></p><?php endif; ?>
              </form>
            <?php endif; ?>

            <?php if ($d['profiles']): ?>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="profile">
                <label class="block"><span class="label"><?= e(t('البروفايل')) ?></span>
                  <select name="profile_id" class="input" onchange="this.form.requestSubmit()">
                    <option value=""><?= e(t('كل البروفايلات')) ?></option>
                    <?php foreach ($d['profiles'] as $p): ?>
                      <option value="<?= e($p['_id']) ?>" <?= ($c['settings']['profile_id'] ?? '') === $p['_id'] ? 'selected' : '' ?>><?= e($p['name']) ?> (<?= (int)($p['accountCount'] ?? 0) ?>)</option>
                    <?php endforeach; ?>
                  </select></label>
              </form>
            <?php endif; ?>

            <?php if ($locked): ?><p class="text-xs text-ink-500"><?= e(t('هذا الاتصال يعدّله مالك الشركة فقط.')) ?></p><?php else: ?>
            <details class="group/d">
              <summary class="text-sm link cursor-pointer inline-flex items-center gap-1"><svg class="w-3.5 h-3.5 transition group-open/d:rotate-90 rtl:rotate-180 rtl:group-open/d:rotate-90" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg><?= e(t('تعديل الاسم أو المفتاح')) ?></summary>
              <form method="post" class="mt-3 space-y-3" autocomplete="off" data-fx-reload>
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="save">
                <label class="block"><span class="label"><?= e(t('اسم الاتصال')) ?></span>
                  <input name="label" class="input" value="<?= e($c['label']) ?>" maxlength="120"></label>
                <?php foreach ($def['fields'] as $f): ?>
                  <label class="block"><span class="label"><?= e($f['label']) ?></span><?= connector_field($f, $c, false) ?></label>
                <?php endforeach; ?>
                <button class="btn-ghost"><?= e(t('حفظ')) ?></button>
              </form>
            </details>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <?php if ($locked && !$conns): ?>
          <div class="rounded-2xl border border-dashed border-ink-300 p-5 text-sm text-ink-500"><?= e(t('هذا الاتصال يعدّله مالك الشركة فقط.')) ?></div>
        <?php elseif (!$locked && (empty($def['single']) || !$conns)): ?>
          <form method="post" autocomplete="off" data-fx-reload class="rounded-2xl border border-dashed border-ink-300 p-5 space-y-3 border-dashed">
            <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="action" value="save">
            <?php if (!empty($def['pool_note'])): ?><p class="text-xs leading-6 text-ink-500"><?= e($def['pool_note']) ?></p><?php endif; ?>
            <b class="text-ink-900"><?= $conns ? e(!empty($def['pool_note']) ? t('ربط حساب آخر') : t('اتصال جديد')) : e(t('ربط %s', $def['name'])) ?></b>
            <label class="block"><span class="label"><?= e(t('اسم الاتصال')) ?> <span class="text-ink-400 font-normal"><?= e(t('(اختياري)')) ?></span></span>
              <input name="label" class="input" maxlength="120" placeholder="<?= e(t('مثال: الحساب الرئيسي')) ?>"></label>
            <div class="<?= count($def['fields']) > 2 ? 'grid sm:grid-cols-2 gap-3' : 'space-y-3' ?>">
            <?php foreach ($def['fields'] as $f): ?>
              <label class="block"><span class="label"><?= e($f['label']) ?><?= !empty($f['optional']) ? ' <span class="text-ink-400 font-normal">' . e(t('(اختياري)')) . '</span>' : '' ?></span><?= connector_field($f, null, true) ?></label>
            <?php endforeach; ?>
            </div>
            <p class="text-xs text-ink-400"><?= e($def['help']) ?></p>
            <?php foreach ((isset($def['guide']['title']) ? [$def['guide']] : ($def['guide'] ?? [])) as $gd): ?>
            <details class="cn-guide"<?= !empty($gd['open']) ? ' open' : '' ?>>
              <summary><?= e($gd['title']) ?></summary>
              <ol>
              <?php foreach ($gd['steps'] as $st): ?><li><?= $st ?></li><?php endforeach; ?>
              </ol>
            </details>
            <?php endforeach; ?>
            <button class="btn-primary w-full"><?= e(t('اختبار وربط')) ?></button>
          </form>
        <?php endif; ?>
      </div>
      <?php if ($def['docs']): ?>
      <div class="p-4 border-t border-ink-200 text-sm"><a href="<?= e($def['docs']) ?>" target="_blank" rel="noopener" class="link inline-flex items-center gap-1.5"><?= e(t('احصل على المفتاح')) ?><svg class="w-3.5 h-3.5 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1h5"/></svg></a></div>
      <?php endif; ?>
    </aside>
    <?php endforeach; ?>

    <script>
    (function () {
      var grid = document.getElementById('intg-grid'), q = document.getElementById('intg-q'), ov = document.getElementById('intg-overlay');
      var cat = '', st = '';
      function filter() {
        var term = (q.value || '').trim().toLowerCase(), n = 0;
        grid.querySelectorAll('.intg-card').forEach(function (c) {
          var show = (!cat || c.dataset.cat === cat) && (!st || c.dataset.st === st) && (!term || c.dataset.q.indexOf(term) > -1);
          
          c.classList.toggle('hidden', !show); if (show) n++;
        });
        document.getElementById('intg-empty').classList.toggle('hidden', n > 0);
      }
      q.addEventListener('input', filter);
      document.querySelectorAll('[data-kst]').forEach(function (k) { k.addEventListener('click', function () { st = st === k.dataset.kst ? '' : k.dataset.kst; document.querySelectorAll('[data-kst]').forEach(function (x) { x.classList.toggle('on', x.dataset.kst === st); x.setAttribute('aria-pressed', String(x.dataset.kst === st)); }); filter(); }); });
      document.querySelector('[data-clear]').addEventListener('click', function () { q.value = ''; cat = ''; st = ''; document.querySelectorAll('[data-kst],#intg-cats .chip').forEach(function (x) { var on = x.dataset.cat === ''; x.classList.toggle('on', on); x.setAttribute('aria-pressed', String(on)); }); filter(); q.focus(); });
      (function () { var fab = document.querySelector('button.fixed.bottom-5.end-5.rounded-full'); if (!fab || window.matchMedia('(min-width:1024px)').matches) return; var y = window.scrollY, tm; fab.style.transition = 'transform .2s,opacity .2s';
        window.addEventListener('scroll', function () { var n = window.scrollY, down = n > y + 6 && n > 200; if (down || n < y - 6) { fab.style.transform = down ? 'translateY(90px)' : ''; fab.style.opacity = down ? '0' : ''; } y = n; clearTimeout(tm); tm = setTimeout(function () { fab.style.transform = ''; fab.style.opacity = ''; }, 1400); }, { passive: true }); })();
      document.querySelectorAll('#intg-cats [data-cat]').forEach(function (b) { b.addEventListener('click', function () {
        cat = b.dataset.cat; document.querySelectorAll('#intg-cats .chip').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', String(x === b)); }); filter(); }); });

      var cur = null, back = null;
      function open(key, push) {
        var d = document.getElementById('drawer-' + key); if (!d) return;
        if (cur && cur !== d) close(true);
        if (!d.contains(document.activeElement)) back = document.activeElement && document.activeElement !== document.body ? document.activeElement : grid.querySelector('[data-open="' + key + '"]');
        cur = d; d.inert = false; d.classList.remove('translate-x-full', 'rtl:-translate-x-full'); d.classList.add('shadow-2xl');
        ov.classList.remove('opacity-0', 'pointer-events-none'); document.body.style.overflow = 'hidden';
        if (push !== false) history.replaceState(null, '', '#' + key);
        setTimeout(function () { var f = d.querySelector('form.border-dashed input:not([type=hidden])') || d.querySelector('[data-close]'); f && f.focus({ preventScroll: true }); }, 260);
      }
      function close(keepHash) {
        if (!cur) return; cur.inert = true; if (!keepHash && back && back.isConnected) back.focus({ preventScroll: true }); cur.classList.add('translate-x-full', 'rtl:-translate-x-full'); cur.classList.remove('shadow-2xl'); cur = null;
        ov.classList.add('opacity-0', 'pointer-events-none'); document.body.style.overflow = '';
        if (!keepHash) history.replaceState(null, '', location.pathname + location.search);
      }
      grid.addEventListener('click', function (e) { var b = e.target.closest('[data-open]'); if (b) open(b.dataset.open); });
      ov.addEventListener('click', function () { close(); });
      document.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { close(); }); });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !document.querySelector('dialog[open]')) close();
        if (e.key === 'Tab' && cur && !document.querySelector('dialog[open]')) { var fs = [].filter.call(cur.querySelectorAll('a[href],button:not([disabled]),input:not([type=hidden]):not([disabled]),select:not([disabled]),textarea,summary'), function (x) { return x.offsetParent !== null; }), a = fs[0], z = fs[fs.length - 1], n = document.activeElement; if (!fs.length) return; if (!cur.contains(n) || (e.shiftKey && n === a) || (!e.shiftKey && n === z)) { e.preventDefault(); (e.shiftKey ? z : a).focus(); } }
        if (!cur && e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { e.preventDefault(); q.focus(); }
      });
      document.querySelectorAll('[data-reveal]').forEach(function (b) { b.addEventListener('click', function () {
        var i = b.parentNode.querySelector('input'); i.type = i.type === 'password' ? 'text' : 'password'; b.setAttribute('aria-pressed', String(i.type === 'text')); b.classList.toggle('text-brand-600'); }); });
      // زرار الحفظ: حالة انتظار عشان الاختبار بياخد ثواني
      document.querySelectorAll('.intg-drawer form').forEach(function (f) { f.addEventListener('submit', function () {
        var b = f.querySelector('button:not([type=button])'); if (b && b.hasAttribute('data-switch')) { b.classList.toggle('bg-lime-500'); b.classList.toggle('bg-ink-300'); var k = b.id === 'ai-auto' ? '6' : '5'; b.firstElementChild.classList.toggle('translate-x-' + k); b.firstElementChild.classList.toggle('rtl:-translate-x-' + k); return; } if (b && b.name === 'mode') return; if (b && !b.disabled) { setTimeout(function () { b.disabled = true; b.innerHTML = '<svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>' + (window.T ? T.working : ''); }, 0); } }); });
      if (location.hash.length > 1) open(decodeURIComponent(location.hash.slice(1)), false);
      window.addEventListener('hashchange', function () { if (location.hash.length > 1) open(location.hash.slice(1), false); });
    })();
    </script>
    <?php
    ?>
    <script>
    // اختبار الاتصال تلقائيًا: كل اتصال لم يُفحص منذ 30 دقيقة يُختبر عند فتح الصفحة (واحدًا بعد واحد)
    (function () {
      var L = <?= json_encode(['ing' => t('جارٍ اختبار الاتصال…'), 'ok' => t('يعمل'), 'bad' => t('الاختبار فشل: %s'), 'net' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'at' => t('آخر فحص: %s')], JSON_UNESCAPED_UNICODE) ?>;
      function run(f, force) {
        var id = f.dataset.autotest, st = document.querySelector('[data-ct-st="' + id + '"]'), at = document.querySelector('[data-ct-at="' + id + '"]'), old = st ? st.innerHTML : '', cls0 = st ? st.className : '';
        if (st) { st.className = 'text-xs mt-1 text-ink-500'; st.textContent = '⟳ ' + L.ing; }
        var fd = new FormData(f); fd.append('ajax', '1');
        return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
          if (st) { if (j.ok) { st.className = 'text-xs mt-1 text-lime-700'; st.textContent = '✓ ' + (j.info || L.ok); } else { st.className = 'text-xs mt-1 text-red-600'; st.textContent = '✕ ' + L.bad.replace('%s', function () { return j.error || ''; }); } }
          if (at && j.at) at.textContent = L.at.replace('%s', function () { return j.at; }); f.dataset.age = 0;
        }).catch(function () { if (!st) return; if (force) { st.className = 'text-xs mt-1 text-red-600'; st.textContent = '✕ ' + L.net; } else { st.className = cls0; st.innerHTML = old; } });
      }
      var list = [].slice.call(document.querySelectorAll('form[data-autotest]'));
      list.forEach(function (f) { f.addEventListener('submit', function (e) { e.preventDefault(); run(f, true); }); });
      var due = list.filter(function (f) { return f.dataset.off !== '1' && +f.dataset.age > 1800; });
      (function next(i) { if (i < due.length) run(due[i]).then(function () { next(i + 1); }); })(0);
    })();
    </script>
    <?php
});
