<?php
/**
 * إعدادات الذكاء الاصطناعي (صفحة المساعد): الموديلات والمهام، الميزات، الاستهلاك، معلومات الشركة، العمل في الخلفية.
 * ربط المزودين نفسه في صفحة التكاملات.
 */

/** شعار الخدمة: مربع بلونها */
function connector_logo(array $def, string $size = 'w-12 h-12 text-lg'): string
{
    static $svg = null; if ($svg === null) $svg = require __DIR__ . '/../brand_icons.php'; $ic = (string)($def['ic'] ?? '');
    $in = $ic === 'microsoft' ? '<svg viewBox="0 0 23 23"><path fill="#f35325" d="M1 1h10v10H1z"/><path fill="#81bc06" d="M12 1h10v10H12z"/><path fill="#05a6f0" d="M1 12h10v10H1z"/><path fill="#ffba08" d="M12 12h10v10H12z"/></svg>' : (isset($svg[$ic]) ? '<svg viewBox="0 0 24 24" fill="' . e($def['color']) . '"><path d="' . $svg[$ic] . '"/></svg>' : '');
    if ($in !== '') return '<div class="' . $size . ' shrink-0 rounded-2xl cn-logo" aria-hidden="true">' . $in . '</div>';
    return '<div class="' . $size . ' shrink-0 rounded-2xl text-[#fff] font-semibold flex items-center justify-center shadow-sm" style="background:linear-gradient(135deg,' . e($def['color']) . ',' . e($def['color']) . 'cc)">' . e($def['logo']) . '</div>';
}

/** الرجوع إلى التبويب الذي حُفظ منه، بقيمة معروفة فقط */
function ai_back(): string
{
    $b = (string)($_POST['back'] ?? 'models');
    return url('assistant', ['tab' => in_array($b, ['models', 'features', 'agent', 'usage'], true) ? $b : 'models']);
}
/** أرقام التكلفة لمن يدير الشركة، لا لكل من يستخدم الذكاء الاصطناعي */
function ai_can_usage(): bool { return is_ws_owner() || can('settings.manage') || can('integrations.manage'); }
function ai_money(float $v): string { return '$' . ($v > 0 && $v < 0.01 ? number_format($v, 4) : number_format($v, 2)); }
function ai_feature_keys(): array { return array_merge(array_keys(ai_presets()), array_keys(ai_insights()), array_keys(ai_special_features())); }

/** حفظ إعدادات الذكاء الاصطناعي (POST من صفحة المساعد). الرجوع إلى الصفحة مسؤولية الصفحة نفسها. */
function ai_settings_post(string $action): void
{
    $wid = (int)ws('id');
    if ($action === 'ai_pick') {
        header('Content-Type: application/json; charset=utf-8');
        if (!is_ws_owner()) { http_response_code(403); exit(json_encode(['error' => t('هذا الإعداد متاح لمالك الشركة فقط.')], JSON_UNESCAPED_UNICODE)); }
        $key = (string)($_POST['key'] ?? ''); $task = (string)($_POST['task'] ?? ''); $on = ($_POST['on'] ?? '') === '1';
        if (!isset(ai_tasks()[$task]) || !preg_match('/^(openrouter|anthropic|openai|gemini)\|[\w.:\/@-]{1,160}$/', $key)) { http_response_code(400); exit(json_encode(['error' => t('طلب غير صحيح.')], JSON_UNESCAPED_UNICODE)); }
        $picks = setting_json_edit('ai_picks_' . $wid, function ($p) use ($key, $task, $on) { // تحت قفل: علامتان متتاليتان لا تمحو إحداهما الأخرى
            $l = array_values(array_diff((array)($p[$key] ?? []), [$task])); if ($on) $l[] = $task;
            if ($l) $p[$key] = $l; else unset($p[$key]);
            return $p;
        });
        log_activity('ai.models', $key . ' · ' . $task . ($on ? ' +' : ' -'));
        $count = [];
        foreach (array_keys(ai_tasks()) as $tk) $count[$tk] = count(array_filter($picks, function ($l) use ($tk) { return in_array($tk, (array)$l, true); }));
        exit(json_encode(['ok' => true, 'count' => $count], JSON_UNESCAPED_UNICODE));
    }
    if (!is_ws_owner()) { flash('error', t('هذا الإعداد متاح لمالك الشركة فقط.')); return; }
    if ($action === 'ai_call_consent') {
        $on = !empty($_POST['consent']); save_setting('ai_call_consent_' . $wid, $on ? '1' : '0'); log_activity('ai.call_consent', $on ? t('مفعّل') : t('متوقف'));
        flash('success', $on ? t('تم التفعيل. يمكن الآن تحليل جودة المكالمات المسجلة.') : t('تم الإيقاف.')); return;
    }
    if ($action === 'ai_kbmode') {
        $m = ($_POST['mode'] ?? '') === 'simple' ? 'simple' : 'extended'; save_setting('ai_kb_mode_' . $wid, $m); log_activity('ai.kb_mode', $m === 'simple' ? t('مختصر') : t('موسّع'));
        flash('success', t('تم حفظ وضع قراءة قاعدة المعرفة.')); return;
    }
    if ($action === 'ai_auto') {
        $what = (string)($_POST['what'] ?? '');
        if (!in_array($what, ['alerts', 'reply'], true)) { flash('error', t('طلب غير صحيح.')); return; }
        $on = ($_POST['on'] ?? '') === '1'; // الحالة المطلوبة صريحة: صفحة قديمة أو ضغطتان لا تعكسانها
        if ($what === 'reply' && $on && trim(ai_kb($wid)) === '') { flash('error', t('اكتب معلومات الشركة أولًا. الرد التلقائي يرد منها فقط.')); return; }
        save_setting('ai_auto_' . $what . '_' . $wid, $on ? '1' : '0'); log_activity('ai.auto_' . $what, $on ? t('مفعّل') : t('متوقف'));
        if ($what === 'reply' && function_exists('ai_hook_sync')) { $h = ai_hook_sync($wid, $on); if ($on && !$h['ok']) flash('info', t('تم الحفظ، لكن الرد الفوري لم يُفعّل: %s', $h['error'])); } // كما يفعل مفتاح تبويب الرد الذكي
        flash('success', $on ? t('تم التفعيل. يعمل مع التشغيل الدوري للمنصة.') : t('تم الإيقاف.')); return;
    }
    if ($action === 'ai_humanize') {
        $on = !empty($_POST['on']); save_setting('ai_humanize_' . $wid, $on ? '1' : '0'); log_activity('ai.humanize', $on ? t('مفعّل') : t('متوقف'));
        flash('success', $on ? t('تم التفعيل: كل ما يكتبه الذكاء الاصطناعي يتبع قواعد الكتابة البشرية.') : t('تم الإيقاف.')); return;
    }
    if ($action === 'ai_budget') {
        $raw = strtr(trim((string)($_POST['budget'] ?? '')), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => '', '$' => '', ' ' => '']);
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $raw)) $raw = str_replace(',', '', $raw); $raw = str_replace(',', '.', $raw);
        // قيمة غير مفهومة كانت تلغي الحد بصمت
        if ($raw !== '' && (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 100000)) { flash('error', t('اكتب الحد رقمًا بين 0 و100000 دولار، أو اتركه فارغًا لإلغائه.')); return; }
        $b = round((float)$raw, 2); $old = ai_budget($wid);
        if ($b === round($old, 2)) { flash('info', t('لم يتغير شيء.')); return; }
        save_setting('ai_budget_' . $wid, (string)$b); log_activity('ai.budget', ($old > 0 ? ai_money($old) : t('بدون حد')) . ' ← ' . ($b > 0 ? ai_money($b) : t('بدون حد')));
        flash('success', $b > 0 ? t('حد الاستهلاك الشهري: $%s.', number_format($b, 2)) : t('تم إلغاء حد الاستهلاك.')); return;
    }
    if (in_array($action, ['ai_best', 'ai_best_undo'], true)) { [$ty, $tx] = ai_best_post($action); flash($ty, $tx); return; }
    if ($action === 'ai_mode') {
        $manual = ($_POST['mode'] ?? '') === 'manual'; save_setting('ai_mode_' . $wid, $manual ? 'manual' : 'auto'); log_activity('ai.mode', $manual ? t('توجيه يدوي') : t('توجيه تلقائي'));
        flash('success', $manual ? t('تم إيقاف التشغيل التلقائي. كل مهمة ستستخدم الموديل الذي تختاره لها.') : t('تم تفعيل التشغيل التلقائي: كل المهام تبدأ بالمزود الأرخص، ثم الأغلى إذا فشل.')); return;
    }
    flash('error', t('طلب غير صحيح.'));
}

