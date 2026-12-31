<?php
/**
 * الشركات المستهدفة. 3 مصادر بتضيف شركات:
 *  manual  : المستخدم بيكتب دومين الشركة، أو اسمها لو مالهاش موقع
 *  inbound : شركات العملاء اللي كلمونا من جوه المنصة (رسائل، تعليقات، فورم، إعلانات...)
 *  ai      : الذكاء الاصطناعي بيحلل قاعدة المعرفة ويطلّع مواصفات العميل المثالي، وApollo بيرجّع شركات حقيقية
 * (الشركات القديمة من Apollo مالهاش مصدر = apollo)
 */

function tg_sources(): array
{
    return ['manual' => t('أضفتها'), 'inbound' => t('تواصلت معنا'), 'ai' => t('اقتراح الذكاء الاصطناعي'), 'apollo' => 'Apollo'];
}

/** خدمات البريد العامة: نطاقها ليس نطاق شركة */
const TG_FREE_MAIL = 'gmail|googlemail|hotmail|outlook|live|yahoo|ymail|rocketmail|icloud|me|mac|msn|aol|proton|protonmail|pm|yandex|mail|gmx|zoho|tutanota|fastmail|hey|qq|163|126';
function tg_free_mail(string $d): bool { return (bool)preg_match('/^(' . TG_FREE_MAIL . ')\.[a-z.]+$/', $d); }
/** نطاق شركة سليم من نص أو رابط، أو '' (أرقام IP والأسماء المحلية وخدمات البريد العامة تُرفض) */
function tg_domain(string $in): string
{
    $d = mb_strtolower(trim($in)); $d = (string)preg_replace('~^[a-z][a-z0-9+.-]*://~', '', $d); $d = (string)preg_replace('~[/?#].*$~s', '', $d); $d = (string)preg_replace('~^.*@~', '', $d); $d = (string)preg_replace('~:\d+$~', '', $d); $d = rtrim((string)preg_replace('~^www\.~', '', $d), '.');
    if (preg_match('/[^\x20-\x7e]/', $d) && strpos($d, '.') && function_exists('idn_to_ascii')) $d = (string)(@idn_to_ascii($d, 0, INTL_IDNA_VARIANT_UTS46) ?: '');
    if (strlen($d) > 190 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,24}|xn--[a-z0-9-]{2,59})$/', $d) || preg_match('/\.(local|localhost|internal|test|example|invalid|lan)$/', $d)) return '';
    return $d;
}
/** نطاق من بريد عمل (ليس جيميل وأمثاله) */
function tg_email_domain(?string $email): string
{
    $d = tg_domain((string)substr(strrchr((string)$email, '@') ?: '', 1)); return $d === '' || tg_free_mail($d) ? '' : $d;
}

/** شركات العملاء الذين تواصلوا من داخل المنصة ولم تُسجَّل بعد: تُنشأ وتُربط بهم. يرجع عدد الشركات الجديدة. قفل واحد حتى لا تتكرر الشركات عند فتح صفحتين معًا. */
function tg_sync_inbound(int $max = 300): int
{
    $wid = (int)ws('id'); $pdo = db(); $lk = DB_NAME_LOCK_PREFIX() . 'tg_in_' . $wid; // اسم القاعدة: قاعدتان على خادم واحد لا تتعارضان
    try { $g = $pdo->prepare('SELECT GET_LOCK(?, 0)'); $g->execute([$lk]); if ((string)$g->fetchColumn() === '0') return 0; } catch (Throwable $e) {}
    try {
        // بريد عام بلا اسم شركة لا يُربط أبدًا: يُستبعد هنا حتى لا يملأ الدفعة ويحجب العملاء الأقدم
        $st = $pdo->prepare("SELECT id, company, email FROM crm_leads WHERE workspace_id = ? AND id < ? AND company_id IS NULL AND (CHAR_LENGTH(TRIM(COALESCE(company, ''))) > 1 OR (email LIKE '%@%' AND email NOT REGEXP ?)) ORDER BY id DESC LIMIT " . max(1, $max));
        // المطابقة بالاسم فقط إن لم يكن للشركتين نطاقان مختلفان: شركتان بنفس الاسم لا تندمجان
        // كل فرع يستخدم فهرسه (ws_ext وws_dom وws_name)، والأعمدة لا تفرّق بين حالة الأحرف
        $find = $pdo->prepare("SELECT COALESCE(merged_into, id) id, domain FROM (SELECT id, merged_into, domain FROM crm_companies WHERE workspace_id = ? AND ext_id = ? UNION SELECT id, merged_into, domain FROM crm_companies WHERE workspace_id = ? AND domain = ? AND domain <> '' UNION SELECT id, merged_into, domain FROM crm_companies WHERE workspace_id = ? AND name = ? AND (? = '' OR domain IS NULL OR domain = '')) x ORDER BY (domain = ?) DESC, id LIMIT 1");
        $ins = $pdo->prepare("INSERT IGNORE INTO crm_companies (workspace_id, ext_id, name, domain, source, first_batch, last_batch) VALUES (?, ?, ?, ?, 'inbound', 0, 0)");
        $link = $pdo->prepare('UPDATE crm_leads SET company_id = ? WHERE id = ? AND workspace_id = ? AND company_id IS NULL');
        $new = 0; $done = 0; $last = PHP_INT_MAX;
        // نطاق غير صالح يُتخطى وننتقل إلى الأقدم، حتى نربط $max عميلًا أو نفحص 20 دفعة
        for ($i = 0; $i < 20 && $done < $max; $i++) { $st->execute([$wid, $last, '@(' . TG_FREE_MAIL . ')[.][a-z.]+$']); $ls = $st->fetchAll(); if (!$ls) break; foreach ($ls as $l) { $last = (int)$l['id'];
            $name = mb_substr(trim((string)$l['company']), 0, 255); $dom = tg_email_domain($l['email']);
            if (mb_strlen($name) < 2 && $dom === '') continue;
            if (mb_strlen($name) < 2) $name = $dom;
            $ext = $dom !== '' ? tg_ext($dom) : 'name:' . md5(mb_strtolower($name)); $args = [$wid, $ext, $wid, $dom, $wid, $name, $dom, $dom];
            $find->execute($args); $c = $find->fetch() ?: null;
            if (!$c) { $ins->execute([$wid, $ext, $name, $dom ?: null]); if ($ins->rowCount()) $new++; $find->execute($args); $c = $find->fetch() ?: null; }
            elseif ($dom !== '' && (string)$c['domain'] === '') $pdo->prepare('UPDATE crm_companies SET domain = ?, enriched_at = NULL WHERE id = ? AND workspace_id = ? AND (domain IS NULL OR domain = \'\')')->execute([$dom, (int)$c['id'], $wid]);
            if ($c) { $link->execute([(int)$c['id'], (int)$l['id'], $wid]); $done++; }
        } }
        return $new;
    } finally { try { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lk]); } catch (Throwable $e) {} }
}
/** يربط عميلًا بشركته فورًا بقواعد tg_sync_inbound، وموقع البطاقة يتقدّم على نطاق البريد. يرجع ['name', 'new'] أو null إن لم تُعرف شركته */
function tg_link_lead(int $id, string $site = ''): ?array
{
    $wid = (int)ws('id'); $l = crm_lead($id); if (!$l) return null; $name = mb_substr(trim((string)$l['company']), 0, 255); $dom = tg_domain($site); if ($dom === '' || tg_free_mail($dom)) $dom = tg_email_domain($l['email']);
    $cn = function (int $c) use ($wid) { $q = db()->prepare('SELECT name FROM crm_companies WHERE id = ? AND workspace_id = ?'); $q->execute([$c, $wid]); return (string)$q->fetchColumn(); };
    if ((int)$l['company_id']) { $n = $cn((int)$l['company_id']); return $n === '' ? null : ['name' => $n, 'new' => false]; }
    if (mb_strlen($name) < 2 && $dom === '') return null;
    $c = tg_card_co($wid, $name, $dom); $new = false;
    if (!$c) { $q = db()->prepare("INSERT IGNORE INTO crm_companies (workspace_id, ext_id, name, domain, source, first_batch, last_batch) VALUES (?, ?, ?, ?, 'inbound', 0, 0)"); $q->execute([$wid, $dom !== '' ? tg_ext($dom) : 'name:' . md5(mb_strtolower($name)), mb_strlen($name) < 2 ? $dom : $name, $dom ?: null]); $new = $q->rowCount() > 0; $c = tg_card_co($wid, $name, $dom); }
    if (!$c) return null;
    db()->prepare('UPDATE crm_leads SET company_id = ? WHERE id = ? AND workspace_id = ? AND company_id IS NULL')->execute([$c, $id, $wid]); return ['name' => $cn($c), 'new' => $new];
}
/** رقم الشركة المسجّلة بهذا النطاق، أو بهذا الاسم إن لم يكن للشركتين نطاقان مختلفان. 0 إن لم توجد */
function tg_card_co(int $wid, string $name, string $dom): int
{
    $c = $dom !== '' ? tg_find($wid, 'domain = ? OR ext_id = ?', [$dom, tg_ext($dom)]) : null;
    if (!$c && mb_strlen($name) > 1) $c = tg_find($wid, "name = ? AND (? = '' OR domain IS NULL OR domain = '')", [$name, $dom]); return (int)($c['id'] ?? 0);
}
/** معرّف الشركة من نطاقها (الخانة 64 حرفًا: القص كان يخلط نطاقين طويلين) */
function tg_ext(string $dom): string { return strlen($dom) <= 60 ? 'dom:' . $dom : 'dom:' . sha1($dom); }

