# WMS Laravel v3.0 — Panduan Install

## Isi Package

```
wms-laravel/
├── sql/                          ← Jalankan ke Supabase (urutan 00-05)
│   ├── 00_init.sql               ← Buat schema + helper functions
│   ├── 01_master.sql             ← Tabel master.*
│   ├── 02_inbound.sql            ← Tabel inbound.*
│   ├── 03_outbound.sql           ← Tabel outbound.*
│   ├── 04_inventory.sql          ← Tabel inventory.*
│   └── 05_cluster.sql            ← Tabel cluster.* + RPC functions
│
├── app/
│   ├── Services/
│   │   ├── SupabaseService.php         ← HTTP client multi-schema
│   │   ├── InventoryStockService.php   ← Logic stok
│   │   └── ClusterPickingService.php   ← Logic cluster picking
│   ├── Http/
│   │   ├── Middleware/
│   │   │   └── SupabaseAuth.php        ← Validasi JWT
│   │   └── Controllers/Api/
│   │       ├── AuthController.php
│   │       ├── Master/          ← Warehouse, UOM, Item, Location, dll
│   │       ├── Inbound/         ← PO, GR, Putaway
│   │       ├── Outbound/        ← SO, Picking, Check, Pack, Dispatch
│   │       ├── Inventory/       ← Stock, Replenish, Movement, Opname, Return
│   │       └── Cluster/         ← Cluster Picking
│   ├── Providers/
│   │   └── AppServiceProvider.php      ← Bind semua service
│   └── Exceptions/
│       └── Handler.php                 ← Error → JSON
│
├── routes/
│   └── api.php                   ← 60+ endpoint
├── config/
│   ├── app.php
│   ├── supabase.php
│   ├── cache.php
│   ├── session.php
│   └── cors.php
├── bootstrap/
│   └── app.php
├── public/
│   ├── index.php
│   └── .htaccess
└── composer.json
```

---

## Step 1 — Supabase: Jalankan SQL

Buka **SQL Editor → New Query**, jalankan **satu per satu** sesuai urutan:

```
00_init.sql      → schema + extensions + helper functions
01_master.sql    → master.warehouse, item, location, uom, dll
02_inbound.sql   → inbound.po_header, gr_header, putaway_header, dll
03_outbound.sql  → outbound.so_header, picking_task, dll
04_inventory.sql → inventory.stock, stock_log, replenish, dll
05_cluster.sql   → cluster.header, picking_task, dll + 3 RPC
```

**WAJIB:** Expose schema ke PostgREST:
```
Supabase → Settings → API → Extra search path
Tambahkan: master, inbound, outbound, cluster, inventory
```

---

## Step 2 — Setup Laravel

```bash
# 1. Install dependencies
composer install

# 2. Copy .env
cp .env.example .env

# 3. Edit .env — isi SUPABASE_URL dan SUPABASE_ANON_KEY
nano .env

# 4. Generate app key
php artisan key:generate

# 5. Set permission storage
chmod -R 775 storage bootstrap/cache

# 6. Cache config
php artisan config:cache
php artisan route:cache
```

---

## Step 3 — Deploy ke InfinityFree

1. Upload **seluruh folder** via FileZilla / cPanel
2. Set document root ke folder **`public/`**
3. Pastikan file `.htaccess` di `public/` ter-upload
4. Pastikan `storage/` dan `bootstrap/cache/` writable (chmod 775)

---

## Step 4 — Buat User

Di **Supabase → Authentication → Users → Add User**:
```
Email: admin@wms.com
Password: (kuat)
```

Lalu jalankan di SQL Editor:
```sql
INSERT INTO master.users (auth_id, warehouse_id, username, nama_lengkap, email, password_hash, role)
VALUES (
  'UUID-dari-auth',       -- copy dari Auth → Users
  'UUID-warehouse',       -- UUID warehouse yang sudah dibuat
  'admin', 'Admin WMS', 'admin@wms.com', '-', 'ADMIN'
);
```

---

## Step 5 — Test API

### Health check
```
GET /api/health
```

### Login
```
POST /api/auth/login
Body: { "email": "admin@wms.com", "password": "xxx" }
→ { "access_token": "eyJ..." }
```

### Gunakan token di semua request:
```
Header: Authorization: Bearer eyJ...
```

---

## Semua Endpoint (60+)

