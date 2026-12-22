<?php

namespace App\Models;

use App\Traits\ServerSideTableTrait;
use CodeIgniter\Model;

class SystemConfigModel extends Model
{
    use ServerSideTableTrait;

    protected $table         = 'system_configs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'updated_by',
        'config_key',
        'config_value',
        'kategori',
        'updated_at',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('system_configs')
            ->select('system_configs.*, system_configs.kategori AS config_group, users.username AS updated_by_username')
            ->join('users', 'users.id = system_configs.updated_by', 'left');

        return $this->paginateQuery(
            $builder,
            $params,
            ['system_configs.config_key', 'system_configs.config_value', 'system_configs.kategori'],
            [
                'id'           => 'system_configs.id',
                'config_key'   => 'system_configs.config_key',
                'kategori'     => 'system_configs.kategori',
                'config_group' => 'system_configs.kategori',
                'updated_at'   => 'system_configs.updated_at',
            ],
            [
                'kategori'     => ['column' => 'system_configs.kategori', 'type' => 'string'],
                'config_group' => ['column' => 'system_configs.kategori', 'type' => 'string'],
            ],
            'kategori',
            'asc',
            'system_configs.updated_at'
        );
    }

    public function getValue(string $key, ?string $default = null): ?string
    {
        $row = $this->where('config_key', $key)->first();

        return $row ? ($row['config_value'] ?? $default) : $default;
    }
}
