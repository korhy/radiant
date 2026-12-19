<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Experience;
use App\Validator\TagsJson;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

final class ExperienceCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Experience::class;
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('company'),
            TextField::new('position'),
            TextareaField::new('description'),
            TextField::new('url'),
            DateField::new('startDate'),
            DateField::new('endDate'),
            TextareaField::new('jsonTags')
                ->setHelp(TagsJson::EXAMPLE)
                ->setRequired(false)
                ->setFormTypeOption('constraints', [new TagsJson()]),
        ];
    }
}
