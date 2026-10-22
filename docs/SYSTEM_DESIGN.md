# System Design — `be-cm`

> Bagaimana sistem bekerja **saat ini** (§1–8) dan ke mana sebaiknya diarahkan (§9).
> Konteks: [`CONTEXT.md`](CONTEXT.md) · Aturan & risiko: [`CONSTRAINTS.md`](CONSTRAINTS.md)
> Diagram memakai Mermaid (dirender otomatis di GitHub / VS Code dengan ekstensi Mermaid).

---

## 1. Arsitektur tingkat tinggi

```mermaid
flowchart LR
    subgraph Klien
        FL["Aplikasi POS Flutter<br/>(operator/kasir)"]
        WEB["Web dashboard React<br/>(admin/supervisor)"]
        QR["Halaman QR meja<br/>(pelanggan, tanpa login)"]
    end

    subgraph VPS["VPS · api.calon-mantoe.cloud"]
        FPM["Nginx + PHP-FPM 8.3"]
        APP["Laravel 12 API<br/>(monolit)"]
        DB[("MySQL<br/>tabel · trigger · view")]
        FS[("storage/app/public<br/>(shared antar-release)")]
        QW["Queue worker<br/>(disiapkan, belum ada job)"]
    end

    GW["Payment gateway<br/>Xendit (aktif) / Midtrans / BNI"]
    MAIL["Mailer"]

    FL -->|"HTTPS /api/* + Bearer"| FPM
    WEB -->|"HTTPS /api/* + Bearer"| FPM
    QR -->|"HTTPS /api/pos/*, /api/public/*"| FPM
    FPM --> APP
    APP --> DB
    APP --> FS
    APP -->|"buat QRIS"| GW
    GW -->|"webhook"| FPM
    APP -->|"email struk (sinkron, afterCommit)"| MAIL
    QW -.-> DB
```

Karakter arsitektur:
- **Monolit modular** Laravel: satu deployable, satu database. Batas modul berupa namespace (`Api\Pos`, `Api\Payments`, `Services\Pos`), bukan service terpisah.
- **Stateless API**: autentikasi Sanctum personal access token (bukan cookie/SPA session).
- **Sebagian logika di database**: trigger MySQL menjaga `current_stock` dan invariant `orders`; view `stock_report` untuk laporan.
- **Integrasi eksternal sinkron**: gateway dipanggil langsung saat request; webhook diproses langsung (tanpa queue).

## 2. Lapisan di dalam aplikasi

```mermaid
flowchart TD
    R["routes/api.php<br/>dikelompokkan per postur auth"] --> MW
    MW["Middleware<br/>auth:sanctum → route model binding → EnsureStoreAccess"] --> V
    V["Validasi<br/>FormRequest (Requests/Pos, Requests/Auth) atau $request->validate()"] --> C
    C["Controller<br/>Api/*, Api/Pos/*, Api/Payments/*"] --> S
    S["Service (app/Services/Pos)<br/>OrderTotal · StockAvailability · StockDeduction<br/>CreateCashierOrder · CreateQrOrder · ReceiptEmail · *PaymentService"] --> M
    C -->|"modul non-POS: langsung"| M
    M["Eloquent model (app/Models)"] --> DB[("MySQL")]
    DB --> T["Trigger: stok & invariant order"]
    C --> E["Envelope JSON {status, message, data}"]
    X["Exception renderer (bootstrap/app.php)<br/>ValidationException / HttpException → envelope gagal"] -.-> E
```

| Lapisan | Tanggung jawab | Catatan kondisi saat ini |
|---|---|---|
| Routes | Kelompok: publik, pelanggan QR, webhook, `auth:sanctum` | Semua controller-based kecuali `health` |
| Middleware | Auth token, binding, scoping store | Tidak ada middleware role / throttle |
| Validasi | Aturan input, keunikan per store | Banyak inline; FormRequest baru untuk POS & Auth |
| Controller | Orkestrasi, envelope | Modul inventori menaruh logika bisnis di controller |
| Service | Harga, stok, pembuatan order, gateway | Hanya domain POS yang punya service |
| Model | Relasi, `$fillable`, cast | Tanpa global scope store, tanpa policy |
| DB | Constraint, trigger, view | Logika stok berada di trigger (MySQL saja) |

