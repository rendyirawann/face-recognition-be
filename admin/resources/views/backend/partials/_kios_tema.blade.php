{{--
    Tema mode kios untuk Absensi Wajah dan Absensi Kartu.

    Satu berkas untuk dua halaman agar keduanya terasa satu aplikasi saat
    tablet berpindah tab. Hanya CSS dan header: ID elemen dan JavaScript
    masing-masing halaman tidak disentuh.

    Dipakai:  @include('backend.partials._kios_tema', ['aktif' => 'wajah'|'kartu'])
--}}
@push('stylesheets')
<style>
    /* Chrome dashboard tidak berguna di tablet gerbang. */
    #kt_header, #kt_app_sidebar, #kt_sidebar_overlay, .footer, #kt_footer,
    #kt_app_header, #kt_app_footer { display: none !important; }
    #kt_content_container, .app-container { padding: 0 !important; max-width: none !important; }
    .content, .app-content { padding: 0 !important; }
    .header-fixed[data-kt-sticky-header="on"] .wrapper, .wrapper { padding-top: 0 !important; padding-left: 0 !important; }
    .app-wrapper { margin-left: 0 !important; }

    /* Terang = bawaan. Gelap mengikuti atribut data-bs-theme yang juga
       dipakai pengaturan tema dashboard (Terang / Gelap / Sistem), jadi
       pilihan di dashboard dan di layar kios selalu sama. */
    :root {
        --k-bg-1: #eef4f7;
        --k-bg-2: #e3eef0;
        --k-glow-1: rgba(13, 148, 136, .14);
        --k-glow-2: rgba(245, 158, 11, .10);
        --k-panel: rgba(255, 255, 255, .78);
        --k-panel-2: rgba(15, 31, 46, .06);
        --k-garis: rgba(15, 31, 46, .10);
        --k-teks: #1e2f40;
        --k-kuat: #0b1a28;
        --k-redup: #5d6f82;
        --k-aksen: #0d9488;
        --k-aksen-teks: #ffffff;
        --k-emas: #d97706;
        --k-bayang: 0 10px 30px rgba(15, 31, 46, .08);
    }
    [data-bs-theme="dark"] {
        --k-bg-1: #0b1424;
        --k-bg-2: #0f2a33;
        --k-glow-1: rgba(45, 212, 191, .18);
        --k-glow-2: rgba(251, 191, 36, .10);
        --k-panel: rgba(255, 255, 255, .06);
        --k-panel-2: rgba(255, 255, 255, .10);
        --k-garis: rgba(255, 255, 255, .10);
        --k-teks: #e6edf5;
        --k-kuat: #ffffff;
        --k-redup: #93a4b8;
        --k-aksen: #2dd4bf;
        --k-aksen-teks: #062a28;
        --k-emas: #fbbf24;
        --k-bayang: 0 10px 30px rgba(0, 0, 0, .28);
    }
    html, body, .app-root, .app-page, .app-main, #kt_app_main, .page, .wrapper {
        background: radial-gradient(1200px 600px at 85% -10%, var(--k-glow-1), transparent 60%),
                    radial-gradient(900px 500px at -10% 110%, var(--k-glow-2), transparent 60%),
                    linear-gradient(160deg, var(--k-bg-1), var(--k-bg-2)) fixed !important;
        color: var(--k-teks);
    }

    .jg-kios { padding: clamp(12px, 2.2vw, 28px); min-height: 100vh; }

    /* ---------- Header ---------- */
    .jg-kios-atas {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
        gap: 14px 20px; margin-bottom: clamp(14px, 2vw, 24px);
    }
    .jg-kios-judul { display: flex; align-items: center; gap: 14px; min-width: 0; }
    .jg-kios-logo {
        width: 48px; height: 48px; flex: none; border-radius: 14px;
        background: linear-gradient(145deg, #0e4d4c, #082630);
        display: grid; place-items: center; box-shadow: 0 6px 20px rgba(0,0,0,.35);
        color: var(--k-emas); font-size: 24px;
    }
    .jg-kios-judul h1 { margin: 0; color: var(--k-kuat); font-size: clamp(1.2rem, 2.2vw, 1.6rem); font-weight: 800; letter-spacing: -.01em; }
    .jg-kios-judul small { display: block; color: var(--k-redup); font-size: .85rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .jg-kios-jam { text-align: right; line-height: 1.1; font-variant-numeric: tabular-nums; }
    .jg-kios-jam b { display: block; color: var(--k-kuat); font-size: clamp(1.6rem, 3.4vw, 2.4rem); font-weight: 800; letter-spacing: .02em; }
    .jg-kios-jam span { color: var(--k-redup); font-size: .85rem; }

    .jg-kios-tab {
        display: inline-flex; gap: 4px; padding: 4px; border-radius: 999px;
        background: var(--k-panel); border: 1px solid var(--k-garis);
    }
    .jg-kios-tab a {
        display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 999px;
        color: var(--k-redup); font-weight: 600; font-size: .92rem; text-decoration: none; white-space: nowrap;
        transition: background .15s, color .15s;
    }
    .jg-kios-tab a:hover { color: var(--k-kuat); }
    .jg-kios-tab a.aktif, .jg-kios-tema button.aktif { background: var(--k-aksen); color: var(--k-aksen-teks); }
    .jg-kios-tab a:focus-visible { outline: 2px solid var(--k-emas); outline-offset: 2px; }

    .jg-kios-kanan { display: flex; align-items: center; gap: 14px; }
    .jg-kios-tema { display: inline-flex; gap: 2px; padding: 3px; border-radius: 999px;
        background: var(--k-panel); border: 1px solid var(--k-garis); }
    .jg-kios-tema button { border: 0; background: transparent; color: var(--k-redup); width: 34px; height: 34px;
        border-radius: 999px; display: grid; place-items: center; cursor: pointer; font-size: 16px; }
    .jg-kios-tema button:hover { color: var(--k-kuat); }
    .jg-kios-tema button:focus-visible { outline: 2px solid var(--k-emas); outline-offset: 2px; }

    /* ---------- Panel (menimpa card Metronic di dalam .jg-kios) ---------- */
    .jg-kios .card {
        background: var(--k-panel) !important; border: 1px solid var(--k-garis) !important;
        border-radius: 20px !important; box-shadow: var(--k-bayang) !important;
        backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); color: var(--k-teks);
    }
    .jg-kios .card-header { border-bottom: 1px solid var(--k-garis) !important; min-height: 56px; }
    .jg-kios .card-title, .jg-kios h3, .jg-kios .fw-bold.text-gray-800, .jg-kios .text-gray-700,
    .jg-kios .text-gray-800, .jg-kios .text-gray-900 { color: var(--k-kuat) !important; }
    .jg-kios .text-muted { color: var(--k-redup) !important; }
    .jg-kios .table { color: var(--k-teks); }
    .jg-kios .table td, .jg-kios .table th { border-color: var(--k-garis) !important; background: transparent !important; }
    .jg-kios .separator { border-color: var(--k-garis) !important; }
    .jg-kios code { background: rgba(255,255,255,.08); color: var(--k-aksen); }
    .jg-kios .badge-light { background: var(--k-panel-2) !important; color: var(--k-teks) !important; }
    .jg-kios .form-control {
        background: rgba(255,255,255,.06) !important; border: 1px solid var(--k-garis) !important;
        color: var(--k-kuat) !important; border-radius: 12px;
    }
    .jg-kios .form-control::placeholder { color: var(--k-redup); }
    .jg-kios .form-control:focus { border-color: var(--k-aksen) !important; box-shadow: 0 0 0 3px color-mix(in srgb, var(--k-aksen) 25%, transparent) !important; }
    .jg-kios .btn { border-radius: 12px; font-weight: 700; }
    .jg-kios .btn-primary { background: var(--k-aksen) !important; border-color: var(--k-aksen) !important; color: var(--k-aksen-teks) !important; }
    .jg-kios .btn-primary:disabled { opacity: .45; }
    .jg-kios .btn-light, .jg-kios .btn-light-primary {
        background: var(--k-panel-2) !important; color: var(--k-teks) !important; border: 1px solid var(--k-garis) !important;
    }
    .jg-kios .btn-light-danger { background: rgba(244,63,94,.14) !important; color: #e11d48 !important; }
    [data-bs-theme="dark"] .jg-kios .btn-light-danger { color: #fecdd3 !important; }
    .jg-kios .alert { background: color-mix(in srgb, var(--k-aksen) 10%, transparent) !important; color: var(--k-teks) !important; border: 1px solid color-mix(in srgb, var(--k-aksen) 30%, transparent); border-radius: 14px; }
    .jg-kios a:not(.btn):not(.jg-kios-tab a) { color: var(--k-aksen); }

    /* Area kamera: sudut membulat, bingkai bercahaya, tinggi mengikuti layar. */
    .jg-kios-kamera { border-radius: 20px; overflow: hidden; position: relative; background: #050b14;
        box-shadow: 0 0 0 1px var(--k-garis), 0 20px 50px rgba(0,0,0,.45); }
    .jg-kios-kamera video { width: 100%; display: block; max-height: min(62vh, 560px); object-fit: cover; }
    .jg-kios-kamera::after { /* sudut pindai */
        content: ""; position: absolute; inset: 14px; pointer-events: none; border-radius: 14px;
        background:
            linear-gradient(var(--k-aksen), var(--k-aksen)) top left / 34px 4px no-repeat,
            linear-gradient(var(--k-aksen), var(--k-aksen)) top left / 4px 34px no-repeat,
            linear-gradient(var(--k-aksen), var(--k-aksen)) top right / 34px 4px no-repeat,
            linear-gradient(var(--k-aksen), var(--k-aksen)) top right / 4px 34px no-repeat,
            linear-gradient(var(--k-aksen), var(--k-aksen)) bottom left / 34px 4px no-repeat,
            linear-gradient(var(--k-aksen), var(--k-aksen)) bottom left / 4px 34px no-repeat,
            linear-gradient(var(--k-aksen), var(--k-aksen)) bottom right / 34px 4px no-repeat,
            linear-gradient(var(--k-aksen), var(--k-aksen)) bottom right / 4px 34px no-repeat;
        opacity: .9;
    }

    /* Kartu hasil: besar, dibaca dari jarak satu meter. */
    .jg-kios-hasil { text-align: center; padding: clamp(20px, 3vw, 32px) !important; }
    .jg-kios-hasil .jg-nama { font-size: clamp(1.6rem, 3vw, 2.3rem); font-weight: 800; line-height: 1.15; }

    .jg-kios-keluar { position: fixed; right: 12px; bottom: 12px; z-index: 1050; opacity: .35;
        background: var(--k-panel) !important; color: var(--k-redup) !important; border: 1px solid var(--k-garis) !important; }
    .jg-kios-keluar:hover, .jg-kios-keluar:focus { opacity: 1; }

    /* ---------- Responsif ---------- */
    @media (max-width: 767.98px) {
        .jg-kios-jam { text-align: left; }
        .jg-kios-tab { width: 100%; overflow-x: auto; }
        .jg-kios-tab a { flex: 1; justify-content: center; padding: 8px 10px; font-size: .85rem; }
        .jg-kios-kamera video { max-height: 48vh; }
    }
    @media (prefers-reduced-motion: reduce) { .jg-kios * { transition: none !important; animation: none !important; } }
</style>
@endpush

<a href="{{ route('dashboard') }}" class="btn btn-sm jg-kios-keluar">Keluar mode kios</a>

<div class="jg-kios-atas">
    <div class="jg-kios-judul">
        <div class="jg-kios-logo" aria-hidden="true">&#9728;</div>
        <div style="min-width:0">
            <h1>{{ $aktif === 'kartu' ? 'Absensi Kartu' : 'Absensi Wajah' }}</h1>
            <small>{{ auth()->user()?->school?->name ?? ($appSettings['site_name'] ?? 'Absensi Sekolah') }}</small>
        </div>
    </div>

    {{-- Hanya cara absen yang dipakai sekolah akun ini (App\Support\CaraAbsenKios).
         Superadmin/dinas tidak terikat satu sekolah, jadi melihat semuanya.
         Pendaftaran wajah ikut hilang bila sekolah tidak memakai wajah. --}}
    @php($caraKios = \App\Support\CaraAbsenKios::untukPengguna())
    @php($jumlahTab = (int) $caraKios['wajah'] + (int) $caraKios['kartu'] + (int) ($caraKios['wajah'] && auth()->user()?->can('view_face_enrollment')))
    @if ($jumlahTab > 1)
    <nav class="jg-kios-tab" aria-label="Cara absen">
        @if ($caraKios['wajah'])
            <a href="{{ route('biometric.scan') }}" class="{{ $aktif === 'wajah' ? 'aktif' : '' }}">
                <i class="ki-outline ki-user-tick fs-4"></i>Wajah
            </a>
        @endif
        @if ($caraKios['kartu'])
            <a href="{{ route('attendance-card.scan') }}" class="{{ $aktif === 'kartu' ? 'aktif' : '' }}">
                <i class="ki-outline ki-scan-barcode fs-4"></i>Kartu
            </a>
        @endif
        @if ($caraKios['wajah'])
            @can('view_face_enrollment')
                <a href="{{ route('biometric.index') }}">
                    <i class="ki-outline ki-user-edit fs-4"></i>Pendaftaran
                </a>
            @endcan
        @endif
    </nav>
    @endif

    <div class="jg-kios-kanan">
        <div class="jg-kios-tema" role="group" aria-label="Tema tampilan">
            <button type="button" data-mode="light" title="Terang" aria-label="Tema terang">&#9728;&#65039;</button>
            <button type="button" data-mode="dark" title="Gelap" aria-label="Tema gelap">&#127769;</button>
            <button type="button" data-mode="system" title="Ikuti sistem" aria-label="Ikuti tema sistem">&#128421;&#65039;</button>
        </div>
        <div class="jg-kios-jam" aria-live="off">
            <b id="jgJam">--:--</b>
            <span id="jgTanggal"></span>
        </div>
    </div>
</div>

{{-- Petunjuk cara absen yang aktif untuk sekolah tablet ini (migrasi 0033).
     Hanya informasi: aturan KELAS bisa membuka cara yang dimatikan di tingkat
     sekolah, jadi layar tidak memblokir apa pun — server yang menolak, per
     siswa, menurut kelasnya. --}}
<div id="jgCaraInfo" class="alert d-none d-flex align-items-center gap-3 py-3 px-4 mb-5" role="status">
    <i class="ki-outline ki-information-5 fs-2"></i>
    <span id="jgCaraTeks" class="fs-7"></span>
</div>

@push('scripts')
<script>
(function () {
    const api = @json($api ?? null);
    const aktif = @json($aktif);
    let dev = null;
    try { dev = JSON.parse(localStorage.getItem('jargon.kiosk.device') || 'null'); } catch (e) { dev = null; }
    if (!api || !dev || !dev.device_token) return;
    fetch(api + '/v1/kiosk/cara-absen', { headers: { 'Accept': 'application/json', 'Authorization': 'Device ' + dev.device_token } })
        .then(r => r.ok ? r.json() : null)
        .then(function (j) {
            const c = j && j.data; if (!c) return;
            const mati = [];
            if (!c.wajah) mati.push('wajah');
            if (!c.qr) mati.push('QR');
            if (!c.barcode) mati.push('barcode');
            if (!mati.length) return;
            const halamanMati = (aktif === 'wajah' && !c.wajah) || (aktif === 'kartu' && !c.qr && !c.barcode);
            const kotak = document.getElementById('jgCaraInfo');
            kotak.classList.remove('d-none');
            kotak.style.background = halamanMati ? 'rgba(244,63,94,.12)' : 'var(--k-panel)';
            kotak.style.border = '1px solid ' + (halamanMati ? 'rgba(244,63,94,.4)' : 'var(--k-garis)');
            document.getElementById('jgCaraTeks').textContent = (halamanMati
                ? 'Cara absen di halaman ini tidak diaktifkan untuk sekolah ini. '
                : 'Untuk sekolah ini, absen dengan ' + mati.join(' dan ') + ' tidak diaktifkan. ')
                + 'Kelas yang punya aturan sendiri bisa berbeda.';
        }).catch(function () { /* petunjuk saja; abaikan bila gagal */ });
})();
</script>
@endpush

@push('scripts')
<script>
(function () {
    const jam = document.getElementById('jgJam'), tgl = document.getElementById('jgTanggal');
    function tik() {
        const n = new Date();
        jam.textContent = n.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }).replace(/\./g, ':');
        tgl.textContent = n.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    }
    tik(); setInterval(tik, 1000);

    // Tema: kunci localStorage yang SAMA dengan pengaturan tema dashboard
    // (Metronic, "data-bs-theme": light | dark | system).
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    function bacaMode() { try { return localStorage.getItem('data-bs-theme') || 'system'; } catch (e) { return 'system'; } }
    function terapkan(mode) {
        const efektif = mode === 'system' ? (media.matches ? 'dark' : 'light') : mode;
        document.documentElement.setAttribute('data-bs-theme', efektif);
        document.querySelectorAll('.jg-kios-tema button').forEach(function (b) {
            b.classList.toggle('aktif', b.dataset.mode === mode);
            b.setAttribute('aria-pressed', b.dataset.mode === mode ? 'true' : 'false');
        });
    }
    document.querySelectorAll('.jg-kios-tema button').forEach(function (b) {
        b.addEventListener('click', function () {
            try { localStorage.setItem('data-bs-theme', b.dataset.mode); } catch (e) { /* mode privat */ }
            terapkan(b.dataset.mode);
        });
    });
    // "Sistem" ikut berubah saat tablet berganti terang/gelap (mis. jadwal malam).
    media.addEventListener('change', function () { if (bacaMode() === 'system') terapkan('system'); });
    terapkan(bacaMode());
})();
</script>
@endpush
