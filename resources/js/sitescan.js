// Halaman "Uji Keamanan Website". Semua teks dari server/target masuk DOM lewat textContent
// (hasil pemindaian memuat data dari situs yang dipindai = input tak tepercaya).

const SEV = { critical: 'Kritis', high: 'Tinggi', medium: 'Sedang', low: 'Rendah', info: 'Info' };
const STATUS = { queued: 'Dalam antrian', running: 'Berjalan', done: 'Selesai', failed: 'Gagal' };
const POLL_MS = 2500;

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

async function call(url, { method = 'GET', body } = {}) {
  const res = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), ...(body ? { 'Content-Type': 'application/json' } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  let data = null;
  try { data = await res.json(); } catch { /* non-JSON */ }
  if (res.status === 401) { window.location.href = '/login'; throw new Error('Sesi berakhir.'); }
  if (!res.ok) {
    const fieldErrors = data?.errors ? Object.values(data.errors).flat().join(' ') : '';
    throw new Error(fieldErrors || data?.message || ({ 403: 'Hanya admin yang boleh memakai fitur ini.', 419: 'Sesi kedaluwarsa. Muat ulang halaman.', 429: 'Terlalu banyak permintaan. Tunggu sebentar.' }[res.status] ?? `Permintaan gagal (HTTP ${res.status}).`));
  }
  return data;
}

function el(tag, props = {}, ...children) {
  const n = document.createElement(tag);
  for (const [k, v] of Object.entries(props)) {
    if (k === 'class') n.className = v;
    else if (k === 'text') n.textContent = v;
    else if (k.startsWith('data-') || k.startsWith('aria-') || k === 'role' || k === 'href' || k === 'type' || k === 'download') n.setAttribute(k, v);
  }
  n.append(...children.filter((c) => c != null));
  return n;
}

const sevChip = (sev) => el('span', { class: 'ss-sev', 'data-sev': sev, text: SEV[sev] ?? sev });
const fmt = (iso) => (iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '');

