<?php
/** هوية موقع الزائر: لون واسم وشعار من الصفحة الأولى لموقعه، لتلوين الصفحة الرئيسية أمامه.
 *  القراءة بضغطة الزائر فقط، بلا ذكاء اصطناعي، وبحد يومي للزائر وللمنصة. لا يُحفظ شيء عن الزائر. */
function grow_look(string $u): ?array
{
    $o = ['ua' => 'Mozilla/5.0 (compatible; link-check)', 'timeout' => 7]; $r = safe_fetch($u, $o + ['max' => 500000]); $h = (string)($r['body'] ?? '');
    if (!empty($r['err']) || $h === '' || stripos($h, '<') === false) return null;
    $base = (string)($r['url'] ?? $u); $p = parse_url($base) ?: []; $org = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
    $one = function (string $re) use ($h): string { return preg_match($re, $h, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : ''; };
    $name = $one('~<meta[^>]+og:site_name["\'][^>]+content=["\']([^"\']{1,80})~iu'); if ($name === '') $name = (string)preg_split('~\s+[|\-–—·]\s+~u', $one('~<title[^>]*>([^<]{1,200})~iu'))[0];
    $name = mb_check_encoding($name, 'UTF-8') ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', $name)), 0, 40) : '';
    $src = []; if (preg_match_all('~<link\b[^>]*>~i', $h, $m)) foreach ($m[0] as $t) if (preg_match('~\brel=["\'][^"\']*icon~i', $t) && preg_match('~\bhref=["\']([^"\']{1,500})~i', $t, $x)) $src[] = [stripos($t, 'apple-touch') !== false ? 0 : 1, html_entity_decode($x[1], ENT_QUOTES)];
    usort($src, function ($a, $b) { return $a[0] <=> $b[0]; }); $src = array_slice(array_column($src, 1), 0, 2); $src[] = '/apple-touch-icon.png'; $logo = '';
    foreach (array_slice(array_unique($src), 0, 2) as $s) {
        if (stripos($s, 'data:') === 0) continue; $s = strpos($s, '//') === 0 ? 'https:' . $s : (preg_match('~^https?://~i', $s) ? $s : $org . '/' . ltrim($s, '/'));
        $i = safe_fetch($s, ['timeout' => 4, 'max' => 120000] + $o); $bin = (string)($i['body'] ?? ''); $ty = empty($i['err']) ? co_logo_type($bin, 32) : ''; if ($ty !== '') { $logo = 'data:' . $ty . ';base64,' . base64_encode($bin); break; }
    }
    return ['name' => $name, 'color' => gr_colors($h)[0] ?? '', 'logo' => $logo];
}
/** رد الطلب العام: JSON دائمًا */
function grow_look_send(string $who): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $out = function (int $c, array $d) { http_response_code($c); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    $u = in_str($_POST, 'look', 300); if ($u !== '' && !preg_match('~^https?://~i', $u)) $u = 'https://' . $u; $host = strtolower((string)parse_url($u, PHP_URL_HOST));
    if (!preg_match('~^(?=.{4,253}$)([\p{L}\p{N}]([\p{L}\p{N}-]*[\p{L}\p{N}])?\.)+\p{L}[\p{L}\p{N}-]+$~u', $host) && !(getenv('UI_FIXTURES') && $host === '127.0.0.1')) $out(422, ['error' => gr_l('اكتب رابط موقع صحيحًا، مثل yourcompany.com', 'Enter a valid website, such as yourcompany.com')]);
    $k = 'glook_' . sha1($host . '|' . (int)parse_url($u, PHP_URL_PORT)); $d = mi_cache_get($k, 86400);
    if (!is_array($d)) {
        if (throttle_count('glook', $who, 1439) >= 10 || !grow_take('look', 500)) $out(429, ['error' => gr_l('وصلت إلى حد التجربة اليوم. حاول غدًا.', 'You have reached today’s limit. Try again tomorrow.')]);
        throttle_hit('glook', $who); $d = sess_free(function () use ($u) { return grow_look($u); }) ?? ['color' => '', 'logo' => '', 'name' => '', 'no' => 1]; mi_cache_put($k, $d);
    }
    if (!empty($d['no'])) $out(404, ['error' => gr_l('هذا الموقع لا يسمح بقراءته آليًّا. يمكنك متابعة التحليل كالمعتاد.', 'This site does not allow automated reading. You can still run the analysis.')]);
    if ($d['color'] === '' && $d['logo'] === '') $out(404, ['error' => gr_l('لم نجد لونًا أو شعارًا واضحًا في هذا الموقع.', 'We could not find a clear color or logo on this site.')]);
    $out(200, $d);
}
