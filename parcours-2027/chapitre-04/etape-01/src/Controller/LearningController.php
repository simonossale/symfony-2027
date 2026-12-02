<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LearningController
{
    #[Route('/learning', name: 'learning_home')]
    public function index(): Response
    {
        $message = 'Bienvenue sur Horizon Emploi';

        return new Response($message);
    }
}
