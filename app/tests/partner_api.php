<?php
// يُشغّل من run.sh على قاعدة اختبار فارغة، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $m) require $m;
$base = getenv('TEST_BASE'); $mock = getenv('MOCK_STATE'); $bad = 0; $n = 0;
$call = function (?string $key, string $op, array $a = [], string $method = 'POST') use ($base) {
    $c = curl_init($base . '/index.php?p=partner_api'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => json_encode(['op' => $op] + $a), CURLOPT_HTTPHEADER => $key ? ['Authorization: Bearer ' . $key] : []]);
    $raw = curl_exec($c); $r = json_decode((string)$raw, true); if (!is_array($r)) { echo "RAW $op: " . substr((string)$raw, 0, 500) . "\n"; $r = []; } return $r + ['http' => curl_getinfo($c, CURLINFO_HTTP_CODE), 'raw' => $raw];
};
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want) . "\n"; } };
$err = function (array $r) { return $r['error']['code'] ?? 'ok'; };
$state = function () use ($mock) { return json_decode(file_get_contents($mock), true); };

db()->exec("INSERT IGNORE INTO users (id, name, email, password_hash, role) VALUES (1, 'Admin', 'admin@example.com', 'x', 'admin')");
$mk = function (string $name, int $on) { $k = partner_new_key('partner'); db()->prepare('INSERT INTO partners (name, key_hash, credentials, return_hosts, active, created_by) VALUES (?, ?, ?, ?, ?, 1)')->execute([$name, hash('sha256', $k), encrypt_secret(json_encode(['zernio_key' => 'ZERNIOSECRET1234567', 'ai_provider' => 'anthropic', 'ai_key' => 'AISECRET123456789', 'ai_model' => 'mock'])), 'kuw1.com,*.kuw1.com', $on]); return $k; };
$P = $mk('KUW1', 1); $P2 = $mk('Other', 1); $off = $mk('Off', 0);
$new = ['name' => 'صالون أ', 'timezone' => 'Asia/Kuwait', 'max_accounts' => 1, 'max_posts' => 3, 'max_ai' => 1];