export function initSiteScan(routes, onEnter) {
  const view = document.querySelector('[data-view="sitescan"]');
  if (!view || !routes.sitescans) return;

  const form = document.getElementById('ss-form');
  const consent = document.getElementById('ss-consent');
  const submit = document.getElementById('ss-submit');
  const errBox = document.getElementById('ss-error');
  const list = document.getElementById('ss-list');
  const empty = document.getElementById('ss-empty');
  const detail = document.getElementById('ss-detail');
  const live = document.getElementById('ss-live');

  const SEL_KEY = 'jagain-sitescan-selected';
  let selected = null;
  try { selected = Number(localStorage.getItem(SEL_KEY)) || null; } catch { /* storage diblokir */ }
  const remember = (id) => { selected = id; try { localStorage.setItem(SEL_KEY, String(id)); } catch { /* abaikan */ } };
  let timer = null;
  let lastAnnounce = '';
  const itemUrl = (id) => routes.sitescanItem.replace('{id}', id);

  const showError = (msg) => { errBox.textContent = msg ?? ''; errBox.hidden = !msg; };
  const syncSubmit = () => { submit.disabled = !consent.checked || submit.dataset.busy === '1'; };
  consent.addEventListener('change', syncSubmit);
  syncSubmit();

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    showError('');
    if (!consent.checked) { showError('Centang pernyataan wewenang terlebih dahulu.'); return; }
    const scopes = [...form.querySelectorAll('input[name="scopes"]:checked')].map((i) => i.value);
    submit.dataset.busy = '1';
    syncSubmit();
    try {
      const res = await call(routes.sitescans, { method: 'POST', body: { domain: form.domain.value.trim(), scopes, depth: form.depth.value, consent: consent.checked } });
      remember(res.data.id);
      consent.checked = false;
      form.domain.value = '';
      await refresh();
      announce(`Pemindaian ${res.data.domain} dimulai.`);
    } catch (err) {
      showError(err.message);
    } finally {
      submit.dataset.busy = '0';
      syncSubmit();
    }
  });

  document.getElementById('ss-refresh').addEventListener('click', () => refresh());

  function announce(msg) {
    if (msg === lastAnnounce) return;
    lastAnnounce = msg;
    live.textContent = msg;
  }

  async function refresh() {
    let rows;
    try { rows = (await call(routes.sitescans)).data; } catch (err) { showError(err.message); return; }
    renderList(rows);
    // Pilihan tersimpan milik riwayat yang sudah tidak ada (mis. dihapus): kembali ke yang terbaru.
    if ((selected == null || !rows.some((r) => r.id === selected)) && rows[0]) remember(rows[0].id);
    if (selected != null) await loadDetail(selected);
    schedule(rows.some((r) => r.status === 'queued' || r.status === 'running'));
  }

  function schedule(active) {
    clearTimeout(timer);
    if (active && !view.hidden) timer = setTimeout(refresh, POLL_MS);
  }

  function renderList(rows) {
    list.replaceChildren();
    empty.hidden = rows.length > 0;
    for (const r of rows) {
      const btn = el('button', { type: 'button', class: 'block w-full px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60', 'aria-pressed': String(r.id === selected) },
        el('span', { class: 'flex items-center justify-between gap-2' },
          el('span', { class: 'font-medium break-all', text: r.domain }),
          el('span', { class: 'badge badge-neutral', text: STATUS[r.status] ?? r.status })),
        el('span', { class: 'mt-1 block text-sm text-slate-600 dark:text-slate-400', text: `${fmt(r.created_at)}${r.scan_count > 1 ? ' · dipindai ' + r.scan_count + 'x' : ''}` }));
      if (r.id === selected) btn.classList.add('bg-slate-50', 'dark:bg-slate-800/60');
      btn.addEventListener('click', () => { remember(r.id); refresh(); });
      list.append(el('li', {}, btn));
    }
  }

  async function loadDetail(id) {
    let s;
    try { s = (await call(itemUrl(id))).data; } catch (err) { detail.replaceChildren(el('p', { class: 'text-sm text-danger-text', text: err.message })); return; }
    renderDetail(s);
    if (s.status === 'queued' || s.status === 'running') announce(`${s.domain}: ${s.stage ?? STATUS[s.status]}, ${s.progress}%`);
    else announce(`Pemindaian ${s.domain} ${STATUS[s.status].toLowerCase()}.`);
  }

  // Perbandingan dengan pemindaian sebelumnya pada domain yang sama (berguna saat presentasi: sebelum/sesudah perbaikan).
  function compareLine(s) {
    const p = s.previous_summary;
    const base = `Pemindaian ke-${s.scan_count ?? 1} untuk domain ini.`;
    if (!p || !s.summary) return el('p', { class: 'mt-3 text-sm text-slate-600 dark:text-slate-400', text: base });
    const delta = Object.keys(SEV).filter((k) => k !== 'info').map((k) => {
      const d = (s.summary[k] ?? 0) - (p[k] ?? 0);
      return d === 0 ? null : `${SEV[k]} ${d > 0 ? '+' : ''}${d}`;
    }).filter(Boolean);
    return el('p', { class: 'mt-3 text-sm text-slate-600 dark:text-slate-400', text: `${base} Dibanding sebelumnya: ${delta.length ? delta.join(', ') : 'tidak ada perubahan'}.` });
  }

  function renderDetail(s) {
    const open = new Set([...detail.querySelectorAll('details[open]')].map((d) => d.dataset.id));
    const head = el('div', { class: 'flex flex-wrap items-start justify-between gap-3' },
      el('div', {}, el('h3', { class: 'text-base break-all', text: s.domain }),
        el('p', { class: 'mt-1 text-sm text-slate-600 dark:text-slate-400', text: `${STATUS[s.status] ?? s.status} · ${fmt(s.created_at)} · cakupan: ${(s.scopes || []).join(', ')}` })));
    if (s.status === 'done' || s.status === 'failed') {
      head.append(el('a', { class: 'btn btn-secondary', href: `${itemUrl(s.id)}/report`, download: '' }, 'Unduh laporan (Word)'));
    }
    const parts = [head];

    if (s.status === 'queued' || s.status === 'running') {
      const bar = el('div', { class: 'ss-bar', role: 'progressbar', 'aria-label': 'Progres pemindaian', 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String(s.progress) }, el('i', {}));
      bar.firstChild.style.width = `${s.progress}%`;
      parts.push(el('div', { class: 'mt-4' }, el('p', { class: 'mb-2 text-sm', text: `${s.stage ?? ''} (${s.progress}%)` }), bar));
    }
    if (s.status === 'failed' && s.error) {
      parts.push(el('p', { role: 'alert', class: 'mt-4 rounded-lg border border-danger-line bg-danger-soft px-4 py-3 text-sm text-danger-text', text: s.error }));
    }
    if (s.summary) {
      const row = el('div', { class: 'mt-4 flex flex-wrap gap-2' });
      for (const k of Object.keys(SEV)) row.append(el('span', { class: 'ss-sev', 'data-sev': k, text: `${SEV[k]}: ${s.summary[k] ?? 0}` }));
      parts.push(row);
      parts.push(compareLine(s));
    }
    if (s.tool_versions && Object.keys(s.tool_versions).length) {
      parts.push(el('p', { class: 'mt-3 text-sm text-slate-600 dark:text-slate-400', text: 'Tool: ' + Object.entries(s.tool_versions).map(([k, v]) => `${k} ${v}`).join('; ') }));
    }
    if (s.findings?.length) {
      const wrap = el('div', { class: 'mt-4 grid gap-2' });
      for (const f of s.findings) {
        const d = el('details', { class: 'ss-finding rounded-lg border border-slate-200 dark:border-slate-700', 'data-id': String(f.id) },
          el('summary', {}, sevChip(f.severity), el('span', { class: 'font-medium', text: f.title })),
          el('div', { class: 'grid gap-3 border-t border-slate-200 px-4 py-3 text-sm dark:border-slate-700' },
            el('div', {}, el('h4', { class: 'font-semibold', text: 'Bukti' }), el('p', { class: 'break-words', text: f.evidence })),
            el('div', {}, el('h4', { class: 'font-semibold', text: 'Mengapa berisiko' }), el('p', { text: f.why })),
            el('div', {}, el('h4', { class: 'font-semibold', text: 'Saran perbaikan' }), el('p', { text: f.fix })),
            f.advice_source === 'static' ? el('p', { class: 'text-slate-600 dark:text-slate-400', text: 'Saran bersifat standar per kategori (belum dibuat oleh AI).' }) : null));
        if (open.has(String(f.id))) d.open = true;
        wrap.append(d);
      }
      parts.push(wrap);
    } else if (s.status === 'done') {
      parts.push(el('p', { class: 'mt-4 text-sm', text: 'Tidak ada temuan pada cakupan yang dipindai.' }));
    }
    detail.replaceChildren(...parts);
  }

  onEnter.sitescan = () => refresh();
  if (location.hash === '#sitescan') refresh();
}
