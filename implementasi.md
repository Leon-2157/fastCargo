# Panduan implementasi FastCargo per tahap

**Versi keputusan 30 November 2026 · Sasaran pertama: demo UAS terisolasi.** Dokumen ini adalah spesifikasi untuk dikerjakan dalam beberapa chat. Pada saat ditulis, semua tahap di tabel masih menunggu verifikasi pada checkout yang akan dikerjakan. Sebagian kemampuan sudah ada. Buktikan perilakunya sebelum menambah kode. Sumber keputusan privat ada di `docs/.planning/30-11-2026/DISCUSSION.md`. Panduan ini dapat digunakan tanpa file privat tersebut.

## Cara memakai panduan di chat baru

1. Buka workspace FastCargo yang berisi file ini. Mulai dari tahap pertama yang belum lulus pada tabel. Untuk menjaga pemakaian kuota, kerjakan satu checkpoint per chat. Jika sesi terputus, baca serah terima terakhir dan lanjutkan checkpoint yang sama.
2. Baca bagian **Aturan seluruh tahap**, baris tahap, spesifikasi nomor tersebut, dan catatan serah terima paling akhir. Periksa kondisi aktual repo dan perubahan lokal pengguna. Nama file yang disebut di bawah adalah titik awal pencarian. Ikuti pemanggil aktual jika letaknya berubah.
3. Kerjakan lingkup yang ditunjuk sampai bukti lulus tersedia. Jika fitur sudah memenuhi syarat, simpan bukti dan hindari menulis implementasi kedua. Jika prasyarat gagal, diagnosis dan perbaiki dalam lingkup tahap. Jika akar masalah milik tahap lain, catat reproduksi dan ketergantungannya sebelum melanjutkan.
4. Pada akhir setiap checkpoint, isi tabel kemajuan dan tambahkan serah terima singkat di akhir file ini. Gunakan status **Belum mulai / Berjalan / Lulus lokal / Terblokir / Terverifikasi di VPS**. Sebut checkpoint terakhir yang benar-benar selesai. Hasil lokal dan hasil VPS boleh dicatat terpisah.
5. Prompt siap pakai ada di akhir file. Pilihan model dan urutan tahap merupakan saran pelaksanaan. Aturan produk dan angka yang disepakati berlaku pada semua tahap.

| Tahap | Hasil yang bisa diperiksa | Ketergantungan | Model yang disarankan | Status |
|---|---|---|---|---|
| T00 | Baseline checkout dan lingkungan tes terisolasi | — | GPT-6.2-Sol · medium | Lulus lokal |
| T01 | Jadwal berangkat yang tersimpan dan kontrak baca shipment | T00 | GPT-6.2-Sol · medium | Lulus lokal |
| T02 | Timeline historis, sumber lokasi dan privasi aktor | T01 | GPT-6.2-Sol · medium | Lulus lokal |
| T03 | Pengemasan dan konfirmasi pickup di portal | T02 | GPT-6.2-Sol · medium | Lulus lokal |
| T04 | Aksi REST readiness dan pickup beserta Postman | T03 | GPT-6.2-Sol · medium | Lulus lokal |
| T05 | ETA, antrean operator dan angka delay | T01–T04 | GPT-6.2-Sol · medium | Lulus lokal |
| T06 | Otoritas kedatangan di server | T02–T03 | GPT-6.2-Sol · medium | Lulus lokal |
| T07 | Durasi animasi tiga moda dan pemulihan setelah refresh | T06 | GPT-6.2-Sol · medium | Lulus lokal |
| T08 | GPS, hub terakhir dan cockpit admin | T02, T06–T07 | GPT-6.2-Sol · medium | Lulus lokal |
| T09 | Prakiraan pada manifest dan hub keberangkatan | T05, T08 | GPT-6.2-Sol · medium | Lulus lokal |
| T10 | Persetujuan refund dan pencairan oleh Finance | T00, T02 | GPT-6.2-Sol · medium | Lulus lokal |
| T11 | Inventaris konfigurasi dan transisi secret VPS | T00; selaraskan hasil T05–T10 | GPT-6.2-Sol · medium | Lulus lokal |
| T12 | Regresi empat integrasi pilot, satu layanan per checkpoint | T03, T05, T10–T11 | GPT-6.2-Sol · medium | Lulus lokal (A–D) |
| T13 | Kandidat rilis, latihan pemulihan dan paket bukti UAS | Semua tahap yang masuk kandidat | GPT-6.2-Sol · medium | Terblokir (regresi runtime dan serah terima lulus lokal) |

### Pilihan model saat kuota terbatas

| Situasi | Model yang disarankan | Lingkup chat |
|---|---|---|
| Implementasi biasa dengan aturan dan tes yang jelas | **GPT-6.2-Sol · Medium** | Satu checkpoint. Contoh pertama adalah penyimpanan jadwal di T01. |
| Ada kegagalan yang bisa direproduksi dan diagnosis awal belum menemukan sebabnya | **GPT-6.2-Sol · High** | Fokus pada satu error. Sertakan nama tes, ringkasan kegagalan dan file yang sudah diperiksa. |
| Perlu meninjau keputusan desain yang berisiko, misalnya pickup bersamaan, pencairan refund atau akses lintas akun | **GPT-6.2-Astra · Medium** | Minta review atas satu diff dan satu pertanyaan. Sertakan hasil tes yang sudah ada. |
| Review sebelumnya masih menyisakan risiko konkret yang menghambat tahap | **GPT-6.2-Astra · High** | Gunakan jika sisa kuota memungkinkan. Batasi pada kasus gagal atau pertanyaan yang belum terjawab. |

Cek sisa penggunaan sebelum menaikkan model atau reasoning. Perkiraan pemakaian bergantung pada model, konteks dan pekerjaan dalam chat. Saat kuota menipis, simpan serah terima yang menyebut hasil tes terakhir dan satu tindakan berikutnya. Lanjutkan dari bukti yang masih relevan. Jalankan ulang tes yang terdampak oleh perubahan baru dan regresi kandidat sesuai T13.

## Aturan seluruh tahap

- **Lingkungan.** Gunakan DB dan storage pengujian. `phpunit.xml` menunjuk MySQL `FastCargo_test`; `tests/TestCase.php` memeriksa target efektif. Periksa juga koneksi cache, mail, queue, dan URL service sebelum tes dengan efek samping. Pada checkout lama ePOD sempat gagal karena izin tulis. Buktikan tulis/baca sebagai pengguna PHP pada storage uji. Hindari reset DB yang dipakai tim.
- **Perubahan kecil.** Jaga perubahan lokal pengguna. Sebelum mengedit, catat branch, HEAD, file kotor yang bersinggungan dan hasil tes awal. Hindari reset, stash otomatis, commit massal, push, deploy, perubahan VPS, pembayaran atau pesan keluar dari prompt implementasi lokal ini. Gunakan fixture dan penerima uji terisolasi. Pemilik proyek mengurus bukti rilis langsung.
- **Arsitektur dan akses.** Gunakan service domain yang sama untuk portal, API, bulk action dan job yang menyentuh transisi yang sama. Pertahankan Sanctum, hak akses, kepemilikan shipment, cakupan negara/hub/operator, validasi dan audit yang berlaku. Operator menangani kegiatan lapangan dan koreksi ETA beralasan. Admin memutuskan tiket. Finance mencatat pencairan. Untuk reroute, pertahankan jalur operator sesuai cakupan dan jalur admin dalam konteks insiden; perubahan rute dan keputusan tiket merupakan dua aksi tersendiri.
- **Data dan pemulihan.** Dahulukan migrasi tambahan yang kompatibel dengan DB lama. Uji pada DB kosong serta salinan terisolasi berisi data lama. Simpan timestamp dalam konvensi repo, kirim ISO 8601 dengan zona di API, lokalkan di UI. Transisi penting perlu transaksi dan pengaman pengulangan di server, termasuk dua request bersamaan. Jalankan side effect sesudah transaksi berhasil menggunakan infrastruktur repo. Pertahankan payload/job lama yang masih dapat dijalankan setelah rilis.
- **Kontrak.** Untuk perubahan API, perbarui implementasi, `uas/API.md`, `postman/FastCargo.postman_collection.json` dan tes pada tahap yang sama. Pertahankan field lama dan maknanya atau jelaskan migrasi kompatibel. Ikuti konvensi 401 tanpa autentikasi, 403 aksi terlarang, 404 untuk objek di luar cakupan yang disembunyikan, 422 untuk input/transisi invalid. Uji jalur portal dan API dari entry point nyata.
- **Hasil gagal.** Simpan nama tes, perintah, error ringkas yang sudah disensor, dan kondisi reproduksi. Perbaiki kegagalan baru atau pertahankan checkpoint pada status terblokir. Untuk pekerjaan parsial gunakan kolom checkpoint berikutnya. Jangan melonggarkan assertion, izin atau aturan bisnis untuk meloloskan tes. Jika perlu membatalkan perubahan, batalkan hanya patch milik tahap di lingkungan uji. Untuk data persisten atau rollback destruktif, siapkan opsi pemulihan dan minta persetujuan pemilik.
- **Bukti.** Bedakan hasil fixture, uji HTTP lokal, perilaku browser, dan penerimaan eksternal. Hasil lama 248 tes Laravel serta 29 request Newman berasal dari pemeriksaan terdahulu dengan cakupan berbeda. Ukur ulang pada kandidat sekarang. Run lokal yang memakai storage sementara belum membuktikan izin ePOD di VPS.

## T00 · Ambil baseline yang bisa diulang

**Mulai dari** `phpunit.xml`, `tests/TestCase.php`, `compose.yaml`, `uas/VERIFICATION.md`, `.github/workflows/ci.yml`. Checkout saat diskusi berada di `feat/frontend-globe-overhaul` dengan banyak perubahan lokal. SHA HEAD saja tidak mengidentifikasi isi worktree kotor.

1. Catat HEAD, branch, ringkasan diff dan file penting yang masih untracked termasuk artefak `uas/` dan `postman/`. Identifikasi versi PHP, DB, Node dan Go yang benar-benar digunakan. Simpan hanya metadata aman. Catat konteks Compose yang cocok dengan mesin.
2. Pastikan DB tes dapat diakses dan storage uji dapat ditulis oleh PHP. Jalankan inventaris route, tes pokok, lalu build. Contoh perintah di bawah mengasumsikan stack lokal Docker Compose sedang berjalan. Ubah runner mengikuti repo jika memakai Podman.
3. Pisahkan kegagalan bisnis dari masalah bootstrap, izin storage, dependency atau DB. Rekam baseline untuk API, booking/dispatch, peta, escrow, dan integrasi. Jika baseline sudah gagal, berikan cara reproduksi dan tentukan apakah kegagalan menghalangi tahap berikut.

```sh
git status --short --branch
git rev-parse HEAD
docker compose exec -T php php artisan route:list --path=api --except-vendor
docker compose exec -T php php artisan test tests/Feature/Api
docker compose exec -T php php artisan test --filter 'DispatchLifecycleAndOperatorAccountsTest|CockpitMapsTest|PayGEscrowAndEpodTest'
npm run build
```

**Lulus bila** ada catatan checkout, lingkungan terisolasi, hasil per perintah dan cara mengulang. **Checkpoint** lingkungan → API → domain dan build. Tahap ini bersifat pemeriksaan; catat bug fitur untuk tahap pemiliknya.

## T01 · Simpan rencana dan bedakan waktu aktual

**Mulai dari** `app/Modules/Shared/Models/OpsCargoBooking.php` (sebelum T01 mengambil expected departure langsung dari manifest), `ManifestController`, layanan booking/manifest, controller shipment API dan `FastCargoApiTest`.

1. Telusuri kapan jadwal benar-benar dikonfirmasi. Simpan rencana berangkat pada saat itu. Pada booking belum dijadwalkan, tampilkan “Jadwal belum tersedia”. Untuk jadwal ulang, simpan perubahan dan sumbernya, pertahankan baseline kedatangan yang dipakai menghitung keterlambatan.
2. Bedakan waktu siap dijemput, aktual pickup, rencana keberangkatan leg antarahub pertama, keberangkatan aktual leg itu, ETA awal, ETA terkini dan kedatangan aktual. Untuk rute lokal tanpa leg antarahub, pertahankan semantik `local_only`. Identifikasi carrier aktual atau tampilkan belum ditetapkan ketika memang kosong.
3. Uji kompatibilitas shipment lama dengan jadwal manifest yang dapat dibuktikan; pertahankan informasi yang sebelumnya terlihat. Jika sumber historis tidak cukup, biarkan null. Pastikan detail web, API dan timeline konsisten.
4. Perbarui contoh API/Postman untuk belum terjadwal, terjadwal, perubahan jadwal dan sudah depart. Uji ulang alur booking biasa dan booking dari API.

**Lulus bila** jadwal terkonfirmasi bisa dibaca kembali dari penyimpanan, aktual tetap kosong sampai kejadian, perubahan manifest tidak menghapus histori awal, dan satu rute lokal serta satu rute antarahub lolos. **Checkpoint** penyimpanan → pembaca lama dan baru → tes kontrak.

## T02 · Riwayat tracking menyatakan apa yang terjadi

