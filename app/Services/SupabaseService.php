<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * SupabaseService — Multi-Schema Edition
 * ─────────────────────────────────────────────────────────────────────
 * Mendukung 5 schema: master | inbound | outbound | cluster | inventory
 *
 * Cara pakai:
 *   $this->sb->schema('master')->from('item')->select('*')->get();
 *   $this->sb->schema('inventory')->from('stock')->eq('item_id', $id)->get();
 *   $this->sb->schema('cluster')->rpc('generate_tasks', [...]);
 *
 * Default schema tetap 'public' jika tidak di-set.
 */
class SupabaseService
{
    protected string  $baseUrl;
    protected string  $anonKey;
    protected string  $currentSchema;
    protected ?string $jwtToken = null;

    protected string $table       = '';
    protected array  $queryParams = [];

    // Schema yang tersedia
    const SCHEMAS = ['public', 'master', 'inbound', 'outbound', 'cluster', 'inventory'];

    public function __construct()
    {
        $this->baseUrl       = rtrim(config('supabase.url'), '/') . '/rest/v1';
        $this->anonKey       = config('supabase.anon_key');
        $this->currentSchema = config('supabase.default_schema', 'public');
        $this->jwtToken      = Session::get('supabase_token');
    }

    // ─── SCHEMA SWITCHER ─────────────────────────────────────────────────────

    /**
     * Set schema aktif untuk request ini
     * Mengembalikan instance baru supaya thread-safe
     */
    public function schema(string $schema): static
    {
        if (!in_array($schema, self::SCHEMAS)) {
            throw new \InvalidArgumentException(
                "Schema '{$schema}' tidak valid. Pilihan: " . implode(', ', self::SCHEMAS)
            );
        }
        $clone                = clone $this;
        $clone->currentSchema = $schema;
        $clone->table         = '';
        $clone->queryParams   = [];
        return $clone;
    }

    // Shortcut per schema
    public function master():    static { return $this->schema('master'); }
    public function inbound():   static { return $this->schema('inbound'); }
    public function outbound():  static { return $this->schema('outbound'); }
    public function cluster():   static { return $this->schema('cluster'); }
    public function inventory(): static { return $this->schema('inventory'); }

    public function setToken(string $token): static
    {
        $this->jwtToken = $token;
        return $this;
    }

    protected function buildHeaders(array $extra = []): array
    {
        $authToken = $this->jwtToken ?? $this->anonKey;
        return array_merge([
            'apikey'          => $this->anonKey,
            'Authorization'   => 'Bearer ' . $authToken,
            'Content-Type'    => 'application/json',
            'Accept'          => 'application/json',
            'Accept-Profile'  => $this->currentSchema,
            'Content-Profile' => $this->currentSchema,
        ], $extra);
    }

    // ─── QUERY BUILDER ───────────────────────────────────────────────────────

    public function from(string $table): static
    {
        $this->table       = $table;
        $this->queryParams = [];
        return $this;
    }

    public function select(string $columns = '*'): static
    {
        $this->queryParams['select'] = $columns;
        return $this;
    }

    public function eq(string $col, mixed $val): static
    {
        $this->queryParams[$col] = 'eq.' . $val;
        return $this;
    }

    public function neq(string $col, mixed $val): static
    {
        $this->queryParams[$col] = 'neq.' . $val;
        return $this;
    }

    public function gt(string $col, mixed $val): static
    {
        $this->queryParams[$col] = 'gt.' . $val;
        return $this;
    }

    public function gte(string $col, mixed $val): static
    {
        $this->queryParams[$col] = 'gte.' . $val;
        return $this;
    }

    public function lt(string $col, mixed $val): static
    {
        $this->queryParams[$col] = 'lt.' . $val;
        return $this;
    }

    public function lte(string $col, mixed $val): static
    {
        $this->queryParams[$col] = 'lte.' . $val;
        return $this;
    }

    public function ilike(string $col, string $pattern): static
    {
        $this->queryParams[$col] = 'ilike.' . $pattern;
        return $this;
    }

    public function inFilter(string $col, array $values): static
    {
        if (empty($values)) return $this;
        $this->queryParams[$col] = 'in.(' . implode(',', $values) . ')';
        return $this;
    }

