<?php
/** تقرير الحملات للطباعة، ورابط قراءة فقط للعميل. الصفحة العامة تعرض لقطة محفوظة ولا تطلب شيئًا من المنصة: التحديث من التشغيل الدوري وحده */

/** لقطة التقرير: ما يجوز أن يراه العميل فقط. $ids = [[id, platform]] أو فارغة = كل الحملات المسموحة. الإنفاق لا يُحفظ أصلًا إن أُخفي */
function adr_build(Zernio $z, array $ids, string $range, bool $spend, ?callable $okAcc = null): array
{
    Zernio::$oldest = 0; // وقت أقدم رد مستعمل في هذه اللقطة وحدها
    [$f, $t] = ads_date_range($range); [$pf, $pt] = ads_prev_range($range); $want = []; foreach ($ids as $x) $want[$x[0] . '|' . $x[1]] = true;
    $fx = getenv('UI_FIXTURES') ? (json_decode((string)@file_get_contents(getenv('UI_FIXTURES') . '/ads.json'), true)['campaigns'] ?? null) : null;
    $get = function ($a, $b, &$more) use ($z, $want, $okAcc, $fx) { return array_values(array_filter($fx ?? ads_campaigns_all($z, ['fromDate' => $a, 'toDate' => $b], $more, 10), function ($c) use ($want, $okAcc) {
        return (!$want || isset($want[($c['platformCampaignId'] ?? '') . '|' . ($c['platform'] ?? '')])) && (!$okAcc || $okAcc((string)($c['platformAdAccountId'] ?? ''))); })); };
    $more = false; $all = $get($f, $t, $more); usort($all, function ($a, $b) { return ((float)($b['metrics']['impressions'] ?? 0)) <=> ((float)($a['metrics']['impressions'] ?? 0)); }); $n = count($all); $all = array_slice($all, 0, 50);
    $old = []; try { $pm = false; foreach ($get($pf, $pt, $pm) as $c) $old[($c['platformCampaignId'] ?? '') . '|' . ($c['platform'] ?? '')] = (array)($c['metrics'] ?? []); if ($pm) $old = []; } catch (ZernioException $e) { $old = []; } // المقارنة اختيارية
    $num = function (array $m) use ($spend) { $o = ['i' => (int)($m['impressions'] ?? 0), 'c' => (int)($m['clicks'] ?? 0), 'v' => (float)($m['conversions'] ?? 0), 'g' => (float)($m['engagement'] ?? 0)]; if ($spend) $o['s'] = round((float)($m['spend'] ?? 0), 2); return $o; };
    return ['f' => $f, 't' => $t, 'pf' => $pf, 'pt' => $pt, 'at' => Zernio::$oldest ?: time(), 'tz' => site_timezone(), 'spend' => $spend, 'n' => $n, 'more' => (bool)$more, 'rows' => array_map(function ($c) use ($num, $old, $spend) {
        return ['n' => mb_substr((string)($c['campaignName'] ?? '') ?: t('حملة بلا اسم'), 0, 120), 'p' => (string)($c['platform'] ?? ''), 'st' => (string)($c['status'] ?? ''), 'cur' => $spend ? (string)($c['currency'] ?? '') : '', 'm' => $num((array)($c['metrics'] ?? [])), 'o' => isset($old[($c['platformCampaignId'] ?? '') . '|' . ($c['platform'] ?? '')]) ? $num($old[$c['platformCampaignId'] . '|' . $c['platform']]) : null];
    }, $all)];
}

/** شعار الشركة من قاعدة المعرفة، وبدونه يظهر التقرير باسمها فقط */
function adr_logo(int $wid): ?array { try { return vendors_rfq_logo($wid); } catch (Throwable $e) { return null; } }

