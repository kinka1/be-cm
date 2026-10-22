# Constraints — `be-cm`

> Aturan yang **wajib dijaga** saat mengubah kode, plus daftar celah yang sudah diketahui.
> Bagian A–C adalah aturan. Bagian D adalah temuan audit kode per 2026-10-11 (commit `7cb5590`) yang belum diperbaiki.
> Konteks: [`CONTEXT.md`](CONTEXT.md) · Desain: [`SYSTEM_DESIGN.md`](SYSTEM_DESIGN.md)

---

## A. Constraint teknis (platform)

| ID | Constraint | Konsekuensi praktis |
|---|---|---|
| **TC-01** | Semua respons memakai envelope `{ "status": "sukses"\|"gagal", "message": "...", "data": ... }`. Pesan untuk pengguna berbahasa Indonesia. | Jangan mengembalikan model mentah tanpa envelope. |
| **TC-02** | `bootstrap/app.php` hanya membungkus `ValidationException` dan `HttpExceptionInterface` ke envelope. Exception lain (`QueryException`, `TypeError`, error FK, `SIGNAL` dari trigger) keluar sebagai JSON 500 bawaan Laravel, **tanpa** envelope. | Kegagalan yang bisa diduga diubah dulu menjadi `ValidationException::withMessages()` (422) atau `abort(403/404/409/422, 'pesan')`. |
| **TC-03** | MySQL adalah DB acuan. SQLite hanya untuk test. | SQL khusus MySQL (`CREATE TRIGGER`, `ALTER … MODIFY`, `SHOW INDEX`, ubah ENUM) **wajib** dijaga dengan `DB::connection()->getDriverName()`. |
| **TC-04** | `products.current_stock` diubah oleh trigger `trg_stock_transactions_after_insert`: `in` menambah, `out` mengurangi. `adjustment` **tidak berefek**. | Ubah stok hanya dengan insert `StockTransaction` bertipe `in`/`out`. Di test (SQLite), `current_stock` tidak bergerak; assert pada baris `stock_transactions`. |
| **TC-05** | Trigger `trg_orders_before_insert/update` (MySQL): `dine_in_qr` mewajibkan `table_id` dan memaksa `payment_method = qris`; `dine_in_cashier`/`takeaway` mewajibkan `employee_id`, default `cash`, hanya `cash`/`qris`/`transfer`. | Validasi aturan ini di aplikasi **sebelum** insert. Pelanggaran di trigger menjadi 500, bukan 422. Menambah metode bayar berarti mengubah ENUM, trigger, FormRequest, `PaymentMethodController`, dan dokumen. |
| **TC-06** | Trigger lama `trg_orders_after_update` (potong stok saat `completed`) sudah di-drop. | **Jangan dihidupkan lagi**, karena stok akan terpotong dua kali. |
| **TC-07** | Banyak kolom status berupa ENUM MySQL (`orders.*_status`, `orders.order_type`, `payments.*`, `stock_transactions.*`, `purchase_orders.status`, dst.). | Nilai baru butuh migration `ALTER` (dijaga driver) + update validasi + docs. Kolom yang sengaja `string` (bukan ENUM): `pos_carts.status`, `products.product_type`, `*.item_type`. |
| **TC-08** | Production menjalankan `route:cache`. | Utamakan route berbasis controller (closure `health` satu-satunya pengecualian). Urutan route penting: route spesifik (`products/deleted`, `stock-report/export`, `orders/paginated`) didaftarkan **sebelum** `apiResource`/`{param}`. |
| **TC-09** | Push ke `main` = deploy production otomatis, termasuk `migrate --force`. Pipeline **tidak** menjalankan test. | Migration harus aman untuk data yang sudah ada: kolom baru nullable/default, backfill, `down()` yang masuk akal. Jalankan test & cek manual sebelum push. |
| **TC-10** | Dokumentasi OpenAPI terpusat di `app/Docs/ApiDocs.php` (atribut PHP 8 di method stub), bukan di controller. | Endpoint baru → tambah di sana → `php artisan l5-swagger:generate`. Ubah bentuk request/response → update juga markdown fitur di root repo (dipakai tim FE/mobile). |
| **TC-11** | Timezone `Asia/Jakarta`. `order_date`, `transaction_date`, absensi disimpan waktu lokal. | Laporan memakai `whereDate` di zona aplikasi. Jangan campur UTC. |
| **TC-12** | Uang `decimal(15,2)`, kuantitas `decimal(12,4)` (`pos_cart_items.quantity` `15,2`). Service menghitung dengan `float`. Gateway menerima `(int) round(total)`. | Harga praktis selalu Rupiah bulat. Jangan memperkenalkan pecahan rupiah. |
| **TC-13** | PHP lokal 8.2, production 8.3. | Jangan pakai fitur khusus 8.3 (typed class constants, `json_validate`, dst.). |
| **TC-14** | Sanctum token tanpa kedaluwarsa (`expiration => null`). Logout hanya menghapus token yang sedang dipakai. | Pertimbangkan saat menambah fitur nonaktif-kan karyawan: token lama tetap hidup. |
| **TC-15** | Upload disimpan di disk `public` (`employees/ktp`, `employees/kk`, `attendances`). URL disimpan sebagai `Storage::url()`. Di server, `storage` adalah shared symlink antar-release. | Jangan menulis file ke folder release. File di disk `public` bisa diakses siapa pun yang tahu URL-nya. |

