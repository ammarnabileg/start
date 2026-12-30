<?php
/**
 * أدوات الإضافة على مواقع التواصل والمحادثات: حفظ حساب أو إعلان عند منافس موجود أو جديد، وبطاقة العميل، والردود الجاهزة، والملفات، والمهام، والأفكار.
 * كل أداة تتبع قسمًا واحدًا (mcp_tool_module وmcp_tool_perms)، ولا شيء هنا يستهلك رصيدًا أو يرسل رسالة.
 */

/** المنافسون للاختيار منهم، وأسماء شركتك للتنبيه عند ظهورها */
function ext_competitors(array $a): array
{
    $o = []; foreach (comp_list() as $c) if (empty($c['is_self'])) $o[] = ['id' => (int)$c['id'], 'name' => (string)$c['name'], 'url' => (string)$c['url'], 'links' => array_values(array_filter(explode("\n", (string)$c['links'])))];
    return ['items' => $o, 'me' => (string)ws('name'), 'max' => 15];
}

/** المنافس المقصود: موجود بالرقم، أو جديد بالاسم والموقع. رابط الحساب يُضاف إلى روابطه */
function ext_competitor_save(array $a): array
{
    $wid = (int)ws('id'); $id = (int)($a['id'] ?? 0); $new = false; $link = '';
    if (trim((string)($a['link'] ?? '')) !== '') { $link = (string)comp_links_in((string)preg_replace('/\s+/', '', ext_clip($a['link'], 500))); if ($link === '') throw new RuntimeException(t('رابط الحساب غير صحيح.')); }
    if ($id <= 0) {
        $site = ext_clip($a['url'] ?? '', 500); $h = (string)parse_url((string)comp_url_in($site), PHP_URL_HOST);
        if (preg_match('/(^|\.)(facebook|fb|instagram|tiktok|youtube|x|twitter|linkedin|messenger)\.com$/i', $h)) throw new RuntimeException(t('اكتب موقع الشركة نفسه. رابط الحساب يُضاف وحده.'));
        $r = comp_add($wid, ext_clip($a['name'] ?? '', 120), $site, $link); if (isset($r['err'])) throw new RuntimeException($r['err']); $id = (int)$r['id']; $new = true;
    }
    $c = comp_get($id); if (!$c || (int)$c['workspace_id'] !== $wid || !empty($c['is_self'])) throw new RuntimeException(t('هذا المنافس لم يعد موجودًا. حدّث الصفحة.'));
    if (!$new && $link !== '') {
        $l = comp_links_in((string)$c['links'] . "\n" . $link); if ($l === null) throw new RuntimeException(comp_links_err());
        if ($l !== trim((string)$c['links'])) { db()->prepare('UPDATE competitors SET links = ? WHERE id = ? AND workspace_id = ?')->execute([$l, $id, $wid]); log_activity('competitor.edit', (string)$c['name']); }
    }
    $ad = false; if (is_array($a['ad'] ?? null)) $ad = ext_ad_store($wid, $id, $a['ad']);
    return ['ok' => true, 'id' => $id, 'name' => (string)$c['name'], 'new' => $new, 'ad' => $ad, 'url' => clean_url(base_url() . '/index.php?p=competitors')];
}