## 3. Siklus request dan concern lintas modul

### 3.1 Kelompok endpoint

| Postur | Prefix | Contoh | Pengguna |
|---|---|---|---|
| Terbuka | `api/health`, `api/auth/*` | `POST auth/login` | semua |
| Publik read-only | `api/public/*` | `GET public/pos/menu`, `GET public/pos/orders/{orderNumber}/payment-status` | pelanggan/web |
| Pelanggan QR | `api/pos/tables/{qr_code}/menu`, `api/pos/qr-orders` | buat order QR | pelanggan |
| Webhook | `api/payments/{midtrans\|bni-qris\|xendit}/webhook` | callback | gateway |
| Terautentikasi | semua lainnya (`auth:sanctum`) | POS, master data, inventori, laporan | staf |

### 3.2 Scoping store (`EnsureStoreAccess`)

Dipasang di grup middleware `api`, sehingga berjalan di **semua** request API (termasuk publik/webhook, yang tanpa user langsung diloloskan).

```mermaid
flowchart TD
    A["Request"] --> B{"User ter-auth<br/>& punya employee?"}
    B -- tidak --> OK["Lanjut"]
    B -- ya --> C{"role admin?"}
    C -- ya --> OK
    C -- tidak --> D["allowed = employee_store"]
    D --> E{"allowed kosong?"}
    E -- ya --> F403a["403 user belum memiliki akses toko"]
    E -- tidak --> G{"store_id di input?"}
    G -- ya --> H["storeId = input"]
    G -- tidak --> I{"param {store} / model terikat<br/>punya store_id?"}
    I -- ya --> J["storeId = model.store_id"]
    I -- tidak --> K["storeId = current_store_id<br/>(disuntik ke request)"]
    H --> L{"storeId ∈ allowed?"}
    J --> L
    K --> L
    L -- ya --> OK
    L -- tidak --> F403b["403 tidak memiliki akses ke toko ini"]
```

> Cabang `G → H` melewatkan pengecekan model terikat. Inilah celah **RISK-04**.

### 3.3 Error

- Validasi/aturan bisnis → `ValidationException` → 422 `{status:"gagal", message, data:null}`.
- `abort(code, msg)` → envelope dengan kode tersebut (403/404/409/422).
- Selain itu (FK, trigger `SIGNAL`, bug) → 500 format bawaan Laravel (**tanpa** envelope).

## 4. Model data

Semua tabel di bawah, kecuali `roles`, `users`, `stores`, `recipes`, dan tabel anak (`*_items`, `*_modifiers`, `payments`), memiliki `store_id`.

### 4.1 Akses dan master data

```mermaid
erDiagram
    roles ||--o{ employees : "role_id"
    employees ||--o| users : "akun login"
    stores ||--o{ users : "current_store_id"
    employees ||--o{ employee_store : ""
    stores ||--o{ employee_store : ""
    stores ||--o{ calon_mantu : "meja"
    stores ||--o{ categories : ""
    categories ||--o{ products : ""
    stores ||--o{ products : ""
    products ||--o{ recipes : "menu (product_id)"
    products ||--o{ recipes : "bahan (ingredient_id)"
    stores ||--o{ pos_modifiers : ""
    categories ||--o{ pos_category_modifiers : ""
    pos_modifiers ||--o{ pos_category_modifiers : ""
    employees ||--o{ attendances : ""

    products {
        bigint id PK
        bigint store_id FK
        string sku UK "unik global"
        string product_type "menu / ingredient"
        decimal current_stock "dijaga trigger"
        decimal minimum_stock
        decimal selling_price
        bool is_active
        timestamp deleted_at "soft delete"
    }
    calon_mantu {
        bigint id PK
        bigint store_id FK
        string table_number
        string qr_code UK
        enum status "available / occupied / reserved"
    }
    pos_modifiers {
        bigint id PK
        bigint store_id FK
        string name "unik per store"
        decimal price_delta
        bool is_active
    }
```

