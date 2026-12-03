"""Ubah Excel "DATA BASE SISWA" sekolah menjadi SATU file CSV siap impor.

    python buat_csv.py <keluaran.csv> <file.xlsx>=<NPSN>:<JENJANG> [...]

CSV ini yang diimpor ke database dengan:
    php artisan sekolah:impor <keluaran.csv>

Satu baris = satu siswa. Pemisah ';' (dibuka rapi oleh Excel berbahasa
Indonesia), UTF-8 dengan BOM. Sekolah boleh membetulkan isinya di Excel lalu
mengimpor ulang — impor aman diulang.

NISN yang dipakai dua siswa BERBEDA dikosongkan pada keduanya dan diberi
catatan, karena NISN unik nasional dan hanya sekolah yang tahu mana yang benar.

KELUARANNYA BERISI DATA PRIBADI ANAK. Jangan di-commit, jangan dibagikan.
"""
import collections
import csv
import os
import re
import sys

sys.path.insert(0, os.path.dirname(__file__))
from baca_excel import baca  # noqa: E402

KOLOM = ['npsn', 'nama_sekolah', 'jenjang', 'kelas', 'tingkat', 'nama_siswa', 'nisn',
         'jenis_kelamin', 'nama_orang_tua', 'wa_orang_tua', 'nama_guru', 'wa_guru',
         'peran_guru', 'catatan']


def wa_luar_negeri(mentah):
    d = re.sub(r'\D', '', mentah or '')
    return '+' + d if d.startswith('60') and 10 <= len(d) <= 13 else ''


def main():
    keluar = sys.argv[1]
    data = []
    for a in sys.argv[2:]:
        f, sisa = a.rsplit('=', 1)
        npsn, jenjang = sisa.split(':')
        data.append((baca(f), npsn, jenjang.upper()))

    hitung = collections.Counter(s['nisn'] for h, _, _ in data for k in h['kelas']
                                 for s in k['siswa'] if len(s['nisn']) == 10)
    dobel = {n for n, c in hitung.items() if c > 1}

    baris, catatan_total = [], 0
    for h, npsn, jenjang in data:
        for k in h['kelas']:
            for s in k['siswa']:
                cat = []
                nisn = s['nisn']
                if nisn in dobel:
                    cat.append(f'NISN {nisn} dipakai siswa lain, dikosongkan')
                    nisn = ''
                elif len(nisn) != 10:
                    cat.append(f'NISN tidak 10 digit ({s["nisn_mentah"]}), dikosongkan')
                    nisn = ''
                wa = s['wa_ortu'] or wa_luar_negeri(s['wa_ortu_mentah'])
                if s['wa_ortu_mentah'] and not wa:
                    cat.append(f'WA orang tua tidak valid ({s["wa_ortu_mentah"]})')
                elif wa.startswith('+'):
                    cat.append('WA orang tua luar negeri')
                elif not wa:
                    cat.append('WA orang tua kosong')
                if not s['ortu']:
                    cat.append('nama orang tua kosong')
                catatan_total += bool(cat)
                baris.append({
                    'npsn': npsn, 'nama_sekolah': h['sekolah'], 'jenjang': jenjang,
                    'kelas': k['nama'], 'tingkat': k['tingkat'], 'nama_siswa': s['nama'],
                    'nisn': nisn, 'jenis_kelamin': s['gender'] or '',
                    'nama_orang_tua': s['ortu'], 'wa_orang_tua': wa,
                    'nama_guru': k['guru'], 'wa_guru': k['wa_guru'], 'peran_guru': k['peran_guru'],
                    'catatan': '; '.join(cat),
                })

    os.makedirs(os.path.dirname(os.path.abspath(keluar)), exist_ok=True)
    with open(keluar, 'w', encoding='utf-8-sig', newline='') as f:
        w = csv.DictWriter(f, fieldnames=KOLOM, delimiter=';')
        w.writeheader()
        w.writerows(baris)
    print(f'ok: {len(data)} sekolah, {len(baris)} siswa, {catatan_total} baris bercatatan -> {keluar}')


if __name__ == '__main__':
    main()
