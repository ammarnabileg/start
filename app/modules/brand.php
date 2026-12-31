<?php
/** شعار المنصة: يظهر ما دام اسم المنصة ungiz.com، وأي اسم آخر يبقى بحرفه الأول كما كان. */
function brand_is_ungiz(): bool { return strcasecmp(trim((string)setting('site_name', '')), 'ungiz.com') === 0; }
function brand_logo(int $h = 36): string
{
    if (!brand_is_ungiz()) return '';
    $w = (int)round($h * 644 / 258); $o = '';
    foreach (['l' => 'ungiz-logo.svg', 'd' => 'ungiz-logo-dark.svg'] as $k => $f) $o .= '<img class="bl-' . $k . '" src="assets/' . $f . '?v=' . asset_v('assets/' . $f) . '" alt="ungiz.com" width="' . $w . '" height="' . $h . '">';
    return $o;
}
