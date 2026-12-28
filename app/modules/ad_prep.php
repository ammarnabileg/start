<?php
/** تجهيز الحملة قبل إطلاقها: قوالب بداية حسب النشاط، وقواعد السياسات، وموجز للطباعة والاعتماد */

/** قالب = [الاسم، أقل عمر، زوايا الإعلان [الاسم، العنوان، النص]]. ما بين القوسين [ ] يكمله المستخدم، ويمنع الإطلاق حتى يُكمل */
function abp_templates(?bool $en = null): array
{
    $en = $en ?? lang() === 'en'; $x = function (string $ar, string $e) use ($en) { return $en ? $e : $ar; };
    return [
        'b2b' => [$x('خدمات للشركات', 'Business services'), 25, [[$x('أصحاب القرار: المشكلة', 'Decision makers: the problem'), $x('[الخدمة] لشركتك', '[Service] for your company'), $x("هل يأخذ [المشكلة] من وقت فريقك؟\n[اسم الشركة] تتولى [الخدمة] من البداية إلى التسليم.\nاطلب عرض سعر واضحًا قبل أن تبدأ.", "Is [problem] taking your team's time?\n[Company] handles [service] from start to delivery.\nAsk for a clear quote before you begin.")],
            [$x('أصحاب القرار: الدليل', 'Decision makers: proof'), $x('كيف نعمل مع عملائنا', 'How we work with clients'), $x("عملنا مع [نوع العملاء] على [نتيجة حقيقية].\nنرسل لك خطة العمل والمدة والتكلفة كتابةً.\nتحدث مع مختص اليوم.", "We worked with [client type] on [real result].\nYou get the plan, timeline and cost in writing.\nTalk to a specialist today.")]]],
        'contract' => [$x('مقاولات وتشغيل وصيانة', 'Contracting and maintenance'), 28, [[$x('مشاريع جديدة', 'New projects'), $x('مقاول لمشروع [نوع المشروع]', 'Contractor for [project type]'), $x("ننفذ أعمال [النطاق] في [المدينة].\nالتصنيف: [درجة التصنيف].\nأرسل المخططات واستلم عرضًا مفصلًا.", "We deliver [scope] in [city].\nClassification: [grade].\nSend your drawings and get a detailed quote.")],
            [$x('عقود صيانة', 'Maintenance contracts'), $x('عقد صيانة لمنشأتك', 'Maintenance for your facility'), $x("فريق صيانة يغطي [المدينة].\nاستجابة خلال [المدة المتفق عليها].\nاطلب زيارة معاينة.", "A maintenance team covering [city].\nResponse within [agreed time].\nBook a site visit.")]]],
        'software' => [$x('برمجيات وتطبيقات', 'Software and apps'), 23, [[$x('تجربة المنتج', 'Try the product'), $x('جرّب [اسم المنتج]', 'Try [product]'), $x("أنجز [المهمة] دون [الطريقة القديمة].\nشاهد كيف يعمل على بياناتك قبل الاشتراك.\nاحجز عرضًا قصيرًا.", "Get [task] done without [old way].\nSee it work on your data before you subscribe.\nBook a short demo.")],
            [$x('مقارنة بالطريقة الحالية', 'Versus the current way'), $x('بديل أبسط من الجداول', 'Simpler than spreadsheets'), $x("كل [البيانات] في مكان واحد، ولكل موظف صلاحيته.\nيعمل بالعربية والإنجليزية.\nابدأ مع فريقك.", "All your [data] in one place, with access per employee.\nWorks in Arabic and English.\nStart with your team.")]]],
        'shop' => [$x('متجر إلكتروني', 'Online store'), 18, [[$x('المنتج الأكثر طلبًا', 'Best seller'), '[' . $x('اسم المنتج', 'Product name') . ']', $x("[أهم فائدة للمنتج].\nالسعر: [السعر].\nالتوصيل خلال [المدة].", "[Main product benefit].\nPrice: [price].\nDelivery within [time].")],
            [$x('ثقة الشراء', 'Buying confidence'), $x('اطلب واستلم في [المدينة]', 'Order and receive in [city]'), $x("ادفع عند الاستلام أو بالبطاقة.\nسياسة الاسترجاع: [السياسة].\nتسوق الآن.", "Pay on delivery or by card.\nReturns: [policy].\nShop now.")]]],
        'food' => [$x('مطاعم ومقاهٍ', 'Restaurants and cafés'), 18, [[$x('الزيارة', 'Visit'), $x('[اسم الطبق] في [الحي]', '[Dish] in [district]'), $x("يُحضَّر طازجًا كل يوم.\nنستقبلكم من [الساعة] إلى [الساعة].\nاحجز طاولتك.", "Freshly made every day.\nOpen from [time] to [time].\nBook your table.")],
            [$x('الطلب والتوصيل', 'Order and delivery'), $x('اطلب ونوصله إليك', 'Order, we deliver'), $x("[اسم الطبق] يصلك في [المدينة].\nالطلب من [رابط أو تطبيق].", "[Dish] delivered in [city].\nOrder from [link or app].")]]],
        'clinic' => [$x('عيادات ومراكز طبية', 'Clinics and medical centres'), 25, [[$x('الحجز', 'Booking'), $x('احجز موعدك في [العيادة]', 'Book at [clinic]'), $x("أطباء مرخصون في [التخصص].\nمواعيد [الأيام] في [الحي].\nاختر الوقت المناسب لك.", "Licensed doctors in [specialty].\nOpen [days] in [district].\nPick a time that suits you.")]]],
        'training' => [$x('تدريب وتعليم', 'Training and education'), 20, [[$x('المهارة', 'The skill'), $x('تعلّم [المهارة]', 'Learn [skill]'), $x("[عدد الساعات] ساعة مع [اسم المدرب].\nتطبيق عملي على [المشروع].\nالتسجيل مفتوح حتى [التاريخ].", "[Hours] hours with [trainer].\nHands-on work on [project].\nRegistration open until [date].")],
            [$x('تدريب الشركات', 'Corporate training'), $x('درّب فريقك على [المهارة]', 'Train your team on [skill]'), $x("برنامج يناسب مستوى فريقك.\nفي مقركم أو عن بعد.\nاطلب المحتوى والتكلفة.", "A programme that fits your team's level.\nOn site or remote.\nAsk for the outline and cost.")]]],
        'estate' => [$x('عقارات', 'Real estate'), 25, [[$x('الوحدات المتاحة', 'Available units'), $x('[نوع الوحدة] في [الحي]', '[Unit type] in [district]'), $x("المساحة: [المساحة].\nالسعر يبدأ من [السعر].\nرقم ترخيص الإعلان: [الرقم].\nاحجز معاينة.", "Area: [area].\nPrices from [price].\nAd licence number: [number].\nBook a viewing.")]]],
    ];
}
/** خانات القوالب الناقصة باللغتين: نبحث عنها بنصها، فلا نمنع قوسين كتبهما المستخدم بنفسه */
function abp_holes(): array
{
    static $o = null; if ($o !== null) return $o; $o = [];
    foreach ([true, false] as $l) if (preg_match_all('/\[[^\[\]\n"]+\]/u', json_encode(abp_templates($l), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $m)) foreach ($m[0] as $x) $o[$x] = 1;
    return $o = array_keys($o);
}
function abp_has_hole(array $ad): bool { $t = implode("\n", array_filter(array_merge([$ad['headline'] ?? '', $ad['body'] ?? ''], (array)($ad['headlines'] ?? []), (array)($ad['bodies'] ?? [])), 'is_string')); foreach (strpos($t, '[') === false ? [] : abp_holes() as $h) if (strpos($t, $h) !== false) return true; return false; }
function abp_apply(array $d, string $k): array
{
    $T = abp_templates()[$k] ?? null; if (!$T || empty($d['adSets'][0]['ads'][0])) return $d; $C = ab_caps((string)$d['platform']); $st = $d['adSets'][0]; $b0 = $st['ads'][0];
    $st['name'] = $T[0]; $st['targeting']['ageMin'] = $T[1]; $st['ads'] = [];
    foreach ($C['maxAdsPerSet'] === 1 || $C['multiAds'] === 'none' ? array_slice($T[2], 0, 1) : $T[2] as [$n, $h, $b]) { // زاويتان في المجموعة نفسها: مجموعتان بالجمهور نفسه تتنافسان
        $a = $b0; $a['id'] = 'a' . bin2hex(random_bytes(3)); $a['name'] = $n; $a['headline'] = $h; $a['body'] = $b; if (!in_array($a['cta'], $C['ctas'], true)) $a['cta'] = $C['ctas'][0] ?? 'LEARN_MORE'; $st['ads'][] = $a;
    }
    $d['adSets'] = [$st];
    return $d;
}
/** قواعد تنبيه لا منع: [تعبير، رسالة]. القرار النهائي للمنصة. سياق \p{L} بدل \b لأن الأخير لا يعرف العربية */
function abp_policy(): array
{
    $w = function (string $s) { return '(?<!\p{L})(?:' . $s . ')(?!\p{L})'; };
    return [
        [$w('قبل وبعد|يشفي|تشفي|يعالج نهائيا|بدون آثار جانبية|before and after|cures?|miracle|no side effects?'), t('إعلان صحي: المنصات ترفض صور قبل وبعد والوعد بالشفاء.')],
        [$w('أرباح يومية|ربح مضمون|دخل ثابت|اربح|ضاعف أموالك|guaranteed (?:returns?|income|profits?)|get rich|double your money'), t('وعد بربح: من أكثر أسباب الرفض. اذكر الخدمة دون وعد بعائد.')],
        [$w('قروض?|تمويل شخصي|بطاقات? ائتمان|loans?|credit cards?|mortgages?'), t('إعلان مالي: قد يحتاج ترخيصًا، وفئة خاصة في إعدادات الحملة لبعض الدول.')],
        [$w('وظائف|فرصة عمل|مطلوب موظف(?:ين|ات)?|نوظف|we(?:\'re| are) hiring|job openings?'), t('إعلان توظيف: قد يحتاج فئة خاصة في إعدادات الحملة، ولا يسمح بتحديد العمر أو الجنس في بعض الدول.')],
        [$w('سمنتك|وزنك الزائد|ديونك|مرضك|إعاقتك|your (?:weight|debt|disease|disability|depression)'), t('يخاطب صفة شخصية في القارئ. تحدث عن الخدمة لا عن حالته.')],
        ['[!؟?]{3,}|(?:\p{Lu}{4,}\s+){2,}\p{Lu}{4,}', t('علامات متكررة أو كلمات كاملة بأحرف كبيرة: تقلل القبول والثقة.')],
    ];
}
/** موجز الحملة: صفحة للطباعة والاعتماد. لا يُرسل شيئًا ولا يطلب شيئًا من المنصة */
function abp_brief(array $b): void
{
    $d = ab_show_media($b['data'], (int)ws('id')); $c = $d['campaign']; $cur = (string)$d['currency']; $gl = ab_strings()['goals'][$c['goal']][0] ?? $c['goal']; $er = array_values(array_unique(ab_errors($b['data'])));
    $ap = ada_on((int)ws('id')) ? ada_state(ada_last((int)ws('id'), (int)$b['id']), ada_fp($b['data'])) : null; $apL = ['' => t('لم يُطلب اعتمادها'), 'pending' => t('بانتظار الاعتماد'), 'approved' => t('معتمدة'), 'rejected' => t('لم تُعتمد'), 'stale' => t('تغيّرت بعد القرار')];
    $m = function (array $x) use ($cur) { return (float)$x['amount'] > 0 ? ads_money((float)$x['amount'], $cur) . ' ' . ($x['type'] === 'lifetime' ? t('إجمالي') : t('يومي')) : t('لم تُحدد'); };
    $when = trim(($c['startDate'] ? t('من %s', str_replace('T', ' ', (string)$c['startDate'])) : t('تبدأ عند تشغيلها')) . ' · ' . ($c['endDate'] ? t('إلى %s', str_replace('T', ' ', (string)$c['endDate'])) : t('بلا تاريخ نهاية')), ' ·');
    render(t('موجز الحملة'), 'ad_builder', function () use ($b, $d, $c, $cur, $gl, $er, $ap, $apL, $m, $when) { $nm = function ($l) { return implode(lang() === 'ar' ? '، ' : ', ', array_filter(array_map(function ($x) { return is_array($x) ? (string)($x['name'] ?? '') : (string)$x; }, (array)$l), 'strlen')); }; ?>
    <div class="space-y-5">
      <div class="ui-head"><p class="!mt-0"><?= e(t('كل ما ستطلقه في صفحة واحدة، لتراجعه أو ترسله للاعتماد.')) ?></p><div class="flex flex-wrap gap-2"><a class="btn-ghost" href="<?= e(url('ad_builder', ['id' => (int)$b['id']])) ?>"><?= ui_icon('pencil', 'w-4 h-4') ?><?= e(t('تعديل الحملة')) ?></a><button type="button" class="btn-primary" onclick="window.print()"><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('طباعة أو حفظ PDF')) ?></button></div></div>
      <article id="adr" class="card p-5 sm:p-8">
        <header class="adr-h"><div class="min-w-0"><p class="text-sm text-ink-600"><bdi><?= e((string)ws('name')) ?></bdi> · <?= e(ab_platform_label((string)$d['platform'])) ?> · <bdi><?= e((string)$d['accName']) ?></bdi></p><h2 class="text-xl font-bold text-ink-900 break-words" dir="auto"><?= e((string)$c['name']) ?></h2></div><?php if ($ap !== null): ?><p class="text-sm font-semibold text-ink-900"><?= e($apL[$ap] ?? '') ?></p><?php endif; ?></header>
        <?php $tot = ab_budgets($b['data']); $dy = ab_main_budget($b['data']); ?>
        <dl class="adr-k"><div><dt><?= e(t('هدف الحملة')) ?></dt><dd class="abp-s"><?= e($gl) ?></dd></div><div><dt><?= e(t('متوسط الإنفاق اليومي')) ?></dt><dd class="abp-s"><bdi><?= e($dy > 0 ? ads_money($dy, $cur) : '-') ?></bdi></dd></div><div><dt><?= e(t('المدة')) ?></dt><dd class="abp-s"><?= e($when) ?></dd></div></dl>
        <?php if ($er): ?><div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 p-4 text-sm"><b><?= e(t('ينقص قبل الإطلاق')) ?></b><ul class="list-disc ps-5 mt-1"><?php foreach (array_slice($er, 0, 12) as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <?php foreach ($d['adSets'] as $i => $s): $tg = $s['targeting']; $rows = [
            t('الأماكن') => $nm(array_merge(array_map('country_name', (array)($tg['countries'] ?? [])), $tg['regions'] ?? [], $tg['cities'] ?? [], $tg['pins'] ?? [])),
            t('العمر والجنس') => $tg['ageMin'] . '-' . $tg['ageMax'] . ' · ' . (['male' => t('رجال'), 'female' => t('نساء')][$tg['gender']] ?? t('الكل')),
            t('الاهتمامات') => $nm(array_merge($tg['interests'] ?? [], $tg['behaviors'] ?? [])), t('العمل') => $nm(array_merge($tg['workPositions'] ?? [], $tg['industries'] ?? [], $tg['seniorities'] ?? [], $tg['jobFunctions'] ?? [], $tg['skills'] ?? [])),
            t('جمهور مخصص') => !empty($tg['audienceId']) ? t('نعم') : '', t('الميزانية') => ($c['budgetLevel'] ?? '') === 'campaign' ? t('على مستوى الحملة: %s', $m((array)$c['budget'])) : $m((array)$s['budget'])]; ?>
        <section class="abp-set"><h3 dir="auto"><?= e($s['name'] ?: t('المجموعة %s', $i + 1)) ?></h3><dl><?php foreach ($rows as $k => $v) if ((string)$v !== ''): ?><div><dt><?= e($k) ?></dt><dd><?= e((string)$v) ?></dd></div><?php endif; ?></dl>
          <?php foreach ($s['ads'] as $a): $im = (string)($a['imageUrl'] ?: ($a['thumbnailUrl'] ?: ($a['cards'][0]['imageUrl'] ?? ($a['assets'][0] ?? '')))); ?><div class="abp-ad"><?php if (preg_match('#^(https://|index\.php|/)#', $im) && ($a['assetKind'] ?? '') !== 'video'): ?><img src="<?= e($im) ?>" alt="" loading="lazy"><?php else: ?><span><?= ui_icon($a['format'] === 'video' ? 'film' : 'image', 'w-6 h-6') ?></span><?php endif; ?><div class="min-w-0"><b dir="auto"><?= e($a['headline'] ?: t('بلا عنوان')) ?></b><p dir="auto"><?= nl2br(e((string)$a['body'])) ?></p><?php if ($a['linkUrl']): ?><small dir="ltr"><?= e((string)$a['linkUrl']) ?></small><?php endif; ?></div></div><?php endforeach; ?></section>
        <?php endforeach; ?>
        <footer class="text-xs text-ink-600 mt-5"><p><?= e(t('آخر تعديل: %s. الحملة تُنشأ متوقفة ولا تنفق حتى تشغّلها.', fmt_date((string)$b['updated_at'], 'Y-m-d H:i'))) ?></p></footer>
      </article>
    </div><?php });
}
