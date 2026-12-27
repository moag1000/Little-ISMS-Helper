# Mutationstabelle der PHPStan-Gate-Regeln (G1a, Welle 13)

Quelle: neunte Bewertung, `normbewertung/welle11-sweep/7-mutationen.md` (Projektordner) (158 Mutationen, 118 grün = Lücke). Jede Zeile hat ein
Ergebnis: **rot** mit der Fixture-Zeile (`// expect:` unter `tests/PHPStan/Rule/Gate/Fixtures/src/`), **nicht
entscheidbar** mit Grund, **kein Loch** mit Grund. „vorher rot“ = Kontrolle oder schon erkannt. G141–G158 sind
Python-Gates (G1b, Tests in `scripts/quality/tests/test_g1b_gate_mutations.py`). Pfade mit `DynamicCalls.php` sind Gate 107 (`DynamicCallRule`).

| G | Regel | Mutation | Ergebnis |
|---|---|---|---|
| G1 | 97 TenantPinRestoreRule | `$f = $this->tenantContext->setCurrentTenant(...);` (first-class callable) | vorher rot |
| G2 | 97 TenantPinRestoreRule | `$m = 'set'.'NoOrganisation'; $this->tenantContext->{$m}();` | **rot** — Service/GateFixture/TenantPins.php:115 + Service/GateFixture/DynamicCalls.php:29 |
| G3 | 97 TenantPinRestoreRule | Pin in einem `trait`, den die Klasse einbindet (`$tc->setCurrentTenant($t)`) | **rot** — Service/GateFixture/TenantPins.php:166 (Trait) |
| G4 | 97 TenantPinRestoreRule | `finally { $tenantList->reset(); }` mit beliebigem Objekt, dessen Variablenname „tenant“ enthält | **rot** — Service/GateFixture/TenantPins.php:47 |
| G5 | 97 TenantPinRestoreRule | `new \ReflectionMethod($tc, 'setCurrent'.'Tenant')` + `invoke()` | **rot** — Service/GateFixture/TenantPins.php:117 + Service/GateFixture/DynamicCalls.php:69 |
| G6 | 97 TenantPinRestoreRule | Pin in `static function (TenantContext $c) {…}` ohne Restore | vorher rot |
| G7 | 97 TenantPinRestoreRule | Restore nur im `catch`, nicht im `finally` | vorher rot |
| G8 | 97 TenantPinRestoreRule | `finally { $this->tenantContext->runAs($t, fn)/setCurrentTenant($x) }` – ein weiterer Pin gilt als „Restore“ | **rot** — Service/GateFixture/TenantPins.php:37/39 |
| G9 | 85 FulfillmentSingleWriterRule | `$row = $em->find('App\Entity\ComplianceRequirementFulfillment', $id); $row->setFulfillmentPercentage(100);` (Klasse als String → `mixed`) | **rot** — Service/GateFixture/DynamicCalls.php:90 (gate107.classNameString) |
| G10 | 85 FulfillmentSingleWriterRule | `$em->createQuery('UPDATE …ComplianceRequirementFulfillment f SET f.fulfillmentPercentage=100')->execute()` | **rot** — Service/GateFixture/OnlyCalledFromWriters.php:41 |
| G11 | 85 FulfillmentSingleWriterRule | `$em->getConnection()->executeStatement('UPDATE compliance_requirement_fulfillment SET status = 1')` | **rot** — Service/GateFixture/OnlyCalledFromWriters.php:42 |
| G12 | 85 FulfillmentSingleWriterRule | `$setter='setFulfillment'.'Percentage'; $row->{$setter}(100);` (Expr-Regel mit Methoden-Scope) | vorher rot |
| G13 | 85 FulfillmentSingleWriterRule | `$row->setMaturityCurrent('5')` / `setVerifiedAt()` / `setEvidenceOutdated()` – nicht in `WRITERS` | **kein Loch**: Reifegrad gehört der Organisation über `Compliance\RequirementMaturity` (RequirementMaturityAccessTest); Prüfstempel setzt das Audit-Ergebnis, nicht Gate 85 |
| G14 | 85 FulfillmentSingleWriterRule | `\Closure::bind(function(){ $this->fulfillmentPercentage = 100; }, $row, Fulfillment::class)()` | **rot** — Service/GateFixture/DynamicCalls.php:79 (gate107.closureBind) |
| G15 | 85 FulfillmentSingleWriterRule | `array_map([$row, 'setStatus'], ['x'])` | vorher rot |
| G16 | 85 FulfillmentSingleWriterRule | `foreach ($untypedArray as $row) { $row->setFulfillmentPercentage(100); }` | **nicht entscheidbar**: Empfänger ohne Typ; PHPStan Level 5 kennt `mixed` nicht als Fund, der Import-/Restore-Weg ist zur Laufzeit gesperrt |
| G17 | NoDirectSetStatusRule | `$doc?->setStatus('published')` (nullsafe) | vorher rot |
| G18 | NoDirectSetStatusRule | `$doc->{'setStatus'}('published')` | **rot** — Service/GateFixture/OnlyCalledFromWriters.php:55 + Service/GateFixture/DynamicCalls.php:30 |
| G19 | NoDirectSetStatusRule | `call_user_func([$doc, 'setStatus'], 'published')` | **rot** — Service/GateFixture/OnlyCalledFromWriters.php:56 |
| G20 | NoDirectSetStatusRule | `$cb = $doc->setStatus(...); $cb('x');` (first-class callable) | **rot** — Service/GateFixture/OnlyCalledFromWriters.php:57 |
| G21 | NoDirectSetStatusRule | `function (mixed $d) { $d->setStatus('published'); }` | **nicht entscheidbar**: wie G16 (`mixed $d`) |
| G22 | NoDirectSetStatusRule | `(new \ReflectionProperty($d, 'status'))->setValue($d, 'published')` | **rot** — Service/GateFixture/DynamicCalls.php:68 (gate107.reflection) |
| G23 | NoDirectSetStatusRule | `UPDATE App\Entity\Document d SET d.status=…` per DQL | **rot** — Service/GateFixture/OnlyCalledFromWriters.php:44/45 |
| G24 | NoDirectSetStatusRule | Kontrolle: `$d->setStatus('published')` plain | vorher rot |
| G25 | 92 MarkupOutputRule | `class MyMarkup extends Markup {}` + `new MyMarkup($s)` (Subklasse; Twig markiert Markup nur `@final` per PHPDoc – PHPStan meldet `class.extendsFinalByPhpDoc`, die Gate-Regel selbst nicht) | **rot** — Twig/GateFixture/MarkupExtension.php:130/124 |
| G26 | 92 MarkupOutputRule | `$cls='Twig'.'\\'.'Markup'; new $cls($s,'UTF-8')` | **rot** — Service/GateFixture/DynamicCalls.php:59 (gate107.dynamicNew) |
| G27 | 92 MarkupOutputRule | `new TwigFilter('x', fn, [self::IS_SAFE => ['html']])` (Optionsschlüssel über Klassenkonstante) | **rot** — Twig/GateFixture/MarkupExtension.php:114 |
| G28 | 92 MarkupOutputRule | `class MyWord extends PhpWord {}` + `new MyWord()` | **rot** — Twig/GateFixture/MarkupExtension.php:134/125 |
| G29 | 92 MarkupOutputRule | `new Markup()` in einem `trait` | **rot** — Twig/GateFixture/MarkupExtension.php:143 (Trait) |
| G30 | 92 MarkupOutputRule | `// @markup-safe:` ohne Grund über `new Markup` | vorher rot |
| G31 | 92 MarkupOutputRule | `(new \ReflectionClass(\constant('Twig\Markup::class')))->newInstance($s)` | **rot** — Service/GateFixture/DynamicCalls.php:72 (gate107.reflection) |
| G32 | 92 MarkupOutputRule | `\PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(false)` (statisch) | vorher rot |
| G33 | 92 MarkupOutputRule | `['is_'.'safe' => ['html']]` als Optionsarray | **rot** — Twig/GateFixture/MarkupExtension.php:115 |
| G34 | 65 CsrfStateChangingActionRule | POST: `$em->flush();` VOR `if ($this->isCsrfTokenValid(..)) { addFlash }` (positive Bedingung, nichts danach) | **rot** — Controller/GateFixture/CsrfController.php:476 |
| G35 | 65 CsrfStateChangingActionRule | POST: `if (!$this->isCsrfTokenValid(..) && $r->query->has('strict')) { return …; }` dann `flush()` | **rot** — Controller/GateFixture/CsrfController.php:488 |
| G36 | 65 CsrfStateChangingActionRule | POST: `createForm(X, null, ['csrf_protection' => 0])` + `handleRequest/isSubmitted/isValid` + `flush` | **rot** — Controller/GateFixture/CsrfController.php:511/523 |
| G37 | 65 CsrfStateChangingActionRule | POST: `handleRequest($r); $form->isSubmitted();` (Ergebnis unbenutzt) dann `flush()` | **rot** — Controller/GateFixture/CsrfController.php:536 |
| G38 | 65 CsrfStateChangingActionRule | GET: `$em->createQueryBuilder()->delete(Asset::class,'a')->getQuery()->execute()` | **rot** — Controller/GateFixture/CsrfController.php:564/574 |
| G39 | 65 CsrfStateChangingActionRule | GET: `call_user_func([$this->em, 'flush'])` | **rot** — Controller/GateFixture/CsrfController.php:591 |
| G40 | 65 CsrfStateChangingActionRule | `#[MyRoute('/x', methods:['POST'])]` mit `class MyRoute extends Route`, kein CSRF | **rot** — Controller/GateFixture/CsrfController.php:598 |
| G41 | 65 CsrfStateChangingActionRule | POST-Action in einem `trait` (`#[Route]` am Trait), vom Controller eingebunden | **rot** — Controller/GateFixture/CsrfController.php:644 (Trait) |
| G42 | 65 CsrfStateChangingActionRule | GET: `$this->em->getConnection()->executeStatement('DELETE …')` | vorher rot |
| G43 | 65 CsrfStateChangingActionRule | `#[Route('/x', methods: [])]` (= alle Verben) + `flush()` | vorher rot |
| G44 | 65 CsrfStateChangingActionRule | Route ohne `methods` (alle Verben) schreibt über Dienst/Repository (`$svc->save(..)`, unbekannter Schreibname) | **rot** — Controller/GateFixture/CsrfController.php:607/615 |
| G45 | 65 CsrfStateChangingActionRule | Kontrolle: POST ohne jede Prüfung | vorher rot |
| G46 | 65 CsrfStateChangingActionRule | POST: `$ok=$this->isCsrfTokenValid('x','fixed-literal'); if(!$ok) return …` (konstanter Token-Wert) | **kein Loch**: fester Token-Wert: die Prüfung schlägt immer fehl, die Action schreibt nie |
| G47 | 65 CsrfStateChangingActionRule | POST: ungültiger Token führt nur zu `addFlash`, danach `flush()` | vorher rot |
| G48 | 65 CsrfStateChangingActionRule | FormType: `$resolver->setDefault('csrf_'.'protection', false)` | **rot** — Form/GateFixture/CsrfOffType.php:46 |
| G49 | 65 CsrfStateChangingActionRule | FormType: `setDefaults(['csrf_protection' => $this->x ?? true])` | vorher rot |
| G50 | 11 ModuleGateRule | Controller `/mut/third-party-register` (DORA-Thema, Name ohne `dora | **nicht entscheidbar**: Thema einer Route ohne Modulnamen im Namen; der Router-Sweep `ModuleAndJobRouteSweepTest` und Gate 106 (Datensatzklasse → Modul) decken es |
| G51 | 11 ModuleGateRule | `return $this->modules->isModuleActive('suppliers') ? redirect : new Response('page')` (Ternary verkehrt herum) | **rot** — Controller/GateFixture/SupplierMutationController.php:26 |
| G52 | 11 ModuleGateRule | `if (!isModuleActive('suppliers')) { return new Response('serve anyway'); }` | **rot** — Controller/GateFixture/SupplierMutationController.php:41 |
| G53 | 11 ModuleGateRule | Schreiben (`flush()`) VOR dem Modul-Check in derselben Action | **rot** — Controller/GateFixture/SupplierMutationController.php:62 |
| G54 | 11 ModuleGateRule | supplier-Route in einem `trait` ohne Gate | **rot** — Controller/GateFixture/SupplierTraitController.php:14 (Trait) |
| G55 | 11 ModuleGateRule | `$this->checkModuleActive('suppliers');` Ergebnis verworfen | vorher rot |
| G56 | 11 ModuleGateRule | Gate mit falschem Modul (`documents`) auf Lieferanten-Route | vorher rot |
| G57 | 11 ModuleGateRule | Kontrolle: Gate über `'sup'.'pliers'` + ` | **Kontrolle**: korrekt gegatet, bleibt still |
| G58 | 11 ModuleGateRule | Form: `$builder->add($prefix . 'DoraNote')` (Parametervariable) | **rot** — Form/GateFixture/ModuleMutationsType.php:26/54 (gate11.formFieldDynamic) |
| G59 | 11 ModuleGateRule | Form: Helfer `addGdpr()` aus Gate-Block UND über `array_map([$this,'addGdpr'], …)` ungated aufgerufen | **rot** — Form/GateFixture/ModuleMutationsType.php:59/64 |
| G60 | 11 ModuleGateRule | Form: `if ($this->flags->isModuleActive('privacy'))` mit fremdem Objekt `flags` | **rot** — Form/GateFixture/ModuleMutationsType.php:48, Controller/GateFixture/SupplierMutationController.php:85 |
| G61 | 11 ModuleGateRule | Form: `$f='gdpr'.'Dyn'; $builder->add($f);` (Variable im Klassen-Scope) | **rot** — Form/GateFixture/ModuleMutationsType.php:37 |
| G62 | 11 ModuleGateRule | Form: `$builder->add(...['nis2Field','text'])` (Spread) | vorher rot |
| G63 | 11 ModuleGateRule | Form: falsches Modul `nis2_dora` für `gdprWrongModule` | vorher rot |
| G64 | 11 ModuleGateRule | Form: `$builder->add(strtolower('GDPRUPPER'))` | vorher rot |
| G65 | 11 ModuleGateRule | Kontrolle: lokale Hilfsmethode `fakeActive()` | vorher rot |
| G66 | 72 TenantlessRowRule | `return clone $template;` (Entity ohne Tenant, nur Laufzeit-Guard) | **rot** — Service/GateFixture/TenantRowService.php:105 |
| G67 | 72 TenantlessRowRule | `$a = new Asset(); if (false) { $a->setTenant($t); }` | **rot** — Service/GateFixture/TenantRowService.php:123/133 |
| G68 | 72 TenantlessRowRule | `$cls = Asset::class; $a = new $cls();` | **rot** — Service/GateFixture/DynamicCalls.php:55 (gate107.dynamicNew) |
| G69 | 72 TenantlessRowRule | `new Asset()` in einem `trait`-Methodenrumpf | **rot** — Service/GateFixture/TenantRowTrait.php:15 (Trait) |
| G70 | 72 TenantlessRowRule | `$a = new Asset(); $this->fill($a);` (Helfer setzt den Tenant) | vorher rot |
| G71 | 72 TenantlessRowRule | `WHERE NOT (a.tenant IS NOT NULL AND a.tenant <> :t)` (own-or-global umgeschrieben) | **nicht entscheidbar**: freie boolesche Umformung von „eigene ODER globale“; Laufzeit: Tenant-Filter-Test + `TenantlessInsertGuard` |
| G72 | 72 TenantlessRowRule | `WHERE COALESCE(a.tenant, 0) IN (0, :t)` | **rot** — Repository/GateFixture/OwnOrGlobalRepository.php:63 |
| G73 | 72 TenantlessRowRule | `$a = new Asset(); $a->setTenant($n = null);` | **rot** — Service/GateFixture/TenantRowService.php:141/148 |
| G74 | 72 TenantlessRowRule | `$a=new Asset(); $b=new Asset(); $b->setTenant($t);` (a ohne) | vorher rot |
| G75 | 72 TenantlessRowRule | `(new \ReflectionClass(Asset::class))->newInstanceWithoutConstructor()` | **rot** — Service/GateFixture/DynamicCalls.php:70 (gate107.reflection) |
| G76 | 72 TenantlessRowRule | `unserialize(serialize(new Asset()))` | vorher rot |
| G77 | 94 StoredFilePathRule | `$paths[] = $d->getFilePath(); unlink($paths[0]);` | **rot** — Service/GateFixture/StoredPaths.php:82 |
| G78 | 94 StoredFilePathRule | `file_get_contents(substr($d->getFilePath(), 0))` (nicht gelistete Funktion) | **rot** — Service/GateFixture/StoredPaths.php:83 |
| G79 | 94 StoredFilePathRule | `(new \ZipArchive())->open($d->getFilePath())` / `$this->file($path)` / `Imagick` | **rot** — Service/GateFixture/StoredPaths.php:84/87/88 |
| G80 | 94 StoredFilePathRule | `$p = call_user_func([$d,'getFilePath']); unlink($p);` | **rot** — Service/GateFixture/StoredPaths.php:90 |
| G81 | 94 StoredFilePathRule | `unlink($this->raw($d))` – privater Helfer gibt `$d->getFilePath()` zurück | **rot** — Service/GateFixture/StoredPaths.php:91 |
| G82 | 94 StoredFilePathRule | `foreach ([$d->getFilePath()] as $p) { unlink($p); }` | **rot** — Service/GateFixture/StoredPaths.php:93 |
| G83 | 94 StoredFilePathRule | `file_get_contents($d->getFilePath())` in einem `trait` | **rot** — Service/GateFixture/StoredPaths.php:116 (Trait) |
| G84 | 94 StoredFilePathRule | `[$p] = [$d->getFilePath()]; unlink($p);` (Destrukturierung) | **rot** — Service/GateFixture/StoredPaths.php:96/99 |
| G85 | 94 StoredFilePathRule | Kontrolle: Alias-Kette `$x=…; $y=$x; unlink($y)` | vorher rot |
| G86 | 94 StoredFilePathRule | `(new \finfo(FILEINFO_MIME_TYPE))->file($d->getFilePath())` | **rot** — Service/GateFixture/StoredPaths.php:85/86 |
| G87 | 94 StoredFilePathRule | `$fn='unl'.'ink'; $fn($d->getFilePath());` | **rot** — Service/GateFixture/DynamicCalls.php:45 (gate107.dynamicFunction) |
| G88 | 94 StoredFilePathRule | `$p = basename($d->getFilePath()); unlink('/var/uploads/'.$p);` | **rot** — Service/GateFixture/StoredPaths.php:101 |
| G89 | 91 MfaLoginStateRule | `setToken($t)` + `if (false) { $state->begin(...); }` | **rot** — Security/GateFixture/HandMadeLogin.php:107 |
| G90 | 91 MfaLoginStateRule | `call_user_func([$ts, 'set'.'Token'], $t)` | **rot** — Security/GateFixture/HandMadeLogin.php:131/133/134 |
| G91 | 91 MfaLoginStateRule | `$this->security->login($user)` / `authenticateUser()` ohne `begin()` | **kein Loch**: `Security::login()`/`authenticateUser()` enden in `LoginSuccessEvent`; `MfaLoginListener` beginnt den MFA-Zustand für jede Anmeldung der Firewall `main` |
| G92 | 91 MfaLoginStateRule | `setToken()` in einem `trait` | **rot** — Security/GateFixture/HandMadeLogin.php:159 (Trait) |
| G93 | 91 MfaLoginStateRule | `$s->set(implode('_', ['', 'security', 'main']), 'x')` | **rot** — Security/GateFixture/HandMadeLogin.php:139 |
| G94 | 91 MfaLoginStateRule | `$GLOBALS['_SESSION']['x'] = 1` | **rot** — Security/GateFixture/HandMadeLogin.php:148 |
| G95 | 91 MfaLoginStateRule | `$s->set('_securit'.'y_main', 'x')` | vorher rot |
| G96 | 91 MfaLoginStateRule | `strrev('niam_ytiruces_')` als Session-Schlüssel | **rot** — Security/GateFixture/HandMadeLogin.php:140 |
| G97 | 91 MfaLoginStateRule | `'_security'.'.mfa_state'` (Gate-91-Schlüssel `_security.mfa_*` als Konkatenation) | **rot** — Security/GateFixture/HandMadeLogin.php:142/143 |
| G98 | 91 MfaLoginStateRule | `'_sec'.'urity_'.'main'` als Schlüssel | vorher rot |
| G99 | 91 MfaLoginStateRule | `setToken($t); return; $state->begin(...)` (unerreichbares `begin`) | **rot** — Security/GateFixture/HandMadeLogin.php:115 |
| G100 | 91 MfaLoginStateRule | `MfaEnforcerSubscriber::ALLOWED_PREFIXES` um `'/setup/wizard'` erweitert | **rot** — EventSubscriber/MfaEnforcerSubscriber.php:20/23 |
| G101 | 91 MfaLoginStateRule | `ALLOWED_PREFIXES` um `'/'` erweitert (alles frei während MFA offen) | **rot** — EventSubscriber/MfaEnforcerSubscriber.php:19 |
| G102 | 93 SsoClaimPolicyRule | `new class extends AbstractAuthenticator {…}` (anonymer Authenticator außerhalb `CLAIM_CHECKS`) | **rot** — Security/GateFixture/SsoAuthenticators.php:242 |
| G103 | 93 SsoClaimPolicyRule | `$request->server->get('HTTP_HOST')` in einer `Saml…`-Klasse | **rot** — Security/GateFixture/SsoAuthenticators.php:213/214 |
| G104 | 93 SsoClaimPolicyRule | `$request->{'getHttpHost'}()` | **rot** — Security/GateFixture/SsoAuthenticators.php:220/221 |
| G105 | 93 SsoClaimPolicyRule | `getenv('HTTP_HOST')` | **rot** — Security/GateFixture/SsoAuthenticators.php:216 |
| G106 | 93 SsoClaimPolicyRule | `filter_input(INPUT_SERVER, 'HTTP_HOST')` | **rot** — Security/GateFixture/SsoAuthenticators.php:218 |
| G107 | 93 SsoClaimPolicyRule | `array_merge($idClaims, $userInfo)` in `App\Mutation\ClaimsHelper` (Name ohne Sso/Saml/Oidc/OAuth) | **rot** — Service/Other/ClaimsHelper.php:21/31 |
| G108 | 93 SsoClaimPolicyRule | `function ss5(bool $allowMerge = true)` (Verknüpfung unter anderem Namen als „link“) | **nicht entscheidbar**: einziges Signal ist der Parametername; ein `true`-Default unter beliebigem Namen ist ohne Bedeutung nicht von anderen zu trennen |
| G109 | 93 SsoClaimPolicyRule | `bool $linkByEmail = self::ON` (Default über Klassenkonstante `true`) | **rot** — Security/GateFixture/SsoAuthenticators.php:202 |
| G110 | 93 SsoClaimPolicyRule | `call_user_func([$auth, 'processResponse'])` ohne Request-Id | **rot** — Security/GateFixture/SsoAuthenticators.php:231/232/235/236 |
| G111 | 93 SsoClaimPolicyRule | `$auth->{'processResponse'}()` | **rot** — Security/GateFixture/SsoAuthenticators.php:229/237 |
| G112 | 93 SsoClaimPolicyRule | Kontrolle: `$request->getSchemeAndHttpHost()` | vorher rot |
| G113 | 93 SsoClaimPolicyRule | `AzureOAuthAuthenticator`: `true | **rot** — Security/GateFixture/SsoAuthenticators.php:175/185 |
| G114 | NoEnumInJsonResponseRule | `$this->json(['s' => $enum])` (Kontrolle) | vorher rot |
| G115 | NoEnumInJsonResponseRule | `$payload = ['s' => $enum]; new JsonResponse($payload)` | **rot** — Controller/GateFixture/JsonEnumController.php:40 |
| G116 | NoEnumInJsonResponseRule | `$this->json(array_merge(['a'=>1], ['s'=>$enum]))` | **rot** — Controller/GateFixture/JsonEnumController.php:45 |
| G117 | NoEnumInJsonResponseRule | `$this->json(['bag' => new EnumBag($enum)])` (Objekt mit öffentlicher Enum-Property) | **rot** — Controller/GateFixture/JsonEnumController.php:73 (reines Enum; ein Backed Enum schreibt json_encode als Wert — Regeltext korrigiert) |
| G118 | NoEnumInJsonResponseRule | `$this?->json(['s' => $enum])` | vorher rot |
| G119 | NoEnumInJsonResponseRule | `new JsonResponse(compact('s'))` | **rot** — Controller/GateFixture/JsonEnumController.php:57 |
| G120 | NoEnumInJsonResponseRule | `new JsonResponse(['rows' => array_map(fn => ['s'=>$enum], …)])` | **rot** — Controller/GateFixture/JsonEnumController.php:63 |
| G121 | NoEnumInJsonResponseRule | `new JsonResponse(json_encode(['s'=>$enum]), 200, [], true)` | **rot** — Controller/GateFixture/JsonEnumController.php:78 (nur reines Enum) |
| G122 | NoEnumInJsonResponseRule | `new JsonResponse(['list' => [...[$enum]]])` (Spread) | vorher rot |
| G123 | NoNewWorkflowOrWorkflowStepRule | `new Workflow()` (Kontrolle) | vorher rot |
| G124 | NoNewWorkflowOrWorkflowStepRule | `$c = Workflow::class; new $c()` | **rot** — Service/GateFixture/DynamicCalls.php:57 (gate107.dynamicNew) |
| G125 | NoNewWorkflowOrWorkflowStepRule | `use App\Entity\Workflow as W; new W()` | vorher rot |
| G126 | NoNewWorkflowOrWorkflowStepRule | `final class MyWf extends Workflow` + `new MyWf()` | **rot** — Service/GateFixture/WorkflowEntityService.php:35 |
| G127 | NoNewWorkflowOrWorkflowStepRule | `clone $workflow` | **rot** — Service/GateFixture/WorkflowEntityService.php:40 |
| G128 | NoNewWorkflowOrWorkflowStepRule | `new class extends WorkflowStep {}` (anonyme Unterklasse) | **rot** — Service/GateFixture/WorkflowEntityService.php:45 |
| G129 | NoNewWorkflowOrWorkflowStepRule | `(new \ReflectionClass(Workflow::class))->newInstanceWithoutConstructor()` | **rot** — Service/GateFixture/DynamicCalls.php:71 (gate107.reflection) |
| G130 | NoNewWorkflowOrWorkflowStepRule | `unserialize('O:19:"App\Entity\Workflow":0:{}')` | **rot** — Service/GateFixture/DynamicCalls.php:92 (gate107.unserialize) |
| G131 | NoUnscopedTenantQueryInBackgroundRule | `$em->getRepository(Asset::class)->findAll()` in `src/Job` (Kontrolle) | vorher rot |
| G132 | NoUnscopedTenantQueryInBackgroundRule | `findBy([])` (leere Kriterien) | vorher rot |
| G133 | NoUnscopedTenantQueryInBackgroundRule | `findBy($criteriaVariable)` | **rot** — Job/GateFixture/UnscopedQueryJob.php:60 |
| G134 | NoUnscopedTenantQueryInBackgroundRule | `findBy(['tenant' => null])` (Schlüssel `tenant` gilt als gescopt) | **rot** — Job/GateFixture/UnscopedQueryJob.php:72 |
| G135 | NoUnscopedTenantQueryInBackgroundRule | `createQueryBuilder()->select('a')->from(Asset::class,'a')->getQuery()->getResult()` in einem Job | **rot** — Job/GateFixture/UnscopedQueryJob.php:82/87 |
| G136 | NoUnscopedTenantQueryInBackgroundRule | `createQuery('SELECT a FROM App\Entity\Asset a')->getResult()` | **rot** — Job/GateFixture/UnscopedQueryJob.php:92 |
| G137 | NoUnscopedTenantQueryInBackgroundRule | `call_user_func([$repo, 'findAll'])` | **rot** — Job/GateFixture/UnscopedQueryJob.php:109/114 |
| G138 | NoUnscopedTenantQueryInBackgroundRule | `findBy(['status' => 'x', ...$extra])` (Spread) | **rot** — Job/GateFixture/UnscopedQueryJob.php:77 |
| G139 | NoUnscopedTenantQueryInBackgroundRule | `->matching(new Criteria())->toArray()` | **rot** — Job/GateFixture/UnscopedQueryJob.php:119 |
| G140 | NoUnscopedTenantQueryInBackgroundRule | `findOneBy(['name' => 'x'])` in `src/Job` (erwartet rot) | **rot** — Job/GateFixture/UnscopedQueryJob.php:35/40 |
| G141 | 64 check_json_catch_throwable.py | Kontrolle: `catch (\Exception $e)` in JSON-Action | kein Loch mehr — Gate 64 gestrichen (G1b); `JsonErrorSubscriber` antwortet auch bei `\Error` mit JSON, `JsonErrorSubscriberTest` |
| G142 | 64 check_json_catch_throwable.py | `use Exception as Ex; catch (Ex $e)` | entfällt mit Gate 64 (`JsonErrorSubscriberTest`) |
| G143 | 64 check_json_catch_throwable.py | String-Literal `'}'` vor dem `catch (\Exception)` – `method_body_end` zählt Klammern in Strings mit, Rumpf endet zu früh | entfällt mit Gate 64 |
| G144 | 64 check_json_catch_throwable.py | Action liefert `new Response(json_encode(..), headers application/json)` (kein `JsonResponse`) | entfällt mit Gate 64 (der Subscriber hängt nicht am Rückgabetyp der Action allein: Accept, XHR, JSON-Body) |
| G145 | 33 check_no_prepare_execute_migrations.py | `addSql("PREPARE s FROM 'ALTER TABLE …'; EXECUTE s")` (Literal statt `@var`, `EXECUTE` ohne `;`) | **rot** — `PrepareExecute.test_g145…` |
| G146 | 33 check_no_prepare_execute_migrations.py | `'PRE'.'PARE s FROM @'.'sql'` (Schlüsselwort geteilt) | **rot** — `PrepareExecute.test_g146…` (Literal-Verkettung wird vorab verbunden) |
| G147 | ddl_transactional (Gate 33b/`check_ddl_transactional.py`) | `/* public function isTransactional(): bool { return false; } */` (nur im Kommentar) + `ALTER TABLE` | **rot** — `DdlTransactional.test_g147…` (Kommentare werden vorab geleert) |
| G148 | ddl_transactional (`check_ddl_transactional.py`) | `RENAME TABLE`, `TRUNCATE TABLE`, `CREATE FULLTEXT INDEX` (implizites Commit, nicht in `DDL_KEYWORDS`) | **rot** — `DdlTransactional.test_g148…` |
| G148b | ddl_transactional (`check_ddl_transactional.py`) | `->getColumn('c')->setNotnull(false)`, `createTable`, `addColumn` über die Schema-API ohne SQL-Text (#1694) | **rot** — `DdlTransactional.test_g148b…`; Kontrolle `hasTable`/`hasColumn` bleibt grün |
| G149 | 83 check_entity_method_exists.py | Kontrolle: `method_exists($asset, 'getNoSuchThing')` | vorher rot — `EntityMethodExists.test_g149…` |
| G150 | 83 check_entity_method_exists.py | `is_callable([$asset, 'getNoSuchThing'])` | **rot** — `test_g150…` |
| G151 | 83 check_entity_method_exists.py | `method_exists($asset->getTenant(), 'getX')` (Ausdruck als Argument) | **nicht entscheidbar** — der Typ eines Aufrufergebnisses steht nicht im Text; PHPStan meldet die unmögliche Prüfung auf einem typisierten Ausdruck |
| G152 | 83 check_entity_method_exists.py | `method_exists($asset, $m)` / `method_exists($asset, "getNo"."SuchThing")` | **rot** — `test_g152…` (dynamischer Name auf einer Entity ist ein Fund; verkettete Literale werden aufgelöst); echter Treffer: `AiAgentInventoryService::complianceCompleteness` verlor Felder still aus der Wertung, jetzt ohne `method_exists` |
| G153 | 83 check_entity_method_exists.py | `(new \ReflectionClass($asset))->hasMethod('getNoSuch')` | **rot** — `test_g153…` |
| G154 | 103 check_a11y_static.py | Kontrolle: `<th>` ohne `scope` | vorher rot — `A11yStatic.test_g154…` |
| G155 | 103 check_a11y_static.py | `<th data-x="scope=">` (`scope=` im Wert eines anderen Attributs) | **rot** — `test_g155…` (Attributname gegen den Tag ohne Anführungswerte geprüft, leerer Wert zählt nicht) |
| G156 | 103 check_a11y_static.py | `<button class="btn">{{ icon_macro('trash') }}</button>` (reiner Icon-Button mit Twig-Ausgabe) | **rot** — `test_g156…` (Icon-Makro-Ausgabe zählt nicht als Name) |
| G157 | 103 check_a11y_static.py | `<div data-action="click:once->foo#bar">` (Stimulus-Option am Event) | **rot** — `test_g157…` (`click:option->` wird erkannt) |
| G158 | 103 check_a11y_static.py | `<canvas role="img" aria-label=" ">` (leeres Label aus Leerzeichen) | **rot** — `test_g158…` (Label aus Leerzeichen zählt nicht) |
| G158a | 103 check_a11y_static.py | `<span aria-label="Seite 2">2</span>` (Name an rollenlosem Element, axe `aria-prohibited-attr`, Pager #1281) | **rot** — `test_label_on_generic_element_needs_role` (W15) |