/** شركة بشرط، والمدموجة في غيرها ترجع الباقية */
function tg_find(int $wid, string $w, array $a): ?array
{
    $st = db()->prepare("SELECT id, hidden, merged_into FROM crm_companies WHERE workspace_id = ? AND ($w) ORDER BY hidden, id LIMIT 1"); $st->execute(array_merge([$wid], $a)); $c = $st->fetch() ?: null;
    if ($c && $c['merged_into']) { $st = db()->prepare('SELECT id, hidden, merged_into FROM crm_companies WHERE workspace_id = ? AND id = ?'); $st->execute([$wid, (int)$c['merged_into']]); $c = $st->fetch() ?: $c; }
    return $c;
}
/** الشركة موجودة: لو كانت محذوفة من القائمة نعيدها */
function tg_back(array $c): array
{
    if ((int)$c['hidden']) db()->prepare('UPDATE crm_companies SET hidden = 0, hidden_at = NULL WHERE id = ? AND workspace_id = ?')->execute([(int)$c['id'], (int)ws('id')]);
    return ['id' => (int)$c['id'], 'dup' => !(int)$c['hidden'], 'back' => (bool)(int)$c['hidden']];
}
/** إضافة يدوية: نطاق (Apollo يكمّل البيانات لو كان متصلًا و$apollo مسموح) أو اسم شركة بلا موقع. يرجع ['id', 'dup', 'back'] */
function tg_add(string $in, bool $apollo = true): array
{
    $wid = (int)ws('id'); $in = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $in));
    if ($in === '') throw new CrmException(t('اكتب نطاق الشركة أو اسمها.'));
    if (mb_strlen($in) > 255) throw new CrmException(t('النص طويل جدًا. اكتب نطاق الشركة أو اسمها فقط.'));
    $d = tg_domain($in); $by = function (string $w, array $a) use ($wid) { return tg_find($wid, $w, $a); };
    if ($d === '' && preg_match('~^(https?://|www\.)|^\d{1,3}(\.\d{1,3}){3}$~i', $in)) throw new CrmException(t('هذا ليس نطاق شركة صحيحًا. اكتبه مثل: company.com'));
    if ($d !== '') {
        if (tg_free_mail($d)) throw new CrmException(t('هذا نطاق بريد عام، وليس نطاق شركة.'));
        if ($c = $by('domain = ? OR ext_id = ?', [$d, tg_ext($d)])) return tg_back($c);
        $o = [];
        if ($apollo && function_exists('crm_has_key') && crm_has_key()) { try { $o = (array)(crm_api('/organizations/enrich', ['domain' => $d], null, 'GET')['organization'] ?? []); } catch (Throwable $e) { error_log('tg_add enrich: ' . $e->getMessage()); $o = []; } }
        $ext = !empty($o['id']) ? mb_substr((string)$o['id'], 0, 64) : tg_ext($d);
        if ($c = $by('ext_id = ?', [$ext])) return tg_back($c);
        $s = function ($k, $n) use ($o) { return is_scalar($o[$k] ?? null) && (string)$o[$k] !== '' ? mb_substr((string)$o[$k], 0, $n) : null; };
        $in1 = db()->prepare('INSERT IGNORE INTO crm_companies (workspace_id, ext_id, name, domain, industry, employees, city, country, logo, linkedin, phone, source, first_batch, last_batch) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'manual\', 0, 0)');
        $in1->execute([$wid, $ext, $s('name', 255) ?? $d, $d, $s('industry', 160), isset($o['estimated_num_employees']) ? max(0, (int)$o['estimated_num_employees']) : null, $s('city', 120), $s('country', 120), $s('logo_url', 500), $s('linkedin_url', 500), mb_substr((string)crm_org_phone($o), 0, 40) ?: null]);
        $c = $by('ext_id = ?', [$ext]); if (!$c) throw new RuntimeException('tg insert'); return ['id' => (int)$c['id'], 'dup' => !$in1->rowCount(), 'back' => false]; // أضافها زميل في اللحظة نفسها
    }
    $name = trim((string)preg_replace('/\s+/u', ' ', $in)); if (mb_strlen($name) < 2 || !preg_match('/[\p{L}\p{N}]{2}/u', $name)) throw new CrmException(t('اكتب اسم الشركة كاملًا.'));
    if ($c = $by('LOWER(name) = LOWER(?)', [$name])) return tg_back($c);
    $ext = 'name:' . md5(mb_strtolower($name));
    $in1 = db()->prepare('INSERT IGNORE INTO crm_companies (workspace_id, ext_id, name, source, first_batch, last_batch) VALUES (?, ?, ?, \'manual\', 0, 0)'); $in1->execute([$wid, $ext, $name]);
    $c = $by('ext_id = ?', [$ext]); if (!$c) throw new RuntimeException('tg insert'); return ['id' => (int)$c['id'], 'dup' => !$in1->rowCount(), 'back' => false];
}

/** ملخص قاعدة المعرفة اللي الذكاء الاصطناعي بيحلله */
function tg_kb_brief(): string
{
    $kb = function_exists('kb_get') ? kb_get((int)ws('id')) : []; $c = (array)($kb['company'] ?? []); $out = [];
    foreach (['name' => 'Company', 'industry' => 'Industry', 'tagline' => 'Tagline', 'about' => 'About', 'service_area' => 'Service area'] as $k => $l) if (trim((string)($c[$k] ?? '')) !== '') $out[] = $l . ': ' . mb_substr(trim((string)$c[$k]), 0, 400);
    $sv = array_filter(array_map(function ($r) { return trim((string)($r['name'] ?? '')); }, (array)($kb['services']['rows'] ?? [])));
    if ($sv) $out[] = 'Services: ' . implode('، ', array_slice($sv, 0, 20));
    foreach ((array)($kb['audience'] ?? []) as $k => $v) if (is_string($v) && trim($v) !== '') $out[] = 'Audience ' . $k . ': ' . mb_substr(trim($v), 0, 400);
    if (!empty($kb['frame_ref']['category'])) $out[] = 'Category: ' . mb_substr((string)$kb['frame_ref']['category'], 0, 200);
    $out[] = 'Country: ' . (function_exists('cx_name') ? cx_name() : '');
    return implode("\n", $out);
}

/**
 * اقتراح شركات: الذكاء الاصطناعي بيطلّع مواصفات العميل المثالي من قاعدة المعرفة، وApollo بيرجّع شركات حقيقية بالمواصفات دي.
 * بيرجع ['added' => n, 'icp' => [...]]
 */
function tg_ai_suggest(int $page = 1): array
{
    if (!function_exists('crm_has_key') || !crm_has_key()) throw new CrmException(t('اقتراح الشركات يحتاج إلى ربط Apollo من التكاملات.'));
    if (!function_exists('ai_connection') || !ai_connection()) throw new CrmException(t('اقتراح الشركات يحتاج إلى ربط مزوّد ذكاء اصطناعي من التكاملات.'));
    $brief = tg_kb_brief();
    if (mb_strlen($brief) < 60) throw new CrmException(t('قاعدة المعرفة ناقصة. أكمل أقسام «عن الشركة» و«الخدمات» و«الجمهور المستهدف» أولًا.'));
    $wid = (int)ws('id');
    $icp = json_decode((string)setting('tg_icp_' . $wid, ''), true);
    if (!is_array($icp) || ($icp['kb'] ?? '') !== md5($brief)) {
        $r = ai_chat([['role' => 'system', 'content' => 'TARGET_ICP_JSON. You are a B2B sales analyst. From the company profile, describe the companies that would BUY from this company (its ideal customers, not its competitors). Return ONLY JSON: {"keywords":["3-6 short English industry keywords for Apollo company search"],"locations":["countries or cities in English"],"sizes":["Apollo ranges like 11,50 or 51,200"],"why":"one short Arabic sentence"}'],
            ['role' => 'user', 'content' => $brief]], 400, 'crm');
        $txt = (string)($r['text'] ?? ''); if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $j = json_decode($txt, true);
        if (!is_array($j) || empty($j['keywords'])) throw new CrmException(t('لم يُرجع الذكاء الاصطناعي مواصفات واضحة. حاول مرة أخرى.'));
        $icp = ['keywords' => implode(', ', array_slice(array_map('strval', (array)$j['keywords']), 0, 6)), 'locations' => array_slice(array_map('strval', (array)($j['locations'] ?? [])), 0, 5),
            'sizes' => array_slice(array_map('strval', (array)($j['sizes'] ?? [])), 0, 4), 'why' => mb_substr(is_scalar($j['why'] ?? '') ? (string)($j['why'] ?? '') : '', 0, 240), 'kb' => md5($brief), 'page' => 1];
        log_activity('ai.targets', $icp['keywords']);
    }
    $prefs = crm_prefs(); $batch = (int)$prefs['batch'] + 1;
    [$new, , , $b] = crm_refresh(['icp' => $icp, 'next_page' => max(1, (int)($icp['page'] ?? 1)), 'batch' => $prefs['batch']] + $prefs);
    // كل شركة رجعت في الاقتراح ومالهاش مصدر بتتعلّم "اقتراح الذكاء الاصطناعي" (اللي المستخدم شالها بتفضل مخفية)
    $u = db()->prepare("UPDATE crm_companies SET source = 'ai' WHERE workspace_id = ? AND last_batch = ? AND source IS NULL"); $u->execute([$wid, (int)$b]);
    $new = max((int)$new, $u->rowCount());
    $icp['page'] = (int)($icp['page'] ?? 1) + 1; save_setting('tg_icp_' . $wid, json_encode($icp, JSON_UNESCAPED_UNICODE));
    return ['added' => (int)$new, 'icp' => $icp];
}

