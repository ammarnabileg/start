<?php
/** الحسابات المربوطة: عرضها وربطها وإعادة ربطها وفصلها */
$err = null;
$z = zernio_or_null($err);

/**
 * كل طرق الربط المتاحة، مقسمة إلى مجموعات.
 * mode: oauth = صفحة المنصة نفسها، ads = حساب إعلانات، service = موقع/متجر/أداة، apikey = مفتاح
 */
function connect_catalog(): array
{
    $o = function (array $keys, string $mode, array $extra = []) {
        $out = [];
        foreach ($keys as $k => $api) {
            if (is_int($k)) { $k = $api; }
            $out[$k] = ['mode' => $mode, 'api' => $api] + ($extra[$k] ?? []);
        }
        return $out;
    };
    return [
        'social' => [t('التواصل الاجتماعي'), $o(['facebook', 'instagram', 'twitter', 'linkedin', 'tiktok', 'youtube', 'threads', 'pinterest', 'reddit', 'bluesky', 'googlebusiness', 'snapchat'], 'oauth')],
        'messaging' => [t('المراسلة'), $o(['whatsapp', 'telegram', 'discord', 'slack'], 'oauth')],
        'ads' => [t('الإعلانات'), $o(['metaads' => 'facebook', 'googleads' => 'googleads', 'tiktokads' => 'tiktok', 'linkedinads' => 'linkedin', 'xads' => 'twitter', 'pinterestads' => 'pinterest', 'redditads' => 'redditads', 'microsoftads' => 'microsoftads'], 'ads')
            + ['openaiads' => ['mode' => 'apikey', 'api' => 'openai-ads']]],
        'sites' => [t('المواقع والمتاجر'), $o(['shopify', 'wordpress', 'wix', 'webflow'], 'service', ['shopify' => ['field' => 'shop']])],
        'crm' => [t('العملاء والتحليلات'), $o(['hubspot', 'googleanalytics'], 'service')],
        'email' => [t('البريد والتقويم'), $o(['google', 'microsoft'], 'oauth')],
    ];
}

function connect_item(string $key): ?array
{
    foreach (connect_catalog() as $g) {
        if (isset($g[1][$key])) return $g[1][$key];
    }
    return null;
}