## B. Invariant bisnis

Aturan domain yang harus tetap benar setelah perubahan apa pun. Rujuk ID-nya di PR/commit bila menyentuhnya.

### Multi-store
- **INV-01 Data milik store.** Hampir setiap tabel domain punya `store_id`. Query difilter per store. Keunikan nama berlaku per store
  (`categories.category_name`, `pos_modifiers.name`). **Pengecualian unik global**: `products.sku`, `calon_mantu.qr_code`,
  `orders.order_number`, `purchase_orders.po_number`, `stock_opnames.opname_number`, `stores.code`, `roles.role_name`,
  `employees.email`, `users.username`, `users.email`.
- **INV-02 Akses store** (`EnsureStoreAccess`): role `admin` melewati semua cek. Selain admin, store yang diizinkan = pivot `employee_store`.
  Tidak punya store sama sekali → 403. Request tanpa `store_id` → disuntik `users.current_store_id`. `store_id` di luar izin → 403.
  `current_store_id` harus selalu salah satu store di pivot (dijaga oleh `EmployeeStoreAccessController::sync`).
- **INV-03 Relasi lintas tabel harus satu store.** Produk di cart/order, meja di order, modifier di kategori, kategori di produk harus
  berasal dari store yang sama dengan induknya (pola: `Rule::exists(...)->where('store_id', ...)`).

### Harga dan order
- **INV-04 Harga dihitung server.** `OrderTotalService::calculate()` satu-satunya sumber. Harga menu = `products.selling_price` **saat checkout**
  (tidak di-snapshot di cart). Harga modifier = snapshot di `pos_cart_item_modifiers` **saat item masuk cart**. Harga custom item = input kasir.
  Klien tidak pernah menentukan harga menu atau modifier.
- **INV-05 Rumus total:**
  `line_menu = qty × selling_price + Σ(price_delta × modifier_qty × qty)` ·
  `line_custom = qty × unit_price` ·
  `subtotal = Σ line` · `discount = min(discount, subtotal)` · `tax = 0` · `payment_fee = 0` ·
  `total_amount = subtotal − discount + payment_fee`.
- **INV-06 Aturan modifier:** store sama, `is_active`, terpasang aktif ke **kategori** produk; maksimal 1 modifier per baris cart, quantity modifier = 1;
  custom item tidak boleh punya modifier; modifier duplikat ditolak.
