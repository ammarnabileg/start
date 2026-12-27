<?php
/** أجزاء العرض المشتركة بين «الردود التلقائية» و«المحادثات التلقائية»: شكل واحد للصف والمفتاح والحالات والسجل */

/** JSON آمن داخل وسم script */
function au_json($v): string
{
    return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE);
}

/** مفتاح تشغيل/إيقاف: يعمل بلوحة المفاتيح، واسمه مقروء لقارئ الشاشة */
function au_switch(string $attrs, bool $on, string $label): string
{
    return '<input type="checkbox" role="switch" ' . $attrs . ' class="sr-only peer" aria-label="' . e($label) . '"' . ($on ? ' checked' : '') . '>'
        . '<span class="au-sw w-9 h-5 rounded-full bg-ink-300 peer-checked:bg-lime-500 transition relative after:absolute after:top-0.5 after:start-0.5 after:w-4 after:h-4 after:rounded-full after:bg-[#fff] after:shadow after:transition peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span>';
}

function wf_status_badge(string $s): string
{
    $labels = ['active' => t('يعمل'), 'paused' => t('متوقف'), 'draft' => t('مسودة')];
    $cls = ['active' => 'bg-lime-100 text-lime-700', 'paused' => 'bg-amber-100 text-amber-800'][$s] ?? 'bg-ink-100 text-ink-600';
    return '<span class="au-badge rounded-md px-1.5 py-0.5 font-medium ' . $cls . '">' . e($labels[$s] ?? t('حالة أخرى')) . '</span>';
}

/** حالة فراغ أو خطأ من الطبقة الموحدة */
function au_state(string $icon, string $title, string $text = '', string $actions = '', bool $error = false): string
{
    return '<div class="ds-state' . ($error ? ' ds-state--error' : '') . '"' . ($error ? ' role="alert"' : '') . '><span class="ds-state-ico" aria-hidden="true">' . ui_icon($icon, 'w-7 h-7') . '</span><span class="ds-state-title">' . e($title) . '</span>'
        . ($text !== '' ? '<span class="ds-state-text">' . e($text) . '</span>' : '') . ($actions !== '' ? '<span class="ds-state-actions">' . $actions . '</span>' : '') . '</div>';
}

/** أتمتة تعليقات (من المزوّد أو قاعدة محلية) -> صف موحّد */
function au_row_rule(array $it, string $sel = ''): array
{
    $dm = ($it['trigger'] ?? '') === 'dm'; $id = (string)($it['id'] ?? $it['_id'] ?? ''); $s = (array)($it['stats'] ?? []); $kw = array_map('strval', (array)($it['keywords'] ?? []));
    return ['id' => $id, 'st' => !empty($it['isActive']) ? 'active' : 'paused', 'kind' => $dm ? 'msg' : 'cmt', 'href' => url('automations', ['id' => $id]), 'url' => 'index.php?p=automations', 'platform' => (string)($it['platform'] ?? ''),
        'name' => (string)($it['name'] ?? ''), 'kw' => $kw, 'ai' => !empty($it['ai']) || !empty($it['dmAi']), 'sel' => $sel !== '' && $sel === $id,
        'where' => trim((string)($it['accountName'] ?? '')) !== '' ? (string)$it['accountName'] : platform_label((string)($it['platform'] ?? '')), 'scope' => $dm ? t('الرسائل الخاصة') : (!empty($it['platformPostId']) ? t('منشور واحد') : t('كل المنشورات')),
        'runs' => (int)($s['triggered'] ?? 0), 'dms' => (int)($s['dmsSent'] ?? 0), 'fails' => (int)($s['dmsFailed'] ?? 0)];
}

/** محادثة تلقائية من المزوّد -> صف موحّد */
function au_row_flow(array $w, string $sel = ''): array
{
    $id = (string)($w['id'] ?? $w['_id'] ?? ''); $steps = (int)($w['nodeCount'] ?? count((array)($w['nodes'] ?? [])));
    return ['id' => $id, 'st' => (string)($w['status'] ?? 'draft'), 'kind' => 'msg', 'href' => url('workflows', ['id' => $id]), 'url' => 'index.php?p=workflows', 'platform' => (string)($w['platform'] ?? ''),
        'name' => (string)($w['name'] ?? ''), 'kw' => null, 'ai' => false, 'sel' => $sel !== '' && $sel === $id, 'where' => trim((string)($w['accountName'] ?? '')) !== '' ? (string)$w['accountName'] : platform_label((string)($w['platform'] ?? '')),
        'scope' => $steps ? t('الخطوات: %s', $steps) : t('الرسائل الخاصة'), 'runs' => (int)($w['totalStarted'] ?? 0), 'dms' => null, 'fails' => 0];
}

