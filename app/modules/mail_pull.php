<?php
/** الربط بالسحب: يجمع في الخلفية أشخاص شركات الموردين أو المستهدفة من عناوين الرسائل، ولا يضيف أحدًا قبل المراجعة.
 *  يُحفظ الاسم والبريد وعدد الرسائل، والمسمى والهاتف من التوقيع. لا يُحفظ عنوان رسالة ولا نصها */
const MPL_KEEP = 30;   // يومًا تبقى المراجعة
const MPL_TOP = 500;   // رسالة في كل طلب
const MPL_SIG = 5000;  // أكثر عدد توقيعات تُقرأ في السحبة

function mpl_on(int $wid): bool { return setting('mail_pull_' . $wid, '0') === '1'; }
/** القائمتان اللتان يحق للعضو السحب إليهما: v الموردون والموزعون، t الشركات المستهدفة */
function mpl_kinds(): array
{
    if (!mpl_on((int)ws('id')) || !can('mail.pull') || !ms_crm()) return []; $o = ['t']; if (can('vendors.view') && can('vendors.edit') && setting('vendors_db_v8', '') === '1') $o[] = 'v'; return $o;
}
function mpl_db(): void
{
    if (setting('mail_pull_db', '') === '1') return; if (!ai_lock('mpl_db', 0, 10)) throw new RuntimeException(t('تعذّر الحفظ. حاول مرة أخرى.'));
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS mail_pulls (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, box_id INT NOT NULL, box VARCHAR(190) NOT NULL, kind CHAR(1) NOT NULL, shared TINYINT(1) NOT NULL DEFAULT 0, status VARCHAR(6) NOT NULL DEFAULT 'run', phase TINYINT NOT NULL DEFAULT 0, since INT UNSIGNED NOT NULL, cur VARCHAR(40) NOT NULL DEFAULT '', edge TEXT NULL, skipf TEXT NULL, seen INT UNSIGNED NOT NULL DEFAULT 0, had INT UNSIGNED NOT NULL DEFAULT 0, sig INT UNSIGNED NOT NULL DEFAULT 0, fails TINYINT UNSIGNED NOT NULL DEFAULT 0, err VARCHAR(300) NOT NULL DEFAULT '', beat INT UNSIGNED NOT NULL DEFAULT 0, made INT UNSIGNED NOT NULL, done_at INT UNSIGNED NOT NULL DEFAULT 0, KEY ws (workspace_id, status), KEY made (made)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS mail_pull_rows (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, pull_id INT UNSIGNED NOT NULL, email VARCHAR(190) NOT NULL, name VARCHAR(160) NOT NULL DEFAULT '', title VARCHAR(160) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', co_id INT UNSIGNED NOT NULL, co VARCHAR(190) NOT NULL DEFAULT '', n_in INT UNSIGNED NOT NULL DEFAULT 0, n_out INT UNSIGNED NOT NULL DEFAULT 0, n_cc INT UNSIGNED NOT NULL DEFAULT 0, last INT UNSIGNED NOT NULL DEFAULT 0, mid VARCHAR(400) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '', sug TINYINT(1) NOT NULL DEFAULT 0, dup VARCHAR(16) NOT NULL DEFAULT '', st TINYINT NOT NULL DEFAULT 0, UNIQUE KEY one (pull_id, email), KEY co (pull_id, st, co_id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        save_setting('mail_pull_db', '1');
    } finally { ai_unlock('mpl_db', 0); }
}

/** عنوان لا يخص شخصًا يُراسَل: ردود آلية ونشرات وارتداد */
function mpl_robot(string $e): bool
{
    $l = (string)strstr($e, '@', true); return (bool)preg_match('/(^|[._+-])(no|not?|do[._-]?not|dont)[._-]?reply|^(mailer-daemon|postmaster|bounces?|notifications?|notify|alerts?|newsletters?|news|updates?|unsubscribe|noti|automated|system|daemon|root|webmaster)([._+-]|\d*$)|bounce|unsubscribe/i', $l) || strlen($l) > 60 || preg_match('/^[a-f0-9-]{24,}$/i', $l);
}
/** عنوان قسم لا شخص */
function mpl_team(string $e): bool { return (bool)preg_match('/^(info|sales|support|contact|admin|office|hello|marketing|accounts?|accounting|finance|billing|invoices?|orders?|purchas\w*|procurement|hr|careers|jobs|help|helpdesk|service|services|customer\w*|enquir\w*|inquir\w*|events?|webinars?|training|partners?|quotes?|quotations?|rfq|tenders?|team|mail|email|register|registration)([._-]\w+)?\d*@/i', $e); }
function mpl_name(string $n, string $e): string
{
    $n = trim((string)preg_replace('/\s+/u', ' ', trim(mb_scrub($n, 'UTF-8'), " \t'\"“”<>"))); if ($n !== '' && strpos($n, '@') === false) return mb_substr($n, 0, 160);
    $l = (string)strstr($e, '@', true); return preg_match('/^[a-z]{2,}([._][a-z]+)+$/i', $l) ? mb_convert_case(strtr($l, '._', '  '), MB_CASE_TITLE) : '';
}
/** الشركة صاحبة العنوان في القائمة المختارة: [رقمها، اسمها] */
function mpl_co(string $k, string $e): ?array
{
    static $c = []; $wid = (int)ws('id');
    if ($k === 'v') { $v = ms_vendor($e); return $v ? [(int)$v['id'], (string)$v['name']] : null; }
    if (!isset($c[$wid])) { $c[$wid] = []; $q = db()->prepare("SELECT id, name, domain FROM crm_companies WHERE workspace_id = ? AND hidden = 0 AND domain <> '' ORDER BY id"); $q->execute([$wid]); foreach ($q->fetchAll() as $x) { $d = preg_replace('/^www\./', '', mb_strtolower((string)$x['domain'])); if (!preg_match(MS_FREE, $d) && !tg_free_mail($d)) $c[$wid] += [$d => [(int)$x['id'], (string)$x['name']]]; } }
    foreach (ms_doms($e) as $d) if (isset($c[$wid][$d])) return $c[$wid][$d]; return null;
}

/** ما يراه العضو: سحبه هو، وسحب البريد المشترك، وما أشركه صاحبه */
function mpl_sees(array $r, array $kinds): bool
{
    return (int)$r['workspace_id'] === (int)ws('id') && in_array($r['kind'], $kinds, true) && $r['status'] !== 'old' && ((int)$r['user_id'] === (int)(current_user()['id'] ?? 0) || (int)$r['shared'] === 1 || (int)$r['box_id'] < 0);
}
function mpl_get(int $id): array
{
    $k = mpl_kinds(); if (!$k) throw new RuntimeException(t('الربط بالسحب غير متاح لك.')); mpl_db(); $q = db()->prepare('SELECT * FROM mail_pulls WHERE id = ?'); $q->execute([$id]); $r = $q->fetch();
    if (!$r || !mpl_sees($r, $k)) throw new RuntimeException(t('لم نجد هذه المراجعة. ربما حُذفت.')); return $r;
}
function mpl_pct(array $r): int
{
    if ($r['status'] === 'done') return 100; if ((int)$r['phase'] === 1) return 92; if ((int)$r['phase'] < 1 && $r['cur'] === '') return 2;
    $a = (int)$r['since']; $t = (int)strtotime((string)$r['cur']); return max(2, min(90, (int)round(90 * ((int)$r['made'] - $t) / max(1, (int)$r['made'] - $a))));
}
function mpl_list(): array
{
    $k = mpl_kinds(); if (!$k) throw new RuntimeException(t('الربط بالسحب غير متاح لك.')); mpl_db(); $me = (int)(current_user()['id'] ?? 0);
    $q = db()->prepare("SELECT p.*, u.name un, (SELECT COUNT(*) FROM mail_pull_rows r WHERE r.pull_id = p.id AND r.st = 0) nw, (SELECT COUNT(*) FROM mail_pull_rows r WHERE r.pull_id = p.id AND r.st = 1) ad FROM mail_pulls p LEFT JOIN users u ON u.id = p.user_id WHERE p.workspace_id = ? AND p.status <> 'old' AND (p.user_id = ? OR p.shared = 1 OR p.box_id < 0) ORDER BY p.id DESC LIMIT 40"); $q->execute([(int)ws('id'), $me]); $o = [];
    foreach ($q->fetchAll() as $r) if (in_array($r['kind'], $k, true)) $o[] = ['id' => (int)$r['id'], 'k' => $r['kind'], 'b' => (string)$r['box'], 'by' => (string)$r['un'], 'me' => (int)$r['user_id'] === $me ? 1 : 0, 'sh' => (int)$r['box_id'] < 0 || (int)$r['shared'] ? 1 : 0, 's' => $r['status'], 'p' => mpl_pct($r), 'ph' => (int)$r['phase'], 'seen' => (int)$r['seen'], 'n' => (int)$r['nw'], 'ad' => (int)$r['ad'], 'had' => (int)$r['had'], 'e' => (string)$r['err'], 'at' => fmt_date(gmdate('Y-m-d H:i:s', (int)$r['made']), 'd/m/Y h:i A'), 'idle' => time() - (int)$r['beat'] > 20 ? 1 : 0];
    return $o;
}
/** ما يلزم زر الشريط عند فتح الصفحة: سحب جارٍ، وعدد من ينتظر المراجعة */
function mpl_badge(): ?array
{
    $k = mpl_kinds(); if (!$k) return null; $o = ['k' => $k, 'n' => 0, 'run' => 0]; if (setting('mail_pull_db', '') !== '1') return $o;
    foreach (mpl_list() as $r) { $o['n'] += $r['s'] === 'done' ? $r['n'] : 0; if ($r['s'] === 'run' && $r['me']) $o['run'] = 1; } return $o;
}

/** يبدأ سحبًا. الجاري للبريد والقائمة أنفسهما لا يتكرر */
function mpl_start(int $uid, array $bx, array $p): int
{
    $k = in_str($p, 'kind', 1); if (!in_array($k, mpl_kinds(), true)) throw new RuntimeException(t('ليست لديك صلاحية الإضافة إلى هذه القائمة.')); mpl_db(); $wid = (int)ws('id'); $per = in_str($p, 'per', 4);
    if ($k === 'v' ? !ms_vendors($wid)['d'] : !mpl_co_any($wid)) throw new RuntimeException($k === 'v' ? t('لا يوجد مورد مسجّل له موقع أو بريد. أضف موقع الشركة أولًا لنعرف نطاقها.') : t('لا توجد شركة مستهدفة لها موقع. أضف موقع الشركة أولًا لنعرف نطاقها.'));
    if (!ai_lock('mpl_start', $wid, 5)) throw new RuntimeException(t('تعذّر الحفظ. حاول مرة أخرى.'));
    try {
        $q = db()->prepare("SELECT id, status, made FROM mail_pulls WHERE workspace_id = ? AND box_id = ? AND box = ? AND kind = ? AND status IN ('run', 'done') AND (box_id < 0 OR user_id = ?) ORDER BY id DESC"); $q->execute([$wid, $bx['id'], $bx['em'], $k, $uid]); $l = $q->fetchAll(); foreach ($l as $r) if ($r['status'] === 'run') return (int)$r['id'];
        $since = $per === 'new' && $l ? (int)$l[0]['made'] - 60 : time() - 86400 * (['3' => 92, '36' => 1096][$per] ?? 366);
        db()->prepare('INSERT INTO mail_pulls (workspace_id, user_id, box_id, box, kind, shared, since, made) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$wid, $uid, $bx['id'], $bx['em'], $k, !$bx['sh'] && in_str($p, 'shared', 1) === '1' ? 1 : 0, $since, time()]); $id = (int)db()->lastInsertId();
    } finally { ai_unlock('mpl_start', $wid); }
    log_activity('mail.pull', '#' . $id . ' · ' . $bx['em']); return $id;
}
function mpl_co_any(int $wid): bool { $q = db()->prepare("SELECT 1 FROM crm_companies WHERE workspace_id = ? AND hidden = 0 AND domain <> '' LIMIT 1"); $q->execute([$wid]); return (bool)$q->fetchColumn(); }

/** يعمل من حيث توقف، حتى $secs ثانية. عاملان لا يعملان على السحب نفسه */
function mpl_run(int $id, int $secs): void
{
    if (!ai_lock('mpl', $id)) return; $t0 = time(); $up = db()->prepare('UPDATE mail_pulls SET status = ?, phase = ?, cur = ?, edge = ?, skipf = ?, seen = ?, sig = ?, fails = 0, err = ?, beat = ? WHERE id = ? AND status = ?');
    try {
        $q = db()->prepare("SELECT * FROM mail_pulls WHERE id = ? AND status = 'run'"); $q->execute([$id]); if (!($r = $q->fetch())) return; $bi = (int)$r['box_id']; $em = (string)$r['box']; $bx = ['id' => $bi, 'em' => $em];
        $save = function () use (&$r, $up, $id): bool { $up->execute([$r['status'], $r['phase'], $r['cur'], $r['edge'], $r['skipf'], $r['seen'], $r['sig'], '', time(), $id, 'run']); return $up->rowCount() > 0; };
        while ($r['status'] === 'run' && time() - $t0 < $secs) {
            if ((int)$r['phase'] === 0) {
                if ($r['skipf'] === null) { $ids = []; $root = uc_ms_root(uc_mail_get($bi, $em)); foreach (mn_batch($bx, ['a' => $root . '/mailFolders/junkemail?$select=id', 'b' => $root . '/mailFolders/deleteditems?$select=id']) as $x) if (!empty($x['id'])) $ids[] = (string)$x['id']; $r['skipf'] = json_encode($ids); }
                if (!mpl_page($r, $save)) return;
            } elseif (!mpl_sigs($r, $bx, $save)) return;
        }
    } catch (Throwable $e) {
        // انقطاع عابر: نعيد من الموضع نفسه. وانتهاء الربط لا تنفع معه الإعادة
        $m = $e instanceof RuntimeException && !($e instanceof PDOException) ? uc_ms_say($e) : ''; $end = $m !== '' && preg_match('/^' . implode('|^', array_map(function ($s) { return preg_quote(mb_substr($s, 0, 24), '/'); }, [t('انتهى ربط بريدك مع Microsoft. أعد ربطه من «حسابي».'), t('انتهى ربط هذا البريد المشترك مع Microsoft. اطلب من مسؤول الشركة إعادة إضافته من «التكاملات».'), t('لم يعد هذا البريد مشتركًا في شركتك.'), t('اربط إيميلك من «حسابي» أولًا.')])) . '/u', $m);
        if ($m === '') error_log('mail_pull: ' . $e->getMessage()); if ($m === '') $m = t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.');
        db()->prepare("UPDATE mail_pulls SET fails = fails + 1, status = IF(? OR fails >= 5, 'err', status), err = ?, beat = ? WHERE id = ? AND status = 'run'")->execute([$end ? 1 : 0, mb_substr($m, 0, 300), time(), $id]);
    } finally { ai_unlock('mpl', $id); }
}
/** صفحة واحدة: عناوين الرسائل فقط، الأحدث أولًا */
function mpl_page(array &$r, callable $save): bool
{
    $bi = (int)$r['box_id']; $em = (string)$r['box']; $f = 'receivedDateTime ge ' . gmdate('Y-m-d\TH:i:s\Z', (int)$r['since']) . ($r['cur'] !== '' ? ' and receivedDateTime le ' . $r['cur'] : '');
    $top = (int)$r['fails'] ? 100 : MPL_TOP; $j = mi_get($bi, $em, uc_ms_root(uc_mail_get($bi, $em)) . '/messages?$top=' . $top . '&$select=id,from,toRecipients,ccRecipients,bccRecipients,receivedDateTime,isDraft,parentFolderId&$orderby=receivedDateTime%20desc&$filter=' . rawurlencode($f));
    return mpl_take($r, (array)($j['value'] ?? []), $top, $save);
}
/** يجمع عناوين صفحة رسائل ويحفظ الموضع معها في معاملة واحدة، فلا يُعد أحد مرتين عند الاستكمال */
function mpl_take(array &$r, array $l, int $top, callable $save): bool
{
    static $memo = []; $em = (string)$r['box']; $k = (string)$r['kind']; $edge = array_flip((array)json_decode((string)$r['edge'], true)); $bad = array_flip((array)json_decode((string)$r['skipf'], true)); $A = []; $n = 0; $lt = (string)$r['cur'];
    foreach ($l as $x) {
        $id = (string)($x['id'] ?? ''); $lt = (string)($x['receivedDateTime'] ?? $lt); if ($id === '' || isset($edge[$id])) continue; $n++; if (!empty($x['isDraft']) || isset($bad[(string)($x['parentFolderId'] ?? '')])) continue;
        $ts = (int)strtotime($lt); $fr = mb_strtolower(mi_who((array)($x['from'] ?? []))['e']); $mine = $fr === '' || strcasecmp($fr, $em) === 0; $got = [];
        foreach (['n_in' => [$x['from'] ?? []], 'n_out' => $x['toRecipients'] ?? [], 'n_cc' => array_merge((array)($x['ccRecipients'] ?? []), (array)($x['bccRecipients'] ?? []))] as $w => $who) foreach (array_slice((array)$who, 0, 200) as $a) {
            $p = mi_who((array)$a); $e = mb_strtolower(trim($p['e'])); if ($e === '' || isset($got[$e]) || strlen($e) > 190) continue; $mk = $r['id'] . '|' . $e;
            if (!array_key_exists($mk, $memo)) $memo[$mk] = filter_var($e, FILTER_VALIDATE_EMAIL) && !mpl_robot($e) && !mpt_mine($e, $em) ? mpl_co($k, $e) : null; if (!($co = $memo[$mk])) continue; $got[$e] = 1;
            $w2 = $w === 'n_out' && !$mine ? 'n_cc' : $w; // مستلم في رسالة كتبها غيرك يُعد في نسخة
            if (!isset($A[$e])) $A[$e] = ['name' => '', 'co' => $co, 'n_in' => 0, 'n_out' => 0, 'n_cc' => 0, 'last' => $ts, 'mid' => '']; $A[$e][$w2]++; $A[$e]['last'] = max($A[$e]['last'], $ts); if ($A[$e]['name'] === '' && strcasecmp($p['n'], $p['e']) !== 0) $A[$e]['name'] = mpl_name($p['n'], $e); if ($w === 'n_in' && $A[$e]['mid'] === '' && strlen($id) < 400) $A[$e]['mid'] = $id;
        }
    }
    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach (array_chunk($A, 100, true) as $c) {
            $v = []; foreach ($c as $e => $x) array_push($v, (int)$r['id'], $e, $x['name'], $x['co'][0], mb_substr($x['co'][1], 0, 190), $x['n_in'], $x['n_out'], $x['n_cc'], $x['last'], $x['mid']);
            $pdo->prepare('INSERT INTO mail_pull_rows (pull_id, email, name, co_id, co, n_in, n_out, n_cc, last, mid) VALUES ' . implode(',', array_fill(0, count($c), '(?,?,?,?,?,?,?,?,?,?)')) . " ON DUPLICATE KEY UPDATE name = IF(name = '', VALUES(name), name), n_in = n_in + VALUES(n_in), n_out = n_out + VALUES(n_out), n_cc = n_cc + VALUES(n_cc), last = GREATEST(last, VALUES(last)), mid = IF(mid = '', VALUES(mid), mid)")->execute($v);
        }
        $r['seen'] = (int)$r['seen'] + $n; $r['fails'] = 0;
        if (count($l) < $top || !$n) { $r['phase'] = 1; $r['edge'] = null; mpl_mark($r); } else { $r['cur'] = $lt; $r['edge'] = json_encode(array_values(array_column(array_filter($l, function ($x) use ($lt) { return ($x['receivedDateTime'] ?? '') === $lt; }), 'id'))); }
        $ok = $save(); if ($ok) $pdo->commit(); else $pdo->rollBack(); return $ok; // أُوقف أثناء العمل
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
/** المسجّلون: بالبريد (مع الإضافي)، وبالاسم داخل الشركة، وبالهاتف. القيمة مرجع لا اسم، فالاسم يُعرض بصلاحية من يفتح المراجعة.
 *  رقم يحمله أكثر من شخص هو رقم الشركة، فلا يدل على تكرار */
function mpl_known(string $k, int $wid, int $id): array
{
    $o = ['e' => [], 'n' => [], 'p' => [], 'c' => $k === 'v']; $add = function (int $co, string $ref, string $nm, array $es, array $ps) use (&$o) { $c = $o['c'] ? $co . '|' : ''; foreach ($es as $x) if (($x = mb_strtolower(trim((string)$x))) !== '') $o['e'][$c . $x] = 1; if ($co && ($z = mpl_same($nm)) !== '') $o['n'][$co . '|' . $z] = $ref; foreach ($ps as $x) if (($d = mpl_tel((string)$x)) !== '') $o['p'][$c . $d] = isset($o['p'][$c . $d]) && $o['p'][$c . $d] !== $ref ? '' : $ref; };
    if ($k === 'v') { $q = db()->prepare('SELECT id, vendor_id, name, email, phone FROM vendor_contacts WHERE workspace_id = ? AND vendor_id IN (SELECT co_id FROM mail_pull_rows WHERE pull_id = ?)'); $q->execute([$wid, $id]); while ($x = $q->fetch()) $add((int)$x['vendor_id'], 'c' . $x['id'], (string)$x['name'], [$x['email']], [$x['phone']]); return $o; }
    $q = db()->prepare('SELECT id, company_id, name, email, phone, emails, phones FROM crm_leads WHERE workspace_id = ?'); $q->execute([$wid]); $L = function ($x) { return (array)(json_decode((string)$x, true) ?: []); };
    while ($x = $q->fetch()) { $e = mb_strtolower((string)$x['email']); $co = (int)$x['company_id'] ?: (int)((filter_var($e, FILTER_VALIDATE_EMAIL) ? mpl_co('t', $e) : null)[0] ?? 0); $add($co, 'l' . $x['id'], (string)$x['name'], array_merge([$e], $L($x['emails'])), array_unique(array_merge([$x['phone']], $L($x['phones'])))); }
    return $o;
}
function mpl_tel(string $p): string { $d = substr((string)preg_replace('/\D/', '', $p), -9); return strlen($d) === 9 ? $d : ''; }
/** اسم المكرر كما يحق لمن يفتح المراجعة أن يراه */
function mpl_who(string $ref): string
{
    $i = (int)substr($ref, 1); $wid = (int)ws('id'); if ($ref === '') return ''; if ($ref[0] === 'l') { $l = crm_lead($i); if (!$l) return ''; if (!crm_can_edit($l)) return t('عميل لدى زميل'); return $l['name'] . ($l['email'] ? ' (' . $l['email'] . ')' : ''); }
    $q = db()->prepare($ref[0] === 'c' ? 'SELECT name, email FROM vendor_contacts WHERE id = ? AND workspace_id = ?' : 'SELECT r.name, r.email FROM mail_pull_rows r JOIN mail_pulls p ON p.id = r.pull_id WHERE r.id = ? AND p.workspace_id = ?'); $q->execute([$i, $wid]); $x = $q->fetch(); return $x ? $x['name'] . ($x['email'] ? ' (' . $x['email'] . ')' : '') : '';
}
/** الاسم للمقارنة: بلا تشكيل ولا ألقاب ولا ترتيب. الاسم المفرد لا يكفي */
function mpl_same(string $n): string
{
    $n = mb_strtolower((string)preg_replace(['/[\x{064B}-\x{0652}\x{0640}]/u', '/\([^)]*\)/u', '/\b(mr|mrs|ms|dr|eng|prof)\b\.?|(^|\s)(م|د|أ|المهندس|الدكتور|الأستاذ)[.\/]\s*/iu'], ['', ' ', ' '], $n)); $n = strtr($n, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']); $w = preg_split('/[^\p{L}\p{N}]+/u', $n, -1, PREG_SPLIT_NO_EMPTY) ?: []; if (count($w) < 2) return ''; sort($w); return implode(' ', $w);
}
/** بعد قراءة التوقيعات: من يشبه مسجّلًا أو غيره في المراجعة نفسها يُعلَّم ولا يُحدَّد. الأكثر مراسلة هو الأصل */
function mpl_dups(array $r): void
{
    $id = (int)$r['id']; $K = mpl_known((string)$r['kind'], (int)$r['workspace_id'], $id); $u = db()->prepare('UPDATE mail_pull_rows SET dup = ?, sug = 0 WHERE id = ?'); $s = []; $q = db()->prepare('SELECT id, email, name, phone, co_id FROM mail_pull_rows WHERE pull_id = ? AND st = 0 ORDER BY sug DESC, n_out DESC, n_in DESC, id'); $q->execute([$id]);
    $l = $q->fetchAll(); $tel = array_count_values(array_filter(array_map(function ($x) { return mpl_tel((string)$x['phone']); }, $l)));
    foreach ($l as $x) { $c = $x['co_id'] . '|'; $n = mpl_same((string)$x['name']); $d = mpl_tel((string)$x['phone']); $h = $n !== '' ? $K['n'][$c . $n] ?? '' : ''; if ($h === '' && $d !== '' && $tel[$d] === 1) $h = $K['p'][($K['c'] ? $c : '') . $d] ?? ''; if ($h === '' && $n !== '') { if (isset($s[$c . $n])) $h = $s[$c . $n]; else $s[$c . $n] = 'r' . $x['id']; } if ($h !== '') $u->execute([$h, (int)$x['id']]); }
}
/** المسجّل من قبل، ومن طُلب ألا يُقترح، لا يدخلان المراجعة. والمقترح من راسلته أو راسلك أكثر من مرة */
function mpl_mark(array $r): void
{
    $id = (int)$r['id']; $wid = (int)$r['workspace_id']; $pdo = db();
    $K = mpl_known((string)$r['kind'], $wid, $id); $l = []; $q = $pdo->prepare('SELECT id, email, co_id FROM mail_pull_rows WHERE pull_id = ? AND st = 0'); $q->execute([$id]); foreach ($q->fetchAll() as $x) if (isset($K['e'][$K['c'] ? $x['co_id'] . '|' . $x['email'] : $x['email']])) $l[] = (int)$x['id'];
    foreach (array_chunk($l, 1000) as $c) $pdo->exec('UPDATE mail_pull_rows SET st = 3 WHERE id IN (' . implode(',', $c) . ')');
    $q = $pdo->prepare('SELECT COUNT(*) FROM mail_pull_rows WHERE pull_id = ? AND st = 3'); $q->execute([$id]); $pdo->prepare('UPDATE mail_pulls SET had = ? WHERE id = ?')->execute([(int)$q->fetchColumn(), $id]);
    // من استُبعد، أو ينتظر في مراجعة سابقة للبريد نفسه، لا يتكرر هنا
    $q = $pdo->prepare("SELECT DISTINCT r.email FROM mail_pull_rows r JOIN mail_pulls p ON p.id = r.pull_id WHERE p.workspace_id = ? AND p.kind = ? AND p.id <> ? AND r.st = 2 AND (p.user_id = ? OR p.box_id < 0 OR p.shared = 1)"); $q->execute([$wid, $r['kind'], $id, (int)$r['user_id']]);
    foreach (array_chunk($q->fetchAll(PDO::FETCH_COLUMN), 300) as $c) $pdo->prepare('DELETE FROM mail_pull_rows WHERE pull_id = ? AND st = 0 AND email IN (' . implode(',', array_fill(0, count($c), '?')) . ')')->execute(array_merge([$id], $c));
    $pdo->prepare('DELETE FROM mail_pull_rows WHERE pull_id = ? AND st = 3')->execute([$id]);
    $q = $pdo->prepare('SELECT id, email, name, n_in, n_out FROM mail_pull_rows WHERE pull_id = ? AND st = 0'); $q->execute([$id]); $s = []; $u = $pdo->prepare('UPDATE mail_pull_rows SET name = ? WHERE id = ?');
    foreach ($q->fetchAll() as $x) { if ($x['name'] === '' && ($n = mpl_name('', $x['email'])) !== '') $u->execute([$n, $x['id']]); if (!mpl_team($x['email']) && ((int)$x['n_out'] > 0 || (int)$x['n_in'] > 1)) $s[] = (int)$x['id']; }
    foreach (array_chunk($s, 1000) as $c) $pdo->exec('UPDATE mail_pull_rows SET sug = 1 WHERE id IN (' . implode(',', $c) . ')');
}
/** المسمى والهاتف من توقيع آخر رسالة للشخص، بقواعد ثابتة. uniqueBody هو ما كتبه هو دون الرسائل المقتبسة */
function mpl_sigs(array &$r, array $bx, callable $save): bool
{
    $q = db()->prepare("SELECT id, email, name, mid FROM mail_pull_rows WHERE pull_id = ? AND st = 0 AND mid <> '' ORDER BY sug DESC, n_out DESC, n_in DESC LIMIT 15"); $q->execute([(int)$r['id']]); $l = $q->fetchAll();
    if (!$l || (int)$r['sig'] >= MPL_SIG) { db()->prepare("UPDATE mail_pull_rows SET mid = '' WHERE pull_id = ? AND mid <> ''")->execute([(int)$r['id']]); mpl_dups($r); $r['phase'] = 2; $r['status'] = 'done'; if (!$save()) return false; $q = db()->prepare('SELECT COUNT(*) FROM mail_pull_rows WHERE pull_id = ? AND st = 0'); $q->execute([(int)$r['id']]); $n = (int)$q->fetchColumn(); db()->prepare('UPDATE mail_pulls SET done_at = ? WHERE id = ?')->execute([time(), (int)$r['id']]); if ($n) notif_add((int)$r['workspace_id'], (int)$r['user_id'], null, 'mail', ['اكتمل الربط بالسحب. أشخاص ينتظرون مراجعتك: %s', $n]); return true; }
    $p = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $rq = []; foreach ($l as $x) $rq[(string)$x['id']] = $p . '/messages/' . rawurlencode((string)$x['mid']) . '?$select=uniqueBody'; $b = mn_batch($bx, $rq); $u = db()->prepare("UPDATE mail_pull_rows SET mid = '', title = ?, phone = ? WHERE id = ?");
    foreach ($l as $x) { $t = (string)($b[(string)$x['id']]['uniqueBody']['content'] ?? ''); if ($t !== '' && strtolower((string)($b[(string)$x['id']]['uniqueBody']['contentType'] ?? '')) === 'html') $t = vi_html_text(substr($t, 0, 600000)); $s = $t !== '' ? ms_sig((string)$x['name'], (string)$x['email'], mb_scrub($t, 'UTF-8')) : ['title' => '', 'phone' => '']; $u->execute([mb_substr($s['title'], 0, 160), strlen((string)preg_replace('/\D/', '', $s['phone'])) > 7 ? mb_substr($s['phone'], 0, 40) : '', (int)$x['id']]); }
    $r['sig'] = (int)$r['sig'] + count($l); return $save();
}

/** المراجعة: 12 شركة في الصفحة، و30 شخصًا من كل شركة ثم الباقي بالطلب */
function mpl_open(int $id, array $g): array
{
    $r = mpl_get($id); $s = trim(in_str($g, 'q', 80)); $off = max(0, min(100000, (int)in_str($g, 'off', 6))); $co = (int)in_str($g, 'co', 10); $w = 'pull_id = ? AND st = 0'; $a = [$id];
    if ($s !== '') { $w .= ' AND (email LIKE ? OR name LIKE ? OR co LIKE ?)'; $k = '%' . addcslashes($s, '%_\\') . '%'; array_push($a, $k, $k, $k); }
    $ppl = function (int $c, int $o, int $n) use ($w, $a): array { $q = db()->prepare("SELECT * FROM mail_pull_rows WHERE $w AND co_id = ? ORDER BY sug DESC, n_out DESC, n_in DESC, id LIMIT $o, $n"); $q->execute(array_merge($a, [$c])); return array_map(function ($x) { return ['i' => (int)$x['id'], 'n' => (string)$x['name'], 'e' => (string)$x['email'], 't' => (string)$x['title'], 'p' => (string)$x['phone'], 'c' => [(int)$x['n_in'], (int)$x['n_out'], (int)$x['n_cc']], 'd' => fmt_date(gmdate('Y-m-d H:i:s', (int)$x['last']), 'd/m/Y'), 's' => (int)$x['sug'], 'du' => mpl_who((string)$x['dup']), 'g' => mpl_team((string)$x['email']) ? 1 : 0]; }, $q->fetchAll()); };
    if ($co) return ['p' => $ppl($co, $off, 200)];
    $q = db()->prepare("SELECT co_id, MAX(co) co, COUNT(*) n, SUM(sug) s FROM mail_pull_rows WHERE $w GROUP BY co_id ORDER BY s DESC, n DESC, co_id LIMIT $off, 13"); $q->execute($a); $l = $q->fetchAll(); $o = ['more' => count($l) > 12, 'l' => []];
    foreach (array_slice($l, 0, 12) as $c) $o['l'][] = ['i' => (int)$c['co_id'], 'n' => (string)$c['co'], 'c' => (int)$c['n'], 'u' => $r['kind'] === 'v' ? url('vendors') . '#v=' . (int)$c['co_id'] : url('crm', ['open' => (int)$c['co_id']]), 'p' => $ppl((int)$c['co_id'], 0, 30)];
    if (!$off) { $q = db()->prepare("SELECT id, co_id, sug FROM mail_pull_rows WHERE $w"); $q->execute($a); $o['all'] = array_map(function ($x) { return [(int)$x['id'], (int)$x['co_id'], (int)$x['sug']]; }, $q->fetchAll(PDO::FETCH_ASSOC)); } // أرقام فقط، ليعمل التحديد على كل الصفحات
    return $o;
}

function mpl_pick(string $json): array { $l = json_decode($json, true); $l = is_array($l) && $l === array_values($l) ? array_values(array_unique(array_filter($l, 'is_int'))) : []; if (!$l || count($l) > 50) throw new RuntimeException(t('اختر من شخص واحد إلى 50 شخصًا.')); return $l; }
/** إضافة من اختارهم المراجع بصلاحيته هو. الشركة تُطابَق من جديد، والمسجّل لا يتكرر ولا تُستبدل بياناته */
function mpl_add(int $id, string $json): array
{
    $r = mpl_get($id); $ids = mpl_pick($json); $wid = (int)ws('id'); $k = (string)$r['kind']; if (!ai_lock('mpl_add', $wid, 15)) throw new RuntimeException(t('تُنفَّذ إضافة أخرى الآن. أعد المحاولة بعد لحظات.')); $n = 0; $had = 0; $gone = 0; $why = [];
    try {
        $q = db()->prepare('SELECT * FROM mail_pull_rows WHERE pull_id = ? AND st = 0 AND id IN (' . implode(',', $ids) . ')'); $q->execute([$id]); $set = db()->prepare('UPDATE mail_pull_rows SET st = ? WHERE id = ? AND st = 0');
        foreach ($q->fetchAll() as $x) {
            $e = (string)$x['email']; $co = mpl_co($k, $e); if (!$co) { $gone++; $set->execute([4, (int)$x['id']]); continue; } $nm = $x['name'] !== '' ? (string)$x['name'] : $e; $ph = (string)$x['phone'];
            if ($k === 'v') {
                $c = db()->prepare('SELECT 1 FROM vendor_contacts WHERE workspace_id = ? AND vendor_id = ? AND LOWER(TRIM(email)) = ? LIMIT 1'); $c->execute([$wid, $co[0], $e]);
                if ($c->fetchColumn()) $had++; else { db()->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, notes) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$co[0], $wid, $nm, $x['title'] ?: null, $e, $ph ?: null, $ph !== '' || $x['title'] !== '' ? t('أُضيف من البريد. المسمى والهاتف من توقيعه.') : null]); $n++; }
            } else {
                $p = ['name' => $nm, 'company' => $co[1], 'title' => $x['title'], 'email' => $e, 'phone' => $ph, 'both' => 1];
                try { try { $l = ms_lead_add($p); } catch (RuntimeException $z) { if ($ph === '') throw $z; $l = ms_lead_add(['phone' => ''] + $p); } // رقم مسجّل لغيره: قد يكون رقم الشركة
                    if (empty($l['merged'])) { db()->prepare('UPDATE crm_leads SET company_id = ? WHERE id = ? AND workspace_id = ? AND company_id IS NULL')->execute([$co[0], (int)$l['id'], $wid]); $n++; } else $had++;
                } catch (RuntimeException $z) { $had++; }
            }
            $set->execute([1, (int)$x['id']]);
        }
    } finally { ai_unlock('mpl_add', $wid); }
    if ($n) log_activity($k === 'v' ? 'vendors.contact' : 'crm.lead_add', t('الربط بالسحب') . ' · ' . $n); $q = db()->prepare('SELECT COUNT(*) FROM mail_pull_rows WHERE pull_id = ? AND st = 0'); $q->execute([$id]); return ['n' => $n, 'had' => $had, 'gone' => $gone, 'left' => (int)$q->fetchColumn()];
}
/** لا يُقترح مرة أخرى في سحب قادم إلى القائمة نفسها */
function mpl_hide(int $id, string $json): array { mpl_get($id); $l = mpl_pick($json); $q = db()->prepare('UPDATE mail_pull_rows SET st = 2 WHERE pull_id = ? AND st = 0 AND id IN (' . implode(',', $l) . ')'); $q->execute([$id]); return ['n' => $q->rowCount()]; }
/** إيقاف الجاري، أو حذف المراجعة لمن بدأها ولمدير الإعدادات. المستبعدون يبقون مستبعدين */
function mpl_end(int $id, string $op): void
{
    $r = mpl_get($id); if ((int)$r['user_id'] !== (int)(current_user()['id'] ?? 0) && !can('settings.manage')) throw new RuntimeException(t('يوقف السحب أو يحذفه من بدأه أو مدير الشركة.'));
    if ($op === 'go') { db()->prepare("UPDATE mail_pulls SET status = 'run', fails = 0, err = '', beat = 0 WHERE id = ? AND status = 'err'")->execute([$id]); return; }
    db()->prepare("UPDATE mail_pulls SET status = 'old' WHERE id = ?")->execute([$id]); db()->prepare('DELETE FROM mail_pull_rows WHERE pull_id = ? AND st <> 2')->execute([$id]);
}

/** كل دورة: يكمل ما أُغلقت صفحته بدور من بدأه الآن، ويمسح القديم */
function mpl_tick(): string
{
    if (setting('mail_pull_db', '') !== '1') return ''; $old = time() - MPL_KEEP * 86400; $pdo = db(); $n = 0; $t0 = time();
    foreach ($pdo->query("SELECT id FROM mail_pulls WHERE made < $old AND status <> 'old' LIMIT 50")->fetchAll(PDO::FETCH_COLUMN) as $id) { $pdo->exec("UPDATE mail_pulls SET status = 'old' WHERE id = " . (int)$id); $pdo->exec('DELETE FROM mail_pull_rows WHERE st <> 2 AND pull_id = ' . (int)$id); }
    foreach ($pdo->query("SELECT * FROM mail_pulls WHERE status = 'run' ORDER BY id LIMIT 10")->fetchAll() as $r) {
        if (time() - $t0 > 100) break; $wid = (int)$r['workspace_id']; $uid = (int)$r['user_id']; $id = (int)$r['id']; $role = mcp_user_role($wid, $uid);
        ai_as_workspace($wid, function () use ($wid, $uid, $r, $role, $id, &$n) {
            $GLOBALS['__ws_override']['my_role'] = (string)$role; $ok = $role !== null && in_array($r['kind'], mpl_kinds(), true); if ($ok) { $ok = false; foreach (mi_all($uid, $wid) as $b) if ($b['id'] === (int)$r['box_id'] && strcasecmp($b['em'], (string)$r['box']) === 0) $ok = true; }
            if (!$ok) { db()->prepare("UPDATE mail_pulls SET status = 'err', err = ? WHERE id = ? AND status = 'run'")->execute([t('توقف السحب: لم يعد البريد أو الصلاحية متاحًا لمن بدأه.'), $id]); return; } mpl_run($id, 60); $n++;
        });
    }
    return $n ? "mail_pull=$n" : '';
}

function mpl_words(): array
{
    return ['k' => ['v' => t('الموردون والموزعون'), 't' => t('الشركات المستهدفة')], 'kd' => ['v' => t('يضيف الأشخاص إلى شركاتهم في الموردين'), 't' => t('يضيف الأشخاص إلى العملاء، كل شخص تحت شركته')], 'rv' => t('المراجعة'), 'rvd' => t('راجع الأشخاص قبل إضافتهم'), 'sh' => t('السحب: %s'), 'sp' => t('نقرأ عناوين المرسلين والمستلمين والنسخ في %s، ونطابق نطاقاتها مع شركاتك. لا يُضاف أحد قبل أن تراجعه.'), 'per' => t('الرسائل'), 'ps' => ['new' => t('الجديد منذ آخر سحب'), '3' => t('آخر 3 أشهر'), '12' => t('آخر سنة'), '36' => t('آخر 3 سنوات')],
        'pr' => t('نحفظ الاسم والبريد وعدد الرسائل، والمسمى والهاتف من التوقيع. لا نحفظ عناوين الرسائل ولا نصوصها، وتُحذف المراجعة بعد 30 يومًا.'), 'shr' => t('السماح لزملائي أصحاب الصلاحية بفتح هذه المراجعة'), 'shp' => t('بريدك شخصي، فلا يراها غيرك ما لم تسمح.'), 'shs' => t('هذا بريد مشترك، فيفتح المراجعة كل من له الصلاحية.'), 'go' => t('بدء السحب'), 'ca' => t('إلغاء'), 'cl' => t('إغلاق'), 'st' => t('بدأ السحب في الخلفية. يمكنك متابعة عملك، وسيصلك تنبيه عند اكتماله.'), 'run' => t('جارٍ السحب'), 'sig' => t('نقرأ المسمى والهاتف من التوقيعات'), 'seen' => t('رسائل فُحصت: %s'), 'dn' => t('اكتمل السحب. ينتظر مراجعتك: %s'), 'dn0' => t('اكتمل السحب، ولا أشخاص جدد.'),
        'rs' => t('السحب: %s'), 'by' => t('بدأه %s'), 'tn' => t('ينتظرون المراجعة: %s'), 'ta' => t('أُضيف: %s'), 'th' => t('مسجّلون من قبل: %s'), 't0' => t('لا أشخاص بانتظار المراجعة'), 'r0' => t('لا مراجعات بعد'), 'r1' => t('ابدأ سحبًا من الموردين أو الشركات المستهدفة، وستظهر نتيجته هنا للمراجعة.'), 'bk' => t('كل المراجعات'), 'q' => t('ابحث باسم شخص أو شركة أو بريد'), 'all' => t('تحديد الكل'), 'sg' => t('المقترحون فقط'), 'no' => t('إلغاء التحديد'), 'sel' => t('المحدد: %1$s من %2$s'), 'add' => t('إضافة المحددين'), 'ad1' => t('جارٍ الإضافة: %1$s من %2$s'), 'hd' => t('لا تقترحهم مرة أخرى'), 'hq' => t('استبعاد المحددين؟ العدد: %s. لن يظهروا في أي سحب قادم إلى هذه القائمة.'), 'ho' => t('استبعاد'), 'hk' => t('استُبعد أشخاص: %s'), 'okn' => t('أُضيف أشخاص: %s'), 'okh' => t('مسجّلون من قبل: %s'), 'okg' => t('شركات لم تعد في القائمة: %s'),
        'ck' => t('تحديد كل أشخاص %s'), 'co' => t('فتح الشركة'), 'cn' => t('الأشخاص: %s'), 'mo' => t('عرض بقية أشخاص الشركة'), 'pg' => t('تحميل شركات أخرى'), 'in' => t('راسلك: %s'), 'ou' => t('راسلته: %s'), 'cc' => t('في نسخة: %s'), 'l' => t('آخر رسالة %s'), 'gn' => t('بريد قسم'), 'on' => t('وارد مرة واحدة'), 'du' => t('قد يكون مكررًا: %s'), 'x' => t('لا نتائج لهذا البحث.'), 'fin' => t('انتهت المراجعة. لا أشخاص بانتظارك هنا.'), 'sgp' => t('حددنا من راسلته أو راسلك أكثر من مرة. لا نحدد من يبدو مكررًا أو راسلك مرة واحدة، فراجعه قبل إضافته.'), 'del' => t('حذف المراجعة'), 'delq' => t('حذف هذه المراجعة؟ من أُضيفوا يبقون في مكانهم.'), 'stp' => t('إيقاف السحب'), 'stq' => t('إيقاف السحب وحذف نتيجته؟'), 're' => t('إعادة المحاولة')];
}
