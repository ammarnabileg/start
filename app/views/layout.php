<?php
/** @var string $title  @var string $content  @var string $active */
$user = current_user();
$siteName = setting('site_name', t('لوحة النشر'));
$myWorkspaces = user_workspaces();
$curWs = current_workspace();
$invites = pending_invites();
$owner = is_ws_owner();

// أيقونات بسيطة (خطوط)
$I = [
    'compose_pro' => 'M4 20h4L19 9l-4-4L4 16zM14 6l4 4M17 15v6m-3-3h6',
    'queue' => 'M4 6h16M4 12h10M4 18h6m10-6l-4 4 4 4',
    'bulk' => 'M14 3v5h5M14 3H6a1 1 0 00-1 1v16a1 1 0 001 1h12a1 1 0 001-1V8zM9 13h6M9 17h6',
    'inbox_pro' => 'M4 13h4l2 3h4l2-3h4M5 5h14l2 8v6a1 1 0 01-1 1H4a1 1 0 01-1-1v-6z',
    'automations' => 'M13 3L4 14h7l-1 7 9-11h-7z',
    'workflows' => 'M6 3a3 3 0 100 6 3 3 0 000-6zm12 12a3 3 0 100 6 3 3 0 000-6zM9 6h6a3 3 0 013 3v6',
    'broadcasts' => 'M3 11v2a1 1 0 001 1h2l5 4V6L6 10H4a1 1 0 00-1 1zm13-3a5 5 0 010 8m3-11a9 9 0 010 14',
    'wa_templates' => 'M4 5h16v10H8l-4 4zM8 9h8M8 12h5',
    'contacts' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM4 21a8 8 0 0116 0',
    'sequences' => 'M5 6h3v3H5zm0 9h3v3H5zm11-9h3v3h-3zM8 7.5h8M6.5 9v6M17.5 9v4l-9 3.5',
    'wa_profile' => 'M12 21a9 9 0 10-8-4.9L3 21l4.9-1A9 9 0 0012 21zM9 10h.01M15 10h.01M9.5 14a3.5 3.5 0 005 0',
    'analytics' => 'M4 20V10m6 10V4m6 16v-7m4 7H3',
    'inbox_analytics' => 'M21 12a8.5 8.5 0 01-12.6 7.4L3 21l1.6-5.4A8.5 8.5 0 1121 12zM9 14v-2m3 2V9m3 5v-3',
    'ads' => 'M3 11l15-6v14L3 13zm4 1.5V18a2 2 0 004 0v-3.5',
    'ad_create' => 'M12 5v14M5 12h14',
    'media' => 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9h.01',
    'ad_builder' => 'M4 5h6v4H4zM14 5h6v4h-6zM9 15h6v4H9zM7 9v3h10V9M12 12v3',
    'ad_audiences' => 'M17 20v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1M10 11a4 4 0 100-8 4 4 0 000 8m11 9v-1a4 4 0 00-3-3.9',
    'leads' => 'M4 4h16v4H4zm0 6h10v10H4zm14 0h2v10h-2z',
    'gmb_reviews' => 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z',
    'gmb_location' => 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zm0-8a3 3 0 100-6 3 3 0 000 6z',
    'gmb_media' => 'M4 5h16v14H4zm0 11l5-5 4 4 3-3 4 4M15 9h.01',
    'phone_numbers' => 'M5 4h4l2 5-3 2a11 11 0 005 5l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2',
    'sms' => 'M4 5h16v11H8l-4 4zM8 10h.01M12 10h.01M16 10h.01',
    'calls' => 'M15 3h6v6M21 3l-7 7M5 4h4l2 5-3 2a11 11 0 005 5l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2',
    'dashboard' => 'M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5v-6h-6v6H4a1 1 0 01-1-1z',
    'studio_media' => 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9h.01',
    'content_bank' => 'M4 7l8-4 8 4-8 4zM4 12l8 4 8-4M4 17l8 4 8-4',
    'content_plan' => 'M9 4h6M8 8h8M5 4h.01M5 8h.01M5 12h14v8H5z',
    'designer' => 'M12 3l2.5 5 5.5.8-4 3.9.9 5.5L12 15.6 7.1 18.2l.9-5.5-4-3.9 5.5-.8z',
    'compose' => 'M12 20h9M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z',
    'posts' => 'M4 6h16M4 12h16M4 18h10',
    'calendar' => 'M8 3v4m8-4v4M4 10h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z',
    'waiting' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
    'inbox' => 'M21 12a8.5 8.5 0 01-12.6 7.4L3 21l1.6-5.4A8.5 8.5 0 1121 12z',
    'ms_teams' => 'M3 7h10v10H3zM5.5 10h5M8 10v4.500M16 9h5v5a3 3 0 01-5 2.200M18.500 6.500a1.700 1.700 0 100-3.400 1.700 1.700 0 000 3.400zM11 4.500a2 2 0 013.500 1.500',
    'mail' => 'M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2zM3.5 7.5l8.5 6 8.5-6',
    'comments' => 'M4 5h16v10H9l-5 4zM8 9h8M8 12h5',
    'goals' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 17a5 5 0 100-10 5 5 0 000 10zM12 13a1 1 0 100-2 1 1 0 000 2z',
    'accounts' => 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1m1 3.7a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1',
    'team' => 'M16 20v-1a4 4 0 00-4-4H6a4 4 0 00-4 4v1M9 11a4 4 0 100-8 4 4 0 000 8m13 9v-1a4 4 0 00-3-3.9M16 3.1a4 4 0 010 7.8',
    'connectors' => 'M15 7a4 4 0 11-3.5 6L5 19.5 2.5 17l1.5-1.5L2.5 14 4 12.5l1.5 1.5 6-6A4 4 0 0115 7z',
    'settings' => 'M12 15a3 3 0 100-6 3 3 0 000 6zm7.4-3a7.4 7.4 0 00-.1-1.2l2-1.6-2-3.4-2.4 1a7.6 7.6 0 00-2-1.2L14.5 3h-5l-.4 2.6a7.6 7.6 0 00-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 000 2.4l-2 1.6 2 3.4 2.4-1a7.6 7.6 0 002 1.2l.4 2.6h5l.4-2.6a7.6 7.6 0 002-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z',
];
$I['whatsapp'] = 'M12 21a9 9 0 10-8-4.9L3 21l4.9-1A9 9 0 0012 21zM8.5 9.5c0 3 2.5 5.5 5.5 5.5l1.5-1.5-2-1-1 1a4 4 0 01-2.5-2.5l1-1-1-2z';
$I['gmb'] = $I['gmb_location'];
$I['phone'] = $I['phone_numbers'];
$I['crm'] = 'M4 21V9l8-6 8 6v12M9 21v-6h6v6M9 11h.01M15 11h.01';
$I['crm_brief'] = 'M17 18a5 5 0 00-10 0M12 9V2M4.22 10.22l1.42 1.42M1 18h2M21 18h2M18.36 11.64l1.42-1.42M23 22H1M16 5l-4-3-4 3';
$I['crm_leads'] = 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 17a5 5 0 100-10 5 5 0 000 10zM12 13a1 1 0 100-2 1 1 0 000 2z';
$I['crm_find'] = 'M11 18a7 7 0 100-14 7 7 0 000 14zM21 21l-5-5';
$I['tenders'] = 'M3 21h18M5 21V10m14 11V10M9 21v-6h6v6M2 10l10-6 10 6z';
$I['market_index'] = 'M3 3v18h18M7 15l4-5 3 3 6-7M16 6h4v4';
$I['tender_awards'] = 'M8 21h8M12 17v4M7 4h10v5a5 5 0 01-10 0zM7 6H4a3 3 0 003 4M17 6h3a3 3 0 01-3 4';
$I['prospects'] = 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zM22 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75';
$I['competitors'] = 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z';
$I['vendors'] = 'M3 6h11v10H3zM14 9.5h3.6l3.4 3.4V16h-7M7 19.5a1.75 1.75 0 100-3.5 1.75 1.75 0 000 3.5zM17.5 19.5a1.75 1.75 0 100-3.5 1.75 1.75 0 000 3.5z';
$I['crm_reports'] = 'M4 20V10M10 20V4M16 20v-7M22 20H2';
$I['studio'] = 'M12 3l2.1 5.4L19.5 10l-5.4 2.1L12 17.5l-2.1-5.4L4.5 10l5.4-1.6zM19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z';
$I['campaign'] = 'M3 11v2a1 1 0 001 1h2l5 4V6L6 10H4a1 1 0 00-1 1zM15 8a5 5 0 010 8M18 5a9 9 0 010 14';
$I['crm_capture'] = 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM14 18h2M18 14h2';
$I['forms'] = 'M6 3h9l5 5v13H6zM14 3v6h6M9 13h6M9 17h4';
$I['crm_settings'] = 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z';
$I['connectors'] = 'M14 7h3a5 5 0 010 10h-3m-4 0H7A5 5 0 017 7h3m-2 5h8';
$navItems = $curWs ? nav_items() : array_values(array_filter(nav_items(), function ($i) { return $i['key'] === 'admin'; }));
$I['knowledge'] = 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2zM4 19V5M19 17H6a2 2 0 00-2 2M9 7h6M9 11h4';
$I['assistant'] = 'M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9zM19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z';
$I['admin'] = 'M12 3l8 4v5c0 5-3.5 8.5-8 9-4.5-.5-8-4-8-9V7zm-3 9l2 2 4-4';
$I['connect_ai'] = 'M12 2v3M9 8h6a3 3 0 013 3v4a3 3 0 01-3 3H9a3 3 0 01-3-3v-4a3 3 0 013-3zM9 13h.01M15 13h.01M3 13h3M18 13h3';
$navActive = nav_item_for($active);
$icon = function (string $d, string $cls = 'w-5 h-5') {
    return '<svg class="' . $cls . ' shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="' . $d . '"/></svg>';
};
$initial = mb_substr(trim($user['name'] ?? '?'), 0, 1);
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head($title . ' · ' . $siteName); ?>
<?php foreach (is_rtl() ? ['arabic', 'latin'] : ['latin'] as $fs): ?><link rel="preload" href="assets/fonts/alexandria/alexandria-<?= $fs ?>.woff2" as="font" type="font/woff2" crossorigin><?php endforeach; ?>
</head>
<body class="min-h-screen">
<a href="#main" class="ds-skip"><?= e(t('تخطَّ إلى المحتوى')) ?></a>
<?= js_shared('UIC', ui_icon_paths()) ?><script<?= csp_nz() ?>>window.uic = function (n, c) { return '<svg class="' + (c || 'w-4 h-4') + ' shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' + (window.UIC[n] || window.UIC.chart) + '"/></svg>'; };</script>

