<?php
/**
 * حملات الرسائل: رسالة لمجموعة محادثات، بتتبعت من طابور على دفعات صغيرة (سرعة محددة في الدقيقة)
 * عشان الخدمة ماتقفش والحساب مايتحظرش. بتشتغل من الصفحة وهي مفتوحة، ومن cron.
 */

function camp_get(int $wid, int $id): ?array
{
    $st = db()->prepare("SELECT * FROM msg_campaigns WHERE id = ? AND workspace_id = ?");
    $st->execute([$id, $wid]);
    return $st->fetch() ?: null;
}

function camp_list(int $wid, int $limit = 10, ?array $accs = null): array
{
    $w = ''; $a = [$wid]; // العضو المقيّد: حملاته، وما كل مستلميه من حساباته
    if ($accs !== null) { $w = ' AND (user_id = ? OR NOT EXISTS (SELECT 1 FROM msg_campaign_items i WHERE i.campaign_id = msg_campaigns.id AND i.account_id NOT IN (' . implode(',', array_fill(0, max(1, count($accs)), '?')) . ')))'; $a = array_merge($a, [(int)(current_user()['id'] ?? 0)], $accs ?: ['']); }
    $st = db()->prepare("SELECT *, (SELECT COUNT(*) FROM msg_campaign_items u WHERE u.campaign_id = msg_campaigns.id AND u.status = 'unsure') AS unsure FROM msg_campaigns WHERE workspace_id = ?$w ORDER BY id DESC LIMIT " . (int)$limit);
    $st->execute($a);
    return $st->fetchAll();
}

/**
 * بينشئ حملة. $items = [[conv_id, account_id, name, platform, last_text], ...]
 */
