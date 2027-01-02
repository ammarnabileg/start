<?php
/** الشركات المستهدفة: إضافة يدوية، وشركات تواصلت معنا، واقتراحات الذكاء الاصطناعي (مع Apollo). الضغط على شركة يفتح أشخاصها */
$wid = (int)ws('id');
$uid = (int)(current_user()['id'] ?? 0);
$canManage = can('crm.manage') || is_ws_owner();
$canReveal = can('crm.reveal') || is_ws_owner();
$canSpend = $canManage || $canReveal; // إكمال البيانات من Apollo يستهلك الرصيد
$hasApollo = crm_has_key();
$mine = crm_sees_all() ? null : $uid;
$J = function (array $a, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
// رسائلنا فقط تصل إلى المستخدم، وغيرها يُسجَّل في سجل الخادم
$why = function (Throwable $e) { if ($e instanceof CrmException) return $e->getMessage(); error_log('crm targets: ' . $e->getMessage()); return t('تعذّر تنفيذ الطلب الآن. حاول مرة أخرى.'); };
$getCo = function (int $id) use ($wid) { $st = db()->prepare('SELECT * FROM crm_companies WHERE id = ? AND workspace_id = ?'); $st->execute([$id, $wid]); return $st->fetch() ?: null; };
$person = function (array $l) { return ['id' => (int)$l['id'], 'name' => (string)$l['name'], 'title' => (string)$l['title'], 'email' => (string)$l['email'], 'phone' => (string)$l['phone'], 'url' => url('prospects', ['lead' => (int)$l['id']])]; };

$flt = function (array $a): array { return array_intersect_key($a, array_flip(['q', 'stat', 'ind', 'cty', 'st', 'ppl', 'sort', 'dir', 'max'])); };
// من أضاف نطاقًا يصححه خلال 10 دقائق، ولو لم يكن مديرًا
$domMine = function (int $id): bool { return (int)($_SESSION['tg_dom'][$id] ?? 0) > time() - 600; };
// نافذة الشركة: الأشخاص المعروفون + أهم الأشخاص من Apollo
if (($_GET['ajax'] ?? '') === 'company') {
    $co = $getCo((int)($_GET['id'] ?? 0)); if (!$co) $J(['ok' => false, 'missing' => true, 'error' => t('الشركة غير موجودة.')], 404);
    $fix = trim((string)$co['domain']) !== '' && ($canManage || $domMine((int)$co['id'])); sess_pause(); $part = !empty($_GET['more']) ? 'apollo' : (string)($_GET['part'] ?? ''); // المسجّلون عندنا في طلب مستقل، فلا ينتظرون Apollo
    $out = ['ok' => true, 'known' => [], 'others' => 0, 'apollo' => null, 'co' => ['name' => (string)$co['name'], 'domain' => (string)$co['domain'], 'linkedin' => (string)$co['linkedin'], 'phone' => (string)$co['phone'], 'about' => (string)$co['about'], 'fix' => $fix, 'form' => tg_form($co)]];
    if ($part === 'activity') $J(['ok' => true] + tg_activity((int)$co['id'], $mine));
    $out['co']['owner'] = (int)$co['owner_id']; if ($co['owner_id']) { $st = db()->prepare('SELECT name FROM users WHERE id = ?'); $st->execute([(int)$co['owner_id']]); $out['co']['ownern'] = (string)$st->fetchColumn(); }
    if ($part !== 'apollo') {
        $st = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND company_id = ?' . ($mine === null ? '' : ' AND (owner_id = ' . $mine . crm_free_sql('owner_id') . ')') . ' ORDER BY (phone IS NULL OR phone = \'\') , (email IS NULL OR email = \'\'), id DESC LIMIT 200');
        $st->execute([$wid, (int)$co['id']]); $out['known'] = array_map($person, $st->fetchAll());
        if ($mine !== null) { $st = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND company_id = ? AND owner_id IS NOT NULL AND owner_id <> ?'); $st->execute([$wid, (int)$co['id'], $mine]); $out['others'] = (int)$st->fetchColumn(); }
    }
    if ($hasApollo && $part !== 'known') {
        try {
            $r = tg_people($co, max(1, min(100, (int)($_GET['page'] ?? 1))));
            $ext = db()->prepare('SELECT ext_id FROM crm_leads WHERE workspace_id = ? AND company_id = ? AND ext_id IS NOT NULL'); $ext->execute([$wid, (int)$co['id']]); $have = array_flip($ext->fetchAll(PDO::FETCH_COLUMN));
            $r['people'] = array_values(array_filter($r['people'], function ($p) use ($have) { return !isset($have[$p['id']]); }));
            $out['apollo'] = $r;
        } catch (Throwable $e) { $out['apollo'] = ['people' => [], 'more' => false, 'error' => $why($e)]; }
    }
    $J($out);
}

if (($_GET['ajax'] ?? '') === 'find') { // شركات للاختيار عند الدمج
    if (!$canManage) $J(['ok' => false, 'error' => t('ليس لديك صلاحية.')], 403);
    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : ''; $not = (int)($_GET['not'] ?? 0); $r = mb_strlen($q) < 2 ? ['rows' => []] : tg_page(null, ['q' => $q], 0, 9);
    $J(['ok' => true, 'rows' => array_slice(array_values(array_map(function ($c) { return ['id' => (int)$c['id'], 'name' => (string)$c['name'], 'domain' => (string)$c['domain'], 'n' => (int)$c['people_n']]; }, array_filter($r['rows'], function ($c) use ($not) { return (int)$c['id'] !== $not; }))), 0, 8)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $P = array_filter($_POST, 'is_scalar'); $a = (string)($P['action'] ?? '');
    $co = in_array($a, ['owner', 'merge', 'reveal', 'domain', 'enrich', 'edit', 'person', 'remove', 'restore'], true) && empty($P['ids']) && empty($P['all']) ? $getCo((int)($P['id'] ?? 0)) : null;
    if (!$co && in_array($a, ['owner', 'merge', 'reveal', 'domain', 'enrich', 'edit', 'person', 'remove', 'restore'], true) && !($a === 'remove' && (!empty($P['ids']) || !empty($P['all'])))) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404);
    if ($a === 'add') {
        // تعمل حتى لو تعطّل JS: الطلب العادي يضيف الشركة ويحوّل إليها بدل عرض JSON
        $isXhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'; $q = mb_substr((string)($P['q'] ?? ''), 0, 300);
        try { $r = tg_add($q, $canSpend); }
        catch (Throwable $e) { $m = $why($e); if ($isXhr) $J(['ok' => false, 'error' => $m], 400); flash('error', $m); redirect(url('crm')); }
        if (!$r['dup']) log_activity('crm.target_add', mb_substr($q, 0, 120));
        $msg = $r['dup'] ? t('هذه الشركة مضافة من قبل.') : ($r['back'] ? t('عادت الشركة إلى القائمة.') : t('أُضيفت الشركة.'));
        if ($isXhr) $J(['ok' => true, 'id' => $r['id'], 'dup' => $r['dup'], 'message' => $msg]);
        flash($r['dup'] ? 'info' : 'success', $msg); redirect(url('crm', ['open' => $r['id']]));
    }
    if ($a === 'import') {
        if (!$canManage) $J(['ok' => false, 'error' => t('استيراد الشركات لمدير العملاء فقط.')], 403);
        $rows = json_decode((string)($P['rows'] ?? ''), true); if (!is_array($rows) || !$rows) $J(['ok' => false, 'error' => t('الملف لا يحتوي على صفوف.')], 400);
        sess_pause(); @set_time_limit(120); try { $r = tg_import(array_slice(array_values($rows), 0, 500)); } catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], 500); }
        if ($r['new'] || $r['filled']) log_activity('crm.target_import', $r['new'] . ' / ' . $r['filled']); $J(['ok' => true] + $r);
    }
    if ($a === 'owner') {
        if (!$canManage) $J(['ok' => false, 'error' => t('ليس لديك صلاحية.')], 403);
        $o = (int)($P['owner'] ?? 0); $ms = array_column(crm_members(), 'name', 'id'); if ($o && !isset($ms[$o])) $J(['ok' => false, 'error' => t('هذا العضو لا يرى العملاء. اختر عضوًا آخر.')], 400);
        $u = db()->prepare('UPDATE crm_companies SET owner_id = ? WHERE id = ? AND workspace_id = ? AND COALESCE(owner_id, 0) = ?'); $u->execute([$o ?: null, (int)$co['id'], $wid, (int)($P['was'] ?? 0)]);
        $n = $getCo((int)$co['id']) ?: $co; if ((int)$n['owner_id'] !== $o) $J(['ok' => false, 'owner' => (int)$n['owner_id'], 'error' => t('غيّر زميل مسؤول الشركة قبل قليل. راجعه ثم اختر مرة أخرى.')], 409);
        if ($u->rowCount()) log_activity('crm.target_owner', $co['name'] . ' → ' . ($ms[$o] ?? '-')); $J(['ok' => true, 'owner' => $o]);
    }
    if ($a === 'merge') {
        if (!$canManage) $J(['ok' => false, 'error' => t('ليس لديك صلاحية.')], 403);
        $o = $getCo((int)($P['other'] ?? 0)); if (!$o) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404);
        try { $n = tg_merge((int)$co['id'], (int)$o['id']); } catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], $e instanceof CrmException ? 409 : 500); }
        log_activity('crm.target_merge', $o['name'] . ' → ' . $co['name'] . ' (' . $n . ')'); $J(['ok' => true, 'n' => $n]);
    }
    if ($a === 'sync') { // مرة كل 5 دقائق للمساحة
        if ((int)setting('tg_in_at_' . $wid, '0') >= time() - 300) $J(['ok' => true, 'added' => 0]);
        save_setting('tg_in_at_' . $wid, (string)time()); sess_pause(); try { $J(['ok' => true, 'added' => tg_sync_inbound()]); } catch (Throwable $e) { error_log('tg_sync: ' . $e->getMessage()); $J(['ok' => true, 'added' => 0]); }
    }
    if ($a === 'ai') {
        if (!$canManage) $J(['ok' => false, 'error' => t('ليس لديك صلاحية.')], 403);
        try { $r = tg_suggest_once(); } catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], 400); }
        $J(['ok' => true, 'added' => (int)$r['added'], 'why' => (string)($r['icp']['why'] ?? ($r['why'] ?? ''))]);
    }
    if ($a === 'reveal') {
        if (!$canReveal) $J(['ok' => false, 'error' => t('ليس لديك صلاحية كشف البيانات.')], 403);
        $pid = (string)($P['pid'] ?? ''); if (!preg_match('/^[\w.-]{1,64}$/', $pid)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $prefs = crm_prefs();
        try { $l = crm_reveal_guard($prefs, function () use ($co, $pid, $prefs, $wid) {
            $st = db()->prepare('SELECT id FROM crm_leads WHERE workspace_id = ? AND ext_id = ?'); $st->execute([$wid, $pid]); if ($x = (int)$st->fetchColumn()) { $old = crm_lead($x); if (!$old || !crm_can_edit($old)) throw new CrmLockedException(t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.')); return $old; } // كُشف من نافذة أخرى: لا نصرف الرصيد مرة ثانية
            return crm_reveal($co, $pid, $prefs); }); }
        catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], $e instanceof CrmLimitException ? 429 : ($e instanceof CrmLockedException ? 409 : 400)); }
        $J(['ok' => true, 'person' => $person(crm_lead((int)$l['id']) ?: $l)]);
    }
    if ($a === 'domain') {
        if (!$canManage && trim((string)$co['domain']) !== '' && !$domMine((int)$co['id'])) $J(['ok' => false, 'error' => t('تغيير نطاق شركة مسجّل لمدير العملاء فقط.')], 403);
        $d = tg_domain((string)($P['domain'] ?? '')); if ($d === '' || tg_free_mail($d)) $J(['ok' => false, 'error' => t('اكتب نطاقًا صحيحًا مثل company.com')], 400);
        $st = db()->prepare('SELECT COALESCE(k.name, c.name) name, COALESCE(k.hidden, c.hidden) hidden FROM crm_companies c LEFT JOIN crm_companies k ON k.id = c.merged_into WHERE c.workspace_id = ? AND (c.domain = ? OR c.ext_id = ?) AND c.id <> ? AND COALESCE(c.merged_into, 0) <> ? ORDER BY 2 LIMIT 1'); $st->execute([$wid, $d, tg_ext($d), (int)$co['id'], (int)$co['id']]);
        if ($x = $st->fetch()) $J(['ok' => false, 'error' => (int)$x['hidden'] ? t('هذا النطاق مسجّل لشركة أزلتها من القائمة: %s', $x['name']) : t('هذا النطاق مسجّل لشركة أخرى في قائمتك: %s', $x['name'])], 409);
        db()->prepare('UPDATE crm_companies SET domain = ?, enriched_at = NULL WHERE id = ? AND workspace_id = ?')->execute([$d, (int)$co['id'], $wid]);
        $_SESSION['tg_dom'][(int)$co['id']] = time();
        log_activity('crm.target_domain', $co['name'] . ' ' . $d);
        $J(['ok' => true, 'domain' => $d]);
    }
    if ($a === 'edit') {
        if (!$canManage) $J(['ok' => false, 'error' => t('تعديل بيانات الشركة لمدير العملاء فقط.')], 403);
        try { $bad = tg_edit((int)$co['id'], (array)($_POST['f'] ?? []), (array)($_POST['was'] ?? [])); } catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], $e instanceof CrmException ? 400 : 500); }
        $n = $getCo((int)$co['id']) ?: $co; if ($bad) $J(['ok' => false, 'conflict' => $bad, 'form' => tg_form($n), 'error' => t('عدّل زميل هذه البيانات قبل قليل. راجع القيم الجديدة ثم احفظ مرة أخرى.')], 409);
        log_activity('crm.target_edit', (string)$n['name']); $J(['ok' => true, 'form' => tg_form($n)]);
    }
    if ($a === 'enrich') {
        sess_pause();
        if (trim((string)$co['domain']) === '') $J(['ok' => false, 'error' => t('أضف نطاق الشركة أولًا لنكمل بياناتها.')], 400);
        if ($co['enriched_at'] && strtotime((string)$co['enriched_at']) > time() - 600) { $n = $co; $changed = false; } // مرة كل 10 دقائق للشركة الواحدة
        else { try { $n = tg_enrich($co, $canSpend); } catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], 502); }
            $changed = false; foreach (['name', 'industry', 'employees', 'city', 'country', 'logo', 'linkedin', 'phone', 'about'] as $k) if ((string)($n[$k] ?? '') !== (string)($co[$k] ?? '')) $changed = true; }
        $J(['ok' => true, 'changed' => $changed, 'co' => ['name' => (string)$n['name'], 'industry' => tg_ar('ind', (string)$n['industry']), 'indk' => mb_strtolower((string)$n['industry']), 'employees' => (int)$n['employees'], 'loc' => tg_place($n), 'cty' => mb_strtolower(tg_country((string)$n['country'])), 'ctyn' => tg_country((string)$n['country']), 'logo' => (string)$n['logo'], 'linkedin' => (string)$n['linkedin'], 'phone' => (string)$n['phone'], 'about' => (string)$n['about']]]);
    }
    if ($a === 'person') {
        $name = mb_substr(trim((string)($P['name'] ?? '')), 0, 255); $ph = mb_substr(trim((string)($P['phone'] ?? '')), 0, 40); $em = mb_strtolower(mb_substr(trim((string)($P['email'] ?? '')), 0, 255));
        if ($name === '' || ($ph === '' && $em === '')) $J(['ok' => false, 'error' => t('اكتب الاسم، ومعه رقم الجوال أو البريد.')], 400);
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'error' => t('البريد الإلكتروني غير صحيح.')], 400);
        if ($ph !== '' && crm_norm_phone($ph, (string)$co['country']) === '') $J(['ok' => false, 'error' => t('رقم الجوال غير صحيح. اكتبه مع رمز الدولة، مثل: +9665xxxxxxxx')], 400);
        try {
            $l = crm_lead_upsert(['source' => 'manual', 'in_company' => (int)$co['id'], 'company_id' => (int)$co['id'], 'company' => $co['name'], 'name' => $name, 'title' => (string)($P['title'] ?? ''), 'phone' => $ph, 'email' => $em, 'country' => (string)$co['country'], 'respect_owner' => 1, 'owner_id' => $canManage ? null : $uid]);
            if (empty($l['id'])) throw new RuntimeException('no lead');
            if (!empty($l['locked'])) $J(['ok' => false, 'error' => t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.')], 409);
            if (empty($l['company_id'])) db()->prepare('UPDATE crm_leads SET company_id = ? WHERE id = ? AND workspace_id = ? AND company_id IS NULL')->execute([(int)$co['id'], (int)$l['id'], $wid]);
            elseif ((int)$l['company_id'] !== (int)$co['id']) $J(['ok' => false, 'error' => t('هذا الشخص مسجّل في شركة أخرى: %s', (string)$l['company'])], 409);
        } catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], 500); }
        if (empty($l['merged'])) log_activity('crm.lead_add', $name);
        $J(['ok' => true, 'merged' => !empty($l['merged']), 'person' => $person(crm_lead((int)$l['id']) ?: $l)]);
    }
    if ($a === 'remove' || $a === 'restore') {
        if (!$canManage) $J(['ok' => false, 'error' => t('ليس لديك صلاحية.')], 403);
        if ($a === 'restore' && $co['merged_into']) { try { $n = tg_unmerge((int)$co['id']); } catch (Throwable $e) { $J(['ok' => false, 'error' => $why($e)], 500); } log_activity('crm.target_unmerge', $co['name'] . ' (' . $n . ')'); $J(['ok' => true, 'unmerged' => $n]); }
        if (!$co) { // إزالة جماعية: شركات محددة، أو كل ما يطابق البحث والتصفية
            $ids = !empty($P['all']) ? array_column(tg_page(null, $flt($P), 0, 100000)['rows'], 'id') : explode(',', is_string($P['ids']) ? $P['ids'] : ''); $ids = array_values(array_filter(array_map('intval', $ids))); $n = 0;
            foreach (array_chunk($ids, 1000) as $c) { $u = db()->prepare('UPDATE crm_companies SET hidden = 1, hidden_at = NOW() WHERE workspace_id = ? AND hidden = 0 AND id IN (' . implode(',', $c) . ')'); $u->execute([$wid]); $n += $u->rowCount(); }
            if ($n) log_activity('crm.target_remove', (string)$n); $J(['ok' => true, 'n' => $n]);
        }
        db()->prepare('UPDATE crm_companies SET hidden = ?, hidden_at = ' . ($a === 'remove' ? 'NOW()' : 'NULL') . ' WHERE id = ? AND workspace_id = ?')->execute([$a === 'remove' ? 1 : 0, (int)$co['id'], $wid]);
        log_activity('crm.target_' . $a, (string)$co['name']);
        $J(['ok' => true]);
    }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

