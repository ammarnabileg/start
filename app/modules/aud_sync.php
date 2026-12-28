<?php
/** التحديث اليومي لقائمة مرفوعة من شريحة عملاء. متوقف حتى يفعّله المستخدم، ويعمل بصلاحيات من فعّله.
    نحفظ ما أُرسل فعلًا (ad_aud_people) لنزيل من خرج من الشريحة أو حُذف أو ألغى الاشتراك بالقيم نفسها */

function aud_sync_seg(array $in): array { $o = []; foreach (['crm_stage', 'crm_src', 'crm_new', 'crm_idle'] as $k) { $v = is_scalar($in[$k] ?? null) ? mb_substr(trim((string)$in[$k]), 0, 40) : ''; if ($v !== '') $o[$k] = $v; } return $o; }
function aud_sync_label(array $g): string
{
    if (!empty($g['co_source'])) return (aud_company_sources()[$g['co_source']] ?? $g['co_source']) . (!empty($g['co_q']) ? ' (' . $g['co_q'] . ')' : '');
    $o = []; if (!empty($g['crm_stage'])) $o[] = crm_stages()[$g['crm_stage']] ?? $g['crm_stage']; if (!empty($g['crm_src'])) $o[] = crm_sources()[$g['crm_src']] ?? $g['crm_src'];
    if (!empty($g['crm_new'])) $o[] = t('أُضيفوا خلال آخر %s يوم', (int)$g['crm_new']); if (!empty($g['crm_idle'])) $o[] = t('بلا تواصل منذ %s', act_days((int)$g['crm_idle']));
    return $o ? implode(lang() === 'ar' ? '، ' : ', ', $o) : t('كل العملاء');
}
/** @return array<string,array> رقم الجمهور => صف التحديث */
function aud_syncs(): array
{
    try { $st = db()->prepare('SELECT * FROM ad_aud_sync WHERE workspace_id = ?'); $st->execute([(int)ws('id')]); return array_column($st->fetchAll(PDO::FETCH_ASSOC), null, 'audience_id'); } catch (Throwable $e) { return []; }
}
/** تفعيل أو تغيير الشريحة. $sent = ما أُرسل الآن من عملاء الشركة، فلا يُرسل مرة أخرى غدًا */
function aud_sync_on(string $conn, string $acc, string $plat, string $audId, string $name, array $seg, array $sent): void
{
    $w = (int)ws('id'); db()->prepare('INSERT INTO ad_aud_sync (workspace_id, conn_id, acc_id, platform, audience_id, name, seg, created_by, last_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE seg = VALUES(seg), name = VALUES(name), created_by = VALUES(created_by), last_at = NOW(), fails = 0, last_err = NULL, state = 1')->execute([$w, $conn, $acc, $plat, $audId, mb_substr($name, 0, 200), json_encode($seg, JSON_UNESCAPED_UNICODE), (int)(current_user()['id'] ?? 0)]);
    $st = db()->prepare('SELECT id FROM ad_aud_sync WHERE workspace_id = ? AND audience_id = ?'); $st->execute([$w, $audId]); aud_sync_keep((int)$st->fetchColumn(), $sent);
}
function aud_sync_off(string $audId): void { db()->prepare('DELETE FROM ad_aud_sync WHERE workspace_id = ? AND audience_id = ?')->execute([(int)ws('id'), $audId]); }
function aud_sync_keep(int $sid, array $rows): void
{
    foreach (array_chunk(array_values($rows), 500) as $ch) { $v = []; foreach ($ch as $r) array_push($v, $sid, aud_sync_h($r), $r['email'] ?? '', $r['phone'] ?? ''); db()->prepare('INSERT IGNORE INTO ad_aud_people (sync_id, h, email, phone) VALUES ' . implode(',', array_fill(0, count($ch), '(?, ?, ?, ?)')))->execute($v); }
}
function aud_sync_h(array $r): string { return md5(($r['email'] ?? '') . '|' . ($r['phone'] ?? '')); }
/** من فعّله ما زال عضوًا له الصلاحيتان؟ */
function aud_sync_allowed(array $s): bool
{
    $st = db()->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $st->execute([(int)$s['workspace_id'], (int)$s['created_by']]); $role = (string)$st->fetchColumn();
    $src = (string)(json_decode((string)($s['seg'] ?? ''), true)['co_source'] ?? ''); $pg = ['competitors' => 'competitors', 'awards' => 'tender_awards', 'agencies' => 'tender_awards'][$src] ?? ''; // المهمة تعمل بدور المالك، فنفحص مصدر من فعّلها
    return $role !== '' && !array_diff(array_merge(['ads.spend', 'crm.manage'], $pg !== '' ? [page_permission($pg) ?: 'ads.view'] : []), role_permissions($role, (int)$s['workspace_id']));
}
/** تشغيلة واحدة: [أُضيف، أُزيل] */
function aud_sync_run(Zernio $z, array $s): array
{
    $sid = (int)$s['id']; $stop = function (string $why) use ($sid) { db()->prepare('UPDATE ad_aud_sync SET state = 0, last_err = ?, last_at = NOW() WHERE id = ?')->execute([mb_substr($why, 0, 300), $sid]); return [0, 0]; };
    if (!aud_sync_allowed($s)) return $stop(t('توقف التحديث لأن من فعّله لم يعد يملك الصلاحية. فعّله من حسابك إن أردت.'));
    $seg = (array)json_decode((string)$s['seg'], true); if (!empty($seg['co_source'])) return aud_sync_companies($z, $s, $seg, $stop);
    $add = $rem = 0;
    try {
        $hit = false; foreach (ads_audiences($z, (string)$s['conn_id'], (string)$s['acc_id']) as $a) if ((string)($a['id'] ?? '') === (string)$s['audience_id'] && ($a['type'] ?? '') === 'customer_list') $hit = true;
        if (!$hit) return $stop(t('توقف التحديث لأن الجمهور لم يعد في هذا الحساب.'));
        $want = []; foreach (aud_people_crm((array)json_decode((string)$s['seg'], true), (string)$s['platform']) as $r) $want[aud_sync_h($r)] = $r;
        $st = db()->prepare('SELECT h, email, phone FROM ad_aud_people WHERE sync_id = ?'); $st->execute([$sid]); $have = []; foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $have[$r['h']] = array_filter(['email' => $r['email'], 'phone' => $r['phone']]);
        $new = array_diff_key($want, $have); $old = array_diff_key($have, $want); $path = '/v1/ads/audiences/' . rawurlencode((string)$s['audience_id']) . '/users';
        // الإزالة أولًا: من تغير رقمه وبقي بريده يُزال ثم يُضاف، لا العكس
        foreach (array_chunk($old, 5000, true) as $ch) {
            $z->request('DELETE', $path, [], ['users' => array_values($ch)]); $rem += count($ch);
            foreach (array_chunk(array_keys($ch), 500) as $hs) db()->prepare('DELETE FROM ad_aud_people WHERE sync_id = ? AND h IN (' . implode(',', array_fill(0, count($hs), '?')) . ')')->execute(array_merge([$sid], $hs));
            // من بقي في الشريحة ببريد المُزال أو جواله يُعاد إرساله
            $gone = []; foreach ($ch as $r) foreach ($r as $v) $gone[$v] = 1; $back = []; foreach ($want as $h => $r) foreach ($r as $v) if (isset($gone[$v])) $back[$h] = $new[$h] = $r;
            // ونمحو تسجيله الآن: إن فشلت الإضافة بعد هذا عاد غدًا كشخص جديد
            foreach (array_chunk(array_keys($back), 500) as $hs) db()->prepare('DELETE FROM ad_aud_people WHERE sync_id = ? AND h IN (' . implode(',', array_fill(0, count($hs), '?')) . ')')->execute(array_merge([$sid], $hs));
        }
        foreach (array_chunk($new, 5000, true) as $ch) { $z->request('POST', $path, [], ['users' => array_values($ch)]); aud_sync_keep($sid, $ch); $add += count($ch); }
        db()->prepare('UPDATE ad_aud_sync SET last_at = NOW(), last_add = ?, last_rem = ?, fails = 0, last_err = NULL WHERE id = ?')->execute([$add, $rem, $sid]);
    } catch (ZernioException $ex) { // نعيد غدًا، وبعد خمس مرات متتالية نتوقف ونقول ذلك
        db()->prepare('UPDATE ad_aud_sync SET last_at = NOW(), last_add = ?, last_rem = ?, fails = fails + 1, state = IF(fails >= 5, 0, 1), last_err = ? WHERE id = ?')->execute([$add, $rem, mb_substr(ads_err($ex), 0, 300), $sid]);
    }
    return [$add, $rem];
}
/** حقول مصدر الشركات المحفوظة مع التحديث الأسبوعي */
function aud_sync_co(array $in, array $rows): array
{
    $o = []; foreach (['co_source' => 30, 'co_months' => 3, 'co_country' => 2, 'co_q' => 80, 'companies' => 20000] as $k => $n) { $v = is_scalar($in[$k] ?? null) ? mb_substr(trim((string)$in[$k]), 0, $n) : ''; if ($v !== '') $o[$k] = $v; }
    return $o + ['n' => count($rows), 'h' => md5(json_encode($rows, JSON_UNESCAPED_UNICODE))];
}
/** قائمة الشركات مرة كل أسبوع. LinkedIn تستبدلها كاملة، فلا نرسل قائمة انكمشت فجأة لأن المصدر تعطل */
function aud_sync_companies(Zernio $z, array $s, array $g, callable $stop): array
{
    $up = function (string $err, int $a = 0, int $b = 0, ?array $g2 = null) use ($s, $g) { db()->prepare('UPDATE ad_aud_sync SET last_at = NOW(), last_add = ?, last_rem = ?, last_err = ?, seg = ?, fails = IF(? = \'\', 0, fails + 1), state = IF(fails >= 5, 0, 1) WHERE id = ?')->execute([$a, $b, $err !== '' ? mb_substr($err, 0, 300) : null, json_encode($g2 ?? $g, JSON_UNESCAPED_UNICODE), $err, (int)$s['id']]); return [$a, $b]; };
    try {
        $hit = false; foreach (ads_audiences($z, (string)$s['conn_id'], (string)$s['acc_id']) as $a) if ((string)($a['id'] ?? '') === (string)$s['audience_id'] && ($a['type'] ?? '') === 'company_list') $hit = true;
        if (!$hit) return $stop(t('توقف التحديث لأن الجمهور لم يعد في هذا الحساب.'));
        $co = aud_company_form($g); $n = count($co); $was = (int)($g['n'] ?? 0);
        if ($n < $was / 2) return $up(t('لم نحدّث القائمة لأن عدد الشركات نزل من %s إلى %s. راجع المصدر.', ads_num($was), ads_num($n)));
        $new = aud_sync_co($g, $co); if ($new['h'] === ($g['h'] ?? '')) return $up('');
        $z->request('POST', '/v1/ads/audiences/' . rawurlencode((string)$s['audience_id']) . '/companies', [], ['companies' => $co]);
        return $up('', max(0, $n - $was), max(0, $was - $n), $new);
    } catch (ZernioException $ex) { return $up(ads_err($ex)); } catch (RuntimeException $ex) { return $up($ex->getMessage()); }
}
/** من المهمة الدورية: كل قائمة مرة كل 24 ساعة، بحد وقت للشركة */
function aud_sync_tick(): int
{
    $st = db()->prepare('SELECT * FROM ad_aud_sync WHERE workspace_id = ? AND state = 1 AND last_at < DATE_SUB(NOW(), INTERVAL 23 HOUR) AND (seg NOT LIKE \'%"co_source"%\' OR last_at < DATE_SUB(NOW(), INTERVAL 167 HOUR)) ORDER BY last_at LIMIT 10'); $st->execute([(int)ws('id')]); $l = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$l || !module_enabled('ads') || !module_enabled('crm') || !($z = zernio_or_null())) return 0;
    $n = 0; $t0 = microtime(true); foreach ($l as $s) { if (microtime(true) - $t0 > 40) break; [$a, $b] = aud_sync_run($z, $s); $n += $a + $b; } return $n;
}
/** إزالة شخص من كل القوائم المرفوعة في حسابات الشركة: [عدد القوائم، أسماء ما تعذر] */
function aud_erase(Zernio $z, array $targets, array $who): array
{
    $ok = 0; $bad = []; $seen = [];
    foreach ($targets as $t) {
        $plat = (string)($t['conn']['platform'] ?? ''); $row = aud_phone_ok($plat) ? $who : array_intersect_key($who, ['email' => 1]); if (!$row) continue;
        try { $list = ads_audiences($z, (string)$t['conn']['_id'], (string)$t['acc']['id']); } catch (ZernioException $e) { if (aud_types_for($plat)) $bad[] = (string)($t['acc']['name'] ?? $t['acc']['id']); continue; }
        foreach ($list as $a) { $id = (string)($a['id'] ?? ''); if ($id === '' || isset($seen[$id]) || ($a['type'] ?? '') !== 'customer_list') continue; $seen[$id] = 1;
            try { $z->request('DELETE', '/v1/ads/audiences/' . rawurlencode($id) . '/users', [], ['users' => [$row]]); $ok++; } catch (ZernioException $e) { $bad[] = (string)($a['name'] ?? $id); } }
    }
    return [$ok, array_values(array_unique($bad))];
}
