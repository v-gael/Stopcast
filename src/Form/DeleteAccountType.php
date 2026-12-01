<?php

declare(strict_types=1);

namespace App\Form;

use App\Validator\CurrentPassword;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<array{currentPassword: string}>
 */
final class DeleteAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'constraints' => [new CurrentPassword()],
                'attr' => ['autocomplete' => 'current-password'],
            ])
        ;
    }
}
