# Perilaku Tablet terhadap Backend (§18) — Rencana Implementasi

> **Untuk agent pelaksana:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development (disarankan) atau superpowers:executing-plans. Langkah memakai checkbox (`- [ ]`).

**Goal:** Backend memenuhi kebutuhan tablet di spec §18: `GET /pos/carts` tidak lagi 500 karena produk terhapus lunak, dan setiap pesan yang ditampilkan tablet ke kasir berbahasa Indonesia.

**Architecture:** Tiga perubahan kecil di kode yang sudah ada, tanpa tabel atau endpoint baru: (1) `CartController::cartResponse()` memuat produk terhapus lunak; (2) renderer `ValidationException` di `bootstrap/app.php` hanya mengirim pesan pertama, dan `PosSyncRequest` diberi pesan untuk semua aturannya; (3) `ValidatesSyncPayload` memberi pesan Indonesia untuk semua aturan validasi handler sinkron. Sisanya test yang mengunci perilaku yang sudah benar.

**Tech Stack:** Laravel 12.60, PHP 8.2, Sanctum, PHPUnit 11, SQLite in-memory untuk test.

**Spec:** `POS_OFFLINE_SYNC_API.md` §18 (ditambah 23 Oktober 2026), dengan §4.4 sebagai kontrak pesan per entri. Kontrak §4 **tidak berubah**.

## Hasil analisis §18

