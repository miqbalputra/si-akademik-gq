# Panduan Deploy ke Coolify

Aplikasi: **SI Akademik GQ** (Laravel 13 + Filament 5 + Octane/FrankenPHP).
Image dibangun dari `Dockerfile` (base `dunglas/frankenphp:1.14.2-php8.4.29-alpine`,
PHP 8.4.29). Server
`octane:start --server=frankenphp` dipakai sebagai entrypoint runtime via
`docker-entrypoint.sh`.

> Prinsip penting: secret & konfigurasi lingkungan **tidak** di-bake ke image. Semua
> di-injeksi Coolify sebagai environment variable saat container start. Entry point
> otomatis menjalankan `config:cache`, `route:cache`, `view:cache`, `event:cache`,
> dan `storage:link` setiap container up. Migrasi otomatis **nonaktif secara default**.

## Rilis optimasi pada instalasi yang sudah berjalan

1. Pertahankan resource PostgreSQL, APP_KEY, volume dan path storage, serta bucket lama.
   Jangan membuat ulang resource di langkah 0. Catat image/commit sebelumnya.
   Pastikan backup database dan file terbaru berhasil dipulihkan di lingkungan terpisah.
2. Periksa perubahan kode dan migrasi tertunda sebelum rilis. Jika ada migrasi yang
   dibutuhkan aplikasi, hentikan rilis optimasi dan tinjau perubahan skema secara terpisah.
   Gunakan `RUN_MIGRATIONS=false` dan `SKIP_MIGRATIONS=true`. Periksa juga perintah
   pre/post-deploy Coolify agar tidak menjalankan migrasi, seeder atau reset.
3. Uji di staging dengan database dan storage terpisah, tanpa kredensial produksi.
   Gunakan build cache. Bandingkan build pertama dan kedua setelah perubahan kecil
   pada controller. Layer `composer install` dan `npm ci` seharusnya tetap tersimpan
   bila builder dan input dependensi sama. Build Vite masih memindai PHP dan Blade.
4. Biarkan `OCTANE_WORKERS=auto` untuk baseline. Bila RAM terbatas dan jumlah worker
   aktual lebih dari dua, uji `OCTANE_WORKERS=2` di staging. Bandingkan RAM puncak,
   latensi dan error saat login, input nilai, ekspor Excel, PDF Arab dan antrean RPP.
   Kembalikan ke `auto` jika latensi memburuk. Pastikan upload lama dapat dibaca.
5. Saat rollback gunakan image lama dengan volume, APP_KEY dan database yang sama.
   Pertahankan `SKIP_MIGRATIONS=true` karena entrypoint lama otomatis bermigrasi.
   Jangan me-restore backup di atas data aktif hanya untuk rollback aplikasi.

---

### Kapasitas ekspor PDF dan Excel

Setiap kontainer secara default menerima dua pembuatan dokumen HTTP bersamaan
(`EXPORT_HTTP_SLOTS=2`, rentang 1–16). Saat penuh, permintaan menunggu maksimal
`EXPORT_HTTP_WAIT_MS=2000` (rentang 0–5000 ms), lalu menerima HTTP 503 dengan
`Retry-After: 5`. Pengguna perlu mencoba lagi. Permintaan tersebut tidak masuk
antrean dan tidak mengulang perubahan data secara otomatis.

- Batas berlaku bersama untuk rute yang memakai `LimitDocumentExports`. Worker
  antrean tetap berjalan terpisah. Hitung kebutuhan RAM worker dan PostgreSQL
  saat menentukan kapasitas. Beberapa replika dengan penyimpanan lokal masing-masing
  memiliki batas sendiri.
- Pastikan `bootstrap/cache` lokal dan dapat ditulis. Berkas `export-*.lock`
  kosong dan boleh tetap ada setelah ekspor. Jangan hapus selama proses berjalan.
  Kunci dilepas saat handle ditutup atau proses berakhir.
- Uji di staging dengan cetak satu kelas, ekspor Excel dan akses halaman biasa
  bersamaan. Pantau puncak RAM kontainer, durasi dan banyaknya 503. Jika RAM
  terbatas, uji satu slot. Jaga agar worker web masih tersedia untuk halaman biasa.
  Setel waktu tunggu ke 0 jika permintaan yang menunggu menghambat navigasi.

## GitHub Actions dan image siap pakai

