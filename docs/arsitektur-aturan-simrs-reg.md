# Arsitektur & Peraturan Pengembangan SIMRS-REG (Titik 1)

## 1. Pengertian SIMRS & Posisi Kritis Modul Pendaftaran–Antrean (Titik 1)

**SIMRS (Sistem Informasi Manajemen Rumah Sakit)** adalah sistem terintegrasi yang menyatukan seluruh proses administratif dan klinis rumah sakit dalam satu alur data yang berkesinambungan. Di dalam ekosistem tersebut, **Modul Pendaftaran Pasien Multi-Channel & Manajemen Antrean (Titik 1)** berfungsi sebagai **pintu gerbang tunggal (*entry point*)** bagi seluruh episode layanan rawat jalan.

Setiap transaksi yang disahkan di modul ini menghasilkan dua identitas fundamental: **No. RM** (identitas permanen pasien seumur hidup) dan **No. Rawat** (identitas unik untuk satu kali kedatangan berobat). Jika modul ini gagal menjaga integritas data—misalnya menerbitkan nomor antrean ganda, salah memvalidasi rujukan BPJS, atau gagal mencatat waktu layanan—maka seluruh unit hilir (Poliklinik RME/SOAP, Laboratorium/Radiologi, Farmasi, hingga Kasir & Klaim INA-CBGs) otomatis menerima data cacat dan berisiko menyebabkan klaim BPJS rumah sakit ditolak.

---

## 2. Alur Lengkap Pendaftaran & Antrean Berdasarkan Referensi Nyata (SKPL)

Alur sistem dibangun dari gabungan aturan operasional nyata dua rumah sakit rujukan publik di Yogyakarta serta standar teknis nasional BPJS Kesehatan:

* **Aturan Multi-Channel, Zona, & Batas Hari (Referensi RSUD Panembahan Senopati Bantul):**
  * Pasien **BPJS Kesehatan** diutamakan mendaftar daring via Mobile JKN hingga **H-30** sebelum tanggal periksa; pasien **Umum/Asuransi** via portal web atau APM hingga **H-5** sebelum tanggal periksa.
  * Layanan dibagi menjadi **Klinik Pagi** dan **Klinik Sore**, serta dikelompokkan berdasarkan **Zona Layanan** (Zona 1: Mata, THT, Saraf, Gigi, Kebidanan, Onkologi; Zona 2: Penyakit Dalam, Paru, Jantung).
  * **Pasien Baru** (belum memiliki No. RM) wajib melapor langsung ke loket pendaftaran sesuai zona membawa KTP pada jam operasional loket (Senin–Rabu 07.00–11.30 WIB, Kamis & Sabtu 07.00–11.00 WIB, Jumat 07.00–10.00 WIB).
* **Aturan Check-in Mandiri, Cut-off H-0, & Pembatalan (Referensi RSUP Dr. Sardjito Yogyakarta):**
  * Pasien lama yang sudah mendaftar daring cukup melakukan **Check-in mandiri via mesin APM** pada hari-H dan langsung mencetak lembar SEP tanpa mengantre di loket manual.
  * Pendaftaran pada hari-H ditutup otomatis maksimal **60 menit (1 jam)** sebelum jadwal praktik dokter berakhir.
  * Pasien dapat mengecek status reservasi dan melakukan pembatalan agar kuota dokter segera kembali tersedia bagi pasien lain.
* **Aturan Interoperabilitas & Waktu Tunggu (Referensi BPJS VClaim V2 & Antrol V2):**
  * Seluruh komunikasi API BPJS menggunakan header `X-cons-id`, `X-timestamp`, `X-signature` (HMAC-SHA256), dan `user_key`, lalu respons didekripsi menggunakan **AES-256-CBC** dan didekompresi dengan **LZ-String**.
  * Setiap perpindahan tahap dicatat ke Antrol lewat **Task ID** secara berurutan dengan selisih *timestamp* milidetik positif: pasien baru wajib melewati **Task ID 1 → 2 → 3**, sedangkan pasien lama yang *check-in* mandiri di APM langsung memulai dari **Task ID 3** (dilanjutkan 4–7 oleh poli/farmasi, atau **Task ID 99** jika batal).

