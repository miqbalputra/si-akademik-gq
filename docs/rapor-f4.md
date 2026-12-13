# Rapor otomatis dari Legger

Admin dapat memantau peringkat lintas kelas beserta unduhan Excel/PDF melalui **Leger & Rapor → Peringkat Semua Kelas**. Lihat [panduan peringkat admin](peringkat-admin.md).

## Alur Nilai & Rapor

Di **Portal Guru → Rapor → Alur Nilai & Rapor**, pilih kelas dan semester. Jika wali kelas hanya punya satu kelas wali pada semester aktif, kelas itu langsung tampil. Bagian **Langkah berikutnya** menunjukkan satu tindakan utama. Di bawahnya, wali kelas dapat melihat penilaian Diniyyah yang masih perlu perhatian, status pemeriksaan Tahfidz, atau nama santri dan kendala cetaknya setelah rekap dikunci.

| Tahap | Pelaksana dan syarat melanjutkan |
| --- | --- |
| Pilih kelas | Guru melihat kelas tempat ia ditugaskan mengisi nilai atau menjadi wali kelas. Pengisian final Tahfidz juga punya pilihan kelas sesuai cakupan akun guru yang sudah berlaku. |
| Lengkapi nilai | Guru pengampu mengisi mapel di kelas tugasnya. Halaman input Praktik Ibadah otomatis membuka pengisian nama ujian jika masih kosong. Nama bisa diisi setelah menyimpan draf, dan wajib lengkap sebelum pengajuan nilai. Suluk diisi wali kelas. KKM Suluk dan Praktik Ibadah mengikuti ketetapan sekolah 70 untuk periode dengan alur KKM aktif. Admin atau Kabag Diniyyah memvalidasi dari **Monitoring Nilai**. |
| Tinjau leger | Wali kelas memeriksa nilai Tahfidz dan presensi, lalu membuka draf leger atau membuatnya jika belum ada. Draf gabungan diperbarui otomatis saat dibuka. Leger hanya dapat dikunci setelah nilai seluruh santri lengkap 100%, nama ujian Praktik Ibadah terisi, dan pemeriksaan sumber lulus. Penguncian membuat rapor yang belum ada. |
| Lengkapi rapor | Wali kelas membuka **Rapor kelas → Tinjau rapor**, lalu menyimpan draf pelengkap. Admin menentukan tanggal rapor di **Data Sekolah → Periode**. Semester genap memerlukan keputusan kenaikan dan kelas tujuan jika naik kelas, sebelum rapor siap difinalkan. |
| Final & cetak | Wali kelas dapat mencetak rapor kelas yang siap. Admin atau Kabag Diniyyah mengunci dan menerbitkan dari **Rapor Diniyyah**. Kepala sekolah memiliki akses baca rapor. Wali santri hanya melihat rapor terbit milik anak yang terhubung dengan akunnya. |

Leger atau rapor yang telah terkunci mempertahankan snapshot dan riwayatnya. Rapor dari leger sebelum format gabungan tetap mengikuti jalur arsip. Pemeriksaan kelengkapan sebelum penguncian dan penerbitan F4 berlaku untuk rapor dari leger gabungan. Jika rapor F4 lama telanjur terkunci dengan pelengkap kosong, pengelola dapat memakai **Buka revisi** dengan alasan tercatat. Snapshot sebelumnya tetap tersimpan. Kegagalan satu rapor dalam tindakan massal membatalkan perubahan dalam tindakan itu. Perubahan panduan ini memakai skema yang sudah ada dan halaman panduan tidak menyimpan data nilai.

## Penggunaan oleh wali kelas

