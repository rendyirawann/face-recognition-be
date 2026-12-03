"""Buat SQL impor sekolah, kelas, siswa, orang tua, dan wali kelas / guru BK
dari file Excel "DATA BASE SISWA".

    python buat_sql.py <keluaran-dir> <file.xlsx>=<NPSN>:<JENJANG> [...]

Keluaran (berisi DATA PRIBADI siswa — jangan di-commit, jangan dibagikan):
    00_bersihkan_bawaan.sql  hapus 2.084 sekolah contoh migrasi 0020 + akunnya
    01_impor_sekolah.sql     sekolah, akun sekolah/admin/kios, kelas, guru, siswa, orang tua
    laporan_impor.md         ringkasan + baris yang perlu dibetulkan sekolah

Sifat SQL-nya:
    * satu transaksi: gagal satu, batal semua;
    * aman diulang: ID ditentukan dari NPSN + kelas + baris Excel (uuid5), dan
      setiap INSERT memakai ON CONFLICT, jadi menjalankannya dua kali tidak
      menggandakan apa pun;
    * NISN yang dipakai dua siswa BERBEDA dikosongkan pada keduanya (NISN unik
      nasional; mana yang benar hanya sekolah yang tahu) dan dicatat di laporan.
"""
import collections
import os
import re
import sys
import uuid

sys.path.insert(0, os.path.dirname(__file__))
from baca_excel import baca  # noqa: E402

NS = uuid.UUID('7f1c2a9e-5b3d-4c1e-9a8f-0d6b2e4f1a77')

# Hash bcrypt yang SAMA dengan migrasi 0023/0029 (sandi awal, wajib diganti saat login pertama).
HASH = {
    'sekolah': '$2y$12$JY1tJRneZGGiabjY1ShTpuuJke4X5lzrsuo3tK9lvSW3fB6M3nO7y',  # Sekolah#2026
    'admin':   '$2y$12$nzImtrguvpC.hN1I72VN3.jJPkmIPmYBujjD9YwQ6JvPxyBAXsFTi',  # Admin#2026
    'kios':    '$2y$12$KaUMG/18ewgjUJG4pxSVw.0jD//.rEmcYI.LOOhtMKpRPxJS3CcHa',  # Kios#2026
    'guru':    None,                                                              # Guru#2026, diisi main()
}


def q(s):
    """Literal SQL; None -> NULL."""
    if s is None or s == '':
        return 'NULL'
    return "'" + str(s).replace("'", "''") + "'"


def uid(*bagian):
    return str(uuid.uuid5(NS, '/'.join(str(b) for b in bagian)))


def slug(s):
    return re.sub(r'[^a-z0-9]+', '-', s.lower()).strip('-')


def wa_luar_negeri(mentah):
    """Nomor luar negeri (+60 Malaysia dsb.) disimpan apa adanya dalam bentuk +kode."""
    d = re.sub(r'\D', '', mentah or '')
    if d.startswith('60') and 10 <= len(d) <= 13:
        return '+' + d
    return ''


