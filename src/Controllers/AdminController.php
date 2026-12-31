<?php
namespace App\Controllers;

use App\Utils\AdminReturnTo;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

class AdminController
{
    private $view;

    public function __construct()
    {
        // You'll need to inject Twig, or access it from the app
    }

    /**
     * Show login page
     */
    public function loginPage(Request $request, Response $response): Response
    {
        // Render login template
        return Twig::fromRequest($request)->render(
            $response,
            'admin/login.html.twig',
            [
                'return_to' => AdminReturnTo::sanitize(
                    $request->getQueryParams()['return_to'] ?? null
                ) ?? '/admin',
                'pageTitle' => 'Logga in'
            ]
        );
    }

    /**
     * Handle login form submission
     */
    public function handleLogin(Request $request, Response $response): Response
    {
        $data = $request->getParsedBody();
        $data = is_array($data) ? $data : [];
        $returnTo = AdminReturnTo::sanitize($data['return_to'] ?? null) ?? '/admin';

        if (empty($data['email']) || empty($data['password'])) {
            return Twig::fromRequest($request)->render(
                $response,
                'admin/login.html.twig',
                [
                    'error' => 'Både e-post och lösen måste vara ifyllda',
                    'return_to' => $returnTo,
                    'pageTitle' => 'Logga in'
                ]
            );
        }

        try {
            // Call your API login endpoint
            $loginResponse = $this->callApiLogin($data['email'], $data['password']);

            if (isset($loginResponse['token']) && isset($loginResponse['user'])) {
                // Store token in session
                session_start();
                $_SESSION['jwt_token'] = $loginResponse['token'];
                $_SESSION['user'] = $loginResponse['user'];

                $response = $response->withStatus(302)->withHeader('Location', $returnTo);
                return $response;
            } else {
                return Twig::fromRequest($request)->render(
                    $response,
                    'admin/login.html.twig',
                    [
                        'error' => 'Felaktiga inloggningsuppgifter',
                        'return_to' => $returnTo,
                        'pageTitle' => 'Logga in'
                    ]
                );
            }
        } catch (\Exception $e) {
            return Twig::fromRequest($request)->render(
                $response,
                'admin/login.html.twig',
                [
                    'error' => 'Inloggning misslyckades: ' . $e->getMessage(),
                    'return_to' => $returnTo,
                    'pageTitle' => 'Logga in'
                ]
            );
        }
    }

    public function sessionInfo(Request $request, Response $response): Response
    {
        $draftSavedKey = $_SESSION['draft_succeeded_key'] ?? null;
        unset($_SESSION['draft_succeeded_key']);

        return $this->jsonResponse($response, [
            'userId' => (string) $request->getAttribute('user_id'),
            'expiresAt' => (int) $request->getAttribute('session_expires_at'),
            'draftSavedKey' => $draftSavedKey,
        ])->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Dashboard page (protected)
     */
    public function dashboard(Request $request, Response $response): Response
    {
        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        $params = $request->getQueryParams();

        $hiddenMovies = $this->callApiGet("/movies/hidden?details=userreviews&limit=-1", $token);
        $latestPublished = $this->callApiGet("/movies/latest?details=userreviews", $token);

        return Twig::fromRequest($request)->render(
            $response,
            'admin/dashboard.html.twig',
            [
                'user' => $user,
                'params' => $params,
                'hidden_movies' => $hiddenMovies['data'] ?? [],
                'latest_movies' => $latestPublished['data'] ?? [],
                'message' => $message,
                'message_type' => $messageType,
                'pageTitle' => 'Start',
            ]
        );
    }

    /**
     * Logout
     */
    public function logout(Request $request, Response $response): Response
    {
        // Session is already started by AdminAuthMiddleware

        // Unset all session variables
        $_SESSION = [];

        // Destroy the session
        session_destroy();

        // Clear the session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                      '',
                      time() - 42000,
                      $params["path"],
                      $params["domain"],
                      $params["secure"],
                      $params["httponly"]
            );
        }

        error_log('User logged out, session destroyed');

