<?php
/** اعتماد الحملات قبل الإطلاق: مطفأ افتراضيًا، والمالك وحده يفعّله ويعتمد. الاعتماد مربوط بمحتوى الحملة، فأي تعديل بعده يلغيه */

function ada_on(int $wid): bool { return setting('ads_approval_' . $wid, '') === '1'; }

/** المالك الحقيقي لا الدور المستعار: ai_as_workspace يضع دور المالك لكل أداة */
function ada_owner(int $wid): bool { $u = mcp_actor_id(); return $u > 0 && mcp_user_role($wid, $u) === 'owner'; }

/** من عيّنهم المالك للاعتماد، ما داموا أعضاء نشطين يملكون صلاحية الإنفاق. @return int[] */
function ada_approvers(int $wid): array
{
    $o = []; foreach (array_slice((array)json_decode((string)setting('ads_approvers_' . $wid, '[]'), true), 0, 30) as $u) { $r = mcp_user_role($wid, (int)$u); if ($r !== null && $r !== 'owner' && in_array('ads.spend', role_permissions($r, $wid), true)) $o[] = (int)$u; }
    return $o;
}

/** هل يعتمد المستخدم الحالي هذا الطلب؟ المالك دائمًا، والمعيَّن لطلبات غيره فقط */
function ada_can(int $wid, ?array $r): bool { if (ada_owner($wid)) return true; $u = mcp_actor_id(); return $u > 0 && $r && (int)$r['asked_by'] !== $u && in_array($u, ada_approvers($wid), true); }

