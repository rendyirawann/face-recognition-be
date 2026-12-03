@extends('backend.layout.app')
@section('title', 'Absensi Kartu')

@section('content')
    <div class="jg-kios">
    @include('backend.partials._kios_tema', ['aktif' => 'kartu', 'api' => $apiBase])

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

            /* Panel mode alat scanner. */
            .jg-scanner { text-align: center; padding: clamp(28px, 6vh, 64px) 16px; border-radius: 20px;
                          background: var(--k-panel-2); border: 1px dashed var(--k-garis); }
            .jg-scanner .lingkar { width: 132px; height: 132px; margin: 0 auto 22px; border-radius: 50%;
                                   display: grid; place-items: center; background: var(--k-panel);
                                   border: 2px solid var(--k-aksen); position: relative; }
            .jg-scanner .lingkar::after { content: ""; position: absolute; inset: -10px; border-radius: 50%;
                                          border: 2px solid var(--k-aksen); opacity: .35; animation: jg-denyut 1.8s ease-out infinite; }
            .jg-scanner .lingkar i { font-size: 3.6rem; color: var(--k-aksen); }
            .jg-scanner .judul { font-size: clamp(1.4rem, 2.6vw, 2rem); font-weight: 800; color: var(--k-kuat); }
            .jg-scanner .sub { color: var(--k-redup); margin-top: 6px; }
            .jg-pil { display: inline-flex; align-items: center; gap: 8px; margin-top: 18px; padding: 6px 14px;
                      border-radius: 999px; background: var(--k-panel); border: 1px solid var(--k-garis);
                      font-size: .85rem; color: var(--k-teks); }
            .jg-pil .titik { width: 9px; height: 9px; border-radius: 50%; background: var(--k-redup); }
            .jg-pil.hidup .titik { background: #22c55e; box-shadow: 0 0 0 4px rgba(34,197,94,.2); }
            @keyframes jg-denyut { from { transform: scale(.9); opacity: .5; } to { transform: scale(1.25); opacity: 0; } }
            @media (prefers-reduced-motion: reduce) { .jg-scanner .lingkar::after { animation: none; } }

            #kodeManual::placeholder { text-transform: none; }
            #kodeManual { text-transform: uppercase; font-family: Consolas, monospace; letter-spacing: .12em; font-size: 1.05rem; }
            #riwayat td { padding: 10px 6px; }
            #riwayat td:first-child { color: var(--k-redup); font-variant-numeric: tabular-nums; white-space: nowrap; }
        </style>
    @endpush

    {{-- Belum dipasangkan: pairing langsung di sini. Hasilnya disimpan di
         kunci localStorage yang sama dengan Absensi Wajah, jadi satu kali
         pairing berlaku untuk kedua halaman. --}}
    <div id="belumPair" class="card card-flush d-none">
        <div class="card-body text-center py-10">
            <div class="fs-3 fw-bold mb-3">Tablet ini belum dipasangkan</div>
            <p class="text-muted mb-6">Buat perangkat di menu <strong>Perangkat Tablet</strong>, lalu masukkan kode pairing 8 digitnya di sini. Cukup sekali.</p>
            <form id="formPair" class="d-flex flex-wrap justify-content-center gap-2 mx-auto" style="max-width: 420px" autocomplete="off">
                <label class="visually-hidden" for="pairCode">Kode pairing</label>
                <input id="pairCode" class="form-control form-control-lg text-center flex-grow-1" style="min-width: 0; flex-basis: 200px; letter-spacing: .2em; font-family: Consolas, monospace"
                       inputmode="numeric" maxlength="8" placeholder="12345678">
                <button id="btnPair" class="btn btn-primary btn-lg">Pasangkan</button>
            </form>
            <div id="pairError" class="text-danger fs-7 mt-3 d-none" role="alert"></div>
        </div>
    </div>

    <div id="panelScan" class="row g-5 d-none">
        <div class="col-lg-7">
            <div class="card card-flush">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
                        <span class="text-muted fs-7 fw-semibold">Sumber</span>
                        <div class="jg-mode jg-sumber" role="group" aria-label="Cara membaca kartu">
                            <button type="button" data-sumber="kamera"><i class="ki-outline ki-camera fs-5 me-1"></i>Kamera tablet</button>
                            <button type="button" data-sumber="scanner"><i class="ki-outline ki-scan-barcode fs-5 me-1"></i>Alat scanner</button>
                        </div>
                    </div>

                    {{-- Mode alat scanner: kamera dimatikan, layar hanya meminta kartu
                         didekatkan. Pindaian ditangkap di mana pun fokus berada. --}}
                    <div id="panelScanner" class="jg-scanner d-none">
                        <div class="lingkar" aria-hidden="true"><i class="ki-outline ki-scan-barcode"></i></div>
                        <div class="judul">Dekatkan kartu ke alat scanner</div>
                        <div class="sub">Barcode batang di kartu langsung terbaca. Tidak perlu menekan apa pun.</div>
                        <div id="scannerPil" class="jg-pil"><span class="titik"></span><span id="scannerStatus">Menunggu pindaian pertama…</span></div>
                    </div>

                    <div id="panelKamera">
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
                    </div>{{-- #panelKamera --}}
                    <div class="separator my-5"></div>
                    <label class="form-label fs-7" for="kodeManual">Ketik kode kartu (bila kartu rusak)</label>
                    <form id="formManual" class="d-flex gap-2" autocomplete="off">
                        <input id="kodeManual" class="form-control" maxlength="64" placeholder="Contoh: 0927D5EA26FE" autocapitalize="characters">
                        <button class="btn btn-light-primary">Kirim</button>
                    </form>
                    <div class="text-muted fs-8 mt-2">Alat scanner USB/Bluetooth tidak perlu kolom ini: pindaiannya ditangkap otomatis, di mode mana pun.</div>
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

    // --- Pairing (sama dengan Absensi Wajah: POST /v1/devices/pair) ---
    el('formPair').addEventListener('submit', async function (ev) {
        ev.preventDefault();
        const code = el('pairCode').value.trim();
        const galat = (pesan) => { el('pairError').textContent = pesan; el('pairError').classList.remove('d-none'); };
        el('pairError').classList.add('d-none');
        if (!/^[0-9]{8}$/.test(code)) { galat('Kode pairing harus 8 digit angka.'); return; }

        el('btnPair').disabled = true;
        try {
            const res = await fetch(API + '/v1/devices/pair', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    pairing_code: code,
                    app_version: 'web-admin',
                    os_version: navigator.userAgent.slice(0, 60),
                    hardware_id: 'browser-' + (navigator.userAgent.length * 7919)
                })
            });
            let json = null;
            try { json = await res.json(); } catch (e) { /* bukan JSON */ }
            if (!res.ok) throw new Error((json && json.message) || ('Gagal (kode ' + res.status + ')'));
            localStorage.setItem(STORE_KEY, JSON.stringify(json.data));
            // Muat ulang: halaman (dan petunjuk cara absen di header)
            // dimulai bersih dengan perangkat yang baru.
            location.reload();
        } catch (e) {
            galat(e.message || String(e));
            el('btnPair').disabled = false;
        }
    });

    if (!device || !device.device_token) {
        el('belumPair').classList.remove('d-none');
        el('pairCode').focus();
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

    // Bunyi umpan balik. Siswa di depan alat scanner sering tidak melihat
    // layar; bunyi berbeda untuk berhasil dan gagal membuat petugas tahu
    // tanpa menoleh. AudioContext dibuat saat interaksi pertama (aturan
    // autoplay peramban); ketikan alat scanner juga terhitung interaksi.
    let audio = null;
    function siapkanAudio() {
        if (audio) return;
        try { audio = new (window.AudioContext || window.webkitAudioContext)(); } catch (e) { audio = null; }
    }
    ['pointerdown', 'keydown'].forEach(function (ev) { document.addEventListener(ev, siapkanAudio, { once: true, capture: true }); });
    function bunyi(jenis) {
        if (!audio) return;
        try {
            if (audio.state === 'suspended') audio.resume();
            const nada = jenis === 'ok' ? [880, 1320] : jenis === 'info' ? [660] : [220, 180];
            nada.forEach(function (f, i) {
                const o = audio.createOscillator(), g = audio.createGain(), t0 = audio.currentTime + i * 0.13;
                o.type = jenis === 'gagal' ? 'square' : 'sine';
                o.frequency.value = f;
                g.gain.setValueAtTime(0.0001, t0);
                g.gain.exponentialRampToValueAtTime(0.25, t0 + 0.01);
                g.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.12);
                o.connect(g); g.connect(audio.destination);
                o.start(t0); o.stop(t0 + 0.13);
            });
        } catch (e) { /* tanpa bunyi pun tetap berjalan */ }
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
    function dariKamera(teks, hasil) {
        const bersih = String(teks || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        if (!/^[A-Z0-9]{12}$/.test(bersih)) return;
        // Kamera tahu persis jenis kodenya; dicatat agar rekap bisa
        // membedakan absen QR dan barcode batang.
        let jenis = null;
        try {
            const f = String(hasil.result.format.formatName || hasil.result.format.format || '');
            jenis = /QR/i.test(f) ? 'qr' : (f ? 'barcode' : null);
        } catch (e) { jenis = null; }
        kirim(bersih, jenis);
    }

    /**
     * ANTREAN, bukan "buang bila sibuk".
     *
     * Versi sebelumnya membuang pindaian yang datang saat pindaian lain masih
     * dikirim. Di antrean pagi itu berbahaya: siswa B memindai kartunya
     * sementara layar masih hijau dengan nama siswa A, kartunya dibuang
     * diam-diam, dan B pergi mengira absennya tercatat. Sekarang setiap
     * pindaian masuk antrean dan diproses berurutan; layar selalu
     * menampilkan nama dari JAWABAN SERVER untuk kode itu, bukan tebakan.
     *
     * Kartu yang sama dalam 5 detik tetap diabaikan (kartu yang masih di
     * depan kamera terbaca di setiap bingkai).
     */
    const antrean = [];
    const MAKS_ANTREAN = 30;

    function kirim(kode, jenis) {
        kode = (kode || '').trim();
        if (!kode) return;
        const sekarang = Date.now();
        if (kode === kodeTerakhir && sekarang - waktuTerakhir < JEDA_KODE_SAMA_MS) return;
        if (antrean.some(a => a.kode === kode)) return;
        kodeTerakhir = kode; waktuTerakhir = sekarang;
        if (antrean.length >= MAKS_ANTREAN) {
            tampil('gagal', 'Antrean penuh', 'Tunggu sebentar, lalu pindai lagi.');
            bunyi('gagal');
            return;
        }
        antrean.push({ kode: kode, jenis: jenis || null });
        if (!sibuk) prosesAntrean();
    }

    async function prosesAntrean() {
        sibuk = true;
        try {
            while (antrean.length) await kirimSatu(antrean.shift());
        } finally {
            sibuk = false;
        }
    }

    /** Empat karakter terakhir kode, agar petugas bisa mencocokkan kartu di tangan. */
    const ekor = (kode) => 'Kartu …' + String(kode).slice(-4);

    async function kirimSatu(item) {
        const kode = item.kode;
        tampil('info', 'Memeriksa…', ekor(kode) + (antrean.length ? ' · ' + antrean.length + ' menunggu' : ''));
        try {
            const res = await fetch(API + '/v1/kiosk/card', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                           'Authorization': 'Device ' + device.device_token },
                body: JSON.stringify({ code: kode, format: item.jenis, client_time: new Date().toISOString(), nonce: nonce() })
            });
            let json = null;
            try { json = await res.json(); } catch (e) { /* bukan JSON */ }

            if (res.status === 401) {
                localStorage.removeItem(STORE_KEY);
                tampil('gagal', 'Perangkat tidak dikenal', 'Token tablet sudah dicabut. Masukkan kode pairing baru.');
                try { if (qr && qr.isScanning) await qr.stop(); } catch (e) { /* abaikan */ }
                el('panelScan').classList.add('d-none');
                el('belumPair').classList.remove('d-none');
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
                bunyi('gagal');
                return;
            }
            const d = (json && json.data) || {};
            const s = d.student || null;
            const nama = s ? s.full_name : 'Tidak dikenal';
            const kelas = (d.action === 'checked_in' || d.action === 'checked_out') ? 'ok'
                        : (d.action === 'already_recorded' ? 'info' : 'gagal');
            tampil(kelas, nama, d.message || '',
                   [s ? s.classroom_name : null, ekor(kode)].filter(Boolean).join(' · '));
            catat(nama, d.message || '');
            bunyi(kelas);
            if (kelas === 'ok' && navigator.vibrate) navigator.vibrate(120);
        } catch (e) {
            tampil('gagal', 'Tidak terhubung', 'Periksa koneksi internet tablet. ' + (e.message || ''), ekor(kode) + ' belum tercatat');
            bunyi('gagal');
        } finally {
            el('kodeManual').value = '';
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

    // --- Ketik manual ---
    el('kodeManual').addEventListener('input', function () {
        const k = this, a = k.selectionStart, b = k.selectionEnd;
        k.value = k.value.toUpperCase();
        try { k.setSelectionRange(a, b); } catch (e) { /* abaikan */ }
    });
    el('formManual').addEventListener('submit', function (ev) { ev.preventDefault(); kirim(el('kodeManual').value.toUpperCase()); });

    /**
     * Alat scanner USB/Bluetooth bekerja seperti keyboard: ia "mengetik"
     * isi barcode dalam beberapa milidetik lalu menekan Enter. Ketikan
     * secepat itu ditangkap di MANA PUN fokus berada, sehingga kolom ketik
     * tidak perlu aktif — di tablet, kolom yang aktif memunculkan keyboard
     * layar yang menutupi separuh layar.
     *
     * Manusia mengetik ~150 ms per huruf; alat scanner < 50 ms. Jeda di atas
     * JEDA_HURUF_MS memulai rangkaian baru. Alat yang disetel tanpa Enter di
     * akhir tetap ditangkap: rangkaian cepat sepanjang kode kartu dikirim
     * setelah hening sebentar.
     */
    const JEDA_HURUF_MS = 120;
    let pindai = '', hurufTerakhir = 0, timerPindai = null;

    function kirimDariScanner(isi) {
        // Awalan pengenal simbologi AIM (]C0 Code128, ]Q1 QR) dari sebagian
        // merek alat dibuang, sama seperti di API (normalisasi_kode_kartu).
        const aim = /^\]([A-Za-z])/.exec(String(isi || '').trim());
        // ]Q = QR; awalan lain = barcode batang. Tanpa awalan: tidak ditebak,
        // tercatat sebagai "kartu".
        const jenisAlat = aim ? (/^[QqDd]$/.test(aim[1]) ? 'qr' : 'barcode') : null;
        isi = String(isi || '').trim().replace(/^\][A-Za-z][0-9A-Za-z]/, '');
        const bersih = String(isi || '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        if (bersih.length < 4) return;              // sisa ketikan, bukan barcode
        el('scannerPil').classList.add('hidup');
        el('scannerStatus').textContent = 'Alat scanner terhubung · terakhir membaca '
            + new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        // Kode yang bentuknya bukan kode kartu tetap dikirim: petugas perlu
        // melihat penolakannya (mis. kartu sekolah lain, atau salah setelan alat).
        if (/^[A-Z0-9]{12}$/.test(bersih)) { kirim(bersih, jenisAlat); return; }
        // Dua kartu dipindai beruntun oleh alat tanpa Enter: kodenya
        // menempel. Hanya dipisah bila tanpa awalan apa pun dan panjangnya
        // pas kelipatan 12; selain itu dikirim apa adanya agar server menolak
        // dengan alasan yang terlihat, bukan ditebak.
        if (/^[A-Za-z0-9]+$/.test(String(isi).trim()) && bersih.length % 12 === 0) {
            for (let i = 0; i < bersih.length; i += 12) kirim(bersih.slice(i, i + 12), jenisAlat);
            return;
        }
        kirim(String(isi).trim(), jenisAlat);
    }

    document.addEventListener('keydown', function (ev) {
        // Ketikan di kolom manual diurus formnya sendiri.
        if (ev.target && (ev.target.id === 'kodeManual' || ev.target.id === 'pairCode')) return;
        if (ev.ctrlKey || ev.altKey || ev.metaKey) return;

        const kini = performance.now();
        if (ev.key === 'Enter' || ev.key === 'Tab') {
            if (pindai.length >= 4 && kini - hurufTerakhir < 400) {
                ev.preventDefault();                 // Enter jangan "menekan" tombol yang sedang fokus
                clearTimeout(timerPindai);
                const isi = pindai; pindai = '';
                kirimDariScanner(isi);
            }
            pindai = '';
            return;
        }
        if (ev.key.length !== 1) return;

        if (kini - hurufTerakhir > JEDA_HURUF_MS) pindai = '';
        pindai += ev.key;
        hurufTerakhir = kini;
        if (pindai.length > 1) ev.preventDefault();  // huruf kedua dst. pasti dari alat, bukan tombol pintas

        clearTimeout(timerPindai);
        timerPindai = setTimeout(function () {
            if (pindai.length >= 12) { const isi = pindai; pindai = ''; kirimDariScanner(isi); }
            pindai = '';
        }, 300);
    }, true);

    // --- Sumber: kamera tablet atau alat scanner ---
    let sumber = 'kamera';
    try { sumber = localStorage.getItem('jargon.kartu.sumber') || 'kamera'; } catch (e) { /* abaikan */ }
    if (sumber !== 'kamera' && sumber !== 'scanner') sumber = 'kamera';

    async function terapkanSumber() {
        document.querySelectorAll('.jg-sumber button').forEach(function (b) {
            b.classList.toggle('aktif', b.dataset.sumber === sumber);
            b.setAttribute('aria-pressed', b.dataset.sumber === sumber ? 'true' : 'false');
        });
        el('panelKamera').classList.toggle('d-none', sumber !== 'kamera');
        el('panelScanner').classList.toggle('d-none', sumber !== 'scanner');
        if (sumber === 'scanner') {
            // Kamera dilepas: hemat baterai tablet, dan Absensi Wajah di tab
            // lain bisa memakainya.
            try { if (qr && qr.isScanning) await qr.stop(); } catch (e) { /* abaikan */ }
            el('btnKamera').classList.remove('d-none');
            tampil('info', 'Siap', 'Dekatkan kartu ke alat scanner.');
        } else {
            tampil('info', 'Siap', 'Tunjukkan kartu ke kamera.');
            mulaiKamera(sumberAktif);
        }
    }
    document.querySelectorAll('.jg-sumber button').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.dataset.sumber === sumber) return;
            sumber = b.dataset.sumber;
            try { localStorage.setItem('jargon.kartu.sumber', sumber); } catch (e) { /* abaikan */ }
            terapkanSumber();
            b.blur();                                  // agar Enter alat scanner tidak menekan tombol ini
        });
    });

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
    terapkanSumber();
})();
</script>
@endpush
