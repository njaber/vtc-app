<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\TwoFactor\InvalidTwoFactorCode;
use App\Security\TwoFactor\TwoFactorSetup;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/securite')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class TwoFactorController extends AbstractController
{
    public function __construct(
        private readonly TwoFactorSetup $setup,
    ) {
    }

    #[Route('', name: 'app_security_settings', methods: ['GET'])]
    public function settings(Request $request, #[CurrentUser] User $user): Response
    {
        $secret = $user->isTotpAuthenticationEnabled() ? null : $this->setup->pendingSecret($request->getSession());

        return $this->render('security/settings.html.twig', [
            'user' => $user,
            'secret' => $secret,
            'qr_code' => null === $secret ? null : $this->setup->qrCode($user, $secret),
        ]);
    }

    #[Route('/activer', name: 'app_two_factor_enable', methods: ['POST'])]
    public function enable(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->apply($request, function (string $code) use ($request, $user): void {
            $this->addFlash('backup_codes', $this->setup->enable($user, $request->getSession(), $code));
            $this->addFlash('success', 'Double authentification activée.');
        });
    }

    #[Route('/desactiver', name: 'app_two_factor_disable', methods: ['POST'])]
    public function disable(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->apply($request, function (string $code) use ($user): void {
            $this->setup->disable($user, $code);
            $this->addFlash('success', 'Double authentification désactivée.');
        });
    }

    #[Route('/codes-de-secours', name: 'app_two_factor_backup_codes', methods: ['POST'])]
    public function backupCodes(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->apply($request, function (string $code) use ($user): void {
            $this->addFlash('backup_codes', $this->setup->regenerateBackupCodes($user, $code));
            $this->addFlash('success', 'Nouveaux codes de secours générés.');
        });
    }

    /**
     * @param \Closure(string): void $action
     */
    private function apply(Request $request, \Closure $action): Response
    {
        if (!$this->isCsrfTokenValid('two-factor-settings', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $action($request->getPayload()->getString('code'));
        } catch (InvalidTwoFactorCode $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_security_settings', status: Response::HTTP_SEE_OTHER);
    }
}