$src = tg_sources(); $stl = tg_statuses(); $cur = crm_cur();
$cols = 'md:grid-cols-[22px_minmax(0,2.1fr)_minmax(0,1.2fr)_80px_minmax(0,1fr)_100px_110px_110px_110px]';
$rowsHtml = function (array $rows) use ($src, $stl, $cur, $cols, $canManage): string {
    $pill = ['manual' => 'bg-ink-100 text-ink-700', 'inbound' => 'bg-lime-50 text-lime-800', 'ai' => 'bg-brand-50 text-brand-700', 'apollo' => 'bg-indigo-50 text-indigo-700']; ob_start();
    foreach ($rows as $r): $s = $r['source']; $loc = tg_place($r); $ppl = (int)$r['people_n']; $ini = mb_strtoupper(mb_substr($r['name'], 0, 1)); $stk = $r['stk']; ?>
        <div class="mk-row tg-row sl-tg <?= $cols ?>" data-mk-row data-id="<?= (int)$r['id'] ?>" data-stt="<?= e($stl[$stk][0]) ?>" data-srct="<?= e($src[$s]) ?>" data-deal="<?= (float)$r['deal_sum'] > 0 ? e((string)(float)$r['deal_sum']) : '' ?>" data-emp="<?= (int)$r['employees'] ?>" data-loc="<?= e($loc) ?>" data-industry="<?= e(tg_ar('ind', (string)$r['industry'])) ?>" data-s-ppl="<?= $ppl ?>"
          data-name="<?= e($r['name']) ?>" data-domain="<?= e((string)$r['domain']) ?>" data-logo="<?= e((string)$r['logo']) ?>" data-sub="<?= e(implode(' · ', array_filter([tg_ar('ind', (string)$r['industry']), $loc, $r['employees'] ? number_format((int)$r['employees']) . ' ' . t('موظف') : '']))) ?>">
          <input type="checkbox" data-mk-check aria-label="<?= e(t('تحديد %s', $r['name'])) ?>">
          <span class="flex items-center gap-3 min-w-0">
            <span class="mk-av"><?php if (preg_match('~^https://~i', (string)$r['logo'])): ?><img src="<?= e($r['logo']) ?>" alt="" class="w-full h-full object-contain bg-white" loading="lazy" referrerpolicy="no-referrer" data-ini="<?= e($ini) ?>"><?php else: ?><?= e($ini) ?><?php endif; ?></span>
            <span class="min-w-0"><button type="button" class="block max-w-full text-start font-bold text-ink-900 truncate" data-nm data-open-co dir="auto" title="<?= e($r['name']) ?>"><?= e($r['name']) ?></button><span class="sl-dom" data-c="dom" dir="ltr"><?= e((string)$r['domain']) ?></span></span>
          </span>
          <span class="sl-c text-sm text-ink-600 truncate<?= $r['industry'] ? '' : ' sl-nil' ?>" data-c="ind" data-l="<?= e(t('المجال')) ?>" dir="auto" title="<?= e(tg_ar('ind', (string)$r['industry'])) ?>"><?php if (!$r['industry'] && !$r['employees'] && $loc === ''): ?><?php if ($r['domain']): ?><button type="button" class="mk-pill" data-enrich title="<?= e(t('إكمال البيانات')) ?>"><?= e(t('بيانات ناقصة')) ?></button><?php else: ?><span class="mk-pill"><?= e(t('بيانات ناقصة')) ?></span><?php endif; ?><?php else: ?><?= e($r['industry'] ? tg_ar('ind', (string)$r['industry']) : '-') ?><?php endif; ?></span>
          <span class="sl-c text-sm text-ink-600 tabular-nums<?= $r['employees'] ? '' : ' sl-nil' ?>" data-c="emp" data-l="<?= e(t('الموظفون')) ?>"><?= $r['employees'] ? number_format((int)$r['employees']) : '-' ?></span>
          <span class="sl-c text-sm text-ink-600 truncate<?= $loc !== '' ? '' : ' sl-nil' ?>" data-c="loc" data-l="<?= e(t('الدولة والمدينة')) ?>" dir="auto" title="<?= e($loc) ?>"><?= e($loc ?: '-') ?></span>
          <span class="sl-c sl-ppl text-sm<?= $ppl ? '' : ' sl-nil' ?>" data-c="ppl" data-l="<?= e(t('الأشخاص')) ?>"><b class="tabular-nums"><?= $ppl ?></b><i data-h="phone" role="img" aria-label="<?= e(t('لديك أرقام')) ?>" title="<?= e(t('لديك أرقام')) ?>"<?= (int)$r['phones'] ? '' : ' hidden' ?>><?= ui_icon('phone', 'w-3.5 h-3.5') ?></i><i data-h="mail" role="img" aria-label="<?= e(t('لديك بريد')) ?>" title="<?= e(t('لديك بريد')) ?>"<?= (int)$r['emails'] ? '' : ' hidden' ?>><?= ui_icon('mail', 'w-3.5 h-3.5') ?></i></span>
          <span class="sl-c sl-st min-w-0" data-l="<?= e(t('الحالة')) ?>"><span class="mk-pill <?= $stl[$stk][1] ?>"><?= e($stl[$stk][0]) ?></span><?php if ((int)$r['mates_n']): ?><span class="block text-[11px] text-ink-500 mt-0.5" data-mates title="<?= e(t('زميل لك يتابع أشخاصًا من هذه الشركة. نسّق مع المدير قبل مراسلتهم.')) ?>"><?= e(t('لدى زميل')) ?></span><?php endif; ?><?php if ((float)$r['deal_sum'] > 0): ?><span class="block text-[11px] text-ink-500 tabular-nums mt-0.5" title="<?= e(t('قيمة الصفقات')) ?>"><span class="sr-only"><?= e(t('قيمة الصفقات')) ?>: </span><?= number_format((float)$r['deal_sum']) . ($cur !== '' ? ' ' . e($cur) : '') ?></span><?php endif; ?></span>
          <span class="sl-c sl-src" data-l="<?= e(t('المصدر')) ?>"><span class="mk-pill <?= $pill[$s] ?>"><?= e($src[$s]) ?></span></span>
          <span class="mk-acts"><?php $nd = $r['domain'] ? '' : ' hidden'; ?><button type="button" class="mk-act" data-enrich<?= $nd ?> title="<?= e(t('إكمال البيانات')) ?>" aria-label="<?= e(t('إكمال بيانات %s', $r['name'])) ?>"><?= ui_icon('refresh', 'w-4 h-4') ?></button><a class="mk-act" data-site<?= $nd ?> href="https://<?= e((string)$r['domain']) ?>" target="_blank" rel="noopener" title="<?= e(t('موقع الشركة')) ?>" aria-label="<?= e(t('موقع %s', $r['name'])) ?>"><?= ui_icon('link', 'w-4 h-4') ?></a>
            <?php if ($canManage): ?><button type="button" class="mk-act" data-rm title="<?= e(t('إزالة من القائمة')) ?>" aria-label="<?= e(t('إزالة %s من القائمة', $r['name'])) ?>"><?= ui_icon('trash', 'w-4 h-4') ?></button><?php endif; ?></span>
        </div>
    <?php endforeach; return (string)preg_replace('/>\s*\n\s*</', '><', (string)ob_get_clean());
};
const TG_PAGE = 60;
if (($_GET['ajax'] ?? '') === 'csv') { // كل الشركات المطابقة للبحث والتصفية، لا ما ظهر منها فقط
    sess_pause(); $p = tg_page($mine, $flt($_GET), 0, 100000);
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="target-companies.csv"'); header('Cache-Control: no-store'); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, [t('الشركة'), t('النطاق'), t('المجال'), t('الموظفون'), t('الدولة والمدينة'), t('الأشخاص'), t('الحالة'), t('المصدر'), t('قيمة الصفقات')]);
    foreach ($p['rows'] as $r) fputcsv($o, csv_safe([$r['name'], $r['domain'], tg_ar('ind', (string)$r['industry']), (int)$r['employees'] ?: '', tg_place($r), (int)$r['people_n'], $stl[$r['stk']][0], $src[$r['source']], (float)$r['deal_sum'] > 0 ? (float)$r['deal_sum'] : '']));
    exit;
}
if (($_GET['ajax'] ?? '') === 'rows') {
    sess_pause(); $f = $flt($_GET); if (isset($_GET['ids'])) $f = ['ids' => array_slice(explode(',', is_string($_GET['ids']) ? $_GET['ids'] : ''), 0, 100)];
    $p = tg_page($mine, $f, max(0, (int)($_GET['off'] ?? 0)), TG_PAGE); $J(['ok' => true, 'html' => $rowsHtml($p['rows']), 'total' => $p['total'], 'counts' => $p['counts'], 'inds' => (object)$p['inds'], 'ctys' => (object)$p['ctys'], 'max' => $p['max']]);
}
if (($_GET['ajax'] ?? '') === 'gone') {
    if (!$canManage) $J(['ok' => false, 'error' => t('ليس لديك صلاحية.')], 403); sess_pause(); $q = is_string($_GET['q'] ?? '') ? trim((string)($_GET['q'] ?? '')) : '';
    $J(['ok' => true, 'n' => tg_removed_n(), 'hit' => tg_removed_n($q), 'rows' => array_map(function ($g) { return ['id' => (int)$g['id'], 'name' => (string)$g['name'], 'back' => (int)$g['back_n'], 'merged' => (string)$g['merged']]; }, tg_removed($q, (int)($_GET['off'] ?? 0)))]);
}
$pg = tg_page($mine, [], 0, TG_PAGE); $rows = $pg['rows']; $counts = $pg['counts']; $inds = $pg['inds']; $ctys = $pg['ctys'];
$syncDue = (int)setting('tg_in_at_' . $wid, '0') < time() - 300; // ربط من تواصلوا حديثًا بشركاتهم: يطلبه المتصفح بعد ظهور الصفحة، لا أثناء فتحها
$gone = $canManage ? tg_removed() : []; $goneN = count(array_filter($gone, function ($g) { return (int)$g['back_n'] > 0; })); $goneAll = $canManage ? tg_removed_n() : 0;
$aiOn = function_exists('ai_connection') && ai_connection();