- **INV-07 Penggabungan baris cart:** menu digabung bila `product_id + notes + set modifier` sama; custom digabung bila `nama + harga + notes` sama.
- **INV-08 Snapshot histori:** `order_detail_modifiers` menyalin `name` dan `price_delta`; `order_details.item_name` menyimpan nama;
  FK `order_details.product_id` `nullOnDelete`. Laporan/struk lama tidak dihitung ulang dari master data.

### Keranjang dan checkout
- **INV-09 Kepemilikan cart:** hanya pemilik (`user_id`) yang bisa melihat/mengubah (selain itu 404). Hanya cart `active` yang bisa diubah/checkout.
  Setelah checkout, item dihapus dan cart bernama menjadi `checked_out`.
- **INV-10 Checkout idempoten** (`pos/carts/{cart}/checkout`, `pos/cart/checkout`): `idempotency_key` wajib; unik per `(store_id, user_id, key)`.
  Kunci sama + payload sama → order yang sama dengan **200**; payload beda → 422; masih `processing` → 409; `failed` → boleh dicoba ulang dengan kunci sama.
  Hash payload mencakup field header checkout (bukan isi cart).
- **INV-11 Sesi kasir wajib:** order kasir butuh `cashier_sessions` berstatus `open` untuk `(store, employee)` (dikunci `FOR UPDATE`),
  dan order menyimpan `cashier_session_id`. Satu sesi `open` per `(store, employee)`.

### Pembayaran
- **INV-12 Order kasir** lahir `payment_status = paid`, `order_status = preparing`, payment `success`. `cash`: `amount_paid ≥ total`,
  `change = amount_paid − total`. `qris`/`transfer` di kasir = konfirmasi manual oleh kasir (tanpa gateway).
- **INV-13 Order QR** lahir `pending/pending`, `payment_method = qris`. Menjadi `paid/preparing` **hanya** lewat webhook sukses atau
  `PATCH pos/orders/{order}/payment-status`. Gagal/kedaluwarsa → order `cancelled/cancelled`, payment `failed`.
- **INV-14 Status `paid` tidak bisa mundur** ke `pending`/`cancelled` lewat endpoint payment-status (butuh proses refund/void, belum ada).
  `order_status = completed` bersifat final.
- **INV-15 Webhook idempoten:** kunci baris `payments`, abaikan sukses kedua bila payment sudah `success`. Perubahan webhook harus mempertahankan sifat ini.
- **INV-16 Email struk** hanya bila `customer_email` terisi dan order `paid`; dikirim `afterCommit`; kegagalan email dicatat dan tidak menggagalkan pembayaran.

### Stok
- **INV-17 Potong stok tepat sekali, saat pembayaran sukses**: kasir saat order dibuat, QR saat webhook/payment-status `paid`.
  `completed` hanya berarti pesanan sudah diserahkan dan tidak memotong stok.
- **INV-18 Ekspansi resep:** menu dengan resep → potong bahan sebesar `quantity_needed × qty`; produk tanpa resep → potong dirinya sendiri;
  custom item → tidak memotong stok. Cek ketersediaan memakai ekspansi yang sama; produk nonaktif menolak order.
- **INV-19 POS menolak stok tidak cukup**, sedangkan transaksi stok manual (non-POS) boleh membuat stok negatif.
- **INV-20 Sumber mutasi stok yang sah:** penjualan (`out`/`sale`), terima PO (`in`/`purchase`), approve opname dan approve adjustment
  (`in`/`out`/`adjustment`), stok awal import (`in`/`adjustment`), input manual. Semua lewat `stock_transactions`.
- **INV-21 Resep:** `product_id` harus `menu`, `ingredient_id` harus `ingredient`, pasangan unik, tidak boleh sama.

### Lain-lain
- **INV-22** Store tidak boleh dihapus bila masih punya produk atau order. Produk memakai soft delete.
- **INV-23** Absensi: satu baris per karyawan per tanggal; non-admin hanya untuk dirinya sendiri (admin/supervisor boleh untuk orang lain).

