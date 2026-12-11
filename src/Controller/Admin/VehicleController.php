<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\MaintenanceItem;
use App\Entity\Vehicle;
use App\Fleet\MaintenanceCompletion;
use App\Fleet\MaintenanceData;
use App\Fleet\VehicleMaintenance;
use App\Form\MaintenanceDataType;
use App\Form\VehicleType;
use App\Repository\DriverRepository;
use App\Repository\VehicleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/admin/vehicules')]
final class VehicleController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VehicleMaintenance $maintenance,
    ) {
    }

    #[Route('', name: 'vehicle_index', methods: ['GET'])]
    public function index(VehicleRepository $vehicles, ClockInterface $clock): Response
    {
        return $this->render('admin/vehicle/index.html.twig', ['vehicles' => $vehicles->findAllWithDriver(), 'now' => $clock->now()]);
    }

    #[Route('/nouveau', name: 'vehicle_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->handleForm($request, new Vehicle(), 'Véhicule ajouté.');
    }

    #[Route('/{id}', name: 'vehicle_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Vehicle $vehicle, DriverRepository $drivers, ClockInterface $clock): Response
    {
        return $this->renderShow($vehicle, $this->createMaintenanceForm($vehicle), $drivers, $clock);
    }

    #[Route('/{id}/modifier', name: 'vehicle_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function edit(Request $request, Vehicle $vehicle): Response
    {
        return $this->handleForm($request, $vehicle, 'Véhicule mis à jour.');
    }

    #[Route('/{id}/entretiens', name: 'vehicle_maintenance_new', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function scheduleMaintenance(Request $request, Vehicle $vehicle, DriverRepository $drivers, ClockInterface $clock): Response
    {
        $form = $this->createMaintenanceForm($vehicle)->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderShow($vehicle, $form, $drivers, $clock, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $item = $this->maintenance->schedule($vehicle, $form->getData());
        $this->addFlash('success', \sprintf('%s planifié(e) %s.', $item->getType()->label(), $item->describeDue()));

        return $this->redirectToShow($vehicle);
    }

    #[Route('/entretiens/{id}/fait', name: 'vehicle_maintenance_complete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function completeMaintenance(Request $request, MaintenanceItem $item, ValidatorInterface $validator): Response
    {
        $this->denyUnlessValidToken($request);
        $payload = $request->getPayload();

        $completion = new MaintenanceCompletion();
        $completion->doneOn = \DateTimeImmutable::createFromFormat('!Y-m-d', $payload->getString('date')) ?: null;
        $completion->doneKm = '' === $payload->getString('kilometrage') ? null : $payload->getInt('kilometrage');
        $cost = str_replace([',', ' '], ['.', ''], $payload->getString('cout'));
        $completion->costCents = is_numeric($cost) ? (int) round((float) $cost * 100) : null;

        $violations = $validator->validate($completion);
        if (\count($violations) > 0) {
            $this->addFlash('error', (string) $violations->get(0)->getMessage());

            return $this->redirectToShow($item->getVehicle());
        }

        try {
            $next = $this->maintenance->complete($item, $completion);
            $this->addFlash('success', null === $next
                ? \sprintf('%s enregistré(e).', $item->getType()->label())
                : \sprintf('%s enregistré(e). Prochaine échéance %s.', $item->getType()->label(), $next->describeDue()));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToShow($item->getVehicle());
    }

    #[Route('/entretiens/{id}/supprimer', name: 'vehicle_maintenance_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function deleteMaintenance(Request $request, MaintenanceItem $item): Response
    {
        $this->denyUnlessValidToken($request);
        $vehicle = $item->getVehicle();
        if ($item->isDone()) {
            $this->addFlash('error', 'Une intervention faite reste dans l\'historique.');

            return $this->redirectToShow($vehicle);
        }

        $vehicle->getMaintenanceItems()->removeElement($item);
        $this->entityManager->remove($item);
        $this->entityManager->flush();
        $this->addFlash('success', 'Intervention retirée.');

        return $this->redirectToShow($vehicle);
    }

    #[Route('/{id}/kilometrage', name: 'vehicle_mileage', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function recordMileage(Request $request, Vehicle $vehicle): Response
    {
        $this->denyUnlessValidToken($request);

        try {
            $this->maintenance->recordMileage($vehicle, $request->getPayload()->getInt('kilometrage'));
            $this->addFlash('success', 'Kilométrage enregistré.');
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToShow($vehicle);
    }

    #[Route('/{id}/immobiliser', name: 'vehicle_out_of_service', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function putOutOfService(Request $request, Vehicle $vehicle): Response
    {
        $this->denyUnlessValidToken($request);

        try {
            $toReassign = $this->maintenance->putOutOfService($vehicle, $request->getPayload()->getString('motif'));
            $this->addFlash('success', [] === $toReassign
                ? 'Véhicule immobilisé.'
                : \sprintf('Véhicule immobilisé : %d course%s à réaffecter.', \count($toReassign), \count($toReassign) > 1 ? 's' : ''));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToShow($vehicle);
    }

    #[Route('/{id}/remettre-en-service', name: 'vehicle_back_in_service', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function returnToService(Request $request, Vehicle $vehicle): Response
    {
        $this->denyUnlessValidToken($request);

        try {
            $this->maintenance->returnToService($vehicle);
            $this->addFlash('success', 'Véhicule remis en service.');
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToShow($vehicle);
    }

    /**
     * @param FormInterface<MaintenanceData> $maintenanceForm
     */
    private function renderShow(Vehicle $vehicle, FormInterface $maintenanceForm, DriverRepository $drivers, ClockInterface $clock, int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/vehicle/show.html.twig', [
            'vehicle' => $vehicle,
            'driver' => $drivers->findOneBy(['vehicle' => $vehicle]),
            'maintenanceForm' => $maintenanceForm,
            'ridesToReassign' => $this->maintenance->ridesToReassign($vehicle),
            'now' => $clock->now(),
        ], new Response(status: $status));
    }

    /**
     * @return FormInterface<MaintenanceData>
     */
    private function createMaintenanceForm(Vehicle $vehicle): FormInterface
    {
        return $this->createForm(MaintenanceDataType::class, new MaintenanceData(), [
            'action' => $this->generateUrl('vehicle_maintenance_new', ['id' => $vehicle->getId()]),
        ]);
    }

    private function redirectToShow(Vehicle $vehicle): Response
    {
        return $this->redirectToRoute('vehicle_show', ['id' => $vehicle->getId()], Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessValidToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('vehicle-action', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }

    private function handleForm(Request $request, Vehicle $vehicle, string $successMessage): Response
    {
        $form = $this->createForm(VehicleType::class, $vehicle)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($vehicle);
            $this->entityManager->flush();
            $this->addFlash('success', $successMessage);

            return $this->redirectToRoute('vehicle_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/vehicle/form.html.twig', ['form' => $form, 'vehicle' => $vehicle]);
    }
}
