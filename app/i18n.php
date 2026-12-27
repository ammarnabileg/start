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
    $s = $maps[$l][$s] ?? $s;
    return $args ? vsprintf($s, $args) : $s;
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
