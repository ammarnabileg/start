<?php
/** الإعداد الموصى به للموديلات: أحدث موديل مناسب لكل مهمة مما هو متاح للشركة الآن، ومعه بديل من مزوّد آخر */
const AI_BEST = [
    'strong' => ['~^(?:anthropic/)?claude-sonnet-(\d+)(?:[.-](\d{1,2}))?$~', '~^(?:openai/)?gpt-(\d+)(?:\.(\d+))?-sol$~', '~^(?:google/)?gemini-(\d+)(?:\.(\d+))?-flash$~'],
    'fast' => ['~^(?:anthropic/)?claude-haiku-(\d+)(?:[.-](\d{1,2}))?$~', '~^(?:openai/)?gpt-(\d+)(?:\.(\d+))?-luna$~', '~^(?:google/)?gemini-(\d+)(?:\.(\d+))?-flash-lite$~'],
];
/** ما يقرؤه العميل أو يُبنى عليه قرار: القوي. والقصير المتكرر: السريع */
function ai_best_kind(string $task): string { return in_array($task, ['assistant', 'compose'], true) ? 'strong' : 'fast'; }

/** أحدث صف في الكتالوج يطابق العائلة. عند تساوي الإصدار: الأرخص ثم الاتصال المباشر (ترتيب الكتالوج نفسه) */
function ai_best_find(array $catalog, string $rx): ?array
{
    $top = null; $v = [-1, -1];
    foreach ($catalog as $r) if ($r['cost'] !== null && preg_match($rx, (string)$r['model'], $m) && ($x = [(int)$m[1], (int)($m[2] ?? 0)]) > $v) { $v = $x; $top = $r; }
    return $top;
}

/** لكل مهمة: [الأساسي، ثم البديل إن وُجد]. البديل لا يسبق الأساسي في ترتيب التشغيل (الأرخص أولًا) */
function ai_best_plan(?array $catalog = null): array
{
    $catalog = $catalog ?? ai_catalog(); $pos = array_flip(array_column($catalog, 'key')); $kind = [];
    foreach (AI_BEST as $k => $rxs) { $l = [];
        foreach ($rxs as $rx) { $r = ai_best_find($catalog, $rx); if ($r && (!$l || (count($l) < 2 && $pos[$r['key']] > $pos[$l[0]['key']]))) $l[] = $r; }
        $kind[$k] = $l; }
    $o = []; foreach (array_keys(ai_tasks()) as $t) if ($l = $kind[ai_best_kind($t)] ?: $kind['fast'] ?: $kind['strong']) $o[$t] = $l;
    return $o;
}

function ai_best_picks(array $plan): array { $p = []; foreach ($plan as $t => $l) foreach ($l as $r) $p[$r['key']][] = $t; return $p; }

function ai_best_same(array $a, array $b): bool
{
    foreach ([&$a, &$b] as &$x) { foreach ($x as &$l) { $l = array_values(array_unique((array)$l)); sort($l); } unset($l); ksort($x); } unset($x);
    return $a === $b;
}

/** يطبّق الإعداد ويحفظ ما كان قبله، أو يعيد ما كان */
function ai_best_post(string $action): array
{
    $wid = (int)ws('id'); $k = 'ai_best_prev_' . $wid;
    if ($action === 'ai_best_undo') {
        $o = json_decode((string)setting($k, ''), true); if (!is_array($o)) return ['info', t('لا يوجد إعداد سابق للرجوع إليه.')];
        setting_json_edit('ai_picks_' . $wid, function () use ($o) { return (array)($o['picks'] ?? []); }); save_setting('ai_mode_' . $wid, ($o['mode'] ?? '') === 'manual' ? 'manual' : 'auto'); save_setting($k, '');
        log_activity('ai.models', t('الرجوع إلى الإعداد السابق')); return ['success', t('عاد إعداد الموديلات كما كان.')];
    }
    $plan = ai_best_plan(); if (!$plan) return ['error', t('لا يوجد بين الموديلات المتاحة ما يناسب الإعداد الموصى به.')];
    $new = ai_best_picks($plan); $old = ['mode' => ai_mode($wid), 'picks' => ai_picks($wid)];
    if ($old['mode'] === 'manual' && ai_best_same($old['picks'], $new)) return ['info', t('الموديلات مضبوطة على الأحدث بالفعل.')];
    save_setting($k, json_encode($old, JSON_UNESCAPED_UNICODE)); setting_json_edit('ai_picks_' . $wid, function () use ($new) { return $new; }); save_setting('ai_mode_' . $wid, 'manual');
    log_activity('ai.models', t('الإعداد الموصى به')); return ['success', t('تم الضبط: كل مهمة تعمل الآن بأحدث موديل مناسب لها.')];
}

