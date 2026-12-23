# Architectural Scope & Industry Compliance Brief — SIMRS Titik 1

## 1. Posisi Sistem (SIMRS FKRTL vs SIMPUS FKTP)
Sistem ini dirancang 100% untuk **Rumah Sakit Rujukan (SIMRS / FKRTL)**:
- Bridging **BPJS VClaim V2** (validasi rujukan masuk, penerbitan SEP `jnsPelayanan = '2'`, biometrik FRISTA) dan **Antrean RS V2** (Task ID 1–7, 99 + WS RS Mobile JKN `/api/ws-bpjs/*`).
- Poliklinik Spesialis berbasis **Zona 1 & Zona 2**, **Sesi Pagi/Sore**, kuota atomik per dokter (`SELECT ... FOR UPDATE`), antrean loket prioritas (`FOR UPDATE SKIP LOCKED`), serta **Kios APM 4-Langkah**.

## 2. Klarifikasi Kasus Darurat IGD (`nik = NULL` & `mergePatient()`)
Dukungan `nik = NULL` dan penggabungan No. RM (`POST /api/v1/patients/merge`) pada Modul Titik 1 adalah fondasi **Master Patient Index (MPI)** agar data induk pasien siap menerima profil pasien darurat/bayi tanpa KTP dan menggabungkannya tanpa `DELETE` (PMK 24/2022). Transaksi pelayanan IGD 24 jam (Triage Merah/Kuning/Hijau tanpa kuota & cut-off) adalah ruang lingkup **Modul IGD (Titik 2B)**.

## 3. Batas Scope & Kontrak Handoff ke Unit Hilir
- **Di luar scope Titik 1:** Triage IGD, Manajemen Bed Rawat Inap (SPRI), RME/SOAP Poliklinik, Lab/Radiologi, Farmasi, dan Billing INA-CBGs.
- **Keluaran terjamin dari Titik 1 ke Unit Hilir:** Identitas konsisten (`no_rm`, `no_rawat`, `no_sep`, `ihs_patient_id`) + timeline waktu tunggu sah (`Task ID 1–3` / `99`) dengan 0% double booking dan masking UU PDP.
