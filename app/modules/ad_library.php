<?php
/** مكتبة الإعلانات العامة (LinkedIn وMeta): بحث في إعلانات أي معلن. قراءة فقط، ولا تمس حساب المستخدم */

/** ما تحتاجه البطاقة، بشكل واحد للمكتبتين */
function adlib_row(array $a, string $pf): array
{
    $u = function ($x) { return is_string($x) && preg_match('~^https://~i', $x) ? $x : ''; }; $s = function ($x) { return is_scalar($x) ? trim((string)$x) : ''; };
    $day = function ($x) { if (is_numeric($x) && $x > 0) return gmdate('Y-m-d', (int)($x / 1000)); return is_string($x) && preg_match('~^\d{4}-\d\d-\d\d~', $x) ? substr($x, 0, 10) : ''; };
    if ($pf === 'linkedin') {
        $d = (array)($a['details'] ?? []); $v = (array)($d['advertiser'] ?? []); $st = (array)($d['adStatistics'] ?? []); $im = (array)($st['totalImpressions'] ?? []); $tg = [];
        foreach ((array)($d['adTargeting'] ?? []) as $x) { $in = array_values(array_filter(array_map($s, (array)($x['includedSegments'] ?? [])), 'strlen')); if ($in && $s($x['facetName'] ?? '') !== '') $tg[] = [$s($x['facetName']), implode(lang() === 'ar' ? '، ' : ', ', array_slice($in, 0, 4)) . (count($in) > 4 ? ' +' . (count($in) - 4) : '')]; }
        return ['who' => $s($v['advertiserName'] ?? ''), 'whoUrl' => $u($v['advertiserUrl'] ?? ''), 'payer' => $s($v['adPayer'] ?? ''), 'url' => $u($a['adUrl'] ?? ''), 'type' => $s($d['type'] ?? ''), 'from' => $day($st['firstImpressionAt'] ?? null), 'to' => $day($st['latestImpressionAt'] ?? null),
            'imp' => isset($im['from'], $im['to']) ? number_format((int)$im['from']) . ' - ' . number_format((int)$im['to']) : '', 'reach' => 0, 'tg' => array_slice($tg, 0, 4), 'head' => '', 'body' => '', 'img' => '', 'video' => false, 'n' => 0, 'dest' => '', 'pfs' => []];
    }
    $m = array_values(array_filter((array)($a['media'] ?? []), 'is_array')); $f = $m[0] ?? []; $vd = ($f['type'] ?? '') === 'video';
    return ['who' => $s($a['page_name'] ?? ''), 'whoUrl' => ctype_digit($s($a['page_id'] ?? '')) ? 'https://www.facebook.com/' . $s($a['page_id']) : '', 'payer' => '', 'url' => $u($a['ad_library_url'] ?? '') ?: $u($a['ad_snapshot_url'] ?? ''), 'type' => '', 'from' => $day($a['ad_delivery_start_time'] ?? null), 'to' => $day($a['ad_delivery_stop_time'] ?? null),
        'imp' => '', 'reach' => (int)($a['eu_total_reach'] ?? 0), 'tg' => [], 'head' => $s($a['ad_creative_link_titles'][0] ?? ''), 'body' => $s($a['ad_creative_bodies'][0] ?? ''), 'img' => $vd ? $u($f['thumbnail_url'] ?? '') : $u($f['url'] ?? ''), 'video' => $vd, 'n' => count($m), 'dest' => $u($a['destination_urls'][0] ?? ''), 'pfs' => array_slice(array_map($s, (array)($a['publisher_platforms'] ?? [])), 0, 4)];
}

/** نوع إعلان LinkedIn باسم مفهوم */
function adlib_type(string $t): string
{
    $m = ['SPONSORED_STATUS_UPDATE' => t('منشور ممول'), 'SPONSORED_VIDEO' => t('فيديو'), 'SPONSORED_UPDATE_CAROUSEL' => t('بطاقات متتابعة'), 'SPONSORED_INMAILS' => t('رسالة ممولة'), 'SPONSORED_MESSAGE' => t('رسالة ممولة'), 'TEXT_AD' => t('إعلان نصي'), 'SPOTLIGHT' => t('إعلان مميز'), 'SPONSORED_UPDATE_NATIVE_DOCUMENT' => t('مستند'), 'SPONSORED_UPDATE_EVENT' => t('فعالية')];
    return $m[$t] ?? '';
}

