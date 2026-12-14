<?php
/**
 * مراقبة إصدارات Hugging Face: كل كام ساعة بنشوف موديلات/مساحات/داتاسيتس حسابات الشركة على Hugging Face
 * (API عام مجاني بلا مفتاح). أي إصدار جديد أو تحديث لموديل أو تخطّي ألف صوت في ليدربورد/أرينا
 * بيتحوّل لمسودة منشور لينكدإن (عربي + إنجليزي) ونص قصير لـ X داخل خطة محتوى "إصدارات Hugging Face".
 * المسودات لا تُنشر تلقائيًا: المستخدم يراجعها ويعتمدها فتنتقل لمخزون المحتوى.
 */

const HFW_EVERY = 3 * 3600;      // كل 3 ساعات
const HFW_MAX_POSTS = 3;         // حد أقصى للمسودات في الدورة الواحدة (منع الإغراق)

function hfw_orgs(?int $wid = null): array
{
    $wid = $wid ?: (int)ws('id');
    $v = json_decode((string)setting('hfw_orgs_' . $wid, '[]'), true);
    return array_values(array_filter(array_map('strval', is_array($v) ? $v : []), function ($o) { return (bool)preg_match('/^[\w.-]{1,96}$/', $o); }));
}

function hfw_save_orgs(string $raw): array
{
    $out = [];
    foreach (preg_split('/[\s,،;]+/u', $raw) as $o) {
        $o = trim(preg_replace('~^https?://(www\.)?huggingface\.co/~i', '', trim($o)), '/ ');
        $o = explode('/', $o)[0];
        if ($o !== '' && preg_match('/^[\w.-]{1,96}$/', $o)) $out[$o] = $o;
    }
    $out = array_slice(array_values($out), 0, 5);
    save_setting('hfw_orgs_' . (int)ws('id'), json_encode($out));
    return $out;
}

function hfw_get(string $url, int $timeout = 15): ?string
{
    $ch = net_curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_USERAGENT => 'Mozilla/5.0']);
    $x = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($x !== false && $code >= 200 && $code < 300) ? (string)$x : null;
}

/** لقطة حالية لكل مستودعات الحساب */
function hfw_snapshot(string $org): array
{
    $out = [];
    foreach (['model' => 'models', 'space' => 'spaces', 'dataset' => 'datasets'] as $kind => $ep) {
        $j = json_decode((string)hfw_get('https://huggingface.co/api/' . $ep . '?author=' . rawurlencode($org) . '&sort=lastModified&direction=-1&limit=60'), true);
        if (!is_array($j)) continue;
        foreach ($j as $r) {
            $id = (string)($r['id'] ?? ''); if ($id === '') continue;
            $out[$kind . ':' . $id] = ['kind' => $kind, 'id' => $id, 'mod' => (string)($r['lastModified'] ?? ''), 'created' => (string)($r['createdAt'] ?? ''), 'likes' => (int)($r['likes'] ?? 0), 'downloads' => (int)($r['downloads'] ?? 0)];
        }
    }
    // ليدربورد/أرينا: لو المساحة فيها leaderboard.json بعدد أصوات، نتابع تخطّي كل 1000 صوت
    foreach ($out as $k => $r) {
        if ($r['kind'] !== 'space' || !preg_match('/arena|leaderboard/i', $r['id'])) continue;
        $lb = json_decode((string)hfw_get('https://huggingface.co/spaces/' . $r['id'] . '/raw/main/leaderboard.json', 10), true);
        if (is_array($lb) && isset($lb['total_votes'])) {
            $out[$k]['votes'] = (int)$lb['total_votes'];
            $top = [];
            foreach (array_slice((array)($lb['models'] ?? []), 0, 5) as $m) if (empty($m['retired'])) $top[] = (string)($m['name'] ?? '');
            $out[$k]['top'] = array_values(array_filter($top));
        }
    }
    return $out;
}

