<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `audit_action_label(code)`: what an audit-log action is called for a person. Codes form an open set (modules add
 * their own, `schema.migrate.failed`, `admin.queue.process_now`); the well-known ones have a text in the
 * `audit_log` domain (`audit_log.action_label.<code with dots as underscores>`), every other code is made readable
 * (`Schema · migrate · failed`) instead of shown raw.
 */
final class AuditActionLabelExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[AsTwigFunction('audit_action_label')]
    public function label(string $code): string
    {
        $id = 'audit_log.action_label.' . strtolower(str_replace('.', '_', $code));
        if ($this->translator instanceof TranslatorBagInterface) {
            $catalogue = $this->translator->getCatalogue();
            if ($catalogue->has($id, 'audit_log')) {
                return $this->translator->trans($id, [], 'audit_log');
            }
        }

        $words = str_replace(['_', '-'], ' ', $code);

        return ucfirst(str_replace('.', ' · ', $words));
    }
}
