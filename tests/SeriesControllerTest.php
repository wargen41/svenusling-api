<?php

namespace Tests;

use App\Config\Database;
use App\Controllers\SeriesController;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

class SeriesControllerTest extends TestCase
{
    private SeriesController $controller;

    /** @var int[] */
    private array $movieIds = [];

    public static function setUpBeforeClass(): void
    {
        Database::getInstance()->initializeTables();
    }

    protected function setUp(): void
    {
        $this->controller = new SeriesController();
        $this->movieIds = [];
    }

    protected function tearDown(): void
    {
        $connection = Database::getInstance()->getConnection();

        foreach ($this->movieIds as $movieId) {
            $connection->prepare('DELETE FROM reviews WHERE movie_id = ?')->execute([$movieId]);
        }
        foreach (array_reverse($this->movieIds) as $movieId) {
            $connection->prepare('DELETE FROM movies WHERE id = ?')->execute([$movieId]);
        }
    }

    public function testGetSeriesIncludesSuperUserRatingOnNestedEpisodes(): void
    {
        $connection = Database::getInstance()->getConnection();
        $seriesId = $this->insertMovie('Rated Series', 'series');
        $seasonId = $this->insertMovie('Season One', 'season', $seriesId);
        $episodeId = $this->insertMovie('Rated Episode', 'episode', $seriesId, $seasonId);

        $userId = (int) API['SUPER_USER_ID'];
        $user = $connection->prepare(
            'INSERT OR IGNORE INTO users (id, username, email, password_hash) VALUES (?, ?, ?, ?)'
        );
        $user->execute([$userId, 'super-user', 'super-user@example.test', 'test-hash']);
        $review = $connection->prepare(
            'INSERT INTO reviews (movie_id, user_id, rating, comment) VALUES (?, ?, ?, ?)'
        );
        $review->execute([$episodeId, $userId, 93, 'Test review']);

        $request = (new ServerRequestFactory())->createServerRequest('GET', '/series/' . $seriesId);
        $response = $this->controller->getSeries($request, new Response(), ['id' => (string) $seriesId]);
        $payload = $this->decodeJson($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertArrayNotHasKey('su_rating', $payload['data']);
        self::assertArrayNotHasKey('su_rating', $payload['data']['seasons'][0]);
        self::assertSame(93, $payload['data']['seasons'][0]['episodes'][0]['su_rating']);
    }

    private function insertMovie(
        string $title,
        string $type,
        ?int $seriesId = null,
        ?int $seasonId = null
    ): int {
        $connection = Database::getInstance()->getConnection();
        $statement = $connection->prepare(
            'INSERT INTO movies (hidden, title, sorting_title, type, series_id, season_id)
            VALUES (0, ?, ?, ?, ?, ?)'
        );
        $statement->execute([$title, $title, $type, $seriesId, $seasonId]);

        $movieId = (int) $connection->lastInsertId();
        $this->movieIds[] = $movieId;

        return $movieId;
    }

    private function decodeJson(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
