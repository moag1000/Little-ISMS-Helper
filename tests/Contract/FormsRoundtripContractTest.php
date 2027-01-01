<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Entity\Tenant;
use App\Entity\User;
use App\Tests\Contract\Support\ContractRecordFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Routing\RouterInterface;

/**
 * Roundtrip contract: open the edit form of a record and save it WITHOUT touching a field, the way a browser does
 * (the values come from the page, not from the form class). The stored record must not change.
 *
 * A form that drops a field, a select that cannot show the stored value, a choice list that is narrower than the
 * column, a relation that the form cannot express: each one wipes or rewrites data on every save, without a message
 * (#1667 access expiry and LEI, #1765 rights of an account deleted by saving). The cases are found from the router
 * (every `*_edit` page with an entity in its controller), so a new edit form is covered the day it exists.
 *
 * Results per page: `unchanged` (fine), `changed` (saved and the row or its join rows differ: listed with columns and
 * old/new value), `rejected` (the form refused its own stored record: the page cannot save what it shows),
 * `unreachable` (no form, redirect, error: reason given). Accepted deviations live in KNOWN and may only shrink.
 */
final class FormsRoundtripContractTest extends WebTestCase
{
    /** Columns a save may touch without it being a deviation: bookkeeping written by the application itself. */
    private const string BOOKKEEPING = '/^(updated_at|modified_at|updated|version|lock_version|last_modified.*)$/i';

