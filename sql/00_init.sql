-- =============================================================================
-- 00_INIT.SQL — WMS Multi-Schema Setup
-- Jalankan PERTAMA sebelum semua SQL lain
-- =============================================================================

-- Extension UUID
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

-- =============================================================================
-- Buat semua schema
-- =============================================================================
CREATE SCHEMA IF NOT EXISTS master;
CREATE SCHEMA IF NOT EXISTS inbound;
CREATE SCHEMA IF NOT EXISTS outbound;
CREATE SCHEMA IF NOT EXISTS cluster;
CREATE SCHEMA IF NOT EXISTS inventory;

-- =============================================================================
-- Grant akses schema ke role anon dan authenticated (Supabase)
-- Supaya bisa diakses via REST API dengan ANON_KEY + JWT
-- =============================================================================
GRANT USAGE ON SCHEMA master    TO anon, authenticated;
GRANT USAGE ON SCHEMA inbound   TO anon, authenticated;
GRANT USAGE ON SCHEMA outbound  TO anon, authenticated;
GRANT USAGE ON SCHEMA cluster   TO anon, authenticated;
GRANT USAGE ON SCHEMA inventory TO anon, authenticated;

-- Default privileges — tabel yang dibuat di schema ini otomatis bisa diakses
ALTER DEFAULT PRIVILEGES IN SCHEMA master
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO authenticated;
ALTER DEFAULT PRIVILEGES IN SCHEMA master
    GRANT SELECT ON TABLES TO anon;

ALTER DEFAULT PRIVILEGES IN SCHEMA inbound
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO authenticated;
ALTER DEFAULT PRIVILEGES IN SCHEMA inbound
    GRANT SELECT ON TABLES TO anon;

ALTER DEFAULT PRIVILEGES IN SCHEMA outbound
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO authenticated;
ALTER DEFAULT PRIVILEGES IN SCHEMA outbound
    GRANT SELECT ON TABLES TO anon;

ALTER DEFAULT PRIVILEGES IN SCHEMA cluster
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO authenticated;
ALTER DEFAULT PRIVILEGES IN SCHEMA cluster
    GRANT SELECT ON TABLES TO anon;

ALTER DEFAULT PRIVILEGES IN SCHEMA inventory
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO authenticated;
ALTER DEFAULT PRIVILEGES IN SCHEMA inventory
    GRANT SELECT ON TABLES TO anon;

-- Expose semua schema ke PostgREST (Supabase REST API)
-- Tambahkan di: Supabase Dashboard → Settings → API → Extra search path
-- Atau jalankan query ini:
-- ALTER ROLE authenticator SET search_path TO public, master, inbound, outbound, cluster, inventory;

-- =============================================================================
-- Helper functions (dibuat di public schema agar bisa dipanggil dari mana saja)
-- =============================================================================

-- Cek apakah user sudah login
CREATE OR REPLACE FUNCTION public.is_authenticated()
RETURNS BOOLEAN AS $$
  SELECT auth.uid() IS NOT NULL;
$$ LANGUAGE sql SECURITY DEFINER STABLE;

-- Ambil role user yang sedang login
CREATE OR REPLACE FUNCTION public.get_my_role()
RETURNS TEXT AS $$
  SELECT role FROM master.users
  WHERE auth_id = auth.uid()
  LIMIT 1;
$$ LANGUAGE sql SECURITY DEFINER STABLE;

-- Cek apakah ADMIN atau SUPERVISOR
CREATE OR REPLACE FUNCTION public.is_admin_or_supervisor()
RETURNS BOOLEAN AS $$
  SELECT public.get_my_role() IN ('ADMIN', 'SUPERVISOR');
$$ LANGUAGE sql SECURITY DEFINER STABLE;

-- Update timestamp trigger function
CREATE OR REPLACE FUNCTION public.set_updated_at()
RETURNS TRIGGER AS $$
BEGIN NEW.updated_at = NOW(); RETURN NEW; END;
$$ LANGUAGE plpgsql;