/** جسم التقرير من اللقطة، لصفحة العضو وللصفحة العامة معًا */
function adr_html(array $s, string $title, string $company, ?array $logo = null): string
{
    $rows = (array)($s['rows'] ?? []); $sp = !empty($s['spend']); $T = [];
    foreach ($rows as $r) { $k = (string)$r['cur']; $x = $T[$k] ?? ['m' => ['s' => 0, 'i' => 0, 'c' => 0, 'v' => 0, 'g' => 0], 'o' => ['s' => 0, 'i' => 0, 'c' => 0, 'v' => 0, 'g' => 0], 'has' => false];
        foreach (['s', 'i', 'c', 'v', 'g'] as $f) { $x['m'][$f] += $r['m'][$f] ?? 0; $x['o'][$f] += $r['o'][$f] ?? 0; } if ($r['o']) $x['has'] = true; $T[$k] = $x; }
    $chg = function ($a, $b, $has) { if (!$has || $b <= 0) return ''; $p = round(($a - $b) / $b * 100); return '<small><bdi>' . ($p > 0 ? '+' : '') . number_format($p) . '%</bdi> ' . e(t('عن الفترة السابقة')) . '</small>'; };
    $d = function ($x) { return '<bdi>' . e(date('d/m/Y', strtotime((string)$x))) . '</bdi>'; };
    ob_start(); ?>
    <article id="adr" class="card p-5 sm:p-8">
      <header class="adr-h"><?php if ($logo): $lv = vpb_logo($logo); ?><img class="adr-lg <?= e($lv['cls']) ?>" src="<?= e($lv['src']) ?>" alt=""><?php endif; ?><div class="min-w-0 flex-1"><p class="text-sm text-ink-600"><bdi><?= e($company) ?></bdi></p><h2 class="text-xl font-bold text-ink-900 break-words" dir="auto"><?= e($title) ?></h2></div>
        <p class="text-sm text-ink-600"><?= t('من %s إلى %s', $d($s['f']), $d($s['t'])) ?></p></header>
      <?php if (!$rows): ?><p class="text-center text-ink-600 py-10"><?= e(t('لا توجد حملات لها أرقام في هذه الفترة.')) ?></p><?php endif; ?>
      <?php foreach ($T as $cur => $x): $m = $x['m']; $o = $x['o']; ?>
        <?php if (count($T) > 1): ?><h3 class="font-semibold text-ink-900 mt-5"><?= e(t('الحملات بعملة %s', (string)$cur ?: t('غير محدد'))) ?></h3><?php endif; ?>
        <dl class="adr-k">
          <?php if ($sp): ?><div><dt><?= e(t('الإنفاق')) ?></dt><dd><bdi><?= e(ads_money($m['s'], (string)$cur)) ?></bdi></dd><?= $chg($m['s'], $o['s'], $x['has']) ?></div><?php endif; ?>
          <div><dt><?= e(t('الظهور')) ?></dt><dd><?= ads_num($m['i']) ?></dd><?= $chg($m['i'], $o['i'], $x['has']) ?></div>
          <div><dt><?= e(t('النقرات')) ?></dt><dd><?= ads_num($m['c']) ?></dd><?= $chg($m['c'], $o['c'], $x['has']) ?></div>
          <div><dt><?= e(t('نسبة النقر')) ?></dt><dd><?= $m['i'] ? number_format($m['c'] / $m['i'] * 100, 2) . '%' : '-' ?></dd></div>
          <?php if ($m['v'] > 0): ?><div><dt><?= e(t('التحويلات')) ?></dt><dd><?= ads_num($m['v']) ?></dd><?= $chg($m['v'], $o['v'], $x['has']) ?></div><?php endif; ?>
          <?php if ($m['g'] > 0): ?><div><dt><?= e(t('التفاعلات')) ?></dt><dd><?= ads_num($m['g']) ?></dd><?= $chg($m['g'], $o['g'], $x['has']) ?></div><?php endif; ?>
        </dl>
      <?php endforeach; ?>
      <?php $Pl = []; foreach ($rows as $r) { $k = $r['p'] . '|' . $r['cur']; $Pl[$k] = $Pl[$k] ?? ['s' => 0, 'i' => 0, 'c' => 0, 'n' => 0]; $Pl[$k]['n']++; foreach (['s', 'i', 'c'] as $f) $Pl[$k][$f] += $r['m'][$f] ?? 0; } if (count($Pl) > 1): // أكثر من منصة: مجموع كل واحدة ?>
      <h3 class="font-semibold text-ink-900 mt-6"><?= e(t('حسب المنصة')) ?></h3><div class="overflow-x-auto mt-2"><table class="adb-t adr-t" data-no-search><thead><tr><th scope="col"><?= e(t('المنصة')) ?></th><?php if ($sp): ?><th scope="col"><?= e(t('الإنفاق')) ?></th><?php endif; ?><th scope="col"><?= e(t('الظهور')) ?></th><th scope="col"><?= e(t('النقرات')) ?></th><th scope="col"><?= e(t('نسبة النقر')) ?></th></tr></thead><tbody>
        <?php foreach ($Pl as $k => $x): [$pp, $pc] = explode('|', $k, 2); ?><tr><th scope="row"><?= e(ads_platform_label($pp)) ?><span class="block text-xs font-normal text-ink-600 mt-1"><?= e(t('الحملات: %s', (string)$x['n'])) ?></span></th><?php if ($sp): ?><td data-l="<?= e(t('الإنفاق')) ?>"><bdi><?= e(ads_money($x['s'], $pc)) ?></bdi></td><?php endif; ?><td data-l="<?= e(t('الظهور')) ?>"><?= ads_num($x['i']) ?></td><td data-l="<?= e(t('النقرات')) ?>"><?= ads_num($x['c']) ?></td><td data-l="<?= e(t('نسبة النقر')) ?>"><?= $x['i'] ? number_format($x['c'] / $x['i'] * 100, 2) . '%' : '-' ?></td></tr><?php endforeach; ?></tbody></table></div>
      <h3 class="font-semibold text-ink-900 mt-6"><?= e(t('الحملات')) ?></h3><?php endif; ?>
      <?php if ($rows): ?><div class="overflow-x-auto mt-5"><table class="adb-t adr-t" data-no-search><thead><tr><th scope="col"><?= e(t('الحملة')) ?></th><?php if ($sp): ?><th scope="col"><?= e(t('الإنفاق')) ?></th><?php endif; ?><th scope="col"><?= e(t('الظهور')) ?></th><th scope="col"><?= e(t('النقرات')) ?></th><th scope="col"><?= e(t('نسبة النقر')) ?></th><th scope="col"><?= e(t('النتائج')) ?></th><?php if ($sp): ?><th scope="col"><?= e(t('تكلفة النتيجة')) ?></th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($rows as $r): $m = $r['m']; $rk = $m['v'] > 0 ? 'v' : ($m['g'] > 0 ? 'g' : ''); ?>
          <tr><th scope="row"><bdi><?= e($r['n']) ?></bdi><span class="block text-xs font-normal text-ink-600 mt-1"><?= e(ads_platform_label($r['p'])) ?> · <?= ads_status_badge($r['st']) ?></span></th>
            <?php if ($sp): ?><td data-l="<?= e(t('الإنفاق')) ?>"><bdi><?= e(ads_money($m['s'] ?? 0, $r['cur'])) ?></bdi></td><?php endif; ?><td data-l="<?= e(t('الظهور')) ?>"><?= ads_num($m['i']) ?></td><td data-l="<?= e(t('النقرات')) ?>"><?= ads_num($m['c']) ?></td><td data-l="<?= e(t('نسبة النقر')) ?>"><?= $m['i'] ? number_format($m['c'] / $m['i'] * 100, 2) . '%' : '-' ?></td>
            <td data-l="<?= e(t('النتائج')) ?>"><div><?= $rk ? ads_num($m[$rk]) . '<span class="block text-xs text-ink-600">' . e($rk === 'v' ? t('التحويلات') : t('التفاعلات')) . '</span>' : '0' ?></div></td><?php if ($sp): ?><td data-l="<?= e(t('تكلفة النتيجة')) ?>"><bdi><?= $rk && ($m['s'] ?? 0) > 0 ? e(ads_money($m['s'] / $m[$rk], $r['cur'])) : '-' ?></bdi></td><?php endif; ?></tr>
        <?php endforeach; ?></tbody></table></div><?php endif; ?>
      <footer class="text-xs text-ink-600 mt-5"><?php if (!empty($s['more'])): ?><p><?= e(t('الحملات كثيرة جدًا، فقد لا يشملها التقرير كلها.')) ?></p><?php elseif (($s['n'] ?? 0) > count($rows)): ?><p><?= e(t('يعرض التقرير أكثر 50 حملة ظهورًا من %s.', number_format((int)$s['n']))) ?></p><?php endif; ?>
        <p><?= t('الأرقام كما أبلغت بها المنصات. آخر تحديث: %s', '<bdi>' . e((new DateTime('@' . (int)$s['at']))->setTimezone(new DateTimeZone((string)($s['tz'] ?? site_timezone())))->format('d/m/Y H:i')) . '</bdi>') ?></p></footer>
    </article>
    <?php return (string)ob_get_clean();
}

