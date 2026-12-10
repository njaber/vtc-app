<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Vehicle;
use App\Form\VehicleType;
use App\Repository\VehicleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/vehicules')]
final class VehicleController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'vehicle_index', methods: ['GET'])]
    public function index(VehicleRepository $vehicles): Response
    {
        return $this->render('admin/vehicle/index.html.twig', ['vehicles' => $vehicles->findAllWithDriver()]);
    }

    #[Route('/nouveau', name: 'vehicle_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->handleForm($request, new Vehicle(), 'Véhicule ajouté.');
    }

    #[Route('/{id}/modifier', name: 'vehicle_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function edit(Request $request, Vehicle $vehicle): Response
    {
        return $this->handleForm($request, $vehicle, 'Véhicule mis à jour.');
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
