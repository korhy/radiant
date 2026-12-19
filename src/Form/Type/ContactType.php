<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\DTO\ContactDTO;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ContactType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Nom',
                'empty_data' => '',
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'empty_data' => '',
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Message',
                'empty_data' => '',
            ])
            // Honeypot: invisible to visitors, filled in by the bots that complete every field.
            ->add('website', TextType::class, [
                'label' => 'Laissez ce champ vide',
                'mapped' => false,
                'required' => false,
                'attr' => ['tabindex' => '-1', 'autocomplete' => 'off'],
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'Envoyer',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Without data_class, the constraints carried by the DTO are never
        // attached to the form.
        $resolver->setDefaults(['data_class' => ContactDTO::class]);
    }
}
