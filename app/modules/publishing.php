<?php
/* النشر المتقدم: تعديل منشور، طوابير النشر، الرفع بالجملة، الكمبوزر المتقدم */

function pub_get_post(Zernio $z, string $id): array
{
    $r = $z->request('GET', '/v1/posts/' . rawurlencode($id));
    return $r['post'] ?? $r;
}

function pub_update_post(Zernio $z, string $id, array $payload): array
{
    if (!empty($payload['mediaItems']) && is_array($payload['mediaItems'])) $payload['mediaItems'] = Zernio::uniqueMedia($payload['mediaItems']);
    $old = null; try { $old = pub_get_post($z, $id); } catch (Throwable $e) {} // قبل التعديل، لسجل النسخ
    $r = $z->request('PUT', '/v1/posts/' . rawurlencode($id), [], $payload);
    if ($old && function_exists('pver_add')) pver_add($id, $old, $payload);
    return $r;
}

function pub_edit_published(Zernio $z, string $id, string $platform, string $content, ?string $accountId = null): array
{
    $body = ['platform' => $platform, 'content' => $content];
    if ($accountId) $body['accountId'] = $accountId;
    return $z->request('POST', '/v1/posts/' . rawurlencode($id) . '/edit', [], $body);
}

function pub_retry_post(Zernio $z, string $id): array
{
    return $z->request('POST', '/v1/posts/' . rawurlencode($id) . '/retry');
}

function pub_unpublish(Zernio $z, string $id, string $platform, ?string $accountId = null): array
{
    $body = ['platform' => $platform];
    if ($accountId) $body['accountId'] = $accountId;
    return $z->request('POST', '/v1/posts/' . rawurlencode($id) . '/unpublish', [], $body);
}

/** المنصات اللي Zernio بيسمح تعديل منشورها بعد النشر */
function pub_editable_platforms(): array
{
    return ['twitter', 'discord', 'facebook', 'reddit', 'linkedin', 'telegram', 'pinterest', 'googlebusiness', 'youtube', 'slack'];
}

/** المنصات اللي ينفع نمسح المنشور من عليها */
function pub_unpublishable_platforms(): array
{
    return ['threads', 'facebook', 'twitter', 'linkedin', 'youtube', 'pinterest', 'reddit', 'bluesky', 'googlebusiness', 'telegram'];
}

/** accountId ممكن يرجع نص أو object */
function pub_acc_id($acc): string
{
    return is_array($acc) ? (string)($acc['_id'] ?? '') : (string)$acc;
}

/* ---------- الطوابير ---------- */

function pub_queues(Zernio $z, string $profileId): array
{
    return $z->request('GET', '/v1/queue/slots', ['profileId' => $profileId, 'all' => 'true'])['queues'] ?? [];
}

function pub_queue_create(Zernio $z, array $body): array
{
    return $z->request('POST', '/v1/queue/slots', [], $body);
}

function pub_queue_update(Zernio $z, array $body): array
{
    return $z->request('PUT', '/v1/queue/slots', [], $body);
}

function pub_queue_delete(Zernio $z, string $profileId, string $queueId): array
{
    return $z->request('DELETE', '/v1/queue/slots', ['profileId' => $profileId, 'queueId' => $queueId]);
}

function pub_queue_preview(Zernio $z, string $profileId, ?string $queueId = null, int $count = 10): array
{
    return $z->request('GET', '/v1/queue/preview', ['profileId' => $profileId, 'queueId' => $queueId, 'count' => $count])['slots'] ?? [];
}

/** طابور يصلح للنشر: مفعّل وله مواعيد. الأساسي أولًا. null = لا يوجد */
function pub_queue_ready(array $queues): ?array
{
    $ok = array_values(array_filter($queues, function ($q) { return is_array($q) && (!isset($q['active']) || $q['active']) && !empty($q['slots']); }));
    foreach ($ok as $q) if (!empty($q['isDefault'])) return $q;
    return $ok[0] ?? null;
}

