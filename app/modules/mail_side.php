<?php
/** جانب الرسالة في صفحة البريد: ملف العميل، وإضافته بضغطة، والملاحظات الداخلية. لا يُحفظ نص الرسالة */

const MS_FREE = '/^(gmail|googlemail|hotmail|outlook|live|msn|yahoo|ymail|icloud|me|mac|aol|proton|protonmail|gmx|mail|yandex|zoho)\./i';

/** كلمات المسميات الوظيفية: السطر التالي للاسم قد يكون شكرًا أو عنوانًا */
const MS_ROLE = '/\b(manager|director|engineer|officer|head|lead|leader|president|vp|ceo|cfo|cto|coo|cmo|chief|founder|owner|partner|consultant|specialist|coordinator|executive|representative|supervisor|analyst|developer|designer|accountant|assistant|associate|administrator|architect|buyer|agent|advisor|adviser|technician|secretary|sales|procurement|purchasing|marketing|recruiter|lawyer|counsel|doctor|professor)\b|مدير|رئيس|مهندس|مسؤول|مسئول|مشرف|أخصائي|اخصائي|منسق|محاسب|مستشار|مندوب|ممثل|مؤسس|شريك|مالك|موظف|محلل|مطور|مصمم|سكرتير|مساعد|فني|محامي|دكتور|نائب/iu';

/** مفتاح المحادثة: ملاحظات البريد المشترك لأعضاء الشركة، وملاحظات البريد الشخصي لصاحبه وحده */
function ms_key(string $em, string $conv): string { return $conv === '' ? '' : sha1(mb_strtolower($em) . '|' . $conv); }

function ms_notes(int $wid, int $boxId, string $key): array
{
    if ($key === '') return [];
    $st = db()->prepare('SELECT n.id, n.user_id, n.body, n.created_at, u.name FROM mail_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.workspace_id = ? AND n.box_id = ? AND n.conv = ? ORDER BY n.id LIMIT 200');
    $st->execute([$wid, $boxId, $key]); $me = (int)(current_user()['id'] ?? 0); $mgr = is_ws_owner() || can('team.manage');
    return array_map(function ($r) use ($me, $mgr) { return ['id' => (int)$r['id'], 'n' => (string)($r['name'] ?? '') ?: t('عضو سابق'), 'b' => (string)$r['body'], 'd' => fmt_date((string)$r['created_at'], 'd/m/Y h:i A'), 'del' => (int)$r['user_id'] === $me || $mgr]; }, $st->fetchAll());
}

/** عدد الملاحظات لكل محادثة في القائمة */
function ms_counts(int $wid, int $boxId, array $keys): array
{
    $keys = array_values(array_unique(array_filter($keys))); if (!$keys) return [];
    $st = db()->prepare('SELECT conv, COUNT(*) FROM mail_notes WHERE workspace_id = ? AND box_id = ? AND conv IN (' . implode(',', array_fill(0, count($keys), '?')) . ') GROUP BY conv');
    $st->execute(array_merge([$wid, $boxId], $keys)); return array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
}

