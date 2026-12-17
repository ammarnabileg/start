<?php
/* مصادر إضافية لترسيات العقود (فوق GCC Tender News):
 *  - أخبار Google بالعربية والإنجليزية عن ترسية العقود في الخليج (RSS عام ومجاني)
 *  - ترسيات منصة اعتماد التي يجمعها الحصّاد المجاني في جدول tender_awards
 * كلها تُحفظ في gcc_awards بمصدر مختلف (src) فتظهر في صفحة ترسيات العقود نفسها. */

function taws_country(string $t): string
{
    $map = ['SA' => ['السعودية', 'سعودي', 'الرياض', 'جدة', 'الدمام', 'نيوم', 'Saudi', 'Riyadh', 'Jeddah', 'NEOM', 'KSA'],
        'AE' => ['الإمارات', 'إماراتي', 'دبي', 'أبوظبي', 'أبو ظبي', 'الشارقة', 'UAE', 'Dubai', 'Abu Dhabi', 'Sharjah', 'Emirates'],
        'QA' => ['قطر', 'الدوحة', 'Qatar', 'Doha'], 'KW' => ['الكويت', 'Kuwait'], 'OM' => ['عُمان', 'عمان', 'مسقط', 'Oman', 'Muscat'], 'BH' => ['البحرين', 'المنامة', 'Bahrain', 'Manama']];
    foreach ($map as $c => $ws) foreach ($ws as $w) if (mb_stripos($t, $w) !== false) return $c;
    return '';
}

/** يستخرج الشركة الفائزة والجهة من عنوان الخبر بأنماط شائعة (أفضل جهد). */
function taws_guess(string $t): array
{
    $w = ''; $c = '';
    if (preg_match('/(?:ترسية|إرساء|ترسي|يرسي|ترسيه)[^،.]*?(?:على|لـ|ل)\s*(?:شركة|تحالف|مجموعة)\s+([^،.\-–|]{3,60})/u', $t, $m)) $w = trim($m[1]);
    elseif (preg_match('/(?:شركة|مجموعة)\s+([^،.\-–|]{3,50})\s+(?:تفوز|تحصل|تظفر|توقع)/u', $t, $m)) $w = trim($m[1]);
    elseif (preg_match('/^([A-Z][\w&.\' -]{2,50}?)\s+(?:wins|awarded|secures|bags|lands|clinches)\b/u', $t, $m)) $w = trim($m[1]);
    elseif (preg_match('/awards?\s+.{0,80}?\s+(?:contract|deal|project)s?\s+to\s+([A-Z][\w&.\' -]{2,50})/u', $t, $m)) $w = trim($m[1]);
    if (preg_match('/^([^،:\-–|]{3,60}?)\s+(?:ترسي|يرسي|تُرسي|يُرسي)/u', $t, $m)) $c = trim($m[1]);
    elseif (preg_match('/^([A-Z][\w&.\' -]{2,50}?)\s+awards?\b/u', $t, $m)) $c = trim($m[1]);
    return ['winner' => mb_substr($w, 0, 120), 'client' => mb_substr($c, 0, 120)];
}

function taws_gnews_queries(): array
{
    return [
        ['q' => 'ترسية عقد مشروع when:7d', 'hl' => 'ar', 'gl' => 'SA', 'ceid' => 'SA:ar'],
        ['q' => 'ترسية مناقصة when:7d', 'hl' => 'ar', 'gl' => 'SA', 'ceid' => 'SA:ar'],
        ['q' => 'إرساء عقد الإمارات OR قطر OR الكويت OR عمان OR البحرين when:7d', 'hl' => 'ar', 'gl' => 'AE', 'ceid' => 'AE:ar'],
        ['q' => 'contract awarded Saudi OR UAE OR Qatar OR Kuwait OR Oman OR Bahrain when:7d', 'hl' => 'en', 'gl' => 'AE', 'ceid' => 'AE:en'],
        ['q' => '"wins contract" GCC OR Saudi OR Dubai when:7d', 'hl' => 'en', 'gl' => 'SA', 'ceid' => 'SA:en'],
    ];
}

