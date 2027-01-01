<?php
/** رابط من شركة أخرى: فُتح منشور أو محادثة لحساب غير مربوط بالشركة المفتوحة الآن */
/** null: الحساب مربوط بهذه الشركة. وإلا ['ws' => شركة أخرى للعضو نفسه مربوط بها الحساب، أو null] */
function away_find(Zernio $z, string $acc): ?array
{
    try {
        $l = ip_accounts($z); foreach ($l as $a) if ((string)$a['_id'] === $acc) return null;
        $mine = []; foreach (user_workspaces() as $w) if ((int)$w['id'] !== (int)ws('id') && ws_access_state($w)['ok']) $mine[(int)$w['id']] = $w;
        if ($mine) {
            $q = db()->prepare('SELECT workspace_id FROM acc_health WHERE acc_id = ? AND workspace_id IN (' . implode(',', array_keys($mine)) . ') ORDER BY id DESC LIMIT 1'); $q->execute([$acc]);
            if ($id = (int)$q->fetchColumn()) return ['ws' => $mine[$id]];
        }
    } catch (Throwable $e) { error_log('away: ' . $e->getMessage()); }
    return ['ws' => null];
}
/** @param array $q وجهة العودة بعد الانتقال: to وpost أو c، وa */
function away_box(array $x, array $q, string $list): void
{
    $w = $x['ws']; $msg = !empty($q['c']); $wn = $w ? preg_replace('/^شركة\s+(?=\S)/u', '', (string)$w['name']) : '';  /* لا «شركة شركة» */ ?>
    <div class="ds-state !border-0" role="alert"><div class="ds-state-ico"><?= ui_icon($w ? 'building' : 'alert', 'w-6 h-6') ?></div>
      <div class="ds-state-title"><?= e($w ? ($msg ? t('هذه المحادثة من شركة %s', $wn) : t('هذا المنشور من شركة %s', $wn)) : t('الحساب غير مربوط بهذه الشركة')) ?></div>
      <div class="ds-state-text"><?= e($w ? t('الشركة المفتوحة الآن هي %s. انتقل إلى الشركة الأخرى لعرضها، أو تابع هنا.', (string)ws('name')) : t('الرابط لحساب غير مربوط بشركة %s، أو أُزيل ربطه منها.', (string)ws('name'))) ?></div>
      <div class="ds-state-actions flex-wrap">
        <?php if ($w): ?><form method="post" data-no-ajax action="<?= e(url('switch')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><?php foreach ($q as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?><button class="btn-primary !py-1.5 !text-xs"><?= e(t('الانتقال إلى %s', $w['name'])) ?></button></form><?php endif; ?>
        <a class="<?= $w ? 'btn-ghost' : 'btn-primary' ?> !py-1.5 !text-xs" href="<?= e($list) ?>"><?= e($msg ? t('محادثات هذه الشركة') : t('منشورات هذه الشركة')) ?></a>
      </div></div>
    <?php
}
/** بعد تغيير الشركة: المنشور أو المحادثة نفسها، ولا وجهة غيرهما */
function away_to(array $p): string
{
    $to = $p['to'] ?? ''; $k = ['comments' => 'post', 'inbox' => 'c'][is_string($to) ? $to : ''] ?? ''; $v = $k !== '' ? ($p[$k] ?? '') : ''; $a = $p['a'] ?? '';
    return is_string($v) && is_string($a) && $v !== '' && strlen($v) <= 300 && preg_match('/^[\w.-]{1,64}$/', $a) ? url($to, [$k => $v, 'a' => $a]) : '';
}
