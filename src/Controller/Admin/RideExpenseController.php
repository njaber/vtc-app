<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Billing\RideExpenses;
use App\Compliance\DocumentStorage;
use App\Entity\RideExpense;
use App\Repository\RideExpenseRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/frais')]
final class RideExpenseController extends AbstractController
{
    public function __construct(
        private readonly RideExpenses $expenses,
    ) {
    }

    #[Route('', name: 'expense_index', methods: ['GET'])]
    public function index(RideExpenseRepository $expenses): Response
    {
        return $this->render('admin/expense/index.html.twig', ['expenses' => $expenses->findPending()]);
    }

    #[Route('/{id}/valider', name: 'expense_approve', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function approve(Request $request, RideExpense $expense): Response
    {
        return $this->decide($request, $expense, fn () => $this->expenses->approve($expense), 'Frais validé.');
    }

    #[Route('/{id}/refuser', name: 'expense_reject', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function reject(Request $request, RideExpense $expense): Response
    {
        return $this->decide($request, $expense, fn () => $this->expenses->reject($expense, $request->getPayload()->getString('motif')), 'Frais refusé.');
    }

    #[Route('/{id}/justificatif', name: 'expense_receipt', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function receipt(RideExpense $expense, DocumentStorage $storage): Response
    {
        $receipt = $expense->getReceipt() ?? throw $this->createNotFoundException('Aucun justificatif pour ce frais.');

        return $storage->response($receipt, \sprintf('frais-%d', $expense->getId()));
    }

    private function decide(Request $request, RideExpense $expense, callable $decision, string $successMessage): Response
    {
        if (!$this->isCsrfTokenValid('ride-expense', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $decision();
            $invoice = $expense->getRide()->getInvoice();
            $this->addFlash('success', null === $invoice ? $successMessage : \sprintf('%s Facture %s émise.', $successMessage, $invoice->getNumber()));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return 'ride' === $request->getPayload()->getString('from')
            ? $this->redirectToRoute('ride_show', ['id' => $expense->getRide()->getId(), '_fragment' => 'frais'], Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('expense_index', status: Response::HTTP_SEE_OTHER);
    }
}
