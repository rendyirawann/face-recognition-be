{{-- Pilihan kelas untuk tablet ruang kelas: daftar centang, bukan select
     multi. Pada select multi, kelas yang terpilih dan yang belum tampak
     hampir sama, sehingga operator mengira semuanya sudah terpilih. --}}
<div class="jg-kelas border border-gray-300 rounded" data-school="{{ $sekolah }}"
     data-terpilih="{{ implode(',', $terpilih) }}">
    <div class="d-flex gap-2 p-2 border-bottom border-gray-200">
        <input type="search" class="form-control form-control-sm jg-kelas-cari" placeholder="Cari kelas…">
        <button type="button" class="btn btn-sm btn-light text-nowrap jg-kelas-semua">Pilih semua</button>
    </div>
    <div class="jg-kelas-list px-3 py-2" style="max-height: 200px; overflow-y: auto;"></div>
    <div class="px-3 py-1 border-top border-gray-200 text-muted fs-8 jg-kelas-jumlah">Belum ada kelas dipilih</div>
</div>
