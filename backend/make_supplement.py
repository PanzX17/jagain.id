"""
Buat Dataset/Supplement_dataset.csv: contoh yang tidak ada di dataset asli (path traversal, variasi
SQL injection) beserta contoh normal yang mirip, supaya model tidak sekadar memblokir semua tanda baca.
Data ini SINTETIS (dibangkitkan dari pola), bukan trafik nyata. Hasilnya sama setiap dijalankan.

Jalankan:  python backend/make_supplement.py
"""
import csv
import os
import random

from dataset_loader import DATA_DIR

rng = random.Random(7)
pick = rng.choice

TABLES = ["users", "accounts", "admin", "members", "customers", "employees", "orders", "products", "login", "tbl_user"]
COLS = ["username", "password", "email", "id", "name", "pass", "pwd", "role", "token", "card_number", "phone"]
WORDS = ["admin", "budi", "sari", "test", "root", "guest", "laptop", "sepatu", "kemeja", "buku", "kamera", "meja",
         "jakarta", "bandung", "report", "invoice", "photo", "profile", "avatar", "banner"]


def columns():
    return pick([",", ", "]).join(rng.sample(COLS, rng.randint(1, 4)))


def sqli():
    quote = pick(["'", "\"", "')", "", " "])
    num = pick(["1", "0", "-1", "99", "5"])
    word = pick(WORDS)
    end = pick(["--", "-- -", "#", ";--", ""])
    union = pick(["UNION SELECT", "union select", "UNION ALL SELECT", "Union Select"])
    taut = pick(["1=1", "'1'='1", "\"a\"=\"a", "'x'='x", "2>1", "true", "1 = 1"])
    return pick([
        f"{num}{quote} {union} {columns()} FROM {pick(TABLES)} {end}",
        f"{word}{quote} {union} {columns()} FROM {pick(TABLES)} {end}",
        f"{num}{quote} {union} null,{columns()},null {end}",
        f"SELECT * FROM {pick(TABLES)} WHERE {pick(COLS)} = '{word}' OR {taut} {end}",
        f"SELECT {columns()} FROM {pick(TABLES)} WHERE {pick(COLS)}='' OR {taut} {end}",
        f"{word}{quote} OR {taut} {end}",
        f"{num}{quote} AND SLEEP({rng.randint(1, 10)}) {end}",
        f"{num}{quote}; DROP TABLE {pick(TABLES)} {end}",
        f"{num}{quote} ORDER BY {rng.randint(1, 20)} {end}",
        f"{word}{quote} {end}" if end else f"{word}' --",
    ])


TARGETS = ["etc/passwd", "etc/shadow", "etc/hosts", "etc/group", "proc/self/environ", "var/log/apache2/access.log",
           "windows/win.ini", "windows/system32/drivers/etc/hosts", "boot.ini", "root/.ssh/id_rsa",
           "var/www/html/.env", "home/user/.bash_history", "etc/nginx/nginx.conf", "WEB-INF/web.xml", ".git/config"]
PARAMS = ["file", "page", "path", "doc", "template", "include", "download", "img", "lang", "view"]


def traversal():
    step = pick(["../", "../", "../", "..\\", "....//", "..;/", ".%2e/", "..%c0%af"])
    prefix = step * rng.randint(1, 8)
    target = pick(TARGETS)
    if "\\" in step:
        target = target.replace("/", "\\")
    return pick([
        f"{prefix}{target}",
        f"{pick(PARAMS)}={prefix}{target}",
        f"/{pick(WORDS)}/{prefix}{target}",
        f"{prefix}{target}%00.{pick(['jpg', 'png', 'pdf'])}",
        f"/{pick(TARGETS[:6])}" if rng.random() < 0.3 else f"{pick(PARAMS)}=/{target}",
        f"file:///{target}",
    ])


def benign():
    word, other = rng.sample(WORDS, 2)
    num = rng.randint(1, 9999)
    ext = pick(["jpg", "png", "pdf", "docx", "css", "js", "html", "txt", "md"])
    return pick([
        f"{pick(PARAMS)}={word}.{ext}",
        f"/{word}/{other}/{num}.{ext}",
        f"uploads/2026/{rng.randint(1, 12):02d}/{word}-{num}.{ext}",
        f"/api/v1/{word}?page={rng.randint(1, 50)}&sort={pick(['price_asc', 'newest', 'name'])}",
        f"q={word}+{other}&limit={rng.randint(5, 100)}",
        f"{word}.{other}{num}@{pick(['gmail.com', 'example.co.id', 'mail.ac.id'])}",
        f"{pick(['select', 'pilih'])} your {pick(['size', 'colour', 'plan', 'seat'])} {pick(['from the list', 'before checkout', ''])}",
        f"{pick(['join', 'visit', 'meet at'])} the {pick(['student union', 'union station', 'order desk'])} {pick(['today', 'on monday', ''])}",
        f"I'd like to order {rng.randint(1, 9)} {word} or {rng.randint(1, 9)} {other}, please",
        f"Saya mau pesan {word} dan {other}, kirim ke Jl. Merdeka No. {num}",
        f"{word} {other} - harga Rp{num}.000 (diskon {rng.randint(5, 70)}%)",
        f"name={word}&city={other}&age={rng.randint(17, 70)}",
        f"{{\"{word}\": \"{other}\", \"qty\": {rng.randint(1, 20)}}}",
        f"tunggu... {word} nya sudah sampai?",
        f"https://example.com/{word}/{other}?ref={num}",
        f"O'{pick(['Brien', 'Connor', 'Neil'])}",
    ])


PAGES = ["", "home", "index", "index.html", "index.php", "about", "contact", "login", "logout", "register", "dashboard",
         "products", "cart", "checkout", "blog", "docs", "help", "search", "profile", "settings", "admin", "api",
         "assets", "images", "css", "js", "favicon.ico", "robots.txt", "sitemap.xml", ".well-known/security.txt",
         "tentang", "kontak", "produk", "keranjang", "artikel", "berita", "layanan", "masuk", "daftar", "akun"]


def short_paths():
    """Request biasa yang paling sering lewat: "/" dan path pendek tanpa input berbahaya."""
    out = {"/", "//", "/ ", "/?", "#", "-", "."}
    for page in PAGES:
        out.update([f"/{page}", f"/{page}/", page or "/", f"/id/{page}", f"/{page}?page=2", f"/{page}/{rng.randint(1, 999)}"])
    return sorted(s.strip() for s in out if s.strip())


def unique(make, count):
    seen = set()
    for _ in range(count * 20):
        seen.add(make().strip())
        if len(seen) >= count:
            break
    return sorted(seen)


def main():
    rows = [(t, 1) for t in unique(sqli, 2500)] + [(t, 1) for t in unique(traversal, 2000)]
    rows += [(t, 0) for t in unique(benign, 5000)]
    rows += [(t, 0) for t in short_paths()]
    rng.shuffle(rows)

    path = os.path.join(DATA_DIR, "Supplement_dataset.csv")
    with open(path, "w", newline="", encoding="utf-8") as f:
        writer = csv.writer(f)
        writer.writerow(["Sentence", "Label"])
        writer.writerows(rows)
    print(f"{len(rows)} baris -> {path}")


if __name__ == "__main__":
    main()