/* ---------- رابط العميل ---------- */
/** هل ما زال منشئ الرابط عضوًا نشطًا يملك صلاحيته؟ */
function adr_creator_ok(int $uid): bool
{
    $st = db()->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $st->execute([(int)ws('id'), $uid]); $r = $st->fetchColumn(); if ($r === false) return false;
    if ($r === 'owner') return true; $p = role_permissions((string)$r, (int)ws('id')); return in_array('ads.view', $p, true) && (in_array('ads.spend', $p, true) || in_array('team.manage', $p, true));
}

/** روابط الشركة السارية. العضو يرى ما أنشأه، والمالك ومدير الفريق يريان الكل */
function adr_links(): array
{
    $mgr = is_ws_owner() || can('team.manage'); $a = [(int)ws('id')]; if (!$mgr) $a[] = (int)(current_user()['id'] ?? 0);
    try { $st = db()->prepare('SELECT l.id, l.title, l.expires_at, l.views, l.blocked, l.spend, u.name FROM ad_report_links l LEFT JOIN users u ON u.id = l.created_by WHERE l.workspace_id = ? AND l.revoked_at IS NULL AND l.expires_at > NOW()' . ($mgr ? '' : ' AND l.created_by = ?') . ' ORDER BY l.id DESC LIMIT 50'); $st->execute($a); } catch (PDOException $e) { return []; }
    return array_map(function ($r) { return ['id' => (int)$r['id'], 't' => (string)$r['title'], 'exp' => fmt_date((string)$r['expires_at'], 'Y-m-d'), 'v' => (int)$r['views'], 'b' => (bool)$r['blocked'], 's' => (bool)$r['spend'], 'u' => (string)$r['name']]; }, $st->fetchAll());
}

