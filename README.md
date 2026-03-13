# SI-MONTAQ (Flask + SQLite)

Nama aplikasi: **SI-MONTAQ (Sistem Monitoring Tahanan QR Code)**

## Fitur
- Login multi-role (admin, petugas_jaga, administrasi, pimpinan)
- Pendataan tahanan
- Data sel + kapasitas
- Monitoring kondisi sel
- Laporan (harian/mingguan/bulanan)
- Activity log

## Cara Menjalankan
1. Buat virtual env (opsional) dan install dependency
   - `pip install -r requirements.txt`

2. Inisialisasi database SQLite
   - `flask --app app init-db`

Catatan: Jika sebelumnya sudah pernah membuat database dan sekarang baru mengaktifkan fitur QR untuk sel, hapus file `instance/simontaq.db` lalu jalankan `flask --app app init-db` lagi.

3. Jalankan aplikasi
   - `flask --app app run`

4. Akses
   - `http://127.0.0.1:5000`

## Login Default
- Username: `admin`
- Password: `admin123`
