<?php
/** تقارير المبيعات: أداء الفريق، والأهداف الشهرية، والمصادر، والحملات، والعمولات. المدير يرى الشركة كلها، والعضو يرى أرقامه فقط */
$wid = (int)ws('id');
$uid = (int)(current_user()['id'] ?? 0);
$canManage = can('crm.manage') || is_ws_owner();
$period = in_array($_GET['period'] ?? '', ['month', 'last_month', '7d', '30d', 'quarter', 'year', 'custom'], true) ? $_GET['period'] : 'month';
// فترة يختارها المستخدم: يومان صحيحان، والبداية قبل النهاية، وسنتان على الأكثر
$cd = function ($v) { return is_string($v) && preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : ''; }; $cf = $cd($_GET['from'] ?? ''); $ct = $cd($_GET['to'] ?? '');
if ($period === 'custom') { $bad = $cf === '' || $ct === '' ? t('اختر تاريخ البداية وتاريخ النهاية.') : ($cf > $ct ? t('تاريخ البداية بعد تاريخ النهاية.') : ((strtotime($ct) - strtotime($cf)) / 86400 > 731 ? t('اختر فترة لا تزيد على سنتين.') : '')); if ($bad !== '') { flash('error', $bad); redirect(url('crm_reports')); } }
$pq = ['period' => $period] + ($period === 'custom' ? ['from' => $cf, 'to' => $ct] : []);
$ym = (new DateTime($period === 'last_month' ? 'first day of last month' : 'now', new DateTimeZone(site_timezone())))->format('Y-m');
[$from, $to] = crm_period($period, $cf, $ct);

// اختيار العميل في نافذة «سجّل صفقة»: من يراه المستخدم فقط
if (($_GET['ajax'] ?? '') === 'leads') {
    $q = mb_substr(trim(is_scalar($_GET['q'] ?? '') ? (string)($_GET['q'] ?? '') : ''), 0, 80); $k = '%' . addcslashes($q, '%_\\') . '%';
    $st = db()->prepare('SELECT id, name, company FROM crm_leads WHERE workspace_id = ?' . (crm_sees_all() ? '' : ' AND (owner_id = ' . $uid . crm_free_sql('owner_id') . ')') . ($q === '' ? '' : ' AND (name LIKE ? OR company LIKE ? OR phone LIKE ? OR email LIKE ?)') . ' ORDER BY id DESC LIMIT 12');
    $st->execute($q === '' ? [$wid] : [$wid, $k, $k, $k, $k]); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'items' => $st->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = is_scalar($_POST['action'] ?? '') ? (string)($_POST['action'] ?? '') : '';
    $go = function (string $h = '') use ($pq) { redirect(url('crm_reports', $pq) . ($h ? '#' . $h : '')); }; $anc = ['comm' => 'comm', 'bshift' => 'bshift', 'bshift_cfg' => 'bshift', 'bshift_undo' => 'bshift'][$a] ?? '';
    // رقم يُقبل بالأرقام العربية والفواصل، والمكتوب خطأ يُرفض بدل أن يصبح صفرًا
    $num = function ($v, string $l) { $v = is_scalar($v) ? trim((string)$v) : ''; if ($v === '') return 0.0; $n = crm_num($v); if ($n === null || $n === false) throw new CrmException(t('الرقم «%s» في خانة «%s» غير صحيح.', mb_substr($v, 0, 20), $l)); return (float)$n; };
    if (!$canManage) { flash('error', t('هذا الإجراء متاح لمدير العملاء فقط.')); $go($anc); }
    $mem = array_fill_keys(array_map('intval', array_column(crm_members(), 'id')), 1);
    try {
        if ($a === 'goals') {
            $gym = is_string($_POST['ym'] ?? null) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $_POST['ym']) ? $_POST['ym'] : $ym; $nowM = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m'); if ($gym < $nowM) throw new CrmException(t('هذا الشهر انتهى، ولا يمكن تعديل أهدافه.')); if ($gym > date('Y-m', strtotime($nowM . '-01 +12 months'))) throw new CrmException(t('اختر شهرًا خلال السنة القادمة.')); $L = ['won' => t('صفقات مكسوبة'), 'value' => t('قيمة المبيعات'), 'contacts' => t('مرات التواصل')];
            $team = []; foreach ($L as $k => $l) $team[$k] = $num($_POST['team_' . $k] ?? '', $l);
            $us = []; foreach ((array)($_POST['u'] ?? []) as $id => $x) if (isset($mem[(int)$id]) && is_array($x)) foreach ($L as $k => $l) $us[(int)$id][$k] = $num($x[$k] ?? '', $l);
            setting_json_edit('crm_goals_' . $wid . '_' . $gym, function (array $g) use ($team, $us) { return ['team' => $team, 'users' => $us + (array)($g['users'] ?? [])]; });
            foreach (['won' => 'won', 'value' => 'sales'] as $k => $gm) { db()->prepare('DELETE FROM report_goals WHERE workspace_id = ? AND month = ? AND metric = ?')->execute([$wid, $gym, $gm]); if ($team[$k] > 0) db()->prepare('INSERT INTO report_goals (workspace_id, month, metric, target, updated_at) VALUES (?, ?, ?, ?, NOW())')->execute([$wid, $gym, $gm, $team[$k]]); } // الهدف نفسه في صفحة الأهداف
            log_activity('crm.goals', $gym); flash('success', t('حُفظت أهداف %s.', $gym)); $go();
        }
        if ($a === 'comm') {
            $pc = function ($v, $l) use ($num) { $n = $num($v, $l); if ($n > 100) throw new CrmException(t('نسبة العمولة لا تزيد على 100%.')); return $n; };
            $def = $pc($_POST['def'] ?? '', t('النسبة العامة')); $u = []; $clr = [];
            foreach ((array)($_POST['rate'] ?? []) as $id => $v) { $id = (int)$id; if (!isset($mem[$id]) && $id !== 0) continue; if (is_scalar($v) && trim((string)$v) !== '') $u[$id] = $pc($v, t('النسبة')); else $clr[$id] = 1; }
            $pm = (new DateTime('first day of last month', new DateTimeZone(site_timezone())))->format('Y-m'); $all = !empty($_POST['all_months']);
            setting_json_edit('crm_comm_' . $wid, function (array $c) use ($def, $u, $clr, $pm, $all) {
                $new = ['def' => $def, 'users' => $u + array_diff_key((array)($c['users'] ?? []), $clr)]; $h = $all ? [] : (array)($c['hist'] ?? []); // النسبة الجديدة من الشهر الجاري، وما قبله يبقى على نسبته
                if (!$all && isset($c['def']) && !isset($h[$pm]) && ((float)$c['def'] !== (float)$def || (array)($c['users'] ?? []) != $new['users'])) $h[$pm] = ['def' => $c['def'], 'users' => (array)($c['users'] ?? [])];
                ksort($h); return $new + ($h ? ['hist' => array_slice($h, -36, null, true)] : []); });
            log_activity('crm.commission', $def . '%'); flash('success', t('حُفظت نسب العمولات.')); $go('comm');
        }
        if (in_array($a, ['bshift_cfg', 'bshift', 'bshift_undo'], true)) {
            if (!can('ads.spend')) throw new CrmException(t('تعديل الميزانية يحتاج إلى صلاحية الصرف على الإعلانات.'));
            if ($a === 'bshift_cfg') {
                $n = function ($k, $lo, $hi, $l) use ($num) { $r = is_scalar($_POST[$k] ?? '') ? trim((string)($_POST[$k] ?? '')) : ''; $neg = strpos($r, '-') === 0; $v = $num(ltrim($r, '-'), $l) * ($neg ? -1 : 1); if ($r === '' || $v < $lo || $v > $hi) throw new CrmException(t('قيمة «%s» يجب أن تكون بين %s و%s.', $l, $lo, number_format($hi))); return $v; };
                $c = ['step' => $n('step', 5, 50, t('نسبة النقل')), 'min_spend' => $n('min_spend', 0, 100000, t('أقل صرف')), 'win_roi' => $n('win_roi', 0, 10000, t('عائد الحملة الرابحة')), 'lose_roi' => $n('lose_roi', -100, 0, t('عائد الحملة الخاسرة')), 'cap' => $n('cap', 0, 10000000, t('سقف الميزانية'))];
                save_setting('crm_bshift_' . $wid, json_encode($c)); log_activity('ads.budget_rules', json_encode($c)); flash('success', t('حُفظت قواعد نقل الميزانية.')); $go('bshift');
            }
            if (empty($_POST['confirm_spend'])) throw new CrmException(t('حدّد خانة الموافقة على تغيير الميزانية أولًا.'));
            $g = db()->prepare('SELECT GET_LOCK(?, 0)'); $lk = 'bshift_' . $wid; $g->execute([$lk]); if ((string)$g->fetchColumn() === '0') throw new CrmException(t('هناك تعديل ميزانية قيد التنفيذ الآن. انتظر حتى ينتهي.'));
            try {
                $camp = crm_report_campaigns($from, $to, true); if ($camp['err']) throw new CrmException($camp['err']);
                $now = array_column($camp['rows'], 'budget', 'id');
                if ($a === 'bshift_undo') {
                    $last = crm_bshift_log($camp['ids'])[0] ?? null;
                    if (!$last || $last['kind'] !== 'apply' || (string)($_POST['at'] ?? '') !== (string)$last['at']) throw new CrmException(t('لا يوجد تغيير يمكن التراجع عنه.'));
                    [$ok, $fail] = crm_bshift_apply(array_map(function ($ch) { return ['from' => $ch['to'], 'to' => $ch['from']] + $ch; }, $last['items']), 'undo', $now);
                    if ($ok) flash('success', t('عدد الحملات التي عادت ميزانيتها كما كانت: %s.', count($ok)));
                } else {
                    [$plan] = crm_bshift_plan($camp['rows']);
                    if (!is_string($_POST['sig'] ?? null) || !hash_equals(crm_bshift_sig($plan), $_POST['sig'])) throw new CrmException(t('تغيّرت أرقام الحملات منذ فتح الصفحة، ولم يُنفَّذ شيء. راجع الخطة المحدّثة ثم وافق عليها.'));
                    $sel = array_map('strval', array_filter((array)($_POST['pick'] ?? []), 'is_scalar')); $plan = array_values(array_filter($plan, function ($ch) use ($sel) { return in_array((string)$ch['id'], $sel, true); }));
                    if (!$plan) throw new CrmException(t('اختر حملة واحدة على الأقل.'));
                    [$ok, $fail] = crm_bshift_apply($plan, 'apply', $now);
                    if ($ok) flash('success', t('عدد الحملات التي عُدّلت ميزانيتها: %s. يمكنك التراجع من سجل التغييرات.', count($ok)));
                }
                if ($fail) flash('error', t('حملات لم تُعدَّل (%s): %s', count($fail), implode(' · ', array_slice($fail, 0, 3))));
            } finally { try { db()->prepare('SELECT RELEASE_LOCK(?)')->execute([$lk]); } catch (Throwable $e) {} }
            $go('bshift');
        }
        throw new CrmException(t('طلب غير صحيح.'));
    } catch (CrmException $e) { flash('error', $e->getMessage()); }
    catch (Throwable $e) { error_log('crm_reports: ' . $e->getMessage()); flash('error', t('تعذّر تنفيذ الطلب الآن. حاول مرة أخرى.')); }
    $go($anc);
}

