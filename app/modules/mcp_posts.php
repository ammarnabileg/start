<?php
/** أدوات الربط الخارجي للمنشورات: قراءة منشور كاملًا، وتعديله قبل نشره، ونص خاص لكل منصة */

/** نصوص المنصات كما يرسلها الوكيل: قائمة {platform|account_id, text} أو كائن {linkedin: نص}. تعيد [المفتاح => النص] */
function mcpp_texts($raw): array
{
    if ($raw === null || $raw === '' || $raw === []) return []; if (!is_array($raw)) throw new RuntimeException('platform_texts must be a list of {platform or account_id, text}.');
    $o = [];
    foreach ($raw as $k => $v) {
        if (is_array($v)) { $key = trim((string)(is_scalar($v['account_id'] ?? null) ? $v['account_id'] : '')) ?: trim((string)(is_scalar($v['platform'] ?? null) ? $v['platform'] : '')); $tx = $v['text'] ?? null; } else { $key = is_int($k) ? '' : trim((string)$k); $tx = $v; }
        if ($key === '' || !is_string($tx)) throw new RuntimeException('Each platform_texts item needs platform (or account_id) and text.');
        if (mb_strlen($tx) > 10000) throw new RuntimeException(t('النص أطول من 10000 حرف.'));
        $key = strtolower($key) === 'x' ? 'twitter' : $key; $o[$key] = trim(str_replace("\r\n", "\n", $tx));
    }
    return $o;
}
/** يضع نص كل منصة على حساباتها. نص فارغ يعيد الحساب إلى النص العام. مفتاح لا يخص المنشور = خطأ واضح لا تجاهل */
function mcpp_apply(array $platforms, array $texts): array
{
    $hit = [];
    foreach ($platforms as &$pl) foreach ([strtolower((string)$pl['platform']), (string)$pl['accountId']] as $k) foreach ($texts as $tk => $tx) if ((string)$tk === $k || strtolower((string)$tk) === $k) { $hit[$tk] = 1; if ($tx === '') unset($pl['customContent']); else $pl['customContent'] = $tx; }
    unset($pl); $miss = array_diff(array_map('strval', array_keys($texts)), array_map('strval', array_keys($hit)));
    if ($miss) throw new RuntimeException('Not in this post: ' . implode(', ', $miss) . '. Its accounts are: ' . implode(', ', array_map(function ($p) { return $p['platform'] . ' (' . $p['accountId'] . ')'; }, $platforms)));
    return $platforms;
}
function mcpp_local(string $iso): string
{
    if ($iso === '') return ''; try { $d = new DateTime($iso); $d->setTimezone(new DateTimeZone(site_timezone())); return $d->format('Y-m-d\TH:i:s'); } catch (Throwable $e) { return ''; }
}
function mcpp_live(array $p): bool
{
    foreach ((array)($p['platforms'] ?? []) as $pl) if (in_array((string)($pl['status'] ?? ''), ['published', 'publishing', 'processing'], true) || !empty($pl['platformPostId']) || !empty($pl['platformPostUrl'])) return true;
    return false;
}
function mcpp_editable(array $p): bool { return in_array((string)($p['status'] ?? ''), ['draft', 'scheduled', 'failed', 'cancelled'], true) && !mcpp_live($p); }

function mcpp_get(Zernio $z, string $id): array
{
    $p = ps_own($z, $id, false); $wait = isset(ps_pending()[$id]); $pls = [];
    foreach ((array)($p['platforms'] ?? []) as $pl) { $cc = trim((string)($pl['customContent'] ?? '')); $pls[] = ['platform' => (string)($pl['platform'] ?? ''), 'account_id' => pub_acc_id($pl['accountId'] ?? ''), 'status' => (string)($pl['status'] ?? ''), 'own_text' => $cc !== '' ? $cc : null, 'url' => (string)($pl['platformPostUrl'] ?? '')]; }
    return ['id' => $id, 'status' => (string)($p['status'] ?? ''), 'text' => (string)($p['content'] ?? ''), 'platforms' => $pls, 'scheduled_local' => mcpp_local((string)($p['scheduledFor'] ?? '')), 'timezone' => site_timezone(), 'media' => array_map(function ($m) { return ['type' => (string)($m['type'] ?? 'image'), 'url' => (string)($m['url'] ?? '')]; }, ps_media($p)), 'can_edit' => mcpp_editable($p) && !$wait] + ($wait ? ['waiting_for_approval' => true] : []);
}