/** بصمة محتوى الحملة، لا تتأثر بترتيب الحقول */
function ada_fp(array $data): string
{
    $data += ['platform' => 'meta']; // مسودات قديمة
    $s = function ($x) use (&$s) { if (!is_array($x)) return is_scalar($x) ? (string)$x : ''; if (array_keys($x) !== range(0, count($x) - 1)) ksort($x); return array_map($s, $x); };
    return substr(sha1((string)json_encode($s(ab_clean($data, $data)), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 32);
}

function ada_last(int $wid, int $bid): ?array
{
    $q = db()->prepare('SELECT * FROM ad_approvals WHERE workspace_id = ? AND build_id = ? ORDER BY id DESC LIMIT 1'); $q->execute([$wid, $bid]); return $q->fetch() ?: null;
}

/** [المشاريع بمحتواها، آخر طلب اعتماد لكل مشروع] باستعلامين مهما كان عددها */
function ada_load(int $wid, array $ids): array
{
    if (!$ids) return [[], []];
    $in = implode(',', array_map('intval', $ids)); $bs = $rs = []; $def = ab_default_adset('EG', 1)['targeting'];
    $q = db()->prepare("SELECT * FROM ad_builds WHERE workspace_id = ? AND id IN ($in)"); $q->execute([$wid]);
    foreach ($q->fetchAll() as $r) { $r['data'] = json_decode((string)$r['data'], true) ?: []; foreach ((array)($r['data']['adSets'] ?? []) as $i => $s) $r['data']['adSets'][$i]['targeting'] = (array)($s['targeting'] ?? []) + $def; $bs[(int)$r['id']] = $r; } // كما في ab_get
    $q = db()->prepare("SELECT a.* FROM ad_approvals a JOIN (SELECT MAX(id) id FROM ad_approvals WHERE workspace_id = ? AND build_id IN ($in) GROUP BY build_id) m ON m.id = a.id"); $q->execute([$wid]);
    foreach ($q->fetchAll() as $r) $rs[(int)$r['build_id']] = $r;
    return [$bs, $rs];
}

/** حالة الطلب كما هي الآن: '' لا طلب، pending، approved، rejected، stale تغيّرت الحملة بعد الاعتماد أو الرفض */
function ada_state(?array $r, string $fp): string { return !$r ? '' : ($r['fp'] === $fp ? (string)$r['state'] : ($r['state'] === 'pending' ? 'pending' : 'stale')); }

/** يفتح طلبًا أو يحدّث الطلب المعلّق بآخر محتوى. لا يكرر الإشعار للطلب نفسه */
function ada_request(int $wid, array $b): void
{
    $fp = ada_fp($b['data']); $r = ada_last($wid, (int)$b['id']); $me = mcp_actor_id();
    if ($r && $r['state'] === 'pending') { if ($r['fp'] !== $fp) db()->prepare('UPDATE ad_approvals SET fp = ?, asked_by = ? WHERE id = ?')->execute([$fp, $me, (int)$r['id']]); return; } // من عدّل ثم طلب صار صاحب الطلب
    db()->prepare("INSERT INTO ad_approvals (workspace_id, build_id, fp, state, asked_by, created_at) VALUES (?, ?, ?, 'pending', ?, UTC_TIMESTAMP())")->execute([$wid, (int)$b['id'], $fp, $me]);
    log_activity('ads.approval_ask', $b['name'] . ' (#' . (int)$b['id'] . ')');
    $q = db()->prepare("SELECT user_id FROM workspace_users WHERE workspace_id = ? AND role = 'owner' AND status = 'active'"); $q->execute([$wid]);
    $who = trim((string)(current_user()['name'] ?? '')) ?: note('المساعد الذكي');
    foreach (array_unique(array_merge($q->fetchAll(PDO::FETCH_COLUMN), ada_approvers($wid))) as $o) if ((int)$o !== $me) crm_notify((int)$o, null, 'adapp', ['طلب %s اعتمادك لإطلاق الحملة «%s».', $who, (string)$b['name']]);
}

/** يُستدعى قبل كل خطوة إطلاق. يعيد سبب المنع، أو '' إن كان الإطلاق مسموحًا */
function ada_block(int $wid, array $b): string
{
    if (!ada_on($wid) || ada_owner($wid)) return '';
    try {
        $r = ada_last($wid, (int)$b['id']); $s = ada_state($r, ada_fp($b['data'])); if ($s === 'approved') return '';
        if ($s === 'rejected') return trim(t('أُعيدت هذه الحملة إليك للتعديل. عدّلها ثم اطلب الاعتماد.') . ((string)$r['note'] !== '' ? ' ' . t('الملاحظة: %s', (string)$r['note']) : '')); // المحتوى المرفوض نفسه لا يفتح طلبًا ثانيًا
        ada_request($wid, $b);
    } catch (Throwable $e) { error_log('ad approval: ' . $e->getMessage()); return t('تعذّر التحقق من اعتماد الحملة الآن. حاول بعد قليل.'); }
    return t('تحتاج هذه الحملة إلى اعتماد قبل الإطلاق. أُرسل طلبك، وسيصلك إشعار بالقرار.');
}

/** تشغيل حملة أو إنشاؤها نشطة: للمالك، أو لحملة أُطلقت من مشروع معتمد */
function ada_block_run(int $wid, string $cid = ''): string
{
    if (!ada_on($wid) || ada_owner($wid)) return '';
    if ($cid !== '') try {
        $q = db()->prepare("SELECT b.progress FROM ad_builds b WHERE b.workspace_id = ? AND b.progress LIKE ? AND EXISTS (SELECT 1 FROM ad_approvals a WHERE a.workspace_id = b.workspace_id AND a.build_id = b.id AND a.state = 'approved')");
        $q->execute([$wid, '%' . addcslashes($cid, '%_\\') . '%']);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $p) if ((string)(json_decode((string)$p, true)['ids']['campaign'] ?? '') === $cid) return '';
    } catch (Throwable $e) { error_log('ad approval: ' . $e->getMessage()); return t('تعذّر التحقق من اعتماد الحملة الآن. حاول بعد قليل.'); }
    return t('تشغيل الحملات يحتاج إلى المالك، لأنه فعّل الاعتماد قبل الإطلاق. الإيقاف متاح لك.');
}

/** رفع ميزانية قائمة أو تغيير نوعها: للمالك. الخفض متاح دائمًا، والنقل بين حملتين لا يزيد المجموع */
function ada_block_raise(int $wid, float $old, string $oldT, float $new, string $newT): string
{
    if (!ada_on($wid) || ada_owner($wid) || ($new <= $old + 0.004 && ($oldT === 'lifetime') === ($newT === 'lifetime'))) return '';
    return t('رفع الميزانية أو تغيير نوعها يحتاج إلى المالك، لأنه فعّل الاعتماد. الخفض متاح لك.');
}

/** النقل من حملة لا تعمل يرفع الإنفاق الفعلي: للمالك وحده */
function ada_block_move(int $wid, string $fromStatus): string
{
    return !ada_on($wid) || ada_owner($wid) || strtolower($fromStatus) === 'active' ? '' : t('النقل من حملة غير نشطة يرفع الإنفاق الفعلي، فيحتاج إلى المالك لأنه فعّل الاعتماد.');
}

function ada_pending(int $wid): int
{
    try { $q = db()->prepare("SELECT COUNT(*) FROM ad_approvals a JOIN ad_builds b ON b.id = a.build_id AND b.workspace_id = a.workspace_id WHERE a.workspace_id = ? AND a.state = 'pending'"); $q->execute([$wid]); return (int)$q->fetchColumn(); } catch (Throwable $e) { return 0; }
}

/** إجراءات الصفحة. @return array{bool,string} */
function ada_do(int $wid, array $p): array
{
    $s = function ($k) use ($p) { return is_string($p[$k] ?? null) ? $p[$k] : ''; }; $op = $s('op'); $own = ada_owner($wid);
    if ($op === 'toggle') {
        if (!$own) return [false, t('تفعيل الاعتماد للمالك فقط.')];
        $on = $s('on') === '1'; save_setting('ads_approval_' . $wid, $on ? '1' : ''); log_activity('ads.approval_' . ($on ? 'on' : 'off'), '');
        return [true, $on ? t('فُعّل الاعتماد قبل الإطلاق.') : t('أُلغي الاعتماد قبل الإطلاق.')];
    }
    if ($op === 'approvers') {
        if (!$own) return [false, t('تعيين المعتمِدين للمالك فقط.')];
        $ids = array_values(array_unique(array_map('intval', array_filter((array)($p['who'] ?? []), 'is_scalar')))); save_setting('ads_approvers_' . $wid, json_encode(array_slice($ids, 0, 30))); $ok = ada_approvers($wid); save_setting('ads_approvers_' . $wid, json_encode($ok));
        log_activity('ads.approvers', implode(', ', $ok)); return [true, t('حُفظ من يعتمد الحملات.')];
    }
    $b = ab_get($wid, (int)$s('id')); if (!$b || !ab_allowed($b)) return [false, t('هذه الحملة غير متاحة لك.')];
    if ($b['state'] === 'launched') return [false, t('أُطلقت هذه الحملة من قبل.')];
    if ($op === 'ask') {
        if (!ada_on($wid)) return [false, t('الاعتماد غير مفعّل في هذه الشركة.')]; if (!can('ads.spend')) return [false, t('طلب الإطلاق يحتاج إلى صلاحية إدارة الإنفاق الإعلاني.')];
        if ($er = ab_errors($b['data'])) return [false, t('أكمل الحملة أولًا: %s', $er[0])];
        $st = ada_state(ada_last($wid, (int)$b['id']), ada_fp($b['data'])); if ($st === 'approved') return [false, t('هذه الحملة معتمدة من قبل.')]; if ($st === 'rejected') return [false, ada_block($wid, $b) ?: t('عدّل الحملة أولًا.')];
        ada_request($wid, $b); return [true, t('أُرسل طلب الاعتماد.')];
    }
    if ($op === 'approve' || $op === 'reject') {
        $r = ada_last($wid, (int)$b['id']); if (!ada_can($wid, $r)) return [false, $r && (int)$r['asked_by'] === mcp_actor_id() ? t('لا يمكنك اعتماد طلبك بنفسك.') : t('الاعتماد للمالك ومن يعيّنه.')]; if (!$r || $r['state'] !== 'pending') return [false, t('لا يوجد طلب معلّق لهذه الحملة. حدّث الصفحة.')];
        $fp = ada_fp($b['data']); if (!hash_equals($fp, $s('fp'))) return [false, t('تغيّرت الحملة بعد أن فتحت الصفحة. راجعها من جديد ثم قرّر.')];
        if (!$own && $op === 'approve' && $r['fp'] !== $fp) return [false, t('تغيّرت الحملة بعد الطلب. يلزم طلب جديد.')]; // وإلا عدّل المعتمِد طلب زميله ثم اعتمده
        $note = mb_substr(trim($s('note')), 0, 300); $st = $op === 'approve' ? 'approved' : 'rejected';
        $u = db()->prepare("UPDATE ad_approvals SET state = ?, fp = ?, note = ?, decided_by = ?, decided_at = UTC_TIMESTAMP() WHERE id = ? AND state = 'pending'"); $u->execute([$st, $fp, $note, mcp_actor_id(), (int)$r['id']]);
        if (!$u->rowCount()) return [false, t('قرر غيرك في هذا الطلب قبلك. حدّث الصفحة.')];
        log_activity('ads.approval_' . $st, $b['name'] . ' (#' . (int)$b['id'] . ')');
        if ((int)$r['asked_by'] && (int)$r['asked_by'] !== mcp_actor_id()) crm_notify((int)$r['asked_by'], null, 'adapp', $note !== '' ? [$op === 'approve' ? 'اعتُمدت حملتك «%s». يمكنك إطلاقها الآن. %s' : 'لم تُعتمد حملتك «%s». %s', (string)$b['name'], $note] : [$op === 'approve' ? 'اعتُمدت حملتك «%s». يمكنك إطلاقها الآن.' : 'لم تُعتمد حملتك «%s».', (string)$b['name']]);
        return [true, $op === 'approve' ? t('اعتُمدت الحملة. تُطلق عندما يضغط صاحبها «إطلاق».') : t('أُعيدت الحملة إلى صاحبها.')];
    }
    return [false, t('طلب غير صحيح.')];
}

function ada_render(): void
{
    $wid = (int)ws('id');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { [$ok, $m] = ada_do($wid, $_POST); flash($ok ? 'success' : 'error', $m); redirect(url('ad_builder', ['view' => 'approvals'])); }
    $own = ada_owner($wid); $on = ada_on($wid); $rows = []; $names = [];
    $ls = $on ? array_values(array_filter(ab_list($wid), function ($x) { return $x['state'] !== 'launched'; })) : []; [$bs, $rs] = ada_load($wid, array_column($ls, 'id'));
    $meId = mcp_actor_id(); $apm = !$own && $meId > 0 && $ls && in_array($meId, ada_approvers($wid), true); // قاعدة ada_can نفسها، تُقرأ مرة واحدة
    foreach ($ls as $x) {
        $b = $bs[(int)$x['id']] ?? null; if (!$b) continue;
        $fp = ada_fp($b['data']); $r = $rs[(int)$b['id']] ?? null; $s = ada_state($r, $fp); if ($own && $s === '') continue; $can = $own || $apm && $r && (int)$r['asked_by'] !== $meId; $b['data'] += ['platform' => 'meta', 'currency' => ''];
        $rows[] = ['b' => $b, 'fp' => $fp, 'r' => $r, 's' => $s, 'can' => $can, 'er' => $s === '' || $s === 'stale' ? (string)(ab_errors(ab_clean($b['data'], $b['data']))[0] ?? '') : ''];
    }
    usort($rows, function ($a, $b) { $o = ['pending' => 0, 'rejected' => 1, 'stale' => 1, '' => 2, 'approved' => 3]; return $o[$a['s']] <=> $o[$b['s']]; });
    foreach (function_exists('adt_members') ? adt_members() : [] as $u => $m) $names[(int)$u] = (string)$m['n'];
    $apv = $on ? ada_approvers($wid) : []; $team = []; if ($on && $own) { $q = db()->prepare("SELECT u.id, u.name, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' AND wu.role <> 'owner' ORDER BY u.name"); $q->execute([$wid]); foreach ($q->fetchAll() as $m) if (in_array('ads.spend', role_permissions((string)$m['role'], $wid), true)) $team[(int)$m['id']] = (string)$m['name']; }
    $L = ['' => ['bg-ink-100 text-ink-700', t('لم يُطلب اعتمادها')], 'pending' => ['bg-amber-100 text-amber-900', t('بانتظار الاعتماد')], 'approved' => ['bg-brand-50 text-brand-700', t('معتمدة')], 'rejected' => ['bg-red-50 text-red-800', t('لم تُعتمد')], 'stale' => ['bg-amber-100 text-amber-900', t('تغيّرت بعد القرار')]];
    render(t('اعتماد الحملات'), 'ads', function () use ($own, $on, $rows, $names, $L, $apv, $team) { ?>
    <div class="space-y-5">
      <div class="ui-head"><p class="!mt-0"><?= e(t('لا تُطلق حملة يجهّزها الفريق قبل أن يوافق المالك، أو من يعيّنه، على محتواها وميزانيتها.')) ?></p><a class="btn-ghost" href="<?= e(url('ad_builder')) ?>"><?= ui_icon('megaphone', 'w-4 h-4') ?><?= e(t('عرض الحملات')) ?></a></div>
      <section class="card p-5 flex flex-wrap items-center gap-4">
        <div class="min-w-0" style="flex:1 1 16rem"><h2 class="font-bold text-ink-900"><?= e($on ? t('الاعتماد مفعّل') : t('الاعتماد غير مفعّل')) ?></h2>
          <p class="text-sm text-ink-600 mt-1"><?= e(t('عند التفعيل يحتاج غير المالك إلى اعتماد قبل إطلاق حملة جديدة. ورفع ميزانية حملة قائمة أو تشغيلها للمالك وحده. الإيقاف وخفض الميزانية ونقلها من حملة نشطة إلى أخرى متاحة دون اعتماد.')) ?></p></div>
        <?php if ($own): ?><form method="post"<?= $on ? ' data-confirm="' . e(t('سيتمكن أصحاب صلاحية الإنفاق من الإطلاق دون موافقتك. هل تلغي الاعتماد؟')) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="on" value="<?= $on ? 0 : 1 ?>"><button class="<?= $on ? 'btn-ghost' : 'btn-primary' ?>"><?= e($on ? t('إلغاء الاعتماد') : t('تفعيل الاعتماد')) ?></button></form>
        <?php elseif (!$on): ?><p class="text-sm text-ink-600"><?= e(t('يفعّله المالك من هذه الصفحة.')) ?></p><?php endif; ?>
      </section>
      <?php if ($on && $own && $team): ?><section class="card p-5"><h2 class="font-bold text-ink-900"><?= e(t('من يعتمد معك؟')) ?></h2><p class="text-sm text-ink-600 mt-1"><?= e(t('يظهر هنا أصحاب صلاحية الإنفاق الإعلاني. لا يعتمد أحد منهم طلبه بنفسه.')) ?></p>
        <form method="post" class="mt-3 flex flex-wrap items-center gap-3"><?= csrf_field() ?><input type="hidden" name="op" value="approvers"><?php foreach ($team as $u => $n): ?><label class="flex items-center gap-2 text-sm text-ink-800" style="min-height:36px"><input type="checkbox" name="who[]" value="<?= (int)$u ?>"<?= in_array((int)$u, $apv, true) ? ' checked' : '' ?>><span dir="auto"><?= e($n) ?></span></label><?php endforeach; ?><button class="btn-ghost"><?= e(t('حفظ')) ?></button></form></section><?php endif; ?>
      <?php if ($on && !$rows): ?><?= ui_empty($own ? t('لا توجد طلبات اعتماد') : t('لا توجد حملات تنتظر الإطلاق'), $own ? t('عندما يطلب أحد الفريق إطلاق حملة تظهر هنا.') : t('أنشئ حملة ثم اطلب اعتمادها من هنا.'), 'check') ?><?php endif; ?>
      <?php foreach ($rows as $x): $b = $x['b']; $d = $b['data']; $r = $x['r']; $s = $x['s']; $ads = 0; foreach ((array)($d['adSets'] ?? []) as $st) $ads += count((array)($st['ads'] ?? [])); $main = ab_main_budget($d); ?>
      <article class="card p-5 space-y-3">
        <div class="flex flex-wrap items-start gap-3"><div class="min-w-0" style="flex:1 1 15rem"><h2 class="font-bold text-ink-900 break-words" dir="auto"><?= e($b['name']) ?></h2>
          <p class="text-sm text-ink-600 mt-1"><?= e(implode(' · ', array_filter([ab_platform_label((string)($d['platform'] ?? '')), (string)($d['accName'] ?? ''), $main > 0 ? t('%s في اليوم', ads_money($main, (string)($d['currency'] ?? ''))) : t('بلا ميزانية بعد'), ads_count($ads)]))) ?></p>
          <?php if ($r): ?><p class="text-xs text-ink-600 mt-1"><?= e(t('طلبها %s في %s', $names[(int)$r['asked_by']] ?? t('المساعد الذكي'), fmt_date($r['created_at'] . 'Z', 'Y-m-d H:i'))) ?></p><?php endif; ?>
          <?php if ($s === 'rejected' && (string)$r['note'] !== ''): ?><p class="text-sm text-red-800 mt-2" dir="auto"><?= e($r['note']) ?></p><?php endif; ?></div>
          <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $L[$s][0] ?>"><?= e($L[$s][1]) ?></span></div>
        <div class="flex flex-wrap items-start gap-2 ada-a">
          <a class="btn-ghost" href="<?= e(url('ad_builder', ['id' => (int)$b['id']])) ?>"><?= ui_icon('eye', 'w-4 h-4') ?><?= e(t('مراجعة الحملة')) ?></a>
          <?php if ($x['can'] && $s === 'pending'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="approve"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="fp" value="<?= e($x['fp']) ?>"><button class="btn-primary"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('اعتماد الحملة')) ?></button></form>
          <details class="w-full sm:w-auto"><summary class="btn-ghost cursor-pointer list-none"><?= e(t('إعادة للتعديل')) ?></summary><form method="post" class="mt-2 flex flex-wrap items-end gap-2"><?= csrf_field() ?><input type="hidden" name="op" value="reject"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="fp" value="<?= e($x['fp']) ?>"><label class="min-w-0" style="flex:1 1 15rem"><span class="label"><?= e(t('ما المطلوب تعديله؟')) ?></span><input name="note" class="input" maxlength="300" dir="auto"></label><button class="btn-ghost"><?= e(t('إرسال')) ?></button></form></details>
          <?php elseif (!$own && in_array($s, ['', 'stale'], true) && can('ads.spend') && $x['er']): ?><p class="text-sm text-ink-600 self-center"><?= e(t('أكمل الحملة أولًا: %s', $x['er'])) ?></p>
          <?php elseif (!$own && $s === 'rejected'): ?><p class="text-sm text-ink-600 self-center"><?= e(t('عدّلها ثم اطلب الاعتماد من جديد.')) ?></p>
          <?php elseif (!$own && in_array($s, ['', 'stale'], true) && can('ads.spend')): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="ask"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><button class="btn-primary"><?= e(t('طلب الاعتماد')) ?></button></form><?php endif; ?>
        </div>
      </article><?php endforeach; ?>
    </div>
    <?php }, ['full' => true]);
}
