@php
    $warna = [
        \App\Models\TarikSoal::TERHUBUNG => ['secondary', 'Terhubung'],
        \App\Models\TarikSoal::BERJALAN => ['primary', 'Berjalan'],
        \App\Models\TarikSoal::SELESAI => ['success', 'Selesai'],
        \App\Models\TarikSoal::GAGAL => ['danger', 'Perlu login ulang'],
    ][$sesi->status] ?? ['secondary', $sesi->status];

    if ($sesi->status === \App\Models\TarikSoal::TERHUBUNG && $sesi->pengaturan) {
        $warna = ['warning', 'Dijeda'];
    }
@endphp
<span class="badge text-bg-{{ $warna[0] }}">{{ $warna[1] }}</span>