/** مقارنة اللقطة بالسابقة وإرجاع الأحداث التي تستحق منشورًا */
function hfw_events(array $old, array $now, bool $first): array
{
    $ev = [];
    foreach ($now as $k => $r) {
        $o = $old[$k] ?? null;
        $recent = $r['mod'] !== '' && strtotime($r['mod']) > time() - 14 * 86400;
        if (!$o) {
            // أول تشغيل: لا نغرق بالقديم، بس آخر إصدارات أسبوعين
            if (!$first || $recent) $ev[] = ['type' => $first ? 'recent' : 'new', 'r' => $r];
            continue;
        }
        if ($r['kind'] === 'model' && $r['mod'] !== $o['mod'] && $recent) {
            $lastPost = (int)($o['posted'] ?? 0);
            if ($lastPost < time() - 7 * 86400) $ev[] = ['type' => 'update', 'r' => $r];
        }
        if (isset($r['votes'], $o['votes']) && intdiv($r['votes'], 1000) > intdiv((int)$o['votes'], 1000)) $ev[] = ['type' => 'votes', 'r' => $r];
    }
    usort($ev, function ($a, $b) { return strcmp($b['r']['mod'], $a['r']['mod']); });
    return $ev;
}

function hfw_plan_id(): int
{
    $wid = (int)ws('id'); $pid = (int)setting('hfw_plan_' . $wid, '0');
    if ($pid) { $st = db()->prepare('SELECT id FROM cp_plans WHERE id = ? AND workspace_id = ?'); $st->execute([$pid, $wid]); if ($st->fetchColumn()) return $pid; }
    db()->prepare('INSERT INTO cp_plans (workspace_id, user_id, name, goal, cnt, opts, refs, stage, status) VALUES (?,?,?,?,0,?,?, "done", "review")')
        ->execute([$wid, (int)(current_user()['id'] ?? 0), t('إصدارات Hugging Face'), t('منشورات تلقائية عن إصدارات وتحديثات الشركة على Hugging Face.'), json_encode(['lang' => 'ar_en', 'lang_li' => 'ar_en', 'carousel' => false, 'video' => false], JSON_UNESCAPED_UNICODE), '[]']);
    $pid = (int)db()->lastInsertId(); save_setting('hfw_plan_' . $wid, (string)$pid); return $pid;
}

/** يكتب المسودة بالذكاء الاصطناعي من بطاقة المستودع */
function hfw_write(array $e): ?array
{
    $r = $e['r']; $base = $r['kind'] === 'model' ? '' : ($r['kind'] . 's/');
    $url = 'https://huggingface.co/' . $base . $r['id'];
    $card = (string)hfw_get('https://huggingface.co/' . $base . $r['id'] . '/raw/main/README.md', 12);
    $card = mb_substr(trim(preg_replace('/^---.*?---/s', '', $card)), 0, 3500);
    $what = ['new' => 'A NEW repository was just published', 'recent' => 'A recent release', 'update' => 'An existing model was just UPDATED (new version/weights/card)', 'votes' => 'The community arena/leaderboard just crossed a votes milestone'][$e['type']] ?? 'Release';
    $facts = "Repository: {$r['id']} ({$r['kind']})\nURL: $url\nEvent: $what\nLikes: {$r['likes']}  Downloads (30d): {$r['downloads']}\n"
        . (isset($r['votes']) ? "Total community votes: {$r['votes']}\nCurrent top models: " . implode(', ', $r['top'] ?? []) . "\n" : '')
        . "\nREADME / card excerpt:\n" . ($card !== '' ? $card : '(none)');
    $sys = "You are the company's senior tech marketing writer. Write a LinkedIn announcement about this Hugging Face release, using ONLY facts present in the input. Never invent benchmarks, numbers, dates or claims. If the card is thin, keep the post short and factual and invite people to try it."
        . "\nReturn ONLY JSON: {\"headline\":\"3-6 word Arabic headline\",\"ar\":\"Arabic LinkedIn post 80-150 words, Modern Standard Arabic, clear hook first line, ends with the URL\",\"en\":\"English LinkedIn post 80-150 words, same facts, ends with the URL\",\"x\":\"max 260 chars English or Arabic with the URL\"}";
    $res = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $facts]], 1600, 'cp_plan');
    $j = function_exists('kb_parse_json') ? kb_parse_json((string)($res['text'] ?? '')) : json_decode((string)($res['text'] ?? ''), true);
    if (!is_array($j) || trim((string)($j['ar'] ?? '')) === '') return null;
    return ['headline' => mb_substr(trim((string)($j['headline'] ?? $r['id'])), 0, 110), 'linkedin' => trim((string)$j['ar']) . "\n\n———\n\n" . trim((string)($j['en'] ?? '')),
        'x' => mb_substr(trim((string)($j['x'] ?? '')), 0, 560), 'topic' => ['title' => $r['id'], 'angle' => $what, 'url' => $url, 'source' => 'huggingface']];
}

