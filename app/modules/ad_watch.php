<?php
/* حالة ربط حسابات الإعلانات، وما تغيّر منذ آخر زيارة، وإنفاق بلا نتيجة، وتجميع الإعلانات بالصورة أو النص */

/** حالة حساب إعلانات بكلام واضح: [مستوى 0 سليم، 1 تنبيه، 2 متوقف؛ الحالة؛ ما العمل] */
function adw_state(array $a): array
{
    $s = $a['accountStatus'] ?? null; $bill = (string)($a['billingStatus'] ?? ''); $w = trim((string)($a['unusableReason'] ?? ''));
    $np = t('الإعلانات الحالية مستمرة، لكن لن تُقبل إعلانات جديدة حتى تضيف وسيلة دفع.'); $ap = strtoupper(is_string($a['approvalStatus'] ?? null) ? $a['approvalStatus'] : '');
    if (is_int($s) || is_string($s) && ctype_digit($s)) {
        $m = [2 => [2, t('معطّل من المنصة'), t('راجع سبب التعطيل واطلب المراجعة من مدير الإعلانات.')], 3 => [1, t('عليه رصيد غير مسدد'), $bill === 'missing' ? $np : t('ما زال يعرض الإعلانات. سدّد الرصيد حتى لا يتوقف.')], 7 => [2, t('قيد مراجعة المنصة'), t('انتظر نتيجة المراجعة.')],
            8 => [2, t('متوقف حتى تسديد الرصيد'), t('سدّد الرصيد المستحق ليعود الحساب للعمل.')], 9 => [1, t('في مهلة سداد'), $bill === 'missing' ? $np : t('ما زال يعمل، لكن سدّد قبل انتهاء المهلة.')], 100 => [2, t('سيُغلق قريبًا'), ''], 101 => [2, t('مغلق'), '']][(int)$s] ?? null;
        if ($m) return $m;
    }
    if ($ap === 'PENDING') return [1, t('قيد موافقة المنصة'), '']; if ($ap === 'REJECTED') return [2, t('رفضته المنصة'), $w];
    if (!ads_account_usable($a)) return [2, t('لا يستطيع عرض الإعلانات الآن'), $w];
    if ($bill === 'missing') return [1, t('لا توجد وسيلة دفع'), t('أضف وسيلة دفع في مدير الإعلانات قبل إطلاق حملة.')];
    return [0, t('يعمل'), ''];
}

/** آخر وصول لأرقام كل حساب، بطلب واحد لكل حساب عند فتح النافذة فقط: acc => وقت أو 0 (لا إعلانات)؛ الغائب لم نعرفه */
function adw_syncs(Zernio $z): array
{
    $ok = ads_allowed_ids($z); $o = []; $n = 0; $t0 = microtime(true);
    foreach (ads_connections($z) as $c) {
        try { $l = ads_ad_accounts($z, (string)$c['_id']); } catch (ZernioException $e) { continue; }
        foreach ($l as $a) {
            $id = (string)($a['id'] ?? ''); if ($id === '' || isset($o[$id]) || $ok !== null && !in_array($id, $ok, true)) continue;
            if ($n++ >= 20 || microtime(true) - $t0 > 20) return $o;
            try { $r = $z->request('GET', '/v1/ads', ['adAccountId' => $id, 'limit' => 100, 'source' => 'all', 'includeMetrics' => 'false', 'profileId' => zernio_profile()]); } catch (ZernioException $e) { continue; }
            $o[$id] = 0; foreach ((array)($r['ads'] ?? []) as $x) $o[$id] = max($o[$id], (int)strtotime((string)($x['lastSyncedAt'] ?? '')));
        }
    }
    return $o;
}

