# Authentifizierungs- und Berechtigungssystem

## Übersicht

Das Little ISMS Helper Framework implementiert ein ausgefeiltes Benutzer-, Rollen- und Berechtigungsmanagement mit Unterstützung für externe Identity Provider, insbesondere Microsoft Azure AD über OAuth2 und SAML.

## Funktionen

### Authentifizierungsmethoden

1. **Lokale Authentifizierung**: Klassisches E-Mail/Passwort-Login
2. **Azure OAuth2**: Single Sign-On über Microsoft Azure AD mit OAuth 2.0
3. **Azure SAML**: SAML 2.0 basierte Authentifizierung über Microsoft Azure AD (Umgebungsvariablen oder Einrichtung in der Oberfläche, siehe Abschnitt 3)
4. **Eigene Identity Provider (OIDC)**: unter Administration > Single Sign-On

### Berechtigungssystem

- **Granulare Berechtigungen**: Feinkörnige Kontrolle über einzelne Aktionen (view, create, edit, delete, approve, export)
- **Rollenverwaltung**: Vordefinierte und benutzerdefinierte Rollen
- **Rollenhierarchie**: ROLE_USER < ROLE_AUDITOR < ROLE_MANAGER < ROLE_ADMIN < ROLE_SUPER_ADMIN (zusätzlich die Konzernrollen ROLE_GROUP_CISO und ROLE_KONZERN_AUDITOR sowie Persona-Rollen wie ROLE_CISO oder ROLE_DPO; Quelle: `role_hierarchy` in `config/packages/security.yaml`)
- **Security Voters**: Automatische Berechtigungsprüfung auf Entity-Ebene

## Einrichtung

### 1. Umgebungsvariablen konfigurieren

Kopieren Sie `.env` nach `.env.local` und fügen Sie folgende Variablen hinzu:

```bash
# Öffentliche Adresse der Installation — daraus entstehen SAML Entity-ID und ACS-URL
DEFAULT_URI=https://isms.example.org

# Azure OAuth2 Configuration
AZURE_CLIENT_ID=your-azure-app-client-id
AZURE_CLIENT_SECRET=your-azure-app-client-secret
# Verzeichnis-ID (GUID). "common"/"organizations" lassen niemanden herein,
# solange AZURE_ALLOWED_TENANT_IDS keine Verzeichnisse nennt.
AZURE_TENANT_ID=your-azure-tenant-id
AZURE_ALLOWED_TENANT_IDS=
# Bestehende Konten per E-Mail verknüpfen: aus (Standard). Nur mit verifizierter
# E-Mail (optionaler Claim xms_edov), privilegierte Konten nie.
AZURE_ALLOW_EMAIL_LINKING=false

# Azure SAML Configuration
SAML_IDP_ENTITY_ID=https://sts.windows.net/your-tenant-id/
SAML_IDP_SSO_URL=https://login.microsoftonline.com/your-tenant-id/saml2
SAML_IDP_SLO_URL=https://login.microsoftonline.com/your-tenant-id/saml2
SAML_IDP_CERT="-----BEGIN CERTIFICATE-----
MIICmzCCAYMCBgF...
-----END CERTIFICATE-----"

# Service Provider (SP) SAML Configuration
SAML_SP_CERT="-----BEGIN CERTIFICATE-----
Your SP Certificate
-----END CERTIFICATE-----"
SAML_SP_PRIVATE_KEY="-----BEGIN PRIVATE KEY-----
Your SP Private Key
-----END PRIVATE KEY-----"

# Database Configuration
DATABASE_URL="mysql://user:password@127.0.0.1:3306/isms_db?serverVersion=8.0&charset=utf8mb4"
```

### 2. Azure AD OAuth2 App registrieren

#### In Azure Portal:

1. Navigieren Sie zu **Azure Active Directory** > **App registrations** > **New registration**
2. Name: `Little ISMS Helper`
3. Supported account types: Wählen Sie entsprechend Ihrer Organisation
4. Redirect URI:
   - Type: Web
   - URI: `https://your-domain.com/oauth/azure/check`
5. Klicken Sie auf **Register**

#### Konfiguration:

