<?php

namespace App\Payments;

use App\Payments\Contracts\PaymentProvider;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

final class PaymentProviderManager
{
    /** @var array<string, PaymentProvider> */
    private array $providers = [];

    public function __construct(private readonly Container $container) {}

    public function extend(string $name, string $containerBinding): void
    {
        $this->providers[$name] = $this->container->make($containerBinding);
    }

    public function driver(string $name): PaymentProvider
    {
        if (! isset($this->providers[$name])) {
            $binding = 'payment.provider.'.$name;
            if (! $this->container->bound($binding)) {
                throw new InvalidArgumentException("Payment provider [{$name}] is not registered.");
            }

            $this->providers[$name] = $this->container->make($binding);
        }

        return $this->providers[$name];
    }
}