$mine = crm_sees_all() ? null : $uid; $own = $mine === null ? '' : ' AND owner_id = ' . $mine; $ownL = $mine === null ? '' : ' AND l.owner_id = ' . $mine;
$rows = crm_team_report($from, $to);
if (!crm_sees_all()) $rows = array_values(array_filter($rows, function ($r) use ($uid) { return $r['id'] === $uid; }));
$goals = crm_goals($ym); if (!crm_sees_all()) $goals = ['team' => $goals['users'][$uid] ?? [], 'users' => []]; // هدف العضو نفسه، لا هدف الفريق
$tot = ['leads' => 0, 'contacts' => 0, 'calls' => 0, 'answered' => 0, 'won' => 0, 'value' => 0, 'reveals' => 0, 'open' => 0, 'overdue' => 0];
foreach ($rows as $r) foreach ($tot as $k => $_) $tot[$k] += $r[$k];
$st = db()->prepare("SELECT COUNT(*), COALESCE(SUM(d.value), 0) FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND d.status = 'open'$ownL"); $st->execute([$wid]); [$openDeals, $openVal] = $st->fetch(PDO::FETCH_NUM);
$today = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
$st = db()->prepare("SELECT d.title, d.value, d.close_at, l.name, l.id FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND d.status = 'open' AND d.close_at IS NOT NULL AND d.close_at <= ?$ownL ORDER BY d.close_at LIMIT 20");
$st->execute([$wid, date('Y-m-d', strtotime($today . ' +14 days'))]); $closing = $st->fetchAll();
// لم يُتواصل معهم بعد: يظهر بدل الشرطة في «سرعة أول رد»
$noCon = []; $st = db()->prepare("SELECT COALESCE(l.owner_id, 0) o, COUNT(*) n FROM crm_leads l WHERE l.workspace_id = ? AND l.created_at >= ? AND l.created_at < ? AND COALESCE(l.source, '') <> 'import'$ownL AND NOT EXISTS (SELECT 1 FROM crm_acts a WHERE a.workspace_id = l.workspace_id AND a.lead_id = l.id AND a.kind IN ('call','wa','email','meet')) GROUP BY o"); $st->execute([$wid, $from, $to]); $noCon = array_column($st->fetchAll(), 'n', 'o');
$limit = (int)(crm_prefs()['daily_limit'] ?? 0); $cur = (string)setting('crm_currency_' . $wid, '');
// مصادر العملاء المسجلين في الفترة، ومن أصبح منهم عميلًا فعلًا
$st = db()->prepare("SELECT source, COUNT(*) n, SUM(stage <> 'new') c, SUM(stage = 'won' AND pipeline = 'sales') w, COALESCE(SUM(" . CRM_WON_VALUE . "), 0) v FROM crm_leads l WHERE workspace_id = ? AND created_at >= ? AND created_at < ?$own GROUP BY source ORDER BY n DESC");
$st->execute([$wid, $from, $to]); $srcRows = $st->fetchAll();
$st = db()->prepare("SELECT lost_reason, COUNT(*) n FROM crm_leads WHERE workspace_id = ? AND stage = 'lost' AND lost_reason IS NOT NULL AND lost_reason <> '' AND created_at >= ? AND created_at < ?$own GROUP BY lost_reason ORDER BY n DESC"); $st->execute([$wid, $from, $to]); $lostRows = $st->fetchAll();
// عملاء كُسبوا وصفقتهم ما زالت مفتوحة: لا تُحسب مبيعات حتى تُغلق الصفقة، فنظهر عددهم بدل أن ينقص الرقم بصمت
$st = db()->prepare("SELECT COUNT(*) FROM crm_leads l WHERE l.workspace_id = ? AND l.stage = 'won' AND l.pipeline = 'sales'$ownL AND EXISTS (SELECT 1 FROM crm_deals d WHERE d.workspace_id = l.workspace_id AND d.lead_id = l.id AND d.status = 'open') AND NOT EXISTS (SELECT 1 FROM crm_deals d WHERE d.workspace_id = l.workspace_id AND d.lead_id = l.id AND d.status = 'won')"); $st->execute([$wid]); $wonOpen = (int)$st->fetchColumn();
$links = $canManage ? crm_links_report() : [];
$coupons = $canManage ? coupon_list() : [];
$fc = crm_forecast($mine); $fcM = crm_forecast_months($mine); $sDays = crm_stage_days($from, $to, $mine);
$camp = $canManage ? crm_report_campaigns($from, $to) : ['rows' => [], 'err' => ''];
[$bPlan, $bNotes] = $camp['rows'] ? crm_bshift_plan($camp['rows']) : [[], []];
$cycle = crm_cycle($from, $to, $mine);
$comm = crm_comm_cfg();
$sales = crm_sales_list($from, $to, $mine); $commBy = crm_comm_sum($sales); $nmBy = array_column($rows, 'name', 'id');
// الفترة السابقة للمقارنة
[$pf, $pt] = crm_period_prev($period, $from, $to); $pv = crm_sales($wid, $pf, $pt, $mine); $st = db()->prepare("SELECT COUNT(*) FROM crm_acts WHERE workspace_id = ? AND created_at >= ? AND created_at < ? AND kind IN ('call','wa','email','meet') AND user_id " . ($mine === null ? 'IS NOT NULL' : '= ' . $mine)); $st->execute([$wid, $pf, $pt]);
$prev = ['won' => count($pv), 'value' => array_sum(array_column($pv, 2)), 'contacts' => (int)$st->fetchColumn()]; $lcl = function (string $d, int $s = 0) { return (new DateTime($d))->modify($s . ' seconds')->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d'); }; $prevT = t('مقارنةً بالفترة من %s إلى %s', $lcl($pf), $lcl($pt, -1));
// تصدير CSV (يفتح في Excel مباشرة)
if (($_GET['export'] ?? '') === 'csv') {
    if (!$canManage) { flash('error', t('تصدير التقرير متاح لمدير العملاء فقط.')); redirect(url('crm_reports', $pq)); }
    log_activity('crm.report_export', $period);
    header('Content-Type: text/csv; charset=utf-8'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store'); header('Content-Disposition: attachment; filename="sales-report-' . $period . '-' . $today . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); $vl = trim(t('القيمة') . ' ' . $cur); $put = function (array $r) use ($o) { fputcsv($o, csv_safe($r)); };
    $put([t('الفترة'), fmt_date($from, 'Y-m-d'), fmt_date(date('Y-m-d H:i:s', strtotime($to) - 1), 'Y-m-d')]); $put([]);
    $put([t('الفريق')]); $put([t('الموظف'), t('عملاء جدد'), t('تواصل'), t('مكالمات'), t('مكالمات أُجيب عنها'), t('صفقات مكسوبة'), $vl, t('العمولة'), t('متابعات متأخرة'), t('سرعة أول رد (بالدقائق)'), t('لم يُتواصل معهم')]);
    foreach ($rows as $r) $put([$r['name'], $r['leads'], $r['contacts'], $r['calls'], $r['answered'], $r['won'], $r['value'], round($commBy[$r['id']] ?? 0, 2), $r['overdue'], $r['resp'] ?? '', (int)($noCon[$r['id']] ?? 0)]);
    $put([]); $put([t('المصادر')]); $put([t('المصدر'), t('عملاء'), t('تم التواصل معهم'), t('صفقات مكسوبة'), $vl]);
    foreach ($srcRows as $r) $put([crm_sources()[$r['source']] ?? $r['source'], $r['n'], $r['c'], $r['w'], $r['v']]);
    $put([]); $put([t('الصفقات المكسوبة')]); $put([t('تاريخ الكسب'), t('العميل'), t('الشركة'), t('المسؤول'), t('المصدر'), $vl]);
    foreach ($sales as $d) $put([fmt_date($d['at'], 'Y-m-d'), $d['name'], $d['company'], $nmBy[$d['o']] ?? '', crm_sources()[$d['src']] ?? $d['src'], $d['v']]);
    if ($cycle['n']) { $put([]); $put([t('مدة البيع') . ' (' . t('بالأيام') . ')']); $put([t('المتوسط'), round($cycle['avg'], 1), t('الوسيط'), $cycle['med']]); }
    if ($lostRows) { $put([]); $put([t('أسباب خسارة العملاء')]); $lr = crm_lost_reasons(true); foreach ($lostRows as $r) $put([$lr[$r['lost_reason']] ?? $r['lost_reason'], $r['n']]); }
    $put([]); $put([t('الإيراد المتوقع'), round($fc['total'], 2)]); foreach ($fc['rows'] as $k => $r) if ($r['n']) $put([crm_stages()[$k], $r['n'], $r['v'], $r['p'] . '%', round($r['w'], 2)]);
    if (in_array($period, ['month', 'last_month'], true) && array_filter((array)($goals['team'] ?? []))) { $put([]); $put([t('أهداف %s', $ym)]); foreach (['won' => t('صفقات مكسوبة'), 'value' => t('قيمة المبيعات'), 'contacts' => t('مرات التواصل')] as $k => $l) if (!empty($goals['team'][$k])) $put([$l, $goals['team'][$k], $tot[$k]]); }
    if ($camp['err']) { $put([]); $put([$camp['err']]); }
    if ($camp['rows']) { $put([]); $put([t('الحملات الإعلانية')]); $put([t('الحملة'), t('الصرف'), t('العملة'), t('عملاء'), t('صفقات مكسوبة'), t('المبيعات'), t('تكلفة العميل'), t('العائد') . ' %']);
        foreach ($camp['rows'] as $c) $put([$c['name'], round($c['spend'], 2), $c['cur'], $c['leads'], $c['won'], $c['value'], $c['cpl'] !== null ? round($c['cpl'], 2) : '', $c['roi'] !== null && $c['value'] > 0 ? round($c['roi']) : '']); }
    fclose($o); exit;
}

render(t('تقارير المبيعات'), 'crm_reports', function () use ($pq, $cf, $ct, $sales, $commBy, $nmBy, $prev, $prevT, $lcl, $from, $to, $wonOpen, $fcM, $sDays, $noCon, $rows, $tot, $goals, $period, $canManage, $ym, $openDeals, $openVal, $closing, $limit, $srcRows, $links, $cur, $today, $uid, $fc, $lostRows, $coupons, $camp, $cycle, $comm, $bPlan, $bNotes) {
    $periods = ['month' => t('هذا الشهر'), 'last_month' => t('الشهر الماضي'), '7d' => t('آخر 7 أيام'), '30d' => t('آخر 30 يومًا'), 'quarter' => t('هذا الربع'), 'year' => t('هذه السنة')]; $perL = $periods[$period] ?? t('من %s إلى %s', $cf, $ct);
    $money = function ($v, int $d = 0) use ($cur) { return '<bdi>' . e(trim(number_format((float)$v, $d) . ' ' . $cur)) . '</bdi>'; };
    $h2 = function (string $ic, string $t, string $sub = '') { return '<h2 class="font-semibold text-ink-900 mb-1 flex items-center gap-1.5">' . ui_icon($ic, 'w-4 h-4 shrink-0 text-brand-600') . e($t) . ($sub !== '' ? ' <span class="text-xs text-ink-500 font-normal">' . e($sub) . '</span>' : '') . '</h2>'; };
    $delta = function (string $k, $now) use ($prev, $prevT) { $p = (float)$prev[$k]; if (!$p && !(float)$now) return ''; $d = $p ? round(((float)$now - $p) / $p * 100) : null; // لا نسبة من صفر
        return '<small class="rp-dl' . ($d === null || $d == 0 ? '' : ($d > 0 ? ' up' : ' dn')) . '" title="' . e($prevT) . '">' . ($d === null ? e(t('لا شيء في الفترة السابقة')) : '<bdi dir="ltr">' . ($d > 0 ? '+' : '') . $d . '%</bdi> ' . e(t('عن الفترة السابقة'))) . '</small>'; };
    $isMonth = in_array($period, ['month', 'last_month'], true);
    $bar = function ($val, $goal) {
        if (!$goal) return '';
        $pc = (int)round($val / $goal * 100);
        return '<div class="h-1.5 rounded-full bg-ink-100 mt-1 overflow-hidden" aria-hidden="true"><div class="h-full rounded-full ' . ($pc >= 100 ? 'bg-lime-500' : ($pc >= 60 ? 'bg-brand-500' : 'bg-amber-400')) . '" style="width:' . min(100, $pc) . '%"></div></div><div class="text-[11px] text-ink-500 mt-0.5">' . e(t('%s من هدف %s', $pc . '%', number_format($goal))) . '</div>';
    };
    $tg = $goals['team'] ?? [];
    ?>
    <header class="ui-head">
      <div><p><?= e(crm_sees_all() ? t('أداء الفريق والمصادر والحملات والعمولات في الفترة المختارة.') : t('أرقامك في الفترة المختارة. تقارير الشركة كلها لمدير العملاء.')) ?></p></div>
      <?php pa_start(); ?><div class="flex flex-wrap gap-2 no-print"><?php if ($canManage && $period === 'month'): ?><button type="button" class="btn-ghost" id="rp-goals-b" aria-expanded="false" aria-controls="rp-goals"><?= ui_icon('chart', 'w-4 h-4') ?><?= e(t('الأهداف الشهرية')) ?></button><?php endif; ?>
      <?php if ($canManage): ?><a href="<?= e(url('crm_reports', $pq + ['export' => 'csv'])) ?>" class="btn-ghost" download><?= ui_icon('download', 'w-4 h-4') ?>CSV</a><?php endif; ?>
      <button type="button" class="btn-ghost" id="rp-print"><?= ui_icon('file', 'w-4 h-4') ?><?= e(t('طباعة أو PDF')) ?></button></div><?php pa_end(); ?>
    </header>
    <nav class="ui-tabs" aria-label="<?= e(t('الفترة')) ?>"><?php foreach ($periods as $k => $v): ?><a href="<?= e(url('crm_reports', ['period' => $k])) ?>"<?= $k === $period ? ' class="on" aria-current="page"' : '' ?>><?= e($v) ?></a><?php endforeach; ?><button type="button" popovertarget="rp-cp"<?= $period === 'custom' ? ' class="on" aria-current="page"' : '' ?>><?= e($period === 'custom' ? $perL : t('فترة أخرى')) ?></button></nav>
    <form id="rp-cp" popover method="get" action="index.php" class="m-0 w-[min(320px,92vw)] rounded-2xl border border-ink-200 bg-white p-4 shadow-2xl space-y-3 text-sm" data-no-ajax><input type="hidden" name="p" value="crm_reports"><input type="hidden" name="period" value="custom">
      <label class="block"><span class="label"><?= e(t('من تاريخ')) ?></span><input type="date" name="from" class="input" required value="<?= e($cf ?: $lcl($from)) ?>"></label>
      <label class="block"><span class="label"><?= e(t('إلى تاريخ')) ?></span><input type="date" name="to" class="input" required value="<?= e($ct ?: min($lcl($to, -1), $today)) ?>"></label>
      <button class="btn-primary w-full justify-center"><?= e(t('عرض')) ?></button></form>

    <div class="ui-kpis sl-k5">
      <?php $kt = $sales ? 'a href="#won"' : 'div'; $ke = $sales ? 'a' : 'div'; ?><<?= $kt ?> class="ui-kpi"><b class="text-lime-700"><?= number_format($tot['won']) ?></b><span><?= e(t('صفقات مكسوبة')) ?></span><?= $delta('won', $tot['won']) ?><?= $isMonth ? $bar($tot['won'], $tg['won'] ?? 0) : '' ?></<?= $ke ?>>
      <<?= $kt ?> class="ui-kpi"><b><?= $money($tot['value']) ?></b><span><?= e(t('قيمة المبيعات')) ?></span><?= $delta('value', $tot['value']) ?><?= $isMonth ? $bar($tot['value'], $tg['value'] ?? 0) : '' ?></<?= $ke ?>>
      <div class="ui-kpi"><b><?= number_format($tot['contacts']) ?></b><span><?= e(t('مرات التواصل')) ?></span><?= $delta('contacts', $tot['contacts']) ?><?= $isMonth ? $bar($tot['contacts'], $tg['contacts'] ?? 0) : '' ?></div>
      <div class="ui-kpi"><b><?= $money($openVal) ?></b><span><?= e(t('صفقات مفتوحة الآن: %s', number_format((int)$openDeals))) ?></span></div>
      <a class="ui-kpi" href="<?= e(url('prospects', ['stat' => 'late'] + (crm_sees_all() ? [] : ['owner' => $uid]))) ?>"><b class="<?= $tot['overdue'] ? 'text-amber-700' : '' ?>"><?= number_format($tot['overdue']) ?></b><span><?= e(t('متابعات متأخرة · العملاء المفتوحون: %s', number_format($tot['open']))) ?></span></a>
    </div>

    <?php if ($wonOpen): ?><p class="text-sm text-amber-700 mb-4"><?= e(t('عملاء في مرحلة الكسب وصفقاتهم ما زالت مفتوحة: %s. أغلق الصفقة من نافذة العميل لتُحسب في المبيعات.', number_format($wonOpen))) ?> <a class="underline" href="<?= e(url('prospects', ['stage' => 'won'])) ?>"><?= e(t('افتحهم')) ?></a></p><?php endif; ?>

    <?php if ($canManage && $isMonth): ?>
    <form id="rp-goals" method="post" class="hidden card p-4 mb-5 space-y-3"><?= csrf_field() ?><input type="hidden" name="action" value="goals"><input type="hidden" name="ym" value="<?= e($ym) ?>">
      <div class="font-semibold text-ink-900"><?= e(t('أهداف %s', $ym)) ?></div>
      <div class="overflow-x-auto"><table class="t-stack sl-tb w-full text-sm"><thead><tr class="text-xs text-ink-500"><th scope="col" class="text-start py-1"></th><th scope="col"><?= e(t('صفقات مكسوبة')) ?></th><th scope="col"><?= e(t('قيمة المبيعات')) ?></th><th scope="col"><?= e(t('مرات التواصل')) ?></th></tr></thead><tbody>
        <tr><td class="py-1 font-medium"><?= e(t('الفريق كله')) ?></td><?php foreach (['won', 'value', 'contacts'] as $k): ?><td class="px-1" data-l="<?= e(['won' => t('صفقات مكسوبة'), 'value' => t('قيمة المبيعات'), 'contacts' => t('مرات التواصل')][$k]) ?>"><input class="input !py-1 text-sm" name="team_<?= $k ?>" aria-label="<?= e(t('الفريق كله') . ' · ' . ['won' => t('صفقات مكسوبة'), 'value' => t('قيمة المبيعات'), 'contacts' => t('مرات التواصل')][$k]) ?>" inputmode="numeric" dir="ltr" value="<?= e((string)($tg[$k] ?? '')) ?>"></td><?php endforeach; ?></tr>
        <?php foreach ($rows as $r): if (!$r['id'] || !empty($r['gone'])) continue; $ug = $goals['users'][$r['id']] ?? []; ?><tr><td class="py-1"><?= e($r['name']) ?></td><?php foreach (['won', 'value', 'contacts'] as $k): ?><td class="px-1" data-l="<?= e(['won' => t('صفقات مكسوبة'), 'value' => t('قيمة المبيعات'), 'contacts' => t('مرات التواصل')][$k]) ?>"><input class="input !py-1 text-sm" name="u[<?= (int)$r['id'] ?>][<?= $k ?>]" aria-label="<?= e($r['name'] . ' · ' . ['won' => t('صفقات مكسوبة'), 'value' => t('قيمة المبيعات'), 'contacts' => t('مرات التواصل')][$k]) ?>" inputmode="numeric" dir="ltr" value="<?= e((string)($ug[$k] ?? '')) ?>"></td><?php endforeach; ?></tr><?php endforeach; ?>
      </tbody></table></div>
      <button class="btn-primary"><?= e(t('حفظ الأهداف')) ?></button>
    </form>
    <?php endif; ?>

    <?php if (!$tot['won'] && !$tot['value'] && !(int)$openDeals && !$cycle['n']): ?>
    <section class="card p-5 mb-5 text-center"><b class="block text-ink-900"><?= e(t('لا توجد صفقات مسجلة في هذه الفترة')) ?></b><p class="text-sm text-ink-500 my-2"><?= e(t('سجّل صفقة لأحد عملائك، فتظهر المبيعات والترتيب ومدة البيع هنا.')) ?></p><button type="button" class="btn-primary inline-flex" data-rp-deal><?= ui_icon('wallet', 'w-4 h-4') ?><?= e(t('سجّل صفقة')) ?></button></section>
    <?php endif; ?>
    <?php // #96 لوحة المتصدرين + #94 سرعة الدورة
      $lb = array_values(array_filter($rows, function ($r) { return (int)$r['id'] > 0; })); /* «بدون مسؤول» ليس متسابقًا */ usort($lb, function ($a, $b) { return $b['value'] <=> $a['value'] ?: $b['won'] <=> $a['won'] ?: $b['contacts'] <=> $a['contacts']; });
      $medal = ['text-amber-500 bg-amber-50 border-amber-200', 'text-ink-500 bg-ink-50 border-ink-200', 'text-orange-600 bg-orange-50 border-orange-200']; ?>
    <?php $rank = array_filter($lb, function ($r) { return (float)$r['value'] > 0 || (int)$r['won'] > 0 || (int)$r['contacts'] > 0; }); $twoC = $rank || $cycle['n']; // لا ترتيب والجميع عند الصفر ?>
    <?php if ($twoC): ?><div class="grid lg:grid-cols-[1.4fr_1fr] gap-4 mb-5">
      <section class="card p-4" id="lb"><div class="flex items-center gap-2 mb-3"><b class="text-ink-900 inline-flex items-center gap-1.5"><?= ui_icon('trophy', 'w-4 h-4 text-amber-500') ?><?= e(t('ترتيب الفريق')) ?></b><span class="text-xs text-ink-500"><?= e($perL) ?></span></div>
        <?php if (!$rank): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد مبيعات ولا تواصل منسوب إلى عضو في هذه الفترة.')) ?></p><?php endif; $lb = array_values($rank); // من له نشاط فقط، والبقية في الجدول ?>
        <div class="space-y-2"><?php $mx = max(1, (float)($lb[0]['value'] ?? 0), 1); foreach (array_slice($lb, 0, 8) as $i => $r): $cup = $i < 3 && ((float)$r['value'] > 0 || (int)$r['won'] > 0); // لا كأس بلا بيع ?>
          <div class="flex items-center gap-3 rounded-xl border px-3 py-2 <?= $cup ? $medal[$i] : 'border-ink-100' ?>">
            <span class="w-7 h-7 rounded-full grid place-items-center text-sm font-bold <?= $cup ? 'bg-white' : 'bg-ink-100 text-ink-500' ?>"><?= $cup ? ui_icon('trophy', 'w-4 h-4') : $i + 1 ?></span>
            <span class="flex-1 min-w-0"><span class="flex flex-wrap items-center gap-x-2"><b class="text-sm text-ink-900" dir="auto"><?php if ($cup): ?><span class="sr-only"><?= $i + 1 ?>. </span><?php endif; ?><?= e($r['name']) ?></b><span class="text-[11px] text-ink-500"><?= e(t('صفقات: %s · تواصل: %s', (int)$r['won'], (int)$r['contacts'])) ?></span></span>
              <span class="block h-1.5 mt-1 rounded-full bg-white/70 overflow-hidden"><span class="block h-full rounded-full bg-brand-500" style="width:<?= (float)$r['value'] > 0 ? max(3, round((float)$r['value'] / $mx * 100)) : 0 ?>%"></span></span></span>
            <b class="text-sm tabular-nums text-ink-900"><?= $money($r['value']) ?></b>
          </div><?php endforeach; ?></div></section>
      <section class="card p-4" id="cycle"><b class="text-ink-900 inline-flex items-center gap-1.5 mb-1"><?= ui_icon('timer', 'w-4 h-4 text-brand-600') ?><?= e(t('مدة البيع')) ?></b>
        <p class="text-[11px] text-ink-500 mb-3"><?= e(t('عدد الأيام من تسجيل العميل حتى كسب صفقته، للصفقات المكسوبة في هذه الفترة.')) ?></p>
        <?php if (!$cycle['n']): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد صفقات مكسوبة في هذه الفترة.')) ?></p><?php else: ?>
          <div class="grid grid-cols-3 gap-2 mb-3 text-center"><?php foreach ([[t('المتوسط'), round($cycle['avg'], 1)], [t('الوسيط'), $cycle['med']], [t('الأسرع / الأبطأ'), (int)$cycle['max'] === 0 ? t('اليوم نفسه') : $cycle['min'] . ' / ' . $cycle['max']]] as [$k, $v]): ?><div class="rounded-xl bg-ink-50 p-2"><div class="text-[11px] text-ink-500"><?= e($k) ?></div><div class="text-xl font-bold text-ink-900"><?= e((string)$v) ?></div><div class="text-[10px] text-ink-500"><?= e(t('بالأيام')) ?></div></div><?php endforeach; ?></div>
          <div class="space-y-1 text-xs"><?php foreach ($cycle['src'] as $c): ?><div class="flex items-center gap-2"><span class="flex-1 truncate"><?= e(crm_sources()[$c['src']] ?? $c['src']) ?></span><span class="text-ink-500"><?= e(t('الصفقات: %s', $c['n'])) ?></span><b><?= e(round($c['avg'], 1) < 0.1 ? t('اليوم نفسه') : (floor($c['avg']) == $c['avg'] ? act_days((int)$c['avg']) : t('%s يوم', round($c['avg'], 1)))) ?></b></div><?php endforeach; ?></div>
        <?php endif; ?></section>
    </div><?php endif; ?>

    <div class="card overflow-x-auto mb-5">
      <table class="t-stack sl-tb w-full text-sm min-w-[860px]" data-top="10">
        <thead><tr class="text-xs text-ink-500 border-b border-ink-100"><th scope="col" class="text-start p-3"><?= e(t('الموظف')) ?></th><th scope="col"><?= e(t('عملاء جدد')) ?></th><th scope="col"><?= e(t('تواصل')) ?></th><th scope="col"><?= e(t('مكالمات (أُجيب عنها)')) ?></th><th scope="col"><?= e(t('صفقات مكسوبة')) ?></th><th scope="col"><?= e(t('القيمة')) ?></th><th scope="col" title="<?= e(t('الوسيط: نصف العملاء تم التواصل معهم أسرع من ذلك')) ?>"><?= e(t('سرعة أول رد')) ?></th><th scope="col"><?= e(t('متأخرة')) ?></th><th scope="col" title="<?= e(t('عدد مرات كشف البيانات من Apollo')) ?>"><?= e(t('كشف Apollo')) ?></th></tr></thead>
        <tbody>
        <?php $idle = array_filter($rows, function ($r) use ($noCon, $goals) { return !$r['leads'] && !$r['contacts'] && !$r['calls'] && !$r['won'] && !(float)$r['value'] && !$r['overdue'] && !$r['reveals'] && empty($noCon[$r['id']]) && !array_filter((array)($goals['users'][$r['id']] ?? [])); }); if (count($idle) < 2 || count($idle) === count($rows)) $idle = []; // عضو له هدف يبقى ظاهرًا
        foreach (array_diff_key($rows, $idle) as $r): $ug = $goals['users'][$r['id']] ?? []; $conv = $r['leads'] ? round($r['cwon'] / $r['leads'] * 100) : null; ?>
          <tr class="border-b border-ink-50 align-top">
            <td class="p-3 font-medium text-ink-900"><?= e($r['name']) ?><?php if ($conv !== null): ?><div class="text-[11px] text-ink-500 font-normal"><?= e(t('نسبة الكسب من عملاء الفترة: %s', $conv . '%')) ?></div><?php endif; ?></td>
            <td data-l="<?= e(t('عملاء جدد')) ?>" class="text-center p-2"><?php if ($r['leads']): ?><a class="hover:underline" href="<?= e(url('prospects', ['stat' => 'noimp', 'owner' => (int)$r['id'], 'from' => $lcl($from), 'to' => $lcl($to, -1)])) ?>"><?= (int)$r['leads'] ?></a><?php else: ?>0<?php endif; ?></td>
            <td data-l="<?= e(t('تواصل')) ?>" class="text-center p-2"><?= (int)$r['contacts'] ?><?= $isMonth ? $bar($r['contacts'], $ug['contacts'] ?? 0) : '' ?></td>
            <td data-l="<?= e(t('مكالمات (أُجيب عنها)')) ?>" class="text-center p-2"><?= (int)$r['calls'] ?> <span class="text-ink-500">(<?= (int)$r['answered'] ?>)</span></td>
            <td data-l="<?= e(t('صفقات مكسوبة')) ?>" class="text-center p-2 <?= $r['won'] ? 'font-semibold text-lime-700' : 'text-ink-500' ?>"><?= (int)$r['won'] ?><?= $isMonth ? $bar($r['won'], $ug['won'] ?? 0) : '' ?></td>
            <td data-l="<?= e(t('القيمة')) ?>" class="text-center p-2"><?= $money($r['value']) ?><?= $isMonth ? $bar($r['value'], $ug['value'] ?? 0) : '' ?></td>
            <td data-l="<?= e(t('سرعة أول رد')) ?>" class="text-center p-2 <?= $r['resp'] !== null && $r['resp'] > 1440 ? 'text-red-600' : '' ?>"><?= $r['resp'] === null && !empty($noCon[$r['id']]) ? '<span class="text-xs text-ink-500">' . e(t('لم يُتواصل معهم: %s', number_format((int)$noCon[$r['id']]))) . '</span>' : e(fmt_minutes($r['resp'])) . (!empty($noCon[$r['id']]) ? '<div class="text-[11px] text-ink-500">' . e(t('لم يُتواصل معهم: %s', number_format((int)$noCon[$r['id']]))) . '</div>' : '') ?></td>
            <td data-l="<?= e(t('متأخرة')) ?>" class="text-center p-2 <?= $r['overdue'] ? 'text-amber-700 font-semibold' : 'text-ink-500' ?>"><?php if ($r['overdue']): ?><a class="hover:underline" href="<?= e(url('prospects', ['stat' => 'late', 'owner' => (int)$r['id']])) ?>"><?= (int)$r['overdue'] ?></a><?php else: ?>0<?php endif; ?></td>
            <td data-l="<?= e(t('كشف Apollo')) ?>" class="text-center p-2"><?= (int)$r['reveals'] ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="9"><div class="ds-state"><b class="ds-state-title"><?= e(t('لا توجد بيانات في هذه الفترة')) ?></b><p class="ds-state-text"><?= e(t('اختر فترة أخرى، أو سجّل تواصلك مع العملاء لتظهر الأرقام.')) ?></p></div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if (!empty($idle)): ?><details class="-mt-3 mb-5 text-sm"><summary class="cursor-pointer text-ink-600 py-2"><?= e(t('أعضاء بلا نشاط في هذه الفترة: %s', count($idle))) ?></summary><p class="text-ink-700" dir="auto"><?= e(implode(lang() === 'ar' ? '، ' : ', ', array_column($idle, 'name'))) ?></p></details><?php endif; ?>
    <p class="text-[11px] text-ink-500 -mt-3 mb-5"><?= e(t('«تواصل»: المكالمات ورسائل واتساب والبريد والاجتماعات المسجّلة. «سرعة أول رد»: من إضافة العميل حتى أول تواصل معه من أي زميل، وتُنسب إلى مسؤول العميل. حد الكشف اليومي لكل موظف: %s.', $limit)) ?></p>

    <?php if ($srcRows): $srcL = crm_sources(); $best = 0; $locDay = function (string $d, int $s = 0) { return (new DateTime($d))->modify($s . ' seconds')->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d'); }; foreach ($srcRows as $r) if ($r['n'] >= 3) $best = max($best, $r['w'] / $r['n']); ?>
    <div class="card p-4 mb-5"><div class="font-semibold text-ink-900 mb-1"><?= e(t('مصادر العملاء')) ?></div>
      <p class="text-[11px] text-ink-500 mb-3"><?= e(t('من أين جاء العملاء المسجّلون في هذه الفترة، وكم منهم أصبح عميلًا فعليًا. ركّز على المصدر الأعلى نسبة.')) ?></p>
      <?php $ours = ['manual' => 1, 'import' => 1, 'reveal' => 1, 'tender' => 1]; usort($srcRows, function ($a, $b) use ($ours) { return isset($ours[$a['source']]) <=> isset($ours[$b['source']]) ?: $b['n'] <=> $a['n']; }); $grp = null; ?>
      <div class="space-y-2"><?php $mx = max(array_column($srcRows, 'n')); foreach ($srcRows as $r): $g = isset($ours[$r['source']]) ? 1 : 0; if ($g !== $grp): $grp = $g; ?><b class="block text-xs text-ink-600 pt-1"><?= e($g ? t('أضفناهم نحن') : t('تواصلوا معنا')) ?> · <?= number_format(array_sum(array_map(function ($x) use ($ours, $g) { return (isset($ours[$x['source']]) ? 1 : 0) === $g ? (int)$x['n'] : 0; }, $srcRows))) ?></b><?php endif; $conv = $r['n'] ? $r['w'] / $r['n'] : 0; ?>
        <div class="sl-bar grid rp-srcg items-center gap-3 text-sm">
          <a class="text-ink-800 hover:underline" href="<?= e(url('prospects', ['src' => $r['source'], 'from' => $locDay($from), 'to' => $locDay($to, -1)])) ?>" title="<?= e(t('عملاء هذا المصدر في الفترة نفسها')) ?>"><?= e($srcL[$r['source']] ?? $r['source']) ?></a>
          <div class="h-2.5 rounded-full bg-ink-100 overflow-hidden"><div class="h-full rounded-full bg-brand-500/80" style="width:<?= max(3, round($r['n'] / $mx * 100)) ?>%"></div></div>
          <span class="text-ink-600 text-xs"><?= e(t('العملاء: %s', (int)$r['n'])) ?></span>
          <span class="text-xs font-semibold <?= $r['n'] >= 3 && $conv === $best && $best > 0 ? 'text-lime-700' : 'text-ink-700' ?>"><?= round($conv * 100) ?>%<?= $r['n'] >= 3 && $conv === $best && $best > 0 ? ' · ' . e(t('الأفضل')) : '' ?></span>
          <span class="hidden sm:block text-xs text-ink-500 text-end"><?= (float)$r['v'] ? $money($r['v']) : '' ?></span>
        </div>
      <?php endforeach; ?></div>
      <p class="text-[11px] text-ink-500 mt-2"><?= e(t('النسبة: من كسبنا صفقته من عملاء المصدر. «الأفضل» يُحسب للمصادر التي فيها 3 عملاء أو أكثر.')) ?></p>
    </div>
    <?php endif; ?>

    <div class="grid md:grid-cols-2 gap-4 mb-5">
      <div class="card p-4"><div class="font-semibold text-ink-900"><?= e(t('الإيراد المتوقع')) ?> <b class="text-brand-700 ms-1"><?= $money($fc['total']) ?></b></div>
        <p class="text-[11px] text-ink-500 mb-2"><?= e(t('قيمة كل عميل مفتوح الآن × احتمال مرحلته. تُعدَّل الاحتمالات من «المصادر والإعدادات»، قسم «سرعة الرد والتوزيع».')) ?></p>
        <?php foreach ($fc['rows'] as $k => $r): ?>
          <div class="flex items-center gap-2 text-sm py-1"><span class="w-24 text-ink-600"><?= e(crm_stages()[$k]) ?></span><span class="text-[11px] text-ink-500 w-24"><?= (int)$r['n'] ?> · <?= (int)$r['p'] ?>%</span><span class="flex-1 text-ink-500 text-xs"><?= e(number_format($r['v'])) ?></span><b class="text-ink-900"><?= e(number_format($r['w'])) ?></b></div>
        <?php endforeach; ?><?php if ($fc['nodeal']['n']): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('منها قيم مكتوبة على عملاء بلا صفقة مفتوحة: %s (العملاء: %s). لا تظهر في جدول الصفقات المفتوحة.', trim(number_format($fc['nodeal']['v']) . ' ' . $cur), number_format($fc['nodeal']['n']))) ?></p><?php endif; ?></div>
      <div class="card p-4"><div class="font-semibold text-ink-900 mb-2"><?= e(t('أسباب خسارة العملاء')) ?></div>
        <?php if (!$lostRows): ?><p class="text-xs text-ink-500"><?= e(t('لا توجد أسباب مسجّلة في هذه الفترة. عند نقل عميل إلى «%s» يُطلب السبب.', crm_stages()['lost'])) ?></p><?php endif; ?>
        <?php $lm = $lostRows ? max(array_column($lostRows, 'n')) : 1; $lr = crm_lost_reasons(true); foreach ($lostRows as $r): ?>
          <div class="grid grid-cols-[130px_1fr_40px] items-center gap-2 text-sm py-1"><span class="truncate text-ink-700"><?= e($lr[$r['lost_reason']] ?? $r['lost_reason']) ?></span><div class="h-2 rounded-full bg-ink-100 overflow-hidden"><div class="h-full bg-red-400 rounded-full" style="width:<?= round($r['n'] / $lm * 100) ?>%"></div></div><b class="text-end"><?= (int)$r['n'] ?></b></div>
        <?php endforeach; ?><?php if ($canManage): ?><a class="link text-xs inline-block mt-2 no-print t-touch" href="<?= e(url('crm_settings')) ?>#lost"><?= e(t('تعديل الأسباب')) ?></a><?php endif; ?></div>
      <div class="card p-4"><div class="font-semibold text-ink-900"><?= e(t('الصفقات المفتوحة حسب شهر الإغلاق')) ?></div>
        <p class="text-[11px] text-ink-500 mb-2"><?= e(t('المتوقع هو قيمة الصفقة × احتمال مرحلة العميل.')) ?></p>
        <?php $fcL = (int)$fcM['lostlead']['n']; unset($fcM['lostlead']); if (!array_sum(array_column($fcM, 'n'))): ?><p class="text-xs text-ink-500"><?= e(t('لا توجد صفقات مفتوحة. أضف صفقة بقيمة وموعد إغلاق من بطاقة العميل.')) ?></p>
        <?php else: ?><table class="rp-mini"><thead><tr><th scope="col"><?= e(t('الشهر')) ?></th><th scope="col"><?= e(t('صفقات')) ?></th><th scope="col"><?= e(t('القيمة')) ?></th><th scope="col"><?= e(t('المتوقع')) ?></th></tr></thead><tbody>
        <?php foreach ($fcM as $k => $r): if (!$r['n'] && !preg_match('/^\d/', (string)$k)) continue; ?><tr<?= $k === 'late' ? ' class="late"' : '' ?>><th scope="row"><?= e(['late' => t('فات موعدها'), 'later' => t('بعد ذلك'), 'none' => t('بلا موعد إغلاق')][$k] ?? date('m/Y', strtotime($k . '-01'))) ?></th><td><?= (int)$r['n'] ?></td><td><?= e(number_format($r['v'])) ?></td><td><b><?= e(number_format($r['w'])) ?></b></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
        <?php if ($fcL): ?><p class="text-xs mt-2"><a class="link" href="<?= e(url('prospects', ['stat' => 'openlost'])) ?>"><?= e(t('صفقات مفتوحة لعملاء خسرناهم: %s', $fcL)) ?></a> <span class="text-ink-500"><?= e(t('(خارج الجدول)')) ?></span></p><?php endif; ?></div>
      <div class="card p-4"><div class="font-semibold text-ink-900"><?= e(t('قمع المراحل ومدة البقاء')) ?></div>
        <p class="text-[11px] text-ink-500 mb-2"><?= e(t('لمن غادروا كل مرحلة خلال الفترة: كم منهم تقدّم وكم خسرناه، ومتوسط أيام بقائهم فيها.')) ?></p>
        <?php $sdM = $sDays ? max(array_column($sDays, 'days')) : 0; if (!$sDays): ?><p class="text-xs text-ink-500"><?= e(t('لم ينتقل أي عميل بين المراحل في هذه الفترة.')) ?></p><?php endif; ?>
        <?php foreach (crm_stages() as $k => $v): if (!isset($sDays[$k])) continue; $d = $sDays[$k]; ?><div class="rp-sd text-sm"><span class="truncate text-ink-700"><?= e($v) ?></span><?php if (count($sDays) > 1): ?><div class="h-2 rounded-full bg-ink-100 overflow-hidden"><div class="h-full bg-brand-500/80 rounded-full" style="width:<?= $sdM > 0 ? max(2, round($d['days'] / $sdM * 100)) : 2 ?>%"></div></div><?php else: ?><i></i><?php endif; ?><span class="text-end"><b><?= e($d['days'] < 1 ? t('أقل من يوم') : act_days((int)round($d['days']))) ?></b> <small class="text-ink-500"><?= e(t('العملاء: %s', (int)$d['n'])) ?></small></span><small class="rp-fn"><?= e(t('تقدّم %s · خسرنا %s', (int)$d['fw'] . ' (' . round($d['fw'] / $d['n'] * 100) . '%)', (int)$d['lost'])) ?></small></div><?php endforeach; ?></div>
    </div>

    <?php if ($links): ?>
    <div class="card p-4 mb-5"><div class="font-semibold text-ink-900 mb-1"><?= e(t('روابط المنشورات')) ?></div>
      <p class="text-[11px] text-ink-500 mb-3"><?= e(t('كل رابط متتبَّع وضعته في منشور: عدد النقرات، وعدد من سجّل من النموذج أو الحجز. الأرقام منذ إنشاء الرابط.') . (count($links) >= 100 ? ' ' . t('يظهر أحدث 100 رابط.') : '')) ?></p>
      <div class="overflow-x-auto"><table class="t-stack sl-tb w-full text-sm min-w-[560px]" data-top="10"><thead><tr class="text-xs text-ink-500 border-b border-ink-100"><th scope="col" class="text-start py-1.5"><?= e(t('المنشور')) ?></th><th scope="col"><?= e(t('نقرات')) ?></th><th scope="col"><?= e(t('عملاء')) ?></th><th scope="col"><?= e(t('صفقات مكسوبة')) ?></th><th scope="col"><?= e(t('نسبة التسجيل')) ?></th></tr></thead><tbody>
      <?php foreach ($links as $lk): ?><tr class="border-b border-ink-50"><td class="py-2 max-w-[320px]"><div class="truncate text-ink-800" dir="auto"><?= e($lk['label'] ?: $lk['url']) ?></div><div class="text-[11px] text-ink-500 truncate" dir="ltr"><?= e($lk['url']) ?></div></td>
        <td data-l="<?= e(t('نقرات')) ?>" class="text-center font-semibold"><?= (int)$lk['clicks'] ?></td><td data-l="<?= e(t('عملاء')) ?>" class="text-center"><?= (int)$lk['leads'] ?></td><td data-l="<?= e(t('صفقات مكسوبة')) ?>" class="text-center <?= $lk['won'] ? 'text-lime-700 font-semibold' : 'text-ink-500' ?>"><?= (int)$lk['won'] ?></td>
        <td data-l="<?= e(t('نسبة التسجيل')) ?>" class="text-center text-xs"><?= $lk['clicks'] ? round($lk['leads'] / $lk['clicks'] * 100) . '%' : '-' ?></td></tr><?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>

    <?php if ($coupons): ?>
    <div class="card p-4 mb-5"><div class="font-semibold text-ink-900 mb-1"><?= e(t('قسائم المنشورات')) ?></div>
      <p class="text-[11px] text-ink-500 mb-3"><?= e(t('من يكتب الرمز في تعليق أو رسالة ويُضاف إلى العملاء تُسجَّل عليه القسيمة. الأرقام منذ إنشاء القسيمة.')) ?></p>
      <div class="overflow-x-auto"><table class="t-stack sl-tb w-full text-sm min-w-[460px]" data-top="10"><thead><tr class="text-xs text-ink-500 border-b border-ink-100"><th scope="col" class="text-start py-1.5"><?= e(t('الرمز')) ?></th><th scope="col" class="text-start"><?= e(t('المنشور')) ?></th><th scope="col"><?= e(t('عملاء')) ?></th><th scope="col"><?= e(t('صفقات مكسوبة')) ?></th></tr></thead><tbody>
      <?php foreach ($coupons as $cp): ?><tr class="border-b border-ink-50"><td class="py-2 font-mono font-semibold" dir="ltr"><?= e($cp['code']) ?></td><td data-l="<?= e(t('المنشور')) ?>" class="max-w-[280px] truncate text-ink-600" dir="auto"><?= e($cp['label']) ?></td><td data-l="<?= e(t('عملاء')) ?>" class="text-center"><?= (int)$cp['leads'] ?></td><td data-l="<?= e(t('صفقات مكسوبة')) ?>" class="text-center <?= $cp['won'] ? 'text-lime-700 font-semibold' : 'text-ink-500' ?>"><?= (int)$cp['won'] ?></td></tr><?php endforeach; ?>
      </tbody></table></div></div>
    <?php endif; ?>

    <?php if ($canManage && ($camp['rows'] || $camp['err'])): ?>
    <section class="card p-4 mb-5" id="camps"><div class="font-semibold text-ink-900 mb-1 inline-flex items-center gap-1.5"><?= ui_icon('megaphone', 'w-4 h-4 text-brand-600') ?><?= e(t('عملاء الإعلانات والعائد')) ?></div>
      <p class="text-[11px] text-ink-500 mb-3"><?= e(t('الصرف على كل حملة، ومن سجّل منها، ومن اشترى. تكلفة العميل = الصرف ÷ العملاء. العائد = (المبيعات − الصرف) ÷ الصرف. الصرف بعملة الحساب الإعلاني والمبيعات بعملة الشركة، فالعائد دقيق عندما تكون العملتان واحدة.')) ?></p>
      <?php if ($camp['err']): ?><p class="text-xs text-red-600" role="alert"><?= e($camp['err']) ?></p><?php endif; ?>
      <div class="overflow-x-auto"><table class="t-stack sl-tb w-full text-sm min-w-[720px]" data-top="10"><thead><tr class="text-xs text-ink-500 border-b border-ink-100"><th scope="col" class="text-start py-1.5"><?= e(t('الحملة')) ?></th><th scope="col"><?= e(t('الصرف')) ?></th><th scope="col"><?= e(t('عملاء')) ?></th><th scope="col"><?= e(t('تكلفة العميل')) ?></th><th scope="col"><?= e(t('صفقات مكسوبة')) ?></th><th scope="col"><?= e(t('تكلفة البيعة')) ?></th><th scope="col"><?= e(t('المبيعات')) ?></th><th scope="col"><?= e(t('العائد')) ?></th></tr></thead><tbody>
      <?php foreach ($camp['rows'] as $c): ?><tr class="border-b border-ink-50"><td class="py-2 max-w-[260px]"><span class="inline-flex items-center gap-1.5 min-w-0"><?= platform_icon($c['pf'], 'w-4 h-4') ?><span class="truncate" dir="auto"><?= e($c['name']) ?></span></span></td>
        <td data-l="<?= e(t('الصرف')) ?>" class="text-center tabular-nums"><?= e(number_format($c['spend'], 2)) ?> <span class="text-[10px] text-ink-500"><?= e($c['cur']) ?></span></td><td data-l="<?= e(t('عملاء')) ?>" class="text-center"><?= $c['leads'] ?></td>
        <td data-l="<?= e(t('تكلفة العميل')) ?>" class="text-center tabular-nums"><?= $c['cpl'] !== null ? e(number_format($c['cpl'], 2)) : '-' ?></td><td data-l="<?= e(t('صفقات مكسوبة')) ?>" class="text-center <?= $c['won'] ? 'text-lime-700 font-semibold' : 'text-ink-500' ?>"><?= $c['won'] ?></td>
        <td data-l="<?= e(t('تكلفة البيعة')) ?>" class="text-center tabular-nums"><?= $c['cpw'] !== null ? e(number_format($c['cpw'], 2)) : '-' ?></td><td data-l="<?= e(t('المبيعات')) ?>" class="text-center tabular-nums"><?= e(number_format($c['value'])) ?></td>
        <td data-l="<?= e(t('العائد')) ?>" class="text-center font-bold <?= $c['roi'] === null || $c['value'] <= 0 ? 'text-ink-500 !font-normal text-xs' : ($c['roi'] >= 0 ? 'text-lime-700' : 'text-red-600') ?>"><?php if ($c['roi'] !== null && $c['value'] <= 0): ?><?= e($c['won'] ? t('الصفقات بلا قيمة') : t('لا مبيعات بعد')) ?><?php else: ?><span dir="ltr"><?= $c['roi'] === null ? '-' : (($c['roi'] > 0 ? '+' : '') . round($c['roi']) . '%') ?></span><?php endif; ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <p class="text-[11px] text-ink-500 mt-2"><?= e(t('يُربط العميل بحملته عند جلبه من نماذج الإعلانات في صفحة العملاء. المبيعات من قيمة الصفقات المكسوبة. تُحدَّث أرقام الصرف كل 10 دقائق.')) ?></p></section>
    <?php endif; ?>

    <?php if ($canManage && $camp['rows']): $bc = crm_bshift_cfg(); $blog = crm_bshift_log($camp['ids'] ?? null); $canSpend = can('ads.spend'); ?>
    <section class="card p-4 mb-5" id="bshift">
      <div class="flex flex-wrap items-center gap-2 mb-1"><b class="text-ink-900 inline-flex items-center gap-1.5"><?= ui_icon('route', 'w-4 h-4 text-lime-600') ?><?= e(t('نقل الميزانية إلى الحملات الرابحة')) ?></b>
        <button type="button" popovertarget="bsh-cfg" class="ms-auto btn-ghost !py-1 !text-xs no-print"><?= ui_icon('sliders', 'w-4 h-4') ?><?= e(t('القواعد')) ?></button></div>
      <p class="text-[11px] text-ink-500 mb-3"><?= e(t('حسابات ثابتة دون ذكاء اصطناعي: الحملة التي صرفت ولم تجلب عملاء أو كان عائدها سالبًا تنخفض ميزانيتها %s%%، ويذهب المبلغ إلى الحملات ذات العائد الأعلى بحد أقصى %s%% زيادة في المرة. لا يرتفع إجمالي الميزانية اليومية، ولا يُنفَّذ شيء دون موافقتك.', (int)$bc['step'], (int)$bc['step'])) ?></p>
      <form id="bsh-cfg" popover method="post" class="m-0 w-[min(360px,92vw)] rounded-2xl border border-ink-200 bg-white p-4 shadow-2xl space-y-2 text-sm"><?= csrf_field() ?><input type="hidden" name="action" value="bshift_cfg">
        <?php foreach ([['step', t('نسبة النقل في المرة (في المئة)'), 5, 50], ['min_spend', t('أقل صرف قبل الحكم على الحملة'), 0, 100000], ['win_roi', t('رابحة إذا زاد العائد على (في المئة)'), 0, 10000], ['lose_roi', t('خاسرة إذا قل العائد عن (في المئة)'), -100, 0], ['cap', t('سقف إجمالي الميزانية اليومية (0 = دون سقف)'), 0, 10000000]] as [$k, $lbl, $lo, $hi]): ?>
          <label class="flex items-center justify-between gap-2"><span class="text-xs text-ink-600"><?= e($lbl) ?></span><input name="<?= $k ?>" value="<?= e((string)$bc[$k]) ?>" min="<?= $lo ?>" max="<?= $hi ?>" type="number" step="any" class="input !mt-0 !py-1 !w-24 text-center text-sm" dir="ltr"></label>
        <?php endforeach; ?><button class="btn-primary !py-1.5 !text-xs w-full"><?= e(t('حفظ')) ?></button></form>
      <?php if (!$bPlan): ?>
        <div class="rounded-xl border border-dashed border-ink-200 p-4 text-sm text-ink-500 text-center"><?= e(t('لا توجد اقتراحات الآن: أداء الحملات جيد، أو لا تكفي البيانات بعد.')) ?></div>
      <?php else: ?>
      <form method="post" class="space-y-3" id="bsh-form"><?= csrf_field() ?><input type="hidden" name="action" value="bshift"><input type="hidden" name="sig" value="<?= e(crm_bshift_sig($bPlan)) ?>">
        <div class="overflow-x-auto"><table class="t-stack sl-tb w-full text-sm min-w-[640px]" data-no-sort><thead><tr class="text-xs text-ink-500 border-b border-ink-100"><th scope="col" class="w-8"></th><th scope="col" class="text-start py-1.5"><?= e(t('الحملة')) ?></th><th scope="col"><?= e(t('الميزانية اليومية')) ?></th><th scope="col"><?= e(t('السبب')) ?></th></tr></thead><tbody>
        <?php $dn = 0; $up = 0; foreach ($bPlan as $ch): $isUp = $ch['to'] > $ch['from']; if ($isUp) $up += $ch['to'] - $ch['from']; else $dn += $ch['from'] - $ch['to']; ?>
          <tr class="border-b border-ink-50"><td><input type="checkbox" name="pick[]" aria-label="<?= e(t('تحديد %s', $ch['name'])) ?>" value="<?= e($ch['id']) ?>" checked class="rounded" <?= $canSpend ? '' : 'disabled' ?>></td>
            <td class="py-2 max-w-[240px]"><span class="inline-flex items-center gap-1.5 min-w-0"><?= platform_icon($ch['pf'], 'w-4 h-4') ?><span class="truncate" dir="auto"><?= e($ch['name']) ?></span></span></td>
            <td data-l="<?= e(t('الميزانية اليومية')) ?>" class="text-center whitespace-nowrap tabular-nums"><span class="text-ink-500 line-through"><?= e(number_format($ch['from'], 2)) ?></span> <span class="mx-1 text-ink-300"><?= is_rtl() ? '←' : '→' ?></span> <b class="<?= $isUp ? 'text-lime-700' : 'text-red-600' ?>"><?= e(number_format($ch['to'], 2)) ?></b> <span class="text-[10px] text-ink-500"><?= e($ch['cur']) ?></span>
              <span class="ms-1 rounded-full px-1.5 text-[10px] font-semibold <?= $isUp ? 'bg-lime-100 text-lime-800' : 'bg-red-100 text-red-700' ?>"><?= $isUp ? '+' : '−' ?><?= e(number_format(abs($ch['to'] - $ch['from']), 2)) ?></span></td>
            <td data-l="<?= e(t('السبب')) ?>" class="text-xs text-ink-600" dir="auto"><?= e($ch['why']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
        <p class="text-xs text-ink-500"><?= e(t('التخفيض اليومي: %s، والزيادة اليومية: %s، والفرق المتوفر: %s.', number_format($dn, 2), number_format($up, 2), number_format(max(0, $dn - $up), 2))) ?></p>
        <?php if ($canSpend): ?><div class="flex flex-wrap items-center gap-3 no-print"><?= ads_spend_confirm(t('أوافق على تغيير الميزانية اليومية للحملات المحددة. يؤثر ذلك في الصرف الفعلي.')) ?><button class="btn-primary"><?= ui_icon('route', 'w-4 h-4') ?><?= e(t('تنفيذ النقل')) ?></button></div>
        <?php else: ?><p class="text-xs text-amber-700"><?= e(t('التنفيذ يحتاج إلى صلاحية الصرف على الإعلانات.')) ?></p><?php endif; ?>
      </form>
      <?php endif; ?>
      <?php if ($bNotes): ?><details class="mt-3 text-xs"><summary class="cursor-pointer text-ink-500"><?= e(t('حملات خارج الاقتراح (%s)', count($bNotes))) ?></summary><ul class="mt-2 space-y-1"><?php foreach ($bNotes as $nt): ?><li><b><?= e($nt['name']) ?>:</b> <span class="text-ink-500"><?= e($nt['why']) ?></span></li><?php endforeach; ?></ul></details><?php endif; ?>
      <?php if ($blog): ?><details class="mt-3 text-xs"><summary class="cursor-pointer text-ink-500"><?= e(t('سجل التغييرات')) ?></summary><div class="mt-2 space-y-2">
        <?php foreach (array_slice($blog, 0, 6) as $i => $lg): ?><div class="rounded-lg bg-ink-50 p-2"><div class="flex items-center gap-2"><b><?= e($lg['kind'] === 'undo' ? t('تراجع') : t('نقل')) ?></b><span class="text-ink-500"><?= e(fmt_date($lg['at'], 'd/m h:i A')) ?> · <?= e($lg['by']) ?></span>
          <?php if ($i === 0 && $lg['kind'] === 'apply' && $canSpend): ?><form method="post" class="ms-auto no-print" data-confirm="<?= e(t('هل تريد إعادة ميزانية هذه الحملات كما كانت؟')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="bshift_undo"><input type="hidden" name="at" value="<?= e((string)$lg['at']) ?>"><input type="hidden" name="confirm_spend" value="1"><button class="link"><?= e(t('تراجع')) ?></button></form><?php endif; ?></div>
          <?php foreach ($lg['items'] as $it): ?><div class="text-ink-600"><?= e($it['name']) ?>: <?= e(number_format($it['from'], 2)) ?> <?= is_rtl() ? '←' : '→' ?> <?= e(number_format($it['to'], 2)) ?></div><?php endforeach; ?></div><?php endforeach; ?>
      </div></details><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($sales): ?>
    <section class="card p-4 mb-5" id="won"><div class="flex items-center gap-2 mb-2"><b class="text-ink-900"><?= e(t('الصفقات المكسوبة')) ?></b><span class="text-xs text-ink-500"><?= e($perL) ?></span></div>
      <div class="overflow-x-auto"><table class="t-stack sl-tb w-full text-sm" data-top="10"><thead><tr class="text-xs text-ink-500 border-b border-ink-100"><th scope="col" class="text-start py-1.5"><?= e(t('العميل')) ?></th><th scope="col"><?= e(t('المسؤول')) ?></th><th scope="col"><?= e(t('المصدر')) ?></th><th scope="col"><?= e(t('تاريخ الكسب')) ?></th><th scope="col"><?= e(t('القيمة')) ?></th></tr></thead><tbody>
      <?php foreach (array_slice($sales, 0, 200) as $d): ?><tr class="border-b border-ink-50"><td class="py-2"><a class="hover:underline text-ink-900" href="<?= e(url('prospects', ['lead' => $d['id']])) ?>"><bdi><?= e($d['name'] ?: '-') ?></bdi></a><?php if ($d['company'] !== ''): ?> <span class="text-xs text-ink-500"><bdi><?= e($d['company']) ?></bdi></span><?php endif; ?></td>
        <td data-l="<?= e(t('المسؤول')) ?>" class="text-center"><bdi><?= e($nmBy[$d['o']] ?? '-') ?></bdi></td><td data-l="<?= e(t('المصدر')) ?>" class="text-center"><?= e(crm_sources()[$d['src']] ?? ($d['src'] ?: '-')) ?></td><td data-l="<?= e(t('تاريخ الكسب')) ?>" class="text-center tabular-nums"><?= e(fmt_date($d['at'], 'd/m/Y')) ?></td><td data-l="<?= e(t('القيمة')) ?>" class="text-center tabular-nums font-semibold"><?= $money($d['v']) ?></td></tr><?php endforeach; ?></tbody></table></div>
      <?php if (count($sales) > 200): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('يظهر أحدث 200 من %s صفقة. البقية في ملف CSV.', number_format(count($sales)))) ?></p><?php endif; ?></section>
    <?php endif; ?>

    <?php if ($rows): ?>
    <section class="card p-4 mb-5" id="comm"><div class="flex items-center gap-2 mb-1"><b class="text-ink-900 inline-flex items-center gap-1.5"><?= ui_icon('wallet', 'w-4 h-4 text-lime-600') ?><?= e(t('العمولات')) ?></b><span class="text-xs text-ink-500"><?= e($perL) ?></span></div>
      <p class="text-[11px] text-ink-500 mb-3"><?= e($canManage ? t('نسبة من قيمة المبيعات المكسوبة. حدّد نسبة عامة، ويمكنك تغييرها لأي موظف.') : t('عمولتك من قيمة مبيعاتك المكسوبة.')) ?></p>
      <?php if ($canManage): ?><form method="post" class="space-y-2"><?= csrf_field() ?><input type="hidden" name="action" value="comm"><?php endif; ?>
        <div class="overflow-x-auto"><table class="t-stack sl-tb w-full text-sm" data-no-sort><thead><tr class="text-xs text-ink-500 border-b border-ink-100"><th scope="col" class="text-start py-1.5"><?= e(t('الموظف')) ?></th><th scope="col"><?= e(t('المبيعات')) ?></th><th scope="col"><?= e(t('النسبة %')) ?></th><th scope="col"><?= e(t('العمولة')) ?></th></tr></thead><tbody>
        <?php $ctot = 0; foreach ($rows as $r): $rate = isset($comm['users'][$r['id']]) ? (float)$comm['users'][$r['id']] : (float)$comm['def']; $cv = (float)($commBy[$r['id']] ?? 0); $eff = (float)$r['value'] > 0 ? round($cv / (float)$r['value'] * 100, 2) : $rate; $ctot += $cv; ?>
          <tr class="border-b border-ink-50"><td class="py-1.5"><?= e($r['name']) ?></td><td data-l="<?= e(t('المبيعات')) ?>" class="text-center tabular-nums"><?= $money($r['value']) ?></td>
            <td data-l="<?= e(t('النسبة %')) ?>" class="text-center"><?php if ($canManage): ?><input name="rate[<?= (int)$r['id'] ?>]" aria-label="<?= e(t('نسبة عمولة %s', $r['name'])) ?>"<?= !empty($r['gone']) ? ' disabled' : '' ?> value="<?= isset($comm['users'][$r['id']]) ? e((string)$comm['users'][$r['id']]) : '' ?>" placeholder="<?= e((string)$comm['def']) ?>" class="input !mt-0 !py-1 !w-20 text-center text-sm" inputmode="decimal" dir="ltr"><?php if (abs($eff - $rate) > 0.01): ?><div class="text-[11px] text-ink-500 mt-0.5"><?= e(t('المطبَّق في الفترة: %s', $eff . '%')) ?></div><?php endif; ?><?php else: ?><?= e((string)$eff) ?>%<?php endif; ?></td>
            <td data-l="<?= e(t('العمولة')) ?>" class="text-center font-semibold tabular-nums text-lime-700"><?= $money($cv, 2) ?></td></tr>
        <?php endforeach; ?>
          <tr><td class="py-2 font-semibold"><?= e(t('الإجمالي')) ?></td><td class="sl-hm"></td><td class="sl-hm"></td><td class="text-center font-bold tabular-nums"><?= $money($ctot, 2) ?></td></tr></tbody></table></div>
        <?php if ($canManage): ?><div class="flex flex-wrap items-center gap-2 text-sm no-print"><label class="flex items-center gap-2"><?= e(t('النسبة العامة')) ?> <input name="def" value="<?= e((string)$comm['def']) ?>" class="input !mt-0 !py-1 !w-20 text-center" inputmode="decimal" dir="ltr">%</label><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ النسب')) ?></button></div><label class="flex items-center gap-2 text-xs text-ink-600 min-h-[2rem] no-print"><input type="checkbox" name="all_months" value="1" class="w-4 h-4"><?= e(t('طبّق النسب الجديدة على الأشهر السابقة أيضًا')) ?></label><p class="text-xs text-ink-500 no-print"><?= e(t('دون هذا الخيار تسري النسبة الجديدة من الشهر الجاري، وتبقى عمولات الأشهر السابقة كما هي.')) ?></p></form><?php endif; ?></section>
    <?php endif; ?>

    <?php if ($closing): ?>
    <div class="card p-4"><div class="font-semibold text-ink-900 mb-2"><?= e(t('صفقات متوقع إغلاقها خلال أسبوعين')) ?></div>
      <div class="divide-y divide-ink-100"><?php foreach ($closing as $d): ?><a href="<?= e(url('prospects', ['lead' => (int)$d['id']])) ?>" class="flex items-center gap-3 py-2 text-sm hover:bg-ink-50 px-1 rounded"><span class="flex-1 min-w-0 break-words"><b><bdi><?= e($d['title']) ?></bdi></b> · <bdi><?= e($d['name']) ?></bdi></span><span><?= $money($d['value']) ?></span><span class="text-xs <?= (string)$d['close_at'] < $today ? 'text-red-600' : 'text-ink-500' ?>"><?= e(date('d/m', strtotime((string)$d['close_at']))) . ((string)$d['close_at'] < $today ? ' · ' . e(t('فات موعدها')) : '') ?></span></a><?php endforeach; ?></div></div>
    <?php endif; ?>
    <dialog id="rp-deal" class="psx-dlg w-[min(480px,94vw)] p-0 shadow-2xl backdrop:bg-ink-900/40" aria-labelledby="rp-deal-t">
      <form class="p-5 space-y-3" data-no-ajax novalidate>
        <div class="flex items-center gap-2"><h2 id="rp-deal-t" class="font-semibold text-ink-900 flex-1"><?= e(t('سجّل صفقة')) ?></h2><button type="button" data-x class="p-2 rounded-xl hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
        <div class="relative"><label class="label" for="rp-dl-q"><?= e(t('العميل')) ?></label><input id="rp-dl-q" class="input" maxlength="80" autocomplete="off" dir="auto" role="combobox" aria-expanded="false" aria-controls="rp-dl-l" placeholder="<?= e(t('ابحث بالاسم أو الشركة أو الرقم')) ?>"><div id="rp-dl-l" role="listbox" class="hidden mt-1 max-h-48 overflow-y-auto rounded-xl border border-ink-200 bg-white divide-y divide-ink-100"></div></div>
        <label class="block"><span class="label"><?= e(t('اسم الصفقة')) ?></span><input name="title" class="input" maxlength="190" dir="auto"></label>
        <div class="grid grid-cols-2 gap-3"><label class="block"><span class="label"><?= e(t('القيمة')) ?></span><input name="value" class="input" inputmode="decimal" dir="ltr" maxlength="20"></label>
          <label class="block"><span class="label"><?= e(t('الحالة')) ?></span><select name="status" class="input"><?php foreach (crm_deal_statuses() as $k => $l): if (in_array($k, ['lost', 'skip'], true)) continue; ?><option value="<?= $k ?>"<?= $k === 'open' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label></div>
        <label class="block" data-cl><span class="label"><?= e(t('موعد الإغلاق المتوقع (اختياري)')) ?></span><input type="date" name="close_at" class="input"></label>
        <p class="text-sm text-red-600" role="alert" data-err></p>
        <div class="flex justify-end gap-2"><button type="button" data-x class="btn-ghost"><?= e(t('إلغاء')) ?></button><button class="btn-primary"><?= e(t('حفظ')) ?></button></div>
      </form></dialog>
    <script<?= csp_nz() ?>>(function(){var d=document.getElementById('rp-deal'),T=<?= json_encode(['pick' => t('اختر العميل من القائمة.'), 'name' => t('اكتب اسم الصفقة.'), 'done' => t('سُجّلت الصفقة.'), 'none' => t('لا توجد نتائج'), 'err' => t('تعذّر الاتصال. أعد المحاولة.'), 'u' => url('crm_leads'), 'q' => url('crm_reports', ['ajax' => 'leads']), 'csrf' => csrf_token()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,f=d.querySelector('form'),q=document.getElementById('rp-dl-q'),l=document.getElementById('rp-dl-l'),er=d.querySelector('[data-err]'),id=0,n=0,tm;
      var show=function(on){l.classList.toggle('hidden',!on);q.setAttribute('aria-expanded',on);if(!on)q.removeAttribute('aria-activedescendant');};
      var mark=function(k){var o=[].slice.call(l.querySelectorAll('[role=option]'));if(!o.length)return;var i=o.findIndex(function(x){return x.getAttribute('aria-selected')==='true';});i=i<0?(k>0?0:o.length-1):(i+k+o.length)%o.length;o.forEach(function(x,y){x.setAttribute('aria-selected',String(y===i));x.classList.toggle('bg-ink-100',y===i);});q.setAttribute('aria-activedescendant',o[i].id);o[i].scrollIntoView({block:'nearest'});};
      q.addEventListener('keydown',function(e){var op=!l.classList.contains('hidden');if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(op)mark(e.key==='ArrowDown'?1:-1);else find();}else if(e.key==='Enter'&&op){var s=l.querySelector('[aria-selected=true]')||l.querySelector('[role=option]');e.preventDefault();if(s)s.click();}else if(e.key==='Escape'&&op){e.preventDefault();e.stopPropagation();show(false);}});
      f.status.addEventListener('change',function(){f.querySelector('[data-cl]').hidden=f.status.value!=='open';});
      try{var sy=sessionStorage.getItem('rpDeal');if(sy!==null){sessionStorage.removeItem('rpDeal');addEventListener('load',function(){scrollTo(0,+sy);if(window.fxToast)fxToast(T.done);});}}catch(z){}
      var find=function(){var m=++n;fetch(T.q+'&q='+encodeURIComponent(q.value.trim())).then(function(r){return r.json();}).then(function(j){if(m!==n)return;l.textContent='';(j.items||[]).forEach(function(x){var b=document.createElement('button');b.type='button';b.setAttribute('role','option');b.id='rp-o'+x.id;b.tabIndex=-1;b.setAttribute('aria-selected','false');b.className='block w-full text-start px-3 py-2 text-sm hover:bg-ink-50';b.dir='auto';b.textContent=x.name+(x.company?' · '+x.company:'');b.onclick=function(){id=+x.id;q.value=b.textContent;show(false);er.textContent='';if(!f.title.value)f.title.value=x.company||x.name;f.value.focus();};l.append(b);});if(!l.childElementCount){var p=document.createElement('p');p.className='px-3 py-2 text-sm text-ink-500';p.textContent=T.none;l.append(p);}show(true);}).catch(function(){er.textContent=T.err;});};
      document.querySelectorAll('[data-rp-deal]').forEach(function(b){b.onclick=function(){f.reset();f.querySelector('[data-cl]').hidden=false;id=0;er.textContent='';show(false);d.showModal();q.focus();};});
      q.addEventListener('input',function(){id=0;clearTimeout(tm);tm=setTimeout(find,250);});q.addEventListener('focus',function(){if(!id)find();});
      d.querySelectorAll('[data-x]').forEach(function(b){b.onclick=function(){d.close();};});
      f.addEventListener('submit',function(e){e.preventDefault();if(!id){er.textContent=T.pick;q.focus();return;}if(!f.title.value.trim()){er.textContent=T.name;f.title.focus();return;}var b=f.querySelector('button:not([type])'),x=new FormData();b.disabled=true;er.textContent='';
        Object.entries({_csrf:T.csrf,action:'deal_save',id:id,deal:0,title:f.title.value,value:f.value.value||0,status:f.status.value,close_at:f.status.value==='open'?f.close_at.value:''}).forEach(function(k){x.append(k[0],k[1]);});
        fetch(T.u,{method:'POST',body:x}).then(function(r){return r.json();}).then(function(j){if(j.ok){try{sessionStorage.setItem('rpDeal',scrollY);}catch(z){}location.reload();return;}b.disabled=false;er.textContent=j.error||T.err;}).catch(function(){b.disabled=false;er.textContent=T.err;});});})();</script>
    <script<?= csp_nz() ?>>(function(){var b=document.getElementById('rp-goals-b'),g=document.getElementById('rp-goals'),p=document.getElementById('rp-print');if(b&&g)b.addEventListener('click',function(){var h=g.classList.toggle('hidden');b.setAttribute('aria-expanded',String(!h));if(!h)g.querySelector('input:not([type=hidden])').focus()});if(p)p.addEventListener('click',function(){window.print()});
      // الجداول الطويلة: أول عشرة صفوف والباقي بزر. الطباعة تعرض الكل
      document.querySelectorAll('table[data-top]').forEach(function(t){var n=+t.dataset.top,r=t.tBodies[0]?t.tBodies[0].rows.length:0;if(r<=n+2)return;t.classList.add('rp-cut');var w=document.createElement('div');w.className='text-center py-2 no-print';w.innerHTML='<button type="button" class="btn-ghost text-sm"></button>';w.firstChild.textContent=<?= json_encode(t('عرض الكل (%s)'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.replace('%s',r);w.firstChild.onclick=function(){t.classList.remove('rp-cut');w.remove()};t.parentNode.insertBefore(w,t.nextSibling)});})();</script>
    <?php
}, ['full' => true]);
