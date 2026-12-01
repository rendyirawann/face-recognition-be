{{-- Jumlah absen MASUK per cara (wajah / QR / barcode / kartu), untuk tabel rekap.
     $r berisi via_face, via_qr, via_barcode, via_card. --}}
@php
    $cara = array_filter([
        'face' => (int) ($r->via_face ?? 0),
        'qr' => (int) ($r->via_qr ?? 0),
        'barcode' => (int) ($r->via_barcode ?? 0),
        'card' => (int) ($r->via_card ?? 0),
    ]);
@endphp
@if ($cara)
    <div class="d-flex flex-wrap gap-1 justify-content-center">
        @foreach ($cara as $m => $n)
            @php [$label, $ikon, $warna] = \App\Models\Attendance::METODE[$m]; @endphp
            <span class="badge badge-light-{{ $warna }} fs-9 gap-1" title="{{ $n }}x absen masuk dengan {{ $label }}">
                <i class="ki-outline {{ $ikon }} fs-8 text-{{ $warna }}"></i>{{ $label }} {{ $n }}
            </span>
        @endforeach
    </div>
@else
    <span class="text-muted">-</span>
@endif
