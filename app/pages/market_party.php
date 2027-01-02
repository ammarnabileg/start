<?php
/** ملف جهة حكومية أو شركة فائزة، من البيانات المرصودة على المنصة (app/modules/market_party.php) */
$k = in_str($_REQUEST, 'k', 10) === 'company' ? 'company' : 'agency'; $name = trim((string)preg_replace('/\s+/u', ' ', in_str($_REQUEST, 'n', 400)));
if ($name === '' || !taws_keys(taws_blank($name))) { flash('error', t('لم نجد هذا الاسم.')); redirect(url('tender_awards')); }
$isCo = $k === 'company'; $canT = $isCo && module_enabled('crm') && can('crm.view'); $canC = $isCo && module_enabled('competitors') && can('competitors.view') && can('competitors.manage'); // شرط الإضافة نفسه في صفحة المنافسين
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = in_str($_POST, 'action', 20);
    if ($a === 'target' && $canT) { try { $r = tg_add($name, false); flash('success', $r['dup'] ? t('هذه الشركة موجودة في الشركات المستهدفة.') : t('أُضيفت إلى الشركات المستهدفة.')); } catch (CrmException $e) { flash('error', $e->getMessage()); } } // بلا أي خدمة مدفوعة
    elseif ($a === 'rival' && $canC) { $r = comp_add((int)ws('id'), $name, in_str($_POST, 'url', 500)); if (isset($r['err'])) flash('error', $r['err']); else flash('success', t('أُضيفت إلى المنافسين.')); }
    else flash('error', t('ليس لديك صلاحية لهذا الإجراء.'));
    redirect(mp_url($k, $name));
}
$D = mp_data($k, $name);
$x = [$name]; foreach ($D['aw'] as $r) array_push($x, (string)$r['title'], (string)$r['client'], (string)$r['winner'], (string)$r['value_text']); foreach (array_merge($D['open'], $D['bids']) as $r) array_push($x, (string)$r['name'], (string)($r['agency'] ?? '')); foreach ($D['win'] as $w) $x[] = $w[0]; $x = array_merge($x, array_map('strval', array_keys($D['act'])));
$m = lang() === 'en' ? tnl_get(array_values(array_filter($x, 'strlen'))) : []; $T = fn($s) => $m[(string)$s] ?? (string)$s; // المترجم من قبل فقط، بلا طلب جديد
$known = 0; if ($canT) { $st = db()->prepare('SELECT id FROM crm_companies WHERE workspace_id = ? AND hidden = 0 AND LOWER(name) = LOWER(?) LIMIT 1'); $st->execute([(int)ws('id'), $name]); $known = (int)$st->fetchColumn(); }
render($T($name), 'market_party', function () use ($D, $T, $k, $name, $isCo, $canT, $canC, $known) {
    $nB = ($_GET['bids'] ?? '') === 'all' ? 500 : 20; $nA = count($D['aw']); $any = $nA || $D['seen'] || $D['part'];
    $list = function (string $h, array $rows, int $n, ?string $all = null) { echo '<section class="card p-0"><h2 class="mp-h">' . e($h) . ' <bdi class="badge">' . number_format($n) . '</bdi></h2><ul class="mp-l">'; foreach ($rows as [$u, $a, $b, $c]) echo '<li><a href="' . e($u) . '"><b dir="auto">' . e($a) . '</b><span><i dir="auto">' . e($b) . '</i>' . ($c !== '' ? '<em dir="auto">' . e($c) . '</em>' : '') . '</span></a></li>'; echo '</ul>' . ($all ? '<p class="mp-f">' . $all . '</p>' : '') . '</section>'; }; ?>
    <a class="link text-sm" href="<?= e(url('tender_awards')) ?>"><?= e(t('كل الترسيات')) ?></a>
    <header class="mp-top"><div class="min-w-0"><p class="text-sm text-ink-500"><?= e($isCo ? t('شركة') : t('جهة طارحة')) ?><?php foreach (array_slice($D['co'], 0, 6) as $c): ?> · <?= e(tnd_country_name($c, false)) ?><?php endforeach; ?></p></div>
      <div class="flex flex-wrap gap-2">
        <?php if (!$isCo && $D['seen']): ?><a class="btn-ghost" href="<?= e(url('tenders', ['all' => 1, 'q' => $name])) ?>"><?= ui_icon('search', 'w-4 h-4') ?><?= e(t('ابحث في المنافسات')) ?></a><?php endif; ?>
        <?php if ($canC): ?><button type="button" class="btn-ghost" id="mp-r"><?= ui_icon('eye', 'w-4 h-4') ?><?= e(t('تابعها كمنافس')) ?></button><?php endif; ?>
        <?php if ($canT): if ($known): ?><a class="btn-ghost" href="<?= e(url('crm', ['open' => $known])) ?>"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('ضمن الشركات المستهدفة')) ?></a><?php else: ?><form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="k" value="company"><input type="hidden" name="n" value="<?= e($name) ?>"><button class="btn-primary" name="action" value="target"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('أضفها إلى الشركات المستهدفة')) ?></button></form><?php endif; endif; ?>
      </div></header>
    <?php if (!$any): echo ui_empty(t('لا بيانات مرصودة بهذا الاسم'), t('قد تظهر عند وصول منافسات أو ترسيات جديدة.'), 'search'); return; endif;
    echo ui_kpis($isCo ? [[number_format($nA), t('ترسية رصدناها')], [number_format($D['part']), t('منافسة تقدّمت إليها')], [number_format($D['won']), t('فازت بها منها')], [number_format($D['wn']), t('جهة تعاقدت معها')]]
        : [[number_format(count($D['open'])), t('منافسة مفتوحة الآن')], [number_format($D['seen']), t('منافسة رصدناها')], [number_format($nA), t('ترسية رصدناها')], [$D['days'] === null ? '-' : act_days($D['days']), t('المدة المعتادة للتقديم')]]); ?>
    <p class="text-sm text-ink-500 mb-4"><?= e(t('هذه الأرقام مما رصدته المنصة من مصادرها، وليست كل نشاط هذه الجهة أو الشركة.')) ?></p>
    <div class="mp-g"><div class="grid gap-4 min-w-0">
      <?php if ($D['open']) $list(t('المفتوحة الآن'), array_map(fn($r) => [url('tenders', ['all' => 1, 'open' => (int)$r['id']]), $T($r['name']), $T($r['activity']), fmt_date($r['deadline'], 'd/m/Y')], array_slice($D['open'], 0, 20)), count($D['open']), count($D['open']) > 20 ? '<a class="link" href="' . e(url('tenders', ['all' => 1, 'q' => $name])) . '">' . e(t('عرض الكل')) . '</a>' : null);
      if ($D['aw']) $list(t('الترسيات'), array_map(function ($r) use ($T, $isCo) { $d = $r['awarded_at'] ?: $r['published_at']; $w = taws_blank($r[$isCo ? 'client' : 'winner']); $v = $T(taws_blank($r['value_text'])); return [url('tender_awards', ['id' => (int)$r['id']]), $T($r['title']), implode(' · ', array_filter([$T($w), $d ? fmt_date($d, $r['src'] === 'bahrain' ? 'm/Y' : 'd/m/Y') : ''])), lang() === 'en' ? str_replace('ر.س', 'SAR', taws_value_txt($v, false)) : $v]; }, array_slice($D['aw'], 0, 30)), $nA, $nA > 30 ? e(t('نعرض أحدث %s.', 30)) : null);
      if ($D['bids']) $list(t('منافسات تقدّمت إليها'), array_map(fn($r) => [url('tenders', ['all' => 1, 'open' => (int)$r['id']]), $T($r['name']), $T($r['agency']), $r['win'] ? t('رست عليه') : ''], array_slice($D['bids'], 0, $nB)), $D['part'], count($D['bids']) > $nB ? '<a class="link" href="' . e(url('market_party', ['k' => 'company', 'n' => $name, 'bids' => 'all'])) . '">' . e(t('عرض الكل')) . '</a>' : null); ?>
    </div><aside class="grid gap-4">
      <?php if ($D['win']) $list($isCo ? t('أكثر الجهات تعاقدًا معها') : t('أكثر الشركات فوزًا لديها'), array_map(fn($w) => [mp_url($isCo ? 'agency' : 'company', $w[0]), $T($w[0]), '', number_format($w[1])], $D['win']), $D['wn']); ?>
      <?php if ($D['act']): $mx = max($D['act']); ?><section class="card p-4"><h2 class="font-bold text-ink-900 mb-3"><?= e(t('أكثر الأنشطة طرحًا')) ?></h2><?php foreach ($D['act'] as $n => $c): ?><div class="mb-3 text-sm"><div class="flex justify-between gap-2"><span dir="auto"><?= e($T($n)) ?></span><b><?= number_format($c) ?></b></div><?= an_hbar($c, $mx) ?></div><?php endforeach; ?></section><?php endif; ?>
    </aside></div>
    <?php if ($canC): ?><dialog id="mp-d" class="mk-dlg" aria-labelledby="mp-dt"><form method="post" data-no-ajax class="p-6 grid gap-4"><?= csrf_field() ?><input type="hidden" name="k" value="company"><input type="hidden" name="n" value="<?= e($name) ?>">
      <h3 class="font-bold text-lg" id="mp-dt"><?= e(t('تابعها كمنافس')) ?></h3><p class="text-sm text-ink-500"><?= e(t('نحتاج موقعها الإلكتروني لمتابعة تغييراته.')) ?></p>
      <label class="block"><span class="label"><?= e(t('الموقع الإلكتروني')) ?></span><input class="input" name="url" dir="ltr" required placeholder="company.com"></label>
      <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" id="mp-x"><?= e(t('إلغاء')) ?></button><button class="btn-primary" name="action" value="rival"><?= e(t('إضافة')) ?></button></div></form></dialog>
    <script<?= csp_nz() ?>>(function () { var d = document.getElementById('mp-d'); document.getElementById('mp-r').onclick = function () { d.showModal(); }; document.getElementById('mp-x').onclick = function () { d.close(); }; })();</script><?php endif;
});