Alur ini disiapkan untuk Linux **amd64**. Untuk VPS ARM64, sesuaikan platform
build dan runner pengujian sebelum menggunakan image. Langkah 0–4 di bawah
menjelaskan instalasi baru dari Git. Untuk pindah dari aplikasi yang sudah ada,
gunakan panduan ini dan pertahankan resource data yang lama.

### Sebelum push pertama

Periksa dan nonaktifkan auto-deploy Git pada aplikasi lama di Coolify, termasuk
webhook lama. Workflow baru tidak dapat mencegah Coolify bereaksi sendiri pada push.
Jangan sambungkan dua aplikasi aktif ke antrean, database atau volume produksi.
Periksa backup PostgreSQL, file, APP_KEY dan akses bucket. Uji restore terpisah
dan simpan tag image lama atau commit terakhir yang sudah terbukti bekerja.

### Pilihan workflow `.github/workflows/coolify.yml`

| Pemicu | Hasil |
|---|---|
| PR ke main atau Run workflow → verify | Build dan tes, tanpa publikasi GHCR atau webhook |
| Push ke main atau Run workflow → publish dari main | Build, tes, lalu unggah satu tag rilis unik ke GHCR. Tag coolify tetap sama |
| Run workflow → deploy dari main | Hanya bila sakelar aktif. Build, tes, publikasi, persetujuan environment bila dikonfigurasi, promosi ke tag coolify, lalu permintaan rollout |

Build memakai cache GitHub Actions. Job verifikasi menjalankan tes di kontainer
terpisah tanpa jaringan dengan SQLite dalam memori dan APP_KEY sekali pakai.
Runner yang sama mengunggah image setelah semua tes berhasil, tanpa artefak
tar. Push tidak memanggil webhook. Untuk Coolify di LAN gunakan Docker Image
dengan tag unik dari ringkasan run dan lakukan rollout manual setelah verifikasi.
Pertahankan port runtime yang sedang digunakan. Jangan simpan data
produksi atau secret di Git. Kredensial DB dan APP_KEY asli tidak diperlukan di CI.

### Konfigurasi sebelum mengizinkan CD

1. Pilih **publish** saat sudah siap menguji registry. Pastikan package
   `ghcr.io/<pemilik>/<repo>` privat, terhubung dengan repo dan mengizinkan
   GitHub Actions menulis package. Nama image huruf kecil. Catat tag lengkap
   `sha-<commit>-<run>-<attempt>` dari ringkasan workflow.
2. Di staging gunakan sumber **Docker Image**, registry GHCR dengan token
   baca package saja, tag rilis unik, port 8000 dan health check `/up`.
   Gunakan DB dan storage terisolasi. Matikan integrasi eksternal produksi.
   Uji login, antrean, scheduler, rapor, Tasmi’, ekspor Excel dan rollback.
3. Khusus mode deploy via webhook, siapkan sumber Docker Image yang mengikuti tag `coolify`.
   Tag itu baru dibuat pada promosi pertama. Hindari auto-update registry atau
   pemicu kedua. Pertahankan APP_KEY, konfigurasi runtime, volume, domain, DB,
   jaringan dan bucket asli. Jangan override CMD/entrypoint. Gunakan
   `RUN_MIGRATIONS=false` dan `SKIP_MIGRATIONS=true`. Periksa perintah pre/post-deploy.
4. Batasi environment GitHub `production` ke main dan pasang required reviewer
   bila tersedia. Simpan secret environment `COOLIFY_WEBHOOK` berupa URL HTTPS
   authenticated deploy webhook **satu aplikasi** dan `COOLIFY_TOKEN` dengan
   izin deploy minimum. Jangan gunakan webhook berbasis tag untuk banyak aplikasi.
   Biarkan variable **repository** `ENABLE_COOLIFY_DEPLOY` kosong atau false
   selama persiapan. Nilai persis `true` membuka opsi deploy manual.
5. Sesudah promosi, periksa rollout di Coolify sampai sehat. Respons webhook
   hanya mengonfirmasi penerimaan permintaan. Jangan mulai promosi berikutnya
   sebelum selesai. Bila webhook gagal setelah tag berpindah, periksa status
   dan tag terlebih dahulu. Rollback dengan memilih tag rilis unik sebelumnya
   di Coolify, tanpa mengganti DB atau volume. Jangan lupa bahwa tag `coolify`
   tetap menunjuk ke rilis baru sampai dipromosikan ulang.

