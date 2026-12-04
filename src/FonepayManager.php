<?php

declare(strict_types=1);

namespace Aansh\Fonepay;

use Aansh\Fonepay\Client\FonepayClient;
use Aansh\Fonepay\Client\HttpTransport;
use Aansh\Fonepay\Client\ResponseDecoder;
use Aansh\Fonepay\Client\SignatureSigner;
use Aansh\Fonepay\Client\TokenProvider;
use Aansh\Fonepay\Config\ConfigConnectionProvider;
use Aansh\Fonepay\Config\ConnectionConfig;
use Aansh\Fonepay\Config\FonepayBaseUrl;
use Aansh\Fonepay\Contracts\ConnectionProvider;
use Aansh\Fonepay\Contracts\ReferenceStore;
use Aansh\Fonepay\Database\DatabaseConnectionProvider;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Support\CacheReferenceStore;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Factory;
use Psr\Log\LoggerInterface;

/**
 * Resolves a FonepayClient per named connection and caches it for the request.
 *
 * @method \Aansh\Fonepay\Data\QrCode generateQrCode(\Aansh\Fonepay\Data\GenerateQrRequest $request)
 * @method \Aansh\Fonepay\Data\QrCode createQr(\Aansh\Fonepay\Data\GenerateQrRequest $request)
 * @method \Aansh\Fonepay\Data\QrCode generateOrResume(\Aansh\Fonepay\Data\GenerateQrRequest $request)
 * @method list<\Aansh\Fonepay\Data\Bank> getBanks()
 * @method \Aansh\Fonepay\Data\PaymentStatus getPaymentStatus(string $referenceLabel)
 * @method array<string, \Aansh\Fonepay\Data\PaymentStatus|\Throwable> getPaymentStatuses(list<string> $referenceLabels, int $concurrency = 5)
 * @method \Aansh\Fonepay\Data\Receipt verifyPayment(string $referenceLabel, \Aansh\Fonepay\Support\Money|string|int|float $expectedAmount, ?\Aansh\Fonepay\Data\CallbackPayload $callback = null)
 * @method \Aansh\Fonepay\Config\ConnectionConfig config()
 */
final class FonepayManager
{
    /** @var array<string, FonepayClient> */
    private array $clients = [];

    public function __construct(
        private readonly Container $container,
        private readonly CacheFactory $cache,
        private readonly Dispatcher $events,
        private readonly LoggerInterface $logger,
        private readonly SignatureSigner $signer,
        private readonly ResponseDecoder $decoder,
        private readonly ?ReferenceStore $references = null,
    ) {}

    public function client(?string $connection = null): FonepayClient
    {
        $name = $connection ?? $this->defaultConnection();

        return $this->clients[$name] ??= $this->build($name);
    }

    public function connection(?string $connection = null): FonepayClient
    {
        return $this->client($connection);
    }

    public function defaultConnection(): string
    {
        return $this->connectionProvider()->defaultName();
    }

    /**
     * @return list<string>
     */
    public function connections(): array
    {
        return array_values(array_map(
            static fn (array $connection): string => $connection['name'],
            $this->connectionProvider()->all(),
        ));
    }

    public function forget(?string $connection = null): void
    {
        $name = $connection ?? $this->defaultConnection();
        $client = $this->clients[$name] ?? $this->build($name);
        $client->forget();
        $this->connectionProvider()->flush($name);
        unset($this->clients[$name]);
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->client()->{$method}(...$arguments);
    }

    /**
     * The resolved connection config. With no argument, the default
     * connection's config is returned.
     */
    public function config(?string $connection = null): ConnectionConfig
    {
        return $this->client($connection)->config();
    }

    /**
     * @internal
     */
    public function resolveConfig(string $name): ConnectionConfig
    {
        $config = $this->connectionProvider()->find($name);

        if ($config === null) {
            $connections = config('fonepay.connections', []);
            $config = is_array($connections) ? ($connections[$name] ?? null) : null;
        }

        if (! is_array($config)) {
            throw new ConfigurationException("Fonepay connection [{$name}] is not configured.");
        }

        FonepayBaseUrl::validate((string) ($config['base_url'] ?? ''));

        return ConnectionConfig::fromArray($name, $config);
    }

    private function connectionProvider(): ConnectionProvider
    {
        $providerClass = config('fonepay.provider');

        if (is_string($providerClass) && $providerClass !== '') {
            $provider = $this->container->make($providerClass);
        } else {
            $driver = config('fonepay.driver', 'config');

            if ($driver === 'config') {
                $provider = $this->container->make(ConfigConnectionProvider::class);
            } elseif ($driver === 'database') {
                $provider = $this->container->make(DatabaseConnectionProvider::class);
            } elseif ($this->container->bound(ConnectionProvider::class)) {
                $provider = $this->container->make(ConnectionProvider::class);
            } else {
                throw new ConfigurationException('The configured Fonepay connection provider is not available.');
            }
        }

        if (! $provider instanceof ConnectionProvider) {
            throw new ConfigurationException('The configured Fonepay provider must implement ConnectionProvider.');
        }

        return $provider;
    }

    private function build(string $name): FonepayClient
    {
        $config = $this->resolveConfig($name);

        $transport = new HttpTransport(
            factoryFactory: fn (): Factory => $this->httpFactory(),
            logger: $this->logger,
        );

        $tokenProvider = new TokenProvider(
            transport: $transport,
            decoder: $this->decoder,
            signer: $this->signer,
            cache: $this->cache,
        );

        $states = config('fonepay.states', []);
        $stateMap = is_array($states) ? $states : [];

        return new FonepayClient(
            config: $config,
            transport: $transport,
            tokens: $tokenProvider,
            signer: $this->signer,
            decoder: $this->decoder,
            references: $this->referenceStore($config),
            cache: $this->cache,
            events: $this->events,
            stateMap: $stateMap,
        );
    }

    private function referenceStore(ConnectionConfig $config): ReferenceStore
    {
        if ($this->references !== null) {
            return $this->references;
        }

        return new CacheReferenceStore($this->cache, $config->referenceCacheStore);
    }

    private function httpFactory(): Factory
    {
        if ($this->container->bound(Factory::class)) {
            $factory = $this->container->make(Factory::class);

            if ($factory instanceof Factory) {
                return $factory;
            }
        }

        return new Factory;
    }
}
