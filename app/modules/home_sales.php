<?php
/** «المبيعات والتوقع والخريطة» في الرئيسية وشاشة العرض. الأرقام من سجل العملاء والصفقات والمنافسات، والتوقع متوسط آخر أسابيع مكتملة */
function hs_cities(): array
{
    static $m = null; if ($m !== null) return $m; $m = [];
    foreach (explode('|', 'الرياض,Riyadh,24.71,46.68,SA|مكة المكرمة,Makkah;Mecca;مكة,21.39,39.86,SA|جدة,Jeddah;Jiddah,21.49,39.19,SA|الطائف,Taif;At Taif,21.27,40.42,SA|المدينة المنورة,Medina;Madinah;Al Madinah;المدينة,24.47,39.61,SA|ينبع,Yanbu,24.09,38.06,SA|القصيم,Qassim;Al Qassim;بريدة;Buraydah;Buraidah,26.33,43.97,SA|الشرقية,Eastern Province;الدمام;Dammam;Ad Dammam,26.43,50.10,SA|الخبر,Khobar;Al Khobar;الظهران;Dhahran,26.28,50.21,SA|الجبيل,Jubail;Al Jubail,27.00,49.66,SA|الأحساء,Al Ahsa;Hofuf;Al Hufuf;الهفوف,25.38,49.59,SA|حفر الباطن,Hafar Al Batin,28.43,45.96,SA|عسير,Asir;أبها;Abha;خميس مشيط;Khamis Mushait,18.22,42.51,SA|تبوك,Tabuk,28.38,36.57,SA|حائل,Hail;Ha\'il,27.52,41.69,SA|الحدود الشمالية,Northern Borders;عرعر;Arar,30.98,41.04,SA|جازان,Jazan;Jizan;جيزان,16.89,42.55,SA|نجران,Najran,17.49,44.13,SA|الباحة,Al Baha;Al Bahah,20.01,41.47,SA|الجوف,Al Jawf;Al Jouf;سكاكا;Sakaka,29.97,40.21,SA'
        . '|القاهرة,Cairo;Al Qahirah,30.04,31.24,EG|الجيزة,Giza;Al Jizah,29.99,31.10,EG|الإسكندرية,Alexandria,31.20,29.92,EG|بورسعيد,Port Said,31.26,32.30,EG|السويس,Suez,29.97,32.53,EG|المنصورة,Mansoura;Al Mansurah,31.04,31.38,EG|طنطا,Tanta,30.79,31.00,EG|أسيوط,Asyut;Assiut,27.18,31.18,EG|الأقصر,Luxor,25.69,32.64,EG|أسوان,Aswan,24.09,32.90,EG'
        . '|دبي,Dubai,25.20,55.27,AE|أبوظبي,Abu Dhabi;أبو ظبي,24.45,54.38,AE|الشارقة,Sharjah,25.35,55.40,AE|عجمان,Ajman,25.41,55.48,AE|الدوحة,Doha,25.29,51.53,QA|الكويت,Kuwait City;Kuwait;مدينة الكويت,29.38,47.98,KW|المنامة,Manama,26.23,50.58,BH|مسقط,Muscat,23.59,58.41,OM|صلالة,Salalah,17.02,54.09,OM|عمّان,Amman;عمان,31.95,35.93,JO') as $r) {
        [$ar, $al, $la, $lo, $cc] = explode(',', $r); $en = explode(';', $al)[0]; foreach (array_merge([$ar], explode(';', $al)) as $k) $m[tnd_norm(mb_strtolower($k))] = ['ar' => $ar, 'en' => $en, 'la' => (float)$la, 'lo' => (float)$lo, 'cc' => $cc]; }
    return $m;
}
function hs_city(string $s): ?array { foreach (preg_split('/\s*[,،\/]\s*/u', $s) as $p) { $c = hs_cities()[tnd_norm(mb_strtolower(trim($p)))] ?? null; if ($c) return $c; } return null; }