1. Notieren Sie die **Application (client) ID** → `AZURE_CLIENT_ID`
2. Notieren Sie die **Directory (tenant) ID** → `AZURE_TENANT_ID`
3. Gehen Sie zu **Certificates & secrets**:
   - Klicken Sie auf **New client secret**
   - Beschreibung: `ISMS Helper OAuth`
   - Expiry: 24 months
   - Notieren Sie den **Value** → `AZURE_CLIENT_SECRET`
4. Gehen Sie zu **API permissions**:
   - **Add permission** > **Microsoft Graph** > **Delegated permissions**
   - Fügen Sie hinzu: `User.Read`, `email`, `openid`, `profile`
   - Klicken Sie auf **Grant admin consent**

### 3. Azure AD SAML App registrieren

> Statt der `SAML_*`-Variablen können Sie SAML als Super-Admin unter **Administration > Single Sign-On > SAML-Anmeldung** einrichten (Metadaten einfügen, Dienstzertifikat erzeugen, einschalten). Eine dort gespeicherte Einrichtung hat Vorrang vor den Variablen.

#### In Azure Portal:

1. Navigieren Sie zu **Enterprise applications** > **New application** > **Create your own application**
2. Name: `Little ISMS Helper SAML`
3. Wählen Sie **Integrate any other application you don't find in the gallery (Non-gallery)**
4. Klicken Sie auf **Create**

#### SAML Konfiguration:

1. Gehen Sie zu **Single sign-on** > Wählen Sie **SAML**
2. **Basic SAML Configuration**:
   - Identifier (Entity ID): `https://your-domain.com/saml/metadata`
   - Reply URL (ACS): `https://your-domain.com/saml/acs`
   - Sign on URL: `https://your-domain.com/saml/login`
3. **Attributes & Claims**:
   - Standard Claims werden automatisch konfiguriert
   - Stellen Sie sicher, dass folgende Claims vorhanden sind:
     - `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress`
     - `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname`
     - `http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname`
     - `http://schemas.microsoft.com/identity/claims/objectidentifier`
     - `http://schemas.microsoft.com/identity/claims/tenantid`
4. **SAML Certificates**:
   - Download **Certificate (Base64)** → Inhalt in `SAML_IDP_CERT`
   - Notieren Sie **Login URL** → `SAML_IDP_SSO_URL`
   - Notieren Sie **Azure AD Identifier** → `SAML_IDP_ENTITY_ID`
5. Generieren Sie SP Zertifikat und Schlüssel:
   ```bash
   openssl req -new -x509 -days 3652 -nodes -out sp.crt -keyout sp.key
   ```
   - Inhalt von `sp.crt` → `SAML_SP_CERT`
   - Inhalt von `sp.key` → `SAML_SP_PRIVATE_KEY`

### 4. Datenbank einrichten

```bash
# Migration ausführen
php bin/console doctrine:migrations:migrate

# Berechtigungen und Rollen initialisieren
php bin/console app:setup-permissions

# Admin-Benutzer erstellen (der erste so angelegte Benutzer wird ROLE_SUPER_ADMIN)
php bin/console app:setup-permissions --admin-email=admin@example.com --admin-password='<starkes Passwort>'
```

### 5. Berechtigungen zurücksetzen (optional)

```bash
php bin/console app:setup-permissions --reset
```

**WARNUNG**: Dies löscht alle bestehenden Berechtigungen und Rollen (der Befehl fragt vorher nach)! Vorher ein Backup ziehen ([DISASTER_RECOVERY.md](../operations/DISASTER_RECOVERY.md)).

## Verwendung

### Login-Seiten

- **Haupt-Login**: `/login` - Bietet alle Authentifizierungsmethoden
- **Azure OAuth**: `/oauth/azure/connect` - Direkter OAuth-Login
- **Azure SAML**: `/saml/login` - Direkter SAML-Login
- **SAML Metadata**: `/saml/metadata` - SP Metadata für Azure AD Konfiguration

### Benutzerverwaltung

Admin-Benutzer können auf die Benutzerverwaltung unter `/admin/users` zugreifen:

- Benutzer anzeigen, erstellen, bearbeiten und löschen
- Rollen und Berechtigungen zuweisen
- Benutzer aktivieren/deaktivieren
- Benutzerstatistiken einsehen