**Mulai dari** `OpsTrackingEvent`, `app/Modules/Api/Controllers/TrackingController.php`, writer event pada dispatch, manifest, ePOD, refund, insiden dan simulasi. Inventaris semua jalur yang menulis event sebelum migrasi.

1. Event baru menyimpan tipe, waktu kejadian, waktu pencatatan, deskripsi, lokasi bernama/ID hub jika diketahui, koordinat jika bersumber nyata, sumber dan aktor/peran jika tersedia. Untuk event sistem, rekam sumber sistem. Untuk legacy, tampilkan metadata yang diketahui saja. Rancang field tambahan sesuai konvensi repo dan nullability lama.
2. Petakan event mana yang membuktikan GPS perangkat, pencatatan di hub, posisi simulasi, atau tindakan administratif. Hilangkan pemakaian koordinat asal/cadangan tetap sebagai bukti posisi pada keputusan admin/refund. Untuk baris historis ambigu, abaikan dalam pemilihan lokasi terakhir.
3. Urutkan timeline menurut waktu kejadian, lalu ID sebagai pemutus seri. Definisikan penanganan timestamp lama yang kosong secara konsisten di web/API. Customer hanya melihat peran/sumber. Identitas pencatat hanya tersedia bagi staf berizin di cakupannya. Periksa juga data yang tersembunyi di JSON/HTML publik.
4. Tambah contoh Postman dengan dua event tercatat tidak berurutan, event tanpa koordinat, data lama, dan tampilan per role.

**Lulus bila** urutan sama di web/API, audit admin tetap terlihat sebagai tindakan, tidak menggeser pin kiriman, identitas staf terlindungi, dan titik hub masih bisa ditelusuri ke kejadian. **Checkpoint** skema → writer/pembaca → privasi dan urutan.

## T03 · Dari booking ke pemeriksaan kemasan dan pickup

**Mulai dari** `BookingOrderService`, `BookingWizard`, `BookingOpsController`, `LegDispatchController`, `LegTransitionCoordinator`, alur bulk, webhook settlement dan model booking/leg. Wizard sudah menyimpan jenis kemasan. Settlement sebelumnya menugaskan/memberi tahu petugas; verifikasi semua pemanggil dispatch.

| Peristiwa | Penanggung jawab | Bukti dan konsekuensi |
|---|---|---|
| Membuat booking | Customer atau jalur booking yang sudah berwenang | Simpan BOOKED dan jejak pembuatan. Tampilkan tahapan Created → Booked pada demonstrasi sesuai fakta yang tersedia. |
| Dalam Persiapan | Customer | Tampilkan pengemasan sesuai tipe yang dipilih, misalnya peti kayu atau bubble wrap jika tersedia pada data. Kiriman masih di tempat pengirim. |
| Siap Dijemput | Customer pemilik | Simpan waktu dan kejadian readiness untuk siklus aktif. Petugas dapat memproses permintaan sesuai penugasan dan syarat pembayaran yang berlaku. |
| Kemasan ditolak di lokasi | Petugas berwenang | Wajib alasan, catat hasil dan kembalikan ke Dalam Persiapan. Customer dapat menandai Siap Dijemput lagi setelah perbaikan. |
| Barang diterima petugas | Petugas berwenang | Konfirmasi pemeriksaan dan serah terima, set status internal PICKED_UP dan waktu aktual sekali. Buka perjalanan kargo dari pengirim ke hub melalui alur dispatch yang berlaku. |
| Tahap lanjutan | Operator, hub, manifest, penerima | Pertahankan checkpoint leg/manifest, handover, clearance, in transit dan ePOD hingga DELIVERED sesuai syarat yang sudah ada. |

1. Tentukan representasi readiness yang cocok dengan data lama; simpan PICKED_UP sebagai status internal nyata. Petakan enum, filter, widget, notifikasi, laporan, AI dan kontrak API yang membaca status. Pisahkan status pembayaran dari progres fisik. Pertahankan aturan pembatalan sebelum pemrosesan.
2. Penugasan petugas atau perjalanan petugas kosong menuju customer dapat dibedakan dari gerakan **kargo** menuju hub. Cegah settlement, refresh, bulk action, job lama atau API tracking memulai perpindahan kargo sebelum serah terima.
3. Definisikan perilaku booking lama menurut bukti. Kiriman yang sudah diproses dapat melanjutkan dari status sahnya. Booking lama yang belum bergerak masuk alur yang sesuai. Jangan menghasilkan timestamp pickup historis buatan.
4. Uji putaran siap → ditolak → siap lagi → diterima; request ganda, dua petugas bersamaan, customer lain, pembayaran belum memenuhi syarat, pembatalan dan kiriman yang sudah delivered. Gunakan guard yang sama pada semua jalur pemrosesan.

**Lulus bila** satu pickup menghasilkan satu milestone dan satu transisi, alasan penolakan dapat dibaca customer, serta rute lama sampai ePOD tetap berjalan. **Checkpoint** aturan domain → portal customer/operator → kompatibilitas dan race. T04 mengekspos aksi REST setelah aturan ini stabil.

## T04 · REST untuk readiness dan pickup

**Mulai dari** `routes/api.php`, `app/Modules/Api/Controllers/`, `uas/API.md` dan koleksi Postman. API yang ada mencakup autentikasi, shipment, tracking, ETA, carrier, lokasi dan exception. Pertahankan kontrak tersebut.

- Usulan nama kontrak: `POST /api/shipments/{id}/ready-for-pickup` oleh customer pemilik; `POST /api/shipments/{id}/pickup` oleh petugas berizin, dengan hasil diterima atau ditolak dan alasan wajib untuk penolakan. Nama route/payload adalah usulan teknis. Kunci nama final di dokumentasi dan koleksi pada tahap ini.
- Gunakan aturan T03 dan policy yang sama dengan portal. `POST .../tracking` hanya untuk milestone yang diizinkan. Lindungi kasus retry lama setelah penolakan atau setelah customer memulai siklus kesiapan baru. Gunakan identitas operasi/siklus atau mekanisme ekuivalen agar retry lama tidak mengubah siklus baru.
- Dokumentasikan role, body, contoh respons diterima/ditolak, status efektif, aktual pickup, validasi dan semantik retry. Pertahankan privasi T02. Jalankan koleksi dari akun customer A/B, operator sesuai/di luar cakupan dan admin sesuai tugasnya.
- **Lulus bila** urutan portal → API dan API → portal memberi hasil sama, pengulangan tidak menggandakan notifikasi/event, akses silang tertolak, dan Newman menguji permintaan HTTP ke aplikasi lokal. **Checkpoint** dua aksi → uji negatif/retry → dokumentasi/Newman.

## T05 · ETA, keterlambatan dan pekerjaan operator

**Mulai dari** `app/Modules/Shared/Services/ShipmentEta.php`, `ShipmentEtaController`, `config/shipment.php`, alur manifest, insiden, reroute, notifikasi dan pembaca KPI.

1. Pertahankan ETA awal dari booking sebagai pembanding dan ETA terkini dari perhitungan sah. Operator dalam cakupannya boleh mengoreksi ETA dengan alasan. Simpan asal revisi dan waktu. Jadwal berubah, reroute atau penanganan insiden terverifikasi dapat memicu hitung ulang.
2. Delay dihitung saat kedua ETA tersedia. Selisih positif sampai 6 jam inklusif = LOW, di atas 6 sampai 24 jam inklusif = MEDIUM, di atas 24 jam = HIGH dengan konfigurasi default. Selisih nol atau negatif = tepat/lebih awal. ETA pembanding kosong = belum diketahui. Pisahkan hitungan SLA segmen, delay shipment dan ambang notifikasi.
3. Jika jadwal tiba telah lewat, shipment masih berjalan, dan ETA terkini kosong, tampilkan **Perlu Cek ETA** kepada Operator yang berwenang. Gunakan jadwal tiba yang dapat ditelusuri di data; dokumentasikan pemilihan field dari T01. Satu entri per kiriman meskipun ada banyak leg, refresh atau retry. Hilangkan saat ETA valid kembali atau shipment berakhir. Operator boleh menunggu informasi bila belum ada dasar yang layak.
4. Uji tepat batas jadwal, +1 detik, selisih ETA 0, 6 jam, 6 jam +1 detik, 24 jam, 24 jam +1 detik, ETA hilang, jadwal tiba kosong, koreksi beralasan, dan penutupan kiriman. Cocokkan detail, filter API, KPI admin, antrean operator dan notifikasi.

**Lulus bila** satu kiriman dengan jadwal lewat dan ETA kosong muncul tepat sekali di antrean operator, tidak menaikkan KPI delay, lalu hilang saat kondisinya terselesaikan. **Checkpoint** kalkulasi → antrean → KPI/API dan regresi.

## T06 · Lindungi peristiwa kedatangan sebelum mengubah animasi

**Mulai dari** `app/Jobs/DispatchLegTelemetryJob.php`, panggilan `completeLegAndAdvanceChain`, manifest arrival, ePOD, escrow, command simulasi dan callback/event backend. Job lama bisa membawa payload dari versi sebelumnya.

1. Buat pemisahan eksplisit di server antara lingkungan UAS terisolasi yang diizinkan dan operasional. Keadaan default/konfigurasi hilang harus mengharuskan konfirmasi operasional. Jangan menyamakan pilot dengan UAS atau mempercayai flag dari browser. Pertahankan isolasi DB/queue/dataset.
2. Dalam operasional, akhir animasi hanya menyelesaikan tampilan. Tiba/transisi leg berasal dari konfirmasi petugas atau manifest yang sah. Di UAS terisolasi simulasi boleh mencatat tiba dengan sumber simulasi; tetap patuhi prasyarat handover, ePOD, manifest dan ledger.
3. Uji job baru dan job tertunda, jalur perintah, duplicate final frame, restart worker, serta dua konfirmasi yang datang bersamaan. Hitung perubahan status, ledger dan notifikasi.

**Lulus bila** animasi yang mencapai 100% di mode operasional tidak memajukan chain atau escrow, sedangkan UAS yang sah bisa maju tepat sekali sesuai aturan. **Checkpoint** pengaman backend → semua pemanggil → tes dua lingkungan.

## T07 · Durasi animasi per moda

**Mulai dari** `config/telemetry.php`, `TelemetryDurationCalculator`, `DispatchLegTelemetryJob`, `resources/js/maps/fleet-telemetry-map.js`, `telemetry-socket.js` dan `tests/Unit/TelemetryDurationCalculatorTest.php`. Telusuri pula pemakai durasi di peta portal lain.

**Rumus final** adalah `durasi_detik = (jarak_segmen_km / kecepatan_km_per_jam) × 3600 / faktor`. Gunakan jarak segmen rute FastCargo dengan satuan yang jelas. Pertahankan pecahan hingga konversi akhir ke milidetik. Durasi tumbuh linear tanpa cap 60 detik. Rumus ini hanya untuk simulasi visual.

| Moda | Kecepatan acuan | Faktor final | Segmen 250 km | Segmen 1.000 km |
|---|---:|---:|---:|---:|
| TRUCK | 60 km/jam | 350× | 42,86 dtk | 171,43 dtk |
| SEA | 32 km/jam | 300× | 93,75 dtk | 375,00 dtk |
| AIR | 800 km/jam | 150× | 7,50 dtk | 30,00 dtk |

1. Hapus ketergantungan pada saturasi dan cap di semua pemanggil. Pertahankan waktu mulai dan durasi tersimpan untuk leg yang sudah berjalan. Untuk request baru, tangani jarak/moda/kecepatan invalid secara eksplisit agar UI tidak menayangkan progres palsu atau membagi nol.
2. Browser menginterpolasi progres dari waktu mulai dan durasi server serta geometri rute. Batasi progres ke 0–100%. Refresh, reconnect, tab lama terbuka dan event terlambat tidak boleh memulai dari nol atau mundur. Sesuaikan tahapan worker agar jumlah job tidak naik satu per detik seiring panjang segmen. Dokumentasikan dan ukur jumlah job pada dua panjang rute.
3. Ukur rute Lhokseumawe–Banda Aceh dari data rute aktual bila tersedia. Waktu 50–52 detik setara sekitar 292–303 km pada 60 km/jam dan 350×. Hasil aktual mengikuti jarak aplikasi.
4. **Lulus bila** perhitungan tiga moda sesuai tabel dalam toleransi pembulatan milidetik, satu segmen melampaui 60 detik, refresh di tengah rute meneruskan posisi dan jaminan T06 tetap lulus. **Checkpoint** kalkulator → worker/socket → browser.

## T08 · GPS, bukti hub dan peta dashboard admin

**Mulai dari** `resources/js/operator/live-gps-push.js`, `LiveGpsPushController`, `AdminMapService`, `OpsIncidentEscalation`, admin `DashboardController`, `resources/views/admin/dashboard/index.blade.php`, modul JS cockpit dan `CockpitMapsTest`. Pertahankan MapLibre dan shell portal. Ikuti skill repo untuk tugas Operator jika menyentuh portal tersebut.

