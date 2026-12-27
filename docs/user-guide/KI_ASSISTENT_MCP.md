# KI-Assistent anbinden (MCP)

Little ISMS Helper ist ein **MCP-Server** (Model Context Protocol). Damit fragt dein eigener KI-Assistent
(Claude Desktop, Claude Code oder ein anderer MCP-Client) direkt im ISMS nach: „Was ist heute fällig?“,
„Warum steht A.5.15 bei 40 %?“, „Schreib mir einen Bericht für die Leitung“, „Leg die fünf Risiken aus meinen
Workshop-Notizen an“.

Der Assistent **liest und schreibt mit deinen Rechten**: Datensätze anlegen und ändern geht direkt (mit Token, das
schreiben darf), mit denselben Pflichtfeld-Prüfungen wie im Formular. **Was eine Entscheidung braucht, bleibt bei
Menschen**: Status, Freigaben, Risikoakzeptanz, Leitungsentscheidungen und Übersteuerungen der Erfüllung legt der
Assistent nur als Entwurf in die [Vorschlags-Queue](VORSCHLAEGE.md); eine verantwortliche Person übernimmt oder lehnt ab.

## In drei Schritten verbinden

1. **Freischalten** (einmal je Organisation): Admin-Hub, Gruppe System > **KI-Vorschläge** (`/admin/settings/ai`), Abschnitt
   „KI-Assistent anbinden (MCP)“, Schalter „Assistenten-Zugang für diese Organisation erlauben“ an, Speichern. Ausgeschaltet antwortet der
   Server jedem Token mit 403. Einschalten (auch Schreiben und OAuth) dürfen nur die zugewiesene Datenschutzbeauftragte bzw. der zugewiesene
   Datenschutzbeauftragte und der Super-Admin, weil Daten der Organisation an den Assistenten gehen; Ausschalten darf jeder Admin.
   Der zweite Schalter „Assistent darf Datensätze anlegen und ändern“ ist von Haus aus aus; ohne ihn nur lesen und Entwürfe.
2. **Token anlegen**: *Profil > API-Tokens* (Knopf auf der Profilseite, `/profile/api-tokens`; Suche: „MCP“), Bezeichnung z. B. „Laptop“, aktuelles Passwort (oder Code
   des zweiten Faktors) eingeben, bei Bedarf **„Assistent darf schreiben“** anhaken (nur sichtbar, wenn die Organisation Schreiben
   erlaubt, und nicht für Prüferrollen), Erstellen. Ohne Haken bleibt das Token lesend. Das Token steht nur jetzt im Klartext da; die
   Konfigurationsbeispiele darunter enthalten es bereits. Jedes Token läuft nach höchstens 365 Tagen ab
   (Feld „Gültig (Tage)“ leer = 365); ändern sich deine Rollen oder setzt du ein neues Passwort (auch durch einen Administrator, „Passwort vergessen?“ oder
   Einladung), werden alle deine Tokens widerrufen und du legst neue an.
   Nach einer Anmeldung über „Angemeldet bleiben“ fragt die Seite zuerst nach dem Passwort. Die Spalte „Zugriff“ zeigt je Token „Lesen“ oder
   „Lesen + Schreiben (Assistent)“.
3. **Beispiel kopieren und einfügen** (Knopf „Kopieren“):
   - **Claude Code**: Befehl im Terminal ausführen —
     `claude mcp add --transport http isms https://<dein-host>/mcp --header "Authorization: Bearer <TOKEN>"`
   - **Claude Desktop**: in *Einstellungen > Entwickler > Konfiguration bearbeiten* (`claude_desktop_config.json`)
     den Block `mcpServers.isms` einfügen und Claude Desktop neu starten. Er nutzt `npx mcp-remote` als Brücke und
     braucht Node.js.
   - **Team-Projekt**: `.mcp.json` ohne Token einchecken; jede Person setzt `ISMS_TOKEN` in ihrer Umgebung.

