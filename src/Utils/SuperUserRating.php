<?php
namespace App\Utils;

final class SuperUserRating
{
    public static function selectColumn(string $movieAlias = 'm'): string
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $movieAlias)) {
            throw new \InvalidArgumentException('Invalid movie table alias');
        }

        $userId = (int) API['SUPER_USER_ID'];

        return "(SELECT r.rating FROM reviews r
            WHERE r.movie_id = {$movieAlias}.id AND r.user_id = {$userId}
            ORDER BY r.id DESC LIMIT 1) AS su_rating";
    }

    public static function normalize(array|false $movie): array|false
    {
        if ($movie === false) {
            return false;
        }

        if (array_key_exists('su_rating', $movie)) {
            if ($movie['su_rating'] === null) {
                unset($movie['su_rating']);
            } else {
                $movie['su_rating'] = (int) $movie['su_rating'];
            }
        }

        return $movie;
    }

    public static function normalizeAll(array $movies): array
    {
        return array_map([self::class, 'normalize'], $movies);
    }
}