1. Buka **Leger Kelas Saya**, periksa kelengkapan nilai Diniyyah, praktik, Tahfidz, KKM, dan presensi.
2. Klik **Kunci rekap dan buat rapor** pada leger gabungan. Penguncian sekaligus membuat rapor santri aktif yang belum memiliki rapor. Keduanya berada dalam transaksi: kegagalan pembuatan rapor membatalkan penguncian dan seluruh penambahan dalam transaksi tersebut.
3. Buka **Rapor Kelas Saya** atau **Rapor kelas · F4** dari halaman leger.
4. Pilih **Tinjau rapor**. Tanggal ditentukan admin melalui **Data Sekolah → Periode → Tanggal Rapor**, wali kelas dari penugasan aktif, nama kepala/tempat penerbitan dari konfigurasi. Wali kelas dapat melengkapi catatan dan identitas tanda tangan, tetapi tidak mengubah tanggal, nilai atau KKM.
5. Untuk semester genap, lengkapi keputusan naik kelas, tinggal kelas, atau lulus. Kelas tujuan wajib diisi jika naik kelas. Keputusan ini sengaja tidak ditebak dari nilai.
6. Saat seluruh pelengkap tersedia, pilih **Cetak F4** atau **Unduh PDF F4**. Cetak/unduh seluruh kelas tersedia jika semua santri mempunyai rapor dan semua rapor siap.

Leger yang sudah terkunci sebelum fitur ini dipasang dapat diproses dengan **Buat rapor yang belum ada**. Tombol ini tidak menyegarkan rapor yang telah ada, termasuk draf lama.

Wali kelas hanya mendapat akses untuk kelas dan periode pada penugasan yang aktif. Penugasan yang berakhir mencabut akses. Orang tua tetap hanya dapat melihat rapor anak yang telah terbit; mereka tidak mendapat akses formulir pelengkap.

## Data lama

- Migrasi tambahan hanya menambahkan kolom nullable `academic_terms.report_issue_date` dan tabel baru `tahfidz_report_entries`. Tidak ada perintah mengubah/menghapus nilai lama, KKM, presensi, rapor atau backfill data.
- Semua jalur pembuatan dari portal, panel admin, dan job antrean memakai `ReportCardAutomation::createMissing()`. Rapor lama dilewati tanpa perubahan, apa pun statusnya.
- Lembar Excel sumber tidak disalin ke aplikasi. Layout JSON tidak berisi nilai contoh, formula Excel, identitas santri, atau nama wali kelas contoh. Logo dan gambar tanda tangan berasal dari template yang diberikan.
- Payload cetak tersimpan di `report_card_snapshots.snapshot_data.print`; nilai, KKM/revisi KKM, rata-rata kelas, Tahfidz, presensi dan identitas cetak dibekukan. Membuka/mencetak ulang rapor tidak membaca nilai terkini dari tabel sumber.
- Penyimpanan pelengkap membuat snapshot baru dan log aktivitas, dengan tetap menyimpan semua snapshot sebelumnya. Rapor terkunci/terbit menolak perubahan pelengkap.
- Rapor lama yang belum memiliki payload F4 menggunakan tampilan/cetakan arsip. PDF yang tersimpan tetap tersedia. Sistem tidak mengubahnya diam-diam menjadi format baru.
- Koreksi rapor terbit melalui **Buka revisi**, dengan alasan tercatat. Pengelola kemudian dapat memilih **Perbarui Nilai Revisi dari Leger**. Ini tindakan khusus untuk revisi; proses otomatis biasa tidak menimpa rapor. Pelengkap manual dan snapshot lama tetap disimpan.

Pengujian menggunakan SQLite `:memory:`. `Tests/TestCase.php` menolak menjalankan tes jika konfigurasi mengarah ke database aplikasi. Database operasional tidak dipakai untuk pengujian.

## Pemetaan template

Acuan: `SAMPLE RAPOR KELAS 5 AKHWAT - TA 2025-2026.xlsx`, SHA-256:

`621243eacbd22eb32270cb2f024a3604164021142f7991230bcff47f93f93e9f`

