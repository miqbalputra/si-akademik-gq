# Program Semester Diniyyah

## Persiapan semester

1. Admin membuat periode dengan tanggal mulai dan akhir. Tanggal mulai sejak 1 Januari 2027 mengaktifkan Promes untuk Mustawa 1–6. Periode tanpa tanggal mulai tidak ikut. Jangan mengubah periode lama untuk memulai semester baru.
2. Pastikan kelas memiliki Mustawa yang dikenali, gender yang benar, dan mapel aktif. Gunakan ID mapel yang sama untuk seluruh kelas paralel. Tetapkan guru aktif dengan akun guru dan masa tugas yang sesuai.
3. Admin atau Kabag Diniyyah membuka **Program Semester** dan memilih penyusun tiap mapel per Mustawa. Penugasan ini terpisah dari KKM dan arsip RPP.
4. Guru menyimpan draf atau mengajukan tujuan, 1 atau 2 JP per pekan, bab, dan materi setiap pekan efektif. Admin atau Kabag dapat meminta revisi dengan catatan. ACC mengunci rencana. Selesaikan ACC sebelum jurnal pertama.
5. Pilih jadwal, lalu pekan dari Promes yang sesuai saat mengisi jurnal. Tulis materi aktual. Untuk Tafsir serentak, pilih pekan setiap kelas yang dicentang.

## Membaca grafik

- Cakupan Promes adalah jumlah pekan efektif dengan sedikitnya satu jurnal aktif dibagi seluruh pekan efektif. Satu pekan yang diulang tetap dihitung sekali.
- Capaian KBM adalah jumlah JP yang terpenuhi dibagi target JP semester. Setiap pekan menyumbang paling banyak target JP pekan itu. Contoh untuk target 2 JP, dua jurnal masing-masing 1 JP pada pekan sama memenuhi dua JP dan satu pekan.
- JP aktual mencakup pengulangan dan kegiatan khusus. Libur tidak dapat dipilih. Kegiatan khusus tidak masuk penyebut atau pembilang kedua grafik.
- Draf dan jurnal tervalidasi masuk hitungan. Jurnal diarsipkan tidak dihitung. Saat guru menyunting jurnal, jumlah pengulangan mengecualikan jurnal tersebut.
- Ringkasan menggabungkan pembilang dan penyebut semua kelas sesuai filter yang sudah memiliki Promes disetujui. Kosongkan filter kelas untuk membandingkan Ikhwan dan Akhwat.

## Kalender dan rilis

Kalender Januari–Juni 2027 mengikuti dua blangko, dengan Mustawa 6 berakhir Mei. Periode sejak Juli 2027 memakai interval tujuh hari mulai tanggal awal hingga tanggal akhir, tanpa pengecualian hari libur otomatis. Bila akhir periode kosong, sistem memperkirakan enam bulan. Kalender disimpan saat penugasan pertama.

Sebelum rilis, buat cadangan basis data yang dapat dipulihkan. Uji migrasi 2026_12_27_000001_add_diniyyah_promes pada salinan terisolasi. Bandingkan jumlah jurnal, isi kolom lama, serta sampel jurnal dan RPP sebelum dan sesudah. Migrasi menambah tabel diniyyah_promes dan kolom opsional promes_slot tanpa mengisi ulang jurnal. Terapkan migrasi sebelum membuka menu baru. Untuk membatalkan rilis, pertahankan tabel dan kolom tersebut. Migrasi menolak penghapusan otomatis. Jika sudah ada jurnal baru, hentikan penulisan jurnal periode baru selama pemulihan agar jurnal tidak kehilangan kaitan Promes.