**A — Bukti lokasi.** Simpan waktu pengukuran GPS dan umur titik. Pembatas 10 detik pada `watchPosition` hanya memberi jarak minimum antarkirim. Jika sudah ada interval pembaruan yang benar-benar dijadwalkan, tandai GPS lama saat dua interval terlewat. Jika belum, gunakan ambang umur eksplisit yang terdokumentasi dan dapat dikonfigurasi. Nyatakan angka pilihan implementasi pada serah terima. Uji dengan jam terkontrol. Perangkat diam, tab dibekukan, izin GPS dicabut atau heartbeat tanpa pengukuran baru tidak boleh menyegarkan umur fix lama.

**B — Dua catatan independen.** GPS terakhir menjadi pin utama dengan jam/usia, termasuk ketika sudah lama. Jika GPS belum pernah tersedia, gunakan hub terakhir yang punya bukti fisik dan koordinat. Popup menampilkan keduanya secara terpisah. Contoh tampilan adalah “GPS terakhir · Padang Panjang · 10.20 WIB” dan “Terakhir tercatat di hub · Padang · 08.05 WIB”. Jika keduanya kosong, pertahankan kiriman di daftar dan beri keterangan posisi belum tersedia. Sumber simulasi mendapat label kontekstual. Event administratif dari T02 tidak menghasilkan pin.

**C — Antrean dan cockpit.**

- Dua filter bersama untuk daftar dan peta: **Aktif** (default, kiriman aktif dengan sorotan jika punya tiket admin) dan **Perlu Tindakan Admin** (kiriman unik dengan tiket yang menunggu keputusan, termasuk PENDING dan PENDING_REVIEW). Hold, freeze, gagal atau delay saja belum memenuhi syarat tiket. Kiriman terminal/gagal tetap terlihat pada filter tindakan sampai semua tiket relevannya selesai. Pastikan kiriman selesai/gagal dikeluarkan dari filter aktif.
- **Pending Actions** menghitung pekerjaan: permohonan Operator, proposal Hub dan tiket Insiden; tampilkan total serta rinciannya. Filter peta menghitung kiriman unik. Dua tiket pada satu kiriman dapat berarti dua pekerjaan dan satu kiriman. Gunakan query/scope konsisten dengan antrean Governance yang ada.
- **Track** memfokuskan pin, membuka popup dengan tautan detail, atau menampilkan detail tanpa koordinat. Layer kosong menampilkan pesan kecil di sudut. Peta tetap tajam, dapat digeser, dizoom dan difokuskan dengan keyboard. Pertahankan locale EN/ID.
- **Lulus bila** browser menunjukkan data yang benar untuk aktif biasa, aktif bertiket, gagal bertiket, tiket ditutup, dua tiket satu kiriman, GPS lama dan hub/posisi kosong. Catat jumlah daftar, pin yang bisa dipetakan, dan total pekerjaan secara terpisah. **Checkpoint** A sumber GPS → B resolusi posisi → C filter, angka dan pemeriksaan browser desktop/mobile.

## T09 · Cuaca pada manifest dan peta

**Mulai dari** `app/Modules/Operator/Services/DepartureForecast.php`, tampilan detail manifest, query koordinat hub, peta dan `tests/Feature/Api/DepartureForecastTest.php`. Saat diskusi ada prakiraan OpenWeather backend dengan jendela keberangkatan sekitar lima hari, slot terdekat ±90 menit dan cache 10 menit. Verifikasi aturan saat ini sebelum mengubahnya.

1. Gunakan koordinat hub keberangkatan dan jadwal manifest yang dipilih. Tampilkan sumber, waktu berlaku, kondisi dan waktu pembaruan yang dapat dibuktikan. Dua manifest di hub sama dengan waktu berbeda harus memperoleh slot yang benar. Cache dan timeout mencegah query provider per frame atau klik. Jaga API key tetap di server.
2. Sajikan detail pada manifest Operator. Tampilkan penanda cuaca di hub yang relevan pada peta dengan warna, label/ikon dan legenda. Animasi halus pada titik dapat dimatikan dan menghormati reduced motion. Jangan menggambar cakupan hujan/radar antarkota dari data satu titik. Pastikan pin dan filter kiriman tetap dapat digunakan.
3. Operator meninjau prakiraan, mengonfirmasi perubahan jadwal atau exception beralasan, baru sistem menghitung ulang ETA/delay melalui T05. Forecast diterima, gagal, kedaluwarsa atau dimuat ulang tidak otomatis mengubah status, rute, ETA atau mengirim notifikasi. AI dapat menjelaskan data tersedia dengan sumber/waktu; jangan membuat prediksi baru saat provider kosong.
4. **Lulus bila** fixture normal/timeout/provider gagal/jadwal di luar cakupan/koordinat hilang memberi UI yang sesuai, satu perubahan jadwal terkonfirmasi mengubah ETA sesuai data dan peta tetap bisa dipakai. Catat terpisah bila ada smoke live berizin. **Checkpoint** kontrak data → manifest/peta → alur operator dan fallback.

## T10 · Refund eksternal menunggu pencairan Finance

**Mulai dari** `app/Modules/Shared/Services/Escrow/EscrowRefundService.php`, `IncidentDecisionService`, `FinanceController`, invoice, wallet, ledger, audit dan laporan. Telusuri juga demurrage yang dapat menghasilkan refund parsial.

1. Pisahkan persetujuan Admin, kewajiban dana keluar, pencatatan transfer oleh Finance dan status yang dilihat customer. Refund di luar wallet berstatus **Menunggu pencairan** sampai Finance berizin mencatat referensi, nominal, waktu dan aktor. Tampilkan keterangan “transfer dicatat Finance” sesuai bukti tersedia. Scope ini mencakup pencatatan transfer eksternal; eksekusi transfer oleh provider memerlukan integrasi tersendiri.
2. Pertahankan credit wallet dan pembagian demurrage sesuai perhitungan existing. Letakkan mutasi saldo/ledger pada langkah domain yang tepat dan deduplikasi agar persetujuan dan pencairan tidak membukukan pengembalian dua kali. Selaraskan invoice, escrow, laporan Finance dan pesan ke customer.
3. Uji otorisasi internal secara nyata meski Finance berada di dalam portal Admin. Bedakan pemeriksaan role/permission server dari sekadar menyembunyikan tombol. Data lama yang tidak memiliki referensi eksternal tetap dapat ditinjau tanpa diasumsikan telah/belum dibayar atau dibayarkan ulang.
4. **Lulus bila** persetujuan saja menghasilkan antrean Finance, referensi valid menutup kewajiban satu kali, klik ulang/dua konfirmasi bersamaan tetap satu, wallet dan demurrage lulus regresi, serta timeline/peta tidak berpindah akibat refund. **Checkpoint** transisi/ledger → Finance dan tampilan → rekonsiliasi uji.

## T11 · Konfigurasi lokal, template dan VPS

**Mulai dari** `.env.example`, konfigurasi Laravel termasuk vendor yang menyediakan default, Compose, layanan Go, Vite/Blade, `deploy.sh` dan pengelola settings admin. Bandingkan **nama** kunci dan pembaca; laporkan status terisi/kosong atau sumber, tanpa nilai secret. Variabel lokal, variabel build dan variabel server dapat berbeda sesuai fungsi.

1. Susun inventaris nama → konsumen → lingkungan/mode → wajib saat fitur aktif → fallback → sumber efektif. Telusuri pemakaian tidak langsung di Laravel, Compose, Go, Blade dan workflow. Angka audit lama (84 lokal, 96 template, 79 bersama) adalah petunjuk awal. Hitung ulang.
2. Verifikasi lima `DANA_*` lokal yang diduga sisa. Periksa `GEOCODING_API_KEY`, `APP_TIMEZONE`, `VITE_APP_NAME` dan `VITE_PUSHER_*` sebelum menyatakan usang. `PUSHER_*` dan `BCRYPT_ROUNDS` punya pembaca framework. Periksa `RESEND_API_KEY`, `SHIPMENT_DELAY_*`, `ARCGIS_GEOCODING_STORAGE_TOKEN`, PayG, `PILOT_*`, waG, proxy dan cookie. Bedakan S3, SMTP, Nominatim, OSRM override, Cloudflare atau mode lain yang opsional.
3. Di VPS, environment menjadi sumber tunggal secret integrasi. Admin menampilkan status konfigurasi dan hasil pemeriksaan; cegah endpoint admin lama menulis secret produksi atau mengembalikan nilainya. Bedakan credential, data merchant sensitif, dan setting bisnis biasa. Catat aturan efektif tiap layanan. Jangan menghapus nilai DB lama atau mengubah file secret nyata sebagai bagian pekerjaan lokal.
4. Siapkan urutan peralihan per layanan: inventaris sumber efektif → pemilik mengisi VPS privat → cek preflight tanpa mencetak nilai → muat konfigurasi ulang serta restart worker/service terkait → smoke → alihkan pembaca → verifikasi ulang → pensiunkan jalur lama sesuai otorisasi. Jika secret belum tersedia, aktifkan kembali versi/konfigurasi terakhir yang terverifikasi melalui prosedur pemilik atau tahan aktivasi fitur. Hindari fallback ke DB diam-diam di produksi.
5. Preflight rilis memvalidasi sesuai fitur dan profil aktif, termasuk dukungan whatsmeow produksi serta isolasi UAS. Contoh publik berisi placeholder aman. Audit secret pada file terlacak/riwayat dengan hasil tersensor sebelum publikasi; jika ditemukan paparan, serahkan rotasi kepada pemilik tanpa menyalin nilainya.
6. **Lulus bila** template dan dokumentasi menjelaskan semua konfigurasi yang benar-benar dipakai, mode minimal berjalan tanpa secret fitur opsional, fitur aktif gagal jelas jika secret wajib hilang, dan cache/worker membaca sumber yang sama. **Checkpoint** inventaris → adapter/settings → konfigurasi contoh dan preflight → latihan transisi lokal.

## T12 · Verifikasi empat layanan pilot

Perbaikan untuk empat layanan pernah dikerjakan di worktree. Baca implementasi dan tes sebelum mengedit. Jalankan tiap huruf sebagai checkpoint mandiri; pengguna boleh membuka satu chat per huruf. Gunakan allowlist akun, merchant, nomor dan inbox milik tim. Lulus lokal dicatat per layanan. Bukti fisik berikut milik pemilik proyek dan dicatat hanya saat benar-benar diterima.

| Checkpoint | Verifikasi lokal melalui entry point sebenarnya | Bukti penerimaan langsung |
|---|---|---|
| **A · QRIS GoPay Merchant dan MacroDroid** | Uji booking, invoice, regenerate dan checkout lama. Hanya payload yang dapat ditelusuri ke merchant tim boleh membuka pembayaran. QR merchant kosong/tidak valid, sintetis lama dan nominal ambigu tidak melunasi apa pun. Cocokkan callback MacroDroid yang sudah ada ke tepat satu invoice. Uji callback identik dan bersamaan; hitung satu pelunasan dan satu efek escrow. Periksa UI bebas janji waktu dana masuk. Mulai dari PayG, `PayGPaymentGatewayService`, checkout Laravel dan `DirectQrisWebhookIntegrationTest`. | Setelah syarat QR lokal lulus, pemilik memeriksa nama merchant dan nominal di aplikasi pembayar sebelum membayar kecil. Cocokkan transaksi di riwayat GoPay, callback, invoice lunas dan ledger dengan referensi tersensor. |
| **B · WhatsApp whatsmeow** | Periksa health proses, sesi terhubung, usia/last seen dan kegagalan fetch. Status pairing lama tidak dapat menghidupkan indikator online. Uji HTTP 200 dengan `status=false`, ID pesan kosong dan timeout sebagai kegagalan pengiriman sinkron. Uji restart dengan sesi persisten, konfigurasi mode produksi dan autentikasi gateway. Mulai dari `WaGatewayClient`, `WaGatewayController` dan `services/waG`. | Setelah restart, satu pesan diterima di ponsel tim. Putuskan sesi pada perangkat uji dan cocokkan panel. ID kiriman dan penerimaan di ponsel adalah dua bukti terpisah. |
| **C · Resend** | Pastikan SDK termasuk dependency produksi. Uji transport, verification link sesuai APP_URL/HTTPS, pembuatan dua PDF, dan job email yang benar-benar dapat retry saat gagal. Jalankan retry email sambil menghitung WA tetap satu. Mulai dari `composer.json`, mail config, `SendSettledShipmentDocumentsJob` dan job email terkait. | Email verifikasi dan dokumen masuk ke inbox tim. Tautan membuka domain VPS dan dua lampiran dapat dibuka. Rekam hasil tanpa menyebarkan tautan verifikasi aktif. |
| **D · Gemini dan OpenAI-compatible** | Tes admin memvalidasi isi respons masing-masing, menolak HTTP 200 kosong/`[]`, mengidentifikasi provider yang benar-benar menjawab ketika fallback. Web dan WA merender resi, status, invoice, pembayaran dan tarif dari hasil FastCargo sesuai akses. Jika tidak ditemukan, sampaikan data belum tersedia. Uji dua provider gagal dan pertanyaan umum. Mulai dari `AiSettingsManager`, `AiChatWidget`, alur balasan WA dan tes AI. | Panggil masing-masing provider secara terpisah dari VPS, buktikan hasil serta identitas provider. Cocokkan jawaban web/WA untuk resi ada, tidak ada, invoice dan tarif terhadap record uji. |

