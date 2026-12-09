<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(
        #[Autowire(env: 'float:APP_PICKUP_FEE')]
        float $pickupFee,
        #[Autowire(env: 'float:APP_PRICE_PER_KM')]
        float $pricePerKm,
        #[Autowire(env: 'float:APP_MINIMUM_FARE')]
        float $minimumFare,
        #[Autowire(env: 'float:APP_AIRPORT_FLAT_PRICE')]
        float $airportFlatPrice,
    ): Response {
        return $this->render('site/home.html.twig', [
            'pickupFee' => $pickupFee,
            'pricePerKm' => $pricePerKm,
            'minimumFare' => $minimumFare,
            'airportFlatPrice' => $airportFlatPrice,
        ]);
    }
}
