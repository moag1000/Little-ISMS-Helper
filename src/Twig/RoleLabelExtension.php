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

    /** What the role allows, in the language of the page; a self-made role keeps the text its author wrote. */
    #[AsTwigFunction('role_description')]
    public function description(string $name, ?string $stored): string
    {
        if (str_starts_with($name, 'ROLE_') && $this->translator instanceof TranslatorBagInterface) {
            // The same texts the role administration shows for the system roles.
            $id = 'role_management.description.system.' . $name;
            if ($this->translator->getCatalogue()->has($id, 'role_management')) {
                return $this->translator->trans($id, [], 'role_management');
            }
        }

        return (string) $stored;
    }

    /** A permission as a person reads it ("Risiken: Ansehen"); a code the catalogue does not know keeps its name. */
    #[AsTwigFunction('permission_label')]
    public function permissionLabel(\App\Entity\Permission $permission): string
    {
        if (!$this->translator instanceof TranslatorBagInterface) {
            return (string) $permission->getName();
        }
        $catalogue = $this->translator->getCatalogue();
        $module = 'role_management.permissions.module.' . $permission->getModule();
        $action = 'role_management.permissions.action.' . $permission->getAction();
        if (!$catalogue->has($module, 'role_management') || !$catalogue->has($action, 'role_management')) {
            return (string) $permission->getName();
        }

        return $this->translator->trans($module, [], 'role_management') . ': ' . $this->translator->trans($action, [], 'role_management');
    }
}
