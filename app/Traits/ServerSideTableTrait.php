<?php

namespace App\Traits;

use CodeIgniter\Database\BaseBuilder;

/**
 * Reusable Query Trait untuk Server-Side Pagination, Sorting, & Multi-Filter.
 *
 * Mematuhi standar kontrak lintas sistem SIMRS-REG:
 * - Query params: page, per_page (maks 100), search, sort_by, sort_dir, serta multi-filter
 * - Anti-SQLi: sort_by divalidasi via whitelist, search/filter memakai bound parameter
 * - Envelope output: ['data' => [...], 'meta' => ['current_page', 'per_page', 'total_data', 'total_pages', 'has_next', 'has_prev']]
 */
trait ServerSideTableTrait
{
    /**
     * Eksekusi query ber-pagination, sorting, pencarian, dan multi-filter.
     *
     * @param BaseBuilder          $builder        Query builder dasar (sudah termasuk select & join)
     * @param array<string, mixed> $params         Query parameters dari request (?page=...&search=...)
     * @param list<string>         $searchableCols Daftar kolom teks yang boleh dicari
     * @param array<string, string> $sortableCols  Peta whitelist ['param_name' => 'table.column_name']
     * @param array<string, array<string, mixed>> $filterConfig Konfigurasi filter:
     *        Contoh:
     *        [
     *          'status' => ['column' => 'poliklinik.status_aktif', 'type' => 'bool'],
     *          'zona_layanan' => ['column' => 'poliklinik.zona_layanan', 'type' => 'int'],
     *          'poli_id' => ['column' => 'dokter.poliklinik_id', 'type' => 'int'],
     *          'jenis_penjamin' => ['column' => 'penjamin.jenis_penjamin', 'type' => 'string'],
     *        ]
     * @param string               $defaultSort    Kunci sort default (harus ada di $sortableCols atau kolom valid)
     * @param string               $defaultDir     Arah sort default ('asc' atau 'desc')
     * @param string|null          $dateColumn     Nama kolom tanggal/timestamp untuk filter tgl_mulai & tgl_selesai
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    protected function paginateQuery(
        BaseBuilder $builder,
        array $params,
        array $searchableCols,
        array $sortableCols,
        array $filterConfig = [],
        string $defaultSort = 'id',
        string $defaultDir = 'desc',
        ?string $dateColumn = null
    ): array {
        // 1. Sanitasi pagination (per_page dibatasi 1..100 anti-DoS)
        $page    = max(1, (int) ($params['page'] ?? 1));
        $perPage = (int) ($params['per_page'] ?? 20);
        if ($perPage < 1) {
            $perPage = 20;
        } elseif ($perPage > 100) {
            $perPage = 100;
        }

        // 2. Pencarian teks berparameter (ILIKE di PostgreSQL lewat insensitiveSearch = true)
        $search = isset($params['search']) ? trim((string) $params['search']) : '';
        if ($search !== '' && $searchableCols !== []) {
            $builder->groupStart();
            foreach ($searchableCols as $index => $col) {
                $prefixedCol = $this->resolvePrefixedColumn($builder, $col);
                if ($index === 0) {
                    $builder->like($prefixedCol, $search, 'both', null, true);
                } else {
                    $builder->orLike($prefixedCol, $search, 'both', null, true);
                }
            }
            $builder->groupEnd();
        }

        // 3. Multi-filter terikat parameter
        foreach ($filterConfig as $paramKey => $cfg) {
            if (! array_key_exists($paramKey, $params)) {
                continue;
            }
            $rawVal = $params[$paramKey];
            if ($rawVal === null || $rawVal === '') {
                continue;
            }

            $column = $cfg['column'];
            $type   = $cfg['type'] ?? 'string';

            if ($type === 'bool') {
                $boolVal = $this->parseFilterBool($rawVal);
                if ($boolVal !== null) {
                    $builder->where($column, $boolVal);
                }
            } elseif ($type === 'int') {
                if (is_numeric($rawVal)) {
                    $builder->where($column, (int) $rawVal);
                }
            } else {
                $builder->where($column, trim((string) $rawVal));
            }
        }

        // 4. Filter rentang tanggal opsional (tgl_mulai & tgl_selesai)
        if ($dateColumn !== null) {
            $tglMulai   = isset($params['tgl_mulai']) ? trim((string) $params['tgl_mulai']) : '';
            $tglSelesai = isset($params['tgl_selesai']) ? trim((string) $params['tgl_selesai']) : '';

            if ($tglMulai !== '' && $this->isValidIsoDate($tglMulai)) {
                $builder->where($dateColumn . ' >=', $tglMulai . ' 00:00:00');
            }
            if ($tglSelesai !== '' && $this->isValidIsoDate($tglSelesai)) {
                $builder->where($dateColumn . ' <=', $tglSelesai . ' 23:59:59');
            }
        }

        // 5. Hitung total baris sebelum limit/offset (pertahankan klausa where/join)
        $totalData  = (int) $builder->countAllResults(false);
        $totalPages = $totalData > 0 ? (int) ceil($totalData / $perPage) : 1;
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        // 6. Sorting aman via whitelist array (anti-SQLi pada ORDER BY)
        $requestedSort = isset($params['sort_by']) ? trim((string) $params['sort_by']) : $defaultSort;
        $sortColumn    = $sortableCols[$requestedSort] ?? ($sortableCols[$defaultSort] ?? reset($sortableCols));

        $requestedDir = strtolower(trim((string) ($params['sort_dir'] ?? $defaultDir)));
        $sortDir      = in_array($requestedDir, ['asc', 'desc'], true) ? strtoupper($requestedDir) : 'DESC';

        if (is_string($sortColumn) && $sortColumn !== '') {
            $builder->orderBy($sortColumn, $sortDir);
        }

        // 7. Ambil slice halaman
        $rows = $builder->limit($perPage, $offset)->get()->getResultArray();

        return [
            'data' => $rows,
            'meta' => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total_data'   => $totalData,
                'total_pages'  => $totalPages,
                'has_next'     => $page < $totalPages,
                'has_prev'     => $page > 1,
            ],
        ];
    }

    /**
     * Normalisasi nilai boolean dari parameter query maupun output PostgreSQL ('t'/'f').
     */
    protected function parseFilterBool(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        $str = strtolower(trim((string) $value));
        if (in_array($str, ['t', 'true', '1', 'yes', 'on', 'aktif'], true)) {
            return true;
        }
        if (in_array($str, ['f', 'false', '0', 'no', 'off', 'nonaktif'], true)) {
            return false;
        }

        return null;
    }

    /**
     * Normalisasi kolom boolean PostgreSQL ('t'/'f'/1/0/true/false) menjadi PHP bool.
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string>               $boolCols
     *
     * @return list<array<string, mixed>>
     */
    protected function normalizeBooleans(array $rows, array $boolCols): array
    {
        foreach ($rows as &$row) {
            foreach ($boolCols as $col) {
                if (array_key_exists($col, $row)) {
                    $parsed    = $this->parseFilterBool($row[$col]);
                    $row[$col] = $parsed ?? false;
                }
            }
        }
        unset($row);

        return $rows;
    }

    private function resolvePrefixedColumn(BaseBuilder $builder, string $column): string
    {
        $prefix = $builder->db()->DBPrefix;
        if ($prefix !== '' && str_contains($column, '.')) {
            [$table, $col] = explode('.', $column, 2);
            if (! str_starts_with($table, $prefix)) {
                return $prefix . $table . '.' . $col;
            }
        }

        return $column;
    }

    private function isValidIsoDate(string $date): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
    }
}
