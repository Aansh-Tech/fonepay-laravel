<?php

declare(strict_types=1);

namespace Aansh\Fonepay;

use Aansh\Fonepay\Client\ResponseDecoder;
use Aansh\Fonepay\Client\SignatureSigner;
use Aansh\Fonepay\Console\TestConnectionCommand;
use Aansh\Fonepay\Contracts\ReferenceStore;
use Aansh\Fonepay\Http\FonepayCallbackController;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

class FonepayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/fonepay.php', 'fonepay');

        $this->app->singleton(SignatureSigner::class);
        $this->app->singleton(ResponseDecoder::class);

        $this->app->singleton(FonepayManager::class, function (Application $app): FonepayManager {
            return new FonepayManager(
                container: $app,
                cache: $app->make('cache'),
                events: $app->make('events'),
                logger: $this->resolveLogger($app),
                signer: $app->make(SignatureSigner::class),
                decoder: $app->make(ResponseDecoder::class),
                references: $app->bound(ReferenceStore::class) ? $app->make(ReferenceStore::class) : null,
            );
        });

        $this->app->alias(FonepayManager::class, 'fonepay');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/fonepay.php' => $this->configPath('fonepay.php'),
        ], 'fonepay-config');

        $this->publishes([
            __DIR__.'/../database/migrations/2026_12_04_000000_create_fonepay_connections_table.php' => $this->app->databasePath('migrations/2026_12_04_000000_create_fonepay_connections_table.php'),
        ], 'fonepay-migration');

        if ($this->app->runningInConsole()) {
            $this->commands([TestConnectionCommand::class]);
        }

        if (config('fonepay.callback.enabled', false)) {
            $this->registerRoutes();
        }
    }

    private function registerRoutes(): void
    {
        $prefix = trim((string) config('fonepay.callback.prefix', 'api/fonepay'), '/');
        $path = trim((string) config('fonepay.callback.path', 'callback'), '/');
        $middleware = config('fonepay.callback.middleware', ['api']);

        Route::middleware(is_array($middleware) ? $middleware : ['api'])
            ->prefix($prefix)
            ->group(function () use ($path): void {
                Route::post($path, FonepayCallbackController::class)->name('fonepay.callback');
            });
    }

    private function resolveLogger(Application $app): LoggerInterface
    {
        if ($app->bound(LoggerInterface::class)) {
            $logger = $app->make(LoggerInterface::class);

            if ($logger instanceof LoggerInterface) {
                return $logger;
            }
        }

        return $app->make('log');
    }

    private function configPath(string $file): string
    {
        return $this->app->basePath('config/'.$file);
    }
}
