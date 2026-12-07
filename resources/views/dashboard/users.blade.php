@php $canManage = Gate::allows('users.manage'); @endphp
<section data-view="users" data-title="Pengguna & akses" hidden>
  <div class="mb-6">
    <h2 class="text-xl">Pengguna & akses</h2>
    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
      Anda hanya melihat angka pemakaian pelanggan; website, log, dan daftar IP mereka tetap privat.
      Hak akses diterapkan di server untuk setiap rute. Matriks di bawah dibaca dari <code class="text-slate-900 dark:text-slate-100">config/waf.php</code>.
    </p>
  </div>

  <div class="card">
    <div class="card-header">
      <h3 class="card-title">Pengguna terdaftar</h3>
      <span class="text-sm text-slate-600 dark:text-slate-400">{{ $users->count() }} akun</span>
    </div>
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Nama</th>
            <th scope="col">Peran</th>
            <th scope="col">Status</th>
            <th scope="col">Paket</th>
            <th scope="col">Website</th>
            <th scope="col" class="text-right">Total request</th>
            <th scope="col">Aktivitas</th>
            @if ($canManage)<th scope="col"><span class="sr-only">Aksi</span></th>@endif
          </tr>
        </thead>
        <tbody>
          @foreach ($users as $u)
            @php $isSelf = $u->is(Auth::user()); @endphp
            <tr>
              <td>
                <p class="font-medium text-slate-900 dark:text-slate-100">{{ $u->name }} @if ($isSelf)<span class="font-normal text-slate-600 dark:text-slate-400">(Anda)</span>@endif</p>
                <p class="text-slate-600 dark:text-slate-400">{{ $u->email }}</p>
              </td>
              @if ($canManage && !$isSelf)
                <td>
                  <form id="user-form-{{ $u->id }}" action="{{ route('app.users.update', $u) }}" method="POST">
                    @csrf @method('PATCH')
                    <label for="role-{{ $u->id }}" class="sr-only">Peran {{ $u->name }}</label>
                    <select id="role-{{ $u->id }}" name="role" class="input min-w-44">
                      @foreach ($roles as $key => $label)
                        <option value="{{ $key }}" @selected($u->role === $key)>{{ $label }}</option>
                      @endforeach
                    </select>
                  </form>
                </td>
                <td>
                  <label for="status-{{ $u->id }}" class="sr-only">Status {{ $u->name }}</label>
                  <select id="status-{{ $u->id }}" name="status" form="user-form-{{ $u->id }}" class="input min-w-32">
                    <option value="active" @selected($u->status === 'active')>Aktif</option>
                    <option value="inactive" @selected($u->status !== 'active')>Nonaktif</option>
                  </select>
                </td>
              @else
                <td class="text-slate-800 dark:text-slate-200">{{ $roles[$u->role] ?? $u->role }}</td>
                <td>
                  <span class="badge {{ $u->status === 'active' ? 'badge-allowed' : 'badge-neutral' }}">{{ $u->status === 'active' ? 'Aktif' : 'Nonaktif' }}</span>
                </td>
              @endif
              @php
                $usage = $siteUsage[$u->id] ?? null;
                $used = (int) ($usage->sites ?? 0);
                $limit = $u->isAdmin() ? null : $u->planInfo()['sites'];
              @endphp
              <td class="whitespace-nowrap">
                @if ($u->isAdmin())
                  <span class="text-slate-600 dark:text-slate-400">Tanpa batas</span>
                @elseif ($canManage && !$isSelf)
                  <label for="plan-{{ $u->id }}" class="sr-only">Paket {{ $u->name }}</label>
                  <select id="plan-{{ $u->id }}" name="plan" form="user-form-{{ $u->id }}" class="input min-w-32">
                    @foreach (config('waf.plans') as $key => $plan)
                      <option value="{{ $key }}" @selected(($u->plan ?: 'free') === $key)>{{ $plan['label'] }}</option>
                    @endforeach
                  </select>
                @else
                  {{ $u->planInfo()['label'] }}
                @endif
              </td>
              <td class="whitespace-nowrap tabular-nums text-slate-900 dark:text-slate-100">
                {{ $used }}@if ($limit) / {{ $limit }} @if ($used >= $limit)<span class="badge badge-warn ml-1">Kuota penuh</span>@endif @endif
              </td>
              <td class="text-right tabular-nums text-slate-900 dark:text-slate-100">{{ number_format((int) ($usage->requests ?? 0), 0, ',', '.') }}</td>
              <td class="whitespace-nowrap text-[13px] text-slate-700 dark:text-slate-300">
                <p>Login: {{ $u->last_login_at ? \Carbon\Carbon::parse($u->last_login_at)->diffForHumans() : 'belum pernah' }}</p>
                <p>Website: {{ ($usage->last_used ?? null) ? \Carbon\Carbon::parse($usage->last_used)->diffForHumans() : 'belum ada trafik' }}</p>
              </td>
              @if ($canManage)
                <td class="text-right">
                  @unless ($isSelf)
                    <button type="submit" form="user-form-{{ $u->id }}" class="btn btn-secondary btn-sm">Simpan</button>
                  @endunless
                </td>
              @endif
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>

  @if ($canManage)
    <div class="card mt-6">
      <div class="card-header"><h3 class="card-title">Tambah pengguna</h3></div>
      <form action="{{ route('app.users.store') }}" method="POST" class="card-body grid gap-4 md:grid-cols-2" novalidate>
        @csrf
        @php $err = $errors->createUser; @endphp
        <div>
          <label for="new-name" class="field-label">Nama</label>
          <input id="new-name" name="name" type="text" class="input" value="{{ old('name') }}" required>
          @if ($err->has('name'))<p class="field-error">{{ $err->first('name') }}</p>@endif
        </div>
        <div>
          <label for="new-email" class="field-label">Email</label>
          <input id="new-email" name="email" type="email" class="input" value="{{ old('email') }}" autocomplete="off" required>
          @if ($err->has('email'))<p class="field-error">{{ $err->first('email') }}</p>@endif
        </div>
        <div>
          <label for="new-password" class="field-label">Kata sandi awal</label>
          <input id="new-password" name="password" type="password" class="input" autocomplete="new-password" required>
          @if ($err->has('password'))<p class="field-error">{{ $err->first('password') }}</p>@else<p class="field-hint">Minimal 8 karakter.</p>@endif
        </div>
        <div>
          <label for="new-role" class="field-label">Peran</label>
          <select id="new-role" name="role" class="input">
            @foreach ($roles as $key => $label)
              <option value="{{ $key }}" @selected(old('role', 'user') === $key)>{{ $label }}</option>
            @endforeach
          </select>
          @if ($err->has('role'))<p class="field-error">{{ $err->first('role') }}</p>@endif
        </div>
        <div class="md:col-span-2">
          <button type="submit" class="btn btn-primary"><i data-lucide="user-plus" aria-hidden="true"></i> Tambah pengguna</button>
        </div>
      </form>
    </div>
  @endif

  <div class="card mt-6">
    <div class="card-header"><h3 class="card-title">Matriks hak akses</h3></div>
    <div class="overflow-x-auto">
      <table class="data-table">
        <thead>
          <tr>
            <th scope="col">Hak akses</th>
            @foreach ($roles as $label)<th scope="col" class="text-center">{{ $label }}</th>@endforeach
          </tr>
        </thead>
        <tbody>
          @foreach ($permissions as $key => $perm)
            <tr>
              <th scope="row" class="px-4 py-3 text-left font-normal text-slate-900 dark:text-slate-100">
                {{ $perm['label'] }}
                <code class="block text-[13px] text-slate-600 dark:text-slate-400">{{ $key }}</code>
              </th>
              @foreach ($roles as $roleKey => $label)
                @php $ok = in_array($roleKey, $perm['roles'], true); @endphp
                <td class="text-center">
                  @if ($ok)
                    <i data-lucide="check" class="inline size-5 text-ok" aria-hidden="true"></i><span class="sr-only">Ya</span>
                  @else
                    <i data-lucide="minus" class="inline size-5 text-slate-400 dark:text-slate-600" aria-hidden="true"></i><span class="sr-only">Tidak</span>
                  @endif
                </td>
              @endforeach
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</section>
