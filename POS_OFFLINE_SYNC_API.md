# Panduan Implementasi Backend — Sinkronisasi Offline POS

- **Tanggal:** 11 Oktober 2026
- **Repository:** `be-cm` (Laravel 12, PHP 8.2+, Sanctum, PHPUnit 11)
- **Desain induk:** `docs/superpowers/specs/2026-10-11-offline-mode-design.md` (repo `calon_mantoe`)
- **Status:** sudah diimplementasikan di branch `feat/pos-offline-sync` (belum di-merge). Penyesuaian terhadap panduan ini ada di [§17](#17-catatan-implementasi)

Dokumen ini berisi semua yang dibutuhkan untuk membangun endpoint `POST /api/pos/sync` di `be-cm`: kontrak API, migrasi, model, service, controller, tes, dan langkah rilis. Semua nama tabel, kolom, dan pola kode mengikuti kode `be-cm` per commit `7cb5590`.

## Daftar isi

1. [Ringkasan](#1-ringkasan)
2. [Keputusan bisnis yang diterapkan](#2-keputusan-bisnis-yang-diterapkan)
3. [Daftar perubahan file](#3-daftar-perubahan-file)
4. [Kontrak API](#4-kontrak-api)
5. [Langkah 1 — Migrasi database](#5-langkah-1--migrasi-database)
6. [Langkah 2 — Model](#6-langkah-2--model)
7. [Langkah 3 — Service pendukung](#7-langkah-3--service-pendukung)
8. [Langkah 4 — Inti sinkronisasi](#8-langkah-4--inti-sinkronisasi)
9. [Langkah 5 — Handler per jenis entri](#9-langkah-5--handler-per-jenis-entri)
10. [Langkah 6 — Request, controller, dan route](#10-langkah-6--request-controller-dan-route)
11. [Langkah 7 — Pencarian order](#11-langkah-7--pencarian-order)
12. [Langkah 8 — Tes](#12-langkah-8--tes)
13. [Langkah 9 — Dokumentasi API](#13-langkah-9--dokumentasi-api)
14. [Rilis](#14-rilis)
15. [Checklist selesai](#15-checklist-selesai)
16. [Perbedaan dari desain induk](#16-perbedaan-dari-desain-induk)
17. [Catatan implementasi](#17-catatan-implementasi)
18. [Perilaku tablet terhadap backend](#18-perilaku-tablet-terhadap-backend)

## 1. Ringkasan

Aplikasi kasir akan menyimpan semua transaksi di tablet lebih dulu, lalu mengirimnya ke server di belakang layar. Backend menerima kiriman itu lewat satu endpoint baru.

```
Tablet (antrian lokal) ──POST /api/pos/sync──> PosSyncController
                                                  └─ PosSyncService (per entri, satu transaksi DB)
                                                       ├─ SessionOpenHandler   → cashier_sessions
                                                       ├─ OrderHandler         → orders, order_details, order_detail_modifiers, payments, stock_transactions
                                                       ├─ CashMovementHandler  → cashier_cash_movements
                                                       └─ SessionCloseHandler  → cashier_sessions (tutup + rekap)
                                                  pos_sync_entries = buku catatan anti-dobel
```

Tiga sifat wajib endpoint ini:
- **Anti-dobel.** `local_id` yang sama tidak pernah membuat data dua kali.
- **Per entri.** Satu entri ditolak tidak membatalkan entri lain.
- **Menerima kenyataan.** Penjualan yang sudah terjadi di toko tetap diterima walaupun stok kurang atau harga sudah berubah.

Endpoint lama (`/pos/carts/*`, `/pos/cashier-orders`, `/pos/cashier-sessions/*`) **tidak diubah perilakunya**. Tablet versi lama tetap berjalan.

## 2. Keputusan bisnis yang diterapkan

| Topik | Perilaku di server |
|---|---|
| Harga | Harga satuan, harga modifier, diskon, dan total **dari tablet** disimpan apa adanya. Kalau berbeda dengan harga produk atau modifier saat ini, `orders.price_mismatch = true` |
| Stok | Tetap dikurangi lewat `StockDeductionService`, **tanpa** `StockAvailabilityService`. Stok boleh minus; produk yang minus otomatis muncul di laporan stok rendah karena `current_stock <= minimum_stock` |
| Nomor order | Server membuat nomor final `ORD-YYYYmmddHHMMSS-xxxx` seperti sekarang. Nomor sementara dari tablet disimpan di `orders.client_order_number` dan bisa dicari |
| Waktu order | Waktu transaksi di tablet disimpan di `orders.order_date` (zona `Asia/Jakarta`). `created_at` tetap waktu diterima server |
| Status order | `payment_status = paid`, `order_status = preparing`, `payments.payment_status = success`, sama dengan checkout sekarang |
| Buka sesi | Ditolak kalau karyawan itu masih punya sesi terbuka di toko yang sama |
| Tutup sesi | Server menghitung ulang rekap. Kalau berbeda dari hitungan tablet, sesi tetap ditutup dan `summary_mismatch = true` |
| Satu tablet per toko | Tidak ada penanganan konflik antar perangkat |

## 3. Daftar perubahan file

| Status | File | Isi |
|---|---|---|
| Baru | `database/migrations/2026_10_11_000001_create_pos_sync_entries_table.php` | Buku catatan anti-dobel |
| Baru | `database/migrations/2026_10_11_000002_add_offline_sync_columns_to_cashier_sessions_table.php` | `client_id`, `client_summary`, `summary_mismatch` |
| Baru | `database/migrations/2026_10_11_000003_add_offline_sync_columns_to_orders_table.php` | `client_id`, `client_order_number`, `price_mismatch` |
| Baru | `database/migrations/2026_10_11_000004_add_client_id_to_cashier_cash_movements_table.php` | `client_id` |
| Baru | `app/Models/PosSyncEntry.php` | Model buku catatan |
| Ubah | `app/Models/CashierSession.php`, `app/Models/Order.php`, `app/Models/CashierCashMovement.php` | `fillable` dan `casts` kolom baru |
| Baru | `app/Services/Pos/CashierSessionSummaryService.php` | Rekap sesi, dipindah dari `CashierSessionController::summaryData()` |
| Baru | `app/Services/Pos/OrderNumberGenerator.php` | Nomor order dengan cek keunikan |
| Ubah | `app/Http/Controllers/Api/Pos/CashierSessionController.php` | Memakai `CashierSessionSummaryService` |
| Baru | `app/Services/Pos/Sync/SyncRejected.php`, `SyncRetry.php` | Exception hasil entri |
| Baru | `app/Services/Pos/Sync/SyncContext.php` | Toko, user, cek akses, pencarian sesi, konversi waktu |
| Baru | `app/Services/Pos/Sync/SyncEntryHandler.php`, `ValidatesSyncPayload.php` | Kontrak handler dan validasi payload |
| Baru | `app/Services/Pos/Sync/PosSyncService.php` | Loop entri, anti-dobel, penanganan error |
| Baru | `app/Services/Pos/Sync/SessionOpenHandler.php`, `OrderHandler.php`, `CashMovementHandler.php`, `SessionCloseHandler.php` | Logika per jenis entri |
| Baru | `app/Http/Requests/Pos/PosSyncRequest.php` | Validasi bentuk request |
| Baru | `app/Http/Controllers/Api/Pos/PosSyncController.php` | Endpoint |
| Ubah | `routes/api.php` | Route `POST /pos/sync` |
| Ubah | `app/Http/Controllers/Api/Pos/OrderController.php` | Parameter `search` di `GET /pos/orders` |
| Baru | `tests/Feature/PosSyncTest.php` | Tes fitur |
| Ubah | `app/Docs/ApiDocs.php` dan baru `POS_OFFLINE_SYNC_API.md` | Dokumentasi |

## 4. Kontrak API

### 4.1 Endpoint

```http
POST /api/pos/sync
Authorization: Bearer <token>
Accept: application/json
Content-Type: application/json
```

- Berada di grup `Route::prefix('pos')->middleware('auth:sanctum')`.
- Middleware `EnsureStoreAccess` memeriksa `store_id` di level atas body.
- User wajib punya `employee_id`.

### 4.2 Bentuk request

```json
{
  "store_id": 1,
  "entries": [
    { "local_id": "3f8b1c2e-6a1d-4f5e-9b7a-1c2d3e4f5a6b", "type": "session_open", "payload": { } },
    { "local_id": "7c9d0e1f-2a3b-4c5d-8e9f-0a1b2c3d4e5f", "type": "order", "payload": { } }
  ]
}
```

| Field | Aturan |
|---|---|
| `store_id` | Wajib, integer, toko yang boleh diakses user. Semua entri harus untuk toko ini |
| `entries` | Wajib, array berisi 1–20 entri, diproses **berurutan** |
| `entries.*.local_id` | Wajib, UUID, unik dalam satu request. Dibuat tablet dan dipakai sebagai kunci anti-dobel |
| `entries.*.type` | `session_open`, `order`, `cash_movement`, atau `session_close` |
| `entries.*.payload` | Wajib, object; isinya per jenis di §4.3 |

Tablet menyimpan payload saat transaksi terjadi dan selalu mengirim ulang payload yang **sama persis**. Server memakai hash payload untuk mendeteksi `local_id` yang dipakai ulang untuk data berbeda.

### 4.3 Payload per jenis

Semua waktu dikirim dalam ISO-8601 UTC (`2026-10-11T01:10:00Z`). Semua uang dalam rupiah tanpa desimal.

#### `session_open`

```json
{
  "store_id": 1,
  "employee_id": 3,
  "opening_cash": 500000,
  "opening_notes": "Modal awal shift pagi",
  "opened_at": "2026-10-11T01:02:03Z"
}
```

| Field | Aturan |
|---|---|
| `store_id` | Wajib, sama dengan `store_id` request |
| `employee_id` | Wajib, karyawan yang terdaftar di toko itu |
| `opening_cash` | Wajib, angka ≥ 0 |
| `opening_notes` | Opsional, teks ≤ 1000 karakter |
| `opened_at` | Wajib, tanggal |

#### `order`

```json
{
  "session_local_id": "3f8b1c2e-6a1d-4f5e-9b7a-1c2d3e4f5a6b",
  "session_server_id": null,
  "store_id": 1,
  "employee_id": 3,
  "client_order_number": "T1-261011-0042",
  "ordered_at": "2026-10-11T01:10:00Z",
  "order_type": "dine_in_cashier",
  "table_label": "Meja 4",
  "customer_name": "Andi",
  "payment_method": "cash",
  "subtotal": 25000,
  "discount": 3000,
  "total": 22000,
  "amount_paid": 50000,
  "change": 28000,
  "items": [
    {
      "type": "menu",
      "product_id": 10,
      "name": "Jeruk Yakult",
      "unit_price": 11000,
      "quantity": 2,
      "notes": "less ice",
      "modifiers": []
    },
    {
      "type": "custom",
      "product_id": null,
      "name": "Tambahan sambal",
      "unit_price": 3000,
      "quantity": 1,
      "notes": null,
      "modifiers": []
    }
  ]
}
```

| Field | Aturan |
|---|---|
| `session_local_id` | Wajib, UUID sesi di tablet |
| `session_server_id` | Opsional, ID sesi di server bila tablet sudah tahu (sesi yang ditarik dari server atau sudah tersinkron). Kalau ada, dipakai lebih dulu |
| `store_id`, `employee_id` | Wajib; aturannya sama dengan `session_open` |
| `client_order_number` | Wajib, teks ≤ 40 karakter |
| `ordered_at` | Wajib, tanggal |
| `order_type` | `takeaway` atau `dine_in_cashier` |
| `table_label`, `customer_name` | Opsional |
| `payment_method` | `cash`, `qris`, atau `transfer` |
| `subtotal`, `discount`, `total` | Wajib, angka ≥ 0 |
| `amount_paid`, `change` | Wajib untuk `cash`, `null` untuk lainnya |
| `items` | Wajib, minimal 1 |
| `items.*.type` | `menu` atau `custom` |
| `items.*.product_id` | Wajib untuk `menu`, `null` untuk `custom` |
| `items.*.name` | Wajib, nama saat dijual |
| `items.*.unit_price` | Wajib, harga satuan saat dijual |
| `items.*.quantity` | Wajib, > 0 |
| `items.*.modifiers` | Wajib ada, boleh `[]`. Item `custom` harus `[]` |
| `items.*.modifiers.*` | `{ "modifier_id": 5, "name": "Extra shot", "price_delta": 3000, "quantity": 1 }`; `modifier_id` boleh `null` |

**Aturan hitungan** (selisih < Rp1 dianggap sama):
- subtotal baris = `unit_price × quantity + Σ(price_delta × modifier.quantity × quantity)`;
- `subtotal` = Σ subtotal baris;
- `total` = `max(subtotal − discount, 0)`;
- untuk tunai: `amount_paid ≥ total` dan `change = amount_paid − total`.

Rumus modifier ini sama dengan `OrderTotalService`.

#### `cash_movement`

```json
{
  "session_local_id": "3f8b1c2e-6a1d-4f5e-9b7a-1c2d3e4f5a6b",
  "session_server_id": null,
  "type": "cash_out",
  "amount": 20000,
  "category": "Operasional",
  "description": "Beli kantong plastik",
  "created_at": "2026-10-11T02:00:00Z"
}
```

| Field | Aturan |
|---|---|
| `session_local_id`, `session_server_id` | Sama seperti di `order` |
| `type` | `cash_in` atau `cash_out` |
| `amount` | Wajib, > 0 |
| `category` | Opsional, ≤ 100 karakter |
| `description` | Opsional, ≤ 1000 karakter |
| `created_at` | Wajib, tanggal |

`employee_id` diambil dari sesi.

#### `session_close`

```json
{
  "session_local_id": "3f8b1c2e-6a1d-4f5e-9b7a-1c2d3e4f5a6b",
  "session_server_id": null,
  "closing_cash": 552000,
  "closing_notes": null,
  "closed_at": "2026-10-11T10:00:00Z",
  "client_summary": {
    "expected_cash": 552000,
    "cash_sales": 72000,
    "non_cash_sales": 0,
    "cash_in": 0,
    "cash_out": 20000,
    "order_count": 3
  }
}
```

| Field | Aturan |
|---|---|
| `session_local_id`, `session_server_id` | Sama seperti di `order` |
| `closing_cash` | Wajib, angka ≥ 0 |
| `closing_notes` | Opsional, ≤ 1000 karakter |
| `closed_at` | Wajib, tanggal |
| `client_summary.*` | Wajib semua, angka ≥ 0; `order_count` integer |

Tablet selalu mengirim `session_close` setelah semua data sesi itu tersinkron.

### 4.4 Respons

Kalau bentuk request valid, server **selalu** membalas HTTP 200 dengan hasil per entri, dalam urutan yang sama dengan request:

```json
{
  "status": "sukses",
  "message": "ok",
  "data": {
    "results": [
      { "local_id": "3f8b…", "status": "ok", "server_id": 7, "duplicate": false },
      { "local_id": "7c9d…", "status": "ok", "server_id": 31, "order_number": "ORD-20261011081000-1234", "price_mismatch": false, "duplicate": false },
      { "local_id": "a1b2…", "status": "rejected", "code": "product_not_found", "message": "Produk tidak ditemukan di toko ini: 99." },
      { "local_id": "c3d4…", "status": "retry", "code": "session_unknown", "message": "Sesi kasir belum diterima server." }
    ]
  }
}
```

| `status` | Arti bagi tablet |
|---|---|
| `ok` | Tersimpan. `duplicate: true` berarti sudah pernah diterima sebelumnya; hasilnya sama |
| `rejected` | Ditolak karena alasan bisnis. Masuk "perlu perhatian" dan tidak dikirim ulang otomatis |
| `retry` | Belum bisa diproses sekarang. Kirim ulang nanti |

Respons non-200:

| HTTP | Kapan | Isi |
|---|---|---|
| 401 | Token tidak ada, tidak valid, atau sudah dihapus | `{status:"gagal", message:"belum login atau token tidak valid", data:null}`, juga tanpa header `Accept: application/json` |
| 403 | `store_id` tidak boleh diakses | `{status:"gagal", message:"tidak memiliki akses ke toko ini"}` dari `EnsureStoreAccess` |
| 422 | Bentuk request salah, misalnya lebih dari 20 entri, `local_id` bukan UUID, atau user tanpa `employee_id` | `{status:"gagal", message:"…", data:null}` |

### 4.5 Kode hasil

| `code` | `status` | Pesan (ditampilkan ke kasir) | Kapan |
|---|---|---|---|
| `invalid_payload` | rejected | `Data tidak valid: <pesan pertama>` | Payload tidak lolos validasi |
| `store_mismatch` | rejected | `Toko pada data tidak sesuai dengan toko permintaan.` | `payload.store_id` ≠ `store_id` request |
| `employee_not_in_store` | rejected | `Karyawan tidak terdaftar di toko ini.` | `employee_id` bukan karyawan toko |
| `local_id_reused` | rejected | `ID data sudah dipakai untuk data yang berbeda.` | `local_id` sama tapi payload berbeda |
| `session_conflict` | rejected | `Masih ada sesi kasir lain yang terbuka untuk karyawan ini di toko ini.` | `session_open` saat sesi lain masih terbuka |
| `session_closed` | rejected | `Sesi kasir sudah ditutup.` | Order atau uang masuk/keluar ke sesi tertutup; `session_close` untuk sesi yang sudah tertutup |
| `product_not_found` | rejected | `Produk tidak ditemukan di toko ini: <id>.` | `product_id` tidak ada di toko itu (termasuk yang terhapus lunak tetap dianggap ada) |
| `invalid_totals` | rejected | `Total transaksi tidak konsisten dengan item, diskon, dan pembayaran.` | Aturan hitungan §4.3 dilanggar |
| `session_unknown` | retry | `Sesi kasir belum diterima server.` | Sesi yang dirujuk belum ada di server |
| `in_progress` | retry | `Data sedang diproses. Akan dikirim ulang.` | `local_id` yang sama sedang diproses request lain |
| `server_error` | retry | `Server sedang bermasalah. Data akan dikirim ulang.` | Error tak terduga. Entri itu **dan semua entri sesudahnya** di batch mendapat status ini |

Hasil `rejected` **tidak disimpan** di buku catatan. Setelah masalahnya diperbaiki (misalnya admin memulihkan produk), tombol "Coba lagi" di tablet bisa berhasil.

## 5. Langkah 1 — Migrasi database

Format migrasi mengikuti Laravel 12 (anonymous class). Kolom `uuid` menjadi `char(36)` di MySQL.

### 5.1 `2026_10_11_000001_create_pos_sync_entries_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_sync_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('local_id')->unique();
            $table->string('type', 30);
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('payload_hash', 64);
            $table->json('result');
            $table->timestamp('processed_at');
            $table->timestamps();

            $table->index(['store_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sync_entries');
    }
};
```

### 5.2 `2026_10_11_000002_add_offline_sync_columns_to_cashier_sessions_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashier_sessions', function (Blueprint $table) {
            $table->uuid('client_id')->nullable()->unique()->after('id');
            $table->json('client_summary')->nullable()->after('closing_notes');
            $table->boolean('summary_mismatch')->default(false)->after('client_summary');
        });
    }

    public function down(): void
    {
        Schema::table('cashier_sessions', function (Blueprint $table) {
            $table->dropUnique(['client_id']);
            $table->dropColumn(['client_id', 'client_summary', 'summary_mismatch']);
        });
    }
};
```

### 5.3 `2026_10_11_000003_add_offline_sync_columns_to_orders_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('client_id')->nullable()->unique()->after('id');
            $table->string('client_order_number', 40)->nullable()->index()->after('order_number');
            $table->boolean('price_mismatch')->default(false)->after('order_status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['client_id']);
            $table->dropIndex(['client_order_number']);
            $table->dropColumn(['client_id', 'client_order_number', 'price_mismatch']);
        });
    }
};
```

### 5.4 `2026_10_11_000004_add_client_id_to_cashier_cash_movements_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashier_cash_movements', function (Blueprint $table) {
            $table->uuid('client_id')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('cashier_cash_movements', function (Blueprint $table) {
            $table->dropUnique(['client_id']);
            $table->dropColumn('client_id');
        });
    }
};
```

### 5.5 Catatan

- **Trigger MySQL `trg_orders_before_insert`** mewajibkan `employee_id` untuk order kasir/takeaway. `OrderHandler` selalu mengisinya.
- **Trigger `trg_stock_transactions_after_insert`** yang mengurangi `products.current_stock`. Di SQLite (tes) trigger ini tidak ada, jadi tes memeriksa baris `stock_transactions`, bukan `current_stock`.
- **Tidak ada tabel atau kolom yang dihapus**, jadi migrasi ini aman untuk tablet versi lama.

## 6. Langkah 2 — Model

### 6.1 `app/Models/PosSyncEntry.php` (baru)

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosSyncEntry extends Model
{
    protected $fillable = [
        'local_id',
        'type',
        'store_id',
        'user_id',
        'payload_hash',
        'result',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
```

### 6.2 `app/Models/CashierSession.php`

Tambahkan ke `$fillable`:

```php
'client_id',
'client_summary',
'summary_mismatch',
```

Tambahkan ke `casts()`:

```php
'client_summary' => 'array',
'summary_mismatch' => 'boolean',
```

### 6.3 `app/Models/Order.php`

Tambahkan ke `$fillable`:

```php
'client_id',
'client_order_number',
'price_mismatch',
```

`Order` belum punya `casts()`. Tambahkan:

```php
protected function casts(): array
{
    return [
        'price_mismatch' => 'boolean',
    ];
}
```

Cast lain sengaja tidak ditambahkan, supaya bentuk JSON respons yang sudah dipakai aplikasi tidak berubah.

### 6.4 `app/Models/CashierCashMovement.php`

Tambahkan `'client_id'` ke `$fillable`.

## 7. Langkah 3 — Service pendukung

### 7.1 `app/Services/Pos/CashierSessionSummaryService.php` (baru)

Pindahkan isi `CashierSessionController::summaryData()` **apa adanya** ke service ini, supaya rekap di endpoint lama dan di sinkronisasi memakai satu rumus.

```php
<?php

namespace App\Services\Pos;

use App\Models\CashierSession;

class CashierSessionSummaryService
{
    public function summarize(CashierSession $session): array
    {
        $orders = $session->orders()->where('payment_status', 'paid');
        $cashSales = (float) (clone $orders)->where('payment_method', 'cash')->sum('total_amount');
        $qrisSales = (float) (clone $orders)->where('payment_method', 'qris')->sum('total_amount');
        $transferSales = (float) (clone $orders)->where('payment_method', 'transfer')->sum('total_amount');
        $cashIn = (float) $session->cashMovements()->where('type', 'cash_in')->sum('amount');
        $cashOut = (float) $session->cashMovements()->where('type', 'cash_out')->sum('amount');
        $openingCash = (float) $session->opening_cash;
        $expectedCash = $openingCash + $cashSales + $cashIn - $cashOut;

        return [
            'cashier_session_id' => $session->id,
            'store_id' => $session->store_id,
            'employee_id' => $session->employee_id,
            'status' => $session->status,
            'opened_at' => $session->opened_at,
            'closed_at' => $session->closed_at,
            'opening_cash' => $openingCash,
            'cash_sales' => $cashSales,
            'qris_sales' => $qrisSales,
            'transfer_sales' => $transferSales,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $expectedCash,
            'closing_cash' => $session->closing_cash === null ? null : (float) $session->closing_cash,
            'cash_difference' => $session->cash_difference === null ? null : (float) $session->cash_difference,
            'total_orders' => (clone $orders)->count(),
        ];
    }
}
```

Lalu di `CashierSessionController`:
1. Hapus method `private function summaryData(...)`.
2. Ganti setiap `$this->summaryData($x)` menjadi `app(CashierSessionSummaryService::class)->summarize($x)`, atau suntikkan service lewat constructor.
3. Jalankan `php artisan test --filter=PosCheckoutSafetyTest`. Tes print-summary yang sudah ada harus tetap lulus.

### 7.2 `app/Services/Pos/OrderNumberGenerator.php` (baru)

Formatnya sama dengan `CreateCashierOrderService::generateOrderNumber()`, ditambah cek keunikan karena satu batch sinkron bisa membuat beberapa order dalam detik yang sama.

```php
<?php

namespace App\Services\Pos;

use App\Models\Order;
use RuntimeException;

class OrderNumberGenerator
{
    public function generate(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $number = 'ORD-'.now()->format('YmdHis').'-'.random_int(1000, 9999);

            if (! Order::query()->where('order_number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException('Gagal membuat nomor order unik.');
    }
}
```

Opsional, di luar cakupan: `CreateCashierOrderService` juga bisa memakai generator ini.

## 8. Langkah 4 — Inti sinkronisasi

Semua file di bagian ini berada di `app/Services/Pos/Sync/`.

### 8.1 `SyncRejected.php` dan `SyncRetry.php`

```php
<?php

namespace App\Services\Pos\Sync;

use RuntimeException;

class SyncRejected extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
```

```php
<?php

namespace App\Services\Pos\Sync;

use RuntimeException;

class SyncRetry extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
```

### 8.2 `SyncEntryHandler.php`

```php
<?php

namespace App\Services\Pos\Sync;

interface SyncEntryHandler
{
    /**
     * Process one entry inside the caller's DB transaction.
     * Returns extra result fields (at least `server_id`).
     *
     * @throws SyncRejected|SyncRetry
     */
    public function handle(SyncContext $context, string $localId, array $payload): array;
}
```

### 8.3 `ValidatesSyncPayload.php`

```php
<?php

namespace App\Services\Pos\Sync;

use Illuminate\Support\Facades\Validator;

trait ValidatesSyncPayload
{
    private function validatePayload(array $payload, array $rules): array
    {
        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            throw new SyncRejected('invalid_payload', 'Data tidak valid: '.$validator->errors()->first());
        }

        return $validator->validated();
    }
}
```

### 8.4 `SyncContext.php`

```php
<?php

namespace App\Services\Pos\Sync;

use App\Models\CashierSession;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Carbon;

class SyncContext
{
    public function __construct(
        public readonly int $storeId,
        public readonly User $user,
    ) {}

    public function assertStore(int $storeId): void
    {
        if ($storeId !== $this->storeId) {
            throw new SyncRejected('store_mismatch', 'Toko pada data tidak sesuai dengan toko permintaan.');
        }
    }

    public function assertEmployeeInStore(int $employeeId): void
    {
        $belongs = Employee::query()
            ->whereKey($employeeId)
            ->where(fn ($query) => $query
                ->where('store_id', $this->storeId)
                ->orWhereHas('stores', fn ($stores) => $stores->whereKey($this->storeId)))
            ->exists();

        if (! $belongs) {
            throw new SyncRejected('employee_not_in_store', 'Karyawan tidak terdaftar di toko ini.');
        }
    }

    /**
     * Finds the session an entry belongs to, locked for update.
     * Server id wins over the tablet's local id when both are present.
     */
    public function session(array $payload, bool $mustBeOpen): CashierSession
    {
        $query = CashierSession::query()->where('store_id', $this->storeId)->lockForUpdate();

        $session = ! empty($payload['session_server_id'])
            ? $query->whereKey($payload['session_server_id'])->first()
            : $query->where('client_id', $payload['session_local_id'])->first();

        if ($session === null) {
            throw new SyncRetry('session_unknown', 'Sesi kasir belum diterima server.');
        }

        if ($mustBeOpen && $session->status !== 'open') {
            throw new SyncRejected('session_closed', 'Sesi kasir sudah ditutup.');
        }

        return $session;
    }

    /** Tablet times arrive in UTC; columns are stored in the app timezone (Asia/Jakarta). */
    public function localTime(string $iso): Carbon
    {
        return Carbon::parse($iso)->setTimezone(config('app.timezone'));
    }
}
```

### 8.5 `PosSyncService.php`

```php
<?php

namespace App\Services\Pos\Sync;

use App\Models\PosSyncEntry;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

class PosSyncService
{
    public function __construct(
        private readonly SessionOpenHandler $sessionOpen,
        private readonly OrderHandler $order,
        private readonly CashMovementHandler $cashMovement,
        private readonly SessionCloseHandler $sessionClose,
    ) {}

    /**
     * @param  array<int, array{local_id: string, type: string, payload: array}>  $entries
     * @return array<int, array<string, mixed>>
     */
    public function process(int $storeId, User $user, array $entries): array
    {
        $context = new SyncContext($storeId, $user);
        $results = [];

        foreach (array_values($entries) as $index => $entry) {
            try {
                $results[] = $this->processEntry($context, $entry);
            } catch (Throwable $exception) {
                report($exception);

                // Stop here: this entry and everything after it is retried by the tablet.
                foreach (array_slice($entries, $index) as $pending) {
                    $results[] = $this->result($pending['local_id'], 'retry', 'server_error', 'Server sedang bermasalah. Data akan dikirim ulang.');
                }

                break;
            }
        }

        return $results;
    }

    private function processEntry(SyncContext $context, array $entry): array
    {
        $localId = $entry['local_id'];
        $hash = hash('sha256', $entry['type'].'|'.json_encode($entry['payload']));

        try {
            return DB::transaction(function () use ($context, $entry, $localId, $hash) {
                $existing = PosSyncEntry::query()->where('local_id', $localId)->lockForUpdate()->first();

                if ($existing !== null) {
                    if ($existing->payload_hash !== $hash) {
                        return $this->result($localId, 'rejected', 'local_id_reused', 'ID data sudah dipakai untuk data yang berbeda.');
                    }

                    return [...$existing->result, 'duplicate' => true];
                }

                $fields = $this->handler($entry['type'])->handle($context, $localId, $entry['payload']);
                $result = ['local_id' => $localId, 'status' => 'ok', ...$fields, 'duplicate' => false];

                PosSyncEntry::query()->create([
                    'local_id' => $localId,
                    'type' => $entry['type'],
                    'store_id' => $context->storeId,
                    'user_id' => $context->user->id,
                    'payload_hash' => $hash,
                    'result' => $result,
                    'processed_at' => now(),
                ]);

                return $result;
            });
        } catch (SyncRejected $rejected) {
            // Not recorded: the tablet may retry after the cause is fixed.
            return $this->result($localId, 'rejected', $rejected->errorCode, $rejected->getMessage());
        } catch (SyncRetry $retry) {
            return $this->result($localId, 'retry', $retry->errorCode, $retry->getMessage());
        } catch (UniqueConstraintViolationException) {
            // Another request is processing the same local_id right now.
            return $this->result($localId, 'retry', 'in_progress', 'Data sedang diproses. Akan dikirim ulang.');
        }
    }

    private function handler(string $type): SyncEntryHandler
    {
        return match ($type) {
            'session_open' => $this->sessionOpen,
            'order' => $this->order,
            'cash_movement' => $this->cashMovement,
            'session_close' => $this->sessionClose,
        };
    }

    private function result(string $localId, string $status, string $code, string $message): array
    {
        return ['local_id' => $localId, 'status' => $status, 'code' => $code, 'message' => $message];
    }
}
```

**Kenapa begini:**
- **Satu entri, satu `DB::transaction`.** `SyncRejected` yang dilempar di tengah handler membatalkan semua tulisan entri itu, misalnya order tanpa detail, lalu ditangkap di luar transaksi.
- **Hanya hasil `ok` yang dicatat** di `pos_sync_entries`. Pengiriman ulang mendapat hasil yang sama tanpa memproses ulang.
- **Dua request dengan `local_id` sama** bersamaan: salah satunya gagal di unique index `pos_sync_entries.local_id` atau `orders.client_id` dan mendapat `retry`, lalu pengiriman berikutnya mendapat `duplicate: true`.

## 9. Langkah 5 — Handler per jenis entri

### 9.1 `SessionOpenHandler.php`

```php
<?php

namespace App\Services\Pos\Sync;

use App\Models\CashierSession;

class SessionOpenHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'store_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'opening_notes' => ['nullable', 'string', 'max:1000'],
            'opened_at' => ['required', 'date'],
        ]);

        $context->assertStore((int) $data['store_id']);
        $context->assertEmployeeInStore((int) $data['employee_id']);

        $hasOpenSession = CashierSession::query()
            ->where('store_id', $context->storeId)
            ->where('employee_id', $data['employee_id'])
            ->where('status', 'open')
            ->lockForUpdate()
            ->exists();

        if ($hasOpenSession) {
            throw new SyncRejected('session_conflict', 'Masih ada sesi kasir lain yang terbuka untuk karyawan ini di toko ini.');
        }

        $session = CashierSession::query()->create([
            'client_id' => $localId,
            'store_id' => $context->storeId,
            'employee_id' => $data['employee_id'],
            'opened_by' => $data['employee_id'],
            'opening_cash' => $data['opening_cash'],
            'opening_notes' => $data['opening_notes'] ?? null,
            'status' => 'open',
            'opened_at' => $context->localTime($data['opened_at']),
        ]);

        return ['server_id' => $session->id];
    }
}
```

### 9.2 `OrderHandler.php`

```php
<?php

namespace App\Services\Pos\Sync;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDetailModifier;
use App\Models\Payment;
use App\Models\PosModifier;
use App\Models\Product;
use App\Services\Pos\OrderNumberGenerator;
use App\Services\Pos\StockDeductionService;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class OrderHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function __construct(
        private readonly OrderNumberGenerator $orderNumbers,
        private readonly StockDeductionService $stockDeduction,
    ) {}

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'session_local_id' => ['required', 'uuid'],
            'session_server_id' => ['nullable', 'integer'],
            'store_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'client_order_number' => ['required', 'string', 'max:40'],
            'ordered_at' => ['required', 'date'],
            'order_type' => ['required', Rule::in(['takeaway', 'dine_in_cashier'])],
            'table_label' => ['nullable', 'string', 'max:100'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'discount' => ['required', 'numeric', 'min:0'],
            'total' => ['required', 'numeric', 'min:0'],
            'amount_paid' => ['nullable', 'required_if:payment_method,cash', 'numeric', 'min:0'],
            'change' => ['nullable', 'required_if:payment_method,cash', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.type' => ['required', Rule::in(['menu', 'custom'])],
            'items.*.product_id' => ['nullable', 'required_if:items.*.type,menu', 'integer'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'items.*.modifiers' => ['present', 'array'],
            'items.*.modifiers.*.modifier_id' => ['nullable', 'integer'],
            'items.*.modifiers.*.name' => ['required', 'string', 'max:255'],
            'items.*.modifiers.*.price_delta' => ['required', 'numeric'],
            'items.*.modifiers.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $context->assertStore((int) $data['store_id']);
        $context->assertEmployeeInStore((int) $data['employee_id']);
        $session = $context->session($data, mustBeOpen: true);

        $lineTotals = $this->assertTotals($data);
        $products = $this->loadProducts($context, $data['items']);
        $modifiers = $this->loadModifiers($data['items']);
        $orderedAt = $context->localTime($data['ordered_at']);
        $isCash = $data['payment_method'] === 'cash';

        $order = Order::query()->create([
            'client_id' => $localId,
            'client_order_number' => $data['client_order_number'],
            'store_id' => $context->storeId,
            'order_number' => $this->orderNumbers->generate(),
            'table_id' => null,
            'table_label' => $data['table_label'] ?? null,
            'order_type' => $data['order_type'],
            'customer_name' => $data['customer_name'] ?? null,
            'employee_id' => $data['employee_id'],
            'cashier_session_id' => $session->id,
            'order_date' => $orderedAt,
            'subtotal' => $data['subtotal'],
            'tax' => 0,
            'discount' => $data['discount'],
            'payment_fee' => 0,
            'total_amount' => $data['total'],
            'payment_method' => $data['payment_method'],
            'payment_status' => 'paid',
            'order_status' => 'preparing',
            'price_mismatch' => $this->hasPriceMismatch($data['items'], $products, $modifiers),
        ]);

        foreach ($data['items'] as $index => $item) {
            $detail = OrderDetail::query()->create([
                'order_id' => $order->id,
                'item_type' => $item['type'],
                'product_id' => $item['type'] === 'menu' ? $item['product_id'] : null,
                'item_name' => $item['name'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'subtotal' => $lineTotals[$index],
                'notes' => $item['notes'] ?? null,
            ]);

            foreach ($item['modifiers'] as $modifier) {
                $modifierId = $modifier['modifier_id'] ?? null;

                OrderDetailModifier::query()->create([
                    'order_detail_id' => $detail->id,
                    // The modifier may have been deleted since the sale; keep the name and price snapshot.
                    'modifier_id' => $modifierId !== null && $modifiers->has($modifierId) ? $modifierId : null,
                    'name' => $modifier['name'],
                    'price_delta' => $modifier['price_delta'],
                    'quantity' => $modifier['quantity'],
                    'subtotal' => (float) $modifier['price_delta'] * (float) $modifier['quantity'] * (float) $item['quantity'],
                ]);
            }
        }

        Payment::query()->create([
            'order_id' => $order->id,
            'payment_method' => $data['payment_method'],
            'amount_paid' => $isCash ? $data['amount_paid'] : $data['total'],
            'change_amount' => $isCash ? (float) $data['amount_paid'] - (float) $data['total'] : 0,
            'payment_fee' => 0,
            'payment_date' => $orderedAt,
            'payment_status' => 'success',
        ]);

        // No StockAvailabilityService here: the sale already happened, stock may go negative.
        $this->stockDeduction->deduct($order);

        return [
            'server_id' => $order->id,
            'order_number' => $order->order_number,
            'price_mismatch' => (bool) $order->price_mismatch,
        ];
    }

    /** @return array<int, float> line subtotal per item index */
    private function assertTotals(array $data): array
    {
        $lineTotals = [];
        $subtotal = 0.0;

        foreach ($data['items'] as $index => $item) {
            if ($item['type'] === 'custom' && $item['modifiers'] !== []) {
                throw new SyncRejected('invalid_payload', 'Data tidak valid: item manual tidak boleh memiliki modifier.');
            }

            $modifierTotal = 0.0;
            foreach ($item['modifiers'] as $modifier) {
                $modifierTotal += (float) $modifier['price_delta'] * (float) $modifier['quantity'] * (float) $item['quantity'];
            }

            $line = (float) $item['unit_price'] * (float) $item['quantity'] + $modifierTotal;
            $lineTotals[$index] = round($line, 2);
            $subtotal += $line;
        }

        $expectedTotal = max($subtotal - (float) $data['discount'], 0);
        $consistent = abs($subtotal - (float) $data['subtotal']) < 1
            && abs($expectedTotal - (float) $data['total']) < 1;

        if ($data['payment_method'] === 'cash') {
            $paid = (float) $data['amount_paid'];
            $consistent = $consistent
                && $paid + 1 > (float) $data['total']
                && abs(($paid - (float) $data['total']) - (float) $data['change']) < 1;
        }

        if (! $consistent) {
            throw new SyncRejected('invalid_totals', 'Total transaksi tidak konsisten dengan item, diskon, dan pembayaran.');
        }

        return $lineTotals;
    }

    private function loadProducts(SyncContext $context, array $items): Collection
    {
        $ids = collect($items)->where('type', 'menu')->pluck('product_id')->unique()->values();

        // Soft-deleted products still count: they existed when the sale happened.
        $products = Product::withTrashed()
            ->whereIn('id', $ids)
            ->where('store_id', $context->storeId)
            ->get()
            ->keyBy('id');

        $missing = $ids->diff($products->keys());
        if ($missing->isNotEmpty()) {
            throw new SyncRejected('product_not_found', 'Produk tidak ditemukan di toko ini: '.$missing->implode(', ').'.');
        }

        return $products;
    }

    /** @return Collection<int, string> price_delta keyed by modifier id */
    private function loadModifiers(array $items): Collection
    {
        $ids = collect($items)
            ->flatMap(fn (array $item) => array_column($item['modifiers'], 'modifier_id'))
            ->filter()
            ->unique();

        return PosModifier::query()->whereIn('id', $ids)->pluck('price_delta', 'id');
    }

    private function hasPriceMismatch(array $items, Collection $products, Collection $modifiers): bool
    {
        foreach ($items as $item) {
            if ($item['type'] === 'menu'
                && abs((float) $products[$item['product_id']]->selling_price - (float) $item['unit_price']) >= 1) {
                return true;
            }

            foreach ($item['modifiers'] as $modifier) {
                $id = $modifier['modifier_id'] ?? null;
                if ($id !== null && $modifiers->has($id)
                    && abs((float) $modifiers[$id] - (float) $modifier['price_delta']) >= 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
```

Hal yang perlu dicek saat mengerjakan:
- **Scope produk.** `OrderTotalService` memfilter produk dengan `where('store_id', $storeId)`, dan `loadProducts` mengikuti aturan yang sama. Kalau ada produk global dengan `store_id = null` yang dijual di semua toko, sesuaikan kedua tempat itu bersama-sama.
- **Kuantitas di `order_details`.** `OrderDetail` meng-cast `quantity` ke integer. Aplikasi hanya mengirim kuantitas bulat, jadi aman.

### 9.3 `CashMovementHandler.php`

```php
<?php

namespace App\Services\Pos\Sync;

use App\Models\CashierCashMovement;
use Illuminate\Validation\Rule;

class CashMovementHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'session_local_id' => ['required', 'uuid'],
            'session_server_id' => ['nullable', 'integer'],
            'type' => ['required', Rule::in(['cash_in', 'cash_out'])],
            'amount' => ['required', 'numeric', 'gt:0'],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'created_at' => ['required', 'date'],
        ]);

        $session = $context->session($data, mustBeOpen: true);

        $movement = new CashierCashMovement([
            'client_id' => $localId,
            'cashier_session_id' => $session->id,
            'store_id' => $context->storeId,
            'employee_id' => $session->employee_id,
            'type' => $data['type'],
            'amount' => $data['amount'],
            'category' => $data['category'] ?? null,
            'description' => $data['description'] ?? null,
        ]);
        // Laravel keeps a created_at that is already set, so the tablet's time is stored.
        $movement->created_at = $context->localTime($data['created_at']);
        $movement->save();

        return ['server_id' => $movement->id];
    }
}
```

### 9.4 `SessionCloseHandler.php`

```php
<?php

namespace App\Services\Pos\Sync;

use App\Services\Pos\CashierSessionSummaryService;

class SessionCloseHandler implements SyncEntryHandler
{
    use ValidatesSyncPayload;

    public function __construct(private readonly CashierSessionSummaryService $summaries) {}

    public function handle(SyncContext $context, string $localId, array $payload): array
    {
        $data = $this->validatePayload($payload, [
            'session_local_id' => ['required', 'uuid'],
            'session_server_id' => ['nullable', 'integer'],
            'closing_cash' => ['required', 'numeric', 'min:0'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
            'closed_at' => ['required', 'date'],
            'client_summary' => ['required', 'array'],
            'client_summary.expected_cash' => ['required', 'numeric'],
            'client_summary.cash_sales' => ['required', 'numeric', 'min:0'],
            'client_summary.non_cash_sales' => ['required', 'numeric', 'min:0'],
            'client_summary.cash_in' => ['required', 'numeric', 'min:0'],
            'client_summary.cash_out' => ['required', 'numeric', 'min:0'],
            'client_summary.order_count' => ['required', 'integer', 'min:0'],
        ]);

        $session = $context->session($data, mustBeOpen: true);
        $server = $this->summaries->summarize($session);
        $client = $data['client_summary'];

        $mismatch = abs($server['expected_cash'] - (float) $client['expected_cash']) >= 1
            || abs($server['cash_sales'] - (float) $client['cash_sales']) >= 1
            || abs(($server['qris_sales'] + $server['transfer_sales']) - (float) $client['non_cash_sales']) >= 1
            || abs($server['cash_in'] - (float) $client['cash_in']) >= 1
            || abs($server['cash_out'] - (float) $client['cash_out']) >= 1
            || $server['total_orders'] !== (int) $client['order_count'];

        $session->update([
            'closing_cash' => $data['closing_cash'],
            'closing_notes' => $data['closing_notes'] ?? null,
            'expected_cash' => $server['expected_cash'],
            'cash_difference' => (float) $data['closing_cash'] - $server['expected_cash'],
            'status' => 'closed',
            'closed_at' => $context->localTime($data['closed_at']),
            'closed_by' => $session->employee_id,
            'client_summary' => $client,
            'summary_mismatch' => $mismatch,
        ]);

        return ['server_id' => $session->id, 'summary_mismatch' => $mismatch];
    }
}
```

`closed_by` diisi pemilik sesi, karena tablet bisa saja menyinkronkan setelah orang lain login. Endpoint `close` lama tetap mengisinya dengan karyawan yang sedang login.

## 10. Langkah 6 — Request, controller, dan route

### 10.1 `app/Http/Requests/Pos/PosSyncRequest.php`

```php
<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PosSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'entries' => ['required', 'array', 'min:1', 'max:20'],
            'entries.*.local_id' => ['required', 'uuid', 'distinct'],
            'entries.*.type' => ['required', Rule::in(['session_open', 'order', 'cash_movement', 'session_close'])],
            'entries.*.payload' => ['required', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.required' => 'store_id wajib diisi.',
            'store_id.exists' => 'Toko tidak ditemukan.',
            'entries.required' => 'entries wajib diisi.',
            'entries.max' => 'Maksimal 20 entri per permintaan.',
            'entries.*.local_id.required' => 'local_id wajib diisi.',
            'entries.*.local_id.uuid' => 'local_id harus berupa UUID.',
            'entries.*.local_id.distinct' => 'local_id tidak boleh berulang dalam satu permintaan.',
            'entries.*.type.in' => 'Jenis entri tidak dikenal.',
            'entries.*.payload.required' => 'payload wajib diisi.',
        ];
    }
}
```

Pesan Indonesia ditulis di sini karena `be-cm` belum punya folder `lang/`, sehingga pesan validasi bawaan Laravel masih berbahasa Inggris.

### 10.2 `app/Http/Controllers/Api/Pos/PosSyncController.php`

```php
<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\PosSyncRequest;
use App\Services\Pos\Sync\PosSyncService;
use Illuminate\Http\JsonResponse;

class PosSyncController extends Controller
{
    public function store(PosSyncRequest $request, PosSyncService $service): JsonResponse
    {
        $user = $request->user();

        if (! $user->employee_id) {
            return response()->json([
                'status' => 'gagal',
                'message' => 'user belum terhubung ke employee',
                'data' => null,
            ], 422);
        }

        $validated = $request->validated();
        $results = $service->process((int) $validated['store_id'], $user, $validated['entries']);

        return response()->json([
            'status' => 'sukses',
            'message' => 'ok',
            'data' => ['results' => $results],
        ]);
    }
}
```

### 10.3 `routes/api.php`

Di dalam grup `Route::prefix('pos')` bagian `middleware('auth:sanctum')`, sekitar baris 134–176, tambahkan:

```php
Route::post('sync', [PosSyncController::class, 'store']);
```

Tambahkan juga `use App\Http\Controllers\Api\Pos\PosSyncController;` di bagian atas file. Route ini harus memakai controller, bukan closure, karena produksi menjalankan `route:cache`.

## 11. Langkah 7 — Pencarian order

Tablet perlu mencari order dengan nomor yang tercetak di struk, baik nomor sementara maupun nomor final.

Di `app/Http/Controllers/Api/Pos/OrderController.php`, method `orderQuery()` sekitar baris 44–69, tambahkan setelah filter yang ada:

```php
$search = trim((string) $request->query('search', ''));
if ($search !== '') {
    $query->where(fn ($q) => $q
        ->where('order_number', 'like', "%{$search}%")
        ->orWhere('client_order_number', 'like', "%{$search}%"));
}
```

Filter ini berlaku untuk `GET /pos/orders` dan `GET /pos/orders/paginated`. Di `GET /pos/orders`, `search` juga menonaktifkan default `date` = hari ini, sehingga struk dari hari sebelumnya tetap bisa dicari.

## 12. Langkah 8 — Tes

### 12.1 Persiapan

1. Jalankan dulu `php artisan test --filter=PosCheckoutSafetyTest` untuk memastikan suite yang ada hijau di SQLite.

   Kalau migrasi khusus MySQL (`2026_07_20_000004` dengan `SHOW INDEX`, atau `2026_07_31_000001` dengan `MODIFY ENUM` dan trigger) gagal di SQLite, beri pengaman di awal `up()`-nya:

   ```php
   if (DB::getDriverName() !== 'mysql') {
       return;
   }
   ```
2. Pindahkan `posContext()` dari `PosCheckoutSafetyTest` ke trait `tests/Concerns/CreatesPosContext.php`, supaya bisa dipakai bersama. Ubah method-nya dari `private` menjadi `protected`, lalu `use CreatesPosContext;` di kedua kelas tes.

### 12.2 `tests/Feature/PosSyncTest.php`

```php
<?php

namespace Tests\Feature;

use App\Models\CashierSession;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPosContext;
use Tests\TestCase;

class PosSyncTest extends TestCase
{
    use CreatesPosContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite extension is not available in this PHP environment.');
        }

        parent::setUp();
    }

    public function test_order_entry_creates_paid_order_with_tablet_prices(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $response = $this->sync($context, [$this->orderEntry($context, unitPrice: 12000)])->assertOk();

        $response->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.duplicate', false)
            ->assertJsonPath('data.results.0.price_mismatch', true);
        $this->assertStringStartsWith('ORD-', $response->json('data.results.0.order_number'));
        $this->assertDatabaseHas('orders', [
            'client_order_number' => 'T1-261011-0001',
            'cashier_session_id' => $context['session']->id,
            'subtotal' => 24000,
            'total_amount' => 24000,
            'payment_status' => 'paid',
            'order_status' => 'preparing',
            'price_mismatch' => true,
        ]);
        $this->assertDatabaseHas('order_details', ['item_name' => 'Americano', 'unit_price' => 12000, 'quantity' => 2]);
        $this->assertDatabaseHas('payments', ['amount_paid' => 50000, 'change_amount' => 26000, 'payment_status' => 'success']);
    }

    public function test_same_local_id_twice_creates_one_order(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);

        $first = $this->sync($context, [$entry])->assertOk();
        $second = $this->sync($context, [$entry])->assertOk();

        $this->assertDatabaseCount('orders', 1);
        $second->assertJsonPath('data.results.0.status', 'ok')->assertJsonPath('data.results.0.duplicate', true);
        $this->assertSame($first->json('data.results.0.server_id'), $second->json('data.results.0.server_id'));
    }

    public function test_reused_local_id_with_different_payload_is_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $this->sync($context, [$entry])->assertOk();

        $changed = $this->orderEntry($context, unitPrice: 15000, localId: $entry['local_id']);
        $this->sync($context, [$changed])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'local_id_reused');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_rejected_entry_does_not_block_the_next_one(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $bad = $this->orderEntry($context, productId: 999999);
        $good = $this->orderEntry($context);

        $this->sync($context, [$bad, $good])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'product_not_found')
            ->assertJsonPath('data.results.1.status', 'ok');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_inconsistent_totals_are_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->orderEntry($context);
        $entry['payload']['total'] = 1000;

        $this->sync($context, [$entry])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'invalid_totals');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_order_is_accepted_even_when_stock_is_short(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        Product::query()->whereKey($context['product']->id)->update(['current_stock' => 0]);

        $this->sync($context, [$this->orderEntry($context)])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('stock_transactions', [
            'product_id' => $context['product']->id,
            'transaction_type' => 'out',
            'reference_type' => 'sale',
            'quantity' => 2,
        ]);
    }

    public function test_session_open_then_order_in_the_same_batch(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);
        $sessionLocalId = (string) Str::uuid();

        $response = $this->sync($context, [
            $this->sessionOpenEntry($context, $sessionLocalId),
            $this->orderEntry($context, sessionLocalId: $sessionLocalId, sessionServerId: null),
        ])->assertOk();

        $response->assertJsonPath('data.results.0.status', 'ok')->assertJsonPath('data.results.1.status', 'ok');
        $session = CashierSession::query()->where('client_id', $sessionLocalId)->firstOrFail();
        $this->assertDatabaseHas('orders', ['cashier_session_id' => $session->id]);
    }

    public function test_session_open_is_rejected_while_another_session_is_open(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [$this->sessionOpenEntry($context, (string) Str::uuid())])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'session_conflict');
    }

    public function test_order_for_unknown_session_asks_for_retry(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [$this->orderEntry($context, sessionLocalId: (string) Str::uuid(), sessionServerId: null)])
            ->assertJsonPath('data.results.0.status', 'retry')
            ->assertJsonPath('data.results.0.code', 'session_unknown');
    }

    public function test_session_close_matches_server_summary(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $this->sync($context, [$this->orderEntry($context)])->assertOk();

        $this->sync($context, [$this->sessionCloseEntry($context, expectedCash: 520000, cashSales: 20000)])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.summary_mismatch', false);

        $this->assertDatabaseHas('cashier_sessions', [
            'id' => $context['session']->id,
            'status' => 'closed',
            'expected_cash' => 520000,
            'summary_mismatch' => false,
        ]);
    }

    public function test_session_close_flags_a_summary_mismatch(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);

        $this->sync($context, [$this->sessionCloseEntry($context, expectedCash: 530000, cashSales: 30000)])
            ->assertJsonPath('data.results.0.status', 'ok')
            ->assertJsonPath('data.results.0.summary_mismatch', true);
        $this->assertDatabaseHas('cashier_sessions', ['id' => $context['session']->id, 'status' => 'closed', 'summary_mismatch' => true]);
    }

    public function test_cash_movement_into_closed_session_is_rejected(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $context['session']->update(['status' => 'closed', 'closed_at' => now()]);

        $this->sync($context, [$this->cashMovementEntry($context)])
            ->assertJsonPath('data.results.0.status', 'rejected')
            ->assertJsonPath('data.results.0.code', 'session_closed');
    }

    public function test_cash_movement_keeps_the_tablet_time(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entry = $this->cashMovementEntry($context);

        $this->sync($context, [$entry])->assertJsonPath('data.results.0.status', 'ok');

        $this->assertDatabaseHas('cashier_cash_movements', [
            'client_id' => $entry['local_id'],
            'type' => 'cash_out',
            'amount' => 20000,
            'created_at' => '2026-10-11 09:00:00',
        ]);
    }

    public function test_store_without_access_is_forbidden(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $other = Store::query()->create(['store_name' => 'Other', 'code' => 'OTHER'.uniqid(), 'is_active' => true]);

        $this->postJson('/api/pos/sync', ['store_id' => $other->id, 'entries' => [$this->orderEntry($context)]])
            ->assertForbidden();
    }

    public function test_more_than_twenty_entries_is_invalid(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $entries = array_map(fn () => $this->orderEntry($context), range(1, 21));

        $this->sync($context, $entries)->assertStatus(422);
    }

    public function test_orders_can_be_searched_by_client_order_number(): void
    {
        $context = $this->posContext();
        Sanctum::actingAs($context['user']);
        $this->sync($context, [$this->orderEntry($context)])->assertOk();

        $this->getJson('/api/pos/orders?store_id='.$context['store']->id.'&search=T1-261011-0001')
            ->assertOk()
            ->assertJsonPath('data.0.client_order_number', 'T1-261011-0001');
    }

    private function sync(array $context, array $entries)
    {
        return $this->postJson('/api/pos/sync', ['store_id' => $context['store']->id, 'entries' => $entries]);
    }

    private function orderEntry(
        array $context,
        int $unitPrice = 10000,
        ?int $productId = null,
        ?string $localId = null,
        ?string $sessionLocalId = null,
        ?int $sessionServerId = -1,
    ): array {
        $total = $unitPrice * 2;

        return [
            'local_id' => $localId ?? (string) Str::uuid(),
            'type' => 'order',
            'payload' => [
                'session_local_id' => $sessionLocalId ?? (string) Str::uuid(),
                'session_server_id' => $sessionServerId === -1 ? $context['session']->id : $sessionServerId,
                'store_id' => $context['store']->id,
                'employee_id' => $context['employee']->id,
                'client_order_number' => 'T1-261011-0001',
                'ordered_at' => '2026-10-11T01:10:00Z',
                'order_type' => 'takeaway',
                'table_label' => null,
                'customer_name' => null,
                'payment_method' => 'cash',
                'subtotal' => $total,
                'discount' => 0,
                'total' => $total,
                'amount_paid' => 50000,
                'change' => 50000 - $total,
                'items' => [[
                    'type' => 'menu',
                    'product_id' => $productId ?? $context['product']->id,
                    'name' => 'Americano',
                    'unit_price' => $unitPrice,
                    'quantity' => 2,
                    'notes' => null,
                    'modifiers' => [],
                ]],
            ],
        ];
    }

    private function sessionOpenEntry(array $context, string $localId): array
    {
        return [
            'local_id' => $localId,
            'type' => 'session_open',
            'payload' => [
                'store_id' => $context['store']->id,
                'employee_id' => $context['employee']->id,
                'opening_cash' => 500000,
                'opening_notes' => null,
                'opened_at' => '2026-10-11T01:00:00Z',
            ],
        ];
    }

    private function cashMovementEntry(array $context): array
    {
        return [
            'local_id' => (string) Str::uuid(),
            'type' => 'cash_movement',
            'payload' => [
                'session_local_id' => (string) Str::uuid(),
                'session_server_id' => $context['session']->id,
                'type' => 'cash_out',
                'amount' => 20000,
                'category' => 'Operasional',
                'description' => 'Beli kantong plastik',
                'created_at' => '2026-10-11T02:00:00Z',
            ],
        ];
    }

    private function sessionCloseEntry(array $context, int $expectedCash, int $cashSales): array
    {
        return [
            'local_id' => (string) Str::uuid(),
            'type' => 'session_close',
            'payload' => [
                'session_local_id' => (string) Str::uuid(),
                'session_server_id' => $context['session']->id,
                'closing_cash' => $expectedCash,
                'closing_notes' => null,
                'closed_at' => '2026-10-11T10:00:00Z',
                'client_summary' => [
                    'expected_cash' => $expectedCash,
                    'cash_sales' => $cashSales,
                    'non_cash_sales' => 0,
                    'cash_in' => 0,
                    'cash_out' => 0,
                    'order_count' => $cashSales > 0 ? 1 : 0,
                ],
            ],
        ];
    }
}
```

Catatan tes:
- **Rekap sesi.** `posContext()` membuka sesi dengan modal Rp500.000. Satu order tunai Rp20.000 membuat `expected_cash` menjadi Rp520.000.
- **Waktu.** `'2026-10-11T02:00:00Z'` menjadi `2026-10-11 09:00:00` di Asia/Jakarta (UTC+7). Kalau `.env.testing` memakai zona lain, sesuaikan nilai tes.
- **Tanpa pencarian.** Tes `test_orders_can_be_searched_by_client_order_number` mengandalkan respons `GET /pos/orders` yang berupa array di `data`. Sesuaikan path JSON bila bentuknya lain.

### 12.3 Perintah

```bash
php artisan test --filter=PosSyncTest
php artisan test
```

Kedua perintah harus hijau sebelum merge.

## 13. Langkah 9 — Dokumentasi API

1. Tambahkan anotasi `OA\Post` untuk `/api/pos/sync` di `app/Docs/ApiDocs.php`, mengikuti pola cashier-orders (sekitar baris 724).
2. Panduan ini sudah disalin ke root `be-cm` sebagai `POS_OFFLINE_SYNC_API.md`, mengikuti dokumen `POS_*_API.md` lain. Kalau implementasi mengubah kontrak di §4, perbarui file itu dan salinannya di repo `calon_mantoe` sekaligus.
3. Kontrak di §4 menggantikan bagian kontrak di desain induk bila ada perbedaan.

## 14. Rilis

`be-cm` terdeploy otomatis setiap push ke `main` (`.github/workflows/deploy-backend.yml`). Karena itu:

1. Kerjakan di branch `feat/pos-offline-sync`, lalu merge lewat pull request setelah tes hijau.
2. Pastikan pipeline deploy menjalankan `php artisan migrate --force`. Kalau tidak, jalankan migrasi manual tepat setelah deploy.
3. Uji di staging, atau di produksi dengan toko pilot, memakai curl:

   ```bash
   curl -X POST "$API/api/pos/sync" \
     -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" \
     -d '{"store_id":1,"entries":[{"local_id":"'"$(uuidgen)"'","type":"cash_movement","payload":{"session_local_id":"00000000-0000-4000-8000-000000000000","session_server_id":7,"type":"cash_in","amount":1000,"category":"Uji","description":"Uji sinkron","created_at":"2026-10-11T02:00:00Z"}}]}'
   ```

   Kirim perintah yang sama dua kali dengan `local_id` yang sama, dan pastikan hasil kedua `duplicate: true`. Gunakan sesi uji, karena perintah ini benar-benar menambah uang masuk.
4. Endpoint lama tetap jalan, jadi tablet versi sekarang tidak terganggu sampai aplikasi versi offline dipasang.
5. Pantau setelah rilis:
   - order dengan `price_mismatch = true`;
   - sesi dengan `summary_mismatch = true`;
   - produk dengan stok minus di laporan stok rendah;
   - log error dari `report()` di `PosSyncService`.

## 15. Checklist selesai

- [ ] Empat migrasi berjalan di MySQL lokal, dan `migrate:rollback` juga berjalan
- [ ] Model diperbarui (`fillable`, `casts`)
- [ ] `CashierSessionSummaryService` dipakai `CashierSessionController`; tes lama tetap hijau
- [ ] `OrderNumberGenerator`
- [ ] `PosSyncService` dan empat handler
- [ ] `PosSyncRequest`, `PosSyncController`, dan route `POST /pos/sync`
- [ ] Parameter `search` di `GET /pos/orders`
- [ ] `tests/Feature/PosSyncTest.php` hijau, dan seluruh suite hijau
- [ ] Anotasi `ApiDocs.php` dan `POS_OFFLINE_SYNC_API.md`
- [ ] Uji curl: duplikat, sesi tidak dikenal, akses toko
- [ ] Merge lewat PR; migrasi berjalan di produksi

## 16. Perbedaan dari desain induk

Kode `be-cm` membuat beberapa detail berbeda dari desain induk §9. Desain induk sudah diperbarui mengikuti tabel ini.

| Desain induk | Panduan ini | Alasan |
|---|---|---|
| Kolom baru `orders.ordered_at` | Memakai `orders.order_date` yang sudah ada | Kolom itu memang waktu order dan dipakai laporan |
| Request hanya berisi `entries` | Ditambah `store_id` di level atas | `EnsureStoreAccess` membaca `store_id` dari input level atas |
| Entri merujuk sesi hanya lewat `session_local_id` | Ditambah `session_server_id` opsional | Sesi yang dibuka sebelum versi offline (ditarik dari server) tidak punya `client_id` di server |
| Error server 5xx menghentikan batch | HTTP 200; entri gagal dan sesudahnya mendapat `retry` / `server_error` | Tablet menangani semua hasil per entri dengan satu cara |
| Hasil ditolak disimpan | Hanya hasil `ok` yang disimpan | Supaya "Coba lagi" bisa berhasil setelah masalahnya diperbaiki |
| Tanda khusus untuk stok minus | Tidak ada kolom baru | Laporan stok rendah sudah menampilkan stok ≤ minimum, termasuk yang minus |
| Tabel `order_items`, `cash_movements` | `order_details`, `cashier_cash_movements`, dan `payments` | Nama tabel di `be-cm` |
| Kode hasil | Ditambah `invalid_payload`, `store_mismatch`, `employee_not_in_store`, `local_id_reused`, `product_not_found`, `invalid_totals`, `in_progress`, `server_error` | Rincian penanganan per kasus |
| Pencarian dengan nomor sementara | Parameter baru `search` di `GET /pos/orders` | `be-cm` belum punya pencarian order |

## 17. Catatan implementasi

Ditulis setelah implementasi (11 Oktober 2026). Kontrak API §4 **tidak berubah**. Yang berbeda dari kode di panduan ini:

| Bagian | Perubahan | Alasan |
|---|---|---|
| §8.5 `PosSyncService` | Handler di-*resolve* dari container per jenis entri (`app(OrderHandler::class)`), bukan disuntik lewat constructor | Hanya handler yang dipakai batch yang dibangun; tes bisa mengganti handler untuk menguji `server_error` |
| §8.5 `PosSyncService` | `DB::transaction($callback, 3)` | Di MySQL, dua request bersamaan dengan `local_id` sama bisa deadlock. Laravel mengulang transaksi, dan percobaan berikutnya mendapat `duplicate: true`, bukan `server_error` |
| §9.2 `loadModifiers()` | Difilter `store_id` toko permintaan | `modifier_id` milik toko lain tidak boleh tersimpan sebagai relasi atau dipakai menilai `price_mismatch`; nama dan harganya tetap disimpan sebagai snapshot |
| §9.2 diskon | `orders.discount = min(discount, subtotal)` | Menjaga `subtotal − discount = total_amount` di database, sama seperti `OrderTotalService` |
| §9.2 stok | `StockDeductionService::deduct($order, $orderedAt)`; parameter kedua opsional | `stock_transactions.transaction_date` memakai jam jual, bukan jam sinkron, sehingga kartu stok dan ringkasan harian tetap urut. Pemanggil lama tidak berubah |
| §12.1 persiapan tes | Saran "return di awal `up()`" **tidak dipakai** | Untuk `2026_07_20_000004` saran itu akan melewatkan kolom `categories.store_id`. Yang dipasang guard hanya pernyataan khusus MySQL: `SHOW INDEX` (000004), `UPDATE … JOIN` (000003, 000009), dan `ALTER … MODIFY` (2026_07_31_000001, yang di SQLite diganti `enum(...)->change()`) |
| §12.1 persiapan tes | Koneksi `sqlite` di `config/database.php` diberi `'pragmas' => ['legacy_alter_table' => 'ON']` | View `stock_report` membuat rebuild tabel `products` di SQLite gagal |
| §12.1 suite lama | Dua bug endpoint lama diperbaiki: `PUT /pos/carts/{cart}/items` dengan `items: []` kini mengosongkan cart (sebelumnya 422), dan retry checkout cart bernama dengan key yang sama kini mengembalikan order yang sama dengan 200 (sebelumnya 422 "keranjang tidak aktif") | Keduanya bertentangan dengan `POS_CART_SYNC_ITEMS_API.md` dan `POS_CHECKOUT_SAFETY_API.md`, dan baru terlihat setelah suite bisa dijalankan |
| §8.5 hash payload | Payload dikanonikkan (key objek diurutkan, urutan list tetap) sebelum di-hash | Urutan key JSON tidak bermakna. Tanpa ini, kiriman ulang dengan urutan key berbeda ditolak `local_id_reused`, sehingga kasir terdorong menginput ulang penjualan |
| §9 validasi payload | Batas atas uang `1.000.000.000.000`, kuantitas `10.000`, dan tanggal antara `2000-01-01` dan `2038-01-19` | Nilai di luar tipe kolom (mis. jam tablet ter-reset ke 1970 masuk kolom TIMESTAMP) membuat insert gagal di setiap kiriman ulang dan memacetkan antrian. Kini ditolak `invalid_payload` |
| §12.2 tes | Ditambah tes untuk kode hasil yang belum diuji, modifier toko lain, sesi tertutup, "Coba lagi" setelah diperbaiki, error di tengah batch, item manual, pembayaran non-tunai, diskon > subtotal, dan waktu transaksi stok. Tes pencarian diperkuat dengan dua order | Tes versi panduan untuk pencarian tetap lulus walau filter belum ada |
| §4.5 pesan `invalid_payload` | Berbahasa Indonesia untuk semua aturan validasi, nama field teknis tetap (mis. `ordered at`, `items.0.quantity`) | Pesan per entri ditampilkan ke kasir, tetapi bawaan Laravel berbahasa Inggris. Format `Data tidak valid: <pesan pertama>` dan kode hasil tidak berubah |

**Menjalankan tes.** `php.ini` lokal belum mengaktifkan `pdo_sqlite` (DLL-nya ada). Tanpa mengubah `php.ini`:

```bash
php -d extension=pdo_sqlite vendor/bin/phpunit --filter PosSyncTest
php -d extension=pdo_sqlite vendor/bin/phpunit
```

Hasil saat ditulis: 63 tes lulus (42 di `PosSyncTest`). `composer test` / `php artisan test` baru bisa dipakai setelah `extension=pdo_sqlite` diaktifkan di `php.ini`.

**Keputusan produk yang masih terbuka.** Order atau mutasi kas yang `rejected` tidak bisa diterima lagi setelah `session_close` untuk sesi itu tersinkron, karena entri ke sesi tertutup selalu `session_closed` (§4.5). Tablet harus menahan `session_close` sampai entri `rejected` sesi itu diselesaikan, atau penjualan itu dicatat manual. Alternatifnya: server menerima entri terlambat bila `ordered_at`/`created_at` ≤ `closed_at`, lalu menghitung ulang rekap dan menandai `summary_mismatch`. Ini perubahan kontrak, jadi perlu diputuskan sebelum aplikasi offline dirilis.

**Belum dilakukan.** Migrasi belum dijalankan di MySQL (server lokal mati saat implementasi; DDL MySQL sudah dicek lewat grammar Laravel), uji curl §14, dan pembaruan salinan dokumen ini di repo `calon_mantoe`.

## 18. Perilaku tablet terhadap backend

Ditulis 23 Oktober 2026 dari aplikasi `calon_mantoe` branch `feat/offline-mode`. Kontrak §4 **tidak berubah**. Bagian ini menjelaskan cara tablet memakai endpoint, supaya perubahan di backend tidak mematahkannya.

### 18.1 Respons untuk seluruh request `POST /pos/sync`

| Respons | Perilaku tablet |
|---|---|
| Tidak ada jawaban (jaringan putus, timeout), 5xx, 408, 429 | Semua entri batch kembali antri dan dikirim ulang dengan jeda 30 detik, 1 menit, 2 menit, lalu 5 menit. Tidak dihitung sebagai percobaan, jadi tidak membuat entri masuk "perlu perhatian" |
| 401 | Token dihapus dan kasir kembali ke halaman login. Antrian tetap di tablet dan dikirim setelah login ulang |
| 4xx lain, misalnya `422` "user belum terhubung ke employee" atau `403` "tidak memiliki akses ke toko ini" | Dianggap **penolakan untuk akun ini**. Entri tetap antri dan dicoba lagi. Logout dan ganti toko diizinkan walau masih ada antrian. Setelah **logout**, kasir diberi tahu bahwa data tetap tersimpan di tablet sampai akun yang diterima server masuk. Setelah ganti toko, data itu menjadi antrian toko lain (§18.2) dan terlihat di panel Sinkronisasi sebagai "Data toko lain" |

Pesan respons 4xx ditampilkan ke kasir apa adanya: pesan pertama di `errors` bila ada, kalau tidak `message`. Karena itu tulis sebagai kalimat bahasa Indonesia yang bisa dipahami kasir.

Hasil `retry` per entri (§4.4) dihitung terpisah: setelah 8 kali `retry` berturut-turut, entri masuk "perlu perhatian" dengan tombol "Coba lagi" dan "Abaikan", tetapi tetap dikirim.

### 18.2 Toko pada request

- Setiap putaran, tablet mengirim antrian toko aktif lebih dulu, lalu antrian toko lain yang masih tersimpan di tablet (misalnya data sebelum `current_store_id` akun berubah dari perangkat lain, atau sebelum ganti toko). Antrian toko lain dilewati bila putaran itu gagal karena jaringan atau token ditolak. Setiap request memakai `store_id` toko pemilik data.
- Karena itu backend harus memeriksa `store_id` terhadap toko yang **boleh diakses** akun (`EnsureStoreAccess`), bukan terhadap `current_store_id`. Kalau akun tidak punya akses (403), tablet mencoba lagi di setiap putaran sampai akun yang berhak masuk.
- Tablet tidak memulai `POST /pos/sync` selama tidak ada akun yang login. Kalau kasir logout saat sinkron berjalan, tablet berhenti sebelum batch berikutnya; hanya request yang sudah terkirim sebelum logout yang tetap selesai.

### 18.3 Persiapan awal toko

Saat sebuah toko pertama kali dipakai di tablet, aplikasi memanggil sekali `GET /pos/menu` (semua halaman, `per_page=100`), `GET /categories`, `GET /pos/cashier-sessions/current`, dan `GET /pos/carts`, semuanya dengan `store_id` toko itu.

| Kondisi | Perilaku tablet |
|---|---|
| Menu, kategori, atau sesi kasir gagal | Persiapan gagal. Layar "Siapkan mode offline" menampilkan pesannya (dengan kode HTTP bila ada), dengan tombol Coba Lagi, Ganti Store, dan Keluar |
| `GET /pos/carts` tidak terjawab, atau membalas 408, 429, 502, 503, 504 | Persiapan gagal dan diulang, supaya keranjang server tidak hilang |
| `GET /pos/carts` membalas error lain (500 atau 4xx) | Toko tetap disiapkan **tanpa** keranjang server, dan kasir diberi tahu. Keranjang itu tidak diimpor lagi |

- `GET /pos/cashier-sessions/current` mengembalikan sesi milik akun yang login, dan tablet juga hanya memakai sesi kasir milik karyawan yang sedang login.
- Setelah toko siap, setiap kali aplikasi dibuka, akun berganti, atau toko diganti, tablet mengunduh ulang `GET /pos/menu` dan `GET /categories` di belakang layar. Tombol "Cek & Sinkronkan" juga melakukannya, dan memakai `GET /me` untuk mengukur latensi.

**Sudah diperbaiki.** Sebelumnya `CartController::cartResponse()` membaca `$item->product->selling_price` dan `$item->product->product_name` tanpa memeriksa produk yang sudah dihapus lunak, sehingga keranjang lama berisi produk terhapus membuat `GET /pos/carts` membalas 500. Sekarang relasi produk dimuat dengan `withTrashed()`: item tetap tampil lengkap dengan nama dan harganya, dan objek `product` pada item memuat `deleted_at` (terisi bila produk sudah dihapus). Checkout keranjang semacam itu ditolak 422 dengan pesan "Produk tidak ditemukan pada toko yang dipilih".

### 18.4 Diskon

Diskon persen dihitung di tablet dan boleh desimal (misalnya 7,5%), lalu dikirim sebagai `discount` dalam **rupiah bulat**. Server tidak pernah menerima persentase. Persen yang formatnya salah (misalnya "7,,5") atau lebih dari 100% membuat tombol bayar nonaktif, jadi tidak pernah terkirim. Aturan hitungan §4.3 tetap berlaku.
