<?php

namespace App\Controller;

use App\Service\TitleFormatter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ServiceDemoController
{
    #[Route('/learning/service', name: 'learning_service')]
    public function index(TitleFormatter $formatter): Response
    {
        $title = '  Développeur PHP  ';
        $result = $formatter->format($title);

        return new Response($result);
    }
}