$is('no key', $call(null, 'status')['http'], 401); $is('bad key', $call('aip_partner_' . str_repeat('a', 48), 'company.create')['http'], 401); $is('partner off', $call($off, 'company.create', ['ref' => 'x'] + $new)['http'], 401);
$is('get', $call($P, 'company.create', [], 'GET')['http'], 405);
$a = $call($P, 'company.create', ['ref' => 't1'] + $new); $is('create a', $err($a), 'ok'); $b = $call($P, 'company.create', ['ref' => 't2', 'max_accounts' => 3] + $new); $is('create b', $err($b), 'ok');
$A = $a['data']['company_key']; $B = $b['data']['company_key'];
$again = $call($P, 'company.create', ['ref' => 't1'] + $new); $is('old key stops', $call($A, 'status')['http'], 401); $A = $again['data']['company_key'];
$is('one profile each', count($state()['profiles']), 2); $is('one workspace each', (int)db()->query('SELECT COUNT(*) FROM partner_companies')->fetchColumn(), 2);
// لكل شركة مفتاح محدود بملفها، مشفّر عندنا، ومفتاح الحساب كله لا يعمل لأي شركة
$ks = array_values($state()['keys']); $is('one key each', count($ks), 2); $is('limited to one profile', array_map(function ($k) { return [$k['scope'], count($k['profileIds'])]; }, $ks), [['profiles', 1], ['profiles', 1]]); $is('different profiles', $ks[0]['profileIds'][0]['_id'] === $ks[1]['profileIds'][0]['_id'], false);
$is('no other rights', array_intersect(['publishing', 'accounts'], $ks[0]['disabledResourceGroups']), []); $enc = db()->query("SELECT zernio_key FROM partner_companies WHERE ref = 't1'")->fetchColumn(); $is('kept encrypted', strpos($enc, 'zrk_') === false && decrypt_secret($enc) === $ks[0]['key'], true); $is('never sent', strpos($a['raw'] . $again['raw'], 'zrk_'), false);
$is('too wide: refused', $err($call($P, 'company.create', ['ref' => 'wide'] + $new)), 'provider_error'); $is('and removed', count($state()['keys']), 2);
$is('may open profiles: refused', $err($call($P, 'company.create', ['ref' => 'maker'] + $new)), 'provider_error'); $is('removed too', count($state()['keys']), 2);
$is('answer lost', $err($call($P, 'company.create', ['ref' => 'lostkey'] + $new)), 'provider_error'); $is('again', $err($call($P, 'company.create', ['ref' => 'lostkey'] + $new)), 'ok'); $is('no key left over', count($state()['keys']), 3);
db()->exec("UPDATE partner_companies SET zernio_key = '' WHERE ref = 'lostkey'"); $is('other letter case', $err($call($P, 'company.create', ['ref' => 'LostKey'] + $new)), 'ok'); $is('still one key', count($state()['keys']), 3);
$call($P, 'company.close', ['ref' => 'LOSTKEY']); $is('closed: key removed', count($state()['keys']), 2); db()->exec("DELETE FROM partner_companies WHERE ref IN ('wide', 'lostkey', 'maker')");
$other = new Zernio($ks[1]['key']); try { $other->connectUrl('facebook', $ks[0]['profileIds'][0]['_id'], 'https://kuw1.com/x'); $got = 200; } catch (ZernioException $e) { $got = $e->status; } $is('the service itself refuses another company', $got, 403);
$is('no secrets copied to the company', (int)db()->query('SELECT COUNT(*) FROM connectors')->fetchColumn(), 0);
$is('company key cannot create', $err($call($A, 'company.create', ['ref' => 't9'] + $new)), 'wrong_key'); $is('partner key cannot post', $err($call($P, 'posts.list')), 'wrong_key'); $is('unknown op', $err($call($A, 'nope')), 'op_unknown');
$is('other partner', $err($call($P2, 'company.set', ['ref' => 't1', 'active' => false])), 'company_unknown');

foreach (['https://evil.com/x', 'http://kuw1.com/x', 'https://kuw1.com@evil.com/', 'https://kuw1.com.evil.com/', 'https://a.b.kuw1.com/', 'https://evilkuw1.com/', 'javascript:alert(1)'] as $u) $is("return $u", $err($call($A, 'accounts.connect', ['platform' => 'instagram', 'return_url' => $u])), 'bad_return_url');
$is('platform', $err($call($A, 'accounts.connect', ['platform' => '../x', 'return_url' => 'https://kuw1.com/x'])), 'bad_platform');
$is('connect a', $call($A, 'accounts.connect', ['platform' => 'facebook', 'return_url' => 'https://kuw1.com/social'])['data']['url'] ?? '', 'https://example.com/oauth');
$is('connect b', $err($call($B, 'accounts.connect', ['platform' => 'instagram', 'return_url' => 'https://kuw1.com/social'])), 'ok');
// الحساب الجديد مخفي ومقفول حتى يعود المتصفح برقمه
$ids = array_keys($state()['accounts']); $is('hidden before confirming', count($call($A, 'accounts.list')['data']['accounts']), 0);
$is('unusable before confirming', $err($call($A, 'posts.create', ['request_id' => 'c0', 'text' => 'x', 'account_ids' => [$ids[0]], 'when' => 'now'])), 'account_unknown');
$is('confirm of another company', $err($call($B, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => $ids[0]])), 'account_unknown');
$is('another platform', $err($call($A, 'accounts.confirm', ['platform' => 'instagram', 'account_id' => $ids[0]])), 'account_unknown');
$is('confirm a', $call($A, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => $ids[0]])['data']['account']['id'] ?? '', $ids[0]); $is('confirm again', $err($call($A, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => $ids[0]])), 'ok'); $is('confirm b', $err($call($B, 'accounts.confirm', ['platform' => 'instagram', 'account_id' => $ids[1]])), 'ok');
$la = $call($A, 'accounts.list')['data']['accounts']; $lb = $call($B, 'accounts.list')['data']['accounts']; $is('a sees one', count($la), 1); $is('b sees one', count($lb), 1); $ia = $la[0]['id']; $ib = $lb[0]['id']; $is('not the same', $ia !== $ib, true);
$is('accounts limit', $err($call($A, 'accounts.connect', ['platform' => 'instagram', 'return_url' => 'https://kuw1.com/social'])), 'accounts_limit');
$is('cannot disconnect b', $err($call($A, 'accounts.disconnect', ['account_id' => $ib])), 'account_unknown');