/** قبل وبعد لتعديل المنشور، وما يعيده كما كان. من نسخة المنشور المقروءة للتعديل نفسه، بلا طلب إضافي */
function adk_post_before(array $p, string $text, array $texts, string $at): void
{
    $id = (string)$p['_id']; $d = []; $u = ['post_id' => $id]; $old = (string)($p['content'] ?? ''); if ($old !== $text) { $d[] = [t('النص العام'), $old, $text]; $u['text'] = $old; }
    foreach (ps_platforms($p) as $pl) foreach ($texts as $k => $x) if ((string)$k === (string)$pl['accountId'] || strtolower((string)$k) === strtolower((string)$pl['platform'])) { $o = (string)($pl['customContent'] ?? ''); if ($o !== $x) { $d[] = [platform_label((string)$pl['platform']), $o !== '' ? $o : $old, $x !== '' ? $x : $text]; $u['platform_texts'][] = ['account_id' => (string)$pl['accountId'], 'text' => $o]; } }
    if ($at !== '' && !empty($p['scheduledFor']) && strtotime($at) !== strtotime((string)$p['scheduledFor'])) { $d[] = [t('موعد النشر'), str_replace('T', ' ', mcpp_local((string)$p['scheduledFor'])), str_replace('T', ' ', mcpp_local($at))]; $u['time'] = mcpp_local((string)$p['scheduledFor']); }
    $GLOBALS['__adk_before'] = ['item' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', $old !== '' ? $old : $text)), 0, 120), 'diff' => $d, 'undo' => $d ? ['update_post', $u] : null];
}
/** تعديل منشور لم يُنشر: النص العام أو نص منصة أو الموعد. ما لم يُذكر يبقى كما هو، ومنه الصور والحسابات */
function mcpp_update(Zernio $z, string $id, array $a): array
{
    // تعديل مئات المنشورات متتابعة يصطدم بحد الطلبات لدى مزوّد النشر: ننتظر ونعيد، فالطلب المرفوض لم يغيّر شيئًا
    foreach ([7, 14, 0] as $wait) {
        try { return mcpp_update_once($z, $id, $a); } catch (ZernioException $e) {
            if ((int)$e->status !== 429) throw $e;
            if (!$wait) throw new RuntimeException('The publishing service is busy right now and this post was not changed. Wait 60 seconds, then send the same update_post again and continue one post at a time.');
            sleep(defined('MCP_TEST_FAST') ? 0 : $wait);
        }
    }
    return [];
}
function mcpp_update_once(Zernio $z, string $id, array $a): array
{
    Zernio::$noCache = true; $lk = 'post:' . $id; if (!ps_lock($lk)) throw new RuntimeException(t('هذا المنشور قيد عملية أخرى الآن. انتظر لحظات ثم حدّث الصفحة.'));
    try {
        $p = ps_own($z, $id, true); $st = (string)($p['status'] ?? '');
        if (!mcpp_editable($p)) throw new RuntimeException('Only a scheduled, draft or failed post that is not live anywhere can be edited. This one is: ' . $st . '.');
        $text = array_key_exists('text', $a) && $a['text'] !== null ? trim(str_replace("\r\n", "\n", (string)$a['text'])) : (string)($p['content'] ?? ''); if (mb_strlen($text) > 10000) throw new RuntimeException(t('النص أطول من 10000 حرف.'));
        $texts = mcpp_texts($a['platform_texts'] ?? null); $pls = mcpp_apply(ps_platforms($p), $texts); $media = ps_media($p); $time = trim((string)($a['time'] ?? ''));
        if (!array_key_exists('text', $a) && !$texts && $time === '') throw new RuntimeException('Nothing to change. Send text, platform_texts or time.');
        if ($text === '' && !$media) throw new RuntimeException(t('اكتب نص المنشور.')); $tz = new DateTimeZone(site_timezone()); $now = new DateTime('now', $tz);
        $pay = ['content' => $text, 'platforms' => $pls, 'timezone' => site_timezone()]; if ($media) $pay['mediaItems'] = $media;
        if ($time !== '') { $at = mcp_time($time); $dt = DateTime::createFromFormat('!Y-m-d\TH:i:s', $at, $tz); if (!$dt || $dt->format('Y-m-d\TH:i:s') !== $at) throw new RuntimeException(t('موعد غير صحيح.') . ' YYYY-MM-DDTHH:MM:SS'); if ($dt <= $now) throw new RuntimeException(t('وقت النشر لازم يكون في المستقبل.')); $pay['scheduledFor'] = ps_utc($dt); $pay['isDraft'] = false; }
        elseif ($st === 'draft') $pay['isDraft'] = true;
        elseif (!empty($p['scheduledFor']) && ($o = new DateTime((string)$p['scheduledFor'])) > $now) $pay['scheduledFor'] = ps_utc($o);
        else throw new RuntimeException('This post has no future time. Send time as well.');
        if (empty($pay['isDraft'])) {
            if ($me = mcp_post_media_errors(array_map(function ($m) { return (string)($m['type'] ?? 'image'); }, $media), array_values(array_unique(array_column($pls, 'platform'))))) throw new RuntimeException(implode(' ', $me));
            try { $v = pub_validate_post($z, ['content' => $text, 'platforms' => $pls] + ($media ? ['mediaItems' => $media] : [])); } catch (ZernioException $e) { if ((int)$e->status === 429) throw $e; throw new RuntimeException(t('تعذّر فحص المنشور على حدود المنصات الآن، فلم يُحفظ. حاول بعد قليل.')); }
            if (empty($v['valid']) && !empty($v['errors'])) throw new RuntimeException(implode(' · ', array_map(function ($x) { return trim(platform_label((string)($x['platform'] ?? '')) . ': ' . pub_err_text((string)($x['error'] ?? $x['message'] ?? '')), ': '); }, array_slice((array)$v['errors'], 0, 5))));
        }
        adk_post_before($p, $text, $texts, $time !== '' ? (string)$pay['scheduledFor'] : ''); pub_update_post($z, $id, $pay, $p); ps_log_edit('post.update', $id, ['platforms' => $pls] + $p, $text, (string)($pay['scheduledFor'] ?? ''));
        $n = mcpp_get($z, $id); if (!empty($pay['scheduledFor']) && abs((int)strtotime($n['scheduled_local'] . ' ' . site_timezone()) - (int)strtotime($pay['scheduledFor'])) > 90) $n['warning'] = 'The text was saved, but the publishing service kept another time. Check scheduled_local.';
        return ['saved' => true] + $n;
    } finally { ps_unlock($lk); }
}
