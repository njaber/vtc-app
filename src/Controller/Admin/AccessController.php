<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Customer;
use App\Entity\Driver;
use App\Form\AccountAccessType;
use App\Security\AccountAlreadyExists;
use App\Security\AccountProvisioner;
use App\Security\NewPassword;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class AccessController extends AbstractController
{
    public function __construct(
        private readonly AccountProvisioner $provisioner,
    ) {
    }

    #[Route('/admin/chauffeurs/{id}/acces', name: 'driver_access', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function driver(Request $request, Driver $driver): Response
    {
        $access = new NewPassword();
        $form = $this->createForm(AccountAccessType::class, $access)->handleRequest($request);

        if ($this->isValid($form)) {
            $this->tryCreate(fn () => $this->provisioner->createForDriver($driver, (string) $access->plainPassword), (string) $driver->getEmail());
        }

        return $this->redirectToRoute('driver_show', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/admin/clients/{id}/acces', name: 'customer_access', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function customer(Request $request, Customer $customer): Response
    {
        $access = new NewPassword();
        $form = $this->createForm(AccountAccessType::class, $access)->handleRequest($request);

        if ($this->isValid($form)) {
            $this->tryCreate(fn () => $this->provisioner->createForCustomer($customer, (string) $access->plainPassword), (string) $customer->getEmail());
        }

        return $this->redirectToRoute('customer_show', ['id' => $customer->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param FormInterface<NewPassword> $form
     */
    private function isValid(FormInterface $form): bool
    {
        if ($form->isSubmitted() && $form->isValid()) {
            return true;
        }

        foreach ($form->getErrors(true) as $error) {
            $this->addFlash('error', $error->getMessage());
        }

        return false;
    }

    private function tryCreate(callable $create, string $email): void
    {
        try {
            $create();
            $this->addFlash('success', \sprintf('Accès créé : connexion avec %s.', $email));
        } catch (AccountAlreadyExists $e) {
            $this->addFlash('error', $e->getMessage());
        }
    }
}
