<?php
namespace App\Models;

use App\Core\DB;

/** Business model (thin data-access wrapper; business logic lives in Services). */
class Business
{
    public static string $table = 'businesses';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM businesses WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM businesses ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('businesses', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('businesses', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM businesses WHERE id=?', [$id])->rowCount();
    }
}
