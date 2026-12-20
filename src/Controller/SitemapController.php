<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\AppRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SitemapController extends AbstractController
{
    private const PAGES = ['homepage', 'contact', 'legal', 'terms', 'sitemap_page'];

    #[Route('/sitemap.xml', name: 'sitemap', format: 'xml')]
    public function sitemap(AppRepository $appRepository): Response
    {
        return $this->render('sitemap/sitemap.xml.twig', [
            'pages' => self::PAGES,
            'apps' => $appRepository->findAllOrderedByPosition(),
        ]);
    }

    #[Route('/plan-du-site', name: 'sitemap_page')]
    public function page(AppRepository $appRepository): Response
    {
        return $this->render('sitemap/index.html.twig', [
            'apps' => $appRepository->findAllOrderedByPosition(),
        ]);
    }

    /**
     * Cloudflare prepends its own rules for AI crawlers to this file.
     */
    #[Route('/robots.txt', name: 'robots', format: 'txt')]
    public function robots(): Response
    {
        return $this->render('sitemap/robots.txt.twig');
    }
}