// حساب لم يؤكده أحد: يُفصل بعد المهلة، ولا يمس المؤكَّد
$call($B, 'accounts.connect', ['platform' => 'facebook', 'return_url' => 'https://salon.kuw1.com/dashboard/social']); $call($B, 'accounts.list'); $is('three at the provider', count($state()['accounts']), 3);
db()->exec('UPDATE partner_accounts SET seen_at = DATE_SUB(NOW(), INTERVAL 5 HOUR)'); $is('still one', count($call($B, 'accounts.list')['data']['accounts']), 1); $is('stranger dropped', array_keys($state()['accounts']), $ids);
for ($i = 0; $i < 10; $i++) $call($B, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => 'guess' . $i]); $is('guessing stops', $err($call($B, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => 'guess'])), 'too_many');

// رابطان صدرا قبل بلوغ الحد: الثاني لا يمر
$C = $call($P, 'company.create', ['ref' => 't3'] + $new)['data']['company_key']; $go = ['platform' => 'facebook', 'return_url' => 'https://kuw1.com/x']; $was = array_keys($state()['accounts']); $call($C, 'accounts.connect', $go); $call($C, 'accounts.connect', $go);
$two = array_values(array_diff(array_keys($state()['accounts']), $was)); $is('first link', $err($call($C, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => $two[0]])), 'ok'); $is('second link', $err($call($C, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => $two[1]])), 'accounts_limit');
$is('extra dropped', isset($state()['accounts'][$two[1]]), false);
$call($P, 'company.set', ['ref' => 't3', 'max_accounts' => 0]); $is('limit lowered', $err($call($C, 'posts.create', ['request_id' => 'l1', 'text' => 'x', 'account_ids' => [$two[0]], 'when' => 'now'])), 'accounts_limit');
$call($P, 'company.set', ['ref' => 't3', 'active' => false]); $C = $call($P, 'company.create', ['ref' => 't3'] + $new); $is('create does not switch on', $C['data']['active'], false); $is('still off', $err($call($C['data']['company_key'], 'accounts.list')), 'company_off');
$is('closed', $call($P, 'company.close', ['ref' => 't3'])['data']['disconnected'] ?? null, 1); $is('others keep theirs', array_keys($state()['accounts']), $ids);

$post = ['text' => 'عرض اليوم', 'account_ids' => [$ia], 'when' => 'now'];
$is('ids as an object', $err($call($A, 'posts.create', ['request_id' => 'o1', 'media_ids' => ['x' => 1]] + $post)), 'bad_media_ids');
$is('post to b account', $err($call($A, 'posts.create', ['request_id' => 'r0', 'account_ids' => [$ib]] + $post)), 'account_unknown');
$r1 = $call($A, 'posts.create', ['request_id' => 'r1'] + $post); $is('post', $err($r1), 'ok'); $sent = $state()['sent'];
$is('same request', $call($A, 'posts.create', ['request_id' => 'r1'] + $post)['data'] ?? null, $r1['data']); $is('sent once', $state()['sent'], $sent);
$is('changed request', $err($call($A, 'posts.create', ['request_id' => 'r1', 'text' => 'x'] + $post)), 'request_id_reused');
$is('rejected', $err($call($A, 'posts.create', ['request_id' => 'r2', 'text' => 'REJECT'] + $post)), 'post_rejected'); $is('fixed and sent again', $err($call($A, 'posts.create', ['request_id' => 'r2'] + $post)), 'ok');
$is('answer lost', $err($call($A, 'posts.create', ['request_id' => 'r3', 'text' => 'LOST'] + $post)), 'unconfirmed'); $sent = $state()['sent']; $is('not sent again', $err($call($A, 'posts.create', ['request_id' => 'r3', 'text' => 'LOST'] + $post)), 'unconfirmed'); $is('really not', $state()['sent'], $sent);
$is('posts limit', $err($call($A, 'posts.create', ['request_id' => 'r4'] + $post)), 'posts_limit');
$is('a lists its own', count($call($A, 'posts.list')['data']['posts']), 2); $is('b lists none', count($call($B, 'posts.list')['data']['posts']), 0);
$is('b cannot delete', $err($call($B, 'posts.delete', ['post_id' => $r1['data']['post']['id']])), 'post_unknown'); $is('published stays', $err($call($A, 'posts.delete', ['post_id' => $r1['data']['post']['id']])), 'post_published');