/** يقبل mystore أو mystore.myshopify.com أو رابطًا كاملًا، ويرجع العنوان الصحيح أو '' */
function acc_shop_host(string $s): string
{
    $s = strtolower(trim($s)); $s = (string)preg_replace('#^https?://#', '', $s); $s = (string)preg_replace('#[/?\#].*$#', '', $s);
    if ($s !== '' && strpos($s, '.') === false) $s .= '.myshopify.com';
    return preg_match('/^[a-z0-9][a-z0-9-]{0,80}\.myshopify\.com$/', $s) ? $s : '';
}
function acc_is_bad(array $a): bool { return !empty($a['needsReconnection']) || (isset($a['isActive']) && !$a['isActive']); }
function acc_name(array $a): string { $n = trim((string)($a['displayName'] ?? '')); return $n !== '' ? $n : (trim((string)($a['username'] ?? '')) ?: platform_label(plat_canon((string)($a['platform'] ?? '')))); }
/** حسابات هذه الشركة المسموحة للعضو الحالي، بالمعرّف */
function acc_mine($z, bool $fresh = false): array
{
    $prev = Zernio::$noCache; if ($fresh) Zernio::$noCache = true;
    try { $l = $z->allAccounts(zernio_profile()); } finally { Zernio::$noCache = $prev; }
    $o = []; foreach (acc_filter($l) as $a) if (!empty($a['_id'])) $o[(string)$a['_id']] = $a;
    return $o;
}
const ACC_FIRST = 18;
const ACC_KEEP = ['_id', 'platform', 'username', 'displayName', 'profilePicture', 'profileUrl', 'isActive', 'needsReconnection', 'followersCount', 'followersLastUpdated', '_connection', '_connectionId']; // ما تعرضه البطاقة فقط، لا بقية بيانات المزوّد
/** ما تحتاجه بطاقة الحساب: الصلاحية، والاتصالات، والمنصات، وسجل الحالة */
function acc_re_form(array $a, array $o): void
{
    ['multi' => $multi, 'connectable' => $connectable, 'manage' => $manage] = $o;
    $pl = (string)($a['platform'] ?? ''); if (!$manage) return; if (!in_array($pl, $connectable, true)) return; $it = connect_item($pl); $shop = ($it['field'] ?? '') === 'shop'; $key = ($it['mode'] ?? '') === 'apikey'; ?>
      <form method="post" data-no-ajax<?= $shop || $key ? ' class="w-full flex gap-2"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="connect"><input type="hidden" name="platform" value="<?= e($pl) ?>"><?php if ($multi && !empty($a['_connectionId'])): ?><input type="hidden" name="conn" value="<?= (int)$a['_connectionId'] ?>"><?php endif; ?>
        <?php if ($shop): ?><input name="shop" class="input !mt-0 flex-1 min-w-0" dir="ltr" placeholder="mystore.myshopify.com" required maxlength="120" aria-label="<?= e(t('عنوان متجر Shopify')) ?>"><?php elseif ($key): ?><input name="api_key" type="password" class="input !mt-0 flex-1 min-w-0" dir="ltr" placeholder="API Key" required maxlength="400" autocomplete="off" aria-label="API Key"><?php endif; ?>
        <button class="btn-primary shrink-0" aria-label="<?= e(t('إعادة ربط %s', acc_name($a))) ?>"><?= e(t('إعادة ربط')) ?></button></form><?php
}
function acc_downs(int $n): string { return $n === 1 ? t('توقف مرة واحدة خلال 90 يومًا') : ($n === 2 ? t('توقف مرتين خلال 90 يومًا') : ($n % 100 >= 3 && $n % 100 <= 10 ? t('توقف %s مرات خلال 90 يومًا', $n) : t('توقف %s مرة خلال 90 يومًا', $n))); }
function acc_card(array $a, array $o): void
{
    ['multi' => $multi, 'manage' => $manage, 'social' => $social, 'health' => $health] = $o;
    $b = acc_is_bad($a); $pl = (string)($a['platform'] ?? ''); $aid = (string)($a['_id'] ?? ''); $name = acc_name($a); $un = ltrim(trim((string)($a['username'] ?? '')), '@');
          $purl = preg_match('#^https://#i', (string)($a['profileUrl'] ?? '')) ? (string)$a['profileUrl'] : ''; ?>
        <article class="card p-5 acc-card flex flex-col" data-id="<?= e($aid) ?>" data-name="<?= e(mb_strtolower($name . ' ' . $un . ' ' . $pl . ' ' . platform_label($pl))) ?>" data-pf="<?= e($pl) ?>" data-st="<?= $b ? 'bad' : 'ok' ?>" aria-label="<?= e(platform_label($pl) . ': ' . $name) ?>">
            <div class="flex items-start gap-3">
              <?= avatar_with_platform($a['profilePicture'] ?? null, $name, $pl, 'w-12 h-12') ?>
              <div class="flex-1 min-w-0">
                <h2 class="font-semibold text-ink-900 truncate" title="<?= e($name) ?>"><?= e($name) ?></h2>
                <div class="text-xs text-ink-500 truncate"><?= e(platform_label($pl)) ?><?php if ($un !== '' && $un !== $name): ?> · <span dir="ltr">@<?= e($un) ?></span><?php endif; ?></div>
              </div>
              <span class="text-xs font-semibold rounded-full px-2 py-1 whitespace-nowrap <?= $b ? 'bg-red-50 text-red-700' : 'bg-lime-50 text-lime-700' ?>"><?= e($b ? t('متوقف') : t('يعمل')) ?></span>
            </div>
            <?php if (isset($a['followersCount']) || ($multi && !empty($a['_connection']))): ?><div class="flex flex-wrap gap-2 mt-4 text-xs text-ink-500">
              <?php if (isset($a['followersCount'])): ?><?php $fu = strtotime((string)($a['followersLastUpdated'] ?? '')); ?><span class="badge"><?= e(t('المتابعون: %s', number_format((int)$a['followersCount'])) . ($fu ? ' · ' . t('حُدّث %s', act_ago(gmdate('Y-m-d H:i:s', $fu))) : '')) ?></span><?php endif; ?>
              <?php if ($multi && !empty($a['_connection'])): ?><span class="badge"><?= e(strpos((string)$a['_connection'], '@') === false ? $a['_connection'] : t('اتصال: %s', strstr((string)$a['_connection'], '@', true))) ?></span><?php endif; ?>
            </div><?php endif; ?>
            <?php if ($hl = $health[$aid] ?? []): $bad90 = $hl['bad']; ?><details class="mt-3 text-xs text-ink-600"><summary class="adx-sum"><?= e($bad90 ? t('سجل الاتصال: %s', acc_downs($bad90)) : t('سجل الاتصال: لا توقف مسجَّل')) ?></summary>
              <ul class="ach"><?php $hn0 = $hl['n']; foreach ($hl['ev'] as $hi => $x): $s0 = (int)$x['st']; ?><li class="s<?= $s0 ?>"><i></i><span><?= e($hi === $hn0 - 1 ? ($s0 === 1 ? t('بدأت المتابعة، وكان يعمل') : t('بدأت المتابعة، وكان متوقفًا')) : [t('توقف ويحتاج إعادة ربط'), t('عاد للعمل'), t('فُصل من المنصة')][$s0]) ?></span><bdi dir="ltr"><?= e(fmt_date($x['at'] . 'Z', 'd/m/Y h:i A')) ?></bdi></li><?php endforeach; ?></ul>
              <p class="mt-1 text-ink-500"><?= e(t('الوقت هو وقت ملاحظة التغيّر، لا وقت حدوثه بالضبط.')) ?></p></details><?php endif; ?>
            <?php if (!$b && $pl === 'linkedin'): ?><details class="mt-3 text-xs text-ink-600"><summary class="adx-sum"><?= e(t('حدود لينكدإن')) ?></summary><p class="mt-1 leading-5"><?= e(t('لا يسمح لينكدإن لأي تطبيق خارجي بقراءة الرسائل الخاصة. وتصل التعليقات لصفحات الشركات فقط لا للحسابات الشخصية، وقد تتأخر 10 إلى 15 دقيقة.')) ?></p></details><?php endif; ?>
            <div class="flex flex-wrap items-center gap-2 mt-auto pt-4">
              <?php if ($b): acc_re_form($a, $o); else: ?>
              <?php if (in_array($pl, $social, true) && can('posts.create')): ?><a class="btn-ghost" href="<?= e(url('compose', ['dup_text' => '', 'dup_acc' => $aid])) ?>"><?= e(t('نشر')) ?></a><?php endif; ?>
              <?php if (in_array($pl, ['facebook', 'instagram', 'whatsapp', 'telegram', 'twitter', 'tiktok', 'googlebusiness'], true) && can('inbox.reply')): ?><a class="btn-ghost" href="<?= e(url('inbox', ['acct' => $aid])) ?>"><?= e(t('الرسائل')) ?></a><?php endif; ?>
              <?php if ($pl === 'linkedin' && can('comments.reply')): ?><a class="btn-ghost" href="<?= e(url('comments', ['acct' => $aid])) ?>"><?= e(t('التعليقات')) ?></a><?php endif; ?>
              <?php endif; ?>
              <?php if ($purl !== ''): ?><a class="btn-ghost" href="<?= e($purl) ?>" target="_blank" rel="noopener noreferrer" title="<?= e(t('فتح الحساب على المنصة')) ?>" aria-label="<?= e(t('فتح %s على المنصة في نافذة جديدة', $name)) ?>"><?= ui_icon('link', 'w-4 h-4') ?></a><?php endif; ?>
              <?php if ($manage): ?>
                <form data-fx-reload method="post" class="ms-auto" data-confirm="<?= e(t('فصل %s؟ لن يُنشر ما جُدول عليه، وتتوقف رسائله وتعليقاته هنا حتى تربطه من جديد.', $name)) ?>"><?= csrf_field() ?>
                  <input type="hidden" name="action" value="disconnect"><input type="hidden" name="id" value="<?= e($aid) ?>">
                  <button class="text-sm text-ink-600 hover:text-red-700 px-2.5 min-h-[40px] rounded-lg hover:bg-red-50" aria-label="<?= e(t('فصل %s', $name)) ?>"><?= e(t('فصل')) ?></button></form>
              <?php endif; ?>
            </div>
        </article>
<?php }
$limited = acc_allowed() !== null; // عضو مقيَّد بحسابات معينة: يعيد ربط حساباته، ولا يضيف حسابات جديدة

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!can('accounts.manage')) { flash('error', t('لا تملك صلاحية إدارة الحسابات. اطلبها من مالك الشركة.')); redirect(url('accounts')); }
    if (!$z) { flash('error', t('اربط خدمة النشر أولًا من صفحة التكاملات.')); redirect(url('accounts')); }
    try {
        if ($action === 'connect') {
            $key = (string)($_POST['platform'] ?? '');
            $item = connect_item($key);
            if (!$item) throw new ZernioException(t('هذه المنصة غير مدعومة.'));
            $mine = acc_mine($z, true);
            if ($limited && !array_filter($mine, function ($a) use ($key) { return acc_is_bad($a) && plat_canon((string)($a['platform'] ?? '')) === $key; })) {
                throw new ZernioException(t('حسابك مقيَّد بحسابات محددة، فيمكنك إعادة ربطها فقط. لإضافة حساب جديد تواصل مع مالك الشركة.'));
            }
            $back = base_url() . '/' . url('accounts', ['connected' => 1]);
            // مع أكثر من اتصال: الحساب الجديد يُربط على الاتصال المختار
            $conn = (int)($_POST['conn'] ?? 0);
            $target = ($z instanceof ZernioMulti && $z->isMulti() && in_array($conn, $z->connectionIds(), true)) ? $z->client($conn) : $z;
            $profile = ($z instanceof ZernioMulti && $target !== $z) ? ($z->profileOf($conn) ?: current_profile_id($target)) : current_profile_id($z);
            $api = $item['api'];
            $auth = '';

            if ($item['mode'] === 'oauth') {
                $auth = $target->connectUrl($api, $profile, $back);
            } elseif ($item['mode'] === 'ads') {
                $q = ['profileId' => $profile, 'redirect_url' => $back];
                // إعلانات X تحتاج حساب X مربوطًا، وبقية المنصات تستخدم الحساب الموجود إن وُجد
                if (in_array($api, ['twitter', 'facebook', 'linkedin', 'pinterest', 'tiktok'], true)) {
                    $pick = null;
                    foreach ($target->accounts($profile) as $a) {
                        if (($a['platform'] ?? '') === $api && acc_ok((string)($a['_id'] ?? ''))) { $pick = $a['_id']; if (!acc_is_bad($a)) break; }
                    }
                    if ($api === 'twitter' && !$pick) throw new ZernioException(t('اربط حساب X أولًا من مجموعة «التواصل الاجتماعي»، ثم اربط إعلاناته.'));
                    if ($pick) $q['accountId'] = $pick;
                }
                $r = $target->request('GET', '/v1/connect/' . rawurlencode($api) . '/ads', $q);
                if (!empty($r['alreadyConnected'])) {
                    $who = trim((string)($r['displayName'] ?? $r['username'] ?? ''));
                    flash('info', $who !== '' ? t('%s مربوطة بالفعل (%s).', platform_label($key), $who) : t('%s مربوطة بالفعل.', platform_label($key)));
                    redirect(url('accounts'));
                }
                $auth = (string)($r['authUrl'] ?? '');
            } elseif ($item['mode'] === 'service') {
                $q = ['profileId' => $profile, 'redirect_url' => $back];
                if (($item['field'] ?? '') === 'shop') {
                    $q['shop'] = acc_shop_host((string)($_POST['shop'] ?? ''));
                    if ($q['shop'] === '') throw new ZernioException(t('اكتب عنوان متجر Shopify الذي ينتهي بـ myshopify.com (مثال: mystore.myshopify.com).'));
                }
                $auth = (string)($target->request('GET', '/v1/connect/' . rawurlencode($api), $q)['authUrl'] ?? '');
            } elseif ($item['mode'] === 'apikey') {
                $key2 = trim((string)($_POST['api_key'] ?? ''));
                if (!preg_match('/^[\x21-\x7E]{16,400}$/', $key2)) throw new ZernioException(t('مفتاح الـ API غير صحيح. انسخه كاملًا دون مسافات.'));
                $target->request('POST', '/v1/connect/' . $api . '/credentials', [], ['apiKey' => $key2, 'profileId' => $profile]);
                log_activity('account.connect', platform_label($key));
                flash('success', t('تم ربط %s.', platform_label($key)));
                redirect(url('accounts', ['refresh' => 1]));
            }
            // لا نحوّل المستخدم إلا إلى صفحة https كاملة
            if (!preg_match('#^https://[^/\s]+#i', $auth)) throw new ZernioException(t('تعذر فتح صفحة الربط. حاول مرة أخرى بعد قليل.'));
            // نحفظ الحالة قبل المغادرة لنعرف عند العودة: هل أُضيف حساب فعلًا؟
            $_SESSION['acc_before'] = ['ws' => (int)ws('id'), 'platform' => $key, 'at' => time(), 'ids' => array_map('acc_is_bad', $mine)];
            redirect($auth);
        }
        if ($action === 'disconnect') {
            $id = (string)($_POST['id'] ?? ''); $mine = acc_mine($z, true);
            // المعرّف من حسابات هذه الشركة المسموحة لي فقط: مفتاح الخدمة قد يخدم أكثر من شركة
            if ($id === '' || !isset($mine[$id])) { flash('error', t('هذا الحساب غير موجود في شركتك، أو فُصل من قبل.')); redirect(url('accounts', ['refresh' => 1])); }
            $a = $mine[$id]; $lbl = platform_label(plat_canon((string)($a['platform'] ?? ''))) . ' · ' . acc_name($a);
            try {
                $z->disconnect($id);
            } catch (ZernioException $ex) {
                if ((int)$ex->status !== 404) throw $ex; // 404: فُصل بين القراءة والحذف
            }
            ach_record((int)ws('id'), [['_id' => $id, '__st' => 2]]); log_activity('account.disconnect', $lbl);
            flash('success', t('فُصل الحساب: %s', $lbl));
            redirect(url('accounts', ['refresh' => 1]));
        }
    } catch (ZernioException $ex) {
        flash('error', $ex->getMessage());
    }
    redirect(url('accounts'));
}

