<?php
/** الموجز اليومي للمبيعات: ما يحتاج إلى انتباهك اليوم (صفقات متوقفة، ومتابعات متأخرة، وقيم غير معتادة، واجتماعات) */
$wid = (int)ws('id');
$me = (int)(current_user()['id'] ?? 0);
$canAll = is_ws_owner() || can('crm.manage');
$scopeAll = $canAll && ($_GET['scope'] ?? '') === 'all';
$uid = $scopeAll ? 0 : $me;
$B = null; $isP = $_SERVER['REQUEST_METHOD'] === 'POST'; if ($isP) { check_csrf(); session_write_close(); } $sp = sess_pause(); // الاستعلامات الثقيلة لا تحجز بقية الصفحات
try { $B = crm_brief_data($wid, $uid); } catch (Throwable $e) { error_log('crm_brief: ' . $e->getMessage()); }

// الملخص يُطلب بعد ظهور الصفحة، فلا ينتظر المستخدم رد مزوّد الذكاء الاصطناعي
if ($isP && ($_POST['action'] ?? '') === 'sum') {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $txt = ''; if ($B) { try { $txt = (string)crm_brief_summary($wid, $uid, $B); } catch (Throwable $e) { error_log('crm_brief sum: ' . $e->getMessage()); } }
    echo json_encode(['ok' => true, 'text' => $txt], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
$sum = $B ? crm_brief_summary($wid, $uid, $B, true) : '';
$curName = (string)setting('crm_currency_' . $wid, '');
$cur = function ($v) use ($curName) { return trim(number_format((float)$v) . ' ' . $curName); };
$leadUrl = function ($id) { return url('prospects', ['lead' => (int)$id]); };
$stages = crm_stages();
$fname = preg_split('/\s+/u', trim((string)(current_user()['name'] ?? '')))[0] ?? '';

// أرقام اليوم بتوقيت الشركة: عملاء جدد، وردود النماذج، وقيمة الصفقات المفتوحة. null = تعذّر الحساب (لا نعرض صفرًا كاذبًا)
$xtra = ['new' => null, 'forms' => null, 'pipe' => null];
$day0 = (new DateTime('today', new DateTimeZone(site_timezone())))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
$own = $uid ? ' AND (owner_id = ' . $uid . crm_free_sql('owner_id') . ')' : '';
try {
    $st = db()->prepare("SELECT SUM(IF(created_at >= ?, 1, 0)) n, COALESCE(SUM(IF(stage NOT IN ('won','lost') AND pipeline = 'sales', deal_value, 0)), 0) v FROM crm_leads WHERE workspace_id = ?$own"); $st->execute([$day0, $wid]); $r = $st->fetch(); $xtra['new'] = (int)$r['n']; $xtra['pipe'] = (float)$r['v'];
    frm_db(); $ids = [];
    foreach (frm_all($wid) as $f) if ($scopeAll || (int)($f['owner'] ?? 0) === $me) $ids[] = (string)$f['id']; // العضو المحدود يرى ردود نماذجه فقط، كما في صفحة النماذج
    $xtra['forms'] = 0;
    if ($ids) { $st = db()->prepare('SELECT COUNT(*) FROM frm_responses WHERE workspace_id = ? AND deleted_at IS NULL AND created_at >= ? AND form_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'); $st->execute(array_merge([$wid, $day0], $ids)); $xtra['forms'] = (int)$st->fetchColumn(); }
} catch (Throwable $e) { error_log('crm_brief x: ' . $e->getMessage()); }

sess_resume($sp);
render(t('الموجز اليومي'), 'crm_brief', function () use ($B, $sum, $cur, $leadUrl, $stages, $fname, $scopeAll, $canAll, $xtra) {
    $nowL = new DateTime('now', new DateTimeZone(site_timezone())); $hr = (int)$nowL->format('G'); $greet = $hr >= 4 && $hr < 12 ? t('صباح الخير') : t('مساء الخير');
    $ini = function ($n) { $n = trim((string)$n); return $n === '' ? '?' : mb_strtoupper(mb_substr($n, 0, 1)); };
    $T = $B['totals'] ?? []; $nO = ($T['overdue'] ?? 0) + ($T['tasks'] ?? 0);
    $sec = function ($id, $icon, $tone, $title, $sub, $n, $shown, $body, $empty) {
        return '<section id="' . $id . '" class="bf-card" aria-labelledby="' . $id . '-h"><header><span class="bf-ic ' . $tone . '" aria-hidden="true">' . ui_icon($icon, 'w-5 h-5') . '</span><div><h2 id="' . $id . '-h" class="text-base font-bold">' . e($title) . '</h2><small>' . e($sub) . '</small></div><span class="bf-n ' . $tone . '">' . number_format($n) . '</span></header>'
            . ($n ? '<div class="bf-list">' . $body . ($n > $shown ? '<p class="text-xs text-ink-500 p-2">' . e(t('يظهر أول %s من أصل %s.', $shown, number_format($n))) . ' <a class="link" href="' . e(url('prospects')) . '">' . e(t('فتح العملاء')) . '</a></p>' : '') . '</div>' : '<div class="bf-empty"><span aria-hidden="true">' . ui_icon('check', 'w-4 h-4') . '</span>' . e($empty) . '</div>') . '</section>';
    }; ?>
  <div class="bf">
  <header class="ui-head">
    <div><h2><?= e($greet . ($fname ? (lang() === 'ar' ? '، ' : ', ') . $fname : '')) ?></h2>
      <p><?= e(is_rtl() ? fmt_date_loc($dn = new DateTime('now', new DateTimeZone(site_timezone())), 'D') . '، ' . $dn->format('j') . ' ' . fmt_date_loc($dn, 'M') . ' ' . $dn->format('Y') : fmt_date(gmdate('Y-m-d H:i:s'), 'l, j F Y')) ?> · <?= e(!$B ? t('تعذّر تحميل الموجز الآن.') : ($B['count'] ? t('عدد البنود التي تحتاج إلى متابعة اليوم: %s. ابدأ بالأهم.', number_format($B['count'])) : t('لا شيء عاجل اليوم.'))) ?></p></div>
  </header>
  <?php if ($canAll): ?><nav class="ui-tabs" aria-label="<?= e(t('نطاق العرض')) ?>"><a href="<?= e(url('crm_brief', ['scope' => 'me'])) ?>"<?= !$scopeAll ? ' class="on" aria-current="page"' : '' ?>><?= e(t('عملائي')) ?></a><a href="<?= e(url('crm_brief', ['scope' => 'all'])) ?>"<?= $scopeAll ? ' class="on" aria-current="page"' : '' ?>><?= e(t('الشركة كلها')) ?></a></nav><?php endif; ?>
  <?php if (!$B): ?>
  <div class="ds-state ds-state--error" role="alert"><span class="ds-state-ico"><?= ui_icon('alert', 'w-6 h-6') ?></span><b class="ds-state-title"><?= e(t('تعذّر تحميل الموجز')) ?></b><p class="ds-state-text"><?= e(t('حدث خطأ أثناء قراءة بيانات العملاء. حاول مرة أخرى بعد قليل.')) ?></p><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('crm_brief', $scopeAll ? ['scope' => 'all'] : [])) ?>"><?= e(t('إعادة المحاولة')) ?></a></div></div>
  </div><?php return; endif;
    $f = function ($v) { return $v === null ? '-' : number_format($v); }; ?>
  <div class="ui-kpis sl-k6">
    <a href="#bf-meet" class="ui-kpi"><b><?= $f($T['meetings']) ?></b><span><?= e(t('اجتماعات اليوم')) ?></span></a>
    <a href="#bf-late" class="ui-kpi"><b class="<?= $nO ? 'text-red-600' : '' ?>"><?= $f($nO) ?></b><span><?= e(t('متابعات ومهام متأخرة')) ?></span></a>
    <a href="#bf-stuck" class="ui-kpi"><b><?= $f($T['stuck']) ?></b><span><?= e(t('صفقات متوقفة')) ?></span></a>
    <a href="<?= e(url('prospects', ['from' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d')])) ?>" class="ui-kpi"><b><?= $f($xtra['new']) ?></b><span><?= e(t('عملاء جدد اليوم')) ?></span></a>
    <a href="<?= e(url('forms')) ?>" class="ui-kpi"><b><?= $f($xtra['forms']) ?></b><span><?= e(t('ردود النماذج اليوم')) ?></span></a>
    <div class="ui-kpi"><b><bdi><?= e($xtra['pipe'] === null ? '-' : $cur($xtra['pipe'])) ?></bdi></b><span><?= e(t('القيمة المكتوبة للعملاء المفتوحين')) ?></span></div>
  </div>

  <?php if ($sum !== ''): ?>
  <div class="bf-ai" id="bf-ai"<?= $sum === null ? ' data-load="' . e(url('crm_brief', $scopeAll ? ['scope' => 'all'] : [])) . '"' : '' ?> aria-live="polite"><span class="bf-aii" aria-hidden="true"><?= ui_icon('spark', 'w-4 h-4') ?></span><div><b><?= e(t('اليوم باختصار')) ?></b><p dir="auto"><?= e($sum ?? t('جملتان عن أهم ما تبدأ به اليوم.')) ?></p><?php if ($sum === null): ?><button type="button" class="btn-ghost mt-2"><?= e(t('لخّص يومي بالذكاء الاصطناعي')) ?></button><?php endif; ?></div></div>
  <?php if ($sum === null): ?><script<?= csp_nz() ?>>(function(){var b=document.getElementById('bf-ai'),g=b.querySelector('button'),p=b.querySelector('p'),E=<?= json_encode([t('جارٍ تجهيز الملخص…'), t('تعذّر تجهيز الملخص. حاول بعد قليل.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;g.onclick=function(){g.disabled=true;p.textContent=E[0];var f=new FormData();f.append('action','sum');f.append('_csrf',document.querySelector('meta[name=csrf-token]').content);fetch(b.dataset.load,{method:'POST',body:f,credentials:'same-origin',headers:{Accept:'application/json'}}).then(function(r){return r.json()}).then(function(j){if(!j||!j.text)throw 0;p.textContent=j.text;g.remove()}).catch(function(){p.textContent=E[1];g.disabled=false})}})();</script><?php endif; ?>
  <?php endif; ?>

  <div class="bf-grid">
    <?php
    $now = time(); $rows = ''; $row = function ($id, $cls, $in) use ($leadUrl) { return $id ? '<a href="' . e($leadUrl($id)) . '" class="' . $cls . '">' . $in . '</a>' : '<div class="' . $cls . '">' . $in . '</div>'; };
    foreach ($B['meetings'] as $m) { $ts = strtotime((string)$m['start_at']); $st = $ts < $now - 1800 ? 'past' : ($ts <= $now ? 'now' : ($ts <= $now + 3600 ? 'soon' : ''));
        $rows .= $row((int)$m['lead_id'], 'bf-tl ' . ($st === 'now' ? 'soon' : $st), '<span class="bf-tm">' . e(fmt_date($m['start_at'], 'h:i A')) . '</span><i></i><div class="bf-tx"><b dir="auto">' . e($m['lead'] ?: t('اجتماع')) . '</b><small dir="auto">' . e(utrim($m['company'] . ($m['next_note'] ? ' · ' . crm_note_tr((string)$m['next_note']) : ''), ' ·')) . '</small></div>' . ($st === 'soon' || $st === 'now' ? '<span class="bf-tag g">' . e($st === 'now' ? t('الآن') : t('قريبًا')) . '</span>' : '')); }
    echo $sec('bf-meet', 'calendar', 'g', t('اجتماعات اليوم'), t('مرتّبة حسب الوقت'), $T['meetings'], count($B['meetings']), $rows, t('لا توجد اجتماعات اليوم.'));

    $rows = ''; $days = function ($at) use ($nowL) { return (int)(new DateTime(fmt_date($at, 'Y-m-d')))->diff(new DateTime($nowL->format('Y-m-d')))->days; }; $late = function ($at) use ($days) { $d = $days($at); $dt = fmt_date($at, 'd/m/Y'); return ($d ? t('متأخرة منذ %s', act_days($d)) : t('موعدها اليوم')) . ' · ' . t('الموعد: %s', "\u{2066}" . $dt . "\u{2069}"); };
    foreach ($B['overdue'] as $l) $rows .= $row((int)$l['id'], 'bf-row', '<span class="bf-av r" aria-hidden="true">' . e($ini($l['name'])) . '</span><div class="bf-tx"><b dir="auto">' . e($l['name']) . '</b><small dir="auto">' . e($l['next_note'] ? crm_note_tr((string)$l['next_note']) : ($l['company'] ?: t('متابعة'))) . '</small></div><span class="bf-tag r">' . e($late($l['next_at'])) . '</span>');
    foreach ($B['tasks'] as $tk) $rows .= $row((int)$tk['lead_id'], 'bf-row', '<span class="bf-av a" aria-hidden="true">' . ui_icon('check', 'w-4 h-4') . '</span><div class="bf-tx"><b dir="auto">' . e($tk['title']) . '</b><small dir="auto">' . e($tk['lead'] ? t('مهمة') . ' · ' . $tk['lead'] : t('مهمة')) . '</small></div><span class="bf-tag a">' . e($late($tk['due_at'])) . '</span>');
    echo $sec('bf-late', 'clock', 'r', t('متابعات ومهام متأخرة'), t('ابدأ بها أولًا'), $nO, count($B['overdue']) + count($B['tasks']), $rows, t('كل المتابعات في موعدها.'));

    $rows = ''; $mxI = 1; foreach ($B['stuck'] as $l) $mxI = max($mxI, (int)$l['idle_days']);
    foreach ($B['stuck'] as $l) $rows .= $row((int)$l['id'], 'bf-row', '<span class="bf-av b" aria-hidden="true">' . e($ini($l['name'])) . '</span><div class="bf-tx"><b dir="auto">' . e($l['name']) . '</b><small>' . e(crm_stage_name($l)) . ($l['company'] ? ' · ' . e($l['company']) : '') . '</small><span class="bf-bar" aria-hidden="true"><i style="width:' . round((int)$l['idle_days'] / $mxI * 100) . '%"></i></span></div><span class="bf-tag b">' . e(t('بلا حركة منذ %s', act_days((int)$l['idle_days']))) . '</span>');
    echo $sec('bf-stuck', 'alert', 'b', t('صفقات متوقفة'), t('مرّ 14 يومًا أو أكثر دون تواصل'), $T['stuck'], count($B['stuck']), $rows, t('لا توجد صفقات متوقفة.'));

    $rows = '';
    foreach ($B['anomaly'] as $l) { $h = $l['kind'] === 'high'; $rows .= $row((int)$l['id'], 'bf-row', '<span class="bf-av ' . ($h ? 'g' : 'a') . '" aria-hidden="true">' . ($h ? '↑' : '↓') . '</span><div class="bf-tx"><b dir="auto">' . e($l['name']) . '</b><small>' . e(($h ? t('أعلى من المعتاد') : t('أقل من المعتاد')) . ' · ' . ($stages[$l['stage']] ?? $l['stage'])) . '</small></div><span class="bf-tag ' . ($h ? 'g' : 'a') . '"><bdi>' . e($cur($l['deal_value'])) . '</bdi></span>'); }
    echo $sec('bf-anom', 'chart', 'a', t('صفقات بقيمة غير معتادة'), $B['avg'] > 0 ? t('متوسط الصفقات المكسوبة: %s', $cur($B['avg'])) : t('تظهر بعد 3 صفقات مكسوبة لها قيمة'), $T['anomaly'], count($B['anomaly']), $rows, $B['avg'] > 0 ? t('كل القيم ضمن المعتاد.') : t('لا توجد صفقات مكسوبة كافية للمقارنة.'));
    ?>
  </div>
  </div>
<?php });