$sch = ['text' => 'مجدول', 'account_ids' => [$ib], 'when' => 'schedule'];
$is('instagram needs a picture', $err($call($B, 'posts.create', ['request_id' => 's0', 'time' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)] + $sch)), 'media_rules');
$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
$md = $call($B, 'media.upload', ['data' => $png]); $is('upload', $err($md), 'ok'); $mid = $md['data']['id'] ?? 0; $is('not a picture', $err($call($B, 'media.upload', ['data' => base64_encode('<?php echo 1;')])), 'bad_image');
$is('b picture in a', $err($call($A, 'accounts.list')), 'ok'); $call($P, 'company.set', ['ref' => 't1', 'max_posts' => 50]); $is('media of another', $err($call($A, 'posts.create', ['request_id' => 'm1', 'media_ids' => [$mid]] + $post)), 'media_unknown');
foreach (['2020-01-01T00:00:00Z', 'tomorrow', '2026-02-31T00:00:00Z'] as $t) $is("time $t", $err($call($B, 'posts.create', ['request_id' => 't', 'time' => $t, 'media_ids' => [$mid]] + $sch)), strlen($t) > 20 ? 'bad_time' : 'bad_time');
$s1 = $call($B, 'posts.create', ['request_id' => 's1', 'time' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600), 'media_ids' => [$mid]] + $sch); $is('schedule', $s1['data']['post']['status'] ?? '', 'scheduled'); $is('delete scheduled', $err($call($B, 'posts.delete', ['post_id' => $s1['data']['post']['id'] ?? 'x'])), 'ok');

