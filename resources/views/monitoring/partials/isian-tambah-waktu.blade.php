{{-- Isian menit + alasan, dipakai modal tambah waktu (semua peserta & satu siswa). --}}
<div class="mb-3">
    <label class="form-label" for="menit_{{ $awalan }}">Tambahan (menit)</label>
    <div class="input-group">
        <input type="number" name="menit" id="menit_{{ $awalan }}" class="form-control" min="1" max="120" value="10" required>
        <span class="input-group-text">menit</span>
    </div>
    <div class="d-flex flex-wrap gap-1 mt-2">
        @foreach ([5, 10, 15, 30] as $m)
            <button type="button" class="btn btn-sm btn-outline-secondary"
                    onclick="document.getElementById('menit_{{ $awalan }}').value = {{ $m }}">+{{ $m }}</button>
        @endforeach
    </div>
    <div class="form-text">1–120 menit sekali tambah. Tambahan menumpuk dengan yang sudah diberikan sebelumnya.</div>
</div>
<div class="mb-3">
    <label class="form-label" for="alasan_{{ $awalan }}">Alasan <span class="text-muted small">(opsional, tercatat di Jejak Aktivitas)</span></label>
    <input type="text" name="alasan" id="alasan_{{ $awalan }}" class="form-control" maxlength="150"
           placeholder="mis. listrik padam, perangkat bermasalah">
</div>
