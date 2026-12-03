<?php

declare(strict_types=1);

namespace App\Service\GateFixture;

use App\Entity\Tenant;
use App\Service\TenantContext;
use Psr\Log\LoggerInterface;

/** Gate 97 fixture (T4: B11–B14 of the counter-check). Every `expect:` line is a mutation the rule must report. */
final class TenantPins
{
    public function __construct(private readonly TenantContext $tenantContext, private readonly LoggerInterface $logger)
    {
    }

    public function bare(Tenant $t): void
    {
        $this->tenantContext->setCurrentTenant($t); // expect: gate97.pinNotRestored
    }

    public function restored(Tenant $t): void
    {
        $restore = $this->tenantContext->capture();
        try {
            $this->tenantContext->setCurrentTenant($t);
        } finally {
            $restore();
        }
    }

    /** G8 (Welle 11): a second pin in the finally is no restore. */
    public function pinnedAgainInFinally(Tenant $t, ?Tenant $previous): void
    {
        try {
            $this->tenantContext->setCurrentTenant($t); // expect: gate97.pinNotRestored
        } finally {
            $this->tenantContext->setCurrentTenant($previous); // expect: gate97.pinNotRestored
        }
    }

    /** G4: a finally that resets some other object whose name holds "tenant". */
    public function finallyResetsLookAlike(Tenant $t, \ArrayIterator $tenantList): void
    {
        try {
            $this->tenantContext->setNoOrganisation(); // expect: gate97.pinNotRestored
        } finally {
            $tenantList->rewind();
            $this->tenantLookAlike()->reset();
        }
    }

    /** HoldingScope::asTenant(): the previous organisation, read before the try, goes back in the finally. */
    public function previousPutBack(Tenant $t): void
    {
        $previous = $this->tenantContext->getCurrentTenant();
        try {
            $this->tenantContext->setCurrentTenant($t);
        } finally {
            $this->tenantContext->setCurrentTenant($previous);
        }
    }

    public function resetInFinally(Tenant $t): void
    {
        try {
            $this->tenantContext->setNoOrganisation();
        } finally {
            $this->tenantContext->reset();
        }
    }

    /** A method of the same name on another class is no pin. */
    public function otherClass(\App\Service\GateFixture\TenantPinLookAlike $other, Tenant $t): void
    {
        $other->setCurrentTenant($t);
    }

    private function tenantLookAlike(): TenantPinLookAlike
    {
        return new TenantPinLookAlike();
    }

    public function runAs(Tenant $t): void
    {
        $this->tenantContext->runAs($t, static fn (): int => 1);
    }

    /** B11: the finally only reads the context. */
    public function finallyOnlyReads(Tenant $t): void
    {
        try {
            $this->tenantContext->setCurrentTenant($t); // expect: gate97.pinNotRestored
        } finally {
            $this->logger->info('x', ['t' => $this->tenantContext->getCurrentTenantId()]);
        }
    }

    /** B12: a line break after the arrow. */
    public function lineBreak(Tenant $t): void
    {
        $this->tenantContext-> // expect: gate97.pinNotRestored
            setCurrentTenant($t);
    }

    /** B13: the name as a string. */
    public function byName(Tenant $t): void
    {
        call_user_func([$this->tenantContext, 'setCurrentTenant'], $t); // expect: gate97.pinNotRestored
        $this->tenantContext->{'setCurrent' . 'Tenant'}($t); // expect: gate97.pinNotRestored
        $m = 'setNoOrganisation';
        $this->tenantContext->$m(); // expect: gate97.pinNotRestored
        $n = 'set' . 'NoOrganisation'; // G2: the name folded from a local variable
        $this->tenantContext->{$n}(); // expect: gate97.pinNotRestored
        $f = $this->tenantContext->setCurrentTenant(...); // expect: gate97.pinNotRestored
        (new \ReflectionMethod($this->tenantContext, 'setCurrent' . 'Tenant'))->invoke($this->tenantContext, $t); // expect: gate97.pinNotRestored
        [$this->tenantContext, 'setNoOrganisation'](); // expect: gate97.pinNotRestored
    }

    /** B14: the pin runs in a closure that may run after the finally. */
    public function inClosure(Tenant $t, ?Tenant $previous): \Closure
    {
        try {
            $later = fn () => $this->tenantContext->setCurrentTenant($t); // expect: gate97.pinNotRestored
        } finally {
            $this->tenantContext->setCurrentTenant($previous); // expect: gate97.pinNotRestored
        }

        return $later;
    }

    public function restoreCallable(Tenant $t): void
    {
        $restore = $this->tenantContext->capture();
        try {
            $this->tenantContext->setNoOrganisation();
        } finally {
            $restore();
        }
    }

    public function reviewed(Tenant $t): void
    {
        // @tenant-pin-ok: fixture of a reviewed pin
        $this->tenantContext->setCurrentTenant($t);
    }
}

final class TenantPinLookAlike
{
    public function setCurrentTenant(Tenant $t): void
    {
    }

    public function reset(): void
    {
    }
}

/** G3: the pin in a trait, read in the context of the class that uses it. */
trait PinsInTrait
{
    public function pinFromTrait(TenantContext $tc, Tenant $t): void
    {
        $tc->setCurrentTenant($t); // expect: gate97.pinNotRestored
    }
}

final class UsesPinTrait
{
    use PinsInTrait;
}