| Bagian | Sumber sistem | Penempatan template |
| --- | --- | --- |
| Semester ganjil | `academic_terms.semester = ganjil` | `CETAK SMT1`, area asli A4:Q56 |
| Semester genap | `academic_terms.semester = genap` | `CETAK SMT2`, area asli A4:Q58 |
| Nama/NIS/kelas/periode | Salinan identitas pada leger dan periode | D8, D9, D10, Q8, Q9 |
| Mapel dan nama Arab | Metadata penugasan/set penilaian yang disalin ke kolom leger | B16, E16 dan baris berikutnya |
| KKM | KKM beserta revisi yang tersimpan pada leger | H16 dan baris berikutnya |
| Nilai dan terbilang | Nilai sel leger, dibulatkan satu desimal | I16, J16 dan baris berikutnya |
| Rata-rata kelas per mapel | Rata-rata nilai tersimpan untuk mapel yang sama di leger tersebut | Q16 dan baris berikutnya |
| Rata-rata Diniyyah | Rata-rata nilai mapel reguler yang tampil, termasuk Suluk; praktik terpisah | I22, dua desimal |
| UAS Tahfidz/juz | `tahfidz_juz`, `tahfidz_uas` dari sel leger gabungan | A26, J26 |
| Harian Tahfidz | `tahfidz_sabaq`, `tahfidz_sabqi`, `tahfidz_manzil` | J28:J30 |
| Ujian praktik | Penugasan bermetode `practical` atau mapel praktik, beserta materi ujian | A33, J33; baris bertambah jika lebih dari satu |
| Jumlah nilai cetak | Jumlah nilai mapel, Tahfidz, dan ujian praktik yang tampil setelah pembulatan cetak | J35 |
| Peringkat | `combined_rank` yang sudah tersimpan di leger | Kalimat A36 |
| Presensi | `attendance_sick`, `attendance_permission`, `attendance_absent` pada leger | F39:F41 |
| Keputusan kenaikan | Pelengkap yang diputuskan wali kelas | N42/N43, hanya semester genap |
| Tanggal/tanda tangan | Pelengkap cetak yang dibekukan | Posisi berbeda mengikuti masing-masing sheet |

Flag tampil di rapor pada penugasan dan set penilaian disalin ke leger baru dan dihormati saat membentuk rapor. Tidak ada daftar tetap enam mapel maupun KKM kelas 5 yang ditanam di generator. Enam baris pada template adalah tata letak dasar, bukan pembatas penugasan.

Baris mapel/praktik bertambah sesuai data. Nama mapel, materi ujian atau catatan panjang dapat mempertinggi baris; bagian berikutnya dan tanda tangan bergeser bersama. Jika konten memerlukan skala kurang dari 80% skala dasar template, sistem meminta versi layout yang lebih panjang dan tidak menyatakan rapor siap cetak.

Formula template asli di A36 menyebut peringkat 1–2 pada semester ganjil dan 1–3 pada semester genap. Payload **rapor baru** bertanda `note_policy=top-three-v2` menyebut peringkat 1, 2, dan 3 pada kedua semester. Peringkat lainnya mendapat kalimat penyelesaian KBM. Payload lama mengikuti aturan tersimpan. Peringkat dan total resmi menggunakan leger final. Baris Jumlah Nilai pada F4 menjumlahkan angka yang tampil sampai satu desimal. Tahun ajaran rapor baru dibaca dari periode kelas dan dinormalisasi menjadi `YYYY/YYYY`. Semester cetak memakai `1 (Satu)` atau `2 (Dua)`.

## Nilai final Tahfidz dan pemeriksaan wali kelas

