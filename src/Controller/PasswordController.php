<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\ForgotPasswordType;
use App\Form\NewPasswordType;
use App\Notification\Message\AccountEmailType;
use App\Notification\Message\SendAccountEmail;
use App\Repository\UserRepository;
use App\Security\AccountProvisioner;
use App\Security\InvalidAccountLink;
use App\Security\NewPassword;
use App\Security\PasswordResetRequest;
use App\Security\SignedAccountLinks;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class PasswordController extends AbstractController
{
    #[Route('/mot-de-passe-oublie', name: 'app_forgot_password', methods: ['GET', 'POST'])]
    public function forgot(
        Request $request,
        UserRepository $users,
        MessageBusInterface $bus,
        RateLimiterFactoryInterface $passwordResetLimiter,
    ): Response {
        $resetRequest = new PasswordResetRequest();
        $form = $this->createForm(ForgotPasswordType::class, $resetRequest)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = mb_strtolower(trim((string) $resetRequest->email));
            $limiter = $passwordResetLimiter->create($email.'|'.$request->getClientIp());

            if ($limiter->consume()->isAccepted() && null !== $user = $users->findOneBy(['email' => $email])) {
                $bus->dispatch(new SendAccountEmail((int) $user->getId(), AccountEmailType::PasswordReset));
            }

            $this->addFlash('success', 'Si un compte correspond à cette adresse, un lien de réinitialisation vient d\'être envoyé. Il est valable une heure.');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/forgot_password.html.twig', ['form' => $form]);
    }

    #[Route('/mot-de-passe/nouveau', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(
        Request $request,
        UserRepository $users,
        SignedAccountLinks $links,
        AccountProvisioner $provisioner,
        #[MapQueryParameter]
        int $id,
        #[MapQueryParameter]
        int $expires,
        #[MapQueryParameter]
        string $hash,
    ): Response {
        $user = $users->find($id);

        try {
            if (null === $user) {
                throw InvalidAccountLink::create();
            }
            $links->checkPasswordReset($user, $expires, $hash);
        } catch (InvalidAccountLink $e) {
            $this->addFlash('error', $e->getMessage().' Faites une nouvelle demande.');

            return $this->redirectToRoute('app_forgot_password', status: Response::HTTP_SEE_OTHER);
        }

        $newPassword = new NewPassword();
        $form = $this->createForm(NewPasswordType::class, $newPassword)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $provisioner->changePassword($user, (string) $newPassword->plainPassword);
            $this->addFlash('success', 'Votre mot de passe a été modifié. Vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/reset_password.html.twig', ['form' => $form]);
    }
}
