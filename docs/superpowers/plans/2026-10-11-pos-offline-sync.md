# POS Offline Sync — Rencana Implementasi

> **Untuk agent pelaksana:** REQUIRED SUB-SKILL: superpowers:executing-plans (dipilih user: langsung implementasi di sesi ini). Langkah memakai checkbox (`- [ ]`).

**Goal:** Menyediakan `POST /api/pos/sync` agar tablet kasir bisa mengirim transaksi yang dicatat offline (buka sesi, order, mutasi kas, tutup sesi) secara anti-dobel dan per entri.

**Architecture:** Satu controller tipis → `PosSyncService` yang memproses entri berurutan, satu `DB::transaction` per entri, dengan buku catatan `pos_sync_entries` sebagai kunci idempotensi. Logika per jenis entri ada di handler terpisah (`app/Services/Pos/Sync/*Handler.php`). Endpoint lama tidak diubah perilakunya, kecuali dua bug yang ditemukan (Task 0).

**Tech Stack:** Laravel 12.60, PHP 8.2, Sanctum, PHPUnit 11, SQLite in-memory untuk test, MySQL untuk dev/prod.

**Spec:** `POS_OFFLINE_SYNC_API.md` (root repo). Rencana ini merujuk nomor bagian spec (§) dan **tidak** menyalin ulang kodenya. Yang ditulis di sini: keputusan, koreksi terhadap spec, dan test.

## Hasil analisis spec

Spec ini hampir siap pakai: kontrak, migrasi, dan kodenya cocok dengan skema `be-cm`. Temuan saat dicocokkan dengan kode dan dijalankan:

| # | Temuan | Keputusan |
|---|---|---|
| A1 | Suite test **tidak pernah bisa jalan**. `pdo_sqlite` tidak aktif di PHP lokal, dan setelah diaktifkan migrasi gagal karena (a) view `stock_report` memblokir rebuild tabel `products` di SQLite, (b) `UPDATE … JOIN` di `2026_07_20_000003` & `000009`, (c) `SHOW INDEX` di `000004`, (d) `ALTER … MODIFY` di `2026_07_31_000001`. | Task 0. Saran spec §12.1 ("return di awal `up()`") **salah** untuk `000004` karena akan melewatkan kolom `categories.store_id`. Guard hanya bagian MySQL-nya. |
| A2 | Setelah migrasi jalan, 6 dari 16 test lama gagal: **2 bug nyata** (sync cart `items: []` → 422; retry checkout cart bernama dengan key sama → 422, bukan 200) dan 4 asumsi desimal-string MySQL. | Task 0: perbaiki kedua bug sesuai dokumen kontraknya, dan buat assertion netral driver. |
| A3 | `OrderHandler::loadModifiers()` tidak memfilter `store_id`, sehingga `modifier_id` toko lain akan disimpan sebagai FK dan dipakai membandingkan harga. | Filter `where('store_id', $context->storeId)`. Modifier asing/terhapus → `modifier_id = null`, snapshot tetap. |
| A4 | Diskon > subtotal disimpan apa adanya, sehingga `subtotal − discount ≠ total_amount` di DB (laporan omzet menjumlah kolom ini). | Simpan `discount = min(discount, subtotal)`. Kontrak tidak berubah. |
| A5 | `StockDeductionService` mencap `transaction_date = now()`, sehingga penjualan offline tampil di kartu stok pada jam sinkron, bukan jam jual. | Parameter opsional `?CarbonInterface $at = null`; `OrderHandler` mengirim `order_date`. Pemanggil lama tidak berubah. |
| A6 | Di MySQL, dua request bersamaan dengan `local_id` sama bisa saling deadlock (gap lock dari `SELECT … FOR UPDATE` pada baris yang belum ada). Deadlock bukan `UniqueConstraintViolationException`, jadi jatuh ke `server_error` untuk sisa batch. | `DB::transaction($callback, 3)`: Laravel mengulang otomatis bila terjadi deadlock, dan percobaan berikutnya melihat entri yang sudah commit sehingga hasilnya `duplicate`. |
| A7 | `PosSyncService` di spec menerima keempat handler lewat constructor. | Handler di-*resolve* dari container per jenis (`app($class)`): hanya handler yang dipakai batch yang dibangun, dan test bisa mengganti handler (`server_error`). Kontrak tidak berubah. |
| A8 | Trade-off yang **disengaja** oleh spec: harga, diskon, dan `employee_id` dari tablet dipercaya (ditandai `price_mismatch`). Order boleh atas nama karyawan selain user login karena satu tablet dipakai bergantian. | Diterima dan didokumentasikan sebagai invariant di `docs/CONSTRAINTS.md`. Mitigasi: karyawan wajib terdaftar di toko. |

