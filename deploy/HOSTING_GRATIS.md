# Hosting gratis sementara: Render + TiDB Cloud Starter

## Batasan

- Render gratis tidur setelah 15 menit tanpa pengunjung; bangun lagi sekitar 1 menit. Buka situs beberapa menit sebelum demo.
- RAM 512 MB, CPU 0,1: terasa lambat.
- File di server hilang setiap restart (unggahan dataset, isi "Kelola beranda"). Data di database tetap ada.
- Pelatihan ulang model tidak bisa dipakai di hosting ini (folder `Dataset/` tidak diunggah). Latih di laptop, lalu unggah `models/`.

## 1. Database (tidbcloud.com)

1. Daftar, buat instance **Starter** (gratis), region Singapore.
2. Buat database bernama `cyber_waf` (SQL Editor: `CREATE DATABASE cyber_waf;`).
3. Menu **Connect**: catat host, port (4000), username, password.

## 2. Kode (github.com)

Buat repositori **private** yang kosong, lalu dari folder proyek:

```powershell
git init -b main
git add .
git status          # pastikan tidak ada .env, Dataset/, atau dokumen pribadi
git commit -m "Siapkan deploy"
git remote add origin https://github.com/USERNAME/jagain-id.git
git push -u origin main
```

## 3. Web (render.com)

**New > Web Service**, hubungkan repositori tadi. Language **Docker**, region Singapore, instance **Free**.

Environment variables:

| Nama | Nilai |
| :--- | :--- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | hasil `php artisan key:generate --show` di laptop |
| `APP_URL` | `https://nama-layanan.onrender.com` |
| `TRUST_PROXIES` | `true` |
| `LOG_CHANNEL` | `stderr` |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | host TiDB |
| `DB_PORT` | `4000` |
| `DB_DATABASE` | `cyber_waf` |
| `DB_USERNAME` | username TiDB |
| `DB_PASSWORD` | password TiDB |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |
| `SESSION_DRIVER` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `CACHE_STORE` | `database` |
| `QUEUE_CONNECTION` | `database` |
| `WAF_API_KEY` | 64 karakter hex acak |
| `ADMIN_EMAIL` | email login admin |
| `ADMIN_PASSWORD` | minimal 12 karakter |

Jangan menjalankan `db:seed` di hosting: seeder membuat akun demo dengan `password123`.

## 4. Cek

1. Beranda terbuka lewat HTTPS.
2. Login dengan akun admin.
3. Halaman pemeriksaan menampilkan hasil dari mesin `model`, bukan `heuristic`.
4. Jika deploy gagal, baca tab **Logs** di Render.