/** أخبار Google (RSS). */
function taws_gnews_rows(): array
{
    $rows = []; $seen = [];
    foreach (taws_gnews_queries() as $i => $q) {
        if ($i) usleep(600000);
        $u = 'https://news.google.com/rss/search?' . http_build_query(['q' => $q['q'], 'hl' => $q['hl'], 'gl' => $q['gl'], 'ceid' => $q['ceid']]);
        $ch = function_exists('net_curl_init') ? net_curl_init($u) : curl_init($u);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (compatible; AwardsBot/1.0)']]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200 || !is_string($raw) || $raw === '') continue;
        $prev = libxml_use_internal_errors(true); $x = simplexml_load_string($raw); libxml_use_internal_errors($prev);
        if (!$x || !isset($x->channel->item)) continue;
        foreach ($x->channel->item as $it) {
            $title = trim(html_entity_decode((string)$it->title, ENT_QUOTES | ENT_HTML5, 'UTF-8')); $link = trim((string)$it->link);
            $srcName = trim((string)$it->source);
            if ($srcName !== '' && mb_substr($title, -mb_strlen(' - ' . $srcName)) === ' - ' . $srcName) $title = trim(mb_substr($title, 0, -mb_strlen(' - ' . $srcName)));
            if ($title === '' || $link === '') continue;
            // لازم يكون خبر ترسية فعلًا
            if (!preg_match('/ترسي|إرساء|ترسية|تفوز بعقد|توقيع عقد|award|wins|secures|bags|lands|clinch/iu', $title)) continue;
            $k = mb_strtolower(preg_replace('/\W+/u', '', $title));
            if (isset($seen[$k])) continue; $seen[$k] = 1;
            $ts = strtotime((string)$it->pubDate) ?: time();
            $g = taws_guess($title);
            $rows[] = ['ext' => (int)sprintf('%u', crc32($k)), 'country' => taws_country($title . ' ' . $srcName) ?: $q['gl'], 'title' => $title, 'client' => $g['client'], 'winner' => $g['winner'],
                'sector' => $srcName !== '' ? $srcName : t('أخبار'), 'value' => '', 'awarded' => date('Y-m-d H:i:s', $ts), 'published' => date('Y-m-d H:i:s', $ts), 'url' => $link];
        }
    }
    return $rows;
}

/** ترسيات اعتماد التي جمعها الحصّاد المجاني (منشورة علنًا على المنصة). */
function taws_etimad_rows(int $days = 120): array
{
    $rows = [];
    try {
        $st = db()->query("SELECT ref, tender_name, agency, activity, url, published_at, winner, award_sar, MAX(id) mid FROM tender_awards
            WHERE winner <> '' AND (published_at IS NULL OR published_at >= NOW() - INTERVAL " . max(7, $days) . " DAY) GROUP BY ref, winner, tender_name, agency, activity, url, published_at, award_sar ORDER BY mid DESC LIMIT 600");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[] = ['ext' => (int)sprintf('%u', crc32((string)$r['ref'] . '|' . mb_strtolower(trim((string)$r['winner'])))), 'country' => 'SA', 'title' => (string)$r['tender_name'],
                'client' => (string)$r['agency'], 'winner' => (string)$r['winner'], 'sector' => (string)$r['activity'],
                'value' => (float)$r['award_sar'] > 0 ? number_format((float)$r['award_sar']) . ' ' . t('ر.س') : '', 'awarded' => (string)($r['published_at'] ?? ''), 'published' => (string)($r['published_at'] ?? ''), 'url' => (string)$r['url']];
        }
    } catch (Throwable $e) {}
    return $rows;
}

/** سحب كل المصادر الإضافية. */
/** يحذف ما هو محفوظ من قبل حتى لا يُكتب فوق الترجمة والتعريب. */
function taws_only_new(array $rows, string $src): array
{
    if (!$rows) return [];
    try { $st = db()->prepare('SELECT ext_id FROM gcc_awards WHERE src = ?'); $st->execute([$src]); $have = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))); } catch (Throwable $e) { return $rows; }
    return array_values(array_filter($rows, function ($r) use ($have) { return !isset($have[(int)$r['ext']]); }));
}