$is('ai', $call($A, 'ai.write', ['idea' => 'خصم'])['data']['text'] ?? '', 'منشور جاهز'); $is('ai limit', $err($call($A, 'ai.write', ['idea' => 'خصم'])), 'ai_limit');
$set = $call($P, 'company.set', ['ref' => 't1', 'active' => false]); $is('switched off', $set['data']['active'] ?? null, false); $is('off is off', $err($call($A, 'accounts.list')), 'company_off');
$all = $a['raw'] . $set['raw'] . $r1['raw']; $is('no secrets in answers', strpos($all, 'SECRET'), false);
// الإيقاف يلغي المجدول، ومنه ما ضاع رده، ولا يمس شركة أخرى أو ما نُشر
$call($P, 'company.set', ['ref' => 't1', 'active' => true]); $at = gmdate('Y-m-d\TH:i:s\Z', time() + 7200); $soon = ['account_ids' => [$ia], 'when' => 'schedule', 'time' => $at];
$call($A, 'posts.create', ['request_id' => 'z1', 'text' => 'one'] + $soon); $is('lost', $err($call($A, 'posts.create', ['request_id' => 'z2', 'text' => 'LOST two'] + $soon)), 'unconfirmed');
$is('b plans', $err($call($B, 'posts.create', ['request_id' => 'z3', 'text' => 'b', 'media_ids' => [$mid], 'account_ids' => [$ib], 'when' => 'schedule', 'time' => $at])), 'ok');
$pub = count(array_filter($state()['posts'], function ($p) { return $p['status'] === 'published'; }));
$sid = array_column(array_filter($state()['posts'], function ($p) { return $p['content'] === 'one'; }), '_id')[0]; $call($A, 'posts.list'); file_put_contents($mock . '.down', '1');
$is('service down: nothing decided on an old copy', $err($call($A, 'posts.delete', ['post_id' => $sid])), 'provider_error'); $is('stop says it is not finished', $err($call($P, 'company.set', ['ref' => 't1', 'active' => false])), 'provider_error'); unlink($mock . '.down');
$is('both cancelled', $call($P, 'company.set', ['ref' => 't1', 'active' => false])['data']['cancelled_posts'] ?? null, 2); $is('again: none', $call($P, 'company.set', ['ref' => 't1', 'active' => false])['data']['cancelled_posts'] ?? null, 0);
$left = array_values(array_filter($state()['posts'], function ($p) { return $p['status'] === 'scheduled'; })); $is('b keeps its post', array_column($left, 'content'), ['b']);
$is('published untouched', count(array_filter($state()['posts'], function ($p) { return $p['status'] === 'published'; })), $pub);
// تُوقَف الشركة بين فحص الإذن ورد الخدمة: لا يبقى المنشور مجدولًا
$call($P, 'company.set', ['ref' => 't1', 'active' => true]); db()->exec("CREATE TRIGGER stop_now AFTER INSERT ON partner_calls FOR EACH ROW UPDATE partner_companies SET active = 0 WHERE id = NEW.company_id AND NEW.request_id IN ('race', 'race2')");
$is('stopped while sending', $err($call($A, 'posts.create', ['request_id' => 'race', 'text' => 'race'] + $soon)), 'company_off'); $is('not left planned', in_array('race', array_column($state()['posts'], 'content'), true), false);
$call($P, 'company.set', ['ref' => 't1', 'active' => true]); $is('answer lost too', $err($call($A, 'posts.create', ['request_id' => 'race2', 'text' => 'LOST race'] + $soon)), 'unconfirmed'); db()->exec('DROP TRIGGER stop_now');
$is('waits for the job', in_array('LOST race', array_column($state()['posts'], 'content'), true), true); $is('job cancels it', partner_tick(), 'partners cancelled=1 errors=0'); $is('gone', in_array('LOST race', array_column($state()['posts'], 'content'), true), false);
$is('b still planned', in_array('b', array_column($state()['posts'], 'content'), true), true); $is('job again', partner_tick(), '');
// حساب لم يؤكده أحد: يفصله الكرون وحده بعد المهلة، ويبقى المؤكد
$was = array_keys($state()['accounts']); $call($P, 'company.set', ['ref' => 't2', 'max_accounts' => 5]); $is('new link', $err($call($B, 'accounts.connect', $go)), 'ok'); $nw = array_values(array_diff(array_keys($state()['accounts']), $was))[0]; partner_tick();
$is('in time it stays', isset($state()['accounts'][$nw]), true); db()->exec("UPDATE partner_accounts SET seen_at = DATE_SUB(NOW(), INTERVAL 5 HOUR)"); partner_tick(); $is('late: disconnected', array_keys($state()['accounts']), $was);
file_put_contents($mock . '.down', '1'); $is('job survives an outage', partner_tick(), 'partners cancelled=0 errors=2'); unlink($mock . '.down');
// إيقاف الشركة من إدارة المنصة يلغي ما جُدول قبله بأيام، ولا يعيدها وحده
$cb = (int)db()->query("SELECT id FROM partner_companies WHERE ref = 't2'")->fetchColumn(); db()->exec("UPDATE partner_calls SET created_at = DATE_SUB(NOW(), INTERVAL 9 DAY) WHERE op = 'posts.create'");
$set2 = function (string $s) use ($cb) { db()->exec("UPDATE workspaces SET status = '$s' WHERE id = (SELECT workspace_id FROM partner_companies WHERE id = $cb)"); };
$set2('suspended'); $is('platform stop', $err($call($B, 'accounts.list')), 'company_off'); $is('platform stop cancels', partner_tick(), 'partners cancelled=1 errors=0'); $is('b gone', in_array('b', array_column($state()['posts'], 'content'), true), false); $is('platform stop again', partner_tick(), '');
$set2('active'); $is('stays off', $err($call($B, 'accounts.list')), 'company_off'); $call($P, 'company.set', ['ref' => 't2', 'active' => true]); $is('partner switches on', $err($call($B, 'accounts.list')), 'ok');
 db()->exec("UPDATE partner_companies SET profile_id = '' WHERE id = $cb"); $is('no profile, no answer', $err($call($B, 'accounts.list')), 'not_ready');