### Alur End-to-End 2 Jalur Pasien
1. **Jalur Pasien Lama (E-Pasien / Mobile JKN → APM):** Pasien memilih tanggal, poli, dokter, sesi, dan penjamin → sistem mengunci kuota harian secara atomik (`SELECT ... FOR UPDATE`) → terbit `Kode Booking`, `No. Rawat`, dan nomor antrean → hari-H pasien memindai QR di APM → khusus BPJS, sistem mengecek kepesertaan/rujukan dan menerbitkan **SEP** via VClaim → sistem mengirim **Task ID 3** ke Antrol → struk antrean dan SEP tercetak → pasien menuju ruang tunggu poli.
2. **Jalur Pasien Baru & Eskalasi (APM Ambil Tiket → Loket Admisi):** Pasien mengambil tiket antrean loket (**Task ID 1**) → petugas admisi memanggil lewat layar TV & audio (**Task ID 2**) → petugas memverifikasi KTP, menerbitkan `No. RM` baru (atau menangani kendala rujukan/biometrik manual) → sistem mengunci kuota dokter, menerbitkan SEP jika BPJS, dan mengirim **Task ID 3** → pasien menuju ruang tunggu poli.

---

## 3. Arsitektur Pembagian 2 Subsistem Menuju 1 Tujuan Utama

Agar proyek tidak mengalami tumpang tindih kode (*merge conflict*) dan tidak memunculkan *bug* logika bisnis, seluruh modul **SIMRS-REG** dipecah menjadi **2 Subsistem yang dipisahkan oleh Kontrak API & Service Layer**, namun bekerja di atas **1 Basis Data PostgreSQL (17 Tabel)** yang sama:

```mermaid
flowchart LR
    subgraph SUB_B ["SUBSISTEM B (Developer 2: Front-Office, Master & Reporting)"]
        B1["Master Data & Multi-Config<br/>(Poli, Dokter, Penjamin, Loket, Jadwal)"]
        B2["Portal E-Pasien & Kios APM<br/>(UI 4-Langkah & Scan QR)"]
        B3["Operasional Loket Admisi<br/>(Panggil Antrean, Display TV, Pasien Baru)"]
        B4["Riwayat, Laporan & Cetak<br/>(Pagination, Filter, Thermal/A5 SEP)"]
    end

    subgraph CONTRACT ["KONTRAK API INTERNAL & SERVICE LAYER (JSON + HTTP 201/202/409/422)"]
        API["REST API Terproteksi RBAC & Validasi Ketat"]
    end

    subgraph SUB_A ["SUBSISTEM A (Developer 1 / Kamu: Core Engine, Security & Bridging)"]
        A1["Pilar Keamanan & RBAC<br/>(Auth, Session/JWT, Audit Trail PMK 24)"]
        A2["Atomic Kuota & State Engine<br/>(Row Locking, Anti-Duplikat, Batal/Merge)"]
        A3["BPJS Crypto & Bridging Engine<br/>(HMAC, AES-256-CBC, LZ-String, Task ID)"]
        A4["Fault Tolerance & Auto-Retry<br/>(Pending Bridging, Worker, Load Test)"]
    end

    DB[("1 Sumber Kebenaran Tunggal<br/>PostgreSQL 17 Tabel + 3 UK Komposit")]
    EXT["Sistem Eksternal<br/>BPJS VClaim/Antrol & SATUSEHAT"]

    SUB_B -- "Memanggil Endpoint Resmi<br/>(Dilarang bypass tulis kuota/status)" --> CONTRACT
    CONTRACT --> SUB_A
    SUB_A <--> DB
    SUB_B -- "CRUD Master & Query Laporan Read-Only" --> DB
    SUB_A <--> EXT
```