/**
 * اقتراح شركات مجانًا بدون Apollo: الذكاء الاصطناعي اللي مربوط (OpenRouter/أي مزود) بيطلّع
 * شركات عملاء حقيقية بدوميناتها في السوق المستهدف، وبتتضاف عبر tg_add (منع التكرار جاهز).
 * البيانات التفصيلية بتتكمّل بعد كده بالسكرابر المجاني ("افحص الموقع"). بيرجع ['added','why'].
 */
function tg_ai_suggest_free(int $n = 10): array
{
    if (!function_exists('ai_connection') || !ai_connection()) throw new CrmException(t('اقتراح الشركات يحتاج إلى ربط مزوّد ذكاء اصطناعي من التكاملات.'));
    $brief = tg_kb_brief();
    if (mb_strlen($brief) < 60) throw new CrmException(t('قاعدة المعرفة ناقصة. أكمل أقسام «عن الشركة» و«الخدمات» و«الجمهور المستهدف» أولًا.'));
    $wid = (int)ws('id'); $n = max(3, min(20, $n));
    // دومينات موجودة بالفعل عشان الـ AI مايكررهاش
    $have = [];
    $st = db()->prepare("SELECT domain FROM crm_companies WHERE workspace_id = ? AND domain IS NOT NULL AND domain <> ''"); $st->execute([$wid]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) $have[strtolower((string)$d)] = 1;
    $country = function_exists('cx_name') ? cx_name() : '';
    $avoid = $have ? ("\nAvoid these already-known domains: " . implode(', ', array_slice(array_keys($have), 0, 40))) : '';
    $st = null; $sys = 'TARGET_COMPANIES_JSON. You are a B2B sales researcher. From the company profile below, list REAL, currently-operating companies that are likely CUSTOMERS (buyers) for this company - not competitors'
        . ($country ? (', focused on the ' . $country . ' market') : '') . '. Each must have a real website. '
        . 'Return ONLY JSON: {"companies":[{"name":"...","domain":"example.com","why":"short Arabic reason"}]} with ' . $n . ' items. '
        . 'domain = bare registrable domain only (no https, no www, no path). No duplicates, no made-up domains.' . $avoid;
    $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $brief]], min(2200, 300 + $n * 120), 'crm');
    $txt = (string)($r['text'] ?? ''); if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
    $j = json_decode($txt, true);
    $items = is_array($j) ? (array)($j['companies'] ?? []) : [];
    if (!$items) throw new CrmException(t('لم يُرجع الذكاء الاصطناعي شركات واضحة. حاول مرة أخرى، أو أكمل قاعدة المعرفة.'));
    $added = 0; $seen = []; $why = '';
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $dom = tg_domain(is_scalar($it['domain'] ?? '') ? (string)($it['domain'] ?? '') : ''); if ($dom === '' || tg_free_mail($dom)) continue;
        if (isset($have[$dom]) || isset($seen[$dom])) continue;
        $seen[$dom] = 1;
        try {
            $res = tg_add($dom);
            if (empty($res['dup'])) {
                db()->prepare("UPDATE crm_companies SET source = 'ai', name = CASE WHEN (name = domain OR name = '' OR name IS NULL) THEN ? ELSE name END WHERE workspace_id = ? AND id = ?")
                    ->execute([mb_substr((string)($it['name'] ?? $dom), 0, 255), $wid, (int)$res['id']]);
                $added++; if ($why === '') $why = mb_substr((string)($it['why'] ?? ''), 0, 240);
            }
        } catch (Throwable $e) { /* نتخطى الشركة اللي فيها مشكلة */ }
    }
    if ($added) log_activity('ai.targets_free', $added . ' companies');
    return ['added' => $added, 'why' => $why];
}

/** الاقتراح مرة واحدة في الوقت نفسه: ضغطتان كانتا تصرفان الرصيد مرتين */
function tg_suggest_once(): array
{
    $lk = DB_NAME_LOCK_PREFIX() . 'tg_ai_' . (int)ws('id'); $g = db()->prepare('SELECT GET_LOCK(?, 0)'); $g->execute([$lk]);
    if ((string)$g->fetchColumn() === '0') throw new CrmException(t('اقتراح آخر قيد التنفيذ الآن. انتظر حتى ينتهي.'));
    try { return function_exists('crm_has_key') && crm_has_key() ? tg_ai_suggest() : tg_ai_suggest_free(); }
    finally { try { db()->prepare('SELECT RELEASE_LOCK(?)')->execute([$lk]); } catch (Throwable $e) {} }
}