/** ينشئ الرابط ويعيد عنوانه. الرمز لا يُحفظ، بل بصمته، فلا يُعرض مرة أخرى */
function adr_create(Zernio $z, array $ids, string $range, string $title, int $days, bool $spend): string
{
    $me = (int)(current_user()['id'] ?? 0); if (!adr_creator_ok($me)) throw new RuntimeException(t('إنشاء رابط للعميل يتطلب عضوية في الشركة وصلاحية إدارة الإنفاق الإعلاني.'));
    if (!in_array($days, [7, 30, 90], true)) $days = 30; if (count(adr_links()) >= 50) throw new RuntimeException(t('لديك 50 رابطًا ساريًا. ألغِ رابطًا لا تحتاجه أولًا.'));
    $al = ads_allowed_ids($z); $all = []; [$f, $t] = ads_date_range($range); $want = []; foreach ($ids as $x) $want[$x[0] . '|' . $x[1]] = true; $more = false;
    $fx = getenv('UI_FIXTURES') ? (json_decode((string)@file_get_contents(getenv('UI_FIXTURES') . '/ads.json'), true)['campaigns'] ?? null) : null;
    foreach ($fx ?? ads_campaigns_all($z, ['fromDate' => $f, 'toDate' => $t], $more, 10) as $c) { $k = [(string)($c['platformCampaignId'] ?? ''), (string)($c['platform'] ?? '')]; if ($k[0] !== '' && (!$want || isset($want[$k[0] . '|' . $k[1]])) && ($al === null || in_array((string)($c['platformAdAccountId'] ?? ''), $al, true))) $all[] = [[$k[0], $k[1], (string)($c['platformAdAccountId'] ?? '')], (float)($c['metrics']['impressions'] ?? 0)]; }
    usort($all, function ($a, $b) { return $b[1] <=> $a[1]; }); $fix = array_column(array_slice($all, 0, 50), 0); if (!$fix) throw new RuntimeException(t('لا توجد حملات لها أرقام في هذه الفترة.')); // القائمة ثابتة: حملة جديدة لا تظهر للعميل وحدها
    $snap = adr_build($z, $fix, $range, $spend, $al === null ? null : function ($a) use ($al) { return in_array($a, $al, true); });
    $tok = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO ad_report_links (workspace_id, token_hash, title, ids, rng, spend, snap, snap_at, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? DAY), ?)')
        ->execute([(int)ws('id'), hash('sha256', $tok), $title, json_encode($fix), $range, $spend ? 1 : 0, json_encode($snap, JSON_UNESCAPED_UNICODE), $days, $me]);
    log_activity('ads.report_link', $title . ' · ' . $days);
    return clean_url(rtrim(base_url(), '/') . '/' . url('ad_share', ['t' => $tok]));
}

