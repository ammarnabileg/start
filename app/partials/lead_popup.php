<?php
/** نافذة العميل المشتركة: نفس النافذة في العملاء المستهدفين والرسائل والتعليقات وأي صفحة، والتعديل بيتحفظ على نفس العميل */
function lead_popup_L(): array
{
    return ['pick' => t('اختار الملف أو اسحبه هنا'), 'rows' => t('%s صف في الملف'), 'sheets' => t('الشيتات'), 'sheetRows' => t('%s صف'), 'noSheet' => t('اختار شيت واحد على الأقل.'), 'go' => t('استورد %s عميل'), 'busy' => t('بنستورد…'), 'done' => t('اتضاف %s جديد، واتدمج %s، واتشال %s'),
        'opi' => ['cols' => ['client' => t('العميل'), 'title' => t('اسم الفرصة'), 'our' => t('رقمنا'), 'ref' => t('رقم العميل'), 'status' => t('الحالة'), 'close' => t('موعد الإغلاق'), 'value' => t('القيمة'), 'owner' => t('المسؤول'), 'note' => t('ملاحظة')],
            'found' => t('عرفنا أن الملف فيه فرص، فربطنا أعمدتها تلقائيًا.'), 'toC' => t('استورده كعملاء'), 'toO' => t('الملف فيه فرص؟ استوردها كفرص'), 'see' => t('اعرض ما سيحدث'), 'h' => t('ما سيحدث قبل أن تؤكد'), 'go' => t('أضف الفرص'), 'back' => t('عدّل الأعمدة'), 'need' => t('اختر عمود العميل أولًا.'), 'none' => t('لا توجد فرص جديدة لإضافتها.'), 'again' => t('تغيّرت بيانات العملاء بعد المعاينة. راجعها ثم أكّد.'), 'done' => t('أُضيفت الفرص: %s'), 'max' => t('الحد الأقصى 2000 صف في الطلب الواحد. قسّم الملف.'),
            'new' => t('عملاء جدد'), 'old' => t('عملاء موجودون تُضاف إليهم فرصهم'), 'deals' => t('فرص تُضاف'), 'st' => t('مفتوحة %1$s، رابحة %2$s، خسرناها %3$s، لم نشارك %4$s'), 'same' => t('فرص مسجّلة من قبل، تبقى كما هي'), 'tasks' => t('مواعيد قادمة في الملاحظات تصبح مهام'), 'dup' => t('أرقام عملاء مكررة، تُضاف كلها ويُنبَّه إليها'), 'nodate' => t('تواريخ لم نفهمها، تُضاف فرصها بلا موعد'), 'bad' => t('صفوف لن تُضاف'), 'dl' => t('تنزيل الصفوف المرفوضة'),
            'dmy' => t('قرأنا التواريخ: اليوم ثم الشهر.'), 'mdy' => t('قرأنا التواريخ: الشهر ثم اليوم.'), 'odd' => t('حالات لا نعرفها، تُضاف فرصها مفتوحة:'), 'who' => t('مسؤولون لم نجدهم في فريقك، تبقى الفرصة لمسؤول العميل أو لك:'), 'lostH' => t('في هذا الملف نصوص ضاعت وصارت علامات استفهام. احفظه من Excel بصيغة xlsx ثم ارفعه من جديد.'),
            'why' => ['noclient' => t('لا يوجد اسم عميل'), 'lost' => t('النص غير مقروء (؟؟؟)'), 'notitle' => t('لا يوجد اسم ولا رقم للفرصة'), 'many' => t('أكثر من عميل بهذا الاسم أو في هذه الشركة'), 'mate' => t('العميل لدى زميل'), 'twice' => t('مكرر داخل الملف'), 'value' => t('القيمة ليست رقمًا')]], 'cols' => ['name' => t('الاسم'), 'phone' => t('الموبايل'), 'email' => t('الإيميل'), 'company' => t('الشركة'), 'title' => t('المسمى'), 'country' => t('الدولة'), 'tags' => t('تاجات'), 'note' => t('ملاحظة')], 'skip' => t('- تجاهل -'),
        'noRows' => t('الملف فاضي أو مش CSV ولا Excel.'), 'reading' => t('بنقرا الملف…'), 'searching' => t('بندوّر…'), 'found' => t('%s نتيجة'), 'nothing' => t('مفيش نتايج. جرّب كلمات تانية.'), 'have' => t('عندك'), 'revealing' => t('بنكشف…'), 'revealed' => t('اتضاف %s عميل'),
        'err' => t('حصلت مشكلة.'), 'hasEmail' => t('فيه إيميل'), 'hasPhone' => t('فيه رقم'), 'synced' => t('اتضاف %s شخص جديد اتعامل معاك'), 'saved' => t('اتحفظ ✓'), 'tagAsk' => t('اكتب التاج'), 'done2' => t('اتعمل على %s'),
        'call' => t('اتصال'), 'smsUrl' => (module_enabled('phone') && can('phone.spend')) ? url('sms') : '', 'hStage' => t('غيّر الحالة'), 'hNext' => t('موعد المتابعة'), 'hNone' => t('بدون موعد'), 'hAt' => t('تاريخ محدد'), 'hEdit' => t('اضغط للتعديل'), 'cAdd' => t('رقم أو بريد'), 'cMain' => t('أساسي'), 'cMk' => t('اجعله الأساسي'), 'cMkDone' => t('تم تعيينه أساسيًا ✓'), 'cDel' => t('حذف'), 'cDelQ' => t('حذف %s؟'), 'cNone' => t('لا توجد بيانات تواصل بعد.'), 'wa' => t('واتساب'), 'mail' => t('إيميل'), 'src' => t('المصدر'), 'added' => t('اتضاف'), 'last' => t('آخر تواصل'), 'country' => t('الدولة'), 'none' => t('مفيش بيانات تواصل لسه'), 'noTitle' => t('عميل محتمل'), 'loadErr' => t('ماقدرناش نحمّل سجل التواصل.'), 'retry' => t('حاول تاني'), 'now' => t('دلوقتي'), 'minAgo' => t('من %s دقيقة'), 'hrAgo' => t('من %s ساعة'), 'dayAgo' => t('من %s يوم'), 'noNext' => t('مفيش'), 'older' => t('عرض الأقدم (%s)'), 'stTo' => t('أصبحت المرحلة: %s'), 'noCopy' => t('تعذّر النسخ. انسخ النص يدويًا.'), 'noActs' => t('لسه مفيش تواصل متسجل.'), 'logged' => t('اتسجل ✓'), 'today' => t('النهارده'), 'pickAt' => t('اختار التاريخ الأول.'), 'copied' => t('اتنسخ ✓'), 'copy' => t('نسخ'), 'all' => t('الكل'), 'untag' => t('شيل التاج'), 'heat' => t('حرارة العميل: %s من 100'), 'hot' => t('ساخن'), 'warm' => t('دافي'), 'cold' => t('بارد'), 'undo' => t('تراجع'), 'won' => t('مبروك! صفقة جديدة 🎉'),
        'waTpl' => crm_templates(), 'book' => setting('crm_book_on_' . (int)ws('id'), '0') === '1' ? crm_book_url() : '', 'company' => '', 'editTpl' => (can('crm.manage') || is_ws_owner()) ? url('crm_leads') . '#lead-' : '', 'editTplL' => t('عدّل القوالب'), 'why' => t('الأهمية'), 'me' => (string)(current_user()['name'] ?? '')];
}
/** أدوات النافذة (من صفحة العملاء القديمة): نتيجة المكالمة، الصفقات، الإيميل، الخطط، المهام، البيانات */
function lead_popup_X(): array
{
    $canManage = can('crm.manage') || is_ws_owner(); $members = []; foreach (crm_members() as $m) $members[(int)$m['id']] = $m['name'];
    return ['api' => url('crm_leads'), 'doc' => url('crm_doc', ['deal' => '']), 'voice' => url('crm_leads') . '&voice=', 'settings' => url('crm_settings'), 'oc' => crm_call_outcomes(), 'lost' => crm_lost_reasons(), 'dealSt' => crm_deal_statuses(),
        'plans' => [],
        'chans' => array_map(function ($c) { return $c[1]; }, crm_channels()), 'pipes' => crm_pipelines(), 'cf' => crm_custom_fields(), 'apollo' => crm_has_key() && can('crm.reveal'), 'smtpOk' => function_exists('smtp_config') && (($smc = smtp_config((int)ws('id'))) && ($smc['scope'] ?? '') === 'workspace'), 'connUrl' => url('connectors') . '#smtp', 'lockT' => t('البريد غير مربوط'), 'lockD' => t('اربط بريد شركتك (SMTP) لترسل من هنا باسمك، وتعرف متى فُتحت الرسالة ومتى ضُغط الرابط.'), 'lockD2' => t('اطلب من صاحب الشركة ربط البريد (SMTP) من صفحة التكاملات.'), 'lockB' => t('اربط البريد'), 'canConn' => can('integrations.manage') || is_ws_owner(), 'manage' => $canManage, 'members' => $members, 'me' => (int)(current_user()['id'] ?? 0),
        'T' => ['ox' => ['all' => t('كل الفرص'), 'open' => t('مفتوحة'), 'won' => t('رابحة'), 'off' => t('خسرناها أو لم نشارك'), 'log' => t('سجل الفرص'), 'add' => t('فرصة جديدة'), 'title' => t('اسم الفرصة'), 'our' => t('رقمنا'), 'ref' => t('رقم العميل'), 'close' => t('موعد الإغلاق'), 'end' => t('أُغلقت'), 'phase' => t('المرحلة'), 'note' => t('ملاحظات'), 'edit' => t('تعديل'), 'mv' => t('نقل إلى عميل آخر'), 'save' => t('حفظ'), 'cancel' => t('إلغاء'), 'dup' => t('رقم العميل نفسه مسجّل في فرصة أخرى: %s'), 'dup2' => t('رقم العميل نفسه مسجّل في فرصة لدى زميل آخر.'), 'dupq' => t('هل تريد الحفظ على أي حال؟'), 'go' => t('افتحها'), 'sib' => t('فرص أخرى للشركة نفسها'), 'who' => t('لدى جهة الاتصال: %s'), 'find' => t('ابحث باسم العميل أو شركته'), 'none' => t('لا نتائج'), 'mvq' => t('هل تريد نقل «%1$s» إلى «%2$s»؟'), 'mvd' => t('نُقلت الفرصة.'), 'nd' => t('مواعيد مكتوبة في الملاحظات'), 'from' => t('من ملاحظة الفرصة %s'), 'at' => t('موعدها %s'), 'was' => t('كان موعدها %s ومضى. اختر موعدًا جديدًا.'), 'task' => t('تحويل إلى مهمة'), 'tom' => t('غدًا'), 'oth' => t('تاريخ آخر'), 'hide' => t('إخفاء'), 'ok' => t('أُضيفت المهمة.')], 'docQ' => t('عرض سعر للطباعة أو PDF'), 'docI' => t('فاتورة للطباعة أو PDF'), 'how' => t('المكالمة كانت عاملة إزاي؟'), 'deals' => t('الصفقات'), 'addDeal' => t('صفقة جديدة'), 'dealName' => t('اسم الصفقة (مثلًا: باقة سنوية)'), 'value' => t('القيمة'), 'closeAt' => t('هتتقفل إمتى؟'), 'add' => t('أضف'), 'noDeals' => t('مفيش صفقات لسه. ضيف أول صفقة وتابع قيمتها هنا.'),
          'total' => t('إجمالي المفتوح'), 'sure' => t('متأكد؟'), 'inDays' => t('بعد %s يوم'), 'late' => t('متأخرة %s يوم'), 'today' => t('النهارده'),
          'plan' => t('خطة المتابعة'), 'noPlan' => t('مفيش خطة شغالة. اختار خطة تمشي بيها خطوة بخطوة:'), 'noPlans' => t('مفيش خطط متعملة. اعمل خطة من الإعدادات.'), 'start' => t('ابدأ'), 'step' => t('خطوة %s من %s'), 'done' => t('نفذتها ✓'), 'skip' => t('تخطّي'), 'stop' => t('وقّف الخطة'), 'sendWa' => t('ابعتها واتساب'), 'dueAt' => t('ميعادها'),
          'tasks' => t('المتابعة والمهام'), 'follow' => t('متابعة'), 'stageL' => t('الحالة'), 'noteQ' => t('إيه اللي حصل؟ (اختياري)'), 'saveUpd' => t('سجّل التحديث'), 'addTask' => t('مهمة'), 'nextL' => t('المتابعة الجاية'), 'updEmpty' => t('غيّر الحالة أو اكتب ملاحظة أو الخطوة الجاية'), 'whenL' => t('إمتى؟'), 'pick' => t('تاريخ'), 'week' => t('الأسبوع الجاي'), 'mkPlan' => t('اعمل خطة'), 'taskPh' => t('المهمة… مثلًا: إرسال عرض السعر'), 'noTasks' => t('مفيش مهام مفتوحة.'), 'tomorrow' => t('بكرة'), 'd3' => t('بعد 3 أيام'), 'noDue' => t('من غير ميعاد'), 'me' => t('أنا'),
          'subject' => t('عنوان الإيميل'), 'body' => t('اكتب الرسالة… استخدم المتغيرات تحت'), 'undo' => t('تراجع'), 'restored' => t('تم استرجاع العميل.'), 'deletedUndo' => t('حُذف العميل. يمكنك التراجع خلال 30 يومًا.'), 'needSmtp' => t('لإرسال الإيميلات اربط بريدك (SMTP) أولًا، وGmail يصلح مجانًا.'), 'connectNow' => t('اربط الآن'), 'send' => t('ابعت الإيميل'), 'sending' => t('بيتبعت…'), 'sent' => t('اتبعت ✓'), 'preview' => t('معاينة'), 'noEmail' => t('العميل ده مالوش إيميل. ضيفه من فوق الأول.'), 'unsub' => t('العميل ده لغى الاشتراك في الإيميلات.'),
          'opened' => t('اتفتح %s مرة'), 'clicked' => t('ضغط على رابط'), 'notOpened' => t('لسه ما اتفتحش'), 'history' => t('اللي اتبعت'), 'smtp' => t('بيتبعت من SMTP بتاعك، وبتعرف لو اتفتح أو حد ضغط على رابط.'),
          'pipe' => t('الـ Pipeline'), 'byDeals' => t('محسوبة من الصفقات'), 'saved' => t('اتحفظ ✓'), 'noFields' => t('ممكن تضيف حقول مخصصة من الإعدادات.'), 'fields' => t('حقول مخصصة'),
          'sgPlan' => t('غير متاح في باقة Apollo الحالية.'), 'sgIntro' => t('هل الشركة تتوسع الآن؟ نجلب من Apollo وجوجل أخبارها في آخر 6 أشهر: توظيف، وتمويل، وعقود، وتوسعات. أفضل وقت للتواصل هو وقت التغيير.'), 'sgFetch' => t('اجلب الإشارات'), 'sgCost' => t('أخبار جوجل مجانية، وApollo (إن كان مربوطًا) يستهلك نحو 3 أرصدة. تُحفظ النتيجة 7 أيام. نكمل؟'), 'sgJobs' => t('إشارات توسع وتوظيف'), 'sgNews' => t('أخبار حديثة'), 'sgNone' => t('لا شيء حاليًا'), 'sgHiring' => t('%s إشارة توسع'), 'sgAt' => t('حُدّثت %s'), 'sgRefresh' => t('تحديث'), 'sgEmp' => t('%s موظف'), 'sgNoPerm' => t('جلب الإشارات يحتاج صلاحية الكشف.'),
          'intel' => t('ملخص سريع'), 'best' => t('أحسن وقت تكلّمه'), 'first' => t('رسالة مقترحة'), 'copy' => t('نسخ'), 'copied' => t('اتنسخ ✓'), 'useWa' => t('ابعتها واتساب'),
          'enriching' => t('بنكشف…'), 'got' => t('لقينا بيانات جديدة ✓'), 'pending' => t('الرقم هيوصل خلال دقايق'), 'nothing' => t('مالقيناش بيانات جديدة'), 'deleted' => t('اتحذف'), 'delSure' => t('اضغط تاني للتأكيد'), 'delAsk' => t('حذف هذا العميل؟ يمكن استعادته خلال 30 يومًا.'),
          'rec' => t('بيسجّل…'), 'noMic' => t('المتصفح مش سامح بالمايك.'), 'vSaved' => t('اتحفظت الملاحظة الصوتية ✓'), 'lang' => is_rtl() ? 'ar-EG' : 'en-US',
          'queue' => t('طابور الاتصال'), 'qOf' => t('%s من %s'), 'qNext' => t('التالي'), 'qEnd' => t('خلصت الطابور 👏'), 'qAuto' => t('هننقل للي بعده خلال %s…'), 'qStay' => t('خليني هنا'), 'qExit' => t('اخرج من الطابور'), 'err' => t('حصلت مشكلة.')]];
}
function lead_popup(): string
{
    static $done = false; if ($done) return ''; $done = true;
    $stages = crm_stages(); $kinds = crm_act_kinds(); $canManage = can('crm.manage') || is_ws_owner();
    $members = []; foreach (crm_members() as $m) $members[(int)$m['id']] = $m['name'];
    $nexts = ['today' => t('النهارده'), '1d' => t('بكرة'), '3d' => t('بعد 3 أيام'), 'week' => t('الأسبوع الجاي'), 'none' => t('من غير متابعة')];
    ob_start(); ?>
    <style>
    #pr-dlg .pd-lock{position:relative;min-height:340px;border-radius:1rem;overflow:hidden}
    #pr-dlg .pd-lock-bg{filter:blur(3px);opacity:.45;pointer-events:none;user-select:none;display:grid;gap:.6rem;padding:.25rem}
    #pr-dlg .pd-lock-bg i{display:block;height:2.6rem;border-radius:.8rem;background:rgb(var(--ink-100))}#pr-dlg .pd-lock-bg i.t{height:8rem}
    #pr-dlg .pd-lock-c{position:absolute;inset:0;display:grid;place-items:center;padding:1rem}
    #pr-dlg .pd-lock-card{max-width:360px;text-align:center;background:rgb(var(--ink-50)/.92);backdrop-filter:blur(6px);border:1px solid rgb(var(--ink-100));border-radius:1.1rem;padding:1.4rem 1.3rem;box-shadow:0 18px 40px -18px rgba(15,23,42,.35)}
    #pr-dlg .pd-lock-ic{width:3rem;height:3rem;margin:0 auto .7rem;border-radius:999px;display:grid;place-items:center;color:#fff;background:linear-gradient(135deg,#0891b2,#2563eb);box-shadow:0 8px 20px -8px #2563eb}
    #pr-dlg .pd-lock-card b{display:block;font-size:1rem;color:rgb(var(--ink-900))}
    #pr-dlg .pd-lock-card p{font-size:.8rem;line-height:1.7;color:rgb(var(--ink-500));margin:.35rem 0 .9rem}
    #pr-dlg .pd-lock-card a{display:inline-flex;align-items:center;gap:.4rem;background:linear-gradient(135deg,#0891b2,#2563eb);color:#fff;border-radius:.7rem;padding:.55rem 1.1rem;font-size:.85rem;font-weight:600}
    #pr-dlg .pd-qa{display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.7rem}
    #pr-dlg .pd-qa button{display:inline-flex;align-items:center;gap:.35rem;border:1px solid rgb(var(--ink-100));border-radius:999px;padding:.35rem .8rem;font-size:.78rem;font-weight:600;color:rgb(var(--ink-700));background:rgb(var(--ink-50)/.6);transition:.15s}
    #pr-dlg .pd-qa button:hover{border-color:rgb(var(--brand-300));color:rgb(var(--brand-700));background:rgb(var(--brand-50))}
    #pr-dlg #pd-p-tk .pd-qf{max-width:none}
    #pr-dlg #pd-acts .pd-day{padding:.9rem 0 .35rem!important;list-style:none}#pr-dlg #pd-acts .pd-day::before{display:none}
    #pr-dlg #pd-acts .pd-day span{font-size:.75rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:rgb(var(--ink-400));background:rgb(var(--ink-50));border-radius:999px;padding:.2rem .7rem}
    #pr-dlg .pd-colink{cursor:pointer;text-decoration:underline;text-decoration-style:dotted;text-underline-offset:3px}#pr-dlg .pd-colink:hover{text-decoration-style:solid}
    #pr-dlg .pd-body.pd-split{display:grid;grid-template-columns:200px minmax(0,1fr)}
    #pr-dlg .pd-split>#pd-tabs{display:flex;flex-direction:column;align-items:stretch;gap:.2rem;padding:.9rem .6rem;border-bottom:0;border-inline-end:1px solid rgb(var(--ink-100));overflow:visible}
    #pr-dlg .pd-split>#pd-tabs>button{justify-content:flex-start;width:100%;border-radius:.7rem;padding:.6rem .75rem;margin:0}
    #pr-dlg .pd-split>#pd-tabs>button.on{background:rgb(var(--brand-50));color:rgb(var(--brand-700))}
    #pr-dlg .pd-split>#pd-tabs>button i:not(:empty){margin-inline-start:auto}
    #pr-dlg .pd-split .pd-tabs-ink{display:none}
    #pr-dlg #pd-p-info .pd-info{display:grid;gap:.8rem;margin:0}
    #pr-dlg #pd-p-info #pd-contact{margin-top:0}
    #pr-dlg #pd-p-info:not(.hidden){display:grid;gap:1rem;align-content:start}
    #pr-dlg .pd-sec{border:1px solid rgb(var(--ink-100));border-radius:1rem;padding:1rem 1.1rem;background:rgb(var(--ink-50)/.4)}
    #pr-dlg .pd-sec>h3{display:flex;align-items:center;gap:.45rem;font-size:.75rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:rgb(var(--ink-500));margin:0 0 .85rem}
    #pr-dlg .pd-sec>h3 svg{color:rgb(var(--brand-600))}
    #pr-dlg .pd-sec .pd-meta{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:.6rem;margin:0}
    #pr-dlg .pd-sec .pd-meta>div,#pr-dlg .pd-sec .pd-meta>select{display:flex;flex-direction:column;align-items:flex-start;gap:.3rem;background:#fff;border:1px solid rgb(var(--ink-100));border-radius:.8rem;padding:.65rem .8rem;margin:0}
    .dark #pr-dlg .pd-sec .pd-meta>div,.dark #pr-dlg .pd-sec .pd-meta>select{background:#0f1a30;border-color:#1e2a44}.dark #pr-dlg .pd-sec{background:rgba(255,255,255,.02);border-color:#1e2a44}.dark #pr-dlg .pd-sec .pd-meta dd{color:#f1f5f9}
    #pr-dlg .pd-sec .pd-meta{border:0!important;padding:0!important;background:none!important}#pr-dlg .pd-sec .pd-meta>select{font-weight:600;font-size:.85rem;color:rgb(var(--ink-900));min-height:3.6rem}
    #pr-dlg .pd-sec .pd-meta dt{display:flex;align-items:center;gap:.35rem;font-size:.75rem;color:rgb(var(--ink-400));font-weight:500}
    #pr-dlg .pd-sec .pd-meta dd{white-space:normal;overflow:visible;text-overflow:clip;max-width:none;font-size:.9rem;font-weight:600;color:rgb(var(--ink-900));margin:0}
    #pr-dlg .pd-sec .pd-info{border:0!important;padding:0!important;display:grid;grid-template-columns:1fr 1fr;gap:.6rem}
    #pr-dlg .pd-sec .pd-own{display:flex;align-items:center;gap:.5rem}#pr-dlg .pd-sec .pd-own select{width:100%!important;max-width:none!important}
    #pr-dlg .pd-sec .pd-cts{display:grid;gap:.5rem}
    @media (max-width:700px){#pr-dlg .pd-sec .pd-info{grid-template-columns:1fr}}
    @media (max-width:700px){#pr-dlg .pd-body.pd-split{grid-template-columns:1fr}#pr-dlg .pd-split>#pd-tabs{flex-direction:row;overflow-x:auto;border-inline-end:0;border-bottom:1px solid rgb(var(--ink-100));padding:.4rem}#pr-dlg .pd-split>#pd-tabs>button{width:auto;white-space:nowrap}}
    </style>
    <dialog id="pr-dlg" aria-label="<?= e(t('ملف العميل')) ?>" class="mk-dlg pd-dlg !w-[min(980px,96vw)] !p-0">
      <div id="pd-queue" class="pd-qbar hidden"></div>
      <div class="pd-hero">
        <div class="flex items-start gap-4">
          <div class="relative shrink-0"><span id="pd-av" class="pd-av"></span><span id="pd-heat" class="pd-heat" title=""></span></div>
          <div class="flex-1 min-w-0 pt-1"><div id="pd-idv" class="group flex items-center gap-1.5 min-w-0"><b id="pd-name" class="block text-xl text-[#fff] truncate"></b><button type="button" id="pd-edit" class="pd-hb !w-10 !h-10 sm:!w-7 sm:!h-7 sm:opacity-70 sm:group-hover:opacity-100" aria-label="<?= e(t('تعديل')) ?>" title="<?= e(t('تعديل')) ?> (R)"><?= ui_icon('pencil', 'w-3.5 h-3.5') ?></button></div><span id="pd-sub" class="block text-sm text-[#fff]/80"></span><form id="pd-idf" class="hidden grid grid-cols-1 sm:grid-cols-3 gap-1.5 mt-1" data-no-ajax><input name="name" class="pd-in" dir="auto" required placeholder="<?= e(t('الاسم')) ?>"><input name="title" class="pd-in" dir="auto" placeholder="<?= e(t('المسمى')) ?>"><input name="company" class="pd-in" dir="auto" placeholder="<?= e(t('الشركة')) ?>"><div class="sm:col-span-3 flex gap-1.5"><button class="pd-chip !bg-[#fff] !text-[#1d4ed8] !py-1 !px-3"><?= e(t('حفظ')) ?></button><button type="button" data-idx class="pd-chip !py-1 !px-3"><?= e(t('إلغاء')) ?></button></div></form>
            <div class="flex flex-wrap items-center gap-1.5 mt-2"><button type="button" id="pd-stage-pill" class="pd-chip" aria-haspopup="menu" aria-expanded="false"></button><span id="pd-src-pill" class="pd-chip !bg-[#fff]/15"></span><button type="button" id="pd-due-pill" class="pd-chip hidden" aria-haspopup="menu" aria-expanded="false"></button><button type="button" id="pd-enrich" class="pd-chip !bg-[#fff] !text-[#6d28d9] hidden hover:scale-105 transition"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><?= e(t('اكشف بياناته')) ?></button></div></div>
          <div class="flex items-center gap-1 shrink-0"><span id="pd-pos" class="text-[11px] text-[#fff]/70 tabular-nums me-1" dir="ltr"></span>
            <button type="button" class="pd-hb" data-nav="-1" title="<?= e(t('السابق')) ?> (<?= is_rtl() ? '→' : '←' ?>)"><?= ui_icon(is_rtl() ? 'chevron-right' : 'chevron-left', 'w-5 h-5') ?></button><button type="button" class="pd-hb" data-nav="1" title="<?= e(t('التالي')) ?> (<?= is_rtl() ? '←' : '→' ?>)"><?= ui_icon(is_rtl() ? 'chevron-left' : 'chevron-right', 'w-5 h-5') ?></button>
            <button type="button" data-close class="pd-hb" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
        </div>
        <div id="pd-contact" class="pd-cts"></div>
        <form id="pd-addc" class="pd-addc hidden" data-no-ajax><select name="k"><option value="phone"><?= e(t('رقم')) ?></option><option value="email"><?= e(t('بريد إلكتروني')) ?></option></select><input name="v" dir="ltr" autocomplete="off" placeholder="<?= e(t('أضف رقمًا أو بريدًا إلكترونيًا آخر')) ?>"><button class="btn-primary !py-1.5 !text-sm"><?= e(t('إضافة')) ?></button></form>
      </div>
      <div class="pd-stages" id="pd-stages"><?php foreach ($stages as $k => $l): ?><button type="button" data-stg="<?= e($k) ?>"><?= e($l) ?></button><?php endforeach; ?></div>
      <select id="pd-stage" class="hidden" aria-hidden="true"><?php foreach ($stages as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
      <div class="pd-body">
        <div class="pd-side">
          <section class="pd-card hidden" aria-hidden="true"><div class="flex items-center gap-2 text-sm mb-2"><?= ui_icon('calendar', 'w-4 h-4 text-brand-600') ?><b class="text-ink-900"><?= e(t('المتابعة الجاية')) ?></b><span id="pd-next" class="ms-auto text-ink-600 tabular-nums text-xs"></span></div>
            <div class="pd-nb" id="pd-next-b"><?php foreach ($nexts as $k => $l): ?><button type="button" class="pd-q" data-when="<?= e($k) ?>"><?= e($l) ?></button><?php endforeach; ?><input type="datetime-local" data-dp-now id="pd-next-at" class="input !mt-0 !py-1 !h-8 text-xs pd-nat"></div>
            <input id="pd-next-note" class="input !mt-2 !py-1.5 text-xs" dir="auto" maxlength="255" placeholder="<?= e(t('هتكلمه في إيه؟ (اختياري)')) ?>"></section>
          <?php if ($canManage): ?><section class="pd-card"><label class="flex items-center gap-2 text-sm"><?= ui_icon('user', 'w-4 h-4 text-brand-600') ?><b class="text-ink-900"><?= e(t('المسؤول')) ?></b>
            <select id="pd-owner" class="input !mt-0 !py-1 !h-9 text-sm ms-auto !w-auto max-w-[60%]"><option value="0"><?= e(t('من غير مسؤول')) ?></option><?php foreach ($members as $k => $l): ?><option value="<?= (int)$k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label></section><?php endif; ?>
          <script>window.PD_SEC={ov:<?= json_encode(t('نظرة عامة'), JSON_UNESCAPED_UNICODE) ?>,own:<?= json_encode(t('المسؤول والتصنيف'), JSON_UNESCAPED_UNICODE) ?>,ct:<?= json_encode(t('بيانات التواصل'), JSON_UNESCAPED_UNICODE) ?>};</script><dl id="pd-meta" class="pd-meta"></dl>
          <div class="pd-card"><span class="text-xs font-semibold text-ink-500"><?= e(t('التاجات')) ?></span><div class="flex flex-wrap items-center gap-1.5 mt-2"><span id="pd-tags" class="contents"></span><form id="pd-tag-f" class="inline-flex m-0" data-no-ajax><input name="t" aria-label="<?= e(t('إضافة تاج')) ?>" list="pd-tagl" autocomplete="off" class="input !mt-0 !py-1 !w-28 text-xs" dir="auto" placeholder="<?= e(t('+ تاج')) ?>"><datalist id="pd-tagl"></datalist></form></div></div>
        </div>
        <div class="flex flex-col min-h-0">
          <div id="pd-tabs" class="pd-tabs" role="tablist"><?php foreach (['dt' => ['user', t('البيانات')], 'ct' => ['chat', t('التواصل')], 'dl' => ['wallet', t('الفرص')], 'em' => ['mail', t('البريد')]] + (crm_has_key() ? ['sg' => ['spark', t('إشارات')]] : []) as $k => $v): ?><button type="button" role="tab" data-pt="<?= $k ?>"<?= $k === 'dt' ? ' class="on"' : '' ?>><?= ui_icon($v[0], 'w-4 h-4') ?><span><?= e($v[1]) ?></span><i data-ptn="<?= $k ?>"></i></button><?php endforeach; ?><span class="pd-tabs-ink" aria-hidden="true"></span></div>
          <div class="p-5 pd-pane overflow-y-auto" data-pane="dt" id="pd-p-info"></div>
          <div class="p-5 flex flex-col min-h-0 pd-pane hidden overflow-y-auto" data-pane="ct">
          <div id="pd-intel"></div>
          <div id="pd-oc" class="pd-oc hidden"></div>
          <div id="pd-logbox" class="hidden">
          <div class="flex items-center gap-2 mb-2"><b class="text-sm text-ink-900"><?= e(t('سجّل تواصل')) ?></b><span class="text-[11px] text-ink-400"><?= e(t('بضغطة')) ?></span></div>
          <div class="grid grid-cols-4 gap-1.5 mb-2"><?php foreach (['call' => 'phone', 'wa' => 'chat', 'email' => 'mail', 'meet' => 'users'] as $k => $ic): ?><button type="button" class="pd-kind pd-k-<?= $k ?>" data-kind="<?= $k ?>"><?= ui_icon($ic, 'w-5 h-5') ?><span><?= e($kinds[$k][1]) ?></span></button><?php endforeach; ?></div>
          <div id="pd-quick" class="flex flex-wrap gap-1.5 mb-2"><?php foreach ([t('مردّش'), t('مهتم 🔥'), t('طلب عرض سعر'), t('كلّمه تاني بعدين'), t('مش مهتم')] as $q): ?><button type="button" class="pd-qr" data-qr="<?= e($q) ?>"><?= e($q) ?></button><?php endforeach; ?></div><form id="pd-note-f" class="relative m-0" data-no-ajax><textarea name="b" data-ai="improve,summarize" rows="2" class="input !mt-0 text-sm !pe-36 resize-none" dir="auto" placeholder="<?= e(t('اكتب ملاحظة أو نتيجة التواصل…')) ?>"></textarea><span class="absolute bottom-2 end-2 flex items-center gap-1"><button type="button" id="pd-dict" class="pd-mic hidden" title="<?= e(t('إملاء بالصوت')) ?>"><?= ui_icon('type', 'w-4 h-4') ?></button><button type="button" id="pd-rec" class="pd-mic" title="<?= e(t('سجّل ملاحظة صوتية')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0014 0M12 18v3"/></svg></button><button class="btn-primary !py-1 !px-3 !text-xs"><?= e(t('حفظ')) ?></button></span><span id="pd-rec-st" class="pd-recst hidden"><i></i><b id="pd-rec-t">0:00</b><button type="button" id="pd-rec-stop"><?= e(t('وقّف واحفظ')) ?></button><button type="button" id="pd-rec-x"><?= ui_icon('x', 'w-4 h-4') ?></button></span></form>
          </div>
          <section id="pd-p-dt" class="pd-card pd-dtc hidden mb-3"></section>
          <div id="pd-p-tk" class="pd-tkin mb-3"></div>
          <div class="flex items-center gap-2 mt-4 mb-2"><b class="text-sm text-ink-900"><?= e(t('سجل التواصل')) ?></b><span id="pd-acts-n" class="text-[11px] text-ink-400"></span><div id="pd-tf" class="ms-auto flex gap-1"></div></div>
          <ol id="pd-acts" class="pd-tl"></ol>
          </div>
          <?php foreach (['dl', 'em', 'sg'] as $k): ?><div class="p-5 pd-pane hidden overflow-y-auto" data-pane="<?= $k ?>" id="pd-p-<?= $k ?>"></div><?php endforeach; ?>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2 px-5 py-3 border-t border-ink-100 bg-ink-50/60"><button type="button" id="pd-keys-b" class="text-[11px] text-ink-500 hidden sm:inline-flex items-center gap-1 rounded-lg px-2 py-1 hover:bg-ink-100"><kbd class="pd-kbd">?</kbd> <?= e(t('اختصارات الكيبورد')) ?></button><span class="ms-auto"></span>
        <a id="pd-co" href="#" class="btn-ghost !py-1.5 !text-sm hidden"><?= ui_icon('building', 'w-4 h-4') ?><?= e(t('الشركة')) ?></a><a id="pd-src" href="#" target="_blank" rel="noopener" class="btn-ghost !py-1.5 !text-sm hidden" title="<?= e(t('مصدر العميل')) ?>"><?= ui_icon('link', 'w-4 h-4') ?><?= e(t('فتح المنشور أو المحادثة')) ?></a><a id="pd-open" href="#" class="hidden"></a><?php if ($canManage): ?><details class="pd-mr"><summary class="btn-ghost !py-1.5 !text-sm"><?= ui_icon('dots', 'w-4 h-4') ?><?= e(t('المزيد')) ?></summary><div><button type="button" id="pd-del" class="pd-del"><?= ui_icon('trash', 'w-4 h-4') ?><span><?= e(t('حذف العميل')) ?></span></button></div></details><?php endif; ?></div>
      <div id="pd-wa" class="pd-pop hidden" role="menu"><b class="block text-xs text-ink-500 px-2 pb-1"><?= e(t('رسالة واتساب جاهزة')) ?></b><div id="pd-wa-l"></div>
        <textarea id="pd-wa-t" data-ai="polish_reply,shorten,translate_ctx" rows="3" class="input !mt-1 text-sm" dir="auto"></textarea><div class="flex gap-1.5 mt-1.5"><button type="button" id="pd-wa-go" class="btn-primary !py-1.5 !text-xs flex-1"><?= ui_icon('chat', 'w-4 h-4') ?><?= e(t('افتح واتساب')) ?></button><button type="button" id="pd-wa-x" class="btn-ghost !py-1.5 !text-xs"><?= e(t('إلغاء')) ?></button></div></div>
      <div id="pd-keys" class="pd-pop hidden !w-72"><b class="block text-sm text-ink-900 mb-2"><?= e(t('اختصارات الكيبورد')) ?></b><ul class="space-y-1.5 text-xs text-ink-700">
        <?php foreach ([['← →', t('العميل اللي بعده / قبله')], ['1 - 9', t('غيّر المرحلة')], ['N', t('اكتب ملاحظة')], ['C', t('اتصال')], ['W', t('واتساب')], ['E', t('إيميل')], ['R', t('تعديل الاسم والشركة')], ['T', t('ضيف تاج')], ['F', t('حدد المتابعة بكرة')], ['Ctrl + Enter', t('احفظ الملاحظة')], ['Esc', t('إغلاق')]] as $k): ?><li class="flex items-center gap-2"><kbd class="pd-kbd"><?= e($k[0]) ?></kbd><span><?= e($k[1]) ?></span></li><?php endforeach; ?></ul></div>
      <div id="pd-lost" class="pd-pop hidden !top-[132px] !bottom-auto"><b class="block text-sm text-ink-900"><?= e(t('ليه خسرناه؟')) ?></b><p class="text-[11px] text-ink-500 mb-2"><?= e(t('السبب بيظهر في التقارير وبيساعدك تعرف بتخسر فين.')) ?></p><div class="flex flex-wrap gap-1.5"><?php foreach (crm_lost_reasons() as $k => $v): ?><button type="button" class="pd-qr" data-lr="<?= e($k) ?>"><?= e($v) ?></button><?php endforeach; ?></div><button type="button" class="link text-xs mt-2" data-lr-x><?= e(t('إلغاء')) ?></button></div>
      <div id="pd-fx" class="pointer-events-none absolute inset-0 overflow-hidden"></div>
    </dialog>

    <script>window.LP = <?= json_encode(['csrf' => csrf_token(), 'importUrl' => url('crm_leads'), 'selfUrl' => url('prospects'), 'leadUrl' => url('crm_leads'), 'stages' => $stages, 'pst' => array_map(function ($k) { return crm_stages_in((string)$k); }, array_combine(array_keys(crm_pipelines()), array_keys(crm_pipelines()))), 'members' => $members, 'L' => lead_popup_L(), 'X' => lead_popup_X()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    /* مراحل مسار هذا العميل، ومعها مرحلته الحالية ولو لم تعد في المسار */
    LP.st = function (d) { var s = (LP.pst || {})[d && d.pl || 'sales'] || LP.stages, o = {}; Object.keys(LP.stages).forEach(function (k) { if (s[k] || (d && k === d.stage)) o[k] = s[k] || LP.stages[k]; }); return o; };</script>
<style>
/* فورم المتابعة جوه تفاصيل العميل = نفس فورم الجدول برّه (ملاحظة + ميعاد + حالة + حفظ) */
.pd-qf input[name=note]{width:100%;height:2.6rem;border:1px solid rgb(var(--ink-200));border-radius:12px;padding:0 .8rem;background:rgb(var(--ink-50,248 250 252));outline:none}
.pd-qf input[name=note]:focus,.pd-qf .pd-qrow>*:focus{border-color:#93c5fd;background:transparent}
.pd-qrow{display:flex;gap:.4rem;margin-top:.4rem}
.pd-qrow input[type=datetime-local],.pd-qrow select{flex:1;min-width:0;height:2.4rem;border:1px solid rgb(var(--ink-200));border-radius:12px;padding:0 .6rem;background:transparent;font-size:.85rem;outline:none;color:inherit}
.pd-qrow select.won{color:#15803d}.pd-qrow select.lost{color:#b91c1c}
.pd-qsave{flex:1;justify-content:center;height:2.5rem;border-radius:12px!important;font-weight:700}
</style>
    <script src="assets/lead-tools.js?v=<?= asset_v('assets/lead-tools.js') ?>" defer></script>
<?php return ob_get_clean();
}