## Global Constraints

- Envelope `{status, message, data}`; pesan untuk kasir berbahasa Indonesia persis seperti tabel kode hasil spec §4.5.
- Request valid → **selalu HTTP 200** dengan `data.results[]` sesuai urutan entri (§4.4). 401/403/422 hanya untuk bentuk request.
- Maksimal **20** entri; `local_id` UUID dan `distinct`.
- Waktu dari tablet dalam ISO-8601 UTC → disimpan di zona `config('app.timezone')` (`Asia/Jakarta`).
- Toleransi selisih uang **< Rp1**.
- Hanya hasil `ok` yang dicatat di `pos_sync_entries`; `rejected` tidak dicatat.
- Jangan update `products.current_stock`; stok lewat `StockDeductionService` tanpa `StockAvailabilityService`.
- Route berbasis controller (production menjalankan `route:cache`).
- Kode baru mengikuti gaya spec (preset Pint Laravel). Jangan menjalankan Pint ke seluruh repo.
- Test dijalankan dengan: `php -d extension=pdo_sqlite vendor/bin/phpunit` (php.ini lokal belum mengaktifkan `pdo_sqlite`).

## Review Focus

Kasus yang tersirat dari spec tetapi tidak diuji oleh test di spec §12.2. Masing-masing diberi test di task pemiliknya:

1. **Modifier dari toko lain atau yang sudah dihapus** → order tetap `ok`, `order_detail_modifiers.modifier_id = null`, nama dan harga snapshot tersimpan, tidak memicu `price_mismatch`. (Task 4: `test_foreign_store_modifier_is_kept_as_snapshot_without_link`)
2. **Order ke sesi yang sudah ditutup** → `rejected/session_closed`, tidak ada baris `orders`. (Task 4: `test_order_into_closed_session_is_rejected`)
3. **Karyawan bukan anggota toko / `payload.store_id` beda** → `employee_not_in_store` / `store_mismatch`. (Task 3: `test_session_open_rejects_employee_outside_store`, `test_session_open_rejects_store_mismatch`)
4. **"Coba lagi" setelah masalah diperbaiki** → `local_id` yang tadinya `rejected` berhasil `ok` (tidak dicatat sebagai duplikat). (Task 4: `test_rejected_entry_can_succeed_after_the_cause_is_fixed`)
5. **Exception tak terduga di tengah batch** → entri sebelumnya tetap tersimpan `ok`; entri itu dan sesudahnya `retry/server_error`. (Task 4: `test_unexpected_error_marks_the_rest_of_the_batch_for_retry`)

---

### Task 0: Test bisa jalan dan suite lama hijau

**Files:**
- Modify: `config/database.php` (koneksi `sqlite`: `'pragmas' => ['legacy_alter_table' => 'ON']`)
- Modify: `database/migrations/2026_07_20_000003_…php`, `2026_07_20_000009_…php` (guard `UPDATE … JOIN` dengan `DB::getDriverName() === 'mysql'`)
- Modify: `database/migrations/2026_07_20_000004_…php` (guard hanya `SHOW INDEX`)
- Modify: `database/migrations/2026_07_31_000001_…php` (non-MySQL: `enum(...)->change()` di `orders` & `payments`, lalu return; `down()` return untuk non-MySQL)
- Modify: `app/Http/Controllers/Api/Pos/CartController.php` (`checkoutCart`: `authorizeCart` saja, karena status aktif sudah dicek di dalam `checkoutWithIdempotency`; `replaceCartItems`: `'items' => ['present', 'array']`)
- Create: `tests/Concerns/CreatesPosContext.php` (trait berisi `protected function posContext(): array` dipindah dari `PosCheckoutSafetyTest`)
- Modify: `tests/Feature/PosCheckoutSafetyTest.php` (pakai trait; assertion desimal → `assertEquals(3, (float) …)` dan `assertEquals(60000, (float) …)`)

- [x] **Step 1:** Aktifkan pragma + guard keempat migrasi (sudah dilakukan saat analisis).
- [ ] **Step 2:** Perbaiki dua bug `CartController`.
- [ ] **Step 3:** Pindahkan `posContext()` ke trait, ubah assertion desimal.
- [ ] **Step 4:** Run `php -d extension=pdo_sqlite vendor/bin/phpunit --filter PosCheckoutSafetyTest` → expected: 16 passed.

### Task 1: Skema dan model

**Files:**
- Create: 4 migrasi persis spec §5.1–5.4 (`2026_10_11_000001` … `000004`)
- Create: `app/Models/PosSyncEntry.php` (spec §6.1)
- Modify: `app/Models/CashierSession.php`, `Order.php`, `CashierCashMovement.php` (spec §6.2–6.4)