function ai_best_card(bool $owner): void
{
    $plan = ai_best_plan(); if (!$plan) return; $wid = (int)ws('id'); $reg = connector_registry(); $on = ai_mode() === 'manual' && ai_best_same(ai_picks(), ai_best_picks($plan)); $prev = (string)setting('ai_best_prev_' . $wid, '') !== '';
    $g = []; foreach ($plan as $t => $l) { $g[$l[0]['key']]['r'] = $l; $g[$l[0]['key']]['t'][] = ai_tasks()[$t]['name']; } ?>
        <div class="card p-5 sm:p-6" id="ai-best">
          <div class="flex flex-wrap items-start gap-4">
            <div class="flex-1 min-w-[240px]">
              <div class="flex items-center gap-2 flex-wrap"><h3 class="font-semibold text-ink-900"><?= e(t('الإعداد الموصى به')) ?></h3><?php if ($on): ?><span class="badge badge-green"><?= e(t('مضبوط على الأحدث')) ?></span><?php endif; ?></div>
              <p class="text-sm text-ink-500 mt-1"><?= e(t('الموديل القوي لما يحتاج فهمًا وكتابة، والسريع الرخيص لما يتكرر كثيرًا. يُختار دائمًا أحدث إصدار متاح لحساباتك.')) ?></p>
            </div>
            <div class="flex flex-wrap gap-2">
              <?php if ($prev): ?><form method="post" data-fx-reload><?= csrf_field() ?><input type="hidden" name="back" value="models"><input type="hidden" name="action" value="ai_best_undo"><button class="btn-ghost" <?= $owner ? '' : 'disabled' ?>><?= e(t('إعدادي السابق')) ?></button></form><?php endif; ?>
              <?php if (!$on): ?><form method="post" data-fx-reload title="<?= $owner ? '' : e(t('هذا الإعداد متاح لمالك الشركة فقط.')) ?>"><?= csrf_field() ?><input type="hidden" name="back" value="models"><input type="hidden" name="action" value="ai_best"><button class="btn-primary" <?= $owner ? '' : 'disabled' ?>><?= e(t('تطبيق الإعداد')) ?></button></form><?php endif; ?>
            </div>
          </div>
          <ul class="mt-4 divide-y divide-ink-100 border-t border-ink-100">
            <?php foreach ($g as $x): $r = $x['r'][0]; ?>
            <li class="py-3 flex flex-wrap items-center gap-x-4 gap-y-1">
              <span class="flex items-center gap-2 min-w-0"><?= connector_logo($reg[$r['provider']], 'w-6 h-6 text-[9px] !rounded-md') ?><b class="text-sm text-ink-900 truncate" dir="ltr"><?= e($r['name']) ?></b></span>
              <span class="text-xs text-ink-500 flex-1 min-w-[200px]"><?= e(implode(lang() === 'ar' ? '، ' : ', ', $x['t'])) ?></span>
              <span class="text-xs text-ink-600"><?= e(t('السؤال')) ?> <bdi dir="ltr">≈ <?= e(ai_fmt_cost($r['cost'])) ?></bdi></span>
              <?php if (isset($x['r'][1])): ?><span class="text-xs text-ink-500"><?= e(t('البديل:')) ?> <bdi dir="ltr"><?= e($x['r'][1]['name']) ?></bdi></span><?php endif; ?>
            </li>
            <?php endforeach; ?>
          </ul>
        </div>
<?php }

/** يسأل أحدث موديل من نوع معيّن مباشرة، بلا المرور على الموديلات المجانية أولًا. يحترم الاختيار اليدوي والمستوى المجاني */
function ai_best_chat(string $kind, array $messages, int $max, string $task): array
{
    $l = [];
    if (ai_mode() !== 'manual') {
        $by = []; foreach (ai_connections() as $c) if (!isset($by[$c['provider']]) && ($c['provider'] !== 'openrouter' || ($c['settings']['tier'] ?? 'cheap') !== 'free')) $by[$c['provider']] = $c;
        $cat = array_values(array_filter(ai_catalog(), function ($r) use ($by) { return isset($by[$r['provider']]); }));
        foreach (AI_BEST[$kind] as $rx) if (($r = ai_best_find($cat, $rx)) && count($l) < 2) { $c = $by[$r['provider']]; $c['settings'][$r['provider'] === 'openrouter' ? 'or_model' : 'model'] = $r['model']; $l[] = $c; }
    }
    foreach ($l as $c) try {
        ai_budget_guard((int)ws('id')); $r = $c['provider'] === 'openrouter' ? ai_chat_openrouter($c, $messages, $max) : ai_chat_direct($c, $messages, $max); if (trim((string)$r['text']) === '') continue;
        $r['provider'] = $c['provider']; $r['cost'] = ai_log_usage((int)ws('id'), $task, $c['provider'], (string)$r['model'], (array)($r['usage'] ?? [])); return $r;
    } catch (AiException $e) { if ($e->getCode() === 402 && ai_budget((int)ws('id')) > 0 && ai_month_spend((int)ws('id')) >= ai_budget((int)ws('id'))) throw $e; error_log('ai_best_chat ' . $c['provider'] . ': ' . mb_substr($e->getMessage(), 0, 160)); }
    return ai_chat($messages, $max, $task);
}
