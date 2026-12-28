# Corporate Structure Management - Vollständige Dokumentation

## 📋 Inhaltsverzeichnis
1. [Überblick](#überblick)
2. [Features](#features)
3. [Installation & Setup](#installation--setup)
4. [Governance-Modelle](#governance-modelle)
5. [API-Endpoints](#api-endpoints)
6. [Frontend-Funktionen](#frontend-funktionen)
7. [Datenbank-Schema](#datenbank-schema)
8. [Troubleshooting](#troubleshooting)
9. [Testing](#testing)

---

## Überblick

Das Corporate Structure Management ermöglicht die Verwaltung von **hierarchischen Konzernstrukturen** mit Muttergesellschaften und Tochtergesellschaften. Es unterstützt **granulare Governance-Modelle** auf verschiedenen Ebenen (Global, Control, Risiko, Asset, etc.).

### Kernfunktionalitäten

1. **Hierarchische Strukturen**: Unbegrenzte Verschachtelung von Parent-Child-Beziehungen
2. **Granulare Governance**: Pro Scope (z.B. pro Maßnahme) individuelle Governance-Regeln
3. **ISMS-Kontext-Vererbung**: Propagierung von ISMS-Kontexten an hierarchisch geführte Töchter
4. **Einzel-Organisations-Hinweis**: Die Konzernstruktur-Seite weist darauf hin, wenn nur 1 Organisation aktiv ist
5. **Konzern-Reports** (Seitenleiste **Portfolio**, `/group-report/tree`): lesende Sichten über die ganze Gruppe

Menüpfad: **Administration → Konzernstruktur** (Admin-Hub, Gruppe „Organisation", `/admin/tenants/corporate-structure`);
die Organisationsliste liegt unter **Administration → Organisationen** (`/admin/tenants`).

Zugriff: `ROLE_ADMIN` für die eigene Organisation und ihre Töchter; Organisationen anlegen und
Muttergesellschaft setzen/lösen nur `ROLE_SUPER_ADMIN` (Rechte-Tabelle in
[`admin/TENANT_SYSTEM.md`](admin/TENANT_SYSTEM.md#admin-portal-access)). Das Governance-Modell einer Tochter
legt die Muttergesellschaft fest (deren `ROLE_ADMIN`), die Tochter liest es nur. Holding-Rollen
(`ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`, beide erben `ROLE_AUDITOR`) lesen Datensätze der Töchter, schreiben nie;
der Seitenleisten-Eintrag **Portfolio** erscheint nur für diese Rollen innerhalb einer Konzernstruktur.
`ROLE_GROUP_BCM_OFFICER` (erbt `ROLE_MANAGER`) pflegt konzernweite Policy-Vorgaben (**Konzern-Defaults** im
Policy-Wizard).

**Schreibweg:** Struktur (Muttergesellschaft, Governance-Regeln) schreibt nur `Group\CorporateStructureChange`,
von der Konzernstruktur-Seite wie von der JSON-API; jede Änderung steht mit Wert vorher/nachher im Audit-Log.
Konzernweite Lesezugriffe laufen über `Group\HoldingScope`; Vorfälle anderer Organisationen sieht die Holding nur,
wenn sie „Für Konzern-Krisenstab sichtbar" sind (Standard: ein).

---

## Features

### ✅ Feature 1: Einzel-Organisations-Hinweis

- `MultiTenantCheckService::isMultiTenant()` prüft, ob mehrere aktive Organisationen existieren
- Die Konzernstruktur-Seite zeigt bei nur 1 Organisation den Hinweis „Einzel-Organisations-Modus"; der Admin-Hub-Eintrag
  bleibt sichtbar (`AdminHubCatalog`, Attribut `ADMIN_OWN_TENANT`)

**Betroffene Dateien:**
- `src/Service/MultiTenantCheckService.php`
- `src/Twig/MultiTenantExtension.php` (Twig-Global `is_multi_tenant_environment`)
- `templates/admin/tenants/corporate_structure.html.twig`

### ✅ Feature 2: Granulare Governance

- **Scopes**: `default`, `control`, `isms_context`, `risk`, `asset`, `process`, `document`, `supplier`, `compliance`
  (die Oberfläche bietet Maßnahme, ISMS-Kontext, Risiko, Asset und Prozess an; Dokument, Lieferant und Compliance
  nur über die API; ausgewertet werden `control`, `isms_context`, `risk`, `asset`, `document`, `supplier`, `compliance`)
- **Pro Scope**: Individuelles Governance-Modell definierbar
- **Fallback-Chain**: ScopeID → Scope → Default

**API-Endpoints:**
```
GET    /api/corporate-structure/{tenantId}/governance
POST   /api/corporate-structure/{tenantId}/governance/{scope}
DELETE /api/corporate-structure/{tenantId}/governance/{scope}/{scopeId}
```

**Betroffene Dateien:**
- `src/Entity/CorporateGovernance.php`
- `src/Repository/CorporateGovernanceRepository.php`
- `src/Controller/CorporateStructureController.php`
- `templates/admin/tenants/show.html.twig`

### ✅ Feature 3: ISMS-Kontext-Vererbung

- Anzeige des effektiven ISMS-Kontexts (eigen vs. geerbt) im Abschnitt „Vererbung" der Organisations-Detailseite
- Button „An Tochtergesellschaften vererben" (nur bei Holding-Organisationen; kopiert den Kontext in alle
  Töchter mit Governance-Modell Hierarchisch, rekursiv; Geteilt/Unabhängig bleiben unverändert)
- Eine Organisation wird Holding (`isCorporateParent`), sobald ihr eine Tochter zugeordnet wird
- Bei hierarchischem Governance-Modell liest die Tochter den Kontext der Muttergesellschaft

**API-Endpoints:**
```
GET  /api/corporate-structure/effective-context/{id}
POST /api/corporate-structure/propagate-context/{id}
```

---

## Installation & Setup

Keine eigenen Schritte: Tabelle `corporate_governance` kommt mit `doctrine:migrations:migrate`
(bzw. `/quick-fix`), die Services sind autowired.

**Routen** (alle mit Locale-Präfix, `/de/…`):
- `tenant_management_corporate_structure` (GET `/admin/tenants/corporate-structure`)
- `tenant_management_set_parent` (POST `/admin/tenants/{id}/set-parent`, `ROLE_SUPER_ADMIN`)
- `tenant_management_update_governance` (POST `/admin/tenants/{id}/update-governance`, Admin der Muttergesellschaft)
- `app_group_report_*` (Konzern-Reports, `ROLE_GROUP_CISO` / `ROLE_KONZERN_AUDITOR`)
- `api_corporate_structure_*` (11 JSON-Routen in `CorporateStructureController`, `ROLE_ADMIN`)

---

## Governance-Modelle

### 1. Hierarchical (Hierarchisch)

**Beschreibung:** Muttergesellschaft hat 100% Kontrolle

**Verhalten:**
- ISMS-Kontext wird vom Parent geerbt
- Tochtergesellschaft folgt allen Parent-Richtlinien
- Keine lokale Autonomie; je Bereich (Maßnahmen, Risiken, Assets, Dokumente, Lieferanten) sind die Datensätze der Muttergesellschaft sichtbar

**Use Case:** Zentral verwaltete Konzerne

### 2. Shared (Geteilt)

**Beschreibung:** Geteilte Verantwortung

**Verhalten:**
- Jede Tochter kann eigenen ISMS-Kontext haben
- Parent gibt Rahmen vor
- Tochter implementiert im eigenen Kontext

**Use Case:** Föderierte Strukturen

### 3. Independent (Unabhängig)

**Beschreibung:** Vollständige Autonomie

**Verhalten:**
- Keine Vererbung von Kontext und Datensätzen der Muttergesellschaft
- Eigenes ISMS-Management
- Nur organisatorische Zugehörigkeit

**Use Case:** Rechtlich getrennte Einheiten

---

## API-Endpoints

JSON-Endpunkte des Admin-UI (`CorporateStructureController`), keine API-Platform-Ressourcen.
Pfade tragen das Locale-Präfix (`/de/api/corporate-structure/…`). Schreibende Aufrufe (POST,
PATCH, DELETE) brauchen eine Browser-Sitzung und den CSRF-Token `corporate_structure` im Header
`X-CSRF-Token`.

Weitere Routen: `GET …/groups`, `POST …/set-parent`, `PATCH …/governance-model/{id}`,
`GET …/governance-models`, `GET …/check-access/{targetId}`.

### Corporate Structure Tree
```http
GET /api/corporate-structure/tree/{id}
```

**Response:**
```json
{
  "id": 1,
  "name": "Acme Corp",
  "governanceModel": "hierarchical",
  "children": [...]
}
```

### Granular Governance - GET
```http
GET /api/corporate-structure/{tenantId}/governance
```

**Response:**
```json
{
  "tenant": { "id": 2, "name": "Subsidiary A" },
  "rules": [
    {
      "id": 1,
      "scope": "control",
      "scopeId": "A.5.1",
      "governanceModel": "hierarchical",
      "governanceLabel": "Hierarchisch (100% Muttergesellschaft)",
      "notes": "Kritisches Control",
      "parent": { "id": 1, "name": "Parent Corp" },
      "createdAt": "2025-01-13 10:00:00"
    }
  ],
  "total": 1
}
```

### Granular Governance - POST
```http
POST /api/corporate-structure/{tenantId}/governance/{scope}
Content-Type: application/json

{
  "scopeId": "A.5.1",
  "governanceModel": "hierarchical",
  "notes": "Optional notes"
}
```

### Granular Governance - DELETE
```http
DELETE /api/corporate-structure/{tenantId}/governance/{scope}/{scopeId}
```

**⚠️ Wichtig:** Default-Governance kann NICHT gelöscht werden!

### Effective ISMS Context
```http
GET /api/corporate-structure/effective-context/{id}
```

**Response:**
```json
{
  "context": {
    "id": 5,
    "organizationName": "Acme Corp",
    "tenant": { "id": 1, "name": "Acme Corp" },
    "isInherited": false,
    "inheritedFrom": null
  }
}
```

### Propagate Context
```http
POST /api/corporate-structure/propagate-context/{id}
```

**Response:**
```json
{
  "success": true,
  "updatedCount": 3,
  "message": "ISMS context propagated to 3 subsidiary(ies)"
}
```

---

## Frontend-Funktionen

### Corporate Structure Seite

**Route:** `/admin/tenants/corporate-structure` (Titel „Konzernstruktur")

**Features:**
- Abschnitt „Organisationsgruppen" mit allen Konzerngruppen
- Kennzahlen: Gruppen, Eigenständig, Gesamt
- Hierarchische Darstellung mit Einrückung und Governance-Badge pro Tochter
- „Eigenständige Organisation": Liste ohne Konzernzugehörigkeit mit Button „Muttergesellschaft zuordnen" (`ROLE_SUPER_ADMIN`)
- Pro Tochter: „Governance aktualisieren" (Zahnrad), Ansehen, „Muttergesellschaft entfernen" (`ROLE_SUPER_ADMIN`)
- Dialog Muttergesellschaft zuordnen: Tochtergesellschaft, Muttergesellschaft, Governance-Modell
  (Hierarchisch (100% Muttergesellschaft) / Geteilte Verantwortung / Unabhängig)

### Organisations-Detailseite

**Route:** `/admin/tenants/{id}` (**Administration → Organisationen**, Organisation öffnen; Abschnitte nur bei Konzernzugehörigkeit)

#### 1. Konzernstruktur
- Muttergesellschaft mit Link
- Governance-Modell als Badge
- Hierarchietiefe
- Liste der Tochtergesellschaften
- Link „Unternehmensstruktur anzeigen"

#### 2. Vererbung
- Effektiver ISMS-Kontext (eigen oder geerbt von …)
- Button „An Tochtergesellschaften vererben" (nur Holding-Organisationen)

#### 3. Regeln für einzelne Bereiche (granulare Governance; nur bei Organisationen mit Muttergesellschaft)
- Regelliste je Geltungsbereich
- Button „Regel hinzufügen“ (Dialog: Geltungsbereich, Geltungsbereich ID, Governance-Modell)
- Löschen pro Regel (die Standard-Regel kann nicht gelöscht werden)

Reiter **ISMS Kontext** zeigt den Kontext der Organisation; die Konzernfelder (Muttergesellschaft, Holding,
NIS2-Klassifikation je Rechtsperson) pflegt das Organisationsformular.

---

## Datenbank-Schema

### Tabelle: `corporate_governance`

```sql
CREATE TABLE corporate_governance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT NOT NULL,
    parent_id INT NOT NULL,
    scope VARCHAR(50) NOT NULL,
    scope_id VARCHAR(100) DEFAULT NULL,
    governance_model VARCHAR(20) NOT NULL,
    notes LONGTEXT DEFAULT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME DEFAULT NULL,
    created_by_id INT DEFAULT NULL,

    FOREIGN KEY (tenant_id) REFERENCES tenant(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_id) REFERENCES tenant(id) ON DELETE CASCADE,

    UNIQUE KEY uniq_tenant_scope (tenant_id, scope, scope_id)
);
```

**Wichtige Indices:**
- `IDX_tenant_id` - Schnelle Abfrage aller Rules eines Tenants
- `IDX_parent_id` - Hierarchische Queries
- `uniq_tenant_scope` - Verhindert Duplikate

---

## Troubleshooting

### Problem: 404 "Tenant not found"

**Ursache:** Gelöschte Organisation (Tabelle `tenant`) wird noch referenziert

**Lösung:**
1. Event Subscriber aktiviert? → Prüfe `src/EventSubscriber/TenantNotFoundSubscriber.php`
2. CASCADE DELETE funktioniert? → Prüfe Foreign Keys
3. Cache leeren:
   ```bash
   php bin/console cache:clear
   ```

### Problem: Governance-Rules werden nicht geladen

**Ursache:** JavaScript-Fehler oder API-Fehler

**Debug:**
1. Browser-Konsole öffnen (F12)
2. Network-Tab prüfen
3. API-Response analysieren

**Typische Fehler:**
- 403 Forbidden → Fehlende ROLE_ADMIN, Organisation außerhalb des eigenen Baums oder CSRF-Token fehlt
- 404 Not Found → Organisation existiert nicht
- 500 Server Error → Prüfe Logs: `var/log/dev.log`

### Problem: Circular Reference beim Parent-Setzen

**Ursache:** Die neue Zuordnung würde einen Kreis in der Hierarchie bilden (z.B. eigene Muttergesellschaft)

**Validierung:** Bereits implementiert in `CorporateStructureService::validateStructure()`

**Manuell prüfen:**
```bash
php bin/console dbal:run-sql "
SELECT t1.id, t1.name, t2.id as parent_id, t2.name as parent_name
FROM tenant t1
LEFT JOIN tenant t2 ON t1.parent_id = t2.id
WHERE t1.id = t1.parent_id
"
```

---

## Testing

### Manuelle Tests

#### Test 1: Hierarchie erstellen
1. Gehe zu **Administration → Konzernstruktur** (`/admin/tenants/corporate-structure`)
2. Klicke bei einer eigenständigen Organisation auf "Muttergesellschaft zuordnen"
3. Wähle Muttergesellschaft und Governance-Modell
4. Speichern
5. **Erwartung:** Organisation erscheint unter der Muttergesellschaft in der Hierarchie

#### Test 2: Granulare Governance
1. Öffne die Organisations-Detailseite einer Tochter
2. Scrolle zum Abschnitt „Regeln für einzelne Bereiche“
3. Klicke „Regel hinzufügen“
4. Wähle Geltungsbereich Maßnahme (`control`), ID `A.5.1`, Modell Hierarchisch
5. Speichern
6. **Erwartung:** Regel erscheint in Liste mit Badge

#### Test 3: ISMS-Kontext-Propagierung
1. Als Muttergesellschaft: Erstelle/ändere den Kontext unter **ISMS Kern → ISMS Kontext**
2. Gehe zur Detailseite der Muttergesellschaft
3. Klicke "An Tochtergesellschaften vererben"
4. Bestätige
5. **Erwartung:** Rückmeldung mit der Zahl aktualisierter Tochtergesellschaften
6. **Prüfe:** Hierarchisch geführte Töchter haben jetzt den gleichen ISMS-Kontext

#### Test 4: Einzel-Organisations-Hinweis
1. Deaktiviere alle Organisationen außer einer
2. Navigiere zu `/admin/tenants/corporate-structure`
3. **Erwartung:** Hinweis „Einzel-Organisations-Modus“

### Automatisierte Tests

```bash
php bin/phpunit tests/Controller/CorporateStructureControllerTest.php \
    tests/Service/CorporateStructureServiceTest.php tests/Entity/CorporateGovernanceTest.php
```

---

## Bekannte Limitationen

1. **Keine Drag & Drop UI** für Hierarchie-Änderungen
2. **Keine Bulk-Operations** für Governance-Rules
3. **Keine grafische Baum-Darstellung** (Portfolio → Konzern-Struktur zeigt die Hierarchie nur lesend als Liste)
4. **Keine Benachrichtigungen** bei Propagierung
