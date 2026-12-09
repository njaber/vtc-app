<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Customer;
use App\Form\AccountAccessType;
use App\Form\CustomerType;
use App\Repository\CustomerRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/clients')]
final class CustomerController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'customer_index', methods: ['GET'])]
    public function index(CustomerRepository $customers, #[MapQueryParameter] ?string $q = null): Response
    {
        return $this->render('admin/customer/index.html.twig', [
            'customers' => $customers->search($q),
            'q' => $q,
        ]);
    }

    #[Route('/nouveau', name: 'customer_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $customer = new Customer();
        $form = $this->createForm(CustomerType::class, $customer)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($customer);
            $this->entityManager->flush();
            $this->addFlash('success', 'Client créé.');

            return $this->redirectToRoute('customer_show', ['id' => $customer->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/customer/form.html.twig', ['form' => $form, 'customer' => null]);
    }

    #[Route('/{id}', name: 'customer_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Customer $customer, UserRepository $users): Response
    {
        return $this->render('admin/customer/show.html.twig', [
            'customer' => $customer,
            'account' => $users->findOneByCustomer($customer),
            'accessForm' => $this->createForm(AccountAccessType::class, options: [
                'action' => $this->generateUrl('customer_access', ['id' => $customer->getId()]),
            ]),
        ]);
    }

    #[Route('/{id}/modifier', name: 'customer_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function edit(Request $request, Customer $customer): Response
    {
        $form = $this->createForm(CustomerType::class, $customer)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'Client mis à jour.');

            return $this->redirectToRoute('customer_show', ['id' => $customer->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/customer/form.html.twig', ['form' => $form, 'customer' => $customer]);
    }

    #[Route('/{id}/supprimer', name: 'customer_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function delete(Request $request, Customer $customer): Response
    {
        if (!$this->isCsrfTokenValid('delete', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (!$customer->getRides()->isEmpty()) {
            $this->addFlash('error', 'Ce client a des courses : il ne peut pas être supprimé.');

            return $this->redirectToRoute('customer_show', ['id' => $customer->getId()], Response::HTTP_SEE_OTHER);
        }

        $this->entityManager->remove($customer);
        $this->entityManager->flush();
        $this->addFlash('success', 'Client supprimé.');

        return $this->redirectToRoute('customer_index', status: Response::HTTP_SEE_OTHER);
    }
}