### Makna Pembagian & Alur Masing-Masing Subsistem
* **Subsistem A — Core Transactional Engine, Security & Bridging (Peran Developer 1):**
  * *Alur Internal:* Menerima permintaan terverifikasi RBAC → memvalidasi aturan bisnis (batas hari, jam tutup, status aktif) → mengeksekusi transaksi ACID & *Row Locking* → menjalankan transisi *State Machine* → mengeksekusi enkripsi/dekripsi BPJS & pengiriman *Task ID* → mencatat `audit_logs` & `bridging_logs` → menangani *fallback* (`PENDING_BRIDGING`) jika server eksternal gagal.
  * *Alasan Dipegang 1 Orang:* Algoritma konkurensi, kriptografi berlapis, *state machine*, dan toleransi gangguan saling terikat secara sebab-akibat. Menyatukannya di satu kendali mencegah celah *race condition* atau inkonsistensi status.
* **Subsistem B — Master Data, Front-Office Ops, Multi-Channel UI & Reporting (Peran Developer 2):**
  * *Alur Internal:* Menyiapkan fondasi data master (Poli, Dokter, Penjamin, Jadwal, Kuota awal) → menyediakan antarmuka kerja nyata bagi Pasien (E-Pasien, APM) dan Petugas (Loket, Display TV) → meneruskan aksi transaksi kritis (daftar, *check-in*, batal, panggil) ke API Subsistem A → menyajikan riwayat, laporan ber-*pagination*, dashboard monitoring, dan cetakan fisik.
  * *Alasan Seimbang:* Bobotnya mencakup seluruh manajemen Master Data 3NF, rekayasa UX klinis cepat (maks 4 sentuhan di APM, pencarian <500 ms), pemanggilan *real-time* TV, pelaporan terfilter, serta integrasi perangkat cetak.
* **1 Tujuan Utama Bersama:** Menghasilkan sistem pendaftaran multi-kanal yang **0% *double booking***, **tahan gangguan server BPJS** (tidak melumpuhkan loket), **patuh penuh terhadap PMK 24/2022 & UU PDP**, serta siap lolos seluruh skenario pengujian **TC-01 hingga TC-06** pada SKPL.

---

## 4. Rincian 4 Pilar Sistem (+ 1 Opsional) & Pemetaan Tanggung Jawab

| Pilar Sistem | Cakupan Detail & Standar Wajib | Penanggung Jawab Utama | Dukungan Integrasi |
| :--- | :--- | :--- | :--- |
| **Pilar 1: Authentication & Authorization** | Login aman (`Argon2id`/`Bcrypt`), RBAC 4 peran (`ADMIN`, `ADMISI`, `APM_KIOSK`, `PASIEN`), *session/token timeout*, proteksi CSRF/XSS/SQLi, *rate limiting*, dan *Audit Trail* permanen. | **Dev 1** — Engine Auth, Middleware RBAC, Policy Keamanan. | **Dev 2** — Halaman Login, Manajemen User/Role UI, dan Guard tampilan per role. |
| **Pilar 2: Master Data** | `POLIKLINIK` (Zona 1/2, HFIS, IHS), `DOKTER`, `PENJAMIN` (H-30/H-5), `LOKET_ADMISI`, `JADWAL_DOKTER` (Pagi/Sore), `SYSTEM_CONFIGS` (multi-RS), dan `PASIEN` (No. RM, NIK nullable). | **Dev 2** — CRUD lengkap dengan *Pagination*, *Filter*, & generator kuota. | **Dev 1** — Skema migrasi PostgreSQL, aturan *Merge Pasien* (`merged_to_id`), & *Audit Log* perubahan master. |
| **Pilar 3: Alur & Transaksi Data** | `KUOTA_HARIAN` (Row Locking), `REGISTRASI_ANTREAN` (State Machine & Pembatalan), `ANTREAN_LOKET`, `RUJUKAN_BPJS`, `SEP_BPJS`, `ANTROL_TASK_LOGS` (Task 1–7, 99), & `PENDING_BRIDGING`. | **Dev 1** — Seluruh *engine* transaksi, *concurrency*, *state machine*, & *bridging* BPJS. | **Dev 2** — Antarmuka E-Pasien, Kios APM (4 langkah), Loket Admisi, & Display TV pemanggilan. |
| **Pilar 4: Riwayat & Laporan Data** | Riwayat kunjungan pasien, laporan harian per poli/penjamin/zona, pemantauan `ANTROL_TASK_LOGS`, dashboard `BRIDGING_LOGS` (error & pemicu retry), dan penelusuran `AUDIT_LOGS` — seluruhnya dengan **Server-Side Pagination & Multi-Filter**. | **Dev 2** — Query agregasi *read-only*, UI Tabel, Filter, Pagination, & Export CSV/PDF. | **Dev 1** — Penyedia data log ter-masking, endpoint pemicu *manual retry*, & optimasi indeks PostgreSQL. |
| **Pilar 5 (Opsional): Perangkat Eksternal** | Thermal Printer 58/80mm (ESC-POS struk antrean), Printer Laser A5/A4 (SEP), Barcode/QR Scanner (USB HID), & hook validasi Biometrik Fingerprint/FRISTA BPJS. | **Dev 2** — Template cetak Thermal/A5 & pembaca input USB HID QR di APM. | **Dev 1** — Penyedia payload JSON cetak SEP terdekripsi & pencatatan field `status_biometrik`. |

