@extends('backend.layout.app')
@section('title', 'Absensi Kartu')

@section('content')
    <div class="jg-kios">
    @include('backend.partials._kios_tema', ['aktif' => 'kartu'])

    @push('stylesheets')
        <style>
            /* html5-qrcode menyisipkan elemen selebar resolusi kamera; tanpa
               pembatas ini kolom kiri mendorong kolom hasil keluar layar. */
            .jg-kios { overflow-x: hidden; }
            .jg-kios .row > [class*="col-"] { min-width: 0; }
            #reader, #reader * { max-width: 100%; }
            .jg-mode { display: inline-flex; gap: 4px; padding: 4px; border-radius: 999px;
                       background: var(--k-panel); border: 1px solid var(--k-garis); flex-wrap: wrap; }
            .jg-mode button { border: 0; background: transparent; color: var(--k-redup); font-weight: 700;
                              padding: 8px 14px; border-radius: 999px; font-size: .9rem; }
            .jg-mode button.aktif { background: var(--k-aksen); color: var(--k-aksen-teks); }
            .jg-mode button:focus-visible { outline: 2px solid var(--k-emas); outline-offset: 2px; }
            #reader { width: 100%; border-radius: 20px; overflow: hidden; background: #050b14; min-height: 240px;
                      box-shadow: 0 0 0 1px var(--k-garis), 0 20px 50px rgba(0,0,0,.45); }
            #reader video { width: 100% !important; max-height: min(58vh, 520px); object-fit: cover; display: block; }
            #reader img[alt="Info icon"], #reader__dashboard_section_csr span { display: none !important; }

            .hasil { border-radius: 20px; padding: clamp(22px, 3vw, 36px); text-align: center;
                     border: 1px solid var(--k-garis); transition: background .25s, border-color .25s; }
            .hasil.info  { background: var(--k-panel); }
            .hasil.ok    { background: rgba(34, 197, 94, .16); border-color: rgba(34, 197, 94, .45); }
            .hasil.gagal { background: rgba(244, 63, 94, .16); border-color: rgba(244, 63, 94, .45); }
            .hasil .ikon { font-size: 2.6rem; line-height: 1; margin-bottom: 10px; }
            .hasil .nama { font-size: clamp(1.6rem, 3vw, 2.3rem); font-weight: 800; color: var(--k-kuat); line-height: 1.15; }
            .hasil #hasilPesan { color: var(--k-teks); }

            #kodeManual { font-family: Consolas, monospace; letter-spacing: .12em; font-size: 1.05rem; }
            #riwayat td { padding: 10px 6px; }
            #riwayat td:first-child { color: var(--k-redup); font-variant-numeric: tabular-nums; white-space: nowrap; }
        </style>
    @endpush

    {{-- Belum dipasangkan: pairing dilakukan di halaman Absensi Wajah dan
         berlaku juga di sini (kunci localStorage yang sama). --}}
    <div id="belumPair" class="card card-flush d-none">
        <div class="card-body text-center py-10">
            <div class="fs-3 fw-bold mb-3">Tablet ini belum dipasangkan</div>
            <p class="text-muted">Pasangkan sekali di halaman Absensi Wajah dengan kode 8 digit dari menu Perangkat Tablet. Setelah itu halaman ini langsung bisa dipakai.</p>
            <a href="{{ route('biometric.scan') }}" class="btn btn-primary">Buka Absensi Wajah untuk pairing</a>
        </div>
    </div>

    <div id="panelScan" class="row g-5 d-none">
        <div class="col-lg-7">
            <div class="card card-flush">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                        <div class="jg-mode" role="group" aria-label="Jenis kode yang dipindai">
                            <button type="button" data-mode="qr">QR Code</button>
                            <button type="button" data-mode="barcode">Barcode batang</button>
                            <button type="button" data-mode="semua">Keduanya</button>
                        </div>
                        <span class="text-muted fs-8" id="petunjukMode">Pilih sesuai kartu yang dicetak sekolah.</span>
                    </div>
                    <div id="reader"></div>
                    <div class="d-flex flex-wrap gap-2 mt-4 align-items-center">
                        <button id="btnKamera" class="btn btn-primary btn-lg">Nyalakan kamera</button>
                        <button id="btnGanti" class="btn btn-light d-none">Ganti kamera</button>
                        <span id="status" class="text-muted fs-7 ms-2"></span>
                    </div>
                    <div class="separator my-5"></div>
                    <label class="form-label fs-7" for="kodeManual">Alat scanner / ketik kode kartu</label>
                    <form id="formManual" class="d-flex gap-2" autocomplete="off">
                        <input id="kodeManual" class="form-control" maxlength="64" placeholder="Arahkan scanner, lalu pindai">
                        <button class="btn btn-light-primary">Kirim</button>
                    </form>
                    <div class="text-muted fs-8 mt-2">Scanner USB/Bluetooth bekerja seperti keyboard: kolom ini selalu siap menerima hasil pindaian.</div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div id="hasil" class="hasil info mb-5">
                <div class="ikon" id="hasilIkon" aria-hidden="true">&#128179;</div>
                <div class="nama" id="hasilNama">Siap</div>
                <div class="fs-5 mt-2" id="hasilPesan">Pindai kartu untuk absen.</div>
                <div class="text-muted mt-2" id="hasilMeta"></div>
            </div>
            <div class="card card-flush">
                <div class="card-header pt-4"><h3 class="card-title fs-6">Pindaian terakhir</h3></div>
                <div class="card-body pt-0">
                    <table class="table table-row-dashed fs-7 mb-0"><tbody id="riwayat"></tbody></table>
                </div>
            </div>
            <div class="d-flex align-items-center justify-content-between gap-3 mt-4">
                <div class="text-muted fs-8" id="infoPerangkat"></div>
                <button type="button" id="btnLepas" class="btn btn-sm btn-light text-nowrap">Lepas Perangkat</button>
            </div>
        </div>
    </div>
    </div>{{-- .jg-kios --}}
