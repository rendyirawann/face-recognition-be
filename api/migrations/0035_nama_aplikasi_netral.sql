-- ==================================================================
-- 0035 : Nama aplikasi bawaan yang netral
--
-- Database baru dulu lahir dengan nama "Absensi Face Recognition -
-- Disdik Sumut" dan tagline Dinas Pendidikan Provinsi Sumatera Utara,
-- warisan proyek awal. Sistem ini kini dipakai sekolah SD/SMP/SMK di
-- luar lingkup itu, dan nama itu muncul di judul setiap halaman.
--
-- HANYA nilai bawaan pabrik yang diganti. Nama yang sudah diubah sendiri
-- oleh sekolah lewat menu Pengaturan (mis. "Absensi Wajah SMKS Sinar
-- Husni") tidak disentuh. Ganti namanya kapan saja di Pengaturan.
-- ==================================================================

UPDATE settings SET value = 'Absensi Sekolah', updated_at = NOW()
 WHERE key = 'site_name' AND value = 'Absensi Face Recognition - Disdik Sumut';

UPDATE settings SET value = 'Absensi wajah, QR, dan barcode siswa', updated_at = NOW()
 WHERE key = 'app_tagline' AND value = 'Super Apps Dinas Pendidikan Provinsi Sumatera Utara';

-- Baris ini tidak dibaca aplikasi (versi model diambil dari .env), tetapi
-- nilai lama 'faceapi-v1' menyesatkan siapa pun yang memeriksa tabelnya.
UPDATE settings SET value = 'faceapi-v2', updated_at = NOW()
 WHERE key = 'face_model_version' AND value = 'faceapi-v1';
