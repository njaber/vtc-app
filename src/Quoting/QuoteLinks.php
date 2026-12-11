<?php

declare(strict_types=1);

namespace App\Quoting;

use App\Entity\Quote;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class QuoteLinks
{
    private const string LINK_LIFETIME = '+30 days';

    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function publicUrl(Quote $quote): string
    {
        return $this->url('quote_public_show', $quote);
    }

    public function url(string $route, Quote $quote): string
    {
        $url = $this->urlGenerator->generate($route, ['id' => $quote->getId()], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->signer->sign($url, $quote->getValidUntil()->modify(self::LINK_LIFETIME));
    }

    public function isValid(Request $request): bool
    {
        return $this->signer->checkRequest($request);
    }
}
