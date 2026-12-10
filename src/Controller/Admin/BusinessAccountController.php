<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Billing\MonthlyInvoicing;
use App\Entity\BusinessAccount;
use App\Entity\Ride;
use App\Form\BusinessAccountType;
use App\Repository\BusinessAccountRepository;
use App\Repository\CustomerRepository;
use App\Repository\InvoiceRepository;
use App\Repository\RideRepository;
use App\Shared\Money;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/entreprises')]
final class BusinessAccountController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'business_account_index', methods: ['GET'])]
    public function index(BusinessAccountRepository $accounts): Response
    {
        return $this->render('admin/business_account/index.html.twig', ['accounts' => $accounts->findAllOrdered()]);
    }

    #[Route('/nouveau', name: 'business_account_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->handleForm($request, new BusinessAccount(), 'Compte entreprise créé.');
    }

    #[Route('/{id}', name: 'business_account_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(BusinessAccount $account, CustomerRepository $customers, RideRepository $rides, InvoiceRepository $invoices): Response
    {
        $uninvoiced = $rides->findUninvoicedBusinessRides(account: $account);

        return $this->render('admin/business_account/show.html.twig', [
            'account' => $account,
            'members' => $customers->findBy(['businessAccount' => $account], ['lastName' => 'ASC']),
            'uninvoiced' => $uninvoiced,
            'uninvoicedTotal' => array_reduce($uninvoiced, static fn (Money $total, Ride $ride) => $total->add($ride->getPrice()), Money::zero()),
            'invoices' => $invoices->findBy(['businessAccount' => $account], ['issuedAt' => 'DESC']),
        ]);
    }

    #[Route('/{id}/modifier', name: 'business_account_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function edit(Request $request, BusinessAccount $account): Response
    {
        return $this->handleForm($request, $account, 'Compte entreprise mis à jour.');
    }

    #[Route('/{id}/facturer', name: 'business_account_invoice', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function invoice(Request $request, BusinessAccount $account, MonthlyInvoicing $invoicing): Response
    {
        if (!$this->isCsrfTokenValid('business-invoice', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $issued = $invoicing->issueNow($account);
        if ([] === $issued) {
            $this->addFlash('error', 'Aucune course terminée à facturer.');
        } else {
            $this->addFlash('success', \sprintf('Facture %s émise (%s).', $issued[0]->getNumber(), $issued[0]->getTotalIncludingTax()->format()));
        }

        return $this->redirectToRoute('business_account_show', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
    }

    private function handleForm(Request $request, BusinessAccount $account, string $successMessage): Response
    {
        $form = $this->createForm(BusinessAccountType::class, $account)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($account);
            $this->entityManager->flush();
            $this->addFlash('success', $successMessage);

            return $this->redirectToRoute('business_account_show', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/business_account/form.html.twig', ['form' => $form, 'account' => $account]);
    }
}