**Lulus lokal bila** ada hasil A, B, C dan D beserta uji negatif. Kegagalan layanan tidak pernah muncul sebagai keberhasilan di UI/log bisnis. Jika bukti eksternal masih kosong, tulis “belum diverifikasi di VPS”. Pembayaran riil tetap menunggu penutupan seluruh jalur QR sintetis. UAS terisolasi dan pilot pembayaran nyata memiliki syarat penerimaan masing-masing.

## T13 · Kandidat rilis dan serah terima UAS

**Mulai dari** `.github/workflows/ci.yml`, `.github/workflows/deploy.yml`, `deploy.sh`, `scripts/backup-db.sh`, `uas/ARCHITECTURE.md`, `uas/VERIFICATION.md`, `README.md`, kontrak dan koleksi. Lingkup chat implementasi T13 adalah persiapan lokal dan latihan pada lingkungan terisolasi. Pengguna memegang pelaksanaan dan bukti rilis.

**A — Syarat tugas.** Petakan syarat brief CargoTrace ke layar, route, tes dan satu skenario demonstrasi. Jalankan alur create → booked → persiapan/siap → picked → in transit → delivered dengan carrier, expected departure/arrival, riwayat lokasi/aktor, ePOD, koreksi jadwal, perubahan delay/severity, exception dan KPI. Sertakan filter, master data, geocoding/cuaca dengan fallback, dokumen arsitektur/ERD, API, Postman dan README berbahasa Inggris. Kumpulkan parameter rute, ambang, jenis exception dan KPI khusus kelompok dari dosen jika tersedia. Selama belum ada, tandai skenario ilustratif. Peta disepakati MapLibre; brief menyebut Leaflet. Catat konfirmasi penilai sebagai bukti terbuka. Jangan menjanjikan kelulusan berdasarkan kesetaraan teknologi saja.

**B — Rilis yang dapat direproduksi.** Periksa file yang benar-benar termasuk kandidat, terutama `uas/` dan `postman/`. Verifikasi aset menggunakan entry point/Vite manifest aktual, bukan daftar nama usang. CI dan deploy menunjuk SHA yang sama, termasuk bila branch kerja berbeda dari main. Siapkan urutan aman agar trafik aktif tidak melihat dependency atau skema setengah terpasang. Siapkan backup sebelum mutasi layanan/data, validasi backup dan latihan restore ke DB terisolasi. Siapkan langkah kembali ke image/SHA sebelumnya, periksa kompatibilitas skema dan tangani job lama; pemulihan database riil perlu persetujuan pemilik.

**C — Bukti kandidat.** Jalankan migrasi pada DB kosong dan salinan data lama, suite Laravel, build Vite, `go test ./...` dari masing-masing direktori `services/payG` dan `services/waG`, serta Newman dengan environment privat. Uji satu alur browser per role yang terlibat, EN/ID, viewport desktop/mobile, queue, scheduler, WebSocket, health, sesi, HTTPS/proxy dan ePOD dengan identitas proses PHP. Catat SHA, runner, hasil dan keterbatasan. Pisahkan smoke yang hanya mungkin di VPS sebagai daftar tugas pemilik.

**D — Keputusan pemilik.** Sediakan checklist staging: cek SHA dan backup → smoke web/login/role → buat booking tim dan ikuti alur → cocokkan API/peta/KPI → periksa ePOD/worker → bukti layanan yang diaktifkan → keputusan lanjut atau pulihkan. Redaksi credential, nomor, token, QR, alamat pribadi dan referensi pembayaran lengkap dari materi publik. Pemilik memutuskan publikasi repo, deployment, transaksi dan penerimaan tim; status “siap diuji” tetap berbeda dari “terverifikasi di VPS”.

**Lulus bila** kandidat yang sama bisa dibangun/dilacak, regresi yang relevan lulus, bukti lokal dan daftar bukti eksternal memiliki status tersendiri, serta pemilik mendapat langkah pemulihan yang telah dilatih. **Checkpoint** matriks UAS → urutan rilis/restore → regresi dan runbook → serah terima.

## Peta keputusan untuk pemeriksa

Nomor merujuk ke K-30-11-2026 pada log privat. Tiga butir terakhir disetujui bersama sesudah putaran 6.

| Keputusan | Tahap |
|---|---|
| 01–09 dan 14 · cockpit, tiket admin, posisi dan usia GPS | T02, T08 |
| 10, 17, 18 · UAS terisolasi, bukti oleh pengguna, otoritas kedatangan | T06, T13 |
| 11, 12 · jadwal dan histori | T01–T02 |
| 13 · refund eksternal oleh Finance | T10 |
| 15, 21 · penggunaan prakiraan dan visual titik hub | T05, T09 |
| 16, 19 · status PICKED_UP, customer mengemas dan petugas memeriksa | T03–T04 |
| 20 diganti 22 · percepatan final 350/300/150 | T07 |
| 23 · koreksi penomoran ke 19-D, antrean cek ETA | T05 |
| 24–26 · aksi REST, privasi aktor dan urutan pekerjaan API | T01–T04 |
| 27 · sumber secret VPS | T11–T12 |
| Persetujuan terakhir · tolak kemasan dengan alasan, deduplikasi/penutupan antrean ETA, GPS lama sesudah dua interval nyata atau ambang eksplisit sementara | T03–T05, T08 |

## Prompt chat baru

Kirim satu baris sesuai tahap. Setiap prompt mengacu pada panduan ini di root repo. Jika T12 terlalu besar untuk satu sesi, ganti “A sampai D” dengan satu huruf. Untuk chat lanjutan setelah terputus, gunakan prompt pemulihan.

| Tahap | Prompt untuk ditempel |
|---|---|
| T00 | Baca implementasi.md di root FastCargo. Jalankan T00 saja sesuai aturan seluruh tahap. Buktikan baseline pada DB/storage tes, catat checkpoint dan serah terima. |
| T01 | Baca implementasi.md dan serah terima T00. Kerjakan hanya T01 sampai jadwal tersimpan, kompatibilitas data lama dan kontrak baca teruji. Catat hasil. |
| T02 | Ikuti T02 di implementasi.md dan hasil T01. Lengkapi timeline, sumber lokasi dan privasi aktor di web/API. Uji urutan serta data lama, lalu isi serah terima. |
| T03 | Ikuti hanya T03 di implementasi.md. Kerjakan alur kemasan sampai PICKED_UP di portal dan guard domain. Buktikan siklus ditolak lalu siap lagi, retry dan dispatch. Catat checkpoint. |
| T04 | Jalankan T04 di implementasi.md memakai service T03. Lengkapi REST readiness/pickup, API.md dan Postman. Uji otorisasi, retry lama dan alur silang portal/API. Catat bukti. |
| T05 | Jalankan T05 di implementasi.md. Buktikan batas severity, satu Perlu Cek ETA per kiriman dan konsistensi KPI/API. Catat serah terima sebelum berhenti. |
| T06 | Kerjakan hanya T06 di implementasi.md. Amankan otoritas kedatangan di backend untuk operasional dan UAS terisolasi. Uji job lama, konfirmasi ganda dan escrow. Catat hasil. |
| T07 | Ikuti T07 di implementasi.md. Terapkan 350×/300×/150× pada truk/kapal/pesawat, uji segmen panjang, jumlah job dan refresh peta. Verifikasi T06 dan isi serah terima. |
| T08 | Kerjakan T08 di implementasi.md per checkpoint A, B, C. Buktikan GPS dan hub, dua filter cockpit, Pending Actions dan Track pada browser. Catat kasus tanpa posisi dan hasilnya. |
| T09 | Kerjakan T09 di implementasi.md. Tampilkan prakiraan per manifest/hub, uji provider kosong dan buktikan hanya keputusan operator yang mengubah jadwal. Isi serah terima. |
| T10 | Jalankan T10 di implementasi.md. Pisahkan persetujuan refund dan transfer tercatat Finance. Uji ledger, wallet, demurrage, otorisasi dan retry. Catat hasil lokal. |
| T11 | Ikuti T11 di implementasi.md. Bandingkan nama kunci beserta pemakai, siapkan transisi secret produksi per layanan dan uji preflight lokal. Sensor nilai rahasia dan catat hasil. |
| T12 | Jalankan T12 di implementasi.md, checkpoint A sampai D secara lokal. Verifikasi perbaikan yang ada, perbaiki regresi dalam lingkup, catat bukti tiap layanan dan sisakan uji langsung bagi pemilik. |
| T13 | Jalankan T13 di implementasi.md untuk kandidat lokal. Siapkan matriks UAS, latihan restore terisolasi, regresi SHA dan checklist pemilik. Catat bukti dan blocker. Deploy/publikasi tetap ditangani saya. |

**Prompt pemulihan setelah limit** — “Baca implementasi.md di root FastCargo dan serah terima terakhir. Lanjutkan hanya tahap yang terputus dari checkpoint pertama yang belum lulus. Cocokkan diff serta bukti di workspace. Selesaikan verifikasi tahap itu dan perbarui catatannya.”

## Serah terima per checkpoint

Salin blok ini pada setiap checkpoint yang dikerjakan. Saat berhenti di tengah jalan, isi bagian terakhir dengan satu tindakan konkret yang dapat dimulai dari chat baru.

```text
Tahap / checkpoint / tanggal:
Status lokal / status VPS:
Branch / SHA / perubahan lokal relevan:
Hasil yang sudah dapat digunakan:
File atau kontrak yang berubah:
Lingkungan, perintah dan hasil tes (jumlah lulus/gagal):
Bukti manual tersensor atau pemeriksaan yang masih terbuka:
Regresi yang ditemukan dan cara reproduksi:
Langkah pemulihan bila perubahan tahap bermasalah:
Checkpoint berikut dan tindakan pertama:
```

### T00 · Lingkungan · 30 November 2026

- **Status** Lulus lokal. VPS belum diverifikasi.
- **Checkout awal** `feat/frontend-globe-overhaul` pada `ae0e1d804a4767ea46ebff5fe09dda612e4f5c12`. Diff sudah mencakup 445 file terlacak (+28.470 / −13.233), 0 perubahan staged, dan 102 file untracked. Yang relevan: `compose.yaml`, `phpunit.xml`, dan `tests/TestCase.php` dimodifikasi. `routes/api.php`, `app/Modules/Api/`, `tests/Feature/Api/`, `implementasi.md`, `postman/FastCargo.postman_collection.json`, `uas/API.md`, `uas/ARCHITECTURE.md`, dan `uas/VERIFICATION.md` masih untracked.
- **Identitas worktree awal** SHA-256 `git diff --binary HEAD` adalah `ed96b15e7e03466b1b101ba0c5e15f6b71b7bacd21d1c959834b7af300601aa7`. SHA-256 inventaris isi untracked (`git ls-files --others --exclude-standard -z | LC_ALL=C sort -z | xargs -0 sha256sum | sha256sum`) sebelum catatan ini adalah `e1cb29f979f615f1e15547db77423d219e2ccf744fb586c69cf498f9e6d17f22`.
- **Runner** Compose lokal `fastcargo`, Podman 5.8.9 dengan podman-compose 1.6.0. Container PHP aktif memasang checkout ini. Baseline memakai image PHP dan MySQL lokal yang sama dalam pod sementara tersendiri, tanpa jaringan eksternal, dengan checkout hanya-baca dan `.env` ditutup dengan file kosong. Versi yang terukur: PHP 8.4.27 (UID/GID 82, `www-data`), MySQL 8.0.46, Node 22.23.1, npm 10.9.8, dan Go 1.27.4 pada biner PayG dan waG lokal serta image toolchain Go.
- **DB tes** Probe via Laravel mengonfirmasi `SELECT DATABASE()` = `FastCargo_test` dengan 0 tabel sebelum migrasi oleh suite. MySQL sementara menggunakan tmpfs dan loopback. Cache, mail dan sesi memakai `array`, queue `sync`, broadcasting dinonaktifkan. PayG dan waG diarahkan ke port loopback yang tertutup. Aplikasi berjalan dengan URL fixture dan tanpa cache konfigurasi.
- **Storage tes** `Storage::disk('local')` dan `Storage::disk('public')` masing-masing lulus `put/get/delete` sebagai `www-data` di `/tmp/t00-storage/app/private` dan `/tmp/t00-storage/app/public`. Pemeriksaan izin penyimpanan VPS masih terbuka.
- **Kegagalan awal** `docker compose ps --services --status running` menemui filesystem runtime Podman yang hanya-baca di sandbox. Di luar sandbox, provider `podman-compose` menolak opsi `--services --status`. Inventaris berhasil dengan `podman ps --format '{{.Names}} {{.Image}} {{.Status}}'`. Probe pertama juga salah mengharapkan string `'null'` untuk broadcasting. Probe ulang memverifikasi nilai PHP `null` dan sekarang keluar dengan kode 1 jika pemeriksaan gagal.
- **File tahap ini** Catatan dan status di `implementasi.md`. Runner, keluaran build, dan log disimpan sementara di `/tmp/fastcargo-t00.UQI6BJ`.

### T00 · API · 30 November 2026