/** صفوف جدول الموديلات: تُطلب عند فتح التبويب، فقد تتجاوز 1.5 ميجابايت */
function ai_model_rows(): void
{
    $registry = connector_registry(); $picks = ai_picks(); $canPick = ai_mode() === 'manual' && is_ws_owner(); $catalog = ai_catalog();
    ?>
                <?php foreach ($catalog as $row): $mine = $picks[$row['key']] ?? []; $fmt = function ($v) { return $v === null ? '-' : '$' . rtrim(rtrim(number_format($v, 3), '0'), '.'); }; ?>
                <tr class="mdl-row border-t border-ink-100 hover:bg-ink-50/70 transition <?= $mine ? 'bg-brand-50/40' : '' ?>" data-p="<?= e($row['provider']) ?>" data-free="<?= $row['free'] ? 1 : 0 ?>" data-mine="<?= $mine ? 1 : 0 ?>" data-q="<?= e(strtolower($row['model'] . ' ' . $row['name'])) ?>" data-cost="<?= (float)$row['cost'] ?>" data-name="<?= e(strtolower($row['name'])) ?>" data-prov="<?= e($registry[$row['provider']]['name']) ?>" data-in="<?= e($fmt($row['in'])) ?>" data-out="<?= e($fmt($row['out'])) ?>" data-qcost="<?= e(ai_fmt_cost($row['cost'])) ?>">
                  <td class="px-4 py-2.5"><button type="button" class="mdl-info font-medium text-ink-900 text-start hover:text-brand-700 hover:underline" dir="ltr" style="text-align:start"><?= e($row['name']) ?></button><?php if ($row['name'] !== $row['model']): ?><div class="text-[11px] text-ink-400" dir="ltr" style="text-align:start"><?= e($row['model']) ?></div><?php endif; ?></td>
                  <td class="px-3 py-2.5"><div class="flex items-center gap-1.5 whitespace-nowrap"><?= connector_logo($registry[$row['provider']], 'w-5 h-5 text-[9px] !rounded-md') ?><span class="text-xs text-ink-600"><?= e($registry[$row['provider']]['name']) ?></span></div></td>
                  <td class="px-3 py-2.5 text-end text-ink-600" dir="ltr"><?= $fmt($row['in']) ?></td>
                  <td class="px-3 py-2.5 text-end text-ink-600" dir="ltr"><?= $fmt($row['out']) ?></td>
                  <td class="px-3 py-2.5 text-end whitespace-nowrap"><span class="inline-flex rounded-md px-1.5 py-0.5 text-xs font-medium <?= $row['free'] ? 'bg-lime-100 text-lime-700' : 'bg-ink-100 text-ink-700' ?>" dir="ltr"><?= e(ai_fmt_cost($row['cost'])) ?></span></td>
                  <?php foreach (ai_tasks() as $tk => $task): ?>
                    <td class="px-3 py-2.5 text-center"><input type="checkbox" class="mdl-pick w-4 h-4 rounded cursor-pointer disabled:cursor-not-allowed disabled:opacity-40" data-key="<?= e($row['key']) ?>" data-task="<?= $tk ?>" <?= in_array($tk, $mine, true) ? 'checked' : '' ?> <?= $canPick ? '' : 'disabled' ?> aria-label="<?= e($task['name'] . ' · ' . $row['model']) ?>"></td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
    <?php
}

