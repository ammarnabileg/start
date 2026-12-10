<?php
/** المنافسات: صفحة واحدة بسويتش — «نشطة» (اللي بتطابق مجالك من اعتماد وغيره) و«مرساة» (مين كسب وبكام) */
$wid = (int)ws('id');
$mgr = is_ws_owner() || can('crm.manage');
$J = function ($a, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    // كلمات البحث: بتيجي من معرفة الشركة، والمستخدم بيقفل أي كلمة أو يضيف كلماته
    if ($a === 'kw_ai') { // كلمات بلغة اعتماد من الذكاء الاصطناعي
        if (!$mgr) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        try { $r = tnd_ai_words(true); } catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()], 502); }
        if (!$r || (!$r['activities'] && !$r['keywords'])) $J(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي من التكاملات، وكمّل معرفة الشركة.')]);
        $J(['ok' => true, 'n' => count($r['activities']) + count($r['keywords']), 'why' => $r['why']]);
    }
    if (in_array($a, ['kw_add', 'kw_off', 'kw_on', 'kw_del', 'cfg'], true)) {
        if (!$mgr) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        $c = tnd_cfg(); $w = mb_substr(trim((string)($_POST['w'] ?? '')), 0, $a === 'kw_add' ? 40 : 255); $k = tnd_norm($w);
        $drop = function (array $l) use ($k) { return array_values(array_filter($l, function ($x) use ($k) { return tnd_norm($x) !== $k; })); };
        if ($a === 'kw_add' && mb_strlen($k) < 2) $J(['ok' => false, 'error' => t('الكلمة قصيرة جدًا.')]);
        if ($a === 'kw_add' && count($c['add']) >= 60) $J(['ok' => false, 'error' => t('وصلت للحد الأقصى (60 كلمة).')]);
        if ($a === 'kw_add' && mb_strlen($k) >= 2) { $c['off'] = $drop($c['off']); if (!in_array($k, array_map('tnd_norm', $c['words']), true)) $c['add'][] = $w; }
        if ($a === 'kw_off' && $k !== '' && !in_array($k, array_map('tnd_norm', $c['off']), true)) { if (count($c['off']) >= 200) $J(['ok' => false, 'error' => t('وصلت للحد الأقصى.')]); $c['off'][] = $w; }
        if ($a === 'kw_on') $c['off'] = $drop($c['off']);
        if ($a === 'kw_del') $c['add'] = $drop($c['add']);
        if ($a === 'cfg') { $c['not'] = tnd_words_clean($_POST['not'] ?? '', 40); $c['min_days'] = (int)($_POST['min_days'] ?? 2); }
        tnd_cfg_save($c); log_activity('tenders.' . $a, $w);
        $J(['ok' => true]);
    }
    if ($a === 'apify_pull' && is_ws_owner() && tnd_apify_on()) {
        // مفتاح Apify مشترك للمنصة كلها: السحب اليدوي مرة في اليوم للكل، والمدير بس يقدر يعيده
        if (!is_admin() && (string)setting('tenders_apify_day', '') === gmdate('Y-m-d')) $J(['ok' => false, 'error' => t('تم سحب المناقصات اليوم بالفعل. التحديث التالي غدًا.')], 429);
        try { if ((string)setting('tenders_apify_run', '') === '') { tnd_apify_start((string)setting('tenders_apify_full_done', '') === ''); save_setting('tenders_apify_day', gmdate('Y-m-d')); } $J(['ok' => true]); }
        catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()], 400); }
    }
    if ($a === 'apify_poll' && is_ws_owner() && tnd_apify_on()) {
        if (!tnd_apify_lock()) $J(['ok' => true, 'done' => false]);
        try { $c = tnd_apify_collect(); if ($c !== null) { $q = json_decode((string)setting('tenders_apify_queue', ''), true); if (is_array($q) && $q) { tnd_apify_start((string)setting('tenders_apify_full_done', '') === ''); $J(['ok' => true, 'done' => false, 'res' => $c]); } } $J(['ok' => true, 'done' => $c !== null, 'res' => $c]); } /* باقي الكلمات في الطابور تكمل */ catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()], 400); }
    }
    if ($a === 'etimad_pull' && is_ws_owner()) {
        // سحب مباشر مجاني من اعتماد (synchronous). مرة في اليوم للكل، والمدير يقدر يعيده.
        if (!is_admin() && (string)setting('tenders_etimad_pull_day', '') === gmdate('Y-m-d')) $J(['ok' => false, 'error' => t('تم سحب المناقصات اليوم بالفعل. التحديث التالي غدًا.')], 429);
        try { @set_time_limit(90); $res = tnd_etimad_pull_now(); save_setting('tenders_etimad_pull_day', gmdate('Y-m-d')); $J(['ok' => true, 'res' => $res]); }
        catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()], 400); }
    }
    if ($a === 'pull' && is_ws_owner() && function_exists('tnd_source_pull_now')) {
        // سحب مباشر مجاني موحّد: المستخدم بيختار الدولة/المصدر من بوب أب، ونفس طريقة اعتماد لكلهم
        $src = preg_replace('/[^a-z_]/', '', (string)($_POST['src'] ?? 'etimad')) ?: 'etimad';
        if (!isset(tnd_sources()[$src])) $J(['ok' => false, 'error' => t('المصدر غير متاح.')], 400);
        $day = 'tenders_pull_day_' . $src;
        if (!is_admin() && (string)setting($day, '') === gmdate('Y-m-d')) $J(['ok' => false, 'error' => t('تم سحب هذا المصدر اليوم بالفعل. التحديث التالي غدًا.')], 429);
        try { @set_time_limit(120); $res = tnd_source_pull_now($src); save_setting($day, gmdate('Y-m-d')); $J(['ok' => true, 'res' => $res]); }
        catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()], 400); }
    }
    // حالة منافسة (حفظ، قدّمت، إخفاء، صفقة) - JSON
    $tid = (int)($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $st->execute([$tid]); $t = $st->fetch();
    if (!$t) $J(['ok' => false, 'error' => t('المنافسة دي مش موجودة.')], 404);
    if (!$mgr && in_array($a, ['fav', 'applied', 'hidden', 'clear'], true)) { $cm = db()->prepare('SELECT status FROM tender_marks WHERE workspace_id = ? AND tender_id = ?'); $cm->execute([(int)ws('id'), (int)($_POST['id'] ?? 0)]); $cur = (string)($cm->fetchColumn() ?: ''); if (in_array($a, ['applied', 'hidden'], true) || !in_array($cur, ['', 'fav'], true)) $J(['ok' => false, 'error' => t('مالكش صلاحية.')]); } // المفضلة للكل، والباقي للمدير
    if (in_array($a, ['fav', 'applied', 'hidden', 'clear'], true)) {
        tnd_mark($tid, $a === 'clear' ? '' : $a);
        log_activity('tenders.' . $a, (string)$t['ref']);
        $J(['ok' => true, 'status' => $a === 'clear' ? '' : $a]);
    }
    if ($a === 'deal') {
        if (!module_enabled('crm') || !can('crm.view')) $J(['ok' => false, 'error' => t('مالكش صلاحية على العملاء.')], 403);
        $agency = trim((string)$t['agency']) ?: t('جهة حكومية');
        $l = crm_lead_upsert(['source' => 'tender', 'ext_id' => 'tender:' . $t['src'] . ':' . $t['ext_id'], 'name' => $t['branch'] ?: $agency, 'company' => $agency, 'country' => 'SA', 'owner_id' => can('crm.manage') ? null : (int)(current_user()['id'] ?? 0), 'respect_owner' => 1]);
        if (!$l) $J(['ok' => false, 'error' => t('حصلت مشكلة.')], 500);
        if (empty($l['merged'])) {
            $due = $t['deadline'] ? date('Y-m-d H:i:s', max(time() + 3600, strtotime($t['deadline']) - 3 * 86400)) : null;
            db()->prepare("UPDATE crm_leads SET stage = 'qualified', note = ?, next_at = ?, next_note = ? WHERE id = ? AND workspace_id = ?")->execute([
                mb_substr(t('منافسة على اعتماد: %s', $t['name']) . "\n" . t('الرقم المرجعي: %s', $t['ref']) . "\n" . tnd_url($t), 0, 2000), $due,
                mb_substr(t('آخر موعد لتقديم العروض %s', $t['deadline'] ? fmt_date($t['deadline'], 'd/m h:i A') : '-'), 0, 255), (int)$l['id'], $wid]);
            if (function_exists('crm_act_add')) crm_act_add((int)$l['id'], 'note', '🏛️ ' . t('اتحولت من منافسة: %s', mb_substr($t['name'], 0, 200)));
        }
        if ($mgr || in_array((string)(($tmq = db()->prepare('SELECT status FROM tender_marks WHERE workspace_id = ? AND tender_id = ?')) && $tmq->execute([(int)ws('id'), $tid]) ? ($tmq->fetchColumn() ?: '') : ''), ['', 'fav'], true)) tnd_mark($tid, 'applied', null, (int)$l['id']); else db()->prepare('UPDATE tender_marks SET lead_id = ? WHERE workspace_id = ? AND tender_id = ?')->execute([(int)$l['id'], (int)ws('id'), $tid]); // الربط يتسجل والعلامة تفضل
        log_activity('tenders.deal', (string)$t['ref']);
        $J(['ok' => true, 'status' => 'applied', 'lead' => (int)$l['id'], 'url' => url('prospects', ['lead' => (int)$l['id']])]);
    }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

/* ===== بيانات العرض النشط ===== */
$cfg = tnd_cfg();
$h = tnd_health();
$rows = tnd_list(true, 3000);
$seen = array_flip(array_column($rows, 'id'));
foreach (['fav', 'applied'] as $m) foreach (tnd_marked($m) as $t) if (!isset($seen[$t['id']])) { $t['hits'] = []; $rows[] = $t; $seen[$t['id']] = 1; }
$counts = ['match' => 0, 'soon' => 0, 'fav' => 0, 'applied' => 0, 'all' => 0];
foreach ($rows as $t) { $hid = $t['mark'] === 'hidden'; $act = !$t['deadline'] || strtotime($t['deadline']) > time();
    if ($t['hits'] && !$hid && $act) $counts['match']++; if ($t['hits'] && !$hid && $act && $t['deadline'] && strtotime($t['deadline']) < time() + 3 * 86400) $counts['soon']++;
    if ($t['mark'] === 'fav') $counts['fav']++; if ($t['mark'] === 'applied') $counts['applied']++; if (!$hid && $act) $counts['all']++; }
// قيم الفلاتر (فاسِت): الدولة، المنطقة، النشاط، الجهة، النوع — مبنية من المنافسات النشطة بس، مرتبة بالأكثر
$facets = ['co' => [], 'rg' => [], 'act' => [], 'agc' => [], 'typ' => []];
foreach ($rows as $t) {
    $vis = $t['mark'] !== 'hidden' && (!$t['deadline'] || strtotime($t['deadline']) > time());
    if (!$vis) continue;
    $co = strtoupper(trim((string)($t['country'] ?? 'SA'))) ?: 'SA';
    $facets['co'][$co] = ($facets['co'][$co] ?? 0) + 1;
    foreach (['rg' => trim((string)($t['region'] ?? '')), 'act' => trim((string)$t['activity']), 'agc' => trim((string)$t['agency']), 'typ' => trim((string)$t['type'])] as $k => $v) {
        if ($v !== '') $facets[$k][$v] = ($facets[$k][$v] ?? 0) + 1;
    }
}
foreach ($facets as &$f) { arsort($f); } unset($f);

/* ===== بيانات العرض المرسى ===== */
$aw_q = mb_substr(trim((string)($_GET['aq'] ?? '')), 0, 100);
$aw_rows = function_exists('taw_list') ? taw_list($aw_q) : [];
$aw_apify = function_exists('tnd_apify_on') && tnd_apify_on();
$aw_runs = $aw_apify ? (json_decode((string)setting('taw_runs_' . $wid, '[]'), true) ?: []) : [];
$aw_err = $aw_apify ? (string)setting('taw_err_' . $wid, '') : '';
$aw_tot = array_sum(array_map(function ($r) { return (float)$r['award_sar']; }, $aw_rows));
$aw_winners = []; foreach ($aw_rows as $r) $aw_winners[$r['winner']] = ($aw_winners[$r['winner']] ?? 0) + 1; arsort($aw_winners);

// العرض الافتراضي: نشطة، إلا لو جه ?view=awarded أو بحث في المرساة
$view = ((string)($_GET['view'] ?? '') === 'awarded' || $aw_q !== '') ? 'awarded' : 'active';

render(t('المنافسات'), 'tenders', function () use ($cfg, $h, $rows, $counts, $mgr, $facets, $wid, $view, $aw_rows, $aw_q, $aw_apify, $aw_runs, $aw_err, $aw_tot, $aw_winners) {
    $ago = function ($sec) { if ($sec === null) return t('لسه ماوصلش بيانات'); if ($sec < 3600) return t('من %s دقيقة', max(1, intdiv($sec, 60))); if ($sec < 86400) return t('من %s ساعة', intdiv($sec, 3600)); return t('من %s يوم', intdiv($sec, 86400)); };
    $mark = function (string $txt, array $hits) { $hits = array_values(array_filter(array_map('strval', $hits), 'strlen')); if (!$hits) return e($txt); usort($hits, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); }); $parts = preg_split('/(' . implode('|', array_map(function ($w) { return preg_quote($w, '/'); }, $hits)) . ')/u', $txt, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$txt]; $o = ''; foreach ($parts as $k => $pc) $o .= $k % 2 ? '<mark class="bg-amber-100 text-ink-900 rounded px-0.5">' . e($pc) . '</mark>' : e($pc); return $o; };
    ?>

    <?php if ($mgr): ?>
    <?php $ai = json_decode((string)setting('tnd_ai_' . (int)ws('id'), ''), true); $ai = is_array($ai) ? $ai : ['activities' => [], 'keywords' => [], 'why' => ''];
      $offK = array_flip(array_map('tnd_norm', $cfg['off'])); $actK = array_flip(array_map('tnd_norm', (array)$ai['activities']));
      $cnt = tnd_word_counts(array_values(array_unique(array_merge($cfg['auto'], $cfg['add']))));
      $grp = ['act' => [], 'kw' => [], 'mine' => []];
      foreach ($cfg['auto'] as $w) $grp[isset($actK[tnd_norm($w)]) ? 'act' : 'kw'][] = $w; $grp['mine'] = $cfg['add'];
      foreach ($grp as &$g) usort($g, function ($a, $b) use ($cnt, $offK) { return [isset($offK[tnd_norm($a)]), -($cnt[$a] ?? 0)] <=> [isset($offK[tnd_norm($b)]), -($cnt[$b] ?? 0)]; }); unset($g);
      $chip = function ($w, $kind) use ($cnt, $offK) { $off = $kind !== 'mine' && isset($offK[tnd_norm($w)]); $n = (int)($cnt[$w] ?? 0);
        return '<button type="button" data-kw="' . e($w) . '" data-a="' . ($kind === 'mine' ? 'kw_del' : ($off ? 'kw_on' : 'kw_off')) . '" class="kw ' . ($kind === 'mine' ? 'mine' : '') . ($off ? ' off' : '') . (!$off && !$n ? ' zero' : '') . '" title="'
          . e($kind === 'mine' ? t('شيلها') : ($off ? t('رجّعها') : t('وقّفها'))) . ($n ? '' : ' · ' . t('مفيش منافسات نشطة بتطابقها دلوقتي')) . '">' . e($w) . '<span class="kw-n">' . $n . '</span>' . ($kind === 'mine' ? ' ×' : '') . '</button>'; }; ?>
    <div id="tnd-cfg" popover class="m-0 kwp">
      <div class="kwp-h"><b><?= e(t('كلمات البحث')) ?></b><span class="kwp-n"><?= count($cfg['words']) ?></span>
        <?php if (function_exists('ai_connection') && ai_connection()): ?><button type="button" id="kw-ai" class="kwp-ai" title="<?= e(t('حدّث بلغة اعتماد')) ?>"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><span><?= e(t('اقتراح')) ?></span></button><?php endif; ?>
        <button type="button" class="kwp-x" popovertarget="tnd-cfg" popovertargetaction="hide"><?= ui_icon('x', 'w-4 h-4') ?></button></div>
      <p class="kwp-note"><?= ui_icon('bulb', 'w-3.5 h-3.5') ?><?= e(t('يتم السحب على الكلمات المفعّلة فقط لتوفير الرصيد. الرقم = عدد المنافسات النشطة المطابقة.')) ?></p>
      <form id="kw-add" class="kwp-add" data-no-ajax><input name="w" maxlength="40" dir="auto" placeholder="<?= e(t('أضف كلمة… مثلًا: صيانة شبكات')) ?>"><button><?= ui_icon('plus', 'w-4 h-4') ?></button></form>
      <div class="kwp-tabs" role="tablist"><?php $first = true; foreach (['act' => t('نشاطات'), 'kw' => t('كلمات'), 'mine' => t('كلماتك')] as $k => $l): if (!$grp[$k] && $k !== 'mine') continue; ?><button type="button" data-kt="<?= $k ?>" class="<?= $first ? 'on' : '' ?>"><?= e($l) ?><i><?= count($grp[$k]) ?></i></button><?php $first = false; endforeach; ?></div>
      <?php $first = true; foreach (['act', 'kw', 'mine'] as $k): if (!$grp[$k] && $k !== 'mine') continue;
        $live = []; $zero = []; foreach ($grp[$k] as $w) { if ($k !== 'mine' && !(int)($cnt[$w] ?? 0) && !isset($offK[tnd_norm($w)])) $zero[] = $w; else $live[] = $w; } ?>
        <div class="kwp-pane<?= $first ? '' : ' hidden' ?>" data-kp="<?= $k ?>"><div class="kwp-list" data-kw-list><?php foreach ($live as $w) echo $chip($w, $k); ?><?php if (!$grp[$k]): ?><span class="kwp-empty"><?= e(t('لم تُضف كلمات بعد.')) ?></span><?php endif; ?></div>
          <?php if ($zero): ?><details class="kwp-zero"><summary><?= e(t('بلا نتائج حاليًا (%s)', count($zero))) ?></summary><div class="kwp-list" data-kw-list><?php foreach ($zero as $w) echo $chip($w, $k); ?></div></details><?php endif; ?></div>
      <?php $first = false; endforeach; ?>
      <details class="kwp-more"><summary><?= ui_icon('sliders', 'w-3.5 h-3.5') ?><?= e(t('استبعاد وأيام')) ?></summary>
        <form id="kw-cfg" class="kwp-cfg" data-no-ajax>
          <textarea name="not" rows="2" dir="auto" placeholder="<?= e(t('استبعد لو فيها (كلمة في كل سطر)')) ?>"><?= e(implode("\n", (array)$cfg['not'])) ?></textarea>
          <label><span><?= e(t('اخفي اللي فاضل على آخر موعد فيها أقل من (يوم)')) ?></span><input type="number" name="min_days" value="<?= (int)$cfg['min_days'] ?>" min="0" max="30"></label>
          <button class="btn-ghost !text-xs"><?= e(t('حفظ')) ?></button></form></details>
      <a href="<?= e(url('knowledge')) ?>" class="kwp-kb"><?= e(t('الكلمات التلقائية مأخوذة من معرفة الشركة')) ?> ←</a>
    </div>
    <style>
      .kwp{position:fixed;inset:auto;margin:0;width:min(460px,94vw);max-height:72vh;overflow-y:auto;border-radius:16px;border:1px solid #e2e8f0;background:#fff;padding:.75rem;box-shadow:0 24px 50px -16px rgb(15 23 42/.35);font-size:.8rem}
      .kwp-h{display:flex;align-items:center;gap:.4rem;margin-bottom:.4rem}.kwp-h b{font-size:.92rem;color:#0f172a}
      .kwp-n{font-size:.68rem;font-weight:700;background:#eff6ff;color:#1d4ed8;border-radius:99px;padding:0 .45rem}
      .kwp-ai{margin-inline-start:auto;display:inline-flex;align-items:center;gap:.2rem;font-size:.72rem;font-weight:600;padding:.2rem .5rem;border-radius:99px;background:#f5f3ff;color:#6d28d9}
      .kwp-x{width:1.7rem;height:1.7rem;border-radius:8px;display:grid;place-items:center;color:#64748b}.kwp-x:hover{background:#f1f5f9}
      .kwp-note{display:flex;gap:.3rem;align-items:flex-start;font-size:.7rem;color:#64748b;line-height:1.5;margin-bottom:.5rem}
      .kwp-add{display:flex;gap:.3rem;margin:0 0 .5rem}.kwp-add input{flex:1;min-width:0;height:2rem;border:1px solid #e2e8f0;border-radius:10px;padding:0 .6rem;font-size:.8rem;outline:none}.kwp-add input:focus{border-color:#93c5fd}
      .kwp-add button{width:2rem;height:2rem;border-radius:10px;display:grid;place-items:center;background:#2563eb;color:#fff}
      .kwp-tabs{display:flex;gap:.2rem;padding:.2rem;background:#f1f5f9;border-radius:10px;margin-bottom:.5rem}
      .kwp-tabs button{flex:1;display:flex;align-items:center;justify-content:center;gap:.3rem;font-size:.74rem;font-weight:600;color:#64748b;padding:.3rem;border-radius:8px}
      .kwp-tabs button.on{background:#fff;color:#1d4ed8;box-shadow:0 1px 3px rgb(15 23 42/.08)}.kwp-tabs i{font-style:normal;font-size:.65rem;opacity:.7}
      .kwp-list{display:flex;flex-wrap:wrap;gap:.3rem}.kwp-empty{font-size:.72rem;color:#94a3b8}
      .kwp-zero,.kwp-more{margin-top:.5rem}.kwp-zero summary,.kwp-more summary{cursor:pointer;font-size:.72rem;color:#64748b;display:flex;align-items:center;gap:.25rem}
      .kwp-zero .kwp-list{margin-top:.4rem}
      .kwp-cfg{display:flex;flex-direction:column;gap:.4rem;margin-top:.4rem}.kwp-cfg textarea{border:1px solid #e2e8f0;border-radius:10px;padding:.4rem .6rem;font-size:.78rem}
      .kwp-cfg label{display:flex;align-items:center;justify-content:space-between;gap:.5rem;font-size:.72rem;color:#475569}.kwp-cfg input{width:4rem;height:1.8rem;border:1px solid #e2e8f0;border-radius:8px;text-align:center}
      .kwp-kb{display:block;margin-top:.6rem;font-size:.7rem;color:#2563eb}
      .dark .kwp{background:#0f172a;border-color:rgb(255 255 255/.1)}.dark .kwp-h b{color:#f1f5f9}.dark .kwp-tabs{background:#1e293b}.dark .kwp-tabs button.on{background:#0f172a;color:#93c5fd}
      .dark .kwp-add input,.dark .kwp-cfg textarea,.dark .kwp-cfg input{background:#0b1220;border-color:rgb(255 255 255/.12);color:#e2e8f0}
    .kw{display:inline-flex;align-items:center;gap:.2rem;font-size:.7rem;border-radius:9999px;padding:.15rem .5rem;border:1px solid rgb(252 211 77);background:rgb(255 251 235);color:rgb(146 64 14)}.kw.off{border-color:rgb(226 232 240);border-style:dashed;background:#f8fafc;color:rgb(148 163 184)}.kw.off::before{content:'+';font-weight:700;margin-inline-end:.15rem}.kw:not(.off):not(.mine)::before{content:'✓';font-weight:700;margin-inline-end:.1rem;font-size:.65rem}.kw.mine{border-color:rgb(147 197 253);background:rgb(239 246 255);color:rgb(30 64 175)}.kw .kw-n{margin-inline-start:.35rem;border-radius:9999px;background:rgba(255,255,255,.8);padding:0 .35rem;font-size:10px;font-weight:700}.kw.zero{opacity:.55;border-style:dashed}</style>
    <script>
    (function () { var C = <?= json_encode(['csrf' => csrf_token(), 'url' => url('tenders'), 'err' => t('حصلت مشكلة.'), 'aiBusy' => t('بنختار الكلمات…'),
        'needAi' => $mgr && function_exists('ai_connection') && ai_connection() && tnd_activities(1) && ((!$ai['keywords'] && !$ai['activities']) || ($ai['sig'] ?? '') !== md5(tg_kb_brief()))], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      function post(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) { if (window.fxToast) fxToast(j.error || C.err, 'error'); return; } location.reload(); }); }
      document.querySelectorAll('[data-kt]').forEach(function (t) { t.addEventListener('click', function () { document.querySelectorAll('[data-kt]').forEach(function (x) { x.classList.toggle('on', x === t); }); document.querySelectorAll('[data-kp]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.kp !== t.dataset.kt); }); }); });
      function quiet(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
      document.querySelectorAll('[data-kw-list]').forEach(function (l) { l.addEventListener('click', function (e) { var b = e.target.closest('[data-kw]'); if (!b) return;
        if (b.dataset.a === 'kw_del') return post({ action: b.dataset.a, w: b.dataset.kw });
        var on = b.dataset.a === 'kw_on'; b.disabled = true; quiet({ action: b.dataset.a, w: b.dataset.kw }).then(function (j) { b.disabled = false; if (!j.ok) return window.fxToast && fxToast(j.error || C.err, 'error'); b.classList.toggle('off', !on); b.dataset.a = on ? 'kw_off' : 'kw_on'; keepOpen(); location.reload(); }); }); });
      // بعد أي تعديل: الصفحة تتحدث فورًا (القائمة والعدادات) واللوحة ترجع مفتوحة على نفس التبويب
      var pop = document.getElementById('tnd-cfg'), trig = [].filter.call(document.querySelectorAll('button[popovertarget="tnd-cfg"]:not(.kwp-x)'), function (x) { return x.offsetParent; })[0];
      document.addEventListener('click', function (e) { var t = e.target.closest('button[popovertarget="tnd-cfg"]:not(.kwp-x)'); if (t) trig = t; }, true);
      function keepOpen() { try { var on = document.querySelector('[data-kt].on'); sessionStorage.setItem('kwOpen', JSON.stringify({ t: on ? on.dataset.kt : '', y: window.scrollY })); } catch (e) {} }
      function place() { if (!pop || !trig) return; var r = trig.getBoundingClientRect(), w = pop.offsetWidth, rtl = document.documentElement.dir === 'rtl';
        var x = rtl ? r.left : r.right - w; x = Math.max(12, Math.min(x, innerWidth - w - 12)); pop.style.top = (r.bottom + 8) + 'px'; pop.style.left = x + 'px'; pop.style.maxHeight = (innerHeight - r.bottom - 24) + 'px'; }
      if (pop) { pop.addEventListener('toggle', function (e) { if (e.newState === 'open') place(); }); addEventListener('resize', function () { if (pop.matches(':popover-open')) place(); }); addEventListener('scroll', function () { if (pop.matches(':popover-open')) place(); }, { passive: true }); }
      try { var ko = JSON.parse(sessionStorage.getItem('kwOpen') || 'null'); if (ko && pop) { sessionStorage.removeItem('kwOpen'); window.scrollTo(0, ko.y || 0); pop.showPopover(); if (ko.t) { var tb = document.querySelector('[data-kt="' + ko.t + '"]'); if (tb) tb.click(); } } } catch (e) {}
      // الإضافة والحذف كمان يرجعوا اللوحة مفتوحة
      var _post = post; post = function (d) { keepOpen(); return _post(d); };
      var ai = document.getElementById('kw-ai'); if (ai) ai.addEventListener('click', function () { ai.disabled = true; ai.querySelector('span').textContent = C.aiBusy; post({ action: 'kw_ai' }); });
      if (C.needAi && !sessionStorage.getItem('tnd_kwai')) { sessionStorage.setItem('tnd_kwai', '1'); var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'kw_ai'); fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.ok) location.reload(); }); }
      var fa = document.getElementById('kw-add'); if (fa) fa.addEventListener('submit', function (e) { e.preventDefault(); var w = fa.w.value.trim(); if (w) post({ action: 'kw_add', w: w }); });
      var fc = document.getElementById('kw-cfg'); if (fc) fc.addEventListener('submit', function (e) { e.preventDefault(); post({ action: 'cfg', not: fc.not.value, min_days: fc.min_days.value }); });
    })();
    </script>
    <?php endif; ?>

    <?php if (is_ws_owner()): ?>
    <div id="tnd-src-dlg" popover class="tnd-srcp">
      <div class="tnd-srcp-h"><span class="tnd-srcp-ic"><?= ui_icon('globe', 'w-5 h-5') ?></span>
        <div class="min-w-0"><b><?= e(t('اسحب من أي دولة')) ?></b><small><?= e(t('اختر المصدر — السحب مباشر ومجاني بنفس الطريقة لكل الدول.')) ?></small></div>
        <button type="button" class="tnd-srcp-x" popovertarget="tnd-src-dlg" popovertargetaction="hide" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div>
      <div class="tnd-srcp-b">
        <?php foreach (tnd_sources_on() as $key => $src): ?>
        <button type="button" class="tnd-src js-tnd-src" data-src="<?= e($key) ?>">
          <span class="tnd-src-co"><?= e($src['country']) ?></span>
          <span class="flex-1 text-start"><b class="block text-sm text-ink-900"><?= e($src['name']) ?></b><small class="block text-xs text-ink-500"><?= e(tnd_country_name($src['country'])) ?></small></span>
          <?= ui_icon('refresh', 'w-4 h-4 text-ink-400') ?>
        </button>
        <?php endforeach; ?>
      </div>
    </div>
    <style>
      .tnd-srcp{position:fixed;inset:0;margin:auto;width:min(420px,94vw);max-height:80vh;overflow:auto;border:1px solid #e2e8f0;border-radius:18px;background:#fff;padding:1rem;box-shadow:0 30px 60px -20px rgb(15 23 42/.4)}
      .tnd-srcp::backdrop{background:rgb(15 23 42/.45)}
      .tnd-srcp-h{display:flex;align-items:center;gap:.6rem;margin-bottom:.85rem}
      .tnd-srcp-ic{display:grid;place-items:center;width:2.5rem;height:2.5rem;border-radius:12px;background:#eff6ff;color:#1d4ed8;flex:none}
      .tnd-srcp-h b{display:block;font-size:1.02rem;color:#0f172a;line-height:1.3}.tnd-srcp-h small{display:block;font-size:.76rem;color:#64748b;line-height:1.35}
      .tnd-srcp-x{margin-inline-start:auto;flex:none;width:1.9rem;height:1.9rem;border-radius:9px;display:grid;place-items:center;color:#64748b}.tnd-srcp-x:hover{background:#f1f5f9}
      .tnd-srcp-b{display:grid;gap:.5rem}
      .tnd-src{display:flex;align-items:center;gap:.75rem;width:100%;padding:.7rem .85rem;border:1px solid #e2e8f0;border-radius:13px;background:#fff;text-align:start;transition:.15s}
      .tnd-src:hover{border-color:#93c5fd;background:#f8fafc}.tnd-src[disabled]{opacity:.55;pointer-events:none}
      .tnd-src-co{display:grid;place-items:center;width:2.2rem;height:2.2rem;border-radius:9px;background:#eff6ff;color:#1d4ed8;font-weight:800;font-size:.72rem;letter-spacing:.02em;flex:none}
      .dark .tnd-srcp{background:#0f172a;border-color:rgb(255 255 255/.1)}.dark .tnd-srcp-h b{color:#f1f5f9}
      .dark .tnd-src{background:#0b1220;border-color:rgb(255 255 255/.1)}.dark .tnd-src:hover{background:#1e293b}.dark .tnd-src-co,.dark .tnd-srcp-ic{background:rgb(37 99 235/.15);color:#93c5fd}
    </style>
    <?php endif; ?>

    <?php $cols = ''; $L = ['fav' => t('محفوظة'), 'applied' => t('قدّمت'), 'hidden' => t('مخفية')]; ?>
    <div id="tnd" data-mk data-view="<?= e($view) ?>">

      <!-- شريط علوي: سويتش العرض + أدوات عامة -->
      <div class="tnd-head">
        <div class="tnd-seg" role="tablist">
          <button type="button" class="tnd-seg-b<?= $view === 'active' ? ' on' : '' ?>" data-view-btn="active">
            <?= ui_icon('file', 'w-4 h-4') ?><span><?= e(t('منافسات نشطة')) ?></span><i data-seg-n="active"><?= number_format($counts['all']) ?></i>
          </button>
          <button type="button" class="tnd-seg-b<?= $view === 'awarded' ? ' on' : '' ?>" data-view-btn="awarded">
            <?= ui_icon('check', 'w-4 h-4') ?><span><?= e(t('المرساة')) ?></span><i data-seg-n="awarded"><?= number_format(count($aw_rows)) ?></i>
          </button>
        </div>
        <div class="tnd-head-sp"></div>
        <?php if ($mgr): ?><button type="button" popovertarget="tnd-cfg" class="tnd-hbtn" data-only="active"><?= ui_icon('sliders', 'w-4 h-4') ?><span><?= e(t('كلمات البحث')) ?></span><?= $cfg['words'] ? '<em>' . count($cfg['words']) . '</em>' : '' ?></button><?php endif; ?>
        <?php if (is_ws_owner()): ?><button type="button" popovertarget="tnd-src-dlg" class="tnd-hbtn tnd-hbtn-pri js-tnd-pull" data-only="active"><?= ui_icon('refresh', 'w-4 h-4') ?><span><?= e(t('اسحب الآن')) ?></span></button><?php endif; ?>
      </div>

      <!-- التنبيهات -->
      <?php if ($view === 'active' || true): ?>
      <div class="tnd-notes" data-only="active">
        <?php if (!$h['active']): ?>
          <div class="tnd-note"><?= ui_icon('refresh', 'w-5 h-5') ?><span class="flex-1"><?= e(t('المنافسات بتتسحب من منصة اعتماد تلقائيًا كل يوم — مجانًا، من غير أي ربط. لسه مفيش بيانات محمّلة؛ هتظهر خلال ساعات أو اسحبها دلوقتي.')) ?></span>
            <?php if (is_ws_owner()): ?><button type="button" popovertarget="tnd-src-dlg" class="btn-primary !py-1.5 !text-xs js-tnd-pull"><span><?= e(t('اسحب الآن')) ?></span></button><?php else: ?><span class="text-xs text-ink-400"><?= e(t('اطلب من صاحب الشركة يسحبها.')) ?></span><?php endif; ?></div>
        <?php endif; ?>
        <?php if (!$cfg['words']): ?>
          <div class="tnd-note"><?= ui_icon('id', 'w-5 h-5') ?><span class="flex-1"><?= e(t('معرفة الشركة مفيهاش مجال ولا خدمات لسه، فمش عارفين ندوّر على إيه. كمّل "عن الشركة" و"الخدمات".')) ?></span>
            <a href="<?= e(url('knowledge')) ?>" class="btn-primary !py-1.5 !text-xs"><?= e(t('معرفة الشركة')) ?></a></div>
        <?php endif; ?>
        <?php if ($h['stale'] && $h['age'] !== null): ?><div class="tnd-note tnd-note-warn"><?= ui_icon('timer', 'w-5 h-5') ?><span class="flex-1"><?= e(t('البيانات متأخرة: آخر تحديث %s.', $ago($h['age']))) ?></span></div><?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- التخطيط: شريط جانبي + المحتوى -->
      <div class="tnd-shell">
        <!-- ======= الشريط الجانبي ======= -->
        <aside class="tnd-side">
          <!-- فلاتر العرض النشط -->
          <div data-side="active"<?= $view === 'active' ? '' : ' hidden' ?>>
            <div class="tnd-side-grp">
              <div class="tnd-side-t"><?= e(t('الحالة')) ?></div>
              <div class="tnd-status">
                <?php foreach ([['match', 'match=1', t('تناسبك'), $counts['match'], 'spark'], ['soon', 'soon=1', t('تنتهي خلال 3 أيام'), $counts['soon'], 'timer'],
                    ['fav', 'mark=fav', t('المحفوظة'), $counts['fav'], 'star'], ['applied', 'mark=applied', t('قدّمت عليها'), $counts['applied'], 'check'],
                    ['all', 'act=1', t('كل النشطة'), $counts['all'], 'file']] as $i => [$k, $test, $l, $n, $ic]): ?>
                  <button type="button" class="tnd-st tnd-st-<?= $k ?><?= $i === 0 ? ' mk-on' : '' ?>" data-mk-stat="<?= $k ?>" data-mk-test="<?= e($test) ?>">
                    <span class="tnd-st-ic"><?= ui_icon($ic, 'w-4 h-4') ?></span><span class="tnd-st-l"><?= e($l) ?></span><b class="tnd-st-n" data-cnt="<?= $k ?>"><?= number_format($n) ?></b>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>
            <?php if (count($facets['co']) > 1 || $facets['rg'] || $facets['act'] || $facets['agc'] || $facets['typ']): ?>
            <div class="tnd-side-grp">
              <div class="tnd-side-t"><?= e(t('تصفية')) ?><button type="button" class="tnd-fac-clear hidden" data-f-clear><?= ui_icon('x', 'w-3.5 h-3.5') ?><?= e(t('مسح')) ?></button></div>
              <div class="tnd-facets">
                <?php $fsel = function (string $id, string $all, array $opts, string $icon) {
                    if (!$opts) return;
                    echo '<label class="tnd-fac"><span class="tnd-fac-ic">' . ui_icon($icon, 'w-4 h-4') . '</span><select data-f="' . e($id) . '"><option value="">' . e($all) . '</option>';
                    foreach ($opts as $v => $n) echo '<option value="' . e((string)$v) . '">' . e(mb_strimwidth((string)$v, 0, 40, '…')) . ' (' . number_format($n) . ')</option>';
                    echo '</select></label>';
                };
                if (count($facets['co']) > 1) {
                    echo '<label class="tnd-fac"><span class="tnd-fac-ic">' . ui_icon('globe', 'w-4 h-4') . '</span><select data-f="co"><option value="">' . e(t('كل الدول')) . '</option>';
                    foreach ($facets['co'] as $code => $n) echo '<option value="' . e((string)$code) . '">' . e(tnd_country_name((string)$code)) . ' (' . number_format($n) . ')</option>';
                    echo '</select></label>';
                }
                $fsel('rg', t('كل المناطق'), $facets['rg'], 'pin');
                $fsel('act', t('كل النشاطات'), $facets['act'], 'spark');
                $fsel('typ', t('كل الأنواع'), $facets['typ'], 'file');
                $fsel('agc', t('كل الجهات'), array_slice($facets['agc'], 0, 60, true), 'id'); ?>
                <label class="tnd-fac"><span class="tnd-fac-ic"><?= ui_icon('timer', 'w-4 h-4') ?></span><select data-f="dl">
                  <option value=""><?= e(t('أي موعد')) ?></option><option value="3"><?= e(t('تنتهي خلال 3 أيام')) ?></option>
                  <option value="7"><?= e(t('خلال أسبوع')) ?></option><option value="30"><?= e(t('خلال شهر')) ?></option><option value="ended"><?= e(t('منتهية')) ?></option>
                </select></label>
              </div>
            </div>
            <?php endif; ?>
          </div>
          <!-- فلاتر العرض المرسى -->
          <div data-side="awarded"<?= $view === 'awarded' ? '' : ' hidden' ?>>
            <div class="tnd-side-grp">
              <div class="tnd-side-t"><?= e(t('ملخص الترسيات')) ?></div>
              <div class="tnd-aw-stats">
                <div class="tnd-aw-stat"><span><?= e(t('ترسيات')) ?></span><b><?= number_format(count($aw_rows)) ?></b></div>
                <div class="tnd-aw-stat"><span><?= e(t('إجمالي القيم')) ?></span><b dir="ltr"><?= e(number_format($aw_tot)) ?> <small>SAR</small></b></div>
                <div class="tnd-aw-stat"><span><?= e(t('شركات فايزة')) ?></span><b><?= number_format(count($aw_winners)) ?></b></div>
                <?php if ($aw_winners): ?><div class="tnd-aw-stat"><span><?= e(t('الأكثر فوزًا')) ?></span><b class="truncate" title="<?= e((string)array_key_first($aw_winners)) ?>"><?= e(mb_strimwidth((string)array_key_first($aw_winners), 0, 22, '…')) ?></b></div><?php endif; ?>
              </div>
            </div>
            <?php if ($mgr): ?>
            <div class="tnd-side-grp">
              <div class="tnd-side-t"><?= e(t('افحص ترسيات جديدة')) ?></div>
              <form id="aw-f" class="tnd-aw-form">
                <label class="block"><span class="tnd-lbl"><?= e(t('كلمات المجال')) ?></span><input name="words" class="tnd-in" dir="auto" value="<?= e(implode('، ', array_slice(function_exists('taw_words') ? taw_words() : [], 0, 6))) ?>"></label>
                <label class="block"><span class="tnd-lbl"><?= e(t('أقصى عدد للفحص')) ?></span><select name="max" class="tnd-in"><?php foreach ([20, 40, 80] as $m): ?><option value="<?= $m ?>"><?= $m ?></option><?php endforeach; ?></select></label>
                <button class="btn-primary !py-2 w-full !text-sm"><?= e(t('افحص مجانًا')) ?></button>
                <p class="text-[11px] text-ink-500 leading-relaxed"><?= e(t('الفحص المجاني يمرّ على المنافسات المقفولة في مجالك ويجلب نتائج الترسية. قد يستغرق دقيقة.')) ?><?php if ($aw_apify): ?> · <a class="link" href="#" id="aw-apify" data-actor="<?= e(function_exists('taw_actor') ? taw_actor() : '') ?>"><?= e(t('جلب تاريخي عبر Apify (مدفوع)')) ?></a><?php endif; ?></p>
              </form>
            </div>
            <?php endif; ?>
          </div>
        </aside>

        <!-- ======= المحتوى ======= -->
        <div class="tnd-main">
          <!-- شريط أدوات المحتوى -->
          <div class="tnd-tools">
            <label class="tnd-search" data-only="active"><?= ui_icon('search') ?><input type="search" data-mk-q placeholder="<?= e(t('اسم المنافسة، الجهة، النشاط، الرقم المرجعي…')) ?>"><kbd>/</kbd></label>
            <form method="get" class="tnd-search" data-only="awarded" action="<?= e(url('tenders')) ?>"><input type="hidden" name="p" value="tenders"><input type="hidden" name="view" value="awarded"><?= ui_icon('search') ?><input type="search" name="aq" value="<?= e($aw_q) ?>" placeholder="<?= e(t('ابحث باسم المنافسة أو الشركة الفايزة أو الجهة…')) ?>"></form>
            <span class="tnd-shown" data-only="active"><span data-mk-shown></span></span>
            <span class="tnd-sort" data-only="active">
              <span class="tnd-sort-l"><?= e(t('ترتيب')) ?></span>
              <button type="button" class="tnd-sort-b" data-mk-sort="dl" data-dir="asc"><?= e(t('الموعد')) ?></button>
              <button type="button" class="tnd-sort-b" data-mk-sort="name"><?= e(t('الاسم')) ?></button>
              <button type="button" class="tnd-sort-b" data-mk-sort="bk"><?= e(t('الكراسة')) ?></button>
            </span>
          </div>

          <!-- ======= العرض النشط: كروت ======= -->
          <div data-view-pane="active"<?= $view === 'active' ? '' : ' hidden' ?>>
            <div class="tnd-cards" data-mk-body>
              <?php foreach ($rows as $t): $left = $t['deadline'] ? (strtotime($t['deadline']) - time()) : null; $d = $left !== null ? (int)floor($left / 86400) : null; $act = $left === null || $left > 0;
                  $isNew = strtotime($t['first_seen']) > time() - 86400; $dlTxt = $t['deadline'] ? fmt_date($t['deadline'], fmt_date($t['deadline'], 'H:i') === '00:00' ? 'd/m' : 'd/m h:i A') : '';
                  $bk = $t['booklet'] === null ? '' : ((float)$t['booklet'] > 0 ? number_format((float)$t['booklet']) . ' ' . t('ريال') : t('مجانًا'));
                  $co = strtoupper(trim((string)($t['country'] ?? 'SA'))) ?: 'SA';
                  $j = ['id' => (int)$t['id'], 'name' => $t['name'], 'agency' => (string)$t['agency'], 'branch' => (string)$t['branch'], 'region' => trim((string)($t['region'] ?? '')), 'activity' => trim((string)$t['activity']), 'type' => (string)$t['type'], 'ref' => (string)$t['ref'],
                    'booklet' => $bk, 'deadline' => $dlTxt, 'inquiry' => $t['inquiry_at'] ? fmt_date($t['inquiry_at'], 'd/m/Y') : '', 'published' => $t['published_at'] ? fmt_date($t['published_at'], 'd/m/Y') : '',
                    'url' => tnd_url($t), 'hits' => array_values($t['hits']), 'lead' => !empty($t['lead_id']) ? url('prospects', ['lead' => (int)$t['lead_id']]) : '', 'days' => $d]; ?>
                <article class="t-card" data-mk-row data-id="<?= (int)$t['id'] ?>" data-match="<?= $t['hits'] && $t['mark'] !== 'hidden' && $act ? 1 : 0 ?>" data-soon="<?= $t['hits'] && $t['mark'] !== 'hidden' && $act && $left !== null && $left < 3 * 86400 ? 1 : 0 ?>"
                  data-act="<?= $act && $t['mark'] !== 'hidden' ? 1 : 0 ?>" data-mark="<?= e((string)$t['mark']) ?>" data-q="<?= e(mb_strtolower($t['name'] . ' ' . $t['agency'] . ' ' . $t['branch'] . ' ' . $t['activity'] . ' ' . $t['ref'])) ?>"
                  data-s-name="<?= e(mb_strtolower($t['name'])) ?>" data-s-act="<?= e(mb_strtolower((string)$t['activity'])) ?>" data-s-dl="<?= $left === null ? 99999999 : (int)$left ?>" data-s-bk="<?= (float)$t['booklet'] ?>" data-s-type="<?= e((string)$t['type']) ?>"
                  data-f-co="<?= e($co) ?>" data-f-rg="<?= e(trim((string)($t['region'] ?? ''))) ?>" data-f-act="<?= e(trim((string)$t['activity'])) ?>" data-f-agc="<?= e(trim((string)$t['agency'])) ?>" data-f-typ="<?= e(trim((string)$t['type'])) ?>" data-days="<?= $d === null ? '' : (int)$d ?>"
                  data-j="<?= e(json_encode($j, JSON_UNESCAPED_UNICODE)) ?>">
                  <label class="t-card-sel" data-mk-stop><input type="checkbox" data-mk-check aria-label="<?= e(t('تحديد')) ?>"></label>
                  <div class="t-card-top">
                    <span class="t-dl <?= $d === null ? 'is-none' : (!$act ? 'is-ended' : ($d < 3 ? 'is-red' : ($d < 7 ? 'is-amber' : 'is-green'))) ?>">
                      <b><?= $d === null ? '—' : (!$act ? e(t('انتهت')) : ($d === 0 ? e(t('النهارده')) : e(t('%s يوم', $d)))) ?></b>
                      <?php if ($dlTxt): ?><small dir="ltr"><?= e($dlTxt) ?></small><?php endif; ?>
                    </span>
                    <span class="t-co" title="<?= e(tnd_country_name($co)) ?>"><?= e($co) ?></span>
                  </div>
                  <h3 class="t-name" dir="auto">
                    <?php if ($isNew): ?><span class="t-tag t-tag-new"><?= e(t('جديدة')) ?></span><?php endif; ?>
                    <span class="t-tag t-tag-mark <?= in_array($t['mark'], ['fav', 'applied'], true) ? '' : 'hidden' ?>" data-mark-pill><?= e($L[$t['mark']] ?? '') ?></span>
                    <?= $mark($t['name'], $t['hits']) ?>
                  </h3>
                  <div class="t-agency"><?= ui_icon('id', 'w-3.5 h-3.5') ?><span class="truncate"><?= e($t['agency'] ?: '-') ?><?= $t['branch'] && $t['branch'] !== $t['agency'] ? ' · ' . e($t['branch']) : '' ?></span></div>
                  <div class="t-meta">
                    <?php if (trim((string)$t['activity'])): ?><span class="t-chip"><?= ui_icon('spark', 'w-3 h-3') ?><?= e(mb_strimwidth(trim((string)$t['activity']), 0, 34, '…')) ?></span><?php endif; ?>
                    <?php if ($t['type']): ?><span class="t-chip"><?= ui_icon('file', 'w-3 h-3') ?><?= e(mb_strimwidth((string)$t['type'], 0, 24, '…')) ?></span><?php endif; ?>
                    <?php if ($bk !== ''): ?><span class="t-chip"><?= ui_icon('file', 'w-3 h-3') ?><?= e(t('الكراسة')) ?>: <?= e($bk) ?></span><?php endif; ?>
                  </div>
                  <div class="t-card-acts">
                    <button type="button" class="t-act<?= $t['mark'] === 'fav' ? ' on' : '' ?>" data-a="fav" title="<?= e(t('احفظ')) ?>" data-mk-stop><?= ui_icon('star', 'w-4 h-4') ?></button>
                    <button type="button" class="t-act<?= $t['mark'] === 'applied' ? ' on' : '' ?>" data-a="applied" title="<?= e(t('قدّمت عليها')) ?>" data-mk-stop><?= ui_icon('check', 'w-4 h-4') ?></button>
                    <?php if (module_enabled('crm') && can('crm.view')): ?><button type="button" class="t-act" data-a="deal" title="<?= e(t('حوّلها لصفقة في العملاء')) ?>" data-mk-stop><?= ui_icon('user_plus', 'w-4 h-4') ?></button><?php endif; ?>
                    <button type="button" class="t-act" data-a="hidden" title="<?= e(t('مش مناسبة')) ?>" data-mk-stop><?= ui_icon('x', 'w-4 h-4') ?></button>
                    <span class="flex-1"></span>
                    <a class="t-open" href="<?= e(tnd_url($t)) ?>" target="_blank" rel="noopener" title="<?= e(t('افتحها في المصدر')) ?>" data-mk-stop><?= e(t('المصدر')) ?> <?= ui_icon('link', 'w-3.5 h-3.5') ?></a>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
            <p data-mk-empty class="hidden tnd-empty"><?= ui_icon('search', 'w-8 h-8') ?><span><?= e($cfg['words'] ? t('مفيش منافسات هنا. جرّب حالة تانية أو كلمات بحث أكتر.') : t('مفيش حاجة هنا.')) ?></span></p>

            <div class="mk-bar" data-mk-bar>
              <span class="text-sm"><b data-mk-nsel>0</b> <?= e(t('محدد')) ?></span>
              <button type="button" data-bulk="fav"><?= ui_icon('star', 'w-4 h-4 inline') ?> <?= e(t('احفظ')) ?></button>
              <button type="button" data-bulk="applied"><?= ui_icon('check', 'w-4 h-4 inline') ?> <?= e(t('قدّمت عليها')) ?></button>
              <button type="button" data-bulk="hidden"><?= ui_icon('x', 'w-4 h-4 inline') ?> <?= e(t('مش مناسبة')) ?></button>
              <button type="button" data-mk-clear class="!px-2" title="<?= e(t('إلغاء التحديد')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
            </div>
          </div>

          <!-- ======= العرض المرسى ======= -->
          <div data-view-pane="awarded"<?= $view === 'awarded' ? '' : ' hidden' ?>>
            <div class="tnd-aw-intro"><?= ui_icon('bulb', 'w-5 h-5') ?><span><?= e(t('مين كسب منافسات اعتماد في مجالك وبكام، ومين اتقدم معاه. كل شركة فايزة عندها مشروع شغال ومحتاجة موردين: هات بيانات التواصل، وطابق خدماتك، واعمل عرض سعر. الترسيات بتتجمّع مجانًا من اعتماد وبتتراكم مع الوقت.')) ?></span></div>
            <div id="aw-status" class="<?= $aw_runs ? '' : 'hidden' ?> tnd-aw-run"><span class="tnd-spin"></span><span><?= e(t('جارٍ البحث في ترسيات اعتماد… تظهر النتائج هنا تلقائيًا (قد يستغرق بضع دقائق).')) ?></span></div>
            <?php if ($aw_err !== ''): ?><div class="tnd-note tnd-note-err"><?= e($aw_err) ?></div><?php endif; ?>
            <?php if (!$aw_rows): ?><p class="tnd-empty"><?= ui_icon('check', 'w-8 h-8') ?><span><?= e($aw_q !== '' ? t('مفيش ترسيات بالبحث ده.') : t('لا توجد ترسيات بعد. ابدأ فحصًا بكلمات مجالك من الجنب.')) ?></span></p><?php endif; ?>
            <div id="aw-list" class="tnd-aw-list">
              <?php foreach ($aw_rows as $r): ?>
                <div class="aw-row t-card" data-id="<?= (int)$r['id'] ?>" data-url="<?= e((string)($r['url'] ?? '')) ?>">
                  <button type="button" class="aw-open">
                    <span class="min-w-0 flex-1 text-start">
                      <span class="t-name block" dir="auto"><?= e($r['tender_name']) ?></span>
                      <span class="t-agency"><?= ui_icon('id', 'w-3.5 h-3.5') ?><span class="truncate"><?= e(implode(' · ', array_filter([$r['agency'], $r['ttype'], $r['published_at'] ? substr((string)$r['published_at'], 0, 10) : '']))) ?></span></span>
                    </span>
                    <span class="aw-win"><small><?= e(t('الفائز')) ?></small><b><?= e(mb_strimwidth((string)$r['winner'], 0, 26, '…')) ?></b><?php if ($r['lead_id']): ?><span class="t-tag t-tag-mark"><?= e(t('عميل')) ?></span><?php endif; ?></span>
                    <span class="aw-val" dir="ltr"><small><?= e(t('القيمة')) ?></small><b><?= e(number_format((float)$r['award_sar'])) ?></b> <em>SAR</em></span>
                    <span class="aw-bid"><?= e(t('%s متقدم', (int)$r['bidder_count'])) ?></span>
                    <?= ui_icon('chevron', 'w-4 h-4 aw-chev') ?>
                  </button>
                  <div class="aw-d hidden"></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

    <style>
      /* ===== صفحة المنافسات: شريط جانبي + كروت ===== */
      #tnd{--tline:#e9eef5;--tbg:#fff;--tmut:#64748b;--tink:#0f172a}
      .dark #tnd{--tline:rgb(255 255 255/.09);--tbg:#0f172a;--tmut:#94a3b8;--tink:#f1f5f9}
      .tnd-head{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;margin-bottom:1rem}
      .tnd-seg{display:inline-flex;gap:.2rem;padding:.25rem;background:#eef2f7;border-radius:13px}
      .dark .tnd-seg{background:#1e293b}
      .tnd-seg-b{display:inline-flex;align-items:center;gap:.4rem;padding:.5rem .9rem;border-radius:10px;font-size:.86rem;font-weight:700;color:var(--tmut);transition:.15s}
      .tnd-seg-b.on{background:var(--tbg);color:#1d4ed8;box-shadow:0 2px 6px rgb(15 23 42/.08)}
      .dark .tnd-seg-b.on{color:#93c5fd}
      .tnd-seg-b i{font-style:normal;font-size:.68rem;font-weight:800;background:rgb(37 99 235/.12);color:#1d4ed8;border-radius:99px;padding:.05rem .4rem;min-width:1.3rem;text-align:center}
      .dark .tnd-seg-b i{background:rgb(147 197 253/.16);color:#bfdbfe}
      .tnd-head-sp{flex:1}
      .tnd-hbtn{display:inline-flex;align-items:center;gap:.35rem;height:2.4rem;padding:0 .85rem;border:1px solid var(--tline);border-radius:11px;background:var(--tbg);font-size:.82rem;font-weight:600;color:#334155}
      .dark .tnd-hbtn{color:#e2e8f0}
      .tnd-hbtn:hover{border-color:#93c5fd}
      .tnd-hbtn em{font-style:normal;font-size:.66rem;font-weight:800;background:#2563eb;color:#fff;border-radius:99px;padding:0 .4rem}
      .tnd-hbtn-pri{background:#2563eb;border-color:#2563eb;color:#fff}.tnd-hbtn-pri:hover{background:#1d4ed8;border-color:#1d4ed8}
      .dark .tnd-hbtn-pri{color:#fff}
      .tnd-notes{display:flex;flex-direction:column;gap:.6rem;margin-bottom:1rem}.tnd-notes:empty{display:none}
      .tnd-note{display:flex;align-items:center;gap:.65rem;padding:.8rem 1rem;border:1px solid var(--tline);border-radius:14px;background:var(--tbg);font-size:.84rem;color:#475569}
      .dark .tnd-note{color:#cbd5e1}
      .tnd-note svg{color:#94a3b8;flex:none}
      .tnd-note-warn{border-color:#fde68a;background:#fffbeb;color:#92400e}.dark .tnd-note-warn{background:rgb(120 53 15/.2);border-color:rgb(180 83 9/.4);color:#fcd34d}
      .tnd-note-err{border-color:#fecaca;background:#fef2f2;color:#b91c1c;padding:.8rem 1rem;border-radius:14px}.dark .tnd-note-err{background:rgb(127 29 29/.2);color:#fca5a5}

      .tnd-shell{display:grid;grid-template-columns:260px minmax(0,1fr);gap:1.1rem;align-items:start}
      @media(max-width:860px){.tnd-shell{grid-template-columns:1fr}}
      .tnd-side{position:sticky;top:.5rem;display:flex;flex-direction:column;gap:1rem}
      @media(max-width:860px){.tnd-side{position:static}}
      .tnd-side-grp{border:1px solid var(--tline);border-radius:16px;background:var(--tbg);padding:.85rem}
      .tnd-side-t{display:flex;align-items:center;justify-content:space-between;font-size:.72rem;font-weight:800;letter-spacing:.02em;color:var(--tmut);text-transform:uppercase;margin-bottom:.6rem}
      .tnd-status{display:flex;flex-direction:column;gap:.25rem}
      .tnd-st{display:flex;align-items:center;gap:.55rem;padding:.5rem .6rem;border-radius:11px;font-size:.84rem;font-weight:600;color:#475569;transition:.12s}
      .dark .tnd-st{color:#cbd5e1}
      .tnd-st:hover{background:#f1f5f9}.dark .tnd-st:hover{background:#1e293b}
      .tnd-st-ic{display:grid;place-items:center;width:1.75rem;height:1.75rem;border-radius:8px;background:#f1f5f9;color:#64748b;flex:none}
      .dark .tnd-st-ic{background:#1e293b;color:#94a3b8}
      .tnd-st-l{flex:1;text-align:start}
      .tnd-st-n{font-size:.78rem;font-weight:800;color:var(--tink);font-variant-numeric:tabular-nums}
      .tnd-st.mk-on{background:#eff6ff}.tnd-st.mk-on .tnd-st-l,.tnd-st.mk-on .tnd-st-n{color:#1d4ed8}
      .dark .tnd-st.mk-on{background:rgb(37 99 235/.16)}.dark .tnd-st.mk-on .tnd-st-l,.dark .tnd-st.mk-on .tnd-st-n{color:#93c5fd}
      .tnd-st.mk-on .tnd-st-ic{background:#dbeafe;color:#1d4ed8}.dark .tnd-st.mk-on .tnd-st-ic{background:rgb(37 99 235/.3);color:#bfdbfe}
      .tnd-st-match.mk-on .tnd-st-ic{background:#ede9fe;color:#6d28d9}
      .tnd-st-soon.mk-on .tnd-st-ic{background:#fee2e2;color:#b91c1c}
      .tnd-st-fav.mk-on .tnd-st-ic{background:#fef3c7;color:#b45309}
      .tnd-st-applied.mk-on .tnd-st-ic{background:#ecfccb;color:#4d7c0f}
      .tnd-facets{display:flex;flex-direction:column;gap:.5rem}
      .tnd-fac{position:relative;display:flex;align-items:center}
      .tnd-fac-ic{position:absolute;inset-inline-start:.6rem;color:#94a3b8;pointer-events:none;display:inline-flex}
      .tnd-fac select{appearance:none;-webkit-appearance:none;width:100%;height:2.4rem;border:1px solid var(--tline);background:var(--tbg);border-radius:11px;padding:0 2rem 0 2.1rem;font-size:.8rem;font-weight:600;color:#334155;cursor:pointer;outline:none;background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><polyline points='6 9 12 15 18 9'/></svg>");background-repeat:no-repeat;background-position:left .6rem center}
      html[dir=rtl] .tnd-fac select{background-position:left .6rem center;padding:0 2.1rem 0 2rem}
      .dark .tnd-fac select{color:#e2e8f0}
      .tnd-fac select:focus{border-color:#93c5fd;box-shadow:0 0 0 3px rgb(147 197 253/.25)}
      .tnd-fac select[data-on]{border-color:#2563eb;color:#1d4ed8;background-color:#eff6ff}
      .dark .tnd-fac select[data-on]{background-color:rgb(37 99 235/.15);border-color:#3b82f6;color:#93c5fd}
      .tnd-fac-clear{display:inline-flex;align-items:center;gap:.2rem;font-size:.72rem;font-weight:700;color:#be123c}
      .tnd-fac-clear:hover{color:#9f1239}

      .tnd-main{min-width:0}
      .tnd-tools{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;margin-bottom:.9rem}
      .tnd-search{flex:1;min-width:200px;display:flex;align-items:center;gap:.5rem;height:2.6rem;padding:0 .8rem;border:1px solid var(--tline);border-radius:13px;background:var(--tbg)}
      .tnd-search svg{color:#94a3b8;flex:none;width:1.1rem;height:1.1rem}
      .tnd-search input{flex:1;min-width:0;border:0;background:transparent;outline:none;font-size:.88rem;color:var(--tink)}
      .tnd-search kbd{font-size:.68rem;color:#94a3b8;border:1px solid var(--tline);border-radius:6px;padding:0 .35rem;font-family:inherit}
      .tnd-shown{font-size:.78rem;color:var(--tmut);font-variant-numeric:tabular-nums;white-space:nowrap}
      .tnd-sort{display:inline-flex;align-items:center;gap:.3rem}
      .tnd-sort-l{font-size:.74rem;color:var(--tmut)}
      .tnd-sort-b{font-size:.76rem;font-weight:600;color:#475569;padding:.35rem .6rem;border:1px solid var(--tline);border-radius:9px;background:var(--tbg)}
      .dark .tnd-sort-b{color:#cbd5e1}
      .tnd-sort-b:hover{border-color:#93c5fd}
      .tnd-sort-b[data-dir=asc],.tnd-sort-b[data-dir=desc]{border-color:#2563eb;color:#1d4ed8;background:#eff6ff}
      .tnd-sort-b[data-dir=asc]::after{content:' ↑'}.tnd-sort-b[data-dir=desc]::after{content:' ↓'}
      .dark .tnd-sort-b[data-dir=asc],.dark .tnd-sort-b[data-dir=desc]{background:rgb(37 99 235/.15);color:#93c5fd}

      .tnd-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:.85rem}
      .t-card{position:relative;display:flex;flex-direction:column;gap:.55rem;border:1px solid var(--tline);border-radius:16px;background:var(--tbg);padding:.9rem;cursor:pointer;transition:.15s}
      .t-card:hover{border-color:#bfdbfe;box-shadow:0 10px 30px -14px rgb(15 23 42/.22);transform:translateY(-1px)}
      .t-card.mk-sel{border-color:#2563eb;box-shadow:0 0 0 2px rgb(37 99 235/.2)}
      .t-card.mk-focus{outline:2px solid #93c5fd;outline-offset:2px}
      .t-card-sel{position:absolute;inset-inline-end:.7rem;top:.7rem;opacity:0;transition:.12s;z-index:2}
      .t-card:hover .t-card-sel,.t-card.mk-sel .t-card-sel{opacity:1}
      .t-card-sel input{width:1.1rem;height:1.1rem;accent-color:#2563eb;cursor:pointer}
      .t-card-top{display:flex;align-items:center;gap:.5rem}
      .t-dl{display:inline-flex;flex-direction:column;line-height:1.15;padding:.3rem .6rem;border-radius:10px;font-weight:800}
      .t-dl b{font-size:.84rem}.t-dl small{font-size:.64rem;font-weight:600;opacity:.8;font-variant-numeric:tabular-nums}
      .t-dl.is-red{background:#fee2e2;color:#b91c1c}.t-dl.is-amber{background:#fef3c7;color:#b45309}.t-dl.is-green{background:#ecfccb;color:#4d7c0f}
      .t-dl.is-ended,.t-dl.is-none{background:#f1f5f9;color:#64748b}
      .dark .t-dl.is-red{background:rgb(127 29 29/.3);color:#fca5a5}.dark .t-dl.is-amber{background:rgb(120 53 15/.3);color:#fcd34d}.dark .t-dl.is-green{background:rgb(63 98 18/.3);color:#bef264}.dark .t-dl.is-ended,.dark .t-dl.is-none{background:#1e293b;color:#94a3b8}
      .t-co{margin-inline-start:auto;display:grid;place-items:center;min-width:1.9rem;height:1.5rem;padding:0 .4rem;border-radius:7px;background:#eff6ff;color:#1d4ed8;font-size:.66rem;font-weight:800;letter-spacing:.03em}
      .dark .t-co{background:rgb(37 99 235/.16);color:#93c5fd}
      .t-name{font-size:.92rem;font-weight:700;color:var(--tink);line-height:1.45;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
      .t-tag{display:inline-block;font-size:.62rem;font-weight:800;border-radius:6px;padding:.08rem .35rem;vertical-align:middle;margin-inline-end:.25rem}
      .t-tag-new{background:#2563eb;color:#fff}
      .t-tag-mark{background:#fef3c7;color:#92400e}.dark .t-tag-mark{background:rgb(120 53 15/.35);color:#fcd34d}
      .t-agency{display:flex;align-items:center;gap:.3rem;font-size:.76rem;color:var(--tmut);min-width:0}
      .t-agency svg{flex:none;color:#94a3b8}
      .t-meta{display:flex;flex-wrap:wrap;gap:.35rem}
      .t-chip{display:inline-flex;align-items:center;gap:.25rem;font-size:.7rem;font-weight:600;color:#475569;background:#f1f5f9;border-radius:7px;padding:.18rem .45rem}
      .dark .t-chip{background:#1e293b;color:#cbd5e1}
      .t-card-acts{display:flex;align-items:center;gap:.3rem;margin-top:.15rem;padding-top:.6rem;border-top:1px solid var(--tline)}
      .t-act{display:grid;place-items:center;width:2rem;height:2rem;border-radius:9px;color:#64748b;transition:.12s}
      .t-act:hover{background:#f1f5f9;color:#0f172a}.dark .t-act:hover{background:#1e293b;color:#f1f5f9}
      .t-act.on{background:#fef3c7;color:#b45309}.t-act[data-a=applied].on{background:#ecfccb;color:#4d7c0f}
      .dark .t-act.on{background:rgb(120 53 15/.35);color:#fcd34d}.dark .t-act[data-a=applied].on{background:rgb(63 98 18/.35);color:#bef264}
      .t-open{display:inline-flex;align-items:center;gap:.25rem;font-size:.74rem;font-weight:700;color:#2563eb;padding:.35rem .5rem;border-radius:8px}
      .t-open:hover{background:#eff6ff}.dark .t-open{color:#93c5fd}.dark .t-open:hover{background:rgb(37 99 235/.15)}

      .tnd-empty{display:flex;flex-direction:column;align-items:center;gap:.6rem;padding:3rem 1rem;text-align:center;font-size:.86rem;color:var(--tmut)}
      .tnd-empty svg{color:#cbd5e1}

      /* المرساة */
      .tnd-aw-stats{display:flex;flex-direction:column;gap:.5rem}
      .tnd-aw-stat{display:flex;align-items:center;justify-content:space-between;gap:.5rem;font-size:.8rem}
      .tnd-aw-stat span{color:var(--tmut)}.tnd-aw-stat b{font-weight:800;color:var(--tink);font-variant-numeric:tabular-nums}.tnd-aw-stat small{font-size:.7rem;font-weight:600;opacity:.7}
      .tnd-aw-form{display:flex;flex-direction:column;gap:.55rem}
      .tnd-lbl{display:block;font-size:.72rem;font-weight:600;color:var(--tmut);margin-bottom:.25rem}
      .tnd-in{width:100%;height:2.4rem;border:1px solid var(--tline);border-radius:11px;padding:0 .7rem;font-size:.82rem;background:var(--tbg);color:var(--tink);outline:none}
      .tnd-in:focus{border-color:#93c5fd}
      .tnd-aw-intro{display:flex;gap:.6rem;align-items:flex-start;padding:.85rem 1rem;border:1px solid #bbf7d0;background:#f0fdf4;border-radius:14px;font-size:.82rem;color:#166534;line-height:1.6;margin-bottom:.9rem}
      .dark .tnd-aw-intro{background:rgb(20 83 45/.22);border-color:rgb(22 101 52/.5);color:#86efac}
      .tnd-aw-intro svg{flex:none;color:#16a34a}
      .tnd-aw-run{display:flex;align-items:center;gap:.5rem;padding:.75rem 1rem;border:1px solid #bfdbfe;background:#eff6ff;border-radius:14px;font-size:.82rem;color:#1e40af;margin-bottom:.9rem}
      .tnd-spin{width:1rem;height:1rem;border-radius:99px;border:2px solid #2563eb;border-top-color:transparent;animation:tnd-sp .7s linear infinite;flex:none}
      @keyframes tnd-sp{to{transform:rotate(360deg)}}
      .tnd-aw-list{display:flex;flex-direction:column;gap:.6rem}
      .aw-row{padding:0;cursor:default;overflow:hidden}
      .aw-open{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem 1rem;width:100%;padding:.85rem;text-align:start;cursor:pointer}
      .aw-open:hover{background:#f8fafc}.dark .aw-open:hover{background:#1e293b}
      .aw-open .t-name{-webkit-line-clamp:1;font-size:.88rem}
      .aw-win{display:flex;flex-direction:column;font-size:.82rem}.aw-win small,.aw-val small{font-size:.64rem;color:var(--tmut)}
      .aw-win b{color:var(--tink)}
      .aw-val{display:flex;flex-direction:column;font-size:.82rem;text-align:end;font-variant-numeric:tabular-nums}.aw-val b{color:var(--tink)}.aw-val em{font-style:normal;font-size:.68rem;color:var(--tmut)}
      .aw-bid{font-size:.72rem;color:var(--tmut)}
      .aw-chev{color:#94a3b8;transition:.15s}
      .aw-d{padding:0 .85rem .85rem}
      .mk-bar{position:fixed;inset-inline:0;bottom:1rem;margin:0 auto;width:max-content;max-width:94vw;display:none;align-items:center;gap:.5rem;padding:.5rem .75rem;border-radius:14px;background:#0f172a;color:#fff;box-shadow:0 20px 40px -12px rgb(15 23 42/.5);z-index:40}
      .mk-bar.mk-bar-on{display:flex}
      .mk-bar button{display:inline-flex;align-items:center;gap:.25rem;font-size:.8rem;font-weight:600;padding:.35rem .6rem;border-radius:9px;background:rgb(255 255 255/.1)}
      .mk-bar button:hover{background:rgb(255 255 255/.2)}
      .mk-loading{opacity:.6}
      /* إظهار/إخفاء العناصر حسب العرض */
      #tnd[data-view=awarded] [data-only=active]{display:none !important}
      #tnd[data-view=active] [data-only=awarded]{display:none !important}
    </style>

    <dialog id="tnd-dlg" class="mk-dlg">
      <div class="mk-dlg-head"><span class="mk-av !w-12 !h-12 !bg-lime-50 !text-lime-700"><?= ui_icon('file', 'w-6 h-6') ?></span><div class="flex-1 min-w-0"><b id="td-name" class="block text-lg text-ink-900 leading-snug" dir="auto"></b><span id="td-sub" class="text-sm text-ink-500"></span></div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="p-5 space-y-4">
        <div id="td-hits" class="flex flex-wrap gap-1.5"></div>
        <dl id="td-meta" class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm"></dl>
        <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-ink-100" id="td-acts">
          <button type="button" class="btn-ghost !py-1.5 !text-sm" data-a="fav"><?= ui_icon('star', 'w-4 h-4') ?><?= e(t('احفظ')) ?></button>
          <button type="button" class="btn-ghost !py-1.5 !text-sm" data-a="applied"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('قدّمت عليها')) ?></button>
          <?php if (module_enabled('crm') && can('crm.view')): ?><button type="button" class="btn-ghost !py-1.5 !text-sm" data-a="deal"><?= ui_icon('user_plus', 'w-4 h-4') ?><?= e(t('حوّلها لصفقة في العملاء')) ?></button><?php endif; ?>
          <a id="td-lead" href="#" class="link text-sm hidden"><?= e(t('الصفقة في العملاء')) ?></a>
          <span class="ms-auto"></span><a id="td-url" href="#" target="_blank" rel="noopener" class="btn-primary !py-1.5 !text-sm"><?= e(t('افتحها في المصدر')) ?> ↗</a>
        </div>
      </div>
    </dialog>
    <script>window.TND = <?= json_encode(['csrf' => csrf_token(), 'url' => url('tenders'), 'marks' => $L,
        'L' => ['err' => t('حصلت مشكلة.'), 'deal' => t('اتعملت صفقة في العملاء ✓'), 'saved' => t('اتحفظ ✓'), 'done' => t('اتعمل على %s'), 'ref' => t('الرقم المرجعي'), 'region' => t('المنطقة'), 'act' => t('النشاط'), 'type' => t('النوع'),
        'bk' => t('الكراسة'), 'dl' => t('آخر موعد للعروض'), 'inq' => t('آخر استفسار'), 'pub' => t('تاريخ النشر'), 'matched' => t('طابقت كلماتك:'),
        'pBusy' => t('بنسحب…'), 'pDone' => t('وصلت %s منافسة جديدة ✓'), 'pNone' => t('مفيش منافسات جديدة دلوقتي.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    window.AW = <?= json_encode(['url' => url('tender_awards'), 'csrf' => csrf_token(), 'mgr' => $mgr, 'running' => (bool)$aw_runs, 't' => [
      'cost' => t('التكلفة القصوى التقريبية: %s دولار (تُحتسب فقط على الترسيات التي تُرجعها الأداة).'), 'bidders' => t('المتقدمون وعروضهم'), 'match' => t('خدماتك المطابقة للمطلوب'), 'noMatch' => t('لا توجد خدمة مطابقة في ملف الشركة. أضف خدماتك وأسعارك في قاعدة المعرفة.'),
      'contact' => t('بيانات التواصل'), 'getContact' => t('اجلب بيانات التواصل (≈ 0.004 دولار)'), 'noContact' => t('لم نجد بيانات تواصل لهذه الشركة.'), 'toLead' => t('أضفها كعميل + عرض سعر'), 'openLead' => t('افتح العميل'), 'quote' => t('عرض السعر'),
      'etimad' => t('صفحة المنافسة في اعتماد'), 'scope' => t('المطلوب في المنافسة'), 'booklet' => t('كراسة الشروط تُشترى من اعتماد بحساب مورد؛ المطلوب هنا من اسم المنافسة ونشاطها.'), 'winner' => t('الفائز'), 'phone' => t('الهاتف'), 'site' => t('الموقع'), 'addr' => t('العنوان'), 'maps' => t('خرائط جوجل'), 'emp' => t('%s موظف'), 'err' => t('حصلت مشكلة. حاول مرة أخرى.'), 'loading' => t('جارٍ التحميل…'), 'started' => t('بدأ الجلب المدفوع (%s تشغيلة).'),
      'scanning' => t('جارٍ الفحص…'), 'foundNew' => t('تم العثور على %s ترسية جديدة.'), 'noneYet' => t('لا توجد ترسيات معلنة في المنافسات المفحوصة بعد. القائمة تتراكم مع الوقت كلما رُسيت منافسات مجالك.'), 'apifyConfirm' => t('الجلب التاريخي عبر Apify مدفوع ويُحتسب من رصيدك. متابعة؟')]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
    <script src="assets/mk-list.js?v=<?= e(APP_VERSION) ?>"></script>
    <script src="assets/tenders.js?v=<?= e(APP_VERSION) ?>"></script>
    <script src="assets/tender-awards.js?v=<?= e(APP_VERSION) ?>"></script>
    <?php
});
