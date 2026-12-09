<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\RegistrationType;
use App\Security\AccountAlreadyExists;
use App\Security\AccountProvisioner;
use App\Security\Registration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, AccountProvisioner $provisioner, Security $security): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_after_login');
        }

        $registration = new Registration();
        $form = $this->createForm(RegistrationType::class, $registration)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $provisioner->register($registration);
                $security->login($user, 'form_login', 'main');
                $this->addFlash('success', \sprintf('Bienvenue ! Confirmez votre adresse avec le lien envoyé à %s pour pouvoir réserver.', $user->getEmail()));

                return $this->redirectToRoute('account_index', status: Response::HTTP_SEE_OTHER);
            } catch (AccountAlreadyExists $e) {
                $form->get('email')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('site/register.html.twig', ['form' => $form]);
    }
}
