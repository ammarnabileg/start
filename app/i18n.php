<?php
/**
 * اللغات: النصوص مكتوبة بالعربي في الكود، وترجمتها الإنجليزي في app/lang/en.php.
 * الإنجليزي هو الأساسي. كل مستخدم يختار لغته ووضع الألوان، والاختيار بيتحفظ في الكوكيز.
 */

function lang(): string
{
    $l = $_COOKIE['lang'] ?? null;
    // التشغيل الدوري (إيميلات، تنبيهات) مالوش كوكي: نستخدم اللغة اللي فريق الشركة بيستخدمها فعلًا
    if ($l === null && isset($GLOBALS['__ws_override']['id']) && function_exists('setting')) { try { $l = (string)setting('ws_lang_' . (int)$GLOBALS['__ws_override']['id'], '') ?: null; } catch (Throwable $e) {} }
    $l = $l ?? platform_default('default_lang', 'en');
    return $l === 'ar' ? 'ar' : 'en';
}

function theme(): string
{
    return ($_COOKIE['theme'] ?? platform_default('default_theme', 'light')) === 'dark' ? 'dark' : 'light';
}

/** الافتراضي اللي المدير اختاره من إعدادات النظام (لو البرنامج متسطب) */
function platform_default(string $name, string $fallback): string
{
    static $cache = [];
    if (!array_key_exists($name, $cache)) {
        $cache[$name] = $fallback;
        try {
            if (function_exists('is_installed') && is_installed()) {
                $cache[$name] = (string)setting($name, $fallback);
            }
        } catch (Throwable $t) {
        }
    }
    return $cache[$name];
}

function is_rtl(): bool
{
    return lang() === 'ar';
}

/** لا شرطة طويلة في نصوص الموقع: المدى بشرطة قصيرة، وما بين الجمل بفاصلة بلغة النص */
function no_dash(string $t): string
{
    if (strpos($t, "\u{2014}") === false && strpos($t, "\u{2013}") === false) return $t;
    $t = (string)preg_replace('/(\\\\n)[ \t]*[—–]+/u', '$1-', $t); // أول السطر داخل JSON
    $t = (string)preg_replace(['/(\d)[ \t]*[—–][ \t]*(?=\d)/u', '/^([ \t]*)[—–]+(?=[ \t]|$)/mu'], ['$1-', '$1-'], $t);
    return (string)preg_replace_callback('/(\S?)[ \t]*[—–]+[ \t]*(\S?)/u', function ($m) use ($t) {
        if ($m[1] === '' || $m[2] === '') return rtrim($m[1] . ' - ' . $m[2]);
        if (strpos('"\'>', $m[1]) !== false && strpos('"\'<', $m[2]) !== false) return $m[1] . '-' . $m[2];
        if (preg_match('/[.,،؛:!؟?(]/u', $m[1])) return $m[1] . ' ' . $m[2];
        return $m[1] . (preg_match('/\p{Arabic}/u', $m[1] . $m[2]) || (!preg_match('/[a-z]/i', $m[1] . $m[2]) && preg_match('/\p{Arabic}/u', $t)) ? '، ' : ', ') . $m[2];
    }, $t);
}

/** يترجم نص. لو مفيش ترجمة بيرجع النص الأصلي. يقبل %s للقيم المتغيرة. */
function t(string $s, ...$args): string
{
    static $maps = [];
    $l = lang();
    if (!isset($maps[$l])) {
        // الإنجليزي: en*.php. العربي: ar*.php (صياغة بالفصحى لنفس النصوص)
        $maps[$l] = [];
        foreach (glob(__DIR__ . '/lang/' . $l . '*.php') ?: [] as $f) {
            $maps[$l] += (array)(require $f);
        }
    }
    $s = $maps[$l][$s] ?? $s; if (strpos($s, "\u{2014}") !== false || strpos($s, "\u{2013}") !== false) $s = no_dash($s);
    if ($l === 'ar' && strpos($s, 'نستجرام') !== false) $s = preg_replace('/[إاأ]نستجرام/u', 'إنستغرام', $s); // اسم واحد للمنصة في كل الصفحات
    if ($args && $l === 'en' && in_array('1', array_map(fn($a) => is_scalar($a) ? (string)$a : '', $args), true)) $s = en_one($s, array_values($args));
    if ($args && $l === 'ar') $s = ar_few($s, array_values($args));
    return $args ? vsprintf($s, $args) : $s;
}

