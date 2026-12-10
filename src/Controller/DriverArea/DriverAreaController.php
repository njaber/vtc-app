<?php

declare(strict_types=1);

namespace App\Controller\DriverArea;

use App\Billing\InvoicePdf;
use App\Booking\RideWorkflow;
use App\Controller\Admin\DriverStatementController;
use App\Controller\AppliesRideTransitions;
use App\Entity\Driver;
use App\Entity\DriverStatement;
use App\Entity\Ride;
use App\Entity\User;
use App\Payroll\DriverStatements;
use App\Repository\DriverRepository;
use App\Repository\DriverStatementRepository;
use App\Repository\RideRepository;
use App\Security\RideVoter;
use App\Tracking\DriverPositions;
use App\Tracking\PositionReport;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/chauffeur')]
final class DriverAreaController extends AbstractController
{
    use AppliesRideTransitions;

    public function __construct(
        private readonly RideWorkflow $workflow,
    ) {
    }

    #[Route('', name: 'driver_area_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, RideRepository $rides, DriverRepository $drivers): Response
    {
        $driver = $this->driverOf($user);
        $active = [];
        $history = [];

        foreach ($rides->findForDriver($driver) as $ride) {
            if ($ride->getStatus()->isFinal()) {
                $history[] = $ride;
            } else {
                $active[] = $ride;
            }
        }

        return $this->render('driver_area/index.html.twig', [
            'driver' => $driver,
            'active' => array_reverse($active),
            'history' => $history,
            'rating' => $drivers->ratingSummaries()[(int) $driver->getId()] ?? null,
        ]);
    }

    #[Route('/releves', name: 'driver_area_statements', methods: ['GET'])]
    public function statements(#[CurrentUser] User $user, DriverStatements $payroll, DriverStatementRepository $statements, ClockInterface $clock): Response
    {
        $driver = $this->driverOf($user);

        return $this->render('driver_area/statements.html.twig', [
            'driver' => $driver,
            'currentMonth' => DriverStatements::monthOf($clock->now()),
            'current' => $payroll->earnings($driver, $clock->now()),
            'statements' => $statements->findForDriver($driver),
        ]);
    }

    #[Route('/releves/{id}.pdf', name: 'driver_area_statement_pdf', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function statementPdf(#[CurrentUser] User $user, DriverStatement $statement, InvoicePdf $pdf): Response
    {
        if ($statement->getDriver() !== $this->driverOf($user)) {
            throw $this->createNotFoundException('Relevé introuvable.');
        }

        return DriverStatementController::pdfResponse($pdf->renderDriverStatement($statement), $pdf->driverStatementFilename($statement));
    }

    #[Route('/courses/{id}', name: 'driver_area_ride_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(RideVoter::DRIVE, 'ride')]
    public function show(Ride $ride): Response
    {
        return $this->render('driver_area/ride_show.html.twig', ['ride' => $ride]);
    }

    #[Route('/courses/{id}/demarrer', name: 'driver_area_ride_start', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::DRIVE, 'ride')]
    public function start(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        return $this->applyTransition(fn () => $this->workflow->start($ride), 'Course démarrée. Bonne route !', 'driver_area_ride_show', ['id' => $ride->getId()]);
    }

    #[Route('/courses/{id}/terminer', name: 'driver_area_ride_complete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::DRIVE, 'ride')]
    public function complete(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        return $this->applyTransition(fn () => $this->workflow->complete($ride), 'Course terminée, la facture a été envoyée au client.', 'driver_area_ride_show', ['id' => $ride->getId()]);
    }

    #[Route('/courses/{id}/position', name: 'driver_area_ride_position', requirements: ['id' => Requirement::DIGITS], methods: ['POST'], format: 'json')]
    #[IsGranted(RideVoter::DRIVE, 'ride')]
    public function position(Request $request, Ride $ride, #[MapRequestPayload] PositionReport $report, DriverPositions $positions): Response
    {
        if (!$this->isCsrfTokenValid('ride-position', (string) $request->headers->get('X-CSRF-Token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $positions->record($ride, $report);
        } catch (\DomainException $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function driverOf(User $user): Driver
    {
        return $user->getDriver() ?? throw $this->createAccessDeniedException('Aucun chauffeur associé à ce compte.');
    }
}
