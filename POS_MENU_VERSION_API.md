# POS Menu Version API

## Ringkasan

Tablet kasir (Flutter, offline-first) menyimpan menu di perangkat. Menu yang ditambah atau diubah dari web admin baru muncul di tablet saat aplikasi dibuka, saat kasir menekan **Cek & Sinkronkan**, atau saat daftar produk ditarik ke bawah. Kalau tablet dibiarkan menyala seharian, menu baru tidak muncul.

Endpoint ini memberi tablet cara murah untuk tahu bahwa menu berubah:

- Backend mengembalikan **tanda versi** menu per toko.
- Tablet menanyakannya tiap 15 detik. Kalau versinya berbeda dari yang terakhir ia simpan, tablet mengunduh menu seperti biasa (`GET /api/pos/menu` semua halaman + `GET /api/categories`).
- Menu dari web admin muncul di tablet dalam ±15 detik, tanpa mengunduh seluruh menu setiap kali.

Lingkup perubahan backend:

- Satu route dan satu method controller.
- Tidak ada migrasi, tabel baru, atau paket baru.
- Tidak mengubah respons endpoint yang sudah ada.

## 1. Endpoint

```http
GET /api/pos/menu/version?store_id={store_id}
Authorization: Bearer {token}
Accept: application/json
```

Auth: `auth:sanctum`. Akses toko diperiksa `EnsureStoreAccess`, sama seperti `GET /api/pos/menu`. Tanpa `store_id`, middleware mengisi `current_store_id` milik user.

Query parameter:

| Parameter | Type | Required | Keterangan |
|---|---|---:|---|
| `store_id` | integer | Ya (diisi middleware bila kosong) | Toko yang menunya dicek |

### Response `200`

```json
{
  "status": "sukses",
  "message": "ok",
  "data": {
    "store_id": 1,
    "version": "5f1c0d6c3c2b1f0e7a9d8b4c2e6f1a3b5d7c9e0f",
    "changed_at": "2026-12-27T02:15:00.000000Z"
  }
}
```

| Field | Type | Keterangan |
|---|---|---|
| `store_id` | integer | Toko yang dicek |
| `version` | string | Tanda versi menu. Isinya tidak bermakna: klien hanya membandingkan **sama atau beda** dengan versi sebelumnya. |
| `changed_at` | string \| null | Waktu perubahan menu terakhir (ISO-8601 UTC), untuk ditampilkan atau debug. `null` bila toko belum punya data menu. |

### Error

Semua error memakai envelope standar `{status: "gagal", message, data: null}`.

| Status | Kapan |
|---|---|
| `401` | Token tidak ada atau tidak valid |
| `403` | User tidak punya akses ke `store_id` (dari `EnsureStoreAccess`) |
| `422` | `store_id` bukan angka atau tidak ada di tabel `stores` |

## 2. Apa yang mengubah versi

Menu kasir (`MenuController::menuQuery` + `menuItem`) dibentuk dari empat tabel: `products` (hanya `product_type = menu`), `categories`, `pos_modifiers`, dan `pos_category_modifiers`. Versi berubah setiap kali salah satunya berubah untuk toko itu.

| Perubahan | Versi berubah? |
|---|---|
| Produk menu ditambah, diubah (nama, harga, kategori, deskripsi, aktif/nonaktif) | Ya |
| Produk menu dihapus (soft delete), dipulihkan, atau dihapus permanen | Ya |
| Kategori ditambah, diubah, atau dihapus | Ya |
| Modifier ditambah, diubah, atau dihapus | Ya |
| Modifier dipasang ke kategori, dilepas, atau diaktifkan/nonaktifkan per kategori | Ya |
| Stok berubah karena penjualan, sync offline, atau penyesuaian stok | **Tidak** (lihat catatan) |
| Produk bahan (`product_type = ingredient`) atau resep diubah | Tidak (tidak tampil di menu kasir) |
| Perubahan di toko lain | Tidak |

