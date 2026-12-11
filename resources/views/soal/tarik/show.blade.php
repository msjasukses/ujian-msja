@extends('layouts.app')
@section('title', 'Tarik Soal dari CBT Lain')
@section('subtitle', $sesi->nama_sumber ?: $sesi->host)

@section('content')
@php
    use App\Models\TarikSoal;

    $sudahDiatur = (bool) $sesi->pengaturan;
    $berjalan = $sesi->status === TarikSoal::BERJALAN;
    $dijeda = $sesi->status === TarikSoal::TERHUBUNG && $sudahDiatur;
    $selesai = $sesi->status === TarikSoal::SELESAI;
    $perluLogin = ! $sesi->cookie && ! $selesai;
    $bisaAtur = $sesi->cookie && ! $berjalan && ! $dijeda;
@endphp

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <a href="{{ route('soal.tarik.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <span class="small text-muted text-break">{{ $sesi->url_sumber }}</span>
    @include('soal.tarik.status', ['sesi' => $sesi])
</div>

{{-- ======================= KEMAJUAN ======================= --}}
@if ($sudahDiatur)
    <div class="card mb-3" id="kartu-kemajuan">
        <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <span><i class="bi bi-cloud-download me-1"></i>Kemajuan penarikan</span>
            <div class="d-flex gap-2">
                @if ($berjalan)
                    <form method="POST" action="{{ route('soal.tarik.jeda', $sesi) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-warning"><i class="bi bi-pause-fill me-1"></i>Jeda</button>
                    </form>
                @elseif ($dijeda && $sesi->cookie)
                    <form method="POST" action="{{ route('soal.tarik.lanjutkan', $sesi) }}">
                        @csrf
                        <button class="btn btn-sm btn-primary"><i class="bi bi-play-fill me-1"></i>Lanjutkan</button>
                    </form>
                @endif
                @if ($selesai)
                    <a href="{{ route('soal.index') }}" class="btn btn-sm btn-success"><i class="bi bi-journal-text me-1"></i>Lihat Bank Soal</a>
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="d-flex justify-content-between small mb-1">
                <span id="teks-tahap">
                    @if ($menyusun)
                        Menyusun daftar soal…
                    @elseif ($selesai)
                        Selesai {{ $sesi->selesai_at?->format('d/m/Y H:i') }}
                    @else
                        Menarik soal
                    @endif
                </span>
                <span id="teks-posisi">{{ $sesi->posisi }} / {{ $sesi->jumlah_antrean }}</span>
            </div>
            <div class="progress mb-3" style="height:1.25rem">
                <div id="bar" class="progress-bar {{ $berjalan ? 'progress-bar-striped progress-bar-animated' : '' }} {{ $selesai ? 'bg-success' : '' }}"
                     style="width: {{ $selesai ? 100 : $sesi->persen }}%">{{ $selesai ? 100 : $sesi->persen }}%</div>
            </div>

            <div class="row g-3">
                <div class="col-6 col-lg-3"><x-stat label="Soal baru" :value="$sesi->jumlah_baru" icon="bi-plus-circle" warna="success" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Diperbarui" :value="$sesi->jumlah_diperbarui" icon="bi-arrow-repeat" warna="info" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Dilewati" :value="$sesi->jumlah_dilewati" icon="bi-skip-forward" warna="warning" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Total antrean" :value="$sesi->jumlah_antrean" icon="bi-list-ol" warna="primary" /></div>
            </div>

            <div id="pesan" class="alert alert-danger mt-3 mb-0 {{ $sesi->status === TarikSoal::GAGAL ? '' : 'd-none' }}">
                {{ $sesi->status === TarikSoal::GAGAL ? 'Sesi login di aplikasi sumber berakhir. Hubungkan ulang di bawah untuk melanjutkan.' : '' }}
            </div>

            <div id="kotak-galat" class="mt-3 {{ $sesi->galat ? '' : 'd-none' }}">
                <div class="small fw-semibold mb-1">Catatan (<span id="jumlah-galat">{{ count($sesi->galat ?? []) }}</span>):</div>
                <ul id="daftar-galat" class="small text-muted mb-0 ps-3" style="max-height:14rem;overflow:auto">
                    @foreach (array_slice($sesi->galat ?? [], -20) as $g)
                        <li>{{ $g }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

{{-- ======================= LOGIN ULANG ======================= --}}
@if ($perluLogin)
    <div class="card mb-3 border-warning">
        <div class="card-header"><i class="bi bi-key me-1"></i>Hubungkan ulang</div>
        <div class="card-body">
            <p class="small text-muted">Sesi login ke aplikasi sumber sudah berakhir. Masukkan kembali akunnya — posisi penarikan tidak hilang.</p>
            <form method="POST" action="{{ route('soal.tarik.hubungkan-ulang', $sesi) }}" class="row g-2 align-items-end" autocomplete="off">
                @csrf
                <div class="col-md-3">
                    <label class="form-label small">Login sebagai</label>
                    <select name="peran" class="form-select">
                        @foreach ($peran as $nilai => $label)
                            <option value="{{ $nilai }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Username</label>
                    <input type="text" name="username" class="form-control" required autocomplete="off">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Password</label>
                    <input type="password" name="password" class="form-control" required autocomplete="new-password">
                </div>
                <div class="col-md-3">
                    <button class="btn btn-warning w-100"><i class="bi bi-plug me-1"></i>Hubungkan</button>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- ======================= PENGATURAN ======================= --}}
