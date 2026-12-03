<?php

declare(strict_types=1);

namespace App\Service\GateFixture;

use App\Entity\Workflow;
use App\Entity\Workflow as Wf;
use App\Entity\WorkflowStep;

/** Deprecated Workflow entities fixture: every `expect:` line is a mutation the rule must report. */
class MyWorkflow extends Workflow
{
}

final class WorkflowEntityService
{
    public function plain(): object
    {
        return new Workflow(); // expect: app.deprecatedWorkflowEntityInstantiation
    }

    public function step(): object
    {
        return new WorkflowStep(); // expect: app.deprecatedWorkflowEntityInstantiation
    }

    public function aliased(): object
    {
        return new Wf(); // expect: app.deprecatedWorkflowEntityInstantiation
    }

    public function subclass(): object
    {
        return new MyWorkflow(); // expect: app.deprecatedWorkflowEntityInstantiation
    }

    public function cloned(Workflow $workflow): object
    {
        return clone $workflow; // expect: app.deprecatedWorkflowEntityInstantiation
    }

    public function anonymousSubclass(): object
    {
        return new class extends WorkflowStep { // expect: app.deprecatedWorkflowEntityInstantiation
        };
    }

    public function otherObjects(\DateTime $date): object
    {
        $x = new \stdClass();
        $y = clone $date;

        return new class {
        };
    }
}