**Interfaces — Produces:** kolom `cashier_sessions.client_id|client_summary|summary_mismatch`, `orders.client_id|client_order_number|price_mismatch`, `cashier_cash_movements.client_id`, tabel `pos_sync_entries`; model `PosSyncEntry` (`result` → array).

- [ ] **Step 1:** Buat migrasi & model.
- [ ] **Step 2:** Run suite lama → tetap 16 passed (migrasi baru ikut jalan di SQLite).
- [ ] **Step 3:** `php artisan migrate --pretend` di koneksi MySQL lokal → SQL keempat migrasi tercetak tanpa error. Migrasi sungguhan ke DB lokal user **tidak** dijalankan otomatis.

### Task 2: Service pendukung

**Files:**
- Create: `app/Services/Pos/CashierSessionSummaryService.php` — `summarize(CashierSession $session): array`, isi dipindah apa adanya dari `CashierSessionController::summaryData()` (spec §7.1)
- Modify: `app/Http/Controllers/Api/Pos/CashierSessionController.php` — suntik service via constructor, hapus `summaryData()`
- Create: `app/Services/Pos/OrderNumberGenerator.php` — `generate(): string` (spec §7.2)
- Modify: `app/Services/Pos/StockDeductionService.php` — `deduct(Order $order, ?CarbonInterface $at = null): void`; `transaction_date` = `$at ?? now()`; `created_at` tetap `now()` (A5)

- [ ] **Step 1:** Implementasi ketiganya.
- [ ] **Step 2:** Run `--filter PosCheckoutSafetyTest` → 16 passed (`test_print_summary_after_paid_order_is_not_zero_and_matches_selected_session` membuktikan refactor rekap).

### Task 3: Pipeline sinkron + `session_open`

**Files:**
- Create: `app/Services/Pos/Sync/SyncRejected.php`, `SyncRetry.php`, `SyncEntryHandler.php`, `ValidatesSyncPayload.php`, `SyncContext.php` (spec §8.1–8.4)
- Create: `app/Services/Pos/Sync/PosSyncService.php` (spec §8.5, dengan A6 dan A7)
- Create: `app/Services/Pos/Sync/SessionOpenHandler.php` (spec §9.1)
- Create: `app/Http/Requests/Pos/PosSyncRequest.php`, `app/Http/Controllers/Api/Pos/PosSyncController.php` (spec §10.1–10.2)
- Modify: `routes/api.php` — `Route::post('sync', [PosSyncController::class, 'store']);` di grup `pos` + `auth:sanctum`
- Test: `tests/Feature/PosSyncTest.php` (kerangka + helper `sync()`, `sessionOpenEntry()` dari spec §12.2)

**Interfaces — Produces:**
- `PosSyncService::process(int $storeId, User $user, array $entries): array` — handler di-resolve dengan peta `['session_open' => SessionOpenHandler::class, 'order' => OrderHandler::class, 'cash_movement' => CashMovementHandler::class, 'session_close' => SessionCloseHandler::class]` dan `app($class)`.
- `SyncEntryHandler::handle(SyncContext $context, string $localId, array $payload): array`
- `SyncContext::{assertStore(int), assertEmployeeInStore(int), session(array $payload, bool $mustBeOpen): CashierSession, localTime(string $iso): Carbon}`

- [ ] **Step 1: Test (gagal dulu)** — dari spec: `test_session_open_is_rejected_while_another_session_is_open`, `test_store_without_access_is_forbidden`, `test_more_than_twenty_entries_is_invalid`; tambahan:
  - `test_session_open_creates_session_with_tablet_time` → `ok`, `server_id` = id sesi, `cashier_sessions.client_id = local_id`, `opened_at = '2026-10-11 08:00:00'`, kirim ulang → `duplicate: true` dan jumlah sesi tetap.
  - `test_session_open_rejects_employee_outside_store` → `employee_not_in_store`.
  - `test_session_open_rejects_store_mismatch` → `payload.store_id` toko lain → `store_mismatch`.
  - `test_user_without_employee_gets_422` → user tanpa `employee_id` → 422, `status: gagal`.
- [ ] **Step 2:** Run `--filter PosSyncTest` → FAIL (route belum ada).
- [ ] **Step 3:** Implementasi file-file di atas.
- [ ] **Step 4:** Run `--filter PosSyncTest` → PASS.

### Task 4: `order`

**Files:**
- Create: `app/Services/Pos/Sync/OrderHandler.php` (spec §9.2 + A3, A4, A5: `deduct($order, $orderedAt)`)
- Test: `tests/Feature/PosSyncTest.php` (helper `orderEntry()` dari spec)

