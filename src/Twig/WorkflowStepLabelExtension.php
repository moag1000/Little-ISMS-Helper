<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Humanises snake_case workflow-step names emitted by the regulatory
 * workflow definitions ({@see \App\Command\GenerateRegulatoryWorkflowsCommand}) into plain-language
 * labels and descriptions for the approval-screen and approver-emails.
 *
 * German
 * Fachbereichsleiter:in saw raw `ciso_review` / `top_mgmt_signoff` step
 * identifiers in the approval UI. Without humanisation, the approver could
 * not tell what the step actually meant. This filter reads `workflow.step_label.*`
 * and `workflow.step_description.*` from the `workflows` translation domain
 * and falls back to a humanised version of the snake_case key when no
 * translation exists (so brand-new step names emit a sensible default).
 *
 * Twig usage:
 *   {{ step.name|workflow_step_label }}
 *   {{ step.name|workflow_step_description }}
 */
final class WorkflowStepLabelExtension extends AbstractExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('workflow_step_label', $this->label(...)),
            new TwigFilter('workflow_step_description', $this->description(...)),
            new TwigFilter('workflow_name_label', $this->name(...)),
            new TwigFilter('workflow_text_label', $this->text(...)),
        ];
    }

    public function label(?string $stepName): string
    {
        if ($stepName === null || $stepName === '') {
            return '';
        }
        $key = 'workflow.step_label.' . $stepName;
        $translated = $this->translator->trans($key, [], 'workflows');
        if ($translated !== $key) {
            return $translated;
        }
        // Regulatory chains carry readable English names ("Immediate Response (CISO)"): the word of the language, else as written.
        $named = $this->translated('workflow.step_name.', $stepName);
        if ($named !== null) {
            return $named;
        }

        return str_contains($stepName, '_') ? $this->humanise($stepName) : $stepName;
    }

    /** Name of a workflow (the title of its chain) in the language of the page; an own workflow keeps its name. */
    public function name(?string $workflowName): string
    {
        if ($workflowName === null || $workflowName === '') {
            return '';
        }

        return $this->translated('workflow.name_label.', $workflowName) ?? $workflowName;
    }

    /** Description of a workflow or a step in the language of the page; an own text keeps its words. */
    public function text(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        return $this->translated('workflow.text.', $text) ?? $text;
    }

    private function translated(string $prefix, string $name): ?string
    {
        $slug = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_'), 0, 100), '_');
        $key = $prefix . $slug;
        $translated = $this->translator->trans($key, [], 'workflows');

        return $translated !== $key ? $translated : null;
    }

    public function description(?string $stepName): ?string
    {
        if ($stepName === null || $stepName === '') {
            return null;
        }
        $key = 'workflow.step_description.' . $stepName;
        $translated = $this->translator->trans($key, [], 'workflows');
        if ($translated !== $key) {
            return $translated;
        }
        return null;
    }

    private function humanise(string $snake): string
    {
        return ucwords(str_replace('_', ' ', $snake));
    }
}