/** كل الشركات المستهدفة مع أشخاصها. $owner: أرقام عملاء هذا العضو وغير المسندين فقط (null = الكل). الحالة من كل العملاء، وmates_n = من هم لدى زملاء */
function tg_list(?int $owner = null, int $max = 100000): array
{
    $own = $owner === null ? 'l.id IS NOT NULL' : 'l.id IS NOT NULL AND (l.owner_id = ' . $owner . crm_free_sql('l.owner_id') . ')';
    $st = db()->prepare("SELECT c.id, c.name, c.domain, c.industry, c.employees, c.city, c.country, c.logo, c.source, c.enriched_at, COUNT(l.id) all_n, COALESCE(SUM(IF($own, 1, 0)), 0) people_n, COUNT(l.id) - COALESCE(SUM(IF($own, 1, 0)), 0) mates_n, SUM(IF($own AND l.phone IS NOT NULL AND l.phone <> '', 1, 0)) phones, SUM(IF($own AND l.email IS NOT NULL AND l.email <> '', 1, 0)) emails,
        SUM(IF(l.pipeline = 'sales' AND l.stage = 'won', 1, 0)) won_n, SUM(IF(l.pipeline = 'sales' AND l.stage = 'contacted', 1, 0)) talk_n, SUM(IF(l.pipeline = 'sales' AND l.stage = 'lost', 1, 0)) lost_n, SUM(IF(l.pipeline = 'sales', 1, 0)) sale_n, SUM(IF(l.pipeline = 'sales' AND l.stage IS NOT NULL AND l.stage NOT IN ('new','contacted','won','lost'), 1, 0)) warm_n, COALESCE(SUM(IF($own AND l.pipeline = 'sales' AND l.stage <> 'lost', l.deal_value, 0)), 0) deal_sum
        FROM crm_companies c LEFT JOIN crm_leads l FORCE INDEX (ws_company) ON l.company_id = c.id AND l.workspace_id = c.workspace_id
        WHERE c.workspace_id = ? AND c.hidden = 0 GROUP BY c.id ORDER BY c.id DESC LIMIT " . max(1, $max));
    $st->execute([(int)ws('id')]); return $st->fetchAll();
}
/** نص البحث: بلا تشكيل ولا همزات ولا رموز، والأرقام العربية كالإنجليزية */
function tg_nq(string $s): string { return strtr(tnd_norm($s), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']); }
/**
 * صفحة من الشركات. الأعداد والقوائم من كل الشركات، والتصفية والبحث والترتيب قبل القص.
 * $f: q, stat (بطاقة أو مصدر), ind, cty, st, ppl, sort, dir, max (أحدث رقم عند فتح القائمة: ما يُضاف بعده لا يزيح الصفوف), ids (صفوف بعينها دون تصفية)
 */
function tg_page(?int $owner, array $f, int $off = 0, int $n = 100): array
{
    $w = ['won' => 5, 'warm' => 4, 'talk' => 3, 'new' => 2, 'lost' => 1]; $src = tg_sources(); $c = array_fill_keys(array_merge(['_all', 'warm', 'reach', 'bare'], array_keys($src)), 0); $inds = $ctys = $hit = []; $cn = $qn = []; $top = 0;
    $v = function (string $k) use ($f) { return is_scalar($f[$k] ?? '') ? trim((string)($f[$k] ?? '')) : ''; };
    $words = array_filter(explode(' ', tg_nq(mb_substr($v('q'), 0, 200))), 'strlen'); $ids = isset($f['ids']) ? array_flip(array_map('intval', (array)$f['ids'])) : null; $max = (int)$v('max'); $stat = $v('stat');
    foreach (tg_list($owner) as $r) {
        $id = (int)$r['id']; $top = max($top, $id); $raw = (string)$r['country']; if (!isset($cn[$raw])) $cn[$raw] = tg_country($raw); $r['cn'] = $cn[$raw]; $r['stk'] = tg_status($r);
        if (!isset($src[(string)$r['source']])) $r['source'] = 'apollo'; $r['reach'] = (int)$r['phones'] + (int)$r['emails'] > 0;
        $ind = mb_strtolower((string)$r['industry']); $cty = mb_strtolower($r['cn']); $is = ['warm' => $w[$r['stk']] > 3, 'reach' => $r['reach'], 'bare' => !$r['industry'], $r['source'] => true];
        $c['_all']++; foreach ($is as $k => $on) if ($on) $c[$k]++;
        if ($ind !== '' && !isset($inds[$ind])) $inds[$ind] = tg_ar('ind', (string)$r['industry']); if ($cty !== '') $ctys[$cty] = $r['cn'];
        if ($ids !== null) { if (isset($ids[$id])) $hit[] = $r; continue; }
        if (($max && $id > $max) || ($stat !== '' && $stat !== '_all' && empty($is[$stat])) || ($v('ind') !== '' && $v('ind') !== $ind) || ($v('cty') !== '' && $v('cty') !== $cty) || ($v('st') !== '' && $v('st') !== $r['stk']) || ($v('ppl') !== '' && !$r['reach'])) continue;
        if ($words) { $h = tg_nq($r['name'] . ' ' . $r['domain'] . ' ' . $r['industry'] . ' ' . tg_ar('ind', (string)$r['industry']) . ' ' . $r['city'] . ' ' . tg_ar('city', (string)$r['city']) . ' ' . $raw . ' ' . $r['cn']); foreach ($words as $x) if (strpos($h, $x) === false) continue 2; }
        $hit[] = $r;
    }
    $sort = $v('sort'); if (in_array($sort, ['name', 'ind', 'emp', 'loc', 'ppl', 'st', 'src'], true)) {
        $key = ['name' => function ($r) { return mb_strtolower((string)$r['name']); }, 'ind' => function ($r) { return mb_strtolower(tg_ar('ind', (string)$r['industry'])); }, 'emp' => function ($r) { return (int)$r['employees']; }, 'loc' => function ($r) { return mb_strtolower(tg_place($r)); }, 'ppl' => function ($r) { return (int)$r['people_n']; }, 'st' => function ($r) use ($w) { return $w[$r['stk']]; }, 'src' => function ($r) { return $r['source']; }][$sort];
        $ks = array_map($key, $hit); $d = (int)$v('dir') < 0 ? -1 : 1; uasort($ks, function ($a, $b) use ($d) { return ($a <=> $b) * $d; }); $hit = array_map(function ($i) use ($hit) { return $hit[$i]; }, array_keys($ks)); // ترتيب ثابت: المتساوي يبقى الأحدث أولًا
    }
    natcasesort($inds); natcasesort($ctys);
    return ['rows' => $ids !== null ? $hit : array_slice($hit, max(0, $off), $n), 'total' => count($hit), 'counts' => $c, 'inds' => $inds, 'ctys' => $ctys, 'max' => $max ?: $top];
}
/** اسم الدولة بلغة الواجهة، بلا علم. «SA» و«Saudi Arabia» و«السعودية» دولة واحدة */
function tg_country(?string $raw): string
{
    $iso = crm_country_iso($raw); $x = $iso !== '' ? (countries()[$iso] ?? null) : null;
    return $x ? (string)($x[lang() === 'ar' ? 'ar' : 'en'] ?? $iso) : trim((string)$raw);
}
/** اسم المجال أو المدينة بالعربية من قائمة ثابتة، وما ليس فيها يبقى كما هو */
function tg_ar(string $k, string $v, bool $back = false): string
{
    $v = trim($v); if ($v === '') return $v; static $m = [];
    if (lang() !== 'ar') return $k === 'ind' && !$back && $v === mb_strtolower($v) ? mb_strtoupper(mb_substr($v, 0, 1)) . preg_replace_callback('/(?<=[\s\/&-])(?!(?:and|or|of|for|the)\b)\p{Ll}/u', function ($x) { return mb_strtoupper($x[0]); }, mb_substr($v, 1)) : $v;
    if (!$m) foreach (['ind' => 'accounting=المحاسبة|airlines/aviation=الطيران|apparel & fashion=الملابس والأزياء|architecture & planning=العمارة والتخطيط|automotive=السيارات|aviation & aerospace=الطيران والفضاء|banking=الخدمات المصرفية|biotechnology=التقنية الحيوية|broadcast media=الإعلام المرئي والمسموع|building materials=مواد البناء|business supplies & equipment=مستلزمات الأعمال|capital markets=أسواق المال|chemicals=الكيماويات|civic & social organization=المنظمات المجتمعية|civil engineering=الهندسة المدنية|commercial real estate=العقارات التجارية|computer & network security=أمن الشبكات والمعلومات|computer hardware=عتاد الحاسوب|computer networking=شبكات الحاسوب|computer software=البرمجيات|construction=المقاولات والبناء|consumer electronics=الإلكترونيات الاستهلاكية|consumer goods=السلع الاستهلاكية|consumer services=خدمات المستهلك|cosmetics=مستحضرات التجميل|defense & space=الدفاع والفضاء|design=التصميم|e-learning=التعليم الإلكتروني|education management=إدارة التعليم|electrical/electronic manufacturing=صناعة الكهرباء والإلكترونيات|entertainment=الترفيه|environmental services=الخدمات البيئية|events services=تنظيم الفعاليات|facilities services=خدمات المرافق|farming=الزراعة|financial services=الخدمات المالية|food & beverages=الأغذية والمشروبات|food production=إنتاج الأغذية|furniture=الأثاث|glass, ceramics & concrete=الزجاج والسيراميك والخرسانة|government administration=الإدارة الحكومية|government relations=العلاقات الحكومية|health, wellness & fitness=الصحة واللياقة|higher education=التعليم العالي|hospital & health care=المستشفيات والرعاية الصحية|hospitality=الضيافة|human resources=الموارد البشرية|import & export=الاستيراد والتصدير|industrial automation=الأتمتة الصناعية|information services=خدمات المعلومات|information technology & services=تقنية المعلومات وخدماتها|insurance=التأمين|international trade & development=التجارة والتنمية الدولية|internet=الإنترنت|investment banking=الخدمات المصرفية الاستثمارية|investment management=إدارة الاستثمار|law practice=المحاماة|legal services=الخدمات القانونية|leisure, travel & tourism=السفر والسياحة|logistics & supply chain=الخدمات اللوجستية وسلاسل الإمداد|luxury goods & jewelry=السلع الفاخرة والمجوهرات|machinery=الآلات|management consulting=الاستشارات الإدارية|maritime=النقل البحري|market research=أبحاث السوق|marketing & advertising=التسويق والإعلان|mechanical or industrial engineering=الهندسة الميكانيكية والصناعية|media production=الإنتاج الإعلامي|medical devices=الأجهزة الطبية|medical practice=العيادات الطبية|military=القطاع العسكري|mining & metals=التعدين والمعادن|nonprofit organization management=المنظمات غير الربحية|oil & energy=النفط والطاقة|online media=الإعلام الرقمي|outsourcing/offshoring=خدمات التعهيد|package/freight delivery=الشحن والتوصيل|packaging & containers=التغليف والعبوات|petrochemicals=البتروكيماويات|pharmaceuticals=الأدوية|plastics=البلاستيك|printing=الطباعة|professional training & coaching=التدريب المهني|public relations & communications=العلاقات العامة والاتصال|public safety=السلامة العامة|publishing=النشر|railroad manufacture=صناعة السكك الحديدية|real estate=العقارات|renewables & environment=الطاقة المتجددة والبيئة|research=الأبحاث|restaurants=المطاعم|retail=تجارة التجزئة|security & investigations=الأمن والحراسة|semiconductors=أشباه الموصلات|sports=الرياضة|staffing & recruiting=التوظيف|supermarkets=المتاجر الكبرى|telecommunications=الاتصالات|textiles=المنسوجات|transportation/trucking/railroad=النقل البري والسكك الحديدية|utilities=المرافق العامة|venture capital & private equity=رأس المال الجريء|warehousing=التخزين|wholesale=تجارة الجملة|wireless=الاتصالات اللاسلكية', 'city' => 'riyadh=الرياض|jeddah=جدة|mecca=مكة المكرمة|makkah=مكة المكرمة|medina=المدينة المنورة|dammam=الدمام|al khobar=الخبر|khobar=الخبر|dhahran=الظهران|al jubail=الجبيل|jubail=الجبيل|yanbu=ينبع|rabigh=رابغ|tabuk=تبوك|abha=أبها|khafji=الخفجي|al-kharj=الخرج|al kharj=الخرج|az zulfi=الزلفي|al qatif=القطيف|qatif=القطيف|hail=حائل|jazan=جازان|najran=نجران|buraidah=بريدة|taif=الطائف|al hofuf=الهفوف|neom=نيوم|dubai=دبي|abu dhabi=أبوظبي|sharjah=الشارقة|ajman=عجمان|doha=الدوحة|manama=المنامة|kuwait city=مدينة الكويت|muscat=مسقط|cairo=القاهرة|giza=الجيزة|alexandria=الإسكندرية|amman=عمّان|beirut=بيروت|baghdad=بغداد|basra=البصرة|erbil=أربيل|damascus=دمشق|casablanca=الدار البيضاء|rabat=الرباط|tunis=تونس|algiers=الجزائر|tripoli=طرابلس|khartoum=الخرطوم'] as $g => $l) foreach (explode('|', $l) as $x) { [$a, $b] = explode('=', $x, 2); $m[$g][$a] = $b; }
    if ($back) return (string)(array_search($v, $m[$k], true) ?: $v); // ما يكتبه المستخدم بالعربية يُحفظ بمفتاحه، فلا يظهر المجال مرتين في التصفية
    return $m[$k][str_replace(' and ', ' & ', mb_strtolower($v))] ?? $v;
}
/** المدينة والدولة بلغة الواجهة وفاصلتها */
function tg_place(array $r): string { return implode(lang() === 'ar' ? '، ' : ', ', array_filter([tg_ar('city', (string)($r['city'] ?? '')), tg_country((string)($r['country'] ?? ''))], 'strlen')); }

/** الشركات المزالة. back_n = عملاء جدد منها بعد إزالتها، وهي أولًا */
function tg_removed(string $q = '', int $off = 0, int $n = 100): array { $l = '%' . addcslashes($q, '%_\\') . '%'; $st = db()->prepare('SELECT c.id, c.name, c.domain, (SELECT k.name FROM crm_companies k WHERE k.id = c.merged_into) merged, (SELECT COUNT(*) FROM crm_leads l WHERE l.workspace_id = c.workspace_id AND l.company_id = c.id AND l.created_at > c.hidden_at) back_n FROM crm_companies c WHERE c.workspace_id = ? AND c.hidden = 1 AND (? = \'\' OR c.name LIKE ? OR c.domain LIKE ?) ORDER BY back_n > 0 DESC, c.id DESC LIMIT ' . $n . ' OFFSET ' . max(0, $off)); $st->execute([(int)ws('id'), $q, $l, $l]); return $st->fetchAll(); }
function tg_removed_n(string $q = ''): int { $l = '%' . addcslashes($q, '%_\\') . '%'; $st = db()->prepare('SELECT COUNT(*) FROM crm_companies WHERE workspace_id = ? AND hidden = 1 AND (? = \'\' OR name LIKE ? OR domain LIKE ?)'); $st->execute([(int)ws('id'), $q, $l, $l]); return (int)$st->fetchColumn(); }
/** حقول التعديل اليدوي كما تظهر للمستخدم بلغته */
function tg_form(array $c): array { return ['name' => (string)$c['name'], 'industry' => tg_ar('ind', (string)$c['industry']), 'employees' => (int)$c['employees'] ? (string)(int)$c['employees'] : '', 'city' => tg_ar('city', (string)$c['city']), 'country' => tg_country((string)$c['country']), 'phone' => (string)$c['phone'], 'linkedin' => (string)$c['linkedin']]; }
/** تعديل بيانات الشركة. يُكتب ما تغيّر عن القيمة التي فُتح عليها النموذج فقط. يرجع أسماء الحقول التي غيّرها زميل في الأثناء، ولا يُكتب شيء إن وُجدت */
function tg_edit(int $id, array $in, array $was): array
{
    $wid = (int)ws('id'); $mx = ['name' => 255, 'industry' => 160, 'employees' => 12, 'city' => 120, 'country' => 120, 'phone' => 40, 'linkedin' => 500]; $new = [];
    foreach ($mx as $k => $m) if (isset($in[$k], $was[$k]) && is_string($in[$k]) && is_string($was[$k])) { $x = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $in[$k])); if ($x === trim($was[$k])) continue; if (mb_strlen($x) > $m) throw new CrmException(t('النص أطول من المسموح.')); $new[$k] = $x; }
    if (isset($new['name']) && $new['name'] === '') throw new CrmException(t('اكتب اسم الشركة.'));
    if (($new['employees'] ?? '') !== '') { $e = str_replace([',', '٬', ' '], '', strtr($new['employees'], array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)))); if (!preg_match('/^\d{1,8}$/', $e)) throw new CrmException(t('عدد الموظفين رقم صحيح، مثل: 250')); $new['employees'] = $e; }
    if (($new['phone'] ?? '') !== '' && !preg_match('/^\+?[\d\s().-]{5,}$/', $new['phone'])) throw new CrmException(t('رقم الهاتف غير صحيح.'));
    if (($new['linkedin'] ?? '') !== '') { if (!preg_match('~^https?://~i', $new['linkedin'])) $new['linkedin'] = 'https://' . $new['linkedin']; if (!preg_match('~^https?://([a-z]+\.)?linkedin\.com/~i', $new['linkedin'])) throw new CrmException(t('اكتب رابط صفحة الشركة في لينكدإن.')); }
    if (!$new) return [];
    $pd = db(); $pd->beginTransaction();
    try {
        $st = $pd->prepare('SELECT * FROM crm_companies WHERE id = ? AND workspace_id = ? FOR UPDATE'); $st->execute([$id, $wid]); $now = tg_form($st->fetch() ?: []); $bad = [];
        foreach ($new as $k => $x) if ($now[$k] !== trim($was[$k]) && $now[$k] !== $x) $bad[] = $k; if ($bad) { $pd->rollBack(); return $bad; }
        foreach (['industry' => 'ind', 'city' => 'city'] as $k => $g) if (isset($new[$k])) $new[$k] = tg_ar($g, $new[$k], true);
        $pd->prepare('UPDATE crm_companies SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($new))) . ' WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_map(function ($x) { return $x === '' ? null : $x; }, array_values($new)), [$id, $wid])); $pd->commit();
    } catch (Throwable $e) { if ($pd->inTransaction()) $pd->rollBack(); throw $e; }
    return [];
}