### 4.2 Transaksi POS

```mermaid
erDiagram
    users ||--o{ pos_carts : "pemilik"
    pos_carts ||--o{ pos_cart_items : ""
    products |o--o{ pos_cart_items : "null jika custom"
    pos_cart_items ||--o{ pos_cart_item_modifiers : "snapshot"
    users ||--o{ checkout_requests : ""
    pos_carts |o--o{ checkout_requests : ""
    orders |o--o{ checkout_requests : "hasil"
    stores ||--o{ cashier_sessions : ""
    employees ||--o{ cashier_sessions : ""
    cashier_sessions ||--o{ cashier_cash_movements : ""
    cashier_sessions |o--o{ orders : ""
    calon_mantu |o--o{ orders : "meja"
    employees |o--o{ orders : "kasir"
    orders ||--o{ order_details : ""
    products |o--o{ order_details : "null jika custom/terhapus"
    order_details ||--o{ order_detail_modifiers : "snapshot"
    orders ||--o| payments : "1 order : 1 payment"

    orders {
        bigint id PK
        string order_number UK
        enum order_type "dine_in_qr / dine_in_cashier / takeaway"
        enum payment_method "qris / cash / transfer"
        enum payment_status "pending / paid / cancelled"
        enum order_status "pending / preparing / ready / completed / cancelled"
        decimal subtotal
        decimal discount
        decimal payment_fee
        decimal total_amount
        string table_label
        string customer_email
    }
    payments {
        bigint order_id UK
        enum payment_status "pending / success / failed"
        string payment_gateway
        string gateway_order_id
        string gateway_transaction_id
        json gateway_response "berisi qr_string"
        decimal amount_paid
        decimal change_amount
    }
    checkout_requests {
        string idempotency_key "unik per store+user"
        enum status "processing / success / failed"
        string request_hash
    }
```

Perhatikan dua kosakata status pembayaran: `orders.payment_status` (`paid`/`cancelled`) dan `payments.payment_status` (`success`/`failed`).

### 4.3 Inventori

```mermaid
erDiagram
    products ||--o{ stock_transactions : "ledger"
    employees |o--o{ stock_transactions : "pelaku"
    suppliers |o--o{ purchase_orders : ""
    purchase_orders ||--o{ purchase_order_items : ""
    products ||--o{ purchase_order_items : ""
    stock_opnames ||--o{ stock_opname_items : ""
    products ||--o{ stock_opname_items : ""
    products ||--o{ stock_adjustments : ""
    stock_adjustments |o--o| stock_transactions : "stock_transaction_id (tanpa FK)"
    products ||--o{ product_batches : "info kedaluwarsa"

    stock_transactions {
        bigint id PK
        bigint store_id FK
        bigint product_id FK
        enum transaction_type "in / out / adjustment"
        decimal quantity
        enum reference_type "purchase / sale / adjustment"
        bigint reference_id "order/PO/opname/adjustment id"
        datetime transaction_date
    }
```

View `stock_report` = per produk: total `in`, total `out`, `current_stock`, tanggal transaksi terakhir (scoping store lewat join ke `products`).

## 5. Alur domain

### 5.1 Sesi kasir

- `POST pos/cashier-sessions/open` (modal awal) → `open`.
- Selama `open`: checkout kasir otomatis menempel ke sesi ini; mutasi kas `cash_in`/`cash_out`.
- `POST …/close` (kas fisik) → `closed`, menyimpan:
  - `expected_cash = opening_cash + Σ total order paid cash + Σ cash_in − Σ cash_out`
  - `cash_difference = closing_cash − expected_cash`
- `print-summary` memisahkan penjualan `cash` / `qris` / `transfer` (hanya order `paid`).

### 5.2 Checkout cart (kasir) — idempoten