Zugang ohne Passwort-Weitergabe: Legt ein Administrator ein Konto ohne Passwort an, bekommt die Person per E-Mail einen
Link zum Festlegen (7 Tage, einmal benutzbar); auf der Benutzerseite sendet „Einladung senden“ einen neuen. Die
Anmeldeseite bietet „Passwort vergessen?“ (Link 2 Stunden gültig). Konten mit externer Anmeldung (Azure, OIDC, SAML)
bekommen nie einen Link. Voraussetzung ist ein funktionierender Mail-Versand (`MAILER_DSN`). Tippt ein Administrator das
Passwort selbst ein (neues Konto, fremdes Konto bearbeiten, CSV-Import), gilt es nur vorläufig: Nach der Anmeldung kommt
die Person nur auf „Profil bearbeiten“, bis sie ein eigenes gesetzt hat. Jedes neue Passwort beendet
alle API-Token des Kontos. Für externe Auditoren gibt es in der Benutzerbearbeitung „Zugang befristet bis“: ab dann ist
keine Anmeldung mehr möglich, offene Sitzungen und API/MCP-Zugang enden mit. Ein Sicherheitsschlüssel (WebAuthn) ist
kein Anmeldeweg; zweiter Faktor ist die Authenticator-App (TOTP) mit Backup-Codes.

### Rollenverwaltung

Admin-Benutzer können die Rollenverwaltung unter `/admin/roles` einsehen.
Rollen und ihre Berechtigungen gelten instanzweit für alle Organisationen;
erstellen, bearbeiten und löschen darf sie deshalb nur `ROLE_SUPER_ADMIN`
(Organisations-Admins sehen die Rollen nur lesend):

- Rollen anzeigen (Admin), erstellen, bearbeiten und löschen (nur Super-Admin)
- Berechtigungen zu Rollen zuweisen
- System-Rollen anzeigen (können nicht gelöscht werden)

### Vordefinierte Rollen

#### ROLE_USER
- **Beschreibung**: Basis-Benutzerrolle mit Nur-Lese-Zugriff
- **Berechtigungen**:
  - Risiken, Assets, Vorfälle, Controls anzeigen
  - Audits und Compliance-Daten anzeigen
  - Berichte anzeigen

#### ROLE_AUDITOR
- **Beschreibung**: Interner Auditor
- **Berechtigungen**:
  - Alle ROLE_USER Berechtigungen
  - Audits erstellen und bearbeiten
  - Berichte erstellen

#### ROLE_MANAGER
- **Beschreibung**: ISMS Manager
- **Berechtigungen**:
  - Alle ROLE_AUDITOR Berechtigungen
  - Risiken erstellen, bearbeiten und genehmigen
  - Assets erstellen und bearbeiten
  - Vorfälle erstellen, bearbeiten und genehmigen
  - Controls erstellen und bearbeiten
  - Compliance-Daten bearbeiten
  - Berichte exportieren

#### ROLE_ADMIN
- **Beschreibung**: Administrator der eigenen Organisation und ihrer Töchter
- **Berechtigungen**: Alle Berechtigungen dieses Bereichs. ROLE_ADMIN erbt weder die Leitung (`ROLE_TOP_MGMT`) noch die
  Datenschutzbeauftragte (`ROLE_DPO`); beide werden den zuständigen Personen eigens zugewiesen

#### ROLE_SUPER_ADMIN
- **Beschreibung**: Super-Administrator
- **Berechtigungen**:
  - Alle ROLE_ADMIN Berechtigungen
  - Benutzer impersonieren (switch_user)

## Berechtigungskategorien

### User (Benutzer)
- `user.view`, `user.view_all`, `user.create`, `user.edit`, `user.delete`
- `user.manage_roles`, `user.manage_permissions`

### Role (Rollen)
- `role.view`, `role.create`, `role.edit`, `role.delete`

### Risk (Risiken)
- `risk.view`, `risk.create`, `risk.edit`, `risk.delete`, `risk.approve`, `risk.export`

### Asset (Assets)
- `asset.view`, `asset.create`, `asset.edit`, `asset.delete`, `asset.export`

### Incident (Vorfälle)
- `incident.view`, `incident.create`, `incident.edit`, `incident.delete`, `incident.approve`

