---
paths:
  - "src/Form/**"
  - "src/Controller/**"
  - "config/modules.yaml"
  - "config/active_modules.yaml"
  - "templates/**"
---

## Module-Awareness

**Every feature that relates to an optional compliance framework MUST be module-gated.**
Do not add DORA fields to forms without `nis2_dora` gate, do not add GDPR fields without
`privacy` gate, etc.

Full reference: [`docs/MODULE_GATING_GUIDE.md`](../../docs/MODULE_GATING_GUIDE.md)

**Key artifacts:**
- `config/modules.yaml` — module keys + metadata (required modules: core, authentication, documents, audit_logging, workflows, objectives, notifications)
- `config/active_modules.yaml` — per-tenant activation overrides
- `src/Form/Trait/ModuleAwareFormTrait.php` — FormType helper (`isModuleActive()`)
- `src/Controller/Trait/ModuleGatedControllerTrait.php` — Controller helper (`checkModuleActive()`)
- `is_module_active('key')` — Twig global function

**Quick pattern (FormType):**
```php
use App\Form\Trait\ModuleAwareFormTrait;

class MyType extends AbstractType {
    use ModuleAwareFormTrait;
    public function __construct(
        private readonly ModuleConfigurationService $moduleConfiguration,
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void {
        // Always-visible fields...
        if ($this->isModuleActive('privacy')) {
            $builder->add('gdprField', ...); // GDPR Art. X — add norm ref here
        }
    }
}
```

**Quick pattern (Controller):** — preferred: attribute on class or action,
enforced centrally by `RequiresModuleListener` (HTML → dashboard redirect + flash,
JSON → 403). PHPStan rule `ModuleGateRule` (Gate 11) flags framework routes and form fields without a gate
(`// @no-module-gate-required: <reason>` for the rare exception).
```php
use App\Attribute\RequiresModule;
#[RequiresModule('privacy')]
final class MyGdprController extends AbstractController { /* ... */ }
// legacy, still valid inside an action:
if ($redirect = $this->checkModuleActive('privacy')) return $redirect;
```

**Quick pattern (Twig):**
```twig
{% if is_module_active('nis2_dora') %} ... {% endif %}
```

**One module switch for every path (S35, Gate 106).** The ISO core modules (assets, risks, controls, incidents,
audits, reviews) are `required: true`; `compliance` and all others are optional and gated. A controller that mentions
a record class owned by one optional module (`entities` in `modules.yaml`) is gated by that module — PHPStan rule
`ModuleEntityUseRule` (`#[RequiresModule]`, deciding check, or `// @no-module-gate-required: <reason>`). A lifecycle
type's module lives only in `EntityTypeRegistry` (`moduleOf()`): lifecycle endpoints, `ModuleGateGuard`, running
approvals (`WorkflowService::isInstanceModuleActive()`) and the activity feed read it — never a second table.

User-facing guide: [`docs/user-guide/MODULE_AKTIVIERUNG.md`](../../docs/user-guide/MODULE_AKTIVIERUNG.md)  
Compliance audit trail: [`docs/archive/FORM_AUDIT_2026-05.md`](../../docs/archive/FORM_AUDIT_2026-05.md)

---
