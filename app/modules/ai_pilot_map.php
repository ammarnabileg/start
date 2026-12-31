<?php
/**
 * دليل «أنجزها لي»: ما في كل صفحة وكيف تُنجز أعمالها. ما بين القوسين {} اسم زر أو قسم كما يظهر للمستخدم بلغته،
 * ويفحص الاختبار pilot_safe أن كل اسم منها موجود فعلًا في المنصة، فلا يبقى في الدليل اسم تغيّر.
 */
const PL_MAP = [
    'dashboard' => 'Home: agents, today numbers, setup steps. {تخصيص} chooses the cards. Nothing is created here: go to the page of the thing.',
    'crm_brief' => 'Daily brief: due follow-ups, tenders and leads of today.',
    'market_index' => 'Market figures of tenders and contracts for 22 Arab countries: tabs {الأكثر طرحًا} and {الأعلى قيمة}, filters for country, sector and currency; {احفظ هذا العرض} keeps the filters.',
    'tenders' => 'Open tenders. Search by word or buyer in the search field; quick filters {تناسبك}, {تنتهي خلال 3 أيام}, {المحفوظة}, {المسندة إليّ}. Open one: press its row. "tenders ending this week" = {تنتهي خلال 3 أيام} or the date filter.',
    'tender_awards' => 'Awarded contracts: who won, value, buyer. Search a company, or press a country or source filter. "Who won" questions belong here, not in tenders: after the country or search filter the list itself is the answer, so finish and tell the user to read the value column.',
    'vendors' => 'Suppliers and distributors, and asking them for prices (عرض سعر, تسعيرة, quotation from a brand or company, never through the email page): {تسعير RFQ}. New one: {شركة جديدة}, fill the name and domain, then save. Find one: search field then open the row; inside are tabs for people, services, quotes, notes, rating. Several business cards at once: {بطاقات العمل}. A person at a supplier is added inside that supplier, not in customers.',
    'competitors' => 'Competitors you watch. {إضافة منافس} adds one by name or website; press one to see its posts and changes.',
    'crm' => 'Target companies you want to sell to, before any contact. {إضافة} adds a company by domain or name, {استيراد} imports a file. People who already talk to us are in customers.',
    'prospects' => 'Customers and leads. New one: {عميل جديد}, name and phone or email, then save. Find one: search field, then open the row; inside are stage, follow-up date, notes, tasks, deals, quotes. Change of stage, note or follow-up is done inside the opened customer. {فلاتر} filters by stage, owner, source; {لوحة المراحل} shows the board.',
    'crm_capture' => 'Lead sources and settings: booking, landing pages, tracked WhatsApp links, referral, Google Sheets, stages, email templates. Choose the section first, then its form.',
    'crm_settings' => 'Stages, their order and colours, loss reasons.',
    'forms' => 'Web forms: {نموذج جديد} or a ready template, then its link.',
    'crm_reports' => 'Sales reports, commission rates, deals. Choose the period first.',
    'goals' => 'Monthly targets: move to the month, fill the numbers, {حفظ الأهداف}.',
    'compose' => 'New post. Order: choose the accounts (if the user did not say which accounts or platforms, ask; never select all by yourself), write in {نص المنشور}, add media, set the time (press the time button for date, or ready times such as tomorrow 10), then the final button, which the user presses. Different text per platform is under {خيارات إضافية}.',
    'designer' => 'Image editor: {قوالب} for ready designs, {نص}, {صور}, {هويتك} for the brand; {حفظ}, {تنزيل} or {انشره}.',
    'content_plan' => 'Content plan for many posts: goal of the content, number of posts, {التالي}. Writing the plan spends AI credit, so the user presses the last button.',
    'content_bank' => 'Finished posts not scheduled yet. Open one to edit it or send it to a new post.',
    'posts' => 'All posts: scheduled, published, failed, drafts, as list or calendar. Search by words. Edit, move or repeat a post from its row. A failed post: open the failed filter, then the post.',
    'queue' => 'Publishing time slots of an account.',
    'bulk' => 'Many posts at once: {الصق من Excel} or {من مكتبة الوسائط}, check the table, then schedule.',
    'approvals' => 'Posts waiting for approval.',
    'media' => 'Files like a computer: folders, {ارفع ملفات}, {مجلد جديد}, {صور مجانية} for free photos and videos, OneDrive as a folder. Uploading needs the user to choose the file.',
    'ad_builder' => 'Ad campaigns: list with numbers, {حملة جديدة} starts the builder. Open a campaign to see its ad sets and ads. Period: {فترة محددة}. Launch, budget and status are pressed by the user.',
    'ads' => 'same page as ad campaigns',
    'ad_audiences' => 'Ad audiences: {جمهور جديد} from people who engaged, your customers or website visitors.',
    'waiting' => 'Everything still waiting for our answer: messages and comments, with a filter for more than 24 hours.',
    'inbox' => 'Messages of Messenger, Instagram and WhatsApp. NOT email and NOT Teams. Search the person, open the chat, write, then the user sends. Filters: {غير مقروء}, {لي}, {العاجل}.',
    'comments' => 'Comments under published posts, grouped by post. Open a post or comment to answer.',
    'mail' => 'EMAIL. Read: search a name or word, then open the row. New email: {رسالة جديدة}, then To, subject, message text, and the user presses send. Answer: open the email, then reply. Folders and sections are on the side. Signature and rules are in its settings.',
    'ms_teams' => 'Microsoft Teams: {الدردشة}, {الفِرق} and {التقويم}. Write to a person: search the name, open the chat, write in the message field, the user presses send. Meetings are in {التقويم}.',
    'automations' => 'Automatic replies on comments and messages: {رد تلقائي جديد}, choose the account, the words and the answer.',
    'gmb_reviews' => 'Google reviews: filters for negative ones and ones that need an answer; answer inside the review.',
    'gmb_location' => 'Google Business branch data: hours, phone, description.',
    'gmb_media' => 'Photos of the Google branch.',
    'broadcasts' => 'WhatsApp message to many contacts: {حملة جديدة}, template, contacts, time. The user presses send.',
    'contacts' => 'WhatsApp contacts: {جهة اتصال} adds one, {استيراد CSV} imports.',
    'wa_templates' => 'WhatsApp templates: {قالب جديد}, name, category, text; Meta must approve it.',
    'sequences' => 'WhatsApp messages sent one after another over days: {رسائل متتابعة}.',
    'wa_profile' => 'Public WhatsApp business profile.',
    'phone_numbers' => 'Phone numbers for calls and SMS. Buying is pressed by the user.',
    'calls' => 'Phone calls and recordings.',
    'sms' => 'SMS messages: choose the number, person, text.',
    'sms_mine' => 'SMS through your own phone.',
    'analytics' => 'Results of social accounts: choose the period and account; sections for posts, audience, best times and reports.',
    'inbox_analytics' => 'Results of message answering: speed, volume, team.',
    'reports' => 'Reports: choose period and account, {إنشاء التقرير}; weekly report by email.',
    'knowledge' => 'What the AI knows of the company: about, services, hours, questions, tone, forbidden words. Open the section, edit, save.',
    'accounts' => 'Linked social accounts: {ربط حساب} opens the list of platforms; the user signs in at the platform. A stopped account has a relink button.',
    'connectors' => 'Integrations: search the service, open its card, fill its data, save. Keys are typed by the user.',
    'assistant' => 'AI settings: providers, models, features on or off, reply assistant, usage and budget.',
    'connect_ai' => 'Connect ChatGPT, Claude or the browser extension to the platform.',
    'settings' => 'Company name, language, country, time zone, permissions of sections.',
    'team' => 'Members: {دعوة عضو} by email and role; tabs {الأعضاء}, {الأدوار والصلاحيات}, {الدعوات}. A permission is changed inside the role or the member.',
    'account' => 'Your own account: name, personal email and WhatsApp link, Microsoft, password and sign-in code, devices. The sections are on the side.',
    'workspaces' => 'Your companies: switch or {شركة جديدة}.',
    'alerts' => 'Notifications and their rules.',
    'admin' => 'Platform overview for the platform admin.',
    'admin_users' => 'Platform users: {مستخدم جديد}, password link, sign-in.',
    'admin_workspaces' => 'All companies: approve, stop, plan. {شركة جديدة} adds one.',
    'admin_integrations' => 'Integrations of the platform itself.',
    'system' => 'Platform settings.',
];
function pl_guide(string $page): string
{
    return (string)preg_replace_callback('/\{([^{}]+)\}/u', function ($m) { return '"' . t($m[1]) . '"'; }, PL_MAP[$page] ?? '');
}
/** سطر قصير لكل صفحة في القائمة: أول جملة من دليلها */
function pl_short(string $page): string
{
    $o = ''; foreach (preg_split('/(?<=[a-z")])\. /u', pl_guide($page)) as $x) { if ($o !== '' && mb_strlen($o . $x) > 170) break; $o .= ($o === '' ? '' : '. ') . $x; } return mb_substr(rtrim($o, '. '), 0, 200);
}
/** صفحات يصل إليها المستخدم من داخل صفحات أخرى لا من القائمة: اسمها ومفتاحها، لمن يملك صلاحيتها */
function pl_extra(): array
{
    $o = []; $in = []; foreach (nav_items() as $g) { $in[(string)$g['key']] = 1; foreach ((array)($g['tabs'] ?? []) as $k => $n) $in[(string)$k] = 1; }
    foreach (['account' => t('حسابي'), 'approvals' => t('الموافقات'), 'queue' => t('طوابير النشر'), 'bulk' => t('رفع منشورات بالجملة'), 'reports' => t('التقارير'), 'inbox_analytics' => t('تحليلات الرسائل'), 'crm_settings' => t('إعدادات العملاء'), 'alerts' => t('التنبيهات'), 'workspaces' => t('شركاتي')] as $k => $n) {
        if (isset($in[$k]) || !is_file(__DIR__ . '/../pages/' . $k . '.php')) continue; $p = page_permission($k); if ($p !== null && $p !== '' && !can($p)) continue; $o[$k] = $n;
    }
    return $o;
}
/** كل الصفحات التي يصل إليها المستخدم وما في كل منها: يقرؤها «أنجزها لي» والمحادثة الجانبية معًا */
function pl_menu(): string
{
    $l = []; foreach (nav_items() as $g) foreach ((array)($g['tabs'] ?? []) + [(string)$g['key'] => (string)($g['label'] ?? '')] as $k => $n) { $h = pl_short((string)$k); $l[(string)$n] = $n . ($h !== '' ? ' (' . $h . ')' : ''); }
    foreach (pl_extra() as $k => $n) $l[$n] = $n . ' (' . pl_short($k) . ')';
    return implode("\n", $l);
}
