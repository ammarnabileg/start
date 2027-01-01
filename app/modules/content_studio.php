<?php
/* محرر تصميم المنشور: ما يلزمه ليفتح التصميم كما هو في الصورة النهائية، ونصوص واجهته */

/** قالب المنشور الفعلي وعنوانه وخطه */
function cst_start(?array $p, array $it): array
{
    if (!$p) return []; $o = cpl_opts($p); $tv = is_array($it['txt_opts'] ?? null) ? $it['txt_opts'] : []; $mode = (string)(($tv['design_mode'] ?? null) ?: ($o['design_mode'] ?? 'photo'));
    $h = trim((string)(($tv['headline'] ?? '') ?: $it['headline'])); $raw = (int)(($it['media_raw'] ?: $it['media_ids'])[0] ?? 0); if ($mode === 'ai' && $raw && crf_of($raw)) $mode = 'photo';
    return ['mode' => $mode, 'layout' => $mode === 'layout' ? cst_layout($o, $tv, $h, $raw) : 'full', 'headline' => $h, 'font' => (string)($o['font'] ?? 'auto')];
}

/** القالب نفسه الذي اختاره cpl_render_layout لهذه الصورة */
function cst_layout(array $o, array $tv, string $head, int $raw): string
{
    $l = (string)($tv['layout'] ?? $o['layout'] ?? 'auto'); $k = array_values(array_diff(array_keys(cpl_layouts()), ['auto'])); if (in_array($l, $k, true)) return $l;
    $h = trim((string)preg_replace(['/\s*[|｜]\s*/u', '/\s+/u'], [' ', ' '], str_replace(['«', '»'], '', $head)));
    return $k[(crc32($h . '|' . $raw) % count($k) + count($k)) % count($k)];
}

/** تصميم يدوي تحل محله صورة جديدة: ينتقل إلى النسخ السابقة ولا يضيع */
function cst_keep_doc(int $id): void
{
    $q = db()->prepare('SELECT design_doc, design_doc_hist FROM cp_items WHERE id = ?'); $q->execute([$id]); $r = $q->fetch(); $d = trim((string)($r['design_doc'] ?? '')); if ($d === '') return;
    $h = json_decode((string)($r['design_doc_hist'] ?? ''), true) ?: []; array_unshift($h, ['t' => time(), 'doc' => $d]);
    db()->prepare('UPDATE cp_items SET design_doc_hist = ? WHERE id = ?')->execute([json_encode(array_slice($h, 0, 8), JSON_UNESCAPED_UNICODE), $id]);
}

/** تغيّر العنوان بعد توليد الصورة: يُطبع من جديد حين نكتبه نحن، وإلا يُنبَّه المستخدم */
function cst_head_changed(array $old, array &$new): array
{
    if ($old['headline'] === $new['headline'] || $new['fmt'] !== 'image' || !$new['media_ids']) return [];
    $p = cpl_plan($new['plan_id']); $tv = is_array($new['txt_opts']) ? $new['txt_opts'] : []; if (!$p) return [];
    if ((string)(($tv['design_mode'] ?? null) ?: (cpl_opts($p)['design_mode'] ?? '')) === 'ai' && !crf_of((int)($new['media_raw'][0] ?? 0))) return ['warn' => t('حُفظ العنوان. الصورة ما زالت بالعنوان السابق لأنه مرسوم داخلها، فأعد توليدها أو عدّلها من «صمّم».')];
    if (!empty($new['has_doc'])) return ['warn' => t('حُفظ العنوان. للصورة تصميم عدّلته بيدك، فغيّر العنوان فيه من «صمّم».')];
    if (isset($tv['headline'])) { unset($tv['headline']); db()->prepare('UPDATE cp_items SET txt_opts = ? WHERE id = ?')->execute([$tv ? json_encode($tv, JSON_UNESCAPED_UNICODE) : null, $new['id']]); }
    try { $n = cpl_recompose((int)$new['id']); if ($n) return ['item' => array_diff_key($n, []) + $new]; } catch (Throwable $e) { return ['warn' => t('حُفظ العنوان، وتعذّر تحديث الصورة. افتح «صمّم» واحفظه من هناك.')]; }
    return [];
}