---

## 5. Rincian Peran & 10 Langkah Eksekusi Terstruktur (5 Langkah Dev 1 + 5 Langkah Dev 2)

Pembagian 10 langkah ini disusun paralel dalam **5 Siklus Sinkronisasi (S1–S5)**. Setiap selesai 1 siklus, kode kedua developer digabung ke *branch* `develop` dan diuji bersama sebelum melangkah ke siklus berikutnya.

### A. Peran 1 — Developer 1: Core Engine, Concurrency, Security & Bridging Architect

**Tujuan Peran:** Menjamin integritas mutlak data transaksi, kepatuhan keamanan internasional dan regulasi Kemenkes/UU PDP, ketahanan konkurensi (*zero overselling*), serta akurasi kriptografi dan toleransi gangguan saat *bridging* ke BPJS Kesehatan.

| Langkah | Judul & Target Utama | Detail Algoritma, Logika Bisnis, & Keamanan | Acuan SKPL & Tabel |
| :---: | :--- | :--- | :--- |
| **Langkah 1** *(S1)* | **Skema Penuh 17 Tabel, Pilar Auth/RBAC & Audit Engine** | • Membangun file *Migration* PostgreSQL lengkap (17 tabel, 154 atribut, 19 FK `R1`–`R19`, 3 *Unique Composite Index* termasuk *Partial Unique Index* `WHERE status_antrean != 'BATAL'`, dan 1 *Performance Index*).<br>• Membangun *Auth Service* (`password_hash` Argon2id/Bcrypt, proteksi *brute-force rate limit*, *session/JWT timeout*), serta Middleware RBAC ketat untuk 4 role (`ADMIN`, `ADMISI`, `APM_KIOSK`, `PASIEN`).<br>• Membangun `AuditTrailService` terpusat (*append-only*, tanpa fungsi `DELETE`) yang mencatat `user_id`, `aksi`, `data_lama`, `data_baru` (`JSONB`), dan `ip_address` serta otomatis menyamarkan (*masking*) field rahasia. | **FR-12, NFR-03, NFR-04**<br>Tabel: seluruh 17 migrasi + inti `ROLES`, `USERS`, `AUDIT_LOGS`. |
| **Langkah 2** *(S2)* | **Engine Reservasi Multi-Channel & Concurrency Kuota** | • Membangun `RegistrationService::createBooking()` sebagai satu-satunya pintu tulis pendaftaran dari E-Pasien, MJKN, APM, dan Loket.<br>• Validasi logika bisnis berlapis sebelum transaksi: cek status aktif pasien/dokter/poli, cek batas hari daftar dari `PENJAMIN` (`H-30` BPJS vs `H-5` Umum), cek *cut-off* hari-H (**maks 60 menit sebelum `jam_selesai`**), dan cek aturan 1 kunjungan aktif per poli per hari.<br>• Algoritma **Atomic Row Locking**: `BEGIN` → `SELECT ... FROM kuota_harian WHERE jadwal_dokter_id=? AND tgl_periksa=? FOR UPDATE` → cek `kuota_terpakai < kuota_maks` sesuai kanal (JKN/Non-JKN) → inkremen kuota & `nomor_urut_terakhir` → generate `no_rawat` & `kode_booking` unik → `INSERT registrasi_antrean` → `COMMIT`. Jika penuh: `ROLLBACK` + return `HTTP 409`. | **FR-02, FR-03, NFR-01, NFR-02**<br>Tabel: `KUOTA_HARIAN`, `REGISTRASI_ANTREAN`, `PENJAMIN`, `JADWAL_DOKTER`. |
| **Langkah 3** *(S3)* | **State Machine Check-in, Pembatalan Atomik & Merge Pasien** | • Membangun `VisitStateMachine` untuk menjaga perpindahan status agar tidak bisa loncat sembarangan (`BOOKED` → `CHECKED_IN` / `PENDING_BRIDGING` → `DIPANGGIL` → `SELESAI`, atau `BOOKED`/`CHECKED_IN` → `BATAL`).<br>• Membangun `cancelBooking()`: mengunci baris registrasi dan `kuota_harian` secara atomik (urutan kunci konsisten untuk mencegah *deadlock*), mengubah status menjadi `BATAL` dengan `alasan_batal` wajib (anti-`DELETE`), mengembalikan kuota (`kuota_terpakai - 1`), dan memicu **Task ID 99**.<br>• Membangun `mergePatient()`: menggabungkan No. RM ganda (kasus pasien IGD tanpa KTP) ke No. RM utama via `merged_to_id` dan memindahkan referensi kunjungan tanpa menghapus jejak sejarah/audit. | **FR-04, FR-09, FR-12**<br>Tabel: `REGISTRASI_ANTREAN`, `KUOTA_HARIAN`, `PASIEN`, `AUDIT_LOGS`. |
| **Langkah 4** *(S4)* | **Pipeline Kriptografi BPJS V2, Penerbitan SEP & Sequencer Task ID** | • Membangun `BpjsCryptoHelper`: validasi sinkronisasi waktu UTC (NTP), pembangkitan header `X-cons-id`, `X-timestamp`, `X-signature` (`HMAC-SHA256`), `user_key` (dari `.env`), serta fungsi dekripsi `AES-256-CBC` (key `SHA256(consId+secretKey+tStamp)`, IV 16 byte pertama) dan dekompresi `LZ-String`.<br>• Membangun `VClaimService`: cek status aktif peserta, tarik & simpan `RUJUKAN_BPJS`, validasi syarat biometrik, insert/batal SEP ke `SEP_BPJS` (simpan `payload_response_raw`).<br>• Membangun `AntrolTaskService`: penjaga urutan ketat **Task ID** (menolak kirim Task 3 jika pasien baru belum punya Task 1 & 2, memvalidasi `waktu_ms` selalu naik positif, mencegah duplikasi via `UNIQUE(registrasi_id, task_id)`). Menyediakan *mock/sandbox switcher* dan penyiapan sinkronisasi `ihs_patient_id` SATUSEHAT. | **FR-05, FR-06, FR-08, FR-11, NFR-03**<br>Tabel: `RUJUKAN_BPJS`, `SEP_BPJS`, `ANTROL_TASK_LOGS`, `PASIEN`. |
| **Langkah 5** *(S5)* | **Fault Tolerance, Auto-Retry Worker, Load Test & Audit Keamanan** | • Membangun mekanisme *graceful degradation*: jika HTTP ke BPJS *timeout* >10 detik atau *5xx*, transaksi pendaftaran lokal tidak dibatalkan—status diset `PENDING_BRIDGING` (`HTTP 202`), error direkam ter-masking di `BRIDGING_LOGS` (`status_retry='PENDING'`).<br>• Membangun CLI *Background Worker* (`php spark bridging:retry`) dengan *exponential backoff* dan batas maksimum percobaan (`EXHAUSTED`), plus endpoint pemicu *manual retry* untuk admin.<br>• Menjalankan uji beban **TC-01** (100 request paralel pada 1 slot sisa → verifikasi tepat 1 `HTTP 201` dan 99 `HTTP 409`), simulasi *timeout* **TC-04**, verifikasi urutan **TC-06**, dan audit keamanan OWASP akhir. | **FR-10, NFR-01, NFR-05, TC-01 s.d. TC-06**<br>Tabel: `BRIDGING_LOGS`, `ANTROL_TASK_LOGS`, seluruh sistem. |

