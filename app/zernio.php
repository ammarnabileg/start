<?php
/**
 * الاتصال بـ Zernio API
 * https://docs.zernio.com
 */

class ZernioException extends Exception
{
    public $status;
    public function __construct(string $msg, int $status = 0)
    {
        parent::__construct($msg);
        $this->status = $status;
    }
}

/** إرسال جزئي أو بلا رد مؤكد. الحالة 0 دائمًا: لا يُعاد الإرسال تلقائيًّا */
class ZernioPartial extends ZernioException
{
    public $sent = [];     // منشورات أُنشئت فعلًا
    public $split = false; // المنشور مقسّم على أكثر من اتصال
    public function __construct(string $msg, array $sent = [], bool $split = false)
    {
        parent::__construct($msg, 0);
        $this->sent = $sent; $this->split = $split;
    }
}

class Zernio
{
    const BASE = 'https://zernio.com/api';

    private $key;

    public function __construct(?string $key = null)
    {
        $this->key = $key ?? connector_secret('zernio', 'api_key');
        if ($this->key === '') {
            throw new ZernioException(t('الشركة دي لسه مش مربوطة بخدمة النشر. صاحب الشركة يربطها من صفحة التكاملات.'));
        }
    }

    public static function configured(): bool
    {
        foreach (connections('zernio') as $c) {
            if (($c['credentials']['api_key'] ?? '') !== '') return true;
        }
        return false;
    }

    /** عنوان الخدمة (في الاختبارات بس ممكن يتوجه لسيرفر محلي) */
    // ZERNIO_BASE لو متحدد بيتحترم دايمًا (كان بيتحترم بس مع UI_FIXTURES، فسيرفر اختبار من غيره كان بيكلم Zernio الحقيقي)
    private static function base(): string { $b = (string)getenv('ZERNIO_BASE'); return $b !== '' ? $b : self::BASE; }

    /** تقدر تقفل الكاش لطلب معين (مثلاً زرار "تحديث") */
    public static $noCache = false;
    /** تُستدعى قبل أول قراءة تحتاج انتظار الخدمة: تعرض الصفحة هيكلها فورًا بدل أن ينتظر المستخدم صفحة بيضاء */
    public static $onMiss = null;
    private static function miss(): void { if (self::$onMiss) { $f = self::$onMiss; self::$onMiss = null; $f(); } }
    public static $oldest = 0; // أقدم نسخة محفوظة استُخدمت في هذا الطلب، لعرض «آخر تحديث»

    /** آخر طلب GET اترجّع من نسخة قديمة بسبب 429/5xx (مش بيانات طازة). بيتصفّر مع كل طلب GET مكاش. */
    public static $lastStale = false;
    /** عدد مرات استعمال نسخة قديمة منذ بداية الطلب: lastStale يخص آخر قراءة فقط */
    public static $staleN = 0;
    /** «تحديث» صفحة للعرض: نسخة قديمة أفضل من خطأ. ما عداه يطلب قراءة حية ليبني عليها تعديلًا، فلا تُعاد له نسخة قديمة من منشور أو طابور */
    public static $staleOk = false;
    /** للتحليلات: آخر نسخة محفوظة (حتى يوم) تُعرض فورًا، والصفحة تطلب الأحدث بعدها. swrAt: أقدم نسخة عُرضت */
    public static $swr = false; public static $swrAt = 0;
    private static function swr_ok(string $path): bool { return $path === '/v1/accounts' || self::slow_data($path); }
    private static function slow_data(string $path): bool { return (bool)preg_match('#^/v1/(analytics|accounts/follower-stats)#', $path); }

    /** مدة الحفظ المؤقت بالثواني لكل نوع بيانات (القراءة بس) */
    private static function ttl(string $path): int
    {
        $rules = [
            // التصنيفات بتتغير نادرًا (وأي تعديل من المنصة بيصفّر الكاش): كانت بتتطلب مع كل فتحة محادثة فيسبوك وكل تحديث تلقائي
            '#^/v1/inbox/labels#' => 600,
            '#^/v1/inbox/conversations/[^/]+/labels#' => 300,
            '#^/v1/inbox/conversations/[^/]+/messages#' => 8,
            '#^/v1/inbox/conversations#' => 15,
            '#^/v1/inbox/comments/#' => 20,
            '#^/v1/inbox/#' => 30,
            '#^/v1/analytics#' => 600,
            '#^/v1/accounts/follower-stats#' => 600,
            '#^/v1/accounts/[^/]+/(gmb-|linkedin-|facebook-|pinterest-boards)#' => 300,
            '#^/v1/accounts#' => 120,
            '#^/v1/profiles#' => 600,
            '#^/v1/posts#' => 30,
            '#^/v1/queue#' => 60,
            '#^/v1/ads/(campaigns|tree)$#' => 300, // أي تعديل يصفّر الكاش، وزر التحديث يتجاوزه
            '#^/v1/ads#' => 120,
            '#^/v1/(calls|phone-numbers|sms/registrations|rcs/agents|branded-calling/identities)$#' => 10, // تُطلب متوازية قبل الصفحة. إلغاءات الاشتراك تُقرأ حية دائمًا
            '#^/v1/connect/#' => 0, // روابط الربط لازم تكون جديدة كل مرة
            '#^/v1/media#' => 0,
        ];
        foreach ($rules as $rx => $sec) {
            if (preg_match($rx, $path)) return $sec;
        }
        return 30;
    }

