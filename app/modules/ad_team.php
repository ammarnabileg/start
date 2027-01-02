<?php
/** فريق الحملة: مسؤول، وملاحظات (عامة أو على يوم من المنحنى)، ومهام. بيانات داخلية لا تصل إلى منصة الإعلان */

/** أعضاء الشركة الذين يفتحون قسم الإعلانات: id => [الاسم، يرى كل الحسابات] */
function adt_members(): array
{
    $st = db()->prepare("SELECT u.id, u.name, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' ORDER BY u.name");
    $st->execute([(int)ws('id')]); $m = acc_perm_map(); $o = [];
    foreach ($st->fetchAll() as $r) {
        $p = role_permissions((string)$r['role'], (int)ws('id')); if ($r['role'] !== 'owner' && !in_array('ads.view', $p, true)) continue;
        $id = (int)$r['id']; $o[$id] = ['n' => (string)$r['name'], 'all' => $r['role'] === 'owner' || in_array('team.manage', $p, true) || empty($m[$id])];
    }
    return $o;
}

/** أي هذه الحسابات الإعلانية يصل إليه العضو الآن؟ acc => true. كشرط ads_allowed_ids: اتصالات الشركة القائمة فقط، لا معرّف بقي من اتصال أُزيل.
 *  عطل المنصة لا يُفسَّر فقدًا للوصول: إن بقي حساب لم نجده وفشل اتصال، نرمي استثناءً */
function adt_reach(Zernio $z, int $uid, array $accs): array
{
    $m = adt_members()[$uid] ?? null; $own = array_map('strval', (array)(acc_perm_map()[$uid] ?? [])); $accs = array_fill_keys(array_map('strval', $accs), true); $o = []; $fail = false; if (!$m) return []; if ($m['all'] && isset($accs[''])) $o[''] = true; // حملة لم تذكر المنصة حسابها
    $down = function () { throw new RuntimeException(t('تعذّر التحقق من صلاحية هذا العضو الآن. حاول بعد قليل.')); };
    try { $cs = (array)($z->request('GET', '/v1/accounts', ['profileId' => zernio_profile()])['accounts'] ?? []); } catch (ZernioException $e) { $down(); }
    foreach ($cs as $x) { $c = (string)($x['_id'] ?? ''); if (count($o) === count($accs)) break;
        if ((!$m['all'] && !in_array($c, $own, true)) || !in_array($x['platform'] ?? '', ads_connection_platforms(), true) || ($x['enabled'] ?? true) === false) continue;
        try { foreach (ads_ad_accounts($z, $c) as $a) if (isset($accs[(string)($a['id'] ?? '')])) $o[(string)$a['id']] = true; } catch (ZernioException $e) { $fail = true; } }
    if ($fail && count($o) < count($accs)) $down();
    return $o;
}

/** هل يرى العضو حساب هذه الحملة؟ من صلاحيته محددة بحسابات لا تُسند إليه حملة لا يستطيع فتحها */
function adt_can_see(Zernio $z, int $uid, string $acc): bool
{
    $m = adt_members()[$uid] ?? null; return $m && ($m['all'] || adt_reach($z, $uid, [$acc]));
}

