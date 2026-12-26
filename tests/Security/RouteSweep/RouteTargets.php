<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use App\Entity\AccessReviewCampaign;
use App\Entity\AccessReviewItem;
use App\Entity\AuditFinding;
use App\Entity\BulkImportBatch;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\DataBreach;
use App\Entity\Document;
use App\Entity\DocumentVersion;
use App\Entity\Incident;
use App\Entity\MfaToken;
use App\Entity\ProcessingActivity;
use App\Entity\Risk;
use App\Entity\Supplier;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Entity\ComplianceCertificate;
use App\Entity\ComplianceMapping;
use App\Entity\RiskIncidentLink;
use App\Entity\TransferImpactAssessment;
use App\Entity\Workflow;
use App\Entity\WorkflowStep;
use App\Tests\Contract\Support\ContractRecordFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * T4 router sweeps: every route of the app with a URL a test can call. Path variables are filled from the action's
 * signature: an entity argument gets a record of the organisation (built from the Doctrine mapping by
 * ContractRecordFactory, so a new entity is covered the day it is added) and its id goes into `{id}` or the
 * variable of the argument's name; a variable with an alternation requirement takes its first alternative, one with
 * a default keeps it, a free text variable the action takes as a string gets `sweep`, `{_locale}` is `de`. A route whose variables cannot be filled is returned as skipped with the
 * reason, so a test can bound how many it misses instead of skipping silently.
 *
 * R1 (Welle 13): a scalar variable (`int $id`, `int $paId`) that names no entity argument takes its record from the
 * action itself: the action's source is read for `->find($id)` on a repository property (its entity comes from the
 * repository's `@extends ServiceEntityRepository<X>`), `find(X::class, $id)` and a private helper the variable is
 * passed on to. What that does not find is a reviewed entry in ROUTE_VARIABLES / VARIABLE_ENTITIES, with the reason
 * a reader needs; nothing else is guessed. Several entity arguments are bound by name first, the rest by order to the
 * variables that name none (`{id}` → the first remaining argument). A record that belongs to a person (MFA token,
 * API token) is built for the acting user.
 */
