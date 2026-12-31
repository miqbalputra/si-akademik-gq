# Integrasi Project RPP

Project RPP tetap menjadi sumber dokumen yang disinkronkan. Aplikasi sekolah menyimpan salinan dan tautan lokal ke pekan Promes. Guru juga dapat membuat RPP lokal untuk periode Promes meskipun sinkronisasi aktif. RPP lokal tidak dikirim ke aplikasi lama.

## Alur KBM dan perlindungan data

Untuk semester mulai Januari 2027 dengan Mustawa yang dikenali, guru membuka Program Semester yang disetujui lalu memilih Buat RPP dari Promes ini. Pilih kelas dan pekan, periksa materi, lalu lengkapi RPP manual, draf AI atau unggahan PDF. Untuk dokumen lama yang sudah dipetakan ke penugasan aktif, buka detail di RPP Saya dan pilih Hubungkan ke Promes. Penautan pertama tidak menimpa isi dokumen. Periksa pekan sebelum menyimpan, terutama untuk PDF dan dokumen sinkron yang tidak bisa diedit melalui formulir lokal.

Admin dapat membuka **Diniyyah → Jurnal KBM → Pengaturan RPP**, mengatur **Wajibkan RPP di jurnal**, lalu memilih **Simpan**. Sebelum pengaturan pertama disimpan, aplikasi mengikuti `RPP_JOURNAL_REQUIRED` (default `false`). Setelah itu, pengaturan database berlaku tanpa redeploy. Muat ulang formulir yang sudah terbuka.

Saat aktif, pilih pekan Promes dan RPP pengampu tiap kelas. Guru pengganti memakai RPP pengampu. Saat nonaktif, pilihan RPP disembunyikan. Perubahan dari sumber untuk RPP yang sudah digunakan ditahan sebagai konflik sinkronisasi. Tinjau konflik sebelum menindaklanjuti, termasuk riwayat jurnal yang diarsipkan.

## Pemeriksaan sebelum penerapan

1. Ambil cadangan konsisten MariaDB sumber, PostgreSQL sekolah, volume /app/storage dan /app/public/exports, serta penyimpanan dokumen sekolah. Simpan salinan terenkripsi di lokasi terpisah. Uji pemulihan semuanya ke lingkungan terisolasi tanpa webhook atau antrean produksi.
2. Catat jumlah dan ID RPP aktif serta arsip, pertemuan, penilaian, Promes, jurnal, absensi dan daftar berkas beserta SHA-256. Cocokkan setiap ID sumber dengan legacy_source_id dan periksa pemetaan guru, kelas, mapel serta semester. Simpan aplikasi lama untuk data yang tidak dicakup sinkronisasi.
3. Uji migrasi pada salinan PostgreSQL. Kolom rpps.promes_slot dan diniyyah_class_journals.rpp_id boleh kosong untuk riwayat lama. Pastikan jumlah dan isi data lama tetap sama, indeks unik jurnal aktif tetap bersyarat, dan PDF dapat dibuka. Jangan menebak pekan berdasarkan nama file.
4. Uji sinkronisasi pada salinan, periksa konflik dan cocokkan kembali berkas. Uji jurnal reguler, pengganti dan Tafsir. Hentikan penerapan bila ada selisih yang belum dijelaskan.
5. Saat peralihan, jeda penulisan dan pekerja sinkronisasi, ambil cadangan terakhir, periksa perubahan terakhir, lalu jalankan migrasi dan rilis aplikasi sekolah. Lanjutkan layanan setelah verifikasi. Jika rilis gagal, kembalikan versi kode sambil mempertahankan kolom baru dan data sumber. Jangan menjalankan migrasi ulang dari nol atau menimpa data baru dengan cadangan lama.

Untuk batch terverifikasi, ikuti [prosedur rilis dan rollback](RPP_RELEASE.md). Panduan sinkronisasi berikut hanya untuk instalasi lain tanpa batch tersebut.

## Konfigurasi

Set token API dan secret webhook yang sama pada kedua deployment:

```env
# Project RPP
SCHOOL_INTEGRATION_API_TOKEN=<token-acak-panjang>
SCHOOL_INTEGRATION_WEBHOOK_URL=https://sekolah.example/api/integrations/rpp/webhook
SCHOOL_INTEGRATION_WEBHOOK_SECRET=<secret-hmac-acak>

# Aplikasi sekolah
RPP_SYNC_ENABLED=true
RPP_SOURCE_URL=https://rpp.example
RPP_SOURCE_API_TOKEN=<token-acak-panjang>
RPP_SYNC_WEBHOOK_SECRET=<secret-hmac-acak>
```

Jalankan `php artisan optimize:clear`, pastikan worker queue aktif, lalu lakukan initial sync dengan `php artisan rpp:sync-source`. Scheduler merekonsiliasi perubahan tiap lima menit.

## Konflik pemetaan

Master guru, mapel, kelas, dan penugasan tidak dibuat oleh sinkronisasi. Konflik muncul pada **Kurikulum & RPP → Sinkronisasi RPP**. Admin dapat memperbaiki master agar pencocokan otomatis berhasil atau menyimpan pemetaan eksplisit:

- `teacher`: ID guru Project RPP → ID `teachers` aplikasi sekolah.
- `class_subject`: `<ID mapel Project RPP>|<ID kelas Project RPP>` → ID `diniyyah_class_subjects` aplikasi sekolah.