/** محتوى تبويب معين: models | usage */
function ai_settings_render(string $tab): void
{
    $registry = connector_registry();
    $all = [];
    foreach (ai_provider_keys() as $key) $all[$key] = connections($key, null, true);
    $aiConns = ai_connections();
    $aiMode = ai_mode();
    $owner = is_ws_owner();
    ?>
        <?php $manual = $aiMode === 'manual'; $aiProviders = array_values(array_filter(ai_provider_keys(), function ($p) use ($all) { return !empty($all[$p]); })); ?>
        <?php if ($tab !== 'usage'): // الموديلات والمهام ?>
        <div class="card p-5 sm:p-6 flex flex-wrap items-center gap-5 <?= !$manual ? 'ring-2 ring-brand-500/20 border-brand-300' : '' ?>">
          <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-brand-600 to-cyan-500 text-[#fff] flex items-center justify-center shrink-0"><svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg></div>
          <div class="flex-1 min-w-[240px]">
            <div class="flex items-center gap-2"><h3 class="font-semibold text-ink-900"><?= e(t('التشغيل التلقائي من خلال المنصة')) ?></h3><span class="badge <?= !$manual ? 'badge-green' : '' ?>"><?= !$manual ? e(t('مفعّل')) : e(t('متوقف')) ?></span></div>
            <p class="text-sm text-ink-500 mt-1"><?= !$manual ? e(t('المنصة تختار لكل مهمة أرخص مزود متصل، وإذا فشل تنتقل تلقائيًا للأغلى. لا تحتاج لأي إعداد.')) : e(t('كل مهمة تستخدم الموديل الذي تختاره لها في الجدول بالأسفل.')) ?></p>
            <?php if (!$manual && $aiConns): ?>
            <div class="flex items-center gap-1.5 flex-wrap mt-3 text-xs">
              <span class="text-ink-400"><?= e(t('الترتيب:')) ?></span>
              <?php foreach ($aiConns as $i => $c): ?>
                <?php if ($i): ?><svg class="w-3 h-3 text-ink-400 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg><?php endif; ?>
                <span class="px-2 py-1 rounded-lg <?= $i ? 'bg-ink-100 text-ink-600' : 'bg-brand-600 text-[#fff] font-medium' ?>"><?= e($registry[$c['provider']]['name']) ?> <span dir="ltr" class="opacity-70"><?= e($c['provider'] === 'openrouter' ? ($c['settings']['tier'] ?? 'cheap') : ($c['settings']['model'] ?? '')) ?> · <?= e(ai_fmt_cost(ai_connection_cost($c))) ?></span></span>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <form method="post" data-fx-reload title="<?= $owner ? '' : e(t('هذا الإعداد متاح لمالك الشركة فقط.')) ?>">
            <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($tab) ?>"><input type="hidden" name="action" value="ai_mode"><input type="hidden" name="mode" value="<?= $manual ? 'auto' : 'manual' ?>">
            <button type="submit" role="switch" aria-checked="<?= $manual ? 'false' : 'true' ?>" data-switch id="ai-auto" aria-label="<?= e(t('التشغيل التلقائي من خلال المنصة')) ?>" <?= $owner ? '' : 'disabled' ?> class="relative inline-flex w-14 h-8 rounded-full transition disabled:opacity-50 disabled:cursor-not-allowed <?= !$manual ? 'bg-lime-500' : 'bg-ink-300' ?>">
              <span class="absolute top-1 start-1 w-6 h-6 rounded-full bg-[#fff] shadow transition-transform <?= !$manual ? 'translate-x-6 rtl:-translate-x-6' : '' ?>"></span></button>
          </form>
        </div>

        <?php if ($aiConns) ai_best_card($owner); ?>
        <?php endif; ?>
        <?php if ($tab === 'usage'): // الاستهلاك والإعدادات ?>
        <?php
          $seeCost = ai_can_usage(); $byTask = $byModel = [];
          $spend = ai_month_spend((int)ws('id')); $budget = ai_budget((int)ws('id'));
          $st = db()->prepare("SELECT task, COUNT(*) n, COALESCE(SUM(cost),0) c FROM ai_usage WHERE workspace_id = ? AND created_at >= ? GROUP BY task ORDER BY c DESC");
          $st->execute([(int)ws('id'), ai_month_start()]); $byTask = $st->fetchAll();
          $st = db()->prepare("SELECT provider, model, COUNT(*) n, COALESCE(SUM(cost),0) c, SUM(cost IS NULL) unk FROM ai_usage WHERE workspace_id = ? AND created_at >= ? GROUP BY provider, model ORDER BY c DESC, n DESC LIMIT 8");
          $st->execute([(int)ws('id'), ai_month_start()]); $byModel = $st->fetchAll();
          // حسب العضو: بلا مستخدم = ما يعمل في الخلفية (الرد التلقائي والتشغيل الدوري)
          $st = db()->prepare("SELECT u.user_id, m.name, COALESCE(u.task, '') task, COUNT(*) n, COALESCE(SUM(u.cost),0) c FROM ai_usage u LEFT JOIN users m ON m.id = u.user_id WHERE u.workspace_id = ? AND u.created_at >= ? GROUP BY u.user_id, m.name, u.task ORDER BY c DESC, n DESC");
          $st->execute([(int)ws('id'), ai_month_start()]); $byUser = [];
          foreach ($st->fetchAll() as $r) { $k = (int)$r['user_id']; if (!isset($byUser[$k])) $byUser[$k] = ['name' => $k ? (trim((string)$r['name']) ?: t('عضو سابق')) : t('تلقائي في الخلفية'), 'n' => 0, 'c' => 0.0, 't' => []]; $byUser[$k]['n'] += (int)$r['n']; $byUser[$k]['c'] += (float)$r['c']; $byUser[$k]['t'][] = $r; }
          uasort($byUser, function ($a, $b) { return ($b['c'] <=> $a['c']) ?: ($b['n'] <=> $a['n']); });
          $calls = array_sum(array_column($byTask, 'n')); $pct = $budget > 0 ? min(100, $spend / $budget * 100) : 0;
          $money = function ($v) { return ai_money((float)$v); };
        ?>
        <?php
          $hum = setting('ai_humanize_' . (int)ws('id'), '1') === '1';
          $kbMode = ai_kb_mode((int)ws('id'));
          $swBtn = function (bool $on, string $action, array $extra, bool $owner, string $label) {
            $h = csrf_field() . '<input type="hidden" name="back" value="usage">';
            foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
            $h .= '<input type="hidden" name="action" value="' . e($action) . '">';
            return '<form method="post" class="shrink-0">' . $h . '<button type="submit" role="switch" aria-checked="' . ($on ? 'true' : 'false') . '" aria-label="' . e($label) . '" data-switch ' . ($owner ? '' : 'disabled') . ' class="relative inline-flex w-11 h-6 rounded-full transition disabled:opacity-50 ' . ($on ? 'bg-lime-500' : 'bg-ink-300') . '"><span class="absolute top-0.5 start-0.5 w-5 h-5 rounded-full bg-[#fff] shadow transition-transform ' . ($on ? 'translate-x-5 rtl:-translate-x-5' : '') . '"></span></button></form>';
          };
        ?>
        <div class="max-w-3xl space-y-4">
          <?php if (!$owner): ?><p class="text-xs text-amber-700"><?= e(t('هذا الإعداد متاح لمالك الشركة فقط.')) ?></p><?php endif; ?>

          <!-- الاستهلاك -->
          <?php if ($seeCost): ?>
          <div class="card p-5 sm:p-6">
            <div class="flex items-start justify-between gap-3">
              <div>
                <h3 class="font-semibold text-ink-900"><?= e(t('الاستهلاك هذا الشهر')) ?></h3>
                <div class="mt-2 flex items-end gap-2"><span class="text-3xl font-semibold text-ink-900" dir="ltr"><?= e($money($spend)) ?></span><?php if ($budget > 0): ?><span class="text-sm text-ink-500 mb-1" dir="ltr">/ <?= e($money($budget)) ?></span><?php endif; ?></div>
              </div>
              <span class="text-xs text-ink-400 whitespace-nowrap"><?= e(t('%s طلب هذا الشهر', number_format($calls))) ?></span>
            </div>
            <?php if ($budget > 0): ?>
              <div class="mt-4 h-2.5 rounded-full bg-ink-100 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)round($pct) ?>" aria-label="<?= e(t('الاستهلاك هذا الشهر')) ?>"><div class="h-full rounded-full <?= $pct >= 90 ? 'bg-red-500' : ($pct >= 70 ? 'bg-amber-500' : 'bg-gradient-to-l from-brand-600 to-lime-500') ?>" style="width:<?= round($pct, 1) ?>%"></div></div>
              <?php if ($pct >= 80 && $spend < $budget): ?><p class="text-xs text-amber-700 mt-2"><?= e(t('استُهلك %s%% من الحد الشهري.', (string)(int)$pct)) ?></p><?php endif; ?><?php if ($spend >= $budget): ?><p class="text-xs text-red-600 mt-2"><?= e(t('وصلت للحد. ميزات الذكاء الاصطناعي متوقفة حتى بداية الشهر أو حتى ترفع الحد.')) ?></p><?php endif; ?>
            <?php elseif ($spend > 0 && $owner): $sug = max(5, (int)ceil($spend / max(1, (int)gmdate('j')) * (int)gmdate('t') * 1.5 / 5) * 5); // استهلاك الشهر المتوقع ونصفه ?>
              <p class="text-xs text-ink-600 mt-3"><?= e(t('لا يوجد حد شهري. بحسب استهلاكك يناسبك حد قدره %s، ويظهر تنبيه هنا عند 80%%، وتتوقف الميزات عند بلوغه.', "\u{2066}" . $money($sug) . "\u{2069}")) ?> <button type="button" class="link" data-ux="set" data-ux-to="input[name=budget]" data-ux-v="<?= $sug ?>"><?= e(t('اكتبه في الخانة')) ?></button></p>
            <?php endif; ?>
            <div class="mt-4 flex flex-wrap items-end gap-2">
              <form method="post" class="flex items-end gap-2">
                <?= csrf_field() ?><input type="hidden" name="back" value="usage"><input type="hidden" name="action" value="ai_budget">
                <label class="block"><span class="label"><?= e(t('حد شهري بالدولار')) ?></span><input name="budget" type="number" min="0" max="100000" step="0.01" inputmode="decimal" dir="ltr" class="input !mt-0 !w-40" value="<?= $budget > 0 ? e((string)$budget) : '' ?>" placeholder="<?= e(t('بدون حد')) ?>" <?= $owner ? '' : 'disabled' ?>></label>
                <button class="btn-ghost" <?= $owner ? '' : 'disabled' ?>><?= e(t('حفظ')) ?></button>
              </form>
              <?php if ($byTask || $byModel): ?><button type="button" id="usage-details" class="btn-ghost ms-auto"><?= ui_icon('chart', 'w-4 h-4') ?><?= e(t('تفاصيل الاستهلاك')) ?></button><?php endif; ?>
            </div>
          </div>
          <?php endif; ?>

          <!-- الإعدادات -->
          <div class="card divide-y divide-ink-100">
            <div class="px-5 py-3.5"><h3 class="font-semibold text-ink-900"><?= e(t('إعدادات الذكاء الاصطناعي')) ?></h3></div>

            <div class="flex items-start gap-3 px-5 py-4">
              <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2"><b class="text-sm text-ink-900"><?= e(t('كتابة بأسلوب بشري')) ?></b><span class="badge <?= $hum ? 'badge-green' : '' ?>"><?= e($hum ? t('مفعّل') : t('متوقف')) ?></span></div>
                <p class="text-xs text-ink-500 mt-1"><?= e(t('يكتب الذكاء الاصطناعي بلا مبالغة وبلا عبارات جاهزة مثل «في عالم اليوم»، ولا يذكر معلومات ليست في ملف الشركة. يسري على المنشورات والردود والإعلانات والتقارير.')) ?></p>
              </div>
              <?= $swBtn($hum, 'ai_humanize', ['on' => $hum ? '' : '1'], $owner, t('كتابة بأسلوب بشري')) ?>
            </div>

            <form method="post" class="px-5 py-4">
              <?= csrf_field() ?><input type="hidden" name="action" value="ai_kbmode"><input type="hidden" name="back" value="usage">
              <b class="text-sm text-ink-900"><?= e(t('قدر المعلومات التي يقرؤها')) ?></b>
              <p class="text-xs text-ink-500 mt-1 mb-2.5"><?= e(t('يسري على المنصة كلها: المنشورات والردود والتحليلات.')) ?></p>
              <div class="grid sm:grid-cols-2 gap-2">
                <label class="flex items-start gap-2 rounded-xl border p-3 cursor-pointer <?= $kbMode === 'simple' ? 'border-brand-400 bg-brand-50' : 'border-ink-200 hover:border-ink-300' ?>">
                  <input type="radio" name="mode" value="simple" class="mt-0.5" <?= $kbMode === 'simple' ? 'checked' : '' ?> <?= $owner ? '' : 'disabled' ?>>
                  <span><b class="block text-sm text-ink-900"><?= e(t('مختصر')) ?></b><span class="block text-xs text-ink-500"><?= e(t('يقرأ ملف معلومات الشركة المثبّت فقط. أسرع وأوفر.')) ?></span></span>
                </label>
                <label class="flex items-start gap-2 rounded-xl border p-3 cursor-pointer <?= $kbMode === 'extended' ? 'border-brand-400 bg-brand-50' : 'border-ink-200 hover:border-ink-300' ?>">
                  <input type="radio" name="mode" value="extended" class="mt-0.5" <?= $kbMode === 'extended' ? 'checked' : '' ?> <?= $owner ? '' : 'disabled' ?>>
                  <span><b class="block text-sm text-ink-900"><?= e(t('موسّع')) ?></b><span class="block text-xs text-ink-500"><?= e(t('يراجع قاعدة المعرفة كاملة. أدقّ، واستهلاك أعلى.')) ?></span></span>
                </label>
              </div>
              <button class="btn-ghost mt-3" <?= $owner ? '' : 'disabled' ?>><?= e(t('حفظ')) ?></button>
            </form>

            <div class="px-5 py-4">
              <b class="text-sm text-ink-900"><?= e(t('عمل تلقائي في الخلفية')) ?></b>
              <p class="text-xs text-ink-500 mt-1 mb-1"><?= e(t('يعمل مع التشغيل الدوري للمنصة، ويُحتسب من حد الاستهلاك.')) ?></p>
              <?php foreach (['alerts' => [t('تنبيهات يومية'), t('مرة في اليوم يكتشف أي هبوط أو ارتفاع غير طبيعي ويضيفه للتنبيهات.')], 'reply' => [t('الرد الذكي على الرسائل'), t('يرد من معلومات الشركة فقط، مسودة للمراجعة أو إرسال مباشر.')]] as $wk => [$wl, $wd]): $won = ai_auto_enabled((int)ws('id'), $wk); ?>
                <div class="flex items-start gap-3 mt-3">
                  <div class="flex-1 min-w-0"><div class="text-sm text-ink-800"><?= e($wl) ?></div><div class="text-xs text-ink-500"><?= e($wd) ?></div></div>
                  <?= $swBtn($won, 'ai_auto', ['what' => $wk, 'on' => $won ? '0' : '1'], $owner, $wl) ?>
                </div>
              <?php endforeach; ?>
            </div>

            <form method="post" class="flex items-start gap-3 px-5 py-4">
              <?= csrf_field() ?><input type="hidden" name="action" value="ai_call_consent"><input type="hidden" name="back" value="usage">
              <div class="flex-1 min-w-0"><b class="text-sm text-ink-900"><?= e(t('تحليل جودة المكالمات')) ?></b><p class="text-xs text-ink-500 mt-1"><?= e(t('فعّل هذا الخيار فقط إذا كان الموظفون على علم ووافقوا على تحليل مكالماتهم.')) ?></p></div>
              <input type="checkbox" name="consent" value="1" aria-label="<?= e(t('تحليل جودة المكالمات')) ?>" class="mt-1 w-4 h-4 shrink-0" data-ux-ch="send" <?= setting('ai_call_consent_' . (int)ws('id'), '0') === '1' ? 'checked' : '' ?> <?= $owner ? '' : 'disabled' ?>>
            </form>
          </div>

          <!-- روابط -->
          <div class="grid sm:grid-cols-2 gap-3">
            <a href="<?= e(url('assistant', ['tab' => 'agent'])) ?>" class="card p-4 flex items-start gap-3 hover:border-brand-300 transition">
              <span class="w-10 h-10 rounded-xl bg-brand-50 text-brand-700 flex items-center justify-center shrink-0"><?= ai_icon('spark', 'w-5 h-5') ?></span>
              <span class="flex-1 min-w-0"><b class="block text-sm text-ink-900"><?= e(t('الرد الذكي')) ?></b><span class="block text-xs text-ink-500 mt-0.5"><?= e(t('إعداداته وسجله وتجربته.')) ?></span></span>
              <svg class="w-5 h-5 text-ink-400 rtl:rotate-180 mt-1.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
            </a>
            <a href="<?= e(url('knowledge')) ?>" class="card p-4 flex items-start gap-3 hover:border-brand-300 transition">
              <span class="w-10 h-10 rounded-xl bg-brand-50 text-brand-700 flex items-center justify-center shrink-0"><?= ui_icon('bulb', 'w-5 h-5') ?></span>
              <span class="flex-1 min-w-0"><b class="block text-sm text-ink-900"><?= e(t('قاعدة المعرفة')) ?></b><span class="block text-xs text-ink-500 mt-0.5"><?= e(t('معلومات الشركة والأسعار والأسئلة الشائعة والنبرة.')) ?></span></span>
              <svg class="w-5 h-5 text-ink-400 rtl:rotate-180 mt-1.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
            </a>
          </div>
        </div>

        <?php if ($seeCost && ($byTask || $byModel)): ?>
        <dialog id="usage-dlg" aria-label="<?= e(t('تفاصيل الاستهلاك هذا الشهر')) ?>" class="w-[min(560px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40">
          <div class="flex items-center gap-3 px-5 h-14 border-b border-ink-200"><b class="flex-1 text-ink-900"><?= e(t('تفاصيل الاستهلاك هذا الشهر')) ?></b><button type="button" id="usage-x" aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
          <div class="p-5 space-y-4 max-h-[70vh] overflow-y-auto">
            <?php if ($byTask): ?>
            <div class="space-y-2">
              <div class="text-xs font-medium text-ink-500"><?= e(t('حسب المهمة')) ?></div>
              <?php foreach ($byTask as $r): $w = $spend > 0 ? (float)$r['c'] / $spend * 100 : 0; ?>
                <div class="text-xs"><div class="flex justify-between"><span class="text-ink-700"><?= e(ai_tasks()[$r['task']]['name'] ?? $r['task']) ?> <span class="text-ink-400">· <?= (int)$r['n'] ?></span></span><span class="text-ink-900 font-medium" dir="ltr"><?= e($money((float)$r['c'])) ?></span></div>
                  <div class="mt-1 h-1.5 rounded-full bg-ink-100"><div class="h-full rounded-full bg-brand-500" style="width:<?= round($w, 1) ?>%"></div></div></div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($byUser): ?>
            <div class="pt-4 border-t border-ink-100" data-by-user>
              <div class="text-xs font-medium text-ink-500 mb-2"><?= e(t('حسب العضو')) ?></div>
              <?php foreach ($byUser as $u): ?>
              <details class="kbc-u text-xs"><summary><span class="flex-1 min-w-0 truncate text-ink-700"><bdi><?= e($u['name']) ?></bdi> <span class="text-ink-400">· <?= (int)$u['n'] ?></span></span><span class="text-ink-900 font-medium" dir="ltr"><?= e($money($u['c'])) ?></span></summary>
                <?php foreach ($u['t'] as $r): ?><div class="flex justify-between py-0.5 ps-4 text-ink-500"><span><?= e(ai_tasks()[$r['task']]['name'] ?? $r['task']) ?> · <?= (int)$r['n'] ?></span><span dir="ltr"><?= e($money((float)$r['c'])) ?></span></div><?php endforeach; ?>
              </details>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($byModel): ?>
            <div class="<?= $byTask ? 'pt-4 border-t border-ink-100' : '' ?>">
              <div class="text-xs font-medium text-ink-500 mb-2"><?= e(t('أكثر الموديلات استهلاكًا')) ?></div>
              <?php foreach ($byModel as $r): ?>
                <div class="flex items-center justify-between text-xs py-1"><span class="flex items-center gap-1.5 min-w-0"><?= isset($registry[$r['provider']]) ? connector_logo($registry[$r['provider']], 'w-4 h-4 text-[8px] !rounded') : '' ?><span class="truncate text-ink-700" dir="ltr"><?= e($r['model']) ?></span><span class="text-ink-400">· <?= (int)$r['n'] ?></span></span><span class="text-ink-900 shrink-0" dir="ltr"><?= e($money((float)$r['c'])) ?><?= (int)$r['unk'] ? ' *' : '' ?></span></div>
              <?php endforeach; ?>
              <?php if (array_sum(array_column($byModel, 'unk'))): ?><p class="text-[11px] text-ink-400 mt-1">* <?= e(t('بعض الطلبات سعرها غير معروف ولم يُحتسب.')) ?></p><?php endif; ?>
            </div>
            <?php endif; ?>
          </div>
        </dialog>
        <script<?= csp_nz() ?>>(function(){var d=document.getElementById('usage-dlg'),o=document.getElementById('usage-details'),x=document.getElementById('usage-x');if(!d||!o)return;o.addEventListener('click',function(){d.showModal();});x&&x.addEventListener('click',function(){d.close();});d.addEventListener('click',function(e){if(e.target===d)d.close();});})();</script>
        <?php endif; ?>

        <?php endif; ?>
        <?php if ($tab !== 'usage'): // كتالوج الموديلات ?>
        <?php if (!$aiProviders): ?>
          <div class="ds-state">
            <p class="text-ink-900 font-medium"><?= e(t('لا يوجد مزود ذكاء اصطناعي متصل')) ?></p>
            <p class="text-sm text-ink-500 mt-1 mb-4"><?= e(t('اربط مزودًا واحدًا على الأقل لتشغيل المهام. يوفر OpenRouter وGemini استخدامًا مجانيًا.')) ?></p>
            <?php if (can('integrations.manage')): ?><div class="flex flex-wrap justify-center gap-2"><?php foreach (ai_provider_keys() as $p): ?><a href="<?= e(url('connectors')) ?>#<?= e($p) ?>" class="chip"><?= e($registry[$p]['name']) ?></a><?php endforeach; ?></div><?php else: ?><p class="text-xs text-ink-500"><?= e(t('اطلب من مالك الشركة ربط المزود.')) ?></p><?php endif; ?>
          </div>
        <?php endif; ?>

        <?php $picks = ai_picks(); $catalog = ai_catalog(); $canPick = $manual && $owner; ?>
        <!-- ملخص المهام -->
        <div class="grid md:grid-cols-3 gap-4">
          <?php foreach (ai_tasks() as $tk => $task): $chain = ai_task_chain($tk); $now = $chain[0] ?? null; $n = count(array_filter($picks, function ($l) use ($tk) { return in_array($tk, $l, true); })); $noPick = $manual && !$n; ?>
          <div class="card p-4">
            <div class="flex items-start gap-3">
              <div class="w-10 h-10 rounded-xl bg-brand-50 text-brand-700 flex items-center justify-center shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" viewBox="0 0 24 24"><path d="<?= $task['icon'] ?>"/></svg></div>
              <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between gap-2"><b class="text-ink-900"><?= e($task['name']) ?></b><?php if ($manual): ?><span class="badge" data-count="<?= $tk ?>"><?= e(t('%s موديل', $n)) ?></span><?php endif; ?></div>
                <div class="text-xs text-ink-500 mt-0.5"><?= e($task['desc']) ?></div>
              </div>
            </div>
            <div class="mt-3 pt-3 border-t border-ink-100 text-xs">
              <?php if ($now): ?>
                <div class="flex items-center gap-2"><span class="text-ink-400"><?= e(t('يعمل الآن بـ')) ?></span><?= connector_logo($registry[$now['provider']], 'w-5 h-5 text-[9px] !rounded-md') ?><span class="text-ink-900 truncate" dir="ltr"><?= e($now['pick']['model'] ?? ($now['provider'] === 'openrouter' ? 'OpenRouter · ' . ($now['settings']['tier'] ?? 'cheap') : ($now['settings']['model'] ?? ''))) ?></span></div>
                <div class="mt-1.5 flex items-center gap-2"><span class="inline-flex rounded-md bg-lime-100 text-lime-700 px-1.5 py-0.5 font-medium" dir="ltr">≈ <?= e(ai_fmt_cost(ai_connection_cost($now))) ?></span><?php if (count($chain) > 1): ?><span class="text-ink-400">+<?= count($chain) - 1 ?> <?= e(t('بديل')) ?></span><?php endif; ?></div>
                <?php if ($noPick): ?><div class="text-amber-700 mt-1.5"><?= e(t('لم تختر موديلات لهذه المهمة، فيُستخدم التلقائي.')) ?></div><?php endif; ?>
              <?php else: ?><span class="text-ink-400"><?= e(t('لا يوجد مزود')) ?></span><?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- جدول كل الموديلات -->
        <?php if ($catalog): $provCount = array_count_values(array_column($catalog, 'provider')); ?>
        <div class="card overflow-hidden" id="mdl">
          <div class="p-4 border-b border-ink-200 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div><h3 class="font-semibold text-ink-900"><?= e(t('كل الموديلات المتاحة')) ?> <span class="text-ink-400 font-normal text-sm" id="mdl-n"><?= count($catalog) ?></span></h3>
                <p class="text-xs text-ink-500 mt-0.5"><?= $canPick ? e(t('علّم على المهام التي يمكن لكل موديل أن يعمل عليها. المنصة تبدأ بالأرخص من بين الموديلات المختارة لكل مهمة.')) : ($manual ? e(t('هذا الإعداد متاح لمالك الشركة فقط.')) : e(t('أوقف التشغيل التلقائي لتختار الموديلات بنفسك.'))) ?></p></div>
              <span id="mdl-saved" role="status" class="text-xs text-lime-700 opacity-0 transition">✓ <?= e(t('تم الحفظ')) ?></span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <div class="relative flex-1 min-w-[200px] max-w-sm"><svg class="w-4 h-4 absolute start-3 top-1/2 -translate-y-1/2 text-ink-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg><input id="mdl-q" type="search" aria-label="<?= e(t('ابحث عن موديل')) ?>" class="input !mt-0 !py-2 ps-9 text-sm" dir="ltr" placeholder="claude, gpt, gemini, llama..."></div>
              <div class="flex gap-1.5 overflow-x-auto" id="mdl-prov">
                <button type="button" aria-pressed="true" class="chip on !py-1 text-xs" data-p=""><?= e(t('الكل')) ?></button>
                <?php foreach ($provCount as $pk => $pn): ?><button type="button" class="chip !py-1 text-xs" data-p="<?= e($pk) ?>"><?= e($registry[$pk]['name']) ?> <span class="text-ink-400"><?= $pn ?></span></button><?php endforeach; ?>
              </div>
              <label class="chip !py-1 text-xs cursor-pointer"><input type="checkbox" id="mdl-free" class="w-3.5 h-3.5"> <?= e(t('المجاني فقط')) ?></label>
              <label class="chip !py-1 text-xs cursor-pointer"><input type="checkbox" id="mdl-mine" class="w-3.5 h-3.5"> <?= e(t('المختار فقط')) ?></label>
              <select id="mdl-sort" aria-label="<?= e(t('الترتيب')) ?>" class="input !mt-0 !py-1.5 !w-auto text-xs"><option value="cost"><?= e(t('الأرخص أولًا')) ?></option><option value="costd"><?= e(t('الأغلى أولًا')) ?></option><option value="name"><?= e(t('الاسم')) ?></option></select>
            </div>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead class="bg-ink-50 text-xs text-ink-500 sticky top-0">
                <tr>
                  <th class="text-start font-medium px-4 py-2.5"><?= e(t('الموديل')) ?></th>
                  <th class="text-start font-medium px-3 py-2.5"><?= e(t('عن طريق')) ?></th>
                  <th class="text-end font-medium px-3 py-2.5 whitespace-nowrap"><?= e(t('المدخلات / مليون')) ?></th>
                  <th class="text-end font-medium px-3 py-2.5 whitespace-nowrap"><?= e(t('المخرجات / مليون')) ?></th>
                  <th class="text-end font-medium px-3 py-2.5 whitespace-nowrap"><?= e(t('السؤال الواحد')) ?></th>
                  <?php foreach (ai_tasks() as $tk => $task): ?><th class="text-center font-medium px-3 py-2.5 whitespace-nowrap"><?= e($task['name']) ?></th><?php endforeach; ?>
                </tr>
              </thead>
              <tbody id="mdl-body">
                <tr><td colspan="<?= 5 + count(ai_tasks()) ?>" class="px-4 py-8 text-center text-sm text-ink-500" id="mdl-load" role="status"><?= e(t('جارٍ التحميل...')) ?></td></tr>
              </tbody>
            </table>
          </div>
          <p id="mdl-none" class="ds-state hidden"><?= e(t('لا يوجد موديل مطابق. غيّر البحث أو عوامل التصفية.')) ?></p>
          <div class="p-3 border-t border-ink-200 flex items-center justify-between text-xs text-ink-500">
            <span id="mdl-shown"></span>
            <button type="button" id="mdl-more" class="btn-ghost !py-1.5 !px-3 !text-xs hidden"><?= e(t('عرض المزيد')) ?></button>
          </div>
        </div>
        <?php endif; ?>
        <?php if ($catalog): ?>
        <dialog id="mdl-detail" aria-labelledby="mdld-name" class="w-[min(440px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40">
          <div class="flex items-center gap-3 px-5 h-14 border-b border-ink-200"><b id="mdld-name" class="flex-1 text-ink-900 truncate" dir="ltr"></b><button type="button" id="mdld-x" aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-lg text-ink-400 hover:text-ink-900 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
          <div class="p-5 space-y-4">
            <div class="text-xs text-ink-500" id="mdld-prov"></div>
            <div class="grid grid-cols-3 gap-2 text-center">
              <div class="rounded-xl bg-ink-50 p-2"><div class="text-[10px] text-ink-500"><?= e(t('المدخلات / مليون')) ?></div><div class="text-sm font-medium text-ink-900" id="mdld-in" dir="ltr"></div></div>
              <div class="rounded-xl bg-ink-50 p-2"><div class="text-[10px] text-ink-500"><?= e(t('المخرجات / مليون')) ?></div><div class="text-sm font-medium text-ink-900" id="mdld-out" dir="ltr"></div></div>
              <div class="rounded-xl bg-ink-50 p-2"><div class="text-[10px] text-ink-500"><?= e(t('السؤال الواحد')) ?></div><div class="text-sm font-medium text-ink-900" id="mdld-q" dir="ltr"></div></div>
            </div>
            <div><div class="text-xs font-medium text-ink-500 mb-2"><?= e(t('المهام التي يعمل عليها')) ?></div><div id="mdld-tasks" class="space-y-1"></div><p id="mdld-hint" class="text-[11px] text-amber-700 mt-2 hidden"><?= e(t('أوقف التشغيل التلقائي لتختار الموديلات بنفسك.')) ?></p></div>
          </div>
        </dialog>
        <?php endif; ?>
        <p class="text-xs text-ink-400"><?= e(t('الأسعار الرسمية لكل مزود، من كتالوج OpenRouter العام، وتتحدث كل 12 ساعة. OpenRouter محسوب مجانيًا لأنه يبدأ بالموديلات المجانية. الحصة المجانية في Gemini غير محسوبة.')) ?></p>
    <script<?= csp_nz() ?>>
    (function () {
      (function () {
        var ERR = <?= json_encode(t('تعذر الحفظ. تحقق من الاتصال وحاول مرة أخرى.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, chain = Promise.resolve();
        var body = document.getElementById('mdl-body'); if (!body) return;
        var rows = [], got = 0, LD = <?= json_encode([t('جارٍ التحميل...'), t('تعذّر تحميل القائمة.'), t('إعادة المحاولة')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, q = document.getElementById('mdl-q'), prov = '', limit = 50;
        var free = document.getElementById('mdl-free'), mine = document.getElementById('mdl-mine'), more = document.getElementById('mdl-more');
        // الصفوف تُجلب أول مرة يُفتح فيها التبويب
        function load() {
          if (got) return; got = 1; var box = document.getElementById('mdl-load'); if (box) box.textContent = LD[0];
          fetch('index.php?p=assistant&ajax=models', { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { if (!r.ok) throw 0; return r.text(); }).then(function (h) {
            if (h.indexOf('mdl-row') < 0 || h.indexOf('<html') > -1) throw 0;
            body.innerHTML = h; rows = [].slice.call(body.querySelectorAll('.mdl-row')); doSort(); apply(true);
          }).catch(function () { got = 0; if (!box) return; box.textContent = LD[1] + ' '; var b = document.createElement('button'); b.type = 'button'; b.className = 'link'; b.textContent = LD[2]; b.onclick = load; box.appendChild(b); });
        }
        document.addEventListener('ai-tab', function (e) { if (e.detail === 'models') load(); });
        function apply(reset) {
          if (!rows.length) return;
          if (reset) limit = 50;
          var term = q.value.trim().toLowerCase(), n = 0, shown = 0;
          var none = document.getElementById('mdl-none');
          rows.forEach(function (r) {
            var ok = (!prov || r.dataset.p === prov) && (!free.checked || r.dataset.free === '1') && (!mine.checked || r.dataset.mine === '1') && (!term || r.dataset.q.indexOf(term) > -1);
            if (ok) n++;
            var vis = ok && n <= limit; r.classList.toggle('hidden', !vis); if (vis) shown++;
          });
          document.getElementById('mdl-n').textContent = n;
          document.getElementById('mdl-shown').textContent = shown + ' / ' + n;
          more.classList.toggle('hidden', n <= limit); none.classList.toggle('hidden', n > 0);
        }
        q.addEventListener('input', function () { apply(true); });
        free.addEventListener('change', function () { apply(true); }); mine.addEventListener('change', function () { apply(true); });
        more.addEventListener('click', function () { limit += 100; apply(); });
        document.querySelectorAll('#mdl-prov [data-p]').forEach(function (b) { b.addEventListener('click', function () {
          prov = b.dataset.p; document.querySelectorAll('#mdl-prov .chip').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); }); apply(true); }); });
        var saved = document.getElementById('mdl-saved'), tmr;
        body.addEventListener('change', function (e) {
          var c = e.target.closest('.mdl-pick'); if (!c) return;
          var fd = new FormData(); fd.append('action', 'ai_pick'); fd.append('key', c.dataset.key); fd.append('task', c.dataset.task); fd.append('on', c.checked ? '1' : '0');
          var tr = c.closest('tr');
          chain = chain.then(function () { return fetch('index.php?p=assistant', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content } }); }) // بالترتيب: الأعداد المعروضة من آخر حفظ
            .then(function (r) { return r.json(); })
            .then(function (d) {
              if (!d.ok) throw new Error(d.error || ERR);
              var any = tr.querySelector('.mdl-pick:checked'); tr.dataset.mine = any ? '1' : '0'; tr.classList.toggle('bg-brand-50/40', !!any);
              Object.keys(d.count).forEach(function (k) { var el = document.querySelector('[data-count=' + k + ']'); if (el) el.textContent = el.textContent.replace(/\d+/, d.count[k]); });
              saved.classList.remove('opacity-0'); clearTimeout(tmr); tmr = setTimeout(function () { saved.classList.add('opacity-0'); }, 1500);
            })
            .catch(function (x) { c.checked = !c.checked; fxToast(x instanceof SyntaxError || x instanceof TypeError ? ERR : x.message, 'error'); });
        });
        // فرز
        var sortSel = document.getElementById('mdl-sort');
        function doSort() { var v = sortSel.value; rows.sort(function (a, b) { if (v === 'name') return (a.dataset.name || '').localeCompare(b.dataset.name || ''); var d = parseFloat(a.dataset.cost || 0) - parseFloat(b.dataset.cost || 0); return v === 'costd' ? -d : d; }); rows.forEach(function (r) { body.appendChild(r); }); }
        sortSel.addEventListener('change', function () { doSort(); apply(true); });
        // نافذة تفاصيل الموديل
        var dlg = document.getElementById('mdl-detail');
        if (dlg) {
          var tasksBox = document.getElementById('mdld-tasks');
          body.addEventListener('click', function (e) {
            var inf = e.target.closest('.mdl-info'); if (!inf) return; var tr = inf.closest('tr');
            document.getElementById('mdld-name').textContent = inf.textContent;
            document.getElementById('mdld-prov').textContent = tr.dataset.prov || '';
            document.getElementById('mdld-in').textContent = tr.dataset.in || '-';
            document.getElementById('mdld-out').textContent = tr.dataset.out || '-';
            document.getElementById('mdld-q').textContent = tr.dataset.qcost || '';
            var picks = [].slice.call(tr.querySelectorAll('.mdl-pick')); var disabled = picks.length && picks[0].disabled;
            document.getElementById('mdld-hint').classList.toggle('hidden', !disabled);
            tasksBox.innerHTML = '';
            picks.forEach(function (p) {
              var lab = (p.getAttribute('aria-label') || '').split(' · ')[0];
              var l = document.createElement('label'); l.className = 'flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 ' + (p.disabled ? 'opacity-60' : 'hover:bg-ink-50 cursor-pointer');
              var sp = document.createElement('span'); sp.className = 'text-sm text-ink-700'; sp.textContent = lab;
              var cb = document.createElement('input'); cb.type = 'checkbox'; cb.className = 'w-4 h-4'; cb.checked = p.checked; cb.disabled = p.disabled;
              cb.addEventListener('change', function () { p.checked = cb.checked; p.dispatchEvent(new Event('change', { bubbles: true })); });
              l.appendChild(sp); l.appendChild(cb); tasksBox.appendChild(l);
            });
            if (dlg.showModal) dlg.showModal();
          });
          document.getElementById('mdld-x').addEventListener('click', function () { dlg.close(); });
          dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
        }
        apply(true);
      })();
    })();
    </script>
    <?php endif; ?>
    <?php
}

/** حفظ تفعيل/إيقاف ميزة (JSON) */
function ai_feature_post(): void
{
    header('Content-Type: application/json; charset=utf-8');
    if (!is_ws_owner()) { http_response_code(403); exit(json_encode(['error' => t('هذا الإعداد متاح لمالك الشركة فقط.')], JSON_UNESCAPED_UNICODE)); }
    $keys = array_values(array_intersect((array)($_POST['keys'] ?? []), ai_feature_keys()));
    if (!$keys) { http_response_code(400); exit(json_encode(['error' => t('طلب غير صحيح.')], JSON_UNESCAPED_UNICODE)); }
    $on = ($_POST['on'] ?? '') === '1';
    $off = setting_json_edit('ai_off_' . (int)ws('id'), function ($o) use ($on, $keys) { return $on ? array_values(array_diff($o, $keys)) : array_values(array_unique(array_merge($o, $keys))); });
    log_activity($on ? 'ai.feature_on' : 'ai.feature_off', implode('، ', array_slice($keys, 0, 6)) . (count($keys) > 6 ? ' +' . (count($keys) - 6) : ''));
    exit(json_encode(['ok' => true, 'off' => count($off)]));
}

/** تبويب الميزات: كل ميزة ليها مفتاح تشغيل */
function ai_features_render(): void
{
    $owner = is_ws_owner();
    $off = ai_disabled();
    $groups = [];
    $tasks = ai_tasks();
    foreach (ai_special_features() as $k => [$l, $d]) $groups[t('ميزات أساسية')][$k] = [$l, $d];
    foreach (ai_presets() as $k => $p) $groups[t('أوامر على خانات النص') . ' · ' . ($tasks[$p['group']]['name'] ?? $p['group'])][$k] = [$p['label'], ''];
    foreach (ai_insights() as $k => $i) $groups[t('تحليلات من بياناتك') . ' · ' . ($tasks[$i['group']]['name'] ?? $i['group'])][$k] = [$i['label'], ''];
    $total = 0; foreach ($groups as $g) $total += count($g);
    ?>
    <div class="card p-5 mb-4 flex flex-wrap items-center gap-4">
      <div class="flex-1 min-w-[240px]">
        <h3 class="font-semibold text-ink-900"><?= e(t('تفعيل وإيقاف الميزات')) ?></h3>
        <p class="text-sm text-ink-500 mt-0.5"><?= e(t('أوقف أي ميزة لا تحتاجها: تختفي من المنصة كلها ولا تستهلك أي رصيد.')) ?></p>
      </div>
      <div class="text-sm"><b class="text-ink-900" id="ft-on"><?= $total - count(array_intersect($off, array_merge(...array_map('array_keys', array_values($groups))))) ?></b> <span class="text-ink-500">/ <?= $total ?> <?= e(t('مفعّلة')) ?></span></div>
      <input id="ft-q" type="search" aria-label="<?= e(t('ابحث عن ميزة...')) ?>" class="input !mt-0 !w-64" placeholder="<?= e(t('ابحث عن ميزة...')) ?>">
      <?php if (!$owner): ?><p class="w-full text-xs text-amber-700"><?= e(t('هذا الإعداد متاح لمالك الشركة فقط.')) ?></p><?php endif; ?>
    </div>
    <div class="grid lg:grid-cols-2 gap-4" id="ft">
      <?php foreach ($groups as $gname => $items): $gOn = count(array_diff(array_keys($items), $off)); ?>
      <div class="card overflow-hidden ft-group">
        <div class="flex items-center justify-between gap-2 px-4 py-3 bg-ink-50 border-b border-ink-200">
          <b class="text-sm text-ink-900"><?= e($gname) ?> <span class="text-ink-400 font-normal ft-count"><?= $gOn ?>/<?= count($items) ?></span></b>
          <?php if ($owner): ?><span class="flex gap-1 text-xs"><button type="button" class="ft-all link" data-on="1"><?= e(t('تفعيل الكل')) ?></button><span class="text-ink-300">|</span><button type="button" class="ft-all link !text-ink-500" data-on="0"><?= e(t('إيقاف الكل')) ?></button></span><?php endif; ?>
        </div>
        <?php foreach ($items as $k => [$l, $d]): $on = !in_array($k, $off, true); ?>
          <label class="ft-item flex items-center gap-3 px-4 py-2.5 border-b border-ink-100 last:border-0 hover:bg-ink-50/60 <?= $owner ? 'cursor-pointer' : '' ?>" data-q="<?= e(mb_strtolower($l . ' ' . $d)) ?>">
            <span class="flex-1 min-w-0"><span class="block text-sm text-ink-800"><?= e($l) ?></span><?php if ($d): ?><span class="block text-xs text-ink-500"><?= e($d) ?></span><?php endif; ?></span>
            <input type="checkbox" role="switch" class="ft-box sr-only peer" data-k="<?= e($k) ?>" <?= $on ? 'checked' : '' ?> <?= $owner ? '' : 'disabled' ?>>
            <span class="relative inline-flex w-10 h-6 shrink-0 rounded-full bg-ink-300 peer-checked:bg-lime-500 transition peer-disabled:opacity-50 after:absolute after:top-0.5 after:start-0.5 after:w-5 after:h-5 after:rounded-full after:bg-[#fff] after:shadow after:transition-transform peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span>
          </label>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <script<?= csp_nz() ?>>
    (function () {
      var ERR = <?= json_encode(t('تعذر الحفظ. تحقق من الاتصال وحاول مرة أخرى.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, NONE = <?= json_encode(t('لا توجد ميزة بهذا الاسم.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, OFFQ = <?= json_encode(t('إيقاف %s ميزة؟ ستختفي من المنصة لكل الفريق.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, chain = Promise.resolve();
      var root = document.getElementById('ft'), csrf = document.querySelector('meta[name=csrf-token]').content;
      function count() {
        var on = 0; root.querySelectorAll('.ft-group').forEach(function (g) { var b = g.querySelectorAll('.ft-box'), c = g.querySelectorAll('.ft-box:checked').length; on += c; g.querySelector('.ft-count').textContent = c + '/' + b.length; });
        document.getElementById('ft-on').textContent = on;
      }
      function save(keys, on, boxes) {
        var fd = new FormData(); fd.append('action', 'ai_feature'); fd.append('on', on ? '1' : '0'); keys.forEach(function (k) { fd.append('keys[]', k); });
        chain = chain.then(function () { return fetch('index.php?p=assistant', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf } }); }).then(function (r) { return r.json(); })
          .then(function (d) { if (!d.ok) throw new Error(d.error || ERR); count(); })
          .catch(function (x) { boxes.forEach(function (b) { b.checked = !on; }); count(); fxToast(x instanceof SyntaxError || x instanceof TypeError ? ERR : x.message, 'error'); });
      }
      root.addEventListener('change', function (e) { var b = e.target.closest('.ft-box'); if (b) save([b.dataset.k], b.checked, [b]); });
      root.addEventListener('click', function (e) {
        var a = e.target.closest('.ft-all'); if (!a) return; var on = a.dataset.on === '1';
        var boxes = [].slice.call(a.closest('.ft-group').querySelectorAll('.ft-box')).filter(function (b) { return b.checked !== on; });
        if (!boxes.length) return;
        var apply = function () { boxes.forEach(function (b) { b.checked = on; }); save(boxes.map(function (b) { return b.dataset.k; }), on, boxes); };
        // إيقاف مجموعة كاملة إجراء مؤثّر: نستأذن أولًا
        if (!on) { fxAsk(OFFQ.replace('%s', boxes.length), { danger: true }).then(function (ok) { if (ok) apply(); }); }
        else apply();
      });
      document.getElementById('ft-q').addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        root.querySelectorAll('.ft-item').forEach(function (i) { i.classList.toggle('hidden', !!q && i.dataset.q.indexOf(q) < 0); });
        root.querySelectorAll('.ft-group').forEach(function (g) { g.classList.toggle('hidden', !g.querySelector('.ft-item:not(.hidden)')); });
        var em = document.getElementById('ft-empty');
        if (!em) { em = document.createElement('p'); em.id = 'ft-empty'; em.className = 'text-sm text-ink-500 text-center py-8 lg:col-span-2'; em.textContent = NONE; root.appendChild(em); }
        em.classList.toggle('hidden', !q || !!root.querySelector('.ft-group:not(.hidden)'));
      });
    })();
    </script>
    <?php
}