Catatan modifier baru: modifier baru tampil di kasir setelah dua langkah, dan keduanya mengubah versi:

1. Dibuat (`POST /api/pos/modifiers`, baris baru di `pos_modifiers`).
2. Dipasang ke kategori (`POST /api/pos/categories/{category}/modifiers`, baris di `pos_category_modifiers`).

Menu hanya menampilkan modifier yang terpasang ke kategori produk dan keduanya aktif. Jadi setelah langkah 1, tablet sudah mengunduh ulang, tetapi tampilannya baru berubah setelah langkah 2.

Catatan stok: `products.current_stock` diubah oleh trigger MySQL pada `stock_transactions` tanpa menyentuh `updated_at`, jadi stok memang tidak ikut ke versi. Ini disengaja. Kalau ikut, setiap penjualan membuat semua tablet mengunduh ulang menu, padahal tablet tidak memakai `current_stock` dari menu.

## 3. Cara menghitung versi

Untuk setiap tabel di atas, ambil `COUNT(*)` dan `MAX(updated_at)` dari baris toko itu, lalu `version = sha1(json_encode(...))` dari kedelapan angka itu.

- **Ubah, soft delete dan restore:** menaikkan `updated_at`. Eloquent mengisinya otomatis, dan `SoftDeletes` juga mengisi `updated_at` saat delete dan restore.
- **Hapus permanen:** kategori dan modifier tidak memakai soft delete, dan baris `pos_category_modifiers` ikut terhapus lewat cascade FK. Hapus permanen tidak meninggalkan `updated_at`, tetapi mengubah `COUNT(*)`.
- **Produk dihitung `withTrashed()`:** produk yang di-soft-delete tetap terhitung, dan perubahan `updated_at`-nya tetap tertangkap.

Kenapa bukan tabel counter yang dinaikkan lewat model event? Event Eloquent tidak jalan untuk mass update (`Model::query()->update()`) dan untuk baris yang terhapus lewat cascade database. Agregat di atas menangkap keduanya tanpa tabel baru.

Biaya per request: empat query agregat yang difilter `store_id`. Kolom `store_id` di keempat tabel sudah berindeks lewat foreign key, dan data menu per toko berukuran ratusan baris, jadi tidak perlu index atau cache baru.

## 4. Implementasi

### 4.1 Route

Di `routes/api.php`, grup `Route::prefix('pos')` → `auth:sanctum`, tepat di bawah `Route::get('menu', ...)`:

```php
Route::get('menu', [MenuController::class, 'index']);
Route::get('menu/version', [MenuController::class, 'version']);
```

Route ini hanya memakai controller (tanpa closure), jadi aman untuk `route:cache` di produksi.

### 4.2 Controller

Di `app/Http/Controllers/Api/Pos/MenuController.php`:

```php
use App\Models\Category;
use App\Models\PosCategoryModifier;
use App\Models\PosModifier;
use Illuminate\Support\Carbon;

public function version(Request $request): JsonResponse
{
    $data = $request->validate([
        'store_id' => ['required', 'integer', 'exists:stores,id'],
    ], [
        'store_id.required' => 'Store wajib diisi.',
        'store_id.integer' => 'Store tidak valid.',
        'store_id.exists' => 'Store tidak ditemukan.',
    ]);
    $storeId = (int) $data['store_id'];

    $stamps = [
        'products' => $this->stamp(
            Product::withTrashed()->where('store_id', $storeId)->where('product_type', 'menu')
        ),
        'categories' => $this->stamp(Category::query()->where('store_id', $storeId)),
        'modifiers' => $this->stamp(PosModifier::query()->where('store_id', $storeId)),
        'category_modifiers' => $this->stamp(PosCategoryModifier::query()->where('store_id', $storeId)),
    ];

    $changedAt = collect($stamps)->pluck('changed_at')->filter()->max();

    return response()->json([
        'status' => 'sukses',
        'message' => 'ok',
        'data' => [
            'store_id' => $storeId,
            'version' => sha1(json_encode($stamps)),
            'changed_at' => $changedAt ? Carbon::parse($changedAt)->toJSON() : null,
        ],
    ]);
}

/**
 * How many rows the query holds and when the newest of them changed.
 *
 * @return array{count: int, changed_at: ?string}
 */
private function stamp(Builder $query): array
{
    $row = $query->toBase()
        ->selectRaw('COUNT(*) AS row_count, MAX(updated_at) AS changed_at')
        ->first();

    return ['count' => (int) $row->row_count, 'changed_at' => $row->changed_at];
}
```

