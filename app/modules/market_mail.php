<?php
/** تقرير السوق الأسبوعي بالبريد: من أرقام مركز المؤشرات نفسها، بلا ذكاء اصطناعي. متوقف حتى يفعّله مدير الشركة */
const MM_HOUR = 8;      // ساعة الإرسال بتوقيت الشركة
const MM_LATE = 172800; // إن تأخر التشغيل أكثر من يومين ينتظر التقرير أسبوعه التالي

/** أعضاء الشركة الذين يفتحون المنافسات: هم وحدهم من يصلهم التقرير. [رقم => [الاسم، البريد]] */
function mm_people(): array
{
    $st = db()->prepare("SELECT u.id, u.name, u.email, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' ORDER BY u.id"); $st->execute([(int)ws('id')]); $o = [];
    foreach ($st->fetchAll() as $r) if (filter_var((string)$r['email'], FILTER_VALIDATE_EMAIL) && ($r['role'] === 'owner' || in_array('tenders.view', role_permissions($r['role']), true))) $o[(int)$r['id']] = [(string)$r['name'], (string)$r['email']];
    return $o;
}

function mm_days(): array { return [7 => t('الأحد'), 1 => t('الاثنين'), 2 => t('الثلاثاء'), 3 => t('الأربعاء'), 4 => t('الخميس'), 5 => t('الجمعة'), 6 => t('السبت')]; }

/** الإعداد المحفوظ مكتملًا بقيمه المعتادة */
function mm_shape(array $c): array
{
    $f = mi_filters(['co' => (string)($c['co'] ?? ''), 'sec' => (string)($c['sec'] ?? ''), 'cur' => (string)($c['cur'] ?? 'sar'), 'per' => '7']); $d = (int)($c['day'] ?? 7);
    return ['on' => !empty($c['on']), 'to' => array_values(array_unique(array_filter(array_map('intval', array_filter((array)($c['to'] ?? []), 'is_scalar'))))), 'day' => $d >= 1 && $d <= 7 ? $d : 7, 'co' => $f['co'], 'sec' => $f['sec'], 'cur' => $f['cur'],
        'lang' => ($c['lang'] ?? 'ar') === 'en' ? 'en' : 'ar', 'from' => (int)($c['from'] ?? 0), 'at' => (int)($c['at'] ?? 0), 'rev' => (int)($c['rev'] ?? 0), 'res' => is_array($c['res'] ?? null) ? $c['res'] : null];
}
function mm_cfg(?int $wid = null): array { return mm_shape(json_decode((string)setting('mm_' . ($wid ?? (int)ws('id')), ''), true) ?: []); }

/** آخر موعد مرّ (اليوم المختار 8 صباحًا بتوقيت الشركة) */
function mm_slot(array $c, string $tz, int $now): int
{
    $d = (new DateTime('@' . $now))->setTimezone(new DateTimeZone($tz)); $back = ((int)$d->format('N') - $c['day'] + 7) % 7;
    $s = (clone $d)->modify("-$back days")->setTime(MM_HOUR, 0); if ($s->getTimestamp() > $now) $s->modify('-7 days');
    return $s->getTimestamp();
}
function mm_due(array $c, string $tz, int $now): bool
{
    if (!$c['on'] || !$c['to']) return false; $s = mm_slot($c, $tz, $now);
    return max($c['at'], $c['from']) < $s && $now - $s < MM_LATE; // «من» لحظة التفعيل: لا يصل تقرير فور الحفظ
}
function mm_next(array $c, string $tz, ?int $now = null): ?DateTime
{
    if (!$c['on'] || !$c['to']) return null; $now = $now ?? time(); $s = (new DateTime('@' . mm_slot($c, $tz, $now)))->setTimezone(new DateTimeZone($tz));
    return mm_due($c, $tz, $now) ? $s : $s->modify('+7 days')->setTime(MM_HOUR, 0);
}

