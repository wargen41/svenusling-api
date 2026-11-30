<?php
namespace App\Controllers;

use App\Config\Database;
use App\Utils\SuperUserRating;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class SeriesController
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Public: Get full series with all seasons
     */
    public function getSeries(Request $request, Response $response, array $args): Response
    {
        try {
            $seriesId = $args['id'] ?? null;
            $userRole = $request->getAttribute('user_role');

            if (!$seriesId || !is_numeric($seriesId)) {
                return $this->jsonResponse($response, ['error' => 'Invalid series ID'], 400);
            }

            // Get series
            $stmt = $this->db->prepare(
                'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                FROM movies WHERE id = ? AND type IN ("series", "miniseries")'
            );
            $stmt->execute([$seriesId]);
            $series = SuperUserRating::normalize($stmt->fetch());

            if (!$series) {
                return $this->jsonResponse($response, ['error' => 'Series not found'], 404);
            }
            // Check if series is hidden and user is not admin
            if ($series['hidden'] == 1 && $userRole !== 'admin') {
                return $this->jsonResponse($response, ['error' => 'Series not found'], 404);
            }

            // Get all seasons for this series
            $seasonSql = 'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                FROM movies WHERE series_id = ? AND type = "season"';
            if ($userRole !== 'admin') {
                $seasonSql .= ' AND hidden = 0';
            }
            $seasonSql .= ' ORDER BY sequence_number ASC';

            $stmt = $this->db->prepare($seasonSql);
            $stmt->execute([$seriesId]);
            $seasons = SuperUserRating::normalizeAll($stmt->fetchAll());

            // For each season, get episodes
            foreach ($seasons as &$season) {
                $episodeSql = 'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                    FROM movies WHERE season_id = ?';
                if ($userRole !== 'admin') {
                    $episodeSql .= ' AND hidden = 0';
                }
                $episodeSql .= ' ORDER BY sequence_number ASC';

                $stmt = $this->db->prepare($episodeSql);
                $stmt->execute([$season['id']]);
                $season['episodes'] = SuperUserRating::normalizeAll($stmt->fetchAll());
            }

            $series['seasons'] = $seasons;

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => $series
            ]);

        } catch (\Exception $e) {
            error_log('Error in getSeries: ' . $e->getMessage());
            return $this->jsonResponse($response, ['error' => 'Failed to fetch series'], 500);
        }
    }

    /**
     * Public: Get season with episodes
     */
    public function getSeason(Request $request, Response $response, array $args): Response
    {
        try {
            $seasonId = $args['id'] ?? null;
            $userRole = $request->getAttribute('user_role');

            if (!$seasonId || !is_numeric($seasonId)) {
                return $this->jsonResponse($response, ['error' => 'Invalid season ID'], 400);
            }

            // Get season
            $stmt = $this->db->prepare(
                'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                FROM movies WHERE id = ? AND type = "season"'
            );
            $stmt->execute([$seasonId]);
            $season = SuperUserRating::normalize($stmt->fetch());

            if (!$season) {
                return $this->jsonResponse($response, ['error' => 'Season not found'], 404);
            }
            // Check if season is hidden and user is not admin
            if ($season['hidden'] == 1 && $userRole !== 'admin') {
                return $this->jsonResponse($response, ['error' => 'Season not found'], 404);
            }

            // Get series info
            if ($season['series_id']) {
                $stmt = $this->db->prepare(
                    'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . ' FROM movies WHERE id = ?'
                );
                $stmt->execute([$season['series_id']]);
                $season['series'] = SuperUserRating::normalize($stmt->fetch());

                // If the parent series is hidden and user is not admin, we cannot show the season either
                if ($season['series']['hidden'] == 1 && $userRole !== 'admin') {
                    return $this->jsonResponse($response, ['error' => 'Season not found'], 404);
                }
            }

            // Get episodes with hidden filter
            $episodeSql = 'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                FROM movies WHERE season_id = ?';
            if ($userRole !== 'admin') {
                $episodeSql .= ' AND hidden = 0';
            }
            $episodeSql .= ' ORDER BY sequence_number ASC';

            $stmt = $this->db->prepare($episodeSql);
            $stmt->execute([$seasonId]);
            $season['episodes'] = SuperUserRating::normalizeAll($stmt->fetchAll());

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => $season
            ]);

        } catch (\Exception $e) {
            error_log('Error in getSeason: ' . $e->getMessage());
            return $this->jsonResponse($response, ['error' => 'Failed to fetch season'], 500);
        }
    }

    /**
     * Public: Get episode with season and series info
     */
    public function getEpisode(Request $request, Response $response, array $args): Response
    {
        try {
            $episodeId = $args['id'] ?? null;
            $userRole = $request->getAttribute('user_role');

            if (!$episodeId || !is_numeric($episodeId)) {
                return $this->jsonResponse($response, ['error' => 'Invalid episode ID'], 400);
            }

            // Get episode
            $stmt = $this->db->prepare(
                'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                FROM movies WHERE id = ? AND type = "episode"'
            );
            $stmt->execute([$episodeId]);
            $episode = SuperUserRating::normalize($stmt->fetch());

            if (!$episode) {
                return $this->jsonResponse($response, ['error' => 'Episode not found'], 404);
            }

            // Get season
            if ($episode['season_id']) {
                $stmt = $this->db->prepare(
                    'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                    FROM movies WHERE id = ? AND type = "season"'
                );
                $stmt->execute([$episode['season_id']]);
                $episode['season'] = SuperUserRating::normalize($stmt->fetch());

                // If the parent season is hidden and user is not admin, we cannot show the episode either
                if ($episode['season']['hidden'] == 1 && $userRole !== 'admin') {
                    return $this->jsonResponse($response, ['error' => 'Episode not found'], 404);
                }
            }

            // Get series info
            if ($episode['series_id']) {
                $stmt = $this->db->prepare(
                    'SELECT movies.*, ' . SuperUserRating::selectColumn('movies') . '
                    FROM movies WHERE id = ? AND type IN ("series", "miniseries")'
                );
                $stmt->execute([$episode['series_id']]);
                $episode['series'] = SuperUserRating::normalize($stmt->fetch());

                // If the parent series is hidden and user is not admin, we cannot show the episode either
                if ($episode['series']['hidden'] == 1 && $userRole !== 'admin') {
                    return $this->jsonResponse($response, ['error' => 'Episode not found'], 404);
                }
            }

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => $episode
            ]);

        } catch (\Exception $e) {
            error_log('Error in getSeason: ' . $e->getMessage());
            return $this->jsonResponse($response, ['error' => 'Failed to fetch season'], 500);
        }
    }

    private function jsonResponse(Response $response, $data, $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
