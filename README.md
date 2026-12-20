# Dompetku

**Dompetku** adalah aplikasi web pengelolaan keuangan pribadi (*personal finance tracker*) berbasis **Laravel 13** yang membantu Anda mencatat pemasukan, pengeluaran, dan transfer antar dompet, memantau saldo secara akurat, serta menganalisa *cash flow* melalui dashboard interaktif dan laporan PDF/CSV yang bersih dan mudah dipahami.

Antarmuka dirancang minimalis dan **responsif untuk semua perangkat** — nyaman digunakan di desktop, tablet, maupun ponsel (lengkap dengan *bottom navigation* di mobile dan tampilan kartu tanpa scroll horizontal).

---

## Fitur Utama

### 1. Autentikasi & Isolasi Data
- Registrasi dan login menggunakan **email & password** dengan validasi lengkap.
- Login cepat menggunakan **Google OAuth** (via Laravel Socialite — opsional).
- Kategori default otomatis dibuat untuk setiap pengguna baru.
- Setiap data dompet, kategori, transaksi, dan laporan terisolasi penuh per akun (*policy & ownership checks*).

### 2. Dashboard Keuangan
- Ringkasan **Total Balance** dari seluruh dompet aktif dengan fitur **Hide / Show Balance** yang tersimpan di akun pengguna.
- Kartu **Total Income** dan **Total Expense** bulan berjalan beserta rasio pengeluaran terhadap pemasukan.
- Daftar dompet aktif dan **Recent Transactions** (5 transaksi terbaru).
- Grafik **Monthly Financial Overview** (Chart.js) yang membandingkan pemasukan vs pengeluaran selama 6 bulan terakhir.

### 3. Wallets (Manajemen Dompet)
- Mendukung tiga tipe dompet: **Cash**, **Bank Account**, dan **E-Wallet**.
- Tambah, ubah, aktifkan/nonaktifkan, dan hapus dompet (dompet yang sudah memiliki transaksi dilindungi agar riwayat tetap utuh).
- Sinkronisasi saldo gabungan dan toggle sembunyikan saldo.

### 4. Categories (Manajemen Kategori)
- Pengelompokan terpisah untuk **Income** dan **Expense**.
- Pemilih logo/ikon Bootstrap Icons yang adaptif di mobile & desktop.
- Tambah, edit, dan hapus kategori beserta catatan singkat.

### 5. Transactions (Pencatatan Transaksi)
- Mendukung tiga jenis transaksi: **Income**, **Expense**, dan **Transfer** antar dompet.
- **Pembaruan saldo atomik** menggunakan `DB::transaction`, *row locking*, dan `bcmath` agar saldo selalu konsisten saat tambah, edit, maupun hapus transaksi.
- **Input nominal dengan delimiter otomatis** (format Indonesia: `.` untuk ribuan, `,` untuk desimal maksimal 2 digit):
  - Posisi kursor tetap akurat saat mengedit di tengah angka.
  - Mendukung *smart paste* (mis. `Rp 1.250.000,50`, `1,250,000.50`, atau angka polos).
  - Live preview nilai tersimpan (`Will be saved as Rp ...`), tombol *Clear*, dan tombol *quick-add* (`+10.000`, `+50.000`, `+100.000`, `+500.000`).
  - Validasi ketat di frontend & backend untuk menolak format ambigu/tidak valid sehingga data yang tersimpan selalu akurat.
- Filter lengkap: **pencarian kata kunci**, **kategori**, **rentang tanggal**, dan **tipe transaksi**.
- Tampilan tabel di desktop dan daftar kartu di mobile.

### 6. Reports (Laporan & Analisa Cash Flow)
- Mendukung 5 mode periode:
  - **Daily** — ringkasan per hari (dikelompokkan per blok 4 jam).
  - **Weekly** — minggu berjalan Senin–Minggu (per hari).
  - **Monthly** — bulan kalender (per minggu).
  - **Yearly** — satu tahun penuh (per bulan).
  - **Custom Range** — rentang tanggal bebas (pengelompokan otomatis menyesuaikan panjang rentang, dan urutan tanggal otomatis ditukar bila terbalik).