        $response = $response->withStatus(302)->withHeader('Location', '/admin/login');
        return $response;
    }

    /**
     * Call your API login endpoint
     */
    private function callApiLogin($email, $password)
    {
        error_log('callApiLogin called with email: ' . $email);

        $apiUrl = API['ADMIN_BASE_URL'] . '/auth/login';
        error_log('API URL: ' . $apiUrl);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'email' => $email,
                'password' => $password
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json'
            ],
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => true
        ]);

        $result = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        error_log('cURL errno: ' . curl_errno($ch));
        error_log('HTTP code: ' . $httpCode);

        if ($curlError) {
            error_log('cURL error: ' . $curlError);
            throw new \Exception('API connection failed: ' . $curlError);
        }

        $response = json_decode($result, true);

        if ($response === null) {
            error_log('JSON decode error: ' . json_last_error_msg());
            throw new \Exception('Invalid API response: ' . $result);
        }

        if (!isset($response['success']) || !$response['success']) {
            $errorMsg = $response['error'] ?? 'Login failed';
            error_log('Login failed. Error: ' . $errorMsg);
            throw new \Exception($errorMsg);
        }

        error_log('Login successful');
        return $response;
    }

    /**
     * Handle add genre form submission
     */
    public function handleAddGenre(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();

        try {
            $this->callApiPost('/genres', [
                'sv' => $data['sv'] ?? null,
                'en' => $data['en'] ?? null,
                'common' => isset($data['common']) ? 1 : 0
            ], $token);

            $_SESSION['message'] = 'Genre "' . $data['sv'] . '" tillagd';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Error adding genre: ' . $e->getMessage();
            $_SESSION['message_type'] = 'error';
        }

        // Redirect back to genres page
        $response = $response->withStatus(302)->withHeader('Location', '/admin/genres');
        return $response;
    }

    /**
     * Handle update genre form submission
     */
    public function handleUpdateGenre(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $genreId = $data['genre_id'] ?? null;

        if (!$genreId) {
            $_SESSION['message'] = 'Error: Genre ID missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiPut('/genres/' . $genreId, [
                    'sv' => $data['sv'] ?? null,
                    'en' => $data['en'] ?? null,
                    'common' => isset($data['common']) ? 1 : 0
                ], $token);

                $_SESSION['message'] = 'Genre "' . $data['sv'] . '" uppdaterades';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error updating genre: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
            }
        }

        // Redirect back to genres page
        $response = $response->withStatus(302)->withHeader('Location', '/admin/genres');
        return $response;
    }

    /**
     * Handle delete genre form submission
     */
    public function handleDeleteGenre(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $genreId = $data['genre_id'] ?? null;

        if (!$genreId) {
            $_SESSION['message'] = 'Error: Genre ID missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiDelete('/genres/' . $genreId, $token);

                $_SESSION['message'] = 'Genre raderad';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error deleting genre: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
            }
        }

        // Redirect back to genres page
        $response = $response->withStatus(302)->withHeader('Location', '/admin/genres');
        return $response;
    }

    /**
     * Genres page (protected)
     */
    public function genresPage(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            // Fetch all genres from API
            $genres = $this->callApiGet('/genres', $token);

            return Twig::fromRequest($request)->render(
                $response,
                'admin/genres.html.twig',
                [
                    'user' => $user,
                    'genres' => $genres['data'] ?? [],
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => 'Genrer'
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in genresPage: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/genres.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load genres: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'genres' => [],
                    'pageTitle' => 'Genrer'
                ]
            );
        }
    }

    /**
     * Handle add person form submission
     */
    public function handleAddPerson(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();

        try {
            $this->callApiPost('/persons', [
                'name' => $data['name'] ?? null,
                'category' => $data['category'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'death_date' => $data['death_date'] ?? null,
            ], $token);

            $_SESSION['message'] = '"' . $data['name'] . '" tillagd';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Error adding person: ' . $e->getMessage();
            $_SESSION['message_type'] = 'error';
        }

        // Redirect back to persons page
        $response = $response->withStatus(302)->withHeader('Location', '/admin/persons');
        return $response;
    }

    /**
     * Handle update person form submission
     */
    public function handleUpdatePerson(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $personId = $data['person_id'] ?? null;

        if (!$personId) {
            $_SESSION['message'] = 'Error: Person ID missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiPut('/persons/' . $personId, [
                    'name' => $data['name'] ?? null,
                    'category' => $data['category'] ?? null,
                    'birth_date' => $data['birth_date'] ?? null,
                    'death_date' => $data['death_date'] ?? null,
                ], $token);

                $_SESSION['message'] = '"' . $data['name'] . '" uppdaterades';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error updating person: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
            }
        }

        // Redirect back to persons page
        $query = isset($_SESSION['persons_query']) ? '?' . $_SESSION['persons_query'] : '';
        $response = $response->withStatus(302)->withHeader('Location', '/admin/persons' . $query);
        return $response;
    }

    /**
     * Handle delete person form submission
     */
    public function handleDeletePerson(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $personId = $data['person_id'] ?? null;

        if (!$personId) {
            $_SESSION['message'] = 'Error: Person ID missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiDelete('/persons/' . $personId, $token);

                $_SESSION['message'] = 'Person raderad';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error deleting person: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
            }
        }

        // Redirect back to persons page
        $query = isset($_SESSION['persons_query']) ? '?' . $_SESSION['persons_query'] : '';
        $response = $response->withStatus(302)->withHeader('Location', '/admin/persons' . $query);
        return $response;
    }

    /**
     * Persons page (protected)
     */
    public function personsPage(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Spara query
        $_SESSION['persons_query'] = $_SERVER['QUERY_STRING'] ?: null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $params = $request->getQueryParams();
            $limit = $params['limit'] ?? '-1';
            $search = $params['search'] ?? null;
            $category = $params['category'] ?? null;
            if($category == 'all'){
                $category = null;
            }else if($category == null){
                $limit = 0; // Visa inget genom att ange limit 0
            }

            // Fetch persons from API
            $query = http_build_query([
                'limit' => $limit,
                'category' => $category,
                'search' => $search,
            ]);
            $persons = $this->callApiGet("/persons?$query", $token);

            // Fetch VIP from API
            $vip = $this->callApiGet("/persons?limit=-1", $token);

            return Twig::fromRequest($request)->render(
                $response,
                'admin/persons.html.twig',
                [
                    'user' => $user,
                    'persons' => $persons['data'] ?? [],
                    'vip' => $vip['data'],
                    'pagination' => $persons['pagination'] ?? [],
                    'params' => $params,
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => 'Personer'
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in personsPage: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/persons.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load persons: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'persons' => [],
                    'pagination' => $persons['pagination'] ?? [],
                    'params' => $params,
                    'pageTitle' => 'Personer'
                ]
            );
        }
    }

    /**
     * Person details (protected)
     */
    public function personDetails(Request $request, Response $response, array $args): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $personId = $args['id'] ?? null;

            // Fetch person from API
            $person = $this->callApiGet("/persons/$personId", $token);

            return Twig::fromRequest($request)->render(
                $response,
                'admin/person-details.html.twig',
                [
                    'user' => $user,
                    'item' => $person['data'],
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => $person['data']['name']
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in personDetails: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/person-details.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load person: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'pageTitle' => 'Ett fel uppstod'
                ]
            );
        }
    }

    /**
     * Handle add movie form submission
     */
    public function handleAddMovie(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';

        try {
            $this->callApiPost('/movies', [
                'hidden' => $data['hidden'] ?? '1',
                'added_date' => $data['added_date'] ?? null,
                'type' => $data['type'] ?? null,
                'genre_ids' => $data['genre_ids'] ?? [],
                'series_id' => $data['series_id'] ?? null,
                'season_id' => $data['season_id'] ?? null,
                'sequence_number' => $data['sequence_number'] ?? null,
                'sequence_number_2' => $data['sequence_number_2'] ?? null,
                'title' => $data['title'] ?? null,
                'original_title' => $data['original_title'] ?? null,
                'sorting_title' => $data['sorting_title'] ?? $data['title'],
                'year' => $data['year'] ?? null,
                'year_2' => $data['year_2'] ?? null,
                'rating' => $data['rating'] ?? '0', // Detta ska ändras sen
                'poster_image_id' => $data['poster_image_id'] ?? null,
                'large_image_id' => $data['large_image_id'] ?? null,
                'imdb_id' => $data['imdb_id'] ?? null,
                'description' => $data['description'] ?? null,
            ], $token);

            $_SESSION['message'] = '"' . $data['title'] . '" tillagd';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Error adding movie: ' . $e->getMessage();
            $_SESSION['message_type'] = 'error';
        }

        // Redirect
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
        return $response;
    }

    /**
     * Handle update movie form submission
     */
    public function handleUpdateMovie(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';
        $movieId = $data['movie_id'] ?? null;

        if (!$movieId) {
            $_SESSION['message'] = 'Error: Movie ID missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $movie = $this->callApiGet('/movies/' . $movieId, $token)['data'];
                $title = $data['title'] ?? $movie['title'] ?? null;

                $this->callApiPut('/movies/' . $movieId, [
                    'hidden' => $data['hidden'] ?? '0',
                    'added_date' => $data['added_date'] ?? $movie['added_date'] ?? null,
                    'type' => $data['type'] ?? $movie['type'] ?? null,
                    'genre_ids' => $data['genre_ids'] ?? $movie['genre_ids'] ?? [],
                    'series_id' => $data['series_id'] ?? $movie['series_id'] ?? null,
                    'season_id' => $data['season_id'] ?? $movie['season_id'] ?? null,
                    'sequence_number' => $data['sequence_number'] ?? $movie['sequence_number'] ?? null,
                    'sequence_number_2' => $data['sequence_number_2'] ?? $movie['sequence_number_2'] ?? null,
                    'title' => $title,
                    'original_title' => $data['original_title'] ?? $movie['original_title'] ?? null,
                    'sorting_title' => $data['sorting_title'] ?? $movie['sorting_title'] ?? $data['title'],
                    'year' => $data['year'] ?? $movie['year'] ?? null,
                    'year_2' => $data['year_2'] ?? $movie['year_2'] ?? null,
                    'rating' => $data['rating'] ?? $movie['rating'] ?? null, // Detta bör hanteras på annat sätt sen
                    'poster_image_id' => $data['poster_image_id'] ?? $movie['poster_image_id'] ?? null,
                    'large_image_id' => $data['large_image_id'] ?? $movie['large_image_id'] ?? null,
                    'imdb_id' => $data['imdb_id'] ?? $movie['imdb_id'] ?? null,
                    'description' => $data['description'] ?? $movie['description'] ?? null,
                ], $token);

                $_SESSION['message'] = '"' . $title . '" uppdaterades';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error updating movie: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
            }
        }

        // Redirect
        $query = isset($_SESSION['movies_query']) ? '?' . $_SESSION['movies_query'] : '';
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url . $query);
        return $response;
    }

    /**
     * Handle delete movie form submission
     */
    public function handleDeleteMovie(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';
        $movieId = $data['movie_id'] ?? null;

        if (!$movieId) {
            $_SESSION['message'] = 'Error: Movie ID missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiDelete('/movies/' . $movieId, $token);

                $_SESSION['message'] = 'Raderades';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error deleting movie: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
            }
        }

        // Redirect
        $query = isset($_SESSION['movies_query']) ? '?' . $_SESSION['movies_query'] : '';
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url . $query);
        return $response;
    }

    /**
     * Handle add genre from movie form submission
     */
    public function handleAddMovieGenre(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';

        try {
            $this->callApiPost('/movies/genres', [
                'movie_id' => $data['movie_id'] ?? null,
                'genre_id' => $data['genre_id'] ?? null,
            ], $token);

            $_SESSION['message'] = 'Genre tillagd';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Error adding genre: ' . $e->getMessage();
            $_SESSION['message_type'] = 'error';
        }

        // Redirect
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
        return $response;
    }

    /**
     * Handle remove genre from movie form submission
     */
    public function handleRemoveMovieGenre(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';
        $movieId = $data['movie_id'] ?? null;
        $genreId = $data['genre_id'] ?? null;

        if (!$movieId) {
            $_SESSION['message'] = 'Error: Movie ID missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiDelete('/movies/' . $movieId . '/genres/' . $genreId, $token);

                $_SESSION['message'] = 'Genren togs bort';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error removing genre: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
                if(ENVIRONMENT == "production"){
                    // Redirect in production environment
                    $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
                    return $response;
                }
            }
        }

        // Redirect
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
        return $response;
    }

    /**
     * Handle add crew member from movie form submission
     */
    public function handleAddMovieCrew(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';

        try {
            $this->callApiPost('/movies/persons', [
                'sequence_number' => $data['sequence_number'] ?: null,
                'movie_id' => $data['movie_id'] ?: null,
                'person_name' => $data['person_name'] ?: null,
                'person_id' => $data['person_id'] ?: null,
                'category' => $data['category'] ?: null,
                'role_name' => $data['role_name'] ?: null,
                'note' => $data['note'] ?: null,
            ], $token);

            $_SESSION['message'] = 'Medverkande tillagd';
            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Error adding crew member: ' . $e->getMessage();
            $_SESSION['message_type'] = 'error';
        }

        // Redirect
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
        return $response;
    }

    /**
     * Handle update crew member from movie form submission
     */
    public function handleUpdateMovieCrew(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';
        $movieId = $data['movie_id'] ?: null;
        $category = $data['category'] ?: null;
        $sequenceNo = $data['sequence_number'] ?? null;
        $personName = $data['person_name'] ?? null;

        if (!$movieId) {
            $_SESSION['message'] = 'Error: Movie ID missing';
            $_SESSION['message_type'] = 'error';
        }else if (!$category) {
            $_SESSION['message'] = 'Error: Category missing';
            $_SESSION['message_type'] = 'error';
        }else if (!$personName) {
            $_SESSION['message'] = 'Error: Person name missing';
            $_SESSION['message_type'] = 'error';
        }else if (empty($sequenceNo) && $sequenceNo != 0) {
            $_SESSION['message'] = 'Error: Sequence number missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiPut('/movies/' . $movieId . '/persons/' . $category . '/' . $sequenceNo, [
                    'sequence_number' => $sequenceNo,
                    'movie_id' => $movieId,
                    'person_name' => $personName ?: null,
                    'person_id' => $data['person_id'] ?: null,
                    'category' => $category,
                    'role_name' => $data['role_name'] ?: null,
                    'note' => $data['note'] ?: null,
                ], $token);

                $_SESSION['message'] = '"' . $data['person_name'] . '" uppdaterad';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error updating crew member: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
            }
        }

        // Redirect
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
        return $response;
    }

    /**
     * Handle delete crew member from movie form submission
     */
    public function handleDeleteMovieCrew(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';
        $movieId = $data['movie_id'] ?: null;
        $category = $data['category'] ?: null;
        $sequenceNo = $data['sequence_number'] ?? null;

        if (!$movieId) {
            $_SESSION['message'] = 'Error: Movie ID missing';
            $_SESSION['message_type'] = 'error';
        }else if (!$category) {
            $_SESSION['message'] = 'Error: Category missing';
            $_SESSION['message_type'] = 'error';
        }else if (empty($sequenceNo) && $sequenceNo != 0) {
            $_SESSION['message'] = 'Error: Sequence number missing';
            $_SESSION['message_type'] = 'error';
        } else {
            try {
                $this->callApiDelete('/movies/' . $movieId . '/persons/' . $category . '/' . $sequenceNo, $token);

                $_SESSION['message'] = 'Medverkan togs bort';
                $_SESSION['message_type'] = 'success';
            } catch (\Exception $e) {
                $_SESSION['message'] = 'Error removing crew member: ' . $e->getMessage();
                $_SESSION['message_type'] = 'error';
                if(ENVIRONMENT == "production"){
                    // Redirect in production environment
                    $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
                    return $response;
                }
            }
        }

        // Redirect
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url);
        return $response;
    }

    /**
     * Films page (protected)
     */
    public function filmsPage(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Spara query
        $_SESSION['movies_query'] = $_SERVER['QUERY_STRING'] ?: null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $params = $request->getQueryParams();
            $hidden = $params['hidden'] ?? null;

            $limit = $params['limit'] ?? '-1';
            $search = $params['search'] ?? null;
            $type = $params['type'] ?? null;
            $year = $params['year'] ?? null;
            $rating = $params['rating'] ?? null;
            if($type == null){
                $limit = 0; // Visa inget genom att ange limit 0
            }

            // Fetch movies from API
            if(isset($hidden)){
                $query = http_build_query([
                    'details' => 'userreviews',
                    'limit' => $limit,
                    'type' => $type,
                    'year' => $year,
                    'rating' => $rating,
                    'search' => $search,
                ]);
                $movies = $this->callApiGet("/movies/hidden?$query", $token);
            }else{
                $query = http_build_query([
                    'details' => 'userreviews',
                    'limit' => $limit,
                    'type' => $type,
                    'year' => $year,
                    'rating' => $rating,
                    'search' => $search,
                ]);
                $movies = $this->callApiGet("/movies?$query", $token);
            }

            return Twig::fromRequest($request)->render(
                $response,
                'admin/films.html.twig',
                [
                    'user' => $user,
                    'movies' => $movies['data'] ?? [],
                    'pagination' => $movies['pagination'] ?? [],
                    'params' => $params,
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => 'Filmer'
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in filmsPage: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/films.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load movies: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'movies' => [],
                    'pagination' => $movies['pagination'] ?? [],
                    'params' => $params,
                    'pageTitle' => 'Filmer'
                ]
            );
        }
    }

    /**
     * Film details (protected)
     */
