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
    if ($o['company'] === '' && $d !== '' && !preg_match(MS_FREE, $d)) { $p = explode('.', $d); $n = count($p); $c = $n > 2 && preg_match('/^(com|co|net|org|gov|edu)$/', $p[$n - 2]) ? $p[$n - 3] : $p[max(0, $n - 2)]; $o['company'] = mb_convert_case($c, MB_CASE_TITLE); }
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
    $st = ['open' => t('مفتوحة'), 'won' => t('رابحة'), 'lost' => t('خاسرة')]; $cur = (string)setting('crm_currency_' . $wid, '');
    return ['id' => $id, 'n' => (string)$l['name'], 'c' => trim((string)$l['title'] . ' · ' . (string)$l['company'], ' ·'), 'st' => (string)(crm_stages()[$l['stage']] ?? $l['stage']), 'o' => $ow, 'ph' => (string)$l['phone'],
        'nx' => $l['next_at'] ? fmt_date((string)$l['next_at'], 'd/m/Y') : '', 'u' => url('prospects', ['lead' => $id]), 'a' => $ac,
        'dl' => array_map(function ($x) use ($st, $cur) { return ['t' => (string)$x['title'], 'v' => (float)$x['value'] ? trim(number_format((float)$x['value']) . ' ' . $cur) : '', 's' => $st[$x['status']] ?? '']; }, $d->fetchAll())];
}

function ms_lead_add(array $p): array
{
    if (!ms_crm()) throw new RuntimeException(t('لا تملك صلاحية إضافة عملاء.'));
    $v = function (string $k) use ($p) { return trim((string)preg_replace('/\s+/u', ' ', is_scalar($p[$k] ?? '') ? (string)($p[$k] ?? '') : '')); };
    if ($v('name') === '') throw new RuntimeException(t('اكتب اسم العميل.')); if (!filter_var($v('email'), FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('هذا العنوان غير صحيح: %s', mb_substr($v('email'), 0, 80)));
    if ($v('phone') !== '' && crm_norm_phone($v('phone')) === '') throw new RuntimeException(t('رقم الهاتف غير صحيح. اكتبه مع رمز الدولة، أو اتركه فارغًا.'));
    if (($ph = crm_norm_phone($v('phone'))) !== '' && !crm_dup_lead(0, '', $v('email')) && ($o = crm_dup_lead(0, $ph, ''))) throw new RuntimeException(crm_can_edit($o) // الهاتف وحده لا يكفي للدمج: قد يكون رقم الشركة
        ? t('هذا الرقم مسجّل للعميل «%s». امسح الرقم لإضافة المرسل عميلًا جديدًا، أو افتح ملف «%s» وأضف إليه هذا البريد.', (string)$o['name'], (string)$o['name']) : t('هذا الرقم مسجّل لعميل لدى زميل آخر. امسح الرقم لإضافة المرسل عميلًا جديدًا.'));
    $l = crm_lead_upsert(['name' => $v('name'), 'company' => $v('company'), 'title' => $v('title'), 'email' => $v('email'), 'phone' => $v('phone'), 'owner_id' => crm_uid() ?: null, 'respect_owner' => 1]);
    if (!empty($l['locked'])) throw new RuntimeException(t('هذه البيانات مسجّلة بالفعل لعميل لدى زميل آخر.'));
    if (empty($l['merged'])) crm_act_add((int)$l['id'], 'note', t('أُضيف من رسالة بريد')); return $l;
}
