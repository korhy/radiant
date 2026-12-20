<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\SiteContent;
use App\Repository\SiteContentRepository;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Loads its own data: it sits in the base layout, so no controller can be relied on to provide it.
 */
#[AsTwigComponent]
final readonly class SiteFooter
{
    public function __construct(
        private SiteContentRepository $siteContentRepository,
    ) {
    }

    public function getSiteContent(): ?SiteContent
    {
        return $this->siteContentRepository->findCurrent();
    }
}
