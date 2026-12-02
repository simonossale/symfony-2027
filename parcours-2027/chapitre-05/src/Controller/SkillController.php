<?php

namespace App\Controller;

use App\Entity\Skill;
use App\Form\SkillType;
use App\Repository\SkillRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SkillController extends AbstractController
{
    #[Route('/skills/new', name: 'skill_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em,
        SkillRepository $repository): Response
    {
        $skill = new Skill();
        $form = $this->createForm(SkillType::class, $skill);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($skill);
            $em->flush();
            return $this->redirectToRoute('skill_new');
        }

        return $this->render('skill/new.html.twig', [
            'form' => $form,
            'skills' => $repository->findAll(),
        ]);
    }
}