@if ($bisaAtur)
    <form method="POST" action="{{ route('soal.tarik.mulai', $sesi) }}">
        @csrf
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-sliders me-1"></i>Langkah 2 — Pilih mata pelajaran {{ $selesai ? '(tarik lagi)' : '' }}</span>
                <span class="small text-muted">{{ count($sesi->mapel_sumber ?? []) }} mapel di sumber</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width:2.5rem"><input type="checkbox" class="form-check-input" id="pilihSemua"></th>
                            <th>Mapel di sumber</th>
                            <th class="text-end">Jumlah soal</th>
                            <th style="min-width:16rem">Disimpan sebagai mapel</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sesi->mapel_sumber ?? [] as $m)
                            <tr>
                                <td>
                                    <input type="checkbox" class="form-check-input pilih-mapel" name="mapel[]" value="{{ $m['id'] }}"
                                           @checked(in_array($m['id'], old('mapel', $sesi->pengaturan['mapel'] ?? []), true))>
                                </td>
                                <td>{{ $m['nama'] }}</td>
                                <td class="text-end">{{ $m['jumlah'] ?? '?' }}</td>
                                <td>
                                    @php $dipilih = old('pemetaan.'.$m['id'], $sesi->pengaturan['pemetaan_mapel'][$m['id']] ?? $tebakan[$m['id']] ?? null); @endphp
                                    <select name="pemetaan[{{ $m['id'] }}]" class="form-select form-select-sm {{ $dipilih ? '' : 'border-warning' }}">
                                        <option value="">— tanpa mapel —</option>
                                        @foreach ($mapelLokal as $ml)
                                            <option value="{{ $ml->id }}" @selected((string) $dipilih === (string) $ml->id)>{{ $ml->nama_mapel }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('mapel')<div class="text-danger small px-3 py-2">{{ $message }}</div>@enderror
        </div>

        <div class="card mb-3">
            <div class="card-header">Pengaturan</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Tingkat kelas yang diambil</label>
                        <div class="d-flex flex-wrap gap-3">
                            @foreach ($tingkatLokal as $t)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tingkat[]" value="{{ $t->nomor }}" id="tk-{{ $t->nomor }}"
                                           @checked(in_array((string) $t->nomor, array_map('strval', old('tingkat', $sesi->pengaturan['tingkat'] ?? [])), true))>
                                    <label class="form-check-label" for="tk-{{ $t->nomor }}">{{ $t->nomor }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="form-text">Tidak dicentang = semua tingkat.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Soal "Fill the Blank" (isian singkat)</label>
                        @php $isian = old('isian', $sesi->pengaturan['isian'] ?? 'essay'); @endphp
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="isian" value="essay" id="isian-essay" @checked($isian === 'essay')>
                            <label class="form-check-label" for="isian-essay">Jadikan soal Essay (kunci = jawaban isian)</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="isian" value="lewati" id="isian-lewati" @checked($isian === 'lewati')>
                            <label class="form-check-label" for="isian-lewati">Lewati</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <input type="hidden" name="aktif" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="aktif" value="1" id="aktif"
                                   @checked(old('aktif', $sesi->pengaturan['aktif'] ?? true))>
                            <label class="form-check-label" for="aktif">Langsung aktifkan soal hasil tarikan</label>
                        </div>
                        <div class="form-text">Matikan bila ingin memeriksa soalnya dulu sebelum dipakai ujian.</div>
                    </div>
                    <div class="col-md-6">
                        <input type="hidden" name="timpa" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="timpa" value="1" id="timpa"
                                   @checked(old('timpa', $sesi->pengaturan['timpa'] ?? true))>
                            <label class="form-check-label" for="timpa">Perbarui soal yang pernah ditarik sebelumnya</label>
                        </div>
                        <div class="form-text">Bila dimatikan, soal yang sudah ada dilewati (suntingan Anda aman).</div>
                    </div>
                </div>
            </div>
            <div class="card-footer text-end">
                <button class="btn btn-primary"><i class="bi bi-cloud-download me-1"></i>Mulai Tarik Soal</button>
            </div>
        </div>
    </form>
@endif
@endsection

@push('scripts')
<script>
    document.getElementById('pilihSemua')?.addEventListener('change', function () {
        document.querySelectorAll('.pilih-mapel').forEach(cb => cb.checked = this.checked);
    });

    @if ($berjalan)
    (function () {
        const url = @json(route('soal.tarik.langkah', $sesi));
        const token = document.querySelector('meta[name=csrf-token]').content;
        const el = id => document.getElementById(id);
        let gagalBeruntun = 0;

        function tampilkan(d) {
            const selesai = d.status === 'selesai';
            const persen = selesai ? 100 : d.persen;
            el('bar').style.width = persen + '%';
            el('bar').textContent = persen + '%';
            el('teks-posisi').textContent = d.posisi + ' / ' + d.total;
            el('teks-tahap').textContent = d.menyusun
                ? 'Menyusun daftar soal… (' + d.total + ' soal terkumpul, ' + d.mapel_sisa + ' mapel lagi)'
                : (selesai ? 'Selesai' : 'Menarik soal');
            document.querySelectorAll('#kartu-kemajuan .stat-value').forEach((s, i) => {
                s.textContent = [d.baru, d.diperbarui, d.dilewati, d.total][i];
            });
            if (d.jumlah_galat) {
                el('kotak-galat').classList.remove('d-none');
                el('jumlah-galat').textContent = d.jumlah_galat;
                el('daftar-galat').innerHTML = '';
                d.galat.forEach(g => {
                    const li = document.createElement('li');
                    li.textContent = g;
                    el('daftar-galat').appendChild(li);
                });
            }
        }

        async function jalan() {
            // Permintaan yang menggantung (peladen sibuk, koneksi setengah
            // putus) dibatalkan supaya putaran ini tidak berhenti diam-diam;
            // posisi tersimpan di peladen, jadi aman diulang.
            const batal = new AbortController();
            const waktuHabis = setTimeout(() => batal.abort(), 120000);

            try {
                const r = await fetch(url, {
                    method: 'POST',
                    headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'},
                    signal: batal.signal,
                });
                clearTimeout(waktuHabis);
                const d = await r.json();
                tampilkan(d);

                if (!r.ok) {
                    el('pesan').textContent = d.pesan || 'Terjadi kesalahan.';
                    el('pesan').classList.remove('d-none');
                    if (r.status === 409) { setTimeout(() => location.reload(), 1500); }
                    return;
                }
                gagalBeruntun = 0;

                if (d.status === 'berjalan') {
                    setTimeout(jalan, d.sibuk ? 3000 : 200);
                } else {
                    location.reload();
                }
            } catch (e) {
                clearTimeout(waktuHabis);
                // Koneksi putus sesaat: coba lagi beberapa kali sebelum menyerah.
                if (++gagalBeruntun <= 5) {
                    setTimeout(jalan, 3000 * gagalBeruntun);
                } else {
                    el('pesan').textContent = 'Koneksi terputus. Muat ulang halaman untuk melanjutkan.';
                    el('pesan').classList.remove('d-none');
                }
            }
        }

        jalan();
    })();
    @endif
</script>
@endpush
