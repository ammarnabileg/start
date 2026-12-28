/* مشاهد الصفحة الرئيسية ثلاثية الأبعاد (WebGL 2، بلا مكتبات ولا صور).
   الأسلوب مبني على «صَقْل» (Pythonation, MIT). الهندسة تُبنى من tools/saql.
   - خريطة المنافسات: ارتفاع كل عمود من عدد المنافسات المفتوحة فعلًا في الدولة
   - منظومة الأقسام: ستة أقسام حول الشركة
   عند تعذر WebGL 2 تبقى الخريطة المسطحة والرسم الثابت. */
(function () {
  var S = window.HOME3D, reduce = matchMedia('(prefers-reduced-motion: reduce)').matches, EN = document.documentElement.lang === 'en';
  var isDark = function () { return document.documentElement.classList.contains('dark'); };
  var hex = function (c) { return [(c >> 16 & 255) / 255, (c >> 8 & 255) / 255, (c & 255) / 255].map(function (v) { return Math.pow(v, 2.2); }); };
  var clamp = function (v, a, b) { return v < a ? a : v > b ? b : v; }, ease = function (t) { t = clamp(t, 0, 1); return 1 - Math.pow(1 - t, 3); };
  function bytes(s) { var b = atob(s), a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return a; }

  /* ---------- المحرّك ---------- */
  function Engine(cv) {
    var gl = cv.getContext('webgl2', { alpha: true, antialias: true, powerPreference: 'low-power', failIfMajorPerformanceCaveat: !window.SOFT3D }); if (!gl) throw Error('no webgl2');
    var H = '#version 300 es\nprecision highp float;precision highp sampler2DShadow;\n';
    function prog(v, f) { var p = gl.createProgram(); [[gl.VERTEX_SHADER, v], [gl.FRAGMENT_SHADER, f]].forEach(function (x) { var s = gl.createShader(x[0]); gl.shaderSource(s, H + x[1]); gl.compileShader(s); if (!gl.getShaderParameter(s, gl.COMPILE_STATUS)) throw Error(gl.getShaderInfoLog(s)); gl.attachShader(p, s); gl.deleteShader(s); }); gl.linkProgram(p); if (!gl.getProgramParameter(p, gl.LINK_STATUS)) throw Error('link');
      var u = {}, n = gl.getProgramParameter(p, gl.ACTIVE_UNIFORMS); for (var i = 0; i < n; i++) { var q = gl.getActiveUniform(p, i).name; u[q] = gl.getUniformLocation(p, q); } return { p: p, u: u }; }
    var POS = 'layout(location=0) in vec3 a;layout(location=1) in vec3 n;layout(location=2) in vec3 c;uniform vec3 off,half_;uniform float r,ry;vec3 tw(vec3 v){float s=sin(ry),k=cos(ry);return vec3(v.x*k+v.z*s,v.y,v.z*k-v.x*s);}vec3 wp(){return tw(a+n*r+c*half_)+off;}\n';
    var LIT = 'uniform vec3 lx,ly,lz;uniform float ext;vec3 ls(vec3 p){return vec3(dot(p,lx),dot(p,ly),-dot(p,lz))/ext*.5+.5;}\n';
    var main = prog(POS + LIT + 'uniform float yaw,pitch,dist,asp,foc;out vec3 N,V,L;out float Y;void main(){vec3 w=wp();Y=w.y;L=ls(w+tw(n)*.012);float s=sin(yaw),k=cos(yaw),u=sin(pitch),q=cos(pitch);mat3 A=mat3(k,0,-s, 0,1,0, s,0,k),B=mat3(1,0,0, 0,q,u, 0,-u,q);vec3 e=B*(A*w);N=tw(n);V=transpose(A)*(transpose(B)*(vec3(0,0,dist)-e));float d=dist-e.z;gl_Position=vec4(foc*e.x/asp,foc*e.y,1.002*d-.2002,d);}',
      'in vec3 N,V,L;in float Y;out vec4 o;uniform vec3 base,top,lz,glowC;uniform float rough,glow,y0,y1,ground,amb;uniform sampler2DShadow sm;float sh(){if(any(lessThan(L,vec3(.004)))||any(greaterThan(L,vec3(.996))))return 1.;float s=0.;for(int j=-1;j<=1;j++)for(int i=-1;i<=1;i++)s+=texture(sm,vec3(L.xy+vec2(i,j)*1.6/1024.,L.z-.0025));return s/9.;}\n'
      + 'void main(){float vis=sh();if(ground>0.){float d=(1.-vis)*ground;if(d<.01)discard;o=vec4(vec3(0.,.09,.05)*d,d);return;}vec3 n=normalize(N),v=normalize(V),r=reflect(-v,n);vec3 al=mix(base,top,smoothstep(y0,y1,Y));float k=max(0.,dot(n,lz)),nv=max(0.,dot(n,v));float soft=amb+.13*n.y+.07*n.x;vec3 c=al*(soft+.86*k*(.25+.75*vis));float g=pow(max(0.,dot(r,lz)),4.+90.*(1.-rough)*(1.-rough))*vis,e=pow(1.-nv,4.);c+=vec3(1.)*(g*(1.-rough)*.85+e*.12*(1.-rough*.5));c+=glowC*glow*(.35+.65*e+.25*n.y);c=c/(1.+.18*c);o=vec4(pow(clamp(c,0.,1.),vec3(1./2.2)),1.);}');
    var dep = prog(POS + LIT + 'void main(){gl_Position=vec4(ls(wp())*2.-1.,1.);}', 'void main(){}');
    var SZ = 1024, tex = gl.createTexture(), fb = gl.createFramebuffer(); gl.bindTexture(gl.TEXTURE_2D, tex); gl.texStorage2D(gl.TEXTURE_2D, 1, gl.DEPTH_COMPONENT24, SZ, SZ);
    [[gl.TEXTURE_MIN_FILTER, gl.LINEAR], [gl.TEXTURE_MAG_FILTER, gl.LINEAR], [gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE], [gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE], [gl.TEXTURE_COMPARE_MODE, gl.COMPARE_REF_TO_TEXTURE], [gl.TEXTURE_COMPARE_FUNC, gl.LEQUAL]].forEach(function (x) { gl.texParameteri(gl.TEXTURE_2D, x[0], x[1]); });
    gl.bindFramebuffer(gl.FRAMEBUFFER, fb); gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.DEPTH_ATTACHMENT, gl.TEXTURE_2D, tex, 0); gl.drawBuffers([gl.NONE]); gl.readBuffer(gl.NONE); gl.bindFramebuffer(gl.FRAMEBUFFER, null);
    var lz = [-.45, 1, .5], m = Math.hypot(lz[0], lz[1], lz[2]); lz = lz.map(function (v) { return v / m; }); var lx = [lz[2], 0, -lz[0]]; m = Math.hypot(lx[0], lx[2]); lx = lx.map(function (v) { return v / m; }); var ly = [lz[1] * lx[2] - lz[2] * lx[1], lz[2] * lx[0] - lz[0] * lx[2], lz[0] * lx[1] - lz[1] * lx[0]];
    function vao(fn) { var v = gl.createVertexArray(); gl.bindVertexArray(v); fn(); gl.bindVertexArray(null); return v; }
    function buf(t, d) { gl.bindBuffer(t, gl.createBuffer()); gl.bufferData(t, d, gl.STATIC_DRAW); }
    this.mesh = function (f32, idx) { return { v: vao(function () { buf(gl.ARRAY_BUFFER, new Float32Array(f32)); buf(gl.ELEMENT_ARRAY_BUFFER, new Uint16Array(idx)); [0, 1].forEach(function (i) { gl.enableVertexAttribArray(i); gl.vertexAttribPointer(i, 3, gl.FLOAT, false, 24, i * 12); }); }), n: idx.length }; };
    var bi = bytes(S.box[1]); this.box = { v: vao(function () { buf(gl.ARRAY_BUFFER, bytes(S.box[0])); buf(gl.ELEMENT_ARRAY_BUFFER, bi); [1, 2].forEach(function (i) { gl.enableVertexAttribArray(i); gl.vertexAttribPointer(i, 3, gl.BYTE, true, 6, (i - 1) * 3); }); }), n: bi.length / 2 };
    this.plane = this.mesh([-30, 0, -30, 0, 1, 0, 30, 0, -30, 0, 1, 0, 30, 0, 30, 0, 1, 0, -30, 0, 30, 0, 1, 0], [0, 1, 2, 0, 2, 3]);
    function put(u, o) { gl.uniform3fv(u.off, o.off || [0, 0, 0]); gl.uniform3fv(u.half_, o.half || [0, 0, 0]); gl.uniform1f(u.r, o.r || 0); gl.uniform1f(u.ry, o.ry || 0); }
    this.size = function () { var d = Math.min(cv.clientWidth < 640 ? 1.75 : 2, devicePixelRatio || 1), w = Math.max(1, Math.round(cv.clientWidth * d)), h = Math.max(1, Math.round(cv.clientHeight * d)); if (cv.width !== w || cv.height !== h) { cv.width = w; cv.height = h; } return w / h; };
    this.draw = function (list, cam, ext, ground, groundY) {
      var asp = this.size(); gl.enable(gl.DEPTH_TEST); gl.disable(gl.BLEND);
      gl.bindFramebuffer(gl.FRAMEBUFFER, fb); gl.viewport(0, 0, SZ, SZ); gl.clear(gl.DEPTH_BUFFER_BIT); gl.useProgram(dep.p); gl.uniform3fv(dep.u.lx, lx); gl.uniform3fv(dep.u.ly, ly); gl.uniform3fv(dep.u.lz, lz); gl.uniform1f(dep.u.ext, ext); gl.enable(gl.POLYGON_OFFSET_FILL); gl.polygonOffset(1.5, 2);
      list.forEach(function (o) { if (o.noShadow) return; put(dep.u, o); gl.bindVertexArray(o.m.v); gl.drawElements(gl.TRIANGLES, o.m.n, gl.UNSIGNED_SHORT, 0); }); gl.disable(gl.POLYGON_OFFSET_FILL);
      gl.bindFramebuffer(gl.FRAMEBUFFER, null); gl.viewport(0, 0, cv.width, cv.height); gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT); var u = main.u; gl.useProgram(main.p); gl.bindTexture(gl.TEXTURE_2D, tex); gl.uniform1i(u.sm, 0);
      gl.uniform3fv(u.lx, lx); gl.uniform3fv(u.ly, ly); gl.uniform3fv(u.lz, lz); gl.uniform1f(u.ext, ext); gl.uniform1f(u.yaw, cam.yaw); gl.uniform1f(u.pitch, cam.pitch); gl.uniform1f(u.dist, cam.dist); gl.uniform1f(u.asp, asp); gl.uniform1f(u.foc, 2.6); gl.uniform1f(u.amb, cam.amb); gl.uniform1f(u.ground, 0);
      list.forEach(function (o) { put(u, o); gl.uniform3fv(u.base, o.c); gl.uniform3fv(u.top, o.t || o.c); gl.uniform1f(u.y0, o.y0 || 0); gl.uniform1f(u.y1, o.y1 || 1); gl.uniform1f(u.rough, o.rough == null ? .5 : o.rough); gl.uniform1f(u.glow, o.glow || 0); gl.uniform3fv(u.glowC, o.gc || o.c); gl.bindVertexArray(o.m.v); gl.drawElements(gl.TRIANGLES, o.m.n, gl.UNSIGNED_SHORT, 0); });
      gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA); put(u, { off: [0, groundY, 0] }); gl.uniform1f(u.ground, ground); gl.bindVertexArray(this.plane.v); gl.drawElements(gl.TRIANGLES, 6, gl.UNSIGNED_SHORT, 0); gl.bindVertexArray(null);
    };
    // نقطة في المشهد إلى موضع على الشاشة، والعكس على مستوى أفقي
    this.at = function (p, cam) { var s = Math.sin(cam.yaw), k = Math.cos(cam.yaw), x = p[0] * k + p[2] * s, z = p[2] * k - p[0] * s, u = Math.sin(cam.pitch), q = Math.cos(cam.pitch), y = p[1] * q - z * u, zz = p[1] * u + z * q, d = cam.dist - zz, h = cv.clientHeight / 2; return [cv.clientWidth / 2 + 2.6 * x / d * h, h - 2.6 * y / d * h, d]; };
    this.pick = function (px, py, y0, cam) { var h = cv.clientHeight / 2, dx = (px - cv.clientWidth / 2) / h / 2.6, dy = -(py - h) / h / 2.6, u = Math.sin(cam.pitch), q = Math.cos(cam.pitch), s = Math.sin(cam.yaw), k = Math.cos(cam.yaw);
      var inv = function (v) { var y = v[1] * q + v[2] * u, z = v[2] * q - v[1] * u; return [v[0] * k - z * s, y, z * k + v[0] * s]; }, o = inv([0, 0, cam.dist]), d = inv([dx, dy, -1]); if (Math.abs(d[1]) < 1e-5) return null; var t = (y0 - o[1]) / d[1]; return t > 0 ? [o[0] + d[0] * t, o[2] + d[2] * t] : null; };
    this.free = function () { var x = gl.getExtension('WEBGL_lose_context'); if (x) x.loseContext(); };
    this.lost = function (fn) { cv.addEventListener('webglcontextlost', function (e) { e.preventDefault(); fn(); }); };
  }
  // حلقة رسم تعمل فقط أثناء الحركة وعند ظهور المشهد
  function Loop(el, step, gone) { var on = false, seen = false, last = 0, nf = 0, sum = 0, self = this; self.slow = false; function f(now) { if (!el.isConnected) { self.dead = true; on = false; return gone && gone(); } if (nf < 24 && ++nf > 4) { sum += now - last; if (nf === 24 && sum / 20 > 75) self.slow = true; } var dt = Math.min(.05, (now - last) / 1000 || .016); last = now; if (!seen || document.hidden) { on = false; return; } if (step(now / 1000, dt)) requestAnimationFrame(f); else on = false; }
    this.go = function () { if (!on && seen && !self.dead) { on = true; last = performance.now(); requestAnimationFrame(f); } }; this.seen = function () { return seen; };
    new IntersectionObserver(function (es) { seen = es[es.length - 1].isIntersecting; self.go(); }, { rootMargin: '80px' }).observe(el); document.addEventListener('visibilitychange', this.go); addEventListener('resize', this.go); if (window.ResizeObserver) new ResizeObserver(this.go).observe(el); new MutationObserver(this.go).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] }); }
  function near(a, b, k) { var d = b - a; return Math.abs(d) < .0008 ? b : a + d * k; }

  /* ---------- 1) خريطة المنافسات ---------- */
  function flat() { var am = document.getElementById('amap'); if (am && !am.dataset.arabMap) { (am.closest('.mx-map') || am.parentNode).hidden = true; return; } ['arab-map-data', 'arab-map'].forEach(function (k) { var u = (document.getElementById('amap') || document.body).getAttribute('data-' + k); if (!u) return; var s = document.createElement('script'); s.src = u; s.async = false; document.head.appendChild(s); }); }
  function map() {
    var cv = document.getElementById('amap'); if (!cv || cv.className === 'amap3') return; var box = cv.parentNode, c3 = document.createElement('canvas'), E;
    try { if (!S || !window.IntersectionObserver) throw 0; c3.className = 'amap3'; E = new Engine(c3); } catch (e) { return flat(); }
    var J = function (a, d) { try { return JSON.parse(cv.getAttribute(a) || '') || d; } catch (e) { return d; } }, CNT = J('data-co', {}), FEED = J('data-feed', []), NM = J('data-names', {}), UNIT = cv.getAttribute('data-u') || '', NEW = cv.getAttribute('data-new') || '', HINT = cv.getAttribute('data-hint') || '';
    var q = 1 / 165, CO = {}, SLAB = .1;
    S.polys.forEach(function (P) { var u = new Uint16Array(bytes(P[1]).buffer), ix = new Uint16Array(bytes(P[2]).buffer), n = u.length / 2, pt = [], V = [], I = [], ar = 0, cx = 0, cy = 0, i;
      for (i = 0; i < n; i++) pt.push([(u[2 * i] / S.q - 500) * q, (u[2 * i + 1] / S.q - 345) * q]);
      for (i = 0; i < n; i++) { var a = pt[i], b = pt[(i + 1) % n], f = a[0] * b[1] - b[0] * a[1]; ar += f; cx += (a[0] + b[0]) * f; cy += (a[1] + b[1]) * f; } ar /= 2;
      var nr = pt.map(function (p, i) { var a = pt[(i + n - 1) % n], b = pt[(i + 1) % n], x = b[1] - a[1], z = -(b[0] - a[0]), l = Math.hypot(x, z) || 1; return [x / l, z / l]; }), small = Math.abs(ar) < .02, g = small ? 0 : .006, bv = small ? .004 : .014;
      // قاعدة، ثم حافة مشطوفة، ثم السطح
      [[g, 0, 0], [g, SLAB - bv, 0], [g, SLAB - bv, 1], [g + bv, SLAB, 1], [g + bv, SLAB, 2]].forEach(function (R) { pt.forEach(function (p, i) { var k = nr[i], up = R[2] === 1 ? .7 : 0; V.push(p[0] - k[0] * R[0], R[1], p[1] - k[1] * R[0]); if (R[2] === 2) V.push(0, 1, 0); else V.push(k[0] * (1 - up * .3), up, k[1] * (1 - up * .3)); }); });
      [0, 2].forEach(function (r) { for (var i = 0; i < n; i++) { var j = (i + 1) % n, a = r * n + i, b = r * n + j; I.push(a, b, a + n, a + n, b, b + n); } }); for (i = 0; i < ix.length; i++) I.push(ix[i] + 4 * n);
      var c = CO[P[0]] = CO[P[0]] || { c: P[0], ms: [], ps: [], a: 0, all: 0 }; c.ms.push(E.mesh(V, I)); c.ps.push(pt); c.all += Math.abs(ar); if (Math.abs(ar) > c.a) { c.a = Math.abs(ar); c.m = [cx / (6 * ar), cy / (6 * ar)]; } });
    var L = Object.keys(CO).map(function (k) { var c = CO[k]; c.n = +CNT[k] || 0; c.name = NM[k] || k; c.lift = c.glow = c.h = c.on = 0; c.d = Math.hypot(c.m[0] - .9, c.m[1]); c.w = clamp(Math.sqrt(c.all) * .06, .026, .072); return c; });
    var max = Math.max.apply(null, L.map(function (c) { return c.n; }).concat([1])); L.forEach(function (c) { c.H = c.n ? .12 + 1.2 * Math.sqrt(c.n / max) : 0; });
    var ranked = L.filter(function (c) { return c.n; }).sort(function (a, b) { return b.n - a.n; });
    cv.replaceWith(c3); c3.id = 'amap'; ['title', 'aria-label'].forEach(function (a) { c3.setAttribute(a, cv.getAttribute(a) || ''); }); c3.removeAttribute('title'); c3.tabIndex = 0; c3.setAttribute('role', 'application'); c3.setAttribute('aria-describedby', 'amap-hint'); box.classList.add('is3d');
    var tip = document.createElement('div'); tip.className = 'm3-tip'; tip.setAttribute('aria-live', 'off'); tip.innerHTML = '<b dir="auto"></b><span></span><em></em>'; box.appendChild(tip);
    var hint = document.createElement('p'); hint.id = 'amap-hint'; hint.className = 'm3-hint'; hint.textContent = HINT; box.appendChild(hint);
    var tags = ranked.slice(0, 5).map(function (c) { var d = document.createElement('div'); d.className = 'm3-tag'; d.setAttribute('aria-hidden', 'true'); d.innerHTML = '<b></b><span></span>'; d.firstChild.textContent = c.name; d.lastChild.textContent = c.n.toLocaleString('en-US'); box.appendChild(d); return { c: c, el: d }; });
    var Y0 = -.12, cam = { yaw: Y0, pitch: .8, dist: 8, amb: .5 }, goal = { yaw: Y0, pitch: .8 }, t0 = 0, hov = null, pin = null, live = null, fi = 0, drag = null, touched = false, vel = 0, fr = 0;
    function shown(c) { return c.name + (c.n ? ': ' + c.n.toLocaleString('en-US') + ' ' + UNIT : ''); }
    function at(e) { var r = c3.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; }
    function inside(s, x, y) { var r = false; for (var i = 0, j = s.length - 1; i < s.length; j = i++) if ((s[i][1] > y) !== (s[j][1] > y) && x < (s[j][0] - s[i][0]) * (y - s[i][1]) / (s[j][1] - s[i][1]) + s[i][0]) r = !r; return r; }
    function hit(p) { var best = null, bd = 1e9; L.forEach(function (c) { if (!c.h) return; var a = E.at([c.m[0], SLAB, c.m[1]], cam), b = E.at([c.m[0], SLAB + c.h, c.m[1]], cam); if (p[1] <= a[1] + 4 && p[1] >= b[1] - 8 && Math.abs(p[0] - (a[0] + b[0]) / 2) < 11 && a[2] < bd) { bd = a[2]; best = c; } }); if (best) return best;
      var g = E.pick(p[0], p[1], SLAB, cam); if (!g) return null; L.some(function (c) { if (c.ps.some(function (s) { return inside(s, g[0], g[1]); })) { best = c; return true; } }); if (best) return best;
      L.forEach(function (c) { if (c.all > .05) return; var d = Math.hypot(c.m[0] - g[0], c.m[1] - g[1]); if (d < .09 && d < bd) { bd = d; best = c; } }); return best; }
    var loop = new Loop(box, function (t, dt) {
      if (loop.slow) { touched = true; fi = 99; } if (!t0) t0 = t; var T = reduce ? 99 : t - t0, busy = T < 3.4, dk = isDark(), k = 1 - Math.exp(-dt * 9), asp = E.size();
      cam.dist = Math.max(3.25 * 2.6 / asp, 6.1); cam.amb = dk ? .42 : .56;
      if (!touched && !reduce && T < 16) { goal.yaw = Y0 + Math.sin(T * .42) * .2 * Math.min(1, (16 - T) / 3); busy = true; }
      if (!drag && Math.abs(vel) > .02) { goal.yaw = clamp(goal.yaw + vel * dt, -1.1, 1.1); vel *= Math.exp(-dt * 4); busy = true; }
      if (reduce) { cam.yaw = goal.yaw; cam.pitch = goal.pitch; } else { cam.yaw = near(cam.yaw, goal.yaw, k); cam.pitch = near(cam.pitch, goal.pitch, k); } if (cam.yaw !== goal.yaw || cam.pitch !== goal.pitch) busy = true;
      if (!reduce && FEED.length && T > 3.4 && !hov && !pin && (!live || t - live.t > 3.6) && fi < 14) { live = null; for (var g = 0; g < FEED.length && !live; g++) { var f = FEED[fi++ % FEED.length]; if (CO[f[0]]) live = { c: CO[f[0]], title: f[1], t: t }; } } if (live) { busy = true; if (t - live.t > 3.6) live = null; }
      var act = hov || pin || (live && live.c), list = [];
      L.forEach(function (c) { var i = reduce ? 1 : ease((T - c.d * .16) / .9), on = c === act ? 1 : 0; c.on = reduce ? on : near(c.on, on, k); c.h = c.H * (reduce ? 1 : ease((T - .7 - c.d * .2) / 1.3)); if (c.on !== on) busy = true;
        var y = (i - 1) * .5 + c.on * .07; if (i <= .01) return; var b0 = hex(dk ? 0x1B6B45 : 0xBDEBD2), hi = hex(dk ? 0x7FD13B : 0xB9E769), col = b0.map(function (v, j) { return v + (hi[j] - v) * c.on * .85; });
        c.ms.forEach(function (m) { list.push({ m: m, off: [0, y, 0], c: col, rough: .62 }); });
        if (c.h > .02) list.push({ m: E.box, off: [c.m[0], SLAB + y + c.h / 2, c.m[1]], half: [c.w * .72, Math.max(.001, c.h / 2 - c.w * .28), c.w * .72], r: c.w * .28, c: hex(dk ? 0x078A4C : 0x056B3B), t: hex(on ? 0x9BE15D : dk ? 0x2AEE8C : 0x0CD273), y0: SLAB, y1: SLAB + Math.max(.5, c.H), rough: .22, glow: (dk ? .22 : .06) + c.on * .3, gc: hex(0x2AEE8C) }); });
      E.draw(list, cam, 4.4, dk ? .55 : .2, -.03);
      // البطاقات
      var W = box.clientWidth, HH = box.clientHeight, used = [];
      if (act && T > 1.6) { var p = E.at([act.m[0], SLAB + act.h + .1, act.m[1]], cam), tl = act === (live && live.c) && !hov && !pin ? live.title : ''; if (tip._k !== act.c + tl) { tip._k = act.c + tl; tip.children[0].textContent = tl || act.name; tip.children[1].textContent = tl ? act.name : act.n ? act.n.toLocaleString('en-US') + ' ' + UNIT : NONE; tip.children[2].textContent = tl ? NEW : ''; tip._w = tip.offsetWidth; tip._h = tip.offsetHeight; }
        var x = clamp(p[0], tip._w / 2 + 6, W - tip._w / 2 - 6), yy = tl ? HH - (W < 420 ? 46 : 34) : Math.max(tip._h + 4, p[1] - 8); tip.style.transform = 'translate(' + (x - tip._w / 2).toFixed(1) + 'px,' + (yy - tip._h).toFixed(1) + 'px)'; tip.classList.add('on'); used.push([x - tip._w / 2 - 4, yy - tip._h - 4, x + tip._w / 2 + 4, yy + 4]); } else tip.classList.remove('on');
      tags.forEach(function (g) { var p = E.at([g.c.m[0], SLAB + g.c.h + .05, g.c.m[1]], cam); if (!g.w) { g.w = g.el.offsetWidth; g.h = g.el.offsetHeight; } var r = [p[0] - g.w / 2, p[1] - g.h - 2, p[0] + g.w / 2, p[1] - 2], ok = T > 2.2 && g.c !== act && r[0] > 0 && r[2] < W && r[1] > 0 && !used.some(function (u) { return r[0] < u[2] && r[2] > u[0] && r[1] < u[3] && r[3] > u[1]; }); g.el.classList.toggle('on', ok); if (ok) { used.push(r); } g.el.style.transform = 'translate(' + r[0].toFixed(1) + 'px,' + r[1].toFixed(1) + 'px)'; });
      c3.dataset.frames = ++fr; return busy && !reduce;
    }, function () { E.dead = true; E.free(); });
    var NONE = cv.getAttribute('data-none') || '';
    c3.addEventListener('pointerdown', function (e) { if (e.button) return; drag = { p: at(e), y: goal.yaw, q: goal.pitch, m: 0, id: e.pointerId, lx: e.clientX, lt: performance.now() }; vel = 0; });
    c3.addEventListener('pointermove', function (e) { var p = at(e); if (drag && drag.id === e.pointerId) { var dx = p[0] - drag.p[0], dy = p[1] - drag.p[1]; if (!drag.m && Math.hypot(dx, dy) > 5) { drag.m = 1; touched = true; try { c3.setPointerCapture(e.pointerId); } catch (x) {} c3.classList.add('drag'); } if (drag.m) { var n = performance.now(); vel = reduce ? 0 : clamp((e.clientX - drag.lx) / Math.max(8, n - drag.lt) * 3.2, -2.5, 2.5); drag.lx = e.clientX; drag.lt = n; goal.yaw = clamp(drag.y + dx * .006, -1.1, 1.1); if (e.pointerType === 'mouse') goal.pitch = clamp(drag.q + dy * .004, .45, 1.35); hov = null; loop.go(); return; } }
      if (e.pointerType === 'mouse') { var h = hit(p); if (h !== hov) { hov = h; loop.go(); } c3.classList.toggle('hot', !!h); } });
    function up(e) { if (!drag) return; var m = drag.m; drag = null; c3.classList.remove('drag'); if (!m && e.type === 'pointerup') { var h = hit(at(e)), ev; if (h) { ev = new CustomEvent('m3:pick', { bubbles: true, cancelable: true, detail: h.c }); if (!box.dispatchEvent(ev)) { loop.go(); return; } } pin = h && h !== pin ? h : null; touched = true; if (e.pointerType !== 'mouse') hov = null; } loop.go(); }
    c3.addEventListener('pointerup', up); c3.addEventListener('pointercancel', up); c3.addEventListener('pointerleave', function () { hov = null; loop.go(); }); c3.addEventListener('dblclick', function () { goal.yaw = Y0; goal.pitch = .8; vel = 0; pin = null; loop.go(); });
    c3.addEventListener('keydown', function (e) { var K = e.key, d = { ArrowLeft: [-.15, 0], ArrowRight: [.15, 0], ArrowUp: [0, .1], ArrowDown: [0, -.1] }[K]; if (d) { goal.yaw = clamp(goal.yaw + d[0], -1.1, 1.1); goal.pitch = clamp(goal.pitch + d[1], .45, 1.35); } else if (K === ' ' || K === 'Enter') { if (!ranked.length) return; pin = ranked[(ranked.indexOf(pin) + 1) % ranked.length]; tip.setAttribute('aria-live', 'polite'); } else if (K === 'Home' || K === 'Escape') { goal.yaw = Y0; goal.pitch = .8; pin = null; } else return; e.preventDefault(); touched = true; loop.go(); });
    E.lost(function () { if (E.dead) return; loop.dead = true; [tip, hint].concat(tags.map(function (g) { return g.el; })).forEach(function (x) { x.remove(); }); box.classList.remove('is3d'); c3.replaceWith(cv); flat(); });
  }
  map(); window.home3dMap = map;

  /* ---------- 2) ستة أقسام حول الشركة ---------- */
  (function () {
    var root = document.getElementById('hub3'); if (!root || !S || !window.IntersectionObserver) return; var cv = root.querySelector('canvas'), its = [].slice.call(root.querySelectorAll('.h3-i')), mid = root.querySelector('.h3-c'), n = its.length, E; if (!n) return;
    root.hidden = false; try { E = new Engine(cv); } catch (e) { root.hidden = true; return; } root.parentNode.classList.add('is3d');
    var rows = [].slice.call(document.querySelectorAll('[data-h3]')), cam = { yaw: 0, pitch: .74, dist: 9, amb: .5 }, ang = 0, goal = 0, cur = 0, steps = 0, next = 0, hold = false, t0 = 0, lift = its.map(function () { return 0; });
    function front(i) { cur = i; var d = (-i * 2 * Math.PI / n - goal) % (2 * Math.PI); if (d > Math.PI) d -= 2 * Math.PI; if (d < -Math.PI) d += 2 * Math.PI; goal += d; loop.go(); }
    var loop = new Loop(root, function (t, dt) {
      if (loop.slow) steps = n; if (!t0) { t0 = t; next = t + 3; } var T = reduce ? 99 : t - t0, dk = isDark(), busy = T < 2.2, k = 1 - Math.exp(-dt * 4.5), asp = E.size(); cam.dist = Math.max(3.55 * 2.6 / asp, 8.2); cam.amb = dk ? .42 : .55;
      if (!reduce && !hold && steps < n && t > next) { next = t + 2.6; steps++; front((cur + 1) % n); } if (!reduce && steps < n) busy = true;
      ang = reduce ? goal : near(ang, goal, k); if (ang !== goal) busy = true;
      var list = [], R = 2.55, a0 = Math.PI / 2, pad = dk ? 0x14593A : 0xDDFCEC, on = hex(dk ? 0x7FD13B : 0xB9E769);
      var ci = reduce ? 1 : ease(T / .8), bob = reduce ? 0 : Math.sin(T * 1.6) * .03 * (steps < n ? 1 : 0);
      list.push({ m: E.box, off: [0, .36 + bob - (1 - ci), 0], half: [.5 * ci, .2 * ci, .5 * ci], r: .2 * ci + .001, ry: ang * .5, c: hex(0x056B3B), t: hex(0x0CD273), y0: 0, y1: .8, rough: .18, glow: dk ? .16 : .04, gc: hex(0x2AEE8C) });
      list.push({ m: E.box, off: [0, -.12, 0], half: [.86 * ci, .02, .86 * ci], r: .06, ry: ang * .5, c: hex(dk ? 0x0E3B27 : 0xBDEBD2), rough: .5 });
      its.forEach(function (el, i) { var a = a0 - (i * 2 * Math.PI / n + ang), q = reduce ? 1 : ease((T - .35 - i * .09) / .8), r = R * (.35 + .65 * q), x = Math.cos(a) * r, z = Math.sin(a) * r; lift[i] = reduce ? +(i === cur) : near(lift[i], +(i === cur), 1 - Math.exp(-dt * 7)); if (lift[i] !== +(i === cur)) busy = true; if (q <= .01) return;
        var y = lift[i] * .3 - .06, c0 = hex(pad), c = c0.map(function (v, j) { return v + (on[j] - v) * lift[i] * .8; });
        list.push({ m: E.box, off: [x, y, z], half: [.42 * q, .06, .42 * q], r: .1, c: c, rough: .35, glow: lift[i] * .12, gc: on });
        list.push({ m: E.box, off: [x * .5, -.1, z * .5], half: [r * .5, .001, .001], r: .022, ry: -a, c: hex(dk ? 0x2AEE8C : 0x5FE0A0), rough: .4, glow: dk ? .2 : 0 });
        if (!reduce && busy) { var u = 1 - ((T * .45 + i / n) % 1), s = .9 + (r - 1.4) * u; list.push({ m: E.box, off: [Math.cos(a) * s, -.06, Math.sin(a) * s], r: .055, c: hex(dk ? 0xD8F2A8 : 0x078A4C), rough: .2, glow: .3, gc: hex(0x2AEE8C) }); }
        var p = E.at([x, y + .16, z], cam); el.style.transform = 'translate(-50%,-50%) translate(' + p[0].toFixed(1) + 'px,' + p[1].toFixed(1) + 'px) scale(' + clamp(cam.dist / p[2], .8, 1.2).toFixed(3) + ')'; el.style.zIndex = 100 - Math.round(p[2] * 8); el.style.opacity = q; el.classList.toggle('on', i === cur); });
      var m = E.at([0, .62 + bob, .1], cam); mid.style.transform = 'translate(-50%,-50%) translate(' + m[0].toFixed(1) + 'px,' + m[1].toFixed(1) + 'px)'; mid.style.opacity = ci; mid.style.zIndex = 100 - Math.round(m[2] * 8);
      rows.forEach(function (r, i) { r.classList.toggle('on', i === cur); });
      E.draw(list, cam, 4.2, dk ? .5 : .16, -.2); return busy && !reduce;
    });
    function take(i) { hold = true; steps = n; front(i); }
    its.concat(rows).forEach(function (el, j) { var i = j % n; el.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse' && rows.indexOf(el) >= 0) take(i); }); el.addEventListener('focus', function () { take(i); }); });
    E.lost(function () { loop.dead = true; root.hidden = true; root.parentNode.classList.remove('is3d'); });
  })();
})();
