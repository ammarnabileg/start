<?php
/** الاسم الذي نخاطب به العميل: «عبد الرحمن العتيبي» ← عبد الرحمن، «أبو محمد» ← أبو محمد، «د. سارة» ← سارة. لقب بلا اسم = '' */
function first_name(string $name): string
{
    $n = trim(preg_replace(['/[\x{200E}\x{200F}\x{061C}\x{0640}]+/u', '/\s+/u'], ['', ' '], $name) ?? '');
    $n = preg_replace('/^((?:أ\.?د|م|د|أ|ا|dr|eng|mr|mrs|ms|prof)\.)(?=\S)/iu', '$1 ', $n);
    $w = array_values(array_filter(explode(' ', $n), 'strlen'));
    $title = '/^(?:(?:أ\.د|ا\.د|م|د|أ|ا)[.\/]?|دكتور|دكتورة|الدكتور|الدكتورة|مهندس|مهندسة|المهندس|المهندسة|أستاذ|أستاذة|الأستاذ|الأستاذة|استاذ|الاستاذ|الشيخ|السيدة|(?:dr|eng|mr|mrs|ms|prof)\.?)$/iu';
    while ($w && preg_match($title, $w[0])) array_shift($w);
    if (!$w) return '';
    $two = '/^(?:عبد|أبو|ابو|أبا|أم|ام|بن|ابن|بنت|آل|السيد|abd|abdul|abdel|abdal|abu|umm|um|bin|ibn)$/iu';
    // «السيد» لقب واسم معًا: يبقى مع ما بعده. و«عبد» وحدها ليست اسمًا يُخاطب به أحد
    if (preg_match($two, $w[0]) && isset($w[1])) return $w[0] . ' ' . $w[1] . (preg_match($two, $w[1]) && isset($w[2]) ? ' ' . $w[2] : '');
    return rtrim($w[0], '،,.');
}

/** {name} و{الاسم} بالاسم الأول. بلا اسم لا تبقى مسافة معلّقة قبل الفاصلة */
function name_fill(string $text, string $name): string
{
    if (!preg_match('/\{(?:name|الاسم)\}/iu', $text)) return $text;
    $t = str_ireplace(['{name}', '{الاسم}'], first_name($name), $text);
    return trim(preg_replace('/[ \t]+([،,!.؟?])/u', '$1', preg_replace('/[ \t]{2,}/', ' ', $t)));
}