/** إعلان واحد حفظه المستخدم بيده. البادئة x: تبعده عن إغلاق الإعلانات التي اختفت من القراءة الدورية */
function ext_ad_store(int $wid, int $cid, array $d): string
{
    $id = (string)preg_replace('/[^A-Za-z0-9_-]/', '', ext_clip($d['id'] ?? '', 50)); $body = mb_substr(trim((string)(is_scalar($d['body'] ?? null) ? $d['body'] : '')), 0, 2000);
    $u = function ($v) { $v = ext_clip($v, 1500); return preg_match('~^https?://~i', $v) && mb_strlen($v) <= 700 ? $v : null; };
    if ($id === '') { if ($body === '') throw new RuntimeException(t('لم يظهر نص الإعلان. حدّد نصه ثم أعد المحاولة.')); $id = substr(sha1($body), 0, 24); }
    $q = db()->prepare('SELECT id FROM competitor_ads WHERE workspace_id = ? AND competitor_id = ? AND ext_id IN (?, ?)'); $q->execute([$wid, $cid, $id, 'x:' . $id]);
    if ($q->fetchColumn()) return 'had';
    $st = ext_clip($d['started'] ?? '', 10); $st = preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $st, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $st : null; $f = in_array($d['format'] ?? '', ['video', 'carousel', 'image'], true) ? $d['format'] : 'image';
    $pl = in_array($d['platform'] ?? '', ['facebook', 'tiktok'], true) ? (string)$d['platform'] : null;
    db()->prepare('INSERT INTO competitor_ads (workspace_id, competitor_id, ext_id, page_name, active, started, platforms, body, title, link, format, thumb, variants, last_seen) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, 1, NOW())')
        ->execute([$wid, $cid, 'x:' . $id, ext_clip($d['page'] ?? '', 190) ?: null, $st, $pl, $body, ext_clip($d['title'] ?? '', 300) ?: null, $u($d['link'] ?? ''), $f, $u($d['thumb'] ?? '')]);
    log_activity('competitor.ad_save', (string)$cid); return 'saved';
}

/** بطاقة العميل بجانب المحادثة: المراحل المتاحة، وآخر عرض وصفقة، ومهامه المفتوحة */
function ext_lead(array $a): array
{
    $l = (int)($a['lead_id'] ?? 0) ? mcp_lead((int)$a['lead_id']) : (ext_find_lead($a) ?: []); if ($l && !mcp_lead((int)$l['id'])) $l = [];
    if (!$l) return ['lead' => null]; $id = (int)$l['id']; $wid = (int)ws('id'); $o = ext_lead_card($l); $S = [];
    foreach (crm_stages_in((string)($l['pipeline'] ?? 'sales')) as $k => $v) $S[] = ['k' => (string)$k, 'n' => is_array($v) ? (string)($v[0] ?? $k) : (string)$v];
    $o['stages'] = $S; $o['stage_k'] = (string)$l['stage']; $o['phone'] = (string)$l['phone']; $o['email'] = (string)$l['email']; $o['quote'] = null;
    $q = db()->prepare('SELECT id, title, value, status FROM crm_deals WHERE workspace_id = ? AND lead_id = ?' . mcp_lead_sql() . ' ORDER BY id DESC LIMIT 5'); $q->execute([$wid, $id]); $D = $q->fetchAll();
    $o['deals'] = array_map(fn($d) => ['title' => ext_clip($d['title'], 120), 'value' => (float)$d['value'], 'status' => (string)$d['status']], $D);
    if (function_exists('ql_get')) foreach ($D as $d) { $x = ql_get((int)$d['id']); if (!$x || (int)$x['exp'] <= (int)$x['now'] || (int)($x['hold'] ?? 0)) continue; $u = ql_url($x); if ($u === '') continue; // عرض أُرسل واعتُمد فقط، ولا يُنشأ عرض من هنا
        $o['quote'] = ['title' => ext_clip($d['title'], 120), 'url' => $u, 'opens' => (int)$x['opens'], 'accepted' => !empty($x['accepted_at']), 'until' => date('Y-m-d', (int)$x['exp'])]; break; }
    $q = db()->prepare('SELECT title, due_at FROM crm_tasks WHERE workspace_id = ? AND lead_id = ? AND done_at IS NULL ORDER BY (due_at IS NULL), due_at LIMIT 5'); $q->execute([$wid, $id]); $o['tasks'] = array_map(fn($t) => ['title' => ext_clip($t['title'], 160), 'at' => substr((string)$t['due_at'], 0, 16)], $q->fetchAll());
    return ['lead' => $o];
}

