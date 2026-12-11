<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Billing\InvoicePdf;
use App\Entity\Quote;
use App\Entity\QuoteStatus;
use App\Form\QuoteRequestType;
use App\Quoting\InvalidQuoteResponse;
use App\Quoting\QuoteIssuer;
use App\Quoting\QuoteLinks;
use App\Quoting\QuoteRequest;
use App\Quoting\QuoteResponses;
use App\Repository\CustomerRepository;
use App\Repository\QuoteRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/devis')]
final class QuoteController extends AbstractController
{
    #[Route('', name: 'quote_index', methods: ['GET'])]
    public function index(QuoteRepository $quotes, ClockInterface $clock, #[MapQueryParameter] ?string $statut = null): Response
    {
        $status = QuoteStatus::tryFrom((string) $statut);

        return $this->render('admin/quote/index.html.twig', [
            'quotes' => $quotes->findLatest($status),
            'currentStatus' => $status,
            'statuses' => QuoteStatus::cases(),
            'now' => $clock->now(),
        ]);
    }

    #[Route('/nouveau', name: 'quote_new', methods: ['GET', 'POST'])]
    public function new(Request $request, QuoteIssuer $issuer, CustomerRepository $customers, ClockInterface $clock, #[MapQueryParameter] ?int $client = null): Response
    {
        $quoteRequest = new QuoteRequest();
        $quoteRequest->customer = null !== $client ? $customers->find($client) : null;
        $inTwoDays = $clock->now()->modify('+2 days');
        $quoteRequest->pickupAt = $inTwoDays->setTime((int) $inTwoDays->format('H'), 0);

        $form = $this->createForm(QuoteRequestType::class, $quoteRequest)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $quote = $issuer->issue($quoteRequest);
            $this->addFlash('success', \sprintf('Devis %s envoyé à %s : %s.', $quote->getNumber(), $quote->getEmail(), $quote->getTotalIncludingTax()->format()));

            return $this->redirectToRoute('quote_show', ['id' => $quote->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/quote/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'quote_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Quote $quote, QuoteLinks $links, ClockInterface $clock): Response
    {
        return $this->render('admin/quote/show.html.twig', [
            'quote' => $quote,
            'status' => $quote->statusOn($clock->now()),
            'publicUrl' => $links->publicUrl($quote),
        ]);
    }

    #[Route('/{id}.pdf', name: 'quote_pdf', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function pdf(Quote $quote, InvoicePdf $pdf): Response
    {
        return DriverStatementController::pdfResponse($pdf->renderQuote($quote), $pdf->quoteFilename($quote));
    }

    #[Route('/{id}/retirer', name: 'quote_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function cancel(Request $request, Quote $quote, QuoteResponses $responses): Response
    {
        if (!$this->isCsrfTokenValid('quote-cancel', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $responses->cancel($quote);
            $this->addFlash('success', \sprintf('Devis %s retiré.', $quote->getNumber()));
        } catch (InvalidQuoteResponse $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('quote_show', ['id' => $quote->getId()], Response::HTTP_SEE_OTHER);
    }
}