// إعادة الربط تستخدم طريقة الربط نفسها
$connectable = [];
foreach (connect_catalog() as $g) { $connectable = array_merge($connectable, array_keys($g[1])); }

// العودة من الربط أو الفصل: القائمة المخزنة قديمة، فنقرأها من جديد مرة واحدة
$fresh = isset($_GET['connected']) || isset($_GET['refresh']);
if ($fresh) Zernio::$noCache = true;

$accounts = []; $savedAt = 0;
$apiError = null; $saveK = $z ? 'acc_list_' . (int)ws('id') . '_' . substr(sha1((string)zernio_profile()), 0, 10) : '';
$live = isset($_GET['live']); if ($live) Zernio::$noCache = true; // طلب في الخلفية بعد عرض القائمة المحفوظة
$sig = function (array $l): string { $o = []; foreach (acc_filter($l) as $a) $o[] = [(string)($a['_id'] ?? ''), acc_name($a), acc_is_bad($a), (int)($a['followersCount'] ?? 0)]; sort($o); return substr(sha1(json_encode($o)), 0, 16); };
$saved = $z && !$fresh && !$live && !(defined('DEMO_MODE') && DEMO_MODE) ? mi_cache_get($saveK, 7 * 86400) : null;
// لم تتغير الخدمة منذ دقيقتين: النسخة المؤقتة تكفي. غير ذلك تُعرض المحفوظة فورًا وتُحدَّث بعدها، فلا ينتظر أحد المزوّد
if (is_array($saved) && ((int)$saved['at'] < time() - 110 || $saved['gen'] !== $z->dataVersion())) { $accounts = (array)$saved['l']; $savedAt = (int)$saved['at']; }
$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/accounts.json') ? json_decode((string)file_get_contents($fxd . '/accounts.json'), true) : null;
if ($fx) {
    $accounts = $fx;
} elseif ($z && !$savedAt) {
    try {
        $accounts = $z->allAccounts(zernio_profile());
        if (!Zernio::$lastStale && !$saved) mi_cache_put($saveK, ['at' => time(), 'gen' => $z->dataVersion(), 'l' => array_map(function ($a) { return array_intersect_key($a, array_flip(ACC_KEEP)); }, $accounts)]);
        if (!Zernio::$lastStale) ach_record((int)ws('id'), $accounts); // لا نسجّل من نسخة قديمة عُرضت بسبب عطل
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}
if ($live) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode($apiError || Zernio::$lastStale ? ['ok' => false] : ['ok' => true, 'sig' => $sig($accounts)])); }
$listSig = $savedAt ? $sig($accounts) : ''; $health = ach_map((int)ws('id'));
$accounts = acc_filter($accounts); // العضو المقيَّد يرى حساباته فقط
// توحيد اسم المنصة (Google Business يأتي أحيانًا باسم gmb)
foreach ($accounts as &$__a) { if (isset($__a['platform'])) $__a['platform'] = plat_canon((string)$__a['platform']); } unset($__a);
usort($accounts, function ($a, $b) { return [(int)acc_is_bad($b), (string)($a['platform'] ?? ''), mb_strtolower(acc_name($a))] <=> [(int)acc_is_bad($a), (string)($b['platform'] ?? ''), mb_strtolower(acc_name($b))]; }); // المتوقفة أولًا