/** نافذة حالة الربط */
function adw_dialog(array $rows, callable $q): void
{ ?>
  <dialog id="adw" class="af-dlg" aria-labelledby="adw-t"><div class="af-form">
    <header class="af-head"><div><b id="adw-t"><?= e(t('حالة ربط الحسابات')) ?></b><small><?= e(t('حالة كل حساب إعلانات، ومتى وصلت أرقامه آخر مرة.')) ?></small></div><button type="button" class="af-x" onclick="this.closest('dialog').close()" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></header>
    <div class="af-body adw-b"><?php foreach ($rows as $r): $c = $r['conn']; $pf = (string)($c['platform'] ?? ''); ?>
      <section><h3><?= platform_icon($pf, 'w-5 h-5') ?><bdi><?= e((string)($c['displayName'] ?? $c['username'] ?? ads_platform_label($pf))) ?></bdi></h3>
        <?php if ($r['error']): ?><p class="adw-s l2"><?= ui_icon('alert', 'w-4 h-4') ?><?= e($r['error']) ?></p><?php elseif (!$r['accounts']): ?><p class="adw-s"><?= e(t('لا توجد حسابات إعلانات في هذا الاتصال.')) ?></p><?php endif; ?>
        <?php foreach ($r['accounts'] as $a): [$lv, $st, $do] = adw_state($a); ?><div class="adw-a"><div class="min-w-0"><b dir="auto"><?= e((string)($a['name'] ?? $a['id'] ?? '')) ?></b><small data-adw="<?= e((string)($a['id'] ?? '')) ?>"></small>
          <?php if (is_numeric($a['balance'] ?? null)): ?><small><?= e(t('الرصيد')) ?>: <bdi dir="ltr"><?= e(ads_money((float)$a['balance'], (string)($a['currency'] ?? '') ?: null)) ?></bdi></small><?php endif; if ($do !== ''): ?><small dir="auto"><?= e($do) ?></small><?php endif; ?></div><span class="adw-s l<?= $lv ?>"><?= ui_icon($lv ? 'alert' : 'check', 'w-4 h-4') ?><?= e($st) ?></span></div><?php endforeach; ?></section><?php endforeach; ?></div>
    <footer class="af-foot"><span class="af-n"></span><a class="btn-ghost" href="<?= e(url('accounts')) ?>"><?= e(t('إدارة الحسابات')) ?></a><a class="btn-primary" href="<?= e($q(['refresh' => 1])) ?>"><?= e(t('تحديث الآن')) ?></a></footer></div></dialog>
<?php }

/** ما تغيّر منذ آخر زيارة لهذا العضو. ما لم يُعرض الآن (تصفية أو فترة أخرى) تبقى حالته المحفوظة، فيظهر تغيّره حين يُعرض. زيارتان بينهما أقل من نصف ساعة تُعدّان واحدة */
function adw_since(array $all): ?array
{
    $k = 'ads_seen_' . (int)ws('id') . '_' . (int)($_SESSION['uid'] ?? 0); $v = json_decode((string)setting($k, ''), true) ?: []; $now = time(); $cur = [];
    foreach ($all as $c) { $id = (string)($c['platformCampaignId'] ?? ''); $b = $c['campaignBudget'] ?? $c['budget'] ?? null; if ($id !== '') $cur[($c['platform'] ?? '') . '|' . $id] = [strtolower((string)($c['status'] ?? '')), $b ? round((float)($b['amount'] ?? 0), 2) . '|' . ($b['type'] ?? 'daily') : '']; }
    if (!empty($v['c']) && $now - (int)($v['ct'] ?? 0) > 1800) { $v['b'] = $v['c']; $v['bt'] = $v['ct']; }
    if ($cur) { $w = ['b' => $v['b'] ?? null, 'bt' => $v['bt'] ?? 0, 'ct' => $now, 'c' => array_slice($cur + (array)($v['c'] ?? []), 0, 800, true)]; try { save_setting($k, json_encode($w, JSON_UNESCAPED_UNICODE)); } catch (Throwable $e) {} }
    if (empty($v['b'])) return null; $o = ['at' => (int)$v['bt'], 'g' => []];
    foreach ($all as $c) {
        $key = ($c['platform'] ?? '') . '|' . ($c['platformCampaignId'] ?? ''); $n = $cur[$key] ?? null; if (!$n) continue; $old = $v['b'][$key] ?? null;
        if (!$old) { if ((int)strtotime((string)($c['earliestAd'] ?? '')) > (int)$v['bt']) $o['g']['new'][] = $c; continue; } // حملة لم تكن في فترة الزيارة السابقة ليست جديدة
        if ($old[0] !== $n[0]) $o['g'][in_array($n[0], ['rejected', 'error', 'active', 'paused', 'completed'], true) ? $n[0] : 'other'][] = $c;
        if ($old[1] !== $n[1] && $old[1] !== '' && $n[1] !== '') $o['g']['budget'][] = $c;
    }
    return $o['g'] ? $o : null;
}

function adw_since_html(?array $s, callable $href): string
{
    if (!$s) return ''; $w = ['rejected' => t('رُفضت'), 'error' => t('ظهر بها خطأ'), 'paused' => t('توقفت'), 'completed' => t('انتهت'), 'active' => t('بدأت تعمل'), 'new' => t('جديدة'), 'budget' => t('تغيّرت ميزانيتها'), 'other' => t('تغيّرت حالتها')]; $p = [];
    foreach ($w as $k => $l) if (!empty($s['g'][$k])) { $x = $s['g'][$k]; $n = array_map(function ($c) use ($href) { return '<a class="link" href="' . e($href($c)) . '"><bdi>' . e((string)(($c['campaignName'] ?? '') ?: ($c['platformCampaignId'] ?? ''))) . '</bdi></a>'; }, array_slice($x, 0, 2));
        $p[] = '<span class="adw-g' . (in_array($k, ['rejected', 'error'], true) ? ' bad' : '') . '"><b>' . e($l) . ':</b> ' . implode(e(t('، ')), $n) . (count($x) > 2 ? ' ' . e(t('و%s غيرها', count($x) - 2)) : '') . '</span>'; }
    return '<p class="adw-since" role="status">' . ui_icon('clock', 'w-4 h-4') . '<span>' . e(t('منذ آخر زيارة لك (%s)', fmt_date('@' . $s['at'], 'j/n H:i'))) . '</span>' . implode('', $p) . '</p>';
}

