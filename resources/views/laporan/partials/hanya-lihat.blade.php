{{--
    Pemberitahuan untuk guru yang membuka laporan ujian guru lain
    (se-mapel, se-tingkat, se-jurusan): laporannya hanya bisa dibaca.

    $ujian
--}}
@unless ($ujian->milik_saya)
    <div class="alert alert-secondary py-2 small">
        <i class="bi bi-eye me-1"></i>
        Ujian ini dibuat oleh <strong>{{ $ujian->guru->nama_ptk ?? 'guru lain' }}</strong>.
        Anda dapat melihat dan mengekspor laporannya; penilaian dan tindak lanjut hanya dapat diubah oleh pembuatnya.
    </div>
@endunless
