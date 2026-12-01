// Simulasi cara kerja di section "Tentang". Tampilan saja: tidak memanggil API atau model.
// Semua teks dari data masuk DOM lewat textContent.

// ═══════════ Data skenario (contoh ilustrasi) ═══════════
const SCENARIOS = [
  {
    key: 'aman', tab: 'Request aman', mode: 'model',
    method: 'GET', req: 'GET /produk?id=5',
    chips: ['url', 'query'],
    risk: 3, decision: 'ALLOWED', status: '200 OK',
    check: 1, // poin checklist yang menyala: log forensik
  },
  {
    key: 'sqli', tab: 'Serangan SQL injection', mode: 'model',
    method: 'GET', req: "GET /produk?id=5' OR 1=1--",
    chips: ['url', 'query'],
    risk: 97, decision: 'BLOCKED', status: '403 Forbidden',
    check: 1,
  },
  {
    key: 'offline', tab: 'Model AI offline', mode: 'heuristic',
    method: 'POST', req: 'POST /komentar  <script>alert(1)</script>', path: '/komentar',
    chips: ['body'], reason: 'tag script pada body',
    risk: null, decision: 'BLOCKED', status: '403 Forbidden',
    check: 0, // poin checklist yang menyala: tetap jalan saat model offline
  },
];

const T = {
  model: (s) => [
    `Pengunjung mengirim ${s.method} ke website Anda.`,
    'Middleware menahan request dan mengirim salinan URL, query, dan body ke jagain.id.',
    '100 pohon Random Forest memberi suara aman atau bahaya.',
    `Keputusan: ${s.decision}. Risiko ${s.risk}%.`,
    s.decision === 'ALLOWED'
      ? `Request diteruskan ke website, pengunjung menerima ${s.status}.`
      : `Request ditolak di middleware, pengunjung menerima ${s.status}. Website tidak tersentuh.`,
  ],
  heuristic: (s) => [
    `Pengunjung mengirim ${s.method} ke ${s.path}.`,
    'Middleware menahan request. Salinan tidak dikirim karena model AI tidak merespons.',
    'jagain.id offline. Middleware beralih ke aturan heuristik.',
    `Aturan heuristik menemukan ${s.reason}: ${s.decision}.`,
    `Request ditolak di middleware, pengunjung menerima ${s.status}. Website tidak tersentuh.`,
  ],
};

const MOVE_MS = 950;
const WAVES = 10, WAVE_MS = 130;
const GAP_MS = 3000;
const LOG_MAX = 3;

// ═══════════ Init ═══════════
const root = document.getElementById('lp-sim');
if (root) init(root);