    protected static function cacheDir(): ?string
    {
        $dir = UPLOADS_DIR . '/cache';
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) return null;
        return is_writable($dir) ? $dir : null;
    }

    /** "جيل" الكاش لكل مفتاح: أي تعديل بيزوّده، فكل البيانات القديمة بتتجاهل فوراً */
    /** للصفحات اللي عاملة كاش خاص (الرئيسية): بيتغير مع أي تعديل (نشر، رد، ربط حساب) */
    public function dataVersion(): string { return $this->cacheGen(); }

    /** نسخة قوائم المنشورات: تتغير مع كل كتابة من أي مدخل للمنصة (المساعد الخارجي على العنوان القديم له مجلد حفظ آخر، والسجل واحد) */
    public function postsVersion(): string { return $this->cacheGen() . '|' . self::postStamp(); }
    private static function postStamp(): string
    {
        static $m = []; $w = (int)(ws('id') ?? 0); if (isset($m[$w])) return $m[$w];
        try { $q = db()->prepare("SELECT MAX(id) FROM activity_log WHERE workspace_id = ? AND created_at > NOW() - INTERVAL 1 DAY AND action LIKE 'post.%'"); $q->execute([$w]); return $m[$w] = (string)$q->fetchColumn(); } catch (Throwable $e) { return $m[$w] = ''; }
    }

    /** «تحديث» صريح: يتجاهل كل ما حُفظ لهذا الاتصال، ويبقى الجلب المتوازي يعمل */
    public function freshen(): void { $this->bumpCacheGen(); $this->bumpSlowGen(); }

    private function cacheGen(): string
    {
        $dir = self::cacheDir();
        $f = $dir ? $dir . '/gen_' . sha1($this->key) : null;
        return ($f && is_file($f)) ? (string)@file_get_contents($f) : '0';
    }

    private function bumpCacheGen(): void
    {
        $dir = self::cacheDir();
        if ($dir) @file_put_contents($dir . '/gen_' . sha1($this->key), (string)microtime(true), LOCK_EX);
    }

    /** ملف النسخة المحفوظة. الإحصائيات لا يغيّرها رد أو تعليق: جيلها يتغير مع التحديث الصريح وتغيير الحسابات فقط */
    private function cacheFile(string $dir, string $path, array $q): string
    {
        $s = self::slow_data($path); $g = $s ? 's' . (string)@file_get_contents($dir . '/gens_' . sha1($this->key)) : $this->cacheGen() . $this->pathGen($path);
        $h = sha1($this->key . '|' . $g . '|' . $path . '?' . http_build_query($q));
        return $dir . '/' . substr($h, 0, 2) . '/' . $h . ($s ? '.s.json' : '.json');
    }
    private function bumpSlowGen(): void { if ($dir = self::cacheDir()) @file_put_contents($dir . '/gens_' . sha1($this->key), (string)microtime(true), LOCK_EX); }
    /** كل هذه القراءات محفوظة (ولو قديمة)؟ فتُعرض الصفحة بلا انتظار */
    public function hasSaved(array $reqs): bool
    {
        if (!($dir = self::cacheDir())) return false;
        foreach ($reqs as [$path, $q]) { $q = array_filter($q, function ($v) { return $v !== null && $v !== ''; }); ksort($q); $f = $this->cacheFile($dir, $path, $q); if (!is_file($f) || filemtime($f) <= time() - (self::swr_ok($path) ? 86400 : self::ttl($path))) return false; }
        return true;
    }

    /** جيل قوائم المحادثات وحدها: تعليم محادثة مقروءة يغيّر عدّادها فقط، فلا تُقرأ الحسابات والتصنيفات من جديد */
    private function pathGen(string $path): string
    {
        if (preg_match('#^/v1/posts(?:/[^/]+)?$#', $path)) return '|' . self::postStamp();
        if (!preg_match('#^/v1/inbox/conversations(?:/[^/]+)?$#', $path) || !($dir = self::cacheDir())) return '';
        return '|' . (string)@file_get_contents($dir . '/genc_' . sha1($this->key));
    }

    public function request(string $method, string $path, array $query = [], $body = null, bool $multipart = false): array
    {
        if (defined('DEMO_MODE') && DEMO_MODE) return DemoZernio::request($method, $path, $query, $body); // الديمو: محاكاة كاملة لخدمة النشر
        if ($method === 'GET') self::$lastStale = false;
        $ttl = $method === 'GET' ? self::ttl($path) : 0;
        $cacheFile = null;
        if ($ttl > 0 && ($dir = self::cacheDir())) {
            $q = array_filter($query, function ($v) { return $v !== null && $v !== ''; });
            ksort($q);
            $cacheFile = $this->cacheFile($dir, $path, $q); $mt0 = is_file($cacheFile) ? (int)filemtime($cacheFile) : 0; $old = $mt0 <= time() - $ttl;
            if (!self::$noCache && $mt0 && (!$old || self::$swr && self::swr_ok($path) && $mt0 > time() - 86400)) {
                $hit = json_decode((string)@file_get_contents($cacheFile), true);
                if (is_array($hit)) { if ($old) self::$swrAt = self::$swrAt ? min(self::$swrAt, $mt0) : $mt0; if (strpos($path, '/v1/ads/') === 0) { $mt = (int)filemtime($cacheFile); self::$oldest = self::$oldest ? min(self::$oldest, $mt) : $mt; } return $hit; }
            }
        }
        if ($method === 'GET' && $ttl > 0) self::miss();
        $sp = $method === 'GET' && sess_pause();
        try {
            try { $data = $this->send($method, $path, $query, $body, $multipart); } finally { sess_resume($sp); }
        } catch (ZernioException $ex) {
            if ($method !== 'GET' && ((int)$ex->status === 0 || $ex->status >= 500 || $ex->status === 408)) $this->bumpCacheGen(); // ربما نُفّذ التعديل: القراءة التالية من المصدر لا من نسخة قديمة
            // كتر الطلبات أو مشكلة مؤقتة: نرجّع آخر نسخة محفوظة بدل الخطأ
            if ($cacheFile && in_array($ex->status, [429, 500, 502, 503, 504], true) && !(self::$noCache && !self::$staleOk && preg_match('#^/v1/(posts|queue)\b#', $path)) && is_file($cacheFile)) {
                $stale = json_decode((string)@file_get_contents($cacheFile), true);
                if (is_array($stale)) { self::$lastStale = true; self::$staleN++; if (strpos($path, '/v1/ads/') === 0) { $mt = (int)filemtime($cacheFile); self::$oldest = self::$oldest ? min(self::$oldest, $mt) : $mt; } return $stale; }
            }
            throw $ex;
        }
        if ($method !== 'GET') {
            $this->bumpCacheGen(); // اتعمل تغيير: الكاش القديم مبقاش صالح
            if (preg_match('#^/v1/(accounts|connect|profiles)#', $path)) $this->bumpSlowGen();
        } elseif ($cacheFile) {
            @mkdir(dirname($cacheFile), 0750, true);
            $tmp = $cacheFile . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE)) !== false) @rename($tmp, $cacheFile);
            if (mt_rand(1, 200) === 1) self::cacheGc();
        }
        return $data;
    }

    /**
     * جلب كذا طلب قراءة في نفس الوقت (بدل واحد ورا التاني) وحفظهم في الكاش.
     * بعدها الطلبات العادية بتلاقيهم جاهزين، فوقت الصفحة = أبطأ طلب بس مش مجموعهم.
     * $reqs = [[path, query], ...]
     */
    public function prefetch(array $reqs, int $timeout = 15): ?array { $r = self::prefetchMany([[$this, $reqs]], $timeout); return $r === null ? null : $r[0]; }
    /** القراءات نفسها لأكثر من اتصال في دفعة واحدة: $lists = [[عميل، قراءات], ...]. تعيد مفاتيح الجاهز لكل عميل */
    public static function prefetchMany(array $lists, int $timeout = 15): ?array
    {
        $oks = array_fill(0, count($lists), []); // مفاتيح $reqs الجاهزة في الكاش بعد الجلب؛ null = لا جلب مسبق هنا
        if (defined('DEMO_MODE') && DEMO_MODE) return null; // الديمو: الطلبات العادية بتروح للمحاكي مباشرة
        if (self::$noCache || self::isSlow() || !function_exists('curl_multi_init') || !($dir = self::cacheDir())) return null;
        $mh = curl_multi_init(); $jobs = [];
        foreach ($lists as $li => [$me, $reqs]) foreach ($reqs as $rk => $r) {
            [$path, $query] = $r + [1 => []]; $ttl = self::ttl($path); if ($ttl <= 0) continue;
            $q = array_filter($query, function ($v) { return $v !== null && $v !== ''; }); ksort($q);
            $f = $me->cacheFile($dir, $path, $q);
            if (is_file($f) && filemtime($f) > time() - (self::$swr && self::swr_ok($path) ? 86400 : $ttl)) { $oks[$li][] = $rk; continue; } // جاهز في الكاش
            self::miss();
            $ch = net_curl_init(self::base() . $path . ($q ? '?' . http_build_query($q) : ''));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $me->key, 'Accept: application/json']]);
            curl_multi_add_handle($mh, $ch); $jobs[] = [$ch, $f, $rk, $li];
        }
        if ($jobs) {
            $sp = sess_pause();
            do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1.0); } while ($run && $st === CURLM_OK);
            sess_resume($sp);
            foreach ($jobs as [$ch, $f, $rk, $li]) {
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $raw = curl_multi_getcontent($ch);
                if ($code === 0 && $raw === '' && (curl_getinfo($ch, CURLINFO_TOTAL_TIME) >= 14)) self::markSlow(); // اتأخر لحد الحد: الخدمة بطيئة، باقي الطلبات ماتستناش
                // الأخطاء مابتتحفظش: الطلب العادي بعدين هيجربها ويتعامل مع الخطأ زي الأول
                // إلا حسابًا مربوطًا للنشر فقط: ليس فيه حسابات إعلانات، فلا نسأل عنه مرتين (نفس قاعدة ads_ad_accounts)
                if ($code === 422 && strpos((string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), '/v1/ads/accounts?') !== false && preg_match('/ads\b.{0,20}not connected|connect .{0,30}\bads\b.{0,10}first/i', (string)$raw)) { $code = 200; $raw = '{"accounts":[]}'; }
                if ($code >= 200 && $code < 300 && is_array($d = json_decode((string)$raw, true))) {
                    @mkdir(dirname($f), 0750, true); $tmp = $f . '.' . getmypid() . '.tmp';
                    if (@file_put_contents($tmp, json_encode($d, JSON_UNESCAPED_UNICODE)) !== false && @rename($tmp, $f)) $oks[$li][] = $rk;
                }
                curl_multi_remove_handle($mh, $ch); curl_close($ch);
            }
        }
        curl_multi_close($mh);
        return $oks;
    }

    /**
     * فحص عدة منشورات في نفس الوقت (POST متوازي) بدل واحد ورا التاني - فوقت الدفعة = أبطأ طلب بس.
     * بيرجّع مصفوفة بنفس ترتيب الإدخال؛ كل عنصر = رد Zernio، أو ['__error' => رسالة] لو فشل.
     * اللي يضرب 429/5xx بيتعاد مرة واحدة بعد ثانية.
     */
    public function validateBatch(array $posts): array
    {
        $n = count($posts);
        if ($n === 0) return [];
        if ($n === 1 || !function_exists('curl_multi_init') || (defined('DEMO_MODE') && DEMO_MODE)) {
            $out = [];
            foreach ($posts as $i => $p) {
                try { $out[$i] = $this->request('POST', '/v1/tools/validate/post', [], $p); }
                catch (ZernioException $ex) { $out[$i] = ['__error' => $ex->getMessage()]; }
            }
            return $out;
        }
        $run = function (array $idx) use ($posts) {
            $mh = curl_multi_init(); $hs = [];
            foreach ($idx as $i) {
                $ch = net_curl_init(self::base() . '/v1/tools/validate/post');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
                    CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_POSTFIELDS => json_encode($posts[$i], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key, 'Accept: application/json', 'Content-Type: application/json'],
                ]);
                curl_multi_add_handle($mh, $ch); $hs[$i] = $ch;
            }
            do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
            $out = [];
            foreach ($hs as $i => $ch) {
                $out[$i] = ['code' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), 'data' => json_decode((string)curl_multi_getcontent($ch), true)];
                curl_multi_remove_handle($mh, $ch); curl_close($ch);
            }
            curl_multi_close($mh);
            return $out;
        };
        // بنحدّد التزامن لـ8 في المرة (موجة ورا موجة) عشان مانضغطش على Zernio بـ25 اتصال دفعة واحدة
        $runAll = function (array $idx) use ($run) { $o = []; foreach (array_chunk($idx, 8) as $grp) foreach ($run($grp) as $i => $x) $o[$i] = $x; return $o; };
        $r = $runAll(array_keys($posts));
        $retry = [];
        foreach ($r as $i => $x) if (in_array($x['code'], [429, 500, 502, 503, 504], true)) $retry[] = $i;
        if ($retry) { sleep(1); foreach ($runAll($retry) as $i => $x) $r[$i] = $x; }
        $out = [];
        foreach ($posts as $i => $_p) {
            $code = $r[$i]['code']; $data = is_array($r[$i]['data']) ? $r[$i]['data'] : [];
            $out[$i] = ($code >= 200 && $code < 300) ? $data : ['__error' => self::errorMessage($code ?: 0, $data)];
        }
        return $out;
    }

    /**
     * تعديلات مستقلة ترسل معًا (8 في المرة) بدل واحد بعد الآخر. لا تُستعمل لما يُنشئ أو يُنفق مرتين إن تكرر.
     * $reqs = [مفتاح => [method, path, body]]، ويعيد لكل مفتاح الرد أو ZernioException. لا يعيد المحاولة بنفسه.
     * عند 429 ينتظر ثانيتين ويكمل بأربعة في المرة.
     */
    public function writeMany(array $reqs): array
    {
        $out = [];
        if (count($reqs) < 2 || !function_exists('curl_multi_init') || (defined('DEMO_MODE') && DEMO_MODE)) {
            foreach ($reqs as $k => [$m, $p, $b]) { try { $out[$k] = $this->request($m, $p, [], $b); } catch (ZernioException $e) { $out[$k] = $e; } }
            return $out;
        }
        $left = $reqs; $size = 8;
        while ($left) {
            $grp = array_slice($left, 0, $size, true); $left = array_diff_key($left, $grp); $mh = curl_multi_init(); $hs = []; $busy = false;
            foreach ($grp as $k => [$m, $p, $b]) {
                $ch = net_curl_init(self::base() . $p);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_POSTFIELDS => json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key, 'Accept: application/json', 'Content-Type: application/json']]);
                curl_multi_add_handle($mh, $ch); $hs[$k] = $ch;
            }
            do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1.0); } while ($run && $st === CURLM_OK);
            foreach ($hs as $k => $ch) {
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $d = json_decode((string)curl_multi_getcontent($ch), true); $d = is_array($d) ? $d : [];
                $out[$k] = $code >= 200 && $code < 300 ? $d : new ZernioException($code ? self::errorMessage($code, $d) : t('تعذّر الاتصال بخدمة النشر (Zernio) الآن. غالبًا مشكلة مؤقتة؛ حاول مرة أخرى بعد دقائق.'), $code);
                if ($code === 429) $busy = true;
                curl_multi_remove_handle($mh, $ch); curl_close($ch);
            }
            curl_multi_close($mh); if ($busy && $left) { $size = 4; sleep(2); }
        }
        $this->bumpCacheGen(); return $out;
    }

    /** تنظيف ملفات الكاش القديمة (أقدم من ساعة) */
    private static function cacheGc(): void
    {
        $dir = self::cacheDir();
        if (!$dir) return;
        foreach (glob($dir . '/*/*.json') ?: [] as $f) {
            if (@filemtime($f) < time() - (substr($f, -7) === '.s.json' ? 86400 : 3600)) @unlink($f);
        }
    }

    /** Zernio بطيء: بعد أول قراءة تتأخر، باقي الصفحة (والصفحات التانية لمدة دقيقة) ماتستناش - بيرجع الكاش القديم أو رسالة واضحة */
    private static $slow = false;
    private static function slowFlag(): string { return sys_get_temp_dir() . '/zernio_slow_' . md5(self::base()); }
    private static function isSlow(): bool { if (self::$slow) return true; $f = self::slowFlag(); return is_file($f) && @filemtime($f) > time() - 60; }
    private static function markSlow(): void { self::$slow = true; @touch(self::slowFlag()); }

    /** مفتاح يمنع تنفيذ الطلب التالي مرتين؛ يُستهلك مع أول إرسال */
    public static string $idem = '';
    /** منصات تقبل ملفات أقل من غيرها: تأخذ أول ما تقبله بترتيب النشر، والبقية تأخذ الكل */
    public const FEW_MEDIA = ['twitter' => 4, 'x' => 4, 'bluesky' => 4];
    public static function fitMedia(array $body): array
    {
        $m = array_values((array)($body['mediaItems'] ?? [])); if (!$m || !is_array($body['platforms'] ?? null)) return $body;
        foreach ($body['platforms'] as &$pl) {
            $mx = is_array($pl) ? (self::FEW_MEDIA[strtolower((string)($pl['platform'] ?? ''))] ?? 0) : 0;
            if ($mx && count($m) > $mx && empty($pl['customMedia'])) $pl['customMedia'] = array_slice($m, 0, $mx);
        } unset($pl);
        return $body;
    }

    private function send(string $method, string $path, array $query = [], $body = null, bool $multipart = false): array
    {
        if (!$multipart && is_array($body) && in_array($method, ['POST', 'PUT'], true) && preg_match('~^/v1/(posts(/[^/]+)?|tools/validate/post)$~', $path)) $body = self::fitMedia($body);
        $idem = $method === 'GET' ? '' : self::$idem; if ($idem !== '') self::$idem = '';
        $read = $method === 'GET';
        // القراءة (اللي بتملا الصفحات) مابتستناش Zernio وهو بطيء؛ النشر والإرسال بيحاولوا دايمًا (فعل مقصود من المستخدم)
        if ($read && self::isSlow()) throw new ZernioException(t('تعذّر الاتصال بخدمة النشر (Zernio) الآن. غالبًا مشكلة مؤقتة؛ حاول مرة أخرى بعد دقائق.'), 503);
        $url = self::base() . $path;
        $query = array_filter($query, function ($v) { return $v !== null && $v !== ''; });
        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        $headers = ['Authorization: Bearer ' . $this->key, 'Accept: application/json']; if ($idem !== '') $headers[] = 'Idempotency-Key: ' . $idem;
        $ch = net_curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => $read ? 15 : 120, // القراءة: 15 ثانية بالكتير (كانت 120 لكل طلب، والصفحة فيها كذا طلب ورا بعض)
            CURLOPT_CONNECTTIMEOUT => $read ? 6 : 15,
        ]);
        if ($body !== null) {
            if ($multipart) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            } else {
                $headers[] = 'Content-Type: application/json';
                $js = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($js === false) { curl_close($ch); error_log('Zernio body: ' . json_last_error_msg()); throw new ZernioException(t('لم يُرسل الطلب: في النص رموز تالفة. أعد كتابته ثم حاول.'), 422); } // نص تالف كان يُرسل فارغًا ويظهر «تم الحفظ»
                curl_setopt($ch, CURLOPT_POSTFIELDS, $js);
            }
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch); $errno = curl_errno($ch);
        curl_close($ch);

        if ($raw === false && $read && in_array($errno, [CURLE_OPERATION_TIMEDOUT, CURLE_COULDNT_CONNECT], true)) { self::markSlow(); error_log('Zernio slow/unreachable: ' . $err); throw new ZernioException(t('تعذّر الاتصال بخدمة النشر (Zernio) الآن. غالبًا مشكلة مؤقتة؛ حاول مرة أخرى بعد دقائق.'), 503); }
        if ($raw === false) {
            error_log('Zernio connect: ' . $err); // التفاصيل التقنية للوج بس، مش للعميل
            throw new ZernioException(t('تعذّر الاتصال بخدمة النشر (Zernio) الآن. غالبًا مشكلة مؤقتة؛ حاول مرة أخرى بعد دقائق.'));
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }
        if ($status >= 400) {
            throw new ZernioException(self::errorMessage($status, $data), $status);
        }
        return $data;
    }

    private static function errorMessage(int $status, array $data): string
    {
        $msg = $data['error']['message'] ?? $data['message'] ?? $data['error'] ?? '';
        if (is_array($msg)) {
            $msg = json_encode($msg, JSON_UNESCAPED_UNICODE);
        }
        if ($status === 401) {
            return t('مفتاح الـ API غير صحيح أو منتهي، أو الحساب محتاج إعادة ربط. ') . $msg;
        }
        if ($status === 429) {
            return t('Zernio بيقول إن الطلبات كتير. استنى دقيقة وجرب تاني.');
        }
        // الطابور: البروفايل مالوش مواعيد طابور أو مش مصرّح له
        if ($status === 403 && is_string($msg) && stripos($msg, 'queue') !== false) {
            return t('مش ممكن إضافة المنشور للطابور: الشركة لسه مالهاش مواعيد طابور محددة، أو الحساب مش مصرّح له. حدّد مواعيد الطابور الأول من صفحة «مواعيد الطابور»، أو اختر «جدولة» لوقت محدد.');
        }
        // Meta: رقم واتساب مربوط بس مش متسجل على Cloud API - مش هيبعت أي حاجة لحد ما يتسجل
        if (is_string($msg) && strpos($msg, '133010') !== false) {
            return t('رقم الواتساب ده مش متسجل عند Meta للإرسال، فمش هيبعت أي رسالة (نص أو صورة). سجّله من صفحة بروفايل واتساب ← "تسجيل الرقم للإرسال" بكود PIN من 6 أرقام.');
        }
        if ($status === 422 && is_string($msg) && preg_match('/token (has )?(expired|been revoked)|expired token|reconnect/i', $msg)) return t('انتهت صلاحية ربط هذا الحساب. أعد ربطه من صفحة «الحسابات المرتبطة».');
        if (is_string($msg) && function_exists('pub_err_dict') && ($nice = pub_err_dict($msg)) !== null) return $nice;
        return t('خطأ من Zernio (%s): %s', $status, $msg ?: t('غير معروف'));
    }

    /* ---------- البروفايلات والحسابات ---------- */

    public function profiles(): array
    {
        return $this->request('GET', '/v1/profiles')['profiles'] ?? [];
    }

    public function accounts(?string $profileId = null): array
    {
        return $this->request('GET', '/v1/accounts', ['profileId' => $profileId, 'category' => 'social'])['accounts'] ?? [];
    }

    public function allAccounts(?string $profileId = null): array
    {
        return $this->request('GET', '/v1/accounts', ['profileId' => $profileId])['accounts'] ?? [];
    }

    public function connectUrl(string $platform, string $profileId, string $redirect): string
    {
        $r = $this->request('GET', '/v1/connect/' . rawurlencode($platform), [
            'profileId' => $profileId,
            'redirect_url' => $redirect,
        ]);
        return $r['authUrl'] ?? '';
    }

    public function disconnect(string $accountId): void
    {
        $this->request('DELETE', '/v1/accounts/' . rawurlencode($accountId));
    }

    /* ---------- البوستات ---------- */

    public function posts(array $filters = []): array
    {
        return $this->request('GET', '/v1/posts', $filters);
    }

    const SCHED_PAGES = 30; // 3000 منشور مجدول لكل اتصال
    /** كل المجدول [رقم => منشور] بترتيب الموعد. $live: قراءة حية تسبق تعديلًا، وإلا تُجلب الصفحات معًا وتُحفظ لحظات. $cut: بقي ما لم يُقرأ. $until: يكفي حتى هذا الموعد */
    public function scheduledAll(array $q, bool $live = true, ?bool &$cut = null, int $until = 0): array
    {
        $q = ['status' => 'scheduled', 'limit' => 100, 'sortBy' => 'scheduled-asc'] + $q; $was = self::$noCache; self::$noCache = $live; $out = [];
        try {
            for ($pg = 1; $pg <= self::SCHED_PAGES; $pg++) {
                $r = $this->request('GET', '/v1/posts', $q + ['page' => $pg]); $l = (array)($r['posts'] ?? []);
                foreach ($l as $p) if (!empty($p['_id']) && !empty($p['scheduledFor'])) $out[(string)$p['_id']] = $p;
                if (count($l) < 100 || ($until && (int)strtotime((string)(end($l)['scheduledFor'] ?? '')) > $until)) break;
                if ($pg === 1) { $n = (int)($r['pagination']['total'] ?? 0); if (!$live && !$until && $n > 200) foreach (array_chunk(range(2, min(self::SCHED_PAGES, (int)ceil($n / 100))), 6) as $c) $this->prefetch(array_map(function ($i) use ($q) { return ['/v1/posts', $q + ['page' => $i]]; }, $c)); }
                if ($pg === self::SCHED_PAGES && (!$n || $n > $pg * 100)) $cut = true;
            }
        } finally { self::$noCache = $was; }
        return $out;
    }

    /** بصمة الملف على التخزين (الحجم وetag) دون تنزيله، أو null إن تعذّرت */
    protected static function fileMark(string $url): ?string
    {
        static $c = [];
        if (array_key_exists($url, $c)) return $c[$url];
        if (stripos($url, 'https://') !== 0) return $c[$url] = null;
        $ip = gethostbyname((string)parse_url($url, PHP_URL_HOST)); // الرابط قد يأتي من النموذج: لا نتصل بعناوين داخلية
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $c[$url] = null;
        $h = [];
        $ch = net_curl_init($url);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HEADERFUNCTION => function ($x, $l) use (&$h) {
                $p = explode(':', $l, 2);
                if (count($p) === 2) $h[strtolower(trim($p[0]))] = trim($p[1]);
                return strlen($l);
            }]);
        curl_exec($ch);
        $ok = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
        curl_close($ch);
        return $c[$url] = $ok && !empty($h['etag']) && (int)($h['content-length'] ?? 0) > 0 ? $h['content-length'] . '|' . $h['etag'] : null;
    }

    /** الفيديو نفسه لا يُنشر مرتين في منشور واحد، ولو رُفع مرتين برابطين مختلفين */
    public static function uniqueMedia(array $items): array
    {
        $isV = function ($m) { return is_array($m) && ($m['type'] ?? '') === 'video' && !empty($m['url']); };
        if (count(array_filter($items, $isV)) < 2) return $items;
        $seen = []; $out = [];
        foreach ($items as $m) {
            if ($isV($m)) {
                $u = 'u' . $m['url']; $k = isset($seen[$u]) ? $u : self::fileMark((string)$m['url']);
                if ($k !== null && isset($seen[$k])) continue;
                $seen[$u] = 1;
                if ($k !== null) $seen[$k] = 1;
            }
            $out[] = $m;
        }
        return $out;
    }

    public function createPost(array $payload): array
    {
        if (!empty($payload['mediaItems']) && is_array($payload['mediaItems'])) $payload['mediaItems'] = self::uniqueMedia($payload['mediaItems']);
        return $this->request('POST', '/v1/posts', [], $payload);
    }

    public function deletePost(string $id): void
    {
        $this->request('DELETE', '/v1/posts/' . rawurlencode($id)); if (function_exists('ppv_forget')) ppv_forget($id); // روابط المعاينة تتوقف مع المنشور
    }

    /* ---------- الميديا ---------- */

    /** يرفع ملف من السيرفر لـ Zernio ويرجع الرابط العام */
    public function uploadFile(string $path, string $filename, string $mime): string
    {
        if (DEMO_MODE) { // ملفات الزائر بتتخزن في مجلد شركته التجريبية بس، ومفيش رفع خارجي
            $n = bin2hex(random_bytes(8)) . '.' . preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: 'bin'));
            @copy($path, demo_upload_dir((int)($_SESSION['ws'] ?? 0)) . '/' . $n);
            return base_url() . '/index.php?p=demo_file&n=' . $n; // بيتخدم من PHP لصاحب الشركة بس
        }
        // Zernio بيستنتج نوع الميديا من امتداد الرابط العام (والامتداد اللي بيعارض type بيترفض)،
        // فلازم اسم الملف يكون امتداده مطابق لنوعه الحقيقي: «video» بدون امتداد أو بـ .MOV كبيرة = يوتيوب يقول مفيش فيديو.
        $extMap = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'video/x-m4v' => 'm4v', 'video/mpeg' => 'mpeg', 'video/x-msvideo' => 'avi',
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
        if (($cv = webp_convert($path)) !== null) { try { return $this->uploadFile($cv, pathinfo($filename, PATHINFO_FILENAME) . '.jpg', (string)mime_content_type($cv)); } finally { @unlink($cv); } }
        if (function_exists('finfo_open') && is_file($path)) { $real = (string)@finfo_file(finfo_open(FILEINFO_MIME_TYPE), $path); if (isset($extMap[$real])) $mime = $real; }
        if (isset($extMap[$mime])) {
            $base = preg_replace('/[^\w\-]+/u', '-', pathinfo($filename, PATHINFO_FILENAME)) ?: 'file';
            $filename = trim(mb_substr($base, 0, 80), '-') . '.' . $extMap[$mime];
        }
        $r = $this->request('POST', '/v1/media/presign', [], [
            'filename' => $filename,
            'contentType' => $mime,
            'size' => filesize($path),
        ]);
        if (empty($r['uploadUrl']) || empty($r['publicUrl'])) {
            throw new ZernioException(t('خدمة النشر لم ترجع رابط رفع للملف.'));
        }
        $fh = fopen($path, 'rb');
        $ch = net_curl_init($r['uploadUrl']);
        curl_setopt_array($ch, [
            CURLOPT_PUT => true,
            CURLOPT_INFILE => $fh,
            CURLOPT_INFILESIZE => filesize($path),
            CURLOPT_HTTPHEADER => ['Content-Type: ' . $mime],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 600,
        ]);
        curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fh);
        if ($status < 200 || $status >= 300) {
            if ($err !== '') error_log('Zernio upload: ' . $status . ' ' . $err);
            throw new ZernioException(t('فشل رفع الملف إلى خدمة النشر (%s). حاول مرة أخرى.', $status ?: '-'));
        }
        return $r['publicUrl'];
    }

    /* ---------- الرسايل ---------- */

    public function conversations(array $filters = []): array
    {
        return $this->request('GET', '/v1/inbox/conversations', $filters);
    }

    /** أحدث 100 رسالة مرتبة من الأقدم إلى الأحدث، و$cursor لما قبلها. الترتيب الافتراضي في الخدمة يبدأ من أول المحادثة، فيغيب آخرها إن زادت على 100 */
    public function messages(string $conversationId, string $accountId, ?string $cursor = null): array
    {
        $r = $this->request('GET', '/v1/inbox/conversations/' . rawurlencode($conversationId) . '/messages', self::messagesQuery($accountId, $cursor));
        $l = $r['messages'] ?? null;
        if (is_array($l) && count($l) > 1) {
            $at = function ($m) { return strtotime((string)($m['createdAt'] ?? '')) ?: 0; };
            if (isset($r['sortOrderApplied']) ? $r['sortOrderApplied'] === 'desc' : $at($l[0]) > $at($l[count($l) - 1])) $r['messages'] = array_reverse($l);
        }
        if (is_array($l)) $r['sortOrderApplied'] = 'asc';
        return $r;
    }
    public static function messagesQuery(string $accountId, ?string $cursor = null): array { return ['accountId' => $accountId, 'limit' => 100, 'sortOrder' => 'desc'] + ($cursor !== null && $cursor !== '' ? ['cursor' => $cursor] : []); }

    /**
     * يجيب رابط طازة لمرفق رسالة من v2 (روابط صور IG/FB الموقّعة بتنتهي صلاحيتها).
     * بيرجّع ['url'=>..,'refreshed'=>bool] أو null لو فشل - fail-soft، المنادي يستخدم الرابط المخزّن.
     */
    private static $v2ConvMap = [];
    private static function v2Base(): string { $b = (string)getenv('ZERNIO_V2_BASE'); return $b !== '' ? $b : 'https://api.zernio.com/v2'; }

    /** طلب GET بسيط على v2 (دومين وid-space مختلفين عن v1) */
    private function v2Get(string $path, array $query = []): array
    {
        $url = self::v2Base() . $path; $query = array_filter($query, function ($v) { return $v !== null && $v !== ''; });
        if ($query) $url .= '?' . http_build_query($query);
        $ch = net_curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->key, 'Accept: application/json']]);
        $raw = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
        if ($raw === false) return ['__status' => 0, '__err' => $cerr];
        $d = json_decode((string)$raw, true); if (!is_array($d)) $d = [];
        $d['__status'] = $status; if ($status >= 400) $d['__body'] = mb_substr((string)$raw, 0, 300);
        return $d;
    }

    /** يحوّل رقم الثريد (platformConversationId من v1) لـ id بتاع v2 عن طريق سرد محادثات v2 ومطابقته - fail-soft */
    public function v2ConversationId(string $platformConvId, string $accountId): ?string
    {
        if ($platformConvId === '') return null;
        $ck = $accountId . '|' . $platformConvId; if (isset(self::$v2ConvMap[$ck])) return self::$v2ConvMap[$ck] ?: null;
        $cursor = ''; $found = null;
        for ($page = 0; $page < 3 && $found === null; $page++) {
            $r = $this->v2Get('/conversations', array_filter(['accountId' => $accountId, 'limit' => 100, 'cursor' => $cursor]));
            if (($r['__status'] ?? 0) < 200 || ($r['__status'] ?? 0) >= 300) { error_log('Zernio v2 list conversations: http ' . ($r['__status'] ?? 0) . ' ' . ($r['__body'] ?? ($r['__err'] ?? ''))); return null; }
            $items = $r['data'] ?? ($r['conversations'] ?? []);
            foreach ((array)$items as $c) { if (!is_array($c)) continue; if ((string)($c['platformConversationId'] ?? '') === $platformConvId && !empty($c['id'])) { $found = (string)$c['id']; break; } }
            $cursor = (string)($r['pagination']['nextCursor'] ?? ($r['nextCursor'] ?? '')); if ($cursor === '') break;
        }
        self::$v2ConvMap[$ck] = $found ?: '';
        return $found;
    }

    /**
     * يجيب رابط طازة لمرفق رسالة من v2 (روابط صور IG/FB الموقّعة بتنتهي صلاحيتها).
     * $conversationId هو رقم الثريد من v1؛ بنحوّله لـ id بتاع v2 الأول.
     * بيرجّع ['url'=>..,'refreshed'=>bool] أو null لو فشل - fail-soft، المنادي يستخدم الرابط المخزّن.
     */
    public function refreshAttachment(string $conversationId, string $messageId, int $index, string $accountId = ''): ?array
    {
        if ($conversationId === '' || $messageId === '') return null;
        $v2cid = $this->v2ConversationId($conversationId, $accountId);
        if ($v2cid === null || $v2cid === '') return null;
        $path = '/conversations/' . rawurlencode($v2cid) . '/messages/' . rawurlencode($messageId) . '/attachments/' . $index;
        $r = $this->v2Get($path);
        $status = (int)($r['__status'] ?? 0);
        if ($status < 200 || $status >= 300) { error_log('Zernio v2 get-attachment: http ' . $status . ' ' . ($r['__body'] ?? ($r['__err'] ?? ''))); return null; }
        if (empty($r['url'])) return null;
        return ['url' => (string)$r['url'], 'refreshed' => (bool)($r['refreshed'] ?? false)];
    }

    public function sendMessage(string $conversationId, string $accountId, string $text, ?string $attachmentUrl = null, ?string $attachmentType = null): array
    {
        $body = ['accountId' => $accountId, 'message' => $text];
        if ($attachmentUrl) {
            $body['attachmentUrl'] = $attachmentUrl;
            $body['attachmentType'] = $attachmentType ?: 'file';
        }
        return $this->request('POST', '/v1/inbox/conversations/' . rawurlencode($conversationId) . '/messages', [], $body);
    }

    public function markRead(string $conversationId, string $accountId): void
    {
        try {
            if (defined('DEMO_MODE') && DEMO_MODE) { $this->request('POST', '/v1/inbox/conversations/' . rawurlencode($conversationId) . '/read', [], ['accountId' => $accountId]); return; }
            $this->send('POST', '/v1/inbox/conversations/' . rawurlencode($conversationId) . '/read', [], ['accountId' => $accountId], false);
            if ($dir = self::cacheDir()) @file_put_contents($dir . '/genc_' . sha1($this->key), (string)microtime(true), LOCK_EX);
        } catch (Throwable $t) {
            // مش ضروري
        }
    }

    /* ---------- التعليقات ---------- */

    public function commentedPosts(array $filters = []): array
    {
        return $this->request('GET', '/v1/inbox/comments', $filters);
    }

    /** $pages: كم مئة تعليق تُقرأ متتابعة. pagination في النتيجة لآخر صفحة قُرئت */
    public function comments(string $postId, string $accountId, int $pages = 1): array
    {
        $out = []; $cur = null; $seen = [];
        for ($i = 0; $i < $pages; $i++) {
            $r = $this->request('GET', '/v1/inbox/comments/' . rawurlencode($postId), ['accountId' => $accountId, 'limit' => 100] + ($cur !== null ? ['cursor' => $cur] : []));
            if (!$i && $pages === 1) return $r;
            if (!$i) $out = ['comments' => []] + $r;
            foreach ((array)($r['comments'] ?? $r['data'] ?? []) as $c) { $id = (string)($c['id'] ?? ''); if ($id !== '' && isset($seen[$id])) continue; $seen[$id] = 1; $out['comments'][] = $c; }
            $out['pagination'] = (array)($r['pagination'] ?? []);
            $nx = (string)($out['pagination']['cursor'] ?? $out['pagination']['nextCursor'] ?? '');
            if (empty($out['pagination']['hasMore']) || $nx === '' || $nx === $cur) break;
            $cur = $nx;
        }
        return $out;
    }

    public function replyComment(string $postId, string $accountId, string $text, ?string $commentId = null): array
    {
        $body = ['accountId' => $accountId, 'message' => $text];
        if ($commentId) {
            $body['commentId'] = $commentId;
        }
        return $this->request('POST', '/v1/inbox/comments/' . rawurlencode($postId), [], $body);
    }

    public function deleteComment(string $postId, string $commentId, string $accountId): void
    {
        $this->request('DELETE', '/v1/inbox/comments/' . rawurlencode($postId), ['accountId' => $accountId, 'commentId' => $commentId]);
    }

    public function hideComment(string $postId, string $commentId, string $accountId): void
    {
        $this->request('POST', '/v1/inbox/comments/' . rawurlencode($postId) . '/' . rawurlencode($commentId) . '/hide', [], ['accountId' => $accountId]);
    }
}