```mermaid
sequenceDiagram
    autonumber
    participant K as POS Flutter
    participant C as CartController
    participant S as CreateCashierOrderService
    participant DB as MySQL

    K->>C: POST /api/pos/carts/{cart}/checkout {payment_method, amount_paid, discount, idempotency_key}
    Note over C,DB: TX-1 (singkat)
    C->>DB: lock pos_carts, lock/insert checkout_requests (status=processing, request_hash)
    alt key ada & hash berbeda
        C-->>K: 422 idempotency_key dipakai payload lain
    else key sudah success
        C-->>K: 200 order yang sama
    else key masih processing
        C-->>K: 409 checkout sedang diproses
    end
    Note over C,DB: TX-2
    C->>DB: lock checkout_request + cart, cart harus active & tidak kosong
    C->>S: create(items dari cart, employee = user login)
    S->>DB: OrderTotalService: harga produk saat ini + snapshot modifier
    S->>DB: StockAvailabilityService: ekspansi resep, bandingkan current_stock
    S->>DB: lock cashier_sessions open (store, employee) FOR UPDATE
    S->>DB: insert orders(paid, preparing), order_details, order_detail_modifiers, payments(success)
    S->>DB: StockDeductionService → stock_transactions(out, sale)
    DB-->>DB: trigger: products.current_stock −= qty
    C->>DB: hapus item cart, cart → checked_out, checkout_request → success(order_id)
    C-->>K: 201 order
    Note over C: Exception apa pun → checkout_request = failed (boleh retry dengan key sama)
```

Varian:
- `pos/cart/*` = cart tunggal per (user, store), checkout tidak menandai cart `checked_out`.
- `POST pos/cashier-orders` = order langsung tanpa cart, **tanpa idempotency** dan `employee_id` dari body (RISK-06).

### 5.3 Order QR + pembayaran gateway

```mermaid
sequenceDiagram
    autonumber
    participant P as Pelanggan (web QR)
    participant API as Laravel API
    participant GW as Xendit
    participant DB as MySQL

    P->>API: GET /api/pos/tables/{qr_code}/menu
    API-->>P: meja + menu aktif store meja (+ modifier per kategori)
    P->>API: POST /api/pos/qr-orders {qr_code, items, customer_email?}
    API->>DB: hitung total (store meja) + cek stok (tanpa lock)
    Note over API,DB: DB::transaction
    API->>DB: insert orders(pending, pending, qris), order_details
    API->>GW: POST /qr_codes (DYNAMIC, amount, expires 30 menit)
    GW-->>API: id, qr_string
    API->>DB: insert payments(pending, gateway_response)
    API-->>P: 201 order + payment.gateway_response.qr_string
    loop polling
        P->>API: GET /api/public/pos/orders/{order_number}/payment-status
        API-->>P: status + qr_string (selama pending)
    end
    GW->>API: POST /api/payments/xendit/webhook (x-callback-token)
    Note over API,DB: DB::transaction, lock payments
    alt status sukses & payment belum success
        API->>DB: payment success, order paid + preparing
        API->>DB: StockDeductionService → stock_transactions(out)
        API-->>API: ReceiptEmailService (afterCommit)
    else gagal/kedaluwarsa
        API->>DB: payment failed, order cancelled + cancelled
    end
    API-->>GW: 200 sukses
```

Jalur manual: `PATCH pos/orders/{order}/payment-status {paid|cancelled|pending}` (staf) melakukan efek yang sama, termasuk potong stok saat pertama kali `paid`.

### 5.4 Harga

`OrderTotalService::calculate(items, discount, paymentFee=0, storeId)`:
1. Ambil produk `menu` **dari store yang dimaksud**; jumlahnya harus cocok (anti produk lintas store).
2. Baris menu: `qty × selling_price` + modifier `price_delta × modifier_qty × qty`.
3. Baris custom: `qty × unit_price`; wajib nama & harga; tanpa modifier.
4. `discount = min(discount, subtotal)`, `total = subtotal − discount + payment_fee`. `tax` selalu 0.

### 5.5 Ledger stok

