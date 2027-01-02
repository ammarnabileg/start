<?php
$err = null;
$z = zernio_or_null($err);
$accounts = [];
$acc = null;
$apiError = null;
if ($z) {
    try {
        $accounts = wa_accounts($z);
        $acc = wa_pick_account($accounts);
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}

$canEdit = can('whatsapp.manage');
$tplKey = 'wa_tpl_form_' . (int)ws('id');

/** أين يُستخدم القالب الآن؟ حذفه يوقف رسائل مجدولة وسلاسل تعمل */
function wa_template_uses(Zernio $z, string $acc, string $name, string $lang): array
{
    $out = []; $hit = function ($t) use ($name, $lang) { return ($t['name'] ?? '') === $name && ($lang === '' || ($t['language'] ?? '') === '' || ($t['language'] ?? '') === $lang); };
    foreach (['scheduled', 'sending'] as $st) foreach (wa_broadcasts($z, ['status' => $st, 'limit' => 100])['broadcasts'] ?? [] as $b) {
        if (!isset($b['template']['name'])) $b = wa_broadcast($z, wa_id($b['id'] ?? $b['_id'] ?? ''));
        if ($hit((array)($b['template'] ?? []))) $out[] = (string)($b['name'] ?? '');
    }
    foreach (wa_sequences($z, ['limit' => 100])['sequences'] ?? [] as $q) {
        if (($q['status'] ?? '') !== 'active') continue;
        if (!isset($q['steps'])) $q = wa_sequence($z, wa_id($q['id'] ?? $q['_id'] ?? ''));
        foreach ((array)($q['steps'] ?? []) as $x) if ($hit((array)($x['template'] ?? []))) { $out[] = (string)($q['name'] ?? ''); break; }
    }
    return array_values(array_unique(array_filter($out, 'strlen')));
}

/** يتحقق من نموذج القالب بقواعد Meta المعروفة ويبني المكونات. [الأخطاء، المكونات] */
function wa_template_build(array $in): array
{
    $g = function ($k) use ($in) { return is_string($in[$k] ?? '') ? str_replace("\r\n", "\n", trim((string)($in[$k] ?? ''))) : ''; };
    $header = $g('header'); $body = $g('body'); $footer = $g('footer'); $errors = []; $components = [];
    if ($body === '') $errors[] = t('اكتب نص الرسالة.');
    if (mb_strlen($body) > 1024) $errors[] = t('نص الرسالة أطول من %s حرف.', 1024);
    if (mb_strlen($header) > 60) $errors[] = t('العنوان أطول من %s حرفًا.', 60);
    if (mb_strlen($footer) > 60) $errors[] = t('التذييل أطول من %s حرفًا.', 60);
    if (preg_match('/[\n*_~`]/u', $header) || preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $header)) $errors[] = t('العنوان لا يقبل الرموز التعبيرية ولا التنسيق ولا الأسطر الجديدة.');
    if (preg_match('/\n{3,}|\t| {5,}/', $body)) $errors[] = t('نص الرسالة لا يقبل أكثر من سطر فارغ متتالٍ ولا مسافات طويلة.');
    if (strpos($footer, '{{') !== false) $errors[] = t('التذييل لا يقبل المتغيرات.');
    foreach ([$header, $body] as $x) if (preg_match('/\{\{|\}\}/', preg_replace('/\{\{[0-9]+\}\}/', '', $x))) { $errors[] = t('اكتب المتغير بهذا الشكل بالضبط: {{1}} ثم {{2}}.'); break; }
    if ($header !== '') {
        $h = ['type' => 'header', 'format' => 'text', 'text' => $header]; $hv = wa_vars_in($header);
        if (count($hv) > 1 || ($hv && $hv[0] !== '1')) $errors[] = t('العنوان يقبل متغيرًا واحدًا فقط هو {{1}}.');
        if ($hv) { $hs = $g('header_sample'); if ($hs === '') $errors[] = t('اكتب مثالًا لمتغير العنوان.'); $h['example'] = ['header_text' => [$hs]]; }
        $components[] = $h;
    }
    $b = ['type' => 'body', 'text' => $body]; $bv = wa_vars_in($body);
    if ($bv) {
        $nums = array_map('intval', $bv); sort($nums);
        if ($nums !== range(1, count($nums)) || preg_match('/\{\{0/', $body)) $errors[] = t('رقّم المتغيرات بالتسلسل: {{1}} ثم {{2}} ثم {{3}}.');
        if (count($nums) > WA_MAX_VARS) $errors[] = t('أقصى عدد %s متغيرات في الرسالة.', WA_MAX_VARS);
        if (preg_match('/^\{\{\d+\}\}|\{\{\d+\}\}[\s.,!؟?،]*$/u', $body)) $errors[] = t('لا تبدأ الرسالة أو تنتهي بمتغير، فترفضها Meta. أضف كلمة قبله أو بعده.');
        if (preg_match('/\}\}\s*\{\{/', $body)) $errors[] = t('ضع كلمة بين كل متغيرين متتاليين.');
        // سطر لكل متغير بترتيبه: السطر الفارغ خطأ، ولا نزيح الأمثلة إلى متغير آخر
        $samples = array_map('trim', explode("\n", $g('body_samples'))); $samples = array_pad($samples, count($bv), '');
        for ($i = 0; $i < count($bv); $i++) if ($samples[$i] === '') { $errors[] = t('اكتب مثالًا للمتغير %s في سطره (المطلوب %s أمثلة).', '{{' . ($i + 1) . '}}', count($bv)); break; }
        $b['example'] = ['body_text' => [array_slice($samples, 0, count($bv))]];
    }
    $components[] = $b;
    if ($footer !== '') $components[] = ['type' => 'footer', 'text' => $footer];
    $quick = []; $cta = []; $n = ['url' => 0, 'phone_number' => 0]; $texts = [];
    foreach (array_slice((array)($in['btn'] ?? []), 0, 3) as $i => $btn) {
        if (!is_array($btn)) continue;
        $type = (string)($btn['type'] ?? ''); $text = trim((string)($btn['text'] ?? '')); $val = trim((string)($btn['value'] ?? ''));
        if ($type === '' && $text === '' && $val === '') continue;
        if (!in_array($type, ['quick_reply', 'url', 'phone_number'], true)) { $errors[] = t('اختر نوع الزر %s.', $i + 1); continue; }
        if ($text === '' || mb_strlen($text) > 25 || strpos($text, '{{') !== false) { $errors[] = t('اكتب نص الزر %s في 25 حرفًا أو أقل، بلا متغيرات.', $i + 1); continue; }
        if (isset($texts[$text])) { $errors[] = t('نص الزر «%s» مكرر.', $text); continue; }
        $texts[$text] = 1;
        if ($type === 'quick_reply') { $quick[] = ['type' => 'quick_reply', 'text' => $text]; continue; }
        if ($type === 'url') {
            if (strpos($val, '{{') !== false) { $errors[] = t('الرابط المتغير غير مدعوم هنا. استخدم رابطًا ثابتًا.'); continue; }
            if (!preg_match('~^https://~i', $val) || !filter_var($val, FILTER_VALIDATE_URL) || strlen($val) > 2000) { $errors[] = t('رابط الزر يجب أن يكون صحيحًا ويبدأ بـ https://'); continue; }
            $cta[] = ['type' => 'url', 'text' => $text, 'url' => $val];
        } else {
            $ph = wa_phone($val); if ($ph === '') { $errors[] = t('رقم زر الاتصال غير صحيح. مثال: %s.', cx_phone()); continue; }
            $cta[] = ['type' => 'phone_number', 'text' => $text, 'phone_number' => $ph];
        }
        $n[$type]++;
    }
    if ($n['url'] > 2) $errors[] = t('أقصى عدد زرّا رابط.');
    if ($n['phone_number'] > 1) $errors[] = t('زر اتصال واحد فقط في القالب.');
    if ($quick || $cta) $components[] = ['type' => 'buttons', 'buttons' => array_merge($quick, $cta)]; // Meta ترفض خلط ترتيب النوعين
    return [$errors, $components];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z) {
    $action = (string)($_POST['action'] ?? '');
    $list = url('wa_templates', array_filter(['wa' => $acc]));
    if ($apiError || !$acc) { flash('error', $apiError ?: t('رقم واتساب المختار لم يعد متاحًا. اختر الرقم مرة أخرى.')); redirect($list); }
    if (!$canEdit) { flash('error', t('إنشاء القوالب وحذفها يتطلب صلاحية إدارة واتساب.')); redirect($list); }
    if (wa_is_sandbox($accounts, $acc)) { flash('error', t('لا يمكن التعديل على الرقم التجريبي.')); redirect($list); }
    try {
        if ($action === 'delete') {
            $name = (string)($_POST['name'] ?? '');
            $lang = (string)($_POST['language'] ?? '');
            // بلا لغة تحذف الخدمة كل لغات القالب
            if ($name === '' || $lang === '') throw new ZernioException(t('تعذّر تحديد لغة القالب، فلم يُحذف شيء.'), 422);
            $all = wa_fresh(function () use ($z, $acc) { return wa_templates($z, $acc); });
            if (!array_filter($all, function ($x) use ($name, $lang) { return ($x['name'] ?? '') === $name && ($x['language'] ?? '') === $lang; })) throw new ZernioException(t('هذا القالب غير موجود على الرقم المختار.'), 404);
            $uses = wa_fresh(function () use ($z, $acc, $name, $lang) { return wa_template_uses($z, $acc, $name, $lang); });
            if ($uses) throw new ZernioException(t('القالب مستخدم في رسائل مجدولة أو سلاسل تعمل: %s. أوقفها أولًا.', wa_join(array_slice($uses, 0, 5))), 409);
            wa_delete_template($z, $acc, $name, $lang);
            log_activity('wa_template.delete', $name . ' ' . $lang);
            flash('success', t('حُذف القالب.'));
        } elseif ($action === 'create') {
            $_SESSION[$tplKey] = array_intersect_key($_POST, array_flip(['name', 'category', 'language', 'header', 'header_sample', 'body', 'body_samples', 'footer', 'btn']));
            if (!wa_once_take()) throw new ZernioException(t('أُرسل هذا النموذج من قبل. راجع القائمة قبل إنشاء قالب آخر.'), 409);
            $name = strtolower(trim((string)($_POST['name'] ?? '')));
            $category = strtoupper((string)($_POST['category'] ?? ''));
            $language = trim((string)($_POST['language'] ?? ''));
            [$errors, $components] = wa_template_build($_POST);
            if (!preg_match('/^[a-z][a-z0-9_]{0,511}$/', $name)) array_unshift($errors, t('اسم القالب يبدأ بحرف إنجليزي صغير، وفيه حروف صغيرة وأرقام و _ فقط.'));
            if (!in_array($category, ['MARKETING', 'UTILITY'], true)) $errors[] = t('اختر نوع القالب: تسويق أو خدمي.');
            if (!preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $language)) $errors[] = t('رمز اللغة غير صحيح. مثال: ar أو en_US.');
            if ($errors) throw new ZernioException(implode(' ', array_unique($errors)), 422);
            foreach (wa_fresh(function () use ($z, $acc) { return wa_templates($z, $acc); }) as $x) if (($x['name'] ?? '') === $name && ($x['language'] ?? '') === $language) throw new ZernioException(t('يوجد قالب بالاسم واللغة نفسيهما. غيّر الاسم.'), 409);
            $r = wa_create_template($z, ['accountId' => $acc, 'name' => $name, 'category' => $category, 'language' => $language, 'components' => $components]);
            unset($_SESSION[$tplKey]);
            log_activity('wa_template.create', $name);
            $st = strtoupper((string)($r['template']['status'] ?? 'PENDING'));
            flash($st === 'REJECTED' ? 'error' : 'success', $st === 'APPROVED' ? t('وافقت Meta على القالب، ويمكنك استخدامه الآن.') : ($st === 'REJECTED' ? t('رفضت Meta القالب. راجع السبب في بطاقته أدناه.') : t('أُرسل القالب إلى Meta للمراجعة.')));
        }
    } catch (ZernioException $ex) {
        flash('error', $ex->getMessage());
        if ($action === 'create') redirect(url('wa_templates', ['wa' => $acc, 'new' => 1]));
    }
    redirect($list);
}