/** يوجّه المنشور إلى طابور مفعّل: الأساسي، أو البديل المفعّل إن كان الأساسي متوقفًا. خطأ واضح إن لم يوجد. تعذّر القراءة لا يمنع الإرسال */
function pub_queue_use(Zernio $z, array &$p, ?string $profileId): void
{
    static $memo = []; unset($p['queueId']); $p['queuedFromProfile'] = $profileId; $pid = (string)$profileId; if ($pid === '') return;
    if (!array_key_exists($pid, $memo)) { try { $memo[$pid] = pub_queues($z, $pid); } catch (Throwable $e) { error_log('queue pick: ' . $e->getMessage()); return; } }
    $q = pub_queue_ready($memo[$pid]); if (!$q) throw new ZernioException(t('لا يوجد طابور مفعّل له مواعيد. فعّل الطابور أو أضف مواعيده، أو اختر «جدولة».'), 400);
    if (empty($q['isDefault']) && !empty($q['_id'])) $p['queueId'] = (string)$q['_id'];
}

/** بصمة نص قصيرة، تُحسب بالطريقة نفسها في compose-ux.js للتنبيه إلى تكرار النشر */
function pub_text_hash(string $t): string
{
    $t = trim(preg_replace('/\s+/u', ' ', $t) ?? $t); if ($t === '') return '';
    $h = 2166136261; foreach (unpack('n*', mb_convert_encoding($t, 'UTF-16BE', 'UTF-8')) as $c) $h = (($h ^ $c) * 16777619) & 0xffffffff;
    return dechex($h);
}

/** حالة كل منصة من رد خدمة النشر (منشور واحد أو أجزاء موزعة على أكثر من اتصال) */
function pub_result_rows(array $r): array
{
    $rows = [];
    foreach (!empty($r['posts']) ? (array)$r['posts'] : [$r] as $x) { $p = (array)($x['post'] ?? $x);
        foreach ((array)($p['platforms'] ?? []) as $pl) { if (!is_array($pl)) continue; $a = $pl['accountId'] ?? '';
            $u = (string)($pl['platformPostUrl'] ?? '');
            $rows[] = ['p' => (string)($pl['platform'] ?? ''), 'a' => pub_acc_id($a), 's' => (string)($pl['status'] ?? ($p['status'] ?? '')), 'u' => preg_match('~^https://~i', $u) ? $u : '', 'e' => mb_substr((string)($pl['errorMessage'] ?? ($pl['error'] ?? '')), 0, 300)]; } }
    return $rows;
}

/** أيام الأسبوع بترتيب Zernio (0 = الأحد) */
function pub_weekdays(): array
{
    return [t('الأحد'), t('الاتنين'), t('التلات'), t('الأربع'), t('الخميس'), t('الجمعة'), t('السبت')];
}

/* ---------- الرفع بالجملة ---------- */

function pub_bulk_upload(Zernio $z, string $path, bool $dryRun): array
{
    $q = $dryRun ? '?dryRun=true' : '';
    return $z->request('POST', '/v1/posts/bulk-upload' . $q, [], ['file' => new CURLFile($path, 'text/csv', 'posts.csv')], true);
}

/* ---------- أدوات ---------- */

/** رسائل منصات النشر المعروفة بصياغة واضحة بلغة الواجهة؛ غير المعروف يعود كما هو */
function pub_err_text(string $msg): string
{
    if (preg_match('/Instagram posts require media/i', $msg)) return t('إنستغرام لا ينشر بلا صورة أو فيديو. أضف صورة أو فيديو.');
    if (preg_match('/TikTok video posts only support a single video/i', $msg)) return t('تيك توك يقبل فيديو واحدًا وحده في المنشور، بلا فيديو ثانٍ ولا صور معه. أزِل ما عدا الفيديو، أو أزِل حساب تيك توك من هذا المنشور.');
    return $msg;
}
function pub_validate_post(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/tools/validate/post', [], $payload);
}

function pub_pinterest_boards(Zernio $z, string $accountId): array
{
    return $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/pinterest-boards')['boards'] ?? [];
}
