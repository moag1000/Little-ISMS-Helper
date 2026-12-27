<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use ApiPlatform\Metadata\IriConverterInterface;
use App\Entity\Asset;
use App\Entity\AuditLog;
use App\Entity\Person;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Mcp\McpSettings;
use App\Service\ApiTokenManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * /mcp end to end: bearer token only, organisation opt-in, JSON-RPC over
 * POST, tools answering with the token user's scope, direct writing only
 * with a writing token, never for reviewer roles, never for status.
 */
final class McpControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $user;
    private string $token;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $id = uniqid('mcp_', true);
        $this->tenant = (new Tenant())->setName('MCP Org ' . $id)->setCode('mcp_' . str_replace('.', '', $id));
        $this->em->persist($this->tenant);
        $this->user = (new User())
            ->setEmail($id . '@example.test')
            ->setFirstName('Ina')
            ->setLastName('Isb')
            ->setRoles(['ROLE_ISB'])
            ->setPassword('hashed')
            ->setTenant($this->tenant)
            ->setIsActive(true);
        $this->em->persist($this->user);
        $this->em->flush();

        $this->token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Laptop');
    }

    #[Test]
    public function withoutTokenTheAnswerIs401WithBearerChallenge(): void
    {
        $this->rpc('initialize', [], null);

        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('Bearer', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
    }

    #[Test]
    public function aSessionCookieAloneIsRefused(): void
    {
        $this->client->loginUser($this->user);
        $this->rpc('initialize', [], null);

        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function theOrganisationMustOptIn(): void
    {
        $this->rpc('initialize', []);
        self::assertResponseStatusCodeSame(403);

        $this->enable();
        $answer = $this->rpc('initialize', ['protocolVersion' => '2025-06-18']);
        self::assertResponseIsSuccessful();
        self::assertSame('2025-06-18', $answer['result']['protocolVersion'] ?? null);
    }

    #[Test]
    public function toolsAnswerInTheTokenUsersOrganisation(): void
    {
        $this->enable();

        $tools = array_column($this->rpc('tools/list')['result']['tools'] ?? [], 'name');
        foreach (['get_context', 'my_day', 'list_records', 'get_record', 'search', 'propose_draft'] as $name) {
            self::assertContains($name, $tools);
        }

        $context = $this->rpc('tools/call', ['name' => 'get_context'])['result'] ?? [];
        self::assertFalse($context['isError'] ?? true);
        self::assertSame($this->tenant->getName(), $context['structuredContent']['organisation']['name'] ?? null);
        self::assertContains('isb', $context['structuredContent']['personas'] ?? []);

        $listable = array_keys(array_filter($context['structuredContent']['resources'] ?? [], static fn (array $r): bool => $r['list']));
        self::assertNotEmpty($listable, 'REST resources are offered to list_records');
        $page = $this->rpc('tools/call', ['name' => 'list_records', 'arguments' => ['resource' => $listable[0], 'items_per_page' => 5]])['result'] ?? [];
        self::assertFalse($page['isError'] ?? true, (string) ($page['content'][0]['text'] ?? ''));
        self::assertIsArray($page['structuredContent']['items'] ?? null);

        $myDay = $this->rpc('tools/call', ['name' => 'my_day'])['result'] ?? [];
        self::assertFalse($myDay['isError'] ?? true, (string) ($myDay['content'][0]['text'] ?? ''));
    }

    #[Test]
    public function aReadOnlyTokenGetsNoWritingTool(): void
    {
        $this->enable();

        $tools = array_column($this->rpc('tools/list')['result']['tools'] ?? [], 'name');
        self::assertNotContains('save_record', $tools);
        $context = $this->rpc('tools/call', ['name' => 'get_context'])['result']['structuredContent'] ?? [];
        self::assertFalse($context['writing']['direct'] ?? true);

        $call = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'data' => ['title' => 'x']]]);
        self::assertSame(-32602, $call['error']['code'] ?? null);
    }

    /** #1207: an assistant that finds nothing can tell the person what exists only in the app. */
    #[Test]
    public function theContextNamesRecordTypesThatExistOnlyInTheApp(): void
    {
        $this->enable();

        $context = $this->rpc('tools/call', ['name' => 'get_context'])['result']['structuredContent'] ?? [];

        self::assertIsList($context['only_in_the_app'] ?? null);
        self::assertSame([], array_intersect($context['only_in_the_app'], array_keys($context['resources'])), 'a record type is either offered or listed as app-only');
        foreach (['BusinessProcess', 'Document'] as $offered) {
            self::assertArrayHasKey($offered, $context['resources'], $offered . ' is a resource since #1205/#1207');
        }
        self::assertFalse($context['resources']['Document']['create'] || $context['resources']['Document']['update'], 'documents are read-only for the assistant');
    }

    #[Test]
    public function aRejectedChoiceNamesTheAllowedValues(): void
    {
        $this->enable();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Schreiben', canWrite: true);

        $result = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'data' => [
            'title' => 'Falsche Kategorie',
            'description' => 'x',
            'category' => 'not_a_category',
            'probability' => 3,
            'impact' => 3,
        ]]], $token)['result'] ?? [];

        self::assertTrue($result['isError'] ?? false);
        $text = (string) ($result['content'][0]['text'] ?? '');
        self::assertStringContainsString('category:', $text);
        self::assertStringContainsString('(allowed:', $text, 'the message names what to send instead');
        self::assertStringContainsString('financial', $text);
    }

    /**
     * #1488: a refused value must not stay behind. The sub-request deserialises into the managed entity before it
     * validates; the audit write that follows in the same request flushed that half-applied entity.
     */
    #[Test]
    public function aRefusedValueIsNeverStored(): void
    {
        $this->enable();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Schreiben', canWrite: true);
        $owner = (new Person())->setFullName('Bea Buchhaltung')->setTenant($this->tenant);
        $this->em->persist($owner);
        $this->em->flush();
        $ownerIri = static::getContainer()->get(IriConverterInterface::class)->getIriFromResource($owner);
        $created = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'data' => [
            'title' => 'Ausgangswert', 'description' => 'x', 'category' => 'security', 'probability' => 3, 'impact' => 3,
            'riskOwnerPerson' => $ownerIri, 'person' => $ownerIri,
        ]]], $token)['result'] ?? [];
        $id = $created['structuredContent']['record']['id'] ?? null;
        self::assertIsInt($id, (string) ($created['content'][0]['text'] ?? ''));

        $refused = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'id' => $id, 'data' => ['category' => 'zz_not_allowed']]], $token)['result'] ?? [];
        self::assertTrue($refused['isError'] ?? false, 'an invalid choice is refused');

        $risk = $this->freshEm()->find(Risk::class, $id);
        self::assertSame('security', $risk?->getCategory(), 'the refused value was stored anyway');

        // The same refusal over REST in the person's own session.
        $this->client->loginUser($this->user);
        $this->client->request('PUT', '/api/risks/' . $id, [], [], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'], '{"category":"zz_not_allowed"}');
        self::assertContains($this->client->getResponse()->getStatusCode(), [403, 422, 400], 'REST refuses it as well: ' . substr((string) $this->client->getResponse()->getContent(), 0, 300));
        self::assertSame('security', $this->freshEm()->find(Risk::class, $id)?->getCategory(), 'REST stored the refused value');
    }

    #[Test]
    public function aWritingTokenCreatesAndChangesARecordInItsOrganisation(): void
    {
        $this->enable();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Schreiben', canWrite: true);
        // Before the first request: the client reboots the kernel per request.
        $owner = (new Person())->setFullName('Bea Buchhaltung')->setTenant($this->tenant);
        $this->em->persist($owner);
        $this->em->flush();

        $context = $this->rpc('tools/call', ['name' => 'get_context'], $token)['result']['structuredContent'] ?? [];
        self::assertTrue($context['writing']['direct'] ?? false);
        self::assertTrue($context['resources']['Risk']['create'] ?? false);

        $fields = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'data' => new \stdClass()]], $token)['result'] ?? [];
        self::assertFalse($fields['isError'] ?? true, (string) ($fields['content'][0]['text'] ?? ''));
        $described = $fields['structuredContent']['writable_fields'] ?? [];
        $writable = array_column($described, 'name');
        self::assertContains('title', $writable);
        // #1207: type, required flag and allowed values travel with the field, so a value is right the first time.
        $byName = array_column($described, null, 'name');
        self::assertTrue($byName['title']['required'] ?? false, 'title is required');
        self::assertContains('security', $byName['category']['allowed'] ?? [], 'allowed risk categories are named');
        foreach (['status', 'tenant', 'id', 'acceptanceApprovedBy', 'acceptanceApprovedAt'] as $never) {
            self::assertNotContains($never, $writable, $never . ' must not be writable through the assistant');
        }

        $ownerIri = static::getContainer()->get(IriConverterInterface::class)->getIriFromResource($owner);

        $created = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'data' => [
            'title' => 'Phishing gegen Buchhaltung',
            'description' => 'Aus dem Workshop',
            'category' => 'security',
            'probability' => 3,
            'impact' => 4,
            'riskOwnerPerson' => $ownerIri,
            'person' => $ownerIri,
        ]]], $token)['result'] ?? [];
        self::assertFalse($created['isError'] ?? true, (string) ($created['content'][0]['text'] ?? '') . $this->recentLogProblems());
        self::assertSame('created', $created['structuredContent']['operation'] ?? null);
        $id = $created['structuredContent']['record']['id'] ?? null;
        self::assertIsInt($id);

        $risk = $this->freshEm()->find(Risk::class, $id);
        self::assertInstanceOf(Risk::class, $risk);
        self::assertSame($this->tenant->getId(), $risk->getTenant()?->getId(), 'the tenant is forced to the token user\'s organisation');

        $changed = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'id' => $id, 'data' => [
            'title' => 'Phishing gegen Buchhaltung und Einkauf',
        ]]], $token)['result'] ?? [];
        self::assertFalse($changed['isError'] ?? true, (string) ($changed['content'][0]['text'] ?? ''));
        $risk = $this->freshEm()->find(Risk::class, $id);
        self::assertInstanceOf(Risk::class, $risk);
        self::assertSame('Phishing gegen Buchhaltung und Einkauf', $risk->getTitle());
        self::assertSame('Aus dem Workshop', $risk->getDescription(), 'an update changes only the fields sent');
        self::assertSame($this->tenant->getId(), $risk->getTenant()?->getId(), 'an update keeps the organisation');

        $status = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'id' => $id, 'data' => [
            'status' => 'accepted',
        ]]], $token)['result'] ?? [];
        self::assertTrue($status['isError'] ?? false, 'status goes through the lifecycle, not through save_record');

        $audit = $this->freshEm()->getRepository(AuditLog::class)->findBy(['action' => 'mcp.write', 'entityId' => $this->tokenId('Schreiben')]);
        self::assertNotEmpty($audit, 'every write is audit-logged as mcp.write');
    }

    /** #1207: a status is never written by the assistant — it proposes, a person accepts, the lifecycle runs. */
    #[Test]
    public function aStatusChangeIsProposedAndOnlyAcceptanceRunsTheLifecycle(): void
    {
        $this->enable();
        $this->user->setRoles(['ROLE_MANAGER']);
        $asset = (new Asset())->setName('Alter Server')->setAssetType('hardware')->setTenant($this->tenant);
        $asset->setConfidentialityValue(2);
        $asset->setIntegrityValue(2);
        $asset->setAvailabilityValue(2);
        $asset->setStatus('active');
        $this->em->persist($asset);
        $this->em->flush();
        $assetId = (int) $asset->getId();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Pflege', canWrite: true);

        $options = $this->rpc('tools/call', ['name' => 'draft_options', 'arguments' => ['resource' => 'Asset', 'id' => $assetId]], $token)['result'] ?? [];
        self::assertFalse($options['isError'] ?? true, (string) ($options['content'][0]['text'] ?? ''));
        $kinds = array_column($options['structuredContent']['options'] ?? [], null, 'kind');
        self::assertArrayHasKey('record.transition', $kinds, 'a status change is a draft type for every lifecycle record');
        self::assertStringContainsString('deactivate', (string) $kinds['record.transition']['facts']);
        self::assertTrue($kinds['record.transition']['needs_data']);

        $noReason = $this->rpc('tools/call', ['name' => 'propose_draft', 'arguments' => [
            'kind' => 'record.transition', 'resource' => 'Asset', 'id' => $assetId, 'data' => ['transition' => 'deactivate'],
        ]], $token)['result'] ?? [];
        self::assertTrue($noReason['isError'] ?? false, 'deactivate needs a reason');

        $proposed = $this->rpc('tools/call', ['name' => 'propose_draft', 'arguments' => [
            'kind' => 'record.transition', 'resource' => 'Asset', 'id' => $assetId,
            'data' => ['transition' => 'deactivate', 'reason' => 'Gerät steht seit Monaten im Lager'],
        ]], $token)['result'] ?? [];
        self::assertFalse($proposed['isError'] ?? true, (string) ($proposed['content'][0]['text'] ?? ''));
        $suggestionId = (int) ($proposed['structuredContent']['suggestion_id'] ?? 0);
        self::assertGreaterThan(0, $suggestionId);

        $em = $this->freshEm();
        self::assertSame('active', $em->find(Asset::class, $assetId)?->getStatus(), 'nothing is changed before a person decides');

        $suggestion = $em->find(\App\Entity\Suggestion::class, $suggestionId);
        self::assertInstanceOf(\App\Entity\Suggestion::class, $suggestion);
        $manager = $em->find(User::class, $this->user->getId());
        self::assertInstanceOf(User::class, $manager);
        static::getContainer()->get(\App\Service\Suggestion\SuggestionQueue::class)->accept($suggestion, $manager);

        self::assertSame('inactive', $this->freshEm()->find(Asset::class, $assetId)?->getStatus(), 'accepting runs the lifecycle transition');
    }

    /** Roadmap 1: a delivered statement is only a suggestion; accepting stores evidence and changes nothing else. */
    #[Test]
    public function deliveredEvidenceIsASuggestionAndAcceptingOnlyStoresItAsEvidence(): void
    {
        $this->enable();
        $control = (new \App\Entity\Control())
            ->setTenant($this->tenant)
            ->setControlId('EV-' . substr(md5(uniqid('', true)), 0, 6))
            ->setName('Mehrfaktor-Anmeldung')
            ->setDescription('test')
            ->setCategory('organizational')
            ->setApplicable(true)
            ->setImplementationStatus('in_progress');
        $this->em->persist($control);
        $this->em->flush();
        $controlId = (int) $control->getId();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Identitaetssystem', canWrite: true);
        $call = fn (array $data): array => $this->rpc('tools/call', ['name' => 'propose_draft', 'arguments' => [
            'kind' => 'evidence.offer', 'resource' => 'Control', 'id' => $controlId, 'data' => $data,
        ]], $token)['result'] ?? [];
        $statement = ['source' => 'Identity provider', 'summary' => 'MFA ist für 98 % der Konten erzwungen.', 'observed_at' => (new \DateTimeImmutable('-2 days'))->format('Y-m-d'), 'result' => 'ok'];

        $options = $this->rpc('tools/call', ['name' => 'draft_options', 'arguments' => ['resource' => 'Control', 'id' => $controlId]], $token)['result'] ?? [];
        self::assertArrayHasKey('evidence.offer', array_column($options['structuredContent']['options'] ?? [], null, 'kind'));

        foreach ([
            'no source' => ['source' => ''] + $statement,
            'future date' => ['observed_at' => (new \DateTimeImmutable('+1 day'))->format('Y-m-d')] + $statement,
            'stale date' => ['observed_at' => (new \DateTimeImmutable('-3 years'))->format('Y-m-d')] + $statement,
            'unknown result' => ['result' => 'fulfilled'] + $statement,
            'plain http link' => ['reference' => 'http://example.test/report'] + $statement,
        ] as $why => $bad) {
            self::assertTrue($call($bad)['isError'] ?? false, $why . ' is refused');
        }

        $proposed = $call($statement + ['reference' => 'https://example.test/report/1']);
        self::assertFalse($proposed['isError'] ?? true, (string) ($proposed['content'][0]['text'] ?? ''));
        $suggestionId = (int) ($proposed['structuredContent']['suggestion_id'] ?? 0);
        self::assertGreaterThan(0, $suggestionId);

        $em = $this->freshEm();
        $before = $em->find(\App\Entity\Control::class, $controlId);
        self::assertCount(0, $before->getEvidenceDocuments(), 'nothing is stored before a person decides');

        $suggestion = $em->find(\App\Entity\Suggestion::class, $suggestionId);
        $isb = $em->find(User::class, $this->user->getId());
        $document = static::getContainer()->get(\App\Service\Suggestion\SuggestionQueue::class)->accept($suggestion, $isb);

        self::assertInstanceOf(\App\Entity\Document::class, $document);
        $decided = $this->freshEm()->find(\App\Entity\Suggestion::class, $suggestionId);
        self::assertSame($document->getId(), $decided?->getResultId(), 'the decision keeps the link to the record it created');
        $control = $this->freshEm()->find(\App\Entity\Control::class, $controlId);
        self::assertCount(1, $control->getEvidenceDocuments());
        self::assertSame('in_progress', $control->getImplementationStatus(), 'evidence never sets the implementation status');
        $stored = $document->getFilePath();
        $file = static::getContainer()->get(\App\Service\Upload\ProtectedUploads::class)->resolve($stored);
        self::assertNotNull($file, 'the statement lies below var/uploads');
        self::assertSame($document->getSha256Hash(), hash_file('sha256', $file));
        self::assertStringContainsString('"result": "ok"', (string) file_get_contents($file));
        self::assertSame($this->tenant->getId(), $document->getTenant()?->getId());
        $again = $call($statement + ['reference' => 'https://example.test/report/1']);
        self::assertTrue($again['isError'] ?? false, 'a delivery that was accepted is not queued a second time');
        @unlink($file);
    }

    /** A statement for one requirement goes through the same queue, lands on the organisation's own fulfilment row and changes no value. */
    #[Test]
    public function evidenceForARequirementIsASuggestionAndLandsOnTheFulfillmentRowOnly(): void
    {
        $this->enable();
        $uid = substr(md5(uniqid('', true)), 0, 8);
        $framework = (new \App\Entity\ComplianceFramework())->setCode('EVF_' . strtoupper($uid))->setName('Evidence FW')
            ->setVersion('1.0')->setApplicableIndustry('all')->setRegulatoryBody('test');
        $this->em->persist($framework);
        $requirement = (new \App\Entity\ComplianceRequirement())->setFramework($framework)->setRequirementId('R-' . $uid)
            ->setTitle('Zugriffe')->setCategory('test')->setDescription('test')->setPriority('medium')->setRequirementType('control');
        $this->em->persist($requirement);
        $fulfillment = (new \App\Entity\ComplianceRequirementFulfillment())->setTenant($this->tenant)->setRequirement($requirement)->setFulfillmentPercentage(40);
        $this->em->persist($fulfillment);
        $other = (new Tenant())->setName('Fremde Org')->setCode('fo_' . $uid);
        $this->em->persist($other);
        $foreign = (new \App\Entity\ComplianceRequirementFulfillment())->setTenant($other)->setRequirement($requirement)->setFulfillmentPercentage(0);
        $this->em->persist($foreign);
        $this->em->flush();
        $fulfillmentId = (int) $fulfillment->getId();
        $foreignId = (int) $foreign->getId();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Skript', canWrite: true);
        $statement = ['source' => 'Skript', 'summary' => 'Alle Konten haben ein Ablaufdatum.', 'observed_at' => (new \DateTimeImmutable('-1 day'))->format('Y-m-d'), 'result' => 'ok'];
        $deliver = fn (int $id): array => $this->rpc('tools/call', ['name' => 'propose_draft', 'arguments' => [
            'kind' => 'evidence.offer', 'resource' => 'ComplianceRequirementFulfillment', 'id' => $id, 'data' => $statement,
        ]], $token)['result'] ?? [];

        self::assertTrue($deliver($foreignId)['isError'] ?? false, 'the fulfilment row of another organisation is unknown');

        $proposed = $deliver($fulfillmentId);
        self::assertFalse($proposed['isError'] ?? true, (string) ($proposed['content'][0]['text'] ?? ''));
        $suggestionId = (int) ($proposed['structuredContent']['suggestion_id'] ?? 0);
        self::assertGreaterThan(0, $suggestionId);
        $em = $this->freshEm();
        self::assertCount(0, $em->find(\App\Entity\ComplianceRequirementFulfillment::class, $fulfillmentId)->getEvidenceDocuments(), 'nothing is stored before a person decides');

        $suggestion = $em->find(\App\Entity\Suggestion::class, $suggestionId);
        $document = static::getContainer()->get(\App\Service\Suggestion\SuggestionQueue::class)->accept($suggestion, $em->find(User::class, $this->user->getId()));
        self::assertInstanceOf(\App\Entity\Document::class, $document);

        $em = $this->freshEm();
        $row = $em->find(\App\Entity\ComplianceRequirementFulfillment::class, $fulfillmentId);
        self::assertCount(1, $row->getEvidenceDocuments());
        self::assertSame(40, (int) $row->getFulfillmentPercentage(), 'evidence never sets the fulfilment');
        self::assertCount(0, $em->find(\App\Entity\ComplianceRequirement::class, $requirement->getId())->getEvidenceDocuments(), 'the global requirement carries no organisation\'s evidence');
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM compliance_fulfillment_evidence_documents WHERE compliance_requirement_fulfillment_id = ?', [$foreignId]), 'the other organisation\'s row stays empty');
        $file = static::getContainer()->get(\App\Service\Upload\ProtectedUploads::class)->resolve($document->getFilePath());
        self::assertStringContainsString('"requirement": "EVF_' . strtoupper($uid) . ' R-' . $uid . '"', (string) file_get_contents($file));
        @unlink((string) $file);
    }

    /** Deliveries from several systems stand side by side; a newer one of the same system replaces its pending predecessor. */
    #[Test]
    public function evidenceFromDifferentSystemsStandsSideBySideAndOnlyTheSameSystemIsReplaced(): void
    {
        $this->enable();
        $control = (new \App\Entity\Control())
            ->setTenant($this->tenant)
            ->setControlId('EV-' . substr(md5(uniqid('', true)), 0, 6))
            ->setName('Patchstand')
            ->setDescription('test')
            ->setCategory('organizational')
            ->setApplicable(true)
            ->setImplementationStatus('implemented');
        $this->em->persist($control);
        $this->em->flush();
        $controlId = (int) $control->getId();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Skripte', canWrite: true);
        $deliver = function (string $source, string $daysAgo, string $summary) use ($controlId, $token): int {
            $r = $this->rpc('tools/call', ['name' => 'propose_draft', 'arguments' => [
                'kind' => 'evidence.offer', 'resource' => 'Control', 'id' => $controlId,
                'data' => ['source' => $source, 'summary' => $summary, 'observed_at' => (new \DateTimeImmutable('-' . $daysAgo . ' days'))->format('Y-m-d'), 'result' => 'ok'],
            ]], $token)['result'] ?? [];
            self::assertFalse($r['isError'] ?? true, (string) ($r['content'][0]['text'] ?? ''));

            return (int) $r['structuredContent']['suggestion_id'];
        };

        $idp = $deliver('Identity provider', '40', 'MFA bei 97 %.');
        $mdm = $deliver('Device management', '5', 'Patchstand 99 %.');
        $idpNewer = $deliver('Identity provider', '3', 'MFA bei 98 %.');

        $em = $this->freshEm();
        self::assertSame('superseded', $em->find(\App\Entity\Suggestion::class, $idp)?->getStatus()->value, 'the same system\'s older pending delivery is replaced');
        self::assertSame('pending', $em->find(\App\Entity\Suggestion::class, $mdm)?->getStatus()->value, 'another system\'s delivery is kept');
        self::assertSame('pending', $em->find(\App\Entity\Suggestion::class, $idpNewer)?->getStatus()->value);

        $again = $this->rpc('tools/call', ['name' => 'propose_draft', 'arguments' => [
            'kind' => 'evidence.offer', 'resource' => 'Control', 'id' => $controlId,
            'data' => ['source' => 'Identity provider', 'summary' => 'MFA bei 98 %.', 'observed_at' => (new \DateTimeImmutable('-3 days'))->format('Y-m-d'), 'result' => 'ok'],
        ]], $token)['result'] ?? [];
        self::assertSame($idpNewer, (int) ($again['structuredContent']['suggestion_id'] ?? 0), 'the same statement twice is one entry');
    }

    /** Who may deliver and accept: not another organisation, not a reviewer role, not a plain user, not an organisation without MCP. */
    #[Test]
    public function evidenceDeliveryStaysWithinOrganisationAndRole(): void
    {
        $control = (new \App\Entity\Control())
            ->setTenant($this->tenant)
            ->setControlId('EV-' . substr(md5(uniqid('', true)), 0, 6))
            ->setName('Zugriffe')
            ->setDescription('test')
            ->setCategory('organizational')
            ->setApplicable(true)
            ->setImplementationStatus('implemented');
        $this->em->persist($control);
        $other = (new Tenant())->setName('Fremde Org')->setCode('fo_' . substr(md5(uniqid('', true)), 0, 8));
        $this->em->persist($other);
        $this->em->flush();
        $controlId = (int) $control->getId();
        $tokens = static::getContainer()->get(ApiTokenManager::class);
        $statement = ['source' => 'Skript', 'summary' => 'Alle Konten haben ein Ablaufdatum.', 'observed_at' => (new \DateTimeImmutable('-1 day'))->format('Y-m-d'), 'result' => 'ok'];
        $deliver = fn (string $token, int $id = 0): array => $this->rpc('tools/call', ['name' => 'propose_draft', 'arguments' => [
            'kind' => 'evidence.offer', 'resource' => 'Control', 'id' => $id ?: $controlId, 'data' => $statement,
        ]], $token);
        $makeUser = function (string $name, Tenant $tenant, string $role) {
            $user = (new User())->setEmail(uniqid($name . '_', true) . '@example.test')->setFirstName($name)->setLastName('Test')
                ->setRoles([$role])->setPassword('hashed')->setTenant($tenant)->setIsActive(true);
            $this->em->persist($user);
            $this->em->flush();

            return $user;
        };
        $writer = $tokens->mint($this->user, 'Skript', canWrite: true);
        $outsider = $tokens->mint($makeUser('Otto', $other, 'ROLE_ISB'), 'Fremd', canWrite: true);
        $plain = $tokens->mint($makeUser('Paula', $this->tenant, 'ROLE_USER'), 'Nutzer', canWrite: true);
        $auditor = $tokens->mint($makeUser('Axel', $this->tenant, 'ROLE_AUDITOR'), 'Pruefer', canWrite: true);
        $otherTenantId = (int) $other->getId();

        // Organisation has not opted in to MCP.
        $deliver($writer);
        self::assertResponseStatusCodeSame(403);

        $this->enable();
        static::getContainer()->get(McpSettings::class)->save($this->em->find(Tenant::class, $otherTenantId), true, true, false);

        $foreign = $deliver($outsider)['result'] ?? [];
        self::assertTrue($foreign['isError'] ?? false, 'a control of another organisation is unknown to the delivery');
        $plainResult = $deliver($plain)['result'] ?? [];
        self::assertTrue($plainResult['isError'] ?? false, 'a plain user (no decision role, not responsible) cannot put evidence in the queue');
        $call = $deliver($auditor);
        self::assertTrue($call['result']['isError'] ?? false, 'a reviewer role cannot queue a delivery (read-only)');

        self::assertSame(0, (int) $this->freshEm()->getRepository(\App\Entity\Suggestion::class)->count(['tenant' => $this->tenant->getId()]), 'nothing was queued');
        self::assertSame(0, (int) $this->freshEm()->getRepository(\App\Entity\Suggestion::class)->count(['tenant' => $otherTenantId]), 'nothing was queued for the other organisation either');

        // The ISB of the own organisation can.
        $ok = $deliver($writer)['result'] ?? [];
        self::assertFalse($ok['isError'] ?? true, (string) ($ok['content'][0]['text'] ?? ''));
    }

    #[Test]
    public function aReviewerRoleStaysReadOnlyEvenWithAWritingToken(): void
    {
        $this->enable();
        $this->user->setRoles(['ROLE_AUDITOR']);
        $this->em->flush();
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Prüfer', canWrite: true);

        $tools = array_column($this->rpc('tools/list', [], $token)['result']['tools'] ?? [], 'name');
        self::assertNotContains('save_record', $tools);
        $call = $this->rpc('tools/call', ['name' => 'save_record', 'arguments' => ['resource' => 'Risk', 'data' => ['title' => 'x']]], $token);
        self::assertSame(-32602, $call['error']['code'] ?? null);
    }

    #[Test]
    public function theOrganisationCanSwitchWritingOff(): void
    {
        $this->enable();
        $tenant = $this->em->find(Tenant::class, $this->tenant->getId());
        self::assertInstanceOf(Tenant::class, $tenant);
        static::getContainer()->get(McpSettings::class)->setWriteEnabled($tenant, false);
        $token = static::getContainer()->get(ApiTokenManager::class)->mint($this->user, 'Schreiben', canWrite: true);

        $tools = array_column($this->rpc('tools/list', [], $token)['result']['tools'] ?? [], 'name');
        self::assertNotContains('save_record', $tools);
        self::assertContains('propose_draft', $tools, 'drafts into the queue stay possible');
    }

    #[Test]
    public function getIsNotSpoken(): void
    {
        $this->client->request('GET', '/mcp', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $this->token]);

        self::assertResponseStatusCodeSame(405);
    }

    private function enable(): void
    {
        $tenant = $this->em->find(Tenant::class, $this->tenant->getId());
        self::assertInstanceOf(Tenant::class, $tenant);
        static::getContainer()->get(McpSettings::class)->save($tenant, true, true, false);
    }

    /** The client reboots the kernel per request: read through the current container's entity manager. */
    private function freshEm(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    /** Warnings and errors at the end of the test log, so a failure in a sub-request shows its cause. */
    private function recentLogProblems(): string
    {
        $file = static::getContainer()->getParameter('kernel.logs_dir') . '/test.log';
        if (!is_file($file)) {
            return '';
        }
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return '';
        }
        fseek($handle, max(0, filesize($file) - 200_000));
        $tail = (string) stream_get_contents($handle);
        fclose($handle);
        $lines = array_filter(explode("\n", $tail), static fn (string $l): bool => (bool) preg_match('/\.(WARNING|ERROR|CRITICAL):/', $l));

        return "\n" . implode("\n", array_map(static fn (string $l): string => mb_substr($l, 0, 1500), array_slice($lines, -8)));
    }

    private function tokenId(string $label): ?int
    {
        $token = $this->freshEm()->getRepository(\App\Entity\ApiToken::class)->findOneBy(['user' => $this->user, 'label' => $label]);

        return $token?->getId();
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function rpc(string $method, array $params = [], ?string $token = 'default'): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . ($token === 'default' ? $this->token : $token);
        }
        $this->client->request('POST', '/mcp', server: $server, content: (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params === [] ? new \stdClass() : $params,
        ]));

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