final class RouteTargets
{
    /**
     * Free text variables that carry a record type or a fixed word and cannot come from the action: route name →
     * variable → class of the record whose id goes in, or the literal value. Each line says why in its comment.
     *
     * @var array<string, array<string, string>>
     */
    private const array ROUTE_VARIABLES = [
        // The lifecycle / workflow / comment endpoints take a registry slug plus the id of a record of that type.
        'app_lifecycle_allowed' => ['entityType' => 'document', 'id' => Document::class],
        'app_lifecycle_history' => ['entityType' => 'document', 'id' => Document::class],
        'app_lifecycle_transition' => ['entityType' => 'document', 'id' => Document::class],
        'app_workflow_start' => ['entityType' => 'Risk', 'entityId' => Risk::class],
        'app_comment_post' => ['entityType' => 'risk', 'entityId' => Risk::class],
        'app_audit_log_entity' => ['entityType' => 'Risk', 'entityId' => Risk::class],
        // Names resolved by the action from configuration, not from a table row.
        'admin_lifecycle_overrides_show' => ['workflowName' => 'document_lifecycle'],
        'admin_lifecycle_overrides_edit' => ['workflowName' => 'document_lifecycle', 'transitionName' => 'approve'],
        'admin_lifecycle_overrides_reset' => ['workflowName' => 'document_lifecycle', 'transitionName' => 'approve'],
        'admin_loader_fixer_run_one' => ['code' => 'SWEEP'], // requirement [A-Z0-9_-]+
        'admin_tour_completion_reset' => ['id' => User::class, 'role' => 'user'],
        'app_compliance_wizard_diff' => ['wizard' => 'iso27001', 'fromId' => WizardRun::class, 'toId' => WizardRun::class],
        // Token of a supplier questionnaire (public bearer URL).
        'public_supplier_questionnaire_show' => ['token' => 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789'],
        'public_supplier_questionnaire_submit' => ['token' => 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789'],
        // One-time link of an invitation or password reset (public bearer URL).
        'app_password_set' => ['token' => 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789'],
        // Workflow editor API: the deprecated Workflow / WorkflowStep rows (Y.4).
        'api_workflow_apply_template' => ['id' => Workflow::class],
        'api_workflow_steps_add' => ['id' => Workflow::class],
        'api_workflow_steps_reorder' => ['id' => Workflow::class],
        'api_workflow_step_delete' => ['id' => WorkflowStep::class],
        'api_workflow_step_duplicate' => ['id' => WorkflowStep::class],
        'api_workflow_step_update' => ['id' => WorkflowStep::class],
        // The id is the child record's, named `{id}` while the parent is `{paId}` / `{id}` of another type.
        'app_tia_assess' => ['paId' => ProcessingActivity::class, 'id' => TransferImpactAssessment::class],
        'app_tia_delete' => ['paId' => ProcessingActivity::class, 'id' => TransferImpactAssessment::class],
        'app_tia_edit' => ['paId' => ProcessingActivity::class, 'id' => TransferImpactAssessment::class],
        'app_tia_show' => ['paId' => ProcessingActivity::class, 'id' => TransferImpactAssessment::class],
        'app_risk_unlink_incident' => ['linkId' => RiskIncidentLink::class],
        'app_compliance_certificate_show' => ['id' => ComplianceCertificate::class],
        'app_compliance_mapping_seed_review_approve' => ['id' => ComplianceMapping::class],
        'app_compliance_mapping_seed_review_reject' => ['id' => ComplianceMapping::class],
        'app_access_review_bulk_status_change' => ['id' => AccessReviewCampaign::class],
    ];

    /**
     * Variables that name a record without an entity argument of that name and that the action's source does not
     * show (helper in another class, id handed to a service). Reviewed once; a new one is found by the sweep's
     * "unreached" list.
     *
     * @var array<string, class-string>
     */
    private const array VARIABLE_ENTITIES = [
        'paId' => ProcessingActivity::class,
        'tenantId' => Tenant::class,
        'targetId' => Tenant::class,
        'frameworkId' => ComplianceFramework::class,
        'batchId' => BulkImportBatch::class,
        'breachId' => DataBreach::class,
        'incidentId' => Incident::class,
        'riskId' => Risk::class,
        'supplierId' => Supplier::class,
        'documentId' => Document::class,
        'currentDocId' => Document::class,
        'campaignId' => AccessReviewCampaign::class,
        'itemId' => AccessReviewItem::class,
        'findingId' => AuditFinding::class,
        'requirementId' => ComplianceRequirement::class,
        'userId' => User::class,
        'tokenId' => MfaToken::class,
        'vid' => DocumentVersion::class,
    ];

    /** @var array<string, ?int> */
    private array $records = [];

    /** @var array<string, string> */
    private array $failures = [];

    public function __construct(
        private readonly RouterInterface $router,
        private readonly EntityManagerInterface $em,
        private readonly Tenant $tenant,
        private readonly ?User $actor = null,
        private readonly string $marker = 'sweep',
    ) {
    }

    /**
     * Routes of App\Controller, by name.
     *
     * @return array<string, array{route: Route, class: class-string, method: string}>
     */
    public function appRoutes(): array
    {
        $routes = [];
        foreach ($this->router->getRouteCollection()->all() as $name => $route) {
            $controller = (string) $route->getDefault('_controller');
            if (!str_starts_with($controller, 'App\\')) {
                continue;
            }
            [$class, $method] = str_contains($controller, '::') ? explode('::', $controller, 2) : [$controller, '__invoke'];
            if (!class_exists($class) || !method_exists($class, $method)) {
                continue;
            }
            $routes[$name] = ['route' => $route, 'class' => $class, 'method' => $method];
        }
        ksort($routes);

        return $routes;
    }

    /**
     * The URL of a route with every variable filled, or the reason it cannot be filled.
     *
     * @param array{route: Route, class: class-string, method: string} $target
     * `owned` is true when a record of the organisation went into the URL (a global row — framework, role — is
     * visible to every organisation by design).
     *
     * @return array{url: ?string, skipped: ?string, owned: bool}
     */
    public function url(string $name, array $target): array
    {
        $route = $target['route'];
        $variables = $route->compile()->getPathVariables();
        $entities = [];
        $scalars = [];
        foreach (new \ReflectionMethod($target['class'], $target['method'])->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin() && str_starts_with($type->getName(), 'App\Entity\\')) {
                $entities[$parameter->getName()] = $type->getName();
            } elseif ($type instanceof \ReflectionNamedType && in_array($type->getName(), ['string', 'int'], true)) {
                $scalars[$parameter->getName()] = $type->getName();
            }
        }
        $fixed = self::ROUTE_VARIABLES[$name] ?? [];

        // Entity arguments the variables name themselves are bound first; `{id}` / `{uuid}` take what is left.
        $bound = [];
        foreach ($variables as $variable) {
            if (isset($fixed[$variable])) {
                continue;
            }
            $argument = isset($entities[$variable]) ? $variable : (str_ends_with($variable, 'Id') && isset($entities[substr($variable, 0, -2)]) ? substr($variable, 0, -2) : null);
            if ($argument !== null) {
                $bound[$variable] = $entities[$argument];
                unset($entities[$argument]);
            }
        }
        $rest = array_values($entities);
        foreach ($variables as $variable) {
            if (!isset($bound[$variable]) && !isset($fixed[$variable]) && in_array($variable, ['id', 'uuid'], true) && $rest !== []) {
                $bound[$variable] = array_shift($rest);
            }
        }

        $values = [];
        $owned = false;
        foreach ($variables as $variable) {
            if ($variable === '_locale' || $variable === 'locale') {
                $values[$variable] = 'de';
                continue;
            }
            $class = $bound[$variable] ?? null;
            if (isset($fixed[$variable])) {
                if (!str_starts_with($fixed[$variable], 'App\\')) {
                    $values[$variable] = $fixed[$variable];
                    continue;
                }
                $class = $fixed[$variable];
            }
            if ($class === null && isset($scalars[$variable])) {
                $class = $this->entityFromSource($target['class'], $target['method'], $variable) ?? self::VARIABLE_ENTITIES[$variable] ?? null;
            }
            if ($class !== null) {
                $id = $this->recordId($class);
                if ($id === null) {
                    return ['url' => null, 'skipped' => sprintf('%s: no record of %s can be built (%s)', $name, $class, $this->failures[$class] ?? 'unknown'), 'owned' => false];
                }
                $values[$variable] = $id;
                $owned = $owned || $this->em->getClassMetadata($class)->hasAssociation('tenant');
                continue;
            }
            if ($route->hasDefault($variable) && $route->getDefault($variable) !== null) {
                continue;
            }
            $requirement = $route->getRequirement($variable);
            if ($requirement !== null && preg_match('/^\(?([\w.-]+)(\||\)?$)/', $requirement, $m) === 1 && !str_starts_with($requirement, '\\')) {
                $values[$variable] = $m[1];
                continue;
            }

            // A free text variable (`{category}`, `{type}`) the action takes as a string: any value reaches the action.
            if (($scalars[$variable] ?? null) === 'string' && preg_match('#^(?:' . ($requirement ?? '[^/]+') . ')$#', 'sweep') === 1) {
                $values[$variable] = 'sweep';
                continue;
            }

            return ['url' => null, 'skipped' => sprintf('%s: {%s} names no entity argument and its record is not found in the action', $name, $variable), 'owned' => false];
        }

        try {
            return ['url' => $this->router->generate($name, $values), 'skipped' => null, 'owned' => $owned];
        } catch (\Throwable $e) {
            return ['url' => null, 'skipped' => sprintf('%s: %s', $name, $e->getMessage()), 'owned' => false];
        }
    }

    /**
     * The entity class an action loads with the scalar `$variable`: `$this->xRepository->find($variable)` (entity from
     * the repository's `@extends ServiceEntityRepository<X>`), `$em->find(X::class, $variable)` /
     * `getRepository(X::class)->find($variable)`, also through a helper of the same class the variable is passed to.
     *
     * @return ?class-string
     */
    private function entityFromSource(string $class, string $method, string $variable, int $depth = 0): ?string
    {
        $reflection = new \ReflectionClass($class);
        if (!$reflection->hasMethod($method)) {
            return null;
        }
        $source = $this->methodSource($reflection->getMethod($method));
        $v = preg_quote($variable, '/');
        if (preg_match('/->find(?:OneBy)?\(\s*([A-Z]\w*)::class\s*,\s*\$' . $v . '\b/', $source, $m) === 1
            || preg_match('/getRepository\(\s*([A-Z]\w*)::class\s*\)\s*->find\(\s*\$' . $v . '\b/', $source, $m) === 1) {
            return $this->resolveEntity($reflection, $m[1]);
        }
        if (preg_match_all('/\$this->(\w+)->(?:find|findOneBy|findForTenant|findOneForTenant)\(\s*\$' . $v . '\b/', $source, $all) > 0) {
            foreach ($all[1] as $property) {
                $entity = $this->entityOfRepositoryProperty($reflection, $property);
                if ($entity !== null) {
                    return $entity;
                }
            }
        }
        if ($depth < 2 && preg_match_all('/\$this->(\w+)\(([^;]*)\)\s*;/', $source, $calls, PREG_SET_ORDER) > 0) {
            foreach ($calls as $call) {
                [, $helper, $arguments] = $call;
                if (!$reflection->hasMethod($helper) || $helper === $method) {
                    continue;
                }
                // The helper takes the id at the position the call passes it.
                $position = array_search('$' . $variable, array_map('trim', explode(',', $arguments)), true);
                $parameters = $reflection->getMethod($helper)->getParameters();
                if ($position !== false && isset($parameters[$position])) {
                    $entity = $this->entityFromSource($class, $helper, $parameters[$position]->getName(), $depth + 1);
                    if ($entity !== null) {
                        return $entity;
                    }
                }
            }
        }

        return null;
    }

    /** @return ?class-string */
    private function entityOfRepositoryProperty(\ReflectionClass $controller, string $property): ?string
    {
        $type = null;
        if ($controller->hasProperty($property)) {
            $type = $controller->getProperty($property)->getType();
        }
        if (!$type instanceof \ReflectionNamedType && $controller->getConstructor() !== null) {
            foreach ($controller->getConstructor()->getParameters() as $parameter) {
                if ($parameter->getName() === $property) {
                    $type = $parameter->getType();
                }
            }
        }
        if (!$type instanceof \ReflectionNamedType || !class_exists($type->getName())) {
            return null;
        }
        $file = (new \ReflectionClass($type->getName()))->getFileName();
        if ($file !== false && preg_match('/@extends\s+(?:\\\\?[\w\\\\]*\\\\)?ServiceEntityRepository<\\\\?([\w\\\\]+)>/', (string) file_get_contents($file), $m) === 1) {
            return $this->resolveEntity(new \ReflectionClass($type->getName()), $m[1]);
        }

        return null;
    }

    /** @return ?class-string */
    private function resolveEntity(\ReflectionClass $context, string $name): ?string
    {
        foreach ([$name, 'App\\Entity\\' . ltrim($name, '\\')] as $candidate) {
            if (class_exists($candidate) && $this->isEntity($candidate)) {
                return $candidate;
            }
        }
        $file = (string) $context->getFileName();
        if (preg_match('/^use\s+([\w\\\\]+\\\\' . preg_quote($name, '/') . ');/m', (string) file_get_contents($file), $m) === 1 && class_exists($m[1]) && $this->isEntity($m[1])) {
            return $m[1];
        }

        return null;
    }

    private function isEntity(string $class): bool
    {
        return !$this->em->getMetadataFactory()->isTransient($class);
    }

    private function methodSource(\ReflectionMethod $method): string
    {
        $lines = file((string) $method->getFileName()) ?: [];

        return implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }

    /** Why a record of this class could not be built (for the unreached list). */
    public function failure(string $class): ?string
    {
        return $this->failures[$class] ?? null;
    }

    /** @param class-string $class */
    private function recordId(string $class): ?int
    {
        if (array_key_exists($class, $this->records)) {
            return $this->records[$class];
        }
        $id = null;
        try {
            $meta = $this->em->getClassMetadata($class);
            $found = null;
            if (!$meta->hasAssociation('tenant')) {
                $found = $this->em->getRepository($class)->findOneBy([]);
            }
            if ($found === null) {
                $record = new ContractRecordFactory($this->em)->create($class, $this->em->find(Tenant::class, $this->tenant->getId()), $this->marker);
                // A person carries the marker in the fields a page prints (the factory marks name-like columns only).
                if ($record instanceof User) {
                    $record->setEmail($this->marker . '-' . bin2hex(random_bytes(3)) . '@example.test')->setFirstName($this->marker)->setLastName($this->marker);
                }
                // A record that belongs to a person belongs to the one the sweep acts as.
                if ($this->actor !== null && $meta->hasAssociation('user') && $class !== User::class) {
                    $meta->setFieldValue($record, 'user', $this->em->find(User::class, $this->actor->getId()));
                }
                $this->em->flush();
                $found = $record;
                $id = (int) $this->em->getUnitOfWork()->getSingleIdentifierValue($found);
                // Detached: the record is read back from the database, so the call under test sees no pending change
                // of the factory's own values (a bigint column set to an int made every later flush an UPDATE).
                $this->em->clear();
                $this->records[$class] = $id;

                return $id;
            }
            $id = (int) $this->em->getUnitOfWork()->getSingleIdentifierValue($found);
        } catch (\Throwable $e) {
            $this->failures[$class] = substr($e->getMessage(), 0, 160);
            if (!$this->em->isOpen()) {
                throw new \RuntimeException('EntityManager closed while building a ' . $class . ': ' . $e->getMessage());
            }
        }

        return $this->records[$class] = $id;
    }
}
