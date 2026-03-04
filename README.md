# WMS Laravel + Supabase — Setup Guide

## 📁 Struktur File

```
app/
├── Http/Controllers/Api/
│   ├── MasterItemController.php      ← CRUD master_item
│   └── InventoryStockController.php  ← Stock query, move, allocate
├── Providers/
│   └── AppServiceProvider.php        ← Singleton binding
└── Services/
    ├── SupabaseService.php           ← Core HTTP client wrapper
    └── InventoryStockService.php     ← Business logic stok

config/
└── supabase.php                      ← Config key supabase

routes/
└── api.php                           ← Semua route API

sql/
└── wms_schema.sql                    ← Schema PostgreSQL lengkap

.env.example                          ← Template env
```

---

## 🚀 Step 1 — Setup Supabase

1. Buka [supabase.com](https://supabase.com) → New Project
2. Buka **SQL Editor** → **New Query**
3. Copy-paste isi `sql/wms_schema.sql` → **Run**
4. Buka **Project Settings → API** → catat:
   - `URL` → `SUPABASE_URL`
   - `anon public` key → `SUPABASE_ANON_KEY`
   - `service_role` key → `SUPABASE_SERVICE_ROLE_KEY`

---

## 🔧 Step 2 — Setup Laravel

```bash
# 1. Install Laravel baru
composer create-project laravel/laravel wms-app

# 2. Copy file-file dari paket ini ke project Laravel

# 3. Salin .env.example ke .env
cp .env.example .env

# 4. Isi nilai Supabase di .env
# SUPABASE_URL=https://xxxx.supabase.co
# SUPABASE_ANON_KEY=eyJ...
# SUPABASE_SERVICE_ROLE_KEY=eyJ...

# 5. Generate app key
php artisan key:generate

# 6. Publish config
php artisan config:cache
```

---

## 📦 Step 3 — Upload ke InfinityFree

InfinityFree menggunakan **FileZilla / cPanel File Manager**.

### Struktur folder di hosting:
```
htdocs/
└── wms/
    ├── public/          ← ini yang jadi document root
    │   ├── index.php
    │   └── .htaccess
    ├── app/
    ├── bootstrap/
    ├── config/
    ├── routes/
    ├── storage/         ← pastikan writable (chmod 775)
    └── vendor/
```

### .htaccess di root (htdocs/wms/):
```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
```

### .htaccess di public/:
```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
```

> ⚠️ **InfinityFree** tidak support `php artisan serve`.
> Upload file hasil `composer install --no-dev` ke hosting.

---

## 🧪 Step 4 — Test API

### Health check:
```
GET https://yourdomain.infinityfree.net/api/health
```

### List items:
```
GET /api/items?page=1&per_page=20
GET /api/items?search=indomie
GET /api/items?status=ACTIVE
```

### Create item:
```
POST /api/items
Content-Type: application/json

{
  "master_kategori_item_id": "uuid-here",
  "master_brand_id": "uuid-here",
  "kode_item": "SKU-001",
  "nama_item": "Mie Goreng Indomie",
  "is_expired": true,
  "prioritas": false,
  "status": "ACTIVE"
}
```

### Cek stok per item (FEFO):
```
GET /api/stock/item/{item_id}
GET /api/stock/pickface/{item_id}
```

### Move stock:
```
POST /api/stock/move
{
  "item_id": "uuid",
  "from_lokasi_id": "uuid",
  "to_lokasi_id": "uuid",
  "batch_no": "BCH-001",
  "qty": 50,
  "warehouse_id": "uuid",
  "reason": "Replenishment Pick Face"
}
```

---

## 🔒 Tips Keamanan

1. **Jangan hardcode** `service_role_key` di frontend
2. Aktifkan **RLS (Row Level Security)** di Supabase untuk tiap tabel
3. Gunakan `anon_key` untuk operasi read-only publik
4. Gunakan `service_role_key` hanya di server PHP (tidak pernah ke browser)

---

## ➕ Controller Berikutnya

Untuk modul lain, ikuti pola yang sama:

```php
// Contoh GoodsReceiptController
class GoodsReceiptController extends Controller
{
    public function __construct(protected SupabaseService $sb) {}

    public function store(Request $request)
    {
        // 1. Buat gr_header
        $header = $this->sb->from('gr_header')->insert([...]);

        // 2. Buat gr_detail per item
        foreach ($request->items as $item) {
            $this->sb->from('gr_detail')->insert([...]);
        }

        // 3. Generate putaway_header + detail
        // ...
    }
}
```

---

## 📋 Route Lengkap yang Tersedia

| Method | Route | Deskripsi |
|--------|-------|-----------|
| GET | /api/health | Health check |
| GET | /api/items | List items (filter, paginate) |
| POST | /api/items | Buat item baru |
| GET | /api/items/{id} | Detail item |
| PUT | /api/items/{id} | Update item |
| DELETE | /api/items/{id} | Nonaktifkan item |
| GET | /api/items/{id}/stock | Stok per item |
| GET | /api/stock | Semua stok |
| GET | /api/stock/item/{id} | Stok per item |
| GET | /api/stock/location/{id} | Stok per lokasi |
| GET | /api/stock/pickface/{id} | Stok pick face FEFO |
| POST | /api/stock/move | Pindah stok |
| POST | /api/stock/allocate | Lock alokasi |
| POST | /api/stock/release | Release alokasi |
