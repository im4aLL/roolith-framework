<?php
namespace App\Models\Admin;

use App\Models\Model;
use stdClass;

/**
 * Admin model for custom field values.
 */
class AdminCustomFieldValue extends Model
{
    protected string $table = 'custom_field_values';

    /**
     * Get all custom field values for an entity keyed by custom_field_id.
     *
     * @param int $entityId
     * @param string $entityType
     * @return array<int, stdClass>
     */
    public static function getByEntity(int $entityId, string $entityType): array
    {
        $rows = self::orm()
            ->where('entity_id', $entityId)
            ->where('entity_type', $entityType)
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->custom_field_id] = $row;
        }

        return $result;
    }
}
