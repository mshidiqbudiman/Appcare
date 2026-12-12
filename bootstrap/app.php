<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (Throwable $e): bool {
            Log::error('Unhandled application exception', [
                'type'=>get_class($e),
                'route'=>request()->route()?->uri() ?? 'unmatched',
                'code'=>(string)$e->getCode(),
            ]);
            return false;
        });
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($e instanceof ValidationException) return null;
            $status=$e instanceof AuthenticationException ? 401 : ($e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500);
            $message=match ($status) {
                401=>'Please sign in to continue.',
                403=>'You do not have permission to do that.',
                404=>'The requested resource was not found.',
                429=>'Too many requests. Please try again later.',
                419=>'Session expired. Please refresh and try again.',
                default=>'Something went wrong. Please try again later.',
            };
            if ($request->expectsJson() || $request->is('api/*','spa/*')) return response()->json(['message'=>$message],$status);
            return response($message,$status);
        });
    })->create();