/** بحث واحد. النتيجة تُحفظ ساعة في الجلسة، لأن حصة مكتبة Meta مشتركة بين كل الشركات. @return array{rows:array,after:string,total:int} */
/** دول تعيد Meta إعلاناتها التجارية: الاتحاد الأوروبي وبريطانيا. البحث بلا دولة لا يعيد شيئًا، فنرسل القائمة كاملة */
function adlib_eu(): array { return ['GB', 'DE', 'FR', 'ES', 'IT', 'NL', 'BE', 'SE', 'AT', 'DK', 'FI', 'IE', 'PT', 'PL', 'GR', 'CZ', 'RO', 'HU', 'BG', 'HR', 'SK', 'SI', 'LT', 'LV', 'EE', 'LU', 'CY', 'MT']; }

/** إعلان واحد بدل نسخ متطابقة: المعلن والنص والصورة نفسها. x عدد النسخ المختلفة */
function adlib_unique(array $rows): array
{
    $seen = []; $o = [];
    foreach ($rows as $a) {
        if ($a['url'] !== '') { if (isset($seen[$a['url']])) continue; $seen[$a['url']] = 1; }
        $k = $a['head'] . $a['body'] === '' ? '#' . count($o) : md5($a['who'] . '|' . $a['head'] . '|' . $a['body']); // LinkedIn بلا نص: كل إعلان وحده
        if (isset($o[$k])) { $o[$k]['x']++; if ($o[$k]['img'] === '') $o[$k]['img'] = $a['img']; $o[$k]['reach'] = max($o[$k]['reach'], $a['reach']); if ($a['from'] !== '' && ($o[$k]['from'] === '' || $a['from'] < $o[$k]['from'])) $o[$k]['from'] = $a['from']; } else $o[$k] = $a + ['x' => 1];
    }
    return array_values($o);
}

function adlib_search(Zernio $z, string $pf, string $acc, string $by, string $q, string $cc, string $st, string $after): array
{
    $w = (int)ws('id'); $key = md5(json_encode([$w, $pf, $acc, $by, $q, $cc, $st, $after])); $c = $_SESSION['adlib'][$key] ?? null; if ($c && $c['at'] > time() - 3600) return $c['r'];
    if (throttle_count('adlib', (string)$w, 60) >= 15) throw new RuntimeException(t('بحثت الشركة 15 مرة في الساعة الأخيرة، وهذا هو الحد. حاول بعد قليل.'));
    throttle_hit('adlib', (string)$w);
    $p = $pf === 'linkedin' ? ['accountId' => $acc, ($by === 'who' ? 'advertiser' : 'q') => $q] : ['platform' => 'meta', 'q' => $q, 'searchType' => $by === 'who' ? 'KEYWORD_EXACT_PHRASE' : 'KEYWORD_UNORDERED', 'status' => $st, 'includeMedia' => 'true'];
    if ($cc !== '') $p['countries'] = $cc; elseif ($pf === 'meta') $p['countries'] = implode(',', adlib_eu()); if ($after !== '') $p['after'] = $after;
    try { $r = $z->request('GET', '/v1/ads/library', $p + ['limit' => 24]); }
    catch (ZernioException $e) {
        $s = (int)($e->status ?? 0); error_log('ad library ' . $s . ': ' . $e->getMessage());
        if ($s === 429) throw new RuntimeException(t('مكتبة الإعلانات عليها طلبات كثيرة الآن. حاول بعد ساعة.'));
        if ($s === 503) throw new RuntimeException(t('مكتبة Meta لا ترد الآن. حاول بعد قليل، أو ابحث في موقعها.'));
        if (in_array($s, [403, 501], true)) throw new RuntimeException(t('مكتبة الإعلانات غير متاحة لهذا الحساب الآن.'));
        if ($s === 409 || $s === 401) throw new RuntimeException(t('ربط الحساب يحتاج إلى تجديد. أعد ربطه من التكاملات.'));
        if ($s === 400) throw new RuntimeException(t('لم تقبل المكتبة هذا البحث. جرّب كلمات أخرى.'));
        throw $e;
    }
    $o = ['rows' => adlib_unique(array_map(function ($a) use ($pf) { return adlib_row($a, $pf); }, array_values(array_filter((array)($r['data'] ?? []), 'is_array')))), 'after' => is_scalar($r['paging']['after'] ?? null) ? (string)$r['paging']['after'] : '', 'total' => (int)($r['paging']['total'] ?? 0)];
    $_SESSION['adlib'] = array_slice([$key => ['at' => time(), 'r' => $o]] + (array)($_SESSION['adlib'] ?? []), 0, 6, true); return $o;
}

