# Disaster Recovery Runbook — Little ISMS Helper

**Referenz (Entwickler):** [BACKUP_ARCHITECTURE.md](BACKUP_ARCHITECTURE.md)

---

## Inhaltsverzeichnis

1. [Backup-Scope — was ist enthalten?](#1-backup-scope)
2. [Backup erstellen](#2-backup-erstellen)
3. [Wiederherstellungsszenarien](#3-wiederherstellungsszenarien)
   - [Szenario A: Gleicher Host, gleiche DB (Rollback)](#szenario-a-gleicher-host-gleiche-db--normaler-rollback)
   - [Szenario B: Gleicher Host, frische DB](#szenario-b-gleicher-host-frische-db--db-korrupt-oder-gelöscht)
   - [Szenario C: Anderer Host (Serverumzug)](#szenario-c-anderer-host--serverumzug)
   - [Szenario D: Wiederherstellung einer Organisation](#szenario-d-wiederherstellung-einer-organisation)
   - [Szenario E: Dry-Run (Validierung ohne Persistenz)](#szenario-e-dry-run--validierung-ohne-persistenz)
4. [APP_SECRET bei Wiederherstellung](#4-app_secret-bei-wiederherstellung)
5. [Integritätsprüfung (SHA-256)](#5-integritätsprüfung-sha-256)
6. [Schema-Versionen und Kompatibilität](#6-schema-versionen-und-kompatibilität)
7. [Häufige Fehler und Behebung](#7-häufige-fehler-und-behebung)
8. [Backup-Testplan (monatliches Drill)](#8-backup-testplan-monatliches-drill)

---

## 1. Backup-Scope

### Was ist im Backup enthalten?

| Kategorie | Enthalten | Hinweis |
|-----------|-----------|---------|
| Alle produktiven DB-Zeilen (`BackupService::PRODUCTIVE_ENTITIES`) | Ja | Vollständige Wiederherstellung aller ISMS-Daten |
| Audit-Log (`AuditLog`) | Standard: ja | CLI `--no-include-audit-log` schaltet ab |
| User-Sessions (`UserSession`) | Nur wenn explizit gewählt | Standard: aus |
| Organisations-Einstellungen (Datensatz `Tenant`) | Ja, auch im Organisations-Backup | Organisations-Backups vor 2026-11 enthalten sie nicht |
| Nachweisdateien: Dokumente, Dokumentversionen, Schulungsmaterial (`var/uploads/`) | Ja, im ZIP | `files_included: true` in Metadaten |
| Logos und Profilbilder (`public/uploads/`) | Ja, im ZIP | Beim Restore nach `public/uploads/tenants/` bzw. `users/` zurückgeschrieben |
| ManyToMany-Pivot-Tabellen | Ja | Zweiter Pass im Restore |

### Was ist NICHT im Backup enthalten?

| Kategorie | Nicht enthalten | Grund |
|-----------|-----------------|-------|
| `APP_SECRET`, `MFA_ENCRYPTION_KEY`, `APP_AUDIT_HMAC_KEY` | Nein | Schlüssel für verschlüsselte Einstellungen, MFA-Geheimnisse und Audit-Log-Signatur; separat sichern (`.env.local`, in Docker `var/app_secret`) |
| `.env.local` | Nein | Umgebungsspezifisch |
| API-Tokens | Nein | Nach Restore neu erzeugen (`app:api-token:create`) |
| `var/cache/` | Nein | Regenerierbar via `php bin/console cache:clear` |
| `var/log/` | Nein | Operational Logs, kein Restore-Bedarf |
| Benutzerpasswörter | Nein | Sicherheitsfeature — Felder `password`, `salt`, `mfaSecret` werden explizit ausgeschlossen |
| `resetToken`, `resetTokenExpiresAt`, `passwordLinkHash`, `passwordLinkExpiresAt` | Nein | Einmal-Links (Einladung, „Passwort vergessen?“) gelten nicht über einen Restore hinaus; Betroffene fordern einen neuen an |

> **Hinweis zu Passwörtern:** Benutzer, die in der Ziel-Datenbank schon existieren, behalten ihr Passwort. Benutzer, die der Restore neu anlegt, erhalten das Passwort aus dem Restore-Formular ("Admin-Passwort"). Der CLI-Restore setzt es mit `--admin-password` (Eingabe am Terminal, ohne Terminal aus der Umgebungsvariable `ISMS_RESTORE_ADMIN_PASSWORD`).

---

## 2. Backup erstellen

### 2.1 Über die Admin-UI

1. Anmelden als `ROLE_ADMIN` (eigene Organisation samt Tochterorganisationen) oder `ROLE_SUPER_ADMIN`
2. **Admin > Daten-Verwaltung > Backup** öffnen (Seite „Backup & Wiederherstellung“)
3. Optionen wählen:
   - **Audit-Logs einschließen** (empfohlen: aktiviert)
   - **Aktive Benutzersitzungen einschließen** (Standard: deaktiviert)
4. Auf **Neues Backup erstellen** klicken
5. Der Job läuft im Hintergrund; danach das `.zip` (oder `.json.gz` ohne Dateien) über den Download-Button laden

Die Seite hat kein Auswahlfeld für den Geltungsbereich. Der Umfang folgt der Organisation, die der
Administrator gerade gewählt hat; ein Super-Admin ohne gewählte Organisation sichert instanzweit
(`TenantContext::resolveAdminScope()`). Für ein sicher instanzweites Backup `app:backup:create` ohne
`--tenant` verwenden (2.2).

**URL:** `/admin/data/backup` (lokale Instanz: `https://isms.example.com/admin/data/backup`)

### 2.2 Automatisches Backup und CLI

Der Scheduler erstellt jede Nacht um 02:00 ein instanzweites Backup (`app:backup:create`) und
löscht um 02:30 Backups älter als 30 Tage; die letzten 10 bleiben immer (`app:backup:prune`).
Voraussetzung: ein laufender Worker ([HOSTING_WORKER.md](../user-guide/HOSTING_WORKER.md)).
`var/backups/` liegt auf demselben Server — täglich auf externen Speicher kopieren.

```bash
# Backup von Hand (Docker: docker compose -f docker-compose.prod.yml exec app php bin/console …)
php bin/console app:backup:create                    # instanzweit, mit Audit-Log und Dateien
php bin/console app:backup:create --tenant=ACME      # nur eine Organisation (Kennung)
php bin/console app:backup:create --notify=ops@example.com

# Restore von Hand
php bin/console app:backup:restore var/backups/backup_YYYY-MM-DD_HH-ii-ss.zip --dry-run
php bin/console app:backup:restore var/backups/backup_YYYY-MM-DD_HH-ii-ss.zip --clear-before-restore
# --clear-before-restore löscht vorher alle vorhandenen Daten (mit --tenant nur die der Organisation)
# weitere Optionen: --tenant=<Kennung>, --skip-entities=AuditLog,UserSession, --best-effort, --json,
#   --admin-password

# Beschädigtes Backup reparieren
php bin/console app:backup:repair --help
```

**Ergänzend: Datenbank-Dump und Dateien**

```bash
mysqldump --single-transaction -u DB_USER -p DB_NAME | gzip > /backup/isms_db_$(date +%F).sql.gz
tar czf /backup/isms_uploads_$(date +%F).tar.gz var/uploads public/uploads
```

### 2.3 Backup-Dateinamen und Speicherort

Backups werden in `var/backups/` gespeichert:

| Format | Dateinamen-Muster | Beschreibung |
|--------|-------------------|--------------|
| ZIP mit Dateien | `backup_YYYY-MM-DD_HH-ii-ss.zip` | Format 2.0, enthält DB + Dateien |
| Komprimiertes JSON | `backup_YYYY-MM-DD_HH-ii-ss.json.gz` | Format 2.0/1.0, nur DB |
| JSON (unkomprimiert) | `backup_YYYY-MM-DD_HH-ii-ss.json` | Fallback ohne ext-zlib |
| Hochgeladenes Backup | `uploaded_YYYY-MM-DD_HH-ii-ss.*` | Extern hochgeladene Backups |

---

## 3. Wiederherstellungsszenarien

> **Docker (`docker-compose.prod.yml`):** Die Befehle laufen mit `docker compose -f docker-compose.prod.yml exec app …`. Datenbank, `.env.local` und `APP_SECRET` liegen im Volume `isms_data`; Volume-Backup und -Restore: [DOCKER_PRODUCTION.md](../deployment/DOCKER_PRODUCTION.md#-daten--backup). Die Szenarien B und C (neue Datenbank, `.env.local` von Hand) gelten für Installationen ohne Docker; im Container legt der Start Datenbank und Schema selbst an, danach den Restore über `/setup` (Schritt 3) oder die Admin-Seite ausführen.

> **Vor jedem Restore:** Backup des aktuellen Stands ziehen (die Optionen „Alle bestehenden Daten löschen“ und `--clear-before-restore` sind nicht umkehrbar) und Dry-Run gemäß [Szenario E](#szenario-e-dry-run--validierung-ohne-persistenz) durchführen, um Fehler zu erkennen, bevor Daten überschrieben werden.

---

### Szenario A: Gleicher Host, gleiche DB — normaler Rollback

**Anwendungsfall:** Schlechtes Deployment rückgängig machen; Datenkorruption durch Bugfix-Release.

**Voraussetzung:** DB-Schema ist noch kompatibel mit dem Backup.

```bash
# 1. Application in Maintenance-Modus versetzen (Apache/Nginx down oder Wartungsseite aktivieren)

# 2. Schema auf Backup-Stand bringen (falls Migrations gerollt wurden)
#    Backup enthält schema_version in metadata — prüfen:
#    cat var/backups/backup_*.json | python3 -c "import json,sys; d=json.load(sys.stdin); print(d['metadata']['schema_version'])"
php bin/console doctrine:migrations:migrate --no-interaction

# 3. Restore über Admin-UI:
#    Admin > Daten-Verwaltung > Backup > [Backup auswählen] > wiederherstellen
#    Optionen:
#      - "Alle bestehenden Daten löschen vor Wiederherstellung": JA (für sauberes Rollback)
#      - "Fehlende Felder": Standard verwenden
#      - "Testlauf durchführen": vorher testen (Szenario E)

# 4. Cache leeren
php bin/console cache:clear

# 5. Maintenance-Modus deaktivieren
```

**Wann "Bestehende Daten löschen" aktivieren?**
- Immer beim vollständigen Rollback
- Wenn Constraint-Verletzungen im Dry-Run gemeldet werden
- Wenn der EntityManager wegen Datenbankfehlern geschlossen wird

---

### Szenario B: Gleicher Host, frische DB — DB korrupt oder gelöscht

**Anwendungsfall:** Datenbank-Crash, versehentliches `DROP DATABASE`, Ransomware.

```bash
# 1. Neue leere Datenbank anlegen
mysql -u root -p -e "CREATE DATABASE isms_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p -e "GRANT ALL PRIVILEGES ON isms_db.* TO 'isms_user'@'localhost'; FLUSH PRIVILEGES;"

# 2. .env.local prüfen — DATABASE_URL muss auf neue DB zeigen
grep DATABASE_URL .env.local

# 3. Schema erzeugen (alle Migrations anwenden)
php bin/console doctrine:migrations:migrate --no-interaction

# 4. Backup-Datei in var/backups/ ablegen (falls nicht vorhanden)
cp /mnt/backup/backup_2026-04-20_03-00-00.zip var/backups/

# 5. Restore über Admin-UI:
#    - Backup hochladen oder aus Liste wählen
#    - "Alle bestehenden Daten löschen vor Wiederherstellung": JA
#    - "Admin-Passwort setzen (optional)": neues temporäres Passwort eintragen
#    - "Testlauf durchführen": erst testen, dann echten Restore starten

# 6. Fehlt danach ein Login: neuen Admin anlegen (der erste so angelegte Benutzer wird
#    ROLE_SUPER_ADMIN, solange es noch keinen gibt)
php bin/console app:setup-permissions \
  --admin-email=notfall-admin@example.com \
  --admin-password='TemporarySecurePassword123'

# 7. Cache leeren und Anwendung prüfen
php bin/console cache:clear
```

> **Wichtig:** Benutzerpasswörter stehen nicht im Backup. Alle neu angelegten Benutzer erhalten das temporäre Passwort aus Schritt 5 und müssen es ändern.

---

### Szenario C: Anderer Host — Serverumzug

**Anwendungsfall:** Migration auf neue Infrastruktur; Disaster-Recovery auf Standby-Server.

```bash
# === AUF QUELL-HOST (alter Server) ===

# 1. Schlüssel sichern — APP_SECRET (SystemSettings), MFA_ENCRYPTION_KEY (MFA), APP_AUDIT_HMAC_KEY (Audit-Log)
grep -E '^(APP_SECRET|MFA_ENCRYPTION_KEY|APP_AUDIT_HMAC_KEY|DEFAULT_URI)=' .env.local
# Docker: docker compose exec app cat /var/www/html/var/app_secret

# 2. Aktuelles Backup erstellen (Admin-UI oder Datenbank-Dump)
#    Backup-Datei herunterladen / auf Ziel-Host übertragen

scp var/backups/backup_2026-04-24_*.zip user@new-server:/tmp/


# === AUF ZIEL-HOST (neuer Server) ===

# 3. Anwendung deployen (ohne DB-Daten)
git clone https://github.com/moag1000/Little-ISMS-Helper.git /var/www/isms
cd /var/www/isms
composer install --no-dev --optimize-autoloader
php bin/console importmap:install

# 4. .env.local anlegen — Schlüssel vom Quell-Host übernehmen
cat > .env.local << 'EOF'
APP_SECRET=a1b2c3d4e5f6...            # identisch mit Quell-Host
MFA_ENCRYPTION_KEY=...                # falls auf dem Quell-Host gesetzt
APP_AUDIT_HMAC_KEY=...                # falls auf dem Quell-Host gesetzt
DATABASE_URL=mysql://user:pass@localhost:3306/isms_new
DEFAULT_URI=https://isms.example.com  # öffentliche URL, für Links in Mails
EOF

# 5. Neue DB + Schema
mysql -u root -p -e "CREATE DATABASE isms_new CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php bin/console doctrine:migrations:migrate --no-interaction

# 6. Backup-Datei bereitstellen
mkdir -p var/backups
cp /tmp/backup_2026-04-24_*.zip var/backups/

# 7. Restore im Setup-Wizard: /setup → Schritt 3 "Backup wiederherstellen"
#    (Backup hochladen, temporäres Admin-Passwort für die wiederhergestellten Benutzer)
#    Alternativ nach erstem Setup: Admin > Daten-Verwaltung > Backup > hochladen > wiederherstellen,
#    "Alle bestehenden Daten löschen": JA, "Admin-Passwort": temporäres Passwort

# 8. Dateien synchronisieren (nur nötig, wenn das Backup kein ZIP mit Dateien ist)
rsync -av user@old-server:/var/www/isms/var/uploads/ /var/www/isms/var/uploads/
rsync -av user@old-server:/var/www/isms/public/uploads/ /var/www/isms/public/uploads/

# 9. Cache leeren
php bin/console cache:clear

# 10. Webserver-Konfiguration anpassen (document root: public/), Worker-Cron einrichten
#     (../user-guide/HOSTING_WORKER.md)
```

---

### Szenario D: Wiederherstellung einer Organisation

**Anwendungsfall:** Eine einzelne Organisation aus einem Backup wiederherstellen, ohne andere Organisationen zu beeinflussen.

**Einschränkungen:**
- Nur Entitäten mit Organisationszuordnung werden wiederhergestellt
- Globale Entitäten (Role, Permission, SystemSettings) werden im Backup einer Organisation übersprungen
- Der Organisationsdatensatz selbst ist enthalten und wird beim Restore an Ort und Stelle aktualisiert (nie gelöscht oder ersetzt): Branding und Logo, TLP-Standard, Behörden/CSIRT, Rufbereitschaft, DSB-Daten, Methodik, Reifegrad-Ziel, Standortkarten-Einstellungen, aktive Module. Bei einer Wiederherstellung in eine andere Organisation bleiben die Einstellungen der Ziel-Organisation unverändert. Kennung, SSO-Bindung, Aktiv-Status, Konzernzuordnung und Muttergesellschaft behalten immer ihre aktuellen Werte.
- `ROLE_ADMIN` kann nur die eigene Organisation wiederherstellen; `ROLE_SUPER_ADMIN` jede

```bash
# Admin > Daten-Verwaltung > Backup > [Backup wählen] > wiederherstellen
#   - Die Seite hat kein Auswahlfeld für die Organisation: Ziel ist die gerade gewählte Organisation
#     des Administrators (TenantContext::resolveAdminScope()). Zuerst in die Ziel-Organisation wechseln.
#   - "Alle bestehenden Daten löschen vor Wiederherstellung": löscht NUR Daten der Ziel-Organisation
#   - "Testlauf durchführen": IMMER vorher
# CLI: php bin/console app:backup:restore <datei> --tenant=<Kennung> --dry-run

# Warnung bei anderer Ziel-Organisation:
# Falls das Backup für Organisations-ID X erstellt wurde, aber in Organisations-ID Y
# wiederhergestellt wird, erscheint (Originaltext der Anwendung) eine Warnung:
# "Cross-Tenant-Restore: Das Backup wurde für Tenant-IDs [X] erstellt,
#  aber die Wiederherstellung erfolgt für Tenant-IDs [Y]."
# Das ist beabsichtigt bei Zusammenlegung oder Umzug von Organisationen.
```

**Warnung bei globalen Entitäten:**  
Bei einem Backup einer Organisation wurden globale Entitäten (Role, Permission, SystemSettings) nicht gesichert. Deren Wiederherstellung ist nur aus einem globalen Backup möglich.

---

### Szenario E: Dry-Run — Validierung ohne Persistenz

**Anwendungsfall:** Backup vor dem echten Restore prüfen; sicherstellen, dass keine Fehler auftreten.

```bash
# Über Admin-UI:
# Admin > Daten-Verwaltung > Backup > [Backup wählen] > wiederherstellen
#   - Option "Testlauf durchführen (empfohlen)": aktivieren (ist vorbelegt)
#   - Alle anderen Optionen wie beim echten Restore einstellen
#   - Starten — die Transaktion wird am Ende automatisch ZURÜCKGEROLLT
#   - Warnungen und Statistiken prüfen

# Das System führt alle Restore-Schritte durch (FK-Checks deaktiviert,
# Entities angelegt, ManyToMany-Pivot-Tabellen befüllt),
# rollt aber die Transaktion am Ende zurück → keine Daten werden geändert.

# Ergebnis nach Dry-Run: Statistik pro Entity, Warnungen (Schema-Versionsunterschiede,
# fehlende optionale Felder) und Fehler (ungültige Backup-Version, beschädigte Daten).
# CLI: php bin/console app:backup:restore <datei> --dry-run
```

**Validierungsschritte (Dry-Run + Validate):**

```bash
# 1. Backup-Datei hochladen (Admin-UI: Backup hochladen)
# 2. Validierung starten:
#    Admin > Daten-Verwaltung > Backup > [Backup] > Validieren
#    Prüft: Format-Version, Metadaten-Struktur, Entity-Klassen, Pflichtfelder
#    (die SHA-256-Prüfung läuft erst im Restore, also auch im Testlauf)
# 3. Vorschau anzeigen:
#    Admin > Daten-Verwaltung > Backup > [Backup] > Vorschau
#    Zeigt: Anzahl Datensätze pro Entity, bestehende DB-Einträge
# 4. Dry-Run starten (wie oben)
# 5. Bei 0 Fehlern: echten Restore durchführen
```

---

## 4. APP_SECRET bei Wiederherstellung

### Hintergrund

Ab **Backup-Format 2.0** werden sensible `SystemSettings`-Werte (SMTP-Passwörter, API-Keys, OAuth-Secrets) mit **AES-256-GCM** verschlüsselt. Der Schlüssel wird aus `APP_SECRET` via SHA-256 abgeleitet.

**Betroffene Felder** (Schlüsselmuster, case-insensitive):
- `*secret*`, `*password*`, `*private_key*`, `*api_key*`, `*client_secret*`, `*smtp_pass*`, `*oauth*`

### Problem

Wird auf einem Host mit **anderem `APP_SECRET`** wiederhergestellt, schlägt die Entschlüsselung fehl:

```
Encrypted secret could not be decrypted — ensure APP_SECRET matches the source environment,
or replace the secret manually after restore
```

### Lösungen

**Option 1 — APP_SECRET vom Quell-Host übernehmen (empfohlen bei Migration):**
```bash
# Auf Quell-Host
grep APP_SECRET /var/www/isms/.env.local
# Output: APP_SECRET=abc123...

# Auf Ziel-Host
echo "APP_SECRET=abc123..." >> .env.local
php bin/console cache:clear
```

**Option 2 — SystemSettings beim Restore überspringen:**
```bash
php bin/console app:backup:restore <datei> --skip-entities=SystemSettings
# Danach die Einstellungen (SMTP, API-Keys, OAuth) in der Admin-UI neu eintragen.
```

---

## 5. Integritätsprüfung (SHA-256)

### Wie funktioniert der Integrity-Check?

Jedes Backup enthält in den Metadaten einen SHA-256-Hash über den gesamten `data`-Block:

```json
{
  "metadata": {
    "sha256": "e3b0c44298fc1c149afb...",
    ...
  }
}
```

Der Hash wird beim Erstellen des Backups berechnet (`hash('sha256', json_encode($backup['data']))`). Beim Restore wird der Hash **automatisch verifiziert** (`RestoreValidator::verifyIntegrity()`, aufgerufen von `RestoreService::restoreFromBackup()`, auch im Testlauf) — bei Mismatch bricht der Restore mit `RuntimeException: Backup integrity check failed: sha256 mismatch` ab. Legacy-Backups ohne `sha256` laufen weiter und erzeugen eine Warnung im Ergebnis. 

### Manuelle Prüfung

Es gibt kein Werkzeug außerhalb der Anwendung, das den Hash zuverlässig nachrechnet: PHP-`json_encode` und
andere JSON-Bibliotheken serialisieren Unicode und Schrägstriche verschieden. Den Hash prüft der
Testlauf (Szenario E).

### Was tun bei SHA-256-Mismatch?

| Ursache | Abhilfe |
|---------|---------|
| Backup bei Übertragung beschädigt (FTP binary mode vergessen) | Backup neu herunterladen / neu übertragen |
| Backup-Datei manuell editiert | Originales Backup verwenden |
| Echter Datenfehler im Backup | Älteres Backup verwenden |

---

## 6. Schema-Versionen und Kompatibilität

### Unterstützte Backup-Versionen

| Backup-Format | Beschreibung | Wiederherstellbar |
|---------------|--------------|-------------------|
| `1.0` | Legacy JSON-only (kein `schema_version`) | Ja (mit Warnung) |
| `2.0` | ZIP + Dateien + `schema_version` + `app_version` | Ja |
| Zukünftige Versionen > 2.x | Abhängig von Implementierung | Nein (explizite Ablehnung) |

### Schema-Versionswarnung

Das System prüft die `schema_version` aus den Backup-Metadaten gegen die aktuelle Datenbank-Migration:

```
Schema version mismatch: backup was created with schema "20260420140000",
current schema is "20260424120000". Some fields may be missing or incompatible.
```

Diese Warnung ist **nicht blockierend** — der Restore wird trotzdem versucht. Fehlende Felder werden mit Standardwerten belegt (`STRATEGY_USE_DEFAULT`).

### Vorgehen bei Schema-Mismatch

```bash
# Option 1: Schema auf Backup-Stand zurückrollen (bei Rollback-Szenario)
php bin/console doctrine:migrations:execute \
  'DoctrineMigrations\Version20260420140000' --down

# Option 2: Backup mit aktueller Schema-Version erstellen und neu einlesen
# (bei Migration auf neueres Schema)
# → Daten in aktuellem System lassen, kein Restore nötig

# Option 3: Fehlende Felder manuell nachpflegen
# → Dry-Run zeigt, welche Felder betroffen sind (Warnungen auslesen)
```

---

## 7. Häufige Fehler und Behebung

| Fehlermeldung | Ursache | Behebung |
|--------------|---------|----------|
| `FK constraint violation` | Migrations nicht angewendet | `php bin/console doctrine:migrations:migrate --no-interaction` |
| `Cannot assign null to property` | Feld fehlt im älteren Backup | Restore mit `missing_field_strategy: use_default` (Standard) |
| `SHA256 mismatch` | Backup beschädigt oder manuell bearbeitet | Frisches Backup verwenden; Dry-Run versuchen |
| `Unsupported backup version: 3.0` | Backup mit zukünftiger App-Version erstellt | App aktualisieren oder Backup manuell konvertieren |
| `Encrypted secret could not be decrypted` | APP_SECRET stimmt nicht überein | Siehe [Abschnitt 4](#4-app_secret-bei-wiederherstellung) |
| `EntityManager is closed` | DB-Constraint-Verletzung während Restore | Option "Alle bestehenden Daten löschen vor Wiederherstellung" aktivieren und erneut versuchen |
| `ZIP backup does not contain backup.json` | Beschädigte ZIP-Datei | Backup neu herunterladen |
| `Cannot decompress backup: ext-zlib not available` | PHP-Extension fehlt | PHP mit zlib/zip installieren (z. B. `apt install php8.5-zip`) |
| `Backup file not found` | Falscher Pfad oder Datei gelöscht | Backup erneut hochladen oder von Backup-Storage kopieren |
| Schema-Version-Warnung | Backup älter/neuer als aktuelles Schema | Nicht blockierend — Felder mit Defaults befüllen |
| Warnung „Cross-Tenant-Restore“ | Organisation des Backups ≠ Ziel-Organisation | Bei Absicht: ignorieren; sonst falsches Backup gewählt |

### Fehler-Diagnose-Befehle

```bash
# Syntax-Check PHP-Dateien
find src -name "*.php" -print0 | xargs -0 -n1 php -l

# Service-Konfiguration prüfen
php bin/console lint:container

# DB-Schema vs. Entities prüfen
php bin/console doctrine:schema:validate

# Schema abgleichen (non-destructive)
php bin/console app:schema:reconcile --dry-run
php bin/console app:schema:reconcile

# Log-Ausgabe (letzten 100 Zeilen)
tail -100 var/log/prod.log | grep -E "ERROR|backup|restore"

# Cache leeren nach Problemen
php bin/console cache:clear --env=prod
```

---

## 8. Backup-Testplan (monatliches Drill)

### Empfohlener Zeitplan

| Aktion | Häufigkeit | Verantwortlich |
|--------|-----------|----------------|
| Automatisches Backup erstellen | Täglich 02:00 (Scheduler, `app:backup:create`) | Ops: Worker läuft |
| Backup-Datei in externen Speicher kopieren | Täglich | Ops |
| Restore-Drill in Staging | Monatlich | ISMS-Admin |
| Vollständiger Disaster-Recovery-Test | Quartalsweise | ISMS-Admin + IT |
| Dokumentation aktualisieren | Bei App-Updates | ISMS-Admin |

### Monatlicher Restore-Drill — Checkliste

```bash
# 1. Staging-Umgebung bereitstellen (separate DB, separater Host)
# 2. Aktuellstes Backup von Produktion in Staging kopieren
# 3. Validierung durchführen:
#    Admin-UI Staging > Backup hochladen > Validieren
# 4. Dry-Run in Staging:
#    Admin-UI > wiederherstellen > Testlauf: JA
#    → Alle Warnungen und Fehler dokumentieren
# 5. Echten Restore in Staging (Alle bestehenden Daten löschen: JA):
#    Admin-UI > wiederherstellen > Testlauf: NEIN
# 6. Funktionsprüfung nach Restore:
#    - Anmeldung möglich (temporäres Passwort)
#    - Risiken, Assets, Compliance-Daten vorhanden
#    - Dokumente und Schulungsmaterial abrufbar (falls ZIP-Backup)
#    - Audit-Log vorhanden (falls eingeschlossen)
# 7. Ergebnis im ISMS-Dokument festhalten (ISO 27001 A.8.13)
```

### RTO / RPO Orientierungswerte

| Szenario | Erwartetes RTO | Erwartetes RPO |
|----------|---------------|---------------|
| Rollback gleicher Host | 15–30 Minuten | Letztes Backup (täglich = max. 24h) |
| Frische DB gleicher Host | 30–60 Minuten | Letztes Backup |
| Serverumzug | 2–4 Stunden | Letztes Backup |
| Restore einer Organisation | 15–30 Minuten | Letztes Backup |

---

## Verwandte Dokumente

- [BACKUP_ARCHITECTURE.md](BACKUP_ARCHITECTURE.md) — technische Referenz für Entwickler
- [docs/setup/AUDIT_LOGGING.md](../setup/AUDIT_LOGGING.md) — Audit-Log Konfiguration
