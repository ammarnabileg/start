<?php
/**
 * نص يُحفظ في القاعدة ويُعرض لاحقًا (سبب فشل، سطر سجل): نحفظ مفتاح الترجمة ومعطياته لا الجملة، فيقرؤه كل عضو بلغته.
 * الصيغة: {"t": المفتاح, "a": [المعطيات], "p": [[المنصة, رسالتها]]}. المعطى نص، أو سبب آخر بالصيغة نفسها، أو قائمة {"l": [...], "j": الفاصل}،
 * أو مصفوفة رموز منصات. ما حُفظ قبل ذلك نصًا يُعرض كما هو.
 */

/** خطأ يحمل مفتاحه: throw new KeyNote('المفتاح', معطى…) */
class KeyNote extends RuntimeException
{
    public $note;
    public function __construct(string $key, ...$args) { $this->note = note_pack($key, $args); parent::__construct(note_text($this->note)); }
    /** من سبب محفوظ جاهز: الرسالة تبقى جملة مقروءة لو عُرضت مباشرة */
    public static function from(string $note): self { $e = new self(''); $e->note = $note; $e->message = note_text($note); return $e; }
}

function note_enc(array $n): string { return (string)json_encode($n, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); }
/** المحفوظ مصفوفة، أو null إن كان نصًا عاديًا */
function note_dec($s): ?array
{
    if (is_array($s)) return $s; $s = trim((string)$s); if (strncmp($s, '{"t":"', 6) !== 0 && strncmp($s, '{"l":[', 6) !== 0 && strncmp($s, '{"ar":"', 7) !== 0) return null;
    $n = json_decode($s, true); return is_array($n) && (is_string($n['t'] ?? null) || is_array($n['l'] ?? null) || (is_string($n['ar'] ?? null) && is_string($n['en'] ?? null))) ? $n : null;
}

/** note('المفتاح', معطى…): الصيغة المحفوظة. المعطى يقبل note() أخرى أو note_list() */
function note(string $key, ...$args): string { return note_pack($key, $args, [], 4000); }
function note_list(array $items, string $sep = '، '): string { return note_enc(['l' => array_map(function ($x) { return note_dec($x) ?? (string)$x; }, array_values($items))] + ($sep === '، ' ? [] : ['j' => $sep])); }

/** يُقرأ باللغتين عند الحفظ: لأسماء يكتبها المدير بلغتين (مرحلة، مسار) وللتواريخ المكتوبة بالكلمات */
function note_by(callable $fn) { $a = (string)with_lang('ar', $fn); $e = (string)with_lang('en', $fn); return $a === $e ? note_raw($a) : ['ar' => $a, 'en' => $e]; }
/** كلام كتبه شخص: لا يُفك أبدًا ولو كُتب بصيغة المحفوظ نفسها */
function note_raw(string $s): string { return note_dec($s) !== null ? "\u{200B}" . $s : $s; }

/** fails: [[المنصة, رسالتها كما وصلت]]. max: طول العمود */
function note_pack(string $key, array $args = [], array $fails = [], int $max = 300): string
{
    $n = ['t' => $key]; if ($args) $n['a'] = array_map(function ($x) { return is_array($x) ? $x : (note_dec($x) ?? (is_int($x) || is_float($x) ? $x : (string)$x)); }, array_values($args));
    if ($fails) $n['p'] = array_values(array_unique($fails, SORT_REGULAR));
    return note_fit($n, $max);
}

/** يقص أطول معطى حتى يسع العمودَ الناتج، لا الصيغةَ نفسها */
function note_fit($n, int $max): string
{
    $d = note_dec($n); if ($d === null) return mb_substr((string)$n, 0, $max);
    for ($i = 0; $i < 400 && ($over = mb_strlen(note_enc($d)) - $max) > 0; $i++) {
        $at = null; $len = 1; $walk = function (array $x, array $path) use (&$walk, &$at, &$len) {
            foreach ($x as $k => $v) { if (is_array($v)) $walk($v, array_merge($path, [$k])); elseif (is_string($v) && $k !== 't' && $k !== 'j' && ($l = mb_strlen($v)) > $len) { $len = $l; $at = array_merge($path, [$k]); } } };
        $walk($d, []);
        if ($at === null) { if (!empty($d['p'])) { array_pop($d['p']); continue; } return mb_substr(note_text($d), 0, $max); } // لا معطى يُقص: الجملة نفسها أصدق من صيغة مقطوعة
        $v = &$d; foreach ($at as $k) $v = &$v[$k];
        $v = mb_substr($v, 0, max(0, $len - max(2, min($over + 1, (int)ceil($len / 2))))) . '…'; unset($v); // تدريجيًا: لا تضيع رسالة كاملة لأجل غيرها
    }
    return note_enc($d);
}

