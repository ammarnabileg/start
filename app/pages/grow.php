<?php
/** أداة مجانية للزوار (من غير أي تكلفة): موقع + ملف الشركة ← بوزيشننج وتفاصيل، عنواين بوستين (والمحتوى متموّه)،
 *  5 جهات مستهدفة من داتا المنافسات عندنا، ولما يختار جهة: 5 أشخاص من Apollo (البحث عن الأشخاص مابيخصمش كريديت،
 *  ومابنكشفش إيميل ولا رقم). مفيش ذكاء اصطناعي ولا Apify هنا عشان التكلفة صفر. */
$siteName = setting('site_name', 'Shohad');
$CTRY = grow_countries(); $LANGS = grow_langs();
$G = $_SESSION['grow'] ?? null; $err = ''; $GC = grow_cfg();
if (!$GC['on']) redirect(url('register'));
// الرئيسية هي مدخل الفانل: /grow من غير تقرير ولا خطأ بيرجع لفورم الرئيسية
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !$G && empty($_GET['c'])) redirect(url('home') . '#start');
$stop = ['the','and','for','with','from','your','our','you','are','that','this','more','about','home','contact','services','service','company','www','http','https','com',
    'في','من','على','إلى','الى','عن','مع','هذا','هذه','التي','الذي','كل','أو','او','ثم','قد','لقد','نحن','لدينا','خدمات','خدماتنا','شركة','الشركة','تواصل','اتصل','الرئيسية','المزيد','عملائنا','أفضل','افضل','جميع','حول','لكم','لك','بها','فيها'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cc = strtoupper((string)($_POST['c'] ?? 'SA')); if (!isset($CTRY[$cc])) $cc = 'SA'; $cEn = $CTRY[$cc]; $lg = (string)($_POST['l'] ?? 'en'); if (!isset($LANGS[$lg])) $lg = 'en'; $lgEn = $LANGS[$lg][1];
    $u = trim((string)($_POST['u'] ?? '')); if ($u !== '' && !preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
    // حد بسيط عشان محدش يستخدم السيرفر كأداة سحب: 5 في اليوم لكل زائر
    $st = json_decode((string)setting('grow_state', ''), true); if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd'), 'ip' => [], 'ap' => 0];
    $iph = substr(sha1(client_ip()), 0, 12);
    if ($u === '') $err = 'Please enter your website URL.';
    elseif (!current_user() && ($st['ip'][$iph] ?? 0) >= $GC['ip']) $err = 'You have reached today\'s limit. Create an account to continue.';
    else {
        $st['ip'][$iph] = ($st['ip'][$iph] ?? 0) + 1; save_setting('grow_state', json_encode($st));
        $x = []; try { $x = anl_extra($u); } catch (Throwable $e) {}
        $r = safe_fetch($u, ['max' => 2500000, 'accept' => '~html~i', 'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36']);
        $html = empty($r['err']) ? (string)$r['body'] : '';
        if ($html === '' && !$x) { unset($_SESSION['grow']); $G = null; } if ($html === '' && !$x) $err = 'We could not read your website. Check the URL, or make sure the site does not block automated visits.';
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
            $name = trim((string)($x['title'] ?? '')); $name = trim(preg_split('/\s[\|\-–,:]\s/u', $name)[0] ?? $name) ?: (string)parse_url($u, PHP_URL_HOST);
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
    if (!$pp) echo '<p class="text-sm text-ink-500 py-2">No decision makers found in a quick search. Try another company, or sign up for a deeper search.</p>';
    foreach ($pp as $p) echo '<div class="gr-p"><span><b dir="auto">' . e($p['name']) . '</b><br><small class="text-ink-500" dir="auto">' . e($p['title']) . '</small></span><span class="gr-blur" aria-hidden="true">+966 5x xxx xxxx · name@company.com</span></div>';
    echo '<div class="text-center mt-3"><a class="gr-btn" href="' . e(url('register')) . '">Unlock phone numbers and emails</a></div>';
    exit;
}
$reg = url('register');
$fake = function (int $len) { $w = ['content', 'clients', 'growth', 'quality', 'results', 'market', 'strategy', 'brand', 'team', 'value', 'pipeline', 'reach']; $o = ''; while (strlen($o) < $len) $o .= $w[random_int(0, count($w) - 1)] . ' '; return trim($o); };
?><!doctype html>
<html lang="en" dir="ltr">
<head>
<?php page_head('Free Growth Plan for Your Company · ' . $siteName); ?>
<meta name="description" content="Enter your website and get your positioning, ready posts, a 50 point SEO audit, target companies with their decision makers, and open tenders in your field, in 60 seconds.">
<style>
.dark body,body{background:#F6FBF8}.gr-hero{text-align:center;padding:3.5rem 0 1rem}.gr .gr-hero h1{font-size:clamp(2rem,5vw,3.3rem);line-height:1.12;letter-spacing:-.02em}.gr-hero h1 em{font-style:normal;background:linear-gradient(90deg,rgb(var(--brand-600)),rgb(var(--brand-500)));-webkit-background-clip:text;color:transparent}.gr-pill{display:inline-flex;gap:.4rem;align-items:center;font-size:.8rem;font-weight:700;color:rgb(var(--brand-600));background:rgb(var(--brand-50));border:1px solid rgb(var(--brand-100));border-radius:999px;padding:.35rem .8rem}.gr-pill i{width:8px;height:8px;border-radius:50%;background:rgb(var(--brand-500));box-shadow:0 0 0 4px rgb(34 197 94/.2);animation:grPulse 1.6s infinite}@keyframes grPulse{50%{box-shadow:0 0 0 8px rgb(34 197 94/0)}}
.gr-form{max-width:760px;margin:1.6rem auto 0;text-align:start;box-shadow:0 30px 60px -30px rgb(37 235 136/.45)}.gr-trust{display:flex;flex-wrap:wrap;justify-content:center;gap:.5rem 1.4rem;font-size:.85rem;color:rgb(var(--ink-600));margin-top:1rem}.gr-sec{margin-top:4rem}.gr .gr-sec>h2{text-align:center;font-size:clamp(1.5rem,3.5vw,2.1rem)}.gr-sec>p.sub{text-align:center;color:rgb(var(--ink-500));max-width:560px;margin:.5rem auto 0}
.gr-steps{display:grid;gap:1rem;margin-top:1.6rem}@media(min-width:700px){.gr-steps{grid-template-columns:repeat(3,1fr)}}.gr-step{background:rgb(var(--surface));border:1px solid rgb(var(--ink-100));border-radius:18px;padding:1.3rem}.gr-step b{display:grid;place-items:center;width:2.2rem;height:2.2rem;border-radius:12px;background:linear-gradient(135deg,rgb(var(--brand-600)),rgb(var(--brand-500)));color:#fff;margin-bottom:.7rem}
.gr-faq details{background:rgb(var(--surface));border:1px solid rgb(var(--ink-100));border-radius:14px;padding:1rem 1.2rem;margin-top:.6rem}.gr-faq summary{font-weight:700;cursor:pointer;color:rgb(var(--ink-900))}.gr-faq p{color:rgb(var(--ink-600));margin-top:.5rem;font-size:.92rem}
.gr-final{margin-top:4rem;border-radius:24px;padding:2.4rem 1.5rem;text-align:center;color:#fff;background:linear-gradient(135deg,#1E8A54,rgb(var(--brand-600)) 55%,rgb(var(--brand-500)))}.gr .gr-final h2{color:#fff!important;font-size:1.8rem}.gr-final .gr-btn{background:rgb(var(--surface));color:rgb(var(--brand-600));margin-top:1.2rem}
.gr-num{display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem;max-width:620px;margin:2rem auto 0}.gr-num div{text-align:center}.gr-num b{display:block;font-size:1.9rem;font-weight:800;color:rgb(var(--ink-900))}.gr-num span{font-size:.8rem;color:rgb(var(--ink-500))}
.gr-load{display:none;margin-top:.8rem;font-size:.9rem;color:rgb(var(--brand-600));font-weight:600;text-align:center}.gr-load.on{display:block}
body{background:#F6FBF8}.dark body{background:#0B2016}
.gr{max-width:820px;margin:0 auto;padding:1.25rem 1rem 4rem}
.gr-card{background:rgb(var(--surface));border:1px solid rgb(var(--ink-100));border-radius:20px;padding:1.4rem;box-shadow:0 10px 30px -20px rgb(15 42 29/.25);margin-top:1rem}.dark .gr-card{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.08)}
.gr h1{font-size:1.6rem;font-weight:800;color:rgb(var(--ink-900));line-height:1.5}.dark .gr h1,.dark .gr h2,.dark .gr h3{color:rgb(var(--ink-800))}
.gr h2{font-size:1.2rem;font-weight:800;color:rgb(var(--ink-900))}.gr h3{font-weight:800;color:rgb(var(--ink-900));margin:1.3rem 0 .6rem}
.gr-in{width:100%;border:1px solid rgb(var(--ink-300));border-radius:12px;padding:.7rem .9rem;background:rgb(var(--surface));color:rgb(var(--ink-900))}.dark .gr-in{background:rgb(var(--ink-50));color:rgb(var(--ink-800));border-color:rgb(255 255 255/.12)}
.gr-btn{display:inline-flex;align-items:center;justify-content:center;font-weight:700;border-radius:12px;padding:.75rem 1.3rem;background:rgb(var(--brand-600));color:#fff}.gr-btn:hover{background:rgb(var(--brand-600))}
.gr-blur{filter:blur(6px);user-select:none;pointer-events:none}
.gr-tags{display:flex;flex-wrap:wrap;gap:.4rem}.gr-tags span{font-size:.8rem;font-weight:700;padding:.3rem .7rem;border-radius:999px;background:rgb(var(--brand-50));color:rgb(var(--brand-600))}
.gr-pos{border-inline-start:4px solid rgb(var(--brand-600));background:rgb(var(--ink-50));border-radius:12px;padding:.9rem 1rem;line-height:1.9;font-size:.95rem}.dark .gr-pos{background:rgb(var(--ink-50))}
.gr-post{border:1px solid rgb(var(--ink-100));border-radius:14px;padding:1rem;margin-bottom:.8rem}.dark .gr-post{border-color:rgb(255 255 255/.07)}
.gr-img{height:150px;border-radius:12px;background:linear-gradient(135deg,rgb(var(--brand-600)),rgb(var(--brand-500)) 60%,rgb(var(--brand-500)));margin-top:.7rem}
.gr-co{display:flex;align-items:center;gap:.8rem;border:1px solid rgb(var(--ink-200));border-radius:14px;padding:.8rem 1rem;margin-bottom:.55rem;color:inherit}.gr-co:hover,.gr-co.on{border-color:rgb(var(--brand-600));background:rgb(var(--brand-50))}.dark .gr-co:hover,.dark .gr-co.on{background:rgb(37 235 136/.15)}
.gr-co b{flex:1}.gr-pp{margin:-.3rem 0 .8rem;padding:.6rem 1rem 1rem;border:1px solid rgb(var(--brand-100));border-top:0;border-radius:0 0 14px 14px;background:#F9FEFC}.dark .gr-pp{background:#0B2418;border-color:rgb(37 235 136/.3)}.gr-co small{color:rgb(var(--ink-500))}
.gr-p{display:flex;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid rgb(var(--ink-100));font-size:.9rem}.dark .gr-p{border-color:rgb(255 255 255/.06)}
.gr-cta{border:1px solid rgb(var(--brand-100));border-radius:16px;padding:1.2rem;text-align:center;background:rgb(var(--surface));box-shadow:0 18px 40px -20px rgb(37 235 136/.45)}.dark .gr-cta{background:rgb(var(--ink-50))}
.gr-err{margin-top:1rem;border:1px solid #fecaca;background:rgb(var(--red-50));color:#b91c1c;border-radius:12px;padding:.7rem .9rem;font-size:.88rem}
.gr-k{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.6rem}@media(max-width:560px){.gr-k{grid-template-columns:repeat(2,minmax(0,1fr))}}
.gr-k div{border:1px solid rgb(var(--ink-100));border-radius:12px;padding:.7rem;text-align:center}.gr-k b{display:block;font-size:1.3rem;font-weight:800;color:rgb(var(--brand-600))}.gr-k span{font-size:.75rem;color:rgb(var(--ink-500))}
.gr-ft{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.45rem .9rem;font-size:.86rem}@media(min-width:640px){.gr-ft{grid-template-columns:repeat(3,minmax(0,1fr))}}.gr-ft span{color:rgb(var(--ink-700))}.dark .gr-ft span{color:rgb(var(--ink-600))}.gr-ft span::first-letter{color:rgb(var(--brand-700))}
#gr-cv{position:fixed;inset:0;z-index:-1;pointer-events:none}body{position:relative;z-index:0}
.gr-card{animation:grIn .7s cubic-bezier(.2,.8,.2,1) both}.gr-rv{opacity:0;transform:translateY(24px);transition:opacity .7s,transform .7s cubic-bezier(.2,.8,.2,1);animation:none}.gr-rv.vis{opacity:1;transform:none}
@keyframes grIn{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}
.gr-bar{width:0;transition:width 1.4s cubic-bezier(.2,.8,.2,1)}.vis .gr-bar{width:var(--w)}
.gr-btn{transition:transform .2s,box-shadow .2s}.gr-btn:hover{transform:translateY(-2px);box-shadow:0 12px 24px -10px #078A4C}
.gr-co{transition:transform .2s,border-color .2s,background .2s}.gr-co:hover{transform:translateX(-3px)}
@media(prefers-reduced-motion:reduce){.gr-card,.gr-rv{animation:none;opacity:1;transform:none;transition:none}}
.gr-fg{display:grid;gap:.7rem}@media(min-width:640px){.gr-fg{grid-template-columns:1fr 1fr}}.gr-fx{display:flex;gap:.8rem;align-items:flex-start;border:1px solid rgb(var(--ink-100));border-radius:14px;padding:.9rem;transition:transform .2s,box-shadow .2s,border-color .2s}.gr-fx:hover{transform:translateY(-3px);border-color:rgb(var(--brand-200));box-shadow:0 14px 30px -18px #078A4C}.gr-fx>span{font-size:1.5rem}.gr-fx b{display:block;color:rgb(var(--ink-900))}.dark .gr-fx b{color:rgb(var(--ink-800))}.dark .gr-fx{border-color:rgb(255 255 255/.08)}.gr-fx small{color:rgb(var(--ink-500))}
</style>
<?= grow_picker_css() ?>
</head>
<body class="font-sans"><canvas id="gr-cv" aria-hidden="true"></canvas>
<script>(function(){var c=document.getElementById('gr-cv'),x=c.getContext('2d'),P=[],W,H,R=matchMedia('(prefers-reduced-motion:reduce)').matches;
function sz(){W=c.width=innerWidth;H=c.height=innerHeight;P=[];for(var i=0;i<Math.min(70,W/18);i++)P.push({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.4,vy:(Math.random()-.5)*.4});}
function f(){x.clearRect(0,0,W,H);for(var i=0;i<P.length;i++){var p=P[i];p.x+=p.vx;p.y+=p.vy;if(p.x<0||p.x>W)p.vx*=-1;if(p.y<0||p.y>H)p.vy*=-1;x.fillStyle='rgba(7,138,76,.35)';x.beginPath();x.arc(p.x,p.y,1.8,0,7);x.fill();
for(var j=i+1;j<P.length;j++){var q=P[j],dd=Math.hypot(p.x-q.x,p.y-q.y);if(dd<130){x.strokeStyle='rgba(7,138,76,'+(.18*(1-dd/130))+')';x.beginPath();x.moveTo(p.x,p.y);x.lineTo(q.x,q.y);x.stroke();}}}if(!R)requestAnimationFrame(f);}
addEventListener('resize',sz);sz();f();
addEventListener('DOMContentLoaded',function(){var o=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('vis');o.unobserve(e.target);}});},{threshold:.12});document.querySelectorAll('.gr-rv').forEach(function(el){o.observe(el);});
document.querySelectorAll('form.gr-f').forEach(function(f){f.addEventListener('submit',function(){var b=f.querySelector('button.gr-btn'),l=f.querySelector('.gr-load');b.disabled=true;b.style.opacity=.7;if(l){l.classList.add('on');var m=['Reading your website…','Running 50 SEO checks…','Finding companies that buy from you…','Matching open tenders…','Writing your positioning…'],k=0;l.textContent=m[0];setInterval(function(){k=(k+1)%m.length;l.textContent=m[k];},2200);}});});});})();</script>
<div class="gr" style="max-width:980px">
  <div class="flex items-center justify-between"><a href="<?= e(url('home')) ?>" class="font-extrabold text-lg text-ink-900"><?= e($siteName) ?></a><div class="flex items-center gap-3"><a href="<?= e(url('login')) ?>" class="text-sm font-semibold text-ink-700">Log in</a><a href="<?= e($reg) ?>" class="gr-btn !py-2 !px-4 text-sm">Sign up</a></div></div>

  <?php $form = function () use ($G, $LANGS) { ?>
    <form method="post" action="/grow" enctype="multipart/form-data" class="gr-f gr-card gr-form space-y-3">
      <?= csrf_field() ?>
      <div class="flex flex-wrap gap-2"><input class="gr-in flex-1 min-w-[14rem]" name="u" value="<?= e((string)($G['u'] ?? '')) ?>" placeholder="yourcompany.com" dir="ltr" required>
      <?= grow_country_picker((string)($G['c'] ?? ($_POST['c'] ?? ($_GET['c'] ?? 'SA'))), 'light', 'Search countries…') ?><select name="l" class="gr-in !w-auto" title="Report language"><?php foreach ($LANGS as $k => $v): ?><option value="<?= $k ?>" <?= ($G['l'] ?? ($_POST['l'] ?? 'en')) === $k ? 'selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
      <label class="block text-sm text-ink-600">Company profile (PDF, Word or PowerPoint), optional<input type="file" name="f" accept=".pdf,.docx,.pptx,.txt" class="block mt-1 text-sm"></label>
      <button class="gr-btn w-full !py-3.5 text-base">Get my growth plan</button>
      <div class="gr-load"></div>
    </form>
  <?php }; ?>

  <?php if (!$G): ?>
  <section class="gr-hero">
    <span class="gr-pill"><i></i> Results in about 60 seconds</span>
    <h1 class="mt-4">Find out who will <em>buy from you</em> next</h1>
    <p class="text-ink-600 text-lg mt-4 max-w-2xl mx-auto">Enter your website. We analyze your business and show you your positioning, ready posts, a 50 point SEO audit, 5 target companies with their decision makers, and open government tenders in your field.</p>
    <?php $form(); ?>
    <?php if ($err): ?><div class="gr-err max-w-[760px] mx-auto"><?= e($err) ?></div><?php endif; ?>
    <div class="gr-trust"><span>✓ Real companies and people</span><span>✓ 150 countries</span><span>✓ Arabic, English, French reports</span></div>
    <div class="gr-num"><div><b>50</b><span>SEO checks</span></div><div><b>5</b><span>target companies</span></div><div><b>5</b><span>open tenders</span></div></div>
  </section>

  <section class="gr-sec gr-rv">
    <h2>Everything your next quarter needs, in one report</h2>
    <p class="sub">Built from your own website, not a generic template.</p>
    <div class="gr-fg mt-6">
      <div class="gr-fx"><span>🧭</span><div><b>Sharp positioning</b><small>A clear statement of who you serve and why you win, plus your 3 strongest differentiators.</small></div></div>
      <div class="gr-fx"><span>🎯</span><div><b>5 companies likely to buy</b><small>Real companies in your chosen country, with the reason each one needs you.</small></div></div>
      <div class="gr-fx"><span>👤</span><div><b>Their decision makers</b><small>Names and titles of the people who sign the deal.</small></div></div>
      <div class="gr-fx"><span>🏛️</span><div><b>Open tenders in your field</b><small>Government opportunities you can bid on right now.</small></div></div>
      <div class="gr-fx"><span>📈</span><div><b>50 point SEO audit</b><small>Exactly what stops Google from sending you customers.</small></div></div>
      <div class="gr-fx"><span>✍️</span><div><b>2 ready posts</b><small>Headlines, copy and visuals written for your brand.</small></div></div>
    </div>
  </section>

  <section class="gr-sec gr-rv">
    <h2>How it works</h2>
    <div class="gr-steps">
      <div class="gr-step"><b>1</b><h3 class="!m-0">Enter your website</h3><p class="text-sm text-ink-600 mt-1">Pick your target country and report language. Add your company profile for sharper results.</p></div>
      <div class="gr-step"><b>2</b><h3 class="!m-0">We analyze your business</h3><p class="text-sm text-ink-600 mt-1">We read your site, audit it, and match you with buyers and tenders in your market.</p></div>
      <div class="gr-step"><b>3</b><h3 class="!m-0">Act on it</h3><p class="text-sm text-ink-600 mt-1">Reach the decision makers, publish your posts, and bid on the tenders.</p></div>
    </div>
  </section>

  <section class="gr-sec gr-rv gr-faq" style="max-width:760px;margin-inline:auto">
    <h2 class="text-center">Questions</h2>
    <details><summary>Where do the companies and people come from?</summary><p>We match your business against company databases for the country you choose and show the senior people who usually make the buying decision.</p></details>
    <details><summary>Which countries are supported?</summary><p>Target companies work for about 150 countries. Tenders currently cover the Gulf region.</p></details>
    <details><summary>Do you store my website data?</summary><p>We only read your public pages to build the report. Your uploaded profile is used for this report only.</p></details>
  </section>

  <section class="gr-final gr-rv">
    <h2>Your next client is already out there</h2>
    <p class="opacity-90 mt-2">See who it is in about 60 seconds.</p>
    <a href="#top" onclick="window.scrollTo({top:0,behavior:'smooth'});return false;" class="gr-btn">Get my growth plan</a>
  </section>
  <?php else: ?>
  <?php $form(); ?>
  <?php if ($err): ?><div class="gr-err"><?= e($err) ?></div><?php endif; ?>
  <?php endif; ?>

  <?php if ($G): $x = (array)$G['x']; $chk = (array)($x['chk'] ?? []); $ok = count(array_filter($chk, function ($c) { return $c[1]; })); $svc = $G['svc'] ?: array_slice($G['kw'], 0, 3); $s1 = (string)($svc[0] ?? 'your services'); $s2 = (string)($svc[1] ?? $s1); ?>
  <div class="gr-card">
    <div class="text-sm text-ink-500" dir="ltr"><?= e((string)parse_url($G['u'], PHP_URL_HOST)) ?></div>
    <h2 class="mt-1"><?= e($G['name']) ?></h2>
    <?php if ($chk): ?><div class="gr-k mt-4">
      <div><b><?= (int)round($ok / max(1, count($chk)) * 100) ?>%</b><span><?= e('Website readiness') ?></span></div>
      <div><b><?= number_format(((int)($x['ms'] ?? 0)) / 1000, 1) ?>s</b><span><?= e('Load time') ?></span></div>
      <div><b><?= count((array)($x['soc'] ?? [])) ?></b><span><?= e('Social platforms') ?></span></div>
      <div><b><?= count((array)($x['ads'] ?? [])) ?></b><span><?= e('Ad platforms') ?></span></div>
    </div><?php endif; ?>

    <h3><?= e('Suggested positioning') ?></h3>
    <?php $A = (array)($G['ai'] ?? []); if (!empty($A['positioning'])): ?><div class="gr-pos" dir="auto"><?= e((string)$A['positioning']) ?></div>
    <?php if (!empty($A['about'])): ?><p class="text-sm text-ink-700 mt-3" dir="auto"><?= e((string)$A['about']) ?></p><?php endif; ?>
    <?php if (!empty($A['audience'])): ?><p class="text-sm text-ink-700 mt-2" dir="auto"><b><?= e('Your buyers:') ?></b> <?= e((string)$A['audience']) ?></p><?php endif; ?>
    <?php if (!empty($A['usp'])): ?><h3><?= e('What sets you apart') ?></h3><ul class="list-disc ps-5 text-sm space-y-1"><?php foreach ((array)$A['usp'] as $us): ?><li dir="auto"><?= e((string)$us) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php else: ?><div class="gr-pos" dir="auto"><?= e(sprintf('%s is the clearest choice for anyone looking for %s, combining %s and %s with local expertise, fast delivery and measurable results.', $G['name'], $s1, $s2, (string)($G['kw'][0] ?? 'quality'))) ?></div><?php endif; ?>
    <?php if ($G['desc']): ?><p class="text-sm text-ink-600 mt-3" dir="auto"><b><?= e('How you describe yourself:') ?></b> <?= e($G['desc']) ?></p><?php endif; ?>
    <h3><?= e('Your field as we see it') ?></h3>
    <div class="gr-tags"><?php foreach (array_slice($G['kw'], 0, 8) as $k): ?><span><?= e($k) ?></span><?php endforeach; ?></div>
    <?php if ($G['svc']): ?><h3><?= e('What you offer') ?></h3><ul class="list-disc ps-5 text-sm space-y-1"><?php foreach ($G['svc'] as $s): ?><li dir="auto"><?= e($s) ?></li><?php endforeach; ?></ul><?php endif; ?>

    <h3><?= e('2 posts ready for your brand') ?></h3>
    <?php $titles = !empty($A['posts']) ? array_slice(array_map('strval', (array)$A['posts']), 0, 2) : [sprintf('Why companies choose %s with %s: 3 reasons nobody mentions', $s1, $G['name']), sprintf('5 common mistakes in %s and how to avoid them before you lose a client', $s2)]; foreach ($titles as $pt): ?>
      <div class="gr-post"><b dir="auto"><?= e($pt) ?></b>
        <p class="gr-blur text-sm leading-7 mt-2" aria-hidden="true"><?= e($fake(260)) ?></p>
        <div class="gr-img gr-blur" aria-hidden="true"></div></div>
    <?php endforeach; ?>
    <div class="gr-cta"><b class="block text-ink-900 dark:text-white"><?= e('Copy and visuals are ready') ?></b><p class="text-sm text-ink-500 my-2"><?= e('Create an account and publish both posts to your channels in one click.') ?></p><a class="gr-btn" href="<?= e($reg) ?>"><?= e('Create account') ?></a></div>
  </div>

  <?php $seo = (array)($x['seo'] ?? []); if ($seo): $sok = count(array_filter($seo, function ($z) { return $z[1]; })); ?>
  <div class="gr-card gr-rv">
    <div class="flex items-center justify-between gap-3"><h2><?= e('50 point SEO audit') ?></h2><b class="text-2xl text-blue-600"><?= $sok ?>/<?= count($seo) ?></b></div>
    <div class="h-2 rounded-full bg-ink-100 mt-3 overflow-hidden"><div class="h-full bg-blue-600 gr-bar" style="--w:<?= (int)round($sok / count($seo) * 100) ?>%"></div></div>
    <div class="grid sm:grid-cols-2 gap-x-6 mt-4">
    <?php foreach ($seo as $i => $z): $bl = $i >= 15; ?>
      <div class="gr-p<?= $bl ? ' gr-blur' : '' ?>"><span><?= $z[1] ? '<span class="text-green-600">✓</span>' : '<span class="text-red-500">✗</span>' ?> <?= e($z[0]) ?></span><small class="text-ink-500" dir="auto"><?= e((string)$z[2]) ?></small></div>
    <?php endforeach; ?>
    </div>
    <div class="gr-cta mt-4"><b><?= e('See the other 35 checks and your fix plan') ?></b><div class="mt-3"><a class="gr-btn" href="<?= e(url('register')) ?>"><?= e('Create account') ?></a></div></div>
  </div>
  <?php endif; ?>

  <div class="gr-card gr-rv">
    <h2><?= e('What you get when you sign up') ?></h2>
    <div class="gr-fg mt-4"><div class="gr-fx"><span>✍️</span><div><b>A month of AI content</b><small>Posts and visuals in your brand voice</small></div></div><div class="gr-fx"><span>📅</span><div><b>Schedule to every platform</b><small>One post or hundreds at once</small></div></div><div class="gr-fx"><span>🎯</span><div><b>Target companies and decision makers</b><small>Names, titles, phones and emails</small></div></div><div class="gr-fx"><span>🏛️</span><div><b>Government tenders in your field</b><small>Alerts the moment a new one opens</small></div></div><div class="gr-fx"><span>🔍</span><div><b>Competitor analysis</b><small>Their prices, offers and where they advertise</small></div></div><div class="gr-fx"><span>📈</span><div><b>Full SEO report and fix plan</b><small>All 50 checks in detail</small></div></div><div class="gr-fx"><span>💬</span><div><b>Unified inbox and auto replies</b><small>WhatsApp, Facebook and Instagram in one place</small></div></div><div class="gr-fx"><span>🤝</span><div><b>CRM for your deals</b><small>From first contact to closed deal</small></div></div></div>
    <div class="text-center mt-5"><a class="gr-btn" href="<?= e(url('register')) ?>"><?= e('Sign up now') ?></a></div>
  </div>

  <div class="gr-card gr-rv" id="targets">
    <h2><?= e('5 target companies for you') ?></h2>
    <p class="text-sm text-ink-500 mt-1 mb-3"><?= e('Companies likely to buy from you. Pick one to see its decision makers.') ?></p>
    <?php if (empty($G['ag'])): ?><p class="text-sm text-ink-500"><?= e('No matching companies in the quick search. Sign up to search by industry, city and size.') ?></p><?php endif; ?>
    <?php foreach ($G['ag'] as $i => $a): ?>
      <div class="gr-cw"><button type="button" class="gr-co w-full text-start" data-i="<?= $i ?>"><span class="w-10 h-10 rounded-xl bg-blue-50 text-blue-700 grid place-items-center font-extrabold overflow-hidden flex-none border border-ink-100"><?php if ($a['domain'] !== ''): ?><img src="https://www.google.com/s2/favicons?domain=<?= e(rawurlencode($a['domain'])) ?>&amp;sz=128" alt="" class="w-full h-full object-contain bg-white p-1" loading="lazy" onerror="this.replaceWith(document.createTextNode(<?= e(json_encode(mb_strtoupper(mb_substr($a['name'], 0, 1)))) ?>))"><?php else: ?><?= e(mb_strtoupper(mb_substr($a['name'], 0, 1))) ?><?php endif; ?></span><span class="flex-1 min-w-0"><b dir="auto" class="block"><?= e($a['name']) ?></b><?php if ($a['why'] !== '' || $a['domain'] !== ''): ?><small dir="auto"><?= e($a['why'] !== '' ? $a['why'] : $a['domain']) ?></small><?php endif; ?></span><small class="gr-arr"><?= e('Decision makers') ?> ▾</small></button>
      <div class="gr-pp hidden" id="gr-pp-<?= $i ?>"></div></div>
    <?php endforeach; ?>
    <script>
    document.querySelectorAll('.gr-co[data-i]').forEach(function (b) { b.onclick = function () {
      var i = b.dataset.i, box = document.getElementById('gr-pp-' + i), open = !box.classList.contains('hidden');
      document.querySelectorAll('.gr-pp').forEach(function (x) { x.classList.add('hidden'); }); document.querySelectorAll('.gr-co.on').forEach(function (x) { x.classList.remove('on'); });
      if (open) return; b.classList.add('on'); box.classList.remove('hidden');
      if (box.dataset.ok) return; box.innerHTML = '<p class="text-sm text-ink-500 py-3"><?= e('Finding decision makers…') ?></p>';
      fetch('/grow?ajax=1&co=' + i, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) { box.innerHTML = h; box.dataset.ok = 1; }).catch(function () { box.innerHTML = ''; });
    }; });
    </script>
  </div>
  <?php if (!empty($G['tn'])): ?>
  <div class="gr-card">
    <h2><?= e('Open tenders in your field') ?></h2>
    <p class="text-sm text-ink-500 mt-1 mb-3"><?= e(!empty($G['tn_any']) ? 'Open government tenders in your field across the Gulf.' : 'Open government tenders you can bid on now.') ?></p>
    <?php foreach ($G['tn'] as $t): $dl = $t['deadline'] ? (int)ceil((strtotime((string)$t['deadline']) - time()) / 86400) : null; ?>
      <a class="gr-co" href="/tender?id=<?= (int)$t['id'] ?>" target="_blank"><?= tnd_flag_svg(strtoupper((string)($t['country'] ?: 'SA')), 'tp-flag') ?><span class="flex-1 min-w-0"><b dir="auto" class="block"><?= e($t['name']) ?></b><small dir="auto"><?= e((string)$t['agency']) ?></small></span><?php if ($dl !== null): ?><small><?= e($dl . ' days left') ?></small><?php endif; ?></a>
    <?php endforeach; ?>
    <div class="gr-cta mt-3"><b class="block text-ink-900 dark:text-white"><?= e('Get every new tender in your field') ?></b><p class="text-sm text-ink-500 my-2"><?= e('Create an account to turn on alerts, read the tender documents, and see who won past tenders.') ?></p><a class="gr-btn" href="<?= e($reg) ?>"><?= e('Create account') ?></a></div>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<style>.tp-flag{display:inline-block;width:1.3rem;height:.9rem;border-radius:2px}</style>
</body></html>
<?php exit;
