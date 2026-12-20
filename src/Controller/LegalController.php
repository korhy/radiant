<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LegalController extends AbstractController
{
    #[Route('/mentions-legales', name: 'legal')]
    public function index(): Response
    {
        return $this->render('legal/index.html.twig');
    }

    #[Route('/conditions-utilisation', name: 'terms')]
    public function terms(): Response
    {
        return $this->render('legal/terms.html.twig');
    }
}