render(t('الشركات المستهدفة'), 'crm', function () use ($rows, $pg, $rowsHtml, $cols, $syncDue, $gone, $goneN, $goneAll, $src, $counts, $stl, $inds, $ctys, $hasApollo, $aiOn, $canManage, $canReveal) {
    $ics = ['manual' => ['pencil', 'bg-ink-100 text-ink-700'], 'inbound' => ['chat', 'bg-lime-50 text-lime-700'], 'ai' => ['spark', 'bg-brand-50 text-brand-700'], 'apollo' => ['grid', 'bg-indigo-50 text-indigo-700']];
    ?>
    <div id="tg" data-mk data-mk-total="<?= (int)$pg['total'] ?>"<?= $rows ? '' : ' class="sl-none"' ?>>
    <header class="ui-head">
      <div><p><?= e(t('الشركات التي تريد البيع لها أو التي تواصلت معك، وأشخاص كل شركة.')) ?></p></div>
      <?php pa_start(); ?><?php if ($canManage): ?><button type="button" id="tg-imp-b" class="btn-ghost"><?= ui_icon('upload', 'w-4 h-4') ?><span><?= e(t('استيراد')) ?></span></button><button type="button" id="tg-ai" class="btn-primary" <?= $aiOn ? '' : 'data-off="1"' ?>><?= ui_icon('spark', 'w-4 h-4') ?><span><?= e(t('اقترح شركات')) ?></span></button><?php endif; ?><?php pa_end(); ?>
    </header>
    <?= crm_key_banner() ?>
    <div class="ui-kpis"><?php foreach (['_all' => [$counts['_all'], t('كل الشركات'), ''], 'warm' => [$counts['warm'], t('مهتمة أو عملاء'), 'st=warm|st=won'], 'reach' => [$counts['reach'], t('لديك أرقام أشخاصها أو بريدهم'), 'reach=1'], 'bare' => [$counts['bare'], t('بياناتها ناقصة'), 'bare=1']] as $k => [$n, $l, $test]): ?>
      <button type="button" class="ui-kpi text-start<?= $k === '_all' ? ' mk-on' : '' ?>" aria-pressed="<?= $k === '_all' ? 'true' : 'false' ?>" data-mk-stat="<?= $k ?>" data-mk-test="<?= e($test) ?>"><b><?= number_format($n) ?></b><span><?= e($l) ?></span></button><?php endforeach; ?>
    </div>
    <?php // المصدر: شرائح صغيرة بدل 4 كروت كبيرة (ونفس الفلترة)، والمصدر اللي عدده صفر مايظهرش
    $srcOn = array_filter($src, function ($k) use ($counts) { return (int)($counts[$k] ?? 0) > 0; }, ARRAY_FILTER_USE_KEY);
    if (count($srcOn) > 1): ?>
    <div class="tg-src flex flex-wrap items-center gap-1.5 -mt-1 mb-3 text-xs" role="group" aria-label="<?= e(t('المصدر')) ?>"><span class="text-ink-500"><?= e(t('المصدر:')) ?></span>
      <?php foreach ($srcOn as $k => $l): ?><button type="button" aria-pressed="false" class="mk-stat-chip inline-flex items-center gap-1 rounded-full border border-ink-200 bg-white px-2.5 py-1 text-ink-700 hover:border-brand-300 [&.mk-on]:border-brand-400 [&.mk-on]:bg-brand-50 [&.mk-on]:text-brand-800" data-mk-stat="<?= e($k) ?>" data-mk-test="src=<?= e($k) ?>"><?= ui_icon($ics[$k][0], 'w-3.5 h-3.5') ?><?= e($l) ?> <b class="tabular-nums"><?= number_format((int)$counts[$k]) ?></b></button><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="mk-tools">
      <label class="mk-search"><?= ui_icon('search') ?><input type="search" data-mk-q aria-label="<?= e(t('ابحث في الشركات')) ?>" placeholder="<?= e(t('ابحث بالاسم أو المجال أو المدينة…')) ?>"><kbd>/</kbd></label>
      <div class="relative"><button type="button" id="tg-fbtn" class="btn-ghost" aria-expanded="false" aria-controls="tg-fpop"><?= ui_icon('filter', 'w-4 h-4') ?><?= e(t('تصفية')) ?><span id="tg-fn" class="mk-pill bg-brand-600 text-white hidden"></span></button>
        <div id="tg-fpop" class="hidden absolute z-30 mt-2 start-0 w-72 rounded-2xl border border-ink-200 bg-white shadow-xl p-4 space-y-3">
          <label class="block text-xs text-ink-500"><?= e(t('المجال')) ?><select id="tf-ind" class="input !mt-1 text-sm"><option value=""><?= e(t('الكل')) ?></option><?php foreach ($inds as $xk => $x): ?><option value="<?= e((string)$xk) ?>"><?= e($x) ?></option><?php endforeach; ?></select></label>
          <label class="block text-xs text-ink-500"><?= e(t('الدولة')) ?><select id="tf-cty" class="input !mt-1 text-sm"><option value=""><?= e(t('الكل')) ?></option><?php foreach ($ctys as $xk => $x): ?><option value="<?= e((string)$xk) ?>"><?= e($x) ?></option><?php endforeach; ?></select></label>
          <label class="block text-xs text-ink-500"><?= e(t('الحالة')) ?><select id="tf-st" class="input !mt-1 text-sm"><option value=""><?= e(t('الكل')) ?></option><?php foreach ($stl as $k => $x): ?><option value="<?= e($k) ?>"><?= e($x[0]) ?></option><?php endforeach; ?></select></label>
          <label class="flex items-center gap-2 text-sm text-ink-700"><input type="checkbox" id="tf-ppl"><?= e(t('لديك رقم أو بريد لأحد أشخاصها')) ?></label>
          <button type="button" id="tf-reset" class="text-xs text-ink-500 hover:text-ink-900"><?= e(t('مسح التصفية')) ?></button>
        </div></div>
      <span class="text-xs text-ink-500 tabular-nums"><span data-mk-shown></span></span>
      <button type="button" id="tg-addb" class="btn-ghost" aria-expanded="false" aria-controls="tg-add" aria-label="<?= e(t('إضافة شركة')) ?>"><?= ui_icon('plus', 'w-4 h-4') ?></button>
      <span class="ms-auto"></span>
      <form id="tg-add" method="post" action="<?= e(url('crm')) ?>" class="flex items-center gap-1.5 m-0 w-full sm:w-auto min-w-0" data-no-ajax>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add">
        <input name="q" class="input !mt-0 !py-2 flex-1 min-w-0 sm:!w-72 sm:flex-none text-sm" dir="auto" autocomplete="off" required maxlength="255" aria-label="<?= e(t('نطاق الشركة أو اسمها')) ?>" placeholder="<?= e(t('نطاق الشركة أو اسمها')) ?>" title="<?= e(t('نطاق الشركة مثل company.com، أو اسمها إن لم يكن لها موقع')) ?>">
        <button class="btn-ghost shrink-0"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('إضافة')) ?></button>
      </form>
    </div>

    <?php if ($canManage): ?><details id="tg-gone" class="mb-3 text-sm"<?= $goneAll ? '' : ' hidden' ?><?= $goneN ? ' open' : '' ?>><summary class="cursor-pointer text-xs text-ink-600" data-t="<?= e(t('شركات أُزيلت من القائمة (%s)')) ?>"><?= e(t('شركات أُزيلت من القائمة (%s)', number_format($goneAll))) ?></summary>
      <div class="card p-4 mt-2"><?php if ($goneN): ?><p class="text-sm text-amber-800 mb-2"><?= e(t('تواصل عملاء جدد من شركات أزلتها: %s. استعد الشركة لتظهر في القائمة.', $goneN)) ?></p><?php endif; ?>
      <input type="search" id="tg-gq" class="input !mt-0 mb-2 text-sm" maxlength="100" aria-label="<?= e(t('ابحث في الشركات المزالة')) ?>" placeholder="<?= e(t('ابحث في الشركات المزالة')) ?>"<?= $goneAll > 10 ? '' : ' hidden' ?>>
      <ul class="space-y-1 max-h-72 overflow-y-auto"><?php foreach ($gone as $g): ?><li class="flex items-center gap-2"><span class="me-auto min-w-0 truncate" dir="auto"><?= e($g['name']) ?></span><?php if ((string)$g['merged'] !== ''): ?><span class="mk-pill" dir="auto"><?= e(t('دُمجت في %s', $g['merged'])) ?></span><?php endif; ?><?php if ((int)$g['back_n']): ?><span class="mk-pill bg-amber-50 text-amber-800" data-returned><?= e(t('عملاء جدد: %s', (int)$g['back_n'])) ?></span><?php endif; ?><button type="button" class="btn-ghost !py-1 !text-xs" data-back="<?= (int)$g['id'] ?>"><?= e((string)$g['merged'] !== '' ? t('فك الدمج') : t('استعادة')) ?></button></li><?php endforeach; ?></ul>
      <button type="button" id="tg-gmore" class="link text-xs mt-2"<?= $goneAll > count($gone) ? '' : ' hidden' ?>><?= e(t('عرض المزيد')) ?></button></div></details><?php endif; ?>

    <div class="mk-table">
      <div class="mk-head sl-tg <?= $cols ?>"><input type="checkbox" data-mk-all aria-label="<?= e(t('تحديد الكل')) ?>">
        <span role="button" tabindex="0" data-mk-sort="name"><?= e(t('الشركة')) ?></span><span role="button" tabindex="0" data-mk-sort="ind"><?= e(t('المجال')) ?></span><span role="button" tabindex="0" data-mk-sort="emp"><?= e(t('الموظفون')) ?></span>
        <span role="button" tabindex="0" data-mk-sort="loc"><?= e(t('الدولة والمدينة')) ?></span><span role="button" tabindex="0" data-mk-sort="ppl"><?= e(t('الأشخاص')) ?></span><span role="button" tabindex="0" data-mk-sort="st"><?= e(t('الحالة')) ?></span><span role="button" tabindex="0" data-mk-sort="src"><?= e(t('المصدر')) ?></span><span></span></div>
      <button type="button" data-mk-selall class="mk-selall hidden" data-t-all="<?= e(t('تحديد كل النتائج (%s)')) ?>" data-t-on="<?= e(t('كل النتائج محددة (%s)، إلغاء التحديد')) ?>"></button>
      <div id="tg-list" data-mk-body>
      <?= $rowsHtml($rows) ?>
      </div>
      <div data-mk-empty class="ds-state hidden m-4"><span class="ds-state-ico"><?= ui_icon('search', 'w-6 h-6') ?></span><b class="ds-state-title"><?= e($rows ? t('لا توجد شركات بهذه التصفية') : t('لا توجد شركات بعد')) ?></b><p class="ds-state-text"><?= e($rows ? t('غيّر البحث أو امسح التصفية لترى كل الشركات.') : t('أضف نطاق شركة من الأعلى، أو اضغط «اقترح شركات». والشركات التي تتواصل معك تُضاف هنا تلقائيًا.')) ?></p>
        <div class="ds-state-actions"><button type="button" class="btn-ghost" data-tg-clear<?= $rows ? '' : ' hidden' ?>><?= e(t('مسح البحث والتصفية')) ?></button><button type="button" class="btn-primary" data-tg-first<?= $rows ? ' hidden' : '' ?>><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('إضافة أول شركة')) ?></button></div></div>
    </div>

    <div class="mk-bar" data-mk-bar>
      <span class="text-sm"><b data-mk-nsel>0</b> <?= e(t('محدد')) ?></span>
      <button type="button" id="tg-en-sel"><?= ui_icon('refresh', 'w-4 h-4 inline') ?> <?= e(t('إكمال البيانات')) ?></button>
      <button type="button" id="tg-csv"><?= ui_icon('download', 'w-4 h-4 inline') ?> CSV</button>
      <?php if ($canManage): ?><button type="button" id="tg-rm-sel"><?= ui_icon('trash', 'w-4 h-4 inline') ?> <?= e(t('إزالة من القائمة')) ?></button><?php endif; ?>
      <button type="button" data-mk-clear class="!px-2" title="<?= e(t('إلغاء التحديد')) ?>" aria-label="<?= e(t('إلغاء التحديد')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
    </div>
    </div>

    <dialog id="tg-dlg" class="mk-dlg" aria-labelledby="tg-dlg-name">
      <div class="mk-dlg-head">
        <span id="tg-dlg-logo" class="mk-av !w-12 !h-12 !text-lg"></span><div class="flex-1 min-w-0"><h2 id="tg-dlg-name" tabindex="-1" autofocus class="outline-none block text-lg font-bold text-ink-900 line-clamp-2" dir="auto"></h2><span id="tg-dlg-sub" class="text-sm text-ink-500"></span></div>
        <a id="tg-site" href="#" target="_blank" rel="noopener" class="btn-ghost !py-1 !text-xs hidden sl-site" dir="ltr"></a>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button>
      </div>
      <div class="p-5 space-y-5">
        <section><dl id="tg-info" class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-sm"></dl><form id="tg-dom" class="hidden flex gap-2 items-center mt-2 rounded-xl border border-dashed border-brand-300 p-2" data-no-ajax><input name="domain" dir="ltr" required maxlength="190" placeholder="company.com" aria-label="<?= e(t('نطاق الشركة')) ?>" class="input !mt-0 flex-1 min-w-0 text-sm"><button class="btn-primary !py-1.5 shrink-0"><?= e(t('حفظ النطاق')) ?></button></form><p id="tg-about" class="text-sm text-ink-600 mt-2 hidden" dir="auto"></p>
          <button type="button" id="tg-enrich" class="btn-ghost !text-xs mt-2"><?= ui_icon('refresh', 'w-3.5 h-3.5') ?><span><?= e(t('إكمال البيانات')) ?></span></button><button type="button" id="tg-chdom" class="link text-xs mt-2 ms-3 hidden"><?= e(t('تغيير النطاق')) ?></button>
          <?php if ($canManage): ?><details id="tg-edit" class="mt-2"><summary class="text-xs text-brand-700 cursor-pointer select-none"><?= e(t('تعديل بيانات الشركة')) ?></summary>
            <form class="grid sm:grid-cols-2 gap-2 mt-2" data-no-ajax><?php foreach (['name' => [t('اسم الشركة'), 'auto', 255], 'industry' => [t('المجال'), 'auto', 160], 'employees' => [t('الموظفون'), 'ltr', 12], 'phone' => [t('الهاتف'), 'ltr', 40], 'city' => [t('المدينة'), 'auto', 120], 'country' => [t('الدولة'), 'auto', 120], 'linkedin' => [t('لينكدإن'), 'ltr', 500]] as $k => [$l, $dr, $mx]): ?><label class="block text-xs text-ink-500<?= $k === 'linkedin' ? ' sm:col-span-2' : '' ?>"><?= e($l) ?><input name="<?= $k ?>" dir="<?= $dr ?>" maxlength="<?= $mx ?>"<?= $k === 'employees' ? ' inputmode="numeric"' : '' ?><?= $k === 'name' ? ' required' : '' ?> class="input !mt-1 text-sm"></label><?php endforeach; ?>
              <p class="sm:col-span-2 text-xs text-ink-500"><?= e(t('ما تكتبه هنا لا يغيّره «إكمال البيانات».')) ?></p>
              <button class="btn-primary sm:col-span-2 !py-1.5 text-sm"><?= e(t('حفظ')) ?></button></form></details><?php endif; ?></section>
        <section><h3 class="text-sm font-semibold text-ink-900 mb-2 flex items-center gap-1.5"><?= ui_icon('user', 'w-4 h-4 text-lime-700') ?><?= e(t('أشخاص لديك بياناتهم')) ?></h3><div id="tg-known" class="space-y-2" aria-live="polite"></div>
          <details id="tg-addp" class="mt-2"><summary class="text-xs text-brand-700 cursor-pointer select-none"><?= e(t('إضافة شخص من الشركة')) ?></summary>
            <form class="grid sm:grid-cols-2 gap-2 mt-2" data-no-ajax><?php foreach (['name' => [t('الاسم'), 'text', 'auto', 255], 'title' => [t('المسمى الوظيفي'), 'text', 'auto', 255], 'phone' => [t('رقم الجوال'), 'tel', 'ltr', 40], 'email' => [t('البريد الإلكتروني'), 'email', 'ltr', 255]] as $k => [$l, $ty, $dr, $mx]): ?><label class="block text-xs text-ink-500"><?= e($l) ?><input name="<?= $k ?>" type="<?= $ty ?>" dir="<?= $dr ?>" maxlength="<?= $mx ?>" class="input !mt-1 text-sm"<?= $k === 'name' ? ' required' : '' ?>></label><?php endforeach; ?>
              <p class="sm:col-span-2 text-xs text-ink-500"><?= e(t('يكفي رقم الجوال أو البريد.')) ?></p>
              <button class="btn-primary sm:col-span-2 !py-1.5 text-sm"><?= e(t('إضافة الشخص')) ?></button></form></details></section>
        <section><h3 class="text-sm font-semibold text-ink-900 mb-2 flex items-center gap-1.5"><?= ui_icon('money', 'w-4 h-4 text-brand-600') ?><?= e(t('النشاط والصفقات')) ?></h3><div id="tg-act" class="space-y-3" aria-live="polite"></div></section>
        <section id="tg-ap-sec"><h3 class="text-sm font-semibold text-ink-900 mb-2 flex items-center gap-1.5"><?= ui_icon('users', 'w-4 h-4 text-brand-600') ?><?= e(t('أهم الأشخاص في الشركة')) ?></h3><div id="tg-ap" class="space-y-2" aria-live="polite"></div>
          <button type="button" id="tg-more" class="btn-ghost !text-xs w-full mt-2 hidden"><?= e(t('عرض 5 أشخاص آخرين')) ?></button></section>
        <?php if ($canManage): ?><details id="tg-mg"><summary class="text-xs text-brand-700 cursor-pointer select-none"><?= e(t('دمج مع شركة مكررة')) ?></summary>
          <p class="text-xs text-ink-500 mt-2"><?= e(t('تبقى هذه الشركة، وينتقل إليها أشخاص الشركة الأخرى وصفقاتهم. يمكنك فك الدمج من «شركات أُزيلت من القائمة».')) ?></p>
          <input type="search" class="input !mt-2 text-sm" maxlength="100" aria-label="<?= e(t('ابحث عن الشركة المكررة')) ?>" placeholder="<?= e(t('ابحث عن الشركة المكررة')) ?>"><div data-mg class="space-y-1 mt-2" aria-live="polite"></div></details><?php endif; ?>
        <?php if ($canManage): ?><div class="flex justify-end pt-2 border-t border-ink-100"><button type="button" id="tg-remove" class="btn-ghost !py-1 !text-xs !text-red-600"><?= e(t('إزالة من القائمة')) ?></button></div><?php endif; ?>
      </div>
    </dialog>
    <?php if ($canManage): ?><dialog id="tg-imp" aria-labelledby="tg-imp-h" class="mk-dlg wsx-dlg !w-[min(620px,96vw)]">
      <div class="mk-dlg-head"><b id="tg-imp-h" class="flex-1 text-ink-900"><?= e(t('استيراد شركات من ملف')) ?></b><button type="button" data-x aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-xl text-ink-400 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="p-5 space-y-3 text-sm">
        <p class="text-xs text-ink-500"><?= e(t('ملف Excel أو CSV أول صف فيه عناوين الأعمدة. يكفي اسم الشركة أو نطاقها. الشركات المسجّلة تكتمل خاناتها الفارغة فقط، والتي أزلتها لا تعود.')) ?></p>
        <label tabindex="0" class="block rounded-2xl border-2 border-dashed border-ink-200 p-6 text-center cursor-pointer hover:border-brand-400 transition"><input type="file" accept=".csv,.tsv,.txt,.xlsx,.xls" class="hidden"><?= ui_icon('upload', 'w-6 h-6 mx-auto text-ink-400') ?><span class="block mt-2 text-ink-600" data-fn><?= e(t('اختر الملف أو اسحبه هنا')) ?></span></label>
        <div data-map class="hidden space-y-2"></div><div data-res class="hidden rounded-xl bg-ink-50 p-3" role="status"></div>
        <button type="button" data-go class="btn-primary w-full hidden"></button>
      </div>
    </dialog><?php endif; ?>
    <script<?= csp_nz() ?>>window.TG = <?= json_encode(['max' => (int)$pg['max'], 'sync' => $syncDue, 'csrf' => csrf_token(), 'url' => url('crm'), 'apollo' => $hasApollo, 'reveal' => $canReveal, 'connectUrl' => url('connectors'),
        'canRm' => $canManage, 'members' => $canManage ? array_map(function ($m) { return [(int)$m['id'], (string)$m['name']]; }, crm_members()) : [], 'cols' => tg_import_cols(), 'xlsx' => url('prospects'), 'xls' => 'assets/vendor/xlsx-0.20.3.full.min.js?v=' . APP_VERSION,
        'L' => ['own' => t('المسؤول'), 'ownNo' => t('بلا مسؤول'), 'ownDone' => t('حُفظ مسؤول الشركة.'), 'aNone' => t('لا صفقات ولا نشاط لأشخاص هذه الشركة بعد.'), 'aDeals' => t('الصفقات'), 'aTasks' => t('المهام المفتوحة'), 'aLast' => t('آخر النشاط'), 'aLate' => t('فات موعدها'), 'mgIn' => t('دُمجت في %s'), 'mgUndo' => t('فك الدمج'), 'mgUndone' => t('فُك الدمج، وعادت الشركة وأشخاصها: %s'), 'mgBtn' => t('دمج'), 'mgAsk' => t('دمج «%s» في «%s»؟ ينتقل %s من الأشخاص، وتختفي «%s» من القائمة. يمكنك فك الدمج لاحقًا.'), 'mgDone' => t('اكتمل الدمج. الأشخاص المنقولون: %s'), 'mgNone' => t('لا توجد شركة أخرى بهذا الاسم.'), 'mgPpl' => t('أشخاص: %s'),
        'iRead' => t('جارٍ قراءة الملف…'), 'iBad' => t('اختر ملف Excel أو CSV.'), 'iNo' => t('الملف لا يحتوي على صفوف.'), 'iRows' => t('عدد الصفوف: %s'), 'iSkip' => t('لا يُستورد'), 'iNeed' => t('اختر عمود اسم الشركة أو النطاق.'), 'iGo' => t('استيراد %s'), 'iBusy' => t('جارٍ الاستيراد… %s من %s'), 'iRes' => [t('أُضيفت'), t('اكتملت بياناتها'), t('مسجّلة من قبل بلا جديد'), t('أزلتها من قبل، فبقيت مزالة'), t('صفوف بلا اسم ولا نطاق')], 'iStop' => t('توقف الاستيراد بعد %s صف. اضغط الزر لإكمال الباقي.'), 'iOver' => t('سيُستورد أول 5,000 صف. قسّم الملف لاستيراد الباقي.'), 'iClose' => t('عرض الشركات'), 'csvAll' => t('يشمل الملف كل الشركات المطابقة: %s'), 'edDone' => t('حُفظت بيانات الشركة.'), 'backDone' => t('عادت الشركة إلى القائمة.'), 'gNew' => t('عملاء جدد: %s'), 'gNone' => t('لا توجد شركة مزالة بهذا الاسم.'), 'newCo' => t('شركات جديدة تواصلت معك: %s'), 'back' => t('استعادة'), 'none' => t('لا يوجد أشخاص من هذه الشركة لديك بعد.'), 'others' => t('عدد الأشخاص المسجّلين لدى زملائك: %s'), 'noApollo' => t('اربط Apollo لترى أهم الأشخاص في الشركة.'), 'goConn' => t('فتح التكاملات'), 'domDone' => t('حُفظ النطاق.'), 'noDomainAdd' => t('أضف نطاق الشركة في الأعلى لنجد أهم أشخاصها في Apollo.'), 'noDomain' => t('الشركات المحددة ليس لها نطاق. افتح الشركة وأضف نطاقها أولًا.'),
        'nobody' => t('لم يجد Apollo أشخاصًا آخرين.'), 'reveal' => t('كشف البيانات'), 'busy' => t('جارٍ الكشف…'), 'err' => t('تعذّر تنفيذ الطلب. تحقق من الاتصال وحاول مرة أخرى.'), 'retry' => t('إعادة المحاولة'),
        'aiBusy' => t('جارٍ البحث عن شركات…'), 'aiDone' => t('الشركات المضافة: %s'), 'aiNone' => t('لم نجد شركات جديدة هذه المرة. حدّث قاعدة المعرفة أو حاول لاحقًا.'), 'aiOff' => t('اقتراح الشركات يحتاج إلى ربط مزوّد ذكاء اصطناعي من التكاملات.'), 'confirmRm' => t('إزالة هذه الشركة من القائمة؟ أشخاصها يبقون في العملاء، ويمكنك استعادتها.'),
        'confirmRmN' => t('إزالة %s من الشركات من القائمة؟ أشخاصها يبقون في العملاء، ويمكنك استعادتها.'), 'rm' => t('إزالة'), 'rmDone' => t('أُزيلت من القائمة: %s'), 'rmFail' => t('أُزيلت %s، وتعذّرت إزالة %s. حاول مرة أخرى.'), 'open' => t('فتح'), 'hasEmail' => t('له بريد'), 'hasPhone' => t('له رقم'), 'enBusy' => t('جارٍ إكمال البيانات… %s من %s'), 'enOne' => t('جارٍ إكمال البيانات…'), 'emp' => t('موظف'), 'enDone' => t('اكتملت البيانات.'), 'enNone' => t('لم نجد بيانات إضافية لهذه الشركة.'), 'enN' => t('اكتملت بيانات %s من %s'), 'enMax' => t('يمكنك إكمال بيانات 50 شركة في المرة الواحدة. سنبدأ بأول 50.'),
        'iInd' => t('المجال'), 'iEmp' => t('الموظفون'), 'iLoc' => t('الدولة والمدينة'), 'iPhone' => t('الهاتف'), 'iIn' => t('لينكدإن'), 'iInOpen' => t('فتح الصفحة'), 'pAdded' => t('أُضيف الشخص.'), 'pMerged' => t('الشخص مسجّل من قبل، وأكملنا بياناته الناقصة.'), 'ppl' => t('رقم الجوال أو البريد مطلوب.'),
        'csv' => [t('الشركة'), t('النطاق'), t('المجال'), t('الموظفون'), t('الدولة والمدينة'), t('الأشخاص'), t('الحالة'), t('المصدر'), t('قيمة الصفقات')], 'enApollo' => !$hasApollo ? t('بدون Apollo نأخذ الاسم والشعار والوصف من موقع الشركة فقط.') : '']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/mk-list.js?v=<?= asset_v('assets/mk-list.js') ?>"></script>
    <?php if ($canManage): ?><script src="assets/table-file.js?v=<?= asset_v('assets/table-file.js') ?>"></script><?php endif; ?>
    <script src="assets/targets.js?v=<?= asset_v('assets/targets.js') ?>"></script>
    <?php
});