function adlib_render(?Zernio $z, ?string $err): void
{
    $g = function ($k, $n = 100) { return mb_substr(trim(is_string($_GET[$k] ?? null) ? $_GET[$k] : ''), 0, $n); };
    $li = []; if ($z && !$err) try { foreach (ads_connections($z) as $c) if (in_array($c['platform'] ?? '', ['linkedin', 'linkedinads'], true)) $li[] = (string)$c['_id']; } catch (ZernioException $e) { $err = ads_err($e); }
    $pf = in_array($g('lib'), ['linkedin', 'meta'], true) ? $g('lib') : ($li ? 'linkedin' : 'meta'); $q = $g('q'); $by = $g('by') === 'word' ? 'word' : 'who'; $st = $g('st') === 'ALL' ? 'ALL' : 'ACTIVE'; $cc = strtoupper($g('cc', 2));
    $ccs = array_merge(array_keys(countries()), ['GB', 'DE', 'FR', 'ES', 'IT', 'NL', 'US']); $ccs = $pf === 'meta' ? adlib_eu() : array_values(array_unique($ccs)); if (!in_array($cc, $ccs, true)) $cc = ''; $r = null; $need = $pf === 'linkedin' && !$li && !$err;
    if ($q !== '' && $z && !$err && !$need) try { $r = adlib_search($z, $pf, $li[0] ?? '', $by, $q, $cc, $st, $g('after', 500)); } catch (Exception $e) { $err = ads_err($e); }
    $u = function (array $x = []) use ($pf, $q, $by, $st, $cc) { return url('ad_builder', array_filter($x + ['view' => 'library', 'lib' => $pf, 'q' => $q, 'by' => $by === 'word' ? 'word' : '', 'cc' => $cc, 'st' => $pf === 'meta' && $st === 'ALL' ? 'ALL' : ''], 'strlen')); };
    $names = []; if (module_enabled('competitors') && can('competitors.view') && function_exists('comp_list')) foreach (comp_list() as $c) if (empty($c['is_self'])) $names[] = (string)$c['name'];
    $off = $pf === 'meta' ? 'https://www.facebook.com/ads/library/?' . http_build_query(['active_status' => $st === 'ALL' ? 'all' : 'active', 'ad_type' => 'all', 'country' => $cc ?: ws_country(), 'media_type' => 'all', 'search_type' => $by === 'who' ? 'keyword_exact_phrase' : 'keyword_unordered', 'q' => $by === 'who' && $q !== '' ? '"' . $q . '"' : $q])
        : 'https://www.linkedin.com/ad-library/search?' . http_build_query(array_filter([$by === 'who' ? 'accountOwner' : 'keyword' => $q, 'countries' => $cc]));
    render(t('مكتبة الإعلانات'), 'ads', function () use ($err, $r, $pf, $q, $by, $st, $cc, $ccs, $need, $u, $names, $off, $g) { ?>
    <div class="space-y-5">
      <div class="ui-head"><p class="!mt-0"><?= e(t('ابحث في إعلانات أي شركة، لتعرف ماذا يعلن منافسوك.')) ?></p><div class="flex flex-wrap gap-2"><a class="btn-ghost" href="<?= e(url('ad_builder')) ?>"><?= ui_icon('megaphone', 'w-4 h-4') ?><?= e(t('عرض الحملات')) ?></a></div></div>
      <nav class="ui-tabs" aria-label="<?= e(t('المكتبة')) ?>"><?php foreach (['linkedin' => 'LinkedIn', 'meta' => t('Facebook وInstagram')] as $k => $l): ?><a href="<?= e($u(['lib' => $k, 'st' => ''])) ?>"<?= $k === $pf ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>
      <form method="get" class="card p-4 adl-f" role="search"><input type="hidden" name="p" value="ad_builder"><input type="hidden" name="view" value="library"><input type="hidden" name="lib" value="<?= e($pf) ?>">
        <label class="adl-q"><span class="label"><?= e(t('اسم الشركة أو الكلمة')) ?></span><input type="search" name="q" class="input" dir="auto" maxlength="100" required value="<?= e($q) ?>" placeholder="<?= e(t('مثال: اسم منافس')) ?>"></label>
        <label><span class="label"><?= e(t('ابحث في')) ?></span><select name="by" class="input"><option value="who"><?= e($pf === 'meta' ? t('العبارة كما هي') : t('اسم المعلن')) ?></option><option value="word"<?= $by === 'word' ? ' selected' : '' ?>><?= e($pf === 'meta' ? t('الكلمات بأي ترتيب') : t('كلمات الإعلان')) ?></option></select></label>
        <label><span class="label"><?= e(t('الدولة')) ?></span><select name="cc" class="input"><option value=""><?= e($pf === 'meta' ? t('أوروبا وبريطانيا') : t('كل الدول')) ?></option><?php foreach ($ccs as $c): ?><option value="<?= e($c) ?>"<?= $c === $cc ? ' selected' : '' ?>><?= e(country_name($c)) ?></option><?php endforeach; ?></select></label>
        <?php if ($pf === 'meta'): ?><label><span class="label"><?= e(t('الحالة')) ?></span><select name="st" class="input"><option value="ACTIVE"><?= e(t('نشطة الآن')) ?></option><option value="ALL"<?= $st === 'ALL' ? ' selected' : '' ?>><?= e(t('كل الحالات')) ?></option></select></label><?php endif; ?>
        <button class="btn-primary justify-center"><?= ui_icon('search', 'w-4 h-4') ?><?= e(t('ابحث')) ?></button></form>
      <?php if ($names): ?><div class="flex flex-wrap items-center gap-2 !mt-3 text-xs text-ink-600"><span><?= e(t('من قائمة منافسيك')) ?></span><?php foreach (array_slice($names, 0, 8) as $n): ?><a class="btn-ghost !py-1 !px-3 text-xs" href="<?= e($u(['q' => $n, 'by' => ''])) ?>"><bdi><?= e($n) ?></bdi></a><?php endforeach; ?></div><?php endif; ?>
      <p class="text-xs text-ink-600 !mt-3"><?= e($pf === 'meta' ? t('تعرض Meta هنا إعلانات المعلنين التي وصلت إلى أوروبا أو بريطانيا خلال آخر سنة فقط. إعلان يظهر في الخليج أو مصر وحدهما تجده في موقع المكتبة نفسه.') : t('إعلانات LinkedIn منذ يونيو 2023، وتبقى سنة بعد آخر ظهور. الظهور والجمهور يُذكران للإعلانات التي وصلت إلى أوروبا فقط.')) ?>
        <?php if ($q !== ''): ?> <a class="link" href="<?= e($off) ?>" target="_blank" rel="noopener noreferrer"><?= e($pf === 'meta' ? t('ابحث في موقع مكتبة Meta') : t('ابحث في موقع مكتبة LinkedIn')) ?></a><?php endif; ?></p>
      <?php if ($err) error_box($err); ?>
      <?php if ($need): ?><?= ui_empty(t('اربط حساب LinkedIn أولًا'), t('البحث في مكتبة LinkedIn يحتاج إلى حساب LinkedIn مربوط بهذه الشركة.'), 'link', can('accounts.view') ? '<a class="btn-primary" href="' . e(url('accounts')) . '">' . e(t('صفحة الحسابات')) . '</a>' : '') ?>
      <?php elseif ($r && !$r['rows']): ?><?= ui_empty(t('لم نجد إعلانات بهذا البحث'), $by === 'who' ? t('جرّب الاسم كما يظهر على صفحة الشركة، أو ابحث بكلمات الإعلان.') : t('جرّب كلمة أقصر أو دولة أخرى.'), 'search') ?>
      <?php elseif ($r): ?>
        <?php if ($r['total']): ?><p class="text-sm text-ink-700"><?= e(t('عدد النتائج: %s', number_format($r['total']))) ?></p><?php endif; ?>
        <div class="adg"><?php foreach ($r['rows'] as $a): $nm = $a['who'] !== '' ? $a['who'] : t('معلن غير معروف'); ?>
          <article class="card adg-c"><?php if ($pf === 'meta'): ?><div class="adg-i"><?= ui_icon($a['video'] ? 'film' : 'image', 'w-8 h-8') ?><?php if ($a['img'] !== ''): ?><img src="<?= e($a['img']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()"><?php endif; ?><?php if ($a['video'] || $a['n'] > 1): ?><span class="adg-k"><?= e($a['video'] ? t('فيديو') : t('%s بطاقات', $a['n'])) ?></span><?php endif; ?></div><?php endif; ?>
            <div class="adg-b"><h3 dir="auto"><?php if ($a['url'] !== ''): ?><a href="<?= e($a['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($nm) ?></a><?php else: ?><?= e($nm) ?><?php endif; ?></h3>
              <?php if ($a['head'] !== '' || $a['body'] !== ''): ?><p dir="auto" class="adg-t"><?= $a['head'] !== '' ? '<b>' . e($a['head']) . '</b> ' : '' ?><?= e(mb_substr($a['body'], 0, 300)) ?></p><?php endif; ?>
              <?php if (($a['x'] ?? 1) > 1): ?><p class="text-xs text-ink-600"><?= e(t('%s نسخ من هذا الإعلان', $a['x'])) ?></p><?php endif; ?><dl class="adl-d"><?php if (($ty = adlib_type($a['type'])) !== ''): ?><div><dt><?= e(t('النوع')) ?></dt><dd><?= e($ty) ?></dd></div><?php endif; ?>
                <?php if ($a['from'] !== ''): ?><div><dt><?= e(t('بدأ')) ?></dt><dd dir="ltr"><?= e($a['from']) ?></dd></div><?php endif; ?><?php if ($a['to'] !== ''): ?><div><dt><?= e(t('آخر ظهور')) ?></dt><dd dir="ltr"><?= e($a['to']) ?></dd></div><?php endif; ?>
                <?php if ($a['imp'] !== ''): ?><div><dt><?= e(t('مرات الظهور')) ?></dt><dd dir="ltr"><?= e($a['imp']) ?></dd></div><?php endif; ?><?php if ($a['reach']): ?><div><dt><?= e(t('الوصول في أوروبا')) ?></dt><dd><?= e(number_format($a['reach'])) ?></dd></div><?php endif; ?>
                <?php if ($a['payer'] !== '' && $a['payer'] !== $a['who']): ?><div class="w"><dt><?= e(t('الجهة الدافعة')) ?></dt><dd dir="auto"><?= e($a['payer']) ?></dd></div><?php endif; ?>
                <?php foreach ($a['tg'] as $x): ?><div class="w"><dt dir="auto"><?= e($x[0]) ?></dt><dd dir="auto"><?= e($x[1]) ?></dd></div><?php endforeach; ?>
                <?php if ($a['dest'] !== ''): ?><div class="w"><dt><?= e(t('يوجّه إلى')) ?></dt><dd dir="ltr" class="truncate"><?= e((string)parse_url($a['dest'], PHP_URL_HOST)) ?></dd></div><?php endif; ?></dl></div></article>
        <?php endforeach; ?></div>
        <?php if ($r['after'] !== '' || $g('after', 500) !== ''): ?><nav class="ads-pg" aria-label="<?= e(t('صفحات النتائج')) ?>"><?php if ($g('after', 500) !== ''): ?><a href="<?= e($u()) ?>"><?= e(t('من البداية')) ?></a><?php endif; ?><?php if ($r['after'] !== ''): ?><a href="<?= e($u(['after' => $r['after']])) ?>"><?= e(t('التالي')) ?></a><?php endif; ?></nav><?php endif; ?>
      <?php endif; ?>
    </div>
    <?php }, ['full' => true]);
}