Danach im Assistenten z. B. „Nutze isms: was ist bei mir überfällig?“ oder einen der fertigen Prompts wählen.

### claude.ai (Web, Desktop, Mobil) als Connector

Ohne Token, per Anmeldung an dieser Instanz (OAuth):

1. **Freischalten** (wie oben, durch DSB oder Super-Admin): im selben Abschnitt zusätzlich „Verbindung über claude.ai und andere Apps erlauben (OAuth)“
   (standardmäßig aus; setzt die MCP-Freigabe voraus).
2. **In claude.ai**: *Einstellungen > Connectors > Eigenen Connector hinzufügen*, die Adresse `https://<dein-host>/mcp`
   eintragen. Claude meldet sich selbst an (Registrierung), du landest auf einer Seite dieser Instanz, siehst Name der
   App, **Ziel-Adresse** und die Rechte und stimmst zu. „Auch schreiben“ ist ein eigenes Häkchen, nur wenn die
   Organisation Schreiben erlaubt und deine Rolle nicht rein lesend ist.
3. **Trennen**: *Profil > API-Tokens*, Zeile „… (OAuth)“, „Widerrufen“. Das beendet die ganze Verbindung samt
   Erneuerungs-Token. Schaltet der Admin OAuth aus, hören alle OAuth-Verbindungen der Organisation sofort auf zu gelten;
   von Hand angelegte Tokens bleiben.

Die Verbindung handelt als du in genau deiner Organisation, mit denselben Grenzen wie ein eigenes Token (Status,
Freigaben, Leitung, Risikoakzeptanz bleiben Vorschläge). Das Zugriffs-Token gilt eine Stunde und nur auf `/mcp`, das
Erneuerungs-Token 90 Tage und wird bei jeder Erneuerung ausgetauscht. Eine Verbindung endet spätestens 365 Tage nach der
Zustimmung; ein neues Passwort oder ein geänderter zweiter Faktor beendet sie sofort, dann stimmst du in der App neu zu.

## Was der Assistent kann

| Werkzeug | Antwort | Für wen typisch |
|---|---|---|
| `get_context` | Person, Organisation, Personas, aktive Module, Datensatzarten mit Filtern und ob sie angelegt/geändert werden dürfen, welche Datensatzarten es nur in der App gibt (`only_in_the_app`), ob direkt geschrieben werden darf | alle (zuerst) |
| `my_day` | offene Fristen und Entscheidungen wie in *Mein Tag*, mit Normstelle und Link | alle |
| `compliance_fulfillment` | Erfüllung je Norm, je Anforderung, und „Warum dieser Wert?“ (Controls, Datensatzprüfungen, Mappings, Reifegrad, Audit-Urteil, Übersteuerung mit Begründung, Nachweise) | ISB, Compliance, Auditor |
| `management_kpis` | Kennzahlen der Dashboards mit Ampel nach euren Schwellen | Leitung, CISO |
| `duty_calendar` | wiederkehrende Normpflichten mit nächster Fälligkeit | ISB, BCM, DSB |
| `search` | globale Suche (wie ⌘K) | alle |
| `list_records` / `get_record` | jede Ressource der REST API (Risiken, Controls inkl. SoA, Vorfälle, Assets, Lieferanten, Register, …) mit denselben Rechten, Filtern und Feldern wie `/api` | alle |
| `save_record` | Datensatz anlegen (ohne ID) oder Felder ändern (mit ID) über die Schreib-Operation der REST-Ressource: Risiken, Assets, Controls/SoA-Begründung, Vorfälle, Lieferanten, Schulungen, Standorte, Ziele, … Verknüpfungen als Link (`/api/assets/5`). Fehler kommen als „Feld: Meldung (allowed: …)“ mit den erlaubten Werten. Mit leerem `data` liefert es die schreibbaren Felder mit Typ, Pflicht-Kennzeichen, erlaubten Werten (Auswahl/Enum) und Grenzen (Skalen). Daten als ISO 8601 mit Offset (`2026-10-31T09:00:00+01:00`). Kein Löschen | alle mit Schreibrechten |
| `pending_suggestions` | Vorschläge, über die du entscheidest | alle mit Entscheidungen |
| `draft_options` / `propose_draft` | Entwürfe zu einem Datensatz: Risiko aus Vorfall, Korrekturmaßnahme, SoA-Begründung, Meldetexte, Zusammenfassung für die Leitung, … — und **Statuswechsel** (`record.transition`: Vorfall schließen, Asset reaktivieren oder ausmustern, Dokument archivieren; für jeden Datensatz mit Lebenszyklus). Alles landet in der Vorschlags-Queue | Risk-Manager, ISB, DSB, Manager |