Catatan:

- `Builder` di sini adalah `Illuminate\Database\Eloquent\Builder` yang sudah di-import controller ini.
- `MAX(updated_at)` dikembalikan sebagai string waktu lokal (`APP_TIMEZONE=Asia/Jakarta`). `Carbon::parse` membacanya di zona aplikasi, lalu `toJSON()` mengubahnya ke UTC (`…Z`), sama dengan format tanggal model lain.
- Membandingkan string `Y-m-d H:i:s` dengan `max()` sudah benar karena urutannya leksikografis.

### 4.3 Dokumentasi Swagger

Tambah stub di `app/Docs/ApiDocs.php`, di dekat `listPosMenu`, lalu jalankan `php artisan l5-swagger:generate`:

```php
#[OA\Get(
    path: '/api/pos/menu/version',
    summary: 'Menu version for a store, to tell whether the POS menu changed',
    tags: ['POS'],
    parameters: [
        new OA\Parameter(name: 'store_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'OK'),
        new OA\Response(response: 403, description: 'Store not accessible'),
    ]
)]
public function posMenuVersion(): void
{
}
```

### 4.4 Test

File baru `tests/Feature/PosMenuVersionTest.php`:

- Pakai `CreatesPosContext` dan `RefreshDatabase`.
- Lewati test bila `pdo_sqlite` tidak ada, seperti `PosOfflinePrepTest`.
- `posContext()` sudah membuat `store`, `user`, `category` dan satu `product` menu.

**Penting:** `updated_at` berpresisi detik, dan test berjalan dalam detik yang sama. Panggil `$this->travel(1)->seconds()` sebelum setiap perubahan. Tanpa itu, test "versi berubah" bisa gagal palsu.

Contoh:

```php
private function menuVersion(array $context, ?int $storeId = null): string
{
    return $this->getJson('/api/pos/menu/version?store_id='.($storeId ?? $context['store']->id))
        ->assertOk()
        ->json('data.version');
}

public function test_version_changes_when_a_menu_product_price_changes(): void
{
    $context = $this->posContext();
    Sanctum::actingAs($context['user']);
    $before = $this->menuVersion($context);

    $this->travel(1)->seconds();
    $context['product']->update(['selling_price' => 25000]);

    $this->assertNotSame($before, $this->menuVersion($context));
}
```

Daftar test yang perlu ada:

| Test | Langkah | Harapan |
|---|---|---|
| `test_version_is_returned_for_the_store` | GET | 200; `data.store_id` = toko; `data.version` string 40 karakter; `data.changed_at` tidak null |
| `test_version_stays_the_same_when_nothing_changed` | GET dua kali | versi sama |
| `test_version_changes_when_a_menu_product_is_added` | buat produk menu baru | versi beda |
| `test_version_changes_when_a_menu_product_price_changes` | ubah `selling_price` | versi beda |
| `test_version_changes_when_a_menu_product_is_deactivated` | `is_active = false` | versi beda |
| `test_version_changes_when_a_menu_product_is_deleted_and_restored` | `delete()`, lalu `restore()` | beda setelah delete, beda lagi setelah restore |
| `test_version_changes_when_a_menu_product_is_force_deleted` | `forceDelete()` | versi beda |
| `test_version_changes_when_a_category_is_renamed` | ubah `category_name` | versi beda |
| `test_version_changes_when_a_modifier_is_created` | `POST /api/pos/modifiers` | versi beda |
| `test_version_changes_when_a_modifier_is_assigned_to_a_category` | `POST /api/pos/categories/{category}/modifiers` | versi beda |
| `test_version_changes_when_a_modifier_price_changes` | `PATCH /api/pos/modifiers/{modifier}` `price_delta` | versi beda |
| `test_version_changes_when_a_modifier_is_deleted` | `DELETE /api/pos/modifiers/{modifier}` (baris kategori-modifier ikut terhapus) | versi beda |
| `test_version_ignores_stock_movements` | `DB::table('products')->where('id', …)->update(['current_stock' => 90])` (meniru trigger, tanpa `updated_at`) | versi sama |
| `test_version_ignores_ingredient_products` | buat produk `product_type = ingredient` | versi sama |
| `test_version_ignores_other_stores` | ubah produk menu di toko lain | versi toko ini sama |
| `test_store_the_user_cannot_access_is_refused` | GET dengan `store_id` toko lain yang tidak diakses user | 403 |
| `test_guest_is_refused` | GET tanpa token | 401 |