/** يرجع كائن Zernio أو null مع رسالة للمستخدم */
function zernio_or_null(?string &$error = null): ?Zernio
{
    try {
        return ZernioMulti::forWorkspace();
    } catch (ZernioException $e) {
        $error = $e->getMessage();
        return null;
    }
}

/**
 * عميل بيوزّع الطلبات على كل اتصالات الشركة.
 * - طلب فيه حساب (accountId) بيروح للاتصال اللي الحساب ده تبعه.
 * - منشور لحسابات من أكتر من اتصال بيتقسم لمنشور لكل اتصال.
 * - طلب قراءة عام (زي قائمة الحسابات أو الرسائل) بيتبعت لكل الاتصالات والنتايج بتتجمع.
 * - أي حاجة تانية بتروح للاتصال الأساسي (الأول).
 */
/** لا نسخة محفوظة: تعرض الصفحة هيكلها ثم تجلب. ليس ZernioException حتى لا يُحسب فشلًا في الخدمة */
class ZernioCold extends Error {}

class ZernioMulti extends Zernio
{
    /** @var Zernio[] */
    private $clients = [];
    private $at = []; // [منشور => اتصاله]
    private $labels = [];
    private $profiles = [];
    private $accMap = null;
    public $partial = false; // قراءة مجمّعة رجعت ناقصة اتصال (مثلاً 429 وقت الرفع الجماعي)

