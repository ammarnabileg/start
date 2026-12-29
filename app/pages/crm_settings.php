<?php
/** إعدادات العملاء: المراحل، ومسارات المبيعات، ونتائج سلاسل Apollo، وقالب البريد. للمدير فقط */
$wid = (int)ws('id');
$mgr = can('crm.manage') || is_ws_owner();
$back = function (string $h) { redirect(url('crm_settings') . '#' . $h); };
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$mgr) { flash('error', t('ليس لديك صلاحية تعديل إعدادات العملاء.')); redirect(url('crm_settings')); }
    $a = is_scalar($_POST['action'] ?? '') ? (string)($_POST['action'] ?? '') : ''; $pal = crm_stage_palette();
    $arr = function (string $k): array { return array_filter((array)($_POST[$k] ?? []), 'is_scalar'); };
    $txt = function ($v, int $n) { return is_scalar($v) ? mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $n) : ''; };
    $low = function (string $s) { return mb_strtolower($s); };
    // القيم التي عُرضت عند فتح الصفحة: ما لم يغيّره المستخدم لا يُكتب، فلا يعود بصمت فوق تعديل زميل
    $was = is_string($_POST['was'] ?? null) ? (array)json_decode($_POST['was'], true) : []; $nl2 = function ($v) { return trim(str_replace("\r\n", "\n", (string)$v)); };
    $new = function (string $k, array $v) use ($was, $nl2) { foreach ($v as $i => $x) if (isset($was[$k][$i]) && is_scalar($was[$k][$i]) && $nl2($was[$k][$i]) === $nl2($x)) unset($v[$i]); return $v; };
    // خطأ في خانة لا يضيّع بقية المكتوب: ما غيّره المستخدم يعود إلى خاناته
    $keep = function () use ($a, $was, $new) {
        $f = []; foreach ($_POST as $k => $v) { if (in_array($k, ['_csrf', 'action', 'was'], true)) continue;
            if (is_array($v)) { foreach ($new($k, array_filter($v, 'is_scalar')) as $i => $x) $f[$k . '[' . $i . ']'] = mb_substr((string)$x, 0, 500); } elseif (!isset($was[$k]) || (string)$was[$k] !== (string)$v) $f[$k] = mb_substr((string)$v, 0, 500); }
        foreach ((array)($was['on'] ?? []) as $i => $x) if ($x && $a === 'lost' && empty($_POST['on'][$i])) $f['on[' . $i . ']'] = false;
        if ($a === 'mailtpl' && !empty($was['on']) && empty($_POST['on'])) $f['on'] = false;
        $_SESSION['cs_old'] = ['a' => $a, 'f' => array_slice($f, 0, 200, true)];
    };
    try {
        if ($a === 'seq_sync') {
            if (!crm_has_key()) throw new CrmException(t('اربط Apollo من التكاملات أولًا.'));
            if ((int)setting('crm_seqsync_at_' . $wid, '0') > time() - 60) throw new CrmException(t('جرت المزامنة قبل أقل من دقيقة. انتظر قليلًا ثم حاول.'));
            $r = crm_seq_sync(true); log_activity('crm.seq_sync', $r['events'] . '/' . $r['replies']);
            if ($r['error']) throw new CrmException($r['error']);
            flash('success', t('تمت المزامنة: %s حدثًا جديدًا، منها %s ردًا.', $r['events'], $r['replies'])); $back('apollo');
        }
        if ($a === 'jobtrack') {
            if (!crm_has_key()) throw new CrmException(t('اربط Apollo من التكاملات أولًا.'));
            $on = !empty($_POST['on']); $cap = is_numeric($_POST['cap'] ?? null) ? max(1, min(100, (int)$_POST['cap'])) : crm_jobtrack_cap();
            save_setting('crm_jobtrack_' . $wid, $on ? '1' : '0'); save_setting('crm_jobtrack_cap_' . $wid, (string)$cap);
            log_activity('crm.jobtrack', ($on ? 'on ' : 'off ') . $cap); flash('success', $on ? t('فُعّل التتبّع بحد أقصى %s فحصًا في اليوم.', $cap) : t('أُوقف التتبّع.')); $back('apollo');
        }
        if ($a === 'stages') {
            $lb = $arr('label'); $le = $arr('label_en'); $co = $arr('color'); $del = $arr('del'); $nl = $txt($_POST['new_label'] ?? '', 40); $ne = $txt($_POST['new_label_en'] ?? '', 40); $nc = isset($pal[$txt($_POST['new_color'] ?? '', 20)]) ? $txt($_POST['new_color'], 20) : 'teal';
            if (!$lb) throw new CrmException(t('لم تصل بيانات المراحل كاملة. أعد تحميل الصفحة ثم حاول.'));
            if ($nl === '' && $ne !== '') $nl = $ne;
            $lb = $new('label', $lb); $le = $new('label_en', $le); $co = $new('color', $co); $n = 0; $goneS = [];
            setting_json_edit('crm_stages_' . $wid, function (array $c) use ($wid, $lb, $le, $co, $del, $nl, $ne, $nc, $pal, $txt, $low, &$n, &$goneS) {
                $c += ['labels' => [], 'colors' => [], 'custom' => [], 'en' => []];
                $dA = crm_stage_defaults('ar'); $dE = crm_stage_defaults('en'); $use = ['ar' => [], 'en' => []];
                $chk = function (string $lg, string $v) use (&$use, $low) { $k = $low($v); if ($v !== '' && isset($use[$lg][$k])) throw new CrmException(t('الاسم «%s» مكرر. اختر اسمًا مختلفًا لكل مرحلة.', $v)); $use[$lg][$k] = 1; };
                // الاسم يُحفظ فقط لو اختلف عن الافتراضي، والمفاتيح غير المعروفة تُهمل
                foreach ($dA as $k => $def) {
                    if (array_key_exists($k, $lb)) { $v = $txt($lb[$k], 40); if ($v === '' || $v === $def) unset($c['labels'][$k]); else $c['labels'][$k] = $v; }
                    if (array_key_exists($k, $le)) { $v = $txt($le[$k], 40); if ($v === '' || $v === $dE[$k]) unset($c['en'][$k]); else $c['en'][$k] = $v; }
                    if (isset($co[$k], $pal[$co[$k]])) $c['colors'][$k] = (string)$co[$k];
                    $chk('ar', $c['labels'][$k] ?? $def); $chk('en', $c['en'][$k] ?? $dE[$k]);
                }
                $cust = [];
                foreach ((array)$c['custom'] as $x) {
                    if (empty($x['key'])) continue; $k = (string)$x['key'];
                    if (!empty($del[$k])) {
                        $st = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND stage = ?'); $st->execute([$wid, $k]);
                        if ($cn = (int)$st->fetchColumn()) throw new CrmException(t('المرحلة «%s» فيها %s من العملاء. انقلهم إلى مرحلة أخرى أولًا.', $x['label'], $cn));
                        $goneS[] = $k; unset($c['colors'][$k], $c['labels'][$k], $c['en'][$k]); continue;
                    }
                    if (array_key_exists($k, $lb)) $x['label'] = $txt($lb[$k], 40) ?: $x['label'];
                    if (array_key_exists($k, $le)) $x['label_en'] = $txt($le[$k], 40);
                    if (isset($co[$k], $pal[$co[$k]])) $x['color'] = (string)$co[$k];
                    unset($c['colors'][$k], $c['labels'][$k], $c['en'][$k]); $chk('ar', (string)$x['label']); if (!empty($x['label_en'])) $chk('en', $x['label_en']); $cust[] = $x;
                }
                if ($nl !== '') {
                    if (count($cust) >= 4) throw new CrmException(t('الحد الأقصى 4 مراحل إضافية. احذف مرحلة قبل إضافة أخرى.'));
                    $chk('ar', $nl); if ($ne !== '') $chk('en', $ne); $cust[] = ['key' => 'c' . bin2hex(random_bytes(3)), 'label' => $nl, 'label_en' => $ne, 'color' => $nc];
                }
                $c['custom'] = $cust; $n = count($cust); return $c;
            });
            $say = t('حُفظت المراحل.');
            if ($goneS) {
                // عميل نُقل إلى المرحلة بين الفحص والحذف لا يبقى في مرحلة لا وجود لها
                $q = implode(',', array_fill(0, count($goneS), '?')); $st = db()->prepare("UPDATE crm_leads SET stage = 'new' WHERE workspace_id = ? AND stage IN ($q)"); $st->execute(array_merge([$wid], $goneS));
                if ($mv = $st->rowCount()) $say .= ' ' . t('ونُقل %s من عملاء المرحلة المحذوفة إلى «%s».', $mv, crm_stages()['new']);
                $tn = 0; foreach ($goneS as $k) { $st = db()->prepare('SELECT COUNT(*) FROM crm_trash WHERE workspace_id = ? AND created_at >= ? AND data LIKE ?'); $st->execute([$wid, date('Y-m-d H:i:s', time() - 30 * 86400), '%"stage":"' . $k . '"%']); $tn += (int)$st->fetchColumn(); }
                if ($tn) $say .= ' ' . t('في المحذوفات %s من عملائها، وعند استرجاعهم يظهرون في «%s».', $tn, crm_stages()['new']);
            }
            log_activity('crm.stages', (string)$n); flash('success', $say); $back('stages');
        }
        if ($a === 'pipes') {
            $pl = $arr('pl'); $pe = $arr('pl_en'); $pd = $arr('pdel'); $newP = $txt($_POST['new_pipe'] ?? '', 40); $newE = $txt($_POST['new_pipe_en'] ?? '', 40); if ($newP === '') $newP = $newE;
            if (!$pl) throw new CrmException(t('لم تصل بيانات المسارات كاملة. أعد تحميل الصفحة ثم حاول.'));
            $pl = $new('pl', $pl); $pe = $new('pl_en', $pe); $gone = []; $goneL = []; $pto = $arr('pto');
            $left = setting_json_edit('crm_pipes_' . $wid, function (array $l) use ($pl, $pe, $pd, $newP, $newE, $txt, $low, &$gone, &$goneL) {
                $o = []; $use = []; $seen = false; $chk = function (string $v) use (&$use, $low) { $k = $low($v); if (isset($use[$k])) throw new CrmException(t('الاسم «%s» مكرر. اختر اسمًا مختلفًا لكل مسار.', $v)); $use[$k] = 1; };
                foreach ($l as $x) if (($x['key'] ?? '') === 'sales') $seen = true; if (!$seen) array_unshift($l, ['key' => 'sales', 'label' => '', 'label_en' => '']);
                foreach ($l as $x) { // القائمة المحفوظة هي الأصل: مسار لم يصل في الطلب يبقى كما هو
                    $k = (string)($x['key'] ?? ''); if ($k === '') continue;
                    if ($k !== 'sales' && !empty($pd[$k])) { $gone[] = $k; $goneL[$k] = (string)($x['label'] ?? ''); continue; }
                    if (array_key_exists($k, $pl)) { $v = $txt($pl[$k], 40); if ($v !== '') $x['label'] = $k === 'sales' && $v === 'المبيعات' ? '' : $v; }
                    if (array_key_exists($k, $pe)) $x['label_en'] = $txt($pe[$k], 40);
                    $chk((string)($x['label'] ?: 'المبيعات')); $o[] = ['key' => $k, 'label' => (string)$x['label'], 'label_en' => (string)($x['label_en'] ?? '')];
                }
                if ($newP !== '') { if (count($o) >= 8) throw new CrmException(t('الحد الأقصى 8 مسارات. احذف مسارًا قبل إضافة آخر.')); $chk($newP); $o[] = ['key' => 'p' . bin2hex(random_bytes(3)), 'label' => $newP, 'label_en' => $newE]; }
                return $o;
            });
            // المنقولون يُوسمون باسم مسارهم القديم، فيمكن تمييزهم أو إعادتهم
            $mv = 0; $keys = array_column($left, 'key'); $say = []; $names = crm_pipelines();
            foreach ($gone as $k) { $to = in_array($pto[$k] ?? '', $keys, true) ? (string)$pto[$k] : 'sales'; $tag = trim(mb_substr((string)preg_replace('/\s*[,،]\s*/u', ' ', $goneL[$k]), 0, 30));
                $st = db()->prepare("UPDATE crm_leads SET pipeline = ?, tags = IF(? = '' OR FIND_IN_SET(?, REPLACE(COALESCE(tags, ''), ', ', ',')) > 0 OR CHAR_LENGTH(COALESCE(tags, '')) + CHAR_LENGTH(?) > 250, tags, CONCAT_WS(', ', NULLIF(tags, ''), ?)) WHERE workspace_id = ? AND pipeline = ?"); $st->execute([$to, $tag, $tag, $tag, $tag, $wid, $k]);
                if ($c1 = $st->rowCount()) { $mv += $c1; $say[] = t('نُقل %s من العملاء إلى مسار «%s» بوسم «%s».', $c1, (string)($names[$to] ?? $to), $tag); } }
            log_activity('crm.pipes', implode(',', $gone) . ($mv ? ' → ' . $mv : '')); flash('success', t('حُفظت المسارات.') . ($say ? ' ' . implode(' ', $say) : '')); $back('pipes');
        }
        if ($a === 'lost') {
            $ar = $arr('ar'); $en = $arr('en'); $on = $arr('on'); $del = $arr('del'); $na = $txt($_POST['new_ar'] ?? '', 40); $ne = $txt($_POST['new_en'] ?? '', 40); if ($na === '') $na = $ne;
            if (!$ar) throw new CrmException(t('لم تصل البيانات كاملة. أعد تحميل الصفحة ثم حاول.'));
            $sent = $ar; $ar = $new('ar', $ar); $en = $new('en', $en);
            setting_json_edit('crm_lost_' . $wid, function (array $c) use ($wid, $ar, $en, $on, $del, $na, $ne, $txt, $low, $sent, $was) {
                $hide = function (string $k) use ($c, $sent, $on, $was) { $cur = in_array($k, (array)($c['off'] ?? []), true); if (!array_key_exists($k, $sent)) return $cur; $now = !empty($on[$k]); return isset($was['on'][$k]) && !empty($was['on'][$k]) === $now ? $cur : !$now; };
                $o = ['labels' => [], 'custom' => [], 'off' => []]; $use = [];
                $chk = function (string $v) use (&$use, $low) { $k = $low($v); if ($v !== '' && isset($use[$k])) throw new CrmException(t('السبب «%s» مكرر.', $v)); $use[$k] = 1; };
                foreach (crm_lost_defaults() as $k => $v) {
                    $x = (array)($c['labels'][$k] ?? []); $x = ['ar' => array_key_exists($k, $ar) ? $txt($ar[$k], 40) : (string)($x['ar'] ?? ''), 'en' => array_key_exists($k, $en) ? $txt($en[$k], 40) : (string)($x['en'] ?? '')];
                    if (lang() !== 'en' && ($x['ar'] ?? '') === $v) $x['ar'] = ''; if (array_filter($x)) $o['labels'][$k] = $x;
                    if ($k !== 'other' && $hide($k)) $o['off'][] = $k; $chk((string)(($x['ar'] ?? '') ?: $v));
                }
                foreach ((array)($c['custom'] ?? []) as $x) { $k = (string)($x['key'] ?? ''); if ($k === '') continue;
                    if (!empty($del[$k])) { $st = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND lost_reason = ?'); $st->execute([$wid, $k]); if ($n = (int)$st->fetchColumn()) throw new CrmException(t('السبب «%s» مسجّل على %s من العملاء. أخفِه بدلًا من حذفه.', $x['ar'], $n)); continue; }
                    if (array_key_exists($k, $ar)) $x['ar'] = $txt($ar[$k], 40) ?: $x['ar']; if (array_key_exists($k, $en)) $x['en'] = $txt($en[$k], 40); if ($hide($k)) $o['off'][] = $k; $chk((string)$x['ar']); $o['custom'][] = $x; }
                if ($na !== '') { if (count($o['custom']) >= 10) throw new CrmException(t('الحد الأقصى 10 أسباب إضافية.')); $chk($na); $o['custom'][] = ['key' => 'r' . bin2hex(random_bytes(3)), 'ar' => $na, 'en' => $ne]; }
                return $o;
            });
            log_activity('crm.lost', ''); flash('success', t('حُفظت أسباب الخسارة.')); $back('lost');
        }
        if ($a === 'mailtpl') {
            $lg = $txt($_POST['logo'] ?? '', 501); $sig = is_scalar($_POST['sig'] ?? '') ? mb_substr(trim((string)($_POST['sig'] ?? '')), 0, 500) : ''; $cl = $txt($_POST['color'] ?? '', 7);
            // رابط http لا يظهر في أغلب برامج البريد
            if ($lg !== '' && (mb_strlen($lg) > 500 || !preg_match(stripos(base_url(), 'http://') === 0 ? '~^https?://[^\s"\'<>]+$~i' : '~^https://[^\s"\'<>]+$~i', $lg))) throw new CrmException(t('رابط الشعار غير صحيح. اختر الشعار من مكتبة الوسائط، أو استخدم رابطًا يبدأ بـ https.'));
            $in = ['on' => !empty($_POST['on']) ? 1 : 0, 'color' => preg_match('/^#[0-9a-f]{6}$/i', $cl) ? $cl : '#078248', 'logo' => $lg, 'sig' => mb_scrub($sig), 'footer' => $txt($_POST['footer'] ?? '', 300)];
            $fn = ['on' => t('استخدام القالب'), 'color' => t('اللون'), 'logo' => t('رابط الشعار'), 'sig' => t('التوقيع'), 'footer' => t('سطر التذييل (العنوان أو الرقم الضريبي)')];
            setting_json_edit('crm_mail_tpl_' . $wid, function (array $c) use ($in, $was, $nl2, $fn) {
                $c += ['on' => 0, 'color' => '#078248', 'logo' => '', 'sig' => '', 'footer' => '']; $o = $c; $clash = []; $s = function ($v) use ($nl2) { return $nl2($v); };
                foreach ($in as $k => $v) {
                    if (isset($was[$k]) && is_scalar($was[$k])) {
                        if ($s($was[$k]) === $s($v)) continue; // لم يغيّره المستخدم
                        if ($s($c[$k]) !== $s($was[$k]) && $s($c[$k]) !== $s($v)) $clash[] = $fn[$k] . ($k === 'on' ? '' : ': «' . (mb_substr($s($c[$k]), 0, 80) ?: t('فارغ')) . '»');
                    }
                    $o[$k] = $v;
                }
                if ($clash) throw new CrmException(t('لم يُحفظ القالب، فقد عدّله زميل بعد أن فتحت الصفحة. الموجود الآن: %s. ما كتبته باقٍ في خاناته، واحفظ مرة أخرى إن أردت استبداله.', implode(lang() === 'ar' ? '، ' : ', ', $clash)));
                return $o;
            });
            log_activity('crm.mail_tpl', !empty($_POST['on']) ? 'on' : 'off'); flash('success', t('حُفظ قالب البريد.')); $back('mail');
        }
        throw new CrmException(t('طلب غير صحيح.'));
    } catch (CrmException $e) { $keep(); flash('error', $e->getMessage()); }
    catch (Throwable $e) { error_log('crm_settings: ' . $e->getMessage()); $keep(); flash('error', t('تعذّر الحفظ الآن. حاول مرة أخرى.')); }
    $back(['seq_sync' => 'apollo', 'jobtrack' => 'apollo', 'pipes' => 'pipes', 'mailtpl' => 'mail', 'lost' => 'lost'][$a] ?? 'stages');
}

