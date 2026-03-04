-- =============================================================================
-- 02_INBOUND.SQL — Schema: inbound
-- Tabel: po_header, po_detail, gr_header, gr_detail,
--        putaway_header, putaway_detail
-- =============================================================================

-- ── inbound.po_header ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inbound.po_header (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    no_po           VARCHAR(100) NOT NULL UNIQUE,
    warehouse_id    UUID NOT NULL REFERENCES master.warehouse(id),
    supplier_id     UUID NOT NULL REFERENCES master.supplier(id),
    eta             DATE,
    status          VARCHAR(30)  NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','PARTIAL','RECEIVED','CLOSED','CANCELLED')),
    created_by      UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── inbound.po_detail ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inbound.po_detail (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    po_id           UUID NOT NULL REFERENCES inbound.po_header(id) ON DELETE CASCADE,
    item_id         UUID NOT NULL REFERENCES master.item(id),
    uom_id          UUID NOT NULL REFERENCES master.uom(id),
    qty_order       DECIMAL(14,4) NOT NULL,
    qty_received    DECIMAL(14,4) NOT NULL DEFAULT 0,
    created_at      TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

-- ── inbound.gr_header ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inbound.gr_header (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    no_gr           VARCHAR(100) NOT NULL UNIQUE,
    po_id           UUID NOT NULL REFERENCES inbound.po_header(id),
    tanggal         DATE         NOT NULL DEFAULT CURRENT_DATE,
    status          VARCHAR(30)  NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','IN_PROGRESS','DONE','CANCELLED')),
    received_by     UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── inbound.gr_detail ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inbound.gr_detail (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    gr_id           UUID NOT NULL REFERENCES inbound.gr_header(id) ON DELETE CASCADE,
    po_detail_id    UUID REFERENCES inbound.po_detail(id),
    item_id         UUID NOT NULL REFERENCES master.item(id),
    uom_id          UUID NOT NULL REFERENCES master.uom(id),
    batch_no        VARCHAR(100) NOT NULL DEFAULT 'DEFAULT',
    barcode         VARCHAR(100),
    expired_date    DATE,
    qty_order       DECIMAL(14,4),
    qty_received    DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_accepted    DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_rejected    DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_base_uom    DECIMAL(14,4),
    qc_note         TEXT,
    received_by     UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

-- ── inbound.putaway_header ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inbound.putaway_header (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    gr_id           UUID NOT NULL REFERENCES inbound.gr_header(id),
    status          VARCHAR(30)  NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','IN_PROGRESS','DONE','CANCELLED')),
    created_by      UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── inbound.putaway_detail ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inbound.putaway_detail (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    putaway_id          UUID NOT NULL REFERENCES inbound.putaway_header(id) ON DELETE CASCADE,
    gr_detail_id        UUID REFERENCES inbound.gr_detail(id),
    item_id             UUID NOT NULL REFERENCES master.item(id),
    lokasi_id           UUID NOT NULL REFERENCES master.location(id),
    batch_no            VARCHAR(100),
    expired_date        DATE,
    qty_putaway         DECIMAL(14,4) NOT NULL,
    metode              VARCHAR(10)   NOT NULL DEFAULT 'FIFO'
                        CHECK (metode IN ('FIFO','FEFO')),
    status              VARCHAR(30)   NOT NULL DEFAULT 'OPEN'
                        CHECK (status IN ('OPEN','IN_PROGRESS','DONE','CANCELLED')),
    confirmed_by        UUID REFERENCES master.users(id),
    confirmed_at        TIMESTAMPTZ,
    created_at          TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

-- ── INDEX ─────────────────────────────────────────────────────────────────────
CREATE INDEX IF NOT EXISTS idx_inbound_po_wh       ON inbound.po_header(warehouse_id);
CREATE INDEX IF NOT EXISTS idx_inbound_po_status   ON inbound.po_header(status);
CREATE INDEX IF NOT EXISTS idx_inbound_gr_po       ON inbound.gr_header(po_id);
CREATE INDEX IF NOT EXISTS idx_inbound_gr_status   ON inbound.gr_header(status);
CREATE INDEX IF NOT EXISTS idx_inbound_gr_det_item ON inbound.gr_detail(item_id);
CREATE INDEX IF NOT EXISTS idx_inbound_put_gr      ON inbound.putaway_header(gr_id);
CREATE INDEX IF NOT EXISTS idx_inbound_put_det_lok ON inbound.putaway_detail(lokasi_id);

-- ── RLS ───────────────────────────────────────────────────────────────────────
ALTER TABLE inbound.po_header       ENABLE ROW LEVEL SECURITY;
ALTER TABLE inbound.po_detail       ENABLE ROW LEVEL SECURITY;
ALTER TABLE inbound.gr_header       ENABLE ROW LEVEL SECURITY;
ALTER TABLE inbound.gr_detail       ENABLE ROW LEVEL SECURITY;
ALTER TABLE inbound.putaway_header  ENABLE ROW LEVEL SECURITY;
ALTER TABLE inbound.putaway_detail  ENABLE ROW LEVEL SECURITY;

-- PO: read=login, write=admin/supervisor
CREATE POLICY "read_po_h"  ON inbound.po_header FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_po_h" ON inbound.po_header FOR ALL    USING (public.is_admin_or_supervisor());
CREATE POLICY "read_po_d"  ON inbound.po_detail FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_po_d" ON inbound.po_detail FOR ALL    USING (public.is_admin_or_supervisor());

-- GR: write=RECEIVER + admin/supervisor
CREATE POLICY "read_gr_h"  ON inbound.gr_header FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_gr_h" ON inbound.gr_header FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','RECEIVER'));
CREATE POLICY "read_gr_d"  ON inbound.gr_detail FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_gr_d" ON inbound.gr_detail FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','RECEIVER'));

-- Putaway: write=RECEIVER+PICKER+admin/supervisor
CREATE POLICY "read_put_h"  ON inbound.putaway_header FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_put_h" ON inbound.putaway_header FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','RECEIVER'));
CREATE POLICY "read_put_d"  ON inbound.putaway_detail FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_put_d" ON inbound.putaway_detail FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','RECEIVER','PICKER'));
