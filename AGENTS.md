---
description: Aturan Arsitektur, Bisnis, Keamanan, Standar Teknis, dan Pembagian Tim SIMRS-REG (Modul Pendaftaran Pasien Multi-Channel & Manajemen Antrean - Titik 1)
---

# Project Rules: SIMRS-REG (Titik 1 — Pendaftaran Multi-Channel & Antrean)

Seluruh pengembangan pada repository ini (`CodeIgniter 4` + `PostgreSQL`) wajib mematuhi aturan berikut sebagai satu sumber kebenaran arsitektur, logika bisnis, keamanan, dan kolaborasi tim 2 developer.

---

## 1. Posisi Kritis & Identitas Fundamental
- Modul ini adalah **pintu gerbang tunggal (*entry point*)** layanan rawat jalan yang menerbitkan dua identitas fundamental:
  - **`No. RM`**: identitas permanen pasien seumur hidup.
  - **`No. Rawat`**: identitas unik untuk satu episode kedatangan berobat.
- Integritas data pendaftaran, kuota, rujukan BPJS, SEP, dan *timestamp* layanan wajib dijaga ketat karena menjadi hulu bagi Poliklinik (RME/SOAP), Penunjang, Farmasi, Kasir, dan Klaim INA-CBGs.

---

## 2. Aturan Operasional & Bisnis (Wajib Diterapkan di Backend)

### A. Multi-Channel, Zona Layanan, & Batas Hari
- **Batas hari pendaftaran:**
  - **BPJS Kesehatan** (diutamakan via Mobile JKN / E-Pasien): maksimal **H-30** sebelum tanggal periksa.
  - **Umum / Asuransi Lain** (via portal web E-Pasien / APM): maksimal **H-5** sebelum tanggal periksa.
  - Nilai batas hari diambil dinamis dari tabel `PENJAMIN` (`batas_hari_daftar`).
- **Sesi & Zona Layanan:**
  - Layanan terbagi menjadi **Klinik Pagi** dan **Klinik Sore**.
  - Pengelompokan **Zona Layanan**:
    - **Zona 1:** Mata, THT, Saraf, Gigi, Kebidanan, Onkologi.
    - **Zona 2:** Penyakit Dalam, Paru, Jantung.
- **Pasien Baru (belum memiliki `No. RM`):**
  - Wajib melapor ke loket pendaftaran sesuai zona membawa KTP pada jam operasional loket (Senin–Rabu 07.00–11.30 WIB, Kamis & Sabtu 07.00–11.00 WIB, Jumat 07.00–10.00 WIB; dikonfigurasi di `SYSTEM_CONFIGS`).
  - `NIK` pada tabel `PASIEN` wajib **nullable** untuk mengakomodasi pasien darurat/IGD atau bayi.

### B. Check-in Mandiri, Cut-off H-0, & Pembatalan
- **Check-in Mandiri (APM):** Pasien lama yang sudah mendaftar daring cukup melakukan *check-in* di mesin APM pada hari-H; khusus BPJS langsung cek kepesertaan/rujukan dan cetak **SEP** tanpa antre loket manual.
- **Cut-off Hari-H:** Pendaftaran pada hari-H (`H-0`) otomatis ditutup maksimal **60 menit (1 jam)** sebelum `jam_selesai` praktik dokter (mengacu pada `batas_tutup_menit` di `JADWAL_DOKTER`).
- **Aturan Kunjungan Ganda:** Maksimal 1 kunjungan aktif per poli per hari per pasien (dikunci juga dengan *Partial Unique Index* `WHERE status_antrean != 'BATAL'`).
- **Pembatalan:** Pasien/petugas dapat membatalkan reservasi; sistem dilarang melakukan `DELETE` fisik—wajib mengubah status menjadi `BATAL` dengan `alasan_batal` wajib, mengembalikan kuota (`kuota_terpakai - 1`) secara atomik, dan mengirim **Task ID 99** ke Antrol.

### C. Interoperabilitas BPJS (VClaim V2 & Antrol V2)
- **Kriptografi & Header API BPJS:**
  - Wajib menggunakan header `X-cons-id`, `X-timestamp` (UTC), `X-signature` (`HMAC-SHA256`), dan `user_key` dari `.env`.
  - Respons terenkripsi wajib didekripsi dengan **AES-256-CBC** (key `SHA256(consId + secretKey + tStamp)`, IV 16 byte pertama) lalu didekompresi dengan **LZ-String**.
- **Urutan Ketat Task ID Antrol:**
  - Seluruh perpindahan tahap dikirim ke `ANTROL_TASK_LOGS` secara berurutan dengan `waktu_ms` (milidetik) yang **selalu naik positif** dan anti-duplikat (`UNIQUE(registrasi_id, task_id)`).
  - **Pasien Baru / Jalur Loket:** wajib melewati **Task ID 1** (ambil tiket loket) → **Task ID 2** (panggil admisi) → **Task ID 3** (selesai admisi / menuju poli). Sistem wajib **menolak** pengiriman Task 3 jika pasien baru belum memiliki Task 1 & 2.
  - **Pasien Lama (Check-in Mandiri APM):** langsung memulai dari **Task ID 3** (dilanjutkan 4–7 oleh poli/farmasi, atau **Task ID 99** jika batal).

