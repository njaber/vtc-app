<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\BookRideRequest;
use App\Api\RateRideRequest;
use App\Api\View\RidePage;
use App\Api\View\RideView;
use App\Booking\InvalidRideTransition;
use App\Booking\RideBooker;
use App\Booking\RideWorkflow;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\User;
use App\Geo\GeoUnavailable;
use App\Geo\RoutePlanner;
use App\Promotion\InvalidPromoCode;
use App\Rating\RideRater;
use App\Repository\RideRepository;
use App\Security\RideVoter;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/courses', format: 'json')]
#[OA\Tag(name: 'Courses')]
#[OA\Response(response: 401, description: 'Jeton absent, invalide ou expiré')]
final class RideApiController extends AbstractController
{
    private const int PER_PAGE = 20;

    #[Route('', name: 'api_ride_index', methods: ['GET'])]
    #[OA\Get(summary: 'Courses visibles par le compte (client : les siennes, chauffeur : celles qui lui sont affectées, admin : toutes)')]
    #[OA\Response(response: 200, description: 'Page de courses, de la plus récente à la plus ancienne', content: new Model(type: RidePage::class))]
    public function index(
        #[CurrentUser]
        User $user,
        RideRepository $rides,
        #[MapQueryParameter(options: ['min_range' => 1])]
        int $page = 1,
        #[MapQueryParameter]
        ?RideStatus $statut = null,
    ): JsonResponse {
        $admin = $this->isGranted('ROLE_ADMIN');
        $paginator = $rides->paginate(
            $admin ? null : $user->getCustomer(),
            $admin ? null : $user->getDriver(),
            $statut,
            $page,
            self::PER_PAGE,
        );

        $items = [];
        foreach ($paginator as $ride) {
            $items[] = $this->view($ride);
        }

        return $this->json(new RidePage($items, $page, self::PER_PAGE, \count($paginator)));
    }

    #[Route('/{id}', name: 'api_ride_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(RideVoter::VIEW, 'ride', message: 'Course introuvable.', statusCode: 404)]
    #[OA\Get(summary: 'Détail d\'une course')]
    #[OA\Response(response: 200, description: 'La course', content: new Model(type: RideView::class))]
    #[OA\Response(response: 404, description: 'Course inexistante ou non visible par ce compte')]
    public function show(Ride $ride): JsonResponse
    {
        return $this->json($this->view($ride));
    }

    #[Route('', name: 'api_ride_book', methods: ['POST'])]
    #[IsGranted('ROLE_CUSTOMER')]
    #[OA\Post(summary: 'Réserver une course (compte client à l\'adresse e-mail confirmée)', description: 'Sans `distanceKm`, la distance est calculée à partir des adresses (itinéraire routier) ; sans `toAirport`, un aéroport est détecté automatiquement.')]
    #[OA\RequestBody(content: new Model(type: BookRideRequest::class))]
    #[OA\Response(response: 201, description: 'Course réservée ; le prix est calculé et figé', content: new Model(type: RideView::class))]
    #[OA\Response(response: 403, description: 'Compte non client ou adresse e-mail non confirmée')]
    #[OA\Response(response: 422, description: 'Données invalides (détail des violations dans la réponse) ou itinéraire introuvable')]
    #[OA\Response(response: 503, description: 'Distance à calculer mais service de cartographie indisponible')]
    public function book(
        #[CurrentUser]
        User $user,
        #[MapRequestPayload]
        BookRideRequest $request,
        RideBooker $booker,
        RoutePlanner $planner,
    ): JsonResponse {
        $customer = $user->getCustomer();
        if (null === $customer) {
            throw new AccessDeniedHttpException('Aucun dossier client associé à ce compte.');
        }
        if (!$user->isEmailVerified()) {
            throw new AccessDeniedHttpException('Confirmez d\'abord votre adresse e-mail pour réserver.');
        }

        $itinerary = null;
        if (null === $request->distanceKm) {
            try {
                $itinerary = $planner->itinerary($request->pickupAddress, $request->dropoffAddress)
                    ?? throw new UnprocessableEntityHttpException('Itinéraire introuvable : vérifiez les adresses ou précisez distanceKm.');
            } catch (GeoUnavailable $e) {
                throw new ServiceUnavailableHttpException(60, $e->getMessage().' Précisez distanceKm.', $e);
            }
        }

        try {
            $ride = $booker->book($request->toBooking($customer, $itinerary));
        } catch (InvalidPromoCode $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return $this->json($this->view($ride), Response::HTTP_CREATED, [
            'Location' => $this->generateUrl('api_ride_show', ['id' => $ride->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    #[Route('/{id}/annulation', name: 'api_ride_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::VIEW, 'ride', message: 'Course introuvable.', statusCode: 404)]
    #[IsGranted(RideVoter::CANCEL, 'ride', message: 'Cette course ne peut plus être annulée (au plus tard une heure avant la prise en charge).', statusCode: 409)]
    #[OA\Post(summary: 'Annuler une de ses courses, au plus tard une heure avant la prise en charge', description: 'Une annulation tardive (voir APP_LATE_CANCELLATION_HOURS) est facturée : le montant figure dans cancellationFee.')]
    #[OA\Response(response: 200, description: 'Course annulée', content: new Model(type: RideView::class))]
    #[OA\Response(response: 409, description: 'La course ne peut plus être annulée')]
    public function cancel(Ride $ride, RideWorkflow $workflow): JsonResponse
    {
        try {
            $workflow->cancel($ride, chargeLateFee: true);
        } catch (InvalidRideTransition $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return $this->json($this->view($ride));
    }

    #[Route('/{id}/note', name: 'api_ride_rate', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::VIEW, 'ride', message: 'Course introuvable.', statusCode: 404)]
    #[IsGranted(RideVoter::RATE, 'ride', message: 'Seule une course terminée et pas encore notée peut l\'être.', statusCode: 409)]
    #[OA\Post(summary: 'Noter une de ses courses terminées (une seule fois)')]
    #[OA\Response(response: 200, description: 'Course notée', content: new Model(type: RideView::class))]
    #[OA\Response(response: 409, description: 'La course ne peut pas être notée')]
    public function rate(Ride $ride, #[MapRequestPayload] RateRideRequest $request, RideRater $rater): JsonResponse
    {
        $rater->rate($ride, $request->stars, $request->comment);

        return $this->json($this->view($ride));
    }

    private function view(Ride $ride): RideView
    {
        return RideView::of($ride, $this->isGranted(RideVoter::CANCEL, $ride), $this->isGranted(RideVoter::RATE, $ride));
    }
}
