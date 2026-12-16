<?php
namespace App\Models;

use App\Core\DB;

/** User model (thin data-access wrapper; business logic lives in Services). */
class User
{
    public static string $table = 'users';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM users WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM users ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('users', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('users', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM users WHERE id=?', [$id])->rowCount();
    }
}
