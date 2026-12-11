<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Repository\CreditNoteRepository;
use App\Repository\DriverStatementRepository;
use App\Repository\InvoiceRepository;
use App\Repository\PaymentRepository;
use App\Shared\Money;

final readonly class AccountingExports
{
    public const string SALES_JOURNAL = 'VE';
    public const string CUSTOMERS_ACCOUNT = '411000';
    public const string REVENUE_ACCOUNT = '706000';
    public const string VAT_ACCOUNT = '445710';
    public const string DISBURSEMENT_ACCOUNT = '467000';

    public function __construct(
        private InvoiceRepository $invoices,
        private CreditNoteRepository $creditNotes,
        private PaymentRepository $payments,
        private DriverStatementRepository $driverStatements,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function driverStatementHeader(): array
    {
        return ['Numéro', 'Mois', 'Chauffeur', 'Carte VTC', 'Courses', 'TTC', 'HT', 'Taux commission', 'Commission', 'Part chauffeur', 'Frais remboursés', 'Pourboires', 'Total à verser', 'Émis le'];
    }

    /**
     * @return iterable<list<string>>
     */
    public function driverStatements(Period $period): iterable
    {
        foreach ($this->driverStatements->iterateForMonthsBetween($period->from, $period->until) as $statement) {
            yield [
                $statement->getNumber(),
                $statement->getMonth()->format('m/Y'),
                $statement->getDriverName(),
                (string) $statement->getDriver()->getVtcCardNumber(),
                (string) $statement->getRideCount(),
                self::amount($statement->getGross()),
                self::amount($statement->getNet()),
                $statement->getCommissionRate().' %',
                self::amount($statement->getCommission()),
                self::amount($statement->getEarnings()),
                self::amount($statement->getExpenses()),
                self::amount($statement->getTipsTotal()),
                self::amount($statement->getTotalDue()),
                $statement->getIssuedAt()->format('d/m/Y'),
            ];
        }
    }

    /**
     * @return list<string>
     */
    public static function invoiceHeader(): array
    {
        return ['Numéro', 'Date', 'Client', 'Société', 'E-mail', 'Désignation', 'Taux TVA', 'HT', 'TVA', 'Débours', 'TTC', 'Réglé', 'Reste dû', 'Pièce liée'];
    }

    /**
     * @return iterable<list<string>>
     */
    public function invoices(Period $period): iterable
    {
        foreach ($this->invoices->iterateIssuedBetween($period->from, $period->until) as $invoice) {
            $total = Money::fromCents($invoice['totalCents']);
            $disbursements = Money::fromCents($invoice['disbursementCents']);
            $excludingVat = $total->subtract($disbursements)->excludingVat($invoice['vatRate']);

            yield [
                $invoice['number'],
                $invoice['issuedAt']->format('d/m/Y'),
                $invoice['billedName'],
                (string) $invoice['billedCompany'],
                $invoice['billedEmail'],
                $invoice['description'],
                $invoice['vatRate'].' %',
                self::amount($excludingVat),
                self::amount($total->subtract($disbursements)->subtract($excludingVat)),
                self::amount($disbursements),
                self::amount($total),
                self::amount(Money::fromCents($invoice['paidCents'])),
                self::amount(null === $invoice['creditNoteNumber'] ? Money::fromCents($invoice['totalCents'] - $invoice['paidCents']) : Money::zero()),
                (string) $invoice['creditNoteNumber'],
            ];
        }

        foreach ($this->creditNotes->iterateIssuedBetween($period->from, $period->until) as $creditNote) {
            $total = Money::fromCents($creditNote['totalCents']);
            $disbursements = Money::fromCents($creditNote['disbursementCents']);
            $excludingVat = $total->subtract($disbursements)->excludingVat($creditNote['vatRate']);

            yield [
                $creditNote['number'],
                $creditNote['issuedAt']->format('d/m/Y'),
                $creditNote['billedName'],
                (string) $creditNote['billedCompany'],
                $creditNote['billedEmail'],
                $creditNote['description'],
                $creditNote['vatRate'].' %',
                self::amount($excludingVat, negative: true),
                self::amount($total->subtract($disbursements)->subtract($excludingVat), negative: true),
                self::amount($disbursements, negative: true),
                self::amount($total, negative: true),
                '',
                '',
                $creditNote['invoiceNumber'],
            ];
        }
    }

    /**
     * @return list<string>
     */
    public static function paymentHeader(): array
    {
        return ['Date', 'Facture', 'Client', 'Mode', 'Référence', 'Montant'];
    }

    /**
     * @return iterable<list<string>>
     */
    public function payments(Period $period): iterable
    {
        foreach ($this->payments->iterateBetween($period->from, $period->until) as $payment) {
            yield [
                $payment['paidAt']->format('d/m/Y'),
                $payment['number'],
                $payment['billedName'],
                $payment['method']->label(),
                (string) $payment['reference'],
                self::amount(Money::fromCents($payment['amountCents'])),
            ];
        }

        foreach ($this->payments->iterateRefundedBetween($period->from, $period->until) as $refund) {
            yield [
                (string) $refund['refundedAt']?->format('d/m/Y'),
                $refund['number'],
                $refund['billedName'],
                \sprintf('Remboursement (%s)', mb_strtolower($refund['method']->label())),
                (string) $refund['refundReference'],
                self::amount(Money::fromCents($refund['amountCents']), negative: true),
            ];
        }
    }

    /**
     * @return list<string>
     */
    public static function journalHeader(): array
    {
        return ['Journal', 'Date', 'Pièce', 'Compte', 'Libellé', 'Débit', 'Crédit'];
    }

    /**
     * @return iterable<list<string>>
     */
    public function salesJournal(Period $period): iterable
    {
        foreach ($this->invoices->iterateIssuedBetween($period->from, $period->until) as $invoice) {
            yield from self::journalLines($invoice['number'], $invoice['issuedAt'], $invoice['billedName'], Money::fromCents($invoice['totalCents']), $invoice['vatRate'], Money::fromCents($invoice['disbursementCents']));
        }

        foreach ($this->creditNotes->iterateIssuedBetween($period->from, $period->until) as $creditNote) {
            yield from self::journalLines($creditNote['number'], $creditNote['issuedAt'], $creditNote['billedName'], Money::fromCents($creditNote['totalCents']), $creditNote['vatRate'], Money::fromCents($creditNote['disbursementCents']), creditNote: true);
        }
    }

    /**
     * @return list<list<string>>
     */
    public static function journalLines(string $number, \DateTimeImmutable $issuedAt, string $customer, Money $total, int $vatRate, ?Money $disbursements = null, bool $creditNote = false): array
    {
        $disbursements ??= Money::zero();
        $taxable = $total->subtract($disbursements);
        $excludingVat = $taxable->excludingVat($vatRate);
        $piece = $creditNote ? 'Avoir' : 'Facture';
        $line = static fn (string $account, string $label, ?Money $debit, ?Money $credit) => $creditNote ? [
            self::SALES_JOURNAL,
            $issuedAt->format('d/m/Y'),
            $number,
            $account,
            $label,
            null === $credit ? '' : self::amount($credit),
            null === $debit ? '' : self::amount($debit),
        ] : [
            self::SALES_JOURNAL,
            $issuedAt->format('d/m/Y'),
            $number,
            $account,
            $label,
            null === $debit ? '' : self::amount($debit),
            null === $credit ? '' : self::amount($credit),
        ];

        $lines = [
            $line(self::CUSTOMERS_ACCOUNT, \sprintf('%s %s %s', $piece, $number, $customer), $total, null),
            $line(self::REVENUE_ACCOUNT, \sprintf('%s %s prestation de transport', $piece, $number), null, $excludingVat),
            $line(self::VAT_ACCOUNT, \sprintf('%s %s TVA collectée %d %%', $piece, $number, $vatRate), null, $taxable->subtract($excludingVat)),
        ];
        if ($disbursements->cents > 0) {
            $lines[] = $line(self::DISBURSEMENT_ACCOUNT, \sprintf('%s %s débours refacturés', $piece, $number), null, $disbursements);
        }

        return $lines;
    }

    private static function amount(Money $money, bool $negative = false): string
    {
        return ($negative && $money->cents > 0 ? '-' : '').number_format($money->cents / 100, 2, ',', '');
    }
}