/** كل ما كتبه الفريق على الحملة، جاهزًا للعرض */
function adt_data(string $cid): array
{
    $o = ['owner' => 0, 'tags' => [], 'notes' => [], 'tasks' => []]; $me = (int)(current_user()['id'] ?? 0); $mgr = is_ws_owner() || can('team.manage'); $today = adt_today();
    try {
        $st = db()->prepare('SELECT i.*, u.name AS who, c.name AS author FROM ad_camp_items i LEFT JOIN users u ON u.id = i.user_id LEFT JOIN users c ON c.id = i.created_by WHERE i.workspace_id = ? AND i.cid = ? ORDER BY i.id DESC LIMIT 300');
        $st->execute([(int)ws('id'), $cid]);
    } catch (PDOException $e) { return $o; }
    foreach ($st->fetchAll() as $r) {
        if ($r['kind'] === 'owner') { $o['owner'] = (int)$r['user_id']; continue; }
        if ($r['kind'] === 'tag') { array_unshift($o['tags'], (string)$r['body']); continue; }
        $mine = (int)$r['created_by'] === $me; $x = ['id' => (int)$r['id'], 'body' => (string)$r['body'], 'by' => (string)($r['author'] ?? ''), 'at' => fmt_date((string)$r['created_at'], 'Y-m-d'), 'day' => (string)($r['day'] ?? ''), 'del' => $mine || $mgr];
        if ($r['kind'] === 'note') $o['notes'][] = $x + ['who' => (string)($r['who'] ?? '')];
        else $o['tasks'][] = $x + ['who' => (string)($r['who'] ?? ''), 'done' => !empty($r['done_at']), 'late' => empty($r['done_at']) && $r['day'] && $r['day'] < $today, 'tick' => $mine || $mgr || !(int)$r['user_id'] || (int)$r['user_id'] === $me];
    }
    usort($o['tasks'], function ($a, $b) { return ($a['done'] <=> $b['done']) ?: (($a['day'] ?: '9999') <=> ($b['day'] ?: '9999')) ?: ($b['id'] <=> $a['id']); });
    return $o;
}

function adt_today(): string { return (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); }