- **Cash Flow Dashboard**:
  - 4 kartu KPI: **Total Income**, **Total Expense**, **Net Cash Flow** (`Surplus` / `Deficit` / `Break-even`), dan **Savings Rate**.
  - Grafik kombinasi **Income vs Expense** (bar) dengan garis tren **Net Cash Flow** dan tooltip **Cumulative Net**.
  - Perbandingan performa dengan periode sebelumnya yang setara.
  - Panel **Key Insights** otomatis berisi poin analisa singkat yang mudah dibaca.
  - Breakdown **Top Spending Categories** dan **Income Sources**.
  - Tabel **Cash Flow Breakdown** (desktop) / kartu ringkas (mobile) lengkap dengan *cumulative net* dan baris total.
  - Transaksi **Transfer** antar dompet otomatis **dikecualikan** dari perhitungan cash flow, tetapi tetap ditampilkan dengan catatan jumlahnya agar mudah diaudit.
- **Export PDF & CSV**:
  - **PDF** (download langsung & preview inline): dibuat murni sebagai dokumen vektor A4 Portrait yang ringan, simpel, dan mudah dianalisa — halaman 1 berisi KPI, grafik tren *cash flow* dengan baseline `Rp 0`, *Key Insights*, dan breakdown kategori; halaman berikutnya berisi tabel *cash flow* per periode, saldo dompet aktif, dan detail transaksi berpaginasi.
  - **CSV**: format UTF-8 (ramah Microsoft Excel) dengan proteksi *formula injection*, berisi ringkasan, breakdown periode, dan seluruh daftar transaksi.

### 7. Pengalaman Responsif (Mobile-First)
- *Sidebar* sticky di desktop (`lg+`), *topbar* ringkas + *bottom navigation* & menu offcanvas di mobile.
- Ukuran font input `16px` pada layar kecil untuk mencegah *auto-zoom* di iOS Safari.
- Modal yang *scrollable* dengan tombol aksi penuh di layar kecil dan dukungan *safe-area inset*.
- Filter pill dapat digeser horizontal dengan mulus (`.pills-scroll`) di mobile.

---

## Roadmap — Fitur Mendatang (Coming Soon)

Beberapa fitur masih dalam tahap perencanaan/UI placeholder dan **belum aktif** pada versi saat ini:

- **Integrasi Telegram Bot (*Coming Soon*)** — mencatat pengeluaran/pemasukan cepat langsung dari chat Telegram serta menerima ringkasan *cash flow* harian otomatis.
- **Integrasi Google Drive (*Coming Soon*)** — mencadangkan struk transaksi dan hasil export laporan bulanan (PDF/CSV) secara otomatis ke Google Drive.
- **Pengaturan Akun Lanjutan (*Coming Soon*)** — pembaruan profil, reset password, ubah password, tema *system preference*, dan *two-factor authentication* (2FA).

---

## Tech Stack

- **Backend**: PHP `^8.3`, Laravel `^13.17`, Laravel Socialite `^5.33`
- **Database**: SQLite (default `.env.example`) atau MySQL/MariaDB
- **Frontend**: Blade Templates, Bootstrap `5.3`, Bootstrap Icons `1.11`, Chart.js `4.4`, Vanilla JavaScript
- **PDF Generator**: Pure-PHP PDF 1.4 vector generator (`App\Services\ReportPdfGenerator`) — tanpa dependency tambahan
- **Testing & Code Style**: PHPUnit `^12.5`, Laravel Pint `^1.27`

---

## Instalasi & Menjalankan Secara Lokal

### Prasyarat
- PHP `>= 8.3` dengan ekstensi umum Laravel (`bcmath`, `mbstring`, `openssl`, `pdo`, serta `pdo_sqlite` atau `pdo_mysql`).
- Composer.
- Node.js & npm (opsional jika menggunakan build asset Vite).