```mermaid
flowchart LR
    SALE["Order paid<br/>StockDeductionService"] -->|"out / sale"| ST
    PO["PO receive"] -->|"in / purchase"| ST
    OPN["Opname approve<br/>(selisih)"] -->|"in/out · adjustment"| ST
    ADJ["Adjustment approve"] -->|"in/out · adjustment"| ST
    IMP["Import menu/bahan<br/>(stok awal)"] -->|"in / adjustment"| ST
    MAN["POST /stock-transactions"] -->|"bebas"| ST
    ST[("stock_transactions")] -->|"trigger AFTER INSERT<br/>in:+ · out:−"| P[("products.current_stock")]
    ST --> CARD["Kartu stok<br/>(saldo berjalan)"]
    ST --> REP["View stock_report"]
    P --> ALERT["Stock alert<br/>current &lt; minimum"]
```

Ekspansi resep (dipakai cek & potong): menu dengan resep → tiap bahan `quantity_needed × qty`; tanpa resep → produk itu sendiri; custom → dilewati.

### 5.6 Sinkron offline tablet kasir

Tablet mencatat transaksi lokal lebih dulu, lalu mengirimnya bertahap ke `POST /api/pos/sync` (maks. 20 entri). Kontrak lengkap: `POS_OFFLINE_SYNC_API.md`.

```mermaid
sequenceDiagram
    autonumber
    participant T as Tablet (antrian lokal)
    participant C as PosSyncController
    participant S as PosSyncService
    participant H as Handler per jenis
    participant DB as MySQL

    T->>C: POST /api/pos/sync {store_id, entries[local_id, type, payload]}
    Note over C: EnsureStoreAccess (store_id) + PosSyncRequest (bentuk) + user wajib employee
    loop setiap entri, berurutan
        S->>DB: BEGIN, lock pos_sync_entries(local_id)
        alt sudah tercatat & hash sama
            S-->>T: hasil lama + duplicate true
        else tercatat & hash beda
            S-->>T: rejected / local_id_reused
        else baru
            S->>H: handle(context, local_id, payload)
            H->>DB: tulis data (session / order+detail+payment+stok / mutasi kas / tutup sesi)
            S->>DB: insert pos_sync_entries(result) lalu COMMIT
        end
        Note over S: SyncRejected → rollback, rejected (tidak dicatat) · SyncRetry → rollback, retry · error lain → retry/server_error untuk entri ini dan sisanya
    end
    C-->>T: 200 {results[]}
```

| Jenis | Handler | Tabel | Catatan |
|---|---|---|---|
| `session_open` | `SessionOpenHandler` | `cashier_sessions` (`client_id = local_id`) | tolak bila sesi lain masih `open` |
| `order` | `OrderHandler` | `orders`, `order_details`, `order_detail_modifiers`, `payments`, `stock_transactions` | harga dari tablet, `price_mismatch`, stok boleh minus |
| `cash_movement` | `CashMovementHandler` | `cashier_cash_movements` | `created_at` = jam di tablet |
| `session_close` | `SessionCloseHandler` | `cashier_sessions` | rekap ulang server, `summary_mismatch` |

Rujukan sesi: `session_server_id` (sesi yang dibuka online) didahulukan; selain itu `session_local_id` dicocokkan ke `cashier_sessions.client_id`. Sesi yang belum sampai → `retry/session_unknown`.

## 6. State machine

### 6.1 Order (`order_status` + `payment_status`)

```mermaid
stateDiagram-v2
    [*] --> Pending: QR order dibuat (payment pending)
    [*] --> Preparing: checkout kasir (langsung paid)
    Pending --> Preparing: webhook sukses / payment-status paid
    Pending --> Cancelled: webhook gagal atau expired / payment-status cancelled
    Preparing --> Ready
    Ready --> Completed: diserahkan ke pelanggan
    Preparing --> Cancelled
    Ready --> Cancelled
    Completed --> [*]
    Cancelled --> [*]
```

Diagram di atas adalah **perilaku yang dimaksud**. Yang benar-benar ditegakkan kode saat ini: hanya `completed` yang final, dan `paid` tidak bisa mundur lewat endpoint payment-status. Transisi lain bebas (RISK-10).

### 6.2 Entitas lain