/** دورة كاملة لشركة واحدة. $force يتجاهل التوقيت (زر "شيّك الآن") */
function hfw_tick(bool $force = false): array
{
    $wid = (int)ws('id'); $orgs = hfw_orgs($wid); if (!$orgs) return ['events' => 0, 'posts' => 0];
    if (!$force && (int)setting('hfw_at_' . $wid, '0') > time() - HFW_EVERY) return ['events' => 0, 'posts' => 0];
    save_setting('hfw_at_' . $wid, (string)time());
    $oldAll = json_decode((string)setting('hfw_snap_' . $wid, ''), true); $first = !is_array($oldAll); $oldAll = is_array($oldAll) ? $oldAll : [];
    $now = []; foreach ($orgs as $o) $now += hfw_snapshot($o);
    if (!$now) return ['events' => 0, 'posts' => 0, 'error' => t('لم نصل إلى Hugging Face أو الحساب لا يحتوي على مستودعات عامة.')];
    foreach ($now as $k => $r) if (isset($oldAll[$k]['posted'])) $now[$k]['posted'] = $oldAll[$k]['posted'];
    $ev = hfw_events($oldAll, $now, $first); $posts = 0; $werr = '';
    if ($ev) {
        $pid = hfw_plan_id();
        $seq = (int)db()->query('SELECT COALESCE(MAX(seq),0) FROM cp_items WHERE plan_id = ' . $pid)->fetchColumn();
        $ins = db()->prepare('INSERT INTO cp_items (plan_id, workspace_id, seq, topic, linkedin, x, headline, status) VALUES (?,?,?,?,?,?,?, "draft")');
        foreach (array_slice($ev, 0, HFW_MAX_POSTS) as $e) {
            try { $d = hfw_write($e); } catch (Throwable $x) { $d = null; $werr = $x->getMessage(); }
            if (!$d) { $werr = $werr ?: t('رد الذكاء الاصطناعي غير صالح.'); continue; }
            $ins->execute([$pid, $wid, ++$seq, json_encode($d['topic'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $d['linkedin'], $d['x'], $d['headline']]);
            $now[$e['r']['kind'] . ':' . $e['r']['id']]['posted'] = time(); $posts++;
        }
        if ($posts) {
            db()->prepare('UPDATE cp_plans SET cnt = ?, status = "review", stage = "done" WHERE id = ?')->execute([$seq, $pid]);
            if (function_exists('crm_notify') && function_exists('module_enabled') && module_enabled('crm')) {
                try { crm_notify(null, null, 'content', '🤗 ' . t('%s مسودة منشور جديدة عن إصداراتكم على Hugging Face بانتظار مراجعتك.', $posts)); } catch (Throwable $x) {}
            }
        }
    }
    if ($posts || !$ev || $werr === '') save_setting('hfw_snap_' . $wid, json_encode($now, JSON_UNESCAPED_SLASHES)); // فشل الكتابة: نعيد المحاولة في الدورة الجاية
    return ['events' => count($ev), 'posts' => $posts] + (!$posts && !empty($werr) ? ['error' => t('وجدنا %s إصدارًا لكن تعذّرت كتابة المنشور: %s', count($ev), $werr)] : []);
}