function au_row_html(array $r): string
{
    $on = $r['st'] === 'active'; $kw = (array)($r['kw'] ?? []);
    $q = implode(' ', array_merge([$r['name'], $r['where'], platform_label($r['platform']), $r['kind'] === 'msg' ? t('رسالة') : t('تعليق')], $kw));
    $h = '<div class="au-item relative border-b border-ink-100 transition ' . ($r['sel'] ? 'bg-brand-50/70' : 'hover:bg-ink-50') . '" data-id="' . e($r['id']) . '" data-on="' . ($on ? 1 : 0) . '" data-st="' . e($r['st']) . '" data-kind="' . $r['kind'] . '" data-url="' . e($r['url']) . '" data-q="' . e(acr_norm($q)) . '">';
    if ($r['sel']) $h .= '<span class="absolute inset-y-0 start-0 w-1 bg-brand-600 rounded-e"></span>';
    $h .= '<a href="' . e($r['href']) . '"' . ($r['sel'] ? ' aria-current="true"' : '') . ' class="flex gap-3 p-3.5 pe-16"><span class="au-ico relative shrink-0 w-10 h-10 rounded-xl flex items-center justify-center" aria-hidden="true">' . ui_icon($r['kind'] === 'msg' ? 'chat' : 'zap', 'w-5 h-5')
        . '<span class="absolute -bottom-1 -end-1">' . platform_icon($r['platform'], 'w-[16px] h-[16px]', 'badge') . '</span></span><span class="block flex-1 min-w-0">'
        . '<span class="flex items-center gap-2"><span class="au-name text-sm font-medium text-ink-900 truncate" dir="auto">' . e($r['name']) . '</span>' . wf_status_badge($r['st']) . '</span>'
        . '<span class="flex flex-wrap items-center gap-1 mt-1.5"><span class="au-kind ' . $r['kind'] . '">' . e($r['kind'] === 'msg' ? t('رسالة') : t('تعليق')) . '</span>';
    if ($r['ai']) $h .= '<span class="au-tag bg-brand-50 text-brand-700">' . e(t('ذكاء اصطناعي')) . '</span>';
    foreach (array_slice($kw, 0, 4) as $k) $h .= '<span class="au-tag bg-ink-100 text-ink-600" dir="auto">' . e($k) . '</span>';
    if (count($kw) > 4) $h .= '<span class="au-tag text-ink-500" dir="ltr">+' . (count($kw) - 4) . '</span>';
    if ($r['kw'] !== null && !$kw) $h .= '<span class="au-tag bg-amber-50 text-amber-800">' . e($r['kind'] === 'msg' ? t('أي رسالة') : t('أي تعليق')) . '</span>';
    $h .= '</span><span class="block text-xs text-ink-500 mt-1.5 truncate"><bdi>' . e($r['where']) . '</bdi> · ' . e($r['scope']) . '</span>'
        . '<span class="flex flex-wrap items-center gap-3 mt-1 text-xs text-ink-500 tabular-nums"><span>' . e(t('التشغيل: %s', number_format($r['runs']))) . '</span>'
        . ($r['dms'] !== null ? '<span>' . e(t('رسائل خاصة: %s', number_format($r['dms']))) . '</span>' : '') . ($r['fails'] ? '<span class="text-red-600">' . e(t('فشل: %s', number_format($r['fails']))) . '</span>' : '') . '</span></span></a>'
        . '<label class="absolute top-4 end-3.5 inline-flex cursor-pointer">' . au_switch('data-au-toggle', $on, t('تشغيل «%s»', $r['name'])) . '</label></div>';
    return $h;
}

