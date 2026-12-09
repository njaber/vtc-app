<?php

declare(strict_types=1);

namespace App\Billing;

use App\Entity\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

final readonly class InvoicePdf
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function render(Invoice $invoice): string
    {
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->twig->render('pdf/invoice.html.twig', ['invoice' => $invoice]));
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function filename(Invoice $invoice): string
    {
        return \sprintf('facture-%s.pdf', $invoice->getNumber());
    }
}