/** عملة الصفقات: المحفوظة، ثم عملة دولة الشركة إن كانت معروفة. لا تُخمَّن */
function crm_cur(): string
{
    $wid = (int)ws('id'); $c = strtoupper((string)setting('crm_currency_' . $wid, '')); if (preg_match('/^[A-Z]{3}$/', $c)) return $c;
    if (!ws_country_set() && !in_array((string)ws('timezone'), array_column(countries(), 'tz'), true)) return '';
    return (string)(countries()[ws_country()]['cur'] ?? '');
}
/** صفقات الشركة ومهامها المفتوحة وآخر ما سُجّل لأشخاصها. $owner: عملاء هذا العضو وغير المسندين فقط */
function tg_activity(int $id, ?int $owner): array
{
    $wid = (int)ws('id'); $own = $owner === null ? '' : ' AND (l.owner_id = ' . $owner . crm_free_sql('l.owner_id') . ')'; $cur = crm_cur(); $tail = "WHERE l.workspace_id = ? AND l.company_id = ?$own"; $q = function (string $s, array $a) { $st = db()->prepare($s); $st->execute($a); return $st->fetchAll(); };
    $st = ['open' => t('مفتوحة'), 'won' => t('رابحة'), 'lost' => t('خاسرة'), 'skip' => t('لم نشارك')]; $url = function (array $x) { return url('prospects', ['lead' => (int)$x['lead_id']]); }; $day = function ($d) { return $d ? fmt_date((string)$d, 'd/m/Y') : ''; };
    // صفقات مسجّلة، وعملاء لهم قيمة صفقة بلا صفقة مسجّلة
    $all = "(SELECT d.id, d.lead_id, l.name lname, d.title, d.value, d.status, d.close_at FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id $tail
        UNION ALL SELECT 0, l.id, l.name, '', l.deal_value, CASE l.stage WHEN 'won' THEN 'won' WHEN 'lost' THEN 'lost' ELSE 'open' END, NULL FROM crm_leads l $tail AND l.deal_value > 0 AND l.pipeline = 'sales' AND NOT EXISTS (SELECT 1 FROM crm_deals d WHERE d.workspace_id = l.workspace_id AND d.lead_id = l.id)) x"; $a = [$wid, $id, $wid, $id];
    $sum = ['open' => [0, 0.0], 'won' => [0, 0.0], 'lost' => [0, 0.0], 'skip' => [0, 0.0]]; foreach ($q("SELECT status, COUNT(*) n, SUM(value) v FROM $all GROUP BY status", $a) as $r) if (isset($sum[$r['status']])) $sum[$r['status']] = [(int)$r['n'], (float)$r['v']]; if (!$sum['skip'][0]) unset($sum['skip']);
    $money = function ($v) use ($cur) { $v = (float)$v; return $v > 0 ? trim(rtrim(rtrim(number_format($v, 2), '0'), '.') . ' ' . $cur) : ''; }; $k = crm_act_kinds();
    return ['sum' => array_map(function ($s) use ($sum, $st, $money) { return ['s' => $s, 'l' => $st[$s], 'n' => $sum[$s][0], 'v' => $money($sum[$s][1])]; }, array_keys($sum)),
        'deals' => array_map(function ($r) use ($st, $url, $day, $money) { return ['t' => (string)$r['title'] !== '' ? (string)$r['title'] : (string)$r['lname'], 'who' => (string)$r['lname'], 'v' => $money($r['value']), 's' => (string)$r['status'], 'sl' => $st[$r['status']] ?? '', 'd' => $day($r['close_at']), 'u' => $url($r)]; }, $q("SELECT * FROM $all ORDER BY status = 'open' DESC, id DESC LIMIT 20", $a)),
        'tasks' => array_map(function ($r) use ($url, $day) { return ['t' => (string)$r['title'], 'who' => (string)$r['lname'], 'd' => $day($r['due_at']), 'late' => $r['due_at'] && strtotime((string)$r['due_at']) < time(), 'u' => $url($r)]; }, $q("SELECT k.title, k.due_at, k.lead_id, l.name lname FROM crm_tasks k JOIN crm_leads l ON l.id = k.lead_id AND l.workspace_id = k.workspace_id $tail AND k.done_at IS NULL ORDER BY k.due_at IS NULL, k.due_at, k.id LIMIT 10", [$wid, $id])),
        'acts' => array_map(function ($r) use ($url, $k) { return ['k' => (string)($k[$r['kind']][1] ?? $r['kind']), 'b' => mb_substr(crm_act_tr((string)$r['body']), 0, 200), 'who' => (string)$r['lname'], 'by' => (string)$r['uname'], 'd' => fmt_date((string)$r['created_at'], 'd/m/Y'), 'u' => $url($r)]; }, $q("SELECT a.kind, a.body, a.created_at, a.lead_id, l.name lname, u.name uname FROM crm_acts a JOIN crm_leads l ON l.id = a.lead_id AND l.workspace_id = a.workspace_id LEFT JOIN users u ON u.id = a.user_id $tail ORDER BY a.id DESC LIMIT 20", [$wid, $id]))];
}

