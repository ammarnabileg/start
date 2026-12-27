<?php
/** أسماء مفهومة لسجل النشاط بلغة الواجهة، بدل الرموز الداخلية مثل kb.save. */

function act_label(string $a): array
{
    static $full = [
        'login' => ['تسجيل دخول', 'Signed in', 'user'], 'logout' => ['تسجيل خروج', 'Signed out', 'lock'],
        'security.reset_link_sent' => ['أُرسل رابط تعيين كلمة مرور جديدة', 'A password reset link was sent', 'lock'],
        'account.password' => ['تغيير كلمة المرور', 'Changed the password', 'lock'], 'account.profile' => ['تعديل بياناتك الشخصية', 'Updated your profile', 'user'],
        'account.others_out' => ['إخراج بقية الأجهزة من حسابك', 'Signed out your other devices', 'lock'],
        'account.mail_connect' => ['ربط بريدك الشخصي', 'Connected your personal email', 'mail'], 'account.connect' => ['ربط حساب', 'Connected an account', 'plug'], 'account.disconnect' => ['فصل حساب', 'Disconnected an account', 'plug'],
        'admin.wa_send' => ['إرسال رسالة واتساب', 'Sent a WhatsApp message', 'chat'], 'admin.wa_send_line' => ['إرسال رسالة واتساب', 'Sent a WhatsApp message', 'chat'], 'admin.impersonate' => ['الدخول بحساب مستخدم آخر', 'Signed in as another user', 'user'],
        'admin.user_password' => ['تعيين كلمة مرور لمستخدم', 'Set a user password', 'lock'], 'admin.workspace_owner' => ['تغيير مالك شركة', 'Changed a company owner', 'building'], 'admin.workspace_rename' => ['تغيير اسم شركة', 'Renamed a company', 'building'],
        'kb.save' => ['تعديل قاعدة المعرفة', 'Updated the knowledge base', 'layers'], 'kb.file' => ['رفع ملف إلى قاعدة المعرفة', 'Uploaded a knowledge file', 'upload'], 'kb.site_import' => ['استيراد معلومات من الموقع', 'Imported from the website', 'globe'], 'kb.restore' => ['استرجاع نسخة سابقة من قاعدة المعرفة', 'Restored an earlier knowledge version', 'layers'], 'kb.rebrief' => ['إعادة بناء ملخص الشركة', 'Rebuilt the company summary', 'spark'],
        'kb.file_delete' => ['حذف ملف من قاعدة المعرفة', 'Deleted a knowledge file', 'trash'], 'kb.file_rename' => ['إعادة تسمية ملف في قاعدة المعرفة', 'Renamed a knowledge file', 'file'], 'kb.file_edit' => ['تعديل نص ملف في قاعدة المعرفة', 'Edited the text of a knowledge file', 'file'],
        'kb.file_reread' => ['إعادة قراءة ملف في قاعدة المعرفة', 'Re-read a knowledge file', 'file'], 'kb.file_on' => ['تشغيل ملف في قاعدة المعرفة', 'Turned on a knowledge file', 'file'], 'kb.file_off' => ['إيقاف ملف في قاعدة المعرفة', 'Turned off a knowledge file', 'pause'],
        'kb.export' => ['تصدير قاعدة المعرفة', 'Exported the knowledge base', 'download'],
        'vendors.save' => ['حفظ بيانات مورد', 'Saved a vendor', 'building'], 'vendors.link' => ['ربط مورد بموزع', 'Linked a vendor and a distributor', 'link'], 'vendors.export' => ['تصدير الموردين إلى Excel', 'Exported vendors to Excel', 'download'], 'vendors.import' => ['استيراد الموردين من Excel', 'Imported vendors from Excel', 'upload'], 'vendors.reveal' => ['كشف بيانات تواصل مورد', 'Revealed a vendor contact', 'eye'], 'vendors.rfq_send' => ['إرسال طلب تسعير', 'Sent an RFQ', 'mail'], 'vendors.rfq_del' => ['حذف طلب تسعير', 'Deleted an RFQ', 'trash'],
        'crm.reveal' => ['كشف بيانات عميل', 'Revealed a lead contact', 'eye'], 'crm.li_reveal' => ['كشف بيانات حساب لينكدإن', 'Revealed a LinkedIn contact', 'eye'], 'crm.li_pull' => ['سحب بيانات من لينكدإن', 'Pulled LinkedIn details', 'user'], 'crm.stage' => ['نقل عميل إلى مرحلة أخرى', 'Moved a lead to another stage', 'kanban'], 'crm.email' => ['إرسال بريد إلى عميل', 'Emailed a lead', 'mail'], 'crm.target_add' => ['إضافة شركة مستهدفة', 'Added a target company', 'target'],
        'tenders.cfg' => ['تعديل إعدادات المنافسات', 'Updated tender settings', 'gear'], 'tenders.kw_add' => ['إضافة كلمة بحث للمنافسات', 'Added a tender keyword', 'plus'], 'tenders.kw_bulk' => ['تعديل كلمات بحث المنافسات', 'Edited the tender keywords', 'list'], 'tenders.deal' => ['تحويل منافسة إلى فرصة', 'Turned a tender into a deal', 'flag'], 'ai.tender_words' => ['اقتراح كلمات للمنافسات بالذكاء الاصطناعي', 'AI-suggested tender keywords', 'spark'],
        'designer.create' => ['إنشاء تصميم', 'Created a design', 'palette'], 'designer.rename' => ['إعادة تسمية تصميم', 'Renamed a design', 'palette'], 'designer.duplicate' => ['نسخ تصميم', 'Duplicated a design', 'palette'], 'designer.delete' => ['حذف تصميم', 'Deleted a design', 'trash'], 'designer.save' => ['حفظ تصميم في مكتبة الوسائط', 'Saved a design to the media library', 'palette'], 'designer.kit' => ['تعديل هوية الشركة البصرية', 'Updated the brand kit', 'palette'], 'designer.font' => ['رفع خط للشركة', 'Uploaded a company font', 'palette'], 'designer.font_del' => ['حذف خط من هوية الشركة', 'Deleted a company font', 'trash'], 'designer.stock' => ['إضافة صورة مجانية إلى المكتبة', 'Added a stock photo to the library', 'image'], 'designer.rembg' => ['إزالة خلفية صورة', 'Removed an image background', 'image'],
        'media.trash' => ['نقل ملفات إلى سلة المهملات', 'Moved files to the trash', 'trash'], 'media.restore' => ['استعادة ملفات من السلة', 'Restored files from the trash', 'undo'], 'media.purge' => ['حذف ملفات نهائيًا', 'Permanently deleted files', 'trash'], 'media.move' => ['نقل ملفات بين المجلدات', 'Moved files between folders', 'folder'], 'media.folder_new' => ['إنشاء مجلد', 'Created a folder', 'folder'], 'media.folder_rename' => ['إعادة تسمية مجلد', 'Renamed a folder', 'folder'], 'media.folder_delete' => ['حذف مجلد', 'Deleted a folder', 'trash'],
        'ai.ask' => ['سؤال المساعد الذكي', 'Asked the AI assistant', 'spark'], 'media.upload' => ['رفع ملف وسائط', 'Uploaded media', 'upload'], 'post.approved' => ['اعتماد منشور', 'Approved a post', 'check'], 'post.rejected' => ['رفض منشور', 'Rejected a post', 'x'], 'post.reschedule' => ['تغيير موعد منشور', 'Rescheduled a post', 'calendar'],
        'team.invite' => ['دعوة عضو إلى الفريق', 'Invited a team member', 'user_plus'], 'team.invite_link' => ['إنشاء رابط دعوة', 'Created an invite link', 'link'], 'team.remove' => ['إزالة عضو من الفريق', 'Removed a team member', 'user'], 'team.role' => ['تغيير دور عضو', 'Changed a member role', 'users'], 'team.transfer_ownership' => ['نقل ملكية الشركة', 'Transferred company ownership', 'key'], 'invite.accept' => ['قبول دعوة', 'Accepted an invitation', 'check'],
        'settings.update' => ['تعديل إعدادات الشركة', 'Updated company settings', 'gear'], 'workspace.add' => ['إضافة شركة', 'Added a company', 'building'], 'workspace.delete' => ['حذف شركة', 'Deleted a company', 'building'], 'reports.view' => ['عرض تقرير', 'Viewed a report', 'chart'], 'ads.stop_all' => ['إيقاف كل الحملات', 'Stopped all campaigns', 'pause'], 'ads.budget' => ['تعديل ميزانية حملة', 'Changed a campaign budget', 'wallet'],
    ];
    static $noun = [
        'form' => ['نموذج', 'a form', 'file'], 'post' => ['منشور', 'a post', 'send'], 'campaign' => ['حملة', 'a campaign', 'megaphone'], 'ads' => ['الإعلانات', 'ads', 'megaphone'], 'vendors' => ['الموردين', 'vendors', 'building'], 'crm' => ['العملاء', 'leads', 'users'],
        'leads' => ['العملاء', 'leads', 'users'], 'contact' => ['جهة اتصال', 'a contact', 'user'], 'automation' => ['رد تلقائي', 'an automation', 'zap'], 'workflow' => ['سير عمل', 'a workflow', 'zap'], 'sequence' => ['تسلسل رسائل', 'a sequence', 'chat'], 'broadcast' => ['حملة رسائل', 'a broadcast', 'megaphone'],
        'inbox' => ['الرسائل', 'messages', 'inbox'], 'comment' => ['تعليق', 'a comment', 'chat'], 'review' => ['تقييم', 'a review', 'star'], 'media' => ['الوسائط', 'media', 'image'], 'designer' => ['المصمم', 'the designer', 'palette'], 'content' => ['خطة المحتوى', 'the content plan', 'calendar'], 'queue' => ['قائمة النشر', 'a queue', 'clock'],
        'competitor' => ['منافس', 'a competitor', 'eye'], 'connector' => ['تكامل', 'an integration', 'plug'], 'team' => ['الفريق', 'the team', 'users'], 'tenders' => ['المنافسات', 'tenders', 'trophy'], 'kb' => ['قاعدة المعرفة', 'the knowledge base', 'layers'], 'gmb' => ['حساب Google Business', 'Google Business', 'pin'],
        'phone' => ['رقم هاتف', 'a phone number', 'phone'], 'call' => ['الاتصال', 'calls', 'phone'], 'sms' => ['رسالة نصية', 'an SMS', 'chat'], 'sms_mine' => ['رسالة نصية', 'an SMS', 'chat'], 'wa_profile' => ['حساب واتساب', 'the WhatsApp profile', 'chat'], 'wa_template' => ['قالب واتساب', 'a WhatsApp template', 'file'],
        'ai' => ['الذكاء الاصطناعي', 'AI', 'spark'], 'agent' => ['وكيل ذكي', 'an agent', 'spark'], 'admin' => ['إدارة المنصة', 'the platform', 'gear'], 'system' => ['إعدادات المنصة', 'platform settings', 'gear'], 'reports' => ['التقارير', 'reports', 'chart'], 'goals' => ['الأهداف', 'goals', 'target'], 'alerts' => ['التنبيهات', 'alerts', 'bell'],
        'analytics' => ['التحليلات', 'analytics', 'chart'], 'workspace' => ['شركة', 'a company', 'building'], 'security' => ['أمان الحساب', 'account security', 'lock'], 'account' => ['حسابك', 'your account', 'user'], 'settings' => ['الإعدادات', 'settings', 'gear'],
    ];
    static $verb = [
        'create' => ['إنشاء', 'Created'], 'add' => ['إضافة', 'Added'], 'save' => ['حفظ', 'Saved'], 'update' => ['تعديل', 'Updated'], 'edit' => ['تعديل', 'Edited'], 'delete' => ['حذف', 'Deleted'], 'del' => ['حذف', 'Deleted'], 'send' => ['إرسال', 'Sent'], 'reply' => ['رد في', 'Replied in'],
        'schedule' => ['جدولة', 'Scheduled'], 'import' => ['استيراد', 'Imported'], 'export' => ['تصدير', 'Exported'], 'duplicate' => ['نسخ', 'Duplicated'], 'cancel' => ['إلغاء', 'Canceled'], 'toggle' => ['تشغيل أو إيقاف', 'Toggled'], 'connect' => ['ربط', 'Connected'], 'restore' => ['استعادة', 'Restored'], 'run' => ['تشغيل', 'Ran'], 'hide' => ['إخفاء', 'Hid'],
    ];
    $ar = lang() !== 'en';
    $sec = in_array(strtok($a, '.'), ['login', 'logout', 'security', 'account'], true) || in_array($a, ['team.role', 'team.remove', 'team.transfer_ownership', 'admin.impersonate', 'admin.user_password'], true);
    if (isset($full[$a])) return ['t' => $full[$a][$ar ? 0 : 1], 'ic' => $full[$a][2], 'g' => $sec ? 'sec' : 'work'];
    $p = explode('.', $a, 2); $n = $noun[$p[0]] ?? null;
    if (!$n) return ['t' => $ar ? 'إجراء في النظام' : 'System action', 'ic' => 'list', 'g' => 'work'];
    foreach (array_reverse(preg_split('/[._]/', $p[1] ?? '')) as $w) if (isset($verb[$w])) return ['t' => $ar ? $verb[$w][0] . ' ' . $n[0] : $verb[$w][1] . ' ' . $n[1], 'ic' => $n[2], 'g' => $sec ? 'sec' : 'work'];
    return ['t' => $ar ? 'إجراء في ' . $n[0] : 'Action in ' . $n[1], 'ic' => $n[2], 'g' => $sec ? 'sec' : 'work'];
}

