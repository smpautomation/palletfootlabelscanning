<?php

use App\Http\Middleware\AdminIpOnly;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [HandleInertiaRequests::class]);
        $middleware->alias(['admin.ip' => AdminIpOnly::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // An expired page (left idle overnight) just reloads. Progress is in the database.
        $exceptions->respond(function (Response $response) {
            if ($response->getStatusCode() === 419) {
                return back()->with('event', [
                    'type' => 'error',
                    'id' => (string) Str::uuid(),
                    'message' => 'The page was idle too long. Please scan again.',
                ]);
            }

            return $response;
        });
    })->create();
