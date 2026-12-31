<?php
/**
 * من يرى أي عميل، ونقل العميل بين البائعين، وطلب النقل والموافقة عليه.
 * crm.view: عملاؤه، ومن لا مسؤول لهم ما لم تُخفهم الشركة. crm.all: يرى الكل ولا يعدّل. crm.assign: ينقل ويوافق. crm.manage: كل شيء.
 */
function crm_sees_all(): bool { return can('crm.all'); }
/** العملاء بلا مسؤول يراهم المدير وحده؟ مغلق ما لم تفعّله الشركة */
function crm_free_hidden(): bool { return setting('crm_free_mgr_' . (int)ws('id'), '0') === '1'; }
/** تتمة شرط «عملاؤه»: ومن لا مسؤول لهم، إن سمحت الشركة. يُكتب داخل القوسين بعد owner_id = ... */
function crm_free_sql(string $col = 'owner_id'): string { return crm_free_hidden() ? '' : " OR $col IS NULL OR $col = 0"; }
function crm_can_see(array $l): bool { return crm_sees_all() || crm_can_edit($l); }

function crm_moves_db(): void
{
    static $ok = false; if ($ok || ($ok = setting('crm_moves_db', '') === '1')) return;
    $pdo = db(); $pdo->query("SELECT GET_LOCK('crm_moves_db', 10)")->fetchColumn();
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_moves (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, lead_id INT UNSIGNED NOT NULL, from_id INT UNSIGNED NOT NULL, to_id INT UNSIGNED NOT NULL,
            why VARCHAR(500) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'open', decided_by INT UNSIGNED NULL, note VARCHAR(500) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_at DATETIME NULL,
            KEY ws_open (workspace_id, status, lead_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        save_setting('crm_moves_db', '1'); $ok = true;
    } finally { $pdo->query("SELECT RELEASE_LOCK('crm_moves_db')")->fetchColumn(); }
}
function crm_member_name(int $id): string
{
    foreach (crm_members() as $m) if ((int)$m['id'] === $id) return (string)$m['name'];
    $q = db()->prepare('SELECT u.name FROM users u JOIN workspace_users w ON w.user_id = u.id WHERE u.id = ? AND w.workspace_id = ?'); $q->execute([$id, (int)ws('id')]); return (string)($q->fetchColumn() ?: '');
}
/** الطلبات المفتوحة التي يحق للمستخدم رؤيتها: كلها لمن يوافق، وطلباته هو لغيره. الصاحب تغيّر = الطلب لم يعد قائمًا */
function crm_moves_sql(): string { return 'SELECT m.lead_id FROM crm_moves m JOIN crm_leads ml ON ml.id = m.lead_id AND ml.workspace_id = m.workspace_id AND ml.owner_id = m.from_id WHERE m.workspace_id = ' . (int)ws('id') . " AND m.status = 'open'" . (can('crm.assign') ? '' : ' AND m.from_id = ' . (int)crm_uid()); }
function crm_moves_open(array $leadIds): array
{
    $leadIds = array_filter(array_map('intval', $leadIds)); if (!$leadIds) return []; crm_moves_db();
    $q = db()->prepare("SELECT m.* FROM crm_moves m JOIN crm_leads l ON l.id = m.lead_id AND l.workspace_id = m.workspace_id AND l.owner_id = m.from_id WHERE m.workspace_id = ? AND m.status = 'open' AND m.lead_id IN (" . implode(',', $leadIds) . ')' . (can('crm.assign') ? '' : ' AND m.from_id = ' . (int)crm_uid())); $q->execute([(int)ws('id')]);
    $o = []; foreach ($q->fetchAll() as $r) $o[(int)$r['lead_id']] = ['id' => (int)$r['id'], 'from' => crm_member_name((int)$r['from_id']), 'to' => crm_member_name((int)$r['to_id']), 'toId' => (int)$r['to_id'], 'why' => (string)$r['why'], 'at' => act_ago((string)$r['created_at']), 'dec' => can('crm.assign'), 'mine' => (int)$r['from_id'] === (int)crm_uid()];
    return $o;
}
/** ما تعرضه نافذة العميل عن النقل */
function crm_move_state(array $l): array
{
    return ['req' => crm_moves_open([(int)$l['id']])[(int)$l['id']] ?? null, 'ask' => !can('crm.assign') && (int)$l['owner_id'] === (int)crm_uid() && $l['owner_id'], 'ro' => !crm_can_edit($l), 'own' => (int)$l['owner_id'] ? crm_member_name((int)$l['owner_id']) : ''];
}
/** مهمة بلا صاحب على عميل: يراها من يرى العميل */
function crm_task_sql(int $uid): string { return crm_sees_all() ? '' : ' AND (t.lead_id IS NULL OR l.owner_id = ' . $uid . crm_free_sql('l.owner_id') . ')'; }
/** ينفّذ داخل معاملة، ويعيد مرة واحدة إن تعارض قفلان. داخل معاملة قائمة يعمل ضمنها */
function crm_tx(callable $f)
{
    $pdo = db(); if ($pdo->inTransaction()) return $f($pdo);
    for ($k = 0; ; $k++) {
        $pdo->beginTransaction();
        try { $r = $f($pdo); $pdo->commit(); return $r; }
        catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if ($k > 1 || !($e instanceof PDOException) || !in_array((int)($e->errorInfo[1] ?? 0), [1213, 1205], true)) throw $e; usleep(random_int(20000, 80000)); }
    }
}
/**
 * ينقل العملاء إلى مسؤول آخر، ومعهم مهامهم المفتوحة وصفقاتهم المفتوحة التي كانت لصاحبهم السابق. المغلق يبقى باسم من أغلقه.
 * يقفل العملاء ويقرأ مسؤولهم من جديد، فلا يعتمد على ما قُرئ قبل القفل.
 * @param array $ls صفوف crm_leads
 * @param ?int $was إن ذُكر: من تغيّر مسؤوله عنه يُترك
 * @return array ما انتقل: [lead: [رقم => المسؤول السابق]، task: [رقم => السابق]، deal: [رقم => السابق]]
 */
