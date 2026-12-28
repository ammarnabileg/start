<?php
/**
 * أحسن أوقات النشر بتوقيت الشركة (من تحليلات المنشورات السابقة).
 * بيستخدمها: زرار "أحسن وقت" في صفحة النشر، واقتراح مواعيد الطابور.
 */

/** أحسن المواعيد مترتبة حسب التفاعل. dow: 0 = الأحد (زي الطابور) */
const BEST_MIN = 10; // أقل من هذا العدد من المنشورات لا يكفي للحكم على «أفضل وقت»
function best_slots_local(Zernio $z, int $limit = 6, ?string $accountId = null, ?int &$n = null): array
{
    $n = null; // عدد المنشورات التي بُني عليها، أو null إن تعذّرت القراءة
    if (!function_exists('an_best_time')) return [];
    try {
        $slots = an_best_time($z, ['profileId' => zernio_profile()] + ($accountId ? ['accountId' => $accountId] : []));
    } catch (Throwable $t) {
        return [];
    }
    $n = array_sum(array_map(fn($s) => (int)($s['post_count'] ?? 0), $slots)); if ($n < BEST_MIN) return [];
    $tz = new DateTimeZone(site_timezone());
    $out = [];
    foreach ($slots as $s) {
        if ((int)($s['post_count'] ?? 0) < 1) continue;
        // 2024-01-01 كان يوم اتنين، والـ API بيبدأ الأسبوع من الاتنين وبتوقيت UTC
        $d = new DateTime('2024-01-01 00:00:00', new DateTimeZone('UTC'));
        $d->modify('+' . (int)$s['day_of_week'] . ' day +' . (int)$s['hour'] . ' hour');
        $d->setTimezone($tz);
        $out[] = ['dow' => (int)$d->format('w'), 'hour' => (int)$d->format('G'), 'score' => (float)($s['avg_engagement'] ?? 0), 'posts' => (int)$s['post_count']];
    }
    usort($out, function ($a, $b) { return $b['score'] <=> $a['score']; });
    return array_slice($out, 0, $limit);
}

/** أقرب ميعاد جاي من أحسن 5 مواعيد (بعد نص ساعة على الأقل) */
function next_best_time(Zernio $z, ?string $accountId = null, ?int &$n = null): ?DateTime
{
    $tz = new DateTimeZone(site_timezone());
    $now = new DateTime('+30 minutes', $tz);
    $best = null;
    foreach (best_slots_local($z, 5, $accountId, $n) as $s) {
        $c = clone $now;
        $c->setTime($s['hour'], 0);
        $diff = ($s['dow'] - (int)$c->format('w') + 7) % 7;
        if ($diff) $c->modify("+$diff day");
        if ($c <= $now) $c->modify('+7 day');
        if (!$best || $c < $best) $best = $c;
    }
    return $best;
}

function weekday_name(int $dow): string
{
    $n = [t('الأحد'), t('الاتنين'), t('التلات'), t('الأربع'), t('الخميس'), t('الجمعة'), t('السبت')];
    return $n[$dow] ?? '';
}
