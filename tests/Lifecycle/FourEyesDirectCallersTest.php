<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * #1652: a button that applies a four-eyes lifecycle step by itself must file the counter-sign
 * request (LifecycleCountersign) or name the second person — otherwise it fails for every
 * organisation with two eligible people, in English, with the specialist data already written.
 *
 * Every `->transition($x, '<workflow>', '<step>', …)` on a `four_eyes: true` step has to sit in a
 * file that uses LifecycleCountersign, or be listed here with the reason it is safe.
 */
final class FourEyesDirectCallersTest extends TestCase
{
    /** file (relative to src/) => why the direct call is safe. */
    private const array REVIEWED = [
        'Service/DataProtectionImpactAssessmentService.php' => 'approve() is only reached after DPIAController::approve() asked LifecycleCountersign::requestIfNeeded().',
        'Service/DataSubjectRequestService.php' => 'reject() is only reached after DataSubjectRequestController::reject() asked LifecycleCountersign::requestIfNeeded().',
        'Service/RiskAcceptanceWorkflowService.php' => 'risk acceptance runs its own approval chain (WorkflowService); the step is applied by the confirming approver.',
        'Controller/AuditController.php' => 'the audit report approver is the second person by construction (reporter != approver, checked before the call).',
        'Lifecycle/EventListener/WorkflowAutoProgressionBridge.php' => 'automatic steps carry the automatic flag; FourEyesValidator refuses them where a person is required.',
    ];

    #[Test]
    public function everyDirectCallOnAFourEyesStepAsksForTheSecondPerson(): void
    {
        $steps = $this->fourEyesSteps();
        self::assertNotEmpty($steps, 'the workflow files declare four-eyes steps');

        $offenders = [];
        $root = \dirname(__DIR__, 2) . '/src';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), \strlen($root) + 1);
            $code = (string) file_get_contents($file->getPathname());
            if (!preg_match_all("/->transition\\(\\s*[^,]+,\\s*'([a-z_]+)',\\s*'([a-z_]+)'/", $code, $calls, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($calls as [, $workflow, $step]) {
                if (!isset($steps[$workflow . '.' . $step])) {
                    continue;
                }
                $asks = str_contains($code, 'LifecycleCountersign');
                if (!$asks && !isset(self::REVIEWED[$relative])) {
                    $offenders[] = sprintf('%s: %s.%s', $relative, $workflow, $step);
                }
            }
        }

        self::assertSame([], $offenders, "Direct call on a four-eyes step without LifecycleCountersign. Use LifecycleCountersign::requestIfNeeded() like the status menu, or add the file to REVIEWED with the reason.");
    }

    /** @return array<string, true> */
    private function fourEyesSteps(): array
    {
        $steps = [];
        $files = glob(\dirname(__DIR__, 2) . '/config/workflows/*.yaml') ?: [];
        foreach ($files as $file) {
            $workflows = Yaml::parseFile($file)['framework']['workflows'] ?? [];
            foreach ($workflows as $name => $definition) {
                foreach ($definition['transitions'] ?? [] as $step => $transition) {
                    if (($transition['metadata']['four_eyes'] ?? false) === true) {
                        $steps[$name . '.' . $step] = true;
                    }
                }
            }
        }

        return $steps;
    }
}
