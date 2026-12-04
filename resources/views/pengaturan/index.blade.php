@extends('layouts.app')
@section('title', 'Pengaturan')
@section('subtitle', 'Setelan aplikasi yang berlaku untuk seluruh pengguna')

@section('content')
@php use App\Support\Referensi; @endphp

<div class="row g-3">
    <div class="col-lg-7">
        <form method="POST" action="{{ route('pengaturan.update') }}">
            @csrf @method('PUT')

            <div class="card">
                <div class="card-header">Jenjang Sekolah</div>
                <div class="card-body">
                    <div class="row g-2">
                        @foreach (Referensi::daftarJenjang() as $kode => $label)
                            <div class="col-6 col-md-3">
                                <input type="radio" class="btn-check" name="jenjang" id="jenjang-{{ $kode }}"
                                       value="{{ $kode }}" @checked(old('jenjang', $jenjang) === $kode)>
                                <label class="btn btn-outline-primary w-100 py-2" for="jenjang-{{ $kode }}">
                                    <span class="d-block fw-semibold">{{ $kode }}</span>
                                    <span class="small">{{ $label }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    @error('jenjang')<div class="text-danger small mt-2">{{ $message }}</div>@enderror

                    <div class="form-text mt-3">
                        Pada <strong>SMA</strong> dan <strong>SMK</strong>, setiap isian tingkat kelas disertai
                        pilihan <strong>jurusan</strong>: menu Topik, Bank Soal (input, import, dan penyaring),
                        serta Pemilihan Soal Diujikan. Jurusan yang dibiarkan kosong berarti berlaku untuk semua
                        jurusan, seperti mapel umum.
                    </div>

                    <div class="small text-muted mt-2">
                        <i class="bi bi-database me-1"></i>
                        Jenjang di Data Center: <strong>{{ $jenjangDataCenter ?? 'tidak tercatat' }}</strong>.
                        @unless ($tersimpan)
                            Pengaturan ini belum pernah disimpan, jadi aplikasi masih mengikuti Data Center.
                        @endunless
                    </div>
                </div>
                <div class="card-footer bg-transparent">
                    <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </div>
        </form>

        <form method="POST" action="{{ route('pengaturan.alamat-aplikasi') }}" class="mt-3">
            @csrf @method('PUT')

            <div class="card">
                <div class="card-header"><i class="bi bi-phone me-1"></i>Alamat Aplikasi Ujian untuk Aplikasi Siswa</div>
                <div class="card-body">
                    @foreach ([
                        ['alamat_aplikasi', 'Alamat online (domain)', $alamatAplikasi, 'https://cbt.sekolah.sch.id',
                            'Dipakai dari mana saja lewat internet. Sekolah dengan VPS cukup mengisi ini.'],
                        ['alamat_aplikasi_lokal', 'Alamat lokal (IP jaringan sekolah)', $alamatAplikasiLokal, 'https://172.16.100.20/ujian-msja',
                            'Server yang sama, lewat Wi-Fi sekolah tanpa internet. Kosongkan bila tidak ada server lokal.'],
                    ] as [$nama, $label, $nilai, $contoh, $bantuan])
                        <div class="mb-3">
                            <label for="{{ $nama }}" class="form-label fw-semibold mb-1">{{ $label }}</label>
                            <div class="input-group has-validation">
                                <input type="text" name="{{ $nama }}" id="{{ $nama }}"
                                       class="form-control font-monospace @error($nama) is-invalid @enderror"
                                       value="{{ old($nama, $nilai) }}"
                                       placeholder="{{ $contoh }}" inputmode="url" autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary"
                                        title="Isi dengan alamat yang sedang Anda buka"
                                        onclick="document.getElementById(@js($nama)).value = @js($alamatHalamanIni)">
                                    Alamat halaman ini
                                </button>
                                @error($nama)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="form-text">{{ $bantuan }}</div>
                        </div>
                    @endforeach

                    <div class="small text-muted">
                        <i class="bi bi-info-circle me-1"></i>
                        Bila keduanya diisi, aplikasi siswa mencoba <strong>alamat lokal</strong> lebih dulu dan pindah
                        sendiri ke <strong>alamat online</strong> bila tidak terjangkau — begitu pula sebaliknya, juga di
                        tengah ujian, tanpa siswa harus masuk ulang. Alamat harus lengkap dengan <code>http://</code> atau
                        <code>https://</code> dan subfoldernya.
                        @if (blank($alamatAplikasi) && blank($alamatAplikasiLokal))
                            <br>Belum diisi — portal memakai <code>UJIAN_URL</code> di .env-nya, atau mencari aplikasi
                            ujian sendiri di server yang sama.
                        @endif
                    </div>
                </div>
                <div class="card-footer bg-transparent">
                    <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Alamat</button>
                </div>
            </div>
        </form>

        <form method="POST" action="{{ route('pengaturan.keamanan-ujian') }}" class="mt-3">
            @csrf @method('PUT')

            <div class="card">
                <div class="card-header"><i class="bi bi-shield-lock me-1"></i>Pencegahan HP Cloud &amp; Emulator</div>
                <div class="card-body">
                    <label for="jaringan_ujian" class="form-label fw-semibold mb-1">Jaringan yang boleh membuka ujian</label>
                    <textarea name="jaringan_ujian" id="jaringan_ujian" rows="4"
                              class="form-control font-monospace @error('jaringan_ujian') is-invalid @enderror"
                              placeholder="Kosong = dari jaringan mana saja">{{ old('jaringan_ujian', $jaringanUjian) }}</textarea>
                    @error('jaringan_ujian')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="tambahJaringan(@js([$ipSaya]))">
                            + IP saya sekarang ({{ $ipSaya }})
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="tambahJaringan(@js(\App\Support\JaringanUjian::LOKAL))">
                            + Semua IP lokal
                        </button>
                    </div>
                    <div class="form-text">
                        Satu alamat per baris. Isi dari komputer yang memakai <strong>Wi-Fi yang sama dengan siswa</strong>.
                        Setelah diisi, siswa dengan data seluler tidak bisa membuka ujian, begitu pula HP cloud seperti Redfinger.
                        Jawaban siswa yang jaringannya berpindah di tengah ujian tetap diterima.
                    </div>
                    @if ($lewatProxy)
                        <div class="alert alert-warning small mt-2 mb-0">
                            Server ini berada di balik proxy (misalnya Cloudflare), sehingga IP siswa mungkin tidak terbaca.
                            Jangan mengisi daftar ini sebelum IP asli siswa diteruskan ke server.
                        </div>
                    @endif

                    <label for="hp_cloud" class="form-label fw-semibold mt-3 mb-1">Bila aplikasi mengenali HP cloud / emulator</label>
                    <select name="hp_cloud" id="hp_cloud" class="form-select">
                        <option value="tolak" @selected(old('hp_cloud', $hpCloud) !== 'catat')>Tolak, dan laporkan ke pengawas</option>
                        <option value="catat" @selected(old('hp_cloud', $hpCloud) === 'catat')>Izinkan, tetapi laporkan ke pengawas</option>
                    </select>
                    <div class="form-text">Pilih "Izinkan" bila ada HP asli siswa yang salah dikenali.</div>
                </div>
                <div class="card-footer bg-transparent">
                    <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Pencegahan</button>
                </div>
            </div>
        </form>
        <script>
            function tambahJaringan(daftar) {
                const k = document.getElementById('jaringan_ujian');
                const ada = k.value.split(/[\s,;]+/).filter(Boolean);
                k.value = [...new Set([...ada, ...daftar])].join('\n');
            }
        </script>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Jurusan di Data Center</span>
                <span class="badge badge-soft">{{ $jurusan->count() }}</span>
            </div>
            @if ($jurusan->isEmpty())
                <div class="card-body small">
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        Data Center belum berisi jurusan. Pilihan jurusan tetap tampil pada SMA/SMK, tetapi
                        isinya baru ada setelah jurusan ditambahkan di aplikasi Data Center.
                    </div>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr><th>Kode</th><th>Jurusan</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($jurusan as $j)
                                <tr>
                                    <td class="small font-monospace">{{ $j->kode_jurusan }}</td>
                                    <td class="small">{{ $j->label }}</td>
                                    <td>
                                        <span class="badge {{ $j->is_aktif ? 'text-bg-success' : 'text-bg-secondary' }}">
                                            {{ $j->is_aktif ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body small text-muted border-top">
                    Hanya jurusan aktif yang bisa dipilih. Perubahan daftar jurusan dilakukan di aplikasi Data Center.
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
