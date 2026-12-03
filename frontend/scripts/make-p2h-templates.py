#!/usr/bin/env python3
"""Ekstrak template P2H (Excel) -> src/data/p2hTemplates.json. Jalankan: python3 scripts/make-p2h-templates.py "../4. P2H_2021_- (1).xlsx"
Butuh openpyxl. Kode butir dibuat berurutan (bukan memakai nomor di Excel yang ada salah ketik, mis. '8.1' ganda, '10.1' utk 10.10)."""
import json, re, sys, warnings
import openpyxl
warnings.filterwarnings('ignore')

SRC = sys.argv[1] if len(sys.argv) > 1 else '../4. P2H_2021_- (1).xlsx'
OUT = 'src/data/p2hTemplates.json'
IDS = {'fl': 0, 'dutro': 1, 'ud': 2}
s = lambda v: re.sub(r'\s+', ' ', str(v)).strip() if v not in (None, '') else ''
def isnum(v):
    try: int(float(str(v))); return True
    except Exception: return False

def parse(ws, tid):
    v = lambda c, r: s(ws[f'{c}{r}'].value)
    title = v('AG', 3)
    body, cur, grp = [], None, None
    r = 10
    while r <= ws.max_row:
        if v('C', r).startswith('Keterangan'): break
        if isnum(ws[f'C{r}'].value) and v('D', r):
            cur = {'title': v('D', r), 'items': []}; body.append(cur); grp = None
        elif cur and v('D', r) and v('E', r):
            aksi = v('O', r)
            if aksi:
                cur['items'].append({'label': v('E', r), 'aksi': aksi}); grp = None
            else:
                grp = {'label': v('E', r), 'aksi': 'Di Tes', 'sub': []}; cur['items'].append(grp)
        elif grp is not None and v('E', r) and v('F', r) and v('O', r):
            grp['sub'].append({'label': v('F', r), 'aksi': v('O', r)})
        r += 1
    for i, sec in enumerate(body, 1):
        sec['no'] = i
        for j, it in enumerate(sec['items'], 1):
            it['code'] = f'b{i}.{j}'
            for k, sub in enumerate(it.get('sub', [])): sub['code'] = f'b{i}.{j}{chr(97 + k)}'
    # blok kanan: kelengkapan
    kel, cur, r = [], None, 10
    while r <= ws.max_row and v('U', r) != 'IDENTIFIKASI':
        if isnum(ws[f'U{r}'].value) and v('V', r):
            cur = {'title': v('V', r), 'items': []}; kel.append(cur)
        elif cur and v('W', r):
            std = v('AE', r)
            cur['items'].append({'label': v('W', r), 'std': std, 'opsional': 'opsional' in std.lower()})
        r += 1
    for i, sec in enumerate(kel, 1):
        sec['no'] = len(body) + i
        for j, it in enumerate(sec['items'], 1): it['code'] = f'k{i}.{j}'
    ident = []
    for r in range(r, ws.max_row + 1):
        if v('V', r) == 'Waktu': break
        t = v('V', r) or v('W', r)
        if t and t not in ('Catatan',): ident.append(t)
    ident = [t for t in ident if t.lower().startswith(('pastikan', 'saat', 'sebelum'))]
    return {'id': tid, 'label': title, 'body': body, 'kelengkapan': kel, 'identifikasi': ident}

wb = openpyxl.load_workbook(SRC)
sheets = list(wb)
out = [parse(sheets[i], tid) for tid, i in IDS.items()]
json.dump(out, open(OUT, 'w'), ensure_ascii=False, indent=1)
for t in out:
    n = sum(len(i.get('sub', [])) or 1 for sec in t['body'] for i in sec['items'])
    k = sum(len(sec['items']) for sec in t['kelengkapan'])
    print(f"{t['id']:6} {t['label']:40} bagian={len(t['body'])} butir periksa={n} kelengkapan={k} identifikasi={len(t['identifikasi'])}")