/** ملخص الفريق لصفوف القائمة: cid => [المسؤول، مهام مفتوحة، متأخرة] */
function adt_summary(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen'))); if (!$ids) return []; $o = [];
    try {
        $st = db()->prepare("SELECT i.cid, i.kind, i.day, i.body, u.name FROM ad_camp_items i LEFT JOIN users u ON u.id = i.user_id WHERE i.workspace_id = ? AND i.kind IN ('owner','task','tag') AND i.done_at IS NULL AND i.cid IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY i.id');
        $st->execute(array_merge([(int)ws('id')], $ids));
    } catch (PDOException $e) { return []; }
    $t = adt_today();
    foreach ($st->fetchAll() as $r) { $c = (string)$r['cid']; $o[$c] = $o[$c] ?? ['who' => '', 'n' => 0, 'late' => 0, 'tags' => []]; if ($r['kind'] === 'tag') { $o[$c]['tags'][] = (string)$r['body']; continue; } if ($r['kind'] === 'owner') $o[$c]['who'] = (string)($r['name'] ?? ''); else { $o[$c]['n']++; if ($r['day'] && $r['day'] < $t) $o[$c]['late']++; } }
    return $o;
}

/** حملات العضو: هو مسؤولها أو له فيها مهمة مفتوحة. cid => true */
function adt_mine(): array
{
    try {
        $st = db()->prepare("SELECT DISTINCT cid FROM ad_camp_items WHERE workspace_id = ? AND user_id = ? AND kind IN ('owner','task') AND done_at IS NULL");
        $st->execute([(int)ws('id'), (int)(current_user()['id'] ?? 0)]); return array_fill_keys(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
    } catch (PDOException $e) { return []; }
}

/** وسوم الشركة: الوسم => [cid => true]، بترتيب الأكثر استعمالًا */
function adt_tags(): array
{
    try { $st = db()->prepare("SELECT body, cid FROM ad_camp_items WHERE workspace_id = ? AND kind = 'tag'"); $st->execute([(int)ws('id')]); } catch (PDOException $e) { return []; }
    $o = []; foreach ($st->fetchAll() as $r) $o[(string)$r['body']][(string)$r['cid']] = true; uasort($o, function ($a, $b) { return count($b) <=> count($a); }); return $o;
}

/** ينفّذ إجراء الفريق على حملة تأكدنا أنها متاحة لهذا العضو. يعيد رسالة النجاح، أو يرمي RuntimeException بالسبب */
function adt_do(Zernio $z, array $k, string $cid, array $p): string
{
    $w = (int)ws('id'); $me = (int)(current_user()['id'] ?? 0); $mgr = is_ws_owner() || can('team.manage'); $s = function ($f) use ($p) { return is_string($p[$f] ?? null) ? trim($p[$f]) : ''; };
    $op = $s('op'); $name = (string)($k['n'] ?? '') !== '' ? (string)$k['n'] : $cid; $my = (string)(current_user()['name'] ?? '');
    $user = function () use ($s, $z, $k) { $u = (int)$s('user'); if ($u && !adt_can_see($z, $u, (string)$k['a'])) throw new RuntimeException(t('هذا العضو لا يستطيع فتح حساب هذه الحملة. اختر عضوًا آخر أو عدّل صلاحيته من صفحة الفريق.')); return $u; };
    if ($op === 'owner') {
        if (!$mgr && !can('ads.spend')) throw new RuntimeException(t('تعيين مسؤول الحملة يتطلب صلاحية إدارة الإنفاق الإعلاني.'));
        $u = $user(); $pdo = db(); $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT user_id FROM ad_camp_items WHERE workspace_id = ? AND cid = ? AND kind = 'owner' FOR UPDATE"); $st->execute([$w, $cid]); $was = (int)$st->fetchColumn();
            $pdo->prepare("DELETE FROM ad_camp_items WHERE workspace_id = ? AND cid = ? AND kind = 'owner'")->execute([$w, $cid]);
            if ($u) $pdo->prepare("INSERT INTO ad_camp_items (workspace_id, cid, kind, user_id, created_by) VALUES (?, ?, 'owner', ?, ?)")->execute([$w, $cid, $u, $me]);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        if ($u !== $was) { log_activity('ads.owner', $name . ' (' . $cid . '): ' . ($u ? adt_members()[$u]['n'] : '-')); if ($u && $u !== $me) crm_notify($u, null, 'ads', ['عيّنك %s مسؤولًا عن الحملة «%s»', $my, $name]); }
        return $u ? t('أصبح %s مسؤولًا عن الحملة.', adt_members()[$u]['n']) : t('لم يعد للحملة مسؤول.');
    }
    if ($op === 'tag' || $op === 'untag') {
        $b = mb_substr(trim((string)preg_replace('/[\s,،]+/u', ' ', $s('body'))), 0, 30); if ($b === '') throw new RuntimeException(t('اكتب الوسم أولًا.'));
        if ($op === 'untag') { db()->prepare("DELETE FROM ad_camp_items WHERE workspace_id = ? AND cid = ? AND kind = 'tag' AND body = ?")->execute([$w, $cid, $b]); return t('أُزيل الوسم.'); }
        $have = adt_data($cid)['tags']; foreach ($have as $x) if (mb_strtolower($x) === mb_strtolower($b)) return t('الوسم موجود على الحملة.');
        if (count($have) >= 8) throw new RuntimeException(t('يمكنك وضع 8 وسوم على الحملة. أزل وسمًا أولًا.'));
        foreach (array_keys(adt_tags()) as $x) if (mb_strtolower((string)$x) === mb_strtolower($b)) $b = (string)$x; // الوسم نفسه بحروف مختلفة لا يصير وسمين
        db()->prepare("INSERT INTO ad_camp_items (workspace_id, cid, kind, body, created_by) VALUES (?, ?, 'tag', ?, ?)")->execute([$w, $cid, $b, $me]); return t('أُضيف الوسم.');
    }
    if ($op === 'note' || $op === 'task') {
        $b = mb_substr($s('body'), 0, 1000); if ($b === '') throw new RuntimeException($op === 'note' ? t('اكتب الملاحظة أولًا.') : t('اكتب المهمة أولًا.'));
        $d = $s('day'); $dt = $d === '' ? null : DateTime::createFromFormat('!Y-m-d', $d); if ($d !== '' && (!$dt || $dt->format('Y-m-d') !== $d)) throw new RuntimeException(t('التاريخ غير صحيح.'));
        if ($d !== '' && $op === 'note' && $d > adt_today()) throw new RuntimeException(t('اختر اليوم أو تاريخًا سابقًا.')); if ($d !== '' && $op === 'task' && $d < adt_today()) throw new RuntimeException(t('اختر موعدًا من اليوم فصاعدًا.'));
        $u = $user(); $st = db()->prepare("SELECT COUNT(*) FROM ad_camp_items WHERE workspace_id = ? AND cid = ? AND kind IN ('note','task')"); $st->execute([$w, $cid]);
        if ((int)$st->fetchColumn() >= 250) throw new RuntimeException(t('بلغت الحملة 250 ملاحظة ومهمة. احذف القديم أولًا.'));
        db()->prepare('INSERT INTO ad_camp_items (workspace_id, cid, kind, day, user_id, body, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$w, $cid, $op, $d ?: null, $u ?: null, $b, $me]);
        if ($u && $u !== $me) crm_notify($u, null, 'ads', [$op === 'task' ? 'أسند إليك %s مهمة على الحملة «%s»: %s' : 'ذكرك %s في ملاحظة على الحملة «%s»: %s', $my, $name, $b]);
        return $op === 'note' ? t('أُضيفت الملاحظة.') : t('أُضيفت المهمة.');
    }
    if (!in_array($op, ['done', 'open', 'del'], true)) throw new RuntimeException(t('طلب غير صحيح.'));
    $st = db()->prepare("SELECT * FROM ad_camp_items WHERE id = ? AND workspace_id = ? AND cid = ? AND kind IN ('note','task')"); $st->execute([(int)$s('item'), $w, $cid]); $r = $st->fetch();
    if (!$r) throw new RuntimeException(t('لم تعد موجودة. حدّث الصفحة.')); $own = (int)$r['created_by'] === $me || $mgr;
    if ($op === 'del') { if (!$own) throw new RuntimeException(t('يحذفها من كتبها أو مدير الفريق.')); db()->prepare('DELETE FROM ad_camp_items WHERE id = ? AND workspace_id = ?')->execute([(int)$r['id'], $w]); return t('حُذفت.'); }
    if ($r['kind'] !== 'task' || (!$own && (int)$r['user_id'] && (int)$r['user_id'] !== $me)) throw new RuntimeException(t('ينهيها من أُسندت إليه أو من كتبها.'));
    db()->prepare('UPDATE ad_camp_items SET done_at = ' . ($op === 'done' ? 'NOW()' : 'NULL') . ' WHERE id = ? AND workspace_id = ?')->execute([(int)$r['id'], $w]);
    if ($op === 'done' && empty($r['done_at']) && (int)$r['created_by'] && (int)$r['created_by'] !== $me) crm_notify((int)$r['created_by'], null, 'ads', ['أنهى %s مهمة على الحملة «%s»: %s', $my, $name, (string)$r['body']]);
    return $op === 'done' ? t('أُنهيت المهمة.') : t('أُعيد فتح المهمة.');
}

function adt_html(string $cid): string
{
    $d = adt_data($cid); $m = array_map(function ($x) { return $x['n']; }, adt_members()); $set = is_ws_owner() || can('team.manage') || can('ads.spend');
    if ($d['owner'] && !isset($m[$d['owner']])) { $st = db()->prepare('SELECT name FROM users WHERE id = ?'); $st->execute([$d['owner']]); $m[$d['owner']] = (string)$st->fetchColumn(); } // غادر الفريق أو تغيّر دوره: يبقى ظاهرًا حتى يُستبدل
    $opt = function (int $sel, string $none) use ($m) { $h = '<option value="">' . e($none) . '</option>'; foreach ($m as $i => $n) $h .= '<option value="' . (int)$i . '"' . ($i === $sel ? ' selected' : '') . '>' . e($n) . '</option>'; return $h; }; $now = adt_today();
    ob_start(); ?>
    <section class="card p-5" id="adt">
      <div class="flex flex-wrap items-center gap-3 mb-4"><b class="text-ink-900 me-auto"><?= e(t('فريق الحملة')) ?></b>
        <label class="flex items-center gap-2 text-sm text-ink-600"><?= e(t('المسؤول')) ?><select id="adt-own" class="input !mt-0 !w-auto max-w-[12rem]"<?= $set ? '' : ' disabled' ?>><?= $opt($d['owner'], t('بلا مسؤول')) ?></select></label></div>
      <div class="adt-tags mb-5"><span class="text-sm text-ink-600"><?= e(t('الوسوم')) ?></span><span id="adt-g" class="contents"></span>
        <form id="adt-gf"><input class="input" name="body" maxlength="30" list="adt-gl" required aria-label="<?= e(t('وسم جديد')) ?>" placeholder="<?= e(t('مثال: رمضان')) ?>"><button class="btn-ghost !py-1"><?= e(t('أضف وسمًا')) ?></button></form><datalist id="adt-gl"><?php foreach (acc_allowed() === null ? array_slice(array_keys(adt_tags()), 0, 50) : [] as $g): ?><option value="<?= e((string)$g) ?>"><?php endforeach; ?></datalist></div>
      <div class="grid lg:grid-cols-2 gap-6">
        <div><h3 class="text-sm font-bold text-ink-900 mb-2"><?= e(t('المهام')) ?></h3>
          <form class="adt-f" data-op="task"><input name="body" class="input" maxlength="1000" required aria-label="<?= e(t('المهمة')) ?>" placeholder="<?= e(t('مثال: غيّر صورة الإعلان الأضعف')) ?>">
            <div class="adt-r"><select name="user" class="input" aria-label="<?= e(t('تُسند إلى')) ?>"><?= $opt(0, t('بلا شخص محدد')) ?></select><input type="date" name="day" class="input" id="adt-due" data-dp="start" data-dp-empty="<?= e(t('بلا موعد')) ?>" min="<?= e($now) ?>" aria-label="<?= e(t('موعد الانتهاء')) ?>"><button class="btn-primary"><?= e(t('أضف')) ?></button></div></form>
          <ul class="adt-l" id="adt-t"></ul></div>
        <div><h3 class="text-sm font-bold text-ink-900 mb-2"><?= e(t('الملاحظات')) ?></h3>
          <form class="adt-f" data-op="note"><input name="body" class="input" maxlength="1000" required aria-label="<?= e(t('الملاحظة')) ?>" placeholder="<?= e(t('مثال: بدأ عرض نهاية الأسبوع')) ?>">
            <div class="adt-r"><select name="user" class="input" aria-label="<?= e(t('نبّه زميلًا')) ?>"><?= $opt(0, t('نبّه زميلًا')) ?></select><input type="date" name="day" class="input" id="adt-day" data-dp="start" data-dp-empty="<?= e(t('بلا يوم محدد')) ?>" data-dp-past max="<?= e($now) ?>" aria-label="<?= e(t('اليوم الذي تخصه الملاحظة')) ?>"><button class="btn-primary"><?= e(t('أضف')) ?></button></div>
            <p class="text-xs text-ink-500"><?= e(t('إن اخترت يومًا ظهرت الملاحظة علامةً على الرسم اليومي.')) ?></p></form>
          <ul class="adt-l" id="adt-n"></ul></div>
      </div>
    </section>
    <script<?= csp_nz() ?>>window.ADT = <?= json_encode(['d' => $d, 'T' => ['untag' => t('أزل الوسم «%s»'), 'noT' => t('لا مهام على هذه الحملة.'), 'noN' => t('لا ملاحظات بعد.'), 'late' => t('متأخرة'), 'due' => t('حتى %s'), 'to' => t('إلى %s'), 'del' => t('حذف'), 'delQ' => t('حذف «%s»؟'), 'done' => t('أنهِ المهمة'), 'open' => t('أعد فتح المهمة'), 'on' => t('على يوم %s'), 'err' => t('تعذّر الحفظ. تحقق من الاتصال وحاول مرة أخرى.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    window.DPICK = window.DPICK || <?= json_encode(['now' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i'), 'tz' => ab_tz_label()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/date-pick.js?v=<?= asset_v('assets/date-pick.js') ?>"></script>
    <?php return (string)ob_get_clean();
}
