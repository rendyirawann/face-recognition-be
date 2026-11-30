-- ==================================================================
-- 0031 : Satu tablet kelas boleh melayani lebih dari satu kelas
--
-- Contoh: satu tablet di lab yang dipakai bergantian X TKJ 1 dan
-- X TKJ 2. Sebelumnya `devices.classroom_id` hanya muat satu kelas.
--
-- `classroom_ids` kosong berarti SEMUA kelas (gerbang, kantor, mobile).
-- `classroom_id` tetap ada demi kompatibilitas: berisi kelasnya bila
-- tepat satu, NULL bila nol atau lebih dari satu. Aturan jam per kelas
-- (rules::resolve_rule) membaca kolom itu, jadi tablet beberapa kelas
-- memakai aturan sekolah.
-- ==================================================================

ALTER TABLE devices
    ADD COLUMN IF NOT EXISTS classroom_ids UUID[] NOT NULL DEFAULT '{}';

UPDATE devices
   SET classroom_ids = ARRAY[classroom_id]
 WHERE classroom_id IS NOT NULL
   AND placement = 'classroom'
   AND cardinality(classroom_ids) = 0;

-- Gerbang/kantor/mobile berlaku untuk semua kelas; kelas yang terlanjur
-- terisi pada perangkat seperti itu dibersihkan agar tidak membatasi
-- daftar siswanya tanpa terlihat di formulir.
UPDATE devices
   SET classroom_id = NULL, classroom_ids = '{}'
 WHERE placement <> 'classroom';