### B. Peran 2 — Developer 2: Master Data, Front-Office Ops, Multi-Channel UI & Reporting Engineer

**Tujuan Peran:** Membangun fondasi Master Data 3NF yang fleksibel lintas rumah sakit, menyediakan antarmuka operasional cepat untuk Pasien (E-Pasien & APM) maupun Petugas Loket/TV, menyajikan riwayat dan laporan lengkap ber-*pagination* dan *multi-filter*, serta mengelola cetakan dokumen klinis.

| Langkah | Judul & Target Utama | Detail Fitur, Logika Operasional, & UX | Acuan SKPL & Tabel |
| :---: | :--- | :--- | :--- |
| **Langkah 1** *(S1)* | **Pilar Master Data, Multi-Config & Standar Pagination/Filtering** | • Membangun CRUD lengkap untuk `POLIKLINIK` (termasuk pengelompokan Zona 1 & 2, kode BPJS HFIS, `ihs_location_id`), `DOKTER` (kode HFIS, `ihs_practitioner_id`, SIP), `PENJAMIN` (aturan `batas_hari_daftar` 30/5 & flag VClaim), `LOKET_ADMISI` (zona & tipe loket), dan `SYSTEM_CONFIGS` (kop cetak RS, jam loket per hari).<br>• Membangun *Reusable Query Trait* untuk **Server-Side Pagination, Sorting, & Multi-Filter** (menggunakan *Query Builder* berparameter anti-SQL Injection) yang akan dipakai seragam di seluruh tabel master dan laporan.<br>• Membangun halaman Login UI dan manajemen akun `USERS`/`ROLES` (khusus role `ADMIN`). | **NFR-04, NFR-07**<br>Tabel: `POLIKLINIK`, `DOKTER`, `PENJAMIN`, `LOKET_ADMISI`, `SYSTEM_CONFIGS`, `USERS`. |
| **Langkah 2** *(S2)* | **Manajemen Pasien, Jadwal Dokter & Generator Kuota Harian** | • Membangun modul `PASIEN`: pencarian instan (<500 ms) via AJAX berdasarkan `No. RM`, `NIK`, `No. BPJS`, atau nama (memanfaatkan indeks PostgreSQL); form pendaftaran **Pasien Baru** oleh loket dengan generator `No. RM` berformat rapi dan dukungan `NIK = NULL` khusus darurat/bayi; UI pemicu *Merge Pasien* (memanggil endpoint Dev 1).<br>• Membangun manajemen `JADWAL_DOKTER` (validasi anti-bentrok jam praktik dokter yang sama di sesi Pagi/Sore, pengaturan `batas_tutup_menit`).<br>• Membangun fitur **Auto-Generator `KUOTA_HARIAN`** untuk periode H sampai H+30 dari template jadwal, plus kontrol admin untuk ubah status slot (`BUKA`/`TUTUP`/`CUTI`) tanpa merusak kuota yang sudah terpakai. | **FR-01, FR-02, NFR-02**<br>Tabel: `PASIEN`, `JADWAL_DOKTER`, `KUOTA_HARIAN`. |
| **Langkah 3** *(S3)* | **Modul Antrean Loket Admisi, Eskalasi BPJS & Display TV Lobi** | • Membangun alur `ANTREAN_LOKET`: tombol ambil tiket antrean loket sesuai zona/jenis (`BARU`, `ESKALASI`, `UMUM`, `PRIORITAS`) yang otomatis memanggil hook **Task ID 1**.<br>• Membangun meja kerja Petugas Admisi (`ADMISI`): tombol **Panggil**, **Panggil Ulang** (inkremen `jumlah_panggil`), **Lewati (`LEWAT`)**, dan **Selesai** — tombol Panggil memicu hook **Task ID 2** dan menautkan `antrean_loket_id` saat registrasi dibuat.<br>• Membangun layar **Display TV Ruang Tunggu** (menampilkan nomor aktif per loket/zona secara *real-time* via *polling/SSE* + audio *Text-to-Speech* panggilan) serta form **Loket Eskalasi** untuk menerbitkan SEP manual jika pasien gagal di APM. | **FR-01, FR-07, FR-08**<br>Tabel: `ANTREAN_LOKET`, `LOKET_ADMISI`, integrasi API Dev 1. |
| **Langkah 4** *(S4)* | **Antarmuka Multi-Channel: Portal E-Pasien & Kios APM 4-Langkah** | • Membangun **Portal E-Pasien** (Web/Mobile-responsive): alur pilih tanggal, zona/poli, dokter, sesi, dan penjamin (menampilkan sisa kuota *real-time*), menampilkan kartu digital berisi **QR Code `kode_booking`**, estimasi jam dilayani, halaman **Cek Status Reservasi**, dan tombol **Batalkan Reservasi** (memanggil API Dev 1).<br>• Membangun **Antarmuka Kios APM** memenuhi standar ketat **NFR-06**: layar sentuh kontras tinggi, tombol minimal `48x48 px`, bahasa sederhana, menyelesaikan *check-in* pasien lama **maksimal 4 langkah sentuh** (Pilih Check-in → Scan QR/Ketik BPJS → Konfirmasi Data → Cetak Antrean & SEP). Menangani pesan *fallback* jelas (`HTTP 202` / `422` / `409`) agar pasien tahu kapan harus ke loket eskalasi. | **FR-02, FR-04, FR-09, NFR-06**<br>Kanal: E-Pasien & APM (memanggil API Dev 1). |
| **Langkah 5** *(S5)* | **Pilar Riwayat, Laporan Terfilter, Dashboard Monitor & Cetak Opsional** | • Membangun **Riwayat & Laporan Harian**: tabel kunjungan harian, rekap kepatuhan waktu tunggu Task ID (selisih menit antar-Task), serta rekap per Poli, Dokter, Zona, Kanal (`EPASIEN`/`MJKN`/`APM`/`LOKET`), dan Penjamin — seluruhnya mendukung **Server-Side Pagination, Multi-Filter, & Export CSV/PDF**.<br>• Membangun **Dashboard Admin Monitoring**: tampilan penelusuran `AUDIT_LOGS` (diff `data_lama` vs `data_baru`) dan `BRIDGING_LOGS` lengkap dengan filter status (`PENDING`/`FAILED`) serta tombol **"Kirim Ulang (Retry)"** yang memanggil endpoint Dev 1.<br>• **Pilar Opsional (Perangkat Eksternal):** Template cetak CSS/ESC-POS **Thermal 58/80mm** (struk nomor antrean + QR), template cetak **A5/A4** (lembar resmi SEP BPJS dari JSON `payload_response_raw`), dan *keyboard-wedge listener* untuk **USB HID QR Scanner** di halaman APM. | **FR-06, FR-10, FR-12, Bagian 3.3A**<br>Tabel: Read-only `REGISTRASI_ANTREAN`, `SEP_BPJS`, `ANTROL_TASK_LOGS`, `BRIDGING_LOGS`, `AUDIT_LOGS`. |