/** العربية: «%s محادثة» تصير «%s محادثات» حين يكون العدد من 3 إلى 10، و«%s يوم» تصير «%s يومًا» من 11 إلى 99. يعمل على القالب قبل وضع القيم، ويترك الاسم المذكر الذي تتبعه صفة. */
function ar_few(string $tpl, array $args): string
{
    static $f = ['نقطة' => 'نقاط', 'محادثة' => 'محادثات', 'ساعة' => 'ساعات', 'دقيقة' => 'دقائق', 'ثانية' => 'ثوانٍ', 'مرحلة' => 'مراحل', 'مجموعة' => 'مجموعات', 'رسالة' => 'رسائل', 'صفحة' => 'صفحات', 'شركة' => 'شركات', 'منافسة' => 'منافسات', 'خدمة' => 'خدمات', 'صورة' => 'صور', 'نتيجة' => 'نتائج', 'خطوة' => 'خطوات', 'صفقة' => 'صفقات', 'مهمة' => 'مهام', 'كلمة' => 'كلمات', 'مكالمة' => 'مكالمات', 'حملة' => 'حملات', 'ترسية' => 'ترسيات', 'خطة' => 'خطط', 'مرة' => 'مرات', 'سنة' => 'سنوات', 'قاعدة' => 'قواعد', 'فكرة' => 'أفكار', 'مناقصة' => 'مناقصات', 'مسودة' => 'مسودات'];
    static $m = ['قالب' => 'قوالب', 'إعلان' => 'إعلانات', 'منشور' => 'منشورات', 'عميل' => 'عملاء', 'يوم' => 'أيام', 'شهر' => 'أشهر', 'مستخدم' => 'مستخدمين', 'ملف' => 'ملفات', 'مورد' => 'موردين', 'عضو' => 'أعضاء', 'حساب' => 'حسابات', 'رد' => 'ردود', 'بند' => 'بنود', 'تعليق' => 'تعليقات', 'رقم' => 'أرقام', 'نموذج' => 'نماذج', 'منافس' => 'منافسين', 'مصدر' => 'مصادر', 'تقييم' => 'تقييمات', 'جمهور' => 'جماهير', 'فيديو' => 'فيديوهات', 'شخص' => 'أشخاص'];
    if (strpos($tpl, ' ') === false) return $tpl;
    $i = 0;
    return preg_replace_callback('/%%|%(?:(\d+)\$)?[sd](?: ([\x{0621}-\x{064A}]+)(?=$|[^\x{0621}-\x{0652}]( ?)([\x{0621}-\x{0652}]*)))?/u', function ($x) use (&$i, $args, $f, $m) {
        if ($x[0] === '%%') return $x[0];
        $n = ($x[1] ?? '') !== '' ? (int)$x[1] - 1 : $i++; $w = $x[2] ?? ''; $v = $args[$n] ?? null;
        if ($w === '' || !is_scalar($v)) return $x[0];
        $v = str_replace(',', '', (string)$v); if (!ctype_digit($v) || strlen($v) > 12 || (int)$v % 100 < 3) return $x[0];
        $big = (int)$v % 100 > 10; // 11 إلى 99: «29 يومًا»، والمؤنث يبقى كما هو
        $next = $x[4] ?? ''; if ($big && (isset($f[$w]) || $w === 'فيديو')) return $x[0]; $r = $f[$w] ?? ($next === '' || preg_match('/^(من|في|على|لكل|هذا|خلال|أو|منذ|إلى|بعد|قبل|عن|مع|ثم|و[\x{0621}-\x{0652}]*)$/u', $next) ? ($m[$w] ?? '') : '');
        if ($big && $r !== '') $r = $w . 'ًا';
        return $r === '' ? $x[0] : substr($x[0], 0, -strlen($w)) . $r;
    }, $tpl) ?? $tpl;
}

