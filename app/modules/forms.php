<?php
/**
 * نظام النماذج (بديل نماذج جوجل): عدة نماذج لكل شركة، لكل نموذج أسئلته وإعداداته وردوده.
 * النماذج نفسها محفوظة في الإعدادات (frm_list_<wid>)، والردود في جدول frm_responses.
 * الرابط العام: index.php?p=lead_form&w=ID&t=TOKEN&f=FORM_ID
 */

function frm_all(int $wid): array
{
    $l = json_decode((string)setting('frm_list_' . $wid, ''), true);
    return is_array($l) ? array_values(array_filter($l, 'is_array')) : [];
}

function frm_save_all(int $wid, array $list): void
{
    save_setting('frm_list_' . $wid, json_encode(array_values($list), JSON_UNESCAPED_UNICODE));
}

function frm_get(int $wid, string $id): ?array
{
    foreach (frm_all($wid) as $f) if ((string)($f['id'] ?? '') === $id) return frm_norm($f);
    return null;
}

function frm_put(int $wid, array $f): array
{
    $f = frm_norm($f); $f['updated'] = time();
    $all = frm_all($wid); $done = false;
    foreach ($all as $i => $x) if ((string)($x['id'] ?? '') === $f['id']) { $all[$i] = $f; $done = true; }
    if (!$done) $all[] = $f;
    frm_save_all($wid, $all);
    return $f;
}

function frm_delete(int $wid, string $id): void
{
    frm_save_all($wid, array_values(array_filter(frm_all($wid), function ($x) use ($id) { return (string)($x['id'] ?? '') !== $id; })));
}

