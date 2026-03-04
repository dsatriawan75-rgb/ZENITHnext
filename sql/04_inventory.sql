-- =============================================================================
-- 04_INVENTORY.SQL — Schema: inventory
-- Tabel: stock, stock_log, replenish_rule, replenish_task,
--        movement_task, opname_header, opname_detail,
--        return_header, return_detail
-- =============================================================================

-- ── inventory.stock ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.stock (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    warehouse_id    UUID NOT NULL REFERENCES master.warehouse(id),
    lokasi_id       UUID NOT NULL REFERENCES master.location(id),
    item_id         UUID NOT NULL REFERENCES master.item(id),
    batch_no        VARCHAR(100) NOT NULL DEFAULT 'DEFAULT',
    expired_date    DATE,
    inbound_date    DATE NOT NULL DEFAULT CURRENT_DATE,
    qty_on_hand     DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_allocated   DECIMAL(14,4) NOT NULL DEFAULT 0,
    qty_available   DECIMAL(14,4)
                    GENERATED ALWAYS AS (qty_on_hand - qty_allocated) STORED,
    status          VARCHAR(20) NOT NULL DEFAULT 'ACTIVE'
                    CHECK (status IN ('ACTIVE','QUARANTINE','HOLD')),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (warehouse_id, lokasi_id, item_id, batch_no)
);

CREATE TRIGGER trg_stock_updated_at
    BEFORE UPDATE ON inventory.stock
    FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();

