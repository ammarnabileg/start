<?php
/** البريفنج اليومي للمبيعات: ما الذي يحتاج انتباهك اليوم (صفقات واقفة، متابعات متأخرة، قيم شاذة، ميتينجات) */
$wid = (int)ws('id');
$me = (int)(current_user()['id'] ?? 0);
// صاحب الشركة/المدير يشوف الكل افتراضيًا؛ المندوب يشوف عملاءه. ومتاح تبديل العرض.
$scopeAll = is_ws_owner() && (($_GET['scope'] ?? 'me') !== 'me');
$uid = $scopeAll ? 0 : $me;
$B = crm_brief_data($wid, $uid);
$sum = function_exists('crm_brief_summary') ? crm_brief_summary($wid, $uid, $B) : '';

$cur = function ($v) { return number_format((float)$v) . ' ' . (lang() === 'en' ? '' : 'ر.س'); };
$leadUrl = function ($id) { return url('prospects', ['lead' => (int)$id]); };
$stageLabel = function ($s) { $st = function_exists('crm_stages') ? crm_stages() : []; return $st[$s] ?? $s; };
$fname = trim((string)(current_user()['name'] ?? ''));
$fname = preg_split('/\s+/u', $fname)[0] ?? '';

// أرقام إضافية للوحة: عملاء جدد اليوم، وردود النماذج اليوم، وقيمة الصفقات المفتوحة
$xtra = ['new' => 0, 'forms' => 0, 'pipe' => 0.0];
try {
    $own = $uid ? ' AND owner_id = ' . (int)$uid : '';
    $xtra['new'] = (int)db()->query("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = $wid AND DATE(created_at) = CURDATE()" . $own)->fetchColumn();
    $xtra['pipe'] = (float)db()->query("SELECT COALESCE(SUM(deal_value),0) FROM crm_leads WHERE workspace_id = $wid AND stage NOT IN ('won','lost')" . $own)->fetchColumn();
    if (function_exists('frm_db')) { frm_db(); $xtra['forms'] = (int)db()->query("SELECT COUNT(*) FROM frm_responses WHERE workspace_id = $wid AND DATE(created_at) = CURDATE()")->fetchColumn(); }
} catch (Throwable $e) {}

