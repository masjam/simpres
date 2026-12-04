# Rencana Arsitektur & Implementasi: Aplikasi Presensi Siswa SD

Dokumen ini disusun berdasarkan [PRD.md](file:///h:/laragon/www/sim/docs/PRD.md) dan aturan proyek pada [AGENTS.md](file:///h:/laragon/www/sim/AGENTS.md). Belum ada kode aplikasi yang ditulis; dokumen ini menunggu persetujuan akhir sebelum masuk ke Fase 0.

---

## 1. Keputusan Aturan Sekolah & Arsitektur Data

### A. Aturan Presensi, Tap Log & Sinkronisasi Jam
1. **Pemisahan `tap_logs` dan `attendances`**:
   - Setiap tap kartu di kiosk dicatat apa adanya di tabel `tap_logs` (`uuid` unik per tap, `student_id` nullable, `uid`, `tapped_at`, `received_at` waktu server, `clock_offset_seconds`, `is_suspicious_time`, `kiosk_device_id`, `photo_path`, `result`).
   - Kiosk menyinkronkan selisih jam dengan server melalui `/api/kiosk/bootstrap`. Jika `tapped_at` menyimpang jauh dari `received_at` saat online, berada di masa depan, atau selisih jam perangkat melewati ambang batas wajar, `tap_logs.is_suspicious_time` ditandai `true` untuk ditinjau staf.
   - Tabel `attendances` memiliki constraint unik `(student_id, date)` dan **dihitung/diagregasi dari `tap_logs`** berdasarkan urutan kronologis `tapped_at ASC`.
2. **Kunci terpisah & penanganan tap offline (out-of-order / pasca-Alpa)**:
   - `attendances` memakai **3 kunci terpisah**: `is_status_locked`, `is_check_in_locked`, dan `is_check_out_locked` (menggantikan `is_manual_locked` tunggal). Contoh: jika guru piket hanya mengunci jam masuk manual (`is_check_in_locked = true`), tap pulang siswa tetap dapat mengisi `check_out_at`.
   - **Tap offline tidak berurutan**: Rekalkulasi mengurutkan seluruh `tap_logs` hari itu berdasarkan `tapped_at ASC`, sehingga tap pagi yang tersinkronisasi belakangan tetap menjadi `check_in_at`.
   - **Tap offline datang setelah job `Alpa`**: Jika `attendances` berstatus `Alpa` dari job (`source = 'job'`) dan `is_status_locked = false`, rekalkulasi `tap_logs` otomatis memperbarui status menjadi `Hadir`/`Terlambat` serta mengevaluasi ulang pembinaan.
   - **Koreksi manual tidak boleh tertimpa**: Kolom yang sudah dikunci (`is_status_locked`, `is_check_in_locked`, atau `is_check_out_locked`) **tidak pernah ditimpa** oleh sinkronisasi tap offline maupun job `Alpa`. `tap_logs` tetap tersimpan sebagai bukti log.
3. **Batas jam Alpa otomatis & status tampilan "Belum hadir"**:
   - Sebelum siswa tap dan sebelum job `Alpa` berjalan, antarmuka menampilkan status virtual **"Belum hadir"** (tidak disimpan ke DB).
   - Siswa tanpa tap dan tanpa keterangan `Sakit`/`Izin` otomatis ditandai `Alpa` oleh job terjadwal **120 menit setelah jadwal pulang kelasnya**.
4. **Batas jam tap masuk & tap pertama di jendela pulang**:
   - Tap melewati jam masuk tetap diterima dan dicatat sebagai `Terlambat`.
   - **Tap pertama yang terjadi `>= check_out_start`** (jendela pulang sudah dibuka) dicatat sebagai **tap pulang** (`check_out_at`) dengan status **`Hadir` sementara** (tidak diubah oleh job `Alpa`), serta penanda `not_checked_in = true` dan `not_checked_in_status = 'pending'` (**Tidak Tap Masuk — Perlu Konfirmasi**). Jika **ditolak** (`rejected`) oleh Wali Kelas/Guru Piket, `check_out_at` dikosongkan dan staf **wajib menentukan status akhir beserta alasan**.
5. **Double tap, tap pulang, dan konfirmasi pulang cepat**:
   - Tap berulang dalam selisih **< 30 menit** dari tap pertama diabaikan (`ignored_double_tap` di `tap_logs`).
   - Tap dengan selisih **≥ 30 menit** dari tap pertama **dan `>= check_out_start`** dicatat sebagai **tap pulang**; jika berulang, sistem mengambil waktu dan foto **tap pulang terakhir** dan **menghapus status pulang cepat `pending`** jika sebelumnya sempat tap pulang cepat.
   - Tap dengan selisih **≥ 30 menit** dari tap pertama **tetapi `< check_out_start`** ditandai `early_leave = true` dengan `early_leave_status = 'pending'` (**Perlu Konfirmasi Pulang Cepat**). Jika **ditolak** (`rejected`) oleh Wali Kelas/Guru Piket, `check_out_at` pada `attendances` **dikosongkan (`null`)**, sedangkan `tap_logs` tetap tersimpan.
6. **Konflik Sakit/Izin saat tap**: Jika siswa sudah tercatat `Sakit`/`Izin` lalu melakukan tap di kiosk, `tap_logs` dicatat (`conflict_excused`), kiosk menampilkan **peringatan (warning)** agar menghubungi wali kelas/guru piket, dan `attendances` tidak tertimpa otomatis.
7. **Jadwal khusus, hari Sabtu & hari libur**:
   - Prioritas jadwal: `holidays` → `special_schedules` (per tanggal tertentu) → `attendance_schedules` (per `day_of_week` & `grade_level`). `holidays.grade_level` bersifat nullable (`null` = berlaku untuk semua tingkat).
   - Jadwal khusus boleh mengatur jam pada hari libur, dengan tetap `counts_toward_attendance = false`.
   - **Hari libur/Sabtu tanpa jadwal khusus**: tap tetap diterima (`counts_toward_attendance = false`); tap pertama = `check_in_at`, tap terakhir ≥ 30 menit = `check_out_at`, **tanpa** status `Terlambat`, **tanpa** `Alpa`, dan **tanpa** pembinaan.

### B. Pembinaan (Guru Piket) & BK
8. **Alasan terlambat & pengecualian**:
   - Alasan terlambat disimpan di `attendances` (`late_reason_type`: `Bangun kesiangan`, `Kendaraan macet`, `Alasan lain` + `late_reason_note`).
   - Pengecualian terlambat dicatat pada `attendances` beserta konfirmator dan waktunya (`late_excused`, `late_excused_by`, `late_excused_at`, `late_excused_reason`).
9. **Idempotensi, pembatalan & reaktivasi pembinaan otomatis**:
   - Pembinaan otomatis bersifat idempoten dengan constraint unik `(attendance_id, coaching_type_id)` pada `coachings`.
   - Jika hasil rekalkulasi atau koreksi membuat status `attendances` **tidak lagi `Terlambat`** (atau `late_excused = true`), pembinaan otomatis terkait diubah menjadi `dibatalkan` (`cancelled`), **kecuali** yang sudah berstatus `selesai` (`completed`).
   - Sebaliknya, jika pembinaan yang berstatus `dibatalkan` (`cancelled`) kembali memenuhi syarat karena status `attendances` berubah kembali menjadi `Terlambat` (dan tidak `late_excused`), pembinaan tersebut **diaktifkan kembali menjadi `menunggu` (`pending`)**.
   - Guru Piket memantau pantauan harian (`/picket/today`) menggunakan **polling berkala** sampai Laravel Reverb dipasang pada Fase 5.

### C. Kartu RFID, Kiosk & Privasi Data
10. **Format UID RFID**: **10 digit** (125 kHz); validasi panjang/format dan mempertahankan *leading zero*.
11. **Penggantian kartu hilang**: Menonaktifkan kartu sebelumnya; kartu lama dapat diaktifkan kembali atau dihapus, maksimal **1 kartu aktif** per siswa.
12. **Masa simpan foto**: Default **45 hari** (dapat diatur admin).

### D. Laporan & Tata Letak PDF Bulanan A4/F4
13. **Periode & tampilan laporan**: Laporan harian (pilih tanggal) dan bulanan (matriks siswa × tanggal dengan **blok kolom berwarna untuk hari libur / Sabtu**).
14. **Tata letak PDF bulanan A4/F4**: Orientasi **Lanskap**, default **A4** + opsi **F4 (215 × 330 mm)**, margin 8–10 mm, font 7–8 pt, sel jam 2 baris ringkas, `thead` berulang tiap halaman (`display: table-header-group`), kop sekolah di halaman 1, dan blok tanda tangan Wali Kelas & KS (`break-inside: avoid`).

### E. Orang Tua (Satu Akun per Keluarga) & Penjemputan
15. **Aktivasi, Login, Tautkan Anak Kedua, Reset PIN & Penguncian**:
    - **Satu akun per keluarga** (`users` dengan `email` nullable, `pin_hash`, `pin_failed_attempts`, `pin_locked_until`, `activated_at`).
    - **Aktivasi**: Input **NIS + tanggal lahir anak pertama + kode aktivasi sekali pakai dari sekolah** → validasi → kode langsung hangus (`activation_code_hash = null`) → **wajib membuat PIN** (6 digit). **Anak yang sudah tertaut** ke akun keluarga tidak dapat membuat akun keluarga kedua.
    - **Login harian**: Menggunakan **NIS salah satu anak yang tertaut + PIN**.
    - **Penguncian**: Gagal PIN **5 kali** berturut-turut mengunci akun sementara (**15 menit**) dan mencatat waktu kunci.
    - **Menautkan anak kedua/berikutnya**: Dari halaman orang tua (`/my-children/link`), masukkan **NIS + tanggal lahir anak berikutnya + kode aktivasi sekali pakai anak tersebut** untuk menambah relasi ke `parent_student` tanpa membuat akun baru.
    - **Reset PIN**: Dilakukan oleh Admin (`/admin/parents/{user}/reset-pin`) yang menerbitkan kode aktivasi/reset sekali pakai baru agar orang tua mengatur ulang PIN.
16. **Aturan penjemputan (Fase Akhir)**: Tombol *"Saya sudah di sekolah"* terpisah per anak, aktif 30 menit sebelum jam pulang, jeda anti-spam 15 menit per anak, panggilan kiosk cukup **nama panggilan + kelasnya** (mis. *"Afnan 3C"*).

---

## 2. Entity Relationship Diagram (ERD)

Seluruh nama tabel dan kolom menggunakan bahasa Inggris (`AGENTS.md`), sedangkan label UI menggunakan bahasa Indonesia.

```mermaid
erDiagram
    users ||--o{ model_has_roles : "has"
    roles ||--o{ model_has_roles : "assigned_to"
    users ||--o{ parent_student : "parent_of"
    students ||--o{ parent_student : "child_of"
    users ||--o{ classrooms : "homeroom_teacher"
    users ||--o{ teacher_classroom_assignments : "assigned"
    classrooms ||--o{ teacher_classroom_assignments : "has_teacher"

    academic_years ||--o{ semesters : "has"
    academic_years ||--o{ classrooms : "contains"
    academic_years ||--o{ student_enrollments : "tracks"
    classrooms ||--o{ student_enrollments : "enrolls"
    students ||--o{ student_enrollments : "enrolled_in"

    students ||--o{ rfid_cards : "owns"
    students ||--o{ tap_logs : "taps"
    kiosk_devices ||--o{ tap_logs : "receives"
    students ||--o{ attendances : "has_daily"
    classrooms ||--o{ attendances : "snapshot_class"
    users ||--o{ attendances : "recorded_or_confirmed_by"

    coaching_types ||--o{ coaching_rules : "triggers"
    coaching_types ||--o{ coachings : "categorizes"
    students ||--o{ coachings : "receives"
    attendances ||--o{ coachings : "causes"
    users ||--o{ coachings : "handled_by"

    students ||--o{ counseling_notes : "subject_of"
    coachings ||--o{ counseling_notes : "referenced_in"
    users ||--o{ counseling_notes : "written_by"

    students ||--o{ pickup_requests : "picked_up"
    users ||--o{ pickup_requests : "requested_or_confirmed"

    users {
        bigint id PK
        varchar name
        varchar email UK "nullable"
        varchar phone
        varchar password "nullable"
        varchar pin_hash "nullable"
        tinyint pin_failed_attempts
        timestamp pin_locked_until "nullable"
        timestamp activated_at "nullable"
        text two_factor_secret
        boolean is_active
        timestamp created_at
    }

    roles {
        bigint id PK
        varchar name UK
        varchar guard_name
    }

    academic_years {
        bigint id PK
        varchar name
        date start_date
        date end_date
        boolean is_active
    }

    semesters {
        bigint id PK
        bigint academic_year_id FK
        tinyint number
        date start_date
        date end_date
        boolean is_active
    }

    classrooms {
        bigint id PK
        bigint academic_year_id FK
        tinyint grade_level
        varchar name
        bigint homeroom_teacher_id FK
    }

    students {
        bigint id PK
        varchar nis UK
        varchar nisn
        varchar name
        varchar nickname
        varchar pronunciation_name
        date birth_date
        varchar gender
        varchar photo_path
        varchar activation_code_hash "nullable"
        timestamp activation_code_expires_at "nullable"
        varchar status
        timestamp created_at
    }

    student_enrollments {
        bigint id PK
        bigint student_id FK
        bigint classroom_id FK
        bigint academic_year_id FK
        boolean is_active
    }

    parent_student {
        bigint id PK
        bigint user_id FK
        bigint student_id FK
        varchar relationship
    }

    teacher_classroom_assignments {
        bigint id PK
        bigint user_id FK
        bigint classroom_id FK
    }

    rfid_cards {
        bigint id PK
        varchar uid UK
        bigint student_id FK
        varchar status
        timestamp issued_at
        timestamp deactivated_at
    }

    kiosk_devices {
        bigint id PK
        varchar name
        varchar location
        varchar token_hash UK
        boolean is_active
        timestamp last_seen_at
        timestamp revoked_at
    }

    attendance_schedules {
        bigint id PK
        tinyint day_of_week
        tinyint grade_level
        time check_in_start
        time on_time_until
        int late_tolerance_minutes
        time check_out_start
        time check_out_end
        boolean is_active
    }

    special_schedules {
        bigint id PK
        date date
        tinyint grade_level "nullable"
        varchar name
        time check_in_start
        time on_time_until
        int late_tolerance_minutes
        time check_out_start
        time check_out_end
        boolean is_active
    }

    holidays {
        bigint id PK
        date date
        varchar name
        tinyint grade_level "nullable (null = semua tingkat)"
        varchar notes
    }

    tap_logs {
        bigint id PK
        char uuid UK
        bigint student_id FK "nullable"
        varchar uid
        timestamp tapped_at
        timestamp received_at
        int clock_offset_seconds "nullable"
        boolean is_suspicious_time
        bigint kiosk_device_id FK
        varchar photo_path "nullable"
        varchar result
    }

    attendances {
        bigint id PK
        bigint student_id FK "UK(student_id, date)"
        bigint classroom_id FK
        date date "UK(student_id, date)"
        varchar status
        timestamp check_in_at
        timestamp check_out_at
        int late_minutes
        varchar late_reason_type "nullable"
        text late_reason_note "nullable"
        boolean late_excused
        bigint late_excused_by FK "nullable"
        timestamp late_excused_at "nullable"
        text late_excused_reason "nullable"
        boolean not_checked_out
        boolean not_checked_in
        varchar not_checked_in_status "nullable"
        bigint not_checked_in_confirmed_by FK "nullable"
        timestamp not_checked_in_confirmed_at "nullable"
        boolean early_leave
        varchar early_leave_status "nullable"
        bigint early_leave_confirmed_by FK "nullable"
        timestamp early_leave_confirmed_at "nullable"
        text early_leave_note "nullable"
        boolean counts_toward_attendance
        boolean is_status_locked
        boolean is_check_in_locked
        boolean is_check_out_locked
        varchar check_in_photo_path
        varchar check_out_photo_path
        varchar source
        text notes
        varchar attachment_path
        bigint recorded_by FK
    }

    coaching_types {
        bigint id PK
        varchar name
        text description
        boolean is_active
    }

    coaching_rules {
        bigint id PK
        bigint coaching_type_id FK
        varchar trigger_type
        int threshold_count
        int period_days
        boolean is_active
    }

    coachings {
        bigint id PK
        bigint student_id FK
        bigint attendance_id FK "UK(attendance_id, coaching_type_id)"
        bigint coaching_type_id FK "UK(attendance_id, coaching_type_id)"
        date scheduled_date
        varchar status
        text notes
        bigint handled_by FK
        timestamp completed_at
    }

    counseling_notes {
        bigint id PK
        bigint student_id FK
        bigint coaching_id FK
        bigint counselor_id FK
        text note
        timestamp followed_up_at
    }

    pickup_requests {
        bigint id PK
        bigint student_id FK
        bigint parent_id FK
        varchar status
        timestamp requested_at
        timestamp called_at
        timestamp picked_up_at
        bigint confirmed_by FK
    }

    settings {
        bigint id PK
        varchar key UK
        text value
    }
```

> [!NOTE]
> Tabel `activity_log` dikelola oleh `spatie/laravel-activitylog` untuk mencatat setiap perubahan presensi, data siswa, dan kartu RFID (siapa, kapan, nilai lama, nilai baru, serta alasan perubahan).

---

## 3. Struktur Folder

Mengikuti konvensi **Laravel 13 + Vue 3 Starter Kit (Composition API, TypeScript, Inertia 3, Tailwind CSS 4, shadcn-vue)** dan aturan arsitektur tipis pada `AGENTS.md`:

```text
sim/
├── app/
│   ├── Actions/                      # Logika bisnis tunggal per aksi
│   │   ├── Attendance/
│   │   │   ├── ConfirmEarlyLeaveAction.php
│   │   │   ├── ConfirmNotCheckedInAction.php
│   │   │   ├── CorrectAttendanceAction.php
│   │   │   ├── ExcuseLateAttendanceAction.php
│   │   │   ├── RecalculateDailyAttendanceAction.php
│   │   │   ├── RecordExcusedAbsenceAction.php
│   │   │   └── RecordManualAttendanceAction.php
│   │   ├── Coaching/
│   │   │   ├── CancelOrSyncCoachingAction.php
│   │   │   ├── CreateManualCoachingAction.php
│   │   │   ├── EvaluateCoachingTriggerAction.php
│   │   │   └── UpdateCoachingStatusAction.php
│   │   ├── Kiosk/
│   │   │   ├── PairKioskDeviceAction.php
│   │   │   ├── ProcessRfidTapAction.php
│   │   │   ├── StoreAttendancePhotoAction.php
│   │   │   └── SyncOfflineTapsAction.php
│   │   ├── ParentAuth/
│   │   │   ├── ActivateParentAccountAction.php
│   │   │   ├── AuthenticateParentWithPinAction.php
│   │   │   ├── LinkAdditionalChildAction.php
│   │   │   └── ResetParentPinAction.php
│   │   ├── Pickup/
│   │   │   ├── RequestStudentPickupAction.php
│   │   │   └── ConfirmStudentPickedUpAction.php
│   │   └── Student/
│   │       ├── ImportStudentsAction.php
│   │       ├── BulkAssignRfidCardsAction.php
│   │       └── PromoteStudentsAction.php
│   ├── Enums/                        # Status berbasis PHP Enum
│   │   ├── AttendanceSource.php
│   │   ├── AttendanceStatus.php      # present, late, sick, excused, absent (+ display: Belum hadir)
│   │   ├── CoachingStatus.php        # pending, completed, absent, cancelled
│   │   ├── ConfirmationStatus.php    # pending, confirmed, rejected (pulang cepat & tidak tap masuk)
│   │   ├── LateReasonType.php        # overslept, traffic, other
│   │   ├── PickupStatus.php
│   │   ├── RfidCardStatus.php
│   │   ├── StudentStatus.php
│   │   ├── TapResult.php
│   │   └── UserRole.php
│   ├── Events/                       # Broadcast events via Laravel Reverb (Fase 5)
│   │   ├── PickupCalled.php
│   │   └── PickupConfirmed.php
│   ├── Exports/                      # Maatwebsite Excel export classes
│   │   ├── DailyAttendanceExport.php
│   │   ├── MonthlyMatrixExport.php
│   │   ├── LateHistoryExport.php
│   │   └── CoachingRecapExport.php
│   ├── Http/
│   │   ├── Controllers/              # Controller tipis
│   │   │   ├── Admin/
│   │   │   ├── Kiosk/
│   │   │   ├── Staff/
│   │   │   ├── Parent/
│   │   │   ├── Report/
│   │   │   └── PrivateMediaController.php
│   │   ├── Middleware/
│   │   │   ├── AuthenticateKioskDevice.php
│   │   │   ├── EnsureTwoFactorVerified.php
│   │   │   └── HandleInertiaRequests.php
│   │   └── Requests/                 # Form Request per modul
│   ├── Jobs/
│   │   ├── GenerateReportExportJob.php
│   │   ├── MarkAbsentStudentsJob.php
│   │   └── PruneOldAttendancePhotosJob.php
│   ├── Models/
│   ├── Policies/                     # Otorisasi per model/peran
│   └── Services/
│       ├── AttendanceScheduleService.php
│       ├── PhotoCompressionService.php
│       └── ReportQueryService.php
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
│       ├── RolePermissionSeeder.php
│       └── LoadTestSeeder.php        # 1.000 siswa + data 3 bulan
├── docker/
│   ├── nginx/
│   ├── php/
│   └── scripts/
│       ├── backup.sh
│       └── restore.sh
├── docs/
│   ├── PRD.md
│   ├── PLAN.md
│   └── RECOVERY.md                   # Panduan restore & pemulihan listrik mati
├── resources/
│   ├── js/
│   │   ├── components/
│   │   │   ├── ui/                   # Komponen shadcn-vue
│   │   │   ├── charts/               # Grafik dashboard peran
│   │   │   ├── kiosk/                # Maskot, kartu tap, indikator offline
│   │   │   └── shared/               # EmptyState, TableSkeleton, ErrorBanner
│   │   ├── composables/
│   │   │   ├── useEcho.ts
│   │   │   ├── useKioskOfflineQueue.ts
│   │   │   ├── useRfidScanner.ts
│   │   │   └── useWebSpeech.ts
│   │   ├── layouts/
│   │   │   ├── AppLayout.vue         # Modern minimalis + dark mode
│   │   │   └── KioskLayout.vue       # Ceria, fullscreen landscape
│   │   ├── pages/
│   │   │   ├── Admin/
│   │   │   ├── Attendance/
│   │   │   ├── Coaching/
│   │   │   ├── Counseling/
│   │   │   ├── Dashboard/
│   │   │   ├── Kiosk/
│   │   │   ├── Parent/
│   │   │   └── Reports/
│   │   └── types/
│   └── views/
│       └── pdf/                      # Template DomPDF (A4/F4 lanskap + kop)
├── routes/
│   ├── web.php
│   ├── kiosk.php
│   └── channels.php
├── tests/
│   ├── Feature/
│   └── Unit/
└── docker-compose.yml
```

---

## 4. Daftar Route per Peran

Tidak ada route registrasi publik (`/register` dinonaktifkan). Semua route autentikasi berada di zona waktu `Asia/Jakarta`.

### A. Publik & Autentikasi
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/login` | Halaman masuk staf |
| `POST` | `/login` | Proses autentikasi staf (rate-limited) |
| `GET / POST` | `/parent-activate` | Aktivasi akun keluarga (NIS + tanggal lahir + kode sekolah → buat PIN wajib) |
| `GET / POST` | `/parent-login` | Masuk orang tua menggunakan NIS salah satu anak & PIN (rate-limited + lockout 5x gagal) |
| `POST` | `/logout` | Keluar & bersihkan cache PWA staf |
| `GET / POST` | `/two-factor-challenge` | Verifikasi 2FA (wajib untuk Admin) |

### B. Perangkat Kiosk (Pemasangan & Middleware `kiosk.auth`)
| Method | URI | Keterangan |
|---|---|---|
| `GET / POST` | `/kiosk/pair` | Pemasangan token perangkat kiosk (sebelum token tersimpan) |
| `GET` | `/kiosk` | Antarmuka kiosk presensi fullscreen |
| `GET` | `/api/kiosk/bootstrap` | Unduh cache siswa aktif, jadwal, jadwal khusus & hari libur (≥ 7 hari ke depan), serta `server_time` |
| `POST` | `/api/kiosk/tap` | Simpan `tap_logs` (single ber-UUID, `received_at`, `clock_offset_seconds`, `is_suspicious_time`) & rekalkulasi `attendances` |
| `POST` | `/api/kiosk/sync-offline` | Sinkronisasi batch `tap_logs` offline secara idempoten per UUID & rekalkulasi `attendances` |
| `POST` | `/api/kiosk/tap/{tapLog:uuid}/photo` | Unggah foto webcam asinkron (non-blocking) ke disk privat milik kiosk terkait |
| `POST` | `/api/kiosk/verify-pin` | Verifikasi PIN petugas untuk penggantian mode masuk/pulang |
| `GET` | `/api/kiosk/pickups` | Daftar antrean panggilan penjemputan aktif |

### C. Semua Pengguna Terautentikasi (Dashboard Dinamis per Peran)
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/dashboard` | Menampilkan dashboard sesuai peran aktif pengguna |
| `GET` | `/private-media/attendances/{attendance}/{type}` | Akses foto presensi/lampiran lewat Policy |

### D. Admin (Wajib 2FA)
| Method | URI | Keterangan |
|---|---|---|
| `RESOURCE` | `/admin/academic-years` | Kelola tahun ajaran & aktivasi |
| `RESOURCE` | `/admin/semesters` | Kelola semester |
| `RESOURCE` | `/admin/classrooms` | Kelola kelas/rombel & wali kelas |
| `RESOURCE` | `/admin/students` | Kelola siswa & generate/reset kode aktivasi orang tua |
| `GET / POST` | `/admin/students/import` | Pratinjau & impor Excel siswa |
| `POST` | `/admin/students/promote` | Kenaikan kelas & kelulusan massal |
| `RESOURCE` | `/admin/teachers` | Kelola data guru & penugasan kelas |
| `RESOURCE` | `/admin/parents` | Kelola akun keluarga & relasi anak |
| `POST` | `/admin/parents/{user}/reset-pin` | Reset PIN / terbitkan kode aktivasi ulang orang tua |
| `RESOURCE` | `/admin/rfid-cards` | Kelola kartu RFID (aktif/nonaktif/hapus) & riwayat penggantian |
| `GET / POST` | `/admin/rfid-cards/bulk-register` | Pendaftaran kartu massal berurutan per kelas |
| `RESOURCE` | `/admin/schedules` | Pengaturan jadwal masuk/pulang per hari & tingkat |
| `RESOURCE` | `/admin/special-schedules` | Pengaturan jadwal khusus per tanggal tertentu |
| `RESOURCE` | `/admin/holidays` | Pengaturan hari libur |
| `RESOURCE` | `/admin/kiosk-devices` | Daftarkan, regenerate token & cabut token perangkat kiosk |
| `RESOURCE` | `/admin/users` | Kelola pengguna & multi-peran |
| `RESOURCE` | `/admin/coaching-types` | Master jenis kegiatan pembinaan |
| `RESOURCE` | `/admin/coaching-rules` | Aturan pemicu pembinaan |
| `GET / PUT` | `/admin/settings` | Pengaturan sekolah, kop PDF, retensi foto, jam penjemputan |
| `GET` | `/admin/audit-logs` | Log aktivitas & perubahan data |

### E. Kepala Sekolah (Hanya Baca)
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/dashboard` | Ringkasan kehadiran seluruh sekolah & grafik tren |
| `GET` | `/reports/daily` | Laporan harian per kelas & seluruh sekolah (termasuk status "Belum hadir") |
| `GET` | `/reports/monthly` | Matriks bulanan siswa × tanggal |
| `GET` | `/reports/late-history` | Riwayat keterlambatan per siswa/kelas/periode |
| `GET` | `/reports/coaching` | Rekap pembinaan |
| `POST` | `/reports/export` | Ekspor PDF / Excel (via queue untuk data besar) |

### F. Wali Kelas
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/my-class/students` | Daftar siswa di kelasnya |
| `GET` | `/my-class/attendance` | Rekap hari ini ("Belum hadir", pulang cepat & tidak tap masuk perlu konfirmasi) + koreksi |
| `POST` | `/my-class/attendance/excused` | Input Sakit/Izin (termasuk hari sebelumnya) dengan catatan & lampiran |
| `PUT` | `/my-class/attendance/{attendance}` | Koreksi presensi siswa di kelasnya (wajib alasan, mengunci kolom terkait) |
| `PATCH` | `/my-class/attendance/{attendance}/confirm-early-leave` | Konfirmasi / tolak pulang cepat (tolak mengosongkan `check_out_at`) |
| `PATCH` | `/my-class/attendance/{attendance}/confirm-not-checked-in` | Konfirmasi / tolak presensi yang tap pertama di jendela pulang |
| `PATCH` | `/my-class/attendance/{attendance}/excuse-late` | Konfirmasi pengecualian terlambat sah (catat konfirmator & waktu) |
| `GET` | `/reports/daily`, `/reports/monthly`, `/reports/late-history` | Laporan khusus kelasnya + ekspor |

### G. Guru
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/assigned-classes/attendance` | Daftar kelas yang ditugaskan |
| `POST` | `/assigned-classes/attendance/excused` | Input Sakit/Izin untuk kelas yang ditugaskan |

### H. Guru Piket
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/picket/today` | Pantauan presensi hari ini (polling berkala hingga Reverb aktif di Fase 5) |
| `POST` | `/picket/attendance/manual` | Input manual presensi (mengunci kolom terkait dari timpaan offline) |
| `PATCH` | `/picket/attendance/{attendance}/late-reason` | Catat alasan terlambat (`Bangun kesiangan`/`Kendaraan macet`/`Alasan lain`) |
| `PATCH` | `/picket/attendance/{attendance}/confirm-early-leave` | Konfirmasi / tolak pulang cepat siswa |
| `PATCH` | `/picket/attendance/{attendance}/confirm-not-checked-in` | Konfirmasi / tolak presensi yang tap pertama di jendela pulang |
| `GET` | `/picket/coachings` | Daftar siswa wajib pembinaan saat istirahat |
| `POST` | `/picket/coachings` | Tambah pembinaan manual |
| `PATCH` | `/picket/coachings/{coaching}` | Tandai selesai / tidak hadir / dibatalkan + catatan |
| `GET` | `/picket/pickups` | Daftar penjemputan aktif & riwayat hari ini |
| `PATCH` | `/picket/pickups/{pickup}/confirm` | Konfirmasi siswa sudah dijemput (idempoten) |
| `PATCH` | `/picket/pickups/{pickup}/cancel` | Batalkan permintaan penjemputan |

### I. BK (Bimbingan Konseling)
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/counseling/late-students` | Daftar siswa sering terlambat & statistik menit |
| `GET` | `/counseling/coachings` | Riwayat pembinaan siswa |
| `POST` | `/counseling/notes` | Tambah catatan tindak lanjut BK |

### J. Orang Tua
| Method | URI | Keterangan |
|---|---|---|
| `GET` | `/my-children` | Daftar anak & ringkasan presensi hari ini (termasuk status "Belum hadir") |
| `GET / POST` | `/my-children/link` | Tautkan anak kedua/berikutnya ke akun keluarga (NIS + tanggal lahir + kode aktivasi) |
| `GET` | `/my-children/{student}/attendance` | Riwayat presensi anak |
| `POST` | `/my-children/{student}/pickup` | Tombol *"Saya sudah di sekolah"* per anak (fase akhir) |

---

## 5. Rencana Fase, Daftar Test Pest & Risiko

Setiap fase wajib lulus **test Pest dan Laravel Pint** sebelum dinyatakan selesai.

### Rencana Fase & Daftar Test Pest
1. **Fase 0 — Fondasi & Keamanan Dasar**
   - *Implementasi*: Laravel 13, Vue 3 starter kit (Inertia 3, TS, Tailwind 4, shadcn-vue), MySQL 8, timezone `Asia/Jakarta`, `spatie/laravel-permission`, `spatie/laravel-activitylog`, 2FA Admin, Trusted Proxies Cloudflare, rate limiting, `users.email` nullable + `pin_hash` + lockout fields, layout dasar.
   - *Test Pest*:
     - Autentikasi staf, rate limiting login, dan penolakan akses tanpa 2FA untuk Admin.
     - Otorisasi multi-peran dan middleware zona waktu `Asia/Jakarta`.
     - Penolakan akses rute registrasi publik (`/register` tidak tersedia).

2. **Fase 1 — Master Data, Kartu RFID, Akun Keluarga & Seeder Uji**
   - *Implementasi*: Tahun ajaran, semester, kelas, siswa (`nickname`, `birth_date`, kode aktivasi sekali pakai, impor Excel + pratinjau, kenaikan kelas), guru, akun keluarga (aktivasi NIS + tanggal lahir + kode sekali pakai → buat PIN, tolak pembuatan akun kedua bagi anak yang sudah tertaut, login NIS + PIN, tautkan anak kedua, reset PIN admin, lockout 5x gagal), kartu RFID 10 digit (daftar massal, aktif/nonaktif/hapus, maks 1 aktif), jadwal reguler, `special_schedules`, hari libur (`holidays.grade_level` nullable = semua tingkat), perangkat kiosk (`/kiosk/pair` + pencabutan), dan `LoadTestSeeder` (1.000 siswa × 3 bulan).
   - *Test Pest*:
     - Aktivasi akun orang tua (kode sekali pakai hangus setelah dipakai, anak yang sudah tertaut ditolak membuat akun kedua), login PIN, tautkan anak kedua, reset PIN admin, dan penguncian 5x gagal PIN.
     - Validasi RFID 10 digit (pertahankan leading zero) dan aturan maksimal 1 kartu aktif per siswa.
     - Impor Excel siswa (validasi & pratinjau galat), kenaikan kelas massal, cakupan `holidays.grade_level` nullable, dan pairing/pencabutan token kiosk.

3. **Fase 2 — Kiosk Presensi, `tap_logs`, Offline Queue & PWA (2A, 2B, 2C)**
   - **2A (API & Rekalkulasi)**: API `/api/kiosk/bootstrap`, `/api/kiosk/tap`, `/api/kiosk/sync-offline`, `/api/kiosk/tap/{tapLog:uuid}/photo` (disk privat & verifikasi kepemilikan kiosk), `/api/kiosk/verify-pin` dengan middleware `kiosk.auth`; `ResolveScheduleForDateAction` & `RecalculateAttendanceFromTapLogsAction` dengan transaksi + row lock, beserta test Pest lengkap.
   - **2B (UI Kiosk, RFID, Webcam)**: UI kiosk ceria fullscreen landscape, USB RFID keyboard listener, webcam + upload foto asinkron, penggantian mode masuk/pulang dilindungi PIN petugas, dan mode simulasi tap khusus lingkungan lokal.
   - **2C (Offline Queue & PWA)**: Cache IndexedDB siswa & jadwal (≥ 7 hari ke depan), antrean tap & foto offline (hapus hanya setelah UUID & foto terkonfirmasi server, retry item gagal), indikator koneksi & jumlah antrean/gagal, serta PWA (`manifest.webmanifest` + Service Worker).
   - *Test Pest*:
     - Idempotensi `tap_logs.uuid` (duplikat sync tidak membuat tap ganda).
     - Urutan kronologis tap offline out-of-order, tap offline pasca-Alpa, dan perlindungan 3 kunci manual (`is_status_locked`, `is_check_in_locked`, `is_check_out_locked`).
     - Aturan 30 menit, tap pertama `>= check_out_start` (`Hadir` sementara & kebal job `Alpa`), tap pulang normal menghapus `early_leave` pending, penanda `is_suspicious_time`, `special_schedules` di hari libur tetap `counts_toward_attendance = false`, serta presensi hari libur/Sabtu tanpa Terlambat/Alpa/pembinaan.

4. **Fase 3 — Aturan Presensi, Koreksi, Polling Piket & Pembinaan**
   - *Implementasi*: Status tampilan virtual *"Belum hadir"*, `MarkAbsentStudentsJob` (120 menit setelah pulang, lewati hari libur & baris terkunci & `not_checked_in`), konfirmasi/penolakan pulang cepat (tolak mengosongkan `check_out_at`) & tidak tap masuk (jika ditolak, `check_out_at` dikosongkan dan staf wajib menentukan status beserta alasan), input Sakit/Izin (termasuk backdate), pengecualian terlambat (konfirmator & waktu), pantauan Guru Piket dengan **polling berkala**, alasan terlambat di `attendances`, pembinaan otomatis idempoten `UK(attendance_id, coaching_type_id)` + pembatalan otomatis bila status bukan Terlambat lagi (kecuali sudah `selesai`) + reaktivasi ke `menunggu` bila kembali `Terlambat`, catatan BK.
   - *Test Pest*:
     - `MarkAbsentStudentsJob` menandai Alpa tepat 120 menit setelah jam pulang kelas, melewati hari libur/Sabtu, menghormati `is_status_locked`, dan tidak mengubah `not_checked_in` (`Hadir` sementara).
     - Penolakan pulang cepat mengosongkan `check_out_at` sementara `tap_logs` tetap ada; penolakan `not_checked_in` mengosongkan `check_out_at` & mewajibkan status akhir + alasan; konfirmasi `late_excused` mencatat konfirmator & timestamp.
     - Pembinaan otomatis idempoten (tidak ganda), otomatis `dibatalkan` saat status dikoreksi bukan Terlambat atau dikecualikan (tanpa mengubah yang `selesai`), dan aktif kembali ke `menunggu` jika status kembali `Terlambat`.
     - Audit log tercatat pada koreksi manual dan pengisian Sakit/Izin hari sebelumnya.

5. **Fase 4 — Dashboard Peran, Laporan & Ekspor**
   - *Implementasi*: Dashboard per peran dengan grafik, laporan harian (pilih tanggal, status *"Belum hadir"*), matriks bulanan (blok warna hari libur/Sabtu, non-hitung presensi libur), riwayat terlambat, rekap pembinaan, ekspor PDF (`barryvdh/laravel-dompdf`, lanskap A4/F4, tata letak padat, `thead` berulang, tanda tangan `break-inside: avoid`) & Excel via Queue.
   - *Test Pest*:
     - Akurasi agregasi laporan harian, matriks bulanan (hari libur tidak masuk persentase), dan riwayat terlambat.
     - Otorisasi laporan per peran (KS semua kelas read-only, Wali Kelas hanya kelasnya, Guru/Orang Tua ditolak dari laporan sekolah).
     - Dispatch queue job ekspor besar PDF/Excel dan generasi file PDF A4/F4 tanpa error.

6. **Fase 5 — Pemasangan Reverb & Penjemputan Realtime (5A-1, 5A-2, 5B)**
   - **5A-1 (Fondasi Penjemputan Tanpa Reverb)**: Migrasi `pickup_requests`, enum `PickupStatus` (status `waiting` tersedia di enum namun tidak dipakai karena panggilan langsung berstatus `called`; orang tua belum dapat membatalkan permintaan), model & factory; `RequestPickupAction` dengan transaksi + lock anti-spam per anak, validasi jam aktif (`pickup_open_minutes_before_dismissal` sebelum `check_out_start`, nonaktif di hari libur/Sabtu tanpa jadwal), penolakan siswa Sakit/Izin/Alpa, isolasi `parent_student`; `GET /api/kiosk/pickups` (`kiosk.auth`, hanya `nickname`/`classroom_name`/`status`); antrean Guru Piket (`/picket/pickups`, konfirmasi idempoten & pembatalan).
   - **5A-2 (Pemasangan Reverb & Event Broadcast)**: Pemasangan & konfigurasi **Laravel Reverb** (`routes/channels.php` untuk `parent.{userId}` & `school.pickups`, tanpa kanal publik kiosk), event broadcast `PickupCalled` & `PickupConfirmed` (`ShouldBroadcast` via `DB::afterCommit`, payload hanya `id`, `nickname`, `classroom_name`, `status`). Event `AttendanceRecorded` ditunda (opsional untuk 5B).
   - **5B (Antarmuka Realtime & Suara Kiosk)**: Tombol *"Saya sudah di sekolah"* per anak di Orang Tua, upgrade pantauan & penjemputan piket ke realtime, serta antrean panggilan suara kiosk (nama panggilan + kelas saja via Web Speech API `id-ID` + fallback audio).
   - *Test Pest*:
     - Validasi jam aktif (30 menit sebelum jam pulang, termasuk Sabtu/hari libur), isolasi tombol per anak, penolakan siswa Sakit/Izin/Alpa, dan penolakan spam/race dalam jeda 15 menit.
     - Kiosk endpoint `/api/kiosk/pickups` tanpa data sensitif, konfirmasi idempoten & pembatalan Guru Piket, serta event broadcast `PickupCalled` & `PickupConfirmed`.
     - Otorisasi Orang Tua hanya bisa memanggil anak yang tertaut di `parent_student`.

7. **Fase 6 — Deployment Homeserver, Backup & Uji Beban**
   - *Implementasi*: Docker Compose (`app` PHP 8.4 + Node 26 build, nginx, MySQL 8.4 tidak diekspos, queue, scheduler, Reverb, `cloudflared`), konfigurasi **Cloudflare WebSocket** (dukungan WebSocket aktif & rute `/app/*` Reverb melalui tunnel/proxy tanpa cache), `PruneOldAttendancePhotosJob` (45 hari), skrip backup & `docs/RECOVERY.md`, uji beban 1.000 tap dalam 30 menit.
   - *Test Pest*:
     - `PruneOldAttendancePhotosJob` hanya menghapus foto lebih tua dari 45 hari dan menjaga foto baru.
     - Simulasi uji beban batch/konkuren tap kiosk memenuhi target waktu respons dan integritas data tanpa duplikasi.

### Daftar Risiko & Mitigasi
| Risiko | Dampak | Mitigasi |
|---|---|---|
| **Antrean tap macet saat jam masuk puncak (1.000 tap / 30 menit)** | Siswa menumpuk di depan kiosk, respons > 1 detik | Pisahkan simpan `tap_logs` + rekalkulasi ringan dari unggah/kompresi foto (asinkron di background); pasang unique index `(student_id, date)` pada `attendances` dan index `rfid_cards.uid`. |
| **Tap offline datang terlambat / tidak berurutan / setelah job Alpa / jam perangkat melenceng** | Jam masuk-pulang tertukar atau menimpa koreksi manual guru | Urutkan `tap_logs` berdasarkan `tapped_at ASC`, sinkronkan selisih jam di `clock_offset_seconds`, tandai `is_suspicious_time`, dan lindungi kolom terkunci (`is_status_locked`, `is_check_in_locked`, `is_check_out_locked`). |
| **Duplikasi tap atau pembinaan ganda saat rekalkulasi** | Satu tap atau satu keterlambatan menghasilkan banyak baris | Constraint `UNIQUE(uuid)` pada `tap_logs` dan `UNIQUE(attendance_id, coaching_type_id)` pada `coachings`. |
| **Brute-force PIN akun keluarga** | Akses tidak sah ke data anak & penjemputan | Rate limiting pada `/parent-login` dan penguncian otomatis (`pin_locked_until`) setelah 5 kali salah PIN berturut-turut. |
| **Cloudflare atau Service Worker men-cache data sensitif / respons dinamis** | Kebocoran data antar pengguna atau data presensi basi | Header `Cache-Control: no-store, private` untuk respons terautentikasi, Cloudflare Cache Rule bypass, dan PWA staf hanya cache app shell + bersihkan cache saat logout. |
| **Tata letak PDF matriks bulanan (31 kolom) terpotong di A4/F4** | Kolom terpotong atau teks bertumpuk | Orientasi lanskap, margin 8–10 mm, font 7–8 pt, sel jam 2 baris ringkas, `table-header-group` untuk `thead`, serta `break-inside: avoid` pada blok tanda tangan. |
| **Web Speech API `id-ID` tidak tersedia di browser kiosk** | Panggilan penjemputan bisu | Fallback audio dari server (bel/notifikasi + audio TTS cadangan) bila `speechSynthesis` tidak mendukung `id-ID`. |
| **Homeserver mati mendadak (listrik padam)** | Korupsi data atau layanan tidak otomatis hidup kembali | MySQL InnoDB, `restart: unless-stopped` di Docker Compose, UPS bila tersedia, backup harian offsite otomatis, serta dokumen SOP pemulihan di `docs/RECOVERY.md`. |
| **Kebocoran privasi foto siswa** | Foto dapat diakses publik lewat URL langsung | Disk privat, dilayani via controller + Policy, kompresi ukuran file, dan auto-prune 45 hari. |