const TG_FILL = ['domain', 'industry', 'employees', 'city', 'country', 'logo', 'linkedin', 'phone', 'about', 'owner_id'];
/** دمج $drop في $keep: ينتقل الأشخاص وما يخصهم، وتكتمل الخانات الفارغة، ويبقى النطاق القديم يدل على الباقية. يرجع عدد الأشخاص المنقولين */
function tg_merge(int $keep, int $drop): int
{
    $wid = (int)ws('id'); if ($keep === $drop) throw new CrmException(t('اختر شركة أخرى للدمج.')); $pd = db(); $pd->beginTransaction();
    try {
        $st = $pd->prepare('SELECT * FROM crm_companies WHERE workspace_id = ? AND id IN (?, ?) AND merged_into IS NULL ORDER BY id FOR UPDATE'); $st->execute([$wid, $keep, $drop]); $r = array_column($st->fetchAll(), null, 'id');
        if (count($r) !== 2 || (int)$r[$keep]['hidden']) throw new CrmException(t('تغيّرت إحدى الشركتين قبل قليل. حدّث الصفحة وحاول مرة أخرى.')); $a = $r[$keep]; $b = $r[$drop];
        $st = $pd->prepare('SELECT id, company FROM crm_leads WHERE workspace_id = ? AND company_id = ? FOR UPDATE'); $st->execute([$wid, $drop]); $ls = $st->fetchAll(); $ids = array_map('intval', array_column($ls, 'id'));
        $ren = array_values(array_map('intval', array_column(array_filter($ls, function ($l) use ($b) { return (string)$l['company'] === (string)$b['name']; }), 'id')));
        foreach (array_chunk($ren, 1000) as $c) $pd->prepare('UPDATE crm_leads SET company = ? WHERE workspace_id = ? AND id IN (' . implode(',', $c) . ')')->execute([$a['name'], $wid]);
        $pd->prepare('UPDATE crm_leads SET company_id = ? WHERE workspace_id = ? AND company_id = ?')->execute([$keep, $wid, $drop]);
        $fill = []; foreach (TG_FILL as $f) if (((string)$a[$f] === '' || $a[$f] === '0' || $a[$f] === 0) && (string)$b[$f] !== '') $fill[$f] = $b[$f];
        if ($fill) $pd->prepare('UPDATE crm_companies SET ' . implode(', ', array_map(function ($f) { return "$f = ?"; }, array_keys($fill))) . ' WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_values($fill), [$keep, $wid]));
        $pd->prepare('UPDATE crm_companies SET merged_into = ? WHERE workspace_id = ? AND merged_into = ?')->execute([$keep, $wid, $drop]);
        $pd->prepare('UPDATE crm_companies SET hidden = 1, hidden_at = NOW(), merged_into = ?, merge_undo = ? WHERE id = ? AND workspace_id = ?')->execute([$keep, json_encode(['ids' => $ids, 'ren' => $ren, 'fill' => $fill, 'name' => $a['name']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $drop, $wid]);
        $pd->commit(); return count($ids);
    } catch (Throwable $e) { if ($pd->inTransaction()) $pd->rollBack(); throw $e; }
}
/** فك الدمج: يعود من نُقل وما زال في الشركة الباقية، وتُفرَّغ الخانات التي اكتملت منها ولم يغيّرها أحد */
function tg_unmerge(int $id): int
{
    $wid = (int)ws('id'); $pd = db(); $pd->beginTransaction();
    try {
        $st = $pd->prepare('SELECT * FROM crm_companies WHERE id = ? AND workspace_id = ? FOR UPDATE'); $st->execute([$id, $wid]); $b = $st->fetch(); if (!$b || !$b['merged_into']) { $pd->rollBack(); return 0; }
        $k = (int)$b['merged_into']; $u = (array)json_decode((string)$b['merge_undo'], true); $n = 0; $in = function ($l) { return array_chunk(array_filter(array_map('intval', (array)$l)), 1000); };
        foreach ($in($u['ren'] ?? []) as $c) $pd->prepare('UPDATE crm_leads SET company = ? WHERE workspace_id = ? AND company_id = ? AND company = ? AND id IN (' . implode(',', $c) . ')')->execute([$b['name'], $wid, $k, (string)($u['name'] ?? '')]);
        foreach ($in($u['ids'] ?? []) as $c) { $q = $pd->prepare('UPDATE crm_leads SET company_id = ? WHERE workspace_id = ? AND company_id = ? AND id IN (' . implode(',', $c) . ')'); $q->execute([$id, $wid, $k]); $n += $q->rowCount(); }
        foreach ((array)($u['fill'] ?? []) as $f => $v) if (in_array($f, TG_FILL, true)) $pd->prepare("UPDATE crm_companies SET $f = NULL WHERE id = ? AND workspace_id = ? AND $f = ?")->execute([$k, $wid, $v]);
        $pd->prepare('UPDATE crm_companies SET hidden = 0, hidden_at = NULL, merged_into = NULL, merge_undo = NULL WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]); $pd->commit(); return $n;
    } catch (Throwable $e) { if ($pd->inTransaction()) $pd->rollBack(); throw $e; }
}

/** أعمدة استيراد الشركات */
function tg_import_cols(): array { return ['name' => t('اسم الشركة'), 'domain' => t('النطاق أو الموقع'), 'industry' => t('المجال'), 'employees' => t('الموظفون'), 'phone' => t('الهاتف'), 'city' => t('المدينة'), 'country' => t('الدولة'), 'linkedin' => t('لينكدإن')]; }
/** استيراد صفوف: الجديدة تُضاف، والمسجّلة تكتمل خاناتها الفارغة فقط، والمزالة تبقى مزالة. لا بحث في Apollo ولا صرف رصيد */
function tg_import(array $rows): array
{
    $wid = (int)ws('id'); $o = ['new' => 0, 'filled' => 0, 'same' => 0, 'gone' => 0, 'skip' => 0]; $digits = array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], array_map('strval', range(0, 9)));
    $mx = ['name' => 255, 'industry' => 160, 'city' => 120, 'country' => 120, 'phone' => 40, 'linkedin' => 500];
    foreach ($rows as $r) {
        if (!is_array($r)) { $o['skip']++; continue; } $r = array_map(function ($v) { return trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)); }, array_filter($r, 'is_scalar'));
        $d = tg_domain((string)($r['domain'] ?? '')); if ($d !== '' && tg_free_mail($d)) $d = ''; $v = []; foreach ($mx as $k => $m) $v[$k] = mb_substr((string)($r[$k] ?? ''), 0, $m); $name = $v['name']; unset($v['name']);
        if ($d === '' && (mb_strlen($name) < 2 || !preg_match('/[\p{L}\p{N}]{2}/u', $name))) { $o['skip']++; continue; }
        $v['industry'] = tg_ar('ind', $v['industry'], true); $v['city'] = tg_ar('city', $v['city'], true); $e = str_replace([',', '٬', ' '], '', strtr((string)($r['employees'] ?? ''), $digits)); $v['employees'] = preg_match('/^\d{1,8}$/', $e) ? $e : '';
        if ($v['phone'] !== '' && !preg_match('/^\+?[\d\s().-]{5,}$/', $v['phone'])) $v['phone'] = ''; if ($v['linkedin'] !== '' && !preg_match('~^https?://~i', $v['linkedin'])) $v['linkedin'] = 'https://' . $v['linkedin']; if (!preg_match('~^https?://([a-z]+\.)?linkedin\.com/~i', $v['linkedin'])) $v['linkedin'] = '';
        $c = $d !== '' ? tg_find($wid, 'domain = ? OR ext_id = ?', [$d, tg_ext($d)]) : null; if (!$c && $name !== '') $c = $d === '' ? tg_find($wid, 'name = ?', [$name]) : tg_find($wid, "name = ? AND (domain IS NULL OR domain = '')", [$name]);
        if (!$c) { // enriched_at قديم: الإكمال التلقائي لا يصرف رصيد Apollo على ملف كامل، وزر «إكمال البيانات» يعمل
            $q = db()->prepare("INSERT IGNORE INTO crm_companies (workspace_id, ext_id, name, domain, industry, employees, city, country, phone, linkedin, source, first_batch, last_batch, enriched_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'manual', 0, 0, NOW() - INTERVAL 1 DAY)");
            $q->execute([$wid, $d !== '' ? tg_ext($d) : 'name:' . md5(mb_strtolower($name)), $name !== '' ? $name : $d, $d ?: null, $v['industry'] ?: null, $v['employees'] !== '' ? (int)$v['employees'] : null, $v['city'] ?: null, $v['country'] ?: null, $v['phone'] ?: null, $v['linkedin'] ?: null]); $o[$q->rowCount() ? 'new' : 'same']++; continue;
        }
        if ((int)$c['hidden']) { $o['gone']++; continue; }
        if ($d !== '') $v['domain'] = $d; $set = []; $a = []; foreach ($v as $k => $x) if ($x !== '') { $set[] = $k === 'employees' ? 'employees = IF(COALESCE(employees, 0) = 0, ?, employees)' : "$k = IF($k IS NULL OR $k = '', ?, $k)"; $a[] = $x; } // أسماء الأعمدة من قائمة ثابتة
        if (!$set) { $o['same']++; continue; } $q = db()->prepare('UPDATE crm_companies SET ' . implode(', ', $set) . ' WHERE id = ? AND workspace_id = ?'); $q->execute(array_merge($a, [(int)$c['id'], $wid])); $o[$q->rowCount() ? 'filled' : 'same']++;
    }
    return $o;
}

