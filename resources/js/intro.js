// Intro landing (jagain.id). Satu timeline requestAnimationFrame + render(t) murni.
// Akar masalah lama yang diperbaiki di sini:
//  - titik nyasar: path perisai (linecap round) dengan dashoffset penuh tetap tergambar sebagai titik; kini opacity 0 sampai mulai digambar.
//  - landing/lockup muncul dua kali: wipe lama menumbuhkan overlay dari circle(0) (overlay ikut hilang lalu muncul lagi
//    sebelum dihapus). Kini overlay diberi lubang yang membesar dari tengah (mask), jadi landing terungkap sekali.
//  - flag "sudah dilihat" diset hanya di akhir; guard satu kali jalan di tingkat modul.

const KEY = 'jagain_intro_seen';
const html = document.documentElement;

const LOGO_END = 4600;   // wipe dimulai
const WIPE_MS = 1200;
const MINT = [168, 240, 220], WHITE = [255, 255, 255], ORANGE = [232, 85, 58];

const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const ease = (p) => (p < 0.5 ? 4 * p * p * p : 1 - Math.pow(-2 * p + 2, 3) / 2);
const seg = (t, a, b) => ease(clamp((t - a) / (b - a)));
const lin = (t, a, b) => clamp((t - a) / (b - a));
const lerp = (a, b, p) => a + (b - a) * p;
const mix = (c1, c2, p) => `rgb(${c1.map((v, i) => Math.round(lerp(v, c2[i], p))).join(',')})`;

// cubic-bezier(.65,0,.35,1) untuk wipe
function bezier(x1, y1, x2, y2) {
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
}
const wipeEase = bezier(0.65, 0, 0.35, 1);

function markSeen() {
  try { sessionStorage.setItem(KEY, '1'); } catch (e) {}
}

let started = false;