**Neu seit #1205/#1207:** Geschäftsprozesse (mit BIA: RTO/RPO/MTPD, unterstützende Assets, Abhängigkeiten) und
Verarbeitungstätigkeiten (VVT, Art. 30 DSGVO) sind Ressourcen, schreibbar ab Manager wie im Formular
(Status nur lesend; Art.-9-/Art.-10-Angaben der VVT bekommt nur die DSB-Rolle). Dokumente und Richtlinien gibt es
als Metadaten lesend (Kategorie, Status, Version, Verantwortliche, Prüfdatum; nie Datei oder Pfad). Den Text einer
erzeugten Richtlinie (`policyBody`, Markdown) liefert der Einzelabruf eines Dokuments, nicht die Liste; wer das Dokument
in der App sehen darf, darf ihn lesen. Geschrieben wird er nur in der App.

**Was bewusst nicht per Assistent geht:** *Löschen* (Datensätze in einem Endzustand werden archiviert; ein
Statuswechsel zu „archiviert“/„ausgemustert“ ist der Vorschlag `record.transition`, das endgültige Löschen eines
Fehleintrags bleibt in der App, Admin, `DeletionPolicy`); *Dubletten zusammenführen* (Dubletten werden gemeldet,
nie automatisch zusammengeführt, S29); *Organisations-Einstellungen*, *Benachrichtigungskanäle*, *Frameworks
aktivieren* und Dokument-Änderungen (Vorlagen-, Vererbungs- und Veröffentlichungsregeln): Administration der App,
keine Daten, die ein Assistent pflegt. `get_context` führt unter `only_in_the_app` die Datensatzarten aktiver Module
auf, die es noch nicht als Ressource gibt.

Fertige Prompts: **Mein Tag**, **Audit-Bereitschaft** (je Norm), **Bericht für die Leitung**, **Entwurf vorschlagen**.

Entwürfe des Assistenten erscheinen in der Queue mit Herkunft „KI“ und Modell „MCP: <Token-Bezeichnung>“ —
dieselbe Entscheidung, dasselbe Audit-Log wie bei den Entwürfen des eigenen KI-Modells. Der Assistent braucht dafür
**kein** eingeschaltetes KI-Modell der Organisation.

## Rechte, Datenschutz, Nachvollziehbarkeit

- **Besitzer sind Personen**: Verantwortliche sind Verweise auf Personen (`/api/people/7`) bzw. Benutzer, kein Freitext —
  die alten Freitext-Besitzerfelder gibt es nicht mehr.
- **Rechte**: Der Assistent sieht und ändert genau, was die Person des Tokens in der App sieht und ändern darf
  (Rollen, Voter, Organisation, aktive Module). Prüfer- und Leitungsrollen ohne Manager-Rechte bleiben lesend, auch mit
  schreibendem Token; Entwürfe darf anlegen, wer über sie entscheiden darf.