| Entitas | Status | Transisi yang dimaksud | Ditegakkan kode? |
|---|---|---|---|
| `pos_carts` | `active` → `checked_out` (`cancelled` ada di filter, tidak dipakai) | checkout | Ya |
| `checkout_requests` | `processing` → `success` / `failed` → (retry) `processing` | per idempotency key | Ya |
| `cashier_sessions` | `open` → `closed` | satu `open` per (store, employee) | Sebagian (tanpa lock) |
| `purchase_orders` | `draft` → `ordered` → `received`; `draft/ordered` → `cancelled` | receive sekali | Sebagian: hanya cek `received` (RISK-08) |
| `stock_opnames` | `draft` → `submitted` → `approved` (`cancelled` tak dipakai) | approve sekali | Tidak (RISK-07) |
| `stock_adjustments` | `pending` → `approved` / `rejected` | sekali | Sebagian: approve cek `pending`, reject tidak (RISK-09) |
| `calon_mantu` (meja) | `available` / `occupied` / `reserved` | manual | Bebas; tidak terkait order |

## 7. Integrasi pembayaran

Pemilihan gateway: `config('services.qris_gateway')` (`QRIS_GATEWAY`), default config `midtrans`, `.env` saat ini `xendit`.
Dipilih dengan `if` di `CreateQrOrderService::createQrisTransaction()`. Belum ada interface bersama.

| | Xendit (aktif) | Midtrans | BNI QRIS |
|---|---|---|---|
| Buat QR | `POST {XENDIT_BASE_URL}/qr_codes` (DYNAMIC, IDR, kedaluwarsa `XENDIT_QRIS_EXPIRES_MINUTES`) | `POST /v2/charge` `payment_type=qris` | token OAuth + path create yang bisa dikonfigurasi |
| Gagal buat | 422 `xendit` | diam-diam (payment pending tanpa QR) | diam-diam |
| Webhook | `/api/payments/xendit/webhook` | `/api/payments/midtrans/webhook` | `/api/payments/bni-qris/webhook` |
| Verifikasi | header `x-callback-token` = `XENDIT_WEBHOOK_TOKEN` (**lolos bila kosong**) | `sha512(order_id+status_code+gross_amount+server_key)` | `BNI_QRIS_SIGNATURE_MODE`: `none` (default, lolos semua) / `hmac_sha256` / `rsa_sha256` |
| Status sukses | `succeeded, success, completed, paid, qr_payment.succeeded` | `settlement`, `capture`+`accept` | `paid, success, settlement, settled, completed` |
| Email struk | Ya | Tidak | Tidak |

Pencarian order dari webhook: `order_number` = `gateway_order_id` = `external_id`/`reference_id`, atau `gateway_transaction_id`.

## 8. Deployment dan operasi

```mermaid
flowchart LR
    A["push main"] --> B["GH Actions: PHP 8.3<br/>composer install --no-dev"]
    B --> C["tar (tanpa .env, storage, tests)"]
    C --> D["scp ke VPS"]
    D --> E["extract ke releases/&lt;run&gt;-&lt;sha&gt;"]
    E --> F["symlink shared .env & storage<br/>public/storage → shared"]
    F --> G["optimize:clear → migrate --force<br/>→ config/route/view:cache"]
    G --> H["switch symlink current (atomik)<br/>reload php8.3-fpm, queue:restart"]
    H --> I{"health check<br/>/api/health"}
    I -- gagal --> R["rollback symlink ke release lama"]
    I -- ok --> J["hapus release lama (sisa 5)"]
```

Implikasi operasional:
- Migration berjalan **sebelum** switch, dan tidak ikut di-rollback. Migration yang merusak skema tetap tinggal walau kode di-rollback, jadi migration harus kompatibel mundur dengan release sebelumnya.
- `config:cache` aktif: `env()` hanya boleh dipanggil di `config/*.php`.
- Tidak ada scheduler (`routes/console.php` kosong) dan tidak ada job; worker hanya di-restart.
- Health check hanya memastikan aplikasi boot; tidak mengecek DB atau gateway.

## 9. Arah desain (rekomendasi)

Urutan berdasarkan risiko vs usaha. ID merujuk `CONSTRAINTS.md` §D.