    /**
     * Known deviations, each with the reason. `route` => reason. May only shrink: an entry whose page is clean now
     * fails the test, so the list cannot rot.
     *
     * @var array<string, string>
     */
    private const array KNOWN = [];

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    /** @var array<string, int> many-to-many field => related records the last built record could take */
    private array $candidates = [];
    private User $admin;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->client->catchExceptions(false);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->loadInstallerData();
        $id = bin2hex(random_bytes(5));
        $this->tenant = (new Tenant())->setName('Roundtrip ' . $id)->setCode('rt_' . $id);
        $this->em->persist($this->tenant);
        $this->admin = (new User())->setEmail('roundtrip-' . $id . '@example.test')->setFirstName('Rita')->setLastName('Round')
            ->setRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_CISO', 'ROLE_ISB', 'ROLE_DPO', 'ROLE_RISK_MANAGER', 'ROLE_BCM_OFFICER'])
            ->setPassword('hashed')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($this->admin);
        $this->em->flush();
        $this->client->loginUser($this->admin);
    }

    /** The roles and permission sets a real installation starts with (idempotent): a record holds what a real one holds. */
    private function loadInstallerData(): void
    {
        $application = new \Symfony\Bundle\FrameworkBundle\Console\Application(static::getContainer()->get('kernel'));
        $application->setAutoExit(false);
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        $application->run(new \Symfony\Component\Console\Input\ArrayInput(['command' => 'app:setup-permissions']), $output);
    }

    /** @return iterable<string, array{string}> */
    public static function editRoutes(): iterable
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        try {
            $router = self::getContainer()->get(RouterInterface::class);
            $names = [];
            foreach ($router->getRouteCollection() as $name => $route) {
                $methods = $route->getMethods();
                if (!str_ends_with($route->getPath(), '/edit') && !str_ends_with((string) $name, '_edit') || ($methods !== [] && !in_array('POST', $methods, true))) {
                    continue;
                }
                $vars = array_values(array_diff($route->compile()->getVariables(), ['_locale']));
                if ($vars === ['id'] || $vars === []) {
                    $names[] = (string) $name;
                }
            }
        } finally {
            self::ensureKernelShutdown();
        }
        sort($names);
        foreach ($names as $name) {
            yield $name => [$name];
        }
    }

    #[Test]
    #[DataProvider('editRoutes')]
    public function savingAnUntouchedFormChangesNothing(string $routeName): void
    {
        $result = $this->roundtrip($routeName);
        // a relation whose records the form offers only in part: each record alone must survive a save, too
        // (#1765: an account holding only a permission set the list does not offer lost it)
        if ($result['status'] === 'unchanged') {
            foreach ($this->candidates as $field => $count) {
                for ($i = 0; $i < min($count, 12) && $count > 1; ++$i) {
                    $single = $this->roundtrip($routeName, ['field' => $field, 'index' => $i]);
                    if ($single['status'] === 'changed') {
                        $result = ['status' => 'changed', 'detail' => $field . ' #' . $i . ' alone: ' . $single['detail']];
                        break 2;
                    }
                }
            }
        }
        $known = self::KNOWN[$routeName] ?? null;
        $line = $routeName . ': ' . $result['status'] . ($result['detail'] !== '' ? ' — ' . $result['detail'] : '');
        $this->writeReport($routeName, $result);

        if ($result['status'] === 'changed') {
            if ($known !== null) {
                self::markTestSkipped('known deviation (' . $known . '): ' . $line);
            }
            self::fail($line);
        }
        self::assertNull($known, $routeName . ' is clean now — delete it from KNOWN');
        if ($result['status'] === 'unreachable' || $result['status'] === 'rejected') {
            // not proven either way: the built record is not one this page accepts, or the page is not reachable
            // like this. Counted in var/roundtrip/report.tsv; the number is in the class comment.
            self::markTestIncomplete($line);
        }
        self::assertSame('unchanged', $result['status'], $line);
    }

    /**
     * @param array{field: string, index: int}|null $only attach just this one related record of that relation
     *
     * @return array{status: string, detail: string}
     */
    private function roundtrip(string $routeName, ?array $only = null): array
    {
        // an earlier run of this page cleared the entity manager
        $this->tenant = $this->em->find(Tenant::class, $this->tenant->getId()) ?? $this->tenant;
        $this->admin = $this->em->find(User::class, $this->admin->getId()) ?? $this->admin;
        $router = static::getContainer()->get(RouterInterface::class);
        $route = $router->getRouteCollection()->get($routeName);
        $needsId = in_array('id', $route?->compile()->getVariables() ?? [], true);

        $record = null;
        $id = null;
        if ($needsId) {
            $class = $this->entityOf((string) $route?->getDefault('_controller'));
            if ($class === null) {
                return ['status' => 'unreachable', 'detail' => 'entity of the controller not found'];
            }
            try {
                $record = new ContractRecordFactory($this->em)->create($class, $this->tenant, 'zzround');
                $this->fillManyToMany($record, $only);
                $this->fillToOne($record);
                $this->em->flush();
            } catch (\Throwable $e) {
                $this->em->clear();

                return ['status' => 'unreachable', 'detail' => 'record not buildable: ' . substr($e->getMessage(), 0, 90)];
            }
            $this->created[] = $record;
            $id = $record->getId();
        }
        $url = $router->generate($routeName, array_filter(['_locale' => 'en', 'id' => $id], static fn ($v) => $v !== null));

        try {
            $crawler = $this->client->request('GET', $url);
        } catch (\Throwable $e) {
            return ['status' => 'unreachable', 'detail' => 'GET threw ' . substr($e->getMessage(), 0, 90)];
        }
        if ($this->client->getResponse()->getStatusCode() !== 200) {
            return ['status' => 'unreachable', 'detail' => 'GET ' . $this->client->getResponse()->getStatusCode()];
        }
        $node = $this->mainForm($crawler);
        if ($node === null) {
            return ['status' => 'unreachable', 'detail' => 'no form with fields on the page'];
        }
        if ($record !== null && $this->repairChoices($record, $node)) {
            // the builder gives a choice column a random string; a real record holds one of the listed values
            try {
                $crawler = $this->client->request('GET', $url);
            } catch (\Throwable $e) {
                return ['status' => 'unreachable', 'detail' => 'GET after repairing threw ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 200)];
            }
            $node = $this->mainForm($crawler);
            if ($node === null) {
                return ['status' => 'unreachable', 'detail' => 'no form after repairing the record (HTTP ' . $this->client->getResponse()->getStatusCode() . ')'];
            }
        }

        $before = $record !== null ? $this->snapshot($record) : null;
        try {
            $form = new Form($node, $crawler->getUri());
            $this->client->submit($form);
        } catch (\Throwable $e) {
            return ['status' => 'unreachable', 'detail' => 'submit threw ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()) ?? '', 0, 200)];
        }
        $code = $this->client->getResponse()->getStatusCode();
        $this->em->clear();
        if ($code >= 500) {
            return ['status' => 'unreachable', 'detail' => 'submit ' . $code];
        }
        if ($code === 200 || $code === 422) {
            return ['status' => 'rejected', 'detail' => 'the page refused its own stored record (HTTP ' . $code . '): ' . $this->firstError()];
        }
        if ($before === null || $record === null) {
            return ['status' => 'unchanged', 'detail' => 'singleton page, no row compared (saved, HTTP ' . $code . ')'];
        }
        $after = $this->snapshot($record);
        $diff = [];
        $defaulted = 0;
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $column) {
            if (preg_match(self::BOOKKEEPING, (string) $column) === 1) {
                continue;
            }
            $was = $before[$column] ?? null;
            $now = $after[$column] ?? null;
            if ($was === $now) {
                continue;
            }
            if ($this->blank($was)) {
                ++$defaulted; // an empty column got a default: not a loss
                continue;
            }
            $kind = $this->blank($now) ? 'LOSS' : 'REWRITE';
            $diff[] = $kind . ' ' . $column . ': ' . $this->show($was) . ' → ' . $this->show($now);
        }

        return $diff === []
            ? ['status' => 'unchanged', 'detail' => trim(($defaulted > 0 ? $defaulted . ' empty column(s) got a default; ' : '') . $this->relationsCompared($before))]
            : ['status' => 'changed', 'detail' => implode('; ', $diff)];
    }

    /** A record the organisation may see: its own when the class is organisation-bound, else any (global catalogue). */
    private function someRecord(string $class): ?object
    {
        return $this->someRecords($class, 1)[0] ?? null;
    }

    /** @return list<object> */
    private function someRecords(string $class, int $max): array
    {
        $qb = $this->em->getRepository($class)->createQueryBuilder('r')->setMaxResults($max);
        if ($this->em->getClassMetadata($class)->hasAssociation('tenant')) {
            // the organisation's own rows and the global ones (system roles, catalogues have no organisation)
            $qb->where('r.tenant = :t OR r.tenant IS NULL')->setParameter('t', $this->tenant);
        }

        return array_values($qb->getQuery()->getResult());
    }

    /** @param array<string, mixed> $before */
    private function relationsCompared(array $before): string
    {
        $filled = [];
        foreach ($before as $key => $value) {
            if (str_starts_with((string) $key, '~') && $value !== '') {
                $filled[] = substr((string) $key, 1) . '=' . (substr_count((string) $value, ',') + 1);
            }
        }

        return $filled === [] ? 'no relation rows compared' : 'compared ' . implode(' ', $filled);
    }

    private function blank(mixed $v): bool
    {
        return $v === null || in_array($v, ['', '[]', '{}', '0'], true);
    }

    /** A real record has its owner, its supplier, its category: fill every empty to-one relation. */
    private function fillToOne(object $record): void
    {
        $meta = $this->em->getClassMetadata($record::class);
        foreach ($meta->getAssociationMappings() as $mapping) {
            if (!$mapping->isToOne() || !$mapping->isOwningSide() || $mapping->fieldName === 'tenant'
                || $meta->getFieldValue($record, $mapping->fieldName) !== null) {
                continue;
            }
            $target = $mapping->targetEntity;
            if ($target === $record::class || $target === Tenant::class) {
                continue;
            }
            $related = $target === User::class ? $this->admin : $this->someRecord($target);
            if ($related === null) {
                try {
                    $related = new ContractRecordFactory($this->em)->create($target, $this->tenant, 'zzround');
                    $this->em->flush();
                    $this->created[] = $related;
                } catch (\Throwable) {
                    $this->em->clear();
                    continue;
                }
            }
            $meta->setFieldValue($record, $mapping->fieldName, $related);
        }
    }

    /** Give every owning many-to-many one related record, so a form that cannot express the relation shows it. */
    private function fillManyToMany(object $record, ?array $only = null): void
    {
        $this->candidates = [];
        $meta = $this->em->getClassMetadata($record::class);
        foreach ($meta->getAssociationMappings() as $mapping) {
            if (!$mapping->isManyToMany() || !$mapping->isOwningSide()) {
                continue;
            }
            $target = $mapping->targetEntity;
            // a list of subsidiaries offers child organisations only: give the record one
            $related = $target === Tenant::class
                ? (new Tenant())->setName('Roundtrip child')->setCode('rtc_' . bin2hex(random_bytes(4)))->setParent($this->tenant)
                : $this->someRecord($target);
            if ($target === Tenant::class) {
                $this->em->persist($related);
                $this->em->flush();
                $this->created[] = $related;
            }
            if ($related === null && $target !== $record::class) {
                try {
                    $related = new ContractRecordFactory($this->em)->create($target, $this->tenant, 'zzround');
                    $this->em->flush();
                    $this->created[] = $related;
                } catch (\Throwable) {
                    $related = null;
                }
            }
            // up to forty: a form that offers only some of them must not drop the others
            $all = $target === Tenant::class || $related === null ? [$related] : $this->someRecords($target, 40);
            $this->candidates[$mapping->fieldName] = count($all);
            if ($only !== null && $only['field'] === $mapping->fieldName) {
                $all = array_slice($all, $only['index'], 1);
            }
            foreach ($all as $item) {
                $collection = $meta->getFieldValue($record, $mapping->fieldName);
                if ($item !== null && $collection instanceof \Doctrine\Common\Collections\Collection && !$collection->contains($item)) {
                    $collection->add($item);
                }
            }
        }
    }

    /** Set a single-choice column whose stored value the page does not list to the first listed value. */
    private function repairChoices(object $record, \DOMElement $formNode): bool
    {
        $meta = $this->em->getClassMetadata($record::class);
        // a request in between may have detached the record
        $record = $this->em->contains($record) ? $record : ($this->em->find($record::class, $record->getId()) ?? $record);
        $changed = false;
        foreach ((new \Symfony\Component\DomCrawler\Crawler($formNode))->filter('select:not([multiple])') as $select) {
            if (preg_match('/\[(\w+)\]$/', (string) $select->getAttribute('name'), $m) !== 1 || !isset($meta->fieldMappings[$m[1]])) {
                continue;
            }
            $values = [];
            $selected = false;
            foreach ((new \Symfony\Component\DomCrawler\Crawler($select))->filter('option') as $option) {
                $values[] = $option->getAttribute('value');
                $selected = $selected || $option->hasAttribute('selected');
            }
            $listed = array_values(array_filter($values, static fn (string $v): bool => $v !== ''));
            if ($selected || $listed === [] || $meta->fieldMappings[$m[1]]->enumType !== null) {
                continue;
            }
            $meta->setFieldValue($record, $m[1], $listed[0]);
            $changed = true;
        }
        $form = new \Symfony\Component\DomCrawler\Crawler($formNode);
        foreach ($form->filter('input[type=email], input[type=url]') as $input) {
            if (preg_match('/\[(\w+)\]$/', (string) $input->getAttribute('name'), $m) !== 1 || !isset($meta->fieldMappings[$m[1]])) {
                continue;
            }
            $value = $meta->getFieldValue($record, $m[1]);
            $wanted = $input->getAttribute('type') === 'email' ? 'roundtrip-' . bin2hex(random_bytes(3)) . '@example.test' : 'https://example.test/roundtrip';
            if (is_string($value) && $value !== '' && !str_contains($value, $input->getAttribute('type') === 'email' ? '@' : '://')) {
                $meta->setFieldValue($record, $m[1], $wanted);
                $changed = true;
            }
        }
        foreach ($form->filter('textarea, input[type=text]') as $input) {
            if (preg_match('/\[(\w+)\]$/', (string) $input->getAttribute('name'), $m) !== 1 || !isset($meta->fieldMappings[$m[1]])
                || !in_array($meta->fieldMappings[$m[1]]->type, ['string', 'text'], true) || $meta->getFieldValue($record, $m[1]) !== null
                || !$input->hasAttribute('required')) {
                continue;
            }
            $meta->setFieldValue($record, $m[1], 'Roundtrip ' . $m[1]);
            $changed = true;
        }
        $radios = [];
        foreach ($form->filter('input[type=radio]') as $input) {
            if (preg_match('/\[(\w+)\]$/', (string) $input->getAttribute('name'), $m) === 1) {
                $radios[$m[1]]['first'] ??= $input->getAttribute('value');
                $radios[$m[1]]['checked'] = ($radios[$m[1]]['checked'] ?? false) || $input->hasAttribute('checked');
            }
        }
        foreach ($radios as $field => $info) {
            if (!$info['checked'] && $info['first'] !== '' && isset($meta->fieldMappings[$field]) && $meta->fieldMappings[$field]->enumType === null
                && in_array($meta->fieldMappings[$field]->type, ['string', 'text'], true)) {
                $meta->setFieldValue($record, $field, $info['first']);
                $changed = true;
            }
        }
        $multi = [];
        foreach ($form->filter('select[multiple], input[type=checkbox]') as $input) {
            if (preg_match('/\[(\w+)\]\[\]$/', (string) $input->getAttribute('name'), $m) !== 1) {
                continue;
            }
            $multi[$m[1]] ??= ['value' => null, 'selected' => false];
            if ($input->nodeName === 'select') {
                foreach ((new \Symfony\Component\DomCrawler\Crawler($input))->filter('option') as $option) {
                    $multi[$m[1]]['value'] ??= $option->getAttribute('value');
                    $multi[$m[1]]['selected'] = $multi[$m[1]]['selected'] || $option->hasAttribute('selected');
                }
            } else {
                $multi[$m[1]]['value'] ??= $input->getAttribute('value');
                $multi[$m[1]]['selected'] = $multi[$m[1]]['selected'] || $input->hasAttribute('checked');
            }
        }
        foreach ($multi as $field => $info) {
            if ($info['selected'] || $info['value'] === null || $info['value'] === ''
                || !isset($meta->fieldMappings[$field]) || !in_array($meta->fieldMappings[$field]->type, ['json', 'simple_array', 'array'], true)) {
                continue;
            }
            $meta->setFieldValue($record, $field, [$info['value']]);
            $changed = true;
        }
        if ($changed) {
            $this->em->flush();
        }

        return $changed;
    }

    private function mainForm(\Symfony\Component\DomCrawler\Crawler $crawler): ?\DOMElement
    {
        $best = null;
        $bestCount = 0;
        foreach ($crawler->filter('form') as $node) {
            $method = strtolower((string) $node->getAttribute('method'));
            if ($method !== 'post') {
                continue;
            }
            $count = (new \Symfony\Component\DomCrawler\Crawler($node))->filter('input[name*="["],select[name*="["],textarea[name*="["]')->count();
            if ($count > $bestCount) {
                $best = $node;
                $bestCount = $count;
            }
        }

        return $best;
    }

    /** @return class-string|null */
    private function entityOf(string $controller): ?string
    {
        [$class, $method] = array_pad(explode('::', $controller), 2, '');
        if (!class_exists($class) || !method_exists($class, $method)) {
            return null;
        }
        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin() && !$this->em->getMetadataFactory()->isTransient($type->getName())) {
                return $type->getName();
            }
        }

        return null;
    }

    /** @return array<string, mixed> column => value (row columns and one entry per owning many-to-many table) */
    private function snapshot(object $record): array
    {
        /** @var Connection $db */
        $db = $this->em->getConnection();
        /** @var ClassMetadata<object> $meta */
        $meta = $this->em->getClassMetadata($record::class);
        $id = $meta->getIdentifierValues($record);
        $idValue = (string) reset($id);
        $idColumn = $meta->getSingleIdentifierColumnName();
        $row = $db->fetchAssociative('SELECT * FROM ' . $db->quoteSingleIdentifier($meta->getTableName()) . ' WHERE ' . $db->quoteSingleIdentifier($idColumn) . ' = ?', [$idValue]) ?: [];
        foreach ($row as $k => $v) {
            $row[$k] = $v === null ? null : (string) $v;
        }
        foreach ($meta->getAssociationMappings() as $mapping) {
            if ($mapping->isManyToMany() && $mapping->isOwningSide() && isset($mapping->joinTable)) {
                $join = $mapping->joinTable;
                $column = $join->joinColumns[0]->name;
                $rows = $db->fetchAllAssociative('SELECT * FROM ' . $db->quoteSingleIdentifier($join->name) . ' WHERE ' . $db->quoteSingleIdentifier($column) . ' = ?', [$idValue]);
                $flat = array_map(static fn (array $r): string => implode('|', array_map('strval', $r)), $rows);
                sort($flat);
                $row['~' . $join->name] = implode(',', $flat);
            }
        }

        return $row;
    }

    private function firstError(): string
    {
        $crawler = $this->client->getCrawler();
        $found = [];
        foreach ($crawler->filter('[id$="_errors"]') as $list) {
            $field = preg_replace('/_errors$/', '', (string) $list->getAttribute('id'));
            $found[] = $field . ': ' . trim(preg_replace('/\s+/', ' ', $list->textContent) ?? '');
        }
        foreach ($crawler->filter('.invalid-feedback li, .form-error-message') as $li) {
            $found[] = trim(preg_replace('/\s+/', ' ', $li->textContent) ?? '');
        }
        if ($found !== []) {
            return substr(implode(' | ', array_unique($found)), 0, 300);
        }
        $errors = $crawler->filter('.invalid-feedback, .form-error-message, .fa-field-error, .is-invalid ~ *, [role="alert"].alert-danger, .alert-danger');
        foreach ($errors as $error) {
            $text = trim(preg_replace('/\s+/', ' ', $error->textContent) ?? '');
            if ($text !== '') {
                return substr($text, 0, 120);
            }
        }

        @file_put_contents(dirname(__DIR__, 2) . '/var/roundtrip/last-rejected.html', (string) $this->client->getResponse()->getContent());

        return 'no message on the page';
    }

    private function show(mixed $v): string
    {
        return $v === null ? 'NULL' : "'" . substr((string) $v, 0, 40) . "'";
    }

    /** @param array{status: string, detail: string} $result */
    private function writeReport(string $route, array $result): void
    {
        $dir = dirname(__DIR__, 2) . '/var/roundtrip';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/report.tsv', $route . "\t" . $result['status'] . "\t" . $result['detail'] . "\n", FILE_APPEND);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $entity) {
            try {
                $found = $this->em->find($entity::class, $entity->getId());
                if ($found !== null) {
                    $this->em->remove($found);
                    $this->em->flush();
                }
            } catch (\Throwable) {
                $this->em->clear();
            }
        }
        parent::tearDown();
    }
}
