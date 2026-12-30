<?php
/**
 * نظام النماذج (بديل نماذج جوجل): عدة نماذج لكل شركة، لكل نموذج أسئلته وإعداداته وردوده.
 * النماذج نفسها محفوظة في الإعدادات (frm_list_<wid>)، والردود في جدول frm_responses.
 * الرابط العام: index.php?p=lead_form&w=ID&t=TOKEN&f=FORM_ID
 */

function frm_raw(int $wid): array
{
    $l = json_decode((string)setting('frm_list_' . $wid, ''), true);
    return is_array($l) ? array_values(array_filter($l, function ($f) { return is_array($f) && !empty($f['id']); })) : [];
}
/** النماذج الحالية (المحذوفة لا تظهر) */
function frm_all(int $wid): array { return array_values(array_filter(frm_raw($wid), function ($f) { return empty($f['del']); })); }
/** النماذج المحذوفة، ويمكن استعادتها مع ردودها */
function frm_deleted(int $wid): array { return array_values(array_filter(frm_raw($wid), function ($f) { return !empty($f['del']); })); }

function frm_get(int $wid, string $id): ?array
{
    if ($id !== '') foreach (frm_all($wid) as $f) if ((string)$f['id'] === $id) return frm_norm($f);
    return null;
}

/** تعديل القائمة تحت قفل مع قراءة القيمة الحالية من القاعدة: حفظ نموذجين معًا لا يُضيّع أحدهما */
function frm_edit_list(int $wid, callable $fn): void
{
    setting_json_edit('frm_list_' . $wid, function (array $cur) use ($fn) {
        $new = array_values($fn(array_values(array_filter($cur, 'is_array'))));
        if (strlen(json_encode($new, JSON_UNESCAPED_UNICODE)) > 2000000) throw new CrmException(t('امتلأت مساحة النماذج. احذف نموذجًا قديمًا نهائيًا أو قلّل عدد الأسئلة، ثم احفظ مرة أخرى.')); // قائمة النماذج كلها في إعداد واحد يُقرأ مع كل زيارة عامة، فلا نتركها تكبر بلا حد
        return $new;
    });
}

/** $rev: رقم النسخة التي فتحها المستخدم. لو حفظ غيره بعدها يرمي CrmException برمز 409 */
function frm_put(int $wid, array $f, ?int $rev = null): array
{
    $f = frm_norm($f); $f['updated'] = time(); $f['by'] = (int)(current_user()['id'] ?? 0); unset($f['del']);
    $reset = 0; $old = null;
    frm_edit_list($wid, function (array $all) use (&$f, $rev, &$reset, &$old) {
        foreach ($all as $i => $x) if ((string)($x['id'] ?? '') === $f['id']) {
            if (!empty($x['del'])) throw new CrmException(t('حُذف هذا النموذج. استعده من صفحة النماذج أولًا.'));
            if ($rev !== null && (int)($x['rev'] ?? 0) !== $rev) throw new CrmException(t('حفظ شخص آخر تعديلًا على هذا النموذج بعد أن فتحته.'), 409);
            $sg = function (array $q) { return json_encode(array_map(function ($z) { return [$z['k'], $z['t'], $z['if'] ?? 0]; }, $q)); }; if ($sg(frm_norm($x)['q']) !== $sg($f['q'])) $reset = 1;
            $old = $x; $f['rev'] = (int)($x['rev'] ?? 0) + 1; $all[$i] = $f; return $all;
        }
        if (count(array_filter($all, function ($x) { return empty($x['del']); })) >= 100) throw new CrmException(t('وصلت إلى الحد الأقصى وهو 100 نموذج.'));
        $f['rev'] = 1; $all[] = $f; return $all;
    });
    if ($old) frm_rev_keep($wid, frm_norm($old), $f);
    // تغيّرت الأسئلة أو ترتيبها أو شروطها: عدّ «أين يتوقف الزائر» يبدأ من جديد، فلا يُقارن سؤال جديد بزوار لم يروه
    if ($reset) try { frm_qhits_db(); db()->prepare('DELETE FROM frm_qhits WHERE workspace_id = ? AND form_id = ?')->execute([$wid, $f['id']]); } catch (Throwable $e) { error_log('frm qreset: ' . $e->getMessage()); }
    return $f;
}

