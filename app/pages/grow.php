<?php
/** أداة مجانية للزوار (من غير أي تكلفة): موقع + ملف الشركة ← بوزيشننج وتفاصيل، عنواين بوستين (والمحتوى متموّه)،
 *  5 جهات مستهدفة من داتا المنافسات عندنا، ولما يختار جهة: 5 أشخاص من Apollo (البحث عن الأشخاص مابيخصمش كريديت،
 *  ومابنكشفش إيميل ولا رقم). مفيش ذكاء اصطناعي ولا Apify هنا عشان التكلفة صفر. */
$siteName = setting('site_name', 'Shohad');
$G = $_SESSION['grow'] ?? null; $err = ''; $GC = grow_cfg();
if (!$GC['on']) redirect(url('register'));
$stop = ['the','and','for','with','from','your','our','you','are','that','this','more','about','home','contact','services','service','company','www','http','https','com',
    'في','من','على','إلى','الى','عن','مع','هذا','هذه','التي','الذي','كل','أو','او','ثم','قد','لقد','نحن','لدينا','خدمات','خدماتنا','شركة','الشركة','تواصل','اتصل','الرئيسية','المزيد','عملائنا','أفضل','افضل','جميع','حول','لكم','لك','بها','فيها'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim((string)($_POST['u'] ?? '')); if ($u !== '' && !preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
    // حد بسيط عشان محدش يستخدم السيرفر كأداة سحب: 5 في اليوم لكل زائر
    $st = json_decode((string)setting('grow_state', ''), true); if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd'), 'ip' => [], 'ap' => 0];
    $iph = substr(sha1(client_ip()), 0, 12);
    if ($u === '') $err = t('اكتب رابط موقعك.');
    elseif (!current_user() && ($st['ip'][$iph] ?? 0) >= $GC['ip']) $err = t('خلصت المحاولات المجانية النهارده. اعمل حساب ببلاش وكمّل.');
    else {
        $st['ip'][$iph] = ($st['ip'][$iph] ?? 0) + 1; save_setting('grow_state', json_encode($st));
        $x = []; try { $x = anl_extra($u); } catch (Throwable $e) {}
        $r = safe_fetch($u, ['max' => 2500000, 'accept' => '~html~i', 'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36']);
        $html = empty($r['err']) ? (string)$r['body'] : '';
        if ($html === '' && !$x) { unset($_SESSION['grow']); $G = null; } if ($html === '' && !$x) $err = t('مش قادرين نقرا موقعك. اتأكد من الرابط، أو الموقع رافض الزيارات الآلية.');
        else {
            $heads = []; if (preg_match_all('#<h[1-3][^>]*>(.*?)</h[1-3]>#is', $html, $m)) foreach ($m[1] as $hh) { $hh = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($hh), ENT_QUOTES, 'UTF-8'))); if (mb_strlen($hh) >= 3 && mb_strlen($hh) <= 60 && !preg_match('/[؟?!]|الرئيسي|عملائ|عملاؤ|تواصل|اتصل|من نحن|عن الشركة|المدونة|الأسئلة|احجز|سجّل|سجل|ابدأ|تحميل|الشركاء|شركاؤ|آراء|قالوا|يقول|home|contact|about|blog|faq|login|sign|testimonial|partner|client/iu', $hh)) $heads[$hh] = 1; }
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('#<(script|style|nav|footer)\b.*?</\1>#is', '', $html)), ENT_QUOTES, 'UTF-8')));
            // ملف الشركة (PDF/Word/PowerPoint/نص): استخراج محلي ببلاش
            $prof = '';
            if (!empty($_FILES['f']['tmp_name']) && is_uploaded_file($_FILES['f']['tmp_name']) && (int)$_FILES['f']['size'] <= 15 * 1024 * 1024) {
                $ext = strtolower(pathinfo((string)$_FILES['f']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['pdf', 'docx', 'pptx', 'txt'], true)) { try { $prof = (string)(kb_extract($_FILES['f']['tmp_name'], (string)$_FILES['f']['name'], (string)$_FILES['f']['type'])[0] ?? ''); } catch (Throwable $e) {} }
            }
            $prof = mb_substr(trim($prof . ' ' . (string)($_POST['about'] ?? '')), 0, 20000);
            $all = $text . ' ' . $prof;
            // أهم الكلمات (تكرار) = مجال الشركة
            $freq = []; foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($all)) as $w) { if (mb_strlen($w) < 4 || in_array($w, $stop, true)) continue; $freq[$w] = ($freq[$w] ?? 0) + 1; }
            arsort($freq); $kw = array_slice(array_keys($freq), 0, 12);
            // وضع الذكاء الاصطناعي (لو المالك مشغّله ومافيش حد اتخطّى): بوزيشننج وبوستات وكلمات بحث المنافسات أدق
            $ai = grow_ai('GROWTH_PLAN_JSON. You are a senior B2B marketing strategist for Saudi/Gulf markets. Read the company website text and profile. Reply ONLY JSON in Arabic: '
                . '{"name":"company brand name","positioning":"one sharp positioning statement (max 35 words)","about":"2 sentences about what they do","audience":"who buys from them","usp":["3 short differentiators"],"services":["up to 6 short service names"],"posts":["2 catchy LinkedIn post titles for this company"],"tender_keywords":["6 short Arabic words/phrases that appear in Saudi government tender titles for what this company sells"]}',
                "URL: $u\nTitle: " . ($x['title'] ?? '') . "\nDescription: " . ($x['desc'] ?? '') . "\nHeadings: " . implode(' | ', array_slice(array_keys($heads), 0, 25)) . "\nWebsite text: " . mb_substr($text, 0, 3500) . "\nCompany profile: " . mb_substr($prof, 0, 4000), 1100);
            if ($ai && !empty($ai['tender_keywords'])) $kw = array_values(array_unique(array_merge(array_map('strval', (array)$ai['tender_keywords']), $kw)));
            $name = trim((string)($x['title'] ?? '')); $name = trim(preg_split('/\s[\|\-–—:]\s/u', $name)[0] ?? $name) ?: (string)parse_url($u, PHP_URL_HOST);
            $svc = array_slice(array_keys($heads), 0, 6); if ($ai && !empty($ai['services'])) $svc = array_slice(array_map('strval', (array)$ai['services']), 0, 6); if ($ai && !empty($ai['name'])) $name = (string)$ai['name'];
            // جهات مستهدفة: الجهات اللي طرحت منافسات بنفس كلمات مجاله (داتا عندنا = ببلاش)
            $ag = [];
            foreach (array_slice($kw, 0, 8) as $w) {
                try { $q = db()->prepare("SELECT agency, COUNT(*) n, MAX(country) co FROM tenders WHERE agency <> '' AND agency NOT LIKE '%·%' AND agency NOT LIKE 'فُرصة%' AND name LIKE ? GROUP BY agency ORDER BY n DESC LIMIT 6"); $q->execute(['%' . $w . '%']);
                    foreach ($q->fetchAll() as $a) { $k = (string)$a['agency']; $ag[$k] = ['name' => $k, 'n' => ($ag[$k]['n'] ?? 0) + (int)$a['n'], 'co' => (string)$a['co'], 'w' => $ag[$k]['w'] ?? $w]; } } catch (Throwable $e) {}
            }
            uasort($ag, function ($a, $b) { return $b['n'] <=> $a['n']; });
            if (count($ag) < 5) { try { foreach (db()->query("SELECT agency, COUNT(*) n, MAX(country) co FROM tenders WHERE agency <> '' AND agency NOT LIKE '%·%' AND agency NOT LIKE 'فُرصة%' AND (deadline IS NULL OR deadline > NOW()) GROUP BY agency ORDER BY n DESC LIMIT 10")->fetchAll() as $a) if (!isset($ag[$a['agency']])) $ag[$a['agency']] = ['name' => $a['agency'], 'n' => (int)$a['n'], 'co' => (string)$a['co'], 'w' => '']; } catch (Throwable $e) {} }
            $G = ['u' => $u, 'name' => $name, 'desc' => (string)($x['desc'] ?? ''), 'kw' => $kw, 'svc' => $svc, 'x' => $x, 'prof' => $prof !== '', 'ai' => $ai ?: null, 'ag' => array_values(array_slice($ag, 0, 5)), 'ppl' => []];
            $_SESSION['grow'] = $G;
        }
    }
}
// اختيار جهة ← 5 أشخاص (Apollo: بحث الأشخاص مجاني، من غير كشف)
if ($G && isset($_GET['co']) && isset($G['ag'][(int)$_GET['co']])) {
    $ci = (int)$_GET['co'];
    if (!isset($G['ppl'][$ci])) {
        $st = json_decode((string)setting('grow_state', ''), true); if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd'), 'ip' => [], 'ap' => 0];
        $ppl = [];
        if ((int)($st['ap'] ?? 0) < $GC['apollo_daily']) {
            $key = ''; try { $wid = (int)db()->query("SELECT workspace_id FROM connectors WHERE provider = 'apollo' ORDER BY id LIMIT 1")->fetchColumn(); if ($wid) $key = (string)((connections('apollo', $wid)[0]['credentials']['api_key'] ?? '')); } catch (Throwable $e) {}
            if ($key !== '') {
                $st['ap'] = (int)($st['ap'] ?? 0) + 1; save_setting('grow_state', json_encode($st));
                // Apollo مابيلاقيش الجهات بأساميها العربي: في وضع الذكاء الاصطناعي ناخد الاسم الإنجليزي الرسمي
                $on = $G['ag'][$ci]['name']; $en = grow_ai('Reply ONLY JSON {"en":"official English name of this organization as on LinkedIn"}', $on, 80); if ($en && !empty($en['en'])) $on = (string)$en['en'];
                try { $j = crm_api('/mixed_people/api_search', ['q_organization_name' => $on, 'person_seniorities' => crm_seniorities(), 'page' => 1, 'per_page' => 5], $key);
                    foreach ((array)($j['people'] ?? []) as $p) $ppl[] = ['name' => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? $p['last_name_obfuscated'] ?? '')), 'title' => (string)($p['title'] ?? ''), 'org' => (string)($p['organization']['name'] ?? '')];
                } catch (Throwable $e) {}
            }
        }
        $G['ppl'][$ci] = array_slice($ppl, 0, 5); $_SESSION['grow'] = $G;
    }
}
$_SESSION['after_login'] = 'index.php?p=crm';
$reg = url('register');
$fake = function (int $len) { $w = ['المحتوى', 'العملاء', 'الخدمة', 'الجودة', 'النتائج', 'السوق', 'الحلول', 'الفريق', 'الخبرة', 'النمو', 'المشروع', 'التميّز']; $o = ''; while (mb_strlen($o) < $len) $o .= $w[random_int(0, count($w) - 1)] . ' '; return trim($o); };
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head(t('خطة نمو مجانية لشركتك') . ' · ' . $siteName); ?>
<meta name="description" content="<?= e(t('حط موقعك وملف شركتك، وخد بوزيشننج ومحتوى وجهات مستهدفة وأصحاب القرار فيها. ببلاش.')) ?>">
<style>
body{background:#f6f8fb}.dark body{background:#0b1120}
.gr{max-width:820px;margin:0 auto;padding:1.25rem 1rem 4rem}
.gr-card{background:#fff;border:1px solid #e9eef5;border-radius:20px;padding:1.4rem;box-shadow:0 10px 30px -20px rgb(15 23 42/.25);margin-top:1rem}.dark .gr-card{background:#0f172a;border-color:rgb(255 255 255/.08)}
.gr h1{font-size:1.6rem;font-weight:800;color:#0f172a;line-height:1.5}.dark .gr h1,.dark .gr h2,.dark .gr h3{color:#f1f5f9}
.gr h2{font-size:1.2rem;font-weight:800;color:#0f172a}.gr h3{font-weight:800;color:#0f172a;margin:1.3rem 0 .6rem}
.gr-in{width:100%;border:1px solid #cbd5e1;border-radius:12px;padding:.7rem .9rem;background:#fff;color:#0f172a}.dark .gr-in{background:#111827;color:#f1f5f9;border-color:rgb(255 255 255/.12)}
.gr-btn{display:inline-flex;align-items:center;justify-content:center;font-weight:700;border-radius:12px;padding:.75rem 1.3rem;background:#2563eb;color:#fff}.gr-btn:hover{background:#1d4ed8}
.gr-blur{filter:blur(6px);user-select:none;pointer-events:none}
.gr-tags{display:flex;flex-wrap:wrap;gap:.4rem}.gr-tags span{font-size:.8rem;font-weight:700;padding:.3rem .7rem;border-radius:999px;background:#eff6ff;color:#1d4ed8}
.gr-pos{border-inline-start:4px solid #2563eb;background:#f8fafc;border-radius:12px;padding:.9rem 1rem;line-height:1.9;font-size:.95rem}.dark .gr-pos{background:#111827}
.gr-post{border:1px solid #eef2f7;border-radius:14px;padding:1rem;margin-bottom:.8rem}.dark .gr-post{border-color:rgb(255 255 255/.07)}
.gr-img{height:150px;border-radius:12px;background:linear-gradient(135deg,#2563eb,#06b6d4 60%,#84cc16);margin-top:.7rem}
.gr-co{display:flex;align-items:center;gap:.8rem;border:1px solid #e2e8f0;border-radius:14px;padding:.8rem 1rem;margin-bottom:.55rem;color:inherit}.gr-co:hover,.gr-co.on{border-color:#2563eb;background:#eff6ff}.dark .gr-co:hover,.dark .gr-co.on{background:rgb(37 99 235/.15)}
.gr-co b{flex:1}.gr-co small{color:#64748b}
.gr-p{display:flex;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid #f1f5f9;font-size:.9rem}.dark .gr-p{border-color:rgb(255 255 255/.06)}
.gr-cta{border:1px solid #dbeafe;border-radius:16px;padding:1.2rem;text-align:center;background:#fff;box-shadow:0 18px 40px -20px rgb(37 99 235/.45)}.dark .gr-cta{background:#0f172a}
.gr-err{margin-top:1rem;border:1px solid #fecaca;background:#fef2f2;color:#b91c1c;border-radius:12px;padding:.7rem .9rem;font-size:.88rem}
.gr-k{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.6rem}@media(max-width:560px){.gr-k{grid-template-columns:repeat(2,minmax(0,1fr))}}
.gr-k div{border:1px solid #eef2f7;border-radius:12px;padding:.7rem;text-align:center}.gr-k b{display:block;font-size:1.3rem;font-weight:800;color:#2563eb}.gr-k span{font-size:.75rem;color:#64748b}
</style>
</head>
<body class="font-sans">
<div class="gr">
  <div class="flex items-center justify-between"><a href="<?= e(url('home')) ?>" class="font-extrabold text-lg text-ink-900 dark:text-white"><?= e($siteName) ?></a><a href="<?= e(url('login')) ?>" class="text-sm font-semibold text-blue-600"><?= e(t('تسجيل الدخول')) ?></a></div>

  <div class="gr-card">
    <h1><?= e(t('خطة نمو مجانية لشركتك')) ?></h1>
    <p class="text-ink-500 text-sm mt-1"><?= e(t('حط موقعك وملف شركتك، وخد بوزيشننج ومحتوى وجهات مستهدفة وأصحاب القرار فيها.')) ?></p>
    <form method="post" action="/grow" enctype="multipart/form-data" class="space-y-3 mt-4">
      <?= csrf_field() ?>
      <input class="gr-in" name="u" value="<?= e((string)($G['u'] ?? '')) ?>" placeholder="yourcompany.com" dir="ltr" required>
      <label class="block text-sm text-ink-600"><?= e(t('ملف الشركة (PDF أو Word أو PowerPoint) — اختياري')) ?><input type="file" name="f" accept=".pdf,.docx,.pptx,.txt" class="block mt-1 text-sm"></label>
      <button class="gr-btn w-full"><?= e(t('اعمل خطتي ببلاش')) ?></button>
    </form>
    <?php if ($err): ?><div class="gr-err"><?= e($err) ?></div><?php endif; ?>
  </div>

  <?php if ($G): $x = (array)$G['x']; $chk = (array)($x['chk'] ?? []); $ok = count(array_filter($chk, function ($c) { return $c[1]; })); $svc = $G['svc'] ?: array_slice($G['kw'], 0, 3); $s1 = (string)($svc[0] ?? t('خدماتك')); $s2 = (string)($svc[1] ?? $s1); ?>
  <div class="gr-card">
    <div class="text-sm text-ink-500" dir="ltr"><?= e((string)parse_url($G['u'], PHP_URL_HOST)) ?></div>
    <h2 class="mt-1"><?= e($G['name']) ?></h2>
    <?php if ($chk): ?><div class="gr-k mt-4">
      <div><b><?= (int)round($ok / max(1, count($chk)) * 100) ?>%</b><span><?= e(t('جاهزية الموقع')) ?></span></div>
      <div><b><?= number_format(((int)($x['ms'] ?? 0)) / 1000, 1) ?>s</b><span><?= e(t('وقت التحميل')) ?></span></div>
      <div><b><?= count((array)($x['soc'] ?? [])) ?></b><span><?= e(t('منصة سوشيال')) ?></span></div>
      <div><b><?= count((array)($x['ads'] ?? [])) ?></b><span><?= e(t('منصة إعلانية')) ?></span></div>
    </div><?php endif; ?>

    <h3><?= e(t('البوزيشننج المقترح')) ?></h3>
    <?php $A = (array)($G['ai'] ?? []); if (!empty($A['positioning'])): ?><div class="gr-pos" dir="auto"><?= e((string)$A['positioning']) ?></div>
    <?php if (!empty($A['about'])): ?><p class="text-sm text-ink-700 mt-3" dir="auto"><?= e((string)$A['about']) ?></p><?php endif; ?>
    <?php if (!empty($A['audience'])): ?><p class="text-sm text-ink-700 mt-2" dir="auto"><b><?= e(t('عملاؤك:')) ?></b> <?= e((string)$A['audience']) ?></p><?php endif; ?>
    <?php if (!empty($A['usp'])): ?><h3><?= e(t('اللي بيميّزك')) ?></h3><ul class="list-disc ps-5 text-sm space-y-1"><?php foreach ((array)$A['usp'] as $us): ?><li dir="auto"><?= e((string)$us) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php else: ?><div class="gr-pos" dir="auto"><?= e(t('%s هي الاختيار الأوضح لأي جهة بتدوّر على %s، لأنها بتجمع بين %s و%s بخبرة محلية وتنفيذ سريع ونتايج تقدر تقيسها.', $G['name'], $s1, $s2, (string)($G['kw'][0] ?? t('الجودة')))) ?></div><?php endif; ?>
    <?php if ($G['desc']): ?><p class="text-sm text-ink-600 mt-3" dir="auto"><b><?= e(t('بيقول عن نفسه:')) ?></b> <?= e($G['desc']) ?></p><?php endif; ?>
    <h3><?= e(t('مجالك زي ما شايفينه')) ?></h3>
    <div class="gr-tags"><?php foreach (array_slice($G['kw'], 0, 8) as $k): ?><span><?= e($k) ?></span><?php endforeach; ?></div>
    <?php if ($G['svc']): ?><h3><?= e(t('اللي بتقدّمه')) ?></h3><ul class="list-disc ps-5 text-sm space-y-1"><?php foreach ($G['svc'] as $s): ?><li dir="auto"><?= e($s) ?></li><?php endforeach; ?></ul><?php endif; ?>

    <h3><?= e(t('بوستين جاهزين لشركتك')) ?></h3>
    <?php $titles = !empty($A['posts']) ? array_slice(array_map('strval', (array)$A['posts']), 0, 2) : [t('ليه الشركات بتختار %s مع %s؟ 3 أسباب محدش بيقولها', $s1, $G['name']), t('أكبر 5 أخطاء في %s وإزاي تتجنبها قبل ما تخسر عميل', $s2)]; foreach ($titles as $pt): ?>
      <div class="gr-post"><b dir="auto"><?= e($pt) ?></b>
        <p class="gr-blur text-sm leading-7 mt-2" aria-hidden="true"><?= e($fake(260)) ?></p>
        <div class="gr-img gr-blur" aria-hidden="true"></div></div>
    <?php endforeach; ?>
    <div class="gr-cta"><b class="block text-ink-900 dark:text-white"><?= e(t('المحتوى والصور جاهزين')) ?></b><p class="text-sm text-ink-500 my-2"><?= e(t('اعمل حساب وانزل البوستين على حساباتك بضغطة.')) ?></p><a class="gr-btn" href="<?= e($reg) ?>"><?= e(t('اعمل حساب ببلاش')) ?></a></div>
  </div>

  <div class="gr-card" id="targets">
    <h2><?= e(t('5 جهات مستهدفة ليك')) ?></h2>
    <p class="text-sm text-ink-500 mt-1 mb-3"><?= e(t('جهات طرحت منافسات في مجالك. اختار واحدة وشوف أصحاب القرار فيها.')) ?></p>
    <?php foreach ($G['ag'] as $i => $a): ?>
      <a class="gr-co <?= (isset($_GET['co']) && (int)$_GET['co'] === $i) ? 'on' : '' ?>" href="/grow?co=<?= $i ?>#targets"><?= tnd_flag_svg((string)($a['co'] ?: 'SA'), 'tp-flag') ?><b dir="auto"><?= e($a['name']) ?></b><small><?= e(t('%s منافسة', $a['n'])) ?></small></a>
    <?php endforeach; ?>
    <?php if (isset($_GET['co'], $G['ppl'][(int)$_GET['co']])): $pp = $G['ppl'][(int)$_GET['co']]; ?>
      <h3><?= e(t('أصحاب القرار في %s', $G['ag'][(int)$_GET['co']]['name'])) ?></h3>
      <?php if (!$pp): ?><p class="text-sm text-ink-500"><?= e(t('مالقيناش أشخاص للجهة دي في البحث المجاني. جرّب جهة تانية، أو سجّل وندوّرلك أعمق.')) ?></p><?php endif; ?>
      <?php foreach ($pp as $p): ?><div class="gr-p"><span><b dir="auto"><?= e($p['name']) ?></b><br><small class="text-ink-500" dir="auto"><?= e($p['title']) ?></small></span><span class="gr-blur" aria-hidden="true">+966 5x xxx xxxx · name@company.com</span></div><?php endforeach; ?>
      <div class="gr-cta mt-4"><b class="block text-ink-900 dark:text-white"><?= e(t('الخطوة الجاية: تواصل معاهم')) ?></b><p class="text-sm text-ink-500 my-2"><?= e(t('اعمل حساب ببلاش، واحفظ الجهات دي، واكشف أرقامهم وإيميلاتهم، وابعتلهم رسالة جاهزة.')) ?></p><a class="gr-btn" href="<?= e($reg) ?>"><?= e(t('اعمل حساب ببلاش')) ?></a></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<style>.tp-flag{display:inline-block;width:1.3rem;height:.9rem;border-radius:2px}</style>
</body></html>
<?php exit;