/** سجل التشغيل: [الاسم، الوارد، الرد، الحالة، الوقت ISO] */
function au_log_html(array $l): string
{
    [$lb, $k] = acr_status_label((string)$l['st']); $c = ['ok' => 'bg-lime-100 text-lime-700', 'bad' => 'bg-red-100 text-red-700', 'mute' => 'bg-ink-100 text-ink-600'][$k];
    return '<li class="au-run rounded-xl border ' . ($k === 'bad' ? 'border-red-200' : 'border-ink-200') . ' p-2.5" data-bad="' . ($k === 'bad' ? 1 : 0) . '"><div class="flex items-center gap-2"><b class="text-xs text-ink-900 truncate flex-1" dir="auto">' . e($l['who'] !== '' ? $l['who'] : t('عميل')) . '</b><span class="au-tag ' . $c . '">' . e($lb) . '</span></div>'
        . ($l['in'] !== '' ? '<p class="text-xs text-ink-600 mt-1 line-clamp-2" dir="auto">' . e($l['in']) . '</p>' : '')
        . ($l['out'] !== '' ? ($k === 'bad' ? '<details class="mt-1 text-xs text-red-700"><summary class="cursor-pointer">' . e(t('سبب الفشل')) . '</summary><p class="mt-1 break-words" dir="auto">' . e($l['out']) . '</p></details>' : '<p class="au-out text-xs text-ink-800 mt-1 line-clamp-2" dir="auto"><span class="text-ink-500">' . e($l['st'] === 'handoff' ? t('السبب:') : t('الرد:')) . '</span> ' . e($l['out']) . '</p>') : '')
        . '<p class="text-xs text-ink-500 mt-1">' . e(fmt_date($l['at'], 'd/m h:i A')) . '</p></li>';
}

/** رقم هاتف العميل لا يظهر كاملًا في السجل */
function au_mask(string $s): string
{
    if (!preg_match('/^\+?[\d\s\-()]{8,}$/', $s)) return $s;
    $d = preg_replace('/\D/', '', $s); return '••••' . substr($d, -4);
}

/** الصفحة ونصوص الاختصارات المشتركة بين السكربتين */
function au_keys(): array
{
    return [['j k', t('الرد التلقائي التالي / السابق')], ['n', t('رد تلقائي جديد')], ['/', t('البحث')], ['t', t('تشغيل / إيقاف المحددة')], ['Ctrl S', t('حفظ')], ['?', t('الاختصارات')]];
}

/** شريط البحث والحالة + زر الاختصارات */
function au_toolbar(array $states): string
{
    $h = '<div class="flex flex-wrap items-center gap-2 mb-4"><div class="relative flex-1 min-w-[14rem] max-w-md"><span class="absolute top-1/2 -translate-y-1/2 start-3 text-ink-400" aria-hidden="true">' . ui_icon('search', 'w-4 h-4') . '</span>'
        . '<input type="search" id="au-q" class="input !mt-0 !h-10 !py-0 ps-9 text-sm" aria-label="' . e(t('ابحث في الردود التلقائية')) . '" placeholder="' . e(t('ابحث بالاسم أو الكلمة أو الحساب')) . '" dir="auto"></div><div class="tb p-0.5 gap-0.5" id="au-f" role="group" aria-label="' . e(t('الحالة')) . '">';
    foreach ($states as $k => [$l, $n]) $h .= '<button type="button" data-f="' . $k . '" aria-pressed="' . ($k === 'all' ? 'true' : 'false') . '" class="h-9 px-3 rounded-lg text-xs">' . e($l) . ' <span class="tabular-nums text-ink-500" data-n="' . $k . '">' . $n . '</span></button>';
    return $h . '</div><button type="button" id="au-help" class="tb w-10 justify-center text-sm font-semibold text-ink-500" aria-label="' . e(t('اختصارات لوحة المفاتيح')) . '" title="' . e(t('اختصارات لوحة المفاتيح')) . '">?</button></div>';
}

/** تبويبات النوع (التعليقات / الرسائل) */
function au_kind_tabs(int $c, int $m): string
{
    $h = '<div class="ui-tabs" id="au-k" role="group" aria-label="' . e(t('نوع الرد')) . '">';
    foreach (['all' => [t('كل الأنواع'), $c + $m], 'cmt' => [t('على التعليقات'), $c], 'msg' => [t('على الرسائل الخاصة'), $m]] as $k => [$l, $n]) $h .= '<button type="button" data-k="' . $k . '" class="' . ($k === 'all' ? 'on' : '') . '" aria-pressed="' . ($k === 'all' ? 'true' : 'false') . '">' . e($l) . ' <span class="tabular-nums text-ink-500">' . $n . '</span></button>';
    return $h . '</div>';
}

function au_kpis(array $k): string
{
    $h = '<div class="ui-kpis">'; foreach ($k as [$v, $l]) $h .= '<div class="ui-kpi"><b><bdi dir="ltr">' . e(is_int($v) ? number_format($v) : $v) . '</bdi></b><span>' . e($l) . '</span></div>';
    return $h . '</div>';
}
