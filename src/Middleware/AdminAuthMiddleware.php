<?php
namespace App\Middleware;

use App\Utils\AdminReturnTo;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

class AdminAuthMiddleware implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        // Start session if not already started
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        //error_log('AdminAuthMiddleware processing request');

        // Check if user has JWT token in session
        if (!isset($_SESSION['jwt_token']) || empty($_SESSION['jwt_token'])) {
            return $this->redirectResponse($request);
        }

        $token = $_SESSION['jwt_token'];

        try {
            //error_log('Decoding token with secret length: ' . strlen(JWT_SECRET));
            
            $decoded = JWT::decode(
                $token,
                new Key(JWT_SECRET, JWT_ALGORITHM)
            );
            
            //error_log('✓ Token decoded successfully');
            //error_log('Decoded payload: ' . json_encode($decoded));

            // Confirm that user is admin
            if($decoded->role !== 'admin'){
                // If not, redirect to login page
                return $this->redirectResponse($request);
            }
            
            // Attach user info to request
            $request = $request
                ->withAttribute('user_id', $decoded->sub)
                ->withAttribute('user_role', $decoded->role)
                ->withAttribute('user', $decoded)
                ->withAttribute('session_expires_at', $decoded->exp);
            
            //error_log('User ID: ' . $decoded->sub . ', Role: ' . $decoded->role);
                
        } catch (ExpiredException $e) {
            error_log('✗ Token expired');
            return $this->redirectResponse($request);
        } catch (SignatureInvalidException $e) {
            error_log('✗ Invalid token signature');
            return $this->redirectResponse($request);
        } catch (\Exception $e) {
            error_log('✗ Token validation error: ' . $e->getMessage());
            return $this->redirectResponse($request);
        }

        $response = $handler->handle($request);
        if ($request->getMethod() === 'POST') {
            $data = $request->getParsedBody();
            $draftKey = is_array($data) ? ($data['_admin_draft_key'] ?? null) : null;
            if (
                is_string($draftKey)
                && strlen($draftKey) <= 512
                && strpos($draftKey, 'svenusling:admin:draft:') === 0
                && ($_SESSION['message_type'] ?? null) === 'success'
            ) {
                $_SESSION['draft_succeeded_key'] = $draftKey;
            }
        }

        return $response;
    }

    private function redirectResponse(Request $request, $status = 302): Response
    {
        $returnTo = '/admin';
        $uri = $request->getUri();

        if (in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $candidate = $uri->getPath();
            if ($uri->getQuery() !== '') {
                $candidate .= '?' . $uri->getQuery();
            }
            $returnTo = AdminReturnTo::sanitize($candidate) ?? '/admin';
        } else {
            $referer = parse_url($request->getHeaderLine('Referer'));
            if (
                isset($referer['host'], $referer['path'])
                && strtolower($referer['host']) === strtolower($uri->getHost())
                && ($referer['port'] ?? null) === $uri->getPort()
            ) {
                $candidate = $referer['path'];
                if (!empty($referer['query'])) {
                    $candidate .= '?' . $referer['query'];
                }
                $returnTo = AdminReturnTo::sanitize($candidate) ?? '/admin';
            }
        }

        $location = '/admin/login?' . http_build_query(['return_to' => $returnTo]);
        $response = new \Slim\Psr7\Response();
        return $response
            ->withStatus($status)
            ->withHeader('Location', $location);
    }
}
