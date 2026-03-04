-- =============================================================================
-- 01_MASTER.SQL — Schema: master
-- Tabel: warehouse, users, uom, convert_uom, kategori_item,
--        brand, supplier, customer, shipping, item, zone, location
-- =============================================================================

-- ── master.warehouse ─────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.warehouse (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kode            VARCHAR(50)  NOT NULL UNIQUE,
    nama            VARCHAR(255) NOT NULL,
    alamat          TEXT,
    deskripsi       TEXT,
    status          VARCHAR(20)  NOT NULL DEFAULT 'ACTIVE'
                    CHECK (status IN ('ACTIVE','INACTIVE')),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.users ─────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.users (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    auth_id         UUID UNIQUE REFERENCES auth.users(id),
    warehouse_id    UUID REFERENCES master.warehouse(id),
    username        VARCHAR(100) NOT NULL UNIQUE,
    nama_lengkap    VARCHAR(255) NOT NULL,
    email           VARCHAR(255) UNIQUE,
    password_hash   VARCHAR(255) NOT NULL DEFAULT '-',
    role            VARCHAR(50)  NOT NULL
                    CHECK (role IN ('ADMIN','SUPERVISOR','PICKER',
                                    'CHECKER','PACKER','DRIVER','RECEIVER')),
    status          VARCHAR(20)  NOT NULL DEFAULT 'ACTIVE'
                    CHECK (status IN ('ACTIVE','INACTIVE')),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.uom ───────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.uom (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kode        VARCHAR(50)  NOT NULL UNIQUE,
    nama        VARCHAR(100) NOT NULL,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.kategori_item ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.kategori_item (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kode        VARCHAR(50)  NOT NULL UNIQUE,
    nama        VARCHAR(255) NOT NULL,
    deskripsi   TEXT,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.brand ─────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.brand (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kode        VARCHAR(50)  NOT NULL UNIQUE,
    nama        VARCHAR(255) NOT NULL,
    deskripsi   TEXT,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.supplier ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.supplier (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kode        VARCHAR(50)  NOT NULL UNIQUE,
    nama        VARCHAR(255) NOT NULL,
    kontak      VARCHAR(100),
    alamat      TEXT,
    deskripsi   TEXT,
    status      VARCHAR(20)  NOT NULL DEFAULT 'ACTIVE'
                CHECK (status IN ('ACTIVE','INACTIVE')),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.customer ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.customer (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kode        VARCHAR(50)  NOT NULL UNIQUE,
    nama        VARCHAR(255) NOT NULL,
    alamat      TEXT,
    kontak      VARCHAR(100),
    status      VARCHAR(20)  NOT NULL DEFAULT 'ACTIVE'
                CHECK (status IN ('ACTIVE','INACTIVE')),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.shipping ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.shipping (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kode        VARCHAR(50)  NOT NULL UNIQUE,
    nama        VARCHAR(255) NOT NULL,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── master.item ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.item (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    kategori_id     UUID NOT NULL REFERENCES master.kategori_item(id),
    brand_id        UUID NOT NULL REFERENCES master.brand(id),
    kode            VARCHAR(100) NOT NULL UNIQUE,
    barcode_1       VARCHAR(100),
    barcode_2       VARCHAR(100),
    nama            VARCHAR(255) NOT NULL,
    panjang         DECIMAL(10,3),
    lebar           DECIMAL(10,3),
    tinggi          DECIMAL(10,3),
    berat           DECIMAL(10,3),
    is_expired      BOOLEAN NOT NULL DEFAULT FALSE,
    prioritas       BOOLEAN NOT NULL DEFAULT FALSE,
    status          VARCHAR(20) NOT NULL DEFAULT 'ACTIVE'
                    CHECK (status IN ('ACTIVE','INACTIVE')),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── master.convert_uom ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.convert_uom (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    item_id         UUID NOT NULL REFERENCES master.item(id) ON DELETE CASCADE,
    uom1_id         UUID NOT NULL REFERENCES master.uom(id),
    uom2_id         UUID REFERENCES master.uom(id),
    uom3_id         UUID REFERENCES master.uom(id),
    uom1_to_uom2    DECIMAL(10,4),
    uom2_to_uom3    DECIMAL(10,4),
    uom1_to_uom3    DECIMAL(10,4),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (item_id)
);

-- ── master.zone ──────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.zone (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    warehouse_id    UUID NOT NULL REFERENCES master.warehouse(id),
    kode            VARCHAR(50)  NOT NULL,
    nama            VARCHAR(255) NOT NULL,
    deskripsi       TEXT,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (warehouse_id, kode)
);

-- ── master.location ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS master.location (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    warehouse_id        UUID NOT NULL REFERENCES master.warehouse(id),
    zone_id             UUID REFERENCES master.zone(id),
    kode                VARCHAR(100) NOT NULL,
    nama                VARCHAR(255),
    tipe                VARCHAR(50)
                        CHECK (tipe IN ('BUFFER','STORAGE','PICK_FACE','STAGING','QUARANTINE')),
    row_code            VARCHAR(20),
    column_code         VARCHAR(20),
    level_code          VARCHAR(20),
    kapasitas_max       DECIMAL(12,3) DEFAULT 0,
    kapasitas_terpakai  DECIMAL(12,3) DEFAULT 0,
    kapasitas_uom       VARCHAR(20) CHECK (kapasitas_uom IN ('PCS','PALET','CBM','KG')),
    kapasitas_type      VARCHAR(20) CHECK (kapasitas_type IN ('QTY','WEIGHT','VOLUME')),
    is_buffer           BOOLEAN NOT NULL DEFAULT FALSE,
    is_pick_face        BOOLEAN NOT NULL DEFAULT FALSE,
    is_storage          BOOLEAN NOT NULL DEFAULT FALSE,
    status              VARCHAR(20) NOT NULL DEFAULT 'AVAILABLE'
                        CHECK (status IN ('AVAILABLE','FULL','BLOCKED','MAINTENANCE')),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (warehouse_id, kode)
);

-- ── INDEX ─────────────────────────────────────────────────────────────────────
CREATE INDEX IF NOT EXISTS idx_master_item_kategori  ON master.item(kategori_id);
CREATE INDEX IF NOT EXISTS idx_master_item_brand     ON master.item(brand_id);
CREATE INDEX IF NOT EXISTS idx_master_item_status    ON master.item(status);
CREATE INDEX IF NOT EXISTS idx_master_location_wh    ON master.location(warehouse_id);
CREATE INDEX IF NOT EXISTS idx_master_location_zone  ON master.location(zone_id);
CREATE INDEX IF NOT EXISTS idx_master_location_tipe  ON master.location(tipe);
CREATE INDEX IF NOT EXISTS idx_master_location_pf    ON master.location(is_pick_face);
CREATE INDEX IF NOT EXISTS idx_master_zone_wh        ON master.zone(warehouse_id);

-- ── RLS ───────────────────────────────────────────────────────────────────────
ALTER TABLE master.warehouse     ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.users         ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.uom           ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.kategori_item ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.brand         ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.supplier      ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.customer      ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.shipping      ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.item          ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.convert_uom   ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.zone          ENABLE ROW LEVEL SECURITY;
ALTER TABLE master.location      ENABLE ROW LEVEL SECURITY;

-- Semua tabel master: read=login, write=admin/supervisor
DO $$ DECLARE t TEXT;
BEGIN FOR t IN SELECT unnest(ARRAY[
    'master.warehouse','master.uom','master.kategori_item','master.brand',
    'master.supplier','master.customer','master.shipping','master.item',
    'master.convert_uom','master.zone','master.location'
]) LOOP
    EXECUTE format('CREATE POLICY "read_%s"  ON %s FOR SELECT USING (public.is_authenticated())', replace(t,'.','_'), t);
    EXECUTE format('CREATE POLICY "write_%s" ON %s FOR ALL    USING (public.is_admin_or_supervisor())', replace(t,'.','_'), t);
END LOOP; END $$;

-- master.users — user hanya bisa lihat dirinya, admin lihat semua
CREATE POLICY "read_master_users" ON master.users
    FOR SELECT USING (
        auth_id = auth.uid() OR public.is_admin_or_supervisor()
    );
CREATE POLICY "update_master_users_own" ON master.users
    FOR UPDATE USING (auth_id = auth.uid());
CREATE POLICY "admin_master_users" ON master.users
    FOR ALL USING (public.is_admin_or_supervisor());
