// Pemantauan website milik sendiri: pilihan website di Log forensik, daftar pengunjung + blokir,
// kartu kesehatan di Dashboard, dan pop-up peringatan.
// Semua teks dari server masuk DOM lewat esc() atau textContent (IP, user agent = input pengunjung).
import { Chart, LineController, LineElement, PointElement } from 'chart.js';

Chart.register(LineController, LineElement, PointElement);

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const SEEN_KEY = 'jagain-alerts-seen';

const STATUS = {
  normal: '<span class="badge badge-allowed">Normal</span>',
  attacked: '<span class="badge badge-warn">Diserang</span>',
  down: '<span class="badge badge-blocked">Down</span>',
  unchecked: '<span class="badge badge-neutral">Belum dicek</span>',
};
const KIND = { warn: 'Diperingatkan', throttle: 'Dibatasi', temp: 'Diblokir sementara', permanent: 'Diblokir tetap', allow: 'Daftar aman' };
const PRIVATE_IP = /^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/;

export function initMonitor({ routes, api, esc, nf, fmtTime, toast, onEnter, getCurrent, setLogSite }) {
  if (!routes.monitor) return;
  const siteUrl = (id, path = '') => routes.clientItem.replace('{id}', id) + path;
  const select = $('#logs-site');
  let siteId = '';
  let data = { visitors: [], blocks: [], rules: null };
  let tab = 'log';

  // ── Log forensik: satu website pada satu waktu ──
  async function loadSites() {
    if (!select) return;
    const res = await api(routes.clients);
    const options = res.data.map(c => `<option value="${c.id}">${esc(c.name)}</option>`);
    if (select.dataset.local === '1' || !options.length) options.push('<option value="none">Inspeksi dashboard (tanpa website)</option>');
    select.innerHTML = options.join('');
    if ([...select.options].some(o => o.value === siteId)) select.value = siteId;
    choose(select.value);
  }

  function choose(id) {
    siteId = id;
    if (select) select.value = id;
    setLogSite(id);
    const hasSite = /^\d+$/.test(id);
    $('#logs-tabs').hidden = !hasSite;
    showTab(hasSite ? tab : 'log');
  }

  function showTab(name) {
    tab = name;
    $$('#logs-tabs button').forEach(b => b.setAttribute('aria-selected', String(b.dataset.logTab === name)));
    $('#logs-panel').hidden = name !== 'log';
    $('#visitors-panel').hidden = name !== 'visitors';
    if (name === 'visitors') loadVisitors();
  }

  select?.addEventListener('change', e => { e.stopPropagation(); choose(select.value); });
  select?.addEventListener('input', e => e.stopPropagation());
  $$('#logs-tabs button').forEach(b => b.addEventListener('click', () => showTab(b.dataset.logTab)));

  // loadSites() memilih website lalu memuat tabelnya.
  onEnter.logs = () => { loadSites().catch(err => toast(err.message)); };
  // Tautan "Log #123" dari menu Inspeksi menunjuk log tanpa website.
  document.addEventListener('click', e => { if (e.target.closest('[data-open-log]')) { siteId = 'none'; tab = 'log'; } });

  // ── Daftar pengunjung & blokir ──
  const device = id => (!id ? 'Seluruh IP' : id.startsWith('ua-') ? `Tanpa cookie (${id.slice(3, 7)})` : id.slice(0, 6).toUpperCase());
  const browser = ua => {
    if (!ua) return 'Tidak diketahui';
    if (ua === 'jagain.id health check') return 'Cek kesehatan jagain.id';
    const name = ['Edg', 'OPR', 'Firefox', 'Chrome', 'Safari', 'curl', 'python', 'bot'].find(n => ua.toLowerCase().includes(n.toLowerCase()));
    const os = ['Windows', 'Android', 'iPhone', 'Mac OS', 'Linux'].find(n => ua.includes(n));
    return `${{ Edg: 'Edge', OPR: 'Opera' }[name] ?? name ?? 'Klien lain'}${os ? ` di ${os}` : ''}`;
  };
  const until = b => (b.expires_at ? ` sampai ${fmtTime(b.expires_at)}` : '');

  async function loadVisitors() {
    if (!/^\d+$/.test(siteId)) return;
    try {
      data = await api(siteUrl(siteId, '/visitors'));
    } catch (err) {
      toast(err.message);
      return;
    }
    $('#visitors-body').innerHTML = data.visitors.length ? data.visitors.map((v, i) => `
      <tr>
        <td class="font-mono text-[13px] text-slate-900 dark:text-slate-100">${esc(v.ip_address)}</td>
        <td><p class="font-mono text-[13px]">${esc(device(v.device_id))}</p><p class="text-[13px] text-slate-600 dark:text-slate-400" title="${esc(v.user_agent)}">${esc(browser(v.user_agent))}</p></td>
        <td class="text-right tabular-nums">${nf.format(v.requests)}</td>
        <td class="text-right tabular-nums ${v.attacks ? 'text-danger-text font-medium' : ''}">${nf.format(v.attacks)}</td>
        <td class="whitespace-nowrap">${esc(fmtTime(v.last_seen_at))}</td>
        <td>${v.trusted ? '<span class="badge badge-info">Pemilik</span>' : v.block ? `<span class="badge ${v.block.kind === 'warn' ? 'badge-warn' : v.block.kind === 'allow' ? 'badge-info' : 'badge-blocked'}">${KIND[v.block.kind]}</span>` : '<span class="badge badge-allowed">Normal</span>'}</td>
        <td class="whitespace-nowrap text-right">
          ${v.trusted ? '' : v.block ? `<button type="button" class="btn btn-ghost btn-sm" data-unblock="${v.block.id}">${v.block.kind === 'allow' ? 'Hapus dari daftar aman' : 'Buka blokir'}</button>` : ''}
          ${v.trusted ? '' : `<button type="button" class="btn btn-secondary btn-sm" data-act="${i}">Tindak</button>`}
        </td>
      </tr>`).join('')
      : '<tr><td colspan="7" class="text-slate-600 dark:text-slate-400">Belum ada pengunjung tercatat. Pastikan website memakai kode integrasi terbaru di menu Panduan &amp; middleware.</td></tr>';

    $('#blocks-body').innerHTML = data.blocks.length ? data.blocks.map(b => `
      <tr>
        <td class="font-mono text-[13px]">${esc(b.ip_address)}</td>
        <td class="font-mono text-[13px]">${esc(device(b.device_id))}</td>
        <td>${KIND[b.kind]}${esc(until(b))}</td>
        <td>${esc(b.reason)}</td>
        <td class="text-right"><button type="button" class="btn btn-ghost btn-sm" data-unblock="${b.id}">${b.kind === 'allow' ? 'Hapus' : 'Buka blokir'}</button></td>
      </tr>`).join('')
      : '<tr><td colspan="5" class="text-slate-600 dark:text-slate-400">Tidak ada yang sedang diblokir atau masuk daftar aman.</td></tr>';

    const form = $('#rules-form');
    if (!form.contains(document.activeElement)) Object.entries(data.rules).forEach(([k, v]) => { form.elements[k].value = v; });
  }

  const dialog = $('#block-dialog');
  const form = $('#block-form');
  function openBlockDialog(site, ip, deviceId) {
    form.reset();
    form.dataset.site = site;
    form.elements.ip_address.value = ip;
    $('#block-ip').textContent = ip;
    $('#block-private').hidden = !PRIVATE_IP.test(ip);
    form.querySelector('input[name="scope"][value="device"]').disabled = !deviceId;
    form.dataset.device = deviceId ?? '';
    $('#block-device').textContent = deviceId ? device(deviceId) : 'tidak diketahui';
    if (!deviceId) form.querySelector('input[name="scope"][value="ip"]').checked = true;
    dialog?.showModal();
  }

  form?.addEventListener('submit', async e => {
    e.preventDefault();
    const f = new FormData(form);
    const [kind, minutes] = String(f.get('action')).split(':');
    const wholeIp = f.get('scope') === 'ip';
    if (wholeIp && kind !== 'warn' && kind !== 'allow' && !window.confirm(`Blokir seluruh IP ${f.get('ip_address')}? Semua orang di jaringan itu ikut terkena, termasuk mungkin Anda. Pasang "Link akses pemilik" dulu bila Anda memakai jaringan yang sama.`)) return;
    try {
      await api(siteUrl(form.dataset.site, '/blocks'), {
        method: 'POST',
        body: {
          ip_address: f.get('ip_address'),
          device_id: wholeIp ? null : form.dataset.device,
          kind,
          minutes: minutes ? Number(minutes) : null,
          all_sites: f.has('all_sites'),
        },
      });
      dialog.close();
      toast(kind === 'warn' ? 'Peringatan akan tampil pada kunjungan berikutnya.' : kind === 'allow' ? 'Dimasukkan ke daftar aman.' : 'Blokir diterapkan.');
      loadVisitors();
    } catch (err) {
      toast(err.message);
    }
  });

  $('#visitors-panel')?.addEventListener('click', async e => {
    const act = e.target.closest('[data-act]');
    const unblock = e.target.closest('[data-unblock]');
    if (act) {
      const v = data.visitors[Number(act.dataset.act)];
      openBlockDialog(siteId, v.ip_address, v.device_id);
    }
    if (unblock) {
      try {
        await api(siteUrl(siteId, `/blocks/${unblock.dataset.unblock}`), { method: 'DELETE' });
        toast('Blokir dibuka.');
        loadVisitors();
      } catch (err) {
        toast(err.message);
      }
    }
  });

  $('#ip-form')?.addEventListener('submit', e => {
    e.preventDefault();
    openBlockDialog(siteId, e.target.elements.ip.value.trim(), null);
  });

  $('#rules-form')?.addEventListener('submit', async e => {
    e.preventDefault();
    try {
      await api(siteUrl(siteId, '/rules'), { method: 'PATCH', body: Object.fromEntries(new FormData(e.target)) });
      toast('Aturan blokir otomatis disimpan.');
    } catch (err) {
      toast(err.message);
    }
  });

  $('#owner-link-btn')?.addEventListener('click', async () => {
    if (!window.confirm('Buat link akses pemilik baru? Link lama untuk website ini tidak berlaku lagi.')) return;
    try {
      const res = await api(siteUrl(siteId, '/owner-link'), { method: 'POST' });
      $('#owner-link').textContent = res.link;
      $('#owner-link-box').hidden = false;
    } catch (err) {
      toast(err.message);
    }
  });

  setInterval(() => { if (getCurrent() === 'logs' && tab === 'visitors' && !document.hidden) loadVisitors(); }, 10000);

  // ── Dashboard: kartu kesehatan website ──
  const charts = new Map();
  const grid = $('#health-grid');
  const css = name => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

  function renderHealth(sites) {
    if (!grid) return;
    $('#health-section').hidden = !sites.length;
    const keep = new Set(sites.map(s => String(s.id)));
    charts.forEach((entry, id) => { if (!keep.has(id)) { entry.chart.destroy(); entry.card.remove(); charts.delete(id); } });

    sites.forEach(site => {
      const id = String(site.id);
      let entry = charts.get(id);
      if (!entry) {
        const card = document.createElement('div');
        card.className = 'card p-5';
        card.innerHTML = `
          <div class="flex items-start justify-between gap-3">
            <p class="min-w-0 truncate font-medium text-slate-900 dark:text-slate-100" data-name></p>
            <span data-status></span>
          </div>
          <p class="mt-1 text-sm text-slate-600 dark:text-slate-400" data-info></p>
          <div class="relative mt-3 h-28"><canvas role="img"></canvas></div>`;
        grid.append(card);
        const chart = new Chart($('canvas', card), {
          type: 'line',
          data: { labels: [], datasets: [
            { label: 'Waktu respons (ms)', data: [], borderColor: css('--green2'), borderWidth: 2, pointRadius: 2, tension: 0.35, yAxisID: 'y' },
            { label: 'Serangan', data: [], borderColor: css('--danger'), borderWidth: 2, pointRadius: 2, tension: 0.35, yAxisID: 'y1' },
          ] },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 600 },
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: false } },
            scales: { x: { display: false }, y: { beginAtZero: true, ticks: { maxTicksLimit: 3 }, grid: { color: css('--grid') } }, y1: { display: false, beginAtZero: true, suggestedMax: 5 } },
          },
        });
        entry = { card, chart };
        charts.set(id, entry);
      }
      $('[data-name]', entry.card).textContent = site.name;
      $('[data-status]', entry.card).innerHTML = STATUS[site.status];
      $('[data-info]', entry.card).textContent = !site.domain
        ? 'Isi alamat website di menu Kelola website agar bisa dicek.'
        : `${site.response_ms == null ? 'Respons belum ada' : `Respons ${nf.format(site.response_ms)} ms`} · ${nf.format(site.attacks)} serangan dalam 10 menit`;
      $('canvas', entry.card).setAttribute('aria-label', `Waktu respons dan serangan ${site.name}`);
      entry.chart.data.labels = site.points.map(p => fmtTime(p.at, false));
      entry.chart.data.datasets[0].data = site.points.map(p => p.ms);
      entry.chart.data.datasets[1].data = site.points.map(p => p.attacks);
      entry.chart.update();
    });
  }

  // ── Pop-up peringatan ──
  const stack = $('#alert-stack');
  let seen = [];
  try { seen = JSON.parse(sessionStorage.getItem(SEEN_KEY) || '[]'); } catch { seen = []; }

  function dismiss(box, id) {
    seen.push(id);
    try { sessionStorage.setItem(SEEN_KEY, JSON.stringify(seen.slice(-200))); } catch { /* ignore */ }
    box.remove();
  }

  function renderAlerts(alerts) {
    if (!stack) return;
    alerts.forEach(a => {
      if (seen.includes(a.id) || stack.querySelector(`[data-id="${CSS.escape(a.id)}"]`) || stack.children.length >= 3) return;
      const box = document.createElement('div');
      box.className = `alert-pop alert-${a.level}`;
      box.dataset.id = a.id;
      box.innerHTML = `
        <p class="text-sm text-slate-900 dark:text-slate-100">${esc(a.message)}</p>
        <div class="mt-2 flex flex-wrap justify-end gap-2">
          <button type="button" class="btn btn-ghost btn-sm" data-close>Tutup</button>
          <button type="button" class="btn btn-secondary btn-sm" data-see>Lihat</button>
          ${a.ip && a.level !== 'ok' ? '<button type="button" class="btn btn-danger btn-sm" data-block>Blokir IP</button>' : ''}
        </div>`;
      $('[data-close]', box).addEventListener('click', () => dismiss(box, a.id));
      $('[data-see]', box).addEventListener('click', () => {
        dismiss(box, a.id);
        siteId = String(a.site_id);
        tab = a.ip ? 'visitors' : 'log';
        if (getCurrent() === 'logs') onEnter.logs();
        else location.hash = 'logs';
      });
      $('[data-block]', box)?.addEventListener('click', () => { dismiss(box, a.id); openBlockDialog(a.site_id, a.ip, null); });
      stack.append(box);
    });
  }

  async function refresh() {
    try {
      const res = await api(routes.monitor);
      renderHealth(res.sites);
      renderAlerts(res.alerts);
    } catch { /* coba lagi pada putaran berikutnya */ }
  }
  refresh();
  setInterval(() => { if (!document.hidden) refresh(); }, 10000);
}