<!-- الشريط العلوي -->
<header class="fixed top-0 inset-x-0 h-16 z-[56] bg-white/90 backdrop-blur border-b border-ink-200 flex items-center gap-1.5 sm:gap-3 px-2.5 sm:px-4">
  <button id="menuBtn" class="lg:hidden p-2 rounded-lg hover:bg-ink-100" aria-label="<?= e(t('القائمة')) ?>"><?= $icon('M4 6h16M4 12h16M4 18h16', 'w-6 h-6') ?></button>
  <a class="lgw" href="<?= e(url('dashboard')) ?>"><span class="flex items-center gap-2.5">
    <?php if (($bl = brand_logo(34)) !== ''): ?><span class="bl-w"><?= $bl ?></span><?php else: ?><span class="w-8 h-8 rounded-xl bg-gradient-to-br from-brand-600 via-cyan-500 to-lime-400 text-[#fff] flex items-center justify-center font-bold"><?= e(mb_substr($siteName, 0, 1)) ?></span>
    <span class="text-lg font-semibold text-ink-900 hidden sm:inline"><?= e($siteName) ?></span><?php endif; ?>
  </span><span class="pwb" dir="ltr">by <b>Navid</b></span></a>
  <div class="flex-1 flex justify-center px-2">
    <?php if ($curWs): ?><button type="button" id="ck-open" class="hidden lg:flex items-center gap-2 w-full max-w-md h-10 rounded-xl border border-ink-200 bg-ink-50 px-3 text-sm text-ink-400 hover:border-brand-300 hover:bg-white transition">
      <?= $icon('M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 110-15 7.5 7.5 0 010 15z', 'w-4 h-4') ?><span class="flex-1 min-w-0 truncate text-start"><?= e(t('ابحث عن صفحة أو عميل أو حملة أو منشور…')) ?></span><kbd class="whitespace-nowrap rounded border border-ink-200 bg-white px-1.5 text-[10px] font-mono" dir="ltr">Ctrl K</kbd></button>
    <button type="button" id="ck-open-m" class="lg:hidden tb w-10 justify-center" aria-label="<?= e(t('بحث')) ?>"><?= $icon('M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 110-15 7.5 7.5 0 010 15z') ?></button><?php endif; ?>
  </div>
  <div class="hd-prefs flex items-center gap-2"><?= pref_switch() ?></div>
  <span class="hidden sm:block w-px h-6 bg-ink-200 mx-1"></span>
  <?php
    $alertsN = ($curWs && function_exists('alerts_unseen_count') && can('analytics.view') && module_enabled('analytics')) ? alerts_unseen_count((int)$curWs['id']) : 0;
    $crmN = ($curWs && function_exists('crm_notifs_unseen') && module_enabled('crm') && can('crm.view')) ? crm_notifs_unseen((int)$curWs['id'], (int)(current_user()['id'] ?? 0)) : (($curWs && function_exists('sys_notifs_unseen')) ? sys_notifs_unseen((int)$curWs['id'], (int)(current_user()['id'] ?? 0)) : 0);
    $apN = 0; if ($curWs && can('posts.manage')) { try { $aq = db()->prepare("SELECT COUNT(*) FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving')" . acc_approvals_sql((int)$curWs['id'], 'id', true)); $aq->execute([(int)$curWs['id']]); $apN = (int)$aq->fetchColumn(); } catch (Throwable $e) {} } // منشورات مستنية موافقتك
    $bellN = count($invites) + $alertsN + $crmN + $apN;
    // وجهة الجرس: الموافقات المستنية أولًا (محتاجة قرارك)، وإلا مركز التنبيهات، وإلا الدعوات، ومن غير ما يودّي لصفحة مش مفتوحة
    $hasAlerts = can('analytics.view') && module_enabled('analytics'); $hasCrm = can('crm.view') && module_enabled('crm');
    $bellHref = ($hasAlerts || $hasCrm) ? url('alerts') : url(($invites || !can('team.manage')) ? 'workspaces' : 'team');
    if (count($invites) && !($alertsN + $crmN)) $bellHref = url('workspaces');
    if ($apN) $bellHref = url('approvals');
  ?>
  <a href="<?= e($bellHref) ?>" id="tb-bell" aria-haspopup="true" aria-expanded="false" data-n="<?= (int)$bellN ?>" data-fix="<?= (int)(count($invites) + $apN) ?>" class="tb relative w-10 justify-center <?= $bellN ? '!text-ink-900' : '' ?>" title="<?= e(t('التنبيهات')) ?>">
    <?= $icon('M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3A6 6 0 006 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1') ?>
    <?php if ($bellN): ?><span data-bell-badge data-other="<?= (int)(count($invites) + $crmN + $apN) ?>" class="absolute -top-1.5 -end-1.5 bg-rose-600 text-[#fff] text-[10px] font-bold rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center ring-2 ring-white"><?= (int)$bellN ?></span><?php endif; ?>
  </a>
  <?php if ($hasAlerts || $hasCrm || $apN): ?>
  <div id="nt-pop" class="nt-pop" role="dialog" aria-labelledby="nt-t" tabindex="-1" hidden data-feed="<?= e(url('alerts', ['feed' => 1])) ?>" data-all="<?= e($bellHref) ?>" data-seen="<?= e(url('alerts')) ?>" data-csrf="<?= e(csrf_token()) ?>">
    <div class="nt-head"><b id="nt-t"><?= e(t('التنبيهات')) ?></b><span class="nt-cnt"></span><button type="button" class="nt-allr link" hidden><?= e(t('تعليم الكل كمقروء')) ?></button></div>
    <div class="nt-tabs"><button type="button" class="on" aria-pressed="true" data-f="all"><?= e(t('الكل')) ?></button><button type="button" aria-pressed="false" data-f="new"><?= e(t('غير المقروءة')) ?></button></div>
    <div class="nt-list"><div class="nt-sk"></div><div class="nt-sk"></div><div class="nt-sk"></div></div>
    <a class="nt-foot" href="<?= e(url('alerts')) ?>"><?= e(t('عرض كل التنبيهات')) ?> <span aria-hidden="true">←</span></a>
  </div>
  <script<?= csp_nz() ?>>(function(){var b=document.getElementById('tb-bell'),P=document.getElementById('nt-pop');if(!b||!P)return;var L=P.querySelector('.nt-list'),items=[],f='all',at=0,busy=false;
    var IC={crm:'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',an:'M3 3v18h18M7 15l4-4 3 3 5-6',ap:'M9 12l2 2 4-4M7 3h10a2 2 0 012 2v14l-7-3-7 3V5a2 2 0 012-2z'};
    function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
    function draw(){var r=items.filter(function(x){return f==='all'||x.new});var n=items.filter(function(x){return x.new}).length;P.querySelector('.nt-cnt').textContent=n?n:'';
      L.innerHTML=r.length?r.map(function(x){return '<a class="nt-it'+(x.new?' new':'')+'" href="'+esc(x.href)+'"><span class="nt-ic k-'+x.k+'"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="'+IC[x.k]+'"/></svg></span><span class="nt-tx"><b>'+esc(x.title)+'</b><small>'+esc(x.body)+'</small><em>'+esc(x.ago)+'</em></span>'+(x.new?'<i class="nt-dot"></i>':'')+'</a>'}).join(''):'<div class="nt-empty"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3A6 6 0 006 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1"/></svg><b>'+esc(f==='new'?<?= json_encode(t('لا توجد تنبيهات غير مقروءة')) ?>:<?= json_encode(t('لا توجد تنبيهات بعد')) ?>)+'</b></div>'}
    function load(){if(busy)return;busy=true;fetch(P.dataset.feed,{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){items=j.items||[];at=Date.now();sent=false;draw();seen()}).catch(function(){if(!at)L.innerHTML='<div class="nt-empty"><b>'+<?= json_encode(t('تعذّر تحميل التنبيهات.')) ?>+'</b></div>'}).then(function(){busy=false})}
    function place(){var r=b.getBoundingClientRect(),w=P.offsetWidth;P.style.top=(r.bottom+8)+'px';var x=document.dir==='rtl'?r.left:r.right-w;P.style.left=Math.max(8,Math.min(innerWidth-w-8,x))+'px'}
    function open(){P.hidden=false;place();requestAnimationFrame(function(){P.classList.add('in')});b.setAttribute('aria-expanded','true');P.focus({preventScroll:true});if(at){draw();seen()}if(Date.now()-at>6e4)load()}
    function close(){if(P.contains(document.activeElement))b.focus({preventScroll:true});P.classList.remove('in');b.setAttribute('aria-expanded','false');setTimeout(function(){if(!P.classList.contains('in'))P.hidden=true},160)}
    b.addEventListener('click',function(e){if(e.ctrlKey||e.metaKey||e.shiftKey)return;e.preventDefault();P.hidden?open():close()});
    document.addEventListener('click',function(e){if(!P.hidden&&!P.contains(e.target)&&!b.contains(e.target))close()});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!P.hidden)close()});addEventListener('resize',function(){if(!P.hidden)place()});
    P.querySelector('.nt-tabs').addEventListener('click',function(e){var t=e.target.closest('[data-f]');if(!t)return;f=t.dataset.f;P.querySelectorAll('.nt-tabs button').forEach(function(x){x.classList.toggle('on',x===t);x.setAttribute('aria-pressed',x===t)});draw()});
    var sent=false,all=P.querySelector('.nt-allr');function badge(n){var bd=b.querySelector('[data-bell-badge]');b.dataset.n=n;b.dataset.rz=1;if(bd){if(n>0)bd.textContent=n;else bd.remove()}all.hidden=!(n>+b.dataset.fix)}
    function send(d){var fd=new FormData();for(var k in d)fd.append(k,d[k]);fd.append('_csrf',P.dataset.csrf);return fetch(P.dataset.seen,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-CSRF-Token':P.dataset.csrf}}).then(function(r){return r.json()})}
    /* يُعلَّم ما عُرض في القائمة وحده، والباقي يبقى في العدّاد */
    function seen(){var ids=items.filter(function(x){return x.new&&x.id}).map(function(x){return x.id});if(sent||!ids.length){if(!sent)badge(+b.dataset.n||0);return}sent=true;send({action:'seen_ids',ids:JSON.stringify(ids)}).then(function(j){if(!j.ok)throw 0;badge(Math.max(0,(+b.dataset.n||0)-ids.length))}).catch(function(){sent=false})}
    all.addEventListener('click',function(){all.disabled=true;send({action:'all_seen'}).then(function(j){all.disabled=false;if(!j.ok)throw 0;close2();draw();badge(+b.dataset.fix||0)}).catch(function(){all.disabled=false;if(window.fxToast)fxToast(<?= json_encode(t('حصلت مشكلة. حاول مرة أخرى.')) ?>,'error')})});
    function close2(){items.forEach(function(x){if(x.k!=='ap')x.new=false})}P.addEventListener('transitionend',function(){if(P.hidden||!P.classList.contains('in'))close2()});})();</script>
  <?php endif; ?>
  <details class="relative" data-dropdown>
    <summary class="tb gap-2 ps-1 pe-3 cursor-pointer !text-ink-900">
      <span class="w-8 h-8 rounded-lg bg-gradient-to-br from-brand-600 to-cyan-500 text-[#fff] text-xs flex items-center justify-center font-bold"><?= e($initial) ?></span>
      <span class="text-sm font-medium hidden sm:inline"><?= e($user['name'] ?? '') ?></span>
      <svg class="w-3.5 h-3.5 text-ink-400 hidden sm:block" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
    </summary>
    <div class="menu end-0 mt-2">
      <div class="px-3 py-2 text-xs text-ink-500" dir="ltr" style="text-align:start"><?= e($user['email'] ?? '') ?></div>
      <a href="<?= e(url('account')) ?>" class="menu-item"><?= e(t('حسابي')) ?></a>
      <button type="button" class="menu-item" data-tour-go><?= e(t('جولة تعريفية')) ?></button>
      <?php if (is_admin()): ?><a href="<?= e(url('system')) ?>" class="menu-item"><?= e(t('إعدادات المنصة')) ?></a><?php endif; ?>
      <div class="border-t border-ink-200 my-1.5"></div>
      <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="menu-item"><?= e(t('تسجيل خروج')) ?></button></form>
    </div>
  </details>
