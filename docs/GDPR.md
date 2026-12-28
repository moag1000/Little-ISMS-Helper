# DSGVO / GDPR — Compliance-Dokumentation

Gilt für das Modul `privacy` (Aktivierungskey in `config/modules.yaml`).

Stand: Dezember 2026 (v4.2.1)

---

## 1. Überblick

Das Tool bildet die datenschutzrechtlichen Pflichten der DSGVO (Verordnung (EU) 2016/679)
prozessual in einer ISMS-Umgebung ab. Alle Entitäten gehören zu einer Organisation (`tenant_id`).
Sicherheitsrelevante Ereignisse werden über den `AuditLogger` protokolliert
(ISO 27001:2022 Kl. 7.5.3).

Aktivierungsvoraussetzung: Modul `privacy` ist für die Organisation aktiv
(Administration → Module). Alle DSGVO-Felder und -Routen sind
hinter `is_module_active('privacy')` gesperrt.

Die Seitenleiste **Datenschutz & DSGVO** enthält:

| Abschnitt | Eintrag | Route |
|---|---|---|
| Datenschutz | Verarbeitungstätigkeiten | `/processing-activity` |
| Datenschutz | DSFA – Datenschutz-Folgenabschätzung (Art. 35) | `/dpia` |
| Datenschutz | TIA – Drittlandübermittlungen (Art. 46) | `/tia` |
| Datenschutz | Datenschutzverletzungen (Art. 33/34) | `/data-breach` |
| Betroffene & Meldungen | Einwilligungen (Art. 7) | `/consent` |
| Betroffene & Meldungen | Betroffenenrechte (Art. 15-22) | `/data-subject-request` |

Weitere Einträge derselben Gruppe (je nach Rolle und Modul): Datenschutz-Import (`ROLE_MANAGER`),
VVT-Export (`ROLE_DPO` oder `ROLE_MANAGER`), Behörden-Meldungen, NIS2-Registrierung, DORA RoI.

Rollen: Das Datenschutz-Menü zeigen alle angemeldeten Rollen mit aktivem Modul; Bearbeitung und Freigaben
liegen bei `ROLE_MANAGER` und `ROLE_DPO`. `ROLE_ADMIN` erbt `ROLE_DPO` nicht — der oder die Datenschutzbeauftragte
braucht die Rolle ausdrücklich. Datensätze zu einzelnen Personen (Betroffenenanfrage, Datenpanne) liest nur,
wer Manager, DSB oder beteiligt ist.

---

## 2. Einwilligungsverwaltung (Art. 6, Art. 7 DSGVO)

### 2.1 Entität `Consent`

Datei: `src/Entity/Consent.php` — Menü: Datenschutz & DSGVO → **Einwilligungen (Art. 7)**

| Feld | Typ | Norm-Referenz |
|---|---|---|
| `purposes` | array | Art. 5 Abs. 1 lit. b (Zweckbindung), Art. 13 Abs. 1 lit. c |
| `grantedAt` | DateTimeImmutable | Art. 7 Abs. 1 |
| `consentMethod`, `consentChannel`, `consentText` | string | Art. 7 Abs. 1 (Nachweis) |
| `expiresAt` | ?DateTimeImmutable | Ablauf der Einwilligung |
| `withdrawnAt` | ?DateTimeImmutable | Art. 7 Abs. 3 |
| `withdrawalReason` | ?string | Art. 7 Abs. 3 (Nachweis) |
| `withdrawalChannel` | ?string | Art. 7 Abs. 3 (Nachweis) |

Status (Lifecycle `consent`): `pending_verification`, `active`, `revoked`, `expired`, `rejected`.
Die DSB-Verifikation setzt `isVerifiedByDpo`.

### 2.2 Widerruf-Tracking (Art. 7 Abs. 3 DSGVO)

Widerrufe werden vollständig dokumentiert. Validierungsregel: Wenn `withdrawnAt` gesetzt ist, sind
`withdrawalReason` und `withdrawalChannel` Pflichtfelder (`Consent::validateWithdrawalCompleteness()`).

`Consent::recordWithdrawal()` ist der eine Weg, einen Widerruf zu setzen; er füllt Widerrufs- und
Withdrawal-Felder gemeinsam. Der Knopf „Widerrufen“ verlangt einen Grund und setzt Status und Widerrufsfelder in einem Schritt. `isWithdrawn()` prüft `withdrawnAt !== null`; `isValid()` ist nur wahr, wenn
nicht widerrufen, nicht zurückgezogen, Status `active` und nicht abgelaufen.

