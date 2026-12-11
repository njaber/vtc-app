<?php

declare(strict_types=1);

namespace App\Controller\Account;

use App\Billing\InvoicePdf;
use App\Billing\OnlinePayment\OnlinePaymentFailed;
use App\Billing\OnlinePayment\PaymentGateway;
use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideWorkflow;
use App\Controller\AppliesRideTransitions;
use App\Entity\CreditNote;
use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\User;
use App\Form\ApiTokenType;
use App\Form\RatingType;
use App\Form\RideBookingType;
use App\Promotion\InvalidPromoCode;
use App\Rating\RatingData;
use App\Rating\RideRater;
use App\Repository\ApiTokenRepository;
use App\Repository\InvoiceRepository;
use App\Repository\RideRepository;
use App\Security\ApiTokenRequest;
use App\Security\InvoiceVoter;
use App\Security\RideVoter;
use App\Tipping\InvalidTip;
use App\Tipping\Tips;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mon-compte')]
final class AccountController extends AbstractController
{
    use AppliesRideTransitions;

    #[Route('', name: 'account_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, RideRepository $rides, InvoiceRepository $invoices, ApiTokenRepository $apiTokens): Response
    {
        $customer = $this->customerOf($user);

        return $this->render('account/index.html.twig', [
            'user' => $user,
            'customer' => $customer,
            'rides' => $rides->findForCustomer($customer),
            'invoices' => $invoices->findForCustomer($customer),
            'apiTokens' => $apiTokens->findForUser($user),
            'apiTokenForm' => $this->createForm(ApiTokenType::class, new ApiTokenRequest(), [
                'action' => $this->generateUrl('account_api_token_create'),
            ]),
        ]);
    }

    #[Route('/reserver', name: 'account_book', methods: ['GET', 'POST'])]
    public function book(#[CurrentUser] User $user, Request $request, RideBooker $booker, ClockInterface $clock): Response
    {
        if (!$user->isEmailVerified()) {
            $this->addFlash('error', 'Confirmez d\'abord votre adresse e-mail pour réserver.');

            return $this->redirectToRoute('account_index', status: Response::HTTP_SEE_OTHER);
        }

        $booking = new RideBooking();
        $booking->customer = $this->customerOf($user);
        $inTwoHours = $clock->now()->modify('+2 hours');
        $booking->pickupAt = $inTwoHours->setTime((int) $inTwoHours->format('H'), 0);

        $form = $this->createForm(RideBookingType::class, $booking, ['with_customer' => false])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $ride = $booker->book($booking);
            } catch (InvalidPromoCode $e) {
                $form->get('promoCode')->addError(new FormError($e->getMessage()));

                return $this->render('account/book.html.twig', ['form' => $form]);
            }
            $this->addFlash('success', \sprintf('Course %s réservée pour %s. Un e-mail de confirmation vous a été envoyé.', $ride->getReference(), $ride->getPrice()->format()));

            return $this->redirectToRoute('account_ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/book.html.twig', ['form' => $form]);
    }