// شركة فُتحت قبل مفاتيح الشركات (المفتاح فارغ): الإيقاف والكرون والإغلاق تعمل كلها، ولا يُقال «تم» وشيء باقٍ
$O = $call($P, 'company.create', ['ref' => 'old'] + $new)['data']['company_key']; $was = array_keys($state()['accounts']); $call($O, 'accounts.connect', $go); $oa = array_values(array_diff(array_keys($state()['accounts']), $was))[0]; $call($O, 'accounts.confirm', ['platform' => 'facebook', 'account_id' => $oa]);
$plan = function (string $r) use ($call, $O, $oa, $at) { return $call($O, 'posts.create', ['request_id' => $r, 'text' => 'old plan', 'account_ids' => [$oa], 'when' => 'schedule', 'time' => $at]); }; $left = function () use ($state) { return in_array('old plan', array_column($state()['posts'], 'content'), true); };
$bare = function () { db()->exec("UPDATE partner_companies SET zernio_key = '' WHERE ref = 'old'"); }; $on = function (bool $x) use ($call, $P) { return $call($P, 'company.set', ['ref' => 'old', 'active' => $x]); };
$is('old: planned', $err($plan('o1')), 'ok'); $bare(); $is('old: stop cancels', $on(false)['data']['cancelled_posts'] ?? null, 1); $is('old: nothing left', $left(), false); $is('old: has a key now', db()->query("SELECT zernio_key <> '' FROM partner_companies WHERE ref = 'old'")->fetchColumn() == 1, true);
$on(true); $is('old: planned again', $err($plan('o2')), 'ok'); $bare(); file_put_contents($mock . '.down', '1'); $is('old: outage is not success', $err($on(false)), 'provider_error'); unlink($mock . '.down'); $is('old: still there', $left(), true); partner_tick(); $is('old: job finishes it', $left(), false);
$bare(); $is('old: close disconnects', $call($P, 'company.close', ['ref' => 'old'])['data']['disconnected'] ?? null, 1); $is('old: account gone', isset($state()['accounts'][$oa]), false); $nk = count($state()['keys']); partner_tick(); $call($P, 'company.close', ['ref' => 'old']); $is('closed: no key issued again', count($state()['keys']), $nk);
// المفتاح حُذف من لوحة الخدمة: لا رجوع إلى مفتاح الحساب، و company.create تصدر غيره
$is('main key only opens companies', array_values(array_diff(array_unique($state()['main']), ['GET /v1/profiles', 'POST /v1/profiles', 'GET /v1/api-keys', 'POST /v1/api-keys', 'DELETE /v1/api-keys/x'])), []);
db()->exec("UPDATE partner_companies SET profile_id = '" . $ks[1]['profileIds'][0]['_id'] . "' WHERE id = $cb"); $st = $state(); unset($st['keys'][$ks[1]['id']]); file_put_contents($mock, json_encode($st));
$is('key gone', $err($call($B, 'accounts.list')), 'provider_error'); $B = $call($P, 'company.create', ['ref' => 't2'] + $new)['data']['company_key'] ?? ''; $is('new key works', $err($call($B, 'accounts.list')), 'ok');
db()->exec("UPDATE partner_companies SET zernio_key = '' WHERE id = $cb"); $is('no key, no work', $err($call($B, 'accounts.list')), 'not_ready');
for ($i = 0; $i < 61; $i++) $last = $call($B, 'status'); $is('rate limit', $last['http'], 429);
echo ($bad ? "$bad failed of $n\n" : "OK: $n checks\n"); exit($bad ? 1 : 0);
