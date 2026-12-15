<?php
namespace App\Models\Admin;

use App\Models\Model;
use App\Utils\Util;

class AdminModule extends Model
{
    protected string $table = "modules";

    /**
     * Get all unique groups
     *
     * @return array<int, string>
     */
    public static function getAllGroups(): array
    {
        $groups = [];
        $data = self::raw()
            ->query("SELECT DISTINCT(`group_name`) FROM `" . self::tableName() . "`")
            ->get();

        foreach ($data as $row) {
            $groups[] = $row->group_name;
        }

        return Util::compact($groups);
    }

    /**
     * Search for modules by title.
     *
     * @param string $title The title to search for.
     * @return array<int|string, mixed> An array of modules that match the title.
     */
    public static function searchByTitle(string $title): array
    {
        return self::orm()
            ->select([
                "field" => ["id", "title"],
                "condition" => "WHERE title LIKE '$title%'",
                "limit" => "5",
                "orderBy" => "title",
            ])
            ->get();
    }
}
