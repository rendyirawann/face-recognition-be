/**
 * Anti-spoof pasif (MiniFASNetV2, ONNX) untuk halaman Absensi Wajah.
 *
 * Menilai apakah wajah di depan kamera ASLI atau tiruan (foto cetak, layar
 * ponsel/monitor) dari satu frame — tanpa siswa harus menoleh atau berkedip.
 *
 * Model : MiniFASNetV2 (Silent-Face-Anti-Spoofing, Minivision; ONNX dari
 *         github.com/yakhyo/face-anti-spoofing). Masukan 1x3x80x80, BGR,
 *         nilai piksel 0..255 TANPA normalisasi, potongan wajah diperlebar
 *         2,7x dari kotak deteksi. Keluaran 3 logit; indeks 1 = asli.
 * Runtime: onnxruntime-web 1.20.1 (WASM), di-host sendiri — tidak ada CDN.
 *
 * Skor yang dikembalikan = peluang "asli" (0..1). Server menolak absensi
 * bila skor < FACE_MIN_LIVENESS (bawaan 0,5).
 */
(function (global) {
    'use strict';

    var BASE = (document.querySelector('meta[name="jargon-assets"]') || {}).content || '/admin/assets';
    var MODEL_URL = BASE + '/models/antispoof/MiniFASNetV2.onnx';
    var SCALE = 2.7;
    var SIZE = 80;

    var session = null, inputName = null, outputName = null;
    var loading = null, failed = null;
    var canvas = document.createElement('canvas');
    canvas.width = SIZE; canvas.height = SIZE;
    var ctx = canvas.getContext('2d', { willReadFrequently: true });

    function load() {
        if (loading) return loading;
        if (typeof ort === 'undefined') {
            failed = new Error('onnxruntime tidak termuat');
            return (loading = Promise.reject(failed));
        }
        ort.env.wasm.numThreads = 1;           // halaman tidak cross-origin isolated
        ort.env.wasm.wasmPaths = {
            wasm: BASE + '/vendor/onnxruntime/ort-wasm-simd-threaded.wasm',
            mjs:  BASE + '/vendor/onnxruntime/ort-wasm-simd-threaded.module.js'
        };
        loading = ort.InferenceSession.create(MODEL_URL, { executionProviders: ['wasm'] })
            .then(function (s) {
                session = s;
                inputName = s.inputNames[0];
                outputName = s.outputNames[0];
                return s;
            })
            .catch(function (e) { failed = e; throw e; });
        return loading;
    }

    /** Potong area wajah (diperlebar SCALE) dan ubah ke tensor BGR 0..255. */
    function tensorDari(video, box) {
        var W = video.videoWidth || video.width, H = video.videoHeight || video.height;
        var s = Math.min((H - 1) / box.height, (W - 1) / box.width, SCALE);
        var nw = box.width * s, nh = box.height * s;
        var cx = box.x + box.width / 2, cy = box.y + box.height / 2;
        var x1 = Math.max(0, Math.floor(cx - nw / 2)), y1 = Math.max(0, Math.floor(cy - nh / 2));
        var x2 = Math.min(W - 1, Math.floor(cx + nw / 2)), y2 = Math.min(H - 1, Math.floor(cy + nh / 2));
        ctx.drawImage(video, x1, y1, x2 - x1 + 1, y2 - y1 + 1, 0, 0, SIZE, SIZE);
        var px = ctx.getImageData(0, 0, SIZE, SIZE).data;
        var n = SIZE * SIZE, data = new Float32Array(3 * n);
        for (var i = 0; i < n; i++) {
            data[i]         = px[i * 4 + 2]; // B
            data[n + i]     = px[i * 4 + 1]; // G
            data[2 * n + i] = px[i * 4];     // R
        }
        return new ort.Tensor('float32', data, [1, 3, SIZE, SIZE]);
    }

    /** Peluang wajah asli (0..1) untuk satu frame. */
    function score(video, box) {
        return load().then(function () {
            var feeds = {};
            feeds[inputName] = tensorDari(video, box);
            return session.run(feeds);
        }).then(function (out) {
            var l = out[outputName].data;
            var m = Math.max(l[0], l[1], l[2]);
            var e0 = Math.exp(l[0] - m), e1 = Math.exp(l[1] - m), e2 = Math.exp(l[2] - m);
            return e1 / (e0 + e1 + e2);
        });
    }

    global.JargonAntiSpoof = {
        load: load,
        score: score,
        get ready() { return !!session; },
        get error() { return failed; }
    };
})(window);