- **Direkt schreiben nur, wo keine Entscheidung nötig ist**: `save_record` braucht drei Dinge — Schalter der
  Organisation, Token mit „Assistent darf schreiben“, keine reine Prüferrolle. Es nutzt die Schreib-Operation der
  REST-Ressource (Rechteprüfung, Pflichtfelder, Organisation beim Anlegen erzwungen) und nur deren Schreibfelder; Status,
  Organisation, IDs und Freigabe-Nachweise (Risikoakzeptanz, Billigung, Genehmigung von Änderungen) sind dort nicht
  schreibbar und werden abgewiesen; ebenso der Umsetzungsstand eines Controls (Status und Prozent, speist die
  Erfüllung — gesetzt im Control-Formular, in der SoA oder im geprüften Massenimport). Globale Kataloge (Normen, Rollen, Vorlagen) schreibt kein Organisations-Token.
  Gelöscht wird nie. Die REST-API selbst bleibt für jedes Token lesend.
- **Gleiche Rechte wie das Formular**: Kontext der Organisation und ISMS-Ziele schreibt nur, wer sie auch
  in der App pflegen darf (ISB, CISO, Admin), Bedrohungsinformationen ab Manager. Felder eines ausgeschalteten Moduls
  (DORA/NIS-2 am Vorfall, FAIR am Risiko, KI-Agent am Asset, …) bietet der Assistent nicht an und nimmt sie nicht
  an. Meldezeitpunkte eines Vorfalls (NIS-2/DORA), Abschluss- und Lösungsdatum sowie Umsetzungs- und
  Genehmigungsnachweise einer Änderung sind nur lesbar: gemeldet wird über „Als gemeldet markieren“ in der App.
  Eine Ressource ohne Schreibgruppe schreibt der Assistent nie. Ob ein Werkzeug schreiben darf, prüft der Server
  zentral vor dem Aufruf.
- **Personendaten (Datenminimierung, DSGVO Art. 5 (1) c, 25)**: Eine Regel für alle Werkzeuge (Listen, Einzelsatz,
  Speichern, Suche, Entwürfe), am Datensatztyp markiert (`#[PersonalDataResource]`). Zutrittslog und Krypto-Operationen
  bekommt der Assistent nie. Personen kommen mit Namen, Firma, Abteilung und Funktion, aber ohne E-Mail, Telefon,
  Ausweisnummer, Notizen und Zutrittszeitraum; die Suche findet eine Person nur über ihren Namen. Lieferanten und interessierte Parteien kommen ohne E-Mail und
  Telefon. Datenpannen,
  Betroffenenanfragen und Einwilligungen gibt es weder als Liste noch in der Suche. All das bekommt nur die Rolle
  Datenschutzbeauftragte(r); alle anderen sehen es in der App. Wie viele Treffer zurückgehalten wurden, sagt die Suche
  nicht. Felder ausgeschalteter Module fehlen auch beim Lesen. `management_kpis` steht wie die Management-Dashboards ab
  der Prüferrolle zur Verfügung.
- **Abgelehnte Entwürfe**: Denselben abgelehnten Entwurf stellt der Assistent nicht noch einmal; nach drei Ablehnungen
  einer Art für einen Datensatz in 30 Tagen schlägt er dort nichts mehr vor. In der App kann die Person jederzeit
  neu anfragen.
- **Was eine Entscheidung braucht**: Werte der Erfüllung, Status und Freigaben bleiben in der App (Übersteuerung mit
  Begründung, Lifecycle, Entscheidungsdialog) bzw. kommen als Entwurf über `propose_draft`. Ein Statuswechsel
  (`record.transition`) wird nur für Übergänge angeboten, die die fragende Person selbst ausführen dürfte und die
  keine zweite Person brauchen (Vier-Augen-Schritte bleiben in der App); angenommen wird er in der Queue von
  einem Manager, der Lebenszyklus prüft Rolle, Begründung und Vier-Augen-Regel noch einmal für diese Person.
- **Uhrzeiten**: Daten, die ein Client mit beliebigem Offset sendet, werden in die Zeitzone des Servers umgerechnet
  gespeichert; die Antwort trägt den Offset des Servers (`+01:00`/`+02:00`), derselbe Zeitpunkt kommt zurück.
