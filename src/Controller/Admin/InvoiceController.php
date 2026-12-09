<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Billing\InvalidPayment;
use App\Billing\InvoicePdf;
use App\Billing\PaymentData;
use App\Billing\PaymentRecorder;
use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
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
        return $this->render('admin/invoice/show.html.twig', [
            'invoice' => $invoice,
            'paymentForm' => $this->createPaymentForm($invoice, $clock),
        ]);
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

        return $this->render('admin/invoice/show.html.twig', ['invoice' => $invoice, 'paymentForm' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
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