/** كل ما تحتاجه البطاقة وشاشة العرض. العضو يرى عملاءه، والمدير يرى الكل */
function hs_data(int $wid, int $uid): array
{
    $mgr = can('crm.manage'); $crm = module_enabled('crm') && can('crm.view'); $tz = new DateTimeZone(site_timezone()); $utc = new DateTimeZone(date_default_timezone_get());
    $o = ['ok' => true, 'days' => [], 'cur' => (string)setting('crm_currency_' . $wid, ''), 'pts' => [], 'none' => 0, 'goals' => [], 'k' => []]; if (!$crm) return $o;
    $own = $mgr ? '' : ' AND (l.owner_id = ' . $uid . crm_free_sql('l.owner_id') . ')'; $a = (new DateTime('today', $tz))->modify('monday this week')->modify('-12 weeks'); $end = (new DateTime('tomorrow', $tz)); $f = (clone $a)->setTimezone($utc)->format('Y-m-d H:i:s'); $D = [];
    for ($x = clone $a; $x < $end; $x->modify('+1 day')) $D[$x->format('Y-m-d')] = [0, 0, 0.0]; $loc = function (string $s) use ($tz, $utc) { return (new DateTime($s, $utc))->setTimezone($tz)->format('Y-m-d'); };
    $q = db()->prepare("SELECT l.created_at FROM crm_leads l WHERE l.workspace_id = ? AND l.created_at >= ? AND COALESCE(l.source, '') <> 'import'$own"); $q->execute([$wid, $f]); while (($c = $q->fetchColumn()) !== false) { $d = $loc((string)$c); if (isset($D[$d])) $D[$d][0]++; }
    foreach (crm_sales($wid, $f, gmdate('Y-m-d H:i:s', time() + 60), $mgr ? null : $uid, true) as $s) { $d = $loc((string)$s[3]); if (isset($D[$d])) { $D[$d][1]++; $D[$d][2] += (float)$s[2]; } }
    foreach ($D as $d => $v) $o['days'][] = [$d, $v[0], $v[1], round($v[2], 2)];
    /* الخريطة: مدن شركات العملاء، ومناطق المنافسات المفتوحة */
    $P = []; $add = function (?array $c, int $n, int $i) use (&$P) { if (!$c) return false; $k = $c['ar']; if (!isset($P[$k])) $P[$k] = [$c[lang() === 'ar' ? 'ar' : 'en'], $c['la'], $c['lo'], $c['cc'], 0, 0]; $P[$k][$i] += $n; return true; };
    $q = db()->prepare("SELECT COALESCE(c.city, '') ct, COUNT(*) n FROM crm_leads l LEFT JOIN crm_companies c ON c.id = l.company_id AND c.workspace_id = l.workspace_id WHERE l.workspace_id = ?$own GROUP BY ct"); $q->execute([$wid]); foreach ($q->fetchAll() as $r) if (!$add($r['ct'] === '' ? null : hs_city((string)$r['ct']), (int)$r['n'], 4)) $o['none'] += (int)$r['n'];
    if (module_enabled('tenders') && can('tenders.view')) try { foreach (db()->query("SELECT region r, COUNT(*) n FROM tenders WHERE deadline >= NOW() AND region IS NOT NULL AND region <> '' GROUP BY region")->fetchAll() as $r) $add(hs_city((string)$r['r']), (int)$r['n'], 5); } catch (Throwable $e) { error_log('home map: ' . $e->getMessage()); }
    $o['pts'] = array_values($P);
    if (can('goals.view') && module_enabled('analytics')) { $m = new DateTime('now', new DateTimeZone(rp_tz($wid))); $ym = $m->format('Y-m'); $o['ym'] = $ym; $mt = rp_goal_metrics_mine(); $gs = array_intersect_key(rp_goals($wid, $ym), $mt); $val = $gs ? rp_month_crm($wid, $ym) + (mi_cache_get('goal.' . $wid . '.' . $ym, 3 * 86400) ?: []) : [];
        $el = max(0.0001, ((int)$m->format('j') - 1 + (int)$m->format('G') / 24) / (int)$m->format('t')); foreach ($gs as $k => $g) { $x = isset($val[$k]) ? (float)$val[$k] : null; $tg = (float)$g['target']; if ($x === null || $tg <= 0) continue; $o['goals'][] = ['id' => $k, 'l' => $mt[$k]['label'], 'v' => $x, 't' => $tg, 'low' => (bool)$mt[$k]['lower'], 'hit' => rp_goal_state($mt[$k]['lower'], $tg, $x, $el) === 'hit']; } }
    return $o;
}
/** تفاصيل يوم واحد: من سُجّل فيه، وما بيع فيه */
function hs_day(int $wid, int $uid, $d): array
{
    if (!is_string($d) || !preg_match('/^20\d{2}-\d{2}-\d{2}$/', $d) || !($t = date_create($d, new DateTimeZone(site_timezone()))) || $t->format('Y-m-d') !== $d || !module_enabled('crm') || !can('crm.view')) return ['ok' => false];
    $mgr = can('crm.manage'); $utc = new DateTimeZone(date_default_timezone_get()); $f = (clone $t)->setTimezone($utc)->format('Y-m-d H:i:s'); $e = (clone $t)->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'); $own = $mgr ? '' : ' AND (owner_id = ' . $uid . crm_free_sql('owner_id') . ')';
    $row = function ($r, $v = null) { return ['n' => (string)$r['name'], 'c' => (string)$r['company'], 'u' => url('prospects', ['lead' => (int)$r['id']]), 'v' => $v]; };
    $q = db()->prepare("SELECT id, name, company FROM crm_leads WHERE workspace_id = ? AND created_at >= ? AND created_at < ? AND COALESCE(source, '') <> 'import'$own ORDER BY id DESC LIMIT 50"); $q->execute([$wid, $f, $e]); $o = ['ok' => true, 'leads' => array_map($row, $q->fetchAll()), 'won' => []];
    $s = array_slice(crm_sales($wid, $f, $e, $mgr ? null : $uid, true), 0, 50); if ($s) { $ids = array_values(array_unique(array_map(function ($x) { return (int)$x[1]; }, $s))); $q = db()->prepare('SELECT id, name, company FROM crm_leads WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ')'); $q->execute([$wid]); $L = array_column($q->fetchAll(), null, 'id'); foreach ($s as $x) if (isset($L[(int)$x[1]])) $o['won'][] = $row($L[(int)$x[1]], (float)$x[2]); }
    return $o;
}
/** النصوص والروابط للسكربت */
function hs_conf(): string
{
    return json_encode(['u' => url('dashboard', ['ajax' => 'sales']), 'day' => url('dashboard', ['ajax' => 'sales_day', 'd' => '']), 'geo' => 'assets/geo-lite.json?v=' . asset_v('assets/geo-lite.json'), 'who' => (int)ws('id') . '-' . (int)(current_user()['id'] ?? 0), 'goals' => url('goals'), 't' => ['leads' => t('عملاء جدد'), 'value' => t('المبيعات'), 'won' => t('صفقات رابحة'), 'week' => t('أسبوع %s'), 'all' => t('كل الأسابيع'), 'fc' => t('توقع الأسابيع القادمة: بين %s و%s أسبوعيًا، من متوسط آخر 8 أسابيع مكتملة'), 'nofc' => t('يظهر التوقع بعد 4 أسابيع فيها بيانات.'), 'fcs' => t('توقع'), 'empty' => t('لا عملاء ولا مبيعات في هذا اليوم.'), 'err' => t('تعذّر التحميل. أعد المحاولة.'), 'retry' => t('إعادة المحاولة'), 'cust' => t('العملاء'), 'opp' => t('منافسات مفتوحة'), 'none' => t('عملاء بلا مدينة معروفة: %s'), 'nomap' => t('تظهر المدن بعد تسجيل مدينة لشركات عملائك.'), 'hit' => t('تحقّق هدف الشهر'), 'see' => t('عرض الأهداف'), 'close' => t('إغلاق'), 'now' => t('هذا الأسبوع'), 'map' => t('خريطة العملاء والفرص')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}
function hs_card(): string
{
    if (!module_enabled('crm') || !can('crm.view')) return ''; ob_start(); ?>
    <section class="card p-5 mb-6 hs" data-w="sales" id="hs" aria-labelledby="hs-t"><header><h2 id="hs-t"><?= e(t('المبيعات والتوقع')) ?></h2><div class="hs-sw" role="group" aria-label="<?= e(t('الرقم المعروض')) ?>"><button type="button" data-m="1" aria-pressed="true"><?= e(t('عملاء جدد')) ?></button><button type="button" data-m="3" aria-pressed="false"><?= e(t('المبيعات')) ?></button></div><a class="btn-ghost hs-tv" href="<?= e(url('tv')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v12H3zM8 20h8M12 16v4"/></svg><?= e(t('شاشة العرض')) ?></a></header>
      <div class="hs-g"><div><div class="hs-cr" aria-live="polite"></div><div class="hs-c" dir="ltr"></div><p class="hs-f"></p><div class="hs-l" hidden></div></div><div class="hs-map"><div class="hs-m"></div><p class="hs-mt"></p></div></div>
      <script type="application/json" id="hs-c"><?= hs_conf() ?></script></section>
    <script<?= csp_nz() ?>>(function(){var h=document.getElementById('hs'),go=function(){var l=document.createElement('link'),s=document.createElement('script');l.rel='stylesheet';l.href='assets/home-sales.css?v=<?= asset_v('assets/home-sales.css') ?>';s.src='assets/home-sales.js?v=<?= asset_v('assets/home-sales.js') ?>';document.head.appendChild(l);document.head.appendChild(s)};if(!window.IntersectionObserver)return go();var o=new IntersectionObserver(function(e){if(e[0].isIntersecting){o.disconnect();go()}},{rootMargin:'300px'});o.observe(h)})()</script>
    <?php return (string)ob_get_clean();
}