---

## 3. Arsitektur 2 Subsistem & Aturan Anti-Bentrok (*Single Write Authority*)

Sistem dibangun di atas **1 Basis Data PostgreSQL (17 Tabel, 154 Atribut, 19 FK `R1`–`R19`, 3 Unique Composite Index termasuk Partial Unique Index, dan 1 Performance Index)** yang dibagi menjadi 2 subsistem:

1. **Subsistem A — Developer 1 (Core Engine, Security & Bridging):**
   - Menguasai seluruh logika auth/RBAC, *Audit Trail*, *Atomic Row Locking* (`SELECT ... FOR UPDATE` pada `kuota_harian`), *State Machine* kunjungan, pembatalan atomik, *Merge Pasien* (`merged_to_id`), kriptografi & bridging BPJS (VClaim/Antrol), *Sequencer Task ID*, SATUSEHAT (`ihs_patient_id`), serta *fault tolerance* (`PENDING_BRIDGING` + worker `php spark bridging:retry`).
2. **Subsistem B — Developer 2 (Master Data, Front-Office Ops, Multi-Channel UI & Reporting):**
   - Menguasai CRUD Master Data (`POLIKLINIK`, `DOKTER`, `PENJAMIN`, `LOKET_ADMISI`, `SYSTEM_CONFIGS`, `USERS`), manajemen `PASIEN` (pencarian <500 ms), `JADWAL_DOKTER`, auto-generator `KUOTA_HARIAN` (H s.d. H+30), operasional `ANTREAN_LOKET` & Display TV Lobi, Portal E-Pasien, Kios APM (standar **NFR-06**: tombol minimal `48x48 px`, kontras tinggi, maks **4 langkah sentuh** untuk check-in), laporan & dashboard monitoring (query *read-only* + server-side pagination), serta cetak opsional (Thermal 58/80mm ESC-POS, SEP A5/A4, USB HID QR Scanner).

### Aturan Wajib Batas Kode (Single Write Authority)
- **DILARANG keras** menulis query `UPDATE kuota_harian`, `INSERT registrasi_antrean`, atau `UPDATE status_antrean` langsung dari controller UI / Subsistem B.
- Seluruh mutasi transaksi, kuota, dan status kunjungan **wajib** melalui Service / REST API Endpoint resmi Subsistem A (mengembalikan status HTTP standar: `201 Created`, `202 Accepted` untuk `PENDING_BRIDGING`, `409 Conflict` jika kuota penuh/bentrok, `422 Unprocessable Entity` untuk pelanggaran validasi bisnis).
- **Concurrency & Anti-Deadlock:**
  - `RegistrationService::createBooking()` wajib memakai transaksi DB (`BEGIN` ... `COMMIT`/`ROLLBACK`) dengan `SELECT ... FOR UPDATE` pada baris `kuota_harian`.
  - `cancelBooking()` wajib mengunci baris `registrasi_antrean` dan `kuota_harian` dalam **urutan kunci yang konsisten**.
- **State Machine Kunjungan (`VisitStateMachine`):**
  - Transisi sah: `BOOKED` → `CHECKED_IN` / `PENDING_BRIDGING` → `DIPANGGIL` → `SELESAI`, atau `BOOKED`/`CHECKED_IN` → `BATAL`. Dilarang melompati transisi status secara langsung.
- **Fault Tolerance BPJS:**
  - Jika HTTP ke BPJS timeout (>10 detik) atau *5xx*, transaksi lokal **tidak boleh dibatalkan**; set status `PENDING_BRIDGING` (`HTTP 202`), rekam error ter-masking di `BRIDGING_LOGS` (`status_retry='PENDING'`), dan tangani ulang via worker `php spark bridging:retry` dengan *exponential backoff* hingga batas maksimal (`EXHAUSTED`).

---

## 4. Standar Teknis Lintas Sistem (Wajib untuk Dev 1 & Dev 2)

### A. Server-Side Pagination, Filtering, & Sorting
- Seluruh daftar data (Pasien, Jadwal, Riwayat, `AUDIT_LOGS`, `BRIDGING_LOGS`, Master Data) **dilarang** melakukan *dump* seluruh baris ke browser.
- Gunakan *Reusable Query Trait* dan kontrak seragam:
  - **Query Params:** `?page=1&per_page=20&search=...&sort_by=created_at&sort_dir=desc&tgl_mulai=...&tgl_selesai=...&poli_id=...&penjamin_id=...&status=...`
  - **Proteksi Query:** `per_page` dibatasi maksimal `100` (anti-DoS); `sort_by` wajib melewati **whitelist array** (anti-SQLi pada `ORDER BY`); pencarian teks memakai bound parameter (`ILIKE` di PostgreSQL).
  - **Format JSON Envelope:** kembalikan kunci `data` dan `meta` (`current_page`, `per_page`, `total_data`, `total_pages`, `has_next`, `has_prev`).

