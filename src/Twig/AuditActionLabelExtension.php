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
 *
 * `audit_entity_label(type)`: the same for the record type of an entry (`CrisisTeam` → „Krisenteam“); every type the
 * subscriber audits has a text (contract test), any other type is split into words.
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

    /** The name of a changed field in the old/new values of an entry (`is_active` → „Aktiv“); an unknown one is split into words. */
    #[AsTwigFunction('audit_field_label')]
    public function fieldLabel(string $key): string
    {
        $snake = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key));
        $id = 'audit_log.field_label.' . $snake;
        if ($this->translator instanceof TranslatorBagInterface && $this->translator->getCatalogue()->has($id, 'audit_log')) {
            return $this->translator->trans($id, [], 'audit_log');
        }

        return ucfirst(str_replace('_', ' ', $snake));
    }

    #[AsTwigFunction('audit_entity_label')]
    public function entityLabel(?string $type): string
    {
        if ($type === null || $type === '') {
            return '';
        }
        // Some entries carry the class name (`App\Entity\AuditFreeze`): the record type is its last segment.
        $type = substr($type, (int) strrpos('\\' . $type, '\\'));
        $snake = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '_', $type));
        $id = 'audit_log.entity_label.' . $snake;
        if ($this->translator instanceof TranslatorBagInterface && $this->translator->getCatalogue()->has($id, 'audit_log')) {
            return $this->translator->trans($id, [], 'audit_log');
        }

        return str_replace('_', ' ', ucfirst($snake));
    }
}