def main():
    keluar = sys.argv[1]
    berkas = []
    for a in sys.argv[2:]:
        f, sisa = a.rsplit('=', 1)
        npsn, jenjang = sisa.split(':')
        berkas.append((f, npsn, jenjang))
    import subprocess
    HASH['guru'] = subprocess.check_output(
        ['php', '-r', 'echo password_hash("Guru#2026", PASSWORD_BCRYPT, ["cost"=>12]);'], text=True).strip()

    data = [(baca(f), npsn, jenjang) for f, npsn, jenjang in berkas]

    # NISN dipakai lebih dari satu siswa (di file mana pun) -> dikosongkan.
    hitung = collections.Counter(s['nisn'] for h, _, _ in data for k in h['kelas'] for s in k['siswa'] if len(s['nisn']) == 10)
    nisn_dobel = {n for n, c in hitung.items() if c > 1}

    sql, lap = [], []
    w = sql.append
    w('-- Impor sekolah dari Excel. Dibuat oleh tools/impor_sekolah/buat_sql.py.')
    w('-- BERISI DATA PRIBADI SISWA. Jangan di-commit, jangan dibagikan.')
    w('\\set ON_ERROR_STOP on')
    w('BEGIN;')
    w("CREATE TEMP TABLE _ta AS SELECT id FROM academic_years WHERE is_active LIMIT 1;")
    w("DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM _ta) THEN RAISE EXCEPTION 'Tidak ada tahun ajaran aktif'; END IF; END $$;")

    lap.append('# Laporan impor sekolah\n')
    total = collections.Counter()
    for h, npsn, jenjang in data:
        nama_sekolah = h['sekolah']
        sid = f"(SELECT id FROM schools WHERE npsn = {q(npsn)})"
        w(f'\n-- ================= {nama_sekolah} ({npsn}) =================')
        w(f"""INSERT INTO schools (npsn, name, slug, jenjang, status, region_id, district, is_active)
VALUES ({q(npsn)}, {q(nama_sekolah)}, {q(slug(nama_sekolah) + '-' + npsn)}, {q(jenjang)}, 'negeri',
        (SELECT id FROM regions WHERE code = '1207'), NULL, TRUE)
ON CONFLICT (npsn) DO UPDATE SET name = EXCLUDED.name, jenjang = EXCLUDED.jenjang, deleted_at = NULL, updated_at = NOW();""")

        # Akun sekolah / admin / kios — pola migrasi 0023 & 0029.
        for peran, uname, nama in [('sekolah', npsn, nama_sekolah), ('admin', f'admin.{npsn}', f'Admin {nama_sekolah}'),
                                   ('kios', f'kios.{npsn}', f'Kios {nama_sekolah}')]:
            w(f"""INSERT INTO users (id, name, username, email, password, school_id, is_active, must_change_password)
VALUES ({q(uid('user', uname))}, {q(nama)}, {q(uname)}, {q(uname.lower() + '@sekolah.local')}, {q(HASH[peran])}, {sid}, TRUE, TRUE)
ON CONFLICT (username) DO UPDATE SET school_id = EXCLUDED.school_id, deleted_at = NULL;
INSERT INTO model_has_roles (role_id, model_type, model_id)
SELECT r.id, 'App\\Models\\User', u.id FROM roles r, users u
 WHERE r.name = {q(peran)} AND r.guard_name = 'web' AND u.username = {q(uname)}
ON CONFLICT DO NOTHING;""")

        lap.append(f'\n## {nama_sekolah}  (NPSN {npsn}, {jenjang})\n')
        lap.append(f'Akun: `{npsn}` / `Sekolah#2026`, `admin.{npsn}` / `Admin#2026`, `kios.{npsn}` / `Kios#2026` (wajib ganti sandi saat login pertama)\n')
        lap.append('| Kelas | Siswa | Wali kelas / Guru BK | Akun guru |\n|---|---|---|---|')
        guru_dibuat = {}
        masalah = []
        for k in h['kelas']:
            kid = uid('kelas', npsn, k['nama'])
            # Guru: satu akun per ORANG per sekolah (nama dibandingkan tanpa beda huruf besar/kecil).
            akun_guru = '-'
            guru_id = None
            if k['guru']:
                kunci = re.sub(r'\W', '', k['guru'].split(',')[0].lower())
                if kunci not in guru_dibuat:
                    if k['peran_guru'] == 'guru_bk':
                        uname, peran = f'bk.{npsn}', 'admin'          # BK memakai peran admin (docs/AKUN.md)
                    else:
                        uname, peran = f'wali.{npsn}.{slug(k["nama"]).replace("-", "")}', 'guru'
                    guru_dibuat[kunci] = (uid('user', uname), uname)
                    w(f"""INSERT INTO users (id, name, username, email, password, school_id, no_wa, phone, position, is_active, must_change_password)
VALUES ({q(uid('user', uname))}, {q(k['guru'])}, {q(uname)}, {q(uname + '@sekolah.local')}, {q(HASH['guru'])}, {sid},
        {q(k['wa_guru'])}, {q(k['wa_guru'][:15] if k['wa_guru'] else None)}, {q('Guru BK' if peran == 'admin' else 'Wali Kelas')}, TRUE, TRUE)
ON CONFLICT (username) DO UPDATE SET name = EXCLUDED.name, no_wa = EXCLUDED.no_wa, school_id = EXCLUDED.school_id, deleted_at = NULL;
INSERT INTO model_has_roles (role_id, model_type, model_id)
SELECT r.id, 'App\\Models\\User', u.id FROM roles r, users u
 WHERE r.name = {q(peran)} AND r.guard_name = 'web' AND u.username = {q(uname)}
ON CONFLICT DO NOTHING;""")
                guru_id, uname = guru_dibuat[kunci]
                akun_guru = f'`{uname}`'
            wali = f"(SELECT id FROM users WHERE username = {q(guru_dibuat[kunci][1])})" if (guru_id and k['peran_guru'] == 'wali_kelas') else 'NULL'
            w(f"""INSERT INTO classrooms (id, school_id, academic_year_id, name, grade_level, homeroom_teacher_id, capacity, is_active)
VALUES ({q(kid)}, {sid}, (SELECT id FROM _ta), {q(k['nama'])}, {k['tingkat']}, {wali}, {max(40, len(k['siswa']))}, TRUE)
ON CONFLICT (school_id, academic_year_id, name) DO UPDATE SET homeroom_teacher_id = EXCLUDED.homeroom_teacher_id, grade_level = EXCLUDED.grade_level;""")
            lap.append(f"| {k['nama']} | {len(k['siswa'])} | {k['guru'] or '-'} ({'wali kelas' if k['peran_guru'] == 'wali_kelas' else 'guru BK'}) | {akun_guru} |")

            for s in k['siswa']:
                total['siswa'] += 1
                stid = uid('siswa', npsn, k['nama'], s['baris'])
                nisn = s['nisn'] if len(s['nisn']) == 10 and s['nisn'] not in nisn_dobel else None
                if s['nisn'] in nisn_dobel:
                    masalah.append(f"- {k['nama']} baris {s['baris']}: **{s['nama']}** — NISN `{s['nisn']}` juga dipakai siswa lain; NISN dikosongkan, mohon dibetulkan.")
                elif len(s['nisn']) != 10:
                    masalah.append(f"- {k['nama']} baris {s['baris']}: **{s['nama']}** — NISN tidak 10 digit (`{s['nisn_mentah']}`), dikosongkan.")
                w(f"""INSERT INTO students (id, school_id, current_classroom_id, nisn, full_name, gender, status, metadata)
VALUES ({q(stid)}, {sid}, (SELECT id FROM classrooms WHERE school_id = {sid} AND academic_year_id = (SELECT id FROM _ta) AND name = {q(k['nama'])}),
        {q(nisn)}, {q(s['nama'])}, {q(s['gender'])}, 'aktif', '{{"sumber": "impor-excel"}}'::jsonb)
ON CONFLICT (id) DO UPDATE SET full_name = EXCLUDED.full_name, nisn = EXCLUDED.nisn, gender = EXCLUDED.gender,
    current_classroom_id = EXCLUDED.current_classroom_id, deleted_at = NULL;""")

                wa = s['wa_ortu'] or wa_luar_negeri(s['wa_ortu_mentah'])
                if s['wa_ortu_mentah'] and not wa:
                    masalah.append(f"- {k['nama']} baris {s['baris']}: **{s['nama']}** — nomor WA orang tua tidak valid (`{s['wa_ortu_mentah']}`), tidak disimpan.")
                elif wa.startswith('+'):
                    masalah.append(f"- {k['nama']} baris {s['baris']}: **{s['nama']}** — nomor WA orang tua luar negeri (`{wa}`), disimpan apa adanya.")
                if not s['ortu'] and not wa:
                    masalah.append(f"- {k['nama']} baris {s['baris']}: **{s['nama']}** — nama & WA orang tua kosong, orang tua tidak dibuat.")
                    continue
                if not s['ortu']:
                    masalah.append(f"- {k['nama']} baris {s['baris']}: **{s['nama']}** — nama orang tua kosong, diisi 'Orang tua {s['nama']}'.")
                total['ortu'] += 1
                if wa:
                    total['ortu_wa'] += 1
                w(f"""INSERT INTO student_guardians (id, student_id, school_id, relation, full_name, phone, whatsapp, preferred_channel, is_primary, notify_enabled)
VALUES ({q(uid('ortu', stid))}, {q(stid)}, {sid}, 'wali', {q(s['ortu'] or 'Orang tua ' + s['nama'])}, {q(wa[:20] if wa else None)}, {q(wa[:20] if wa else None)}, 'telegram', TRUE, TRUE)
ON CONFLICT (id) DO UPDATE SET full_name = EXCLUDED.full_name, phone = EXCLUDED.phone, whatsapp = EXCLUDED.whatsapp;""")

        tanpa_wa = sum(1 for k in h['kelas'] for s in k['siswa'] if not (s['wa_ortu'] or wa_luar_negeri(s['wa_ortu_mentah'])))
        kelas_tanpa_wa = [k['nama'] for k in h['kelas'] if all(not s['wa_ortu'] for s in k['siswa'])]
        lap.append(f"\nTotal: **{sum(len(k['siswa']) for k in h['kelas'])} siswa**, {len(h['kelas'])} kelas, {tanpa_wa} siswa tanpa WA orang tua.")
        if kelas_tanpa_wa:
            lap.append(f"\nKelas tanpa satu pun WA orang tua: **{', '.join(kelas_tanpa_wa)}** — mohon dilengkapi.")
        if masalah:
            lap.append('\n### Perlu dibetulkan sekolah\n')
            lap.extend(masalah)

    w('\nCOMMIT;')
    w('-- Sesudahnya: php artisan permission:cache-reset && php artisan optimize:clear')

    lap.insert(1, f"Ringkasan: **{len(data)} sekolah, {total['siswa']} siswa, {total['ortu']} orang tua** "
                  f"({total['ortu_wa']} dengan nomor WA). Sandi awal guru (wali kelas & BK): `Guru#2026`, wajib diganti.\n")

    os.makedirs(keluar, exist_ok=True)
    with open(os.path.join(keluar, '01_impor_sekolah.sql'), 'w', encoding='utf-8', newline='\n') as f:
        f.write('\n'.join(sql) + '\n')
    with open(os.path.join(keluar, '00_bersihkan_bawaan.sql'), 'w', encoding='utf-8', newline='\n') as f:
        f.write(BERSIHKAN)
    with open(os.path.join(keluar, 'laporan_impor.md'), 'w', encoding='utf-8', newline='\n') as f:
        f.write('\n'.join(lap) + '\n')
    print(f"ok: {len(data)} sekolah, {total['siswa']} siswa, {total['ortu']} orang tua -> {keluar}")


