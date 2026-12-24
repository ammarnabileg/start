<?php
/**
 * محاكي الذكاء الاصطناعي للديمو: صفر توكنز، صفر نداءات خارجية.
 * بيولّد ردود مناسبة للقطاع ومتنوعة (مش نص ثابت). لو الطلب عايز JSON بيحاول يملأ نفس شكل المثال اللي في الـ prompt.
 */
function demo_ai_chat(array $messages, int $maxTokens = 800): array
{
    demo_sim_log('ai');
    $ind = demo_industry(); $I = demo_industries()[$ind] ?? demo_industries()['ecommerce'];
    $all = ''; $user = '';
    foreach ($messages as $m) { $c = is_array($m['content'] ?? null) ? implode(' ', array_map(function ($x) { return (string)($x['text'] ?? ''); }, $m['content'])) : (string)($m['content'] ?? ''); $all .= "\n" . $c; if (($m['role'] ?? '') === 'user') $user = $c; }
    if (strpos($all, 'TENDER_TR_EN') !== false) { $o = []; foreach ((array)json_decode($user, true) as $k => $v) { preg_match_all('/\d{3,}/', (string)$v, $dg); $o[$k] = 'Sample English text ' . substr(md5((string)$v), 0, 4) . ' ' . implode(' ', $dg[0]); } return ['text' => json_encode($o), 'model' => 'demo/simulated-text', 'usage' => []]; }
    $seed = crc32($user . microtime()); mt_srand($seed);
    $pick = function (array $a) { return $a[mt_rand(0, count($a) - 1)]; };
    $prod = $pick($I['products']); $brand = $I['name_ar'];
    $en = !preg_match('/\p{Arabic}/u', $user) && preg_match('/\b(english|in english)\b/i', $all . $user);

    $lines = [
        str_replace(['{p}', '{c}'], [$prod, $I['city']], $pick($I['post_tpl'])),
        $pick(['اكتشف', 'جرّب', 'تعرّف على', 'لا تفوّت']) . ' ' . $prod . ' من ' . $brand . ' — ' . $pick(['تجربة تستحق', 'جودة تثق بها', 'قيمة حقيقية لعملائنا', 'اختيار يناسبك']) . '.',
        $pick(['💡', '✨', '📌', '🚀']) . ' ' . $pick($I['pillars']) . ': ' . $pick(['٣ نصائح سريعة', 'سؤال اليوم', 'قصة من عملائنا', 'خلف الكواليس']) . ' عن ' . $prod . '.',
    ];
    $tags = '#' . str_replace(' ', '_', $brand) . ' #' . str_replace(' ', '_', $pick($I['pillars'])) . ' #' . str_replace(' ', '_', $I['city']);

    // JSON مطلوب؟ نحاول نملأ المثال
    if (preg_match('/json/i', $all)) {
        $ex = demo_ai_json_example($all);
        if ($ex !== null) {
            $filled = demo_ai_fill($ex, $I, $pick, $lines);
            return ['text' => json_encode($filled, JSON_UNESCAPED_UNICODE), 'model' => 'demo-sim', 'usage' => ['input_tokens' => 0, 'output_tokens' => 0], 'finish' => 'stop'];
        }
    }
    if ($en) {
        $text = "Here is a draft for {$I['name']}:\n\n" . $pick(['Discover', 'Meet', 'Try']) . " our {$prod} — built for customers who value quality. " . $pick(['Book now.', 'Learn more today.', 'Limited availability.']) . "\n\n(Simulated AI output — demo mode, no tokens used.)";
    } else {
        shuffle($lines);
        $text = implode("\n\n", array_slice($lines, 0, mt_rand(2, 3))) . "\n\n" . $tags;
        if (mb_strlen($user) > 400 || preg_match('/خطة|تحليل|تقرير|استراتيجية|plan|analy|report|strategy/ui', $user)) {
            $text = "ملخص سريع لـ {$brand}:\n"
                . "1. ركّز على محور «" . $pick($I['pillars']) . "» لأنه الأعلى تفاعلًا خلال آخر 30 يومًا.\n"
                . "2. أفضل وقت للنشر: " . $pick(['8–10 مساءً', '9–11 مساءً', '1–3 ظهرًا']) . " بتوقيت الرياض.\n"
                . "3. حملة «" . $pick($I['campaigns']) . "» تستحق زيادة الميزانية 15% بناءً على العائد.\n"
                . "4. فعّل مسار «" . $pick($I['workflows']) . "» لتقليل زمن الاستجابة.\n"
                . "5. جرّب محتوى قصير عن {$prod} بصيغة فيديو.";
        }
    }
    return ['text' => $text, 'model' => 'demo-sim', 'usage' => ['input_tokens' => 0, 'output_tokens' => 0], 'finish' => 'stop'];
}

/** أول كائن/مصفوفة JSON صالح في الـ prompt (عشان نرجع نفس الشكل) */
function demo_ai_json_example(string $s): ?array
{
    if (!preg_match_all('/[\{\[]/', $s, $mm, PREG_OFFSET_CAPTURE)) return null;
    foreach ($mm[0] as [$ch, $pos]) {
        $close = $ch === '{' ? '}' : ']'; $depth = 0; $len = strlen($s);
        for ($i = $pos; $i < $len && $i < $pos + 6000; $i++) {
            if ($s[$i] === $ch) $depth++; elseif ($s[$i] === $close) { $depth--; if ($depth === 0) { $j = json_decode(substr($s, $pos, $i - $pos + 1), true); if (is_array($j) && $j) return $j; break; } }
        }
    }
    return null;
}

function demo_ai_fill($v, array $I, callable $pick, array $lines, string $key = '')
{
    if (is_array($v)) {
        $isList = array_keys($v) === range(0, count($v) - 1);
        if ($isList) { $tpl = $v[0] ?? ''; $o = []; $n = is_array($tpl) ? 3 : max(3, count($v)); for ($i = 0; $i < $n; $i++) $o[] = demo_ai_fill($v[$i] ?? $tpl, $I, $pick, $lines, $key); return $o; }
        $o = []; foreach ($v as $k => $x) $o[$k] = demo_ai_fill($x, $I, $pick, $lines, (string)$k); return $o;
    }
    if (is_int($v) || is_float($v)) return is_int($v) ? mt_rand(1, 100) : round(mt_rand(10, 990) / 10, 1);
    if (is_bool($v)) return (bool)mt_rand(0, 1);
    $k = strtolower($key);
    if (preg_match('/tag|keyword/', $k)) return $pick($I['pillars']);
    if (preg_match('/title|headline|name|topic/', $k)) return $pick($I['products']) . ' — ' . $pick($I['pillars']);
    if (preg_match('/platform/', $k)) return $pick(['instagram', 'tiktok', 'x', 'linkedin']);
    if (preg_match('/date|time|at$/', $k)) return gmdate('Y-m-d', time() + mt_rand(1, 20) * 86400);
    return $pick($lines);
}
