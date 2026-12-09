<?php

declare(strict_types=1);

namespace App\Controller\Account;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Form\ApiTokenType;
use App\Security\ApiTokenIssuer;
use App\Security\ApiTokenRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/mon-compte/api/jetons')]
final class ApiTokenController extends AbstractController
{
    #[Route('', name: 'account_api_token_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] User $user, ApiTokenIssuer $issuer): Response
    {
        $tokenRequest = new ApiTokenRequest();
        $form = $this->createForm(ApiTokenType::class, $tokenRequest)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainToken = $issuer->issue($user, (string) $tokenRequest->name, 0 === $tokenRequest->validForDays ? null : $tokenRequest->validForDays);
            $this->addFlash('api_token', $plainToken);
        } else {
            $this->addFlash('error', 'Donnez un nom au jeton (80 caractères au plus).');
        }

        return $this->redirect($this->generateUrl('account_index').'#api', Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/revoquer', name: 'account_api_token_revoke', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function revoke(Request $request, ApiToken $token, #[CurrentUser] User $user, ApiTokenIssuer $issuer): Response
    {
        if ($token->getUser() !== $user) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('api-token-revoke', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $issuer->revoke($token);
        $this->addFlash('success', \sprintf('Jeton « %s » révoqué.', $token->getName()));

        return $this->redirect($this->generateUrl('account_index').'#api', Response::HTTP_SEE_OTHER);
    }
}