/** القيم الافتراضية لكل نموذج */
function frm_norm(array $f): array
{
    $f += ['id' => 'f' . bin2hex(random_bytes(4)), 'title' => '', 'desc' => '', 'color' => '#078A4C', 'thanks' => '', 'on' => 1,
        'contact' => 'req', 'company' => 0, 'message' => 0, 'book' => 0, 'lead' => 1, 'limit' => 0, 'close_at' => '', 'notify' => 1, 'owner' => 0, 'bk_days' => [0, 1, 2, 3, 4], 'bk_from' => '10:00', 'bk_to' => '17:00', 'bk_len' => 30, 'bk_ahead' => 14, 'bk_notice' => 3, 'q' => [], 'created' => time(), 'updated' => time()];
    if (!preg_match('/^#[0-9a-f]{6}$/i', (string)$f['color'])) $f['color'] = '#078A4C';
    if (!in_array($f['contact'], ['req', 'opt', 'off'], true)) $f['contact'] = 'req';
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

/** النموذج الافتراضي: يُنشأ مرة واحدة من إعدادات النموذج القديم وأسئلته */
function frm_bootstrap(int $wid): void
{
    return; // أُلغي: النماذج تُنشأ من الصفر من صفحة النماذج
    if (!frm_all($wid)) {
        $cfg = json_decode((string)setting('crm_form_cfg_' . $wid, ''), true) ?: [];
        frm_put($wid, ['title' => (string)($cfg['title'] ?? '') ?: t('نموذج التواصل'), 'thanks' => (string)($cfg['thanks'] ?? ''), 'color' => (string)($cfg['color'] ?? '#078A4C'),
            'company' => (int)!empty($cfg['company']), 'message' => (int)!empty($cfg['message']), 'book' => 1, 'on' => setting('crm_form_on_' . $wid, '1') === '1' ? 1 : 0,
            'q' => !empty($cfg['qualify']) ? cap_questions($cfg) : []]);
    }
    save_setting('frm_boot_' . $wid, '1');
}

function frm_db(): void
{
    static $ok = false; if ($ok) return; $ok = true;
    db()->exec('CREATE TABLE IF NOT EXISTS frm_responses (
        id INT AUTO_INCREMENT PRIMARY KEY, workspace_id INT NOT NULL, form_id VARCHAR(20) NOT NULL, lead_id INT NULL,
        answers MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (workspace_id, form_id, created_at)) DEFAULT CHARSET=utf8mb4');
}

function frm_add_response(int $wid, string $fid, ?int $leadId, array $answers): void
{
    try { frm_db(); db()->prepare('INSERT INTO frm_responses (workspace_id, form_id, lead_id, answers) VALUES (?, ?, ?, ?)')->execute([$wid, $fid, $leadId ?: null, json_encode($answers, JSON_UNESCAPED_UNICODE)]); }
    catch (Throwable $e) { error_log('frm: ' . $e->getMessage()); }
}

function frm_count(int $wid, string $fid): int
{
    try { frm_db(); $s = db()->prepare('SELECT COUNT(*) FROM frm_responses WHERE workspace_id = ? AND form_id = ?'); $s->execute([$wid, $fid]); return (int)$s->fetchColumn(); }
    catch (Throwable $e) { return 0; }
}

function frm_responses(int $wid, string $fid, int $limit = 500): array
{
    try { frm_db(); $s = db()->prepare('SELECT id, lead_id, answers, created_at FROM frm_responses WHERE workspace_id = ? AND form_id = ? ORDER BY id DESC LIMIT ' . max(1, min(5000, $limit))); $s->execute([$wid, $fid]);
        return array_map(function ($r) { $r['answers'] = json_decode((string)$r['answers'], true) ?: []; return $r; }, $s->fetchAll(PDO::FETCH_ASSOC)); }
    catch (Throwable $e) { return []; }
}

/** هل النموذج مفتوح لاستقبال ردود؟ يرجع سبب الإغلاق أو '' */
function frm_closed_reason(int $wid, array $f): string
{
    if (empty($f['on'])) return t('هذا النموذج لا يستقبل ردودًا حاليًا.');
    if (!empty($f['close_at']) && strtotime((string)$f['close_at'] . ' 23:59:59') < time()) return t('انتهى موعد استقبال الردود على هذا النموذج.');
    if ((int)$f['limit'] > 0 && frm_count($wid, (string)$f['id']) >= (int)$f['limit']) return t('اكتمل العدد المطلوب من الردود على هذا النموذج.');
    return '';
}

/** إعدادات حجز النموذج بصيغة crm_book_slots */
function frm_book_cfg(array $f): array
{
    $tm = function ($v, $d) { return preg_match('/^\d{2}:\d{2}$/', (string)$v) ? (string)$v : $d; };
    return ['days' => array_values(array_map('intval', (array)($f['bk_days'] ?? [0, 1, 2, 3, 4]))), 'from' => $tm($f['bk_from'] ?? '', '10:00'), 'to' => $tm($f['bk_to'] ?? '', '17:00'),
        'len' => max(15, min(240, (int)($f['bk_len'] ?? 30))), 'ahead' => max(1, min(60, (int)($f['bk_ahead'] ?? 14))), 'notice' => max(0, min(168, (int)($f['bk_notice'] ?? 3))), 'title' => '', 'color' => (string)($f['color'] ?? '#078A4C')];
}
function frm_can_edit(array $f): bool
{
    $me = (int)(current_user()['id'] ?? 0);
    return can('crm.manage') || is_ws_owner() || ((int)($f['owner'] ?? 0) > 0 && (int)$f['owner'] === $me);
}
function frm_user_names(): array
{
    try { $s = db()->query('SELECT id, name FROM users'); $o = []; foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(int)$r['id']] = (string)$r['name']; return $o; } catch (Throwable $e) { return []; }
}

/** إعدادات الحجز من سؤال «موعد» */
function frm_slot_cfg(array $q, string $color = '#078A4C'): array
{
    $b = (array)($q['b'] ?? []);
    return frm_book_cfg(['bk_days' => $b['d'] ?? [0, 1, 2, 3, 4], 'bk_from' => $b['f'] ?? '10:00', 'bk_to' => $b['to'] ?? '17:00', 'bk_len' => $b['len'] ?? 30, 'bk_ahead' => $b['ah'] ?? 14, 'bk_notice' => $b['nt'] ?? 3, 'color' => $color]);
}