- [ ] **Step 1: Test (gagal dulu)** — dari spec: `test_order_entry_creates_paid_order_with_tablet_prices`, `test_same_local_id_twice_creates_one_order`, `test_reused_local_id_with_different_payload_is_rejected`, `test_rejected_entry_does_not_block_the_next_one`, `test_inconsistent_totals_are_rejected`, `test_order_is_accepted_even_when_stock_is_short`, `test_session_open_then_order_in_the_same_batch`, `test_order_for_unknown_session_asks_for_retry`; tambahan:
  - `test_foreign_store_modifier_is_kept_as_snapshot_without_link` (Review Focus 1)
  - `test_order_into_closed_session_is_rejected` (RF 2) → `session_closed`, `orders` 0 baris
  - `test_rejected_entry_can_succeed_after_the_cause_is_fixed` (RF 4): produk milik toko lain → `product_not_found`; ubah `store_id` produk ke toko ini; kirim ulang entri yang sama → `ok`, `duplicate: false`
  - `test_unexpected_error_marks_the_rest_of_the_batch_for_retry` (RF 5): bind `OrderHandler` ke handler yang melempar `RuntimeException`; batch `[session_open (sesi lama ditutup dulu), order, order]` → `[ok, retry/server_error, retry/server_error]`, sesi baru tersimpan
  - `test_custom_item_is_stored_without_product_and_without_stock` → `order_details.product_id = null`, `item_type = custom`, 0 `stock_transactions`
  - `test_custom_item_with_modifier_is_rejected` → `invalid_payload`
  - `test_non_cash_order_records_total_as_amount_paid` → `qris`, `amount_paid`/`change` null → `payments.amount_paid = total`, `change_amount = 0`
  - `test_discount_above_subtotal_is_clamped` → subtotal 20000, discount 25000, total 0 → `orders.discount = 20000`, `total_amount = 0`
  - `test_stock_transaction_uses_the_sale_time` → `stock_transactions.transaction_date = '2026-10-11 08:10:00'`
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implementasi `OrderHandler`.
- [ ] **Step 4:** Run `--filter PosSyncTest` → PASS.

### Task 5: `cash_movement` dan `session_close`

**Files:**
- Create: `app/Services/Pos/Sync/CashMovementHandler.php` (spec §9.3), `SessionCloseHandler.php` (spec §9.4)
- Test: `tests/Feature/PosSyncTest.php` (helper `cashMovementEntry()`, `sessionCloseEntry()` dari spec)

- [ ] **Step 1: Test (gagal dulu)** — dari spec: `test_session_close_matches_server_summary`, `test_session_close_flags_a_summary_mismatch`, `test_cash_movement_into_closed_session_is_rejected`, `test_cash_movement_keeps_the_tablet_time`; tambahan:
  - `test_session_close_counts_synced_cash_movements` → order tunai 20000 + `cash_out` 20000 → klien `expected_cash 500000, cash_out 20000` → `summary_mismatch: false`, `cash_difference = 0`
  - `test_closing_an_already_closed_session_is_rejected` → `session_closed`
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** Run `--filter PosSyncTest` → PASS.

### Task 6: Pencarian order

**Files:** Modify `app/Http/Controllers/Api/Pos/OrderController.php::orderQuery()` (spec §11).

- [ ] **Step 1: Test** — `test_orders_can_be_searched_by_client_order_number` (spec) + `test_orders_can_be_searched_by_final_order_number` (pakai `order_number` dari hasil sync; order lain tidak ikut).
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implementasi. **Step 4:** Run → PASS.

### Task 7: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `app/Docs/ApiDocs.php` — `OA\Post('/api/pos/sync')` mengikuti pola `/api/pos/cashier-orders`; parameter `search` di `GET /api/pos/orders`
- Modify: `POS_OFFLINE_SYNC_API.md` — status, catatan implementasi A1–A8, perintah test
- Modify: `docs/CONSTRAINTS.md` (invariant sinkron, RISK-12 sebagian selesai), `docs/SYSTEM_DESIGN.md` (alur sinkron offline), `CLAUDE.md` (perintah test dengan `pdo_sqlite`, ringkas endpoint sinkron)

- [ ] **Step 1:** Dokumen + `php artisan l5-swagger:generate` → tanpa error.
- [ ] **Step 2:** `vendor/bin/pint --test` pada file **baru** saja → bersih.
- [ ] **Step 3:** `php -d extension=pdo_sqlite vendor/bin/phpunit` → semua hijau.
- [ ] **Step 4:** `php artisan route:list --path=pos/sync` → 1 route.

### Setelah selesai (menunggu keputusan user)

Commit di branch `feat/pos-offline-sync`, PR ke `main` (push ke `main` = deploy), lalu `migrate` di MySQL lokal dan uji curl spec §14.
