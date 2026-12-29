<?php
/** شركة المرسل من صفحة البريد: إضافتها إلى الشركات المستهدفة أو الموردين أو المنافسين. المضافة في أي منها لا تُعرض */

/** نطاق الشركة نفسه: sales.acme.com.sa يصبح acme.com.sa. فارغ لخدمات البريد العامة */
function mo_base(string $em): string
{
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) return '';
    $p = explode('.', mb_strtolower(substr((string)strrchr($em, '@'), 1))); $n = count($p);
    $k = $n > 2 && strlen($p[$n - 1]) === 2 && preg_match('/^(com|co|net|org|gov|edu|ac|sch|med|mil|biz|info|ltd|or|ne|go)$/', $p[$n - 2]) ? 3 : 2;
    $d = implode('.', array_slice($p, -$k)); return preg_match(MS_FREE, $d) || tg_free_mail($d) ? '' : tg_domain($d);
}

/** هل الشركة مسجّلة في أي من القوائم الثلاث؟ */
function mo_has(int $wid, string $d): bool
{
    $lk = '%.' . addcslashes($d, '%_\\'); $q = db()->prepare('SELECT 1 FROM crm_companies WHERE workspace_id = ? AND hidden = 0 AND (domain = ? OR domain LIKE ? OR ext_id = ?) LIMIT 1'); $q->execute([$wid, $d, $lk, tg_ext($d)]); if ($q->fetchColumn()) return true;
    $c = tg_find($wid, 'domain = ? OR ext_id = ?', [$d, tg_ext($d)]); if ($c && !(int)$c['hidden']) return true; // المدموجة في شركة باقية
    if (setting('vendors_db_v8', '') === '1') {
        $q = db()->prepare("SELECT 1 FROM vendors WHERE workspace_id = ? AND (domain IN (?, ?) OR domain LIKE ? OR email LIKE ? OR email LIKE ?) LIMIT 1"); $a = [$d, 'www.' . $d, $lk, '%@' . addcslashes($d, '%_\\'), '%@' . $lk]; $q->execute(array_merge([$wid], $a)); if ($q->fetchColumn()) return true;
        $q = db()->prepare('SELECT 1 FROM vendor_contacts WHERE workspace_id = ? AND (email LIKE ? OR email LIKE ?) LIMIT 1'); $q->execute([$wid, $a[3], $a[4]]); if ($q->fetchColumn()) return true;
    }
    $q = db()->prepare('SELECT url FROM competitors WHERE workspace_id = ?'); $q->execute([$wid]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $u) { $h = strtolower((string)parse_url((string)$u, PHP_URL_HOST)); if ($h === $d || substr($h, -strlen($d) - 1) === '.' . $d) return true; }
    return false;
}

/** ما يُعرض تحت الرسالة: ['d' النطاق، 'n' الاسم، 'k' الأزرار المتاحة لدور العضو] أو null */
function mo_card(string $em, string $box, string $name): ?array
{
    $d = mo_base($em); if ($d === '' || $d === mo_base($box)) return null;
    $k = []; if (ms_crm()) $k[] = 't'; if (module_enabled('crm') && can('vendors.view') && can('vendors.edit')) $k[] = 'v'; if (module_enabled('competitors') && can('competitors.view') && can('competitors.manage')) $k[] = 'c';
    if (!$k || mo_has((int)ws('id'), $d)) return null;
    $n = trim(ms_sig($name, $em, '')['company']); return ['d' => $d, 'n' => $n !== '' ? $n : $d, 'k' => $k];
}

/** يضيف الشركة إلى قائمة واحدة. لا يستهلك رصيدًا ولا يستخدم الذكاء الاصطناعي */
function mo_add(string $em, string $box, string $kind): array
{
    $wid = (int)ws('id'); if (!ai_lock('mail_org', $wid, 8)) throw new RuntimeException(t('تُنفَّذ إضافة أخرى الآن. أعد المحاولة بعد لحظات.'));
    try {
        $c = mo_card($em, $box, ''); if (!$c) throw new RuntimeException(t('هذه الشركة مضافة بالفعل، أو لا يمكن إضافتها من هذا البريد.'));
        if (!in_array($kind, $c['k'], true)) throw new RuntimeException(t('ليست لديك صلاحية الإضافة إلى هذه القائمة.'));
        if ($kind === 't') {
            $r = tg_add($c['d'], false); if (!$r['dup'] && !$r['back']) db()->prepare('UPDATE crm_companies SET name = ? WHERE id = ? AND workspace_id = ? AND name = domain')->execute([$c['n'], $r['id'], $wid]);
            log_activity('crm.target_add', $c['d']); return ['u' => url('crm', ['open' => $r['id']]), 'm' => t('أُضيفت «%s» إلى الشركات المستهدفة.', $c['n'])];
        }
        if ($kind === 'c') {
            $r = comp_add($wid, $c['n'], 'https://' . $c['d']); if (isset($r['err'])) throw new RuntimeException((string)$r['err']);
            return ['u' => url('competitors') . '#c' . (int)$r['id'], 'm' => t('أُضيفت «%s» إلى المنافسين.', $c['n'])]; // الدورة التالية تقرأ موقعه
        }
        vendors_db13();
        if (!ai_lock('vendor_dom', $wid, 5)) throw new RuntimeException(t('يحفظ زميل شركة أخرى الآن. أعد المحاولة بعد لحظات.'));
        try {
            db()->prepare("INSERT INTO vendors (workspace_id, name, domain, services, status, rating, created_by, is_dist, is_vendor) VALUES (?, ?, ?, '[]', 'potential', 0, ?, 0, 1)")->execute([$wid, $c['n'], $c['d'], (int)(current_user()['id'] ?? 0) ?: null]); $id = (int)db()->lastInsertId();
        } finally { ai_unlock('vendor_dom', $wid); }
        log_activity('vendors.save', '#' . $id); return ['u' => url('vendors') . '#v=' . $id, 'm' => t('أُضيفت «%s» إلى الموردين.', $c['n'])];
    } finally { ai_unlock('mail_org', $wid); }
}
