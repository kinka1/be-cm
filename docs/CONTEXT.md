# Konteks Project — `be-cm` (Calon Mantu Backend)

> Dokumen ini menjelaskan **apa** sistem ini, **untuk siapa**, dan **dalam kondisi apa** ia dibangun.
> Pasangannya: [`CONSTRAINTS.md`](CONSTRAINTS.md) (aturan yang wajib dijaga + risiko yang diketahui) dan
> [`SYSTEM_DESIGN.md`](SYSTEM_DESIGN.md) (bagaimana sistem bekerja).
> Disusun dari pembacaan kode per 2026-10-11 (commit `7cb5590`).

---

## 1. Ringkasan

`be-cm` adalah backend JSON API (Laravel 12, PHP 8.2+, MySQL) untuk **Calon Mantu / Calon Mantoe**, usaha kafe
(kopi, non-kopi, toast) dengan **beberapa outlet**. Satu backend melayani tiga hal sekaligus:

1. **POS kasir**: keranjang, sesi kasir, checkout tunai/QRIS/transfer, ringkasan tutup kasir.
2. **Pemesanan mandiri via QR meja**: pelanggan scan QR, pesan, lalu bayar QRIS lewat payment gateway.
3. **Manajemen aset/stok + back-office**: produk, resep, ledger stok, purchase order, opname, karyawan, absensi, laporan.

Tidak ada UI server-side. Semua konsumen memanggil `/api/*` dengan Sanctum bearer token (kecuali endpoint publik).

## 2. Bisnis dan domain

- **Outlet yang dikenal di seeder**: `MAIN` (Calon Mantu Utama, dibuat oleh migration), `CM-STASIUN`, `JeruCha`.
  Setiap outlet adalah satu baris `stores`; hampir semua data dimiliki satu store.
- **Menu**: harga dalam Rupiah bulat (mis. Americano 16K, Aren Latte 19K). Kategori menu: Signature, Premium,
  Non Coffee, Special Mantoe, Toast Mantoe, Other.
- **Tambahan (modifier)**: Extra Shot +5K, Upsize +4K, Oatside +4K. Berlaku per kategori, bukan per produk.
- **Item manual (custom item)**: kasir bisa mengetik nominal bebas (tab "Manual" di aplikasi POS, mirip POS komersial),
  tidak terikat produk dan tidak memotong stok.
- **Resep**: menu (mis. Aren Latte) tersusun dari bahan (`ingredient`: espresso, susu, gula aren). Stok yang dipotong
  saat penjualan adalah stok **bahan**, bukan stok menu, kalau menu itu punya resep.

## 3. Aktor dan klien

| Aktor | Klien | Cara akses | Catatan |
|---|---|---|---|
| **Admin** | Web dashboard (React + Vite + TS + TanStack Query, domain `calon-mantoe.cloud`) | Sanctum token | Melewati semua cek akses store |
| **Supervisor / SPV** | Web dashboard | Sanctum token | Bisa atur akses store karyawan & absensi orang lain |
| **Operator / Kasir** | Aplikasi POS Flutter (tablet), lihat `POS_FLUTTER_API_REFERENCE.md` | Sanctum token | Butuh **sesi kasir terbuka** untuk checkout |
| **Pelanggan** | Halaman web dari QR meja | **Tanpa login** | Hanya `pos/tables/{qr}/menu`, `pos/qr-orders`, `public/*` |
| **Payment gateway** | Xendit (aktif), Midtrans, BNI QRIS | Webhook tanpa login | Diverifikasi token/signature milik gateway |

Nama role di backend: `admin`, `supervisor`, `operator` (lihat `RoleSeeder`). Frontend memakai `admin`, `kasir`, `user`.
Pemetaan keduanya **belum diselaraskan** (lihat CONSTRAINTS §D).

## 4. Peta modul

| Modul | Isi utama | Controller / Service kunci |
|---|---|---|
| Auth & akses toko | login username/password, `me`, toko aktif, akses karyawan per toko | `AuthController`, `EmployeeStoreAccessController`, `EnsureStoreAccess` |
| Karyawan & absensi | CRUD karyawan + upload KTP/KK, clock-in/out dengan foto | `EmployeeController`, `AttendanceController` |
| Master data | store, kategori, produk (soft delete), resep, meja (QR), modifier | `StoreController`, `CategoryController`, `ProductController`, `RecipeController`, `TableController`, `Pos\ModifierController` |
| POS | keranjang bernama & keranjang tunggal, checkout idempoten, sesi kasir + mutasi kas, daftar/detail order, ubah status | `Pos\CartController`, `Pos\CashierSessionController`, `Services\Pos\*` |
| QR order | menu per meja, buat order QRIS, cek status publik | `Pos\MenuController`, `Pos\QrOrderController`, `Pos\PublicOrderStatusController` |
| Pembayaran | pembuatan QRIS + webhook tiga gateway, update status manual | `Services\Pos\*PaymentService`, `Payments\*WebhookController`, `Pos\OrderPaymentStatusController` |
| Inventori | ledger `stock_transactions`, kartu stok, alert stok rendah, laporan stok + CSV, stok bahan, supplier, PO, opname, adjustment, batch/kedaluwarsa | `StockTransactionController`, `PurchaseOrderController`, `StockOpnameController`, `StockAdjustmentController`, `StockReportController`, … |
| Laporan | omzet (summary/harian/penjualan per produk/kategori/store), ringkasan aset | `RevenueReportController`, `AssetSummaryController` |
| Import | import menu & bahan via CSV/XLSX + template | `MenuImportController`, `IngredientImportController` |

## 5. Glosarium