/** حفظ الإعداد. يرجع نص الخطأ أو فراغًا */
function mm_save(array $in): string
{
    $ok = array_values(array_intersect(array_keys(mm_people()), mm_shape(['to' => $in['to'] ?? []])['to'])); $on = ($in['on'] ?? '') === '1';
    if ($on && !$ok) return t('اختر عضوًا واحدًا على الأقل قبل التفعيل.');
    $n = mm_shape(['on' => $on, 'to' => $ok, 'day' => (int)in_str($in, 'day', 1)] + array_filter(['co' => in_str($in, 'co', 2), 'sec' => in_str($in, 'sec', 20), 'cur' => in_str($in, 'cur', 3), 'lang' => in_str($in, 'lang', 2)], 'strlen'));
    $rev = (int)in_str($in, 'rev', 10); $clash = false;
    setting_json_edit('mm_' . (int)ws('id'), function (array $v) use ($n, $rev, &$clash) {
        $c = mm_shape($v); if ($c['rev'] !== $rev) { $clash = true; return $v; }
        $n['from'] = $n['on'] && (!$c['on'] || $c['day'] !== $n['day']) ? time() : $c['from']; $n['at'] = $c['at']; $n['res'] = $c['res']; $n['rev'] = $rev + 1; return $n; });
    return $clash ? t('عدّل زميل هذه الإعدادات قبل قليل. حدّث الصفحة لترى تعديله ثم احفظ.') : '';
}

/** يوقف العضو وصول التقرير إليه هو وحده */
function mm_leave(int $uid): void { setting_json_edit('mm_' . (int)ws('id'), function (array $v) use ($uid) { $c = mm_shape($v); if (!in_array($uid, $c['to'], true)) return $v; $v['to'] = array_values(array_diff($c['to'], [$uid])); $v['rev'] = $c['rev'] + 1; return $v; }); }