/** أهم الأشخاص في الشركة من Apollo (من غير كشف)، 5 في الصفحة */
function tg_people(array $co, int $page = 1): array
{
    $dom = (string)($co['domain'] ?? ''); $ext = (string)$co['ext_id'];
    if (strpos($ext, 'name:') === 0 && $dom === '') return ['people' => [], 'more' => false, 'reason' => 'nodomain'];
    $body = $dom !== '' && (strpos($ext, 'dom:') === 0 || strpos($ext, 'name:') === 0) ? ['q_organization_domains_list' => [$dom]] : ['organization_ids' => [$ext]];
    $body += ['person_seniorities' => crm_seniorities(), 'page' => max(1, $page), 'per_page' => 5];
    $j = crm_api('/mixed_people/api_search', $body); $out = [];
    foreach ((array)($j['people'] ?? []) as $p) {
        if (empty($p['id'])) continue;
        $out[] = ['id' => (string)$p['id'], 'name' => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? $p['last_name_obfuscated'] ?? '')), 'title' => (string)($p['title'] ?? ''),
            'has_email' => !empty($p['has_email']), 'has_phone' => !empty($p['has_direct_phone']) && $p['has_direct_phone'] !== 'No'];
    }
    $total = (int)($j['total_entries'] ?? $j['pagination']['total_entries'] ?? 0);
    return ['people' => $out, 'more' => $total ? $page * 5 < $total : count($out) === 5];
}

/**
 * كل شيتات ملف Excel (.xlsx) بالترتيب: [['name' => اسم الشيت, 'rows' => صفوف]]. مكان كل عمود محفوظ (الخانة الفاضية بتفضل فاضية).
 * من غير مكتبات: الملف zip فيه XML. الأرقام الكبيرة (زي أرقام الموبايل) بترجع أرقام كاملة مش 9.6E+11.
 */
