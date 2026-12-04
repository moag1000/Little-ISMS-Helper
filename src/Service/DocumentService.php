<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CorporateGovernance;
use App\Enum\GovernanceModel;
use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\User;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Repository\DocumentRepository;
use App\Repository\CorporateGovernanceRepository;

/**
 * Document Service - Business logic for Document Management with Corporate Structure awareness
 */
class DocumentService
{
    public function __construct(
        private readonly DocumentRepository $documentRepository,
        private readonly ?CorporateStructureService $corporateStructureService = null,
        private readonly ?CorporateGovernanceRepository $corporateGovernanceRepository = null,
        private readonly ?LifecycleTransitionInterface $lifecycle = null,
    ) {
    }

    /**
     * Soft-delete via the X.6 `soft_delete` lifecycle transition: terminal
     * `deleted` place, hidden from lists by Document::isOperational(), row
     * and stored file kept for the audit trail. Single and bulk delete both
     * go through here so they behave the same.
     */
    public function softDelete(Document $document, ?User $user, string $reason): void
    {
        if ($this->lifecycle === null) {
            // @intentional-assertion: LifecycleTransitionInterface is autowired; null only in hand-built tests.
            throw new \LogicException('Document lifecycle unavailable');
        }
        $this->lifecycle->transition($document, 'document_lifecycle', 'soft_delete', $user, $reason);
    }

    /**
     * Get all documents visible to a tenant (own + inherited based on governance)
     *
     * @param Tenant $tenant The tenant
     * @return Document[] Array of documents
     */
    public function getDocumentsForTenant(Tenant $tenant): array
    {
        return $this->inheritsParentDocuments($tenant)
            ? $this->documentRepository->findByTenantIncludingParent($tenant, $tenant->getParent())
            : $this->documentRepository->findByTenant($tenant);
    }

    /**
     * Organisations whose documents the tenant sees in its default ("inherited") view: its own, plus every
     * ancestor's when the document governance is hierarchical. The document list filters on it in SQL (S31).
     *
     * @return list<Tenant>
     */
    public function tenantsVisibleTo(Tenant $tenant): array
    {
        return $this->inheritsParentDocuments($tenant) ? array_values([$tenant, ...$tenant->getAllAncestors()]) : [$tenant];
    }

    /** Hierarchical document governance (scope "document", else the default) under a parent organisation. */
    private function inheritsParentDocuments(Tenant $tenant): bool
    {
        if (!$tenant->getParent() instanceof Tenant || !$this->corporateStructureService instanceof CorporateStructureService || !$this->corporateGovernanceRepository instanceof CorporateGovernanceRepository) {
            return false;
        }
        $governance = $this->corporateGovernanceRepository->findGovernanceForScope($tenant, 'document')
            ?? $this->corporateGovernanceRepository->findDefaultGovernance($tenant);
        $model = $governance?->getGovernanceModel();

        // Shared or independent governance: own documents only
        return $model instanceof GovernanceModel && $model->value === 'hierarchical';
    }

    /**
     * Get document inheritance information for a tenant
     *
     * @param Tenant $tenant The tenant
     * @return array{hasParent: bool, canInherit: bool, governanceModel: string|null}
     */
    public function getDocumentInheritanceInfo(Tenant $tenant): array
    {
        $parent = $tenant->getParent();

        if (!$parent instanceof Tenant || !$this->corporateGovernanceRepository instanceof CorporateGovernanceRepository) {
            return [
                'hasParent' => false,
                'canInherit' => false,
                'governanceModel' => null,
            ];
        }

        $governance = $this->corporateGovernanceRepository->findGovernanceForScope($tenant, 'document');

        if (!$governance instanceof CorporateGovernance) {
            $governance = $this->corporateGovernanceRepository->findDefaultGovernance($tenant);
        }

        $governanceModel = $governance?->getGovernanceModel();
        $canInherit = $governanceModel instanceof GovernanceModel && $governanceModel->value === 'hierarchical';

        return [
            'hasParent' => true,
            'canInherit' => $canInherit,
            'governanceModel' => $governanceModel?->value,
        ];
    }

    /**
     * Check if a document is inherited from parent
     *
     * @param Document $document The document to check
     * @param Tenant $currentTenant The current tenant viewing the document
     * @return bool True if document belongs to parent tenant
     */
    public function isInheritedDocument(Document $document, Tenant $currentTenant): bool
    {
        $documentTenant = $document->getTenant();

        if (!$documentTenant instanceof Tenant) {
            return false;
        }

        $documentTenantId = $documentTenant->getId();
        $currentTenantId = $currentTenant->getId();

        // Explicit null handling for unsaved entities
        if ($documentTenantId === null || $currentTenantId === null) {
            return false;
        }

        return $documentTenantId !== $currentTenantId;
    }

    /**
     * Check if user can edit a document (not inherited)
     *
     * @param Document $document The document
     * @param Tenant $currentTenant The current tenant
     * @return bool True if document can be edited
     */
    public function canEditDocument(Document $document, Tenant $currentTenant): bool
    {
        return !$this->isInheritedDocument($document, $currentTenant);
    }

    /**
     * Get document statistics for a tenant including inherited documents
     *
     * @param Tenant $tenant The tenant
     * @return array{total: int, ownDocuments: int, inheritedDocuments: int}
     */
    public function getDocumentStatsWithInheritance(Tenant $tenant): array
    {
        $allDocuments = $this->getDocumentsForTenant($tenant);
        $ownDocuments = $this->documentRepository->findByTenant($tenant);

        return [
            'total' => count($allDocuments),
            'ownDocuments' => count($ownDocuments),
            'inheritedDocuments' => count($allDocuments) - count($ownDocuments),
        ];
    }
}
