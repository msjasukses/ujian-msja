@extends('layouts.app')
@section('title', 'Tarik Soal dari CBT Lain')
@section('subtitle', 'Ambil bank soal langsung dari aplikasi CBT lain dengan alamat dan akun loginnya')

@section('content')
@php use App\Models\TarikSoal; @endphp

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-plug me-1"></i>Langkah 1 — Hubungkan ke aplikasi sumber</div>
            <div class="card-body">
                <form method="POST" action="{{ route('soal.tarik.hubungkan') }}" autocomplete="off"
                      onsubmit="const b=this.querySelector('button[type=submit]');b.disabled=true;b.innerHTML='<span class=&quot;spinner-border spinner-border-sm me-1&quot;></span>Menghubungkan… (bisa sampai 1 menit)'">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label">Alamat aplikasi CBT sumber <span class="text-danger">*</span></label>
                        <input type="text" name="url" value="{{ old('url') }}" required
                               class="form-control @error('url') is-invalid @enderror"
                               placeholder="https://sekolah.contoh.id/cbt/login">
                        @error('url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Tempel alamat halaman login atau dashboard-nya.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Login sebagai</label>
                        <div class="d-flex gap-2">
                            @foreach ($peran as $nilai => $label)
                                <input type="radio" class="btn-check" name="peran" id="peran-{{ $nilai }}" value="{{ $nilai }}"
                                       @checked(old('peran', array_key_first($peran)) === $nilai)>
                                <label class="btn btn-outline-primary flex-fill" for="peran-{{ $nilai }}">{{ $label }}</label>
                            @endforeach
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" value="{{ old('username') }}" required
                                   class="form-control @error('username') is-invalid @enderror" autocomplete="off">
                            @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Password <span class="text-danger">*</span></label>
                            <input type="password" name="password" required
                                   class="form-control @error('password') is-invalid @enderror" autocomplete="new-password">
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input @error('berwenang') is-invalid @enderror" type="checkbox"
                               name="berwenang" value="1" id="berwenang" @checked(old('berwenang'))>
                        <label class="form-check-label small" for="berwenang">
                            Saya berwenang mengambil soal dari aplikasi ini (akun milik saya / sekolah saya,
                            dan soalnya milik sekolah kami atau sudah mendapat izin).
                        </label>
                        @error('berwenang')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plug me-1"></i>Hubungkan
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-info-circle me-1"></i>Cara kerja</div>
            <div class="card-body small">
                <ol class="ps-3 mb-2">
                    <li>Aplikasi ini login ke CBT sumber memakai akun yang Anda masukkan.</li>
                    <li>Anda memilih mata pelajaran yang ditarik dan padanannya di sini.</li>
                    <li>Soal ditarik satu per satu (beserta gambar & kuncinya) lalu disimpan ke Bank Soal.</li>
                </ol>
                <ul class="ps-3 mb-2">
                    <li><strong>Password tidak disimpan.</strong> Hanya sesi login sementara yang disimpan terenkripsi, dan dihapus setelah selesai.</li>
                    <li>Soal yang sama tidak tergandakan bila ditarik ulang — isinya diperbarui.</li>
                    <li>Penarikan bisa dihentikan dan dilanjutkan dari soal terakhir.</li>
                </ul>
                <div class="text-muted">
                    Platform yang didukung:
                    @foreach ($platform as $p)<span class="badge text-bg-light border ms-1">{{ $p }}</span>@endforeach
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-header">Riwayat penarikan</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Sumber</th>
                    <th>Status</th>
                    <th class="text-end">Baru</th>
                    <th class="text-end">Diperbarui</th>
                    <th class="text-end">Dilewati</th>
                    <th>Oleh</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($riwayat as $r)
                    <tr>
                        <td class="small text-nowrap">{{ $r->created_at->format('d/m/Y H:i') }}</td>
                        <td>
                            <div class="fw-semibold">{{ $r->nama_sumber ?: $r->host }}</div>
                            <div class="small text-muted text-break">{{ $r->url_sumber }}</div>
                        </td>
                        <td>@include('soal.tarik.status', ['sesi' => $r])</td>
                        <td class="text-end">{{ $r->jumlah_baru }}</td>
                        <td class="text-end">{{ $r->jumlah_diperbarui }}</td>
                        <td class="text-end">{{ $r->jumlah_dilewati }}</td>
                        <td class="small">{{ $r->user->name ?? '-' }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('soal.tarik.show', $r) }}" class="btn btn-sm btn-outline-primary">Buka</a>
                            <form method="POST" action="{{ route('soal.tarik.destroy', $r) }}" class="d-inline"
                                  onsubmit="return confirm('Hapus riwayat ini? Soal yang sudah ditarik tetap ada.')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">Belum ada penarikan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
