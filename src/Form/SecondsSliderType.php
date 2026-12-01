<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;

/**
 * @extends AbstractType<int>
 */
final class SecondsSliderType extends AbstractType
{
    public function getParent(): string
    {
        return IntegerType::class;
    }
}