- **Status** Lulus lokal. VPS belum diverifikasi.
- **Inventaris** `php artisan route:list --path=api --except-vendor` keluar 0 dengan 22 entri, terdiri dari 18 entri publik dalam kontrak dasar, satu koreksi ETA, dan tiga callback internal.
- **Suite API** `php vendor/bin/phpunit --colors=never --do-not-cache-result --configuration=/tmp/t00-phpunit.xml tests/Feature/Api` keluar 0, 8 lulus, 0 gagal, 182 assertion. Tes memakai request Laravel dan fixture untuk provider geocoding/cuaca.
- **Kegagalan awal** `php artisan test --configuration=/tmp/t00-phpunit.xml …` menambahkan opsi konfigurasi bawaan Laravel, sehingga PHPUnit melaporkan `Option --configuration cannot be used more than once` dan keluar 1 pada tiga kelompok awal meski 8 tes API, 32 tes domain, dan 52 tes integrasi lulus. Run ulang memakai PHPUnit langsung dengan satu XML sementara.
- **Checkpoint berikut** Selesaikan verifikasi domain, integrasi, dan build.

### T00 · Domain, integrasi, dan build · 30 November 2026

- **Status** Lulus lokal. Checkpoint terakhir selesai: domain dan build. VPS belum diverifikasi.
- **Domain** `php vendor/bin/phpunit --colors=never --do-not-cache-result --configuration=/tmp/t00-phpunit.xml --filter 'DispatchLifecycleAndOperatorAccountsTest|CockpitMapsTest|PayGEscrowAndEpodTest|MultiLegHourglassEscrowTest|FastCargoEndToEndTest'` keluar 0. Sebanyak 32 tes lulus, 0 gagal, 370 assertion. Cakupan meliputi booking, dispatch, peta cockpit, escrow, dan ePOD.
- **Integrasi dengan fixture** `php vendor/bin/phpunit --colors=never --do-not-cache-result --configuration=/tmp/t00-phpunit.xml --filter 'DirectQrisWebhookIntegrationTest|PayGPaymentGatewayTest|Phase2WaGatewayTest|Phase2AiIntegrationTest|test_dompdf_commercial_invoice_a6_qr_label_and_settled_dispatch|test_preferences_control_whatsapp_and_settlement_email'` keluar 0. Sebanyak 54 tes lulus, 0 gagal, 411 assertion. Cakupan meliputi callback QRIS, PayG, WhatsApp, AI, serta dokumen dan email settlement dengan mailer uji.
- **Build** `npm run build -- --outDir /tmp/fastcargo-t00.UQI6BJ/build` keluar 0 dengan Vite 8.3.8. Manifest menunjuk ke berkas CSS dan JS utama yang tersedia. Peringatan: fallback font teroptimasi memerlukan `fontaine` opsional, Vite tidak mengosongkan direktori di luar proyek, dan chunk `landing-globe` berukuran 1.052,02 kB (281,87 kB gzip), melampaui ambang 500 kB.
- **Ulang dari root repo** Di terminal dengan akses Podman lokal, jalankan `npm run build -- --outDir /tmp/fastcargo-t00.UQI6BJ/build` lalu `sh /tmp/fastcargo-t00.UQI6BJ/run.sh`. Runner membuat pod `--network none`, MySQL kosong di tmpfs, dan PHP dengan checkout dan aset build hanya-baca. Jika direktori sementara sudah hilang, buat ulang dengan image `localhost/fastcargo_php:latest` dan `docker.io/library/mysql:8.0`, skema `FastCargo_test`, dan konfigurasi fixture dari checkpoint lingkungan. Salin `phpunit.xml` ke dalam container, ubah `DB_HOST` menjadi `127.0.0.1`, arahkan jalur bootstrap/suite/source ke `/var/www/html`, lalu jalankan probe dan perintah di atas. Log run awal `baseline.log`, run bersih `verified.log`, dan build `build.log` berada di direktori sementara tersebut.
- **Regresi dan pemulihan** Run bersih menghasilkan 94 tes lulus, 0 gagal, dan 963 assertion. Kegagalan awal tercatat di checkpoint lingkungan dan API. Pod sementara beserta DB dan storage-nya sudah dibersihkan. SHA-256 diff terlacak sama dengan sebelum T00. `implementasi.md` tetap untracked.
- **Bukti yang masih terbuka** Newman melalui HTTP, browser, suite penuh Laravel dan Go, penerimaan integrasi eksternal, dan izin storage ePOD di VPS.
- **Checkpoint berikut** T01 dapat dimulai dari penelusuran sumber jadwal berangkat di `OpsCargoBooking` dan manifest. Baseline ini tidak menunjukkan blocker untuk T01.

### T01 · Penyimpanan, pembaca lama dan baru, dan tes kontrak · 30 November 2026

- **Status** Lulus lokal. Checkpoint terakhir selesai adalah tes kontrak. VPS belum diverifikasi.
- **Checkout awal** `feat/frontend-globe-overhaul` pada `ae0e1d804a4767ea46ebff5fe09dda612e4f5c12`. SHA-256 diff terlacak sebelum edit T01 sama dengan T00, yaitu `ed96b15e7e03466b1b101ba0c5e15f6b71b7bacd21d1c959834b7af300601aa7`. Controller operator, model shipment dan tes portal sudah berisi perubahan lokal. Modul API, tes API, kontrak UAS, Postman, dan panduan ini sudah untracked.
- **Penyimpanan** Alokasi ke manifest terbuka mengonfirmasi rencana. Jalur manifest, detail booking dan bulk memakai `ManifestSchedule` dalam transaksi dan lock yang sama dengan alokasi. Revisi mengganti rencana aktif, mempertahankan rencana pertama dan menulis waktu sebelum/sesudah serta manifest dan operator ke audit. Pelepasan mengosongkan rencana aktif dan menyimpan histori. Uji mengulang revisi identik tanpa menggandakan audit dan mengubah baris manifest secara langsung setelah depart untuk membuktikan pembaca tetap mengambil snapshot leg.
- **Pembaca** Detail dan tracking privat membaca rencana leg antarahub pertama serta aktual dari `departed_at`. Booking lama dengan leg yang tertaut ke manifest tetap membaca jadwal melalui `legacy_manifest`. Leg lama tanpa bukti jadwal menghasilkan null. Rute lokal tetap memakai `local_only`. Portal Indonesia menampilkan “Jadwal belum tersedia” untuk kiriman yang menunggu jadwal. Dispatch first-mile dibaca terpisah, sedangkan kesiapan dan serah terima pickup masih null sampai T03. Waktu tiba aktual berasal dari ePOD. Untuk perbandingan keterlambatan seluruh kiriman, `original_eta_at` tetap baseline awal. `scheduled_linehaul_arrival_at` adalah jadwal tiba leg antarahub pertama dan dapat mendahului tujuan akhir.
- **Kontrak** `uas/API.md` dan folder **Shipment schedule** di `postman/FastCargo.postman_collection.json` memuat empat keadaan, dari belum terjadwal sampai depart. Empat contoh JSON dan delapan pemeriksaan skrip lulus terhadap fixture. Verifikasi endpoint berlangsung melalui request Laravel dengan token Sanctum dan request portal. Run Newman terhadap server serta browser manual belum dilakukan.
- **Lingkungan dan hasil** Baseline pra-edit lulus 25 tes dengan 329 assertion. Run akhir lulus 48 tes dengan 11.345 assertion dan 0 gagal, mencakup suite API, booking wizard satu hub, alokasi manifest, dispatch, peta, escrow, ePOD dan lokalisasi. MySQL 8.0.46 memulai run suite dari skema kosong. Run upgrade terpisah memigrasikan skema pra-T01 yang sudah diisi tiga booking sintetis, menjaga baris lama, membaca jadwal manifest yang tertaut, dan membiarkan waktu yang tidak diketahui tetap null. PHP 8.4.27 berjalan sebagai `www-data` dengan storage uji yang lulus tulis/baca/hapus, DB `FastCargo_test` di tmpfs, dan pod tanpa jaringan eksternal.
- **Ulang dan pemulihan** Dari root repo jalankan `sh /tmp/fastcargo-t01.jB1H9c/run.sh upgrade` lalu `sh /tmp/fastcargo-t01.jB1H9c/run.sh` dengan akses Podman lokal. Bukti berada di `baseline.log`, `upgrade.log`, dan `verified.log` pada direktori yang sama. Percobaan runner pertama gagal membaca skrip karena direktori sementara hanya dapat diakses pemilik. Run berikutnya lulus setelah izin direktori runner uji diperbaiki. Jika perlu memulihkan kode, batalkan patch T01 saja dan pertahankan kolom tambahan agar rencana tersimpan tetap tersedia. Uji rollback skema hanya pada DB sementara.
- **Langkah pertama untuk T02** Inventaris semua penulis `OpsTrackingEvent`, mulai dari dispatch, manifest dan ePOD. Gunakan kontrak waktu T01 saat menentukan field dan privasi timeline. T02 belum dimulai.


### T02 · Skema, writer/pembaca, privasi dan urutan · 30 November 2026

- **Status** Lulus lokal. Checkpoint terakhir selesai adalah privasi dan urutan. VPS belum diverifikasi.
- **Checkout awal** `feat/frontend-globe-overhaul` pada `ae0e1d804a4767ea46ebff5fe09dda612e4f5c12` dengan 445 file terlacak sudah berubah. SHA-256 diff terlacak sebelum edit T02 adalah `91b3e74c70d1bcbdc6649ff9935fdb9950da0dbd1d850c9ebbbb136e7bc8e1cd`. Controller shipment/admin, modul API, tes API, Postman, dan dokumen UAS sudah memiliki perubahan T00–T01 atau perubahan lokal sebelumnya. Baseline T01 lulus 48 tes dan 11.345 assertion sebelum perubahan T02.
- **Skema dan penulis** `2026_11_30_000002_add_tracking_event_provenance.php` menambah tipe, sumber, sumber lokasi, nama/ID hub, dan aktor/peran. Waktu kejadian tetap di `event_timestamp` dan waktu pencatatan di `created_at`. Penulis yang diperiksa meliputi booking, pembatalan/kedaluwarsa, milestone operator, dispatch/bulk, manifest, handover/ePOD, customs, insiden, reroute, dan refund. Checkpoint hub menyimpan ID, nama, dan koordinat hub. ePOD melabeli titik konfirmasi serah terima. Titik jemput dari booking dan koordinat laporan manual diberi label konteks. GPS perangkat dan simulasi mempunyai sumber berbeda pada frame telemetri. Penyimpanan waktu fix dan umur GPS tetap menjadi cakupan T08.
- **Pembaca dan privasi** API, halaman portal, dan polling mengurutkan waktu kejadian terbaru, dengan ID terbesar sebagai pemutus seri. Jika waktu kejadian kosong, urutan memakai waktu pencatatan dan API tetap mengembalikan waktu kejadian null. Identitas dan teks catatan bebas tersedia bagi admin dan operator dalam cakupan. Customer dan pelacakan publik memakai peran, sumber, dan ringkasan aman. Data lama tetap tersimpan. Koordinat historis tanpa sumber yang dapat dipastikan diabaikan oleh pemilih posisi. Dokumen kontrak di `uas/API.md` dan contoh tiap peran ada pada folder Postman **Tracking timeline**.
- **Bukti pin** Tes memanggil route admin untuk menyetujui insiden dan menyetujui refund. Frame GPS sintetis `[2.25, 104.75]` tetap sama pada respons polling dan titik awal peta detail, termasuk sesudah refund. Saat cache dikosongkan, titik kembali ke checkpoint hub yang sama dengan posisi sebelum aksi. Koordinat asal pada baris refund lama tidak terpilih. Event persetujuan, lanjut transit, dan refund menyimpan ID admin, sumber administratif, serta koordinat null. Lanjut transit pada leg aktif mengantrikan langkah berikutnya dari frame yang ada. Jika belum ada leg aktif, alur dispatch berlaku saat pengiriman siap.
- **Lingkungan dan hasil** Pod sementara tanpa jaringan eksternal, checkout serta build hanya-baca, PHP 8.4.27 sebagai `www-data` dan MySQL 8.0.46 `FastCargo_test` di tmpfs. Storage lokal/publik uji lulus tulis, baca, dan hapus. Migrasi upgrade mempertahankan kelima baris event pra-T02 dan bisa menyimpan event baru tanpa koordinat. Dari DB kosong, regresi akhir lulus **82 tes, 11.812 assertion, 0 gagal**. Vite build lulus. Folder Postman lulus **13 pemeriksaan terhadap 7 respons contoh**. Request asli diverifikasi melalui HTTP Laravel. Newman ke server, pemeriksaan peta di browser, dan VPS masih terbuka.
- **Regresi dan pemulihan** Run awal menemukan impor `CarbonInterface` yang hilang dan sesi tes yang terbawa antar akun. Regresi akhir menguji ulang keduanya. Runner gabungan memakai batas memori PHP 512 MB karena percobaan awal berhenti pada batas 128 MB saat tes ePOD. Dari root repo, jalankan `npm run build -- --outDir /tmp/fastcargo-t02/build`, `sh /tmp/fastcargo-t02/run.sh upgrade`, dan `sh /tmp/fastcargo-t02/run.sh`. Log ada di `/tmp/fastcargo-t02/`. Untuk pemulihan, pertahankan kolom tambahan dan data histori. Uji rollback aplikasi dan kompatibilitas koordinat null pada salinan DB terisolasi sebelum mengganti versi yang melayani trafik.
- **Checkpoint berikut** T03 dapat dimulai dari penelusuran settlement, penugasan, dan dispatch first-mile. Gunakan tipe/sumber timeline T02 untuk pencatatan readiness dan serah terima pickup.

