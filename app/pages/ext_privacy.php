<?php
/** سياسة خصوصية إضافة المتصفح: صفحة عامة بلا دخول، يطلب متجر كروم رابطها. بريد التواصل من إعدادات المنصة */
$ct = trim((string)setting('ext_contact', '')); $en = in_array($_GET['l'] ?? '', ['ar', 'en'], true) ? $_GET['l'] === 'en' : lang() === 'en'; $x = function (string $a, string $b) use ($en): string { return $en ? $b : $a; };
$S = [
    [$x('ما تقرؤه الإضافة', 'What the extension reads'), [
        $x('في لينكدإن: الاسم والمسمى والشركة ورابط الصفحة المفتوحة، ونص الصفحة أو المنشور عند استخدام أداة تحتاج إليه.', 'On LinkedIn: the name, title, company and address of the open page, and the page or post text when you use a tool that needs it.'),
        $x('في Gmail وواتساب ويب: اسم الطرف الآخر وبريده أو هاتفه عند فتح اللوحة، ليظهر سجله لديك. ولا تُرسل رسائل المحادثة إلا عندما تطلب ردًا أو تلخيصًا أو حفظًا.', 'In Gmail and WhatsApp Web: the other person\'s name and email or phone when you open the panel, to show your history with them. Conversation messages are sent only when you ask for a reply, a summary or a save.'),
        $x('في Facebook وMessenger وInstagram وX وTikTok وYouTube: تُقرأ الصفحة المفتوحة داخل متصفحك لعرض الأدوات المناسبة، ولا يُرسل نص منشور أو تعليق أو محادثة إلا عند ضغطك على زر.', 'On Facebook, Messenger, Instagram, X, TikTok and YouTube: the open page is read inside your browser to show the right tools. Post, comment or conversation text is sent only when you press a button.'),
        $x('في المواقع الأخرى: نطاق الموقع عند فتح نافذة الإضافة، والنص الذي تحدده عند اختيار أمر من قائمة الزر الأيمن.', 'On other sites: the site\'s domain when you open the popup, and the text you select when you choose a right-click action.')]],
    [$x('التحديث والشاشات المعروضة من الموقع', 'Updates and screens loaded from our site'), [
        $x('شاشات «إرسال واتساب» تُعرض من ungiz.com داخل الإضافة. لا يصل إليها مفتاح الربط.', 'The WhatsApp sending screens are loaded from ungiz.com inside the extension. They never receive your connection key.'),
        $x('عند التحديث بضغطة، تختار مجلد الإضافة على جهازك، فتكتب الإضافة ملفاتها الجديدة فيه وحده. يبقى مرجع المجلد في متصفحك ولا يُرسل إلينا.', 'For one-click updates you choose the extension folder on your device, and the extension writes its new files only there. The folder reference stays in your browser and is not sent to us.')]],
    [$x('أين تذهب البيانات', 'Where data goes'), [
        $x('إلى حساب شركتك في ungiz.com.', 'To your company\'s ungiz.com account.'),
        $x('إلى مزود الذكاء الاصطناعي المربوط بشركتك، عندما تطلب نصًا منه.', 'To the AI provider connected to your company, when you ask it for text.'),
        $x('إلى مزود بيانات التواصل المربوط بشركتك، عندما تطلب بيانات شخص.', 'To the contact data provider connected to your company, when you ask for a person\'s details.')]],
    [$x('ما نحفظه', 'What we keep'), [
        $x('من تضيفه إلى عملائك أو تكشف بيانات تواصله، وما تختار حفظه من محادثة أو إعلان، يُحفظ في سجل شركتك.', 'People you add to your leads or whose details you reveal, and any conversation or ad you choose to save, are stored in your company\'s records.'),
        $x('الرسائل المرسلة لاقتراح رد لا تُحفظ في سجل العميل.', 'Messages sent for a reply suggestion are not saved to the lead history.'),
        $x('في أداة «إرسال واتساب»: تُحفظ القوائم والرسائل والنتائج على جهازك. وتُرسل الأرقام إلى حساب شركتك لتصحيحها ومراجعة قائمة «لا تراسل»، وتُسجَّل الرسالة والرد في ملف العميل إن كان مسجلًا.', 'In the WhatsApp sender: lists, messages and results are kept on your device. Numbers go to your company account to be corrected and checked against the do-not-message list, and the message and reply are logged on the customer if they are registered.'),
        $x('في أداة «إرسال واتساب»: تقرأ الإضافة قائمة محادثاتك الظاهرة داخل متصفحك لمعرفة من وصلته رسالتك ومن ردّ، ولا تُرسل غير ذلك منها.', 'In the WhatsApp sender: the extension reads your visible chat list inside your browser to see who received your message and who replied, and sends nothing else from it.'),
        $x('مفتاح الربط ومكان الأيقونة وحجم اللوحة تُحفظ على جهازك.', 'Your connection key, icon position and panel size are kept on your device.')]],
    [$x('ما لا نفعله', 'What we never do'), [
        $x('لا نبيع بياناتك ولا نستخدمها للإعلانات أو لتقييم الجدارة الائتمانية.', 'We do not sell your data or use it for advertising or creditworthiness.'),
        $x('لا تنشر الإضافة ولا ترسل رسالة من تلقاء نفسها. أداة «إرسال واتساب» ترسل فقط الرسائل التي كتبتها، إلى من اخترتهم، بعد أن تضغط بدء الإرسال.', 'The extension never publishes or sends on its own. The WhatsApp sender only sends the messages you wrote, to the people you chose, after you press Start sending.')]],
    [$x('الحذف وإيقاف الربط', 'Deletion and disconnecting'), [
        $x('احذف العميل من صفحة العملاء، وألغِ المفتاح من صفحة «الربط الخارجي»، وأزل الإضافة من كروم.', 'Delete a lead from the leads page, revoke the key on the External assistant page, and remove the extension from Chrome.'),
        $x('لطلبات الحذف الأخرى، تواصل مع مدير حساب شركتك في المنصة', 'For other deletion requests, contact your company\'s account manager on the platform') . ($ct !== '' ? $x(' أو راسلنا على ', ' or write to ') . $ct : '') . '.']],
];
$t = $x('خصوصية إضافة المتصفح', 'Browser extension privacy'); $o = $en ? 'ar' : 'en';
header('Cache-Control: public, max-age=600'); ?><!doctype html>
<html lang="<?= $en ? 'en' : 'ar' ?>" dir="<?= $en ? 'ltr' : 'rtl' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($t) ?> · ungiz.com</title><meta name="description" content="<?= e($x('ما تقرؤه إضافة ungiz.com وأين تذهب البيانات وكيف تحذفها.', 'What the ungiz.com extension reads, where data goes and how to delete it.')) ?>"><link rel="icon" href="assets/icon-192.png">
<style>:root{--b:#fff;--k:#081510;--m:#4d5953;--l:#dde5e0;--g:#087a45}@media(prefers-color-scheme:dark){:root{--b:#0b120f;--k:#f1f5f3;--m:#b4c0ba;--l:#2a3630;--g:#3ddc8b}}*{box-sizing:border-box}body{margin:0;background:var(--b);color:var(--k);font:16px/1.8 "Alexandria",system-ui,Tahoma,sans-serif}header,main,footer{max-width:820px;margin:auto;padding:0 20px}header{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:72px;border-bottom:1px solid var(--l)}header a{color:var(--k);text-decoration:none;font-weight:700;min-height:44px;display:inline-flex;align-items:center}h1{font-size:clamp(1.7rem,5vw,2.4rem);line-height:1.3;margin:40px 0 8px}main>p{color:var(--m);margin:0 0 8px}section{padding:22px 0;border-bottom:1px solid var(--l)}h2{font-size:1.1rem;margin:0 0 8px}ul{margin:0;padding-inline-start:1.2em}li{margin:.35em 0}li::marker{color:var(--g)}footer{color:var(--m);font-size:14px;padding-block:24px 48px}a:focus-visible{outline:2px solid var(--g);outline-offset:3px;border-radius:4px}</style></head>
<body><header><a href="<?= e(url('home')) ?>" dir="ltr">ungiz.com</a><a href="<?= e(url('ext_privacy', ['l' => $o])) ?>" lang="<?= $o ?>" hreflang="<?= $o ?>"><?= $en ? 'العربية' : 'English' ?></a></header>
<main><h1><?= e($t) ?></h1><p><?= e($x('توضح هذه الصفحة ما تقرؤه إضافة ungiz.com لمتصفح كروم، وأين يذهب، وكيف تحذفه.', 'This page explains what the ungiz.com extension for Chrome reads, where it goes and how to delete it.')) ?></p>
<?php foreach ($S as [$h, $li]): ?><section><h2><?= e($h) ?></h2><ul><?php foreach ($li as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul></section><?php endforeach; ?>
<section lang="en" dir="ltr"><h2>Chrome Web Store</h2><p>The use of information received by this extension complies with the Chrome Web Store User Data Policy, including the Limited Use requirements.</p></section></main>
<footer><?= e($x('آخر تحديث: ', 'Last updated: ')) ?><bdi>31/12/2026</bdi></footer></body></html>
<?php exit;
