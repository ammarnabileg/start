<?php
/**
 * حجز المواعيد (صفحة عامة): index.php?p=crm_book&w=ID&t=TOKEN
 * الزائر يختار موعدًا فاضيًا، فيُسجَّل عميلًا ومعه اجتماع ومتابعة في موعده.
 * الحماية: رمز الشركة، خانة فخ، توقيع زمني، حد لكل عنوان ولكل وسيلة تواصل، وقفل يمنع حجزين متداخلين.
 */
$wid = is_scalar($_GET['w'] ?? 0) ? (int)($_GET['w'] ?? 0) : 0;
if (!isset($_COOKIE['lang']) && $wid) { $wl = (string)setting('ws_lang_' . $wid, ''); if ($wl !== '') $_COOKIE['lang'] = $wl === 'en' ? 'en' : 'ar'; } // لغة الشركة ما لم يختر الزائر لغة
if (ws_closed($wid)) pub_notice(410, t('هذه الصفحة لم تعد متاحة.'));
$tok = pub_str($_GET, 't', 80);
$real = $wid ? (string)setting('crm_form_token_' . $wid, '') : '';
if ($real === '' || $tok === '' || !hash_equals($real, $tok)) pub_notice(404, t('الرابط غير صحيح'), t('اطلب رابط الحجز من الشركة مرة أخرى.'));
if (setting('crm_book_on_' . $wid, '0') !== '1') pub_notice(403, t('الحجز غير متاح حاليًا'), t('تواصل مع الشركة مباشرة، أو عُد لاحقًا.'));
ai_as_workspace($wid, function () use ($wid, $tok) {
    $cfg = crm_book_cfg(); $len = max(15, min(240, (int)$cfg['len']));
    $tzn = site_timezone(); $tz = new DateTimeZone($tzn);
    $self = base_url() . '/index.php?' . http_build_query(['p' => 'crm_book', 'w' => $wid, 't' => $tok]);
    $camp = substr((string)preg_replace('/[^A-Za-z0-9]/', '', pub_str($_GET, 'utm_campaign', 60)), 0, 16);
    $sig = function (int $id) use ($wid) { return substr(hash_hmac('sha256', 'bk:' . $wid . ':' . $id, crm_link_key($wid)), 0, 20); };
    $in = ['slot' => '', 'name' => '', 'phone' => '', 'email' => '', 'note' => '']; $err = ''; $bad = ''; $done = null; $curD0 = '';
    // بعد الحجز نحوّل إلى صفحة تأكيد موقّعة: تحديث الصفحة لا يعيد الإرسال
    if (($dn = pub_str($_GET, 'done', 40)) !== '' && preg_match('/^(\d{1,10})\.([0-9a-f]{20})$/', $dn, $m) && hash_equals($sig((int)$m[1]), $m[2])) {
        $st = db()->prepare('SELECT start_at, COALESCE(len, 0) len FROM crm_bookings WHERE id = ? AND workspace_id = ?'); $st->execute([(int)$m[1], $wid]);
        if ($b = $st->fetch()) $done = (new DateTime((string)$b['start_at'], new DateTimeZone(date_default_timezone_get())))->setTimezone($tz); if ($b && (int)$b['len']) $len = (int)$b['len'];
    }
    if (!$done && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $sid = pub_sid(pub_str($_POST, '_sid', 24));
        foreach (['slot' => 16, 'name' => 120, 'phone' => 40, 'email' => 255, 'note' => 1000] as $k => $mx) $in[$k] = pub_str($_POST, $k, $mx);
        $in['name'] = trim((string)preg_replace('/\s+/u', ' ', $in['name'])); $in['email'] = mb_strtolower($in['email']);
        $ph = $in['phone'] !== '' ? crm_norm_phone($in['phone']) : ''; $okMail = $in['email'] !== '' && filter_var($in['email'], FILTER_VALIDATE_EMAIL);
        // الطلب نفسه حُجز من قبل (انقطع الاتصال أو نقرتان): نعرض التأكيد نفسه لا «الموعد محجوز»
        $again = function () use ($wid, $sid, $in, $tz, $self, $sig) { if (!pub_sid_done($wid, $sid) || $in['slot'] === '') return; try { $at = (new DateTime($in['slot'], $tz))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'); } catch (Throwable $e) { return; }
            $q = db()->prepare('SELECT id FROM crm_bookings WHERE workspace_id = ? AND start_at = ? ORDER BY id DESC LIMIT 1'); $q->execute([$wid, $at]); if ($id = (int)$q->fetchColumn()) { header('Cache-Control: no-store'); header('Location: ' . $self . '&done=' . $id . '.' . $sig($id), true, 303); exit; } };
        if (!pub_lock($wid)) $err = t('الخدمة مشغولة الآن. انتظر لحظات وأرسل مرة أخرى، وإجاباتك باقية.'); $again();
        $ts = pub_ts_bad($wid, pub_str($_POST, '_ts', 40));
        if ($err !== '') { /* لا شيء: الرسالة جاهزة */ }
        elseif ($in['name'] === '') [$err, $bad] = [t('اكتب اسمك.'), 'name'];
        elseif (preg_match('~https?://|www\.|[<>]~iu', $in['name'])) [$err, $bad] = [t('اكتب اسمك فقط، بلا روابط.'), 'name'];
        elseif ($in['phone'] === '' && $in['email'] === '') [$err, $bad] = [t('اكتب رقم جوالك أو بريدك لنتواصل معك.'), 'phone'];
        elseif ($in['phone'] !== '' && $ph === '') [$err, $bad] = [t('رقم الجوال غير صحيح. اكتبه مع رمز الدولة، مثل: +9665xxxxxxxx'), 'phone'];
        elseif ($in['email'] !== '' && !$okMail) [$err, $bad] = [t('البريد الإلكتروني غير صحيح.'), 'email'];
        elseif (preg_match_all('~https?://~i', $in['note']) > 2) [$err, $bad] = [t('الملاحظة تحتوي روابط كثيرة. احذف بعضها.'), 'note'];
        elseif ($in['slot'] === '') [$err, $bad] = [t('اختر موعدًا من القائمة.'), 'slot'];
        elseif ($ts === 'old') $err = t('بقيت الصفحة مفتوحة مدة طويلة. راجع بياناتك واضغط «احجز» مرة أخرى.');
        elseif ($ts === 'fast') $err = t('أُرسل الطلب بسرعة كبيرة. انتظر ثانيتين واضغط «احجز» مرة أخرى.');
        elseif (pub_upcoming($wid, $ph, $okMail ? $in['email'] : '') >= 2) $err = t('تعذّر حجز موعد آخر بهذه البيانات. تواصل معنا مباشرة.');
        elseif (pub_rate($wid, [$ph, $okMail ? $in['email'] : ''])) $err = t('وصلتنا طلبات كثيرة من جهتك. حاول مرة أخرى بعد ساعة.');
        elseif (pub_str($_POST, 'website_url', 200) !== '') { frm_spam_add($wid, '', ['name' => $in['name'], 'phone' => $in['phone'], 'email' => $in['email'], 'note' => $in['note'], 'slot' => $in['slot']]); pub_notice(200, t('شكرًا لك'), t('وصلنا طلبك.')); } // روبوت أو إضافة متصفح: لا نخبره أنه كُشف، ولا نحجز
        else {
            try {
                $bid = pub_reserve($wid, $cfg, $in['slot'], function (int $bid, string $start) use ($wid, $in, $ph, $tz, $len, $camp, $sid) {
                    pub_sid_put($wid, $sid); $l = crm_lead_upsert(['public' => 1, 'source' => 'form', 'name' => $in['name'], 'phone' => $ph, 'email' => $in['email'], 'owner_id' => null]);
                    if (empty($l['id'])) throw new RuntimeException('no lead');
                    if ($camp !== '') db()->prepare('UPDATE crm_leads SET link_code = COALESCE(link_code, ?) WHERE id = ? AND workspace_id = ?')->execute([$camp, (int)$l['id'], $wid]);
                    with_lang((string)setting('ws_lang_' . $wid, '') ?: lang(), function () use ($wid, $bid, $l, $start, $in, $ph, $tz, $len) {
                        pub_book_lead($wid, $bid, $l, $start, new DateTime($in['slot'], $tz), $len, $in['note']);
                        if (($dn = pub_diff_note($l, $in['name'], $ph, $in['email'])) !== '') crm_act_add((int)$l['id'], 'note', $dn);
                    });
                });
                if ($bid) { header('Cache-Control: no-store'); header('Location: ' . $self . '&done=' . $bid . '.' . $sig($bid), true, 303); exit; }
                [$err, $bad] = [t('حُجز هذا الموعد قبل لحظات. اختر موعدًا آخر.'), 'slot']; $curD0 = substr($in['slot'], 0, 10); $in['slot'] = '';
            } catch (Throwable $e) { error_log('crm_book: ' . $e->getMessage()); $err = t('تعذّر الحجز الآن. حاول مرة أخرى.'); }
        }
        http_response_code(422);
    }
    $slots = $done ? [] : crm_book_slots($cfg);
    $color = preg_match('/^#[0-9a-f]{6}$/i', (string)$cfg['color']) ? $cfg['color'] : '#078248';
    $title = trim((string)$cfg['title']) ?: t('احجز موعدًا'); $rtl = is_rtl();
    $curDay = $in['slot'] !== '' && isset($slots[substr($in['slot'], 0, 10)]) ? substr($in['slot'], 0, 10) : (isset($slots[$curD0]) ? $curD0 : (string)(array_key_first($slots) ?? ''));
    $st = db()->prepare('SELECT name FROM workspaces WHERE id = ?'); $st->execute([$wid]); $co = (string)$st->fetchColumn();
    $inv = function (string $k) use ($bad) { return $bad === $k ? ' aria-invalid="true" aria-describedby="err"' : ''; };
    $past = $done && $done->getTimestamp() < time(); $ics = $gcal = $wa = '';
    if ($done && !$past) { $u0 = gmdate('Ymd\THis\Z', $done->getTimestamp()); $u1 = gmdate('Ymd\THis\Z', $done->getTimestamp() + $len * 60); $ttl = $title . ($co !== '' ? ' - ' . $co : ''); $ie = function (string $s) { return str_replace(['\\', ';', ',', "\r", "\n"], ['\\\\', '\\;', '\\,', '', '\\n'], $s); };
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//booking//EN\r\nBEGIN:VEVENT\r\nUID:" . substr(sha1($dn), 0, 20) . "@booking\r\nDTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\nDTSTART:$u0\r\nDTEND:$u1\r\nSUMMARY:" . $ie($ttl) . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $gcal = 'https://calendar.google.com/calendar/render?' . http_build_query(['action' => 'TEMPLATE', 'text' => $ttl, 'dates' => $u0 . '/' . $u1]); $wa = preg_replace('/\D+/', '', (string)crm_track_cfg($wid)['wa']); }
    pub_headers();
    ?><!doctype html>
<html lang="<?= $rtl ? 'ar' : 'en' ?>" dir="<?= $rtl ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta name="theme-color" content="<?= e($color) ?>"><title><?= e($title . ($co !== '' ? ' · ' . $co : '')) ?></title>
<style><?= pub_font() ?>:root{color-scheme:light dark;--c:<?= e($color) ?>;--ci:<?= pub_ink($color) ?>;--bg:#F6F8F6;--sf:#fff;--ink:#081510;--mut:#5C6862;--ln:#CCD7D0;--er:#b91c1c}*{box-sizing:border-box}body{margin:0;font-family:"Pub",system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:var(--bg);color:var(--ink);line-height:1.6}
main{max-width:600px;margin:0 auto;padding:20px 16px 48px}.co{display:flex;align-items:center;gap:12px;font-size:17px;margin:0 0 22px;font-weight:700}<?= pub_logo_css() ?>h1{font-size:clamp(26px,5vw,36px);line-height:1.35;margin:0 0 6px}.sub{color:var(--mut);font-size:15px;margin:0 0 22px}
@media (min-width:980px){main:has(#bf){max-width:1080px;padding-top:32px}#bf{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);gap:20px;align-items:start}#bf>.card{padding:24px;margin:0}#bf .days{display:grid;grid-template-columns:repeat(auto-fill,minmax(84px,1fr));overflow:visible}#bf>.card:nth-child(2){position:sticky;top:24px}}
.card{background:var(--sf);border:1px solid var(--ln);border-radius:18px;padding:20px;margin-bottom:14px}fieldset{border:0;padding:0;margin:0;min-width:0}legend,.lb{display:block;font-weight:600;font-size:14px;padding:0;margin:0 0 6px}.f{margin-bottom:14px}.hint{color:var(--mut);font-size:13px;margin:0 0 12px}
.days{display:flex;gap:8px;overflow-x:auto;padding:3px 3px 10px;scrollbar-width:thin}.day{flex:0 0 auto;min-width:72px;border:1px solid var(--ln);background:var(--sf);color:var(--ink);border-radius:12px;padding:8px 10px;text-align:center;cursor:pointer;font:inherit;font-size:13px}.day b{display:block;font-size:18px;line-height:1.3}.day[aria-pressed=true]{border-color:var(--c);box-shadow:inset 0 0 0 1px var(--c)}
.slots[hidden]{display:none}.slots{display:grid;grid-template-columns:repeat(auto-fill,minmax(98px,1fr));gap:8px;margin-top:10px}.slots label{position:relative;display:grid;place-items:center;min-height:44px;border:1px solid var(--ln);border-radius:10px;cursor:pointer;font-size:14px;font-weight:600}.slots input{position:absolute;inset:0;opacity:0;margin:0;cursor:pointer}.slots label:has(input:checked){background:var(--c);border-color:var(--c);color:var(--ci)}
:is(.slots label:has(input:focus-visible),.day:focus-visible,button:focus-visible){outline:3px solid var(--c);outline-offset:2px}
input.t,textarea{width:100%;border:1px solid var(--ln);border-radius:10px;padding:11px 12px;font:inherit;font-size:16px;background:var(--sf);color:var(--ink)}input.t:focus,textarea:focus{outline:2px solid var(--c);outline-offset:0;border-color:transparent}[aria-invalid=true]{border-color:var(--er)!important}.two{display:grid;gap:0 12px}@media (min-width:520px){.two{grid-template-columns:1fr 1fr}}
.go{width:100%;border:0;border-radius:12px;min-height:48px;padding:12px;font:inherit;font-weight:700;color:var(--ci);background:var(--c);cursor:pointer}.go:disabled{opacity:.6;cursor:wait}.err{border:1px solid var(--er);color:var(--er);border-radius:12px;font-size:14px;font-weight:600;padding:10px 14px;margin:0 0 14px}
.pick{font-size:14px;margin:12px 0 0;font-weight:600}.pick.bad{color:var(--er)}.done{text-align:center;padding:36px 20px}.done svg{width:56px;height:56px;padding:14px;border-radius:50%;background:var(--c);color:var(--ci);margin-bottom:10px}.hp{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);top:0}.none{text-align:center;color:var(--mut)}
.lks{display:flex;gap:8px;flex-wrap:wrap;justify-content:center;margin:0}.lk{display:inline-flex;align-items:center;min-height:44px;padding:8px 16px;border:1px solid var(--ln);border-radius:12px;color:var(--ink);font-weight:600;font-size:14px;text-decoration:none}.lk:focus-visible{outline:3px solid var(--c);outline-offset:2px}
@media (prefers-color-scheme:dark){:root{--bg:#0B1511;--sf:#13201A;--ink:#E8EFEA;--mut:#A6B4AC;--ln:#31443A;--er:#fca5a5}}</style></head><body><main>
<?php if ($co !== ''): ?><header class="co"><?= pub_logo($wid, $co) ?><span dir="auto"><?= e($co) ?></span></header><?php endif; ?>
<?php if ($done): ?><div class="card done" role="status"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg><h1><?= e($past ? t('انتهى هذا الموعد') : t('تم حجز موعدك')) ?></h1><p><b><?= e(pub_when($done)) ?></b><br><span class="sub"><?= e(t('بتوقيت %s', $tzn)) ?></span></p><p class="sub" id="yt" hidden></p><?php if ($past): ?><p><a class="lk" href="<?= e($self) ?>"><?= e(t('احجز موعدًا جديدًا')) ?></a></p><?php else: ?><p class="sub"><?= e(t('سنتواصل معك في الموعد. لتغييره أو إلغائه تواصل معنا.')) ?></p>
  <p class="lks"><a class="lk" download="appointment.ics" href="data:text/calendar;charset=utf-8,<?= e(rawurlencode($ics)) ?>"><?= e(t('أضفه إلى التقويم')) ?></a><a class="lk" target="_blank" rel="noopener" href="<?= e($gcal) ?>"><?= e(t('تقويم Google')) ?></a><?php if ($wa !== ''): ?><a class="lk" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>"><?= e(t('تواصل عبر واتساب')) ?></a><?php endif; ?></p><?php endif; ?></div>
<script<?= csp_nz() ?>>(function(){try{sessionStorage.removeItem('bkd');var d=new Date('<?= $done->format('c') ?>'),z=Intl.DateTimeFormat().resolvedOptions().timeZone;if(d.getTimezoneOffset()!==<?= -intdiv($done->getOffset(), 60) ?>){var y=document.getElementById('yt');y.textContent=<?= json_encode(t('بتوقيتك (%s):'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.replace('%s',z)+' '+d.toLocaleString(<?= json_encode($rtl ? 'ar-u-nu-latn' : 'en') ?>,{dateStyle:'full',timeStyle:'short'});y.hidden=false;}}catch(e){}})();</script>
<?php else: ?>
  <h1><?= e($title) ?></h1>
  <p class="sub"><?= e(t('مدة الموعد %s دقيقة، والأوقات بتوقيت %s', $len, $tzn)) ?></p>
  <?php if ($err !== ''): ?><div class="err" id="err" role="alert" tabindex="-1"><?= e($err) ?></div><?php endif; ?>
  <?php if (!$slots): ?><div class="card none"><p><b><?= e(t('لا توجد مواعيد متاحة حاليًا.')) ?></b><br><?= e(t('تواصل مع الشركة مباشرة، أو عُد لاحقًا.')) ?></p></div><?php else: ?>
  <form method="post" id="bf" action="<?= e($self . ($camp !== '' ? '&utm_campaign=' . $camp : '')) ?>">
    <div class="card"><fieldset><legend><?= e(t('اختر اليوم والوقت')) ?></legend>
      <div class="days" id="days" role="group" aria-label="<?= e(t('الأيام المتاحة')) ?>"><?php foreach ($slots as $d => $list): $dt = new DateTime($d, $tz); ?><button type="button" class="day" data-d="<?= e($d) ?>" aria-pressed="<?= $d === $curDay ? 'true' : 'false' ?>" aria-controls="sl-<?= e($d) ?>"><?= e(fmt_date_loc($dt, 'D')) ?><b><?= e($dt->format('j')) ?></b><?= e(fmt_date_loc($dt, 'M')) ?></button><?php endforeach; ?></div>
      <?php foreach ($slots as $d => $list): ?><div class="slots" id="sl-<?= e($d) ?>" data-for="<?= e($d) ?>" <?= $d === $curDay ? '' : 'hidden' ?>><?php foreach ($list as $s): $sd = new DateTime($s, $tz); ?><label><input type="radio" name="slot" value="<?= e($s) ?>" data-l="<?= e(pub_when($sd)) ?>"<?= $s === $in['slot'] ? ' checked' : '' ?>><span><?= e(pub_time($sd)) ?></span></label><?php endforeach; ?></div><?php endforeach; ?>
      <p class="pick" id="pick" aria-live="polite"></p></fieldset></div>
    <div class="card">
      <div class="f"><label class="lb" for="bn"><?= e(t('الاسم')) ?> *</label><input class="t" id="bn" type="text" name="name" required maxlength="120" autocomplete="name" dir="auto" value="<?= e($in['name']) ?>"<?= $inv('name') ?>></div>
      <p class="hint"><?= e(t('اكتب رقم الجوال أو البريد الإلكتروني، ويكفي أحدهما.')) ?></p>
      <div class="two"><div class="f"><label class="lb" for="bp"><?= e(t('رقم الجوال أو واتساب')) ?></label><input class="t" id="bp" type="tel" name="phone" dir="ltr" maxlength="40" autocomplete="tel" inputmode="tel" value="<?= e($in['phone']) ?>"<?= $inv('phone') ?>></div>
      <div class="f"><label class="lb" for="be"><?= e(t('البريد الإلكتروني')) ?></label><input class="t" id="be" type="email" name="email" dir="ltr" maxlength="255" autocomplete="email" value="<?= e($in['email']) ?>"<?= $inv('email') ?>></div></div>
      <div class="f"><label class="lb" for="bt"><?= e(t('موضوع الاجتماع (اختياري)')) ?></label><textarea id="bt" name="note" rows="3" maxlength="1000" dir="auto"<?= $inv('note') ?>><?= e($in['note']) ?></textarea></div>
      <div class="hp" aria-hidden="true"><input name="website_url" tabindex="-1" autocomplete="off"></div><input type="hidden" name="_ts" value="<?= e(pub_ts($wid)) ?>"><input type="hidden" name="_sid" value="<?= bin2hex(random_bytes(12)) ?>">
      <button class="go" id="go"><?= e(t('احجز الموعد')) ?></button>
    </div>
  </form>
  <script<?= csp_nz() ?>>(function(){var f=document.getElementById('bf'),dy=document.getElementById('days'),pk=document.getElementById('pick'),go=document.getElementById('go'),T=<?= json_encode(['pick' => t('الموعد المختار:'), 'need' => t('اختر موعدًا من القائمة.'), 'who' => t('اكتب رقم جوالك أو بريدك لنتواصل معك.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
function show(){var c=f.querySelector('[name=slot]:checked');pk.classList.remove('bad');pk.textContent=c?T.pick+' '+c.dataset.l:'';}
dy.addEventListener('click',function(e){var d=e.target.closest('.day');if(!d)return;dy.querySelectorAll('.day').forEach(function(x){x.setAttribute('aria-pressed',x===d?'true':'false');});f.querySelectorAll('.slots').forEach(function(s){s.hidden=s.dataset.for!==d.dataset.d;});});
f.addEventListener('change',function(e){if(e.target.name==='slot')show();});show();
f.addEventListener('submit',function(e){if(!f.querySelector('[name=slot]:checked')){e.preventDefault();pk.textContent=T.need;pk.classList.add('bad');dy.scrollIntoView({block:'center'});dy.querySelector('[aria-pressed=true]').focus();return;}if(!f.phone.value.trim()&&!f.email.value.trim()){e.preventDefault();f.phone.setCustomValidity(T.who);f.phone.reportValidity();return;}if(go.disabled){e.preventDefault();return;}go.disabled=true;});
// مسودة على جهاز الزائر حتى يتم الحجز
var F4=['name','phone','email','note'];try{var sv=JSON.parse(sessionStorage.getItem('bkd')||'null');if(sv)F4.forEach(function(k){if(!f[k].value&&sv[k])f[k].value=sv[k];});}catch(e){}
f.addEventListener('input',function(){f.phone.setCustomValidity('');var o={};F4.forEach(function(k){o[k]=f[k].value;});try{sessionStorage.setItem('bkd',JSON.stringify(o));}catch(e){}});
window.addEventListener('pageshow',function(){go.disabled=false;});var er=document.getElementById('err');if(er)er.focus();})();</script>
  <?php endif; ?>
<?php endif; ?>
</main></body></html>
<?php
});
exit;
