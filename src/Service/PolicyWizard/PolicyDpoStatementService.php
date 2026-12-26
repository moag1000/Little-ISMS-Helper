<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Attribute\OnlyCalledFrom;
use App\Entity\Document;
use App\Entity\User;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Repository\DocumentSectionRepository;
use App\Security\Authority\ExplicitRole;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use App\Service\Responsibility\ResponsibilityResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The data protection officer's statement on a policy with privacy text, given before the approval (GDPR Art. 39(1)(a),
 * advice on the duties; same pattern as the DPIA consultation). It decides nothing: the policy is approved by
 * {@see Document::POLICY_APPROVER_ROLES}, the officer only has to have been heard on the text being approved.
 *
 * Required only where there is someone to give it. Without an appointed officer (or with a current reason why none has to
 * be appointed) nothing is asked: "DSB nicht bestellt" is its own entry in "Mein Tag", and a block nobody can lift would
 * stop the approval for good. With the privacy module off the officer's steps are off, so is this one. A person who holds both roles gives the statement and then approves.
 */
class PolicyDpoStatementService
{
    public const string ROLE = 'ROLE_DPO';

    public function __construct(
        private readonly DocumentSectionRepository $sections,
        // Lazy: the resolver collects every deadline source, the statement source (which uses this service) included.
        #[Autowire(lazy: true)]
        private readonly ResponsibilityResolver $responsibility,
        private readonly ExplicitRole $explicitRole,
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly ModuleConfigurationService $modules,
    ) {
    }

    /** A policy with privacy sections, an appointed officer, and no statement on the current text yet. */
    public function isOpen(Document $document): bool
    {
        return $this->isRequired($document) && !$this->isGiven($document);
    }

    public function isRequired(Document $document): bool
    {
        $tenant = $document->getTenant();
        if ($tenant === null || !$this->modules->isModuleActiveForTenant('privacy', $tenant) || !$document->isPolicy() || $this->sections->findByDocument($document) === []) {
            return false;
        }

        return !$tenant->isDpoNotRequiredCurrent(new \DateTimeImmutable('today'))
            && $this->responsibility->usersHolding($tenant, self::ROLE) !== [];
    }

    /** Given on exactly this text: a changed text needs a new statement. */
    public function isGiven(Document $document): bool
    {
        return $document->getDpoStatementAt() !== null
            && $document->getDpoStatementBodyHash() === self::hashOf($document);
    }

    #[OnlyCalledFrom(callers: [\App\Controller\PolicyDpoStatementController::class], reason: 'the statement is given from the document page, by the officer')]
    public function record(Document $document, User $by, string $statement): void
    {
        if (!$this->explicitRole->holdsAssigned($by, self::ROLE)) {
            throw new BusinessRuleException('Only the data protection officer gives this statement', 'dpo_statement_role');
        }
        $statement = trim($statement);
        if ($statement === '') {
            throw new BusinessRuleException('The statement needs a text', 'dpo_statement_empty');
        }

        $document->recordDpoStatement($by, $statement, self::hashOf($document), new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->auditLogger->logCustom('document.dpo_statement', 'Document', $document->getId(), null, ['by' => $by->getId()]);
    }

    private static function hashOf(Document $document): string
    {
        return hash('sha256', (string) $document->getPolicyBody());
    }
}