### Worker dan scheduler

- Setiap kontainer menjalankan satu scheduler dan satu worker antrean.
  `QUEUE_CONNECTION=sync` tidak membutuhkan worker. Untuk instalasi satu VPS,
  jangan tambahkan worker/scheduler kedua tanpa meninjau pekerjaan terjadwal.
- Worker memeriksa batas 128 MiB setelah pekerjaan selesai dan didaur ulang
  setelah 50 tugas atau satu jam. Ini bukan batas RAM seluruh kontainer.
  Timeout default 120 detik, sedangkan job dapat menentukan timeout sendiri.
  Periksa log bila worker terus dimulai ulang. Pastikan hanya satu scheduler
  mengerjakan backup dan sinkronisasi selama pergantian versi.
- Database dan Redis memakai `retry_after` minimal 360 detik, di atas timeout
  terpanjang 300 detik. Setelah crash, pekerjaan bisa menunggu lebih lama sebelum
  tersedia kembali. Samakan konfigurasi semua konsumen. Untuk SQS, periksa
  visibility timeout secara terpisah. Redis menunggu maksimal tiga detik saat kosong.
- Beri waktu penghentian kontainer lebih panjang dari tugas terlama, misalnya
  360 detik bila didukung. Jika tidak bisa, jadwalkan pergantian ketika antrean
  sepi dan tidak ada tugas aktif. Jangan mengosongkan antrean untuk mempercepat
  deploy. Pastikan log menunjukkan tugas selesai dan coba ekspor sesudah rollout.

## 0. Siapkan resource database di Coolify (instalasi baru)

Repo **tidak menyertakan `docker-compose.yml`**, jadi Coolify tidak otomatis
membuat database. Anda harus membuatnya dulu sebagai resource Coolify terpisah.
Kedua container (app + DB) akan berada di jaringan internal yang sama dan saling
terhubung via hostname internal Docker.

1. **Buat PostgreSQL**: Coolify → **New Resource → Databases → PostgreSQL**.
   - Catat: **nama database**, **username**, **password**, dan **internal hostname**
     (Coolify menampilkan connection string + Docker hostname seperti
     `postgresql:<container-name>` atau `postgres-xxxx` di halaman resource).
   - Nilai `DB_HOST` nanti diambil dari hostname internal ini — **bukan `localhost`**.
2. **(Opsional) Buat Redis** bila ingin `CACHE_STORE=redis` / `QUEUE_CONNECTION=redis`:
   - Coolify → **New Resource → Databases → Redis**. Catat host/port/password.
   - Bila tidak dibuat, biarkan `CACHE_STORE=database` & `QUEUE_CONNECTION=database`
     (lihat tabel di langkah 2) — tetap berfungsi, hanya tidak secepat Redis.
3. Pastikan resource database berstatus **running** sebelum lanjut ke langkah 1.

---

## 1. Tambahkan aplikasi di Coolify

1. **New Resource → Docker (Build from Git)**.
2. Hubungkan repo GitHub: `miqbalputra/si-akademik-gq`.
3. Pilih branch `main` (atau branch deploy yang dipilih).
4. **Base Directory**: biarkan kosong (root repo) atau isi `nilai-sekolah/` bila
   repo menyimpan aplikasi di subfolder.
   > Catatan: repo ini adalah direktori aplikasi langsung, jadi base directory
   > biasanya kosong. Sesuaikan dengan struktur repo Anda.
5. **Dockerfile Location**: `Dockerfile`.
6. Port exposenya `8000` (sesuai `EXPOSE` di Dockerfile). Entrypoint dengar di
   `${PORT:-8000}` — bila Coolify menginjeksi `PORT` env, pastikan field **Port
   Exposes** di Coolify sama dengan nilai itu (default 8000). `--admin-port=2019`
   sudah di-fix di entrypoint, jadi port < 5981 tidak lagi bikin crash.
7. Aktifkan **Build Pack: Dockerfile**.

> **Jangan klik Deploy dulu** — selesaikan langkah 2 (env vars) dan langkah 3
> (persistent storage) terlebih dahulu agar container pertama tidak gagal koneksi
> DB atau kehilangan upload saat rebuild.

---

