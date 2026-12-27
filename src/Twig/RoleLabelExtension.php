<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `role_label('ROLE_ADMIN')`: the name a person knows ("Administrator"). Self-made roles and unknown codes keep their name.
 */
final class RoleLabelExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[AsTwigFunction('role_label')]
    public function label(string $name): string
    {
        if (!str_starts_with($name, 'ROLE_') || !$this->translator instanceof TranslatorBagInterface) {
            return $name;
        }
        $id = 'user.role.' . strtolower(substr($name, 5));

        return $this->translator->getCatalogue()->has($id, 'user') ? $this->translator->trans($id, [], 'user') : $name;
    }
}