### Sinkron offline (`POST /api/pos/sync`, `app/Services/Pos/Sync/`)
- **INV-24 `local_id` adalah kunci idempoten.** `local_id` + payload sama → hasil tersimpan dikembalikan dengan `duplicate: true`; `local_id` sama dengan payload beda → `rejected/local_id_reused`. Hanya hasil `ok` yang dicatat di `pos_sync_entries`, sehingga entri `rejected` boleh dikirim ulang setelah penyebabnya diperbaiki. Hash payload dihitung dari payload kanonik (urutan key tidak berpengaruh). **Jangan menghapus/prune baris `pos_sync_entries`**: kiriman ulang entri lama akan bertabrakan dengan unique `client_id` dan berakhir `retry/in_progress` selamanya.
- **INV-25 Satu entri, satu transaksi.** Entri yang ditolak tidak membatalkan entri lain. Request yang bentuknya valid selalu dibalas 200 dengan hasil per entri sesuai urutan. Error tak terduga membuat entri itu dan semua entri sesudahnya `retry/server_error`.
- **INV-26 Order offline "menerima kenyataan".** Harga, diskon, total, dan `employee_id` dari tablet disimpan (harus konsisten secara hitungan, toleransi < Rp1); selisih dengan harga master → `orders.price_mismatch = true`. Stok dipotong **tanpa** cek ketersediaan (boleh minus) dengan `transaction_date` = jam jual; `order_date` dan `payment_date` = jam jual; `created_at` = jam diterima server. Ini pengecualian sadar dari INV-04 dan INV-19 (spek `POS_OFFLINE_SYNC_API.md` §2).
- **INV-27 Sesi kasir offline.** `session_open` ditolak bila karyawan masih punya sesi `open` di toko itu. Order dan mutasi kas ke sesi tertutup → `session_closed`. `session_close` menghitung ulang rekap dengan `CashierSessionSummaryService` (satu rumus dengan endpoint lama); bila beda dari tablet, sesi tetap ditutup dan `summary_mismatch = true`. `closed_by` = pemilik sesi.
- **INV-28** `employee_id` dari payload boleh berbeda dengan user login (satu tablet dipakai bergantian), tetapi wajib karyawan toko itu. Ini sengaja berbeda dari rekomendasi RISK-06 untuk endpoint online.

## C. Konvensi dan checklist perubahan

**Struktur**
- Logika bisnis di `app/Services/<Domain>/` (contoh: `app/Services/Pos`). Controller tipis: validasi → panggil service → envelope.
- Validasi: FormRequest di `app/Http/Requests/<Domain>/` untuk payload kompleks, atau `$request->validate()` inline. Pesan berbahasa Indonesia.
- Format kode: `vendor/bin/pint` (preset Laravel).

**Checklist endpoint / tabel baru**
1. Tabel punya `store_id` (FK + index) bila datanya milik store; tambahkan ke `$fillable`.
2. Validasi relasi dengan `Rule::exists(...)->where('store_id', $storeId)` dan keunikan dengan `Rule::unique(...)->where('store_id', ...)`.
3. Query list difilter `store_id`; list dipaginasi (`per_page` di-clamp 1–100).
4. Untuk route model binding, **bandingkan sendiri** `$model->store_id` dengan store yang diizinkan (lihat RISK-04).
5. Tulis multi-tabel di `DB::transaction`; baris yang dicek lalu diubah statusnya dikunci `lockForUpdate()` **di dalam** transaksi.
6. Perubahan stok = insert `StockTransaction` dengan `reference_type`/`reference_id`, tidak pernah update `current_stock`.
7. Transisi status: tolak transisi yang tidak sah (`abort(422, ...)`), jangan hanya mengecek satu status final.
8. Identitas pelaku (`employee_id`, `approved_by`, `closed_by`) diambil dari `$request->user()`, bukan dari body.
9. Respons: 201 untuk create, envelope, pesan Indonesia.
10. Dokumentasi: `app/Docs/ApiDocs.php` → `php artisan l5-swagger:generate`; update/tambah markdown fitur di root.
11. Test feature di `tests/Feature/` (lihat `PosCheckoutSafetyTest` sebagai pola); assert ke `stock_transactions`, bukan `current_stock`.