    #[Route('/courses/{id}', name: 'account_ride_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(RideVoter::VIEW, 'ride')]
    public function showRide(Ride $ride, #[MapQueryParameter] ?string $pourboire = null): Response
    {
        return $this->renderRide($ride, $this->createRatingForm($ride), tipReturn: $pourboire);
    }

    #[Route('/courses/{id}/note', name: 'account_ride_rate', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::VIEW, 'ride')]
    public function rateRide(Request $request, Ride $ride, RideRater $rater): Response
    {
        if (!$this->isGranted(RideVoter::RATE, $ride)) {
            $this->addFlash('error', 'Cette course ne peut pas (ou plus) être notée.');

            return $this->redirectToRoute('account_ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createRatingForm($ride)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $rater->rate($ride, (int) $form->getData()->stars, $form->getData()->comment);
            $this->addFlash('success', 'Merci pour votre avis !');

            return $this->redirectToRoute('account_ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->renderRide($ride, $form, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param FormInterface<RatingData> $ratingForm
     */
    private function renderRide(Ride $ride, FormInterface $ratingForm, int $status = Response::HTTP_OK, ?string $tipReturn = null): Response
    {
        return $this->render('account/ride_show.html.twig', [
            'ride' => $ride,
            'ratingForm' => $ratingForm,
            'tipReturn' => $tipReturn,
            'tipSuggestions' => Tips::SUGGESTED_EUROS,
        ], new Response(status: $status));
    }

    /**
     * @return FormInterface<RatingData>
     */
    private function createRatingForm(Ride $ride): FormInterface
    {
        return $this->createForm(RatingType::class, new RatingData(), [
            'action' => $this->generateUrl('account_ride_rate', ['id' => $ride->getId()]),
        ]);
    }

    #[Route('/courses/{id}/annuler', name: 'account_ride_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::VIEW, 'ride')]
    public function cancelRide(Request $request, Ride $ride, RideWorkflow $workflow): Response
    {
        $this->denyUnlessValidRideToken($request);

        if (!$this->isGranted(RideVoter::CANCEL, $ride)) {
            $this->addFlash('error', 'Cette course ne peut plus être annulée en ligne : contactez-nous.');

            return $this->redirectToRoute('account_ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
        }

        $fee = $workflow->lateCancellationFee($ride);

        return $this->applyTransition(
            static fn () => $workflow->cancel($ride, chargeLateFee: true),
            $fee->cents > 0 ? \sprintf('Course annulée. Des frais d\'annulation tardive de %s vous sont facturés.', $fee->format()) : 'Course annulée.',
            'account_ride_show',
            ['id' => $ride->getId()],
        );
    }

    #[Route('/courses/{id}/pourboire', name: 'account_ride_tip', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::VIEW, 'ride')]
    public function tipRide(Request $request, Ride $ride, Tips $tips): Response
    {
        if (!$this->isCsrfTokenValid('ride-tip', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $back = fn (string $status) => $this->generateUrl('account_ride_show', ['id' => $ride->getId(), 'pourboire' => $status], UrlGeneratorInterface::ABSOLUTE_URL).'#pourboire';

        try {
            return $this->redirect($tips->checkoutUrl($ride, $request->getPayload()->getInt('montant'), $back('merci'), $back('annule')), Response::HTTP_SEE_OTHER);
        } catch (InvalidTip|OnlinePaymentFailed $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('account_ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    #[Route('/factures/{id}', name: 'account_invoice_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(InvoiceVoter::VIEW, 'invoice')]
    public function showInvoice(Invoice $invoice, PaymentGateway $gateway, #[MapQueryParameter] ?string $paiement = null): Response
    {
        return $this->render('account/invoice_show.html.twig', [
            'invoice' => $invoice,
            'canPayOnline' => $gateway->isEnabled() && $invoice->getBalance()->cents > 0,
            'paymentReturn' => $paiement,
        ]);
    }

    #[Route('/factures/{id}/paiement-en-ligne', name: 'account_invoice_pay', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(InvoiceVoter::VIEW, 'invoice')]
    public function payInvoice(Request $request, Invoice $invoice, PaymentGateway $gateway): Response
    {
        if (!$this->isCsrfTokenValid('invoice-pay', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        if (!$gateway->isEnabled() || $invoice->getBalance()->cents <= 0) {
            throw $this->createNotFoundException();
        }

        $back = fn (string $status) => $this->generateUrl('account_invoice_show', ['id' => $invoice->getId(), 'paiement' => $status], UrlGeneratorInterface::ABSOLUTE_URL);

        try {
            return $this->redirect($gateway->checkoutUrl($invoice, $back('ok'), $back('annule')), Response::HTTP_SEE_OTHER);
        } catch (OnlinePaymentFailed $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('account_invoice_show', ['id' => $invoice->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    #[Route('/factures/{id}/pdf', name: 'account_invoice_pdf', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(InvoiceVoter::VIEW, 'invoice')]
    public function invoicePdf(Invoice $invoice, InvoicePdf $pdf): Response
    {
        return new Response($pdf->render($invoice), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $pdf->filename($invoice)),
        ]);
    }

    #[Route('/avoirs/{id}/pdf', name: 'account_credit_note_pdf', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(InvoiceVoter::VIEW, new Expression('args["creditNote"].getInvoice()'))]
    public function creditNotePdf(CreditNote $creditNote, InvoicePdf $pdf): Response
    {
        return new Response($pdf->renderCreditNote($creditNote), Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $pdf->creditNoteFilename($creditNote)),
        ]);
    }

    private function customerOf(User $user): Customer
    {
        return $user->getCustomer() ?? throw $this->createAccessDeniedException('Aucun dossier client associé à ce compte.');
    }
}