BERSIHKAN = r"""-- Hapus sekolah CONTOH dari migrasi 0020 (NPSN 'SMT…', 2.084 sekolah SMA/SMK/SLB
-- SUMUT dengan NPSN tiruan) beserta akun otomatisnya dari migrasi 0023/0029.
-- HANYA untuk database BARU yang akan berisi sekolah sungguhan saja.
-- Sekolah yang sudah punya siswa TIDAK dihapus, sebagai pengaman.
\set ON_ERROR_STOP on
BEGIN;
CREATE TEMP TABLE _contoh AS
SELECT s.id FROM schools s
 WHERE s.npsn LIKE 'SMT%'
   AND NOT EXISTS (SELECT 1 FROM students st WHERE st.school_id = s.id);

DELETE FROM model_has_roles m
 USING users u
 WHERE m.model_type = 'App\Models\User' AND m.model_id = u.id
   AND u.school_id IN (SELECT id FROM _contoh);
DELETE FROM users WHERE school_id IN (SELECT id FROM _contoh);
DELETE FROM schools WHERE id IN (SELECT id FROM _contoh);

-- Akun tingkat provinsi bawaan (capdis01..14 Cabang Dinas SUMUT, disdik) tidak
-- relevan untuk database sekolah ini dan sandi awalnya tertulis di repo.
-- DINONAKTIFKAN, bukan dihapus: bisa dihidupkan lagi dari menu Pengguna.
UPDATE users u SET is_active = FALSE, updated_at = NOW()
 WHERE u.school_id IS NULL
   AND EXISTS (SELECT 1 FROM model_has_roles m JOIN roles r ON r.id = m.role_id
                WHERE m.model_id = u.id AND r.name IN ('capdis', 'admin_dinas'));
COMMIT;
"""

if __name__ == '__main__':
    main()