**Checklist migration**
- Kolom baru di tabel berisi data: nullable/default + backfill di migration yang sama.
- SQL khusus MySQL dijaga `getDriverName() !== 'sqlite'`.
- Ubah ENUM `payment_method` → ubah juga trigger `trg_orders_before_insert/update`.
- Nama file berprefix tanggal; jangan mengedit migration yang sudah jalan di production.

**Sebelum push ke `main`** (push = deploy)
- `php -d extension=pdo_sqlite vendor/bin/phpunit` (atau `php artisan test` bila `pdo_sqlite` sudah aktif di `php.ini`), `php artisan route:list`, `vendor/bin/pint --test` untuk file yang diubah.
- `php artisan migrate` di MySQL lokal dari kondisi production terakhir.
- Swagger & markdown fitur sudah diperbarui.

## D. Gap dan risiko yang diketahui

Hasil pembacaan kode; belum ada yang diuji terhadap production. Rekomendasi rinci di `SYSTEM_DESIGN.md` §9.

### Kritis

| ID | Temuan | Bukti | Dampak | Arah perbaikan |
|---|---|---|---|---|
| **RISK-01** | `POST /api/auth/register` publik dan menerima `role_id` serta `store_id` bebas. | `routes/api.php:56`, `app/Http/Requests/Auth/RegisterRequest.php:24` | Siapa pun bisa mendaftar sebagai `admin` dan mengakses **semua store**. | Hapus route publik, atau paksa role `operator` tanpa store; pembuatan akun lewat `employees` oleh admin. |
| **RISK-02** | Order QR publik menerima `discount` dari pelanggan. | `app/Http/Requests/Pos/CreateQrOrderRequest.php:20` → `app/Services/Pos/CreateQrOrderService.php:26` | Pelanggan menentukan diskon sendiri (dibatasi hanya oleh subtotal). | Hapus `discount` dari request QR; diskon hanya dari kasir terautentikasi. |
| **RISK-03** | Verifikasi webhook *fail-open*: Xendit menerima semua bila `XENDIT_WEBHOOK_TOKEN` kosong; BNI default `BNI_QRIS_SIGNATURE_MODE=none`. Nominal bayar tidak dicocokkan dengan `total_amount`. | `app/Services/Pos/XenditPaymentService.php:58`, `app/Services/Pos/BniQrisPaymentService.php:58` | Jika secret tidak di-set, siapa pun bisa menandai order `paid`, sehingga pesanan gratis dan stok terpotong. | *Fail-closed* di luar env `local`; cocokkan nominal; log payload ditolak. |
| **RISK-04** | Bypass scoping store pada route ber-model: middleware memakai `store_id` dari input **lebih dulu**, sehingga model terikat tidak dicek bila klien mengirim `?store_id=<store miliknya>`. | `app/Http/Middleware/EnsureStoreAccess.php:53` | User store A bisa membaca/mengubah order, sesi kasir, produk, dll. milik store B (mis. `GET /api/pos/orders/{id}?store_id=A`). | Selalu cek `store_id` setiap model terikat; tolak bila input ≠ model. |
| **RISK-05** | Tidak ada RBAC. Hanya `EmployeeStoreAccessController` dan `AttendanceController` yang mengecek role; `roles.permissions` tidak pernah dibaca. | seluruh `routes/api.php` grup `auth:sanctum` | Operator bisa CRUD store/role/karyawan (termasuk membuat admin), approve opname/adjustment, force delete produk, tandai order `paid`. | Gate/Policy + middleware role; definisikan matriks izin (lihat SYSTEM_DESIGN §9). |

