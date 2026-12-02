<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class LearningController extends AbstractController
{
    #[Route('/learning', name: 'learning_home', methods: ['GET'])]
    public function index(): Response
    {
        $title = 'Offres d’emploi';
        $offers = ['Développeur PHP', 'Développeur React'];

        return $this->render('learning/index.html.twig', [
            'title' => $title,
            'offers' => $offers,
        ]);
    }

    #[Route('/learning/offers/{id}', name: 'learning_offer',
        requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): Response
    {
        return new Response('Offre n° '.$id);
    }

    #[Route('/learning/search', name: 'learning_search')]
    public function search(Request $request): JsonResponse
    {
        $city = $request->query->get('city', '');
        return new JsonResponse(['city' => $city]);
    }
}