function crm_move_apply(array $ls, ?int $to, ?int $was = null): array
{
    $ids = array_values(array_unique(array_map(function ($l) { return (int)$l['id']; }, $ls))); if (!$ids) return ['lead' => [], 'task' => [], 'deal' => []]; sort($ids); crm_moves_db();
    return crm_tx(function (PDO $pdo) use ($ids, $to, $was) {
        $wid = (int)ws('id'); $uid = (int)crm_uid(); $by = []; $o = ['lead' => [], 'task' => [], 'deal' => []];
        $q = $pdo->prepare('SELECT id, COALESCE(owner_id, 0) o FROM crm_leads WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE'); $q->execute([$wid]);
        foreach ($q->fetchAll() as $r) { if (($was !== null && (int)$r['o'] !== $was) || (int)$r['o'] === (int)$to) continue; $by[(int)$r['o']][] = (int)$r['id']; $o['lead'][(int)$r['id']] = (int)$r['o']; }
        foreach ($by as $old => $l) {
            $in = implode(',', $l); $pdo->prepare("UPDATE crm_leads SET owner_id = ? WHERE workspace_id = ? AND id IN ($in)")->execute([$to, $wid]);
            if ($to) foreach (['task' => ['crm_tasks', 'user_id', 'done_at IS NULL'], 'deal' => ['crm_deals', 'owner_id', "status = 'open'"]] as $k => [$tb, $col, $on]) {
                $q = $pdo->prepare("SELECT id FROM $tb WHERE workspace_id = ? AND lead_id IN ($in) AND $on AND COALESCE($col, 0) = ? FOR UPDATE"); $q->execute([$wid, $old]); $x = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); if (!$x) continue;
                $pdo->prepare("UPDATE $tb SET $col = ? WHERE workspace_id = ? AND id IN (" . implode(',', $x) . ')')->execute([$to, $wid]); foreach ($x as $i) $o[$k][$i] = $old;
            }
            $q = $pdo->prepare("SELECT m.*, l.name FROM crm_moves m JOIN crm_leads l ON l.id = m.lead_id WHERE m.workspace_id = ? AND m.status = 'open' AND m.lead_id IN ($in) FOR UPDATE"); $q->execute([$wid]); $rq = $q->fetchAll();
            if ($rq) $pdo->prepare("UPDATE crm_moves SET status = 'gone', decided_by = ?, decided_at = NOW() WHERE workspace_id = ? AND status = 'open' AND lead_id IN ($in)")->execute([$uid ?: null, $wid]);
            foreach ($rq as $r) if ((int)$r['from_id'] !== $uid) crm_notify((int)$r['from_id'], null, 'move', $to ? ['نُقل العميل %s إلى %s، فأُغلق طلبك.', (string)$r['name'], crm_member_name($to)] : ['أُزيل المسؤول عن العميل %s، فأُغلق طلب نقله.', (string)$r['name']]);
        }
        return $o;
    });
}
/** تراجع عن crm_move_apply: كل عميل ما زال عند $was يعود إلى صاحبه، ومعه المهام والصفقات التي انتقلت وحدها. @return array [كم عاد، كم تُرك] */
function crm_move_back(array $b, int $was): array
{
    $mem = array_map('intval', array_column(crm_members(), 'id')); $want = []; foreach ((array)$b['lead'] as $id => $o) if ((int)$id > 0 && is_scalar($o) && (!(int)$o || in_array((int)$o, $mem, true))) $want[(int)$id] = (int)$o; $all = count((array)$b['lead']); if (!$want) return [0, $all];
    ksort($want); $wid = (int)ws('id'); $uid = (int)crm_uid();
    $done = crm_tx(function (PDO $pdo) use ($want, $was, $wid, $b, $mem) {
        $q = $pdo->prepare('SELECT id FROM crm_leads WHERE workspace_id = ? AND COALESCE(owner_id, 0) = ? AND id IN (' . implode(',', array_keys($want)) . ') ORDER BY id FOR UPDATE'); $q->execute([$wid, $was]); $ok = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); if (!$ok) return [];
        $in = implode(',', $ok); $u = $pdo->prepare('UPDATE crm_leads SET owner_id = ? WHERE id = ? AND workspace_id = ?'); foreach ($ok as $id) $u->execute([$want[$id] ?: null, $id, $wid]);
        foreach (['task' => ['crm_tasks', 'user_id'], 'deal' => ['crm_deals', 'owner_id']] as $k => [$tb, $col]) { $u = $pdo->prepare("UPDATE $tb SET $col = ? WHERE id = ? AND workspace_id = ? AND COALESCE($col, 0) = ? AND lead_id IN ($in)");
            foreach (array_slice((array)($b[$k] ?? []), 0, 5000, true) as $id => $o) if (is_scalar($o) && (!(int)$o || in_array((int)$o, $mem, true))) $u->execute([(int)$o ?: null, (int)$id, $wid, $was]); }
        return $ok; });
    $nm = array_column(crm_members(), 'name', 'id'); foreach ($done as $id) crm_act_add($id, 'note', $want[$id] ? note('تغيّر المسؤول إلى %s', note_raw((string)($nm[$want[$id]] ?? ''))) : note('أُزيل المسؤول'));
    return [count($done), $all - count($done)];
}
function crm_move_ask(array $l, int $to, string $why): void
{
    $wid = (int)ws('id'); $uid = (int)crm_uid(); $id = (int)$l['id']; crm_moves_db();
    if ((int)$l['owner_id'] !== $uid || !can('crm.view')) throw new CrmException(t('يطلب النقل المسؤول عن العميل فقط.'));
    if ($to === $uid || !in_array($to, array_map('intval', array_column(crm_members(), 'id')), true)) throw new CrmException(t('اختر زميلًا من فريق العملاء.'));
    if (mb_strlen($why = trim(mb_substr($why, 0, 500))) < 3) throw new CrmException(t('اكتب سبب النقل.'));
    $k = 'crm_move_' . $id; $g = db()->prepare('SELECT GET_LOCK(?, 5)'); $g->execute([$k]); $g->fetchColumn();
    try {
        db()->prepare("UPDATE crm_moves SET status = 'gone' WHERE workspace_id = ? AND lead_id = ? AND status = 'open' AND from_id <> ?")->execute([$wid, $id, $uid]);
        $q = db()->prepare("SELECT 1 FROM crm_moves WHERE workspace_id = ? AND lead_id = ? AND status = 'open'"); $q->execute([$wid, $id]); if ($q->fetchColumn()) throw new CrmException(t('يوجد طلب نقل لهذا العميل ينتظر القرار.'));
        db()->prepare('INSERT INTO crm_moves (workspace_id, lead_id, from_id, to_id, why) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $id, $uid, $to, $why]);
    } finally { db()->prepare('SELECT RELEASE_LOCK(?)')->execute([$k]); }
    crm_act_add($id, 'note', note_list([note('طلب نقل العميل إلى %s', note_raw(crm_member_name($to))), ': ' . $why], ''));
    foreach (ws_can_users('crm.assign') as $u) if ($u !== $uid) crm_notify($u, $id, 'move', ['%s يطلب نقل العميل %s إلى %s', (string)(current_user()['name'] ?? ''), (string)$l['name'], crm_member_name($to)]);
    log_activity('crm.move_ask', (string)$l['name']);
}
function crm_move_cancel(array $l): void
{
    crm_moves_db(); $q = db()->prepare("UPDATE crm_moves SET status = 'cancel', decided_at = NOW() WHERE workspace_id = ? AND lead_id = ? AND status = 'open' AND from_id = ?"); $q->execute([(int)ws('id'), (int)$l['id'], (int)crm_uid()]);
    if (!$q->rowCount()) throw new CrmException(t('صدر قرار في هذا الطلب من قبل. حدّث الصفحة.'));
    crm_act_add((int)$l['id'], 'note', note('أُلغي طلب نقل العميل')); log_activity('crm.move_cancel', (string)$l['name']);
}
/** قرار المدير. $to: بائع آخر غير المطلوب (0 = كما طُلب) */
function crm_move_decide(array $l, int $rid, bool $yes, int $to, string $note): int
{
    if (!can('crm.assign')) throw new CrmException(t('الموافقة على النقل متاحة لمن يملك صلاحية نقل العملاء.')); crm_moves_db();
    $wid = (int)ws('id'); $uid = (int)crm_uid(); $id = (int)$l['id']; $note = trim(mb_substr($note, 0, 500)); $old = t('صدر قرار في هذا الطلب من قبل. حدّث الصفحة.');
    [$l, $r, $to] = crm_tx(function (PDO $pdo) use ($rid, $wid, $id, $uid, $yes, $to, $note, $old) { // العميل يُقفل أولًا ثم الطلب، كترتيب النقل المباشر
        $q = $pdo->prepare('SELECT * FROM crm_leads WHERE id = ? AND workspace_id = ? FOR UPDATE'); $q->execute([$id, $wid]); $l = $q->fetch();
        $q = $pdo->prepare("SELECT * FROM crm_moves WHERE id = ? AND workspace_id = ? AND lead_id = ? AND status = 'open' FOR UPDATE"); $q->execute([$rid, $wid, $id]); $r = $q->fetch(); if (!$l || !$r || (int)$l['owner_id'] !== (int)$r['from_id']) throw new CrmException($old);
        $to = $to ?: (int)$r['to_id']; if ($yes && ($to === (int)$r['from_id'] || !in_array($to, array_map('intval', array_column(crm_members(), 'id')), true))) throw new CrmException(t('هذا العضو لم يعد ضمن فريق العملاء.'));
        $pdo->prepare('UPDATE crm_moves SET status = ?, decided_by = ?, decided_at = NOW(), note = ? WHERE id = ?')->execute([$yes ? 'ok' : 'no', $uid, $note ?: null, $rid]);
        if ($yes) crm_move_apply([$l], $to);
        return [$l, $r, $to];
    });
    $me = (string)(current_user()['name'] ?? ''); $nm = (string)$l['name']; $tn = crm_member_name($to);
    crm_act_add($id, 'note', note_list([$yes ? note('وافق على النقل. المسؤول الآن: %s', note_raw($tn)) : note('رُفض طلب النقل'), $note !== '' ? ': ' . $note : ''], ''));
    if ((int)$r['from_id'] !== $uid) crm_notify((int)$r['from_id'], $yes ? null : $id, 'move', $yes ? ['وافق %s على نقل العميل %s إلى %s', $me, $nm, $tn] : ($note !== '' ? ['رفض %s نقل العميل %s. السبب: %s', $me, $nm, $note] : ['رفض %s نقل العميل %s', $me, $nm]));
    if ($yes && $to !== $uid) crm_notify($to, $id, 'handoff', ['%s سلّمك العميل %s', $me, $nm]);
    log_activity($yes ? 'crm.move_ok' : 'crm.move_no', $nm . ($yes ? ' -> ' . $tn : '')); return $yes ? $to : (int)$r['from_id'];
}
/** شريط الطلب في صف العميل: القرار من القائمة نفسها */
function crm_move_strip(?array $m): string
{
    if (!$m) return ''; $txt = $m['mine'] ? t('طلبت نقله إلى %s، وينتظر القرار', $m['to']) : t('%1$s يطلب نقل العميل إلى %2$s', $m['from'], $m['to']);
    return '<span class="mv-row" data-mk-stop><span title="' . e($m['why']) . '">' . e($txt) . '</span>' . ($m['dec'] ? '<button type="button" class="y" data-mv-yes="' . $m['id'] . '">' . e(t('موافقة')) . '</button><button type="button" data-mv-no="' . $m['id'] . '">' . e(t('رفض')) . '</button>' : '') . '</span>';
}