$social = array_keys(connect_catalog()['social'][1]); $co = ['multi' => $z instanceof ZernioMulti && $z->isMulti(), 'connectable' => $connectable, 'manage' => can('accounts.manage'), 'social' => $social, 'health' => $health];
if (isset($_GET['rest'])) { foreach (array_slice($accounts, ACC_FIRST) as $a) acc_card($a, $co); exit; } // بقية البطاقات عند الطلب
$backBad = false;
if (isset($_GET['connected'])) {
    $bf = $_SESSION['acc_before'] ?? null; unset($_SESSION['acc_before']);
    if (is_array($bf) && (int)$bf['ws'] === (int)ws('id') && time() - (int)$bf['at'] < 3600 && !$apiError) {
        $pl = platform_label((string)$bf['platform']); $new = []; $fixed = [];
        foreach ($accounts as $a) { $aid = (string)($a['_id'] ?? ''); if (!isset($bf['ids'][$aid])) $new[] = acc_name($a); elseif ($bf['ids'][$aid] && !acc_is_bad($a)) $fixed[] = acc_name($a); }
        if ($new) { log_activity('account.connect', $pl . ' · ' . implode('، ', array_slice($new, 0, 10))); flash('success', t('تم ربط: %s', implode('، ', array_slice($new, 0, 5)) . (count($new) > 5 ? '…' : ''))); }
        elseif ($fixed) { $backBad = true; log_activity('account.connect', $pl . ' · ' . implode('، ', array_slice($fixed, 0, 10))); flash('success', t('عاد للعمل: %s', implode('، ', array_slice($fixed, 0, 5)))); }
        elseif (isset($_GET['error']) || isset($_GET['error_description'])) flash('error', t('لم يكتمل ربط %s: رفضت المنصة الطلب أو أُلغي.', $pl));
        else flash('info', t('لم يظهر حساب %s جديد. إن لم تكمل الخطوات فأعد المحاولة، وإن أكملتها فحدّث الصفحة بعد دقيقة.', $pl));
    }
}

