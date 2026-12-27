<?php
/** أدوات التفاعل والفريق (#39 #40 #41 #43 #45 #46 #49) - كلها من غير ذكاء اصطناعي */

/* ---------- #46 صلاحيات لكل حساب ---------- */
function acc_perm_map(): array
{
    return json_decode((string)setting('acc_perm_' . (int)ws('id'), ''), true) ?: [];
}
/** null = كل الحسابات. المالك ومين عنده team.manage مش بيتقيّدوا */
function acc_allowed(?int $uid = null): ?array
{
    $uid = $uid ?? (int)(current_user()['id'] ?? 0);
    if ($uid === (int)(current_user()['id'] ?? 0) && (is_ws_owner() || can('team.manage'))) return null;
    $m = acc_perm_map();
    return isset($m[$uid]) && is_array($m[$uid]) && $m[$uid] ? array_values(array_map('strval', $m[$uid])) : null;
}
/** شرط SQL يستبعد طلبات الموافقة التي كل حساباتها خارج حسابات العضو المقيَّد. طلباته هو تبقى ظاهرة */
function acc_approvals_sql(int $wid, string $col = 'id'): string
{
    $al = acc_allowed(); if ($al === null) return '';
    $hide = []; $me = (int)(current_user()['id'] ?? 0);
    try {
        $st = db()->prepare('SELECT id, user_id, payload FROM post_approvals WHERE workspace_id = ?'); $st->execute([$wid]);
        while ($r = $st->fetch()) {
            if ((int)$r['user_id'] === $me) continue;
            $ids = []; foreach ((array)((json_decode((string)$r['payload'], true) ?: [])['platforms'] ?? []) as $pl) if (is_array($pl)) $ids[] = pub_acc_id($pl['accountId'] ?? '');
            if ($ids && !array_intersect($ids, $al)) $hide[] = (int)$r['id'];
        }
    } catch (Throwable $e) { return ' AND 0'; }
    return $hide ? ' AND ' . $col . ' NOT IN (' . implode(',', $hide) . ')' : '';
}
function acc_filter(array $accounts): array
{
    $al = acc_allowed(); if ($al === null) return $accounts;
    return array_values(array_filter($accounts, function ($a) use ($al) { return in_array((string)($a['_id'] ?? ''), $al, true); }));
}

/* ---------- #43 سؤال السعر ---------- */
function cm_is_price_q(string $t): bool
{
    return (bool)preg_match('/(بكام|بكم|كام السعر|السعر|سعره|سعرها|الاسعار|الأسعار|كم سعر|التكلفة|تكلفة|price|how much|cost|\bhm\b)/iu', $t);
}

/* ---------- #39 إخفاء تلقائي للشتايم والسبام ---------- */
function cm_spam_cfg(): array
{
    $c = json_decode((string)setting('cm_spam_' . (int)ws('id'), ''), true) ?: [];
    return $c + ['on' => 0, 'links' => 1, 'words' => ''];
}
function cm_spam_words(array $c): array
{
    $base = ['حرامي', 'نصاب', 'نصابين', 'زبالة', 'خول', 'شرموط', 'متناك', 'telegram', 'تليجرام', 'واتساب الربح', 'اربح', 'crypto', 'bitcoin', 'فوركس', 'forex', 'followers', 'متابعين مجانا', 'click here'];
    $own = array_filter(array_map(function ($x) { return mb_strtolower(trim($x)); }, preg_split('/[,،\n]/u', (string)$c['words'])), 'strlen');
    return array_values(array_unique(array_merge($base, $own)));
}
function cm_is_bad(string $t, array $c): string
{
    $l = mb_strtolower($t);
    foreach (cm_spam_words($c) as $w) if ($w !== '' && (preg_match('/\p{Arabic}/u', $w) ? preg_match('/(?<![\p{L}\p{N}])(?:[وفبلك]?(?:ال)?)' . preg_quote($w, '/') . '(?:تين|ين|ون|ات|ية|ه|ة|ا|ها|هم|كم|نا|وا|تم|ك|ي)?(?![\p{L}\p{N}])/u', $l) : preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/u', $l))) return 'word';
    if (!empty($c['links']) && preg_match('~(https?://|www\.|bit\.ly|t\.me/|wa\.me/)~i', $t)) return 'link';
    return '';
}
/** بيلف على آخر المنشورات اللي عليها تعليقات ويخفي المطابق. بيرجع عدد اللي اتخفى */
function cm_autohide_tick($z, int $maxPosts = 8): int
{
    $c = cm_spam_cfg(); if (empty($c['on'])) return 0;
    $wid = (int)ws('id'); $done = json_decode((string)setting('cm_spam_done_' . $wid, '[]'), true) ?: []; $n = 0;
    $r = $z->commentedPosts(['limit' => $maxPosts, 'profileId' => zernio_profile()]);
    foreach ((array)($r['data'] ?? []) as $p) {
        $cs = (array)($z->comments((string)$p['id'], (string)$p['accountId'])['comments'] ?? []);
        $walk = function ($list) use (&$walk, $z, $p, $c, &$done, &$n) {
            foreach ($list as $cm) {
                $id = (string)($cm['id'] ?? '');
                if ($id !== '' && empty($cm['from']['isOwner']) && empty($cm['isHidden']) && !in_array($id, $done, true) && ($why = cm_is_bad((string)($cm['message'] ?? ''), $c)) !== '') {
                    try { $z->hideComment((string)$p['id'], $id, (string)$p['accountId']); $n++; log_activity('comment.autohide', $id . ' ' . $why); } catch (Throwable $e) {}
                    $done[] = $id;
                }
                $walk((array)($cm['replies'] ?? []));
            }
        };
        $walk($cs);
    }
    save_setting('cm_spam_done_' . $wid, json_encode(array_slice($done, -2000)));
    return $n;
}

/* ---------- #40 ردود محفوظة لكل منشور ---------- */
function post_replies(string $postId): array
{
    return json_decode((string)setting('post_rep_' . (int)ws('id') . '_' . md5($postId), '[]'), true) ?: [];
}
function post_replies_save(string $postId, array $list): void
{
    $list = array_values(array_slice(array_filter(array_map(function ($x) { return mb_substr(trim((string)$x), 0, 1000); }, $list), 'strlen'), 0, 12));
    save_setting('post_rep_' . (int)ws('id') . '_' . md5($postId), json_encode($list, JSON_UNESCAPED_UNICODE));
}

/* ---------- #41 أكتر الناس تفاعلًا ---------- */
function cm_fans(array $commentsByPost): array
{
    $by = [];
    foreach ($commentsByPost as $pk => $list) {
        $walk = function ($l) use (&$walk, &$by, $pk) {
            foreach ($l as $c) {
                $f = (array)($c['from'] ?? []);
                if (empty($f['isOwner'])) {
                    $k = (string)($f['id'] ?? $f['username'] ?? $f['name'] ?? ''); if ($k === '') continue;
                    $by[$k] = $by[$k] ?? ['key' => $k, 'name' => (string)($f['name'] ?? $f['username'] ?? ''), 'pic' => (string)($f['picture'] ?? ''), 'n' => 0, 'posts' => [], 'price' => 0, 'last' => '', 'pf' => (string)($c['platform'] ?? '')];
                    $by[$k]['n']++; $by[$k]['posts'][$pk] = 1; if (cm_is_price_q((string)($c['message'] ?? ''))) $by[$k]['price']++;
                    if ((string)($c['message'] ?? '') !== '') $by[$k]['last'] = mb_substr((string)$c['message'], 0, 200);
                }
                $walk((array)($c['replies'] ?? []));
            }
        };
        $walk($list);
    }
    foreach ($by as &$x) { $x['posts'] = count($x['posts']); $x['score'] = $x['n'] + $x['posts'] * 2 + $x['price'] * 3; } unset($x);
    usort($by, function ($a, $b) { return $b['score'] <=> $a['score']; });
    return array_slice($by, 0, 30);
}

/* ---------- #45 كوبونات متتبعة ---------- */
function coupon_list(): array
{
    try { $st = db()->prepare('SELECT c.*, (SELECT COUNT(*) FROM crm_leads l WHERE l.workspace_id = c.workspace_id AND l.coupon = c.code) leads, (SELECT COUNT(*) FROM crm_leads l WHERE l.workspace_id = c.workspace_id AND l.coupon = c.code AND l.stage = \'won\') won FROM post_coupons c WHERE c.workspace_id = ? ORDER BY c.id DESC LIMIT 50'); $st->execute([(int)ws('id')]); return $st->fetchAll(); } catch (Throwable $e) { return []; }
}
function coupon_make(string $code, string $label): ?string
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $code)); if ($code === '') $code = 'C' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    $code = substr($code, 0, 24);
    try { db()->prepare('INSERT INTO post_coupons (workspace_id, code, label) VALUES (?, ?, ?)')->execute([(int)ws('id'), $code, mb_substr($label, 0, 160)]); } catch (Throwable $e) { return null; }
    return $code;
}
/** لو النص فيه كود من أكواد الشركة، بيرجع الكود */
function coupon_detect(string $text): string
{
    if ($text === '' || !preg_match_all('/[A-Za-z0-9_-]{3,24}/', $text, $m)) return '';
    static $all = []; $wid = (int)ws('id'); // لكل شركة لوحدها
    if (!isset($all[$wid])) { try { $st = db()->prepare('SELECT code FROM post_coupons WHERE workspace_id = ?'); $st->execute([$wid]); $all[$wid] = array_column($st->fetchAll(), 'code'); } catch (Throwable $e) { $all[$wid] = []; } }
    $codes = $all[$wid];
    foreach ($m[0] as $w) if (in_array(strtoupper($w), $codes, true)) return strtoupper($w);
    return '';
}
function coupon_attach(int $leadId, string $code): void
{
    if ($code === '') return;
    db()->prepare('UPDATE crm_leads SET coupon = ? WHERE id = ? AND workspace_id = ? AND (coupon IS NULL OR coupon = \'\')')->execute([$code, $leadId, (int)ws('id')]);
}

