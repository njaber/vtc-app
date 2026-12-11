<?php

declare(strict_types=1);

namespace App\Compliance;

use App\Compliance\Event\DriverDocumentExpiring;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Repository\DriverDocumentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class DriverDocuments
{
    public function __construct(
        private DocumentStorage $storage,
        private DriverDocumentRepository $documents,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function record(Driver $driver, DriverDocumentData $data): DriverDocument
    {
        if (null === $data->type || null === $data->expiresOn) {
            throw new \InvalidArgumentException('Document incomplet.');
        }

        $file = null === $data->file ? null : $this->storage->store($data->file);
        $document = $driver->getDocument($data->type);
        $now = $this->clock->now();

        if (null === $document) {
            $document = new DriverDocument($driver, $data->type, $data->expiresOn, $file, $now);
            $this->entityManager->persist($document);
        } else {
            $previous = $document->getFile();
            $document->renew($data->expiresOn, $file, $now);
            if (null !== $file && null !== $previous) {
                $this->storage->delete($previous);
            }
        }

        $this->entityManager->flush();

        return $document;
    }

    public function remove(DriverDocument $document): void
    {
        $file = $document->getFile();
        $document->getDriver()->removeDocument($document);
        $this->entityManager->remove($document);
        $this->entityManager->flush();

        if (null !== $file) {
            $this->storage->delete($file);
        }
    }

    public function sendExpiryAlerts(): int
    {
        $now = $this->clock->now();
        $sent = 0;

        foreach ($this->documents->findExpiringWithoutAlert($now->modify(DriverDocument::EXPIRY_WARNING)) as $document) {
            if (!$document->needsExpiryAlert($now)) {
                continue;
            }
            $document->markExpiryAlertSent($now);
            $this->entityManager->flush();
            $this->eventDispatcher->dispatch(new DriverDocumentExpiring($document));
            ++$sent;
        }

        return $sent;
    }
}