| § | Kebutuhan dari tablet | Kondisi backend sekarang | Tindakan |
|---|---|---|---|
| 18.1 | 5xx, 408, 429, atau tanpa jawaban → batch diulang | Error tak terduga per entri sudah jadi `retry`/`server_error` dengan HTTP 200 (`test_unexpected_error_marks_the_rest_of_the_batch_for_retry`). Tidak ada middleware `throttle`, jadi aplikasi tidak pernah membalas 429 | Tidak ada |
| 18.1 | 401 → kasir login ulang | Sanctum membalas 401; pesannya tidak ditampilkan tablet | Tidak ada |
| 18.1 | `message` 4xx ditampilkan apa adanya, harus kalimat Indonesia | **Bocor bahasa Inggris** di dua tempat: (a) `ValidationException::getMessage()` menambah akhiran `(and 1 more error)`; (b) aturan `PosSyncRequest` tanpa pesan kustom (`entries.*.type.required`, `entries.*.payload.array`, `entries.array`, `entries.min`, `store_id.integer`) memakai pesan bawaan Laravel karena `APP_LOCALE=en` dan folder `lang/` tidak ada | Task 2 |
| 4.4 + 18.1 | Pesan per entri ditampilkan ke kasir (§4.4: "Pesan (ditampilkan ke kasir)") | `invalid_payload` = `Data tidak valid: ` + pesan Laravel berbahasa Inggris, misalnya `The ordered at field is required.` (minor #9 dari review sebelumnya) | Task 3 |
| 18.1 | `retry` 8 kali → "perlu perhatian", tetap dikirim | Sudah cocok. Minor #8 (`session_server_id` asing → `retry` selamanya) kini dibatasi oleh tablet | Tidak ada |
| 18.2 | `store_id` dicek terhadap toko yang **boleh diakses**, bukan `current_store_id` | Sudah benar: `EnsureStoreAccess` memakai `accessibleStores()`, `SyncContext::assertEmployeeInStore()` memeriksa `employees.store_id` **atau** pivot `employee_store`. Belum ada test untuk toko yang boleh diakses tetapi bukan toko aktif | Task 2 (test pengunci) |
| 18.3 | `GET /pos/carts` tidak boleh 500 | **Bug** di `CartController.php:566-584`: `items.product` tanpa `withTrashed()` → `$item->product` null → 500. FK `pos_cart_items.product_id` memakai `cascadeOnDelete`, jadi null hanya terjadi karena soft delete | Task 1 |
| 18.3 | `GET /pos/cashier-sessions/current` = sesi milik akun login | Sudah benar (`CashierSessionController::current()` memfilter `employee_id` user dan `store_id`). Belum ada test | Task 1 (test pengunci) |
| 18.3 | Menu diunduh semua halaman, diulang di belakang layar | `MenuController::index()` sudah paginate | Tidak ada |
| 18.4 | Diskon dikirim dalam rupiah bulat | Validasi `numeric` sudah menerima bilangan bulat, dan cek total §4.3 tidak berubah. Menambah aturan `integer` berarti mengubah kontrak §4 | Tidak ada |

**Di luar cakupan §18 dan tetap terbuka:** keputusan produk soal entri `rejected` setelah sesi ditutup (§17), migrasi di MySQL, dan uji curl §14.

## Keputusan (Ruling) yang perlu Anda tinjau

| # | Keputusan | Alasan | Biaya bila salah |
|---|---|---|---|
| R1 | Pesan 4xx yang sudah ada **tidak diubah**, yaitu `user belum terhubung ke employee` (dipakai di 3 controller) serta `tidak memiliki akses ke toko ini` dan `user belum memiliki akses toko` dari `EnsureStoreAccess` | Sudah berbahasa Indonesia, dipakai banyak endpoint, dan §18.1 mengutipnya sebagai contoh | Kalau kasir tidak paham kata "user/employee": ganti 3–5 string dan 1 assertion test |
| R2 | Perbaikan `(and N more errors)` dilakukan **global** di `bootstrap/app.php`, bukan hanya di `/pos/sync` | §18.3 juga menampilkan pesan dari `GET /pos/menu`, `/pos/cashier-sessions/current`, dan `/pos/carts`. Akhiran bahasa Inggris itu salah di semua endpoint | Klien yang membaca akhiran itu (tidak ada yang diketahui) kehilangan hitungan error. Mundur cukup 1 baris |
| R3 | Pesan `invalid_payload` tetap menyebut nama field teknis (`ordered at`, `items.0.quantity`), tidak diterjemahkan | `invalid_payload` selalu berarti bug aplikasi tablet. Nama field dan indeks item yang persis memudahkan tim tablet, dan kasir tetap hanya bisa melapor | Kalau kasir perlu label ramah: tambah satu peta `attributes` (±35 field) |
| R4 | Item keranjang dengan produk terhapus **ditampilkan** (`withTrashed()`), tidak dilewati | Konsisten dengan sinkron §4.5 (produk terhapus lunak tetap dianggap ada). Kalau dilewati, item tetap ada di DB dan checkout online gagal tanpa kasir bisa melihat penyebabnya | Objek `product` di item kini punya `deleted_at` terisi; tablet harus memperlakukannya sebagai produk tidak dijual lagi |

## Global Constraints

- Envelope `{status, message, data}`; pesan berbahasa Indonesia.
- Kontrak §4 tidak berubah: kode hasil, status HTTP 200 untuk request valid, dan format `Data tidak valid: <pesan pertama>` tetap sama.
- Tidak ada migrasi baru, dan `.env` production tidak diubah (`APP_LOCALE` tetap `en`).
- Test dijalankan dengan `php -d extension=pdo_sqlite vendor/bin/phpunit`.
- Commit di branch `feat/pos-offline-sync`. Jangan push dan jangan merge ke `main` (push ke `main` = deploy).
- Pint hanya untuk file yang diubah.

## Review Focus

1. Produk terhapus lunak di keranjang: daftar keranjang membalas 200, dan checkout online keranjang itu membalas 422 `Produk tidak ditemukan pada toko yang dipilih`, bukan 500. Test di Task 1.
2. Tablet menjual offline produk yang dihapus admin setelah menu di-cache, lalu sinkron: hasilnya `ok` (§4.5). Test di Task 1.
3. Setiap aturan validasi yang dipakai keempat handler sinkron (15 aturan) punya pesan Indonesia, tanpa jatuh ke pesan bawaan Laravel. Test tabel di Task 3.
4. 422 dengan lebih dari satu error di endpoint mana pun hanya membawa pesan pertama, tanpa akhiran bahasa Inggris. Test di Task 2, ditambah full suite karena perubahannya global.
5. Toko yang boleh diakses tetapi bukan `current_store_id` diterima, dan toko tanpa akses → 403 dengan pesan Indonesia tanpa data tertulis. Test di Task 2.

---

### Task 1: Persiapan tablet — keranjang dengan produk terhapus (§18.3)

**Files:**
- Modify: `app/Http/Controllers/Api/Pos/CartController.php:566`
- Create: `tests/Feature/PosOfflinePrepTest.php` (pakai `CreatesPosContext`, `RefreshDatabase`, dan guard `pdo_sqlite` di `setUp()` seperti `PosSyncTest`)
- Modify: `tests/Feature/PosSyncTest.php` (1 test)
- Modify: `POS_OFFLINE_SYNC_API.md` §18.3

**Interfaces:**
- Consumes: `posContext()` → `store, role, employee, user, category, product (Americano, 10000), session (open)`.
- Produces: helper `private function cartWith(array $context, int $quantity): PosCart` di `PosOfflinePrepTest`. Helper ini membuat `PosCart` aktif milik user dan satu `PosCartItem` `item_type = menu`.

- [ ] **Step 1: Tulis test yang gagal** di `PosOfflinePrepTest`:

```php
public function test_cart_list_keeps_items_whose_product_was_soft_deleted(): void
{
    $context = $this->posContext();
    Sanctum::actingAs($context['user']);
    $cart = $this->cartWith($context, quantity: 2);
    $context['product']->delete();

    $this->getJson('/api/pos/carts?store_id='.$context['store']->id)
        ->assertOk()
        ->assertJsonPath('data.0.id', $cart->id)
        ->assertJsonPath('data.0.items.0.product_name', 'Americano')
        ->assertJsonPath('data.0.items.0.unit_price', 10000)
        ->assertJsonPath('data.0.items.0.subtotal', 20000);
}
```

- [ ] **Step 2: Jalankan**, lalu cocokkan hasilnya.
  - Run: `php -d extension=pdo_sqlite vendor/bin/phpunit --filter test_cart_list_keeps_items_whose_product_was_soft_deleted`
  - Expected: FAIL, status 500 bukan 200 (`Attempt to read property "selling_price" on null`).

- [ ] **Step 3: Perbaiki** `cartResponse()`: `$cart->load(['items.product' => fn ($query) => $query->withTrashed(), 'items.modifiers'])`. `index`, `showCart`, `show`, dan respons setelah checkout semuanya lewat method ini, jadi satu perubahan menutup semuanya.

- [ ] **Step 4: Tambah test pengunci.** Ketiganya diharapkan langsung PASS karena mengunci perilaku yang sudah benar. Kalau ada yang gagal, itu temuan: perbaiki di task ini.
  - `test_checkout_of_a_cart_with_a_deleted_product_is_refused_with_a_message` (di `PosOfflinePrepTest`):
    - `cartWith(quantity: 1)`, hapus produk, lalu `POST /api/pos/carts/{id}/checkout` dengan `order_type = dine_in_cashier`, `payment_method = cash`, `amount_paid = 20000`, `idempotency_key = deleted-product`;
    - `assertStatus(422)`, `message = 'Produk tidak ditemukan pada toko yang dipilih'`, dan `assertDatabaseCount('orders', 0)`.
  - `test_current_session_is_the_logged_in_employees_own` (di `PosOfflinePrepTest`):
    - buat karyawan kedua di toko yang sama dengan sesi `open` yang `opened_at`-nya lebih baru;
    - `GET /api/pos/cashier-sessions/current?store_id=…` → `data.id === $context['session']->id`.
  - `test_offline_order_for_a_soft_deleted_product_is_accepted` (di `PosSyncTest`):
    - hapus produk, lalu `sync($context, [$this->orderEntry($context)])`;
    - `data.results.0.status === 'ok'`, dan `order_details` punya `product_id` produk itu.

- [ ] **Step 5: Jalankan full suite.**
  - Run: `php -d extension=pdo_sqlite vendor/bin/phpunit`
  - Expected: OK (59 tests).

- [ ] **Step 6: Dokumentasi.** Di §18.3, ganti paragraf "Bug backend yang perlu diperbaiki" dengan status "Sudah diperbaiki": relasi dimuat dengan `withTrashed()`, dan objek `product` item memuat `deleted_at` bila produk sudah dihapus.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Api/Pos/CartController.php tests/Feature/PosOfflinePrepTest.php tests/Feature/PosSyncTest.php POS_OFFLINE_SYNC_API.md
git commit -m "fix: keep soft-deleted products in cart responses"
```

### Task 2: Respons 4xx `/pos/sync` berbahasa Indonesia, dan aturan toko (§18.1–18.2)

**Files:**
- Modify: `bootstrap/app.php:31` (renderer `ValidationException`)
- Modify: `app/Http/Requests/Pos/PosSyncRequest.php` (`messages()`)
- Modify: `tests/Feature/PosSyncTest.php`
- Modify: `CLAUDE.md` (bagian "Request shape")

**Interfaces:**
- Produces: helper `private function secondStoreFor(array $context): array` di `PosSyncTest`. Helper ini membuat toko B, baris `employee_store` (karyawan ↔ B, cara insert seperti `posContext()`), kategori dan produk di B, serta sesi `open` karyawan itu di B. Hasilnya `[...$context, 'store' => B, 'category' => …, 'product' => …, 'session' => …]`. `current_store_id` user tetap toko A.

- [ ] **Step 1: Tulis test yang gagal**:
  - `test_validation_error_shows_only_the_first_message`: dua entri dengan `local_id` `bukan-uuid-1` dan `bukan-uuid-2` (`type = order`, `payload = ['x' => 1]`) → `assertStatus(422)` dan `message === 'local_id harus berupa UUID.'`.
  - `test_every_request_rule_has_an_indonesian_message`: satu request per kasus, dikirim langsung dengan `postJson('/api/pos/sync', ['store_id' => …, 'entries' => …])` karena helper `sync()` hanya menerima array. Setiap kasus `assertStatus(422)` dan `message` persis:

| Isi `entries` | `message` |
|---|---|
| `'bukan-daftar'` | `entries harus berupa daftar.` |
| `[['local_id' => uuid, 'payload' => ['x' => 1]]]` (tanpa `type`) | `Jenis entri wajib diisi.` |
| `[['local_id' => uuid, 'type' => 'order', 'payload' => 'x']]` | `payload harus berupa objek.` |

- [ ] **Step 2: Jalankan**, lalu cocokkan hasilnya.
  - Run: `php -d extension=pdo_sqlite vendor/bin/phpunit --filter "test_validation_error_shows_only_the_first_message|test_every_request_rule_has_an_indonesian_message"`
  - Expected: FAIL. Test pertama mendapat `local_id harus berupa UUID. (and 1 more error)`; test kedua mendapat pesan bawaan Laravel berbahasa Inggris.

- [ ] **Step 3: Implementasi**:
  - `bootstrap/app.php`: `'message' => $exception->validator->errors()->first() ?: $exception->getMessage()`.
  - `PosSyncRequest::messages()`: tambah
    - `store_id.integer` → `Toko tidak valid.`;
    - `entries.array` → `entries harus berupa daftar.`;
    - `entries.min` → `Minimal 1 entri per permintaan.`;
    - `entries.*.type.required` → `Jenis entri wajib diisi.`;
    - `entries.*.payload.array` → `payload harus berupa objek.`

    Pesan yang sudah ada tidak diubah (R1). `store_id.integer` tidak bisa dicapai lewat HTTP oleh non-admin karena `EnsureStoreAccess` mengubah `'abc'` menjadi 0 lalu membalas 403, jadi tidak di-test.

- [ ] **Step 4: Tambah test pengunci §18.2** (diharapkan langsung PASS):
  - `test_sync_accepts_an_accessible_store_that_is_not_the_current_store`:
    - `$other = $this->secondStoreFor($context)`, lalu `sync($other, [$this->orderEntry($other)])`;
    - hasilnya `ok`, `orders` punya baris dengan `store_id` B dan `cashier_session_id` sesi B, dan `current_store_id` user tetap toko A.
  - Perluas `test_store_without_access_is_forbidden` dengan `assertJsonPath('message', 'tidak memiliki akses ke toko ini')` dan `assertDatabaseCount('orders', 0)`.

- [ ] **Step 5: Jalankan full suite.**
  - Run: `php -d extension=pdo_sqlite vendor/bin/phpunit`
  - Expected: OK (62 tests). Perubahan di `bootstrap/app.php` berlaku global, jadi test endpoint lain harus tetap hijau.

- [ ] **Step 6: Dokumentasi.** Di `CLAUDE.md` bagian "Request shape", tambahkan bahwa respons 422 hanya membawa pesan error pertama, dan setiap aturan pada request yang dipakai tablet butuh pesan Indonesia karena `APP_LOCALE=en` dan tidak ada `lang/`.

- [ ] **Step 7: Commit**

```bash
git add bootstrap/app.php app/Http/Requests/Pos/PosSyncRequest.php tests/Feature/PosSyncTest.php CLAUDE.md
git commit -m "fix: show only the first Indonesian validation message in 422 responses"
```

### Task 3: Pesan `invalid_payload` berbahasa Indonesia (§4.4, §18.1)

**Files:**
- Modify: `app/Services/Pos/Sync/ValidatesSyncPayload.php`
- Modify: `tests/Feature/PosSyncTest.php`
- Modify: `POS_OFFLINE_SYNC_API.md` §17 (tambah baris di tabel penyimpangan dan perbarui jumlah test)

**Interfaces:**
- Produces: `private const MESSAGES` di trait, diteruskan sebagai argumen ketiga `Validator::make($payload, $rules, self::MESSAGES)`. Format `Data tidak valid: <pesan pertama>` tidak berubah.
- Test: `private const MISSING = '__missing__'` di `PosSyncTest` sebagai penanda "hapus field ini".

- [ ] **Step 1: Tulis test tabel yang gagal** `test_invalid_payload_messages_are_in_indonesian`:
  - satu request berisi 16 entri order;
  - setiap entri adalah `orderEntry($context)` dengan satu perubahan: nilai baru lewat `data_set`, atau `Arr::forget` bila nilainya `self::MISSING`;
  - semua hasil harus `rejected` dengan `code = invalid_payload`, dan `message` sesuai urutan baris:

| Path payload | Nilai | `message` |
|---|---|---|
| `ordered_at` | MISSING | `Data tidak valid: ordered at wajib diisi.` |
| `amount_paid` | MISSING (pembayaran tunai) | `Data tidak valid: amount paid wajib diisi.` |
| `items.0.modifiers` | MISSING | `Data tidak valid: items.0.modifiers wajib dikirim.` |
| `session_local_id` | `'abc'` | `Data tidak valid: session local id harus berupa UUID.` |
| `employee_id` | `'abc'` | `Data tidak valid: employee id harus berupa bilangan bulat.` |
| `subtotal` | `'abc'` | `Data tidak valid: subtotal harus berupa angka.` |
| `client_order_number` | `123` | `Data tidak valid: client order number harus berupa teks.` |
| `items` | `'abc'` | `Data tidak valid: items harus berupa daftar.` |
| `ordered_at` | `'besok'` | `Data tidak valid: ordered at harus berupa tanggal.` |
| `ordered_at` | `'1970-01-01T00:00:00Z'` | `Data tidak valid: ordered at harus pada atau setelah 2000-01-01.` |
| `ordered_at` | `'2040-01-01T00:00:00Z'` | `Data tidak valid: ordered at harus sebelum 2038-01-19.` |
| `payment_method` | `'gopay'` | `Data tidak valid: payment method tidak dikenal.` |
| `items.0.quantity` | `0` | `Data tidak valid: items.0.quantity harus lebih dari 0.` |
| `discount` | `-1` | `Data tidak valid: discount minimal 0.` |
| `items.0.quantity` | `20000` | `Data tidak valid: items.0.quantity maksimal 10000.` |
| `client_order_number` | `str_repeat('A', 41)` | `Data tidak valid: client order number maksimal 40 karakter.` |

  Ke-16 baris ini mencakup ke-15 aturan yang dipakai keempat handler (`required, required_if, present, uuid, integer, numeric, string, array, date, after_or_equal, before, in, gt, min, max`). `max` muncul dua kali karena pesannya berbeda untuk angka dan teks.

- [ ] **Step 2: Jalankan**, lalu cocokkan hasilnya.
  - Run: `php -d extension=pdo_sqlite vendor/bin/phpunit --filter test_invalid_payload_messages_are_in_indonesian`
  - Expected: FAIL, pesan masih bahasa Inggris (`Data tidak valid: The ordered at field is required.`).

- [ ] **Step 3: Implementasi `MESSAGES`.**
  - Template diturunkan dari tabel di atas: `:attribute wajib diisi.`, `:attribute harus sebelum :date.`, `:attribute harus lebih dari :value.`, dan seterusnya.
  - `required_if` memakai template yang sama dengan `required`.
  - `min` dan `max` adalah aturan ukuran: beri array berkunci tipe atribut (`numeric`, `string`, `array`, `file`). Laravel mendukung ini (`FormatsMessages::getInlineMessage()`, dan kunci yang tidak ada jatuh ke pesan bawaan). Contoh: `max.string` → `:attribute maksimal :max karakter.`, `min.array` → `:attribute minimal :min item.`
  - Nama field tidak diterjemahkan (R3).

- [ ] **Step 4: Jalankan full suite.**
  - Run: `php -d extension=pdo_sqlite vendor/bin/phpunit`
  - Expected: OK (63 tests). Test lama yang memeriksa `code` dari `invalid_payload` tetap hijau.

- [ ] **Step 5: Dokumentasi.** Di §17 tabel penyimpangan, tambahkan baris "§4.4 pesan `invalid_payload`: berbahasa Indonesia untuk semua aturan, nama field teknis tetap". Ganti "55 tes lulus (35 di PosSyncTest)" dengan jumlah terbaru.

- [ ] **Step 6: Commit**

```bash
git add app/Services/Pos/Sync/ValidatesSyncPayload.php tests/Feature/PosSyncTest.php POS_OFFLINE_SYNC_API.md
git commit -m "fix: Indonesian invalid_payload messages for sync entries"
```

## Setelah semua task

- Review menyeluruh untuk rentang `1022269..HEAD` (commit rencana ini saja), dengan Review Focus di atas.
- Salin §17 dan §18 terbaru ke salinan dokumen di repo `calon_mantoe`, dan beri tahu tim tablet soal `product.deleted_at` (R4).
