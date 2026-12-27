<?php
/** نظام التصميم: مرجع حيّ للمكونات الموحّدة (لمدير المنصة). كل مثال معه كوده جاهزًا للنسخ. */
admin_only();
render(t('نظام التصميم'), 'styleguide', function () {
    // المثال والكود من نص واحد: ما تراه هو ما تنسخه
    $ex = function (string $html, string $note = '', string $code = '') {
        $code = trim($code !== '' ? $code : $html);
        echo '<div class="card p-5 mb-3">' . $html . ($note !== '' ? '<p class="text-sm text-ink-600 mt-3">' . e($note) . '</p>' : '')
            . '<details class="mt-3"><summary class="text-sm text-ink-600 cursor-pointer">' . e(t('الكود')) . '</summary><pre class="mt-2 rounded-xl bg-ink-50 border border-ink-200 p-3 text-xs overflow-x-auto" dir="ltr" tabindex="0"><code>' . e($code) . '</code></pre><button type="button" class="btn-ghost mt-2" data-copy="' . e($code) . '" data-done="' . e(t('نُسخ')) . '">' . e(t('نسخ الكود')) . '</button></details></div>';
    };
    $open = function (string $id, string $title, string $desc) { echo '<section id="' . $id . '" class="mb-8 scroll-mt-20"><h2 class="text-lg font-bold text-ink-900">' . e($title) . '</h2><p class="text-sm text-ink-600 mb-3">' . e($desc) . '</p>'; };
    $close = '</section>';
    $secs = ['rules' => t('القواعد'), 'colors' => t('الألوان'), 'type' => t('الخط والمسافات'), 'head' => t('رأس الصفحة'), 'tabs' => t('التبويبات'), 'kpis' => t('الأرقام'), 'buttons' => t('الأزرار'), 'forms' => t('الحقول'), 'status' => t('الحالات'), 'states' => t('الفراغ والخطأ'), 'dialogs' => t('النوافذ'), 'tables' => t('الجداول'), 'icons' => t('الأيقونات')];
    ?>
    <div class="max-w-5xl">
    <header class="ui-head"><div><h1><?= e(t('نظام التصميم الموحّد')) ?></h1><p><?= e(t('المكونات التي تُبنى منها كل صفحات المنصة. استخدمها كما هي، ولا تضف أنماطًا خاصة بصفحة واحدة.')) ?></p></div></header>
    <nav class="flex flex-wrap gap-2 mb-8" aria-label="<?= e(t('أقسام نظام التصميم')) ?>"><?php foreach ($secs as $k => $l): ?><a class="badge" href="#<?= $k ?>"><?= e($l) ?></a><?php endforeach; ?></nav>

    <?php $open('rules', $secs['rules'], t('ما يلزم في كل صفحة جديدة أو معدّلة.')); ?>
      <ul class="card p-5 list-disc ps-9 space-y-1.5 text-sm text-ink-700"><?php foreach ([
        t('رأس واحد من ui-head، وعنوان رئيسي واحد في الصفحة.'), t('زر أساسي واحد في كل مساحة عمل، والباقي ثانوي.'), t('كل حقل له عنوان ظاهر مرتبط به، والخطأ مكتوب بجانبه لا بلونه فقط.'),
        t('كل زر أيقونة له aria-label، ومساحة الضغط 44 بكسل على الجوال.'), t('كل عنصر تفاعلي يعمل بلوحة المفاتيح ويظهر عليه إطار التركيز.'), t('الأرقام والروابط والأكواد داخل bdi أو dir="ltr" حتى لا تنعكس.'),
        t('استخدم متغيرات الألوان فقط، فتعمل الصفحة في الوضعين الفاتح والداكن.'), t('استخدم ms وme وps وpe وstart وend بدل اليمين واليسار.'), t('الحذف والإيقاف يُؤكَّدان في نافذة تذكر الاسم والنتيجة.'), t('العربية فصحى مبسطة، والجملة تذكر ما حدث وما الخطوة التالية.')] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul>
    <?= $close ?>

    <?php $open('colors', $secs['colors'], t('متغيرات CSS بصيغة rgb(var(--brand-600)). تتبدل قيم المحايد تلقائيًا في الوضع الداكن.')); ?>
      <div class="card p-5 space-y-3"><?php foreach (['brand' => t('الأساسي'), 'ink' => t('المحايد'), 'lime' => t('نجاح'), 'amber' => t('تنبيه'), 'red' => t('خطأ'), 'cyan' => t('مميز')] as $k => $l): ?><div><div class="text-sm text-ink-600 mb-1"><?= e($l) ?> <bdi dir="ltr">--<?= e($k) ?></bdi></div><div class="flex flex-wrap gap-1" dir="ltr"><?php foreach ([50, 100, 200, 300, 400, 500, 600, 700, 800, 900] as $s): ?><span class="text-center"><span class="block w-12 h-10 rounded-lg border border-ink-200" style="background:rgb(var(--<?= e($k) ?>-<?= $s ?>))"></span><span class="text-xs text-ink-500"><?= $s ?></span></span><?php endforeach; ?></div></div><?php endforeach; ?></div>
    <?= $close ?>

    <?php $open('type', $secs['type'], t('خط Alexandria محفوظ في المنصة ولا يُطلب من موقع خارجي.')); ?>
      <div class="card p-5 space-y-3"><?php foreach ([['text-2xl font-bold', t('عنوان كبير')], ['text-lg font-bold', t('عنوان قسم')], ['text-base font-semibold', t('عنوان فرعي')], ['text-sm', t('نص أساسي')], ['text-xs text-ink-500', t('نص مساعد')]] as [$c, $l]): ?><div class="flex flex-wrap items-baseline justify-between gap-2"><span class="<?= $c ?>"><?= e($l) ?></span><code class="text-xs text-ink-500" dir="ltr"><?= e($c) ?></code></div><?php endforeach; ?>
      <p class="text-sm text-ink-600 border-t border-ink-100 pt-3"><?= e(t('المسافات من مضاعفات 4 بكسل: بين الحقول 16، داخل البطاقة 20، وبين الأقسام 24. زوايا الحقول 12 بكسل، والنوافذ 20.')) ?></p></div>
    <?= $close ?>

    <?php $open('head', $secs['head'], t('عنوان ووصف قصير، والإجراء الأساسي في النهاية.'));
      $ex('<header class="ui-head"><div><h2>' . e(t('المنشورات')) . '</h2><p>' . e(t('كل ما كتبته وجدولته ونشرته.')) . '</p></div><button type="button" class="btn-primary">' . e(t('منشور جديد')) . '</button></header>', t('استخدم h1 في الصفحة الحقيقية. استُخدم h2 هنا لأن عنوان هذه الصفحة هو h1.')); echo $close; ?>

    <?php $open('tabs', $secs['tabs'], t('روابط للتنقل بين صفحات، وأزرار للتبديل داخل الصفحة.'));
      $ex('<nav class="ui-tabs" aria-label="' . e(t('حالة المنشور')) . '"><a href="#tabs" class="on" aria-current="page">' . e(t('الكل')) . '</a><a href="#tabs">' . e(t('مجدول')) . '</a><a href="#tabs">' . e(t('منشور')) . '</a></nav>', t('التبويب المختار: class="on" مع aria-current="page".'));
      $ex('<div class="wsx-seg" role="group" aria-label="' . e(t('طريقة العرض')) . '"><button type="button" class="on" aria-pressed="true">' . e(t('قائمة')) . '</button><button type="button" aria-pressed="false">' . e(t('تقويم')) . '</button></div>', t('لخيارين أو ثلاثة قصيرة مثل طريقة العرض.')); echo $close; ?>

    <?php $open('kpis', $secs['kpis'], t('حتى أربعة أرقام في الصف. اجعل الرقم رابطًا إن كانت له قائمة.'));
      $ex(ui_kpis([[128, t('منشورات هذا الشهر'), '#kpis'], ['4.2%', t('معدل التفاعل')], ['-', t('زمن الرد'), '', t('لا توجد بيانات كافية')], [3, t('تنتظر الموافقة'), '#kpis']]), t('غياب البيانات يظهر شرطة وسببًا، لا صفرًا.'), "<?= ui_kpis([[\$n, t('منشورات هذا الشهر'), url('posts')], ['-', t('زمن الرد'), '', t('لا توجد بيانات كافية')]]) ?>"); echo $close; ?>

    <?php $open('buttons', $secs['buttons'], t('الأساسي للإجراء الرئيسي، والثانوي لغيره، والأحمر لما لا يمكن التراجع عنه.'));
      $ex('<div class="flex flex-wrap items-center gap-3"><button type="button" class="btn-primary">' . e(t('حفظ')) . '</button><button type="button" class="btn-ghost">' . e(t('إلغاء')) . '</button><button type="button" class="btn-danger">' . e(t('حذف نهائي')) . '</button><button type="button" class="btn-danger-ghost">' . e(t('إيقاف')) . '</button><button type="button" class="btn-primary" disabled>' . e(t('غير متاح')) . '</button></div>', t('اكتب type="button" لكل زر لا يرسل نموذجًا.')); echo $close; ?>

    <?php $open('forms', $secs['forms'], t('العنوان فوق الحقل، والمساعدة تحته، والخطأ مرتبط به.'));
      $ex('<div class="grid sm:grid-cols-2 gap-4"><label class="block"><span class="label">' . e(t('الاسم')) . '</span><input class="input" autocomplete="off"></label><label class="block"><span class="label">' . e(t('الدور')) . '</span><select class="input"><option>' . e(t('محرر')) . '</option></select></label><label class="block sm:col-span-2"><span class="label">' . e(t('ملاحظات')) . '</span><textarea class="input" rows="2"></textarea></label></div>');
      $ex('<div><label class="label" for="sg-e">' . e(t('البريد الإلكتروني')) . '</label><input class="input" id="sg-e" type="email" dir="ltr" value="name@" aria-invalid="true" aria-describedby="sg-em"><p id="sg-em" class="text-sm text-red-700 mt-1">' . e(t('اكتب البريد كاملًا، مثل name@example.com')) . '</p></div>', t('الخطأ: aria-invalid على الحقل، وaria-describedby إلى النص.')); echo $close; ?>

    <?php $open('status', $secs['status'], t('الحالة نص مع لون، ولا يكفي اللون وحده.')); $st = '';
      foreach (['ok' => t('نشط'), 'warn' => t('قيد المراجعة'), 'danger' => t('موقوف'), 'info' => t('قيد التنفيذ')] as $k => $l) $st .= '<span class="ds-status ds-status--' . $k . '"><span class="ds-dot ds-dot--' . $k . '" aria-hidden="true"></span>' . e($l) . '</span> ';
      $ex('<div class="flex flex-wrap gap-2">' . $st . '</div>'); $ex('<div class="flex flex-wrap gap-2"><span class="badge">' . e(t('وسم')) . '</span><span class="badge badge-green">' . e(t('جديد')) . '</span></div>', t('للوسوم والتصنيفات فقط. للحالات استخدم ds-status.')); echo $close; ?>

    <?php $open('states', $secs['states'], t('كل حالة تذكر السبب وخطوة تالية.'));
      $ex(ui_empty(t('لا توجد منشورات بعد'), t('اكتب أول منشور، وسيظهر هنا.'), 'inbox', '<button type="button" class="btn-primary">' . e(t('منشور جديد')) . '</button>'), '', "<?= ui_empty(t('لا توجد منشورات بعد'), t('اكتب أول منشور، وسيظهر هنا.'), 'inbox', '<a class=\"btn-primary\" href=\"...\">' . e(t('منشور جديد')) . '</a>') ?>");
      foreach ([['error', 'alert', t('تعذّر تحميل البيانات'), t('تحقق من الاتصال ثم أعد المحاولة.')], ['success', 'check', t('حُفظت التغييرات'), t('ستظهر لفريقك فورًا.')]] as [$k, $ic, $a, $b]) $ex('<div class="ds-state ds-state--' . $k . '" role="' . ($k === 'error' ? 'alert' : 'status') . '"><span class="ds-state-ico">' . ui_icon($ic, 'w-7 h-7') . '</span><span class="ds-state-title">' . e($a) . '</span><span class="ds-state-text">' . e($b) . '</span></div>');
      $ex('<div aria-busy="true"><span class="ds-skel ds-skel-title"></span><span class="ds-skel ds-skel-text md"></span><span class="ds-skel ds-skel-text sm"></span></div>', t('أثناء التحميل: شكل يشبه المحتوى القادم.')); ?>
      <p class="text-sm text-ink-600"><?= e(t('رسائل النجاح والخطأ بعد الحفظ تُرسل بـ flash(\'success\') أو flash(\'error\') وتظهر أعلى الصفحة.')) ?></p><?= $close ?>

    <?php $open('dialogs', $secs['dialogs'], t('للتأكيد وللنماذج القصيرة. تُغلق بمفتاح Esc وتعيد التركيز إلى الزر.')); ?>
      <?php $ex('<button type="button" class="btn-danger-ghost" data-dlg="sg-dlg" data-v-name="' . e(t('شركة المثال')) . '">' . e(t('فتح نافذة')) . '</button>', t('الزر يحمل data-dlg، والقيم تُمرّر في data-v-الاسم.'), "<button type=\"button\" data-dlg=\"del\" data-v-id=\"5\" data-v-name=\"...\">...</button>\n<?= adm_dialog('del', t('حذف'), 'delete', \$fields, t('حذف نهائي'), true) . adm_js() ?>"); ?>
      <dialog id="sg-dlg" class="wsx-dlg" aria-labelledby="sg-dlg-h"><form method="dialog" class="p-6 space-y-4"><h2 id="sg-dlg-h" class="font-bold text-lg text-ink-900"><?= e(t('حذف')) ?> <bdi data-t="name"></bdi></h2><p class="text-sm text-ink-600"><?= e(t('هذا مثال فقط، ولن يُحذف شيء.')) ?></p><div class="flex gap-2 justify-end"><button type="button" class="btn-ghost" data-close><?= e(t('إلغاء')) ?></button><button class="btn-danger"><?= e(t('حذف نهائي')) ?></button></div></form></dialog><?= $close ?>

    <?php $open('tables', $secs['tables'], t('داخل حاوية تُمرَّر أفقيًا، ورأس كل عمود th مع scope.'));
      $ex('<div class="overflow-x-auto" tabindex="0" role="region" aria-label="' . e(t('جدول مثال')) . '"><table class="w-full text-sm"><thead><tr class="text-ink-500 border-b border-ink-200"><th scope="col" class="text-start p-2">' . e(t('الاسم')) . '</th><th scope="col" class="text-start p-2">' . e(t('الحالة')) . '</th></tr></thead><tbody><tr><td class="p-2">' . e(t('شركة المثال')) . '</td><td class="p-2">' . e(t('نشط')) . '</td></tr></tbody></table></div>');
      $ex('<nav class="flex gap-2 justify-center items-center" aria-label="' . e(t('صفحات النتائج')) . '"><a class="btn-ghost" href="#tables">' . e(t('السابق')) . '</a><span class="text-sm text-ink-500">' . e(t('صفحة %s من %s', 2, 5)) . '</span><a class="btn-ghost" href="#tables">' . e(t('التالي')) . '</a></nav>', '', "[\$n, \$pages, \$off] = pager(\$total, 50);\n<?= pager_html('posts', \$filters, \$n, \$pages) ?>"); echo $close; ?>

    <?php $open('icons', $secs['icons'], t('خطوط موحّدة من ui_icon. لا تستخدم الرموز التعبيرية أيقونات.')); ?>
      <div class="card p-5 grid grid-cols-3 sm:grid-cols-6 gap-4 text-center"><?php foreach (['check', 'x', 'alert', 'inbox', 'file', 'folder', 'download', 'users', 'chart', 'target'] as $i): ?><span class="text-ink-700"><?= ui_icon($i, 'w-6 h-6 mx-auto') ?><code class="block text-xs text-ink-500 mt-1" dir="ltr"><?= $i ?></code></span><?php endforeach; ?></div><?= $close ?>
    </div>
    <?= adm_js() ?>
    <?php
}, ['hideTitle' => true]);