//     public function filmDetails(Request $request, Response $response, array $args): Response
//     {
//         if (session_status() === PHP_SESSION_NONE) {
//             session_start();
//         }
//
//         $user = $_SESSION['user'] ?? null;
//         $token = $_SESSION['jwt_token'] ?? null;
//
//         // Get message from session if exists
//         $message = $_SESSION['message'] ?? null;
//         $messageType = $_SESSION['message_type'] ?? null;
//         unset($_SESSION['message']);
//         unset($_SESSION['message_type']);
//
//         try {
//             $movieId = $args['id'] ?? null;
//
//             // Fetch movie from API
//             $movie = $this->callApiGet("/movies/$movieId", $token);
//
//             return Twig::fromRequest($request)->render(
//                 $response,
//                 'admin/film-details.html.twig',
//                 [
//                     'user' => $user,
//                     'item' => $movie['data'],
//                     'message' => $message,
//                     'message_type' => $messageType,
//                     'pageTitle' => $movie['data']['title']
//                 ]
//             );
//         } catch (\Exception $e) {
//             error_log('Error in filmDetails: ' . $e->getMessage());
//             return Twig::fromRequest($request)->render(
//                 $response,
//                 'admin/film-details.html.twig',
//                 [
//                     'user' => $user,
//                     'message' => 'Failed to load movie: ' . $e->getMessage(),
//                     'message_type' => 'error',
//                     'pageTitle' => 'Ett fel uppstod'
//                 ]
//             );
//         }
//     }

    /**
     * Series page (protected)
     */
    public function seriesPage(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Spara query
        $_SESSION['movies_query'] = $_SERVER['QUERY_STRING'] ?: null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $params = $request->getQueryParams();
            $hidden = $params['hidden'] ?? null;

            $limit = $params['limit'] ?? '-1';
            $search = $params['search'] ?? null;
            $type = $params['type'] ?? null;
            $year = $params['year'] ?? null;
            $rating = $params['rating'] ?? null;
            if($type == null){
                $limit = 0; // Visa inget genom att ange limit 0
            }

            // Fetch movies from API
            if(isset($hidden)){
                $query = http_build_query([
                    'limit' => $limit,
                    'type' => $type,
                    'year' => $year,
                    'rating' => $rating,
                    'search' => $search,
                ]);
                $movies = $this->callApiGet("/movies/hidden?$query", $token);
            }else{
                $query = http_build_query([
                    'limit' => $limit,
                    'type' => $type,
                    'year' => $year,
                    'rating' => $rating,
                    'search' => $search,
                ]);
                $movies = $this->callApiGet("/movies?$query", $token);
            }

            return Twig::fromRequest($request)->render(
                $response,
                'admin/series.html.twig',
                [
                    'user' => $user,
                    'movies' => $movies['data'] ?? [],
                    'pagination' => $movies['pagination'] ?? [],
                    'params' => $params,
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => 'Serier'
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in seriesPage: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/series.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load movies: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'movies' => [],
                    'pagination' => $movies['pagination'] ?? [],
                    'params' => $params,
                    'pageTitle' => 'Serier'
                ]
            );
        }
    }

    // Istället för en massa duplicerad kod kanske man kan göra en gemensam hjälpmetod för detaljsidorna
    // Det är ju i princip bara strängen movie/series/season etc som skiftar på ett par ställen

    /**
     * Series details (protected)
     */
    public function seriesDetails(Request $request, Response $response, array $args): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $movieId = $args['id'] ?? null;

            // Fetch movie from API
            $movie = $this->callApiGet("/series/$movieId");

            return Twig::fromRequest($request)->render(
                $response,
                'admin/series-details.html.twig',
                [
                    'user' => $user,
                    'item' => $movie['data'],
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => $movie['data']['title']
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in seriesDetails: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/series-details.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load series: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'pageTitle' => 'Ett fel uppstod'
                ]
            );
        }
    }

    /**
     * Season details (protected)
     */
    public function seasonDetails(Request $request, Response $response, array $args): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $movieId = $args['id'] ?? null;

            // Fetch movie from API
            $movie = $this->callApiGet("/season/$movieId");

            return Twig::fromRequest($request)->render(
                $response,
                'admin/season-details.html.twig',
                [
                    'user' => $user,
                    'item' => $movie['data'],
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => $movie['data']['title']
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in seasonDetails: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/season-details.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load season: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'pageTitle' => 'Ett fel uppstod'
                ]
            );
        }
    }

    /**
     * Episode details (protected)
     */
    public function episodeDetails(Request $request, Response $response, array $args): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $movieId = $args['id'] ?? null;

            // Fetch movie from API
            $movie = $this->callApiGet("/episode/$movieId");

            return Twig::fromRequest($request)->render(
                $response,
                'admin/episode-details.html.twig',
                [
                    'user' => $user,
                    'item' => $movie['data'],
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => $movie['data']['title']
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in episodeDetails: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/episode-details.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load season: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'pageTitle' => 'Ett fel uppstod'
                ]
            );
        }
    }

    /**
     * Movie details (protected)
     */
    public function movieDetails(Request $request, Response $response, array $args): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $token = $_SESSION['jwt_token'] ?? null;

        // Get message from session if exists
        $message = $_SESSION['message'] ?? null;
        $messageType = $_SESSION['message_type'] ?? null;
        unset($_SESSION['message']);
        unset($_SESSION['message_type']);

        try {
            $movieId = $args['id'] ?? null;

            // Fetch movie from API
            $movie = $this->callApiGet("/movies/$movieId", $token);

            // Fetch VIP from API
            $vip = $this->callApiGet("/persons?limit=-1", $token);

            // Fetch genres from API
            $genres = $this->callApiGet("/genres", $token);

            return Twig::fromRequest($request)->render(
                $response,
                'admin/movie-details.html.twig',
                [
                    'user' => $user,
                    'item' => $movie['data'],
                    'vip' => $vip['data'],
                    'genres' => $genres['data'],
                    'message' => $message,
                    'message_type' => $messageType,
                    'pageTitle' => $movie['data']['title']
                ]
            );
        } catch (\Exception $e) {
            error_log('Error in movieDetails: ' . $e->getMessage());
            return Twig::fromRequest($request)->render(
                $response,
                'admin/movie-details.html.twig',
                [
                    'user' => $user,
                    'message' => 'Failed to load movie: ' . $e->getMessage(),
                    'message_type' => 'error',
                    'pageTitle' => 'Ett fel uppstod'
                ]
            );
        }
    }

    /**
     * Handle update review form submission
     */
    public function handleUpdateReview(Request $request, Response $response): Response
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $token = $_SESSION['jwt_token'] ?? null;
        $data = $request->getParsedBody();
        $redirect_url = $data['redirect_url'] ?? '/admin';
        $reviewId = $data['review_id'] ?? null;

        try {
            $reviewData = [
                'rating' => $data['rating'] ?? null,
                'comment' => $data['comment'] ?? null,
            ];

            if ($reviewId) {
                $this->callApiPut('/reviews/' . $reviewId, $reviewData, $token);
                $_SESSION['message'] = 'Recensionen uppdaterades';
            } elseif (!empty($data['movie_id'])) {
                $this->callApiPost('/reviews', array_merge(
                    ['movie_id' => $data['movie_id']],
                    $reviewData
                ), $token);
                $_SESSION['message'] = 'Recensionen lades till';
            } else {
                throw new \InvalidArgumentException('Review ID or movie ID missing');
            }

            $_SESSION['message_type'] = 'success';
        } catch (\Exception $e) {
            $_SESSION['message'] = 'Error updating review: ' . $e->getMessage();
            $_SESSION['message_type'] = 'error';
        }

        // Redirect
        $query = isset($_SESSION['movies_query']) ? '?' . $_SESSION['movies_query'] : '';
        $response = $response->withStatus(302)->withHeader('Location', $redirect_url . $query);
        return $response;
    }

    /**
     * Helper: Call API GET
     */
    private function callApiGet($endpoint, $token = null)
    {
        $url = API['ADMIN_BASE_URL'] . $endpoint;
        error_log('GET ' . $url);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                $token ? 'Authorization: Bearer ' . $token : ''
            ],
            CURLOPT_TIMEOUT => 20
        ]);

        $result = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            throw new \Exception('API error: ' . $curlError);
        }

        $response = json_decode($result, true);

        if ($httpCode >= 400) {
            throw new \Exception($response['error'] ?? 'API error');
        }

        return $response;
    }

    /**
     * Helper: Call API POST
     */
    private function callApiPost($endpoint, $data, $token = null)
    {
        $url = API['ADMIN_BASE_URL'] . $endpoint;
        error_log('POST ' . $url);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                $token ? 'Authorization: Bearer ' . $token : ''
            ],
            CURLOPT_TIMEOUT => 20
        ]);

        $result = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            throw new \Exception('API error: ' . $curlError);
        }

        $response = json_decode($result, true);

        if ($httpCode >= 400) {
            throw new \Exception($response['error'] ?? 'API error');
        }

        return $response;
    }

    /**
     * Helper: Call API PUT
     */
    private function callApiPut($endpoint, $data, $token = null)
    {
        $url = API['ADMIN_BASE_URL'] . $endpoint;
        error_log('PUT ' . $url);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                $token ? 'Authorization: Bearer ' . $token : ''
            ],
            CURLOPT_TIMEOUT => 20
        ]);

        $result = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            throw new \Exception('API error: ' . $curlError);
        }

        $response = json_decode($result, true);

        if ($httpCode >= 400) {
            throw new \Exception($response['error'] ?? 'API error');
        }

        return $response;
    }

    /**
     * Helper: Call API DELETE
     */
    private function callApiDelete($endpoint, $token = null)
    {
        $url = API['ADMIN_BASE_URL'] . $endpoint;
        error_log('DELETE ' . $url);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'DELETE',
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                $token ? 'Authorization: Bearer ' . $token : ''
            ],
            CURLOPT_TIMEOUT => 20
        ]);

        $result = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            throw new \Exception('API error: ' . $curlError);
        }

        $response = json_decode($result, true);

        if ($httpCode >= 400) {
            throw new \Exception($response['error'] ?? 'API error');
        }

        return $response;
    }

    /**
     * Helper: JSON response
     */
    private function jsonResponse(Response $response, $data, $status = 200): Response
    {
        $response->getBody()->write(json_encode($data));
        return $response
        ->withStatus($status)
        ->withHeader('Content-Type', 'application/json');
    }
}