/** مهمة شخصية بموعد لصاحب الرمز، بقاعدة task_add نفسها في صفحة العملاء */
function ext_task_add(array $a): array
{
    $me = mcp_actor_id(); if ($me <= 0) throw new RuntimeException(t('هذا المفتاح لا يتبع عضوًا، فلا تُضاف به مهام. أنشئ مفتاحًا من حسابك.'));
    $ti = ext_clip($a['title'] ?? '', 255); if ($ti === '') throw new RuntimeException(t('اكتب المهمة.')); $due = crm_local_dt($a['due'] ?? ''); if (!$due) throw new RuntimeException(t('اختر موعد المهمة.'));
    $l = null; if ((int)($a['lead_id'] ?? 0)) { $l = mcp_lead((int)$a['lead_id']); if (!$l || !crm_can_edit($l)) throw new RuntimeException(t('هذا العميل غير متاح لك.')); }
    db()->prepare('INSERT INTO crm_tasks (workspace_id, user_id, lead_id, title, due_at, created_by) VALUES (?, ?, ?, ?, ?, ?)')->execute([(int)ws('id'), $me, $l ? (int)$l['id'] : null, $ti, $due, $me]);
    $id = (int)db()->lastInsertId(); log_activity('crm.task_add', 'extension'); return ['ok' => true, 'id' => $id];
}

/** الردود الجاهزة نفسها في صفحة الرسائل */
function ext_replies(array $a): array { return ['items' => array_map(fn($r) => ['id' => (int)$r['id'], 'k' => (string)$r['shortcut'], 't' => (string)$r['body']], array_slice(saved_replies((int)ws('id')), 0, 200))]; }

function ext_files(array $a): array
{
    return ['items' => array_map(fn($m) => ['id' => $m['id'], 'name' => $m['name'], 'kind' => $m['kind'], 'size' => media_fmt_size($m['size'])], media_list((int)ws('id'), ['q' => ext_clip($a['q'] ?? '', 80), 'limit' => 24]))];
}
/** رابط تنزيل عام لملف واحد، ينتهي بعد 7 أيام، ويُنشأ بضغطة صريحة */
function ext_file_link(array $a): array
{
    $s = media_share_files((int)ws('id'), [(int)($a['id'] ?? 0)], 7); log_activity('media.share', $s['name']); return ['url' => media_share_url((string)$s['token']), 'name' => $s['name'], 'days' => 7];
}

