<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AuditCategory;
use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/journal')]
final class AuditLogController extends AbstractController
{
    #[Route('', name: 'audit_log_index', methods: ['GET'])]
    public function index(
        AuditLogRepository $auditLogs,
        #[MapQueryParameter]
        ?AuditCategory $categorie = null,
        #[MapQueryParameter]
        ?string $q = null,
        #[MapQueryParameter(options: ['min_range' => 1])]
        int $page = 1,
    ): Response {
        $entries = $auditLogs->search($categorie, $q, $page);
        $hasNext = \count($entries) > AuditLogRepository::PAGE_SIZE;

        return $this->render('admin/audit/index.html.twig', [
            'entries' => \array_slice($entries, 0, AuditLogRepository::PAGE_SIZE),
            'categories' => AuditCategory::cases(),
            'currentCategory' => $categorie,
            'q' => $q,
            'page' => $page,
            'hasNext' => $hasNext,
        ]);
    }
}
