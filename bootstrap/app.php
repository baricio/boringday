<?php

use App\Services\Experiences\CityNotFoundException;
use App\Services\Experiences\ProviderUnavailableException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        health: '/up',
        then: function (): void {
            Route::get('/', fn (): array => ['status' => 'ok'])->name('root');
        },
    )
    ->withMiddleware()
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);

        $exceptions->render(fn (CityNotFoundException $exception): JsonResponse => response()->json(
            ['message' => 'City not found.'],
            Response::HTTP_NOT_FOUND,
        ));

        $exceptions->render(fn (ProviderUnavailableException $exception): JsonResponse => response()->json(
            ['message' => 'Experiences are temporarily unavailable. Please try again later.'],
            Response::HTTP_BAD_GATEWAY,
        ));
    })->create();
