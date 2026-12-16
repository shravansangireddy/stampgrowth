<?php
namespace App\Models;

use App\Core\DB;

/** Customer model (thin data-access wrapper; business logic lives in Services). */
class Customer
{
    public static string $table = 'customers';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM customers WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM customers ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('customers', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('customers', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM customers WHERE id=?', [$id])->rowCount();
    }
}
