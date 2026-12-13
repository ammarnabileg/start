<?php
/**
 * محاكي خدمة النشر (Zernio) للديمو. صفر نداءات خارجية.
 * التخزين Copy-on-Write في جدول demo_z:
 *   scope = 't:<template>'  بيانات القطاع المشتركة (للقراءة فقط، بتتولّد مرة يوميًا)
 *   scope = 'w:<wid>'       تعديلات الزائر (إضافة/تعديل/حذف = tombstone) لشركته بس
 * القراءة = القالب + طبقة الزائر (الزائر يكسب). الكتابة دايمًا في طبقة الزائر.
 */
class DemoZernio
{
    private static $cache = [];

    public static function tpl(): string
    {
        $t = (string)(connector_setting('zernio', 'demo_tpl') ?? '');
        if ($t === '') throw new ZernioException('Demo template missing', 500);
        return $t;
    }
    private static function ws(): string { return 'w:' . (int)($_SESSION['ws'] ?? 0); }

    /** كل عناصر مجموعة (قالب + تعديلات الزائر) */
    public static function all(string $coll, ?int $wid = null, ?string $tpl = null): array
    {
        $ws = $wid !== null ? 'w:' . $wid : self::ws(); $tp = $tpl ?? self::tpl();
        $k = $ws . '|' . $coll;
        if (isset(self::$cache[$k])) return self::$cache[$k];
        $st = db()->prepare('SELECT scope, zid, deleted, data FROM demo_z WHERE coll = ? AND scope IN (?, ?) ORDER BY scope = ? , id');
        $st->execute([$coll, 't:' . $tp, $ws, $ws]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            if ($r['deleted']) { unset($out[$r['zid']]); continue; }
            $d = json_decode((string)$r['data'], true); if (!is_array($d)) continue;
            $out[$r['zid']] = $d;
        }
        return self::$cache[$k] = $out;
    }
    public static function get(string $coll, string $id): ?array { return self::all($coll)[$id] ?? null; }
    public static function put(string $coll, string $id, array $data, ?int $wid = null): array
    {
        $ws = $wid !== null ? 'w:' . $wid : self::ws();
        db()->prepare('INSERT INTO demo_z (scope, coll, zid, ts, status, deleted, data) VALUES (?, ?, ?, ?, ?, 0, ?) ON DUPLICATE KEY UPDATE ts = VALUES(ts), status = VALUES(status), deleted = 0, data = VALUES(data)')
            ->execute([$ws, $coll, $id, (int)(strtotime((string)($data['scheduledFor'] ?? $data['createdAt'] ?? '')) ?: time()), (string)($data['status'] ?? ''), json_encode($data, JSON_UNESCAPED_UNICODE)]);
        unset(self::$cache[$ws . '|' . $coll]);
        return $data;
    }
    public static function del(string $coll, string $id): void
    {
        $ws = self::ws();
        db()->prepare("INSERT INTO demo_z (scope, coll, zid, ts, status, deleted, data) VALUES (?, ?, ?, 0, '', 1, '{}') ON DUPLICATE KEY UPDATE deleted = 1, data = '{}'")->execute([$ws, $coll, $id]);
        unset(self::$cache[$ws . '|' . $coll]);
    }
    public static function newId(): string { return bin2hex(random_bytes(12)); }
    private static function now(): string { return gmdate('Y-m-d\TH:i:s.000\Z'); }

