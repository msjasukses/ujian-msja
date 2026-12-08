{{--
    Perbesar gambar soal: peserta mengetuk gambar pada badan soal atau opsi
    jawaban, lalu gambar terbuka di lapisan penuh layar yang bisa diperbesar,
    diperkecil, dan digeser.

    Sengaja berupa lapisan di dalam halaman, bukan tab atau jendela baru:
    proteksi kecurangan menghitung tab baru dan keluar layar penuh sebagai
    pelanggaran. Lapisan ini juga duduk di bawah tirai pelanggaran (z-index
    3000), sehingga tirai tetap menutupi soal walau gambar sedang terbuka.

    Gambar rumus yang sebaris dengan tulisan (img.gambar-sebaris) pada opsi
    jawaban tidak ikut dapat diperbesar: di sana ketukan pada rumus harus
    tetap memilih jawabannya. Gambar lain pada opsi memang membuka perbesaran,
    jadi jawaban dipilih lewat bulatan atau huruf opsinya.
--}}
@push('head')
<style>
    .soal-body img,
    .opsi-teks img:not(.gambar-sebaris) { cursor: zoom-in; }

    .zoom-gambar {
        position: fixed; inset: 0; z-index: 2050;
        display: none; flex-direction: column;
        background: rgba(15, 20, 30, .92);
        touch-action: none; user-select: none; -webkit-user-select: none;
    }
    .zoom-gambar.terbuka { display: flex; }
    .zoom-gambar .zg-bilah {
        display: flex; justify-content: center; align-items: center; gap: .5rem;
        padding: .6rem; flex-shrink: 0;
    }
    .zoom-gambar .zg-tombol {
        width: 2.75rem; height: 2.75rem; border-radius: 50%;
        border: 0; background: rgba(255,255,255,.15); color: #fff;
        font-size: 1.25rem; display: inline-flex; align-items: center; justify-content: center;
    }
    .zoom-gambar .zg-tombol:hover { background: rgba(255,255,255,.28); }
    .zoom-gambar .zg-tutup { background: rgba(220, 53, 69, .85); }
    .zoom-gambar .zg-skala { color: #fff; min-width: 3.5rem; text-align: center; font-size: .9rem; }
    .zoom-gambar .zg-panggung {
        flex: 1; overflow: hidden; position: relative;
        display: flex; align-items: center; justify-content: center;
        cursor: grab;
    }
    .zoom-gambar .zg-panggung.menggeser { cursor: grabbing; }
    .zoom-gambar .zg-panggung img {
        max-width: 92vw; max-height: calc(100vh - 6rem);
        background: #fff; border-radius: .35rem;
        transform-origin: center center; will-change: transform;
        pointer-events: none;
    }
    .zoom-gambar .zg-petunjuk {
        color: rgba(255,255,255,.7); font-size: .8rem; text-align: center;
        padding: 0 .5rem .6rem; flex-shrink: 0;
    }
</style>
@endpush

<div class="zoom-gambar" id="zoomGambar" role="dialog" aria-modal="true" aria-label="Perbesar gambar soal">
    <div class="zg-bilah">
        <button type="button" class="zg-tombol" data-zg="kecil" title="Perkecil"><i class="bi bi-zoom-out"></i></button>
        <span class="zg-skala" id="zgSkala">100%</span>
        <button type="button" class="zg-tombol" data-zg="besar" title="Perbesar"><i class="bi bi-zoom-in"></i></button>
        <button type="button" class="zg-tombol" data-zg="reset" title="Ukuran semula"><i class="bi bi-arrow-counterclockwise"></i></button>
        <button type="button" class="zg-tombol zg-tutup" data-zg="tutup" title="Tutup"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="zg-panggung" id="zgPanggung"><img alt="" id="zgGambar"></div>
    <div class="zg-petunjuk">Cubit, gulir, atau ketuk dua kali untuk memperbesar &middot; seret untuk menggeser</div>
</div>

@push('scripts')
<script>
(function () {
    var lapis = document.getElementById('zoomGambar');
    var panggung = document.getElementById('zgPanggung');
    var gambar = document.getElementById('zgGambar');
    var labelSkala = document.getElementById('zgSkala');
    if (! lapis) return;

    var MIN = 1, MAKS = 6;
    var skala = 1, x = 0, y = 0;
    var penunjuk = {};          // pointerId -> {x, y} yang sedang menempel
    var awalCubit = null;       // {jarak, skala} saat dua jari mulai mencubit
    var bergeser = false, sentuhTerakhir = 0;

    function batasi(n, a, b) { return Math.max(a, Math.min(b, n)); }

    function terapkan() {
        if (skala <= 1) { x = 0; y = 0; }
        gambar.style.transform = 'translate(' + x + 'px,' + y + 'px) scale(' + skala + ')';
        labelSkala.textContent = Math.round(skala * 100) + '%';
    }

    function ubahSkala(baru) {
        var lama = skala;
        skala = batasi(baru, MIN, MAKS);
        // Pergeseran ikut menyesuaikan supaya titik tengah tidak melompat.
        x = x * (skala / lama); y = y * (skala / lama);
        terapkan();
    }

    function buka(src, alt) {
        gambar.src = src;
        gambar.alt = alt || '';
        skala = 1; x = 0; y = 0; terapkan();
        lapis.classList.add('terbuka');
        document.body.style.overflow = 'hidden';
    }

    function tutup() {
        lapis.classList.remove('terbuka');
        document.body.style.overflow = '';
        gambar.removeAttribute('src');
        penunjuk = {}; awalCubit = null;
    }

    // Delegasi pada dokumen: tetap berlaku walau isi soal dimuat ulang.
    // Fase tangkap supaya klik pada gambar opsi tidak sampai memilih jawaban.
    document.addEventListener('click', function (e) {
        var img = e.target.closest && e.target.closest('.soal-body img, .opsi-teks img');
        if (! img) return;
        if (img.closest('.opsi-teks') && img.classList.contains('gambar-sebaris')) return;
        e.preventDefault();
        e.stopPropagation();
        buka(img.currentSrc || img.src, img.alt);
    }, true);

    lapis.addEventListener('click', function (e) {
        var tombol = e.target.closest('[data-zg]');
        if (tombol) {
            var aksi = tombol.getAttribute('data-zg');
            if (aksi === 'tutup') tutup();
            else if (aksi === 'besar') ubahSkala(skala * 1.5);
            else if (aksi === 'kecil') ubahSkala(skala / 1.5);
            else if (aksi === 'reset') { skala = 1; terapkan(); }
            return;
        }
        // Ketuk latar gelap (bukan setelah menggeser) menutup lapisan.
        if (e.target === panggung && skala <= 1 && ! bergeser) tutup();
    });

    panggung.addEventListener('dblclick', function () {
        if (skala > 1) { skala = 1; terapkan(); } else ubahSkala(2.5);
    });

    panggung.addEventListener('wheel', function (e) {
        e.preventDefault();
        ubahSkala(skala * (e.deltaY < 0 ? 1.15 : 1 / 1.15));
    }, { passive: false });

    function jarakDuaJari() {
        var p = Object.keys(penunjuk).map(function (k) { return penunjuk[k]; });
        return Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y);
    }

    panggung.addEventListener('pointerdown', function (e) {
        panggung.setPointerCapture(e.pointerId);
        penunjuk[e.pointerId] = { x: e.clientX, y: e.clientY };
        bergeser = false;
        if (Object.keys(penunjuk).length === 2) awalCubit = { jarak: jarakDuaJari(), skala: skala };

        // Ketuk dua kali dengan jari (dblclick tidak selalu muncul di ponsel).
        if (e.pointerType === 'touch' && Object.keys(penunjuk).length === 1) {
            var kini = Date.now();
            if (kini - sentuhTerakhir < 300) {
                if (skala > 1) { skala = 1; terapkan(); } else ubahSkala(2.5);
                sentuhTerakhir = 0;
            } else sentuhTerakhir = kini;
        }
    });

    panggung.addEventListener('pointermove', function (e) {
        var lama = penunjuk[e.pointerId];
        if (! lama) return;
        var dx = e.clientX - lama.x, dy = e.clientY - lama.y;
        penunjuk[e.pointerId] = { x: e.clientX, y: e.clientY };

        if (awalCubit && Object.keys(penunjuk).length >= 2) {
            ubahSkala(awalCubit.skala * jarakDuaJari() / awalCubit.jarak);
            bergeser = true;
            return;
        }
        if (skala > 1 && (dx || dy)) {
            x += dx; y += dy;
            bergeser = true;
            panggung.classList.add('menggeser');
            terapkan();
        }
    });

    function lepas(e) {
        delete penunjuk[e.pointerId];
        if (Object.keys(penunjuk).length < 2) awalCubit = null;
        panggung.classList.remove('menggeser');
    }
    panggung.addEventListener('pointerup', lepas);
    panggung.addEventListener('pointercancel', lepas);

    document.addEventListener('keydown', function (e) {
        if (! lapis.classList.contains('terbuka')) return;
        if (e.key === 'Escape') tutup();
        else if (e.key === '+' || e.key === '=') ubahSkala(skala * 1.5);
        else if (e.key === '-') ubahSkala(skala / 1.5);
    });
})();
</script>
@endpush
