<?php
/**
 * إرسال مرة واحدة: رسالة أو رد أو عنصر يُنشأ في خدمة خارجية.
 * رفض صريح = لم يصل شيء. انقطاع أو 5xx = «ربما وصلت»: لا يُعاد وحده، ويقرر المستخدم بعد المراجعة.
 */

/** ينفّذ الإرسال بمفتاح ثابت. true = تأكد، false = لا نعرف النتيجة، والرفض الصريح يُرمى كما هو */
function mo_try(string $idem, callable $send): bool
{
    Zernio::$idem = 'mo-' . substr(sha1((int)ws('id') . ':' . $idem), 0, 40);
    try { $send(); return true; }
    catch (ZernioException $e) { if (ps_sure_fail($e)) throw $e; error_log('mo_try unsure: ' . $e->getMessage()); return false; }
    finally { Zernio::$idem = ''; }
}

/** حجز ذري في قاعدة البيانات. يعيد الحالة السابقة: '' حُجز لنا، 's' يُرسل الآن، 'd' أُرسل، 'u' غير مؤكد (وحُجز لنا) */
function mo_claim(string $k, int $keep, int &$since = 0): string
{
    $was = '';
    setting_json_edit('mo_' . (int)ws('id'), function (array $m) use ($k, $keep, &$was, &$since) {
        $now = time(); $m = array_filter($m, function ($x) use ($now) { return is_array($x) && (int)($x[1] ?? 0) > $now - 2 * 86400; });
        $x = $m[$k] ?? null;
        if ($x) {
            $was = (string)$x[0]; $since = (int)$x[1];
            if ($was === 's' && $since < $now - 180) $was = 'u'; // انقطع التشغيل في منتصف الإرسال
            if ($was === 'd' && $since < $now - $keep) $was = '';
        }
        if ($was === '' || $was === 'u') { unset($m[$k]); $m[$k] = ['s', $was === 'u' ? $since : $now]; }
        return array_slice($m, -800, null, true);
    });
    return $was;
}
function mo_end(string $k, string $st, int $at = 0): void
{
    setting_json_edit('mo_' . (int)ws('id'), function (array $m) use ($k, $st, $at) { unset($m[$k]); if ($st !== '') $m[$k] = [$st, $at ?: time()]; return $m; });
}

/**
 * يرسل مرة واحدة. النتيجة: ok أُرسل، dup أُرسل من قبل، busy يُرسل الآن، unsure لا نعرف.
 * $keep: كم ثانية نعدّ الطلب نفسه تكرارًا. $twin(منذ): هل وصلت المحاولة السابقة غير المؤكدة؟ (يُسأل قبل الإعادة)
 */
function mo_send(string $key, callable $send, int $keep = 86400, ?callable $twin = null): string
{
    $k = substr(sha1($key), 0, 24); $since = 0; $was = mo_claim($k, $keep, $since);
    if ($was === 's') return 'busy';
    if ($was === 'd') return 'dup';
    $t0 = $was === 'u' ? $since : time();
    if ($was === 'u' && $twin) {
        try { if ($twin($since - 60)) { mo_end($k, 'd'); return 'dup'; } } catch (Throwable $e) { error_log('mo twin: ' . $e->getMessage()); mo_end($k, 'u', $t0); return 'unsure'; }
    }
    try { $ok = mo_try($key, $send); } catch (Throwable $e) { mo_end($k, ''); throw $e; }
    mo_end($k, $ok ? 'd' : 'u', $ok ? 0 : $t0);
    return $ok ? 'ok' : 'unsure';
}

/** رسالة صادرة بالنص نفسه في المحادثة منذ وقت معيّن؟ */
function mo_msg_twin(Zernio $z, string $conv, string $acc, string $text, int $since): bool
{
    if (trim($text) === '') return false; $n = function ($s) { return preg_replace('/\s+/u', ' ', trim((string)$s)); };
    foreach ((array)(wa_fresh(function () use ($z, $conv, $acc) { return $z->messages($conv, $acc); })['messages'] ?? []) as $m) if (($m['direction'] ?? '') === 'outgoing' && $n($m['message'] ?? $m['text'] ?? '') === $n($text) && (strtotime((string)($m['createdAt'] ?? '')) ?: 0) >= $since) return true;
    return false;
}

