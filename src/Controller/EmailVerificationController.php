<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Notification\Message\AccountEmailType;
use App\Notification\Message\SendAccountEmail;
use App\Repository\UserRepository;
use App\Security\AccountProvisioner;
use App\Security\InvalidAccountLink;
use App\Security\SignedAccountLinks;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class EmailVerificationController extends AbstractController
{
    #[Route('/verifier-email', name: 'app_verify_email', methods: ['GET'])]
    public function verify(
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
            $links->checkEmailVerification($user, $expires, $hash);
            $provisioner->verifyEmail($user);
            $this->addFlash('success', 'Adresse e-mail confirmée. Vous pouvez réserver vos courses.');
        } catch (InvalidAccountLink $e) {
            if (null === $user || !$user->isEmailVerified()) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->redirectToRoute(null !== $this->getUser() ? 'account_index' : 'app_login', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/mon-compte/verification/renvoyer', name: 'account_resend_verification', methods: ['POST'])]
    public function resend(Request $request, #[CurrentUser] User $user, MessageBusInterface $bus): Response
    {
        if (!$this->isCsrfTokenValid('resend-verification', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (!$user->isEmailVerified()) {
            $bus->dispatch(new SendAccountEmail((int) $user->getId(), AccountEmailType::EmailVerification));
            $this->addFlash('success', \sprintf('Un nouveau lien de confirmation a été envoyé à %s.', $user->getEmail()));
        }

        return $this->redirectToRoute('account_index', status: Response::HTTP_SEE_OTHER);
    }
}
