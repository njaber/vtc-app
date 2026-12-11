<?php

declare(strict_types=1);

namespace App\Webhook;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[When(env: 'prod')]
#[AsDecorator('webhook.client')]
final class PrivateNetworkGuard implements HttpClientInterface
{
    use DecoratorTrait;

    public function __construct(#[AutowireDecorated] HttpClientInterface $inner)
    {
        $this->client = new NoPrivateNetworkHttpClient($inner);
    }
}
