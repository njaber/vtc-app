<?php

declare(strict_types=1);

namespace App\Compliance;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

final readonly class DocumentStorage
{
    private Filesystem $filesystem;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/documents/%kernel.environment%')]
        private string $directory,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function store(UploadedFile $upload): StoredFile
    {
        $mimeType = $upload->getMimeType() ?? 'application/octet-stream';
        $name = \sprintf('%s.%s', bin2hex(random_bytes(16)), $upload->guessExtension() ?? 'bin');
        $upload->move($this->directory, $name);

        return new StoredFile($name, $upload->getClientOriginalName(), $mimeType);
    }

    public function path(StoredFile $file): string
    {
        $path = $this->directory.'/'.basename($file->name);
        if (!is_file($path)) {
            throw new \RuntimeException(\sprintf('Fichier introuvable : %s.', $file->name));
        }

        return $path;
    }

    public function response(StoredFile $file, string $fallbackName): BinaryFileResponse
    {
        $response = new BinaryFileResponse($this->path($file), headers: ['Content-Type' => $file->mimeType]);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $file->originalName, $fallbackName);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function delete(StoredFile $file): void
    {
        $this->filesystem->remove($this->directory.'/'.basename($file->name));
    }
}