render(t('الموجز اليومي'), 'crm_brief', function () use ($B, $sum, $cur, $leadUrl, $stageLabel, $fname, $scopeAll, $xtra) {
    $hr = (int)date('G'); $greet = $hr < 12 ? t('صباح الخير') : ($hr < 18 ? t('مساء الخير') : t('مساء النور'));
    $ini = function ($n) { $n = trim((string)$n); return $n === '' ? '?' : mb_strtoupper(mb_substr($n, 0, 1)); };
    $nO = count($B['overdue']) + count($B['tasks']);
    $sec = function ($id, $icon, $tone, $title, $sub, $n, $body, $empty) {
        return '<section id="' . $id . '" class="bf-card"><header><span class="bf-ic ' . $tone . '">' . $icon . '</span><div><b>' . e($title) . '</b><small>' . e($sub) . '</small></div><span class="bf-n ' . $tone . '">' . $n . '</span></header>'
            . ($n ? '<div class="bf-list">' . $body . '</div>' : '<div class="bf-empty"><span>✓</span>' . e($empty) . '</div>') . '</section>';
    }; ?>
  <div class="bf">
  <div class="bf-hero">
    <div class="bf-hi">
      <small><?= e(fmt_date(date('Y-m-d'), 'l، d F Y')) ?></small>
      <h1><?= e($greet . ($fname ? '، ' . $fname : '')) ?> 👋</h1>
      <p><?= e($B['count'] ? t('عندك %s بند يحتاج متابعة اليوم. ابدأ بالأهم.', $B['count']) : t('لا شيء عاجل اليوم، يوم هادئ 👌')) ?></p>
    </div>
    <?php if (is_ws_owner()): ?>
    <div class="bf-seg"><a href="<?= e(url('crm_brief', ['scope' => 'me'])) ?>" class="<?= !$scopeAll ? 'on' : '' ?>"><?= e(t('عملائي')) ?></a><a href="<?= e(url('crm_brief', ['scope' => 'all'])) ?>" class="<?= $scopeAll ? 'on' : '' ?>"><?= e(t('الشركة كلها')) ?></a></div>
    <?php endif; ?>
  </div>

  <div class="bf-kpis">
    <a href="#bf-meet" class="bf-k"><span class="bf-ic g">📅</span><div><b><?= count($B['meetings']) ?></b><small><?= e(t('اجتماعات اليوم')) ?></small></div></a>
    <a href="#bf-late" class="bf-k <?= $nO ? 'warn' : '' ?>"><span class="bf-ic r">⏰</span><div><b><?= $nO ?></b><small><?= e(t('متابعات ومهام متأخرة')) ?></small></div></a>
    <a href="#bf-stuck" class="bf-k"><span class="bf-ic b">🧊</span><div><b><?= count($B['stuck']) ?></b><small><?= e(t('صفقات متوقفة')) ?></small></div></a>
    <a href="<?= e(url('prospects')) ?>" class="bf-k"><span class="bf-ic g">✨</span><div><b><?= (int)$xtra['new'] ?></b><small><?= e(t('عملاء جدد اليوم')) ?></small></div></a>
    <a href="<?= e(url('forms')) ?>" class="bf-k"><span class="bf-ic p">📝</span><div><b><?= (int)$xtra['forms'] ?></b><small><?= e(t('ردود النماذج اليوم')) ?></small></div></a>
    <div class="bf-k"><span class="bf-ic a">💰</span><div><b dir="ltr"><?= e($cur($xtra['pipe'])) ?></b><small><?= e(t('قيمة الصفقات المفتوحة')) ?></small></div></div>
  </div>

  <?php if ($sum !== ''): ?>
  <div class="bf-ai"><span class="bf-aii">✦</span><div><b><?= e(t('اليوم باختصار')) ?></b><p dir="auto"><?= e($sum) ?></p></div></div>
  <?php endif; ?>

  <div class="bf-grid">
    <?php
    // اجتماعات اليوم: خط زمني
    $now = time(); $rows = '';
    foreach ($B['meetings'] as $m) { $ts = strtotime((string)$m['start_at']); $st = $ts < $now - 1800 ? 'past' : ($ts <= $now + 3600 ? 'soon' : '');
        $rows .= '<a href="' . e($leadUrl($m['lead_id'])) . '" class="bf-tl ' . $st . '"><span class="bf-tm" dir="ltr">' . e(fmt_date($m['start_at'], 'h:i A')) . '</span><i></i><div class="bf-tx"><b>' . e($m['lead'] ?: t('اجتماع')) . '</b><small>' . e(trim(($m['company'] ?: '') . ($m['next_note'] ? ' · ' . $m['next_note'] : ''), ' ·')) . '</small></div>' . ($st === 'soon' ? '<span class="bf-tag g">' . e(t('قريبًا')) . '</span>' : '') . '</a>'; }
    echo $sec('bf-meet', '📅', 'g', t('اجتماعات اليوم'), t('مرتّبة حسب الوقت'), count($B['meetings']), $rows, t('لا توجد اجتماعات اليوم.'));

    // متأخرة
    $rows = '';
    foreach ($B['overdue'] as $l) { $d = max(0, (int)floor(($now - strtotime((string)$l['next_at'])) / 86400));
        $rows .= '<a href="' . e($leadUrl($l['id'])) . '" class="bf-row"><span class="bf-av r">' . e($ini($l['name'])) . '</span><div class="bf-tx"><b>' . e($l['name']) . '</b><small>' . e($l['next_note'] ?: ($l['company'] ?: t('متابعة'))) . '</small></div><span class="bf-tag r">' . e($d ? t('متأخرة %s يوم', $d) : t('اليوم')) . '</span></a>'; }
    foreach ($B['tasks'] as $tk) $rows .= '<' . ($tk['lead_id'] ? 'a href="' . e($leadUrl($tk['lead_id'])) . '"' : 'div') . ' class="bf-row"><span class="bf-av a">✓</span><div class="bf-tx"><b>' . e($tk['title']) . '</b><small>' . e($tk['lead'] ?: t('مهمة')) . '</small></div><span class="bf-tag a">' . e($tk['due_at'] ? fmt_date($tk['due_at'], 'd/m') : t('مهمة')) . '</span></' . ($tk['lead_id'] ? 'a' : 'div') . '>';
    echo $sec('bf-late', '⏰', 'r', t('متابعات ومهام متأخرة'), t('ابدأ بها قبل أي شيء'), $nO, $rows, t('كل المتابعات في وقتها 👌'));

    // متوقفة
    $rows = ''; $mxI = 1; foreach ($B['stuck'] as $l) $mxI = max($mxI, (int)$l['idle_days']);
    foreach ($B['stuck'] as $l) $rows .= '<a href="' . e($leadUrl($l['id'])) . '" class="bf-row"><span class="bf-av b">' . e($ini($l['name'])) . '</span><div class="bf-tx"><b>' . e($l['name']) . '</b><small>' . e($stageLabel($l['stage'])) . ($l['company'] ? ' · ' . e($l['company']) : '') . '</small><span class="bf-bar"><i style="width:' . round((int)$l['idle_days'] / $mxI * 100) . '%"></i></span></div><span class="bf-tag b">' . e(t('%s يوم بلا حركة', (int)$l['idle_days'])) . '</span></a>';
    echo $sec('bf-stuck', '🧊', 'b', t('صفقات متوقفة'), t('لم يحدث فيها تواصل منذ مدة'), count($B['stuck']), $rows, t('لا توجد صفقات متوقفة، كل شيء يتحرك.'));

    // قيم غير معتادة
    $rows = '';
    foreach ($B['anomaly'] as $l) $rows .= '<a href="' . e($leadUrl($l['id'])) . '" class="bf-row"><span class="bf-av ' . ($l['kind'] === 'high' ? 'g' : 'a') . '">' . ($l['kind'] === 'high' ? '↑' : '↓') . '</span><div class="bf-tx"><b>' . e($l['name']) . '</b><small>' . e($stageLabel($l['stage'])) . '</small></div><span class="bf-tag ' . ($l['kind'] === 'high' ? 'g' : 'a') . '" dir="ltr">' . e($cur($l['deal_value'])) . '</span></a>';
    echo $sec('bf-anom', '⚖️', 'a', t('صفقات بقيمة غير معتادة'), $B['avg'] > 0 ? t('متوسط الصفقات المكسوبة ≈ %s', $cur($B['avg'])) : t('مقارنة بمتوسط صفقاتك'), count($B['anomaly']), $rows, t('كل القيم طبيعية.'));
    ?>
  </div>
  </div>
<?php });