function init(root) {
  const $ = (id) => document.getElementById(id);
  const stage = $('sim-stage'), lines = $('sim-lines');
  const nodes = { visitor: $('sim-visitor'), mw: $('sim-mw'), site: $('sim-site') };
  const mwSub = $('sim-mw-sub'), siteSub = $('sim-site-sub');
  const ai = $('sim-ai'), status = $('sim-status');
  const chips = [...root.querySelectorAll('[data-chip]')];
  const dotsEl = $('sim-dots'), votesEl = $('sim-votes'), riskEl = $('sim-risk'), riskBar = $('sim-risk-bar');
  const barsEl = [...$('sim-step-bars').children], caption = $('sim-caption');
  const logList = $('sim-log-list');
  const tabsEl = $('sim-tabs'), playBtn = $('sim-play');
  const checks = [...document.querySelectorAll('#tentang .lp-checks li')];
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ── dots ──
  const dots = Array.from({ length: 100 }, () => {
    const d = document.createElement('span');
    d.className = 'sim-dot';
    dotsEl.appendChild(d);
    return d;
  });
  // fixed permutation (37 is coprime with 100): which trees vote "bahaya" is deterministic
  const rank = new Array(100);
  for (let k = 0; k < 100; k++) rank[(k * 37 + 11) % 100] = k;

  // ── tabs ──
  const tabBtns = SCENARIOS.map((sc, i) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'sim-tab';
    b.setAttribute('aria-pressed', 'false');
    b.textContent = sc.tab;
    b.addEventListener('click', () => { userPaused = false; syncPlay(); runLoop(i); });
    tabsEl.appendChild(b);
    return b;
  });

  // ── clock: only advances while visible, in view, and not paused ──
  const CANCEL = Symbol('cancel');
  let userPaused = false, inView = false;
  const running = () => !userPaused && inView && !document.hidden;
  const anims = new Set();
  let now = 0, last = null;

  function frame(ts) {
    requestAnimationFrame(frame);
    const dt = last == null ? 0 : Math.min(ts - last, 100);
    last = ts;
    if (!running()) return;
    now += dt;
    for (const a of [...anims]) {
      const p = a.dur <= 0 ? 1 : Math.min(1, (now - a.start) / a.dur);
      a.fn?.(p);
      if (p >= 1) { anims.delete(a); a.resolve(); }
    }
  }
  if (!reduced) requestAnimationFrame(frame);

  function tween(dur, fn, tok) {
    if (tok.dead) return Promise.reject(CANCEL);
    if (reduced) { fn?.(1); return Promise.resolve(); }
    return new Promise((resolve, reject) => anims.add({ start: now, dur, fn, resolve, reject, tok }));
  }
  const sleep = (ms, tok) => tween(ms, null, tok);
  function cancel(tok) {
    if (!tok) return;
    tok.dead = true;
    for (const a of [...anims]) if (a.tok === tok) { anims.delete(a); a.reject(CANCEL); }
  }

  function syncPlay() {
    playBtn.setAttribute('aria-pressed', String(userPaused));
    playBtn.setAttribute('aria-label', userPaused ? 'Putar simulasi' : 'Jeda simulasi');
  }
  playBtn.addEventListener('click', () => { userPaused = !userPaused; syncPlay(); });
  document.addEventListener('visibilitychange', () => { last = null; });

  // ── geometry (always read from the DOM, so resize is safe) ──
  const rel = (el) => {
    const r = el.getBoundingClientRect(), s = stage.getBoundingClientRect();
    return { x: r.left - s.left + r.width / 2, y: r.top - s.top + r.height / 2 };
  };
  const lane = (key) => () => rel(nodes[key].querySelector('.sim-lane'));
  const aiPort = () => {
    const r = ai.getBoundingClientRect(), s = stage.getBoundingClientRect();
    return { x: lane('mw')().x, y: r.top - s.top + 18 };
  };
  const bezier = (x1, y1, x2, y2) => {
    const cx = 3 * x1, bx = 3 * (x2 - x1) - cx, ax = 1 - cx - bx;
    const cy = 3 * y1, by = 3 * (y2 - y1) - cy, ay = 1 - cy - by;
    const X = (t) => ((ax * t + bx) * t + cx) * t;
    const Y = (t) => ((ay * t + by) * t + cy) * t;
    const dX = (t) => (3 * ax * t + 2 * bx) * t + cx;
    return (x) => {
      if (x <= 0) return 0;
      if (x >= 1) return 1;
      let t = x;
      for (let i = 0; i < 8; i++) {
        const e = X(t) - x;
        if (Math.abs(e) < 1e-5) break;
        const d = dX(t);
        if (Math.abs(d) < 1e-6) break;
        t -= e / d;
      }
      return Y(t);
    };
  };
  const ease = bezier(0.22, 0.8, 0.24, 1);

  const svgNS = 'http://www.w3.org/2000/svg';
  function drawLines() {
    lines.replaceChildren();
    const s = stage.getBoundingClientRect();
    const box = (el) => { const r = el.getBoundingClientRect(); return { l: r.left - s.left, r: r.right - s.left, t: r.top - s.top, b: r.bottom - s.top }; };
    const add = (x1, y1, x2, y2) => {
      const ln = document.createElementNS(svgNS, 'line');
      ln.setAttribute('x1', x1); ln.setAttribute('y1', y1);
      ln.setAttribute('x2', x2); ln.setAttribute('y2', y2);
      lines.appendChild(ln);
    };
    const v = box(nodes.visitor), m = box(nodes.mw), w = box(nodes.site), a = box(ai);
    const y = lane('mw')().y, mx = (m.l + m.r) / 2;
    add(v.r, y, m.l, y);
    add(m.r, y, w.l, y);
    add(mx, m.b, mx, a.t);
  }

  // ── packets ──
  const packets = new Set();
  const place = (p) => { const { x, y } = p.getPos(); p.el.style.transform = `translate(${x}px, ${y}px)`; };
  function makePacket(text, cls, getPos) {
    const el = document.createElement('div');
    el.className = 'sim-pkt';
    const pill = document.createElement('span');
    pill.className = `sim-pkt-pill ${cls}`;
    pill.textContent = text;
    el.appendChild(pill);
    stage.appendChild(el);
    const p = { el, pill, getPos };
    packets.add(p);
    place(p);
    return p;
  }
  async function move(p, toFn, tok, dur = MOVE_MS) {
    const from = p.getPos;
    await tween(dur, (t) => {
      const e = ease(t), a = from(), b = toFn();
      p.getPos = () => ({ x: a.x + (b.x - a.x) * e, y: a.y + (b.y - a.y) * e });
      place(p);
    }, tok);
    p.getPos = toFn;
    place(p);
  }
  const drop = (p) => { p.el.remove(); packets.delete(p); };

  function relayout() { drawLines(); packets.forEach(place); }
  new ResizeObserver(relayout).observe(stage);

  // ── state helpers ──
  function setStatus(text, kind) {
    status.textContent = text;
    status.className = `sim-pill${kind ? ` is-${kind}` : ''}`;
  }
  function setStep(n, text) {
    barsEl.forEach((b, i) => { b.classList.toggle('is-done', i < n - 1); b.classList.toggle('is-active', i === n - 1); });
    caption.textContent = text;
  }
  function setScore(bad, filled) {
    votesEl.textContent = `Suara pohon: ${filled - bad} aman · ${bad} bahaya`;
    riskEl.textContent = `${bad}%`;
    riskBar.style.width = `${bad}%`;
  }
  function clearVisuals() {
    packets.forEach((p) => p.el.remove());
    packets.clear();
    dots.forEach((d) => { d.className = 'sim-dot'; });
    chips.forEach((c) => c.classList.remove('is-on'));
    ai.classList.remove('is-offline', 'is-allowed', 'is-blocked');
    nodes.mw.className = 'sim-node';
    nodes.site.className = 'sim-node';
    mwSub.textContent = '';
    siteSub.textContent = '';
    checks.forEach((c) => c.classList.remove('is-lit'));
    setStatus('siap', '');
    setScore(0, 0);
    riskEl.className = '';
    riskBar.className = '';
    caption.textContent = '';
    barsEl.forEach((b) => b.classList.remove('is-done', 'is-active'));
  }

  function addLog(sc, scoreText) {
    const li = document.createElement('li');
    const pad = (n) => String(n).padStart(2, '0');
    const d = new Date();
    const time = document.createElement('span');
    time.className = 'sim-log-time';
    time.textContent = `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
    const badge = document.createElement('span');
    badge.className = `sim-badge ${sc.decision === 'ALLOWED' ? 'is-ok' : 'is-bad'}`;
    badge.textContent = sc.decision;
    const req = document.createElement('span');
    req.className = 'sim-log-req';
    req.textContent = sc.req;
    const score = document.createElement('span');
    score.className = 'sim-log-score';
    score.textContent = scoreText;
    li.append(time, badge, req, score);
    logList.prepend(li);
    while (logList.children.length > LOG_MAX) logList.lastElementChild.remove();
  }

  // ── one scenario ──
  async function play(sc, tok) {
    clearVisuals();
    const text = T[sc.mode](sc);
    const blocked = sc.decision === 'BLOCKED';

    // 1. Pengunjung -> Middleware
    setStep(1, text[0]);
    const req = makePacket(sc.req, 'is-white', lane('visitor'));
    await move(req, lane('mw'), tok);

    // 2-4. Keputusan
    setStep(2, text[1]);
    if (sc.mode === 'model') {
      nodes.mw.classList.add('is-glow');
      mwSub.textContent = 'menunggu keputusan…';
      const copy = makePacket('salinan', 'is-mint', lane('mw'));
      await move(copy, aiPort, tok);
      drop(copy);
      setStatus('menganalisis…', 'busy');
      for (const c of chips) {
        if (sc.chips.includes(c.dataset.chip)) { c.classList.add('is-on'); await sleep(250, tok); }
      }

      setStep(3, text[2]);
      let bad = 0;
      for (let w = 0; w < WAVES; w++) {
        for (let i = w * 10; i < w * 10 + 10; i++) {
          const isBad = rank[i] < sc.risk;
          if (isBad) bad++;
          dots[i].classList.add(isBad ? 'is-bad' : 'is-safe');
        }
        setScore(bad, (w + 1) * 10);
        await sleep(WAVE_MS, tok);
      }

      setStep(4, text[3]);
      setStatus(sc.decision, blocked ? 'red' : 'mint');
      ai.classList.add(blocked ? 'is-blocked' : 'is-allowed');
      riskEl.className = blocked ? 'is-bad' : 'is-safe';
      riskBar.className = blocked ? 'is-bad' : 'is-safe';
      const dec = makePacket(sc.decision, blocked ? 'is-red' : 'is-mint', aiPort);
      await move(dec, lane('mw'), tok);
      await sleep(250, tok);
      drop(dec);
      nodes.mw.classList.remove('is-glow');
      mwSub.textContent = blocked ? 'request ditahan' : 'request lolos';
    } else {
      setStatus('offline', 'amber');
      ai.classList.add('is-offline');
      dots.forEach((d) => d.classList.add('is-off'));
      votesEl.textContent = 'Tidak merespons';
      riskEl.textContent = '—';
      nodes.mw.classList.add('is-amber');
      mwSub.textContent = 'aturan heuristik aktif';
      await sleep(900, tok);
      setStep(3, text[2]);
      await sleep(900, tok);
      setStep(4, text[3]);
      await sleep(500, tok);
    }

    // 5. Respons
    setStep(5, text[4]);
    let resp;
    if (!blocked) {
      nodes.site.classList.add('is-lit');
      await move(req, lane('site'), tok);
      siteSub.textContent = 'menerima request';
      await sleep(250, tok);
      drop(req);
      resp = makePacket(sc.status, 'is-mint', lane('site'));
      await move(resp, lane('visitor'), tok);
    } else {
      req.pill.classList.add('is-red', 'is-shake');
      await sleep(650, tok);
      nodes.site.classList.add('is-dim');
      siteSub.textContent = 'tidak tersentuh';
      resp = makePacket(sc.status, 'is-red', lane('mw'));
      await move(resp, lane('visitor'), tok);
    }
    await sleep(350, tok);
    drop(resp);

    // 6. Log + poin checklist
    addLog(sc, sc.risk == null ? 'heuristik' : `${sc.risk}%`);
    const li = checks[sc.check];
    li?.classList.add('is-lit');
    await sleep(1800, tok);
    li?.classList.remove('is-lit');
  }

  // ── loop: aman -> sqli -> offline -> ulang; klik tab membatalkan yang berjalan ──
  let tok = null;
  async function runLoop(start) {
    cancel(tok);
    const my = tok = { dead: false };
    let i = start;
    try {
      for (;;) {
        tabBtns.forEach((b, k) => b.setAttribute('aria-pressed', String(k === i)));
        await play(SCENARIOS[i], my);
        if (reduced) return; // sekali saja, hasil akhir tetap tampil
        await sleep(GAP_MS, my);
        i = (i + 1) % SCENARIOS.length;
      }
    } catch (e) {
      if (e !== CANCEL) throw e;
    }
  }

  let started = false;
  new IntersectionObserver(([entry]) => {
    inView = entry.isIntersecting;
    if (inView && !started) { started = true; relayout(); runLoop(0); }
  }, { threshold: 0.3 }).observe(root);

  syncPlay();
  relayout();
}
