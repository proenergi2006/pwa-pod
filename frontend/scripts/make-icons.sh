#!/usr/bin/env bash
# Membuat semua ikon PWA & logo login dari gambar sumber di folder proyek (../icon-pwa.png, ../logo-proenergi.png).
# Jalankan ulang bila logo diganti:  npm run icons   (butuh ImageMagick: brew install imagemagick)
set -euo pipefail
cd "$(dirname "$0")/.."
SRC_ICON="../icon-pwa.png"; SRC_LOGO="../logo-proenergi.png"
OUT="public/icons"; mkdir -p "$OUT"
for f in "$SRC_ICON" "$SRC_LOGO"; do [ -f "$f" ] || { echo "Tidak ketemu: $f"; exit 1; }; done

# $1=ukuran kanvas, $2=ukuran konten (px), $3=berkas keluar. Latar putih OPAK (iOS mengisi transparan dengan hitam;
# Android menampilkan latar transparan secara tidak konsisten).
icon() {
  magick "$SRC_ICON" -trim +repage -resize "${2}x${2}" -background white -gravity center -extent "${1}x${1}" -alpha remove -alpha off -strip "$3"
}
icon 192 162 "$OUT/icon-192.png"            # purpose: any  (konten ~84%)
icon 512 432 "$OUT/icon-512.png"            # purpose: any
icon 192 122 "$OUT/maskable-192.png"        # purpose: maskable (konten ~64%: aman dari potongan lingkaran/squircle)
icon 512 328 "$OUT/maskable-512.png"
icon 180 150 "$OUT/apple-touch-icon.png"    # iOS Add to Home Screen
icon 48  42  "$OUT/favicon-48.png"
icon 32  28  "$OUT/favicon-32.png"

# Logo login. Dipakai di dalam kartu PUTIH -> warna asli (teks navy), dipangkas, lebar 480px.
magick "$SRC_LOGO" -trim +repage -resize 480x -strip public/logo-proenergi.png
# Varian terang (bagian navy -> putih) untuk latar gelap; saat ini tidak dipakai di UI, hanya disiapkan.
magick "$SRC_LOGO" -trim +repage -resize 480x \
  \( +clone -alpha off -fx "(b-r>0.2 && b-g>0.08)?1:0" \) -channel RGB -compose screen -composite +channel \
  -strip public/logo-proenergi-light.png
echo "Selesai:"; ls -la "$OUT" public/logo-proenergi*.png | awk '{print $5"\t"$9}'
