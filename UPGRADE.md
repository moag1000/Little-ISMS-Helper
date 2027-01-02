# Upgrade-Hinweise für Betreiber

Was Betreiber bei einem Update tun müssen und was sich für Anwender spürbar ändert.
Die vollständige Liste der Änderungen steht in [CHANGELOG.md](CHANGELOG.md); hier steht nur, was
eine Handlung verlangt oder Verhalten bricht.

## Ablauf bei jedem Update

1. Backup ziehen (Admin > Backup oder `app:backup:create`), siehe
   [Disaster Recovery](docs/operations/DISASTER_RECOVERY.md).
2. Code bzw. Image aktualisieren ([Plesk](docs/deployment/DEPLOYMENT_PLESK.md),
   [Docker](docs/deployment/DOCKER_PRODUCTION.md)).
3. `/quick-fix` öffnen, als Super-Admin anmelden (oder den Quick-Fix-Link mit Token aus Admin > Quick-Fix
   benutzen) → „Ausstehende Migrationen anwenden“ ([Quick-Fix](docs/user-guide/QUICK_FIX.md)).
   Alle Migrationen sind wiederholbar: Bricht eine ab, den Knopf erneut drücken.
4. Die Punkte des Abschnitts zur neuen Version abarbeiten (5.x oben, 4.x darunter; von 3.16.1 beide).

## Upgrade auf 5.x (von 4.x)

Gilt für Instanzen, die von 4.x (4.0.0 bis 4.3.0) auf 5.0.0 und 5.1.0 wechseln; in einem Zug. Wer von 3.16.1 oder älter kommt, liest
zusätzlich den Abschnitt „Upgrade auf 4.x“ darunter. Die Einträge folgen derselben Reihenfolge: vor dem Deploy, Überblick,
direkt nach dem Update, geändertes Verhalten. Alle Migrationen laufen über `/quick-fix` oder automatisch nach dem Deploy.

### Vor dem Update (5.x)

- **PHP 8.5 ist seit 5.0.0 Pflicht (bisher 8.4).** Vor dem Deploy die PHP-Version der Domain **und** der Cron-Aufgaben auf
  8.5 oder 8.6 stellen (Plesk: Domain > PHP-Einstellungen; Cron: Pfad zu `php` anpassen). Mit PHP 8.4 startet die
  Anwendung nicht. Docker: nichts zu tun, das Image läuft auf PHP 8.6.
- **Eigenes Rollout-Skript (Worker stoppen, Checkout, Composer, Migrationen, Cache, Worker starten):** Der erste
  Seitenaufruf nach einem Deploy startet den automatischen Update-Lauf jetzt erst, wenn sich zehn Minuten lang keine
  Rollout-Datei mehr geändert hat (Checkout, `composer.lock`, `vendor/composer/installed.json`, `migrations/`); vorher
  konnte er mitten im Rollout mit gemischtem Stand migrieren und scheitern. Wer sicher gehen will, setzt in `.env.local`
  `POST_UPDATE_ON_REQUEST=0` und lässt das Skript `php bin/console app:update:run` statt `doctrine:migrations:migrate`
  aufrufen (Snapshot und Schema-Abgleich inklusive, Sperre `var/post-update.lock` gemeinsam mit dem Scheduler). Der
  Scheduler und „Update-Schritte jetzt ausführen“ unter `/quick-fix` bleiben unberührt; Näheres in
  [DEPLOYMENT_PLESK.md](docs/deployment/DEPLOYMENT_PLESK.md).
- **App-Icons liegen unter `/app-icons/` (bisher `/icons/`).** Apache bringt auf Debian/Ubuntu einen Alias `/icons/` auf
  sein eigenes Verzeichnis mit, der den Ordner der Anwendung verdeckte: Die Icons aus Manifest, Startbildschirm und
  Push-Meldungen lieferten dort 404. Wer in einer Webserver-Regel, im Proxy-Cache oder in einer CSP den Pfad `/icons/`
  eigens behandelt, ändert ihn auf `/app-icons/`. Der Service-Worker-Cache erneuert sich selbst.

### Überblick und Automatik (5.x)

**Zugangsänderungen mit Nachweis (S45, ohne Migration).** Ein neues Passwort im Profil (und bei der eigenen Bearbeitung unter
Benutzerverwaltung) verlangt das **aktuelle Passwort** oder einen **Code des zweiten Faktors** (Authenticator- oder Backup-Code);
ebenso „MFA-Token deaktivieren“, „löschen“ und „Backup-Codes neu erzeugen“ im Profil. Eine gestohlene Sitzung kann das Konto
dadurch nicht mehr übernehmen. Konten, die sich nur per SSO anmelden und weder lokales Passwort noch zweiten Faktor haben,
können ihr Passwort/ihren Faktor nicht selbst setzen (Administrator oder Anmeldedienst). Administratoren setzen weiter Passwörter
anderer Personen; der eigene zweite Faktor wird nicht mehr über „Administration > MFA“ zurückgesetzt, sondern im Profil. Fehlversuche
sind je Person gedrosselt (5 je 15 Minuten, gemeinsam mit der erneuten Anmeldung) und stehen als `credential_step_up_failed` im
Audit-Log; neu: Audit-Eintrag `password_changed`. Andere Sitzungen enden mit dem neuen Passwort (Sitzung trägt den alten Hash),
Remember-me-Cookies und OAuth-Verbindungen ebenfalls. Kein Betreiberhandgriff nötig.
Nachtrag zu S45: „Sitzung beenden“ (Administration, Sitzungsgrenze) meldet jetzt wirklich ab und löscht dabei das Remember-me-Cookie;
bisher meldete das Cookie die Person beim nächsten Aufruf neu an. **Neue API-Tokens und MCP-Tokens** (Profil > API-Tokens) werden nur
noch mit aktuellem Passwort oder Faktor-Code ausgestellt (CI-Skripte, die Tokens per Formular-POST anlegen, brauchen das Feld
`current_password`). Von Hand angelegte Tokens bleiben bei Passwortwechsel bestehen (höchstens 365 Tage, einzeln widerrufbar, bewusst
unverändert). Der MFA-Reset durch SUPER_ADMIN (Benutzerverwaltung) und der auf der MFA-Admin-Seite laufen über denselben Schreibweg
und stehen mit Administrator und Person im Audit-Log (`mfa_token_deleted`); den eigenen Faktor setzt niemand dort zurück.

### Direkt nach dem Update (5.x)

- **BSI 200-3: „Unerheblich“ je Gefährdung und Objekt.** Neues Register „Unerhebliche Gefährdungen“ (nur mit dem Modul BSI-Grundschutz): Auf der Objektseite der Gefährdungen hält „Als unerheblich festhalten“ die Entscheidung mit Begründung und Wiedervorlage (12 Monate) fest. Vorhandene Risiken und Bewertungen bleiben unberührt. Betreiber: keine Aktion, keine Migration.
- **Stellvertretungen zählen jetzt auch bei Behandlungsplan, Wirksamkeitsprüfung, Abweichungskorrektur und Management-Review-Nachverfolgung.** Hat eine Person dort kein aktives Konto, sehen die eingetragenen Stellvertreter die Frist in „Mein Tag“ und in den Erinnerungen (wie bei Risiken und Maßnahmen). Ein Stellvertreter mit reiner Leserolle bekommt sie zusammen mit den Rollen, die handeln dürfen. Betreiber: keine Aktion.
- **Neuer Katalog BSI Risikomanagement (optional).** 41 Anforderungen des BSI zum Risikomanagement (Rahmenwerk, Beurteilung, Behandlung,
  Überwachung), unter Admin > Compliance > Frameworks ladbar. Ohne Klick ändert sich nichts.
- **Neuer Katalog BSI AIC4 (optional).** Wer Cloud-Dienste mit maschinellem Lernen betreibt und nach AIC4 geprüft werden will,
  lädt ihn unter Admin > Compliance > Frameworks (41 Kriterien, Ausgabe Januar 2021, mit den C5:2020-Verweisen des BSI). Ohne
  Klick ändert sich nichts. Ein C5-Bericht für den KI-Dienst ist laut AIC4 (PC-01) Voraussetzung.
- **Audit-Log-Schlüssel (S46): nichts Pflichtiges.** Ohne `APP_AUDIT_HMAC_KEY` leitet die Anwendung den Schlüssel aus
  `APP_SECRET` ab, das Audit-Log wird also auf jeder Instanz signiert und geprüft. Ein eigener Schlüssel
  (mindestens 32 zufällige Zeichen in `.env.local`, danach nie ändern) ist besser, weil `APP_SECRET` sonst bei einer Rotation
  alle Signaturen ungültig macht; ein Wechsel des Schlüssels braucht `app:audit-log:resign --accept-breaks`. Die Migration
  `Version20261224230000_AuditLogChainId` (Quick-Fix, wiederholbar) ordnet jeden Eintrag seiner Organisation zu; neue
  Einträge sind strenge Kettenglieder, ältere bleiben „nur Verkettung prüfbar“. Die Kettenprüfung läuft jede Nacht um
  03:20 von selbst; ein Bruch erscheint als Hinweis oben für die Admins der betroffenen Organisation (Super-Admin: jede
  Kette).
- **Audit-Log: Einträge nach dem Speichern (S50): nichts zu tun.** Die automatischen Einträge einer Änderung werden erst nach dem Speichern gebündelt geschrieben (eine Transaktion, eine Kettensperre). Vorher schrieb jede Zeile mitten im Speichern einzeln; bei Freigabe einer Richtlinie mit Bestätigung für Hunderte Personen wuchs die Zeit quadratisch und endete in einem Serverfehler (800 Personen: 50 Sekunden, jetzt etwa eine). Inhalt und Kette der Einträge sind unverändert.
- **Audit-Log: IP und Browserkennung (S46): nichts zu tun.** Beides bleibt wie bisher vollständig im Eintrag. Wer weniger speichern will, setzt je Organisation den Haken „IP-Adresse im Audit-Log kürzen, Browserkennung weglassen“ (Organisationseinstellungen › Standards); er gilt nur für neue Einträge, alte Zeilen und die Signaturkette bleiben unverändert.
- **Neu, aus: Abruf von Nachweisen aus Microsoft Entra ID (MFA, bedingter Zugriff, Globale Administratoren).** Ohne Einrichtung ändert sich nichts. Wer ihn will, legt in Entra
  eine App-Registrierung mit der Anwendungsberechtigung `AuditLog.Read.All` an (nur lesend, Administratorzustimmung) und trägt
  unter Admin > Microsoft Entra ID Verzeichnis-ID, Anwendungs-ID, Clientgeheimnis und je Aussage die zugehörige Maßnahme ein
  (MFA-Registrierung: `AuditLog.Read.All`; bedingter Zugriff: `Policy.Read.All` (Lizenz Entra ID P1; Sicherheitsstandards ohne Lizenz); Zahl der Globalen Administratoren:
  `RoleManagement.Read.Directory`; nur die Berechtigungen für Aussagen, die ausgefüllt sind). Der Scheduler
  holt dann am 1. jedes Monats die Zahlen und legt sie als Nachweis-Vorschlag in die Vorschlagsliste; eine Person nimmt ihn an.
  Das Geheimnis wird mit dem Anwendungsschlüssel verschlüsselt (`APP_SECRET` nie ändern, sonst neu eintragen). Der Server braucht
  ausgehend HTTPS zu `login.microsoftonline.com` und `graph.microsoft.com`.

- **BSI Grundschutz++ (neuer Stand, nichts zu tun).** Wer den Katalog geladen hat: Der automatische Schritt nach dem Update
  liest den Stand vom 18.12.2026 (1014 statt 1000 Anforderungen) und die amtlichen Zuordnungen neu ein. Das BSI hat 72
  Anforderungen umnummeriert; jede Zeile bleibt bei ihrer Anforderung und trägt nur die neue Kennung, Erfüllungsstände
  bleiben. Zuordnungen, die das BSI ersetzt hat, werden stillgelegt. Zehn bisher bestätigte abgeleitete Zuordnungen
  (NIS-2, C5:2026, DORA) zählen nicht mehr, bis sie neu geprüft sind; die Hinweise zu ihnen bleiben sichtbar.

### Geändertes Verhalten (5.x)

