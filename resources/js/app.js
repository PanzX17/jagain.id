import {
  createIcons, createElement,
  Shield, CircleAlert, Eye, EyeOff, LayoutDashboard, ScanSearch, ScrollText, ChartColumn, Plug, Users,
  LogOut, Menu, RefreshCw, Send, ShieldCheck, ShieldX, Download, Trash2, ChevronLeft, ChevronRight,
  UserPlus, Check, Minus, LoaderCircle, Sun, Moon, Play, Upload, Database, KeyRound, Radar, BadgeCheck, UserCog, ChevronDown, Globe, Search, House,
} from 'lucide';
import { initSiteScan } from './sitescan.js';
import { initMonitor } from './monitor.js';
import { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js';

const ICONS = {
  Shield, CircleAlert, Eye, EyeOff, LayoutDashboard, ScanSearch, ScrollText, ChartColumn, Plug, Users,
  LogOut, Menu, RefreshCw, Send, ShieldCheck, ShieldX, Download, Trash2, ChevronLeft, ChevronRight,
  UserPlus, Check, Minus, LoaderCircle, Sun, Moon, Play, Upload, Database, KeyRound, Radar, BadgeCheck, UserCog, ChevronDown, Globe, Search, House,
};
Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend);

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const csrf = () => $('meta[name="csrf-token"]')?.content ?? '';
const nf = new Intl.NumberFormat('id-ID');
const isDark = () => document.documentElement.classList.contains('dark');

function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function fmtTime(iso, withDate = true) {
  if (!iso) return '–';
  const opts = { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false };
  if (withDate) Object.assign(opts, { day: '2-digit', month: 'short' });
  return new Date(iso).toLocaleString('id-ID', opts);
}

function swapIcon(el, Icon) {
  if (!el) return null;
  const svg = createElement(Icon);
  svg.setAttribute('class', el.getAttribute('class') ?? '');
  svg.setAttribute('aria-hidden', 'true');
  if (el.id) svg.id = el.id;
  if (el.hasAttribute('data-theme-icon')) svg.setAttribute('data-theme-icon', '');
  el.replaceWith(svg);
  return svg;
}

// ═════════════════════════════ Theme (Light / Dark) ═════════════════════════════

function syncThemeButtons(dark) {
  $$('[data-theme-toggle]').forEach(btn => {
    const iconEl = $('[data-theme-icon]', btn);
    const labelEl = $('[data-theme-label]', btn);
    swapIcon(iconEl, dark ? Sun : Moon);
    if (labelEl) labelEl.textContent = dark ? 'Mode terang' : 'Mode gelap';
    btn.setAttribute('aria-label', dark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap');
    btn.setAttribute('aria-pressed', String(dark));
  });
  $$('[data-theme-switch]').forEach(sw => {
    swapIcon($('[data-theme-icon]', sw), dark ? Sun : Moon);
    sw.setAttribute('aria-checked', String(dark));
  });
}

function setTheme(dark, persist = true) {
  document.documentElement.classList.toggle('dark', dark);
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
  if (persist) {
    try { localStorage.setItem('jagain-theme', dark ? 'dark' : 'light'); } catch { /* ignore */ }
  }
  syncThemeButtons(dark);
  window.dispatchEvent(new CustomEvent('jagain:themechange', { detail: { dark } }));
}

function initTheme() {
  syncThemeButtons(isDark());
  $$('[data-theme-toggle], [data-theme-switch]').forEach(btn => {
    btn.addEventListener('click', () => setTheme(!isDark(), true));
  });
}

// ═════════════════════════════ Intro (once per session) ═════════════════════════════

const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Resolves shortly after the dashboard starts to reveal (or right away when there is no intro).
// Resolves once the first stats response is in (used by the post-login welcome so the dashboard is filled before the wipe).
let resolveDataReady;
const dataReady = new Promise(r => { resolveDataReady = r; });

let introStarted = false; // one-shot guard: the intro/welcome never runs twice
function initIntro(app) {
  const html = document.documentElement;
  const intro = document.getElementById('intro');
  if (html.classList.contains('welcome-fade') && app) {
    // reduced motion after login: no movement, just a 200 ms fade
    html.classList.remove('welcome-fade');
    app.animate?.([{ opacity: 0 }, { opacity: 1 }], { duration: 200, easing: 'ease-out' });
  }
  if (introStarted) return Promise.resolve();
  introStarted = true;
  if (!intro || !app || !html.classList.contains('intro-on')) {
    intro?.remove();
    return Promise.resolve();
  }

  try { sessionStorage.setItem('jagain-intro-seen', '1'); } catch { /* ignore */ }
  if (/[?&]intro=1\b/.test(location.search)) {
    const url = new URL(location.href);
    url.searchParams.delete('intro');
    history.replaceState(null, '', url.pathname + url.search + url.hash);
  }

  const particles = $('.intro-particles', intro);
  for (let i = 0; i < 14; i++) {
    const p = document.createElement('span');
    p.style.left = `${10 + Math.random() * 80}%`;
    p.style.top = `${35 + Math.random() * 55}%`;
    p.style.setProperty('--dur', `${2.6 + Math.random() * 2}s`);
    p.style.setProperty('--delay', `${Math.random() * 1.6}s`);
    particles.append(p);
  }

  const welcome = html.classList.contains('welcome-on');
  if (welcome) {
    const wt = $('#welcome-text');
    const name = wt?.dataset.name?.trim();
    if (wt) wt.textContent = name ? `Selamat datang, ${name}` : 'Selamat datang';
  }

  app.inert = true;
  const timers = [];
  let revealed = false;
  let resolveReady;
  const ready = new Promise(r => { resolveReady = r; });

  function finish() {
    intro.remove();
    html.classList.remove('intro-on', 'welcome-on');
    app.classList.remove('app-reveal');
    document.removeEventListener('keydown', skip);
  }
  function reveal() {
    if (revealed) return;
    revealed = true;
    timers.forEach(clearTimeout);
    intro.classList.add('intro-out');
    app.inert = false;
    if (welcome) {
      // sidebar geser masuk, lalu kartu bergantian (jeda 60 ms)
      const view = app.querySelector('[data-view]:not([hidden])');
      [...(view?.querySelectorAll('.card') ?? [])].slice(0, 14).forEach((c, i) => {
        c.classList.add('welcome-card');
        c.style.setProperty('--i', i);
      });
      app.classList.add('welcome-enter');
      setTimeout(() => {
        app.classList.remove('welcome-enter');
        app.querySelectorAll('.welcome-card').forEach(c => { c.classList.remove('welcome-card'); c.style.removeProperty('--i'); });
      }, 3200);
    }
    app.classList.add('app-reveal');
    app.addEventListener('animationend', e => { if (e.target === app) finish(); }, { once: true });
    setTimeout(finish, 1500); // fallback if animationend never fires (e.g. tab in background)
    setTimeout(resolveReady, 150);
  }
  function skip(e) {
    if (['Escape', 'Enter', ' '].includes(e.key)) { e.preventDefault(); reveal(); }
  }

  if (welcome) {
    // tampil minimal 1,4 dtk; tunggu data awal paling lama 6 dtk, lalu wipe
    const minShow = new Promise(r => timers.push(setTimeout(r, 1400)));
    const maxWait = new Promise(r => timers.push(setTimeout(r, 6000)));
    const needsData = !!document.querySelector('[data-stat="total"]');
    Promise.all([minShow, needsData ? Promise.race([dataReady, maxWait]) : Promise.resolve()]).then(() => {
      intro.classList.add('intro-out');
      timers.push(setTimeout(reveal, 300));
    });
  } else {
    timers.push(setTimeout(() => intro.classList.add('intro-out'), 2500));
    timers.push(setTimeout(reveal, 2900));
  }
  intro.addEventListener('click', reveal);
  document.addEventListener('keydown', skip);
  return ready;
}

// For testing: replays the intro on the next load.
window.jagainReplayIntro = () => {
  try { sessionStorage.removeItem('jagain-intro-seen'); } catch { /* ignore */ }
  location.reload();
};

// Counts an element's number up from 0 with ease-out.
function countUp(el, to, format, duration = 1000) {
  if (!el) return;
  if (prefersReducedMotion() || !Number.isFinite(to) || to === 0) { el.textContent = format(to); return; }
  const start = performance.now();
  const step = now => {
    const t = Math.min(1, (now - start) / duration);
    el.textContent = format(to * (1 - Math.pow(1 - t, 3)));
    if (t < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}

let toastTimer;
function toast(message) {
  const el = $('#toast');
  if (!el) return;
  el.textContent = message;
  el.hidden = false;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { el.hidden = true; }, Math.max(3500, String(message).length * 60));
}

async function api(url, { method = 'GET', body } = {}) {
  const isForm = body instanceof FormData; // multipart upload: let the browser set the boundary
  const res = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': csrf(),
      ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
    },
    body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
  });

  let data = null;
  try { data = await res.json(); } catch { /* empty or non-JSON body */ }

  if (res.status === 401) {
    window.location.href = '/login';
    throw new Error('Sesi berakhir. Silakan masuk kembali.');
  }
  if (!res.ok) {
    const fieldErrors = data?.errors ? Object.values(data.errors).flat().join(' ') : '';
    const fallback = {
      403: 'Akun Anda tidak memiliki izin untuk tindakan ini.',
      419: 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.',
      413: 'File terlalu besar untuk diterima server (cek upload_max_filesize di php.ini).',
      429: 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
    }[res.status] ?? `Permintaan gagal (HTTP ${res.status}).`;
    throw new Error(fieldErrors || data?.message || fallback);
  }
  return data;
}