---

## 3. Betroffenenrechte (Art. 12–22 DSGVO)

### 3.1 Entität `DataSubjectRequest`

Datei: `src/Entity/DataSubjectRequest.php` — Menü: Datenschutz & DSGVO → **Betroffenenrechte (Art. 15-22)**

| Feld | Typ | Norm-Referenz |
|---|---|---|
| `requestType` | string | Art. 15–22 (Auskunft/Löschung/Portabilität usw.) |
| `receivedAt` | DateTimeImmutable | Art. 12 Abs. 3 (Fristbeginn) |
| `deadlineAt` | DateTimeImmutable | Art. 12 Abs. 3 (1-Monats-Frist) |
| `responseAt` | ?DateTimeImmutable | Art. 12 Abs. 3 (Beantwortung) |
| `extendedDeadlineAt` | ?DateTimeImmutable | Art. 12 Abs. 3 (Fristverlängerung bis 3 Monate) |
| `extensionReason` | ?string | Art. 12 Abs. 3 S. 2 (Begründungspflicht) |
| `responseDocument` | ?string | Art. 12 Abs. 1 (Transparenz, Dateipfad) |
| `responseMethod` | ?string | Art. 12 Abs. 1 (Übermittlungsweg) |
| `rejectionReason` | ?string | Art. 12 Abs. 4 (Ablehnungsbegründung) |

Status (Lifecycle `data_subject_request`): `received`, `identity_verification`, `in_progress`, `extended`,
`completed`, `rejected`. Die Identitätsprüfung steht in `identityVerified` / `identityVerificationMethod`.

„Ablehnen“ ist nur aus „Identitätsprüfung“, „In Bearbeitung“ und „Fristverlängert“ möglich, nicht aus „Eingegangen“:
Ist der Schritt nicht erlaubt, nennt die Seite den Status und sagt, dass die Anfrage zuerst in Bearbeitung genommen
werden muss. Das Ablehnen verlangt eine Begründung und eine Gegenzeichnung (Vier-Augen-Eingang), sobald eine zweite
berechtigte Person vorhanden ist (`config/workflows/data_subject_request.yaml`, Schritt `reject`). „Abschließen“
setzt die geprüfte Identität voraus (Art. 12 Abs. 6).

### 3.2 Frist-Tracking (Art. 12 Abs. 3 DSGVO)

Das effektive Antwortdatum ergibt sich aus:

```
DataSubjectRequest::getEffectiveDeadline() = extendedDeadlineAt ?? deadlineAt
```

Validierungsregeln (`DataSubjectRequest::validateResponseTracking()`):