$cnt = $pcnt = [];
if ($mgr) {
    $st = db()->prepare('SELECT stage, COUNT(*) n FROM crm_leads WHERE workspace_id = ? GROUP BY stage'); $st->execute([$wid]); $cnt = array_column($st->fetchAll(), 'n', 'stage');
    $st = db()->prepare('SELECT pipeline, COUNT(*) n FROM crm_leads WHERE workspace_id = ? GROUP BY pipeline'); $st->execute([$wid]); $pcnt = array_column($st->fetchAll(), 'n', 'pipeline');
}
$old = $mgr && is_array($_SESSION['cs_old'] ?? null) ? $_SESSION['cs_old'] : null; unset($_SESSION['cs_old']);
$sc = crm_stage_cfg(); $stages = crm_stages(); $pal = crm_stage_palette(); $colors = crm_stage_colors(); $custKeys = array_column((array)$sc['custom'], 'key');

render(t('إعدادات العملاء'), 'crm_settings', function () use ($wid, $mgr, $stages, $pal, $colors, $cnt, $pcnt, $custKeys, $old) {
    $wasF = function (array $v) { return '<input type="hidden" name="was" value="' . e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT)) . '">'; };
    if (!is_embed()): ?>
  <header class="ui-head"><div><p><?= e(t('مراحل البيع ومساراته، ونتائج سلاسل Apollo، وشكل البريد المرسل إلى عملائك.')) ?></p></div></header>
    <?php endif;
    if (!$mgr): ?>
  <div class="ds-state"><span class="ds-state-ico"><?= ui_icon('users', 'w-6 h-6') ?></span><b class="ds-state-title"><?= e(t('هذه الإعدادات لمدير العملاء')) ?></b><p class="ds-state-text"><?= e(t('اطلب من مالك الشركة أو مدير العملاء تعديلها أو منحك الصلاحية.')) ?></p><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('prospects')) ?>"><?= e(t('فتح العملاء')) ?></a></div></div>
    <?php return; endif;
    $sec = 'card p-5 scroll-mt-24'; $apollo = crm_has_key();
    $cn = ['sky' => t('سماوي'), 'violet' => t('بنفسجي'), 'amber' => t('كهرماني'), 'orange' => t('برتقالي'), 'lime' => t('أخضر فاتح'), 'ink' => t('رمادي'), 'rose' => t('وردي'), 'teal' => t('أخضر مزرق'), 'fuchsia' => t('فوشيا'), 'cyan' => t('أزرق فاتح'), 'emerald' => t('زمردي'), 'indigo' => t('نيلي')];
    $palSel = function (string $name, string $cur, string $of) use ($pal, $cn) { $h = '<select name="' . e($name) . '" aria-label="' . e(t('لون %s', $of)) . '" class="input !mt-0 !py-1 !w-28 text-xs">'; foreach ($pal as $k => $cls) $h .= '<option value="' . e($k) . '"' . ($k === $cur ? ' selected' : '') . '>' . e($cn[$k] ?? $k) . '</option>'; return $h . '</select>'; };
    $curColor = function (string $k) use ($colors, $pal) { $n = array_search($colors[$k] ?? '', $pal, true); return $n === false ? 'teal' : $n; };
    $h2 = function (string $ic, string $t) { return '<h2 class="font-semibold text-ink-900 mb-1 flex items-center gap-1.5">' . ui_icon($ic, 'w-4 h-4 shrink-0') . e($t) . '</h2>'; };
    ?>
  <nav class="ui-tabs" id="cs-nav" aria-label="<?= e(t('أقسام الإعدادات')) ?>"><?php foreach (['stages' => t('المراحل'), 'pipes' => t('مسارات المبيعات'), 'lost' => t('أسباب الخسارة'), 'mail' => t('قالب البريد'), 'trash' => t('المحذوفات')] + ($apollo ? ['apollo' => 'Apollo'] : []) as $k => $v): ?><a href="#<?= $k ?>"><?= e($v) ?></a><?php endforeach; ?></nav>
  <div class="grid xl:grid-cols-2 gap-4" id="cs-grid">
    <section id="stages" class="<?= $sec ?> xl:col-span-2"><?= $h2('sliders', t('المراحل')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('غيّر الأسماء والألوان، وأضف حتى 4 مراحل تظهر قبل «%s». المراحل الأساسية تعتمد عليها التقارير فلا تُحذف.', $stages['won'])) ?></p>
      <?php $all = max(1, array_sum(array_map('intval', array_intersect_key($cnt, $stages)))); ?><div class="st-flow"><?php $i = 0; foreach ($stages as $k => $v): $n = (int)($cnt[$k] ?? 0); ?><div class="st-step"><span class="st-dot <?= e($colors[$k]) ?>"><?= ++$i ?></span><b dir="auto"><?= e($v) ?></b><em><?= number_format($n) ?></em><i style="--w:<?= (int)round(100 * $n / $all) ?>%"></i></div><?php endforeach; ?></div>
      <form method="post" class="space-y-1.5 st-form" data-no-ajax data-confirm="<?= e(t('ستُحذف المراحل المحددة نهائيًا. هل تريد المتابعة؟')) ?>" data-confirm-danger data-confirm-if="[name^=del]:checked"><?= csrf_field() ?><input type="hidden" name="action" value="stages">
        <?php $stAr = crm_stages('ar'); $stEn = crm_stages('en'); $stDefEn = crm_stage_defaults('en'); $w = ['label' => [], 'label_en' => [], 'color' => []]; foreach ($stages as $k => $v) { $w['label'][$k] = $stAr[$k] ?? $v; $w['label_en'][$k] = $stEn[$k] ?? ''; $w['color'][$k] = $curColor($k); } echo $wasF($w); ?>
        <div class="st-langh flex items-center gap-2 text-[11px] text-ink-500 font-medium"><span class="w-24 shrink-0"></span><span class="flex-1"><?= e(t('الاسم بالعربية')) ?></span><span class="flex-1" dir="ltr" style="text-align:start"><?= e(t('الاسم بالإنجليزية')) ?></span><span class="w-[150px]"></span></div>
        <?php foreach ($stages as $k => $v): $isC = in_array($k, $custKeys, true); $n = (int)($cnt[$k] ?? 0); ?>
          <div class="st-row flex items-center gap-2 text-sm"><span class="st-pill w-24 shrink-0 text-center text-[11px] px-2 py-0.5 rounded-full <?= e($colors[$k]) ?>"><?= e($v) ?></span>
            <label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="label[<?= e($k) ?>]" value="<?= e($stAr[$k] ?? $v) ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" lang="ar" aria-label="<?= e(t('الاسم العربي لمرحلة %s', $v)) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="label_en[<?= e($k) ?>]" value="<?= e($stEn[$k] ?? '') ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" lang="en" aria-label="<?= e(t('الاسم الإنجليزي لمرحلة %s', $v)) ?>" placeholder="<?= e($stDefEn[$k] ?? 'English name') ?>"></label><?= $palSel('color[' . $k . ']', $curColor($k), $v) ?>
            <span class="st-cnt w-10 text-[11px] text-ink-500 text-center" title="<?= e(t('عدد العملاء')) ?>"><b><?= number_format($n) ?></b></span>
            <?php if ($isC): ?><label class="text-[11px] text-red-600 flex items-center gap-1"<?= $n ? ' title="' . e(t('انقل عملاء هذه المرحلة قبل حذفها')) . '"' : '' ?>><input type="checkbox" name="del[<?= e($k) ?>]" value="1" aria-label="<?= e(t('حذف مرحلة %s', $v)) ?>"<?= $n ? ' disabled' : '' ?>><?= e(t('حذف')) ?></label><?php else: ?><span class="w-6"></span><?php endif; ?></div>
        <?php endforeach; ?>
        <?php if (count($custKeys) < 4): ?><div class="flex items-center gap-2 pt-2 border-t border-ink-100"><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="new_label" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" aria-label="<?= e(t('اسم مرحلة جديدة بالعربية')) ?>" placeholder="<?= e(t('مرحلة جديدة، مثل: تفاوض')) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="new_label_en" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" aria-label="<?= e(t('اسم مرحلة جديدة بالإنجليزية')) ?>" placeholder="Negotiation"></label><?= $palSel('new_color', 'teal', t('المرحلة الجديدة')) ?></div><?php endif; ?>
        <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ المراحل')) ?></button></form>
      <p class="text-[11px] text-ink-500 mt-2"><?= e(t('احتمال الإغلاق لكل مرحلة يُضبط من «المصادر والإعدادات»، قسم «سرعة الرد والتوزيع»، ويظهر أثره في تقارير المبيعات.')) ?></p></section>

    <section id="pipes" class="<?= $sec ?> xl:col-span-2"><?= $h2('route', t('مسارات المبيعات')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('افصل المبيعات عن التوظيف أو الشراكات. لكل مسار قائمته ولوحته في صفحة العملاء، ويمكنك نقل العميل من ملفه.')) ?></p>
      <form method="post" class="space-y-1.5 st-form" data-no-ajax data-confirm="<?= e(t('ستُحذف المسارات المحددة، وينتقل عملاؤها إلى مسار المبيعات. هل تريد المتابعة؟')) ?>" data-confirm-danger data-confirm-if="[name^=pdel]:checked"><?= csrf_field() ?><input type="hidden" name="action" value="pipes">
        <?php $plAr = crm_pipelines('ar'); $plRaw = []; foreach ((json_decode((string)setting('crm_pipes_' . $wid, ''), true) ?: []) as $x) if (!empty($x['key'])) $plRaw[$x['key']] = (string)($x['label_en'] ?? ''); $w = ['pl' => $plAr, 'pl_en' => []]; foreach ($plAr as $k => $v) $w['pl_en'][$k] = $plRaw[$k] ?? ''; echo $wasF($w); ?>
        <div class="st-langh flex items-center gap-2 text-[11px] text-ink-500 font-medium"><span class="flex-1"><?= e(t('الاسم بالعربية')) ?></span><span class="flex-1" dir="ltr" style="text-align:start"><?= e(t('الاسم بالإنجليزية')) ?></span><span class="w-[110px]"></span></div>
        <?php foreach ($plAr as $k => $v): ?><div class="pl-row flex items-center gap-2 text-sm"><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="pl[<?= e($k) ?>]" value="<?= e($v) ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" aria-label="<?= e(t('الاسم العربي لمسار %s', $v)) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="pl_en[<?= e($k) ?>]" value="<?= e($plRaw[$k] ?? '') ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" aria-label="<?= e(t('الاسم الإنجليزي لمسار %s', $v)) ?>" placeholder="<?= e($k === 'sales' ? 'Sales' : 'English name') ?>"></label><span class="text-[11px] text-ink-500 w-16 text-center" title="<?= e(t('عدد العملاء')) ?>"><?= number_format((int)($pcnt[$k] ?? 0)) ?></span>
          <?php if ($k !== 'sales'): ?><select name="pto[<?= e($k) ?>]" class="input !mt-0 !py-1 !w-36 text-xs" hidden aria-label="<?= e(t('أين ينتقل عملاء %s؟', $v)) ?>"><?php foreach (crm_pipelines() as $k2 => $v2) if ($k2 !== $k): ?><option value="<?= e($k2) ?>"><?= e(t('إلى: %s', $v2)) ?></option><?php endif; ?></select><label class="text-[11px] text-red-600 flex items-center gap-1" title="<?= e(t('ينتقل عملاؤه إلى مسار تختاره')) ?>"><input type="checkbox" name="pdel[<?= e($k) ?>]" value="1" data-n="<?= (int)($pcnt[$k] ?? 0) ?>" data-pn="<?= e(crm_pipelines()[$k] ?? $v) ?>" aria-label="<?= e(t('حذف مسار %s', $v)) ?>"><?= e(t('حذف')) ?></label><?php else: ?><span class="w-6"></span><?php endif; ?></div><?php endforeach; ?>
        <?php if (count($plAr) < 8): ?><div class="sl-newp flex items-center gap-2"><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="new_pipe" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" aria-label="<?= e(t('اسم مسار جديد بالعربية')) ?>" placeholder="<?= e(t('مسار جديد، مثل: توظيف')) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="new_pipe_en" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" aria-label="<?= e(t('اسم مسار جديد بالإنجليزية')) ?>" placeholder="Hiring"></label></div><?php endif; ?>
        <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ المسارات')) ?></button></form></section>

    <?php $lc = json_decode((string)setting('crm_lost_' . $wid, ''), true) ?: []; $lCus = array_column((array)($lc['custom'] ?? []), null, 'key'); $lOff = (array)($lc['off'] ?? []); ?>
    <section id="lost" class="<?= $sec ?> xl:col-span-2"><?= $h2('list', t('أسباب الخسارة')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('تظهر عند نقل العميل إلى «%s»، وفي تقارير المبيعات. إخفاء السبب لا يغيّر ما سُجّل سابقًا.', $stages['lost'])) ?></p>
      <form method="post" class="ls-form" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="lost">
        <?php $w = ['ar' => [], 'en' => [], 'on' => []]; foreach (crm_lost_reasons(true) as $k => $v) { $x = $lCus[$k] ?? ($lc['labels'][$k] ?? []); $w['ar'][$k] = (string)($x['ar'] ?? '') ?: (lang() === 'en' ? '' : $v); $w['en'][$k] = (string)($x['en'] ?? ''); if ($k !== 'other') $w['on'][$k] = in_array($k, $lOff, true) ? 0 : 1; } echo $wasF($w); ?>
        <?php foreach (crm_lost_reasons(true) as $k => $v): $x = $lCus[$k] ?? ($lc['labels'][$k] ?? []); $isC = isset($lCus[$k]); ?>
        <div class="ls-row"><label class="ls-on"><input type="checkbox" name="on[<?= e($k) ?>]" value="1" <?= in_array($k, $lOff, true) ? '' : 'checked' ?><?= $k === 'other' ? ' disabled' : '' ?>><span><?= e(t('ظاهر')) ?></span></label>
          <?php ob_start(); ?><input name="ar[<?= e($k) ?>]" class="input !mt-0 !py-1 text-sm" dir="rtl" lang="ar" maxlength="40" value="<?= e((string)($x['ar'] ?? '') ?: (lang() === 'en' ? '' : $v)) ?>" placeholder="<?= e(lang() === 'en' ? t('الاسم بالعربية') : $v) ?>" aria-label="<?= e(t('السبب بالعربية: %s', $v)) ?>"><?php $iAr = ob_get_clean(); ob_start(); ?><input name="en[<?= e($k) ?>]" class="input !mt-0 !py-1 text-sm" dir="ltr" lang="en" maxlength="40" value="<?= e((string)($x['en'] ?? '')) ?>" placeholder="<?= e(lang() === 'en' ? $v : t('الاسم بالإنجليزية')) ?>" aria-label="<?= e(t('السبب بالإنجليزية: %s', $v)) ?>"><?php $iEn = ob_get_clean(); echo lang() === 'en' ? $iEn : $iAr; ?>
          <details class="ls-tr"><summary><?= e(t('ترجمة')) ?></summary><?= lang() === 'en' ? $iAr : $iEn ?></details>
          <?php if ($isC): ?><label class="ls-del"><input type="checkbox" name="del[<?= e($k) ?>]" value="1"><?= e(t('حذف')) ?></label><?php else: ?><span></span><?php endif; ?></div>
        <?php endforeach; ?>
        <?php if (count($lCus) < 10): ?><div class="ls-row ls-new"><span class="ls-on"><?= e(t('سبب جديد')) ?></span><input name="new_ar" class="input !mt-0 !py-1 text-sm" dir="rtl" maxlength="40" placeholder="<?= e(t('الاسم بالعربية')) ?>" aria-label="<?= e(t('سبب جديد بالعربية')) ?>"><input name="new_en" class="input !mt-0 !py-1 text-sm" dir="ltr" maxlength="40" placeholder="<?= e(t('الاسم بالإنجليزية')) ?>" aria-label="<?= e(t('سبب جديد بالإنجليزية')) ?>"><span></span></div><?php endif; ?>
        <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ الأسباب')) ?></button></form></section>

    <?php $mt = crm_mail_tpl(); $demo = t("أهلًا أحمد،\nهذا مثال لشكل البريد الذي يصل إلى عملائك."); ?>
    <section id="mail" class="<?= $sec ?> xl:col-span-2"><?= $h2('mail', t('قالب البريد')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('شكل موحد لكل البريد المرسل إلى العملاء: شعار ولون وتوقيع. في كل رسالة رابط لإلغاء الاشتراك، ومن يلغي اشتراكه لا يصله بريد بعد ذلك.')) ?></p>
      <div class="grid lg:grid-cols-2 gap-4 mt-wrap"><form method="post" class="space-y-2 text-sm mt-pro" id="mt-form" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="mailtpl"><?= $wasF(array_intersect_key($mt, ['on' => 1, 'color' => 1, 'logo' => 1, 'sig' => 1, 'footer' => 1])) ?>
        <label class="mt-on flex items-center gap-2"><input type="checkbox" name="on" value="1" <?= $mt['on'] ? 'checked' : '' ?>> <b><?= e(t('استخدام القالب')) ?></b></label>
        <fieldset class="mt-grp"><legend><?= e(t('هوية العلامة')) ?></legend><div class="grid grid-cols-[1fr_90px] gap-2"><label class="text-xs text-ink-600"><?= e(t('رابط الشعار')) ?><input name="logo" value="<?= e($mt['logo']) ?>" maxlength="500" class="input text-sm" dir="ltr" placeholder="https://"></label><label class="text-xs text-ink-600"><?= e(t('اللون')) ?><input type="color" name="color" value="<?= e($mt['color']) ?>" class="input !h-10 !p-1"></label></div>
        </fieldset><fieldset class="mt-grp"><legend><?= e(t('التوقيع والتذييل')) ?></legend><label class="block text-xs text-ink-600"><?= e(t('التوقيع')) ?><textarea name="sig" data-ai="auto_msg,improve" rows="3" maxlength="500" class="input text-sm" dir="auto"><?= e($mt['sig']) ?></textarea></label>
        <label class="block text-xs text-ink-600"><?= e(t('سطر التذييل (العنوان أو الرقم الضريبي)')) ?><input name="footer" value="<?= e($mt['footer']) ?>" maxlength="300" class="input text-sm" dir="auto"></label>
        </fieldset><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ القالب')) ?></button></form>
        <div class="mt-side"><div class="mt-pvbar"><b><?= e(t('معاينة')) ?></b><span class="mt-dev" role="group" aria-label="<?= e(t('حجم المعاينة')) ?>"><button type="button" class="on" data-dev="d" aria-pressed="true"><?= e(t('حاسوب')) ?></button><button type="button" data-dev="m" aria-pressed="false"><?= e(t('جوال')) ?></button></span></div>
        <div class="mt-client"><div class="mt-mhead"><span class="mt-av" aria-hidden="true"><?= e(mb_substr((string)(ws('name') ?? 'A'), 0, 1)) ?></span><div><b><?= e((string)(ws('name') ?? '')) ?></b><small><?= e(t('إلى: أحمد')) ?></small></div><em><?= e(t('الآن')) ?></em></div><div class="mt-subj"><?= e(t('عرضنا الخاص لك')) ?></div><div id="mt-pv" class="rounded-xl border border-ink-200 overflow-hidden"><?= crm_mail_wrap(nl2br(e($demo)), '#') ?></div></div></div></div></section>

    <?php $tq = db()->prepare('SELECT x.id, x.name, x.created_at, x.data LIKE \'%"merge":{%\' AS mg, u.name AS who FROM crm_trash x LEFT JOIN users u ON u.id = x.deleted_by WHERE x.workspace_id = ? AND x.created_at >= ? ORDER BY x.id DESC LIMIT 100'); $tq->execute([$wid, date('Y-m-d H:i:s', time() - 30 * 86400)]); $tr = $tq->fetchAll(); ?>
    <section id="trash" class="<?= $sec ?> xl:col-span-2"><?= $h2('trash', t('المحذوفات')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('العملاء المحذوفون والمدموجون خلال آخر 30 يومًا. استرجاع المدموج يفكّ الدمج ويعيد إليه ما كان له.')) ?></p>
      <?php if (!$tr): ?><p class="text-sm text-ink-500"><?= e(t('لا يوجد عملاء محذوفون.')) ?></p><?php else: ?>
      <ul class="cs-trash" data-api="<?= e(url('crm_leads')) ?>" data-csrf="<?= e(csrf_token()) ?>"><?php foreach ($tr as $x): ?><li><span class="min-w-0"><b dir="auto"><?= e((string)$x['name'] ?: t('بدون اسم')) ?></b><small><?= e(((int)$x['mg'] ? t('مدموج') : t('محذوف')) . ' · ' . act_ago((string)$x['created_at']) . ($x['who'] ? ' · ' . $x['who'] : '')) ?></small></span><button type="button" class="btn-ghost !py-1.5 !text-xs" data-back="<?= (int)$x['id'] ?>"><?= e((int)$x['mg'] ? t('التراجع عن الدمج') : t('استرجاع')) ?></button></li><?php endforeach; ?></ul>
      <?php endif; ?></section>

    <?php if ($apollo): $ls = json_decode((string)setting('crm_seqsync_last_' . $wid, ''), true) ?: []; ?>
    <section id="apollo" class="<?= $sec ?> xl:col-span-2">
      <div class="flex flex-wrap items-start gap-3">
        <div class="flex-1 min-w-[16rem]"><?= $h2('mail', t('نتائج سلاسل Apollo')) ?>
          <p class="text-xs text-ink-500"><?= e(t('كل ساعة نسحب نتائج بريد السلاسل إلى ملفات العملاء: الردود، والفتح، والنقر، والارتداد، وطلبات إلغاء الاشتراك. من يرد ويطلب اجتماعًا يصل إشعاره إلى مسؤوله فورًا، وتُحدَّد متابعته الآن. لا يستهلك ذلك أي رصيد.')) ?></p>
          <p class="text-xs mt-2 <?= !empty($ls['error']) ? 'text-red-600' : 'text-ink-600' ?>"><?= empty($ls['at']) ? e(t('لم تتم أي مزامنة بعد.')) : e(t('آخر مزامنة: %s · %s حدثًا · %s ردًا', fmt_date(gmdate('Y-m-d\TH:i:s\Z', (int)$ls['at']), 'd/m h:i A'), (int)($ls['events'] ?? 0), (int)($ls['replies'] ?? 0)) . (!empty($ls['error']) ? ' · ' . $ls['error'] : '')) ?></p></div>
        <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="seq_sync"><button class="btn-ghost" data-plain><?= e(t('مزامنة الآن')) ?></button></form>
      </div>
      <div class="mt-4 pt-4 border-t border-ink-100">
        <h3 class="font-semibold text-ink-900 mb-1 flex items-center gap-1.5"><?= ui_icon('route', 'w-4 h-4') ?><?= e(t('تتبّع تغيّر الوظائف')) ?></h3>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('نفحص يوميًا العملاء الذين أضفتهم من Apollo. إذا غيّر أحدهم شركته أو منصبه نحدّث بياناته، ونسجّل ذلك في ملفه، وننبّه مسؤوله.')) ?>
          <span class="text-amber-800 font-medium"><?= e(t('كل فحص يستهلك رصيدًا واحدًا من Apollo، فحدد سقفًا يوميًا.')) ?></span></p>
        <?php $jcOn = crm_jobtrack_on(); $jcDay = (string)setting('crm_jobtrack_day_' . $wid, ''); ?>
        <form method="post" class="flex flex-wrap items-end gap-3" data-no-ajax<?= $jcOn ? '' : ' data-confirm="' . e(t('سيبدأ الفحص اليومي ويستهلك رصيد Apollo حتى السقف الذي حددته. هل تريد التفعيل؟')) . '" data-confirm-if="[name=on]:checked"' ?>><?= csrf_field() ?><input type="hidden" name="action" value="jobtrack">
          <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="on" value="1" <?= $jcOn ? 'checked' : '' ?>><?= e(t('تفعيل التتبّع')) ?></label>
          <label class="text-xs text-ink-600"><?= e(t('أقصى عدد فحوص في اليوم')) ?><input type="number" name="cap" min="1" max="100" required value="<?= crm_jobtrack_cap() ?>" class="input !mt-1 !py-1 !w-24 text-sm"></label>
          <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ التتبّع')) ?></button>
          <?php if ($jcOn): ?><span class="text-[11px] text-ink-500"><?= $jcDay === gmdate('Y-m-d') ? e(t('اكتمل فحص اليوم.')) : e(t('سيبدأ الفحص مع التشغيل اليومي القادم.')) ?></span><?php endif; ?>
        </form>
      </div>
    </section>
    <?php endif; ?>
  </div>
  <script>window.CSET = <?= json_encode(['old' => $old, 'pal' => $pal, 'cn' => $cn, 'ws' => (string)(ws('name') ?? ''), 'brand' => ['#078248', '#147A4D', '#1d4ed8', '#7c3aed', '#be123c', '#c2410c', '#081510'],
    'T' => ['del' => t('حذف'), 'main' => t('الأساسي'), 'colr' => t('اللون %s'), 'mailBody' => $demo, 'unsub' => t('إلغاء الاشتراك في الرسائل'), 'cta' => t('احجز موعدًا'), 'logoUp' => t('اختيار الشعار من المكتبة'), 'logoCh' => t('تغيير الشعار'), 'logoRm' => t('إزالة الشعار'), 'leave' => t('لديك تعديلات غير محفوظة في هذه الصفحة.'), 'err' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'back' => t('تم الاسترجاع.'), 'pdel' => t('سيُحذف مسار «%s»، وينتقل %n من عملائه إلى مسار «%t» بوسم «%s».'), 'pdel0' => t('سيُحذف مسار «%s»، ولا عملاء فيه.'), 'go' => t('هل تريد المتابعة؟')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
  <script src="assets/crm-set-ux.js?v=<?= asset_v('assets/crm-set-ux.js') ?>"></script>
<?php });