    public static function forWorkspace(?int $wid = null): self
    {
        $conns = array_values(array_filter(connections('zernio', $wid), function ($c) { return ($c['credentials']['api_key'] ?? '') !== ''; }));
        if (!$conns) {
            throw new ZernioException(t('الشركة دي لسه مش مربوطة بخدمة النشر. صاحب الشركة يربطها من صفحة التكاملات.'));
        }
        $m = new self($conns[0]['credentials']['api_key']);
        foreach ($conns as $c) {
            $m->clients[(int)$c['id']] = new Zernio($c['credentials']['api_key']);
            $m->labels[(int)$c['id']] = $c['label'];
            $m->profiles[(int)$c['id']] = $c['settings']['profile_id'] ?? null;
        }
        return $m;
    }

    public function connectionIds(): array { return array_keys($this->clients); }
    public function label(int $id): string { return $this->labels[$id] ?? ''; }
    public function isMulti(): bool { return count($this->clients) > 1; }

    /** عميل اتصال واحد بعينه (مثلاً لربط حساب جديد على اتصال معين) */
    public function client(int $id): Zernio
    {
        if (!isset($this->clients[$id])) throw new ZernioException(t('الاتصال ده مش موجود.'));
        return $this->clients[$id];
    }
    /** كل المنشورات المجدولة لكل اتصال على حدة، من المصدر مباشرة: [رقم الاتصال => منشورات] */
    public function scheduledByConnection(bool $live = true, ?bool &$cut = null, int $until = 0): array
    {
        $out = []; foreach ($this->clients as $id => $c) $out[$id] = $c->scheduledAll($this->q((int)$id, ['profileId' => null]), $live, $cut, $until);
        return $out;
    }
    /** الاتصال صاحب هذا البروفايل (وطوابيره) */
    public function connectionOfProfile(string $profileId): int { $o = array_search($profileId, $this->profiles, true); return $o === false ? $this->firstId() : (int)$o; }
    public function profileOf(int $id): ?string { return $this->profiles[$id] ?? null; }

