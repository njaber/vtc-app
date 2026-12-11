<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Driver;
use App\Form\AccountAccessType;
use App\Form\DriverType;
use App\Payroll\DriverStatements;
use App\Repository\DriverRepository;
use App\Repository\DriverStatementRepository;
use App\Repository\RideRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/chauffeurs')]
final class DriverController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'driver_index', methods: ['GET'])]
    public function index(DriverRepository $drivers): Response
    {
        return $this->render('admin/driver/index.html.twig', ['drivers' => $drivers->findAllOrdered(), 'ratings' => $drivers->ratingSummaries()]);
    }

    #[Route('/nouveau', name: 'driver_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $driver = new Driver();
        $form = $this->createForm(DriverType::class, $driver)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($driver);
            $this->entityManager->flush();
            $this->addFlash('success', 'Chauffeur créé.');

            return $this->redirectToRoute('driver_show', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/driver/form.html.twig', ['form' => $form, 'driver' => null]);
    }

    #[Route('/{id}', name: 'driver_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Driver $driver, RideRepository $rides, UserRepository $users, DriverRepository $drivers, DriverStatements $payroll, DriverStatementRepository $statements, ClockInterface $clock): Response
    {
        return $this->render('admin/driver/show.html.twig', [
            'driver' => $driver,
            'rides' => $rides->findForDriver($driver),
            'rating' => $drivers->ratingSummaries()[(int) $driver->getId()] ?? null,
            'checklist' => $driver->documentChecklist($clock->now()),
            'reviews' => $rides->findRatedForDriver($driver, 5),
            'currentEarnings' => $payroll->earnings($driver, $clock->now()),
            'statements' => $statements->findForDriver($driver),
            'account' => $users->findOneByDriver($driver),
            'accessForm' => $this->createForm(AccountAccessType::class, options: [
                'action' => $this->generateUrl('driver_access', ['id' => $driver->getId()]),
            ]),
        ]);
    }

    #[Route('/{id}/modifier', name: 'driver_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function edit(Request $request, Driver $driver): Response
    {
        $form = $this->createForm(DriverType::class, $driver)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'Chauffeur mis à jour.');

            return $this->redirectToRoute('driver_show', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/driver/form.html.twig', ['form' => $form, 'driver' => $driver]);
    }

    #[Route('/{id}/activation', name: 'driver_toggle', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function toggle(Request $request, Driver $driver): Response
    {
        if (!$this->isCsrfTokenValid('toggle', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $driver->setActive(!$driver->isActive());
        $this->entityManager->flush();
        $this->addFlash('success', $driver->isActive() ? 'Chauffeur réactivé.' : 'Chauffeur désactivé.');

        return $this->redirectToRoute('driver_show', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
    }
}