</header>

<!-- القائمة الجانبية: ثابتة، واختيار الشركة في آخرها -->
<aside id="sidebar" class="fixed top-16 bottom-0 start-0 w-64 z-30 bg-white border-e border-ink-200 flex flex-col ltr:-translate-x-full rtl:translate-x-full lg:!translate-x-0 transition-transform">
  <nav class="flex-1 overflow-y-auto p-3" id="nv" aria-label="<?= e(t('القائمة الرئيسية')) ?>" data-u="<?= e(url('nav_prefs')) ?>" data-t="<?= e(json_encode(['pin' => t('تثبيت «%s» أعلى القائمة'), 'un' => t('إلغاء تثبيت «%s»'), 'mv' => t('ترتيب «%s»: اسحب، أو استعمل السهمين أعلى وأسفل'), 'ok' => t('ثُبّت أعلى القائمة'), 'no' => t('أُلغي التثبيت'), 'err' => t('لم يُحفظ ترتيب القائمة. أعد المحاولة.')], JSON_UNESCAPED_UNICODE)) ?>">
    <?php // كل صف وكل قسم له موضع أصلي (data-o) يعود إليه عند إلغاء تثبيته
    $np = np_get((int)$user['id']); $nvRow = []; $nvSec = []; $nvTop = ''; $nvLbl = []; $nvO = 0; $nvAct = '';
    foreach ($navItems as $it): ob_start(); ?>
      <?php $isAct = $navActive && $navActive['key'] === $it['key']; if (!empty($it['tabs']) && count($it['tabs']) > 1 && empty($it['flat'])): ?>
        <details class="nav-grp group/ng" data-ng="<?= e($it['key']) ?>" <?= $isAct ? 'open' : '' ?>>
          <summary class="nav-item list-none cursor-pointer select-none <?= $isAct ? 'text-ink-900 font-medium' : '' ?>"><?= $icon($I[$it['key']] ?? $I['dashboard']) ?><span class="flex-1"><?= e($it['label']) ?></span><?= $icon('M6 9l6 6 6-6', 'w-4 h-4 text-ink-400 transition group-open/ng:rotate-180') ?></summary>
          <div class="relative ms-[22px] ps-3 border-s border-ink-200 my-0.5 space-y-0.5">
            <?php foreach ($it['tabs'] as $tk => $tl): $sub = $tk === $active || ($tk === $it['key'] && in_array($active, $it['also'] ?? [], true)); ?>
              <a href="<?= e(url($tk)) ?>"<?= $sub ? ' aria-current="page"' : '' ?> class="flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-[14px] transition <?= $sub ? 'bg-brand-50 text-brand-700 font-semibold' : 'text-ink-600 hover:bg-ink-100 hover:text-ink-900' ?>"><span class="w-1.5 h-1.5 rounded-full <?= $sub ? 'bg-brand-600' : 'bg-ink-300' ?>"></span><span class="truncate"><?= e($tl) ?></span></a>
            <?php endforeach; ?>
          </div>
        </details>
      <?php else: ?>
      <a href="<?= e(nav_href($it)) ?>"<?= $isAct ? ' aria-current="page"' : '' ?> class="nav-item <?= $isAct ? 'nav-on' : '' ?>"<?= ($active ?? '') === 'designer' ? ' title="' . e($it['label']) . '"' : '' ?>><?= $icon($I[$it['key']] ?? $I['dashboard']) ?><span><?= e($it['label']) ?></span><?php if (in_array($it['key'], ['mail', 'ms_teams'], true) && ($active ?? '') !== 'designer'): $navUn = true; ?><span data-un="<?= e($it['key']) ?>" hidden class="nav-un"></span><?php endif; ?></a>
      <?php endif; ?>
    <?php $h = ob_get_clean(); if ($it['section'] === '') { $nvTop .= $h; continue; } $sk = np_section($it['section']); $nvLbl[$sk] = $it['section']; if ($isAct) $nvAct = $sk; $nvO++;
      $h = '<div class="nv" data-nv="' . e($it['key']) . '" data-h="' . $sk . '" data-o="' . $nvO . '" data-l="' . e($it['label']) . '">' . $h . '</div>'; if (in_array($it['key'], $np['p'], true)) { $nvRow[$it['key']] = $h; $nvSec[$sk] = $nvSec[$sk] ?? ''; } else $nvSec[$sk] = ($nvSec[$sk] ?? '') . $h; endforeach;
    $nvO = 0; foreach ($nvSec as $sk => $h) { $nvO++; $nvSec[$sk] = '<div class="nv nv-s" data-nv="' . $sk . '" data-o="' . $nvO . '" data-l="' . e($nvLbl[$sk]) . '"><details' . (in_array($sk, $np['c'], true) ? '' : ' open') . ($nvAct === $sk ? ' data-on' : '') . '><summary class="nav-label">' . e($nvLbl[$sk]) . $icon('M6 9l6 6 6-6', 'w-4 h-4') . '</summary><div class="nv-b">' . $h . '</div></details></div>'; }
    echo $nvTop; ?>
    <div id="nv-p" role="group" aria-label="<?= e(t('المثبّت')) ?>"><?php foreach ($np['p'] as $k) { echo $nvRow[$k] ?? $nvSec[$k] ?? ''; unset($nvSec[$k]); } ?></div>
    <div id="nv-m"><?= implode('', $nvSec) ?></div><p class="sr-only" id="nv-say" role="status"></p>
    <?php if (!$curWs): ?>
      <a href="<?= e(url('workspaces')) ?>" class="nav-item nav-on"><?= $icon($I['team']) ?><span><?= e(t('شركاتي')) ?></span></a>
    <?php endif; ?>
  </nav>
  <script<?= csp_nz() ?>>(function(){var n=document.getElementById('nv'),k='nv-y',w='<?= (int)($curWs['id'] ?? 0) ?>:';try{var v=sessionStorage.getItem(k)||'';if(v.indexOf(w)===0)n.scrollTop=+v.slice(w.length)}catch(e){}var a=n.querySelector('[aria-current=page]');if(a&&a.offsetParent){var r=a.getBoundingClientRect(),b=n.getBoundingClientRect();if(b.height&&(r.top<b.top+8||r.bottom>b.bottom-8))n.scrollTop+=r.top-b.top-b.height/2}addEventListener('pagehide',function(){try{sessionStorage.setItem(k,w+Math.round(n.scrollTop))}catch(e){}})})()</script>

  <details class="relative border-t border-ink-200" data-dropdown>
    <summary class="flex items-center gap-3 p-4 cursor-pointer hover:bg-ink-100">
      <span class="w-10 h-10 rounded-xl border border-ink-200 bg-brand-50 text-brand-700 flex items-center justify-center text-ink-700"><?= $icon('M4 21V5a1 1 0 011-1h9a1 1 0 011 1v16M15 9h4a1 1 0 011 1v11M3 21h18M8 8h3m-3 4h3m-3 4h3') ?></span>
      <span class="flex-1 min-w-0">
        <span class="block text-[15px] text-ink-900 truncate"><?= e($curWs['name'] ?? t('مفيش شركة')) ?></span>
        <span class="block text-xs text-ink-500 truncate"><?= $curWs ? e(role_label($curWs['my_role'])) : t('اعمل شركة أو اقبل دعوة') ?><?= $invites ? ' · <span class="text-rose-600">' . e(t('%s دعوة', count($invites))) . '</span>' : '' ?></span>
      </span>
      <?= $icon('M8 15l4 4 4-4M8 9l4-4 4 4', 'w-4 h-4 text-ink-500') ?>
    </summary>
    <div class="menu bottom-full start-3 mb-2">
      <?php if ($myWorkspaces): ?><div class="px-3 pt-2 pb-1 text-xs text-ink-400"><?= e(t('شركاتك')) ?></div><?php endif; ?>
      <?php if (count($myWorkspaces) > 8): ?><div class="px-2 pb-1"><input id="ws-q" type="search" class="input !py-1.5 text-sm" placeholder="<?= e(t('ابحث عن شركة')) ?>" aria-label="<?= e(t('ابحث عن شركة')) ?>" autocomplete="off"></div><?php endif; ?>
      <div class="ws-l"><?php foreach ($myWorkspaces as $w): $on = $curWs && (int)$curWs['id'] === (int)$w['id']; ?>
        <form method="post" action="<?= e(url('switch')) ?>" data-wsn="<?= e($w['name']) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
          <button class="menu-item <?= $on ? 'bg-ink-200/60 text-ink-900' : '' ?>">
            <span class="w-6 h-6 rounded-md bg-ink-300 text-ink-900 text-xs flex items-center justify-center font-bold shrink-0"><?= e(mb_substr($w['name'], 0, 1)) ?></span>
            <span class="flex-1 truncate"><?= e($w['name']) ?></span>
            <?php if ($on): ?><?= $icon('M5 13l4 4L19 7', 'w-4 h-4') ?><?php endif; ?>
          </button>
        </form>
      <?php endforeach; ?></div>
      <div class="border-t border-ink-200 my-1.5"></div>
      <a href="<?= e(url('workspaces')) ?>" class="menu-item"><?= $icon('M12 5v14M5 12h14', 'w-4 h-4') ?> <?= e(t('شركة جديدة / إدارة الشركات')) ?><?= $invites ? ' <span class="badge bg-rose-50 text-rose-600 ms-auto">' . count($invites) . '</span>' : '' ?></a>
    </div>
  </details>
</aside>
<div id="backdrop" class="fixed inset-0 top-16 bg-black/60 z-20 hidden lg:hidden"></div>

