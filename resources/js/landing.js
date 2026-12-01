import './intro.js';
import './sim.js';
import {
  createIcons,
  House, Info, LayoutGrid, FolderKanban, Mail, ChevronDown, Menu, X, ArrowRight, Check, Quote, MapPin, Send, LogIn,
  Database, CodeXml, FolderTree, Plug, ScrollText, RefreshCw, ScanSearch, LifeBuoy, ChartColumn, KeyRound, Upload, Users,
  Globe, ShieldCheck, Pause, Play, Monitor, Server, Cpu,
} from 'lucide';

createIcons({
  icons: {
    House, Info, LayoutGrid, FolderKanban, Mail, ChevronDown, Menu, X, ArrowRight, Check, Quote, MapPin, Send, LogIn,
    Database, CodeXml, FolderTree, Plug, ScrollText, RefreshCw, ScanSearch, LifeBuoy, ChartColumn, KeyRound, Upload, Users,
    Globe, ShieldCheck, Pause, Play, Monitor, Server, Cpu,
  },
});

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// ═══════════ Navbar + mega panel ═══════════
const nav = $('#lp-nav');
const panel = $('#lp-panel');
const toggles = $$('[data-mega-toggle]');
let lastToggle = null;

function setOpen(open) {
  nav.classList.toggle('is-open', open);
  panel.inert = !open;
  toggles.forEach(t => t.setAttribute('aria-expanded', String(open)));
  $('.lp-burger')?.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
}
const isOpen = () => nav.classList.contains('is-open');

toggles.forEach(t => t.addEventListener('click', (e) => {
  e.stopPropagation();
  lastToggle = t;
  setOpen(!isOpen());
}));

document.addEventListener('keydown', e => {
  if (e.key !== 'Escape' || !isOpen()) return;
  setOpen(false);
  lastToggle?.focus();
});
document.addEventListener('click', e => {
  if (isOpen() && !nav.contains(e.target)) setOpen(false);
});
$$('[data-panel-close]').forEach(a => a.addEventListener('click', () => setOpen(false)));

// Denser tint once the light sections are under the navbar (keeps white text readable).
const hero = $('#beranda');
new IntersectionObserver(([entry]) => {
  nav.classList.toggle('is-on-light', !entry.isIntersecting);
}, { rootMargin: '-80px 0px 0px 0px' }).observe(hero);

// Active menu item follows the section in the middle of the viewport.
const links = $$('.lp-link[data-section]');
function setActive(id) {
  links.forEach(l => {
    const on = l.dataset.section === id;
    l.classList.toggle('is-active', on);
    if (l.tagName === 'A') {
      if (on) l.setAttribute('aria-current', 'true'); else l.removeAttribute('aria-current');
    }
  });
}
const spy = new IntersectionObserver(entries => {
  entries.forEach(e => { if (e.isIntersecting) setActive(e.target.id); });
}, { rootMargin: '-45% 0px -50% 0px' });
['beranda', 'tentang', 'layanan', 'proyek', 'kontak'].forEach(id => { const el = document.getElementById(id); if (el) spy.observe(el); });
setActive('beranda');

// ═══════════ Count-up (hero stats) ═══════════
$$('[data-count]').forEach(el => {
  const to = Number(el.dataset.count);
  const decimals = Number(el.dataset.decimals || 0);
  const suffix = el.dataset.suffix || '';
  const fmt = new Intl.NumberFormat('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
  if (reducedMotion || !Number.isFinite(to)) return; // server-rendered final value stays
  const start = performance.now() + 500; // after the navbar and hero have faded in
  const duration = 1400;
  el.textContent = fmt.format(0) + suffix;
  const step = now => {
    const t = Math.min(1, Math.max(0, (now - start) / duration));
    el.textContent = fmt.format(to * (1 - Math.pow(1 - t, 3))) + suffix;
    if (t < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
});

// ═══════════ Scroll reveal ═══════════
const reveals = $$('.reveal');
if (reducedMotion || !('IntersectionObserver' in window)) {
  reveals.forEach(el => el.classList.remove('reveal'));
} else {
  // Stagger siblings that reveal together.
  reveals.forEach(el => {
    const group = [...el.parentElement.children].filter(c => c.classList.contains('reveal'));
    el.style.setProperty('--d', `${Math.min(group.indexOf(el), 5) * 90}ms`);
  });
  const io = new IntersectionObserver(entries => {
    entries.forEach(e => {
      if (!e.isIntersecting) return;
      const el = e.target;
      el.classList.add('is-in');
      io.unobserve(el);
      // Hand the element back to its own transitions (e.g. card hover lift) once it has appeared.
      el.addEventListener('transitionend', function done(ev) {
        if (ev.target !== el || ev.propertyName !== 'opacity') return;
        el.removeEventListener('transitionend', done);
        el.classList.remove('reveal', 'is-in');
        el.style.removeProperty('--d');
      });
    });
  }, { rootMargin: '0px 0px -8% 0px', threshold: 0.12 });
  reveals.forEach(el => io.observe(el));
}

// ═══════════ Contact form ═══════════
const form = $('#contact-form');
if (form) {
  const status = $('#contact-status');
  const btn = $('button[type=submit]', form);
  const fields = { name: $('#c-name'), email: $('#c-email'), message: $('#c-message') };
  const setError = (name, msg) => {
    fields[name].setAttribute('aria-invalid', msg ? 'true' : 'false');
    $(`#c-${name}-err`).textContent = msg || '';
  };
  const showStatus = (msg, ok) => {
    status.textContent = msg;
    status.className = `lp-form-status ${ok ? 'is-ok' : 'is-error'}`;
  };

  function validate() {
    const v = Object.fromEntries(Object.entries(fields).map(([k, el]) => [k, el.value.trim()]));
    const errs = {
      name: v.name ? '' : 'Isi nama Anda.',
      email: !v.email ? 'Isi alamat email.' : /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email) ? '' : 'Format email tidak valid.',
      message: !v.message ? 'Tulis pesan Anda.' : v.message.length < 10 ? 'Pesan minimal 10 karakter.' : '',
    };
    Object.entries(errs).forEach(([k, m]) => setError(k, m));
    const first = Object.keys(errs).find(k => errs[k]);
    if (first) fields[first].focus();
    return !first;
  }

  form.addEventListener('submit', async e => {
    e.preventDefault();
    status.textContent = '';
    status.className = 'lp-form-status';
    if (!validate()) return;
    btn.disabled = true;
    try {
      const res = await fetch(form.action, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(form),
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok) {
        form.reset();
        showStatus(data.message || 'Pesan Anda sudah kami terima.', true);
      } else if (res.status === 422 && data.errors) {
        Object.entries(data.errors).forEach(([k, m]) => { if (fields[k]) setError(k, m[0]); });
        showStatus('Periksa kembali isian yang ditandai.', false);
      } else if (res.status === 429) {
        showStatus('Terlalu banyak pesan dalam waktu singkat. Coba lagi sebentar lagi.', false);
      } else if (res.status === 419) {
        showStatus('Sesi halaman kedaluwarsa. Muat ulang halaman lalu kirim lagi.', false);
      } else {
        showStatus(`Pesan belum terkirim (HTTP ${res.status}). Coba lagi nanti.`, false);
      }
    } catch {
      showStatus('Pesan belum terkirim karena koneksi terputus. Coba lagi.', false);
    } finally {
      btn.disabled = false;
    }
  });
}