### T03 · Verifikasi prasyarat · 30 November 2026

- **Status** T01 dan T02 layak dipakai sebagai baseline lokal. T03 sedang berjalan.
- **Checkout** Branch dan SHA sama dengan serah terima T02. Working tree sudah memiliki 533 entri perubahan. Permukaan yang bersinggungan meliputi model booking, controller Customer/Operator, dispatch, telemetri, dan tes portal. Modul API, kontrak dan koleksi juga sudah memiliki perubahan lokal.
- **Bukti** Log upgrade T01 dan T02 tersedia. Baseline pra-edit `sh /tmp/fastcargo-t02/run.sh` lulus 82 tes dengan 11.812 assertion pada MySQL 8.0.46, skema kosong `FastCargo_test`, PHP 8.4.27, storage lokal/publik terisolasi, cache/mail/session array, queue sync, dan pod tanpa jaringan. Log di `/tmp/fastcargo-t03-baseline.log`. Eksekusi pertama dalam sandbox gagal karena runtime Podman hanya-baca dan berhasil dari runner Podman lokal.
- **Checkpoint berikut** Kunci perubahan persiapan dan serah terima pada baris booking, lalu tambahkan guard pada jalur dispatch dan telemetri.

### T03 · Aturan domain dan portal · 30 November 2026

- **Status** Lulus lokal pada checkpoint domain dan portal. VPS di luar lingkup.
- **Perubahan** Customer pemilik menandai kesiapan dari detail booking. Operator asal atau petugas first-mile yang ditugaskan mengonfirmasi hasil pemeriksaan jika tagihan lunas dan kiriman dapat diproses. Penolakan menyimpan alasan yang terlihat di detail privat dan membuka siklus baru. Konfirmasi menyimpan `PICKED_UP` dan waktu aktual dalam transaksi yang sama dengan audit dan satu milestone. Dispatch adalah tindakan berikutnya melalui alur yang sudah ada. Pengaman juga berlaku untuk bulk, manifest, auto-start, job lama, dan ePOD.
- **Tes** Run pertama menemukan enam fixture yang berasumsi dispatch atau ePOD dapat dimulai tanpa bukti serah terima. Fixture dispatch sekarang melewati aturan domain, manifest menguji gagal sebelum pickup lalu berhasil, dan ePOD lama memakai leg yang sudah tiba. Run berikutnya menemukan fixture DRAFT yang perlu persetujuan lewat portal dan default kolom booking lama yang belum dibaca model. Run bersih `sh /tmp/fastcargo-t345/check-t03.sh` menghasilkan **84 tes, 11.870 assertion, 0 gagal**, termasuk siklus penolakan, retry, kepemilikan, pembayaran, pembatalan, manifest, dan perjalanan hingga ePOD. Build Vite ke storage sementara lulus.
- **Kompatibilitas dan dua petugas serentak** Upgrade memigrasikan dua booking pra-T03. Booking belum bergerak dapat menyatakan siap dan booking dengan first-mile yang telah berangkat tetap sah. Waktu pickup historis tetap kosong. Dua proses operator berbeda terlihat menunggu row lock yang sama di MySQL. Keduanya menerima waktu pickup yang sama. Database menyimpan satu milestone, satu audit, dan tidak mencatat keberangkatan. Fixture race awal ditolak oleh aturan satu akun operator per negara. Pengulangan memakai Operator asal dan Operator yang ditugaskan pada first-mile.
- **Reproduksi** `sh /tmp/fastcargo-t345/check-t03.sh` dari root. Runner membuat MySQL dan storage tes terpisah di tiap pod. Log `t03-suite.log`, `t03-upgrade.log`, `t03-race.log`, dan `t03-build.log` tersimpan di direktori runner. Jika perubahan perlu dipulihkan, pertahankan kolom tambahan dan jejak audit. Browser manual belum diperiksa.
- **Checkpoint berikut** Ekspos dua aksi REST dengan service T03 dan uji silang portal/API.

### T04 · Aksi REST, uji silang dan Newman · 30 November 2026

- **Status** Lulus lokal. Dua endpoint REST menggunakan service dan aturan akses pickup T03. Shipment detail dan tracking mengembalikan siklus, status pickup, waktu siap dan serah terima. Detail privat menyediakan alasan hanya bagi pemilik, Admin, dan petugas berwenang. POST tracking menolak field khusus konfirmasi pickup.
- **Bukti PHPUnit** `sh /tmp/fastcargo-t345/run.sh suite 'ShipmentPickupTest|FastCargoApiTest|TrackingProvenanceTest'` lulus **11 tes, 441 assertion, 0 gagal**. Tes mencakup kesiapan portal yang dibaca dan ditolak lewat API, kesiapan baru lewat API yang diterima lewat portal, akses silang, dan replay lama yang ditolak. Konfirmasi tidak menggandakan audit atau event, serta tidak mengirim notifikasi.
- **Kontrak dan HTTP** `uas/API.md` dan folder **Packing and pickup** memuat payload, contoh, status HTTP dan semantik replay. Newman 6.2.3 via `sh /tmp/fastcargo-t345/run-http.sh --folder Authentication --folder 'Packing and pickup'` lulus **28 request, 41 assertion, 0 gagal**. Client Node dan server Laravel menjangkau loopback pod tanpa jaringan eksternal. Akun uji mencakup Customer A/B, Operator asal, Operator tujuan, Operator di luar cakupan dan Admin. DB akhir membuktikan satu penerimaan, satu penolakan, dua readiness dan belum ada dispatch.
- **Diagnosis dan pemulihan** Runner HTTP awal menggunakan direktori router PHP yang keliru. Skrip koleksi juga perlu cakupan variabel lokal dan koreksi regex timestamp. Run bersih tercatat di `/tmp/fastcargo-t345/t04-newman.log` dan `t04-suite.log`. Folder schedule lama memerlukan perubahan manifest di sela request dan tidak termasuk pada run ini. Jika perlu mengembalikan kontrak, pertahankan data pickup dan endpoint portal.
- **Checkpoint berikut** Verifikasi kalkulasi dan simpan asal serta waktu revisi ETA sebelum menambahkan antrean.

### T05 · Kalkulasi dan jejak revisi ETA · 30 November 2026

- **Status** Checkpoint kalkulasi lulus lokal. Antrean, KPI dan verifikasi akhir belum selesai.
- **Perubahan** ETA awal tetap menjadi pembanding. Revisi menyimpan alasan, asal dan waktu pada booking serta audit sebelum/sesudah. Koreksi manual memakai satu aturan domain untuk peran, cakupan, dan tanggal. Perubahan karena manifest, reroute, dan insiden memiliki asal terpisah. Notifikasi ETA dijadwalkan setelah commit.
- **Tes** `sh /tmp/fastcargo-t345/run.sh suite 'FastCargoApiTest|TrackingProvenanceTest'` lulus **9 tes, 393 assertion, 0 gagal**. Batas 0/6/24 jam, detik pertama di atas batas, baseline kosong, perubahan manifest, dan notifikasi diperiksa. Log `/tmp/fastcargo-t345/t05-calculation.log`.
- **Checkpoint berikut** Terapkan pemilihan jadwal T01 ke antrean Operator dan filter API, lalu uji kesesuaian dengan KPI Admin.

### T05 · Antrean Operator dan koreksi ETA · 30 November 2026

- **Status** Lulus lokal. Dashboard Operator menampilkan **Perlu Cek ETA** dengan satu baris per kiriman. Waktunya mengikuti jadwal tiba leg antarahub pertama dari T01. Leg lama tanpa snapshot keberangkatan membaca jadwal tiba dari manifest tertaut. Jadwal leg berikutnya tidak dipakai untuk menggantikan jadwal pertama. Kiriman tanpa jadwal tidak masuk antrean.
- **Bukti** Tes route Dashboard, detail dan API membuktikan bahwa kiriman tidak tampil tepat di detik jadwal, muncul satu kali pada detik berikutnya meski memiliki beberapa leg dan halaman dimuat ulang, serta tersembunyi dari Operator di luar cakupan. Koreksi valid beralasan dari portal mengeluarkan kiriman dari antrean, menjaga ETA awal, dan merekam satu audit serta satu notifikasi sesuai ambang. Replay koreksi lewat API mempertahankan waktu revisi. Mengosongkan kembali ETA dengan alasan membuka antrean lagi. DELIVERED, CANCELLED, dan FAILED menutupnya.
- **Reproduksi dan diagnosis** `sh /tmp/fastcargo-t345/run.sh suite 'ShipmentPickupTest|ShipmentEtaCheckTest|FastCargoApiTest|TrackingProvenanceTest|LocaleSwitchingCoverageTest'` lulus **15 tes, 11.177 assertion, 0 gagal**. Percobaan antrean pertama gagal pada assertion URL redirect yang mengharapkan alias `/dashboard`. Tes akhir memeriksa nama route dashboard yang dipakai aplikasi. Hasil tersimpan di `t345-targeted-final.log`.

### T05 · KPI Admin, filter API dan regresi akhir · 30 November 2026

- **Status** Lulus lokal. Kiriman tanpa kedua ETA tetap di luar filter `delayed=0` dan `delayed=1`. Jumlah dan persentase delay Admin memakai kiriman dengan ETA yang bisa dibandingkan. KPI tetap sama saat kiriman masuk antrean dengan ETA kosong. Koreksi yang menghasilkan delay sah menaikkan angka Admin dan cocok dengan filter API. Hitungan SLA leg dan kondisi notifikasi tetap tersendiri.
- **Full suite dan Newman** `sh /tmp/fastcargo-t345/check-t05.sh` lulus **256 tes PHP, 13.910 assertion, 0 gagal**, dan **36 request Newman, 56 assertion, 0 gagal** untuk **Authentication**, **Packing and pickup**, dan **ETA review** melalui aplikasi HTTP lokal. Kontrak perubahan tersedia di `uas/API.md` dan koleksi Postman. Build Vite dan Pint pada file PHP baru lulus. Build masih melaporkan peringatan lama tentang ukuran chunk globe.
- **Upgrade dan regresi** `sh /tmp/fastcargo-t345/run.sh eta-upgrade` mempertahankan ETA awal, ETA terkini dan alasan pada skema pra-T05, lalu menyimpan revisi baru tanpa mengisi metadata historis. Suite penuh pertama menemukan empat fixture yang memulai dispatch tanpa pickup dan satu booking lama tanpa row leg yang telah berstatus OUT_FOR_DELIVERY. Fixture dispatch kini memproses pickup lewat service yang sama. Status historis yang membuktikan pergerakan dapat meneruskan perjalanan dengan pickup aktual tetap null. Run bersih menguji ulang alur sampai ePOD dan notifikasi sandbox. Log ada di `/tmp/fastcargo-t345/t05-full.log`, `t05-newman.log`, `t05-build.log`, dan `t05-upgrade.log`.
- **Lingkungan dan pemulihan** Seluruh run memakai MySQL `FastCargo_test` dalam tmpfs, storage sementara yang teruji tulis/baca/hapus, cache/mail/session array, serta pod tanpa jaringan luar. Browser manual dan VPS tidak diperiksa. Jika perlu memulihkan kode, pertahankan kolom pickup dan metadata ETA beserta jejak audit.
- **Checkpoint berikut** Jika pekerjaan dilanjutkan ke T06, mulai dari `ManifestController::arrive` untuk menginventarisasi jalur yang menulis status tiba di server.


### T06 · Pengaman backend dan pemanggil · 30 November 2026

- **Status** Berjalan. Branch `feat/frontend-globe-overhaul`, HEAD `ae0e1d8`, dengan perubahan lokal pada job, service leg, manifest, ePOD dan tes yang dipertahankan.
- **Prasyarat** Status T02, T03 dan T05 cocok dengan serah terima. Uji ulang sebelum patch dengan `sh /tmp/fastcargo-t345/run.sh suite 'TrackingProvenanceTest|ShipmentPickupTest|ShipmentEtaCheckTest|OperatorSecurityAndBulkOpsTest|DispatchLifecycleAndOperatorAccountsTest|Stage2RouteGeometryAndCliPaymentTest'` lulus **19 tes, 478 assertion**. DB `FastCargo_test` baru dalam tmpfs, storage PHP sementara teruji tulis/baca/hapus, queue sync, mail dan cache array, jaringan luar dinonaktifkan.
- **Pengaman** Frame animasi memakai status leg yang tersimpan. Job tertunda yang masih memuat argumen lama tunduk pada pengaman yang sama. Simulasi kedatangan perlu `TELEMETRY_UAS_ARRIVALS=true`, `APP_ENV=uas` atau `testing`, DB bernama `FastCargo_uas` atau `FastCargo_test`, dan queue sync atau database. Jalankan konfigurasi UAS pada jaringan dan dataset terpisah. Gunakan queue database dengan worker telemetry untuk simulasi otomatis. Queue sync dipakai untuk replay fixture. CLI simulasi berhenti pada konfigurasi operasional.
- **Pemanggil** Manifest mencatat kedatangan dan audit di satu transaksi dengan checkpoint leg. Handover petugas dan ePOD tetap memakai konfirmasi yang sah. Handover elak duplikasi dengan status di bawah lock, dan ePOD berleg manifest memeriksa kedatangan dan segel. Efek kedatangan eksternal dijadwalkan setelah commit.
- **Tes** Run terarah pertama lulus **38 tes, 786 assertion**. Fixture race pertama perlu mengisi `seal_number` wajib. Verifikasi akhir dan race dicatat pada checkpoint berikut.


