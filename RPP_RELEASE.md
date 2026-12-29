## Prosedur batch terverifikasi Desember 2026

Dokumen ini hanya untuk persiapan. Jangan menjalankan perubahan production selama persetujuan rilis belum diberikan. Periksa pemicu build, publikasi image dan otomatisasi Coolify sebelum push. Paket ini tidak berisi kunci, database, CSV atau kredensial AI.

### Syarat sebelum peralihan

1. Simpan digest image aplikasi aktif, konfigurasi terenkripsi, kunci aplikasi dan pemetaan volume di tempat pemulihan yang berwenang. Pastikan salinan kunci pemulihan dapat dibuka secara independen. Jangan mengganti APP_KEY sekolah.
2. Saat jendela rilis disetujui, hentikan sementara penulisan di kedua aplikasi, scheduler, webhook dan worker terkait. Tunggu transaksi aktif selesai. Buat backup final baru kedua database serta volume, enkripsi, salin keluar server dan uji restore di lingkungan baru. Backup saat aplikasi masih aktif tidak mewakili satu transaksi bersama.
3. Bandingkan tabel MariaDB dengan snapshot acuan menggunakan versi dan opsi dump yang sama. Bila ada perubahan data, jangan gunakan batch lama. Periksa ulang pemetaan, buat batch baru dengan daftar pengecualian yang ditinjau dan uji kembali. Periksa khusus PDF baru. Hanya 19 referensi lama yang ditandai dilewati.
4. Jalankan preflight menggunakan salinan PostgreSQL dan versi paket yang akan dirilis. Hanya migrasi 2026_12_27_000002 yang boleh tertunda untuk prosedur ini. Hentikan jika layanan mengaktifkan migrasi otomatis lain, ada konflik atau hitungan berubah. Pastikan storage privat persisten dan tidak tertimpa volume kosong.
5. Buka arsip impor terenkripsi di direktori privat sementara di luar webroot. Verifikasi hash dan pastikan transfer.tsv, verified/assignments.csv dan verified/sync.csv berasal dari batch yang sama. Perintah memeriksa sidik berkas dan identitas guru, mapel, kelas serta penugasan. Jangan mengubah sidik untuk melewati pemeriksaan.

### Pelaksanaan setelah izin terpisah

Jalankan dari root aplikasi yang terhubung ke target yang telah dikonfirmasi. DB_TARGET adalah nama database PostgreSQL aktual, BATCH adalah direktori privat input. Jangan menjalankan perintah penerapan sebelum hasil simulasi dan audit disetujui.

    php artisan migrate:status
    php artisan migrate --force --path=database/migrations/2026_12_27_000002_link_rpp_to_promes_and_journals.php
    php artisan rpp:import-verified "$BATCH" --database="$DB_TARGET"

Tanpa opsi apply transaksi dibatalkan. Sequence PostgreSQL bisa maju. Pada database acuan hasil pertama harus 87 manual termasuk dua terarsip, 19 dilewati, 37 referensi Promes, nol konflik dan committed false. Cek ulang data lama sebelum penerapan.

    php artisan rpp:import-verified "$BATCH" --database="$DB_TARGET" --apply

Ulangi tanpa apply. Harus ada 106 existing, nol RPP baru. Bandingkan seluruh kolom lama per baris dengan snapshot menggunakan EXCEPT ALL atau hash JSON per baris. Jangan menilai hanya jumlah. Periksa 270 pertemuan, 87 penilaian, 55 pemetaan, 37 tautan arsip, 19 penanda skipped_pdf, kepemilikan dan arsip. Tidak ada pengesahan Promes otomatis. Jangan menjalankan initial sync generik di atas batch ini. Pertahankan sumber lama untuk lampiran, ekspor dan data yang tidak diimpor. Aktifkan rekonsiliasi terpisah hanya setelah diuji terhadap versi API sumber yang digunakan.

Admin memasukkan konfigurasi AI pada target secara terpisah. Jangan menyalin ciphertext staging ke aplikasi dengan APP_KEY berbeda. Uji model bergambar, ekspor, unggah, presensi dan jurnal sebelum membuka akses. Bersihkan salinan kerja sensitif setelah verifikasi. Simpan arsip terenkripsi dan hasil audit.

### Rollback

- Bila impor terhenti sebelum commit, PostgreSQL membatalkan transaksi. Periksa jumlah dan sidik sebelum mengulang. Migrasi skema terpisah hanya menambah kolom nullable, indeks dan relasi.
- Jika perlu kembali setelah commit, tahan penulisan dan sinkronisasi. Ambil snapshot kondisi gagal. Pulihkan image sebelumnya berdasarkan digest yang dicatat beserta konfigurasi dan volume yang sama tanpa menghapus kolom. Jangan menjalankan migrate:rollback, migrate:fresh, down, truncate atau impor ulang ke database aktif. Jangan aktifkan worker versi lama yang berpotensi mengubah data baru.
- Verifikasi login, jurnal historis, RPP, berkas dan perbandingan data lama. Versi lama belum menegakkan seluruh aturan baru. Pertahankan pembatasan penulisan sampai data baru direkonsiliasi.
- Bila database perlu dipulihkan, restore ke instance baru dan volume baru tanpa akses eksternal. Bandingkan seluruh perubahan setelah snapshot dan selamatkan data tambahan sebelum pengalihan yang disetujui. Pertahankan instance asal sebagai acuan. Jangan menimpa sumber dengan dump lama.

### Catatan kompatibilitas sumber

Pada pemeriksaan 29 Desember, API changes lama mengembalikan HTTP 307 ke login untuk permintaan tanpa sesi. Ada 48 pekerjaan SyncRppSourceEntity gagal di snapshot. Jangan replay massal, jangan hapus antrean dan jangan menganggap waktu sinkron terakhir sebagai bukti keberhasilan. Sebelum mengaktifkan sinkronisasi, uji autentikasi antarlayanan di lingkungan terpisah. Respons sukses wajib JSON dengan changes, nextCursor dan hasMore. Token tidak sah harus ditolak oleh API. Bila belum sesuai, tahan scheduler dan webhook RPP serta gunakan batch terverifikasi saja setelah persetujuan. Pastikan tidak ada penulisan ganda di aplikasi lama.
