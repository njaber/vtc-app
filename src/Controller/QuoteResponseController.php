<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\InvoicePdf;
use App\Controller\Admin\DriverStatementController;
use App\Entity\Quote;
use App\Quoting\InvalidQuoteResponse;
use App\Quoting\QuoteLinks;
use App\Quoting\QuoteResponses;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/devis/{id}', requirements: ['id' => Requirement::DIGITS])]
final class QuoteResponseController extends AbstractController
{
    public function __construct(
        private readonly QuoteLinks $links,
    ) {
    }

    #[Route('', name: 'quote_public_show', methods: ['GET'])]
    public function show(Request $request, Quote $quote, ClockInterface $clock): Response
    {
        $this->denyUnlessSigned($request);

        return $this->render('site/quote.html.twig', [
            'quote' => $quote,
            'status' => $quote->statusOn($clock->now()),
            'open' => $quote->isOpen($clock->now()),
            'acceptUrl' => $this->links->url('quote_public_accept', $quote),
            'declineUrl' => $this->links->url('quote_public_decline', $quote),
            'pdfUrl' => $this->links->url('quote_public_pdf', $quote),
        ]);
    }

    #[Route('/pdf', name: 'quote_public_pdf', methods: ['GET'])]
    public function pdf(Request $request, Quote $quote, InvoicePdf $pdf): Response
    {
        $this->denyUnlessSigned($request);

        return DriverStatementController::pdfResponse($pdf->renderQuote($quote), $pdf->quoteFilename($quote));
    }

    #[Route('/accepter', name: 'quote_public_accept', methods: ['POST'])]
    public function accept(Request $request, Quote $quote, QuoteResponses $responses): Response
    {
        $this->denyUnlessSignedPost($request);

        try {
            $ride = $responses->accept($quote);
            $this->addFlash('success', \sprintf('Merci ! Votre course %s du %s est réservée. Une confirmation vous a été envoyée par e-mail.', $ride->getReference(), $ride->getPickupAt()->format('d/m/Y à H:i')));
        } catch (InvalidQuoteResponse $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirect($this->links->publicUrl($quote), Response::HTTP_SEE_OTHER);
    }

    #[Route('/refuser', name: 'quote_public_decline', methods: ['POST'])]
    public function decline(Request $request, Quote $quote, QuoteResponses $responses): Response
    {
        $this->denyUnlessSignedPost($request);

        try {
            $responses->decline($quote);
            $this->addFlash('success', 'Votre réponse a bien été enregistrée. Merci d\'avoir pris le temps de nous répondre.');
        } catch (InvalidQuoteResponse $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirect($this->links->publicUrl($quote), Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessSigned(Request $request): void
    {
        if (!$this->links->isValid($request)) {
            throw $this->createNotFoundException('Lien de devis invalide ou expiré.');
        }
    }

    private function denyUnlessSignedPost(Request $request): void
    {
        $this->denyUnlessSigned($request);
        if (!$this->isCsrfTokenValid('quote-response', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
