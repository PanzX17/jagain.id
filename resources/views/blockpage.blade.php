@php
  // Halaman yang tampil di website pelanggan: berdiri sendiri, tanpa aset eksternal, terbaca tanpa JavaScript.
  $copy = [
    'reject' => ['AKSES DITOLAK', ['mencoba menyusupkan serangan... GAGAL', 'satpam jagain.id melihatnya duluan'], 'Percobaan yang bagus. Sayang, tidak cukup bagus.'],
    'warn' => ['KAMU SEDANG DIAWASI', ['gerak-gerikmu terekam', 'pemilik website sudah menandaimu'], 'Ini peringatan. Jangan bikin kami mengetik dua kali.'],
    'throttle' => ['PELAN-PELAN, KAK', ['menghitung request-mu... kebanyakan', 'kamu manusia atau mesin?'], 'Istirahat dulu. Website ini tidak ke mana-mana.'],
    'temp' => ['KAMU DIBLOKIR SEMENTARA', ['mencoba menjebol pintu... GAGAL', 'mencoba sekali lagi... MASIH GAGAL', 'mengunci pintu... SELESAI'], 'Niat banget, Kak. Renungkan dulu sambil menunggu.'],
    'permanent' => ['KAMU MASUK DAFTAR HITAM', ['memeriksa riwayatmu... astaga', 'kesempatan kedua... sudah dipakai', 'mengganti kunci pintu... SELESAI'], 'Selamat, kamu resmi tidak diundang.'],
  ];
  [$title, $lines, $taunt] = $copy[$kind] ?? $copy['reject'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $title }}</title>
<style>
  * { box-sizing: border-box; margin: 0; }
  body { min-height: 100vh; display: grid; place-items: center; padding: 20px; background: #04100d; color: #a8f0dc; font: 15px/1.7 ui-monospace, "Cascadia Code", Consolas, monospace; }
  main { width: min(620px, 100%); border: 1px solid #14594d; border-radius: 14px; background: #071a16; overflow: hidden; }
  .bar { display: flex; gap: 7px; padding: 12px 16px; border-bottom: 1px solid #14594d; }
  .bar i { width: 11px; height: 11px; border-radius: 50%; background: #14594d; }
  .bar i:first-child { background: #e8553a; }
  .body { padding: 24px; }
  h1 { color: #ff8a70; font-size: 22px; margin-bottom: 16px; }
  .line { overflow: hidden; white-space: nowrap; width: 0; animation: type .9s steps(40, end) forwards; }
  .line::before { content: "> "; color: #5fbfa5; }
  .after { opacity: 0; animation: show .4s forwards; }
  .taunt { color: #fff; font-size: 17px; margin: 18px 0; }
  dl { display: grid; grid-template-columns: auto 1fr; gap: 2px 16px; border-top: 1px dashed #14594d; padding-top: 14px; font-size: 13px; }
  dt { color: #5fbfa5; }
  dd { word-break: break-all; }
  a { color: #fff; display: inline-block; margin-top: 18px; padding: 8px 18px; border: 1px solid #a8f0dc; border-radius: 8px; text-decoration: none; }
  small { display: block; margin-top: 16px; color: #7fb8a8; }
  @keyframes type { to { width: 100%; } }
  @keyframes show { to { opacity: 1; } }
  @media (max-width: 520px) { .line { white-space: normal; width: auto; animation: none; } }
  @media (prefers-reduced-motion: reduce) { .line { width: auto; white-space: normal; animation: none; } .after { opacity: 1; animation: none; } }
</style>
</head>
<body>
<main>
  <div class="bar" aria-hidden="true"><i></i><i></i><i></i></div>
  <div class="body">
    <h1>{{ $title }}</h1>
    @foreach ($lines as $i => $line)
      <p class="line" style="animation-delay: {{ $i }}s">{{ $line }}</p>
    @endforeach
    <div class="after" style="animation-delay: {{ count($lines) }}s">
      <p class="taunt">{{ $taunt }}</p>
      <dl>
        <dt>IP kamu</dt><dd>{{ $ip }}</dd>
        <dt>Kode insiden</dt><dd>#{{ $code }}</dd>
        @if ($until)
          <dt>Terbuka lagi</dt><dd><span id="left" data-until="{{ $until->getTimestamp() }}">{{ $until->copy()->timezone('Asia/Jakarta')->format('H:i') }} WIB</span></dd>
        @endif
      </dl>
      @if ($kind === 'warn')
        <a href="">Iya, paham. Lanjutkan</a>
      @endif
      <small>Merasa tidak bersalah? Kirim kode insiden ini ke pemilik website. Dijaga oleh jagain.id.</small>
    </div>
  </div>
</main>
@if ($until)
<script>
  (function () {
    var el = document.getElementById('left');
    function tick() {
      var s = Math.max(0, Math.round(el.dataset.until - Date.now() / 1000));
      el.textContent = s ? Math.floor(s / 60) + ' menit ' + (s % 60) + ' detik lagi' : 'sekarang, silakan muat ulang';
    }
    tick();
    setInterval(tick, 1000);
  })();
</script>
@endif
</body>
</html>