/** ما يُحفظ في النسخة: المحتوى والإعدادات، بلا الحالة والمالك */
function frm_rev_body(array $f): array { return array_diff_key($f, array_flip(['id', 'rev', 'updated', 'by', 'on', 'new', 'owner', 'created', 'tpl', 'del'])); }
/** النسخة التي حلّ محلها الحفظ: آخر 10 لكل نموذج. فشلها لا يمنع الحفظ */
function frm_rev_keep(int $wid, array $old, array $new): void
{
    if (json_encode(frm_rev_body($old)) === json_encode(frm_rev_body($new)) || (!$old['q'] && trim((string)$old['desc']) === '')) return;
    try {
        db()->prepare('INSERT INTO frm_revs (workspace_id, form_id, user_id, data, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $old['id'], (int)($old['by'] ?? 0) ?: null, json_encode(frm_rev_body($old), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), gmdate('Y-m-d H:i:s', (int)$old['updated'])]);
        $q = db()->prepare('SELECT id FROM frm_revs WHERE workspace_id = ? AND form_id = ? ORDER BY id DESC LIMIT 1 OFFSET 10'); $q->execute([$wid, $old['id']]);
        if ($m = (int)$q->fetchColumn()) db()->prepare('DELETE FROM frm_revs WHERE workspace_id = ? AND form_id = ? AND id <= ?')->execute([$wid, $old['id'], $m]);
    } catch (Throwable $e) { error_log('frm rev: ' . $e->getMessage()); }
}
/** @return array<int, array{id:int,user_id:?int,created_at:string,d:array}> الأحدث أولًا */
function frm_revs(int $wid, string $fid): array
{
    try { $q = db()->prepare('SELECT id, user_id, data, created_at FROM frm_revs WHERE workspace_id = ? AND form_id = ? ORDER BY id DESC LIMIT 10'); $q->execute([$wid, $fid]); return array_map(function ($r) { $r['d'] = json_decode((string)$r['data'], true) ?: []; unset($r['data']); return $r; }, $q->fetchAll(PDO::FETCH_ASSOC)); }
    catch (Throwable $e) { error_log('frm revs: ' . $e->getMessage()); return []; }
}
/** أسماء ما تغيّر بين نسختين، لسجل النشاط. $names: أسماء المستخدمين */
function frm_changes(array $a, array $b, array $names): string
{
    $o = []; $add = function (array $x) use (&$o) { $o[] = note_list($x, ''); };
    $ft = function ($x, $y): array { $c = function ($v) { $v = (string)$v; return $v === '' ? '—' : note_raw(mb_substr($v, 0, 80)); }; return [': ', note('من %s إلى %s', $c($x), $c($y))]; };
    foreach (['title' => 'العنوان', 'limit' => 'أقصى عدد للردود', 'close_at' => 'تاريخ الإغلاق'] as $k => $l) if ((string)($a[$k] ?? '') !== (string)($b[$k] ?? '')) $add(array_merge([note($l)], $ft($a[$k] ?? '', $b[$k] ?? '')));
    if ((int)$a['owner'] !== (int)$b['owner']) $add(array_merge([note('مالك النموذج')], $ft($names[(int)$a['owner']] ?? '', $names[(int)$b['owner']] ?? '')));
    foreach (['on' => 'استقبال الردود', 'lead' => 'إضافة المُرسِل إلى العملاء', 'nm' => 'بريد عند وصول رد', 'cf' => 'رسالة تأكيد للمُرسِل'] as $k => $l) if (empty($a[$k]) !== empty($b[$k])) $add([note($l), ': ', note(empty($b[$k]) ? 'أُوقف' : 'فُعّل')]);
    foreach (['desc' => 'الوصف', 'thanks' => 'رسالة الشكر', 'color' => 'اللون', 'nt' => 'من يصله التنبيه'] as $k => $l) if (($a[$k] ?? '') != ($b[$k] ?? '')) $add([note($l)]);
    if ($a['q'] != $b['q']) $add([count($a['q']) === count($b['q']) ? note('الأسئلة') : note('الأسئلة: من %s إلى %s', count($a['q']), count($b['q']))]);
    return $o ? note_list($o) : '';
}

/** نموذج الموقع: ما يفتحه الرابط القديم (بلا f). يُثبَّت على أول نموذج مرة واحدة، فلا ينتقل بصمت إلى نموذج آخر عند حذفه أو ترتيب القائمة */
function frm_site_id(int $wid): string
{
    $s = (string)setting('frm_site_' . $wid, ''); if ($s !== '') return $s;
    $a = frm_all($wid); if (!$a) return '';
    save_setting('frm_site_' . $wid, (string)$a[0]['id']); return (string)$a[0]['id'];
}
/** حذف مؤقت: الردود والملفات تبقى، ويمكن الاستعادة */
function frm_delete(int $wid, string $id): void
{
    frm_site_id($wid); // قبل الحذف: لو كان هو نموذج الموقع يتوقف رابطه بدل أن يفتح غيره
    frm_edit_list($wid, function (array $all) use ($id) { foreach ($all as $i => $x) if ((string)($x['id'] ?? '') === $id) $all[$i]['del'] = time(); return $all; });
}
function frm_restore(int $wid, string $id): bool
{
    $hit = false; frm_edit_list($wid, function (array $all) use ($id, &$hit) { foreach ($all as $i => $x) if ((string)($x['id'] ?? '') === $id) { unset($all[$i]['del']); $hit = true; } return $all; });
    return $hit;
}
/** حذف نهائي للنموذج المحذوف: الردود والملفات المرفوعة معه */
function frm_purge(int $wid, string $id): ?int
{
    // القائمة أولًا وتحت قفلها: زميل استعاده قبلنا يبقى له نموذجه بردوده كاملة، ومن يستعيده بعدنا يُخبَر أنه حُذف
    $hit = false; frm_edit_list($wid, function (array $all) use ($id, &$hit) { return array_filter($all, function ($x) use ($id, &$hit) { if ((string)($x['id'] ?? '') !== $id || empty($x['del'])) return true; $hit = true; return false; }); }); if (!$hit) return null;
    frm_db(); $st = db()->prepare('SELECT answers FROM frm_responses WHERE workspace_id = ? AND form_id = ?'); $st->execute([$wid, $id]); $fs = [];
    while (($a = $st->fetchColumn()) !== false) if (preg_match_all('/\b([a-f0-9]{32}\.[a-z0-9]{2,5})\b/', (string)$a, $m)) foreach ($m[1] as $fn) $fs[$fn] = 1;
    $d = db()->prepare('DELETE FROM frm_responses WHERE workspace_id = ? AND form_id = ?'); $d->execute([$wid, $id]);
    try { frm_hits_db(); db()->prepare('DELETE FROM frm_hits WHERE workspace_id = ? AND form_id = ?')->execute([$wid, $id]); frm_qhits_db(); db()->prepare('DELETE FROM frm_qhits WHERE workspace_id = ? AND form_id = ?')->execute([$wid, $id]); db()->prepare('DELETE FROM frm_revs WHERE workspace_id = ? AND form_id = ?')->execute([$wid, $id]); } catch (Throwable $e) {}
    if ($fs) try { foreach (array_chunk(array_keys($fs), 200) as $c) db()->prepare('DELETE FROM frm_files WHERE workspace_id = ? AND name IN (' . rtrim(str_repeat('?,', count($c)), ',') . ')')->execute(array_merge([$wid], $c)); } catch (Throwable $e) {}
    foreach ($fs as $fn => $_) { $p = UPLOADS_DIR . '/forms/' . $wid . '/' . $fn; if (is_file($p)) @unlink($p); }
    return $d->rowCount();
}

/** القيم الافتراضية لكل نموذج */
function frm_norm(array $f): array
{
    $f += ['id' => 'f' . bin2hex(random_bytes(4)), 'title' => '', 'desc' => '', 'color' => '#078248', 'thanks' => '', 'on' => 1,
        'contact' => 'req', 'company' => 0, 'message' => 0, 'book' => 0, 'lead' => 1, 'limit' => 0, 'close_at' => '', 'notify' => 1, 'nt' => [], 'nm' => 0, 'cf' => 0, 'owner' => 0, 'bk_days' => [0, 1, 2, 3, 4], 'bk_from' => '10:00', 'bk_to' => '17:00', 'bk_len' => 30, 'bk_ahead' => 14, 'bk_notice' => 3, 'q' => [], 'rev' => 0, 'created' => time(), 'updated' => time()];
    if (!preg_match('/^[A-Za-z0-9]{1,20}$/', (string)$f['id'])) $f['id'] = 'f' . bin2hex(random_bytes(4)); // المعرّف يدخل في الروابط والاستعلامات
    if (!preg_match('/^#[0-9a-f]{6}$/i', (string)$f['color'])) $f['color'] = '#078248';
    if (!in_array($f['contact'], ['req', 'opt', 'off'], true)) $f['contact'] = 'req';
    $f['nt'] = array_values(array_unique(array_filter(array_map('intval', array_filter((array)$f['nt'], 'is_scalar')))));
    $f['q'] = cap_questions(['questions' => (array)$f['q']]);
    if (!empty($f['book'])) { // الحجز القديم كمفتاح يتحول إلى سؤال «موعد»
        $has = false; foreach ($f['q'] as $qq) if ($qq['t'] === 'slot') $has = true;
        if (!$has) $f['q'] = cap_questions(['questions' => array_merge($f['q'], [['q' => t('احجز موعدًا'), 't' => 'slot', 'r' => false, 'h' => '', 'b' => ['d' => $f['bk_days'], 'f' => $f['bk_from'], 'to' => $f['bk_to'], 'len' => $f['bk_len'], 'ah' => $f['bk_ahead'], 'nt' => $f['bk_notice']]]])]);
        $f['book'] = 0;
    }
    return $f;
}

function frm_url(int $wid, string $id): string
{
    return crm_form_url() . '&f=' . rawurlencode($id);
}

function frm_db(): void
{
    static $ok = false; if ($ok) return;
    try { db()->query('SELECT 1 FROM frm_responses LIMIT 1'); $ok = true; return; } catch (Throwable $e) {} // CREATE يُنهي أي معاملة مفتوحة، فلا نشغّله إلا عند الحاجة
    db()->exec('CREATE TABLE IF NOT EXISTS frm_responses (
        id INT AUTO_INCREMENT PRIMARY KEY, workspace_id INT NOT NULL, form_id VARCHAR(20) NOT NULL, lead_id INT NULL,
        answers MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, done TINYINT(1) NOT NULL DEFAULT 0, deleted_at DATETIME NULL,
        INDEX (workspace_id, form_id, created_at), INDEX fr_list (workspace_id, form_id, deleted_at, id)) DEFAULT CHARSET=utf8mb4');
    $ok = true;
}

/** الإجابات بأسماء الأسئلة، و _k يربط كل سؤال بمعرّفه الثابت فلا تنفصل ردوده لو تغيّر نصه. الخطأ يصل إلى من ناداها: لا نقول للزائر «وصلنا ردك» وهو لم يُحفظ. */
function frm_add_response(int $wid, string $fid, ?int $leadId, array $answers, array $keys = []): int
{
    frm_db(); if ($keys) $answers['_k'] = $keys;
    db()->prepare('INSERT INTO frm_responses (workspace_id, form_id, lead_id, answers) VALUES (?, ?, ?, ?)')->execute([$wid, $fid, $leadId ?: null, json_encode($answers, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    $id = (int)db()->lastInsertId();
    foreach ($answers as $v) if (is_string($v) && preg_match('/ — \S+&file=\d+\/([a-f0-9]{32}\.[a-z0-9]{2,5})$/', $v, $m)) try { db()->prepare('INSERT IGNORE INTO frm_files (name, workspace_id, response_id) VALUES (?, ?, ?)')->execute([$m[1], $wid, $id]); } catch (Throwable $e) { error_log('frm file: ' . $e->getMessage()); }
    return $id;
}

/** تنبيه في الجرس لمن اختارهم صاحب النموذج (لا أحد افتراضيًا). بلا إجابات، ولمن ما زال يرى قسم العملاء فقط. فشله لا يُسقط الرد */
function frm_notify(array $f, int $leadId): void
{
    if (empty($f['nt'])) return;
    try { $ok = array_map('intval', array_column(crm_members(), 'id')); foreach (array_intersect($f['nt'], $ok) as $u) crm_notify((int)$u, $leadId ?: null, 'form', ['رد جديد على النموذج «%s»', (string)$f['title']]); }
    catch (Throwable $e) { error_log('frm notify: ' . $e->getMessage()); }
}
/** بريد بعد رد جديد: لمن اختيروا للتنبيه (nm) وللمُرسِل (cf). كلاهما مغلق افتراضيًا، بلا أي إجابات، وبحد 200 رسالة في اليوم للشركة. يُرسل بعد انتهاء رد الصفحة فلا ينتظره الزائر */
function frm_mails(int $wid, array $f, string $email): void
{
    try {
        $out = []; $ti = (string)$f['title']; $day = 0; $ws = (string)ws('name'); $box = function (string $h) { return '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '">' . $h . '</div>'; };
        if (!empty($f['nm']) && $f['nt']) { $u = base_url() . '/' . url('forms', ['id' => $f['id']]) . '#fm-res';
            foreach (crm_members() as $m) if (in_array((int)$m['id'], $f['nt'], true)) $out[] = [(string)$m['email'], t('رد جديد على النموذج «%s»', $ti), $box('<p>' . e(t('وصل رد جديد على النموذج «%s».', $ti)) . '</p><p><a href="' . e($u) . '" style="display:inline-block;background:#078248;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none">' . e(t('فتح الردود')) . '</a></p>')]; }
        if (!empty($f['cf']) && filter_var($email, FILTER_VALIDATE_EMAIL) && !throttle_count('frmcf', $wid . '|' . $f['id'] . '|' . $email, 1440)) { throttle_hit('frmcf', $wid . '|' . $f['id'] . '|' . $email); // رسالة واحدة في اليوم للعنوان نفسه: الرابط عام وقد يكتب أحدهم بريد غيره
            $out[] = [$email, t('وصلنا ردك: %s', $ti), $box('<p>' . nl2br(e(trim((string)$f['thanks']) ?: t('شكرًا لك. وصلنا ردك.'))) . '</p><p style="color:#5C6862;font-size:13px">' . e(t('وصلتك هذه الرسالة لأن بريدك كُتب في النموذج «%s» لدى %s. إن لم تكن أنت، فتجاهلها.', $ti, $ws)) . '</p>')]; }
        $day = $out ? throttle_count('frmday', (string)$wid, 1440) : 0; $out = array_slice($out, 0, max(0, 200 - $day)); if (!$out) return; foreach ($out as $_) throttle_hit('frmday', (string)$wid);
        register_shutdown_function(function () use ($out, $wid) { response_finish(); ai_as_workspace($wid, function () use ($out, $wid) { foreach ($out as [$to, $s, $h]) try { send_mail($to, $s, $h, null, $wid); } catch (Throwable $e) { error_log('frm mail: ' . str_replace($to, '…', $e->getMessage())); } }); });
    } catch (Throwable $e) { error_log('frm mails: ' . $e->getMessage()); }
}

function frm_count(int $wid, string $fid): int
{
    try { frm_db(); $s = db()->prepare('SELECT COUNT(*) FROM frm_responses WHERE workspace_id = ? AND form_id = ? AND deleted_at IS NULL'); $s->execute([$wid, $fid]); return (int)$s->fetchColumn(); }
    catch (Throwable $e) { error_log('frm count: ' . $e->getMessage()); return 0; }
}
/** عدّاد يومي للنموذج: فُتح (v) وبدأ التعبئة (s) وأُرسل (d). أعداد فقط، بلا أي بيانات عن الزائر. */
function frm_hits_db(): void
{
    static $ok = false; if ($ok) return;
    try { db()->query('SELECT 1 FROM frm_hits LIMIT 1'); } catch (Throwable $e) { db()->exec('CREATE TABLE IF NOT EXISTS frm_hits (workspace_id INT NOT NULL, form_id VARCHAR(20) NOT NULL, day DATE NOT NULL, v INT UNSIGNED NOT NULL DEFAULT 0, s INT UNSIGNED NOT NULL DEFAULT 0, d INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (workspace_id, form_id, day)) DEFAULT CHARSET=utf8mb4'); }
    $ok = true;
}
function frm_hit(int $wid, string $fid, string $k): void
{
    if (!in_array($k, ['v', 's', 'd'], true)) return;
    try { frm_hits_db(); db()->prepare("INSERT INTO frm_hits (workspace_id, form_id, day, $k) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE $k = $k + 1")->execute([$wid, $fid, fmt_date(gmdate('Y-m-d H:i:s'), 'Y-m-d')]); }
    catch (Throwable $e) { error_log('frm hit: ' . $e->getMessage()); }
}
/** لكل سؤال: كم زائرًا أجابه، و _s عدد من أجاب عن سؤال واحد على الأقل. أعداد فقط بلا إجابات */
function frm_qhits_db(): void
{
    static $ok = false; if ($ok) return;
    try { db()->query('SELECT 1 FROM frm_qhits LIMIT 1'); } catch (Throwable $e) { db()->exec('CREATE TABLE IF NOT EXISTS frm_qhits (workspace_id INT NOT NULL, form_id VARCHAR(20) NOT NULL, qk VARCHAR(12) NOT NULL, n INT UNSIGNED NOT NULL DEFAULT 0, since DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (workspace_id, form_id, qk)) DEFAULT CHARSET=utf8mb4'); }
    $ok = true;
}
function frm_qhit(int $wid, array $f, array $ks, bool $first): void
{
    $ks = array_values(array_unique(array_intersect(array_column($f['q'], 'k'), $ks))); if (!$ks) return; if ($first) $ks[] = '_s';
    try { frm_qhits_db(); $st = db()->prepare('INSERT INTO frm_qhits (workspace_id, form_id, qk, n) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE n = n + 1'); foreach ($ks as $k) $st->execute([$wid, (string)$f['id'], $k]); }
    catch (Throwable $e) { error_log('frm qhit: ' . $e->getMessage()); }
}
/** @return array{n:int,since:string,q:array<string,int>}|null */
function frm_qhits(int $wid, string $fid): ?array
{
    try { frm_qhits_db(); $st = db()->prepare('SELECT qk, n, since FROM frm_qhits WHERE workspace_id = ? AND form_id = ?'); $st->execute([$wid, $fid]); $r = array_column($st->fetchAll(), null, 'qk'); } catch (Throwable $e) { return null; }
    if (empty($r['_s']['n'])) return null; $n = (int)$r['_s']['n']; $q = []; foreach ($r as $k => $x) if ($k !== '_s') $q[(string)$k] = min($n, (int)$x['n']);
    return ['n' => $n, 'since' => (string)$r['_s']['since'], 'q' => $q];
}
/** حد العدّ: 40 في الساعة لكل عنوان، بمفتاح مجزّأ مستقل عن حد الإرسال */
function frm_hit_ok(int $wid, string $p = 'h:'): bool
{
    try { $k = $p . substr(hash_hmac('sha256', client_ip(), (string)setting('crm_form_token_' . $wid, '')), 0, 40); $q = db()->prepare('SELECT COUNT(*) FROM crm_form_log WHERE workspace_id = ? AND ip = ? AND created_at > ?'); $q->execute([$wid, $k, date('Y-m-d H:i:s', time() - 3600)]);
        if ((int)$q->fetchColumn() >= 40) return false; db()->prepare('INSERT INTO crm_form_log (workspace_id, ip) VALUES (?, ?)')->execute([$wid, $k]);
        if (random_int(1, 50) === 1) db()->prepare('DELETE FROM crm_form_log WHERE created_at < ? LIMIT 2000')->execute([date('Y-m-d H:i:s', time() - 2 * 86400)]); return true; } catch (Throwable $e) { return false; }
}
/** @return array{v:int,s:int,d:int,from:string}|null */
function frm_hits(int $wid, string $fid): ?array
{
    try { frm_hits_db(); $q = db()->prepare('SELECT SUM(v) v, SUM(s) s, SUM(d) d, MIN(day) f FROM frm_hits WHERE workspace_id = ? AND form_id = ?'); $q->execute([$wid, $fid]); $r = $q->fetch(); }
    catch (Throwable $e) { return null; }
    if (!$r || !(int)$r['v']) return null; $v = (int)$r['v']; $d = min($v, (int)$r['d']); $s = min($v, max($d, (int)$r['s'])); // من أرسل فقد بدأ
    return ['v' => $v, 's' => $s, 'd' => $d, 'from' => (string)$r['f']];
}
/** عدد ردود كل النماذج باستعلام واحد */
function frm_counts(int $wid): array
{
    try { frm_db(); $s = db()->prepare('SELECT form_id, COUNT(*) n FROM frm_responses WHERE workspace_id = ? AND deleted_at IS NULL GROUP BY form_id'); $s->execute([$wid]); return array_map('intval', array_column($s->fetchAll(), 'n', 'form_id')); }
    catch (Throwable $e) { error_log('frm counts: ' . $e->getMessage()); return []; }
}

/** شروط قائمة الردود. st: '' الحالية، new بلا معالجة، done، del المحذوفة. from وto بتوقيت الشركة. q بحث في الإجابات */
function frm_flt(array $in): array
{
    $d = function (string $k) use ($in) { $v = (string)($in[$k] ?? ''); return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : ''; };
    return ['st' => in_array($in['st'] ?? '', ['new', 'done', 'del'], true) ? (string)$in['st'] : '', 'from' => $d('from'), 'to' => $d('to'), 'q' => mb_substr(trim((string)($in['q'] ?? '')), 0, 100)];
}
/** @return array{0:string,1:array} */
function frm_where(int $wid, string $fid, array $o): array
{
    $st = $o['st'] ?? ''; $w = 'workspace_id = ? AND form_id = ? AND deleted_at IS ' . ($st === 'del' ? 'NOT NULL' : 'NULL'); $a = [$wid, $fid]; if ($st === 'new') $w .= ' AND done = 0'; if ($st === 'done') $w .= ' AND done = 1';
    $day = function (string $v, string $mod) { return (new DateTime($v . ' 00:00:00', new DateTimeZone(site_timezone())))->modify($mod)->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'); };
    if (($o['from'] ?? '') !== '') { $w .= ' AND created_at >= ?'; $a[] = $day($o['from'], '+0 day'); } if (($o['to'] ?? '') !== '') { $w .= ' AND created_at < ?'; $a[] = $day($o['to'], '+1 day'); }
    if (($o['q'] ?? '') !== '') { $w .= ' AND answers LIKE ?'; $a[] = like_q(substr((string)json_encode($o['q'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 1, -1)); } // الإجابات محفوظة بصيغة JSON
    return [$w, $a];
}
/** تمر على الردود المطابقة من الأحدث إلى الأقدم على دفعات. $fn ترجع false لتتوقف. الإجابات بنص السؤال الحالي. الخطأ يصل إلى من ناداها */
function frm_scan(int $wid, string $fid, array $o, callable $fn, int $before = 0, int $batch = 1000): void
{
    frm_db(); $now = []; foreach (frm_raw($wid) as $f) if ((string)$f['id'] === $fid) foreach (frm_norm($f)['q'] as $q) $now[$q['k']] = $q['q'];
    // بلا الفهرس صراحة يختار الخادم المفتاح الأساسي أحيانًا، فيمر على ردود كل الشركات
    [$w, $a] = frm_where($wid, $fid, $o); $q0 = (string)($o['q'] ?? '');
    do {
        $s = db()->prepare("SELECT id, lead_id, answers, created_at, done, deleted_at FROM frm_responses " . (($o['st'] ?? '') === 'del' ? '' : 'FORCE INDEX (fr_list) ') . "WHERE $w" . ($before > 0 ? ' AND id < ' . $before : '') . ' ORDER BY id DESC LIMIT ' . $batch); $s->execute($a); $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $before = (int)$r['id']; $x = json_decode((string)$r['answers'], true) ?: []; $k = (array)($x['_k'] ?? []); unset($x['_k']); $out = [];
            foreach ($x as $q => $v) { $id = $k[$q] ?? substr(sha1((string)$q), 0, 8); $out[(string)($now[$id] ?? $q)] = $v; }
            if ($q0 !== '') { $hit = false; foreach ($out as $v) if (mb_stripos(explode(' — http', (string)$v)[0], $q0) !== false) { $hit = true; break; } if (!$hit) continue; } // الكلمة في نص السؤال لا في الإجابة
            $r['answers'] = $out; if ($fn($r) === false) return;
        }
    } while (count($rows) === $batch);
}
function frm_responses(int $wid, string $fid, int $limit = 500, int $before = 0, array $o = []): array
{
    $out = []; $limit = max(1, min(5000, $limit));
    try { frm_scan($wid, $fid, $o, function ($r) use (&$out, $limit) { $out[] = $r; return count($out) < $limit; }, $before, min($limit, ($o['q'] ?? '') === '' ? 5000 : 1000)); } catch (Throwable $e) { error_log('frm list: ' . $e->getMessage()); }
    return $out;
}
/** عدد الردود المطابقة */
function frm_found(int $wid, string $fid, array $o): int
{
    if (($o['q'] ?? '') !== '') { $n = 0; frm_scan($wid, $fid, $o, function () use (&$n) { $n++; }, 0, 5000); return $n; }
    frm_db(); [$w, $a] = frm_where($wid, $fid, $o); $s = db()->prepare("SELECT COUNT(*) FROM frm_responses WHERE $w"); $s->execute($a); return (int)$s->fetchColumn();
}
/** ملخص كل الردود المطابقة لكل سؤال: عدد الإجابات، وتوزيع الاختيارات، وأحدث $keep إجابة نصية. $only: سؤال واحد برقمه */
function frm_sum(int $wid, array $f, array $o, int $keep = 8, ?int $only = null): array
{
    $n = 0; $qs = []; foreach ($f['q'] as $i => $q) if ($only === null || $only === $i) $qs[$i] = $q; $S = array_map(function () { return ['n' => 0, 'c' => [], 'l' => []]; }, $qs);
    frm_scan($wid, (string)$f['id'], $o, function ($r) use (&$n, &$S, $qs, $keep) { $n++;
        foreach ($qs as $i => $q) { $v = $r['answers'][$q['q']] ?? null; if (!is_scalar($v) || trim((string)$v) === '') continue; $S[$i]['n']++;
            if (in_array($q['t'], ['choice', 'select', 'bool', 'multi'], true)) foreach ($q['t'] === 'multi' ? explode('، ', (string)$v) : [(string)$v] as $x) $S[$i]['c'][$x] = ($S[$i]['c'][$x] ?? 0) + 1;
            elseif (count($S[$i]['l']) < $keep) $S[$i]['l'][] = (string)$v; } }, 0, 5000);
    foreach ($S as &$x) { arsort($x['c']); $x['c'] = array_map(null, array_map('strval', array_keys($x['c'])), array_values($x['c'])); } unset($x);
    return ['n' => $n, 'q' => array_values($S)];
}
/** الاسم والجوال والبريد والشركة من إجابات رد، حسب نوع السؤال ثم نصه */
function frm_person(array $f, array $ans): array
{
    $o = ['name' => '', 'phone' => '', 'email' => '', 'company' => '']; $ty = array_column($f['q'], 't', 'q');
    foreach ($ans as $q => $v) { if (!is_scalar($v) || ($v = trim((string)$v)) === '') continue; $t = $ty[$q] ?? 'text'; $l = mb_strtolower((string)$q);
        if (in_array($t, ['name', 'phone', 'email'], true)) { if ($o[$t] === '') $o[$t] = $v; continue; } if ($t !== 'text') continue;
        if (filter_var($v, FILTER_VALIDATE_EMAIL)) { if ($o['email'] === '') $o['email'] = $v; }
        elseif (preg_match('/جوال|هاتف|موبايل|تليفون|واتس|phone|mobile|whatsapp/u', $l)) { if ($o['phone'] === '') $o['phone'] = $v; }
        elseif (preg_match('/شرك|مؤسس|جهة|company/u', $l)) { if ($o['company'] === '') $o['company'] = mb_substr($v, 0, 150); }
        elseif (preg_match('/اسم|name/u', $l) && $o['name'] === '') $o['name'] = mb_substr($v, 0, 120); }
    if ($o['phone'] !== '' && !crm_phone_ok($o['phone'])) $o['phone'] = ''; $o['email'] = filter_var($o['email'], FILTER_VALIDATE_EMAIL) ? mb_strtolower($o['email']) : '';
    return $o;
}
/** رد وصل بلا عميل: يُضاف إلى العملاء أو يُربط بالمسجّل. يرجع new أو link أو none (لا وسيلة تواصل) أو had */
function frm_to_lead(int $wid, array $f, int $rid): string
{
    $lk = 'frl' . $rid; if (!ai_lock($lk, $wid, 5)) return 'had'; // ضغطتان: عميل واحد وملاحظة واحدة
    try {
        $r = null; frm_scan($wid, (string)$f['id'], [], function ($x) use (&$r, $rid) { if ((int)$x['id'] === $rid) $r = $x; return false; }, $rid + 1, 1);
        if (!$r) return 'none'; if ((int)$r['lead_id'] && crm_lead((int)$r['lead_id'])) return 'had';
        $p = frm_person($f, $r['answers']); if ($p['phone'] === '' && $p['email'] === '') return 'none';
        $l = crm_lead_upsert(['public' => 1, 'source' => 'form', 'name' => $p['name'] ?: ($p['email'] ?: $p['phone']), 'owner_id' => null] + $p); $lid = (int)($l['id'] ?? 0); if (!$lid) throw new RuntimeException('no lead');
        $a = []; foreach ($r['answers'] as $q => $v) $a[] = $q . ': ' . $v;
        if (($dn = pub_diff_note($l, $p['name'], $p['phone'], $p['email'])) !== '') crm_act_add($lid, 'note', $dn);
        crm_act_add($lid, 'note', '🎯 ' . $f['title'] . ' (' . fmt_date((string)$r['created_at'], 'd/m/Y H:i') . ")\n" . implode("\n", $a));
        db()->prepare('UPDATE frm_responses SET lead_id = ? WHERE id = ? AND workspace_id = ?')->execute([$lid, $rid, $wid]); return empty($l['merged']) ? 'new' : 'link';
    } finally { ai_unlock($lk, $wid); }
}
/** حذف ردود نهائيًا مع ملفاتها. $ids من صفوف الشركة نفسها */
function frm_resp_purge(int $wid, array $ids): int
{
    if (!$ids) return 0; $in = implode(',', array_map('intval', $ids)); $q = db()->prepare("SELECT id, answers FROM frm_responses WHERE workspace_id = ? AND deleted_at IS NOT NULL AND id IN ($in)"); $q->execute([$wid]); $n = 0;
    foreach ($q->fetchAll() as $r) {
        $d = db()->prepare('DELETE FROM frm_responses WHERE id = ? AND workspace_id = ? AND deleted_at IS NOT NULL'); $d->execute([(int)$r['id'], $wid]); if (!$d->rowCount()) continue; $n++; // استُعيد في اللحظة نفسها: يبقى بملفاته
        if (preg_match_all('/&file=\d+\\\\?\/([a-f0-9]{32}\.[a-z0-9]{2,5})\b/', (string)$r['answers'], $m)) foreach ($m[1] as $fn) { $p = UPLOADS_DIR . '/forms/' . $wid . '/' . $fn; if (is_file($p)) @unlink($p); }
        try { db()->prepare('DELETE FROM frm_files WHERE response_id = ? AND workspace_id = ?')->execute([(int)$r['id'], $wid]); } catch (Throwable $e) {}
    }
    return $n;
}
/** تنظيف دوري: ما حُذف أو اشتُبه به قبل أكثر من 30 يومًا */
function frm_gc(int $wid): void
{
    try { frm_spam_db(); db()->prepare('DELETE FROM frm_spam WHERE workspace_id = ? AND created_at < NOW() - INTERVAL 30 DAY')->execute([$wid]);
        frm_db(); $q = db()->prepare('SELECT id FROM frm_responses WHERE workspace_id = ? AND deleted_at < NOW() - INTERVAL 30 DAY LIMIT 500'); $q->execute([$wid]); frm_resp_purge($wid, $q->fetchAll(PDO::FETCH_COLUMN)); }
    catch (Throwable $e) { error_log('frm gc: ' . $e->getMessage()); }
}

/* ---------- مشتبه به: امتلأت خانة الفخ. يُحفظ بلا عميل ولا إشعار ولا موعد، ويُحذف بعد 30 يومًا ---------- */
function frm_spam_db(): void
{
    static $ok = false; if ($ok) return;
    try { db()->query('SELECT 1 FROM frm_spam LIMIT 1'); } catch (Throwable $e) {
        db()->exec('CREATE TABLE IF NOT EXISTS frm_spam (id INT AUTO_INCREMENT PRIMARY KEY, workspace_id INT NOT NULL, form_id VARCHAR(20) NOT NULL DEFAULT "", data MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (workspace_id, created_at)) DEFAULT CHARSET=utf8mb4');
    }
    $ok = true;
}
/** $d: name, phone, email, company, note, slot, a (إجابات), k (معرّفات الأسئلة) */
function frm_spam_add(int $wid, string $fid, array $d): void
{
    try {
        frm_spam_db(); $s = db()->prepare('SELECT COUNT(*) FROM frm_spam WHERE workspace_id = ? AND created_at > NOW() - INTERVAL 1 DAY'); $s->execute([$wid]); if ((int)$s->fetchColumn() >= 200) return; // روبوت نشيط لا يملأ القاعدة
        db()->prepare('INSERT INTO frm_spam (workspace_id, form_id, data) VALUES (?, ?, ?)')->execute([$wid, $fid, json_encode(array_filter($d), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    } catch (Throwable $e) { error_log('frm spam: ' . $e->getMessage()); }
}
function frm_spam_list(int $wid): array
{
    try { frm_spam_db(); $s = db()->prepare('SELECT * FROM frm_spam WHERE workspace_id = ? AND created_at >= NOW() - INTERVAL 30 DAY ORDER BY id DESC LIMIT 200'); $s->execute([$wid]); return array_map(function ($r) { $r['d'] = json_decode((string)$r['data'], true) ?: []; return $r; }, $s->fetchAll(PDO::FETCH_ASSOC)); }
    catch (Throwable $e) { error_log('frm spam: ' . $e->getMessage()); return []; }
}
/** من يراه: مدير العملاء يرى الكل، ومالك النموذج يرى ما وصل إلى نموذجه */
function frm_spam_can(int $wid, array $r): bool
{
    if (can('crm.manage') || is_ws_owner()) return true;
    $f = (string)$r['form_id'] !== '' ? frm_get($wid, (string)$r['form_id']) : null; return $f && frm_can_edit($f);
}
/** «ليس مزعجًا»: يصير ردًا عاديًا ويُنشأ العميل إن كان النموذج يضيف العملاء. الموعد المطلوب يُكتب في الملاحظة ولا يُحجز */
function frm_spam_ok(int $wid, array $r, bool $force = true): void
{
    $d = $r['d']; $f = (string)$r['form_id'] !== '' ? frm_get($wid, (string)$r['form_id']) : null; if ($f) frm_db();
    if ($f && !$force && frm_full($wid, $f)) throw new CrmException(t('اكتمل العدد المحدد لردود النموذج «%s». لإضافة هذا الرد فوق العدد اضغط «ليس مزعجًا» مرة أخرى ثم أكّد.', (string)$f['title']));
    db()->beginTransaction();
    try {
        $x = db()->prepare('DELETE FROM frm_spam WHERE id = ? AND workspace_id = ?'); $x->execute([(int)$r['id'], $wid]); if (!$x->rowCount()) { db()->rollBack(); return; } // ضغطتان: مرة واحدة
        $lid = 0; $ph = (string)($d['phone'] ?? ''); $em = (string)($d['email'] ?? '');
        if (($ph !== '' || $em !== '') && (!$f || !empty($f['lead']))) {
            $l = crm_lead_upsert(['public' => 1, 'source' => 'form', 'name' => (string)($d['name'] ?? '') ?: ($em ?: $ph), 'phone' => $ph, 'email' => $em, 'company' => (string)($d['company'] ?? ''), 'owner_id' => null]); $lid = (int)($l['id'] ?? 0);
            $n = array_filter([$f ? note_raw((string)$f['title']) : note('طلب حجز موعد'), !empty($d['slot']) ? note('الموعد المطلوب (لم يُحجز): %s', $d['slot']) : '', note_raw((string)($d['note'] ?? ''))]); foreach ((array)($d['a'] ?? []) as $q => $v) $n[] = $q . ': ' . $v;
            if ($lid) crm_act_add($lid, 'note', note_list($n, "\n"));
        }
        if ($f) frm_add_response($wid, (string)$f['id'], $lid, (array)($d['a'] ?? []), (array)($d['k'] ?? []));
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}

/** قوالب البداية: [العنوان، الأسئلة]. '' = نموذج فارغ بالاسم والجوال */
function frm_templates(): array
{
    $n = ['q' => t('الاسم'), 't' => 'name', 'r' => true]; $p = ['q' => t('رقم الجوال'), 't' => 'phone', 'r' => true]; $m = ['q' => t('البريد الإلكتروني'), 't' => 'email', 'r' => false];
    $c = function (string $q, array $o, bool $r = true, string $ty = 'choice') { return ['q' => $q, 't' => $ty, 'o' => $o, 'r' => $r]; }; $x = function (string $q, string $ty = 'text', bool $r = false) { return ['q' => $q, 't' => $ty, 'r' => $r]; };
    return ['' => [t('نموذج فارغ'), [$n, $p]],
        'quote' => [t('طلب عرض السعر'), [$n, $p, $m, $x(t('اسم الشركة')), $x(t('ما الخدمة أو المنتج المطلوب؟'), 'para', true), $x(t('الكمية المطلوبة')), $x(t('متى تحتاجه؟'), 'date'), $x(t('ملف المواصفات'), 'file')]],
        'book' => [t('طلب حجز موعد جديد'), [$n, $p, $x(t('اختر الموعد'), 'slot', true), $x(t('موضوع الموعد'), 'para')]],
        'rate' => [t('تقييم الخدمة'), [$c(t('كيف تقيّم الخدمة؟'), [t('ممتازة'), t('جيدة'), t('عادية'), t('سيئة')]), $x(t('هل تنصح بنا غيرك؟'), 'bool'), $x(t('ما الذي يمكن تحسينه؟'), 'para'), ['r' => false] + $n, ['r' => false] + $p]],
        'event' => [t('تسجيل في فعالية'), [$n, $p, $m, $x(t('اسم جهة العمل')), $x(t('عدد الحضور'), 'number', true)]],
        'job' => [t('طلب توظيف'), [$n, $p, $m, $x(t('الوظيفة المطلوبة'), 'text', true), $x(t('سنوات الخبرة'), 'number'), $x(t('السيرة الذاتية'), 'file', true)]]];
}

function frm_full(int $wid, array $f): bool { return (int)$f['limit'] > 0 && frm_count($wid, (string)$f['id']) >= (int)$f['limit']; }
/** هل النموذج مفتوح لاستقبال ردود؟ يرجع سبب الإغلاق أو ''. يوم الإغلاق بتوقيت الشركة */
function frm_closed_reason(int $wid, array $f): string
{
    if (empty($f['on']) || empty($f['q'])) return t('هذا النموذج لا يستقبل ردودًا حاليًا.'); // نموذج بلا أسئلة لا يستقبل شيئًا
    if (!empty($f['close_at']) && (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d') > (string)$f['close_at']) return t('انتهى موعد استقبال الردود على هذا النموذج.');
    if (frm_full($wid, $f)) return t('اكتمل العدد المطلوب من الردود على هذا النموذج.');
    return '';
}

/** إعدادات حجز النموذج بصيغة crm_book_slots */
function frm_book_cfg(array $f): array
{
    $tm = function ($v, $d) { return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$v) ? (string)$v : $d; };
    return ['days' => array_values(array_map('intval', (array)($f['bk_days'] ?? [0, 1, 2, 3, 4]))), 'from' => $tm($f['bk_from'] ?? '', '10:00'), 'to' => $tm($f['bk_to'] ?? '', '17:00'),
        'len' => max(15, min(240, (int)($f['bk_len'] ?? 30))), 'ahead' => max(1, min(60, (int)($f['bk_ahead'] ?? 14))), 'notice' => max(0, min(168, (int)($f['bk_notice'] ?? 3))), 'title' => '', 'color' => (string)($f['color'] ?? '#078248')];
}
function frm_can_edit(array $f): bool
{
    $me = (int)(current_user()['id'] ?? 0);
    return can('crm.manage') || is_ws_owner() || ((int)($f['owner'] ?? 0) > 0 && (int)$f['owner'] === $me);
}
function frm_user_names(): array
{
    $wid = (int)ws('id'); $o = [];
    try {
        $s = db()->prepare("SELECT u.id, u.name FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' ORDER BY u.name"); $s->execute([$wid]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(int)$r['id']] = (string)$r['name'];
        $c = db()->prepare('SELECT u.id, u.name FROM workspaces w JOIN users u ON u.id = w.created_by WHERE w.id = ?'); $c->execute([$wid]);
        if ($r = $c->fetch(PDO::FETCH_ASSOC)) $o = [(int)$r['id'] => (string)$r['name']] + $o;
    } catch (Throwable $e) {}
    return $o;
}

/** إعدادات الحجز من سؤال «موعد» */
function frm_slot_cfg(array $q, string $color = '#078248'): array
{
    $b = (array)($q['b'] ?? []);
    return frm_book_cfg(['bk_days' => $b['d'] ?? [0, 1, 2, 3, 4], 'bk_from' => $b['f'] ?? '10:00', 'bk_to' => $b['to'] ?? '17:00', 'bk_len' => $b['len'] ?? 30, 'bk_ahead' => $b['ah'] ?? 14, 'bk_notice' => $b['nt'] ?? 3, 'color' => $color]);
}

/** رفع ملف من سؤال «رفع ملف»: يُحفظ في مجلد غير متاح للعامة، ويُنزَّل من صفحة النماذج فقط */
function frm_file_exts(): array { return ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip']; }
/** أكبر ملف يقبله النموذج بالميجابايت: 10، أو أقل إن كان الخادم لا يسمح بذلك */
function frm_max_mb(): int
{
    $o = 10; foreach (['upload_max_filesize', 'post_max_size'] as $k) { $v = trim((string)ini_get($k)); $n = (float)$v; if ($n <= 0) continue; $u = strtolower(substr($v, -1)); $mb = $u === 'g' ? $n * 1024 : ($u === 'm' ? $n : ($u === 'k' ? $n / 1024 : $n / 1048576)); $o = min($o, $mb); }
    return max(1, (int)floor($o));
}
/** يفحص الملف دون حفظه: '' سليم، أو سبب الرفض. نقارن المحتوى الفعلي بالامتداد */
function frm_check_file(array $fl): string
{
    $er = (int)($fl['error'] ?? 4); if (is_array($fl['name'] ?? '')) return t('نوع الملف غير مسموح.');
    if ($er === UPLOAD_ERR_INI_SIZE || $er === UPLOAD_ERR_FORM_SIZE || (int)($fl['size'] ?? 0) > frm_max_mb() * 1048576) return t('حجم الملف أكبر من %s ميجابايت.', frm_max_mb());
    if ($er !== UPLOAD_ERR_OK || !is_uploaded_file((string)$fl['tmp_name'])) return t('لم يكتمل رفع الملف. حاول مرة أخرى.');
    if ((int)$fl['size'] === 0) return t('الملف فارغ.');
    $ext = strtolower(pathinfo((string)$fl['name'], PATHINFO_EXTENSION)); if (!in_array($ext, frm_file_exts(), true)) return t('نوع الملف غير مسموح.');
    if (!class_exists('finfo')) return '';
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file((string)$fl['tmp_name']);
    $img = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];
    if (isset($img[$ext]) && $mime !== $img[$ext]) return t('محتوى الملف لا يطابق نوعه.');
    return preg_match('~html|php|javascript|x-executable|x-dosexec|x-sharedlib|x-mach|x-shellscript|svg~i', $mime) ? t('محتوى الملف لا يطابق نوعه.') : '';
}
function frm_store_file(int $wid, array $fl): string
{
    if (($er = frm_check_file($fl)) !== '') return '!' . $er;
    $orig = trim(mb_substr((string)preg_replace('/[\x00-\x1F\x7F<>"]+|\s+—\s+/u', ' ', basename((string)$fl['name'])), -120)) ?: 'file'; $ext = strtolower(pathinfo((string)$fl['name'], PATHINFO_EXTENSION));
    $base = UPLOADS_DIR . '/forms'; $dir = $base . '/' . $wid;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_file($base . '/.htaccess')) @file_put_contents($base . '/.htaccess', "Require all denied\nDeny from all\n");
    $nm = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file((string)$fl['tmp_name'], $dir . '/' . $nm)) return '!' . t('تعذّر حفظ الملف. حاول مرة أخرى.');
    return $orig . ' — ' . base_url() . '/index.php?p=forms&file=' . $wid . '/' . $nm;
}
/** الرد الذي يحوي هذا الملف (لمعرفة من يحق له تنزيله). الملفات القديمة تُسجَّل في الجدول عند أول فتح */
function frm_file_row(int $wid, string $name): ?array
{
    try { frm_db();
        try { $s = db()->prepare('SELECT r.form_id, r.lead_id, r.answers FROM frm_files f JOIN frm_responses r ON r.id = f.response_id AND r.workspace_id = f.workspace_id WHERE f.name = ? AND f.workspace_id = ?'); $s->execute([$name, $wid]); if ($r = $s->fetch()) return $r; } catch (Throwable $e) { error_log('frm file: ' . $e->getMessage()); }
        $s = db()->prepare('SELECT id, form_id, lead_id, answers FROM frm_responses WHERE workspace_id = ? AND answers LIKE ? LIMIT 1'); $s->execute([$wid, '%' . $name . '%']); $r = $s->fetch() ?: null;
        if ($r) try { db()->prepare('INSERT IGNORE INTO frm_files (name, workspace_id, response_id) VALUES (?, ?, ?)')->execute([$name, $wid, (int)$r['id']]); } catch (Throwable $e) {}
        return $r; } catch (Throwable $e) { return null; }
}

/* ---------- الصفحات العامة (النموذج، الحجز، صفحة الهبوط): حماية ومواعيد مشتركة ---------- */
/** نص من طلب عام: يقبل نصًا فقط (المصفوفات تُرفض)، ويحذف رموز التحكم */
function pub_str(array $src, string $k, int $max): string
{
    $v = $src[$k] ?? ''; if (!is_scalar($v)) return '';
    $v = (string)$v; if (!mb_check_encoding($v, 'UTF-8')) return '';
    return mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v)), 0, $max);
}
/** رؤوس كل صفحة عامة: لا تخزين، ولا فهرسة، ولا تسريب للرابط (فيه رمز الشركة) إلى المواقع الأخرى */
function pub_headers(bool $index = false): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store, private'); header('Referrer-Policy: strict-origin-when-cross-origin'); header('X-Content-Type-Options: nosniff');
    if (!$index) header('X-Robots-Tag: noindex, nofollow');
}
/** صفحة قصيرة موحّدة لحالات الإغلاق والخطأ */
function pub_notice(int $code, string $title, string $text = ''): void
{
    http_response_code($code); pub_headers(); $rtl = is_rtl();
    exit('<!doctype html><html lang="' . ($rtl ? 'ar' : 'en') . '" dir="' . ($rtl ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . e($title) . '</title><style>:root{color-scheme:light dark}body{margin:0;min-height:100vh;display:grid;place-items:center;font-size:16px;line-height:1.7;font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:#F6F8F6;color:#081510;text-align:center;padding:24px;box-sizing:border-box}h1{font-size:20px;margin:0 0 8px}p{margin:0;color:#5C6862;line-height:1.7}@media (prefers-color-scheme:dark){body{background:#0B1511;color:#E8EFEA}p{color:#A6B4AC}}</style></head><body><main><h1>' . e($title) . '</h1>' . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . '</main></body></html>');
}
/** لون نص مقروء فوق لون الشركة */
function pub_lum(string $hex): float
{
    $c = array_map(function ($h) { $v = hexdec($h) / 255; return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4); }, str_split(substr($hex, 1), 2));
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}
/** الأبيض أو الداكن فوق اللون: الأعلى تباينًا منهما */
function pub_ink(string $hex): string { return pub_lum($hex) > 0.195 ? '#081510' : '#ffffff'; }
/** لون الشركة نصًا على خلفية فاتحة، والداكن بدله إن كان لا يُقرأ */
function pub_ink_on_white(string $hex): string { return pub_lum($hex) > 0.17 ? '#081510' : $hex; }
/** «الأحد 4 يناير 2027، 10:30 ص» */
function pub_when(DateTime $d): string
{
    if (!is_rtl()) return $d->format('l j F Y, g:i A');
    return fmt_date_loc($d, 'D') . ' ' . $d->format('j') . ' ' . fmt_date_loc($d, 'M') . ' ' . $d->format('Y') . '، ' . pub_time($d);
}
function pub_time(DateTime $d): string { return is_rtl() ? $d->format('g:i ') . ($d->format('A') === 'AM' ? 'ص' : 'م') : $d->format('g:i A'); }
/** توقيع وقت فتح الصفحة: الإرسال الآلي الفوري أو المتأخر جدًا يُرفض */
function pub_ts(int $wid): string { $t = time(); return $t . '.' . substr(hash_hmac('sha256', 'ts:' . $wid . ':' . $t, crm_link_key($wid)), 0, 16); }
/** '' سليم، أو fast / old */
function pub_ts_bad(int $wid, string $v): string
{
    if (!preg_match('/^(\d{9,11})\.([0-9a-f]{16})$/', $v, $m) || !hash_equals(substr(hash_hmac('sha256', 'ts:' . $wid . ':' . $m[1], crm_link_key($wid)), 0, 16), $m[2])) return 'old';
    $age = time() - (int)$m[1]; return $age < 2 ? 'fast' : ($age > 12 * 3600 ? 'old' : '');
}
/** هل تجاوز هذا المصدر الحد؟ بحد لكل عنوان IP ولكل وسيلة تواصل وللشركة كلها. العدّ والتسجيل تحت قفل فلا يتجاوزه إرسالان متزامنان. */
function pub_rate(int $wid, array $contacts, int $perIp = 8): bool
{
    $pdo = db(); $lk = 'pubrate_' . $wid; try { $g = $pdo->prepare('SELECT GET_LOCK(?, 3)'); $g->execute([$lk]); $g->fetchColumn(); } catch (Throwable $e) {}
    try {
        $keys = [substr(client_ip(), 0, 45) => $perIp]; foreach ($contacts as $c) if ((string)$c !== '') $keys['c:' . substr(sha1(mb_strtolower((string)$c)), 0, 40)] = 4;
        $since = date('Y-m-d H:i:s', time() - 3600);
        $st = $pdo->prepare('SELECT COUNT(*) FROM crm_form_log WHERE workspace_id = ? AND ip = ? AND created_at > ?');
        foreach ($keys as $k => $max) { $st->execute([$wid, (string)$k, $since]); if ((int)$st->fetchColumn() >= $max) return true; }
        $all = $pdo->prepare("SELECT COUNT(*) FROM crm_form_log WHERE workspace_id = ? AND created_at > ? AND ip NOT LIKE 'c:%' AND ip NOT LIKE 'h:%' AND ip NOT LIKE 'a:%' AND ip NOT LIKE 's:%'"); $all->execute([$wid, $since]); if ((int)$all->fetchColumn() >= 300) return true;
        $in = $pdo->prepare('INSERT INTO crm_form_log (workspace_id, ip) VALUES (?, ?)'); foreach ($keys as $k => $_) $in->execute([$wid, (string)$k]);
        if (random_int(1, 50) === 1) $pdo->prepare('DELETE FROM crm_form_log WHERE created_at < ? LIMIT 2000')->execute([date('Y-m-d H:i:s', time() - 2 * 86400)]); // السجل للحد فقط، ولا يلزم الاحتفاظ بعناوين الزوار
        return false;
    } finally { try { $g = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $g->execute([$lk]); $g->fetchColumn(); } catch (Throwable $e) {} }
}
/** حجز موعد بلا تعارض: قفل لكل شركة، ثم إعادة فحص المواعيد الفعلية، ثم الإدراج. يرجع رقم الحجز، أو 0 إن لم يعد الموعد متاحًا. $fn تعمل داخل المعاملة نفسها. */
function pub_reserve(int $wid, array $cfg, string $slot, callable $fn): int
{
    $pdo = db(); $lk = 'book_' . $wid; $g = $pdo->prepare('SELECT GET_LOCK(?, 8)'); $g->execute([$lk]); if ((int)$g->fetchColumn() !== 1) return 0;
    try {
        $all = crm_book_slots($cfg); if (!in_array($slot, $all ? array_merge(...array_values($all)) : [], true)) return 0;
        $start = (new DateTime($slot, new DateTimeZone(site_timezone())))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO crm_bookings (workspace_id, start_at, len) VALUES (?, ?, ?)')->execute([$wid, $start, max(15, min(240, (int)($cfg['len'] ?? 30)))]);
            $bid = (int)$pdo->lastInsertId(); $fn($bid, $start); $pdo->commit(); return $bid;
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if ($e instanceof PDOException && (string)$e->getCode() === '23000') return 0; throw $e; }
    } finally { try { $g = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $g->execute([$lk]); $g->fetchColumn(); } catch (Throwable $e) {} }
}
/** لكل فتح للصفحة رقم إرسال: إعادة المحاولة بعد انقطاع أو نقرتان = رد واحد. يُسجَّل داخل معاملة الحفظ نفسها */
function pub_sid(string $v): string { return preg_match('/^[a-f0-9]{24}$/', $v) ? 's:' . substr(sha1($v), 0, 40) : ''; }
function pub_sid_done(int $wid, string $k): bool { if ($k === '') return false; $q = db()->prepare('SELECT 1 FROM crm_form_log WHERE workspace_id = ? AND ip = ? LIMIT 1'); $q->execute([$wid, $k]); return (bool)$q->fetchColumn(); }
function pub_sid_put(int $wid, string $k): void { if ($k !== '') db()->prepare('INSERT INTO crm_form_log (workspace_id, ip) VALUES (?, ?)')->execute([$wid, $k]); }
/** قفل حفظ ردود الشركة: البحث عن العميل ثم إضافته عملية واحدة، فلا يتكرر العميل عند إرسالين في اللحظة نفسها. يُترك بنهاية الطلب */
function pub_lock(int $wid): bool { try { $g = db()->prepare('SELECT GET_LOCK(?, 8)'); $g->execute(['publead_' . $wid]); return (int)$g->fetchColumn() === 1; } catch (Throwable $e) { error_log('pub_lock: ' . $e->getMessage()); return false; } }
/** ما كتبه الزائر ويختلف عن بيانات العميل المسجّل: لا نغيّر بياناته من رابط عام، لكن الموظف يحتاج أن يعرف بمن يتصل */
function pub_diff_note(array $l, string $name, string $phone, string $email): string
{
    if (empty($l['merged'])) return ''; $o = []; $np = $phone !== '' ? crm_norm_phone($phone) : '';
    if ($name !== '' && mb_strtolower(trim((string)$l['name'])) !== mb_strtolower($name)) $o[] = note('الاسم: %s', note_raw($name));
    if ($phone !== '' && ($np === '' || crm_norm_phone((string)$l['phone']) !== $np)) $o[] = note('الرقم: %s', "\u{2066}" . ($np ?: $phone) . "\u{2069}");
    if ($email !== '' && mb_strtolower((string)$l['email']) !== mb_strtolower($email)) $o[] = note('البريد: %s', $email);
    return $o ? note_list(['⚠ ', note('كتب الزائر بيانات تختلف عن المسجّلة. تأكد منه قبل تعديلها:'), "\n", note_list($o, "\n")], '') : '';
}
/** عدد المواعيد القادمة لصاحب هذا الرقم أو البريد (شخص واحد لا يملأ الجدول) */
function pub_upcoming(int $wid, string $phone, string $email): int
{
    $c = []; $a = [$wid, date('Y-m-d H:i:s')]; if ($phone !== '') { $c[] = 'l.phone = ?'; $a[] = $phone; } if ($email !== '') { $c[] = 'l.email = ?'; $a[] = mb_strtolower($email); } if (!$c) return 0;
    $st = db()->prepare('SELECT COUNT(DISTINCT b.id) FROM crm_bookings b JOIN crm_leads l ON l.id = b.lead_id AND l.workspace_id = b.workspace_id WHERE b.workspace_id = ? AND b.start_at > ? AND (' . implode(' OR ', $c) . ')'); $st->execute($a); return (int)$st->fetchColumn();
}
/** ما يُسجَّل على العميل بعد حجز موعد من رابط عام (داخل معاملة الحجز) */
function pub_book_lead(int $wid, int $bid, array $l, string $start, DateTime $local, int $len, string $note = ''): void
{
    $id = (int)$l['id']; $when = pub_when($local); $wn = note_by(function () use ($local) { return pub_when($local); });
    db()->prepare('UPDATE crm_bookings SET lead_id = ? WHERE id = ? AND workspace_id = ?')->execute([$id, $bid, $wid]);
    db()->prepare('UPDATE crm_leads SET next_note = IF(next_at IS NULL OR next_at > ?, ?, next_note), next_at = IF(next_at IS NULL OR next_at > ?, ?, next_at) WHERE id = ? AND workspace_id = ?')->execute([$start, note_fit(note_list(['🤝 ', note('اجتماع محجوز %s', $wn)], ''), 255), $start, $start, $id, $wid]);
    crm_act_add($id, 'meet', note_list(['📅 ', note('حجز اجتماع: %s (%s دقيقة)', $wn, $len), $note !== '' ? "\n“" . $note . '”' : ''], ''));
    if (empty($l['merged']) && isset(crm_stages_in((string)($l['pipeline'] ?? crm_lead($id)['pipeline'] ?? 'sales'))['qualified'])) db()->prepare("UPDATE crm_leads SET stage = IF(stage IN ('new','contacted'), 'qualified', stage) WHERE id = ? AND workspace_id = ?")->execute([$id, $wid]); // العميل الموجود: الحجز من رابط عام ليس إثباتًا
    try { crm_notify(!empty($l['owner_id']) ? (int)$l['owner_id'] : null, $id, 'meet', ['📅 حجز جديد: %s، %s', (string)$l['name'], $wn]); } catch (Throwable $e) { error_log('book notify: ' . $e->getMessage()); }
}