    /** الاتصال اللي الحساب ده تبعه */
    public function connectionOf(string $accountId): ?int
    {
        if ($this->accMap === null || !isset($this->accMap[$accountId])) {
            $this->accMap = [];
            foreach ($this->clients as $id => $c) {
                try {
                    foreach ($c->request('GET', '/v1/accounts', array_filter(['profileId' => $this->profiles[$id], 'includeSandbox' => 'true'])) ['accounts'] ?? [] as $a) {
                        $this->accMap[(string)$a['_id']] = $id;
                    }
                } catch (ZernioException $e) {
                }
            }
        }
        return $this->accMap[$accountId] ?? null;
    }

    public function freshen(): void { foreach ($this->clients as $c) $c->freshen(); }
    private function first(): Zernio { return reset($this->clients); }
    private function firstId(): int { return (int)array_key_first($this->clients); }

    /** profileId: لو الصفحة سابتاه فاضي، كل اتصال بياخد البروفايل المختار بتاعه */
    /** الجلب المتوازي: كل طلب بيروح للاتصال اللي هيتطلب منه فعلًا (نفس توجيه request) */
    public function prefetch(array $reqs, int $timeout = 15): ?array
    {
        $by = [];
        foreach ($reqs as $rk => $r) {
            [$path, $query] = $r + [1 => []];
            if (count($this->clients) === 1) { $id = $this->firstId(); $by[$id][$rk] = [$path, $this->q($id, $query)]; continue; }
            $acc = self::accountIn($path, $query, null); if ($acc !== null && ($id = $this->connectionOf($acc)) !== null) { $by[$id][$rk] = [$path, $this->q($id, $query)]; continue; }
            if (!empty($query['profileId'])) foreach ($this->profiles as $id => $p) if ($p === $query['profileId']) { $by[$id][$rk] = [$path, $query]; break; }
        }
        if (!$by) return [];
        $r = Zernio::prefetchMany(array_map(function ($id) use ($by) { return [$this->clients[$id], $by[$id]]; }, array_keys($by)), $timeout); return $r === null ? null : array_merge(...$r);
    }

    private function q(int $id, array $query): array
    {
        if (array_key_exists('profileId', $query) && ($query['profileId'] === null || $query['profileId'] === '')) {
            $query['profileId'] = $this->profiles[$id];
        }
        return $query;
    }

    /** فحص متوازي بتوجيه صح: كل منشور بيتفحص على الاتصال اللي حساباته تبعه (مش كله على الأساسي) */
    /** العنصر لا نعرف اتصاله: كل اتصال يأخذ ما قال الذي قبله إنه ليس عنده (404) */
    public function writeMany(array $reqs): array
    {
        $out = []; $left = $reqs;
        foreach ($this->clients as $c) { if (!$left) break; $r = $c->writeMany($left); $left = []; foreach ($r as $k => $x) { $out[$k] = $x; if ($x instanceof ZernioException && (int)$x->status === 404) $left[$k] = $reqs[$k]; } }
        return $out;
    }

    public function validateBatch(array $posts): array
    {
        if (count($this->clients) <= 1) return parent::validateBatch($posts);
        $fallback = $this->firstId();
        $groups = []; // connId => [origIndex => post]
        foreach ($posts as $i => $p) {
            $aid = '';
            foreach ((array)($p['platforms'] ?? []) as $pl) { if (!empty($pl['accountId'])) { $aid = (string)$pl['accountId']; break; } }
            $cid = ($aid !== '' ? $this->connectionOf($aid) : null) ?? $fallback;
            $groups[$cid][$i] = $p;
        }
        $out = [];
        foreach ($groups as $cid => $g) {
            $idx = array_keys($g);
            $r = $this->clients[$cid]->validateBatch(array_values($g));
            foreach ($idx as $j => $origI) $out[$origI] = $r[$j] ?? [];
        }
        ksort($out);
        return $out;
    }

