// Halaman login: tampilan saja. Autentikasi tetap formulir POST biasa ke server.
import { createIcons, ArrowLeft, Eye, EyeOff, CircleAlert } from 'lucide';

const ICONS = { ArrowLeft, Eye, EyeOff, CircleAlert };
createIcons({ icons: ICONS });

const FLAG = 'baru-login';
const $ = (s, r = document) => r.querySelector(s);
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Halaman login dimuat lagi (mis. kredensial salah): bersihkan penanda welcome supaya tidak bocor ke kunjungan dashboard berikutnya.
try { sessionStorage.removeItem(FLAG); } catch (e) {}

const form = $('#login-form');
const card = $('#au-card');
const email = $('#email');
const password = $('#password');
const submit = $('#au-submit');

// tampil/sembunyikan kata sandi
const eye = $('[data-toggle-password]');
eye?.addEventListener('click', () => {
  const show = password.type === 'password';
  password.type = show ? 'text' : 'password';
  eye.setAttribute('aria-pressed', String(show));
  eye.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
  eye.replaceChildren();
  const i = document.createElement('i');
  i.setAttribute('data-lucide', show ? 'eye-off' : 'eye');
  i.setAttribute('aria-hidden', 'true');
  eye.appendChild(i);
  createIcons({ icons: ICONS });
});

// akun demo mengisi formulir (hanya tampil di mode pengembangan)
document.querySelectorAll('[data-demo-email]').forEach((btn) => btn.addEventListener('click', () => {
  email.value = btn.dataset.demoEmail;
  password.value = 'password123';
  submit.focus();
}));

// proses login berjalan: spinner + nonaktif. Penanda welcome baru dipakai dashboard bila server benar-benar mengalihkan ke sana.
function setBusy(busy) {
  submit.disabled = busy;
  submit.setAttribute('aria-busy', String(busy));
}
form?.addEventListener('submit', () => {
  setBusy(true);
  try { sessionStorage.setItem(FLAG, String(Date.now())); } catch (e) {}
});
// kembali lewat bfcache: bersihkan keadaan sibuk
window.addEventListener('pageshow', (e) => { if (e.persisted) { setBusy(false); try { sessionStorage.removeItem(FLAG); } catch (err) {} } });

// galat dari server: getar sekali, fokus ke kolom bermasalah
const alertBox = $('[data-auth-error]');
if (alertBox) {
  const bad = alertBox.dataset.authError === 'password' ? password : email;
  bad.setAttribute('aria-invalid', 'true');
  bad.setAttribute('aria-describedby', 'au-error');
  if (!reduced) {
    card.addEventListener('animationend', function once(e) {
      if (e.target !== card) return;
      card.removeEventListener('animationend', once);
      // WAAPI: tidak menimpa animasi masuk kartu (class CSS akan memutarnya ulang)
      card.animate([
        { transform: 'translateX(0)' }, { transform: 'translateX(-9px)', offset: .15 }, { transform: 'translateX(8px)', offset: .35 },
        { transform: 'translateX(-6px)', offset: .55 }, { transform: 'translateX(4px)', offset: .75 }, { transform: 'translateX(0)' },
      ], { duration: 500 });
    });
  }
  bad.focus();
}
