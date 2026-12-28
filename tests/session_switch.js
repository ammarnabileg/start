/* تبديل الشركة أو الحساب أو المعاينة من تبويب آخر أثناء انتظار خدمة النشر: الصفحة تكمل بهويتها الأولى، والجلسة تبقى على التغيير.
 * محلي فقط. التشغيل: BASE=http://127.0.0.1:8100 EMAIL=.. PASS=.. UID2=<مستخدم> WS2=<شركة> ZSLOW=<ملف تأخير الخادم الوهمي> CLEAR="<أمر مسح النسخ المحفوظة>" node tests/session_switch.js */
const { chromium } = require('playwright'), { execSync, execFileSync } = require('child_process'), fs = require('fs');
const E = process.env, U = E.BASE + '/index.php?p=', wait = ms => new Promise(r => setTimeout(r, ms));
if (!/^http:\/\/(127\.0\.0\.1|localhost)/.test(E.BASE || '')) { console.log('local only'); process.exit(1); }
const PHP = `$f=$argv[1];session_id('x');ini_set('session.use_cookies','0');$h=fopen($f,'c+');flock($h,LOCK_EX);$raw=stream_get_contents($h);session_save_path(sys_get_temp_dir());session_start();$_SESSION=[];session_decode($raw);if($argv[2]!==''){foreach(json_decode($argv[2],true) as $k=>$v)if($v===null)unset($_SESSION[$k]);else $_SESSION[$k]=$v;rewind($h);ftruncate($h,0);fwrite($h,session_encode());}$o=['uid'=>$_SESSION['uid']??null,'ws'=>$_SESSION['ws']??null,'pv'=>$_SESSION['pv']['uid']??null];fclose($h);session_abort();echo json_encode($o);`;
const sess = (f, set) => JSON.parse(execFileSync('php', ['-r', PHP, f, set ? JSON.stringify(set) : '']).toString());
(async () => {
  const b = await chromium.launch(), p = await b.newPage(); await p.goto(U + 'login'); await p.fill('input[name=email]', E.EMAIL); await p.fill('input[type=password]', E.PASS);
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  await p.goto('about:blank'); await wait(1500); // طلبات الصفحة الخلفية تستخدم الجلسة نفسها
  const id = (await p.context().cookies()).find(c => c.name === 'ZSESS').value, dir = execSync('ls -d /tmp/wtd_sess_*/sess_' + id).toString().trim(), q = p.context().request;
  const s0 = sess(dir), info = h => [(h.match(/name="ws-id" content="(\d+)"/) || [])[1], /name="email"[^>]*type="email"|p=login/.test(h) && !/ws-id/.test(h) ? 'login' : 'in'].join('/');
  let bad = 0; const W2 = +E.WS2, now = Math.floor(Date.now() / 1000);
  const cases = { ws: { ws: W2 }, user: { uid: +E.UID2, pwfp: null }, preview: { pv: { ws: +s0.ws, uid: +E.UID2, name: 'x', at: now } } };
  for (const g of ['analytics', 'inbox', 'dashboard', 'ads', 'comments', 'contacts']) for (const c of Object.keys(cases).concat('none', 'gone')) {
    fs.writeFileSync(E.ZSLOW, '0'); const raw = fs.readFileSync(dir); execSync(E.CLEAR); fs.writeFileSync(E.ZSLOW, '500');
    const r = q.get(U + g); await wait(250); let t = null; if (c === 'gone') fs.unlinkSync(dir); else if (c !== 'none') t = sess(dir, cases[c]);
    const h = await (await r).text(), o = info(h), end = fs.existsSync(dir) ? sess(dir) : null;
    const ok = o === s0.ws + '/in' && (c === 'gone' ? end === null : c === 'none' ? JSON.stringify(end) === JSON.stringify(s0) : JSON.stringify(end) === JSON.stringify(t));
    if (!ok) bad++; console.log(ok ? 'ok ' : 'BAD', g, c, o, JSON.stringify(end)); fs.writeFileSync(dir, raw);
  }
  fs.unlinkSync(E.ZSLOW); console.log(bad ? 'FAILED ' + bad : 'ALL OK'); await b.close(); process.exit(bad ? 1 : 0);
})().catch(e => { try { fs.unlinkSync(E.ZSLOW); } catch (x) {} console.log('X', e.message.slice(0, 300)); process.exit(1); });
