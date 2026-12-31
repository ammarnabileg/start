<?php
/** التفاعل مع التعليقات: إعجاب على كل منصة تتيحه، والتفاعلات الستة على LinkedIn */
const CML_PF = ['facebook', 'instagram', 'twitter', 'linkedin', 'tiktok', 'reddit', 'bluesky'];
/** منصات تخبرنا بنفسها هل أعجبنا بالتعليق. البقية نحفظ نحن ما فعلناه */
const CML_READ = ['facebook', 'bluesky', 'reddit', 'tiktok'];

function cml_types(): array
{
    return ['LIKE' => ['👍', t('أعجبني')], 'PRAISE' => ['👏', t('احتفاء')], 'APPRECIATION' => ['🤝', t('دعم')], 'EMPATHY' => ['❤️', t('حب')], 'INTEREST' => ['💡', t('رأي مفيد')], 'ENTERTAINMENT' => ['😄', t('طريف')]];
}
/** إنستغرام يقبل الإعجاب وإن لم يذكره حقل canLike */
function cml_can(array $c, string $pf): bool { return in_array($pf, CML_PF, true) && ($pf === 'instagram' || !empty($c['canLike'])) && empty($c['isHidden']); }
function cml_key(string $post, string $acc): string { return 'cmlk.' . (int)ws('id') . '.' . md5($acc . '|' . $post); }
function cml_saved(string $post, string $acc): array { $x = $post === '' ? null : mi_cache_get(cml_key($post, $acc), 31536000); return is_array($x) ? $x : []; }
/** [هل أعجبنا به، نوع التفاعل، رابط الإعجاب] */
function cml_state(array $c, string $pf, array $saved): array
{
    $s = $saved[(string)($c['id'] ?? '')] ?? null; $on = !empty($c['isLiked']); $uri = (string)($c['likeUri'] ?? '');
    if ($s && (!in_array($pf, CML_READ, true) || (int)($s['t'] ?? 0) > time() - 120)) { $on = !empty($s['on']); if ($uri === '') $uri = (string)($s['u'] ?? ''); }
    return [$on, $on ? (string)($s['r'] ?? 'LIKE') : '', $uri];
}
function cml_err(Throwable $e): string
{
    $m = $e->getMessage();
    if (stripos($m, 'instagram_likes_require_facebook_login') !== false || stripos($m, 'Facebook Login') !== false) return t('إنستغرام يتيح الإعجاب للحسابات المربوطة عن طريق فيسبوك فقط. أعد ربط الحساب بهذه الطريقة من صفحة الحسابات.');
    if (stripos($m, 'reconnect') !== false) return t('صلاحية الإعجاب غير موجودة في ربط هذا الحساب. أعد ربطه من صفحة الحسابات ووافق على الصلاحيات.');
    if (stripos($m, 'PLATFORM_LIMITATION') !== false || stripos($m, 'TikTok Business') !== false) return t('تيك توك يتيح الإعجاب لحسابات الأعمال المربوطة فقط. أعد ربط الحساب من صفحة الحسابات.');
    return msg_err($e);
}
/** يضيف التفاعل أو يزيله، ويحفظ النتيجة. يرجع الحالة الجديدة */
function cml_set(Zernio $z, string $post, string $cid, string $acc, string $pf, bool $on, string $type = 'LIKE', string $ccid = '', string $uri = ''): array
{
    $lk = 'cml:' . $post . '|' . $acc; for ($i = 0; !($got = ps_lock($lk)) && $i < 40; $i++) usleep(200000);
    if (!$got) throw new RuntimeException(t('يُنفّذ تفاعل آخر على هذا المنشور الآن. حاول بعد لحظات.'));
    try {
        $path = '/v1/inbox/comments/' . rawurlencode($post) . '/' . rawurlencode($cid) . '/like'; $sv = cml_saved($post, $acc); $was = $sv[$cid] ?? null;
        if ($uri === '') $uri = (string)($was['u'] ?? '');
        $del = function () use ($z, $path, $acc, &$uri) { $z->request('DELETE', $path, ['accountId' => $acc] + ($uri !== '' ? ['likeUri' => $uri] : [])); };
        if (!$on) $del();
        else {
            $b = ['accountId' => $acc] + ($pf === 'linkedin' ? ['reactionType' => $type] : []) + ($ccid !== '' ? ['cid' => $ccid] : []);
            if ($pf === 'linkedin' && $was && !empty($was['on']) && ($was['r'] ?? 'LIKE') !== $type) { $del(); $sv[$cid] = ['on' => 0, 't' => time()]; mi_cache_put(cml_key($post, $acc), $sv); } // LinkedIn لا يبدّل التفاعل: يُزال ثم يُضاف
            try { $r = $z->request('POST', $path, [], $b); }
            catch (ZernioException $e) { if ($pf !== 'linkedin' || (int)$e->status !== 409 || stripos($e->getMessage(), 'park') !== false) throw $e; $del(); $r = $z->request('POST', $path, [], $b); }
            $uri = (string)($r['likeUri'] ?? '');
        }
        unset($sv[$cid]); $sv[$cid] = ['on' => $on ? 1 : 0, 't' => time()] + ($on ? ['r' => $pf === 'linkedin' ? $type : 'LIKE', 'u' => $uri] : []);
        mi_cache_put(cml_key($post, $acc), array_slice($sv, -1000, null, true));
        return ['on' => $on, 'r' => $on ? $sv[$cid]['r'] : ''];
    } finally { ps_unlock($lk); }
}
/** زر التفاعل تحت التعليق */
function cml_button(array $c, string $pf, array $saved): string
{
    if (!cml_can($c, $pf)) return '';
    [$on, $r, $uri] = cml_state($c, $pf, $saved); $n = max((int)($c['likeCount'] ?? 0), $on ? 1 : 0); $T = cml_types(); $lab = $on ? t('إلغاء الإعجاب') : t('أعجبني');
    $li = $pf === 'linkedin'; if ($li) $lab = $on ? t('تفاعلك: %s', $T[$r][1] ?? $T['LIKE'][1]) : t('تفاعل مع التعليق');
    $ic = in_array($pf, ['facebook', 'linkedin', 'reddit'], true) ? 'thumb' : 'heart';
    return '<button type="button" class="cm-lk' . ($ic === 'heart' ? ' is-h' : '') . '" data-cm-like data-pf="' . e($pf) . '" data-r="' . e($r) . '" data-n="' . $n . '" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="' . e($lab) . '" title="' . e($lab) . '"' . ($li ? ' aria-haspopup="true"' : '') . (!empty($c['cid']) ? ' data-cid="' . e($c['cid']) . '"' : '') . ($uri !== '' ? ' data-uri="' . e($uri) . '"' : '') . '>'
        . '<span class="cm-lk-i">' . ($li && $on && $r !== 'LIKE' && isset($T[$r]) ? $T[$r][0] : '<svg aria-hidden="true"><use href="#cm-' . $ic . '"/></svg>') . '</span><b class="cm-lk-n">' . ($n ? $n : '') . '</b></button>';
}