/** تفاصيل السجل بلغة مفهومة: أقسام قاعدة المعرفة بأسمائها، والرموز الداخلية تُخفى. */
function act_detail(string $a, string $d): string
{
    $d = trim($d); if ($d === '') return '';
    $kb = ['services' => ['الخدمات والمنتجات', 'Services & products'], 'company' => ['بيانات الشركة', 'Company profile'], 'contacts' => ['بيانات التواصل', 'Contact details'], 'faq' => ['الأسئلة الشائعة', 'FAQ'], 'policies' => ['السياسات', 'Policies'], 'tone' => ['أسلوب الكتابة', 'Tone of voice'], 'audience' => ['الجمهور', 'Audience'], 'positioning' => ['التموضع', 'Positioning'], 'offers' => ['العروض', 'Offers'], 'branches' => ['الفروع', 'Branches'], 'summary' => ['الملخص', 'Summary']];
    if (strpos($a, 'kb.') === 0 && isset($kb[$d])) return $kb[$d][lang() === 'en' ? 1 : 0];
    if (in_array($a, ['security.reset_link_sent', 'ai.tender_words'], true)) return '';
    if (preg_match('/^(\d{10,15})$/', $d)) return '+' . $d;
    if (preg_match('/^(#?\d+|[\[{].*)$/s', $d)) return '';
    return mb_substr($d, 0, 70);
}

/** «منذ …» بلغة الواجهة، والوقت المخزَّن بالتوقيت العالمي. */
function act_ago(?string $utc): string
{
    if (!$utc) return '';
    $s = max(0, time() - strtotime($utc . ' UTC')); $ar = lang() !== 'en';
    if ($s < 60) return $ar ? 'الآن' : 'just now';
    [$n, $k] = $s < 3600 ? [intdiv($s, 60), 0] : ($s < 86400 ? [intdiv($s, 3600), 1] : ($s < 86400 * 60 ? [intdiv($s, 86400), 2] : [intdiv($s, 86400 * 30), 3]));
    if (!$ar) return $n . ' ' . ['minute', 'hour', 'day', 'month'][$k] . ($n === 1 ? '' : 's') . ' ago';
    [$one, $two, $few, $many] = [['دقيقة', 'دقيقتين', 'دقائق', 'دقيقة'], ['ساعة', 'ساعتين', 'ساعات', 'ساعة'], ['يوم', 'يومين', 'أيام', 'يومًا'], ['شهر', 'شهرين', 'أشهر', 'شهرًا']][$k];
    return 'منذ ' . ($n === 1 ? $one : ($n === 2 ? $two : $n . ' ' . ($n <= 10 ? $few : $many)));
}
