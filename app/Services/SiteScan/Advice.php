<?php

namespace App\Services\SiteScan;

/**
 * Penjelasan & saran perbaikan (Bahasa Indonesia) per kategori temuan.
 *
 * TODO: proyek ini belum punya integrasi LLM untuk teks (FastAPI hanya klasifikator payload), jadi saran
 * masih STATIS per kategori. Bila nanti ada LLM, panggil per temuan dengan instruksi "hanya rangkum data
 * temuan; dilarang mengarang CVE/angka" dan perlakukan data temuan sebagai input tak tepercaya.
 */
class Advice
{
    private const MAP = [
        'header.csp' => ['Tanpa Content-Security-Policy, skrip sisipan (XSS) lebih mudah dieksekusi di browser pengunjung.', 'Tambahkan header Content-Security-Policy yang membatasi sumber skrip, mulai dari mode report-only lalu perketat.'],
        'header.hsts' => ['Tanpa HSTS, browser masih bisa diarahkan ke HTTP sehingga rentan penurunan ke koneksi tak terenkripsi.', 'Kirim Strict-Transport-Security: max-age=31536000; includeSubDomains setelah seluruh situs siap HTTPS.'],
        'header.nosniff' => ['Tanpa X-Content-Type-Options, browser dapat menebak tipe konten dan menjalankan file sebagai skrip.', 'Kirim X-Content-Type-Options: nosniff.'],
        'header.framing' => ['Tanpa pembatas framing, halaman dapat dibenamkan situs lain (clickjacking).', 'Kirim X-Frame-Options: DENY/SAMEORIGIN atau CSP frame-ancestors.'],
        'header.referrer' => ['Tanpa Referrer-Policy, URL halaman (kadang berisi token) dapat bocor ke situs lain lewat header Referer.', 'Kirim Referrer-Policy: strict-origin-when-cross-origin atau lebih ketat.'],
        'header.disclosure' => ['Header yang menyebut nama/versi perangkat lunak membantu penyerang mencari kerentanan yang cocok.', 'Hapus atau samarkan header Server / X-Powered-By di konfigurasi web server.'],
        'header.cookie' => ['Cookie tanpa Secure/HttpOnly/SameSite lebih mudah dicuri atau dikirim lewat koneksi tak aman.', 'Set atribut Secure, HttpOnly, dan SameSite pada cookie sesi.'],
        'http.no-https-redirect' => ['Situs dapat diakses lewat HTTP tanpa dialihkan ke HTTPS sehingga lalu lintas bisa disadap/diubah.', 'Alihkan semua HTTP ke HTTPS (301) di web server.'],
        'tls.legacy-protocol' => ['Protokol lama (SSLv3/TLS 1.0/1.1) mempunyai kelemahan kriptografi yang diketahui.', 'Nonaktifkan protokol di bawah TLS 1.2; aktifkan TLS 1.2 dan 1.3.'],
        'tls.certificate' => ['Sertifikat bermasalah (kedaluwarsa, tidak tepercaya, atau nama tidak cocok) membuat pengunjung melihat peringatan dan membuka peluang penyadapan.', 'Terbitkan dan pasang sertifikat tepercaya yang valid untuk domain ini dan perpanjang otomatis.'],
        'tls.vulnerability' => ['Tool TLS melaporkan kerentanan implementasi pada layanan ini.', 'Perbarui pustaka TLS/web server dan terapkan konfigurasi yang direkomendasikan oleh tool.'],
        'tls.config' => ['Konfigurasi TLS tidak mengikuti praktik terbaik.', 'Tinjau temuan dan sesuaikan konfigurasi cipher/protokol di web server.'],
        'nuclei' => ['Template publik nuclei cocok dengan situs ini (teknologi terdeteksi, file terpapar, atau CVE yang cocok dengan fingerprint).', 'Periksa bukti pada temuan, perbarui perangkat lunak ke versi yang diperbaiki, dan hapus file/endpoint yang tidak seharusnya publik. Template CVE dapat positif palsu; verifikasi manual.'],
        'port.sensitive' => ['Layanan yang biasanya hanya untuk internal (basis data, remote desktop, dll.) terjangkau dari internet.', 'Tutup port di firewall atau batasi ke IP tepercaya/VPN.'],
        'port.open' => ['Port terbuka memperluas permukaan serangan.', 'Pastikan hanya port yang diperlukan yang terbuka dan layanan selalu diperbarui.'],
        'cookie.session' => ['Cookie sesi tanpa HttpOnly dapat dibaca skrip (dicuri lewat XSS); tanpa Secure dapat terkirim lewat koneksi HTTP biasa.', 'Set atribut HttpOnly, Secure, dan SameSite=Lax/Strict pada cookie sesi di konfigurasi framework atau web server.'],
        'cookie.flags' => ['Cookie tanpa atribut pengaman lebih mudah disalahgunakan, terutama bila memuat data pengguna.', 'Tambahkan Secure, HttpOnly (bila tidak perlu dibaca JavaScript), dan SameSite.'],
        'cors.misconfig' => ['Origin sembarang yang diizinkan bersama credentials memungkinkan situs lain membaca respons yang bersifat pribadi atas nama pengguna yang login.', 'Gunakan daftar origin tepercaya yang eksplisit, jangan memantulkan header Origin, dan jangan menggabungkan "*" dengan Allow-Credentials.'],
        'cors.wildcard' => ['Wildcard mengizinkan situs mana pun membaca respons; aman hanya untuk konten yang memang publik.', 'Batasi ke origin yang diperlukan bila API memuat data non-publik.'],
        'redirect.open' => ['Open redirect dipakai penyerang untuk phishing: tautan tampak berasal dari situs Anda tetapi mengarah ke situs lain.', 'Validasi tujuan redirect terhadap daftar putih path/domain internal, atau gunakan ID tujuan alih-alih URL penuh.'],
        'error.verbose' => ['Halaman error yang memuat stack trace, path server, atau versi framework membantu penyerang memetakan sistem.', 'Matikan mode debug di produksi dan tampilkan halaman error generik; catat detailnya hanya di log server.'],
        'csrf.missing' => ['Form yang mengubah state tanpa token CSRF dapat dipicu dari situs lain atas nama pengguna yang sedang login.', 'Aktifkan perlindungan CSRF framework (token per sesi pada setiap form POST) dan pakai cookie SameSite.'],
        'jwt.alg-none' => ['JWT dengan alg "none" tidak bertanda tangan sehingga siapa pun dapat memalsukan identitas.', 'Tolak alg "none" di sisi server dan tetapkan algoritma yang diizinkan secara eksplisit saat verifikasi.'],
        'jwt.confusion' => ['Memakai algoritma HMAC padahal tersedia kunci publik membuka kemungkinan algorithm confusion bila verifikasi tidak mengunci algoritma.', 'Kunci algoritma verifikasi di server (mis. hanya RS256/ES256) dan jangan menerima algoritma dari header token.'],
        'jwt.alg' => ['Informasi: JWT terekspos pada respons publik.', 'Pastikan token berumur pendek, tidak memuat data sensitif, dan diverifikasi dengan algoritma terkunci.'],
        'login.enum' => ['Pesan yang membedakan "user tidak ada" membantu penyerang menyusun daftar akun valid untuk serangan lanjutan.', 'Gunakan pesan generik yang sama untuk username salah maupun password salah, dan samakan waktu respons.'],
        'dns.spf' => ['Tanpa SPF, pihak lain lebih mudah memalsukan email atas nama domain Anda.', 'Publikasikan record TXT v=spf1 yang mencantumkan server pengirim sah dan diakhiri -all atau ~all.'],
        'dns.dmarc' => ['Tanpa DMARC yang tegas, email palsu atas nama domain Anda tidak ditolak penerima.', 'Publikasikan _dmarc dengan p=quarantine lalu p=reject setelah laporan aman.'],
        'dns.dkim' => ['Informasi: DKIM dicek hanya pada selector umum.', 'Pastikan penyedia email Anda menandatangani pesan dengan DKIM.'],
        'subdomain.list' => ['Informasi: daftar subdomain dari sumber publik. Subdomain lama atau terlupakan sering menjadi titik masuk.', 'Tinjau daftar ini dan matikan subdomain yang tidak dipakai (hindari subdomain takeover).'],
        'exposed.file' => ['File konfigurasi, backup, atau repositori yang dapat diunduh publik dapat membocorkan kredensial dan kode sumber.', 'Hapus file dari web root, blokir aksesnya di web server, dan ganti semua kredensial yang mungkin sudah terbaca.'],
        'exposed.security-txt' => ['Informasi positif: kontak pelaporan kerentanan tersedia.', 'Pastikan isinya tetap mutakhir.'],
        'exposed.none' => ['Informasi: tidak ada file sensitif umum yang terbuka.', 'Pertahankan; tetap hindari menaruh backup di web root.'],
        'http.methods' => ['Metode seperti TRACE, PUT, atau DELETE yang diiklankan publik memperluas permukaan serangan; TRACE dapat dipakai untuk membocorkan header (cross-site tracing).', 'Matikan TRACE/TRACK di web server dan batasi PUT/DELETE hanya pada endpoint API yang memerlukannya dan terautentikasi.'],
        'csp.weak' => ['CSP yang mengizinkan inline/eval atau sumber skrip wildcard hampir tidak menahan XSS.', 'Pindahkan skrip inline ke berkas, pakai nonce atau hash, hapus unsafe-inline/unsafe-eval, dan daftarkan sumber skrip secara eksplisit.'],
        'content.mixed' => ['Sumber yang dimuat lewat HTTP pada halaman HTTPS dapat disadap atau diganti penyerang di jaringan, dan browser dapat memblokirnya.', 'Ubah semua URL sumber menjadi https:// (atau path relatif) dan tambahkan CSP upgrade-insecure-requests.'],
        'content.sri' => ['Skrip atau CSS dari domain lain yang dikompromikan akan langsung berjalan di situs Anda tanpa pengecekan integritas.', 'Tambahkan atribut integrity (hash SRI) dan crossorigin pada tag script/link pihak ketiga, atau host salinannya sendiri.'],
        'scan.skipped' => ['Tahap ini tidak dijalankan sehingga area tersebut belum teruji.', 'Pasang tool yang diperlukan (lihat dokumentasi) lalu ulangi pemindaian.'],
        'scan.error' => ['Tahap ini gagal dijalankan sehingga area tersebut belum teruji.', 'Periksa pesan galat dan ulangi pemindaian.'],
    ];

    /** @return array{why:string,fix:string} */
    public static function for(string $category): array
    {
        [$why, $fix] = self::MAP[$category] ?? ['Temuan ini dilaporkan oleh tool pemindai.', 'Tinjau bukti pada temuan dan terapkan praktik keamanan yang sesuai.'];

        return ['why' => $why, 'fix' => $fix];
    }
}