/** عنوان الرسالة ونصها بلغة العرض الحالية، أو null إن لم توجد أرقام */
function mm_build(array $c): ?array
{
    $f = mi_filters(['co' => $c['co'], 'sec' => $c['sec'], 'cur' => $c['cur'], 'per' => '7']); $D = mi_data($f); if (!$D['open'] && !$D['new'] && !$D['an']) return null;
    $S = mi_sectors(); $n = 'number_format'; $rtl = lang() !== 'en'; $st = $rtl ? 'right' : 'left'; $home = base_url() . '/';
    $scope = implode(' · ', [$c['co'] !== '' ? tnd_country_name($c['co'], false) : t('كل الأسواق'), $c['sec'] !== '' ? $S[$c['sec']][0] : t('كل القطاعات')]); $rg = mi_date($D['from']) . ' - ' . mi_date($D['to'], true);
    $M = mi_match(); $ids = []; foreach ($M['ids'] as [$i, $s, $k]) if (($c['co'] === '' || $c['co'] === $k) && ($c['sec'] === '' || $c['sec'] === $s)) $ids[] = $i;
    $fit = array_values(array_filter(mi_tenders($ids), function ($r) { return $r['deadline'] && strtotime($r['deadline']) > time(); })); usort($fit, function ($a, $b) { return strcmp($a['deadline'], $b['deadline']); }); $fit = array_slice($fit, 0, 5);
    $aw = array_slice(array_values(array_filter($D['aw'], function ($a) { return $a['usd'] > 0; })), 0, 5);
    $tr = $rtl ? [] : tnl_get(array_values(array_unique(array_filter(array_merge(array_column($aw, 't'), array_column($aw, 'win'), array_column($fit, 'name')))))); $nm = function (string $s) use ($tr) { return e(mb_strimwidth(mi_show($s, $tr), 0, 160, '…')); };

    $td = 'padding:10px 0;border-bottom:1px solid #E4E8E6;vertical-align:top;'; $h2 = function (string $t) { return '<h2 style="font-size:16px;margin:28px 0 6px;color:#14201A">' . e($t) . '</h2>'; };
    $tb = function (array $rows) use ($td, $st) { $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;line-height:1.7">'; $o = $st === 'right' ? 'left' : 'right'; foreach ($rows as [$a, $b]) $h .= '<tr><td style="' . $td . 'text-align:' . $st . '">' . $a . '</td><td style="' . $td . 'text-align:' . $o . ';white-space:nowrap;font-weight:bold">' . $b . '</td></tr>'; return $h . '</table>'; };
    $sub = function (string $t) { return $t === '' ? '' : '<br><span style="color:#5C6862;font-size:12px">' . $t . '</span>'; };
    $r = [[e(t('منافسات مفتوحة الآن')), $n($D['open'])], [e(t('تُغلق خلال 7 أيام')), $n($D['c7'])]];
    if ($D['newOk']) $r[] = [e(t('منافسات جديدة في الفترة')) . ($D['g'] === null ? '' : $sub(e(t('التغيّر عن الفترة السابقة')) . ': <bdi dir="ltr">' . ($D['g'] > 0 ? '+' : '') . $D['g'] . '%</bdi>')), $n($D['new'])];
    $r[] = [e(t('قيمة العقود المعلنة')) . $sub(e(t('عدد العقود المعلنة')) . ': ' . $n($D['an'])), $D['val'] ? e(mi_money($D['val'], $c['cur'])) : '-'];
    $b = $tb($r);
    if ($i = array_column(mi_insights($D), 1)) $b .= $h2(t('أبرز ما في السوق')) . '<ul style="margin:0;padding-inline-start:20px;font-size:14px;line-height:1.9">' . implode('', array_map(function ($x) { return '<li>' . e($x) . '</li>'; }, $i)) . '</ul>';
    if ($fit) $b .= $h2(t('منافسات تناسب شركتك وتُغلق قريبًا')) . $tb(array_map(function ($x) use ($nm, $home, $sub) { return ['<a style="color:#0B6B4B" href="' . e($home . url('tenders', ['open' => $x['id'], 'all' => '1'])) . '">' . $nm((string)$x['name']) . '</a>' . $sub(e(tnd_country_name((string)$x['country'], false))), e(fmt_date($x['deadline'], 'd/m/Y'))]; }, $fit));
    if ($c['sec'] === '') { $s = array_filter($D['sec'], function ($x, $k) { return $k !== 'other' && $x['open']; }, ARRAY_FILTER_USE_BOTH); uasort($s, function ($x, $y) { return $y['open'] <=> $x['open']; }); $s = array_slice($s, 0, 5, true); if ($s) $b .= $h2(t('القطاعات الأكثر منافسات مفتوحة')) . $tb(array_map(function ($k, $x) use ($S, $n) { return [e($S[$k][0]), $n($x['open'])]; }, array_keys($s), $s)); }
    if ($aw) $b .= $h2(t('أكبر العقود المعلنة في الفترة')) . $tb(array_map(function ($x) use ($nm, $sub, $c) { return [$nm((string)$x['t']) . $sub($x['win'] !== '' ? e(t('الفائز')) . ': ' . $nm((string)$x['win']) : ''), e(mi_money((float)$x['usd'], $c['cur']))]; }, $aw));
    $link = $home . url('market_index', array_filter(['co' => $c['co'], 'sec' => $c['sec'], 'per' => '7', 'cur' => $c['cur'] === 'sar' ? '' : $c['cur']], 'strlen'));
    $html = '<!doctype html><html lang="' . lang() . '" dir="' . ($rtl ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head><body style="margin:0;background:#F4F6F5;color:#14201A;font-family:Tahoma,Arial,sans-serif"><div dir="' . ($rtl ? 'rtl' : 'ltr') . '" style="max-width:640px;margin:0 auto;padding:28px 22px;background:#fff;text-align:' . $st . '"><h1 style="font-size:21px;margin:0 0 4px">' . e(t('تقرير السوق الأسبوعي')) . '</h1><p style="margin:0 0 16px;color:#5C6862;font-size:13px">' . e($scope . ' · ' . $rg) . '</p>' . $b
        . '<p style="margin:28px 0 0"><a href="' . e($link) . '" style="display:inline-block;padding:11px 20px;background:#14201A;color:#fff;border-radius:10px;text-decoration:none;font-size:14px">' . e(t('افتح مركز المؤشرات')) . '</a></p><p style="margin:24px 0 0;color:#5C6862;font-size:12px;line-height:1.8">' . e(t('يصلك هذا التقرير لأنك ضمن من اختارتهم شركة %s لاستلامه.', (string)ws('name'))) . ' <a style="color:#5C6862" href="' . e($home . url('market_index')) . '#mx-mail">' . e(t('إيقاف وصوله إليّ')) . '</a></p></div></body></html>';
    return ['subject' => trim(preg_replace('/\s+/u', ' ', t('تقرير السوق الأسبوعي: %s', $scope . ' · ' . $rg))), 'html' => $html];
}

/** يرسل إلى العناوين واحدًا واحدًا. يرجع [أُرسل، فشل، آخر خطأ] */
function mm_send(array $m, array $to, ?callable $send = null): array
{
    $ok = 0; $fail = 0; $err = ''; $send = $send ?? function ($a, $s, $h) { send_mail($a, $s, $h, null, (int)ws('id')); };
    foreach ($to as $a) { try { $send($a, $m['subject'], $m['html']); $ok++; } catch (Throwable $e) { $fail++; $err = $e instanceof MailException ? $e->getMessage() : t('حدث خطأ غير متوقع أثناء الإرسال.'); } }
    return [$ok, $fail, mb_substr($err, 0, 300)];
}

/** تشغيل دوري لشركة واحدة. يُسجَّل الموعد قبل الإرسال: تشغيلان معًا لا يكررانه، وما لم تتأكد نتيجته لا يُعاد وحده */
function mm_tick(?int $now = null, ?callable $send = null): string
{
    if (!module_enabled('tenders')) return ''; $now = $now ?? time(); $wid = (int)ws('id'); $tz = rp_tz($wid);
    if (!mm_due(mm_cfg($wid), $tz, $now)) return '';
    $age = tnd_pull_age(); if ($age === null || $age > 4 * 86400) return 'stale'; // أرقام قديمة: ننتظر السحب خلال مهلة اليومين
    $c = null; setting_json_edit('mm_' . $wid, function (array $v) use ($tz, $now, &$c) { $x = mm_shape($v); if (!mm_due($x, $tz, $now)) return $v; $c = $x; $v['at'] = $now; $v['res'] = null; return $v; }); if (!$c) return '';
    $r = with_lang($c['lang'], function () use ($c, $send) { $m = mm_build($c); return $m ? mm_send($m, array_column(array_intersect_key(mm_people(), array_flip($c['to'])), 1), $send) : [0, 0, '']; });
    setting_json_edit('mm_' . $wid, function (array $v) use ($r, $now) { $v['res'] = ['ok' => $r[0], 'fail' => $r[1], 'err' => $r[2], 'at' => $now]; return $v; });
    return 'ok=' . $r[0] . ' fail=' . $r[1];
}
/** لكل الشركات التي فعّلته. يستدعيها cron */
function mm_tick_all(): string
{
    $o = []; $q = db()->query("SELECT w.id, s.value FROM workspaces w JOIN settings s ON s.name = CONCAT('mm_', w.id) WHERE " . ws_access_where('w') . ' ORDER BY w.id');
    foreach ($q->fetchAll(PDO::FETCH_NUM) as [$w, $v]) { if (empty((json_decode((string)$v, true) ?: [])['on'])) continue; try { $x = (string)ai_as_workspace((int)$w, function () { return mm_tick(); }); if ($x !== '') $o[] = (int)$w . ' ' . $x; } catch (Throwable $e) { error_log('market mail: ' . $e->getMessage()); $o[] = (int)$w . ' error'; } }
    return implode(', ', $o);
}

/** سطر الحالة تحت النموذج */
function mm_status(array $c): string
{
    $tz = rp_tz((int)ws('id')); $n = mm_next($c, $tz); $o = $n ? t('الإرسال القادم: %s', mm_days()[(int)$n->format('N')] . ' ' . $n->format('d/m/Y') . ' ' . MM_HOUR . ':00') : t('التقرير متوقف، ولا يُرسل شيء.');
    if ($c['at']) $o .= ' · ' . (!$c['res'] ? t('آخر إرسال لم تتأكد نتيجته: %s', fmt_date(gmdate('Y-m-d H:i:s', $c['at']) . 'Z', 'd/m/Y')) : ($c['res']['ok'] + $c['res']['fail'] ? t('آخر تقرير %s: أُرسل إلى %s وفشل %s', fmt_date(gmdate('Y-m-d H:i:s', $c['at']) . 'Z', 'd/m/Y'), $c['res']['ok'], $c['res']['fail']) : t('لم تكن هناك أرقام في آخر موعد.')));
    return $o;
}
