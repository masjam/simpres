# PRD: Aplikasi Presensi Siswa SD

## 1. Konteks
Satu sekolah dasar, 800-1.000 siswa. Siswa dilarang membawa HP.
Presensi masuk dan pulang memakai kartu RFID yang sekaligus kartu siswa, di komputer kiosk berwebcam.
Server: homeserver, diakses lewat Cloudflare Tunnel (HTTPS).

## 2. Peran dan hak akses
| Peran | Akses |
|---|---|
| Admin | Semua master data, kartu RFID, jadwal, hari libur, pengguna, pengaturan, perangkat kiosk |
| Kepala Sekolah | Dashboard dan semua laporan (hanya baca) |
| Wali Kelas | Siswa di kelasnya, isi ketidakhadiran, koreksi, laporan kelas |
| Guru | Isi ketidakhadiran untuk kelas yang ditugaskan |
| Guru Piket | Pantauan hari ini, siswa terlambat, input manual, kelola pembinaan |
| BK | Riwayat terlambat dan pembinaan, catatan tindak lanjut |
| Orang Tua | Hanya data anaknya; fitur penjemputan (fase akhir) |
Satu pengguna bisa punya lebih dari satu peran. Satu orang tua bisa punya beberapa anak.

## 3. Kiosk presensi
- Reader RFID USB mode keyboard (ketik UID 10 digit 125 kHz lalu Enter). Input selalu fokus.
- Alur: tap kartu, validasi, ambil foto webcam, simpan, tampilkan foto, nama, kelas, jam, status, dan suara.
- Respons di bawah 1 detik; unggah foto tidak boleh menahan antrean.
- Mode masuk/pulang otomatis berdasarkan jadwal, bisa diganti petugas.
- Tap ganda < 30 menit diabaikan. Tap ≥ 30 menit dari tap masuk dihitung pulang (atau perlu konfirmasi pulang cepat jika sebelum jendela pulang; jika ditolak, jam pulang dikosongkan sementara log tap tetap ada). Tap pulang bisa berulang (mengambil waktu terakhir dan menghapus status pulang cepat pending bila masuk jendela pulang).
- Tap pertama yang terjadi pada/setelah jam buka jendela pulang dicatat sebagai tap pulang (berstatus Hadir sementara dan tidak diubah job Alpa) dengan penanda tidak tap masuk yang perlu dikonfirmasi; jika ditolak, jam pulang dikosongkan dan staf wajib menentukan status akhir beserta alasan.
- Tampilkan pesan jelas untuk kartu tidak dikenal, nonaktif, hari libur, atau peringatan bila siswa sudah tercatat Sakit/Izin.
- Kiosk didaftarkan dengan token perangkat melalui halaman pemasangan (pairing), menyinkronkan selisih jam dengan server, dan bisa dicabut admin.
- Offline: simpan tap dan foto di IndexedDB, sinkronkan otomatis tanpa duplikasi (UUID per tap pada `tap_logs` beserta waktu terima server dan penanda waktu mencurigakan), tampilkan indikator koneksi. Data siswa yang diperlukan di-cache.
- Webcam gagal: presensi tetap tercatat dan diberi tanda tanpa foto.

## 4. Aturan presensi
- Jadwal masuk/pulang dapat diatur per hari, per tingkat kelas (kelas 1-2 bisa pulang lebih awal; Jumat berbeda), serta jadwal khusus per tanggal tertentu.
- Hari Sabtu/libur tanpa jadwal khusus tetap bisa menerima presensi kegiatan tertentu (tap pertama = masuk, tap terakhir ≥ 30 menit = pulang) tanpa status Terlambat, Alpa, atau pembinaan, dan tidak dihitung dalam persentase kehadiran. Jadwal khusus boleh mengatur jam di hari libur dengan tetap tidak dihitung dalam persentase kehadiran.
- Ada toleransi keterlambatan; menit terlambat disimpan. Tap melewati jam masuk tetap diterima sebagai Terlambat.
- Status tersimpan: Hadir, Terlambat, Sakit, Izin, Alpa. Status tampilan sebelum tap/Alpa: Belum hadir. Penanda terpisah: belum tap pulang, pulang cepat (perlu konfirmasi).
- Siswa tanpa tap dan tanpa keterangan menjadi Alpa setelah 120 menit dari jadwal pulang kelasnya (job terjadwal, kecuali hari libur).
- Wali kelas/guru mengisi Sakit/Izin (termasuk hari sebelumnya) dengan catatan dan lampiran opsional.
- Input manual dan koreksi tidak boleh tertimpa oleh sinkronisasi tap offline maupun job Alpa. Semua perubahan tercatat (siapa, kapan, alasan).
- Penggantian kartu tidak menghilangkan riwayat; kartu lama dapat diaktifkan kembali/dihapus dengan maksimal 1 kartu aktif per siswa.

