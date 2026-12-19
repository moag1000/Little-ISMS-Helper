# Quick Start Guide - Corporate Structure Management

## 🚀 In 5 Minuten zur ersten Konzernstruktur

Voraussetzung: Schritte 2 und 3 macht ein **Instanz-Betreiber** (`ROLE_SUPER_ADMIN`); Governance-Regeln
und Kontext-Verteilung (Schritte 4 und 5) auch der `ROLE_ADMIN` der Muttergesellschaft. Neue Organisationen
und Muttergesellschaften setzt oder löst nur der Instanz-Betreiber.

### Schritt 1: Datenbank aktuell (einmalig)

Ausstehende Migrationen über `/quick-fix` oder `php bin/console doctrine:migrations:migrate` anwenden
(legt u. a. die Tabelle `corporate_governance` an).

---

### Schritt 2: Organisationen anlegen

Lege mindestens 2 Organisationen an:

1. Gehe zu **Administration → Organisationen** (`/de/admin/tenants`, Admin-Hub, Gruppe „Organisation") → **Neue Organisation erstellen**
2. Erstelle "Parent Corp" (z.B. Code: `PARENT`)
3. Erstelle "Subsidiary A" (z.B. Code: `SUBA`)

---

### Schritt 3: Konzernstruktur aufbauen

1. Gehe zu **Administration → Konzernstruktur** (`/de/admin/tenants/corporate-structure`)
2. Bei "Subsidiary A" (Liste „Eigenständige Organisation") klicke **"Muttergesellschaft zuordnen"**
3. Wähle:
   - **Muttergesellschaft:** Parent Corp
   - **Governance-Modell:** Hierarchisch (100% Muttergesellschaft)
4. Klicke **Speichern**

✅ Subsidiary A erscheint jetzt unter Parent Corp in „Organisationsgruppen". Parent Corp gilt ab
dann automatisch als Holding-Organisation (Konzern-Wurzel).

---

### Schritt 4: Granulare Governance konfigurieren

1. Öffne unter **Administration → Organisationen** die Detail-Seite von "Subsidiary A" (Auge-Symbol in der Konzernstruktur)
2. Scrolle im Abschnitt zur Konzernstruktur zu den granularen Governance-Regeln (nur bei Organisationen mit Muttergesellschaft)
3. Klicke **"Add Rule"** (in der deutschen Oberfläche noch englisch beschriftet)
4. Konfiguriere:
   - **Geltungsbereich:** Maßnahme
   - **Geltungsbereich ID:** A.5.1 (leer = gilt für den ganzen Bereich)
   - **Governance-Modell:** Hierarchisch
5. Speichern

✅ Maßnahme A.5.1 wird jetzt von Parent Corp gesteuert

---

### Schritt 5: ISMS-Kontext vererben

1. Als **Parent Corp**: Gehe zu **ISMS Kern → ISMS Kontext** und pflege den Kontext der Organisation
2. Öffne unter **Administration → Organisationen** die Detail-Seite von Parent Corp
3. Im Bereich **"Vererbung"** klicke **"An Tochtergesellschaften vererben"** (nur bei Holding-Organisationen sichtbar)
4. Bestätige die Rückfrage

✅ Tochtergesellschaften mit Governance-Modell „Hierarchisch" haben jetzt denselben ISMS-Kontext wie Parent Corp
(bei „Geteilt" und „Unabhängig" bleibt der eigene Kontext unverändert).

---

## 🎯 Use Cases

### Use Case 1: Zentral verwalteter Konzern

**Szenario:** Alle Tochtergesellschaften folgen zu 100% der Muttergesellschaft

**Setup:**
```
Parent Corp
├─ Subsidiary A (Hierarchisch)
└─ Subsidiary B (Hierarchisch)
```

**Ergebnis:**
- ISMS-Kontext wird von Parent geerbt
- Alle Controls folgen Parent-Richtlinien
- Zentrale Policies gelten für alle

---

### Use Case 2: Föderierte Struktur

**Szenario:** Rahmen durch Muttergesellschaft, eigene Implementierung pro Tochter

**Setup:**
```
Holding AG
├─ IT GmbH (Geteilt)
├─ Consulting GmbH (Geteilt)
└─ Support GmbH (Geteilt)
```

**Ergebnis:**
- Jede Tochter hat eigenen ISMS-Kontext
- Parent gibt Mindeststandards vor
- Lokale Anpassungen möglich

---

### Use Case 3: Rechtlich getrennte Einheiten

**Szenario:** Organisatorische Zugehörigkeit ohne ISMS-Abhängigkeit

**Setup:**
```
Group Parent
├─ Company A (Unabhängig)
└─ Company B (Unabhängig)
```

**Ergebnis:**
- Keine Vererbung von Kontext und Datensätzen der Muttergesellschaft
- Vollständig autonome ISMS-Verwaltung
- Konzern-Reports lesen die Struktur trotzdem (Rollen `ROLE_GROUP_CISO` / `ROLE_KONZERN_AUDITOR`)

---

### Use Case 4: Granulare Control-Governance

**Szenario:** Kritische Controls zentral, andere lokal

**Setup:**

Subsidiary hat Default-Governance: **Geteilt**

**Aber spezielle Rules:**
- Maßnahme A.5.1 (Richtlinien für Informationssicherheit): **Hierarchisch** ← Von Parent
- Maßnahme A.5.9 (Inventar der Informationswerte): **Hierarchisch** ← Von Parent
- Maßnahme A.8.15 (Protokollierung): **Geteilt** ← Default gilt
- Maßnahme A.5.19 (Lieferantenbeziehungen): **Unabhängig** ← Spezielle Rule

**Ergebnis:**
- Security-kritische Maßnahmen zentral gesteuert
- Betrieb kann die Tochter selbst bestimmen
- Lieferantenthemen vollständig autonom

---

## 🔍 Testen

### Test 1: Hierarchie funktioniert

Im Browser: `http://localhost/de/admin/tenants/corporate-structure`

**Erwartung:** Tochtergesellschaft erscheint eingerückt unter der Muttergesellschaft

---

### Test 2: API-Test

Die JSON-Endpunkte brauchen eine angemeldete Browser-Sitzung (`ROLE_ADMIN`) und tragen das Locale-Präfix.

```bash
# Hole Governance-Rules
curl -b "isms_session=<cookie>" http://localhost/de/api/corporate-structure/2/governance

# Erwartete Response:
{
  "tenant": {"id": 2, "name": "Subsidiary A"},
  "rules": [
    {
      "scope": "control",
      "scopeId": "A.5.1",
      "governanceModel": "hierarchical"
    }
  ]
}
```

---

### Test 3: ISMS-Kontext-Vererbung

```bash
# Hole effektiven Kontext
curl -b "isms_session=<cookie>" http://localhost/de/api/corporate-structure/effective-context/2

# Erwartete Response bei Hierarchical:
{
  "context": {
    "organizationName": "Parent Corp",
    "isInherited": true,
    "inheritedFrom": {"id": 1, "name": "Parent Corp"}
  }
}
```

---

## ⚡ Tipps & Tricks

### Tipp 1: Einzel-Organisations-Modus

Bei nur einer aktiven Organisation zeigt die Konzernstruktur-Seite den Hinweis „Einzel-Organisations-Modus".
Zweite Organisation unter **Administration → Organisationen** anlegen oder aktivieren (`ROLE_SUPER_ADMIN`).

---

### Tipp 2: Schreibende API-Aufrufe

`POST`/`PATCH`/`DELETE` auf `/de/api/corporate-structure/…` brauchen zusätzlich den CSRF-Token
`corporate_structure` im Header `X-CSRF-Token` — praktisch also die UI. Struktur nicht per SQL ändern:
das umgeht Validierung (Zyklen) und Audit-Log.

---

### Tipp 3: Konzern-Sichten

Wer `ROLE_GROUP_CISO` oder `ROLE_KONZERN_AUDITOR` hat und zu einem Konzern gehört, sieht in der Seitenleiste den
Eintrag **Portfolio** (Konzern-Reports unter `/de/group-report/tree`: Struktur, Vergleich, Risiken, SoA-Matrix,
Lieferanten, Vorfälle, Auditprogramm, NIS2-Registrierung). Beide Rollen lesen nur.

---

### Tipp 4: Debugging

Die Governance-Regeln auf der Organisations-Detailseite lädt der Stimulus-Controller `tenant-governance`
(`assets/controllers/tenant-governance_controller.js`); Fehler stehen im Network-Tab (F12).

---

## 🐛 Häufige Fehler

### Fehler: "Valid governance model is required"

**Ursache:** Dropdown nicht ausgewählt oder ungültiger Wert

**Lösung:**
- Governance-Modell muss genau sein: `hierarchical`, `shared`, oder `independent`
- Keine Leerzeichen, case-sensitive!

---

### Fehler: "Tenant must have a parent to set governance"

**Ursache:** Versuch, Governance für eine Organisation ohne Muttergesellschaft zu setzen

**Lösung:**
- Zuerst Muttergesellschaft zuordnen
- Dann granulare Rules hinzufügen

---

### Fehler: "Circular reference detected"

**Ursache:** Die Zuordnung würde einen Kreis in der Hierarchie erzeugen (z.B. Organisation wird ihre eigene Muttergesellschaft)

**Lösung:**
```
❌ Organisation A → Muttergesellschaft: Organisation A (nicht erlaubt)
✅ Organisation A → Muttergesellschaft: Organisation B (erlaubt)
```

---

## 📚 Weiterführende Dokumentation

- **Vollständige Dokumentation:** [CORPORATE_STRUCTURE.md](./CORPORATE_STRUCTURE.md)
- **Rechte und Organisationstrennung:** [admin/TENANT_SYSTEM.md](./admin/TENANT_SYSTEM.md)
- **API-Referenz:** [CORPORATE_STRUCTURE.md#api-endpoints](./CORPORATE_STRUCTURE.md#api-endpoints)

---

## 🆘 Hilfe benötigt?

```bash
tail -f var/log/dev.log | grep -i corporate
```

GitHub Issues: <https://github.com/moag1000/Little-ISMS-Helper/issues>
