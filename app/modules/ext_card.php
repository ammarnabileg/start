<?php
/**
 * بطاقة «إضافة المتصفح» في لوحة العمل: الإصدار، وزر واحد يناسب حال هذا المتصفح: تحميل، أو تحديث، أو «محدّثة».
 * الإضافة نفسها تضع إصدارها على الصفحة (extension/site.js). الإصدارات الأقدم لا تضعه، فنعرف مستخدمها من آخر طلب له.
 */
function ext_card_on(): bool { return can('ext.use'); }
/** استعمل هذا العضو الإضافة من قبل: يُكتب مرة كل أسبوع لا مع كل طلب */
function ext_seen(int $uid): void { if ($uid && time() - (int)setting('ext_seen_' . $uid) > 604800) save_setting('ext_seen_' . $uid, (string)time()); }
function ext_zip(): string { return base_url() . '/assets/ungiz-extension.zip?v=' . asset_v('assets/ungiz-extension.zip'); }

function ext_card_btn(): string
{
    $old = (int)setting('ext_seen_' . (int)(current_user()['id'] ?? 0)) > 0;
    $w = ['get' => t('تحميل'), 'up' => t('حدّث الآن'), 'ok' => t('محدّثة'), 'v' => t('الإصدار %s'), 'from' => t('لديك %1$s، والجديد %2$s'), 'new' => t('صدر الإصدار %s'), 'pc' => t('لمتصفح كروم على الكمبيوتر')];
    return '<div class="xc-a"><a class="btn-primary xc-b" id="xc-b" href="' . e(ext_zip()) . '" download data-v="' . e(EXT_VER) . '" data-old="' . ($old ? 1 : 0) . '" data-w="' . e((string)json_encode($w, JSON_UNESCAPED_UNICODE)) . '">' . ui_icon('download', 'w-4 h-4 xc-dn') . ui_icon('check', 'w-4 h-4 xc-ck') . '<span>' . e($old ? $w['up'] : $w['get']) . '</span></a><a class="link xc-l" href="' . e(ext_zip()) . '" download>' . e(t('رابط التحميل')) . '</a></div>';
}
function ext_card_icon(): string { return '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.5 11H19V7a2 2 0 0 0-2-2h-4V3.5a2.5 2.5 0 0 0-5 0V5H4a2 2 0 0 0-2 2v3.8h1.5a2.7 2.7 0 0 1 0 5.4H2V20a2 2 0 0 0 2 2h3.8v-1.5a2.7 2.7 0 0 1 5.4 0V22H17a2 2 0 0 0 2-2v-4h1.5a2.5 2.5 0 0 0 0-5z"/></svg>'; }
function ext_card_ver(): string { return '<em class="xc-v">' . e(sprintf(t('الإصدار %s'), EXT_VER)) . '</em>'; }
function ext_card_dialogs(): string
{
    $li = function (string $h): string { return '<li><div>' . $h . '</div></li>'; }; $cp = '<button type="button" class="btn-secondary xc-cp" data-copy="chrome://extensions" data-ok="' . e(t('نُسخ')) . '">' . ui_icon('copy', 'w-4 h-4') . '<bdi dir="ltr">chrome://extensions</bdi></button>';
    $key = page_permission('connect_ai') === null || can((string)page_permission('connect_ai')) ? '<a class="link" href="' . e(url('connect_ai')) . '">' . e(t('إنشاء مفتاح الربط')) . '</a>' : ''; $o = '';
    foreach (['get' => [t('ثبّت إضافة المتصفح'), [e(t('بدأ التنزيل. فك ضغط الملف في مجلد ثابت، ولا تنقله أو تحذفه بعد ذلك.')), e(t('انسخ هذا العنوان وافتحه في كروم، ثم فعّل «وضع المطوّر».')) . $cp, e(t('اضغط «تحميل إضافة غير مضغوطة» واختر المجلد.')), e(t('أنشئ مفتاح الربط والصقه في نافذة الإضافة.')) . $key], ''],
        'up' => [t('حدّث إضافة المتصفح'), [e(t('بدأ التنزيل. فك ضغط الملف وضع محتواه مكان القديم في مجلد الإضافة نفسه.')), e(t('انسخ هذا العنوان وافتحه في كروم، ثم اضغط زر إعادة التحميل على بطاقة ungiz.com.')) . $cp], t('يبقى مفتاح الربط كما هو. ومن الإصدار التالي يصبح التحديث بضغطة واحدة.')]] as $k => $d)
        $o .= '<dialog class="xc-d" id="xc-' . $k . '" aria-labelledby="xc-' . $k . '-h"><h2 id="xc-' . $k . '-h">' . e($d[0]) . '</h2><ol>' . implode('', array_map($li, $d[1])) . '</ol>' . ($d[2] !== '' ? '<p>' . e($d[2]) . '</p>' : '') . '<div class="xc-f"><a class="link" href="' . e(ext_zip()) . '" download>' . e(t('لم يبدأ التنزيل؟')) . '</a><form method="dialog"><button class="btn-primary">' . e(t('تم')) . '</button></form></div></dialog>';
    return $o . '<script src="assets/ext-card.js?v=' . asset_v('assets/ext-card.js') . '"></script>';
}
