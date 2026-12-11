<?php

declare(strict_types=1);

namespace App\Quoting;

use App\Entity\QuoteStatus;

final class InvalidQuoteResponse extends \DomainException
{
    public static function closed(QuoteStatus $status): self
    {
        return new self(\sprintf('Ce devis n\'est plus modifiable (statut « %s »).', mb_lcfirst($status->label())));
    }

    public static function expired(\DateTimeImmutable $validUntil): self
    {
        return new self(\sprintf('Ce devis a expiré le %s.', $validUntil->format('d/m/Y à H:i')));
    }
}
