<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dispatch\Unavailabilities;
use App\Dispatch\UnavailabilityConflict;
use App\Dispatch\UnavailabilityRequest;
use App\Entity\Driver;
use App\Form\UnavailabilityRequestType;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

trait HandlesUnavailabilities
{
    /**
     * @return FormInterface<UnavailabilityRequest>|null null quand l'indisponibilité a été enregistrée
     */
    private function handleUnavailabilityForm(Request $request, Driver $driver, Unavailabilities $unavailabilities, ClockInterface $clock): ?FormInterface
    {
        $form = $this->createForm(UnavailabilityRequestType::class, UnavailabilityRequest::wholeDay($clock->now()->modify('+1 day')))->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $form;
        }

        try {
            $unavailability = $unavailabilities->declare($driver, $form->getData());
        } catch (UnavailabilityConflict $e) {
            $form->addError(new FormError($e->getMessage()));

            return $form;
        }

        $this->addFlash('success', \sprintf(
            'Indisponibilité enregistrée du %s au %s.',
            $unavailability->getStartsAt()->format('d/m/Y H:i'),
            $unavailability->getEndsAt()->format('d/m/Y H:i'),
        ));

        return null;
    }
}