- `extendedDeadlineAt` gesetzt → `extensionReason` Pflichtfeld
- `responseAt` gesetzt → `responseMethod` Pflichtfeld
- Status `rejected` → `responseAt` Pflichtfeld (Ablehnung ist selbst eine Antwort; der Schritt „Ablehnen" schreibt sie)

### 3.3 Hilfsmethoden

| Methode | Beschreibung |
|---|---|
| `isResponded()` | `responseAt !== null` |
| `isExtended()` | `extendedDeadlineAt !== null` |
| `isOverdue()` | effektive Frist überschritten und nicht `completed`/`rejected` |
| `getEffectiveDeadline()` | `extendedDeadlineAt ?? deadlineAt` |
| `getDaysUntilDeadline()` | Resttage bis zur effektiven Frist (negativ = überfällig) |

Die Auskunft (Art. 15/20) als maschinenlesbarer Export einer Betroffenenanfrage:
`/data-subject-request/{id}/export-personal-data` (Manager oder Verantwortliche/r des Datensatzes, erst nach Identitätsprüfung).

---

## 4. Verarbeitungsverzeichnis (Art. 30 DSGVO)

### 4.1 Entität `ProcessingActivity`

Datei: `src/Entity/ProcessingActivity.php` — Menü: Datenschutz & DSGVO → **Verarbeitungstätigkeiten**

Eine Many-to-Many-Beziehung verbindet `ProcessingActivity` mit `Asset`. Die Verknüpfung erlaubt die normative
Zuordnung von Verarbeitungstätigkeiten zu den verarbeitenden IT-Assets gemäß Art. 30 Abs. 1 lit. a und d DSGVO.

```
ProcessingActivity ---[ManyToMany]--> Asset
(owning side)                        (inverse: Asset::$processingActivities)
```

Tabelle: `processing_activity_asset` (Join-Table).

Status (Lifecycle `processing_activity_lifecycle`): `draft` → `in_review` → `approved` → `published` → `archived`.
Exporte (VVT als XLSX, CSV, PDF): `/verfahrensverzeichnis/export/{xlsx|csv|pdf}`, nur `ROLE_DPO` oder `ROLE_MANAGER`.

---

## 5. Datenpannen-Management (Art. 33/34 DSGVO)

### 5.1 Entität `DataBreach`

Datei: `src/Entity/DataBreach.php` — Menü: Datenschutz & DSGVO → **Datenschutzverletzungen (Art. 33/34)**

| Feld | Typ | Norm-Referenz |
|---|---|---|
| `severity` | string | Art. 33 Abs. 1 (Risikobewertung) |
| `dataCategories` | array | Art. 33 Abs. 3 lit. a |
| `affectedDataSubjects` | ?int | Art. 33 Abs. 3 lit. a |
| `detectedAt` | DateTimeInterface | Art. 33 Abs. 1 (Kenntnis, Fristbeginn 72 h) |
| `requiresAuthorityNotification` | bool | Art. 33 Abs. 1 |
| `requiresSubjectNotification` | bool | Art. 33 Abs. 1 / Art. 34 Abs. 1 |
| `supervisoryAuthorityNotifiedAt` | ?DateTimeInterface | Art. 33 Abs. 1 (72-h-Frist) |
| `notificationDelayReason` | ?string | Art. 33 Abs. 1 S. 2 (Begründung bei Verzögerung) |
| `dataSubjectsNotifiedAt` | ?DateTimeInterface | Art. 34 |

Status (Lifecycle `data_breach`): `draft` → `under_assessment` → `authority_notified` → `subjects_notified` → `closed`.
„Aufsichtsbehörde benachrichtigen“ (`ROLE_DPO` oder `ROLE_CISO`, mit Begründung) braucht keine Gegenzeichnung: Der Schritt hält
eine schon erfolgte Meldung fest, und die 72-Stunden-Frist darf nicht auf eine zweite Person warten. Eine neue Datenpanne
legt ein Assistent in mehreren Schritten an; sie ist mit der Datenschutzbeauftragten (sofern es genau eine gibt) und der
erfassenden Person vorbelegt.
Die Entität ist mit `Incident` verknüpft für Datenwiederverwertung (Incident-Data-Reuse-Muster).
PDF-Bericht je Datenpanne: `/data-breach/{id}/export/pdf`.

### 5.2 Workflow — GDPR Data Breach (Art. 33/34 DSGVO)

Die Freigabekette steht in `config/workflows/regulatory/gdpr_data_breach.yaml` (Quelle der Wahrheit). Die
Datenbankzeilen gleicht Admin → Quick-Fix („Workflow-Definitionen abgleichen") bzw. der nächtliche Lauf ab;
manuell:

```bash
php bin/console app:generate-regulatory-workflows --workflow=gdpr_data_breach
```

**6 Schritte, jeweils von der genannten Rolle abgenommen:**

| Schritt | Rolle |
|---|---|
| 1. Initial Assessment (DPO) | `ROLE_DPO` |
| 2. Technical Assessment (CISO) | `ROLE_CISO` |
| 3. Management Information | `ROLE_MANAGER` |
| 4. Supervisory Authority Notification (DPO) | `ROLE_DPO` |
| 5. Data Subject Notification (DPO) — Art. 34 Abs. 1, nur bei hohem Risiko | `ROLE_DPO` |
| 6. Final Documentation (DPO) | `ROLE_DPO` |

Ein Schritt rückt nur durch Abnahme einer Person vor; automatisch laufen allein zeitbasierte Übergänge
(`app:process-timed-workflows`) und reine Benachrichtigungsschritte.

**72-h-Frist-Monitoring:** Beim Anlegen einer Datenpanne startet
`SlaDeadlineMonitorSpawner` (Doctrine-Listener) einen `SlaDeadlineMonitor` mit der
GDPR-72h-Frist; ebenso NIS2 24h/72h für meldepflichtige Incidents
(`notificationRequired` oder NIS2-Kategorie) und 30 Tage nach ISO 27001 Kap. 10.1
für Haupt-/Nebenabweichungen aus Audits. Scheitert das Anlegen beim Speichern,
holt der nächste Lauf des Cron-Jobs `app:process-timed-workflows` es nach
(`SlaDeadlineMonitorRetry`, idempotent; eine eindeutige Kennung je Datensatz und
Fristtyp verhindert doppelte Uhren). Auch eine in den letzten 48 Stunden verpasste
Frist bekommt so noch ihre Uhr und damit genau eine „verpasst"-Meldung; ältere
Datensätze werden nicht nachgetragen. Danach tickt der Cron-Job den
`SlaDeadlineWatcher` — immer, auch wenn kein Workflow aktiv ist oder das
Nachholen scheitert: Erinnerungen an den Checkpoints, verpasste Fristen werden
als `missed` markiert und kritisch gemeldet. Eine erfasste Meldung (`supervisoryAuthorityNotifiedAt`)
schließt die Uhr.

### 5.3 BSI-MUS Export (Art. 33 DSGVO / Art. 23 NIS2-Cross-Reporting)

Der BSI-MUS-Export nach Art. 23 NIS2 (`ROLE_MANAGER`, Modul `nis2_dora`) hängt am Vorfall (`Incident`). Eine Datenpanne mit
NIS2-Relevanz nutzt ihn über den verknüpften Vorfall:

```
src/Controller/Nis2MusExportController.php
src/Service/Nis2MusExportService.php
```

Cross-Reporting-Pfad: `DataBreach` → verknüpfter `Incident` → NIS2-MUS-Meldung. Ohne verknüpften Vorfall gibt es keinen Export.

---

## 6. Datenschutz-Folgenabschätzung (Art. 35/36 DSGVO)

### 6.1 Entität `DataProtectionImpactAssessment`

Datei: `src/Entity/DataProtectionImpactAssessment.php` — Menü: Datenschutz & DSGVO →
**DSFA – Datenschutz-Folgenabschätzung (Art. 35)**

Status (Lifecycle `dpia`): `draft`, `in_review`, `approved`, `rejected`, `requires_revision`.
„Genehmigen“ ist `ROLE_CISO` vorbehalten und verlangt eine Gegenzeichnung, sobald eine zweite berechtigte Person vorhanden
ist; die Anfrage landet im Vier-Augen-Eingang. Vorher muss die Anhörung der DSB festgehalten sein (Art. 35 Abs. 2), und bei
hohem oder kritischem Restrisiko die Konsultation der Aufsichtsbehörde (Art. 36).
PDF je DSFA: `/dpia/{id}/export/pdf`.

### 6.2 SDM 3.1 Schutzziele-Mapping

Das Tool unterstützt das Standard-Datenschutzmodell (SDM 3.1) der Datenschutzkonferenz (DSK).
Die 7 Gewährleistungsziele sind als Konstantenliste in der Entität definiert:

```php
DataProtectionImpactAssessment::SDM_PROTECTION_GOALS = [
    'verfuegbarkeit',
    'integritaet',
    'vertraulichkeit',
    'transparenz',
    'intervenierbarkeit',
    'nichtverkettung',
    'datenminimierung',
]
```

| Feld | Typ | Beschreibung |
|---|---|---|
| `sdmAssessment` | ?array | Pro-Ziel-Bewertung (Shape: Ziel => Risikostufe `low`/`medium`/`high`, Maßnahmen) |
| `sdmAssessmentSummary` | ?string | Freitext-Gesamtbewertung SDM-3.1 |

**Coverage-Berechnung:**

```
DataProtectionImpactAssessment::getSdmCoveragePercent()
= (Anzahl bewerteter Ziele / 7) * 100
```

Höchste SDM-Risikostufe: `getSdmHighestRiskLevel()` — gibt `low`/`medium`/`high` oder `null` zurück.

### 6.3 DSFA-Review-Zyklus

| Feld | Typ | Norm-Referenz |
|---|---|---|
| `nextReviewDate` | ?DateTimeImmutable | Art. 35 Abs. 11 (periodische Überprüfung) |
| `reviewFrequencyMonths` | ?int | Turnus (Vorgabe 12 Monate) |

Die Überprüfung steht als Frist in „Meine Aufgaben" (My Day) und in den Erinnerungs-Mails
(`DpiaAdapter`, Frist-Quelle `nextReviewDate`).

### 6.4 DSFA-Vorschlag bei hohem Risiko (Art. 35 Abs. 1 DSGVO)

Beim Anlegen oder Ändern einer Verarbeitungstätigkeit legt `AutoReactionDpiaSuggestListener` einen
DSFA-Entwurf an, wenn keine DSFA verknüpft ist und ein Hochrisiko-Indikator vorliegt:

- besondere Datenkategorien (Art. 9),
- automatisierte Entscheidungsfindung,
- Verarbeitung in großem Umfang (mehr als 1000 geschätzte Betroffene),
- vertrauliche Assets,
- schutzbedürftige Betroffenenkategorien.

Der Entwurf enthält nur die Angaben der Verarbeitungstätigkeit; die Bewertung bleibt leer, bis die DSB
sie bearbeitet. Schalter: Auto-Reaktion `dpia_suggest_on_pa_high_risk` (Vorgabe: an).

### 6.5 Workflow — DSFA (Art. 35/36 DSGVO)

Quelle: `config/workflows/regulatory/dpia.yaml`. Abgleich der Datenbankzeilen wie in 5.2:

```bash
php bin/console app:generate-regulatory-workflows --workflow=dpia
```

**6 Schritte:**

| Schritt | Rolle | Beschreibung |
|---|---|---|
| 1. DPIA Creation (Data Owner) | Verantwortliche/r des Datensatzes (`owner`) | Erstellung der DSFA |
| 2. DPO Review | `ROLE_DPO` | Prüfung durch die DSB |
| 3. Technical Security Review (CISO) | `ROLE_CISO` | Technische Sicherheitsprüfung |
| 4. Risk Assessment | `ROLE_RISK_MANAGER` | Risikobewertung (inkl. SDM 3.1) |
| 5. Management Approval | `ROLE_TOP_MGMT` | Freigabe durch die Leitung |
| 6. DPO Final Check & Supervisory Authority Consultation | `ROLE_DPO` | Art. 36 (bei verbleibendem Risiko) |

---

## 7. Modul-Aktivierung und Routen

Alle DSGVO-Funktionen sind hinter dem Modul `privacy` gesperrt:

```twig
{% if is_module_active('privacy') %}
    {# GDPR-Felder sichtbar #}
{% endif %}
```

Controller-Pattern (bevorzugt als Attribut, zentral durchgesetzt):

```php
#[RequiresModule('privacy')]
final class MyGdprController extends AbstractController { /* ... */ }
```

Compliance-Wizard-Route: `/{locale}/compliance-wizard/gdpr`

---

## 8. Audit-Trail

Alle datenschutzrelevanten Ereignisse (Einwilligungen, Widerrufe, DSR-Bearbeitung,
Datenpannen, DSFA-Erstellung) werden über `AuditLogger` protokolliert. Massenoperationen
verwenden `AuditLogger::logBulk()` (Batch-ID als UUIDv4 gemäß ISO 27001:2022 Kl. 7.5.3).

---

## 9. Referenzen

| Norm | Artikel | Implementierung |
|---|---|---|
| DSGVO | Art. 7 Abs. 3 | `Consent::$withdrawnAt`, `$withdrawalReason`, `$withdrawalChannel` |
| DSGVO | Art. 12 Abs. 3 | `DataSubjectRequest::$responseAt`, `$extendedDeadlineAt`, `$extensionReason` |
| DSGVO | Art. 12 Abs. 4 | `DataSubjectRequest::$rejectionReason` |
| DSGVO | Art. 30 | `ProcessingActivity` + M2M `Asset` |
| DSGVO | Art. 33/34 | `DataBreach` + Workflow `gdpr_data_breach` |
| DSGVO | Art. 35 Abs. 1 | DSFA-Vorschlag aus `ProcessingActivity` (`AutoReactionDpiaSuggestListener`) |
| DSGVO | Art. 35 Abs. 7 | `DataProtectionImpactAssessment` + SDM 3.1 |
| DSGVO | Art. 35 Abs. 11 | `DataProtectionImpactAssessment::$nextReviewDate` |
| DSGVO | Art. 36 | DSFA-Workflow Schritt 6 |
| SDM 3.1 (DSK) | Gewährleistungsziele | `DataProtectionImpactAssessment::SDM_PROTECTION_GOALS` |
