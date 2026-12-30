<?php
/** مجموعات مستلمين خاصة بصاحبها داخل شركته */
const MGP_N = 50; const MGP_E = 50;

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