const ACTION_BADGE = {
  BLOCKED: '<span class="badge badge-blocked">Diblokir</span>',
  ALLOWED: '<span class="badge badge-allowed">Diizinkan</span>',
};
const RISK_BADGE = {
  CRITICAL: '<span class="badge badge-blocked">Kritis</span>',
  HIGH: '<span class="badge badge-blocked">Tinggi</span>',
  MEDIUM: '<span class="badge badge-warn">Sedang</span>',
  SAFE: '<span class="badge badge-allowed">Aman</span>',
};

function confidenceText(row) {
  return row.engine === 'heuristic' ? 'n/a' : `${Number(row.confidence ?? row.confidence_score).toFixed(1)}%`;
}

// ═════════════════════════════ Dashboard ═════════════════════════════

function initDashboard(root, introReady = Promise.resolve()) {
  const routes = JSON.parse(root.dataset.routes);
  const views = $$('[data-view]');
  const onEnter = {};
  let current = null;

  // Old hashes from before "Integrasi API" moved under "Hubungkan website".
  const HASH_ALIASES = { docs: 'sites-keys', 'connected-sites': 'sites-keys' };

  // ── Router (hash based, so back/forward and links like #logs work) ──
  function showView(id) {
    if (HASH_ALIASES[id]) {
      id = HASH_ALIASES[id];
      history.replaceState(null, '', `#${id}`);
    }
    // An element id inside a view opens that view and scrolls to the element.
    let anchor = null;
    if (!views.some(v => v.dataset.view === id)) {
      const el = id ? document.getElementById(id) : null;
      const host = el?.closest('[data-view]');
      if (host) { anchor = el; id = host.dataset.view; } else id = root.dataset.defaultView;
    }
    views.forEach(v => { v.hidden = v.dataset.view !== id; });
    $$('[data-nav]').forEach(a => {
      if (a.dataset.nav === id) a.setAttribute('aria-current', 'page');
      else a.removeAttribute('aria-current');
    });
    const title = views.find(v => v.dataset.view === id)?.dataset.title ?? '';
    document.title = `${title} · jagain.id`;
    // Tree groups: mark the parent of the active sub-item and make sure the item is visible.
    $$('[data-nav-group]').forEach(g => g.toggleAttribute('data-has-active', !!$(`[data-nav="${id}"]`, g)));
    const group = $(`[data-nav="${id}"]`)?.closest('[data-nav-group]');
    if (group) setGroupOpen(group, true, false);
    closeSidebar();
    closeAccount();
    if (anchor) requestAnimationFrame(() => anchor.scrollIntoView({ block: 'start' }));
    else if (current !== id) window.scrollTo({ top: 0 });
    current = id;
    onEnter[id]?.();
  }
  window.addEventListener('hashchange', () => showView(location.hash.slice(1)));

  // ── Glass sidebar: collapse, search, tooltips, account, groups ──
  const html = document.documentElement;
  const sidebar = $('#sidebar');
  const backdrop = $('#sidebar-backdrop');
  const collapseBtn = $('#sb-collapse');
  const tip = $('#sb-tip');
  const phone = window.matchMedia('(max-width: 639.98px)');
  const SIDEBAR_KEY = 'jagain-sidebar';
  const isCollapsed = () => html.dataset.sidebar === 'collapsed';

  function setCollapsed(collapsed, persist = true) {
    html.dataset.sidebar = collapsed ? 'collapsed' : 'expanded';
    collapseBtn.setAttribute('aria-expanded', String(!collapsed));
    collapseBtn.setAttribute('aria-label', collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar');
    backdrop.hidden = collapsed || !phone.matches;
    hideTip();
    if (collapsed) closeAccount();
    if (persist && !phone.matches) {
      try { localStorage.setItem(SIDEBAR_KEY, collapsed ? 'collapsed' : 'expanded'); } catch { /* ignore */ }
    }
  }
  function closeSidebar() { if (phone.matches && !isCollapsed()) setCollapsed(true, false); }

  // Tooltip with the item name, only while collapsed. One fixed element so the scrolling nav can't clip it.
  function showTip(el) {
    if (!isCollapsed() || !el.dataset.tip) return;
    const r = el.getBoundingClientRect();
    tip.textContent = el.dataset.tip;
    tip.style.left = `${sidebar.getBoundingClientRect().right + 12}px`;
    tip.style.top = `${r.top + r.height / 2}px`;
    tip.hidden = false;
  }
  function hideTip() { tip.hidden = true; }
  sidebar.addEventListener('pointerover', e => { const el = e.target.closest('[data-tip]'); if (el) showTip(el); });
  sidebar.addEventListener('pointerout', e => { if (e.target.closest('[data-tip]')) hideTip(); });
  sidebar.addEventListener('focusin', e => {
    const el = e.target.closest('[data-tip]');
    if (el && el.matches(':focus-visible')) showTip(el); else hideTip();
  });
  sidebar.addEventListener('focusout', hideTip);
  $('.sb-nav', sidebar).addEventListener('scroll', hideTip, { passive: true });

  // ── Account popover (role, service status, logout) ──
  const accountBtn = $('#account-toggle');
  const accountPop = $('#account-popover');
  function closeAccount(returnFocus = false) {
    if (!accountPop || accountPop.hidden) return;
    accountPop.hidden = true;
    accountBtn.setAttribute('aria-expanded', 'false');
    if (returnFocus) accountBtn.focus();
  }
  accountBtn?.addEventListener('click', () => {
    const open = accountPop.hidden;
    accountPop.hidden = !open;
    accountBtn.setAttribute('aria-expanded', String(open));
    hideTip();
    if (open) $('button', accountPop)?.focus();
  });
  document.addEventListener('click', e => {
    if (accountPop && !accountPop.hidden && !e.target.closest('#account-popover, #account-toggle')) closeAccount();
  });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if (accountPop && !accountPop.hidden) closeAccount(true);
    else closeSidebar();
  });

  setCollapsed(isCollapsed(), false);
  collapseBtn.addEventListener('click', () => setCollapsed(!isCollapsed()));
  backdrop.addEventListener('click', () => setCollapsed(true, false));
  phone.addEventListener('change', e => {
    if (e.matches) { setCollapsed(true, false); return; }
    let saved = null;
    try { saved = localStorage.getItem(SIDEBAR_KEY); } catch { /* ignore */ }
    setCollapsed(saved === 'collapsed', false);
  });

  // Search filters the menu; Ctrl/Cmd+K focuses it, Enter opens the first match.
  const search = $('#sb-search-input');
  const isMac = /Mac|iPhone|iPad/.test(navigator.platform);
  $('[data-shortcut-label]').textContent = isMac ? '⌘K' : 'Ctrl K';
  // A group stays visible when its own name or any sub-item matches; a matching group name shows all its sub-items.
  const visibleLinks = () => $$('.sb-nav a[data-search]').filter(a => !a.closest('[hidden]'));
  function filterNav() {
    const q = search.value.trim().toLowerCase();
    const hit = el => !q || el.dataset.search.includes(q);
    $$('.sb-nav > ul > li').forEach(row => {
      const btn = $('.sb-group-btn', row);
      if (!btn) { row.hidden = !hit($('[data-search]', row)); return; }
      const groupHit = hit(btn);
      let anyChild = false;
      $$('.sb-sublist > li', row).forEach(li => {
        const show = groupHit || hit($('[data-search]', li));
        li.hidden = !show;
        anyChild ||= show;
      });
      row.hidden = !anyChild;
      if (q && anyChild) setGroupOpen(row, true, false);
    });
    const shown = visibleLinks().length;
    $$('.sb-nav > ul').forEach(ul => {
      const label = ul.previousElementSibling;
      if (label?.classList.contains('sb-section')) label.hidden = !ul.querySelector(':scope > li:not([hidden])');
    });
    $('#sb-search-empty').hidden = shown > 0;
  }
  search.addEventListener('input', filterNav);
  search.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault();
      visibleLinks()[0]?.click();
    } else if (e.key === 'Escape' && search.value) {
      e.stopPropagation();
      search.value = '';
      filterNav();
    }
  });
  document.addEventListener('keydown', e => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      if (isCollapsed()) setCollapsed(false, !phone.matches);
      search.focus();
      search.select();
    }
  });

  // ── Collapsible nav groups, remembered per browser ──
  const GROUPS_KEY = 'jagain-nav-groups';
  let collapsedGroups = {};
  try { collapsedGroups = JSON.parse(localStorage.getItem(GROUPS_KEY) || '{}'); } catch { collapsedGroups = {}; }
  function setGroupOpen(group, open, persist = true) {
    $('.sb-group-btn', group).setAttribute('aria-expanded', String(open));
    $('ul', group).hidden = !open;
    if (persist) {
      collapsedGroups[group.dataset.navGroup] = !open;
      try { localStorage.setItem(GROUPS_KEY, JSON.stringify(collapsedGroups)); } catch { /* ignore */ }
    }
  }
  $$('[data-nav-group]').forEach(group => {
    if (collapsedGroups[group.dataset.navGroup]) setGroupOpen(group, false, false);
    $('.sb-group-btn', group).addEventListener('click', e => {
      // Collapsed rail: the group icon opens the sidebar with the group expanded.
      if (isCollapsed()) { setCollapsed(false, !phone.matches); setGroupOpen(group, true); return; }
      setGroupOpen(group, e.currentTarget.getAttribute('aria-expanded') !== 'true');
    });
  });

  // ── Real signals shown in the sidebar ──
  function setNavAlert(key, on, label) {
    $$(`[data-alert-key="${key}"]`).forEach(a => {
      a.toggleAttribute('data-alert', on);
      const name = $('.sb-label', a)?.textContent.trim() ?? '';
      a.dataset.tip = on && label ? `${name} · ${label}` : name;
    });
    $$(`[data-nav-alert="${key}"]`).forEach(dot => { dot.hidden = !on; dot.title = label ?? ''; });
  }
  function setNavBadge(blocked24) {
    const badge = $('[data-nav-badge="blocked24"]');
    if (!badge) return;
    const link = badge.closest('a');
    badge.hidden = !blocked24;
    badge.textContent = blocked24 > 99 ? '99+' : nf.format(blocked24);
    badge.setAttribute('aria-label', `${nf.format(blocked24)} diblokir dalam 24 jam`);
    link.toggleAttribute('data-alert', blocked24 > 0);
    link.dataset.tip = blocked24 ? `Log forensik · ${nf.format(blocked24)} diblokir 24 jam` : 'Log forensik';
  }
  async function refreshNavBadge() {
    if (!$('[data-nav-badge]') || current === 'overview') return; // the overview refresh updates it already
    try { setNavBadge((await api(routes.stats)).last_24h.blocked); } catch { /* keep last value */ }
  }
  setInterval(() => { if (!document.hidden) refreshNavBadge(); }, 60000);

  // ── Service health (real checks against FastAPI + MySQL) ──
  async function checkHealth() {
    const text = $('#health-text');
    const COLORS = ['bg-slate-400', 'bg-danger', 'bg-emerald-500', 'bg-amber-500'];
    const show = (color, message) => {
      $$('[data-health-dot]').forEach(dot => {
        COLORS.forEach(c => dot.classList.toggle(c, c === color));
      });
      text.textContent = message;
      accountBtn?.setAttribute('title', message);
    };
    try {
      const h = await api(routes.health);
      setNavAlert('engine', h.engine !== 'model', 'model AI tidak aktif, memakai heuristik');
      if (!h.database) show('bg-danger', 'Database tidak terhubung');
      else if (h.engine === 'model') show('bg-emerald-500', 'Model AI & database aktif');
      else show('bg-amber-500', h.ai.online ? 'Model belum dimuat · heuristik' : 'Model AI offline · heuristik');
    } catch {
      setNavAlert('engine', true, 'server tidak merespons');
      show('bg-danger', 'Server tidak merespons');
    }
  }
  $('#health-indicator')?.addEventListener('click', checkHealth);
  checkHealth();
  setInterval(() => { if (!document.hidden) checkHealth(); }, 60000);

  // ── Overview ──
  let statsDirty = true;
  let firstStats = true;
  if ($('[data-view="overview"]')) {
    // Colours come from the CSS tokens in app.css (:root / .dark), so the chart follows the theme.
    const chartPalette = () => {
      const css = getComputedStyle(document.documentElement);
      const v = name => css.getPropertyValue(name).trim();
      return {
        blocked: v('--danger'),
        allowed: v('--ok-bar'),
        text: v(isDark() ? '--n-100' : '--n-900'),
        tick: v(isDark() ? '--n-400' : '--n-600'),
        grid: v('--grid'),
      };
    };

    const pal = chartPalette();
    const chart = new Chart($('#chart-daily'), {
      type: 'bar',
      data: {
        labels: [],
        datasets: [
          { label: 'Diblokir', data: [], backgroundColor: pal.blocked, borderRadius: 3, maxBarThickness: 36 },
          { label: 'Diizinkan', data: [], backgroundColor: pal.allowed, borderRadius: 3, maxBarThickness: 36 },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 250 },
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { position: 'bottom', labels: { boxWidth: 12, color: pal.text, font: { family: 'Fira Sans', size: 13 } } },
          tooltip: { bodyFont: { family: 'Fira Sans' }, titleFont: { family: 'Fira Sans' } },
        },
        scales: {
          x: { stacked: true, grid: { display: false }, ticks: { color: pal.tick, font: { family: 'Fira Sans', size: 13 } } },
          y: { stacked: true, beginAtZero: true, ticks: { precision: 0, color: pal.tick, font: { family: 'Fira Sans', size: 13 } }, grid: { color: pal.grid } },
        },
      },
    });

    window.addEventListener('jagain:themechange', () => {
      const next = chartPalette();
      chart.data.datasets[0].backgroundColor = next.blocked;
      chart.data.datasets[1].backgroundColor = next.allowed;
      chart.options.plugins.legend.labels.color = next.text;
      chart.options.scales.x.ticks.color = next.tick;
      chart.options.scales.y.ticks.color = next.tick;
      chart.options.scales.y.grid.color = next.grid;
      chart.update('none');
    });

    async function loadStats() {
      try {
        const s = await api(routes.stats);
        const fmtInt = v => nf.format(Math.round(v));
        const fmtPct = v => `${v.toFixed(1).replace('.', ',')}%`;
        const values = {
          total: [s.total, fmtInt], blocked: [s.blocked, fmtInt], allowed: [s.allowed, fmtInt],
          total24: [s.last_24h.total, fmtInt], blocked24: [s.last_24h.blocked, fmtInt],
          ratio: s.total ? [s.blocked / s.total * 100, fmtPct] : null,
        };

        chart.data.labels = s.daily.map(d => new Date(`${d.date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric' }));
        chart.data.datasets[0].data = s.daily.map(d => d.blocked);
        chart.data.datasets[1].data = s.daily.map(d => d.allowed);
        chart.update();

        const types = Object.entries(s.by_type ?? {});
        const max = Math.max(1, ...types.map(([, n]) => n));
        $('#type-breakdown').innerHTML = types.map(([type, n]) => `
          <li>
            <div class="flex justify-between gap-3 text-sm"><span class="text-slate-800 dark:text-slate-200">${esc(type)}</span><span class="font-medium tabular-nums text-slate-900 dark:text-slate-100">${nf.format(n)}</span></div>
            <div class="mt-1.5 h-2 rounded-full bg-track" aria-hidden="true"><div class="h-2 rounded-full bg-danger" style="width:${(n / max * 100).toFixed(1)}%"></div></div>
          </li>`).join('');
        $('#type-breakdown-empty').hidden = types.length > 0;

        $('#recent-body').innerHTML = s.recent.length
          ? s.recent.map(r => `
            <tr>
              <td class="whitespace-nowrap text-slate-700 dark:text-slate-300">${esc(fmtTime(r.created_at))}</td>
              <td class="font-mono text-[13px] text-slate-900 dark:text-slate-100">${esc(r.ip_address)}</td>
              <td class="max-w-48 truncate font-mono text-[13px] text-slate-800 dark:text-slate-200" title="${esc(r.endpoint)}">${esc(r.endpoint)}</td>
              <td class="max-w-72 truncate font-mono text-[13px] text-slate-800 dark:text-slate-200" title="${esc(r.payload)}">${esc(r.payload)}</td>
              <td class="whitespace-nowrap text-slate-800 dark:text-slate-200">${esc(r.attack_type)}</td>
              <td>${ACTION_BADGE[r.action] ?? esc(r.action)}</td>
            </tr>`).join('')
          : '<tr><td colspan="6" class="text-slate-600 dark:text-slate-400">Belum ada permintaan yang diperiksa. Coba menu Inspeksi.</td></tr>';

        $('#stats-updated').textContent = `Diperbarui otomatis · ${fmtTime(new Date().toISOString(), false)}`;
        const animate = firstStats;
        firstStats = false;
        resolveDataReady();
        if (animate) await introReady;
        Object.entries(values).forEach(([k, v]) => {
          const el = $(`[data-stat="${k}"]`);
          if (!el) return;
          if (!v) el.textContent = '–';
          else if (animate) countUp(el, v[0], v[1]);
          else el.textContent = v[1](v[0]);
        });
        setNavBadge(s.last_24h.blocked);
        statsDirty = false;
      } catch (err) {
        resolveDataReady();
        $('#stats-updated').textContent = err.message;
      }
    }

    onEnter.overview = () => { if (statsDirty) loadStats(); };
    setInterval(() => { if (current === 'overview' && !document.hidden) loadStats(); }, 5000);
  }

  // ── Inspect ──
  if ($('[data-view="inspect"]')) {
    const forms = { payload: $('#mode-payload'), http: $('#mode-http') };

    function setMode(mode) {
      $$('[data-mode]').forEach(b => b.setAttribute('aria-selected', String(b.dataset.mode === mode)));
      Object.entries(forms).forEach(([k, f]) => { f.hidden = k !== mode; });
    }
    $$('[data-mode]').forEach(b => b.addEventListener('click', () => setMode(b.dataset.mode)));

    $$('[data-example]').forEach(b => b.addEventListener('click', () => {
      const input = $('#payload-input');
      input.value = b.dataset.example;
      input.focus();
    }));
    $$('[data-scenario]').forEach(b => b.addEventListener('click', () => {
      const s = JSON.parse(b.dataset.scenario);
      $('#http-method').value = s.method;
      $('#http-url').value = s.url;
      $('#http-query').value = s.query_params;
      $('#http-body').value = s.body;
    }));
    $('#payload-input').addEventListener('keydown', e => {
      if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) forms.payload.requestSubmit();
    });

    function showPanel(which) {
      $('#result-empty').hidden = which !== 'empty';
      $('#result-error').hidden = which !== 'error';
      $('#result-body').hidden = which !== 'body';
    }

    function renderResult(r) {
      const blocked = r.action === 'BLOCKED';
      $('#result-verdict').className = `flex items-start gap-3 rounded-md border px-4 py-3 ${blocked ? 'border-danger-line bg-danger-soft text-danger-text' : 'border-ok-line bg-ok-soft text-ok'}`;
      swapIcon($('#result-verdict-icon'), blocked ? ShieldX : ShieldCheck);
      $('#result-verdict-title').textContent = blocked ? 'Diblokir' : 'Diizinkan';
      $('#result-verdict-type').textContent = r.attack_type;
      $('#result-confidence').textContent = r.engine === 'heuristic' ? 'Tidak tersedia' : `${r.confidence_score.toFixed(2)}%`;
      $('#result-risk').innerHTML = RISK_BADGE[r.risk_level] ?? esc(r.risk_level);
      $('#result-engine').innerHTML = r.engine === 'model'
        ? 'TF-IDF + Random Forest'
        : '<span class="badge badge-warn">Heuristik regex</span><span class="mt-1 block text-slate-600 dark:text-slate-400">Model AI offline</span>';
      $('#result-latency').textContent = `${r.inspection_time_ms.toFixed(1)} ms`;
      $('#result-mitigation').textContent = r.mitigation_advice;
      $('#result-json').textContent = JSON.stringify(r, null, 2);
      $('#result-log-link').innerHTML = r.log_id
        ? `<a href="#logs" class="text-sm font-medium text-blue-700 dark:text-blue-400 hover:underline" data-open-log="${esc(r.log_id)}">Log #${esc(r.log_id)}</a>`
        : '';
      showPanel('body');
    }

    async function submit(form, url, body) {
      const btn = $('button[type="submit"]', form);
      const label = $('[data-label]', btn);
      const original = label.textContent;
      btn.disabled = true;
      label.textContent = 'Memeriksa…';
      try {
        const r = await api(url, { method: 'POST', body });
        renderResult(r);
        statsDirty = true;
        logsDirty = true;
      } catch (err) {
        $('#result-error-text').textContent = err.message;
        showPanel('error');
      } finally {
        btn.disabled = false;
        label.textContent = original;
      }
    }

    forms.payload.addEventListener('submit', e => {
      e.preventDefault();
      const payload = $('#payload-input').value;
      if (!payload.trim()) {
        $('#result-error-text').textContent = 'Payload masih kosong.';
        showPanel('error');
        $('#payload-input').focus();
        return;
      }
      submit(forms.payload, routes.scan, { payload });
    });

    forms.http.addEventListener('submit', e => {
      e.preventDefault();
      const body = Object.fromEntries(new FormData(forms.http));
      if (!body.ip_address) delete body.ip_address;
      submit(forms.http, routes.inspect, body);
    });
  }

  // ── Logs ──
  let logsDirty = true;
  let setLogSite = () => {};
  if ($('[data-view="logs"]')) {
    const state = { page: 1, q: '', type: '', action: '', site: '' };
    let lastPage = 1;

    const params = (extra = {}) => {
      const p = new URLSearchParams();
      Object.entries({ ...state, ...extra }).forEach(([k, v]) => { if (v !== '' && v != null) p.set(k, v); });
      return p.toString();
    };

    let logsRequest = 0;
    async function loadLogs() {
      const ticket = ++logsRequest;
      const body = $('#logs-body');
      body.setAttribute('aria-busy', 'true');
      try {
        const res = await api(`${routes.logs}?${params()}`);
        if (ticket !== logsRequest) return; // jawaban lama, sudah ada permintaan yang lebih baru
        lastPage = res.meta.last_page;
        body.innerHTML = res.data.length ? res.data.map(r => `
          <tr>
            <td class="font-mono text-[13px] text-slate-700 dark:text-slate-300">${esc(r.id)}</td>
            <td class="whitespace-nowrap text-slate-700 dark:text-slate-300">${esc(fmtTime(r.created_at))}</td>
            <td>
              <span class="block font-mono text-[13px] text-slate-900 dark:text-slate-100">${esc(r.ip_address)}</span>
            </td>
            <td class="max-w-48">
              ${r.method ? `<span class="font-mono text-[13px] text-slate-600 dark:text-slate-400">${esc(r.method)}</span> ` : ''}<span class="break-all font-mono text-[13px] text-slate-800 dark:text-slate-200">${esc(r.endpoint)}</span>
            </td>
            <td>
              <button type="button" class="payload-toggle block max-w-md cursor-pointer text-left font-mono text-[13px] text-slate-900 dark:text-slate-100 truncate hover:text-blue-800 dark:hover:text-blue-400" aria-expanded="false" title="Klik untuk melihat lengkap">${esc(r.payload)}</button>
            </td>
            <td class="whitespace-nowrap text-slate-800 dark:text-slate-200">
              ${esc(r.attack_type)}
              ${r.engine === 'heuristic' ? '<span class="mt-0.5 block text-[13px] text-amber-800 dark:text-amber-300">heuristik</span>' : ''}
            </td>
            <td class="text-right tabular-nums text-slate-900 dark:text-slate-100">${esc(confidenceText(r))}</td>
            <td>${ACTION_BADGE[r.action] ?? esc(r.action)}</td>
          </tr>`).join('')
          : '<tr><td colspan="8" class="text-slate-600 dark:text-slate-400">Tidak ada log yang cocok dengan filter.</td></tr>';

        $('#logs-summary').textContent = res.meta.total
          ? `Menampilkan ${nf.format(res.meta.from)}–${nf.format(res.meta.to)} dari ${nf.format(res.meta.total)} log`
          : '';
        $('#logs-prev').disabled = state.page <= 1;
        $('#logs-next').disabled = state.page >= lastPage;
        const exportLink = $('#logs-export');
        if (exportLink) exportLink.href = `${routes.logsExport}?${params({ page: '' })}`;
        logsDirty = false;
      } catch (err) {
        body.innerHTML = `<tr><td colspan="8" class="text-danger-text">${esc(err.message)}</td></tr>`;
      } finally {
        body.removeAttribute('aria-busy');
      }
    }

    $('#logs-body').addEventListener('click', e => {
      const btn = e.target.closest('.payload-toggle');
      if (!btn) return;
      const open = btn.getAttribute('aria-expanded') === 'true';
      btn.setAttribute('aria-expanded', String(!open));
      btn.classList.toggle('truncate', open);
      btn.classList.toggle('whitespace-pre-wrap', !open);
      btn.classList.toggle('break-all', !open);
    });

    let debounce;
    $('#logs-filter').addEventListener('input', e => {
      clearTimeout(debounce);
      debounce = setTimeout(() => {
        state[e.target.name] = e.target.value.trim();
        state.page = 1;
        loadLogs();
      }, e.target.name === 'q' ? 300 : 0);
    });
    $('#logs-filter').addEventListener('submit', e => e.preventDefault());
    $('#logs-prev').addEventListener('click', () => { state.page--; loadLogs(); });
    $('#logs-next').addEventListener('click', () => { state.page++; loadLogs(); });

    $('#logs-clear')?.addEventListener('click', async () => {
      if (!window.confirm('Hapus seluruh log milik akun ini (semua website Anda)? Log pelanggan tidak ikut terhapus. Tindakan ini tidak bisa dibatalkan.')) return;
      try {
        const res = await api(routes.logsClear, { method: 'DELETE' });
        toast(`${nf.format(res.deleted)} log dihapus.`);
        state.page = 1;
        statsDirty = true;
        loadLogs();
      } catch (err) {
        toast(err.message);
      }
    });

    // "Log #123" link from the inspect result filters the table to that entry.
    document.addEventListener('click', e => {
      const link = e.target.closest('[data-open-log]');
      if (!link) return;
      $('#logs-q').value = link.dataset.openLog;
      Object.assign(state, { q: link.dataset.openLog, type: '', action: '', page: 1 });
      $('#logs-type').value = '';
      $('#logs-action').value = '';
      logsDirty = true;
    });

    setLogSite = site => {
      if (state.site !== site) {
        Object.assign(state, { site, page: 1 });
        // Baris website sebelumnya jangan sampai terlihat di bawah nama website yang baru.
        $('#logs-body').innerHTML = '<tr><td colspan="8">Memuat…</td></tr>';
      }
      loadLogs();
    };
    onEnter.logs = () => { if (logsDirty) loadLogs(); };
    // Pantau realtime: halaman 1 dimuat ulang tiap 5 detik. Tidak dimuat ulang saat pengguna sedang membaca payload
    // yang dibuka atau berada di halaman lain, supaya tampilan tidak melompat.
    setInterval(() => {
      if (current !== 'logs' || document.hidden || state.page !== 1) return;
      if ($('#logs-body .payload-toggle[aria-expanded="true"]')) return;
      loadLogs();
    }, 5000);
  }

  // ── Generic tabs: [data-tabs] > [data-tab] buttons + [data-tab-panel] panels (nested groups allowed) ──
  $$('[data-tabs]').forEach(group => {
    const own = sel => $$(sel, group).filter(el => el.closest('[data-tabs]') === group);
    own('[data-tab]').forEach(btn => btn.addEventListener('click', () => {
      own('[data-tab]').forEach(b => b.setAttribute('aria-selected', String(b === btn)));
      own('[data-tab-panel]').forEach(p => { p.hidden = p.dataset.tabPanel !== btn.dataset.tab; });
    }));
  });

  // ── Copy-to-clipboard buttons ──
  document.addEventListener('click', async e => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    const text = $(btn.dataset.copy)?.textContent ?? '';
    try {
      await navigator.clipboard.writeText(text);
      toast('Disalin ke clipboard.');
    } catch {
      toast('Browser menolak akses clipboard. Salin manual dengan Ctrl+C.');
    }
  });

  initDatasets(routes, onEnter, () => current);
  initApiClients(routes, onEnter, () => current);
  initLandingCms(routes, onEnter);
  initSiteScan(routes, onEnter);
  initMonitor({ routes, api, esc, nf, fmtTime, toast, onEnter, getCurrent: () => current, setLogSite: s => setLogSite(s) });

  showView(location.hash.slice(1));
  refreshNavBadge();
}