- **Datenfluss**: Was der Assistent liest, geht an ihn und seinen Anbieter (bei Claude: Anthropic). Deshalb ist der
  Zugang je Organisation standardmäßig aus; der Admin entscheidet. Personenbezogene Daten werden — anders als beim
  eigenen KI-Modell — nicht ersetzt, denn die Person liest ihre eigenen Daten.
- **Audit-Log**: jeder Werkzeugaufruf als `mcp.read` / `mcp.propose` / `mcp.write`, jeder abgewiesene als
  `mcp.denied` (Werkzeug nicht verfügbar, Schreiben aus, Rolle oder Voter sagt nein), mit Werkzeug, Datensatzart, ID,
  Anzahl, bei Schreibvorgängen den Namen der geänderten Felder, und Token — nie mit Suchtext oder Inhalten. Die
  Änderung selbst (alt → neu) steht wie bei jeder Formular-Änderung im Änderungsprotokoll des Datensatzes.
- **Widerruf**: *Profil > API-Tokens > Widerrufen* wirkt sofort; „Zuletzt benutzt“ zeigt, ob ein Token noch im Einsatz ist.
- **Ein Token ist nur ein Token**: Es gilt nur für `/api` und `/mcp`. Jede Seite der Weboberfläche antwortet einem
  Token mit 401, und es entsteht nie eine Browser-Sitzung (kein Cookie, das später ohne Token weiterarbeitet). Schreiben
  geht mit einem Token nur über `save_record` in `/mcp`; die REST-API und alle anderen Pfade bleiben lesend (405).
- **Deaktivierte Personen**: Wird ein Konto deaktiviert, sind alle seine Tokens sofort widerrufen; auch nach dem
  Reaktivieren bleiben sie tot, die Person legt neue an. Eine offene Browser-Sitzung endet beim nächsten Klick, jeder
  neue Login (Formular, SSO, „Angemeldet bleiben“) wird abgewiesen.
- **Grenzen**: 100 Anfragen pro Minute je Token (eine JSON-RPC-Batch zählt jede Nachricht, höchstens 20 je Batch).
  Nach 20 fehlgeschlagenen Token-Versuchen von einer Adresse in 10 Minuten antwortet der Server mit 429.
  Prüferrollen bekommen kein schreibendes Token, der Haken „Assistent darf schreiben“ fehlt bei ihnen.

## Nachweise von Systemen und Skripten anliefern

Ein Skript oder ein angebundenes System kann Nachweise zu einer Maßnahme anliefern, ohne dass jemand sie tippt. Je Anforderung statt je Maßnahme: `"resource": "ComplianceRequirementFulfillment"` und als `id` die `fulfillment_id`, die `compliance_fulfillment` je Anforderung nennt (nur mit dem Modul Compliance). Der Nachweis liegt dann an der Erfüllungszeile; eine angenommene Abweichung steht sofort in „Mein Tag“ bei den Zuständigen (bis eine neuere Aussage derselben Quelle sie ersetzt), ändert aber nie den Erfüllungsgrad. Voraussetzung:
MCP mit Schreiben ist für die Organisation eingeschaltet, das Zugriffstoken gehört einem Konto mit Schreibrecht und einer
Entscheidungsrolle (ISB, CISO) oder der verantwortlichen Person der Maßnahme. Die Anlieferung ist nur ein Vorschlag:

```bash
curl -s https://<host>/mcp -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" -d '{
  "jsonrpc": "2.0", "id": 1, "method": "tools/call",
  "params": {"name": "propose_draft", "arguments": {
    "kind": "evidence.offer", "resource": "Control", "id": 42,
    "data": {"source": "Identity provider", "summary": "MFA ist für 98 % der Konten erzwungen.",
             "observed_at": "2026-12-01", "result": "ok", "reference": "https://example.org/bericht/2026-12"}}}}'
```