$tabs = ['' => t('الكل'), 'APPROVED' => t('مقبولة'), 'PENDING' => t('قيد المراجعة'), 'REJECTED' => t('مرفوضة'), 'STOPPED' => t('متوقفة')];
$status = strtoupper((string)($_GET['status'] ?? ''));
if (!isset($tabs[$status])) $status = '';
$showNew = !empty($_GET['new']) && $canEdit;
$templates = []; $old = [];
if ($z && $acc && !$apiError) {
    try {
        $templates = wa_templates($z, $acc);
        if ($showNew) {
            $old = (array)($_SESSION[$tplKey] ?? []);
            // نسخة من قالب موجود (المقبول أو المرفوض لا يُعدّل): الاسم يتغير والنص يبقى
            if (!$old && is_string($_GET['copy'] ?? null)) foreach ($templates as $x) if (($x['name'] ?? '') . '|' . ($x['language'] ?? '') === $_GET['copy']) {
                $h = wa_component($x, 'header'); $bd = wa_component($x, 'body');
                $old = ['name' => mb_substr((string)$x['name'], 0, 500) . '_v2', 'category' => (string)($x['category'] ?? ''), 'language' => (string)$x['language'], 'header' => (string)($h['text'] ?? ''), 'header_sample' => (string)($h['example']['header_text'][0] ?? ''),
                    'body' => (string)($bd['text'] ?? ''), 'body_samples' => implode("\n", array_map('strval', (array)($bd['example']['body_text'][0] ?? []))), 'footer' => (string)(wa_component($x, 'footer')['text'] ?? ''), 'btn' => [], '_media' => $h && empty($h['text']) ? 1 : 0];
                foreach (array_slice((array)(wa_component($x, 'buttons')['buttons'] ?? []), 0, 3) as $bn) $old['btn'][] = ['type' => strtolower((string)($bn['type'] ?? '')), 'text' => (string)($bn['text'] ?? ''), 'value' => (string)($bn['url'] ?? $bn['phone_number'] ?? '')];
                break;
            }
        }
        if ($status !== '') $templates = array_values(array_filter($templates, function ($x) use ($status) { $s = strtoupper((string)($x['status'] ?? '')); return $status === 'STOPPED' ? in_array($s, ['PAUSED', 'DISABLED', 'PENDING_DELETION'], true) : ($status === 'PENDING' ? in_array($s, ['PENDING', 'IN_APPEAL'], true) : $s === $status); }));
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}
unset($_SESSION[$tplKey]);

render(t('قوالب واتساب'), 'wa_templates', function () use ($z, $accounts, $acc, $templates, $apiError, $status, $tabs, $showNew, $old, $canEdit) {
    if (!$z) { no_api_box(); return; }
    if ($apiError) { wa_error_state($apiError, url('wa_templates', array_filter(['wa' => $acc, 'status' => $status]))); return; }
    if (!$acc) { wa_no_account_box(); return; }
    wa_account_picker($accounts, $acc, 'wa_templates');
    $sb = wa_is_sandbox($accounts, $acc);
    if ($sb) { wa_sandbox_note(); $showNew = false; }
    $o = function ($k, $d = '') use ($old) { return is_string($old[$k] ?? $d) ? (string)($old[$k] ?? $d) : (string)$d; };
    $newBtn = $canEdit && !$sb ? '<a href="' . e(url('wa_templates', ['wa' => $acc, 'new' => 1])) . '" class="btn-primary">' . ui_icon('plus', 'w-4 h-4') . e(t('قالب جديد')) . '</a>' : '';
    ?>
    <div class="ui-head"><div><p><?= e(t('نصوص معتمدة من Meta تبدأ بها المحادثة مع العميل. تُستخدم في الرسائل الجماعية والمتتابعة.')) ?></p></div><?php pa_start(); ?><?= $newBtn ?><?php pa_end(); ?></div>
    <?php if (!$showNew): ?><nav class="ui-tabs" aria-label="<?= e(t('حالة القوالب')) ?>">
      <?php foreach ($tabs as $k => $l): ?><a <?= $status === $k ? 'class="on" aria-current="page"' : '' ?> href="<?= e(url('wa_templates', array_filter(['wa' => $acc, 'status' => $k]))) ?>"><?= e($l) ?></a><?php endforeach; ?>
    </nav><?php endif; ?>

    <?php if ($showNew): ?>
    <form method="post" data-no-ajax class="card p-5 mb-6 space-y-4" id="wa-tform">
      <?= csrf_field() ?><?= wa_once_field() ?>
      <input type="hidden" name="action" value="create"><input type="hidden" name="wa" value="<?= e($acc) ?>">
      <div class="flex items-start justify-between gap-3">
        <h2 class="font-semibold text-lg"><?= e(t('قالب جديد')) ?></h2>
        <a href="<?= e(url('wa_templates', ['wa' => $acc])) ?>" class="btn-ghost"><?= e(t('إلغاء')) ?></a>
      </div>
      <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-sm">
        <?= e(t('تراجع Meta القالب قبل استخدامه، وعادةً خلال 24 ساعة. لا يمكن تعديل القالب بعد إرساله من هنا، فراجعه جيدًا.')) ?>
      </div>
      <?php if (!empty($old['_media'])): ?><p class="text-sm text-ink-700 rounded-xl bg-ink-50 border border-ink-200 p-3"><?= e(t('القالب الأصلي يبدأ بصورة أو ملف، ولا تُنسخ هنا. النسخة الجديدة نصية فقط.')) ?></p><?php endif; ?>
      <div class="grid sm:grid-cols-3 gap-4">
        <label class="block"><span class="label"><?= e(t('اسم القالب')) ?></span>
          <input name="name" required maxlength="512" pattern="[a-z][a-z0-9_]*" title="<?= e(t('حروف إنجليزية صغيرة وأرقام و _ فقط')) ?>" dir="ltr" class="input font-mono" value="<?= e($o('name')) ?>" placeholder="order_update"></label>
        <label class="block"><span class="label"><?= e(t('النوع')) ?></span>
          <select name="category" class="input">
            <?php foreach (['MARKETING', 'UTILITY'] as $c): ?><option value="<?= $c ?>" <?= strtoupper($o('category', 'MARKETING')) === $c ? 'selected' : '' ?>><?= e(wa_category_label($c)) ?></option><?php endforeach; ?>
          </select></label>
        <label class="block"><span class="label"><?= e(t('اللغة')) ?></span>
          <input name="language" required dir="ltr" list="wa-langs" class="input font-mono" value="<?= e($o('language', 'ar')) ?>">
          <datalist id="wa-langs"><option value="ar"><option value="en"><option value="en_US"><option value="en_GB"><option value="fr"><option value="de"><option value="es"></datalist></label>
      </div>
      <p class="text-xs text-ink-500"><?= e(t('التسويق للعروض، والخدمي لتحديثات الطلبات والمواعيد. اكتب المتغيرات بالشكل {{1}} ثم {{2}}، وتُملأ لكل مستلم وقت الإرسال.')) ?></p>
      <div class="grid sm:grid-cols-2 gap-4">
        <label class="block"><span class="label"><?= e(t('العنوان (اختياري، نص)')) ?></span>
          <input name="header" maxlength="60" class="input" value="<?= e($o('header')) ?>"></label>
        <label class="block" id="wa-hs"><span class="label"><?= e(t('مثال لمتغير العنوان (إن وُجد)')) ?></span>
          <input name="header_sample" maxlength="60" class="input" value="<?= e($o('header_sample')) ?>"></label>
      </div>
      <label class="block"><span class="label flex justify-between"><span><?= e(t('نص الرسالة')) ?></span><span id="wa-tc" class="text-[11px] text-ink-500 tabular-nums" dir="ltr"></span></span>
        <textarea data-kb-snips data-ai="wa_template,improve" name="body" required maxlength="1024" rows="5" class="input" placeholder="<?= e(t('أهلًا {{1}}، شُحن طلبك رقم {{2}} وسيصلك قريبًا.')) ?>"><?= e($o('body')) ?></textarea></label>
      <?php if (can('ai.use')): ?><p class="text-xs text-ink-500 !mt-1"><?= e(t('أو اكتب وصفًا قصيرًا لما تريده، ثم اختر «صياغة قالب واتساب» من زر الذكاء الاصطناعي ليكتبه لك.')) ?></p><?php endif; ?>
      <label class="block" id="wa-bs"><span class="label"><?= e(t('أمثلة للمتغيرات (سطر لكل متغير بالترتيب)')) ?></span>
        <textarea name="body_samples" id="wa-samples" rows="2" class="input" placeholder="<?= e(t("أحمد\n12345")) ?>"><?= e($o('body_samples')) ?></textarea></label>
      <label class="block"><span class="label"><?= e(t('التذييل (اختياري)')) ?></span>
        <input name="footer" maxlength="60" class="input" value="<?= e($o('footer')) ?>"></label>
      <div>
        <span class="label"><?= e(t('الأزرار (اختياري، حتى 3)')) ?></span>
        <?php for ($i = 0; $i < 3; $i++): $ob = (array)($old['btn'][$i] ?? []); ?>
          <div class="wa-bt grid sm:grid-cols-3 gap-2 mt-2">
            <select name="btn[<?= $i ?>][type]" class="input !mt-0" aria-label="<?= e(t('نوع الزر %s', $i + 1)) ?>">
              <option value=""><?= e(t('- بدون -')) ?></option>
              <?php foreach (['quick_reply' => t('رد سريع'), 'url' => t('رابط'), 'phone_number' => t('اتصال')] as $k => $l): ?>
                <option value="<?= $k ?>" <?= ($ob['type'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select>
            <input name="btn[<?= $i ?>][text]" maxlength="25" class="input !mt-0" placeholder="<?= e(t('نص الزر')) ?>" aria-label="<?= e(t('نص الزر %s', $i + 1)) ?>" value="<?= e($ob['text'] ?? '') ?>">
            <input name="btn[<?= $i ?>][value]" dir="ltr" class="input !mt-0" placeholder="<?= e(t('الرابط أو الرقم')) ?>" aria-label="<?= e(t('رابط الزر %s أو رقمه', $i + 1)) ?>" value="<?= e($ob['value'] ?? '') ?>">
          </div>
        <?php endfor; ?>
      </div>
      <div><span class="label"><?= e(t('المعاينة بأمثلتك')) ?></span><div id="wa-tpv" class="rounded-xl bg-lime-50 border border-lime-200 p-3 text-sm whitespace-pre-line break-words" dir="auto" aria-live="polite"></div></div>
      <div id="wa-risk" class="hidden rounded-xl bg-amber-50 border border-amber-200 text-amber-900 p-3 text-sm" role="status"><b class="block mb-1"><?= e(t('قد ترفض Meta القالب للأسباب التالية')) ?></b><ul class="list-disc ps-5 space-y-1"></ul></div>
      <button class="btn-primary"><?= e(t('إرسال القالب للمراجعة')) ?></button>
    </form>
    <script<?= csp_nz() ?>>
    (function () {
      var EMPTY = <?= json_encode(t('اكتب نص الرسالة لترى شكلها هنا.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      var f = document.getElementById('wa-tform'), v = function (n) { return f.elements[n].value; }, pv = document.getElementById('wa-tpv');
      // الحقول التابعة تظهر عند الحاجة فقط، وما كُتب فيها يبقى ظاهرًا
      function need() {
        var hs = document.getElementById('wa-hs'), bs = document.getElementById('wa-bs'), hasVar = function (t) { return /\{\{\w+\}\}/.test(t); };
        hs.hidden = !hasVar(v('header')) && !v('header_sample').trim(); bs.hidden = !hasVar(v('body')) && !v('body_samples').trim();
        var L = [].slice.call(f.querySelectorAll('.wa-bt')); L.forEach(function (r, i) {
          var ty = r.querySelector('select').value, ins = r.querySelectorAll('input'), full = !!(ins[0].value + ins[1].value).trim();
          ins[0].hidden = !ty && !full; ins[1].hidden = (!ty || ty === 'quick_reply') && !ins[1].value.trim();
          r.hidden = i > 0 && !ty && !full && !L[i - 1].querySelector('select').value;
        });
      }
      function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
      var RK = <?= json_encode(['edge' => t('النص يبدأ أو ينتهي بمتغير.'), 'near' => t('متغيران متجاوران بلا كلمة بينهما.'), 'many' => t('المتغيرات كثيرة مقارنة بطول النص. أضف كلامًا ثابتًا يوضح الغرض.'), 'order' => t('المتغيرات غير مرقمة بالتسلسل من {{1}}.'), 'short' => t('في النص رابط مختصر. استخدم رابط موقعك الكامل.'), 'wame' => t('في النص رابط wa.me، وهو غير مقبول.'), 'priv' => t('النص يطلب بيانات حساسة مثل كلمة المرور أو رقم البطاقة.'), 'promo' => t('النوع «خدمي» وفي النص كلام تسويقي. غيّر النوع إلى «تسويق».'), 'lang' => t('لغة النص لا تطابق اللغة المختارة.'), 'loud' => t('علامات تعجب أو حروف كبيرة أو رموز تعبيرية كثيرة.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      function risks() { // قواعد Meta المعروفة: تنبيه فقط ولا يمنع الإرسال
        var b = v('body').trim(), all = [v('header'), b, v('footer')].join('\n'), vs = b.match(/\{\{\d+\}\}/g) || [], pl = b.replace(/\{\{\d+\}\}/g, ' '), w = pl.split(/\s+/).filter(function (x) { return /[\p{L}\d]/u.test(x); }).length, o = [], ar = (pl.match(/[\u0621-\u064a]/g) || []).length, en = (pl.match(/[a-z]/gi) || []).length, lg = v('language').trim().toLowerCase(), ns = vs.map(function (x) { return +x.replace(/\D/g, ''); }).filter(function (x, i, a) { return a.indexOf(x) === i; }).sort(function (a, c) { return a - c; });
        if (!b) return o;
        if (/^\{\{\d+\}\}|\{\{\d+\}\}[\s.,!؟?،]*$/.test(b)) o.push('edge');
        if (/\}\}\s*\{\{/.test(b)) o.push('near'); if (vs.length && w < vs.length * 3) o.push('many'); if (ns.some(function (x, i) { return x !== i + 1; })) o.push('order');
        if (/\b(bit\.ly|tinyurl\.com|t\.co|goo\.gl|cutt\.ly|is\.gd|rb\.gy|ow\.ly)\b/i.test(all)) o.push('short'); if (/\b(wa\.me|api\.whatsapp\.com)\b/i.test(all)) o.push('wame');
        if (/كلمة (المرور|السر)|رقم (البطاقة|بطاقتك|الهوية)|الرقم السري|\bcvv\b|password|card number|\bpin\b/i.test(all)) o.push('priv');
        if (v('category') === 'UTILITY' && /خصم|عرض خاص|عروض|تخفيض|مجان|لفترة محدودة|اشتر|تسوق|discount|\bsale\b|\boffer|free\b|limited time|\d+\s*[%٪]/i.test(all)) o.push('promo');
        if (ar + en > 12 && ((lg.indexOf('ar') === 0 && en > ar * 2) || (lg.indexOf('en') === 0 && ar > en * 2))) o.push('lang');
        if ((all.match(/!/g) || []).length > 3 || /\b[A-Z]{4,}(\s+[A-Z]{4,}){2}/.test(all) || (all.match(/\p{Extended_Pictographic}/gu) || []).length > 5) o.push('loud');
        return o;
      }
      function paint() {
        need(); var rk = risks(), rb = document.getElementById('wa-risk'), ul = rb.querySelector('ul'); ul.textContent = ''; rk.forEach(function (k) { var li = document.createElement('li'); li.textContent = RK[k]; ul.append(li); }); rb.classList.toggle('hidden', !rk.length);
        var sm = v('body_samples').split('\n'), fill = function (t, a) { return t.replace(/\{\{(\d+)\}\}/g, function (m, k) { return (a[k - 1] || '').trim() || m; }); };
        var txt = [fill(v('header'), [v('header_sample')]), fill(v('body'), sm), v('footer')].filter(function (x) { return x.trim(); }).join('\n\n');
        var bt = [].slice.call(f.querySelectorAll('.wa-bt')).filter(function (r) { return r.querySelector('select').value && r.querySelector('input').value.trim(); }).map(function (r) { return '<span class="block rounded-lg bg-white border border-lime-200 text-center text-xs font-medium py-1.5 mt-1">' + esc(r.querySelector('input').value.trim()) + '</span>'; }).join('');
        pv.innerHTML = (txt ? esc(txt) : '<span class="text-ink-600">' + esc(EMPTY) + '</span>') + (bt ? '<span class="block mt-2">' + bt + '</span>' : '');
        document.getElementById('wa-tc').textContent = v('body').length + ' / 1024';
      }
      f.addEventListener('input', paint); f.addEventListener('change', paint); paint();
    })();
    </script>
    <?php return; endif; ?>

    <?php if (!$templates): ?>
      <?php wa_state_box('file', $status !== '' ? t('لا توجد قوالب بهذه الحالة') : t('لا توجد قوالب بعد'), $status !== '' ? t('اختر حالة أخرى من الأعلى.') : t('أنشئ أول قالب، وبعد موافقة Meta تستخدمه في رسائلك الجماعية.'), $status !== '' ? '<a class="btn-ghost" href="' . e(url('wa_templates', ['wa' => $acc])) . '">' . e(t('كل القوالب')) . '</a>' : $newBtn); ?>
    <?php endif; ?>
    <?php if ($sb && $templates): ?><details class="wa-sbx"><summary class="btn-ghost cursor-pointer inline-flex mb-4"><?= e(t('عرض قوالب الرقم التجريبي (%s)', count($templates))) ?></summary><?php endif; ?>
    <?php if ($templates): $langs = array_values(array_unique(array_map(function ($x) { return (string)($x['language'] ?? ''); }, $templates))); $cats = array_values(array_unique(array_map(function ($x) { return strtoupper((string)($x['category'] ?? '')); }, $templates))); ?>
    <div class="flex flex-wrap items-center gap-2 mb-4" id="wa-tf">
      <div class="relative flex-1 min-w-[12rem] max-w-sm"><svg class="w-4 h-4 absolute top-1/2 -translate-y-1/2 start-3 text-ink-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/></svg><input type="search" id="wa-q" class="input !mt-0 !h-10 !py-0 ps-9 text-sm" dir="auto" aria-label="<?= e(t('ابحث في القوالب...')) ?>" placeholder="<?= e(t('ابحث في القوالب...')) ?>"></div>
      <div class="tb p-0.5 gap-0.5"><button type="button" data-cat="" aria-pressed="true" class="on h-8 px-3 rounded-lg text-xs bg-white shadow-sm text-ink-900 font-medium"><?= e(t('الكل')) ?></button><?php foreach ($cats as $c): ?><button type="button" data-cat="<?= e($c ?: '-') ?>" aria-pressed="false" class="h-8 px-3 rounded-lg text-xs text-ink-600 hover:bg-ink-100"><?= e(wa_category_label($c)) ?></button><?php endforeach; ?></div>
      <?php if (count($langs) > 1): ?><select id="wa-lang" aria-label="<?= e(t('اللغة')) ?>" class="input !mt-0 !h-10 !py-0 !w-auto text-sm" dir="ltr"><option value=""><?= e(t('كل اللغات')) ?></option><?php foreach ($langs as $l): ?><option><?= e($l) ?></option><?php endforeach; ?></select><?php endif; ?>
      <span class="text-xs text-ink-500 tabular-nums" id="wa-tn" dir="ltr" aria-live="polite"></span>
    </div>
    <?php endif; ?>
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4" id="wa-tgrid">
      <?php foreach ($templates as $tpl):
        $h = wa_component($tpl, 'header'); $b = wa_component($tpl, 'body'); $f = wa_component($tpl, 'footer'); $bt = wa_component($tpl, 'buttons'); ?>
        <div class="wa-tcard card p-4 flex flex-col transition hover:shadow-md" data-cat="<?= e(strtoupper((string)($tpl['category'] ?? '')) ?: '-') ?>" data-lang="<?= e($tpl['language'] ?? '') ?>" data-q="<?= e(mb_strtolower(($tpl['name'] ?? '') . ' ' . ($b['text'] ?? ''))) ?>">
          <div class="flex items-start justify-between gap-2 mb-2">
            <div class="min-w-0">
              <div class="font-mono font-semibold line-clamp-2 break-all" dir="ltr" title="<?= e($tpl['name'] ?? '') ?>"><?= e($tpl['name'] ?? '') ?></div>
              <div class="text-xs text-ink-500"><?= e(wa_category_label((string)($tpl['category'] ?? ''))) ?> · <span dir="ltr"><?= e($tpl['language'] ?? '') ?></span></div>
            </div>
            <?= wa_template_status_badge((string)($tpl['status'] ?? '')) ?>
          </div>
          <div class="rounded-xl p-3 flex-1" style="background:#e5ddd5;background-image:radial-gradient(rgba(0,0,0,.05) 1px,transparent 1px);background-size:14px 14px"><div class="rounded-lg rounded-tl-none bg-[#fff] shadow-sm px-3 py-2 text-[13px] text-[#112119] max-w-[95%]" dir="auto">
            <?php if ($h && !empty($h['text'])): ?><p class="font-semibold mb-1"><?= e($h['text']) ?></p>
            <?php elseif ($h): ?><?php $hf = strtolower((string)($h['format'] ?? '')); ?><p class="text-xs mb-1 inline-flex items-center gap-1 rounded px-2 py-1" style="color:#4A5A52;background:rgb(0 0 0/.05)"><?= ui_icon(['image' => 'image', 'video' => 'film'][$hf] ?? 'file', 'w-4 h-4') ?><?= e(['image' => t('صورة'), 'video' => t('فيديو'), 'document' => t('مستند'), 'location' => t('موقع')][$hf] ?? $hf) ?></p><?php endif; ?>
            <p class="wa-body whitespace-pre-line break-words"><?= preg_replace('/\{\{(\w+)\}\}/', '<span class="wt-var rounded px-1 text-[11px] font-mono">{{$1}}</span>', e($b['text'] ?? '')) ?></p>
            <?php if ($f && !empty($f['text'])): ?><p class="text-xs text-ink-500 mt-2"><?= e($f['text']) ?></p><?php endif; ?>
          </div>
            <?php if ($bt): ?><div class="grid gap-1 mt-1 max-w-[95%]"><?php foreach ($bt['buttons'] ?? [] as $x): ?><span class="rounded-lg bg-[#fff] shadow-sm text-center text-[12px] font-medium py-1.5" style="color:#0b7a4b"><?= e($x['text'] ?? ($x['type'] ?? '')) ?></span><?php endforeach; ?></div><?php endif; ?>
          </div>
          <?php $why = $tpl['rejected_reason'] ?? $tpl['rejectedReason'] ?? $tpl['rejection_reason'] ?? ''; if (strtoupper((string)($tpl['status'] ?? '')) === 'REJECTED'): $why = strtoupper(is_scalar($why) ? (string)$why : ''); $wl = ['INVALID_FORMAT' => t('تنسيق المتغيرات أو النص غير صحيح.'), 'TAG_CONTENT_MISMATCH' => t('النص لا يناسب نوع القالب أو لغته.'), 'INCORRECT_CATEGORY' => t('النص لا يناسب نوع القالب أو لغته.'), 'ABUSIVE_CONTENT' => t('رأت Meta أن المحتوى مسيء.'), 'PROMOTIONAL' => t('محتوى ترويجي في قالب غير تسويقي.'), 'SCAM' => t('رأت Meta أن المحتوى مضلل.')]; ?>
            <p class="text-xs text-red-700 mt-2"><?= e(t('سبب الرفض: %s', $wl[$why] ?? (in_array($why, ['', 'NONE'], true) ? t('لم توضحه Meta. راجعه في WhatsApp Manager.') : $why))) ?></p><?php endif; ?>
          <div class="wa-act flex flex-wrap items-center gap-x-0.5 gap-y-1 mt-3 text-xs">
            <?php if ($canEdit && strtoupper((string)($tpl['status'] ?? '')) === 'APPROVED'): ?><a href="<?= e(url('broadcasts', ['new' => 1, 'wa' => $acc, 'tpl' => ($tpl['name'] ?? '') . '|' . ($tpl['language'] ?? '')])) ?>" class="rounded-lg px-2 py-1 font-medium text-brand-700 hover:bg-brand-50"><?= e(t('استخدمه في حملة')) ?></a><?php endif; ?>
            <?php if ($newBtn && in_array(strtoupper((string)($tpl['category'] ?? '')), ['MARKETING', 'UTILITY'], true)): ?><a href="<?= e(url('wa_templates', ['new' => 1, 'wa' => $acc, 'copy' => ($tpl['name'] ?? '') . '|' . ($tpl['language'] ?? '')])) ?>" class="rounded-lg px-2 py-1 text-ink-600 hover:bg-ink-100"><?= e(t('نسخ وتعديل')) ?></a><?php endif; ?>
            <button type="button" class="wa-copy rounded-lg px-2 py-1 text-ink-600 hover:bg-ink-100"><?= e(t('نسخ النص')) ?></button>
          <?php if ($canEdit && !$sb && ($tpl['language'] ?? '') !== ''): ?>
          <form method="post" data-no-ajax class="ms-auto" data-confirm="<?= e(t('حذف القالب «%s» (%s) نهائيًا من واتساب؟ لا يمكن استرجاعه، وقد لا تستطيع استخدام الاسم نفسه لمدة 30 يومًا.', (string)($tpl['name'] ?? ''), (string)$tpl['language'])) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="wa" value="<?= e($acc) ?>">
            <input type="hidden" name="name" value="<?= e($tpl['name'] ?? '') ?>"><input type="hidden" name="language" value="<?= e($tpl['language'] ?? '') ?>">
            <button class="rounded-lg px-2 py-1 text-red-700 hover:bg-red-50" aria-label="<?= e(t('حذف %s', (string)($tpl['name'] ?? ''))) ?>"><?= e(t('حذف')) ?></button>
          </form>
          <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="text-center mt-4"><button type="button" id="wa-more" class="btn-ghost" hidden><?= e(t('عرض المزيد')) ?></button></div>
    <div id="wa-tempty" class="hidden card p-8 text-center text-sm text-ink-500"><?= e(t('لا توجد نتائج. غيّر البحث أو التصفية.')) ?></div>
    <?php if ($sb && $templates): ?></details><?php endif; ?>
    <script<?= csp_nz() ?>>
    (function () {
      var CP = <?= json_encode([t('نُسخ'), t('تعذّر النسخ')], JSON_UNESCAPED_UNICODE) ?>;
      var q = document.getElementById('wa-q'), lang = document.getElementById('wa-lang'), lim = 12, cat = '', cards = [].slice.call(document.querySelectorAll('.wa-tcard'));
      function apply() { var v = q ? q.value.trim().toLowerCase() : '', l = lang ? lang.value : '', n = 0; var mb = document.getElementById('wa-more'); cards.forEach(function (c) { var hit = (!v || c.dataset.q.indexOf(v) > -1) && (!cat || c.dataset.cat === cat) && (!l || c.dataset.lang === l); if (hit) n++; c.style.display = hit && n <= lim ? '' : 'none'; }); if (mb) mb.hidden = n <= lim; var tn = document.getElementById('wa-tn'); if (tn) tn.textContent = n + ' / ' + cards.length; var em = document.getElementById('wa-tempty'); if (em) em.classList.toggle('hidden', n > 0 || !cards.length); }
      if (q) q.addEventListener('input', apply); if (lang) lang.addEventListener('change', apply);
      document.querySelectorAll('#wa-tf [data-cat]').forEach(function (b) { b.addEventListener('click', function () { cat = b.dataset.cat; document.querySelectorAll('#wa-tf [data-cat]').forEach(function (x) { var on = x === b; ['on', 'bg-white', 'shadow-sm', 'text-ink-900', 'font-medium'].forEach(function (k) { x.classList.toggle(k, on); }); x.setAttribute('aria-pressed', on ? 'true' : 'false'); }); apply(); }); });
      document.addEventListener('click', function (e) { var b = e.target.closest('.wa-copy'); if (!b) return; var t = b.closest('.wa-tcard').querySelector('.wa-body'); if (b.dataset.l) return; b.dataset.l = b.textContent; var done = function (m) { b.textContent = m; setTimeout(function () { b.textContent = b.dataset.l; delete b.dataset.l; }, 1400); }; if (!navigator.clipboard) return done(CP[1]); navigator.clipboard.writeText(t ? t.textContent : '').then(function () { done(CP[0]); }, function () { done(CP[1]); }); });
      document.addEventListener('keydown', function (e) { if (e.key === '/' && q && !/INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) { e.preventDefault(); q.focus(); } });
      var mo = document.getElementById('wa-more'); if (mo) mo.addEventListener('click', function () { lim += 24; apply(); });
      apply();
    })();
    </script>
    <?php
});
