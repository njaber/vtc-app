<?php

declare(strict_types=1);

namespace App\Billing;

use App\Entity\CreditNote;
use App\Entity\DriverStatement;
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
        return $this->pdf('pdf/invoice.html.twig', ['invoice' => $invoice]);
    }

    public function filename(Invoice $invoice): string
    {
        return \sprintf('facture-%s.pdf', $invoice->getNumber());
    }

    public function renderCreditNote(CreditNote $creditNote): string
    {
        return $this->pdf('pdf/credit_note.html.twig', ['creditNote' => $creditNote]);
    }

    public function creditNoteFilename(CreditNote $creditNote): string
    {
        return \sprintf('avoir-%s.pdf', $creditNote->getNumber());
    }

    public function renderDriverStatement(DriverStatement $statement): string
    {
        return $this->pdf('pdf/driver_statement.html.twig', ['statement' => $statement]);
    }

    public function driverStatementFilename(DriverStatement $statement): string
    {
        return \sprintf('releve-%s.pdf', $statement->getNumber());
    }

    /**
     * @param array<string, mixed> $context
     */
    private function pdf(string $template, array $context): string
    {
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->twig->render($template, $context));
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
