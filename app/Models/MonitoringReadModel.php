<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use Config\Database;

/**
 * Read-Only Query Model untuk Dashboard Admin Monitoring:
 * - AUDIT_LOGS (diff data_lama vs data_baru)
 * - BRIDGING_LOGS (filter status PENDING/FAILED/EXHAUSTED + pemicu Retry Dev 1)
 */
class MonitoringReadModel
{
    use ServerSideTableTrait;

    private \CodeIgniter\Database\BaseConnection $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getAuditLogs(array $params): array
    {
        if (! $this->db->tableExists('audit_logs')) {
            return $this->emptyEnvelope($params, 'Tabel audit_logs (Subsistem A / Dev 1) belum tersedia.');
        }

        $builder = $this->db->table('audit_logs')
            ->select('audit_logs.*, users.username, users.nama_lengkap')
            ->join('users', 'users.id = audit_logs.user_id', 'left');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['audit_logs.aksi', 'audit_logs.nama_tabel', 'audit_logs.ip_address', 'users.username'],
            [
                'id'         => 'audit_logs.id',
                'aksi'       => 'audit_logs.aksi',
                'nama_tabel' => 'audit_logs.nama_tabel',
                'created_at' => 'audit_logs.created_at',
            ],
            [
                'aksi'       => ['column' => 'audit_logs.aksi', 'type' => 'string'],
                'nama_tabel' => ['column' => 'audit_logs.nama_tabel', 'type' => 'string'],
                'user_id'    => ['column' => 'audit_logs.user_id', 'type' => 'int'],
            ],
            'created_at',
            'desc',
            'audit_logs.created_at'
        );

        foreach ($res['data'] as &$row) {
            $oldArr = is_string($row['data_lama'] ?? null) ? json_decode($row['data_lama'], true) : ($row['data_lama'] ?? []);
            $newArr = is_string($row['data_baru'] ?? null) ? json_decode($row['data_baru'], true) : ($row['data_baru'] ?? []);
            $oldArr = is_array($oldArr) ? $oldArr : [];
            $newArr = is_array($newArr) ? $newArr : [];

            $row['data_lama_obj'] = $oldArr;
            $row['data_baru_obj'] = $newArr;
            $row['diff_items']    = $this->computeJsonDiff($oldArr, $newArr);
        }
        unset($row);

        $res['table_ready'] = true;

        return $res;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function getBridgingLogs(array $params): array
    {
        if (! $this->db->tableExists('bridging_logs')) {
            return $this->emptyEnvelope($params, 'Tabel bridging_logs (Subsistem A / Dev 1) belum tersedia.');
        }

        $builder = $this->db->table('bridging_logs');

        $res = $this->paginateQuery(
            $builder,
            $params,
            ['bridging_logs.service_name', 'bridging_logs.endpoint', 'bridging_logs.error_message', 'bridging_logs.kode_booking'],
            [
                'id'           => 'bridging_logs.id',
                'service_name' => 'bridging_logs.service_name',
                'status_retry' => 'bridging_logs.status_retry',
                'retry_count'  => 'bridging_logs.retry_count',
                'created_at'   => 'bridging_logs.created_at',
            ],
            [
                'status'       => ['column' => 'bridging_logs.status_retry', 'type' => 'string'],
                'service_name' => ['column' => 'bridging_logs.service_name', 'type' => 'string'],
            ],
            'created_at',
            'desc',
            'bridging_logs.created_at'
        );

        $res['table_ready'] = true;

        return $res;
    }

    /**
     * Hitung perbedaan field antara data_lama dan data_baru.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     *
     * @return list<array{field: string, old: mixed, new: mixed, changed: bool}>
     */
    public function computeJsonDiff(array $old, array $new): array
    {
        $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
        sort($keys);

        $diff = [];
        foreach ($keys as $k) {
            $oldVal  = $old[$k] ?? null;
            $newVal  = $new[$k] ?? null;
            $changed = $oldVal !== $newVal;
            $diff[]  = [
                'field'   => (string) $k,
                'old'     => $oldVal,
                'new'     => $newVal,
                'changed' => $changed,
            ];
        }

        return $diff;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function emptyEnvelope(array $params, string $message): array
    {
        $perPage = max(1, min(100, (int) ($params['per_page'] ?? 20)));

        return [
            'table_ready' => false,
            'notice'      => $message,
            'data'        => [],
            'meta'        => [
                'current_page' => 1,
                'per_page'     => $perPage,
                'total_data'   => 0,
                'total_pages'  => 1,
                'has_next'     => false,
                'has_prev'     => false,
            ],
        ];
    }
}