## 2. Set Environment Variables (WAJIB)

> **Generate `APP_KEY` dulu (sebelum deploy pertama):** jalankan di lokal
> `php artisan key:generate` (atau `php -r "echo 'base64:'.Illuminate\Support\Str::random(32);"`)
> dan salin nilainya. Entrypoint **tidak** generate otomatis — tanpa key, session
> & enkripsi akan gagal. **Jangan pakai key dev.**

Buka tab **Environment Variables** di resource Coolify, lalu tambahkan.

> ⚠️ **PENTING — tandai secret sebagai "Runtime only":** untuk semua variabel
> sensitif (`APP_KEY`, `DB_PASSWORD`, `GOOGLE_CLIENT_SECRET`, `N8N_API_TOKEN`,
> `MAIL_PASSWORD`, `REDIS_PASSWORD`), **jangan** biarkan Coolify meng-injeksinya
> sebagai build-time `ARG`. Bila ikut build ARG, nilai akan **ter-bake ke metadata
> image** (terlihat siapa pun yang punya akses ke image / `docker history`) — log
> build sendiri memunculkan peringatan `SecretsUsedInArgOrEnv`. Di Coolify, set
> variabel tersebut ke mode **"Runtime only"** (hanya di-injeksi saat container
> start, bukan saat `docker build`). Dockerfile repo **tidak** memakai ARG/ENV
> untuk secret — jadi selama secret ditandai Runtime only, image tetap bersih.

### Quickstart — copy-paste block (WAJIB)

Paste seluruh blok ini sebagai bulk/multiline env di Coolify, lalu ganti nilai
placeholder (`APP_KEY`, `APP_URL`, `DB_*`). Untuk yang sensitif (`APP_KEY`,
`DB_PASSWORD`, dll.) centang **encrypted/secret** di Coolify.

```env
APP_NAME=SI Akademik GQ
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:GANTI_DENGAN_KEY_HASIL_KEY_GENERATE
APP_URL=https://domain-anda.com
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_MAINTENANCE_DRIVER=database
BCRYPT_ROUNDS=12

DB_CONNECTION=pgsql
DB_HOST=GANTI_INTERNAL_HOSTNAME_POSTGRES_COOLIFY
DB_PORT=5432
DB_DATABASE=si_akademik
DB_USERNAME=postgres
DB_PASSWORD=GANTI_PASSWORD_POSTGRES

SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_LIFETIME=120
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
BROADCAST_CONNECTION=log

OCTANE_SERVER=frankenphp
```

> Cara generate `APP_KEY` lokal:
> ```bash
> php artisan key:generate
> # atau tanpa Laravel terinstall:
> php -r "echo 'base64:'.base64_encode(random_bytes(32));"
> ```
> Salin hasilnya (sudah ber-prefix `base64:`) ke env `APP_KEY` di atas.

### Inti Laravel
| Variable | Nilai | Keterangan |
|---|---|---|
| `APP_NAME` | `SI Akademik GQ` | Nama app |
| `APP_ENV` | `production` | **Jangan `local`** |
| `APP_DEBUG` | `false` | **Penting**: `true` akan membocorkan stack trace & env |
| `APP_KEY` | `base64:...` | Generate baru: jalankan `php artisan key:generate` di lokal, lalu salin nilainya. **Jangan pakai key dev.** |
| `APP_URL` | `https://domain-anda.com` | URL produksi tanpa trailing slash |
| `APP_LOCALE` | `id` | |
| `APP_FALLBACK_LOCALE` | `id` | |
| `APP_MAINTENANCE_DRIVER` | `database` | Rekomendasi prod (bukan `file`) |
| `BCRYPT_ROUNDS` | `12` | |

