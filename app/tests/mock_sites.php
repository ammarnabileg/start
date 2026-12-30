<?php
// مواقع شركات وهمية لاختبار «نبذة عن الشركة»: المسار هو النطاق ثم الصفحة، وكل طلب يُكتب في MOCK_SITES. لا يعمل من الموقع
if (PHP_SAPI !== 'cli-server') exit;
$p = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)); @file_put_contents((string)getenv('MOCK_SITES'), $p . "\n", FILE_APPEND);
if (is_file(getenv('MOCK_SITES') . '.down')) { http_response_code(503); exit; }
// موقع يرد برقم خطأ، وخدمة قياس السرعة: الرقم من ملف جانبي
$cf = fn(string $k) => (int)(@file_get_contents(getenv('MOCK_SITES') . '.' . $k) ?: 200);
if ($p === '/code-co/') { http_response_code($cf('code')); header('Content-Type: text/html; charset=utf-8'); exit('<html><head><title>Code Co</title></head><body><p>Code Co sells carpets and offers cleaning services to homes.</p></body></html>'); }
if (strpos($p, '/pagespeedonline/') === 0) { http_response_code($cf('psi')); header('Content-Type: application/json'); exit($cf('psi') === 200 ? '{"lighthouseResult":{"categories":{"performance":{"score":0.5}},"audits":{"largest-contentful-paint":{"numericValue":2000}}}}' : '{"error":{}}'); }
$s = [
    '/full-co.com/' => '<html><head><title>Full</title><meta name="description" content="Full Co makes storage systems for data centers."><script type="application/ld+json">{"@type":"Organization","foundingDate":"1998-02-01","telephone":"+1 818 700 4000","address":{"addressLocality":"Riyadh","addressCountry":"Saudi Arabia"},"sameAs":["https://twitter.com/i/flow/login","https://www.linkedin.com/company/full-co/"]}</script></head><body><nav><a href="/company/about-us">About</a><a href="/blog/about-us">Blog about us</a><a href="/products/alpha">Alpha Array<span>Fast storage</span></a><a href="/products/beta">Learn more</a><a href="mailto:press@agency.com">p</a><a href="mailto:info@full-co.com">m</a><a href="javascript:alert(1)">x</a></nav></body></html>',
    '/full-co.com/company/about-us' => '<html><body><div class="cookie-bar"><p>We use cookies to improve your experience on this website and to show you relevant content today.</p></div><p>Full Co is a storage company serving banks and hospitals. <b>&lt;img src=x onerror=alert(1)&gt;</b> We have 450 employees and work in 30 countries around the world.</p></body></html>',
    '/arab-co.com/' => '<html><body><a href="/من-نحن">من نحن</a></body></html>',
    '/arab-co.com/من-نحن' => '<html><body><p>شركة عربية متخصصة في حلول الشبكات والأمن السيبراني للجهات الحكومية، تأسست عام 2005، ويعمل بها 120 موظفًا في 6 دول.</p></body></html>',
    '/empty-co.com/' => '<html><body><div>Hi</div></body></html>',
];
if (!isset($s[$p])) { http_response_code(404); exit; }
header('Content-Type: text/html; charset=utf-8'); echo $s[$p];
