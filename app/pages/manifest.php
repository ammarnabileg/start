<?php
/* ملف الـ PWA ديناميكي: الاسم والأيقونة من اسم التطبيق المضبوط (site_name) بدل اسم ثابت */
$name = trim((string)setting('site_name', '')) ?: t('لوحة النشر');
$short = mb_substr($name, 0, 14); if (mb_strlen($name) > 14 && mb_substr($name, 14, 1) !== ' ' && ($sp = mb_strrpos($short, ' ')) > 3) $short = mb_substr($short, 0, $sp); $short = trim($short); // عند آخر كلمة كاملة
header('Content-Type: application/manifest+json; charset=utf-8');
header_remove('Pragma'); header_remove('Expires'); header('Cache-Control: private, max-age=86400');
$theme = '#078248';
echo json_encode([
    'name' => $name,
    'short_name' => $short,
    'start_url' => 'index.php?p=dashboard&src=pwa',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#F5FBF8',
    'theme_color' => $theme,
    'dir' => 'auto',
    'lang' => function_exists('is_rtl') && is_rtl() ? 'ar' : 'en',
    'icons' => [
        ['src' => 'index.php?p=appicon&s=192&v=' . app_icon_v(), 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'index.php?p=appicon&s=512&v=' . app_icon_v(), 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => 'index.php?p=appicon&s=512&m=1&v=' . app_icon_v(), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => t('شغل النهارده'), 'url' => 'index.php?p=prospects&stat=due'],
        ['name' => t('الرسائل'), 'url' => 'index.php?p=inbox'],
        ['name' => t('منشور جديد'), 'url' => 'index.php?p=compose'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
exit;
