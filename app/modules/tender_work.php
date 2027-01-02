<?php
/** العمل على المنافسة داخل الشركة: المرحلة، والمسؤول، والموعد الداخلي، وقائمة المهام. ودرجة الملاءمة على بطاقات القائمة */

const TW_LATER = ['study', 'prep', 'applied', 'won', 'lost']; // مراحل بعد «محفوظة»
function tw_stages(): array { return ['fav' => t('محفوظة'), 'study' => t('ندرسها'), 'prep' => t('نجهّز العرض'), 'applied' => t('قُدّمت'), 'won' => t('فزنا بها'), 'lost' => t('لم نفز')]; }
const TW_TPL = ['شراء الكراسة ومراجعة الشروط', 'إرسال الاستفسارات قبل موعدها', 'تجهيز الضمان الابتدائي', 'إعداد العرض الفني', 'إعداد العرض المالي', 'المراجعة النهائية والتقديم'];

/** من يمكن إسناد منافسة إليه: الأعضاء الذين تفتح لهم صفحة المنافسات */
function tw_people(): array { return array_intersect_key(array_column(crm_members(), 'name', 'id'), array_flip(ws_can_users('crm.view'))); }

function tw_table(): void
{
    static $ok = false; if ($ok) return;
    try { db()->query('SELECT 1 FROM tender_work LIMIT 1'); } catch (Throwable $e) {
        db()->exec('CREATE TABLE IF NOT EXISTS tender_work (workspace_id INT UNSIGNED NOT NULL, tender_id INT UNSIGNED NOT NULL, owner_id INT UNSIGNED NULL, due DATE NULL, tasks MEDIUMTEXT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (workspace_id, tender_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
    try { db()->query('SELECT reqs FROM tender_work LIMIT 1'); } catch (Throwable $e) { try { db()->exec('ALTER TABLE tender_work ADD COLUMN reqs MEDIUMTEXT NULL'); } catch (Throwable $e2) { /* أضافها طلب آخر في اللحظة نفسها */ } }
    $ok = true;
}
/** الرقم الأصلي للإعلان المدموج: عمل واحد لكل المصادر */
function tw_id(int $tid): int { $M = tnd_merge(); return (int)($M['to'][$tid] ?? $tid); }
function tw_mark(int $tid): string { $st = db()->prepare('SELECT status FROM tender_marks WHERE workspace_id = ? AND tender_id = ?'); $st->execute([(int)ws('id'), $tid]); return (string)($st->fetchColumn() ?: ''); }
function tw_shape(array $r): array
{
    static $m = []; $wid = (int)ws('id'); if (!isset($m[$wid])) $m[$wid] = array_column(crm_members(), 'name', 'id');
    $tk = json_decode((string)($r['tasks'] ?? ''), true) ?: []; $rq = json_decode((string)($r['reqs'] ?? ''), true) ?: []; $o = (int)($r['owner_id'] ?? 0); if (!isset($m[$wid][$o])) $o = 0; // عضو غادر الشركة لا يبقى مسؤولًا
    return ['owner' => $o, 'name' => $o ? (string)$m[$wid][$o] : '', 'due' => (string)($r['due'] ?? ''), 'tasks' => array_values($tk), 'done' => count(array_filter($tk, fn($x) => !empty($x['d']))), 'n' => count($tk), 'reqs' => array_values($rq), 'rd' => trq_score($rq, $tk)];
}
/** المهام المقترحة تُحفظ بنصها الأصلي وتُعرض بلغة من يقرأ */
function tw_out(array $w): array { $w['reqs'] = trq_show($w['reqs']); foreach ($w['tasks'] as &$x) { if (!empty($x['k'])) $x['t'] = t($x['t']); unset($x['k']); } return $w; }
function tw_get(int $tid): array { tw_table(); $st = db()->prepare('SELECT * FROM tender_work WHERE workspace_id = ? AND tender_id = ?'); $st->execute([(int)ws('id'), tw_id($tid)]); return tw_shape($st->fetch() ?: []); }
/** ما يظهر على البطاقة: [المسؤول، الموعد، المنجز، الكل، متأخر؟] */
function tw_card(array $w): array
{
    if (!$w['owner'] && $w['due'] === '' && !$w['n']) return [];
    return [$w['name'], $w['due'] !== '' ? date('d/m/Y', (int)strtotime($w['due'])) : '', $w['done'], $w['n'], $w['due'] !== '' && $w['due'] < fmt_date(gmdate('Y-m-d H:i:s') . 'Z', 'Y-m-d') && ($w['done'] < $w['n'] || !$w['n']) ? 1 : 0, $w['owner'], $w['due']];
}
function tw_map(): array { tw_table(); $st = db()->prepare('SELECT * FROM tender_work WHERE workspace_id = ?'); $st->execute([(int)ws('id')]); $o = []; foreach ($st->fetchAll() as $r) if ($c = tw_card(tw_shape($r))) $o[(int)$r['tender_id']] = $c; return $o; }

/** تنبيه لا منع: الموعد الداخلي في الماضي أو بعد إغلاق المنافسة */
function tw_due_warn(string $due, ?string $deadline): string
{
    if ($due === '') return '';
    if ($due < fmt_date(gmdate('Y-m-d H:i:s') . 'Z', 'Y-m-d')) return t('حُفظ، لكن الموعد الداخلي في الماضي.');
    return $deadline && $due > fmt_date($deadline, 'Y-m-d') ? t('حُفظ، لكن الموعد الداخلي بعد إغلاق المنافسة (%s).', fmt_date($deadline, 'd/m/Y')) : '';
}
/** تذكير المسؤول داخل المنصة قبل 3 أيام ويوم من الموعد الداخلي ومن إغلاق المنافسة، مرة لكل موعد. لا يعمل إلا إذا فعّله المدير. يرجع عدد التذكيرات */
function tw_remind(): int
{
    tw_table(); $wid = (int)ws('id'); $now = fmt_date(gmdate('Y-m-d H:i:s') . 'Z', 'Y-m-d'); $may = tw_people();
    $st = db()->prepare("SELECT w.tender_id, w.owner_id, w.due, t.name, t.deadline FROM tender_work w JOIN tenders t ON t.id = w.tender_id LEFT JOIN tender_marks m ON m.workspace_id = w.workspace_id AND m.tender_id = w.tender_id
        WHERE w.workspace_id = ? AND w.owner_id IS NOT NULL AND COALESCE(m.status, '') NOT IN ('applied', 'won', 'lost', 'hidden')"); $st->execute([$wid]);
    $want = [];
    foreach ($st->fetchAll() as $r) { if (!isset($may[(int)$r['owner_id']])) continue;
        foreach (['due' => (string)$r['due'], 'end' => $r['deadline'] ? fmt_date($r['deadline'], 'Y-m-d') : ''] as $k => $d) { if ($d === '') continue;
            $left = (int)round((strtotime($d . ' UTC') - strtotime($now . ' UTC')) / 86400); if ($left < 0 || $left > 3) continue;
            $want[$r['tender_id'] . '|' . $k . '|' . $d . '|' . $r['owner_id'] . '|' . ($left <= 1 ? 1 : 3)] = [$k, $d, $r]; } }
    $new = []; if (!$want) return 0;
    setting_json_edit('tw_rem_' . $wid, function (array $v) use ($want, $now, &$new) { // تُسجَّل قبل الإرسال: تشغيلان معًا لا يكرران التذكير
        foreach ($v as $k => $_) if ((explode('|', (string)$k)[2] ?? '') < $now) unset($v[$k]);
        foreach ($want as $k => $x) if (!isset($v[$k])) { $v[$k] = 1; $new[] = $x; } return $v; });
    foreach ($new as [$k, $d, $r]) notif_add($wid, (int)$r['owner_id'], null, 'tender', [$k === 'due' ? 'تذكير: الموعد الداخلي %s لمنافسة: %s' : 'تذكير: تُغلق يوم %s منافسة: %s', date('d/m/Y', (int)strtotime($d)), mb_substr((string)$r['name'], 0, 140), '#' . $r['tender_id']]);
    return count($new);
}

/** تعديل واحد على العمل. المدير يغيّر كل شيء، والمسؤول عنها يدير المهام والموعد. يرجع [خطأ؟، العمل] */
function tw_edit(int $tid, string $op, string $v, bool $mgr): array
{
    $tid = tw_id($tid); $wid = (int)ws('id'); $me = (int)(current_user()['id'] ?? 0); tw_table(); $new = 0;
    db()->prepare('INSERT IGNORE INTO tender_work (workspace_id, tender_id) VALUES (?, ?)')->execute([$wid, $tid]);
    $pdo = db(); $pdo->beginTransaction(); // ضغطتان من شخصين معًا لا تمحو إحداهما الأخرى
    try {
        $st = $pdo->prepare('SELECT * FROM tender_work WHERE workspace_id = ? AND tender_id = ? FOR UPDATE'); $st->execute([$wid, $tid]); $r = $st->fetch(); $w = tw_shape($r); $tk = $w['tasks']; $er = '';
        if (!$mgr && ($w['owner'] !== $me || $op === 'owner')) $er = t('مالكش صلاحية.');
        elseif ($op === 'owner') { $o = (int)$v; if ($o && !isset(tw_people()[$o])) $er = t('هذا الشخص لا يملك صلاحية فتح المنافسات.'); else { $new = $o && $o !== $w['owner'] && $o !== $me ? $o : 0; $r['owner_id'] = $o ?: null; } }
        elseif ($op === 'due') { $d = DateTime::createFromFormat('!Y-m-d', $v); if ($v !== '' && (!$d || $d->format('Y-m-d') !== $v)) $er = t('اختر تاريخًا صحيحًا.'); else $r['due'] = $v === '' ? null : $v; }
        elseif ($op === 'add') { $x = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $v)), 0, 160); if ($x === '') $er = t('اكتب المهمة.'); elseif (count($tk) >= 40) $er = t('الحد الأقصى 40 مهمة لكل منافسة.'); else $tk[] = ['i' => bin2hex(random_bytes(4)), 't' => $x, 'd' => 0]; }
        elseif ($op === 'tpl') { if ($tk) $er = t('القائمة ليست فارغة.'); else foreach (TW_TPL as $x) $tk[] = ['i' => bin2hex(random_bytes(4)), 't' => $x, 'd' => 0, 'k' => 1]; }
        elseif ($op === 'tick' || $op === 'untick' || $op === 'del') { $hit = false; foreach ($tk as $i => $x) if ($x['i'] === $v) { $hit = true; if ($op === 'del') unset($tk[$i]); else $tk[$i] = ['i' => $x['i'], 't' => $x['t'], 'd' => $op === 'tick' ? 1 : 0] + (empty($x['k']) ? [] : ['k' => 1]) + ($op === 'tick' ? ['by' => (string)(current_user()['name'] ?? '')] : []); } if (!$hit) $er = t('هذه المهمة لم تعد موجودة.'); }
        elseif ($op === 'rq') { [$i, $s] = explode(':', $v . ':', 3); $hit = false; foreach ($w['reqs'] as $k => $x) if ($x['i'] === $i && in_array($s, ['', 'have', 'missing', 'na'], true)) { $hit = true; $w['reqs'] = trq_apply($w['reqs'], [$i => $s]); $one = [$w['reqs'][$k]]; } if (!$hit) $er = t('هذا الشرط لم يعد موجودًا.'); else $r['reqs'] = json_encode($w['reqs'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }
        else $er = t('طلب غير صحيح.');
        if ($er === '') { $r['tasks'] = $tk ? json_encode(array_values($tk), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null; $pdo->prepare('UPDATE tender_work SET owner_id = ?, due = ?, tasks = ?, reqs = ? WHERE workspace_id = ? AND tender_id = ?')->execute([$r['owner_id'], $r['due'], $r['tasks'], $r['reqs'] ?? null, $wid, $tid]); }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    if ($er === '' && !empty($one)) trq_learn($wid, $one);
    if ($er === '' && $new) { $st = db()->prepare('SELECT name FROM tenders WHERE id = ?'); $st->execute([$tid]); notif_add($wid, $new, null, 'tender', ['أصبحتَ المسؤول عن منافسة: %s', mb_substr((string)$st->fetchColumn(), 0, 140), '#' . $tid]); }
    return [$er, tw_shape($er === '' ? $r : ($r ?? []))];
}

/** شروط الكراسة بعد أن يقرر المستخدم الدخول. المدير أو المسؤول عن المنافسة فقط. يرجع هل حُفظت */
function tw_reqs_save(int $tid, array $l, bool $mgr): bool
{
    $w = tw_get($tid); $wid = (int)ws('id'); if (!$l || (!$mgr && $w['owner'] !== (int)(current_user()['id'] ?? 0))) return false;
    db()->prepare('INSERT INTO tender_work (workspace_id, tender_id, reqs) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE reqs = VALUES(reqs)')->execute([$wid, tw_id($tid), json_encode(array_values($l), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]); trq_learn($wid, $l); return true;
}

/** درجة ملاءمة المنافسات المطابقة، من التفاصيل المحفوظة وبالقواعد نفسها التي في النافذة. لا اتصال خارجي ولا ذكاء اصطناعي */
function tnd_fits(array $rows, int $max = 800): array
{
    $ids = []; foreach ($rows as $t) if ($t['hits'] && $t['mark'] !== 'hidden' && (!$t['deadline'] || strtotime($t['deadline']) > time())) { $ids[(int)$t['id']] = $t; if (count($ids) >= $max) break; }
    $o = []; if (!$ids || !function_exists('tnd_fit')) return $o; tnd_detail_col();
    foreach (array_chunk($ids, 200, true) as $c) { $d = db()->query('SELECT id, detail FROM tenders WHERE id IN (' . implode(',', array_keys($c)) . ')')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($c as $id => $t) { $f = tnd_fit($t, (array)json_decode((string)($d[$id] ?? ''), true)); if (isset($f['pct'])) $o[$id] = $f['pct']; } }
    return $o;
}
