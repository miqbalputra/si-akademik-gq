# Program Semester Diniyyah

## Persiapan semester

1. Admin membuat periode dengan tanggal mulai dan akhir. Tanggal mulai sejak 1 Januari 2027 mengaktifkan Promes untuk Mustawa 1–6. Periode tanpa tanggal mulai tidak ikut. Jangan mengubah periode lama untuk memulai semester baru.
2. Pastikan kelas memiliki Mustawa yang dikenali, gender yang benar, dan mapel aktif. Gunakan ID mapel yang sama untuk seluruh kelas paralel. Tetapkan guru aktif dengan akun guru dan masa tugas yang sesuai.
3. Admin atau Kabag Diniyyah membuka **Program Semester** dan memilih penyusun tiap mapel per Mustawa. Penugasan ini terpisah dari KKM dan arsip RPP.
4. Guru menyimpan draf atau mengajukan tujuan, 1 atau 2 JP per pekan, bab, dan materi setiap pekan efektif. Admin atau Kabag dapat meminta revisi dengan catatan. ACC mengunci rencana. Selesaikan ACC sebelum jurnal pertama.
5. Pilih jadwal, lalu pekan dari Promes yang sesuai saat mengisi jurnal. Tulis materi aktual. Untuk Tafsir serentak, pilih pekan setiap kelas yang dicentang.

## Matriks materi dan pekan

- Di aplikasi, mulai dari satu BAB dan satu materi. Tambahkan atau hapus BAB dan materi sesuai kebutuhan. Simpan draf untuk melanjutkan nanti. Sebelum pengajuan, lengkapi atau hapus baris yang kosong.
- Blangko awal Excel memiliki 31 baris dengan empat blok BAB (8, 8, 7, 8 baris). Ruang diperluas saat draf memiliki BAB atau materi tambahan. Baris cadangan boleh kosong dan tidak ditampilkan saat impor. Periksa tanda “Isi” di baris 8 serta sel merah.
- Tandai X pada satu atau beberapa pekan untuk tiap materi. Satu pekan boleh berisi beberapa materi. Saat diajukan, semua pekan efektif harus terisi. Kolom kegiatan dan libur tidak bisa ditandai.
- Di Excel, isi JP di B6 dan tujuan di B7. BAB dan materi dimulai dari A11 dan B11. Kalender dimulai dari C. Gunakan templat yang diunduh dari draf yang sama. Berkas lama yang masih sesuai versi draf dibaca menurut urutan pekan lama.
- Data lama dikonversi untuk tampilan tanpa mengubah tabel. Saat disimpan, weeks._matrix memuat baris dan tanda. Entri numerik weeks tetap berisi ringkasan per pekan yang dipakai RPP, jurnal, dan laporan. ID penugasan, kalender dan promes_slot tetap sama.
- Rilis ini tidak memerlukan migrasi. Jika kembali ke aplikasi lama, hindari penyuntingan Promes dengan formulir lama agar tata letak matriks tidak tertimpa.

## Membaca grafik

- Cakupan Promes adalah jumlah pekan efektif dengan sedikitnya satu jurnal aktif dibagi seluruh pekan efektif. Satu pekan yang diulang tetap dihitung sekali.
- Capaian KBM adalah jumlah JP yang terpenuhi dibagi target JP semester. Setiap pekan menyumbang paling banyak target JP pekan itu. Contoh untuk target 2 JP, dua jurnal masing-masing 1 JP pada pekan sama memenuhi dua JP dan satu pekan.
- JP aktual mencakup pengulangan dan kegiatan khusus. Libur tidak dapat dipilih. Kegiatan khusus tidak masuk penyebut atau pembilang kedua grafik.
- Draf dan jurnal tervalidasi masuk hitungan. Jurnal diarsipkan tidak dihitung. Saat guru menyunting jurnal, jumlah pengulangan mengecualikan jurnal tersebut.
- Ringkasan menggabungkan pembilang dan penyebut semua kelas sesuai filter yang sudah memiliki Promes disetujui. Kosongkan filter kelas untuk membandingkan Ikhwan dan Akhwat.

## Kalender dan rilis

Kalender Januari–Juni 2027 mengikuti dua blangko, dengan Mustawa 6 berakhir Mei. Periode sejak Juli 2027 memakai interval tujuh hari mulai tanggal awal hingga tanggal akhir, tanpa pengecualian hari libur otomatis. Bila akhir periode kosong, sistem memperkirakan enam bulan. Kalender disimpan saat penugasan pertama.

Sebelum rilis, buat cadangan basis data yang dapat dipulihkan. Uji migrasi 2026_12_27_000001_add_diniyyah_promes pada salinan terisolasi. Bandingkan jumlah jurnal, isi kolom lama, serta sampel jurnal dan RPP sebelum dan sesudah. Migrasi menambah tabel diniyyah_promes dan kolom opsional promes_slot tanpa mengisi ulang jurnal. Terapkan migrasi sebelum membuka menu baru. Untuk membatalkan rilis, pertahankan tabel dan kolom tersebut. Migrasi menolak penghapusan otomatis. Jika sudah ada jurnal baru, hentikan penulisan jurnal periode baru selama pemulihan agar jurnal tidak kehilangan kaitan Promes.
