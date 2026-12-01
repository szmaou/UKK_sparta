# Dokumentasi SPARTA

Indeks dokumen proyek. Semua path di bawah relatif terhadap folder `docs/`.

## laporan/

Dokumen Word untuk pengumpulan UKK.

| Berkas | Keterangan |
|---|---|
| [`laporan/Laporan-UKK-SPARTA.docx`](laporan/Laporan-UKK-SPARTA.docx) | Laporan utama UKK SPARTA |
| [`laporan/Lampiran-Dokumentasi.docx`](laporan/Lampiran-Dokumentasi.docx) | Lampiran screenshot: login, dashboard Admin, form peminjaman |
| [`laporan/FormatLaporan_UKK_PPLG_2026-2027.docx`](laporan/FormatLaporan_UKK_PPLG_2026-2027.docx) | Template format laporan UKK |
| [`laporan/POTONGAN-KODE-SUMBER.md`](laporan/POTONGAN-KODE-SUMBER.md) | Kutipan kode autentikasi, transaksi, dan kalkulasi denda |

## produk/

Kebutuhan, desain, dan gambaran produk.

| Berkas | Keterangan |
|---|---|
| [`produk/PRD-SPARTA.md`](produk/PRD-SPARTA.md) | Kebutuhan fungsional, aktor, aturan bisnis, dan rencana uji |
| [`produk/DESIGN.md`](produk/DESIGN.md) | Aturan dan sistem desain antarmuka |
| [`produk/DESIGN-HANDOFF.md`](produk/DESIGN-HANDOFF.md) | Catatan serah-terima desain per modul |
| [`produk/DESKRIPSI-PROGRAM.md`](produk/DESKRIPSI-PROGRAM.md) | Ringkasan deskripsi program |

## teknis/

Dokumentasi implementasi untuk pengembang.

| Berkas | Keterangan |
|---|---|
| [`teknis/MODULES.md`](teknis/MODULES.md) | Indeks dokumentasi modul |
| [`teknis/modules/`](teknis/modules/) | Dokumentasi rinci per modul (01–12) |
| [`teknis/DOKUMENTASI-DEBUGGING.md`](teknis/DOKUMENTASI-DEBUGGING.md) | Catatan debugging dan risiko teknis |

## pengujian/

Bukti dan evaluasi pengujian.

| Berkas | Keterangan |
|---|---|
| [`pengujian/HASIL-UJI-COBA.md`](pengujian/HASIL-UJI-COBA.md) | Skenario dan hasil uji fungsional |
| [`pengujian/HASIL-UJI-BROWSER.md`](pengujian/HASIL-UJI-BROWSER.md) | Hasil uji browser dan responsivitas |
| [`pengujian/LAPORAN-EVALUASI.md`](pengujian/LAPORAN-EVALUASI.md) | Evaluasi hasil sistem dan batasan |

## aset/

Gambar dan diagram pendukung.

| Berkas | Keterangan |
|---|---|
| [`aset/erd.drawio.png`](aset/erd.drawio.png) | Entity Relationship Diagram (draw.io) |
| [`aset/erd.phpmyadmin.png`](aset/erd.phpmyadmin.png) | Entity Relationship Diagram (ekspor phpMyAdmin) |
| [`aset/flowchart/`](aset/flowchart/) | Flowchart login, peminjaman, pengembalian |
| [`aset/screenshot/`](aset/screenshot/) | Screenshot antarmuka untuk lampiran |
| [`aset/github-ci.png`](aset/github-ci.png) | Bukti CI GitHub Actions lulus |
| [`aset/unit-test.png`](aset/unit-test.png) | Bukti hasil unit test seluruh suite |

## arsip/

Dokumen sumber, berkas tugas, dan materi pendukung yang tidak dipakai langsung saat runtime.

| Berkas | Keterangan |
|---|---|
| `arsip/Analisis kebutuhan.docx` | Dokumen analisis kebutuhan awal |
| `arsip/Dokumentasi.docx` | Dokumentasi Word pendamping |
| `arsip/P1-*.pdf` | Berkas instrumen/tugas UKK |

## Konvensi

- Dokumen yang dirujuk kode atau laporan berada di `produk/`, `teknis/`, atau `pengujian/`.
- Berkas Word untuk pengumpulan berada di `laporan/`.
- Gambar dan diagram berada di `aset/`; jangan menaruh screenshot di root `docs/`.
- Berkas baru yang belum jelas statusnya taruh di `arsip/`, bukan di root `docs/`.
