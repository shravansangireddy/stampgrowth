<?php
namespace App\Models;

use App\Core\DB;

/** Card model (thin data-access wrapper; business logic lives in Services). */
class Card
{
    public static string $table = 'cards';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM cards WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM cards ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('cards', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('cards', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM cards WHERE id=?', [$id])->rowCount();
    }
}
