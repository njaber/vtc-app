<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Compliance\DocumentStorage;
use App\Compliance\DriverDocumentData;
use App\Compliance\DriverDocuments;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Form\DriverDocumentDataType;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/chauffeurs')]
final class DriverDocumentController extends AbstractController
{
    #[Route('/{id}/documents', name: 'driver_document_index', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function index(Request $request, Driver $driver, DriverDocuments $documents, ClockInterface $clock): Response
    {
        $form = $this->createForm(DriverDocumentDataType::class, new DriverDocumentData())->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $document = $documents->record($driver, $form->getData());
            $this->addFlash('success', \sprintf('%s enregistré, valable jusqu\'au %s.', $document->getType()->label(), $document->getExpiresOn()->format('d/m/Y')));

            return $this->redirectToRoute('driver_document_index', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/driver/documents.html.twig', [
            'driver' => $driver,
            'checklist' => $driver->documentChecklist($clock->now()),
            'form' => $form,
        ]);
    }

    #[Route('/documents/{id}/fichier', name: 'driver_document_file', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function download(DriverDocument $document, DocumentStorage $storage): Response
    {
        return self::fileResponse($document, $storage) ?? throw $this->createNotFoundException('Aucun justificatif pour ce document.');
    }

    #[Route('/documents/{id}/supprimer', name: 'driver_document_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function delete(Request $request, DriverDocument $document, DriverDocuments $documents): Response
    {
        if (!$this->isCsrfTokenValid('delete', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $driver = $document->getDriver();
        $documents->remove($document);
        $this->addFlash('success', \sprintf('%s supprimé.', $document->getType()->label()));

        return $this->redirectToRoute('driver_document_index', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
    }

    public static function fileResponse(DriverDocument $document, DocumentStorage $storage): ?BinaryFileResponse
    {
        $file = $document->getFile();
        if (null === $file) {
            return null;
        }

        $response = new BinaryFileResponse($storage->path($file), headers: ['Content-Type' => $file->mimeType]);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $file->originalName, \sprintf('document-%d', $document->getId()));
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
