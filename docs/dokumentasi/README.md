# Dokumentasi Visual FastCargo

Galeri tangkapan layar antarmuka **FastCargo** (Bahasa Indonesia / `ID`) yang merekam satu siklus pengiriman lintas negara end-to-end **Jakarta, Indonesia (`IDJKT`) → Singapura (`SGSIN`)** menggunakan nomor resi **`RPN-20261207-MFWI`** (*Biji Kopi Arabika Gayo Ekspor*, 45 kg / 3 karton, 3 segmen multi-moda, status akhir **`TERKIRIM`**) lintas empat peran aktif: **Pelanggan**, **Operator Negara Indonesia (`on_id`)**, **Operator Negara Singapura (`on_sg`)**, dan **Administrator**.

> Seluruh tangkapan layar diambil pada resolusi desktop `1440×900` dan mobile `375×812` (@2x DPR).

---

## 1. Portal Publik (`public/`)

| No | Halaman | Pratinjau |
| :---: | :--- | :--- |
| 1 | **Landing Page 3D Globe & Pelacak Instan** | ![Landing Page 3D Globe](public/01-landing-globe.png) |
| 2 | **Estimasi Tarif Lintas Negara (Jakarta → Singapura, 45 kg)** | ![Estimasi Tarif](public/02-estimasi-tarif.png) |
| 3 | **Pelacakan Resi Publik (`RPN-20261207-MFWI`, Privasi Alamat Terlindungi)** | ![Pelacakan Resi Publik](public/03-pelacakan-publik.png) |

---

## 2. Portal Pelanggan (`customer/`)

| No | Halaman | Pratinjau |
| :---: | :--- | :--- |
| 4 | **Masuk Portal Pelanggan** | ![Login Pelanggan](customer/01-login-pelanggan.png) |
| 5 | **Dasbor Eksekutif Pelanggan & Peta Koridor** | ![Dasbor Pelanggan](customer/02-dasbor-pelanggan.png) |
| 6 | **Wizard Pemesanan — Langkah 1: Pencarian Alamat & Pratinjau Rute ID → SG** | ![Wizard Rute ID-SG](customer/03-wizard-rute-id-sg.png) |
| 7 | **Wizard Pemesanan — Langkah 3: Tinjauan Pembayaran & Konfirmasi** | ![Wizard Tinjauan](customer/04-wizard-kargo-dan-tinjauan.png) |
| 8 | **Faktur & Gateway QRIS Langsung (`INV-20261207-UPLN`, Escrow 3-Tahap)** | ![Faktur QRIS](customer/05-faktur-pembayaran-qris.png) |
| 9 | **Detail Pemesanan Lunas — Siap Dijemput & Dokumen Bea Cukai** | ![Detail Pemesanan](customer/06-detail-pemesanan-siap-jemput.png) |
| 10 | **Pelacakan Langsung Terautentikasi — 3 Segmen Selesai & ePOD** | ![Pelacakan Live Pelanggan](customer/07-pelacakan-live-dan-epod.png) |

---

## 3. Portal Operator 1 — Negara Asal Indonesia (`operator-id/`)

| No | Halaman | Pratinjau |
| :---: | :--- | :--- |
| 11 | **Gerbang Masuk Terminal Operator (WireGuard / VPN)** | ![Login Operator](operator-id/01-login-operator.png) |
| 12 | **Dasbor Komando Operasi Indonesia (`on_id`, 37 Hub Aktif)** | ![Dasbor Operator ID](operator-id/02-dasbor-operator-id.png) |
| 13 | **Inspeksi Penjemputan & Eksekusi Leg #1 (`RPN-20261207-MFWI`)** | ![Inspeksi Penjemputan ID](operator-id/03-inspeksi-penjemputan-id.png) |
| 14 | **Manifes Kargo Laut (`IDJKT → SGSIN`), Prakiraan Cuaca & Segel ISO** | ![Manifes Operator ID](operator-id/04-manifes-segel-keberangkatan-id.png) |
| 15 | **Telemetri Armada Langsung (Kapal Berlayar `IDJKT → SGSIN`)** | ![Telemetri Armada ID](operator-id/05-telemetri-armada-id.png) |

---

## 4. Portal Operator 2 — Negara Tujuan Singapura (`operator-sg/`)

| No | Halaman | Pratinjau |
| :---: | :--- | :--- |
| 16 | **Dasbor Komando Operasi Singapura (`on_sg`, 3 Hub Aktif — Kiriman Masuk)** | ![Dasbor Operator SG](operator-sg/01-dasbor-operator-sg.png) |
| 17 | **Serah Terima, Bea Cukai & Pengantaran Akhir Leg #3 di Singapura** | ![Serah Terima SG](operator-sg/02-serah-terima-dan-bea-cukai-sg.png) |
| 18 | **Terminal Bukti Pengantaran Elektronik (ePOD — Tanda Tangan & Pin GPS)** | ![Terminal ePOD SG](operator-sg/03-terminal-epod-sg.png) |
| 19 | **Pendapatan & Pencairan Escrow Operator Singapura** | ![Pendapatan Operator SG](operator-sg/04-pendapatan-operator-sg.png) |

---

## 5. Portal Administrasi (`admin/`)

| No | Halaman | Pratinjau |
| :---: | :--- | :--- |
| 20 | **Kokpit Autentikasi Administrasi (Subnet Privat)** | ![Login Admin](admin/01-login-admin.png) |
| 21 | **Kokpit Tata Kelola Admin & Peta Spasial Jaringan** | ![Kokpit Admin](admin/02-kokpit-tata-kelola-admin.png) |
| 22 | **Detail Pengiriman Lintas Negara (`RPN-20261207-MFWI`, Escrow Lunas & ePOD)** | ![Detail Pengiriman Admin](admin/03-detail-pengiriman-admin.png) |
| 23 | **Matriks Koridor & Tarif Aktif** | ![Koridor & Tarif](admin/04-koridor-tarif-dan-bea-cukai.png) |
| 24 | **Buku Besar Escrow 3-Tahap & Pembagian Pool Operator (ID + SG)** | ![Escrow & Keuangan](admin/05-keuangan-escrow-dan-faktur.png) |
| 25 | **Jejak Audit Imutabel (Append-Only — Log Pelanggan, Operator ID & SG)** | ![Jejak Audit Imutabel](admin/06-jejak-audit-imutable.png) |
| 26 | **Pengaturan Sistem, Mesin AI & Kesehatan Integrasi** | ![Pengaturan Sistem Admin](admin/07-pengaturan-sistem-dan-kesehatan.png) |

---

## 6. Tampilan Responsif Mobile (`mobile/`, `375×812`)

| Public Landing | Dasbor Pelanggan | Wizard Pelanggan |
| :---: | :---: | :---: |
| ![Landing Mobile](mobile/01-landing-mobile.png) | ![Dasbor Pelanggan Mobile](mobile/02-dasbor-pelanggan-mobile.png) | ![Wizard Pelanggan Mobile](mobile/03-wizard-pelanggan-mobile.png) |

| Dasbor Operator ID | Kartu Tabel Pemesanan Operator | Direktori Pengguna Admin |
| :---: | :---: | :---: |
| ![Dasbor Operator Mobile](mobile/04-dasbor-operator-mobile.png) | ![Tabel Pemesanan Operator Mobile](mobile/05-daftar-pemesanan-operator-mobile.png) | ![Direktori Pengguna Admin Mobile](mobile/06-direktori-pengguna-admin-mobile.png) |

