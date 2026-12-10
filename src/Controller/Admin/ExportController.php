<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Accounting\AccountingExports;
use App\Accounting\Period;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/exports')]
final class ExportController extends AbstractController
{
    private const array DATE = ['regexp' => '/^\d{4}-\d{2}-\d{2}$/'];

    #[Route('', name: 'export_index', methods: ['GET'])]
    public function index(ClockInterface $clock): Response
    {
        $period = Period::monthBefore($clock->now());

        return $this->render('admin/export/index.html.twig', [
            'from' => $period->from,
            'to' => $period->lastDay(),
        ]);
    }

    #[Route('/{type}.csv', name: 'export_download', requirements: ['type' => 'factures|paiements|journal-ventes|releves-chauffeurs'], methods: ['GET'])]
    public function download(
        string $type,
        AccountingExports $exports,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_REGEXP, options: self::DATE)]
        string $du,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_REGEXP, options: self::DATE)]
        string $au,
    ): StreamedResponse {
        try {
            $period = Period::between(new \DateTimeImmutable($du), new \DateTimeImmutable($au));
        } catch (\Exception $e) {
            throw new BadRequestHttpException('Période invalide.', $e);
        }

        [$header, $rows] = match ($type) {
            'factures' => [AccountingExports::invoiceHeader(), $exports->invoices($period)],
            'paiements' => [AccountingExports::paymentHeader(), $exports->payments($period)],
            'releves-chauffeurs' => [AccountingExports::driverStatementHeader(), $exports->driverStatements($period)],
            default => [AccountingExports::journalHeader(), $exports->salesJournal($period)],
        };

        return $this->csv(\sprintf('%s_%s.csv', $type, $period->slug()), $header, $rows);
    }

    /**
     * @param list<string>           $header
     * @param iterable<list<string>> $rows
     */
    private function csv(string $filename, array $header, iterable $rows): StreamedResponse
    {
        $response = new StreamedResponse(static function () use ($header, $rows): void {
            $output = fopen('php://output', 'w');
            if (false === $output) {
                return;
            }

            fwrite($output, "\u{FEFF}");
            fputcsv($output, $header, ';', escape: '');
            $count = 0;
            foreach ($rows as $row) {
                fputcsv($output, $row, ';', escape: '');
                if (0 === ++$count % 500) {
                    flush();
                }
            }
            fclose($output);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename));

        return $response;
    }
}
