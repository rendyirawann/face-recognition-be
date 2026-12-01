-- ==================================================================
-- 0032 : Absen kartu dicatat menurut jenis kodenya: 'qr' atau 'barcode'
--
-- Sekolah ingin tahu dari rekap apakah siswa absen dengan wajah, memindai
-- QR, atau memindai barcode batang. 'card' tetap sah untuk baris lama dan
-- untuk alat scanner yang tidak memberi tahu jenis kodenya.
--
-- Tidak ada perubahan pada aturan satu baris per siswa per hari
-- (UNIQUE (attendance_date, student_id), 0007): cara absen apa pun mengisi
-- baris yang sama, jadi absen masuk dengan wajah lalu memindai kartu
-- tidak pernah menghasilkan dua catatan.
-- ==================================================================

ALTER TABLE attendances DROP CONSTRAINT IF EXISTS attendances_check_in_method_check;
ALTER TABLE attendances DROP CONSTRAINT IF EXISTS attendances_check_out_method_check;
ALTER TABLE attendances
    ADD CONSTRAINT attendances_check_in_method_check
    CHECK (check_in_method IN ('face', 'manual', 'import', 'pkl', 'card', 'qr', 'barcode'));
ALTER TABLE attendances
    ADD CONSTRAINT attendances_check_out_method_check
    CHECK (check_out_method IN ('face', 'manual', 'import', 'pkl', 'card', 'qr', 'barcode'));