/** هل المعلن هو المنافس نفسه؟ الاسم كلمات كاملة، أو الإعلان يوجّه إلى موقعه. البحث بالاسم يعيد معلنين آخرين */
function adlib_same(array $a, array $names, string $host): bool
{
    $n = function ($x) { return ' ' . trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string)$x))) . ' '; };
    $h = preg_replace('/^www\./', '', strtolower((string)parse_url((string)$a['dest'], PHP_URL_HOST))); if ($host !== '' && ($h === $host || substr($h, -strlen($host) - 1) === '.' . $host)) return true;
    $w = $n($a['who']); if (trim($w) === '') return false;
    foreach ($names as $x) { $k = $n($x); if (trim($k) !== '' && ($w === $k || (mb_strlen(trim($k)) >= 4 && strpos($w, $k) === 0))) return true; }
    return false;
}
/** إعلانات منافس من مكتبتي Meta وLinkedIn كما في صفحة مكتبة الإعلانات. تُحفظ 12 ساعة، ولا تقرأ لوحة أخرى رصيدًا */
function adlib_competitor(array $c, bool $force = false): array
{
    $cid = (int)$c['id']; $key = 'ca_libr_' . $cid; $old = json_decode((string)setting($key, ''), true) ?: null; $pid = (string)setting('ca_pid_' . $cid, '');
    $st = db()->prepare("SELECT page_name FROM competitor_ads WHERE competitor_id = ? AND page_name <> '' ORDER BY id DESC LIMIT 1"); $st->execute([$cid]);
    $names = array_values(array_unique(array_filter([(string)$st->fetchColumn(), trim((string)$c['name'])], 'strlen'))); $sig = md5(json_encode([$pid, $names, (string)$c['url']]));
    if ($old && ($old['sig'] ?? '') === $sig && ($old['at'] ?? 0) > time() - ($force ? (($old['linkedin']['err'] ?? '') === 'noacc' ? 0 : 600) : 43200)) return $old;
    $w = (int)ws('id'); $host = preg_replace('/^www\./', '', strtolower((string)parse_url((string)$c['url'], PHP_URL_HOST))); $o = ['at' => time(), 'sig' => $sig, 'day' => fmt_date('now', 'd/m h:i A'), 'meta' => ['rows' => [], 'err' => ''], 'linkedin' => ['rows' => [], 'err' => '']]; $bad = false;
    $err = null; $z = zernio_or_null($err); if (!$z) { foreach (['meta', 'linkedin'] as $k) $o[$k]['err'] = $err ?: t('مكتبة الإعلانات غير متاحة لهذا الحساب الآن.'); return $o; }
    if (throttle_count('adlib', (string)$w, 60) >= 15) { if ($old) return $old; foreach (['meta', 'linkedin'] as $k) $o[$k]['err'] = t('بحثت الشركة 15 مرة في الساعة الأخيرة، وهذا هو الحد. حاول بعد قليل.'); return $o; }
    $acc = ''; try { foreach (ads_connections($z) as $x) if (in_array($x['platform'] ?? '', ['linkedin', 'linkedinads'], true)) { $acc = (string)$x['_id']; break; } } catch (Throwable $e) { $bad = true; }
    $ask = ['meta' => ['platform' => 'meta', 'status' => 'ALL', 'includeMedia' => 'true', 'countries' => implode(',', adlib_eu())] + ($pid !== '' ? ['pageIds' => $pid] : ['q' => $names[0] ?? '', 'searchType' => 'KEYWORD_EXACT_PHRASE'])];
    if ($acc !== '') $ask['linkedin'] = ['accountId' => $acc, 'advertiser' => $names[0] ?? '']; else $o['linkedin']['err'] = $bad ? t('ربط الحساب يحتاج إلى تجديد. أعد ربطه من التكاملات.') : 'noacc';
    foreach ($ask as $k => $q) {
        throttle_hit('adlib', (string)$w);
        try { $rows = adlib_unique(array_map(function ($a) use ($k) { return adlib_row($a, $k); }, array_values(array_filter((array)($z->request('GET', '/v1/ads/library', $q + ['limit' => 24])['data'] ?? []), 'is_array'))));
            if ($k !== 'meta' || $pid === '') $rows = array_filter($rows, function ($a) use ($names, $host) { return adlib_same($a, $names, $host); });
            $o[$k]['rows'] = array_values(array_map(function ($a) { $a['body'] = mb_substr($a['body'], 0, 600); $a['host'] = preg_replace('/^www\./', '', (string)parse_url($a['dest'], PHP_URL_HOST)); return $a; }, $rows)); }
        catch (Throwable $e) { $bad = true; error_log('adlib competitor ' . $k . ': ' . $e->getMessage()); $o[$k]['err'] = $e instanceof ZernioException && (int)($e->status ?? 0) === 429 ? t('مكتبة الإعلانات عليها طلبات كثيرة الآن. حاول بعد ساعة.') : t('لم ترد المكتبة الآن. حاول بعد قليل.'); if ($old && !empty($old[$k]['rows'])) $o[$k]['rows'] = $old[$k]['rows']; }
    }
    if (!$bad) save_setting($key, json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    return $o;
}
/** للعرض: أسماء الأنواع والرسائل بلغة المستخدم الحالي لا بلغة من بحث أولًا */
function adlib_competitor_view(array $o): array
{
    foreach (['meta', 'linkedin'] as $k) { if ($o[$k]['err'] === 'noacc') $o[$k]['err'] = t('البحث في مكتبة LinkedIn يحتاج إلى حساب LinkedIn مربوط بهذه الشركة.'); foreach ($o[$k]['rows'] as &$a) $a['kind'] = adlib_type($a['type']); unset($a); }
    unset($o['sig']); return $o;
}