/** $nums = true: مفاتيح الصفوف هي أرقامها في Excel (لذكر رقم الصف في رسائل الخطأ) */
function xlsx_sheets(string $path, int $max = 5000, bool $nums = false): array
{
    $z = new ZipArchive(); if (!@filesize($path) || $z->open($path) !== true) throw new RuntimeException(t('الملف ده مش Excel (.xlsx).'));
    $shared = [];
    // حماية الذاكرة: مجموع ما سيُفك من الملف، لا كل ورقة وحدها (ملف صغير مضغوط قد يصبح جيجابايتات)
    $sum = 0; for ($zi = 0; $zi < min(2000, $z->numFiles); $zi++) { $zs = $z->statIndex($zi); if ($zs && preg_match('~^xl/.*\.(xml|rels)$~i', (string)$zs['name'])) $sum += (int)$zs['size']; }
    if ($sum > 60 * 1048576) { $z->close(); throw new RuntimeException(t('الملف كبير جدًا. قسّمه إلى ملفات أصغر.')); }
    // <si/> الفارغة تُعدّ أيضًا، وإلا انزاحت كل النصوص بعدها إلى خانات غير خاناتها
    if (($ss = $z->getFromName('xl/sharedStrings.xml')) !== false && preg_match_all('#<si\b[^>]*?(?:/>|>(.*?)</si>)#s', $ss, $m)) {
        foreach ($m[1] as $si) { preg_match_all('#<t[^>]*>(.*?)</t>#s', $si, $tt); $shared[] = html_entity_decode(implode('', $tt[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'); }
    }
    $list = []; $wb = $z->getFromName('xl/workbook.xml'); $rel = (string)$z->getFromName('xl/_rels/workbook.xml.rels');
    if ($wb !== false && preg_match_all('#<sheet ([^>]*)/?>#', $wb, $sm)) foreach ($sm[1] as $attr) {
        $nm = preg_match('/name="([^"]*)"/', $attr, $x) ? html_entity_decode($x[1], ENT_QUOTES | ENT_XML1, 'UTF-8') : 'Sheet';
        // ترتيب الخصائص في Relationship بيختلف من برنامج لبرنامج (Id قبل Target أو بعده)
        $file = null; if (preg_match('/r:id="([^"]+)"/', $attr, $x) && preg_match('#<Relationship\b[^>]*\bId="' . preg_quote($x[1], '#') . '"[^>]*>#', $rel, $re) && preg_match('/\bTarget="([^"]+)"/', $re[0], $rm)) $file = 'xl/' . ltrim(preg_replace('#^/?xl/#', '', $rm[1]), '/');
        if ($file) $list[] = [$nm, $file];
    }
    if (!$list) $list = [['Sheet1', 'xl/worksheets/sheet1.xml']];
    $col = function (string $ref): int { $n = 0; foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) $n = $n * 26 + (ord(strtoupper($ch)) - 64); return max(0, $n - 1); };
    $out = []; $total = 0;
    foreach (array_slice($list, 0, 30) as [$nm, $file]) {
        $zs = $z->statName($file); if ($zs && (int)$zs['size'] > 30 * 1048576) { $z->close(); throw new RuntimeException(t('الملف كبير جدًا. قسّمه إلى ملفات أصغر.')); } // حماية الذاكرة من ورقة مضغوطة ضخمة
        $x = $z->getFromName($file); if ($x === false) continue; $rows = [];
        preg_match_all('#<row\b([^>]*?)(?:/>|>(.*?)</row>)#s', $x, $rr, PREG_SET_ORDER); $auto = 0;
        foreach ($rr as $rm0) {
            $auto = preg_match('/\br="(\d+)"/', $rm0[1], $rnm) ? (int)$rnm[1] : $auto + 1; $row = $rm0[2] ?? ''; if ($row === '') continue;
            preg_match_all('#<c([^>]*?)(?:/>|>(.*?)</c>)#s', $row, $cells, PREG_SET_ORDER); $vals = []; $i = 0;
            foreach ($cells as $c) {
                if (preg_match('/r="([A-Z]+\d+)"/', $c[1], $ref)) $i = $col($ref[1]);
                $in = $c[2] ?? ''; $v = '';
                if (preg_match('#<v>(.*?)</v>#s', $in, $vm)) $v = $vm[1]; elseif (preg_match_all('#<t[^>]*>(.*?)</t>#s', $in, $tm)) $v = implode('', $tm[1]);
                if ($i > 16383) break; // آخر عمود في Excel؛ مرجع أبعد منه ملف مصنوع يستهلك الذاكرة
                if (strpos($c[1], 't="e"') !== false) $v = ''; // خطأ صيغة (#REF! أو #N/A) ليس قيمة
                elseif (strpos($c[1], 't="s"') !== false) $v = $shared[(int)$v] ?? '';
                else { $v = html_entity_decode($v, ENT_QUOTES | ENT_XML1, 'UTF-8'); if (is_numeric($v) && stripos($v, 'e') !== false) $v = number_format((float)$v, 0, '.', ''); elseif (preg_match('/^\d+\.0+$/', $v)) $v = preg_replace('/\.0+$/', '', $v); }
                $vals[$i] = trim((string)$v); $i++;
            }
            if (!$vals || implode('', $vals) === '') continue;
            $line = []; for ($k = 0, $n = max(array_keys($vals)); $k <= $n; $k++) $line[] = $vals[$k] ?? '';
            if ($nums) $rows[$auto] = $line; else $rows[] = $line; if (++$total >= $max) break;
        }
        if ($rows) $out[] = ['name' => $nm, 'rows' => $rows];
        if ($total >= $max) break;
    }
    $z->close();
    if (!$out) throw new RuntimeException(t('مالقيناش شيت في الملف.'));
    return $out;
}

/**
 * العملاء المستهدفين = كل حد اتعامل معانا: بعت رسالة، علّق، اتسجل في فورم أو حجز، جه من حملة أو إعلان، أو ضفناه بنفسنا (يدوي، استيراد، Apollo، جهات اتصال واتساب).
 * الفورم والحجز والاستيراد وApollo بيتسجلوا وقتها. هنا بنجمع الباقي من Zernio: المحادثات، والتعليقات، وجهات اتصال واتساب، وعملاء الإعلانات.
 * مابنعملش متابعة (next_at) للي بيتجمعوا هنا عشان المهام ماتتغرقش. بيرجع عدد الجداد.
 */
function tg_capture_all(Zernio $z, int $max = 300): int
{
    $wid = (int)ws('id'); $new = 0;
    $labels = function_exists('ai_labels') ? ai_labels($wid) : [];
    $st = db()->prepare("SELECT ext_id FROM crm_leads WHERE workspace_id = ? AND ext_id IS NOT NULL"); $st->execute([$wid]); $have = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    $spam = function ($lb) { return $lb && in_array($lb['category'] ?? '', ['spam'], true); };
    $add = function (array $d) use (&$new, &$have) { if (isset($have[$d['ext']])) return; $l = crm_from_social($d + ['owner_id' => null]); $have[$d['ext']] = 1; if ($l && empty($l['merged'])) $new++; };
    // الرسائل: كل المحادثات
    try { $conv = $z->conversations(['limit' => 100, 'profileId' => zernio_profile()])['data'] ?? []; } catch (Throwable $e) { $conv = []; }
    foreach ($conv as $c) {
        if ($new >= $max) break; $id = (string)($c['id'] ?? ''); if ($id === '' || $spam($labels[$id] ?? null)) continue;
        $pf = (string)($c['platform'] ?? ''); $m = $c['lastMessage'] ?? ''; $m = trim(is_array($m) ? (string)($m['text'] ?? $m['message'] ?? '') : (string)$m);
        $add(['source' => 'inbox', 'ext' => 'ib:' . $pf . ':' . (string)($c['participantId'] ?? $id), 'name' => (string)($c['participantName'] ?? $c['participantUsername'] ?? ''), 'text' => mb_substr($m, 0, 300),
            'where' => platform_label($pf), 'url' => url('inbox', ['c' => $id, 'a' => (string)($c['accountId'] ?? '')])]);
    }
    // التعليقات: كل اللي علّقوا على آخر 10 منشورات
    try { $posts = array_slice($z->commentedPosts(['limit' => 20, 'profileId' => zernio_profile()])['data'] ?? [], 0, 10); } catch (Throwable $e) { $posts = []; }
    foreach ($posts as $p) {
        if ($new >= $max) break;
        try { $cs = $z->comments((string)$p['id'], (string)($p['accountId'] ?? ''))['comments'] ?? []; } catch (Throwable $e) { continue; }
        $flat = []; $walk = function ($l) use (&$walk, &$flat) { foreach ($l as $c) { $flat[] = $c; $walk($c['replies'] ?? []); } }; $walk($cs);
        foreach ($flat as $c) {
            $from = $c['from'] ?? []; if (!empty($from['isOwner']) || $spam($labels['c:' . ($c['id'] ?? '')] ?? null)) continue;
            $pf = (string)($c['platform'] ?? $p['platform'] ?? ''); $nm = (string)($from['name'] ?? $from['username'] ?? ''); if ($nm === '' && empty($from['id'])) continue;
            $add(['source' => 'comments', 'ext' => 'cm:' . $pf . ':' . (string)($from['id'] ?? $from['username'] ?? $nm), 'name' => $nm, 'text' => mb_substr(trim((string)($c['message'] ?? '')), 0, 300),
                'where' => platform_label($pf), 'url' => url('comments', ['post' => (string)$p['id'], 'a' => (string)($p['accountId'] ?? '')])]);
        }
    }
    // جهات اتصال واتساب (ضفناهم بنفسنا)
    if (function_exists('wa_contacts')) {
        try { $wc = wa_contacts($z, ['limit' => 200])['contacts'] ?? []; } catch (Throwable $e) { $wc = []; }
        foreach ($wc as $c) {
            if ($new >= $max) break; $ph = (string)($c['phone'] ?? $c['phoneNumber'] ?? $c['waId'] ?? ''); if ($ph === '') continue;
            $ext = 'wa:' . preg_replace('/\D/', '', $ph); if (isset($have[$ext])) continue;
            $l = crm_lead_upsert(['source' => 'whatsapp', 'ext_id' => $ext, 'name' => (string)($c['name'] ?? $c['profileName'] ?? ''), 'phone' => $ph, 'owner_id' => null]);
            $have[$ext] = 1; if ($l && empty($l['merged'])) $new++;
        }
    }
    // عملاء الإعلانات (فورم الإعلانات)
    if (function_exists('crm_sync_ads')) { try { $r = crm_sync_ads($z, 2); $new += (int)($r['new'] ?? $r[0] ?? 0); } catch (Throwable $e) {} }
    save_setting('tg_sync_' . $wid, date('Y-m-d H:i:s') . '|' . $new);
    if ($new) log_activity('crm.capture_all', $new . ' new');
    return $new;
}

/**
 * تكميل بيانات شركة: Apollo بالدومين (المجال، الحجم، المكان، اللوجو، لينكدإن، التليفون)، ولو مفيش: من موقع الشركة نفسه
 * (الاسم، اللوجو، الوصف). بيكمّل الفاضي بس، وبيسجل إنه اتجرب عشان مايتكررش. بيرجع الشركة بعد التحديث.
 */
function tg_enrich(array $co, bool $apollo = true): array
{
    $wid = (int)ws('id'); $dom = trim((string)$co['domain']); $set = []; $v = [];
    $mx = ['industry' => 160, 'city' => 120, 'country' => 120, 'logo' => 500, 'linkedin' => 500, 'phone' => 40, 'about' => 500];
    $fill = function (string $col, $val) use ($co, &$set, &$v, $mx) { if (is_string($val) && isset($mx[$col])) $val = mb_substr($val, 0, $mx[$col]); if ($val === null || $val === '' || (isset($co[$col]) && $co[$col] !== null && $co[$col] !== '')) return; $set[$col] = $col === 'employees' ? 'employees = IF(COALESCE(employees, 0) = 0, ?, employees)' : "$col = IF($col IS NULL OR $col = '', ?, $col)"; $v[] = $val; }; // ما كتبه المستخدم أثناء الفحص يبقى
    if ($apollo && $dom !== '' && function_exists('crm_has_key') && crm_has_key()) {
        try { $o = (array)(crm_api('/organizations/enrich', ['domain' => $dom], null, 'GET')['organization'] ?? []); } catch (Throwable $e) { error_log('tg_enrich: ' . $e->getMessage()); $o = []; }
        if ($o) {
            if (($co['name'] === $dom || $co['name'] === '' ) && !empty($o['name'])) { $set['name'] = "name = IF(name = '' OR name = domain, ?, name)"; $v[] = mb_substr((string)$o['name'], 0, 255); }
            $fill('industry', $o['industry'] ?? null); $fill('employees', isset($o['estimated_num_employees']) ? (int)$o['estimated_num_employees'] : null);
            $fill('city', $o['city'] ?? null); $fill('country', $o['country'] ?? null); $fill('logo', $o['logo_url'] ?? null); $fill('linkedin', $o['linkedin_url'] ?? null);
            $fill('phone', crm_org_phone($o)); $fill('about', mb_substr(trim((string)($o['short_description'] ?? '')), 0, 500));
            $dq = db()->prepare('SELECT 1 FROM crm_companies WHERE workspace_id = ? AND ext_id = ? AND id <> ?'); if (!empty($o['id'])) $dq->execute([$wid, mb_substr((string)$o['id'], 0, 64), (int)$co['id']]); // المعرّف مستخدم لشركة أخرى: الحفظ كان يفشل كله
            if (!empty($o['id']) && strpos((string)$co['ext_id'], 'dom:') === 0 && !$dq->fetchColumn()) { $set[] = 'ext_id = ?'; $v[] = mb_substr((string)$o['id'], 0, 64); }
        }
    }
    if ($dom !== '' && (empty($co['logo']) || empty($co['about'])) && !isset($set['logo']) && function_exists('safe_fetch')) {
        $r = safe_fetch('https://' . $dom, ['max' => 300000, 'accept' => '~html~i', 'timeout' => 8]);
        if (!empty($r['body'])) { $h = (string)$r['body'];
            $meta = function ($n) use ($h) { return preg_match('~<meta[^>]+(?:property|name)=["\']' . preg_quote($n, '~') . '["\'][^>]*content=["\']([^"\']+)~i', $h, $m) || preg_match('~<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']' . preg_quote($n, '~') . '["\']~i', $h, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) : ''; };
            $img = $meta('og:image'); if ($img === '' && preg_match('~<link[^>]+rel=["\'](?:apple-touch-icon|icon)["\'][^>]*href=["\']([^"\']+)~i', $h, $m)) $img = $m[1];
            if ($img !== '' && !preg_match('~^https?://~i', $img)) $img = 'https://' . $dom . '/' . ltrim($img, '/');
            if ($img !== '' && preg_match('~^https://~i', $img)) $fill('logo', mb_substr($img, 0, 500));
            $fill('about', mb_substr($meta('og:description') ?: $meta('description'), 0, 500));
            $sn = $meta('og:site_name'); if ($sn !== '' && $co['name'] === $dom) { $set['name'] = "name = IF(name = '' OR name = domain, ?, name)"; $v[] = mb_substr($sn, 0, 255); }
        }
    }
    $set[] = 'enriched_at = NOW()'; $v[] = (int)$co['id']; $v[] = $wid;
    db()->prepare('UPDATE crm_companies SET ' . implode(', ', $set) . ' WHERE id = ? AND workspace_id = ?')->execute($v);
    $st = db()->prepare('SELECT * FROM crm_companies WHERE id = ? AND workspace_id = ?'); $st->execute([(int)$co['id'], $wid]); return $st->fetch() ?: $co;
}

/** تكميل تلقائي للشركات اللي ليها دومين ومالهاش بيانات ومااتجربتش قبل كده. بيرجع عدد اللي اتكمّلت */
function tg_enrich_due(int $max = 8): int
{
    $st = db()->prepare("SELECT * FROM crm_companies WHERE workspace_id = ? AND hidden = 0 AND domain IS NOT NULL AND domain <> '' AND enriched_at IS NULL AND (industry IS NULL OR logo IS NULL) ORDER BY id DESC LIMIT " . max(1, $max));
    $st->execute([(int)ws('id')]); $n = 0;
    foreach ($st->fetchAll() as $co) { try { $after = tg_enrich($co); if ($after['industry'] !== $co['industry'] || $after['logo'] !== $co['logo'] || $after['name'] !== $co['name']) $n++; } catch (Throwable $e) {} }
    return $n;
}

/** حالات الشركة المستهدفة حسب مراحل أشخاصها: [الاسم، لون]. المراحل المخصصة تُحسب اهتمامًا */
function tg_statuses(): array
{
    return ['won' => [t('عميل'), 'bg-lime-100 text-lime-800'], 'warm' => [t('مهتمة'), 'bg-amber-50 text-amber-800'], 'talk' => [t('تم التواصل'), 'bg-brand-50 text-brand-700'], 'new' => [t('جديدة'), 'bg-ink-100 text-ink-600'], 'lost' => [t('غير مناسبة'), 'bg-ink-100 text-ink-500']];
}
function tg_status(array $r): string
{
    if ((int)$r['won_n']) return 'won'; if ((int)$r['warm_n']) return 'warm'; if ((int)$r['talk_n']) return 'talk';
    return (int)$r['sale_n'] && (int)$r['lost_n'] === (int)$r['sale_n'] ? 'lost' : 'new';
}