<?php $cpMs = !imp_lim() && current_workspace() && can('copilot.use') && function_exists('mc_get') && (mc_get((int)(current_user()['id'] ?? 0)) || uc_ms_ready());
$cpAi = function_exists('ai_connection') && current_workspace() && can('ai.use') && ai_connection() && (ai_feature_on('assistant') || ai_page_insights((string)($GLOBALS['page'] ?? $active))); $cpOn = $cpAi || $cpMs; ?>
<script<?= csp_nz() ?>>/* الكارت يكبر ويصير الصفحة: يُقرأ قبل أول رسم */(function(){var H=document.documentElement,S=sessionStorage;try{var o=JSON.parse(S.getItem('mo:open')||'null'),g=function(u){return new URL(u,location.href).searchParams.get('id')};if(o&&!o.back&&Date.now()-o.t<6000&&o.id===g(location.href)){H.classList.add('mo-in');setTimeout(function(){H.classList.remove('mo-in')},1600)}}catch(e){}
addEventListener('pagereveal',function(e){var v=e.viewTransition,o=null,c=null;try{o=JSON.parse(S.getItem('mo:open')||'null')}catch(x){}if(v&&o&&o.back&&Date.now()-o.t<6000){[].some.call(document.querySelectorAll('#main a[href*="id="],#main [data-href*="id="]'),function(a){try{if(g(a.getAttribute('href')||a.dataset.href)!==o.id)return}catch(x){return}var k=a.closest(o.sel);if(!k)return;var r=k.getBoundingClientRect();if(!r.width||r.bottom<0||r.top>innerHeight)return true;c=k;return true});S.removeItem('mo:open')}
if(c)c.style.viewTransitionName='vt-card';var f=function(){H.classList.remove('mo-in');if(c)c.style.viewTransitionName=''};v?v.finished.then(f,f):f()})})()</script>
<main class="pt-16 lg:ps-64 min-h-screen transition-[padding] duration-300 <?= $cpOn ? 'lg:pe-14' : '' ?>" id="main" tabindex="-1" style="outline:none">
<?php if (DEMO_MODE && function_exists('demo_bar')) echo demo_bar(); ?>
  <div class="<?= !empty($fullWidth) ? 'px-4 sm:px-6 py-6' : 'px-4 sm:px-6 lg:px-8 py-8 lg:py-10' ?> w-full">
    <?php // الصفحات مترابطة: كل صفحة بتوديك للخطوة اللي قبلها واللي بعدها في الرحلة
      $crmOn2 = $curWs && module_enabled('crm') && can('crm.view'); $R = [];
      $R['knowledge'] = [[t('اكتب منشور من ملفك'), url('compose')], [t('الردود التلقائية بتستخدمه'), url('automations')]];
      $R['compose'] = array_filter([[t('المنشورات (قائمة أو تقويم)'), url('posts')], $crmOn2 ? [t('اعمل صفحة هبوط للمنشور'), url('crm_capture') . '#lp'] : null, [t('أفضل وقت للنشر'), url('analytics', ['tab' => 'timing'])]]);
      $R['posts'] = $R['calendar'] = array_filter([[t('التعليقات على منشوراتك'), url('comments')], [t('أداء المنشورات'), url('analytics')], $crmOn2 ? [t('روابط المنشورات والعملاء اللي جابتهم'), url('crm_reports')] : null]);
      $R['analytics'] = array_filter([[t('التنبيهات'), url('alerts')], [t('التقارير'), url('analytics', ['tab' => 'reports'])], [t('جدول منشور في أحسن وقت'), url('compose')], $crmOn2 ? [t('مبيعات كل مصدر'), url('crm_reports')] : null]);
      $R['comments'] = $R['inbox'] = array_filter([$crmOn2 ? [t('العملاء اللي جم من هنا'), url('prospects')] : null, [t('ردود تلقائية'), url('automations')]]);
      $R['alerts'] = [[t('التحليلات'), url('analytics')], [t('التقارير'), url('analytics', ['tab' => 'reports'])], [t('أداء الرسائل'), url('analytics', ['tab' => 'messages'])]];
      $R['reports'] = [[t('التحليلات'), url('analytics')], [t('التنبيهات'), url('alerts')], [t('أداء الرسائل'), url('analytics', ['tab' => 'messages'])]];
      $R['inbox_analytics'] = [[t('التحليلات'), url('analytics')], [t('التقارير'), url('analytics', ['tab' => 'reports'])], [t('الرسائل'), url('inbox')]];
      $R['ads'] = $R['ad_create'] = $R['ad_builder'] = [[t('عملاء الإعلانات'), url('leads')], [t('الجماهير'), url('ad_audiences')], [t('أداء المحتوى'), url('analytics')]];
      $R['leads'] = [[t('الحملات الإعلانية'), url('ads')], $crmOn2 ? [t('العملاء'), url('prospects')] : null];
      $R['leads'] = array_filter($R['leads']);
      $R['phone_kyc'] = [[t('الأرقام'), url('phone_numbers')]];
      $R['automations'] = $R['automations'] ?? [[t('قاعدة المعرفة'), url('knowledge')], [t('الرسائل'), url('inbox')]];
      foreach (['automations', 'inbox', 'comments'] as $rk) if (isset($R[$rk])) $R[$rk][] = [t('الرد الذكي بالذكاء الاصطناعي'), url('assistant', ['tab' => 'agent'])];
      $R['media'] = [[t('منشور جديد'), url('compose')], [t('المصمم'), url('designer')]];
      $R['tenders'] = $R['competitors'] = $R['vendors'] = $R['crm'] = $R['tenders'] ?? [[t('العملاء'), url('prospects')], [t('منشور جديد'), url('compose')]];
      $R['broadcasts'] = $R['contacts'] = [[t('الرسائل'), url('inbox')], [t('العملاء'), url('prospects')]];
      $R['accounts'] = [[t('منشور جديد'), url('compose')], [t('الرسائل'), url('inbox')]];
      $R['ad_create'] = $R['ad_builder'] = [[t('الجماهير'), url('ad_audiences')], [t('عملاء الإعلانات'), url('leads')]];
      $R['goals'] = [[t('أداء المنشورات'), url('analytics')], [t('منشور جديد'), url('compose')], [t('التنبيهات'), url('alerts')]];
      if ($crmOn2) {
        $R['crm_capture'] = [[t('العملاء اللي اتجمعوا'), url('prospects')], [t('أنهي مصدر بيجيب أكتر'), url('crm_reports')], [t('اكتب منشور بلينك متتبع'), url('compose')]];
        $R['crm_leads'] = [[t('هات عملاء أكتر'), url('crm_capture')], [t('تقارير المبيعات'), url('crm_reports')], [t('الرسائل'), url('inbox')]];
        $R['crm_reports'] = [[t('شغل النهارده'), url('prospects', ['stat' => 'due'])], [t('حسّن المصادر الضعيفة'), url('crm_capture')], [t('أداء المحتوى'), url('analytics')]];
        $R['crm_settings'] = [[t('المصادر وصفحات الهبوط'), url('crm_capture')], [t('العملاء'), url('prospects')]];
        $R['prospects'] = [[t('شغل النهارده'), url('prospects', ['stat' => 'due'])], [t('مصادر العملاء'), url('crm_capture')], [t('التقارير'), url('crm_reports')]];
      }
      $okU = function ($u) { $dp = function_exists('disabled_pages') ? disabled_pages() : []; return !preg_match('/[?&]p=([a-z_]+)/', (string)$u, $m) || (!in_array($m[1], $dp, true) && (($pp = page_permission($m[1])) === null || can($pp))); };
      $rel = array_values(array_filter($R[$active] ?? [], function ($x) use ($okU) { return $okU($x[1]); }));
    ?>
    <?php // هيدر الصفحة: العنوان نفسه زرار بيفتح popover فيه الصفحات الشقيقة والمرتبطة (بدل صف التابات)
      $sibs = (!empty($navActive['tabs']) && count($navActive['tabs']) > 1) ? $navActive['tabs'] : [];
      if (in_array($active, ['content_bank', 'content_plan'], true)) $sibs = []; // المستخدم طلب من غير دروب داون هنا؛ الصفحات دي ليها صف تابات ظاهر
      $sibOn = function ($tk) use ($active, $navActive) { return $tk === $active || ($tk === ($navActive['key'] ?? '') && in_array($active, $navActive['also'] ?? [], true)); };
      $keys = array_keys($sibs); $cur = null; foreach ($keys as $ix => $tk) if ($sibOn($tk)) $cur = $ix;
      $hasPop = $sibs || $rel;
      $pgDesc = ['market_index' => t('أرقام السوق واتجاهاته وتقاريره الجاهزة'), 'tenders' => t('منافسات اعتماد اللي بتطابق معرفة شركتك'), 'crm' => t('شركات تستهدفها وأشخاصها'), 'vendors' => t('شركات توفّر خدماتك ومنتجاتك، وأشخاص التواصل فيها'), 'prospects' => t('كل العملاء من كل مكان في المنصة'), 'competitors' => t('أسعار وعروض منافسينك من مواقعهم'), 'campaign' => t('صفحة هبوط وكوبون ومنشورات في خطوة'), 'crm_leads' => t('القايمة واللوحة والمتابعات'), 'leads' => t('اللي سجّلوا من إعلاناتك'), 'crm_reports' => t('الفريق والمصادر والتوقعات'), 'crm_settings' => t('المراحل والحقول والقواعد'),
        'analytics' => t('أداء منشوراتك'), 'inbox_analytics' => t('سرعة الرد وحجم الرسائل'), 'reports' => t('تقارير PDF ومجدولة'), 'goals' => t('أهداف الشهر والتقدم'), 'alerts' => t('اللي محتاج انتباهك'),
        'posts' => t('كل المنشورات بالفلاتر'), 'calendar' => t('شهر وأسبوع بالسحب والإفلات'), 'approvals' => t('منشورات مستنية موافقة'), 'post_log' => t('مين نشر إيه وإمتى'),
        'waiting' => t('الأطول انتظارًا أولًا'), 'inbox' => t('كل المحادثات'), 'comments' => t('تعليقات منشوراتك'), 'knowledge' => t('خدماتك وأسعارك وجمهورك'), 'media' => t('صورك وفيديوهاتك'), 'accounts' => t('حسابات السوشيال'), 'connectors' => t('SMTP وApollo والذكاء الاصطناعي'),
        'crm_find' => t('دوّر على صناع القرار'), 'ads' => t('حملاتك الشغالة'), 'ad_builder' => t('حملة خطوة بخطوة'), 'ad_create' => t('حملة في دقيقة'), 'ad_audiences' => t('جماهير محفوظة')];
    ?>
    <?php if (empty($hideTitle)):
      // وصف الصفحة يُرسم تحت عنوانها مباشرة، والأزرار بجوارهما
      $pgD = ''; $hx = substr($content, 0, 9000);
      if (preg_match('~<(div|header) class="(?:ui-head|psx-hero|tmx-hero)[^"]*">\s*(<div(?: class="min-w-0")?>\s*)?(<p(?: class="!mt-0")?>(?:(?!</p>|\sid=).)*</p>)\s*~su', $hx, $hm, PREG_OFFSET_CAPTURE)) {
        $at = $hm[0][1]; $end = $at + strlen($hm[0][0]); $tail = substr($content, $end, 60); $ok = true; $keep = substr($hm[0][0], 0, strcspn($hm[0][0], '>') + 1);
        if (($hm[2][0] ?? '') !== '') { if (strncmp($tail, '</div>', 6) === 0) { $end += 6; $tail = substr($tail, 6); } else $ok = false; }
        if ($ok && !preg_match('~<h1|<form|<table~', substr($content, 0, $at))) {
          $pgD = $hm[3][0]; $cl = '</' . $hm[1][0] . '>'; $lt = ltrim($tail);
          if (strncmp($lt, $cl, strlen($cl)) === 0) { $keep = ''; $end += strlen($tail) - strlen($lt) + strlen($cl); }
          $content = substr($content, 0, $at) . $keep . substr($content, $end);
        }
      } ?>
    <div class="pg-head flex flex-wrap items-center gap-2 mb-6 min-w-0<?= $pgD !== '' ? ' has-d' : '' ?>">
      <?php if ($hasPop): ?>
        <h1 class="min-w-0 max-w-full m-0"><button type="button" id="pg-sw-btn" popovertarget="pg-sw" class="group flex items-center gap-2 min-w-0 rounded-xl -ms-2 px-2 py-1 hover:bg-ink-100 transition text-start max-w-full">
          <span class="min-w-0"><?php if ($sibs && ($navActive['label'] ?? '') !== $title): ?><span class="block text-xs font-normal text-ink-500" aria-hidden="true"><?= e($navActive['label']) ?></span><?php endif; ?>
            <span class="flex items-center gap-2"><span class="pg-t truncate"><?= e($title) ?></span><?= $icon('M6 9l6 6 6-6', 'w-5 h-5 text-ink-400 group-hover:text-ink-700 transition') ?></span></span>
        </button></h1>
        <div id="pg-sw" popover class="m-0 w-[min(560px,94vw)] rounded-2xl border border-ink-200 bg-white p-0 shadow-2xl text-ink-900 backdrop:bg-transparent">
          <div class="grid <?= $sibs && $rel ? 'sm:grid-cols-[1.3fr_1fr]' : '' ?>">
            <?php if ($sibs): ?><div class="p-2"><div class="px-2 pt-1 pb-2 text-[11px] font-semibold text-ink-400"><?= e($navActive['label']) ?></div>
              <?php $n = 0; foreach ($sibs as $tk => $tl): $n++; $on = $sibOn($tk); ?>
                <a href="<?= e(url($tk)) ?>" data-sw-k="<?= $n ?>"<?= $on ? ' aria-current="page"' : '' ?> class="flex items-center gap-3 rounded-xl px-2.5 py-2 <?= $on ? 'bg-brand-50' : 'hover:bg-ink-50' ?>">
                  <span class="w-8 h-8 rounded-lg grid place-items-center <?= $on ? 'bg-brand-600 text-[#fff]' : 'bg-ink-100 text-ink-600' ?>"><?= $icon($I[$tk] ?? $I[$navActive['key']] ?? $I['dashboard'], 'w-4 h-4') ?></span>
                  <span class="flex-1 min-w-0"><span class="block text-sm <?= $on ? 'font-semibold text-brand-800' : 'font-medium' ?>"><?= e($tl) ?></span><?php if (!empty($pgDesc[$tk])): ?><span class="block text-[11px] text-ink-500 truncate"><?= e($pgDesc[$tk]) ?></span><?php endif; ?></span>
                  <kbd class="text-[10px] font-mono text-ink-400 border border-ink-200 rounded px-1"><?= $n ?></kbd>
                </a>
              <?php endforeach; ?></div><?php endif; ?>
            <?php if ($rel): ?><div class="p-2 <?= $sibs ? 'border-t sm:border-t-0 sm:border-s border-ink-100 bg-ink-50/60' : '' ?>"><div class="px-2 pt-1 pb-2 text-[11px] font-semibold text-ink-400"><?= e(t('الخطوة اللي بعدها')) ?></div>
              <?php foreach ($rel as [$rl, $ru]): ?><a href="<?= e($ru) ?>" class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm text-ink-700 hover:bg-white hover:text-brand-700"><?= $icon('M5 12h14M13 6l6 6-6 6', 'w-4 h-4 text-ink-400 rtl:-scale-x-100') ?><span class="min-w-0 truncate"><?= e($rl) ?></span></a><?php endforeach; ?></div><?php endif; ?>
          </div>
          <div class="flex items-center gap-3 border-t border-ink-100 px-4 py-2 text-[11px] text-ink-400"><?php if ($sibs): ?><span>1-<?= min(9, count($sibs)) ?> <?= e(t('للتنقل')) ?></span><span>[ ] <?= e(t('اللي قبلها واللي بعدها')) ?></span><?php endif; ?><span class="ms-auto">Ctrl K <?= e(t('للبحث في كل حاجة')) ?></span></div>
        </div>
      <?php else: ?>
        <h1 class="pg-t"><?= e($title) ?></h1>
      <?php endif; ?>
      <?php if ($pgD !== ''): ?><div class="pg-desc"><?= $pgD ?></div><?php endif; ?>
      <div class="pg-acts" id="pg-acts"><?= ($opts['actions'] ?? '') . trim((string)($GLOBALS['__pa'] ?? '')) ?></div>
      <script<?= csp_nz() ?>>/* أزرار الترويسة الزائدة في قائمة واحدة، قبل أول رسم للصفحة */
      (function () { var box = document.getElementById('pg-acts'), it = [], out = function (n) { [].forEach.call(n.children, function (c) { if (getComputedStyle(c).display === 'contents') out(c); else if (c.offsetWidth) it.push(c); }); }; out(box);
        if (it.length < 5) return; var mv = it.filter(function (c) { return /^(A|BUTTON)$/.test(c.tagName) && c.classList.contains('btn-ghost') && !c.hasAttribute('aria-haspopup') && !c.hasAttribute('aria-expanded') && c.textContent.trim(); }).slice(1); if (mv.length < 2) return;
        var d = document.createElement('details'), m = document.createElement('div'); d.className = 'fm-more pa-more'; d.innerHTML = '<summary class="btn-ghost"><?= str_replace(["'", "\n"], ['&#39;', ''], ui_icon('dots', 'w-4 h-4')) ?><span></span></summary>'; d.querySelector('span').textContent = <?= json_encode(t('المزيد'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>; m.className = 'fm-menu'; d.appendChild(m); mv[0].before(d); mv.forEach(function (b) { m.appendChild(b); });
        d.addEventListener('toggle', function () { m.style.translate = ''; if (!d.open) return; var r = m.getBoundingClientRect(), x = r.left < 8 ? 8 - r.left : (r.right > innerWidth - 8 ? innerWidth - 8 - r.right : 0); if (x) m.style.translate = x + 'px 0'; });
        document.addEventListener('click', function (e) { if (d.open && !(d.contains(e.target) && !m.contains(e.target))) d.open = false; }); d.addEventListener('keydown', function (e) { if (e.key === 'Escape' && d.open) { d.open = false; d.firstChild.focus(); } }); })();</script>
    </div>
    <?php endif; ?>
    <?php foreach (take_flashes() as $f):
      $cls = $f['type'] === 'error' ? 'bg-red-50 text-red-700 border-red-200' : ($f['type'] === 'info' ? 'bg-sky-50 text-sky-800 border-sky-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'); ?>
      <div data-flash="<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>" class="mb-4 border rounded-lg px-4 py-3 text-sm <?= $cls ?>"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
    <?php if (!empty($_SESSION['impersonator'])): ?>
      <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-800 px-4 py-3 text-sm flex flex-wrap items-center gap-3">
        <span><?= e(t(imp_lim() ? 'انت داخل دلوقتي بحساب %s عشان تشوف اللي هو شايفه.' : 'أنت الآن داخل بحساب %s، ولك كل الصلاحيات.', ($user['name'] ?? '') . ' (' . ($user['email'] ?? '') . ')')) ?></span>
        <form method="post" action="<?= e(url('impersonate_stop')) ?>" class="ms-auto"><?= csrf_field() ?><button class="btn-ghost !py-1 text-xs"><?= e(t('رجوع لحسابي')) ?></button></form>
      </div>
    <?php endif; ?>
    <?php if (($pv = pv_now()) && ws('__pv')): ?>
      <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-800 px-4 py-3 text-sm flex flex-wrap items-center gap-3" role="status">
        <span style="flex:1 1 260px;min-width:0"><b><?= e(t('معاينة كما يرى %s الشركة (%s)', (string)$pv['name'], role_label((string)ws('my_role')))) ?></b><br><?= e(t('للتصفح فقط: لا يُحفظ شيء. القوائم التي تخص المستخدم نفسه، مثل «عملائي» وإشعاراته، تعرض بياناتك أنت. تنتهي وحدها بعد نصف ساعة.')) ?></span>
        <form method="post" action="<?= e(url('preview_exit')) ?>" data-no-ajax class="ms-auto"><?= csrf_field() ?><button class="btn-ghost !py-1 text-xs"><?= e(t('إنهاء المعاينة')) ?></button></form>
      </div>
    <?php endif; ?>
    <?php if ($active !== 'account' && ($tn = tfa_need()) && !$tn['late']): ?><a href="<?= e(url('account') . '#acx-2fa') ?>" class="block mb-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-lg px-4 py-3 text-sm"><?= e(t('شركتك تُلزم فريقها بالتحقق بخطوتين ابتداءً من %s.', "\u{2066}" . fmt_date(gmdate('Y-m-d H:i:s', $tn['until']) . 'Z', 'd/m/Y h:i A') . "\u{2069}")) ?> <u><?= e(t('فعّله الآن')) ?></u></a><?php endif; ?>
    <?php $ann = trim((string)setting('announcement', '')); if (($annU = (int)setting('announcement_until', '')) > 0 && $annU <= time()) $ann = ''; if ($ann !== ''): $annType = setting('announcement_type', 'info'); ?>
      <div class="mb-4 rounded-xl border px-4 py-3 text-sm <?= $annType === 'warning' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-brand-50 border-brand-200 text-brand-800' ?>"><?= nl2br(e($ann)) ?></div>
    <?php endif; ?>
    <?php foreach (function_exists('po_banner') && $active !== 'admin' ? po_banner() : [] as [$pm, $ph]): ?><a href="<?= e(url('admin') . $ph) ?>" class="block mb-4 bg-amber-50 border border-amber-200 text-amber-800 rounded-lg px-4 py-3 text-sm"><?= e($pm) ?> <u><?= e(t('التفاصيل')) ?></u></a><?php endforeach; ?>
    <?php if (setting('maintenance', '0') === '1' && is_admin()): ?>
      <div class="mb-4 rounded-xl border border-red-200 bg-red-50 text-red-700 px-4 py-2 text-xs"><?= e(t('وضع الصيانة شغال: المستخدمين العاديين مش هيقدروا يدخلوا.')) ?> <a class="underline" href="<?= e(url('system')) ?>"><?= e(t('إعدادات المنصة')) ?></a></div>
    <?php endif; ?>
    <?php if ($invites && $active !== 'workspaces'): ?>
      <a href="<?= e(url('workspaces')) ?>" class="block mb-4 bg-amber-50 border border-amber-200 text-amber-700 rounded-lg px-4 py-3 text-sm"><?= e(t('عندك')) ?> <?= count($invites) ?> <?= e(t('دعوة لشركة مستنية ردك ←')) ?></a>
    <?php endif; ?>
    <?= $content ?>
    <p class="mt-12 text-xs text-ink-400 ver"><span><?= e(t('الإصدار')) ?> <?= e(APP_VERSION) ?></span><a class="pwf" href="https://navid.sa" target="_blank" rel="noopener" dir="ltr" aria-label="Powered by Navid"><span>Powered by</span><img class="pw-l" src="<?= e(base_url()) ?>/assets/navid-d.png" width="55" height="26" alt="" loading="lazy"><img class="pw-d" src="<?= e(base_url()) ?>/assets/navid-w.png" width="55" height="26" alt="" loading="lazy"></a></p>
  </div>