// ═════════════════════════════ Shared helpers ═════════════════════════════

function fmtBytes(n) {
  if (n >= 1048576) return `${(n / 1048576).toFixed(1).replace('.', ',')} MB`;
  return `${Math.max(1, Math.round(n / 1024))} KB`;
}

function relTime(iso) {
  if (!iso) return 'Belum pernah';
  const sec = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
  if (sec < 60) return 'Baru saja';
  if (sec < 3600) return `${Math.floor(sec / 60)} menit lalu`;
  if (sec < 86400) return `${Math.floor(sec / 3600)} jam lalu`;
  return fmtTime(iso);
}

/** First CSV record of a file, read in the browser so the column pickers can be filled before upload. */
async function readCsvHeader(file) {
  const text = (await file.slice(0, 65536).text()).replace(/^﻿/, '');
  const out = [];
  let cur = '';
  let quoted = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (quoted) {
      if (c === '"' && text[i + 1] === '"') { cur += '"'; i++; } else if (c === '"') quoted = false; else cur += c;
    } else if (c === '"') quoted = true;
    else if (c === ',') { out.push(cur); cur = ''; }
    else if (c === '\n' || c === '\r') break;
    else cur += c;
  }
  out.push(cur);
  return out.map(h => h.trim());
}

function fillColumnSelects(columns, textSel, labelSel, current = {}) {
  const named = columns.filter(Boolean);
  const options = `<option value="">Otomatis</option>${named.map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('')}`;
  [textSel, labelSel].forEach(sel => { sel.innerHTML = options; });
  textSel.value = current.text ?? '';
  labelSel.value = current.label ?? '';
}

