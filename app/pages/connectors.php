<?php
/** التكاملات: ربط الشركة بالخدمات الخارجية. الخدمة الواحدة ممكن يبقى ليها أكتر من اتصال. (لصاحب الشركة) */
$pdo = db();
$wid = (int)ws('id');
$registry = connector_registry(); if (!connections('apify')) unset($registry['apify']); // متوقف: يظهر فقط لمن ربطه من قبل، ليحذفه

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
    if ($provider === 'microsoft' && in_array($action, ['ms_share', 'ms_unshare'], true)) { // صناديق مشتركة لكل أعضاء الشركة
        $back = url('connectors') . '#microsoft';
        if (!empty($_SESSION['impersonator'])) { flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect($back); }
        if ($action === 'ms_share') {
            if (!uc_ms_ready($wid)) { flash('error', t('لم تفعّل شركتك تكامل Microsoft بعد.')); redirect($back); }
            $via = ''; if (isset($_POST['via'])) { $via = mb_strtolower(trim((string)$_POST['via'])); if (!filter_var($via, FILTER_VALIDATE_EMAIL)) { flash('error', t('اكتب عنوان البريد المشترك كاملًا، مثل info@company.com.')); redirect($back); } }
            redirect(uc_ms_auth_url((int)current_user()['id'], true, $via));
        }
        $em = (string)($_POST['email'] ?? ''); if (uc_mail_rm(uc_shared_id($wid), $em)) { log_activity('mail.unshare', $em); flash('success', t('لم يعد %s متاحًا لأعضاء الشركة.', $em)); }
        redirect($back);
    }
    $aj = $action === 'save' && !empty($_POST['ajax']); // الربط من النافذة: النتيجة تظهر داخلها بلا إعادة تحميل
    $jx = function (array $a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
    $bad = function (string $m) use ($aj, $jx, $provider) { if ($aj) $jx(['ok' => false, 'error' => $m, 'field' => (string)($GLOBALS['conn_bad_field'] ?? '')]); flash('error', $m); redirect(url('connectors') . '#' . $provider); };
    $existing = null;
    foreach (connections($provider, null, true) as $c) {
        if ((int)$c['id'] === $cid) $existing = $c;
    }

    $znDrop = function (int $id) { save_setting('zn_det_' . $id, ''); };
    if ($cid && !$existing) { $bad(t('هذا الاتصال حُذف أو لم يعد متاحًا. حدّث الصفحة.')); }
    if ($action === 'save' && !ai_lock('conn_' . $provider, $wid, 15)) { $bad(t('يُحفظ اتصال آخر الآن. أعد المحاولة بعد لحظات.')); }
    if ($action === 'save') $GLOBALS['conn_cache_drop'] = true; // بعد القفل: نرى ما حفظه الطلب السابق
    if ($action === 'save' && !$existing && !empty($def['single']) && connections($provider, null, true)) { $bad(t('هذا التكامل يقبل اتصالًا واحدًا فقط. عدّل الاتصال الموجود.')); }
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
                $bad(t('اكتب %s.', $f['label']));
            }
            $creds[$f['key']] = $v;
        }
        // من لصق المفتاح في خانة الاسم: لا نحفظه اسمًا، لأن الاسم يظهر في الصفحة بلا تشفير
        foreach ($creds as $v) if (strlen((string)$v) >= 12 && $label !== '' && strpos($label, (string)$v) !== false) $label = (string)$def['name'];
        foreach (connections($provider, null, true) as $c) {
            if ((int)$c['id'] !== $cid && $c['credentials'] == $creds) {
                $bad(t('هذا المفتاح مضاف بالفعل باسم «%s».', $c['label']));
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
            $bad(!empty($GLOBALS['conn_bad_field']) ? connector_err_clean($ex->getMessage(), $creds) : t('لم يقبل %s بيانات الربط، ولم يُحفظ شيء: %s', $def['name'], connector_err_clean($ex->getMessage(), $creds)));
        }
        // إعدادات الاتصال كما هي الآن في القاعدة: الاختبار قد يستغرق ثواني غيّر خلالها عضو آخر شيئًا
        if ($existing) { $fq = $pdo->prepare('SELECT settings FROM connectors WHERE id = ? AND workspace_id = ?'); $fq->execute([(int)$existing['id'], $wid]); $fr = $fq->fetchColumn(); if ($fr === false) { $bad(t('هذا الاتصال حُذف أو لم يعد متاحًا. حدّث الصفحة.')); } $existing['settings'] = json_decode((string)$fr, true) ?: []; }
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
        if ($aj) $jx(['ok' => true, 'info' => $info, 'edit' => (bool)$existing]);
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
        $pdo->prepare("DELETE FROM connectors WHERE id = ? AND workspace_id = ?")->execute([$existing['id'], $wid]); $GLOBALS['conn_cache_drop'] = true;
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
            foreach ($act0 as $c) { $m0 = (string)(($details[(int)$c['id']]['error'] ?? '') ?: ($c['settings']['last_error'] ?? '')); if ($m0 !== '') { $e0 = t_stored($m0, t('فشل آخر فحص. افحص الاتصال مرة أخرى لترى السبب.')); break; } }
            $stOf[$k0] = !$cs ? 'off' : (!$act0 ? 'paused' : ($e0 !== '' ? 'err' : 'ok')); $stErr[$k0] = $e0; $stN[$stOf[$k0]]++; }
        $rank = ['ok' => 1, 'err' => 0, 'paused' => 2, 'off' => 3]; $ordK = array_keys($registry); $pos = array_flip($ordK);
        usort($ordK, function ($a, $b) use ($stOf, $rank, $pos) { return ($rank[$stOf[$a]] <=> $rank[$stOf[$b]]) ?: ($pos[$a] <=> $pos[$b]); });
        $registryS = []; foreach ($ordK as $k0) $registryS[$k0] = $registry[$k0];
        $nice = 'connector_when';
        ?>
      <?php $waC = wa_agent_cfg(); $waLinks = wa_agent_links_ws((int)ws('id')); $waCode = $_SESSION['wa_agent_code'] ?? ''; unset($_SESSION['wa_agent_code']);
        $waDef = ['name' => t('AIPush على واتساب'), 'ic' => 'whatsapp', 'color' => '#25D366', 'logo' => 'W', 'category' => 'social', 'description' => t('اسأل وكيل AIPush عن أرقامك وأنشئ المنشورات وتابع العملاء، بالنص أو بالصوت.')];
        $stOf['wa-agent'] = $waLinks ? 'ok' : 'off'; $stN[$stOf['wa-agent']]++; $cards = ['wa-agent' => $waDef] + $registryS; $nl = count($waLinks);
        $stL = ['ok' => t('متصل'), 'err' => t('يحتاج مراجعة'), 'paused' => t('متوقف يدويًّا'), 'off' => t('غير متصل')];
        $q = function ($d) use ($cats) { return e(mb_strtolower($d['name'] . ' ' . $d['description'] . ' ' . ($cats[$d['category'] ?? ''] ?? '') . ' ' . implode(' ', $d['uses'] ?? []))); };
        $isAiK = ai_provider_keys(); $aiOn = (bool)array_filter($isAiK, function ($k) use ($stOf) { return ($stOf[$k] ?? '') === 'ok'; });
        $base = [['zernio', t('حسابات التواصل'), t('للنشر والرد على الرسائل'), ($stOf['zernio'] ?? '') === 'ok'], ['openrouter', t('الذكاء الاصطناعي'), t('للكتابة والردود والتحليل'), $aiOn], ['apollo', t('بيانات العملاء'), t('للبحث عن الشركات وأرقامها'), ($stOf['apollo'] ?? '') === 'ok'], ['wa-agent', t('واتساب'), t('لتدير عملك من هاتفك'), (bool)$waLinks]];
        $bn = count(array_filter($base, function ($x) { return $x[3]; })); $errs = array_filter($cards, function ($k) use ($stOf) { return $stOf[$k] === 'err'; }, ARRAY_FILTER_USE_KEY); ?>
      <div class="ui-head">
        <p><?= e(t('اربط خدماتك بالمنصة من مكان واحد. المفاتيح تُخزَّن مشفّرة، ويُختبر كل اتصال تلقائيًا.')) ?></p>
        <a href="<?= e(url('assistant', ['tab' => 'models'])) ?>" class="btn-ghost"><?= ai_icon('spark', 'w-4 h-4') ?> <?= e(t('إعدادات الذكاء الاصطناعي')) ?></a>
      </div>

      <?php foreach ($errs as $k => $d): ?>
      <div class="cnx-err" role="alert"><?= connector_logo($d, 'w-9 h-9 text-xs') ?><div><b><?= e(t('%s يحتاج مراجعة', $d['name'])) ?></b><span><bdi><?= e(mb_strimwidth($stErr[$k], 0, 160, '…')) ?></bdi></span></div><button type="button" class="btn-ghost" data-open="<?= e($k) ?>"><?= e(t('إصلاح')) ?></button></div>
      <?php endforeach; ?>

      <?php if ($bn < count($base)): ?>
      <section class="cnx-base" aria-labelledby="cnx-bh">
        <header><div><h2 id="cnx-bh"><?= e(t('أكمل الأساسيات')) ?></h2><p><?= e(t('أربع خدمات تشغّل معظم مزايا المنصة.')) ?></p></div><span><?= e(t('%s من %s', $bn, count($base))) ?></span></header>
        <div class="cnx-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($base) ?>" aria-valuenow="<?= $bn ?>" aria-labelledby="cnx-bh"><i style="width:<?= round($bn / count($base) * 100) ?>%"></i></div>
        <div class="cnx-steps"><?php foreach ($base as [$k, $l, $w, $done]): ?><button type="button" data-open="<?= e($k) ?>" class="<?= $done ? 'done' : '' ?>"><i><?= $done ? ui_icon('check', 'w-3.5 h-3.5') : ui_icon('plus', 'w-3.5 h-3.5') ?></i><span><b><?= e($l) ?></b><small><?= e($done ? t('مربوط') : $w) ?></small></span></button><?php endforeach; ?></div>
      </section>
      <?php endif; ?>

      <div class="cnx" data-pane="services">
        <nav class="cnx-side" aria-label="<?= e(t('تصنيفات الخدمات')) ?>"><b><?= e(t('التصنيفات')) ?></b><div id="intg-cats">
          <button type="button" class="on" aria-pressed="true" data-cat=""><?= e(t('كل الخدمات')) ?><span><?= count($cards) ?></span></button>
          <?php foreach ($cats as $ck => $cl): $n = count(array_filter($cards, function ($d) use ($ck) { return ($d['category'] ?? '') === $ck; })); if (!$n) continue; ?>
            <button type="button" aria-pressed="false" data-cat="<?= e($ck) ?>"><?= e($cl) ?><span><?= $n ?></span></button>
          <?php endforeach; ?></div></nav>
        <div class="cnx-main">
          <div class="cnx-tools">
            <div class="cnx-q"><?= ui_icon('search', 'w-4 h-4') ?><input id="intg-q" type="search" aria-label="<?= e(t('ابحث عن خدمة...')) ?>" class="input" placeholder="<?= e(t('ابحث باسم الخدمة أو بما تريد فعله…')) ?>"></div>
            <div class="cnx-seg" role="group" aria-label="<?= e(t('تصفية حسب الحالة')) ?>">
              <button type="button" class="on" aria-pressed="true" data-kst=""><?= e(t('الكل')) ?></button>
              <?php foreach (['ok' => t('تعمل'), 'err' => t('تحتاج انتباهًا'), 'paused' => t('متوقفة'), 'off' => t('غير مربوطة')] as $k => $l): ?><button type="button" aria-pressed="false" data-kst="<?= $k ?>" class="k-<?= $k ?>"<?= !$stN[$k] && $k !== 'ok' && $k !== 'off' ? ' hidden' : '' ?>><?= e($l) ?><b><?= $stN[$k] ?></b></button><?php endforeach; ?>
            </div>
          </div>
          <div id="intg-grid">
            <?php $on = array_filter($cards, function ($k) use ($stOf) { return $stOf[$k] !== 'off'; }, ARRAY_FILTER_USE_KEY); if ($on): ?>
            <section class="cnx-sec"><h2><?= e(t('خدماتك المربوطة')) ?></h2><div class="cnx-rows">
              <?php foreach ($on as $k => $d): $cs = $all[$k] ?? []; $act = array_values(array_filter($cs, function ($c) { return empty($c['settings']['disabled']); })); $isPrimary = $primaryId && in_array($primaryId, array_map(function ($c) { return (int)$c['id']; }, $act), true);
                $chk = max(array_merge([''], array_map(function ($c) { return (string)($c['checked_at'] ?? ''); }, $act))); $lbs = array_filter(array_map(function ($c) { return trim((string)$c['label']); }, $cs), function ($x) use ($k, $d) { return $x !== '' && !in_array(mb_strtolower($x), [mb_strtolower($k), mb_strtolower($d['name'])], true); });
                $lbs = array_filter($lbs, function ($x) { return mb_strlen($x) > 2; }); // تسمية من حرف أو حرفين لا تُفهم: نعرض وصف الخدمة
                $sub = $k === 'wa-agent' ? ($nl === 1 ? t('رقم واحد مربوط') : ($nl === 2 ? t('رقمان مربوطان') : t('%s أرقام مربوطة', $nl))) : ($stOf[$k] === 'err' ? $stErr[$k] : ($lbs ? implode('، ', array_slice($lbs, 0, 3)) . (count($lbs) > 3 ? ' +' . (count($lbs) - 3) : '') : ($k === 'zernio' && $act ? t('%s حساب مربوط', (int)($details[(int)$act[0]['id']]['accounts'] ?? 0)) : (string)($act[0]['info'] ?? '')))); ?>
              <button type="button" data-open="<?= e($k) ?>" aria-haspopup="dialog" data-cat="<?= e($d['category'] ?? '') ?>" data-st="<?= $stOf[$k] ?>" data-q="<?= $q($d) ?>" class="intg-card cnx-row">
                <?= connector_logo($d, 'w-11 h-11 text-base') ?>
                <span class="cnx-t"><b><?= e($d['name']) ?><?php if ($isPrimary): ?><i title="<?= e(t('المزود الأساسي للمساعد')) ?>"><?= e(t('أساسي')) ?></i><?php endif; ?><?php if (count($cs) > 1): ?><i><?= e(t('%s اتصالات', count($cs))) ?></i><?php endif; ?></b><small><bdi><?= e(mb_strimwidth($sub !== '' ? $sub : $d['description'], 0, 110, '…')) ?></bdi></small></span>
                <span class="cnx-s <?= $stOf[$k] ?>" data-cs><?= e($stL[$stOf[$k]]) ?></span>
                <span class="cnx-at"><?= $chk !== '' ? e(t('آخر فحص: %s', $nice($chk))) : '' ?></span>
                <span class="intg-go"><?= e(t('إدارة')) ?></span>
              </button>
              <?php endforeach; ?></div></section>
            <?php endif; ?>
            <?php $off = array_filter($cards, function ($k) use ($stOf) { return $stOf[$k] === 'off'; }, ARRAY_FILTER_USE_KEY); if ($off): $co = array_flip(array_keys($cats)); uasort($off, function ($a, $b) use ($co) { return ($co[$a['category'] ?? ''] ?? 99) <=> ($co[$b['category'] ?? ''] ?? 99); }); ?>
            <section class="cnx-sec"><h2><?= e(t('خدمات يمكنك ربطها')) ?></h2><div class="cnx-grid">
              <?php foreach ($off as $k => $d): ?>
              <button type="button" data-open="<?= e($k) ?>" aria-haspopup="dialog" data-cat="<?= e($d['category'] ?? '') ?>" data-st="off" data-q="<?= $q($d) ?>" class="intg-card cnx-card">
                <span class="cnx-ch"><?= connector_logo($d, 'w-11 h-11 text-base') ?><span><b><?= e($d['name']) ?></b><i><?= e($cats[$d['category'] ?? ''] ?? '') ?></i></span></span>
                <small><?= e($d['description']) ?></small>
                <span class="intg-go"><?= e(t('ربط')) ?></span>
              </button>
              <?php endforeach; ?></div></section>
            <?php endif; ?>
          </div>
          <div id="intg-empty" class="hidden" role="status"><?= ui_empty(t('لا توجد خدمات مطابقة.'), t('غيّر كلمة البحث أو أزل التصفية.'), 'search', '<button type="button" class="btn-ghost" data-clear>' . e(t('عرض كل الخدمات')) . '</button>') ?></div>
        </div>
      </div>

    </div>

    <!-- اللوحة الجانبية -->
    <div id="intg-overlay" class="fixed inset-0 z-[55] bg-ink-900/40 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-200"></div>
    <aside id="drawer-wa-agent" data-drawer="wa-agent" role="dialog" aria-modal="true" aria-labelledby="dh-wa-agent" tabindex="-1" inert
      class="intg-drawer fixed top-0 bottom-0 end-0 z-[60] w-full max-w-lg bg-white border-s border-ink-200 flex flex-col translate-x-full rtl:-translate-x-full transition-transform duration-300 ease-out">
      <div class="p-5 border-b border-ink-200 flex items-start gap-3.5"><?= connector_logo($waDef) ?><div class="flex-1 min-w-0"><h3 id="dh-wa-agent" class="font-semibold text-lg text-ink-900"><?= e($waDef['name']) ?></h3><p class="text-sm text-ink-500"><?= e($waDef['description']) ?></p></div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="flex-1 overflow-y-auto p-5 space-y-4 wag-dr">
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
          <form method="post" class="wag-form" data-no-ajax>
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
      </div>
    </aside>
    <?php foreach ($registry as $key => $def): $conns = $all[$key]; $locked = !empty($def['owner_only']) && !is_ws_owner(); ?>
    <aside id="drawer-<?= e($key) ?>" data-drawer="<?= e($key) ?>" role="dialog" aria-modal="true" aria-labelledby="dh-<?= e($key) ?>" tabindex="-1" inert
      class="intg-drawer fixed top-0 bottom-0 end-0 z-[60] w-full max-w-lg bg-white border-s border-ink-200 flex flex-col translate-x-full rtl:-translate-x-full transition-transform duration-300 ease-out">
      <div class="p-5 border-b border-ink-200 flex items-start gap-3.5">
        <?= connector_logo($def) ?>
        <div class="flex-1 min-w-0">
          <div class="cnd-hd"><h3 id="dh-<?= e($key) ?>" class="font-semibold text-lg text-ink-900"><?= e($def['name']) ?></h3><span class="cnx-s <?= $stOf[$key] ?>"><?= e($stL[$stOf[$key]]) ?></span></div>
          <p class="text-sm text-ink-500"><?= e($def['description']) ?></p>
        </div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
      </div>
      <div class="flex-1 overflow-y-auto p-5 space-y-4">
        <?php if (!$conns && !empty($def['uses'])): ?><div class="cnx-uses"><b><?= e(t('ما الذي يعمل بعد الربط؟')) ?></b><ul><?php foreach ($def['uses'] as $u): ?><li><?= ui_icon('check', 'w-3.5 h-3.5') ?><?= e($u) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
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
                  <?php if ($d['error']): ?><?= e(t_stored((string)$d['error'], t('فشل آخر فحص. افحص الاتصال مرة أخرى لترى السبب.'))) ?>
                  <?php elseif (!empty($c['settings']['last_error'])): ?>✕ <?= e(t('الاختبار فشل: %s', t_stored((string)$c['settings']['last_error'], t('فشل آخر فحص. افحص الاتصال مرة أخرى لترى السبب.')))) ?>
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

            <?php if ($key === 'microsoft' && !$locked): $shm = uc_mail_all(uc_shared_id((int)ws('id'))); ?>
              <section class="msh"><h4><?= e(t('بريد مشترك لكل أعضاء الشركة')) ?></h4>
                <p><?= e(t('يقرأ كل عضو في الشركة رسائل هذا البريد من صفحة «البريد»، ويرسل منه الرسائل وطلبات التسعير. لا تربط هنا بريدًا شخصيًا.')) ?></p>
                <?php if ($shm): ?><ul><?php foreach ($shm as $sm): ?><li><span><bdi dir="ltr"><?= e((string)$sm['email']) ?></bdi><?php if (!empty($sm['via'])): ?><small><?= e(t('يُفتح بحساب %s', (string)$sm['via'])) ?></small><?php endif; ?></span>
                  <form method="post" data-no-ajax data-confirm="<?= e(t('إلغاء إتاحة %s؟ لن يراه أعضاء الشركة بعد الآن، ولا يُحذف شيء من البريد نفسه.', (string)$sm['email'])) ?>"><?= csrf_field() ?><input type="hidden" name="provider" value="microsoft"><input type="hidden" name="action" value="ms_unshare"><input type="hidden" name="email" value="<?= e((string)$sm['email']) ?>"><button class="btn !py-1.5 !px-3 !text-xs text-red-600 hover:bg-red-50"><?= e(t('إزالة')) ?></button></form></li><?php endforeach; ?></ul><?php endif; ?>
                <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="provider" value="microsoft"><input type="hidden" name="action" value="ms_share"><button class="btn-primary !text-sm"<?= empty($c['settings']['disabled']) ? '' : ' disabled' ?>><?= e($shm ? t('إضافة بريد آخر') : t('إضافة بريد مشترك')) ?></button></form>
                <small><?= e(t('ستنتقل إلى Microsoft: سجّل الدخول بالبريد الذي تريد مشاركته، وليس ببريدك.')) ?></small>
                <details class="msh-via"><summary><?= e(t('البريد بلا كلمة مرور (Shared mailbox)؟')) ?></summary>
                  <p><?= e(t('اكتب عنوانه، ثم سجّل الدخول بحسابك في Microsoft. يجب أن يملك حسابك صلاحيتي Read and manage وSend as على هذا الصندوق، ويمنحهما مسؤول Microsoft 365 من Shared mailboxes.')) ?></p>
                  <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="provider" value="microsoft"><input type="hidden" name="action" value="ms_share"><label class="block"><span class="label"><?= e(t('عنوان البريد المشترك')) ?></span><input class="input" type="email" name="via" dir="ltr" required autocomplete="off" placeholder="info@company.com"></label><button class="btn-ghost"<?= empty($c['settings']['disabled']) ? '' : ' disabled' ?>><?= e(t('المتابعة إلى Microsoft')) ?></button></form>
                </details>
              </section>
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
              <form method="post" class="mt-3 space-y-3" autocomplete="off" data-no-ajax data-cn-save>
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="save">
                <label class="block"><span class="label"><?= e(t('اسم الاتصال')) ?></span>
                  <input name="label" class="input" value="<?= e($c['label']) ?>" maxlength="120"></label>
                <?php foreach ($def['fields'] as $f): ?>
                  <label class="block"><span class="label"><?= e($f['label']) ?></span><?= connector_field($f, $c, false) ?></label>
                <?php endforeach; ?>
                <div class="cnd-msg" data-msg role="alert" hidden></div>
                <button class="btn-primary"><?= e(t('اختبار وحفظ')) ?></button>
              </form>
            </details>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <?php if ($locked && !$conns): ?>
          <div class="rounded-2xl border border-dashed border-ink-300 p-5 text-sm text-ink-500"><?= e(t('هذا الاتصال يعدّله مالك الشركة فقط.')) ?></div>
        <?php elseif (!$locked && (empty($def['single']) || !$conns)): ?>
          <?php $req = array_filter($def['fields'], function ($f) { return empty($f['optional']); }); $opt = array_filter($def['fields'], function ($f) { return !empty($f['optional']); }); $gds = isset($def['guide']['title']) ? [$def['guide']] : ($def['guide'] ?? []); $fid = 'cnf-' . $key; ?>
          <?php if ($conns): ?><details class="cnd-add"><summary><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('ربط حساب آخر')) ?></summary><?php endif; ?>
          <form method="post" id="<?= e($fid) ?>" autocomplete="off" data-no-ajax data-cn-save class="cnd-form" novalidate>
            <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="action" value="save">
            <?php if ($conns && !empty($def['pool_note'])): ?><p class="cnd-note"><?= e($def['pool_note']) ?></p><?php endif; ?>
            <ol class="cnd-steps">
              <li><b><?= e($def['step1'] ?? ($def['docs'] ? t('احصل على المفتاح') : t('جهّز بيانات الربط'))) ?></b><p><?= e($def['help']) ?></p>
                <?php if ($def['docs']): ?><a class="btn-ghost" href="<?= e($def['docs']) ?>" target="_blank" rel="noopener"><?= e($def['open_label'] ?? t('فتح صفحة %s', $def['name'])) ?> <span aria-hidden="true">↗</span></a><?php endif; ?>
                <?php if (!empty($def['steps_open'])): ?><ul class="cnd-sub"><?php foreach ($def['steps_open'] as [$sh, $sb]): ?><li><b><?= e($sh) ?></b><div><?= $sb ?></div></li><?php endforeach; ?></ul><?php endif; ?>
                <?php foreach ($gds as $gd): ?><details class="cn-guide"<?= !empty($gd['open']) ? ' open' : '' ?>><summary><?= e($gd['title']) ?></summary><ol><?php foreach ($gd['steps'] as $st): ?><li><?= $st ?></li><?php endforeach; ?></ol></details><?php endforeach; ?></li>
              <li><b><?= e(count($req) > 1 ? t('أدخل البيانات') : t('الصق المفتاح هنا')) ?></b>
                <?php if ($key === 'smtp'): ?><div class="cnd-ps" role="group" aria-label="<?= e(t('مزوّد البريد')) ?>"><?php foreach ([['Gmail', 'smtp.gmail.com', 465, 'ssl'], ['Microsoft 365', 'smtp.office365.com', 587, 'tls'], ['Zoho', 'smtp.zoho.com', 465, 'ssl'], [t('استضافة أخرى'), '', 465, 'ssl']] as [$pl, $ph, $pp, $ps]): ?><button type="button" aria-pressed="false" data-ps="<?= e(json_encode(['host' => $ph, 'port' => $pp, 'secure' => $ps])) ?>"><?= e($pl) ?></button><?php endforeach; ?></div><?php endif; ?>
                <?php $fn = 0; foreach ($req as $f): $fn++; echo $f['pic'] ?? ''; ?><label class="block" data-fld="<?= e($f['key']) ?>"<?= !empty($f['guid']) ? ' data-guid' : '' ?><?= !empty($f['notguid']) ? ' data-notguid="' . e($f['notguid']) . '"' : '' ?>><span class="label"><?php if (!empty($def['steps_open'])): ?><i class="cnd-n"><?= $fn ?></i><?php endif; ?><bdi><?= e($f['label']) ?></bdi></span><?= connector_field($f, null, true) ?></label><?php endforeach; ?>
                <div class="cnd-hint" data-hint role="status" hidden></div>
                <details class="cnd-opt"><summary><?= e(t('خيارات إضافية')) ?></summary>
                  <label class="block"><span class="label"><?= e(t('اسم الاتصال')) ?></span><input name="label" class="input" maxlength="120" placeholder="<?= e(t('مثال: الحساب الرئيسي')) ?>"></label>
                  <?php foreach ($opt as $f): ?><label class="block"><span class="label"><?= e($f['label']) ?></span><?= connector_field($f, null, true) ?></label><?php endforeach; ?></details></li>
              <li><b><?= e(t('اختبر واربط')) ?></b><p><?= e(t('نجرّب الاتصال أولًا، ولا يُحفظ شيء إن لم ينجح.')) ?></p>
                <div class="cnd-msg" data-msg role="alert" hidden></div>
                <button class="btn-primary"><?= e(t('اختبار وربط')) ?></button>
                <small class="cnd-safe"><?= ui_icon('lock', 'w-3.5 h-3.5') ?><?= e(t('تُحفظ المفاتيح مشفّرة ولا تظهر لأحد بعد الحفظ.')) ?></small></li>
            </ol>
          </form>
          <?php if ($conns): ?></details><?php endif; ?>
        <?php endif; ?>
      </div>
      <?php if ($def['docs'] && $conns): ?>
      <div class="p-4 border-t border-ink-200 text-sm"><a href="<?= e($def['docs']) ?>" target="_blank" rel="noopener" class="link inline-flex items-center gap-1.5"><?= e(t('إدارة المفاتيح لدى %s', $def['name'])) ?><svg class="w-3.5 h-3.5 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1h5"/></svg></a></div>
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
        grid.querySelectorAll('.cnx-sec').forEach(function (x) { x.hidden = !x.querySelector('.intg-card:not(.hidden)'); });
        document.getElementById('intg-empty').classList.toggle('hidden', n > 0);
      }
      q.addEventListener('input', filter);
      function mark(sel, v, at) { document.querySelectorAll(sel).forEach(function (x) { var on = x.dataset[at] === v; x.classList.toggle('on', on); x.setAttribute('aria-pressed', String(on)); }); }
      document.querySelectorAll('[data-kst]').forEach(function (k) { k.addEventListener('click', function () { st = k.dataset.kst; mark('[data-kst]', st, 'kst'); filter(); }); });
      document.querySelector('[data-clear]').addEventListener('click', function () { q.value = ''; cat = ''; st = ''; mark('[data-kst]', '', 'kst'); mark('#intg-cats [data-cat]', '', 'cat'); filter(); q.focus(); });
      (function () { var fab = document.querySelector('button.fixed.bottom-5.end-5.rounded-full'); if (!fab || window.matchMedia('(min-width:1024px)').matches) return; var y = window.scrollY, tm; fab.style.transition = 'transform .2s,opacity .2s';
        window.addEventListener('scroll', function () { var n = window.scrollY, down = n > y + 6 && n > 200; if (down || n < y - 6) { fab.style.transform = down ? 'translateY(90px)' : ''; fab.style.opacity = down ? '0' : ''; } y = n; clearTimeout(tm); tm = setTimeout(function () { fab.style.transform = ''; fab.style.opacity = ''; }, 1400); }, { passive: true }); })();
      document.querySelectorAll('#intg-cats [data-cat]').forEach(function (b) { b.addEventListener('click', function () { cat = b.dataset.cat; mark('#intg-cats [data-cat]', cat, 'cat'); filter(); }); });

      var cur = null, back = null;
      function open(key, push) {
        var d = document.getElementById('drawer-' + key); if (!d) return;
        if (cur && cur !== d) close(true);
        if (!d.contains(document.activeElement)) back = document.activeElement && document.activeElement !== document.body ? document.activeElement : grid.querySelector('[data-open="' + key + '"]');
        cur = d; d.inert = false; d.classList.remove('translate-x-full', 'rtl:-translate-x-full'); d.classList.add('shadow-2xl');
        ov.classList.remove('opacity-0', 'pointer-events-none'); document.body.style.overflow = 'hidden';
        if (push !== false) history.replaceState(null, '', '#' + key);
        setTimeout(function () { var f = [].filter.call(d.querySelectorAll('.cnd-form input:not([type=hidden])'), function (x) { return x.offsetParent && window.innerWidth > 640 && !d.querySelector('.cnd-add'); })[0] || d.querySelector('[data-close]'); f && f.focus({ preventScroll: true }); }, 260);
      }
      function close(keepHash) {
        if (!cur) return; cur.inert = true; if (!keepHash && back && back.isConnected) back.focus({ preventScroll: true }); cur.classList.add('translate-x-full', 'rtl:-translate-x-full'); cur.classList.remove('shadow-2xl'); cur = null;
        ov.classList.add('opacity-0', 'pointer-events-none'); document.body.style.overflow = '';
        if (!keepHash) history.replaceState(null, '', location.pathname + location.search);
        if (dirtyClose) location.reload(); // رُبطت خدمة: تُحدَّث القائمة
      }
      document.getElementById('intg').addEventListener('click', function (e) { var b = e.target.closest('[data-open]'); if (b) open(b.dataset.open); });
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
      document.querySelectorAll('.intg-drawer form').forEach(function (f) { if (f.hasAttribute('data-cn-save')) return; f.addEventListener('submit', function () {
        var b = f.querySelector('button:not([type=button])'); if (b && b.hasAttribute('data-switch')) { b.classList.toggle('bg-lime-500'); b.classList.toggle('bg-ink-300'); var k = b.id === 'ai-auto' ? '6' : '5'; b.firstElementChild.classList.toggle('translate-x-' + k); b.firstElementChild.classList.toggle('rtl:-translate-x-' + k); return; } if (b && b.name === 'mode') return; if (b && !b.disabled) { setTimeout(function () { b.disabled = true; b.innerHTML = '<svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>' + (window.T ? T.working : ''); }, 0); } }); });
      /* ---------- الربط داخل النافذة ---------- */
      var D = <?= json_encode(['names' => array_map(function ($d) { return $d['name']; }, $registry), 'uses' => array_map(function ($d) { return $d['uses'] ?? []; }, $registry), 'con' => t('متصل'), 'req' => t('هذه الخانة مطلوبة.'), 'ing' => t('جارٍ اختبار الاتصال…'), 'bad' => t('لم يكتمل الربط'), 'net' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'ok' => t('تم ربط %s'), 'saved' => t('حُفظ الاتصال.'), 'now' => t('يعمل الآن:'), 'done' => t('تم'), 'guid' => t('الرقم غير مكتمل. انسخه كاملًا: 36 حرفًا بينها شرطات.'), 'same' => t('الرقمان متطابقان. كل خانة لها رقم مختلف.'), 'okv' => t('الشكل صحيح'), 'copied' => t('نُسخ'), 'other' => t('هذا يبدو مفتاح %s.'), 'go' => t('افتح %s')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      var es = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }, dirtyClose = false;
      var PF = [['anthropic', /^sk-ant-/], ['openrouter', /^sk-or-/], ['gemini', /^AIza/], ['zernio', /^sk_/], ['openai', /^sk-(?!an-)/]];
      document.querySelectorAll('[data-cn-save]').forEach(function (f) {
        var pv = f.elements.provider.value, msg = f.querySelector('[data-msg]'), hint = f.querySelector('[data-hint]'), btn = f.querySelector('button.btn-primary'), key = f.elements['f[api_key]'], txt = btn.textContent;
        function say(k, h) { msg.hidden = !k; msg.className = 'cnd-msg ' + (k || ''); msg.innerHTML = h || ''; }
        f.addEventListener('input', function (e) { var x = e.target; if (x.removeAttribute) { x.removeAttribute('aria-invalid'); var m = x.closest('label') && x.closest('label').querySelector('.cnd-req'); if (m) m.remove(); } if (msg.className.indexOf('bad') > -1) say();
          if (key && hint && x === key) { var v = key.value.trim(), h = PF.filter(function (q) { return q[1].test(v); })[0], other = h && h[0] !== pv && D.names[h[0]] && PF.some(function (q) { return q[0] === pv; }); hint.hidden = !other; hint.innerHTML = other ? es(D.other.replace('%s', D.names[h[0]])) + ' <button type="button" data-swap="' + h[0] + '">' + es(D.go.replace('%s', D.names[h[0]])) + '</button>' : ''; } });
        f.addEventListener('click', function (e) {
          var sw = e.target.closest('[data-swap]'); if (sw) { var t = document.querySelector('#cnf-' + sw.dataset.swap), v = key.value; key.value = ''; hint.hidden = true; open(sw.dataset.swap); if (t && t.elements['f[api_key]']) { var ad = t.closest('.cnd-add'); if (ad) ad.open = true; t.elements['f[api_key]'].value = v; } return; }
          var ps = e.target.closest('[data-ps]'); if (ps) { var o = JSON.parse(ps.dataset.ps); f.querySelectorAll('[data-ps]').forEach(function (x) { x.classList.toggle('on', x === ps); x.setAttribute('aria-pressed', String(x === ps)); }); Object.keys(o).forEach(function (k) { f.elements['f[' + k + ']'].value = o[k]; }); f.elements[o.host ? 'f[user]' : 'f[host]'].focus(); } });
        // خانات الأرقام التعريفية: ننبّه إلى الرقم الخطأ قبل الاختبار
        var GU = /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;
        function note(l, t, ok) { var x = l.querySelector('.cnd-req,.cnd-good'), i = l.querySelector('input'); if (x) x.remove(); if (ok) i.removeAttribute('aria-invalid'); else if (t) i.setAttribute('aria-invalid', 'true'); if (t) l.insertAdjacentHTML('beforeend', '<span class="' + (ok ? 'cnd-good' : 'cnd-req') + '">' + es(t) + '</span>'); }
        function chk(l) { var v = l.querySelector('input').value.trim(); if (!v) { note(l); return true; }
          if (l.dataset.notguid) { var b = GU.test(v); note(l, b ? l.dataset.notguid : ''); return !b; }
          if (!GU.test(v) && !(l.dataset.fld === 'tenant' && /^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/i.test(v))) { note(l, D.guid); return false; }
          var dup = [].some.call(f.querySelectorAll('[data-guid]'), function (o) { return o !== l && o.querySelector('input').value.trim().toLowerCase() === v.toLowerCase(); }); note(l, dup ? D.same : D.okv, !dup); return !dup; }
        var ck = f.querySelectorAll('[data-guid],[data-notguid]');
        ck.forEach(function (l) { var i = l.querySelector('input'); i.addEventListener('change', function () { ck.forEach(chk); }); i.addEventListener('paste', function () { setTimeout(function () { i.value = i.value.trim(); ck.forEach(chk); }, 0); }); });
        f.addEventListener('submit', function (e) { e.preventDefault(); if (btn.disabled) return; say();
          var miss = [].filter.call(f.querySelectorAll('[required]'), function (x) { return !x.value.trim(); }); f.querySelectorAll('.cnd-req').forEach(function (x) { x.remove(); });
          if (miss.length) { miss.forEach(function (x) { x.setAttribute('aria-invalid', 'true'); x.closest('label').insertAdjacentHTML('beforeend', '<span class="cnd-req">' + es(D.req) + '</span>'); }); miss[0].focus(); return; }
          var wr = [].filter.call(ck, function (l) { return !chk(l); }); if (wr.length) { wr[0].querySelector('input').focus(); return; }
          var fd = new FormData(f); fd.append('ajax', '1'); btn.disabled = true; btn.innerHTML = '<i class="ucm-spin"></i> ' + es(D.ing);
          var back = function (m) { btn.disabled = false; btn.textContent = txt; say('bad', '<b>' + es(D.bad) + '</b><span><bdi>' + es(m) + '</bdi></span>'); msg.scrollIntoView({ block: 'nearest' }); };
          fetch(location.href.split('#')[0], { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) { var bl = j.field && f.querySelector('[data-fld="' + j.field + '"]'); if (bl) { btn.disabled = false; btn.textContent = txt; note(bl, j.error); bl.querySelector('input').focus({ preventScroll: true }); bl.scrollIntoView({ block: 'center' }); return; } return back(j.error || D.net); } dirtyClose = true; var f0 = f.closest('.intg-drawer'); btn.disabled = false; btn.textContent = txt;
            var bd = f.closest('.intg-drawer').querySelector('.overflow-y-auto'), u = D.uses[pv] || [];
            bd.innerHTML = '<div class="cnd-ok" role="status" tabindex="-1"><i><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></i><h4>' + es(j.edit ? D.saved : D.ok.replace('%s', D.names[pv])) + '</h4>' + (j.info ? '<p><bdi>' + es(j.info) + '</bdi></p>' : '') + (!j.edit && u.length ? '<div class="cnx-uses"><b>' + es(D.now) + '</b><ul>' + u.map(function (x) { return '<li>✓ ' + es(x) + '</li>'; }).join('') + '</ul></div>' : '') + '<button type="button" class="btn-primary" data-fin>' + es(D.done) + '</button></div>';
            var hs = f0.querySelector('.cnd-hd .cnx-s'); if (hs && !j.edit) { hs.className = 'cnx-s ok'; hs.textContent = D.con; }
            bd.scrollTop = 0; bd.querySelector('[data-fin]').addEventListener('click', function () { close(); }); bd.firstChild.focus({ preventScroll: true });
          }).catch(function () { back(D.net); }); });
      });

      document.addEventListener('click', function (e) { var c = e.target.closest('[data-cpy]'); if (!c) return; var o = c.textContent, done = function () { c.textContent = D.copied; setTimeout(function () { c.textContent = o; }, 1500); }, sel = function () { var r = document.createRange(); r.selectNodeContents(c.parentNode.querySelector('code')); var s = getSelection(); s.removeAllRanges(); s.addRange(r); }; if (navigator.clipboard) navigator.clipboard.writeText(c.dataset.cpy).then(done, sel); else sel(); });
      if (location.hash.length > 1) open(decodeURIComponent(location.hash.slice(1)), false);
      window.addEventListener('hashchange', function () { if (location.hash.length > 1) open(location.hash.slice(1), false); });
    })();
    </script>
    <?php
    ?>
    <script>
    // اختبار الاتصال تلقائيًا: كل اتصال لم يُفحص منذ 30 دقيقة يُختبر عند فتح الصفحة (واحدًا بعد واحد)
    (function () {
      var L = <?= json_encode(['con' => t('متصل'), 'rev' => t('يحتاج مراجعة'), 'ing' => t('جارٍ اختبار الاتصال…'), 'ok' => t('يعمل'), 'bad' => t('الاختبار فشل: %s'), 'net' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'at' => t('آخر فحص: %s')], JSON_UNESCAPED_UNICODE) ?>;
      function run(f, force) {
        var id = f.dataset.autotest, st = document.querySelector('[data-ct-st="' + id + '"]'), at = document.querySelector('[data-ct-at="' + id + '"]'), old = st ? st.innerHTML : '', cls0 = st ? st.className : '';
        if (st) { st.className = 'text-xs mt-1 text-ink-500'; st.textContent = '⟳ ' + L.ing; }
        var fd = new FormData(f); fd.append('ajax', '1');
        return fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
          if (st) { if (j.ok) { st.className = 'text-xs mt-1 text-lime-700'; st.textContent = '✓ ' + (j.info || L.ok); } else { st.className = 'text-xs mt-1 text-red-600'; st.textContent = '✕ ' + L.bad.replace('%s', function () { return j.error || ''; }); } }
          /* حالة الصف في القائمة تتبع نتيجة الاختبار دون إعادة تحميل */
          var row = document.querySelector('.cnx-row[data-open="' + f.elements.provider.value + '"]'), cs = row && row.querySelector('[data-cs]');
          if (cs && !j.ok) { cs.className = 'cnx-s err'; cs.textContent = L.rev; row.dataset.st = 'err'; } else if (cs && j.ok && row.dataset.st === 'err' && document.querySelectorAll('[data-drawer="' + f.elements.provider.value + '"] form[data-autotest]').length === 1) { cs.className = 'cnx-s ok'; cs.textContent = L.con; row.dataset.st = 'ok'; }
          if (cs) ['ok', 'err'].forEach(function (k) { var b = document.querySelector('[data-kst=' + k + ']'), n = document.querySelectorAll('.intg-card[data-st=' + k + ']').length; b.querySelector('b').textContent = n; if (k === 'err') b.hidden = !n; });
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
