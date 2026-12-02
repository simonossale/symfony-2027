<?php

namespace App\Controller;

use App\Repository\CompanyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CompanySearchController extends AbstractController
{
    #[Route('/learning/companies', name: 'learning_companies')]
    public function index(Request $request,
        CompanyRepository $repository): Response
    {
        $term = $request->query->getString('q');
        $companies = $repository->searchByName($term);

        return $this->render('company/search.html.twig', [
            'companies' => $companies, 'term' => $term,
        ]);
    }
}
