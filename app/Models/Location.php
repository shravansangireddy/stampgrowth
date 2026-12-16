<?php
namespace App\Models;

use App\Core\DB;

/** Location model (thin data-access wrapper; business logic lives in Services). */
class Location
{
    public static string $table = 'locations';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM locations WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM locations ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('locations', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('locations', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM locations WHERE id=?', [$id])->rowCount();
    }
}