</main>
<dialog id="modal" aria-labelledby="modalTitle" class="w-[min(960px,95vw)] h-[min(760px,90vh)] p-0 rounded-2xl border border-ink-200 bg-ink-50 shadow-2xl backdrop:bg-black/50">
  <div class="flex items-center justify-between px-5 h-14 border-b border-ink-200 bg-white">
    <b id="modalTitle" class="text-ink-900"></b>
    <button type="button" data-modal-close class="p-2 rounded-lg hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>">✕</button>
  </div>
  <iframe id="modalFrame" class="w-full h-[calc(100%-3.5rem)] bg-ink-50" title=""></iframe>
</dialog>
<script src="assets/app.js?v=<?= asset_v('assets/app.js') ?>"></script>
<script<?= csp_nz() ?>>window.DPICK = window.DPICK || <?= json_encode(['now' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i'), 'tz' => function_exists('ab_tz_label') ? ab_tz_label() : site_timezone()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<script src="assets/date-pick.js?v=<?= asset_v('assets/date-pick.js') ?>"></script>
<script src="assets/fx.js?v=<?= asset_v('assets/fx.js') ?>" defer></script>
<script src="assets/fx-forms.js?v=<?= asset_v('assets/fx-forms.js') ?>" defer></script>
<link rel="stylesheet" href="assets/glow.css?v=<?= asset_v('assets/glow.css') ?>"><div class="glw" aria-hidden="true"><i></i><i></i><i></i></div><div class="glf" aria-hidden="true"><i></i></div>
<link rel="stylesheet" href="assets/motion.css?v=<?= asset_v('assets/motion.css') ?>"><script src="assets/motion.js?v=<?= asset_v('assets/motion.js') ?>" defer></script><script<?= csp_nz() ?> data-ws="<?= (int)($curWs['id'] ?? 0) ?>-<?= (int)(current_user()['id'] ?? 0) ?>" src="assets/motion-app.js?v=<?= asset_v('assets/motion-app.js') ?>" defer></script><script src="assets/motion-ai.js?v=<?= asset_v('assets/motion-ai.js') ?>" defer></script>
<script type="application/json" id="mn-c"><?= json_encode(['split' => url('split'), 'lead' => url('prospects', ['ajax' => 'peek', 'id' => '']), 'ven' => url('vendors', ['ajax' => 'peek', 'id' => '']), 'who' => (int)($curWs['id'] ?? 0) . '-' . (int)(current_user()['id'] ?? 0),
  't' => ['pk' => t('معاينة'), 'open' => t('فتح'), 'call' => t('اتصال'), 'mail' => t('بريد'), 'side' => t('بجانب هذه الصفحة'), 'drop' => t('أفلت هنا لفتح الصفحتين معًا'), 'prev' => t('السابق'), 'next' => t('التالي'), 'done' => t('تم'), 'skip' => t('إنهاء الجولة')],
  'tour' => [['#ck-open,#ck-open-m', t('ابحث عن أي شيء'), t('عميل أو منشور أو صفحة: اكتب اسمه وانتقل إليه مباشرة.')], ['#nv', t('كل الأقسام هنا'), t('ثبّت ما تستعمله كثيرًا أعلى القائمة، واسحب أي صفحة إلى حافة الشاشة لتفتح بجانب صفحتك.')], ['#sidebar>details', t('شركاتك'), t('انتقل بين الشركات من هنا. لكل شركة بياناتها وفريقها.')], ['#tb-bell', t('التنبيهات'), t('المتابعات والموافقات وما يحتاج انتباهك.')], ['#cp-rail,#cp-fab', t('المساعد'), t('اسأله عن بياناتك، أو اطلب منه خطوة في الصفحة المفتوحة.')], ['body>header details[data-dropdown]>summary', t('حسابك'), t('كلمة المرور والإشعارات، وهذه الجولة متى أردتها.')]]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script<?= csp_nz() ?>>(function(){var d=0,E=['pointermove','touchstart','focusin','dragstart'];function go(){if(d)return;d=1;E.forEach(function(k){removeEventListener(k,go,true)});var l=document.createElement('link'),s=document.createElement('script');l.rel='stylesheet';l.href='assets/motion-nav.css?v=<?= asset_v('assets/motion-nav.css') ?>';s.src='assets/motion-nav.js?v=<?= asset_v('assets/motion-nav.js') ?>';document.head.appendChild(l);document.head.appendChild(s)}E.forEach(function(k){addEventListener(k,go,{capture:true,passive:true})})})()</script>
<?php if ($curWs && in_array($active, ['inbox', 'comments', 'automations', 'wa_templates', 'broadcasts'], true) && function_exists('kb_profile_snips') && ($kbp = kb_profile_snips())): ?>
<script<?= csp_nz() ?>>window.KBP = <?= json_encode(['items' => $kbp, 'btn' => t('من ملف الشركة'), 'edit' => t('عدّل ملف الشركة'), 'long' => t('لا يتسع الحقل لهذا النص. الحد الأقصى %s حرف.'), 'url' => url('knowledge')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<script src="assets/kb-snips.js?v=<?= asset_v('assets/kb-snips.js') ?>" defer></script>
<?php endif; ?>
<script src="assets/live.js?v=<?= asset_v('assets/live.js') ?>"></script>
<?php if ($cpOn): $cpKeys = ai_page_insights((string)($GLOBALS['page'] ?? $active)); ?>
<!-- لوحة ✨ الجانبية -->
<button type="button" id="cp-rail" data-cp-toggle class="group hidden lg:flex fixed top-16 bottom-0 end-0 z-50 w-14 flex-col items-center gap-4 py-5 border-s border-ink-200 bg-white text-brand-600 hover:bg-gradient-to-b hover:from-brand-50 hover:to-cyan-50/60 hover:text-brand-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-500 transition-colors" title="<?= e(t('اسأل الذكاء الاصطناعي')) ?> (Ctrl+J)" aria-label="<?= e(t('اسأل الذكاء الاصطناعي')) ?>">
  <svg class="w-6 h-6 transition group-hover:scale-110 group-hover:rotate-12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>
  <span class="text-xs font-medium tracking-wide text-ink-500 group-hover:text-brand-700 transition" style="writing-mode:vertical-rl"><?= e(t('اسأل الذكاء الاصطناعي')) ?></span>
  <kbd class="mt-auto rounded-md border border-ink-200 bg-ink-50 px-1 py-0.5 text-[9px] font-mono text-ink-400 opacity-0 group-hover:opacity-100 transition" dir="ltr">Ctrl J</kbd>
</button>
<?php if ($cpAi && ai_feature_on('assistant') && can('ai.pilot')): ?><form id="pg" class="pg" data-no-ajax novalidate aria-label="<?= e(t('أنجزها لي')) ?>" data-ex="<?= e(json_encode(pl_examples((string)($active ?? '')), JSON_UNESCAPED_UNICODE)) ?>">
<div class="pg-x" id="pg-x" hidden><p><?= e(t('اكتب ما تريد، وسأنفذه في الصفحة أمامك. لا أحفظ شيئًا إلا بإذنك.')) ?></p><div class="pg-e"></div></div>
<button type="button" class="pg-b" aria-expanded="false" aria-controls="pg-i"><span class="pg-ic"><?= ui_icon('pointer', 'w-4 h-4') ?></span><span><?= e(t('أنجزها لي')) ?></span></button>
<button type="button" class="pg-h" aria-label="<?= e(t('إخفاء زر أنجزها لي')) ?>" title="<?= e(t('إخفاء')) ?>"><svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button><button type="button" class="pg-r" hidden aria-label="<?= e(t('إظهار زر أنجزها لي')) ?>" title="<?= e(t('إظهار زر أنجزها لي')) ?>"><?= ui_icon('pointer', 'w-4 h-4') ?></button>
<span class="pg-f" hidden><span class="pg-ic"><?= ui_icon('pointer', 'w-4 h-4') ?></span><input id="pg-i" type="text" maxlength="8000" dir="auto" autocomplete="off" enterkeyhint="go" aria-label="<?= e(t('أنجزها لي')) ?>"><button type="submit" class="pg-s"><?= e(t('ابدأ')) ?></button></span></form><?php endif; ?>
<button type="button" id="cp-fab" data-cp-toggle class="<?= in_array($active ?? '', ['compose', 'post_edit', 'designer', 'inbox', 'my_wa', 'admin_wa'], true) ? '!bottom-24 ' : '' ?>lg:hidden fixed bottom-5 end-5 z-40 w-14 h-14 rounded-full text-[#fff] shadow-xl shadow-brand-600/30 bg-gradient-to-br from-brand-600 via-cyan-500 to-lime-400 flex items-center justify-center" aria-label="<?= e(t('اسأل الذكاء الاصطناعي')) ?>">
  <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>
</button>
<script<?= csp_nz() ?>>(function(){var f=document.getElementById('cp-fab'),y=0,k=0;if(!f)return;function on(e){var t=e.target===document?document.scrollingElement:e.target;if(!t||t.scrollTop===undefined||t.closest&&t.closest('#cp')||t.clientHeight<innerHeight*.4)return;var s=t.scrollTop;if(t!==k){k=t;y=s;return}if(Math.abs(s-y)<12)return;f.classList.toggle('off',s>y&&s>60);var g=document.getElementById('pg');if(g)g.classList.toggle('sc',s>y&&s>60);y=s}
addEventListener('scroll',on,{passive:true,capture:true});document.addEventListener('focusin',function(e){if(e.target.matches('textarea,input:not([type=checkbox]):not([type=radio])')&&!e.target.closest('#cp'))f.classList.add('off')});document.addEventListener('focusout',function(){f.classList.remove('off')})})();</script>
<aside id="cp" inert aria-hidden="true" role="dialog" aria-label="<?= e(t('اسأل الذكاء الاصطناعي')) ?>" class="group/cp fixed z-40 top-16 bottom-0 end-0 w-full sm:w-[26rem] bg-white border-s border-ink-200 shadow-2xl lg:shadow-none flex flex-col translate-x-full rtl:-translate-x-full opacity-0 pointer-events-none transition-all duration-300 ease-out">
  <div id="cp-grip" class="hidden lg:block absolute inset-y-0 -start-1 w-2 cursor-col-resize z-10 after:absolute after:inset-y-0 after:start-[3px] after:w-0.5 after:bg-brand-500 after:opacity-0 hover:after:opacity-100 after:transition" title="<?= e(t('اسحب لتغيير العرض')) ?>"></div>
  <div class="flex items-center gap-2 px-4 h-14 border-b border-ink-200 shrink-0">
    <span class="w-8 h-8 rounded-xl bg-gradient-to-br from-brand-600 to-cyan-500 text-[#fff] flex items-center justify-center"><?= ai_icon('spark', 'w-4 h-4') ?></span>
    <div class="flex-1 min-w-0"><b class="block text-sm text-ink-900 leading-tight truncate"><?= e(t('الذكاء الاصطناعي')) ?></b><span class="block text-[11px] text-ink-500 truncate"><?= e($title) ?></span></div>
    <button type="button" id="cp-hist" class="p-2 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100" title="<?= e(t('المحادثات السابقة')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M3 12a9 9 0 103-6.7L3 8M3 3v5h5M12 7v5l3 2"/></svg></button>
    <button type="button" id="cp-clear" class="p-2 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100" title="<?= e(t('محادثة جديدة')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></button>
    <button type="button" id="cp-wide" class="hidden lg:block p-2 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100" title="<?= e(t('توسيع')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 9V4h5M20 15v5h-5M4 4l6 6M20 20l-6-6"/></svg></button>
    <button type="button" data-cp-toggle class="p-2 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100" title="<?= e(t('إغلاق')) ?> (Esc)"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
  </div>
  <?php if ($cpMs): ?><div class="cp-tabs<?= $cpAi ? '' : ' hidden' ?>"><div class="mi-seg" role="group" aria-label="<?= e(t('من يجيب؟')) ?>"><button type="button" data-cpm="ai" aria-pressed="true"><?= e(t('مساعد المنصة')) ?></button><button type="button" data-cpm="ms" aria-pressed="false">Copilot</button></div></div><div id="cp-ms" class="hidden" data-u="<?= e(url('ms_copilot', ['panel' => 1])) ?>"></div><?php endif; ?>
  <div id="cp-thread" role="log" aria-live="off" aria-label="<?= e(t('محادثة المساعد')) ?>" class="flex-1 overflow-y-auto px-4 py-4 space-y-4 scroll-smooth"></div>
  <?php if ($cpAi && ai_feature_on('assistant')): ?>
  <form id="cp-form" class="p-3 border-t border-ink-200 shrink-0">
    <div class="rounded-2xl border border-ink-200 bg-ink-50 focus-within:border-brand-400 focus-within:ring-4 focus-within:ring-brand-500/15 transition">
      <textarea id="cp-input" rows="1" maxlength="2000" class="block w-full resize-none bg-transparent !bg-transparent border-0 px-3.5 pt-3 pb-1 text-sm focus:ring-0 outline-none max-h-40" placeholder="<?= e(t('اسأل عن أرقامك، اطلب كتابة منشور، أو اسأل كيف تفعل شيئًا...')) ?>"></textarea>
      <div class="flex items-center gap-2 px-2 pb-2">
        <label class="inline-flex items-center gap-1.5 text-[11px] text-ink-500 cursor-pointer select-none rounded-lg px-2 py-1 hover:bg-ink-100" title="<?= e(t('يرسل محتوى الصفحة الظاهر مع سؤالك')) ?>"><input type="checkbox" id="cp-page" class="w-3.5 h-3.5"> <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M7 3h7l5 5v13H7zM14 3v5h5"/></svg> <?= e(t('اقرأ هذه الصفحة')) ?></label>
        <button type="button" id="cp-mic" class="hidden w-8 h-8 rounded-xl text-ink-500 hover:text-ink-900 hover:bg-ink-100 flex items-center justify-center transition" title="<?= e(t('تحدّث')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 3a3 3 0 013 3v6a3 3 0 01-6 0V6a3 3 0 013-3zM5 11a7 7 0 0014 0M12 18v3"/></svg></button>
        <button id="cp-send" class="ms-auto w-8 h-8 rounded-xl bg-brand-600 text-[#fff] flex items-center justify-center hover:brightness-110 disabled:opacity-40" aria-label="<?= e(t('إرسال')) ?>"><svg class="w-4 h-4 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
      </div>
    </div>
    <p class="text-[10px] text-ink-400 mt-1.5 px-1">Enter <?= e(t('للإرسال')) ?> · Shift+Enter <?= e(t('لسطر جديد')) ?> · <b class="font-semibold text-ink-500">/</b> <?= e(t('للأوامر')) ?> · Ctrl+J</p>
  </form>
  <?php endif; ?>
</aside>
<script<?= csp_nz() ?>>window.CP = <?= json_encode(['title' => $title, 'chat' => $cpAi && ai_feature_on('assistant'), 'ai' => $cpAi, 'load' => t('جارٍ التحميل...'), 'again' => t('إعادة المحاولة'),
  'hi' => t('أهلًا! أنا مساعدك في المنصة كلها.'), 'hiSub' => t('أصل إلى كل صفحات المنصة وأنفّذ عليها حسب صلاحياتك. جرّب:'),
  'samples' => [t('أعطني نظرة شاملة على الشركة اليوم'), t('كم عميلًا جديدًا عندي، ومن يحتاج متابعة؟'), t('ما المنافسات المناسبة لنا هذا الأسبوع؟'), t('ما أفضل وقت للنشر على لينكدإن؟')],
  'spark' => ai_icon('spark', 'w-3.5 h-3.5'), 'sparkBig' => ai_icon('spark', 'w-7 h-7'), 'copy' => t('نسخ'), 'insert' => t('إدراج في الخانة'), 'run' => t('تشغيل'), 'thinking' => t('يفكر...'), 'csv' => t('تحميل CSV'), 'err' => t('حصلت مشكلة في الاتصال. جرب تاني.'), 'confirmClear' => t('بدء محادثة جديدة؟'),
  'va' => ['show' => t('أرني مكان «%s»')],
  'vl' => $cpAi && can('ai.voice') ? vl_words() + ['live' => vl_key() !== '', 'or' => vo_key() !== ''] : null, 'vlSrc' => 'assets/voice-call.js?v=' . asset_v('assets/voice-call.js'), 'steps' => t('خطوات المساعد: %s'), 'plSrc' => 'assets/pilot.js?v=' . asset_v('assets/pilot.js'), 'pl' => ['cr' => $cpAi && ai_feature_on('assistant') && can('ai.pilot') ? crew_words() + ['src' => 'assets/pilot-crew.js?v=' . asset_v('assets/pilot-crew.js'), 'id' => 'crew-' . (int)ws('id') . '-' . (int)(current_user()['id'] ?? 0), 'avg' => crew_avg((int)ws('id')), 'bk' => t('أكمل ما بدأه الفريق')] : null, 'px' => $cpAi ? array_map(function ($k, $n) { return [$n, url($k)]; }, array_keys(pl_extra()), array_values(pl_extra())) : [], 'k' => (string)($GLOBALS['page'] ?? $active), 't' => t('المساعد ينفّذ في الصفحة'), 'of' => t('المهمة %1 من %2: %3'), 'split' => t('قسّمت طلبك، وعدد المهام %s. أبدأ بالأولى.'), 'sum' => t('أنجزت %1 من %2.'), 'left' => t('لم تكتمل'), 'pv' => t('هذه خطتي، وعدد مهامها %s. عدّلها أو احذف منها، ثم ابدأ.'), 'pvgo' => t('ابدأ التنفيذ'), 'pvadd' => t('أضف مهمة'), 'pvd' => t('احذف المهمة %s'), 'pvn' => t('المهمة %s'), 'uses' => t('تستخدم نتيجة المهمة %s'), 'pvq' => t('سأسألك عن قيمة ناقصة هنا'), 'kept' => t('حفظت «%s» للمهام التالية'), 'choose' => t('اختر المطلوب لأكمل به: %s'), 'need' => t('لم أصل إلى هذه القيمة من مهمة سابقة: %s. اكتبها لأكمل.'), 'retry' => t('انقطع الاتصال. أعيد المحاولة…'), 'again' => t('أكمل من حيث توقفت'), 'file' => t('اختر الملف في «%s»، وسأكمل بعدها.'), 'later' => t('أؤجل هذه المهمة وأكمل الباقي.'), 'isit' => t('هل هذا ما تقصده؟'), 'isyes' => t('نعم، هذا هو'), 'isno' => t('لا، ليس هذا'), 'isn' => t('ما الذي تقصده؟'), 'isph' => t('اكتب ما تقصده وسأكمل'), 'which' => t('وجدت أكثر من نتيجة بهذا الاسم. أيها تقصد؟'), 'fix' => t('لم أصل إلى المطلوب. ما التصحيح؟'), 'next' => t('صحّح أو اطلب شيئًا آخر'), 'help0' => t('لم أجد المطلوب هنا. ما الذي تقصده بالضبط؟'), 'help' => t('لم أجد «%s» هنا. ما الذي تقصده بالضبط؟'), 'reply' => t('أكمل'), 'ph' => t('اكتب ردك هنا'), 'hint' => t('اكتب المهمة أولًا، مثل: أضف عميلًا اسمه خالد من شركة المدى'), 'mode' => t('وضع التنفيذ أمامك: اكتب المهمة ثم اضغط إرسال، وسأنفذها في الصفحة.'), 'think' => t('أقرأ الصفحة وأحدد الخطوة التالية…'), 'open' => t('أفتح «%s»'), 'fill' => t('أكتب في «%s»'), 'press' => t('أضغط «%s»'), 'ask' => t('الخطوة التالية «%s». راجع ما كتبته قبل الموافقة.'), 'yes' => t('موافق على «%s»'), 'hand' => t('جهّزته لك. راجعه ثم اضغط «%s» بنفسك، وسأكمل بعدها.'), 'skip' => t('تخطَّ وأكمل'), 'none' => t('لم أجد خطوة أنفذها لهذه المهمة من هذه الصفحة. اكتبها بتفصيل أكثر.'), 'done' => t('انتهيت. راجع النتيجة في الصفحة.'), 'asks' => t('أجب عن سؤال الصفحة، وسأكمل بعدها.'), 'stop' => t('أوقف المساعد'), 'close' => t('إغلاق'), 'stopped' => t('أوقفت المساعد. ما كتبه في الصفحة باقٍ كما هو.'), 'you' => t('توقف المساعد لأنك بدأت العمل في الصفحة.'), 'miss' => t('لم أجد «%s» في هذه الصفحة، فتوقفت.'), 'long' => t('المهمة أطول من المتاح في مرة واحدة. قسّمها ثم اطلب الجزء التالي.'), 'err' => t('تعذّر الاتصال، فتوقفت. حاول مرة أخرى.')],
  'actYes' => t('نفّذ'), 'actNo' => t('إلغاء'), 'actRun' => t('جارٍ التنفيذ…'), 'histT' => t('المحادثات السابقة'), 'histEmpty' => t('لا توجد محادثات محفوظة بعد.'), 'histDel' => t('حذف المحادثة؟'), 'histBack' => t('رجوع'), 'regen' => t('رد تاني'), 'good' => t('رد مفيد'), 'bad' => t('رد مش مفيد'), 'stop' => t('إيقاف'), 'stopped' => t('تم الإيقاف'), 'newer' => t('رسائل جديدة'), 'page' => $cpKeys,
  'refine' => [[t('أقصر'), t('اختصر ردك السابق للنصف بنفس المعنى.')], [t('أطول وأوضح'), t('وسّع ردك السابق بتفاصيل وأمثلة أكثر.')], [t('بالإنجليزي'), t('ترجم ردك السابق للإنجليزية.')], [t('نقاط'), t('أعد كتابة ردك السابق كنقاط مختصرة.')], [t('حوّله لمنشور'), t('حوّل ردك السابق لمنشور سوشيال ميديا جاهز للنشر.')]],
  'cmds' => [[t('اقرأ هذه الصفحة (تشغيل/إيقاف)'), 'page', 'M7 3h7l5 5v13H7zM14 3v5h5'], [t('توسيع اللوحة'), 'wide', 'M4 9V4h5M20 15v5h-5M4 4l6 6M20 20l-6-6'], [t('محادثة جديدة'), 'clear', 'M12 5v14M5 12h14'], [t('اكتب منشورًا'), t('اكتب منشورًا لشركتي عن أحدث عروضنا.'), 'M4 20h4L18.5 9.5a2.1 2.1 0 00-4-4L4 16v4z'], [t('لخّص أداء الأسبوع'), t('لخّص أداء الأسبوع الماضي بالأرقام.'), 'M4 20V10M10 20V4M16 20v-8M21 20H3']]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<link rel="stylesheet" href="assets/pilot.css?v=<?= asset_v('assets/pilot.css') ?>">
<?php if ($cpMs): ?><script src="assets/ms-copilot.js?v=<?= asset_v('assets/ms-copilot.js') ?>"></script><?php endif; ?>
<script src="assets/copilot.js?v=<?= asset_v('assets/copilot.js') ?>"></script>
<?php endif; ?>

<?php if ($curWs):
  $ckPages = []; foreach ($navItems as $it) { if ($it['key'] === 'admin') continue; foreach (($it['tabs'] ?? [$it['key'] => $it['label']]) as $tk => $tl) $ckPages[] = ['k' => $tk, 'l' => $tl, 'g' => $it['label'] !== $tl ? $it['label'] : '', 's' => $it['section'], 'u' => url($tk), 'i' => $I[$it['key']] ?? $I['dashboard']]; }
  $ckAct = [];
  if (can('posts.create')) { $ckAct[] = ['l' => t('اكتب منشور جديد'), 'u' => url('compose'), 'k' => 'n']; $ckAct[] = ['l' => t('رفع منشورات من Excel'), 'u' => url('bulk')]; }
  if (module_enabled('crm') && can('crm.view')) { $ckAct[] = ['l' => t('ضيف عميل جديد'), 'u' => url('prospects') . '#add', 'k' => 'l']; $ckAct[] = ['l' => t('شغل النهارده (المتابعات المستحقة)'), 'u' => url('prospects', ['stat' => 'due'])]; $ckAct[] = ['l' => t('اعمل صفحة هبوط أو QR'), 'u' => url('crm_capture') . '#lp']; }
  $ckAct[] = ['l' => t('الرسائل اللي مستنية رد'), 'u' => url('waiting')];
?>
<div id="ck" class="fixed inset-0 z-[90] hidden items-start justify-center bg-ink-900/40 backdrop-blur-sm p-4 pt-[12vh]" aria-hidden="true">
  <div class="w-full max-w-xl rounded-2xl bg-white shadow-2xl overflow-hidden" role="dialog" aria-label="<?= e(t('بحث')) ?>">
    <div class="flex items-center gap-2 px-4 h-14 border-b border-ink-200"><?= $icon('M21 21l-4.3-4.3M10.5 18a7.5 7.5 0 110-15 7.5 7.5 0 010 15z', 'w-5 h-5 text-ink-400') ?><input id="ck-in" class="flex-1 h-full bg-transparent outline-none text-[15px]" placeholder="<?= e(t('ابحث عن صفحة أو عميل أو حملة أو منشور…')) ?>" autocomplete="off" dir="auto"><kbd class="rounded border border-ink-200 px-1.5 text-[10px] text-ink-400 font-mono">Esc</kbd></div>
    <div id="ck-list" class="max-h-[60vh] overflow-y-auto p-2"></div>
    <div class="flex items-center gap-3 px-4 py-2 border-t border-ink-100 text-[11px] text-ink-400"><span>↑↓ <?= e(t('للتنقل')) ?></span><span>Enter <?= e(t('للفتح')) ?></span></div>
  </div>
</div>
<?php $okU2 = function ($u) { $dp = function_exists('disabled_pages') ? disabled_pages() : []; return !preg_match('/[?&]p=([a-z_]+)/', (string)$u, $m) || (!in_array($m[1], $dp, true) && (($pp = page_permission($m[1])) === null || can($pp))); }; $ckAct = array_values(array_filter($ckAct, function ($x) use ($okU2) { return $okU2($x['u']); })); ?>
<?php // اسم كل صفحة باللغة الأخرى ومرادفاتها، فيجدها من يكتب بأيّ منهما
  $ckO = with_lang(lang() === 'ar' ? 'en' : 'ar', function () { $o = []; try { foreach (nav_items() as $it) foreach (($it['tabs'] ?? [$it['key'] => $it['label']]) as $tk => $tl) $o[$tk] = $tl; } catch (Throwable $e) {} return $o; });
  $ckSyn = ['tenders' => 'مناقصة مناقصات منافسة عطاء tender bid', 'tender_awards' => 'مناقصة ترسية عقد award contract', 'ad_builder' => 'حملة حملات إعلان ممول campaign ads', 'ad_audiences' => 'جمهور audience', 'prospects' => 'عميل زبون زبائن lead customer client', 'crm' => 'شركة زبون company', 'posts' => 'بوست منشور post', 'compose' => 'بوست منشور post', 'forms' => 'فورم نموذج استمارة form', 'inbox' => 'رسالة محادثة شات message chat', 'connectors' => 'ربط api integration', 'team' => 'عضو موظف member user', 'vendors' => 'مورد موزع vendor supplier'];
  foreach ($ckPages as &$cp) $cp['x'] = trim(($ckO[$cp['k']] ?? '') . ' ' . ($ckSyn[$cp['k']] ?? '')); unset($cp); ?>
<?= js_shared('CK', ['cop' => !imp_lim() && function_exists('mc_get') && mc_get((int)(current_user()['id'] ?? 0)) ? '#copilot=' : '', 'uid' => (int)(current_user()['id'] ?? 0), 'add' => module_enabled('crm') && can('crm.view') ? url('prospects') . '#add=' : '', 'pages' => $ckPages, 'acts' => $ckAct, 'search' => url('search'), 'lead' => url('prospects') . '&lead=', 'tr' => ['pages' => t('الصفحات'), 'acts' => t('إجراءات سريعة'), 'leads' => t('العملاء'), 'none' => t('مفيش نتايج.'), 'recent' => t('فتحتها قريب'), 'wait' => t('جارٍ البحث…'), 'fail' => t('تعذر البحث الآن. حدّث الصفحة وحاول مرة أخرى.'), 'add' => t('إضافة عميل بهذا الاسم: %s'), 'cop' => 'Copilot', 'copq' => t('اسأل Copilot: %s')]], ['cop', 'uid']) ?>
<script src="assets/nav-order.js?v=<?= asset_v('assets/nav-order.js') ?>"></script>
<?php $mtOn = in_array('mail', array_column($navItems, 'key'), true); $mtP = page_permission('mail'); // رابط البريد يفتح صفحتنا لمن يرى بريدًا مربوطًا في قائمته ?>
<script src="assets/mailto.js?v=<?= asset_v('assets/mailto.js') ?>" data-c="<?= e(json_encode(['on' => $mtOn ? url('mail') : '', 'acc' => !$mtOn && !imp_lim() && ($mtP === null || can($mtP)) ? url('account') . '#uc' : '', 'l' => $mtOn ? new stdClass() : ['t' => t('إرسال بريد'), 'x' => t('إغلاق'), 'link' => t('اربط بريدك وأرسل من هنا'), 'linkS' => t('تُرسل رسائلك وتتابع الردود داخل المنصة.'), 'ol' => t('فتح في Outlook'), 'gm' => t('فتح في Gmail'), 'app' => t('تطبيق البريد في جهازك'), 'appS' => t('يعمل إذا كان على جهازك تطبيق بريد.'), 'cp' => t('نسخ العنوان'), 'ok' => t('نُسخ العنوان'), 'no' => t('تعذر النسخ')]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" defer></script>
<?php if (!empty($navUn)): ?><script src="assets/nav-unread.js?v=<?= asset_v('assets/nav-unread.js') ?>" data-u="<?= e(url('nav_unread')) ?>" data-k="<?= (int)$curWs['id'] . '_' . (int)$user['id'] ?>"<?= in_array($active ?? '', ['mail', 'ms_teams'], true) ? ' data-on="1"' : '' ?>></script><?php endif; ?>
<script src="assets/cmdk.js?v=<?= asset_v('assets/cmdk.js') ?>"></script>
<?php if (module_enabled('crm') && can('crm.view')): ?>
<script<?= csp_nz() ?>>window.FU = <?= json_encode(['url' => url('prospects') . '&ajax=due', 'ws' => (int)$curWs['id'], 'dueUrl' => url('prospects', ['stat' => 'due']), 'L' => ['title' => t('ميعاد متابعة'), 'many' => t('%s متابعات حان موعدها'), 'openAll' => t('اعرضها'), 'open' => t('افتح'), 'later' => t('تمام'), 'perm' => t('فعّل إشعارات المتصفح عشان يوصلك التنبيه حتى لو الصفحة مش قدامك'), 'permOn' => t('فعّل')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<script src="assets/followup-alerts.js?v=<?= asset_v('assets/followup-alerts.js') ?>" defer></script>
<?php endif; ?>
<?php if ($curWs && function_exists('ai_auto_enabled') && ai_auto_enabled((int)$curWs['id'], 'reply')): ?><script<?= csp_nz() ?>>
// الرد الذكي بيشتغل وانت فاتح اللوحة حتى لو مفيش cron على السيرفر (مرة كل دقيقة للشركة)
(function () { var u = <?= json_encode(url('ai_tick')) ?>, off = false; function go() { if (document.hidden || off) return; fetch(u, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { off = r.status === 401; }).catch(function () {}); }
  setTimeout(go, 4000); setInterval(go, 60000); document.addEventListener('visibilitychange', function () { off = false; }); })();
</script><?php endif; ?>
<?php endif; ?>
<?php $offP = function_exists('disabled_pages') && current_workspace() ? disabled_pages() : []; if ($offP): ?>
<script<?= csp_nz() ?>>
// إخفاء أي رابط بيودي لقسم مقفول (بما فيها اللي بيتضاف بعدين بالجافاسكربت)
(function () { var OFF = <?= json_encode($offP) ?>;
  function bad(h) { if (!h || h[0] === '#' || /^(https?:)?\/\/|^(mailto|tel|javascript):/.test(h) && h.indexOf(location.origin + '/') !== 0) return false; var m = pgOf(h); return OFF.indexOf(m) > -1 && !(m === 'media' && /[?&](file|ajax)=/.test(h)); }
  function scan(root) { (root.querySelectorAll ? root : document).querySelectorAll('a[href],[data-href]').forEach(function (a) { if (bad(a.getAttribute('href') || a.getAttribute('data-href'))) { a.style.display = 'none'; a.setAttribute('data-off', ''); } }); }
  scan(document); new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) { if (n.matches && n.matches('a[href]') && bad(n.getAttribute('href'))) n.style.display = 'none'; scan(n); } }); }); }).observe(document.body, { childList: true, subtree: true });
})();
</script>
<?php endif; ?>
<?php if ($curWs && function_exists('ai_team_page_map') && isset(ai_team_page_map()[(string)($_GET['p'] ?? '')])): /* صفحة لها وكيل فقط. فريق الوكلاء: نبضة حضور تحافظ على إضاءة وكيل الصفحة طول ما أنت فيها */ ?>
<script<?= csp_nz() ?>>
(function () {
  var p = pgOf();
  var off = false, act = Date.now(); ['pointermove', 'keydown', 'scroll', 'touchstart'].forEach(function (v) { document.addEventListener(v, function () { act = Date.now(); }, { passive: true }); }); // بلا نشاط ربع ساعة: يتوقف
  function ping() { if (document.hidden || off || Date.now() - act > 900000) return; fetch('index.php?p=' + encodeURIComponent(p) + '&aiping=1', { cache: 'no-store' }).then(function (r) { off = r.status === 401 || r.redirected; }).catch(function () {}); }
  document.addEventListener('visibilitychange', function () { off = false; });
  setInterval(ping, 60000); // فتح الصفحة نفسه يسجّل الحضور
})();
</script>
<?php endif; ?>
</body>
</html>
