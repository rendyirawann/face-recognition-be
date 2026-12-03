"""Baca file Excel "DATA BASE SISWA" sekolah menjadi data bersih.

Format yang dikenali (satu sheet = satu kelas):
    baris 1   DAFTAR NAMA SISWA
    baris 2   nama sekolah
    baris 4   NO | NAMA SISWA | NISN | JENIS KELAMIN | KELAS | NAMA ORANG TUA |
              WA ORANG TUA | NAMA WALI KELAS / NAMA GURU BK | WA ...
    baris 5+  data siswa

Berkas ini TIDAK berisi data siswa apa pun; data hanya dibaca dari Excel
yang diberikan saat dijalankan.
"""
import re
import openpyxl

ROMAWI = {'I': 1, 'II': 2, 'III': 3, 'IV': 4, 'V': 5, 'VI': 6, 'VII': 7, 'VIII': 8, 'IX': 9,
          'X': 10, 'XI': 11, 'XII': 12}


def _teks(v):
    if v is None:
        return ''
    s = str(v).strip()
    if s.endswith('.0') and s[:-2].isdigit():      # angka yang dibaca sebagai float
        s = s[:-2]
    return re.sub(r'\s+', ' ', s)


def nisn_bersih(v):
    """Hanya angka. NISN sah = 10 digit; nol di depan dipertahankan."""
    d = re.sub(r'\D', '', _teks(v))
    if len(d) == 9:            # Excel memakan nol di depan
        d = '0' + d
    return d


def wa_bersih(v):
    """Nomor HP Indonesia dalam bentuk 08xxxxxxxxx; '' bila tidak masuk akal."""
    d = re.sub(r'\D', '', _teks(v))
    if not d:
        return ''
    if d.startswith('62'):
        d = '0' + d[2:]
    elif d.startswith('8'):
        d = '0' + d
    return d if (d.startswith('08') and 10 <= len(d) <= 13) else ''


def gender(v):
    s = _teks(v).upper().replace(' ', '').replace('-', '')
    if s in ('L', 'LAKILAKI', 'LK'):
        return 'L'
    if s in ('P', 'PEREMPUAN', 'PR', 'WANITA'):
        return 'P'
    return None


def tingkat_dan_nama(sheet, kolom_kelas):
    """'KELAS VII A' / 'VII-1' / '1A' (kolom: 'IA') -> (7, 'VII A') dsb."""
    s = re.sub(r'^KELAS\s+', '', sheet.strip().upper())
    m = re.match(r'^(\d{1,2})\s*([A-Z])$', s)                     # SD: 1A, 2B
    if m:
        return int(m.group(1)), f'{m.group(1)}{m.group(2)}'
    m = re.match(r'^(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\s*[- ]?\s*([A-Z0-9]+)$', s)
    if m:
        return ROMAWI[m.group(1)], f'{m.group(1)}{"-" if m.group(2).isdigit() else " "}{m.group(2)}'
    k = _teks(kolom_kelas).upper()
    raise ValueError(f'nama kelas tidak dikenali: sheet "{sheet}", kolom "{k}"')


def baca(path):
    wb = openpyxl.load_workbook(path, read_only=True, data_only=True)
    hasil = {'file': path, 'sekolah': None, 'kelas': [], 'peringatan': []}
    for ws in wb.worksheets:
        baris = list(ws.iter_rows(values_only=True))
        if len(baris) < 5:
            continue
        nama_sekolah = _teks(baris[1][0]) if baris[1] else ''
        hasil['sekolah'] = hasil['sekolah'] or nama_sekolah
        kepala = [_teks(c).upper() for c in baris[3]]
        if not kepala or 'NAMA SISWA' not in kepala:
            hasil['peringatan'].append(f'sheet "{ws.title}": baris judul kolom tidak ditemukan, dilewati')
            continue
        ix = {n: kepala.index(n) for n in kepala if n}
        def kol(*nama):
            for n in nama:
                if n in ix:
                    return ix[n]
            return None
        k_nama, k_nisn, k_jk = kol('NAMA SISWA'), kol('NISN'), kol('JENIS KELAMIN')
        k_kelas, k_ortu, k_waortu = kol('KELAS'), kol('NAMA ORANG TUA'), kol('WA ORANG TUA')
        k_guru = kol('NAMA WALI KELAS', 'NAMA GURU BK')
        k_waguru = kol('WA WALI KELAS', 'WA GURU BK')
        peran_guru = 'wali_kelas' if 'NAMA WALI KELAS' in ix else 'guru_bk'

        siswa, guru, wa_guru, kolom_kelas = [], '', '', ''
        for no, r in enumerate(baris[4:], start=5):
            r = list(r) + [None] * 30
            nama = _teks(r[k_nama])
            if not nama:
                continue
            kolom_kelas = kolom_kelas or _teks(r[k_kelas])
            if k_guru is not None and _teks(r[k_guru]) and not guru:
                guru, wa_guru = _teks(r[k_guru]), wa_bersih(r[k_waguru])
            s = {
                'baris': no,
                'nama': nama,
                'nisn': nisn_bersih(r[k_nisn]),
                'nisn_mentah': _teks(r[k_nisn]),
                'gender': gender(r[k_jk]),
                'ortu': _teks(r[k_ortu]),
                'wa_ortu': wa_bersih(r[k_waortu]) if k_waortu is not None else '',
                'wa_ortu_mentah': _teks(r[k_waortu]) if k_waortu is not None else '',
            }
            siswa.append(s)
        if not siswa:
            continue
        tingkat, nama_kelas = tingkat_dan_nama(ws.title, kolom_kelas)
        hasil['kelas'].append({
            'sheet': ws.title, 'nama': nama_kelas, 'tingkat': tingkat,
            'guru': guru, 'wa_guru': wa_guru, 'peran_guru': peran_guru, 'siswa': siswa,
        })
    return hasil