async function init() {
  if (started) return;
  started = true;

  // reduced motion: tanpa animasi, hanya fade 200 ms pada kunjungan pertama sesi
  let seen = true;
  try { seen = !!sessionStorage.getItem(KEY); } catch (e) {}
  if (!html.classList.contains('lp-intro-on')) {
    document.getElementById('lp-intro')?.remove();
    document.getElementById('lp-intro-skip')?.remove();
    if (!seen && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      document.body.animate?.([{ opacity: 0 }, { opacity: 1 }], { duration: 200, easing: 'ease-out' });
      markSeen();
    }
    return;
  }

  const overlay = document.getElementById('lp-intro');
  const skipBtn = document.getElementById('lp-intro-skip');
  if (!overlay) { html.classList.remove('lp-intro-on', 'lp-intro-hold'); return; }

  const abort = () => {
    overlay.remove(); skipBtn?.remove();
    html.classList.remove('lp-intro-on', 'lp-intro-hold');
  };

  try {
    await Promise.race([
      document.fonts.load('700 72px "Inter Intro"'),
      new Promise((_, rej) => setTimeout(() => rej(new Error('font timeout')), 2000)),
    ]);
  } catch (e) { return abort(); }

  const $ = (id) => document.getElementById(id);
  const svgNS = 'http://www.w3.org/2000/svg';
  const word = $('in-word');
  const letters = [...'jagain.id'].map((ch, i) => {
    const ts = document.createElementNS(svgNS, 'tspan');
    ts.textContent = ch;
    ts.setAttribute('fill', i >= 6 ? '#a8f0dc' : '#ffffff');
    word.appendChild(ts);
    return ts;
  });
  const IDX = [4, 7];

  // posisi dua huruf "i" diukur setelah font siap
  let pos;
  try {
    pos = IDX.map((i) => {
      const e = word.getExtentOfChar(i);
      if (!(e.width > 0)) throw new Error('bad extent');
      return e.x + e.width / 2;
    });
  } catch (e) { return abort(); }

  const lines = [$('in-l1'), $('in-l2')];
  const dots = [$('in-d1'), $('in-d2')];
  const logo = overlay.querySelector('.lp-intro-logo');
  const shield = logo.querySelector('.jl-shield');
  shield.setAttribute('stroke-dasharray', '100');
  const lock = $('in-lock');
  const FINAL = [
    { x1: 384, y1: 195.6, x2: 396.8, y2: 144.4 },
    { x1: 409.6, y1: 195.6, x2: 422.4, y2: 144.4 },
  ];
  const colors = [[WHITE, MINT], [MINT, ORANGE]];
  const BASE = 224.5, STEM_TOP = 196, DOT_Y = 178;

  let holdReleased = false;

  function setHole(r) {
    // lubang transparan berjari-jari r di tengah overlay; di luarnya overlay tetap menutup
    const m = `radial-gradient(circle at 50% 50%, transparent ${r}px, #000 ${r + 0.75}px)`;
    overlay.style.webkitMaskImage = m;
    overlay.style.maskImage = m;
  }

  function releaseHold() {
    if (holdReleased) return;
    holdReleased = true;
    // hero muncul bergantian (fade + translateY 18px, jeda 80 ms); navbar memakai animasi lp-nav-in miliknya
    const heroItems = [...document.querySelectorAll('.lp-hero-inner > *')];
    html.classList.remove('lp-intro-hold');
    heroItems.forEach((el, i) => {
      el.style.transition = 'opacity .7s cubic-bezier(.22,.8,.24,1), transform .7s cubic-bezier(.22,.8,.24,1)';
      el.style.transitionDelay = `${i * 80}ms`;
    });
    setTimeout(() => heroItems.forEach((el) => { el.style.transition = ''; el.style.transitionDelay = ''; }), 700 + heroItems.length * 80 + 100);
  }

  function render(t) {
    const fade = seg(t, 900, 1500);
    const cross = lin(t, 900, 1100);
    letters.forEach((ts, i) => {
      ts.setAttribute('fill-opacity', IDX.includes(i) ? 1 - cross : 1 - fade);
    });

    const merge = seg(t, 1500, 2000);
    const move = seg(t, 2000, 2900);
    IDX.forEach((_, k) => {
      const x = pos[k], f = FINAL[k], ln = lines[k], dot = dots[k];
      const topY = lerp(STEM_TOP, DOT_Y, merge);
      ln.setAttribute('x1', lerp(x, f.x1, move));
      ln.setAttribute('y1', lerp(BASE, f.y1, move));
      ln.setAttribute('x2', lerp(x, f.x2, move));
      ln.setAttribute('y2', lerp(topY, f.y2, move));
      ln.setAttribute('stroke-width', lerp(11, 12.8, move));
      ln.setAttribute('stroke', mix(colors[k][0], colors[k][1], move));
      ln.setAttribute('opacity', cross);
      dot.setAttribute('cx', x);
      dot.setAttribute('cy', lerp(DOT_Y, STEM_TOP - 2, merge));
      dot.setAttribute('fill', k === 0 ? '#ffffff' : '#a8f0dc');
      dot.setAttribute('opacity', cross * (1 - merge));
    });

    // perisai: tak terlihat sama sekali sampai dashoffset mulai turun (cegah titik nyasar)
    const draw = seg(t, 2800, 3600);
    shield.setAttribute('stroke-dashoffset', 100 - 100 * draw);
    logo.style.opacity = t >= 2800 && draw > 0 ? '1' : '0';

    const lk = seg(t, 3400, 4200);
    lock.style.opacity = lk;
    lock.style.transform = `translateX(-50%) translateY(${lerp(8, 0, lk)}px)`;

    if (t >= LOGO_END) {
      releaseHold();
      const p = wipeEase(clamp((t - LOGO_END) / WIPE_MS));
      const maxR = Math.hypot(window.innerWidth, window.innerHeight) / 2 + 4;
      setHole(p * maxR);
    }
  }

  let raf, start, offset = 0, finished = false;
  const onKey = (e) => { if (e.key === 'Escape') skip(); };

  function finish() {
    if (finished) return;
    finished = true;
    cancelAnimationFrame(raf);
    window.removeEventListener('keydown', onKey);
    overlay.remove();
    skipBtn?.remove();
    html.classList.remove('lp-intro-on', 'lp-intro-hold');
    markSeen();
    // fokus kembali ke halaman
    const main = document.getElementById('main');
    if (main) {
      if (!main.hasAttribute('tabindex')) main.setAttribute('tabindex', '-1');
      main.focus({ preventScroll: true });
    }
  }
  // Klik overlay memotong ke awal wipe, bukan menghilangkan overlay seketika
  function skip() {
    if (finished) return;
    const t = start == null ? 0 : performance.now() - start + offset;
    if (t < LOGO_END) offset += LOGO_END - t;
  }

  overlay.addEventListener('click', skip);
  skipBtn?.addEventListener('click', skip);
  window.addEventListener('keydown', onKey);
  if (skipBtn) skipBtn.focus({ preventScroll: true });

  const tick = (now) => {
    if (finished) return;
    start ??= now;
    const t = now - start + offset;
    render(t);
    if (t >= LOGO_END + WIPE_MS) finish();
    else raf = requestAnimationFrame(tick);
  };
  render(0);
  raf = requestAnimationFrame(tick);

  // hook uji: window.__introRender(ms) membekukan timeline
  window.__introRender = (ms) => { cancelAnimationFrame(raf); render(ms); };
}

init();