function ms_note_add(int $wid, int $boxId, string $key, string $body): void
{
    $b = trim(str_replace("\r", '', $body)); if ($b === '') throw new RuntimeException(t('اكتب الملاحظة أولًا.'));
    if (mb_strlen($b) > 2000) throw new RuntimeException(t('الملاحظة أطول من 2000 حرف.'));
    $c = db()->prepare('SELECT COUNT(*) FROM mail_notes WHERE workspace_id = ? AND box_id = ? AND conv = ?'); $c->execute([$wid, $boxId, $key]);
    if ((int)$c->fetchColumn() >= 200) throw new RuntimeException(t('وصلت هذه المحادثة إلى 200 ملاحظة، وهو الحد الأقصى.'));
    db()->prepare('INSERT INTO mail_notes (workspace_id, box_id, conv, user_id, body) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $boxId, $key, (int)current_user()['id'], $b]);
}

function ms_note_del(int $wid, int $boxId, int $id): void
{
    $mgr = is_ws_owner() || can('team.manage'); $me = (int)current_user()['id']; $q = db()->prepare('SELECT user_id FROM mail_notes WHERE id = ? AND workspace_id = ? AND box_id = ?'); $q->execute([$id, $wid, $boxId]); $by = (int)$q->fetchColumn(); $a = [$id, $wid, $boxId]; if (!$mgr) $a[] = (int)current_user()['id'];
    $st = db()->prepare('DELETE FROM mail_notes WHERE id = ? AND workspace_id = ? AND box_id = ?' . ($mgr ? '' : ' AND user_id = ?')); $st->execute($a);
    if (!$st->rowCount()) throw new RuntimeException(t('لم نجد هذه الملاحظة. ربما حُذفت.')); if ($by !== $me) log_activity('mail.note_del', '#' . $id); // حذف ملاحظة زميل يُسجَّل، بلا نصها
}

/** بيانات المرسل من توقيعه: قواعد ثابتة بلا ذكاء اصطناعي، والمستخدم يراجعها قبل الحفظ */
function ms_sig(string $name, string $em, string $text): array
{
    $t = vi_body_clean($text); $l = array_values(array_filter(array_map(function ($x) { return trim((string)preg_replace('/[\s\x{00a0}]+/u', ' ', $x)); }, explode("\n", $t)), 'strlen')); $l = array_slice($l, -14);
    $o = ['name' => $name === $em ? '' : $name, 'email' => mb_strtolower($em), 'phone' => '', 'title' => '', 'company' => ''];
    foreach ($l as $x) { // رقم في سطر قصير فقط: الأرقام داخل الجمل مبالغ أو أرقام طلبات
        if ($o['phone'] === '' && mb_strlen($x) <= 90 && preg_match('/\+\s?\d|\b(tel|phone|mobile|mob|cell|m|t|p)\b\s*[.:]|هاتف|جوال|موبايل|تليفون/iu', $x)) $o['phone'] = crm_extract_contacts($x)['phone'];
        if ($o['company'] === '' && mb_strlen($x) <= 80 && !preg_match('/[@:]|https?/', $x) && preg_match('/\b(LLC|Ltd|Inc|Co|Corp|Company|Group|Est|GmbH)\b\.?|^(شركة|مؤسسة|مجموعة) /iu', $x)) $o['company'] = $x;
    }
    $fn = mb_strtolower((string)(preg_split('/\s+/u', $o['name'])[0] ?? ''));
    if (mb_strlen($fn) > 1) for ($i = count($l) - 2; $i >= 0; $i--) if (mb_strlen($l[$i]) <= 60 && mb_strpos(mb_strtolower($l[$i]), $fn) === 0) { $x = $l[$i + 1]; if (mb_strlen($x) <= 70 && $x !== $o['company'] && preg_match(MS_ROLE, $x) && !preg_match('/[@\d]|https?|www\./i', $x) && !preg_match('/[.!؟?،,]$/u', $x)) $o['title'] = $x; break; }
    $d = (string)substr((string)strrchr($em, '@'), 1);
    if ($o['company'] === '' && $d !== '' && !ms_free($d)) { $p = explode('.', $d); $n = count($p); $c = $n > 2 && preg_match('/^(com|co|net|org|gov|edu)$/', $p[$n - 2]) ? $p[$n - 3] : $p[max(0, $n - 2)]; $o['company'] = mb_convert_case($c, MB_CASE_TITLE); }
    return $o;
}

/** قسم العملاء مفعّل للشركة ومتاح للعضو */
function ms_crm(): bool { return module_enabled('crm') && can('crm.view'); }

/** ملف العميل صاحب الرسالة. عميل زميل يظهر أنه مسجّل دون بياناته */
function ms_lead(string $em): ?array
{
    if (!ms_crm() || !filter_var($em, FILTER_VALIDATE_EMAIL) || !($l = crm_dup_lead(0, '', $em))) return null;
    if (!crm_can_edit($l)) return ['locked' => true];
    $wid = (int)ws('id'); $id = (int)$l['id'];
    $d = db()->prepare("SELECT title, value, status FROM crm_deals WHERE workspace_id = ? AND lead_id = ? ORDER BY status = 'open' DESC, id DESC LIMIT 4"); $d->execute([$wid, $id]);
    $ow = ''; if ($l['owner_id']) { $u = db()->prepare('SELECT name FROM users WHERE id = ?'); $u->execute([(int)$l['owner_id']]); $ow = (string)$u->fetchColumn(); }
    $ks = crm_act_kinds(); $ac = []; foreach (array_slice(crm_acts($id), 0, 4) as $a) $ac[] = ['k' => is_array($ks[$a['kind']] ?? '') ? (string)end($ks[$a['kind']]) : (string)($ks[$a['kind']] ?? ''), 'b' => mb_substr((string)$a['body'], 0, 160), 'd' => fmt_date((string)$a['created_at'], 'd/m/Y')];
    $st = ['open' => t('مفتوحة'), 'won' => t('رابحة'), 'lost' => t('خاسرة'), 'skip' => t('لم نشارك')]; $cur = (string)setting('crm_currency_' . $wid, '');
    return ['id' => $id, 'n' => (string)$l['name'], 'c' => utrim((string)$l['title'] . ' · ' . (string)$l['company'], ' ·'), 'st' => crm_stage_name($l), 'o' => $ow, 'ph' => (string)$l['phone'],
        'nx' => $l['next_at'] ? fmt_date((string)$l['next_at'], 'd/m/Y') : '', 'u' => url('prospects', ['lead' => $id]), 'a' => $ac,
        'dl' => array_map(function ($x) use ($st, $cur) { return ['t' => (string)$x['title'], 'v' => (float)$x['value'] ? trim(number_format((float)$x['value']) . ' ' . $cur) : '', 's' => $st[$x['status']] ?? '']; }, $d->fetchAll())];
}

/** خدمة بريد عامة؟ يُنظر إلى نطاق الشركة نفسه: mail.acme.com شركة، وmail.com خدمة عامة */
function ms_free(string $d): bool { return (bool)preg_match(MS_FREE, mo_reg($d)); }
/** نطاق البريد وما فوقه: sales.acme.com ثم acme.com. فارغ لخدمات البريد العامة */
function ms_doms(string $em): array
{
    $d = mb_strtolower(substr((string)strrchr($em, '@'), 1)); if ($d === '' || ms_free($d)) return []; $o = []; for ($p = explode('.', $d); count($p) > 1; array_shift($p)) $o[] = implode('.', $p); return $o;
}

/** المورد أو الموزع صاحب هذا البريد: ببريد شخص مسجّل، أو بريد الشركة، أو نطاق موقعها */
function ms_vendors(int $wid, bool $fresh = false): array
{
    static $c = []; if (isset($c[$wid]) && !$fresh) return $c[$wid]; $o = ['e' => [], 'd' => []]; if (!ms_crm() || setting('vendors_db_v8', '') !== '1') return $c[$wid] = $o; // الجداول تُنشأ عند أول فتح لصفحة الموردين
    $st = db()->prepare('SELECT id, name, domain, email, is_dist, is_vendor FROM vendors WHERE workspace_id = ? ORDER BY id'); $st->execute([$wid]); $V = [];
    foreach ($st->fetchAll() as $v) { $V[(int)$v['id']] = $v; $e = mb_strtolower(trim((string)$v['email'])); $dm = array_filter([preg_replace('/^www\./', '', mb_strtolower((string)$v['domain'])), $e !== '' ? (ms_doms($e)[0] ?? '') : '']); if ($e !== '') $o['e'] += [$e => $v]; foreach ($dm as $x) if (!preg_match(MS_FREE, $x)) $o['d'] += [$x => $v]; }
    $st = db()->prepare("SELECT vendor_id, email FROM vendor_contacts WHERE workspace_id = ? AND email <> '' ORDER BY id"); $st->execute([$wid]); $p = []; foreach ($st->fetchAll() as $x) if (isset($V[(int)$x['vendor_id']])) $p += [mb_strtolower(trim((string)$x['email'])) => $V[(int)$x['vendor_id']]];
    $o['e'] = $p + $o['e']; return $c[$wid] = $o;
}
function ms_vendor(string $em): ?array
{
    $o = ms_vendors((int)ws('id')); $e = mb_strtolower($em); if (isset($o['e'][$e])) return $o['e'][$e]; foreach (ms_doms($e) as $d) if (isset($o['d'][$d])) return $o['d'][$d]; return null;
}

/** مورد وليس عميلًا أيضًا. من هو الاثنان يُعامل عميلًا في المتابعات */
function ms_only_vendor(string $em): bool
{
    static $c = []; $e = mb_strtolower($em); return $c[$e] = $c[$e] ?? (ms_vendor($e) && !mi_leads([$e]));
}

/** ما يظهر جانب الرسالة عن شركة المرسل، والشخص المسجّل فيها إن وُجد */
function ms_vendor_card(string $em, string $box, ?array $sig): ?array
{
    if (strcasecmp($em, $box) === 0 || !filter_var($em, FILTER_VALIDATE_EMAIL) || array_intersect(array_slice(ms_doms($em), 0, 1), array_slice(ms_doms($box), 0, 1)) || !($v = ms_vendor($em))) return null; // الزملاء ليسوا موردين
    $st = db()->prepare('SELECT name, title, phone FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? AND LOWER(email) = ? ORDER BY id LIMIT 1'); $st->execute([(int)$v['id'], (int)ws('id'), mb_strtolower($em)]); $c = $st->fetch() ?: null;
    $new = $sig && (!$c || ((string)$c['title'] === '' && $sig['title'] !== '') || ((string)$c['phone'] === '' && $sig['phone'] !== ''));
    return ['n' => (string)$v['name'], 'r' => (int)$v['is_dist'] ? ((int)$v['is_vendor'] ? t('مورد وموزع') : t('موزع')) : t('مورد'), 'u' => url('vendors') . '#v=' . (int)$v['id'], 'c' => $c ? ['n' => (string)$c['name'], 't' => (string)$c['title'], 'p' => (string)$c['phone']] : null, 'new' => $new, 'seen' => in_array(ms_vc_mark($em), ms_vc_seen(), true)];
}
function ms_vc_mark(string $em): string { return substr(sha1(mb_strtolower($em)), 0, 12); }
function ms_vc_seen(): array { return explode(',', (string)setting('mi_vc_' . (int)ws('id'), '')); }

/** يضيف المرسل إلى أشخاص شركته، أو يكمل الناقص فقط: ما كتبه المستخدم لا يُستبدل. $auto يضيف شخصًا جديدًا فقط ولا يمس مسجّلًا، فقد تكون الرسالة منتحلة. وهو مرة واحدة لكل شخص، فلا يعود من حُذف */
function ms_vendor_add(array $p, string $box, bool $auto): array
{
    if (!ms_crm()) throw new RuntimeException(t('لا تملك صلاحية فتح الموردين.')); $wid = (int)ws('id');
    $v = function (string $k, int $m) use ($p) { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', is_scalar($p[$k] ?? '') ? (string)($p[$k] ?? '') : '')), 0, $m); }; $em = mb_strtolower($v('email', 190)); if (!ms_vendor_card($em, $box, null)) throw new RuntimeException(t('لم تعد هذه الشركة في قائمة الموردين.')); $id = (int)ms_vendor($em)['id'];
    $ph = $v('phone', 40); if ($ph !== '' && strlen((string)preg_replace('/\D/', '', $ph)) < 7) { if (!$auto) throw new RuntimeException(t('رقم الهاتف غير صحيح. اكتبه مع رمز الدولة، أو اتركه فارغًا.')); $ph = ''; }
    ai_lock('ms_vc', $wid, 5); unset($GLOBALS['__settings']); $did = false;
    try {
        $seen = array_filter(ms_vc_seen()); $mk = ms_vc_mark($em);
        if (!$auto || !in_array($mk, $seen, true)) {
            $st = db()->prepare('SELECT id, name, title, phone FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? AND LOWER(email) = ? ORDER BY id LIMIT 1'); $st->execute([$id, $wid, $em]);
            if ($c = $st->fetch()) { if (!$auto) { $u = db()->prepare("UPDATE vendor_contacts SET name = IF(name IN ('', '-') AND ? <> '', ?, name), title = IF(COALESCE(title, '') = '', NULLIF(?, ''), title), phone = IF(COALESCE(phone, '') = '', NULLIF(?, ''), phone) WHERE id = ?"); $u->execute([$v('name', 160), $v('name', 160), $v('title', 160), $ph, (int)$c['id']]); $did = $u->rowCount() > 0; } }
            else { db()->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, notes) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$id, $wid, $v('name', 160), $v('title', 160) ?: null, $em, $ph ?: null, $auto ? t('أُضيف تلقائيًا من توقيع رسالة بريد. تأكد من الرقم قبل استخدامه.') : null]); $did = true; }
            if (!in_array($mk, $seen, true)) { $seen[] = $mk; save_setting('mi_vc_' . $wid, implode(',', array_slice($seen, -3000))); }
            if ($did) log_activity('vendors.contact', '#' . $id . ' · ' . ($v('name', 160) ?: $em));
        }
    } finally { ai_unlock('ms_vc', $wid); }
    return ['did' => $did, 'v' => ms_vendor_card($em, $box, null)];
}