### Tinggi

| ID | Temuan | Bukti | Dampak | Arah perbaikan |
|---|---|---|---|---|
| **RISK-06** | `POST /api/pos/cashier-orders` menerima `employee_id` dari body dan tidak idempoten. | `app/Http/Requests/Pos/CreateCashierOrderRequest.php:20` | Order bisa tercatat di sesi kasir orang lain; retry jaringan membuat order ganda. | Ambil dari user login; wajibkan idempotency atau arahkan klien ke checkout cart. |
| **RISK-07** | Opname `submit`/`approve` tanpa cek status. | `app/Http/Controllers/Api/StockOpnameController.php:42,48` | Approve berulang menggandakan transaksi stok. | Hanya `draft→submitted→approved`, kunci baris. |
| **RISK-08** | PO `receive` tidak menolak PO `cancelled` dan tidak dikunci; `cancel` tidak menolak PO `received`. | `app/Http/Controllers/Api/PurchaseOrderController.php:51,63` | Stok masuk dua kali (race) atau masuk dari PO batal. | Guard status + `lockForUpdate` dalam transaksi. |
| **RISK-09** | Adjustment `approve` tidak atomik/terkunci; `reject` tanpa cek status. | `app/Http/Controllers/Api/StockAdjustmentController.php:30,39` | Approve ganda; adjustment yang sudah approved bisa jadi "rejected" sementara stoknya tetap berubah. | Hanya dari `pending`, transaksi + lock. |
| **RISK-10** | Status order tanpa state machine: semua transisi diizinkan kecuali dari `completed`. Batal order `paid` tidak mengembalikan stok/dana. | `app/Http/Controllers/Api/Pos/OrderStatusController.php:14` | `cancelled → preparing`, order QR belum bayar bisa `preparing`, stok tidak kembali. | Tabel transisi eksplisit + alur void/refund dengan transaksi stok balik. |
| **RISK-11** | Cek stok tidak atomik: tanpa lock produk, untuk kasir dilakukan di luar transaksi; untuk QR dicek saat order dibuat lalu dipotong saat webhook tanpa cek ulang. | `app/Services/Pos/StockAvailabilityService.php:43` | Oversell / stok negatif saat ramai. | Lock baris produk (urut id) di dalam transaksi order; kebijakan eksplisit untuk QR yang dibayar setelah stok habis. |
| **RISK-12** | Test & CI belum efektif. *Update 2026-10-11 (branch `feat/pos-offline-sync`):* suite kini bisa jalan di SQLite (guard migrasi MySQL-only + pragma `legacy_alter_table`) dan 51 test lulus; dua bug yang terlihat setelahnya sudah diperbaiki. **Sisa:** `pdo_sqlite` belum aktif di `php.ini` lokal, dan deploy tetap tidak menjalankan test. | `.github/workflows/deploy-backend.yml` | Regresi langsung ke production. | Aktifkan `pdo_sqlite`; job test sebelum deploy. |

### Sedang