### B. Keamanan Internasional (OWASP ASVS, ISO 27001, PMK 24/2022, UU PDP)
- **Kredensial & Kriptografi (OWASP A02 / NFR-03):** Semua rahasia (DB, `encryption.key`, `cons_id`, `secret_key`, `user_key`) wajib di `.env` dan di-ignore Git. Password user wajib di-hash dengan **`PASSWORD_ARGON2ID`** (atau Bcrypt sesuai kebijakan auth). Koneksi eksternal wajib HTTPS TLS 1.2+.
- **Kontrol Akses & Anti-IDOR (OWASP A01 / NFR-04):** Penegakan izin dilakukan di sisi server lewat Middleware RBAC untuk 4 peran (`ADMIN`, `ADMISI`, `APM_KIOSK`, `PASIEN`). Wajib cegah **IDOR** (akun `PASIEN` hanya boleh mengakses/membatalkan registrasi miliknya sendiri).
- **Anti-Hapus & Audit Trail Permanen (PMK 24/2022 & UU PDP):** Dilarang melakukan `DELETE` fisik pada `PASIEN`, `REGISTRASI_ANTREAN`, `SEP_BPJS`, dan `AUDIT_LOGS`. Gunakan status `BATAL`/`MERGED`. `AuditTrailService` bersifat *append-only* dan mencatat `user_id`, `aksi`, `data_lama`, `data_baru` (`JSONB`), serta `ip_address`.
- **Data Masking pada Log (UU PDP / FR-10):** Nomor NIK, nomor kartu BPJS, dan token otorisasi pada `BRIDGING_LOGS` dan `AUDIT_LOGS` wajib disamarkan sebagian (contoh: `340201******0004`) sebelum disimpan.
- **Proteksi Input & Sesi (OWASP A03 & A07):** Gunakan *Prepared Statements* / Query Builder berparameter, *output escaping* (`esc()`) di semua view CI4, CSRF protection untuk form web, session/JWT timeout, serta *rate limiting* pada login dan endpoint publik.

---

## 5. Peta Jalan 5 Siklus Sinkronisasi (S1–S5) & Git Workflow

- **Aturan Git:**
  - Dilarang `push` langsung ke `main`.
  - Gunakan *feature branch* per langkah (contoh: `feat/dev1-step1-migrations-auth`, `feat/dev2-step1-master-crud`) dan gabung ke `develop` via Pull Request yang saling di-review di akhir tiap siklus.
- **Urutan Siklus & Gate Verifikasi:**
  - **S1:** Migrasi penuh 17 tabel PostgreSQL + Auth/RBAC + Audit Trail (Dev 1) | CRUD Master Data + Multi-Config + Reusable Pagination Trait + UI Login/Users (Dev 2).
  - **S2:** Engine Reservasi `createBooking()` + Row Locking `FOR UPDATE` + validasi H-30/H-5 & cut-off 60 menit (Dev 1) | Manajemen Pasien (<500 ms, NIK nullable, Merge UI), Jadwal anti-bentrok, Auto-Generator `KUOTA_HARIAN` H..H+30 (Dev 2).
  - **S3:** `VisitStateMachine` + `cancelBooking()` atomik + `mergePatient()` (Dev 1) | Modul `ANTREAN_LOKET` (Task 1 & 2), Display TV + TTS, Loket Eskalasi SEP (Dev 2).
  - **S4:** `BpjsCryptoHelper`, `VClaimService` (`RUJUKAN_BPJS`, `SEP_BPJS`), `AntrolTaskService` sequencer, SATUSEHAT sync (Dev 1) | Portal E-Pasien + Cek/Batal + Kios APM maks 4 langkah sentuh NFR-06 (Dev 2).
  - **S5:** `PENDING_BRIDGING` fallback, CLI `php spark bridging:retry`, Load Test **TC-01** (100 request paralel pada 1 slot → tepat 1 `HTTP 201` & 99 `HTTP 409`), uji **TC-01 s.d. TC-06**, audit OWASP (Dev 1) | Riwayat & Laporan ber-pagination + Export CSV/PDF, Dashboard Monitor `AUDIT_LOGS` & `BRIDGING_LOGS` + tombol Retry, Template Cetak Thermal 58/80mm & SEP A5/A4 + USB HID QR (Dev 2).

Dokumen lengkap beserta diagram arsitektur dan rincian SKPL tersimpan di [docs/arsitektur-aturan-simrs-reg.md](docs/arsitektur-aturan-simrs-reg.md).
