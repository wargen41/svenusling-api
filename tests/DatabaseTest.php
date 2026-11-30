<?php

namespace Tests;

use App\Config\Database;
use PDOException;
use PHPUnit\Framework\TestCase;

class DatabaseTest extends TestCase
{
    private static Database $database;

    public static function setUpBeforeClass(): void
    {
        self::$database = Database::getInstance();
        self::$database->initializeTables();
    }

    public function testInitializationCreatesCoreTables(): void
    {
        $tables = self::$database->getConnection()->query(
            "SELECT name FROM sqlite_master WHERE type = 'table'"
        )->fetchAll(\PDO::FETCH_COLUMN);

        foreach (['movies', 'genres', 'media', 'users', 'reviews'] as $table) {
            self::assertContains($table, $tables);
        }
    }

    public function testForeignKeyConstraintsAreEnabled(): void
    {
        $enabled = self::$database->getConnection()
            ->query('PRAGMA foreign_keys')
            ->fetchColumn();

        self::assertSame(1, (int) $enabled);
    }

    public function testForeignKeyConstraintsRejectInvalidReferences(): void
    {
        $this->expectException(PDOException::class);

        self::$database->getConnection()->exec(
            'INSERT INTO movies_genres (movie_id, genre_id) VALUES (999, 999)'
        );
    }

    public function testInitializationCanBeRepeated(): void
    {
        $connection = self::$database->getConnection();
        $tableCountBefore = $connection
            ->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")
            ->fetchColumn();

        self::$database->initializeTables();

        $tableCountAfter = $connection
            ->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")
            ->fetchColumn();

        self::assertSame((int) $tableCountBefore, (int) $tableCountAfter);
    }

    public function testInitializationCreatesReviewLookupIndex(): void
    {
        $connection = self::$database->getConnection();
        $connection->exec('DROP INDEX IF EXISTS idx_reviews_movie_user');

        self::$database->initializeTables();

        $indexes = $connection
            ->query("PRAGMA index_list('reviews')")
            ->fetchAll(\PDO::FETCH_COLUMN, 1);

        self::assertContains('idx_reviews_movie_user', $indexes);
    }

    public function testSuperUserRatingLookupUsesReviewIndex(): void
    {
        $queryPlan = self::$database->getConnection()->query(
            'EXPLAIN QUERY PLAN
            SELECT (
                SELECT r.rating FROM reviews r
                WHERE r.movie_id = movies.id AND r.user_id = 1
                ORDER BY r.id DESC LIMIT 1
            ) AS su_rating
            FROM movies'
        )->fetchAll(\PDO::FETCH_COLUMN, 3);

        self::assertStringContainsString('idx_reviews_movie_user', implode(' ', $queryPlan));
    }
}
