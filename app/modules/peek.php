<?php
/** معاينة صغيرة لعميل أو مورد عند الوقوف على اسمه: ما يكفي للقرار، والملف الكامل بضغطة */
function peek_lead(array $l): array
{
    $c = crm_lead_card($l); $sg = crm_stages(); $r = [];
    if ($c['company'] !== '') $r[] = [t('الشركة'), $c['company'], 1];
    if ($c['last'] !== '') $r[] = [t('آخر تواصل'), $c['last'], 0];
    if ($l['next_at'] && !in_array($l['stage'], ['won', 'lost'], true)) $r[] = [t('المتابعة القادمة'), fmt_date($l['next_at'], 'd/m/Y H:i'), 0];
    if ($c['value'] > 0) $r[] = [t('قيمة الصفقة'), number_format($c['value']), 0];
    return ['ok' => true, 'k' => t('عميل'), 'name' => $c['name'], 'sub' => $c['title'], 'st' => (string)($sg[$l['stage']] ?? ''), 'rows' => $r, 'tel' => $c['phone'], 'mail' => $c['email'], 'wa' => $c['wa'], 'img' => '', 'url' => url('prospects', ['lead' => $c['id']])];
}
function peek_vendor(int $wid, array $v): array
{
    $q = db()->prepare('SELECT COUNT(*) FROM vendor_contacts WHERE workspace_id = ? AND vendor_id = ?'); $q->execute([$wid, (int)$v['id']]); $n = (int)$q->fetchColumn(); $r = []; $st = vendors_st_names();
    if (trim((string)($v['brief'] ?? '')) !== '' && ($b = json_decode((string)$v['brief'], true)) && is_string($tx = ($b['desc'] ?? '') ?: ($b['about'] ?? '')) && trim($tx) !== '') $r[] = [t('نبذة'), mb_strimwidth(preg_replace('/\s+/u', ' ', trim($tx)), 0, 140, '…'), 1];
    if ($n) $r[] = [t('الأشخاص'), (string)$n, 0];
    if ((string)$v['domain'] !== '') $r[] = [t('الموقع'), (string)$v['domain'], 1];
    return ['ok' => true, 'k' => empty($v['is_vendor']) && !empty($v['is_dist']) ? t('موزّع') : t('مورد'), 'name' => (string)$v['name'], 'sub' => '', 'st' => (string)($st[$v['status'] ?? ''] ?? ''), 'rows' => $r, 'tel' => (string)($v['phone'] ?? ''), 'mail' => (string)($v['email'] ?? ''), 'wa' => '', 'img' => (string)$v['domain'] !== '' ? url('vendors', ['ajax' => 'logo', 'id' => (int)$v['id']]) : '', 'url' => url('vendors') . '#v=' . (int)$v['id']];
}
/** مسار داخلي صالح للعرض في نصف الشاشة، وإلا نص فارغ */
function split_path($u): string
{
    if (!is_string($u) || $u === '' || strlen($u) > 1500 || !preg_match('#^/(?![/\\\\])[^\s\\\\<>"\']*$#', $u) || strpos($u, '//') !== false && strpos($u, '//') < strcspn($u, '?#')) return '';
    parse_str((string)parse_url($u, PHP_URL_QUERY), $q); $pg = is_string($q['p'] ?? null) ? $q['p'] : basename((string)parse_url($u, PHP_URL_PATH));
    return in_array($pg, ['split', 'logout', 'switch', 'login', 'pref', 'impersonate_stop'], true) ? '' : $u;
}
