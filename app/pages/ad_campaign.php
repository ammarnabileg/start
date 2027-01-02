<?php
/** تفاصيل حملة: المجموعات والإعلانات، رسم يومي، تعديل الميزانية، إيقاف/تشغيل */
$err = null;
$z = zernio_or_null($err);
$cid = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$pf = is_string($_GET['pf'] ?? null) ? $_GET['pf'] : '';
$ret = is_string($_GET['ret'] ?? null) ? $_GET['ret'] : '';
$retOk = (bool)preg_match('~^(/?index\.php)?\?p=(ads|ad_builder)(&[^\s/\\\\]*)?$~', $ret); // قائمة الحملات بمرشحاتها فقط، لا أي رابط آخر
if ($pf !== '' && !in_array($pf, ads_campaign_platforms(), true)) $pf = '';
$range = (string)($_GET['r'] ?? '30');
if (!ads_range_ok($range)) $range = '30';
$back = url('ad_campaign', array_filter(['id' => $cid, 'pf' => $pf, 'r' => $range, 'ret' => $retOk ? $ret : null]));

if ($cid === '') {
    redirect(url('ad_builder'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$z && getenv('UI_FIXTURES')) { header('Content-Type: application/json'); echo '{"ok":true,"msg":"fixture"}'; exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ajax = !empty($_POST['ajax']); $out = ['ok' => false, 'msg' => t('طلب غير صحيح.')];
    $say = function (bool $ok, string $m, array $more = []) use (&$out, $ajax) { $out = ['ok' => $ok, 'msg' => $m] + $more; if (!$ajax) flash($ok ? 'success' : 'error', $m); };
    $action = (string)($_POST['action'] ?? '');
    $toS = in_array($_POST['to'] ?? '', ['active', 'paused'], true) ? $_POST['to'] : '';
    $kid = $_SESSION['ads_kids_' . (int)ws('id')][$cid] ?? ['s' => [], 'a' => []]; // مجموعات الحملة وإعلاناتها كما عُرضت لهذا العضو
    try {
        $k = null; $sid = (string)($_POST['adset_id'] ?? ''); $aid = (string)($_POST['ad_id'] ?? '');
        if (!$z) {
            $say(false, $err ?: t('خدمة الربط غير متاحة الآن.'));
        } elseif ($action === 'team') { // داخلي لا يصل إلى المنصة، فلا يتطلب صلاحية الإنفاق (إلا تعيين المسؤول)
            if (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            else { $tm = adt_do($z, $k, $cid, $_POST); $say(true, $tm, ['team' => adt_data($cid)]); }
        } elseif ($action === 'breakdown') { // قراءة فقط
            $dim = is_string($_POST['dim'] ?? null) ? $_POST['dim'] : '';
            if (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            elseif (!isset((adb_dims((string)$k['p']) + add_dims((string)$k['p']))[$dim])) $say(false, t('لا تتيح هذه المنصة هذا التقسيم.'));
            else { session_write_close(); [$bf, $bt] = ads_date_range($range); try { $say(true, '', ['bd' => $dim === '_hour' ? add_hours($z, $cid, $k, $bf, $bt) : ($dim === '_video' ? add_video($z, $cid, $k, $bf, $bt) : adb_rows($z, $cid, (string)$k['p'], $bf, $bt, $dim))]); } catch (Exception $e) { $say(false, ads_err($e), ['fixed' => $e->getCode() === 1 && !$e instanceof ZernioException]); } }
        } elseif ($action === 'ad_fix') { // اقتراح نص: لا يصل شيء إلى المنصة
            if (!can('ads.spend')) $say(false, t('إنشاء الحملات يتطلب صلاحية إدارة الإنفاق الإعلاني.'));
            elseif (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            elseif (!isset($kid['a'][$aid])) $say(false, t('هذا الإعلان ليس ضمن الحملة المعروضة. حدّث الصفحة.'));
            elseif (!ai_lock('adfix', (int)ws('id'), 1)) $say(false, t('يُكتب نص آخر الآن. انتظر لحظات.'));
            else { [$rf, $rt] = ads_date_range($range); $fa = null; foreach ((array)(ads_campaign_tree($z, $cid, $rf, $rt, $pf ?: null)['adSets'] ?? []) as $x) foreach ((array)($x['ads'] ?? []) as $xa) if ((string)($xa['_id'] ?? '') === $aid) $fa = $xa;
                session_write_close(); if (!$fa) $say(false, t('لم نجد هذا الإعلان على المنصة الآن. حدّث الصفحة.')); else $say(true, '', ['fix' => add_fix($fa, (string)$k['p'])]); }
        } elseif ($action === 'sched_get' || $action === 'sched_put') {
            if (!can('ads.spend')) $say(false, t('تعديل مواعيد الظهور يتطلب صلاحية إدارة الإنفاق الإعلاني.'));
            elseif (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            elseif ($k['p'] !== 'google') $say(false, t('لا تتيح هذه المنصة تعديل مواعيد الظهور من هنا.'));
            elseif ($action === 'sched_get') { session_write_close(); $say(true, '', ['sched' => add_sched_get($z, $cid)]); }
            else { session_write_close(); $sw = add_sched_put($z, $cid, is_string($_POST['sched'] ?? null) ? $_POST['sched'] : ''); log_activity('ads.campaign_schedule', ($k['n'] ?: $cid) . ' (' . $cid . '): ' . $sw); $say(true, t('حُفظت مواعيد الظهور.')); }
        } elseif ($action === 'tree') { // قراءة فقط: هيكل الحملة لقائمة الحملات
            if (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            else { session_write_close(); [$tf, $tt] = ads_date_range($range); $dt = is_string($_POST['detail'] ?? null) && preg_match('~^/?(index\.php)?\?p=ad_campaign&~', $_POST['detail']) ? $_POST['detail'] : $back;
                try { $tr = ads_campaign_tree($z, $cid, $tf, $tt, $pf ?: null); if ($tr) $say(true, '', ['html' => adtree_html($tr, $dt)]); else $say(false, t('لم ترسل المنصة تفاصيل هذه الحملة الآن. حاول بعد قليل.')); } catch (Exception $e) { $say(false, ads_err($e)); } }
        } elseif ($action === 'state') { // قراءة فقط: الحالة والميزانية على المنصة الآن، بعد طلب لم يصل تأكيده
            if (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            else {
                [$rf, $rt] = ads_date_range('7'); $lc = sess_free(function () use ($z, $cid, $pf, $rf, $rt) { return ads_fresh($z, function () use ($z, $cid, $pf, $rf, $rt) { return ads_campaign_tree($z, $cid, $rf, $rt, $pf ?: null); }); });
                if (!$lc) $say(false, t('لم ترسل المنصة تفاصيل هذه الحملة الآن. حاول بعد قليل.'));
                else {
                    ads_remember([$lc + ['platformCampaignId' => $cid]]); $st = ['status' => (string)($lc['status'] ?? ''), 'budget' => $lc['campaignBudget'] ?? null, 'sets' => [], 'ads' => []]; $kk = 'ads_kids_' . (int)ws('id');
                    foreach ((array)($lc['adSets'] ?? []) as $x) {
                        $xid = (string)($x['platformAdSetId'] ?? ''); $xb = $x['adSetBudget'] ?? $x['budget'] ?? null; if ($xid === '') continue; $st['sets'][$xid] = ['status' => (string)($x['status'] ?? ''), 'budget' => $xb];
                        if ($xb && isset($_SESSION[$kk][$cid]['s'][$xid])) $_SESSION[$kk][$cid]['s'][$xid] = ['b' => (float)($xb['amount'] ?? 0), 'bt' => (string)($xb['type'] ?? 'daily')] + $_SESSION[$kk][$cid]['s'][$xid];
                        foreach ((array)($x['ads'] ?? []) as $xa) if (!empty($xa['_id'])) $st['ads'][(string)$xa['_id']] = (string)($xa['status'] ?? '');
                    }
                    $say(true, '', ['state' => $st]);
                }
            }
        } elseif ($action === 'ad_comments') { // قراءة فقط
            if (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            elseif (!isset($kid['a'][$aid])) $say(false, t('هذا الإعلان ليس ضمن الحملة المعروضة. حدّث الصفحة.'));
            elseif (!adm_comments_ok((string)$k['p'])) $say(false, t('قراءة التعليقات غير متاحة لك هنا.'));
            else { session_write_close(); try { $say(true, '', ['cm' => adm_comments($z, $aid, (string)$k['p'], is_string($_POST['side'] ?? null) ? $_POST['side'] : '', is_string($_POST['cursor'] ?? null) ? mb_substr($_POST['cursor'], 0, 4000) : '')]); } catch (Exception $e) { $say(false, ads_err($e)); } }
        } elseif ($action === 'ad_reuse') { // مسودة محلية: لا يصل شيء إلى المنصة
            if (!can('ads.spend')) $say(false, t('إنشاء الحملات يتطلب صلاحية إدارة الإنفاق الإعلاني.'));
            elseif (!($k = ads_known($z, $cid, $pf))) $say(false, t('هذه الحملة غير متاحة لك.'));
            elseif (!isset($kid['a'][$aid])) $say(false, t('هذا الإعلان ليس ضمن الحملة المعروضة. حدّث الصفحة.'));
            elseif (!ai_lock('adreuse', (int)ws('id'), 1)) $say(false, t('تُجهَّز مسودة أخرى الآن. انتظر لحظات.'));
            else { [$rf, $rt] = ads_date_range($range); $src = ads_campaign_tree($z, $cid, $rf, $rt, $pf ?: null); $ad1 = null; foreach ((array)($src['adSets'] ?? []) as $x) foreach ((array)($x['ads'] ?? []) as $xa) if ((string)($xa['_id'] ?? '') === $aid) $ad1 = $xa;
                if (!$ad1) $say(false, t('لم نجد هذا الإعلان على المنصة الآن. حدّث الصفحة.')); else { @set_time_limit(180); ads_usable_accounts($z, ads_connections($z)); session_write_close(); [$nid, $nm] = adm_reuse($z, $src, $ad1); @session_start(); flash('success', $nm); $say(true, $nm, ['url' => url('ad_builder', ['id' => $nid])]); } }
        } elseif (!in_array($action, ['campaign_status', 'adset_status', 'ad_status', 'budget', 'copy'], true) || (!in_array($action, ['budget', 'copy'], true) && $toS === '')) {
            $say(false, t('طلب غير صحيح.'));
        } elseif (!can('ads.spend')) { // الإيقاف أيضًا يغيّر الحملة
            $say(false, t('تشغيل الحملات وإيقافها وتعديل ميزانيتها يتطلب صلاحية إدارة الإنفاق الإعلاني.'));
        } elseif (($action === 'budget' || $toS === 'active') && empty($_POST['confirm_spend'])) {
            $say(false, t('أكّد موافقتك على الإنفاق أولًا.'));
        } elseif (!($k = ads_known($z, $cid, $pf))) {
            $say(false, t('هذه الحملة غير متاحة لك.'));
        } elseif (($action === 'adset_status' || ($action === 'budget' && $sid !== '')) && !isset($kid['s'][$sid])) {
            $say(false, t('هذه المجموعة ليست ضمن الحملة المعروضة. حدّث الصفحة.')); // معرّف فارغ كان يُطبَّق على الحملة كلها
        } elseif ($action === 'ad_status' && !isset($kid['a'][$aid])) {
            $say(false, t('هذا الإعلان ليس ضمن الحملة المعروضة. حدّث الصفحة.'));
        } elseif ($toS === 'active' && $action !== 'budget' && $action !== 'copy' && ($ab = ada_block_run((int)ws('id'), $cid)) !== '') {
            $say(false, $ab);
        } elseif ($action === 'copy') {
            if (!ads_can_copy((string)$k['p'])) throw new RuntimeException(t('لا تتيح هذه المنصة نسخ الحملات من هنا.'));
            $ck = 'ads_copy_' . (int)ws('id') . '_' . substr(md5($k['p'] . $cid), 0, 16); $msgU = t('لم يصلنا تأكيد من المنصة، وقد تكون النسخة أُنشئت. راجع قائمة الحملات بعد دقائق قبل أن تنسخ مرة أخرى.');
            if (!ai_lock('adcopy', (int)ws('id'), 1)) throw new RuntimeException(t('نسخ آخر قيد التنفيذ الآن. انتظر حتى يكتمل.'));
            if ((int)(db()->query("SELECT value FROM settings WHERE name = " . db()->quote($ck))->fetchColumn() ?: 0) > time() - 600) throw new RuntimeException(t('نُسخت هذه الحملة قبل دقائق. راجع قائمة الحملات، ويمكنك نسخها مرة أخرى بعد عشر دقائق.'));
            // محاولة سابقة بلا رد: نعيدها بمفتاحها نفسه خلال يوم، فلا تُنشأ نسخة ثانية
            $ik = (string)(db()->query("SELECT value FROM settings WHERE name = " . db()->quote($ck . '_k'))->fetchColumn() ?: ''); [$ikT, $ikV, $sfx] = array_pad(explode('|', $ik, 3), 3, '');
            if ($ikV === '' || (int)$ikT < time() - 72000) { $ikV = 'copy-' . bin2hex(random_bytes(12)); $sfx = ' - ' . t('نسخة'); save_setting($ck . '_k', time() . '|' . $ikV . '|' . $sfx); } // اللاحقة تُحفظ مع المفتاح: جسم مختلف بلغة عضو آخر يرفضه المزود
            save_setting($ck, (string)time()); @set_time_limit(180); @ignore_user_abort(true); session_write_close(); // النسخ قد يستغرق دقائق، فلا نحجز بقية صفحات العضو
           
            try { $nid = ads_copy_campaign($z, $cid, (string)$k['p'], $sfx, $ikV); }
            catch (ZernioException $ex) { if (ads_unknown($ex) || (int)($ex->status ?? 0) === 409) { // 409: الطلب الأول ما زال قيد التنفيذ
                log_activity('ads.campaign_copy_unknown', ($k['n'] ?: $cid) . ' (' . $cid . ')'); throw new RuntimeException($msgU); } save_setting($ck, '0'); save_setting($ck . '_k', ''); throw $ex; }
            save_setting($ck . '_k', '');
            log_activity('ads.campaign_copy', ($k['n'] ?: $cid) . ' (' . $cid . ')' . ($nid !== '' ? ' (' . $nid . ')' : ''));
            $say(true, t('أُنشئت نسخة متوقفة لا تنفق شيئًا. تظهر في قائمة الحملات خلال دقائق، فراجعها ثم شغّلها.'));
        } elseif ($action === 'campaign_status') {
            $r = sess_free(function () use ($z, $cid, $k, $toS) { return ads_set_campaign_status($z, $cid, $k['p'], $toS); }); // طلب المنصة لا يحجز بقية صفحات العضو
            log_activity('ads.campaign_' . $toS, ($k['n'] ?: $cid) . ' (' . $cid . ')');
            $say(true, !empty($r['skipped']) ? t('الحملة في هذه الحالة أصلًا.') : ($toS === 'active' ? t('تم تشغيل الحملة.') : t('تم إيقاف الحملة.')));
        } elseif ($action === 'adset_status') {
            $r = sess_free(function () use ($z, $sid, $k, $toS) { return ads_set_adset_status($z, $sid, $k['p'], $toS); });
            log_activity('ads.adset_' . $toS, $k['n'] . ' / ' . $kid['s'][$sid]['n'] . ' (' . $sid . ')');
            $say(true, !empty($r['skipped']) ? t('المجموعة في هذه الحالة أصلًا.') : ($toS === 'active' ? t('تم تشغيل المجموعة.') : t('تم إيقاف المجموعة.')));
        } elseif ($action === 'ad_status') {
            $r = sess_free(function () use ($z, $aid, $toS) { return ads_set_ad_status($z, $aid, $toS); });
            log_activity('ads.ad_' . $toS, $k['n'] . ' / ' . $kid['a'][$aid] . ' (' . $aid . ')');
            $say(true, !empty($r['skipped']) ? t('الإعلان في هذه الحالة أصلًا.') : ($toS === 'active' ? t('تم تشغيل الإعلان.') : t('تم إيقاف الإعلان.')));
        } else {
            $type = ($_POST['type'] ?? '') === 'lifetime' ? 'lifetime' : 'daily'; $why = null; $amount = ads_amount($_POST['amount'] ?? '', $k['c'], $why, ads_budget_min((string)$k['p'], (string)$k['c']));
            // تعديلان في اللحظة نفسها (أو نقل ميزانية): الثاني ينتظر الأول ثم يقارن بنتيجته. القفل يُفك مع نهاية الطلب
            if (!sess_free(function () { return ai_lock('adtransfer', (int)ws('id'), 20); })) throw new RuntimeException(t('تعديل آخر للميزانية قيد التنفيذ الآن. انتظر لحظات ثم راجعها.'));
            // المقارنة بميزانية المنصة الآن: قد يكون زميل غيّرها بعد فتح الصفحة
            $moved = '';
            try {
                [$lf, $lt] = ads_date_range('7'); $lc = $amount === null ? null : sess_free(function () use ($z, $cid, $k, $lf, $lt) { return ads_fresh($z, function () use ($z, $cid, $k, $lf, $lt) { return ads_campaign_tree($z, $cid, $lf, $lt, $k['p'] ?: null); }); });
                if ($amount !== null && !$lc) throw new RuntimeException(t('تعذّرت قراءة ميزانيتها الحالية، فلم تُعدّل. حاول بعد قليل.')); // لا نكتب فوق رقم لا نعرفه
                if ($lc) {
                    $hit = $sid === ''; ads_remember([$lc + ['platformCampaignId' => $cid]]); $seen = $sid !== '' ? $kid['s'][$sid] : $k; $k = ads_known($z, $cid, $pf) ?: $k;
                    foreach ($lc['adSets'] ?? [] as $x) if ($sid !== '' && (string)($x['platformAdSetId'] ?? '') === $sid) { $xb = $x['adSetBudget'] ?? $x['budget'] ?? []; $kid['s'][$sid] = ['b' => (float)($xb['amount'] ?? 0), 'bt' => (string)($xb['type'] ?? 'daily')] + $kid['s'][$sid]; $hit = true; }
                    if (!$hit) throw new RuntimeException(t('تعذّرت قراءة ميزانيتها الحالية، فلم تُعدّل. حاول بعد قليل.'));
                    $nowB = $sid !== '' ? $kid['s'][$sid] : $k;
                    if (abs((float)$nowB['b'] - (float)$seen['b']) >= 0.005 || $nowB['bt'] !== $seen['bt']) $moved = t('تغيّرت الميزانية بعد أن فتحت الصفحة، وهي الآن %s. ستصبح %s.', ads_budget_text(['amount' => $nowB['b'], 'type' => $nowB['bt']], $k['c']), ads_budget_text(['amount' => $amount, 'type' => $type], $k['c']));
                }
            } catch (ZernioException $e) { error_log('ad budget read: ' . $e->getMessage()); throw new RuntimeException(t('تعذّرت قراءة ميزانيتها الحالية، فلم تُعدّل. حاول بعد قليل.')); }
            // التراجع يعيد ما غيّره العضو وحده: إن غيّرها غيره بعده فلا نكتب فوقه
            if ($moved !== '' && !empty($_POST['undo'])) throw new RuntimeException(t('لم نتراجع: تغيّرت الميزانية بعد تعديلك وهي الآن %s، ولم نعدها إلى %s. حدّث الصفحة وعدّلها إن أردت.', ads_budget_text(['amount' => $nowB['b'], 'type' => $nowB['bt']], $k['c']), ads_budget_text(['amount' => $amount, 'type' => $type], $k['c'])));
            $old = $sid !== '' ? $kid['s'][$sid] : $k; $big = $amount === null ? '' : ads_big_change((float)$old['b'], (string)$old['bt'], $amount, $type, $k['c']);
            if ($amount === null) $say(false, (string)$why);
            elseif ($sid === '' && !$k['cbo']) $say(false, t('ميزانية هذه الحملة على مستوى المجموعات. عدّلها من المجموعة.'));
            elseif ($sid !== '' && $k['cbo']) $say(false, t('ميزانية هذه الحملة على مستوى الحملة. عدّلها من أعلى الصفحة.'));
            elseif (!in_array($type, $sid !== '' ? (ads_family((string)$k['p']) === 'meta' ? ['daily', 'lifetime'] : [(string)$old['bt'] === 'lifetime' ? 'lifetime' : 'daily']) : ads_budget_types((string)$k['p'], (string)$old['bt']), true)) $say(false, $sid === '' && !ads_budget_types((string)$k['p'], (string)$old['bt']) ? t('هذه المنصة لا تتيح تعديل ميزانية الحملة من هنا. عدّلها من مدير الإعلانات.') : t('هذه المنصة لا تسمح بتغيير نوع الميزانية بعد إنشاء الحملة.'));
            elseif (($ab = ada_block_raise((int)ws('id'), (float)$old['b'], (string)$old['bt'], $amount, $type)) !== '') $say(false, $ab);
            elseif (($big !== '' || $moved !== '') && empty($_POST['confirm_big'])) $say(false, trim($moved . ' ' . $big), ['need' => 'big']);
            else {
                if ($sid !== '') { sess_free(function () use ($z, $sid, $k, $amount, $type) { ads_update_adset_budget($z, $sid, $k['p'], $amount, $type); }); $_SESSION['ads_kids_' . (int)ws('id')][$cid]['s'][$sid] = ['b' => $amount, 'bt' => $type, 'n' => $old['n']]; }
                else { sess_free(function () use ($z, $cid, $k, $amount, $type) { ads_update_campaign_budget($z, $cid, $k['p'], $amount, $type); }); ads_known_budget($cid, $amount, $type); }
                log_activity('ads.budget', $k['n'] . ($sid !== '' ? ' / ' . $old['n'] : '') . ' (' . ($sid ?: $cid) . '): ' . ads_money($old['b'], $k['c']) . ' ' . $old['bt'] . ' => ' . ads_money($amount, $k['c']) . ' ' . $type);
                $say(true, t('أصبحت الميزانية %s.', ads_budget_text(['amount' => $amount, 'type' => $type], $k['c'])), ['amount' => $amount, 'type' => $type]);
            }
        }
    } catch (ZernioException | RuntimeException $ex) {
        $say(false, ads_err($ex, true), $ex instanceof ZernioException && ads_unknown($ex) ? ['unknown' => true] : []);
    }
    if ($ajax) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($out, JSON_UNESCAPED_UNICODE); exit; }
    redirect($back);
}

$camp = null;
$apiError = null;
[$from, $to] = ads_date_range($range);
$fx = getenv('UI_FIXTURES') ? getenv('UI_FIXTURES') . '/ad_campaign.json' : '';
if ($fx && is_file($fx)) {
    $camp = json_decode((string)file_get_contents($fx), true);
} elseif ($z) {
    try {
        $camp = ads_campaign_tree($z, $cid, $from, $to, $pf ?: null, true);
    } catch (ZernioException $ex) {
        $apiError = ads_err($ex);
    }
}
if ($camp) {
    $camp += ['platformCampaignId' => $cid]; $al = $z ? ads_allowed_ids($z) : null;
    if ($al !== null && !in_array((string)($camp['platformAdAccountId'] ?? ''), $al, true)) $camp = null; // حساب غير مسموح لهذا العضو
}
if ($camp) {
    ads_remember([$camp]); $kid = ['s' => [], 'a' => []];
    foreach ($camp['adSets'] ?? [] as $x) {
        $xb = $x['adSetBudget'] ?? $x['budget'] ?? []; $xid = (string)($x['platformAdSetId'] ?? '');
        if ($xid !== '') $kid['s'][$xid] = ['b' => (float)($xb['amount'] ?? 0), 'bt' => (string)($xb['type'] ?? 'daily'), 'n' => mb_substr((string)($x['adSetName'] ?? ''), 0, 80)];
        foreach ($x['ads'] ?? [] as $xa) if (!empty($xa['_id'])) $kid['a'][(string)$xa['_id']] = mb_substr((string)($xa['name'] ?? ''), 0, 80);
    }
    $kk = 'ads_kids_' . (int)ws('id'); $all = (array)($_SESSION[$kk] ?? []); unset($all[$cid]); $all[$cid] = $kid; $_SESSION[$kk] = array_slice($all, -15, null, true);
}

// بلا نتيجة: إما حملة لا أرقام لها في هذه الفترة، وإما رقم لا نجده في حسابات هذا العضو (404)
$gone = false;
if (!$camp && !$apiError && $z) {
    try {
        $c90 = null; [$f90, $t90] = ads_date_range('90'); $al = ads_allowed_ids($z);
        if ($cid !== '' && $range !== '90') $c90 = ads_campaign_tree($z, $cid, $f90, $t90, $pf ?: null, true);
        $gone = !$c90 || ($al !== null && !in_array((string)($c90['platformAdAccountId'] ?? ''), $al, true));
        if ($gone) http_response_code(404);
    } catch (ZernioException $ex) { $apiError = ads_err($ex); }
}
render($gone ? t('الحملة غير موجودة') : t('تفاصيل الحملة'), 'ads', function () use ($z, $apiError, $camp, $cid, $pf, $range, $from, $to, $ret, $retOk, $gone) {
    if (!$z && !getenv('UI_FIXTURES')) { no_api_box(); return; }
    $back = $retOk ? $ret : url('ad_builder', ['r' => $range]);
    $safe = function ($u) { return is_string($u) && preg_match('~^https?://~i', $u) ? $u : ''; }; // روابط المنصة لا تُستعمل إلا إن كانت http(s)
    $issue = function ($x) { if (is_string($x) && ($j = json_decode($x, true)) && is_array($j)) $x = $j; if (is_string($x)) return $x; if (!is_array($x)) return ''; foreach (['error_summary', 'error_message', 'message', 'summary', 'reason'] as $k) if (!empty($x[$k]) && is_string($x[$k])) return $x[$k]; $v = array_filter($x, 'is_string'); return $v ? implode(' · ', array_slice($v, 0, 4)) : t('رفضت المنصة الإعلان دون ذكر سبب. راجعه في مدير الإعلانات.'); };
    $cname = (string)($camp['campaignName'] ?? $cid); ?>
    <div class="acp space-y-5"<?php if ($camp): ?> data-last="<?= e($cname) ?>" data-last-u="<?= e(url('ad_campaign', ['id' => $cid, 'pf' => $pf])) ?>" data-last-g="camp"<?php endif; ?>>
      <nav class="flex items-center gap-1.5 text-sm" aria-label="<?= e(t('مسار الصفحة')) ?>">
        <a href="<?= e($back) ?>" class="inline-flex items-center gap-1 h-9 px-3 rounded-lg bg-ink-100 text-ink-700 font-medium hover:bg-ink-200 transition"><?= ui_icon(is_rtl() ? 'chevron-right' : 'chevron-left', 'w-4 h-4') ?><?= e(t('الحملات')) ?></a>
      </nav>
      <?php if ($apiError) error_box($apiError); ?>
      <?php if (!$camp && !$apiError): ?><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('megaphone', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($gone ? t('الحملة غير موجودة') : t('لا أرقام لهذه الحملة في هذه الفترة')) ?></div><div class="ds-state-text"><?= e($gone ? t('بحثنا في حساباتك عن آخر 90 يومًا ولم نجدها. قد تكون حُذفت، أو تخص حسابًا لا تصل إليه.') : t('الحملة موجودة، لكن لا أرقام لها في الفترة المختارة (%s).', ads_period_text($from, $to))) ?></div>
        <div class="mt-3 flex flex-wrap justify-center gap-2"><?php if (!$gone && $range !== '90'): ?><a class="btn-ghost" href="<?= e(url('ad_campaign', array_filter(['id' => $cid, 'pf' => $pf, 'r' => '90', 'ret' => $retOk ? $ret : null]))) ?>"><?= e(t('جرّب آخر 90 يومًا')) ?></a><?php endif; ?><a class="btn-primary" href="<?= e($back) ?>"><?= e(t('العودة إلى الحملات')) ?></a></div></div><?php endif; ?>
      <?php if ($camp):
        $platform = (string)($camp['platform'] ?? $pf); $cur = (string)($camp['currency'] ?? ''); $cBudget = $camp['campaignBudget'] ?? null;
        $isCbo = ($camp['budgetLevel'] ?? '') === 'campaign' || $cBudget; $pi = platform_icons()[$platform] ?? null;
        $when = function ($s) { $x = is_array($s) ? $s : []; $a = empty($x['startDate']) ? '' : fmt_date($x['startDate'], 'Y-m-d'); $b = empty($x['endDate']) ? '' : fmt_date($x['endDate'], 'Y-m-d'); return $a === '' && $b === '' ? '' : ($b === '' ? t('بدأت %s، بلا تاريخ نهاية', $a) : ($a === '' ? t('تنتهي %s', $b) : ads_period_text($a, $b))); };
        $cWhen = $when($camp['schedule'] ?? null); if ($cWhen === '') { $w1 = array_values(array_unique(array_filter(array_map(function ($x) use ($when) { return $when($x['schedule'] ?? null); }, $camp['adSets'] ?? [])))); $cWhen = count($w1) === 1 ? $w1[0] : (count($w1) > 1 ? t('لكل مجموعة مواعيدها') : (empty($camp['createdTime']) ? '' : t('أول إعلان فيها: %s', fmt_date((string)$camp['createdTime'], 'Y-m-d')))); }
        $mUrl = ads_manager_url($platform, (string)($camp['platformAdAccountId'] ?? ''), $cid); $pr = (array)($camp['_prevRange'] ?? []);
        $lUrl = in_array(ads_family($platform), ['meta', 'linkedin'], true) && module_enabled('ads') && can(page_permission('leads') ?: 'ads.view') ? url('leads', array_filter(['since' => substr((string)($camp['createdTime'] ?? $camp['createdAt'] ?? ''), 0, 10), 'c' => (string)($camp['accountId'] ?? ''), 'acc' => ads_family($platform) === 'linkedin' ? (string)($camp['platformAdAccountId'] ?? '') : '', 'camp' => $cid])) : '';
        $sets = array_map(function ($set) use ($safe, $issue, $when) {
            return ['id' => (string)($set['platformAdSetId'] ?? ''), 'name' => (string)($set['adSetName'] ?? ''), 'status' => (string)($set['status'] ?? ''), 'budget' => $set['adSetBudget'] ?? $set['budget'] ?? null, 'm' => $set['metrics'] ?? [], 'pm' => $set['previousMetrics'] ?? null, 'learn' => (string)($set['learningStatus'] ?? ''),
                'aud' => ads_aud_text(current(array_filter(array_column((array)($set['ads'] ?? []), 'targeting'))) ?: null), 'when' => $when($set['schedule'] ?? null),
                'adsN' => ads_count(count((array)($set['ads'] ?? []))), 'ads' => array_map(function ($ad) use ($safe, $issue) { $cr = $ad['creative'] ?? [];
                    return ['id' => (string)($ad['_id'] ?? ''), 'name' => (string)($ad['name'] ?? ''), 'status' => (string)($ad['status'] ?? ''), 'm' => $ad['metrics'] ?? [],
                        'img' => $safe($cr['thumbnailUrl'] ?? $cr['imageUrl'] ?? ($cr['mediaUrls'][0] ?? '')), 'head' => (string)($cr['headline'] ?? ''), 'body' => (string)($cr['body'] ?? ''), 'link' => $safe($cr['linkUrl'] ?? ''),
                        'post' => $safe($cr['instagramPermalinkUrl'] ?? ''), 'cta' => (string)($cr['callToAction'] ?? $cr['callToActionType'] ?? ''), 'video' => !empty($cr['videoId']) || !empty($cr['videoUrl']),
                        'reject' => ($rj = empty($ad['rejectionReason']) ? '' : $issue($ad['rejectionReason'])), 'rejectH' => $rj === '' ? '' : ads_reject_help($rj)]; }, $set['ads'] ?? [])];
        }, $camp['adSets'] ?? []); ?>
      <?php $obj = ['OUTCOME_TRAFFIC' => t('الزيارات'), 'OUTCOME_LEADS' => t('العملاء المحتملون'), 'OUTCOME_SALES' => t('المبيعات'), 'OUTCOME_ENGAGEMENT' => t('التفاعل'), 'OUTCOME_AWARENESS' => t('الوعي بالعلامة'), 'OUTCOME_APP_PROMOTION' => t('التطبيقات'), 'LEAD_GENERATION' => t('العملاء المحتملون'), 'WEBSITE_VISIT' => t('الزيارات'), 'WEBSITE_CONVERSION' => t('التحويلات'), 'WEBSITE_VISITS' => t('الزيارات'), 'WEBSITE_CONVERSIONS' => t('التحويلات'), 'BRAND_AWARENESS' => t('الوعي بالعلامة'), 'ENGAGEMENT' => t('التفاعل'), 'VIDEO_VIEWS' => t('مشاهدات الفيديو'), 'VIDEO_VIEW' => t('مشاهدات الفيديو'), 'TRAFFIC' => t('الزيارات'), 'CONVERSIONS' => t('التحويلات'), 'REACH' => t('الوصول')];
        $o = strtoupper((string)($camp['platformObjective'] ?? '')); ?>
      <section class="card p-5 acp-top">
        <div class="ui-head !mb-0">
          <span class="acp-pf"<?= $pi ? ' style="background:' . e($pi[0]) . '"' : '' ?>><?php if ($pi): ?><svg viewBox="0 0 24 24" class="w-7 h-7" fill="#fff" aria-hidden="true"><path d="<?= e($pi[1]) ?>"/></svg><?php else: ?><?= ui_icon('megaphone', 'w-7 h-7') ?><?php endif; ?></span>
          <div class="min-w-0 flex-1">
            <h2 dir="auto" id="acp-name"><?= e($cname) ?></h2>
            <p><?= e(implode(' · ', array_filter([ads_platform_label($platform), (string)($camp['platformAdAccountName'] ?? $camp['platformAdAccountId'] ?? ''), $o !== '' ? t('الهدف: %s', $obj[$o] ?? ucfirst(strtolower(str_replace(['OUTCOME_', '_'], ['', ' '], $o)))) : '']))) ?></p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="acp-budget" data-budget="" title="<?= e(t('تعديل الميزانية')) ?>"></button>
            <button type="button" class="acp-sw big" data-sw="campaign_status" data-id="" role="switch"></button>
          </div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
          <?php if ($cWhen !== ''): ?><span class="inline-flex items-center gap-1.5 text-ink-600"><?= ui_icon('calendar', 'w-4 h-4') ?><?= e($cWhen) ?></span><?php endif; ?>
          <?php if ($lUrl): ?><a class="link inline-flex items-center gap-1.5 min-h-[32px]" href="<?= e($lUrl) ?>"><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('عملاء هذه الحملة')) ?></a><?php endif; ?>
          <?php if ($mUrl): ?><a class="link inline-flex items-center gap-1.5 min-h-[32px]" target="_blank" rel="noopener" href="<?= e($mUrl) ?>"><?= ui_icon('link', 'w-4 h-4') ?><?= e(t('فتح في مدير الإعلانات')) ?></a><?php endif; ?>
          <a href="<?= e(url('ad_report', ['ids' => $cid . '|' . $platform, 'r' => $range])) ?>" class="link inline-flex items-center gap-1.5 min-h-[32px]"><?= ui_icon('file', 'w-4 h-4') ?><span><?= e(t('تقرير')) ?></span></a>
          <?php if (can('ads.spend') && ads_can_copy($platform)): ?><button type="button" id="acp-copy" class="link inline-flex items-center gap-1.5 min-h-[32px]"><?= ui_icon('copy', 'w-4 h-4') ?><span><?= e(t('نسخ الحملة')) ?></span></button><?php endif; ?>
          <button type="button" data-cp-toggle class="link inline-flex items-center gap-1.5 min-h-[32px] cp-inline"><?= ui_icon('spark', 'w-4 h-4') ?><?= e(t('المساعد الذكي')) ?></button>
        </div>
        <p class="mt-2 text-xs text-ink-600 hidden" id="acp-lock"></p>
        <div class="mt-3" id="acp-pace"></div>
        <?php foreach ($camp['campaignIssuesInfo'] ?? [] as $iss): if (($it = $issue($iss)) === '') continue; $ih = ads_reject_help($it); ?><div class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"><b dir="auto" class="block font-semibold"><?= e($it) ?></b><?php if ($ih): ?><span class="block mt-1"><?= e(t('السبب المرجّح:')) ?> <?= e($ih) ?></span><?php endif; ?></div><?php endforeach; ?>
      </section>

      <nav class="ui-tabs !mb-0" aria-label="<?= e(t('الفترة')) ?>"><?php foreach (ads_date_presets() as $k => $v): ?><a href="<?= e(url('ad_campaign', array_filter(['id' => $cid, 'pf' => $pf, 'r' => $k, 'ret' => $retOk ? $ret : null]))) ?>" <?= (string)$k === $range ? 'aria-current="page"' : '' ?>><?= e($v) ?></a><?php endforeach; ?></nav><?= ads_range_form(['p' => 'ad_campaign', 'id' => $cid, 'pf' => $pf, 'ret' => $retOk ? $ret : ''], $range, $from, $to) ?>
      <p class="text-xs text-ink-500"><?= e(ads_period_text($from, $to)) ?><?php if (!empty($pr['fromDate']) || !empty($pr['from'])): ?> · <?= e(t('المقارنة بالفترة %s', ads_period_text((string)($pr['fromDate'] ?? $pr['from']), (string)($pr['toDate'] ?? $pr['to'] ?? '')))) ?><?php endif; ?></p>

      <div id="acp-kpi" class="grid grid-cols-2 lg:grid-cols-4 gap-3" aria-live="off"></div>

      <div class="grid lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)] gap-4">
        <section class="card p-5">
          <div class="flex flex-wrap items-center gap-2 mb-3"><b class="text-ink-900"><?= e(t('الأداء اليومي')) ?></b><div id="acp-mt" class="acp-seg ms-auto !p-0.5"></div><button type="button" id="acp-png" class="btn-ghost !text-sm hidden"><?= e(t('تنزيل الرسم صورة')) ?></button></div>
          <div id="acp-chart" class="h-64" role="img" aria-label="<?= e(t('الأداء اليومي')) ?>"></div>
        </section>
        <section class="card p-5"><b class="block text-ink-900 mb-3"><?= e(t('مسار التحويل')) ?></b><div id="acp-funnel" class="space-y-2"></div></section>
      </div>

      <?= adb_html($platform) ?>
      <section id="acp-ins" class="acp-ins hidden"></section>
      <?php if (ads_sales_ok()) echo ads_sales_html($cid, (array)($camp['metrics'] ?? []), $cur, $from, $to) . adg_card($cid, $from, $to); ?>

      <section class="space-y-3">
        <div class="flex flex-wrap items-center gap-2">
          <h3 class="font-black text-lg text-ink-900 me-auto"><?= e(t('المجموعات والإعلانات')) ?></h3>
          <div id="acp-fst" class="acp-seg !p-0.5"></div>
          <select id="acp-sort" aria-label="<?= e(t('ترتيب الإعلانات')) ?>" class="input !mt-0 !py-1.5 !h-9 text-sm !w-auto"><option value="spend"><?= e(t('الأعلى إنفاقًا')) ?></option><option value="ctr"><?= e(t('أعلى نسبة نقر')) ?></option><option value="weak"><?= e(t('الأقل نسبة نقر')) ?></option><option value="clicks"><?= e(t('الأكثر نقرات')) ?></option><option value="cpc"><?= e(t('الأقل تكلفة للنقرة')) ?></option></select>
          <label class="mk-search !w-56"><?= ui_icon('search') ?><input type="search" id="acp-q" aria-label="<?= e(t('ابحث في الإعلانات')) ?>" placeholder="<?= e(t('ابحث في الإعلانات...')) ?>"><kbd>/</kbd></label>
        </div>
        <div id="acp-sets" class="space-y-3"></div>
      </section>
      <?php $chg = ads_changes(array_merge([$cid], array_column($sets, 'id'), ...array_map(function ($x) { return array_column($x['ads'], 'id'); }, $sets))); ?>
      <?= adt_html($cid) ?>
      <details class="card p-4 acp-chg" <?= $chg ? '' : 'hidden' ?>><summary class="cursor-pointer font-bold text-ink-900"><?= e(t('سجل التغييرات')) ?> <span class="text-xs font-normal text-ink-500"><?= count($chg) ?></span></summary>
        <p class="text-xs text-ink-500 mt-2"><?= e(t('ما غيّره فريقك من هنا خلال آخر ستة أشهر. التعديلات من مدير الإعلانات لا تظهر.')) ?></p>
        <ul class="mt-2"><?php foreach ($chg as $x): ?><li><b><?= e($x['w']) ?></b><?php if ($x['n'] !== '' && $x['n'] !== $cname): ?><span dir="auto"><?= e($x['n']) ?></span><?php endif; ?><?php if ($x['v'] !== ''): ?><span><?= e($x['v']) ?></span><?php endif; ?><span class="text-ink-600" dir="auto"><?= e($x['by']) ?></span><time><?= e(fmt_date($x['at'], 'Y-m-d h:i A')) ?></time></li><?php endforeach; ?></ul>
      </details>
    </div>

    <dialog id="acp-pop" class="acp-pop" aria-label="<?= e(t('تعديل الحملة')) ?>"></dialog>
    <dialog id="acp-prev" aria-label="<?= e(t('معاينة الإعلان')) ?>" class="mk-dlg !w-[min(820px,96vw)] !p-0"></dialog>
    <script<?= csp_nz() ?>>window.ACP = <?= json_encode(['chg' => array_map(function ($x) use ($cname) { return ['d' => fmt_date($x['at'], 'Y-m-d'), 't' => $x['w'] . ($x['n'] !== '' && $x['n'] !== $cname ? ' · ' . $x['n'] : '') . ($x['v'] !== '' ? ': ' . $x['v'] : '')]; }, $chg), 'days' => 1 + (int)(new DateTime($from))->diff(new DateTime($to))->days, 'csrf' => csrf_token(), 'url' => url('ad_campaign', array_filter(['id' => $cid, 'pf' => $pf, 'r' => $range])), 'back' => $back, 'platform' => $platform, 'cur' => $cur, 'cbo' => (bool)$isCbo,
        'budget' => $cBudget, 'status' => (string)($camp['status'] ?? ''), 'm' => $camp['metrics'] ?? [], 'pm' => $camp['previousMetrics'] ?? null, 'daily' => $camp['daily'] ?? [], 'sets' => $sets, 'spend' => can('ads.spend'), 'acc' => (string)($camp['platformAdAccountName'] ?? ''),
        'life' => ads_whole_life($camp, $from), 'min' => ads_budget_min($platform, $cur), 'types' => ads_budget_types($platform, (string)($cBudget['type'] ?? 'daily')), 'meta' => ads_family($platform) === 'meta',
        'T' => ['active' => t('نشطة'), 'new' => t('جديد'), 'vsPrev' => t('مقارنةً بالفترة السابقة'), 'learnS' => t('في مرحلة التعلم'), 'learnF' => t('تعلّم محدود'), 'learnFH' => ads_family($platform) === 'meta' ? t('لم تجمع المجموعة نتائج كافية (نحو 50 في الأسبوع)، فقد تبقى التكلفة أعلى. دمج المجموعات أو توسيع الجمهور يساعد.') : t('لم تجمع المجموعة نتائج كافية للتعلم، فقد تبقى التكلفة أعلى. دمج المجموعات الصغيرة يساعد.'), 'lockSt' => t('لا يمكن تشغيل الحملة أو إيقافها من هنا وهي في هذه الحالة.'), 'aud' => t('الجمهور'), 'iFreq' => t('يرى الشخص الواحد الإعلان %s مرات في المتوسط. قد يمل الجمهور منه. جدّد الصورة أو وسّع الجمهور.'), 'doSets' => t('عرض المجموعات'), 'doWeak' => t('عرض الأضعف'), 'paused' => t('متوقفة'), 'pending_review' => t('قيد المراجعة'), 'rejected' => t('مرفوضة'), 'ended' => t('انتهت'), 'all' => t('الكل'),
          'evN' => t('ملاحظة'), 'evC' => t('تغيير'), 'evL' => t('الخطوط الرأسية: ملاحظات الفريق وتغييراته. مرّر على اليوم لقراءتها.'), 'spend' => t('الإنفاق'), 'imp' => t('مرات الظهور'), 'reach' => t('الوصول'), 'clicks' => t('النقرات'), 'ctr' => t('نسبة النقر'), 'cpc' => t('تكلفة النقرة'), 'res' => t('النتائج'), 'cpm' => t('تكلفة الألف ظهور'), 'cpr' => t('تكلفة النتيجة'), 'freq' => t('التكرار'),
          'daily' => t('يومية'), 'lifetime' => t('إجمالية'), 'perDay' => t('/يوم'), 'byAdsets' => t('على مستوى المجموعات'), 'noBudget' => t('بدون ميزانية'),
          'pace' => t('متوسط الإنفاق اليومي %s من ميزانية %s'), 'paceLife' => t('أنفقت %s من %s'), 'paceTot' => t('الميزانية الإجمالية %s. بدأت الحملة قبل هذه الفترة، فلا تُحسب النسبة من إنفاق الفترة وحده.'), 'undo' => t('تراجع'), 'undoB' => t('إعادة الميزانية إلى %s؟'), 'copyQ' => t('نسخ «%s» بمجموعاتها وإعلاناتها وجمهورها؟ تُنشأ النسخة متوقفة ولا تنفق حتى تشغّلها. قد يستغرق النسخ دقائق.'), 'copyB' => t('نسخ'), 'copyU' => t('لم يصلنا تأكيد من المنصة، وقد تكون النسخة أُنشئت. راجع قائمة الحملات بعد دقائق قبل أن تنسخ مرة أخرى.'), 'noType' => t('هذه المنصة لا تسمح بتغيير نوع الميزانية بعد إنشاء الحملة.'), 'noEdit' => t('هذه المنصة لا تتيح تعديل ميزانية الحملة من هنا. عدّلها من مدير الإعلانات.'), 'lifeWarn' => t('الميزانية الإجمالية تحتاج تاريخ نهاية للحملة. إن لم يكن لها تاريخ نهاية فسترفضها المنصة.'), 'min' => t('أقل مبلغ: %s'), 'pauseQ' => t('إيقاف «%s»؟'), 'pauseHint' => t('سيتوقف ظهور الإعلانات فورًا، ويمكنك إعادة تشغيلها في أي وقت.'), 'pause' => t('إيقاف'), 'resume' => t('تشغيل'),
          'resumeQ' => t('تشغيل «%s»'), 'spendOk' => t('أوافق على أن هذا سيبدأ الإنفاق فعليًا. الميزانية: %s'), 'ownerOnly' => t('التشغيل وتعديل الميزانية متاحان لمن لديه صلاحية الإنفاق.'), 'unknown' => t('حالة غير معروفة'), 'completed' => t('منتهية'), 'error' => t('بها خطأ'), 'eng' => t('التفاعلات'), 'conv' => t('التحويلات'), 'cpe' => t('تكلفة التفاعل'), 'chartE' => t('تعذّر تحميل الرسم.'), 'again' => t('إعادة المحاولة'), 'noData' => t('لا توجد أرقام في هذه الفترة.'), 'close' => t('إغلاق'), 'fold' => t('طي المجموعة'), 'cancel' => t('إلغاء'), 'save' => t('حفظ الميزانية'),
          'budgetT' => t('تعديل الميزانية'), 'budgetOk' => t('راجعت المبلغ الجديد وأوافق على احتمال زيادة الإنفاق.'), 'delta' => t('%s عن الحالية'), 'perMonth' => t('≈ %s شهريًا'), 'now' => t('الحالية: %s'),
          'likely' => t('السبب المرجّح:'), 'share' => t('%s من إنفاق الحملة'), 'best' => t('الأفضل'), 'worst' => t('الأضعف'), 'noAds' => t('لا توجد إعلانات مطابقة'), 'noSets' => t('لا توجد مجموعات.'), 'preview' => t('معاينة'),
          'sponsored' => t('مُموَّل'), 'learn' => t('اعرف المزيد'), 'open' => t('فتح الرابط'), 'post' => t('المنشور'), 'reject' => t('سبب الرفض'), 'video' => t('فيديو'),
          'insT' => t('ملاحظات على الحملة'), 'iBest' => t('«%s» صاحب أعلى نسبة نقر (%s). قارن تكلفة نتيجته قبل زيادة ميزانيته.'), 'iWorst' => t('أنفق «%s» %s بنسبة نقر %s فقط. أوقفه لتوفير المال.'), 'iRej' => t('%s إعلان مرفوض يحتاج إلى تعديل.'),
          'iConc' => t('تستحوذ «%s» على %s من الإنفاق. وزّع الميزانية على مجموعات أخرى للمقارنة.'), 'iLowCtr' => t('نسبة النقر %s أقل من 1%%. جرّب صورة أو عنوانًا أقوى.'), 'iPace' => t('الإنفاق أقل من الميزانية (%s)، وقد يكون الجمهور ضيقًا.'),
          'doPause' => t('إيقافه'), 'doView' => t('اعرضه'), 'saved' => t('حُفظ ✓'), 'pausedMsg' => t('اتوقف ✓'), 'err' => t('حدثت مشكلة.'), 'noConf' => t('لم يصلنا تأكيد من المنصة. على المنصة الآن: %s.'), 'noConfX' => t('لم يصلنا تأكيد من المنصة، وتعذّرت قراءة الوضع الحالي. حدّث الصفحة قبل أن تكرر الطلب.'), 'loading' => t('جارٍ التنفيذ…'),
          'keys' => t('اختصارات لوحة المفاتيح'), 'kSearch' => t('البحث في الإعلانات'), 'kBack' => t('العودة إلى الحملات'), 'kMetric' => t('تغيير مقياس الرسم')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-ad_campaign.js?v=<?= asset_v('assets/ui-ad_campaign.js') ?>"></script>
    <script<?= csp_nz() ?>>window.ADM = <?= json_encode(['reuse' => can('ads.spend') && ab_platform_of($platform) !== '', 'comments' => adm_comments_ok($platform), 'T' => ['reuse' => t('حملة جديدة من هذا الإعلان'), 'making' => t('تُجهَّز المسودة…'), 'comments' => t('تعليقات الإعلان'), 'load' => t('تُحمّل التعليقات…'), 'none' => $platform === 'tiktok' ? t('لا توجد تعليقات في آخر 30 يومًا.') : t('لا توجد تعليقات على هذا الإعلان.'), 'more' => t('تعليقات أكثر'), 'err' => t('تعذّر التحميل. حاول مرة أخرى.'), 'anon' => t('مستخدم'), 'own' => t('صاحب الإعلان'), 'likes' => t('الإعجابات: %s'), 'media' => t('تعليق بلا نص'), 'open' => t('فتح على المنصة')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <?= add_js($platform, $cid) ?>
    <script src="assets/ad-more.js?v=<?= asset_v('assets/ad-more.js') ?>"></script>
    <script src="assets/ad-breakdown.js?v=<?= asset_v('assets/ad-breakdown.js') ?>"></script>
    <script src="assets/ad-team.js?v=<?= asset_v('assets/ad-team.js') ?>"></script>
    <?php endif; ?>
    <?php
}, ['full' => true]);
