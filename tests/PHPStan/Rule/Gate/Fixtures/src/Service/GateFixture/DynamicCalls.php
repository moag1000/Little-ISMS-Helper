<?php

declare(strict_types=1);

namespace App\Service\GateFixture;

use App\Entity\Asset;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Document;
use App\Entity\Workflow;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gate 107 fixture (G1a): the hiding spellings of the ninth assessment's mutation table (G-number on the line).
 * Every `expect:` line must be reported, every other line must stay silent.
 */
final class DynamicCalls
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function names(Document $doc, string $field): void
    {
        $m = 'set' . 'NoOrganisation'; // G2
        $this->tenantContext->{$m}(); // expect: gate107.dynamicName
        $doc->{'setStatus'}('published'); // expect: gate107.dynamicName
        $doc?->{'set' . ucfirst($field)}('x'); // expect: gate107.dynamicName
        $doc->{'get' . ucfirst($field)}(); // a read accessor
        $getter = 'is' . ucfirst($field);
        $doc->$getter();
        foreach (['getName', 'getTitle'] as $read) {
            $doc->$read();
        }
        $cls = 'App\Service\TenantContext'; // expect: gate107.classNameString
        $cls::{$m}(); // expect: gate107.dynamicName
    }

    public function functions(Document $doc, \Closure $later, callable $callback): void
    {
        $fn = 'unl' . 'ink'; // G87
        $fn('/tmp/' . $doc->getFilePath()); // expect: gate107.dynamicFunction
        $pair = [$this->tenantContext, 'setNoOrganisation'];
        $pair(); // expect: gate107.dynamicFunction
        $later();
        $callback();
    }

    public function news(): object
    {
        $cls = Asset::class; // G68
        $a = new $cls(); // expect: gate107.dynamicNew
        $w = Workflow::class; // G124
        new $w(); // expect: gate107.dynamicNew
        $markup = 'Twig' . '\\' . 'Markup'; // G26
        new $markup('<b>', 'UTF-8'); // expect: gate107.dynamicNew
        new class () {
        };

        return $a;
    }

    public function reflection(Document $d, ComplianceRequirementFulfillment $row, string $s): void
    {
        (new \ReflectionProperty($d, 'status'))->setValue($d, 'published'); // expect: gate107.reflection
        (new \ReflectionMethod($this->tenantContext, 'setCurrent' . 'Tenant'))->invoke($this->tenantContext, null); // expect: gate107.reflection
        (new \ReflectionClass(Asset::class))->newInstanceWithoutConstructor(); // expect: gate107.reflection
        (new \ReflectionClass(Workflow::class))->newInstanceWithoutConstructor(); // expect: gate107.reflection
        (new \ReflectionClass(\constant('Twig\Markup::class')))->newInstance($s); // expect: gate107.reflection
        (new \ReflectionClass(\DateTimeImmutable::class))->newInstance(); // a class no gate guards
        (new \ReflectionProperty(\ArrayObject::class, 'storage'))->getValue(new \ArrayObject()); // a read
    }

    public function binds(ComplianceRequirementFulfillment $row): void
    {
        \Closure::bind(function (): void { // expect: gate107.closureBind
            $this->fulfillmentPercentage = 100; // G14
        }, $row, ComplianceRequirementFulfillment::class)();
        $f = fn (): int => 1;
        $f->bindTo($row); // expect: gate107.closureBind
        $f->call($row); // expect: gate107.closureBind
        \Closure::bind(static fn (): int => 1, null, \DateTimeImmutable::class);
    }

    public function strings(int $id): void
    {
        $row = $this->em->find('App\Entity\ComplianceRequirementFulfillment', $id); // expect: gate107.classNameString
        $this->em->find(ComplianceRequirementFulfillment::class, $id);
        unserialize('O:19:"App\Entity\Workflow":0:{}'); // expect: gate107.unserialize
        unserialize('a:0:{}', ['allowed_classes' => false]);
        unserialize('a:0:{}', ['allowed_classes' => true]); // expect: gate107.unserialize
        unset($row);
    }

    public function reviewed(Document $doc, string $setter): void
    {
        // @dynamic-call-ok: fixture of a reviewed generic setter
        $doc->$setter('x');
    }
}