/** الإنجليزية: «%s posts were» تصير «%s post was» حين يكون العدد 1. يعمل على القالب قبل وضع القيم، فلا يمس نصوص المستخدم. */
function en_one(string $tpl, array $args): string
{
    static $not = ['is', 'ms', 'accepts', 'sees', 'has', 'was', 'as', 'this', 'its', 'always', 'does', 'across', 'less', 'address', 'access', 'business', 'plus', 'minus', 'process', 'status', 'yes', 'us', 'vs', 'needs', 'uses', 'covers', 'series', 'news', 'sms', 'gets', 'allows', 'takes', 'wants', 'means', 'asks', 'works', 'starts', 'ends', 'previous', 'various', 'analytics', 'statistics', 'press', 'success', 'progress', 'class', 'pass'];
    static $verb = ['were' => 'was', 'are' => 'is', 'have' => 'has', 'need' => 'needs', 'do' => 'does'];
    $i = 0;
    return preg_replace_callback('/%%|%(?:(\d+)\$)?[sd](?:( (?:(?!(?:of|in|by|to|from|and|or|for|with|on|at|the|a|per|only|is|was|has|you|it|that|over)\b)[a-z-]+ ){0,2}?)(people|[a-z-]+s)\b(?: (were|are|have|need|do)\b)?)?/', function ($m) use (&$i, $args, $not, $verb) {
        if ($m[0] === '%%') return $m[0];
        $n = ($m[1] ?? '') !== '' ? (int)$m[1] - 1 : $i++;
        $w = $m[3] ?? '';
        if ($w === '' || ($m[2] ?? '') === '' || in_array($w, $not, true) || !is_scalar($args[$n] ?? null) || (string)$args[$n] !== '1') return $m[0];
        $one = $w === 'people' ? 'person' : (str_ends_with($w, 'ies') && $w !== 'movies' ? substr($w, 0, -3) . 'y' : (preg_match('/(ch|sh|ss|x)es$/', $w) ? substr($w, 0, -2) : substr($w, 0, -1)));
        return substr($m[0], 0, strpos($m[0], $m[2]) + strlen($m[2])) . $one . (($m[4] ?? '') !== '' ? ' ' . $verb[$m[4]] : '');
    }, $tpl) ?? $tpl;
}

/** رسالة محفوظة بلغة من أنشأها: تُعرض بلغة القارئ إن عرفنا أصلها، وإلا بنص عام بدل خلط اللغتين */
function t_stored(string $m, string $else): string
{
    $isAr = (bool)preg_match('/\p{Arabic}/u', $m); if ($m === '' || lang() === 'ar' || !$isAr) return $m;
    static $en = null, $ar = [];
    if ($en === null) { $en = []; foreach (glob(__DIR__ . '/lang/en*.php') ?: [] as $f) $en += (array)(require $f); foreach (glob(__DIR__ . '/lang/ar*.php') ?: [] as $f) $ar += (array)(require $f); }
    if (isset($en[$m])) return $en[$m];
    foreach ($ar as $k => $v) if ($v === $m && isset($en[$k])) return $en[$k];
    $hit = function (string $p) use ($m): ?array { // نص بقيم متغيرة: نستخرج القيم ونضعها في الترجمة
        $r = str_replace(['%%', '%s', '%d'], ['%', '(.+?)', '(\d+)'], preg_quote($p, '~')); return preg_match('~^' . $r . '$~us', $m, $x) ? array_slice($x, 1) : null;
    };
    foreach ($en as $k => $v) {
        if (strpos((string)$k, '%s') === false && strpos((string)$k, '%d') === false) continue;
        foreach (array_unique([$k, $ar[$k] ?? $k]) as $p) if (mb_strlen(str_replace(['%s', '%d'], '', $p)) >= 8 && ($a = $hit($p)) !== null && !preg_match('/\p{Arabic}/u', implode('', $a))) { try { return vsprintf($v, $a); } catch (Throwable $e) { return $else; } }
    }
    return $else;
}

/** نص مترجم جاهز يتحط جوه JavaScript في attribute (زي confirm) */
function tjs(string $s, ...$args): string
{
    return e(addslashes(t($s, ...$args)));
}

function set_pref(string $name, string $value): void
{
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie($name, $value, ['expires' => time() + 31536000, 'path' => '/', 'secure' => $secure, 'httponly' => false, 'samesite' => 'Lax']);
    $_COOKIE[$name] = $value;
}