/* ---------- #49 أهداف نشر أسبوعية لكل حساب ---------- */
function post_goals(): array
{
    $g = json_decode((string)setting('post_goals_' . (int)ws('id'), ''), true) ?: [];
    return array_filter(array_map('intval', $g), function ($n) { return $n > 0; });
}

/* ---------- #51 فورم ذكي: أسئلة تأهيل ---------- */
function cap_budgets(array $cfg): array
{
    $l = array_values(array_filter(array_map('trim', preg_split('/[,،\n]/u', (string)($cfg['budgets'] ?? ''))), 'strlen'));
    return $l ?: [t('أقل من 5,000'), t('5,000 - 20,000'), t('أكتر من 20,000')];
}
/** أسئلة التأهيل المخصصة: [['q'=>نص, 'o'=>[خيارات]], ...]؛ القديم (الميزانية) يتحوّل لسؤال واحد */
/** أنواع أسئلة النموذج (بديل نماذج جوجل) */
function cap_qtypes(): array
{
    return ['text' => 1, 'para' => 1, 'choice' => 1, 'multi' => 1, 'select' => 1, 'bool' => 1, 'number' => 1, 'date' => 1, 'email' => 1, 'slot' => 1, 'name' => 1, 'phone' => 1, 'file' => 1];
}
function cap_questions(array $cfg): array
{
    $out = [];
    if (isset($cfg['questions']) && is_array($cfg['questions'])) {
        foreach ($cfg['questions'] as $x) {
            $q = mb_substr(trim((string)($x['q'] ?? '')), 0, 200);
            $t = (string)($x['t'] ?? 'select'); if (!isset(cap_qtypes()[$t])) $t = 'select';
            $o = array_values(array_unique(array_filter(array_map(function ($v) { return mb_substr(trim((string)$v), 0, 100); }, (array)($x['o'] ?? [])), 'strlen')));
            if ($q === '') continue;
            if (in_array($t, ['choice', 'multi', 'select'], true) && !$o) continue;
            if (!in_array($t, ['choice', 'multi', 'select'], true)) $o = [];
            $row = ['q' => $q, 't' => $t, 'o' => array_slice($o, 0, 30), 'r' => !array_key_exists('r', (array)$x) || !empty($x['r']), 'h' => mb_substr(trim((string)($x['h'] ?? '')), 0, 300)];
            if ($t === 'slot') { $b = (array)($x['b'] ?? []); $tm = function ($v, $d) { return preg_match('/^\d{2}:\d{2}$/', (string)$v) ? (string)$v : $d; };
                $row['b'] = ['d' => array_values(array_unique(array_filter(array_map('intval', (array)($b['d'] ?? [0, 1, 2, 3, 4])), function ($d) { return $d >= 0 && $d <= 6; }))) ?: [0, 1, 2, 3, 4],
                    'f' => $tm($b['f'] ?? '', '10:00'), 'to' => $tm($b['to'] ?? '', '17:00'), 'len' => max(15, min(240, (int)($b['len'] ?? 30))), 'ah' => max(1, min(60, (int)($b['ah'] ?? 14))), 'nt' => max(0, min(168, (int)($b['nt'] ?? 3)))]; }
            $out[] = $row;
        }
        return array_slice($out, 0, 40);
    }
    if (trim((string)($cfg['budgets'] ?? '')) !== '') $out[] = ['q' => t('الميزانية التقريبية'), 't' => 'select', 'o' => cap_budgets($cfg), 'r' => true, 'h' => ''];
    return $out;
}
function cap_whens(): array
{
    return ['now' => t('دلوقتي / الأسبوع ده'), 'month' => t('خلال شهر'), 'later' => t('بعدين، بستكشف')];
}

/* ---------- #54 الإحالة ---------- */
function cap_ref_link(int $leadId): string
{
    $wid = (int)ws('id'); return crm_form_url() . '&ref=' . rawurlencode(crm_lead_token($wid, $leadId));
}

/* ---------- #52 صفحات الهبوط ---------- */
function lp_list(?int $wid = null): array
{
    return json_decode((string)setting('crm_lp_' . ($wid ?? (int)ws('id')), '[]'), true) ?: [];
}
function lp_url(string $slug): string
{
    $wid = (int)ws('id'); crm_form_url();
    return base_url() . '/index.php?' . http_build_query(['p' => 'lp', 'w' => $wid, 's' => $slug]);
}

/* ---------- #57 لينك واتساب متتبع ---------- */
function cap_wa_link(string $phone, string $msg, string $label): array
{
    $ph = preg_replace('/\D/', '', $phone); if (strlen($ph) < 8) return [];
    $lk = crm_link_make('https://wa.me/' . $ph . '?wa=' . md5($msg . $label), $label);
    $url = 'https://wa.me/' . $ph . '?text=' . rawurlencode(trim($msg) . ' #' . $lk['code']);
    db()->prepare('UPDATE crm_links SET url = ? WHERE workspace_id = ? AND code = ?')->execute([$url, (int)ws('id'), $lk['code']]);
    return ['code' => $lk['code'], 'short' => crm_link_short($lk['code']), 'url' => $url];
}
/** لو الرسالة فيها #كود من الروابط المتتبعة، بيرجعه */
function cap_link_code_in(string $text): string
{
    if (!preg_match_all('/#([A-Za-z0-9]{7})\b/', $text, $m)) return '';
    $st = db()->prepare('SELECT code FROM crm_links WHERE workspace_id = ? AND code = ? LIMIT 1');
    foreach ($m[1] as $c) { $st->execute([(int)ws('id'), $c]); if ($st->fetchColumn()) return $c; }
    return '';
}

