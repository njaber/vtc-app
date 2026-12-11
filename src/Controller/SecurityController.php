<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_after_login');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/connexion/suite', name: 'app_after_login', methods: ['GET'])]
    public function afterLogin(): Response
    {
        return match (true) {
            $this->isGranted('IS_AUTHENTICATED_2FA_IN_PROGRESS') => $this->redirectToRoute('2fa_login'),
            $this->isGranted('ROLE_ADMIN') => $this->redirectToRoute('app_dashboard'),
            $this->isGranted('ROLE_DRIVER') => $this->redirectToRoute('driver_area_index'),
            $this->isGranted('ROLE_CUSTOMER') => $this->redirectToRoute('account_index'),
            default => $this->redirectToRoute('app_home'),
        };
    }

    #[Route('/deconnexion', name: 'app_logout', methods: ['GET', 'POST'])]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le pare-feu.');
    }
}