/** عميل من رسالة. المورد لا يصبح عميلًا إلا بطلب صريح: both */
function ms_lead_add(array $p): array
{
    if (!ms_crm()) throw new RuntimeException(t('لا تملك صلاحية إضافة عملاء.'));
    $v = function (string $k) use ($p) { return trim((string)preg_replace('/\s+/u', ' ', is_scalar($p[$k] ?? '') ? (string)($p[$k] ?? '') : '')); };
    if ($v('name') === '') throw new RuntimeException(t('اكتب اسم العميل.')); if (!filter_var($v('email'), FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('هذا العنوان غير صحيح: %s', mb_substr($v('email'), 0, 80)));
    if (empty($p['both']) && ($vn = ms_vendor($v('email')))) throw new RuntimeException(t('هذا المرسل من «%s» في قائمة الموردين، فلا يُضاف إلى العملاء.', (string)$vn['name']));
    if ($v('phone') !== '' && crm_norm_phone($v('phone')) === '') throw new RuntimeException(t('رقم الهاتف غير صحيح. اكتبه مع رمز الدولة، أو اتركه فارغًا.'));
    if (($ph = crm_norm_phone($v('phone'))) !== '' && !crm_dup_lead(0, '', $v('email')) && ($o = crm_dup_lead(0, $ph, ''))) throw new RuntimeException(crm_can_edit($o) // الهاتف وحده لا يكفي للدمج: قد يكون رقم الشركة
        ? t('هذا الرقم مسجّل للعميل «%s». امسح الرقم لإضافة المرسل عميلًا جديدًا، أو افتح ملف «%s» وأضف إليه هذا البريد.', (string)$o['name'], (string)$o['name']) : t('هذا الرقم مسجّل لعميل لدى زميل آخر. امسح الرقم لإضافة المرسل عميلًا جديدًا.'));
    $l = crm_lead_upsert(['name' => $v('name'), 'company' => $v('company'), 'title' => $v('title'), 'email' => $v('email'), 'phone' => $v('phone'), 'owner_id' => crm_uid() ?: null, 'respect_owner' => 1]);
    if (!empty($l['locked'])) throw new RuntimeException(t('هذه البيانات مسجّلة بالفعل لعميل لدى زميل آخر.'));
    if (empty($l['merged'])) crm_act_add((int)$l['id'], 'note', note('أُضيف من رسالة بريد')); return $l;
}

/** من راسلوك من شركة المرسل: من بريد العضو نفسه فقط، ولا يُحفظ شيء. البريد المجاني ليس شركة */
function ms_people(int $uid, string $em, string $e): array
{
    $e = mb_strtolower(trim($e)); if (!filter_var($e, FILTER_VALIDATE_EMAIL) || mo_base($e) === '') return ['p' => []];
    $d = mo_base($e); $o = [];
    $j = mi_get($uid, $em, uc_ms_root(uc_mail_get($uid, $em)) . '/messages?$top=250&$select=from,receivedDateTime,isDraft&$search=' . rawurlencode('"from:' . $d . '"'));
    foreach ((array)($j['value'] ?? []) as $x) {
        $f = mi_who((array)($x['from'] ?? [])); $k = mb_strtolower($f['e']); $t = (string)($x['receivedDateTime'] ?? '');
        if (!empty($x['isDraft']) || !filter_var($k, FILTER_VALIDATE_EMAIL) || $k === mb_strtolower($em) || mo_base($k) !== $d) continue;
        if (!isset($o[$k])) $o[$k] = ['n' => $f['n'], 'e' => $k, 'c' => 0, 't' => $t]; $o[$k]['c']++; if ($t > $o[$k]['t']) { $o[$k]['t'] = $t; $o[$k]['n'] = $f['n']; }
    }
    usort($o, function ($a, $b) { return strcmp($b['t'], $a['t']); }); $n = count($o); $kd = $o ? mi_kinds(array_column($o, 'e')) : [];
    return ['p' => array_map(function ($x) use ($kd) { return ['n' => $x['n'], 'e' => $x['e'], 'c' => $x['c'], 'd' => fmt_date($x['t'], 'd/m/Y'), 'k' => $kd[$x['e']] ?? '']; }, array_slice($o, 0, 50)), 'n' => $n, 'more' => !empty($j['@odata.nextLink'])];
}