Jalankan:

```bash
php -d extension=pdo_sqlite vendor/bin/phpunit --filter PosMenuVersionTest
vendor/bin/pint
composer test
```

## 5. Cara tablet memakainya

Bagian ini untuk konteks backend. Implementasinya ada di project Flutter `calon_mantoe`.

- Selama kasir login dan aplikasi terbuka, tablet memanggil endpoint ini tiap 15 detik. Tablet juga memanggilnya saat aplikasi kembali dari latar belakang.
- Kalau `version` berbeda dari yang terakhir disimpan, tablet mengunduh `GET /api/pos/menu` (semua halaman, `per_page=100`) dan `GET /api/categories`, mengganti cache menu, lalu menyimpan `version` baru. Keranjang yang sedang dibuat tidak tersentuh.
- **Offline atau error:** tablet diam dan memakai menu yang ada.
- **`404` (backend belum punya endpoint ini):** tablet kembali ke cara lama, yaitu menyegarkan menu berkala. Karena itu backend dan aplikasi boleh dirilis dalam urutan mana pun.
- **Beban per tablet:** 4 request/menit, masing-masing 4 query agregat, ditambah satu update `last_used_at` token Sanctum per request.

## 6. Batasan yang diketahui

- **Presisi detik:** `updated_at` berpresisi detik (`TIMESTAMP(0)`). Kalau dua perubahan di toko yang sama terjadi dalam detik yang sama, dan tablet bertanya tepat di antara keduanya, perubahan kedua baru terlihat pada perubahan menu berikutnya. Tablet tetap mengunduh menu penuh saat aplikasi dibuka dan saat Cek & Sinkronkan, jadi kasus langka ini tertutup.
- **Penulisan mentah:** penulisan ke keempat tabel menu harus mengisi `updated_at`. Eloquent sudah melakukannya otomatis. Kalau suatu saat ada `DB::table(...)->update()` mentah atau seeder yang tidak mengisi `updated_at`, perubahannya tidak terdeteksi. Saat dokumen ini ditulis, tidak ada penulisan seperti itu di `app/` maupun `database/seeders/`.
- **Bukan push:** tablet tetap yang bertanya, jadi jedanya sampai ±15 detik. Push seketika (Laravel Reverb/Pusher atau Firebase) butuh infrastruktur broadcasting baru dan paket baru di aplikasi. Itu tidak termasuk lingkup ini.

## 7. Checklist

- [x] Route `GET /api/pos/menu/version` di grup `pos` + `auth:sanctum`
- [x] `MenuController::version` dan `stamp`
- [x] Pesan validasi berbahasa Indonesia
- [x] Stub `posMenuVersion` di `app/Docs/ApiDocs.php` + `php artisan l5-swagger:generate`
- [x] `tests/Feature/PosMenuVersionTest.php` (tabel di 4.4) hijau
- [x] `vendor/bin/pint`
- [x] Tambahkan endpoint ini ke `POS_FLUTTER_API_REFERENCE.md`