-- ── inventory.stock_log ──────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.stock_log (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    stock_id            UUID REFERENCES inventory.stock(id),
    warehouse_id        UUID REFERENCES master.warehouse(id),
    lokasi_id           UUID REFERENCES master.location(id),
    item_id             UUID REFERENCES master.item(id),
    batch_no            VARCHAR(100),
    expired_date        DATE,
    transaction_type    VARCHAR(50) NOT NULL
                        CHECK (transaction_type IN (
                            'INBOUND','OUTBOUND','PUTAWAY','PICKING',
                            'REPLENISHMENT','MOVEMENT','ADJUSTMENT',
                            'RETURN','ALLOCATION','RELEASE')),
    reference_type      VARCHAR(100),
    reference_id        UUID,
    qty_before          DECIMAL(14,4) NOT NULL,
    qty_change          DECIMAL(14,4) NOT NULL,
    qty_after           DECIMAL(14,4) NOT NULL,
    created_by          UUID REFERENCES master.users(id),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── inventory.replenish_rule ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.replenish_rule (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    item_id             UUID NOT NULL REFERENCES master.item(id),
    pickface_lokasi_id  UUID NOT NULL REFERENCES master.location(id),
    buffer_lokasi_id    UUID NOT NULL REFERENCES master.location(id),
    base_uom_id         UUID REFERENCES master.uom(id),
    min_qty             DECIMAL(14,4) NOT NULL,
    max_qty             DECIMAL(14,4) NOT NULL,
    aktif               BOOLEAN NOT NULL DEFAULT TRUE,
    created_by          UUID REFERENCES master.users(id),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (item_id, pickface_lokasi_id)
);

-- ── inventory.replenish_task ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.replenish_task (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    rule_id         UUID REFERENCES inventory.replenish_rule(id),
    item_id         UUID NOT NULL REFERENCES master.item(id),
    from_lokasi_id  UUID NOT NULL REFERENCES master.location(id),
    to_lokasi_id    UUID NOT NULL REFERENCES master.location(id),
    batch_no        VARCHAR(100),
    expired_date    DATE,
    qty_replenish   DECIMAL(14,4) NOT NULL,
    qty_actual      DECIMAL(14,4),
    status          VARCHAR(30) NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','IN_PROGRESS','DONE','CANCELLED')),
    assigned_to     UUID REFERENCES master.users(id),
    triggered_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    completed_at    TIMESTAMPTZ,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── inventory.movement_task ──────────────────────────────────────────────────
CREATE SEQUENCE IF NOT EXISTS inventory.seq_movement START 1;

CREATE TABLE IF NOT EXISTS inventory.movement_task (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    no_movement     VARCHAR(100) UNIQUE DEFAULT '',
    item_id         UUID NOT NULL REFERENCES master.item(id),
    from_lokasi_id  UUID NOT NULL REFERENCES master.location(id),
    to_lokasi_id    UUID NOT NULL REFERENCES master.location(id),
    batch_no        VARCHAR(100),
    expired_date    DATE,
    qty             DECIMAL(14,4) NOT NULL,
    uom_id          UUID REFERENCES master.uom(id),
    reason          VARCHAR(255) NOT NULL,
    catatan         TEXT,
    status          VARCHAR(30) NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','IN_PROGRESS','DONE','CANCELLED')),
    created_by      UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    started_at      TIMESTAMPTZ,
    completed_at    TIMESTAMPTZ
);

CREATE OR REPLACE FUNCTION inventory.set_movement_no()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.no_movement IS NULL OR NEW.no_movement = '' THEN
        NEW.no_movement := 'MVT-' || LPAD(nextval('inventory.seq_movement')::TEXT, 4, '0');
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_movement_no
    BEFORE INSERT ON inventory.movement_task
    FOR EACH ROW EXECUTE FUNCTION inventory.set_movement_no();

-- ── inventory.opname_header ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.opname_header (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    no_opname       VARCHAR(100) NOT NULL UNIQUE,
    warehouse_id    UUID NOT NULL REFERENCES master.warehouse(id),
    zone_id         UUID REFERENCES master.zone(id),
    tipe            VARCHAR(30)  NOT NULL DEFAULT 'FULL'
                    CHECK (tipe IN ('FULL','CYCLE_COUNT','SPOT_CHECK')),
    tanggal         DATE         NOT NULL DEFAULT CURRENT_DATE,
    status          VARCHAR(30)  NOT NULL DEFAULT 'DRAFT'
                    CHECK (status IN ('DRAFT','IN_PROGRESS','DONE','CANCELLED')),
    created_by      UUID REFERENCES master.users(id),
    approved_by     UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- ── inventory.opname_detail ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.opname_detail (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    opname_id           UUID NOT NULL REFERENCES inventory.opname_header(id) ON DELETE CASCADE,
    lokasi_id           UUID NOT NULL REFERENCES master.location(id),
    item_id             UUID NOT NULL REFERENCES master.item(id),
    batch_no            VARCHAR(100) NOT NULL DEFAULT 'DEFAULT',
    expired_date        DATE,
    qty_system          DECIMAL(14,4),
    qty_fisik           DECIMAL(14,4),
    qty_selisih         DECIMAL(14,4)
                        GENERATED ALWAYS AS (
                            COALESCE(qty_fisik,0) - COALESCE(qty_system,0)
                        ) STORED,
    status_selisih      VARCHAR(20)
                        CHECK (status_selisih IN ('MATCH','OVER','SHORT')),
    adjustment_approved BOOLEAN NOT NULL DEFAULT FALSE,
    counted_by          UUID REFERENCES master.users(id),
    noted_at            TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── inventory.return_header ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.return_header (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    no_return       VARCHAR(100) NOT NULL UNIQUE,
    so_id           UUID REFERENCES outbound.so_header(id),
    customer_id     UUID NOT NULL REFERENCES master.customer(id),
    warehouse_id    UUID NOT NULL REFERENCES master.warehouse(id),
    tanggal         DATE NOT NULL DEFAULT CURRENT_DATE,
    alasan          TEXT,
    status          VARCHAR(30) NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','RECEIVED','PROCESSED','CLOSED')),
    created_by      UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── inventory.return_detail ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS inventory.return_detail (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    return_id       UUID NOT NULL REFERENCES inventory.return_header(id) ON DELETE CASCADE,
    item_id         UUID NOT NULL REFERENCES master.item(id),
    batch_no        VARCHAR(100),
    expired_date    DATE,
    qty             DECIMAL(14,4) NOT NULL,
    kondisi         VARCHAR(20) NOT NULL CHECK (kondisi IN ('GOOD','DAMAGED','EXPIRED')),
    action          VARCHAR(30) NOT NULL CHECK (action IN ('PUTBACK_STOCK','QUARANTINE','DESTROY')),
    lokasi_id       UUID REFERENCES master.location(id),
    note            TEXT,
    processed_by    UUID REFERENCES master.users(id),
    processed_at    TIMESTAMPTZ,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── INDEX ─────────────────────────────────────────────────────────────────────
CREATE INDEX IF NOT EXISTS idx_inv_stock_wh       ON inventory.stock(warehouse_id);
CREATE INDEX IF NOT EXISTS idx_inv_stock_item      ON inventory.stock(item_id);
CREATE INDEX IF NOT EXISTS idx_inv_stock_lokasi    ON inventory.stock(lokasi_id);
CREATE INDEX IF NOT EXISTS idx_inv_stock_batch     ON inventory.stock(batch_no);
CREATE INDEX IF NOT EXISTS idx_inv_log_item        ON inventory.stock_log(item_id);
CREATE INDEX IF NOT EXISTS idx_inv_log_created     ON inventory.stock_log(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_inv_log_ref         ON inventory.stock_log(reference_type, reference_id);
CREATE INDEX IF NOT EXISTS idx_inv_repl_rule_item  ON inventory.replenish_rule(item_id);
CREATE INDEX IF NOT EXISTS idx_inv_repl_task_status ON inventory.replenish_task(status);
CREATE INDEX IF NOT EXISTS idx_inv_move_status     ON inventory.movement_task(status);
CREATE INDEX IF NOT EXISTS idx_inv_opname_wh       ON inventory.opname_header(warehouse_id);
CREATE INDEX IF NOT EXISTS idx_inv_return_wh       ON inventory.return_header(warehouse_id);

-- ── RLS ───────────────────────────────────────────────────────────────────────
ALTER TABLE inventory.stock            ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.stock_log        ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.replenish_rule   ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.replenish_task   ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.movement_task    ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.opname_header    ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.opname_detail    ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.return_header    ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory.return_detail    ENABLE ROW LEVEL SECURITY;

-- Stock: read=login, write=RECEIVER+PICKER+admin
CREATE POLICY "read_stock"  ON inventory.stock FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_stock" ON inventory.stock FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','RECEIVER','PICKER'));

-- Stock log: insert only, tidak bisa edit/hapus (immutable audit trail)
CREATE POLICY "read_log"   ON inventory.stock_log FOR SELECT USING (public.is_authenticated());
CREATE POLICY "insert_log" ON inventory.stock_log FOR INSERT WITH CHECK (public.is_authenticated());

-- Replenish rule: admin/supervisor
CREATE POLICY "read_repl_rule"  ON inventory.replenish_rule FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_repl_rule" ON inventory.replenish_rule FOR ALL USING (public.is_admin_or_supervisor());

-- Replenish task: PICKER
CREATE POLICY "read_repl_task"  ON inventory.replenish_task FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_repl_task" ON inventory.replenish_task FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','PICKER'));

-- Movement task: PICKER + RECEIVER + admin
CREATE POLICY "read_move"  ON inventory.movement_task FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_move" ON inventory.movement_task FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','PICKER','RECEIVER'));

-- Opname: admin/supervisor + RECEIVER
CREATE POLICY "read_opname_h"  ON inventory.opname_header FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_opname_h" ON inventory.opname_header FOR ALL USING (public.is_admin_or_supervisor());
CREATE POLICY "read_opname_d"  ON inventory.opname_detail FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_opname_d" ON inventory.opname_detail FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','RECEIVER'));

-- Return: admin/supervisor + RECEIVER + CHECKER
CREATE POLICY "read_ret_h"  ON inventory.return_header FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_ret_h" ON inventory.return_header FOR ALL USING (public.is_admin_or_supervisor());
CREATE POLICY "read_ret_d"  ON inventory.return_detail FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_ret_d" ON inventory.return_detail FOR ALL
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','RECEIVER','CHECKER'));

-- ── RPC FUNCTIONS ─────────────────────────────────────────────────────────────

-- Total stok available per item per warehouse
CREATE OR REPLACE FUNCTION inventory.get_total_available(
    p_item_id UUID, p_warehouse_id UUID
)
RETURNS TABLE(total DECIMAL) AS $$
BEGIN
    RETURN QUERY
    SELECT COALESCE(SUM(qty_available), 0)
    FROM inventory.stock
    WHERE item_id = p_item_id AND warehouse_id = p_warehouse_id AND status = 'ACTIVE';
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Cek semua item yang butuh replenishment
CREATE OR REPLACE FUNCTION inventory.check_replenishment_needs(p_warehouse_id UUID)
RETURNS TABLE (
    rule_id UUID, item_id UUID, nama_item TEXT,
    pickface_lokasi UUID, buffer_lokasi UUID,
    min_qty DECIMAL, max_qty DECIMAL,
    stok_pickface DECIMAL, qty_to_replenish DECIMAL
) AS $$
BEGIN
    RETURN QUERY
    SELECT r.id, r.item_id, mi.nama::TEXT,
           r.pickface_lokasi_id, r.buffer_lokasi_id,
           r.min_qty, r.max_qty,
           COALESCE(s.qty_available, 0),
           GREATEST(0, r.max_qty - COALESCE(s.qty_available, 0))
    FROM inventory.replenish_rule r
    JOIN master.item mi ON mi.id = r.item_id
    LEFT JOIN inventory.stock s
           ON s.item_id = r.item_id AND s.lokasi_id = r.pickface_lokasi_id
    WHERE r.aktif = TRUE
      AND COALESCE(s.qty_available, 0) <= r.min_qty;
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;