@endsection

@push('scripts')
{{-- Pembaca barcode: BarcodeDetector bawaan bila ada (Android/Chrome OS),
     selain itu polyfill zxing-cpp (WebAssembly). Pembaca JS bawaan
     html5-qrcode gagal membaca Code128 kartu dari webcam biasa; zxing-cpp
     membacanya. Berkas .wasm disimpan lokal, tidak diunduh dari CDN. --}}
<script src="{{ asset('assets/vendor/kartu/barcode-detector.js') }}"></script>
<script>
    try {
        BarcodeDetectionAPI.setZXingModuleOverrides({
            locateFile: function (path, prefix) {
                return path.endsWith('.wasm') ? @json(asset('assets/vendor/kartu')) + '/' + path : prefix + path;
            }
        });
    } catch (e) { /* BarcodeDetector bawaan dipakai; polyfill tidak perlu */ }
</script>
<script src="{{ asset('assets/vendor/kartu/html5-qrcode.min.js') }}"></script>
<script>
(function () {
    'use strict';
    const API = @json($apiBase);
    const STORE_KEY = 'jargon.kiosk.device';   // sama dengan Absensi Wajah
    const JEDA_KODE_SAMA_MS = 5000;            // kartu yang masih di depan kamera tidak dikirim berulang
    const el = (id) => document.getElementById(id);

    let device = null;
    try { device = JSON.parse(localStorage.getItem(STORE_KEY) || 'null'); } catch (e) { device = null; }

    if (!device || !device.device_token) {
        el('belumPair').classList.remove('d-none');
        return;
    }
    el('panelScan').classList.remove('d-none');
    el('infoPerangkat').textContent = device.device_name + ' (' + device.device_code + ') · ' + device.school_name;

    let sibuk = false, kodeTerakhir = '', waktuTerakhir = 0;

    function nonce() {
        const a = new Uint8Array(12);
        crypto.getRandomValues(a);
        return Array.from(a, b => b.toString(16).padStart(2, '0')).join('');
    }

    function tampil(kelas, nama, pesan, meta) {
        el('hasil').className = 'hasil ' + kelas + ' mb-5';
        el('hasilIkon').innerHTML = kelas === 'ok' ? '&#9989;' : kelas === 'gagal' ? '&#9888;&#65039;' : '&#128179;';
        el('hasilNama').textContent = nama;
        el('hasilPesan').textContent = pesan;
        el('hasilMeta').textContent = meta || '';
    }

    function catat(nama, pesan) {
        const tr = document.createElement('tr');
        const jam = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        tr.innerHTML = '<td class="text-muted">' + jam + '</td><td class="fw-bold"></td><td></td>';
        tr.children[1].textContent = nama;
        tr.children[2].textContent = pesan;
        el('riwayat').prepend(tr);
        while (el('riwayat').children.length > 12) el('riwayat').lastChild.remove();
    }

    /**
     * Hasil kamera disaring sebelum dikirim. Barcode batang yang terbaca
     * SEBAGIAN (kartu kabur, layar ponsel memantulkan cahaya) menghasilkan
     * potongan pendek yang ditolak server sebagai "tidak valid". Kode kartu
     * selalu 12 huruf/angka (migrasi 0030), jadi selain itu dianggap salah
     * baca dan diabaikan diam-diam — bingkai berikutnya biasanya benar.
     * Ketik manual/alat scanner tidak disaring: petugas perlu melihat
     * penolakannya.
     */
    function dariKamera(teks) {
        const bersih = String(teks || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        if (!/^[A-Z0-9]{12}$/.test(bersih)) return;
        kirim(bersih);
    }

    async function kirim(kode) {
        kode = (kode || '').trim();
        if (!kode || sibuk) return;
        const sekarang = Date.now();
        if (kode === kodeTerakhir && sekarang - waktuTerakhir < JEDA_KODE_SAMA_MS) return;
        kodeTerakhir = kode; waktuTerakhir = sekarang;

        sibuk = true;
        tampil('info', 'Memeriksa…', kode);
        try {
            const res = await fetch(API + '/v1/kiosk/card', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                           'Authorization': 'Device ' + device.device_token },
                body: JSON.stringify({ code: kode, client_time: new Date().toISOString(), nonce: nonce() })
            });
            let json = null;
            try { json = await res.json(); } catch (e) { /* bukan JSON */ }

            if (res.status === 401) {
                localStorage.removeItem(STORE_KEY);
                tampil('gagal', 'Perangkat tidak dikenal', 'Token tablet sudah dicabut. Pasangkan ulang di Absensi Wajah.');
                return;
            }
            if (!res.ok) {
                // Rincian per kolom ikut ditampilkan; "Data tidak valid" saja
                // tidak memberi tahu petugas apa yang harus diperbaiki.
                const rinci = (json && Array.isArray(json.errors))
                    ? json.errors.map(e => e.message).filter(Boolean).join('; ') : '';
                tampil('gagal', 'Gagal',
                    ((json && json.message) || ('Server menolak (kode ' + res.status + ')')) + (rinci ? ' — ' + rinci : ''),
                    'Kode terbaca: ' + kode);
                return;
            }
            const d = (json && json.data) || {};
            const s = d.student || null;
            const nama = s ? s.full_name : 'Tidak dikenal';
            const kelas = (d.action === 'checked_in' || d.action === 'checked_out') ? 'ok'
                        : (d.action === 'already_recorded' ? 'info' : 'gagal');
            tampil(kelas, nama, d.message || '', s ? (s.classroom_name || '') : '');
            catat(nama, d.message || '');
            if (kelas === 'ok' && navigator.vibrate) navigator.vibrate(120);
        } catch (e) {
            tampil('gagal', 'Tidak terhubung', 'Periksa koneksi internet tablet. ' + (e.message || ''));
        } finally {
            sibuk = false;
            el('kodeManual').value = '';
            el('kodeManual').focus();
        }
    }

    // --- Lepas pairing ---
    // Sama dengan tombol di Absensi Wajah: hanya melepas tablet INI (kunci
    // yang sama, jadi kedua halaman ikut terlepas). Token di server tetap
    // berlaku sampai admin menekan Cabut di menu Perangkat Tablet.
    el('btnLepas').addEventListener('click', async function () {
        if (!confirm('Lepas perangkat ini? Absensi Wajah dan Absensi Kartu di tablet ini berhenti, dan perlu kode pairing baru untuk memakainya lagi.')) return;
        try { if (qr && qr.isScanning) await qr.stop(); } catch (e) { /* abaikan */ }
        try { localStorage.removeItem(STORE_KEY); } catch (e) { /* abaikan */ }
        el('panelScan').classList.add('d-none');
        el('belumPair').classList.remove('d-none');
    });

    // --- Scanner keyboard / ketik manual ---
    el('formManual').addEventListener('submit', function (ev) { ev.preventDefault(); kirim(el('kodeManual').value); });
    el('kodeManual').focus();

    // --- Kamera ---
    let qr = null, kamera = [], idx = 0, sumberAktif;
    // Mode pindai. Membatasi format mempercepat pembacaan dan mengurangi
    // salah baca; kotak pindai mengikuti bentuk kodenya — persegi untuk QR,
    // lebar-pendek untuk barcode batang.
    const F = Html5QrcodeSupportedFormats;
    const MODE = {
        qr:      { format: [F.QR_CODE],
                   kotak: (w, h) => { const s = Math.floor(Math.min(w, h) * 0.72); return { width: s, height: s }; } },
        barcode: { format: [F.CODE_128],
                   kotak: (w, h) => ({ width: Math.floor(w * 0.88), height: Math.floor(Math.min(h * 0.42, w * 0.3)) }) },
        semua:   { format: [F.QR_CODE, F.CODE_128],
                   kotak: (w, h) => ({ width: Math.floor(w * 0.82), height: Math.floor(h * 0.7) }) },
    };
    let mode = 'semua';
    try { mode = localStorage.getItem('jargon.kartu.mode') || 'semua'; } catch (e) { /* abaikan */ }
    if (!MODE[mode]) mode = 'semua';
    const PETUNJUK = {
        qr: 'Tunjukkan QR ke kamera, jarak bebas.',
        barcode: 'Pegang kartu datar, jarak 15–25 cm, garis barcode tegak lurus kotak. Cahaya harus terang.',
        semua: 'QR paling cepat. Barcode batang: pegang datar, jarak 15–25 cm.',
    };
    function tandaiMode() {
        const p = document.getElementById('petunjukMode');
        if (p) p.textContent = PETUNJUK[mode];
        document.querySelectorAll('.jg-mode button').forEach(function (b) {
            b.classList.toggle('aktif', b.dataset.mode === mode);
            b.setAttribute('aria-pressed', b.dataset.mode === mode ? 'true' : 'false');
        });
    }
    tandaiMode();

    let menyalakan = false;
    const tunggu = (ms) => new Promise(r => setTimeout(r, ms));

    /**
     * Kamera pertama dibuka LANGSUNG dengan facingMode, tanpa
     * Html5Qrcode.getCameras() lebih dulu. getCameras() membuka kamera
     * sebentar untuk membaca namanya; webcam di Windows sering hanya mau
     * dibuka satu kali dalam satu waktu, sehingga pembukaan berikutnya —
     * yang sungguhan — gagal dengan NotReadableError.
     */
    async function mulaiKamera(sumber) {
        if (menyalakan) return;            // klik ganda tidak membuka kamera dua kali
        menyalakan = true;
        el('status').textContent = 'Menyalakan kamera…';
        try {
            if (qr && qr.isScanning) { await qr.stop(); await tunggu(300); }
            // Format ditetapkan saat pembuatan, jadi pembaca dibuat ulang
            // setiap kali mode berganti.
            if (!qr || qr.__mode !== mode) {
                try { if (qr) qr.clear(); } catch (e) { /* abaikan */ }
                qr = new Html5Qrcode('reader', {
                    formatsToSupport: MODE[mode].format, verbose: false,
                    // BarcodeDetector bawaan Chrome/Android jauh lebih andal untuk
                    // barcode batang daripada pembaca JS; dipakai bila tersedia.
                    experimentalFeatures: { useBarCodeDetectorIfSupported: true },
                });
                qr.__mode = mode;
            }
            sumberAktif = sumber;
            const target = sumber || { facingMode: 'environment' };
            // Resolusi TINGGI diminta secara eksplisit. Bawaan pustaka adalah
            // resolusi rendah kamera (sering 640x480), dan pada resolusi itu
            // garis barcode batang yang rapat melebur menjadi satu — QR masih
            // terbaca, barcode batang tidak. Fokus berkelanjutan dipakai bila
            // kameranya mendukung (tablet; webcam laptop biasanya fokus tetap).
            const video = Object.assign(
                sumber ? { deviceId: { exact: sumber } } : { facingMode: 'environment' },
                {
                    width: { ideal: 1920 }, height: { ideal: 1080 },
                    advanced: [{ focusMode: 'continuous' }],
                }
            );
            const opsi = { fps: 15, qrbox: MODE[mode].kotak, videoConstraints: video };
            try {
                await qr.start(target, opsi, dariKamera, () => {});
            } catch (e) {
                // Sekali coba ulang: kamera yang baru dilepas halaman/tab lain
                // kadang butuh sesaat sebelum bisa dibuka lagi.
                if (!/NotReadable|Could not start/i.test(String(e && (e.name || e.message || e)))) throw e;
                await tunggu(1200);
                await qr.start(target, opsi, dariKamera, () => {});
            }
            el('status').textContent = 'Kamera aktif. Arahkan kartu ke kotak.';
            el('btnKamera').classList.add('d-none');
            // Daftar kamera dibaca SETELAH kamera berjalan; nama kamera
            // sudah bisa dibaca tanpa membuka kamera lagi.
            try { kamera = await Html5Qrcode.getCameras(); } catch (e) { kamera = []; }
            el('btnGanti').classList.toggle('d-none', kamera.length < 2);
        } catch (e) {
            const pesan = String((e && (e.message || e.name)) || e);
            el('status').textContent = /NotReadable|Could not start/i.test(pesan)
                ? 'Kamera sedang dipakai aplikasi atau tab lain (mis. Absensi Wajah, Zoom, WhatsApp). Tutup itu, lalu tekan Nyalakan kamera. Alat scanner tetap bisa dipakai.'
                : /NotAllowed|Permission/i.test(pesan)
                    ? 'Izin kamera ditolak. Izinkan kamera untuk situs ini, lalu tekan Nyalakan kamera.'
                    : 'Kamera tidak dapat dipakai: ' + pesan + '. Alat scanner tetap bisa dipakai.';
            el('btnKamera').classList.remove('d-none');
        } finally {
            menyalakan = false;
        }
    }

    el('btnKamera').addEventListener('click', function () { mulaiKamera(); });
    document.querySelectorAll('.jg-mode button').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.dataset.mode === mode) return;
            mode = b.dataset.mode;
            try { localStorage.setItem('jargon.kartu.mode', mode); } catch (e) { /* abaikan */ }
            tandaiMode();
            mulaiKamera(sumberAktif);  // kamera yang sama, hanya jenis kodenya berganti
        });
    });
    el('btnGanti').addEventListener('click', function () {
        if (!kamera.length) return;
        idx = (idx + 1) % kamera.length;
        mulaiKamera(kamera[idx].id);
    });
    // Lepaskan kamera saat meninggalkan halaman, agar Absensi Wajah yang
    // dibuka sesudahnya tidak mendapat NotReadableError.
    window.addEventListener('pagehide', function () { try { if (qr && qr.isScanning) qr.stop(); } catch (e) {} });
    mulaiKamera();
})();
</script>
@endpush
