<?php
/**
 * تحليلات الفريق وخدمة العملا (جزء من صفحة تحليلات الرسائل)
 */

const IA2_SAMPLE = 8; // محادثات العينة: كل واحدة طلب قراءة، وتُجلب معًا

/** ردود الأعضاء من سجل النشاط بين وقتين: [rows => [[user_id, name, convs, replies]], recent => [[conv_id, user_id, ts]]] */
function ia2_member_replies(int $fromTs, int $toTs): array
{
    $w = current_workspace();
    if (!$w) return ['rows' => [], 'recent' => []];
    $sql = "FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
        WHERE a.workspace_id = ? AND a.action = 'inbox.reply' AND a.created_at BETWEEN FROM_UNIXTIME(?) AND FROM_UNIXTIME(?) AND a.user_id IS NOT NULL";
    try {
        $st = db()->prepare("SELECT a.user_id, u.name, COUNT(DISTINCT a.details) AS convs, COUNT(*) AS replies $sql GROUP BY a.user_id, u.name ORDER BY convs DESC, replies DESC LIMIT 100");
        $st->execute([$w['id'], $fromTs, $toTs]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        // كل رد بتوقيته، للمقارنة بعينة المحادثات
        $st = db()->prepare("SELECT a.user_id, a.details AS conv_id, UNIX_TIMESTAMP(a.created_at) AS ts $sql ORDER BY a.id DESC LIMIT 500");
        $st->execute([$w['id'], $fromTs, $toTs]);
        return ['rows' => $rows, 'recent' => $st->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Throwable $e) { error_log('ia2 replies: ' . $e->getMessage()); return ['rows' => [], 'recent' => []]; }
}

/** اسم شريحة زمن الرد بلغة الواجهة بدل الرمز الخام من المصدر */
function ia2_bucket_label(array $h): string
{
    if (isset($h['upperSeconds'])) return t('خلال %s', an_duration((float)$h['upperSeconds']));
    return isset($h['lowerSeconds']) ? t('أكثر من %s', an_duration((float)$h['lowerSeconds'])) : t('أطول من ذلك');
}

function ia2_ts($iso): ?int
{
    if (!$iso) return null;
    $t = strtotime((string)$iso);
    return $t === false ? null : $t;
}

/**
 * زمن الرد لكل عضو من عينة: لكل رد مسجل، نشوف آخر رسالة واردة من العميل قبله في نفس المحادثة.
 * $messagesByConv = [convId => [messages...]]
 * يرجع [byUser => [uid => [sum, n, within1h]], samples => n, within1h => n, incoming => [texts]]
 */
function ia2_response_sample(array $recent, array $messagesByConv): array
{
    $byUser = []; $n = 0; $fast = 0; $firstAt = [];
    usort($recent, function ($a, $b) { return $a['ts'] <=> $b['ts']; }); // من الأقدم: أول رد هو المحسوب
    foreach ($recent as $r) {
        $msgs = $messagesByConv[$r['conv_id']] ?? null;
        if (!$msgs) continue;
        $replyTs = (int)$r['ts'];
        $lastIn = null; $prevOut = null;
        foreach ($msgs as $m) {
            $t = ia2_ts($m['createdAt'] ?? null);
            if ($t === null || $t > $replyTs + 60) continue;
            if (($m['direction'] ?? '') === 'incoming') {
                if ($lastIn === null || $t > $lastIn) $lastIn = $t;
            }
        }
        if ($lastIn === null) continue;
        // لو فيه رد طالع بين رسالة العميل والرد ده (ومش هو نفسه) يبقى الرد ده مش أول رد
        foreach ($msgs as $m) {
            $t = ia2_ts($m['createdAt'] ?? null);
            if (($m['direction'] ?? '') === 'outgoing' && $t !== null && $t > $lastIn && $t < $replyTs - 120) { $prevOut = $t; break; }
        }
        if ($prevOut !== null) continue;
        // رسالتان متتاليتان من العضو على السؤال نفسه = رد واحد
        $key = $r['conv_id'] . '|' . $lastIn; $firstAt[$key] = $firstAt[$key] ?? null;
        if ($firstAt[$key] !== null && $firstAt[$key] <= $replyTs) continue;
        $firstAt[$key] = $replyTs;
        $sec = max(0, $replyTs - $lastIn);
        $uid = (int)$r['user_id'];
        $byUser[$uid] = $byUser[$uid] ?? ['sum' => 0, 'n' => 0, 'fast' => 0];
        $byUser[$uid]['sum'] += $sec;
        $byUser[$uid]['n']++;
        if ($sec <= 3600) { $byUser[$uid]['fast']++; $fast++; }
        $n++;
    }
    return ['byUser' => $byUser, 'samples' => $n, 'within1h' => $fast];
}

/** نسبة الردود خلال ساعة من الـ histogram (لو الـ buckets موجودة) */
function ia2_within_hour_from_histogram(array $hist): ?array
{
    $tot = 0; $fast = 0;
    foreach ($hist as $h) {
        $c = (int)($h['count'] ?? 0);
        $tot += $c;
        $up = $h['upperSeconds'] ?? null;
        if ($up !== null && (float)$up <= 3600) $fast += $c;
    }
    return $tot > 0 ? ['total' => $tot, 'fast' => $fast, 'pct' => $fast / $tot * 100] : null;
}

function ia2_stopwords(): array
{
    static $s = null;
    if ($s !== null) return $s;
    $ar = 'في من على الى إلى عن مع هو هي انا أنا انت إنت انتي احنا إحنا هم ده دي دا اللي الذي التي ان أن إن كان كانت يكون مش مو لا لأ ما لم لن و او أو ثم بس كده كدا ايه إيه ازاي إزاي فين امتى ليه عشان علشان لو بعد قبل كل ممكن عايز عاوز عايزة محتاج يا ياريت هل هذا هذه ذلك تلك هنا هناك بتاع بتاعت بتاعي عند عندي عندك لي ليا ليك له لها لكم لنا منه منها فيه فيها عليه عليها اي أي اية حاجة حد طيب تمام اه أه ايوه آه شكرا شكراً السلام عليكم وعليكم مساء صباح الخير النور اهلا أهلا مرحبا والله لسه برضه برده كمان كام عليكم جدا جداً اوي قوي يعني';
    $en = 'a an the and or but if of to in on at for from with by is are was were be been am i you he she it we they me my your our their this that these those there here what which who how why when where do does did not no yes so can could would should will just please hi hello hey thanks thank ok okay im its dont ive about as have has had get got want need any some all more very also than then too';
    $s = array_flip(array_merge(preg_split('/\s+/u', $ar), preg_split('/\s+/u', $en)));
    return $s;
}

/** تطبيع عربي بسيط: يشيل التشكيل والتطويل ويوحد الألف والياء والتاء المربوطة */
function ia2_norm(string $w): string
{
    $w = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $w);
    $w = strtr($w, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
    return mb_strtolower($w, 'UTF-8');
}

/** أكتر الكلمات وعبارات من كلمتين تكرارًا. يرجع [[word, count], ...] */
function ia2_top_words(array $texts, int $limit = 20): array
{
    $stop = [];
    foreach (ia2_stopwords() as $k => $_) $stop[ia2_norm($k)] = true;
    $words = []; $bi = [];
    foreach ($texts as $txt) {
        $txt = preg_replace('~https?://\S+|\S+@\S+|@\S+|[+]?[\p{N}][\p{N}\s().-]{6,}~u', ' ', mb_substr((string)$txt, 0, 2000)); // بلا روابط ولا إيميلات ولا أرقام هواتف
        $seen = [];
        $toks = preg_split('/[^\p{L}\p{N}\p{Mn}]+/u', $txt, -1, PREG_SPLIT_NO_EMPTY);
        $prev = null;
        foreach ($toks as $t) {
            $t = ia2_norm($t);
            if (preg_match('/^\p{N}+$/u', $t)) { $prev = null; continue; }
            // "ال" التعريف: نشيلها لو الكلمة طويلة كفاية
            $base = $t;
            foreach (['وال', 'بال', 'فال', 'لل', 'ال'] as $pre) {
                if (mb_strlen($t) > mb_strlen($pre) + 2 && mb_substr($t, 0, mb_strlen($pre)) === $pre) { $base = mb_substr($t, mb_strlen($pre)); break; }
            }
            if (mb_strlen($base) < 2 || isset($stop[$t]) || isset($stop[$base])) { $prev = null; continue; }
            if (!isset($seen[$base])) { $seen[$base] = 1; $words[$base] = ($words[$base] ?? 0) + 1; } // عدد الرسائل لا عدد التكرار داخل الرسالة
            if ($prev !== null) { $k = $prev . ' ' . $base; $bi[$k] = ($bi[$k] ?? 0) + 1; }
            $prev = $base;
        }
    }
    $all = array_filter($words, function ($c) { return $c >= 2; }); // كلمة من عميل واحد ليست نمطًا
    foreach ($bi as $k => $c) if ($c >= 2) $all[$k] = $c;
    arsort($all);
    $out = [];
    foreach (array_slice($all, 0, $limit, true) as $w => $c) $out[] = [(string)$w, (int)$c];
    return $out;
}

/** المحادثات اللي جت من إعلانات */
function ia2_ad_conversations(array $convs, int $fromTs, int $toTs): array
{
    $out = [];
    foreach ($convs as $c) {
        $ad = $c['adAttribution'] ?? null;
        $meta = $c['metadata'] ?? null;
        $isAd = is_array($ad) || (is_array($meta) && (isset($meta['meta_ad_id']) || isset($meta['ctwa_source_id']) || isset($meta['ctwa_clid']) || isset($meta['meta_ad_ref'])));
        if (!$isAd) continue;
        $t = ia2_ts($c['updatedTime'] ?? null);
        if ($t === null || $t < $fromTs || $t > $toTs) continue;
        $name = is_array($ad) ? ($ad['name'] ?? null) : null;
        if (!$name && is_array($meta)) $name = $meta['ctwa_headline'] ?? $meta['meta_ad_title'] ?? null;
        $out[] = ['conv' => $c, 'adName' => $name, 'campaign' => is_array($ad) ? ($ad['campaignName'] ?? null) : null];
    }
    return $out;
}

/** قسم «الفريق وخدمة العملاء». $m: team, sample, convs, timed, words, ads, err, plat */
function ia2_section(array $m, callable $none): void
{
    $rows = $m['team']['rows']; $sample = $m['sample']; $names = [];
    $maxC = 0; foreach ($rows as $r) { $maxC = max($maxC, (int)$r['convs']); $names[(int)$r['user_id']] = $r['name'] ?: t('عضو محذوف'); }
    ?>
      <section class="space-y-4" aria-labelledby="ia-team">
        <div>
          <h2 id="ia-team" class="text-lg font-bold text-ink-900"><?= e(t('الفريق وخدمة العملا')) ?></h2>
          <p class="text-xs text-ink-500 mt-0.5"><?= e(t('أرقام الأعضاء محسوبة من الردود اللي اتبعتت من البرنامج ده بس، مش من تطبيقات المنصات نفسها.')) ?><?= $m['plat'] !== '' ? ' ' . e(t('أعداد ردود الأعضاء تشمل كل المنصات، ولا تتأثر بفلتر المنصة.')) : '' ?></p>
        </div>
        <?php if ($m['err']): ?><?= an_notice($m['err']) ?><?php endif; ?>
        <div class="grid lg:grid-cols-2 gap-4">
          <div class="card p-5">
            <h3 class="font-bold text-ink-900 mb-3"><?= e(t('المحادثات اللي كل عضو رد عليها')) ?></h3>
            <?php if (!$rows): ?><?= $none(t('لسه محدش من الفريق رد من هنا في الفترة دي'), t('أول ما حد يرد على عميل من صفحة الرسائل هيظهر هنا.'), 'users') ?>
            <?php else: ?>
              <ul class="space-y-3">
                <?php foreach ($rows as $r): $name = $r['name'] ?: t('عضو محذوف'); ?>
                  <li class="flex items-center gap-3">
                    <?= avatar(null, $name, 'w-8 h-8 text-sm') ?>
                    <div class="flex-1 min-w-0">
                      <div class="flex justify-between gap-2 text-sm mb-1"><span class="text-ink-800 truncate" dir="auto"><?= e($name) ?></span><span class="text-xs text-ink-500 shrink-0"><?= e(t('%s محادثة · %s رد', (int)$r['convs'], (int)$r['replies'])) ?></span></div>
                      <?= an_hbar((float)$r['convs'], $maxC) ?>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>

          <div class="card p-5">
            <h3 class="font-bold text-ink-900 mb-1"><?= e(t('متوسط وقت أول رد لكل عضو')) ?></h3>
            <?php if (!$sample['samples']): ?><?= $none(t('مفيش عينة كفاية لسه'), t('محتاجين ردود من البرنامج على رسايل عملا في الفترة دي عشان نحسب الوقت.'), 'clock') ?>
            <?php else: ?>
              <p class="text-xs text-ink-500 mb-3"><?= e(t('عيّنة من أحدث %s محادثات رد عليها الفريق: الوقت من رسالة العميل حتى أول رد. %s من %s رد خلال ساعة.', $m['timed'], $sample['within1h'], $sample['samples'])) ?></p>
              <ul class="divide-y divide-ink-100">
                <?php foreach ($sample['byUser'] as $uid => $s): $name = $names[$uid] ?? t('عضو محذوف'); ?>
                  <li class="flex items-center gap-3 py-2">
                    <?= avatar(null, $name, 'w-8 h-8 text-sm') ?>
                    <span class="flex-1 text-sm text-ink-800 truncate" dir="auto"><?= e($name) ?></span>
                    <span class="text-sm font-bold text-ink-900"><?= e(an_duration($s['sum'] / max(1, $s['n']))) ?></span>
                    <span class="text-xs text-ink-500 w-20 text-end"><?= e(t('%s رد', $s['n'])) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>

          <div class="card p-5">
            <h3 class="font-bold text-ink-900 mb-1"><?= e(t('أكتر كلمات بيكتبها العملا')) ?></h3>
            <?php if (!$m['words']): ?><?= $none(t('مفيش كلام كفاية نحلله'), t('تظهر الكلمات التي تكررت في رسالتين على الأقل.')) ?>
            <?php else: ?>
              <p class="text-xs text-ink-500 mb-3"><?= e(t('من الرسائل الواردة في عيّنة %s محادثات. الرقم هو عدد الرسائل التي وردت فيها الكلمة.', $m['convs'])) ?></p>
              <ol class="grid sm:grid-cols-2 gap-x-4 gap-y-1">
                <?php foreach ($m['words'] as $i => $w): ?>
                  <li class="flex justify-between gap-2 text-sm border-b border-ink-100 py-1"><span class="text-ink-800 truncate" dir="auto"><span class="text-ink-500 me-1"><?= $i + 1 ?>.</span><?= e($w[0]) ?></span><span class="badge shrink-0"><?= (int)$w[1] ?></span></li>
                <?php endforeach; ?>
              </ol>
            <?php endif; ?>
          </div>

          <div class="card p-5">
            <div class="flex items-center justify-between gap-2 mb-1">
              <h3 class="font-bold text-ink-900"><?= e(t('محادثات جت من إعلانات')) ?></h3>
              <span class="badge"><?= e(t('%s محادثة', count($m['ads']))) ?></span>
            </div>
            <p class="text-xs text-ink-500 mb-3"><?= e(t('من آخر 100 محادثة، اللي العميل بدأها بالضغط على إعلان أو لينك.')) ?></p>
            <?php if (!$m['ads']): ?><?= $none(t('مفيش محادثات من إعلانات في الفترة دي'), t('لما عميل يبعتلك من إعلان على فيسبوك أو إنستجرام أو واتساب هيظهر هنا مع اسم الإعلان.'), 'megaphone') ?>
            <?php else: ?>
              <ul class="divide-y divide-ink-100">
                <?php foreach (array_slice($m['ads'], 0, 30) as $a): $c = $a['conv']; $nm = ($c['participantName'] ?? '') ?: (($c['whatsappUsername'] ?? '') ?: t('عميل')); ?>
                  <li class="flex items-center gap-3 py-2">
                    <?= avatar_with_platform($c['participantPicture'] ?? null, $nm, (string)($c['platform'] ?? ''), 'w-9 h-9') ?>
                    <div class="flex-1 min-w-0">
                      <a class="link text-sm font-semibold truncate block" dir="auto" href="<?= e(url('inbox', ['c' => $c['id'], 'a' => $c['accountId'] ?? ''])) ?>"><?= e($nm) ?></a>
                      <p class="text-xs text-ink-500 truncate" dir="auto"><?= e($a['adName'] ? t('الإعلان: %s', $a['adName']) : t('إعلان من غير اسم')) ?><?= $a['campaign'] ? ' · ' . e($a['campaign']) : '' ?></p>
                    </div>
                    <span class="text-xs text-ink-500 shrink-0"><?= e(fmt_date($c['updatedTime'] ?? '', 'd/m h:i A')) ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
              <?php if (count($m['ads']) > 30): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('يظهر أحدث %s منها.', 30)) ?></p><?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      </section>
    <?php
}
