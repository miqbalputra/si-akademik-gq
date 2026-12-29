# Uji ulang sinkronisasi RPP — 29 Desember 2026

Belum ada push, redeploy, penulisan ke production, atau pengulangan antrean production. Kedua paket dibuat di salinan Git terpisah tanpa remote. Gunakan bersama, bukan dengan menggandakan patch lama.

## Perubahan

- RPP lama, basis 61e4c0e403038a5f19884dbf8e80f605d7abf26d. Proxy menerima permintaan backend dengan token integrasi yang sah khusus untuk empat pola rute jurnal perubahan, detail RPP, PDF dan detail Promes. Handler tetap memeriksa token. Halaman guru tetap membutuhkan login.
- Sekolah, basis bf4433c755eb8fc0a20411831d6c28706578c575. Paket lengkap mencakup paket final sebelumnya. Perintah replay membandingkan pekerjaan terhadap data peristiwa dan sidik 48 ID batch. Tidak menjalankan deserialisasi payload antrean atau retry global. Status terminal dicek sebelum pemrosesan. Konflik, respons tidak sesuai, dan kegagalan salin PDF tidak dicatat sebagai sukses. Pertemuan dan data asli dokumen impor yang sama versinya tidak dibuat ulang.
- Gunakan sekolah-lengkap.patch dari basis Git atau sekolah-delta.patch dari tree final sebelumnya a00a2ad5c5aefaa045d8d1cb8bcb06a978e1d088. Jangan menerapkan keduanya. RPP lama menggunakan rpp-lama.patch dari basis di atas.

## Bukti pengujian

Dua pemulihan PostgreSQL terpisah dari snapshot 29 Desember 14.19 WIB. MariaDB 12.3 lokal memakai dump produksi MariaDB 11 dan Prisma skema MySQL. API Next.js lokal dan Laravel memakai token uji sementara. Kode lama mengembalikan pengalihan 307 meski token uji benar. Setelah perbaikan, HTTP 200 JSON. Delapan kombinasi rute dengan token kosong atau salah ditolak HTTP 401. Login web tetap 307. Sembilan halaman menghasilkan 143 ID entitas unik, tanpa pengulangan.

Kedua uji mendapati 48 pekerjaan gagal untuk 38 dokumen. Sebanyak 46 pekerjaan dari 36 dokumen diproses. Dua pekerjaan untuk dua dari 19 PDF lama tetap dikecualikan dan ditandai skipped_pdf. Peristiwa penghapusan tetap terarsip. Pemutaran ulang kedua kali menghasilkan nol tertunda. Rekonsiliasi awal membaca 143 entri dengan nol konflik dan putaran berikutnya nol entri. Ini bukan 143 RPP baru. Seluruh 48 baris failed_jobs dipertahankan sebagai riwayat. Status penanganan berada di rpp_sync_events.

Audit membandingkan seluruh isi 3.281 baris di sembilan tabel sebelum dan sesudah replay dengan EXCEPT ALL. Tidak ada tambahan, perubahan atau kehilangan pada tabel tersebut. Masih ada 87 RPP, 270 pertemuan, 87 penilaian, 37 referensi Promes dan 2.554 jurnal. Dari 41.714 baris awal, hanya status 48 event dan satu baris posisi sinkronisasi yang berubah. Tidak ada RPP duplikat, tidak ada urutan pertemuan ganda dan tidak ada RPP kosong untuk PDF yang dikecualikan.

Regresi terarah sekolah lulus 161 tes dan 889 pemeriksaan. Sepuluh tes bawaan RPP lama lulus pada klien SQLite yang sesuai dengan fixture tes tersebut. Uji integrasi menggunakan MariaDB. TypeScript, lint proxy dan build aplikasi lama lulus. Ada peringatan cakupan pelacakan berkas Turbopack pada upload-storage. Uji HTTP memakai server pengembangan. Menjalankan server dari build lokal diblokir kebijakan eksekusi, sehingga belum diverifikasi pada runtime hasil build. Jangan menyamakan pengujian lokal dengan hasil di server aktif.

## Urutan aman setelah persetujuan terpisah

1. Verifikasi ulang backup kedua database dan semua volume saat penulisan dihentikan sementara. Bila data berubah, tinjau ulang batch dan pemetaan. Jeda scheduler, worker dan webhook RPP selama peralihan. Pertahankan aplikasi dan image sebelumnya.
2. Periksa Dockerfile RPP lama dan prisma/seed.ts. Startup menjalankan seed yang dapat mengubah password Admin sesuai environment. Hindari seed ulang pada database aktif tanpa keputusan eksplisit. Jangan membuka API yang sudah diperbaiki kepada worker sekolah versi lama sebelum penanda PDF dan pemetaan tersedia.
3. Ikuti RPP_RELEASE.md untuk migrasi dan impor. Pastikan 87 RPP, 19 pengecualian, 37 referensi Promes, dan audit data lama cocok. Pastikan URL dan token kedua sisi cocok melalui pengujian autentikasi di jaringan target. Jangan mengirim kunci lewat chat.
4. Dengan worker lain tetap dijeda, jalankan pemeriksaan php artisan rpp:replay-reviewed --database="$DB_TARGET". Hanya bila seluruh syarat dan izin terpenuhi, tambahkan --apply. Perintah memproses satu event per transaksi. Jika berhenti, tinjau error dan lanjutkan secara terkendali. Jangan menjalankan queue:retry all atau menghapus failed_jobs.
5. Audit status dan isi dokumen sebelum rekonsiliasi menyeluruh yang disetujui dengan php artisan rpp:sync-source. Ulangi untuk memeriksa idempotensi. Jangan membuka layanan jika ada selisih. Bila perlu rollback, tahan sinkronisasi, simpan keadaan terbaru, pulihkan kode dua sisi beserta konfigurasi sebelumnya, pertahankan kolom dan data impor. Jangan menimpa data baru dengan dump lama.

Bukti tersedia di endpoints.log, preflight.log, replay-verify.log, repeat-verify.log, sync-verify.log, delta-verify.log, audit-verify.txt, counts.txt, reg-final.log, rpp-sqlite.log dan build-rpp.log.