- Admin memilih **Cara mengisi nilai Tahfidz** pada **Data Sekolah → Periode**. Pengaturan berlaku per semester. Periode lama dan baru memakai penempatan halaqoh sebagai pengaturan awal.
- Pada mode **Menurut penempatan halaqoh**, Admin, Kabag Diniyyah, dan Kabag Tahfidz dapat menempatkan santri. Guru pengampu mengisi nilai anggota halaqohnya.
- Pada mode **Guru pilih santri sendiri**, guru memilih kelas lalu nama dan NIS santri. Pilihan santri yang sudah diambil guru lain menampilkan nama guru tersebut. Saat kelas terbuka, guru dapat memakai **Lepas pilihan** untuk melepas santri dan mengosongkan kelima isian Nilai Tahfidz Rapor. Guru yang memilih santri itu kembali mengisi dari awal. Pengosongan dicatat sebagai versi baru untuk audit.
- Kedua mode membatasi pengisian pada akun guru aktif dan santri dengan jenis kelamin yang sama. Saat kelas dipilih, daftar santri langsung tersedia dan opsi yang terkunci mencantumkan guru pengampunya. Nilai disimpan lewat formulir portal. Laporan Excel per kelas atau semua kelas guru memuat santri dengan nilai tersimpan beserta statusnya dan dapat diunduh sebelum nilai dikirim ke wali kelas.
- Guru menyimpan juz yang diujikan, nilai ujian, Sabaq, Sabqi, dan Manzil sebagai draf. Nilai dibatasi 0–100 dan angka nol sah. Bagian **Periksa nilai sebelum dikirim** memuat draf lengkap yang siap dikirim dari semua kelas guru pada semester yang dipilih. Guru memeriksa lima isian dan mencentang **Sudah benar** untuk setiap santri. Tombol kirim aktif setelah semua draf dalam daftar itu dicentang.
- Semua penyimpanan menghasilkan **versi baru** di tabel terpisah. Nilai pada tabel lama `tahfidz_uas_results` dan `tahfidz_semester_recaps` tidak ditimpa. Formulir lama yang sudah tertinggal versi ditolak agar tidak menimpa isian guru lain.
- Wali kelas membuka **Periksa nilai Tahfidz** dari leger atau Rapor Kelas Saya. Daftar memuat semua santri aktif di kelas, guru pengampu atau guru yang memilih santri, dan status nilai.
- Tombol **Sudah diperiksa** mencatat wali kelas serta waktunya pada versi baru. Setelah ada isian final khusus rapor, hanya versi terakhir yang sudah diperiksa yang boleh masuk Legger. Penyuntingan berikutnya membatalkan kesiapan pemeriksaan pada versi terbaru.
- Data lama yang sudah lengkap dan tervalidasi tetap dapat digunakan ketika belum ada isian final rapor baru, tanpa memaksa guru menyalin ulang atau mengubah data lama.
- Buka draf leger gabungan untuk meninjau nilai. Halaman aktif memeriksa perubahan setiap 20 detik dan saat kembali ke tab. Jika ada perubahan, halaman memuat ulang rekap. Sistem mengarsipkan versi sebelumnya sebelum menyinkronkan draf yang berubah. Tombol **Segarkan draf leger** di **Data belum sesuai?** hanya untuk cadangan.
- Setelah memeriksa nilai dan presensi, pilih **Kunci rekap dan buat rapor**. Jika versi draf berubah saat Anda meninjau, periksa ulang sebelum mengunci. Leger yang sudah terkunci, terbit, atau sedang direvisi tidak disinkronkan otomatis. Jika hanya Diniyyah yang dikunci, nilai Diniyyah tetap dilindungi saat Tahfidz diperbarui. Draf lama tanpa penanda sumber lengkap masih memerlukan pembaruan manual.
- Ketidakhadiran tetap berasal dari `student_attendances` aplikasi (Sakit/Izin/Alpa), direkap menurut periode dan enrollment, lalu dibekukan pada leger final. Perubahan presensi sebelum penguncian terdeteksi dan meminta penyegaran. Rapor lama tidak diganti dengan rekap live yang berbeda ketika dicetak ulang.

Tanggal rapor bukan tanggal akhir periode. Admin menetapkannya sendiri pada pengaturan periode; tanpa tanggal ini rapor baru belum siap cetak. Draf baru serta semua rapor terkunci atau terbit mengikuti tanggal terbaru dari periode masing-masing saat ditampilkan, dicetak atau diunduh ulang. Jika tanggal periode kosong, rapor terkunci dan terbit memakai tanggal tersimpan. Riwayat asli dan berkas yang sudah diunduh tidak berubah. Menyimpan pelengkap lain tidak mengubah tanggal arsip.

### Temuan formula Excel

Pada `NILAI SMT2!AB3`, formula `SUM(G3,H3,I3,J3,L3,V3,W3,X3,Y3,Z3,AA3)` melewatkan kolom K (Tajwid). Untuk baris contoh pertama, total tersimpan adalah 825,3; penjumlahan seluruh nilai yang ditampilkan menghasilkan 912,7.

Hasil cetak aplikasi menjumlahkan seluruh nilai yang tampil pada rapor, termasuk Tajwid ketika ditampilkan. Contoh PDF pembanding memakai angka cache di Excel sumber untuk memperlihatkan tampilan template asli.

## Ukuran dan cetak

Page setup Excel memakai `paperSize=14` (Folio), setara 8,5 × 13 inci / 215,9 × 330,2 mm. PDF terverifikasi mempunyai MediaBox 612 × 936 pt, satu halaman per santri. Skala dasar mengikuti sheet: 106% untuk SMT1 dan 103% untuk SMT2. Margin sumber kiri/kanan 6 mm, atas 9 mm.

