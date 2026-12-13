# EventFlow (Laravel)

Aplikasi web untuk panitia acara: membuat **rundown otomatis** (dengan baris **Ishoma** bila durasi > 4 jam) dan **naskah AI** (sambutan, naskah MC, doa), lalu mengekspornya ke PDF. Tampilan mengikuti mockup EventFlow (sidebar + konten di desktop, bilah tab bawah di mobile, toggle ID | EN).

Formulir acara mendukung fitur tambahan buatan pengguna; kegiatan tersebut otomatis dimasukkan ke rundown dan berbagi sisa durasi dengan sesi pemateri.

Dibuat di atas Laravel 13 (PHP 8.3+). Bagian yang ditambahkan ke kerangka Laravel:

| Lokasi | Isi |
|---|---|
| `database/migrations/` | users (username), events, event_sessions, speakers, scripts |
| `app/Models/` | User, Event, EventSession, Speaker, Script |
| `app/Services/RundownGenerator.php` | Algoritma rundown + aturan Ishoma (PHP murni, mudah diuji) |
| `app/Services/ScriptGenerator.php` | Naskah via Gemini API; templat bawaan bila tanpa kunci API |
| `app/Http/Controllers/` | Auth, Event, EventWizard (3 langkah), Rundown, Script, Export |
| `resources/views/` | Blade: layouts, auth, dashboard, wizard, rundown, studio, export |
| `public/css/eventflow.css` | Token + komponen desain dari mockup |
| `lang/en.json` | Terjemahan EN (bahasa bawaan: Indonesia) |
| `config/eventflow.php` | Ambang Ishoma dan jadwal salat (data contoh statis) |

## Menjalankan

```bash
composer install            # termasuk mPDF untuk ekspor PDF dengan dukungan teks Arab
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # DB_CONNECTION=sqlite (bawaan); atau atur MySQL di .env
php artisan migrate --seed       # seed: akun demo + 1 acara contoh
php artisan serve
```

Buka http://localhost:8000 dan masuk dengan **demo / password123** (atau daftar akun baru).

### Naskah AI
Isi `GEMINI_API_KEY` di `.env` untuk memakai layanan AI. Aplikasi menggunakan satu model, `GEMINI_MODEL` (bawaan: `gemini-3.5-flash-lite`), melalui Gemini API. Tanpa kunci, studio memakai templat bawaan (ada banner "Mode contoh"). Setelah mengubah `.env`, jalankan `php artisan config:clear`. Permintaan AI tidak dibatasi timeout oleh aplikasi; kecepatan tetap bergantung pada koneksi dan respons Gemini. Jika muncul HTTP 401, pastikan API key Google AI aktif dan memiliki akses ke Gemini API.

Naskah doa selalu dibuat dari templat lokal dengan nama acara aktif, tanpa memanggil layanan AI atau memerlukan pilihan agama.

### Deploy ke Vercel
Deploy menggunakan container FrankenPHP dari `Dockerfile`; `Caddyfile` mengarahkan permintaan ke Laravel dan `vercel.json` meneruskan semua URL ke service tersebut. Asset Vite dibangun di dalam image. File `.env` dan database SQLite lokal tidak dikirim dalam deployment.

Atur variabel berikut di **Vercel → Project Settings → Environment Variables** untuk Production (dan Preview bila digunakan): `APP_KEY`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, koneksi database persisten (`DB_CONNECTION` serta `DB_URL` atau `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD`), `SESSION_DRIVER=database`, `CACHE_STORE=database`, dan `LOG_CHANNEL=stderr`. Tambahkan `GEMINI_API_KEY` hanya bila fitur AI digunakan. Jangan menaruh nilai rahasia di `vercel.json` atau commit `.env`.

Jalankan migrasi dengan salah satu cara berikut:

1. Set `RUN_MIGRATIONS=true` pada Environment Variables Vercel, redeploy, lalu kembalikan ke `false` setelah deployment berhasil.
2. Atau jalankan `php artisan migrate --force` secara lokal dengan Environment Variables yang diarahkan ke database produksi.

Container akan menjalankan `config:clear`, migrasi bila `RUN_MIGRATIONS=true`, lalu `optimize` saat startup. Kembalikan `RUN_MIGRATIONS=false` agar migrasi tidak dijalankan berulang kali. Vercel tidak dapat memakai SQLite lokal sebagai penyimpanan persisten.

Jika project Vercel sebelumnya memakai preset framework lain, ubah **Framework Preset** ke **Container** pada pengaturan project, lalu redeploy.

### Mengatasi error 500 di Vercel
Halaman GET seperti `/daftar` dan `/masuk` bisa tampil walau database belum siap, tetapi submit formulir (login/daftar) akan **500** karena POST melakukan query ke tabel `users`. Gejala khas: GET = 200, POST = 500. Penyebab paling umum:

1. **Tabel belum dibuat** — jalankan `php artisan migrate --force` terhadap database produksi (Supabase).
2. **Kredensial/alamat DB salah atau tanpa SSL** — gunakan `DB_CONNECTION=pgsql` dan `DB_URL` ber-`?sslmode=require` untuk Supabase.
3. **`APP_KEY` belum di-set** — semua cookie/session akan gagal didekripsi.

Untuk database Aiven PostgreSQL, gunakan driver PostgreSQL dan jangan mencampurkan nilai MySQL/PostgreSQL:

```env
DB_CONNECTION=pgsql
DB_URL=postgresql://USER:PASSWORD@HOST:10128/defaultdb?sslmode=require
DB_SSLMODE=require
RUN_MIGRATIONS=true
SESSION_DRIVER=database
CACHE_STORE=database
LOG_CHANNEL=stderr
```

Jika menggunakan variabel terpisah, pastikan `DB_PORT=10128`, `DB_DATABASE=defaultdb`, dan `DB_USERNAME`/`DB_PASSWORD` berasal dari kredensial Aiven. Gunakan nama host publik dari Service URI Aiven, bukan nama host internal.

Untuk melihat akar error dengan cepat, set `DIAGNOSTIC_TOKEN` di Environment Variables, redeploy, lalu buka `/diagnosa?token=NILAI_TOKEN`. Respons JSON menampilkan status koneksi DB, daftar tabel yang hilang (`users`, `sessions`, `cache`), serta apakah folder storage/compile writable. Endpoint ini stateless dan otomatis 404 bila token kosong.

Alternatif tanpa endpoint: buka **Vercel → Deployments → (deployment aktif) → Functions → Runtime Logs** (atau `Logs` di tab deployment) dan cari `SQLSTATE`/`QueryException`. Pastikan `LOG_CHANNEL=stderr` agar log Laravel muncul di sana. Set `APP_DEBUG=true` sementara untuk stack trace lengkap, lalu kembalikan ke `false` setelah beres.

### Pengujian
```bash
php artisan test
```

## Catatan
- Jadwal salat di `config/eventflow.php` adalah data contoh; sesuaikan atau hubungkan ke layanan jadwal salat.
- Ishoma: bila durasi > 240 menit dan fitur Ishoma dipilih, baris Ishoma (default 60 menit) disisipkan pada waktu salat terdekat dalam rentang acara; sesi yang melintasinya dipecah menjadi Bagian 1 dan 2.
- Mode gelap/terang tersedia melalui tombol tema dan preferensinya disimpan di browser.