`result` ist `ok` (Maßnahme wirkt wie beschrieben), `deviation` (Abweichung) oder `info`. `observed_at` liegt nicht in der Zukunft und
ist höchstens 13 Monate alt; `reference` ist optional und beginnt mit `https://`. Keine Namen oder Kontolisten senden, nur Zahlen und
Quoten. Die Antwort nennt die Vorschlags-Nummer. Wer die Maßnahme verantwortet oder ISB/CISO ist, sieht den Vorschlag unter
„Vorschläge“ und in „Mein Tag“ und nimmt ihn an (einzeln oder mehrere zugleich) oder lehnt ihn ab; erst die Annahme legt die Aussage
als Nachweis an der Maßnahme ab. Umsetzungsstand, Wirksamkeit und Erfüllung ändern sich dadurch nie. Dieselbe Aussage zweimal
senden ist unschädlich; eine neuere Aussage derselben Quelle ersetzt deren noch offenen Vorschlag, Aussagen anderer Quellen bleiben. Eine angenommene Aussage gilt 13 Monate: danach erscheint sie in „Mein Tag“ bei den Verantwortlichen (30 Tage vorher), bis eine neuere Aussage derselben Quelle angenommen ist oder der Nachweis archiviert wird (System außer Betrieb). Bleibt die monatliche Lieferung aus, fällt das so auf.

Ein Abruf direkt aus Microsoft Entra ID (Admin-Hub, System > **Microsoft Entra ID**, `/admin/settings/entra`, bis zur Einrichtung aus) legt dieselben Nachweis-Vorschläge an, ohne dass ein Skript liefert; Einzelheiten in [SUGGESTION_QUEUE.md](../features/SUGGESTION_QUEUE.md).

## Betreiber-Hinweis

- Nichts zu installieren, kein Worker, keine Kommandozeile: `/mcp` ist eine normale Route der App (Streamable HTTP
  ohne Sitzung, jede Anfrage einzeln) und läuft auch auf Shared Hosting.
- Hinter Proxy/CDN muss `Authorization` durchgereicht werden (bei Apache ggf. `CGIPassAuth On` bzw.
  `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1`, wie für die REST API). `SYMFONY_TRUSTED_PROXIES` setzen, damit
  die Links in den Antworten den öffentlichen Host tragen.
- Das Sitzungs-Cookie heißt `isms_session`. Ein Skript, das mit Token Seiten der Weboberfläche aufruft, bekommt 401
  und muss die REST-API nutzen.
- Migration `Version20261108120000_ApiTokenCanWrite` (Spalte `can_write` an `api_tokens`) über `/quick-fix` anwenden;
  bestehende Tokens bleiben lesend.
- claude.ai-Connector (OAuth): `DEFAULT_URI` muss die öffentliche https-Adresse sein (die Entdeckungs-Dokumente nennen
  sie), die Instanz muss aus dem Netz erreichbar sein (Anthropic ruft aus `160.79.104.0/21`; eine Web Application Firewall
  davor darf `/.well-known/oauth-*`, `/oauth/register` und `/oauth/token` nicht blocken). Apps dürfen sich nur mit
  der Rücksprung-Adresse `https://claude.ai/api/mcp/auth_callback` (ebenso `claude.com`) oder Loopback registrieren; weitere Hosts (kommagetrennt) über die
  Umgebungsvariable `OAUTH_ALLOWED_REDIRECT_HOSTS`.
- Migration `Version20261203150000_OAuthConnector` (zwei Tabellen, Spalten an `api_tokens`) über `/quick-fix`.

## Technik (für Entwickler)

- Endpoint `App\Controller\McpController` (`POST /mcp`, GET/DELETE → 405), Protokoll `App\Mcp\McpServer`
  (JSON-RPC 2.0; Methoden `initialize`, `ping`, `tools/*`, `prompts/*`; Versionen 2025-11-25 … 2024-11-05).
  Nur Bearer-Tokens (`ApiTokenAuthenticator` setzt `_api_token`), Session-Cookies werden abgewiesen, `Origin` wird geprüft.