## 5. Pembinaan (guru piket)
- Jenis kegiatan dapat diatur admin (default: mengaji 5 menit di mushola, membaca, kebersihan, dll).
- Aturan pemicu dapat diatur (default harian untuk setiap keterlambatan). Guru piket juga bisa menambah manual dan mencatat alasan terlambat (bangun kesiangan, kendaraan macet, alasan lain).
- Keterlambatan dengan alasan sah yang dikonfirmasi guru kelas dapat dikecualikan dari pembinaan.
- Daftar siswa yang harus mengikuti pembinaan saat istirahat; status: menunggu, selesai, tidak hadir, dibatalkan.
- Guru piket menandai pelaksanaan dengan catatan. BK melihat riwayat dan siswa yang sering terlambat serta mencatat tindak lanjut.
- Bahasa antarmuka mendidik, tidak mempermalukan anak. Data pembinaan tidak tampil di kiosk.

## 6. Laporan
- Harian: per kelas dan seluruh sekolah.
- Bulanan: matriks siswa x tanggal berisi jam masuk dan pulang tiap tanggal, plus total H/T/S/I/A.
- Riwayat terlambat: per siswa/kelas/periode, jumlah dan total menit.
- Rekap pembinaan.
- Ekspor PDF (kop sekolah, tanda tangan wali kelas dan KS, A4/F4 lanskap) dan Excel. Ekspor besar lewat queue.

## 7. Master data
Tahun ajaran, semester, kelas/rombel, siswa, guru, orang tua, kartu RFID, jadwal, hari libur.
Impor siswa dari Excel dengan pratinjau dan laporan galat. Pendaftaran kartu massal dengan tap berurutan per kelas. Kenaikan kelas dan kelulusan massal.

## 8. Tampilan
- Kiosk: ceria dan berwarna untuk anak SD. Huruf besar bulat, warna cerah, animasi ringan, maskot orisinal, warna dan suara berbeda untuk berhasil/terlambat/gagal. Layar penuh landscape. Layar diam menampilkan jam dan sapaan.
- Admin dan staf: modern minimalis, banyak ruang kosong, satu warna aksen, dark mode, dashboard berbeda per peran dengan grafik.
- Mobile-first untuk guru piket, wali kelas, dan orang tua. Kontras memenuhi WCAG AA.
- Sediakan keadaan kosong, memuat (skeleton), dan galat.

## 9. PWA
Dapat dipasang di HP/tablet/PC. Cache app shell, halaman offline, notifikasi pembaruan versi. Data pribadi tidak di-cache untuk akses staf; cache dibersihkan saat logout.

## 10. Keamanan dan privasi
- Foto di storage privat, diakses lewat otorisasi; dikompres; masa simpan dapat diatur (default 45 hari).
- 2FA untuk admin, akun orang tua (satu akun per keluarga; anak yang sudah tertaut tidak bisa membuat akun keluarga kedua) diaktivasi dengan NIS + tanggal lahir + kode sekolah sekali pakai lalu wajib membuat PIN (dapat menautkan anak berikutnya, reset PIN lewat admin, dan terkunci sementara setelah gagal berulang), tanpa email wajib, rate limiting, audit log, tanpa registrasi publik.
- Konfigurasi trusted proxies untuk Cloudflare Tunnel.

## 11. Deployment (homeserver)
- Docker Compose: app, web server, MySQL, queue worker, scheduler, Reverb, cloudflared.
- MySQL tidak diekspos ke internet. Respons dinamis tidak di-cache Cloudflare.
- Backup otomatis harian database dan foto ke lokasi di luar server, dengan panduan restore.
- Dokumentasikan pemulihan setelah listrik mati.

## 12. Penjemputan (fase akhir)
- Orang tua menekan "Saya sudah di sekolah" per anak (aktif 30 menit sebelum jam pulang, jeda anti-spam 15 menit).
- Kiosk memutar panggilan berisi nama panggilan dan kelasnya saja secara antre (Web Speech API id-ID, dengan cadangan audio dari server bila suara tidak tersedia).
- Realtime lewat Reverb. Ada jam aktif, jeda anti-spam, riwayat, dan tombol konfirmasi sudah dijemput oleh guru piket.
- Siapkan nama panggilan/ejaan pengucapan per siswa.

## 13. Target
Sanggup 1.000 siswa tap dalam 30 menit. Sediakan seeder 1.000 siswa dengan data 3 bulan untuk uji.