/* ---------- #60 Google Sheets (CSV منشور) ---------- */
function cap_sheet_cfg(): array
{
    return (json_decode((string)setting('crm_sheet_' . (int)ws('id'), ''), true) ?: []) + ['url' => '', 'seen' => 0, 'last' => '', 'err' => ''];
}
/** بيسحب الصفوف الجديدة بس (بعد آخر صف اتشاف). بيرجع عدد الـ Leads الجديدة */
function cap_sheet_tick(): int
{
    $c = cap_sheet_cfg(); if ($c['url'] === '') return 0;
    if (!preg_match('~^https://docs\.google\.com/spreadsheets/~', $c['url'])) return 0;
    $u = $c['url'];
    if (preg_match('~/spreadsheets/d/(?:e/)?([\w-]+)~', $u) && strpos($u, 'output=csv') === false && strpos($u, 'format=csv') === false) {
        if (preg_match('~/d/e/([\w-]+)~', $u, $m)) $u = 'https://docs.google.com/spreadsheets/d/e/' . $m[1] . '/pub?output=csv';
        elseif (preg_match('~/d/([\w-]+)~', $u, $m)) $u = 'https://docs.google.com/spreadsheets/d/' . $m[1] . '/export?format=csv' . (preg_match('/gid=(\d+)/', $c['url'], $g) ? '&gid=' . $g[1] : '');
    }
    $ctx = stream_context_create(['http' => ['timeout' => 15, 'follow_location' => 1, 'max_redirects' => 4, 'header' => "User-Agent: AIPush-CRM\r\n"]]);
    $csv = @file_get_contents($u, false, $ctx);
    $save = function ($c) { save_setting('crm_sheet_' . (int)ws('id'), json_encode($c, JSON_UNESCAPED_UNICODE)); };
    if ($csv === false || stripos(substr($csv, 0, 200), '<html') !== false) { $c['err'] = t('مش قادرين نقرا الشيت. اتأكد إنه منشور (File ← Share ← Publish to web ← CSV).'); $save($c); return 0; }
    $n = cap_sheet_import($csv, $c); $save($c);
    return $n;
}
/** بيحوّل CSV لـ Leads من بعد الصف رقم $c['seen'] ويحدّث العداد */
function cap_sheet_import(string $csv, array &$c): int
{
    $rows = array_map('str_getcsv', preg_split('/\r\n|\n|\r/', trim($csv)));
    $head = array_map(function ($h) { return mb_strtolower(preg_replace('/[\s_\-]+/u', '', (string)$h)); }, array_shift($rows) ?: []);
    $col = function (array $keys) use ($head) { foreach ($head as $i => $h) foreach ($keys as $k) if ($h !== '' && mb_strpos($h, $k) !== false) return $i; return null; };
    $ix = ['name' => $col(['name', 'الاسم', 'اسم']), 'phone' => $col(['phone', 'mobile', 'whatsapp', 'رقم', 'موبايل', 'جوال', 'هاتف']), 'email' => $col(['email', 'mail', 'ايميل', 'إيميل', 'البريد']), 'company' => $col(['company', 'شركة', 'الشركة']), 'msg' => $col(['message', 'notes', 'رسالة', 'ملاحظات', 'تفاصيل'])];
    $n = 0; $total = count($rows);
    foreach (array_slice($rows, (int)$c['seen']) as $r) {
        $g = function ($k) use ($r, $ix) { return $ix[$k] === null ? '' : trim((string)($r[$ix[$k]] ?? '')); };
        if ($g('phone') === '' && $g('email') === '') continue;
        $l = crm_lead_upsert(['source' => 'import', 'name' => $g('name') ?: ($g('email') ?: $g('phone')), 'phone' => $g('phone'), 'email' => $g('email'), 'company' => $g('company'), 'owner_id' => null]);
        if ($l && empty($l['merged'])) { $n++; crm_act_add((int)$l['id'], 'note', '📄 Google Sheets' . ($g('msg') !== '' ? ': “' . mb_substr($g('msg'), 0, 500) . '”' : '')); }
    }
    $c['seen'] = $total; $c['last'] = date('Y-m-d H:i:s'); $c['err'] = '';
    return $n;
}

/* ---------- #66 مراحل قابلة للتعديل ---------- */
function crm_stage_palette(): array
{
    // الأسماء الكاملة مكتوبة هنا عشان Tailwind يلقطها
    return ['sky' => 'bg-sky-100 text-sky-700', 'violet' => 'bg-violet-100 text-violet-700', 'amber' => 'bg-amber-100 text-amber-800', 'orange' => 'bg-orange-100 text-orange-800', 'lime' => 'bg-lime-100 text-lime-800', 'ink' => 'bg-ink-100 text-ink-500',
        'rose' => 'bg-rose-100 text-rose-700', 'teal' => 'bg-teal-100 text-teal-700', 'fuchsia' => 'bg-fuchsia-100 text-fuchsia-700', 'cyan' => 'bg-cyan-100 text-cyan-700', 'emerald' => 'bg-emerald-100 text-emerald-700', 'indigo' => 'bg-indigo-100 text-indigo-700'];
}
function crm_stage_cfg(): array
{
    return (json_decode((string)setting('crm_stages_' . (int)ws('id'), ''), true) ?: []) + ['labels' => [], 'colors' => [], 'custom' => [], 'en' => []];
}
/** [key => class] لكل المراحل بالترتيب */
function crm_stage_colors(): array
{
    $c = crm_stage_cfg(); $pal = crm_stage_palette();
    $def = ['new' => 'sky', 'contacted' => 'violet', 'qualified' => 'amber', 'proposal' => 'orange', 'won' => 'lime', 'lost' => 'ink'];
    foreach ((array)$c['custom'] as $x) $def[$x['key']] = $x['color'] ?? 'teal';
    $out = []; foreach (crm_stages() as $k => $_) $out[$k] = $pal[$c['colors'][$k] ?? $def[$k] ?? 'teal'] ?? $pal['teal'];
    return $out;
}

/* ---------- #65 أكتر من Pipeline ---------- */
function crm_pipelines(?string $lg = null): array
{
    $lg = $lg ?? (function_exists('lang') ? lang() : 'ar');
    $l = json_decode((string)setting('crm_pipes_' . (int)ws('id'), ''), true) ?: [];
    if ($lg === 'en') { $o = ['sales' => 'Sales']; foreach ($l as $x) { if (empty($x['key'])) continue; $v = trim((string)($x['label_en'] ?? '')) ?: (($x['key'] === 'sales') ? '' : (string)($x['label'] ?? '')); if ($v !== '') $o[$x['key']] = $v; } return $o; }
    $o = ['sales' => 'المبيعات']; foreach ($l as $x) if (!empty($x['key']) && $x['key'] !== 'sales') $o[$x['key']] = $x['label']; elseif (($x['key'] ?? '') === 'sales' && !empty($x['label'])) $o['sales'] = $x['label'];
    return $o;
}

/* ---------- #64 حقول مخصصة ---------- */
function crm_custom_fields(): array
{
    return []; // أُلغيت ميزة «الحقول والتاجات» (البيانات القديمة محفوظة ولا تُعرض)
    return json_decode((string)setting('crm_fields_' . (int)ws('id'), ''), true) ?: [];
}
function crm_custom_clean(array $in): array
{
    $o = []; $known = [];
    foreach (crm_custom_fields() as $f) {
        $known[$f['key']] = 1;
        $v = trim((string)($in[$f['key']] ?? '')); if ($v === '') continue;
        if ($f['type'] === 'number') { $n = strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',']); $n = preg_match('/^[-+]?\d{1,3}(,\d{3})+(\.\d+)?$/', $n) ? str_replace(',', '', $n) : str_replace(',', '.', $n); if (is_numeric($n)) $v = (string)(float)$n; } // 1,000 = ألف؛ نص مش رقمي يفضل كما هو
        // اختيار قديم اتغير اسمه/اتشال: بيفضل محفوظ بدل ما يتمسح بصمت
        $o[$f['key']] = mb_substr($v, 0, 200);
    }
    foreach ($in as $k => $v) if (!isset($known[$k]) && is_string($k) && preg_match('/^[a-z0-9_]{1,40}$/i', $k) && is_scalar($v) && trim((string)$v) !== '') $o[$k] = mb_substr(trim((string)$v), 0, 200); // حقل اتمسح من الإعدادات: بياناته تفضل
    return $o;
}

