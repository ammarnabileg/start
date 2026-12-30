<?php
/* هوية الشركة في الصفحات العامة: الشعار، وخط المنصة. لا يُطلب شيء من موقع آخر */
function pub_logo(int $wid, string $co): string
{
    $lg = null;
    try { $lg = ai_as_workspace($wid, function () use ($wid) { return vendors_rfq_logo($wid); }); } catch (Throwable $e) { error_log('public page logo: ' . $e->getMessage()); }
    if ($lg && strlen((string)$lg['data']) <= 200 * 1024) { $v = vpb_logo($lg); return '<img class="pub-lg ' . e($v['cls']) . '" src="' . e($v['src']) . '" alt="">'; }
    return '<span class="pub-lg" aria-hidden="true">' . e(mb_strtoupper(mb_substr(trim($co), 0, 1))) . '</span>';
}
function pub_logo_css(): string { return '.pub-lg{width:48px;height:48px;border-radius:13px;flex:none;object-fit:contain;display:grid;place-items:center;background:var(--c);color:var(--ci);font-weight:800;font-size:21px}img.pub-lg{background:#fff;border:1px solid var(--ln);padding:5px}img.pub-lg.lt{background:#081510}img.pub-lg.wd{width:88px}'; }
/** خط المنصة نفسه للصفحات العامة ذات النمط المضمّن */
function pub_font(): string
{
    $o = ''; foreach (['arabic' => 'U+0600-06FF,U+0750-077F,U+0870-08FF,U+200C-200E,U+FB50-FDFF,U+FE70-FEFC', 'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02C6,U+02DA,U+02DC,U+2000-200B,U+2010-206F,U+20AC,U+2122,U+2212'] as $k => $r)
        $o .= '@font-face{font-family:Pub;font-weight:400 700;font-display:swap;src:url(' . rtrim(base_url(), '/') . '/assets/fonts/alexandria/alexandria-' . $k . '.woff2) format("woff2");unicode-range:' . $r . '}';
    return $o;
}