### T06 · Tes operasional dan UAS · 30 November 2026

- **Status** Lulus lokal. Di mode operasional, replay job lama dua kali mencapai 100% visual dengan status `IN_TRANSIT`, tanpa waktu tiba, perubahan leg berikutnya, mutasi escrow atau notifikasi tiba. Cache lama yang memuat status simulasi palsu dibaca ulang dari leg. Pada konfigurasi UAS valid, replay mencatat satu kedatangan bersumber `simulation` dan satu notifikasi uji. Jalur ePOD dan manifest tetap lulus.
- **Bukti** `/tmp/fastcargo-t0610/t06-final.log` **54 tes, 920 assertion**. `t06-cache.log` **8 tes, 175 assertion** sesudah menambahkan regresi cache lama. `sh /tmp/fastcargo-t0610/run.sh arrival-race` mengamati dua proses menunggu row manifest yang sama di MySQL, satu `leg_arrived`, satu audit, satu notifikasi customer, dan pencairan akhir escrow tetap menunggu ePOD. Log di `t06-race.log`.
- **Checkpoint berikut** T07 kalkulator. Ganti saturasi dan cap dengan faktor per moda, pertahankan timer leg yang sudah berjalan, lalu ubah penjadwalan dan uji browser.


### T07 · Kalkulator · 30 November 2026

- **Status** Berjalan. Kalkulator memakai faktor truk 350×, kapal 300×, pesawat 150×. Pembulatan dilakukan ke milidetik. Input invalid menghasilkan timer kosong.
- **Tes** `vendor/bin/phpunit --do-not-cache-result --filter TelemetryDurationCalculatorTest` lulus **2 tes, 13 assertion**, termasuk seluruh tabel dan segmen laut 45.000 km.
- **Checkpoint berikut** Integrasikan kalkulator ke dispatch, kurangi job menjadi satu job penutup, lalu buktikan pemulihan visual di browser.


### T07 · Worker/socket dan browser · 30 November 2026

- **Status** Lulus lokal. Simulasi baru menyiarkan frame awal lalu menjadwalkan satu job penutup, baik pada rute truk pendek maupun kapal di atas 60 detik. Payload tertunda lama tetap terbaca, tetapi waktu tersimpan yang menentukan kapan job boleh selesai. Leg aktif dengan timer lama mempertahankan waktu mulai dan durasi. Nilai invalid memberi tampilan tanpa timer.
- **Tes** `/tmp/fastcargo-t0610/t07-worker-final.log` **56 tes, 930 assertion**, termasuk replay T06. Run pertama menemukan tiga error helper bearing dan satu fixture pickup tanpa koordinat. Job penutup sekarang hanya menghitung titik/bearing akhir dan fixture pickup memakai koordinat pengujian. Vite lulus dengan peringatan chunk globe.
- **Browser** `node /tmp/fastcargo-t0610/t07-browser.cjs` memakai Chrome headless, bundle aktual, timer tersimpan 75 detik, marker dan socket fixture. Progres pertama 50,30%, sesudah refresh 50,54%. Frame lama tidak memundurkan marker. Simulasi reconnect memicu polling dan menerima frame berikutnya. Di 100% status tetap `IN_TRANSIT`. Log `t07-browser-final.log`.
- **Data rute** Seeder yang tersedia mencatat Banda Aceh–Medan dan Banda Aceh–gateway udara Medan. Nilai aktual Lhokseumawe–Banda Aceh belum ditemukan di data rute checkout ini.
- **Checkpoint berikut** T08 A. Simpan waktu pengukuran dari perangkat, lalu gunakan umur fix saat membaca bukti GPS.


### T08 A · Pengukuran GPS · 30 November 2026

- **Status** Lulus lokal untuk A. Browser mengirim waktu fix perangkat dalam milidetik. Leg dan manifest menyimpan fix terakhir per kiriman hanya saat pengukuran lebih baru. Data historis dan request tanpa waktu pengukuran tidak mengisi bukti GPS. `watchPosition` tidak menjamin interval terjadwal, sehingga ambang eksplisit `TELEMETRY_GPS_STALE_SECONDS=120` berlaku.
- **Tes** `/tmp/fastcargo-t0610/t08-a.log` **3 tes, 123 assertion**. Pada jam terkontrol, umur 119 detik segar dan 120 detik lama. Replay, heartbeat tanpa waktu dan waktu dari masa depan diperiksa.
- **Berikut** B, resolusi GPS dan hub secara independen.


### T08 B · Resolusi posisi · 30 November 2026

- **Status** Lulus lokal untuk B. Fix GPS tetap menjadi pin utama setelah menjadi lama. Hub terakhir berasal dari event fisik operator dengan koordinat dan ID hub. Kedua bukti dikirim terpisah. Riwayat administratif, koordinat lama ambigu, dan animasi tidak digunakan sebagai pin cockpit. Kiriman tanpa bukti posisi tetap ada di daftar.
- **Tes** `/tmp/fastcargo-t0610/t08-final.log` **14 tes, 11.019 assertion** untuk cockpit, provenance, GPS, ETA dan locale. Fixture B pertama gagal karena `current_status` wajib dan dilengkapi sebelum run ini.
- **Berikut** C, perilaku filter, fokus dan navigasi pada Chrome.

### T08 C · Filter dan browser · 30 November 2026

- **Status** Lulus lokal. Dua filter menggunakan data yang sama untuk daftar dan peta. Pending Actions menjumlahkan permohonan Operator, Hub dan tiket yang menunggu review pada antrean Governance. Angka antrean diperiksa lagi setelah reload halaman yang mengikuti keputusan.
- **Browser** `sh /tmp/fastcargo-t0610/run-browser.sh t08-browser.cjs` memakai Laravel dan MySQL uji, Chrome 1440×900 dan 390×844, MapLibre dan tile lokal fixture. Aktif **2 baris, 2 pin**. Perlu Tindakan Admin **2 baris, 1 pin, 3 tiket**. Track membuka popup berisi bukti GPS lama, hub, dan tautan detail. Kiriman gagal tanpa koordinat membuka tautan detail. Setelah dua tiket ditolak melalui route Admin, filter hanya berisi **1 baris, 0 pin** dan antrean reload menunjukkan **1 tiket**. Keyboard menggeser dan memperbesar peta kosong. Bukti `t08-browser-final.log`, `t08-desktop.png` dan `t08-mobile.png` dalam `/tmp/fastcargo-t0610`.
- **Regresi** Verifikasi visual awal menemukan header mobile terpotong dan fokus lama setelah baris keluar dari filter. Header dan ukuran canvas diperbaiki, fokus dibersihkan, lalu Chrome mengulang alurnya. Build Vite lulus.
- **Checkpoint berikut** T09 kontrak prakiraan dan indikator hub Operator.


### T09 · Data OpenWeather, manifest/peta, dan konfirmasi ETA · 30 November 2026

- **Kontrak data** OpenWeather memakai koordinat hub asal dan jadwal T01. Jendela lima hari, slot terdekat ±90 menit, timeout 3 detik, dan cache 10 menit per koordinat. Sumber, waktu berlaku, waktu pengambilan, dan alasan fallback tampil pada manifest. Tes kontrak tersendiri **3 tes, 18 assertion**. Run pertama memakai dua fake Laravel yang tumpang tindih. Sequence fixture kini memisahkan timeout dari respons kosong.
- **Manifest dan peta** Chrome pada aplikasi lokal berisi dua manifest Tanjung Priok. Satu pin menampilkan hujan untuk jadwal pertama dan cerah untuk jadwal berikutnya, dengan sumber dan jam masing-masing. Toggle menyembunyikan titik cuaca tanpa mengubah filter manifest. Jadwal di luar cakupan menampilkan keterangan pada manifest. Bukti `t09-browser-final.log`, `t09-map.png`, dan `t09-manifest.png` dalam `/tmp/fastcargo-t0610`. OpenWeather diuji dengan fixture HTTP.
- **Konfirmasi Operator dan fallback** Tes route detail membuktikan bahwa membaca prakiraan tidak mengubah ETA atau jumlah notifikasi. PUT jadwal oleh Operator sah memicu `ShipmentEta::manifestChanged`, menyimpan revisi dan menjaga ETA awal. Tes juga mencakup HTTP 503, timeout, respons kosong, lokasi hilang, dan di luar jendela. Suite **16 tes, 11.038 assertion**, `t09-final.log`. Build Vite lulus dan detektor Impeccable tidak mengeluarkan temuan pada target Blade.
- **Status** Lulus lokal. Berikut T10, pisahkan kewajiban refund eksternal dan transfer Finance yang dicatat.


### T10 · Transisi dan ledger · 30 November 2026

- **Status** Berjalan. Persetujuan eksternal menyimpan nominal kewajiban dan referensi internal. Kolom pencairan dan transaksi refund belum terisi sampai Finance mencatat transfer. Status alokasi escrow lama tetap mengunci operasi. Wallet tetap mengkreditkan saldo saat persetujuan, dan pembagian demurrage tetap tercatat sekali.
- **Tes** `sh /tmp/fastcargo-t0610/run.sh refund-race` membuktikan dua Finance berizin menunggu row booking yang sama. Hasilnya **1 transfer, 1 entri ledger, 1 audit, 1 event, dan 1 notifikasi sandbox**. `sh /tmp/fastcargo-t0610/run.sh refund-upgrade` lulus pada DB pra-T08 yang sudah berisi refund historis. Nilai lama tetap tersimpan, tanpa referensi transfer buatan atau entri baru di antrean Finance.
- **Regresi** Tes awal menemukan redirect persetujuan memakai variabel di luar transaksi. Redirect kini memakai hasil transaksi. Pengalihan akun pada tes juga memerlukan sesi terpisah karena middleware memeriksa hash sesi Admin.
- **Berikut** Buktikan form Finance, status Customer, laporan, dan regresi lengkap.


### T10 · Finance, tampilan, dan rekonsiliasi · 30 November 2026

- **Status** Lulus lokal. Akun Admin aktif dengan role `finance_admin` mencatat referensi unik, nominal IDR yang sesuai dengan kewajiban, dan waktu transfer pada zona akun. Retry identik mengembalikan hasil yang sama. Admin tanpa role Finance ditolak server. Pencairan mengisi invoice dan ledger satu kali dan memasukkan kejadian administratif ke tracking tanpa menggeser bukti hub.
- **Tampilan** Finance memiliki antrean eksternal, tautan tinjau historis, dan formulir bukti. Invoice Customer, rincian escrow, PDF dan laporan membedakan kewajiban menunggu, transfer dicatat, credit wallet, dan data historis. Nilai historis disimpan untuk tinjauan dan keluar dari agregat pencairan terverifikasi. Persetujuan dan pencairan memiliki audit tersendiri.
- **Tes** `t10-targeted-final.log` **21 tes, 11.121 assertion**. `t10-reconciliation.log` **16 tes, 11.035 assertion** setelah pemeriksaan ulang label laporan/detail dan penegasan bukti hub setelah pencairan. Keduanya lulus. Race, skema lama, replay, otorisasi, jumlah dan waktu invalid, credit wallet, demurrage, serta privasi tracking diperiksa.
- **Browser** `sh /tmp/fastcargo-t0610/run-browser.sh t10-browser.cjs` menunjukkan status menunggu pada Customer, HTTP 403 untuk Admin tanpa role, pencatatan referensi/nominal/waktu fixture oleh Finance, antrean kosong setelah submit, dan status transfer dicatat pada Customer. Refund historis tetap dapat dibuka. Bukti di `t10-browser.log` dan `t10-finance-pending.png`.
- **Regresi T06–T10** `sh /tmp/fastcargo-t0610/run.sh suite '.'` lulus **258 tes, 14.021 assertion**. Rekonsiliasi terarah di atas dijalankan sesudah penyesuaian tampilan terakhir. Newman lulus **36 request, 56 assertion** pada Authentication, Packing and pickup, dan ETA review melalui HTTP lokal. Build Vite, Pint file baru dan `git diff --check` lulus. Vite masih melaporkan ukuran chunk globe. Log di `/tmp/fastcargo-t0610`.
- **Lingkungan dan pemulihan** Run MySQL, storage dan layanan sandbox terisolasi. Bukti cuaca berasal dari fixture. Jika pemulihan kode diperlukan, pertahankan data bukti GPS dan transfer baru beserta auditnya.
- **Checkpoint berikut** T11 inventaris konfigurasi lokal dan template. Mulai dari daftar nama kunci dan konsumen, termasuk `TELEMETRY_UAS_ARRIVALS`, `TELEMETRY_GPS_STALE_SECONDS` dan pembaca OpenWeather. T11 berada di luar lingkup pekerjaan lokal ini.


### T11 · Inventaris awal · 30 November 2026

