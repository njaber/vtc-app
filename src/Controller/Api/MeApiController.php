<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class MeApiController extends AbstractController
{
    #[Route('/api/v1/moi', name: 'api_me', methods: ['GET'], format: 'json')]
    #[OA\Get(summary: 'Compte associé au jeton')]
    #[OA\Tag(name: 'Compte')]
    #[OA\Response(
        response: 200,
        description: 'Le compte',
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'email', type: 'string'),
            new OA\Property(property: 'profile', type: 'string', enum: ['admin', 'driver', 'customer']),
            new OA\Property(property: 'name', type: 'string', nullable: true),
            new OA\Property(property: 'emailVerified', type: 'boolean'),
        ]),
    )]
    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        $person = $user->getCustomer() ?? $user->getDriver();

        return $this->json([
            'email' => $user->getEmail(),
            'profile' => match (true) {
                null !== $user->getDriver() => 'driver',
                null !== $user->getCustomer() => 'customer',
                default => 'admin',
            },
            'name' => $person?->getFullName(),
            'emailVerified' => $user->isEmailVerified(),
        ]);
    }
}
