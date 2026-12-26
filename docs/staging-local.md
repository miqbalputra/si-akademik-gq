# Latihan pemulihan lokal GQ dan PKBM

Jalankan dari root repo di Windows menggunakan PowerShell 7.2+, PHP 8.4 dengan PDO PostgreSQL, Git, npm dengan cache lengkap, vendor lokal sesuai composer.lock dan binari PostgreSQL 16. Gunakan direktori lokal baru tanpa sinkronisasi cloud. Skrip tidak menerima alamat server, kredensial, arsip produksi atau URL webhook.

```powershell
$lab = Join-Path $env:TEMP ("gq-drill-" + [guid]::NewGuid())
pwsh -NoProfile -File tests/ops/prepare-staging.ps1 -LabPath $lab
# Sesuaikan lokasi binari portabel yang sudah diverifikasi.
pwsh -NoProfile -File tests/ops/staging-drill.ps1 -LabPath $lab -PgBin 'D:\postgres-portable\pgsql\bin'
```

Gunakan proses PowerShell terpisah seperti di atas agar variabel lingkungan hanya berlaku selama pengujian. Gunakan sumber tepercaya dan pastikan tidak ada berkas pribadi di direktori kode atau aset publik. Persiapan mengambil baseline dari HEAD, kandidat dari berkas kerja termasuk kode baru yang belum di-commit, dan membangun ulang aset di masing-masing salinan. Skrip menolak perbedaan lockfile. Setelah perubahan kode, buat lab baru.

Setiap latihan membuat direktori drill baru, klaster PostgreSQL baru pada loopback dengan autentikasi SCRAM dan dua database kosong. Migrasi hanya dilakukan pada drill_source baru. db:backup memakai pg_dump asli dan disk lokal khusus latihan. Folder storage/app disalin sebagai ZIP terpisah. Salinan arsip yang rusak harus ditolak sebelum pg_restore dijalankan. Pemulihan dilakukan ke drill_restore dengan satu transaksi. Hasil dibandingkan berdasarkan isi baris, kolom, indeks, constraint, sequence dan hash setiap file.

Penunjuk active memilih direktori rilis untuk proses PHP baru. Permintaan kesehatan, login, dan dashboard guru melewati kernel HTTP Laravel secara lokal tanpa membuka port web. Dashboard menggunakan identitas uji yang diatur langsung. Setelah pergantian versi, nilai dan file baru ditambahkan. Rollback maupun redeploy harus tetap membaca keduanya dari volume dan database hasil restore yang sama.

Periksa results.txt di direktori drill. PASS hanya ditulis setelah PostgreSQL berhenti. Kunci aplikasi dan kata sandi bersifat sementara. Untuk mengulang, gunakan perintah kedua untuk membuat latihan baru. Jangan hubungkan klaster ke Coolify atau gunakan arsip sintetis ini untuk pemulihan sekolah.

Lingkup ini tidak menguji jaringan Docker, proxy, Octane, layanan eksternal, kredensial S3, kapasitas VPS atau kemampuan restore backup produksi. Untuk uji infrastruktur, perlukan resource staging terpisah, image bertag unik, kunci baru, tidak ada webhook produksi, dan larangan akses keluar ke layanan produksi. Jangan menyalakan scheduler atau sinkronisasi yang menunjuk ke lingkungan lama.
