-- =============================================================================
-- 03_OUTBOUND.SQL — Schema: outbound
-- Tabel: so_header, so_detail, picking_task, check_task, pack_task, dispatch_task
-- =============================================================================

-- ── outbound.so_header ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS outbound.so_header (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    no_order        VARCHAR(100) NOT NULL UNIQUE,
    order_date      TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    customer_id     UUID NOT NULL REFERENCES master.customer(id),
    warehouse_id    UUID NOT NULL REFERENCES master.warehouse(id),
    status          VARCHAR(30)  NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN (
                        'OPEN','RELEASED','PICKING','PICKED',
                        'CHECK','CHECKED','PACK','PACKED',
                        'DISPATCH','DELIVERED','CANCELLED')),
    created_by      UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── outbound.so_detail ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS outbound.so_detail (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    so_id           UUID NOT NULL REFERENCES outbound.so_header(id) ON DELETE CASCADE,
    item_id         UUID NOT NULL REFERENCES master.item(id),
    uom_id          UUID NOT NULL REFERENCES master.uom(id),
    qty_order       DECIMAL(14,4) NOT NULL,
    qty_base_uom    DECIMAL(14,4),
    qty_allocated   DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_picked      DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_checked     DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_packed      DECIMAL(14,4) NOT NULL DEFAULT 0,
    status          VARCHAR(30)   NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN (
                        'OPEN','ALLOCATED','PICKING','PICKED',
                        'CHECKED','PACKED','CANCELLED')),
    created_at      TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

