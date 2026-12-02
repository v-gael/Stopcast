<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Device;
use App\Entity\DisplayConfiguration;
use App\Entity\Quay;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * @extends AbstractType<DisplayConfiguration>
 */
final class DisplayConfigurationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $configuration = $builder->getData();
        $editing = $configuration instanceof DisplayConfiguration;

        $builder
            ->add('quay', QuayAutocompleteField::class, [
                'help' => 'Les destinations desservies aident à choisir le bon sens de circulation.',
                'constraints' => [new NotNull(message: 'Choisissez un quai.')],
                'extra_options' => $editing ? ['kept_quay' => $configuration->getQuay()->getId()] : [],
            ])
            ->add('label', TextType::class, [
                'label' => 'Libellé',
                'help' => 'Facultatif. Affiché à la place du nom du quai, par exemple « Vers le centre ».',
                'required' => false,
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'Affiché',
                'help' => 'Masqué, le quai sort de la rotation sans être supprimé.',
                'required' => false,
                'block_prefix' => 'switch',
                ...($editing ? [] : ['data' => true]),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DisplayConfiguration::class,
            'device' => null,
            'empty_data' => static function (FormInterface $form): ?DisplayConfiguration {
                $device = $form->getConfig()->getOption('device');
                $quay = $form->get('quay')->getData();

                return $device instanceof Device && $quay instanceof Quay ? new DisplayConfiguration($device, $quay) : null;
            },
        ]);
        $resolver->setAllowedTypes('device', [Device::class, 'null']);
    }
}
