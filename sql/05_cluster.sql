-- =============================================================================
-- 05_CLUSTER.SQL — Schema: cluster
-- Tabel: header, order, picking_task, picking_task_source, picking_detail
-- Semua FK reference ke outbound.so_header / outbound.so_detail
-- =============================================================================

-- ── cluster.header ───────────────────────────────────────────────────────────
CREATE SEQUENCE IF NOT EXISTS cluster.seq_cluster START 1;

CREATE TABLE IF NOT EXISTS cluster.header (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    cluster_no      VARCHAR(50)   NOT NULL UNIQUE DEFAULT '',
    warehouse_id    UUID NOT NULL REFERENCES master.warehouse(id),
    status          VARCHAR(30)   NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','PICKING','DONE','CANCELLED')),
    total_order     INT           NOT NULL DEFAULT 0,
    total_item      INT           NOT NULL DEFAULT 0,
    total_qty       DECIMAL(14,4) NOT NULL DEFAULT 0,
    assigned_to     UUID REFERENCES master.users(id),
    cancel_reason   TEXT,
    started_at      TIMESTAMPTZ,
    completed_at    TIMESTAMPTZ,
    cancelled_at    TIMESTAMPTZ,
    created_by      UUID REFERENCES master.users(id),
    created_at      TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

CREATE OR REPLACE FUNCTION cluster.set_cluster_no()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.cluster_no IS NULL OR NEW.cluster_no = '' THEN
        NEW.cluster_no := 'CLT-' || LPAD(nextval('cluster.seq_cluster')::TEXT, 4, '0');
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_cluster_no
    BEFORE INSERT ON cluster.header
    FOR EACH ROW EXECUTE FUNCTION cluster.set_cluster_no();

-- ── cluster.order ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cluster.order (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    cluster_id  UUID NOT NULL REFERENCES cluster.header(id)      ON DELETE CASCADE,
    so_id       UUID NOT NULL REFERENCES outbound.so_header(id),
    customer_id UUID NOT NULL REFERENCES master.customer(id),
    created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (cluster_id, so_id),
    UNIQUE (so_id)   -- 1 SO hanya bisa masuk 1 cluster aktif
);

-- ── cluster.picking_task ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cluster.picking_task (
    id              UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    cluster_id      UUID NOT NULL REFERENCES cluster.header(id)   ON DELETE CASCADE,
    item_id         UUID NOT NULL REFERENCES master.item(id),
    lokasi_id       UUID NOT NULL REFERENCES master.location(id),
    batch_no        VARCHAR(100) NOT NULL DEFAULT 'DEFAULT',
    expired_date    DATE,
    inbound_date    DATE,
    total_qty_pick  DECIMAL(14,4) NOT NULL,
    qty_picked      DECIMAL(14,4) NOT NULL DEFAULT 0,
    short_qty       DECIMAL(14,4) NOT NULL DEFAULT 0,
    metode          VARCHAR(10)   NOT NULL DEFAULT 'FIFO'
                    CHECK (metode IN ('FIFO','FEFO')),
    scan_lokasi     BOOLEAN NOT NULL DEFAULT FALSE,
    scan_item       BOOLEAN NOT NULL DEFAULT FALSE,
    status          VARCHAR(30)   NOT NULL DEFAULT 'OPEN'
                    CHECK (status IN ('OPEN','IN_PROGRESS','PICKED','SHORT_PICK','CANCELLED')),
    picked_by       UUID REFERENCES master.users(id),
    picked_at       TIMESTAMPTZ,
    created_at      TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

-- ── cluster.picking_task_source ──────────────────────────────────────────────
-- Multi-batch: 1 task bisa ambil dari beberapa batch/lokasi
CREATE TABLE IF NOT EXISTS cluster.picking_task_source (
    id          UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    task_id     UUID NOT NULL REFERENCES cluster.picking_task(id) ON DELETE CASCADE,
    lokasi_id   UUID NOT NULL REFERENCES master.location(id),
    batch_no    VARCHAR(100) NOT NULL,
    expired_date DATE,
    inbound_date DATE,
    qty_to_pick  DECIMAL(14,4) NOT NULL,
    qty_picked   DECIMAL(14,4) NOT NULL DEFAULT 0,
    created_at   TIMESTAMPTZ   NOT NULL DEFAULT NOW()
);

-- ── cluster.picking_detail ───────────────────────────────────────────────────
-- Breakdown qty per customer — KUNCI cluster picking
CREATE TABLE IF NOT EXISTS cluster.picking_detail (
    id                  UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    picking_task_id     UUID NOT NULL REFERENCES cluster.picking_task(id) ON DELETE CASCADE,
    so_detail_id        UUID NOT NULL REFERENCES outbound.so_detail(id),
    customer_id         UUID NOT NULL REFERENCES master.customer(id),
    qty_for_customer    DECIMAL(14,4) NOT NULL,
    qty_picked_customer DECIMAL(14,4) NOT NULL DEFAULT 0,
    bin_label           VARCHAR(50),
    bin_seq             INT NOT NULL DEFAULT 1,
    status              VARCHAR(20) NOT NULL DEFAULT 'PENDING'
                        CHECK (status IN ('PENDING','SCANNED','SHORT')),
    scanned_at          TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ── INDEX ─────────────────────────────────────────────────────────────────────
CREATE INDEX IF NOT EXISTS idx_cl_hdr_wh      ON cluster.header(warehouse_id);
CREATE INDEX IF NOT EXISTS idx_cl_hdr_status  ON cluster.header(status);
CREATE INDEX IF NOT EXISTS idx_cl_ord_cluster ON cluster.order(cluster_id);
CREATE INDEX IF NOT EXISTS idx_cl_ord_so      ON cluster.order(so_id);
CREATE INDEX IF NOT EXISTS idx_cl_task_cl     ON cluster.picking_task(cluster_id);
CREATE INDEX IF NOT EXISTS idx_cl_task_item   ON cluster.picking_task(item_id);
CREATE INDEX IF NOT EXISTS idx_cl_src_task    ON cluster.picking_task_source(task_id);
CREATE INDEX IF NOT EXISTS idx_cl_det_task    ON cluster.picking_detail(picking_task_id);
CREATE INDEX IF NOT EXISTS idx_cl_det_cust    ON cluster.picking_detail(customer_id);

-- ── RLS ───────────────────────────────────────────────────────────────────────
ALTER TABLE cluster.header               ENABLE ROW LEVEL SECURITY;
ALTER TABLE cluster.order                ENABLE ROW LEVEL SECURITY;
ALTER TABLE cluster.picking_task         ENABLE ROW LEVEL SECURITY;
ALTER TABLE cluster.picking_task_source  ENABLE ROW LEVEL SECURITY;
ALTER TABLE cluster.picking_detail       ENABLE ROW LEVEL SECURITY;

-- Header: read=login, write=admin/supervisor, update=picker assigned
CREATE POLICY "read_cl_hdr"   ON cluster.header FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_cl_hdr"  ON cluster.header FOR ALL    USING (public.is_admin_or_supervisor());
CREATE POLICY "picker_cl_hdr" ON cluster.header FOR UPDATE
    USING (
        public.get_my_role() = 'PICKER'
        AND assigned_to = (SELECT id FROM master.users WHERE auth_id = auth.uid())
    );

-- Order: read=login, write=admin/supervisor
CREATE POLICY "read_cl_ord"  ON cluster.order FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_cl_ord" ON cluster.order FOR ALL    USING (public.is_admin_or_supervisor());

-- Picking task: PICKER update task miliknya
CREATE POLICY "read_cl_task"   ON cluster.picking_task FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_cl_task"  ON cluster.picking_task FOR ALL    USING (public.is_admin_or_supervisor());
CREATE POLICY "picker_cl_task" ON cluster.picking_task FOR UPDATE
    USING (
        public.get_my_role() = 'PICKER'
        AND cluster_id IN (
            SELECT id FROM cluster.header
            WHERE assigned_to = (SELECT id FROM master.users WHERE auth_id = auth.uid())
        )
    );

-- Source & detail: authenticated bisa baca, picker/admin bisa update
CREATE POLICY "read_cl_src"   ON cluster.picking_task_source FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_cl_src"  ON cluster.picking_task_source FOR ALL    USING (public.is_authenticated());
CREATE POLICY "read_cl_det"   ON cluster.picking_detail FOR SELECT USING (public.is_authenticated());
CREATE POLICY "write_cl_det"  ON cluster.picking_detail FOR ALL    USING (public.is_admin_or_supervisor());
CREATE POLICY "picker_cl_det" ON cluster.picking_detail FOR UPDATE
    USING (public.get_my_role() IN ('ADMIN','SUPERVISOR','PICKER'));

-- =============================================================================
-- RPC FUNCTIONS (di schema cluster, bukan public)
-- =============================================================================

-- Generate cluster tasks dengan multi-batch split + allocation lock
CREATE OR REPLACE FUNCTION cluster.generate_tasks(p_cluster_id UUID)
RETURNS JSONB AS $$
DECLARE
    v_item       RECORD;
    v_stock      RECORD;
    v_task_id    UUID;
    v_detail     RECORD;
    v_bin_seq    INT;
    v_remaining  DECIMAL(14,4);
    v_take       DECIMAL(14,4);
    v_errors     TEXT[] := '{}';
    v_task_count INT    := 0;
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM cluster.header WHERE id = p_cluster_id AND status = 'OPEN'
    ) THEN
        RETURN jsonb_build_object('success', false, 'error', 'Cluster tidak ditemukan atau bukan OPEN');
    END IF;

    -- Loop per item yang dibutuhkan
    FOR v_item IN
        SELECT od.item_id, mi.nama AS nama_item, mi.is_expired,
               SUM(od.qty_base_uom) AS total_qty
        FROM cluster.order co
        JOIN outbound.so_detail od  ON od.so_id = co.so_id
        JOIN master.item mi         ON mi.id = od.item_id
        WHERE co.cluster_id = p_cluster_id
          AND od.status NOT IN ('CANCELLED')
        GROUP BY od.item_id, mi.nama, mi.is_expired
    LOOP
        BEGIN
            v_remaining := v_item.total_qty;
            v_task_id   := NULL;

            -- Ambil stok pick face — multi-batch, FEFO atau FIFO
            FOR v_stock IN
                SELECT s.id AS stock_id, s.lokasi_id, s.batch_no,
                       s.expired_date, s.inbound_date, s.qty_available
                FROM inventory.stock s
                JOIN master.location ml ON ml.id = s.lokasi_id
                WHERE s.item_id        = v_item.item_id
                  AND ml.is_pick_face  = TRUE
                  AND s.qty_available  > 0
                  AND s.status         = 'ACTIVE'
                ORDER BY
                    CASE WHEN v_item.is_expired     THEN s.expired_date END ASC NULLS LAST,
                    CASE WHEN NOT v_item.is_expired THEN s.inbound_date END ASC NULLS LAST
            LOOP
                EXIT WHEN v_remaining <= 0;
                v_take := LEAST(v_remaining, v_stock.qty_available);

                -- Buat task sekali per item
                IF v_task_id IS NULL THEN
                    INSERT INTO cluster.picking_task (
                        cluster_id, item_id, lokasi_id, batch_no,
                        expired_date, inbound_date, total_qty_pick, metode
                    ) VALUES (
                        p_cluster_id, v_item.item_id,
                        v_stock.lokasi_id, v_stock.batch_no,
                        v_stock.expired_date, v_stock.inbound_date,
                        v_item.total_qty,
                        CASE WHEN v_item.is_expired THEN 'FEFO' ELSE 'FIFO' END
                    ) RETURNING id INTO v_task_id;
                    v_task_count := v_task_count + 1;
                END IF;

                -- Catat source batch
                INSERT INTO cluster.picking_task_source
                    (task_id, lokasi_id, batch_no, expired_date, inbound_date, qty_to_pick)
                VALUES
                    (v_task_id, v_stock.lokasi_id, v_stock.batch_no,
                     v_stock.expired_date, v_stock.inbound_date, v_take);

                -- Lock stok
                UPDATE inventory.stock
                SET qty_allocated = qty_allocated + v_take,
                    -- qty_available otomatis: GENERATED ALWAYS AS (qty_on_hand - qty_allocated)
                WHERE id = v_stock.stock_id;

                v_remaining := v_remaining - v_take;
            END LOOP;

            IF v_remaining > 0 THEN
                v_errors := array_append(v_errors,
                    format('Stok tidak cukup: %s — kurang %s unit', v_item.nama_item, v_remaining));
            END IF;

        EXCEPTION WHEN OTHERS THEN
            v_errors  := array_append(v_errors, format('Error %s: %s', v_item.nama_item, SQLERRM));
            v_task_id := NULL;
        END;
    END LOOP;

    -- Generate breakdown bin per customer
    FOR v_stock IN
        SELECT ct.id AS task_id, ct.item_id FROM cluster.picking_task ct
        WHERE ct.cluster_id = p_cluster_id
    LOOP
        v_bin_seq := 1;
        FOR v_detail IN
            SELECT od.id AS so_detail_id, oh.customer_id,
                   mc.nama AS nama_cust, od.qty_base_uom
            FROM cluster.order co
            JOIN outbound.so_header oh  ON oh.id = co.so_id
            JOIN master.customer mc     ON mc.id = oh.customer_id
            JOIN outbound.so_detail od  ON od.so_id = oh.id
            WHERE co.cluster_id = p_cluster_id
              AND od.item_id    = v_stock.item_id
            ORDER BY mc.nama ASC
        LOOP
            INSERT INTO cluster.picking_detail
                (picking_task_id, so_detail_id, customer_id,
                 qty_for_customer, bin_label, bin_seq)
            VALUES
                (v_stock.task_id, v_detail.so_detail_id, v_detail.customer_id,
                 v_detail.qty_base_uom, CHR(64 + v_bin_seq), v_bin_seq);
            v_bin_seq := v_bin_seq + 1;
        END LOOP;
    END LOOP;

    -- Update summary header
    UPDATE cluster.header
    SET total_item = (SELECT COUNT(*)           FROM cluster.picking_task WHERE cluster_id = p_cluster_id),
        total_qty  = (SELECT COALESCE(SUM(total_qty_pick),0) FROM cluster.picking_task WHERE cluster_id = p_cluster_id)
    WHERE id = p_cluster_id;

    RETURN jsonb_build_object('success', true, 'task_count', v_task_count, 'errors', to_jsonb(v_errors));

EXCEPTION WHEN OTHERS THEN
    RETURN jsonb_build_object('success', false, 'error', SQLERRM);
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Complete picking task + update stock
CREATE OR REPLACE FUNCTION cluster.complete_task(
    p_task_id    UUID,
    p_qty_picked DECIMAL,
    p_picker_id  UUID
)
RETURNS JSONB AS $$
DECLARE
    v_task      RECORD;
    v_source    RECORD;
    v_take      DECIMAL(14,4);
    v_remaining DECIMAL(14,4);
    v_short_qty DECIMAL(14,4);
    v_status    VARCHAR(30);
BEGIN
    SELECT * INTO v_task FROM cluster.picking_task WHERE id = p_task_id;
    IF NOT FOUND THEN
        RETURN jsonb_build_object('success', false, 'error', 'Task tidak ditemukan');
    END IF;
    IF v_task.status NOT IN ('OPEN','IN_PROGRESS') THEN
        RETURN jsonb_build_object('success', false, 'error', 'Task sudah selesai atau dibatalkan');
    END IF;

    v_remaining := p_qty_picked;
    v_short_qty := GREATEST(0, v_task.total_qty_pick - p_qty_picked);
    v_status    := CASE WHEN v_short_qty > 0 THEN 'SHORT_PICK' ELSE 'PICKED' END;

    FOR v_source IN
        SELECT * FROM cluster.picking_task_source WHERE task_id = p_task_id
        ORDER BY
            CASE WHEN v_task.metode = 'FEFO' THEN expired_date END ASC NULLS LAST,
            CASE WHEN v_task.metode = 'FIFO' THEN inbound_date END ASC NULLS LAST
    LOOP
        EXIT WHEN v_remaining <= 0;
        v_take := LEAST(v_remaining, v_source.qty_to_pick);

        -- Update stok: kurangi on_hand + release allocated
        UPDATE inventory.stock
        SET qty_on_hand   = qty_on_hand - v_take,
            qty_allocated = GREATEST(0, qty_allocated - v_source.qty_to_pick)
        WHERE item_id   = v_task.item_id
          AND lokasi_id = v_source.lokasi_id
          AND batch_no  = v_source.batch_no;

        -- Audit log
        INSERT INTO inventory.stock_log (
            lokasi_id, item_id, batch_no, expired_date,
            transaction_type, reference_type, reference_id,
            qty_before, qty_change, qty_after, created_at
        )
        SELECT s.lokasi_id, s.item_id, s.batch_no, s.expired_date,
               'PICKING', 'cluster.picking_task', p_task_id,
               s.qty_on_hand + v_take, -v_take, s.qty_on_hand, NOW()
        FROM inventory.stock s
        WHERE s.item_id   = v_task.item_id
          AND s.lokasi_id = v_source.lokasi_id
          AND s.batch_no  = v_source.batch_no;

        UPDATE cluster.picking_task_source SET qty_picked = v_take WHERE id = v_source.id;
        v_remaining := v_remaining - v_take;
    END LOOP;

    UPDATE cluster.picking_task
    SET qty_picked = p_qty_picked, short_qty = v_short_qty,
        status = v_status, picked_by = p_picker_id, picked_at = NOW()
    WHERE id = p_task_id;

    -- Cek apakah semua task cluster selesai
    IF NOT EXISTS (
        SELECT 1 FROM cluster.picking_task
        WHERE cluster_id = v_task.cluster_id
          AND status NOT IN ('PICKED','SHORT_PICK','CANCELLED')
    ) THEN
        UPDATE cluster.header SET status = 'DONE', completed_at = NOW()
        WHERE id = v_task.cluster_id;
    END IF;

    RETURN jsonb_build_object('success', true, 'status', v_status, 'short_qty', v_short_qty);
EXCEPTION WHEN OTHERS THEN
    RETURN jsonb_build_object('success', false, 'error', SQLERRM);
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;

-- Cancel cluster + release semua allocation
CREATE OR REPLACE FUNCTION cluster.cancel(p_cluster_id UUID, p_reason TEXT DEFAULT NULL)
RETURNS JSONB AS $$
DECLARE
    v_cluster RECORD;
    v_source  RECORD;
BEGIN
    SELECT * INTO v_cluster FROM cluster.header WHERE id = p_cluster_id;
    IF NOT FOUND   THEN RETURN jsonb_build_object('success', false, 'error', 'Cluster tidak ditemukan'); END IF;
    IF v_cluster.status = 'DONE'      THEN RETURN jsonb_build_object('success', false, 'error', 'Cluster DONE tidak bisa dibatalkan'); END IF;
    IF v_cluster.status = 'CANCELLED' THEN RETURN jsonb_build_object('success', false, 'error', 'Cluster sudah CANCELLED'); END IF;

    -- Release semua allocation
    FOR v_source IN
        SELECT cpts.*
        FROM cluster.picking_task cpt
        JOIN cluster.picking_task_source cpts ON cpts.task_id = cpt.id
        WHERE cpt.cluster_id = p_cluster_id AND cpt.status IN ('OPEN','IN_PROGRESS')
    LOOP
        UPDATE inventory.stock
        SET qty_allocated = GREATEST(0, qty_allocated - v_source.qty_to_pick),
            -- qty_available otomatis terhitung dari qty_on_hand - qty_allocated
        WHERE item_id   = (SELECT item_id FROM cluster.picking_task WHERE id = v_source.task_id)
          AND lokasi_id = v_source.lokasi_id
          AND batch_no  = v_source.batch_no;
    END LOOP;

    -- Cancel tasks yang belum selesai
    UPDATE cluster.picking_task
    SET status = 'CANCELLED'
    WHERE cluster_id = p_cluster_id AND status IN ('OPEN','IN_PROGRESS');

    -- SO kembali ke RELEASED
    UPDATE outbound.so_header SET status = 'RELEASED'
    WHERE id IN (SELECT so_id FROM cluster.order WHERE cluster_id = p_cluster_id)
      AND status = 'PICKING';

    -- Update header
    UPDATE cluster.header
    SET status = 'CANCELLED', cancel_reason = p_reason, cancelled_at = NOW()
    WHERE id = p_cluster_id;

    RETURN jsonb_build_object('success', true);
EXCEPTION WHEN OTHERS THEN
    RETURN jsonb_build_object('success', false, 'error', SQLERRM);
END;
$$ LANGUAGE plpgsql SECURITY DEFINER;
