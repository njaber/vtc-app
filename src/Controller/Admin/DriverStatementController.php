<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Billing\InvoicePdf;
use App\Entity\DriverStatement;
use App\Payroll\DriverStatements;
use App\Repository\DriverStatementRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/releves')]
final class DriverStatementController extends AbstractController
{
    #[Route('', name: 'driver_statement_index', methods: ['GET'])]
    public function index(DriverStatementRepository $statements, DriverStatements $payroll): Response
    {
        return $this->render('admin/driver_statement/index.html.twig', [
            'statements' => $statements->findLatest(),
            'previousMonth' => $payroll->previousMonth(),
        ]);
    }

    #[Route('/emettre', name: 'driver_statement_issue', methods: ['POST'])]
    public function issue(Request $request, DriverStatements $payroll): Response
    {
        if (!$this->isCsrfTokenValid('driver-statements-issue', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $issued = $payroll->issueForMonth($payroll->previousMonth());
        $this->addFlash(
            [] === $issued ? 'error' : 'success',
            [] === $issued ? 'Aucun nouveau relevé à émettre pour le mois dernier.' : \sprintf('%d relevé(s) émis et envoyé(s) aux chauffeurs.', \count($issued)),
        );

        return $this->redirectToRoute('driver_statement_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}.pdf', name: 'driver_statement_pdf', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function pdf(DriverStatement $statement, InvoicePdf $pdf): Response
    {
        return self::pdfResponse($pdf->renderDriverStatement($statement), $pdf->driverStatementFilename($statement));
    }

    public static function pdfResponse(string $content, string $filename): Response
    {
        return new Response($content, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
        ]);
    }
}