### Control (Controls)
- `control.view`, `control.create`, `control.edit`, `control.delete`

### Audit (Audits)
- `audit.view`, `audit.create`, `audit.edit`, `audit.delete`, `audit.approve`

### Compliance
- `compliance.view`, `compliance.edit`, `compliance.export`

### Report (Berichte)
- `report.view`, `report.create`, `report.export`

> **Hinweis**: Das System verfügt über rund 75 Berechtigungen in vielen weiteren Kategorien (z.B. supplier, document, workflow, training, bcm, dpia, change_request u.v.m.). Die obige Liste zeigt nur die wichtigsten Kernkategorien.

## Programmierung mit Berechtigungen

### In Controllern

```php
// Berechtigungsprüfung mit Attribut
#[IsGranted('ROLE_ADMIN')]
class AdminController extends AbstractController
{
    // ...
}

// Einzelne Berechtigungsprüfung (bevorzugt als Attribut)
#[IsGranted('risk.edit', subject: 'risk')]
public function someAction(Risk $risk): Response
{
    // ...
}

// Manuelle Prüfung
if ($this->isGranted('risk.delete', $risk)) {
    // Benutzer kann Risiko löschen
}
```

### In Twig-Templates

```twig
{% if is_granted('ROLE_ADMIN') %}
    <a href="{{ path('admin_panel') }}">Admin-Bereich</a>
{% endif %}

{% if is_granted('risk.edit', risk) %}
    <a href="{{ path('risk_edit', {id: risk.id}) }}">Bearbeiten</a>
{% endif %}
```

### Eigene Security Voters erstellen

```php
namespace App\Security\Voter;

use App\Entity\Risk;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class RiskVoter extends Voter
{
    public const EDIT = 'risk.edit';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::EDIT && $subject instanceof Risk;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        /** @var Risk $risk */
        $risk = $subject;

        // Benutzer mit der Berechtigung können bearbeiten
        return $user->hasPermission(self::EDIT);
    }
}
```

## Benutzerimpersonierung

Super-Admins können andere Benutzer impersonieren:

```
# Als anderer Benutzer anmelden
https://your-domain.com/?_switch_user=user@example.com

# Zurück zum Original-Benutzer wechseln
https://your-domain.com/?_switch_user=_exit
```

## Sicherheitshinweise

1. **Passwörter**: Verwenden Sie starke Passwörter für lokale Benutzer
2. **Azure Secrets**: Bewahren Sie Azure Client Secrets sicher auf (verwenden Sie `.env.local`, nicht `.env`)
3. **SAML Zertifikate**: Schützen Sie SP Private Keys
4. **HTTPS**: Verwenden Sie immer HTTPS in Produktion
5. **CSRF**: CSRF-Schutz ist standardmäßig aktiviert
6. **Remember Me**: Remember-Me-Cookies verwenden einen sicheren Secret
7. **Sitzungsverwaltung**: Symfony verwaltet Sitzungen sicher

## SSO-Härtung (S9, 2026-11)

Alle SSO-Wege prüfen die Angaben des Identity Providers über eine Regel
(`App\Service\Sso\SsoClaimPolicy`, Vertragstest `tests/Security/Sso/SsoClaimContractTest`, Gate 93):

| Weg | Prüfung |
|---|---|
| OIDC (Anbieter unter Admin > SSO) | ID-Token Pflicht; Issuer muss eingetragen sein (sonst aus der Discovery, sonst Abbruch); `exp` Pflicht; Audience = Client-ID; `nonce` aus der Anmeldung; UserInfo ergänzt nur, ändert weder `sub` noch Claims aus dem Token |
| Azure OAuth (env) | `tid` muss `AZURE_TENANT_ID` oder einer aus `AZURE_ALLOWED_TENANT_IDS` sein |
| Azure SAML (env) | nur Antworten auf eine Anfrage dieser Installation (InResponseTo, 10 Minuten, einmal), jede Assertion einmal; Entity-ID, ACS und Zieladresse aus `DEFAULT_URI`; `tenantid` (falls gesendet) wie bei OAuth |
| alle | ein bestehendes lokales Konto wird nur mit **verifizierter** E-Mail verknüpft (`email_verified`, Entra: optionaler Claim `xms_edov`); Azure-Verknüpfung zusätzlich nur mit `AZURE_ALLOW_EMAIL_LINKING=true` |

