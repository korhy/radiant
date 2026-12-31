<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\App;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

final class AppCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return App::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('slug'),
            TextField::new('label'),
            TextField::new('route')->setHelp('Symfony route name, for a mini-app hosted here. Leave empty when a URL is set.'),
            UrlField::new('url')->setHelp('https:// address, for an app hosted elsewhere. Leave empty when a route is set.'),
            BooleanField::new('underConstruction')->setHelp('Shows "En construction" under the name of the app.'),
            TextareaField::new('description'),
            IntegerField::new('position'),
            TextareaField::new('jsonTechStack')->setHelp('[{"name": "Symfony", "category": "Backend"}]'),
            TextareaField::new('jsonChallenges')->setHelp('[{"title": "...", "description": "..."}]'),
            TextareaField::new('jsonImprovements')->setHelp('[{"description": "..."}]'),
            TextareaField::new('jsonResources')->setHelp('[{"label": "GitHub", "url": "https://..."}]'),
        ];
    }
}
