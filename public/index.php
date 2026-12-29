<?php
declare(strict_types=1);

use LANGuard\Http\Request;
use LANGuard\Http\Response;
use LANGuard\Http\Router;
use LANGuard\Auth\AuthController;
use LANGuard\Database\Connection;
use LANGuard\Audit\AuditEventsController;

require dirname(__DIR__) . '/src/Http/Request.php';
require dirname(__DIR__) . '/src/Http/Response.php';
require dirname(__DIR__) . '/src/Http/Router.php';
require dirname(__DIR__) . '/src/Health/DependencyProbe.php';
require dirname(__DIR__) . '/src/Database/Connection.php';
require dirname(__DIR__) . '/src/Auth/AuthController.php';
require dirname(__DIR__) . '/src/Auth/Authorization.php';
require dirname(__DIR__) . '/src/Audit/AuditEventsController.php';

$router = new Router();
$router->get('/', static function (Request $request): Response {
    $page = file_get_contents(__DIR__ . '/login.html');
    return is_string($page) ? Response::html($page) : Response::json(['error' => 'page_unavailable'], 500);
});
$router->get('/assets/app.css', static function (Request $request): Response {
    $asset = file_get_contents(__DIR__ . '/assets/app.css');
    return is_string($asset) ? Response::asset($asset, 'text/css; charset=utf-8') : Response::json(['error' => 'asset_unavailable'], 404);
});
$router->get('/assets/app.js', static function (Request $request): Response {
    $asset = file_get_contents(__DIR__ . '/assets/app.js');
    return is_string($asset) ? Response::asset($asset, 'text/javascript; charset=utf-8') : Response::json(['error' => 'asset_unavailable'], 404);
});
$router->get('/health/live', static fn (Request $request): Response => Response::json([
    'status' => 'ok',
    'service' => 'languard-enterprise',
]));

$router->get('/health/ready', static function (Request $request): Response {
    $checks = (new LANGuard\Health\DependencyProbe())->checkConfiguredDependencies();
    $ready = count(array_filter($checks, static fn (array $check): bool => $check['status'] !== 'ok')) === 0;

    return Response::json([
        'status' => $ready ? 'ok' : 'not_ready',
        'dependencies' => $checks,
    ], $ready ? 200 : 503);
});

$authController = static function (): ?AuthController {
    try {
        return new AuthController(Connection::fromEnvironment());
    } catch (Throwable) {
        return null;
    }
};

$router->get('/api/v1/auth/csrf', static function (Request $request) use ($authController): Response {
    $controller = $authController();
    return $controller?->csrf($request) ?? Response::json(['error' => 'authentication_unavailable'], 503);
});
$router->get('/api/v1/auth/session', static function (Request $request) use ($authController): Response {
    $controller = $authController();
    return $controller?->session($request) ?? Response::json(['error' => 'authentication_unavailable'], 503);
});
$router->post('/api/v1/auth/login', static function (Request $request) use ($authController): Response {
    $controller = $authController();
    return $controller?->login($request) ?? Response::json(['error' => 'authentication_unavailable'], 503);
});
$router->post('/api/v1/auth/logout', static function (Request $request) use ($authController): Response {
    $controller = $authController();
    return $controller?->logout($request) ?? Response::json(['error' => 'authentication_unavailable'], 503);
});
$router->post('/api/v1/auth/password', static function (Request $request) use ($authController): Response {
    $controller = $authController();
    return $controller?->changePassword($request) ?? Response::json(['error' => 'authentication_unavailable'], 503);
});
$router->get('/api/v1/audit/events', static function (Request $request): Response {
    try {
        return (new AuditEventsController(Connection::fromEnvironment()))->index($request);
    } catch (Throwable) {
        return Response::json(['error' => 'audit_service_unavailable'], 503);
    }
});

$request = Request::fromGlobals();
try {
    $response = $router->dispatch($request);
} catch (Throwable) {
    $response = Response::json(['error' => 'internal_error'], 500);
}
$response->send();
