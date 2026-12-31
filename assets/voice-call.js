/* مكالمة صوتية مع المساعد: مباشرة عبر OpenAI إن رُبط، وإلا فصوت طبيعي عبر OpenRouter، وإلا فصوت المتصفح. ما يقال يُكتب ويُحفظ */
(function () {
  var cur = null, calm = matchMedia('(prefers-reduced-motion:reduce)');
  function mk(t, c, x) { var d = document.createElement(t); if (c) d.className = c; if (x) d.textContent = x; if (t === 'button') d.type = 'button'; return d; }
  function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } } function put(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  function rms(a) { if (!a) return 0; a.n.getByteTimeDomainData(a.b); for (var s = 0, i = 0; i < a.b.length; i++) { var v = (a.b[i] - 128) / 128; s += v * v; } return Math.min(1, Math.sqrt(s / a.b.length) * 5); }

  function plain(t) { return String(t || '').replace(/```[\s\S]*?```/g, ' ').replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/https?:\/\/\S+/g, '').replace(/[*_#`>|~]+/g, '').replace(/\n+/g, '. ').trim(); }

  function open(o) {
    if (cur) return; var L = o.w, P = o.panel, SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    var W = mk('div', 'cp-orb vc'), ob = mk('button', 'vc-o'), cv = mk('canvas'), st = mk('p', 'cp-orb-s'), lg = mk('div', 'vc-l'), nt = mk('p', 'vc-n'), bar = mk('div', 'cp-orb-b'), mu = mk('button', 'btn-ghost', L.mute), sw = mk('button', 'btn-ghost'), cd = mk('button', 'btn-primary', L.card), x = mk('button', 'btn-ghost vc-x', L.end);
    W.setAttribute('role', 'dialog'); W.setAttribute('aria-label', L.title); W.tabIndex = -1; st.setAttribute('role', 'status'); lg.setAttribute('role', 'log'); lg.tabIndex = 0; lg.setAttribute('aria-label', L.title); cv.setAttribute('aria-hidden', 'true'); ob.appendChild(cv); ob.disabled = true; cd.hidden = true; bar.append(cd, mu, sw, x); W.append(ob, st, lg, nt, bar); P.appendChild(W);
    var dead = false, live = false, mode = '', T = [], sent = 0, id = '', lvl = 0, raf = 0, g = cv.getContext('2d'), Z = 220, D = Math.min(2, devicePixelRatio || 1), ac = null, A = {}, pc = null, dc = null, ms = null, au = null, off = false, beat = 0, heard = Date.now(), Q = Promise.resolve(), mark = 0, acts = [], bye = 0;
    cv.width = cv.height = Z * D; g.scale(D, D);

    /* ---- الكرة: تتحرك بصوتك وبصوته، وتقف حين لا يحدث شيء ---- */
    function draw(t) {
      raf = 0; if (dead) return; var to = Math.max(off ? 0 : rms(A.me), rms(A.ai)); if (mode === 'say' && !A.ai) to = .3 + .25 * Math.abs(Math.sin(t / 170) * Math.sin(t / 410)); if (mode === 'think') to = .12 + .1 * Math.sin(t / 380);
      lvl += (to - lvl) * .18; g.clearRect(0, 0, Z, Z); var q = calm.matches ? 0 : t / 1000, lv = calm.matches ? 0 : Math.max(0, lvl);
      [[26, .16, '#7fe3b1'], [13, .34, '#12d98a'], [0, 1, '#0fbf6b']].forEach(function (k, j) { g.beginPath(); for (var i = 0; i <= 72; i++) { var a = i / 72 * 6.28319, r = 48 + k[0] * (.5 + lv * .6) + lv * 10 + Math.sin(a * 3 + q * 2.2 + j) * (2 + lv * 9) + Math.sin(a * 5 - q * 3 + j * 2) * (1 + lv * 6); g.lineTo(Z / 2 + Math.cos(a) * r, Z / 2 + Math.sin(a) * r); } g.globalAlpha = k[1] * (mode === 'idle' ? .55 : 1); g.fillStyle = k[2]; g.fill(); });
      g.globalAlpha = 1; if (mode !== 'idle' && !calm.matches) wake();
    }
    function wake() { if (!raf && !dead) raf = requestAnimationFrame(draw); }
    function meter(s, k) { try { ac = ac || new (window.AudioContext || window.webkitAudioContext)(); var n = ac.createAnalyser(); n.fftSize = 512; ac.createMediaStreamSource(s).connect(n); A[k] = { n: n, b: new Uint8Array(512) }; } catch (e) {} }
    function state(m, txt) { mode = m; if (st.textContent !== txt) st.textContent = txt; wake(); }
    function note(txt, link) { nt.textContent = txt || ''; if (link && L.link) { var a = mk('a', '', L.linkT); a.href = L.link; nt.append(' ', a); } }

    /* ---- ما يقال يُكتب لحظة قوله ---- */
    function line(r, t, a, b) {
      if (!t) return; heard = Date.now(); var n = T.length, z = T[n - 1], y = T[n - 2];
      if (z && z.r !== r && y && y.r === r && !y.done && n - 1 > sent && z.t.trim().length < 14 && a != null && a - y.e < 1600) z = y; // «اممم» وسط كلامك لا تقطع جملتك
      if (!z || z.r !== r || z.done) { z = { r: r, t: '', el: mk('p', 'vc-' + r) }; z.b = mk('span'); z.b.dir = 'auto'; z.el.append(mk('b', '', r === 'u' ? L.you : L.ai), z.b); T.push(z); lg.appendChild(z.el); while (lg.children.length > 40) lg.firstChild.remove(); }
      if (a != null && z.t && a - z.e > 700 && !/\s$/.test(z.t) && !/^\s/.test(t)) t = ' ' + t; z.t += t; z.e = b; z.b.textContent = z.t.trim(); lg.scrollTop = lg.scrollHeight; return z;
    }
    function flush(end) {
      var to = end ? T.length : Math.max(sent, T.length - 2), l = T.slice(sent, to).filter(function (k) { return k.t.trim() && !k.wait; }).map(function (k) { return { r: k.r, t: k.t.trim() }; });
      sent = to; if (!l.length && !id) return; var d = { task: 'voice_save', id: id, turns: JSON.stringify(l) }; if (end) d.end = 1;
      return o.post(d).then(function (r) { if (r && r.stop && !dead) finish(L.limit); }).catch(function () {});
    }
    function talk() { return T.slice(-14).map(function (k) { return (k.r === 'u' ? 'Caller: ' : 'Assistant: ') + k.t.trim(); }).join('\n'); }
    function ask(q) { return o.chat({ task: 'chat', voice: 1, message: q, talk: talk(), page_title: o.title }, function (d, s) { if (s != null && !dead && mode === 'think') st.textContent = s; }).then(function (d) { if (d && d.act) { acts.push(d); cd.hidden = false; } return d || { error: L.err }; }); }

    /* ---- المكالمة المباشرة ---- */
    function send(m) { if (dc && dc.readyState === 'open') { m.event_id = 'e' + Math.random().toString(36).slice(2, 10); dc.send(JSON.stringify(m)); } }
    function delegate(did) {
      state('think', L.think); setTimeout(function () { // آخر كلمات السؤال قد تصل كتابتها بعد الإشارة
        if (dead) return; var q = T.slice(mark).filter(function (k) { return k.r === 'u'; }).map(function (k) { return k.t.trim(); }).join(' ').slice(-1500); mark = Math.max(0, T.length - 1); if (!q) { var u = T.filter(function (k) { return k.r === 'u'; }).pop(); q = u ? u.t.trim() : ''; }
        Q = Q.then(function () { if (dead) return; return (q ? ask(q) : Promise.resolve({ error: L.err })).catch(function () { return { error: L.err }; }).then(function (d) {
          if (dead) return; send({ type: 'session.commentary.append', delegation_id: did, content: d.error ? 'The lookup failed: ' + String(d.error).slice(0, 300) : (plain(d.text).slice(0, 900) + (d.act ? '\n(A confirmation card is ready on screen. Nothing has been done yet: ask the caller to review it and press the button.)' : '')) }); if (mode === 'think') state('on', off ? L.muted : L.listen); }); });
      }, 500);
    }
    function got(e) {
      var m; try { m = JSON.parse(e.data); } catch (z) { return; } if (dead && m.type !== 'session.closed') return;
      if (m.type === 'session.started') { live = true; heard = Date.now(); ob.disabled = true; note(L.cost); state('on', off ? L.muted : L.listen); }
      else if (m.type === 'session.input_transcript.delta') { line('u', m.delta, m.start_ms, m.end_ms); if (mode === 'say') state('on', off ? L.muted : L.listen); }
      else if (m.type === 'session.output_transcript.delta') { line('a', m.delta, m.start_ms, m.end_ms); if (mode !== 'think') state('say', L.say); clearTimeout(got.t); got.t = setTimeout(function () { if (!dead && mode === 'say') state('on', off ? L.muted : L.listen); }, 1600); }
      else if (m.type === 'session.delegation.created' && m.delegation) delegate(m.delegation.id);
      else if (m.type === 'session.closed') { if (bye) bye(); else finish(L.lost); }
    }
    function hang() { // الإغلاق المرتب يوقف المحاسبة فورًا، ثم تُحرَّر الموارد
      var p = pc, c = dc, s = ms; if (s) s.getTracks().forEach(function (k) { k.stop(); }); if (au) { au.pause(); au.srcObject = null; } if (!p) return;
      var fin = function () { bye = 0; clearTimeout(t); p.close(); }, t = setTimeout(fin, 1500); bye = fin; if (c && c.readyState === 'open') { try { c.send(JSON.stringify({ type: 'session.close' })); } catch (e) { fin(); } } else fin(); pc = null;
    }
    function call() {
      state('on', L.mic); au = new Audio(); au.autoplay = true; au.setAttribute('playsinline', '');
      navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } }).then(function (s) {
        if (dead) return s.getTracks().forEach(function (k) { k.stop(); }); ms = s; meter(s, 'me'); state('on', L.conn);
        var p = pc = new RTCPeerConnection(); s.getTracks().forEach(function (k) { k.enabled = !off; p.addTrack(k, s); });
        p.ontrack = function (e) { au.srcObject = e.streams[0] || new MediaStream([e.track]); au.play().catch(function () {}); meter(au.srcObject, 'ai'); };
        p.onconnectionstatechange = function () { if (!dead && pc === p && p.connectionState === 'failed') finish(L.lost); };
        dc = p.createDataChannel('oai-events'); dc.onmessage = got;
        return p.createOffer().then(function (f) { return p.setLocalDescription(f); }).then(function () { return new Promise(function (ok) { if (p.iceGatheringState === 'complete') return ok(); var t = setTimeout(ok, 2500); p.addEventListener('icegatheringstatechange', function () { if (p.iceGatheringState === 'complete') { clearTimeout(t); ok(); } }); }); })
          .then(function () { if (!dead) return o.post({ task: 'voice_start', sdp: p.localDescription.sdp, voice: get('vc-voice') || 'yomna', page_title: o.title }); })
          .then(function (r) { if (r && r.id) id = r.id; if (dead) { if (id) flush(true); return; } if (!r || r.error) { hang(); return basicEnd(r && r.error || L.err); } if (!r.sdp) { hang(); A = {}; return basic(L[r.code] || L.down); }
            return p.setRemoteDescription({ type: 'answer', sdp: r.sdp }).then(function () { setTimeout(function () { if (!dead && !live) finish(L.lost); }, 15000); }); });
      }).catch(function (e) { if (dead) return; hang(); if (e && (e.name === 'NotAllowedError' || e.name === 'SecurityError')) return basicEnd(L.denied); A = {}; if (id) return finish(L.lost); basic(L.down); });
      beat = setInterval(function () { if (dead || !live) return; if (Date.now() - heard > 90000 && mode !== 'think') return finish(L.idle); flush(); }, 30000);
    }

    /* ---- الاحتياط: تعرّف المتصفح ثم المساعد ثم صوت المتصفح ---- */
    var rec = null, lang = get('vc-lang') || (document.documentElement.lang === 'ar' ? 'ar' : 'en'), miss = 0, talkN = 0;
    function basicEnd(t) { off = true; if (W._s) W._s.hidden = true; mu.hidden = sw.hidden = true; ob.disabled = true; state('idle', t); }
    function basic(why) {
      if (!SR) return basicEnd(L.none); live = false; mu.hidden = true; ob.disabled = false; ob.setAttribute('aria-label', L.tap); label(); note(why || L.basic, !why || why === L.access); if (window.speechSynthesis) { var u = new SpeechSynthesisUtterance(' '); u.volume = 0; speechSynthesis.speak(u); } listen();
      ob.onclick = function () { if (mode === 'say') { hush(); listen(); } else if (mode === 'idle') { miss = 0; listen(); } else if (mode === 'on' && rec) rec.stop(); };
    }
    function hush() { talkN++; if (window.speechSynthesis) speechSynthesis.cancel(); }
    function listen() {
      if (dead || rec) return; var r = rec = new SR(), txt = '', bad = '', done = false, tm = 0; r.lang = lang === 'ar' ? 'ar-EG' : 'en-US'; r.interimResults = true; r.continuous = false; state('on', L.listen); var z = null;
      function wait(ms) { clearTimeout(tm); tm = setTimeout(function () { try { r.stop(); } catch (e) {} setTimeout(end, 700); }, ms); } // الآيفون لا ينهي الاستماع وحده بعد السكوت
      function end() { if (done) return; done = true; clearTimeout(tm); rec = null; try { r.abort(); } catch (e) {} if (dead) return; if (bad) return state('idle', bad); if (!txt) { if (z) { z.el.remove(); T.pop(); } return ++miss > 1 ? state('idle', L.tap) : listen(); } miss = 0; if (z) z.done = 1; reply(txt); }
      r.onresult = function (e) { if (done) return; var t = ''; for (var i = 0; i < e.results.length; i++) t += e.results[i][0].transcript; t = t.trim(); if (!t) return; txt = t; if (!z) z = line('u', t); else { z.t = t; z.b.textContent = t; lg.scrollTop = lg.scrollHeight; } wait(1500); };
      r.onerror = function (e) { if (e.error === 'not-allowed' || e.error === 'service-not-allowed') bad = T.length ? L.tap : L.denied; else if (e.error !== 'no-speech' && e.error !== 'aborted') bad = L.err; }; r.onend = end;
      try { r.start(); wait(9000); } catch (e) { bad = L.tap; end(); }
    }
    function reply(q) {
      state('think', L.think); var n = ++talkN, hm = setTimeout(function () { if (!dead && mode === 'think') say(L.hm, true); }, 700);
      ask(q).catch(function () { return { error: L.err }; }).then(function (d) { clearTimeout(hm); if (dead || n !== talkN) return; var t = plain(d.error || d.text); var z = line('a', t || L.err); if (z) z.done = 1; flush(); state('say', L.saytap); say(t, false, function () { if (!dead && n === talkN) { if (acts.length) state('idle', L.tap); else listen(); } }); });
    }
    function say(t, quick, then) {
      var S = window.speechSynthesis, ar = /[\u0600-\u06ff]/.test(t), p = t.match(/[^.!?؟\n]+[.!?؟]*/g) || [], n = talkN, i = 0; if (!S) return then && setTimeout(then, 1200); if (!quick) S.cancel();
      var vs = S.getVoices().filter(function (v) { return v.lang.toLowerCase().indexOf(ar ? 'ar' : 'en') === 0; }), v = vs.filter(function (k) { return /natural|enhanced|premium|google|siri/i.test(k.name); })[0] || vs.filter(function (k) { return /eg/i.test(k.lang); })[0] || vs[0];
      (function next() { if (dead || n !== talkN) return; if (i >= p.length) return then && then(); var u = new SpeechSynthesisUtterance(p[i++]), go = false, k = function () { if (go) return; go = true; clearTimeout(g1); next(); }, g1 = setTimeout(k, 4000 + u.text.length * 130); u.lang = ar ? 'ar-EG' : 'en-US'; if (v) u.voice = v; u.rate = 1.03; u.onend = u.onerror = k; open.u = u; S.speak(u); })();
    }

    /* ---- الصوت الطبيعي عبر OpenRouter: نسجّل كلامك، ونكتبه، ونشغّل الرد فور وصوله. يُقاطَع بالكلام ---- */
    var N = null, vp = get('vc-vo') === 'm' ? 'm' : 'f';
    function natural() {
      state('on', L.mic); var AC = window.AudioContext || window.webkitAudioContext, io = new AC(), out = new AC(), me = N = { io: io, out: out, rec: null, pre: [], loud: 0, floor: .006, at: 0, src: [], hum: [], hn: 0, echo: 0, ear: true, ab: null, busy: 0, q: Promise.resolve(), held: '', w: null, ask: false }; io.resume(); out.resume();
      me.gain = out.createGain(); var an = out.createAnalyser(); an.fftSize = 512; me.gain.connect(an); an.connect(out.destination);
      navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } }).then(function (s) {
        if (dead || N !== me) return s.getTracks().forEach(function (k) { k.stop(); }); ms = s; s.getTracks().forEach(function (k) { k.enabled = !off; }); A.ai = { n: an, b: new Uint8Array(512) };
        var i = io.createMediaStreamSource(s), a = io.createAnalyser(), p = io.createScriptProcessor(2048, 1, 1), z = io.createGain(); a.fftSize = 512; z.gain.value = 0; i.connect(a); A.me = { n: a, b: new Uint8Array(512) }; i.connect(p); p.connect(z); z.connect(io.destination); p.onaudioprocess = function (e) { ear(e.inputBuffer.getChannelData(0)); }; me.p = p;
        note(L.orCost); ob.disabled = false; ob.setAttribute('aria-label', L.tap); state('on', off ? L.muted : L.listen); hums();
        ob.onclick = function () { if (N !== me) return; if (me.rec) cut(); else if (mode === 'say' || mode === 'think') { drop(); state('on', L.listen); } };
        beat = setInterval(function () { if (dead) return; if (Date.now() - heard > 90000 && mode === 'on') return finish(L.idle); flush(); }, 30000);
      }).catch(function (e) { if (dead) return; quiet(); if (e && (e.name === 'NotAllowedError' || e.name === 'SecurityError')) return basicEnd(L.denied); basic(L.orDown); });
    }
    function quiet() { var n = N; N = null; if (!n) return; if (n.ab) n.ab.abort(); if (n.p) { n.p.onaudioprocess = null; n.p.disconnect(); } n.io.close().catch(function () {}); n.out.close().catch(function () {}); if (ms) { ms.getTracks().forEach(function (k) { k.stop(); }); ms = null; } A = {}; }
    function sink(why) { if (N && N.ask) o.abort(); quiet(); clearInterval(beat); if (!dead) basic(why); } // نفد الرصيد أو تعطل الصوت: المكالمة تكمل بصوت المتصفح
    function playing() { return N && N.at > N.out.currentTime + .02; }
    function drop() { talkN++; var n = N; if (!n) return; if (n.ab) { n.ab.abort(); n.ab = null; } if (n.ask) o.abort(); n.src.forEach(function (k) { try { k.stop(); } catch (e) {} }); n.src = []; n.at = 0; if (n.out.state === 'suspended') n.out.resume(); }
    function push(f, vol) { var n = N; if (!n || !f.length) return; var b = n.out.createBuffer(1, f.length, 24000), s = n.out.createBufferSource(), g1 = n.gain; b.getChannelData(0).set(f); s.buffer = b; if (vol) { g1 = n.out.createGain(); g1.gain.value = vol; g1.connect(n.gain); } s.connect(g1); n.at = Math.max(n.at, n.out.currentTime + .06); s.start(n.at); n.at += b.duration; n.src.push(s); s.onended = function () { var i = n.src.indexOf(s); if (i > -1) n.src.splice(i, 1); }; }
    function pcm(u, len) { var v = new DataView(u.buffer, u.byteOffset, len), f = new Float32Array(len >> 1); for (var i = 0; i < f.length; i++) f[i] = v.getInt16(i * 2, true) / 32768; return f; }
    function hums() { var me = N, l = document.documentElement.lang === 'ar' ? 'ar' : 'en'; [0, 2, 1].reduce(function (q, i) { return q.then(function () { if (N !== me || dead) return; return o.raw({ task: 'voice_hum', i: i, l: l, voice: vp }).then(function (r) { if (r.ok && /octet/.test(r.headers.get('content-type') || '')) return r.arrayBuffer().then(function (b) { if (b.byteLength > 4000) me.hum[i] = pcm(new Uint8Array(b), b.byteLength & ~1); }); }); }); }, Promise.resolve()).catch(function () {}); }

    /* الأذن: عتبة تتكيف مع ضوضاء المكان، وأعلى حين يتكلم المساعد حتى لا يسمع نفسه */
    function ear(x) {
      var n = N; if (!n || dead) return; for (var s = 0, i = 0; i < x.length; i++) s += x[i] * x[i]; var v = Math.sqrt(s / x.length), ms1 = x.length / n.io.sampleRate * 1000, pl = playing(), th = Math.max(.012, n.floor * 3.2) * (pl ? 2.2 : 1), on = !off && v > th; x = new Float32Array(x);
      if (!n.rec) {
        if (!on) n.floor += (Math.min(v, .05) - n.floor) * .05; n.pre.push(x); if (n.pre.length > 14) n.pre.shift(); n.loud = on ? n.loud + ms1 : Math.max(0, n.loud - ms1 * 2);
        if (pl && !n.ear) return; if (n.loud < (pl ? 260 : 120)) return;
        n.rec = { b: n.pre.slice(), t: 0, sil: 0, v: n.loud, pl: pl, say: mode === 'say' ? n.said : '', hum: 0, was: mode }; n.pre = []; n.loud = 0; heard = Date.now(); if (pl) n.out.suspend(); state('on', L.listen); return;
      }
      var r = n.rec; r.b.push(x); r.t += ms1; if (on) { r.sil = 0; r.v += ms1; heard = Date.now(); } else r.sil += ms1;
      if (r.t > 6000 && r.t - r.hum > 8000 && r.sil > 300 && r.sil < 420 && n.hum[2] && !r.pl) { r.hum = r.t; push(n.hum[2], .4); } // «اممم» خفيفة وأنت تحكي، بلا أخذ الدور
      if (r.sil > 850 || r.t > 45000) cut();
    }
    function back(r) { var n = N; if (r.pl && r.say) { state('say', L.say); n.out.resume(); } else if (r.pl) { n.out.resume(); state(r.was, r.was === 'think' ? L.think : L.listen); } else if (r.was === 'think') state('think', L.think); else state('on', off ? L.muted : L.listen); }
    function wav(b, rate) { // متوسط العينات يكفي للكلام: 16 كيلوهرتز
      var len = b.reduce(function (s, k) { return s + k.length; }, 0), a = new Float32Array(len), p = 0; b.forEach(function (k) { a.set(k, p); p += k.length; }); var q = rate / 16000, n = Math.floor(len / q), v = new DataView(new ArrayBuffer(44 + n * 2)), w = function (o1, t) { for (var i = 0; i < t.length; i++) v.setUint8(o1 + i, t.charCodeAt(i)); };
      w(0, 'RIFF'); v.setUint32(4, 36 + n * 2, true); w(8, 'WAVEfmt '); v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, 1, true); v.setUint32(24, 16000, true); v.setUint32(28, 32000, true); v.setUint16(32, 2, true); v.setUint16(34, 16, true); w(36, 'data'); v.setUint32(40, n * 2, true);
      for (var i = 0; i < n; i++) { var f = Math.floor(i * q), t = Math.max(f + 1, Math.floor((i + 1) * q)), s = 0; for (var j = f; j < t && j < len; j++) s += a[j]; s /= t - f; v.setInt16(44 + i * 2, Math.max(-1, Math.min(1, s)) * 32767, true); } return new Blob([v], { type: 'audio/wav' });
    }
    function words(t) { return String(t).replace(/[\u064b-\u0652\u0640]/g, '').toLowerCase().match(/[\u0621-\u064aa-z0-9]+/g) || []; }
    function same(t, said) { var a = words(t), b = words(said); return a.length > 1 && a.filter(function (k) { return b.indexOf(k) > -1; }).length / a.length > .7; }
    function cut() { // كلامك قد يأتي على دفعات بينها سكوت: تُجمع في سؤال واحد إن أكملت قبل أن يبدأ الرد
      var n = N, r = n.rec; n.rec = null; n.pre = []; if (r.v < 240) return n.held && !n.busy ? go(n) : back(r); var t0 = Date.now(), a = wav(r.b, n.io.sampleRate); r.b = null; n.busy++; if (!r.pl && r.was !== 'think') { state('on', L.hear); if (!n.w) { n.w = line('u', '…'); n.w.done = 1; n.w.wait = 1; } }
      n.q = n.q.then(function () { if (N !== n || dead) return; return o.post({ task: 'voice_hear', voice: vp, before: (T.filter(function (k) { return k.r === 'a'; }).pop() || { t: '' }).t.slice(-300), audio: a }).catch(function () { return { error: L.err }; }).then(function (d) {
        if (N !== n || dead) return; n.busy--; if (d.code) { gone(n); return sink(d.code === 'down' ? L.orDown : L.orQuota); } if (d.stop) { gone(n); return finish(d.error); } if (d.error) note(d.error);
        var t = String(d.text || '').trim(); if (t && r.say && same(t, r.say)) { t = ''; if (++n.echo > 1) n.ear = false; } // سمع نفسه: يكمل كلامه، وبعد مرتين تبقى المقاطعة بالضغط
        if (t) { if (r.pl || r.was === 'think') drop(); if (!n.w) { n.w = line('u', t); n.w.done = 1; n.w.wait = 1; } n.held = n.held ? n.held + ' ' + t : t; n.w.t = n.held; n.w.b.textContent = n.held; lg.scrollTop = lg.scrollHeight; n.t0 = t0; }
        if (n.rec || n.busy) return; if (n.held) go(n); else { gone(n); back(r); }
      }); });
    }
    function gone(n) { if (n.w && !n.held) { n.w.el.remove(); T.splice(T.indexOf(n.w), 1); } if (n.w) n.w.wait = 0; n.w = null; }
    function go(n) { var t = n.held; n.held = ''; n.w.wait = 0; n.w = null; answer(t, n.t0); }
    function answer(q, t0) {
      var k = ++talkN, n = N; note(L.orCost); state('think', L.think); n.ask = true; var hm = setTimeout(function () { if (!dead && k === talkN && mode === 'think' && N === n && !n.rec) { var h = n.hum[n.hn++ % 2] || n.hum[0]; if (h) push(h); } }, Math.max(150, 1100 - (Date.now() - t0)));
      ask(q).catch(function () { return { error: L.err }; }).then(function (d) { clearTimeout(hm); if (k === talkN) n.ask = false; (function w() { if (dead || k !== talkN || N !== n) return; if (n.rec || n.busy) return setTimeout(w, 100); speak(plain(d.error || d.text) || L.err, k); })(); });
    }
    function speak(t, k) {
      var n = N, ab = n.ab = window.AbortController ? new AbortController() : null, z = null, odd = null, any = false, show = function () { if (z) return; z = line('a', t); z.done = 1; n.said = t; flush(); state('say', n.ear ? L.say : L.saytap); };
      var fail = function (why) { if (dead || k !== talkN || N !== n) return; show(); if (any) return done(); sink(why); talkN = k = talkN + 1; state('say', L.saytap); if (rec) { var r = rec; rec = null; r.onend = r.onresult = r.onerror = null; try { r.abort(); } catch (e) {} } say(t, false, function () { if (!dead && k === talkN) listen(); }); };
      var done = function () { n.ab = null; (function w() { if (dead || k !== talkN || N !== n) return; if (playing() || n.out.state === 'suspended' || n.rec || n.busy) return setTimeout(w, 120); n.said = ''; heard = Date.now(); state('on', off ? L.muted : L.listen); })(); };
      o.raw({ task: 'voice_say', text: t.slice(0, 1200), voice: vp }, ab && ab.signal).then(function (r) {
        if (!r.ok || !/octet/.test(r.headers.get('content-type') || '')) return r.json().catch(function () { return {}; }).then(function (d) { if (d.stop) { show(); return finish(d.error); } fail(d.code === 'quota' || d.code === 'access' ? L.orQuota : L.orDown); });
        var take = function (u) { if (dead || k !== talkN || N !== n) return; if (odd !== null) { var j = new Uint8Array(u.length + 1); j[0] = odd; j.set(u, 1); u = j; odd = null; } if (u.length % 2) odd = u[u.length - 1]; var e = u.length & ~1; if (!e) return; any = true; show(); push(pcm(u, e)); };
        if (!r.body || !r.body.getReader) return r.arrayBuffer().then(function (b) { take(new Uint8Array(b)); any ? done() : fail(L.orDown); });
        var g1 = r.body.getReader(); return (function nx() { return g1.read().then(function (c) { if (k !== talkN || N !== n) { g1.cancel().catch(function () {}); return; } if (c.done) return any ? done() : fail(L.orDown); take(c.value); return nx(); }); })();
      }).catch(function (e) { if (e && e.name === 'AbortError') return; fail(L.orDown); });
    }

    /* ---- الأزرار والإغلاق ---- */
    function label() { sw.hidden = false; if (W._s) W._s.hidden = true; sw.textContent = L.lang + ': ' + (lang === 'ar' ? 'العربية' : 'English'); }
    sw.onclick = function () { lang = lang === 'ar' ? 'en' : 'ar'; put('vc-lang', lang); label(); if (rec) { var r = rec; rec = null; r.onend = r.onresult = r.onerror = null; try { r.abort(); } catch (e) {} setTimeout(listen, 250); } };
    mu.setAttribute('aria-pressed', 'false'); mu.onclick = function () { off = !off; mu.textContent = off ? L.unmute : L.mute; mu.setAttribute('aria-pressed', off); if (ms) ms.getAudioTracks().forEach(function (k) { k.enabled = !off; }); send({ type: off ? 'session.input_audio.mute' : 'session.input_audio.unmute' }); if ((live || N) && mode === 'on') state('on', off ? L.muted : L.listen); };
    cd.onclick = function () { close(); };
    function stopAll() { clearInterval(beat); clearTimeout(got.t); cancelAnimationFrame(raf); hush(); if (rec) { try { rec.abort(); } catch (e) {} } quiet(); hang(); if (ac) ac.close().catch(function () {}); if (mode === 'think') o.abort(); document.removeEventListener('visibilitychange', vis); removeEventListener('pagehide', close); }
    function finish(t) { if (dead) return; dead = true; stopAll(); flush(true); mode = 'idle'; dead = false; draw(0); dead = true; st.textContent = t || L.lost; ob.disabled = true; mu.hidden = sw.hidden = true; if (W._s) W._s.hidden = true; x.focus(); }
    function close() { if (!cur) return; cur = null; if (!dead) { dead = true; stopAll(); flush(true); } W.remove(); o.log(T.filter(function (k) { return k.t.trim() && !k.wait; }).map(function (k) { return { r: k.r, t: k.t.trim() }; })); acts.forEach(o.card); o.back(); }
    function vis() { if (document.hidden) finish(L.lost); } // الصفحة المخفية لا تُبقي ميكروفونًا ولا محاسبة
    document.addEventListener('visibilitychange', vis); addEventListener('pagehide', close);
    W.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } else if (e.key === 'Tab') { var b = [ob, lg, cd, mu, sw, W._s, x].filter(function (k) { return k && !k.hidden && !k.disabled; }), i = b.indexOf(document.activeElement) + (e.shiftKey ? -1 : 1); e.preventDefault(); b[(i + b.length) % b.length].focus(); } });
    x.onclick = close; cur = { close: close }; x.focus();
    if (L.live && window.RTCPeerConnection && navigator.mediaDevices) { voicePick(['yomna', 'nader'], 'vc-voice'); call(); } else if (L.or && o.raw && navigator.mediaDevices && (window.AudioContext || window.webkitAudioContext)) { voicePick(['f', 'm'], 'vc-vo'); natural(); } else basic('');

    function voicePick(l, key) { var s = mk('select', 'vc-v'); s.setAttribute('aria-label', L.voice); l.forEach(function (k) { var p = mk('option', '', L[k]); p.value = k; s.appendChild(p); }); s.value = get(key) || l[0]; if (!s.value) s.value = l[0]; s.onchange = function () { put(key, s.value); if (N) { vp = s.value; N.hum = []; hums(); } else if (live || pc) { close(); open(o); } }; sw.hidden = true; bar.insertBefore(s, x); W._s = s; }
  }
  window.VoiceCall = { open: open, close: function () { if (cur) cur.close(); } };
})();
