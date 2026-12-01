<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class PasswordRequirements extends Compound
{
    public const int MIN_LENGTH = 12;

    public const string HELP = self::MIN_LENGTH.' caractères minimum, dont au moins une lettre, un chiffre et un caractère spécial.';

    /**
     * @param array<string, mixed> $options
     *
     * @return list<Assert\Sequentially>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Sequentially([
                new Assert\NotBlank(message: 'Le mot de passe est obligatoire.'),
                new Assert\Length(
                    min: self::MIN_LENGTH,
                    max: 4096,
                    minMessage: 'Le mot de passe doit faire au moins {{ limit }} caractères.',
                ),
                new Assert\Regex(
                    pattern: '/^(?=.*\p{L})(?=.*\p{N})(?=.*[^\p{L}\p{N}])/su',
                    message: 'Le mot de passe doit contenir au moins une lettre, un chiffre et un caractère spécial.',
                ),
                new Assert\NotCompromisedPassword(
                    message: 'Ce mot de passe apparaît dans des fuites de données connues. Choisissez-en un autre.',
                    skipOnError: true,
                ),
            ]),
        ];
    }
}
