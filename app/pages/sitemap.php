<?php
/** خريطة الموقع لمحركات البحث: الصفحات العامة والمنافسات المفتوحة وحدها. ومعها robots.txt */
$base = site_base() ?: base_url(); $u = fn(string $p, array $x = []) => clean_url($base . '/' . url($p, $x)); $x = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
if (isset($_GET['robots'])) { header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: public, max-age=86400'); echo "User-agent: *\nAllow: /\nSitemap: " . $base . "/sitemap.xml\n"; exit; }
header('Content-Type: application/xml; charset=utf-8'); header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
foreach ([$base . '/', $u('grow')] as $l) echo '<url><loc>' . $x($l) . "</loc></url>\n";
$q = db()->query('SELECT t.id, t.first_seen, t.published_at FROM tenders t WHERE ' . TND_ONE . ' AND t.deadline > NOW() ORDER BY t.id DESC LIMIT 15000');
while ($t = $q->fetch(PDO::FETCH_ASSOC)) {
    $l = $u('tender', ['id' => (int)$t['id']]); $s = strpos($l, '?') === false ? '?' : '&'; $m = strtotime((string)($t['published_at'] ?: $t['first_seen']));
    echo '<url><loc>' . $x($l) . '</loc>' . ($m ? '<lastmod>' . gmdate('Y-m-d', $m) . '</lastmod>' : ''); foreach (['ar', 'en'] as $g) echo '<xhtml:link rel="alternate" hreflang="' . $g . '" href="' . $x($l . $s . 'lang=' . $g) . '"/>'; echo "</url>\n";
}
echo '</urlset>'; exit;