/* ---------- #62 تاجات أوتوماتيك بقواعد ---------- */
function crm_tag_rules(): array
{
    return []; // أُلغيت قواعد التاجات التلقائية
    return json_decode((string)setting('crm_tagrules_' . (int)ws('id'), ''), true) ?: [];
}
/** بيرجع التاجات الجديدة اللي اتضافت */
function crm_auto_tag(array $l): array
{
    $rules = crm_tag_rules(); if (!$rules) return [];
    $cf = json_decode((string)($l['custom'] ?? ''), true) ?: [];
    $fields = ['name' => (string)$l['name'], 'company' => (string)$l['company'], 'title' => (string)$l['title'], 'country' => trim((string)$l['country'] . ' ' . (($cx = countries()[crm_country_iso((string)$l['country'], (string)$l['phone'])] ?? null) ? $cx['ar'] . ' ' . $cx['en'] : '')), 'note' => (string)$l['note'], 'email' => (string)$l['email'], 'phone' => (string)$l['phone'], 'custom' => implode(' ', $cf)];
    $have = array_filter(array_map('trim', explode(',', (string)$l['tags']))); $add = [];
    foreach ($rules as $r) {
        $w = mb_strtolower(trim((string)($r['has'] ?? ''))); $tg = mb_substr(trim((string)($r['tag'] ?? '')), 0, 30); if ($w === '' || $tg === '') continue;
        $hay = ($r['field'] ?? 'any') === 'any' ? implode(' ', $fields) : ($fields[$r['field']] ?? '');
        if ($r['field'] === 'phone' && preg_match('/^\+?\d+$/', $w)) { $ok = strpos(preg_replace('/\D/', '', $hay), ltrim($w, '+')) === 0; } else $ok = mb_strpos(mb_strtolower($hay), $w) !== false;
        if ($ok && !in_array($tg, $have, true) && !in_array($tg, $add, true)) $add[] = $tg;
    }
    if ($add) db()->prepare('UPDATE crm_leads SET tags = ? WHERE id = ?')->execute([mb_substr(implode(', ', array_slice(array_merge($have, $add), 0, 12)), 0, 255), (int)$l['id']]);
    return $add;
}

