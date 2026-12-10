<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Billing\CreditNoteData;
use App\Billing\CreditNoteIssuer;
use App\Billing\InvalidPayment;
use App\Billing\InvoicePdf;
use App\Billing\OnlinePayment\OnlinePaymentFailed;
use App\Billing\PaymentData;
use App\Billing\PaymentRecorder;
use App\Billing\PaymentRefunder;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
use App\Entity\Payment;
use App\Form\CreditNoteType;
use App\Form\PaymentType;
use App\Repository\InvoiceRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/factures')]
final class InvoiceController extends AbstractController
{
    #[Route('', name: 'invoice_index', methods: ['GET'])]
    public function index(InvoiceRepository $invoices, #[MapQueryParameter] ?string $statut = null): Response
    {
        $status = InvoicePaymentStatus::tryFrom((string) $statut);

        return $this->render('admin/invoice/index.html.twig', [
            'invoices' => $invoices->findByPaymentStatus($status),
            'currentStatus' => $status,
            'statuses' => InvoicePaymentStatus::cases(),
        ]);
    }

    #[Route('/{id}', name: 'invoice_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Invoice $invoice, ClockInterface $clock): Response
    {
        return $this->renderShow($invoice, $this->createPaymentForm($invoice, $clock), $this->createCreditNoteForm($invoice));
    }

    #[Route('/{id}/pdf', name: 'invoice_pdf', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function pdf(Invoice $invoice, InvoicePdf $pdf): Response
    {
        return new Response($pdf->render($invoice), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $pdf->filename($invoice)),
        ]);
    }

    #[Route('/{id}/paiements', name: 'invoice_payment', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function recordPayment(Request $request, Invoice $invoice, PaymentRecorder $recorder, ClockInterface $clock): Response
    {
        $form = $this->createPaymentForm($invoice, $clock)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $payment = $recorder->record($invoice, $form->getData());
                $this->addFlash('success', \sprintf('Paiement de %s enregistré.', $payment->getAmount()->format()));

                return $this->redirectToRoute('invoice_show', ['id' => $invoice->getId()], Response::HTTP_SEE_OTHER);
            } catch (InvalidPayment $e) {
                $form->get('amountCents')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->renderShow($invoice, $form, $this->createCreditNoteForm($invoice), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/{id}/annulation', name: 'invoice_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function cancel(Request $request, Invoice $invoice, CreditNoteIssuer $issuer, ClockInterface $clock): Response
    {
        if ($invoice->isCancelled()) {
            $this->addFlash('error', \sprintf('La facture %s est déjà annulée.', $invoice->getNumber()));

            return $this->redirectToRoute('invoice_show', ['id' => $invoice->getId()], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createCreditNoteForm($invoice)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $creditNote = $issuer->cancel($invoice, (string) $form->getData()->reason);
            $this->addFlash('success', \sprintf('Facture annulée par l\'avoir %s.', $creditNote->getNumber()));
            if ($invoice->getAmountToRefund()->cents > 0) {
                $this->addFlash('error', \sprintf('Reste %s à rembourser au client.', $invoice->getAmountToRefund()->format()));
            }

            return $this->redirectToRoute('invoice_show', ['id' => $invoice->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->renderShow($invoice, $this->createPaymentForm($invoice, $clock), $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    #[Route('/paiements/{id}/remboursement', name: 'payment_refund', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function refund(Request $request, Payment $payment, PaymentRefunder $refunder): Response
    {
        if (!$this->isCsrfTokenValid('payment-refund', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $refunder->refund($payment);
            $this->addFlash('success', \sprintf('Remboursement de %s enregistré.', $payment->getAmount()->format()));
        } catch (InvalidPayment|OnlinePaymentFailed $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('invoice_show', ['id' => $payment->getInvoice()->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/avoirs/{id}/pdf', name: 'credit_note_pdf', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function creditNotePdf(CreditNote $creditNote, InvoicePdf $pdf): Response
    {
        return new Response($pdf->renderCreditNote($creditNote), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $pdf->creditNoteFilename($creditNote)),
        ]);
    }

    /**
     * @param FormInterface<PaymentData>    $paymentForm
     * @param FormInterface<CreditNoteData> $creditNoteForm
     */
    private function renderShow(Invoice $invoice, FormInterface $paymentForm, FormInterface $creditNoteForm, int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/invoice/show.html.twig', [
            'invoice' => $invoice,
            'paymentForm' => $paymentForm,
            'creditNoteForm' => $creditNoteForm,
        ], new Response(status: $status));
    }

    /**
     * @return FormInterface<CreditNoteData>
     */
    private function createCreditNoteForm(Invoice $invoice): FormInterface
    {
        return $this->createForm(CreditNoteType::class, new CreditNoteData(), [
            'action' => $this->generateUrl('invoice_cancel', ['id' => $invoice->getId()]),
        ]);
    }

    /**
     * @return FormInterface<PaymentData>
     */
    private function createPaymentForm(Invoice $invoice, ClockInterface $clock): FormInterface
    {
        $data = new PaymentData();
        $data->amountCents = $invoice->getBalance()->cents;
        $data->paidAt = $clock->now()->setTime(0, 0);

        return $this->createForm(PaymentType::class, $data, [
            'action' => $this->generateUrl('invoice_payment', ['id' => $invoice->getId()]),
        ]);
    }
}