function cst_words(): array
{
    return [
        'title' => t('تصميم المنشور'),
        'undo' => t('تراجع'),
        'redo' => t('إعادة'),
        'vers' => t('النسخ السابقة'),
        'dl' => t('تنزيل الصورة'),
        'save' => t('حفظ'),
        'saving' => t('جارٍ الحفظ…'),
        'close' => t('إغلاق'),
        'tpl' => t('القوالب'),
        'text' => t('النص'),
        'photo' => t('صورة'),
        'logo' => t('الشعار'),
        'add' => t('إضافة'),
        'layers' => t('الطبقات'),
        'tplH' => t('اختر شكلًا، وينتقل إليه عنوانك وصورتك وشعارك. ألوان النص تتغير حسب الخلفية.'),
        'tplAi' => t('النص مرسوم داخل هذه الصورة. اختر «الصورة وحدها» لإبقائها، أو قالبًا لإضافة عنوان فوقها.'),
        't_full' => t('صورة كاملة'),
        't_photo_top' => t('صورة وعنوان'),
        't_brand_footer' => t('شريط سفلي'),
        't_top_band' => t('شريط علوي'),
        't_side_card' => t('بطاقة جانبية'),
        't_overlay_panel' => t('لوحة زجاجية'),
        't_arch' => t('قوس'),
        't_none' => t('الصورة وحدها'),
        'scrim' => t('التظليل خلف العنوان'),
        'addT' => t('أضف نصًا'),
        'font' => t('الخط'),
        'size' => t('الحجم'),
        'w4' => t('رفيع'),
        'w7' => t('عريض'),
        'w9' => t('ثقيل'),
        'aR' => t('يمين'),
        'aC' => t('وسط'),
        'aL' => t('يسار'),
        'aT' => t('أعلى'),
        'aM' => t('وسط رأسي'),
        'aB' => t('أسفل'),
        'color' => t('اللون'),
        'autoC' => t('تلقائي حسب الخلفية'),
        'other' => t('لون آخر'),
        'keyW' => t('كلمة مميزة'),
        'none' => t('بدون'),
        'fx' => t('التأثير'),
        'f_none' => t('بدون'),
        'f_shadow' => t('ظل'),
        'f_outline' => t('حدود'),
        'f_sticker' => t('ملصق'),
        'f_3d' => t('مجسّم'),
        'f_gold' => t('ذهبي'),
        'f_glow' => t('توهج'),
        'plate' => t('خلفية النص'),
        'pBrand' => t('لون الهوية'),
        'pDark' => t('داكنة'),
        'pLight' => t('فاتحة'),
        'lh' => t('المسافة بين الأسطر'),
        'op' => t('الوضوح'),
        'pickT' => t('اضغط على أي نص في الصورة لتعديله، أو انقره مرتين لتكتب فوقه مباشرة.'),
        'photoH' => t('اسحب الصورة داخل إطارها، أو كبّرها لتختار الجزء الظاهر.'),
        'moveP' => t('حرّك الصورة'),
        'zoomP' => t('تكبير الصورة'),
        'fitP' => t('ملء الإطار'),
        'flip' => t('قلب'),
        'swap' => t('صورة أخرى'),
        'br' => t('السطوع'),
        'co' => t('التباين'),
        'sa' => t('تشبع الألوان'),
        'noLogo' => t('لا يوجد شعار في ملف الشركة. أضفه من قاعدة المعرفة ليظهر هنا.'),
        'addL' => t('أضف الشعار'),
        'logoC' => t('لون الشعار'),
        'lAuto' => t('تلقائي'),
        'lOrig' => t('الأصلي'),
        'lWhite' => t('أبيض'),
        'lDark' => t('داكن'),
        'logoH' => t('التلقائي يغيّر الأجزاء التي لا تظهر على الخلفية، ويبقي ألوان هويتك.'),
        'place' => t('المكان'),
        'delL' => t('إزالة الشعار من التصميم'),
        'addI' => t('أضف صورة'),
        'shapes' => t('الأشكال'),
        's_rect' => t('مستطيل'),
        's_round' => t('مستطيل بزوايا دائرية'),
        's_circle' => t('دائرة'),
        's_line' => t('خط'),
        's_ring' => t('حلقة'),
        's_pill' => t('كبسولة'),
        'pickS' => t('اختر شكلًا لإضافته، ثم غيّر لونه وحجمه.'),
        'pic' => t('صورة مضافة'),
        'head' => t('العنوان'),
        'shape' => t('شكل'),
        'shapeBg' => t('خلفية القالب'),
        'fw' => t('إلى الأمام'),
        'bw' => t('إلى الخلف'),
        'dup' => t('تكرار'),
        'lock' => t('قفل'),
        'unlock' => t('فتح القفل'),
        'show' => t('إظهار'),
        'hide' => t('إخفاء'),
        'zin' => t('تكبير'),
        'zout' => t('تصغير'),
        'zfit' => t('ملء الشاشة'),
        'newT' => t('اكتب هنا'),
        'headD' => t('اكتب العنوان'),
        'draftQ' => t('لديك تعديلات سابقة لم تُحفظ على هذا التصميم.'),
        'draftY' => t('استرجعها'),
        'draftN' => t('تجاهلها'),
        'draftK' => t('أبقينا تعديلاتك مسودة في هذا المتصفح. لم تتغير صورة المنشور.'),
        'verOk' => t('هذه نسخة سابقة. احفظ لاعتمادها.'),
        'outQ' => t('جزء من النص يخرج من الصورة ولن يظهر كاملًا. هل تحفظ على أي حال؟'),
        'lowQ' => t('لون النص قريب من لون الخلفية وقد لا يُقرأ. هل تحفظ على أي حال؟'),
        'saveAny' => t('احفظ'),
        'saved' => t('حُفظ التصميم.'),
        'noSave' => t('لم يُحفظ التصميم. تعديلاتك باقية هنا، فأعد المحاولة.'),
        'err' => t('تعذّر تنفيذ الطلب. حاول مرة أخرى.'),
        'errO' => t('تعذّر فتح الصورة. تأكد من وجودها في المكتبة ثم أعد المحاولة.'),
        'del' => t('حذف'),
    ];
}