// ═════════════════════════════ Datasets & training ═════════════════════════════

function initDatasets(routes, onEnter) {
  const view = $('[data-datasets]'); // "Model AI" > "Dataset & pelatihan"
  if (!view) return;
  const canManage = view.dataset.canManage === '1';
  const itemUrl = (id, suffix = '') => routes.datasetItem.replace('{id}', id) + suffix;
  const form = $('#dataset-form');
  let items = [];
  let pollTimer = null;
  let lastState = null;
  // Assigned below when the add/edit form exists (datasets.manage only).
  let startEdit = () => {};
  let resetForm = () => {};

  async function load() {
    try {
      const res = await api(routes.datasets);
      items = res.data;
      renderTable();
      renderTraining(res.training, res);
    } catch (err) {
      $('#datasets-body').innerHTML = `<tr><td colspan="8" class="text-danger-text">${esc(err.message)}</td></tr>`;
    }
  }

  function renderTable() {
    const used = items.filter(d => d.enabled);
    const usedRows = used.reduce((n, d) => n + d.normal_rows + d.attack_rows, 0);
    $('#datasets-summary').textContent = `${used.length} dari ${items.length} dipakai · ${nf.format(usedRows)} baris`;

    $('#datasets-body').innerHTML = items.length ? items.map(d => `
      <tr>
        <td>
          <p class="font-medium text-slate-900 dark:text-slate-100">${esc(d.name)}</p>
          <p class="font-mono text-[13px] text-slate-600 dark:text-slate-400 break-all">${esc(d.filename)}</p>
          ${d.category ? `<span class="badge badge-neutral mt-1">${esc(d.category)}</span>` : ''}
          ${d.file_exists ? '' : '<span class="badge badge-blocked mt-1">File tidak ditemukan</span>'}
        </td>
        <td class="text-right tabular-nums text-slate-900 dark:text-slate-100">${nf.format(d.normal_rows + d.attack_rows)}</td>
        <td class="text-right tabular-nums text-slate-700 dark:text-slate-300">${nf.format(d.normal_rows)}</td>
        <td class="text-right tabular-nums text-slate-700 dark:text-slate-300">${nf.format(d.attack_rows)}</td>
        <td class="font-mono text-[13px] text-slate-700 dark:text-slate-300 whitespace-nowrap">${esc(d.text_column)} · ${esc(d.label_column)}</td>
        <td class="text-right tabular-nums whitespace-nowrap text-slate-700 dark:text-slate-300">${fmtBytes(d.size_bytes)}</td>
        <td>
          ${canManage
            ? `<label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" data-ds-toggle="${d.id}" ${d.enabled ? 'checked' : ''} class="size-4 accent-blue-700 dark:accent-blue-500"><span class="text-slate-800 dark:text-slate-200">${d.enabled ? 'Ya' : 'Tidak'}</span></label>`
            : (d.enabled ? '<span class="badge badge-allowed">Ya</span>' : '<span class="badge badge-neutral">Tidak</span>')}
        </td>
        <td>
          <div class="grid grid-cols-2 gap-1 min-w-44">
            <button type="button" class="btn btn-ghost btn-sm px-2" data-ds-preview="${d.id}" ${d.file_exists ? '' : 'disabled'}>Pratinjau</button>
            <a class="btn btn-ghost btn-sm px-2" href="${esc(itemUrl(d.id, '/download'))}">Unduh</a>
            ${canManage ? `
              <button type="button" class="btn btn-ghost btn-sm px-2" data-ds-edit="${d.id}">Ubah</button>
              <button type="button" class="btn btn-ghost btn-sm px-2 text-danger-text" data-ds-delete="${d.id}">Hapus</button>` : ''}
          </div>
        </td>
      </tr>`).join('')
      : '<tr><td colspan="8" class="text-slate-600 dark:text-slate-400">Belum ada dataset.</td></tr>';
  }

  function renderTraining(t, meta = null) {
    const running = ['queued', 'running'].includes(t.state);
    const status = $('#training-status');
    const result = $('#training-result');
    const btn = $('#train-start');

    if (meta) $('#retrain-notice').hidden = !meta.needs_retrain || running;
    if (btn) {
      btn.disabled = running;
      $('[data-label]', btn).textContent = running ? 'Sedang melatih…' : 'Latih ulang model';
    }

    const trainedAt = meta?.trained_at ?? null;
    if (running) {
      status.textContent = `Sedang melatih: ${t.step ?? 'menyiapkan'}… (dimulai ${fmtTime(t.started_at)} oleh ${t.started_by ?? '–'}). Halaman ini memperbarui status otomatis.`;
    } else if (trainedAt || meta === null) {
      status.textContent = trainedAt ? `Model yang aktif dilatih pada ${fmtTime(trainedAt)}.` : status.textContent;
    } else {
      status.textContent = 'Belum ada catatan pelatihan dari dashboard.';
    }

    result.hidden = !['success', 'failed'].includes(t.state);
    if (t.state === 'success') {
      const s = t.scores ?? {};
      result.className = 'text-sm text-slate-800 dark:text-slate-200';
      result.innerHTML = `Pelatihan terakhir selesai ${esc(fmtTime(t.finished_at))}: akurasi <strong>${esc(s.accuracy)}%</strong>, presisi ${esc(s.precision)}%, recall ${esc(s.recall)}%, F1 ${esc(s.f1)}%.
        <span class="block mt-1 text-slate-600 dark:text-slate-400">${esc(t.reload ?? '')}</span>`;
    } else if (t.state === 'failed') {
      result.className = 'text-sm text-danger-text';
      result.textContent = `Pelatihan gagal: ${t.error ?? 'lihat log.'} Model lama tetap dipakai.`;
    }

    $('#training-log-wrap').hidden = !t.log_tail;
    $('#training-log').textContent = t.log_tail ?? '';

    if (lastState && ['queued', 'running'].includes(lastState) && t.state === 'success') {
      // The metrics view is rendered from models/metrics.json on the server: reload it to show the new ones.
      toast('Model baru aktif. Memuat metrik terbaru…');
      setTimeout(() => { location.hash = 'model'; location.reload(); }, 1200);
    }
    lastState = t.state;

    clearTimeout(pollTimer);
    if (running) pollTimer = setTimeout(poll, 3000);
  }

  async function poll() {
    try {
      const t = await api(routes.training);
      if (['queued', 'running'].includes(t.state)) renderTraining(t);
      else load(); // finished: refresh needs_retrain + trained_at as well
    } catch {
      pollTimer = setTimeout(poll, 5000);
    }
  }

  async function startTraining() {
    try {
      const res = await api(routes.training, { method: 'POST' });
      lastState = 'queued';
      renderTraining({ ...res.training, log_tail: '' });
    } catch (err) {
      toast(err.message);
    }
  }

  $('#train-start')?.addEventListener('click', () => {
    if (window.confirm('Latih ulang model dengan semua dataset yang dipakai? Proses berjalan di latar belakang dan biasanya memakan 1–5 menit. Model lama tetap melayani deteksi sampai selesai.')) startTraining();
  });

  // ── Table actions ──
  $('#datasets-body').addEventListener('click', async e => {
    const preview = e.target.closest('[data-ds-preview]');
    const edit = e.target.closest('[data-ds-edit]');
    const del = e.target.closest('[data-ds-delete]');

    if (preview) {
      const d = items.find(x => x.id === Number(preview.dataset.dsPreview));
      try {
        const res = await api(itemUrl(d.id, '/preview'));
        $('#dataset-preview-title').textContent = `Pratinjau: ${d.name} (25 baris pertama)`;
        $('#dataset-preview-text').textContent = res.text_column;
        $('#dataset-preview-label').textContent = res.label_column;
        $('#dataset-preview-body').innerHTML = res.data.map((r, i) => `
          <tr>
            <td class="tabular-nums text-slate-600 dark:text-slate-400">${i + 1}</td>
            <td class="font-mono text-[13px] break-all text-slate-900 dark:text-slate-100">${esc(r.text)}</td>
            <td>${r.label === '1' || r.label === '1.0' ? '<span class="badge badge-blocked">1 · serangan</span>' : r.label === '0' || r.label === '0.0' ? '<span class="badge badge-allowed">0 · normal</span>' : `<span class="badge badge-neutral">${esc(r.label || 'kosong')}</span>`}</td>
          </tr>`).join('');
        $('#dataset-preview').showModal();
      } catch (err) {
        toast(err.message);
      }
    }

    if (edit) startEdit(items.find(x => x.id === Number(edit.dataset.dsEdit)));

    if (del) {
      const d = items.find(x => x.id === Number(del.dataset.dsDelete));
      if (!window.confirm(`Hapus dataset "${d.name}" beserta file ${d.filename}? Tindakan ini tidak bisa dibatalkan.`)) return;
      try {
        await api(itemUrl(d.id), { method: 'DELETE' });
        toast(`Dataset "${d.name}" dihapus.`);
        if (form && form.elements.id.value === String(d.id)) resetForm();
        load();
      } catch (err) {
        toast(err.message);
      }
    }
  });

  $('#datasets-body').addEventListener('change', async e => {
    const box = e.target.closest('[data-ds-toggle]');
    if (!box) return;
    const d = items.find(x => x.id === Number(box.dataset.dsToggle));
    const fd = new FormData();
    Object.entries({ name: d.name, category: d.category ?? '', description: d.description ?? '', text_column: d.text_column, label_column: d.label_column, enabled: box.checked ? '1' : '0' })
      .forEach(([k, v]) => fd.append(k, v));
    box.disabled = true;
    try {
      await api(itemUrl(d.id), { method: 'POST', body: fd });
      toast(box.checked ? `"${d.name}" dipakai untuk pelatihan berikutnya.` : `"${d.name}" tidak dipakai lagi.`);
    } catch (err) {
      toast(err.message);
    }
    load();
  });

  $$('[data-close-dialog]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));

  // ── Add / edit form ──
  if (form) {
    const textSel = $('#ds-text');
    const labelSel = $('#ds-label');
    const errorBox = $('#ds-error');
    const showError = msg => { errorBox.textContent = msg; errorBox.hidden = !msg; };

    form.elements.file.addEventListener('change', async () => {
      const file = form.elements.file.files[0];
      showError('');
      if (!file) return;
      try {
        fillColumnSelects(await readCsvHeader(file), textSel, labelSel);
      } catch {
        showError('File tidak bisa dibaca.');
      }
    });

    const hint = $('#ds-file-hint');
    hint.dataset.defaultHint = hint.textContent;

    resetForm = () => {
      form.reset();
      form.elements.id.value = '';
      fillColumnSelects([], textSel, labelSel);
      $('#ds-advanced').open = false;
      $('#dataset-form-title').textContent = 'Tambah dataset';
      hint.textContent = hint.dataset.defaultHint;
      $('#dataset-form-cancel').hidden = true;
      showError('');
    };

    startEdit = d => {
      resetForm();
      form.elements.id.value = d.id;
      form.elements.name.value = d.name;
      form.elements.category.value = d.category ?? '';
      form.elements.description.value = d.description ?? '';
      form.elements.enabled.checked = d.enabled;
      fillColumnSelects(d.columns, textSel, labelSel, { text: d.text_column, label: d.label_column });
      $('#dataset-form-title').textContent = `Ubah dataset: ${d.name}`;
      hint.textContent = 'Kosongkan bila tidak mengganti file. File baru menggantikan file lama.';
      $('#dataset-form-cancel').hidden = false;
      $('#ds-advanced').open = true;
      $('#dataset-form-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
      form.elements.name.focus({ preventScroll: true });
    };
    $('#dataset-form-cancel').addEventListener('click', () => resetForm());

    form.addEventListener('submit', async e => {
      e.preventDefault();
      showError('');
      const id = form.elements.id.value;
      const file = form.elements.file.files[0];
      if (!id && !file) return showError('Pilih file CSV terlebih dahulu.');

      const fd = new FormData(form);
      fd.delete('id');
      fd.set('enabled', form.elements.enabled.checked ? '1' : '0');
      if (!file) fd.delete('file');

      const btn = $('button[type="submit"]', form);
      const label = $('[data-label]', btn);
      btn.disabled = true;
      label.textContent = file ? 'Mengunggah & memeriksa…' : 'Menyimpan…';
      try {
        const res = await api(id ? itemUrl(id) : routes.datasetStore, { method: 'POST', body: fd });
        const d = res.data;
        const merged = Object.entries(res.label_counts ?? {}).map(([k, n]) => `${k}: ${nf.format(n)}`).join(', ');
        toast(`Dataset "${d.name}" disimpan: ${nf.format(d.normal_rows)} normal, ${nf.format(d.attack_rows)} serangan.${merged ? ` Label asli: ${merged}.` : ''}`);
        const retrain = $('#ds-retrain')?.checked && file && d.enabled;
        resetForm();
        await load();
        if (retrain) {
          await startTraining();
          view.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      } catch (err) {
        showError(err.message);
      } finally {
        btn.disabled = false;
        label.textContent = 'Unggah dataset';
      }
    });
  }

  onEnter.datasets = load;
}

// ═════════════════════════════ Connected websites (API clients) ═════════════════════════════

function initApiClients(routes, onEnter, getCurrent) {
  const view = $('[data-view="sites-keys"]');
  if (!view || view.dataset.canManageClients !== '1') return;
  const itemUrl = id => routes.clientItem.replace('{id}', id);
  let items = [];

  // Kuota mengikuti paket aktif; diperbarui tiap load() (juga lewat polling 15 detik).
  function renderQuota(meta) {
    const box = $('#client-quota');
    if (!box || !meta) return;
    if (meta.limit == null) { box.hidden = true; return; }
    const full = meta.used >= meta.limit;
    box.hidden = false;
    box.innerHTML = `<span>Paket <strong class="font-semibold">${esc(meta.plan)}</strong>: <strong class="font-semibold tabular-nums">${meta.used} dari ${meta.limit}</strong> website terdaftar (${meta.active} aktif).</span>`
      + (full ? ' <a href="/plans" class="font-medium text-blue-700 dark:text-blue-400 hover:underline">Batas penuh, naikkan paket</a>' : '');
    const submit = $('#client-form button[type="submit"]');
    if (submit) submit.disabled = full;
  }

  async function load() {
    try {
      const res = await api(routes.clients);
      items = res.data;
      renderQuota(res.meta);
      $('#clients-body').innerHTML = items.length ? items.map(c => `
        <tr>
          <td>
            <p class="font-medium text-slate-900 dark:text-slate-100">${esc(c.name)}</p>
            ${c.domain ? `<p class="text-slate-600 dark:text-slate-400">${esc(c.domain)}</p>` : ''}
          </td>
          <td class="font-mono text-[13px] text-slate-700 dark:text-slate-300 whitespace-nowrap">${esc(c.key_prefix)}…</td>
          <td>${c.enabled ? '<span class="badge badge-allowed">Aktif</span>' : '<span class="badge badge-neutral">' + (c.plan_locked ? 'Nonaktif (melebihi paket)' : 'Nonaktif') + '</span>'}</td>
          <td class="whitespace-nowrap text-slate-700 dark:text-slate-300">${esc(relTime(c.last_used_at))}</td>
          <td class="text-right tabular-nums text-slate-900 dark:text-slate-100">${nf.format(c.request_count)}</td>
          <td class="whitespace-nowrap text-right">
            <button type="button" class="btn btn-ghost btn-sm" data-client-domain="${c.id}">Ubah alamat</button>
            <button type="button" class="btn btn-ghost btn-sm" data-client-toggle="${c.id}">${c.enabled ? 'Nonaktifkan' : 'Aktifkan'}</button>
            <button type="button" class="btn btn-ghost btn-sm text-danger-text" data-client-delete="${c.id}">Hapus</button>
          </td>
        </tr>`).join('')
        : '<tr><td colspan="6" class="text-slate-600 dark:text-slate-400">Belum ada website terdaftar.</td></tr>';
    } catch (err) {
      $('#clients-body').innerHTML = `<tr><td colspan="6" class="text-danger-text">${esc(err.message)}</td></tr>`;
    }
  }

  $('#client-form').addEventListener('submit', async e => {
    e.preventDefault();
    const err = $('#client-error');
    err.hidden = true;
    const body = Object.fromEntries(new FormData(e.target));
    if (!body.name.trim()) { err.textContent = 'Isi nama website.'; err.hidden = false; return; }
    try {
      const res = await api(routes.clients, { method: 'POST', body });
      $('#client-new-name').textContent = res.data.name;
      $('#client-new-value').textContent = res.api_key;
      $('#client-new-key').hidden = false;
      e.target.reset();
      load();
    } catch (ex) {
      err.textContent = ex.message;
      err.hidden = false;
    }
  });

  $('#clients-body').addEventListener('click', async e => {
    const edit = e.target.closest('[data-client-domain]');
    if (edit) {
      const site = items.find(x => x.id === Number(edit.dataset.clientDomain));
      const domain = window.prompt(`Alamat website ${site.name} (mis. toko-anda.com):`, site.domain ?? '');
      if (domain === null) return;
      try {
        await api(itemUrl(site.id), { method: 'PATCH', body: { domain: domain.trim() } });
        toast('Alamat website disimpan.');
        load();
      } catch (err) {
        toast(err.message);
      }
      return;
    }
    const toggle = e.target.closest('[data-client-toggle]');
    const del = e.target.closest('[data-client-delete]');
    const c = items.find(x => x.id === Number((toggle ?? del)?.dataset.clientToggle ?? (toggle ?? del)?.dataset.clientDelete));
    if (!c) return;
    try {
      if (toggle) {
        await api(itemUrl(c.id), { method: 'PATCH', body: { enabled: !c.enabled } });
        toast(c.enabled ? `${c.name} dinonaktifkan. Request dengan kuncinya akan ditolak.` : `${c.name} diaktifkan kembali.`);
      } else {
        if (!window.confirm(`Hapus ${c.name}? Website itu tidak bisa lagi memakai kuncinya. Log lama tetap disimpan.`)) return;
        await api(itemUrl(c.id), { method: 'DELETE' });
        toast(`${c.name} dihapus.`);
      }
      load();
    } catch (ex) {
      toast(ex.message);
    }
  });

  onEnter['sites-keys'] = load;
  setInterval(() => { if (getCurrent() === 'sites-keys' && !document.hidden) load(); }, 15000);
}

// ═════════════════════════════ Landing Page (Beranda) CMS ═════════════════════════════

function initLandingCms(routes, onEnter) {
  const view = $('[data-landing-cms]');
  if (!view || !routes.landing) return;

  let state = { contact: {}, testimonials: [], projects: [], messages: [] };
  const tmUrl = id => routes.landingTestimonialItem.replace('{id}', encodeURIComponent(id));
  const pjUrl = id => routes.landingProjectItem.replace('{id}', encodeURIComponent(id));
  const msgUrl = id => routes.landingMessageItem.replace('{id}', encodeURIComponent(id));

  function renderContactAndMessages() {
    const form = $('#landing-contact-form');
    if (form && state.contact) {
      form.elements.email.value = state.contact.email ?? '';
      form.elements.phone.value = state.contact.phone ?? '';
      form.elements.location.value = state.contact.location ?? '';
    }

    const msgs = state.messages ?? [];
    const countEl = $('#landing-messages-count');
    if (countEl) countEl.textContent = `${nf.format(msgs.length)} pesan`;

    const body = $('#landing-messages-body');
    if (body) {
      body.innerHTML = msgs.length
        ? msgs.map(m => `
          <tr>
            <td class="whitespace-nowrap text-slate-700 dark:text-slate-300">${esc(fmtTime(m.created_at))}</td>
            <td>
              <p class="font-medium text-slate-900 dark:text-slate-100">${esc(m.name)}</p>
              <a href="mailto:${esc(m.email)}" class="text-blue-700 dark:text-blue-400 hover:underline">${esc(m.email)}</a>
            </td>
            <td class="max-w-lg whitespace-pre-wrap break-words text-slate-800 dark:text-slate-200">${esc(m.message)}</td>
            <td class="font-mono text-[13px] text-slate-700 dark:text-slate-300 whitespace-nowrap">${esc(m.ip_address ?? '–')}</td>
            <td class="whitespace-nowrap text-right">
              <button type="button" class="btn btn-ghost btn-sm text-danger-text" data-msg-delete="${m.id}">Hapus</button>
            </td>
          </tr>`).join('')
        : '<tr><td colspan="5" class="text-slate-600 dark:text-slate-400">Belum ada pesan masuk dari pengunjung beranda.</td></tr>';
    }
  }

  function renderTestimonials() {
    const items = state.testimonials ?? [];
    const countEl = $('#testimonials-count');
    if (countEl) countEl.textContent = `${nf.format(items.length)} testimoni`;

    const body = $('#testimonials-body');
    if (body) {
      body.innerHTML = items.length
        ? items.map(t => `
          <tr>
            <td>
              <p class="font-medium text-slate-900 dark:text-slate-100">${esc(t.name)}</p>
              <p class="text-slate-600 dark:text-slate-400">${esc(t.role)}</p>
            </td>
            <td class="max-w-lg text-slate-800 dark:text-slate-200">&ldquo;${esc(t.quote)}&rdquo;</td>
            <td class="whitespace-nowrap text-right">
              <button type="button" class="btn btn-ghost btn-sm" data-tm-edit="${esc(t.id)}">Ubah</button>
              <button type="button" class="btn btn-ghost btn-sm text-danger-text" data-tm-delete="${esc(t.id)}">Hapus</button>
            </td>
          </tr>`).join('')
        : '<tr><td colspan="3" class="text-slate-600 dark:text-slate-400">Belum ada testimoni. Tambahkan testimoni di sebelah kanan agar tampil di Beranda.</td></tr>';
    }
  }

  function renderProjects() {
    const items = state.projects ?? [];
    const countEl = $('#projects-count');
    if (countEl) countEl.textContent = `${nf.format(items.length)} proyek`;

    const body = $('#projects-body');
    if (body) {
      body.innerHTML = items.length
        ? items.map(p => `
          <tr>
            <td class="font-medium text-slate-900 dark:text-slate-100">${esc(p.name)}</td>
            <td class="text-slate-700 dark:text-slate-300">${esc(p.category)}</td>
            <td class="tabular-nums text-slate-700 dark:text-slate-300">${esc(p.year)}</td>
            <td class="whitespace-nowrap text-right">
              <button type="button" class="btn btn-ghost btn-sm" data-pj-edit="${esc(p.id)}">Ubah</button>
              <button type="button" class="btn btn-ghost btn-sm text-danger-text" data-pj-delete="${esc(p.id)}">Hapus</button>
            </td>
          </tr>`).join('')
        : '<tr><td colspan="4" class="text-slate-600 dark:text-slate-400">Belum ada proyek/website. Tambahkan proyek di sebelah kanan agar tampil di Beranda.</td></tr>';
    }
  }

  async function load() {
    try {
      state = await api(routes.landing);
      renderContactAndMessages();
      renderTestimonials();
      renderProjects();
    } catch (err) {
      toast(err.message);
    }
  }

  // ── Contact form ──
  $('#landing-contact-form')?.addEventListener('submit', async e => {
    e.preventDefault();
    const err = $('#lc-error');
    err.hidden = true;
    const body = Object.fromEntries(new FormData(e.target));
    try {
      const res = await api(routes.landingContact, { method: 'PUT', body });
      state.contact = res.contact;
      toast(res.message);
    } catch (ex) {
      err.textContent = ex.message;
      err.hidden = false;
    }
  });

  // ── Delete incoming visitor messages ──
  $('#landing-messages-body')?.addEventListener('click', async e => {
    const btn = e.target.closest('[data-msg-delete]');
    if (!btn) return;
    const id = Number(btn.dataset.msgDelete);
    const msg = (state.messages ?? []).find(m => m.id === id);
    if (!msg) return;
    if (!window.confirm(`Hapus pesan dari "${msg.name}" (${msg.email})?`)) return;
    try {
      const res = await api(msgUrl(id), { method: 'DELETE' });
      state.messages = state.messages.filter(m => m.id !== id);
      renderContactAndMessages();
      toast(res.message);
    } catch (ex) {
      toast(ex.message);
    }
  });

  // ── Testimonials CRUD ──
  const tmForm = $('#testimonial-form');
  const tmCancel = $('#testimonial-form-cancel');
  const tmTitle = $('#testimonial-form-title');
  const tmError = $('#tm-error');

  function resetTmForm() {
    if (!tmForm) return;
    tmForm.reset();
    tmForm.elements.id.value = '';
    tmTitle.textContent = 'Tambah testimoni';
    tmCancel.hidden = true;
    tmError.hidden = true;
  }

  tmCancel?.addEventListener('click', resetTmForm);

  tmForm?.addEventListener('submit', async e => {
    e.preventDefault();
    tmError.hidden = true;
    const body = Object.fromEntries(new FormData(tmForm));
    if (!body.name.trim() || !body.role.trim() || !body.quote.trim()) {
      tmError.textContent = 'Nama, jabatan/organisasi, dan kutipan testimoni wajib diisi.';
      tmError.hidden = false;
      return;
    }
    try {
      const res = await api(routes.landingTestimonials, { method: 'POST', body });
      state.testimonials = res.testimonials;
      renderTestimonials();
      resetTmForm();
      toast(res.message);
    } catch (ex) {
      tmError.textContent = ex.message;
      tmError.hidden = false;
    }
  });

  $('#testimonials-body')?.addEventListener('click', async e => {
    const edit = e.target.closest('[data-tm-edit]');
    const del = e.target.closest('[data-tm-delete]');
    const id = (edit ?? del)?.dataset.tmEdit ?? (edit ?? del)?.dataset.tmDelete;
    const item = (state.testimonials ?? []).find(t => t.id === id);
    if (!item) return;

    if (edit && tmForm) {
      tmForm.elements.id.value = item.id;
      tmForm.elements.name.value = item.name;
      tmForm.elements.role.value = item.role;
      tmForm.elements.quote.value = item.quote;
      tmTitle.textContent = `Ubah testimoni: ${item.name}`;
      tmCancel.hidden = false;
      tmError.hidden = true;
      $('#testimonial-form-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      tmForm.elements.name.focus({ preventScroll: true });
    } else if (del) {
      if (!window.confirm(`Hapus testimoni dari "${item.name}"?`)) return;
      try {
        const res = await api(tmUrl(item.id), { method: 'DELETE' });
        state.testimonials = res.testimonials;
        renderTestimonials();
        if (tmForm?.elements.id.value === item.id) resetTmForm();
        toast(res.message);
      } catch (ex) {
        toast(ex.message);
      }
    }
  });

  // ── Projects CRUD ──
  const pjForm = $('#project-form');
  const pjCancel = $('#project-form-cancel');
  const pjTitle = $('#project-form-title');
  const pjError = $('#pj-error');

  function resetPjForm() {
    if (!pjForm) return;
    pjForm.reset();
    pjForm.elements.id.value = '';
    pjTitle.textContent = 'Tambah proyek';
    pjCancel.hidden = true;
    pjError.hidden = true;
  }

  pjCancel?.addEventListener('click', resetPjForm);

  pjForm?.addEventListener('submit', async e => {
    e.preventDefault();
    pjError.hidden = true;
    const body = Object.fromEntries(new FormData(pjForm));
    if (!body.name.trim() || !body.category.trim() || !body.year.trim()) {
      pjError.textContent = 'Nama proyek, kategori, dan tahun wajib diisi.';
      pjError.hidden = false;
      return;
    }
    try {
      const res = await api(routes.landingProjects, { method: 'POST', body });
      state.projects = res.projects;
      renderProjects();
      resetPjForm();
      toast(res.message);
    } catch (ex) {
      pjError.textContent = ex.message;
      pjError.hidden = false;
    }
  });

  $('#projects-body')?.addEventListener('click', async e => {
    const edit = e.target.closest('[data-pj-edit]');
    const del = e.target.closest('[data-pj-delete]');
    const id = (edit ?? del)?.dataset.pjEdit ?? (edit ?? del)?.dataset.pjDelete;
    const item = (state.projects ?? []).find(p => p.id === id);
    if (!item) return;

    if (edit && pjForm) {
      pjForm.elements.id.value = item.id;
      pjForm.elements.name.value = item.name;
      pjForm.elements.category.value = item.category;
      pjForm.elements.year.value = item.year;
      pjForm.elements.icon.value = item.icon ?? 'globe';
      pjTitle.textContent = `Ubah proyek: ${item.name}`;
      pjCancel.hidden = false;
      pjError.hidden = true;
      $('#project-form-card')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      pjForm.elements.name.focus({ preventScroll: true });
    } else if (del) {
      if (!window.confirm(`Hapus proyek "${item.name}" dari daftar beranda?`)) return;
      try {
        const res = await api(pjUrl(item.id), { method: 'DELETE' });
        state.projects = res.projects;
        renderProjects();
        if (pjForm?.elements.id.value === item.id) resetPjForm();
        toast(res.message);
      } catch (ex) {
        toast(ex.message);
      }
    }
  });

  onEnter['landing-contact'] = load;
  onEnter['landing-testimonials'] = load;
}

// ═════════════════════════════ Login ═════════════════════════════

function initLogin() {
  $$('[data-toggle-password]').forEach(btn => btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.togglePassword);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(show));
    btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    swapIcon($('svg', btn), show ? EyeOff : Eye);
  }));

  $$('[data-demo-email]').forEach(btn => btn.addEventListener('click', () => {
    $('#email').value = btn.dataset.demoEmail;
    $('#password').value = 'password123';
    $('#password').closest('form').querySelector('[type="submit"]').focus();
  }));
}

createIcons({ icons: ICONS });
initTheme();
const appRoot = document.getElementById('app');
if (appRoot) initDashboard(appRoot, initIntro(appRoot));
initLogin();
