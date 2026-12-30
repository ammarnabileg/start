<?php
/**
 * تنظيم البريد: تسميات ملونة، وتثبيت، وحالة المحادثة، وتبويبات الوارد، وأرشفة رسائل مرسل دفعة واحدة.
 * العلامة تُحفظ برقم الرسالة عند Microsoft وبصمة المحادثة، بلا عنوان ولا نص. في البريد المشترك يراها كل من يقرأ الصندوق، والتثبيت لصاحبه فقط.
 */
const MT_ST = ['open', 'wait', 'done'];
const MT_COL = ['green', 'blue', 'violet', 'orange', 'rose', 'gray'];
const MT_PIN = 20;
const MT_KEEP = 3000; // أقصى عدد علامات للصندوق الواحد

function mt_key(int $wid, array $bx): string { return 'mi_lab_' . $wid . '_' . $bx['id']; }
function mt_labels(int $wid, array $bx): array
{
    $l = json_decode((string)setting(mt_key($wid, $bx), ''), true); $o = []; foreach ((array)($l['l'] ?? []) as $x) if (is_array($x) && (int)($x['i'] ?? 0) > 0) $o[] = ['i' => (int)$x['i'], 'n' => mb_substr((string)($x['n'] ?? ''), 0, 40), 'c' => in_array($x['c'] ?? '', MT_COL, true) ? $x['c'] : 'gray']; return $o;
}
/** إضافة تسمية أو تعديلها أو حذفها. حذفها يزيلها عن رسائلها فقط */
function mt_label_save(int $wid, array $bx, array $p): array
{
    $s = function (string $k) use ($p): string { return is_string($p[$k] ?? null) ? trim($p[$k]) : ''; }; $id = (int)$s('id'); $del = $s('del') === '1'; $n = mb_substr((string)preg_replace('/\s+/u', ' ', mb_scrub($s('name'), 'UTF-8')), 0, 40); $c = in_array($s('color'), MT_COL, true) ? $s('color') : 'gray'; $er = '';
    if (!$del && $n === '') throw new RuntimeException(t('اكتب اسم التسمية.'));
    setting_json_edit(mt_key($wid, $bx), function ($d) use ($id, $del, $n, $c, &$er) {
        $d = is_array($d) ? $d : []; $l = array_values((array)($d['l'] ?? [])); $nx = max((int)($d['nx'] ?? 1), 1); $hit = false;
        if (!$del) foreach ($l as $x) if ((int)$x['i'] !== $id && mb_strtolower((string)$x['n']) === mb_strtolower($n)) { $er = 'dup'; return $d; }
        if ($id) { foreach ($l as $k => $x) if ((int)$x['i'] === $id) { $hit = true; if ($del) unset($l[$k]); else $l[$k] = ['i' => $id, 'n' => $n, 'c' => $c]; } if (!$hit) { $er = 'no'; return $d; } }
        else { if (count($l) >= 30) { $er = 'max'; return $d; } $l[] = ['i' => $nx, 'n' => $n, 'c' => $c]; $nx++; }
        return ['l' => array_values($l), 'nx' => $nx];
    });
    if ($er !== '') throw new RuntimeException(['dup' => t('توجد تسمية بهذا الاسم.'), 'no' => t('لم تعد هذه التسمية موجودة.'), 'max' => t('يمكنك إضافة 30 تسمية. احذف واحدة أولًا.')][$er]);
    if ($del) db()->prepare("DELETE FROM mail_marks WHERE workspace_id = ? AND box_id = ? AND kind = 'label' AND slot = ?")->execute([$wid, $bx['id'], $id]);
    unset($GLOBALS['__settings']); return mt_labels($wid, $bx);
}
/** وضع علامة على رسائل أو رفعها */
function mt_mark(int $wid, int $uid, array $bx, array $p): array
{
    $k = is_string($p['kind'] ?? null) ? $p['kind'] : ''; $v = is_string($p['v'] ?? null) ? $p['v'] : ''; $on = ($p['on'] ?? '') === '1'; $ids = mk_ids($p); $slot = 0; $who = ''; $c = array_keys($ids); $in = implode(',', array_fill(0, count($c), '?'));
    if ($k === 'pin') $slot = $uid; elseif ($k === 'label') { $slot = (int)$v; if (!in_array($slot, array_column(mt_labels($wid, $bx), 'i'), true)) throw new RuntimeException(t('لم تعد هذه التسمية موجودة.')); } elseif ($k === 'state') { if ($on && !in_array($v, MT_ST, true)) throw new RuntimeException(t('طلب غير صحيح.')); $who = $v; } else throw new RuntimeException(t('طلب غير صحيح.'));
    if (!$on) { db()->prepare("DELETE FROM mail_marks WHERE workspace_id = ? AND box_id = ? AND kind = ? AND slot = ? AND conv IN ($in)")->execute(array_merge([$wid, $bx['id'], $k, $slot], $c)); return ['st' => mk_state($wid, $bx['id'], $uid, $c)]; }
    if ($k === 'pin') { $q = db()->prepare("SELECT COUNT(*) FROM mail_marks WHERE workspace_id = ? AND box_id = ? AND box = ? AND kind = 'pin' AND slot = ? AND conv NOT IN ($in)"); $q->execute(array_merge([$wid, $bx['id'], $bx['em'], $uid], $c)); if ((int)$q->fetchColumn() + count($c) > MT_PIN) throw new RuntimeException(t('يمكنك تثبيت %s رسالة. ألغِ تثبيت إحداها أولًا.', (string)MT_PIN)); }
    $q = db()->prepare("SELECT COUNT(*) FROM mail_marks WHERE workspace_id = ? AND box_id = ? AND kind IN ('pin', 'label', 'state')"); $q->execute([$wid, $bx['id']]); if ((int)$q->fetchColumn() + count($c) > MT_KEEP) throw new RuntimeException(t('وصل عدد العلامات في هذا البريد إلى الحد الأقصى. أزل بعض التسميات القديمة أولًا.'));
    foreach ($ids as $cv => $i) mk_put($wid, $bx, $k, $uid, $slot, $cv, $i, 0, $who); return ['st' => mk_state($wid, $bx['id'], $uid, $c)];
}
/** رقم الرسالة يتغير عند نقلها، فتتبعه علامتها */
function mt_moved(int $wid, array $bx, array $done): void
{
    $q = db()->prepare('UPDATE mail_marks SET msg = ? WHERE workspace_id = ? AND box_id = ? AND msg = ?'); foreach ($done as $d) if (($d['id'] ?? '') !== '' && ($d['old'] ?? '') !== '' && $d['id'] !== $d['old']) $q->execute([$d['id'], $wid, $bx['id'], $d['old']]);
}
/** رسائل علامة واحدة: pin أو label:رقم أو state:حالة. العناوين تُقرأ من Microsoft وقت العرض */
function mt_view(int $wid, int $uid, array $bx, string $v): array
{
    [$k, $a] = explode(':', $v . ':', 3); if (!in_array($k, ['pin', 'label', 'state'], true)) throw new RuntimeException(t('طلب غير صحيح.')); $w = $k === 'pin' ? ' AND slot = ' . $uid : ($k === 'label' ? ' AND slot = ' . (int)$a : '');
    $q = db()->prepare("SELECT msg, who FROM mail_marks WHERE workspace_id = ? AND box_id = ? AND box = ? AND kind = ?$w ORDER BY since DESC, id DESC LIMIT 200"); $q->execute([$wid, $bx['id'], $bx['em'], $k]); $r = $q->fetchAll(); if ($k === 'state' && !in_array($a, MT_ST, true)) throw new RuntimeException(t('طلب غير صحيح.'));
    if ($k === 'state' && $a !== 'open') $r = array_filter($r, function ($x) use ($a) { return $x['who'] === $a; });
    [$m, $gone] = mt_fetch($bx, array_slice(array_column($r, 'msg'), 0, 100)); $o = mi_mrows($m, $bx['id'], $bx['em'], false);
    if ($k === 'state') $o = array_values(array_filter($o, function ($x) use ($a) { return $x['st'] === $a; })); usort($o, function ($x, $y) { return $y['ts'] <=> $x['ts']; });
    return ['items' => $o, 'gone' => $gone, 'more' => count($r) > 100];
}
/** رسائل بأرقامها. [الرسائل، عدد ما لم يعد موجودًا] */
function mt_fetch(array $bx, array $ids): array
{
    $ids = array_values(array_unique(array_filter($ids))); if (!$ids) return [[], 0]; $root = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $rq = []; foreach ($ids as $n => $i) $rq['m' . $n] = $root . '/messages/' . rawurlencode($i) . '?$select=' . MI_SEL; $o = mn_batch($bx, $rq); return [array_values($o), count($ids) - count($o)];
}
function mt_pins(int $wid, int $uid, array $bx): array
{
    $q = db()->prepare("SELECT msg FROM mail_marks WHERE workspace_id = ? AND box_id = ? AND box = ? AND kind = 'pin' AND slot = ? ORDER BY since DESC, id DESC LIMIT " . MT_PIN); $q->execute([$wid, $bx['id'], $bx['em'], $uid]); $l = $q->fetchAll(PDO::FETCH_COLUMN); return $l ? mi_mrows(mt_fetch($bx, $l)[0], $bx['id'], $bx['em'], false) : [];
}
/** النشرات والرسائل الآلية: من عنوان المرسل أو صيغة إلغاء الاشتراك في المعاينة */
function mt_bulk(string $e, string $s): bool { return preg_match(MF_BOT, $e) || preg_match('/^(marketing|campaigns?|promo(tions?)?|offers?|deals|mailer|news[a-z]*|digest|community|events?|webinars?)[@._+-]/i', $e) || preg_match('/@(e?mail|news|newsletters?|mailer|mkt|marketing|campaigns?|em|e|t|go|info)\.[^@]+\.[a-z]{2,}$/i', $e) || preg_match(MF_BULK, $s); }
function mt_class(array $x): string { return $x['k'] !== '' ? $x['k'] : (mt_bulk($x['f']['e'], $x['s'] . ' ' . $x['p']) ? 'n' : 'o'); }
/** المرسل قد يكون عميلًا وموردًا معًا، فيظهر في التبويبين */
function mt_in(array $x, string $tab): bool { return mt_class($x) === $tab || ($tab === 'c' && !empty($x['cl'])); }
/** تبويب من الوارد: نقرأ 100 رسالة في المرة ونتوقف عند 25 مطابقة أو 600 رسالة */
function mt_tab(int $uid, string $em, array $f, string $skip, string $tab): array
{
    $off = max(0, (int)$skip); $o = []; $nx = ''; $t0 = microtime(true); $r = [];
    for ($n = 0; $n < 6; $n++) {
        $r = mi_list($uid, $em, $f, (string)$off, 100);
        foreach ($r['items'] as $i => $x) { if (mt_in($x, $tab)) $o[] = $x; if (count($o) >= MI_PAGE) { $last = $i === count($r['items']) - 1; $nx = $last ? $r['next'] : (string)($off + $i + 1); break 2; } }
        $nx = $r['next']; $off += 100; if ($nx === '' || microtime(true) - $t0 > 15) break;
    }
    return ['items' => $o, 'td' => $r['td'], 'yd' => $r['yd'], 'total' => null, 'next' => $nx, 'pins' => []];
}
/** أرشفة كل رسائل المرسل في الوارد: عدد أولًا، ثم 50 في كل طلب حتى تنتهي */
function mt_from(string $e): string { $e = mb_strtolower(trim($e)); if (!filter_var($e, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('طلب غير صحيح.')); return rawurlencode("from/emailAddress/address eq '" . str_replace("'", "''", $e) . "'"); }
function mt_from_count(array $bx, string $e): int { return (int)(mi_get($bx['id'], $bx['em'], uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/mailFolders/inbox/messages?$top=1&$count=true&$select=id&$filter=' . mt_from($e))['@odata.count'] ?? 0); }
function mt_sweep(int $uid, array $bx, string $e): array
{
    if ($bx['sh']) throw new RuntimeException(t('إدارة الرسائل متاحة لبريدك الشخصي فقط.')); $l = (array)(mi_get($bx['id'], $bx['em'], uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/mailFolders/inbox/messages?$top=' . MG_MAX . '&$select=id&$filter=' . mt_from($e))['value'] ?? []);
    $ids = array_values(array_filter(array_map(function ($x) { return (string)($x['id'] ?? ''); }, $l))); if (!$ids) return ['done' => [], 'bad' => 0, 'left' => 0]; return mg_mail($uid, $bx, ['op' => 'move', 'to' => 'archive', 'ids' => json_encode($ids)]) + ['left' => count($ids) === MG_MAX ? 1 : 0];
}