| Method | Endpoint | Keterangan |
|--------|----------|-----------|
| GET | /api/health | Status |
| POST | /api/auth/login | Login |
| POST | /api/auth/logout | Logout |
| GET | /api/auth/me | Profil user |
| GET | /api/master/warehouses | List gudang |
| POST | /api/master/warehouses | Tambah gudang |
| GET/PUT | /api/master/warehouses/{id} | Detail/update |
| GET | /api/master/uom | List UOM |
| POST | /api/master/uom | Tambah UOM |
| GET | /api/master/uom/konversi/{item_id} | Konversi UOM item |
| POST | /api/master/uom/konversi | Set konversi |
| GET | /api/master/kategori | List kategori |
| GET | /api/master/brands | List brand |
| GET | /api/master/suppliers | List supplier |
| GET | /api/master/customers | List customer |
| GET | /api/master/shipping | List ekspedisi |
| GET | /api/master/items | List item (search, filter) |
| POST | /api/master/items | Tambah item |
| GET/PUT | /api/master/items/{id} | Detail/update item |
| GET | /api/master/items/{id}/stock | Stok item |
| GET | /api/master/locations | List lokasi (filter warehouse, tipe, zone) |
| POST | /api/master/locations | Tambah lokasi |
| GET | /api/master/locations/zones | List zone |
| GET | /api/master/locations/{id}/stock | Isi stok lokasi |
| GET | /api/inbound/po | List PO |
| POST | /api/inbound/po | Buat PO |
| GET | /api/inbound/po/{id} | Detail PO |
| PATCH | /api/inbound/po/{id}/status | Update status PO |
| GET | /api/inbound/gr | List GR |
| POST | /api/inbound/gr | Buat GR |
| GET | /api/inbound/gr/{id} | Detail GR |
| POST | /api/inbound/gr/{id}/done | Selesai GR → auto buat putaway |
| GET | /api/inbound/putaway | List putaway |
| GET | /api/inbound/putaway/{id} | Detail putaway |
| POST | /api/inbound/putaway/{id}/confirm/{detailId} | Konfirmasi item putaway → stok +1 |
| GET | /api/outbound/so | List SO |
| POST | /api/outbound/so | Buat SO |
| GET | /api/outbound/so/{id} | Detail SO |
| POST | /api/outbound/so/{id}/release | Release SO → siap picking |
| POST | /api/outbound/so/{id}/cancel | Cancel SO |
| GET | /api/outbound/picking | List picking task |
| POST | /api/outbound/picking/{id}/pick | Selesai picking → stok turun |
| GET | /api/outbound/check | List check task |
| POST | /api/outbound/check/{id}/check | Selesai check |
| GET | /api/outbound/pack | List pack task |
| POST | /api/outbound/pack/{id}/pack | Selesai packing |
| GET | /api/outbound/dispatch | List dispatch |
| POST | /api/outbound/dispatch | Buat surat jalan |
| PATCH | /api/outbound/dispatch/{id}/delivered | Konfirmasi terkirim |
| GET | /api/inventory/stock | List stok (filter warehouse) |
| GET | /api/inventory/stock/item/{id} | Stok per item |
| GET | /api/inventory/stock/location/{id} | Stok per lokasi |
| GET | /api/inventory/stock/pickface/{id} | Stok pick face |
| GET | /api/inventory/stock/{id}/log | Audit trail stok |
| POST | /api/inventory/stock/allocate | Lock stok |
| POST | /api/inventory/stock/release | Release lock |
| POST | /api/inventory/stock/move | Pindah stok |
| GET | /api/inventory/replenish/rules | Rule replenishment |
| POST | /api/inventory/replenish/rules | Tambah rule |
| GET | /api/inventory/replenish/needs | Item yang butuh replenish |
| GET/POST | /api/inventory/replenish/tasks | List/buat task replenish |
| PATCH | /api/inventory/replenish/tasks/{id}/done | Selesai replenish |
| GET | /api/inventory/movement | List movement |
| POST | /api/inventory/movement | Buat movement |
| POST | /api/inventory/movement/{id}/execute | Eksekusi movement |
| GET | /api/inventory/opname | List opname |
| POST | /api/inventory/opname | Buat opname |
| POST | /api/inventory/opname/{id}/count/{detailId} | Input hitungan fisik |
| GET | /api/inventory/return | List return |
| POST | /api/inventory/return | Buat return |
| POST | /api/inventory/return/{id}/process | Proses return → stok masuk |
| GET | /api/cluster | List cluster |
| GET | /api/cluster/released-orders | SO siap cluster |
| POST | /api/cluster | Buat cluster |
| GET | /api/cluster/{id} | Detail cluster |
| GET | /api/cluster/{id}/progress | Progress picking |
| POST | /api/cluster/{id}/assign | Assign picker |
| POST | /api/cluster/{id}/cancel | Cancel + release stok |
| POST | /api/cluster/task/{id}/pick | Selesai picking task |
| POST | /api/cluster/detail/{id}/scan | Scan bin customer |