### Fase 0: Tutup celah keamanan (kecil, segera)
1. **Registrasi**: hapus `auth/register` publik, atau abaikan `role_id`/`store_id` (RISK-01).
2. **QR order**: buang `discount` dari `CreateQrOrderRequest` (RISK-02).
3. **Webhook fail-closed**: tolak bila secret/mode kosong di luar `local`; cocokkan nominal dengan `total_amount` (RISK-03).
4. **Scoping model**: di `EnsureStoreAccess`, cek **semua** parameter route yang punya `store_id` *selain* input; bila input ≠ model → 403 (RISK-04).
5. **Pelaku dari token**: `employee_id`/`approved_by`/`closed_by` diambil dari `$request->user()` (RISK-06, 07, 09, 17).

### Fase 1: Otorisasi berbasis role
- Nama role kanonik huruf kecil: `admin`, `supervisor`, `operator`. Petakan FE `kasir` → `operator`. Satu helper `User::hasRole(...$roles)` (RISK-18).
- Middleware alias `role:admin,supervisor` untuk grup route; Policy per model untuk aturan store + kepemilikan.
- Usulan matriks awal (perlu disetujui pemilik bisnis):

| Kemampuan | operator | supervisor | admin |
|---|:-:|:-:|:-:|
| Cart, checkout, sesi kasir sendiri, ubah status preparing/ready/completed | ✓ | ✓ | ✓ |
| Tandai `paid` manual, batalkan order paid (void) | – | ✓ | ✓ |
| Menu, kategori, modifier, meja, resep | – | ✓ | ✓ |
| Input opname, ajukan adjustment, buat PO | ✓ | ✓ | ✓ |
| Approve opname/adjustment, receive PO, transaksi stok manual | – | ✓ | ✓ |
| Laporan omzet & aset | – | ✓ | ✓ |
| Karyawan & akses store | – | store sendiri | ✓ |
| Store, role, force delete | – | – | ✓ |

### Fase 2: Integritas transaksi
- **State machine eksplisit** (mis. `app/Domain/OrderStatus` dengan peta transisi) untuk order, PO, opname, adjustment; semua perubahan status lewat satu titik, di dalam transaksi + `lockForUpdate` (RISK-07–10).
- **Void/refund order paid**: transaksi stok balik (`in`, `reference_type=sale`, `reference_id=order`) + status payment `refunded` (ENUM baru) (RISK-10).
- **Stok atomik**: di dalam transaksi order, kunci baris produk yang dibutuhkan (`whereIn(id)->orderBy('id')->lockForUpdate()`), lalu cek dan potong. Untuk QR: putuskan kebijakan saat stok habis di antara order dan bayar (izinkan negatif + alert, atau reservasi saat order dibuat) (RISK-11).
- **Satu aksi "tandai lunas"** (`MarkOrderPaid`) dipakai ketiga webhook + endpoint manual: lock, idempoten, cek nominal, update order, potong stok, email (RISK-03, 21).
- **Gateway di luar transaksi**: commit order + payment `pending` → panggil gateway → update payment; kegagalan → 422 jelas (RISK-16).
- **Nomor order**: sequence per store per hari (`CM-20261011-0001`) atau ULID; endpoint status publik memakai token acak (RISK-15).

### Fase 3: Kualitas dan operasi
- Guard migration MySQL-only, aktifkan `pdo_sqlite`, tambah job `test` di workflow sebelum `deploy` (`needs: test`). Pertimbangkan service MySQL di CI untuk menguji trigger (RISK-12).
- Abstraksi `QrisGateway` (create, verify, parse webhook → DTO) + resolver dari config; buang `if` berantai.
- `throttle` untuk login dan endpoint publik; command terjadwal: kedaluwarsakan order QR `pending` basi dan `checkout_requests` macet (RISK-23).
- API Resource untuk bentuk respons yang stabil; renderer 500 ber-envelope.
- Isi `audit_trails` untuk aksi sensitif (approve, payment manual, perubahan harga, akses store) (RISK-26).
- Dokumen identitas karyawan ke disk privat (RISK-20); upsert import dengan kunci `(store_id, sku)` (RISK-14).
