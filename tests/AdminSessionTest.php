<?php

namespace Tests;

use App\Controllers\AdminController;
use App\Middleware\AdminAuthMiddleware;
use App\Utils\AdminReturnTo;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

class AdminSessionTest extends TestCase
{
    protected function setUp(): void
    {
        session_id('admin-test-' . bin2hex(random_bytes(8)));
        session_start();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        session_id('');
    }

    public function testAdminMiddlewareExposesJwtExpirationToRequest(): void
    {
        $expiresAt = time() + 3600;
        $_SESSION['jwt_token'] = $this->token($expiresAt);
        $expectedResponse = new Response();
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->willReturnCallback(static function (ServerRequestInterface $request) use ($expectedResponse, $expiresAt): ResponseInterface {
                self::assertSame('42', $request->getAttribute('user_id'));
                self::assertSame($expiresAt, $request->getAttribute('session_expires_at'));

                return $expectedResponse;
            });

        $response = (new AdminAuthMiddleware())->process($this->request('GET', '/admin'), $handler);

        self::assertSame($expectedResponse, $response);
    }

    public function testExpiredPostRedirectsBackToSameAdminPage(): void
    {
        $_SESSION['jwt_token'] = $this->token(time() - 60);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $request = $this->request('POST', '/admin/movies/update')
            ->withHeader('Referer', 'https://admin.example.test/admin/movies/42?tab=edit')
            ->withParsedBody(['title' => 'Draft']);

        $response = (new AdminAuthMiddleware())->process($request, $handler);
        parse_str((string) parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        self::assertSame('/admin/login', parse_url($response->getHeaderLine('Location'), PHP_URL_PATH));
        self::assertSame('/admin/movies/42?tab=edit', $query['return_to']);
    }

    public function testSuccessfulAdminSaveIsReportedOnce(): void
    {
        $_SESSION['jwt_token'] = $this->token(time() + 3600);
        $draftKey = 'svenusling:admin:draft:42:admin%2Fmovies%2F42:movie-core-42';
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->willReturnCallback(static function () use ($draftKey): Response {
                $_SESSION['message_type'] = 'success';
                return new Response(302);
            });

        (new AdminAuthMiddleware())->process(
            $this->request('POST', '/admin/movies/update')
                ->withParsedBody(['_admin_draft_key' => $draftKey]),
            $handler
        );

        self::assertSame($draftKey, $_SESSION['draft_succeeded_key']);

        $controller = new AdminController();
        $sessionRequest = $this->request('GET', '/admin/session-info')
            ->withAttribute('user_id', '42')
            ->withAttribute('session_expires_at', time() + 3600);
        $response = $controller->sessionInfo($sessionRequest, new Response());
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame($draftKey, $payload['draftSavedKey']);
        self::assertArrayNotHasKey('draft_succeeded_key', $_SESSION);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    public function testFailedAdminSaveDoesNotClearDraft(): void
    {
        $_SESSION['jwt_token'] = $this->token(time() + 3600);
        $draftKey = 'svenusling:admin:draft:42:admin%2Fmovies%2F42:movie-core-42';
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->willReturnCallback(static function (): Response {
                $_SESSION['message_type'] = 'error';
                return new Response(302);
            });

        (new AdminAuthMiddleware())->process(
            $this->request('POST', '/admin/movies/update')
                ->withParsedBody(['_admin_draft_key' => $draftKey]),
            $handler
        );

        self::assertArrayNotHasKey('draft_succeeded_key', $_SESSION);
    }

    public function testAdminReturnToAllowsOnlySafeAdminPaths(): void
    {
        self::assertSame(
            '/admin/movies/42?tab=edit',
            AdminReturnTo::sanitize('/admin/movies/42?tab=edit')
        );
        self::assertNull(AdminReturnTo::sanitize('https://outside.example/'));
        self::assertNull(AdminReturnTo::sanitize('//outside.example/'));
        self::assertNull(AdminReturnTo::sanitize('/admin/../login'));
        self::assertNull(AdminReturnTo::sanitize("/admin\r\nLocation: /outside"));
    }

    private function request(string $method, string $path): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest(
            $method,
            'https://admin.example.test' . $path
        );
    }

    private function token(int $expiresAt): string
    {
        return JWT::encode([
            'sub' => '42',
            'role' => 'admin',
            'iat' => time(),
            'exp' => $expiresAt,
        ], JWT_SECRET, JWT_ALGORITHM);
    }
}
