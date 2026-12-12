<?php
/** أداة مجانية للزوار (من غير أي تكلفة): موقع + ملف الشركة ← بوزيشننج وتفاصيل، عنواين بوستين (والمحتوى متموّه)،
 *  5 جهات مستهدفة من داتا المنافسات عندنا، ولما يختار جهة: 5 أشخاص من Apollo (البحث عن الأشخاص مابيخصمش كريديت،
 *  ومابنكشفش إيميل ولا رقم). مفيش ذكاء اصطناعي ولا Apify هنا عشان التكلفة صفر. */
$siteName = setting('site_name', 'Shohad');
$CTRY = grow_countries(); $LANGS = grow_langs();
$G = $_SESSION['grow'] ?? null; $err = ''; $GC = grow_cfg();
if (!$GC['on']) redirect(url('register'));
$stop = ['the','and','for','with','from','your','our','you','are','that','this','more','about','home','contact','services','service','company','www','http','https','com',
    'في','من','على','إلى','الى','عن','مع','هذا','هذه','التي','الذي','كل','أو','او','ثم','قد','لقد','نحن','لدينا','خدمات','خدماتنا','شركة','الشركة','تواصل','اتصل','الرئيسية','المزيد','عملائنا','أفضل','افضل','جميع','حول','لكم','لك','بها','فيها'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cc = strtoupper((string)($_POST['c'] ?? 'SA')); if (!isset($CTRY[$cc])) $cc = 'SA'; $cEn = $CTRY[$cc]; $lg = (string)($_POST['l'] ?? 'ar'); if (!isset($LANGS[$lg])) $lg = 'ar'; $lgEn = $LANGS[$lg][1];
    $u = trim((string)($_POST['u'] ?? '')); if ($u !== '' && !preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
    // حد بسيط عشان محدش يستخدم السيرفر كأداة سحب: 5 في اليوم لكل زائر
    $st = json_decode((string)setting('grow_state', ''), true); if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd'), 'ip' => [], 'ap' => 0];
    $iph = substr(sha1(client_ip()), 0, 12);
    if ($u === '') $err = t('اكتب رابط موقعك.');
    elseif (!current_user() && ($st['ip'][$iph] ?? 0) >= $GC['ip']) $err = t('انتهت المحاولات لهذا اليوم. أنشئ حسابًا للمتابعة.');
    else {
        $st['ip'][$iph] = ($st['ip'][$iph] ?? 0) + 1; save_setting('grow_state', json_encode($st));
        $x = []; try { $x = anl_extra($u); } catch (Throwable $e) {}
        $r = safe_fetch($u, ['max' => 2500000, 'accept' => '~html~i', 'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36']);
        $html = empty($r['err']) ? (string)$r['body'] : '';
        if ($html === '' && !$x) { unset($_SESSION['grow']); $G = null; } if ($html === '' && !$x) $err = t('تعذّرت قراءة موقعك. تأكد من الرابط، أو أن الموقع لا يرفض الزيارات الآلية.');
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
            $ai = grow_ai('GROWTH_PLAN_JSON. You are a senior B2B marketing strategist for the ' . $cEn . ' market. Read the company website text and profile. Reply ONLY JSON, all text values written in ' . $lgEn . ' (target_companies: exactly 5 real, well-known companies): '
                . '{"name":"company brand name","positioning":"one sharp positioning statement (max 35 words)","about":"2 sentences about what they do","audience":"who buys from them","usp":["3 short differentiators"],"services":["up to 6 short service names"],"posts":["2 catchy LinkedIn post titles for this company"],"target_companies":[{"name":"real company operating in ' . $cEn . ' that would BUY from them (a customer, not a competitor)","domain":"its real website domain","why":"short Arabic reason"}],"buyer_keywords":["3 short English industry keywords describing their ideal customers"],"tender_keywords":["8 single Arabic words (always Arabic, even if other fields are not) that appear in Gulf government tender titles for what this company sells, e.g. تدريب, صيانة, برمجيات"]}',
                "URL: $u\nTitle: " . ($x['title'] ?? '') . "\nDescription: " . ($x['desc'] ?? '') . "\nHeadings: " . implode(' | ', array_slice(array_keys($heads), 0, 25)) . "\nWebsite text: " . mb_substr($text, 0, 3500) . "\nCompany profile: " . mb_substr($prof, 0, 4000), 1100);
            if ($ai && !empty($ai['tender_keywords'])) $kw = array_values(array_unique(array_merge(array_map('strval', (array)$ai['tender_keywords']), $kw)));
            $name = trim((string)($x['title'] ?? '')); $name = trim(preg_split('/\s[\|\-–—:]\s/u', $name)[0] ?? $name) ?: (string)parse_url($u, PHP_URL_HOST);
            $svc = array_slice(array_keys($heads), 0, 6); if ($ai && !empty($ai['services'])) $svc = array_slice(array_map('strval', (array)$ai['services']), 0, 6); if ($ai && !empty($ai['name'])) $name = (string)$ai['name'];
            // 5 شركات مستهدفة (عملاء محتملين): بالذكاء الاصطناعي = شركات حقيقية بدومين؛ من غيره = Apollo بكلمات المجال في السعودية (مجاني)
            $cos = [];
            foreach ((array)($ai['target_companies'] ?? []) as $c) { $d = strtolower(preg_replace('#^(https?://)?(www\.)?|[/?\#].*$#i', '', (string)($c['domain'] ?? ''))); if (!empty($c['name'])) $cos[] = ['name' => (string)$c['name'], 'domain' => preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d) ? $d : '', 'why' => (string)($c['why'] ?? ''), 'oid' => '']; if (count($cos) >= 5) break; }
            if (count($cos) < 5) {
                $q = array_slice(array_values(array_filter(array_merge(array_map('strval', (array)($ai['buyer_keywords'] ?? [])), $kw), function ($w) { return preg_match('/^[a-z][a-z \-]{2,}$/i', $w); })), 0, 3);
                $ppl = $q ? grow_people(['q_keywords' => implode(' ', $q), 'person_locations' => [$cEn], 'per_page' => 60]) : null;
                $seen = array_flip(array_map(function ($c) { return mb_strtolower($c['name']); }, $cos)); $self = mb_strtolower($name);
                foreach ((array)$ppl as $p) { $o = (array)($p['organization'] ?? []); $on = trim((string)($o['name'] ?? '')); if ($on === '' || isset($seen[mb_strtolower($on)]) || mb_strtolower($on) === $self) continue; $seen[mb_strtolower($on)] = 1;
                    $cos[] = ['name' => $on, 'domain' => (string)($o['primary_domain'] ?? ''), 'why' => '', 'oid' => (string)($o['id'] ?? $p['organization_id'] ?? '')]; if (count($cos) >= 5) break; }
            }
            // 5 منافسات نشطة في مجاله (داتا عندنا)
            $tn = []; $tnAny = false;
            $stop = ['خدمات','حلول','شركة','الشركة','برامج','برنامج','عامة','توريد','تقديم','مشروع','اعمال','أعمال','services','solutions','company'];
            $tw = []; foreach (array_merge($kw, (array)$svc) as $ph) foreach (preg_split('/[\s,،\/\-]+/u', (string)$ph) as $w) { $w = preg_replace('/^(ال|وال|بال)/u', '', trim($w)); if (mb_strlen($w) >= 4 && !in_array($w, $stop, true)) $tw[$w] = 1; }
            $tw = array_slice(array_keys($tw), 0, 14);
            $tq = function ($country) use ($tw) { if (!$tw) return [];
                $sc = implode(' + ', array_fill(0, count($tw), '(name LIKE ?)')); $args = array_map(function ($w) { return '%' . $w . '%'; }, $tw);
                $sql = "SELECT id, name, agency, country, deadline, ($sc) AS sc FROM tenders WHERE (" . implode(' OR ', array_fill(0, count($tw), 'name LIKE ?')) . ") AND (deadline IS NULL OR deadline > NOW())" . ($country ? " AND COALESCE(NULLIF(country, ''), 'SA') = ?" : '') . " ORDER BY sc DESC, first_seen DESC LIMIT 5";
                try { $q = db()->prepare($sql); $q->execute(array_merge($args, $args, $country ? [$country] : [])); return $q->fetchAll(); } catch (Throwable $e) { return []; } };
            $tn = $tq($cc); if (count($tn) < 5) { $have = array_column($tn, 'id'); foreach ($tq('') as $t) if (!in_array($t['id'], $have)) { $tn[] = $t; $tnAny = true; } }
            $G = ['l' => $lg, 'c' => $cc, 'u' => $u, 'name' => $name, 'desc' => (string)($x['desc'] ?? ''), 'kw' => $kw, 'svc' => $svc, 'x' => $x, 'prof' => $prof !== '', 'ai' => $ai ?: null, 'ag' => array_slice($cos, 0, 5), 'tn' => array_slice($tn, 0, 5), 'tn_any' => $tnAny, 'ppl' => []];
            $_SESSION['grow'] = $G;
        }
    }
}
// اختيار جهة ← 5 أشخاص (Apollo: بحث الأشخاص مجاني، من غير كشف)
if ($G && isset($_GET['co']) && isset($G['ag'][(int)$_GET['co']])) {
    $ci = (int)$_GET['co'];
    if (!isset($G['ppl'][$ci])) {
        $c = $G['ag'][$ci]; $ppl = [];
        $body = $c['oid'] !== '' ? ['organization_ids' => [$c['oid']]] : ($c['domain'] !== '' ? ['q_organization_domains_list' => [$c['domain']]] : ['q_organization_name' => $c['name']]);
        // بالاسم بس: Apollo بيتجاهل الفلتر ده ويرجّع مشاهير عشوائيين، فنبحث بالكلمات ونقبل بس اللي شركته بنفس الاسم
        $byName = isset($body['q_organization_name']); if ($byName) $body = ['q_keywords' => $c['name']];
        $norm = function ($x) { return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string)$x)); };
        foreach ((array)grow_people($body + ['per_page' => $byName ? 25 : 5]) as $p) if (!$byName || ($on = $norm($p['organization']['name'] ?? '')) !== '' && (str_contains($on, $norm($c['name'])) || str_contains($norm($c['name']), $on))) $ppl[] = ['name' => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? $p['last_name_obfuscated'] ?? '')), 'title' => (string)($p['title'] ?? '')];
        $G['ppl'][$ci] = array_slice($ppl, 0, 5); $_SESSION['grow'] = $G;
    }
}
$_SESSION['after_login'] = 'index.php?p=crm';
if ($G && isset($_GET['ajax'], $_GET['co'], $G['ppl'][(int)$_GET['co']])) {
    $pp = $G['ppl'][(int)$_GET['co']];
    if (!$pp) echo '<p class="text-sm text-ink-500 py-2">' . e(t('لم نعثر على أشخاص لهذه الشركة في البحث. جرّب شركة أخرى، أو سجّل لنبحث لك بعمق أكبر.')) . '</p>';
    foreach ($pp as $p) echo '<div class="gr-p"><span><b dir="auto">' . e($p['name']) . '</b><br><small class="text-ink-500" dir="auto">' . e($p['title']) . '</small></span><span class="gr-blur" aria-hidden="true">+966 5x xxx xxxx · name@company.com</span></div>';
    echo '<div class="text-center mt-3"><a class="gr-btn" href="' . e(url('register')) . '">' . e(t('اكشف أرقامهم وبريدهم — أنشئ حسابًا')) . '</a></div>';
    exit;
}
$reg = url('register');
$fake = function (int $len) { $w = ['المحتوى', 'العملاء', 'الخدمة', 'الجودة', 'النتائج', 'السوق', 'الحلول', 'الفريق', 'الخبرة', 'النمو', 'المشروع', 'التميّز']; $o = ''; while (mb_strlen($o) < $len) $o .= $w[random_int(0, count($w) - 1)] . ' '; return trim($o); };
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head(t('خطة نمو لشركتك') . ' · ' . $siteName); ?>
<meta name="description" content="<?= e(t('أدخل موقعك وملف شركتك، واحصل على تموضع ومحتوى وشركات مستهدفة وأصحاب القرار فيها.')) ?>">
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
.gr-co b{flex:1}.gr-pp{margin:-.3rem 0 .8rem;padding:.6rem 1rem 1rem;border:1px solid #dbeafe;border-top:0;border-radius:0 0 14px 14px;background:#f8fbff}.dark .gr-pp{background:#0b1324;border-color:rgb(37 99 235/.3)}.gr-co small{color:#64748b}
.gr-p{display:flex;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid #f1f5f9;font-size:.9rem}.dark .gr-p{border-color:rgb(255 255 255/.06)}
.gr-cta{border:1px solid #dbeafe;border-radius:16px;padding:1.2rem;text-align:center;background:#fff;box-shadow:0 18px 40px -20px rgb(37 99 235/.45)}.dark .gr-cta{background:#0f172a}
.gr-err{margin-top:1rem;border:1px solid #fecaca;background:#fef2f2;color:#b91c1c;border-radius:12px;padding:.7rem .9rem;font-size:.88rem}
.gr-k{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.6rem}@media(max-width:560px){.gr-k{grid-template-columns:repeat(2,minmax(0,1fr))}}
.gr-k div{border:1px solid #eef2f7;border-radius:12px;padding:.7rem;text-align:center}.gr-k b{display:block;font-size:1.3rem;font-weight:800;color:#2563eb}.gr-k span{font-size:.75rem;color:#64748b}
.gr-ft{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.45rem .9rem;font-size:.86rem}@media(min-width:640px){.gr-ft{grid-template-columns:repeat(3,minmax(0,1fr))}}.gr-ft span{color:#334155}.dark .gr-ft span{color:#cbd5e1}.gr-ft span::first-letter{color:#16a34a}
#gr-cv{position:fixed;inset:0;z-index:-1;pointer-events:none}body{position:relative;z-index:0}
.gr-card{animation:grIn .7s cubic-bezier(.2,.8,.2,1) both}.gr-rv{opacity:0;transform:translateY(24px);transition:opacity .7s,transform .7s cubic-bezier(.2,.8,.2,1);animation:none}.gr-rv.vis{opacity:1;transform:none}
@keyframes grIn{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}
.gr-bar{width:0;transition:width 1.4s cubic-bezier(.2,.8,.2,1)}.vis .gr-bar{width:var(--w)}
.gr-btn{transition:transform .2s,box-shadow .2s}.gr-btn:hover{transform:translateY(-2px);box-shadow:0 12px 24px -10px #2563eb}
.gr-co{transition:transform .2s,border-color .2s,background .2s}.gr-co:hover{transform:translateX(-3px)}
@media(prefers-reduced-motion:reduce){.gr-card,.gr-rv{animation:none;opacity:1;transform:none;transition:none}}
.gr-fg{display:grid;gap:.7rem}@media(min-width:640px){.gr-fg{grid-template-columns:1fr 1fr}}.gr-fx{display:flex;gap:.8rem;align-items:flex-start;border:1px solid #eef2f7;border-radius:14px;padding:.9rem;transition:transform .2s,box-shadow .2s,border-color .2s}.gr-fx:hover{transform:translateY(-3px);border-color:#93c5fd;box-shadow:0 14px 30px -18px #2563eb}.gr-fx>span{font-size:1.5rem}.gr-fx b{display:block;color:#0f172a}.dark .gr-fx b{color:#f1f5f9}.dark .gr-fx{border-color:rgb(255 255 255/.08)}.gr-fx small{color:#64748b}
</style>
<?= grow_picker_css() ?>
</head>
<body class="font-sans"><canvas id="gr-cv" aria-hidden="true"></canvas>
<script>(function(){var c=document.getElementById('gr-cv'),x=c.getContext('2d'),P=[],W,H,R=matchMedia('(prefers-reduced-motion:reduce)').matches;
function sz(){W=c.width=innerWidth;H=c.height=innerHeight;P=[];for(var i=0;i<Math.min(70,W/18);i++)P.push({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.4,vy:(Math.random()-.5)*.4});}
function f(){x.clearRect(0,0,W,H);var d=document.documentElement.classList.contains('dark');for(var i=0;i<P.length;i++){var p=P[i];p.x+=p.vx;p.y+=p.vy;if(p.x<0||p.x>W)p.vx*=-1;if(p.y<0||p.y>H)p.vy*=-1;x.fillStyle=d?'rgba(96,165,250,.6)':'rgba(37,99,235,.35)';x.beginPath();x.arc(p.x,p.y,1.8,0,7);x.fill();
for(var j=i+1;j<P.length;j++){var q=P[j],dd=Math.hypot(p.x-q.x,p.y-q.y);if(dd<130){x.strokeStyle=(d?'rgba(96,165,250,':'rgba(37,99,235,')+(.18*(1-dd/130))+')';x.beginPath();x.moveTo(p.x,p.y);x.lineTo(q.x,q.y);x.stroke();}}}if(!R)requestAnimationFrame(f);}
addEventListener('resize',sz);sz();f();
addEventListener('DOMContentLoaded',function(){var o=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('vis');o.unobserve(e.target);}});},{threshold:.12});document.querySelectorAll('.gr-rv').forEach(function(el){o.observe(el);});});})();</script>
<div class="gr">
  <div class="flex items-center justify-between"><a href="<?= e(url('home')) ?>" class="font-extrabold text-lg text-ink-900 dark:text-white"><?= e($siteName) ?></a><a href="<?= e(url('login')) ?>" class="text-sm font-semibold text-blue-600"><?= e(t('تسجيل الدخول')) ?></a></div>

  <div class="gr-card">
    <h1><?= e(t('خطة نمو لشركتك')) ?></h1>
    <p class="text-ink-500 text-sm mt-1"><?= e(t('أدخل موقعك وملف شركتك، واحصل على تموضع ومحتوى وشركات مستهدفة وأصحاب القرار فيها.')) ?></p>
    <form method="post" action="/grow" enctype="multipart/form-data" class="space-y-3 mt-4">
      <?= csrf_field() ?>
      <div class="flex flex-wrap gap-2"><input class="gr-in flex-1 min-w-[12rem]" name="u" value="<?= e((string)($G['u'] ?? '')) ?>" placeholder="yourcompany.com" dir="ltr" required>
      <?= grow_country_picker((string)($G['c'] ?? ($_POST['c'] ?? ($_GET['c'] ?? 'SA')))) ?><select name="l" class="gr-in !w-32" title="<?= e(t('لغة التقرير')) ?>"><?php foreach ($LANGS as $k => $v): ?><option value="<?= $k ?>" <?= ($G['l'] ?? ($_POST['l'] ?? 'ar')) === $k ? 'selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
      <label class="block text-sm text-ink-600"><?= e(t('ملف الشركة (PDF أو Word أو PowerPoint) — اختياري')) ?><input type="file" name="f" accept=".pdf,.docx,.pptx,.txt" class="block mt-1 text-sm"></label>
      <button class="gr-btn w-full"><?= e(t('أنشئ خطتي')) ?></button>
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
      <div><b><?= count((array)($x['soc'] ?? [])) ?></b><span><?= e(t('منصة تواصل اجتماعي')) ?></span></div>
      <div><b><?= count((array)($x['ads'] ?? [])) ?></b><span><?= e(t('منصة إعلانية')) ?></span></div>
    </div><?php endif; ?>

    <h3><?= e(t('التموضع المقترح')) ?></h3>
    <?php $A = (array)($G['ai'] ?? []); if (!empty($A['positioning'])): ?><div class="gr-pos" dir="auto"><?= e((string)$A['positioning']) ?></div>
    <?php if (!empty($A['about'])): ?><p class="text-sm text-ink-700 mt-3" dir="auto"><?= e((string)$A['about']) ?></p><?php endif; ?>
    <?php if (!empty($A['audience'])): ?><p class="text-sm text-ink-700 mt-2" dir="auto"><b><?= e(t('عملاؤك:')) ?></b> <?= e((string)$A['audience']) ?></p><?php endif; ?>
    <?php if (!empty($A['usp'])): ?><h3><?= e(t('ما يميّزك')) ?></h3><ul class="list-disc ps-5 text-sm space-y-1"><?php foreach ((array)$A['usp'] as $us): ?><li dir="auto"><?= e((string)$us) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php else: ?><div class="gr-pos" dir="auto"><?= e(t('%s هي الخيار الأوضح لكل جهة تبحث عن %s، إذ تجمع بين %s و%s بخبرة محلية وتنفيذ سريع ونتائج قابلة للقياس.', $G['name'], $s1, $s2, (string)($G['kw'][0] ?? t('الجودة')))) ?></div><?php endif; ?>
    <?php if ($G['desc']): ?><p class="text-sm text-ink-600 mt-3" dir="auto"><b><?= e(t('يقول عن نفسه:')) ?></b> <?= e($G['desc']) ?></p><?php endif; ?>
    <h3><?= e(t('مجالك كما نراه')) ?></h3>
    <div class="gr-tags"><?php foreach (array_slice($G['kw'], 0, 8) as $k): ?><span><?= e($k) ?></span><?php endforeach; ?></div>
    <?php if ($G['svc']): ?><h3><?= e(t('ما تقدّمه')) ?></h3><ul class="list-disc ps-5 text-sm space-y-1"><?php foreach ($G['svc'] as $s): ?><li dir="auto"><?= e($s) ?></li><?php endforeach; ?></ul><?php endif; ?>

    <h3><?= e(t('منشوران جاهزان لشركتك')) ?></h3>
    <?php $titles = !empty($A['posts']) ? array_slice(array_map('strval', (array)$A['posts']), 0, 2) : [t('لماذا تختار الشركات %s مع %s؟ 3 أسباب لا يذكرها أحد', $s1, $G['name']), t('أبرز 5 أخطاء في %s وكيف تتجنبها قبل أن تخسر عميلًا', $s2)]; foreach ($titles as $pt): ?>
      <div class="gr-post"><b dir="auto"><?= e($pt) ?></b>
        <p class="gr-blur text-sm leading-7 mt-2" aria-hidden="true"><?= e($fake(260)) ?></p>
        <div class="gr-img gr-blur" aria-hidden="true"></div></div>
    <?php endforeach; ?>
    <div class="gr-cta"><b class="block text-ink-900 dark:text-white"><?= e(t('المحتوى والصور جاهزة')) ?></b><p class="text-sm text-ink-500 my-2"><?= e(t('أنشئ حسابًا وانشر المنشورين على حساباتك بضغطة واحدة.')) ?></p><a class="gr-btn" href="<?= e($reg) ?>"><?= e(t('أنشئ حسابًا')) ?></a></div>
  </div>

  <?php $seo = (array)($x['seo'] ?? []); if ($seo): $sok = count(array_filter($seo, function ($z) { return $z[1]; })); ?>
  <div class="gr-card gr-rv">
    <div class="flex items-center justify-between gap-3"><h2><?= e(t('50 فحصًا لتحسين ظهورك في جوجل')) ?></h2><b class="text-2xl text-blue-600"><?= $sok ?>/<?= count($seo) ?></b></div>
    <div class="h-2 rounded-full bg-ink-100 mt-3 overflow-hidden"><div class="h-full bg-blue-600 gr-bar" style="--w:<?= (int)round($sok / count($seo) * 100) ?>%"></div></div>
    <div class="grid sm:grid-cols-2 gap-x-6 mt-4">
    <?php foreach ($seo as $i => $z): $bl = $i >= 15; ?>
      <div class="gr-p<?= $bl ? ' gr-blur' : '' ?>"><span><?= $z[1] ? '<span class="text-green-600">✓</span>' : '<span class="text-red-500">✗</span>' ?> <?= e($z[0]) ?></span><small class="text-ink-500" dir="auto"><?= e((string)$z[2]) ?></small></div>
    <?php endforeach; ?>
    </div>
    <div class="gr-cta mt-4"><b><?= e(t('اطّلع على الفحوصات الـ 35 الباقية وخطة الإصلاح')) ?></b><div class="mt-3"><a class="gr-btn" href="<?= e(url('register')) ?>"><?= e(t('أنشئ حسابًا')) ?></a></div></div>
  </div>
  <?php endif; ?>

  <div class="gr-card gr-rv">
    <h2><?= e(t('ما تحصل عليه عند التسجيل')) ?></h2>
    <div class="gr-fg mt-4"><div class="gr-fx"><span>✍️</span><div><b><?= e(t('محتوى شهر كامل بالذكاء الاصطناعي')) ?></b><small><?= e(t('منشورات وتصاميم على هوية شركتك')) ?></small></div></div><div class="gr-fx"><span>📅</span><div><b><?= e(t('جدولة ونشر على كل المنصات')) ?></b><small><?= e(t('منشور واحد أو مئات دفعة واحدة')) ?></small></div></div><div class="gr-fx"><span>🎯</span><div><b><?= e(t('شركات مستهدفة وأصحاب القرار')) ?></b><small><?= e(t('أسماء ومناصب وأرقام وبريد')) ?></small></div></div><div class="gr-fx"><span>🏛️</span><div><b><?= e(t('منافسات حكومية في مجالك')) ?></b><small><?= e(t('تنبيه فور طرح أي منافسة جديدة')) ?></small></div></div><div class="gr-fx"><span>🔍</span><div><b><?= e(t('تحليل المنافسين')) ?></b><small><?= e(t('أسعارهم وعروضهم وأين يعلنون')) ?></small></div></div><div class="gr-fx"><span>📈</span><div><b><?= e(t('تقرير SEO كامل وخطة إصلاح')) ?></b><small><?= e(t('الفحوصات الخمسون بالتفصيل')) ?></small></div></div><div class="gr-fx"><span>💬</span><div><b><?= e(t('صندوق رسائل موحّد وردود تلقائية')) ?></b><small><?= e(t('واتساب وفيسبوك وإنستجرام في مكان واحد')) ?></small></div></div><div class="gr-fx"><span>🤝</span><div><b><?= e(t('CRM لمتابعة الصفقات')) ?></b><small><?= e(t('من أول تواصل حتى الإغلاق')) ?></small></div></div></div>
    <div class="text-center mt-5"><a class="gr-btn" href="<?= e(url('register')) ?>"><?= e(t('سجّل الآن')) ?></a></div>
  </div>

  <div class="gr-card gr-rv" id="targets">
    <h2><?= e(t('5 شركات مستهدفة لك')) ?></h2>
    <p class="text-sm text-ink-500 mt-1 mb-3"><?= e(t('شركات يُرجّح أن تشتري منك. اختر إحداها لعرض أصحاب القرار فيها.')) ?></p>
    <?php if (empty($G['ag'])): ?><p class="text-sm text-ink-500"><?= e(t('لم نعثر على شركات مناسبة في البحث السريع. سجّل لنبحث لك حسب المجال والمدينة والحجم.')) ?></p><?php endif; ?>
    <?php foreach ($G['ag'] as $i => $a): ?>
      <div class="gr-cw"><button type="button" class="gr-co w-full text-start" data-i="<?= $i ?>"><span class="w-10 h-10 rounded-xl bg-blue-50 text-blue-700 grid place-items-center font-extrabold overflow-hidden flex-none border border-ink-100"><?php if ($a['domain'] !== ''): ?><img src="https://www.google.com/s2/favicons?domain=<?= e(rawurlencode($a['domain'])) ?>&amp;sz=128" alt="" class="w-full h-full object-contain bg-white p-1" loading="lazy" onerror="this.replaceWith(document.createTextNode(<?= e(json_encode(mb_strtoupper(mb_substr($a['name'], 0, 1)))) ?>))"><?php else: ?><?= e(mb_strtoupper(mb_substr($a['name'], 0, 1))) ?><?php endif; ?></span><span class="flex-1 min-w-0"><b dir="auto" class="block"><?= e($a['name']) ?></b><?php if ($a['why'] !== '' || $a['domain'] !== ''): ?><small dir="auto"><?= e($a['why'] !== '' ? $a['why'] : $a['domain']) ?></small><?php endif; ?></span><small class="gr-arr"><?= e(t('أصحاب القرار')) ?> ▾</small></button>
      <div class="gr-pp hidden" id="gr-pp-<?= $i ?>"></div></div>
    <?php endforeach; ?>
    <script>
    document.querySelectorAll('.gr-co[data-i]').forEach(function (b) { b.onclick = function () {
      var i = b.dataset.i, box = document.getElementById('gr-pp-' + i), open = !box.classList.contains('hidden');
      document.querySelectorAll('.gr-pp').forEach(function (x) { x.classList.add('hidden'); }); document.querySelectorAll('.gr-co.on').forEach(function (x) { x.classList.remove('on'); });
      if (open) return; b.classList.add('on'); box.classList.remove('hidden');
      if (box.dataset.ok) return; box.innerHTML = '<p class="text-sm text-ink-500 py-3"><?= e(t('جارٍ البحث عن أصحاب القرار…')) ?></p>';
      fetch('/grow?ajax=1&co=' + i, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) { box.innerHTML = h; box.dataset.ok = 1; }).catch(function () { box.innerHTML = ''; });
    }; });
    </script>
  </div>
  <?php if (!empty($G['tn'])): ?>
  <div class="gr-card">
    <h2><?= e(t('5 منافسات مفتوحة في مجالك')) ?></h2>
    <p class="text-sm text-ink-500 mt-1 mb-3"><?= e(!empty($G['tn_any']) ? t('منافسات حكومية مفتوحة في مجالك بدول الخليج، يمكنك التقدّم إليها.') : t('منافسات حكومية مفتوحة الآن يمكنك التقدّم إليها.')) ?></p>
    <?php foreach ($G['tn'] as $t): $dl = $t['deadline'] ? (int)ceil((strtotime((string)$t['deadline']) - time()) / 86400) : null; ?>
      <a class="gr-co" href="/tender?id=<?= (int)$t['id'] ?>" target="_blank"><?= tnd_flag_svg(strtoupper((string)($t['country'] ?: 'SA')), 'tp-flag') ?><span class="flex-1 min-w-0"><b dir="auto" class="block"><?= e($t['name']) ?></b><small dir="auto"><?= e((string)$t['agency']) ?></small></span><?php if ($dl !== null): ?><small><?= e(t('متبقٍّ %s يوم', $dl)) ?></small><?php endif; ?></a>
    <?php endforeach; ?>
    <div class="gr-cta mt-3"><b class="block text-ink-900 dark:text-white"><?= e(t('تصلك كل منافسة جديدة في مجالك')) ?></b><p class="text-sm text-ink-500 my-2"><?= e(t('أنشئ حسابًا وفعّل التنبيهات، واطّلع على كراسة الشروط ومن فاز بالمنافسات السابقة.')) ?></p><a class="gr-btn" href="<?= e($reg) ?>"><?= e(t('أنشئ حسابًا')) ?></a></div>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<style>.tp-flag{display:inline-block;width:1.3rem;height:.9rem;border-radius:2px}</style>
</body></html>
<?php exit;