    private static function accountIn(string $path, array $query, $body): ?string
    {
        if (!empty($query['accountId']) && is_string($query['accountId'])) return $query['accountId'];
        if (is_array($body) && !empty($body['accountId']) && is_string($body['accountId'])) return $body['accountId'];
        if (preg_match('#^/v1/accounts/([a-f0-9]{24})(/|$)#', $path, $m)) return $m[1];
        return null;
    }

    public function request(string $method, string $path, array $query = [], $body = null, bool $multipart = false): array
    {
        if (defined('DEMO_MODE') && DEMO_MODE) return DemoZernio::request($method, $path, $query, $body); // الديمو: محاكاة كاملة لخدمة النشر
        if (count($this->clients) === 1) {
            $id = $this->firstId();
            return $this->clients[$id]->request($method, $path, $this->q($id, $query), $body, $multipart);
        }

        if (($r1 = $this->onePost($method, $path, $query, $body)) !== null) return $r1;

        // 1) طلب خاص بحساب معين
        $acc = self::accountIn($path, $query, $body);
        if ($acc !== null && ($id = $this->connectionOf($acc)) !== null) {
            return $this->clients[$id]->request($method, $path, $this->q($id, $query), $body, $multipart);
        }

        // 2) منشور لحسابات من أكتر من اتصال: نقسمه
        if ($method === 'POST' && is_array($body) && !empty($body['platforms']) && is_array($body['platforms'])) {
            $groups = [];
            foreach ($body['platforms'] as $pl) {
                $aid = is_array($pl['accountId'] ?? null) ? ($pl['accountId']['_id'] ?? '') : (string)($pl['accountId'] ?? '');
                $groups[$this->connectionOf($aid) ?? $this->firstId()][] = $pl;
            }
            if ($path === '/v1/posts') return $this->splitPost($groups, $query, $body);
            $results = [];
            foreach ($groups as $id => $pls) {
                $results[] = $this->clients[$id]->request($method, $path, $this->q($id, $query), ['platforms' => $pls] + $body, $multipart);
            }
            $out = $results[0];
            if (count($results) > 1) $out['posts'] = $results;
            return $out;
        }

        // 3) profileId محدد: يروح للاتصال صاحب البروفايل
        $pf = $query['profileId'] ?? ($method !== 'GET' && strpos($path, '/v1/queue') === 0 && is_array($body) ? ($body['profileId'] ?? '') : ''); // تعديل الطابور يحمل البروفايل في الجسم: كان يذهب إلى أول اتصال
        if (!empty($pf)) {
            foreach ($this->profiles as $id => $p) {
                if ($p === $pf) return $this->clients[$id]->request($method, $path, $query, $body, $multipart);
            }
        }

        // 4) قراءة عامة: نجمع من كل الاتصالات
        if ($method === 'GET' && empty($query['cursor'])) {
            return $this->fanOut($path, $query);
        }

        // 5) عنصر برقمه (منشور، محادثة...) مش عارفين تبع مين: نجرب كل اتصال لحد ما نلاقيه
        if (preg_match('#^/v1/[a-z\-/]+/[A-Za-z0-9_:\-.]{6,}#', $path)) {
            $last = null;
            foreach ($this->clients as $id => $c) {
                try {
                    return $c->request($method, $path, $this->q($id, $query), $body, $multipart);
                } catch (ZernioException $e) {
                    if ($e->status !== 404) throw $e;
                    $last = $e;
                }
            }
            if ($last) throw $last;
        }

        $id = $this->firstId();
        return $this->clients[$id]->request($method, $path, $this->q($id, $query), $body, $multipart);
    }

    /**
     * إنشاء منشور لحسابات من أكثر من اتصال.
     * - الطابور محفوظ في اتصال واحد: بقية الاتصالات تأخذ الموعد نفسه مجدولًا، لأن خدمة النشر ترفض طابورًا ليس لها.
     * - لو رفض اتصال جزأه نحذف الأجزاء التي أُنشئت قبله، فلا تتكرر عند إعادة المحاولة.
     */
    private function splitPost(array $groups, array $query, array $body): array
    {
        $qp = (string)($body['queuedFromProfile'] ?? ''); $owner = null; $slot = null;
        if ($qp !== '') {
            $owner = array_search($qp, $this->profiles, true);
            $owner = $owner === false ? $this->firstId() : (int)$owner;
            if (isset($groups[$owner])) $groups = [$owner => $groups[$owner]] + $groups; // صاحب الطابور أولًا ليحجز الموعد
            if (count($groups) > 1 || !isset($groups[$owner])) $slot = $this->freeSlot($owner, $qp, array_keys($groups), (string)($body['queueId'] ?? ''));
        }
        if (count($groups) > 1) $body['externalId'] = self::LINK . bin2hex(random_bytes(9)); // يجمع الأجزاء في منشور واحد
        $results = []; $made = []; $t0 = time();
        foreach ($groups as $id => $pls) {
            $b = ['platforms' => $pls] + $body;
            if ($qp !== '' && $id !== $owner) {
                unset($b['queuedFromProfile'], $b['queueId']);
                $d = new DateTime((string)$slot); $d->setTimezone(new DateTimeZone((string)($body['timezone'] ?? 'UTC')));
                $b['scheduledFor'] = $d->format('Y-m-d\TH:i:s'); $b['timezone'] = (string)($body['timezone'] ?? 'UTC');
            }
            try {
                $r = $this->clients[$id]->request('POST', '/v1/posts', $this->q((int)$id, $query), $b);
            } catch (Throwable $e) {
                $st = $e instanceof ZernioException ? (int)$e->status : 0; $r = null;
                $maybe = $st === 0 || $st === 408 || $st >= 500; // لا رد مؤكد: ربما أُنشئ الجزء فعلًا
                if ($maybe) $r = $this->findPart((int)$id, $b, $t0);
                if ($r === null) {
                    $who = self::partNames($pls); $left = []; $kept = []; $split = count($groups) > 1;
                    foreach ($made as $mi => [$mid, $pid, $names]) {
                        if (!$maybe && empty($body['publishNow']) && $pid !== '') { try { $this->clients[$mid]->request('DELETE', '/v1/posts/' . rawurlencode($pid)); continue; } catch (Throwable $x) {} }
                        $left[] = $names; $kept[] = (array)($results[$mi]['post'] ?? []);
                    }
                    // الحالة 0 تعني لكل من يستدعي الإنشاء: لا تُعد الإرسال تلقائيًّا
                    if ($maybe) throw new ZernioPartial($left ? t('أُرسل المنشور إلى: %1$s، وقد يكون أُرسل إلى: %2$s. راجع صفحة المنشورات قبل إعادة المحاولة حتى لا يتكرر.', implode('، ', $left), $who) : t('انقطع الاتصال أثناء الإرسال، وقد يكون المنشور أُرسل إلى: %s. راجع صفحة المنشورات قبل إعادة المحاولة حتى لا يتكرر.', $who), $kept, $split);
                    if (!$left) throw $e;
                    throw new ZernioPartial(t('أُرسل المنشور إلى: %1$s، ولم يُرسل إلى الباقي. أزِل الحسابات التي أُرسل إليها قبل إعادة المحاولة حتى لا يتكرر. السبب: %2$s', implode('، ', $left), $e->getMessage()), $kept, $split);
                }
            }
            $results[] = $r;
            $made[] = [$id, (string)($r['post']['_id'] ?? ''), self::partNames($pls)];
            if ($qp !== '' && $id === $owner && !empty($r['post']['scheduledFor'])) $slot = (string)$r['post']['scheduledFor'];
        }
        $out = $results[0];
        if (count($results) > 1) $out['posts'] = $results;
        return $out;
    }

    /* ————— المنشور الواحد على أكثر من اتصال —————
     * خدمة النشر لا تقبل في المنشور حسابات من مفتاحين، فنحفظ لكل اتصال جزءًا ونختم الأجزاء برقم مشترك (externalId).
     * كل ما فوق هذه الطبقة يرى منشورًا واحدًا: القراءة تدمج، والتعديل والحذف وإعادة المحاولة تسري على الأجزاء كلها.
     */
    private const LINK = 'mp-';
    /** true: التعامل مع الجزء وحده (إعادة توزيع الطوابير تنقل كل جزء بنفسها) */
    public static $solo = false;
    /** منصات كان لها منشور مستقل في الموعد نفسه فجُمع مع هذا المنشور وبقي نصه */
    public $joined = [];

    private static function aidOf($p): string { $a = is_array($p) ? ($p['accountId'] ?? '') : ''; return is_array($a) ? (string)($a['_id'] ?? '') : (string)$a; }
    private static function linkOf(array $p): string { $x = $p['externalId'] ?? ''; return is_string($x) && strncmp($x, self::LINK, 3) === 0 ? $x : ''; }
    private static function mediaSig(array $p): array { return array_map(function ($m) { return is_array($m) ? explode('?', (string)($m['url'] ?? ''))[0] : ''; }, array_values((array)($p['mediaItems'] ?? []))); }

    /** [رقم الاتصال، المنشور كما هو محفوظ فيه] */
    private function locate(string $id): array
    {
        $last = null; $ids = array_keys($this->clients); $f = null; // نبدأ بالاتصال الذي وُجد فيه المنشور آخر مرة
        if (count($ids) > 1) {
            if (!isset($this->at[$id]) && ($d = self::cacheDir())) { $h = sha1('conn|' . $id); $f = $d . '/' . substr($h, 0, 2) . '/' . $h . '.s.json'; $this->at[$id] = (int)@file_get_contents($f); }
            $k = $this->at[$id] ?? 0; if ($k) usort($ids, function ($a, $b) use ($k) { return ($b === $k) <=> ($a === $k); });
        }
        foreach ($ids as $cid) {
            try { $r = $this->clients[$cid]->request('GET', '/v1/posts/' . rawurlencode($id)); } catch (ZernioException $e) { if ((int)$e->status !== 404) throw $e; $last = $e; continue; }
            if ($f && $this->at[$id] !== $cid) { @mkdir(dirname($f), 0750, true); @file_put_contents($f, (string)$cid); } if (count($ids) > 1) $this->at[$id] = (int)$cid;
            return [(int)$cid, (array)($r['post'] ?? $r)];
        }
        throw $last ?: new ZernioException(t('المنشور غير موجود. ربما حُذف أو نُشر.'), 404);
    }

