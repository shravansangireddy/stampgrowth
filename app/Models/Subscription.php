<?php
namespace App\Models;

use App\Core\DB;

/** Subscription model (thin data-access wrapper; business logic lives in Services). */
class Subscription
{
    public static string $table = 'subscriptions';

    public static function find(int $id): ?array
    {
        return DB::one('SELECT * FROM subscriptions WHERE id=?', [$id]);
    }

    public static function all(string $orderBy = 'id'): array
    {
        return DB::all('SELECT * FROM subscriptions ORDER BY ' . $orderBy);
    }

    public static function create(array $data): int
    {
        return DB::insert('subscriptions', $data);
    }

    public static function update(int $id, array $data): int
    {
        return DB::update('subscriptions', $data, 'id=?', [$id]);
    }

    public static function delete(int $id): int
    {
        return DB::query('DELETE FROM subscriptions WHERE id=?', [$id])->rowCount();
    }
}
