@extends('backend.layout.app')
@section('title', 'Cara Absen')

@php
    // Warna dipasang langsung: kelas text-* kalah oleh warna bawaan ikon.
    $ikon = fn (bool $aktif) => $aktif
        ? '<i class="ki-outline ki-check-circle fs-2" style="color:#16a34a" title="Aktif" aria-label="Aktif"></i>'
        : '<i class="ki-outline ki-cross-circle fs-2" style="color:#e11d48" title="Tidak aktif" aria-label="Tidak aktif"></i>';
    $warnaSumber = ['Kelas' => 'primary', 'Sekolah' => 'info', 'Semua sekolah' => 'warning', 'Bawaan' => 'secondary'];
    $nilai = fn ($a) => $a ? ['wajah' => (bool) $a->allow_face, 'qr' => (bool) $a->allow_qr, 'barcode' => (bool) $a->allow_barcode] : null;
@endphp

@section('content')
    @include('backend.partials._flash')

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-5 mb-6">
        <div>
            <h2 class="fw-bold text-gray-900 mb-1">Cara Absen</h2>
            <span class="text-muted fs-7">Tentukan siswa boleh absen dengan wajah, QR, atau barcode. Cara yang dimatikan ditolak oleh tablet.</span>
        </div>
        @include('backend.partials._school_picker', ['schools' => $schools, 'schoolId' => $schoolId, 'allowAll' => true])
    </div>

    <div class="row g-5">
        <div class="col-xl-8">
            {{-- Ringkasan dua tingkat atas --}}
            <div class="row g-5 mb-5">
                <div class="col-md-6">
                    <div class="card card-flush border border-gray-200 h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <span class="fw-bold">Semua sekolah</span>
                                <span class="badge badge-light-{{ $global ? 'warning' : 'secondary' }}">{{ $global ? 'Diatur' : 'Bawaan: semua aktif' }}</span>
                            </div>
                            <div class="d-flex gap-5 fs-7">
                                <span>{!! $ikon(! $global || $global->allow_face) !!} Wajah</span>
                                <span>{!! $ikon(! $global || $global->allow_qr) !!} QR</span>
                                <span>{!! $ikon(! $global || $global->allow_barcode) !!} Barcode</span>
                            </div>
                            <div class="text-muted fs-8 mt-3">Berlaku untuk sekolah yang tidak punya aturan sendiri.</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card card-flush border border-gray-200 h-100">
                        <div class="card-body">
                            @if ($school)
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <span class="fw-bold text-truncate me-2">{{ $school->name }}</span>
                                    <span class="badge badge-light-{{ $warnaSumber[$sumberSekolah] }}">{{ $sekolah ? 'Diatur' : 'Ikut: '.$sumberSekolah }}</span>
                                </div>
                                <div class="d-flex gap-5 fs-7">
                                    <span>{!! $ikon($berlakuSekolah['wajah']) !!} Wajah</span>
                                    <span>{!! $ikon($berlakuSekolah['qr']) !!} QR</span>
                                    <span>{!! $ikon($berlakuSekolah['barcode']) !!} Barcode</span>
                                </div>
                                <div class="text-muted fs-8 mt-3">Berlaku untuk kelas yang tidak punya aturan sendiri.</div>
                            @else
                                <div class="fw-bold mb-2">Sekolah</div>
                                <div class="text-muted fs-7">Pilih sekolah di kanan atas untuk mengatur sekolah dan kelasnya.</div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- Yang berlaku per kelas --}}
            <div class="card card-flush border border-gray-200">
                <div class="card-header pt-5">
                    <h3 class="card-title fw-bold d-block">
                        Yang berlaku sekarang
                        <span class="d-block fs-8 fw-normal text-muted mt-1">Per kelas siswa. Siswa yang absen di tablet gerbang tetap mengikuti aturan kelasnya.</span>
                    </h3>
                </div>
                <div class="card-body pt-3 p-0">
                    @if (! $school)
                        <div class="text-center text-muted py-10 fs-7">Pilih sekolah untuk melihat aturan per kelas.</div>
                    @elseif ($kelas->isEmpty())
                        <div class="text-center text-muted py-10 fs-7">Sekolah ini belum punya kelas aktif.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-row-bordered align-middle mb-0">
                                <thead class="bg-light">
                                    <tr class="fw-bold fs-8 text-uppercase text-muted">
                                        <th class="ps-5">Kelas</th>
                                        <th class="text-center">Wajah</th>
                                        <th class="text-center">QR</th>
                                        <th class="text-center">Barcode</th>
                                        <th>Asal aturan</th>
                                        <th class="pe-5 text-end"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($kelas as $k)
                                        <tr>
                                            <td class="ps-5 fw-semibold fs-7">{{ $k->name }}</td>
                                            <td class="text-center">{!! $ikon($k->berlaku['wajah']) !!}</td>
                                            <td class="text-center">{!! $ikon($k->berlaku['qr']) !!}</td>
                                            <td class="text-center">{!! $ikon($k->berlaku['barcode']) !!}</td>
                                            <td><span class="badge badge-light-{{ $warnaSumber[$k->sumber] }} fs-8">{{ $k->sumber }}</span></td>
                                            <td class="pe-5 text-end text-nowrap">
                                                <button type="button" class="btn btn-sm btn-light py-1 px-3 fs-8 jg-atur-kelas" data-id="{{ $k->id }}">Atur</button>
                                                @if ($k->aturan_kelas)
                                                    <form method="POST" action="{{ route('attendance-methods.hapus') }}" class="d-inline"
                                                          onsubmit="return confirm('Hapus aturan khusus {{ $k->name }}? Kelas ini akan mengikuti aturan sekolah.')">
                                                        @csrf
                                                        <input type="hidden" name="cakupan" value="kelas">
                                                        <input type="hidden" name="school_id" value="{{ $schoolId }}">
                                                        <input type="hidden" name="classroom_ids[]" value="{{ $k->id }}">
                                                        <button class="btn btn-sm btn-light-danger py-1 px-3 fs-8" title="Kembali ikut aturan sekolah">Hapus</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Formulir --}}
        <div class="col-xl-4">
            <form id="formCara" method="POST" action="{{ route('attendance-methods.simpan') }}"
                  class="card card-flush border border-gray-200"
                  data-global='@json($nilai($global))' data-sekolah='@json($nilai($sekolah))'
                  data-kelas='@json($kelas->mapWithKeys(fn ($k) => [$k->id => $nilai($k->aturan_kelas) ?? $k->berlaku]))'>
                @csrf
                <input type="hidden" name="school_id" value="{{ $schoolId }}">
                <div class="card-header pt-5"><h3 class="card-title fw-bold">Ubah aturan</h3></div>
                <div class="card-body pt-3">
                    <label class="form-label fw-semibold">Terapkan untuk</label>
                    <div class="d-flex flex-column gap-2 mb-5">
                        @if ($bolehGlobal)
                            <label class="form-check form-check-custom">
                                <input class="form-check-input" type="radio" name="cakupan" value="global" id="cakupan_global" @checked(! $school)>
                                <span class="form-check-label">Semua sekolah</span>
                            </label>
                        @endif
                        <label class="form-check form-check-custom {{ $school ? '' : 'opacity-50' }}">
                            <input class="form-check-input" type="radio" name="cakupan" value="sekolah" id="cakupan_sekolah" @disabled(! $school) @checked((bool) $school)>
                            <span class="form-check-label">{{ $school ? 'Seluruh kelas di '.$school->name : 'Satu sekolah (pilih sekolah dulu)' }}</span>
                        </label>
                        <label class="form-check form-check-custom {{ $school && $kelas->isNotEmpty() ? '' : 'opacity-50' }}">
                            <input class="form-check-input" type="radio" name="cakupan" value="kelas" id="cakupan_kelas" @disabled(! $school || $kelas->isEmpty())>
                            <span class="form-check-label">Kelas tertentu</span>
                        </label>
                    </div>

                    @if ($school && $kelas->isNotEmpty())
                        <div id="pilihKelas" class="border border-gray-300 rounded mb-5 d-none">
                            <div class="d-flex gap-2 p-2 border-bottom border-gray-200">
                                <input type="search" id="cariKelas" class="form-control form-control-sm" placeholder="Cari kelas…">
                                <button type="button" id="semuaKelas" class="btn btn-sm btn-light text-nowrap">Pilih semua</button>
                            </div>
                            <div class="px-3 py-2" style="max-height: 220px; overflow-y: auto;">
                                @foreach ($kelas as $k)
                                    <label class="form-check form-check-sm form-check-custom py-1 jg-item-kelas">
                                        <input class="form-check-input" type="checkbox" name="classroom_ids[]" value="{{ $k->id }}" id="kelas_{{ $k->id }}">
                                        <span class="form-check-label fs-7">{{ $k->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="px-3 py-1 border-top border-gray-200 text-muted fs-8" id="jumlahKelas">Belum ada kelas dipilih</div>
                        </div>
                    @endif

                    <label class="form-label fw-semibold">Cara absen yang diizinkan</label>
                    <div class="d-flex flex-column gap-4 mb-2">
                        @foreach (['allow_face' => ['Wajah', 'ki-user-tick', 'wajah'], 'allow_qr' => ['QR Code', 'ki-scan-barcode', 'qr'], 'allow_barcode' => ['Barcode batang', 'ki-barcode', 'barcode']] as $nama => [$label, $ik, $kunci])
                            <label class="form-check form-switch form-check-custom form-check-solid justify-content-between">
                                <span class="d-flex align-items-center gap-2 fs-6"><i class="ki-outline {{ $ik }} fs-3"></i>{{ $label }}</span>
                                <input class="form-check-input" type="checkbox" name="{{ $nama }}" value="1" id="{{ $nama }}" data-kunci="{{ $kunci }}" checked>
                            </label>
                        @endforeach
                    </div>
                    <div class="text-muted fs-8 mb-5">Minimal satu harus aktif. Absen kartu dari alat scanner yang tidak memberi tahu jenis kodenya diterima bila QR <em>atau</em> barcode aktif.</div>

                    <div class="d-flex gap-2">
                        <button class="btn btn-primary flex-grow-1">Simpan aturan</button>
                        <button class="btn btn-light-danger" formaction="{{ route('attendance-methods.hapus') }}" id="btnHapus"
                                onclick="return confirm('Hapus aturan cakupan ini? Cakupan itu akan mengikuti aturan di atasnya.')">Hapus</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    'use strict';
    const form = document.getElementById('formCara');
    if (!form) return;
    const data = {
        global: JSON.parse(form.dataset.global || 'null'),
        sekolah: JSON.parse(form.dataset.sekolah || 'null'),
        kelas: JSON.parse(form.dataset.kelas || '{}'),
    };
    const sakelar = form.querySelectorAll('input[data-kunci]');
    const pilihKelas = document.getElementById('pilihKelas');

    function isi(nilai) {
        const n = nilai || { wajah: true, qr: true, barcode: true };
        sakelar.forEach(s => { s.checked = !!n[s.dataset.kunci]; });
    }

    function kelasTerpilih() {
        return Array.from(form.querySelectorAll('input[name="classroom_ids[]"]:checked')).map(c => c.value);
    }

    function hitung() {
        const n = kelasTerpilih().length;
        const el = document.getElementById('jumlahKelas');
        if (el) el.textContent = n ? n + ' kelas dipilih' : 'Belum ada kelas dipilih';
        // Satu kelas dipilih: sakelar menampilkan aturan kelas itu.
        if (n === 1) isi(data.kelas[kelasTerpilih()[0]]);
    }

    function cakupan() {
        const r = form.querySelector('input[name=cakupan]:checked');
        return r ? r.value : null;
    }

    function terapkan() {
        const c = cakupan();
        if (pilihKelas) pilihKelas.classList.toggle('d-none', c !== 'kelas');
        if (c === 'global') isi(data.global);
        if (c === 'sekolah') isi(data.sekolah || data.global);
        if (c === 'kelas') hitung();
    }

    form.querySelectorAll('input[name=cakupan]').forEach(r => r.addEventListener('change', terapkan));
    form.querySelectorAll('input[name="classroom_ids[]"]').forEach(c => c.addEventListener('change', hitung));

    const cari = document.getElementById('cariKelas');
    if (cari) cari.addEventListener('input', function () {
        const q = this.value.toLowerCase();
        form.querySelectorAll('.jg-item-kelas').forEach(l => { l.style.display = l.textContent.toLowerCase().includes(q) ? '' : 'none'; });
    });
    const semua = document.getElementById('semuaKelas');
    if (semua) semua.addEventListener('click', function () {
        const terlihat = Array.from(form.querySelectorAll('.jg-item-kelas')).filter(l => l.style.display !== 'none').map(l => l.querySelector('input'));
        const sudah = terlihat.length && terlihat.every(i => i.checked);
        terlihat.forEach(i => { i.checked = !sudah; });
        hitung();
    });

    // Tombol "Atur" di tabel: pilih kelas itu saja di formulir.
    document.querySelectorAll('.jg-atur-kelas').forEach(function (b) {
        b.addEventListener('click', function () {
            const r = document.getElementById('cakupan_kelas');
            if (!r) return;
            r.checked = true;
            form.querySelectorAll('input[name="classroom_ids[]"]').forEach(c => { c.checked = c.value === b.dataset.id; });
            terapkan();
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    // Validasi ringan di peramban; server tetap memeriksa ulang.
    form.addEventListener('submit', function (e) {
        const hapus = e.submitter && e.submitter.id === 'btnHapus';
        if (cakupan() === 'kelas' && !kelasTerpilih().length) { e.preventDefault(); alert('Pilih minimal satu kelas.'); return; }
        if (!hapus && !Array.from(sakelar).some(s => s.checked)) {
            e.preventDefault();
            alert('Minimal satu cara absen harus aktif. Kalau semua dimatikan, siswa tidak bisa absen sama sekali.');
        }
    });

    terapkan();
})();
</script>
@endpush