### Langkah Setup

1. **Clone repository & masuk ke direktori proyek**
   ```bash
   git clone <url-repository>
   cd dompetku
   ```

2. **Install dependency PHP**
   ```bash
   composer install
   ```

3. **Siapkan file `.env` dan application key**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Konfigurasi database**
   - Default di `.env.example` menggunakan **SQLite**:
     ```bash
     touch database/database.sqlite
     ```
   - Atau sesuaikan `DB_CONNECTION=mysql` beserta `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` di `.env`.

5. **Jalankan migrasi database**
   ```bash
   php artisan migrate
   ```

6. **(Opsional) Konfigurasi Login Google OAuth**
   Isi kredensial berikut di `.env` jika ingin mengaktifkan tombol *Continue with Google*:
   ```env
   GOOGLE_CLIENT_ID=your-client-id
   GOOGLE_CLIENT_SECRET=your-client-secret
   GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
   ```

7. **Jalankan server pengembangan**
   ```bash
   php artisan serve
   ```
   Akses aplikasi di `http://localhost:8000`.

---

## Cara Penggunaan Singkat

1. **Daftar / Masuk** melalui `/register` atau `/login` (atau gunakan Google OAuth bila sudah dikonfigurasi).
2. **Tambahkan Dompet** di menu **Wallets** (mis. Cash, BCA, DANA) lengkap dengan saldo awalnya.
3. **Sesuaikan Kategori** (opsional) di menu **Categories** — kategori default sudah tersedia otomatis.
4. **Catat Transaksi** di menu **Transactions** menggunakan tombol **Add Transaction**:
   - Pilih tipe (`Income`, `Expense`, atau `Transfer`).
   - Ketik nominal — pemisah ribuan (`.`) otomatis muncul, gunakan koma (`,`) untuk desimal.
   - Pilih dompet (dan kategori untuk pemasukan/pengeluaran, atau dompet tujuan untuk transfer), lalu simpan.
5. **Analisa Laporan** di menu **Reports**:
   - Pilih periode (`Daily`, `Weekly`, `Monthly`, `Yearly`, atau `Custom Range`).
   - Pelajari grafik *cash flow*, *Key Insights*, porsi kategori, dan tabel ringkasan.
   - Klik **Download PDF** untuk menyimpan laporan PDF siap baca/analisa, atau buka dropdown **Export** untuk **Preview PDF** maupun **Download CSV**.

---

## Route Utama

| Method | Path | Deskripsi |
| --- | --- | --- |
| `GET` | `/login`, `/register` | Autentikasi pengguna |
| `GET` | `/auth/google/redirect` | Memulai login Google OAuth |
| `GET` | `/` | Dashboard ringkasan keuangan |
| `GET/POST/PUT/DELETE` | `/transactions` | Daftar, filter, & CRUD transaksi |
| `GET/POST/PUT/DELETE` | `/wallets` | Manajemen dompet & saldo |
| `PATCH` | `/wallets/balance-visibility` | Simpan preferensi sembunyikan saldo |
| `GET/POST/PUT/DELETE` | `/categories` | Manajemen kategori & ikon |
| `GET` | `/reports` | Dashboard laporan *cash flow* |
| `GET` | `/reports/export/pdf` | Export PDF (`?preview=1` untuk tampil inline) |
| `GET` | `/reports/export/csv` | Export CSV lengkap |
| `GET` | `/settings` | Pengaturan & placeholder integrasi |

---

## Pengujian & Kualitas Kode

```bash
# Jalankan seluruh test PHPUnit (memerlukan ekstensi pdo_sqlite untuk :memory:)
php artisan test

# Jalankan test modul tertentu
php artisan test --filter=ReportTest
php artisan test --filter=TransactionTest

# Periksa gaya kode dengan Laravel Pint
./vendor/bin/pint --test
```

---

## Lisensi

Proyek ini menggunakan lisensi [MIT](https://opensource.org/licenses/MIT).
