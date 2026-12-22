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
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields = [
        'config_key',
        'config_group',
        'config_label',
        'config_value',
        'value_type',
        'deskripsi',
        'is_editable',
        'updated_by',
    ];

    /**
     * @param array<string, mixed> $params
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|bool>}
     */
    public function getPaginatedList(array $params): array
    {
        $builder = $this->db->table('system_configs')
            ->select('system_configs.*, users.username AS updated_by_username')
            ->join('users', 'users.id = system_configs.updated_by', 'left');

        $result = $this->paginateQuery(
            $builder,
            $params,
            ['system_configs.config_key', 'system_configs.config_label', 'system_configs.config_value', 'system_configs.deskripsi'],
            [
                'id'           => 'system_configs.id',
                'config_key'   => 'system_configs.config_key',
                'config_group' => 'system_configs.config_group',
                'config_label' => 'system_configs.config_label',
                'updated_at'   => 'system_configs.updated_at',
            ],
            [
                'config_group' => ['column' => 'system_configs.config_group', 'type' => 'string'],
                'is_editable'  => ['column' => 'system_configs.is_editable', 'type' => 'bool'],
            ],
            'config_group',
            'asc',
            'system_configs.updated_at'
        );

        $result['data'] = $this->normalizeBooleans($result['data'], ['is_editable']);

        return $result;
    }

    public function getValue(string $key, ?string $default = null): ?string
    {
        $row = $this->where('config_key', $key)->first();

        return $row ? ($row['config_value'] ?? $default) : $default;
    }
}