    /** كل أجزاء المنشور: [رقم الاتصال => منشور] */
    private function partsOf(int $cid, array $post): array
    {
        $out = [$cid => $post]; $k = self::linkOf($post); if ($k === '') return $out;
        foreach ($this->clients as $id => $c) {
            if ($id === $cid) continue;
            foreach ((array)($c->request('GET', '/v1/posts', $this->q((int)$id, ['externalId' => $k, 'limit' => 10, 'profileId' => null]))['posts'] ?? []) as $x) if (is_array($x) && self::linkOf($x) === $k) { $out[$id] = $x; break; }
        }
        return $out;
    }

    /** أجزاء منشور واحد → منشور واحد */
    private static function joinParts(array $parts): array
    {
        $parts = array_values($parts); if (count($parts) < 2) return $parts[0];
        usort($parts, function ($a, $b) { return [(string)($a['createdAt'] ?? ''), (string)($a['_id'] ?? '')] <=> [(string)($b['createdAt'] ?? ''), (string)($b['_id'] ?? '')]; });
        $o = $parts[0]; $pls = []; $st = [];
        foreach ($parts as $x) {
            $st[(string)($x['status'] ?? '')] = 1; $own = trim((string)($x['content'] ?? '')) !== trim((string)($o['content'] ?? '')) ? (string)$x['content'] : '';
            foreach ((array)($x['platforms'] ?? []) as $pl) { if (is_array($pl) && $own !== '' && trim((string)($pl['customContent'] ?? '')) === '') $pl['customContent'] = $own; $pls[] = $pl; }
            if (empty($o['queuedFromProfile']) && !empty($x['queuedFromProfile'])) { $o['queuedFromProfile'] = $x['queuedFromProfile']; if (!empty($x['queueId'])) $o['queueId'] = $x['queueId']; }
        }
        $o['platforms'] = $pls;
        if (count($st) > 1) $o['status'] = isset($st['scheduled']) ? 'scheduled' : (isset($st['draft']) ? 'draft' : (isset($st['publishing']) ? 'publishing' : (isset($st['published']) || isset($st['partial']) ? 'partial' : 'failed')));
        return $o;
    }

    /** قائمة: أجزاء المنشور الواحد في بطاقة واحدة، مكان أول جزء */
    /** أكثر من اتصال: منشور واحد قد يكون له جزء على كل منها، فالعدد لا يُعرف من مجموع أعدادها */
    public function several(): bool { return count($this->clients) > 1; }

    private static function joinList(array $posts): array
    {
        $by = []; foreach ($posts as $p) if (is_array($p) && ($k = self::linkOf($p)) !== '') $by[$k][] = $p;
        $out = []; foreach ($posts as $p) { $k = is_array($p) ? self::linkOf($p) : ''; if ($k === '') { $out[] = $p; continue; } if (isset($by[$k])) { $out[] = self::joinParts($by[$k]); unset($by[$k]); } }
        return $out;
    }

    /** طلب على منشور برقمه. null: ليس من هذه الطلبات */
    private function onePost(string $method, string $path, array $query, $body): ?array
    {
        if (self::$solo || !preg_match('#^/v1/posts/([A-Za-z0-9]{6,64})(/edit|/unpublish|/retry)?$#', $path, $m)) return null;
        $id = $m[1]; $act = $m[2] ?? ''; $body = is_array($body) ? $body : [];
        if ($act === '' && $method === 'PUT') return $this->updateSplit($id, $body);
        if (!($act === '' && in_array($method, ['GET', 'DELETE'], true)) && !($act !== '' && $method === 'POST')) return null;
        $was = Zernio::$noCache; if ($method !== 'GET') Zernio::$noCache = true;
        try { [$own, $post] = $this->locate($id); $parts = $this->partsOf($own, $post); } finally { Zernio::$noCache = $was; }
        $send = function (int $cid) use ($method, $act, $parts, $query, $body) { return $this->clients[$cid]->request($method, '/v1/posts/' . rawurlencode((string)$parts[$cid]['_id']) . $act, $query, $body ?: null); };
        if ($method === 'GET') return ['post' => ['_id' => $id] + self::joinParts($parts)];
        if ($method === 'DELETE') { // المطلوب آخرًا: إن فشل جزء قبله بقي الرقم صالحًا لإعادة المحاولة
            foreach ($parts as $cid => $x) if ($cid !== $own) { try { $send((int)$cid); } catch (ZernioException $e) { if ((int)$e->status !== 404) throw $e; } }
            return $send($own);
        }
        if ($act === '/retry') {
            $r = null; foreach ($parts as $cid => $x) if (count($parts) === 1 || in_array((string)($x['status'] ?? ''), ['failed', 'partial'], true)) $r = $send((int)$cid);
            return $r ?? $send($own);
        }
        $acc = (string)($body['accountId'] ?? ''); $pf = (string)($body['platform'] ?? '');
        foreach ($parts as $cid => $x) foreach ((array)($x['platforms'] ?? []) as $pl) if ($acc !== '' ? self::aidOf($pl) === $acc : ($pl['platform'] ?? '') === $pf) return $send((int)$cid);
        return $send($own);
    }

    /**
     * تعديل منشور: كل اتصال يأخذ حساباته. جزء موجود يُعدَّل، وناقص يُنشأ، وما أُزيلت حساباته كلها يُحذف.
     * حساب له منشور مستقل في الموعد نفسه: نجمعهما ويبقى نصه، فلا يتكرر النشر ولا يضيع نص.
     */
    public function updateSplit(string $id, array $payload): array
    {
        $path = function (array $p): string { return '/v1/posts/' . rawurlencode((string)$p['_id']); };
        $this->joined = []; $was = Zernio::$noCache; Zernio::$noCache = true;
        try {
            [$owner, $old] = $this->locate($id); $old += ['_id' => $id]; $parts = $this->partsOf($owner, $old);
            $has = isset($payload['platforms']) && is_array($payload['platforms']) && $payload['platforms']; $groups = [];
            if ($has) foreach ($payload['platforms'] as $pl) $groups[$this->connectionOf(self::aidOf($pl)) ?? $owner][] = $pl;
            else foreach ($parts as $cid => $x) $groups[$cid] = null;
            $qp = (string)($payload['queuedFromProfile'] ?? ''); $qo = $qp === '' ? $owner : array_search($qp, $this->profiles, true); $qo = $qo === false ? $owner : (int)$qo;
            if (count($parts) === 1 && array_keys($groups) === [$owner] && $qo === $owner) return $this->clients[$owner]->request('PUT', $path($old), [], $payload);

            $tz = (string)($payload['timezone'] ?? 'UTC') ?: 'UTC'; $at = function ($v) use ($tz): int { try { return (string)$v === '' ? 0 : (new DateTime((string)$v, new DateTimeZone($tz)))->getTimestamp(); } catch (Throwable $e) { return 0; } };
            $txt = function ($p): string { return trim((string)($p['content'] ?? '')); };
            $when = $qp !== '' && !isset($groups[$qo]) ? $this->freeSlot($qo, $qp, array_keys($groups), (string)($payload['queueId'] ?? '')) : '';
            $t0 = $at($old['scheduledFor'] ?? ''); $t1 = $when !== '' ? $at($when) : $at($payload['scheduledFor'] ?? ''); $join = [];
            foreach ($groups as $cid => $pls) {
                if (isset($parts[$cid])) continue;
                $mine = array_map([self::class, 'aidOf'], $pls);
                foreach (['scheduled', 'draft'] as $st) for ($pg = 1; $pg <= 5; $pg++) {
                    $l = (array)($this->clients[$cid]->request('GET', '/v1/posts', $this->q((int)$cid, ['status' => $st, 'limit' => 100, 'page' => $pg, 'sortBy' => $st === 'draft' ? 'created-desc' : 'scheduled-asc', 'profileId' => null]))['posts'] ?? []);
                    foreach ($l as $x) {
                        if (!is_array($x) || self::linkOf($x) !== '' || !array_intersect($mine, array_map([self::class, 'aidOf'], (array)($x['platforms'] ?? [])))) continue;
                        $tx = $at($x['scheduledFor'] ?? ''); $eq = in_array($txt($x), [$txt($old), $txt($payload)], true);
                        if (($tx || $eq) && ($tx === $t0 || ($t1 && $tx === $t1))) { $parts[$cid] = $x; if (!$eq) $join[$cid] = 1; break 3; }
                    }
                    if (count($l) < 100) break;
                }
            }
        } finally { Zernio::$noCache = $was; }

        $fix = function (array $b, string $w) use ($tz): array { // موعد ثابت بتوقيت الشركة، بدل طابور لا يملكه هذا الاتصال
            unset($b['queuedFromProfile'], $b['queueId']); $z = new DateTimeZone($tz); $b['scheduledFor'] = (new DateTime($w, $z))->setTimezone($z)->format('Y-m-d\TH:i:s'); $b['timezone'] = $tz; return $b; };
        $order = array_keys($groups); $lead = $qp !== '' ? $qo : $owner; usort($order, function ($a, $b) use ($lead) { return ($b === $lead) <=> ($a === $lead); });
        $link = ''; foreach ($parts as $x) if ($link === '') $link = self::linkOf($x); if ($link === '' && count($order) > 1) $link = self::LINK . bin2hex(random_bytes(9));
        $keepMedia = isset($payload['mediaItems']) && self::mediaSig($payload) === self::mediaSig($old); $live = ['published', 'publishing'];
        $out = null; $done = []; $bad = []; $gone = [];
        foreach ($order as $cid) {
            $x = $parts[$cid] ?? null; $pls = $groups[$cid]; $b = $payload; $t = time(); $names = self::partNames($pls ?? (array)($x['platforms'] ?? []));
            if ($x && in_array((string)($x['status'] ?? ''), $live, true)) continue; // نُشر جزؤه
            if ($pls !== null) {
                if ($x && ($cid !== $owner)) {
                    $mine = array_map([self::class, 'aidOf'], $pls); $theirs = []; foreach ((array)($x['platforms'] ?? []) as $p0) $theirs[self::aidOf($p0)] = $p0;
                    if (isset($join[$cid])) {
                        $own = function (array $p0) use ($x) { return trim((string)($p0['customContent'] ?? '')) !== '' ? (string)$p0['customContent'] : (string)($x['content'] ?? ''); };
                        foreach ($pls as &$pl) if (isset($theirs[self::aidOf($pl)]) && trim((string)($pl['customContent'] ?? '')) === '') { $pl['customContent'] = $own($theirs[self::aidOf($pl)]); $this->joined[] = self::partNames([$pl]); } unset($pl);
                        foreach ($theirs as $a => $p0) if (!in_array((string)$a, $mine, true)) $pls[] = ['customContent' => $own($p0)] + $p0;
                        unset($b['mediaItems']);
                    } elseif (self::linkOf($x) === '') foreach ($theirs as $a => $p0) if (!in_array((string)$a, $mine, true)) $pls[] = $p0;
                }
                $b['platforms'] = $pls;
            }
            if ($x && $cid !== $owner && $keepMedia && self::mediaSig($x) !== self::mediaSig($old)) unset($b['mediaItems']); // صورته الخاصة لم يغيّرها أحد
            if ($link !== '') $b['externalId'] = $link;
            try {
                if ($qp !== '' && $cid !== $qo) { if ($when === '') $when = $this->freeSlot($qo, $qp, $order, (string)($payload['queueId'] ?? '')); $b = $fix($b, $when); }
                if ($x) $r = $this->clients[$cid]->request('PUT', $path($x), [], $b);
                else {
                    if (!empty($b['scheduledFor'])) $b = $fix($b, (string)$b['scheduledFor']);
                    if (!isset($b['recycling']) && !empty($old['recycling']['enabled'])) $b['recycling'] = array_intersect_key((array)$old['recycling'], array_flip(['enabled', 'gap', 'gapFreq', 'expireCount']));
                    if (isset($b['recycling']) && empty($b['recycling']['enabled'])) unset($b['recycling']);
                    try { $r = $this->clients[$cid]->request('POST', '/v1/posts', $this->q((int)$cid, []), $b); }
                    catch (ZernioException $e) { $st = (int)$e->status; if (!($st === 0 || $st === 408 || $st >= 500) || ($r = $this->findPart((int)$cid, $b, $t)) === null) throw $e; }
                }
                if ($out === null || $cid === $owner) $out = $r; if ($qp !== '' && $cid === $qo) $when = (string)($r['post']['scheduledFor'] ?? $r['scheduledFor'] ?? '');
                $done[] = $names;
            } catch (Throwable $e) { if (!$done) throw $e; $bad[] = [$names, $e->getMessage()]; }
        }
        if (!$bad && $has) foreach ($parts as $cid => $x) if (!isset($groups[$cid]) && !in_array((string)($x['status'] ?? ''), array_merge($live, ['partial']), true)) {
            try { $this->clients[$cid]->request('DELETE', $path($x)); } catch (Throwable $e) { if (!($e instanceof ZernioException) || (int)$e->status !== 404) $bad[] = [self::partNames((array)($x['platforms'] ?? [])), $e->getMessage()]; }
        }
        if ($bad) throw new ZernioPartial(t('حُفظ التعديل على: %1$s، ولم يُحفظ على: %2$s. السبب: %3$s', implode('، ', $done), implode('، ', array_column($bad, 0)), implode(' | ', array_unique(array_column($bad, 1)))), [(array)($out['post'] ?? $out)], true);
        if ($out === null) throw new ZernioException(t('نُشر المنشور بالفعل. عدّله من صفحة التعديل على كل منصة.'), 409);
        return $out;
    }

