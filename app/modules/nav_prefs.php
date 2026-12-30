<?php
/** القائمة الجانبية كما رتّبها كل مستخدم: الأقسام المطوية، والمثبّت في أعلاها بترتيبه */

/** مفتاح ثابت لكل قسم: اسمه يتغير مع اللغة */
function np_section(string $label): string
{
    static $m = null, $l = ''; if ($m === null || $l !== lang()) { $l = lang(); $m = [t('السوق والفرص') => 'market', t('المحتوى') => 'content', t('الوصول') => 'reach', t('التواصل مع العملاء') => 'talk', t('النتائج') => 'results', t('الإدارة') => 'manage', t('النظام') => 'system']; }
    return 's:' . ($m[$label] ?? substr(md5($label), 0, 8));
}
/** قائمة مفاتيح نظيفة بلا تكرار */
function np_keys($v): array { return array_values(array_unique(array_slice(array_filter(is_array($v) ? $v : [], function ($k) { return is_string($k) && preg_match('/^(s:)?[a-z0-9_]{1,40}$/D', $k); }), 0, 200))); }
/** ['c' => أقسام مطوية, 'p' => مثبّت بترتيبه] */
function np_get(int $uid): array { $j = $uid ? json_decode((string)setting('nav_ui_u' . $uid, ''), true) : null; return ['c' => np_keys($j['c'] ?? null), 'p' => np_keys($j['p'] ?? null)]; }
/** كل ما تعرضه القائمة لهذا المستخدم الآن */
function np_seen(array $items): array { $o = []; foreach ($items as $i) if ($i['section'] !== '') { $o[$i['key']] = 1; $o[np_section($i['section'])] = 1; } return array_keys($o); }
/** المحفوظ الجديد: ما لا يظهر في الشركة الحالية يبقى كما كان، ولا يُحفظ مفتاح غير معروف */
function np_merge(array $old, array $new, array $seen): array
{
    $o = []; foreach (['c', 'p'] as $k) $o[$k] = array_values(array_unique(array_merge(array_intersect(np_keys($new[$k] ?? null), $seen), array_diff($old[$k], $seen)))); return $o;
}