### Database (gunakan PostgreSQL di prod)
| Variable | Nilai |
|---|---|
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST` | **internal hostname** container Postgres dari halaman resource PostgreSQL Coolify (bukan `localhost`) |
| `DB_PORT` | `5432` |
| `DB_DATABASE` | nama database (sesuai resource Postgres di langkah 0) |
| `DB_USERNAME` | user (sesuai resource Postgres di langkah 0) |
| `DB_PASSWORD` | password (set sebagai secret/encrypted var di Coolify) |

> Image sudah terpasang ekstensi `pdo_pgsql` dan `pdo_sqlite`. SQLite hanya untuk
> dev; di prod gunakan PostgreSQL/MySQL. Untuk database baru yang kosong, siapkan
> skema sesuai bagian 7. Ambil semua nilai `DB_*` dari halaman resource
> PostgreSQL yang dibuat di langkah 0 — Coolify menampilkannya di bagian
> **Connection** resource tersebut.

### Session, Cache, Queue, Filesystem
| Variable | Nilai | Keterangan |
|---|---|---|
| `SESSION_DRIVER` | `database` | |
| `SESSION_ENCRYPT` | `true` | Rekomendasi prod |
| `SESSION_LIFETIME` | `120` | |
| `CACHE_STORE` | `database` | Bila ada Redis, set `redis` |
| `QUEUE_CONNECTION` | `database` | Bila ada Redis, set `redis` |
| `FILESYSTEM_DISK` | `local` | Atau `s3` bila pakai object storage |
| `BROADCAST_CONNECTION` | `log` | |

### Mail (opsional — bila ada fitur email)
Set sesuai provider (mis. SMTP/Postmark/Resend):
`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
`MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`.

### Google OAuth (login Google)
| Variable | Nilai |
|---|---|
| `GOOGLE_CLIENT_ID` | client id OAuth produksi |
| `GOOGLE_CLIENT_SECRET` | client secret OAuth produksi |
| `GOOGLE_REDIRECT_URI` | `${APP_URL}/auth/google/callback` |
| `GOOGLE_HOSTED_DOMAIN` | `griyaquran.sch.id` |

> **Penting — `GOOGLE_HOSTED_DOMAIN`**: bila dikosongkan, **siapa pun** dengan akun
> Google bisa login. Set ke domain Workspace sekolah agar hanya akun `@griyaquran.sch.id`
> yang diizinkan. Pastikan juga redirect URI produksi terdaftar di Google Cloud Console.

### Integrasi n8n (opsional)
| Variable | Nilai |
|---|---|
| `N8N_API_TOKEN` | token acak yang kuat, mis. 40–60 karakter |

> Endpoint `GET /api/v1/diniyyah/journals/missing-reminders` bersifat **fail-closed**:
> bila `N8N_API_TOKEN` kosong, endpoint selalu menolak akses (401) — tidak ada token
> default. Set nilai kuat bila integrasi dipakai; biarkan kosong bila tidak dipakai.

### Octane
| Variable | Nilai |
|---|---|
| `OCTANE_SERVER` | `frankenphp` | (sudah default di `config/octane.php`, tetap disarankan eksplisit) |

### Quickstart — copy-paste block (OPSIONAL, sesuai fitur yang dipakai)

**Login Google:**
```env
GOOGLE_CLIENT_ID=GANTI_CLIENT_ID
GOOGLE_CLIENT_SECRET=GANTI_CLIENT_SECRET
GOOGLE_REDIRECT_URI=https://domain-anda.com/auth/google/callback
GOOGLE_HOSTED_DOMAIN=griyaquran.sch.id
```

**Integrasi n8n** (kosongkan `N8N_API_TOKEN` bila tidak dipakai — endpoint jadi 401/fail-closed):
```env
N8N_API_TOKEN=GANTI_TOKEN_40_60_KARAKTER_ACAK
```