function adr_revoke(int $id): bool
{
    $mgr = is_ws_owner() || can('team.manage'); $a = [$id, (int)ws('id')]; if (!$mgr) $a[] = (int)(current_user()['id'] ?? 0);
    $st = db()->prepare('UPDATE ad_report_links SET revoked_at = NOW(), snap = NULL WHERE id = ? AND workspace_id = ? AND revoked_at IS NULL' . ($mgr ? '' : ' AND created_by = ?')); $st->execute($a);
    if ($st->rowCount()) log_activity('ads.report_link_off', '#' . $id); return $st->rowCount() > 0;
}

/** تغيّرت حسابات العضو: تُفحص روابطه في أول تشغيل دوري */
function adr_recheck(int $uid): void
{
    try { db()->prepare('UPDATE ad_report_links SET tried_at = NULL, due = 1 WHERE workspace_id = ? AND created_by = ? AND revoked_at IS NULL')->execute([(int)ws('id'), $uid]); } catch (PDOException $e) { }
}

/** صف الرابط من رمزه، أو null إن كان غير صحيح أو منتهيًا أو ملغى */
function adr_link(string $tok, bool $old = false): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return null;
    try { $st = db()->prepare('SELECT * FROM ad_report_links WHERE token_hash = ? AND revoked_at IS NULL AND expires_at ' . ($old ? '<=' : '>') . ' NOW()'); $st->execute([hash('sha256', $tok)]); } catch (PDOException $e) { return null; }
    return $st->fetch() ?: null;
}

/** من التشغيل الدوري باسم الشركة: يحدّث اللقطات، كل رابط مرة في الساعة إن فُتح خلال يومين وإلا مرة في اليوم. يتوقف الرابط إن فقد منشئه الوصول */
function adr_tick(): int
{
    $w = (int)ws('id'); $n = 0; $z = null;
    try { db()->prepare('UPDATE ad_report_links SET snap = NULL WHERE workspace_id = ? AND snap IS NOT NULL AND expires_at <= NOW()')->execute([$w]); } catch (PDOException $e) { return 0; } // لا نحتفظ بأرقام رابط انتهى
    try { $st = db()->prepare('SELECT * FROM ad_report_links WHERE workspace_id = ? AND revoked_at IS NULL AND expires_at > NOW() AND (tried_at IS NULL OR tried_at < NOW() - INTERVAL 50 MINUTE) AND (due = 1 OR snap_at < NOW() - INTERVAL 1 DAY OR (last_view_at > NOW() - INTERVAL 2 DAY AND snap_at < NOW() - INTERVAL 50 MINUTE)) ORDER BY tried_at LIMIT 5'); $st->execute([$w]); $L = $st->fetchAll(); } catch (PDOException $e) { return 0; }
    foreach ($L as $l) {
        $lock = db()->prepare('UPDATE ad_report_links SET tried_at = NOW() WHERE id = ? AND (tried_at IS NULL OR tried_at < NOW() - INTERVAL 50 MINUTE)'); $lock->execute([$l['id']]); if (!$lock->rowCount()) continue;
        try {
            if (!adr_creator_ok((int)$l['created_by'])) { $s = null; }
            else { $z = $z ?? ZernioMulti::forWorkspace(); $ids = (array)json_decode((string)$l['ids'], true); $acs = array_unique(array_column($ids, 2)); $ok = adt_reach($z, (int)$l['created_by'], $acs); if (!$ok) $s = null; else {
                $s = adr_build($z, $ids, (string)$l['rng'], (bool)$l['spend'], function ($a) use ($ok) { return isset($ok[$a]); }); if (!$s['rows'] && count($ok) < count($acs)) $s = null; elseif (!$s['rows']) { db()->prepare('UPDATE ad_report_links SET blocked = 0, due = 0 WHERE id = ?')->execute([$l['id']]); continue; } } } // رد فارغ مع بقاء الوصول: تبقى آخر لقطة ووقتها
            if ($s) { db()->prepare('UPDATE ad_report_links SET snap = ?, snap_at = NOW(), blocked = 0, due = 0 WHERE id = ? AND revoked_at IS NULL')->execute([json_encode($s, JSON_UNESCAPED_UNICODE), $l['id']]); $n++; }
            else db()->prepare('UPDATE ad_report_links SET blocked = 1, due = 0 WHERE id = ?')->execute([$l['id']]); // يعود إن عاد الوصول في تحديث لاحق
        } catch (Throwable $e) { error_log('ad report link ' . $l['id'] . ': ' . $e->getMessage()); } // تبقى آخر لقطة مع وقتها
    }
    return $n;
}