    public function is(string $col, mixed $val): static
    {
        $this->queryParams[$col] = 'is.' . ($val === null ? 'null' : ($val ? 'true' : 'false'));
        return $this;
    }

    public function order(string $col, string $dir = 'asc', bool $nullsFirst = false): static
    {
        $suffix = $nullsFirst ? '.nullsfirst' : '';
        $this->queryParams['order'] = $col . '.' . $dir . $suffix;
        return $this;
    }

    public function limit(int $count): static
    {
        $this->queryParams['limit'] = $count;
        return $this;
    }

    public function offset(int $start): static
    {
        $this->queryParams['offset'] = $start;
        return $this;
    }

    // ─── EXECUTORS ───────────────────────────────────────────────────────────

    public function get(): array
    {
        $response = Http::withHeaders($this->buildHeaders())
            ->get($this->url(), $this->queryParams);
        return $this->handle($response, []);
    }

    public function first(): ?array
    {
        $this->limit(1);
        $result = $this->get();
        return $result[0] ?? null;
    }

    public function insert(array $data): array
    {
        $response = Http::withHeaders($this->buildHeaders(['Prefer' => 'return=representation']))
            ->post($this->url(), $data);
        return $this->handle($response, []);
    }

    public function insertBatch(array $rows): array
    {
        if (empty($rows)) return [];
        $response = Http::withHeaders($this->buildHeaders(['Prefer' => 'return=representation']))
            ->post($this->url(), $rows);
        return $this->handle($response, []);
    }

    public function update(array $data): array
    {
        $response = Http::withHeaders($this->buildHeaders(['Prefer' => 'return=representation']))
            ->patch($this->url() . '?' . http_build_query($this->queryParams), $data);
        return $this->handle($response, []);
    }

    public function upsert(array $data, string $onConflict = 'id'): array
    {
        $response = Http::withHeaders($this->buildHeaders([
            'Prefer' => 'return=representation,resolution=merge-duplicates',
        ]))->post($this->url() . '?on_conflict=' . $onConflict, $data);
        return $this->handle($response, []);
    }

    public function delete(): bool
    {
        $response = Http::withHeaders($this->buildHeaders(['Prefer' => 'return=minimal']))
            ->delete($this->url() . '?' . http_build_query($this->queryParams));
        return $response->successful();
    }

    /**
     * RPC — panggil PostgreSQL function
     * Schema-aware: cluster.generate_tasks, inventory.check_replenishment_needs, dll
     */
    public function rpc(string $fn, array $params = []): mixed
    {
        $url = rtrim(config('supabase.url'), '/') . '/rest/v1/rpc/' . $fn;
        $response = Http::withHeaders($this->buildHeaders())->post($url, $params);
        return $this->handle($response, null);
    }

    public function paginate(int $page = 1, int $perPage = 20): array
    {
        $this->queryParams['limit']  = $perPage;
        $this->queryParams['offset'] = ($page - 1) * $perPage;

        $response = Http::withHeaders($this->buildHeaders(['Prefer' => 'count=exact']))
            ->get($this->url(), $this->queryParams);

        $cr    = $response->header('content-range');
        $total = $cr ? (int) (explode('/', $cr)[1] ?? 0) : 0;

        return [
            'data'         => $this->handle($response, []),
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => $perPage > 0 ? (int) ceil($total / $perPage) : 1,
        ];
    }

    protected function url(): string
    {
        return $this->baseUrl . '/' . $this->table;
    }

    protected function handle(Response $response, mixed $default): mixed
    {
        if ($response->successful()) {
            return $response->json() ?? $default;
        }

        $status  = $response->status();
        $message = $response->json('message') ?? $response->body();

        if ($status === 401) throw new \RuntimeException('Unauthorized: silakan login terlebih dahulu');
        if ($status === 403) throw new \RuntimeException('Forbidden: akses ditolak oleh RLS policy');
        if ($status === 404) throw new \RuntimeException('Not found: data tidak ditemukan');
        if ($status === 409) throw new \RuntimeException('Conflict: data duplikat — ' . $message);

        Log::error('Supabase Error', [
            'status'  => $status,
            'schema'  => $this->currentSchema,
            'table'   => $this->table,
            'message' => $message,
        ]);

        throw new \RuntimeException("Supabase [{$this->currentSchema}.{$this->table}] error [{$status}]: {$message}");
    }
}
