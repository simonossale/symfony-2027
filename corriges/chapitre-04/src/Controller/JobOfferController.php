<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\{
    AbstractController
};
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class JobOfferController extends AbstractController
{
    #[Route('/offers', name: 'offers', methods: ['GET'])]
    public function index(): Response
    {
        return new Response('<h1>Offres d’emploi</h1>');
    }

    #[Route('/offers/{id}', name: 'offer_show',
        requirements: ['id' => '[1-9][0-9]*'],
        methods: ['GET'])]
    public function show(int $id): Response
    {
        $titles = [42 => 'Développeur PHP',
            43 => 'Data Analyst'];

        if (!isset($titles[$id])) {
            return new Response(
                'Offre introuvable', 404
            );
        }

        return new Response($titles[$id], 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    #[Route('/api/offers', name: 'offers_api',
        methods: ['GET'])]
    public function api(Request $request): JsonResponse
    {
        $city = $request->query->getString('city');
        $offers = [
            ['id' => 42, 'title' => 'Développeur PHP',
                'city' => 'Rabat'],
            ['id' => 43, 'title' => 'Data Analyst',
                'city' => 'Casablanca'],
        ];

        $filtered = array_values(array_filter(
            $offers,
            fn (array $offer): bool => $city === ''
                || $offer['city'] === $city
        ));

        return new JsonResponse($filtered);
    }

    #[Route('/offer-link', name: 'offer_link',
        methods: ['GET'])]
    public function link(): Response
    {
        $url = $this->generateUrl(
            'offer_show', ['id' => 42]
        );
        return new Response($url);
    }

    #[Route('/jobs', name: 'legacy_jobs',
        methods: ['GET'])]
    public function legacy(): Response
    {
        return $this->redirectToRoute('offers');
    }

    #[Route('/offers/latest', name: 'offers_latest',
        methods: ['GET'])]
    public function latest(): Response
    {
        return $this->redirectToRoute(
            'offer_show', ['id' => 43]
        );
    }
}
