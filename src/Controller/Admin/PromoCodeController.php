<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\PromoCode;
use App\Form\PromoCodeType;
use App\Repository\PromoCodeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/codes-promo')]
final class PromoCodeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'promo_code_index', methods: ['GET'])]
    public function index(PromoCodeRepository $promoCodes, ClockInterface $clock): Response
    {
        return $this->render('admin/promo_code/index.html.twig', [
            'promoCodes' => $promoCodes->findAllOrdered(),
            'discountTotals' => $promoCodes->discountTotalsCents(),
            'now' => $clock->now(),
        ]);
    }

    #[Route('/nouveau', name: 'promo_code_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        return $this->handleForm($request, new PromoCode(), 'Code promo créé.');
    }

    #[Route('/{id}/modifier', name: 'promo_code_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function edit(Request $request, PromoCode $promoCode): Response
    {
        return $this->handleForm($request, $promoCode, 'Code promo mis à jour.');
    }

    #[Route('/{id}/activation', name: 'promo_code_toggle', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function toggle(Request $request, PromoCode $promoCode): Response
    {
        if (!$this->isCsrfTokenValid('promo-code-toggle', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $promoCode->setActive(!$promoCode->isActive());
        $this->entityManager->flush();
        $this->addFlash('success', \sprintf('Code %s %s.', $promoCode->getCode(), $promoCode->isActive() ? 'réactivé' : 'désactivé'));

        return $this->redirectToRoute('promo_code_index', status: Response::HTTP_SEE_OTHER);
    }

    private function handleForm(Request $request, PromoCode $promoCode, string $successMessage): Response
    {
        $form = $this->createForm(PromoCodeType::class, $promoCode, ['code_locked' => $promoCode->getUsesCount() > 0])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($promoCode);
            $this->entityManager->flush();
            $this->addFlash('success', $successMessage);

            return $this->redirectToRoute('promo_code_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/promo_code/form.html.twig', ['form' => $form, 'promoCode' => $promoCode]);
    }
}