/** النص بلغة القارئ */
function note_text($s): string
{
    $n = note_dec($s); if ($n === null) return is_array($s) ? implode(t('، '), array_map(function ($p) { return platform_label((string)$p); }, $s)) : trim((string)$s);
    $arg = function ($x): string { return is_array($x) ? note_text($x) : (string)$x; };
    if (isset($n['ar'])) return (string)(lang() === 'ar' ? $n['ar'] : ($n['en'] ?? $n['ar']));
    if (isset($n['l'])) return implode(isset($n['j']) ? (string)$n['j'] : t('، '), array_map($arg, (array)$n['l']));
    if (!isset($n['t'])) return implode(t('، '), array_map(function ($p) { return platform_label((string)$p); }, $n));
    $why = implode(' | ', array_unique(array_map(function ($x) { $m = (string)($x[1] ?? ''); return platform_label((string)($x[0] ?? '')) . ($m !== '' ? ': ' . pub_err_text($m) : ''); }, array_filter((array)($n['p'] ?? []), 'is_array'))));
    $a = array_map($arg, (array)($n['a'] ?? [])); $need = substr_count($n['t'], '%s'); if ($why !== '' && count($a) < $need) { $a[] = $why; $why = ''; }
    while (count($a) < $need) $a[] = '';
    try { $s = $a ? t($n['t'], ...$a) : t($n['t']); } catch (ValueError | ArgumentCountError $e) { $s = (string)$n['t']; } // صيغة لا تناسب معطياتها: لا توقف الصفحة
    return trim($s . ($why !== '' ? ' ' . $why : ''));
}

/** سبب الخطأ بمفتاحه إن عُرف */
function note_err(Throwable $e): string { return $e instanceof KeyNote ? $e->note : note_from($e->getMessage()); }

/** جملة وصلت مترجمة (من خدمة أو وحدة أخرى): نرجعها إلى مفتاحها ومعطياتها إن عُرف، وإلا تبقى كما وصلت */
function note_from(string $m, int $max = 300, bool $deep = true): string
{
    $m = trim($m); if ($m === '' || note_dec($m) !== null) return $m; $maps = note_maps();
    foreach ($maps as $x) { if (isset($x[$m]) && strpos($m, '%') === false) return note_pack($m, [], [], $max); $k = array_search($m, $x, true); if ($k !== false && strpos((string)$k, '%') === false) return note_pack((string)$k, [], [], $max); }
    if (!$deep) return mb_substr($m, 0, $max);
    // جملة فيها معطيات: الصيغة ذات أطول نص ثابت يطابق الجملة كلها
    $best = null; $len = 11; $l = lang();
    foreach (array_keys($maps['en'] + $maps['ar']) as $k) { $k = (string)$k; $n = substr_count($k, '%s'); if (!$n || substr_count($k, '%') !== $n) continue;
        $f = (string)($maps[$l][$k] ?? $k); if (substr_count($f, '%s') !== $n || substr_count($f, '%') !== $n) continue; $lit = explode('%s', $f); $c = mb_strlen(str_replace(' ', '', implode('', $lit))); if ($c <= $len) continue;
        foreach ($lit as $p) if ($p !== '' && strpos($m, $p) === false) continue 2;
        if (preg_match('/^' . implode('(.*?)', array_map(function ($p) { return preg_quote($p, '/'); }, $lit)) . '$/us', $m, $g)) { $len = $c; $best = [$k, array_slice($g, 1)]; } }
    return $best ? note_pack($best[0], array_map(function ($a) { return note_from($a, 4000, false); }, $best[1]), [], $max) : mb_substr($m, 0, $max);
}

/** [en => […], ar => […]]: ملفات الترجمة كلها */
function note_maps(): array
{
    static $all = null;
    if ($all === null) { $all = []; foreach (['en', 'ar'] as $l) { $m = []; foreach (glob(dirname(__DIR__) . '/lang/' . $l . '*.php') ?: [] as $f) $m += (array)(require $f); $all[$l] = $m; } }
    return $all;
}