---

## 6. Standar Teknis Lintas Sistem (Wajib Dipatuhi Kedua Peran)

### A. Standar Server-Side Pagination, Filtering, & Sorting
Seluruh daftar data (Master Pasien, Jadwal, Riwayat Kunjungan, Audit Logs, Bridging Logs) dilarang memuat seluruh baris sekaligus ke browser (*client-side dump*). Keduanya wajib memakai kontrak parameter dan respons seragam:
* **Parameter Query Standar:** `?page=1&per_page=20&search=...&sort_by=created_at&sort_dir=desc&tgl_mulai=...&tgl_selesai=...&poli_id=...&penjamin_id=...&status=...`
* **Keamanan Query:** Batas `per_page` dikunci maksimal `100` (mencegah *Denial of Service* via `per_page=999999`), kolom `sort_by` wajib melewati **whitelist array** (mencegah *SQL Injection* pada klausa `ORDER BY`), dan pencarian teks menggunakan *bound parameter* (`ILIKE` di PostgreSQL).
* **Format Envelope JSON:** Mengembalikan kunci `data` dan `meta` (`current_page`, `per_page`, `total_data`, `total_pages`, `has_next`, `has_prev`).

### B. Standar Keamanan Internasional (OWASP ASVS, ISO 27001, PMK 24/2022, & UU PDP)
* **Kerahasiaan & Kriptografi (OWASP A02 / NFR-03):** Kredensial BPJS (`cons_id`, `secret_key`, `user_key`), kredensial PostgreSQL, dan *encryption key* disimpan murni di `.env` (di-ignore Git); kata sandi pengguna di-hash dengan `PASSWORD_ARGON2ID`; seluruh koneksi eksternal wajib HTTPS TLS 1.2+.
* **Kontrol Akses Berlapis (OWASP A01 / NFR-04):** Validasi izin dilakukan di sisi server (Middleware RBAC), bukan hanya menyembunyikan tombol di frontend; cegah **IDOR** (*Insecure Direct Object Reference*) sehingga akun `PASIEN` tidak bisa melihat atau membatalkan `kode_booking` milik pasien lain hanya dengan menebak ID angka.
* **Integritas & Anti-Hapus (PMK 24/2022 & UU PDP):** Perintah `DELETE` permanen dilarang pada `PASIEN`, `REGISTRASI_ANTREAN`, `SEP_BPJS`, dan `AUDIT_LOGS`; gunakan mekanisme status `BATAL`/`MERGED` dan catat setiap akses/perubahan data pasien di `AUDIT_LOGS`.
* **Data Masking pada Log (UU PDP / FR-10):** Nomor NIK, nomor kartu BPJS, dan token otorisasi pada `BRIDGING_LOGS` wajib disamarkan sebagian (misal `340201******0004`) sebelum disimpan ke database.
* **Proteksi Input & Sesi (OWASP A03 & A07):** Gunakan *Prepared Statements* untuk seluruh SQL, *output escaping* (`esc()`) di seluruh view CI4 untuk mencegah XSS, aktifkan proteksi CSRF pada form web, dan terapkan *rate limiting* pada endpoint login serta pendaftaran publik.