/** فكرة محتوى: مسودة في خطة «أفكار من المتصفح» للمراجعة، بلا توليد ولا رصيد */
function ext_idea_save(array $a): array
{
    $wid = (int)ws('id'); $tx = mb_substr(trim((string)(is_scalar($a['text'] ?? null) ? $a['text'] : '')), 0, 3000); if (mb_strlen($tx) < 3) throw new RuntimeException(t('اكتب الفكرة أولًا.'));
    $ti = ext_clip($a['title'] ?? '', 160); if ($ti === '') $ti = ext_clip((string)preg_replace('/\s+/u', ' ', $tx), 90); $src = ext_clip($a['src'] ?? '', 500); if (!preg_match('~^https?://~i', $src)) $src = '';
    $q = db()->prepare('SELECT id FROM cp_plans WHERE workspace_id = ? AND id = ?'); $q->execute([$wid, (int)setting('ext_ideas_' . $wid, '0')]); $pid = (int)$q->fetchColumn();
    if (!$pid) { db()->prepare('INSERT INTO cp_plans (workspace_id, user_id, name, goal, cnt, opts, refs, stage, status) VALUES (?, ?, ?, ?, 0, ?, ?, "done", "review")')->execute([$wid, mcp_actor_id() ?: null, t('أفكار من المتصفح'), t('أفكار ومسودات حُفظت من إضافة المتصفح.'), json_encode(['lang' => 'ar', 'lang_li' => 'ar', 'carousel' => false, 'video' => false]), '[]']); $pid = (int)db()->lastInsertId(); save_setting('ext_ideas_' . $wid, (string)$pid); }
    $q = db()->prepare('SELECT COALESCE(MAX(seq), 0) FROM cp_items WHERE plan_id = ?'); $q->execute([$pid]); $sq = (int)$q->fetchColumn() + 1;
    db()->prepare('INSERT INTO cp_items (plan_id, workspace_id, seq, topic, linkedin, x, headline, status) VALUES (?, ?, ?, ?, ?, ?, ?, "draft")')->execute([$pid, $wid, $sq, json_encode(['title' => $ti] + ($src !== '' ? ['source' => $src] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $tx, mb_substr($tx, 0, 280), mb_substr($ti, 0, 120)]);
    db()->prepare('UPDATE cp_plans SET cnt = ?, status = "review", stage = "done" WHERE id = ?')->execute([$sq, $pid]); return ['ok' => true, 'url' => clean_url(base_url() . '/index.php?p=content_plan&id=' . $pid)];
}
/** أنواع التحليل الخاصة بمواقع التواصل، عند الضغط فقط */
function ext_social_ai(string $kind, array $a, callable $wrap, string $lg, string $who): array
{
    $goal = ext_clip($a['goal'] ?? '', 300); $net = ext_clip($a['net'] ?? '', 30); $tx = mb_substr(trim((string)(is_scalar($a['text'] ?? null) ? $a['text'] : '')), 0, $kind === 'video' ? 24000 : 5000);
    if (mb_strlen($tx) < ($kind === 'video' ? 80 : 3)) throw new RuntimeException($kind === 'video' ? t('لم يظهر نص الفيديو. افتح «عرض النص» تحت وصف الفيديو، ثم أعد المحاولة.') : t('حدّد النص أولًا، ثم أعد المحاولة.'));
    $s = fn($v, $n) => mb_substr(trim((string)(is_scalar($v) ? $v : '')), 0, $n); $post = $s($a['post'] ?? '', 1500);
    if ($kind === 'comment') {
        $j = ext_ai_json("Write 3 different short public replies to this $net comment, on behalf of the company in your knowledge. Reply in the language and dialect of the comment, under 40 words each. Use only facts from the company knowledge; if the answer is not there, invite them to a private message. Never argue, never promise a price or date that is not in the knowledge. JSON: {\"replies\":[{\"tone\":\"1-2 word label in $lg\",\"text\":\"\"}]}", ($goal !== '' ? "What I want to say: $goal\n" : '') . ($post !== '' ? "The post:\n" . $wrap($post) . "\n" : '') . "The comment:\n" . $wrap($tx), 700);
        $r = []; foreach (is_array($j['replies'] ?? null) ? $j['replies'] : [] as $x) if (is_array($x) && ($b = $s($x['text'] ?? '', 1000)) !== '') $r[] = ['tone' => ext_clip($x['tone'] ?? '', 30), 'text' => $b];
        if (!$r) throw new RuntimeException(t('لم يصل رد مفهوم من الذكاء الاصطناعي. أعد المحاولة.')); return ['replies' => array_slice($r, 0, 3)];
    }
    if ($kind === 'video') {
        $j = ext_ai_json("Summarise this video from its transcript, in $lg. Only what the transcript says. JSON: {\"line\":\"one sentence\",\"points\":[4-7 key points],\"use\":\"one practical idea for the company in your knowledge, or empty\"}", 'Title: ' . ext_clip($a['title'] ?? '', 200) . "\n" . $wrap($tx), 1000);
        return ['line' => ext_clip($j['line'] ?? '', 400), 'points' => ext_list($j['points'] ?? [], 7, 400), 'use' => ext_clip($j['use'] ?? '', 400)];
    }
    $j = ext_ai_json(($kind === 'script' ? "Take only the IDEA and structure of this short video, then write an ORIGINAL 30-45 second video script for the company in your knowledge. Scene by scene: what is shown, and what is said." : "Take only the IDEA of this post, then write an ORIGINAL post for the company in your knowledge, in its voice, ready for $net.") . " Do not copy sentences, and do not claim the author's results or stories as the company's. Write in " . (($a['out'] ?? '') === 'en' ? 'English' : 'Arabic') . ". JSON: {\"title\":\"short title\",\"text\":\"the full text\"}", ($goal !== '' ? "Extra request: $goal\n" : '') . $who . "\n" . $wrap($tx), 1200);
    $b = $s($j['text'] ?? '', 3000); if ($b === '') throw new RuntimeException(t('لم يصل رد مفهوم من الذكاء الاصطناعي. أعد المحاولة.')); return ['title' => ext_clip($j['title'] ?? '', 160), 'text' => $b];
}