- **Kryptoinventar, CBOM-Import (#1832):** Ein Zertifikat aus einer CBOM wird zum Ablaufdatum (`notValidAfter`) zur Prüfung vorgelegt, wenn das vor der üblichen Prüffrist liegt. Jeder neue Eintrag nennt in der Beschreibung Produkt, Version, Anbieter und Dateiname. Verfahren, auf die ein Zertifikat, ein Schlüssel oder ein Protokoll verweist, stehen dort im Feld Verfahren und werden nicht mehr als eigene Einträge angelegt; die Zahl der klassischen Verfahren auf der Übersicht sinkt bei neuen Einlesungen entsprechend. Bereits angelegte Einträge bleiben unverändert.
- **Prozentwerte und Tage (#1831):** Prozentwerte in Übersetzungstexten und Vorlagen erscheinen in der Schreibweise der Seite („65,4 %“), ganze Tageswerte ohne Komma („0 Tage“). Keine Aktion nötig.

- **NIS-2 (d),(e) → C5:2026 (Gegenrichtung): Werte ändern sich (Koordinator-Entscheidung, rücknehmbar).** Art. 21(2)(d) → SSO-01 und (e) → DEV-01 sind `subset` (70 %) mit Vertrauen `medium` statt `equivalent`/`high` (100 %): eine erfüllte NIS-2-Anforderung belegt die dokumentierte C5-Prüftiefe nicht von selbst. Der Update-Lauf liest die Bibliothek neu ein, nur wo ihre Zeilen schon liegen; Zeilen mit Handwert, Prüfnotiz oder eigenem Prüfer behalten den Prozentwert. Außerdem sinkt der Herkunftswert (Qualitätspunkte) eigener Zuordnungen (`derived_*`) auf die unterste Stufe, auch wenn eine BSI-Adresse hinterlegt ist.

- **NIS-2 Art. 21(2)(d),(e) gegen BSI: Werte ändern sich (Koordinator-Entscheidung, rücknehmbar).** (1) C5:2026 SSO-01 → (d) und DEV-01 → (e) sind jetzt `subset` (70 %) statt `equivalent` (100 %): beide Buchstaben reichen weiter (Art. 21(3), Schwachstellenbehandlung und -offenlegung). OIS-08 → (d) steht auf Vertrauen `medium`. (2) Die 104 Paare IT-Grundschutz ↔ NIS-2 heißen nicht mehr „amtliche Zuordnung“; sie sind eigene Zuordnung der Maintainer (Herkunft `derived_expert_review`) und zählen in der Erfüllung erst, wenn sie zentral geprüft und mit Beleg freigegeben sind; bisher zählten sie ungeprüft. Der automatische Update-Lauf liest die drei Bibliotheken neu ein, aber nur dort, wo ihre Zeilen schon liegen; Zeilen mit Handwert, Prüfnotiz oder eigenem Prüfer behalten Prozentwert und Freigabe. Bereits abgeleitete Erfüllungen werden nicht umgeschrieben, sie folgen beim nächsten Neuberechnen den neuen Werten: NIS-2-Erfüllungen aus diesen Quellen können sinken.

- **Gemeldete Abweichung senkt die abgeleitete Erfüllung (Nachweis-Eingang):** Eine über den Assistenten gelieferte Aussage mit Ergebnis „Abweichung“, die eine Person in der Vorschlagsliste angenommen hat, deckelt die abgeleitete Erfüllung der Anforderungen hinter der Maßnahme (oder der Anforderung selbst) auf 50 %, solange sie die jüngste angenommene Aussage ihrer Quelle, höchstens 13 Monate alt und ihr Nachweis nicht archiviert ist; unter „Warum dieser Wert?“ steht eine Zeile dazu. „In Ordnung“ und „Information“ heben nie an, von Hand gesetzte Werte mit Begründung bleiben. Die Werte ändern sich bei der Annahme und in der nächtlichen Neuberechnung; es ist nichts einzustellen. Eine Lieferung, die eine Abweichung meldet, aber nicht angenommen ist, wirkt nicht.
- **DORA-Informationsregister: die Pflicht folgt dem Einreichungsfenster der Aufsicht.** Im Pflichtenkalender (und damit in „Mein Tag“) fällt „DORA-Informationsregister aktualisieren“ jetzt auf den 30. März, das Ende des Fensters, das die BaFin 2026 nannte (9. bis 30. März); bei einer neu angelegten Pflicht gilt der kommende 30. März, liegt er schon hinter uns, der Tag plus ein Monat. „Als eingereicht markieren“ auf der Registerseite erledigt die Pflicht mit der Bestätigungsnummer als Vermerk und setzt die nächste auf den 30. März des Folgejahres; der Abstand in Monaten gilt für diese Pflicht nicht mehr. **Bereits angelegte Pflichten behalten ihr Datum** (bisher Anlagetag plus ein Monat): Manager stellen es im Pflichtenkalender auf den 30. März oder auf das Fenster, das die Aufsicht für 2027 nennt. Keine Migration.

- **Status-Werte werden geprüft.** 29 Entities, die ihren Status als Text speichern, lehnen jetzt einen unbekannten Status auf allen Wegen ab, die validieren (Formular, REST, MCP, Import). Erlaubt sind die Werte, die die Oberfläche bisher anbot. Bestehende Zeilen werden nicht geändert. Eine Zeile mit einem anderen Status lässt sich erst wieder speichern, wenn er auf einen bekannten Wert gesetzt ist. Dasselbe gilt für sieben weitere Felder mit festem Wertevorrat (Lebenszyklus eines Rahmenwerks, BSI-Phase und Vorgehensweise einer Organisation, Prüfstatus der Vererbung, letzter Lauf einer geplanten Aufgabe, Priorität einer Lücke, Prüfergebnis einer Checklistenzeile).

- **Datenpannen-Entwurf: Pflichtinhalt erst außerhalb des Entwurfs; Kontext-Bearbeitung ohne Organisation geschlossen:** Der Entwurf, der automatisch aus einem Vorfall entsteht, darf ohne die vier Angaben der Meldung (Datenkategorien, betroffene Personengruppen, Art der Verletzung, Folgen, Maßnahmen) gespeichert werden; bisher lehnte das Bearbeiten-Formular jeden Speichervorgang ab, bis alles gefüllt war. Sobald der Status den Entwurf verlässt, gelten die Angaben auf allen Wegen (Formular, REST, Assistent, Import), und der Übergang „zur Bewertung“ sowie jeder spätere Schritt (Meldung an die Behörde, an die Betroffenen, Abschluss) ist gesperrt, bis sie ausgefüllt sind. Der automatische Übergang in die Bewertung bei hohem Schweregrad oder Meldepflicht wartet dadurch, bis die Angaben vorliegen, und läuft beim nächsten Speichern von selbst. Die Frist nach Art. 33 läuft unverändert ab der Feststellung. Außerdem darf die Seite „Kontext der Organisation bearbeiten“ nicht mehr ein Konto ohne Organisation öffnen (vorher „standardmäßig erlaubt“); kein bekannter Weg hing davon ab.
- **Kryptoinventar: Veraltetes ist sofort fällig, Hybrid verdeckt keine klassische Signatur (#1778):** Einträge mit veralteten Verfahren (3DES, RC4, MD5, SHA-1) zählen jetzt als umzustellen, mit Frist heute, und erscheinen in „Mein Tag“ und in der Zusammenfassung. Ein Eintrag wie „TLS 1.3, X25519MLKEM768, ECDSA P-256“ gilt als klassisch mit der Frist der Signatur, weil nur der Schlüsselaustausch hybrid ist. Beide Änderungen können neue Aufgaben erzeugen; nichts ist einzustellen.
- **Neues Konto nur mit „Benutzer“ (#1781):** Ein Konto, das mit der vorgewählten Rolle „Benutzer“ angelegt wurde, stand ohne Rolle und ohne Rechtesatz in der Datenbank. Das Formular speichert die Rolle jetzt immer. Konten, die so entstanden sind, zählt „Systemrollen prüfen“ (Daten-Reparatur) als Benutzer ohne Rechtesatz; dort lässt sich der Satz ergänzen. Das Formular zeigt die gespeicherten Rollen, nicht mehr immer „Benutzer“ angehakt.
- **Umstellung auf Post-Quanten-Kryptografie im Kryptoinventar:** Das Register „Kryptoinventar“ ordnet jeden Eintrag nach dem Text unter „Verfahren und Parameter“ als klassisch, hybrid, quantensicher, nicht betroffen, veraltet oder nicht eingeordnet ein (neue Spalte „Quantenrisiko“, Hilfetext unter der Liste). Für klassische Verfahren (RSA, elliptische Kurven, Diffie-Hellman, DSA) erscheint die Umstellung als Pflicht in „Mein Tag“ und im Digest, zwei Jahre vor dem Datum: Maßstab sind die Empfehlungen des BSI (TR-02102-1 Ausgabe 2026-01 und die Leitlinie vom 11.09.2026), also Ende 2030 bei hohem Risiko, Ende 2035 bei mittlerem Risiko, klassischer Schlüsselaustausch allein spätestens Ende 2031. Das Risiko kommt aus der Migrationspriorität des Eintrags, sonst aus der Vertraulichkeit der verknüpften Assets. Keine Migration, kein neues Feld; die REST-Ressource der Register liefert zusätzlich `quantumFamily`. Die Kryptografie-Richtlinie (Abschnitt 8) nennt die Fristen jetzt; bei Instanzen mit erzeugter Richtlinie erscheint dazu ein Überarbeitungsvorschlag. Es sind Empfehlungen, kein Gesetz; Einträge, die nicht eingeordnet werden können, bleiben als „Nicht eingeordnet“ sichtbar. Unter der Liste steht, wie viele Einträge eingeordnet sind; ein leeres oder nicht eingeordnetes Inventar zählt nie als Entwarnung. Protokolle und Zertifikate (TLS, SSH, VPN) sind erst eingeordnet, wenn Schlüsselaustausch und Signatur dabeistehen. Mittlerer Schutzbedarf plus zehn Jahre Aufbewahrung in einer Verarbeitungstätigkeit des verknüpften Assets gilt als hohes Risiko („Store now, decrypt later“). Der CSV-Auszug des Registers hat zwei neue Spalten (Quantenrisiko, Frist). Die Verfahrensliste trägt ein Prüfdatum (`CryptoAlgorithmCatalogue::REVIEWED`); ein Test schlägt nach 15 Monaten an. Die eigene Kryptografie der Anwendung: Passwörter (`auto`-Hasher), Backup-Verschlüsselung (AES-256-GCM) und die HMAC-Kette des Audit-Logs sind symmetrisch bzw. Hashes und nicht betroffen. Klassisch sind die TLS-Verbindung des Webservers (Betreiber: Hybrid-Gruppen aktivieren, sobald Webserver und OpenSSL sie anbieten), die Signaturprüfung bei SSO (RS256/ES256 des Identity-Providers) und der VAPID-Schlüssel der Web-Push-Benachrichtigungen (P-256). Das ist nichts, was Betreiber jetzt ändern müssen. **Ergänzung:** Einträge des Kryptoinventars lassen sich mit Risiken verknüpfen (Risikoseite zeigt Einordnung und Frist; keine Migration, das Verknüpfungsfeld ist das vorhandene Register-Link-Feld). Neu unter der Liste: „Kryptografie-Stückliste (CBOM) einlesen“ für CycloneDX-1.6-Dateien (JSON, höchstens 2 MB, 2000 Bestandteile, nur Manager). Der PHP-Parameter `upload_max_filesize` muss mindestens 2 MB erlauben (üblich).
- **Anzeige nach dem Gesamtdurchlauf (#1767–#1769):** Die Monatsreihen der Berichte stimmen auch am 29. bis 31. eines Monats. Die Profilseite erklärt bei vorläufigem Passwort, was zu tun ist; wer seine eigene Rolle ändert, sieht auf der Anmeldeseite, warum er sich neu anmelden muss. Prozentwerte und Dezimalzahlen stehen in der Schreibweise der Seite (Komma auf Deutsch, Punkt auf Englisch). Nichts davon verlangt eine Handlung. Die Demo-Daten (`scripts/screenshots/demo/load.php`) geben allen Konten den Rechtesatz ihrer Rollen; das gilt erst, wenn der Lader neu läuft.
- **Konto speichern löschte die Rechtesätze (#1765, Fehler seit 5.2.0):** Wer in der Benutzerverwaltung ein Konto speicherte, ohne dessen Rollen zu ändern, löschte dabei alle Rechtesätze des Kontos (`user_roles`); die Rollen blieben angekreuzt, aber Einzelrechte wie die der Risiko-, Kontroll- und Entity-Prüfungen antworteten danach mit nein. Behoben: Das Formular entfernt nichts mehr, was es nicht anbietet. **Nach dem Update:** Konten, die seit 5.2.0 bearbeitet wurden, unter Admin → Daten-Reparatur → „Systemrollen prüfen“ ansehen und „Rechtesatz an die Konten geben“ ankreuzen. Die Seite findet jedes Konto, das eine Systemrolle trägt, ohne deren Rechtesatz. Nicht erkennbar sind Rechtesätze eigener (selbst angelegter) Rollen, die ein Administrator ohne Berechtigung für sie nicht sehen durfte; sie müssen von Hand wieder gesetzt werden.
- **Systemrollen prüfen und ergänzen (#1755):** Unter Admin → Daten-Reparatur → „Systemrollen prüfen“ (nur Super-Administratoren) steht je Systemrolle, welche Standardrechte fehlen und welche Konten die Rolle tragen, ohne deren Rechtesatz zu haben. Das trifft vor allem ältere Instanzen, deren Standardrollen früher ohne Rechte angelegt wurden. Der Update-Lauf ergänzt dort bewusst nichts, weil ein früher entzogenes Recht Absicht sein kann. Ergänzt wird nur, was Sie ankreuzen; ein bewusst entzogenes Recht kommt dabei zurück. Jede Ergänzung steht im Audit-Log (`system_roles.repaired`). Die Konsole (`app:setup-permissions`) ist dafür nicht mehr nötig. Die Liste der Rechte ist dieselbe wie bei Einrichtung und Update.
- **Konten aus SAML- und Azure-Anmeldung bekommen den Rechtesatz „Benutzer“:** Wer sich erstmals über SAML oder Azure anmeldete, wurde ohne gespeicherte Rolle angelegt und bekam deshalb keinen Rechtesatz, anders als bei OIDC und im Formular. Jetzt zählt ein Konto ohne gespeicherte Rolle als Benutzer und erhält dessen Satz beim Anlegen. **Nach dem Update:** Bestehende Konten dieser Art unter Admin → Daten-Reparatur → „Systemrollen prüfen“ ansehen und den Rechtesatz an die Konten geben. Keine Migration.
- **Passwortwechsel bei der ersten Anmeldung (#1759):** Ein Passwort, das jemand anderes eingetippt hat, ist vorläufig. Das gilt für ein neues Konto mit Passwort, für das Passwort im Bearbeiten-Formular eines fremden Kontos und für die Passwortspalte beim CSV-Import. Die Person kommt nach der Anmeldung (und nach dem zweiten Faktor) nur auf die Seite „Profil bearbeiten“, bis sie ein eigenes, anderes Passwort gesetzt hat. Abmelden bleibt möglich. Die Einladung per Link bleibt der empfohlene Weg: Dort wählt die Person das Passwort selbst, nichts wird gesperrt. Konten mit externer Anmeldung (SSO) sind nicht betroffen. Bestehende Konten bekommen beim Update keine Sperre; die Migration `Version20261231110000` legt nur die Spalte `users.password_change_required` an (läuft nach dem Deploy automatisch). Das neue Passwort darf auf der Profilseite nicht dem bisherigen gleichen. Ein Passwort aus einer Wiederherstellung gilt als eigenes.
- **Hinweis, wenn zu selbst vergebener Leitung ein zweites Konto kommt (#1758):** Wer sich Leitung als einzige Person der Organisation selbst gegeben hat, sieht in der Benutzerverwaltung und auf den Dashboards einen Hinweis, sobald ein weiteres aktives Konto besteht. Die Rolle bleibt; „Aufteilung bleibt so“ beendet den Hinweis und steht im Protokoll (`user.top_management_split_confirmed`). Wird die Rolle entzogen, endet er ebenfalls. Neue Spalten `top_management_self_granted_at` und `top_management_split_confirmed_at` in `users` (Migration läuft nach dem Update automatisch); bestehende Konten haben keinen Vermerk. Keine Aktion nötig.
- **Leitung und das Betreiberkonto (#1760):** Ein Konto ohne Organisation, etwa das Betreiberkonto aus der Einrichtung, kann sich die Rolle Leitung nicht geben. Das Formular sagt es jetzt mit eigenem Grund: Für die tägliche Arbeit ein persönliches Konto in der Organisation anlegen und ihm dort Leitung geben. Keine Aktion nötig.
- **Leitung für die einzige Person einer Organisation:** Wer Administrationsrecht hat und das einzige aktive Konto der Organisation ist (in den letzten 30 Tagen deaktivierte Konten zählen mit; Konten ohne Organisation, etwa das Betreiberkonto, nicht), kann sich unter „Benutzer bearbeiten“ die Rolle Leitung geben, wenn „Ich bin Geschäftsführung dieser Organisation und arbeite hier allein.“ bestätigt ist. Das Protokoll enthält den Eintrag `user.top_management_self_granted`. In allen anderen Fällen bleibt die Selbstvergabe verboten; das Formular nennt dann den Grund statt die Rolle stillschweigend wegzulassen. Kommt später ein zweites aktives Konto hinzu, bleibt die Rolle bestehen; die Aufgabenteilung sollte dann überprüft werden. Keine Aktion nötig.
- **Update legt fehlende Systemrollen und Berechtigungen an:** Der automatische Update-Lauf hat einen neuen Schritt `system_roles`. Auf einer Instanz, die vor Einführung einer Rolle eingerichtet wurde (Leitung, Konzernrollen, ISB, BCM-Beauftragter), legt er die fehlende Rolle mit ihrem Rechtesatz an und ergänzt fehlende Berechtigungen. Eine Berechtigung, die ein Administrator einer bestehenden Rolle genommen hat, bleibt genommen; bestehende Rollen bekommen nur Berechtigungen, die in diesem Lauf neu angelegt wurden. ISB und BCM-Beauftragter bekommen den Rechtesatz des Managers (beide erben ihn in der Rollenhierarchie). Konten, die die Rolle schon hatten, bekommen den Satz erst, wenn sich ihre Rollenwahl ändert. `app:setup-permissions` bleibt der volle Abgleich (auch für fehlende Berechtigungen bestehender Rollen).

- **Benutzerverwaltung, eine Rollenwahl:** Die Rolle wird nur noch im oberen Feld gewählt; das untere Feld „Eigene Rollen“ zeigt keine Systemrollen mehr (Manager, Auditor, …). Der Rechtesatz der Systemrolle folgt der gespeicherten Rolle und wird beim Speichern mit gesetzt oder entfernt, auf jedem Weg (Formular, SSO-Anmeldung, CSV-Import, Massenaktion, Einrichtung, Konsole), aber nur wenn das Konto neu ist oder sich seine Rolle ändert. Bestehende Konten bleiben unverändert: Ein Konto, das Manager oder Auditor nur im oberen Feld hat und keinen passenden Rechtesatz, hat weiter nur die Rechte des Rückfalls (Administrator hat alle, sonst keine Einzelrechte). Betreiber, die das ändern wollen, speichern solche Konten einmal mit einer geänderten Rollenwahl oder weisen den Rechtesatz über die Rollenverwaltung zu. Holdingrollen bleiben im unteren Feld. Die Benutzerliste zeigt die Anmeldeart unter der E-Mail und passt in 1440 px.

- **Audit-Log, Einträge des Systems:** Was das System selbst schreibt (automatischer Update-Lauf, Kommandozeile), hat keine Organisation. Der Super-Admin sieht diese Einträge jetzt zusätzlich zu denen der gewählten Organisation; Administratoren einer Organisation sehen sie weiter nicht. Einträge zu Zuordnungen nennen das Paar mit Kennungen im Text.

- **Audit-Log, gelöschte Datensätze:** Die Einträge zum Löschen nannten bisher keine Nummer des Datensatzes (Doctrine setzt sie vorher auf leer). Neue Einträge tragen sie, auch in den alten Werten; ältere Einträge bleiben, wie sie sind.

- **Prüf-Checkliste (GET schreibt nie):** Das bloße Öffnen von `/audit/{id}/checklist` legt keine Prüfpunkte mehr an. Ist die Liste leer, erzeugt sie der Knopf „Aus dem Scope ergänzen“.

- **NIS2 ↔ ISO 27001, Art. 21 Abs. 2 (#1711, #1718):** Die Zuordnungen für die Buchstaben d (Lieferkette), f (Wirksamkeit), g (Hygiene und Schulung) und h (Kryptografie) folgten einer falschen Buchstabenfolge. Das Update behandelt nur die vom Seed-Befehl angelegten falschen Paare (`verified_by = app:seed-nis2-iso27001-mappings`): Unberührte werden gelöscht. Paare, an denen jemand gearbeitet hat (manueller Prozentwert, Prüfnotiz oder Prüfer gesetzt) oder die schon für eine Ableitung benutzt wurden, werden nicht gelöscht, sondern auf „veraltet“ gesetzt; Ableitungen nutzen sie dann nicht mehr, Notiz und Protokoll bleiben lesbar. Die richtigen Paare legt der automatische Update-Lauf selbst an (Schritt „NIS-2-Zuordnungen zu ISO 27001“), aber nur dort, wo diese Zuordnungen früher angelegt wurden; sonst bleibt es beim Seed unter `/compliance/mappings/seeds`. **Neu angelegte Paare sind Entwürfe**: Erst wenn ein Administrator sie unter der Zuordnungs-Prüfung freigibt, nutzen Ableitungen sie; bis dahin haben d, f, g und h keine wirksame Zuordnung aus diesem Seed. Bereits abgeleitete Erfüllungen werden nicht verändert. **Instanzen, auf denen die erste Fassung der Migration (seit #1717 auf `main`) schon durchlief:** dort gelöschte, von Hand geänderte Paare sind nur aus einer Sicherung zu holen (Quick-Fix legt vor Migrationen einen Snapshot an); Handwert und Notiz sind aber nicht verloren: Sie stehen im Audit-Log (Administration, Audit-Log, Filter Typ `ComplianceMapping`, Aktion „update“; der Eintrag zeigt neuen Prozentwert und Notiz; ältere Einträge nennen das Paar nur mit internen Nummern der Anforderungen, ab diesem Stand steht die Kennung des Paares (z. B. `NIS2 NIS2-21.2.d → ISO27001 A.8.9`) im Text jedes Eintrags). Vom System geschriebene Einträge (Update-Lauf, Kommandozeile, ohne Organisation) sieht nur der Super-Admin. Das Löschen per SQL in der Migration steht dort nicht. An einer Kopie der Datenbank nachgestellt: Handänderung, alte Migration, danach waren Paar weg und beide Einträge noch lesbar. Brach sie ab, läuft dieselbe Migration beim nächsten Update-Lauf durch. NIS2-Prozentwerte können sich ändern.
- **Setup (#1710):** `app:setup-permissions` legt kein Admin-Konto mit zu kurzem oder bekanntem Standardpasswort an (`admin123` u. a.); die Skripte `create-database.sh` und `reset-database.sh` erzeugen bei leerer Eingabe ein Zufallspasswort und zeigen es einmal an.
- **Framework-Detailseite (#1713):** Die Seite mit „Neu berechnen“ liegt unter `/compliance/framework/{id}/details`; die Adresse `/compliance/framework/{id}` zeigt weiter das Framework-Dashboard. Verweise im Programm führen jetzt auf die Detailseite.

- **Englische Zahlen, Release-Zeit (#1706, #1707, #1708):** Die KRITIS-Schwellenprüfung liest in der englischen Oberfläche „900,000“ als neunhunderttausend (Komma Tausender, Punkt Dezimal). Der Montags-Lauf für das Release ist auf 07:23 UTC eingetragen; GitHub garantiert die Uhrzeit nicht, ein gescheiterter Lauf kommentiert den Release-PR. Nichts zu tun.

- **Betragsfelder, Pflichtsterne, Hintergrundaufgaben (#1700, #1701, #1702):** Alle Betragsfelder in deutscher Oberfläche lesen „1.234,5“, „500.000“ und „20.5“ gleich. Felder, ohne die der Datensatz nicht gespeichert wird, tragen den Stern, auch wenn das Formular sie nicht als Pflicht führt. Ein TISAX-Label ohne Prüfziel, Scope-ID und Abschlussgespräch gilt als „unvollständig“ statt „aktuell“. Die Schrittexte der Exporte und der Zertifikatserkennung erscheinen in der Sprache der startenden Person. Nichts zu tun.

- Eingaben und Anzeige (Refs #1697, #1698, #1700, #1701, #1702): Die KRITIS-Schwellenprüfung liest „20,5“, „20.5“, „1.234,5“ und „500.000“ eindeutig und meldet ungültige Eingaben am Feld; Jahresumsatz und Bilanzsumme im NIS2-Registrierungsprofil nehmen Tausenderpunkte an. „Ablehnen“ bei Betroffenenanfragen erscheint nur, wo der Ablauf es erlaubt. Die Fehlerübersicht im Formular nennt das Feld. Der Datenpannen-Assistent in der Seite ist nicht mehr in der Höhe begrenzt. Keine Aktion nötig.

- Oberfläche (Refs #1661, #1662): Der runde Kürzel-Knopf unten links sitzt ab 1024 px Breite neben der Seitenleiste. Die leere Auswahl „None“ bei Ja/Nein-Feldern heißt im deutschen Interface „Keine“. Die Beschreibungen der Systemrollen erscheinen in der Sprache der Oberfläche; die gespeicherte englische Beschreibung bleibt unverändert. In der Historie steht das Aktionswort wie im Audit-Log. Keine Aktion nötig.

- **Meldungen und Startseite (#1655, #1657, #1661):** Eine abgelehnte Anfrage in einem Dialog zeigt jetzt immer eine Meldung. Die Startseite bietet die Bewertungskarten der Rahmenwerke nur Rollen an, die sie öffnen dürfen. Pflichtfelder tragen überall ein Sternchen. Keine Aktion nötig.

- **Abgelehnte Werte beim Schreiben über den Assistenten (MCP) (#1488):** Ein Wert, den die Prüfung ablehnte (z. B. eine Kategorie außerhalb der festen Liste), wurde trotz Fehlermeldung beim anschließenden Protokollieren mitgespeichert. Das ist behoben. Wer den Schreibzugang des Assistenten genutzt hat, sucht in der Oberfläche nach Einträgen mit rohem Kategoriewort (Schlüssel statt Beschriftung) und korrigiert sie von Hand. Keine Migration. Außerdem trägt das Audit-Log für Vorfallseskalationen jetzt Aktion und Objekttyp richtig.

- **Formulare und Texte (#1651, #1655, #1659, #1661, #1662):** Ein abgelehntes Formular zeigt oben eine Fehlerübersicht; in Assistenten öffnet sich der erste Schritt mit Fehler. Pflichtfelder tragen ein Sternchen. Eine neue Datenpanne ist mit der einzigen Datenschutzbeauftragten und der erfassenden Person vorbelegt. Die Krisenstab-Seite zeigt Leitung, Vertretung, Kontakte, Mitglieder und Pläne. Ein leeres Statusmenü nennt die zuständige Rolle; ein neuer Geschäftsprozess öffnet seine Seite. Keine Aktion nötig.

- **Benachrichtigungs-Mails: Betreff und Inhalt in der Sprache der empfangenden Person (#1668).** Maßgeblich ist die Sprache im Konto, sonst die Vorgabe der Instanz. Bisher kamen Betreffzeilen wie „GDPR 72h Notification Required“ auch für deutsche Konten auf Englisch. Betreffzeilen stehen in den Übersetzungen (`emails`); wer Postfachregeln auf die alten englischen Betreffe gebaut hat, muss sie anpassen.
- **Konto- und Organisationsformular geben alle Felder aus (#1667).** „Zugang gültig bis“ steht jetzt im Kontoformular; bisher löschte jedes Speichern ein in der Datenbank gesetztes Ablaufdatum. Ebenso waren LEI und Berichtswährung im Organisationsformular nicht sichtbar und wurden beim Speichern geleert; bitte prüfen, ob sie nach dem Update noch gesetzt sind (sonst neu eintragen). Beide Formulare tragen jetzt die Versionsmarke gegen gleichzeitiges Bearbeiten. Außerdem: Das leere Verfahrensverzeichnis zeigt einen Hinweis mit Link statt eines 404 (#1670), und in der DORA-Lückenliste führt „Pflegen“ nur noch dorthin, wo die Rolle die Seite öffnen darf; sonst steht „pflegt die Administration“ (#1669).
- **KRITIS: neue Seite „KRITIS-Schwellenprüfung“ (Modul NIS-2/DORA, Manager).** Zeigt je Anlagenkategorie der BSI-KritisV (Anhänge 1 bis 5), ob der
  Versorgungsgrad den Schwellenwert erreicht; ein Vorschlag für das NIS-2-Profil, nichts wird gespeichert. Anhänge 6 bis 9 fehlen noch und sind auf der
  Seite benannt. Es gibt nichts zu migrieren und nichts zu tun ([NIS-2](docs/NIS2.md) 10b).
- **KRITIS: neue Seite „KRITIS-Schwellenprüfung“ (Modul NIS-2/DORA, Manager).** Zeigt je Anlagenkategorie der BSI-KritisV (Anhänge 1 bis 9), ob der
  Versorgungsgrad den Schwellenwert erreicht; ein Vorschlag für das NIS-2-Profil, nichts wird gespeichert. Sonderregeln (gemeinsame Anlagen, Stichtage)
  rechnet die Seite nicht, die Hilfe nennt sie. Es gibt nichts zu migrieren und nichts zu tun ([NIS-2](docs/NIS2.md) 10b).
- **Neues Risiko: Restrisiko startet „noch nicht bewertet“ statt 1 × 1 (#1660).** Die Spalten dürfen leer sein (Migration läuft nach dem Update von selbst); bestehende Risiken behalten ihre Werte. Liste und Kopf zeigen „noch offen“, solange das Restrisiko fehlt; REST/MCP liefern `null`. Der Antrag auf Risikoakzeptanz nennt fehlenden Risikoappetit oder fehlende Restrisiko-Bewertung schon beim Öffnen, mit Link, und behält bei Ablehnung die eingetippte Begründung.
- **TISAX: neues Register „TISAX-Labels“ (nur mit Modul TISAX).** Je Prüfziel eines Scopes ein Eintrag mit Scope-ID, Datum
  des Abschlussgesprächs, verknüpften Standorten, Prüfdienstleister und Nachweisen; die nächste Prüfung (Gültigkeit drei Jahre)
  erscheint in den Fristen. Die nächste Prüfung steht standardmäßig auf 24 Monate (Beginn der Erneuerung, das Handbuch rät zu mindestens einem Jahr
  Vorlauf vor Ablauf der drei Jahre). Es gibt nichts zu migrieren und nichts zu tun; wer TISAX nutzt, trägt seine Labels dort ein
  ([TISAX-Onboarding](docs/user-guide/TISAX_ONBOARDING.md) 4a). Die Namen der elementaren Gefährdungen G 0.14 und G 0.28 sind an die BSI-Schreibweise
  angeglichen und werden beim Update von selbst nachgezogen.
- **4-Augen-Eingang: Knopf „Freigeben“ nur für Personen, die bestätigen dürfen (#1656).** Wer die Anfrage gestellt hat, sieht sie in „Mein Tag“ und im Eingang als „wartet auf Gegenzeichnung“ ohne Knopf; Personen ohne die Rolle des Schritts sehen sie nicht und zählen sie nicht im Zähler. Der Eingang zeigt Vorgang, Datensatz mit Link, Statuswechsel und Begründung statt des gespeicherten JSON. Keine Betreiberaktion nötig.
- **BSI 200-3: Risiken benennen die elementare Gefährdung, neue Übersicht je Zielobjekt.** Mit dem Modul BSI IT-Grundschutz
  hat das Risikoformular das Feld „Elementare Gefährdung (BSI 200-3)“, und unter IT-Grundschutz gibt es die Seite „Elementare
  Gefährdungen“: je Asset die 47 Gefährdungen, bewertet oder offen, mit „Risiko anlegen“. Der Katalog (G 0.1 bis G 0.47) wird
  nach dem Update automatisch geladen, es ist nichts zu tun. Die Migration legt nur eine Spalte an. Vorhandene Risiken
  bleiben unverändert (ohne Gefährdung). Ohne das BSI-Modul ändert sich nichts.
- **Menüs, Startseiten und Befehlspalette zeigen nur Links, die sich für die Rolle öffnen (#1657); Kopieren-Knöpfe fehlen für lesende Rollen (#1653, #1654, #1658).** Wer eine Seite nicht öffnen darf, sieht den Eintrag nicht mehr statt einer Fehlerseite. Prüfer- und Leserollen sehen keine „Kopieren“-Knöpfe. Nummernkreise (Vorfall, Datenschutzverletzung, DSFA, Audit) zählen die höchste vorhandene Nummer als Zahl weiter; bestehende Nummern bleiben unverändert. Fehlgeschlagene Hintergrundaufträge zeigen Nicht-Administratoren nur einen Satz ohne Serverpfade; Scan-PDFs von Zertifikaten werden per Texterkennung gelesen, dafür muss `pdftoppm` (poppler-utils) neben `tesseract` installiert sein. Ohne es bleibt die Eingabe von Hand.
- **Datenschutz-Knöpfe: Gegenzeichnung statt Fehler, Widerruf atomar (#1649, #1650, #1652).** „Genehmigen“ (DSFA) und „Anfrage ablehnen“ (Betroffenenanfrage) stellen bei zwei berechtigten Personen eine Gegenzeichnungsanfrage in den Vier-Augen-Eingang, wie das Statusmenü; vorher scheiterten sie mit einer englischen Meldung oder einem 500. „Aufsichtsbehörde benachrichtigen“ (Datenpanne) braucht keine zweite Person mehr: der Schritt dokumentiert eine schon erfolgte Meldung, und die 72-Stunden-Frist darf nicht warten. Der Widerruf einer Einwilligung verlangt den Grund und schreibt Status und Widerrufsfelder in einem Schritt; die Migration `Version20261227020000` setzt Einwilligungen, die durch den früheren Fehler „widerrufen“ in den Feldern, aber „aktiv“ im Status standen, auf „widerrufen“. Formulare zeigen Fehler am Formular selbst (nicht nur an Feldern); die Betroffenenanfrage legt sich wieder an.
- **NIS-2-Registrierungsprofil: Einrichtungsart, Bilanzsumme und Vorschlag der Einstufung nach BSIG § 28.** Das Profil fragt jetzt die Einrichtungsart nach Anlage 1 oder 2 BSIG, die Jahresbilanzsumme und „Betreiber einer kritischen Anlage“ (Migration `Version20261227010000`, läuft automatisch). Daraus folgt der Vorschlag für „besonders wichtig“, „wichtig“ oder „nicht reguliert“; bestätigt wird er im Formular. Die Einrichtungsart legt den Sektor der Meldung fest, das Feld „Sektor“ entfällt. Die frühere Faustregel (Umsatz allein über 10 Mio. EUR) ist ersetzt: nach dem Gesetz zählen Umsatz **und** Bilanzsumme. Die Stufe „Wesentliche Einrichtung“ heißt jetzt wie im BSIG „Besonders wichtige Einrichtung“. Betreiber: bestehende Profile öffnen, Einrichtungsart und Bilanzsumme eintragen und die Einstufung bestätigen; bis dahin zeigt die Registrierungsseite „Betroffenheit offen“. Gespeicherte Einstufungen bleiben unverändert.
- **Fristen und Aufgaben, die nur bei einer Person mit lesender Rolle liegen, gehen zusätzlich an die, die handeln dürfen.** Ist als Verantwortliche eines Eintrags eine Person mit Rolle Prüfer (ohne Manager) eingetragen, landete der Posten in „Mein Tag“ allein bei ihr; sie konnte ihn weder annehmen noch bearbeiten, ISB und CISO sahen ihn nicht. Jetzt bekommt der Posten zusätzlich den Rollenkreis der Aufgabe (ISB, CISO, DSB, …), bei Aufgaben ohne Rollenkreis die Administratoren; wo nur eine Rolle handeln darf (DSB, Leitung), bleiben die Administratoren draußen. Die Person bleibt auf dem Posten. Betreiber: keine Aktion; Mails und „Mein Tag“ erreichen in diesem Fall mehr Personen.
- **Personen-Auswahlfelder zeigen der Rolle Benutzer und Prüfer nur Namen.** Eigentümer-, Verantwortlichen- und Prüferfelder druckten „Name (E-Mail)“ für jede Rolle, obwohl Kontaktdaten in Listen und Suche dem Manager-Umfang vorbehalten sind. Eine Formularerweiterung auf jedem Auswahlfeld über Benutzer gibt jetzt nur den Namen aus; Manager sehen die Beschriftung wie bisher. Betreiber: keine Aktion.
- **Willkommensseite verlinkt nur, wohin die Rolle darf.** Karten, „Neu“-Knöpfe und die Zeile „Überfällige Workflows“ erschienen für jede Rolle; ein Prüfer sah „Neu anlegen“ bei Assets, ein Manager die Zeile zur Admin-Seite und bekam nach dem Klick „Zugriff verweigert“. Die Seite fragt jetzt bei jedem Ziel die Regel der Zielseite (wie die geführte Tour). Betreiber: keine Aktion.
- **DORA-Informationsregister: „Als eingereicht markieren“ dürfen Manager.** Bisher verlangte der Knopf ROLE_ADMIN, der Hinweis zur fälligen Einreichung geht aber an Manager (ISB, CISO, Compliance); sie sahen den Knopf nicht. Jetzt darf jeder Manager die Einreichung mit Bestätigungsnummer eintragen, Administratoren weiterhin. Betreiber: keine Aktion; die Rechte der Rolle Manager wachsen um diesen einen Schritt.
- **Sammelaktionen: die Leiste bietet nur an, was die Rolle darf.** Die Leiste unter Listen zeigte „Löschen“, „Status ändern“ und „Freigeben“ jeder Rolle, der Server lehnte das Absenden ab (Prüfer sahen z. B. „Freigeben“ bei Vorschlägen). Jetzt entscheidet das `#[IsGranted]` der jeweiligen Sammel-Route (und die Regel für Leserollen) über die Schaltflächen; geändert wird nichts am Server. Der Löschen-Dialog schaltet „Bestätigen“ nach einer fehlgeschlagenen Abhängigkeitsprüfung ab. Betreiber: keine Aktion.
- **Risiko bearbeiten: gesperrte Felder fehlen jetzt auch im Formular.** Eigentümer, Stellvertreter, Einzelschaden und Häufigkeit sind für die Rolle Benutzer in Detailseite und REST gesperrt, standen aber samt Werten im Bearbeitungsformular. Das Formular zeigt sie nur noch, wer sie auch lesen darf (dieselbe Feldtabelle). Beim Anlegen bleibt die Eigentümerwahl (ein Benutzer benennt jemand anderen, S28); die Geldfelder erscheinen dort ebenfalls nur mit dem Recht. Betreiber: keine Aktion; wer Eigentümer über das Bearbeiten-Formular ändern soll, braucht die Rolle Manager.
- **Kennzahl „Phishing-resistente MFA“ zeigt keinen Wert mehr.** Es gibt keinen Anmeldeweg für Sicherheitsschlüssel (WebAuthn); die Kennzahl stand deshalb immer auf 0 %. Jetzt erscheint sie als „nicht messbar“. Das ungenutzte Formular für Sicherheitsschlüssel und der WebAuthn-Zähler in der MFA-Übersicht entfallen. Keine Migration, vorhandene Datensätze bleiben.
- **Listen mit eingeschränkter Sicht zeigen keine Gesamtzahlen mehr.** Wer Datenpannen, Betroffenenanfragen oder Workflows nur zu den eigenen Fällen sehen darf (Rolle Benutzer), sah bisher darüber Gesamtfälle, betroffene Personen, Compliance-Werte, den Überfällig-Zähler und die Workflow-Summen der ganzen Organisation, auch bei leerer Liste; das Datenpannen-Dashboard war eine einzige Zahlenseite. Diese Zahlen sehen jetzt nur noch Manager und höher (wie die Listen ohne Einschränkung); das Dashboard leitet alle anderen auf die Liste um, die bei leerer Liste „Keine dir zugewiesenen Datenschutzverletzungen“ sagt. Auch „Mein Tag“-Startseite und Willkommensseite zählen überfällige Workflows nur noch für Abläufe, die die Person öffnen darf. Nichts zu tun, keine Migration.
- **CRA-Herstellermeldung (neu, Migration `Version20261226191000`, Art. 14 der Verordnung (EU) 2024/2847 gilt seit 11.09.2026).** Neues Merkmal „Hersteller von Produkten mit digitalen Elementen“ unter Administration > Organisation (NIS-2-Abschnitt), standardmäßig aus; nichts ändert sich ohne den Haken. Mit ihm zeigt die Vorfallseite den Abschnitt „CRA-Meldungen“: Ein Manager ordnet den Vorfall als aktiv ausgenutzte Schwachstelle oder schwerwiegenden Sicherheitsvorfall ein, danach laufen Frühwarnung (24 h), Meldung (72 h) und Abschlussbericht (14 Tage nach verfügbarer Maßnahme bzw. 1 Monat nach der Meldung) wie die NIS-2- und DORA-Meldungen als Frist, in „Mein Tag“ und als Sofortmeldung. Gesendet wird nichts: Gemeldet wird über die Meldeplattform der ENISA, im Tool wird die Meldezeit festgehalten. Kein Modul nötig, kein Befehl; Einzelheiten und Grenzen in [docs/NIS2.md](docs/NIS2.md) Abschnitt 10.
- **SAML-Anmeldung in der Oberfläche einrichten (neu).** Unter Administration > Single Sign-On > „SAML-Anmeldung“ (nur Super-Admin) tragen Sie den Identity Provider ein (Metadaten einfügen oder die Felder ausfüllen), erzeugen das Dienstzertifikat und schalten die Anmeldung ein; der Privatschlüssel liegt verschlüsselt in der Datenbank. **Bestehende Installationen ändern sich nicht:** solange dort nichts gespeichert ist, gelten die `SAML_*`-Umgebungsvariablen weiter. Wer einmal speichert, wechselt zur Einrichtung der Seite; „aus“ sperrt dann die SAML-Anmeldung auch bei gesetzten Variablen. Nach dem Wechsel Entity-ID und Zertifikat beim Identity Provider neu laden (Metadaten-Adresse steht auf der Seite). Keine Migration. OIDC war schon in der Oberfläche einrichtbar.
- **NIS-2-Registrierung: „Als gemeldet markieren“ dürfen die, an die die Frist geht.** Bisher verlangte der Knopf ROLE_ADMIN, die Frist ging aber an die benannten Kontakte, ISB und CISO; sie sahen weder Knopf noch Hinweis. Jetzt darf jeder Manager und jede benannte Kontaktperson die Registrierung als gemeldet markieren (Rechte wie „Bearbeiten“). Admins behalten das Recht. Nichts zu tun, keine Migration.
- **Konten können befristet werden (für externe Auditoren).** In der Benutzerbearbeitung gibt es „Zugang befristet bis“. Ab diesem
  Zeitpunkt kann sich das Konto nicht mehr anmelden; eine offene Sitzung und der API-/MCP-Zugang enden im selben Augenblick,
  ohne dass ein Job läuft. Das Konto bleibt erhalten, Löschen ist nicht nötig; ein neues Datum öffnet es wieder. Eine
  neue Rolle gibt es nicht: ein Konto mit der Auditor-Rolle bleibt lesend (auch REST und MCP). Anmeldungen, abgewiesene
  Anmeldungen und Downloads stehen weiter im Audit-Log. Die Migration (`users.access_expires_at`) läuft automatisch.

- **DORA-Register: Stichtag ist der 31.12. des Vorjahres.** Der Export trug bisher den 31.12. des Exportjahres; für die Einreichung im März 2026 gehört der Stand 31.12.2025 hinein. Alle Exporte unter „Behördenmeldungen > DORA-Register“ nehmen jetzt das Vorjahr, auch der Datensatz je Jahr (Stand statt Exportjahr). Nichts zu tun, keine Migration.
- **DORA-Register: xBRL-CSV-Export im Paketaufbau der EBA.** „xBRL-CSV erzeugen“ liefert jetzt ein ZIP nach dem Namensschema der ESA (`<LEI>.IND_<Land>_DORA010100_DORA_<Stand>_<Zeitstempel>.zip`) mit `reports/` und `META-INF/`, den Spaltenköpfen und Auswahlwerten der EBA-Taxonomie (Liste unter `config/dora_roi/`). Gefüllt sind erst B_01.01, B_01.02 und B_05.01 (Anbieter mit LEI); Verträge, Funktionen und Lieferkette folgen. Fehlt etwas, nennt eine Warnung die Zahl der Lücken: die Datei ist dann ein Entwurf, keine Einreichung. Anbieter ohne LEI stehen nicht im Paket, weil die ESA leere Schlüsselfelder ablehnt. Die alten Tabellen (Anzahl-Zeilen, Asset-Liste, `rt_06`) entfallen, sie gehörten nicht zur Durchführungsverordnung. Nichts zu tun, keine Migration.
- **DORA-Register: Art des Finanzunternehmens und Bilanzsumme am Mandanten.** Zwei neue Felder unter Administration > Organisation > Compliance-Einstellungen, nur sichtbar bei „Finanzunternehmen“: Art des Unternehmens (Liste der EBA) und Gesamtwert der Aktiva des Vorjahres (volle Einheiten). Die zuständige Behörde nimmt der Export aus den Aufsichtsbehörden derselben Seite (erster Eintrag außer BSI, CSIRT-Bund, ENISA, LDA). Fehlt eine Angabe, nennt das Register die Lücke. Eine Migration legt zwei leere Spalten an (`dora_entity_type`, `dora_total_assets`); bestehende Organisationen müssen vor der Einreichung nachtragen. Nicht DORA-pflichtige Organisationen sehen nichts davon.
- **Nachweis-Eingang über MCP (neu, nur mit MCP-Schreibzugriff der Organisation).** Ein angebundenes System oder Skript kann über `propose_draft` (Art `evidence.offer`) eine Aussage zu einer Maßnahme liefern. Sie erscheint als Vorschlag („Vorschläge“, „Mein Tag“); erst die Annahme durch ISB, CISO oder die verantwortliche Person legt sie als Nachweis an der Maßnahme ab. Status und Wirksamkeit bleiben unverändert. Lieferungen gibt es auch je Anforderung (`resource` `ComplianceRequirementFulfillment`, die Nummer steht als `fulfillment_id` im Werkzeug `compliance_fulfillment`; nur mit dem Modul Compliance der Organisation); der Nachweis liegt dann an der Erfüllungszeile der Organisation. Meldet eine angenommene Lieferung eine Abweichung, steht sie sofort in „Mein Tag“ (Nachweis-Reverifizierung) bei den Zuständigen, bis eine neuere Aussage derselben Quelle sie ersetzt; die abgeleitete Erfüllung ändert das nicht. Eine angenommene Lieferung erscheint 13 Monate nach ihrem Prüfdatum in „Mein Tag“ (Gruppe Nachweis-Reverifizierung), bis eine neuere derselben Quelle sie ersetzt. Nichts zu tun, keine Migration; wer MCP-Schreiben nicht will, lässt es in der Organisation aus.
- **Grundschutz++: Ergänzungspaare zählen nicht mehr in der Erfüllung.** Die 1012 Paare Kompendium → Grundschutz++ (Provenienz `derived_expert_review`) sind Vorschläge zur Prüfung und fließen wie die über ISO 27001 abgeleiteten Paare nur ein, wenn sie bestätigt sind. Die berechnete Erfüllung von Grundschutz++ kann bei Organisationen, die vom Kompendium profitiert haben, sichtbar sinken; das ist gewollt. Keine Migration.
- **Vier-Augen-Übergänge in Ein-Personen-Organisationen (z. B. Richtlinie veröffentlichen).** Gibt es niemanden, der gegenzeichnen könnte, fragt das Aktionen-Menü jetzt „Wer hat außerhalb des Systems gegengezeichnet?“; die Antwort ist die Begründung. Vorher endete der Klick in einer englischen Fehlermeldung ohne Weg weiter. Die Sammelaktion in Listen nimmt die Begründung aus ihrem Feld.
- **Deutsche Texte in Katalogen, Zuordnungen, Beispieldaten und Richtlinienvorlagen mit richtigen Umlauten.** Rund 3.500 Zeilen schrieben „fuer“, „Massnahmen“, „gemaess“ statt „für“, „Maßnahmen“, „gemäß“; das ist behoben, auch in der Wizard-Hilfe und in den Hinweisen zu Zuordnungen. Zuordnungen mit demselben Paar aus Quelle und Ziel standen in vier Dateien doppelt (geladen wurde schon immer der spätere Eintrag); der frühere ist entfernt, die Erfüllungsgrade ändern sich dadurch nicht. Bereits erzeugte Richtlinien bekommen einmalig den Vorschlag „Wortlaut der Vorlage überarbeitet“, weil sich der Vorlagentext geändert hat; inhaltlich ist nichts anders. Die englischen Wizard-Antworttexte waren zum Teil deutsch und sind übersetzt. Nichts zu tun, keine Migration.
- **KRITIS-Baselines und -Hinweise nennen das aktuelle BSIG.** Statt „§ 8a/§ 8b BSIG“ (aufgehoben) stehen jetzt §§ 30, 31 (Maßnahmen), § 32 (Meldung: 24 Stunden, 72 Stunden, ein Monat) und § 39 (Nachweis alle drei Jahre, vorher zwei). Betrifft die Begründungstexte der KRITIS-Baselines, die Branchenvorlagen und den Hinweis zur Sicherheitsleitlinie. Die Branchen-Voreinstellungen (Energie, öffentliche Verwaltung) bekommen den neuen Verweistext per Migration `Version20261226120000_IndustryPresetBsigReferences` (nur Daten, wiederholbar, läuft automatisch). Der Dreijahresrhythmus steht nur in Begründungstexten; keine Frist im Pflichtenkalender oder in „Mein Tag“ hängt daran, es verschiebt sich also keine Fälligkeit.
- **DORA-Register: eine Seite, eine Prüfliste.** Unter „Behördenmeldungen > DORA-Register“ steht jetzt vor dem Download, was im Paket noch fehlt, mit einem Link zur Stelle, an der es gepflegt wird. Entfallen sind der XBRL-XML-Export (Vorschau) und der Export „Register of Information exportieren“ im Lieferantenbereich und auf dem DORA-Dashboard (beide folgten den Vorlagen der Durchführungsverordnung nicht); die Schaltflächen führen auf die Registerseite. Der Befehl `app:import-dora-register` bleibt. Keine Migration, nichts zu tun. Der Befehl `app:import-dora-register` entfällt (kein Betreiber-Befehl mehr nötig): dieselben Lieferantenfelder importiert die Sammel-Import-Seite mit Vorschau.
- **DORA-Register: Lieferkette (B_05.02) und Bewertung (B_07.01).** Fünf neue Felder am Lieferanten (Migration `Version20261226200000`, nur Spalten, bestehende Lieferanten starten leer): Substituierbarkeit, Grund, Wiedereingliederung, Alternativen. Letzte Prüfung, Ausstiegsplan und Unterauftragnehmer sind die vorhandenen Daten. Nichts zu tun.
- **DORA-Register: mehrere Verträge je Dienstleister.** Die Vertragsfelder des Lieferanten (B_02.01 bis B_04.01, Bewertung B_07.01) stehen jetzt in einer eigenen Liste „DORA-Register: Vertrag“ im Lieferantenformular, weil die Kennnummer des Vertrags der Schlüssel des Registers ist. Migration `Version20261226210000` verschiebt vorhandene Angaben: je Lieferant mit Vertragsangaben eine Vertragszeile (mit Beginn und Ende des Lieferanten), die unterstützten Funktionen mit; danach fallen die alten Spalten und die alte Verknüpfungstabelle weg. Nicht zurückdrehbar (Backup vor dem Update). Wer die Spalten `dora_*` am Lieferanten selbst ausliest, nimmt die Tabelle `supplier_dora_contract`. Beendete Verträge (Ende vor dem Stand) erscheinen nicht im Register; ein Kündigungsgrund wird nicht mehr erfasst (die Spalte `dora_termination_reason` entfällt ohne Übernahme). Neue Lücken im Export: `invalid_lei` (Prüfziffer der LEI falsch). Sonst nichts zu tun.
- **DORA-Register: Vertrag am Lieferanten (B_02.01 bis B_04.01).** Neue Felder und eine Verknüpfung „unterstützte Funktionen“ am Lieferanten (Migration `Version20261226190000`, nur Spalten und eine Verknüpfungstabelle, bestehende Lieferanten starten leer). Das Lieferantenformular zeigt den Abschnitt „DORA-Register: Vertrag“ nur Organisationen mit DORA-Kategorie; was fehlt, steht als Lücke im Paket. Ein Vertrag je Lieferant. Nichts zu tun.
- **DORA-Register: Funktionen (B_06.01) aus Geschäftsprozessen.** Neue Felder am Geschäftsprozess (Migration `Version20261226170000`, nur Spalten, bestehende Prozesse starten als „keine Registerfunktion“). Das Prozessformular zeigt den Abschnitt „DORA-Funktion“ nur Organisationen mit DORA-Kategorie. Funktionen gehören ins Register, sobald der Haken gesetzt ist; was fehlt, steht als Lücke im Paket. Nichts zu tun.
- **DORA-Informationsregister: Frist ist März, nicht 31.12.** Die BaFin erwartet das Register jährlich mit dem Vertragsstand zum 31.12. des Vorjahres; für 2026 hat sie den Zeitraum 9. bis 30. März genannt, die Weiterleitung an die ESAs läuft bis 31. März (BaFin-FAQ „Wann muss das Informationsregister eingereicht werden?“ und Meldung vom 04.02.2026, abgerufen 26.12.2026). Behördenübersicht, „Nächste Fälligkeit“ und der Alva-Hinweis rechnen deshalb mit dem 31. März statt dem 31. Dezember; ein noch nicht eingereichtes Register zeigt ab 1. April „überfällig“. Das Fenster nennt die BaFin jedes Jahr neu, es steht nicht im Gesetz. Die Exporte tragen weiterhin das Berichtsdatum 31.12. des laufenden Jahres, das stimmt noch nicht mit dem Stichtag (31.12. des Vorjahres) überein; das ist als offener Punkt vermerkt, keine Migration.
- **SoA-Filter „Nur wesentliche Controls (KMU)“ zeigt auf jeder Installation die 31 Controls.** Die Kennzeichnung hängt an der Control-ID, nicht mehr an einem Kennzeichen, das ein Konsolenbefehl setzen musste; die Spalte `control.essential_for_small_business` und der Befehl `app:mark-essential-controls` entfallen (Migration `Version20261225150000`, keine Daten gehen verloren).
- **„DSB nicht bestellt“ für kleine Organisationen.** Unter Administration → Organisation → Compliance-Einstellungen (Datenschutz) lässt sich festhalten, warum keine Benennungspflicht besteht (§ 38 BDSG). Eine Begründung, die jünger als ein Jahr ist, beendet den Eintrag in „Mein Tag“; danach kommt er zurück, die Begründung wird mit dem Häkchen „heute erneut bestätigt“ verlängert. Die MRIS-Tour wird bei ausgeschaltetem Modul nicht mehr angeboten.
- **MFA-Pflicht je Rolle ist einstellbar:** Administration → Systemeinstellungen → Sicherheit, nur Super-Admins. Wer eine der gewählten Rollen hat (auch über die Rollenhierarchie), muss einen zweiten Faktor einrichten. **Die Pflicht gilt sofort nach dem Speichern, auch in laufenden Sitzungen:** beim nächsten Seitenaufruf werden Betroffene ohne zweiten Faktor zur Einrichtung geleitet und arbeiten erst danach weiter. Hinter jeder Rolle zeigt die Seite vor dem Speichern, wie viele aktive Konten ohne zweiten Faktor das trifft; vorher selbst einen einrichten und Bescheid geben, die Pflicht also nicht mitten am Arbeitstag einschalten. Ein leerer Haken schaltet die Pflicht aus. Der vorhandene Schlüssel `security.mfa_required_roles` bleibt maßgeblich.
- **Delta-Assessment:** Die Vergleichsbasis ist wählbar und mit ISO 27001 vorbelegt, sonst mit dem am weitesten umgesetzten aktiven Rahmenwerk (vorher das erste aktive Rahmenwerk nach Name).
- **Korrekturen an der Anzeige:** „Pre-Audit-Check“, Fristen in „Mein Tag“ und Bearbeiten-Knöpfe der Dokumentseite, siehe oben.
- **Einweisungs-Touren: Unterbrechen zählt nicht mehr als abgeschlossen.** Esc, × und „Später fortsetzen“ merken sich den Schritt im Browser, weiter geht es am Banner oder im Benutzermenü. „Nicht wieder fragen“ blendet das Banner aus. Abgeschlossen ist eine Tour erst mit dem letzten Schritt. Einträge unter Administration → Tour-Einweisungsstand, die vor dem Update entstanden sind, können auch abgebrochene Touren sein; wer den Bericht als Nachweis (ISO 27001 A.6.3) nutzt, setzt sie dort zurück. Die Touren laufen jetzt auch auf dem Telefon. Keine Migration.
- **Einweisungs-Touren neu geschnitten.** Jede Rollentour ist eine Aufgabe in höchstens sechs Schritten: Übersicht, ein echter Datensatz der eigenen Organisation, die Handlung dort. Ohne passenden Datensatz erklärt der Schritt die leere Liste. Der ISB hat eine zweite Tour „das Fundament“ (Kontext, Register, SoA, Vorschläge, Freigaben, Audit-Log) im Benutzermenü. Wer unter Administration → Tour-Texte eigene Texte hinterlegt hat, prüft sie: Entfallene Schritte zeigen ihren Text nicht mehr, neue starten mit dem Standardtext. Abgeschlossene Touren bleiben abgeschlossen; wer die neue Fassung zeigen will, setzt den Stand unter Tour-Einweisungsstand zurück. Keine Migration.
- **Abgeschaltete Optionen wirken jetzt (Sprungleiste, Berichts- und Richtlinien-Stil, Berichtsdesigner).** Ein Twig-Filter machte aus „aus“ wieder „an“: Auf Detailseiten erschienen Sprungmarken zu Abschnitten, die es nicht gibt, und ausgeschaltetes Wasserzeichen, Inhaltsverzeichnis, Änderungshistorie, Anhang, Verteilerliste, Fußzeile und Erstelldatum wurden trotzdem gedruckt. Wer solche Optionen unter Verwaltung → Berichts- bzw. Richtlinien-Stil oder im Berichtsdesigner ausgeschaltet hatte, sieht sie ab jetzt wirklich nicht mehr; die nächsten PDFs sehen daher anders aus als die bisherigen.
- **Statuswechsel bei Risiken und Vorfällen funktionieren wieder (Fehler seit Mai 2026).** Das Menü „Aktionen“ im Statusband, jeder Übergang über die Oberfläche und die Risikoakzeptanz scheiterten mit „Object of class … RiskStatus could not be converted to string“; Dokumente und Lieferanten waren nicht betroffen. Eine genehmigte Risikoakzeptanz blieb halb gespeichert: Genehmiger und Datum standen, der Status blieb „bewertet“, Audit-Eintrag, Leitungsentscheidung und Mail an den Risikoeigner fehlten. Das Genehmigen schreibt jetzt Akzeptanz und neuen Status in einem Schritt. Ebenso lief die Regel „Wahrscheinlichkeit und Auswirkung ausgefüllt → Status bewertet“ seit Mai ins Leere und greift jetzt wieder: Neue Risiken mit beiden Werten stehen nach dem Speichern auf „bewertet“, bestehende beim nächsten Speichern. **Bestand prüfen:** Risiken mit gesetztem Akzeptanz-Datum, aber Status „bewertet“, über „Aktionen → Akzeptieren“ in den Status „akzeptiert“ bringen; die Übergangsfunktion trägt dann auch den fehlenden Audit-Eintrag nach.
- **Resttage in „Mein Tag“ zählen Kalendertage** in der Zeitzone der Organisation: Eine Frist in vier Tagen heißt den ganzen Tag „in 4 Tg.“, am Fälligkeitstag „heute fällig“ (nicht mehr „überfällig“). Stundenfristen (NIS-2, DSGVO, DORA) bleiben.
- **Beispiel-Vorfälle zeigen Namen statt Schlüssel.** Die Beispieldaten nutzten Kategorien, die das Formular nicht anbietet (`phishing`, `malware`, `data_loss`, `system_failure`, `unauthorized_access`); die Liste zeigte den rohen Schlüssel. Die Beispieldaten nutzen jetzt die erlaubten Werte, eine Migration (`Version20261226120000_IncidentSampleCategoriesToAllowedValues`, datenbewegend, kein Klick) stellt bereits geladene Zeilen um (Phishing, Schadsoftware und unbefugter Zugriff → Sicherheitsvorfall, Datenverlust → Datenschutzverletzung, Systemausfall → Ausfall). Nur diese fünf Werte werden angefasst; REST und Import nehmen weiter nur die sechs erlaubten Werte an.
- **Pre-Audit-Check „Risikobeurteilung“ und Fristen in „Mein Tag“.** Als Datum der Beurteilung zählt je Risiko die letzte bestätigte Überprüfung, sonst das Anlegedatum (vorher: „zuletzt geändert“, bei neuen Risiken leer und damit „zu alt“). Der Check wird rot, sobald ein Risiko älter als 12 Monate ist, und nennt die Anzahl. Fristen mit Uhrzeit erscheinen in „Mein Tag“ und in der Workflow-Anzeige mit dem Tag der Organisations-Zeitzone, gleich der Detailseite. Keine Migration.
- **Datenschutz-Abschnitte in Richtlinien (Entscheidung Michel, 26.12.):** Die Einzelfreigabe je Abschnitt entfällt. Sie war in der Oberfläche nie erreichbar (kein Formular, kein Job rief sie auf), es gibt also keine offenen Freigaben und keinen Datenverlust. Die Richtlinie wird wie bisher als Ganzes von CISO oder Leitung freigegeben. Der Text der Abschnitte bleibt unverändert erhalten. Eine Migration entfernt die nicht mehr genutzten Spalten (Status, Freigabe, Ablehnung, Rolle, Sperre) der Tabelle `document_section`; ältere Sicherungen lassen sich weiter einspielen. Das Dashboard-Widget „CISO-Berichtswesen“ zeigt die Kachel „DSB-Vetos“ nicht mehr. Die Prüfung „DSB bestellt und Auftrag dokumentiert“ sucht den Abschnitt jetzt in der Mitarbeiterrichtlinie (`acceptable_use`), wo er erzeugt wird, und verlangt keine Freigabe mehr.
- **DSB-Stellungnahme vor der Freigabe einer Richtlinie (Entscheidung Michel, 26.12.):** Enthält eine Richtlinie Datenschutz-Abschnitte und ist ein DSB bestellt (und das Modul Datenschutz an), lässt sich die Richtlinie erst freigeben, wenn der DSB zum aktuellen Text eine Stellungnahme festgehalten hat (Karte auf der Dokumentseite, Eintrag in „Mein Tag“). Sie berät nur, freigeben dürfen weiter CISO und Leitung; nach einer Textänderung wird sie neu verlangt. Ohne bestellten DSB oder mit gültiger Begründung „keine Benennungspflicht“ wird nichts verlangt, eine Ein-Personen-Organisation mit beiden Rollen hält erst die Stellungnahme fest und gibt dann frei. Migration `Version20261226140000` legt vier Spalten an `document` an; schon freigegebene Richtlinien bleiben unberührt.
- **Neue Nachweis-Version erreicht alle verknüpften Erfüllungen:** Wird eine neue Version eines Dokuments veröffentlicht, das als Nachweis direkt an Erfüllungen hängt (Zertifikat, Richtlinie), werden diese Erfüllungen jetzt in allen Normen markiert („Nachweis veraltet“) und je eine Wiedervorlage unter Nachweis-Prüfung angelegt; bisher erreichte es nur Kontrollen. Erfüllungsgrade ändern sich dadurch nicht. In „Mein Tag“ (ISB, CISO, Person, die die Version hochgeladen hat) erscheint die Gruppe „Nachweis-Reverifizierung“ jetzt zugeklappt mit Zähler statt aufgeklappt. Wer eine Richtlinie mit vielen verknüpften Anforderungen neu veröffentlicht, sieht entsprechend viele Wiedervorlagen; sie werden einzeln bestätigt. Keine Migration.
- **Korrekturmaßnahmen bearbeiten (Entscheidung Michel, 25.12.):** Bearbeiten dürfen nur Manager (damit auch ISB, CISO, DSB, Risiko- und Compliance-Manager, Admins) und die verantwortliche Person der Maßnahme. Anlegen bleibt für alle offen. Eine Ein-Personen-Organisation braucht nichts einzustellen, weil ihre Rolle ohnehin Manager einschließt. Wer bisher mit der reinen Rolle Benutzer fremde Maßnahmen bearbeitet hat, sieht den Knopf nicht mehr; die Verantwortliche oder der Verantwortliche wird in der Maßnahme eingetragen. Keine Migration.
- **Kennzahlen im Auditoren- und Leitungs-Dashboard.** „Nachweisabdeckung“ zählt Maßnahmen mit hinterlegtem Dokument (vorher:
  mit Überprüfungsdatum), „Audits“ zählt alle durchgeführten Audits des Jahres (vorher nur den Altstatus `completed`). Die
  Zahlen können sich dadurch ändern; die Rollenliste zeigt jetzt auch die Inhaber der Systemrollen.
- **Richtlinien-Assistent, Schritt „Organisation & Geltungsbereich“: nur noch das Scope-Statement (keine Migration, kein Befehl).** Der Name der Organisation kommt aus dem Organisationsdatensatz (Rechtsname, sonst Name) und wird dort geändert; die Felder „Hauptadresse“ und „In-Scope-Standorte“ sind entfallen, weil sie in keinen Text und keine Prüfung gelangten. Ein in einem älteren Lauf getippter Name zählt nur noch, wenn der Datensatz keinen hat. Die BSI-Texte nennen keine Risikoappetit-Stufe mehr, sondern das Risikoregister; „Nach höchstens N Fehlversuchen“ heißt jetzt „Spätestens nach N Fehlversuchen“. Bestehende erzeugte Richtlinien erhalten einmalig den Vorschlag „Wortlaut der Vorlage überarbeitet“.

- **Richtlinien-Generator, Restbefunde der Personenprüfung (12.25.):** (1) Vorschlag „Richtlinie überarbeiten“ nennt jetzt eine Handänderung am Text (Datum) und sagt, was damit geschieht: bei freigegebener Fassung bleibt sie als Vorgänger gültig und der neue Entwurf übernimmt sie nicht (am Entwurf steht `_predecessor_hand_edited_at`), bei einem Entwurf bleibt der geänderte Text, neue Werte müssen von Hand nachgezogen werden. (2) Leitlinie §7 nennt keine getippte Risikoappetit-Stufe mehr, sondern verweist auf die Festlegung im Risikoregister; die Wizard-Eingabe bleibt für die Konsistenzprüfung und Vorlagen-Presets, steht aber in keinem Text. (3) Die Texte sagen nicht mehr „im Tool“ und „Mein Tag“; „rechtzeitig“ im IT-Betrieb heißt jetzt „innerhalb der festgelegten Frist“. (4) NIS-2-Leitlinie: Die DVO (EU) 2024/2690 gilt unmittelbar nur für die Arten von Einrichtungen in ihrem Art. 1; für andere ist sie als Maßstab übernommen. (5) Die ISO-27701-Zeile der Normtabelle ist als Fassung 2019 mit „nicht an der Norm geprüft“ gekennzeichnet. Folge für Betreiber: Bestehende erzeugte Richtlinien erhalten einmalig den Vorschlag „Wortlaut der Vorlage überarbeitet“.

- **Richtlinien-Assistent: die Anwendbarkeit der Annex-A-Controls wird erst beim Abschluss des Laufs in die Anwendbarkeitserklärung (SoA) geschrieben (keine Migration, kein Befehl).**
  Bisher schrieb schon der Schritt „Risikoklassifizierung“ in `Control.applicable`; ein abgebrochener Lauf oder eine Vorschau (Sandbox) änderte die SoA, und die vorbelegten Schalter überschrieben von Hand gesetzte Werte. Jetzt schreibt nur ein abgeschlossener, nicht als Vorschau gestarteter Lauf. Ein Control, das jemand in der SoA mit Begründung ausgeschlossen hat, wird nicht wieder auf „anwendbar“ gestellt; ein neu ausgeschlossenes bekommt den Lauf als Begründung („im Richtlinien-Assistenten als nicht anwendbar markiert, Begründung ergänzen“). Die SoA-Seite bleibt der Ort, an dem Anwendbarkeit mit Begründung gepflegt wird.
- **Richtlinien: eine später hinzugekommene Norm gehört in den Text (keine Migration, kein Befehl).**
  Wer nach dem letzten Assistentenlauf als NIS-2- oder DORA-pflichtig eingestuft wurde (oder das Datenschutzmodul einschaltete), bekam beim Erzeugen einer einzelnen Richtlinie nur die Normen des alten Laufs. Jetzt gilt der alte Lauf **plus** die Normen, denen die Organisation heute unterliegt; dieselbe Auswahl bestimmt, ob eine freigegebene Richtlinie als überholt gilt. Eine neue Normeinstufung führt deshalb einmal zum Vorschlag „Wortlaut der Vorlage überarbeitet“ für die betroffenen Richtlinien, freigegebene Fassungen bleiben bis zur Annahme unverändert. Eine Norm, der die Organisation nicht mehr unterliegt, wird nicht still entfernt.
- **Richtlinien: ein Weg für Ausnahmen (keine Migration, kein Befehl).**
  Die Leitlinie (Abschnitt Ausnahmen) nennt jetzt den einen Weg: eine Ausnahme ist eine befristete Risikoakzeptanz im Risikoregister, genehmigt nach der Risikomethodik; das Risikoregister ist das „Ausnahme-Register“ (ein anderes gibt es im System nicht). Die themenspezifischen Richtlinien (Mitarbeiter, Zugriff, Kryptografie, physische Sicherheit, IT-Betrieb, Vorfälle, Entwicklung) verweisen nur noch darauf, statt eigene Genehmiger oder Fristen zu nennen. Bereits erzeugte Richtlinien bekommen einmal den Vorschlag „Wortlaut der Vorlage überarbeitet“; freigegebene Fassungen bleiben bis zur Annahme unverändert.
- **Richtlinien: die Annex-A-Tabelle nennt nur, was der Text trägt, und es fehlt keine Kontrolle mehr (Datenmigration, kein Befehl).**
  Die Mitarbeiterrichtlinie nannte A.8.20 bis A.8.24, ihr Abschnitt verweist dafür aber nur auf die IT-Betriebs- und die Kryptografie-Richtlinie; die IT-Betriebsrichtlinie nannte A.5.7 und A.5.28, die die Vorfallrichtlinie trägt. Diese Zuordnungen entfallen. Neu im Text und in der Tabelle: A.5.35 (unabhängige Überprüfung) und A.5.36 (Prüfung der Einhaltung) in der Leitlinie, A.8.18 (Dienstprogramme) in der Zugriffsrichtlinie, A.8.6 (Kapazität), A.8.34 (Prüfungen an laufenden Systemen) und A.5.37 (dokumentierte Betriebsabläufe) in der IT-Betriebsrichtlinie. Die Migration setzt die Kontrollen der vier Vorlagen; bereits erzeugte Dokumente behalten ihre Verknüpfungen, die Richtlinien bekommen einmal den Vorschlag „Wortlaut der Vorlage überarbeitet“.

- **Richtlinien-Assistent: Mitarbeiterrichtlinie in zwei Teile, DORA-Unternehmen ohne NIS-2-Sätze (keine Migration, kein Befehl).**
  Die „Richtlinie zum Umgang mit Informationen und Werten“ hat jetzt Teil A „Was für alle Beschäftigten gilt“ (Abschnitte 4 bis 19, ohne Normbausteine rund 1320 Wörter) und Teil B „Verfahren und Verantwortlichkeiten“ (Abschnitte 20 bis 35, rund 1200 Wörter) hinter dem gemeinsamen Anfang (Abschnitte 1 bis 3, rund 290 Wörter). Die Abschnitte sind umsortiert und neu nummeriert, kein Satz wurde gekürzt; die Normtabelle führt die neuen Nummern. Bestätigen müssen alle Beschäftigten Teil A; wer eine in Teil B genannte Rolle innehat, nimmt Teil B für diese Rolle zur Kenntnis. Das System führt weiter eine Bestätigung je Dokument und Version, einen eigenen Nachweis für Teil B gibt es nicht, weil die Rollen dort Verantwortungen und keine Systemrollen sind. Bereits erzeugte und freigegebene Fassungen bleiben unverändert und gelten mit ihren Bestätigungen weiter; sie bekommen einmal den Vorschlag „Wortlaut der Vorlage überarbeitet“.
  Wer im Assistenten **DORA** wählt (gemeint: Finanzunternehmen), bekommt keine NIS-2-Sätze und keine NIS-2-Zeilen in der Normtabelle mehr: § 28 Abs. 6 Nr. 1 BSIG (gelesen am 2026-12-25, Stand BGBl. 2026 I Nr. 364) nimmt solche Unternehmen von §§ 30, 31, 32, 35, 36, 38 und 39 BSIG aus, DORA ist lex specialis zur Richtlinie (EU) 2022/2555 (Erwägungsgrund 16 der Verordnung (EU) 2022/2554, Art. 4 Abs. 1 der Richtlinie), und die Durchführungsverordnung (EU) 2024/2690 betrifft nur andere Einrichtungsarten. Wer zugleich Pflichten außerhalb des Finanzteils hat, steht hier nicht belegt da und muss das fachlich entscheiden.

- **Sieben veraltete Seeder entfallen** (`app:policy-wizard:seed-bcm|bsi|c5|iso27701|nis2|soc2|tisax`). Sie waren seit 3.11 als
  ersetzt markiert (die verwobenen ISO-Richtlinien liefern die Normabschnitte zur Laufzeit); bereits angelegte Vorlagen
  bleiben unverändert. Eine Handlung ist nicht nötig; Skripte, die diese Befehle aufrufen, entfernen sie.
- **Richtlinie zu Sicherheitsvorfällen: eine Meldekette je Normenauswahl, DSGVO-Fristen im Text (keine Migration, kein Befehl).**
  Gelesen am 2026-12-25 bei gesetze-im-internet.de (BSIG vom 2.12.2025, BGBl. 2025 I Nr. 301, zuletzt geändert durch Art. 2 G v. 30.11.2026, BGBl. 2026 I Nr. 364): § 28 Abs. 6 Nr. 1 nimmt Finanzunternehmen nach DORA aus §§ 30, 31, 32, 35, 36, 38 und 39 BSIG aus.
  Wer im Assistenten NIS-2 **und** DORA wählt, bekommt deshalb nur noch die DORA-Meldekette (Fristen nach der Delegierten Verordnung (EU) 2025/301 Art. 5); die NIS-2-Kette gibt es nur noch ohne DORA und folgt dem Wortlaut von § 32 BSIG
  (frühe Erstmeldung binnen 24 Stunden, Meldung mit Bewertung binnen 72 Stunden, Zwischenmeldung auf Ersuchen, Abschlussmeldung nach einem Monat oder Fortschrittsmeldung; Unterrichtung der Empfänger nach § 35 nur auf Anordnung bzw. in den dort genannten Sektoren).
  Mit der DSGVO-Auswahl nennt der Text Art. 33 und 34 mit ihren Fristen (unverzüglich und möglichst binnen 72 Stunden, Benachrichtigung der Betroffenen bei hohem Risiko, Auftragsverarbeiter melden „sofort“).
  „Unverzüglich“ bleibt ein Rechtsbegriff ohne Stundenzahl; Beschäftigte, Lieferanten und Auftragsverarbeiter melden „sofort“ (wie schon im Meldeweg-Paket).
  Nicht bewiesen und deshalb nicht im Text: ob eine Organisation mit DORA-Auswahl in der Praxis auch außerhalb des Finanzteils NIS-2-Pflichten hat (der Fußtext zum Vorrang der DORA weist darauf hin), und die Risikomanagement-Abschnitte nach NIS-2 (§ 30 BSIG), die für DORA-Unternehmen ebenfalls entfallen — sie stehen weiter in den Richtlinien.
  Bereits erzeugte Richtlinien ändern sich nicht von selbst. Jede erzeugte Richtlinie merkt sich jetzt, aus welchem Wortlaut der Vorlage sie stammt; weicht er ab, erscheint ein Vorschlag „Wortlaut der Vorlage überarbeitet“ (Vorschläge). Richtlinien, die vor dieser Version erzeugt wurden, bekommen ihn einmal; ein Annehmen erzeugt einen neuen Entwurf, die freigegebene Fassung gilt bis zur Freigabe weiter.

- **Richtlinien: ein Meldeweg aus dem Sicherheitsprofil, „sofort“ statt „unverzüglich“ bei Meldungen von Beschäftigten (keine Migration, kein Befehl).**
  Unter „Sicherheitsprofil“ (`/policy-profile`) gibt es den Wert „Meldeweg für Sicherheitsereignisse“ (Rufnummer, Postfach oder Seite; eine Zeile, höchstens 200 Zeichen).
  Die ISO-Richtlinientexte nennen ihn überall gleich, statt von „bekannten Meldewegen“ zu sprechen. Ist er nicht gesetzt, steht „[zu ergänzen: isms.report.channel]“
  im Text, und die Richtlinie lässt sich nicht freigeben, bis er gesetzt und der Text neu erzeugt ist. Meldungen von Beschäftigten und Lieferanten gelten „sofort“
  (Leitlinie, Abschnitt Zeitbegriffe), weil mit ihrer Kenntnis die gesetzlichen Fristen laufen; „unverzüglich“ bleibt für das, was die Organisation Behörden schuldet.
  Bereits freigegebene Richtlinien ändern sich nicht von selbst: Wert setzen, Richtlinie neu erzeugen (Überarbeitungsvorschlag) und freigeben.

- **Richtlinien-Freigabe: eine Wahrheit, nur definierte Rollen (Migration `Version20261225120000_PolicyTemplateApproverRolesDefined`, läuft automatisch).**
  Freigeben und Veröffentlichen einer Richtlinie bleibt bei CISO oder Leitung (ROLE_CISO, ROLE_TOP_MGMT; Admins über den CISO).
  Die Auswahl „Freigabe“ im Richtlinien-Assistenten bot bisher Konzern-CISO, DSB und Admins an, also Personen, die nicht
  freigeben konnten, und nicht den CISO und die Leitung. Sie bietet jetzt genau die an, die freigeben dürfen. Die
  Freigabeketten der Richtlinienvorlagen nannten Rollen, die es nicht gibt (HR, Recht, Einkauf, Facility, OT, Technik,
  Revision); die Migration entfernt sie, ist keine Rolle übrig, steht der CISO da. Freigegebene Richtlinien ändern sich nicht.


- **Risiko: „Letzte Überprüfung“ (Migration läuft automatisch).** Neue Spalte `risk.last_review_date`; sie wird nur von
  „Review bestätigen“ gesetzt. Bestehende Risiken zeigen „noch nicht überprüft“, bis das einmal bestätigt wurde. Beispieldaten
  verschieben ihre Daten auf das heutige Datum und tragen nur noch gültige Statuswerte; das Vorstands-Dashboard zählt
  Vorfälle und Audits des Kalenderjahres aus denselben Quellen wie die Kennzahlen.
- **Erfüllung: über ISO 27001 abgeleitete Zuordnungen zählen nur noch, wenn sie zentral geprüft sind (Wirkung je Framework unten).**
  4174 Paare (Herkunft `derived_iso27001_pivot`, Konfidenz mittel) flossen bisher still in die berechnete Erfüllung ein,
  obwohl der Katalog sie nur als Hinweis beschreibt. Jetzt zählt ein abgeleitetes Paar nie automatisch; es bleibt als
  Hinweis sichtbar („abgeleitet, zählt nicht“ an der Anforderung und in der Zuordnungsliste). Es zählt nur, wenn es
  geprüft ist (Prüfstatus `approved`, mit Belegstellen in der Begründung). Geprüft wurden alle C5:2026-, NIS-2-Art.-21-
  und DORA-Paare auf den Volltexten (NIS-2-Richtlinie und DORA-Verordnung aus `docs/compliance/rechtstexte/`, C5:2026-
  und Grundschutz++-Katalog aus `fixtures/library/catalogues/`): zwei unabhängige inhaltliche Urteile, nur bei beiden
  „trägt“ ist das Paar bestätigt; „geht zu weit“ bleibt Hinweis; Paare mit anderem Thema sind entfallen
  (`fixtures/library/mappings/derived_review_v1.json`, erzeugt durch `scripts/library/derive_gspp_pivot_mappings.py`).
  Die Prüfung ist modellgestützt und eine Stichprobe nach Kenntnis der Prüfer wert, kein Gutachten.
  - **C5:2026:** 72 von 559 Paaren je Richtung bestätigt, 133 entfallen, 354 bleiben Hinweis.
  - **NIS-2 Art. 21:** 60 von 159 bestätigt, 8 entfallen, 91 bleiben Hinweis.
  - **DORA:** 34 von 176 bestätigt, 28 entfallen, 114 bleiben Hinweis.
  - **C5:2020 (928 Paare) und TISAX (265):** bleiben Hinweis, es liegt kein dokumentierter Volltext vor, gegen den man
    prüfen könnte.
  Folge nach dem Deploy: Anforderungen dieser fünf Frameworks, deren Wert nur aus nicht bestätigten Paaren kam, stehen
  wieder auf „nicht begonnen“; Handbewertungen, Overrides und Werte aus Kontrollen, Datensätzen, Reifegrad oder
  amtlichen Zuordnungen ändern sich nicht, die Quote der Frameworks sinkt entsprechend. Es gibt keine Migration: der
  Mapping-Import (Admin > Compliance > Zuordnungen laden) setzt Prüfstatus und entfernt entfallene Paare, der Nachtlauf
  `app:compliance:refresh-fulfillments` setzt die Werte zurück. Erst danach stimmen die Zahlen.
- **Geschäftsprozess: Nachfolger werden aus den Vorgängern abgeleitet (Migration, automatisch nach dem Deploy).** Eine
  Abhängigkeit wird nur noch einmal erfasst, beim abhängigen Prozess unter „Vorgänger“; die Nachfolger-Anzeige am
  Vorgänger folgt daraus und ist nur lesbar. Die Migration überträgt Paare, die bisher nur auf der Nachfolger-Seite
  standen, in die Vorgänger-Liste des abhängigen Prozesses und entfernt die alte Tabelle. REST: `downstreamProcesses`
  ist nur noch lesbar (Schreiben über `upstreamProcesses` am abhängigen Prozess).
- **Geschäftsprozess: eine Vorgänger-Liste statt zwei (Migration, automatisch nach dem Deploy).** Neben der Liste, die
  Formular und Prozessseite nutzen (`business_process_dependencies_upstream`), gab es eine zweite, nirgends gelesene
  (`business_process_dependencies`). Die Migration übernimmt ihre Paare in die genutzte Liste und entfernt sie.
  Krisenteam: „Ausreichend konfiguriert“ zählt jetzt auch die Personen-Liste (das Formular schreibt nur sie).
- **Krisenteam und BC-Pläne: eine Liste statt zwei (Migration, automatisch nach dem Deploy).**
  Das Krisenteam-Formular schrieb die Pläne in eine eigene Tabelle (`crisis_team_bcp`), die Planseite las eine andere
  (`bc_plan_crisis_team`); ein dort gesetztes Team war auf dem Plan nicht zu sehen. Die Migration übernimmt alle Paare
  in die Liste des Plans und entfernt die alte Tabelle; es geht nichts verloren. Im Krisenteam-Formular steht das Feld
  „BC-Pläne“ jetzt auf dieser einen Liste.

- **Löschanfrage (Art. 17): Personen ohne Konto anonymisieren (keine Migration, kein Befehl).**
  Auf einer Löschanfrage mit geprüfter Identität gibt es die Aktion „Personen ohne Konto anonymisieren“: Personen-
  Datensätze mit derselben E-Mail der Organisation verlieren Name, Kontaktdaten, Badge und Notizen, im Zutrittsprotokoll
  bleiben Zeit, Ort und Art des Zutritts. Nichts wird gelöscht; Personen mit Benutzerkonto werden übersprungen (Konto
  über die Benutzerverwaltung löschen).

- **Richtlinien-Assistent: keine Freigabe mit offenen Werten, kein „A.5.34-Verweisdokument“ mehr (Migration `Version20261225100000_RetireThinA534HostTemplate`, läuft automatisch).**
  Eine erzeugte Richtlinie, in der noch „[zu ergänzen: …]“ steht, lässt sich nicht freigeben; die Meldung nennt die
  fehlenden Werte. Abhilfe: Wert im Organisationsprofil oder am Datensatz eintragen und die Richtlinie neu erzeugen,
  oder die Stelle im Text von Hand ausfüllen (Einreichen zur Prüfung bleibt möglich). Das Verweisdokument zu A.5.34 wird
  nicht mehr erzeugt (es nannte Dokumente, die es nicht gibt); die Maßnahme trägt die Richtlinie zum Datenschutz und zu
  rechtlichen Anforderungen, und die Prüfung „A.5.34“ im Compliance-Assistenten verlangt jetzt deren Freigabe. Bereits
  erzeugte Verweisdokumente bleiben unberührt und können auf der Dokumentseite archiviert werden.

- **Risikoakzeptanz verlangt einen freigegebenen Risikoappetit (keine Migration, kein Befehl).**
  Ist das Modul „Risikoappetit & Toleranz“ aktiv und gibt es für den Mandanten keinen aktiven Appetit, wird ein
  Akzeptanzantrag abgelehnt (bisher galt das Risiko still als akzeptabel). Wer schon Annahmen hat, behält sie und ihre
  Nachweise unverändert. Abhilfe: unter Risiken > Risikoappetit einen Appetit anlegen und von Leitung oder CISO
  freigeben lassen; ohne das Modul ändert sich nichts.

- **Richtlinien-Assistent: eine Freigabe über den Dokument-Lebenszyklus (keine Migration, kein Befehl).**
  Ein Lauf über alle Themen reicht jede erzeugte Richtlinie jetzt zur Prüfung ein (`draft` → `in_review`); freigeben
  (CISO oder Leitung) und veröffentlichen (zweite Person) läuft wie bei Einzelrichtlinien. Die zweite Kette
  „Policy Approval (W3)“ und der Befehl `app:seed-policy-approval-workflow` entfallen, ebenso
  `app:seed-incident-workflows`; auf einer Instanz ohne diesen Seed wurde die Freigabe bisher still übersprungen.
  Bereits laufende oder abgeschlossene W3-Ketten und ihr Verlauf bleiben unverändert und laufen über
  Admin > Workflows weiter. Die Prüfung „Jede Richtlinie ist freigegeben“ im Compliance-Assistenten zählt
  Entwürfe und Richtlinien in Prüfung als offen und verlangt nicht mehr beide Rollen (CISO und Leitung).

- **Einstellungen der Organisation: ein Speicher, DPO-Freigabe für Weitergaben (S47, keine Migration).**
  „Die Organisation unterliegt der DSGVO“ (`org.is_gdpr_subject`) liegt nur noch in den Richtlinien-Einstellungen; die
  Freigabe-Rolle der Richtlinienabschnitte las bisher ein zweites, nie beschriebenes Feld, sodass DSGVO-Abschnitte
  ohne Datenschutzbeauftragte an die CISO gingen. Wer das Kennzeichen gesetzt hat, behält die DSB-Freigabe jetzt wirklich;
  der Block `org` in den Mandanten-Einstellungen und in Backup-Dateien wird ignoriert. Assistent-Verbindung (MCP),
  Schreiben, OAuth und Online-Geocoding (samt Adresse) schalten nur noch die zugewiesene Datenschutzbeauftragte bzw. der
  Datenschutzbeauftragte oder der Super-Admin ein, wie beim externen KI-Endpunkt; Ausschalten bleibt jedem Admin. Das
  Schreiben über MCP ist standardmäßig aus (bereits gespeicherte Auswahl bleibt). Die NIS-2-Schwellen
  (Admin > Incident-SLAs) sind auf 100 Mio. EUR und 1 Mio. Personen begrenzt und kommen nicht mehr aus einer
  Backup-Datei; manuelle MRIS-Kennzahlen nehmen nur bekannte KPIs mit Werten im Bereich (Prozent 0–100) und stehen im
  Audit-Log; der Datenexport enthält keine Schlüsselfelder aus JSON-Spalten (`ai.api_key`). Der MRIS-Schalter der
  Organisationsbearbeitung steht im Audit-Log und ändert sich nicht, wenn die Anfrage das Feld nicht mitschickt.
  Nachtrag: KI-Adresse und -Modell werden nur im Modus „extern“ gespeichert (höchstens 255 Zeichen), der Audit-Eintrag der
  KI-Einstellung zeigt Vorher und Nachher, ein nach einem Restore nicht entschlüsselbarer KI-Schlüssel gilt als „nicht
  konfiguriert“, der externe KI-Abruf folgt keinen Weiterleitungen, und eine Backup-Datei bringt nur bekannte
  Unterschlüssel der Blöcke `organisation` und `mris` mit.
  **S46:** Zwei Schreiber derselben Organisation können die Kette nicht mehr gabeln (Sperre je Kette, Signieren und
  Einfügen in einer Transaktion), die Prüfung toleriert Verknüpfungen auf irgendeine ältere Zeile nur noch für Einträge
  von vor S46, meldet Einträge ohne Signatur inmitten einer signierten Kette (`unsigned_row`), und Rollen- und
  Rechteänderungen, Konto-Anlage und -Verknüpfung per Azure-Anmeldung sowie jede Löschung durch die Aufbewahrung
  (`audit_log_purge`) stehen im Audit-Log. `app:audit-log:resign` prüft vorher die Ketten und bricht bei Brüchen ab;
  nach einem Schlüsselwechsel mit `--accept-breaks` aufrufen (der Lauf steht als `audit_log_resigned` im Log). Geheime
  Werte (Schlüssel, Secrets, verschlüsselte Felder, Webhook-Ziele) stehen auch in verschachtelten Feldern nur als `***`
  im Log.
  **S46 (Folge):** Das Audit-Log ist append-only (ein Eintrag wird nie geändert, nur durch die Aufbewahrung gelöscht);
  Kontaktfelder von Lieferanten, Interessierten Parteien und Schulungsteilnehmern stehen nicht mehr im Log; die
  Lifecycle-Historie von Datenschutzvorfällen und Betroffenenanfragen sehen nur noch, die den Datensatz selbst sehen
  dürfen; der Schnellfilter „kritisch“ im Monitoring funktioniert wieder.
  **S46 (Kettenende):** Die Nachtprüfung erkennt auch, wenn die neuesten Einträge einer Kette gelöscht wurden (Kopfmarke je
  Kette, kein Betreiberschritt). Ketten ohne Marke bekommen sie bei der ersten sauberen Nachtprüfung nach dem Update.
  **S46 (Abdeckung):** Änderungen an Benutzern, Rechte-Zuordnungen, API-Token, Benachrichtigungsregeln, Einstellungen,
  Datenschutz-, Audit- und Dokumentakten stehen jetzt im Audit-Log (Passwörter, Token und Geheimnisse maskiert, beim Anmelden
  entsteht kein Eintrag). Bei Sammellöschung schreibt nur noch der Stapel-Eintrag.
- **S48 (Links ohne Anmeldung, keine Migration):**
  - **Installer-Token:** Der Token in `var/setup-token` gilt 90 Tage ab Schreiben der Datei, danach öffnet er nichts mehr.
    Ein älterer Token ist mit diesem Update sofort abgelaufen: als Super-Admin unter Administration → System →
    Quick-Fix-Settings „Link erzeugen“ drücken und den neuen Link **vor dem nächsten Update** aufbewahren; „Token erneuern“
    ersetzt ihn jederzeit. Jede Benutzung des Tokens für eine schreibende Quick-Fix-Aktion steht im Audit-Log
    (`quick_fix.token_used`, Erneuern: `quick_fix.installer_token_rotated`). Der Link mit `?token=` setzt das Cookie und
    leitet auf `/quick-fix` ohne Token um; ein Proxy kann den Token zusätzlich im Header `X-Quick-Fix-Token` mitgeben.
  - **Trust-Center- und Fragebogen-Link** antworten 404, wenn die Organisation abgeschaltet ist oder das Modul fehlt
    (Trust Center: `compliance`, Fragebogen: `suppliers`); jeder Zugriff steht als Zeile `public_link.access` im Anwendungslog
    (ohne IP und Token). Ein offener Fragebogen hat die Aktion „Link ersetzen“: der alte Link gilt sofort nicht mehr, die
    90 Tage beginnen neu.
  - **Wiederherstellung** übernimmt nie einen Link aus der Datei, auch nicht die instanzweite: Trust-Center-Freigabe, Token
    und Ablauf sowie Fragebogen-Token bleiben live; ein von der Wiederherstellung neu angelegter Fragebogen hat einen toten
    Link („Link ersetzen“) und ein neu angelegtes Trust Center ist aus. Nach einer Komplettwiederherstellung auf leere
    Datenbank Links neu ausgeben.
- **Einladung und „Passwort vergessen“ (Migration `users.password_link_hash`/`password_link_expires_at`, nichts zu tun):**
  Ein neues Konto ohne eingetipptes Passwort bekommt per E-Mail einen Link zum Festlegen (7 Tage, einmal benutzbar); auf der
  Benutzerseite gibt es „Einladung senden“ (ersetzt den alten Link). Die Anmeldeseite hat „Passwort vergessen?“ (Link 2 Stunden,
  höchstens ein Link je 5 Minuten, drei Anfragen je 15 Minuten; die Antwort verrät nie, ob die Adresse ein Konto hat). Konten mit
  externer Anmeldung (Azure, OIDC, SAML) bekommen nie einen Link. Voraussetzung ist ein funktionierender Mail-Versand
  (`MAILER_DSN`); ohne ihn zeigt die Benutzerverwaltung „Einladung konnte nicht gesendet werden“. Jeder Link und jede Benutzung steht im
  Audit-Log (`user.password_link_issued`, `user.password_link_used`), nie der Link selbst. CSV-Import mit leerer Passwortspalte legt
  weiter ein unbekanntes Zufallspasswort an; die Person nutzt „Passwort vergessen?“.
- **Ein neues Passwort beendet alle API-Token des Kontos; zwei unbenutzte Spalten entfallen (Migration, nichts zu tun):**
  Wer sein Passwort ändert (Profil, durch einen Administrator, „Passwort vergessen?“, Einladung, Import), verliert damit alle API-Token,
  Assistenten-Token und verbundenen Apps; sie müssen neu angelegt oder neu verbunden werden. Bisher endeten nur die OAuth-Verbindungen,
  von Hand angelegte Token blieben. Das erneute Hashen desselben Passworts beim Login beendet nichts. Das Formular sagt es am
  Passwortfeld. Die Anfrage zum Zurücksetzen selbst wird
  erst nach der Antwort bearbeitet, damit die Antwortzeit nicht verrät, ob die Adresse ein Konto hat. Die Spalten
  `tenant.financial_year_start_month` und `tenant.api_rate_limit_per_minute` (nie gelesen, nie editierbar) werden entfernt; eine
  Sicherungsdatei, die sie noch enthält, lässt sich weiter einspielen.

## Upgrade auf 4.x (von 3.16.1)

Gilt für jede Instanz, die von 3.16.1 (oder älter) auf 4.0.0, 4.1.0 oder den aktuellen Stand wechselt; in einem Zug
und ohne Zwischenstopp. Wer schon auf 4.0.0 oder 4.1.0 läuft, liest nur die Einträge, die zu seiner Version
dazugekommen sind (Stichwort unten). Die Abschnitte sind in der Reihenfolge angeordnet, in der Betreiber sie brauchen:

| Abschnitt | Wann | Inhalt |
|---|---|---|
| Überblick und Automatik | vor dem Update lesen | Migrationen, neue Funktionen, Update-Schritte ohne Klick |
| Vor dem Update | vor dem Deploy | Quick-Fix-Link, Umgebungsvariablen, Webserver- und Docker-Regeln, Cron |
| Direkt nach dem Update | nach dem Deploy | Neu anmelden, Rollen zuweisen, Einstellungen prüfen |
| Brechende Änderungen | wenn REST, MCP oder API-Tokens genutzt werden | Clients und Integrationen anpassen |
| Geändertes Verhalten | zur Kenntnis, bei Rückfragen von Anwendern | Rechte, Fristen, Exporte, Löschen, Berichte, Betrieb |
| SSO | wenn Single Sign-on genutzt wird | `DEFAULT_URI`, Rollen-Mappings, Azure, SAML, OIDC |

Einträge nach Version: bis 4.0.0 sind es 35 Migrationen, bis 4.1.0 weitere 5, seitdem weitere 3
(Mandanten-Kontakt, gehashte öffentliche Token, OAuth-Anschluss); insgesamt **44 neue Migrationen**, alle über `/quick-fix`
oder automatisch nach dem Deploy (siehe „Update-Schritte laufen jetzt von selbst“).

### Überblick und Automatik

44 neue Migrationen, alle über `/quick-fix`. Vier davon verändern Daten: Freitext-Verantwortliche
werden Personen (`Version20261108100000_OwnerTextToPersons`, danach entfallen die Textspalten),
Nachweisdateien ziehen aus dem Web-Root (`Version20261108140000_ProtectUploads`);
`Version20261109020000_DropWorkflowStepOverlays` löscht die nie angewendeten Schritt-Overrides
(`workflow:*`/`step:*`-Zeilen in `lifecycle_config`);
`Version20261109010000_RequirementMaturityPerOrganisation` legt MRIS-Ist/Soll und das Soll aus
Branchen-Baselines je Organisation an die Erfüllungszeile. Jede Organisation behält den Wert, den sie
bisher sah; auf Mehr-Organisations-Instanzen sind die Werte danach getrennt. Die globale Anforderung
behält nur das TISAX-Katalog-Soll; dafür ist kein Klick nötig.

**Grunddaten für Installationen aus dem Einrichtungsassistenten.** Der Assistent legte das Datenbankschema an, ohne die Grunddaten
der Migrationen zu schreiben, und lud die gewählten Rahmenwerke nicht. Neue Installationen bekommen jetzt beides, samt den 93 Maßnahmen
aus Anhang A und der **MFA-Pflicht** für Admins, Super-Admins und Konzern-CISO. Bestehende Installationen: Richtlinien- und
Benachrichtigungsvorlagen, Branchenpakete und Systemrollen, die ganz fehlen, ergänzt der automatische Update-Lauf (Schritt
„installation_defaults“). Zwei Punkte bleiben Ihre Entscheidung: fehlende Rahmenwerke unter Admin > Compliance laden, und die
MFA-Pflicht prüfen (Admin > Einstellungen > Sicherheit). Sie wird auf bestehenden Instanzen **nicht** von selbst eingeschaltet; nach dem
Einschalten müssen die betroffenen Konten beim nächsten Aufruf einen zweiten Faktor einrichten. Installationen per Migration (Docker-Image, Plesk
über die Kommandozeile) hatten die Grunddaten schon immer.

**Update-Lauf auf Assistenten-Installationen.** Sechs Migrationen galten dort fälschlich als offen; jeder Update-Lauf brach mit
„Duplicate column“ ab. Die Einträge werden beim nächsten Lauf (automatisch, `/quick-fix` oder `doctrine:migrations:migrate`) von selbst
berichtigt. Außerdem liefen nach angewendeten Migrationen die übrigen automatischen Schritte nicht („unbuffered queries“); auch das ist
behoben. Steht auf `/quick-fix` ein fehlgeschlagener Lauf, nach dem Update „Erneut ausführen“ drücken.

**Update-Snapshots (S40).** Kein Klick. Der Datenbank-Abzug vor Migrationen (`var/quickfix-snapshots/`, auch der
logische Ersatz, der früher in `var/backups/` lag) ist jetzt nur für den Web-/Worker-Benutzer lesbar (Ordner 0700,
Dateien 0600) und wird nach 7 Tagen gelöscht (Scheduler `app:snapshots:purge` 03:25, zusätzlich vor jedem neuen
Snapshot); bereits vorhandene alte Abzüge werden beim ersten Lauf abgesichert beziehungsweise entfernt. Wer einen
Abzug länger aufheben will, kopiert ihn vorher weg. Ohne Scheduler räumt der nächste Update-Lauf auf.

**Feststellungsnummer wird Pflicht.** Eine Audit-Feststellung braucht eine Nummer (bisher als „optional“ beschriftet, ein leeres Feld
endete beim Speichern in einem Fehler). Beim Klonen bleibt das Feld leer, die Nummer wird neu eingetragen. Kein Klick nötig.

**claude.ai-Connector (OAuth für MCP, O1).** Neu, standardmäßig aus. Migration
`Version20261203150000_OAuthConnector` (zwei Tabellen, fünf Spalten an `api_tokens`), über `/quick-fix` oder automatisch.
Einschalten: Admin > Einstellungen > KI, „Verbindung über claude.ai und andere Apps erlauben (OAuth)“ (setzt MCP voraus).
Voraussetzung: `DEFAULT_URI` ist die öffentliche https-Adresse, `/.well-known/oauth-*`, `/oauth/register` und
`/oauth/token` sind aus dem Netz erreichbar (Web Application Firewall, Plesk-Regeln). Apps dürfen sich nur mit
Rücksprung-Adressen `https://claude.ai/api/mcp/auth_callback` (ebenso `claude.com`) oder Loopback registrieren; weitere Hosts über die Umgebungsvariable
`OAUTH_ALLOWED_REDIRECT_HOSTS` (kommagetrennt). Die Zustimmungsseite verlangt wie alle Seiten den zweiten Faktor (der Pfad-Präfix `/oauth` ist nicht mehr von der MFA-Pflicht ausgenommen, nur `/oauth/azure`); während einer Benutzer-Übernahme (Impersonation) gibt es keine Zustimmung. OAuth-Zugriffs-Token gelten nur auf `/mcp`. Bestehende Tokens und Clients
(Claude Code, Desktop) ändern sich nicht.
Härtung der OAuth-Verbindung (S41): Migration `Version20261203210000_OAuthGrantAge` (Spalte `grant_started_at`; bestehende
Verbindungen beginnen mit ihrem ältesten Token). Eine Verbindung endet **spätestens 365 Tage nach der Zustimmung**, auch wenn sie
ständig erneuert wird; danach verbindet die Person die App neu. Ein **neues Passwort** (auch Reset, Admin, Import) oder ein
**geänderter zweiter Faktor** (anlegen, entfernen, ersetzen) beendet alle OAuth-Verbindungen der Person, die App fragt neu nach
der Zustimmung; ein erneutes Hashen des Passworts beim Login zählt mit. Von Hand angelegte Tokens bleiben. Das API-Limit zählt
je Verbindung statt je Token. Registrierungen: IPv6 wird auf das /64-Netz zusammengefasst; bei 500 unbenutzten Clients
verdrängen neue die ältesten, statt mit 503 zu antworten. Audit-Einträge `oauth.token_issued`, `oauth.token_refreshed` und
`oauth.exchange_failed` tragen jetzt die Organisation der Person.

**Kryptoinventar (ohne Migration).** Neues Register „Kryptoinventar“ (ISMS > Register, ISO 27001 A.8.24,
NIS-2 Art. 21 (2) h, DORA Art. 9 (4) d) mit Vorschlägen aus dem Protokoll der Schlüsseloperationen und den
Cloud-Diensten, dazu die jährliche Pflicht „Kryptostrategie und Kryptoinventar prüfen“ und je eine Wizard-Prüfung
für ISO, NIS-2 und DORA. Die Erfüllung von A.8.24 usw. kann dadurch neu abgeleitet werden (Nachtlauf). Der
Kryptografie-Richtlinien-Text (Abschnitt 11) nennt Kryptoagilität; bereits veröffentlichte Richtlinien ändern sich nicht.

**Last von „Mein Tag“ und Scheduler (W12).** Keine Migration, kein Klick. „Mein Tag“ braucht auf der Testinstanz
statt 166–326 nun 104–113 Abfragen (kleine Organisation ≈ 45 statt ≈ 118), die Kennzahl
„Frameworks im Vergleich“ (Dashboards, Berichte) eine statt rund 150 Abfragen. Geänderte Nachtzeiten (nur wenn eine eigene Cron-Zeile oder ein
Monitoring daran hängt): `app:risk:schedule-reviews` 05:20 (vorher 05:30), `app:evidence:expire` 05:10 (vorher 05:00),
`app:tisax:purge-old-ip-addresses` sonntags 02:15 (vorher 02:00). Der Scheduler startet eine Aufgabe nicht mehr, solange ihr
voriger Lauf läuft (Sperrdateien in `var/lock/`, muss für den Web-/Worker-Benutzer beschreibbar sein wie der Rest von `var/`;
ohne Sperrverzeichnis läuft alles wie bisher). Im Log erscheint dann „Scheduled task skipped: the previous run is still running“.
Die Alva-Hinweise in „Mein Tag“ werden nur noch für Pflichthinweise (Stufe 1) ausgewertet; die Hinweisliste
(`/alva-inbox`) zeigt weiter alle Stufen. `/asset/qr-labels` druckt höchstens 500 Etiketten je Blatt-Lauf und nur
für die aktive Organisation.

**Update-Schritte laufen jetzt von selbst.** Erkennt die Anwendung neuen Code (Version, neueste Migration
oder Freigabeketten-YAML weichen vom letzten Lauf ab), führt sie aus: ausstehende Migrationen (vorher ein
Snapshot, danach der nicht-destruktive Schema-Abgleich), „Workflow-Definitionen abgleichen“ und den
Upload-Schutz. Auslöser: der Scheduler alle 15 Minuten (`app:update:run`), ohne Worker/Cron der erste
Seitenaufruf nach dem Deploy (nach der Antwort). Ergebnis unter `/quick-fix` („Automatisches Update“) und im
Audit-Log (`system.auto_update.completed|failed`). Ein Fehler wird nicht wiederholt, bis neuer Code kommt
oder jemand dort „Update-Schritte jetzt ausführen“ drückt. **Das heißt: die Migrationen dieses Releases
laufen beim ersten Aufruf nach dem Deploy ohne Klick — Backup vorher.** Wer vor jedem Update erst selbst
bestätigen will, schaltet es unter Admin > Quick-Fix-Einstellungen aus („Update-Schritte nach Deploy
automatisch ausführen“). Weiter manuell bleiben: destruktive Schema-Änderungen, Datenreparatur
(Orphans, Mandanten-Abweichungen, Dubletten), „Als ausgeführt markieren“.

### Vor dem Update

- **`docker-compose.yml` (App plus eigener Datenbank-Container): Dateien vor dem Update sichern.** Diese Datei hob bisher
  nur Cache und Logs auf; hochgeladene Nachweise, Backups, `.env.local` und Logos lagen im Container und gingen beim
  Neuanlegen verloren. Jetzt liegen sie in den Volumes `app_data` und `app_uploads`. Vor `docker compose up`, solange der
  alte Container existiert: `docker cp isms-app:/var/www/html/var ./var-alt` und
  `docker cp isms-app:/var/www/html/public/uploads ./uploads-alt`; danach `uploads`, `backups`, `.env.local` und
  `setup_complete.lock` zurückkopieren. `docker-compose.prod.yml` und das einzelne Image sind nicht betroffen.

- **Quick-Fix-Link sichern (S33):** Migrationen und Schema-Abgleich laufen nicht mehr ohne Anmeldung. Nach
  dem Update als Super-Admin anmelden (Quick-Fix-Seite: „Als Super-Admin anmelden“, danach geht es zurück zum
  Quick-Fix). Falls die Anmeldung nach dem Update scheitert: **vorher** unter Admin > Quick-Fix den
  „Quick-Fix-Link mit Installer-Token“ kopieren (bei Docker „Link erzeugen“, dort gab es noch kein Token) und
  aufbewahren; der Link öffnet den Quick-Fix auch ohne Anmeldung. Ohne Link: Token aus `var/setup-token`
  (Plesk-Dateimanager) auf der Quick-Fix-Seite eingeben.

- **nginx-Regel für alte Upload-Pfade** (Plesk mit „Statische Dateien über nginx“): Dokumente,
  Versionen und Schulungsmaterial liegen jetzt unter `var/uploads/` und sind nur noch über den
  Download mit Rechteprüfung erreichbar. Die Regel aus
  [DEPLOYMENT_PLESK.md, Schritt 2b](docs/deployment/DEPLOYMENT_PLESK.md) jetzt eintragen; sie schadet
  der laufenden Version nicht. Apache erledigt das über `public/.htaccess`.
- **Docker:** `var/` muss ein persistentes Volume sein (`docker-compose.prod.yml`). Ist nur
  `public/uploads` gemountet, verschiebt die Migration nichts und meldet das.
- **Cron:** Alle Hintergrundaufgaben laufen über den Symfony-Scheduler. Alte Einzelzeilen
  (`app:send-…`, `app:kpi-snapshot`, `app:backup:create` usw.) aus der Crontab löschen und durch die
  eine Zeile aus [HOSTING_WORKER.md](docs/user-guide/HOSTING_WORKER.md) ersetzen, sonst laufen
  Aufgaben doppelt.
- **Worker beim Deploy:** Den Worker (`systemctl stop isms-worker`) **vor** `composer install` und
  `cache:clear`/`cache:warmup` anhalten und danach starten. `messenger:stop-workers` nach dem Cache-Neubau kommt zu
  spät; der Worker stürzt mit „Failed opening required var/cache/prod/Container…“ ab und eine laufende Aufgabe
  scheitert. Ablauf: [HOSTING_WORKER.md](docs/user-guide/HOSTING_WORKER.md), „Beim Ausrollen“.
- **Proxy:** Ohne `SYMFONY_TRUSTED_PROXIES` vertraut die Anwendung nur dem eigenen Rechner (Loopback) als
  Proxy; bisher galten auch private Netze. Läuft der Proxy auf demselben Rechner (Plesk-nginx vor Apache) oder
  erreicht die Anwendung die Besucher direkt, ändert sich nichts. Steht der Proxy auf einem anderen Rechner
  (Traefik/nginx im Docker-Netz oder LAN, Load Balancer, CDN), seine Adresse oder sein Netz in
  `SYMFONY_TRUSTED_PROXIES` in `.env.local` eintragen, z. B. `127.0.0.1,172.16.0.0/12`. Sonst sehen
  Anmelde-Drosselung, Audit-Log und Sitzungsliste die Proxy-Adresse und HTTPS wird nicht erkannt. Admin >
  Überwachung > Health, Karte „Umgebung“, Zeile „Proxy-Vertrauen“ nennt den Absender, dessen weitergeleitete
  Header ignoriert wurden.
- **`DEFAULT_URI`** auf die öffentliche Adresse setzen (`https://isms.example.com`). Alle Links,
  die die Sitzung verlassen (Mails, Lieferantenfragebogen, Trust Center, QR-Labels), werden nur noch
  daraus gebaut, nie aus dem Host-Header. Ohne Shell: Admin > Überwachung > Health, Karte „Umgebung“,
  Knopf „… als öffentliche Adresse übernehmen“ (Super-Admin, schreibt `.env.local`).
- **SSO braucht `DEFAULT_URI`:** Steht sie in Produktion noch auf `localhost` oder `http://`, verweigert der
  SSO-Start mit einem Hinweis, statt dem Identity-Provider eine falsche Rücksprungadresse zu schicken; Alva
  zeigt Admins „SSO aktiv, aber keine öffentliche Adresse“ (#1210). Adresse setzen wie oben.
- **`SYMFONY_TRUSTED_HOSTS`** (neu) mit den eigenen Hostnamen als verankerte Muster setzen, z. B.
  `'^isms\.example\.com$,^localhost$'` (localhost für Container-Healthchecks). Andere Host-Header
  bekommen 400. Der Health-Knopf kann den Wert mitsetzen.
- **Webhooks** brauchen ein HMAC-Secret: Kanäle ohne Secret senden nicht mehr (Fehler im
  Zustellprotokoll). Am Kanal unter Benachrichtigungen ein Secret hinterlegen.
- **Docker:** Der Worker im Image arbeitet jetzt auch die Queue `async` ab. Vorher blieben Mails
  liegen; nach dem Update gehen auch die aufgestauten raus.
- **Docker (`docker-compose.prod.yml`):** Was Setup-Assistent und Admin-Seiten in `.env.local`
  schreiben (öffentliche Adresse, erlaubte Hostnamen, Mailversand), liegt jetzt auf dem Volume
  (`var/.env.local`) und übersteht Updates. Bisher ging es beim Neuerstellen des Containers verloren:
  nach diesem Update unter Admin > Überwachung > Health prüfen und fehlende Werte einmal neu setzen.
  Alternativ `DEFAULT_URI` (und bei Bedarf `SYMFONY_TRUSTED_HOSTS`) in der `.env` neben der
  Compose-Datei setzen; der Start übernimmt sie, die Hostnamen werden sonst aus der Adresse abgeleitet.
  Logos und Profilbilder liegen jetzt im Volume `isms_uploads` (wer es schon per Override
  eingebunden hat, behält es). Ohne Volume gingen sie bei jedem Neuerstellen verloren; fehlt ein Bild,
  einmal neu hochladen.
- **Docker (`docker-compose.yml`):** startet jetzt MariaDB 11.4 statt PostgreSQL (auf dem die
  Migrationen ohnehin scheiterten). Variablen `DB_NAME`, `DB_USER`, `DB_PASSWORD` statt `POSTGRES_*`;
  pgAdmin ist entfallen.

### Direkt nach dem Update

- **Von 4.2.0 oder 4.2.1: ausstehende Migration anwenden.** In diesen Versionen fehlte nach einem Update über
  Migrationen die Spalte `lock_version` bei Geschäftsprozessen, Frameworks, Anforderungen und Risikoappetit; diese
  Seiten brachen mit „Unknown column“ ab. `Version20261220010000_MissingVersionColumns` ergänzt sie, Daten ändern
  sich nicht. Neuinstallationen waren nicht betroffen.

- **Alle melden sich einmal neu an.** Das Sitzungscookie hat einen neuen Namen, und alle
  „Angemeldet bleiben“-Cookies sind ungültig. Wer TOTP nutzt, gibt in einer offenen Sitzung beim
  nächsten Klick den Code ein.
  Das gilt auch für den Wechsel von 4.0.0 bis 4.2.1: Symfony 7.4.27 bindet „Angemeldet bleiben“-Cookies an die
  Benutzerquelle (CVE-2026-149632); ältere Cookies sind ungültig, offene Sitzungen laufen weiter.
- **Leitung zuweisen:** Leitungsentscheidungen, Risikoakzeptanzen der Leitung und Workflow-Schritte
  mit `ROLE_TOP_MGMT` gehen nicht mehr ersatzweise an Admins. Ohne Person mit dieser Rolle zeigt das
  Entscheidungsregister „Rolle zuweisen“. `ROLE_ADMIN` erbt die Rolle nicht.
  Alva meldet es zusätzlich auf Benutzerverwaltung und CISO-Dashboard („Keine Leitung benannt“), bis jemand
  die Rolle hat (#1208).
- **Verantwortlichen für das VVT vervollständigen (W13):** Admin > Organisation > Datenschutz hat drei neue Felder
  (E-Mail, Telefon des Verantwortlichen, gesetzlicher Vertreter). Zusammen mit Anschrift, DSB und EU-Vertreter (Art. 27)
  bilden sie den Kopf von VVT-PDF und BfDI-Export (Art. 30 Abs. 1 lit. a). Bestehende Organisationen starten leer
  (Migration `Version20261203120000_TenantControllerContact`, läuft automatisch); fehlende Angaben stehen als „—“ im Export.
- **Risikokriterien billigen:** Die Risikoskala gilt je Organisation (Admin > Risikokriterien,
  Standard 20/12/6). Die automatische Risikoakzeptanz pausiert, bis die Leitung die Kriterien
  gebilligt hat.
- **Mapping-Hub → „Vorschläge importieren“** (bei mehreren Organisationen nur der Super-Admin): lädt
  die neuen Grundschutz++-Paare. Framework laden und Starterpaket sind bei mehreren Organisationen
  ebenfalls dem Super-Admin vorbehalten; Manager sehen einen Hinweis.
- **Cloud-Lieferanten kennzeichnen:** Beim Lieferanten „Cloud-Dienst“ ankreuzen; die Prüfung zu
  ISO 27001 A.5.23 zählt nur so markierte Lieferanten.
- **Personen prüfen:** Einen Freitext-Verantwortlichen ohne passenden Benutzer oder Person legt die
  Migration als neue Person an. Die Personenliste auf Dubletten durchsehen.

- **Datenschutzbeauftragte zuweisen (S28):** `ROLE_ADMIN` erbt `ROLE_DPO` nicht mehr (wie schon
  `ROLE_TOP_MGMT`). Behördenmeldung und Abschluss einer Datenpanne, Betroffenenanfragen bearbeiten und
  abschließen, Einwilligungen prüfen, DSB-Dashboard und Datenschutz-Abschnitte von
  Richtlinien brauchen die Rolle selbst. Admin > Benutzer: der Person, die DSB ist, die Rolle
  „Datenschutzbeauftragte(r)“ geben (auch einem Admin, der das Amt innehat; die Vergabe steht im Audit-Log).
- **Lebenszyklus-Rollen prüfen (S28):** Admin > Lebenszyklus-Overrides nimmt nur noch einen engeren Kreis als
  die Workflow-Definition an (CISO statt Manager, nicht Manager statt CISO). Ältere Overrides, die den Kreis
  erweitert haben, gelten nicht mehr; die Seite zeigt dann wieder die Rollen der Definition.

- **Nachweis-Fremdschlüssel (S29):** `Version20261109210000_EvidenceForeignKeysRestrict` (Quick-Fix
  „Ausstehende Migrationen anwenden“) stellt 22 Fremdschlüssel von `ON DELETE CASCADE` auf RESTRICT um
  (Feststellungen am Audit, Teilnahmen, Kenntnisnahmen, Dokumentversionen, Behandlungspläne am Risiko u. a.).
  Daten ändern sich nicht.

### Brechende Änderungen

- **REST-API und MCP:** Die alten Freitextfelder für Verantwortliche gibt es nicht mehr; Clients
  schreiben die Benutzer-/Personen-Referenz. Schreibzugriff verlangt dieselbe Rolle wie das
  Formular, Felder ausgeschalteter Module werden ignoriert. Melde-, Abschluss- und
  Freigabezeitpunkte sowie `implementationStatus`/Umsetzungsgrad von Controls sind über API und MCP
  nicht schreibbar (Formular, SoA und Massenimport bleiben).
- **API-Tokens** gelten nur auf `/api` und `/mcp`, nie als Sitzung. Schreibende Bearer-Aufrufe
  außerhalb von `/mcp` antworten 405. Ein Token schreibt nur mit „Assistent darf schreiben“, und
  der KI-Assistent schreibt nur, wenn die Organisation es erlaubt
  ([KI-Assistent](docs/user-guide/KI_ASSISTENT_MCP.md)). 20 Fehlversuche in 10 Minuten → 429.
  Tokens laufen höchstens 365 Tage; Tokens ohne Ablauf enden ein Jahr nach Erstellung. Eine
  Rollenänderung widerruft die Tokens der Person. Neue Tokens nur nach voller Anmeldung (nicht über
  „Angemeldet bleiben“).
- **REST-API und MCP, Datenminimierung (S24):** `?pagination=false` gilt nicht mehr — API-Clients
  blättern (`hydra:view` → `next`, höchstens 100 je Seite mit `itemsPerPage`). Zutrittslog
  (`/api/physical_access_logs`) und Krypto-Operationen (`/api/cryptographic_operations`) lesen nur
  Admins; der KI-Assistent bekommt sie nie. Felder ausgeschalteter Module fehlen jetzt auch in der
  Antwort, ein Filter oder eine Sortierung darauf antwortet 400. Der KI-Assistent bekommt Personen ohne
  E-Mail, Telefon, Ausweis, Notizen und Zutrittszeitraum, Lieferanten und interessierte Parteien ohne
  E-Mail und Telefon, und keine Datenpannen, Betroffenenanfragen
  oder Einwilligungen (auch nicht in der Suche) — außer mit der Rolle Datenschutzbeauftragte(r).
  Die Suche wertet `%` und `_` als normale Zeichen.
- **Vier Augen und Freigabeketten über REST/JSON (S27):** `POST /lifecycle/{type}/{id}/transition` nimmt
  `four_eyes_approver_id` nur noch als Wunsch, wen die Anfrage erreichen soll. Ein Vier-Augen-Schritt antwortet
  jetzt **202** (`countersign_requested: true`, `request_id`) und ändert den Status erst, wenn die zweite Person
  die Anfrage angemeldet im Vier-Augen-Posteingang bestätigt; die Sammelaktion meldet die Anfragen unter
  `countersign_requested`. Schritte einer Freigabekette (`workflow_instance`) lehnt der Endpunkt mit 422 ab
  (`approval_chain_step`) — sie werden in der Freigabe selbst entschieden („Mein Tag“, Workflow-Seite).
- **Beim Anlegen festgelegte Werte über REST/MCP (S28):** Wann ein Vorfall oder eine Datenpanne bekannt wurde
  und das Risiko eines Behandlungsplans korrigiert ein Manager nur mit Begründung: Header
  `X-Correction-Reason: <Text>` am PATCH/PUT, sonst 403. Wer ohne Manager-Rolle einen Vorfall, ein Risiko, eine
  Betroffenenanfrage o. Ä. anlegt und sich selbst als Verantwortliche(n) einträgt, bekommt 403 — das Feld leer
  lassen, dann sind die zuständigen Rollen dran.
- **Ausgehende Adressen:** Geokodierer, OIDC-Discovery und Webhooks erreichen keine internen
  Adressen mehr. Ein eigener Nominatim-Dienst im LAN funktioniert deshalb nicht mehr; Web-Push nur zu
  Browser-Push-Diensten (fremde Abos werden beim nächsten Versand abgeschaltet).
- **Obergrenzen für Abfragen (S31):** `/analytics/api/trends?period=` nimmt 1 bis 36 Monate, sonst 400.
  Ein Bericht im Report-Builder hat höchstens 30 Widgets (Speichern mit mehr → 422), Tabellen-Widgets
  höchstens 50 Zeilen. Massenaktionen nehmen höchstens 500 Einträge (`ids`) je Aufruf, sonst 400.
  `limit` der Monitoring- und Aktivitätsseiten liegt zwischen 1 und 1000.

### Geändertes Verhalten

- **DORA-Erstmeldung zählt ab der Einstufung als schwerwiegend (S44, Migration
  `Version20261204200000_DoraMajorClassifiedAt`).** Bisher rechnete das Tool die Erstmeldung immer 24 Stunden ab
  Erkennung. Nach der Delegierten Verordnung (EU) 2025/301 Art. 5 ist sie 4 Stunden nach der Einstufung als
  schwerwiegend fällig, spätestens 24 Stunden nach Kenntnis; liegt die Einstufung später als diese 24 Stunden, gelten
  4 Stunden ab der Einstufung. Das Speichern, das die Einstufung auf „schwerwiegend“ setzt (Formular, REST, MCP,
  Import), hält den Zeitpunkt jetzt fest; Frist, „Mein Tag“, Erinnerungen, SLA-Uhren und der Meldeexport rechnen damit.
  Wurde die Einstufung früher getroffen als eingetragen, trägt ein Manager oder die verantwortliche Person auf der
  Vorfallseite unter „DORA-Meldungen“ den früheren Zeitpunkt mit Grund ein (Audit-Log). **Bestandsvorfälle:** Für
  Vorfälle, die schon vor dem Update als schwerwiegend eingestuft waren, ist kein Zeitpunkt bekannt; sie behalten die
  bisherige Frist (24 h nach Erkennung) und zeigen „Einstufungszeitpunkt nicht erfasst“. Bei offenen DORA-Vorfällen
  ohne Erstmeldung den Zeitpunkt dort nachtragen; danach kann die Frist früher liegen und als überfällig erscheinen.
- **NIS-2-Meldung für Vertrauensdiensteanbieter 24 h, DORA-Abschlussbericht ab der letzten aktualisierten
  Zwischenmeldung (Migration `Version20261205000000_ReportingDeadlineRest`).** Organisationen, die Vertrauensdienste
  nach eIDAS erbringen, setzen unter Organisation > NIS-2 das neue Merkmal „Vertrauensdiensteanbieter“; die
  NIS-2-Meldung ist dann 24 statt 72 Stunden nach Kenntnis fällig (Art. 23 Abs. 4 UAbs. 2), auch für schon laufende
  Vorfälle. Unter dem DORA-Zwischenbericht gibt es „Aktualisierte Zwischenmeldung übermittelt“; der Abschlussbericht ist
  einen Monat nach der letzten aktualisierten Zwischenmeldung fällig (RTS 2025/301 Art. 5 Abs. 1 c). Ohne Eintrag bleibt
  alles wie bisher.

- **Paralleles Bearbeiten (Migration `Version20261204220000_VersionColumnForEditableEntities`).** Bisher gewann beim
- **Autosave für reine Einstellungen.** Die Karten „Erinnerungen“ und „Alva“ im Profil speichern nach kurzer
  Verzögerung selbst, sofort beim Verlassen der Seite; der Stand „Speichert / Gespeichert / Nicht gespeichert“ steht
  neben dem Speichern-Knopf, der Knopf bleibt. Alles mit Nachweiswirkung (Freigaben, Statusschritte, Werte mit
  Begründung) bleibt ein bewusster Klick. Im Richtlinien-Assistenten sichert „Als Entwurf sichern“ die Eingaben des
  Schritts ohne Prüfung und ohne Weiterschalten (Migration `Version20261204230000_WizardRunDraft`); die Audit-Checkliste
  zeigt „Ungespeicherte Änderungen / Gespeichert / Nicht gespeichert“, gespeichert wird weiter per Klick.
- **Assistent (MCP) erkennt veraltete Stände; Benachrichtigungen nur im Tab.** Gelesene und gespeicherte Datensätze
  tragen `record_version`; gibt der Assistent sie bei `save_record` mit, wird ein inzwischen von anderen geänderter
  Datensatz nicht überschrieben (Antwort „von anderen geändert, neu lesen“). Ohne Angabe ändert sich nichts. Die
  Benachrichtigungsliste im Browser liegt nur noch im Tab (`sessionStorage`) statt dauerhaft in `localStorage`; die alte
  Liste wird beim nächsten Laden entfernt. REST: `ETag` steht jetzt auch in der Antwort auf PUT/PATCH/POST.
- **DORA-Katalog Stufe 2: Artikelnummern nach EUR-Lex (Migration `Version20261204010000_DoraLevel2ArticleNumbers`).**
  Die Artikel von 2024/1772 (Klassifizierung), 2025/301 (Meldeinhalt, Fristen), 2025/302 (Meldeformulare; die
  Nummer „2024/2955“ gibt es nicht), 2025/532, 2025/295, 2024/1773 und 2024/1505 waren aus Entwürfen übernommen
  oder erfunden (z. B. stand die Erstmeldung unter Art. 1, sie steht in 2025/301 unter Art. 2, die Fristen unter
  Art. 5). Die Migration ändert bei bestehenden Zeilen nur die Nummer (`RTS-INC-CLASS-Art.2` wird `…Art.1`) und
  den Text; die Zeile selbst bleibt, **Erfüllungen, Nachweise, Kontrollzuordnungen und Zuordnungen hängen weiter
  an ihr**, kein Prozentwert wird angefasst. Fehlende echte Artikel (z. B. Schwellenwerte Art. 9 von 2024/1772,
  Fristen Art. 5 von 2025/301) kommen als neue Zeilen dazu. Zeilen, deren Artikel es so nicht gibt (z. B.
  „Gegenstand und Begriffe“ von 2024/1772), werden gelöscht, wenn nichts an ihnen hängt, sonst bleiben sie als
  `LEGACY-<alte Nummer>` in der Kategorie „Entfallen (Katalogkorrektur 2026-12)“. Wer dort etwas erfasst hatte:
  Inhalt prüfen, dem passenden echten Artikel zuordnen und die Altzeile je Organisation als „nicht anwendbar“
  markieren (sie zählt sonst als offen mit). Die Zuordnungs-Bibliothek
  `dora-rts-its_to_iso27001-2022` steht auf Version 3 (Zuordnungen nicht existierender Artikel entfallen, drei
  neue Artikel sind zugeordnet; Version 4 siehe zweite Welle).
  **Zweite Welle (Migration `Version20261204020000_DoraLevel2ArticleNumbersWave2`):** dasselbe Verfahren für
  2024/1774 (Art. 1–27 und vereinfachter Rahmen Art. 28–41), 2025/1190 (TLPT, Art. 1–17), 2024/1502 (Art. 1–7) und die
  Register-Vorlagen von 2024/2956 (Id `ITS-Register-B_01.01 …` statt `RT.01.01 …`). Die RMF-Zeilen waren nach einem
  Entwurf durchnummeriert (Art. 1–30; die echten Artikel 1–27, z. B. Zugriffssteuerung statt Art. 20 jetzt Art. 21);
  Zeilen ohne Gegenstück werden entfernt oder bleiben als `LEGACY-…` (z. B. „Gegenstand“, „Backup“ als eigener Artikel,
  „Schlussbestimmungen“, TLPT „Methodik/TIBER“ und „Blue Team“, Register „Berichtsfrequenz“). Eine Altzeile, deren
  Zielnummer eine bereits geladene Zeile belegt, wird nicht überschrieben, sondern wie ein Altartikel behandelt. Die
  Zuordnungs-Bibliothek `dora-rts-its_to_iso27001-2022` steht auf Version 4 (27 Zuordnungen nicht existierender Artikel
  entfallen); `bafin-bait_to_dora` und `dora_to_bafin-bait` nennen statt der Entwurfsnummern „JC 2024 33/53/54“ die
  Rechtsakte (2024/1772, 2024/1774, 2025/532). Wer eine RMF-, TLPT-, CTPP- oder Register-Nummer in Richtlinien oder
  Nachweisen zitiert, prüft sie nach der Migration; `LEGACY-…`-Zeilen je Organisation als „nicht anwendbar“ markieren.
  Der Rechtsakt 2025/420 (gemeinsames Untersuchungsteam) richtet sich an die Behörden und hat keine Katalogzeilen.

- **Wiederherstellung und Einstellungen (S42):** Eine Organisations-Wiederherstellung übernimmt aus der Sicherungsdatei
  nur noch Organisationsdaten (`mris`, `organisation`, `org`, `nis2_significance`). Die Schalter mit Außenwirkung
  (KI `ai`, Assistentenanbindung `mcp` mit Schreiben und OAuth, Online-Geocoder `location_map`) bleiben auf dem
  Stand der laufenden Organisation, bei einer neu angelegten Organisation sind sie aus; unbekannte Schlüssel
  werden verworfen. Nach einer Wiederherstellung die Schalter unter Admin > KI-Einstellungen und Standortkarte
  prüfen und bei Bedarf neu setzen. Eine Instanz-Wiederherstellung durch die Super-Admin bleibt vollständig.
  Die Freigabe einer Risikoneigung wird für jeden Schreibweg zurückgenommen (Formular, REST, Import), sobald sich
  ein Wert ändert, und eine bestehende Freigabe wird von einer zweiten nicht überschrieben (erst zurücknehmen).
  Freigabeketten ohne Organisation oder ohne auffindbaren Datensatz sieht nur noch die Super-Admin; ein Vorschlag
  des Assistenten, der einen Statuswechsel auslöst, steht als „Vorschlag des Assistenten angenommen: …“ in der
  Begründung, nicht als Aussage der annehmenden Person.
- **Richtlinien-Assistent (P1):** Organisationen mit DORA bekommen in den ISO-Themenrichtlinien jetzt den
  DORA-Abschnitt (19 Themen, z. B. Art. 5–6 in der Leitlinie, Art. 28–30 bei Lieferanten); der Text lag in der
  DORA-Übersetzung und wurde nie gefunden, die Richtlinien kamen ohne ihn heraus. Norm-Ergänzungen (DORA, NIS-2,
  BSI, …) stehen unter einer eigenen Überschrift vor dem Schlussvermerk statt dahinter, der Kopf „Norm-Anker“
  erscheint in der Sprache der Richtlinie. Eine Richtlinie ändert die Anwendbarkeit in der SoA nicht mehr (Umsetzungsstand
  und Nachweis erst mit der Freigabe, siehe N0); eine ausgeschlossene Maßnahme bleibt ausgeschlossen und ihre Begründung bleibt stehen
  (vorher setzte die Erzeugung „anwendbar“ und schrieb einen Laufvermerk in leere Begründungen). Kenntnisnahme:
  Die technischen Richtlinien (Kryptografie, Protokollierung, Patch, Härtung, Netz, sichere Entwicklung) gehen an die
  Administratoren, die Datenschutzrichtlinie an alle; vorher zielten sie auf Rollen, die es nicht gibt, die
  Richtlinie zur sicheren Entwicklung erreichte niemanden. Betreiber: bei DORA-Organisationen die Richtlinien neu
  erzeugen (gezielter Lauf genügt), freigegebene Fassungen werden dabei als neue Version zur Freigabe angelegt.
- **Richtlinien-Assistent (N0, kein stilles Grün):** Ein erzeugter Entwurf ändert nichts mehr an SoA und
  Erfüllung. Erst die Freigabe einer Richtlinie verknüpft sie mit ihren Maßnahmen, hebt deren Umsetzungsstand auf
  „in Umsetzung“ (nie nach unten, mit Audit-Eintrag) und setzt die Erfüllung der verknüpften Anforderungen auf
  mindestens 25 %, und zwar nur für Frameworks, deren Module die Organisation aktiv hat (vorher schon beim Entwurf und
  für jeden Katalog mit derselben Nummer). Das im Assistenten gewählte Prüfintervall (Schritt „Lebenszyklus“, je
  Richtlinie überschreibbar) wird zum Intervall des Dokuments; das nächste Prüfdatum bei der Freigabe folgt ihm statt
  fest 12 Monaten, und die Textstelle `{{ review.interval_months }}` bleibt nicht mehr offen. Die Prüfung
  „Tailoring-Felder“ meldet ohne freigegebene Richtlinie „keine Daten“ statt 100 %. Betreiber müssen nichts tun;
  Stände aus früheren Entwürfen bleiben stehen (keine stille Herabstufung).
- **Zugriffsrichtlinie neu (Pilot der Richtlinien-Überarbeitung):** Die ISO-Zugriffsrichtlinie ist neu geschrieben
  (kürzer, keine Pflicht zu PAM, SIEM oder ZTNA, keine festen Fristen, Rollen statt Namen), ebenso ihr DORA-Abschnitt.
  Die Rezertifizierungsintervalle stehen im Pflichtenkalender: „Zugriffsrechte rezertifizieren“ wie bisher und neu
  „Privilegierte Zugriffsrechte prüfen“ (ISO 27001 A.8.2, Standard 3 Monate, Modul Zugriffsprüfung); der Text nennt das
  dort eingestellte Intervall. Der MFA-Umfang kommt aus dem Sicherheitsprofil, auch ohne angelegtes Profil (dann der
  Standardwert); der Assistent fragt beides nicht mehr ab. Der Anhang „Verbindliche Sicherheitsparameter“ heißt jetzt
  „Festgelegte Werte“ und nennt nur die Werte, die der jeweilige Text verwendet, mit der Stelle, an der sie geändert
  werden, und mit dem Hinweis, wenn ein Wert unter dem liegt, was eine gewählte Norm verlangt. Das Prüfintervall im
  Text ist das der jeweiligen Richtlinie. Betreiber: Intervalle im Pflichtenkalender prüfen, dann die Zugriffsrichtlinie
  neu erzeugen; freigegebene Fassungen bleiben in Kraft, bis die neue freigegeben ist. Neu dazu: „Einzelne Richtlinie
  erzeugen“ auf der Seite des Richtlinien-Assistenten (ein Thema, Werte aus dem bisher Erfassten, ohne die sieben
  Schritte); ändert sich ein Wert, den eine erzeugte Richtlinie nennt, schlägt die Vorschlags-Queue „Richtlinie
  überarbeiten“ mit altem und neuem Wert vor (CISO/ISB; Annehmen erzeugt einen neuen Entwurf). Der Einzelabruf
  `GET /api/documents/{id}` liefert jetzt den Richtlinientext (`policyBody`), damit auch über den KI-Assistenten (MCP);
  die Liste bleibt bei den Metadaten.
  Erneutes Erzeugen lässt eine Richtlinie in Prüfung unverändert (vorher wurde ihr Text still ersetzt); der
  Überarbeitungsvorschlag folgt nach der Entscheidung. Erzeugte Richtlinien heißen nach ihrer Vorlage
  („Zugriffsrichtlinie“ statt `policy-…-run4.md`; bestehende Entwürfe beim nächsten Erzeugen), die Kurzbeschreibung
  ist Klartext, und die Quittierseite zeigt den Richtlinientext selbst. Alle Statuswechsel im Aktionen-Menü haben
  deutsche und englische Bezeichnungen.
  Die Zugriffsrichtlinie ist ein Text für alle Normen: Die Normbezüge stehen als Tabelle „Normbezüge“ am Anfang
  (Norm, Anforderung, Abschnitt der Richtlinie; nur die gewählten Normen), was eine weitere Norm verlangt, steht im
  betroffenen Satz, und die angehängten Abschnitte „Ergänzung …“ samt Norm-Anker-Zeile entfallen für dieses Thema
  (`config/policy_norm_map.yaml`). Die übrigen Richtlinien folgen. Betreiber: Zugriffsrichtlinie neu erzeugen.
  Die Kryptografie-Richtlinie folgt demselben Muster (am Primärtext: DORA-RTS 2024/1774 Art. 6 und 7, NIS-2-DVO
  2024/2690 Anhang Nr. 9): Freigabeliste und Zertifikate im Kryptoinventar (Register „Kryptoobjekte“), Schlüsselwechsel
  und Prüfung der Freigabeliste im Turnus des Pflichtenkalenders, feste Mindestregeln nur für TLS-Versionen und
  gebrochene Verfahren. Die frühere Pflicht zu Schlüssellängen, Hardware-Sicherheitsmodul und festen Sperrfristen
  entfällt. Betreiber: Turnus „Schlüsselwechsel“ und „Prüfung der Kryptoagilität“ im Pflichtenkalender prüfen, dann die
  Kryptografie-Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur physischen Sicherheit (am Primärtext: DORA-RTS 2024/1774 Art. 18, NIS-2-DVO 2024/2690
  Anhang Nr. 13): Sicherheitsbereiche je Standort, Zutritt im Ablauf der Zugriffsrichtlinie, Zutrittsprotokoll; feste
  Vorgaben wie Biometrie, Schleuse, Tier-Stufen und Aufbewahrungsstunden für Videoaufnahmen entfallen. Der
  Datenschutzabschnitt (bei gewählter DSGVO) wird weiter angehängt. Betreiber: Richtlinie zur physischen Sicherheit neu
  erzeugen.
  Ebenso die Richtlinie zur Lieferantensicherheit (am Primärtext: NIS-2 Art. 21 Abs. 2 lit. d und Abs. 3, NIS-2-DVO
  2024/2690 Anhang Nr. 5, DORA Art. 28 bis 30): Lieferantenverzeichnis mit Kritikalität, Bewertungstermin am
  Lieferanten, Unterauftragnehmer am Datensatz, Ausstiegsplan für kritische Lieferanten. Lieferanten melden
  Sicherheitsvorfälle „sofort“; feste Meldefristen in Stunden und falsche Klauselzahlen entfallen. Bei DORA stehen die
  Regeln der RTS 2024/1773 (Risikobewertung vor dem Vertrag, Sorgfaltsprüfung, Schriftform, Überwachung, Ausstiegsplan
  je Vertrag, jährliche Überprüfung durch das Leitungsorgan) im Satz. Betreiber: Richtlinie zur Lieferantensicherheit
  neu erzeugen.
  Ebenso die Richtlinie zur Datensicherung (am Primärtext: DORA Art. 12, NIS-2-DVO 2024/2690 Anhang Nr. 4.2):
  Umfang und Häufigkeit nach Schutzbedarf und den Wiederherstellungszielen der Business-Impact-Analyse, getrennte und
  unveränderbare Kopie, Wiederherstellungstest im Turnus des Pflichtenkalenders (neue Pflicht „Wiederherstellung aus
  Sicherungen testen“, Standard 12 Monate). Die feste Tier-Tabelle mit RPO/RTO-Stunden, die 3-2-1-1-0-Regel als Pflicht,
  feste Aufbewahrungsstufen und die erfundene Nennung der DORA-RTS 2024/1773 Art. 26 bis 28 entfallen. Betreiber: Turnus
  im Pflichtenkalender prüfen, dann die Richtlinie zur Datensicherung neu erzeugen.
  Ebenso die Richtlinie zur Protokollierung und Überwachung (am Primärtext: NIS-2-DVO 2024/2690 Anhang Nr. 3.2, DORA
  Art. 10 und RTS 2024/1774 Art. 12): Liste der protokollierten Systeme, Mindestereignisse, zentrale geschützte Sammlung,
  Zeitquelle, Alarmschwellen. Die Aufbewahrungsdauer ist der Wert „Log-Aufbewahrung (Tage)“ des Sicherheitsprofils
  (Standard 180) und erscheint im Anhang „Festgelegte Werte“; feste Fristentabellen, Stratum- und Minutenvorgaben und die
  falsche Nennung der RTS 2024/1773 entfallen. Betreiber: Wert im Sicherheitsprofil prüfen, dann die Richtlinie neu
  erzeugen.
  Ebenso die Richtlinie zum Schwachstellen- und Patch-Management (am Primärtext: NIS-2 Art. 21 Abs. 2 lit. e,
  NIS-2-DVO 2024/2690 Anhang Nr. 6.6 und 6.10, RTS 2024/1774 Art. 10): Inventar als Grundlage, Frist am
  Schwachstellen-Datensatz („Mein Tag“), Obergrenzen je Schweregrad als neue Werte des Sicherheitsprofils
  („Behebungsfrist … (Tage, höchstens)“, Standard kritisch 3, hoch 14, mittel 30), Ersatzmaßnahmen und Eskalation. Die
  feste CVSS-Tabelle mit Stunden, CAB-Pflicht und Quellenliste entfallen. Die Patch-Fristen in Stunden aus Schritt
  „Betriebliche Basiswerte“ des Assistenten erscheinen nicht im Text; maßgeblich sind die Profilwerte. Betreiber:
  Profilwerte prüfen, dann die Richtlinie neu erzeugen.
  Ebenso die Richtlinie zum Schutz vor Schadsoftware (am Primärtext: NIS-2-DVO 2024/2690 Anhang Nr. 6.9, RTS
  2024/1774 Art. 11): zentral verwaltete Schutzsoftware, Prüfung der Eingangswege, nur genehmigte Software, Reaktion über
  das Vorfallmanagement. Feste Scan- und Update-Intervalle, Produktnamen und Kennzahlenziele entfallen. Betreiber:
  Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur sicheren Konfiguration (am Primärtext: NIS-2-DVO 2024/2690 Anhang Nr. 6.3 und 6.4, RTS
  2024/1774 Art. 11 und 17): dokumentierte Grundkonfiguration je Systemart, automatisierte Prüfung, Änderungen über das
  Änderungsmanagement. Die Pflicht zu bestimmten Benchmark-Stufen und Werkzeugen entfällt. Betreiber: Richtlinie neu
  erzeugen.
  Ebenso die Richtlinie zur Netzsicherheit (am Primärtext: NIS-2-DVO 2024/2690 Anhang Nr. 6.7 und 6.8, RTS 2024/1774
  Art. 13 und 14): dokumentierte Architektur, Zonen nach Schutzbedarf, Regeln mit Zweck und Verantwortlichem,
  Fernzugriff, Schutz der Übertragung, Webfilter, Netzdienste Dritter. Damit sind alle Betriebsrichtlinien (Datensicherung,
  Protokollierung, Schwachstellen und Patches, Schadsoftware, Konfiguration, Netz) im neuen Muster; die Übersetzungsdomäne
  `policy_iso27001_batch2` entfällt. Betreiber: Richtlinien neu erzeugen.
  Ebenso die Richtlinie zum Management von Sicherheitsvorfällen (am Primärtext: NIS-2 Art. 23, NIS-2-DVO 2024/2690
  Art. 4 und Anhang Nr. 3, DORA Art. 13, 17 bis 19, RTS 2025/301 Art. 5, RTS 2024/1774 Art. 22): Einstufung, Melden
  „sofort“ für Beschäftigte und Lieferanten, Bewertung im Vorfallsregister, Reaktion, Meldepflichten, Beweissicherung,
  Nachbereitung. Die Meldefristen nach NIS-2 und DORA stehen nur bei übernommener Norm im Satz; die DORA-Abschlussmeldung
  läuft ab der letzten Zwischenmeldung (auch im Datenschutzabschnitt korrigiert, dort stand „einen Monat nach
  Klassifizierung“). Der Satz „Kritische Vorfälle binnen … Stunden bewertet“ entfällt, er las die Patch-Frist.
  Betreiber: Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur IKT-Kontinuität (am Primärtext: NIS-2-DVO 2024/2690 Anhang Nr. 4.1 und 4.3, DORA Art. 11,
  RTS 2024/1774 Art. 24 bis 26): Ziele aus der Business-Impact-Analyse, Szenarien, Inhalt der Wiederherstellungspläne,
  Redundanz, Sicherheit im Notbetrieb, Aktivierung, Tests, Dienstleister. Die feste Tier-Tabelle mit RPO/RTO/MTPD,
  Testkadenzen und Kennzahlenziele entfallen; die Ziele kommen aus der Business-Impact-Analyse. Das Testintervall ist
  die neue Pflicht „IKT-Wiederherstellungspläne testen“ im Pflichtenkalender (Standard 12 Monate, ISO 27001 A.5.30).
  Betreiber: Intervall im Pflichtenkalender prüfen, dann die Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur Bedrohungsanalyse (am Primärtext: NIS-2 Art. 29, DORA Art. 13 Abs. 1 und Art. 45): Quellen,
  Auswertung nach Relevanz für die eigenen Werte, Nutzung in Risiko, Maßnahmen, Erkennung und Schwachstellen,
  Austausch in vertrauenswürdigen Gemeinschaften mit Freigabe und Mitteilung an die Behörde. Feste Kadenzen,
  Trefferquoten und Produktnamen entfallen. Betreiber: Richtlinie neu erzeugen.
  Ebenso die Richtlinie für mobile Geräte und mobiles Arbeiten (am Primärtext: RTS 2024/1774 Art. 11 Abs. 2 und
  Art. 18 Abs. 2, NIS-2-DVO 2024/2690 Anhang Nr. 8.2.3): Verhalten außerhalb der Standorte, Heimarbeitsplatz, zentral
  verwaltete Geräte, private Geräte nur im getrennten Bereich, Verlust, Beteiligung der Arbeitnehmervertretung.
  Produktnamen, feste Sperrzeiten und Kennzahlenziele entfallen (Sperrzeit als Anpassungsfeld). Betreiber: Richtlinie
  neu erzeugen.
  Ebenso die Richtlinie zum Management von Informationswerten (am Primärtext: DORA Art. 8, RTS 2024/1774 Art. 4 und 5,
  NIS-2-DVO 2024/2690 Anhang Nr. 12.2 bis 12.5): Inventar im ISMS mit Pflichtangaben, Verantwortung, Wechseldatenträger,
  Rückgabe, Aussonderung mit Verweis auf die Richtlinie zur physischen Sicherheit. Attributtabellen, Löschnormen,
  Abgleichsintervalle und Kennzahlenziele entfallen. Betreiber: Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur Personalsicherheit (am Primärtext: NIS-2 Art. 20 Abs. 2, NIS-2-DVO 2024/2690 Anhang Nr. 8
  und 10, DORA Art. 5 Abs. 4 und Art. 13 Abs. 6, RTS 2024/1774 Art. 19): Prüfung vor der Einstellung, Vertrag und
  Vertraulichkeit, Sensibilisierung und Schulung, Verstöße, Wechsel und Ende, Beteiligung der Arbeitnehmervertretung.
  Feste Schulungs- und Simulationsintervalle und Kennzahlenziele entfallen; die Wiederholung folgt dem Begriff
  „regelmäßig“ der Leitlinie. Damit ist die Übersetzungsdomäne `policy_iso27001_batch4` leer und entfällt. Betreiber:
  Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur Klassifizierung und Handhabung von Informationen (am Primärtext: NIS-2-DVO 2024/2690
  Anhang Nr. 12.1 und 12.2, DORA Art. 8 Abs. 1, RTS 2024/1774 Art. 11 Abs. 2): Schema mit drei oder vier Stufen,
  Einstufung, Kennzeichnung, Handhabung je Stufe, Aufbewahrung, Löschung, Schutz vor Datenabfluss. Feste Algorithmen,
  Protokollversionen und Vernichtungsstufen entfallen; sie stehen in der Kryptografie-Richtlinie und der Richtlinie zur
  physischen Sicherheit. Betreiber: Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur Informationsübertragung (am Primärtext: NIS-2 Art. 21 Abs. 2 Buchst. j, NIS-2-DVO
  2024/2690 Anhang Nr. 12.2, DORA Art. 9 Abs. 3 Buchst. a, RTS 2024/1774 Art. 14): zugelassene Wege je Stufe,
  elektronische, physische und mündliche Übertragung, Vereinbarungen mit Dritten, Schutz auf dem Übertragungsweg.
  Produktnamen, Protokollversionen, Schlüssellängen und ein monatlicher Bericht entfallen. Betreiber: Richtlinie neu
  erzeugen.
  Ebenso die Identitätsmanagement-Richtlinie (am Primärtext: NIS-2-DVO 2024/2690 Anhang Nr. 11.5, RTS 2024/1774
  Art. 20 und 21 Buchst. c) und die Richtlinie für Authentisierungsinformationen (NIS-2-DVO Anhang Nr. 11.6 und 11.7,
  DORA Art. 9 Abs. 4 Buchst. d): eindeutige Identitäten, gemeinsam genutzte Kennungen nur mit Genehmigung, Lebenszyklus,
  technische Konten; Vergabe, Passwörter, weitere Faktoren, technische Geheimnisse, Notfallzugänge. Rechte bei Eintritt,
  Wechsel und Austritt und der Geltungsbereich des zweiten Faktors stehen nur noch in der Zugriffsrichtlinie. Neue Werte im
  Sicherheitsprofil (`/policy-profile`, Zugangskontrolle): Mindestlänge von Passwörtern (12), Sperre nach
  fehlgeschlagenen Anmeldeversuchen (10), Abmeldung inaktiver Sitzungen (15 Minuten) und, nur für NIS-2,
  Passwortwechsel spätestens nach 12 Monaten. Betreiber: Werte prüfen, beide Richtlinien neu erzeugen.
  Ebenso die Richtlinie für sichere Entwicklung (am Primärtext: NIS-2-DVO 2024/2690 Anhang Nr. 6.1, 6.2 und 6.5,
  RTS 2024/1774 Art. 16): Sicherheitsanforderungen mit Genehmigung, Architektur und Programmierung, Umgebungen und
  Quellcode, Sicherheitstests, Testdaten, ausgelagerte Entwicklung, Freigabe. Feste Werkzeug- und Standardnamen, eigene
  Patch-Fristen und Kennzahlen entfallen; Änderungen laufen über die Richtlinie zur sicheren Konfiguration. Betreiber:
  Richtlinie neu erzeugen.
  Ebenso die Richtlinie zur Informationssicherheit im Projektmanagement (am Primärtext: RTS 2024/1774 Art. 15) und
  die Richtlinie zum Datenschutz und zu rechtlichen Anforderungen (vorher „Datenschutz- und PII-Schutz-Richtlinie“):
  rechtliche Anforderungen im Register, geistiges Eigentum, Schutz personenbezogener Daten, Pseudonymisierung. Die
  Übersetzungsdomänen `policy_iso27001_batch3` und `policy_iso27001_batch5` (deren Schlüssel alle schon in
  `policy_iso27001` standen) entfallen. Betreiber: Richtlinien neu erzeugen.
  Ebenso die Informationssicherheits-Leitlinie (am Primärtext: NIS-2 Art. 20 Abs. 1, NIS-2-DVO 2024/2690 Anhang Nr. 1.1
  und 1.2, DORA Art. 5 Abs. 2 und Art. 6): 13 Abschnitte, Abschnitt 11 (Begriffe) unverändert. Sie nennt keine
  Freigabekette mehr; Ziele, Rollen und Ausnahmen verweisen auf die Einträge im Werkzeug. Mit NIS-2 kommen die
  Überprüfung durch die Leitungsorgane (mindestens jährlich und nach erheblichen Vorfällen), das Datum der förmlichen
  Genehmigung durch die Leitungsorgane, Kennzahlen, die Trennung unvereinbarer Aufgaben und die Liste der Richtlinien
  dazu, mit DORA die jährliche Überprüfung des IKT-Risikomanagementrahmens und die unabhängige Kontrollfunktion.
  Betreiber: Leitlinie neu erzeugen; unter NIS-2 die Leitlinie von der Leitung genehmigen lassen.
  Ebenso die Richtlinie zur akzeptablen Nutzung von Informationen und Werten (am Primärtext: NIS-2 Art. 21 Abs. 2
  Buchst. g, NIS-2-DVO 2024/2690 Anhang Nr. 8.1.1): die Regeln, die jede Person selbst einhält (freigegebene Geräte,
  Anwendungen und Speicherorte, eigene Kennung, gesperrter Bildschirm, leerer Schreibtisch, E-Mail und Internet,
  KI-Werkzeuge, Meldung, Bestätigung). Mobiles Arbeiten, Rückgabe und Disziplinarverfahren stehen nur noch in ihren
  Richtlinien. Betreiber: Richtlinie neu erzeugen und von den Beschäftigten bestätigen lassen.
  Die Identitätsmanagement-Richtlinie und die Richtlinie für Authentisierungsinformationen sind in der
  Zugriffsrichtlinie aufgegangen (17 Abschnitte: Identitäten, Eintritt/Wechsel/Austritt, technische Konten und
  Geheimnisse, Berechtigungen, privilegierte Zugänge, Überprüfung, Anmeldung und Passwörter, Notfallzugänge). Die
  Migration `Version20261206000000` stellt die beiden Vorlagen auf inaktiv und archiviert; erzeugte Dokumente bleiben
  unverändert. Der neue Vorschlag „Richtlinie zusammengelegt“ (Vorschläge, CISO/ISB) schlägt je Organisation zuerst vor,
  die Zugriffsrichtlinie neu zu erzeugen, und nach ihrer Freigabe, die beiden alten Richtlinien zu archivieren; archiviert
  wird nur, wenn eine Person annimmt. Die Prüfungen „Topic-Policy Identity Management/Authentication Information
  veröffentlicht“ entfallen. Betreiber: Vorschläge abarbeiten.
  Ebenso sind Datensicherung, Protokollierung und Überwachung, Schwachstellen- und Patch-Management, Schutz vor
  Schadsoftware, sichere Konfiguration und Netzsicherheit eine Richtlinie: die „Richtlinie für den sicheren IT-Betrieb“
  (19 Abschnitte; Vorlage `iso27001.secure_configuration`, Freigabe CISO und DSB wie bisher bei der Protokollierung,
  Nachweis der Arbeitnehmervertretung). Die Migration `Version20261206120000` stellt die fünf übrigen Vorlagen auf
  inaktiv und archiviert und überträgt Controls und Freigabekette auf die aufnehmende Vorlage; Verweise der anderen
  Richtlinien zeigen auf den neuen Titel. Derselbe Vorschlag „Richtlinie zusammengelegt“ führt durch Erzeugen und
  Archivieren; die Prüfungen „Topic-Policy Backup/Logging/Patch/Malware/Network Security veröffentlicht“ entfallen.
  Betreiber: Vorschläge abarbeiten.
  Bedrohungsinformationen, Vorfallmanagement und IKT-Kontinuität sind eine Richtlinie: die „Richtlinie zu
  Sicherheitsvorfällen und IKT-Kontinuität“ (22 Abschnitte; Vorlage `iso27001.incident_management`, Freigabe CISO,
  BCM-Beauftragte und Leitung wie bisher bei der Kontinuität). Die Migration `Version20261206180000` stellt die Vorlagen
  `continuity` und `threat_intelligence` auf inaktiv und archiviert und überträgt Controls und Freigabekette auf die
  aufnehmende Vorlage. Derselbe Vorschlag „Richtlinie zusammengelegt“ führt durch Erzeugen und Archivieren; die
  Prüfungen „Topic-Policy ICT Continuity/Threat Intelligence veröffentlicht“ entfallen. Betreiber: Vorschläge abarbeiten.
  Informationssicherheit in Projekten und sichere Entwicklung sind eine Richtlinie: die „Richtlinie zur Sicherheit in
  Projekten und Entwicklung“ (15 Abschnitte; Vorlage `iso27001.secure_development`, Freigabe CISO). Die Migration
  `Version20261206200000` stellt die Vorlage `project_management` auf inaktiv und archiviert und überträgt die Controls
  auf die aufnehmende Vorlage; bestätigen müssen die Richtlinie jetzt alle Beschäftigten, weil sie jede Projektleitung
  bindet. Derselbe Vorschlag „Richtlinie zusammengelegt“ führt durch Erzeugen und Archivieren; die Prüfung „Topic-Policy
  Information Security in Project Management veröffentlicht“ entfällt. Betreiber: Vorschläge abarbeiten.
  Akzeptable Nutzung, Klassifizierung und Handhabung, Informationsübertragung, mobile Geräte und mobiles Arbeiten,
  Management von Werten und Personalsicherheit sind eine Richtlinie für alle Beschäftigten: die „Richtlinie zum Umgang
  mit Informationen und Werten“ (35 Abschnitte; Vorlage `iso27001.acceptable_use`, Freigabe CISO, Personal und Leitung
  wie bisher bei der Personalsicherheit, Nachweis der Arbeitnehmervertretung). Die Migration `Version20261206220000`
  stellt die fünf übrigen Vorlagen auf inaktiv und archiviert und überträgt Controls und Freigabekette auf die
  aufnehmende Vorlage. Die Datenschutzabschnitte (Art. 9, 37–39, 44–49, 5(1)(c)/(e)) hängen jetzt an dieser Richtlinie,
  die Prüfung zur Schrems-II-Klausel sucht sie dort. Derselbe Vorschlag „Richtlinie zusammengelegt“ führt durch
  Erzeugen und Archivieren; die Prüfungen „Topic-Policy … veröffentlicht“ der fünf Themen entfallen. Damit gibt es zehn
  ISO-Richtlinien: Leitlinie, Umgang mit Informationen und Werten, Zugriff, IT-Betrieb, Lieferanten, Vorfälle und
  IKT-Kontinuität, Projekte und Entwicklung, Kryptografie, physische Sicherheit, Datenschutz. Betreiber: Vorschläge
  abarbeiten.
  Weitere Normen (NIS-2, DORA, IT-Grundschutz, Grundschutz++, C5, TISAX, SOC 2, ISO 27701, BCM) stehen nur noch als
  Zeilen der Normtabelle und als Sätze im Richtlinientext (`config/policy_norm_map.yaml`); die angehängten
  Ergänzungsabschnitte und ihre Kataloge sind entfernt. Die Kreuzabdeckung im Policy-Wizard und die Prüfungen
  „DORA“ und „Grundschutz++“ der Richtlinien zählen dieselben Zeilen, sodass die Abdeckung einer Norm sinken kann,
  wo ein Katalog früher mehr Verweise nannte, als die Richtlinie tatsächlich enthält. Kein Handgriff nötig.
  Begriffe und Fristen stehen einmal, in der Informationssicherheits-Leitlinie (Abschnitt 11): was „muss“, „soll“,
  „kann“ und „angemessen“ bedeuten und welche internen Werte für „sofort“, „zeitnah“, „rechtzeitig“ und „regelmäßig“
  gelten (Standard 1 h, 5 Arbeitstage, 10 Arbeitstage vorher, höchstens 12 Monate). Rechtsbegriffe („unverzüglich“ =
  ohne schuldhaftes Zögern nach § 121 Abs. 1 Satz 1 BGB, „angemessen“) behalten ihre rechtliche Bedeutung und haben
  keinen internen Wert: Ob ein Zögern schuldhaft ist, hängt vom Einzelfall ab, eine feste Stundenzahl wäre eine zweite,
  falsche Definition. Beschäftigte und Dienstleister melden Sicherheitsereignisse „unverzüglich“. Die Werte stellt
  die Organisation im Sicherheitsprofil ein (`config/policy_parameters/terms.yaml`); eine Änderung kommt als
  Überarbeitungsvorschlag zur Leitlinie. Das Profil speichert nicht, wenn „sofort“ länger wäre als „zeitnah“. Ein im
  Sicherheitsprofil gespeicherter Wert für „unverzüglich“ wird nicht mehr gelesen. Andere Richtlinien nennen nur die Wörter, im Anhang „Festgelegte Werte“ mit
  Verweis auf die Leitlinie. Gesetzliche Fristen bleiben feste Zahlen und gelten als Obergrenze.
  DORA-Mindestwert für den MFA-Geltungsbereich ist jetzt „privilegierte Konten und Zugänge von außen“ nach dem gelesenen
  Text (DORA Art. 9 Abs. 4 Buchst. d, Delegierte Verordnung (EU) 2024/1774 Art. 21 Buchst. f); „alle Benutzerkonten“ mit
  der Quelle „DORA Art. 9(3)“ war falsch belegt (Abs. 3 regelt Datenschutzziele, nicht die Authentisierung). Die
  Zugriffsrichtlinie verlangt zusätzlich den zweiten Faktor für kritische und öffentlich erreichbare Systeme. Die
  Branchenvorlagen Finanzsektor und KRITIS empfehlen weiter „alle Benutzerkonten“, jetzt als Empfehlung statt Pflicht.
  Betreiber: Leitlinie neu erzeugen.
  Alle Richtlinienvorlagen (alle Normen): Umlaute statt „ae/oe/ue“, ohne Generatorangaben („Sprache: …“, „Edition: …“),
  und jede offene Zeit- oder Turnusangabe benutzt das Wort aus Abschnitt 11 der Leitlinie („ad hoc“ → „anlassbezogen“,
  „periodisch“ → „regelmäßig“, „kontinuierlich“ → „laufend“, „umgehend“ → „unverzüglich“ usw.); feste Begriffe aus
  Normen und Gesetzen („kontinuierliche Verbesserung“, „kontinuierliche Authentifizierung“) bleiben. Korrigiert am
  Primärtext: DORA verlangt für IoCs keine 24-Stunden-Frist (Art. 13 Abs. 1: Informationen sammeln; die 24 Stunden sind
  als interne Vorgabe gekennzeichnet), das Zwangsgeld bis 1 % des Tagesumsatzes trifft kritische IKT-Drittdienstleister
  (Art. 35), nicht Finanzunternehmen nach Art. 50; die KRITIS-Vorlage nennt die DORA-Erstmeldung jetzt „4 Stunden nach
  Einstufung, spätestens 24 Stunden nach Kenntnis“ (Delegierte Verordnung (EU) 2025/301 Art. 5), die Meldung erheblicher
  Cyberbedrohungen als freiwillig (Art. 19 Abs. 2). BSIG-Verweise folgen der Nummerierung seit dem NIS2UmsuCG
  (§ 8a → §§ 30, 31; § 8b → § 32; Nachweis § 39 alle drei Jahre statt 24 Monate; Leitungspflichten § 38; § 9b → § 41,
  ohne die dort nicht geregelte „Garantieerklärung“; Bundesverwaltung §§ 43, 44). Der KRITIS-Check des Richtlinien-Assistenten
  erkennt alte und neue Verweise. Betreiber: Richtlinien neu erzeugen.
- **Barrierefreiheit (Instanz-Sonde):** Gefahr-Schaltflächen auf Warnbannern, `.link-primary`-Links und der deaktivierte Eintrag der Seitenzahlen (`aria-label` ohne Rolle) erfüllen WCAG AA in Hell und Dunkel; die Kontrastfunde der Sonde auf SoA und anderen Seiten waren zum Teil Messartefakte beim Themewechsel (Übergänge), die Sonde misst jetzt nach Abschluss. Betreiber müssen nichts tun.
- **Freigabekette für Dokumente setzt den Dokumentstatus (Statusbrücke repariert):** Eine abgeschlossene Kette
  (z. B. „Policy Approval“) bringt das Dokument jetzt über den Lebenszyklus auf „freigegeben“ (vorher blieb es
  stumm im Entwurf, die Brücke erwartete einen Klassennamen statt des gespeicherten Typs `Document`). Handelnde
  Person ist, wer den letzten Schritt freigegeben hat; für Richtlinien gilt weiter CISO oder Leitung
  (fehlt das Recht, bleibt das Dokument für eine berechtigte Person stehen). Bei einem bereits freigegebenen
  Dokument ändert sich nichts. Betreiber müssen nichts tun.
- **Standardwerte für Lieferanten-Kritikalität und Vorfall-SLA entstehen nicht mehr beim Ansehen:** Neue
  Organisationen bekommen sie beim Anlegen, bestehende einmalig durch den automatischen Update-Schritt „defaults“
  nach jedem Deploy (sichtbar unter /quick-fix „Automatisches Update“); fehlen Stufen oder SLA-Zeilen ganz, legt der
  Schritt die Standardwerte wieder an. Eigene Werte bleiben unberührt.
- **Links des Lieferantenfragebogens und des Trust Centers (S37b):** Die Datenbank speichert nur noch einen Prüfwert
  (SHA-256) des Link-Tokens, nicht mehr das Token selbst; eine Kopie der Tabelle oder der Sicherung öffnet keinen Link
  mehr. `Version20261203123000_PublicTokensHashed` stellt die Bestandsdaten um (läuft mit den übrigen Migrationen):
  **bereits verschickte Fragebogen-Links und der veröffentlichte Trust-Center-Link funktionieren weiter**, weil die
  Seite das Token aus der Adresse hasht und denselben Datensatz findet. Neu: Der Trust-Center-Link hat ein Ablaufdatum
  (die Migration setzt 365 Tage ab Update; Admin > Trust Center „Link um 365 Tage verlängern“, ein abgelaufener Link
  wird neu erzeugt). Den Link zeigt die Seite nur noch einmal, direkt nach „Aktivieren“ oder „Neu generieren“; wer ihn
  danach braucht, erzeugt einen neuen (der alte stirbt sofort). „Aktivieren“ erzeugt jetzt immer einen neuen Link. Der
  Link eines neuen Fragebogens erscheint wie bisher einmal in der Meldung nach dem Anlegen. **Sicherungen von vor
  diesem Update** enthalten noch die Klartext-Token: nach einer Wiederherstellung solcher Dateien antworten offene
  Fragebogen-Links und der Trust-Center-Link mit 404; Fragebogen erneut versenden, Trust-Center-Link neu erzeugen.
  Eine Wiederherstellung einer einzelnen Organisation übernimmt den Trust-Center-Link und die Freigabe nie aus der Datei.
- **KI und personenbezogene Daten (S37b):** Freitext aus Betroffenenanfragen und Datenpannen (Antwortentwurf,
  Meldungsentwurf) geht nie an einen externen Endpunkt, auch nicht ersetzt; er läuft nur über das lokale Modell. Ohne
  lokales Modell bieten diese beiden Vorschlagsarten keinen Entwurf an. Die Ersetzung vor externen Aufrufen erkennt
  zusätzlich IPv6, MAC-Adressen, Anschriften, Geburtsdaten, Personalnummern, Anreden mit Namen und Vornamen der
  Konten und Personen. Den **externen Endpunkt** (Mistral o. Ä.) einrichten oder ändern und **„Personenbezogene Daten
  senden“ einschalten** dürfen nur der Super-Admin oder wer die Rolle DSB selbst hat (Admin erbt sie nicht);
  ein Admin darf weiter auf „lokal“ oder „aus“ stellen und alles enger fassen. Bereits gespeicherte Einstellungen
  bleiben. Eine Wiederherstellung einer Organisation übernimmt den KI-Block der Einstellungen nicht aus der Datei.
- **Webhooks (S37b):** Der Aufruf geht in einer Web-Anfrage erst nach der Antwort an den Browser hinaus, der Timeout ist
  höchstens 5 Sekunden (vorher beliebig, Standard 10; höhere Werte in bestehenden Kanälen gelten als 5). Beim Speichern
  eines Webhook-Kanals wird die Adresse geprüft (öffentliches Ziel, auflösbar); ein Kanal mit interner oder nicht
  auflösbarer Adresse lässt sich nicht mehr speichern, bestehende Kanäle mit interner Adresse liefern wie schon seit
  W3 nichts. Jede Lieferung trägt eine Ereignis-ID (`X-Event-Id` und `event_id` im signierten Inhalt), damit der
  Empfänger Wiederholungen erkennt.
- **Passwort bei „Sicherung wiederherstellen“ (S37b):** Das Passwort des neuen Admins steht nicht mehr im Klartext in den
  Job-Argumenten (im Messenger-Modus in `messenger_messages`), sondern verschlüsselt mit dem Instanzschlüssel
  (`APP_SECRET`). Ein vor dem Update eingereihter Restore-Job mit Passwort ist nach dem Update nicht mehr lauffähig;
  nichts zu tun, die Aktion einfach neu starten.
- **VVT-Exporte nach Art. 30 DSGVO vollständig (W13):** Haupt-PDF und BfDI-Export (XLSX, CSV, PDF) drucken den
  Verantwortlichen mit Anschrift, Kontakt, gesetzlichem Vertreter, DSB und EU-Vertreter, die gemeinsam Verantwortlichen
  (Art. 26), Drittländer samt Garantien, Löschfrist mit Rechtsgrundlage und Frist je Datenkategorie sowie die Maßnahmen
  mit Control-Nummer und Name (die TOM-Zuordnung zeigte bisher nur „—“). *Neu:* Tätigkeiten als Auftragsverarbeiter
  (Art. 30 Abs. 2) stehen in einem eigenen Verzeichnis (eigener Abschnitt im PDF, eigener Reiter in der Excel-Datei)
  und nicht mehr im Verzeichnis nach Abs. 1. Der BfDI-Export enthält wie das Haupt-PDF nur veröffentlichte Tätigkeiten
  (bisher auch Entwürfe und Archiviertes) und bleibt immer deutsch (Formular für die deutsche Aufsichtsbehörde; das Haupt-PDF folgt der Sprache der
  anfordernden Person); das einfache CSV hat die Spalten Rolle, Gemeinsam Verantwortliche, Rechtsgrundlage und die volle
  Maßnahmen-Spalte (bisher auf 100 Zeichen gekürzt). Compliance-Assistent DSGVO: neuer Datencheck „Register vollständig
  (Art. 30)“ (Rechtsgrundlage, Löschfrist, Maßnahmen der veröffentlichten Tätigkeiten).


- **Meldungen über Zuständigkeit (S36):** Die 72-h-Mail zu einer Datenpanne geht an *alle* Konten mit der Rolle DSB sowie
  CISO und Leitung (bisher nur das jeweils erste Konto); ohne DSB bekommen CISO und Leitung sie trotzdem, und in „Mein Tag“
  der Admins steht die Pflicht „Kein DSB bestellt“ (nur mit Modul Datenschutz; sie endet, sobald die Rolle vergeben ist). Mails
  zu neuen oder geänderten Vorfällen gehen an die Verantwortlichen des Vorfalls statt an alle Admins. Pflichten für DSB und Leitung
  (Datenpanne, DSFA, Betroffenenanfrage, VVT-Review, TIA, Einwilligung) fragen ohne Inhaber der Rolle keine Admins mehr an — Admins
  erben `ROLE_DPO` nicht und bekämen einen 403. *Zu tun:* in Admin > Benutzer ein Konto mit der Rolle DSB und eines mit Leitung versehen.
- **Freigabeketten nur auf Datensätzen der eigenen Organisation (S38):** Eine Freigabekette startet nur auf einem
  Datensatz, der existiert und der handelnden Organisation gehört; ihr Mandant ist der des Datensatzes. Bisher legte
  `/workflow/start/{Typ}/{ID}` für eine fremde oder unbekannte ID still eine Kette im eigenen Mandanten an. Jetzt
  antwortet die Seite 404, ebenso für unbekannte Typen und Klassennamen statt des Typs (`App\Entity\Risk` statt `Risk`).
  Eine laufende Kette erreicht nur den Datensatz ihrer eigenen Organisation (Leserecht, Zuständigkeit, Erinnerungen,
  Statusbrücke). Zu tun ist nichts: Die Seite hatte keinen Knopf, und eine Kette, die vor dem Update so entstanden sein
  sollte, zeigt danach keinen Datensatz an und erinnert niemanden mehr.

- **Assistent (MCP) und REST, #1205/#1207:** *Neu* sind die Ressourcen Geschäftsprozess (BIA), Verarbeitungstätigkeit
  (VVT) und Dokument (nur lesend, Metadaten). Geschäftsprozesse und VVT sind ab Manager schreibbar, wie ihre Formulare
  (Status der VVT nur über den Lebenszyklus; Art.-9-/Art.-10-Angaben bekommt der Assistent nur mit der Rolle DSB).
  Statuswechsel schlägt der Assistent über `propose_draft` (Art `record.transition`) vor; ein Manager nimmt sie in der
  Vorschlags-Queue an. `get_context` nennt unter `only_in_the_app` die Datensatzarten, die es nur in der App gibt;
  `save_record` mit leerem `data` liefert Typ, Pflicht und erlaubte Werte je Feld (die Antwort ist jetzt eine Liste von
  Feldbeschreibungen statt Namen) und eine abgelehnte Auswahl nennt die erlaubten Werte. **Uhrzeiten:** ein Client,
  der Daten mit Offset (`…Z`, `+01:00`) sendet, bekommt denselben Zeitpunkt zurück (bisher verschoben um den Offset
  der Server-Zeitzone, wenn diese nicht UTC ist); bereits gespeicherte Werte bleiben unverändert. Löschen, Zusammenführen,
  Organisations-Einstellungen, Benachrichtigungskanäle und Framework-Aktivierung bleiben in der App. Neues Konsolen-Flag
  `app:api-token:create --can-write` für Tokens, mit denen der Assistent schreiben darf.

- **Modulgrenzen gelten überall gleich (S35):** Assets, Risiken, Controls, Vorfälle, Audits und Management-Reviews sind
  Pflichtmodule und lassen sich nicht mehr abschalten (waren sie bei einer Organisation aus, sind sie nach dem Update
  wieder an; Navigation, Suche und Berichte stimmen damit mit den Seiten, REST und dem Assistenten überein). Compliance
  bleibt optional: ist das Modul aus, sind Frameworks, Mappings, Zertifikate, Delta-Assessment, Framework-Migration,
  Seed-Review, Mapping-Qualität und der Compliance-Import nicht mehr erreichbar. Ebenso zu bei ausgeschaltetem Modul:
  Kennzahl-Schwellen (Analytik), Risiko-Freigabestufen (Risikoappetit), Löschfristen-Übersicht (Datenschutz), die
  NIS-2-Registrierung (EU-Behördenmeldungen) und das Compliance-SoA-Arbeitsbuch. Statusübergänge und laufende Freigaben
  von Datensätzen eines ausgeschalteten Moduls (Datenpanne, DSFA, Lieferant, Schwachstelle, Schulung, …) werden mit
  „Modul nicht aktiviert“ abgelehnt, erscheinen nicht in Listen, Mein Tag und Aktivitäts-Feed und laufen nach
  Wiedereinschalten weiter. Zu tun ist nichts, außer zu prüfen,
  ob Organisationen Compliance bewusst abgeschaltet haben.
- **Freigaben an ihre Schranke gebunden (S34):**
  - *Meldezeit (NIS-2 Art. 23, DORA Art. 19):* „Als gemeldet markieren“ nimmt ohne Eingabe die Serverzeit. Ein
    Meldezeitpunkt, der mehr als 15 Minuten vor „jetzt“ liegt, braucht eine Portal-Referenz als Grund; die
    Rückdatierung steht mit Akteur, Meldezeit und Serverzeit als Audit-Eintrag `incident.report_backdated`.
  - *Vererbung:* „Überschreiben“ einer Erfüllung ist ein Antrag. Der Wert wirkt erst, wenn die benannte zweite
    Person (ROLE_MANAGER) in ihrer eigenen Sitzung („Mein Tag“ / Vier-Augen-Eingang) bestätigt; vorher bleibt die
    Erfüllung unverändert. Werte 0–100. Offene alte Anträge dieser Art wirken beim Bestätigen wie neue.
  - *Vier-Augen-Eingang:* Den Genehmiger einer Anfrage ändert nur noch ein Admin, solange sie offen ist
    (Audit `four_eyes.approver_reassigned`).
  - *Richtlinien:* „Vorgänger-Version wiederherstellen“ verlangt einen Grund und geht über `restore_to_approved`,
    das jetzt Vier-Augen ist (Gegenzeichnung wie `restore`); die aktuelle Version wird dabei nicht mehr
    automatisch archiviert (eigener Schritt „Archivieren“). Wer sie nicht sehen darf, kann sie nicht
    wiederherstellen.
  - *Risikobereitschaft:* `Freigegeben von/am` sind im Formular gesperrt und über REST/MCP nur lesbar; die
    Freigabe ist die Aktion „Freigeben“ (ROLE_CISO oder ROLE_TOP_MGMT). Ändert ein Admin später Werte, wird die
    Freigabe zurückgenommen. Bestehende Freigaben bleiben; neue Risikoakzeptanzen brauchen weiter eine Freigabe.
  - *BC-Übung:* Nach „abgeschlossen“ sind Ergebnisfelder (Ergebnis, Erfolgskriterien, Bewertung, RTO/RPO, Befunde,
    Übungsdatum) gesperrt; ein Manager korrigiert sie nur mit Grund (REST/MCP: Header `X-Correction-Reason`),
    Audit `end_state_corrected`. `actualRpoAchieved` ist über REST/MCP nur noch lesbar. Kein Migrationsschritt.
  - *Gate 105:* ein Entity-Feld, dessen Name Nachweis ist (`approved…`, `verified…`, `actual…`, `last…Review…`),
    muss sagen, wer es schreibt (`phpstan-gates-baseline.neon` enthält 13 Altfälle).
- **Datenschutz-Datensätze nur für Berechtigte (S33):** Betroffenenanfragen und Datenpannen (Liste, Detail,
  Dashboard, globale Suche) sehen nur noch Manager, die DSB-Rolle und die für den Datensatz Verantwortlichen
  (Bearbeiter, DSB am Datensatz, Vertretungen). Andere Konten, auch Auditoren und Leitung ohne Zuständigkeit,
  bekommen 403 bzw. eine leere Liste. Freigabeketten (`/workflow`, `/workflow/active`, Kettendetail) sehen
  Initiator, Entscheider, wer den aktuellen Schritt freigeben darf, Verantwortliche des Datensatzes und Manager;
  „Abbrechen“ erscheint nur für Admins. Keine Migration.
- **Kontaktdaten in Notfallplänen, Schulungen und Übungen (S39):** Ein einfaches Benutzerkonto sieht am Notfallplan
  (Reaktionsteam mit Kontakt, Benachrichtigungsliste, Alt-Teamliste), an der Schulung (Teilnehmerliste, Rückmeldungen)
  und an der Notfallübung (Alt-Listen Teilnehmer/Beobachter) diese Felder nicht mehr — in Seite, Formular, REST und
  Assistent (MCP) gleich. Sehen dürfen Manager (DSB inklusive) und die für den Datensatz Verantwortlichen; der Plan
  selbst bleibt lesbar. Wer Kontaktlisten bisher als einfaches Konto pflegte, braucht dafür `ROLE_MANAGER` oder die
  Verantwortung am Plan. Kommentare an Betroffenenanfragen und Datenpannen setzen jetzt dasselbe Leserecht voraus wie die
  Seite, und der Aktivitätsfeed listet Freigabeläufe nur noch für Konten, die den Lauf öffnen dürfen (Initiator,
  Freigebende, Verantwortliche, Manager) — Datenpannen-Freigaben erscheinen einfachen Konten nicht mehr. Keine Migration.
- **Personendaten: ROLE_USER sieht weniger (S37a):** Bei Personen, Lieferanten und Interessierten Parteien sieht ein
  einfaches Benutzerkonto nur noch den Namen, nicht E-Mail, Telefon, Badge, Zutrittsgültigkeit, Notizen und
  verknüpftes Konto — in Seite, Liste, Suche, Formular, REST und Assistent (MCP) gleich. Sehen dürfen Manager (die
  DSB-Rolle erbt es), die für den Datensatz Verantwortlichen und bei einer Person das eigene verknüpfte Konto.
  **Folgen:** Personen anlegen und ändern ist jetzt `ROLE_MANAGER` (UI und REST); Einwilligungen (Liste, Detail) lesen
  Manager und Verantwortliche, Anlegen ist `ROLE_MANAGER`; der AVV-PDF-Download folgt der Datenschutz-Exportregel
  (DSB oder Manager); die Excel-Spalte „Owner“ der Risikoberichte nennt den Namen statt der E-Mail-Adresse.
  Dateinamen in `Content-Disposition` werden zentral bereinigt (Anführungszeichen, Semikolon, Pfadzeichen →
  Unterstrich), z. B. bei Vorfallnummern. Keine Migration. Wer Personen bisher als einfaches Konto pflegte, braucht
  dafür jetzt die Manager-Rolle.
- **Quick-Fix ohne Anmeldung nur lesend (S33):** „Ausstehende Migrationen anwenden“ und der Schema-Abgleich
  brauchen Super-Admin oder Installer-Token (siehe „Vor dem Update“). Ohne Anmeldung zeigt die Seite den Stand.

- **Berichte, Exporte und Benachrichtigungen folgen den Modulen (S32):** Ist das Modul eines Berichts aus
  (Risiken, Assets, Vorfälle, Controls, Audits, Compliance, Datenschutz, BCM, Portfolio), antworten seine Download-,
  PDF-, Excel- und Export-Routen nicht mehr (Weiterleitung zum Dashboard bzw. 404), und die Kacheln dazu fehlen.
  Geplante Berichte prüfen Modul, Organisation und Ersteller bei jedem Lauf: ist das Modul aus, die Organisation
  deaktiviert oder der Ersteller nicht mehr aktiver Manager, wird der Bericht übersprungen („Übersprungen“ mit
  Grund auf der Berichtsseite). Der Portfolio-Bericht braucht jetzt das Modul `portfolio_reports`, wie die
  Portfolio-Seiten. Schlägt ein Bericht fehl, versucht der Lauf ihn nach 1, 2, 4 … Stunden (höchstens 24, nie nach
  dem regulären Termin) erneut statt stündlich, und die Berichte anderer Organisationen laufen weiter; die
  Berichtsseite zeigt einen festen Hinweis statt Fehlertext (Details im Anwendungsprotokoll). Neue Spalte
  `failed_runs`: Migration `Version20261109200000` über Quick-Fix „Ausstehende Migrationen anwenden“.
  Der Board-One-Pager darf auch an Personen mit `ROLE_TOP_MGMT` gehen; versendet wird an die Adresse des Kontos.
- **Sicherheitsbericht neu erzeugen (S32)** (Über > Sicherheit) nur noch für den Super-Admin und als
  Hintergrundjob; die Antwort enthält keine Skriptausgabe mehr.
- **Benachrichtigungszentrale (S32):** Regel-Benachrichtigungen der Organisation (Kanal „In-App“) sehen nur noch
  Manager und nur bei aktivem Modul des Ereignisses; alle anderen sehen ihre eigenen Erinnerungen. Der
  Aktivitäts-Feed zeigt Freigaben, Risiken und Dokumente nur bei aktivem Modul.
- **Berichts-Baukasten (S32):** „Geteilt“, „Vorlage“ und Verantwortliche in den Einstellungen eines Berichts setzt
  nur ein Manager (wie „Als Vorlage speichern“).
- **Kommentare (S32):** höchstens 10.000 Zeichen; der Kommentarverlauf zeigt die Kommentare der gerade gewählten
  Organisation.
- **Exporte, PDFs, Vorschauen und Analytics-Daten je Person begrenzt (S31):** 30 auf einmal, danach einer
  alle zwei Sekunden; darüber antwortet die Seite 429 und nennt die Wartezeit. Für normale Arbeit merkt
  das niemand, ein Skript mit einer Sitzung kann damit aber nicht mehr alle PHP-Worker belegen.
- **Erinnerungen bei vielen Organisationen (S31):** Der 15-Minuten-Lauf liest nur noch die Fristen in
  Stunden (Meldepflichten), die ganze Liste je Organisation einmal am Tag zur Digest-Stunde; nach jeder
  Organisation gibt er den Speicher frei. „Mein Tag“ baut die Liste einmal je Seitenaufruf und lädt je
  Fristtyp nur Einträge, die in der Vorlaufzeit fällig sind.
- **Vorschläge: wer sieht, wer annimmt (S30):** Annehmen verlangt jetzt auch das Recht, dieselbe
  Änderung im Formular zu machen. Zuständige ohne Manager-Rolle nehmen VVT-, Register-,
  Managementbewertungs- und Zuordnungsvorschläge nicht mehr an und sehen sie nicht mehr in „Mein Tag“
  (dort stehen sie bei den Rollen der Art). Die Vorschlagsliste zeigt normalen Nutzern nur, was sie
  selbst entscheiden — auch unter „Entschieden“. Manager und Prüfer sehen die übrigen Vorschläge
  lesend, Entwürfe zu Datenpannen und Betroffenenanfragen aber nur mit der Rolle
  Datenschutzbeauftragte(r); der KI-Assistent (MCP) bekommt sie ebenfalls nur für diese Rolle.
  Ein KI-Entwurf zu einem schon gemeldeten, beantworteten oder abgeschlossenen Datensatz wird beim
  Annehmen als überholt zurückgezogen. Eine Migration (Sperrspalte an `suggestion`, Quick-Fix
  „Ausstehende Migrationen anwenden“).
- **Nachweise in einer Sprache (W10):** VVT-, Datenpannen-, DSFA-, Compliance-Export-, SoA- und Bündel-PDFs sowie
  die Excel/CSV-Exporte erscheinen vollständig in der gewählten Sprache (bisher deutsch-englisch gemischt). Exporte
  im Hintergrund (auch im Messenger-Modus) kommen in der Sprache der Person, die sie gestartet hat; der Anhang eines
  geplanten Berichts in der Sprache, die am Bericht eingestellt ist (bisher nur der Mailtext). Keine Handlung nötig.
- **Große Listen blättern in der Datenbank (S31):** Assets, Risiken, Dokumente, Feststellungen,
  Schwachstellen, Patches und Personen filtern, zählen und blättern per SQL statt die ganze Tabelle zu laden;
  das Audit-Log liest seine Filterlisten und Statistiken als Aggregate. Sichtbar anders: die Suche `q`
  durchsucht nur gespeicherte Spalten (Name, Beschreibung …), nicht mehr abgeleitete Anzeigen; der Filter
  „Verantwortlich“ sucht im Namen und in der E-Mail des Kontos bzw. im Namen der Person. Die Migration
  `Version20261109210000_AuditLogTenantIndexes` legt drei Indizes auf `audit_log` an (über `/quick-fix`,
  auf großen Tabellen dauert sie einige Sekunden). Die Compliance-Exporte (Transitiv, Vergleich) laden die
  Zuordnungen einmal statt je Framework-Paar; die Spalte „Anforderungen gesamt“ des Transitiv-Exports zeigt
  jetzt die Zahl statt 0.
- **Freigaben nur durch Berechtigte, selbst bestätigt (S27):**
  - Vier-Augen-Schritte (Dokument veröffentlichen, Asset entsorgen, Organisation sperren …) legen eine
    Gegenzeichnungsanfrage an; die zweite Person bestätigt sie angemeldet in „Mein Tag“. Bis dahin bleibt der
    Status. Im Nachweis steht nur noch, wer selbst bestätigt hat. Wo niemand sonst die Rolle hat, läuft der
    Schritt wie bisher sofort mit dokumentierter Offline-Gegenzeichnung in der Begründung.
  - Schritte von Freigabeketten entscheidet nur, wer den Schritt freigeben darf. Schritte der Leitung nur
    `ROLE_TOP_MGMT`, Schritte des Datenschutzes nur `ROLE_DPO` — Admins genehmigen diese beiden nicht mehr
    (und werden dafür nicht mehr erinnert). Nach dem Update in „Mein Tag“ prüfen, ob offene DSB-Schritte
    eine Person mit `ROLE_DPO` haben.
  - Audit-Arbeit (Checklisten-Urteil, Bericht, Feststellungen anlegen/bearbeiten/kopieren, Verifizierung,
    SoA-Snapshot, Wirksamkeitsprüfung, BSI-Übungsbestätigung) machen Auditoren und Manager sowie
    Leitauditor/Auditteam des Audits. Leitung, Konzern-CISO und Konzernauditor lesen weiter alles, schreiben
    dort aber nichts mehr; bisher ging das über die geerbte Auditorenrolle, Feststellungen sogar für jede
    angemeldete Person.
  - „Auditprogramm ableiten“ im Konzernbericht braucht zusätzlich `ROLE_MANAGER`.
  - Beim Sperren einer Organisation kommt die zweite Person aus derselben Organisation.

- **Rollenlinie nachgezogen (S28):**
  - Wer ohne Manager-Rolle einen Datensatz anlegt, dessen Verantwortung Rechte gibt (Vorfall mit NIS-2-Meldung,
    Risiko mit Behandlungsentscheidung, Datenpanne, Betroffenenanfrage, DSFA, Audit, Ziel, Register …), trägt sich
    nicht selbst als Verantwortliche(n) ein; das Formular meldet es, das Feld bleibt leer und die zuständige Rolle
    (ISB/CISO, Risikomanager, DSB) übernimmt. Die eigene Maßnahme anzulegen bleibt erlaubt.
  - Schritte, die nur Datenschutz oder Leitung nennen (Behördenmeldung „DSB oder CISO“, DSB-Prüfungen), gehen nicht
    mehr über die Rollen, die ein Admin erbt, und nicht über die Ersatzzuständigkeit von Admins, wenn niemand
    die Rolle hat. Schritte „Manager oder DSB“ (VVT) bleiben bei den Managern.
  - Richtlinien (vom Richtlinien-Assistenten erzeugte Dokumente) geben CISO oder Leitung frei und veröffentlichen
    sie, nicht jeder Manager (ISO 27001 5.2). Die Leitung erreicht dafür den Status-Schritt am Dokument; Schritte
    „alle Angemeldeten“ (zur Prüfung einreichen) bleiben für Leitung, Auditoren und Konzernrollen zu.
  - Freigabeketten: DSFA-Schritt 5 „Management Approval“ entscheidet die Leitung (`ROLE_TOP_MGMT`), Schritt 5 der
    Lieferantenbewertung der CISO, die Krisenausrufung im BC-Plan der BCM-Beauftragte. Laufende Ketten übernehmen
    das nach dem nächtlichen Abgleich bzw. Quick-Fix „Workflow-Definitionen abgleichen“.
  - Wann ein Vorfall oder eine Datenpanne bekannt wurde (und das Risiko eines Behandlungsplans) korrigiert ein
    Manager nur mit Begründung; sie steht mit altem und neuem Wert im Audit-Log.
  - „Leitung anwesend“ im Management-Review ist kein Häkchen mehr: der Abschluss durch die Leitung setzt es.
    Bestehende Werte bleiben.
  - Hintergrund-Jobs (Import im Messenger-Modus) schreiben mit den Rechten der Person, die sie gestartet hat.
  - Abschnittsfreigaben im Richtlinien-Assistenten verweigern eine Rolle, die nicht zum Thema passt (bisher nur
    Warnung); die Audit-Checkliste wird beim ersten Öffnen nur noch für Prüfende erzeugt; die Azure-Anmeldung
    nimmt ihre Rücksprungadresse aus `DEFAULT_URI` statt aus dem Host-Header.

- **Audit-Log-Kette (B3):** Die Migration `Version20261109200000_AuditLogHmacLegacyCutoff` (Quick-Fix) merkt sich
  den letzten Eintrag mit altem Signaturformat. Die Signatur deckte bisher Sekundenbruchteile ab, die die Datenbank
  nie speichert — „HMAC-Kette verifizieren“ meldete deshalb jeden Eintrag als manipuliert. Neue Einträge sind voll
  prüfbar, ältere nur in ihrer Verkettung; die Prüfung nennt ihre Anzahl. Jede Organisation hat jetzt ihre eigene
  Kette, die Prüfung läuft als Hintergrundjob mit Fortschrittsseite. Nichts zu tun.

- **Nachweise bleiben (S29):** Ein Datensatz in einem Endzustand (Audit berichtet/abgeschlossen, Vorfall
  gelöst/geschlossen, Datenpanne gemeldet, Risiko behandelt/akzeptiert, Dokument freigegeben/veröffentlicht,
  Schulung abgeschlossen …) lässt sich nicht mehr löschen — weder einzeln noch per Massenlöschung, REST oder
  Assistent; er wird archiviert. Ebenso ein Datensatz, auf den ein Nachweis zeigt (z. B. Risiko mit
  Behandlungsplan): die Meldung nennt den Grund, die API antwortet 422.
- **Benutzer löschen = anonymisieren (S29):** Ein Konto, auf das Kommentare, Teilnahmen, Kenntnisnahmen oder
  Freigaben zeigen, wird anonymisiert („Anonymisiert #id“, inaktiv, ohne Rollen, E-Mail, Telefon, Bild,
  SSO-Kennung); die Nachweise bleiben. Nur ein Konto ohne Spuren verschwindet ganz.
- **Mindestaufbewahrung (S29):** Admin > Aufbewahrung nimmt keine kürzeren Fristen mehr an: Vorfälle, Risiken,
  Feststellungen, Dokumente und Freigabeläufe 3 Jahre, Assets und VVT 1 Jahr. Kürzere gespeicherte Werte gelten
  ab sofort als diese Untergrenze (0 = unbegrenzt bleibt). Datensätze mit Nachweis-Kindern bleiben stehen.
- **Dubletten nur noch Bericht (S29):** Quick-Fix und Datenreparatur führen Dubletten nicht mehr automatisch
  zusammen; sie listen sie zur Prüfung, Bereinigung von Hand.
- **Weitere Rechte (S29):** Massenlöschen von BC-Übungen, BC-Plänen, Änderungsanträgen und Bedrohungsmeldungen
  nur Admin; ein archiviertes Dokument wiederherstellen braucht vier Augen; einen Kommentar löscht nur ein
  Admin, mit Grund.
- **Kontraste und Barrierefreiheit (W11):** Gedämpfter Text, Erfolgs- und Warntext sowie Status-Pills sind
  etwas dunkler (hell) bzw. heller (dunkel), Formularfelder haben einen kräftigeren Rahmen — alles erreicht jetzt
  WCAG AA. Screenreader lesen Fehlermeldungen am Feld, Diagramm-Titel und Icon-Schaltflächen vor; Abschnitte langer
  Formulare und Prüfpunkte der Audit-Checkliste klappen auch per Tastatur (Enter/Leertaste) auf. Die Glocke nennt die Zahl
  neuer Meldungen, Navigations-Flyouts und Glocken-Panel gelten als Dialog statt Menü, Fortschrittsbalken haben einen Namen.
  Gesperrte Phasen der ISMS-Reise sind gestrichelt statt halbtransparent, die Zeilen im Compliance-Widget haben keinen
  farbigen Hintergrund mehr (nur noch den farbigen Rand). Der axe-Lauf meldet auf den zehn Kernseiten 0 Verstöße.
  Keine Aktion nötig.
  Nebenbei behoben: Details der Audit-Checkliste und der Framework-Anforderungen ließen sich gar nicht aufklappen.
- **Policy-Freigabe: letzter Schritt „published“ (T3):** Der Schritt der Kette „Policy Approval (W3)“ stand als
  `auto_action` auf `ROLE_USER` — jede angemeldete Person hätte eine Richtlinie abschließend freigeben können.
  Er ist jetzt ein Benachrichtigungsschritt (läuft von selbst durch, informiert die Manager). Bestehende Zeilen
  richtet die Migration `Version20261109170000` (Quick-Fix „Ausstehende Migrationen anwenden“). Sieben Bericht-
  und PDF-Routen (SoA-Vorschau, Konzern-One-Pager, Sicherheits- und Berichtsübersicht) tragen jetzt ein
  ausdrückliches `ROLE_USER`; für Personen ändert sich nichts.
- **Register: „Überprüft“ auch für die zuständige Person (T3):** Wen die Prüf-Erinnerung eines Registereintrags
  erreicht (Eigner, Rückfallrolle), bestätigt die Prüfung jetzt selbst; bisher brauchte die Schaltfläche
  `ROLE_MANAGER`.
- **Statusschritte prüfen die Rollen überall (S21):** Jeder Statuswechsel prüft die Rollen aus der
  Workflow-Definition (und die strengeren Overrides der Organisation) selbst, egal ob er über die
  Lebenszyklus-Schaltfläche, eine Fachseite, REST, den Assistenten (MCP), einen Job oder einen
  Vorschlag ausgelöst wird. Wer die Rolle nicht hat, bekommt „Für diesen Schritt fehlt die nötige
  Rolle“ bzw. 403. Spürbar vor allem bei: interne Audits (Bericht einreichen/überarbeiten nur
  `ROLE_AUDITOR`, Ablehnen und Abschließen nur `ROLE_CISO`; Anlegen und Kopieren nur Manager, Bearbeiten
  Manager oder Leitender Auditor), DSFA (Einreichen `ROLE_DPO`, Freigeben/Ablehnen `ROLE_CISO`),
  Transfer-Folgenabschätzung (`ROLE_DPO` oder Manager), Betroffenenanfragen und Datenpannen
  (`ROLE_DPO` oder die zuständige Person), Vorschlag „Behandlung abschließen“ (`ROLE_RISK_MANAGER`).
  Wer bisher einen solchen Schritt ohne die Rolle gemacht hat, braucht jetzt die Rolle unter
  Admin > Benutzer. Keine Migration.
- **Anmeldung:** Der zweite Faktor gilt je Anmeldung und Person, auch nach SSO und bei der
  Neuanmeldung mit Passwort; jeder TOTP-Code zählt einmal. Deaktivierte Benutzer und Mitglieder
  deaktivierter Organisationen sind überall abgewiesen, ihre Tokens widerrufen.
- **Rollen:** Prüferrollen (`ROLE_AUDITOR`, `ROLE_GROUP_CISO`, `ROLE_KONZERN_AUDITOR`) sind
  durchgehend schreibgeschützt; Auditoren laden das Audit-Paket selbst. Wer erinnert wird, darf dort
  handeln (Rolle ODER Verantwortlicher). Nicht-Manager bearbeiten nur eigene Risiken; das
  Audit-Log-Menü sehen nur Admins. VVT-/DSFA-Exporte ab Manager oder DSB, TIA „Bewerten“ nur DSB und
  Manager.
- **Rollenvergabe:** Niemand vergibt eine Rolle über der eigenen oder sich selbst `ROLE_TOP_MGMT`.
  Holding-Rollen (auch `ROLE_GROUP_BCM_OFFICER`) vergibt nur der Super-Admin; Org-Admins sehen Konten
  mit Holding-Rolle nur an. Admins richten kein TOTP mehr für andere ein, die Person macht das im
  Profil. Der CSV-Benutzerimport verlangt Passwörter mit der Mindestlänge der Organisation.
- **Freigaben und Lifecycle:** `/admin/workflows` ist nur noch eine Leseansicht („Freigabeketten“);
  wer freigibt, steuert die Rollenvergabe in der Benutzerverwaltung. Lifecycle-Overrides dürfen nur
  verschärfen: Overrides, die eine Norm-Pflicht lockerten (Freitextrollen wie `ROLE_USER`,
  Vier-Augen aus, Leitungs- oder DSB-Übergang umgehängt), wirken nicht mehr; die Seite zeigt sie als
  „Aktueller Wert“ und entfernt sie beim Speichern. Einwilligungs-Widerrufe dokumentieren nur DSB oder
  Manager, Ziele als erreicht markieren Manager oder die verantwortliche Person, Meldungszustellungen
  setzt nur das System.
- **Instanzbetrieb:** Setup-Assistent nach Abschluss und das Löschen eines Frameworks nur
  `ROLE_SUPER_ADMIN`; Super-Admins können keine Super-Admins imitieren. Ein Restore übernimmt keine
  Instanzrollen, Passwort-Hashes, SSO-Kennungen, API-Tokens oder Audit-Zeilen aus der Datei.
  Systemzustand, Schema-Update, composer, Cache/Logs löschen, Fehlerlog und Performance-Seite sind auf
  jeder Instanz nur noch dem Super-Admin offen (der erste Setup-Account ist Super-Admin). Bei mehreren
  Organisationen ändert nur der Super-Admin den geteilten Katalog (Mappings, Frameworks,
  Branchen-Presets, Mapping-Seeds); Org-Admins sehen einen Hinweis.
- **Nachweise schreibt der Schritt:** Freigabe-, Umsetzungs-, Prüf-, Abschluss- und Meldezeitpunkte
  (Änderungsantrag, Vorfall, BC-Übung/-Plan, Leitungsakzeptanz eines Lieferanten, Risikoakzeptanz und
  Behandlungsfreigabe) sind im Formular schreibgeschützt und entstehen über die Aktion auf der
  Detailseite („Freigeben“, „Als gemeldet markieren“, „Der Leitung vorlegen“, „Akzeptanz beantragen“ …).
  Eine Risikoakzeptanz braucht ein Ablaufdatum (höchstens 36 Monate); solange sie steht, ist die
  Restbewertung eingefroren. Übersicht: [Status-Lifecycle](docs/user-guide/STATUS_LIFECYCLE.md).
- **Löschen:** Assets nur nach Entsorgung oder binnen 24 h nach Anlage; die Aufbewahrungs-Löschung
  entfernt nur Datensätze im Endzustand. `app:sample-data:purge` verlangt `--tenant-id`.
- **Fristen:** Alle Erinnerungen laufen über einen Weg: „Mein Tag“, Glocke und tägliche Sammelmail
  (07:00 je Organisation, im Profil abwählbar). Neue Fristtypen u. a.
  Erfüllungs-Review („Review bestätigen“), NIS-2-Registrierungsänderung, TIA-Wiedervorlage; Übersicht
  unter Admin > Fristtypen ([Fristen](docs/DEADLINES_AND_RESPONSIBILITY.md)).
- **Erfüllung** wird aus den Daten abgeleitet und nachts um 00:45 neu berechnet; Handwerte neben
  einer Regel sind Overrides mit Begründung ([Erfüllung aus Daten](docs/user-guide/ERFUELLUNG_AUS_DATEN.md)).
- **Anzeige:** Datensatztext, der früher als HTML erschien, steht jetzt wörtlich da; Word-Exporte
  maskieren allen Text.
- **KI-Funktionen** sind standardmäßig aus (Admin > KI-Vorschläge).
- **`isms:load-annex-a-controls`** legt die 93 Annex-A-Controls je Organisation an (fehlende ergänzen,
  vorhandene bleiben unverändert); `--tenant=<code>` für genau eine Organisation. Früher entstanden Controls
  ohne Organisation, und Controls anderer Organisationen wurden zurückgesetzt.
- **`app:tisax:consolidate`** verschiebt eine TISAX-Bewertung nur noch auf eine Zeile derselben Organisation,
  nie mehr auf die gemeinsame Katalogzeile; ohne passende Zeile zieht die Altzeile selbst um.
- **Log-Warnung „saved without an organisation“:** Ein Bearbeitungsschritt hat einen Datensatz ohne
  Organisation gespeichert, den die eigene Organisation nicht sieht. Kein Handlungsbedarf beim Update; bitte
  als Fehler melden (Klasse steht in der Meldung).
- **Abmelden** leert Browser-Cache und Speicher der Seite (`Clear-Site-Data`); der Service Worker
  speichert nur noch Build-Dateien, keine Seiten, Berichte oder API-Antworten, und löscht beim ersten
  Laden die alten Caches. Offline erscheint nur noch die Offline-Seite.
- **Organisations-Restore ändert keine Nachweise mehr (S26):** Eine Wiederherstellung für eine Organisation
  (Org-Admin, oder Super-Admin mit gewählter Organisation) übernimmt aus der Datei keine Nachweis-Datensätze
  (Audit-Log, Leitungsentscheidungen, Audit-Freeze, SoA-Abbilder, Richtlinien-Kenntnisnahmen,
  Vier-Augen-Anfragen, Freigabeläufe, Dokumentversionen …) und löscht sie auch mit „Vor Wiederherstellung
  leeren“ nicht. Freigabe-, Melde- und Abschlussstempel (z. B. Risikoakzeptanz, Audit berichtet/freigegeben)
  und der Lifecycle-Status bestehender Datensätze behalten ihren Wert; Datensätze, die der Restore neu anlegt,
  beginnen ohne Nachweis im Anfangsstatus. Das Restore-Ergebnis nennt, was nicht übernommen wurde. Eine
  vollständige Rückkehr samt Nachweisen (etwa nach Datenverlust) ist ein Instanz-Restore durch den Super-Admin
  ohne gewählte Organisation — unverändert. Rund 40 weitere Schritt-Felder sind jetzt als Nachweis markiert
  und kommen damit auch nicht mehr über den Massenimport. Kein Handlungsbedarf.
- **Dateipfade aus Sicherungen (S19):** Eine Wiederherstellung übernimmt einen Logo-, Avatar-, PDF-
  oder Dokumentpfad nur in der erwarteten Form (`uploads/tenants/<datei>`, `uploads/users/<datei>`,
  `/uploads/documents/<datei>`, nur Dateiname); eine Organisationssicherung zusätzlich keinen Pfad, den
  eine andere Organisation nutzt, und kein Kopf-/Fußzeilen-HTML des Brandings. Abgewiesene Pfade stehen
  als Warnung im Restore-Ergebnis („Dateipfad … nicht übernommen“); der Datensatz behält seinen Wert.
  Logos aus ZIP-Sicherungen landen jetzt dort, wo der Datensatz sie sucht (`public/uploads/tenants/`).
  ZIP-Sicherungen enthalten jetzt auch die Profilbilder (`files/user_avatars/`, zurück nach
  `public/uploads/users/`); ältere Sicherungen bringen keine mit.
  Der Setup-Assistent gilt als abgeschlossen, sobald ein Konto existiert, auch ohne
  `var/setup_complete.lock` (die Datei wird dann neu geschrieben). Kein Handlungsbedarf.
- **Öffentliche Wege (S25):** Alle Seiten ohne Anmeldung sind je IP gedrosselt: Probes
  (`/health`, `/readyz`, `/metrics`) 120 Aufrufe pro Minute, SSO/SAML/OAuth 300, Quick-Fix 120,
  Trust Center und Lieferantenfragebogen wie bisher 60; darüber antwortet die Seite 429. Ein Monitor,
  der öfter als alle halbe Sekunde prüft, muss langsamer werden. Logo und Profilbild nehmen nur noch
  Bilder (JPG, PNG, GIF, WebP); bereits hochgeladene Dateien bleiben. PDFs lesen lokale Dateien nur noch
  aus `public/` — Logos in Richtlinien-PDFs erscheinen dadurch jetzt, vorher fehlten sie. Globale
  Tour-Texte ändert nur der Super-Admin. Kein Handlungsbedarf.
- **Exporte** und Downloads verlangen überall eine Rolle (`#[IsGranted]`), auch die
  Compliance-Exporte. Geplante Berichte bieten nur Berichtsarten aktiver Module an.
- **Zuständigkeit (S20):** Wer an einem Datensatz verantwortlich ist, darf dort handeln (Freigaben,
  Meldung, Abschluss). Deshalb verknüpft nur noch ein Manager eine Person mit einem Benutzerkonto (das
  Feld ist für andere schreibgeschützt, jede Änderung steht im Audit-Log), und wer kein Manager ist,
  trägt sich an einem bestehenden Datensatz nicht selbst als Eigner, Bearbeiter, Freigeber oder
  Vertretung ein — außer er hält ihn schon. Das gilt für Formular, REST, MCP und Import (Formular:
  Fehlermeldung, sonst 403). Beim Anlegen darf man sich weiter selbst eintragen. Bitte nach dem Update
  in Personen prüfen, ob jede Verknüpfung mit einem Konto stimmt.
- **Audit-Checkliste (S20, ISO 27001 9.2):** Urteile speichern nur Auditoren, Manager und Leitauditor
  oder Auditteam des Audits. Ein Urteil wirkt erst auf die Erfüllung, wenn das Audit berichtet ist
  (Status „berichtet“, „freigegeben“, „abgeschlossen“); Urteile laufender Audits zeigen sich danach.
- **Schreibregeln für jeden Weg (S22):** Einstufung und Zuständigkeit sind Manager-Daten. An einem
  bestehenden Datensatz ändern Schwere, Meldepflicht-Kennzeichen, Schutzbedarf (C/I/A,
  Klassifizierung), Kritikalität von Lieferanten, RTO/RPO, Sicherheitsstufe von Standorten, Fristen von
  Schwachstellen und Patches u. ä. nur Manager oder die für den Datensatz verantwortliche Person;
  andere sehen das Feld schreibgeschützt (Formular) bzw. bekommen 403 (REST, Assistent, Import).
  Erzählende Felder bleiben für alle bearbeitbar. Wer einen fremden Datensatz nicht hält, gibt ihn
  auch nicht an jemand anderen weiter (bisher konnten sich zwei Nicht-Manager gegenseitig eintragen).
  Der Entdeckungszeitpunkt von Vorfällen und Datenpannen sowie der Risikobezug eines
  Behandlungsplans werden beim Anlegen gesetzt und nur von Managern korrigiert; ein Import-Update
  überschreibt sie nicht. Schulungen bearbeiten nur Manager und die Trainerin/der Trainer. Abschluss-,
  Wirksamkeits-, Verifizierungs-, Behebungs-, Ausroll- und Antwortzeitpunkte (Maßnahmen,
  Audit-Feststellungen, Schwachstellen, Patches, Schulungen, Betroffenenanfragen) setzt der
  jeweilige Statusschritt; im Formular sind sie schreibgeschützt, Import und REST schreiben sie
  nicht mehr (REST: `completionDate` von Schulungen, `securityScore`/`lastSecurityAssessment` von
  Lieferanten, `lastReviewDate` von Controls). Der Massenimport prüft jede Zeile mit denselben
  Regeln wie das Formular schon in der Vorschau; ungültige Zeilen erscheinen dort als Fehler. Die
  Verfügbarkeit eines Assets fällt beim Import (auch GSTOOL) nicht unter den Wert aus der BIA.
  Keine Migration, kein Klick.
- **Importe (W9):** Erreicht ein Compliance-Mapping-Import die „Import 4-Augen-Pflicht ab Zeilen“
  (Admin > Compliance-Richtlinien, Standard 50, 0 = aus), lässt er sich erst nach der Freigabe genau
  dieser Datei durch eine zweite Person festschreiben („Freigabe anfordern“ in der Vorschau, Freigabe im
  4-Augen-Posteingang); bisher war das nur ein Hinweis. Der TISAX-Import legt das gemeinsame
  TISAX-Framework nur noch an, wer den Katalog schreiben darf (bei mehreren Organisationen der
  Super-Admin), und schaltet ein deaktiviertes nicht wieder ein; Vorschau und Bestätigungsseite schreiben
  nichts mehr. Der Bibliotheks-Export enthält keine TISAX-Zeilen anderer Organisationen. Der
  CSV-Benutzerimport legt auch beim Super-Admin Konten in der aktuellen Organisation an. Die alte
  JSON-Seite `/admin/data/import` (schrieb nie etwas) ist entfallen; Einstieg ist der Import-Hub.
  Upload-Dateien nie festgeschriebener Bulk-Importe löscht der Scheduler nach 30 Tagen
  (`app:import:purge-abandoned`, 03:35).
- **DORA Art. 26:** Der Compliance-Wizard wertet TLPT nur noch als erfüllt, wenn ein abgeschlossener
  TLPT mit Enddatum und Zusammenfassung in den letzten 36 Monaten vorliegt; ein geplanter Eintrag reicht
  nicht mehr. Die DORA-Erfüllung kann dadurch sinken.
- **Einstellungen ohne Wirkung entfernt** (`Version20261109093000_DropUnusedAdminSettings` löscht die
  Spalten): Policy-Optik ohne Schriftart, Deckblatt-Muster und Custom-CSS; Report-Optik ohne
  Deckblatt-Muster, Standard-Zielgruppe, Wasserzeichen-Deckkraft, Schriftart, Seitenausrichtung,
  Diagramm-Farbschema und Custom-CSS (Tabs „Allgemein“, „Typografie“, „Erweitert“ entfallen);
  E-Mail-Branding ohne Logo-URL (auch der SystemSettings-Schlüssel `email.default_logo_url` wird nicht
  mehr gelesen); Planungs-Einstellungen ohne „Standard-Wiederholung“. Keiner dieser Werte wurde je
  ausgewertet; Dokumente und Mails sehen nach dem Update gleich aus.
- **Einstellungen, die jetzt wirken** (vorher gespeichert, aber nie gelesen):
  - Ein **deaktivierter Benachrichtigungskanal** oder eine deaktivierte Regel stellt nichts mehr zu,
    auch nicht bereits eingereihte Zustellungen oder Digests (sie werden als fehlgeschlagen markiert).
    Der **Schweregrad-Filter** einer Regel greift.
  - **Incident-SLA:** Die Lösungsfrist ist die Frist des Vorfalls in „Mein Tag“ und den Erinnerungen;
    nach Ablauf der Eskalationsfrist werden ISB und CISO mit informiert.
  - **Lieferanten-Kritikalität:** Listen, Filter, Formular und Detailseite zeigen die eigenen Stufen
    (Bezeichnung, Farbe); neue Lieferanten starten mit der Standard-Stufe.
  - **Zeitzone der Organisation** (Admin > Organisationen) gilt für alle angezeigten Zeiten und hat
    Vorrang vor der Instanz-Zeitzone. Wer abweichende Organisations-Zeitzonen gepflegt hat, sieht
    Zeiten nun in dieser Zone.
  - **Policy- und Report-Optik:** Inhaltsverzeichnis, Historie, Annex-A-Bezüge, Unterschriftszeilen,
    Logo-Größe, Wasserzeichen, Seitenrand, Fußzeile, Management-Summary, Anhang, Verteiler und
    Haftungshinweis wirken in Vorschau, HTML und PDF.
  - **E-Mail-Branding:** Fußzeilentext und Support-Adresse stehen unter jeder ausgehenden Mail;
    die Support-Adresse ist Reply-To, wenn die Mail keine eigene nennt.
  - **Vererbung über Mappings** (Admin > Compliance-Richtlinien) wird bei der Framework-Aktivierung
    gelesen; der Container-Parameter entfällt.
  - **MRIS-KPIs** sind überall an, bis sie in den Organisations-Einstellungen abgeschaltet werden
    (die SoA blendete sie bisher ohne Einstellung aus).
  - **Organisationsprofil** unter Admin > Organisationen fragt nur noch die Unternehmensgröße ab;
    Branche, Land und Beschreibung pflegt der Organisationskontext (ISO 27001 4.1).
- **Lifecycle-Automatik:** Die Regel, die Risiken innerhalb des Risikoappetits automatisch
  akzeptierte, entfällt (sie lief nie: Akzeptanz braucht vier Augen). Die Incident-Regel heißt
  `investigate_when_assessed` und startet die Untersuchung, sobald die Bewertung vollständig ist.
- **Richtlinien-Bestätigungen schließen:** Kampagne, Bestätigung, Posteingang und „Mein Tag“ nutzen
  eine Version. Bisher blieb die offene Anfrage nach dem Klick stehen und erinnerte weiter. Der
  nächtliche Lauf `app:policy-wizard:send-ack-requests` (05:40, neu im Scheduler) legt Anfragen für
  später hinzugekommene Personen an und zieht unschließbare zurück (alte Version, Zielgruppe
  verlassen, deaktiviert, Dokument nicht mehr veröffentlicht); alte offene Zeilen werden so in der
  ersten Nacht bereinigt, ohne Klick. Erledigte Bestätigungen bleiben als Nachweis. Der
  Bestätigungs-Posteingang zeigt nur noch Dokumente mit „Bestätigung erforderlich“ oder aus dem
  Policy-Wizard, und die auf der Dokumentseite gewählte Zielgruppe gilt überall.
- **Audit-Freeze** ist für Auditoren lesbar; Anlegen und PDF-Erzeugung bleiben Managern vorbehalten.
- **Compliance-Exporte** brauchen das Modul `compliance`, wie die Seiten, aus denen sie kommen.
- **Modul an/aus** steht im Audit-Log (`module.activated` / `module.deactivated`).
- **Worker-Modus (Messenger):** Die Cron-Zeile verarbeitet auch `scheduler_default`
  (`messenger:consume scheduler_default scheduler async …`, Admin > Queue-Status zeigt sie); ohne
  liefen die eingebauten Zeitpläne in diesem Modus nicht. Mails, die länger als 15 Minuten in der
  Warteschlange liegen, färben den Worker-Status rot.
- **Nicht zugestellte Mails** verschwinden nicht mehr still: Mails, die der Worker nach drei Versuchen aufgibt (Mailserver
  oder Empfängerpostfach lehnt sie ab), liegen in der Fehler-Warteschlange; sie färben den Worker-Status rot, der
  rote Hinweis oben nennt die Anzahl, und Admin > Queue-Status zeigt Empfänger, Betreff und die Antwort des Servers
  (nur der Instanz-Betreiber, „Als gesehen entfernen“ setzt die Ampel zurück). Die Antwort des Servers nennt die Ursache;
  sie liegt beim Mailserver bzw. Empfängerpostfach, nicht in der Anwendung.
- **Feste Wertelisten auch über REST, MCP und Import:** Felder mit festem Wertevorrat (Rechtsgrundlage Art. 9,
  Kritikalität, Kategorie, Schweregrad u. a., rund 75) prüft jetzt die Entität selbst. Ein unbekannter Wert ergibt
  eine Validierungsmeldung („Not saved“ bzw. 422) statt „Data too long“ und 500. Ein bestehender Datensatz mit einem
  Wert außerhalb der Liste lässt sich erst nach Korrektur speichern (das Formular verlangte das schon). Der Test
  `FixedValueFieldsValidatedTest` findet neue Felder selbst.
- **Logs:** Ein Client-Fehler (400, 409, 410, 415, 422, 429, etwa ein Login-POST ohne Benutzername) steht als
  Warnung statt als ERROR im Log; 5xx und alle anderen Ausnahmen behalten ihre Stufe.
- **Hintergrundaufgaben je Organisation:** Der Worker setzt nach jeder Aufgabe den
  Organisationskontext zurück. Bisher konnte ein geplanter Bericht, der KPI-Snapshot oder ein
  Admin-Job die Organisation für die nächste Aufgabe festhalten: das nächtliche Instanz-Backup enthielt
  dann nur eine Organisation, Erinnerungen und SLA-Hinweise der anderen kamen zu spät. Kein Klick nötig;
  Instanz-Backups, die vor dem Update auf Mehr-Organisations-Instanzen nachts entstanden sind, nach dem
  Update durch ein neues ersetzen (Admin > Backup), bevor `app:backup:prune` die älteren vollständigen
  löscht. Die nächtliche Erfüllungsberechnung bewertet die Wizard-Prüfungen jetzt mit dem Scope der
  jeweiligen Organisation; Werte können sich einmalig ändern.
- **Audit-Log-Aufbewahrung:** Die nächtliche Bereinigung (02:45) löscht jetzt wirklich (geplant mit
  `--force`; ohne Terminal antwortete die Rückfrage bisher immer „nein“). Gelöscht wird nur, was älter
  ist als die Frist unter Admin > Audit-Log > Aufbewahrung (mindestens 365 Tage).
- **„Warteschlange jetzt abarbeiten“** (Admin > Worker-Status) nur noch für den Super-Admin: die
  Warteschlange enthält Jobs und Mails aller Organisationen. Der wöchentliche Log-Eintrag
  „Compliance report generated“ entfällt (er zählte instanzweit und ging an niemanden).
- **T4 (Gates gegen Umgehung, keine Migration):** Eine Zeile ohne Organisation, die eine Anfrage einer
  Organisation speichert, wird außerhalb der Tests jetzt repariert statt nur protokolliert (neue Zeile bekommt die
  Organisation der Anfrage, eine bestehende behält ihre; die Warnung im Log endet jetzt auf „Repaired: …“). Das
  NIS-2-Registrierungsprofil und das Policy-Profil entstehen erst beim ersten Speichern, nicht mehr beim Ansehen.
  Nachweisdateien eines Dokuments kommen in Evidenz-Exporten nur noch aus `var/uploads` (ein alter Pfad im
  Web-Root wird nicht mehr mitgepackt; `/quick-fix` bzw. nächtlich `app:uploads:protect` zieht ihn um). Für
  Entwickler: die Python-Gates `check_stored_file_paths.py` und `check_tenant_pin_restore.py` sind PHPStan-Regeln.
- **G1a (Gate-Unterbau, keine Migration, nichts zu klicken):** Der Massenimport (Admin > Datenimport, Excel/CSV) weist
  eine Zeile ab, die den Status eines Datensatzes mit Lebenszyklus oder einen Erfüllungswert ändern will
  („Field "status" is set by its workflow, not by an import.“); Statuswechsel laufen über den Lebenszyklus. Eine
  Statusspalte, die leer ist oder den aktuellen Wert wiederholt (Re-Import eines Exports, Anfangsstatus eines neuen
  Datensatzes), wird übersprungen. Für Entwickler:
  `#[OnlyCalledFrom]` ersetzt `NoDirectSetStatusRule` und den Typteil von Gate 85; neu ist Gate 107 (dynamische
  Aufrufe, `new $klasse`, Reflection, `Closure::bind`, `unserialize`, Klassennamen als String —
  `// @dynamic-call-ok: <Grund>`).

- **R1 (Routen-Sweep mit Rollenmatrix, keine Migration):** Der Aufruf der Mandanten-Kontext-Schnittstelle
  (`/admin/tenants/api/tenants/{id}/isms-context`) schreibt den Firmennamen nicht mehr in den ISMS-Kontext; der Name wird beim
  Speichern des Kontexts nachgezogen. Der Export eines Bibliotheks-Frameworks (CSV/YAML) steht im Audit-Log als „export“ statt
  als „create“. Der Nutzungszähler der Berichtsvorlagen zählt Klone statt Seitenaufrufe (Vorschau und PDF schreiben nicht mehr). Eine Anfrage kann eine bestehende Zeile nicht mehr in eine Organisation außerhalb ihres Konzernbaums verschieben
  (Super-Admin-Reparaturen ausgenommen).
- Kennzahlen umbenannt, Werte unverändert: „Gesamtkonformität“ heißt jetzt „Anforderungen erfüllt“ (Durchschnitt über die Rahmenwerke), „Control-Compliance“ und die Kachel „Compliance“ im Executive-Bericht heißen „Maßnahmen umgesetzt“. Die Mapping-Abdeckung zählt nur noch freigegebene Zuordnungen, Entwürfe stehen daneben; der Wert kann dadurch sinken. Migration `Version20261220120000_SampleDataScales` rechnet BIA-Bewertungen über 5 (nur aus alten Beispieldaten möglich) auf die Skala 1–5 um.

### SSO (Azure, SAML, OIDC)

- `DEFAULT_URI` muss die öffentliche Adresse tragen, sonst bricht SAML ab (Entity-ID `<DEFAULT_URI>/saml/metadata`).
  Seit S25 gilt das auch für OIDC: die `redirect_uri` ist `<DEFAULT_URI>/sso/<slug>/callback` (der
  SSO-Assistent zeigt sie so an). Steht beim Anbieter eine andere Adresse (z. B. mit internem
  Hostnamen), dort die angezeigte eintragen.
- `/de/saml/*` (Metadaten, ACS) und `/de/oauth/azure/*` sind jetzt ohne Anmeldung erreichbar; vorher
  leitete die Sicherheitsregel auf die Anmeldeseite um (die Regel nannte Pfade ohne Sprachpräfix).
- IdP-initiierte SAML-Anmeldung („Meine Apps“-Kachel) wird abgewiesen; Anmeldung über den SAML-Knopf.
- Azure (env): `AZURE_TENANT_ID` muss eine GUID sein oder `AZURE_ALLOWED_TENANT_IDS` gesetzt.
  E-Mail-Verknüpfung ist standardmäßig aus und braucht den Claim `xms_edov`.
- OIDC: Anbieter ohne Issuer und ohne Discovery lehnen Anmeldungen ab; bestehende Konten werden nur
  mit `email_verified` verknüpft, sonst verknüpft der Admin von Hand.
- SAML braucht HTTPS (Binding-Cookie `SameSite=None; Secure`); die Antwort muss im selben Browser
  ankommen.
- SSO-Rollen-Mappings auf privilegierte Rollen oder Freitext werden ignoriert; Admin > SSO zeigt sie als
  „nicht vergebbar“, dort neu aus der Liste wählen. Eine OIDC-Anmeldung ersetzt nur die vom Anbieter
  verwalteten Rollen.
- Mehrere Webserver brauchen einen gemeinsamen Cache. Ein nackter Aufruf von `/logout` meldet nicht
  mehr ab, der Menülink schon. Der Lieferanten-Fragebogen-Link gilt 90 Tage.
- KRITIS-Sektorprofile (Richtlinien-Generator): Paragrafen der BSI-KritisV, Schwellenwerte und das Prüfintervall (36 Monate nach BSIG § 39) sind am Gesetzestext korrigiert. Die rechtlichen Anker (Normverweis, Prüfintervall) bereits angelegter Vorlagen gleicht der automatische Update-Lauf nach dem Deploy an (Schritt „policy_templates“); die Texte kommen mit dem Code. Bereits erzeugte Richtlinien-Dokumente bleiben unberührt.
- KRITIS-Anforderungskatalog und seine Zuordnungen zu ISO 27005 / ISO 22301 zitieren jetzt BSIG 2025 (§§ 30, 31, 32, 39, 65) statt der aufgehobenen §§ 8a, 8b, 14. Die Kennungen (`KRITIS-8a-*`) bleiben, bestehende Erfüllungsdaten bleiben erhalten. Nachweisintervall drei Jahre (§ 39), Meldestufen 24 h / 72 h / ein Monat (§ 32). Der automatische Update-Lauf nach dem Deploy liest den Katalog neu ein (Schritt „kritis_catalogue“), aber nur dort, wo das Rahmenwerk KRITIS bereits geladen ist; keine Kommandozeile nötig.
- ISO-22301-Katalog folgt der Gliederung von ISO 22301:2019: 6.2/6.3, 8.2.2 (Business-Impact-Analyse), 8.2.3 (Risikobewertung), 8.3.2–8.3.5 (Identifikation, Auswahl, Ressourcen, Umsetzung der Lösungen), 8.4.2 und 8.4.4 tragen jetzt die Titel der Norm. Eine Migration verschiebt bestehende Zeilen samt Bewertung, Nachweis und Zuordnung auf die neue Nummer (alt 8.2.4 → 8.2.3, alt 8.3.2 → 8.3.3, alt 8.3.3 → 8.3.4, alt 8.3.4 → 8.3.5); die neue Klausel 8.3.2 legt der automatische Update-Lauf an (Schritt „iso22301_catalogue“), keine Kommandozeile nötig. Die alte Zeile 8.2.3 „Time Frames for Recovery“ gibt es in der Norm nicht: sie bleibt als „LEGACY-ISO22301-8.2.3“ erhalten, wenn daran Bewertung oder Nachweis hängt (RTO/RPO/MTPD gehören zur Business-Impact-Analyse 8.2.2), sonst entfällt sie. Bitte Bewertungen von 8.2.2 prüfen, sie umfassen jetzt auch die Zeitrahmen.