- Tokens laufen in der eigenen zustandslosen Firewall `api_token` (security.yaml, Matcher
  `App\Security\Token\ApiTokenRequest`: jede Anfrage mit Bearer-Header). Der Authenticator nimmt Tokens nur auf
  `/api` und `/mcp` an und prüft, dass Token- und Personen-Organisation gleich sind; `App\Security\UserChecker` weist
  deaktivierte Personen in beiden Firewalls ab. `ApiTokenSessionSubscriber` gibt Token-Anfragen eine Sitzung nur im
  Speicher (`RequestScopedSession`), `SecurityEventSubscriber` schreibt für Tokens keinen Login-Eintrag.
  `DeactivatedUserSubscriber` beendet offene Sitzungen deaktivierter Personen, `RevokeApiTokensOnDeactivationListener`
  widerruft ihre Tokens. Tests: `tests/Security/ApiTokenBoundaryTest.php`.
- OAuth (`App\Controller\OAuthController`, Logik in `App\Service\OAuth\OAuthServer`, Redirect-Regel in
  `RedirectUriPolicy`): Entdeckungs-Dokumente RFC 9728 / RFC 8414, Registrierung RFC 7591 (anonym, je IP 10 pro Stunde,
  IPv6 je /64, höchstens 500 unbenutzte Clients — neue verdrängen die ältesten —, unbenutzte nach einer Stunde gelöscht), Autorisierung mit Zustimmungsseite
  (Voll-Login, CSRF, Ziel-Host sichtbar, CSP `form-action` nur für diese Seite um den Ziel-Ursprung erweitert), Token
  mit PKCE S256. Der Autorisierungs-Code (nur Hash, 60 s) wird atomar einmal eingelöst; Wiederverwendung widerruft alle
  Tokens des Grants. Das Ergebnis ist ein gewöhnliches `ApiToken` (`oauthClient`, `grantId`, Refresh nur als Hash,
  Rotation mit Wiederverwendungs-Erkennung); `ApiTokenAuthenticator` lässt es nur auf `/mcp` zu, `McpController` prüft den
  OAuth-Schalter der Organisation. Kein zweiter Rechtepfad. Tests: `tests/Security/OAuthFlowTest.php`,
  `tests/Service/OAuth/RedirectUriPolicyTest.php`.
- Werkzeuge: `src/Mcp/Tool/*` (Tag `app.mcp_tool`). Ein neues Werkzeug nur, wenn kein generisches passt —
  neue REST-Ressourcen, Fristenquellen und Vorschlagsarten erscheinen ohne Code hier.
- `App\Mcp\ApiResourceGateway` liest die Ressourcen aus den API-Platform-Metadaten und führt deren Get/GetCollection als
  Sub-Request aus (security, Groups, Filter, Organisationsfilter); das Modul-Gate der Ressourcenklasse prüft das Gateway selbst.
- Schreiben: `ApiResourceGateway::write()` führt Post (anlegen) bzw. Patch oder Put mit `standard_put: false` (ändern)
  als Sub-Request aus; nur Klassen mit `getTenant()/setTenant()`, nur Felder der Schreib-Gruppe, nie `status`/`tenant`/
  `id`. Ob geschrieben werden darf, entscheidet `App\Mcp\McpWriteAccess` (Schalter, `ApiToken::canWrite()`,
  `ReadOnlyRoleSubscriber::isReadOnlyUser()`); `ReadOnlyRoleSubscriber` prüft `_api_`-Routen auch in Sub-Requests.
  Eine neue Schreib-Operation einer REST-Ressource ist ohne Code hier über `save_record` schreibbar.
- Entwürfe: `RecordDrafts::kindsFor($record, byAssistant: true)` + `AbstractAiKind::assistantBrief()` /
  `draftFromAssistant()` — dieselbe Instruktion und dieselbe Abbildung wie beim eigenen Modell.
- Opt-in: `App\Mcp\McpSettings` (`Tenant.settings['mcp']`, Schlüssel `enabled`, `write`). Texte: Domain `mcp`.
