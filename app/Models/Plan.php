<?php
namespace App\Models;

use App\Core\DB;

/** Plan model (thin data-access wrapper; business logic lives in Services). */
class Plan
{
    public static string $table = 'plans';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM plans WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM plans ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('plans', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('plans', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM plans WHERE id=?', [$id])->rowCount();
    }
}
