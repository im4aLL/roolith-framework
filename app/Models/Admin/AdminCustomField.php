<?php
namespace App\Models\Admin;

use App\Models\Model;
use stdClass;

/**
 * Admin model for custom field definitions.
 */
class AdminCustomField extends Model
{
    protected string $table = 'custom_fields';

    /**
     * Get all custom fields for page.
     *
     * @return array<int, stdClass>
     */
    public static function allPageFields(): array
    {
        return self::orm()->where('entity_type', 'page')->get();
    }

    /**
     * Get all custom fields for category.
     *
     * @return array<int, stdClass>
     */
    public static function allCategoryFields(): array
    {
        return self::orm()->where('entity_type', 'category')->get();
    }
}