- **Status** Berjalan. T00–T10 tercatat lulus lokal. Branch `feat/frontend-globe-overhaul`, HEAD `ae0e1d804a4767ea46ebff5fe09dda612e4f5c12`, 558 entri perubahan sebelum T11. Status dan ringkasan diff awal disimpan di `/tmp/fastcargo-t1113`. UAS, Postman, dan dokumen ini belum terlacak Git.
- **Nama konfigurasi** 84 kunci lokal, 96 template, 79 bersama. Lima kunci khusus lokal adalah keluarga `DANA_*`. Pembacaan hanya mengeluarkan nama. Ditemukan prioritas lama di Laravel (PayG, mail dan AI), PayG store dan waG runtime. Baseline sandbox di `/tmp/fastcargo-t11-baseline.log`.
- **Berikut** Tutup pembaca dan penulis konfigurasi privat produksi, kemudian uji preflight tiap profil.


### T11 · Environment produksi dan preflight · 30 November 2026

- **Status** Lulus lokal. Inventaris dan pemulihan per layanan ada di `uas/CONFIGURATION.md`. Laravel mengambil secret AI, mail, PayG dan data merchant dari environment produksi. Admin menampilkan status, menolak penulisan atau pengungkapan credential lama dan menjalankan probe AI dengan konfigurasi efektif. PayG/waG mengabaikan credential lama dari storage produksi. Nilai historis disimpan.
- **Tes** Baseline **66/589**. Regresi setelah perubahan **67 tes, 600 assertion** pada MySQL 8.0.46 dan storage writable sebagai PHP, container tanpa jaringan luar. Kedua suite Go lulus. Preflight menerima production minimal dan UAS terisolasi, serta menolak secret kosong pada PayG, waG, Resend, Gemini dan tunnel. Proses HTTP minimal merespons 200 pada `/up` dan proses CLI baru membaca cache produksi yang sama setelah fixture env dilepas.
- **Audit** Tidak ada riwayat `.env` atau file private-key PEM/key yang ditemukan pada refs lokal. Sapuan pola token Resend, Google, OpenAI dan private-key header mencari nama file saja dan nihil. Itu audit pola, dengan cakupan refs lokal. `.env` riil tidak dibaca nilainya atau diubah. VPS dan cutover tetap terbuka.
- **Berikut** T12 A. Jalankan entry point checkout dan callback merchant. Periksa jalur settlement terhadap checkout sintetis serta callback bersamaan.


### T12 A · QRIS dan MacroDroid · 30 November 2026

- **Status** Lulus lokal. Checkout booking, invoice, regenerasi dan polling lama hanya memperlihatkan payload turunan dari merchant konfigurasi. Tanpa merchant, booking/invoice tetap tersimpan tanpa QR. Callback amount-only dan bertanda referensi memeriksa kepemilikan payload sebelum melunasi. Dua jumlah dalam satu notifikasi, jumlah eksplisit yang bertentangan, dan dua invoice dengan nominal yang sama ditolak. Notifikasi pelunasan dijadwalkan sesudah commit.
- **Tes** **61 tes, 631 assertion** pada MySQL sandbox. Run pertama menemukan fixture sintetis masih memakai builder yang sekarang hanya memproduksi QR dari merchant, lalu fixture diganti dengan payload berbeda ber-CRC valid. Tes nonce duplikat lulus. Harness `sh /tmp/fastcargo-t1113/qr-race/run.sh qr-race` menahan dua proses HTTP pada invoice MySQL yang sama. Hasil satu pelunasan, satu escrow, satu audit, dan satu enqueue dokumen. Log `t12-a-final.log` dan `t12-a-race.log` di direktori bukti.
- **Bukti terbuka** Nama merchant/nominal di aplikasi GoPay, transaksi pada riwayat merchant, callback VPS dan pencocokan invoice/ledger belum diverifikasi.
- **Berikut** T12 B. Pisahkan reachable, sesi dan last seen, lalu uji penolakan pengiriman dan pembukaan ulang sesi fixture.


### T12 B · WhatsApp whatsmeow · 30 November 2026

- **Status** Lulus lokal. Reachable, sesi aktif dan last seen diuji sebagai tiga hal terpisah. Pairing historis dan state socket basi tidak menghidupkan indikator sesi. Gateway HTTP 200 dengan status=false, ID kosong/spasi, dan fixture timeout dianggap gagal. Callback Laravel menolak integrasi yang dinonaktifkan.
- **Tes** Laravel **36 tes, 237 assertion**. Go `go test -count=1 ./...` lulus dengan SQLite sementara. Fixture device disimpan, proses manager ditutup dan dibuka lagi. Identitas dan registration ID terbaca kembali tanpa koneksi WhatsApp. Tes HTTP Go mencakup pemisahan health/readiness dan autentikasi internal. Log `t12-b-laravel.log` dan `t12-b-go.log`.
- **Bukti terbuka** Reconnect perangkat tim dan penerimaan pesan pada ponsel setelah restart VPS. Status lokal dan ID dari fixture tidak menjadi bukti penerimaan eksternal.
- **Berikut** T12 C. Uji Resend SDK, URL HTTPS, kedua PDF dan percobaan ulang email melalui queue dengan WhatsApp dihitung terpisah.


### T12 C · Resend dan retry dokumen · 30 November 2026

- **Status** Lulus lokal. SDK Resend tercantum di `require` serta `packages` produksi pada lockfile. Laravel membuat transport resmi dan SDK membentuk permintaan email yang diperiksa lewat HTTP fixture. Tautan verifikasi HTTPS portal Customer valid dan menandai akun fixture terverifikasi. Tautan tracking memakai landing `APP_URL`.
- **Tes** **30 tes, 307 assertion**. Worker queue database mengirim WhatsApp sekali, menerima 503 pada percobaan email dokumen pertama, lalu menuntaskan pekerjaan pada percobaan kedua (200) tanpa enqueue WhatsApp baru. Kedua attachment terdekode menjadi PDF, dengan nama invoice komersial dan label A6. Log `t12-c-laravel.log` dan `t12-c-composer.log`.
- **Bukti terbuka** Email verifikasi dan dokumen terkirim dari VPS ke inbox tim. Buka tautan dan kedua PDF dengan akun tim.
- **Berikut** T12 D. Probe dua provider, validasi fallback dan samakan jawaban web/WhatsApp dengan DB dan hak akses.


### T12 D · Gemini dan OpenAI-compatible · 30 November 2026

- **Status** Lulus lokal. Probe tiap engine menolak HTTP 200 kosong. Web dan WA menampilkan identitas Gemini yang menjawab fallback, dan melaporkan kegagalan yang sama saat kedua provider gagal. Ringkasan reroute juga menandai provider fallback.
- **Tes** **42 tes, 506 assertion**. Kedua kanal dibandingkan dengan record sandbox untuk resi ada/tidak ada, invoice dengan pembayaran lunas, invoice akun lain dan estimasi tarif dari kalkulator rute. Jawaban operasional tidak memanggil LLM. Log `t12-d-laravel.log`.
- **Bukti terbuka** Jalankan dua probe provider dari VPS dan cocokkan jawaban web/WhatsApp dengan data pilot. Tidak ada panggilan provider eksternal dalam tes.
- **Berikut** T13 A. Petakan brief CargoTrace ke artefak dan demo terisolasi, lalu lanjutkan gate rilis dan restore.


### T13 A · Pemetaan brief dan paket demo · 30 November 2026

- **Status** Lulus lokal untuk pemetaan. Brief CargoTrace asli 25 slide diperiksa. `uas/DEMO.md` memetakan layar, API dan tes. `uas/ARCHITECTURE.md` mengikuti jadwal persisten, jejak pickup dan relasi ePOD. README kembali berbahasa Inggris pada bagian pilot/rilis. Koleksi Postman dan dokumentasi API menambahkan guard QRIS fixture.
- **Bukti terbuka** Dosen perlu mengonfirmasi rute, ambang, exception, KPI kelompok, dan pilihan MapLibre. Skenario Jakarta–Singapore bersifat ilustratif. Publikasi repo, URL aktif dan akun demo tetap dipegang pemilik.
- **Berikut** T13 B. Uji dump/restore di MySQL terpisah. Periksa urutan kandidat SHA, aset Vite, drain, migrasi, pemulihan.


### T13 B · Urutan rilis dan latihan restore · 30 November 2026

- **Status** Lulus lokal untuk urutan dan restore. Workflow manual menguji SHA yang dipilih dan mengambil object yang sama di VPS. Deploy menyiapkan aset/dependensi dari arsip kandidat, memeriksa artefak UAS, membackup sebelum drain dan sekali lagi ketika penulis sudah berhenti, lalu checkout, migrasi, cache, probe ePOD, health, dan membuka tunnel. Fixture urutan menguji juga skema Compose lama tanpa worker telemetri.
- **Restore** Dua MySQL 8.0 terisolasi. Backup produksi berhasil dibuat dari DB fixture pra-T08, divalidasi, dan diimpor ke target terpisah. Nominal dan referensi historis cocok. Migrasi maju dan seed referensi selesai pada target tanpa perubahan jumlah akun. Percobaan awal membutuhkan direktori view/cache Laravel di storage sandbox. Log `t13-restore.log` dan `t13-deploy-order.log`.
- **Bukti terbuka** Eksekusi workflow/VPS pada SHA commit milik pemilik, kompatibilitas job dan izin storage riil. Prosedur pemulihan ada di `uas/RELEASE.md`.
- **Berikut** T13 C. Lengkapi bukti regresi, Newman, browser, queue/scheduler/WebSocket, dan catat blocker penerbitan kandidat.


### T13 C · Regresi kandidat · 30 November 2026

- **Status** Regresi runtime lulus lokal. Laravel **264 tes, 14.160 assertion** pada PHP 8.4.27/MySQL 8.0.46, termasuk produksi Admin, role/proxy dan domain. Vite **2 entry point, 32 aset** dan validator menolak aset yang hilang. Go 1.26.10 `go test -count=1 ./...` lulus pada PayG dan waG. Newman **70 request, 101 assertion** dengan seluruh folder termasuk guard QRIS dan tahapan jadwal. Percobaan awal Newman tertahan izin file env fixture. Perbaikan meneruskan ID shipment saja ke PHP.
- **Smoke** Chrome headless menjalankan Landing EN/ID, Admin health, Operator ePOD dengan tanda tangan canvas dan Customer mobile. `www-data` membaca PNG privat dan menemukan satu ePOD serta satu event delivery. Scheduler dan Redis default worker menghasilkan heartbeat, dan worker telemetri mengirim satu event fixture melalui channel Soketi bertanda tangan. Profil UAS bermigrasi pada DB kosong, seeder referensi produksi membuat nol akun, dan perintah demo `uas/DEMO.md` menghasilkan `PAID_SETTLED` pada fixture.
- **Prasyarat rilis** Pint penuh gagal pada 12 berkas di luar perubahan T11–T13 dan subset deploy gagal pada 11 berkas. Proyeksi aturan 300 baris CI terhadap HEAD menandai 49 path. Hasil aktual akan mengikuti diff base job. Gate tidak dilonggarkan. `git diff --check`, parsing JSON/YAML/Compose dan pemeriksaan sintaks lulus. Bukti ada di `/tmp/fastcargo-t1113` dan diringkas di `uas/VERIFICATION.md`.
- **Kandidat** Branch `feat/frontend-globe-overhaul`, HEAD `ae0e1d804a4767ea46ebff5fe09dda612e4f5c12`, 596 path berubah atau belum terlacak. Fingerprint isi `b1aff2cd4cce7f80f41a22a4dcd8d6f1b4a10032d26d8e041fda380f52d53d23`. Manifest dan status menyertakan kode/artefak yang belum masuk SHA, dengan pengecualian catatan bukti dan dotenv. Belum ada SHA yang memuat paket teruji dan dapat dikirim melalui workflow.
- **Berikut** T13 D. Serahkan checklist pemilik dan langkah pemulihan dengan status bukti VPS terpisah.

### T13 D · Serah terima pemilik · 30 November 2026

- **Status** Runbook dan checklist lulus lokal. Checkpoint terakhir yang lengkap adalah serah terima T13 D. **T13 keseluruhan terblokir pada gate rilis**. Tidak ada perubahan pada VPS, push, transaksi riil atau kiriman pesan luar selama pekerjaan ini. Scope yang diuji dan hasil terisolasi tercatat di `uas/VERIFICATION.md`.
- **Pulihkan** Ikuti `uas/RELEASE.md`: hentikan ingress dan worker, pertahankan data, pilih pemulihan kode/image atau restore yang telah dilatih pada DB terpisah, cocokkan job lama dan storage sebelum membuka ingress.
- **Bukti terbuka** Konfirmasi dosen atas parameter kelompok dan MapLibre. Pada VPS, verifikasi SHA/backup, HTTPS/proxy, role dan health, queue/scheduler/WebSocket, ePOD sebagai PHP, transaksi GoPay, penerimaan WhatsApp pada perangkat, inbox Resend dan dua probe AI.
- **Berikut** Selaraskan isi commit kandidat dan selesaikan pelanggaran gate pada branch rilis, lalu jalankan verifikasi ulang SHA tersebut sebelum pemilik memasang.