function camp_create(int $wid, string $name, string $message, array $items, bool $personalize, int $perMinute, bool $only24 = false): int
{
    $pdo = db(); $pdo->beginTransaction(); // إما الحملة بكل مستلميها أو لا شيء
    try {
    $pdo->prepare("INSERT INTO msg_campaigns (workspace_id, user_id, name, message, personalize, per_minute, total, only24, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())")
        ->execute([$wid, (int)(current_user()['id'] ?? 0) ?: null, mb_substr($name, 0, 160), $message, $personalize ? 1 : 0, max(1, min(60, $perMinute)), count($items), $only24 ? 1 : 0]);
    $id = (int)$pdo->lastInsertId();
    $st = $pdo->prepare("INSERT INTO msg_campaign_items (campaign_id, conv_id, account_id, name, platform, last_text) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($items as $it) $st->execute([$id, mb_substr($it[0], 0, 120), mb_substr($it[1], 0, 120), mb_substr($it[2] ?? '', 0, 190), mb_substr($it[3] ?? '', 0, 30), mb_substr($it[4] ?? '', 0, 400)]);
    $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    log_activity('campaign.create', $name . ' (' . count($items) . ')');
    return $id;
}

/** صاحب محادثة واتساب طلب إيقاف الرسائل؟ */
function camp_opted_out(array $conv, ?array $outs = null): bool
{
    $outs = $outs ?? wa_optouts(); if (!$outs) return false;
    foreach (array_merge([$conv['participantId'] ?? '', $conv['participantPhone'] ?? ''], array_column((array)($conv['participants'] ?? []), 'id')) as $p) if (is_scalar($p) && wa_opted_out((string)$p, $outs)) return true;
    return false;
}

/** آخر رسالة من العميل نفسه (لا ردودنا) خلال 24 ساعة؟ */
function camp_in_window($z, array $it): bool
{
    $last = 0;
    foreach ((array)($z->messages((string)$it['conv_id'], (string)$it['account_id'])['messages'] ?? []) as $m) if (($m['direction'] ?? '') === 'incoming') $last = max($last, strtotime((string)($m['createdAt'] ?? '')) ?: 0);
    return $last > time() - 86400;
}

/** الرسالة لكل عميل: {name} بالاسم، ولو التخصيص شغال الذكاء الاصطناعي بيكتبها من رسالته الأخيرة */
function camp_render(array $camp, array $item): string
{
    $msg = trim(name_fill((string)$camp['message'], (string)$item['name']));
    if (!$camp['personalize'] || !ai_connection()) return $msg;
    $r = ai_chat([
        ['role' => 'system', 'content' => 'Rewrite this campaign message for ONE customer so it feels personal: use their first name if given, and lightly connect to their last message if relevant. Keep the offer, facts, links and length the same. Same language/dialect as the message. Return ONLY the message.'],
        ['role' => 'user', 'content' => "Message:\n" . $msg . "\n\nCustomer name: " . $item['name'] . "\nTheir last message: " . $item['last_text']],
    ], 400, 'compose');
    return utrim($r['text'], " \n\"'«»") ?: $msg;
}

/**
 * بيبعت دفعة من الطابور حسب السرعة المسموحة. بيرجع عدد اللي اتبعت.
 * السرعة: per_minute رسالة في الدقيقة لكل حملة، ومش أكتر من $max في الطلب الواحد.
 */
function camp_tick(int $wid, int $max = 5): int
{
    $pdo = db();
    $done = 0;
    foreach ($pdo->query("SELECT * FROM msg_campaigns WHERE workspace_id = " . (int)$wid . " AND status = 'running' ORDER BY id")->fetchAll() as $camp) {
        // السرعة: كام رسالة اتبعتت آخر دقيقة
        $st = $pdo->prepare("SELECT COUNT(*) FROM msg_campaign_items WHERE campaign_id = ? AND sent_at >= ?");
        $st->execute([$camp['id'], gmdate('Y-m-d H:i:s', time() - 60)]);
        $room = min($max - $done, (int)$camp['per_minute'] - (int)$st->fetchColumn());
        if ($room <= 0) continue;
        // بنحجز العناصر عشان لو اتشغّل مرتين في نفس الوقت مايتبعتش لنفس العميل مرتين
        // رسائل حُجزت وانقطع التشغيل قبل نتيجتها منذ أكثر من 10 دقائق: ربما خرجت، فلا تعود إلى الطابور إلا بقرار المستخدم
        $pdo->prepare("UPDATE msg_campaign_items SET status = 'unsure', error = 'interrupted' WHERE campaign_id = ? AND status = 'sending' AND (sent_at IS NULL OR sent_at < ?)")->execute([$camp['id'], gmdate('Y-m-d H:i:s', time() - 600)]);
        $ids = $pdo->query("SELECT id FROM msg_campaign_items WHERE campaign_id = " . (int)$camp['id'] . " AND status = 'queued' ORDER BY id LIMIT " . (int)$room)->fetchAll(PDO::FETCH_COLUMN);
        if (!$ids) {
            $st2 = $pdo->prepare("SELECT COUNT(*) FROM msg_campaign_items WHERE campaign_id = ? AND status IN ('queued','sending')"); $st2->execute([$camp['id']]);
            if (!(int)$st2->fetchColumn()) $pdo->prepare("UPDATE msg_campaigns SET status = 'done', finished_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$camp['id']]);
            continue;
        }
        $z = zernio_or_null(); $claim = $pdo->prepare("UPDATE msg_campaign_items SET status = 'sending', sent_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'queued'");
        $stc = $pdo->prepare('SELECT status FROM msg_campaigns WHERE id = ?');
        foreach ($ids as $iid) {
            $stc->execute([$camp['id']]); if ($stc->fetchColumn() !== 'running') break; // إيقاف أو إلغاء أثناء الدفعة يتنفذ فورًا
            // حجز ذرّي لكل رسالة: لو تشغيل تاني سبقنا عليها، نسيبها له (مافيش إرسال مرتين)
            $claim->execute([(int)$iid]); if ($claim->rowCount() !== 1) continue;
            $sti = $pdo->prepare('SELECT * FROM msg_campaign_items WHERE id = ?'); $sti->execute([(int)$iid]); $it = $sti->fetch(); if (!$it) continue;
            $sentOk = false; $sure = true;
            try {
                // الشرط يُفحص لحظة الإرسال: النافذة قد تنتهي والرسالة في الطابور
                if ($z && !empty($camp['only24']) && !camp_in_window($z, $it)) {
                    $pdo->prepare("UPDATE msg_campaign_items SET status = 'skipped', sent_at = UTC_TIMESTAMP(), error = '24h' WHERE id = ?")->execute([$it['id']]);
                    $pdo->prepare("UPDATE msg_campaigns SET skipped = skipped + 1, last_tick = UTC_TIMESTAMP() WHERE id = ?")->execute([$camp['id']]);
                    continue;
                }
                // وقد يلغي الاشتراك بعد إنشاء الحملة
                if ($z && in_array((string)$it['platform'], ['whatsapp', ''], true) && ($outs = wa_optouts()) && camp_opted_out(ip_conversation($z, (string)$it['conv_id'], (string)$it['account_id']), $outs)) {
                    $pdo->prepare("UPDATE msg_campaign_items SET status = 'skipped', sent_at = UTC_TIMESTAMP(), error = 'optout' WHERE id = ?")->execute([$it['id']]);
                    $pdo->prepare("UPDATE msg_campaigns SET skipped = skipped + 1, last_tick = UTC_TIMESTAMP() WHERE id = ?")->execute([$camp['id']]);
                    continue;
                }
                if ($z && strncmp((string)$it['error'], 'retry:', 6) === 0 && camp_was_sent($z, $camp, $it)) { // المحاولة السابقة وصلت فعلًا
                    $pdo->prepare("UPDATE msg_campaign_items SET status = 'sent', sent_at = UTC_TIMESTAMP(), error = '' WHERE id = ?")->execute([$it['id']]);
                    $pdo->prepare("UPDATE msg_campaigns SET sent = sent + 1, last_tick = UTC_TIMESTAMP() WHERE id = ?")->execute([$camp['id']]);
                    continue;
                }
                $text = camp_render($camp, $it);
                if (getenv('CAMPAIGN_DRY_RUN')) { usleep(50000); }
                elseif (!$z) throw new Exception('Zernio');
                else { $sure = mo_try('camp:' . $it['id'], function () use ($z, $it, $text) { $z->sendMessage($it['conv_id'], $it['account_id'], $text); }); if (function_exists('ai_sent_mark')) ai_sent_mark((int)$camp['workspace_id'], $text, 'c:' . $it['conv_id']); } // رسالة الحملة ليست رد موظف، فلا توقف الردود التلقائية
                if (!$sure) { // انقطاع لا رفض: ربما وصلت، فلا تُعدّ فاشلة ولا تُعاد وحدها
                    $pdo->prepare("UPDATE msg_campaign_items SET status = 'unsure', sent_at = UTC_TIMESTAMP(), error = 'no_reply' WHERE id = ?")->execute([$it['id']]);
                    $pdo->prepare("UPDATE msg_campaigns SET last_tick = UTC_TIMESTAMP() WHERE id = ?")->execute([$camp['id']]);
                    if (camp_stop_if_failing($camp)) break;
                    continue;
                }
                $sentOk = true;
                if (function_exists('ai_sent_mark')) { try { ai_sent_mark((int)$camp['workspace_id'], $text); } catch (Throwable $e) {} }
                $pdo->prepare("UPDATE msg_campaign_items SET status = 'sent', sent_at = UTC_TIMESTAMP(), error = '' WHERE id = ?")->execute([$it['id']]);
                $pdo->prepare("UPDATE msg_campaigns SET sent = sent + 1, last_tick = UTC_TIMESTAMP() WHERE id = ?")->execute([$camp['id']]);
                $done++;
            } catch (Throwable $e) {
                if ($sentOk) { try { $pdo->prepare("UPDATE msg_campaign_items SET status = 'sent', sent_at = UTC_TIMESTAMP(), error = '' WHERE id = ?")->execute([$it['id']]); } catch (Throwable $e2) {} continue; } // الرسالة وصلت فعلًا
                $pdo->prepare("UPDATE msg_campaign_items SET status = 'failed', sent_at = UTC_TIMESTAMP(), error = ? WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 250), $it['id']]);
                $pdo->prepare("UPDATE msg_campaigns SET failed = failed + 1, last_tick = UTC_TIMESTAMP() WHERE id = ?")->execute([$camp['id']]);
                if (camp_stop_if_failing($camp)) break;
            }
        }
        if ($done >= $max) break;
    }
    return $done;
}

/** خمس رسائل متتالية بلا نجاح: غالبًا مشكلة في الحساب أو الخدمة، فتتوقف الحملة. ما قبل الاستئناف لا يُحسب */
function camp_stop_if_failing(array $camp): bool
{
    $st = db()->prepare("SELECT status FROM msg_campaign_items WHERE campaign_id = ? AND status IN ('sent','failed','unsure') AND sent_at > ? ORDER BY sent_at DESC, id DESC LIMIT 5");
    $st->execute([$camp['id'], (string)($camp['resumed_at'] ?? '') ?: '1970-01-01 00:00:00']);
    $last = $st->fetchAll(PDO::FETCH_COLUMN); if (count($last) < 5 || in_array('sent', $last, true)) return false;
    $e = db()->prepare("SELECT error FROM msg_campaign_items WHERE campaign_id = ? AND status IN ('failed','unsure') ORDER BY sent_at DESC, id DESC LIMIT 1"); $e->execute([$camp['id']]);
    $why = mb_substr((string)$e->fetchColumn(), 0, 250) ?: 'no_reply';
    $up = db()->prepare("UPDATE msg_campaigns SET status = 'paused', pause_why = ? WHERE id = ? AND status = 'running'"); $up->execute([$why, $camp['id']]);
    // المنشئ لا ينتظر أمام الشاشة: يصله إشعار بالسبب
    if ($up->rowCount() && (int)$camp['user_id'] && function_exists('notif_add')) {
        try { notif_add((int)$camp['workspace_id'], (int)$camp['user_id'], null, 'handoff', ['توقفت حملة الرسائل «%s» بعد 5 محاولات متتالية بلا نجاح. افتح «الحملات» لمعرفة السبب.', (string)$camp['name']]); } catch (Throwable $x) { error_log('camp notif: ' . $x->getMessage()); }
    }
    return true;
}

/** سبب مفهوم لعنصر لم يُرسل أو لحملة توقفت */
function camp_reason(string $err): string
{
    if ($err === '24h') return t('مرّ أكثر من 24 ساعة على آخر رسالة من العميل.');
    if ($err === 'optout') return t('ألغى الاشتراك في الرسائل التسويقية.');
    if ($err === '' || $err === 'no_reply' || $err === 'interrupted' || strncmp($err, 'retry:', 6) === 0) return t('انقطع الاتصال قبل وصول التأكيد، وربما وصلت الرسالة.');
    if ($err === 'Zernio') return t('حسابات التواصل غير مربوطة.');
    return $err;
}

/** فشل من المنصة رفضًا صريحًا: إعادته لا تكرر رسالة. أما القديم المسجّل بخطأ خادم أو مهلة فربما وصل */
const CAMP_REFUSED = "status = 'failed' AND error NOT REGEXP '\\\\((5[0-9][0-9]|408|0)\\\\)|timed out|timeout'";

/** من لم تصله الرسالة ولماذا: الفاشلة والمستبعدة وغير المؤكدة */
function camp_missed(int $id, int $limit = 200): array
{
    $st = db()->prepare("SELECT conv_id, account_id, name, platform, status, error, (" . CAMP_REFUSED . ") AS again FROM msg_campaign_items WHERE campaign_id = ? AND status IN ('failed','skipped','unsure') ORDER BY FIELD(status, 'failed', 'unsure', 'skipped'), id LIMIT " . (int)$limit);
    $st->execute([$id]); $o = [];
    foreach ($st->fetchAll() as $r) if (acc_ok((string)$r['account_id'])) $o[] = ['name' => (string)$r['name'], 'plat' => platform_label((string)$r['platform']), 'st' => (string)$r['status'], 'why' => camp_reason((string)$r['error']), 'again' => (int)$r['again'], 'url' => url('inbox', ['c' => $r['conv_id'], 'a' => $r['account_id']])];
    return $o;
}

/** محادثات تنتظر رسالة من حملة لم تنتهِ */
function camp_busy_convs(int $wid): array
{
    $st = db()->prepare("SELECT DISTINCT i.conv_id FROM msg_campaigns c JOIN msg_campaign_items i ON i.campaign_id = c.id AND i.status IN ('queued','sending') WHERE c.workspace_id = ? AND c.status IN ('running','paused')");
    $st->execute([$wid]);
    return array_fill_keys(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)), 1);
}
/** هل خرجت رسالة هذا العميل في المحاولة غير المؤكدة؟ المخصّصة بالذكاء الاصطناعي لا يُعرف نصها، فأي رسالة صادرة منذ المحاولة تُعدّ هي */
function camp_was_sent(Zernio $z, array $camp, array $it): bool
{
    $at = (strtotime(substr((string)$it['error'], 6) . ' UTC') ?: 0) - 120;
    if (empty($camp['personalize'])) return mo_msg_twin($z, (string)$it['conv_id'], (string)$it['account_id'], camp_render($camp, $it), $at);
    foreach ((array)($z->messages((string)$it['conv_id'], (string)$it['account_id'])['messages'] ?? []) as $m) if (($m['direction'] ?? '') === 'outgoing' && (strtotime((string)($m['createdAt'] ?? '')) ?: 0) >= $at) return true;
    return false;
}

/** شكل الحملة للواجهة */
function camp_public(array $c): array
{
    $left = max(0, (int)$c['total'] - (int)$c['sent'] - (int)$c['failed'] - (int)$c['skipped'] - (int)($c['unsure'] ?? 0));
    return ['id' => (int)$c['id'], 'name' => $c['name'], 'status' => $c['status'], 'total' => (int)$c['total'], 'sent' => (int)$c['sent'], 'failed' => (int)$c['failed'], 'skipped' => (int)$c['skipped'], 'unsure' => (int)($c['unsure'] ?? 0), 'why' => $c['status'] === 'paused' && (string)($c['pause_why'] ?? '') !== '' ? camp_reason((string)$c['pause_why']) : '',
        'left' => $left, 'per_minute' => (int)$c['per_minute'], 'eta_min' => $c['status'] === 'running' && $c['per_minute'] ? (int)ceil($left / (int)$c['per_minute']) : null,
        'created' => fmt_date($c['created_at'], 'd/m h:i A'), 'personalize' => (bool)$c['personalize']];
}
