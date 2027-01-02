<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\IndustryPresetBundle;
use App\Entity\WizardRun;
use App\Repository\IndustryPresetBundleRepository;
use App\Repository\PersonRepository;
use App\Repository\PolicyTemplateRepository;
use App\Repository\UserRepository;
use App\Repository\DocumentRepository;
use App\Service\PolicyWizard\ExistingDocumentInventoryService;
use App\Service\PolicyWizard\ExistingDocumentMatcher;
use App\Service\PolicyWizard\WizardOrchestrator;
use App\Service\PolicyWizard\WizardReferenceResolver;
use App\Service\PolicyWizard\WizardStepKeys;

/**
 * View data of the policy wizard steps (inventory payload, per-step extras, generation
 * confirmation, review summary). Moved verbatim from PolicyWizardController; read-only.
 */
final readonly class WizardStepViewData
{
    public function __construct(
        private readonly IndustryPresetBundleRepository $presetBundleRepository,
        private readonly ExistingDocumentInventoryService $inventoryService,
        private readonly ExistingDocumentMatcher $documentMatcher,
        private readonly DocumentRepository $documentRepository,
        private readonly UserRepository $userRepository,
        private readonly PolicyTemplateRepository $policyTemplateRepository,
        private readonly PersonRepository $personRepository,
        private readonly \App\Service\PolicyWizard\TopicApproverRoleResolver $topicApproverRoleResolver,
        private readonly WizardReferenceResolver $referenceResolver,
        private readonly WizardOrchestrator $orchestrator,
        private readonly StepEvaluator $stepEvaluator,
    ) {
    }

    /**
     * Full template context of `policy_wizard/step.html.twig` (step form, also the 422 re-render).
     *
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $inputsSoFar
     * @param array<int|string, mixed> $standards
     * @param array<string, mixed> $errors
     * @return array<string, mixed>
     */
    public function renderContext(
        WizardRun $run,
        string $step,
        array $defaults,
        array $inputsSoFar,
        array $standards,
        array $errors,
    ): array {
        $isTerminal = $this->stepEvaluator->isTerminalStep($run, $step);
        $hierarchyConflicts = $isTerminal ? $this->orchestrator->hierarchyConflicts($run) : [];

        // Welcome step ships the IndustryPresetBundle picker.
        $industryPresetBundles = $step === WizardStepKeys::STEP_WELCOME
            ? $this->presetBundleRepository->findActiveBundles()
            : [];

        // Step 0 Bestandsaufnahme inventory + topic suggestions.
        /** @var array<string, mixed> $bestandsaufnahmePayload */
        $bestandsaufnahmePayload = $step === WizardStepKeys::STEP_BESTANDSAUFNAHME
            ? $this->bestandsaufnahmePayload($run)
            : ['inventory_rows' => [], 'topic_suggestions_by_doc' => [], 'available_topics' => [], 'persisted_decisions' => []];

        $stepExtras = $this->stepExtras($run, $step, $isTerminal);
        $progress = $this->progress($run, $step);

        return array_merge([
            'run' => $run,
            'step' => $step,
            'defaults' => $defaults,
            'inputs_so_far' => $inputsSoFar,
            'standards' => $standards,
            'is_terminal' => $isTerminal,
            'hierarchy_conflicts' => $hierarchyConflicts,
            'errors' => $errors,
            'industry_preset_bundles' => $industryPresetBundles,
            'inventory_rows' => $bestandsaufnahmePayload['inventory_rows'],
            'topic_suggestions_by_doc' => $bestandsaufnahmePayload['topic_suggestions_by_doc'],
            'available_topics' => $bestandsaufnahmePayload['available_topics'],
            'persisted_decisions' => $bestandsaufnahmePayload['persisted_decisions'],
            'current_step_index' => $progress['current_step_index'],
            'total_steps_in_mode' => $progress['total_steps_in_mode'],
        ], $stepExtras);
    }

    /**
     * Template context of the terminal step when generation hit hierarchy conflicts (HTTP 409 re-render).
     *
     * @param mixed $conflicts
     * @return array<string, mixed>
     */
    public function conflictContext(WizardRun $run, mixed $conflicts): array
    {
        $stepExtras = $this->stepExtras($run, $run->getStep(), true);
        $progress = $this->progress($run, $run->getStep());

        return array_merge([
            'run' => $run,
            'step' => $run->getStep(),
            'defaults' => [],
            'inputs_so_far' => $run->getInputs() ?? [],
            'standards' => $run->getStandardsAdopted() ?? [],
            'is_terminal' => true,
            'hierarchy_conflicts' => $conflicts,
            'errors' => [],
            'current_step_index' => $progress['current_step_index'],
            'total_steps_in_mode' => $progress['total_steps_in_mode'],
        ], $stepExtras);
    }

    /**
     * Per-mode step index + total for the "Schritt X von Y" bar. Targeted re-runs follow
     * {@see WizardStepKeys::targetedFlow()}, full + sandbox {@see WizardStepKeys::defaultFlow()};
     * a step outside the flow falls back to index 0.
     *
     * @return array{current_step_index: int, total_steps_in_mode: int}
     */
    public function progress(WizardRun $run, string $step): array
    {
        $flow = $run->getMode() === WizardStepKeys::MODE_TARGETED
            ? WizardStepKeys::targetedFlow()
            : WizardStepKeys::defaultFlow();

        $index = array_search($step, $flow, true);

        return [
            'current_step_index' => is_int($index) ? $index : 0,
            'total_steps_in_mode' => count($flow),
        ];
    }

    /**
     * Assemble the per-row inventory + topic-suggestion bundle the
     * Step-0 Bestandsaufnahme template renders. Returns empty arrays when
     * the run has no tenant (defensive).
     *
     * @return array{
     *   inventory_rows: list<array<string, mixed>>,
     *   topic_suggestions_by_doc: array<int, list<array{topic: string, confidence: float}>>,
     *   available_topics: list<string>,
     * }
     */
    public function bestandsaufnahmePayload(WizardRun $run): array
    {
        // Pre-fill: a returning user must see the decisions they already
        // made. Decisions are persisted in the run inputs under the step slot
        // (the same shape DocumentGenerator reads at generation time). Without
        // this the inventory always re-rendered with fresh defaults and the
        // user's earlier action/topic/rationale choices were silently lost.
        $inputs = $run->getInputs() ?? [];
        $slot = $inputs[WizardStepKeys::STEP_BESTANDSAUFNAHME] ?? [];
        $persistedDecisions = is_array($slot) && isset($slot['decisions']) && is_array($slot['decisions'])
            ? $slot['decisions']
            : [];

        $tenant = $run->getTenant();
        if ($tenant === null) {
            return [
                'inventory_rows' => [],
                'topic_suggestions_by_doc' => [],
                'available_topics' => [],
                'persisted_decisions' => $persistedDecisions,
            ];
        }

        $rows = $this->inventoryService->inventoryFor($tenant);
        $suggestions = [];
        foreach ($rows as $row) {
            $documentId = (int) ($row['id'] ?? 0);
            if ($documentId <= 0) {
                continue;
            }
            $document = $this->documentRepository->find($documentId);
            if ($document === null) {
                continue;
            }
            $suggestions[$documentId] = $this->documentMatcher->match($document);
        }

        return [
            'inventory_rows' => $rows,
            'topic_suggestions_by_doc' => $suggestions,
            'available_topics' => ExistingDocumentMatcher::knownTopics(),
            'persisted_decisions' => $persistedDecisions,
        ];
    }

    /**
     * Build the step-specific extra context (User-pickers, policy
     * templates, preset bundles, consistency warnings) that the step
     * partials need. Centralised so the GET show + POST submit + complete
     * error paths stay in sync.
     *
     * @return array<string, mixed>
     */
    public function stepExtras(WizardRun $run, string $step, bool $isTerminal): array
    {
        $tenant = $run->getTenant();
        $standards = $run->getStandardsAdopted() ?? [];
        $extras = [
            'dpo_user_choices' => [],
            'bcm_officer_user_choices' => [],
            'approver_user_choices' => [],
            'policy_templates' => [],
            'preset_bundles_for_step' => [],
            'consistency_warnings' => [],
            // Person-Rollout (2026-05-08): Step 4 Roles uses
            // Person-pickers instead of bare User-id integers.
            'ciso_person_choices' => [],
            'isb_person_choices' => [],
            'dpo_person_choices' => [],
            'bcm_officer_person_choices' => [],
            'function_owner_person_choices' => [],
            'approval_chain_user_choices' => [],
            // Step 7 — curated review-summary view-model (replaces the
            // legacy raw-JSON dump). See buildReviewSummary() for shape.
            'review_summary' => [],
        ];

        // Step 4 — Roles: Person-pickers for governance roles +
        // function-owner slots, plus a User-picker for the
        // approval-chain (approval requires login).
        if ($step === WizardStepKeys::STEP_ROLES) {
            $allActive = $this->personRepository->findActiveByTenant($tenant);
            $extras['ciso_person_choices'] = $allActive;
            $extras['isb_person_choices'] = $allActive;
            // DPO commonly external — surface external advisors first.
            $extras['dpo_person_choices'] = $this->personRepository
                ->findRoleHoldersByTenant($tenant, 'consultant');
            $extras['bcm_officer_person_choices'] = $allActive;
            $extras['function_owner_person_choices'] = $allActive;
            $extras['approval_chain_user_choices'] = $this->userRepository
                ->findApproversInTenant($tenant);
        }

        // Step 5 — Operational Baselines: DPO + BCM-Officer pickers
        // and IndustryPresetBundle picker for one-shot apply.
        if ($step === WizardStepKeys::STEP_OPERATIONAL_BASELINES) {
            if (in_array('gdpr', $standards, true) || in_array('dora', $standards, true)) {
                $extras['dpo_user_choices'] = $this->userRepository->findByRoleInTenant('ROLE_DPO', $tenant); // @role-lookup-ok: user picker, no recipient
            }
            if (in_array('bcm', $standards, true)) {
                $extras['bcm_officer_user_choices'] = $this->userRepository->findByRoleInTenant( // @role-lookup-ok: user picker, no recipient
                    'ROLE_GROUP_BCM_OFFICER',
                    $tenant,
                );
            }
            $extras['preset_bundles_for_step'] = $this->presetBundleRepository->findActiveBundles();
        }

        // Step 6 — Lifecycle: per-template overrides + approver-picker.
        if ($step === WizardStepKeys::STEP_LIFECYCLE) {
            $templates = [];
            foreach ($standards as $std) {
                if (!is_string($std)) {
                    continue;
                }
                $templates = array_merge(
                    $templates,
                    $this->policyTemplateRepository->findActiveByStandard($std),
                );
            }
            $extras['policy_templates'] = $templates;
            $approvers = $this->userRepository->findApproversInTenant($tenant);
            $extras['approver_user_choices'] = $approvers;

            // Per-template recommended roles + per-approver
            // role-match map. Wizard renders a small badge per
            // (template, approver-pick) row so the user gets immediate
            // visual feedback ("strict_match" green / "weak_match" amber
            // / "mismatch" amber-warning) instead of discovering the
            // mismatch only later in the audit-trail.
            $topicMap = [];
            $matchMap = [];
            foreach ($templates as $tpl) {
                $topic = $tpl->getTopic();
                $tplKey = $tpl->getKey();
                if (!is_string($tplKey) || $tplKey === '') {
                    continue;
                }
                $recommended = $this->topicApproverRoleResolver->recommendedRolesForTopic($topic);
                $topicMap[$tplKey] = [
                    'topic' => $topic,
                    'recommended_roles' => $recommended,
                ];
                $perUser = [];
                foreach ($approvers as $u) {
                    if (!$u instanceof \App\Entity\User) {
                        continue;
                    }
                    $result = $this->topicApproverRoleResolver->validateApproverForTopic($u, $topic);
                    $perUser[$u->getId()] = [
                        'state' => $result->state,
                        'matched_roles' => $result->matchedRoles,
                        'recommended_roles' => $result->recommendedRoles,
                    ];
                }
                $matchMap[$tplKey] = $perUser;
            }
            $extras['topic_recommended_roles_map'] = $topicMap;
            $extras['approver_match_map'] = $matchMap;
        }

        // Targeted re-run Step 1 — Topic picker: group the tenant's existing
        // approved/published governance documents by their best-match topic key
        // so the template can render a selectable topic table instead of the
        // empty-state alert. Uses the same inventory + matcher path as
        // buildBestandsaufnahmePayload() to keep data consistent.
        if ($step === WizardStepKeys::STEP_TARGETED_PICK && $tenant !== null) {
            $topicsByKey = [];
            foreach ($this->inventoryService->inventoryFor($tenant) as $row) {
                $documentId = $row['id'];
                $document = $this->documentRepository->find($documentId);
                if ($document === null) {
                    continue;
                }
                // Only surface documents the tenant has actually signed off on.
                $status = $document->getStatus();
                if ($status !== 'approved' && $status !== 'published') {
                    continue;
                }
                $suggestions = $this->documentMatcher->match($document);
                if ($suggestions === []) {
                    continue;
                }
                // Use the highest-confidence suggestion as the topic key.
                // Skip the synthetic "sammelpolitik" flag — it is not a real topic.
                $topicKey = null;
                foreach ($suggestions as $suggestion) {
                    $candidate = $suggestion['topic'];
                    if ($candidate !== '' && $candidate !== ExistingDocumentMatcher::MATCHER_SAMMELPOLITIK) {
                        $topicKey = $candidate;
                        break;
                    }
                }
                if ($topicKey === null) {
                    continue;
                }
                $nextReview = $document->getNextReviewDate();
                // lastApprovedAt is a proxy (updatedAt ∨ uploadedAt) matching
                // the inventory row shape the template already uses for Step 0.
                $topicsByKey[$topicKey][] = [
                    'id' => $documentId,
                    'title' => $row['title'],
                    'lastApprovedAt' => $row['lastApprovedAt'],
                    'nextReviewDate' => $nextReview,
                ];
            }
            $extras['existing_topics_by_key'] = $topicsByKey;
        }

        // Step 7 — Review & Generate: surface non-blocking warnings +
        // build the curated, audit-friendly review-summary view-model
        // (Persona-ISB Wish: replace the raw `inputs_so_far` JSON dump
        // with a readable table — Auditor-Reizthema).
        if ($isTerminal && $step === WizardStepKeys::STEP_REVIEW_GENERATE) {
            $extras['consistency_warnings'] = $this->orchestrator->consistencyWarnings($run);
            $extras['review_summary'] = $this->reviewSummary($run);
            // Auditor Observation 2026-05-10: Step 7 must explicitly
            // expose approver names + per-policy review intervals +
            // expected document count so the user can confirm both
            // before generation.
            $extras['generation_confirmation'] = $this->generationConfirmation($run);
        }

        return $extras;
    }

    /**
     * Build the explicit pre-generation confirmation payload for Step 7.
     *
     * Resolves the LifecycleStep approver-per-template + default-approver
     * to "Full Name <email>" displays, the default review interval +
     * per-policy overrides, and an estimate of how many documents will
     * be generated. Drives the confirmation box rendered just above
     * the Generate button so the user actively confirms the contract.
     *
     * Output shape:
     * ```
     * [
     *   'approvers' => list<array{template_key: string, display: string, source: 'per_template'|'default'}>,
     *   'default_review_interval_months' => int,
     *   'per_policy_intervals' => array<string, int>,
     *   'expected_document_count' => int,
     * ]
     * ```
     *
     * @return array{
     *   approvers: list<array{template_key: string, display: string, source: string}>,
     *   default_review_interval_months: int,
     *   per_policy_intervals: array<string, int>,
     *   expected_document_count: int,
     * }
     */
    private function generationConfirmation(WizardRun $run): array
    {
        $inputs = $run->getInputs() ?? [];
        $lc = is_array($inputs[WizardStepKeys::STEP_LIFECYCLE] ?? null) ? $inputs[WizardStepKeys::STEP_LIFECYCLE] : [];
        $perTpl = is_array($lc['approver_per_template'] ?? null) ? $lc['approver_per_template'] : [];
        $defaultApproverId = is_int($lc['default_approver_user_id'] ?? null) ? $lc['default_approver_user_id'] : null;
        $defaultInterval = is_int($lc['default_review_interval_months'] ?? null)
            ? $lc['default_review_interval_months']
            : 12;
        $perPolicy = is_array($lc['per_policy_overrides'] ?? null) ? $lc['per_policy_overrides'] : [];

        // Resolve user displays in one round-trip.
        $userIds = [];
        foreach ($perTpl as $uid) {
            if (is_int($uid) && $uid > 0) {
                $userIds[] = $uid;
            }
        }
        if ($defaultApproverId !== null) {
            $userIds[] = $defaultApproverId;
        }
        $userDisplay = $this->referenceResolver->resolveUserDisplays(array_values(array_unique($userIds)), $run->getTenant());

        $approvers = [];
        foreach ($perTpl as $tplKey => $uid) {
            if (!is_string($tplKey) || $tplKey === '') {
                continue;
            }
            $uid = is_int($uid) ? $uid : (is_numeric($uid) ? (int) $uid : 0);
            if ($uid <= 0) {
                continue;
            }
            $approvers[] = [
                'template_key' => $tplKey,
                'display' => $userDisplay[$uid] ?? ('User #' . $uid),
                'source' => 'per_template',
            ];
        }

        // Tenant-default approver row only when at least one template
        // would actually fall through to the default (or always when
        // no per-template overrides are set).
        if ($defaultApproverId !== null) {
            $approvers[] = [
                'template_key' => '*',
                'display' => $userDisplay[$defaultApproverId] ?? ('User #' . $defaultApproverId),
                'source' => 'default',
            ];
        }

        // Estimate document count from selected standards (Step 1) +
        // pre-selected presets — same heuristic the welcome-step
        // preview uses: ~4 docs per standard. Where the orchestrator
        // already knows precise template count we'd swap this in.
        $standards = $run->getStandardsAdopted() ?? [];
        $expectedDocumentCount = max(0, count($standards) * 4);

        return [
            'approvers' => $approvers,
            'default_review_interval_months' => $defaultInterval,
            'per_policy_intervals' => $perPolicy,
            'expected_document_count' => $expectedDocumentCount,
        ];
    }

    /**
     * Build the curated review-summary view-model for Step 7.
     *
     * Each section corresponds to ONE preceding wizard step and contains
     * a hand-picked list of label/value rows — NEVER a raw JSON dump.
     * User/Person id-references are resolved to a `display` string of
     * the form "Full Name <email>" so auditors can read the summary
     * without cross-referencing the user table.
     *
     * Output shape:
     * ```
     * [
     *     [
     *         'step_key' => 'organisation_scope',
     *         'title_key' => 'policy_wizard.step.organisation_scope.title',
     *         'rows' => [
     *             ['label_key' => '...', 'value' => 'string', 'value_type' => 'text'|'badges'|'list'|'muted'],
     *             ...
     *         ],
     *     ],
     *     ...
     * ]
     * ```
     *
     * @return list<array{step_key: string, title_key: string, rows: list<array{label_key: string, value: mixed, value_type: string, params?: array<string, mixed>}>}>
     */
    private function reviewSummary(WizardRun $run): array
    {
        $inputs = $run->getInputs() ?? [];

        // Resolve every user-id-like value the summary references to a
        // `[id => "Full Name <email>"]` map in ONE round-trip so the
        // template never has to do per-row queries.
        $userIds = $this->referenceResolver->collectReferencedUserIds($inputs);
        $userDisplay = $this->referenceResolver->resolveUserDisplays($userIds, $run->getTenant());

        $personIds = $this->referenceResolver->collectReferencedPersonIds($inputs);
        $personDisplay = $this->referenceResolver->resolvePersonDisplays($personIds, $run->getTenant());

        $sections = [];

        // -- welcome / standards ----------------------------------------------
        $welcome = $inputs[WizardStepKeys::STEP_WELCOME] ?? [];
        if (is_array($welcome) && $welcome !== []) {
            $rows = [];
            $standards = is_array($welcome['standards'] ?? null) ? $welcome['standards'] : [];
            $rows[] = [
                'label_key' => 'policy_wizard.review.welcome.standards',
                'value' => $standards,
                'value_type' => 'badges',
            ];
            if (!empty($welcome['mode'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.welcome.mode',
                    'value' => 'policy_wizard.mode.' . $welcome['mode'] . '.label',
                    'value_type' => 'trans',
                ];
            }
            if (!empty($welcome['finding_reference'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.welcome.finding_reference',
                    'value' => (string) $welcome['finding_reference'],
                    'value_type' => 'text',
                ];
            }
            // Multi-key (canonical) or single-key (backwards-compat).
            $presetKeys = is_array($welcome['industry_preset_bundle_keys'] ?? null)
                ? $welcome['industry_preset_bundle_keys']
                : (isset($welcome['industry_preset_bundle_key']) && $welcome['industry_preset_bundle_key'] !== ''
                    ? [$welcome['industry_preset_bundle_key']]
                    : []);
            if ($presetKeys !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.welcome.preset_bundles',
                    'value' => array_values(array_filter(array_map('strval', $presetKeys))),
                    'value_type' => 'badges',
                ];
            }
            $sections[] = [
                'step_key' => WizardStepKeys::STEP_WELCOME,
                'title_key' => 'policy_wizard.step.welcome.title',
                'rows' => $rows,
            ];
        }

        // -- organisation scope ------------------------------------------------
        $org = $inputs[WizardStepKeys::STEP_ORG_SCOPE] ?? [];
        if (is_array($org) && $org !== []) {
            $rows = [];
            if (!empty($org['scope_statement'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.org.scope_statement',
                    'value' => (string) $org['scope_statement'],
                    'value_type' => 'text',
                ];
            }
            $rows[] = [
                'label_key' => 'policy_wizard.review.org.climate_change_wording',
                'value' => (bool) ($org['climate_change_wording'] ?? false),
                'value_type' => 'bool',
            ];
            $sections[] = [
                'step_key' => WizardStepKeys::STEP_ORG_SCOPE,
                'title_key' => 'policy_wizard.step.organisation_scope.title',
                'rows' => $rows,
            ];
        }

        // -- roles -------------------------------------------------------------
        $roles = $inputs[WizardStepKeys::STEP_ROLES] ?? [];
        if (is_array($roles) && $roles !== []) {
            $rows = [];
            $rolesMap = is_array($roles['roles'] ?? null) ? $roles['roles'] : [];
            foreach ($rolesMap as $roleKey => $personId) {
                if (!is_string($roleKey) || $roleKey === '' || !is_int($personId)) {
                    continue;
                }
                $rows[] = [
                    'label_key' => 'policy_wizard.review.roles.role.' . $roleKey,
                    'value' => $personDisplay[$personId] ?? ('#' . $personId),
                    'value_type' => 'text',
                ];
            }
            $functionOwners = is_array($roles['function_owners'] ?? null) ? $roles['function_owners'] : [];
            $assignedFunctions = 0;
            foreach ($functionOwners as $personId) {
                if (is_int($personId)) {
                    $assignedFunctions++;
                }
            }
            if ($assignedFunctions > 0 || $functionOwners !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.roles.function_owners_count',
                    'value' => $assignedFunctions,
                    'value_type' => 'count',
                ];
            }
            $approvalChain = is_array($roles['approval_chain'] ?? null) ? $roles['approval_chain'] : [];
            if ($approvalChain !== []) {
                $chainNames = [];
                foreach ($approvalChain as $userId) {
                    if (!is_int($userId)) {
                        continue;
                    }
                    $chainNames[] = $userDisplay[$userId] ?? ('User #' . $userId);
                }
                $rows[] = [
                    'label_key' => 'policy_wizard.review.roles.approval_chain',
                    'value' => $chainNames,
                    'value_type' => 'list',
                ];
            }
            $sections[] = [
                'step_key' => WizardStepKeys::STEP_ROLES,
                'title_key' => 'policy_wizard.step.roles.title',
                'rows' => $rows,
            ];
        }

        // -- risk classification ----------------------------------------------
        $risk = $inputs[WizardStepKeys::STEP_RISK_CLASSIFICATION] ?? [];
        if (is_array($risk) && $risk !== []) {
            $rows = [];
            if (isset($risk['risk_appetite_tier'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.risk.appetite_tier',
                    'value' => (int) $risk['risk_appetite_tier'],
                    'value_type' => 'text',
                ];
            }
            $dataLevels = is_array($risk['data_classification_levels'] ?? null)
                ? $risk['data_classification_levels'] : [];
            if ($dataLevels !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.risk.data_classification_levels',
                    'value' => array_values(array_filter(array_map('strval', $dataLevels))),
                    'value_type' => 'badges',
                ];
            }
            $schutzbedarf = is_array($risk['schutzbedarf_levels'] ?? null)
                ? $risk['schutzbedarf_levels'] : [];
            if ($schutzbedarf !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.risk.schutzbedarf_levels',
                    'value' => array_values(array_filter(array_map('strval', $schutzbedarf))),
                    'value_type' => 'badges',
                ];
            }
            $annex = is_array($risk['annex_a_applicability'] ?? null)
                ? $risk['annex_a_applicability'] : [];
            $applicableCount = 0;
            foreach ($annex as $applicable) {
                if ($applicable) {
                    $applicableCount++;
                }
            }
            if ($annex !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.risk.annex_applicable_count',
                    'value' => $applicableCount,
                    'value_type' => 'count_of',
                    'params' => ['%total%' => count($annex)],
                ];
            }
            if (isset($risk['review_interval_months'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.risk.review_interval_months',
                    'value' => (int) $risk['review_interval_months'],
                    'value_type' => 'months',
                ];
            }
            $sections[] = [
                'step_key' => WizardStepKeys::STEP_RISK_CLASSIFICATION,
                'title_key' => 'policy_wizard.step.risk_classification.title',
                'rows' => $rows,
            ];
        }

        // -- operational baselines --------------------------------------------
        $op = $inputs[WizardStepKeys::STEP_OPERATIONAL_BASELINES] ?? [];
        if (is_array($op) && $op !== []) {
            $rows = [];
            $crypto = is_array($op['crypto_allowlist'] ?? null) ? $op['crypto_allowlist'] : [];
            if ($crypto !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.op.crypto_count',
                    'value' => count($crypto),
                    'value_type' => 'count',
                ];
            }
            if (isset($op['backup_rpo_hours'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.op.backup_rpo_hours',
                    'value' => (int) $op['backup_rpo_hours'],
                    'value_type' => 'hours',
                ];
            }
            $patch = is_array($op['patch_sla_hours'] ?? null) ? $op['patch_sla_hours'] : [];
            if ($patch !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.op.patch_sla_severities',
                    'value' => array_keys($patch),
                    'value_type' => 'badges',
                ];
            }
            $rto = is_array($op['continuity_rto_hours'] ?? null) ? $op['continuity_rto_hours'] : [];
            if ($rto !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.op.continuity_rto_count',
                    'value' => count($rto),
                    'value_type' => 'count',
                ];
            }
            $dora = is_array($op['dora'] ?? null) ? $op['dora'] : null;
            if ($dora !== null) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.op.dora_significant',
                    'value' => (bool) ($dora['is_significant'] ?? false),
                    'value_type' => 'bool',
                ];
                if (!empty($dora['entity_type'])) {
                    $rows[] = [
                        'label_key' => 'policy_wizard.review.op.dora_entity_type',
                        'value' => (string) $dora['entity_type'],
                        'value_type' => 'text',
                    ];
                }
                if (!empty($dora['competent_authority'])) {
                    $rows[] = [
                        'label_key' => 'policy_wizard.review.op.dora_competent_authority',
                        'value' => (string) $dora['competent_authority'],
                        'value_type' => 'text',
                    ];
                }
            }
            if (!empty($op['dpo_user_id']) && is_int($op['dpo_user_id'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.op.dpo',
                    'value' => $userDisplay[$op['dpo_user_id']] ?? ('User #' . $op['dpo_user_id']),
                    'value_type' => 'text',
                ];
            }
            if (!empty($op['bcm_officer_user_id']) && is_int($op['bcm_officer_user_id'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.op.bcm_officer',
                    'value' => $userDisplay[$op['bcm_officer_user_id']] ?? ('User #' . $op['bcm_officer_user_id']),
                    'value_type' => 'text',
                ];
            }
            $sections[] = [
                'step_key' => WizardStepKeys::STEP_OPERATIONAL_BASELINES,
                'title_key' => 'policy_wizard.step.operational_baselines.title',
                'rows' => $rows,
            ];
        }

        // -- lifecycle ---------------------------------------------------------
        $lc = $inputs[WizardStepKeys::STEP_LIFECYCLE] ?? [];
        if (is_array($lc) && $lc !== []) {
            $rows = [];
            if (isset($lc['default_review_interval_months'])) {
                $months = (int) $lc['default_review_interval_months'];
                $rows[] = [
                    'label_key' => 'policy_wizard.review.lifecycle.default_review_interval',
                    'value' => $months,
                    'value_type' => 'months_with_label',
                ];
            }
            $perPolicy = is_array($lc['per_policy_overrides'] ?? null) ? $lc['per_policy_overrides'] : [];
            if ($perPolicy !== []) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.lifecycle.per_policy_overrides_count',
                    'value' => count($perPolicy),
                    'value_type' => 'count',
                ];
            }
            $approverPerTemplate = is_array($lc['approver_per_template'] ?? null)
                ? $lc['approver_per_template'] : [];
            if ($approverPerTemplate !== []) {
                $approverList = [];
                foreach ($approverPerTemplate as $templateKey => $userId) {
                    if (!is_string($templateKey) || !is_int($userId)) {
                        continue;
                    }
                    $approverList[] = sprintf(
                        '%s → %s',
                        $templateKey,
                        $userDisplay[$userId] ?? ('User #' . $userId),
                    );
                }
                if ($approverList !== []) {
                    $rows[] = [
                        'label_key' => 'policy_wizard.review.lifecycle.approver_per_template',
                        'value' => $approverList,
                        'value_type' => 'list',
                    ];
                }
            }
            if (!empty($lc['default_approver_user_id']) && is_int($lc['default_approver_user_id'])) {
                $rows[] = [
                    'label_key' => 'policy_wizard.review.lifecycle.default_approver',
                    'value' => $userDisplay[$lc['default_approver_user_id']]
                        ?? ('User #' . $lc['default_approver_user_id']),
                    'value_type' => 'text',
                ];
            }
            $rows[] = [
                'label_key' => 'policy_wizard.review.lifecycle.alva_hint_on_review',
                'value' => (bool) ($lc['alva_hint_on_review'] ?? true),
                'value_type' => 'bool',
            ];
            $sections[] = [
                'step_key' => WizardStepKeys::STEP_LIFECYCLE,
                'title_key' => 'policy_wizard.step.lifecycle.title',
                'rows' => $rows,
            ];
        }

        return $sections;
    }
}