/** إعلان أنفق ما يكفي بلا نتيجة: نص السبب، أو '' . المقارنة بالإعلانات ذات الهدف والمنصة والعملة نفسها
 *  @param array $rows صفوف ad_gallery_row @return array فهرس الصف => السبب */
function adw_waste(array $rows): array
{
    $key = function ($r) { return ads_family($r['pf']) . '|' . $r['cur'] . '|' . $r['goal'] . '|' . (int)$r['isE']; }; $V = function ($r) { return $r['isE'] ? max($r['eng'], $r['res']) : $r['conv']; }; $A = []; $o = [];
    foreach ($rows as $r) { $k = $key($r); $A[$k] = $A[$k] ?? [0.0, 0.0]; if ($V($r) > 0) { $A[$k][0] += $r['spend']; $A[$k][1] += $V($r); } }
    foreach ($rows as $i => $r) {
        if ($r['spend'] <= 0 || $r['g'] === 'aware') continue; $m = $r['cur'] ?: null;
        if ($r['g'] === 'result') {
            if ($V($r) > 0) continue; [$s, $c] = $A[$key($r)];
            if ($r['isE']) { if ($r['imp'] >= 1000) $o[$i] = t('لا تفاعل بعد %s ظهور. جرّب صورة أو نصًّا مختلفًا.', ads_num($r['imp'])); } // حملة التفاعل تُقاس بالتفاعل لا بالتحويل
            elseif ($c > 0) { $avg = $s / $c; if ($r['spend'] >= 2 * $avg) $o[$i] = t('لا تحويل، بينما تكلفة التحويل في إعلاناتك المشابهة %s.', ads_money($avg, $m)); }
            elseif (!$r['res'] && $r['imp'] >= 1000) $o[$i] = t('لا نتيجة بعد %s ظهور. راجع تتبع النتائج أولًا.', ads_num($r['imp']));
        } elseif (!$r['clicks'] && !$r['res'] && $r['imp'] >= 1000) $o[$i] = t('لا نقرة بعد %s ظهور. جرّب صورة أو عنوانًا مختلفًا.', ads_num($r['imp']));
    }
    return $o;
}

/** تجميع الإعلانات التي تتشارك الصورة أو النص، داخل المنصة والعملة نفسها */
function adw_group(array $rows, string $by): array
{
    $G = [];
    foreach ($rows as $r) {
        if ($by === 'img') $k = $r['vid'] !== '' ? 'v' . $r['vid'] : ($r['img'] !== '' ? strtok($r['img'], '?') . (preg_match('~[?&](?:id|hash|asset_id)=([\w-]+)~', $r['img'], $m) ? $m[1] : '') : ''); // توقيع الرابط يتغير والمسار ثابت
        else $k = mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $r['head'] . ' ' . $r['body'])));
        if ($k === '') continue; $k = md5(ads_family($r['pf']) . '|' . $r['cur'] . '|' . $k);
        if (!isset($G[$k])) { $G[$k] = $r; $G[$k]['n'] = 0; $G[$k]['cs'] = []; foreach (['spend', 'imp', 'clicks', 'conv', 'eng'] as $f) $G[$k][$f] = 0; }
        foreach (['spend', 'imp', 'clicks', 'conv', 'eng'] as $f) $G[$k][$f] += $r[$f]; $G[$k]['n']++; if ($G[$k]['img'] === '') $G[$k]['img'] = $r['img'];
        $G[$k]['cs'][$r['pf'] . '|' . $r['cid']] = [$r['cid'], $r['pf'], $r['cn'] !== '' ? $r['cn'] : $r['cid']];
    }
    foreach ($G as &$g) { $g['kind'] = $g['conv'] > 0 ? 'conversions' : ($g['eng'] > 0 ? 'engagement' : 'conversions'); $g['res'] = $g['conv'] ?: $g['eng']; $g['ctr'] = $g['imp'] > 0 ? $g['clicks'] / $g['imp'] * 100 : 0.0; $g['cpr'] = $g['res'] > 0 ? $g['spend'] / $g['res'] : 0.0; } unset($g);
    return array_values($G);
}