/** يعرّب أخبار Google بالذكاء الاصطناعي: عنوان عربي، الدولة، الجهة، الفائز، القيمة، وملخص للخبر. */
function taws_enrich(int $max = 60): int
{
    $done = 0;
    try { $rows = db()->query("SELECT id, title, sector, country FROM gcc_awards WHERE src = 'gnews' AND (detail IS NULL OR detail = '') ORDER BY id DESC LIMIT " . (int)$max)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { return 0; }
    foreach (array_chunk($rows, 15) as $chunk) {
        $list = [];
        foreach ($chunk as $r) $list[] = ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'source' => (string)$r['sector']];
        $prompt = "أنت محرر أخبار عقود ومناقصات في الخليج. لكل خبر في القائمة أعد كائن JSON فيه:\n"
            . "id (كما هو)، title (عنوان عربي فصيح واضح؛ ترجمه إن كان بالإنجليزية)، country (رمز الدولة: SA أو AE أو QA أو KW أو OM أو BH، أو EG أو JO أو غيرها برمز ISO من حرفين؛ استنتجه من الجهة والمدن والسياق)، "
            . "client (الجهة المالكة للمشروع بالعربية أو فارغ)، winner (الشركة الفائزة بالعربية مع الاسم اللاتيني بين قوسين إن وُجد، أو فارغ)، value (قيمة العقد مع العملة بالعربية أو فارغ)، "
            . "summary (فقرتان قصيرتان بالعربية الفصحى تشرحان الخبر من العنوان دون اختراع أرقام أو تفاصيل غير موجودة).\n"
            . "أعد مصفوفة JSON فقط دون أي نص آخر.\n\n" . json_encode($list, JSON_UNESCAPED_UNICODE);
        try { $r = ai_chat([['role' => 'user', 'content' => $prompt]], 3500, 'tenders'); } catch (Throwable $e) { break; }
        $txt = (string)($r['text'] ?? '');
        if (!preg_match('/\[.*\]/su', $txt, $m)) continue;
        $arr = json_decode($m[0], true); if (!is_array($arr)) continue;
        $up = db()->prepare('UPDATE gcc_awards SET title = ?, country = ?, client = ?, winner = ?, value_text = ?, detail = ? WHERE id = ? AND src = \'gnews\'');
        $byId = []; foreach ($chunk as $c) $byId[(int)$c['id']] = $c;
        foreach ($arr as $a) {
            $id = (int)($a['id'] ?? 0); if (!isset($byId[$id])) continue;
            $o = $byId[$id];
            $title = trim((string)($a['title'] ?? '')) ?: (string)$o['title'];
            $cc = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)($a['country'] ?? '')), 0, 2)) ?: (string)$o['country'];
            $sum = trim((string)($a['summary'] ?? ''));
            $det = ['facts' => [], 'scope' => '', 'story' => $sum !== '' ? array_values(array_filter(array_map('trim', preg_split('/\n+/u', $sum)))) : [], 'sources' => $o['sector'] ? [(string)$o['sector']] : []];
            $up->execute([mb_substr($title, 0, 600), $cc, mb_substr(trim((string)($a['client'] ?? '')), 0, 400) ?: null, mb_substr(trim((string)($a['winner'] ?? '')), 0, 600) ?: null,
                mb_substr(trim((string)($a['value'] ?? '')), 0, 300) ?: null, json_encode($det, JSON_UNESCAPED_UNICODE), $id]);
            $done++;
        }
    }
    return $done;
}

function taws_pull_extra(): array
{
    $out = [];
    try { $out['gnews'] = tnd_awards_ingest(taws_only_new(taws_gnews_rows(), 'gnews'), 'gnews'); } catch (Throwable $e) { $out['gnews'] = ['error' => $e->getMessage()]; }
    try { $out['etimad'] = tnd_awards_ingest(taws_etimad_rows(), 'etimad'); } catch (Throwable $e) { $out['etimad'] = ['error' => $e->getMessage()]; }
    $out['enriched'] = taws_enrich();
    save_setting('awards_extra_at', gmdate('c'));
    return $out;
}
/** يومي: مرة كل 6 ساعات على الأكثر. */
function taws_tick(): array
{
    $at = strtotime((string)setting('awards_extra_at', '')) ?: 0;
    if ($at > time() - 6 * 3600) { taws_enrich(30); return []; }
    return taws_pull_extra();
}