Pada dialog printer pilih **Folio/F4 8,5 × 13 inci**, skala **100% / actual size**, dan matikan header/footer browser. Jangan memilih A4 atau Legal. Mesin cetak yang menamai F4 sebagai 210 × 330 mm perlu ukuran kertas khusus 215,9 × 330,2 mm agar mengikuti template ini.

Layout, warna, ukuran sel, garis, tipografi, gambar dan posisi diambil dari sheet asli. Teks nasihat dibuat membungkus agar tidak keluar dari bingkainya. Hasil lokal kedua semester telah dirender dan ditinjau secara visual. Kesamaan piksel dengan ekspor Microsoft Excel dan hasil fisik printer belum diuji. Font pengganti pada server Linux dapat mengubah bentuk huruf; image Docker memasang Carlito, Liberation dan font Arab. Jika harus identik dengan font Microsoft pada template (Calibri/Ebrima), server perlu font tersebut dengan lisensi yang sesuai.

Penyesuaian tampilan cetak: area rapor dipusatkan secara horizontal menggunakan lebar **setelah skala cetak**, sehingga margin kiri dan kanan seimbang pada kedua semester maupun saat jumlah mapel bertambah. Logo cetak memakai aset PNG transparan `griya-quran-transparent.png`, melalui konfigurasi `report-cards.logo_file`; gambar hasil ekstraksi Excel tetap disimpan sebagai sumber asli.

Gambar tanda tangan kepala dari template hanya tampil jika nama kepala sama dengan nama penandatangan pada template. Mengganti nama kepala menyembunyikan gambar tersebut sehingga tanda tangan milik orang lama tidak melekat pada nama baru.

## Struktur implementasi

| Berkas/komponen | Tanggung jawab |
| --- | --- |
| `DiniyyahLedgerGenerator` | Membekukan metadata penugasan, flag tampil, nama Arab, nilai dan KKM pada leger |
| `DiniyyahLedgerWorkflow` | Penguncian leger serta pemicu pembuatan rapor dalam transaksi yang sama |
| `ReportCardAutomation` | Pembuatan idempoten tanpa menimpa data; jalur khusus penyegaran revisi |
| `ReportCardGenerator` | Menyalin baris leger ke rapor dan snapshot dengan penguncian database |
| `ReportCardTemplateData` | Menyusun payload cetak, rata-rata reguler/kelas, terbilang dan pemeriksaan pelengkap |
| `ReportCardTemplateRenderer` | Memetakan payload ke geometri sheet sesuai semester |
| `ReportCardPrintOptions` | Menyimpan pelengkap dengan snapshot baru dan audit |
| `ReportCardPrintService` | Pratinjau, kesiapan dan PDF Chromium untuk satu/seluruh kelas |
| `TahfidzReportWorkflow` | Input final berdasarkan gender, kontrol versi dan pemeriksaan wali kelas |
| `TahfidzReportSources` | Memilih versi final yang diperiksa atau sumber lama tervalidasi, tanpa menulis ke sumber lama |
| `TahfidzReportController` | Daftar input guru dan monitoring semua santri kelas untuk wali kelas |
| `ReportCardPolicy` + `DiniyyahLedgerAccess` | Izin per penugasan wali kelas, pengelola dan orang tua |
| `resources/report-cards/layout-v1.json` dan PNG | Layout tersanitasi serta gambar template asli |
| `resources/views/report-cards/template-print.blade.php` | Satu layout HTML untuk cetak browser dan PDF |
| `config/report-cards.php` | Ukuran kertas, default penerbitan, versi layout dan lokasi Chromium |
| `tests/Feature/ReportCardF4Test.php` | Integrasi otomatisasi, arsip, izin, pelengkap, ekspansi layout dan PDF |

## Pemasangan dan pemeliharaan