-- ── outbound.picking_task ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS outbound.picking_task (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    so_detail_id        UUID NOT NULL REFERENCES outbound.so_detail(id),
    item_id             UUID NOT NULL REFERENCES master.item(id),
    lokasi_id           UUID NOT NULL REFERENCES master.location(id),
    batch_no            VARCHAR(100),
    expired_date        DATE,
    qty_suggested       DECIMAL(14,4) NOT NULL,
    qty_picked          DECIMAL(14,4),
    scan_lokasi         BOOLEAN NOT NULL DEFAULT FALSE,
    scan_item           BOOLEAN NOT NULL DEFAULT FALSE,
    status              VARCHAR(30)   NOT NULL DEFAULT 'OPEN'
                        CHECK (status IN ('OPEN','IN_PROGRESS','PICKED','CANCELLED')),
    assigned_to         UUID REFERENCES master.users(id),
    picked_by           UUID REFERENCES master.users(id),
    picked_at           TIMESTAMPTZ,
    created_at          TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

-- ── outbound.check_task ──────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS outbound.check_task (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    so_detail_id        UUID NOT NULL REFERENCES outbound.so_detail(id),
    picking_task_id     UUID REFERENCES outbound.picking_task(id),
    item_id             UUID NOT NULL REFERENCES master.item(id),
    lokasi_id           UUID REFERENCES master.location(id),
    qty_pick            DECIMAL(14,4),
    status              VARCHAR(30) NOT NULL DEFAULT 'OPEN'
                        CHECK (status IN ('OPEN','CHECKED','CANCELLED')),
    checked_by          UUID REFERENCES master.users(id),
    checked_at          TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── outbound.pack_task ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS outbound.pack_task (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    so_detail_id        UUID NOT NULL REFERENCES outbound.so_detail(id),
    check_task_id       UUID REFERENCES outbound.check_task(id),
    total_koli          INTEGER NOT NULL DEFAULT 0,
    status              VARCHAR(30) NOT NULL DEFAULT 'OPEN'
                        CHECK (status IN ('OPEN','PACKED','CANCELLED')),
    packed_by           UUID REFERENCES master.users(id),
    packed_at           TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── outbound.dispatch_task ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS outbound.dispatch_task (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    so_id               UUID NOT NULL REFERENCES outbound.so_header(id),
    pack_task_id        UUID REFERENCES outbound.pack_task(id),
    shipping_id         UUID REFERENCES master.shipping(id),
    no_surat_jalan      VARCHAR(100),
    no_kendaraan        VARCHAR(50),
    nama_driver         VARCHAR(255),
    no_hp_driver        VARCHAR(50),
    total_koli          INTEGER,
    total_berat_kg      DECIMAL(10,3),
    total_volume_cbm    DECIMAL(10,4),
    foto_bukti_url      VARCHAR(500),
    status              VARCHAR(30) NOT NULL DEFAULT 'DISPATCH'
                        CHECK (status IN ('DISPATCH','DELIVERED','RETURNED')),
    dispatch_date       TIMESTAMPTZ,
    delivered_date      TIMESTAMPTZ,
    dispatched_by       UUID REFERENCES master.users(id),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── INDEX ─────────────────────────────────────────────────────────────────────
CREATE INDEX IF NOT EXISTS idx_ob_so_wh       ON outbound.so_header(warehouse_id);
CREATE INDEX IF NOT EXISTS idx_ob_so_cust     ON outbound.so_header(customer_id);
CREATE INDEX IF NOT EXISTS idx_ob_so_status   ON outbound.so_header(status);
CREATE INDEX IF NOT EXISTS idx_ob_det_so      ON outbound.so_detail(so_id);
CREATE INDEX IF NOT EXISTS idx_ob_det_item    ON outbound.so_detail(item_id);
CREATE INDEX IF NOT EXISTS idx_ob_pick_det    ON outbound.picking_task(so_detail_id);
CREATE INDEX IF NOT EXISTS idx_ob_pick_lok    ON outbound.picking_task(lokasi_id);
CREATE INDEX IF NOT EXISTS idx_ob_pick_asgn   ON outbound.picking_task(assigned_to);
CREATE INDEX IF NOT EXISTS idx_ob_disp_so     ON outbound.dispatch_task(so_id);

-- ── RLS ───────────────────────────────────────────────────────────────────────
ALTER TABLE outbound.so_header      ENABLE ROW LEVEL SECURITY;
ALTER TABLE outbound.so_detail      ENABLE ROW LEVEL SECURITY;
ALTER TABLE outbound.picking_task   ENABLE ROW LEVEL SECURITY;
ALTER TABLE outbound.check_task     ENABLE ROW LEVEL SECURITY;
ALTER TABLE outbound.pack_task      ENABLE ROW LEVEL SECURITY;
ALTER TABLE outbound.dispatch_task  ENABLE ROW LEVEL SECURITY;

-- SO: read=login, write=admin/supervisor
CREATE POLICY "read_so_h"  ON outbound.so_header FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_so_h" ON outbound.so_header FOR ALL    USING (public.is_admin_or_supervisor());
CREATE POLICY "read_so_d"  ON outbound.so_detail FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_so_d" ON outbound.so_detail FOR ALL    USING (public.is_admin_or_supervisor());

-- Picking: PICKER bisa update task assigned ke mereka
CREATE POLICY "read_pick"        ON outbound.picking_task FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_pick_admin" ON outbound.picking_task FOR ALL    USING (public.is_admin_or_supervisor());
CREATE POLICY "update_pick_own"  ON outbound.picking_task FOR UPDATE
    USING (
        public.get_my_role() = 'PICKER'
        AND assigned_to = (SELECT id FROM master.users WHERE auth_id = auth.uid())
    );

-- Check: CHECKER
CREATE POLICY "read_chk"  ON outbound.check_task FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_chk" ON outbound.check_task FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','CHECKER'));

-- Pack: PACKER
CREATE POLICY "read_pack"  ON outbound.pack_task FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_pack" ON outbound.pack_task FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','PACKER'));

-- Dispatch: DRIVER + admin
CREATE POLICY "read_disp"  ON outbound.dispatch_task FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_disp" ON outbound.dispatch_task FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','DRIVER'));