---

## 7. Aturan Anti-Bentrok & Alur Sinkronisasi Tim 2 Orang

1. **Aturan Satu Pintu Tulis (*Single Write Authority*):** Dev 2 **tidak boleh** menulis query `UPDATE kuota_harian`, `INSERT registrasi_antrean`, atau `UPDATE status_antrean` secara langsung dari controller UI. Semua mutasi status dan kuota wajib memanggil **Service / API Endpoint** buatan Dev 1 agar *Row Locking*, validasi batas waktu, *Task ID*, dan *Audit Trail* selalu tereksekusi otomatis.
2. **Pemisahan Branch Git:** Kedua developer dilarang *push* langsung ke `main`. Setiap langkah dikerjakan di *feature branch* masing-masing (misal `feat/dev1-step1-migrations-auth` dan `feat/dev2-step1-master-crud`), lalu digabung ke `develop` melalui **Pull Request** yang saling di-review di akhir tiap siklus (S1–S5).
3. **Jadwal Uji Integrasi Per Siklus (Sebab-Akibat Terjaga):**
   * **Akhir S1:** Migrasi 17 tabel jalan bersih di PostgreSQL lokal kedua laptop, Login RBAC bekerja, CRUD Master Data & Pagination bisa diakses `ADMIN`.
   * **Akhir S2:** Kuota harian berhasil di-generate oleh modul Dev 2, lalu diuji reservasi dari Postman/API Dev 1 (kuota berkurang atomik, batas H-30/H-5 & tutup 60 menit tervalidasi).
   * **Akhir S3:** Alur Loket (ambil tiket → panggil TV → daftar pasien baru) dan alur pembatalan/restorasi kuota berjalan mulus tanpa error status.
   * **Akhir S4:** Uji *End-to-End* E-Pasien → Kios APM 4-langkah → Cek VClaim & Terbit SEP (mode *sandbox/mock*) → Task ID 3 tercatat di `ANTROL_TASK_LOGS` (**TC-02, TC-03, TC-06**).
   * **Akhir S5:** Uji *Load Test* 100 request paralel (**TC-01**), simulasi BPJS *timeout* (**TC-04**), uji batal + Task 99 (**TC-05**), cek laporan ber-pagination, dan tes cetak struk Thermal/SEP A5.