Hinweise für den Betrieb:

- **DEFAULT_URI** muss die öffentliche Adresse tragen (z. B. `https://isms.example.org`), sonst bricht
  SAML mit einem klaren Fehler ab. Die Entity-ID bleibt `<DEFAULT_URI>/saml/metadata`.
- **IdP-initiierte SAML-Anmeldung** (Kachel in „Meine Apps“) wird abgewiesen; die Anmeldung startet
  über den SAML-Knopf der Login-Seite.
- **Mehrere Webserver:** Anfrage- und Assertion-IDs liegen im Anwendungs-Cache (`cache.app`). Hinter
  einem Load-Balancer braucht er einen gemeinsamen Adapter (Redis/Datenbank), sonst schlägt die
  Anmeldung auf dem anderen Server fehl.
- **Entra und Verknüpfung per E-Mail:** In der App-Registrierung unter *Tokenkonfiguration* den
  optionalen Claim `xms_edov` zum ID-Token hinzufügen; ohne ihn verknüpft nur ein bereits gebundenes
  Konto (Objekt-ID) oder ein neues Konto.
- **Lieferanten-Fragebogen:** der öffentliche Link gilt 90 Tage ab Versand.
- **Abmelden** braucht ein CSRF-Token im Link (`logout_path()`); ein nackter Aufruf von `/logout`
  meldet nicht mehr ab.

### Rollen aus SSO (S14)

- Das Claim-zu-Rollen-Mapping (Admin > SSO > Anbieter) ist eine Auswahlliste: nur bekannte,
  nicht privilegierte Rollen bis zur eigenen Rolle. Konzern- und Super-Admin-Rollen kommen nie aus
  Claims, auch nicht über einen globalen Anbieter; sie vergibt der Super-Admin in der Benutzerverwaltung.
  Bestehende Mappings mit einer solchen oder einer frei getippten Rolle werden bei der Anmeldung
  übergangen und auf der Anbieterseite als Warnung gezeigt.
- Bei jeder Anmeldung ändert der Anbieter nur die Rollen, die er selbst vergeben kann (Mapping-, Standard-
  und Fallback-Rolle). Leitung, Persona- und andere Rollen aus der Benutzerverwaltung bleiben erhalten.
- `email_verified` gilt für den Claim `email`. Wird das Konto über einen anderen (gemappten) Claim
  gefunden, verknüpft es nur, wenn dieser dieselbe Adresse trägt.
- SAML: die Anmeldung setzt ein kurzlebiges Cookie `saml_binding` (`SameSite=None; Secure`, 10 Minuten);
  eine Antwort, die in einem anderen Browser ankommt, wird abgewiesen (Login-CSRF). SAML braucht HTTPS.

## Troubleshooting

### OAuth-Fehler

```
Invalid state parameter
```
- Lösung: Löschen Sie Browser-Cookies und versuchen Sie es erneut

### SAML-Fehler

```
SAML authentication failed
```
- Überprüfen Sie SAML_IDP_CERT Konfiguration
- Überprüfen Sie ACS URL in Azure AD
- Aktivieren Sie Debug-Modus: `APP_ENV=dev`

### Berechtigungsfehler

```
Access Denied
```
- Rollen und Berechtigungen des Benutzers unter `/admin/users` und `/admin/roles` prüfen
- Fehlen einer Systemrolle Rechte oder einem Konto der Rechtesatz seiner Rolle: Administration → Daten-Reparatur →
  „Systemrollen prüfen“ (nur Super-Admin)
- Fehlen Standard-Berechtigungen ganz: `php bin/console app:setup-permissions` (ohne `--reset` ergänzt der Befehl nur)

## Support

Bei Problemen oder Fragen:
1. Überprüfen Sie die Logs: `var/log/dev.log` oder `var/log/prod.log`
2. Aktivieren Sie den Debug-Modus: `APP_ENV=dev`
3. Konsultieren Sie die Symfony-Dokumentation: https://symfony.com/doc/current/security.html

## Lizenz

AGPL-3.0-or-later, siehe [LICENSE](../../LICENSE).
