<?php

use App\Http\Middleware\EnsureAdminIsActive;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['admin.active' => EnsureAdminIsActive::class]);

        // Admin back office (session) redirects; the API always answers JSON instead.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /*
         * API errors use the shape the OysterChecks web app expects:
         * {"statusCode": 409, "statusMessage": "Alert is already closed", "message": "Alert is already closed"}
         */
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            [$status, $message, $extra] = match (true) {
                $e instanceof ValidationException => [400, $e->validator->errors()->first(), ['errors' => $e->errors()]],
                $e instanceof AuthenticationException => [401, 'Authentication required', []],
                $e instanceof ModelNotFoundException => [404, class_basename($e->getModel()).' not found', []],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), $e->getMessage() ?: ($e->getStatusCode() === 404 ? 'Not found' : 'Request failed'), []],
                default => [500, config('app.debug') ? $e->getMessage() : 'Server error', []],
            };

            return response()->json(['statusCode' => $status, 'statusMessage' => $message, 'message' => $message] + $extra, $status);
        });
    })->create();