render(t('الحسابات المربوطة'), 'accounts', function () use ($z, $fx, $accounts, $apiError, $connectable, $limited, $fresh, $co, $savedAt, $listSig, $backBad) {
    $manage = can('accounts.manage'); $canAdd = $manage && !$limited;
    $head = function () use ($canAdd, $z, $apiError) { ?>
    <div class="ui-head">
      <div><h1><?= e(t('الحسابات المربوطة')) ?></h1><p><?= e(t('الصفحات والحسابات التي تنشر عليها الشركة وتستقبل رسائلها، وحالة كل منها.')) ?></p></div>
      <?php if ($canAdd && $z && !$apiError): ?><button type="button" class="btn-primary" data-add><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('ربط حساب')) ?></button><?php endif; ?>
    </div><?php };
    if (!$z && !$fx) { $head(); no_api_box(); return; }
    if ($apiError) { $head(); error_box($apiError); ?><a class="btn-ghost mt-3" href="<?= e(url('accounts', ['refresh' => 1])) ?>"><?= ui_icon('refresh', 'w-4 h-4') ?><?= e(t('إعادة المحاولة')) ?></a><?php return; }
    $multi = $z instanceof ZernioMulti && $z->isMulti();
    $cat = connect_catalog();
    $byPlat = []; $badList = [];
    foreach ($accounts as $a) { $p0 = (string)($a['platform'] ?? ''); $byPlat[$p0] = ($byPlat[$p0] ?? 0) + 1; if (acc_is_bad($a)) $badList[] = $a; }
    $bad = count($badList);
    $head(); ?>
    <?php if ($savedAt): ?><p id="accLive" class="text-sm text-ink-600 mb-4" role="status" data-sig="<?= e($listSig) ?>" data-err="<?= e(t('تعذر تحديث القائمة الآن. المعروض قائمة محفوظة: %s.', act_ago(gmdate('Y-m-d H:i:s', $savedAt)))) ?>" data-new="<?= e(t('تغيّرت القائمة.')) ?>"><span><?= e(t('قائمة محفوظة: %s. جارٍ تحديثها…', act_ago(gmdate('Y-m-d H:i:s', $savedAt)))) ?></span> <a class="link" href="<?= e(url('accounts', ['refresh' => 1])) ?>" hidden><?= e(t('تحديث الصفحة')) ?></a></p><?php endif; ?>
    <?php if ($accounts): ?>
    <div class="ui-kpis" id="accKpi" role="group" aria-label="<?= e(t('تصفية حسب الحالة')) ?>" style="grid-template-columns:repeat(3,minmax(0,1fr))">
      <?php foreach ([['', t('كل الحسابات'), count($accounts)], ['ok', t('تعمل'), count($accounts) - $bad], ['bad', t('تحتاج إعادة ربط'), $bad]] as [$k, $l, $v]): ?>
        <button type="button" data-st="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>" class="ui-kpi wsx-k text-start <?= $k === '' ? 'on' : '' ?>"><b <?= $k === 'bad' && $v ? 'class="!text-red-700"' : '' ?>><?= (int)$v ?></b><span><?= e($l) ?></span></button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($bad): ?>
      <section class="rounded-2xl border border-red-200 bg-red-50 p-4 mb-5" aria-labelledby="accBadH">
        <h2 id="accBadH" class="font-bold text-red-800"><?= e(t('حسابات متوقفة: %s. لا يعمل عليها النشر ولا الرسائل.', $bad)) ?></h2>
        <p class="text-sm text-red-700 mt-1"><?= e(t('يحدث هذا عند تغيير كلمة المرور أو انتهاء الصلاحية. إعادة الربط لا تحذف شيئًا.')) ?><?= $manage ? '' : ' ' . e(t('اطلب إعادة ربطها ممن يدير الحسابات في شركتك.')) ?></p>
        <?php $nx = array_values(array_filter($badList, function ($a) use ($connectable) { return in_array((string)($a['platform'] ?? ''), $connectable, true); }))[0] ?? null; if ($manage && $nx && $bad > 1): ?><div class="acc-next"><span><?= e($backBad ? t('التالي:') : t('ابدأ بـ:')) ?> <?= platform_icon((string)$nx['platform'], 'w-4 h-4') ?> <b><bdi><?= e(acc_name($nx)) ?></bdi></b></span><?php acc_re_form($nx, $co); ?></div><?php endif; ?>
        <?php if ($bad < count($accounts)): ?><button type="button" class="btn-ghost mt-3" data-badgo><?= e(t('اعرض المتوقفة فقط')) ?></button><?php endif; ?>
      </section>
    <?php endif; ?>
    <?php $missing = array_values(array_filter(['facebook', 'instagram', 'whatsapp', 'tiktok', 'googlebusiness', 'youtube', 'linkedin'], function ($p) use ($byPlat) { return empty($byPlat[$p]); }));
    if ($accounts && $missing && $canAdd): ?>
      <div class="rounded-2xl border border-dashed border-ink-200 p-4 mb-5 flex flex-wrap items-center gap-2" id="accMiss" data-k="acc-miss-<?= (int)ws('id') ?>" hidden>
        <span class="text-sm text-ink-600 me-2"><?= e(t('منصات لم تربطها بعد:')) ?></span>
        <?php foreach ($missing as $p): ?>
          <button type="button" class="chip" data-add="<?= e($p) ?>"><?= platform_icon($p, 'w-4 h-4') ?><?= e(platform_label($p)) ?></button>
        <?php endforeach; ?>
        <button type="button" class="ms-auto text-sm text-ink-500 hover:text-ink-900 px-2 min-h-[40px]" data-miss-x><?= e(t('إخفاء')) ?></button>
      </div>
    <?php endif; ?>

    <?php if (count($accounts) > 1): ?>
    <div class="wsx-tools mb-4"><label class="wsx-q"><?= ui_icon('search', 'w-4 h-4') ?><span class="sr-only"><?= e(t('ابحث عن حساب بالاسم')) ?></span><input type="search" id="accSearch" placeholder="<?= e(t('ابحث عن حساب بالاسم')) ?>" autocomplete="off"></label></div>
    <?php endif; ?>
    <?php if (count($byPlat) > 1): ?>
      <div class="flex gap-2 overflow-x-auto pb-1 mb-5" id="accPlat" role="group" aria-label="<?= e(t('تصفية حسب المنصة')) ?>" style="scrollbar-width:none">
        <button type="button" data-pf="" aria-pressed="true" class="chip on"><?= e(t('كل المنصات')) ?></button>
        <?php foreach ($byPlat as $pp => $n): ?>
          <button type="button" data-pf="<?= e($pp) ?>" aria-pressed="false" class="chip"><?= platform_icon($pp, 'w-4 h-4') ?><?= e(platform_label($pp)) ?> <span class="text-xs text-ink-500"><?= (int)$n ?></span></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!$accounts): ?>
      <div class="ds-state card p-10 text-center">
        <span class="inline-grid place-items-center w-12 h-12 rounded-2xl bg-brand-50 text-brand-700 mb-3"><?= ui_icon('link', 'w-6 h-6') ?></span>
        <h2 class="text-lg font-bold text-ink-900"><?= e($limited ? t('لا توجد حسابات متاحة لك') : t('لا توجد حسابات مربوطة بعد')) ?></h2>
        <p class="text-sm text-ink-500 mt-1"><?= e($limited ? t('الحسابات المسموحة لك لم تعد مربوطة. تواصل مع مالك الشركة.') : ($canAdd ? t('اربط صفحات الشركة وحساباتها لتنشر عليها وترد على رسائلها من هنا.') : t('اطلب ربط الحسابات ممن يدير الحسابات في شركتك.'))) ?></p>
        <?php if ($canAdd): ?><button type="button" class="btn-primary mt-4" data-add><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('ربط حساب')) ?></button><?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4" id="accGrid">
      <?php foreach (array_slice($accounts, 0, ACC_FIRST) as $a) acc_card($a, $co); ?>
    </div>
    <?php $restN = max(0, count($accounts) - ACC_FIRST); if ($restN): ?><div class="text-center mt-5"><button type="button" class="btn-ghost" id="accMore" data-u="<?= e(url('accounts', ['rest' => 1])) ?>" data-err="<?= e(t('تعذر تحميل بقية الحسابات. حاول مرة أخرى.')) ?>"><?= e(t('عرض بقية الحسابات (%s)', $restN)) ?></button></div><?php endif; ?>
    <p id="accNone" role="status" class="ds-state card p-8 text-center text-sm text-ink-500" hidden><?= e(t('لا توجد حسابات تطابق البحث.')) ?></p>

    <?php if ($canAdd && $z): ?>
    <dialog id="addAcc" class="wsx-dlg" style="width:min(820px,95vw)" aria-labelledby="addAccH">
      <div class="p-6">
        <button type="button" class="wsx-x" data-x aria-label="<?= e(t('إغلاق')) ?>">✕</button>
        <h2 id="addAccH" class="font-bold text-ink-900"><?= e(t('ربط حساب جديد')) ?></h2>
        <p class="text-sm text-ink-500 mt-1 mb-4"><?= e(t('اختر المنصة، وسجّل الدخول في صفحتها ووافق على الصلاحيات، ثم تعود إلى هنا. قد تطلب المنصة اختيار الصفحة أو حساب الإعلانات.')) ?></p>
        <?php if ($multi): ?>
          <label class="block mb-4 max-w-sm"><span class="label"><?= e(t('الاتصال الذي يُربط عليه الحساب')) ?></span>
            <select id="connPick" class="input"><?php foreach ($z->connectionIds() as $cid): ?><option value="<?= (int)$cid ?>"><?= e($z->label($cid)) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <label class="wsx-q mb-3"><?= ui_icon('search', 'w-4 h-4') ?><span class="sr-only"><?= e(t('ابحث عن منصة')) ?></span><input type="search" id="connQ" placeholder="<?= e(t('ابحث عن منصة')) ?>" autocomplete="off"></label>
        <div class="ui-tabs" id="connTabs" role="tablist" aria-label="<?= e(t('أنواع المنصات')) ?>">
          <?php $first = true; foreach ($cat as $gk => [$gl, $items]): ?>
            <button type="button" role="tab" id="cnt-<?= e($gk) ?>" aria-controls="cnp-<?= e($gk) ?>" aria-selected="<?= $first ? 'true' : 'false' ?>" tabindex="<?= $first ? 0 : -1 ?>"><?= e($gl) ?></button>
          <?php $first = false; endforeach; ?>
        </div>
        <?php $first = true; foreach ($cat as $gk => [$gl, $items]): ?>
          <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3 conn-panel <?= $first ? '' : 'hidden' ?>" role="tabpanel" id="cnp-<?= e($gk) ?>" aria-labelledby="cnt-<?= e($gk) ?>">
            <?php foreach ($items as $p => $it): $needsInput = !empty($it['field']) || $it['mode'] === 'apikey'; $have = (int)($byPlat[$p] ?? 0); ?>
              <form method="post" data-no-ajax class="conn-it min-w-0" data-p="<?= e($p) ?>" data-q="<?= e(mb_strtolower($p . ' ' . platform_label($p))) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="connect"><input type="hidden" name="platform" value="<?= e($p) ?>">
                <?php if ($multi): ?><input type="hidden" name="conn" class="connField" value="<?= (int)$z->connectionIds()[0] ?>"><?php endif; ?>
                <?php if ($needsInput): ?>
                  <details class="rounded-xl border border-ink-200">
                    <summary class="flex flex-col items-center gap-2 py-4 text-sm text-ink-700 cursor-pointer list-none"><?= platform_icon($p, 'w-8 h-8') ?><span><?= e(platform_label($p)) ?></span><?php if ($have): ?><span class="text-xs text-lime-700"><?= e(t('المربوط: %s', $have)) ?></span><?php endif; ?></summary>
                    <div class="px-3 pb-3 space-y-2">
                      <?php if (($it['field'] ?? '') === 'shop'): ?><input name="shop" class="input !mt-0" dir="ltr" placeholder="mystore.myshopify.com" required maxlength="120" aria-label="<?= e(t('عنوان متجر Shopify')) ?>">
                      <?php else: ?><input name="api_key" type="password" class="input !mt-0" dir="ltr" placeholder="API Key" required maxlength="400" autocomplete="off" aria-label="API Key"><?php endif; ?>
                      <button class="btn-primary w-full"><?= e(t('ربط')) ?></button>
                    </div>
                  </details>
                <?php else: ?>
                  <button class="w-full h-full flex flex-col items-center gap-2 rounded-xl border border-ink-200 hover:border-brand-500 py-4 text-sm text-ink-700 transition">
                    <?= platform_icon($p, 'w-8 h-8') ?><span class="text-center leading-tight px-1"><?= e(platform_label($p)) ?></span>
                    <?php if ($have): ?><span class="text-xs text-lime-700"><?= e(t('المربوط: %s', $have)) ?></span><?php endif; ?>
                  </button>
                <?php endif; ?>
              </form>
            <?php endforeach; ?>
          </div>
        <?php $first = false; endforeach; ?>
        <p id="connNone" role="status" class="text-center text-sm text-ink-500 py-6" hidden><?= e(t('لا توجد منصة بهذا الاسم.')) ?></p>
      </div>
    </dialog>
    <?php endif; ?>

    <script>
    (function () {
      var $ = function (i) { return document.getElementById(i); }, all = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
      var q = $('accSearch'), st = '', pf = '';
      function nz(s) { return String(s).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').trim(); } // «احمد» تجد «أحمد»
      // نماذج الربط تنتقل إلى صفحة المنصة: ضغطة ثانية أثناء الانتظار تفتح طلبًا ثانيًا
      document.addEventListener('submit', function (e) { var f = e.target; if (e.defaultPrevented || !f.matches('form[data-no-ajax]')) return; if (f.dataset.busy) { e.preventDefault(); return; } f.dataset.busy = '1'; var b = f.querySelector('button:not([type=button])'); if (b) { b.setAttribute('aria-busy', 'true'); b.style.opacity = '.6'; } });
      window.addEventListener('pageshow', function () { all('form[data-busy]').forEach(function (f) { delete f.dataset.busy; var b = f.querySelector('[aria-busy]'); if (b) { b.removeAttribute('aria-busy'); b.style.opacity = ''; } }); });
      var bg = document.querySelector('[data-badgo]'); if (bg) bg.addEventListener('click', function () { var k = document.querySelector('#accKpi [data-st=bad]'); k.click(); var c = document.querySelector('.acc-card:not(.hidden) .btn-primary'); if (c) { c.focus({ preventScroll: true }); $('accGrid').scrollIntoView({ block: 'nearest' }); } });
      // بقية البطاقات تُحمَّل مرة واحدة: بالزر، أو عند أول بحث أو تصفية حتى يشملا الكل
      var more = $('accMore'), loading = null;
      function rest() {
        if (!more) return Promise.resolve(); if (loading) return loading; more.disabled = true; more.setAttribute('aria-busy', 'true');
        return loading = fetch(more.dataset.u, { credentials: 'same-origin' }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (h) {
          var have = {}; all('.acc-card').forEach(function (c) { have[c.dataset.id] = 1; }); var d = document.createElement('template'); d.innerHTML = h;
          all('.acc-card', d.content).forEach(function (c) { if (!have[c.dataset.id]) $('accGrid').appendChild(c); }); more.parentNode.remove(); more = null;
        }).catch(function () { loading = null; more.disabled = false; more.removeAttribute('aria-busy'); if (window.fxToast) window.fxToast(more.dataset.err, 'error'); });
      }
      if (more) more.addEventListener('click', function () { rest().then(apply); });
      function keep() { var u = new URL(location.href); ['connected', 'refresh', 'error', 'error_description', 'platform', 'accountId', 'username', 'profileId'].forEach(function (k) { u.searchParams.delete(k); }); [['q', q ? q.value.trim() : ''], ['st', st], ['pl', pf]].forEach(function (x) { if (x[1]) u.searchParams.set(x[0], x[1]); else u.searchParams.delete(x[0]); }); history.replaceState(null, '', u); }
      function apply() {
        if (more && !loading && ((q && q.value.trim()) || st || pf)) rest().then(function () { if (!more) apply(); });
        keep(); var term = q ? nz(q.value) : '', shown = 0, cards = all('.acc-card');
        cards.forEach(function (c) { var ok = (!term || nz(c.dataset.name).indexOf(term) > -1) && (!st || c.dataset.st === st) && (!pf || c.dataset.pf === pf); c.classList.toggle('hidden', !ok); if (ok) shown++; });
        $('accNone').hidden = shown > 0 || !cards.length || !!more;
      }
      function press(list, b) { list.forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }
      if (q) q.addEventListener('input', apply);
      var ks = all('#accKpi [data-st]'); ks.forEach(function (b) { b.addEventListener('click', function () { st = b.dataset.st; press(ks, b); apply(); }); });
      var ps = all('#accPlat .chip'); ps.forEach(function (b) { b.addEventListener('click', function () { pf = b.dataset.pf; press(ps, b); apply(); }); });
      document.addEventListener('keydown', function (e) { if (e.key === '/' && q && !document.querySelector('dialog[open]') && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) && !document.activeElement.isContentEditable) { e.preventDefault(); q.focus(); } });
      var ms = $('accMiss'); if (ms) { var off = null; try { off = localStorage.getItem(ms.dataset.k); } catch (e) {} ms.hidden = !!off; ms.querySelector('[data-miss-x]').addEventListener('click', function () { ms.hidden = true; try { localStorage.setItem(ms.dataset.k, '1'); } catch (e) {} }); }
      // التصفية في الرابط، وتبقى بعد الربط والفصل
      var SK = 'acc-f', prm = new URLSearchParams(location.search), want = { q: prm.get('q') || '', st: prm.get('st') || '', pl: prm.get('pl') || '' };
      document.addEventListener('submit', function (e) { if (e.target.closest('.acc-card,.acc-next')) try { sessionStorage.setItem(SK, JSON.stringify({ q: q ? q.value : '', st: st, pl: pf })); } catch (x) {} }, true);
      <?php if ($fresh): ?>try { var sv = JSON.parse(sessionStorage.getItem(SK) || 'null'); sessionStorage.removeItem(SK); if (sv && !want.q && !want.st && !want.pl) want = sv; } catch (x) {}
      setTimeout(keep, 60);<?php endif; ?>
      (function () {
        var a = ks.filter(function (b) { return b.dataset.st === want.st; })[0], c = ps.filter(function (b) { return b.dataset.pf === want.pl; })[0];
        if (want.st === 'bad' && a && a.querySelector('b').textContent === '0') a = null; // لم يبقَ متوقف: لا نعرض قائمة فارغة
        if (want.q && q) q.value = want.q; if (want.st && a) { st = want.st; press(ks, a); } if (want.pl && c) { pf = want.pl; press(ps, c); } if ((q && q.value) || st || pf) apply();
      })();
      var lv = $('accLive'); if (lv) fetch(<?= json_encode(url('accounts', ['live' => 1])) ?>, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) throw 0; if (j.sig === lv.dataset.sig) { lv.remove(); return; }
        if (!document.querySelector('dialog[open]') && !/INPUT|TEXTAREA/.test(document.activeElement.tagName) && !document.querySelector('form[data-busy]')) { location.reload(); return; }
        lv.firstElementChild.textContent = lv.dataset.new; lv.querySelector('a').hidden = false;
      }).catch(function () { lv.firstElementChild.textContent = lv.dataset.err; lv.querySelector('a').hidden = false; });
      var dl = $('addAcc'); if (!dl) return;
      var cq = $('connQ'), tabs = all('#connTabs [role=tab]'), cur = tabs[0];
      function show() {
        var s = nz(cq.value), n = 0; $('connTabs').style.display = s ? 'none' : '';
        all('.conn-panel').forEach(function (p) { var any = false; all('.conn-it', p).forEach(function (f) { var ok = !s || nz(f.dataset.q).indexOf(s) > -1; f.classList.toggle('hidden', !ok); if (ok) { any = true; n++; } }); p.classList.toggle('hidden', s ? !any : p.id !== cur.getAttribute('aria-controls')); });
        $('connNone').hidden = n > 0;
      }
      function pick(b, focus) { cur = b; tabs.forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); x.tabIndex = x === b ? 0 : -1; }); show(); if (focus) b.focus(); }
      tabs.forEach(function (b, i) { b.addEventListener('click', function () { pick(b); }); b.addEventListener('keydown', function (e) { var r = document.dir === 'rtl' ? -1 : 1, d = { ArrowRight: r, ArrowLeft: -r }[e.key]; if (!d) return; e.preventDefault(); pick(tabs[(i + d + tabs.length) % tabs.length], true); }); });
      cq.addEventListener('input', show);
      dl.addEventListener('close', function () { cq.value = ''; show(); });
      dl.addEventListener('mousedown', function (e) { if (e.target === dl) dl.close(); });
      dl.querySelector('[data-x]').addEventListener('click', function () { dl.close(); });
      all('[data-add]').forEach(function (b) { b.addEventListener('click', function () { dl.showModal(); if (b.dataset.add) { var f = dl.querySelector('[data-p="' + b.dataset.add + '"]'); if (f) { pick($(f.closest('.conn-panel').getAttribute('aria-labelledby'))); var t = f.querySelector('button,summary'); t && t.focus(); } } else cq.focus(); }); });
      var pk = $('connPick'); if (pk) pk.addEventListener('change', function () { all('.connField').forEach(function (i) { i.value = pk.value; }); });
    })();
    </script>
    <?php
}, ['hideTitle' => true]);
