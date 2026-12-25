<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\TenantContext;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * API Platform state processor that enforces tenant isolation on write operations.
 *
 * - POST: Sets the entity's tenant to the current user's tenant, ignoring
 *   any client-supplied tenant value (prevents cross-tenant injection).
 * - PUT/PATCH/DELETE: Delegates to the inner processor (tenant validation
 *   is handled by ApiTenantVoter via security expressions).
 *
 * PenTest Finding PT-005: Without this processor, a POST request could
 * set tenant_id to another tenant's ID, creating data in foreign tenants.
 */
/** @implements ProcessorInterface<mixed, mixed> */
final readonly class TenantAwareStateProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<mixed, mixed> $persistProcessor
     * @param ProcessorInterface<mixed, mixed> $removeProcessor
     */
    public function __construct(
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private ProcessorInterface $removeProcessor,
        private TenantContext $tenantContext,
        private Security $security,
        private \App\Lifecycle\DeletionPolicy $deletionPolicy,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        // On POST: force tenant to current user's tenant
        if ($operation instanceof Post && is_object($data) && method_exists($data, 'setTenant')) {
            $tenant = $this->tenantContext->getCurrentTenant();
            if (!$tenant instanceof Tenant) {
                $user = $this->security->getUser();
                if ($user instanceof User) {
                    $tenant = $user->getTenant();
                }
            }

            if ($tenant instanceof Tenant) {
                $data->setTenant($tenant);
            }
        }

        // Parallel editing: a client that sends `If-Match: "<version>"` (the ETag of its GET) on
        // PUT/PATCH is refused with 409 when somebody saved the record in between. Without the
        // header the write goes through; a real race still ends in 409 (OptimisticLockException).
        if (($operation instanceof \ApiPlatform\Metadata\Put || $operation instanceof \ApiPlatform\Metadata\Patch)
            && is_object($data) && method_exists($data, 'getLockVersion')) {
            $ifMatch = ($context['request'] ?? null)?->headers->get('If-Match');
            if (is_string($ifMatch) && preg_match('/^(?:W\/)?"?(\d+)"?$/', trim($ifMatch), $m) === 1
                && (int) $m[1] !== $data->getLockVersion()) {
                throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException(
                    'The record was changed in the meantime (current version ' . $data->getLockVersion() . ').',
                );
            }
        }

        // Delegate to appropriate inner processor
        if ($operation instanceof \ApiPlatform\Metadata\Delete) {
            // Same rule as the form and the bulk action (S29: evidence is archived, not deleted).
            $refusal = is_object($data) ? $this->deletionPolicy->refusal($data) : null;
            if ($refusal !== null) {
                throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException('Not deleted: ' . $refusal . '.');
            }

            return $this->removeProcessor->process($data, $operation, $uriVariables, $context);
        }

        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }
}