/** ردود الصفحة على تعليقات منشور: [رقم التعليق => [[النص، الوقت]، …]] */
/** كم صفحة تعليقات حمّلها المستخدم من المنشور (n في الرابط): الفحوص تقرأ ما يراه أمامه. وخارج الصفحة صفحة واحدة */
function mo_cm_pages(): int { return max(1, min(10, (int)msg_in($_GET, 'n', '1'))); }
function mo_owner_replies(Zernio $z, string $post, string $acc): array
{
    $o = []; $r = wa_fresh(function () use ($z, $post, $acc) { return $z->comments($post, $acc, mo_cm_pages()); });
    $walk = function ($l) use (&$walk, &$o) { foreach ((array)$l as $c) { foreach ((array)($c['replies'] ?? []) as $x) if (!empty($x['from']['isOwner'])) $o[(string)($c['id'] ?? '')][] = [preg_replace('/\s+/u', ' ', trim((string)($x['message'] ?? ''))), strtotime((string)($x['createdTime'] ?? $x['createdAt'] ?? '')) ?: 0]; $walk($c['replies'] ?? []); } };
    $walk($r['comments'] ?? $r['data'] ?? []); return $o;
}
/** أرقام التعليقات التي آخر رد عليها من الصفحة (من كتب بعد ردّنا ما زال ينتظر) */
function mo_answered(Zernio $z, string $post, string $acc): array
{
    $o = []; $r = $z->comments($post, $acc, mo_cm_pages());
    $walk = function ($l) use (&$walk, &$o) { foreach ((array)$l as $c) { $x = array_values((array)($c['replies'] ?? [])); if ($x && !empty(end($x)['from']['isOwner'])) $o[] = (string)($c['id'] ?? ''); $walk($x); } };
    $walk($r['comments'] ?? $r['data'] ?? []); return $o;
}
function mo_reply_twin(Zernio $z, string $post, string $acc, string $cid, string $text, int $since): bool
{
    foreach (mo_owner_replies($z, $post, $acc)[$cid] ?? [] as [$tx, $at]) if ($at >= $since && $tx === preg_replace('/\s+/u', ' ', trim($text))) return true;
    return false;
}

/** أحدث رسالة صادرة ظاهرة في المحادثة، تُكتب داخل #thread وتعود مع الإرسال */
function mo_seen_msgs(array $messages): int { $t = 0; foreach ($messages as $m) if (($m['direction'] ?? '') === 'outgoing') $t = max($t, strtotime((string)($m['createdAt'] ?? '')) ?: 0); return $t; }
/** أحدث رد من الصفحة ظاهر على تعليقات المنشور */
function mo_seen_replies(array $comments): int { $t = 0; foreach ($comments as $c) { if (!empty($c['from']['isOwner'])) $t = max($t, strtotime((string)($c['createdTime'] ?? $c['createdAt'] ?? '')) ?: 0); $t = max($t, mo_seen_replies((array)($c['replies'] ?? []))); } return $t; }
/** ما أرسله هذا العضو نفسه من جلسته لا يُنبَّه إليه، ولو تأخر ظهوره */
function mo_own_mark(string $id, string $text): void { $l = (array)($_SESSION['mo_own'] ?? []); $l[] = md5($id . '|' . preg_replace('/\s+/u', ' ', trim($text))); $_SESSION['mo_own'] = array_slice($l, -60); }
/** خرج رد من غير هذا العضو بعد ما رآه؟ قائمة [[النص، الوقت]] و$seen من الصفحة. $text: محاولته السابقة نفسها ليست ردًا آخر */
function mo_other_since(string $id, array $list, int $seen, string $text): bool
{
    $own = (array)($_SESSION['mo_own'] ?? []); $n = preg_replace('/\s+/u', ' ', trim($text));
    foreach ($list as [$tx, $at]) if ($at > $seen && ($n === '' || $tx !== $n) && !in_array(md5($id . '|' . $tx), $own, true)) return true;
    return false;
}
function mo_out_list(Zernio $z, string $conv, string $acc): array
{
    $o = []; foreach ((array)(wa_fresh(function () use ($z, $conv, $acc) { return $z->messages($conv, $acc); })['messages'] ?? []) as $m) if (($m['direction'] ?? '') === 'outgoing') $o[] = [preg_replace('/\s+/u', ' ', trim((string)($m['message'] ?? $m['text'] ?? ''))), strtotime((string)($m['createdAt'] ?? '')) ?: 0];
    return $o;
}