Migrasi yang diperlukan saat deployment: `2026_11_17_120000_add_report_input_settings.php`. Jalankan melalui prosedur deployment/backup proyek yang sudah ada, sebelum kode baru melayani request; lalu admin mengisi tanggal rapor pada periode yang digunakan. Migrasi ini diuji pada SQLite dalam memori. Database operasional tidak dimigrasikan atau diubah selama pekerjaan implementasi lokal ini. Jangan menjalankan `migrate:fresh`, rollback, atau seeder ulang pada database yang berisi data sekolah.

Rollback migrasi ini juga menolak berjalan jika tabel isian final atau tanggal rapor sudah terisi, agar data fitur baru tidak ikut terhapus ketika kode dikembalikan.

Deploy kode melalui prosedur proyek yang sudah ada; rebuild image Docker agar font tambahan tersedia, muat ulang worker antrean/Octane dan cache konfigurasi sesuai prosedur deployment.

Konfigurasi opsional terdapat pada `.env.example`: `REPORT_CARD_CHROMIUM_BINARY`, `REPORT_CARD_ISSUE_PLACE`, `REPORT_CARD_PRINCIPAL_NAME`, `REPORT_CARD_PRINCIPAL_TITLE`. Chromium dideteksi otomatis pada Docker dan instalasi Chrome/Edge Windows. PDF memakai direktori sementara acak dan dibersihkan sesudah render. Berkas PDF bersifat privat.

Layout versi lama harus tetap disimpan. Untuk mempelajari template pengganti:

```powershell
php tools/report-cards/extract-template.php 'lokasi-template-baru.xlsx' 'direktori-keluaran-baru'
```

Extractor membaca Excel tanpa mengubahnya dan menolak menimpa layout yang sudah ada. Buat versi renderer/layout baru untuk perubahan bentuk; jangan mengganti `layout-v1.json` yang dipakai arsip. Sesuaikan pemetaan posisi jika struktur sheet baru berbeda, lalu verifikasi kedua semester serta kelas dengan jumlah mapel dan praktik berbeda.

Pemeriksaan terkait:

```powershell
php artisan test --compact --filter='ReportCard|Tahfidz|DiniyyahLedger|DiniyyahKkm|AttendanceRecap'
php vendor/bin/pint --dirty --test
```

Rujukan pustaka yang diperiksa: [transaksi dan penguncian Laravel 13](https://github.com/laravel/docs/blob/13.x/queries.md), [pembacaan template PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet/blob/master/docs/topics/reading-and-writing-to-file.md), [font Carlito Alpine](https://pkgs.alpinelinux.org/package/v3.23/community/armhf/font-carlito).

## Urutan mata pelajaran per semester

Di **Rapor → Pengaturan Mapel Rapor**, pilih periode dan **Semua kelas**. Isi nomor unik dari kecil ke besar, lalu pilih **Simpan urutan dan nama Arab**. Sebelum penyimpanan pertama, urutan per kelas tetap berlaku. Daftar awal mengikuti urutan tampil master mapel.

Draf F4 memakai urutan bersama di tiap bagian. Mapel yang tidak ada atau disembunyikan dilewati dan nomor cetak berurutan. Mapel baru yang belum diatur muncul di akhir bagiannya. Pilihan tampil tetap diatur per kelas. Admin mengisi nama Arab satu kali di **Semua kelas → Simpan urutan dan nama Arab**. Nama mengikuti ID mapel di semua draf F4 lintas semester. Jika dikosongkan, draf memakai nama lama kelas atau nama bawaan mapel. Rapor terkunci atau terbit tetap memakai susunan yang tersimpan.

Migrasi tambahan `2026_12_14_120000_create_report_card_subject_orders_table.php` membuat tabel baru tanpa menulis ulang data rapor.

Migrasi `2026_12_14_121000_create_report_card_subject_names_table.php` menambahkan tabel nama cetak tanpa mengubah master mapel atau rapor lama.

## Nama wali kelas pada cetakan

Nama, gelar, dan sapaan mengikuti profil guru saat rapor dibuka atau dicetak ulang, termasuk setelah dikunci dan diterbitkan. Rapor memakai ID guru yang tercatat saat dibuat. Jika belum ada ID, nama tanpa sapaan dan gelar dicocokkan dengan penugasan kelas pada periode dan tanggal pembuatan rapor. Jika tidak ada kecocokan tunggal, nama tersimpan tetap dipakai. File PDF yang telah diunduh tidak berubah.
