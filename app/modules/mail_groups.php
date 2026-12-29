<?php
/** مجموعات مستلمين خاصة بصاحبها داخل شركته، وأكثر من توقيع لكل بريد مع توقيع مختلف للردود */
const MGP_N = 50; const MGP_E = 50; const SGM_N = 5;

function mgp_key(int $wid, int $uid): string { return 'mi_grp_' . $wid . '_' . $uid; }
function mgp_list(int $wid, int $uid): array { $l = json_decode((string)setting(mgp_key($wid, $uid), ''), true); return array_values((array)($l['l'] ?? [])); }
function mgp_save(int $wid, int $uid, array $p): array
{
    $id = (int)(is_string($p['id'] ?? null) ? $p['id'] : 0); $del = ($p['del'] ?? '') === '1'; $n = mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub(is_string($p['name'] ?? null) ? $p['name'] : '', 'UTF-8'))), 0, 60); $em = [];
    if (!$del) {
        if ($n === '') throw new RuntimeException(t('اكتب اسم المجموعة.')); $raw = is_string($p['mails'] ?? null) ? $p['mails'] : ''; $em = mi_addrs((string)preg_replace('/[^,;،؛\n<]*<([^>\n]+)>/u', ' $1 ', mb_substr($raw, 0, 20000)));
        if (!$em) throw new RuntimeException(t('أضف عنوان بريد واحدًا على الأقل.')); if (count($em) > MGP_E) throw new RuntimeException(t('الحد الأقصى 50 عنوانًا في المجموعة.'));
    }
    $r = setting_json_edit(mgp_key($wid, $uid), function (array $s) use ($id, $del, $n, $em) {
        $l = (array)($s['l'] ?? []); $nx = max(1, (int)($s['nx'] ?? 1)); if ($id && !in_array($id, array_column($l, 'i'), true)) throw new RuntimeException(t('لم نجد هذه المجموعة. ربما حُذفت.'));
        if ($del) return ['l' => array_values(array_filter($l, function ($x) use ($id) { return $x['i'] !== $id; })), 'nx' => $nx];
        foreach ($l as $x) if ($x['i'] !== $id && mb_strtolower($x['n']) === mb_strtolower($n)) throw new RuntimeException(t('توجد مجموعة بهذا الاسم.'));
        if ($id) { foreach ($l as $k => $x) if ($x['i'] === $id) $l[$k] = ['i' => $id, 'n' => $n, 'e' => $em]; } else { if (count($l) >= MGP_N) throw new RuntimeException(t('الحد الأقصى 50 مجموعة.')); $l[] = ['i' => $nx++, 'n' => $n, 'e' => $em]; }
        usort($l, function ($a, $b) { return strcoll($a['n'], $b['n']); }); return ['l' => $l, 'nx' => $nx];
    });
    return array_values($r['l']);
}

/* ---------- التواقيع ---------- */
function sgm_name(int $me, string $k): string { return 'mi_sgm_' . $me . '_' . $k; }
/** التوقيع الأول يبقى في مكانه القديم، وما بعده بجانبه */
function sgm_box(string $k, int $i): string { return $i > 1 ? $k . '#' . $i : $k; }
function sgm_norm(array $m): array
{
    $l = []; foreach ((array)($m['l'] ?? []) as $x) if (is_array($x) && ($i = (int)($x['i'] ?? 0)) > 0 && $i <= SGM_N) $l[$i] = ['i' => $i, 'n' => (string)($x['n'] ?? '')]; $l += [1 => ['i' => 1, 'n' => '']]; ksort($l);
    $d = function (string $k) use ($m, $l): int { $v = (int)($m[$k] ?? 1); return $v === 0 || isset($l[$v]) ? $v : 1; }; return ['l' => array_values($l), 'nw' => $d('nw'), 're' => $d('re')];
}
function sgm_get(int $me, string $k): array { return sgm_norm(json_decode((string)setting(sgm_name($me, $k), ''), true) ?: []); }
/** ما تحتاجه الصفحة: أسماء التواقيع، ونص الافتراضي منها فقط لأن الصور داخله */
function sgm_page(int $me, string $k): array { $m = sgm_get($me, $k); foreach ($m['l'] as $n => $x) $m['l'][$n]['h'] = in_array($x['i'], [$m['nw'], $m['re']], true) ? sig_get($me, sgm_box($k, $x['i'])) : null; return $m; }
function sgm_has(int $me, string $k, int $i): bool { return in_array($i, array_column(sgm_get($me, $k)['l'], 'i'), true); }
function sgm_edit(int $me, string $k, array $p): array
{
    $op = is_string($p['op'] ?? null) ? $p['op'] : ''; $id = (int)(is_string($p['sid'] ?? null) ? $p['sid'] : 0); $n = mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub(is_string($p['name'] ?? null) ? $p['name'] : '', 'UTF-8'))), 0, 40); $add = 0;
    setting_json_edit(sgm_name($me, $k), function (array $s) use ($op, $id, $n, $p, &$add) {
        $m = sgm_norm($s); $ids = array_column($m['l'], 'i'); $dup = function (int $not) use ($m, $n) { foreach ($m['l'] as $x) if ($x['i'] !== $not && $x['n'] !== '' && mb_strtolower($x['n']) === mb_strtolower($n)) throw new RuntimeException(t('يوجد توقيع بهذا الاسم.')); };
        if ($op === 'add') { if ($n === '') throw new RuntimeException(t('اكتب اسم التوقيع.')); $dup(0); for ($i = 2; $i <= SGM_N && in_array($i, $ids, true); $i++); if ($i > SGM_N) throw new RuntimeException(t('الحد الأقصى 5 تواقيع لكل بريد.')); $m['l'][] = ['i' => $add = $i, 'n' => $n]; }
        elseif ($op === 'name' && in_array($id, $ids, true)) { if ($n === '') throw new RuntimeException(t('اكتب اسم التوقيع.')); $dup($id); foreach ($m['l'] as $j => $x) if ($x['i'] === $id) $m['l'][$j]['n'] = $n; }
        elseif ($op === 'del' && $id > 1 && in_array($id, $ids, true)) $m['l'] = array_values(array_filter($m['l'], function ($x) use ($id) { return $x['i'] !== $id; }));
        elseif ($op === 'def') foreach (['nw', 're'] as $d) { $v = (int)(is_string($p[$d] ?? null) ? $p[$d] : 1); if ($v !== 0 && !in_array($v, $ids, true)) throw new RuntimeException(t('لم نجد هذا التوقيع. ربما حُذف.')); $m[$d] = $v; }
        else throw new RuntimeException(t('لم نجد هذا التوقيع. ربما حُذف.'));
        return sgm_norm($m);
    });
    if ($add) sig_put($me, sgm_box($k, $add), ''); /* رقم قديم لا يعيد نص توقيع محذوف */ if ($op === 'del') db()->prepare('DELETE FROM mail_sigs WHERE user_id = ? AND box = ?')->execute([$me, sgm_box($k, $id)]);
    return ['m' => sgm_page($me, $k), 'add' => $add];
}
