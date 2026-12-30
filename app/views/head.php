<?php
/**
 * الـ <head> المشترك: الخط (Alexandria)، الألوان، والمكونات.
 * الألوان متعرّفة كمتغيرات CSS، فالوضع الفاتح والداكن بيستخدموا نفس الكلاسات.
 * الفاتح هو الأساسي. الداكن بيتفعل بكلاس dark على <html>.
 */
function page_head(string $title, string $css = ''): void // $css: ملف واحد بدل ملفات التنسيق المشتركة، لصفحة عامة خفيفة
{
    ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="<?= theme() ?>">
<meta name="csrf-token" content="<?= e(session_status() === PHP_SESSION_ACTIVE ? csrf_token() : '') ?>">
<?= clean_script() ?>
<meta name="ws-id" content="<?= (int)(empty($GLOBALS['__pub_head']) && function_exists('ws') && current_workspace() ? ws('id') : 0) ?>">
<script>
// الإنجليزية: «1 days» تصير «1 day» في العدادات القصيرة التي تُبنى في المتصفح
window.en1 = (function () {
/* العربية: «3 عنصر» تصير «3 عناصر»، و«29 يوم» تصير «29 يومًا». الاسم الذي تتبعه صفة يبقى كما هو */
var A1 = { 'يوم': ['أيام', 'يومًا'], 'عنصر': ['عناصر', 'عنصرًا'], 'تعليق': ['تعليقات', 'تعليقًا'], 'منشور': ['منشورات', 'منشورًا'], 'مورد': ['موردين', 'موردًا'], 'موزع': ['موزعين', 'موزعًا'], 'موزّع': ['موزّعين', 'موزّعًا'], 'عميل': ['عملاء', 'عميلًا'], 'بند': ['بنود', 'بندًا'], 'ملف': ['ملفات', 'ملفًا'], 'إعلان': ['إعلانات', 'إعلانًا'], 'منافس': ['منافسين', 'منافسًا'], 'حساب': ['حسابات', 'حسابًا'], 'شركة': ['شركات'], 'رسالة': ['رسائل'], 'ساعة': ['ساعات'], 'دقيقة': ['دقائق'], 'صورة': ['صور'], 'خدمة': ['خدمات'], 'كلمة': ['كلمات'] };
function ar1(s) { return s.replace(/(^|[^\d.,٫])(\d[\d,]*) ([\u0621-\u0652]+)(?=$|[^\u0621-\u0652 ]| (?:$|[^\u0621-\u0652]|(?:من|في|على|لكل|خلال|أو|إلى|بعد|قبل|عن|مع|ثم)(?![\u0621-\u0652])))/g, function (m, a, n, w) { var f = A1[w], k = +n.replace(/,/g, '') % 100; if (!f) return m; var x = k > 2 && k < 11 ? f[0] : k > 10 ? f[1] || w : w; return a + n + ' ' + x; }); }
return function (s) { s = String(s); if (document.documentElement.lang === 'ar') return ar1(s); return s.replace(/(^|[^\d.,])1 (people|days|hours|minutes|ads|ad sets|vendors|distributors)\b/g, function (m, a, w) { return a + '1 ' + (w === 'people' ? 'person' : w.slice(0, -1)); }); };
})();
/* كل حفظ بيبعت رقم الشركة اللي الصفحة اتفتحت عليها: لو اتغيرت من تبويب تاني السيرفر بيرفض بدل ما يحفظ في الشركة الغلط */
(function () { var W = (document.querySelector('meta[name=ws-id]') || {}).content || ''; if (!W || W === '0') return;
  var same = function (u) { try { return new URL(u, location.href).origin === location.origin; } catch (e) { return true; } };
  var TK = (document.querySelector('meta[name=csrf-token]') || {}).content || '', NT = ''; // رمز جديد بعد دخول من تبويب آخر
  function fixB(b) { if (NT && b) try { if (b instanceof FormData || b instanceof URLSearchParams) { if (b.get('_csrf')) b.set('_csrf', NT); } else if (typeof b === 'string' && TK) return b.split(TK).join(NT); } catch (e) {} return b; }
  var f0 = window.fetch; if (f0) window.fetch = function (input, init) { init = init || {}; var m = (init.method || (input && input.method) || 'GET').toUpperCase(); var u = typeof input === 'string' ? input : (input && (input.url || input.href)) || '', mine = same(u);
    if (mine && (m !== 'GET' || !(input instanceof Request))) { var h = new Headers(init.headers || (input && input.headers) || {}); if (!h.has('X-WS-Id')) h.set('X-WS-Id', W); if (NT && h.has('X-CSRF-Token')) h.set('X-CSRF-Token', NT); init.headers = h; if (init.body) init.body = fixB(init.body); }
    var pr = f0.call(this, input, init); if (mine) pr.then(function (r) { if (r && r.status === 401) r.clone().json().then(function (j) { if (j && j.login) sx(); }, function () {}); if (r && r.status === 409) r.clone().json().then(function (j) { if (j && j.ws_changed) wsBar(j.error); }, function () {}); }, function () {}); return pr; };
  /* انتهاء الجلسة والصفحة مفتوحة: الدخول في تبويب آخر، ثم تكمل هذه الصفحة بما كُتب فيها */
  var D = null, SXT = <?= json_encode(['h' => t('انتهت جلستك'), 'p' => t('ما كتبته باقٍ في هذه الصفحة. سجّل الدخول في التبويب الجديد، ثم ارجع إلى هنا وأكمل.'), 'b' => t('تسجيل الدخول'), 'r' => t('إعادة تحميل الصفحة'), 'ok' => t('عادت جلستك. أعد الحفظ أو الإرسال.'), 'ot' => t('الشركة المفتوحة الآن غير شركة هذه الصفحة، أو دخلت بحساب آخر. افتح الشركة نفسها في التبويب الآخر ثم ارجع إلى هنا، وما كتبته باقٍ.'), 'wb' => t('تحديث الصفحة')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, U = <?= (int)(function_exists('current_user') && current_user() ? current_user()['id'] : 0) ?>;
  function chk() { if (!D) return; f0.call(window, 'index.php?p=sess', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) { if (!D || !j.in) return;
      if (j.uid !== U || String(j.ws) !== W) { D.querySelector('p').textContent = SXT.ot; D.querySelector('[data-in]').hidden = true; return; }
      NT = j.csrf; document.querySelectorAll('input[name=_csrf]').forEach(function (i) { i.value = NT; }); var x = D; D = null; if (x.close) x.close(); x.remove(); if (window.fxToast) fxToast(SXT.ok); }).catch(function () {}); }
  window.addEventListener('focus', chk); document.addEventListener('visibilitychange', function () { if (!document.hidden) chk(); });
  function sx() { if (D || !document.body) return; var d = D = document.createElement('dialog'); d.setAttribute('role', 'alertdialog'); d.setAttribute('aria-labelledby', 'sx-h'); d.setAttribute('aria-describedby', 'sx-p'); d.className = 'sx-dlg';
    d.innerHTML = '<div class="sx-i" aria-hidden="true">&#128274;</div><h2 id="sx-h"></h2><p id="sx-p" role="status"></p><button type="button" class="btn-primary w-full" data-in></button><button type="button" class="btn-ghost w-full" data-re></button>';
    d.querySelector('h2').textContent = SXT.h; d.querySelector('p').textContent = SXT.p; var i = d.querySelector('[data-in]'), r = d.querySelector('[data-re]'); i.textContent = SXT.b; r.textContent = SXT.r;
    i.onclick = function () { window.open('index.php?p=login', '_blank', 'noopener'); }; r.onclick = function () { location.reload(); };
    d.addEventListener('cancel', function (e) { e.preventDefault(); }); d.addEventListener('close', function () { if (D === d) { D = null; sx(); } }); document.body.appendChild(d); if (d.showModal) d.showModal(); else d.setAttribute('open', ''); i.focus();
    var iv = setInterval(function () { if (D !== d) return clearInterval(iv); var l = document.querySelectorAll('dialog[open]'), q = i.hidden ? r : i, b = q.getBoundingClientRect(), t = document.elementFromPoint(b.x + b.width / 2, b.y + b.height / 2); if (l.length > 1 && t && !d.contains(t) && d.showModal) { d.remove(); d.removeAttribute('open'); document.body.appendChild(d); d.showModal(); q.focus(); } }, 400); } // نافذة فُتحت بعدها: ترتفع فوقها
  /* فُتحت شركة أخرى في تبويب آخر: شريط ثابت، ولا تُعرض بيانات شركة تحت اسم غيرها */
  function wsBar(m) { if (document.getElementById('ws-bar') || !document.body) return; var b = document.createElement('div'); b.id = 'ws-bar'; b.className = 'ws-bar'; b.setAttribute('role', 'alert'); var s = document.createElement('span'), k = document.createElement('button'); s.textContent = m; k.type = 'button'; k.className = 'btn-primary'; k.textContent = SXT.wb; k.onclick = function () { location.reload(); }; b.appendChild(s); b.appendChild(k); document.body.appendChild(b); }
  var XP = XMLHttpRequest.prototype, o0 = XP.open, s0 = XP.send, h0 = XP.setRequestHeader; XP.open = function (m, u) { this.__wsm = String(m).toUpperCase(); this.__wsu = u; return o0.apply(this, arguments); };
  XP.setRequestHeader = function (k, v) { return h0.call(this, k, NT && /^x-csrf-token$/i.test(k) && same(this.__wsu) ? NT : v); };
  XP.send = function (b) { if (this.__wsm && this.__wsm !== 'GET' && same(this.__wsu)) { try { h0.call(this, 'X-WS-Id', W); } catch (e) {} b = fixB(b); this.addEventListener('load', function () { if (this.status === 401 && /"login":true/.test(this.responseType && this.responseType !== 'text' ? JSON.stringify(this.response) : this.responseText)) sx(); }); } return s0.call(this, b); };
  document.addEventListener('submit', function (e) { var f = e.target; if (!f || (f.method || '').toLowerCase() !== 'post' || f.querySelector('input[name=_ws]')) return; var a = f.getAttribute('action'); if (a && !same(a)) return; var i = document.createElement('input'); i.type = 'hidden'; i.name = '_ws'; i.value = W; f.appendChild(i); }, true);
})();</script>
<title><?= e($title) ?></title>
<style>
:root{--ink-50:246 248 246;--ink-100:240 244 241;--ink-200:221 229 224;--ink-300:204 215 208;--ink-400:140 153 146;--ink-500:92 104 98;--ink-600:66 78 72;--ink-700:44 58 51;--ink-800:27 42 36;--ink-900:8 21 16;--brand-50:234 251 242;--brand-100:207 246 225;--brand-200:160 236 195;--brand-300:94 222 155;--brand-400:45 214 128;--brand-500:12 210 115;--brand-fill:7 130 72;--brand-600:7 130 72;--brand-700:6 124 68;--brand-800:5 104 60;--brand-900:5 92 56;--cyan-50:234 251 242;--cyan-100:207 246 225;--cyan-200:160 236 195;--cyan-300:94 222 155;--cyan-400:45 214 128;--cyan-500:12 210 115;--cyan-600:7 130 72;--cyan-700:6 124 68;--cyan-800:5 104 60;--cyan-900:5 92 56;--lime-50:242 253 228;--lime-100:226 251 196;--lime-200:198 244 143;--lime-300:163 232 79;--lime-400:132 216 31;--lime-500:101 184 15;--lime-600:76 146 10;--lime-700:60 112 12;--lime-800:51 90 16;--lime-900:44 76 18;--red-50:254 242 242;--red-100:254 226 226;--red-200:254 202 202;--red-300:252 165 165;--red-400:248 113 113;--red-500:239 68 68;--red-600:220 38 38;--red-700:185 28 28;--red-800:153 27 27;--red-900:127 29 29;--amber-50:255 251 235;--amber-100:254 243 199;--amber-200:253 230 138;--amber-300:252 211 77;--amber-400:251 191 36;--amber-500:245 158 11;--amber-600:217 119 6;--amber-700:180 83 9;--amber-800:146 64 14;--amber-900:120 53 15;--surface:255 255 255;}
html.dark{--ink-50:8 14 11;--ink-100:13 22 18;--ink-200:26 38 32;--ink-300:40 55 48;--ink-400:88 104 96;--ink-500:130 145 137;--ink-600:165 178 171;--ink-700:196 206 200;--ink-800:222 230 225;--ink-900:242 246 243;--brand-50:10 40 26;--brand-100:12 52 33;--brand-200:15 78 48;--brand-300:18 110 66;--brand-400:12 170 95;--brand-500:12 210 115;--brand-fill:10 125 69;--brand-600:10 150 84;--brand-700:110 232 170;--brand-800:170 242 205;--brand-900:215 250 232;--cyan-50:10 40 26;--cyan-100:12 52 33;--cyan-200:15 78 48;--cyan-300:18 110 66;--cyan-400:12 170 95;--cyan-500:12 210 115;--cyan-600:48 222 140;--cyan-700:110 232 170;--cyan-800:170 242 205;--cyan-900:215 250 232;--lime-50:22 38 11;--lime-100:29 51 13;--lime-200:44 77 19;--lime-300:63 110 23;--lime-400:101 184 15;--lime-500:132 216 31;--lime-600:163 232 79;--lime-700:190 242 100;--lime-800:217 249 157;--lime-900:236 252 203;--red-50:42 18 22;--red-100:56 22 27;--red-200:90 31 39;--red-300:127 41 51;--red-400:194 65 76;--red-500:239 91 102;--red-600:248 113 113;--red-700:252 165 165;--red-800:254 202 202;--red-900:254 226 226;--amber-50:42 33 16;--amber-100:56 43 18;--amber-200:90 68 22;--amber-300:127 95 27;--amber-400:194 142 34;--amber-500:245 181 50;--amber-600:251 191 36;--amber-700:252 211 77;--amber-800:253 230 138;--amber-900:254 243 199;--surface:16 26 21;}
</style>
<?php if ($css !== ''): ?><link rel="stylesheet" href="<?= e($css . '?v=' . asset_v($css)) ?>">
<?php else: ?><link rel="stylesheet" href="assets/app.css?v=<?= asset_v('assets/app.css') ?>">
<link rel="stylesheet" href="assets/ds.css?v=<?= asset_v('assets/ds.css') ?>">
<link rel="stylesheet" href="assets/thseen.css?v=<?= asset_v('assets/thseen.css') ?>-<?= @filemtime(__DIR__ . "/../../assets/thseen.css") ?>">
<?php endif; ?>
<?php $appName = trim((string)setting('site_name', '')) ?: t('لوحة النشر'); ?><meta name="application-name" content="<?= e($appName) ?>"><meta name="apple-mobile-web-app-title" content="<?= e($appName) ?>"><link rel="icon" type="image/png" sizes="192x192" href="index.php?p=appicon&amp;s=192&amp;v=<?= app_icon_v() ?>"><link rel="icon" type="image/png" sizes="512x512" href="index.php?p=appicon&amp;s=512&amp;v=<?= app_icon_v() ?>"><link rel="manifest" href="index.php?p=manifest&amp;v=<?= app_icon_v() . lang() ?>"><meta name="theme-color" content="#078248"><link rel="apple-touch-icon" href="index.php?p=appicon&amp;s=192&amp;v=<?= app_icon_v() ?>"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">
<?php // تنقّل أسرع: الصفحة بتتجاب في الخلفية لما الماوس يقف على اللينك (Chrome/Edge). الصفحات اللي ليها أثر (تصدير، خروج…) مستبعدة ?>
<script type="speculationrules">{"prefetch":[{"where":{"and":[{"or":[{"href_matches":"/*\\?p=*"}<?= clean_on() ? ',{"and":[{"or":[{"href_matches":"/:pg([a-z_]+)"},{"href_matches":"/:pg([a-z_]+)\\\\?*"}]},{"not":{"href_matches":"/(logout|pref|switch|impersonate|impersonate_stop|preview_exit|go|crm_t|crm_go|media)*"}}]}' : '' ?>]},{"not":{"href_matches":"/*\\?*(export|ajax|logout|pref|switch|refresh|impersonate|download|img_proxy|voice|go&|crm_t|crm_go)*"}},{"not":{"selector_matches":"[data-modal],[download],[target=_blank],.no-prefetch"}}]},"eagerness":"moderate"}]}</script>
<script>window.T = <?= json_encode([
    'saved' => t('اتحفظ ✓'), 'working' => t('جاري التنفيذ...'), 'comment' => t('تعليق'), 'copied' => t('اتنسخ ✓'),
    'aiCut' => t('انقطع الاتصال أثناء الكتابة. لم نغيّر نصك، حاول مرة أخرى.'), 'schedule' => t('جدولة المنشور'), 'now' => t('انشر دلوقتي'), 'draft' => t('حفظ المسودة'), 'queue' => t('ضيف للطابور'), 'sending' => t('جاري الإرسال...'), 'notSent' => t('ما اتبعتتش · اتأكد من النت وجرب تاني'), 'liveFailed' => t('حصلت مشكلة في الاتصال. جرب تاني.'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php if (empty($GLOBALS['__pub_head']) && session_status() === PHP_SESSION_ACTIVE && current_user() && current_workspace()): // الصفحة العامة لا تحمل شيئًا من جلسة زائرها ?>
<?= js_shared('MEDIA', ['od' => function_exists('od_ui') ? od_ui((int)(current_user()['id'] ?? 0)) : null, 'list' => url('media', ['ajax' => 'list']), 'post' => url('media'), 'page' => url('media'), 'csrf' => csrf_token(), 'canPurge' => can('posts.manage') || is_ws_owner(), 'canEdit' => can('posts.create'), 'canLock' => can('media.manage') || is_ws_owner(), 'stockV' => function_exists('stock_sources') && (bool)stock_sources('video'), 'tz' => function_exists('site_timezone') ? site_timezone() : '', 'canAi' => can('ai.use') && function_exists('ai_connection') && (bool)ai_connection(), 'max' => function_exists('media_max_bytes') ? media_max_bytes() : 2097152, 'lang' => lang(), 'wid' => (int)(ws('id') ?? 0), 's' => (function_exists('media_ui') ? ['x' => mdx_ui()] + media_desk_ui() + media_ui() : []) + [
  'title' => t('مكتبة الوسائط'), 'pick' => t('اختار من المكتبة'), 'upload' => t('ارفع ملفات'), 'drop' => t('اسحب الملفات هنا أو اضغط للرفع'), 'search' => t('ابحث بالاسم أو الوسم...'), 'all' => t('الكل'),
  'images' => t('صور'), 'videos' => t('فيديو'), 'docs' => t('ملفات'), 'audio' => t('صوت'), 'allFolders' => t('كل الملفات'), 'noFolder' => t('من غير فولدر'), 'newFolder' => t('فولدر جديد'), 'folderQ' => t('اسم الفولدر:'),
  'empty' => t('مفيش ملفات هنا لسه. ارفع أول ملف.'), 'uploading' => t('بيرفع %s...'), 'uploaded' => t('اترفع %s ملف'), 'select' => t('اختار'), 'selected' => t('%s مختار'), 'useSel' => t('استخدم المختار'),
  'rename' => t('غيّر الاسم'), 'renameQ' => t('الاسم الجديد:'), 'move' => t('انقل لفولدر'), 'moveQ' => t('اسم الفولدر (فاضي = من غير فولدر):'), 'del' => t('امسح'), 'delQ' => t('تمسح %s ملف نهائيًا؟ لو مستخدمين في منشورات أو إعلانات اتنشرت مش هيتأثروا.'),
  'copyLink' => t('انسخ الرابط العام'), 'copied7' => t('نُسخ الرابط، وهو صالح 7 أيام. لرابط أطول شارك المجلد.'), 'copied' => t('اتنسخ'), 'download' => t('تحميل'), 'tags' => t('وسوم (افصل بفاصلة)'), 'details' => t('التفاصيل'), 'size' => t('الحجم'), 'dims' => t('المقاس'), 'type' => t('النوع'), 'date' => t('اترفع'),
  'preparing' => t('بيجهز رابط عام للمنصات...'), 'err' => t('حدث خطأ، حاول مرة أخرى.'), 'publicErr' => t('ما قدرناش نجهز رابط عام'), 'maxSize' => t('أقصى حجم للملف على السيرفر: %s'), 'usage' => t('المساحة المستخدمة: %s'), 'usageTrash' => t('منها %s في سلة المحذوفات'), 'freeL' => t('المتاح على الخادم: %s'), 'freeLow' => t('المساحة على الخادم توشك أن تمتلئ'), 'keepOrig' => t('رفع الصور بحجمها الأصلي دون تصغير'), 'dupElse' => t('الملف «%s» موجود من قبل في: %s، ولم يُنسخ إلى هنا.'), 'folderNew' => t('مجلد جديد'), 'create' => t('إنشاء'), 'shareRootQ' => t('سيشارك هذا الرابط كل ملفات المكتبة ومجلداتها مع أي شخص يملكه. هل تريد المتابعة؟'), 'shareForeverQ' => t('هذا الرابط لن ينتهي حتى تلغيه يدويًّا. هل تريد المتابعة؟'), 'pubKeep' => t('للملفات المحددة روابط عامة أُرسلت إلى المنصات؛ حذفها هنا لا يحذف نسخها المنشورة.'), 'more' => t('المزيد'), 'mDel' => t('حذف'), 'mMove' => t('نقل'), 'prev' => t('السابق'), 'next' => t('التالي'), 'closeL' => t('إغلاق'), 'unlimited' => t('الصور الأكبر من 1.5 ميغابايت تُصغَّر تلقائيًّا قبل الرفع'), 'notAllowed' => t('النوع ده مش مناسب هنا'), 'close' => t('اقفل'),
  'sortNew' => t('الأحدث'), 'sortName' => t('الاسم'), 'sortSize' => t('الحجم'), 'tooBig' => t('%s أكبر من المسموح (%s)'), 'loadErr' => t('تعذّر تحميل المكتبة. تأكد من الاتصال ثم حاول مرة أخرى.'), 'retry' => t('إعادة المحاولة'), 'badFile' => t('تعذّر فتح الصورة. قد يكون الملف تالفًا.'), 'dupBack' => t('الملف «%s» كان في سلة المحذوفات، فأُعيد إلى هنا.'),
  'pasteWhere' => t('افتح مجلدًا أولًا ثم الصق الملفات فيه.'), 'upRoot' => t('رُفعت الملفات إلى «كل الملفات» لأن هذا العرض ليس مجلدًا.'), 'selCap' => t('حُدد أول %s ملف. المكان يحتوي على أكثر من ذلك.'), 'heicErr' => t('%s: صيغة HEIC لا يدعمها هذا المتصفح. حوّل الصورة إلى JPG ثم ارفعها.'),
  'trashNote' => t('تُحذف ملفات السلة نهائيًا بعد 30 يومًا من نقلها إليها.'), 'delAt' => t('حُذف في'), 'movedN' => t('نُقل %s عنصر'), 'intoSelf' => t('لا يمكن نقل المجلد إلى داخل نفسه.'), 'folderGone' => t('المجلد الذي كنت فيه لم يعد موجودًا.'), 'itemsL' => t('الملفات والمجلدات'), 'zipWait' => t('يُجهَّز الملف المضغوط...'), 'stopL' => t('إيقاف'),
  'small' => t('دقة منخفضة'), 'smallHint' => t('أقل من 600 بكسل: هتبان مش واضحة في الإعلانات. الأنسب 1080 أو أكتر.'), 'goodFor' => t('مقاسها %s ومناسبة للإعلانات'), 'view' => t('عرض'), 'crop' => t('قص لمقاس إعلان'),
  'dups' => t('%s ملف كان موجود قبل كده، ما اتكررش'), 'moved' => t('اتنقلوا'), 'zoom' => t('تكبير'), 'tooBigImg' => t('الصورة أكبر من قدرة المتصفح. اختر مقاسًا أصغر ثم احفظ.'), 'saveCopy' => t('احفظ نسخة'), 'saving' => t('بيحفظ...'), 'cropped' => t('اتحفظت نسخة مقصوصة جنب الأصل'),
  'cropHint' => t('اسحب الصورة لتحريكها. الأصل مش بيتغير، بتتحفظ نسخة جديدة بعرض لحد 1080.'), 'rFeed' => t('فيد'), 'rFeedTall' => t('فيد طولي'), 'rStory' => t('ستوري وريلز'), 'rLink' => t('رابط'), 'rWide' => t('عريض'),
  'back' => t('رجوع'), 'fwd' => t('تقدم'), 'up' => t('للفولدر الأعلى'), 'refresh' => t('تحديث'), 'vBig' => t('أيقونات كبيرة'), 'vIcons' => t('أيقونات'), 'vList' => t('تفاصيل'), 'pane' => t('لوحة المعاينة'),
  'quick' => t('وصول سريع'), 'recent' => t('الأحدث'), 'foldersT' => t('الفولدرات'), 'dropHere' => t('سيب الملفات هنا عشان ترفعها'), 'noRes' => t('مفيش نتايج'), 'name' => t('الاسم'), 'folderT' => t('فولدر'), 'itemsW' => t('ملف'),
  'tImage' => t('صورة'), 'tVideo' => t('فيديو'), 'tAudio' => t('ملف صوت'), 'tFile' => t('ملف'), 'where' => t('المكان'), 'paneHint' => t('اختار ملف عشان تشوف تفاصيله'), 'nItems' => t('%s عنصر'),
  'kbdHint' => t('F2 تسمية · Del للسلة · Ctrl+X/V قص ولزق · Space معاينة · اكتب حرف للانتقال'), 'fileName' => t('الملف:'), 'allTypes' => t('كل الأنواع'), 'cancel' => t('إلغاء'), 'choose' => t('اختيار'),
  'open' => t('فتح'), 'selAll' => t('تحديد الكل'), 'starred' => t('المفضلة'), 'dups' => t('الملفات المكررة'), 'dupG' => t('نسخ متطابقة'), 'dupNo' => t('غير مستخدم'), 'dupE' => t('لا توجد ملفات مكررة.'), 'trash' => t('سلة المحذوفات'), 'undo' => t('تراجع'), 'trashed' => t('%s ملف اتنقل للسلة'), 'restored' => t('اترجعوا'), 'restore' => t('استرجاع'),
  'stk' => t('صور مجانية'), 'stkV' => t('صور وفيديوهات مجانية'), 'stkSub' => t('توفّرها المنصة لك مجانًا. اختر ما يناسبك وسيُحفظ في مكتبتك.'), 'stkQ' => t('ابحث بالإنجليزية، مثل: office, city, food'), 'stkGo' => t('بحث'), 'stkMore' => t('عرض المزيد'), 'stkNone' => t('لا توجد نتائج. جرّب كلمة إنجليزية أبسط.'), 'stkAdd' => t('أضف إلى المكتبة'), 'stkIn' => t('أُضيف'), 'stkDone' => t('تم'), 'stkSaved' => t('حُفظ الملف في مكتبتك.'), 'stkL' => t('جارٍ البحث…'),
  'purge' => t('حذف نهائي'), 'purgeQ' => t('تمسح %s ملف نهائيًا؟ مش هتقدر ترجعهم.'), 'emptyTrash' => t('إفراغ السلة'), 'zipN' => t('تحميل %s ملف (ZIP)'), 'star' => t('إضافة للمفضلة'), 'unstar' => t('شيل من المفضلة'),
  'cut' => t('قص'), 'cutN' => t('%s ملف مقصوص - روح للفولدر واعمل لزق'), 'pasteN' => t('لزق %s ملف هنا'), 'moveN' => t('نقل المحدد (%s) إلى'), 'moveHere' => t('انقل هنا'), 'newFolderName' => t('فولدر جديد'),
  'dupSkipped' => t('الملفات الموجودة من قبل ولم تتكرر: %s'), 'dupShort' => t('موجود قبل كده'), 'loadedN' => t('ظاهر %s'), 'aiOrg' => t('نظّم الصور بالذكاء الاصطناعي'), 'aiOrgQ' => t('هيقرا %s صورة من غير وسوم ويقترح لكل واحدة اسم ووسوم ووصف. كل صورة بتستهلك جزء صغير من رصيد الذكاء الاصطناعي. نكمل؟'),
  'pickM' => t('تحديد'), 'moreT' => t('المزيد من الأدوات'), 'aiNone' => t('كل الصور هنا متنظمة'), 'aiTag' => t('اسم ووسوم بالذكاء الاصطناعي'), 'aiRedo' => t('اقرا الصورة تاني'), 'aiWorking' => t('بيقرا الصور...'), 'aiDone' => t('اتنظمت %s صورة'), 'aiFail' => t('%s ما اتقريتش'),
  'autoAi' => t('نظّم الصور الجديدة تلقائيًا بعد الرفع'), 'autoOn' => t('هيتنظموا تلقائيًا بعد الرفع'), 'autoOff' => t('اتقفل التنظيم التلقائي'), 'shareT' => t('مشاركة برابط'), 'helpT' => t('اختصارات الكيبورد'), 'gToday' => t('النهارده'), 'gYesterday' => t('امبارح'), 'gWeek' => t('الأسبوع ده'), 'gMonth' => t('الشهر ده'), 'gOlder' => t('أقدم'),
  'edit' => t('تعديل الصورة'), 'usedIn' => t('مستخدم في'), 'usedQ' => t('ملفات مستخدمة بين ما اخترته: %s (في: %s).'), 'usedS' => t('ستُنقل إلى السلة وتُحذف نهائيًّا بعد 30 يومًا، وقد لا تظهر بعدها حيث استُخدمت. متابعة؟'), 'usedH' => t('بعد الحذف النهائي قد لا تظهر حيث استُخدمت. متابعة؟'), 'notUsed' => t('لسه ما اتستخدمش'), 'hOpen' => t('فتح'), 'hPreview' => t('معاينة سريعة'), 'hDel' => t('نقل للسلة'), 'hCut' => t('قص ولزق'), 'hSearch' => t('بحث'), 'hArrows' => t('التنقل'),
  'hClick' => t('كليك'), 'hRange' => t('تحديد مجموعة'), 'hToggle' => t('إضافة/شيل من التحديد'), 'hWheel' => t('العجلة'), 'hTips' => t('اسحب في مكان فاضي لتحديد كذا ملف · اسحب ملف على فولدر لنقله · كليك يمين لكل الأوامر · اكتب أول حروف الاسم للانتقال'),
  'mailLink' => t('رابط ملفات من البريد:'), 'shareOf' => t('مشاركة "%s"'), 'shareHint' => t('أي حد معاه الرابط يقدر يشوف ملفات الفولدر ده (والفولدرات اللي جواه) من غير تسجيل دخول. الغيه لما تخلص.'), 'dlHint' => t('إيقاف التنزيل يخفي زره فقط. من يرى الصورة أو الفيديو يستطيع حفظهما من متصفحه.'), 'validFor' => t('صالح لمدة'), 'd1' => t('يوم'), 'd7' => t('أسبوع'), 'd30' => t('شهر'), 'd0' => t('من غير انتهاء'),
  'allowDl' => t('مسموح بالتحميل'), 'viewOnly' => t('عرض بس'), 'makeLink' => t('اعمل رابط'), 'copy' => t('نسخ'), 'revoke' => t('إلغاء'), 'revokeQ' => t('تلغي الرابط ده؟ اللي معاه مش هيقدر يفتحه تاني.'), 'expired' => t('انتهى'), 'until' => t('لحد %s'), 'views' => t('%s زيارة'),
  'noLinks' => t('مفيش روابط لسه.'), 'linkCopied' => t('اتعمل الرابط واتنسخ'), 'rotL' => t('تدوير شمال'), 'rotR' => t('تدوير يمين'), 'flipH' => t('قلب أفقي'), 'flipV' => t('قلب رأسي'), 'bright' => t('السطوع'), 'contrast' => t('التباين'), 'satur' => t('التشبع'),
  'maxW' => t('أقصى عرض'), 'orig' => t('الأصلي'), 'quality' => t('الجودة'), 'format' => t('الصيغة'), 'reset' => t('رجّع الأصل'), 'wasSize' => t('كان'), 'editedSuffix' => 'edited', 'edited' => t('اتحفظت نسخة معدلة جنب الأصل'), 'canceled' => t('اتلغى'), 'zoomT' => t('حجم الأيقونات (Ctrl + عجلة الماوس)'), 'delMixed' => t('تمسح %s ملف و%s فولدر؟ ملفات الفولدرات هتطلع للفولدر الأعلى ومش هتتمسح.')]], ['od', 'csrf', 'wid']) ?><script>
window.mediaLoad = function (cb, bad) { if (window.Media) return cb(); (window.__mq = window.__mq || []).push([cb, bad]); if (window.__ml) return; window.__ml = 1; var s = document.createElement('script'); s.src = 'assets/media.js?v=<?= asset_v('assets/media.js') ?>'; var end = function (ok) { var q = window.__mq || []; window.__mq = []; if (!ok) { window.__ml = 0; s.remove(); } q.forEach(function (f) { if (ok) f[0](); else if (f[1]) f[1](); else if (window.aiToast) aiToast(window.MEDIA.s.loadErr, 'err'); }); }; var p = document.createElement('script'); p.src = 'assets/media-plus.js?v=<?= asset_v('assets/media-plus.js') ?>'; p.onload = function () { document.head.appendChild(s); }; p.onerror = function () { p.remove(); end(false); }; s.onload = function () { end(!!window.Media); }; s.onerror = function () { end(false); }; document.head.appendChild(p); };
window.mediaPick = function (o) { return new Promise(function (res) { window.mediaLoad(function () { window.Media.pick(o || {}).then(res); }, function () { if (window.aiToast) aiToast(window.MEDIA.s.loadErr, 'err'); res(null); }); }); };
(function () { // أي input فيه data-media="image|video|any" بياخد زرار "من المكتبة"
  var scan = function () { [].forEach.call(document.querySelectorAll('input[data-media]:not([data-media-on])'), function (inp) {
    inp.setAttribute('data-media-on', '1'); var b = document.createElement('button'); b.type = 'button'; b.className = 'media-btn mt-1.5 inline-flex items-center gap-1 rounded-lg border border-ink-200 bg-white px-2.5 py-1 text-xs text-ink-700 hover:bg-ink-50'; b.textContent = window.MEDIA.s.pick;
    b.onclick = function () { if (inp.disabled) return; window.mediaPick({ accept: inp.getAttribute('data-media') || 'image', public: true, ctx: ({ ad_builder: 'builder', ad_create: 'ad', wa_profile: 'wa_profile' })[pgOf()] || 'link', ref: document.title }).then(function (f) { if (!f || !f[0]) return; inp.value = f[0].public || f[0].url; inp.dispatchEvent(new Event('input', { bubbles: true })); inp.dispatchEvent(new Event('change', { bubbles: true })); }); };
    inp.insertAdjacentElement('afterend', b); }); };
  var scanFiles = function () { [].forEach.call(document.querySelectorAll('input[type=file][data-lib]:not([data-lib-on])'), function (inp) { // خانة رفع ملف: + اختيار من المكتبة
    inp.setAttribute('data-lib-on', '1'); var form = inp.form, req = inp.required, inline = inp.hasAttribute('data-lib-inline');
    var b = document.createElement('button'); b.type = 'button'; b.title = window.MEDIA.s.pick; b.setAttribute('aria-label', window.MEDIA.s.pick);
    b.className = inline ? 'media-btn inline-grid place-items-center w-9 h-9 rounded-xl text-ink-500 hover:bg-ink-100' : 'media-btn mt-1.5 inline-flex items-center gap-1 rounded-lg border border-ink-200 bg-white px-2.5 py-1 text-xs text-ink-700 hover:bg-ink-50';
    b.innerHTML = <?= json_encode(ui_icon('folder', 'w-4 h-4'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>; if (!inline) b.appendChild(document.createTextNode(' ' + window.MEDIA.s.pick));
    var chip = document.createElement('span'); chip.className = 'media-chip hidden ms-2 inline-flex items-center gap-2 rounded-lg bg-brand-50 text-brand-800 text-xs px-2 py-1 align-middle';
    b.onclick = function () { window.mediaPick({ accept: inp.getAttribute('data-lib') || 'image', public: false }).then(function (f) {
      if (!f || !f[0]) return; f = f[0]; var h = form && form.querySelector('input[name="lib_' + inp.name + '"]');
      if (!h && form) { h = document.createElement('input'); h.type = 'hidden'; h.name = 'lib_' + inp.name; form.appendChild(h); } if (h) h.value = f.id;
      inp.value = ''; inp.required = false;
      chip.innerHTML = (f.kind === 'image' ? '<img alt="" class="w-7 h-7 rounded object-cover">' : '') + '<span class="max-w-[12rem] truncate"></span><button type="button" class="opacity-70 hover:opacity-100" aria-label="×">×</button>';
      if (chip.querySelector('img')) chip.querySelector('img').src = f.thumb || f.url; chip.querySelector('span').textContent = f.name; chip.classList.remove('hidden');
      chip.querySelector('button').onclick = function () { if (h) h.remove(); inp.required = req; chip.classList.add('hidden'); };
      if (inline && inp.parentNode) inp.parentNode.classList.add('bg-brand-100');
    }); };
    inp.addEventListener('change', function () { var h = form && form.querySelector('input[name="lib_' + inp.name + '"]'); if (inp.files.length && h) { h.remove(); chip.classList.add('hidden'); inp.required = req; } });
    var anchor = inline ? inp.parentNode : inp; anchor.insertAdjacentElement('afterend', b); b.insertAdjacentElement('afterend', chip); }); };
  document.addEventListener('DOMContentLoaded', function () { scan(); scanFiles(); var t; new MutationObserver(function () { clearTimeout(t); t = setTimeout(function () { scan(); scanFiles(); }, 120); }).observe(document.body, { childList: true, subtree: true }); });
})();
</script>
<?php endif; ?>
<?= js_shared('PHONE', ['cc' => function_exists('ws_country') && session_status() === PHP_SESSION_ACTIVE && current_workspace() ? ws_country() : 'EG', 'example' => function_exists('cx_phone') && session_status() === PHP_SESSION_ACTIVE && current_workspace() ? cx_phone() : '',
    'names' => array_map(function ($c) { return lang() === 'ar' ? $c['ar'] : $c['en']; }, countries()), 'flags' => array_map(function ($c) { return $c['flag']; }, countries()),
    't' => ['bad' => t('ده مش شكل رقم تليفون'), 'invalidFor' => t('الرقم مش صحيح لـ %s، اتأكد من عدد الأرقام'), 'mobile' => t('موبايل'), 'fixed' => t('أرضي'), 'either' => t('موبايل أو أرضي'), 'tollFree' => t('رقم مجاني'),
      'notMobile' => t('%s رقم أرضي، والخدمة دي محتاجة رقم موبايل'), 'fix' => t('فيه رقم تليفون غلط، صلّحه الأول')]], ['cc', 'example']) ?><script>
document.addEventListener('DOMContentLoaded', function () {
  // مكتبة الأرقام تُحمّل حين يظهر حقل رقم فعلًا، لا لمجرد وجوده في نافذة أو تبويب مغلق
  var io = window.IntersectionObserver ? new IntersectionObserver(function (L) { if (L.some(function (x) { return x.isIntersecting; })) load(); }, { rootMargin: '200px' }) : null;
  var go = function () { if (window.__phoneLoad) return true; var q = document.querySelectorAll('input[data-phone]'); if (!q.length) return false; if (!io) { load(); return true; } q.forEach(function (i) { if (!i.__pio) { i.__pio = 1; io.observe(i); } }); return false; };
  var load = function () { if (window.__phoneLoad) return; window.__phoneLoad = 1; if (io) io.disconnect();
    var a = document.createElement('script'); a.src = 'assets/vendor/libphonenumber-max.js?v=1.11.12';
    a.onload = function () { var b = document.createElement('script'); b.src = 'assets/phone.js?v=<?= asset_v('assets/phone.js') ?>'; document.head.appendChild(b); }; document.head.appendChild(a); };
  if (!go()) { var mo = new MutationObserver(function () { if (go()) mo.disconnect(); }); mo.observe(document.body, { childList: true, subtree: true }); }
});
</script>
<?php if (empty($GLOBALS['__pub_head']) && function_exists('ai_presets') && session_status() === PHP_SESSION_ACTIVE && current_user() && current_workspace() && can('ai.use') && ai_connection()): ?>
<?= js_shared('AI_PRESETS', ['items' => array_map(function ($p) { return $p['label']; }, array_filter(ai_presets(), function ($k) { return ai_feature_on($k); }, ARRAY_FILTER_USE_KEY)), 'modes' => array_map(function ($p) { return $p['mode']; }, ai_presets()), 'title' => t('أوامر الذكاء الاصطناعي'), 'use' => t('استخدم هذا النص'), 'copy' => t('نسخ'), 'insights' => ai_insights_js(), 'run' => t('تشغيل'), 'csvBtn' => t('تحميل CSV للنشر الجماعي'), 'rowsTxt' => t('منشور'), 'thinking' => t('جاري التحليل من بياناتك...'), 'aiTitle' => t('تحليلات الذكاء الاصطناعي')], []) ?>
<?php endif; ?>

    <?php
}

/** وسم <html> باللغة والاتجاه والوضع */
function html_open(): string
{
    return '<html lang="' . lang() . '" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '" class="' . (theme() === 'dark' ? 'dark' : '') . '">';
}

/** صفحة عامة بلا Referer: تغيير اللغة أو المظهر من رابطها هي، ثم العودة إلى العنوان نفسه بلا المعامل */
function pref_here(string $page, array $q): void
{
    $l = $_GET['lang'] ?? null; $m = $_GET['theme'] ?? null; if ($l === null && $m === null) return;
    if (in_array($l, ['ar', 'en'], true)) set_pref('lang', $l); if (in_array($m, ['light', 'dark'], true)) set_pref('theme', $m);
    redirect(url($page, $q));
}

/** زرارين اللغة والوضع: تبديل الوضع فوري من غير تحميل، واللغة بمؤشر بيتحرك */
function pref_switch(string $page = 'pref', array $q = []): string
{
    $l = lang(); $dark = theme() === 'dark'; if ($page === 'pref' && !current_user() && is_string($_GET['p'] ?? null)) $q += ['to' => $_GET['p']]; // متصفح لا يرسل الصفحة السابقة: يبقى الزائر في صفحته
    $sun = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
    $moon = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z"/></svg>';
    $lang = '<div class="lang-seg tb relative p-[3px] text-xs font-semibold" role="group" aria-label="' . e(t('اللغة')) . '">'
        . '<span class="lang-pill absolute top-[3px] bottom-[3px] w-[38px] rounded-lg bg-brand-600 shadow-sm shadow-brand-600/30" data-on="' . $l . '"></span>'
        . '<a href="' . e(url($page, $q + ['lang' => 'en'])) . '" data-lang="en" lang="en"' . ($l === 'en' ? ' aria-current="true"' : '') . ' aria-label="English" class="relative z-10 w-[38px] h-8 flex items-center justify-center rounded-lg transition-colors ' . ($l === 'en' ? 'text-[#fff]' : 'text-ink-500 hover:text-ink-900') . '">EN</a>'
        . '<a href="' . e(url($page, $q + ['lang' => 'ar'])) . '" data-lang="ar" lang="ar"' . ($l === 'ar' ? ' aria-current="true"' : '') . ' aria-label="العربية" class="relative z-10 w-[38px] h-8 flex items-center justify-center rounded-lg transition-colors text-sm ' . ($l === 'ar' ? 'text-[#fff]' : 'text-ink-500 hover:text-ink-900') . '">' . t('ع') . '</a>'
        . '</div>';
    $theme = '<button type="button" data-theme-toggle' . ($page === 'pref' ? '' : ' onclick="location.href=document.documentElement.classList.contains(\'dark\')?this.dataset.urlLight:this.dataset.urlDark"') . ' role="switch" aria-checked="' . ($dark ? 'true' : 'false') . '" aria-label="' . e(t('الوضع الداكن')) . '" title="' . e(t('الوضع الداكن')) . '"'
        . ' data-url-light="' . e(url($page, $q + ['theme' => 'light'])) . '" data-url-dark="' . e(url($page, $q + ['theme' => 'dark'])) . '"'
        . ' class="tt tb relative w-[68px] focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-500/20">'
        . '<span class="absolute inset-y-0 start-[11px] flex items-center text-ink-400">' . $sun . '</span>'
        . '<span class="absolute inset-y-0 end-[11px] flex items-center text-ink-400">' . $moon . '</span>'
        . '<span class="tt-knob absolute top-[3px] start-[3px] w-8 h-8 rounded-lg bg-brand-600 text-[#fff] shadow-sm shadow-brand-600/30 flex items-center justify-center">'
        . '<span class="tt-sun absolute">' . $sun . '</span><span class="tt-moon absolute">' . $moon . '</span></span>'
        . '</button>';
    return $lang . $theme;
}