| ID | Temuan | Bukti | Arah perbaikan |
|---|---|---|---|
| **RISK-13** | `current_stock` bisa ditulis langsung lewat CRUD produk; transaksi stok manual menerima `quantity` negatif, tipe `adjustment` tidak berefek, dan `store_id` boleh beda dari store produk. | `ProductController.php:59,96`, `StockTransactionController.php:67,78` | Stok awal lewat transaksi `in`; `quantity > 0`; buang tipe `adjustment` atau definisikan efeknya; paksa `store_id` produk. |
| **RISK-14** | `sku` unik global + import upsert by SKU: import ke store A bisa memindahkan produk store B; SKU milik produk soft-deleted memicu error unik. | `MenuImportController.php:137`, `IngredientImportController.php:136` | Upsert dengan kunci `(store_id, sku)`; pertimbangkan unik per store. |
| **RISK-15** | Nomor order `ORD-YmdHis-NNNN` acak: tabrakan → 500; mudah ditebak → endpoint publik status membocorkan nama pelanggan, total, `qr_string`. | `CreateCashierOrderService.php:124` (sama di QR service) | Nomor dari sequence/ULID; endpoint publik pakai token tak tertebak. |
| **RISK-16** | Panggilan HTTP ke gateway di dalam transaksi DB; Midtrans/BNI yang belum dikonfigurasi diam-diam membuat order `pending` tanpa QR. | `CreateQrOrderService.php:65` | Commit order dulu, panggil gateway, lalu update payment; gagal → 422 yang jelas. |
| **RISK-17** | Sesi kasir: pengecekan "sudah ada sesi open" tanpa lock/unique (bisa dobel); tutup sesi & mutasi kas boleh oleh siapa pun di store. | `CashierSessionController.php:41,107` | Lock/unique parsial; batasi ke pemilik atau supervisor. |
| **RISK-18** | Nama role tidak konsisten: middleware `strtolower`, `AttendanceController` & `EmployeeController` case-sensitive, `EmployeeStoreAccessController` menerima `spv`; FE memakai `kasir`/`user`. | `AttendanceController.php:287`, `EmployeeController.php:204`, `EmployeeStoreAccessController.php:113` | Satu helper `User::hasRole()` + nama kanonik. |
| **RISK-19** | Hapus karyawan/kategori/role yang masih direferensikan → error FK → 500 tanpa envelope. | `EmployeeController::destroy`, `CategoryController::destroy`, `RoleController::destroy` | Cek dependensi → 422, atau nonaktifkan alih-alih hapus. |
| **RISK-20** | KTP/KK disimpan di disk `public`. | `EmployeeController::store/update` | Pindah ke disk privat + endpoint unduh terotorisasi. |
| **RISK-21** | Hanya webhook Xendit yang mengirim email struk; Midtrans/BNI tidak. | `XenditWebhookController.php:69` | Satukan aksi "tandai lunas" untuk semua gateway. |
| **RISK-22** | `POST /api/roles` tidak mengisi `permissions` (JSON `NOT NULL` tanpa default); kemungkinan gagal di MySQL strict mode. **Perlu diverifikasi.** | `RoleController.php:25` | Default `[]` di controller. |
| **RISK-23** | Tidak ada rate limiting sama sekali (tidak ada `throttle`), termasuk `auth/login` dan `pos/qr-orders` yang memanggil gateway. Tidak ada scheduler untuk membersihkan order QR `pending` basi atau `checkout_requests` yang macet di `processing`. | `bootstrap/app.php`, `routes/console.php` | `throttle` per IP untuk login & endpoint publik; command terjadwal untuk kedaluwarsa. |

### Rendah

| ID | Temuan | Bukti |
|---|---|---|
| **RISK-24** | Cart tunggal legacy (`pos/cart`) memakai `firstOrCreate(user, store)` tanpa filter status, sehingga bisa mengambil cart bernama yang sudah `checked_out`. | `CartController.php:554` |
| **RISK-25** | Order QR tidak mengisi `order_details.item_name` dan tidak mendukung modifier. | `CreateQrOrderService.php:54` |
| **RISK-26** | Tabel `audit_trails` ada tetapi tidak pernah ditulis; `product_batches` tidak terhubung ke ledger stok; tidak ada job queue (worker hanya disiapkan). | `app/Models/AuditTrail.php`, `ProductBatchController` |
| **RISK-27** | `GET /api/pos/orders` tanpa paginasi (tak terbatas bila tanpa filter tanggal). | `OrderController::index` |
| **RISK-28** | Endpoint produk terhapus/restore/force-delete dan index resep tidak di-scope store; resep tidak memastikan produk & bahan satu store. | `ProductController::deleted/restore/forceDelete`, `RecipeController` |