| Istilah | Arti di sistem |
|---|---|
| **`CalonMantu`** | Model **meja** (tabel `calon_mantu`: `table_number`, `qr_code`, `capacity`, `status`). Bukan nama aplikasi. |
| Toko aktif | `users.current_store_id`, disuntikkan otomatis sebagai `store_id` oleh middleware bila request tidak mengirimnya |
| Sesi kasir | `cashier_sessions`: modal awal → transaksi → tutup dengan hitung kas fisik |
| Mutasi kas | `cashier_cash_movements` (`cash_in` / `cash_out`) di luar penjualan, mis. beli es batu |
| Keranjang bernama | `pos_carts` dengan `name` (mis. "Meja 01"), satu user boleh punya banyak; status `active` / `checked_out` |
| Ledger stok | `stock_transactions`, satu-satunya sumber perubahan `products.current_stock` (lewat trigger MySQL) |
| Kartu stok | riwayat transaksi stok per produk + saldo berjalan |
| Opname | hitung fisik stok → selisih → transaksi penyesuaian saat di-approve |
| Snapshot | nama & harga modifier disalin ke baris cart/order agar perubahan master tidak mengubah histori |
| Idempotency key | kunci unik per percobaan checkout dari klien; retry dengan kunci yang sama tidak membuat order ganda |
| `sukses` / `gagal` | nilai `status` di envelope respons |

## 6. Teknologi dan lingkungan

| | Lokal (dev) | Test | Production |
|---|---|---|---|
| PHP | 8.2 (Windows) | 8.2 | 8.3 FPM |
| DB | MySQL `calon_mantu` | SQLite in-memory (`phpunit.xml`) | MySQL |
| Trigger stok | aktif | **tidak ada** (migration trigger di-skip di SQLite) | aktif |
| Queue | `database` | `sync` | `database` + worker (`queue:restart` saat deploy) |
| Mail | `log` | `array` | sesuai `.env` server |
| Gateway QRIS | `QRIS_GATEWAY=xendit` | – | sesuai `.env` server |
| Timezone | `Asia/Jakarta` | | `Asia/Jakarta` |

Paket inti: `laravel/framework ^12`, `laravel/sanctum ^4.3` (token tanpa kedaluwarsa, `expiration => null`),
`darkaonline/l5-swagger` (UI di `/api/documentation`). Tidak ada paket RBAC, state machine, atau Excel; parsing XLSX
dilakukan manual di controller import.

Deploy: push ke `main` → GitHub Actions → tarball via SSH → release atomik di
`/var/www/calon-mantoe.cloud/backend` → `migrate --force` → health check `https://api.calon-mantoe.cloud/api/health`
→ rollback otomatis bila gagal. **Pipeline tidak menjalankan test.**

## 7. Peta dokumen yang sudah ada

| Dokumen | Status | Fungsi |
|---|---|---|
| `CLAUDE.md` | terkini | panduan ringkas untuk AI agent |
| `docs/CONTEXT.md`, `docs/CONSTRAINTS.md`, `docs/SYSTEM_DESIGN.md` | terkini | dokumen ini |
| `POS_CHECKOUT_SAFETY_API.md`, `POS_CART_*_API.md`, `POS_MODIFIERS_PHASE_1_API.md`, `EMPLOYEE_STORE_ACCESS_API.md`, `POS_ORDERS_PAGINATED_API.md` | terkini | spesifikasi per fitur untuk tim FE/mobile |
| `POS_FLUTTER_API_REFERENCE.md`, `XENDIT_FE_INTEGRATION_GUIDE.md`, `BNI_QRIS_INTEGRATION_GUIDE.md` | terkini | panduan integrasi klien |
| `FEATURES*.md`, `FEATURES_BELUM_DIIMPLEMENTASIKAN_FE.md` | catatan sisi frontend | apa yang sudah/belum ada di FE |
| `PENDING_FEATURES.md`, `PENDING_ENDPOINTS.md`, `PENDING_ASSET_MANAGEMENT_FEATURES.md`, `EMAIL_RECEIPT_INTEGRATION_PLAN.md` | **historis** (Juli–Agustus) | sebagian besar item sudah diimplementasikan (resep, absensi, meja, opname, alert, email struk) |
| `prompt.md` | historis | prompt awal ERD (asal-usul skema) |
| `.opencode/skills/calon-mantu-laravel/SKILL.md` | **sebagian usang** | masih menyebut Midtrans sebagai target; gateway aktif kini Xendit |

## 8. Kondisi saat ini (2026-10-11)

**Sudah matang**
- Alur kasir end-to-end: sesi kasir → keranjang bernama → checkout idempoten → ringkasan dan print summary.
- Modifier dengan snapshot, custom item, multi-store dengan toko aktif.
- QR order + Xendit + polling status publik + email struk.
- Ledger stok berbasis transaksi dengan ekspansi resep.

**Masih rapuh** (rincian di `CONSTRAINTS.md` §D)
- Otorisasi: hampir tidak ada cek role; registrasi publik bisa memilih role sendiri; celah bypass scoping store.
- Endpoint publik QR menerima `discount` dari pelanggan.
- Transisi status (order, PO, opname, adjustment) belum dijaga, sehingga ada risiko mutasi stok ganda.
- Test hanya satu file, dan di mesin lokal semuanya ter-*skip* (tidak ada `pdo_sqlite`). Deploy tidak menjalankan test.

**Arah produk** (dari dokumen FE & commit): aktifkan auth guard & role di FE, selaraskan role FE/BE, lengkapi
pengalaman POS di Flutter (manual/favorit), perluas laporan.
