{{-- Logo jagain.id: perisai + dua garis miring, keadaan akhir. Koordinat sama dengan intro (perisai 100x100, garis 8 satuan).
     Props: $class (opsional), $slashes (default true). Elemen: .jl-shield, .jl-s1, .jl-s2. --}}
<svg class="jl {{ $class ?? '' }}" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
  <path class="jl-shield" d="M50 6 L88 20 V50 C88 74 72 88 50 96 C28 88 12 74 12 50 V20 Z" pathLength="100" fill="none" stroke="#ffffff" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round"/>
  @if ($slashes ?? true)
    <line class="jl-s1" x1="40" y1="66" x2="48" y2="34" stroke="#a8f0dc" stroke-width="8" stroke-linecap="round"/>
    <line class="jl-s2" x1="56" y1="66" x2="64" y2="34" stroke="#e8553a" stroke-width="8" stroke-linecap="round"/>
  @endif
</svg>