/* ---------- #63 دمج يدوي ---------- */
/** $keep يفضل، $drop يتمسح بعد ما كل حاجته تتنقل. $pick: [field => 'keep'|'drop'] */
function crm_merge_leads(int $keep, int $drop, array $pick): bool
{
    $wid = (int)ws('id'); $a = crm_lead($keep); $b = crm_lead($drop); if (!$a || !$b || $keep === $drop) return false;
    $set = []; $vals = [];
    foreach (['name', 'company', 'title', 'email', 'phone', 'linkedin', 'country', 'stage', 'deal_value', 'owner_id', 'note', 'pipeline'] as $f) {
        if (!array_key_exists($f, $a)) continue;
        $use = ($pick[$f] ?? '') === 'drop' ? $b[$f] : ($a[$f] === null || $a[$f] === '' ? $b[$f] : $a[$f]);
        if ($use !== $a[$f]) { $set[] = "$f = ?"; $vals[] = $use; }
    }
    if (array_key_exists('unsub', $a) && !empty($b['unsub']) && empty($a['unsub'])) $set[] = 'unsub = 1'; // اللي لغى الاشتراك يفضل لاغيه
    // الأرقام والإيميلات: مفيش حاجة بتضيع في الدمج، اللي مش أساسي بيروح للإضافي
    foreach (['phone', 'email'] as $k) { if (!array_key_exists($k . 's', $a)) continue;
        $main = ($pick[$k] ?? '') === 'drop' ? $b[$k] : ((string)$a[$k] !== '' ? $a[$k] : $b[$k]);
        $all = array_merge([(string)$a[$k]], json_decode((string)($a[$k . 's'] ?? ''), true) ?: [], [(string)$b[$k]], json_decode((string)($b[$k . 's'] ?? ''), true) ?: []);
        $rest = array_values(array_slice(array_unique(array_filter($all, function ($x) use ($main) { return $x !== '' && $x !== (string)$main; })), 0, 10));
        $set[] = $k . 's = ?'; $vals[] = $rest ? json_encode($rest) : null; }
    $tags = mb_substr(implode(', ', array_slice(array_unique(array_filter(array_map('trim', array_merge(explode(',', (string)$a['tags']), explode(',', (string)$b['tags']))))), 0, 12)), 0, 255); $set[] = 'tags = ?'; $vals[] = $tags ?: null;
    $cf = (json_decode((string)($b['custom'] ?? ''), true) ?: []) + []; $cf = array_merge($cf, json_decode((string)($a['custom'] ?? ''), true) ?: []);
    if (array_key_exists('custom', $a)) { $set[] = 'custom = ?'; $vals[] = $cf ? json_encode($cf, JSON_UNESCAPED_UNICODE) : null; }
    foreach (['ext_id', 'src_url', 'link_code', 'coupon', 'referred_by', 'q_budget', 'q_when'] as $f) if (array_key_exists($f, $a) && ($a[$f] === null || $a[$f] === '') && $b[$f] !== null && $b[$f] !== '') { $set[] = "$f = ?"; $vals[] = $b[$f]; }
    $pdo = db(); $pdo->beginTransaction();
    try {
        if (array_key_exists('ext_id', $b) && $b['ext_id']) $pdo->prepare('UPDATE crm_leads SET ext_id = NULL WHERE id = ?')->execute([$drop]); // unique لو موجود
        $vals[] = $keep; $pdo->prepare('UPDATE crm_leads SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals);
        foreach (['crm_acts', 'crm_deals', 'crm_bookings', 'crm_visits', 'crm_mails', 'crm_notifs', 'crm_tasks'] as $tb) { try { $pdo->prepare("UPDATE $tb SET lead_id = ? WHERE lead_id = ? AND workspace_id = ?")->execute([$keep, $drop, $wid]); } catch (Throwable $e) {} }
        $pdo->prepare('UPDATE crm_leads SET referred_by = ? WHERE referred_by = ? AND workspace_id = ?')->execute([$keep, $drop, $wid]);
        $pdo->prepare('UPDATE crm_leads SET referred_by = NULL WHERE id = ? AND referred_by = ?')->execute([$keep, $keep]); // مايبقاش مُحيل لنفسه
        $pdo->prepare('DELETE FROM crm_leads WHERE id = ? AND workspace_id = ?')->execute([$drop, $wid]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    if (function_exists('crm_sync_next_from_tasks')) { try { crm_sync_next_from_tasks($keep); } catch (Throwable $e) {} }
    crm_act_add($keep, 'note', '🔗 ' . t('اتدمج معاه: %s', (string)$b['name']));
    if (function_exists('crm_deals_rollup')) crm_deals_rollup($keep);
    return true;
}

/* ---------- نتيجة المكالمة ---------- */
/** #78 بعد نتيجة مكالمة */
function crm_on_call_outcome(array $l, string $oc): string
{
    if ($oc === 'answered') { db()->prepare('UPDATE crm_leads SET no_answer = 0 WHERE id = ?')->execute([(int)$l['id']]); return ''; }
    if ($oc !== 'no_answer') return '';
    $n = (int)($l['no_answer'] ?? 0) + 1; db()->prepare('UPDATE crm_leads SET no_answer = ? WHERE id = ?')->execute([$n, (int)$l['id']]);
    return ''; // عدّاد عدم الرد بس (خطط المتابعة اتشالت)
}


/* ---------- #83 مهام مستقلة (أو مربوطة بعميل) ---------- */
function crm_tasks_open(int $uid, int $limit = 30): array
{
    $st = db()->prepare("SELECT t.*, l.name lead_name FROM crm_tasks t LEFT JOIN crm_leads l ON l.id = t.lead_id WHERE t.workspace_id = ? AND (t.user_id = ? OR t.user_id IS NULL) AND t.done_at IS NULL ORDER BY (t.due_at IS NULL), t.due_at, t.id DESC LIMIT " . (int)$limit);
    $st->execute([(int)ws('id'), $uid]);
    return array_map(function ($r) { return ['id' => (int)$r['id'], 'title' => $r['title'], 'due' => $r['due_at'] ? fmt_date($r['due_at'], 'Y-m-d\TH:i') : '', 'lead' => (int)$r['lead_id'], 'lead_name' => (string)($r['lead_name'] ?? '')]; }, $st->fetchAll());
}

/* ---------- #84 تذكير يومي بالإيميل لكل موظف بمتابعاته ومهامه ---------- */
function crm_daily_digest(): int
{
    $wid = (int)ws('id'); if (!function_exists('smtp_config') || !smtp_config($wid)) return 0;
    $tz = new DateTimeZone(site_timezone()); $now = new DateTime('now', $tz);
    if ((int)$now->format('G') < 8) return 0; // بيتبعت الصبح بس
    $day = $now->format('Y-m-d'); if (setting('crm_digest_day_' . $wid, '') === $day) return 0;
    $end = (clone $now)->setTime(23, 59, 59)->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    $n = 0;
    // منافسات جديدة مطابقة لكلمات الشركة خلال آخر 24 ساعة (تظهر لكل أعضاء الفريق في نفس الإيميل)
    $tnd = [];
    if (function_exists('tnd_cfg') && function_exists('tnd_hits')) {
        try { $cfg = tnd_cfg(); if ($cfg['words']) {
            $st = db()->prepare('SELECT * FROM tenders WHERE first_seen > ? AND deadline >= ? ORDER BY deadline LIMIT 800'); $st->execute([date('Y-m-d H:i:s', time() - 86400), date('Y-m-d H:i:s', time() + 86400 * max(0, (int)$cfg['min_days']))]);
            foreach ($st->fetchAll() as $t0) { if (tnd_hits($t0, $cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen'])) $tnd[] = $t0; if (count($tnd) >= 15) break; }
        } } catch (Throwable $e) { $tnd = []; }
    }
    $tni = ''; foreach ($tnd as $t0) $tni .= '<li><a href="' . e(function_exists('tnd_url') ? tnd_url($t0) : base_url() . '/' . url('tenders')) . '">' . e(mb_substr((string)$t0['name'], 0, 160)) . '</a>' . (!empty($t0['agency']) ? ' - ' . e((string)$t0['agency']) : '') . ' <small style="color:#5C6862">' . e(t('آخر موعد %s', fmt_date((string)$t0['deadline'], 'd/m'))) . '</small></li>';
    foreach (crm_members() as $m) {
        $uid = (int)$m['id']; if (empty($m['email'])) continue;
        $st = db()->prepare("SELECT id, name, next_note, next_at FROM crm_leads WHERE workspace_id = ? AND owner_id = ? AND next_at IS NOT NULL AND next_at <= ? AND stage NOT IN ('won','lost') ORDER BY next_at LIMIT 30");
        $st->execute([$wid, $uid, $end]); $leads = $st->fetchAll();
        $st = db()->prepare("SELECT title, due_at FROM crm_tasks WHERE workspace_id = ? AND user_id = ? AND done_at IS NULL AND (due_at IS NULL OR due_at <= ?) ORDER BY due_at LIMIT 30");
        $st->execute([$wid, $uid, $end]); $tasks = $st->fetchAll();
        if (!$leads && !$tasks && !$tnd) continue;
        $li = ''; foreach ($leads as $l) $li .= '<li><a href="' . e(base_url() . '/' . url('prospects', ['lead' => (int)$l['id']])) . '">' . e($l['name']) . '</a>' . ($l['next_note'] ? ' - ' . e($l['next_note']) : '') . ' <small style="color:#5C6862">' . e(fmt_date($l['next_at'], 'h:i A')) . '</small></li>';
        $ti = ''; foreach ($tasks as $t) $ti .= '<li>' . e($t['title']) . ($t['due_at'] ? ' <small style="color:#5C6862">' . e(fmt_date($t['due_at'], 'd/m h:i A')) . '</small>' : '') . '</li>';
        $html = '<div style="font-family:Tahoma,Arial,sans-serif;font-size:14px;line-height:1.8" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><p>' . e(t('صباح الخير %s، ده شغلك النهارده:', preg_split('/\s+/u', (string)$m['name'])[0] ?? '')) . '</p>'
            . ($li ? '<b>' . e(t('متابعات العملاء (%s)', count($leads))) . '</b><ul>' . $li . '</ul>' : '') . ($ti ? '<b>' . e(t('مهام (%s)', count($tasks))) . '</b><ul>' . $ti . '</ul>' : '') . ($tni ? '<b>' . e(t('🏛️ منافسات جديدة تناسبكم (%s)', count($tnd))) . '</b><ul>' . $tni . '</ul><p><a href="' . e(base_url() . '/' . url('tenders')) . '">' . e(t('كل المنافسات المطابقة')) . '</a></p>' : '')
            . '<p><a href="' . e(base_url() . '/' . url('crm_leads') . '#due') . '" style="display:inline-block;background:#078A4C;color:#fff;padding:8px 16px;border-radius:8px;text-decoration:none">' . e(t('افتح شغل النهارده')) . '</a></p></div>';
        try { if (send_mail((string)$m['email'], ($tnd ? t('شغلك النهارده: %s متابعة و%s مهمة و%s منافسة جديدة', count($leads), count($tasks), count($tnd)) : t('شغلك النهارده: %s متابعة و%s مهمة', count($leads), count($tasks))), $html, null, $wid) !== false) $n++; } catch (Throwable $e) {}
    }
    if ($n) save_setting('crm_digest_day_' . $wid, $day); // اليوم يتعلّم بس لو الإيميل وصل لحد
    return $n;
}

/* ---------- البريفنج اليومي للمبيعات: ما الذي يحتاج انتباهك اليوم ---------- */
/**
 * يرجّع صورة ذكية للـ pipeline تساعد المندوب يبدأ يومه: صفقات واقفة، متابعات فات موعدها،
 * صفقات بقيمة شاذة، وميتينجات اليوم. كله حساب SQL (بدون تكلفة ذكاء).
 * $uid = 0 يعني كل الشركة؛ غير ذلك يقتصر على عملاء هذا المندوب.
 */
function crm_brief_data(int $wid, int $uid = 0): array
{
    $tz = new DateTimeZone(site_timezone());
    $now = new DateTime('now', $tz);
    $utc = new DateTimeZone(date_default_timezone_get());
    $toUtc = function (DateTime $d) use ($utc) { return (clone $d)->setTimezone($utc)->format('Y-m-d H:i:s'); };
    $nowU = $toUtc($now);
    $todayStart = $toUtc((clone $now)->setTime(0, 0, 0));
    $todayEnd = $toUtc((clone $now)->setTime(23, 59, 59));
    $own = $uid > 0 ? ' AND l.owner_id = ' . (int)$uid : '';

    // متوسط قيمة الصفقات المكسوبة (للكشف عن الشاذ)
    $avg = (float)db()->query("SELECT COALESCE(AVG(deal_value),0) FROM crm_leads WHERE workspace_id = " . (int)$wid . " AND stage = 'won' AND deal_value > 0")->fetchColumn();

    // 1) صفقات واقفة: مرحلة نشطة، آخر نشاط (أو الإنشاء) أقدم من 14 يومًا
    $st = db()->prepare("SELECT l.id, l.name, l.company, l.stage, l.deal_value,
            GREATEST(COALESCE(MAX(a.created_at), l.created_at), l.created_at) AS last_act,
            DATEDIFF(?, GREATEST(COALESCE(MAX(a.created_at), l.created_at), l.created_at)) AS idle_days
        FROM crm_leads l LEFT JOIN crm_acts a ON a.lead_id = l.id
        WHERE l.workspace_id = ? AND l.stage NOT IN ('won','lost','new')$own
        GROUP BY l.id
        HAVING idle_days >= 14
        ORDER BY idle_days DESC LIMIT 30");
    $st->execute([$nowU, $wid]);
    $stuck = $st->fetchAll();

    // 2) متابعات فات موعدها + مهام متأخرة
    $st = db()->prepare("SELECT l.id, l.name, l.company, l.next_note, l.next_at
        FROM crm_leads l WHERE l.workspace_id = ? AND l.next_at IS NOT NULL AND l.next_at <= ? AND l.stage NOT IN ('won','lost')$own
        ORDER BY l.next_at LIMIT 30");
    $st->execute([$wid, $nowU]);
    $overdue = $st->fetchAll();
    $tOwn = $uid > 0 ? ' AND t.user_id = ' . (int)$uid : '';
    $st = db()->prepare("SELECT t.title, t.due_at, t.lead_id, l.name AS lead FROM crm_tasks t LEFT JOIN crm_leads l ON l.id = t.lead_id
        WHERE t.workspace_id = ? AND t.done_at IS NULL AND t.due_at IS NOT NULL AND t.due_at <= ?$tOwn ORDER BY t.due_at LIMIT 30");
    $st->execute([$wid, $nowU]);
    $tasks = $st->fetchAll();

    // 3) صفقات بقيمة شاذة (أكبر من 3× المتوسط أو أقل من ثلثه) - فقط لو عندنا متوسط
    $anomaly = [];
    if ($avg > 0) {
        $hi = $avg * 3; $lo = $avg / 3;
        $st = db()->prepare("SELECT l.id, l.name, l.company, l.stage, l.deal_value FROM crm_leads l
            WHERE l.workspace_id = ? AND l.stage NOT IN ('won','lost') AND l.deal_value > 0 AND (l.deal_value >= ? OR l.deal_value <= ?)$own
            ORDER BY l.deal_value DESC LIMIT 20");
        $st->execute([$wid, $hi, $lo]);
        foreach ($st->fetchAll() as $r) { $r['kind'] = $r['deal_value'] >= $hi ? 'high' : 'low'; $anomaly[] = $r; }
    }

    // 4) ميتينجات اليوم (من الحجوزات)
    $mOwn = $uid > 0 ? ' AND l.owner_id = ' . (int)$uid : '';
    $st = db()->prepare("SELECT b.start_at, b.lead_id, l.name AS lead, l.company, l.stage, l.next_note
        FROM crm_bookings b LEFT JOIN crm_leads l ON l.id = b.lead_id
        WHERE b.workspace_id = ? AND b.start_at BETWEEN ? AND ?$mOwn ORDER BY b.start_at LIMIT 30");
    $st->execute([$wid, $todayStart, $todayEnd]);
    $meetings = $st->fetchAll();

    return ['avg' => $avg, 'stuck' => $stuck, 'overdue' => $overdue, 'tasks' => $tasks, 'anomaly' => $anomaly, 'meetings' => $meetings,
        'count' => count($stuck) + count($overdue) + count($tasks) + count($anomaly) + count($meetings)];
}

/**
 * "اليوم باختصار": جملة أو اتنين بصوت مدير مبيعات حاد (بشري، بلا حشو) تلخّص أهم حاجة اليوم.
 * يُولَّد مرة واحدة في اليوم لكل (شركة/مستخدم/لغة) ويُخزَّن (توفير تكلفة). يرجّع '' لو مفيش ذكاء أو مفيش داتا.
 */
function crm_brief_summary(int $wid, int $uid, array $B): string
{
    if (($B['count'] ?? 0) < 1 || !function_exists('ai_connection') || !ai_connection()) return '';
    $lang = function_exists('lang') ? lang() : 'ar';
    $day = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    $key = 'crm_brief_sum2_' . $wid . '_' . $uid . '_' . $lang;
    $cached = json_decode((string)setting($key, ''), true);
    if (is_array($cached) && ($cached['day'] ?? '') === $day && isset($cached['txt'])) return (string)$cached['txt'];

    $pick = function (array $rows, $cb, int $n = 3) { return array_slice(array_map($cb, $rows), 0, $n); };
    $data = [
        'meetings_today' => count($B['meetings']),
        'first_meetings' => $pick($B['meetings'], function ($m) { return ['who' => $m['lead'] ?: '-', 'at' => fmt_date($m['start_at'], 'h:i A'), 'note' => mb_substr((string)($m['next_note'] ?? ''), 0, 60)]; }),
        'overdue_followups' => count($B['overdue']),
        'overdue_tasks' => count($B['tasks']),
        'stalled_deals' => count($B['stuck']),
        'longest_stalled' => $pick($B['stuck'], function ($l) { return ['who' => $l['name'], 'idle_days' => (int)$l['idle_days']]; }, 2),
        'unusual_value_deals' => count($B['anomaly']),
    ];
    $sys = $lang === 'en'
        ? "You are a sharp, no-nonsense sales manager giving your rep a 1-2 sentence heads-up to start the day, based ONLY on the JSON data provided. Be direct and specific: the single most important thing to do first and the one number that matters. Use ONLY names that appear in the data; never invent or guess a name, and do NOT address the rep by name at all (just start with the action). Plain English like a real person talks. Ban filler and AI clichés (no \"in today's fast-paced world\", no \"let's dive in\", no em dashes, no \"it's not just X, it's Y\"). No greeting, no sign-off. Max 2 short sentences."
        : "إنت مدير مبيعات شاطر وواقعي، بتدي المندوب جملة أو اتنين قصيرين يبدأ بيهم يومه، بناءً على بيانات الـ JSON دي **بس**. كن مباشر ومحدد: أهم حاجة يعملها الأول والرقم الوحيد اللي يفرق. استخدم **الأسماء اللي في البيانات بس**؛ ممنوع تخترع أو تخمّن أي اسم، وممنوع تنادي المندوب باسمه خالص (ابدأ بالإجراء على طول). كلام طبيعي بالعامية المصرية الخفيفة. امنع الحشو وكليشيهات الذكاء (مفيش \"في عالمنا السريع\"، مفيش \"خليني أوضح\"، مفيش شرطات طويلة). من غير سلام ولا ختام. حد أقصى جملتين قصيرتين.";
    try {
        $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => json_encode($data, JSON_UNESCAPED_UNICODE)]], 160, 'assistant');
        $txt = trim((string)($r['text'] ?? '')); if (function_exists('ai_strip_dashes')) $txt = ai_strip_dashes($txt);
        $txt = mb_substr($txt, 0, 400);
        if ($txt !== '') save_setting($key, json_encode(['day' => $day, 'txt' => $txt], JSON_UNESCAPED_UNICODE));
        return $txt;
    } catch (Throwable $e) { return ''; }
}

/* ---------- #88 منشن @ في ملاحظات العميل ---------- */
function crm_mentions(string $body, int $leadId): int
{
    if (strpos($body, '@') === false) return 0; $n = 0; $me = (int)(current_user()['id'] ?? 0);
    $lead = crm_lead($leadId);
    foreach (crm_members() as $m) {
        $first = preg_split('/\s+/u', trim((string)$m['name']))[0] ?? ''; if ($first === '' || (int)$m['id'] === $me) continue;
        if (preg_match('/@' . preg_quote($first, '/') . '(?![\p{L}\d_])/u', $body)) { crm_notify((int)$m['id'], $leadId, 'mention', t('%s عمل لك منشن على %s: %s', (string)(current_user()['name'] ?? ''), (string)($lead['name'] ?? ''), mb_substr($body, 0, 160))); $n++; }
    }
    return $n;
}

/* ---------- #92 #93 الإعلانات ← العملاء: تكلفة العميل والعائد لكل حملة ---------- */
function crm_report_campaigns(string $from, string $to): array
{
    $wid = (int)ws('id'); $camps = []; $err = '';
    $fxd = getenv('UI_FIXTURES');
    try {
        if ($fxd && is_file($fxd . '/ads.json')) $camps = (array)(json_decode((string)file_get_contents($fxd . '/ads.json'), true)['campaigns'] ?? []);
        elseif (module_enabled('ads') && ($z = zernio_or_null())) $camps = (array)(ads_campaigns($z, ['fromDate' => substr($from, 0, 10), 'toDate' => substr($to, 0, 10), 'limit' => 100])['campaigns'] ?? []);
    } catch (Throwable $e) { $err = $e->getMessage(); }
    $st = db()->prepare("SELECT ad_campaign c, COUNT(*) n, SUM(stage = 'won') w, COALESCE(SUM(CASE WHEN stage = 'won' THEN deal_value END), 0) v FROM crm_leads WHERE workspace_id = ? AND ad_campaign IS NOT NULL AND created_at BETWEEN ? AND ? GROUP BY ad_campaign");
    $st->execute([$wid, $from, $to]); $by = []; foreach ($st->fetchAll() as $r) $by[(string)$r['c']] = $r;
    $out = [];
    foreach ($camps as $c) {
        $id = (string)($c['platformCampaignId'] ?? $c['id'] ?? ''); $sp = (float)($c['metrics']['spend'] ?? $c['spend'] ?? 0); $l = $by[$id] ?? ['n' => 0, 'w' => 0, 'v' => 0];
        if ($sp <= 0 && !(int)$l['n']) continue;
        $cb = (array)($c['campaignBudget'] ?? []);
        $out[] = ['id' => $id, 'name' => (string)($c['campaignName'] ?? $c['name'] ?? $id), 'pf' => (string)($c['platform'] ?? ''), 'cur' => (string)($c['currency'] ?? ''), 'spend' => $sp, 'leads' => (int)$l['n'], 'won' => (int)$l['w'], 'value' => (float)$l['v'],
            'status' => (string)($c['status'] ?? ''), 'budget' => (float)($cb['amount'] ?? 0), 'btype' => (string)($cb['type'] ?? ''),
            'cpl' => (int)$l['n'] ? $sp / (int)$l['n'] : null, 'cpw' => (int)$l['w'] ? $sp / (int)$l['w'] : null, 'roi' => $sp > 0 ? ((float)$l['v'] - $sp) / $sp * 100 : null];
    }
    usort($out, function ($a, $b) { return $b['spend'] <=> $a['spend']; });
    return ['rows' => $out, 'err' => $err];
}

/* ---------- #94 سرعة الدورة: كام يوم من جديد لحد بقى عميل ---------- */
function crm_cycle(string $from, string $to): array
{
    $st = db()->prepare("SELECT source, DATEDIFF(won_at, created_at) d FROM crm_leads WHERE workspace_id = ? AND stage = 'won' AND won_at BETWEEN ? AND ? AND won_at >= created_at");
    $st->execute([(int)ws('id'), $from, $to]); $all = []; $by = [];
    foreach ($st->fetchAll() as $r) { $all[] = (int)$r['d']; $by[$r['source']][] = (int)$r['d']; }
    $med = function (array $a) { if (!$a) return null; sort($a); $n = count($a); return $n % 2 ? $a[intdiv($n, 2)] : ($a[$n / 2 - 1] + $a[$n / 2]) / 2; };
    $src = []; foreach ($by as $k => $a) $src[] = ['src' => $k, 'n' => count($a), 'avg' => array_sum($a) / count($a), 'med' => $med($a)];
    usort($src, function ($a, $b) { return $a['avg'] <=> $b['avg']; });
    return ['n' => count($all), 'avg' => $all ? array_sum($all) / count($all) : null, 'med' => $med($all), 'min' => $all ? min($all) : null, 'max' => $all ? max($all) : null, 'src' => $src];
}

/* ---------- #97 العمولات ---------- */
function crm_comm_cfg(): array
{
    return (json_decode((string)setting('crm_comm_' . (int)ws('id'), ''), true) ?: []) + ['def' => 0, 'users' => []];
}
function crm_comm_rate(int $uid): float { $c = crm_comm_cfg(); return (float)($c['users'][$uid] ?? $c['def']); }

/* ---------- #100 تقرير شهري تلقائي للمدير بالإيميل (أول يوم في الشهر عن الشهر اللي فات) ---------- */
function crm_monthly_report(bool $force = false): int
{
    $wid = (int)ws('id'); if (!function_exists('smtp_config') || !smtp_config($wid)) return 0;
    $tz = new DateTimeZone(site_timezone()); $now = new DateTime('now', $tz); $key = $now->format('Y-m');
    if (!$force && (((int)$now->format('j') === 1 && (int)$now->format('G') < 8) || setting('crm_monthly_' . $wid, '') === $key)) return 0;
    [$from, $to] = crm_period('last_month'); $rows = crm_team_report($from, $to);
    $tot = ['leads' => 0, 'won' => 0, 'value' => 0, 'contacts' => 0]; foreach ($rows as $r) foreach ($tot as $k => $_) $tot[$k] += $r[$k];
    $cy = crm_cycle($from, $to); $cp = crm_report_campaigns($from, $to)['rows'];
    usort($rows, function ($a, $b) { return $b['value'] <=> $a['value'] ?: $b['won'] <=> $a['won']; });
    $mName = (new DateTime('first day of last month', $tz))->format('m/Y');
    $tr = ''; foreach (array_slice($rows, 0, 10) as $i => $r) $tr .= '<tr><td>' . ($i + 1) . '</td><td>' . e($r['name']) . '</td><td>' . (int)$r['leads'] . '</td><td>' . (int)$r['contacts'] . '</td><td>' . (int)$r['won'] . '</td><td>' . e(number_format($r['value'])) . '</td></tr>';
    $ctr = ''; foreach (array_slice($cp, 0, 8) as $c) $ctr .= '<tr><td>' . e($c['name']) . '</td><td>' . e(number_format($c['spend'], 2)) . '</td><td>' . $c['leads'] . '</td><td>' . ($c['cpl'] !== null ? e(number_format($c['cpl'], 2)) : '-') . '</td><td>' . ($c['roi'] !== null ? round($c['roi']) . '%' : '-') . '</td></tr>';
    $th = 'style="text-align:start;padding:6px;border-bottom:1px solid #DDE5E0;color:#5C6862;font-weight:600"';
    $html = '<div style="font-family:Tahoma,Arial,sans-serif;font-size:14px;line-height:1.7;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><h2 style="margin:0 0 8px">' . e(t('تقرير المبيعات لشهر %s', $mName)) . '</h2>'
        . '<p>' . e(t('عملاء جداد: %s · بقوا عملاء: %s · قيمة المبيعات: %s · مرات التواصل: %s', $tot['leads'], $tot['won'], number_format($tot['value']), $tot['contacts'])) . ($cy['avg'] !== null ? '<br>' . e(t('متوسط الدورة: %s يوم من أول تواصل لحد البيع', round($cy['avg'], 1))) : '') . '</p>'
        . ($tr ? '<h3>' . e(t('الفريق')) . '</h3><table style="border-collapse:collapse;width:100%"><tr><th ' . $th . '>#</th><th ' . $th . '>' . e(t('الموظف')) . '</th><th ' . $th . '>' . e(t('عملاء')) . '</th><th ' . $th . '>' . e(t('تواصل')) . '</th><th ' . $th . '>' . e(t('بقوا عملاء')) . '</th><th ' . $th . '>' . e(t('القيمة')) . '</th></tr>' . $tr . '</table>' : '')
        . ($ctr ? '<h3>' . e(t('الحملات الإعلانية')) . '</h3><table style="border-collapse:collapse;width:100%"><tr><th ' . $th . '>' . e(t('الحملة')) . '</th><th ' . $th . '>' . e(t('الصرف')) . '</th><th ' . $th . '>' . e(t('عملاء')) . '</th><th ' . $th . '>' . e(t('تكلفة العميل')) . '</th><th ' . $th . '>' . e(t('العائد')) . '</th></tr>' . $ctr . '</table>' : '')
        . '<p><a href="' . e(base_url() . '/' . url('crm_reports', ['period' => 'last_month'])) . '">' . e(t('افتح التقرير الكامل')) . '</a></p></div>';
    $n = 0;
    foreach (crm_members() as $m) if ((($m['role'] ?? '') === 'owner' || (function_exists('role_permissions') && in_array('crm.manage', role_permissions((string)($m['role'] ?? '')), true))) && !empty($m['email'])) { try { send_mail((string)$m['email'], t('تقرير المبيعات لشهر %s', $mName), $html, null, $wid); $n++; } catch (Throwable $e) {} }
    if ($n) save_setting('crm_monthly_' . $wid, $key); // يتعلّم «اتبعت» بس لو وصل لحد
    return $n;
}


/* ---------- نقل الميزانية من الحملات الخسرانة للكسبانة (قواعد ثابتة، والتنفيذ بموافقتك) ---------- */
function crm_bshift_cfg(): array
{
    return (json_decode((string)setting('crm_bshift_' . (int)ws('id'), ''), true) ?: []) + ['step' => 20, 'min_spend' => 50, 'win_roi' => 30, 'lose_roi' => -50, 'cap' => 0];
}
/** بيرجع [changes, notes]. change: id, pf, name, cur, from, to, why */
function crm_bshift_plan(array $rows, ?array $cfg = null): array
{
    $c = $cfg ?? crm_bshift_cfg(); $step = max(5, min(50, (float)$c['step'])) / 100; $min = max(0, (float)$c['min_spend']);
    $changes = []; $notes = [];
    $by = []; foreach ($rows as $r) $by[$r['cur'] ?: '-'][] = $r;
    foreach ($by as $cur => $list) {
        $ok = array_values(array_filter($list, function ($r) { return $r['btype'] === 'daily' && $r['budget'] > 0 && in_array(strtolower($r['status']), ['active', 'enabled', ''], true); }));
        $losers = []; $winners = [];
        foreach ($ok as $r) {
            if ($r['spend'] < $min) { $notes[] = ['name' => $r['name'], 'why' => t('لسه صارفة %s بس، محتاجة بيانات أكتر قبل ما نحكم عليها', number_format($r['spend'], 2))]; continue; }
            if ($r['leads'] === 0 || ($r['won'] === 0 && $r['roi'] !== null && $r['roi'] <= (float)$c['lose_roi'])) $losers[] = $r;
            elseif ($r['won'] >= 1 && $r['roi'] !== null && $r['roi'] >= (float)$c['win_roi']) $winners[] = $r;
        }
        foreach (array_filter($list, function ($r) { return $r['btype'] !== 'daily' || $r['budget'] <= 0; }) as $r) if ($r['spend'] >= $min) $notes[] = ['name' => $r['name'], 'why' => t('الميزانية مش على مستوى الحملة (أو مش يومية)، فمش بنعدّلها من هنا')];
        if (!$losers || !$winners) { if ($losers && !$winners) foreach ($losers as $r) $notes[] = ['name' => $r['name'], 'why' => t('حملة خسرانة، بس مفيش حملة كسبانة بنفس العملة ننقل لها. فكّر توقفها من صفحة الإعلانات.')]; continue; }
        $freed = 0;
        foreach ($losers as $r) { $to = max(1, round($r['budget'] * (1 - $step), 2)); $freed += $r['budget'] - $to;
            $changes[] = ['id' => $r['id'], 'pf' => $r['pf'], 'name' => $r['name'], 'cur' => $cur, 'from' => $r['budget'], 'to' => $to, 'why' => $r['leads'] === 0 ? t('صرفت %s ومجابتش ولا عميل', number_format($r['spend'], 2)) : t('العائد %s%% ومحدش اشترى', round($r['roi']))]; }
        $wsum = array_sum(array_map(function ($r) { return max(1, $r['roi']); }, $winners));
        foreach ($winners as $r) { $add = min($r['budget'] * $step, $freed * max(1, $r['roi']) / $wsum); if ($add < 0.5) continue;
            $changes[] = ['id' => $r['id'], 'pf' => $r['pf'], 'name' => $r['name'], 'cur' => $cur, 'from' => $r['budget'], 'to' => round($r['budget'] + $add, 2), 'why' => t('العائد +%s%% و%s بيعة، تكلفة العميل %s', round($r['roi']), $r['won'], $r['cpl'] !== null ? number_format($r['cpl'], 2) : '-')]; }
        // سقف إجمالي الميزانية اليومية (لو محدد): الزيادة بتتقص لحد ما الإجمالي مايعديش السقف
        if ((float)$c['cap'] > 0) {
            $total = array_sum(array_map(function ($r) { return $r['budget']; }, $ok)); foreach ($changes as $ch) if ($ch['cur'] === $cur) $total += $ch['to'] - $ch['from'];
            if ($total > (float)$c['cap']) { $over = $total - (float)$c['cap']; foreach ($changes as &$ch) if ($ch['cur'] === $cur && $ch['to'] > $ch['from'] && $over > 0) { $cut = min($over, $ch['to'] - $ch['from']); $ch['to'] = round($ch['to'] - $cut, 2); $over -= $cut; } unset($ch); }
        }
    }
    return [array_values(array_filter($changes, function ($ch) { return abs($ch['to'] - $ch['from']) >= 0.5; })), $notes];
}
function crm_bshift_log(): array { return json_decode((string)setting('crm_bshift_log_' . (int)ws('id'), '[]'), true) ?: []; }
/** تنفيذ التغييرات (أو التراجع). في وضع الاختبار (UI_FIXTURES) مابيكلمش Zernio */
function crm_bshift_apply(array $changes, string $kind = 'apply'): array
{
    $ok = []; $fail = []; $fxd = getenv('UI_FIXTURES'); $z = $fxd ? null : zernio_or_null();
    foreach ($changes as $ch) {
        try {
            if ($fxd) file_put_contents($fxd . '/../budget_calls.log', date('c') . ' PUT ' . $ch['id'] . ' ' . $ch['pf'] . ' ' . $ch['to'] . "\n", FILE_APPEND);
            elseif ($z) ads_update_campaign_budget($z, (string)$ch['id'], (string)$ch['pf'], (float)$ch['to'], 'daily');
            else throw new Exception(t('اربط Zernio الأول.'));
            $ok[] = $ch; log_activity('ads.budget_shift', $ch['id'] . ' ' . $ch['from'] . '->' . $ch['to']);
        } catch (Throwable $e) { $fail[] = $ch['name'] . ': ' . $e->getMessage(); }
    }
    if ($ok) { $log = crm_bshift_log(); array_unshift($log, ['at' => date('Y-m-d H:i:s'), 'by' => (string)(current_user()['name'] ?? ''), 'kind' => $kind, 'items' => $ok]); save_setting('crm_bshift_log_' . (int)ws('id'), json_encode(array_slice($log, 0, 20), JSON_UNESCAPED_UNICODE)); }
    return [$ok, $fail];
}

/* ---------- برنامج الإحالة: المكافآت، رسالة المشاركة، وتسجيل المكافآت اللي اتسلّمت ---------- */
function cap_ref_cfg(?int $wid = null): array
{
    $wid = $wid ?? (int)ws('id'); $c = json_decode((string)setting('crm_ref_cfg_' . $wid, ''), true) ?: [];
    return $c + ['on' => 1, 'give' => '', 'get' => '', 'when' => 'won', 'msg' => t("أهلًا {name} 👋\nلو تعرف حد محتاج خدماتنا، ابعتله الرابط ده. هو هياخد {get}، وإنت هتاخد {give} أول ما يبقى عميل.\n{link}")];
}
function cap_ref_paid(int $wid): array { $p = json_decode((string)setting('crm_ref_paid_' . $wid, ''), true); return is_array($p) ? $p : []; }
