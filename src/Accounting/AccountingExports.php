<?php

declare(strict_types=1);

namespace App\Accounting;

use App\Repository\InvoiceRepository;
use App\Repository\PaymentRepository;
use App\Shared\Money;

final readonly class AccountingExports
{
    public const string SALES_JOURNAL = 'VE';
    public const string CUSTOMERS_ACCOUNT = '411000';
    public const string REVENUE_ACCOUNT = '706000';
    public const string VAT_ACCOUNT = '445710';

    public function __construct(
        private InvoiceRepository $invoices,
        private PaymentRepository $payments,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function invoiceHeader(): array
    {
        return ['Numéro', 'Date', 'Client', 'Société', 'E-mail', 'Désignation', 'Taux TVA', 'HT', 'TVA', 'TTC', 'Réglé', 'Reste dû'];
    }

    /**
     * @return iterable<list<string>>
     */
    public function invoices(Period $period): iterable
    {
        foreach ($this->invoices->iterateIssuedBetween($period->from, $period->until) as $invoice) {
            $total = Money::fromCents($invoice['totalCents']);
            $excludingVat = $total->excludingVat($invoice['vatRate']);

            yield [
                $invoice['number'],
                $invoice['issuedAt']->format('d/m/Y'),
                $invoice['billedName'],
                (string) $invoice['billedCompany'],
                $invoice['billedEmail'],
                $invoice['description'],
                $invoice['vatRate'].' %',
                self::amount($excludingVat),
                self::amount($total->subtract($excludingVat)),
                self::amount($total),
                self::amount(Money::fromCents($invoice['paidCents'])),
                self::amount(Money::fromCents($invoice['totalCents'] - $invoice['paidCents'])),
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
            yield from self::journalLines($invoice['number'], $invoice['issuedAt'], $invoice['billedName'], Money::fromCents($invoice['totalCents']), $invoice['vatRate']);
        }
    }

    /**
     * @return list<list<string>>
     */
    public static function journalLines(string $number, \DateTimeImmutable $issuedAt, string $customer, Money $total, int $vatRate): array
    {
        $excludingVat = $total->excludingVat($vatRate);
        $line = static fn (string $account, string $label, ?Money $debit, ?Money $credit) => [
            self::SALES_JOURNAL,
            $issuedAt->format('d/m/Y'),
            $number,
            $account,
            $label,
            null === $debit ? '' : self::amount($debit),
            null === $credit ? '' : self::amount($credit),
        ];

        return [
            $line(self::CUSTOMERS_ACCOUNT, \sprintf('Facture %s %s', $number, $customer), $total, null),
            $line(self::REVENUE_ACCOUNT, \sprintf('Facture %s prestation de transport', $number), null, $excludingVat),
            $line(self::VAT_ACCOUNT, \sprintf('Facture %s TVA collectée %d %%', $number, $vatRate), null, $total->subtract($excludingVat)),
        ];
    }

    private static function amount(Money $money): string
    {
        return number_format($money->cents / 100, 2, ',', '');
    }
}
