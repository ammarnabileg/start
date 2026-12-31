<?php
/** الربط بالسحب: يجمع في الخلفية أشخاص شركات الموردين أو المستهدفة من عناوين الرسائل، ولا يضيف أحدًا قبل المراجعة.
 *  يُحفظ الاسم والبريد وعدد الرسائل، والمسمى والهاتف من التوقيع. لا يُحفظ عنوان رسالة ولا نصها */
const MPL_KEEP = 30;   // يومًا تبقى المراجعة
const MPL_TOP = 500;   // رسالة في كل طلب
const MPL_SIG = 5000;  // أكثر عدد أشخاص تُقرأ رسائلهم في السحبة
const MPL_MSG = 5;     // رسائل تُقرأ لكل شخص
const MPL_DOCS = 200;  // مستندات تُقرأ في السحبة

function mpl_on(int $wid): bool { return setting('mail_pull_' . $wid, '0') === '1'; }
/** القائمتان اللتان يحق للعضو السحب إليهما: v الموردون والموزعون، t الشركات المستهدفة */
function mpl_kinds(): array
{
    if (!mpl_on((int)ws('id')) || !can('mail.pull') || !ms_crm()) return []; $o = ['t']; if (can('vendors.view') && can('vendors.edit') && setting('vendors_db_v8', '') === '1') $o[] = 'v'; return $o;
}
function mpl_db(): void
{
    if (setting('mail_pull_db', '') === '2') return; if (!ai_lock('mpl_db', 0, 10)) throw new RuntimeException(t('تعذّر الحفظ. حاول مرة أخرى.'));
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS mail_pulls (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, box_id INT NOT NULL, box VARCHAR(190) NOT NULL, kind CHAR(1) NOT NULL, shared TINYINT(1) NOT NULL DEFAULT 0, status VARCHAR(6) NOT NULL DEFAULT 'run', phase TINYINT NOT NULL DEFAULT 0, since INT UNSIGNED NOT NULL, cur VARCHAR(40) NOT NULL DEFAULT '', edge TEXT NULL, skipf TEXT NULL, seen INT UNSIGNED NOT NULL DEFAULT 0, had INT UNSIGNED NOT NULL DEFAULT 0, sig INT UNSIGNED NOT NULL DEFAULT 0, fails TINYINT UNSIGNED NOT NULL DEFAULT 0, err VARCHAR(300) NOT NULL DEFAULT '', beat INT UNSIGNED NOT NULL DEFAULT 0, made INT UNSIGNED NOT NULL, done_at INT UNSIGNED NOT NULL DEFAULT 0, KEY ws (workspace_id, status), KEY made (made)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        db()->exec("CREATE TABLE IF NOT EXISTS mail_pull_rows (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, pull_id INT UNSIGNED NOT NULL, email VARCHAR(190) NOT NULL, name VARCHAR(160) NOT NULL DEFAULT '', title VARCHAR(160) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', co_id INT UNSIGNED NOT NULL, co VARCHAR(190) NOT NULL DEFAULT '', n_in INT UNSIGNED NOT NULL DEFAULT 0, n_out INT UNSIGNED NOT NULL DEFAULT 0, n_cc INT UNSIGNED NOT NULL DEFAULT 0, last INT UNSIGNED NOT NULL DEFAULT 0, mid VARCHAR(400) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '', sug TINYINT(1) NOT NULL DEFAULT 0, dup VARCHAR(16) NOT NULL DEFAULT '', st TINYINT NOT NULL DEFAULT 0, UNIQUE KEY one (pull_id, email), KEY co (pull_id, st, co_id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $c = function (string $t): array { return db()->query("SHOW COLUMNS FROM $t")->fetchAll(PDO::FETCH_COLUMN); }; $a = $c('mail_pulls'); $b = $c('mail_pull_rows');
        foreach (['ev' => 'MEDIUMTEXT NULL', 'reg' => 'MEDIUMTEXT NULL', 'docs' => 'INT UNSIGNED NOT NULL DEFAULT 0'] as $k => $v) if (!in_array($k, $a, true)) db()->exec("ALTER TABLE mail_pulls ADD $k $v");
        if (!in_array('x', $b, true)) db()->exec('ALTER TABLE mail_pull_rows ADD x TEXT NULL'); if (!in_array('mids', $b, true)) { db()->exec('ALTER TABLE mail_pull_rows ADD mids TEXT NULL'); db()->exec("UPDATE mail_pull_rows SET mids = CONCAT('i ', mid, '\n') WHERE mid <> ''"); }
        save_setting('mail_pull_db', '2');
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
    $k = mpl_kinds(); if (!$k) return null; $o = ['k' => $k, 'n' => 0, 'run' => 0]; if (setting('mail_pull_db', '') === '') return $o;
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
    $top = (int)$r['fails'] ? 100 : MPL_TOP; $j = mi_get($bi, $em, uc_ms_root(uc_mail_get($bi, $em)) . '/messages?$top=' . $top . '&$select=id,from,toRecipients,ccRecipients,bccRecipients,receivedDateTime,isDraft,parentFolderId,subject,hasAttachments&$orderby=receivedDateTime%20desc&$filter=' . rawurlencode($f));
    return mpl_take($r, (array)($j['value'] ?? []), $top, $save);
}
/** يجمع عناوين صفحة رسائل ويحفظ الموضع معها في معاملة واحدة، فلا يُعد أحد مرتين عند الاستكمال */
function mpl_take(array &$r, array $l, int $top, callable $save): bool
{
    static $memo = []; $em = (string)$r['box']; $k = (string)$r['kind']; $edge = array_flip((array)json_decode((string)$r['edge'], true)); $bad = array_flip((array)json_decode((string)$r['skipf'], true)); $A = []; $n = 0; $lt = (string)$r['cur']; $ev = '';
    foreach ($l as $x) {
        $id = (string)($x['id'] ?? ''); $lt = (string)($x['receivedDateTime'] ?? $lt); if ($id === '' || isset($edge[$id])) continue; $n++; if (!empty($x['isDraft']) || isset($bad[(string)($x['parentFolderId'] ?? '')])) continue;
        $ts = (int)strtotime($lt); $fr = mb_strtolower(mi_who((array)($x['from'] ?? []))['e']); $mine = $fr === '' || strcasecmp($fr, $em) === 0; $got = []; $sp = (bool)preg_match(MPS_OOO, (string)($x['subject'] ?? '')) || preg_match(MPS_LEFT, (string)($x['subject'] ?? '')) || preg_match(MPS_NEW, (string)($x['subject'] ?? '')); // رسالة تحمل بديلًا أو بريدًا جديدًا تُقرأ أولًا
        if (strlen($id) < 400 && stripos((string)($x['@odata.type'] ?? ''), 'eventMessage') !== false && strlen((string)$r['ev']) + strlen($ev) < 120000) $ev .= $id . "\n";
        foreach (['n_in' => [$x['from'] ?? []], 'n_out' => $x['toRecipients'] ?? [], 'n_cc' => array_merge((array)($x['ccRecipients'] ?? []), (array)($x['bccRecipients'] ?? []))] as $w => $who) foreach (array_slice((array)$who, 0, 200) as $a) {
            $p = mi_who((array)$a); $e = mb_strtolower(trim($p['e'])); if ($e === '' || isset($got[$e]) || strlen($e) > 190) continue; $mk = $r['id'] . '|' . $e;
            if (!array_key_exists($mk, $memo)) $memo[$mk] = filter_var($e, FILTER_VALIDATE_EMAIL) && !mpl_robot($e) && !mpt_mine($e, $em) ? mpl_co($k, $e) : null; if (!($co = $memo[$mk])) continue; $got[$e] = 1;
            $w2 = $w === 'n_out' && !$mine ? 'n_cc' : $w; // مستلم في رسالة كتبها غيرك يُعد في نسخة
            if (!isset($A[$e])) $A[$e] = ['name' => '', 'co' => $co, 'n_in' => 0, 'n_out' => 0, 'n_cc' => 0, 'last' => $ts, 'mids' => []]; $A[$e][$w2]++; $A[$e]['last'] = max($A[$e]['last'], $ts); if ($A[$e]['name'] === '' && strcasecmp($p['n'], $p['e']) !== 0) $A[$e]['name'] = mpl_name($p['n'], $e); if (strlen($id) < 400) { if ($w === 'n_in' && $sp) array_unshift($A[$e]['mids'], 's ' . $id); elseif ($w === 'n_in' && count($A[$e]['mids']) < MPL_MSG) $A[$e]['mids'][] = (empty($x['hasAttachments']) ? 'i ' : 'a ') . $id; elseif ($w === 'n_out' && $mine && count((array)$x['toRecipients']) === 1 && $A[$e]['name'] === '' && !preg_grep('/^o /', $A[$e]['mids'])) $A[$e]['mids'][] = 'o ' . $id; }
        }
    }
    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach (array_chunk($A, 100, true) as $c) {
            $v = []; foreach ($c as $e => $x) array_push($v, (int)$r['id'], $e, $x['name'], $x['co'][0], mb_substr($x['co'][1], 0, 190), $x['n_in'], $x['n_out'], $x['n_cc'], $x['last'], $x['mids'] ? implode("\n", array_slice($x['mids'], 0, MPL_MSG + 1)) . "\n" : '');
            $pdo->prepare('INSERT INTO mail_pull_rows (pull_id, email, name, co_id, co, n_in, n_out, n_cc, last, mids) VALUES ' . implode(',', array_fill(0, count($c), '(?,?,?,?,?,?,?,?,?,?)')) . " ON DUPLICATE KEY UPDATE name = IF(name = '', VALUES(name), name), n_in = n_in + VALUES(n_in), n_out = n_out + VALUES(n_out), n_cc = n_cc + VALUES(n_cc), last = GREATEST(last, VALUES(last)), mids = IF(VALUES(mids) = '' OR CHAR_LENGTH(COALESCE(mids, '')) - CHAR_LENGTH(REPLACE(COALESCE(mids, ''), '\n', '')) >= " . MPL_MSG . " AND VALUES(mids) NOT LIKE 's %', mids, IF(VALUES(mids) LIKE 's %', CONCAT(VALUES(mids), COALESCE(mids, '')), CONCAT(COALESCE(mids, ''), VALUES(mids))))")->execute($v);
        }
        if ($ev !== '') { $r['ev'] .= $ev; $pdo->prepare('UPDATE mail_pulls SET ev = ? WHERE id = ?')->execute([$r['ev'], (int)$r['id']]); }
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
    $q = $pdo->prepare('SELECT COUNT(*) FROM mail_pull_rows WHERE pull_id = ? AND st = 3'); $q->execute([$id]); $pdo->prepare('UPDATE mail_pulls SET had = had + ? WHERE id = ?')->execute([(int)$q->fetchColumn(), $id]);
    // من استُبعد، أو ينتظر في مراجعة سابقة للبريد نفسه، لا يتكرر هنا
    $q = $pdo->prepare("SELECT DISTINCT r.email FROM mail_pull_rows r JOIN mail_pulls p ON p.id = r.pull_id WHERE p.workspace_id = ? AND p.kind = ? AND p.id <> ? AND r.st = 2 AND (p.user_id = ? OR p.box_id < 0 OR p.shared = 1)"); $q->execute([$wid, $r['kind'], $id, (int)$r['user_id']]);
    foreach (array_chunk($q->fetchAll(PDO::FETCH_COLUMN), 300) as $c) $pdo->prepare('DELETE FROM mail_pull_rows WHERE pull_id = ? AND st = 0 AND email IN (' . implode(',', array_fill(0, count($c), '?')) . ')')->execute(array_merge([$id], $c));
    $pdo->prepare('DELETE FROM mail_pull_rows WHERE pull_id = ? AND st = 3')->execute([$id]);
    $q = $pdo->prepare('SELECT id, email, name, n_in, n_out, x FROM mail_pull_rows WHERE pull_id = ? AND st = 0'); $q->execute([$id]); $s = []; $u = $pdo->prepare('UPDATE mail_pull_rows SET name = ? WHERE id = ?');
    foreach ($q->fetchAll() as $x) { if ($x['name'] === '' && ($n = mpl_name('', $x['email'])) !== '') $u->execute([$n, $x['id']]); $z = json_decode((string)$x['x'], true) ?: []; if (!mpl_team($x['email']) && empty($z['left']) && empty($z['new']) && ((int)$x['n_out'] > 0 || (int)$x['n_in'] > 1)) $s[] = (int)$x['id']; }
    $pdo->prepare('UPDATE mail_pull_rows SET sug = 0 WHERE pull_id = ?')->execute([$id]); foreach (array_chunk($s, 1000) as $c) $pdo->exec('UPDATE mail_pull_rows SET sug = 1 WHERE id IN (' . implode(',', $c) . ')');
}
/** عنوان يخص شخصًا من شركات القائمة، ولم يُطلب استبعاده */
function mpl_ok(array $r): callable
{
    static $m = []; $k = (string)$r['kind']; $em = (string)$r['box']; return function (string $e) use (&$m, $k, $em, $r): bool { $z = $r['id'] . '|' . $e; if (!isset($m[$z])) $m[$z] = strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) && strcasecmp($e, $em) !== 0 && !mpl_robot($e) && !mpt_mine($e, $em) && mpl_co($k, $e); return $m[$z]; };
}
/** يضيف من ذُكر في النص أو المرفق أو الدعوة، أو يكمل خاناته الفارغة إن كان موجودًا */
function mpl_put(array $r, array $f): void
{
    static $q = null, $i = null, $u = null; if (!$q) { $q = db()->prepare('SELECT id, name, x FROM mail_pull_rows WHERE pull_id = ? AND email = ?'); $i = db()->prepare("INSERT IGNORE INTO mail_pull_rows (pull_id, email, name, co_id, co, last, x) VALUES (?, ?, ?, ?, ?, ?, ?)"); $u = db()->prepare("UPDATE mail_pull_rows SET name = IF(name = '', ?, name), x = ? WHERE id = ?"); }
    foreach ($f as $e => $d) { $n = mb_substr((string)($d['n'] ?? ''), 0, 160); $at = (int)($d['at'] ?? 0); unset($d['n'], $d['at']); if ($n === '') $n = mpl_name('', $e); $q->execute([(int)$r['id'], $e]); $x = $q->fetch(); $q->closeCursor();
        if ($x) { $o = json_decode((string)$x['x'], true) ?: []; unset($d['via']); $o['f'] = ($o['f'] ?? []) + $d; $u->execute([$n, json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), (int)$x['id']]); continue; }
        if (!($co = mpl_co((string)$r['kind'], $e))) continue; $v = (string)($d['via'] ?? 'txt'); unset($d['via']); $i->execute([(int)$r['id'], $e, $n, $co[0], mb_substr($co[1], 0, 190), $at ?: (int)$r['made'], json_encode(['via' => $v, 'f' => $d], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]); }
}
/** المرحلة الثانية: الدعوات، ثم آخر رسائل كل شخص. القراءة بقواعد ثابتة، والنص لا يُحفظ */
function mpl_sigs(array &$r, array $bx, callable $save): bool
{
    $p = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $ok = mpl_ok($r); $pdo = db();
    if ((string)($r['ev'] ?? '') !== '') { // الدعوات: المنظّم وكل المدعوين
        $l = array_values(array_filter(explode("\n", (string)$r['ev']))); $n = array_splice($l, 0, 20); $rq = []; foreach ($n as $z => $id) $rq['e' . $z] = $p . '/messages/' . rawurlencode($id) . '?$select=id&$expand=microsoft.graph.eventMessage/event($select=organizer,attendees)'; $f = [];
        foreach (mn_batch($bx, $rq) as $j) foreach (array_slice(array_merge([$j['event']['organizer'] ?? []], (array)($j['event']['attendees'] ?? [])), 0, 200) as $a) { $w = mi_who((array)$a); $e = mb_strtolower(trim($w['e'])); if ($e !== '' && $ok($e)) $f[$e] = ['n' => strcasecmp($w['n'], $w['e']) !== 0 ? mpl_name($w['n'], $e) : '', 'via' => 'meet']; }
        $pdo->beginTransaction(); try { mpl_put($r, $f); $r['ev'] = implode("\n", $l) . ($l ? "\n" : ''); $pdo->prepare('UPDATE mail_pulls SET ev = ? WHERE id = ?')->execute([$r['ev'], (int)$r['id']]); $k = $save(); $k ? $pdo->commit() : $pdo->rollBack(); return $k; } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    $q = $pdo->prepare("SELECT id, email, name, mids, x, co_id FROM mail_pull_rows WHERE pull_id = ? AND st = 0 AND mids <> '' ORDER BY sug DESC, n_out DESC, n_in DESC, id LIMIT 6"); $q->execute([(int)$r['id']]); $l = $q->fetchAll();
    if (!$l || (int)$r['sig'] >= MPL_SIG) return mpl_finish($r, $save);
    $rq = []; foreach ($l as $x) foreach (array_slice(array_filter(explode("\n", (string)$x['mids'])), 0, MPL_MSG + 1) as $z => $m) $rq[$x['id'] . '-' . $z . '-' . $m[0]] = $p . '/messages/' . rawurlencode(substr($m, 2)) . '?$select=id,subject,uniqueBody,body,hasAttachments' . ($m[0] === 'a' ? '&$expand=attachments($select=id,name,size,contentType,isInline)' : '');
    $im = []; $b = mn_batch($bx, $rq); $no = array_diff_key($rq, $b); if ($no) { sleep(2); $b += mn_batch($bx, $no); } if ($rq && !$b) { if ((int)$r['fails'] < 3) throw new RuntimeException(t('تعذّر الاتصال. تحقق من الإنترنت ثم حاول مرة أخرى.')); } // ما رفضته Microsoft مؤقتًا يُطلب مرة ثانية قبل تجاوزه
    $f = []; $up = []; $docs = []; $t0 = time();
    foreach ($l as $x) {
        $em = (string)$x['email']; $nm = (string)$x['name']; $me = []; $pic = []; $o = json_decode((string)$x['x'], true) ?: [];
        foreach ($rq as $k => $_) { if (strpos($k, $x['id'] . '-') !== 0 || !isset($b[$k])) continue; $j = $b[$k]; $tx = function (string $w) use ($j): string { return mps_text((string)($j[$w]['content'] ?? ''), strtolower((string)($j[$w]['contentType'] ?? '')) === 'html'); }; $own = $tx('uniqueBody');
            if (substr($k, -1) === 'o') { if ($nm === '') $nm = mps_hello($own); continue; } $z = mps_read($nm, $em, ['own' => $own, 'all' => $tx('body'), 'sub' => mb_substr((string)($j['subject'] ?? ''), 0, 200)], $ok); $me[] = $z['me']; if ($z['left']) $o['left'] = 1; if ($z['new'] !== '') $o['new'] = $z['new'];
            foreach ($z['f'] as $e => $d) { if ($d['via'] === 'new') $d['old'] = $em; elseif (in_array($d['via'], ['ooo', 'rep', 'int'], true)) $d['by'] = $nm !== '' ? $nm : $em; $f[$e] = ($f[$e] ?? []) + $d; }
            foreach ((array)($j['attachments'] ?? []) as $a) { $an = (string)($a['name'] ?? ''); $sz = (int)($a['size'] ?? 0); if (preg_match('/\.vcf$/i', $an) && $sz < 400000 || empty($a['isInline']) && preg_match('/\.(pdf|docx|xlsx)$/i', $an) && $sz < 3500000 && count(array_filter($docs, function ($d) use ($x) { return $d[2] === (int)$x['co_id']; })) < 3) $docs[] = [$p . '/messages/' . rawurlencode((string)$j['id']) . '/attachments/' . rawurlencode((string)$a['id']), $an, (int)$x['co_id']]; elseif (empty($a['isInline']) && preg_match('/\.(jpe?g|png|webp)$/i', $an) && $sz > 25000 && $sz < 5000000) $im[] = [$p . '/messages/' . rawurlencode((string)$j['id']) . '/attachments', (string)$a['id'], null, (int)$x['co_id']]; }
            if (count($pic) < 2 && preg_match_all('/cid:([^"\'>\s]+)/i', (string)($j['uniqueBody']['content'] ?? ''), $m)) $pic[] = [$p . '/messages/' . rawurlencode((string)$j['id']) . '/attachments', $m[1]]; }
        $z = mps_vote($me); if ($pic && (empty($z['title']) || empty($z['mob']) && empty($z['off']))) $im[] = [$pic[0][0], $pic[0][1], [$nm, $em], 0]; $up[] = [$x, $nm, $me, $o]; // التوقيع المصوّر يُقرأ لمن لا نص في توقيعه
    }
    $pdo->beginTransaction();
    try {
        $u = $pdo->prepare("UPDATE mail_pull_rows SET mids = '', name = ?, title = ?, phone = ?, x = ? WHERE id = ?");
        foreach ($up as [$x, $nm, $me, $o]) { $v = mps_vote($me); if (count(preg_split('/\s+/u', trim($nm))) < 2 && ($z = $v['ne'] ?? $v['na'] ?? '') !== '') $nm = $z; $o['f'] = array_diff_key($v, ['v' => 1]) + ($o['f'] ?? []); if (!empty($v['v'])) $o['v'] = $v['v']; $u->execute([mb_substr($nm, 0, 160), mb_substr((string)($o['f']['title'] ?? ''), 0, 160), mb_substr((string)($o['f']['mob'] ?? $o['f']['off'] ?? ''), 0, 40), json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), (int)$x['id']]); }
        mpl_put($r, $f); $r['sig'] = (int)$r['sig'] + count($l); $k = $save(); $k ? $pdo->commit() : $pdo->rollBack();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if (!$k || !$docs && !$im) return $k; $f = []; // الأشخاص حُفظوا، فملف معطوب لا يعيد قراءتهم ولا يوقف السحب
    foreach ($docs as [$url, $an, $co]) { if ((int)$r['docs'] >= MPL_DOCS || time() - $t0 > 20) break; $r['docs'] = (int)$r['docs'] + 1; try { $raw = base64_decode((string)(mi_get($bx['id'], $bx['em'], $url)['contentBytes'] ?? ''), true); } catch (RuntimeException $e) { continue; } if (!$raw) continue;
        if (preg_match('/\.vcf$/i', $an)) { foreach (mps_vcf($raw) as $e => $d) if ($ok($e)) $f[$e] = $d + ($f[$e] ?? []); continue; }
        $t = tempnam(sys_get_temp_dir(), 'mpl'); try { file_put_contents($t, $raw); $d = mps_doc(vendors_q_text($t, $an), $ok); } catch (Throwable $e) { $d = ['f' => [], 'cr' => [], 'vat' => []]; } finally { @unlink($t); }
        foreach ($d['f'] as $e => $v) $f[$e] = ($f[$e] ?? []) + $v; $g = json_decode((string)($r['reg'] ?? ''), true) ?: []; foreach (['cr', 'vat'] as $k) foreach (array_slice($d[$k], 0, 4) as $v) $g[$k][$v][$co] = ($g[$k][$v][$co] ?? 0) + 1; $r['reg'] = json_encode($g); }
    $n = []; foreach ($im as [$url, $id, $who, $co]) { if ((int)$r['docs'] >= MPL_DOCS + MPI_MAX || time() - $t0 > 30) break; if (!$who && ($n[$co] = ($n[$co] ?? 0) + 1) > 2) continue; $r['docs'] = (int)$r['docs'] + 1;
        try { foreach ($who ? mpi_sigs($bx, $url, $id) : [$id] as $i) { $raw = base64_decode((string)(mi_get($bx['id'], $bx['em'], $url . '/' . rawurlencode($i))['contentBytes'] ?? ''), true); if ($raw) foreach (mpi_read($raw, $ok, $who) as $e => $d) $f[$e] = ($f[$e] ?? []) + $d; } } catch (RuntimeException $e) { continue; } }
    mpl_put($r, $f); $pdo->prepare('UPDATE mail_pulls SET docs = ?, reg = ? WHERE id = ?')->execute([(int)$r['docs'], $r['reg'] ?? null, (int)$r['id']]); return true;
}
/** الختام: خانات من ذُكروا، ثم المسجّلون والمكررون، ثم التنبيه */
function mpl_finish(array &$r, callable $save): bool
{
    try { mpi_people($r); } catch (Throwable $e) { error_log('mail_pull contacts: ' . get_class($e)); } // إذن اختياري: تعثّره لا يوقف السحب
    $id = (int)$r['id']; $pdo = db(); $q = $pdo->prepare("SELECT id, title, phone, x FROM mail_pull_rows WHERE pull_id = ? AND st = 0 AND x IS NOT NULL AND (title = '' OR phone = '')"); $q->execute([$id]); $u = $pdo->prepare("UPDATE mail_pull_rows SET mids = '', title = ?, phone = ? WHERE id = ?");
    foreach ($q->fetchAll() as $x) { $f = (json_decode((string)$x['x'], true) ?: [])['f'] ?? []; $t = $x['title'] ?: (string)($f['title'] ?? ''); $p = $x['phone'] ?: (string)($f['mob'] ?? $f['off'] ?? ''); if ($t !== $x['title'] || $p !== $x['phone']) $u->execute([mb_substr($t, 0, 160), mb_substr($p, 0, 40), (int)$x['id']]); }
    $pdo->prepare("UPDATE mail_pull_rows SET mids = '' WHERE pull_id = ?")->execute([$id]); mpl_mark($r); mpl_dups($r); $r['phase'] = 2; $r['status'] = 'done'; if (!$save()) return false;
    $q = $pdo->prepare('SELECT COUNT(*) FROM mail_pull_rows WHERE pull_id = ? AND st = 0'); $q->execute([$id]); $n = (int)$q->fetchColumn(); $pdo->prepare('UPDATE mail_pulls SET done_at = ? WHERE id = ?')->execute([time(), $id]); if ($n) notif_add((int)$r['workspace_id'], (int)$r['user_id'], null, 'mail', ['اكتمل الربط بالسحب. أشخاص ينتظرون مراجعتك: %s', $n]); return true;
}
/** السجل التجاري والرقم الضريبي للشركة: رقم ظهر عند أكثر من شركة هو رقم شركتك أنت، وأكثر من رقم للشركة الواحدة لا يُعتمد */
function mpl_reg(array $r, int $co): array
{
    $o = []; foreach (json_decode((string)($r['reg'] ?? ''), true) ?: [] as $k => $l) { $c = []; foreach ($l as $v => $by) if (count($by) === 1 && isset($by[$co])) $c[] = (string)$v; if (count($c) === 1) $o[$k] = $c[0]; } return $o;
}
/** بيانات الشخص الإضافية كما تُعرض وتُحفظ */
function mpl_x(array $x): array
{
    $o = json_decode((string)($x['x'] ?? ''), true) ?: []; $f = $o['f'] ?? []; $r = []; foreach (['dept', 'off', 'ext', 'fax', 'wa', 'li', 'web', 'addr', 'city', 'country', 'by', 'old'] as $k) if (is_string($f[$k] ?? null) && $f[$k] !== '') $r[$k] = $f[$k]; if (($r['off'] ?? '') === (string)$x['phone']) unset($r['off']);
    if (!empty($f['im'])) $r['im'] = 1; foreach (['na', 'ne'] as $k) if (($f[$k] ?? '') !== '' && mpl_same($f[$k]) !== mpl_same((string)$x['name']) && preg_match('/\p{Arabic}/u', $f[$k]) !== preg_match('/\p{Arabic}/u', (string)$x['name'])) $r['alt'] = $f[$k];
    if (!empty($o['via'])) $r['via'] = $o['via']; if (!empty($o['left'])) $r['left'] = 1; if (!empty($o['new'])) $r['new'] = $o['new']; if (!empty($o['v'])) $r['v'] = $o['v']; return $r;
}
/** ما لا خانة له يُحفظ في الملاحظات بأسمائه */
function mpl_note(array $d): string
{
    $o = []; foreach (['alt' => t('الاسم الآخر'), 'dept' => t('القسم'), 'off' => t('المكتب'), 'ext' => t('التحويلة'), 'fax' => t('الفاكس'), 'wa' => t('واتساب'), 'addr' => t('العنوان'), 'old' => t('بريده السابق')] as $k => $n) if (!empty($d[$k])) $o[] = $n . ': ' . $d[$k]; return mb_substr(implode("\n", $o), 0, 900);
}

/** المراجعة: 12 شركة في الصفحة، و30 شخصًا من كل شركة ثم الباقي بالطلب */
function mpl_row(array $x): array { return ['i' => (int)$x['id'], 'n' => (string)$x['name'], 'e' => (string)$x['email'], 'x' => mpl_x($x), 't' => (string)$x['title'], 'p' => (string)$x['phone'], 'c' => [(int)$x['n_in'], (int)$x['n_out'], (int)$x['n_cc']], 'd' => fmt_date(gmdate('Y-m-d H:i:s', (int)$x['last']), 'd/m/Y'), 's' => (int)$x['sug'], 'du' => mpl_who((string)$x['dup']), 'g' => mpl_team((string)$x['email']) ? 1 : 0]; }
/** المخفيون الذين يحق لمن يفتح هذه المراجعة أن يراهم. مخفيو المراجعات الشخصية لا يظهرون في مراجعة مشتركة */
function mpl_hid(array $r): array
{
    $me = (int)(current_user()['id'] ?? 0); $id = (int)$r['id']; $own = (int)$r['user_id'] === $me && !(int)$r['shared'] && (int)$r['box_id'] > 0; $cl = $r['kind'] === 'v' ? 'EXISTS (SELECT 1 FROM vendors v WHERE v.id = h.co_id AND v.workspace_id = p.workspace_id)' : 'EXISTS (SELECT 1 FROM crm_companies v WHERE v.id = h.co_id AND v.workspace_id = p.workspace_id AND v.hidden = 0)';
    return ["FROM mail_pull_rows h JOIN mail_pulls p ON p.id = h.pull_id WHERE h.st = 2 AND p.workspace_id = ? AND p.kind = ? AND (p.id = ? OR p.box_id < 0 OR p.shared = 1" . ($own ? " OR p.user_id = $me" : '') . ") AND $cl AND NOT EXISTS (SELECT 1 FROM mail_pull_rows z WHERE z.pull_id = $id AND z.email = h.email AND z.st IN (0, 1))", [(int)$r['workspace_id'], $r['kind'], $id]];
}
/** إظهار من أُخفي: يعود إلى هذه المراجعة، ولا يُستبعد من السحب القادم */
function mpl_show(int $id, string $json): array
{
    $r = mpl_get($id); $l = mpl_pick($json); [$w, $a] = mpl_hid($r); $me = (int)(current_user()['id'] ?? 0); $q = db()->prepare("SELECT h.id, h.email $w AND h.id IN (" . implode(',', $l) . ')'); $q->execute($a); $o = []; $c = 'name, title, phone, co_id, co, n_in, n_out, n_cc, last, mid, x, mids';
    foreach ($q->fetchAll() as $x) { $e = (string)$x['email'];
        db()->prepare("INSERT INTO mail_pull_rows (pull_id, email, $c) SELECT ?, email, $c FROM mail_pull_rows s WHERE s.id = ? ON DUPLICATE KEY UPDATE st = 0, sug = 0")->execute([$id, (int)$x['id']]);
        $v = "p.id = h.pull_id AND h.st = 2 AND h.email = ? AND p.workspace_id = ? AND p.kind = ? AND (p.user_id = $me OR p.shared = 1 OR p.box_id < 0)"; $z = [$e, (int)$r['workspace_id'], $r['kind']];
        db()->prepare("DELETE h FROM mail_pull_rows h JOIN mail_pulls p ON $v WHERE p.status = 'old'")->execute($z); db()->prepare("UPDATE mail_pull_rows h JOIN mail_pulls p ON $v SET h.st = 0")->execute($z);
        $s = db()->prepare('SELECT * FROM mail_pull_rows WHERE pull_id = ? AND email = ? AND st = 0'); $s->execute([$id, $e]); if ($n = $s->fetch()) $o[] = mpl_row($n); }
    if (!$o) throw new RuntimeException(t('هذا الشخص لم يعد مخفيًا.')); return ['p' => $o];
}
function mpl_open(int $id, array $g): array
{
    $r = mpl_get($id); $s = trim(in_str($g, 'q', 80)); $off = max(0, min(100000, (int)in_str($g, 'off', 6))); $co = (int)in_str($g, 'co', 10); $w = 'pull_id = ? AND st = 0'; $a = [$id];
    if ($s !== '') { $w .= ' AND (email LIKE ? OR name LIKE ? OR co LIKE ?)'; $k = '%' . addcslashes($s, '%_\\') . '%'; array_push($a, $k, $k, $k); }
    $ppl = function (int $c, int $o, int $n) use ($w, $a): array { $q = db()->prepare("SELECT * FROM mail_pull_rows WHERE $w AND co_id = ? ORDER BY sug DESC, n_out DESC, n_in DESC, id LIMIT $o, $n"); $q->execute(array_merge($a, [$c])); return array_map('mpl_row', $q->fetchAll()); };
    [$hw, $ha] = mpl_hid($r); if ($s !== '') { $hw .= ' AND (h.email LIKE ? OR h.name LIKE ? OR h.co LIKE ?)'; array_push($ha, $k, $k, $k); }
    if ($co && in_str($g, 'hid', 1) === '1') { $q = db()->prepare("SELECT * FROM mail_pull_rows WHERE id IN (SELECT MAX(h.id) $hw AND h.co_id = ? GROUP BY h.email) ORDER BY name, id LIMIT $off, 200"); $q->execute(array_merge($ha, [$co])); return ['p' => array_map('mpl_row', $q->fetchAll())]; }
    if ($co) return ['p' => $ppl($co, $off, 200)];
    // المؤشر بدل رقم الصفحة: ترتيب الشركات لا يتغير بإضافة شخص أو إخفائه أثناء المراجعة
    $u = $r['kind'] === 'v' ? function (int $c): string { return url('vendors') . '#v=' . $c; } : function (int $c): string { return url('crm', ['open' => $c]); }; $aw = str_replace('AND st = 0', 'AND st IN (0, 1, 2)', $w); $at = preg_match('/^(\d{1,9})\.(\d{1,9})\.(\d{1,10})$/', in_str($g, 'at', 40), $m) ? array_map('intval', array_slice($m, 1)) : [];
    $q = db()->prepare("SELECT co_id, MAX(co) co, SUM(st = 0) c, COUNT(*) n, SUM(sug) s FROM mail_pull_rows WHERE $aw GROUP BY co_id HAVING c > 0" . ($at ? " AND (s < $at[0] OR (s = $at[0] AND (n < $at[1] OR (n = $at[1] AND co_id > $at[2]))))" : '') . ' ORDER BY s DESC, n DESC, co_id LIMIT 13'); $q->execute($a); $l = $q->fetchAll(); $o = ['more' => count($l) > 12, 'l' => []]; if ($l) { $z = $l[min(count($l), 12) - 1]; $o['at'] = (int)$z['s'] . '.' . (int)$z['n'] . '.' . (int)$z['co_id']; }
    foreach (array_slice($l, 0, 12) as $c) $o['l'][] = ['i' => (int)$c['co_id'], 'n' => (string)$c['co'], 'c' => (int)$c['c'], 'u' => $u((int)$c['co_id']), 'rg' => ($g2 = mpl_reg($r, (int)$c['co_id'])) + ($g2 && mpl_regok((string)$r['kind'], (int)$c['co_id']) ? ['ok' => 1] : []), 'p' => $ppl((int)$c['co_id'], 0, 30)];
    if (!$at) { $q = db()->prepare("SELECT h.co_id, MAX(h.co) co, COUNT(DISTINCT h.email) n $hw GROUP BY h.co_id ORDER BY co, h.co_id LIMIT 500"); $q->execute($ha); $o['hid'] = array_map(function ($c) use ($u) { return ['i' => (int)$c['co_id'], 'n' => (string)$c['co'], 'c' => 0, 'h' => (int)$c['n'], 'u' => $u((int)$c['co_id']), 'rg' => [], 'p' => []]; }, $q->fetchAll()); $q = db()->prepare("SELECT id, co_id, sug FROM mail_pull_rows WHERE $w"); $q->execute($a); $o['all'] = array_map(function ($x) { return [(int)$x['id'], (int)$x['co_id'], (int)$x['sug']]; }, $q->fetchAll(PDO::FETCH_ASSOC)); } // أرقام فقط، ليعمل التحديد على كل الصفحات
    return $o;
}

function mpl_pick(string $json): array { $l = json_decode($json, true); $l = is_array($l) && $l === array_values($l) ? array_values(array_unique(array_filter($l, 'is_int'))) : []; if (!$l || count($l) > 50) throw new RuntimeException(t('اختر من شخص واحد إلى 50 شخصًا.')); return $l; }
/** إضافة من اختارهم المراجع بصلاحيته هو. الشركة تُطابَق من جديد، والمسجّل لا يتكرر ولا تُستبدل بياناته */
function mpl_add(int $id, string $json): array
{
    $r = mpl_get($id); $ids = mpl_pick($json); $wid = (int)ws('id'); $k = (string)$r['kind']; if (!ai_lock('mpl_add', $wid, 15)) throw new RuntimeException(t('تُنفَّذ إضافة أخرى الآن. أعد المحاولة بعد لحظات.')); $n = 0; $had = 0; $gone = 0; $by = []; $rk = [];
    try {
        $q = db()->prepare('SELECT * FROM mail_pull_rows WHERE pull_id = ? AND st = 0 AND id IN (' . implode(',', $ids) . ')'); $q->execute([$id]); $set = db()->prepare('UPDATE mail_pull_rows SET st = ? WHERE id = ? AND st = 0');
        foreach ($q->fetchAll() as $x) {
            $e = (string)$x['email']; $h0 = $had; $co = mpl_co($k, $e); if (!$co) { $gone++; $by[(int)$x['id']] = [3, 0]; $set->execute([4, (int)$x['id']]); continue; } $nm = $x['name'] !== '' ? (string)$x['name'] : $e; $ph = (string)$x['phone']; $d = mpl_x($x); $nt = mpl_note($d);
            if ($k === 'v') {
                $c = db()->prepare('SELECT 1 FROM vendor_contacts WHERE workspace_id = ? AND vendor_id = ? AND LOWER(TRIM(email)) = ? LIMIT 1'); $c->execute([$wid, $co[0], $e]);
                if ($c->fetchColumn()) $had++; else { db()->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, linkedin, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$co[0], $wid, $nm, $x['title'] ?: null, $e, $ph ?: null, $d['li'] ?? null, trim(t('أُضيف من البريد.') . "\n" . $nt)]); $n++; }
            } else {
                $p = ['name' => $nm, 'company' => $co[1], 'title' => $x['title'], 'email' => $e, 'phone' => $ph, 'both' => 1];
                try { try { $l = ms_lead_add($p); } catch (RuntimeException $z) { if ($ph === '') throw $z; $l = ms_lead_add(['phone' => ''] + $p); } // رقم مسجّل لغيره: قد يكون رقم الشركة
                    if (empty($l['merged'])) { db()->prepare('UPDATE crm_leads SET company_id = ? WHERE id = ? AND workspace_id = ? AND company_id IS NULL')->execute([$co[0], (int)$l['id'], $wid]); if (!empty($d['li']) || !empty($d['country'])) db()->prepare('UPDATE crm_leads SET linkedin = COALESCE(NULLIF(linkedin, \'\'), ?), country = COALESCE(NULLIF(country, \'\'), ?) WHERE id = ? AND workspace_id = ?')->execute([$d['li'] ?? null, $d['country'] ?? null, (int)$l['id'], $wid]); if ($nt !== '') crm_act_add((int)$l['id'], 'note', $nt); $n++; } else $had++;
                } catch (RuntimeException $z) { $had++; }
            }
            $set->execute([1, (int)$x['id']]); $by[(int)$x['id']] = [$had > $h0 ? 2 : 1, $k === 'v' && ($rk[$co[0]] ?? $rk[$co[0]] = mpl_rmok($wid, (int)$co[0])) ? 1 : 0]; // حالة كل شخص، لتتحدث القائمة في مكانها
        }
    } finally { ai_unlock('mpl_add', $wid); }
    if ($n) log_activity($k === 'v' ? 'vendors.contact' : 'crm.lead_add', t('الربط بالسحب') . ' · ' . $n); $q = db()->prepare('SELECT COUNT(*) FROM mail_pull_rows WHERE pull_id = ? AND st = 0'); $q->execute([$id]); return ['n' => $n, 'had' => $had, 'gone' => $gone, 'left' => (int)$q->fetchColumn(), 'by' => (object)$by];
}
/** من يعدّل ملف الشركة: الموردون بصلاحية تعديلهم، والمستهدفة لصاحبها أو لمدير العملاء */
/** يحذف أشخاص الشركة من أضافها أو من يدير الموردين، كما في صفحة الموردين */
function mpl_rmok(int $wid, int $vid): bool
{
    if (!can('vendors.edit')) return false; $q = db()->prepare('SELECT created_by FROM vendors WHERE id = ? AND workspace_id = ?'); $q->execute([$vid, $wid]); $o = $q->fetchColumn(); return $o !== false && (can('vendors.manage') || (int)$o === (int)(current_user()['id'] ?? -1));
}
/** إزالة شخص واحد من الموردين: من أُضيف من هذه المراجعة (row)، أو مسجّل برقمه (cid). ويعود إلى المراجعة إن كان منها */
function mpl_rm(int $id, array $p): array
{
    $r = mpl_get($id); $wid = (int)ws('id'); $no = t('هذا الشخص لم يعد موجودًا.'); if ($r['kind'] !== 'v') throw new RuntimeException(t('طلب غير صحيح.')); $row = (int)in_str($p, 'row', 10); $cid = (int)in_str($p, 'cid', 10);
    if ($row) { $q = db()->prepare('SELECT email FROM mail_pull_rows WHERE id = ? AND pull_id = ? AND st = 1'); $q->execute([$row, $id]); $e = (string)$q->fetchColumn(); $co = $e !== '' ? mpl_co('v', $e) : null; if (!$co) throw new RuntimeException($no); $q = db()->prepare('SELECT id, vendor_id, email FROM vendor_contacts WHERE workspace_id = ? AND vendor_id = ? AND LOWER(TRIM(email)) = ? ORDER BY id DESC LIMIT 1'); $q->execute([$wid, $co[0], $e]); }
    else { $q = db()->prepare('SELECT id, vendor_id, email FROM vendor_contacts WHERE id = ? AND workspace_id = ?'); $q->execute([$cid, $wid]); }
    $c = $q->fetch(); if ($c && !mpl_rmok($wid, (int)$c['vendor_id'])) throw new RuntimeException(t('يحذف أشخاص الشركة من أضافها أو من يدير الموردين فقط.')); if (!$c && !$row) throw new RuntimeException($no);
    if ($c) { if (!vendors_trash_person($wid, (int)$c['id'], (int)(current_user()['id'] ?? 0))) throw new RuntimeException($no); log_activity('vendors.contact_del', '#' . (int)$c['vendor_id'] . ' · ' . (int)$c['id']); $e = mb_strtolower(trim((string)$c['email'])); }
    $q = db()->prepare('UPDATE mail_pull_rows SET st = 0 WHERE pull_id = ? AND st = 1 AND email = ?'); $q->execute([$id, $e]); return ['back' => $q->rowCount() ? 1 : 0];
}
/** المسجّلون الآن في الموردين والموزعين، تحت شركاتهم */
function mpl_reged(int $id, array $g): array
{
    $r = mpl_get($id); if ($r['kind'] !== 'v') throw new RuntimeException(t('طلب غير صحيح.')); $wid = (int)ws('id'); $s = trim(in_str($g, 'q', 80)); $off = max(0, min(100000, (int)in_str($g, 'off', 6))); $co = (int)in_str($g, 'co', 10); $w = 'c.workspace_id = ? AND v.workspace_id = ?'; $a = [$wid, $wid];
    if ($s !== '') { $w .= ' AND (c.email LIKE ? OR c.name LIKE ? OR v.name LIKE ?)'; $k = '%' . addcslashes($s, '%_\\') . '%'; array_push($a, $k, $k, $k); }
    $ppl = function (int $c, int $o, int $n) use ($w, $a): array { $q = db()->prepare("SELECT c.id, c.name, c.title, c.email, c.phone FROM vendor_contacts c JOIN vendors v ON v.id = c.vendor_id WHERE $w AND c.vendor_id = ? ORDER BY c.name, c.id LIMIT $o, $n"); $q->execute(array_merge($a, [$c])); return array_map(function ($x) { return ['i' => (int)$x['id'], 'n' => (string)$x['name'], 'e' => (string)$x['email'], 't' => (string)$x['title'], 'p' => (string)$x['phone']]; }, $q->fetchAll()); };
    if ($co) return ['p' => $ppl($co, $off, 200)];
    $q = db()->prepare("SELECT v.id, MAX(v.name) nm, COUNT(*) n FROM vendor_contacts c JOIN vendors v ON v.id = c.vendor_id WHERE $w GROUP BY v.id ORDER BY nm, v.id LIMIT $off, 13"); $q->execute($a); $l = $q->fetchAll(); $o = ['more' => count($l) > 12, 'l' => []];
    foreach (array_slice($l, 0, 12) as $c) $o['l'][] = ['i' => (int)$c['id'], 'n' => (string)$c['nm'], 'c' => (int)$c['n'], 'u' => url('vendors') . '#v=' . (int)$c['id'], 'ok' => mpl_rmok($wid, (int)$c['id']) ? 1 : 0, 'p' => $ppl((int)$c['id'], 0, 30)]; return $o;
}
function mpl_regok(string $k, int $co): bool
{
    if ($k === 'v') return can('vendors.edit'); if (can('crm.manage')) return true; $q = db()->prepare('SELECT owner_id FROM crm_companies WHERE id = ? AND workspace_id = ?'); $q->execute([$co, (int)ws('id')]); $o = $q->fetchColumn(); return $o !== false && (int)$o === (int)(current_user()['id'] ?? 0);
}
/** يحفظ السجل التجاري والرقم الضريبي في ملف الشركة، دون مسح ما كُتب فيه */
function mpl_regsave(int $id, int $co): array
{
    $r = mpl_get($id); $g = mpl_reg($r, $co); if (!$g) throw new RuntimeException(t('لا توجد أرقام لحفظها.')); if (!mpl_regok((string)$r['kind'], $co)) throw new RuntimeException(t('ليست لديك صلاحية الإضافة إلى هذه القائمة.')); $wid = (int)ws('id'); [$tb, $cl, $mx] = $r['kind'] === 'v' ? ['vendors', 'notes', 5000] : ['crm_companies', 'about', 500]; $q = db()->prepare("SELECT $cl FROM $tb WHERE id = ? AND workspace_id = ?"); $q->execute([$co, $wid]); $o = $q->fetchColumn(); if ($o === false) throw new RuntimeException(t('لم نجد هذه الشركة.'));
    $a = []; foreach (['cr' => t('السجل التجاري'), 'vat' => t('الرقم الضريبي')] as $k => $n) if (isset($g[$k]) && strpos((string)$o, $g[$k]) === false) $a[] = $n . ': ' . $g[$k]; $v = trim($o . "\n" . implode("\n", $a)); if (mb_strlen($v) > $mx) throw new RuntimeException(t('خانة الملاحظات ممتلئة. احذف منها شيئًا ثم أعد المحاولة.')); if ($a) { db()->prepare("UPDATE $tb SET $cl = ? WHERE id = ? AND workspace_id = ?")->execute([$v, $co, $wid]); log_activity($r['kind'] === 'v' ? 'vendors.update' : 'crm.company_edit', '#' . $co); } return ['n' => count($a)];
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
    if (setting('mail_pull_db', '') === '') return ''; mpl_db(); $old = time() - MPL_KEEP * 86400; $pdo = db(); $n = 0; $t0 = time();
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
        'pr' => t('نقرأ آخر رسائل كل شخص ومرفقاتها بقواعد ثابتة دون ذكاء اصطناعي، ونحفظ بيانات الاتصال وحدها. لا نحفظ نصوص الرسائل ولا الملفات، وتُحذف المراجعة بعد 30 يومًا.'), 'shr' => t('السماح لزملائي أصحاب الصلاحية بفتح هذه المراجعة'), 'shp' => t('بريدك شخصي، فلا يراها غيرك ما لم تسمح.'), 'shs' => t('هذا بريد مشترك، فيفتح المراجعة كل من له الصلاحية.'), 'go' => t('بدء السحب'), 'ca' => t('إلغاء'), 'cl' => t('إغلاق'), 'st' => t('بدأ السحب في الخلفية. يمكنك متابعة عملك، وسيصلك تنبيه عند اكتماله.'), 'run' => t('جارٍ السحب'), 'sig' => t('نقرأ التوقيعات والمرفقات والدعوات'), 'seen' => t('رسائل فُحصت: %s'), 'dn' => t('اكتمل السحب. ينتظر مراجعتك: %s'), 'dn0' => t('اكتمل السحب، ولا أشخاص جدد.'),
        'rs' => t('السحب: %s'), 'by' => t('بدأه %s'), 'tn' => t('ينتظرون المراجعة: %s'), 'ta' => t('أُضيف: %s'), 'th' => t('مسجّلون من قبل: %s'), 't0' => t('لا أشخاص بانتظار المراجعة'), 'r0' => t('لا مراجعات بعد'), 'r1' => t('ابدأ سحبًا من الموردين أو الشركات المستهدفة، وستظهر نتيجته هنا للمراجعة.'), 'bk' => t('كل المراجعات'), 'q' => t('ابحث باسم شخص أو شركة أو بريد'), 'all' => t('تحديد الكل'), 'sg' => t('المقترحون فقط'), 'no' => t('إلغاء التحديد'), 'sel' => t('المحدد: %1$s من %2$s'), 'add' => t('إضافة المحددين'), 'ad1' => t('جارٍ الإضافة: %1$s من %2$s'), 'hd' => t('إخفاء المحددين'), 'hq' => t('إخفاء المحددين؟ العدد: %s. لن يُقترحوا في السحب القادم، وتجدهم تحت شركاتهم في قسم المخفيين.'), 'ho' => t('إخفاء'), 'hk' => t('أُخفي أشخاص: %s. تجدهم تحت شركاتهم في قسم المخفيين.'), 'okn' => t('أُضيف أشخاص: %s'), 'okh' => t('مسجّلون من قبل: %s'), 'okg' => t('شركات لم تعد في القائمة: %s'),
        'ck' => t('تحديد كل أشخاص %s'), 'co' => t('فتح الشركة'), 'cn' => t('الأشخاص: %s'), 'mo' => t('عرض بقية أشخاص الشركة'), 'pg' => t('تحميل شركات أخرى'), 'in' => t('راسلك: %s'), 'ou' => t('راسلته: %s'), 'cc' => t('في نسخة: %s'), 'l' => t('آخر رسالة %s'), 'gn' => t('بريد قسم'), 'on' => t('وارد مرة واحدة'), 'du' => t('قد يكون مكررًا: %s'), 'x' => t('لا نتائج لهذا البحث.'), 'fin' => t('انتهت المراجعة. لا أشخاص بانتظارك هنا.'), 'sgp' => t('حددنا من راسلته أو راسلك أكثر من مرة. لا نحدد من يبدو مكررًا أو راسلك مرة واحدة، فراجعه قبل إضافته.'), 'via' => ['txt' => t('ذُكر في رسالة'), 'fwd' => t('من رسالة معاد توجيهها'), 'int' => t('عرّفك به %s'), 'ooo' => t('بديل %s أثناء غيابه'), 'rep' => t('حلّ مكان %s'), 'new' => t('البريد الجديد بدل %s'), 'vcf' => t('من بطاقة اتصال مرفقة'), 'doc' => t('من مستند مرفق'), 'meet' => t('من دعوة اجتماع'), 'img' => t('من صورة مرفقة'), 'qr' => t('من رمز QR'), 'con' => t('من جهات اتصال Outlook')], 'im' => t('قُرئ من صورة، فراجعه'), 'ct' => t('جهات اتصال Outlook'), 'ctd' => t('إذن قراءة فقط، نأخذ منها من يعمل في شركات قائمتك.'), 'cta' => t('السماح'), 'cto' => t('إيقاف'), 'lf' => t('غادر الشركة'), 'nw' => t('بريده الجديد: %s'), 'xl' => ['off' => t('المكتب'), 'ext' => t('التحويلة'), 'fax' => t('الفاكس'), 'wa' => t('واتساب')], 'cr' => t('السجل التجاري'), 'vat' => t('الرقم الضريبي'), 'rs2' => t('حفظ في ملف الشركة'), 'rok' => t('حُفظ في ملف الشركة.'), 'vt' => t('تكرر في %s رسائل'), 'del' => t('حذف المراجعة'), 'delq' => t('حذف هذه المراجعة؟ من أُضيفوا يبقون في مكانهم.'), 'stp' => t('إيقاف السحب'), 'stq' => t('إيقاف السحب وحذف نتيجته؟'), 're' => t('إعادة المحاولة'), 'a1' => t('إضافة'), 'ad' => t('أُضيف'), 'hd1' => t('مسجّل من قبل'), 'gn1' => t('الشركة لم تعد في القائمة'), 'rm' => t('إزالة'), 'rm2' => t('إزالة %s من الموردين'), 'rmq' => t('إزالة %s من الموردين؟ يُنقل إلى المحذوفات في صفحة الموردين، ويمكنك استعادته منها.'), 'rmk' => t('أُزيل من الموردين. تجده في محذوفات صفحة الموردين.'), 'tw' => t('بانتظار المراجعة'), 'tr' => t('في الموردين'), 'rp' => t('كل الأشخاص المسجّلين الآن في ملفات الموردين والموزعين.'), 'rno' => t('يزيل أشخاص هذه الشركة من أضافها أو من يدير الموردين.'), 'h1' => t('إخفاء %s'), 'hs' => t('المخفيون (%s)'), 'sw' => t('إظهار'), 'sw2' => t('إظهار %s مرة أخرى'), 'swa' => t('إظهار الكل'), 're0' => t('لا أشخاص مسجّلين في الموردين بعد')];
}