**Email** (kalau ada fitur email):
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.provider.com
MAIL_PORT=587
MAIL_USERNAME=GANTI_USERNAME
MAIL_PASSWORD=GANTI_PASSWORD
MAIL_FROM_ADDRESS=noreply@domain-anda.com
MAIL_FROM_NAME="SI Akademik GQ"
```

**Pakai Redis** (kalau Anda buat resource Redis di langkah 0 — ganti juga
`CACHE_STORE` & `QUEUE_CONNECTION` di blok WAJIB jadi `redis`):
```env
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_HOST=GANTI_INTERNAL_HOSTNAME_REDIS_COOLIFY
REDIS_PORT=6379
REDIS_PASSWORD=GANTI_PASSWORD_REDIS
REDIS_CLIENT=phpredis
```
Bila tidak membuat Redis, biarkan `CACHE_STORE=database` & `QUEUE_CONNECTION=database`
seperti blok WAJIB.

---

## 3. Setup Persistent Storage (WAJIB)

File upload (rapor PDF, import Excel, dll.) disimpan di `/app/storage/app`.
Tanpa persistent volume, isi `/app/storage` hilang setiap rebuild container.

1. Di resource aplikasi Coolify → tab **Persistent Storage** (atau **Storages**).
2. Tambahkan volume dengan **Mount Path** `/app/storage`.
   - Pakai volume Coolify (docker volume) atau bind mount — keduanya dapat dipakai.
   - Bila ingin lebih sempit, gunakan `/app/storage/app` (hanya file upload yang
     dipertahankan; cache/framework tetap ephemeral). Default aman: `/app/storage`.
3. Simpan. Entrypoint menjalankan `php artisan storage:link --force` tiap start,
   jadi symlink `public/storage` tetap tercipta ulang dengan benar.

---

## 4. Deploy

1. Klik **Deploy**.
2. Build akan menjalankan `composer install --no-dev` + `npm ci && npm run build`.
   Karena `.dockerignore` memblokir `.env`, `vendor/`, `node_modules/`, sqlite, log,
   dan file scratch/debug, image tetap ringan & tanpa secret ter-embed.
3. Saat container up, `docker-entrypoint.sh` otomatis: `storage:link`,
   cache config/route/view/event, lalu start worker, scheduler dan Octane.

---

## 5. Verifikasi pascar-deploy

- `GET /up` → harus **200 OK** (health check Laravel).
- `GET /login` → halaman login muncul.
- Login Google → berhasil & membatasi ke domain `griyaquran.sch.id`.
- `GET /api/v1/diniyyah/journals/missing-reminders` tanpa token → **401** (fail-closed).
- Cek log Coolify: tidak ada error `APP_KEY` / `DB connection` / `Octane`.

---

## 6. Troubleshooting build

- **`composer install` gagal: "your lock file does not contain a compatible set
  of packages" / "requires php >=8.4 -> your php version does not satisfy"**:
  `composer.lock` dibuat dengan PHP 8.4, tapi image Docker memakai PHP 8.3. Pastikan
  Dockerfile memakai base `dunglas/frankenphp:1.14.2-php8.4.29-alpine` (sesuai
  `composer.lock` dan rilis keamanan PHP terbaru) — **bukan** `php8.3-alpine`.
  Setelah ganti, commit+push lalu rebuild di Coolify.
- **Peringatan `SecretsUsedInArgOrEnv` di log build**: secret ter-bake sebagai
  build-time `ARG`. Tandai variabel sensitif sebagai **Runtime only** di Coolify
  (lihat peringatan di langkah 2), lalu rotasi secret yang sempat terbocorkan
  (`DB_PASSWORD`, `GOOGLE_CLIENT_SECRET`, `APP_KEY`) di sumber masing-masing.
- **`Unable to determine admin port. Please specify the [--admin-port] option`
  + restart loop + 503 "no available server"**: Octane menghitung admin port
  `2019 + (app_port - 8000)` yang jadi negatif bila app port < 5981 (mis. Coolify
  inject `PORT=80`). Fix sudah ada di entrypoint: `--admin-port=2019`. Pastikan
  entrypoint baris `octane:start` memuat opsi itu. Lalu pastikan field **Port
  Exposes** Coolify sama dengan port yang didengar app (default 8000).

---

## 7. Catatan operasional

- **Migrasi skema**. Hanya untuk instalasi baru dengan database kosong atau rilis
  skema yang telah ditinjau dan dicadangkan. Untuk satu container, aktifkan
  `RUN_MIGRATIONS=true` dan `SKIP_MIGRATIONS=false` agar startup menjalankan
  `php artisan migrate --force`. Setelah sukses kembalikan ke `RUN_MIGRATIONS=false`
  dan `SKIP_MIGRATIONS=true`. Menonaktifkan migrasi tidak menghentikan penulisan
  oleh pengguna, worker atau scheduler.
- **Storage & persistensi**: file upload disimpan di `/app/storage/app`; gunakan
  persistent volume Coolify yang di-mount ke `/app/storage` (lihat langkah 3 di atas)
  agar data bertahan antar rebuild.
- **Reload tanpa rebuild**: bila hanya env yang berubah, cukup restart container di
  Coolify — entry point akan membangun ulang cache config dengan env baru.
- **Build ulang cache saat deploy**: cache config/route/view/event dibangun ulang
  setiap container start, jadi perubahan env langsung efektif tanpa rebuild image.