    private static function page(array $rows, array $q, string $key): array
    {
        $limit = max(1, min(500, (int)($q['limit'] ?? 50))); $page = max(1, (int)($q['page'] ?? 1));
        $total = count($rows);
        return [$key => array_values(array_slice($rows, ($page - 1) * $limit, $limit)), 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => $total, 'pages' => (int)ceil($total / $limit), 'hasMore' => $page * $limit < $total, 'nextCursor' => $page * $limit < $total ? (string)($page + 1) : null], 'total' => $total];
    }

    private static function inRange(string $iso, array $q): bool
    {
        $t = strtotime($iso); if (!$t) return false;
        $f = $q['fromDate'] ?? $q['dateFrom'] ?? $q['startDate'] ?? null; $to = $q['toDate'] ?? $q['dateTo'] ?? $q['endDate'] ?? null;
        if ($f && $t < strtotime(substr((string)$f, 0, 10) . ' 00:00:00 UTC')) return false;
        if ($to && $t > strtotime(substr((string)$to, 0, 10) . ' 23:59:59 UTC')) return false;
        return true;
    }

    private static function postDate(array $p): string { return (string)($p['publishedAt'] ?? $p['scheduledFor'] ?? $p['createdAt'] ?? ''); }

    /** فلترة المنشورات حسب الاستعلام */
    private static function posts(array $q): array
    {
        $rows = array_values(self::all('posts'));
        $st = (string)($q['status'] ?? ''); $pl = (string)($q['platform'] ?? ''); $acc = (string)($q['accountId'] ?? '');
        $rows = array_values(array_filter($rows, function ($p) use ($st, $pl, $acc, $q) {
            if ($st !== '' && ($p['status'] ?? '') !== $st) return false;
            if ($pl !== '' && ($p['platform'] ?? ($p['platforms'][0]['platform'] ?? '')) !== $pl) return false;
            if ($acc !== '') { $ok = false; foreach ((array)($p['platforms'] ?? []) as $x) if (($x['accountId'] ?? '') === $acc || (($x['accountId']['_id'] ?? '') === $acc)) $ok = true; if (!$ok) return false; }
            return self::inRange(self::postDate($p), $q) || (!isset($q['fromDate']) && !isset($q['dateFrom']) && !isset($q['toDate']) && !isset($q['dateTo']));
        }));
        $sort = (string)($q['sortBy'] ?? 'date'); $asc = strtolower((string)($q['order'] ?? 'desc')) === 'asc';
        usort($rows, function ($a, $b) use ($sort, $asc) {
            if ($sort === 'engagement') $c = an_engagement_sim($a) <=> an_engagement_sim($b);
            elseif ($sort === 'impressions') $c = (($a['analytics']['impressions'] ?? 0) <=> ($b['analytics']['impressions'] ?? 0));
            else $c = strcmp(self::postDate($a), self::postDate($b));
            return $asc ? $c : -$c;
        });
        return $rows;
    }

    /** نقطة الدخول الوحيدة (بتتنادى من Zernio::request و ZernioMulti::request) */
    public static function request(string $method, string $path, array $query = [], $body = null): array
    {
        $m = strtoupper($method); $b = is_array($body) ? $body : [];
        $path = preg_replace('#\?.*$#', '', $path);
        $seg = explode('/', trim(preg_replace('#^/v1/#', '', $path), '/'));
        $res = $seg[0] ?? ''; $id = isset($seg[1]) ? rawurldecode($seg[1]) : null; $sub = $seg[2] ?? null;
        if (function_exists('demo_track')) demo_track('api', $m . ' ' . $res, demo_industry());

        switch ($res) {
            case 'profiles':
                return ['profiles' => array_values(self::all('profiles'))];
            case 'accounts':
                if ($id === 'follower-stats') return self::followerStats($query);
                if ($m === 'GET' && $id === null) {
                    $rows = array_values(self::all('accounts'));
                    if (($query['category'] ?? '') === 'social') $rows = array_values(array_filter($rows, function ($a) { return !in_array($a['platform'], ['whatsapp', 'googlebusiness'], true) || true; }));
                    return ['accounts' => $rows, 'hasAnalyticsAccess' => true];
                }
                if ($m === 'GET') return ['account' => self::get('accounts', $id)];
                if ($m === 'DELETE') { self::del('accounts', $id); return ['success' => true]; }
                return ['success' => true];
            case 'connect':
                // ربط حساب = محاكاة كاملة بدون OAuth حقيقي
                return ['authUrl' => DEMO_BASE . '/index.php?p=demo_connect&platform=' . rawurlencode((string)$id) . '&back=' . rawurlencode((string)($query['redirect_url'] ?? ''))];
            case 'posts': return self::postsApi($m, $id, $sub, $query, $b);
            case 'analytics': return self::analytics($id, $sub, $query);
            case 'inbox': return self::inbox($m, $seg, $query, $b);
            case 'ads': return self::ads($m, $seg, $query, $b);
            case 'media':
                if ($id === 'presign') { $n = self::newId(); return ['uploadUrl' => 'demo://upload/' . $n, 'publicUrl' => DEMO_BASE . '/uploads/demo/sim/' . $n, 'key' => $n]; }
                return ['success' => true];
            case 'tools':
                return ['valid' => true, 'errors' => [], 'warnings' => [], 'results' => []];
            case 'queue':
                if ($id === 'preview') { $o = []; for ($i = 1; $i <= 10; $i++) $o[] = gmdate('Y-m-d\TH:00:00.000\Z', strtotime('+' . $i . ' day 17:00 UTC')); return ['slots' => $o, 'times' => $o]; }
                if ($id === 'slots') {
                    $qid = (string)($query['queueId'] ?? $b['queueId'] ?? '');
                    if ($m === 'GET') return ['queues' => array_values(self::all('queue'))];
                    if ($m === 'DELETE') { if ($qid !== '') self::del('queue', $qid); return ['success' => true]; }
                    if ($m === 'PUT' && $qid !== '') { $r = array_merge(self::get('queue', $qid) ?? ['_id' => $qid, 'id' => $qid], array_diff_key($b, ['queueId' => 1, 'profileId' => 1]), ['updatedAt' => self::now()]); self::put('queue', $qid, $r); return ['success' => true, 'queue' => $r]; }
                    $nid = self::newId(); $r = array_diff_key($b, ['profileId' => 1]) + ['_id' => $nid, 'id' => $nid, 'active' => true, 'createdAt' => self::now()]; self::put('queue', $nid, $r); return ['success' => true, 'queue' => $r];
                }
                return self::generic($m, 'queue', null, $query, $b, 'queues');
            case 'webhooks': return ['success' => true, 'webhooks' => []];
            case 'whatsapp':
                if ($id === 'templates') return self::generic($m, 'wa_templates', $seg[2] ?? null, $query, $b, 'templates');
                if ($id === 'business-profile') return ['businessProfile' => ['about' => 'Demo', 'description' => 'حساب واتساب أعمال افتراضي للتجربة', 'email' => 'hello@example.com', 'websites' => ['https://example.com']], 'success' => true];
                if ($id === 'number-info') return ['displayPhoneNumber' => '+966 55 500 0000', 'verifiedName' => 'Demo', 'qualityRating' => 'GREEN', 'messagingLimitTier' => 'TIER_10K'];
                return ['success' => true];
            case 'sms': case 'voice': case 'rcs': case 'branded-calling':
                if ($m !== 'GET') { demo_sim_log($res); return ['success' => true, 'simulated' => true, 'id' => self::newId(), 'status' => 'queued', 'estimatedCost' => 0]; }
                return ['data' => [], 'agents' => [], 'identities' => [], 'registrations' => $res === 'sms' && $id === 'registrations' ? array_values(self::all('sms_registrations')) : [], 'optOuts' => [], 'estimate' => ['cost' => 0]];
            case 'phone-numbers':
                if ($id === 'countries') return ['countries' => [
                    ['code' => 'SA', 'name' => 'Saudi Arabia', 'monthlyCents' => 1500, 'types' => ['mobile', 'local'], 'needsKyc' => false], ['code' => 'AE', 'name' => 'United Arab Emirates', 'monthlyCents' => 1200, 'types' => ['local', 'mobile'], 'needsKyc' => false],
                    ['code' => 'KW', 'name' => 'Kuwait', 'monthlyCents' => 1800, 'types' => ['mobile'], 'needsKyc' => false], ['code' => 'EG', 'name' => 'Egypt', 'monthlyCents' => 900, 'types' => ['mobile', 'local'], 'needsKyc' => false],
                    ['code' => 'US', 'name' => 'United States', 'monthlyCents' => 300, 'types' => ['local', 'toll_free'], 'needsKyc' => false], ['code' => 'GB', 'name' => 'United Kingdom', 'monthlyCents' => 500, 'types' => ['local', 'mobile'], 'needsKyc' => false]]];
                if ($id === 'available') { // أرقام وهمية من نطاقات 555 (مش قابلة للاستخدام الحقيقي)
                    $cc = ['SA' => ['+96655501', 'الرياض', 1500], 'AE' => ['+97145550', 'دبي', 1200], 'KW' => ['+9655550', 'الكويت', 1800], 'EG' => ['+2010555', 'القاهرة', 900], 'US' => ['+1202555', 'Washington', 300], 'GB' => ['+4420795', 'London', 500]];
                    $co = strtoupper((string)($query['country'] ?? 'SA')); [$pre, $loc, $cents] = $cc[$co] ?? $cc['SA']; mt_srand(crc32($co . ($query['areaCode'] ?? '') . date('Ymd'))); $out = [];
                    for ($i = 0; $i < (int)min(20, max(1, (int)($query['limit'] ?? 20))); $i++) $out[] = ['phoneNumber' => $pre . str_pad((string)mt_rand(0, 9999), 4, '0', STR_PAD_LEFT), 'locality' => $loc, 'country' => $co, 'numberType' => (string)($query['numberType'] ?? 'mobile') ?: 'mobile', 'features' => ['sms', 'voice'], 'monthlyCents' => $cents, 'bestEffort' => false];
                    return ['numbers' => $out, 'data' => $out];
                }
                if ($id === 'purchase' && $m === 'POST') { // شراء محاكى: من غير دفع ولا بيانات بطاقة
                    demo_sim_log('phone_buy');
                    foreach (self::all('phone_numbers') as $x) if (($x['phoneNumber'] ?? '') === ($b['phoneNumber'] ?? '') && ($x['status'] ?? '') !== 'released') return ['status' => 'already_purchased', 'phoneNumber' => $x];
                    $nid = self::newId(); $co = (string)($b['country'] ?? 'SA');
                    $r = ['_id' => $nid, 'id' => $nid, 'phoneNumber' => (string)($b['phoneNumber'] ?? ''), 'country' => $co, 'numberType' => (string)($b['numberType'] ?? 'mobile'), 'status' => 'active',
                        'monthlyCents' => ['SA' => 1500, 'AE' => 1200, 'KW' => 1800, 'EG' => 900, 'US' => 300, 'GB' => 500][$co] ?? 1000, 'smsCapable' => true, 'smsRequested' => !empty($b['wantsSms']), 'smsSendApproved' => !empty($b['wantsSms']),
                        'pstnVoiceEnabled' => true, 'hostedByZernio' => true, 'features' => ['sms', 'voice'], 'demo' => true, 'createdAt' => self::now(), 'renewsAt' => gmdate('c', time() + 30 * 86400)];
                    self::put('phone_numbers', $nid, $r);
                    return ['status' => 'active', 'simulated' => true, 'phoneNumber' => $r];
                }
                if ($m === 'DELETE' && $id) { $r = self::get('phone_numbers', $id); if ($r) { $r['status'] = 'released'; $r['releasedAt'] = self::now(); self::put('phone_numbers', $id, $r); } demo_sim_log('phone_release'); return ['success' => true, 'simulated' => true]; }
                if ($m === 'GET' && ($id === null || $id === '')) { $rows = array_values(self::all('phone_numbers')); return ['numbers' => $rows, 'data' => $rows]; }
                if ($id === 'kyc') return ['status' => 'approved'];
                return self::generic($m, 'phone_numbers', $id, $query, $b, 'phoneNumbers');
            case 'calls': return self::generic($m, 'calls', $id, $query, $b, 'calls');
            case 'contacts': return self::generic($m, 'contacts', $id, $query, $b, 'contacts');
            case 'workflows': return self::generic($m, 'workflows', $id, $query, $b, 'workflows', $sub);
            case 'sequences': return self::generic($m, 'sequences', $id, $query, $b, 'sequences', $sub);
            case 'broadcasts': return self::generic($m, 'broadcasts', $id, $query, $b, 'broadcasts', $sub);
            case 'comment-automations': return self::generic($m, 'comment_automations', $id, $query, $b, 'automations', $sub);
        }
        return $m === 'GET' ? ['data' => [], 'success' => true] : ['success' => true, 'simulated' => true];
    }

    /** CRUD عام لأي مجموعة */
    private static function generic(string $m, string $coll, ?string $id, array $q, array $b, string $key, ?string $sub = null): array
    {
        if ($m === 'GET' && ($id === null || $id === '')) {
            $rows = array_values(self::all($coll));
            usort($rows, function ($a, $c) { return strcmp((string)($c['createdAt'] ?? ''), (string)($a['createdAt'] ?? '')); });
            $p = self::page($rows, $q + ['limit' => 100], $key); $p['data'] = $p[$key]; return $p;
        }
        if ($m === 'GET') { $r = self::get($coll, $id) ?? []; return $r + ['data' => $r, rtrim($key, 's') => $r]; }
        if ($m === 'DELETE') { if ($id) self::del($coll, $id); return ['success' => true]; }
        if ($id && $sub) { // أفعال زي /sequences/{id}/enroll أو /broadcasts/{id}/send أو /workflows/{id}/test
            $r = self::get($coll, $id) ?? ['_id' => $id];
            if (in_array($sub, ['send', 'start', 'activate', 'enroll', 'test', 'run'], true)) { $r['status'] = $sub === 'test' ? ($r['status'] ?? 'active') : ($sub === 'send' ? 'sent' : 'active'); $r['lastRunAt'] = self::now(); $r['runs'] = (int)($r['runs'] ?? 0) + 1; demo_sim_log($coll . '_' . $sub); }
            if (in_array($sub, ['pause', 'stop', 'deactivate'], true)) $r['status'] = 'paused';
            self::put($coll, $id, $r);
            return ['success' => true, 'simulated' => true, rtrim($key, 's') => $r, 'data' => $r];
        }
        if ($id) { $r = array_merge(self::get($coll, $id) ?? ['_id' => $id, 'createdAt' => self::now()], $b, ['updatedAt' => self::now()]); self::put($coll, $id, $r); return ['success' => true, rtrim($key, 's') => $r, 'data' => $r] + $r; }
        if ($id === null && isset($b['contacts']) && is_array($b['contacts'])) { $n = 0; foreach ($b['contacts'] as $c) { $nid = self::newId(); self::put($coll, $nid, (array)$c + ['_id' => $nid, 'id' => $nid, 'createdAt' => self::now()]); $n++; } return ['success' => true, 'created' => $n, 'imported' => $n]; }
        $nid = self::newId();
        $r = $b + ['_id' => $nid, 'id' => $nid, 'status' => $b['status'] ?? 'active', 'createdAt' => self::now()];
        self::put($coll, $nid, $r);
        return ['success' => true, rtrim($key, 's') => $r, 'data' => $r] + $r;
    }

    private static function postsApi(string $m, ?string $id, ?string $sub, array $q, array $b): array
    {
        if ($m === 'GET' && !$id) return self::page(self::posts($q), $q, 'posts');
        if ($m === 'GET') { $p = self::get('posts', $id); if (!$p) throw new ZernioException('Post not found', 404); return ['post' => $p]; }
        if ($m === 'DELETE') { self::del('posts', $id); return ['success' => true]; }
        if ($id === 'bulk-upload') { demo_sim_log('bulk'); return ['success' => true, 'created' => 0, 'errors' => []]; }
        if ($m === 'POST' && !$id) return ['post' => self::savePost(self::newId(), $b, null), 'message' => 'ok'];
        $old = self::get('posts', (string)$id);
        if (!$old) throw new ZernioException('Post not found', 404);
        if ($sub) { // retry / unpublish / ...
            if ($sub === 'retry') { $old['status'] = 'published'; $old['publishedAt'] = self::now(); foreach ($old['platforms'] as &$pp) { $pp['status'] = 'published'; } unset($pp); }
            if ($sub === 'unpublish') $old['status'] = 'draft';
            self::put('posts', $id, $old); return ['post' => $old, 'success' => true];
        }
        return ['post' => self::savePost((string)$id, $b, $old)];
    }

    /** إنشاء/تعديل منشور: الحالة بتتحدد زي الخدمة الحقيقية (نشر فوري = منشور، ميعاد = مجدول، غير كده مسودة) */
    private static function savePost(string $id, array $b, ?array $old): array
    {
        $p = $old ?? ['_id' => $id, 'createdAt' => self::now(), 'analytics' => []];
        foreach (['content', 'mediaItems', 'timezone', 'queueId', 'tags', 'title'] as $k) if (array_key_exists($k, $b)) $p[$k] = $b[$k];
        $accs = self::all('accounts');
        if (isset($b['platforms'])) {
            $p['platforms'] = array_map(function ($x) use ($accs) { $aid = is_array($x['accountId'] ?? null) ? ($x['accountId']['_id'] ?? '') : (string)($x['accountId'] ?? ''); $a = $accs[$aid] ?? null; return $x + ['accountId' => $aid, 'platform' => $a['platform'] ?? ($x['platform'] ?? ''), 'status' => 'pending', 'username' => $a['username'] ?? '']; }, (array)$b['platforms']);
            $p['platform'] = $p['platforms'][0]['platform'] ?? '';
        }
        if (!empty($b['publishNow'])) { $p['status'] = 'published'; $p['publishedAt'] = self::now(); $p['scheduledFor'] = $p['publishedAt']; }
        elseif (!empty($b['scheduledFor'])) { $p['scheduledFor'] = $b['scheduledFor']; $p['status'] = strtotime((string)$b['scheduledFor']) <= time() ? 'published' : 'scheduled'; if ($p['status'] === 'published') $p['publishedAt'] = self::now(); }
        elseif (!empty($b['isDraft']) || !$old) $p['status'] = $old['status'] ?? 'draft';
        foreach ((array)($p['platforms'] ?? []) as $i => $x) {
            $p['platforms'][$i]['status'] = $p['status'] === 'published' ? 'published' : ($p['status'] === 'scheduled' ? 'scheduled' : 'draft');
            if ($p['status'] === 'published') { $p['platforms'][$i]['publishedAt'] = $p['publishedAt']; $p['platforms'][$i]['platformPostId'] = $p['platforms'][$i]['platformPostId'] ?? 'sim_' . substr($id, 0, 10); $p['platforms'][$i]['platformPostUrl'] = '#demo-simulated-post'; }
        }
        if ($p['status'] === 'published' && empty($p['analytics']['impressions'])) $p['analytics'] = ['impressions' => 0, 'reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0, 'engagementRate' => 0];
        $p['updatedAt'] = self::now();
        if ($p['status'] === 'published') demo_sim_log('publish');
        return self::put('posts', $id, $p);
    }

    /** المنشورات المجدولة اللي ميعادها فات بتتحول لمنشورة (محاكاة المجدول) */
    public static function publishDue(int $wid): void
    {
        $st = db()->prepare("SELECT zid, data FROM demo_z WHERE scope = ? AND coll = 'posts' AND status = 'scheduled' AND deleted = 0 AND ts <= ? LIMIT 50");
        $st->execute(['w:' . $wid, time()]);
        foreach ($st->fetchAll() as $r) {
            $p = json_decode((string)$r['data'], true); if (!is_array($p)) continue;
            $p['status'] = 'published'; $p['publishedAt'] = $p['scheduledFor'] ?? self::now();
            foreach ((array)($p['platforms'] ?? []) as $i => $_) { $p['platforms'][$i]['status'] = 'published'; $p['platforms'][$i]['publishedAt'] = $p['publishedAt']; $p['platforms'][$i]['platformPostId'] = 'sim_' . substr($r['zid'], 0, 10); }
            $seed = crc32($r['zid']); $imp = 800 + $seed % 4200;
            $p['analytics'] = ['impressions' => $imp, 'reach' => (int)($imp * .72), 'likes' => (int)($imp * .045), 'comments' => (int)($imp * .006), 'shares' => (int)($imp * .004), 'saves' => (int)($imp * .005), 'clicks' => (int)($imp * .012), 'views' => (int)($imp * .4), 'engagementRate' => round(6.0 + ($seed % 30) / 10, 2)];
            self::put('posts', $r['zid'], $p, $wid);
        }
        // كمان القالب: المنشورات المجدولة في القالب اللي فات ميعادها بتظهر منشورة للزائر (من غير تعديل القالب)
    }

    private static function followerStats(array $q): array
    {
        $accs = array_values(self::all('accounts')); $out = ['accounts' => [], 'stats' => []];
        $from = strtotime((string)($q['fromDate'] ?? gmdate('Y-m-d', time() - 29 * 86400))); $to = strtotime((string)($q['toDate'] ?? gmdate('Y-m-d')));
        $days = max(1, (int)round(($to - $from) / 86400));
        foreach ($accs as $a) {
            if (!empty($q['accountId']) && $q['accountId'] !== $a['_id']) continue;
            $cur = (int)($a['followersCount'] ?? 0); if ($cur <= 0) continue;
            $g = (float)($a['_growthDaily'] ?? 0.0007);
            $start = (int)round($cur / pow(1 + $g, ($to - $from) / 86400 + (time() - $to) / 86400));
            $pts = []; for ($i = 0; $i <= $days; $i += max(1, (int)floor($days / 60))) { $d = $from + $i * 86400; $pts[] = ['date' => gmdate('Y-m-d', $d), 'followers' => (int)round($start * pow(1 + $g, $i))]; }
            $end = (int)round($start * pow(1 + $g, $days));
            $out['accounts'][] = ['_id' => $a['_id'], 'accountId' => $a['_id'], 'platform' => $a['platform'], 'username' => $a['username'], 'currentFollowers' => $end, 'growth' => $end - $start, 'growthPercentage' => $start ? round(($end - $start) / $start * 100, 2) : 0];
            $out['stats'][$a['_id']] = $pts;
        }
        return $out;
    }

    private static function analytics(?string $id, ?string $sub, array $q): array
    {
        $pub = array_values(array_filter(self::posts($q + ['status' => 'published']), function ($p) { return ($p['status'] ?? '') === 'published'; }));
        if ($id === null || $id === '') {
            foreach ($pub as &$p) { $p['platform'] = $p['platform'] ?? ($p['platforms'][0]['platform'] ?? ''); $p['publishedAt'] = self::postDate($p); } unset($p);
            $r = self::page($pub, $q, 'posts');
            $t = ['impressions' => 0, 'reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'clicks' => 0, 'views' => 0];
            foreach ($pub as $p) foreach ($t as $k => $_) $t[$k] += (int)($p['analytics'][$k] ?? 0);
            $r['overview'] = $t + ['totalPosts' => count($pub), 'publishedPosts' => count($pub)];
            return $r;
        }
        if ($id === 'daily-metrics') {
            $by = [];
            foreach ($pub as $p) {
                $d = substr(self::postDate($p), 0, 10); $a = (array)($p['analytics'] ?? []);
                $x = $by[$d] ?? ['date' => $d, 'postCount' => 0, 'platforms' => [], 'metrics' => ['impressions' => 0, 'reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0]];
                $x['postCount']++; foreach ($x['metrics'] as $k => $_) $x['metrics'][$k] += (int)($a[$k] ?? 0);
                $pl = $p['platform'] ?? ''; $x['platforms'][$pl] = ($x['platforms'][$pl] ?? 0) + 1;
                $by[$d] = $x;
            }
            ksort($by);
            $pb = []; // توزيع حسب المنصة (زي Zernio)
            foreach ($pub as $p) { $pl = (string)($p['platform'] ?? ($p['platforms'][0]['platform'] ?? '')); if ($pl === '') continue; $a = (array)($p['analytics'] ?? []);
                $x = $pb[$pl] ?? ['platform' => $pl, 'postCount' => 0, 'impressions' => 0, 'reach' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'clicks' => 0, 'views' => 0];
                $x['postCount']++; foreach (['impressions', 'reach', 'likes', 'comments', 'shares', 'saves', 'clicks', 'views'] as $k) $x[$k] += (int)($a[$k] ?? 0); $pb[$pl] = $x; }
            return ['dailyData' => array_values($by), 'platformBreakdown' => array_values($pb)];
        }
        if ($id === 'best-time') {
            $s = []; foreach ($pub as $p) { $t = strtotime(self::postDate($p)) + 3 * 3600; $k = (int)gmdate('w', $t) . '-' . (int)gmdate('G', $t); $s[$k][] = (float)($p['analytics']['engagementRate'] ?? 0); }
            $o = []; foreach ($s as $k => $v) { [$d, $h] = explode('-', $k); $o[] = ['day_of_week' => (int)$d, 'dayOfWeek' => (int)$d, 'hour' => (int)$h, 'avg_engagement' => round(array_sum($v) / count($v), 2), 'avgEngagement' => round(array_sum($v) / count($v), 2), 'post_count' => count($v), 'postCount' => count($v)]; }
            usort($o, function ($a, $b) { return $b['avgEngagement'] <=> $a['avgEngagement']; });
            return ['slots' => $o, 'data' => $o, 'bestTimes' => $o];
        }
        if ($id === 'posting-frequency') {
            $w = []; foreach ($pub as $p) { $k = gmdate('o-W', strtotime(self::postDate($p))); $w[$k][] = (float)($p['analytics']['engagementRate'] ?? 0); }
            $o = []; foreach ($w as $k => $v) $o[] = ['week' => $k, 'posts' => count($v), 'postsPerWeek' => count($v), 'avgEngagementRate' => round(array_sum($v) / count($v), 2)];
            return ['frequency' => $o, 'data' => $o];
        }
        if ($id === 'content-decay') return ['buckets' => [['label' => '0-6h', 'pct' => 41], ['label' => '6-24h', 'pct' => 27], ['label' => '1-3d', 'pct' => 18], ['label' => '3-7d', 'pct' => 9], ['label' => '7d+', 'pct' => 5]], 'data' => []];
        if ($id === 'post-timeline') return ['timeline' => [], 'data' => []];
        if ($id === 'dashboard') { $o = self::analytics(null, null, $q)['overview']; return ['overview' => $o, 'data' => $o]; }
        if ($sub === 'demographics' || $sub === 'online-followers') {
            return ['demographics' => ['age' => [['label' => '18-24', 'value' => 22], ['label' => '25-34', 'value' => 41], ['label' => '35-44', 'value' => 24], ['label' => '45+', 'value' => 13]], 'gender' => [['label' => 'female', 'value' => 54], ['label' => 'male', 'value' => 46]], 'city' => [['label' => 'Riyadh', 'value' => 38], ['label' => 'Jeddah', 'value' => 24], ['label' => 'Dammam', 'value' => 14], ['label' => 'Makkah', 'value' => 8]], 'country' => [['label' => 'SA', 'value' => 82], ['label' => 'AE', 'value' => 7], ['label' => 'KW', 'value' => 5]]], 'hours' => array_map(function ($h) { return ['hour' => $h, 'value' => (int)(40 + 60 * sin(($h - 6) / 24 * M_PI) ** 2)]; }, range(0, 23))];
        }
        if ($sub === 'search-keywords') return ['keywords' => [['keyword' => 'قريب مني', 'impressions' => 4200], ['keyword' => 'أفضل', 'impressions' => 3100]]];
        return ['data' => [], 'dailyData' => [], 'stats' => []];
    }

    private static function inbox(string $m, array $seg, array $q, array $b): array
    {
        $kind = $seg[1] ?? ''; $id = isset($seg[2]) ? rawurldecode($seg[2]) : null; $sub = $seg[3] ?? null;
        if ($kind === 'conversations') {
            if ($id === 'search') { $s = mb_strtolower((string)($q['q'] ?? $q['query'] ?? '')); $rows = array_values(array_filter(self::all('conversations'), function ($c) use ($s) { foreach ((array)($c['_messages'] ?? []) as $x) if ($s !== '' && mb_strpos(mb_strtolower((string)$x['message']), $s) !== false) return true; return $s !== '' && mb_strpos(mb_strtolower((string)$c['participantName']), $s) !== false; })); return ['data' => array_map([self::class, 'convOut'], $rows), 'pagination' => ['hasMore' => false]]; }
            if ($m === 'GET' && !$id) {
                $rows = array_values(self::all('conversations'));
                if (!empty($q['accountId'])) $rows = array_values(array_filter($rows, function ($c) use ($q) { return $c['accountId'] === $q['accountId']; }));
                if (!empty($q['platform'])) $rows = array_values(array_filter($rows, function ($c) use ($q) { return $c['platform'] === $q['platform']; }));
                if (($q['status'] ?? '') !== '') $rows = array_values(array_filter($rows, function ($c) use ($q) { return ($c['status'] ?? 'active') === $q['status']; }));
                usort($rows, function ($a, $c) { return strcmp((string)$c['updatedTime'], (string)$a['updatedTime']); });
                $p = self::page(array_map([self::class, 'convOut'], $rows), $q + ['limit' => 50], 'data'); return $p;
            }
            $c = self::get('conversations', (string)$id); if (!$c) throw new ZernioException('Conversation not found', 404);
            if ($m === 'GET' && $sub === 'messages') { $msgs = (array)($c['_messages'] ?? []); return ['messages' => $msgs, 'data' => $msgs, 'pagination' => ['hasMore' => false]]; }
            if ($m === 'GET') return ['data' => self::convOut($c), 'conversation' => self::convOut($c)];
            if ($m === 'POST' && $sub === 'messages') {
                $msg = ['id' => self::newId(), 'message' => (string)($b['message'] ?? ''), 'direction' => 'outgoing', 'createdAt' => self::now(), 'attachments' => !empty($b['attachmentUrl']) ? [['url' => $b['attachmentUrl'], 'type' => $b['attachmentType'] ?? 'file']] : []];
                $c['_messages'][] = $msg; $c['lastMessage'] = $msg['message']; $c['updatedTime'] = $msg['createdAt']; $c['unreadCount'] = 0;
                self::put('conversations', $id, $c); demo_sim_log('message');
                return ['success' => true, 'data' => $msg, 'message' => $msg, 'simulated' => true];
            }
            if ($sub === 'read') { $c['unreadCount'] = 0; self::put('conversations', $id, $c); return ['success' => true]; }
            if ($m === 'DELETE') { if ($sub === 'messages' && isset($seg[4])) { $c['_messages'] = array_values(array_filter($c['_messages'], function ($x) use ($seg) { return $x['id'] !== $seg[4]; })); self::put('conversations', $id, $c); } else self::del('conversations', $id); return ['success' => true]; }
            $c = array_merge($c, array_intersect_key($b, array_flip(['status', 'labels', 'archived']))); self::put('conversations', $id, $c); return ['success' => true, 'data' => self::convOut($c)];
        }
        if ($kind === 'comments') {
            if ($m === 'GET' && !$id) {
                $rows = array_values(self::all('commented'));
                if (!empty($q['platform'])) $rows = array_values(array_filter($rows, function ($c) use ($q) { return $c['platform'] === $q['platform']; }));
                usort($rows, function ($a, $c) { return strcmp((string)$c['createdTime'], (string)$a['createdTime']); });
                return self::page(array_map(function ($p) { $o = $p; unset($o['_comments']); $o['commentCount'] = count($p['_comments'] ?? []); return $o; }, $rows), $q + ['limit' => 50], 'data');
            }
            $p = self::get('commented', (string)$id); if (!$p) throw new ZernioException('Post not found', 404);
            if ($m === 'GET') return ['comments' => array_values(array_filter((array)$p['_comments'], function ($c) { return empty($c['_deleted']); }))];
            if ($m === 'DELETE') { foreach ($p['_comments'] as &$c) if ($c['id'] === ($q['commentId'] ?? '')) $c['_deleted'] = 1; unset($c); self::put('commented', $id, $p); return ['success' => true]; }
            if ($sub) { foreach ($p['_comments'] as &$c) if ($c['id'] === rawurldecode((string)$sub)) $c['isHidden'] = ($seg[4] ?? '') !== 'unhide'; unset($c); self::put('commented', $id, $p); return ['success' => true]; }
            $r = ['id' => self::newId(), 'message' => (string)($b['message'] ?? ''), 'createdTime' => self::now(), 'from' => ['name' => $p['_brand'] ?? 'Brand', 'id' => 'me'], 'isHidden' => false];
            $done = false; if (!empty($b['commentId'])) foreach ($p['_comments'] as &$c) if ($c['id'] === $b['commentId']) { $c['replies'][] = $r; $done = true; } unset($c);
            if (!$done) $p['_comments'][] = $r + ['replies' => [], 'canReply' => true, 'canHide' => true, 'canDelete' => true];
            self::put('commented', $id, $p); demo_sim_log('comment_reply');
            return ['success' => true, 'data' => $r, 'comment' => $r];
        }
        if ($kind === 'reviews') {
            if ($m === 'GET') { $rows = array_values(self::all('reviews')); return ['reviews' => $rows, 'data' => $rows, 'pagination' => ['hasMore' => false]]; }
            $r = self::get('reviews', (string)$id) ?? []; if ($m === 'DELETE') unset($r['reply']); else $r['reply'] = ['comment' => (string)($b['message'] ?? $b['comment'] ?? ''), 'updateTime' => self::now()];
            if ($id) self::put('reviews', $id, $r); return ['success' => true];
        }
        if ($kind === 'labels') return self::generic($m, 'labels', $id, $q, $b, 'labels');
        return ['data' => []];
    }
    private static function convOut(array $c): array { $o = $c; unset($o['_messages']); return $o; }

    private static function ads(string $m, array $seg, array $q, array $b): array
    {
        $kind = $seg[1] ?? ''; $id = isset($seg[2]) ? rawurldecode($seg[2]) : null;
        if ($kind === 'accounts') { $rows = array_values(self::all('ad_accounts')); return ['accounts' => $rows, 'adAccounts' => $rows, 'data' => $rows]; }
        if ($kind === 'campaigns' && $m === 'GET') {
            $rows = array_values(self::all('campaigns'));
            foreach (['platform', 'status'] as $f) if (!empty($q[$f])) $rows = array_values(array_filter($rows, function ($c) use ($q, $f) { return ($c[$f] ?? '') === $q[$f]; }));
            if (!empty($q['adAccountId'])) $rows = array_values(array_filter($rows, function ($c) use ($q) { return $c['platformAdAccountId'] === $q['adAccountId']; }));
            // المقاييس بتتحسب من البيانات اليومية للفترة المطلوبة (مش أرقام ثابتة)
            $from = isset($q['fromDate']) ? strtotime($q['fromDate'] . ' UTC') : time() - 29 * 86400; $to = isset($q['toDate']) ? strtotime($q['toDate'] . ' 23:59:59 UTC') : time();
            foreach ($rows as &$c) $c['metrics'] = self::campMetrics($c, $from, $to); unset($c);
            usort($rows, function ($a, $c) { return ($c['metrics']['spend'] ?? 0) <=> ($a['metrics']['spend'] ?? 0); });
            return self::page($rows, $q + ['limit' => 100], 'campaigns');
        }
        if ($kind === 'campaigns' || $kind === 'ad-sets' || ($kind !== '' && $m === 'PUT' && $id === null)) {
            $cid = $kind === 'campaigns' ? (string)$id : (string)($b['campaignId'] ?? $id ?? $kind);
            $c = self::get('campaigns', $cid);
            if ($c && $m === 'PUT') { if (isset($b['status'])) $c['status'] = strtolower((string)$b['status']) === 'paused' ? 'paused' : 'active'; if (isset($b['budget'])) $c['budget'] = $b['budget']; if (isset($b['dailyBudget'])) $c['campaignBudget'] = ['daily' => (float)$b['dailyBudget']]; self::put('campaigns', $cid, $c); return ['success' => true, 'campaign' => $c]; }
            if ($m === 'POST') return self::newCampaign($b);
            return ['success' => true];
        }
        if ($kind === 'create' || $kind === 'boost') return self::newCampaign($b + ['_boost' => $kind === 'boost']);
        if ($kind === 'tree') { $rows = array_values(self::all('campaigns')); return ['campaigns' => array_map(function ($c) { return $c + ['adSets' => [['id' => $c['platformCampaignId'] . '_as1', 'name' => 'المجموعة الرئيسية', 'status' => $c['status'], 'ads' => [['id' => $c['platformCampaignId'] . '_ad1', 'name' => 'إعلان 1', 'status' => $c['status']]]]]]; }, $rows)]; }
        if ($kind === 'leads') { $rows = array_values(self::all('ad_leads')); return self::page($rows, $q + ['limit' => 100], 'leads') + ['data' => $rows]; }
        if ($kind === 'lead-forms') return ['forms' => [['id' => 'form_demo_1', 'name' => 'نموذج طلب عرض سعر', 'status' => 'ACTIVE', 'leadsCount' => count(self::all('ad_leads'))]]];
        if ($kind === 'audiences') return self::generic($m, 'audiences', $id, $q, $b, 'audiences');
        if ($kind === 'targeting') { if (($seg[2] ?? '') === 'reach-estimate') return ['users' => 1850000, 'estimate' => ['lower' => 1400000, 'upper' => 2300000]]; return ['data' => [['id' => '6003139266461', 'name' => 'Interior design', 'audience_size' => 4200000], ['id' => '6003020834693', 'name' => 'Online shopping', 'audience_size' => 9100000]]]; }
        return ['data' => []];
    }

    private static function campMetrics(array $c, int $from, int $to): array
    {
        $t = ['spend' => 0.0, 'impressions' => 0, 'reach' => 0, 'clicks' => 0, 'conversions' => 0, 'leads' => 0, 'purchases' => 0, 'purchaseValue' => 0.0];
        foreach ((array)($c['_daily'] ?? []) as $d => $x) {
            $ts = strtotime($d . ' 12:00 UTC'); if ($ts < $from || $ts > $to) continue;
            foreach ($t as $k => $_) $t[$k] += $x[$k] ?? 0;
        }
        $t['spend'] = round($t['spend'], 2);
        $t['ctr'] = $t['impressions'] ? round($t['clicks'] / $t['impressions'] * 100, 2) : 0;
        $t['cpc'] = $t['clicks'] ? round($t['spend'] / $t['clicks'], 2) : 0;
        $t['cpm'] = $t['impressions'] ? round($t['spend'] / $t['impressions'] * 1000, 2) : 0;
        $t['cpl'] = $t['leads'] ? round($t['spend'] / $t['leads'], 2) : 0;
        $t['cpa'] = $t['conversions'] ? round($t['spend'] / $t['conversions'], 2) : 0;
        $t['roas'] = $t['spend'] > 0 ? round($t['purchaseValue'] / $t['spend'], 2) : 0;
        return $t;
    }

    private static function newCampaign(array $b): array
    {
        $id = 'sim_' . substr(self::newId(), 0, 14);
        $acc = array_values(self::all('ad_accounts'))[0] ?? ['id' => 'act_demo', 'name' => 'Demo Ads', 'platform' => 'facebook'];
        $c = ['_id' => $id, 'platformCampaignId' => $id, 'campaignName' => (string)($b['name'] ?? $b['campaignName'] ?? 'حملة جديدة'), 'platform' => (string)($b['platform'] ?? $acc['platform']), 'platformAdAccountId' => $acc['id'], 'platformAdAccountName' => $acc['name'], 'status' => 'active', 'currency' => 'SAR', 'campaignBudget' => ['daily' => (float)($b['dailyBudget'] ?? $b['budget']['amount'] ?? 200)], 'adCount' => 1, 'objective' => (string)($b['objective'] ?? 'OUTCOME_TRAFFIC'), 'createdAt' => self::now(), '_daily' => [], '_simulated' => true];
        self::put('campaigns', $id, $c); demo_sim_log('ad_launch');
        return ['success' => true, 'simulated' => true, 'campaign' => $c, 'campaignId' => $id, 'id' => $id, 'adId' => $id . '_ad1'];
    }
}

function an_engagement_sim(array $p): float { $a = (array)($p['analytics'] ?? []); return (float)(($a['likes'] ?? 0) + ($a['comments'] ?? 0) + ($a['shares'] ?? 0) + ($a['saves'] ?? 0)); }
