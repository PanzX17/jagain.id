---
title: jagain.id
emoji: 🛡️
colorFrom: green
colorTo: gray
sdk: docker
app_port: 7860
---

# jagain.id — Web Application Firewall berbasis Machine Learning

Web Application Firewall (WAF) yang memadukan gateway **Laravel 11** dan engine **FastAPI (TF-IDF + Random Forest)** untuk mendeteksi dan memblokir serangan **SQL Injection**, **XSS**, dan **Path Traversal**, lengkap dengan cadangan heuristik regex, log forensik, manajemen website & API key, serta CMS halaman beranda.

## Menjalankan di Hugging Face Spaces (Gratis, Tanpa Kartu Kredit)

1. Buat Space baru di Hugging Face (**SDK: Docker**, **Visibility: Public**).
2. Di tab **Settings > Variables and secrets** pada Space Anda, tambahkan:
   - `ADMIN_EMAIL` (Variable/Secret): email login admin pertama (mis. `admin@jagain.id`)
   - `ADMIN_PASSWORD` (Secret): kata sandi admin **minimal 12 karakter**
3. Push repositori ini ke remote Hugging Face Space Anda (`git push huggingface main`).
4. Setelah status **Running**, buka **Direct URL** Space (`https://<username>-<nama-space>.hf.space`) untuk mengakses beranda dan dashboard login.
