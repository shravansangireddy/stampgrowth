<?php
namespace App\Models;

use App\Core\DB;

/** Program model (thin data-access wrapper; business logic lives in Services). */
class Program
{
    public static string $table = 'loyalty_programs';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM loyalty_programs WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM loyalty_programs ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('loyalty_programs', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('loyalty_programs', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM loyalty_programs WHERE id=?', [$id])->rowCount();
    }
}