    private static function partNames(array $pls): string
    {
        return implode('، ', array_unique(array_map(function ($p) { return function_exists('platform_label') ? platform_label((string)($p['platform'] ?? '')) : (string)($p['platform'] ?? ''); }, $pls)));
    }

    /** بعد انقطاع الرد: هل أُنشئ هذا الجزء فعلًا؟ المطابقة بالنص والحسابات ووقت الإنشاء */
    private function findPart(int $id, array $b, int $t0): ?array
    {
        $aid = function ($p) { $a = $p['accountId'] ?? ''; return is_array($a) ? (string)($a['_id'] ?? '') : (string)$a; };
        $want = array_map($aid, (array)$b['platforms']); sort($want);
        $was = Zernio::$noCache; Zernio::$noCache = true;
        try {
            foreach ((array)($this->clients[$id]->request('GET', '/v1/posts', $this->q($id, ['limit' => 20, 'page' => 1, 'sortBy' => 'created-desc', 'profileId' => null]))['posts'] ?? []) as $x) {
                $has = array_map($aid, array_filter((array)($x['platforms'] ?? []), 'is_array')); sort($has);
                if ($has === $want && trim((string)($x['content'] ?? '')) === trim((string)($b['content'] ?? '')) && (int)strtotime((string)($x['createdAt'] ?? '')) >= $t0 - 5) return ['post' => $x];
            }
        } catch (Throwable $e) {
        } finally { Zernio::$noCache = $was; }
        return null;
    }

    /** مسودة طلب الموافقة تحتاج نسخة واحدة: يحذف الأجزاء الزائدة إن قُسّمت على أكثر من اتصال */
    public static function keepFirst(Zernio $z, array $r): void
    {
        $was = self::$solo; self::$solo = true;
        try { foreach (array_slice((array)($r['posts'] ?? []), 1) as $x) if (!empty($x['post']['_id'])) { try { $z->deletePost((string)$x['post']['_id']); } catch (Throwable $e) { error_log('keepFirst: ' . $e->getMessage()); } } } finally { self::$solo = $was; }
    }

    /** أقرب موعد في الطابور ليس فيه منشور مجدول على الاتصالات المطلوبة */
    private function freeSlot(int $owner, string $profileId, array $ids, string $queueId = ''): string
    {
        $was = Zernio::$noCache; Zernio::$noCache = true;
        try {
            $slots = (array)($this->clients[$owner]->request('GET', '/v1/queue/preview', ['profileId' => $profileId, 'count' => 30] + ($queueId !== '' ? ['queueId' => $queueId] : []))['slots'] ?? []);
            $busy = [];
            foreach ($ids as $id) for ($pg = 1; $pg <= 5; $pg++) {
                $l = (array)($this->clients[$id]->request('GET', '/v1/posts', $this->q((int)$id, ['status' => 'scheduled', 'limit' => 100, 'page' => $pg, 'sortBy' => 'scheduled-asc', 'profileId' => null]))['posts'] ?? []);
                foreach ($l as $p) if (!empty($p['scheduledFor'])) $busy[(int)strtotime((string)$p['scheduledFor'])] = 1;
                if (count($l) < 100) break;
            }
        } finally { Zernio::$noCache = $was; }
        $first = '';
        foreach ($slots as $s) {
            $s = is_array($s) ? (string)($s['scheduledFor'] ?? $s['time'] ?? '') : (string)$s; $ts = (int)strtotime($s);
            if ($ts < time() + 120) continue;
            if ($first === '') $first = $s;
            if (!isset($busy[$ts])) return $s;
        }
        if ($first === '') throw new ZernioException(t('لا توجد مواعيد متاحة في الطابور. أضف مواعيد من «مواعيد الطابور»، أو اختر «جدولة» لوقت محدد.'), 403);
        return $first;
    }

    private function fanOut(string $path, array $query): array
    {
        $results = [];
        $error = null;
        foreach ($this->clients as $id => $c) {
            try {
                $r = $c->request('GET', $path, $this->q($id, $query));
                // نعلّم كل حساب باسم الاتصال بتاعه
                if (isset($r['accounts']) && is_array($r['accounts'])) {
                    foreach ($r['accounts'] as &$a) { $a['_connection'] = $this->labels[$id]; $a['_connectionId'] = $id; $this->accMap[(string)($a['_id'] ?? '')] = $id; }
                    unset($a);
                }
                $results[] = $r;
            } catch (ZernioException $e) {
                // زحمة مؤقتة: نعيد مرة بعد ثانية بدل ما نرجّع نص المنشورات كأن الباقي اتمسح
                if (($e->status ?? 0) === 429 || ($e->status ?? 0) >= 500) { try { usleep(1200000); $results[] = $c->request('GET', $path, $this->q($id, $query)); continue; } catch (ZernioException $e2) { $e = $e2; } }
                $error = $error ?: $e; $this->partial = true;
            }
        }
        if (!$results) throw $error ?: new ZernioException(t('غير معروف'));
        $out = $results[0];
        foreach (array_slice($results, 1) as $r) {
            foreach ($r as $k => $v) {
                if (is_array($v) && isset($out[$k]) && is_array($out[$k]) && self::isList($v) && self::isList($out[$k])) {
                    $out[$k] = array_merge($out[$k], $v);
                } elseif (is_numeric($v) && isset($out[$k]) && is_numeric($out[$k]) && in_array($k, ['total', 'count', 'unread'], true)) {
                    $out[$k] += $v;
                }
            }
            if (isset($r['pagination']['total'], $out['pagination']['total'])) $out['pagination']['total'] += $r['pagination']['total'];
            if (isset($r['pagination']['pages'], $out['pagination']['pages'])) $out['pagination']['pages'] = max((int)$out['pagination']['pages'], (int)$r['pagination']['pages']); // الأطول منها، وإلا اختفت صفحاته الأخيرة
        }
        if ($path === '/v1/posts' && !self::$solo && isset($out['posts']) && is_array($out['posts'])) { $n = count($out['posts']); $out['posts'] = self::joinList($out['posts']); if (isset($out['pagination']['total']) && ($d = $n - count($out['posts']))) $out['pagination']['total'] = max(count($out['posts']), $out['pagination']['total'] - $d); }
        return $out;
    }

    private static function isList(array $a): bool
    {
        return $a === [] || array_keys($a) === range(0, count($a) - 1);
    }
}

/** البروفايل المستخدم: اللي اختاره المدير، وإلا البروفايل الافتراضي في Zernio */
function current_profile_id(Zernio $z): string
{
    $id = (string)zernio_profile();
    if ($id !== '') {
        return $id;
    }
    $profiles = $z->profiles();
    foreach ($profiles as $p) {
        if (!empty($p['isDefault'])) {
            return $p['_id'];
        }
    }
    if (!$profiles) {
        throw new ZernioException(t('مفيش أي Profile في حساب التكامل. اعمل واحد من لوحة التكامل.'));
    }
    return $profiles[0]['_id'];
}

/** الـ Profile المختار في Zernio للشركة الحالية (أو null = كلهم) */
function zernio_profile(): ?string
{
    // مع أكتر من اتصال، كل اتصال بيستخدم البروفايل بتاعه تلقائياً (ZernioMulti::q)
    if (count(connections('zernio')) !== 1) return null;
    $p = connector_setting('zernio', 'profile_id');
    return $p ? (string)$p : null;
}
