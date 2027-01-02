# Changelog

Alle wesentlichen Aenderungen an diesem Projekt werden in dieser Datei dokumentiert.
Format basiert auf [Keep a Changelog](https://keepachangelog.com/de/1.1.0/).

## [5.3.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v5.2.0...v5.3.0) (2027-01-02)


### Added

* **admin:** Systemrollen auf der Reparaturseite prüfen und ergänzen ([#1755](https://github.com/moag1000/Little-ISMS-Helper/issues/1755)) ([#1763](https://github.com/moag1000/Little-ISMS-Helper/issues/1763)) ([b0ab4b5](https://github.com/moag1000/Little-ISMS-Helper/commit/b0ab4b5e35ac2f4042d996a842e06a7790ed8143))
* **bsi:** Gefährdung je Objekt als unerheblich festhalten (200-3) ([#1807](https://github.com/moag1000/Little-ISMS-Helper/issues/1807)) ([f0b6406](https://github.com/moag1000/Little-ISMS-Helper/commit/f0b640618cd2f3866ec6c640fb5e6415bc505dc4))
* **crypto:** Risikoregister-Verknüpfung und CBOM-Import im Kryptoinventar ([#1809](https://github.com/moag1000/Little-ISMS-Helper/issues/1809)) ([45db997](https://github.com/moag1000/Little-ISMS-Helper/commit/45db997ce5a48f1562ba0eb5cef8ffc11b4dddc9))
* **dora:** Register-Pflicht folgt dem Einreichungsfenster, Einreichung erledigt sie ([#1798](https://github.com/moag1000/Little-ISMS-Helper/issues/1798)) ([a4a95f3](https://github.com/moag1000/Little-ISMS-Helper/commit/a4a95f3fa48581d8849a1317d7ed565b500a454e))
* **evidence:** angenommene Abweichung deckelt die abgeleitete Erfüllung (Roadmap 1) ([#1799](https://github.com/moag1000/Little-ISMS-Helper/issues/1799)) ([092d6d7](https://github.com/moag1000/Little-ISMS-Helper/commit/092d6d7f10ba0821b576eaf394d49b5f6831cb03))
* **register:** Post-Quanten-Migrationsplanung im Kryptoinventar (BSI-Fristen als Maßstab) ([#1774](https://github.com/moag1000/Little-ISMS-Helper/issues/1774)) ([7cbb55f](https://github.com/moag1000/Little-ISMS-Helper/commit/7cbb55fc7da1ad6e084fd75bec05164a1999d39e))


### Fixed

* **crypto:** Hybrid verdeckt keine klassische Signatur, Veraltetes sofort fällig ([#1778](https://github.com/moag1000/Little-ISMS-Helper/issues/1778)) ([#1785](https://github.com/moag1000/Little-ISMS-Helper/issues/1785)) ([a288414](https://github.com/moag1000/Little-ISMS-Helper/commit/a288414c6e6682cbddeaf9d07c0c33b14c3dc530))
* **deadline:** Stellvertretungen zählen in allen Fristenquellen ([#1802](https://github.com/moag1000/Little-ISMS-Helper/issues/1802)) ([6e44d86](https://github.com/moag1000/Little-ISMS-Helper/commit/6e44d8696fa385c949b499fd4e346cc2b694658c))
* **entity:** Status-Spalten nennen ihre erlaubten Werte, abgeleitet aus dem Enum ([#1794](https://github.com/moag1000/Little-ISMS-Helper/issues/1794)) ([2e78e34](https://github.com/moag1000/Little-ISMS-Helper/commit/2e78e34d085b00ae63fd2b6179f5f13980d5ff0a))
* **i18n:** Prozentwerte und Dezimalzahlen repo-weit in der Schreibweise der Seite ([#1769](https://github.com/moag1000/Little-ISMS-Helper/issues/1769)) ([#1775](https://github.com/moag1000/Little-ISMS-Helper/issues/1775)) ([b5f6687](https://github.com/moag1000/Little-ISMS-Helper/commit/b5f66871731f3b9f8d98cd13f45fbd0e9ed160af))
* **i18n:** Rollenname bei der MFA-Pflicht wieder sichtbar, Test für alle Mehrzahltexte ([#1766](https://github.com/moag1000/Little-ISMS-Helper/issues/1766)) ([#1772](https://github.com/moag1000/Little-ISMS-Helper/issues/1772)) ([cb77879](https://github.com/moag1000/Little-ISMS-Helper/commit/cb778798977809d2f44da5385f2c2c7ffdc2580d))
* **library:** erfundene state_history-Freigaben aus allen Mapping-Fixtures entfernt ([#1825](https://github.com/moag1000/Little-ISMS-Helper/issues/1825)) ([5419583](https://github.com/moag1000/Little-ISMS-Helper/commit/541958359321f0f23eb1e52190f6aeb6e2a7ce9c))
* **mapping:** Gegenrichtung NIS-2 -&gt; C5:2026 ehrlich, Herkunft bereinigt ([#1822](https://github.com/moag1000/Little-ISMS-Helper/issues/1822)) ([dcc7dd7](https://github.com/moag1000/Little-ISMS-Helper/commit/dcc7dd7169d02e0f4ce6c2c5429f097f8c7d2e1f))
* **mapping:** NIS-2 Art. 21(2)(d) nennt Baustein OPS.2.3 statt des entfallenen OPS.2.1 ([#1806](https://github.com/moag1000/Little-ISMS-Helper/issues/1806)) ([b8baf04](https://github.com/moag1000/Little-ISMS-Helper/commit/b8baf04081ec7442d6ed8bc93947accbee7ad22a))
* **mapping:** NIS-2 Art. 21(2)(d),(e) gegen BSI ehrlicher führen ([#1815](https://github.com/moag1000/Little-ISMS-Helper/issues/1815)) ([b966371](https://github.com/moag1000/Little-ISMS-Helper/commit/b9663711b38f80c70b50386f1badd3c4f0c95606))
* **mapping:** TISAX-Zuordnungen zu ISO 27001 und NIS-2 nennen ihre Konfidenz selbst ([#1805](https://github.com/moag1000/Little-ISMS-Helper/issues/1805)) ([77f2930](https://github.com/moag1000/Little-ISMS-Helper/commit/77f2930f1fa2729170da4db9b598a2e0bf3cbc76))
* Monatsreihen, Passwortseite, Sprache und Zahlen ([#1767](https://github.com/moag1000/Little-ISMS-Helper/issues/1767) [#1768](https://github.com/moag1000/Little-ISMS-Helper/issues/1768) [#1769](https://github.com/moag1000/Little-ISMS-Helper/issues/1769)) ([#1773](https://github.com/moag1000/Little-ISMS-Helper/issues/1773)) ([e923f1f](https://github.com/moag1000/Little-ISMS-Helper/commit/e923f1fba5d6145903c240f02dfd44a849bce536))
* **my-day:** Schlüssel der Rahmenwerk-Lücke ohne Wurzel zeigte "item.framework_coverage" ([#1779](https://github.com/moag1000/Little-ISMS-Helper/issues/1779)) ([#1786](https://github.com/moag1000/Little-ISMS-Helper/issues/1786)) ([e845848](https://github.com/moag1000/Little-ISMS-Helper/commit/e8458486b03c5ea1cb81a78eb977f62c4c7e8e47))
* **policy:** SOC-2-Richtlinien vollständig ins Englische, Vertragstest prüft Deutsch in englischen Texten ([#1801](https://github.com/moag1000/Little-ISMS-Helper/issues/1801)) ([9dbe608](https://github.com/moag1000/Little-ISMS-Helper/commit/9dbe60831b743295f1ee76c798633ad87637ade9))
* **privacy:** Datenpannen-Entwurf ist ein Zustand der Regeln; Kontext-Bearbeitung ohne Organisation geschlossen ([#1790](https://github.com/moag1000/Little-ISMS-Helper/issues/1790)) ([a31e7ac](https://github.com/moag1000/Little-ISMS-Helper/commit/a31e7ac3a22e2f4c60624a81cf8f3187c1cb6293))
* **register:** CBOM-Import behält Ablaufdatum und Herkunft, faltet Verfahren ein ([#1832](https://github.com/moag1000/Little-ISMS-Helper/issues/1832)) ([#1837](https://github.com/moag1000/Little-ISMS-Helper/issues/1837)) ([4e06fe6](https://github.com/moag1000/Little-ISMS-Helper/commit/4e06fe646d41beca7710be2e3d57c13879a963a6))
* **repair:** Super-Administrator ohne Rechtesatz ausdruecklich benannt, Abdeckung der Systemrollen per Test ([#1776](https://github.com/moag1000/Little-ISMS-Helper/issues/1776)) ([#1777](https://github.com/moag1000/Little-ISMS-Helper/issues/1777)) ([9166f66](https://github.com/moag1000/Little-ISMS-Helper/commit/9166f66d273cb40ad0a21a0c48beebb5e4213d3b))
* **security:** Freigaben und Vorfallstatus nur über ihre Türen; weitere Felder mit festem Wertevorrat; Kennzahl vor dem Merge gefunden ([#1811](https://github.com/moag1000/Little-ISMS-Helper/issues/1811)) ([7f07287](https://github.com/moag1000/Little-ISMS-Helper/commit/7f072876cec4a6a6e18ad14c34b87ad0bfe2ee79))
* **security:** Rollen und Aktiv-Schalter eines Kontos nur über benannte Türen ([#1804](https://github.com/moag1000/Little-ISMS-Helper/issues/1804)) ([a2ddbea](https://github.com/moag1000/Little-ISMS-Helper/commit/a2ddbea5f40448aab9ba49e2051edc10591ed275))
* **sso:** SAML- und Azure-Konten bekommen den Rechtesatz Benutzer, gelöschte Konten nicht (ROADMAP 4) ([#1800](https://github.com/moag1000/Little-ISMS-Helper/issues/1800)) ([b76fd85](https://github.com/moag1000/Little-ISMS-Helper/commit/b76fd85b1ad56db1c448c4f661557f0e1f35cab5))
* **ui:** Abzeichen nicht mehr abgeschnitten ([#1780](https://github.com/moag1000/Little-ISMS-Helper/issues/1780)) ([#1783](https://github.com/moag1000/Little-ISMS-Helper/issues/1783)) ([555ad0e](https://github.com/moag1000/Little-ISMS-Helper/commit/555ad0e97fa5c334692b3b73289e4e30c2bd7d81))
* **ui:** Anmeldehinweis nach Rollenänderung ([#1787](https://github.com/moag1000/Little-ISMS-Helper/issues/1787)) und Textreste ([#1769](https://github.com/moag1000/Little-ISMS-Helper/issues/1769)) ([#1788](https://github.com/moag1000/Little-ISMS-Helper/issues/1788)) ([7d0d96a](https://github.com/moag1000/Little-ISMS-Helper/commit/7d0d96aad32eac5d6b1005f6380e282c42762f4b))
* **ui:** Betragskarte rät nicht am Textmuster, Risikoseite zeigt 850.000 € ([#1827](https://github.com/moag1000/Little-ISMS-Helper/issues/1827)) ([#1836](https://github.com/moag1000/Little-ISMS-Helper/issues/1836)) ([07de475](https://github.com/moag1000/Little-ISMS-Helper/commit/07de47503688faf3d57913aaf085151a1248c112))
* **ui:** Breitenbegrenzung zusammen mit .container wieder wirksam ([#1830](https://github.com/moag1000/Little-ISMS-Helper/issues/1830)) ([#1833](https://github.com/moag1000/Little-ISMS-Helper/issues/1833)) ([c7671eb](https://github.com/moag1000/Little-ISMS-Helper/commit/c7671ebd61875ab8498d367be8731c9943221bd9))
* **ui:** Dezimalkomma in PDF-Vorlagen, E-Mail und BIA; Hinweis der MFA-Abfrage ueberlebt Turbo ([#1769](https://github.com/moag1000/Little-ISMS-Helper/issues/1769), [#1787](https://github.com/moag1000/Little-ISMS-Helper/issues/1787)) ([#1792](https://github.com/moag1000/Little-ISMS-Helper/issues/1792)) ([a8fd1cf](https://github.com/moag1000/Little-ISMS-Helper/commit/a8fd1cf54f44df695252b245025bcfe2ab25de56))
* **ui:** Formulare mit Seitenantwort schalten Turbo ab ([#1828](https://github.com/moag1000/Little-ISMS-Helper/issues/1828)) ([#1834](https://github.com/moag1000/Little-ISMS-Helper/issues/1834)) ([4f79c53](https://github.com/moag1000/Little-ISMS-Helper/commit/4f79c5352d3fa6d3e0add7706d6c270d50e76475))
* **ui:** Neu-/Bearbeiten-Links nur dort, wo die Seite sich für die Rolle öffnet ([#1829](https://github.com/moag1000/Little-ISMS-Helper/issues/1829)) ([#1838](https://github.com/moag1000/Little-ISMS-Helper/issues/1838)) ([00e153f](https://github.com/moag1000/Little-ISMS-Helper/commit/00e153fbbcfb9efd36975b22460293f4f2c09040))
* **ui:** Prozentwerte und Tage in der Schreibweise der Seite ([#1831](https://github.com/moag1000/Little-ISMS-Helper/issues/1831)) ([#1835](https://github.com/moag1000/Little-ISMS-Helper/issues/1835)) ([6e08223](https://github.com/moag1000/Little-ISMS-Helper/commit/6e08223bcc4cc2d54143eaa816c6617d8b89569c))
* **ui:** Querverweise auf Datenpanne, Workflow-Lauf und Hinweis-Aktion nur für Berechtigte ([#1829](https://github.com/moag1000/Little-ISMS-Helper/issues/1829)) ([#1839](https://github.com/moag1000/Little-ISMS-Helper/issues/1839)) ([1f53866](https://github.com/moag1000/Little-ISMS-Helper/commit/1f5386666747e168f88b17945ed1c8182151eeda))
* **ui:** Seiten bieten nur Aktionen an, die die Route erlaubt; sechs tote Knöpfe ([#1808](https://github.com/moag1000/Little-ISMS-Helper/issues/1808)) ([3aadb31](https://github.com/moag1000/Little-ISMS-Helper/commit/3aadb31c262cc53268d955a8445f2d53e07d6ca8))
* **users:** Konto speichern löscht die Rechtesätze nicht mehr ([#1765](https://github.com/moag1000/Little-ISMS-Helper/issues/1765)) ([#1771](https://github.com/moag1000/Little-ISMS-Helper/issues/1771)) ([8c5c1e6](https://github.com/moag1000/Little-ISMS-Helper/commit/8c5c1e64b89265386935faabf9c073215dae2969))
* **users:** neues Konto mit Rolle Benutzer wird mit Rolle und Rechtesatz gespeichert ([#1781](https://github.com/moag1000/Little-ISMS-Helper/issues/1781)) ([#1784](https://github.com/moag1000/Little-ISMS-Helper/issues/1784)) ([776649e](https://github.com/moag1000/Little-ISMS-Helper/commit/776649ea40d07bc319271b019114bd31bd3c39ea))
* **wizard:** AES-, ChaCha20-, Brainpool- und EdDSA-Statustexte nach TR-02102-1 ([#1778](https://github.com/moag1000/Little-ISMS-Helper/issues/1778)) ([#1793](https://github.com/moag1000/Little-ISMS-Helper/issues/1793)) ([410afba](https://github.com/moag1000/Little-ISMS-Helper/commit/410afbafe89396d1a6a0b350b0dc2029fc12f53a))
* **wizard:** EC-Kurven-Statustexte nach TR-02102-1 Tabelle B.3 ([#1795](https://github.com/moag1000/Little-ISMS-Helper/issues/1795)) ([f1aed16](https://github.com/moag1000/Little-ISMS-Helper/commit/f1aed165a6a3d0bf773cfb2547a3e52270f0bc13))
* **wizard:** Statustext der 256-Bit-Kurven nach BSI-Anwendungshinweis ([#1778](https://github.com/moag1000/Little-ISMS-Helper/issues/1778)) ([#1791](https://github.com/moag1000/Little-ISMS-Helper/issues/1791)) ([4dbd030](https://github.com/moag1000/Little-ISMS-Helper/commit/4dbd03062f506f9c1b953c1a3656036df0c16155))


### Changed

* **compliance-wizard:** Snapshot-Aufbau und Modul-Katalog aus dem Controller in Services (693 auf 617) ([#1816](https://github.com/moag1000/Little-ISMS-Helper/issues/1816)) ([badf156](https://github.com/moag1000/Little-ISMS-Helper/commit/badf1561e3905f881d31484ef4a04139712aa40f))
* **policy-wizard:** Schritt- und Ergebnis-Kontext aus dem Controller in Services (642 auf 514 Zeilen) ([#1813](https://github.com/moag1000/Little-ISMS-Helper/issues/1813)) ([bb409ba](https://github.com/moag1000/Little-ISMS-Helper/commit/bb409bad446a1046219c1272a5344207f0c14cda))
* **setup:** Datenbank-Konfiguration speichern aus DeploymentWizardController in Service (Schnitt 6) ([#1823](https://github.com/moag1000/Little-ISMS-Helper/issues/1823)) ([bade39c](https://github.com/moag1000/Little-ISMS-Helper/commit/bade39c37598443cadcb0f05e561d1c0652f91ea))
* **setup:** Framework-Auswahl und Beispieldaten-Import aus DeploymentWizardController in Services (Schnitt 7) ([#1824](https://github.com/moag1000/Little-ISMS-Helper/issues/1824)) ([a72bc46](https://github.com/moag1000/Little-ISMS-Helper/commit/a72bc467ff65638c39f806e06b96b14c5147531e))
* **setup:** Hintergrundteil des Backup-Uploads in SetupBackupRestoreJob (Controller 1389 auf 1317 Zeilen) ([#1819](https://github.com/moag1000/Little-ISMS-Helper/issues/1819)) ([89f20be](https://github.com/moag1000/Little-ISMS-Helper/commit/89f20bed4ce8a7d5a2c10e6abb9320a2b85b223f))
* **setup:** Schema-Anlage ohne Backup aus dem Einrichtungsassistenten in SetupFreshSchemaJob (Controller 1317 auf 1265 Zeilen) ([#1820](https://github.com/moag1000/Little-ISMS-Helper/issues/1820)) ([bf6c81c](https://github.com/moag1000/Little-ISMS-Helper/commit/bf6c81cbaf0ee612c69e279e86da47c03e2a410c))
* **setup:** step3CreateSchema nutzt SetupFreshSchemaJob (Controller 1265 auf 1241 Zeilen) ([#1821](https://github.com/moag1000/Little-ISMS-Helper/issues/1821)) ([6e0d9a7](https://github.com/moag1000/Little-ISMS-Helper/commit/6e0d9a7cbd0953d28515ab6d2c9d313ffb45385e))
* **setup:** Vorbelegung der Datenbank-Maske aus dem Einrichtungsassistenten in SetupDatabaseDefaultsResolver (Controller 1522 auf 1440 Zeilen) ([#1814](https://github.com/moag1000/Little-ISMS-Helper/issues/1814)) ([6e880a3](https://github.com/moag1000/Little-ISMS-Helper/commit/6e880a3481537cd045b0b06b4b99748c48e37aca))
* **setup:** Waisen-Erkennung und -Zuordnung aus dem Einrichtungsassistenten in SetupOrphanRepairService (Controller 1440 auf 1389 Zeilen) ([#1817](https://github.com/moag1000/Little-ISMS-Helper/issues/1817)) ([e207a4c](https://github.com/moag1000/Little-ISMS-Helper/commit/e207a4cf01238d194aacb211e78faab2d87d2f9d))
* **ui:** wiederholte Inline-Styles als u-*-Klassen mit Tokens (914 auf 780) ([#1812](https://github.com/moag1000/Little-ISMS-Helper/issues/1812)) ([1c416f8](https://github.com/moag1000/Little-ISMS-Helper/commit/1c416f83aaeb78f0924fcf5753f1e13fa764e658))


### Documentation

* **roadmap:** Stand der Controller-Zerlegung Richtlinien-/Compliance-Assistent ([#1818](https://github.com/moag1000/Little-ISMS-Helper/issues/1818)) ([a1d7ec8](https://github.com/moag1000/Little-ISMS-Helper/commit/a1d7ec8e79597cbceb6f9b48956e521e58d102b2))
* TISAX-Spalteninventar, GSTOOL-Walkthrough und tote Dateiverweise korrigieren ([#1797](https://github.com/moag1000/Little-ISMS-Helper/issues/1797)) ([9b42f44](https://github.com/moag1000/Little-ISMS-Helper/commit/9b42f44b5b12ce56ae384f8649e066e27b7ded04))
* **walkthroughs:** alle Bilder auf dem Stand von 5.3.0, Kryptoinventar im Rundgang der IT-Leitung ([#1782](https://github.com/moag1000/Little-ISMS-Helper/issues/1782)) ([306f858](https://github.com/moag1000/Little-ISMS-Helper/commit/306f8586c3db14bd91b8de909d97cee92727025f))
* **walkthroughs:** retake the pictures on 5.3.0 and describe the new account rules ([#1770](https://github.com/moag1000/Little-ISMS-Helper/issues/1770)) ([c38aee4](https://github.com/moag1000/Little-ISMS-Helper/commit/c38aee4e23174b1324557e1ae9f0f2abaa1a2c24))

## [5.2.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v5.1.0...v5.2.0) (2026-12-28)


### Added

* **users:** Leitung für die einzige Person einer Organisation, eine Prüfstelle ([#1753](https://github.com/moag1000/Little-ISMS-Helper/issues/1753)) ([#1756](https://github.com/moag1000/Little-ISMS-Helper/issues/1756)) ([80bd39d](https://github.com/moag1000/Little-ISMS-Helper/commit/80bd39d3aead5057a07aa1fb1b1249132bd90d64))
* **users:** one role choice, permission sets of system roles follow it ([#1745](https://github.com/moag1000/Little-ISMS-Helper/issues/1745)) ([#1748](https://github.com/moag1000/Little-ISMS-Helper/issues/1748)) ([10b0c2e](https://github.com/moag1000/Little-ISMS-Helper/commit/10b0c2e0061cc152ded3fe45183afcbedc15f280))
* **users:** the permission set of a system role follows the stored role on every path ([#1745](https://github.com/moag1000/Little-ISMS-Helper/issues/1745)) ([#1749](https://github.com/moag1000/Little-ISMS-Helper/issues/1749)) ([9f513e6](https://github.com/moag1000/Little-ISMS-Helper/commit/9f513e6bc8de0d5b79e960f8ce3f4b29ce4d31b4))


### Fixed

* **compliance:** one definition per figure ([#1744](https://github.com/moag1000/Little-ISMS-Helper/issues/1744)) ([#1750](https://github.com/moag1000/Little-ISMS-Helper/issues/1750)) ([88cba70](https://github.com/moag1000/Little-ISMS-Helper/commit/88cba708eb4ab6b75372efc07b332d56a3b64327))
* **setup:** message spacing, doubled alert icons, companion panel stays in view ([#1743](https://github.com/moag1000/Little-ISMS-Helper/issues/1743)) ([#1752](https://github.com/moag1000/Little-ISMS-Helper/issues/1752)) ([4b52620](https://github.com/moag1000/Little-ISMS-Helper/commit/4b526209ea66205c9b33c9ac9c2f09c0f40afee0))
* **ui:** icon names in components, treatment plan page, setup requirements ([#1741](https://github.com/moag1000/Little-ISMS-Helper/issues/1741) [#1742](https://github.com/moag1000/Little-ISMS-Helper/issues/1742) [#1743](https://github.com/moag1000/Little-ISMS-Helper/issues/1743)) ([#1746](https://github.com/moag1000/Little-ISMS-Helper/issues/1746)) ([6884466](https://github.com/moag1000/Little-ISMS-Helper/commit/6884466d10e339478187d5b4c41f7e75dec97d9b))
* **update:** Update legt fehlende Systemrollen und Berechtigungen an ([#1751](https://github.com/moag1000/Little-ISMS-Helper/issues/1751)) ([#1754](https://github.com/moag1000/Little-ISMS-Helper/issues/1754)) ([1dd0ce0](https://github.com/moag1000/Little-ISMS-Helper/commit/1dd0ce063e8e4887ced41e68b6376e68d4faab5d))

## [5.1.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v5.0.0...v5.1.0) (2026-12-28)


### Added

* **admin:** Audit-Aktionen mit lesbaren Namen ([#1622](https://github.com/moag1000/Little-ISMS-Helper/issues/1622)) ([f5207c0](https://github.com/moag1000/Little-ISMS-Helper/commit/f5207c0fcd202ed857ed8d35291577355b4db794))
* **admin:** Einrichtungsliste auf der Admin-Startseite ([#1604](https://github.com/moag1000/Little-ISMS-Helper/issues/1604)) ([3008cc3](https://github.com/moag1000/Little-ISMS-Helper/commit/3008cc32223a8013050964f07e3223b53fe5976e))
* **audit-log:** append-only, Abdeckungs-Ratsche, Personenfelder, Historie (S46 Folge) ([#1427](https://github.com/moag1000/Little-ISMS-Helper/issues/1427)) ([379f1b6](https://github.com/moag1000/Little-ISMS-Helper/commit/379f1b6677eb69554d759abf6e9e530941de62b8))
* **audit-log:** audit the remaining operational and norm records; coverage list is empty (S46 Folge 3) ([#1434](https://github.com/moag1000/Little-ISMS-Helper/issues/1434)) ([6ffe218](https://github.com/moag1000/Little-ISMS-Helper/commit/6ffe218f4a629daf4c688a607b3cddc7be4ec435))
* **audit-log:** IP kürzen und Browserkennung weglassen nur als Opt-in je Organisation (S46) ([#1438](https://github.com/moag1000/Little-ISMS-Helper/issues/1438)) ([ed96793](https://github.com/moag1000/Little-ISMS-Helper/commit/ed967935ee1b485d3714605f7ffa31dbccd0bb99))
* **audit-log:** jeder Schreibweg der handprotokollierten Datensätze wird einmal geloggt (S46) ([#1435](https://github.com/moag1000/Little-ISMS-Helper/issues/1435)) ([ab85485](https://github.com/moag1000/Little-ISMS-Helper/commit/ab854858e9c71ad756918a039593480d3347d9c1))
* **audit-log:** Kettenende erkennen, Audit für Rechte/Freigaben/Einstellungen/Personendaten (S46) ([#1432](https://github.com/moag1000/Little-ISMS-Helper/issues/1432)) ([e42d634](https://github.com/moag1000/Little-ISMS-Helper/commit/e42d6348fe1b4d39f987b67c0ca28338c0769e20))
* **audit-log:** strikte Kette, nächtliche Prüfung mit Hinweis, Rollen-/SSO-Einträge (S46) ([#1421](https://github.com/moag1000/Little-ISMS-Helper/issues/1421)) ([bf83467](https://github.com/moag1000/Little-ISMS-Helper/commit/bf8346700d7cdc39fdd449adc53394ba41d99d4f))
* **auth:** Konto auf ein Datum befristen, für externe Auditoren ([#1586](https://github.com/moag1000/Little-ISMS-Helper/issues/1586)) ([cbbb078](https://github.com/moag1000/Little-ISMS-Helper/commit/cbbb0787159494c647412b054e57d8f6329b3662))
* **bsi:** elementare Gefährdungen (BSI 200-3) je Zielobjekt bewerten ([#1673](https://github.com/moag1000/Little-ISMS-Helper/issues/1673)) ([52a6a65](https://github.com/moag1000/Little-ISMS-Helper/commit/52a6a65e7d3b827678c29605cdcd2508ade21f20))
* **bsi:** Grundschutz++ nach der Umnummerierung des BSI neu erzeugt, Namensnennung CC BY-SA ([#1691](https://github.com/moag1000/Little-ISMS-Helper/issues/1691)) ([870a5a9](https://github.com/moag1000/Little-ISMS-Helper/commit/870a5a9493a8b49496fdd29c1ae632595da94832))
* **bsi:** Katalog BSI Anforderungen zum Risikomanagement (BSI-RRM, 41 Anforderungen) ([#1693](https://github.com/moag1000/Little-ISMS-Helper/issues/1693)) ([00eceba](https://github.com/moag1000/Little-ISMS-Helper/commit/00ecebadd218de815f311b8904140c9c31db56c3))
* **bsi:** Profile von Grundschutz++ (Lieferkette, DIVA, WLAN, Webserver) als Filter der Anforderungsliste ([#1696](https://github.com/moag1000/Little-ISMS-Helper/issues/1696)) ([79d2890](https://github.com/moag1000/Little-ISMS-Helper/commit/79d28902f4362326636db7a8d843c0b0a679d241))
* **bsi:** Zuordnungen BSI-RRM zu ISO 27001 und Grundschutz++ aus zwei unabhängigen Gutachten ([#1699](https://github.com/moag1000/Little-ISMS-Helper/issues/1699)) ([69a3100](https://github.com/moag1000/Little-ISMS-Helper/commit/69a31007944b2617f03b1c26c915d4e27c70e808))
* **compliance:** BSI AIC4 als Katalog (41 Kriterien) mit C5:2020-Verweisen ([#1453](https://github.com/moag1000/Little-ISMS-Helper/issues/1453)) ([05c45ac](https://github.com/moag1000/Little-ISMS-Helper/commit/05c45ac81952a9442df0b4a9342f6e0872ca65e3))
* **compliance:** Heuristik-Hinweis auch in der Cross-Framework-Sicht und im Delta-Export ([#1492](https://github.com/moag1000/Little-ISMS-Helper/issues/1492)) ([224ec3d](https://github.com/moag1000/Little-ISMS-Helper/commit/224ec3dc4dd0b32d1cbdd67fe8b12a6caefb5bf7))
* **cra:** Meldepflicht der Hersteller (Art. 14) im Fristenplaner ([#1588](https://github.com/moag1000/Little-ISMS-Helper/issues/1588)) ([e57f79b](https://github.com/moag1000/Little-ISMS-Helper/commit/e57f79b80ef63b3b81bd844f9e1253d112db98ef))
* **document:** Sammelexport nennt übersprungene Dokumente in der Oberfläche ([#1496](https://github.com/moag1000/Little-ISMS-Helper/issues/1496)) ([27daa77](https://github.com/moag1000/Little-ISMS-Helper/commit/27daa7712cd0f723b900420ed91f2671b9140045))
* **dora:** Art des Finanzunternehmens, Bilanzsumme und Behörde im Register ([#1581](https://github.com/moag1000/Little-ISMS-Helper/issues/1581)) ([ff62667](https://github.com/moag1000/Little-ISMS-Helper/commit/ff62667a06bf0a9a5c67bacc8976886307d10cb7))
* **dora:** B_06.01 Funktionen aus Geschäftsprozessen ([#1584](https://github.com/moag1000/Little-ISMS-Helper/issues/1584)) ([2631519](https://github.com/moag1000/Little-ISMS-Helper/commit/263151950fd4579bd7c0700c2ee1fa274d834c6e))
* **dora:** Einordnung schwerer IKT-Vorfälle als Vorschlag je Kriterium ([#1664](https://github.com/moag1000/Little-ISMS-Helper/issues/1664)) ([424ae44](https://github.com/moag1000/Little-ISMS-Helper/commit/424ae44e5b2e6230cbcdf9034424970284c31788))
* **dora:** Lieferkette B_05.02 und Bewertung B_07.01 aus dem Lieferanten ([#1605](https://github.com/moag1000/Little-ISMS-Helper/issues/1605)) ([5f9ecb9](https://github.com/moag1000/Little-ISMS-Helper/commit/5f9ecb922e4fdd4466641d3edcf52d6513e3e50e))
* **dora:** mehrere Verträge je Dienstleister, alter Flach-Export entfernt ([#1614](https://github.com/moag1000/Little-ISMS-Helper/issues/1614)) ([27faa6d](https://github.com/moag1000/Little-ISMS-Helper/commit/27faa6dcce34b625adad004a65ccd1eb9c714ef7))
* **dora:** optionale Felder für die Einordnung schwerer Vorfälle ([#1672](https://github.com/moag1000/Little-ISMS-Helper/issues/1672)) ([092c8ba](https://github.com/moag1000/Little-ISMS-Helper/commit/092c8ba24e863589660b53d5927e26bdb1f1f490))
* **dora:** Prüfliste mit Links je Lücke, alte Exporte entfernt ([#1610](https://github.com/moag1000/Little-ISMS-Helper/issues/1610)) ([475e27e](https://github.com/moag1000/Little-ISMS-Helper/commit/475e27eb5fd4e2cb7891aeeabc17424d6b9c31dd))
* **dora:** Vertragsvorlagen B_02.01 bis B_04.01 aus dem Lieferanten ([#1587](https://github.com/moag1000/Little-ISMS-Helper/issues/1587)) ([2bbabbf](https://github.com/moag1000/Little-ISMS-Helper/commit/2bbabbf21a53e61797bac341bb528a02f46c6b55))
* **dora:** xBRL-CSV-Register im Paketaufbau der EBA ([#1575](https://github.com/moag1000/Little-ISMS-Helper/issues/1575)) ([0845da2](https://github.com/moag1000/Little-ISMS-Helper/commit/0845da2007ae973d393341bf8ba200913faa12bc))
* **evidence:** Entra-Abruf der MFA-Registrierung als Nachweis-Vorschlag (Roadmap 7) ([#1617](https://github.com/moag1000/Little-ISMS-Helper/issues/1617)) ([874e476](https://github.com/moag1000/Little-ISMS-Helper/commit/874e47613b7566dfd9e4643a4de0b41cfc426006))
* **evidence:** Entra-Abruf nach Microsoft-Doku gehärtet, Quellenregister (Roadmap 7) ([#1640](https://github.com/moag1000/Little-ISMS-Helper/issues/1640)) ([3729c7d](https://github.com/moag1000/Little-ISMS-Helper/commit/3729c7da5915a1bde9384c6c297f3fcf406476af))
* **evidence:** Entra-Nachweise zu bedingtem Zugriff und Globalen Administratoren (Roadmap 7) ([#1633](https://github.com/moag1000/Little-ISMS-Helper/issues/1633)) ([1af6f19](https://github.com/moag1000/Little-ISMS-Helper/commit/1af6f192b6ffae489ac73af39ab31a5a60698579))
* **kritis:** annexes 6 to 9 of the BSI-KritisV in the threshold check ([#1682](https://github.com/moag1000/Little-ISMS-Helper/issues/1682)) ([a110ca8](https://github.com/moag1000/Little-ISMS-Helper/commit/a110ca80ea39b4eab430cd752145b1c0b66df56e))
* **kritis:** Schwellenprüfung für KRITIS-Anlagenkategorien (BSI-KritisV Anhang 1–5) ([#1680](https://github.com/moag1000/Little-ISMS-Helper/issues/1680)) ([3cff552](https://github.com/moag1000/Little-ISMS-Helper/commit/3cff5525301b9a9b3569e243877a4ea61329f48d))
* **mapping:** über ISO 27001 abgeleitete Mappings als heuristisch kennzeichnen ([#1439](https://github.com/moag1000/Little-ISMS-Helper/issues/1439)) ([48eef3b](https://github.com/moag1000/Little-ISMS-Helper/commit/48eef3bc936d297bb6f61d2a15336d50afcfc06a))
* **nav:** Listenseiten ohne Zugang erreichbar machen, Vertragstest für Erreichbarkeit ([#1425](https://github.com/moag1000/Little-ISMS-Helper/issues/1425)) ([a08f793](https://github.com/moag1000/Little-ISMS-Helper/commit/a08f7937793bc52bcd81ee427ef600e209592fea))
* **nis2:** Betroffenheitsprüfung nach BSIG § 28 als begründeter Vorschlag ([#1666](https://github.com/moag1000/Little-ISMS-Helper/issues/1666)) ([0949f63](https://github.com/moag1000/Little-ISMS-Helper/commit/0949f63f2454b7984a90ddb63dfdbac63ba94526))
* **notifications:** vorübergehend fehlgeschlagene Zustellungen werden viermal erneut gesendet ([#1648](https://github.com/moag1000/Little-ISMS-Helper/issues/1648)) ([3fec6e5](https://github.com/moag1000/Little-ISMS-Helper/commit/3fec6e5e08f75e302b3b04dbdeb14b0b43b1bc84))
* **policy-wizard:** ein Meldeweg aus dem Sicherheitsprofil, Meldungen sofort ([#1482](https://github.com/moag1000/Little-ISMS-Helper/issues/1482)) ([875e34d](https://github.com/moag1000/Little-ISMS-Helper/commit/875e34dee7fd9e72f611cd3688fabe844708b1fe))
* **policy-wizard:** eine Meldekette je Normenauswahl, DSGVO-Fristen, Überarbeitungsvorschlag ([#1485](https://github.com/moag1000/Little-ISMS-Helper/issues/1485)) ([635016e](https://github.com/moag1000/Little-ISMS-Helper/commit/635016e89456713d7b9d165abaa2a8d1667997d5))
* **policy-wizard:** Mitarbeiterrichtlinie in Teil A und Teil B, DORA-Unternehmen ohne NIS-2-Sätze ([#1487](https://github.com/moag1000/Little-ISMS-Helper/issues/1487)) ([88bcc06](https://github.com/moag1000/Little-ISMS-Helper/commit/88bcc067bb6455aa23aaf9209cdfa75ca43c2738))
* **policy:** DSB-Stellungnahme vor der Freigabe einer Richtlinie mit Datenschutztext ([#1566](https://github.com/moag1000/Little-ISMS-Helper/issues/1566)) ([341a00d](https://github.com/moag1000/Little-ISMS-Helper/commit/341a00d655fe8cd14007060a078f192e30f3e93c))
* **privacy:** Auskunft Art. 15 mit Personen, Zutrittsprotokoll und Benutzerkonto ([#1437](https://github.com/moag1000/Little-ISMS-Helper/issues/1437)) ([cf98d8c](https://github.com/moag1000/Little-ISMS-Helper/commit/cf98d8c4dfd93b7881a17b212b66c1e360020e0b))
* **privacy:** Löschanfrage anonymisiert Personen ohne Konto (Art. 17) ([#1454](https://github.com/moag1000/Little-ISMS-Helper/issues/1454)) ([dcc32d4](https://github.com/moag1000/Little-ISMS-Helper/commit/dcc32d4d50978fa6173d4318bfb47604b290b125))
* **queue:** letzter Lauf jeder geplanten Aufgabe im Queue-Status ([#1431](https://github.com/moag1000/Little-ISMS-Helper/issues/1431)) ([c3b5a74](https://github.com/moag1000/Little-ISMS-Helper/commit/c3b5a745faec69c0cdcec2611fe1b5e3cbbb191d))
* **security:** jedes neue Passwort beendet alle API-Token des Kontos ([#1685](https://github.com/moag1000/Little-ISMS-Helper/issues/1685)) ([82414ae](https://github.com/moag1000/Little-ISMS-Helper/commit/82414ae0e99d0b4a6a2905e55513f3bf907ea3e2))
* **security:** Passwort-Link beendet API-Token, Antwortzeit verrät kein Konto, tote Organisations-Spalten entfernt ([#1675](https://github.com/moag1000/Little-ISMS-Helper/issues/1675)) ([e51b83f](https://github.com/moag1000/Little-ISMS-Helper/commit/e51b83f092d4aede8c60d105c2d1381d4ae615b2))
* **sso:** SAML-Anmeldung in der Oberfläche einrichten ([#1590](https://github.com/moag1000/Little-ISMS-Helper/issues/1590)) ([28493f8](https://github.com/moag1000/Little-ISMS-Helper/commit/28493f8265a0d9a3687efeafb678fd4f1883e69e))
* **suggestions:** angenommene Nachweis-Lieferung altert und kommt in Mein Tag zurück ([#1579](https://github.com/moag1000/Little-ISMS-Helper/issues/1579)) ([4c49cd5](https://github.com/moag1000/Little-ISMS-Helper/commit/4c49cd5a95e8610cd76950557ec03a2e85529902))
* **suggestions:** Nachweis-Eingang über MCP als Vorschlag ([#1573](https://github.com/moag1000/Little-ISMS-Helper/issues/1573)) ([3a9656f](https://github.com/moag1000/Little-ISMS-Helper/commit/3a9656f129c25c02ea80ae680ca309df23fbf16a))
* **suggestions:** Nachweis-Lieferung je Anforderung, Abweichung markiert erneute Prüfung ([#1635](https://github.com/moag1000/Little-ISMS-Helper/issues/1635)) ([5d57ce9](https://github.com/moag1000/Little-ISMS-Helper/commit/5d57ce994e632542cf0908be1e041ea05566d642))
* **tisax:** Register "TISAX-Labels" für Geltungsbereich, Prüfziel und Gültigkeit ([#1677](https://github.com/moag1000/Little-ISMS-Helper/issues/1677)) ([01f71f5](https://github.com/moag1000/Little-ISMS-Helper/commit/01f71f56ffcfd94f1fcc5ed2e0a8355b54543af4))
* **tour:** pause and continue, a next task at the end, popover in view, tours on the phone ([#1569](https://github.com/moag1000/Little-ISMS-Helper/issues/1569)) ([728d6b1](https://github.com/moag1000/Little-ISMS-Helper/commit/728d6b1c192e4ef67a9b74e09a6f15d5401f7cca)), refs [#1538](https://github.com/moag1000/Little-ISMS-Helper/issues/1538)
* **tour:** Rollentouren als eine Aufgabe an echten Datensätzen, jeder Schritt mit Anker ([#1576](https://github.com/moag1000/Little-ISMS-Helper/issues/1576)) ([df3ba15](https://github.com/moag1000/Little-ISMS-Helper/commit/df3ba158be0dedf941f0b26158d7ceb9dc36e301))
* **ui:** Usability-Pilot Teil 2 — Review in Mein Tag bestätigen, Vorfallformular, Hilfetexte ([#1543](https://github.com/moag1000/Little-ISMS-Helper/issues/1543)) ([a7dd2cf](https://github.com/moag1000/Little-ISMS-Helper/commit/a7dd2cf954626c85b6a198d76ae83fe557586fb0))
* **users:** Einladung und Passwort vergessen per Einmal-Link ([#1613](https://github.com/moag1000/Little-ISMS-Helper/issues/1613)) ([def81fb](https://github.com/moag1000/Little-ISMS-Helper/commit/def81fbcae26ebc2ae0f45c759e418f28fa23fae))
* Zuordnungsformular nennt vor dem Speichern, wer Zuordnungen des gemeinsamen Katalogs pflegt ([#1701](https://github.com/moag1000/Little-ISMS-Helper/issues/1701)) ([#1721](https://github.com/moag1000/Little-ISMS-Helper/issues/1721)) ([ca3bfd1](https://github.com/moag1000/Little-ISMS-Helper/commit/ca3bfd13e6107cdb7f6fe30e6872d9e2427787e5))


### Fixed

* **a11y:** cross-framework matrix contrast and keyboard-reachable scroll region ([#1534](https://github.com/moag1000/Little-ISMS-Helper/issues/1534)) ([63a7d1f](https://github.com/moag1000/Little-ISMS-Helper/commit/63a7d1f9f8551ae0d8d6dd6cef2adebd1714169e))
* abgelehnter Wert wurde über den Assistenten trotzdem gespeichert; rohe Wörter im Nachtlauf ([#1488](https://github.com/moag1000/Little-ISMS-Helper/issues/1488)) ([#1687](https://github.com/moag1000/Little-ISMS-Helper/issues/1687)) ([a1ad5bf](https://github.com/moag1000/Little-ISMS-Helper/commit/a1ad5bf9ed1cdd51a745409f9c1f13a60affb772))
* **admin:** Admin-Bereich verständlicher für ungeübte Admins ([#1589](https://github.com/moag1000/Little-ISMS-Helper/issues/1589)) ([cc4f74d](https://github.com/moag1000/Little-ISMS-Helper/commit/cc4f74db4943c35bae0b2616967d532fce9c8261))
* **admin:** kaputte Backup-Uploads ablehnen, leere Zahlenfelder, Rohtexte in Admin-Seiten ([#1663](https://github.com/moag1000/Little-ISMS-Helper/issues/1663)) ([d7341ea](https://github.com/moag1000/Little-ISMS-Helper/commit/d7341ea37b697897270cfe5be20f21b909c01889))
* **admin:** lesbare Namen, ehrliche Worker-Texte, ein Audit-Log, DORA-Karte nur für Verpflichtete ([#1638](https://github.com/moag1000/Little-ISMS-Helper/issues/1638)) ([9c6655f](https://github.com/moag1000/Little-ISMS-Helper/commit/9c6655fc62040016988a0ca2b76c94451fa72c3c))
* **admin:** Rollennamen statt ROLE_-Kürzel in Admin-Formularen und Hilfetexten ([#1688](https://github.com/moag1000/Little-ISMS-Helper/issues/1688)) ([f3b27f1](https://github.com/moag1000/Little-ISMS-Helper/commit/f3b27f18ba4eafe40028f7f8a854ca41ca072297))
* Anzeige, kleine Organisationen, MFA-Pflicht, Delta-Basis, Ergänzungspaare ([#1511](https://github.com/moag1000/Little-ISMS-Helper/issues/1511) [#1517](https://github.com/moag1000/Little-ISMS-Helper/issues/1517)–[#1525](https://github.com/moag1000/Little-ISMS-Helper/issues/1525)) ([#1527](https://github.com/moag1000/Little-ISMS-Helper/issues/1527)) ([fc7b307](https://github.com/moag1000/Little-ISMS-Helper/commit/fc7b30714373c2faefce4c279292e4b4d639b45c))
* Audit-Einträge zu gelöschten Datensätzen nennen die Nummer ([#1720](https://github.com/moag1000/Little-ISMS-Helper/issues/1720)) ([bb2b955](https://github.com/moag1000/Little-ISMS-Helper/commit/bb2b95534f7321d87b0bc062a1c3535f31ae0e49))
* **audit-log:** Audit-Zeilen nach dem Speichern gebündelt schreiben, Richtlinienfreigabe ohne 500 (S50) ([#1472](https://github.com/moag1000/Little-ISMS-Helper/issues/1472)) ([8750212](https://github.com/moag1000/Little-ISMS-Helper/commit/87502124a0cbb20d6505b128db7315d5f24b4558))
* **bcm:** Krisenteam und BC-Pläne in einer Liste (Formular schrieb eine zweite Tabelle) ([#1468](https://github.com/moag1000/Little-ISMS-Helper/issues/1468)) ([fb7f181](https://github.com/moag1000/Little-ISMS-Helper/commit/fb7f181240cb807e64ad7ebfcec5a652091f4261))
* **bcm:** Nachfolger-Prozesse aus den Vorgängern abgeleitet, eine Abhängigkeit nur einmal erfasst ([#1489](https://github.com/moag1000/Little-ISMS-Helper/issues/1489)) ([344c2dd](https://github.com/moag1000/Little-ISMS-Helper/commit/344c2dd8beb69102714c6892c23e32be47dc1acb))
* **bcm:** Prozess-Vorgänger in einer Liste, Krisenteam-Konfiguration zählt Personen ([#1486](https://github.com/moag1000/Little-ISMS-Helper/issues/1486)) ([610b6ec](https://github.com/moag1000/Little-ISMS-Helper/commit/610b6ecf3d05838a0d16e18a8e85f277df334b67))
* Beschreibungen der Abläufe und ihrer Schritte stehen in der Sprache der Seite ([#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661)) ([#1728](https://github.com/moag1000/Little-ISMS-Helper/issues/1728)) ([be3a453](https://github.com/moag1000/Little-ISMS-Helper/commit/be3a453a85f6709fe32affcef4f234694a50e1f8))
* Betragsfelder einheitlich, Schweregrad und Status in Wörtern (Refs [#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661) [#1700](https://github.com/moag1000/Little-ISMS-Helper/issues/1700)) ([#1705](https://github.com/moag1000/Little-ISMS-Helper/issues/1705)) ([09a42f1](https://github.com/moag1000/Little-ISMS-Helper/commit/09a42f16e097757a8d57eafa7d1452359d882b82))
* **bsi,tisax:** Gefährdungsnamen und TISAX-Labels am Original belegt ([#1686](https://github.com/moag1000/Little-ISMS-Helper/issues/1686)) ([9d33631](https://github.com/moag1000/Little-ISMS-Helper/commit/9d33631599a75f9abe76b65c52c63c245cb3c494))
* **bulk:** Sammelaktionsleiste bietet nur an, was die Route der Rolle erlaubt ([#1597](https://github.com/moag1000/Little-ISMS-Helper/issues/1597)) ([#1624](https://github.com/moag1000/Little-ISMS-Helper/issues/1624)) ([609c070](https://github.com/moag1000/Little-ISMS-Helper/commit/609c070175a6e9a2df7c803b02c2487bbd745824))
* **commands:** unbekannte Organisation und fehlender Mandant melden Fehler statt Erfolg ([#1567](https://github.com/moag1000/Little-ISMS-Helper/issues/1567)) ([1fbc6aa](https://github.com/moag1000/Little-ISMS-Helper/commit/1fbc6aae9fceec48a11a3f339afc12a033a9ac82))
* **compliance:** abgeleitete Zuordnungen zählen nie automatisch, nur zentral geprüfte mit Beleg ([#1501](https://github.com/moag1000/Little-ISMS-Helper/issues/1501)) ([f82edf7](https://github.com/moag1000/Little-ISMS-Helper/commit/f82edf792a9de66beebde53f444f8585d083c8ad))
* **compliance:** Delta-Assessment-Basis auf das am weitesten umgesetzte Rahmenwerk ([#1523](https://github.com/moag1000/Little-ISMS-Helper/issues/1523)) ([#1528](https://github.com/moag1000/Little-ISMS-Helper/issues/1528)) ([443dfff](https://github.com/moag1000/Little-ISMS-Helper/commit/443dfff454d7a903e3c555ec86ec38916ce18898))
* **compliance:** ISO-22301-Katalog und Skills 22301/22313/31000 an der Gliederung der Ausgabe 2019/2020/2018 ([#1463](https://github.com/moag1000/Little-ISMS-Helper/issues/1463)) ([e86d44f](https://github.com/moag1000/Little-ISMS-Helper/commit/e86d44f4770729440402fc4f571af3f0e261389f))
* **compliance:** Zuordnung braucht Auswahl und verschiedene Anforderungen ([#1619](https://github.com/moag1000/Little-ISMS-Helper/issues/1619)) ([b6fdeed](https://github.com/moag1000/Little-ISMS-Helper/commit/b6fdeed2709fedfdaa0a9ded4109ccc26dc160b1))
* **corrective-action:** Bearbeiten nur Manager und Verantwortliche ([#1466](https://github.com/moag1000/Little-ISMS-Helper/issues/1466)) ([#1516](https://github.com/moag1000/Little-ISMS-Helper/issues/1516)) ([d550d9d](https://github.com/moag1000/Little-ISMS-Helper/commit/d550d9d621ee53942748861a270ae56c1964fcf7))
* **csrf:** CSRF-Token typsicher per getString lesen (160 Level-7-Funde) ([#1539](https://github.com/moag1000/Little-ISMS-Helper/issues/1539)) ([a14a5f8](https://github.com/moag1000/Little-ISMS-Helper/commit/a14a5f85464f907b863e51f331aad26b575ae246))
* **deadlines:** Posten bei einem Halter mit lesender Rolle geht zusätzlich an die, die handeln dürfen ([#1647](https://github.com/moag1000/Little-ISMS-Helper/issues/1647)) ([7808271](https://github.com/moag1000/Little-ISMS-Helper/commit/7808271d1124b3adec20b4c3fc3267ae119112b6))
* Detailseite des Audit-Logs mit echten Texten statt Platzhaltern, Plural im Verlauf ([#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661)) ([#1730](https://github.com/moag1000/Little-ISMS-Helper/issues/1730)) ([58c9258](https://github.com/moag1000/Little-ISMS-Helper/commit/58c9258341dc0e7be34af9f321f5bfd70a40f19f))
* **doctrine:** keine veralteten Typen in Abfragen (DateTime → DateTimeImmutable, WITH → ON) ([#1426](https://github.com/moag1000/Little-ISMS-Helper/issues/1426)) ([631c92a](https://github.com/moag1000/Little-ISMS-Helper/commit/631c92abc54da22b4a7067ec601ab9c87cab9656))
* DORA-Register nur für DORA-pflichtige ([#1594](https://github.com/moag1000/Little-ISMS-Helper/issues/1594)), Risikoakzeptanz beantragen ([#1596](https://github.com/moag1000/Little-ISMS-Helper/issues/1596)) ([#1615](https://github.com/moag1000/Little-ISMS-Helper/issues/1615)) ([bebbc25](https://github.com/moag1000/Little-ISMS-Helper/commit/bebbc25d76d36804b0d34b4f1930cb5f80661fdb))
* **dora:** Als eingereicht markieren dürfen Manager, an die der Hinweis geht ([#1625](https://github.com/moag1000/Little-ISMS-Helper/issues/1625)) ([bfec9cc](https://github.com/moag1000/Little-ISMS-Helper/commit/bfec9cc5656d83e20137004e97c1ac0ad46b2bb6))
* **dora:** Hierarchiecode als unbestätigt kennzeichnen ([#1582](https://github.com/moag1000/Little-ISMS-Helper/issues/1582)) ([c787c7f](https://github.com/moag1000/Little-ISMS-Helper/commit/c787c7fe22efa06ff9fadea4c1fbc774f2b098e4))
* **dora:** Registerstand ist der 31.12. des Vorjahres ([#1572](https://github.com/moag1000/Little-ISMS-Helper/issues/1572)) ([a399657](https://github.com/moag1000/Little-ISMS-Helper/commit/a399657f05c61cf811ca3dc36b314fe4dd5ff81a))
* **dpia:** Freigabe-Nachweis erst nach erfolgreichem Übergang ([#1465](https://github.com/moag1000/Little-ISMS-Helper/issues/1465)) ([79392d2](https://github.com/moag1000/Little-ISMS-Helper/commit/79392d2e054f803adff33a3b0ac8849d0898770e))
* **dpia:** Überarbeitungsgrund erst beim erfolgreichen Übergang schreiben ([#1473](https://github.com/moag1000/Little-ISMS-Helper/issues/1473)) ([a8b8840](https://github.com/moag1000/Little-ISMS-Helper/commit/a8b8840a1e224eb0d77c711d91f3ea23b5a3baba))
* englische Zahlen in der KRITIS-Prüfung, Betroffenenanfrage-Wörter, Release-Lauf meldet Fehlschlag ([#1706](https://github.com/moag1000/Little-ISMS-Helper/issues/1706) [#1707](https://github.com/moag1000/Little-ISMS-Helper/issues/1707) [#1708](https://github.com/moag1000/Little-ISMS-Helper/issues/1708)) ([#1715](https://github.com/moag1000/Little-ISMS-Helper/issues/1715)) ([f1c2331](https://github.com/moag1000/Little-ISMS-Helper/commit/f1c2331a38f8dd747bf65152af63139b9f50109b))
* **errors:** verschluckte Fehler in Controller, Services, Commands und Jobs sichtbar machen ([#1474](https://github.com/moag1000/Little-ISMS-Helper/issues/1474)) ([e8683bd](https://github.com/moag1000/Little-ISMS-Helper/commit/e8683bda4af059f1a4ad9a06442d53d09333b44a))
* **errors:** verschluckte Fehler loggen, Request-Daten über InputDate ([#1469](https://github.com/moag1000/Little-ISMS-Helper/issues/1469)) ([4fa4527](https://github.com/moag1000/Little-ISMS-Helper/commit/4fa45271b116013d7dcfd86784521bbae463552e))
* **evidence:** neue Nachweis-Version erreicht direkt verknüpfte Erfüllungen aller Normen ([#1561](https://github.com/moag1000/Little-ISMS-Helper/issues/1561)) ([6694364](https://github.com/moag1000/Little-ISMS-Helper/commit/6694364995210da584dda352e586d097d307503e))
* **forms:** leeres Pflichtfeld löst keinen Serverfehler mehr aus ([#1607](https://github.com/moag1000/Little-ISMS-Helper/issues/1607)) ([0d5a2fb](https://github.com/moag1000/Little-ISMS-Helper/commit/0d5a2fbd9697243b6e92ba7d8a5d873604424e5b))
* **forms:** Personen-Auswahlfelder zeigen Benutzern und Prüfern nur Namen ([#1628](https://github.com/moag1000/Little-ISMS-Helper/issues/1628)) ([b7fefec](https://github.com/moag1000/Little-ISMS-Helper/commit/b7fefec93baf43a7419d3917eb7aa502c368acca))
* Formularfehler, Krisenstab-Seite, rohe Schlüssel, Statusmenü ([#1651](https://github.com/moag1000/Little-ISMS-Helper/issues/1651) [#1655](https://github.com/moag1000/Little-ISMS-Helper/issues/1655) [#1659](https://github.com/moag1000/Little-ISMS-Helper/issues/1659) [#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661) [#1662](https://github.com/moag1000/Little-ISMS-Helper/issues/1662) Teil) ([#1683](https://github.com/moag1000/Little-ISMS-Helper/issues/1683)) ([5d21f03](https://github.com/moag1000/Little-ISMS-Helper/commit/5d21f03c58f1eee13954f4d415016f8604b4e422))
* Fortschrittsseite nennt nach dem Lesen des Zertifikats den nächsten Schritt ([#1702](https://github.com/moag1000/Little-ISMS-Helper/issues/1702)) ([#1725](https://github.com/moag1000/Little-ISMS-Helper/issues/1725)) ([f56aaf2](https://github.com/moag1000/Little-ISMS-Helper/commit/f56aaf2b01c45a0ff13816b800d4444b90a2e231))
* **four-eyes:** Gegenzeichnung nur für Personen, die bestätigen dürfen, Eingang in Worten ([#1656](https://github.com/moag1000/Little-ISMS-Helper/issues/1656)) ([#1676](https://github.com/moag1000/Little-ISMS-Helper/issues/1676)) ([ef9e1c2](https://github.com/moag1000/Little-ISMS-Helper/commit/ef9e1c238b70f07ac3173d79de9adb27ec4d2ffb))
* Historie nennt den Datensatztyp in Worten statt als Klassenname ([#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661)) ([#1723](https://github.com/moag1000/Little-ISMS-Helper/issues/1723)) ([04bd93c](https://github.com/moag1000/Little-ISMS-Helper/commit/04bd93cf30efe296de010e191647414634fdac4b))
* **i18n:** fehlende Schlüssel, Formular-Domänen, technische Statusnamen in Texten ([#1601](https://github.com/moag1000/Little-ISMS-Helper/issues/1601)) ([#1623](https://github.com/moag1000/Little-ISMS-Helper/issues/1623)) ([86d19be](https://github.com/moag1000/Little-ISMS-Helper/commit/86d19be7dfa2e0a839308f0481cdfba80ac37155))
* **i18n:** Hinweismeldungen als Übersetzungsschlüssel, Vertragstest gegen Klartext in addFlash ([#1641](https://github.com/moag1000/Little-ISMS-Helper/issues/1641)) ([0ea1ff3](https://github.com/moag1000/Little-ISMS-Helper/commit/0ea1ff36ea89cae218b03cf5947ec44472ed209e))
* **i18n:** Meldungen in JSON-Antworten von Sicherung, Lizenzbericht, Regelwerk und Nachweis als Übersetzungsschlüssel ([#1646](https://github.com/moag1000/Little-ISMS-Helper/issues/1646)) ([cc22edb](https://github.com/moag1000/Little-ISMS-Helper/commit/cc22edb2aef3e92ee333102f64cc51567af0c677))
* **i18n:** rohe Schlüssel und englische Statuswörter, Wächter im Instanz-Seitenlauf ([#1601](https://github.com/moag1000/Little-ISMS-Helper/issues/1601), Durchgang 2) ([#1629](https://github.com/moag1000/Little-ISMS-Helper/issues/1629)) ([588d8e5](https://github.com/moag1000/Little-ISMS-Helper/commit/588d8e56ca18ba1332dd1f6f97f60a77d4fb1a1c))
* **import:** fehlende Quelldatei im Massenimport zeigt eine Meldung statt eines Serverfehlers ([#1574](https://github.com/moag1000/Little-ISMS-Helper/issues/1574)) ([951564f](https://github.com/moag1000/Little-ISMS-Helper/commit/951564f101bcb08e127ff8ce99d77d0eda9c0446))
* **incident:** Vorfall ohne Schweregrad öffnet sich, Liste und Review-Text benennen die Lücke ([#1580](https://github.com/moag1000/Little-ISMS-Helper/issues/1580)) ([#1583](https://github.com/moag1000/Little-ISMS-Helper/issues/1583)) ([f957fdb](https://github.com/moag1000/Little-ISMS-Helper/commit/f957fdb8a9623d3c50d7c69037ed9e7084ed054e))
* **kataloge:** Umlaute, Doppelpaare, KRITIS-Rechtsstand BSIG, DORA-Registerfrist März ([#1552](https://github.com/moag1000/Little-ISMS-Helper/issues/1552)) ([9b191dd](https://github.com/moag1000/Little-ISMS-Helper/commit/9b191dd5627b25370512579a70f5bfb134cddbd4))
* kein Standardpasswort im Setup, Framework-Detailseite, NIS2-Buchstaben d/f/g/h ([#1710](https://github.com/moag1000/Little-ISMS-Helper/issues/1710) [#1711](https://github.com/moag1000/Little-ISMS-Helper/issues/1711) [#1713](https://github.com/moag1000/Little-ISMS-Helper/issues/1713)) ([#1717](https://github.com/moag1000/Little-ISMS-Helper/issues/1717)) ([ca4de0c](https://github.com/moag1000/Little-ISMS-Helper/commit/ca4de0cd94618e44122479dbae39d4e887e1c03a))
* KRITIS-Zahlen, Ablehnen im Ablauf, Fehlerübersicht, Datenpannen-Assistent, Anzeige ([#1697](https://github.com/moag1000/Little-ISMS-Helper/issues/1697) [#1698](https://github.com/moag1000/Little-ISMS-Helper/issues/1698) [#1700](https://github.com/moag1000/Little-ISMS-Helper/issues/1700)) ([#1704](https://github.com/moag1000/Little-ISMS-Helper/issues/1704)) ([e2f9e7c](https://github.com/moag1000/Little-ISMS-Helper/commit/e2f9e7c1935a8957b0343e2ea6f1034f0e1b3b32))
* Kürzel-Knopf neben der Seitenleiste, Radio-Leeroption und Rollenbeschreibungen übersetzt, Historie mit Aktionswort (Refs [#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661) [#1662](https://github.com/moag1000/Little-ISMS-Helper/issues/1662)) ([#1690](https://github.com/moag1000/Little-ISMS-Helper/issues/1690)) ([6833e09](https://github.com/moag1000/Little-ISMS-Helper/commit/6833e09b0fae724a97bd613f7409aae7b0e75491))
* leeres Statusmenü nennt die zuständige Rolle, neuer Geschäftsprozess öffnet seine Seite (Refs [#1662](https://github.com/moag1000/Little-ISMS-Helper/issues/1662)) ([#1695](https://github.com/moag1000/Little-ISMS-Helper/issues/1695)) ([fc1951e](https://github.com/moag1000/Little-ISMS-Helper/commit/fc1951e4c6136c37797b1a7814253e53d137083a))
* Mein Tag, Dashboard, DSB-Dashboard und Beispieldaten ([#1440](https://github.com/moag1000/Little-ISMS-Helper/issues/1440)–[#1444](https://github.com/moag1000/Little-ISMS-Helper/issues/1444)) ([#1452](https://github.com/moag1000/Little-ISMS-Helper/issues/1452)) ([ef4daf5](https://github.com/moag1000/Little-ISMS-Helper/commit/ef4daf5cfec02418fa0708501d20fe920eda0280))
* Migration Risiko-Restwerte nicht transaktional, DDL-Gate erkennt die Schema-API ([#1694](https://github.com/moag1000/Little-ISMS-Helper/issues/1694)) ([#1703](https://github.com/moag1000/Little-ISMS-Helper/issues/1703)) ([f33210c](https://github.com/moag1000/Little-ISMS-Helper/commit/f33210c5787dc5b12ba826d8307ef1bcddffa7b1))
* **migrations:** BSI-Seed-Migration trägt ihre Daten selbst (Fresh-install auf main wieder grün) ([#1504](https://github.com/moag1000/Little-ISMS-Helper/issues/1504)) ([39678f0](https://github.com/moag1000/Little-ISMS-Helper/commit/39678f041894a9b670be3b80fe5789015c98d02a))
* **my-day:** ausstehende Bestätigungen mit einer Abfrage statt Zielgruppe je Richtlinie (S50 Nachtrag) ([#1495](https://github.com/moag1000/Little-ISMS-Helper/issues/1495)) ([e98335e](https://github.com/moag1000/Little-ISMS-Helper/commit/e98335e1cd7695fa8664d571afebc05ae7e12bd1))
* Namen und Schritte der regulatorischen Abläufe in der Sprache der Seite (Refs [#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661)) ([#1716](https://github.com/moag1000/Little-ISMS-Helper/issues/1716)) ([fd39df6](https://github.com/moag1000/Little-ISMS-Helper/commit/fd39df6dad934d9597ec89052828b1f1978eafc7))
* NIS-2-Migration bricht nicht ab und löscht keine Handarbeit ([#1718](https://github.com/moag1000/Little-ISMS-Helper/issues/1718)); Prüf-Checkliste schreibt beim Öffnen nicht ([#1719](https://github.com/moag1000/Little-ISMS-Helper/issues/1719)) ([acffc18](https://github.com/moag1000/Little-ISMS-Helper/commit/acffc18ac1849d2114c86c31c8683419d589552a))
* **nis2:** Registrierung als gemeldet markieren dürfen die, an die die Frist geht ([#1598](https://github.com/moag1000/Little-ISMS-Helper/issues/1598)) ([#1606](https://github.com/moag1000/Little-ISMS-Helper/issues/1606)) ([d7b7587](https://github.com/moag1000/Little-ISMS-Helper/commit/d7b75873dfa03012e7a082e26331cadbe79f1c52))
* Nummernkreise, Mapping-Formular, Menüs nach Seitenregeln, Scan-PDF und Auftragsfehler ([#1653](https://github.com/moag1000/Little-ISMS-Helper/issues/1653), [#1654](https://github.com/moag1000/Little-ISMS-Helper/issues/1654), [#1657](https://github.com/moag1000/Little-ISMS-Helper/issues/1657), [#1658](https://github.com/moag1000/Little-ISMS-Helper/issues/1658)) ([#1674](https://github.com/moag1000/Little-ISMS-Helper/issues/1674)) ([876aab8](https://github.com/moag1000/Little-ISMS-Helper/commit/876aab8c995c989e12590dc675d1bf7232f01717))
* Optik-Reste im Browser geprüft und behoben (Refs [#1662](https://github.com/moag1000/Little-ISMS-Helper/issues/1662)) ([#1692](https://github.com/moag1000/Little-ISMS-Helper/issues/1692)) ([7c186f8](https://github.com/moag1000/Little-ISMS-Helper/commit/7c186f8ed9f09a0857e569cfaa615c7c74abc9bf))
* Pflichtstern aus Prüfregeln, TISAX unvollständig, Schrittexte in Sprache der Person (Refs [#1701](https://github.com/moag1000/Little-ISMS-Helper/issues/1701) [#1702](https://github.com/moag1000/Little-ISMS-Helper/issues/1702)) ([#1709](https://github.com/moag1000/Little-ISMS-Helper/issues/1709)) ([b052ed9](https://github.com/moag1000/Little-ISMS-Helper/commit/b052ed9c64a220087374adbb91e7ac8e4c011dfc))
* Pflichtsterne auch für Regeln als Callback, Legende bei Datenpanne und Audit-Freeze ([#1701](https://github.com/moag1000/Little-ISMS-Helper/issues/1701)) ([#1727](https://github.com/moag1000/Little-ISMS-Helper/issues/1727)) ([434e3e6](https://github.com/moag1000/Little-ISMS-Helper/commit/434e3e6cbcfba4875ada15fa4432eb19d748ccef))
* Pflichtsterne lesen die Regel der Entität mit dem Pfad des Feldes ([#1701](https://github.com/moag1000/Little-ISMS-Helper/issues/1701)) ([#1726](https://github.com/moag1000/Little-ISMS-Helper/issues/1726)) ([d1b8c5b](https://github.com/moag1000/Little-ISMS-Helper/commit/d1b8c5b8f1f802cb84fa5b1da9df7928d663ab6f))
* **phpstan:** Duck-Typing in Export, Bulk, Orphan-Jobs (Level 7: 478 → 365) ([#1551](https://github.com/moag1000/Little-ISMS-Helper/issues/1551)) ([e79ae93](https://github.com/moag1000/Little-ISMS-Helper/commit/e79ae939de642fa4daef789425cb37c00328db0b))
* **phpstan:** Entity-ID-Helfer, Request-Felder, Container-Parameter, list-Rückgaben (Level 7: 189 → 138) ([#1560](https://github.com/moag1000/Little-ISMS-Helper/issues/1560)) ([2f2040b](https://github.com/moag1000/Little-ISMS-Helper/commit/2f2040b65019099d0b542e105327a43f684183d9))
* **phpstan:** false-Rückgaben, Container-Parameter und PDO-Abfragen typsicher (99 Level-7-Funde) ([#1545](https://github.com/moag1000/Little-ISMS-Helper/issues/1545)) ([f3cbbea](https://github.com/moag1000/Little-ISMS-Helper/commit/f3cbbead7a04f8a9c23ec3f10588686320924906))
* **phpstan:** MFA-Pflichtwerte, list-Rückgaben, MCP-Gateway, Delta-Ergebnis (Level 7: 102 → 77) ([#1564](https://github.com/moag1000/Little-ISMS-Helper/issues/1564)) ([0a1cac8](https://github.com/moag1000/Little-ISMS-Helper/commit/0a1cac8401fb81582292413aa2c602083b7fd038))
* **phpstan:** PDO-Helfer, Cache-Dateien, Schlüssel, Importer-Formen (Level 7: 138 → 102) ([#1563](https://github.com/moag1000/Little-ISMS-Helper/issues/1563)) ([fddf6ed](https://github.com/moag1000/Little-ISMS-Helper/commit/fddf6ed6a059213aa25cb275cb0587b738a67e0d))
* **phpstan:** Request-Felder als String, list-Vorgaben nur wo nötig (Level 7: 365 → 265) ([#1554](https://github.com/moag1000/Little-ISMS-Helper/issues/1554)) ([dcaf8ff](https://github.com/moag1000/Little-ISMS-Helper/commit/dcaf8ff0f1362cd8e25e2015f3effa27be934aa7))
* **phpstan:** Streams über Stream::open, kein false mehr in fputcsv/fclose (42 Level-7-Funde) ([#1541](https://github.com/moag1000/Little-ISMS-Helper/issues/1541)) ([8aade35](https://github.com/moag1000/Little-ISMS-Helper/commit/8aade35b48dbf65d1d19623e6cb4bd4348ce0714))
* **phpstan:** Zähler als int, Klassennamen an der Grenze geprüft, Dashboard-Typen (Level 7: 265 → 189) ([#1557](https://github.com/moag1000/Little-ISMS-Helper/issues/1557)) ([709ffc6](https://github.com/moag1000/Little-ISMS-Helper/commit/709ffc66804fa5a49716f49bb536a91d7dbf9958))
* **policy-wizard:** Annex-A-Anwendbarkeit erst beim Abschluss des Laufs in die SoA, begründete Ausschlüsse bleiben ([#1497](https://github.com/moag1000/Little-ISMS-Helper/issues/1497)) ([e09df01](https://github.com/moag1000/Little-ISMS-Helper/commit/e09df017f452da7bc75d0b83fa41431cec22a973))
* **policy-wizard:** Annex-A-Tabelle nennt nur, was der Text trägt; fehlende Kontrollen ergänzt ([#1503](https://github.com/moag1000/Little-ISMS-Helper/issues/1503)) ([3a62eeb](https://github.com/moag1000/Little-ISMS-Helper/commit/3a62eebc51832ac2c0ec0a3d9ab816e746fdeb22))
* **policy-wizard:** ein Weg für Ausnahmen, die Richtlinien verweisen auf die Leitlinie ([#1502](https://github.com/moag1000/Little-ISMS-Helper/issues/1502)) ([30e50c2](https://github.com/moag1000/Little-ISMS-Helper/commit/30e50c2b09dfa7d3807210e6c9c0ac0fe2719403))
* **policy-wizard:** eine Freigabe-Wahrheit, nur definierte Rollen ([#1470](https://github.com/moag1000/Little-ISMS-Helper/issues/1470)) ([79aa2e7](https://github.com/moag1000/Little-ISMS-Helper/commit/79aa2e73dd87ed3e003f9121e2527945e1bf03c7))
* **policy-wizard:** Handänderungen nie still, Risikoappetit nur im Register, Produktsprache und Zeitwörter bereinigt ([#1506](https://github.com/moag1000/Little-ISMS-Helper/issues/1506)) ([ab131a0](https://github.com/moag1000/Little-ISMS-Helper/commit/ab131a0fe63f1aae615748363815a5dfcc49967d))
* **policy-wizard:** keine Freigabe mit offenen Werten, Verweisdokument A.5.34 entfällt ([#1450](https://github.com/moag1000/Little-ISMS-Helper/issues/1450)) ([ccfc446](https://github.com/moag1000/Little-ISMS-Helper/commit/ccfc446d0ab48299af608282d182b73185c8f194))
* **policy-wizard:** später hinzugekommene Normen kommen im Einzelthemen-Lauf und im Überarbeitungsvorschlag an ([#1499](https://github.com/moag1000/Little-ISMS-Helper/issues/1499)) ([8b7b6d9](https://github.com/moag1000/Little-ISMS-Helper/commit/8b7b6d9db816fbba2f6a897e2d47c69d23e7e57a))
* **privacy:** Datenschutz-Knoepfe stellen Gegenzeichnung, Widerruf atomar, Formularfehler sichtbar ([#1649](https://github.com/moag1000/Little-ISMS-Helper/issues/1649), [#1650](https://github.com/moag1000/Little-ISMS-Helper/issues/1650), [#1652](https://github.com/moag1000/Little-ISMS-Helper/issues/1652)) ([#1665](https://github.com/moag1000/Little-ISMS-Helper/issues/1665)) ([2f52a6a](https://github.com/moag1000/Little-ISMS-Helper/commit/2f52a6a5ba5f5bea47bece3a787df7818adeecfe))
* **privacy:** DSR-Fristen in Kalendermonaten (Art. 12(3)), C5/AIC4-Aussagen an den Code angeglichen ([#1430](https://github.com/moag1000/Little-ISMS-Helper/issues/1430)) ([b53b182](https://github.com/moag1000/Little-ISMS-Helper/commit/b53b1828fcb79216d556c97f1a4b6d01bf0eaab9))
* **privacy:** Listen mit eingeschränkter Sicht zeigen keine Gesamtzahlen der Organisation ([#1599](https://github.com/moag1000/Little-ISMS-Helper/issues/1599)) ([#1612](https://github.com/moag1000/Little-ISMS-Helper/issues/1612)) ([17e991c](https://github.com/moag1000/Little-ISMS-Helper/commit/17e991c5fb97400a1e2c72c8fce064827345b90b))
* **reports:** Portfolio berechnet/vererbt/von Hand, getrennte Kennzahlen, Matrix lesbar ([#1464](https://github.com/moag1000/Little-ISMS-Helper/issues/1464)) ([2f0fd6c](https://github.com/moag1000/Little-ISMS-Helper/commit/2f0fd6c42a7b479774b1b1b018c26b41c42ba0d8))
* **reports:** Portfolio ohne N+1, Cross-Framework mit Bulk-Abfrage ([#1508](https://github.com/moag1000/Little-ISMS-Helper/issues/1508)) ([2ba1543](https://github.com/moag1000/Little-ISMS-Helper/commit/2ba15430ce7f481f90eb0dcfb31e58561c2d3e26))
* Resttage in Mein Tag als Kalendertage, MFA-Pflicht gilt sofort und zeigt Betroffene ([#1529](https://github.com/moag1000/Little-ISMS-Helper/issues/1529), [#1530](https://github.com/moag1000/Little-ISMS-Helper/issues/1530)) ([#1532](https://github.com/moag1000/Little-ISMS-Helper/issues/1532)) ([55c7b8c](https://github.com/moag1000/Little-ISMS-Helper/commit/55c7b8ccd035d0847d7675653f7ab18a67b03158))
* **risk:** Bearbeiten-Formular zeigt gesperrte Felder nur mit dem Recht ([#1600](https://github.com/moag1000/Little-ISMS-Helper/issues/1600)) ([#1621](https://github.com/moag1000/Little-ISMS-Helper/issues/1621)) ([825de87](https://github.com/moag1000/Little-ISMS-Helper/commit/825de87d3c770f5e5607cf7df436a683f9fa1e37))
* **risk:** Neubewertung beendet die Akzeptanz erst, wenn der neue Antrag möglich ist ([#1620](https://github.com/moag1000/Little-ISMS-Helper/issues/1620)) ([acf2abc](https://github.com/moag1000/Little-ISMS-Helper/commit/acf2abccc4efbaa27e7018ee4209f4e903d92462))
* **risk:** Restrisiko startet nicht bewertet, Hinweis vor dem Antrag, Begruendung bleibt ([#1660](https://github.com/moag1000/Little-ISMS-Helper/issues/1660)) ([#1678](https://github.com/moag1000/Little-ISMS-Helper/issues/1678)) ([6604f16](https://github.com/moag1000/Little-ISMS-Helper/commit/6604f1647fc28e2adfebfcaf74a05215a9834645))
* **risk:** Risikoakzeptanz ohne Risikoappetit nicht still akzeptabel ([#1433](https://github.com/moag1000/Little-ISMS-Helper/issues/1433)) ([f8ab603](https://github.com/moag1000/Little-ISMS-Helper/commit/f8ab603114fc2c856da78bb2c2065e02866531c9))
* Rollenliste im Benutzerformular zeigt die Beschreibung der Systemrollen in der Sprache der Seite ([#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661)) ([#1731](https://github.com/moag1000/Little-ISMS-Helper/issues/1731)) ([3563894](https://github.com/moag1000/Little-ISMS-Helper/commit/3563894b2e4e153c0e7325aba00690f755e620d0))
* **security:** Link-Geheimnisse mit Mandanten- und Modulprüfung, Ersetzen und Ablauf (S48) ([#1418](https://github.com/moag1000/Little-ISMS-Helper/issues/1418)) ([f6642ce](https://github.com/moag1000/Little-ISMS-Helper/commit/f6642ceba64bbbf849219b2b9da63f6a15d5ffb5))
* **security:** Mandantenvergleiche schlagen ohne Mandanten fehl (isSameTenant) ([#1555](https://github.com/moag1000/Little-ISMS-Helper/issues/1555)) ([69fd19a](https://github.com/moag1000/Little-ISMS-Helper/commit/69fd19af11c0ec196301a3735e72a634e8a792e3))
* **security:** Passwort- und MFA-Änderung nur mit Nachweis (S45) ([#1416](https://github.com/moag1000/Little-ISMS-Helper/issues/1416)) ([585da13](https://github.com/moag1000/Little-ISMS-Helper/commit/585da13f97e32770f3116d244734610f914c86fb))
* **security:** Proxy-Vertrauen standardmäßig nur Loopback, Hinweis im Health-Check ([#1542](https://github.com/moag1000/Little-ISMS-Helper/issues/1542)) ([f1590fc](https://github.com/moag1000/Little-ISMS-Helper/commit/f1590fc8d9b723b30a858ab650380d64dabfbfd6))
* **security:** S45 Rest – Remember-me beim Beenden, Token-Ausstellung mit Nachweis, MFA-Reset-Audit ([#1422](https://github.com/moag1000/Little-ISMS-Helper/issues/1422)) ([586c328](https://github.com/moag1000/Little-ISMS-Helper/commit/586c328a03d39cc150f166ee49cb807c883ededc))
* **settings:** ein Speicher für is_gdpr_subject, DPO-Gate für Weitergaben, Grenzen und Audit (S47) ([#1413](https://github.com/moag1000/Little-ISMS-Helper/issues/1413)) ([9d0c774](https://github.com/moag1000/Little-ISMS-Helper/commit/9d0c774a81475356d96e8dd61fe980eefaa9f3bd))
* **settings:** KI-Speicher und Restore-Ränder (S47 Nachtrag) ([#1420](https://github.com/moag1000/Little-ISMS-Helper/issues/1420)) ([ef6bb72](https://github.com/moag1000/Little-ISMS-Helper/commit/ef6bb726e577f887ef05035a25743df625cc78b2))
* Speichern-Knopf ([#1591](https://github.com/moag1000/Little-ISMS-Helper/issues/1591)), Konzernstruktur-Adressen ([#1593](https://github.com/moag1000/Little-ISMS-Helper/issues/1593)), Sprungleiste ([#1595](https://github.com/moag1000/Little-ISMS-Helper/issues/1595)) ([#1611](https://github.com/moag1000/Little-ISMS-Helper/issues/1611)) ([d11317b](https://github.com/moag1000/Little-ISMS-Helper/commit/d11317b38df958e0e671404d02c790f92cc14c8c))
* Status als Enum lesen ([#1585](https://github.com/moag1000/Little-ISMS-Helper/issues/1585)) und vier 500er-Seiten mit Daten ([#1592](https://github.com/moag1000/Little-ISMS-Helper/issues/1592)) ([#1603](https://github.com/moag1000/Little-ISMS-Helper/issues/1603)) ([7cb3321](https://github.com/moag1000/Little-ISMS-Helper/commit/7cb33213a1050271f4d48d075847b3d75714bafb))
* stille Ablehnung im Dialog, Startseite nach Rechten, Texte ([#1655](https://github.com/moag1000/Little-ISMS-Helper/issues/1655) [#1657](https://github.com/moag1000/Little-ISMS-Helper/issues/1657) [#1661](https://github.com/moag1000/Little-ISMS-Helper/issues/1661)) ([#1689](https://github.com/moag1000/Little-ISMS-Helper/issues/1689)) ([9f3ad45](https://github.com/moag1000/Little-ISMS-Helper/commit/9f3ad45651da2b7270b90efc755815ebcdc4676d))
* **suggestions:** Abweichung aus Nachweis-Lieferung steht in Mein Tag statt in einer Markierung ohne Ausweg ([#1644](https://github.com/moag1000/Little-ISMS-Helper/issues/1644)) ([6729f63](https://github.com/moag1000/Little-ISMS-Helper/commit/6729f6374ce9356ddc5f4ee2a756492f35fe294a))
* **suggestions:** Nachweis-Lieferungen mehrerer Quellen, doppelte Lieferung, Anleitung ([#1577](https://github.com/moag1000/Little-ISMS-Helper/issues/1577)) ([1f7602e](https://github.com/moag1000/Little-ISMS-Helper/commit/1f7602e265b22dc0852002d8af3e5b3ecbfadd67))
* Super-Admin sieht Audit-Einträge des Systems; Einträge zu Zuordnungen nennen das Paar mit Kennungen ([#1722](https://github.com/moag1000/Little-ISMS-Helper/issues/1722)) ([#1724](https://github.com/moag1000/Little-ISMS-Helper/issues/1724)) ([041a0e2](https://github.com/moag1000/Little-ISMS-Helper/commit/041a0e249bc82f4435a79c2cc40ee9b171dc5185))
* **supplier:** Lieferantenliste ohne Mandant zeigt nur dem Instanzbetreiber alle Einträge ([#1637](https://github.com/moag1000/Little-ISMS-Helper/issues/1637)) ([b91341a](https://github.com/moag1000/Little-ISMS-Helper/commit/b91341a9a75ad79d5c95ea24c8f235f71850db2c))
* **tenant:** unbekannte Mandanten-ID schlägt fehl statt Filter zu öffnen (S51) ([#1546](https://github.com/moag1000/Little-ISMS-Helper/issues/1546)) ([3c1359c](https://github.com/moag1000/Little-ISMS-Helper/commit/3c1359c4810f2704b97b92e7f0607857416ac42f))
* **test:** Restore-Probe liest Spalten aus der Datenbank statt aus nicht geladenen Entitäten (S49) ([#1428](https://github.com/moag1000/Little-ISMS-Helper/issues/1428)) ([a765d7f](https://github.com/moag1000/Little-ISMS-Helper/commit/a765d7f3e050c968cfeaf1746a15b7f347b269a0))
* **tour:** guided tours only lead to pages the person may open, texts match the pages ([#1547](https://github.com/moag1000/Little-ISMS-Helper/issues/1547)) ([e79e2eb](https://github.com/moag1000/Little-ISMS-Helper/commit/e79e2ebd6948f201a61c9323b06e161dbcd6cc5a))
* **ui:** Beträge und Zahlen über fa_money/fa_number, Rechtetabelle scrollt im Rahmen ([#1602](https://github.com/moag1000/Little-ISMS-Helper/issues/1602)) ([#1618](https://github.com/moag1000/Little-ISMS-Helper/issues/1618)) ([02fc518](https://github.com/moag1000/Little-ISMS-Helper/commit/02fc518766f366cee934e303408d1f3703cdfb45))
* **ui:** Risiko-Detail, Vorfall, Prozess-Tabs, Vorstands-Dashboard, Risikomatrix, deutsche Texte ([#1447](https://github.com/moag1000/Little-ISMS-Helper/issues/1447) [#1448](https://github.com/moag1000/Little-ISMS-Helper/issues/1448) [#1449](https://github.com/moag1000/Little-ISMS-Helper/issues/1449) [#1451](https://github.com/moag1000/Little-ISMS-Helper/issues/1451) [#1457](https://github.com/moag1000/Little-ISMS-Helper/issues/1457) [#1458](https://github.com/moag1000/Little-ISMS-Helper/issues/1458)) ([#1471](https://github.com/moag1000/Little-ISMS-Helper/issues/1471)) ([a9a6e5f](https://github.com/moag1000/Little-ISMS-Helper/commit/a9a6e5fa4efc9aa78576c6231af018f56b2cfab4))
* **ui:** Usability-Pilot — mobiler Tour-Banner, Kürzel-Knopf auf Touch, Anforderungsseite deutsch, Menü bei Mein Tag ([#1535](https://github.com/moag1000/Little-ISMS-Helper/issues/1535)) ([af20d94](https://github.com/moag1000/Little-ISMS-Helper/commit/af20d944816a652f2a381c21cbdc1c7c3bbc10a9))
* **ui:** Zertifizierungsreife, Rollenliste, Dashboards, Anzeigefehler, Knöpfe nach Recht ([#1459](https://github.com/moag1000/Little-ISMS-Helper/issues/1459) [#1460](https://github.com/moag1000/Little-ISMS-Helper/issues/1460) [#1475](https://github.com/moag1000/Little-ISMS-Helper/issues/1475) [#1476](https://github.com/moag1000/Little-ISMS-Helper/issues/1476) [#1477](https://github.com/moag1000/Little-ISMS-Helper/issues/1477) [#1478](https://github.com/moag1000/Little-ISMS-Helper/issues/1478) [#1479](https://github.com/moag1000/Little-ISMS-Helper/issues/1479) [#1480](https://github.com/moag1000/Little-ISMS-Helper/issues/1480)) ([#1513](https://github.com/moag1000/Little-ISMS-Helper/issues/1513)) ([4b08f94](https://github.com/moag1000/Little-ISMS-Helper/commit/4b08f946a6453b93321d30c977874f5f96cdf7a1))
* unvollständiger Registereintrag lässt sich nicht als geprüft bestätigen; Betrag im IKT-Text in der Sprache der Seite ([#1702](https://github.com/moag1000/Little-ISMS-Helper/issues/1702)) ([#1729](https://github.com/moag1000/Little-ISMS-Helper/issues/1729)) ([d60ead6](https://github.com/moag1000/Little-ISMS-Helper/commit/d60ead6468e4c6c097c6975a801d4227d49ce6bd))
* Update-Lauf wartet auf ruhigen Code, Beispiel-Vorfallskategorien, App-Icons unter /app-icons/ ([#1548](https://github.com/moag1000/Little-ISMS-Helper/issues/1548), [#1544](https://github.com/moag1000/Little-ISMS-Helper/issues/1544), [#1549](https://github.com/moag1000/Little-ISMS-Helper/issues/1549)) ([#1556](https://github.com/moag1000/Little-ISMS-Helper/issues/1556)) ([9b4858e](https://github.com/moag1000/Little-ISMS-Helper/commit/9b4858ee7e3c6446789b672f21d9c3952dea1421))
* **users:** Bearbeiten und Löschen nur zeigen, wo der Benutzer sie darf ([#1609](https://github.com/moag1000/Little-ISMS-Helper/issues/1609)) ([cd493d3](https://github.com/moag1000/Little-ISMS-Helper/commit/cd493d33f55f30e455b6567a535e7243397e057c))
* **welcome:** Willkommensseite verlinkt nur, wohin die Rolle darf ([#1599](https://github.com/moag1000/Little-ISMS-Helper/issues/1599)) ([#1627](https://github.com/moag1000/Little-ISMS-Helper/issues/1627)) ([31fba83](https://github.com/moag1000/Little-ISMS-Helper/commit/31fba83d37d653ecf6ec884fdd3ddafc576a42a2))
* Zugang gültig bis und LEI im Formular, Mails in Empfängersprache, DORA-Link, leeres Verzeichnis ([#1667](https://github.com/moag1000/Little-ISMS-Helper/issues/1667)–[#1670](https://github.com/moag1000/Little-ISMS-Helper/issues/1670)) ([#1681](https://github.com/moag1000/Little-ISMS-Helper/issues/1681)) ([c7e0f51](https://github.com/moag1000/Little-ISMS-Helper/commit/c7e0f5147c433aeeaab74d8ac8a2d6589972f6d5))


### Changed

* **commands:** remove seven deprecated policy-template seeders ([#1484](https://github.com/moag1000/Little-ISMS-Helper/issues/1484)) ([03b332f](https://github.com/moag1000/Little-ISMS-Helper/commit/03b332f65f656aebc70078bfee2aed2cd3c761a9))
* **compliance:** remove unused get_compliance_frameworks Twig function ([#1515](https://github.com/moag1000/Little-ISMS-Helper/issues/1515)) ([6392046](https://github.com/moag1000/Little-ISMS-Helper/commit/6392046c20134815de8d7b6f3d8367cfc2420f7b))
* **document:** ZIP-Sammelexport in Service, fehlgeschlagene PDFs werden geloggt und gemeldet ([#1494](https://github.com/moag1000/Little-ISMS-Helper/issues/1494)) ([940e371](https://github.com/moag1000/Little-ISMS-Helper/commit/940e371909ff6bcbd52eaa170eadf4e46ff28055))
* **dora:** Import-Befehl entfällt, die Sammel-Import-Seite deckt dieselben Lieferantenfelder ab ([#1631](https://github.com/moag1000/Little-ISMS-Helper/issues/1631)) ([b8540ce](https://github.com/moag1000/Little-ISMS-Helper/commit/b8540ce6de65c0f2c43b2d07917062a0e56698d2))
* **export:** Compliance-Export in vier Services verschieben (Controller 1.510 → 241 Zeilen) ([#1490](https://github.com/moag1000/Little-ISMS-Helper/issues/1490)) ([5322d68](https://github.com/moag1000/Little-ISMS-Helper/commit/5322d68cd532dd8553195b3d78ba99fee94a2a95))
* **policy-wizard:** Lauf über alle Themen reicht über den Dokument-Lebenszyklus ein, W3-Kette entfällt ([#1424](https://github.com/moag1000/Little-ISMS-Helper/issues/1424)) ([dca22e3](https://github.com/moag1000/Little-ISMS-Helper/commit/dca22e3f6ed3286bfae180363dfc687b16f35060))
* **policy-wizard:** Name aus dem Organisationsdatensatz, tote Felder raus, BSI-Texte verweisen aufs Risikoregister ([#1507](https://github.com/moag1000/Little-ISMS-Helper/issues/1507)) ([17a00c2](https://github.com/moag1000/Little-ISMS-Helper/commit/17a00c281c473b984d62318e5025e03eb1ac55a7))
* **policy-wizard:** Schrittdaten aus PolicyWizardController in WizardStepViewData ([#1510](https://github.com/moag1000/Little-ISMS-Helper/issues/1510)) ([b375295](https://github.com/moag1000/Little-ISMS-Helper/commit/b375295e8fe11f452980a1e567417d0d14d5c05e))
* **policy:** Einzelfreigabe der Datenschutz-Abschnitte entfernen, Text bleibt ([#1562](https://github.com/moag1000/Little-ISMS-Helper/issues/1562)) ([ce2ad0b](https://github.com/moag1000/Little-ISMS-Helper/commit/ce2ad0beada2a94ae05b8e9c9ac5c11700e0dc2c))
* **reports:** Datenaufbereiter aus ManagementReportController in Services (1.240 → 867 Zeilen) ([#1500](https://github.com/moag1000/Little-ISMS-Helper/issues/1500)) ([c3786f9](https://github.com/moag1000/Little-ISMS-Helper/commit/c3786f9192923e71a3a619b8f4f9d300f4926e19))
* **ui:** doppelte Inline-Styles durch vorhandene Klassen ersetzt (1/n) ([#1634](https://github.com/moag1000/Little-ISMS-Helper/issues/1634)) ([64b6582](https://github.com/moag1000/Little-ISMS-Helper/commit/64b6582439019dcf34e6e639516510114f3eea3c))
* **ui:** Tönungsboxen als Klasse statt Inline-Style (3/3), Roadmap-Stand ([#1642](https://github.com/moag1000/Little-ISMS-Helper/issues/1642)) ([2083e2b](https://github.com/moag1000/Little-ISMS-Helper/commit/2083e2b13e56bd232c1591f1b4ebb780c0e4e92a))
* **ui:** wiederkehrende Inline-Styles durch Token-Klassen ersetzt (2/n) ([#1636](https://github.com/moag1000/Little-ISMS-Helper/issues/1636)) ([209b40c](https://github.com/moag1000/Little-ISMS-Helper/commit/209b40cece764ee8f8ffd9234f674f7cc2e0ff34))


### Documentation

* **admin:** Fachwort-Texte in Compliance- und Quick-Fix-Einstellungen, Testinstanz-Skript auf vorhandene Befehle ([#1671](https://github.com/moag1000/Little-ISMS-Helper/issues/1671)) ([7f4b514](https://github.com/moag1000/Little-ISMS-Helper/commit/7f4b5143399e15e5d5cf51e6087711debe1f795e))
* **claude:** split CLAUDE.md into a 176-line core and path-scoped rules ([#1462](https://github.com/moag1000/Little-ISMS-Helper/issues/1462)) ([fd32c04](https://github.com/moag1000/Little-ISMS-Helper/commit/fd32c04e208d80267ef3cbd5b79b5c3f5b0692c6))
* derived mappings count only when reviewed, current pair counts, demo steps without removed commands ([#1512](https://github.com/moag1000/Little-ISMS-Helper/issues/1512)) ([3aa2e63](https://github.com/moag1000/Little-ISMS-Helper/commit/3aa2e63d293ba5d6e38a7e4cab6e1b69ae36f096))
* **dora:** chapter boundaries, TLPT act and fine statements checked against the regulation ([#1414](https://github.com/moag1000/Little-ISMS-Helper/issues/1414)) ([e94f7d7](https://github.com/moag1000/Little-ISMS-Helper/commit/e94f7d7fb1890babfbd15e5d5fce5084b4d4db6b))
* **dora:** Taxonomie-Fassung für den Zyklus 2027 am Original belegt ([#1630](https://github.com/moag1000/Little-ISMS-Helper/issues/1630)) ([9527697](https://github.com/moag1000/Little-ISMS-Helper/commit/95276976690b87bccb1bb35b731ef74dca0bbcbe))
* eine Roadmap statt mehrerer Pläne ([#1559](https://github.com/moag1000/Little-ISMS-Helper/issues/1559)) ([9fde647](https://github.com/moag1000/Little-ISMS-Helper/commit/9fde64723b051661faa25c623cd6cb83c6b13730))
* **gates:** Gate-101-Baseline begründet ([#1429](https://github.com/moag1000/Little-ISMS-Helper/issues/1429)) ([e63feca](https://github.com/moag1000/Little-ISMS-Helper/commit/e63feca018621e67e996d8504fc5a7bc349ec651))
* **plesk:** www redirect for instances that are a Plesk subdomain ([#1436](https://github.com/moag1000/Little-ISMS-Helper/issues/1436)) ([1270d94](https://github.com/moag1000/Little-ISMS-Helper/commit/1270d943c3d54f29d9b28627d4aed8840c90e520))
* **pwa:** install dialog shows the current CISO dashboard ([#1467](https://github.com/moag1000/Little-ISMS-Helper/issues/1467)) ([28f0b80](https://github.com/moag1000/Little-ISMS-Helper/commit/28f0b80a02ac9c879d7338bc801b20506bdcc7cc))
* **roadmap:** Personenbezug der Verantwortlichen ist bereits umgesetzt ([#1679](https://github.com/moag1000/Little-ISMS-Helper/issues/1679)) ([ac273ea](https://github.com/moag1000/Little-ISMS-Helper/commit/ac273ea1ad34b77c07ef28e18a8e8f9111cf42c9))
* **roadmap:** Qualität und Wartbarkeit um große Posten der Stichprobe ergänzen ([#1570](https://github.com/moag1000/Little-ISMS-Helper/issues/1570)) ([baa3999](https://github.com/moag1000/Little-ISMS-Helper/commit/baa39990f6b11536e652c581bcecf0131e151d04))
* **roadmap:** Stand 2026-12-27, erledigte Punkte aus Abschnitt 4 entfernt ([#1643](https://github.com/moag1000/Little-ISMS-Helper/issues/1643)) ([074b06d](https://github.com/moag1000/Little-ISMS-Helper/commit/074b06d77b75e1b3721f8367e516b0ff92187139))
* **sichtwechsel:** persona walkthroughs retold with a believable demo organisation ([#1461](https://github.com/moag1000/Little-ISMS-Helper/issues/1461)) ([5ac0b4c](https://github.com/moag1000/Little-ISMS-Helper/commit/5ac0b4c9d674d38b6dd1f8054b03dcc806fe8703))
* **sichtwechsel:** Rundgänge Aussage für Aussage geprüft, Bilder auf neuem Stand ([#1483](https://github.com/moag1000/Little-ISMS-Helper/issues/1483)) ([b8bd6ed](https://github.com/moag1000/Little-ISMS-Helper/commit/b8bd6ed096704ac65295ff57af232fa529f71e9a))
* **skills:** Artikelfolge DORA-Level-2 (1773, 295, 532) und Art. 42(6) ergänzt ([#1415](https://github.com/moag1000/Little-ISMS-Helper/issues/1415)) ([168b4ba](https://github.com/moag1000/Little-ISMS-Helper/commit/168b4ba015e6b02b601ccf943af3918eea460614))
* **skills:** DORA-Register im isms-specialist verankert ([#1578](https://github.com/moag1000/Little-ISMS-Helper/issues/1578)) ([8e473a5](https://github.com/moag1000/Little-ISMS-Helper/commit/8e473a59d4c0e0c7ea385d517eaab4a1e336c728))
* tote Dateipfade in lebenden Dokumenten bereinigt, Vertragstest hält sie sauber ([#1632](https://github.com/moag1000/Little-ISMS-Helper/issues/1632)) ([11ef1c5](https://github.com/moag1000/Little-ISMS-Helper/commit/11ef1c5dd712bc905383175d0a6ff219c54e4747))
* **walkthroughs:** catch up with the fixes for small organisations, MFA duty and delta export ([#1531](https://github.com/moag1000/Little-ISMS-Helper/issues/1531)) ([19495ee](https://github.com/moag1000/Little-ISMS-Helper/commit/19495eea376f09cda382557c9a8beeb9d1172b8c))
* **walkthroughs:** retake all pictures on 5.1.0 and align the texts with the interface ([#1740](https://github.com/moag1000/Little-ISMS-Helper/issues/1740)) ([684948e](https://github.com/moag1000/Little-ISMS-Helper/commit/684948ed73ef9272b03ed0b9a1a86d6a32ba5d79))
* **walkthroughs:** retake the pictures after the day count and menu fixes ([#1540](https://github.com/moag1000/Little-ISMS-Helper/issues/1540)) ([189dcd9](https://github.com/moag1000/Little-ISMS-Helper/commit/189dcd90892faf99b668ba7096cfc10c7733e015))
* **walkthroughs:** rework all role walkthroughs, add small company and IT lead ([#1526](https://github.com/moag1000/Little-ISMS-Helper/issues/1526)) ([0b69408](https://github.com/moag1000/Little-ISMS-Helper/commit/0b69408f56cc4b63ad268f8fa698c031c7244e8f))

## [5.0.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v4.3.0...v5.0.0) (2026-12-24)


### ⚠ BREAKING CHANGES

* PHP 8.4 wird nicht mehr unterstützt.

### Added

* PHP 8.5 als Minimum, CI testet auf 8.6 wie das Docker-Image ([#1381](https://github.com/moag1000/Little-ISMS-Helper/issues/1381)) ([1864846](https://github.com/moag1000/Little-ISMS-Helper/commit/18648460ea945fe7d152c1aab8cc2a21755343df))


### Fixed

* **deps:** Twig 3.32.1, phpseclib 3.0.60, pki-framework 1.7.0 for open advisories ([#1408](https://github.com/moag1000/Little-ISMS-Helper/issues/1408)) ([5d3740f](https://github.com/moag1000/Little-ISMS-Helper/commit/5d3740fc5b57fd6d1c79ae8857571e98e73b57dc))


### Documentation

* **dora:** back Level-2 acts and ESA oversight statements with filed primary texts ([#1410](https://github.com/moag1000/Little-ISMS-Helper/issues/1410)) ([f54e334](https://github.com/moag1000/Little-ISMS-Helper/commit/f54e33488c649825e81b51b070b08656eb9e43fe))
* **plesk:** Composer-Aufruf, der auf Plesk wirklich installiert ([#1400](https://github.com/moag1000/Little-ISMS-Helper/issues/1400)) ([14afd9f](https://github.com/moag1000/Little-ISMS-Helper/commit/14afd9f3bf74b3e1f943ef8b7a072d4f2bd09224))

## [4.3.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v4.2.1...v4.3.0) (2026-12-20)


### Added

* **update:** KRITIS-Anforderungskatalog nach dem Deploy automatisch neu einlesen ([#1389](https://github.com/moag1000/Little-ISMS-Helper/issues/1389)) ([7952e5c](https://github.com/moag1000/Little-ISMS-Helper/commit/7952e5cb0adcea35091bc835317f42fcf0719b69))


### Fixed

* **deps:** Symfony 7.4.27, Guzzle 8.8.1 und UX Turbo 3.9.1 gegen neue Sicherheitsmeldungen ([#1379](https://github.com/moag1000/Little-ISMS-Helper/issues/1379)) ([e0840dd](https://github.com/moag1000/Little-ISMS-Helper/commit/e0840dd82106faa2c91b36d9c9627623804f7302))
* **docker:** PHP 8.6.1 (Sicherheitsrelease vom 17.12.2026) ([#1382](https://github.com/moag1000/Little-ISMS-Helper/issues/1382)) ([1ef1193](https://github.com/moag1000/Little-ISMS-Helper/commit/1ef11935d13436b45a6789cd417a2af0fb3f642e))
* **migrations:** fehlende lock_version-Spalten nach Update auf 4.2.x ergänzt ([#1385](https://github.com/moag1000/Little-ISMS-Helper/issues/1385)) ([dffb578](https://github.com/moag1000/Little-ISMS-Helper/commit/dffb578f42c72540efc6f2a6f454ba0d14efa726))
* Nachweise in docker-compose.yml dauerhaft, Loader-Knopf und Audit-Beispieldaten ([#1387](https://github.com/moag1000/Little-ISMS-Helper/issues/1387)) ([b9c35d8](https://github.com/moag1000/Little-ISMS-Helper/commit/b9c35d872551c193d2124079fe4e2316c4fd5e19))
* **setup:** Neuinstallation bekommt Grunddaten, Rahmenwerke, Maßnahmen und MFA-Pflicht ([#1390](https://github.com/moag1000/Little-ISMS-Helper/issues/1390)) ([8b8d30b](https://github.com/moag1000/Little-ISMS-Helper/commit/8b8d30be668153509335831a44f53fefddc85a73))
* **ui:** Kennzahlen, Skalen und Texte, die Falsches oder Englisches zeigten ([#1391](https://github.com/moag1000/Little-ISMS-Helper/issues/1391)) ([68a97b3](https://github.com/moag1000/Little-ISMS-Helper/commit/68a97b34ff0f0d7607d0c6cb46135a77f5e565f7))


### Documentation

* **kritis:** KRITIS-Katalog und Zuordnungen auf BSIG 2025 ([#1386](https://github.com/moag1000/Little-ISMS-Helper/issues/1386)) ([5707013](https://github.com/moag1000/Little-ISMS-Helper/commit/5707013b6544cad2de70b346cdc7cea6fe96a1c1))
* README, Anleitungen und Screenshots auf Stand 4.2 gebracht ([#1388](https://github.com/moag1000/Little-ISMS-Helper/issues/1388)) ([3c39f60](https://github.com/moag1000/Little-ISMS-Helper/commit/3c39f60346daec4c13f4f8a326a06fc38daab054))
* **skills:** Skills am Primärtext belegen (DSGVO, KritisV, ISO 22301/31000) ([#1384](https://github.com/moag1000/Little-ISMS-Helper/issues/1384)) ([f3758ed](https://github.com/moag1000/Little-ISMS-Helper/commit/f3758edab4d0eb1386097a17e842898fefd119cc))

## [4.2.1](https://github.com/moag1000/Little-ISMS-Helper/compare/v4.2.0...v4.2.1) (2026-12-14)


### Fixed

* **reports:** monatlicher Bericht am 31. überspringt den Februar nicht mehr ([#1366](https://github.com/moag1000/Little-ISMS-Helper/issues/1366)) ([9fef3ba](https://github.com/moag1000/Little-ISMS-Helper/commit/9fef3bae8f9f28439463c79813f96b4eed4e7008))


### Changed

* **entity:** Datumsspalten unveränderlich (DateTimeImmutable) ([#1363](https://github.com/moag1000/Little-ISMS-Helper/issues/1363)) ([7795d3b](https://github.com/moag1000/Little-ISMS-Helper/commit/7795d3bfd71434539011d448a3cdc1db6e436e24))


### Documentation

* **agents:** AGENTS.md verweist auf CLAUDE.md, .agents/skills auf .claude/skills ([#1377](https://github.com/moag1000/Little-ISMS-Helper/issues/1377)) ([4c12381](https://github.com/moag1000/Little-ISMS-Helper/commit/4c123819be4df6339a4893f267d5ea8089ba1f00))

## [4.2.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v4.1.0...v4.2.0) (2026-12-11)


### Added

* **forms:** paralleles Bearbeiten — Versionsspalte, Formularfehler, 409, ETag/If-Match ([#1327](https://github.com/moag1000/Little-ISMS-Helper/issues/1327)) ([70e0aaf](https://github.com/moag1000/Little-ISMS-Helper/commit/70e0aafd9afeffd4274895b5716bc23bb1a60fc3))
* **gates:** G1a gate base — OnlyCalledFrom, Gate 107, 118 mutations decided ([#1263](https://github.com/moag1000/Little-ISMS-Helper/issues/1263)) ([33d66b4](https://github.com/moag1000/Little-ISMS-Helper/commit/33d66b442e81617827cd0744720a85949b4aef19))
* **instance:** Testinstanz mit Datengenerator und Nachtproben (I1) ([#1261](https://github.com/moag1000/Little-ISMS-Helper/issues/1261)) ([6e989c9](https://github.com/moag1000/Little-ISMS-Helper/commit/6e989c9e90a0fab0a582a44f2553dd5f2da7e3eb))
* **mcp:** OAuth-Anbindung für claude.ai als Connector (O1) ([#1282](https://github.com/moag1000/Little-ISMS-Helper/issues/1282)) ([de58fe1](https://github.com/moag1000/Little-ISMS-Helper/commit/de58fe1fe228d7b5adf67164ce6be48d7c6366d2))
* **mcp:** record_version for save_record; notifications list only in sessionStorage ([#1340](https://github.com/moag1000/Little-ISMS-Helper/issues/1340)) ([36ee364](https://github.com/moag1000/Little-ISMS-Helper/commit/36ee364edd6dab5207fd902e8c74488095f08ae2))
* **policy:** 16 weitere Richtlinien als ein Text für alle Normen (N4 Teil 4) ([#1339](https://github.com/moag1000/Little-ISMS-Helper/issues/1339)) ([5113ed0](https://github.com/moag1000/Little-ISMS-Helper/commit/5113ed0eac6efdca8887b4e6737db7ff27429f20))
* **policy:** Identitäten und Authentisierung in der Zugriffsrichtlinie (Zusammenlegen Teil 1) ([#1346](https://github.com/moag1000/Little-ISMS-Helper/issues/1346)) ([f39cea8](https://github.com/moag1000/Little-ISMS-Helper/commit/f39cea8231beed698372b30f6b7c7a95992af574))
* **policy:** Kryptografie-Richtlinie als ein Text für alle Normen (N4 Teil 2) ([#1332](https://github.com/moag1000/Little-ISMS-Helper/issues/1332)) ([49cdb37](https://github.com/moag1000/Little-ISMS-Helper/commit/49cdb3743d38a60c607b54d2d6a0791657dffc99))
* **policy:** Leitlinie, akzeptable Nutzung, Entwicklung, Projekte, Datenschutz als ein Text (N4 Teil 5) ([#1342](https://github.com/moag1000/Little-ISMS-Helper/issues/1342)) ([161fe66](https://github.com/moag1000/Little-ISMS-Helper/commit/161fe66af33314c4b1197a98d85d4d20f76defa9))
* **policy:** Normbezüge als Tabelle, Begriffe und Fristen zentral ([#1319](https://github.com/moag1000/Little-ISMS-Helper/issues/1319)) ([3456dd3](https://github.com/moag1000/Little-ISMS-Helper/commit/3456dd34980c94d0a235ce336997441a4c3b3133))
* **policy:** physische Sicherheit und Lieferantensicherheit als ein Text für alle Normen (N4 Teil 3) ([#1337](https://github.com/moag1000/Little-ISMS-Helper/issues/1337)) ([1b50a7a](https://github.com/moag1000/Little-ISMS-Helper/commit/1b50a7ad3f855c4b48b3e3190861808834de9b6c))
* **policy:** Pilot Zugriffsrichtlinie über den neuen Weg ([#1307](https://github.com/moag1000/Little-ISMS-Helper/issues/1307)) ([fe0525b](https://github.com/moag1000/Little-ISMS-Helper/commit/fe0525beb54996c0b5f83a7664d0c3ae6d7c6137))
* **policy:** Richtlinie für den sicheren IT-Betrieb (Zusammenlegen Teil 2) ([#1347](https://github.com/moag1000/Little-ISMS-Helper/issues/1347)) ([000ef50](https://github.com/moag1000/Little-ISMS-Helper/commit/000ef50e54ce5d5d98dbdaad35dc43558afadbe9))
* **policy:** Richtlinie zu Sicherheitsvorfällen und IKT-Kontinuität (Zusammenlegen Teil 3) ([#1348](https://github.com/moag1000/Little-ISMS-Helper/issues/1348)) ([4608848](https://github.com/moag1000/Little-ISMS-Helper/commit/4608848622b24dfc17341e39332981fae62060af))
* **policy:** Richtlinie zur Sicherheit in Projekten und Entwicklung (Zusammenlegen Teil 4) ([#1349](https://github.com/moag1000/Little-ISMS-Helper/issues/1349)) ([4e966ee](https://github.com/moag1000/Little-ISMS-Helper/commit/4e966ee27f1e2a4e4d90fa22e79528405796761d))
* **policy:** Zusammenlegen Teil 5 – Richtlinie zum Umgang mit Informationen und Werten ([#1351](https://github.com/moag1000/Little-ISMS-Helper/issues/1351)) ([b37f20a](https://github.com/moag1000/Little-ISMS-Helper/commit/b37f20ae24d4c0501206640de23056a722b5b9f4))
* **privacy:** Lese-Voter für Personendaten, Mindestrolle je Export (S37a) ([#1274](https://github.com/moag1000/Little-ISMS-Helper/issues/1274)) ([62d8b23](https://github.com/moag1000/Little-ISMS-Helper/commit/62d8b231de2ced718d3eeca9c15fa6d1358ac315))
* **privacy:** VVT nach Art. 30 DSGVO vollständig (W13) ([#1273](https://github.com/moag1000/Little-ISMS-Helper/issues/1273)) ([cbf6712](https://github.com/moag1000/Little-ISMS-Helper/commit/cbf67125302f794d3b37bc8a1e5c35f52eb5492c))
* **responsibility:** Meldungen über Zuständigkeit, Quelle „Kein DSB bestellt“ (S36) ([#1276](https://github.com/moag1000/Little-ISMS-Helper/issues/1276)) ([ee96d74](https://github.com/moag1000/Little-ISMS-Helper/commit/ee96d74e7374e4220f38b266a7bece91d3266726))
* **security:** KI, Webhooks, Backup-Passwort und Link-Tokens härten (S37b) ([#1277](https://github.com/moag1000/Little-ISMS-Helper/issues/1277)) ([f89efbe](https://github.com/moag1000/Little-ISMS-Helper/commit/f89efbe54efa2ed0be88070a15e77f03fda5adce))
* **ui:** Autosave für reine Einstellungen, Entwurf im Richtlinien-Assistenten, Stand der Audit-Checkliste ([#1335](https://github.com/moag1000/Little-ISMS-Helper/issues/1335)) ([71306a8](https://github.com/moag1000/Little-ISMS-Helper/commit/71306a8efbfbf8e6268c5f3518b7d8c9df41267b))


### Fixed

* **a11y:** alert body wraps long tokens (audit-log reflow at 320 px) ([#1344](https://github.com/moag1000/Little-ISMS-Helper/issues/1344)) ([8102e1f](https://github.com/moag1000/Little-ISMS-Helper/commit/8102e1f58917f7984fff1530b5a66c4b9e0b210b))
* **a11y:** Barrierefreiheit mit allen 16 Rollen, Reflow 320 px, Dialog-Tastatur (W15) ([#1296](https://github.com/moag1000/Little-ISMS-Helper/issues/1296)) ([be241f9](https://github.com/moag1000/Little-ISMS-Helper/commit/be241f9fe5fdfae05cbfa5d496516842a43b1d05))
* **a11y:** Muted-Text auf getönten Kacheln, Fundstelle im Probe-Log (W15) ([#1311](https://github.com/moag1000/Little-ISMS-Helper/issues/1311)) ([328db3d](https://github.com/moag1000/Little-ISMS-Helper/commit/328db3d0517813c81c01ae8160295e2b7ddd28dd))
* **a11y:** status pill on subtle surfaces keeps AA contrast; instance report groups failures ([#1316](https://github.com/moag1000/Little-ISMS-Helper/issues/1316)) ([9e2200b](https://github.com/moag1000/Little-ISMS-Helper/commit/9e2200b6eef78fcf0c0e60bb0c5ebe7050cb5363))
* **alva,sso:** Issues [#1206](https://github.com/moag1000/Little-ISMS-Helper/issues/1206) [#1208](https://github.com/moag1000/Little-ISMS-Helper/issues/1208) [#1210](https://github.com/moag1000/Little-ISMS-Helper/issues/1210), Symfony 8.x in Dependabot ignorieren ([#1259](https://github.com/moag1000/Little-ISMS-Helper/issues/1259)) ([8336f44](https://github.com/moag1000/Little-ISMS-Helper/commit/8336f446437350a2df7cc2ef702cfcf4c92ff24c))
* **api:** VVT und Notfallplan per REST/MCP anlegbar (S43) ([#1295](https://github.com/moag1000/Little-ISMS-Helper/issues/1295)) ([037a7d9](https://github.com/moag1000/Little-ISMS-Helper/commit/037a7d93898751c8bfedd099f40754e9c2f1f854))
* **deps:** Sicherheitsupdates otphp, pki-framework, api-platform, guzzle, php-saml; Release-Automatik bricht beim ersten roten Job ab ([#1358](https://github.com/moag1000/Little-ISMS-Helper/issues/1358)) ([41c637c](https://github.com/moag1000/Little-ISMS-Helper/commit/41c637cded272b70dfa9004a3fcfb65869ae4ef3))
* **deps:** web-token/jwt-library 4.3.1 (three security advisories) ([#1318](https://github.com/moag1000/Little-ISMS-Helper/issues/1318)) ([f6c0a58](https://github.com/moag1000/Little-ISMS-Helper/commit/f6c0a587f5c5b60f4cf9dd320b2a7bf016048394))
* **dora:** falsche Rechtsaktnummern in Texten und Doku ([#1303](https://github.com/moag1000/Little-ISMS-Helper/issues/1303)) ([00056a5](https://github.com/moag1000/Little-ISMS-Helper/commit/00056a5f11a02c59abf5326dcd91c9dc7cf4acfd))
* **dora:** Katalog Welle 2 nach Primärtexten (2024/1774, 2025/1190, 2024/1502, 2024/2956) ([#1312](https://github.com/moag1000/Little-ISMS-Helper/issues/1312)) ([ce23f01](https://github.com/moag1000/Little-ISMS-Helper/commit/ce23f01c977dd656c2d4473aad0963c8b6d2a5e6))
* **dora:** Level-2-Katalog nach EUR-Lex-Artikeln, Umschlüsselung in place ([#1305](https://github.com/moag1000/Little-ISMS-Helper/issues/1305)) ([f07fc86](https://github.com/moag1000/Little-ISMS-Helper/commit/f07fc86babaca3249d08974e9d9f8feef05513d8))
* **incident:** DORA-Erstmeldung zählt ab Einstufung als schwerwiegend (S44) ([#1322](https://github.com/moag1000/Little-ISMS-Helper/issues/1322)) ([e1b7b9b](https://github.com/moag1000/Little-ISMS-Helper/commit/e1b7b9b9ed763a4ca120f280127e044c31716548))
* **incident:** NIS-2 24 h for trust service providers, DORA final report after the latest updated intermediate report (S44 follow-up) ([#1328](https://github.com/moag1000/Little-ISMS-Helper/issues/1328)) ([5e4fc7e](https://github.com/moag1000/Little-ISMS-Helper/commit/5e4fc7e23229479d033a9e0a24d579b08b528421))
* **instance:** axe je Rechtestufe statt je Rolle ([#1309](https://github.com/moag1000/Little-ISMS-Helper/issues/1309)) ([d4c2db3](https://github.com/moag1000/Little-ISMS-Helper/commit/d4c2db3aa87891e09f12fb67bc7848e00d5bb2a4))
* **instance:** Schrittlimit des Browserlaufs nach Messung ([#1310](https://github.com/moag1000/Little-ISMS-Helper/issues/1310)) ([71ff166](https://github.com/moag1000/Little-ISMS-Helper/commit/71ff166d38c8e06179d5810d08a5d97241c8ce18))
* **instance:** Seitengang der Testinstanz kürzen ([#1308](https://github.com/moag1000/Little-ISMS-Helper/issues/1308)) ([31173bc](https://github.com/moag1000/Little-ISMS-Helper/commit/31173bc12ce4d0734ea0a7f8e20abb80c44ef1ad))
* **instance:** Serverstart und Unique-Entitäten der Testinstanz ([#1272](https://github.com/moag1000/Little-ISMS-Helper/issues/1272)) ([8c86c67](https://github.com/moag1000/Little-ISMS-Helper/commit/8c86c67ef243520ffdf6b564b6155c2da5f10ccd))
* **instance:** Vorschläge in Batches schreiben, Mailprobe liest die Queue richtig ([#1313](https://github.com/moag1000/Little-ISMS-Helper/issues/1313)) ([c0d96de](https://github.com/moag1000/Little-ISMS-Helper/commit/c0d96de194df4e673e396f695bce51675e6f7249))
* **iso:** Normverweise an ISO 27001/27002:2022 angleichen, Katalog-Vertragstest ([#1334](https://github.com/moag1000/Little-ISMS-Helper/issues/1334)) ([f6b3d6c](https://github.com/moag1000/Little-ISMS-Helper/commit/f6b3d6c687105d7c60afea2edbab2754b50b39a6))
* **lifecycle:** Folgepunkte Schritt 1 (T14, Dokument-Statusbrücke, Barrierefreiheit der Instanz-Sonde) ([#1281](https://github.com/moag1000/Little-ISMS-Helper/issues/1281)) ([d901a35](https://github.com/moag1000/Little-ISMS-Helper/commit/d901a35f3281021e804be48b4b506029971d9f6f))
* **oauth:** Verbindung härten — Höchstalter, Widerruf bei Passwort/MFA, Limit je Grant, Registrierungsflut (S41) ([#1291](https://github.com/moag1000/Little-ISMS-Helper/issues/1291)) ([c255820](https://github.com/moag1000/Little-ISMS-Helper/commit/c25582050035da24514b2139b88c8250ae582e4b))
* **ops:** verworfene Mails sichtbar, feste Wertelisten an der Entität, Worker-Stopp vor Cache-Neubau ([#1302](https://github.com/moag1000/Little-ISMS-Helper/issues/1302)) ([3731dee](https://github.com/moag1000/Little-ISMS-Helper/commit/3731dee1efe291e872d51985bb79d76f23a91c27))
* **php86:** spl_object_hash und strcoll ersetzt, PHPUnit-Hinweise mit Testnamen ([#1361](https://github.com/moag1000/Little-ISMS-Helper/issues/1361)) ([45e556a](https://github.com/moag1000/Little-ISMS-Helper/commit/45e556a76c92641c0280bc910bb3929df6b79791))
* **policy-wizard:** DORA-Abschnitt erscheint, SoA-Entscheidung bleibt, Kenntnisnahme erreicht echte Rollen (P1) ([#1301](https://github.com/moag1000/Little-ISMS-Helper/issues/1301)) ([89580fe](https://github.com/moag1000/Little-ISMS-Helper/commit/89580feb63e10c8b295a0c163fe52cb0f20fefdb))
* **policy-wizard:** kein stilles Grün — SoA und Erfüllung erst mit der Freigabe; Dauertest Richtlinientexte (N0, N2) ([#1304](https://github.com/moag1000/Little-ISMS-Helper/issues/1304)) ([9e286a6](https://github.com/moag1000/Little-ISMS-Helper/commit/9e286a6e08be4752f62127166070a226b346c8c1))
* **policy:** „unverzüglich“ ohne Stundenwert, Meldepflichten wieder „unverzüglich“ ([#1357](https://github.com/moag1000/Little-ISMS-Helper/issues/1357)) ([e2e7c92](https://github.com/moag1000/Little-ISMS-Helper/commit/e2e7c92cdbfc1b35db5166b63c9da46541d6a80c))
* **policy:** Richtlinie in Prüfung bleibt unverändert, Titel statt Dateiname, Text auf der Quittierseite ([#1315](https://github.com/moag1000/Little-ISMS-Helper/issues/1315)) ([e44632b](https://github.com/moag1000/Little-ISMS-Helper/commit/e44632bc6eb13ce610b031e31cd3874f502f7155))
* **policy:** Umlaute, Begriffe der Leitlinie und Fristen am Primärtext in allen Vorlagen (N4 Teil 1) ([#1329](https://github.com/moag1000/Little-ISMS-Helper/issues/1329)) ([4dd1c0e](https://github.com/moag1000/Little-ISMS-Helper/commit/4dd1c0e73bdc4122d30f2ce58d181c53b9b0986f))
* **privacy:** Datenpannen-Entwurf aus Vorfall ohne Pflichttexte (S43) ([#1292](https://github.com/moag1000/Little-ISMS-Helper/issues/1292)) ([310790b](https://github.com/moag1000/Little-ISMS-Helper/commit/310790b42b2ed5b0c9f855c6c98f03373dfb0abb))
* **privacy:** Kontaktdaten in Notfallplan, Schulung und Übung schützen (S39) ([#1287](https://github.com/moag1000/Little-ISMS-Helper/issues/1287)) ([d013835](https://github.com/moag1000/Little-ISMS-Helper/commit/d0138359498950c65e9db16d252fcdc5355fb4e0))
* **quickfix:** Update-Snapshots geschützt und befristet (S40) ([#1286](https://github.com/moag1000/Little-ISMS-Helper/issues/1286)) ([b5f5296](https://github.com/moag1000/Little-ISMS-Helper/commit/b5f52961d4dcd576993cf0302ba490ced7dd2b41))
* **restore:** Einstellungsschalter, Freigaben und Ketten am Rand schließen (S42) ([#1290](https://github.com/moag1000/Little-ISMS-Helper/issues/1290)) ([7e33e40](https://github.com/moag1000/Little-ISMS-Helper/commit/7e33e40db7c79614db55436bb071158cf5bac488))
* **tour:** Guided Tours zeigen wieder auf vorhandene Ziele ([#1260](https://github.com/moag1000/Little-ISMS-Helper/issues/1260)) ([63a330d](https://github.com/moag1000/Little-ISMS-Helper/commit/63a330d46013fcea157443ed90da32b5e9fff87b)), closes [#1211](https://github.com/moag1000/Little-ISMS-Helper/issues/1211)
* **ui:** fa-* classes without rule: remove dead modifiers, add rules for review tiles and SSO preset selection ([#1336](https://github.com/moag1000/Little-ISMS-Helper/issues/1336)) ([867e68e](https://github.com/moag1000/Little-ISMS-Helper/commit/867e68ea229c0f278c0b7c155d65dfbc8e1be67f))
* **ui:** fehlende fa-*-Varianten umstellen, Vertragstest für Klassen ohne CSS-Regel ([#1331](https://github.com/moag1000/Little-ISMS-Helper/issues/1331)) ([ea35393](https://github.com/moag1000/Little-ISMS-Helper/commit/ea35393acb28ac08f07c4035dae071cd5af5d832))
* **workflow:** start approval chains only on records of the acting organisation (S38) ([#1262](https://github.com/moag1000/Little-ISMS-Helper/issues/1262)) ([30b4397](https://github.com/moag1000/Little-ISMS-Helper/commit/30b43975f188c7a890ec1e719662238c787eaf4f))


### Performance

* **asset:** Asset-Detail ohne Abfrage je Anforderung ([#1350](https://github.com/moag1000/Little-ISMS-Helper/issues/1350)) ([af9d1a6](https://github.com/moag1000/Little-ISMS-Helper/commit/af9d1a6c168e0d0f6f590824e96b495a527b23ac))
* **inbox:** Mein Tag, Vorfallsliste, Dashboard ohne Abfrage je Datensatz ([#1345](https://github.com/moag1000/Little-ISMS-Helper/issues/1345)) ([f407245](https://github.com/moag1000/Little-ISMS-Helper/commit/f407245993c1a5af0128e7021034b88e7f014289))
* **list:** 39 Listen in SQL blättern, Gate-101-Baseline 80 → 39 ([#1289](https://github.com/moag1000/Little-ISMS-Helper/issues/1289)) ([4e29e77](https://github.com/moag1000/Little-ISMS-Helper/commit/4e29e774c5f177fc84a752a7ad69f80a5332f407))
* **list:** Berichte, Dashboards, BC-Listen in SQL, Gate-101-Baseline 39 → 25 ([#1297](https://github.com/moag1000/Little-ISMS-Helper/issues/1297)) ([eb07570](https://github.com/moag1000/Little-ISMS-Helper/commit/eb0757069f75749bc048a43dd7010d6ff2199841))
* **load:** Dashboard und Compliance gebündelt abfragen (W12 Teil 2) ([#1280](https://github.com/moag1000/Little-ISMS-Helper/issues/1280)) ([2b28cdc](https://github.com/moag1000/Little-ISMS-Helper/commit/2b28cdce3ca5636d78c18afbc4cd06d24942baf3))
* **my-day:** Last von Mein Tag und Scheduler senken (W12) ([#1278](https://github.com/moag1000/Little-ISMS-Helper/issues/1278)) ([a9796e8](https://github.com/moag1000/Little-ISMS-Helper/commit/a9796e84b8c26f91ef536d1909f8ff14e9e8515a))


### Changed

* **policy:** Normtabelle als einzige Quelle weiterer Normen ([#1352](https://github.com/moag1000/Little-ISMS-Helper/issues/1352)) ([8f23356](https://github.com/moag1000/Little-ISMS-Helper/commit/8f23356a31967f58d844bfad2d61cdcbef4451d9))


### Documentation

* .git-blame-ignore-revs für das PSR-12-Reformat (F1) ([#1324](https://github.com/moag1000/Little-ISMS-Helper/issues/1324)) ([ac382a9](https://github.com/moag1000/Little-ISMS-Helper/commit/ac382a918937459ef17305b65ece3b4fbf279cd3))
* **compliance:** BSI-Primärquellen (TR-02102-1, PQC, 300-1) und DORA-Meldeakte 2025/301, 2025/302 ([#1321](https://github.com/moag1000/Little-ISMS-Helper/issues/1321)) ([3c6374a](https://github.com/moag1000/Little-ISMS-Helper/commit/3c6374ab120a5e01057b56dc36ca14f410d1a772))
* **compliance:** DSGVO, BDSG, BSIG 2025, KRITISDachG, BSI-KritisV, CTPP-Liste ([#1333](https://github.com/moag1000/Little-ISMS-Helper/issues/1333)) ([06601d2](https://github.com/moag1000/Little-ISMS-Helper/commit/06601d244fab9252d5fa66271eb13476764113a9))
* **compliance:** Primärtexte DORA (inkl. RTS/ITS) und NIS-2 als PDF ([#1317](https://github.com/moag1000/Little-ISMS-Helper/issues/1317)) ([7243bba](https://github.com/moag1000/Little-ISMS-Helper/commit/7243bba3eae47757af0875b9c5b8352610813122))
* **skills:** 27005- und 27701-Gliederung an Verlagsvorschau belegt, 2018-Struktur und erfundene 27701-Kapitel markiert ([#1338](https://github.com/moag1000/Little-ISMS-Helper/issues/1338)) ([67c1952](https://github.com/moag1000/Little-ISMS-Helper/commit/67c1952aa13ee06063c1a3460bb6213ea9057683))
* **skills:** BDSG am Gesetzestext geprüft, DSGVO als ungeprüft markiert ([#1330](https://github.com/moag1000/Little-ISMS-Helper/issues/1330)) ([89bcd1a](https://github.com/moag1000/Little-ISMS-Helper/commit/89bcd1aea7d2b8a9a522963593154fc99be2fcf9))
* **skills:** DORA-Rechtsakte korrigiert, Abgrenzung, Grundschutz++/PQC, UX-Erkenntnisse ([#1298](https://github.com/moag1000/Little-ISMS-Helper/issues/1298)) ([62f5221](https://github.com/moag1000/Little-ISMS-Helper/commit/62f5221a88c4fd525312c628518fdfc889bd9d50))
* **skills:** DSGVO, BSIG, KRITIS-Dachgesetz, BSI-KritisV und CTPP-Liste am Text belegt, Fehler korrigiert ([#1343](https://github.com/moag1000/Little-ISMS-Helper/issues/1343)) ([95a8528](https://github.com/moag1000/Little-ISMS-Helper/commit/95a85288e95c259a5af6891e1b365508fc95f0a3))
* **skills:** erfundene und falsche ISO-/DORA-Teile löschen statt markieren ([#1341](https://github.com/moag1000/Little-ISMS-Helper/issues/1341)) ([e0a307f](https://github.com/moag1000/Little-ISMS-Helper/commit/e0a307fa7f005c38bbb3fbeca780514e7b81cc26))
* **skills:** Inventur gegen Primärtexte, BSI-PDFs und Code ([#1325](https://github.com/moag1000/Little-ISMS-Helper/issues/1325)) ([8bb9bfc](https://github.com/moag1000/Little-ISMS-Helper/commit/8bb9bfc2baf5e49e3e1b0204a4c33c6e502bb45c))
* **skills:** NIS-2- und DORA-Artikelangaben der Skills am Originaltext geprüft und korrigiert ([#1320](https://github.com/moag1000/Little-ISMS-Helper/issues/1320)) ([3d61bc5](https://github.com/moag1000/Little-ISMS-Helper/commit/3d61bc50cf481f6508f82691ce8b9a479d4c61fb))
* **skills:** Skills auf belegten Stand (BSI, KRITIS, PQC, DORA, Entity-Angaben) ([#1314](https://github.com/moag1000/Little-ISMS-Helper/issues/1314)) ([63fbbbb](https://github.com/moag1000/Little-ISMS-Helper/commit/63fbbbb97048be02fb7e76ca1d3ae2dee24ff63c))
* **skills:** UX-Skill um Erkenntnisse aus anderen Projekten ergänzen ([#1326](https://github.com/moag1000/Little-ISMS-Helper/issues/1326)) ([2deca18](https://github.com/moag1000/Little-ISMS-Helper/commit/2deca18d97a1bbaeaaee8716dd594ac0f2f9aaf1))
* **skills:** W15-Punkte im UX-Skill am Code bestätigt ([#1306](https://github.com/moag1000/Little-ISMS-Helper/issues/1306)) ([c5cea33](https://github.com/moag1000/Little-ISMS-Helper/commit/c5cea33013c23337330a391ca750454dbe9814cf))

## [4.1.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v4.0.0...v4.1.0) (2026-11-21)


### Added

* **a11y:** W11 – Barrierefreiheit der Kernseiten, Gate 103 ([#1215](https://github.com/moag1000/Little-ISMS-Helper/issues/1215)) ([30e7321](https://github.com/moag1000/Little-ISMS-Helper/commit/30e7321608baa5c2c9d3ecc0cb8952ec1f285c2f))
* **gates:** T4 – Gate-Mutationen rot, Gates 94/97/85 als PHPStan-Regeln, Router-Sweeps ([#1226](https://github.com/moag1000/Little-ISMS-Helper/issues/1226)) ([69b7447](https://github.com/moag1000/Little-ISMS-Helper/commit/69b744756ebd792e468c5b4224072c9a6e239993))
* **i18n:** Nachweise zweisprachig — PDFs, Jobs und geplante Berichte in der Sprache des Lesers (W10, Gate 102) ([#1217](https://github.com/moag1000/Little-ISMS-Helper/issues/1217)) ([42024b9](https://github.com/moag1000/Little-ISMS-Helper/commit/42024b9a3ad4b642c3f483f5274937b8c5290dc6))
* **mcp:** Prozesse, VVT, Dokumente, Statuswechsel-Vorschlag, Feldschema, Zeitzonen-Fix ([#1205](https://github.com/moag1000/Little-ISMS-Helper/issues/1205), [#1207](https://github.com/moag1000/Little-ISMS-Helper/issues/1207)) ([#1238](https://github.com/moag1000/Little-ISMS-Helper/issues/1238)) ([db5dc8d](https://github.com/moag1000/Little-ISMS-Helper/commit/db5dc8dabbedc8851f05ca43b21c300e0dad9d4f))
* **modules:** S35 – Modulgrenzen konsistent (Gate 106) ([#1229](https://github.com/moag1000/Little-ISMS-Helper/issues/1229)) ([c02fbc5](https://github.com/moag1000/Little-ISMS-Helper/commit/c02fbc55aa48433dd52bf8e43857c7ffe8660330))
* **perf:** S31 Listen, Audit-Log und Compliance-Exporte in SQL (Teil 2) ([#1224](https://github.com/moag1000/Little-ISMS-Helper/issues/1224)) ([bb64b9a](https://github.com/moag1000/Little-ISMS-Helper/commit/bb64b9a9b9e92c84b113edb3f58ed5c70ab56854))
* **perf:** S31 Obergrenzen für Abfragen und Fristen in SQL (Teil 1) ([#1221](https://github.com/moag1000/Little-ISMS-Helper/issues/1221)) ([8341346](https://github.com/moag1000/Little-ISMS-Helper/commit/8341346c74af0e1985011264627303c9aac15c64))
* **quick-fix:** Update-Schritte nach Deploy automatisch ausführen ([#1231](https://github.com/moag1000/Little-ISMS-Helper/issues/1231)) ([6bbd0a0](https://github.com/moag1000/Little-ISMS-Helper/commit/6bbd0a0c6f658c0caf70bba4945a8237a5c9bfa5))
* **register:** Kryptoinventar und Kryptoagilität (A.8.24) ([#1237](https://github.com/moag1000/Little-ISMS-Helper/issues/1237)) ([d25098c](https://github.com/moag1000/Little-ISMS-Helper/commit/d25098c0d1ece1083fc937d1f153070577979606))


### Fixed

* **a11y:** W11 – axe-Restbefunde auf den Kernseiten ([#1223](https://github.com/moag1000/Little-ISMS-Helper/issues/1223)) ([8adb814](https://github.com/moag1000/Little-ISMS-Helper/commit/8adb814dcebab5a06459665c64305cc9e83ccc3a))
* **approvals:** S34 – Freigaben an ihre Schranke binden (Gate 105) ([#1228](https://github.com/moag1000/Little-ISMS-Helper/issues/1228)) ([73b3ee2](https://github.com/moag1000/Little-ISMS-Helper/commit/73b3ee2c298772797a0d2ef32b7de49cab489dee))
* **audit-log:** HMAC-Kette je Organisation prüfbar, Prüfung als Job (B3) ([#1220](https://github.com/moag1000/Little-ISMS-Helper/issues/1220)) ([7bf77a0](https://github.com/moag1000/Little-ISMS-Helper/commit/7bf77a091b2a1bebc04a256d14d5e6da5421bd28))
* **deletion:** S29 – Nachweise werden archiviert statt gelöscht, Aufbewahrungsminima, Löschvertrag ([#1219](https://github.com/moag1000/Little-ISMS-Helper/issues/1219)) ([8f32cac](https://github.com/moag1000/Little-ISMS-Helper/commit/8f32cacf3936c3998aba84464050bc08879feec0))
* **reports:** S32 – Berichte, Exporte, Benachrichtigungen und Feed folgen Modul, Rolle und Organisation ([#1216](https://github.com/moag1000/Little-ISMS-Helper/issues/1216)) ([c82036d](https://github.com/moag1000/Little-ISMS-Helper/commit/c82036ddc5af2c12ab12877f223b44645c09617f))
* **roles:** S28 – Rollenlinie nachziehen ([#1225](https://github.com/moag1000/Little-ISMS-Helper/issues/1225)) ([1e7c279](https://github.com/moag1000/Little-ISMS-Helper/commit/1e7c279b2c6caff41573d0d0ab146b99e0d97394))
* **security:** S26 – Organisations-Restore ändert keine Nachweise ([#1212](https://github.com/moag1000/Little-ISMS-Helper/issues/1212)) ([47990cd](https://github.com/moag1000/Little-ISMS-Helper/commit/47990cd885315752c1763e720efe371f2057a02c))
* **security:** S33 – Quick-Fix nur mit Super-Admin/Token, Datenschutz-Lesezugriff per Voter (Gate 104) ([#1230](https://github.com/moag1000/Little-ISMS-Helper/issues/1230)) ([baf85dd](https://github.com/moag1000/Little-ISMS-Helper/commit/baf85dd97a87eb002a50a6b1249c2328b53cd7f2))
* **suggestions:** S30 – Vorschlags-Queue nur für Berechtigte, Annahme mit dem Recht des UI-Schreibwegs ([#1218](https://github.com/moag1000/Little-ISMS-Helper/issues/1218)) ([3bee19f](https://github.com/moag1000/Little-ISMS-Helper/commit/3bee19f96dc24a57634661e233cd671466b16fdb))


### Documentation

* **skills:** add norm-abdeckung-bewerten skill ([#1227](https://github.com/moag1000/Little-ISMS-Helper/issues/1227)) ([4b1c129](https://github.com/moag1000/Little-ISMS-Helper/commit/4b1c1298954b8a357265c1232a0f3bdc9ab677c9))

## [4.0.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.16.1...v4.0.0) (2026-11-09)


### ⚠ BREAKING CHANGES

* **owner:** REST-API schreibt die alten Textfelder nicht mehr; Datensaetze werden ueber die User/Person-Referenzen gepflegt. Migrationen via /quick-fix.

### Added

* **api:** S24 REST/MCP data minimisation and pagination ([#1197](https://github.com/moag1000/Little-ISMS-Helper/issues/1197)) ([9dfab9a](https://github.com/moag1000/Little-ISMS-Helper/commit/9dfab9a9f406e34def088f7f55392feb92b9c2f8))
* **audit:** Checkliste aus dem Scope, Audit-Urteil wirkt auf Erfüllung und Controls (P4) ([#1144](https://github.com/moag1000/Little-ISMS-Helper/issues/1144)) ([c8ed12e](https://github.com/moag1000/Little-ISMS-Helper/commit/c8ed12e91d92f66725b6ae51e6592491133f8a56))
* **bsi:** close the 246 open Kompendium→Grundschutz++ pairs, import updates from the mapping hub ([#1120](https://github.com/moag1000/Little-ISMS-Helper/issues/1120)) ([cd77580](https://github.com/moag1000/Little-ISMS-Helper/commit/cd77580e938e365cdee85e52e7c26b7535f2573c))
* **bsi:** Kompendium→Grundschutz++ mapping 28 % → 61 %, coverage in Mapping-Hub and KPI ([#1117](https://github.com/moag1000/Little-ISMS-Helper/issues/1117)) ([024f317](https://github.com/moag1000/Little-ISMS-Helper/commit/024f317c180528ba6184cc11eb7ef1c02b9b3793))
* **compliance:** BSI Grundschutz++ (BSI-Standard 300-1) and robust mapping import ([#1075](https://github.com/moag1000/Little-ISMS-Helper/issues/1075)) ([1355f64](https://github.com/moag1000/Little-ISMS-Helper/commit/1355f64e74b4c0cc4f420732fa8544389730590c))
* **compliance:** Erfüllung als Regel über Daten (Paket 3, Teil 1) ([#1129](https://github.com/moag1000/Little-ISMS-Helper/issues/1129)) ([f3746fc](https://github.com/moag1000/Little-ISMS-Helper/commit/f3746fcb457aa1464c755a1b7fcebeadcc645844))
* **compliance:** Erfüllung aus Datensätzen und Nachweise je Anforderung (Paket 3, Teil 2) ([#1137](https://github.com/moag1000/Little-ISMS-Helper/issues/1137)) ([d5729a3](https://github.com/moag1000/Little-ISMS-Helper/commit/d5729a30f4c9ca7d3968e3735ffb96fbb885a98e))
* **compliance:** Grundschutz++ compliance wizard and policy templates ([#1092](https://github.com/moag1000/Little-ISMS-Helper/issues/1092)) ([c181704](https://github.com/moag1000/Little-ISMS-Helper/commit/c1817040bfe62987e05c3ebda258e668cdad438e))
* **compliance:** Register, Leitungsentscheidungen, Schulungen und Meldungen speisen die Erfüllung (P1) ([#1141](https://github.com/moag1000/Little-ISMS-Helper/issues/1141)) ([3a95ac8](https://github.com/moag1000/Little-ISMS-Helper/commit/3a95ac8ef524ac1832120a7479c052318b6aac63))
* **data-repair:** Freitext-Verantwortliche — admin page resolves legacy owner texts ([#1123](https://github.com/moag1000/Little-ISMS-Helper/issues/1123)) ([8e20f79](https://github.com/moag1000/Little-ISMS-Helper/commit/8e20f7965fde83247ac1b3a8a134e2e3833613b7))
* **deadlines:** Fristtypen als Konfiguration statt Einzelklassen ([#1155](https://github.com/moag1000/Little-ISMS-Helper/issues/1155)) ([f4dc299](https://github.com/moag1000/Little-ISMS-Helper/commit/f4dc2996f7a4027a9d8d6ae5ff3faee8e5f2ff87))
* **deadlines:** jede Pflicht mit Datum erreicht jemanden (Fix-Paket P2) ([#1140](https://github.com/moag1000/Little-ISMS-Helper/issues/1140)) ([27aef0d](https://github.com/moag1000/Little-ISMS-Helper/commit/27aef0def4c62e5b6562eaacc96044acef7d4709))
* **deadline:** Zuständigkeits-Resolver und Fristenquelle als gemeinsame Schnittstelle (Paket 2, Teil 1) ([#1128](https://github.com/moag1000/Little-ISMS-Helper/issues/1128)) ([35193eb](https://github.com/moag1000/Little-ISMS-Helper/commit/35193eb61d011e2cac65da5115ad89b78aab962d))
* **duties:** Pflichtenkalender für wiederkehrende Normpflichten ohne Datum, Intervalle in Monaten (Paket 6) ([#1139](https://github.com/moag1000/Little-ISMS-Helper/issues/1139)) ([414135d](https://github.com/moag1000/Little-ISMS-Helper/commit/414135df32a7b06b52f85141c4b33213e7c0942a))
* **governance:** Leitungsentscheidungen und Maßnahmen der Managementbewertung (Paket 7 + 8) ([#1132](https://github.com/moag1000/Little-ISMS-Helper/issues/1132)) ([8de1521](https://github.com/moag1000/Little-ISMS-Helper/commit/8de15210f6fce33ce22c84b6f942ba798586d7b3))
* **group-report:** Organisationsvergleich with Excel/PDF export, holding-wide reads fixed ([#1112](https://github.com/moag1000/Little-ISMS-Helper/issues/1112)) ([18dc481](https://github.com/moag1000/Little-ISMS-Helper/commit/18dc481c91bd3358262bc2fcaafc52fa87b5e38b))
* **import:** W9 – TLPT-Nachweis in 36 Monaten, TISAX-Katalog nur lesend, 4-Augen im Compliance-Import ([#1199](https://github.com/moag1000/Little-ISMS-Helper/issues/1199)) ([67a9b40](https://github.com/moag1000/Little-ISMS-Helper/commit/67a9b40054f7338dc0743299cc96de01adafb1eb))
* **incident:** ein Planer für Meldepflichten (NIS-2, DORA, DSGVO), Vorprüfung „erheblich“, Als gemeldet markieren (Paket 4) ([#1135](https://github.com/moag1000/Little-ISMS-Helper/issues/1135)) ([25b1237](https://github.com/moag1000/Little-ISMS-Helper/commit/25b1237bbeb06ebdacac7a57a6e79d705a3c86ab))
* **kpi:** one KPI catalog with tenant thresholds and euro KPIs (UI wave D) ([#1097](https://github.com/moag1000/Little-ISMS-Helper/issues/1097)) ([8a9e324](https://github.com/moag1000/Little-ISMS-Helper/commit/8a9e3249bdef22ff47503b210567910e6926f240))
* **lists:** all list pages on the list skeleton, workflow pill in rows ([#1113](https://github.com/moag1000/Little-ISMS-Helper/issues/1113)) ([b17c135](https://github.com/moag1000/Little-ISMS-Helper/commit/b17c135b90c4b29de1da74954671a8c7637157f0))
* **lists:** one list skeleton with search, pager and summary chips ([#1096](https://github.com/moag1000/Little-ISMS-Helper/issues/1096)) ([dd958bb](https://github.com/moag1000/Little-ISMS-Helper/commit/dd958bbf97095980bc10ab6e3472d27f89d8cedd))
* **locations:** location map with offline geocoding and site posture ([#1091](https://github.com/moag1000/Little-ISMS-Helper/issues/1091)) ([1df8006](https://github.com/moag1000/Little-ISMS-Helper/commit/1df80066a897fb8212eed27179369e4fc4708540))
* **locations:** Standortkarte PR 2 – Steuerung (KPIs, Vergleich, Hebel, Sammelaktionen, Export) ([#1099](https://github.com/moag1000/Little-ISMS-Helper/issues/1099)) ([1c8acf8](https://github.com/moag1000/Little-ISMS-Helper/commit/1c8acf884c995022b00ccb12b45d8e42a8cfb123))
* **locations:** Standortkarte PR 3 – Ebenen Notfall/Audit/Drittland, Lieferkette, Konzernsicht, Ereignis-Modus, Kartenbild im PDF ([#1115](https://github.com/moag1000/Little-ISMS-Helper/issues/1115)) ([04a736e](https://github.com/moag1000/Little-ISMS-Helper/commit/04a736e358b78c52ec0b8f25031ccdf6ccda67a3))
* **mcp:** KI-Assistent anbinden — MCP-Server unter /mcp mit Lese-Tools und Entwürfen über die Vorschlags-Queue ([#1149](https://github.com/moag1000/Little-ISMS-Helper/issues/1149)) ([9badf1a](https://github.com/moag1000/Little-ISMS-Helper/commit/9badf1abfba09d95b4934eb3a1f337678cbbed37))
* **mcp:** KI-Assistent schreibt direkt — save_record über die API-Operationen ([#1154](https://github.com/moag1000/Little-ISMS-Helper/issues/1154)) ([2043f5c](https://github.com/moag1000/Little-ISMS-Helper/commit/2043f5c5eabffee8697a5213e2d9fed301c70c92))
* **my-day:** one inbox — decide approvals in place, land risk owners on My Day ([#1093](https://github.com/moag1000/Little-ISMS-Helper/issues/1093)) ([116db6f](https://github.com/moag1000/Little-ISMS-Helper/commit/116db6f0e7a18fe38452c76daeceada2b765e286))
* **nav:** one menu entry per page — remove duplicates, fix empty flyouts ([#1095](https://github.com/moag1000/Little-ISMS-Helper/issues/1095)) ([4aa3411](https://github.com/moag1000/Little-ISMS-Helper/commit/4aa3411c5366ab82e1b117ee380e9d1ca385d887))
* **nis2:** NIS-2-Feinschliff – Einstufung, Leitungsschulung, Zwischenbericht, Schwellen, Fragebogen, RTO aus BIA, DORA-Export (P7) ([#1153](https://github.com/moag1000/Little-ISMS-Helper/issues/1153)) ([e85205c](https://github.com/moag1000/Little-ISMS-Helper/commit/e85205c64e7258af6c027dbbebf3867299b25f78))
* **norm:** letzte Norm-Restlücken N1–N4 – Klauseln aus Daten, Verbesserungsregister, KI-Entwürfe ([#1158](https://github.com/moag1000/Little-ISMS-Helper/issues/1158)) ([c2ffa5d](https://github.com/moag1000/Little-ISMS-Helper/commit/c2ffa5d8ff2940e60414fdb4854f055ab96f30e6))
* **norm:** W2 Norm-Rest – NIS-2 Art. 23 speist Erfüllung, Fristen ohne Empfänger, 6.3, TIA-Wiedervorlage, NIS-2-Registrierungsänderung ([#1166](https://github.com/moag1000/Little-ISMS-Helper/issues/1166)) ([e1cc5bd](https://github.com/moag1000/Little-ISMS-Helper/commit/e1cc5bd472cca2edf3da8b71db1e233416379e09))
* **norm:** W5 – Erfüllungs-Review als Frist, A.5.23/A.8.16, NIS-2 MFA, Leitungspflichten ohne Admin-Fallback ([#1175](https://github.com/moag1000/Little-ISMS-Helper/issues/1175)) ([fd58ad5](https://github.com/moag1000/Little-ISMS-Helper/commit/fd58ad50f2a2ad4c850881a5964ecbc44d45c4b4))
* **objectives:** Messung je Ziel, Fortschritt aus der Kennzahl, Scope in Zahlen (Fix-Paket P8a) ([#1145](https://github.com/moag1000/Little-ISMS-Helper/issues/1145)) ([3e38724](https://github.com/moag1000/Little-ISMS-Helper/commit/3e387247c3147908865a61e032f1e64170ab1f48))
* **one-list:** Eine Liste statt zwei – Maßnahmen, Vorfall-Risiken, Änderungsfreigabe, AVV, Unterauftragnehmer (P5) ([#1146](https://github.com/moag1000/Little-ISMS-Helper/issues/1146)) ([c3953c2](https://github.com/moag1000/Little-ISMS-Helper/commit/c3953c2105d73938182234dd5ece388e844b3417))
* **owner:** Freitext-Verantwortliche durch Benutzer/Personen ersetzen ([#1148](https://github.com/moag1000/Little-ISMS-Helper/issues/1148)) ([ffa442c](https://github.com/moag1000/Little-ISMS-Helper/commit/ffa442c5e85aebbde0c4981a7148ab4827f0822e))
* **persona:** ein Persona-Resolver für Landing, Dashboards, Tour und Downloads ([#1125](https://github.com/moag1000/Little-ISMS-Helper/issues/1125)) ([1f1ee80](https://github.com/moag1000/Little-ISMS-Helper/commit/1f1ee80c40277a7fe87de7578fdd6bbcd044572d))
* **persona:** Rechte, Menü, Dashboards und Touren je Persona (Fix-Paket P3) ([#1142](https://github.com/moag1000/Little-ISMS-Helper/issues/1142)) ([4c15278](https://github.com/moag1000/Little-ISMS-Helper/commit/4c152786e889d6f7de1af3628be61f62e69549d0))
* **privacy:** log who opens a data breach or data subject request ([#1102](https://github.com/moag1000/Little-ISMS-Helper/issues/1102)) ([ce8a229](https://github.com/moag1000/Little-ISMS-Helper/commit/ce8a229c9a99efbddc9a8a586de1a5802f087ece))
* **register:** Register der Norm – ein Mechanismus für ISO 27001 4.1–7.4 und NIS-2 (Paket 9) ([#1130](https://github.com/moag1000/Little-ISMS-Helper/issues/1130)) ([15515a0](https://github.com/moag1000/Little-ISMS-Helper/commit/15515a0d9a53bc218dc3699a17029784523e5f62))
* **register:** Register-Vorschläge in der Vorschlags-Queue (Paket 9 + 5) ([#1138](https://github.com/moag1000/Little-ISMS-Helper/issues/1138)) ([ea90943](https://github.com/moag1000/Little-ISMS-Helper/commit/ea9094377003fb63cc172e89a0b9f6472ffe82c0))
* **reminders:** Mein Tag nur aus Fristenquellen, ein Erinnerungsweg mit Sammelmail, Freigabe durch Verantwortliche (Paket 2, Teil 2) ([#1133](https://github.com/moag1000/Little-ISMS-Helper/issues/1133)) ([8f58f50](https://github.com/moag1000/Little-ISMS-Helper/commit/8f58f50bc53a8fae38765728e2edf16314021c4b))
* **responsibility:** handeln, wo erinnert wird (W1) ([#1167](https://github.com/moag1000/Little-ISMS-Helper/issues/1167)) ([d38137d](https://github.com/moag1000/Little-ISMS-Helper/commit/d38137de3eed983242a14a5f75e084fc9cfb3447))
* **review:** bulk action "Review bestätigen" for risks, controls, documents and suppliers ([#1110](https://github.com/moag1000/Little-ISMS-Helper/issues/1110)) ([c3a48d6](https://github.com/moag1000/Little-ISMS-Helper/commit/c3a48d6fa34e8e557f6c6bea0cd76eaa0a7ef327))
* **risk:** Risikoskala je Organisation – Stufengrenzen und Stufenbedeutung, gebilligt als Risikokriterien (P8b) ([#1156](https://github.com/moag1000/Little-ISMS-Helper/issues/1156)) ([e1f6f77](https://github.com/moag1000/Little-ISMS-Helper/commit/e1f6f77226ffdd24ff9d9dee008dae6dd5b8f2ef))
* **security:** S22 – Schreibregeln an der Entität gelten auf jedem Schreibweg (Gate 96) ([#1204](https://github.com/moag1000/Little-ISMS-Helper/issues/1204)) ([6ee848b](https://github.com/moag1000/Little-ISMS-Helper/commit/6ee848b93d9782043110137aa6b2fd7dcd50bf4a))
* **suggestions:** „Entwurf vorschlagen“ am Datensatz und KI-Entwürfe für Meldungen, Antworten und Berichte (P6) ([#1143](https://github.com/moag1000/Little-ISMS-Helper/issues/1143)) ([58d1b6c](https://github.com/moag1000/Little-ISMS-Helper/commit/58d1b6c736188c522361d0da97d2962ed9b86baa))
* **suggestions:** eine Vorschlags-Queue für Ableitungen, Vererbung, Importe und KI (Paket 5) ([#1131](https://github.com/moag1000/Little-ISMS-Helper/issues/1131)) ([1571dc8](https://github.com/moag1000/Little-ISMS-Helper/commit/1571dc8ed43145507a604835d328213073f90e9b))
* **suggestions:** Vorschläge als Fristenquelle, Zuständigkeit über den ResponsibilityResolver (Paket 5, Teil 2) ([#1134](https://github.com/moag1000/Little-ISMS-Helper/issues/1134)) ([4ab13b9](https://github.com/moag1000/Little-ISMS-Helper/commit/4ab13b9dc903519c4c20430660a3bedb25e92ba8))
* **ui:** every detail page on the detail skeleton (UI wave E, part 2) ([#1106](https://github.com/moag1000/Little-ISMS-Helper/issues/1106)) ([2292b33](https://github.com/moag1000/Little-ISMS-Helper/commit/2292b3323a5205c26b32fb3201d0856412d5c9be))
* **ui:** Konsistenz-Sweep — ein Datumsfilter, „—“ als Leerwert, eine Schweregrad-Farbskala, Suche zweisprachig ([#1122](https://github.com/moag1000/Little-ISMS-Helper/issues/1122)) ([28d6b4a](https://github.com/moag1000/Little-ISMS-Helper/commit/28d6b4afc952eb8b519e83b8661b638b5681c69a))
* **ui:** one detail-page skeleton with status band and evidence chain (UI wave E) ([#1098](https://github.com/moag1000/Little-ISMS-Helper/issues/1098)) ([b48c53d](https://github.com/moag1000/Little-ISMS-Helper/commit/b48c53d3bb24627735abee69f772d04a4fc841bf))
* **ui:** W7 – Status-Töne aus einer Tabelle, Gate-78-Baseline 110 → 3 ([#1196](https://github.com/moag1000/Little-ISMS-Helper/issues/1196)) ([8a2b579](https://github.com/moag1000/Little-ISMS-Helper/commit/8a2b57951cf6ae406f90de1daa0af18686bb286c))
* **ui:** wave F — forms open their core, unsaved-changes guard, context prefill, mapping hub tabs ([#1101](https://github.com/moag1000/Little-ISMS-Helper/issues/1101)) ([1b3d60f](https://github.com/moag1000/Little-ISMS-Helper/commit/1b3d60f3ac8c8629f079029dfe386f0eb8083041))
* **ui:** wave G — one search/command overlay, one date format, one status vocabulary ([#1108](https://github.com/moag1000/Little-ISMS-Helper/issues/1108)) ([fe78813](https://github.com/moag1000/Little-ISMS-Helper/commit/fe78813dfff1807b003fcd0ab05b55d5e216738a))
* **ui:** wave H — My Day and decision dialogs for phones ([#1105](https://github.com/moag1000/Little-ISMS-Helper/issues/1105)) ([898bae1](https://github.com/moag1000/Little-ISMS-Helper/commit/898bae121bf945d9549b99ca0dfd249272642df9))
* **w6:** TLPT page, reminded persons finish reviews, corporate structure audit log ([#1184](https://github.com/moag1000/Little-ISMS-Helper/issues/1184)) ([7a649e5](https://github.com/moag1000/Little-ISMS-Helper/commit/7a649e5a3f9d7e59f42c3c0b7709e324f945a4b3))


### Fixed

* **admin:** admin settings take effect or go, policy acknowledgements close (W8) ([#1200](https://github.com/moag1000/Little-ISMS-Helper/issues/1200)) ([767dc9e](https://github.com/moag1000/Little-ISMS-Helper/commit/767dc9e430f7559ef84614f23642a961f1af8259))
* **api:** replace deprecated ApiFilter with QueryParameter, SortDirection in OrderBy, separate rate limiters ([#1116](https://github.com/moag1000/Little-ISMS-Helper/issues/1116)) ([a0b9506](https://github.com/moag1000/Little-ISMS-Helper/commit/a0b950607b82718b368c715dc0126039b6d5ec80))
* **api:** REST und MCP mit den Rechten des Formulars, Aufbewahrung nur für Endzustände (S4+S5) ([#1160](https://github.com/moag1000/Little-ISMS-Helper/issues/1160)) ([10dbc39](https://github.com/moag1000/Little-ISMS-Helper/commit/10dbc39aa3905d7710701d7e7516afdacd923a2b))
* **api:** REST-API an Lifecycle, Prüferrollen und Serialisierungsgruppen angleichen ([#1147](https://github.com/moag1000/Little-ISMS-Helper/issues/1147)) ([feb7130](https://github.com/moag1000/Little-ISMS-Helper/commit/feb71303d14e12442b3a4d72abf4eb833a406bd6))
* app-wide sweep for five bug patterns ([#1094](https://github.com/moag1000/Little-ISMS-Helper/issues/1094)) ([988eac0](https://github.com/moag1000/Little-ISMS-Helper/commit/988eac096dfc600f8a7dc1f9d8cd7b46d6d55ecf))
* **backup:** B2 – ZIP-Sicherungen enthalten die Profilbilder ([#1203](https://github.com/moag1000/Little-ISMS-Helper/issues/1203)) ([3ce1d75](https://github.com/moag1000/Little-ISMS-Helper/commit/3ce1d7510ee0d8d8cb0f457fff18a43b3e46b108))
* **backup:** organisation backup keeps the organisation record and its settings ([#1104](https://github.com/moag1000/Little-ISMS-Helper/issues/1104)) ([e52ffbb](https://github.com/moag1000/Little-ISMS-Helper/commit/e52ffbb37c7b82f5cd5df6595dc2e6f1c62f7be4))
* Bug-Sweep 3 Teil 2 — listeners write after the flush, holding actions reach the subsidiaries ([#1121](https://github.com/moag1000/Little-ISMS-Helper/issues/1121)) ([6ccc421](https://github.com/moag1000/Little-ISMS-Helper/commit/6ccc42128ca644acb23cec0c3b1f82e4b687adbf))
* Bug-Sweep 4 Teil 1 — Controller und Templates ([#1124](https://github.com/moag1000/Little-ISMS-Helper/issues/1124)) ([39ede76](https://github.com/moag1000/Little-ISMS-Helper/commit/39ede76e5979c726e707f5107d06af43c7ddd649))
* Bug-Sweep 4 Teil 2 — Mandanten-Scope, globale Daten, Prüfer-Rollen schreibgeschützt ([#1127](https://github.com/moag1000/Little-ISMS-Helper/issues/1127)) ([2c433e7](https://github.com/moag1000/Little-ISMS-Helper/commit/2c433e77f296722af74901aca8986e90db3b168c))
* **compliance:** S18 – Reifegrad je Organisation statt an der globalen Anforderung ([#1180](https://github.com/moag1000/Little-ISMS-Helper/issues/1180)) ([14acc1c](https://github.com/moag1000/Little-ISMS-Helper/commit/14acc1c2847278a10b6151510940491cf0056eba))
* **dashboards:** Reste des entfernten Freigabe-Blocks entfernt (DSB, Compliance) ([#1169](https://github.com/moag1000/Little-ISMS-Helper/issues/1169)) ([88e3bb6](https://github.com/moag1000/Little-ISMS-Helper/commit/88e3bb6fb57ab5c8274fab05017c65f7be03f62f))
* **data-paths:** Sweep der Nicht-UI-Datenpfade – Restore, Exporte, Importe, Massenaktionen, Scheduler ([#1151](https://github.com/moag1000/Little-ISMS-Helper/issues/1151)) ([162dcf4](https://github.com/moag1000/Little-ISMS-Helper/commit/162dcf42e919df2bf024d4a6ced2c71c14ed3876))
* **deps:** Symfony 7.4.23 security release (14 advisories) ([dc628ae](https://github.com/moag1000/Little-ISMS-Helper/commit/dc628ae8b9d55211b5aad51d1c108bd16d8866b8))
* **global-data:** Globale Mappings schreibt bei mehreren Organisationen nur der Super-Admin, Quick-Fix lässt geteilte Zeilen in Ruhe (S3) ([#1161](https://github.com/moag1000/Little-ISMS-Helper/issues/1161)) ([7d0fc63](https://github.com/moag1000/Little-ISMS-Helper/commit/7d0fc6375ec97ee0fb071d7695214349b4f73f7f))
* **lifecycle:** Lifecycle-Rollen und Mandanten-Overrides nur verschärfen, Schritt-Overlays ehrlich (S15) ([#1187](https://github.com/moag1000/Little-ISMS-Helper/issues/1187)) ([e261197](https://github.com/moag1000/Little-ISMS-Helper/commit/e2611977cbaf9fa64fa36fcba9a6279cc95fe08b))
* **lifecycle:** S21 – LifecycleService prüft die Rollen jedes Statusschritts selbst ([#1201](https://github.com/moag1000/Little-ISMS-Helper/issues/1201)) ([c47175e](https://github.com/moag1000/Little-ISMS-Helper/commit/c47175ea4c9e1a7d7e5f6b89983b7531f825cd66))
* **migrations:** ObjectiveMeasurement läuft auf bestehenden Daten ([#1171](https://github.com/moag1000/Little-ISMS-Helper/issues/1171)) ([#1172](https://github.com/moag1000/Little-ISMS-Helper/issues/1172)) ([efb7abe](https://github.com/moag1000/Little-ISMS-Helper/commit/efb7abe7b8efbc8663cc75e4d7d4229f8f759b21))
* **nav:** iPhone-Navigation bedienbar — Menü, Kopfzeile, Untermenüs, Suche ([#1150](https://github.com/moag1000/Little-ISMS-Helper/issues/1150)) ([12c143b](https://github.com/moag1000/Little-ISMS-Helper/commit/12c143b6c20046353bbd7aa689ca245b81994f98))
* **norm-coverage:** stille Fehler aus der Normprüfung + Gates 82/83 (Paket 0) ([#1126](https://github.com/moag1000/Little-ISMS-Helper/issues/1126)) ([e042541](https://github.com/moag1000/Little-ISMS-Helper/commit/e0425418af1778988ed0f7298227f41c88578f38))
* **ops:** B2 – Docker behält Einstellungen und Bilder, Compose auf MariaDB, php-cs-fixer prüft wirklich ([#1195](https://github.com/moag1000/Little-ISMS-Helper/issues/1195)) ([6229d18](https://github.com/moag1000/Little-ISMS-Helper/commit/6229d185e0b6b0a0161bc31fe6ad7fe2424a2a9e))
* **privacy:** Erinnerung an Betroffenenanfrage folgt der Fristverlängerung ([#1163](https://github.com/moag1000/Little-ISMS-Helper/issues/1163)) ([5e6adde](https://github.com/moag1000/Little-ISMS-Helper/commit/5e6adde8af62f7dc7faba95dfa2d4b7650ff997b))
* remaining [#1059](https://github.com/moag1000/Little-ISMS-Helper/issues/1059) leftovers — tenant-scoped reports, import preview, SSO linking, orphan repair ([#1111](https://github.com/moag1000/Little-ISMS-Helper/issues/1111)) ([9d4d918](https://github.com/moag1000/Little-ISMS-Helper/commit/9d4d91879b0e884689596eec71425f9aabce65f1))
* **restore:** Organisations-Wiederherstellung übernimmt keine Instanzrechte, Zugangsdaten oder Nachweise (S2) ([#1159](https://github.com/moag1000/Little-ISMS-Helper/issues/1159)) ([ac99fda](https://github.com/moag1000/Little-ISMS-Helper/commit/ac99fda167a243b1c1d8693adbe0bba16f019cca))
* **risk:** Berichte, Exporte und Ereignisse nutzen die Skala der Organisation des Risikos ([#1162](https://github.com/moag1000/Little-ISMS-Helper/issues/1162)) ([e953782](https://github.com/moag1000/Little-ISMS-Helper/commit/e95378284c6405c00573a9b0ec4307f3890eced8))
* scheduler never fired, plus remaining bug-pattern sweep findings ([#1100](https://github.com/moag1000/Little-ISMS-Helper/issues/1100)) ([4776175](https://github.com/moag1000/Little-ISMS-Helper/commit/4776175f7f50bee7befd92358a57d027466d5839))
* **security:** API-Token nur auf /api und /mcp, keine Sitzung, deaktivierte Nutzer überall abgewiesen ([#1157](https://github.com/moag1000/Little-ISMS-Helper/issues/1157)) ([e3f13d6](https://github.com/moag1000/Little-ISMS-Helper/commit/e3f13d6e60eaf35fc6addc0f9438ad9a40cd9608))
* **security:** Bug-Sweep 3 — login throttling, trusted proxies, read-only auditor, formula injection, backup filenames ([#1119](https://github.com/moag1000/Little-ISMS-Helper/issues/1119)) ([09f156d](https://github.com/moag1000/Little-ISMS-Helper/commit/09f156de4d9212ed9049afd22305278f87268459))
* **security:** Nicht-UI-Rest W3 – SSRF, Mails, Rollen, Löschen, Nachweise, Quick-Fix ([#1170](https://github.com/moag1000/Little-ISMS-Helper/issues/1170)) ([ea0729b](https://github.com/moag1000/Little-ISMS-Helper/commit/ea0729b6b7f5139c87b2954b66f2054d45f7882e))
* **security:** S10 Ausgabe-Escaping – Komponenten, DOCX, Benachrichtigungen, Gate 92 ([#1176](https://github.com/moag1000/Little-ISMS-Helper/issues/1176)) ([d3bced1](https://github.com/moag1000/Little-ISMS-Helper/commit/d3bced1ef35e9d93d67f3daaba35bde7cc6bce5f))
* **security:** S11 – Nicht-UI-Rest 2: Web-Push, Tabellen-Upload, Kommentare, Report-Widgets, TIA, Control-Status, Backups ([#1174](https://github.com/moag1000/Little-ISMS-Helper/issues/1174)) ([dc23719](https://github.com/moag1000/Little-ISMS-Helper/commit/dc2371924488af3babb6a1adb4d7e40cd11ea730))
* **security:** S12 – Freigabe-Nachweise schreibt der Schritt, nicht das Formular ([#1183](https://github.com/moag1000/Little-ISMS-Helper/issues/1183)) ([518bea5](https://github.com/moag1000/Little-ISMS-Helper/commit/518bea5c6fb136589fe19386eadf7392d18f387b))
* **security:** S13 – Org-Admins ohne Instanzrechte, geteilter Katalog nur für Super-Admin ([#1186](https://github.com/moag1000/Little-ISMS-Helper/issues/1186)) ([b50cdf7](https://github.com/moag1000/Little-ISMS-Helper/commit/b50cdf792422c9da288dc9f738cc866466ac6ecf))
* **security:** S14 – Rollenvergabe nur bis zur eigenen Rolle, Holding-Konten geschützt ([#1185](https://github.com/moag1000/Little-ISMS-Helper/issues/1185)) ([0bdcc69](https://github.com/moag1000/Little-ISMS-Helper/commit/0bdcc69f8fb289de7e5eb263d9fa8adfe105082b))
* **security:** S16 – Browser-Cache nach Logout, Mail-Links aus DEFAULT_URI, Mail-Queue im Docker-Image ([#1181](https://github.com/moag1000/Little-ISMS-Helper/issues/1181)) ([a036542](https://github.com/moag1000/Little-ISMS-Helper/commit/a0365428602b49a4f282f2b3866c19fb49ba6b37))
* **security:** S19 – gespeicherte Dateipfade nur über StoredFilePath, Restore übernimmt keine präparierten Pfade, Setup bleibt nach Kontoanlage zu ([#1193](https://github.com/moag1000/Little-ISMS-Helper/issues/1193)) ([323d1c2](https://github.com/moag1000/Little-ISMS-Helper/commit/323d1c2a6390c7f01ca57b8b62825dc4a54fca2f))
* **security:** S20 – niemand macht sich selbst verantwortlich, Audit-Urteile nur vom Auditteam ([#1194](https://github.com/moag1000/Little-ISMS-Helper/issues/1194)) ([6175692](https://github.com/moag1000/Little-ISMS-Helper/commit/617569245bc7083fc82cbde93cd876dc041e9e9a))
* **security:** S23 – keine Organisation bleibt im Worker hängen, Instanz-Backup vollständig ([#1198](https://github.com/moag1000/Little-ISMS-Helper/issues/1198)) ([033d430](https://github.com/moag1000/Little-ISMS-Helper/commit/033d430938153f7f0652e8a5d8c21f659a344ffe))
* **security:** S25 – öffentliche Wege inventarisiert, PDF-Sandbox, Rate-Limits, SSO-Callback aus DEFAULT_URI ([#1202](https://github.com/moag1000/Little-ISMS-Helper/issues/1202)) ([63c3fe7](https://github.com/moag1000/Little-ISMS-Helper/commit/63c3fe7694c1524bc9e0e556258efefd88cf15bf))
* **security:** S27 – Freigaben nur durch Berechtigte, selbst bestätigt ([#1213](https://github.com/moag1000/Little-ISMS-Helper/issues/1213)) ([a4c11b7](https://github.com/moag1000/Little-ISMS-Helper/commit/a4c11b729c99b4b0f85e71be9dd6efc39a9de358))
* **security:** S8 – zweiter Faktor gilt pro Anmeldung und Person, keine MFA-Umgehung mehr ([#1173](https://github.com/moag1000/Little-ISMS-Helper/issues/1173)) ([1615f3d](https://github.com/moag1000/Little-ISMS-Helper/commit/1615f3dd8cbc619612e0bc08890ccb6d309c9ee2))
* **security:** S9 – SSO-Anmeldungen prüfen ihre Claims über eine Regel (SsoClaimPolicy) ([#1178](https://github.com/moag1000/Little-ISMS-Helper/issues/1178)) ([e6c4f4b](https://github.com/moag1000/Little-ISMS-Helper/commit/e6c4f4bf6ecb1cee60060e9defecef4b07b99782))
* **security:** Setup, Restore, Framework-Löschen und Nachweis-Uploads nur noch für Berechtigte (S7) ([#1165](https://github.com/moag1000/Little-ISMS-Helper/issues/1165)) ([4b9d98b](https://github.com/moag1000/Little-ISMS-Helper/commit/4b9d98bac558c23966c5b7667a47b9ca29905001))
* **sso:** let the tenant filter see a global identity provider ([#1103](https://github.com/moag1000/Little-ISMS-Helper/issues/1103)) ([51da195](https://github.com/moag1000/Little-ISMS-Helper/commit/51da19581b12066770323fbaabc51c1e473555cf))
* **tenancy:** records without a tenant, settings without effect, group policy modes ([#1090](https://github.com/moag1000/Little-ISMS-Helper/issues/1090)) ([5f97041](https://github.com/moag1000/Little-ISMS-Helper/commit/5f970414773142221e32dfd828e74d0a7c732d21))
* **ui:** ein Status-Vokabular, jedes Datumsformat über fa_*, Freigaben über decision_modal (W4) ([#1168](https://github.com/moag1000/Little-ISMS-Helper/issues/1168)) ([dc2a8f4](https://github.com/moag1000/Little-ISMS-Helper/commit/dc2a8f4da6c9a7bd50bc80b541236f1b5bed964c))
* **workflow:** regulatorische Freigabeschritte vom Loader lesbar machen (S17) ([#1182](https://github.com/moag1000/Little-ISMS-Helper/issues/1182)) ([17a1294](https://github.com/moag1000/Little-ISMS-Helper/commit/17a1294e78b47580b5d85309f3930a8d401e71a3))


### Changed

* **css:** drop unused CSS, merge five legacy stylesheets into app.css ([#1109](https://github.com/moag1000/Little-ISMS-Helper/issues/1109)) ([470677b](https://github.com/moag1000/Little-ISMS-Helper/commit/470677bb31c15aa3acdd504b0a7600be878d4a25))
* **orm:** SortDirection for all QueryBuilder sort directions, Gate 81 ([#1118](https://github.com/moag1000/Little-ISMS-Helper/issues/1118)) ([9c13b9e](https://github.com/moag1000/Little-ISMS-Helper/commit/9c13b9e5ebfd0d43f0afa9fa943c0e56929ed7ee))
* **suggestions:** Mein-Tag-Kopflink entfernt, Doku der Vorschlags-Queue eingecheckt (Paket 5, Teil 3) ([#1136](https://github.com/moag1000/Little-ISMS-Helper/issues/1136)) ([73ee972](https://github.com/moag1000/Little-ISMS-Helper/commit/73ee972b499a2035de478f6a63bb8b330a480c19))
* **ui:** Bootstrap-Reste auf Aurora umstellen, Gate 62 auf null ([#1107](https://github.com/moag1000/Little-ISMS-Helper/issues/1107)) ([a692bb1](https://github.com/moag1000/Little-ISMS-Helper/commit/a692bb1f83152e7a51523095388ef6928539dd2f))
* **ui:** merge duplicate Stimulus controllers, repair silent wirings, Gate 79 ([#1114](https://github.com/moag1000/Little-ISMS-Helper/issues/1114)) ([eccf4b5](https://github.com/moag1000/Little-ISMS-Helper/commit/eccf4b5357cce4503b205753474206a9e812279b))
* **ui:** Welle I de-clutter + De-Slop – tote UI, wirkungslose Settings, Copy-Regeln ([#1077](https://github.com/moag1000/Little-ISMS-Helper/issues/1077)) ([dc628ae](https://github.com/moag1000/Little-ISMS-Helper/commit/dc628ae8b9d55211b5aad51d1c108bd16d8866b8))


### Documentation

* Doku gegen den Stand geprüft – UPGRADE.md für Betreiber, veraltete Aussagen korrigiert ([#1179](https://github.com/moag1000/Little-ISMS-Helper/issues/1179)) ([5402cc6](https://github.com/moag1000/Little-ISMS-Helper/commit/5402cc67e069907fd57a5403c2a56f7809145225))

## [3.16.1](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.16.0...v3.16.1) (2026-11-01)


### Fixed

* **deps:** update symfony/mime for CVE-2026-45070 ([#1076](https://github.com/moag1000/Little-ISMS-Helper/issues/1076)) ([915397d](https://github.com/moag1000/Little-ISMS-Helper/commit/915397dfe97e485b407c55b35883fb3a1cd62303))

## [3.16.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.15.3...v3.16.0) (2026-10-23)


### Added

* **person-picker:** dual-state owner for 6 entities + tenant-scoped owner user picker ([#1062](https://github.com/moag1000/Little-ISMS-Helper/issues/1062)) ([0a0d62f](https://github.com/moag1000/Little-ISMS-Helper/commit/0a0d62f9f97a585e92ce300d04a077121960352d))


### Fixed

* DPIA auto-suggestion, tenant-safe EM recovery, atomic audited bulk delete, SLA retry ([#1059](https://github.com/moag1000/Little-ISMS-Helper/issues/1059)) ([#1068](https://github.com/moag1000/Little-ISMS-Helper/issues/1068)) ([5f61f93](https://github.com/moag1000/Little-ISMS-Helper/commit/5f61f9384e5ea990d11b2e45a1059e9fbc181bb9))
* four-eyes on automatic progression, tenant-scoped exports/KPIs, single status rules ([#1059](https://github.com/moag1000/Little-ISMS-Helper/issues/1059)) ([#1063](https://github.com/moag1000/Little-ISMS-Helper/issues/1063)) ([33168e8](https://github.com/moag1000/Little-ISMS-Helper/commit/33168e89cd4ec3f9f47edfcc3498357f9579f0af))
* KPI windows and tenant scope, risk review filters, person-picker import/clone/deputies ([#1059](https://github.com/moag1000/Little-ISMS-Helper/issues/1059)) ([#1066](https://github.com/moag1000/Little-ISMS-Helper/issues/1066)) ([2248fa3](https://github.com/moag1000/Little-ISMS-Helper/commit/2248fa3a4260d166ce88056efcc00dfa01d635ef))
* merge web-session stack ([#1036](https://github.com/moag1000/Little-ISMS-Helper/issues/1036), [#1039](https://github.com/moag1000/Little-ISMS-Helper/issues/1039)–[#1050](https://github.com/moag1000/Little-ISMS-Helper/issues/1050)) with review fixes ([742d887](https://github.com/moag1000/Little-ISMS-Helper/commit/742d8873ee6ba3733d4a7419f965adf5f6277412))
* **reminders:** build e-mail links without the HTTP request ([131c671](https://github.com/moag1000/Little-ISMS-Helper/commit/131c6710f1180e7ce5359c703dbd02d35fbc07ae))
* security report reads the generated file; log or justify every empty catch ([#1073](https://github.com/moag1000/Little-ISMS-Helper/issues/1073)) ([b6f9045](https://github.com/moag1000/Little-ISMS-Helper/commit/b6f9045195a6cf4750eb347a5347e8715b1542bd))
* **security:** SSO linking/enforcement hardening and operator fixes ([#1059](https://github.com/moag1000/Little-ISMS-Helper/issues/1059)) ([#1067](https://github.com/moag1000/Little-ISMS-Helper/issues/1067)) ([1319f5f](https://github.com/moag1000/Little-ISMS-Helper/commit/1319f5ffa2bd9ca97d3eba289914685756d0671f))
* **security:** tenant-scope every user picker and owner relation ([#1059](https://github.com/moag1000/Little-ISMS-Helper/issues/1059)) ([#1064](https://github.com/moag1000/Little-ISMS-Helper/issues/1064)) ([e13c4fc](https://github.com/moag1000/Little-ISMS-Helper/commit/e13c4fc2f54ac5829a32e2a534ec4812ddcbd769))


### Changed

* drop history-narrating comments, document swallowed exceptions ([#1071](https://github.com/moag1000/Little-ISMS-Helper/issues/1071)) ([0e62a75](https://github.com/moag1000/Little-ISMS-Helper/commit/0e62a757da54fb52eaf895c31db0df7714787c3e))
* **workflow:** remove deprecated WorkflowAutoProgressionService and unused BC aliases ([#1069](https://github.com/moag1000/Little-ISMS-Helper/issues/1069)) ([a74607c](https://github.com/moag1000/Little-ISMS-Helper/commit/a74607cff55d236062441e6340aba86be42eaa15))


### Documentation

* archive stale reports, drop drifting counts, stop tracking local history ([#1070](https://github.com/moag1000/Little-ISMS-Helper/issues/1070)) ([d0cfc9e](https://github.com/moag1000/Little-ISMS-Helper/commit/d0cfc9ee27c7cfd591ec1207229e969fd5dc1e06))

## [3.15.3](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.15.2...v3.15.3) (2026-10-19)


### Fixed

* **security:** scope tenant admins to their organisation tree (3.15.3) ([#1056](https://github.com/moag1000/Little-ISMS-Helper/issues/1056)) ([53d62af](https://github.com/moag1000/Little-ISMS-Helper/commit/53d62afdbb6e910c5e896ea529ed2546aca53307))

## [3.15.2](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.15.1...v3.15.2) (2026-10-11)


### Fixed

* **deps:** refresh dependencies on Symfony 7.4 LTS, fix API asset crash ([#1037](https://github.com/moag1000/Little-ISMS-Helper/issues/1037)) ([1c22a2b](https://github.com/moag1000/Little-ISMS-Helper/commit/1c22a2b1b25d0b30110ce8c2df320383b13cfe3c))

## [3.15.1](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.15.0...v3.15.1) (2026-08-31)


### Fixed

* **validation,tests:** NOT NULL constraints, and why 99 local tests "failed" ([#1032](https://github.com/moag1000/Little-ISMS-Helper/issues/1032)) ([6400ac4](https://github.com/moag1000/Little-ISMS-Helper/commit/6400ac43ca12d0b4ffce362bb4875fa7181427d6))

## [3.15.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.14.0...v3.15.0) (2026-08-23)


### Added

* **forms:** give the remaining 30 FormTypes an explicit section map ([#1029](https://github.com/moag1000/Little-ISMS-Helper/issues/1029)) ([b096621](https://github.com/moag1000/Little-ISMS-Helper/commit/b0966210edf7e3ebc65f807d0e1a55a60dcec555))
* **phpstan,test:** tenant-scope guard + pin the core relation chain ([#1027](https://github.com/moag1000/Little-ISMS-Helper/issues/1027)) ([59809c9](https://github.com/moag1000/Little-ISMS-Helper/commit/59809c9800dc1c61873591a52de3ae0fd890d21c))

## [3.14.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.13.0...v3.14.0) (2026-08-16)


### Added

* **design-system,tisax:** Alva v2, VDA-ISA 2027 catalogue, tenant-scoped modules ([#1021](https://github.com/moag1000/Little-ISMS-Helper/issues/1021)) ([450406f](https://github.com/moag1000/Little-ISMS-Helper/commit/450406ff8de1ad81666a52c74112c006bdcdad1d))


### Fixed

* **tenant,audit:** scope worker jobs, audit raw SQL, gate inert fixture keys ([#1026](https://github.com/moag1000/Little-ISMS-Helper/issues/1026)) ([7885fe9](https://github.com/moag1000/Little-ISMS-Helper/commit/7885fe951b1abc98beb8f6b28841aa678cd4934b))
* **tenant:** scope background reports to the active tenant ([#1023](https://github.com/moag1000/Little-ISMS-Helper/issues/1023)) ([8e5cfae](https://github.com/moag1000/Little-ISMS-Helper/commit/8e5cfae1f27f9425b4f8f0cc2f92b4c3bca28fa9))


### Documentation

* **skill:** correct repealed BaFin circulars and stale regulatory status ([#1025](https://github.com/moag1000/Little-ISMS-Helper/issues/1025)) ([ded04ce](https://github.com/moag1000/Little-ISMS-Helper/commit/ded04ce2ae11cc127b0acec89190dfc0784e4bd2))
* **skill:** teach the ISMS specialist TISAX / VDA-ISA 2027 ([#1024](https://github.com/moag1000/Little-ISMS-Helper/issues/1024)) ([6fc0261](https://github.com/moag1000/Little-ISMS-Helper/commit/6fc0261b6bcc2978641ed1a876ecffb9836d8b72))

## [3.13.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.12.0...v3.13.0) (2026-06-21)


### Added

* **compliance:** Compliance-Certificate object — bulk-fulfill controls from external certs (B1 core) ([#982](https://github.com/moag1000/Little-ISMS-Helper/issues/982)) ([9b552af](https://github.com/moag1000/Little-ISMS-Helper/commit/9b552af528e7c104ed4a989a9cc933cc52a3e804))
* **compliance:** Compliance-Certificate OCR — capability-gated cert-field pre-fill (B2) ([#984](https://github.com/moag1000/Little-ISMS-Helper/issues/984)) ([f988023](https://github.com/moag1000/Little-ISMS-Helper/commit/f988023b005679ff26aa1da7a920a7ca19cbd2ba))
* **compliance:** hover-title on control-ids in lists so non-experts see what they mean ([#972](https://github.com/moag1000/Little-ISMS-Helper/issues/972)) ([0f6f009](https://github.com/moag1000/Little-ISMS-Helper/commit/0f6f009307fc7a8ee81b7ffcc1f15f5678c66e60))
* **compliance:** Junior-Mapping-Profit — Reuse-Payoff für Nicht-Experten sichtbar+nutzbar ([#989](https://github.com/moag1000/Little-ISMS-Helper/issues/989)) ([8bca322](https://github.com/moag1000/Little-ISMS-Helper/commit/8bca322d06f605764ef4e1c9a0903def0db112a4))
* **compliance:** make framework loading manager-accessible + explain loading + fix i18n ([#973](https://github.com/moag1000/Little-ISMS-Helper/issues/973)) ([1203e03](https://github.com/moag1000/Little-ISMS-Helper/commit/1203e036c6db77ec3710499838d959fcdd577804))
* **compliance:** manager-accessible framework loading (non-admin route) ([#978](https://github.com/moag1000/Little-ISMS-Helper/issues/978)) ([57f10c1](https://github.com/moag1000/Little-ISMS-Helper/commit/57f10c123221203b39252c8280f14ac43ed69feb))
* **mapping:** completeness restrunde — promote 137 validated correspondences (NIST↔ISO) ([#987](https://github.com/moag1000/Little-ISMS-Helper/issues/987)) ([94a9cb8](https://github.com/moag1000/Little-ISMS-Helper/commit/94a9cb84cc84809ec8a0050e7eb8c0cee6ed900f))
* **mapping:** DACH Phase 3 panel-grading — 227 promoted correspondences (NIST/C5 batch-1 + 14-pair long-tail) ([#994](https://github.com/moag1000/Little-ISMS-Helper/issues/994)) ([ad4303b](https://github.com/moag1000/Little-ISMS-Helper/commit/ad4303b90f5b36dc33251ac8c4366a4b33b6ae8a))
* **mapping:** EUCS full-catalogue loader + unify EUCS mapping ID schemes (166 dangling rows resolve) ([#993](https://github.com/moag1000/Little-ISMS-Helper/issues/993)) ([9bf9cf9](https://github.com/moag1000/Little-ISMS-Helper/commit/9bf9cf941d835a47ad9aafe191afbb7bfbd56bd1))
* **mapping:** panel-grade AT/CH mappings (NISG-AT, IKT-MINSTD-CH, revDSG-CH) — trust-tier verdicts ([#997](https://github.com/moag1000/Little-ISMS-Helper/issues/997)) ([9424f66](https://github.com/moag1000/Little-ISMS-Helper/commit/9424f66353caa253f355762135cdbaa7d294800d))
* **onboarding:** guided Alva-led mapping workflow (Laden→Reviewen→Mappen→Wiederverwenden) ([#981](https://github.com/moag1000/Little-ISMS-Helper/issues/981)) ([c8c7193](https://github.com/moag1000/Little-ISMS-Helper/commit/c8c7193aff5589f22352de6250d5cd6338f7b30d))
* **onboarding:** wire mapping-workflow guided tour (in-page pointer) ([#985](https://github.com/moag1000/Little-ISMS-Helper/issues/985)) ([7d28537](https://github.com/moag1000/Little-ISMS-Helper/commit/7d28537896be809c8e94048e6d9d94676e2ad93b))
* **planning:** finish resource_planning — 16/16 source adapters + configurable capacity + Cl. 9.3 rollup report ([#995](https://github.com/moag1000/Little-ISMS-Helper/issues/995)) ([0998ce4](https://github.com/moag1000/Little-ISMS-Helper/commit/0998ce4c36a5079ff2f0ca46a2ec5836c6033afc))
* **planning:** gated Teams menu entry + Alva due-action-items hint ([#996](https://github.com/moag1000/Little-ISMS-Helper/issues/996)) ([2d8a5bf](https://github.com/moag1000/Little-ISMS-Helper/commit/2d8a5bfc496f4240d3067439c6384ed4efea3499))
* **policy-wizard:** fix targeted re-run + canonical topic-policies with per-standard section-extensions (NIS2 first) ([#988](https://github.com/moag1000/Little-ISMS-Helper/issues/988)) ([81897dd](https://github.com/moag1000/Little-ISMS-Helper/commit/81897dd5b88628213ce3143ff6f678dc15acaa9b))
* **policy-wizard:** section-extension catalogues for 6 standards (BSI, C5, ISO27701, TISAX, SOC2, BCM) ([#990](https://github.com/moag1000/Little-ISMS-Helper/issues/990)) ([1f3c786](https://github.com/moag1000/Little-ISMS-Helper/commit/1f3c78611f5ea80e9270574451a061e1312cb475))
* **policy-wizard:** sync ComplianceRequirementFulfillment from generated policies ([#992](https://github.com/moag1000/Little-ISMS-Helper/issues/992)) ([1c45cc0](https://github.com/moag1000/Little-ISMS-Helper/commit/1c45cc0d80a76e532dc629c173f1215e819cdd18))
* **security:** enforce Tenant.ssoEnforced (force SSO login, anti-lockout fail-open) ([#986](https://github.com/moag1000/Little-ISMS-Helper/issues/986)) ([0fe8008](https://github.com/moag1000/Little-ISMS-Helper/commit/0fe80080ea48bc03aa372764cf3f8104c49f1e4f))


### Fixed

* **audit:** count list-schema (targets/sources) mappings correctly — kills TISAX false dangling ([#977](https://github.com/moag1000/Little-ISMS-Helper/issues/977)) ([9f0f16f](https://github.com/moag1000/Little-ISMS-Helper/commit/9f0f16f554aff6b8bd249b747d0469a48c7162a9))
* **catalog:** resolve §-mapping + ISO27017 dangling via loader wiring (357 of 437 cluster) ([#1002](https://github.com/moag1000/Little-ISMS-Helper/issues/1002)) ([f021152](https://github.com/moag1000/Little-ISMS-Helper/commit/f021152004cbe1028942bddc7a8e8928c1a63907))
* **catalog:** trustworthy dangling audit + NIS2-ART21 id normalization (remediation WS-2.2) ([#1000](https://github.com/moag1000/Little-ISMS-Helper/issues/1000)) ([f9aff5f](https://github.com/moag1000/Little-ISMS-Helper/commit/f9aff5f3df9a76502b87d05324aeb2b6de2fd46c))
* **deps:** patch jwt-library, guzzle, psr7, otphp security advisories ([#983](https://github.com/moag1000/Little-ISMS-Helper/issues/983)) ([f1cd264](https://github.com/moag1000/Little-ISMS-Helper/commit/f1cd264fc1015bf4217dfd8940faeb8c492d8272))
* **mapping:** close runtime-dangling — BSI modules, TISAX→NIST-CSF-2.0, BAIT/ISO27002 deprecate (DACH Phase 1) ([#991](https://github.com/moag1000/Little-ISMS-Helper/issues/991)) ([b87729e](https://github.com/moag1000/Little-ISMS-Helper/commit/b87729e8969dd62793d2e44e86766615abd94346))
* **mapping:** import-blocking methodology-type + provenance_source width (255→TEXT) ([#999](https://github.com/moag1000/Little-ISMS-Helper/issues/999)) ([7a88c6b](https://github.com/moag1000/Little-ISMS-Helper/commit/7a88c6ba92930b47f5bb4b42b09e0f6172a46ceb))
* **mappings:** remove superseded AI-Act v1.0 dupes + blank-target TISAX rows ([#974](https://github.com/moag1000/Little-ISMS-Helper/issues/974)) ([b78bdac](https://github.com/moag1000/Little-ISMS-Helper/commit/b78bdac4b142911a680bb2f2757bc6a6afd95b90))
* **mappings:** resolve CSV prefix scheme + canonical framework codes (~200 dangling) ([#975](https://github.com/moag1000/Little-ISMS-Helper/issues/975)) ([4f4ab3e](https://github.com/moag1000/Little-ISMS-Helper/commit/4f4ab3e13ede06551ef1c36e8c2d15ed8f8b789e))


### Performance

* **planning:** status-scoped source-adapter queries (L-1) — stop hydrating terminal rows ([#1001](https://github.com/moag1000/Little-ISMS-Helper/issues/1001)) ([94d05da](https://github.com/moag1000/Little-ISMS-Helper/commit/94d05daaa7ac5b196a4cd4547a40eaa171c64a2d))

## [3.12.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.11.0...v3.12.0) (2026-06-14)


### Added

* **bsi:** CRT-corroboration of heuristic ISO↔BSI mappings (WS-5b stage 1) ([#926](https://github.com/moag1000/Little-ISMS-Helper/issues/926)) ([b1a5955](https://github.com/moag1000/Little-ISMS-Helper/commit/b1a5955e56b8aaa131b100bfe1b71c61fa32c2bd))
* **bsi:** ISO 27001 → BSI IT-Grundschutz gap (honest, guided, tour-ready) ([#924](https://github.com/moag1000/Little-ISMS-Helper/issues/924)) ([19792c0](https://github.com/moag1000/Little-ISMS-Helper/commit/19792c098e85aa685636ba0bb66148144b909477))
* **catalogue:** complete BSI IT-Grundschutz 2023 (Basis+Standard+Hoch, ~1816 Anforderungen from official XML) + fix obsolete Baustein IDs ([#946](https://github.com/moag1000/Little-ISMS-Helper/issues/946)) ([e88383c](https://github.com/moag1000/Little-ISMS-Helper/commit/e88383c772024ac3ffb0282eb8d906a9f4a05953))
* **compliance:** auto-apply panel verdicts at setup so quality grades + deprecations surface in the UI ([#956](https://github.com/moag1000/Little-ISMS-Helper/issues/956)) ([f31a7ba](https://github.com/moag1000/Little-ISMS-Helper/commit/f31a7ba1a7289a2974f2b9ad71f5b31e4056802f))
* **compliance:** catalog consistency gate + canonical FrameworkCode + alias-merge migration ([#963](https://github.com/moag1000/Little-ISMS-Helper/issues/963)) ([51eb285](https://github.com/moag1000/Little-ISMS-Helper/commit/51eb2854228b4b57f5c4647a5c7d525bc5a56622))
* **eucs:** full ENISA EUCS control catalogue (~120 controls) + registry surface ([#970](https://github.com/moag1000/Little-ISMS-Helper/issues/970)) ([252b8ef](https://github.com/moag1000/Little-ISMS-Helper/commit/252b8efe640456d17ebf8bfa373f8f61e97aa91c))
* **framework:** add DACH frameworks — Austrian NISG, Swiss revDSG + IKT-Minimalstandard (catalogues + mappings, registry-bound) ([#962](https://github.com/moag1000/Little-ISMS-Helper/issues/962)) ([ccae7a9](https://github.com/moag1000/Little-ISMS-Helper/commit/ccae7a965ef131500a44dd5d7be895cbb82c9fce))
* **gdpr:** additively load full Art.1-99 catalogue alongside thematic requirements ([#965](https://github.com/moag1000/Little-ISMS-Helper/issues/965)) ([a09d833](https://github.com/moag1000/Little-ISMS-Helper/commit/a09d8337cc306aea94416d81d5eb165f780d28ce))
* **iso27701:** additively load full Annex-A/B catalogue alongside prefixed requirements ([#967](https://github.com/moag1000/Little-ISMS-Helper/issues/967)) ([bdebe6d](https://github.com/moag1000/Little-ISMS-Helper/commit/bdebe6dfa77c7ba50694429b374c9a852d3db9bb))
* **mapping:** BSI-C5:2026↔ISO 27001 AI-expert-panel verdicts + completeness candidates ([#943](https://github.com/moag1000/Little-ISMS-Helper/issues/943)) ([8e1892c](https://github.com/moag1000/Little-ISMS-Helper/commit/8e1892c431fb377d5e04374f6a51ae01d0550634))
* **mapping:** BSI-C5:2026↔NIS2 AI-expert-panel verdicts + completeness candidates ([#944](https://github.com/moag1000/Little-ISMS-Helper/issues/944)) ([7d4c5b7](https://github.com/moag1000/Little-ISMS-Helper/commit/7d4c5b70fb0a99190c2dc0b91134c3c3952336f9))
* **mapping:** BSI-C5↔EUCS AI-expert-panel verdicts + completeness candidates ([#940](https://github.com/moag1000/Little-ISMS-Helper/issues/940)) ([0ddcf12](https://github.com/moag1000/Little-ISMS-Helper/commit/0ddcf121377547d9f3acdc7d137bcea2fbb6cb9a))
* **mapping:** DACH+EU Tier-A mapping quality — C5/GDPR/DORA/NIST (P3) ([#934](https://github.com/moag1000/Little-ISMS-Helper/issues/934)) ([8020515](https://github.com/moag1000/Little-ISMS-Helper/commit/802051540fb39d19160ffc62d793d8d490e4343b))
* **mapping:** depth pass — promote 198 panel-validated correspondences into operational mappings (multi-anchor) ([#947](https://github.com/moag1000/Little-ISMS-Helper/issues/947)) ([72b9620](https://github.com/moag1000/Little-ISMS-Helper/commit/72b9620526f04c69034c21d39eea53027a299fe3))
* **mapping:** depth pass round-2 — +63 validated multi-anchor correspondences ([#955](https://github.com/moag1000/Little-ISMS-Helper/issues/955)) ([80aa989](https://github.com/moag1000/Little-ISMS-Helper/commit/80aa9895bbfe03678ed18cf2d85025dc44e7342d))
* **mapping:** DORA RTS/ITS (Level-2) → ISO 27001 — audit-detail mapping depth ([#949](https://github.com/moag1000/Little-ISMS-Helper/issues/949)) ([75a7489](https://github.com/moag1000/Little-ISMS-Helper/commit/75a74898670c60cc26125cb372726ba74af08099))
* **mapping:** DORA↔ISO 27001 quality — ID-fix + AI-expert-panel verdicts ([#935](https://github.com/moag1000/Little-ISMS-Helper/issues/935)) ([b3c2a86](https://github.com/moag1000/Little-ISMS-Helper/commit/b3c2a865bada7dae1e20e42e9777f9e4962b933d))
* **mapping:** EU-AI-Act↔ISO 42001 quality — AI-expert-panel verdicts ([#937](https://github.com/moag1000/Little-ISMS-Helper/issues/937)) ([7ec44a4](https://github.com/moag1000/Little-ISMS-Helper/commit/7ec44a4b5c4ca9cfdc655caf312dc5658c5907a7))
* **mapping:** EU-CRA↔NIS2 quality — codes-guard + AI-expert-panel verdicts ([#936](https://github.com/moag1000/Little-ISMS-Helper/issues/936)) ([2dea2eb](https://github.com/moag1000/Little-ISMS-Helper/commit/2dea2eb6306c61800a3097c2f34b30b0abd23297))
* **mapping:** EUCS↔ISO 27001 AI-expert-panel verdicts + completeness candidates ([#939](https://github.com/moag1000/Little-ISMS-Helper/issues/939)) ([cf5e62f](https://github.com/moag1000/Little-ISMS-Helper/commit/cf5e62fb89df302ad7bbcf96e20e91a26dadbfc9))
* **mapping:** GDPR↔ISO 27018 AI-expert-panel verdicts + completeness candidates ([#941](https://github.com/moag1000/Little-ISMS-Helper/issues/941)) ([8169b63](https://github.com/moag1000/Little-ISMS-Helper/commit/8169b636bfaef25132107e30b192aeab25a93622))
* **mapping:** generalize mapping-quality pipeline (P2) ([#929](https://github.com/moag1000/Little-ISMS-Helper/issues/929)) ([372e237](https://github.com/moag1000/Little-ISMS-Helper/commit/372e237fbe675e50914042bc063277db5aecd660))
* **mapping:** KRITIS-DachG↔NIS2-UmsuCG AI-expert-panel verdicts + completeness candidates ([#942](https://github.com/moag1000/Little-ISMS-Helper/issues/942)) ([503e8ca](https://github.com/moag1000/Little-ISMS-Helper/commit/503e8ca9451e8779e0e5d02078b5b31276efa59e))
* **mapping:** NIS2-UmsuCG↔DORA AI-expert-panel verdicts + completeness candidates ([#945](https://github.com/moag1000/Little-ISMS-Helper/issues/945)) ([ed8d005](https://github.com/moag1000/Little-ISMS-Helper/commit/ed8d00579f412f8ed556cd90409021369f348fda))
* **mapping:** NIS2↔ISO 27001 quality — ID-fix + AI-expert-panel verdicts ([#938](https://github.com/moag1000/Little-ISMS-Helper/issues/938)) ([0728ab9](https://github.com/moag1000/Little-ISMS-Helper/commit/0728ab9fdf143d05a450a543e8f60605691b7686))
* **mapping:** panel-verdict quality evidence for 6 more mappings (DORA-RTS, TISAX↔Grundschutz, Grundschutz↔NIS2/C5, AI-Act↔NIS2/GDPR) ([#953](https://github.com/moag1000/Little-ISMS-Helper/issues/953)) ([7bdcd86](https://github.com/moag1000/Little-ISMS-Helper/commit/7bdcd868b3d68962cc265cdb1e523c9e0cc60158))
* **nis2:** additively load full Art.N catalogue alongside thematic requirements ([#966](https://github.com/moag1000/Little-ISMS-Helper/issues/966)) ([848b48d](https://github.com/moag1000/Little-ISMS-Helper/commit/848b48de8e2f0a7126eae6367c82522636355bbc))
* **nis2:** NIS2↔BSI mapping quality (P1) ([#928](https://github.com/moag1000/Little-ISMS-Helper/issues/928)) ([ca00638](https://github.com/moag1000/Little-ISMS-Helper/commit/ca00638513844504f566bb4df609b4d014928701))


### Fixed

* **compliance:** load DORA RTS/ITS via the framework registry so Level-2 mappings resolve ([#951](https://github.com/moag1000/Little-ISMS-Helper/issues/951)) ([049964f](https://github.com/moag1000/Little-ISMS-Helper/commit/049964f813ac84c079675ab6f88ea2210a321bed))
* **compliance:** registry-bind full C5/NIST catalogues so their mappings resolve ([#952](https://github.com/moag1000/Little-ISMS-Helper/issues/952)) ([6c8a83a](https://github.com/moag1000/Little-ISMS-Helper/commit/6c8a83aefac63fda575d3955c428431c7e21653c))
* **dora:** complete RTS/ITS Level-2 catalogue — add CTPP designation + oversight fees, correct OJ numbers ([#964](https://github.com/moag1000/Little-ISMS-Helper/issues/964)) ([e7501ca](https://github.com/moag1000/Little-ISMS-Helper/commit/e7501cae3c8caa3c1ed89f89e58f724eac031f25))
* **mapping:** correct framework-code mismatches so cross-framework mappings resolve at runtime ([#957](https://github.com/moag1000/Little-ISMS-Helper/issues/957)) ([7dc8dfd](https://github.com/moag1000/Little-ISMS-Helper/commit/7dc8dfd59a98154504db4e7065149cf5f6615e38))
* **modules:** enforce vulnerability_intel gate on Vulnerability + ThreatIntelligence controllers ([#921](https://github.com/moag1000/Little-ISMS-Helper/issues/921)) ([3b7b318](https://github.com/moag1000/Little-ISMS-Helper/commit/3b7b3181e94f7875eba178e29d6db91b6b387f7a))
* **quick-fix:** never drop Doctrine/Messenger infra tables on destructive force (B2) ([#948](https://github.com/moag1000/Little-ISMS-Helper/issues/948)) ([2325eac](https://github.com/moag1000/Little-ISMS-Helper/commit/2325eac9f40defb028ed7bfb97e1c45b48d3f77f))
* **quick-fix:** schema-repair hardening — 10 safety findings (QF-1..QF-10) ([#927](https://github.com/moag1000/Little-ISMS-Helper/issues/927)) ([19de2c3](https://github.com/moag1000/Little-ISMS-Helper/commit/19de2c3a3318e2524e4ba18f6e2f0c15c7cdc720))


### Changed

* **notifications:** observability logging for DomainEventNotifier rule engine ([#920](https://github.com/moag1000/Little-ISMS-Helper/issues/920)) ([f564582](https://github.com/moag1000/Little-ISMS-Helper/commit/f56458236a1e7023ec55ef484a47367e05694e4a))


### Documentation

* **catalogue:** single-source-of-truth map + deprecate superseded legacy loaders ([#954](https://github.com/moag1000/Little-ISMS-Helper/issues/954)) ([ecaa030](https://github.com/moag1000/Little-ISMS-Helper/commit/ecaa030fab4d1e84b9fb0a07bdbae410316ae6c8))
* **compliance:** decision-ready dangling-mapping inventory ([#969](https://github.com/moag1000/Little-ISMS-Helper/issues/969)) ([09c6c0a](https://github.com/moag1000/Little-ISMS-Helper/commit/09c6c0a73b66c59ddaf9f51a201ced134e758661))

## [3.11.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.10.0...v3.11.0) (2026-06-07)


### Added

* **alva-ui:** focus-notice polish — regression net + filter-preserving clear + konzern-drift inherited view ([#897](https://github.com/moag1000/Little-ISMS-Helper/issues/897)) ([0169b21](https://github.com/moag1000/Little-ISMS-Helper/commit/0169b21a8029e7b4acb8490cdf3da711b6d114fe))
* **alva:** deep-link count-hints to exactly the entities they count ([#895](https://github.com/moag1000/Little-ISMS-Helper/issues/895)) ([7303490](https://github.com/moag1000/Little-ISMS-Helper/commit/7303490e50a38406244432488233e188113056a9))
* **api:** F6 read-only REST API via Bearer tokens (MVP) ([#889](https://github.com/moag1000/Little-ISMS-Helper/issues/889)) ([e802439](https://github.com/moag1000/Little-ISMS-Helper/commit/e80243965a04ed52977244663e89b86958c7bd8a))
* **compliance:** F35 EUCS framework loader ([#888](https://github.com/moag1000/Little-ISMS-Helper/issues/888)) ([0fd1d36](https://github.com/moag1000/Little-ISMS-Helper/commit/0fd1d3640fe80f18b80932ff1b64a47d9565b92e))
* **document:** F20 — DOCX + Markdown export ([#886](https://github.com/moag1000/Little-ISMS-Helper/issues/886)) ([9b68525](https://github.com/moag1000/Little-ISMS-Helper/commit/9b685252b7026bd40e73b783f30e4df225fbd8ea))
* **dora:** F-NEU curated ICT-provider library (DORA Art. 28) ([#890](https://github.com/moag1000/Little-ISMS-Helper/issues/890)) ([b86d8ba](https://github.com/moag1000/Little-ISMS-Helper/commit/b86d8badb5452c9ae07ce315d818bb3e45ee361e))
* **forms:** in-page drawer infra + Location pilot (P1) ([#905](https://github.com/moag1000/Little-ISMS-Helper/issues/905)) ([02c979e](https://github.com/moag1000/Little-ISMS-Helper/commit/02c979e50a31a491622dd22018e793fca15f4b23))
* **forms:** in-page drawer/modal for BCM domain (BCP, BCExercise, CrisisTeam, BusinessProcess) ([#909](https://github.com/moag1000/Little-ISMS-Helper/issues/909)) ([05f1587](https://github.com/moag1000/Little-ISMS-Helper/commit/05f158774da3b938747040e824ba1e7d002eb110))
* **forms:** in-page drawer/modal for ISMSObjective, ChangeRequest, PrototypeProtection, TIA ([#912](https://github.com/moag1000/Little-ISMS-Helper/issues/912)) ([be5ce94](https://github.com/moag1000/Little-ISMS-Helper/commit/be5ce948e65d38f6c954be148ca5d519bb27476e))
* **forms:** in-page drawer/modal for Privacy domain (ProcessingActivity, DataSubjectRequest, Consent) ([#910](https://github.com/moag1000/Little-ISMS-Helper/issues/910)) ([7f4723b](https://github.com/moag1000/Little-ISMS-Helper/commit/7f4723b4923e852e05df6b3173bd07b78fb62f79))
* **forms:** in-page drawer/modal for Resources domain (Supplier, Patch, InterestedParty, Training) ([#911](https://github.com/moag1000/Little-ISMS-Helper/issues/911)) ([b70f407](https://github.com/moag1000/Little-ISMS-Helper/commit/b70f407500b7039d5331a88a93f9064b442585e8))
* **forms:** in-page drawer/modal sweep — Risk domain (B1) + Asset/Document/ComplianceRequirement (B2) ([#907](https://github.com/moag1000/Little-ISMS-Helper/issues/907)) ([781fb0b](https://github.com/moag1000/Little-ISMS-Helper/commit/781fb0b5e6d326ae5b964d414d281cab11c977ff))
* **forms:** in-page modal-wizard for Incident + DataBreach (P3, final sweep batch) ([#914](https://github.com/moag1000/Little-ISMS-Helper/issues/914)) ([d65aa43](https://github.com/moag1000/Little-ISMS-Helper/commit/d65aa4392df6c220e7956a3c9b095fe26a212d56))
* **forms:** in-page sweep Batch 3 — Audit domain (4 entities) ([#908](https://github.com/moag1000/Little-ISMS-Helper/issues/908)) ([5ad8ed3](https://github.com/moag1000/Little-ISMS-Helper/commit/5ad8ed3b2c379daf3062c5908bf197f927fc9301))
* **forms:** in-page sweep Batch 8 — AuditProgram, ScheduledReport, DoraDataFlow, DoraExitPlan ([#913](https://github.com/moag1000/Little-ISMS-Helper/issues/913)) ([96d25a6](https://github.com/moag1000/Little-ISMS-Helper/commit/96d25a6704c7471ce4e47f9d5dd17aec438e8942))
* **import:** 360° schema-driven bulk import for 26 entities + hub ([#884](https://github.com/moag1000/Little-ISMS-Helper/issues/884)) ([582c36b](https://github.com/moag1000/Little-ISMS-Helper/commit/582c36b71fdcf754a3d8998d60725185335d2f4a))
* **import:** schema-driven bulk import + privacy imports (VVT/DSR/Consent) ([#881](https://github.com/moag1000/Little-ISMS-Helper/issues/881)) ([a619faa](https://github.com/moag1000/Little-ISMS-Helper/commit/a619faaded9aa98c8c039532bcb273ca6b40e5f0))
* **mcp:** F21 read-only MCP server for compliance catalogue ([#891](https://github.com/moag1000/Little-ISMS-Helper/issues/891)) ([50136f3](https://github.com/moag1000/Little-ISMS-Helper/commit/50136f3d621706d4d4e209124a5ae5c949291e77))
* **notifications:** wire the domain-event -&gt; rule engine (10 dead triggers now fire) ([#901](https://github.com/moag1000/Little-ISMS-Helper/issues/901)) ([fbefa98](https://github.com/moag1000/Little-ISMS-Helper/commit/fbefa98eeb54cf6bd7db84bf75e2e9cb5515118b))
* **phase0:** F13 TIA, F45 UAR-MVP, F25/F26 authority, F3 digest — wave 2 ([#867](https://github.com/moag1000/Little-ISMS-Helper/issues/867)) ([582c83b](https://github.com/moag1000/Little-ISMS-Helper/commit/582c83bffc77a094955a9a4e82bd55250a99e9dc))
* **phase0:** trust + mandatory quick-wins — wave 1 (catalog cleanup, F14, F2, F8, F33) ([#862](https://github.com/moag1000/Little-ISMS-Helper/issues/862)) ([d7491ea](https://github.com/moag1000/Little-ISMS-Helper/commit/d7491eaa72e3e2d8b4a467fcb40c5695b7c0dd7d))
* **phase1:** DPA-generator (F32), answer-library (F44), full UAR-UX (F45), quantitative risk (F46) ([#874](https://github.com/moag1000/Little-ISMS-Helper/issues/874)) ([1d27979](https://github.com/moag1000/Little-ISMS-Helper/commit/1d279799cef6adbeb616714388b35828bb76f850))
* **phase2:** sectoral DPIA (F31), trust-center (F43), field-level RBAC (F7) ([#878](https://github.com/moag1000/Little-ISMS-Helper/issues/878)) ([fa53d82](https://github.com/moag1000/Little-ISMS-Helper/commit/fa53d82cbf2a1a02176303418ab0f170584d9899))
* **planning:** Resource-Planning module (Maßnahmen · Roadmap · Capacity) ([#906](https://github.com/moag1000/Little-ISMS-Helper/issues/906)) ([abeb250](https://github.com/moag1000/Little-ISMS-Helper/commit/abeb2502812d0fb94da018b3efd161e47bfc0a5a))
* **policy-wizard:** 6 more operational baselines + RACI markdown-table rendering ([#829](https://github.com/moag1000/Little-ISMS-Helper/issues/829)) ([d2d49c6](https://github.com/moag1000/Little-ISMS-Helper/commit/d2d49c6a157b6c0f5c54bb9bb8c27f683ae88a82))
* **policy:** F38 policy-pack format adapter + export ([#887](https://github.com/moag1000/Little-ISMS-Helper/issues/887)) ([753eb7c](https://github.com/moag1000/Little-ISMS-Helper/commit/753eb7c3b616f1b19459a358e27d6a7b546a58f5))
* **privacy:** Alva hint for marketing purpose on wrong legal basis (N-6) ([#869](https://github.com/moag1000/Little-ISMS-Helper/issues/869)) ([25747a2](https://github.com/moag1000/Little-ISMS-Helper/commit/25747a266e2d267b7cce4be6d2ab43f811ad4156))
* **privacy:** Art. 10 criminal-data legal-basis gate + Art. 30(1)(d) recipients (W3a) ([#865](https://github.com/moag1000/Little-ISMS-Helper/issues/865)) ([1ba3cfa](https://github.com/moag1000/Little-ISMS-Helper/commit/1ba3cfa3c99e80ed8fcad3180675ce0cb2616de2))
* **privacy:** consent withdrawal single-path + audit-log PII redaction (W2a) ([#861](https://github.com/moag1000/Little-ISMS-Helper/issues/861)) ([102a2b3](https://github.com/moag1000/Little-ISMS-Helper/commit/102a2b3109d99d78fdb6ae107198bf30ea3cedff))
* **privacy:** controller postal address + supplier third-country transfer (W3b) ([#866](https://github.com/moag1000/Little-ISMS-Helper/issues/866)) ([5d4c73e](https://github.com/moag1000/Little-ISMS-Helper/commit/5d4c73ef1216e7dad86b17eef49c5ae83d4e4c52))
* **privacy:** data-retention enforcement engine (W2c) ([#864](https://github.com/moag1000/Little-ISMS-Helper/issues/864)) ([e5c4142](https://github.com/moag1000/Little-ISMS-Helper/commit/e5c4142a91285365bb39f90fa69a6d42646ab575))
* **privacy:** DPO appointment register + DSR extension-notice proof (W4) ([#868](https://github.com/moag1000/Little-ISMS-Helper/issues/868)) ([bda8683](https://github.com/moag1000/Little-ISMS-Helper/commit/bda8683a9e435ee613aa064a50bca7a502f83563))
* **privacy:** enforce DSR identity + DPIA consultation gates (DSGVO audit W1) ([#860](https://github.com/moag1000/Little-ISMS-Helper/issues/860)) ([f54f38e](https://github.com/moag1000/Little-ISMS-Helper/commit/f54f38e3d3ab465564662fbb6a7c53fd9d746052))
* **privacy:** lock consent proof fields after verification (N-1) ([#870](https://github.com/moag1000/Little-ISMS-Helper/issues/870)) ([09c3f93](https://github.com/moag1000/Little-ISMS-Helper/commit/09c3f936706549611fbed65949e407d5af8955a4))
* **privacy:** per-data-category retention period (N-4) ([#871](https://github.com/moag1000/Little-ISMS-Helper/issues/871)) ([6f604fe](https://github.com/moag1000/Little-ISMS-Helper/commit/6f604fe599bfae533c2b4ea7d6c8932f7018fae1))
* **privacy:** processor-role record fields (Art. 30(2), N-7) ([#872](https://github.com/moag1000/Little-ISMS-Helper/issues/872)) ([960672a](https://github.com/moag1000/Little-ISMS-Helper/commit/960672a4c34716b5e177c61694436f75bf98cfd6))
* **privacy:** real Art. 15/20 personal-data export (W2b) ([#863](https://github.com/moag1000/Little-ISMS-Helper/issues/863)) ([ae9deb3](https://github.com/moag1000/Little-ISMS-Helper/commit/ae9deb3cb750909e6e26407b1ccbe836cf6abf6e))
* **security:** enforce the dead-config security policies (MFA, SSO domain-binding, SSO role-sync) + README showcase ([#900](https://github.com/moag1000/Little-ISMS-Helper/issues/900)) ([efee065](https://github.com/moag1000/Little-ISMS-Helper/commit/efee06577015788b9204a4d926283b50a2d87c7e))
* **suppliers:** F23 — outbound supplier security questionnaire ([#892](https://github.com/moag1000/Little-ISMS-Helper/issues/892)) ([c2dca37](https://github.com/moag1000/Little-ISMS-Helper/commit/c2dca37deacfdb8736f76ad0994ab9566859d84c))
* **tisax:** framework consolidation — canonical TISAX, migration, audit-freeze, evidence ([#828](https://github.com/moag1000/Little-ISMS-Helper/issues/828)) ([0ccb4be](https://github.com/moag1000/Little-ISMS-Helper/commit/0ccb4be494d4b5d8a29619f0922c9715fb16846c))
* **ui:** wire CLI/endpoint features into UI — F-NEU apply, F6 token UI, F38 export ([#896](https://github.com/moag1000/Little-ISMS-Helper/issues/896)) ([7d58ee4](https://github.com/moag1000/Little-ISMS-Helper/commit/7d58ee48c5a713e4557869f6ea619036319c1bb7))
* **vuln:** F39 — ENISA EUVD feed connector + daily sync ([#885](https://github.com/moag1000/Little-ISMS-Helper/issues/885)) ([9ece839](https://github.com/moag1000/Little-ISMS-Helper/commit/9ece8395923c8ab8e63fffb1670b46102e5de168))


### Fixed

* **a11y:** clear aria-hidden on open fa-modal (not just inert) ([#845](https://github.com/moag1000/Little-ISMS-Helper/issues/845)) ([0c2dc71](https://github.com/moag1000/Little-ISMS-Helper/commit/0c2dc71bbcc27b5ea5da6822e80d4ee16002bf19))
* **a11y:** label icon-only controls + repair empty workflow cancel buttons ([#825](https://github.com/moag1000/Little-ISMS-Helper/issues/825)) ([14d1121](https://github.com/moag1000/Little-ISMS-Helper/commit/14d11211997b3b1b09b714cfa124c88b4c878d76))
* **a11y:** wizard-form-guard never attached its submit listener ([8cce566](https://github.com/moag1000/Little-ISMS-Helper/commit/8cce566507e37620ef93d831730aa0f7989dde44))
* **compliance-wizard:** auto-detect 7 more clauses from tenant data ([#855](https://github.com/moag1000/Little-ISMS-Helper/issues/855)) ([2899764](https://github.com/moag1000/Little-ISMS-Helper/commit/2899764135d5ed9f54dbb5b993c6b3430b41feeb))
* **compliance-wizard:** detect populated tenant data + allow manual sign-off ([#850](https://github.com/moag1000/Little-ISMS-Helper/issues/850)) ([a22772d](https://github.com/moag1000/Little-ISMS-Helper/commit/a22772ddeaf0cc9b906961d73ca64248cfdb2cd0))
* **compliance:** stop create-mappings 500 (protected getEntityManager + orphan guard) ([#840](https://github.com/moag1000/Little-ISMS-Helper/issues/840)) ([d601d79](https://github.com/moag1000/Little-ISMS-Helper/commit/d601d7942630105d23749116576fab625869a416))
* **correctness:** async-safety guards + dead-logic cleanup (audit June 2026) ([#836](https://github.com/moag1000/Little-ISMS-Helper/issues/836)) ([76726ad](https://github.com/moag1000/Little-ISMS-Helper/commit/76726ad7f1d79ecebc0c866a2691c1f5a5ff7c7e))
* **dashboards:** honest-numbers follow-ups — risk-trend, DORA ICT, thresholds, training, gap ([#899](https://github.com/moag1000/Little-ISMS-Helper/issues/899)) ([a26e46c](https://github.com/moag1000/Little-ISMS-Helper/commit/a26e46c77bb1981a2270054fb1c77a3090f9c070))
* **dashboards:** replace fabricated/hardcoded KPI numbers with real data ([#898](https://github.com/moag1000/Little-ISMS-Helper/issues/898)) ([0cb6a3a](https://github.com/moag1000/Little-ISMS-Helper/commit/0cb6a3aefd4d6c03ba926599193853cc7c611580))
* **docker:** run pending migrations on embedded-DB upgrade (500 on start) ([#819](https://github.com/moag1000/Little-ISMS-Helper/issues/819)) ([5999d75](https://github.com/moag1000/Little-ISMS-Helper/commit/5999d75160819c59f511a27f0984b9ce2e663181))
* **dora:** real EBA RoI taxonomy 4.0 namespace (F30, was placeholder) ([#873](https://github.com/moag1000/Little-ISMS-Helper/issues/873)) ([45eed2e](https://github.com/moag1000/Little-ISMS-Helper/commit/45eed2e29cdd3952be57ca62d0fdf6cbe2484342))
* **frontend:** Turbo/Chart/tooltip re-init guards + a11y (audit TB-6/7/8/9, T-11) ([#844](https://github.com/moag1000/Little-ISMS-Helper/issues/844)) ([3543c2d](https://github.com/moag1000/Little-ISMS-Helper/commit/3543c2d45f8cbcd798340e44b06def5be5bb38b7))
* **import:** snake_case i18n slug for multi-word entity-type labels ([#893](https://github.com/moag1000/Little-ISMS-Helper/issues/893)) ([c3531b0](https://github.com/moag1000/Little-ISMS-Helper/commit/c3531b08499efefed2418ce15e97663207a2f4e9))
* **nav:** add missing supplier bulk-import link to mega-menu ([#877](https://github.com/moag1000/Little-ISMS-Helper/issues/877)) ([e7ef0e0](https://github.com/moag1000/Little-ISMS-Helper/commit/e7ef0e08b77596e3f64605fa6dec74477a12a8d4))
* **nav:** wire F23 supplier-questionnaire into the mega-menu ([#894](https://github.com/moag1000/Little-ISMS-Helper/issues/894)) ([38b98e5](https://github.com/moag1000/Little-ISMS-Helper/commit/38b98e57e4d0955b0b0bb4a4c8f0f5b8e400f649))
* **policy-wizard:** add missing operational_baselines access/identity i18n ([#851](https://github.com/moag1000/Little-ISMS-Helper/issues/851)) ([3f32cf3](https://github.com/moag1000/Little-ISMS-Helper/commit/3f32cf32393fab342aa8860e7467ac6b35256f3d))
* **policy-wizard:** Bestandsaufnahme "Weiter" always responds + more bulk actions ([#833](https://github.com/moag1000/Little-ISMS-Helper/issues/833)) ([5755f59](https://github.com/moag1000/Little-ISMS-Helper/commit/5755f59dbc5681756c3f543c48554c0bf66b9181))
* **policy-wizard:** expose patch-SLA + continuity-RTO as render vars; add baseline round-trip E2E ([#830](https://github.com/moag1000/Little-ISMS-Helper/issues/830)) ([7d45f50](https://github.com/moag1000/Little-ISMS-Helper/commit/7d45f50dfca28fc46e3c8a2c62acf7a433438e76))
* **policy-wizard:** pre-fill Bestandsaufnahme decisions on re-render ([#839](https://github.com/moag1000/Little-ISMS-Helper/issues/839)) ([2455180](https://github.com/moag1000/Little-ISMS-Helper/commit/2455180c6e2e96bf38755192d124ee85c315f2b0))
* **policy-wizard:** seed 7 sector industry-preset bundles via migration ([#831](https://github.com/moag1000/Little-ISMS-Helper/issues/831)) ([f9be24f](https://github.com/moag1000/Little-ISMS-Helper/commit/f9be24facf6d6a34565994dcbce9c1a877a179b1))
* **privacy:** DPO finalization + screenshot persona audit (owner-picker, smoke suite, +31 demo pages) ([#880](https://github.com/moag1000/Little-ISMS-Helper/issues/880)) ([134ce09](https://github.com/moag1000/Little-ISMS-Helper/commit/134ce097343751f9d45cae74817d25f61af6e84c))
* **privacy:** DSR flash keys + document retention exclusions (DPO review follow-ups) ([#879](https://github.com/moag1000/Little-ISMS-Helper/issues/879)) ([2c3e6ce](https://github.com/moag1000/Little-ISMS-Helper/commit/2c3e6cefafefd80da40dd6fc302a46029a74fdea))
* **privacy:** processing-activity status Assert\Choice rejected every status ([#875](https://github.com/moag1000/Little-ISMS-Helper/issues/875)) ([c9003f5](https://github.com/moag1000/Little-ISMS-Helper/commit/c9003f553002d234b6212d3daad9ee7017917be9))
* **privacy:** processing-activity validator messages were in the wrong domain ([#876](https://github.com/moag1000/Little-ISMS-Helper/issues/876)) ([c7dc099](https://github.com/moag1000/Little-ISMS-Helper/commit/c7dc0990b99e3bd5504226cb681f981c3920ca0c))
* **restore:** coerce backing scalars back into enums on restore ([#882](https://github.com/moag1000/Little-ISMS-Helper/issues/882)) ([d675b43](https://github.com/moag1000/Little-ISMS-Helper/commit/d675b434dbdec3420f1a4c48074d67aeb9563fde))
* **security:** implement MFA rate-limiter, settings encryption, real Web Push ([#904](https://github.com/moag1000/Little-ISMS-Helper/issues/904)) ([dd797fe](https://github.com/moag1000/Little-ISMS-Helper/commit/dd797fe86c35329e1c93f6ee3200b18c5d521994))
* **soa+ui:** framework-appropriate ref examples + un-clip TomSelect dropdown ([#823](https://github.com/moag1000/Little-ISMS-Helper/issues/823)) ([e5d5d98](https://github.com/moag1000/Little-ISMS-Helper/commit/e5d5d98dd95467382a6ca6dfd109118c660fb6f5))
* **stubs:** fill user-facing data stubs + remove dead fake-data methods ([#903](https://github.com/moag1000/Little-ISMS-Helper/issues/903)) ([6ee86cd](https://github.com/moag1000/Little-ISMS-Helper/commit/6ee86cd871cd5a1d77c60832bfb26a7ee6ec9c8b))
* **tech-debt:** close Phase-1/2 gaps — F7 API gate, F46 import, F30 xBRL-CSV ([#883](https://github.com/moag1000/Little-ISMS-Helper/issues/883)) ([bde2e0c](https://github.com/moag1000/Little-ISMS-Helper/commit/bde2e0c080835aeb5d056cad3661d1bf07ea4d38))
* **tenant:** stop cross-tenant leak in ComplianceMapping listings (audit E-6) ([#849](https://github.com/moag1000/Little-ISMS-Helper/issues/849)) ([68208fa](https://github.com/moag1000/Little-ISMS-Helper/commit/68208fa67e12e683328509dc895a1a71d87c8eeb))
* **tisax:** import all 3 dimensions + measures/documents + version-aware parsing ([#824](https://github.com/moag1000/Little-ISMS-Helper/issues/824)) ([a042048](https://github.com/moag1000/Little-ISMS-Helper/commit/a042048b6d2ee44a1101ddbadd38af4cac62e9d8))
* **turbo:** real Stimulus/Turbo UX bugs from the June-2026 audit ([#835](https://github.com/moag1000/Little-ISMS-Helper/issues/835)) ([73a39c1](https://github.com/moag1000/Little-ISMS-Helper/commit/73a39c15af8409df5f9f82f93db99406d12d046e))
* **ui:** replace native browser alert()/confirm() with Aurora toast/confirm ([#822](https://github.com/moag1000/Little-ISMS-Helper/issues/822)) ([4557dbd](https://github.com/moag1000/Little-ISMS-Helper/commit/4557dbd4010fb2ddd5898279ac6f9050fe88622a))


### Changed

* **audit-bucket1:** safe best-practice wins (audit June 2026) ([#834](https://github.com/moag1000/Little-ISMS-Helper/issues/834)) ([049679c](https://github.com/moag1000/Little-ISMS-Helper/commit/049679c96da77bb01563ace10520713eeeef545e))
* **compliance:** stop injecting Command objects as services (audit S-2) ([#853](https://github.com/moag1000/Little-ISMS-Helper/issues/853)) ([84cf733](https://github.com/moag1000/Little-ISMS-Helper/commit/84cf733f11c5f656b5b68b45c790f594d4e40594))
* **controllers:** extract service layer from 3 fat controllers (audit C-7) ([#852](https://github.com/moag1000/Little-ISMS-Helper/issues/852)) ([1269009](https://github.com/moag1000/Little-ISMS-Helper/commit/1269009572b88a67632acc4fa768dfa421b1e314))
* **di:** #[Autowire] kernel.project_dir + drop ParameterBag (audit S-5/S-6) ([#848](https://github.com/moag1000/Little-ISMS-Helper/issues/848)) ([bb8a377](https://github.com/moag1000/Little-ISMS-Helper/commit/bb8a3777e0cfe44848e5625ede15bd4762acb564))
* **di:** inject RegulatoryWorkflowLoader instead of container-&gt;get (audit S-1) ([#846](https://github.com/moag1000/Little-ISMS-Helper/issues/846)) ([78bc445](https://github.com/moag1000/Little-ISMS-Helper/commit/78bc4453b26ae9039ed52356dacd8755dc82ab6e))
* **events:** migrate 19 EventSubscriberInterface to #[AsEventListener] ([#842](https://github.com/moag1000/Little-ISMS-Helper/issues/842)) ([8752a2e](https://github.com/moag1000/Little-ISMS-Helper/commit/8752a2ed4858b19cd47ed8558b0f42f2bbf281a6))
* **php:** match expressions, #[\Override], createStub (audit P-6/P-7/P-8) ([#843](https://github.com/moag1000/Little-ISMS-Helper/issues/843)) ([83075d7](https://github.com/moag1000/Little-ISMS-Helper/commit/83075d7122d247ceb94ae9be7a6ec3a92eba86dd))
* **workflow:** drop deprecated WorkflowAutoProgressionService from 3 services (audit S-3) ([#847](https://github.com/moag1000/Little-ISMS-Helper/issues/847)) ([2b7b324](https://github.com/moag1000/Little-ISMS-Helper/commit/2b7b324d57900bcb9cb17b3a5baa151ade044b3b))


### Documentation

* **audit:** add Turbo/Stimulus UX + dead-code passes + remediation log ([#837](https://github.com/moag1000/Little-ISMS-Helper/issues/837)) ([03310e6](https://github.com/moag1000/Little-ISMS-Helper/commit/03310e6654811e3054f2f0ca7defd88a4e885cb4))
* **audit:** backlog cleared — remediation log + accept-decisions ([#854](https://github.com/moag1000/Little-ISMS-Helper/issues/854)) ([a325e90](https://github.com/moag1000/Little-ISMS-Helper/commit/a325e90eccd23313d74a966d5bc726f64d839c8a))
* **audit:** dead-service investigation + paused-backlog state ([#838](https://github.com/moag1000/Little-ISMS-Helper/issues/838)) ([e6888f7](https://github.com/moag1000/Little-ISMS-Helper/commit/e6888f768ff97f8b3a468d1d954385216ff3a649))
* **audit:** Symfony 7.4 / PHP 8.5 best-practice audit (June 2026, audit-only) ([#832](https://github.com/moag1000/Little-ISMS-Helper/issues/832)) ([124dec2](https://github.com/moag1000/Little-ISMS-Helper/commit/124dec2565ed8dc58510379782dfc82008cbb78f))
* **design-system:** sync DESIGN_SYSTEM, mirror CSS + alva section ([#821](https://github.com/moag1000/Little-ISMS-Helper/issues/821)) ([bbb2b8d](https://github.com/moag1000/Little-ISMS-Helper/commit/bbb2b8d7bd03a0c82564b80d565d270d4e32be99))
* **roadmap:** code-verified feature-catalog status + new-wish gaps ([#859](https://github.com/moag1000/Little-ISMS-Helper/issues/859)) ([a7c7811](https://github.com/moag1000/Little-ISMS-Helper/commit/a7c7811e29d6354b5a6b70c52ca642ef9354d986))
* **roadmap:** refresh + tidy — v3.x reality, strategic backlog, current metrics ([#902](https://github.com/moag1000/Little-ISMS-Helper/issues/902)) ([60d541e](https://github.com/moag1000/Little-ISMS-Helper/commit/60d541eca5120f1785c2af3d9d0861ad6a6584fc))

## [3.10.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.9.0...v3.10.0) (2026-05-31)


### Added

* **compliance:** mapping-list evaluation info + bulk-marking ([#814](https://github.com/moag1000/Little-ISMS-Helper/issues/814)) ([9e34266](https://github.com/moag1000/Little-ISMS-Helper/commit/9e34266dc678eeeb0964454f20839f64646a22f4))
* **soa:** control-form overhaul (sections + evidence + validation + status&lt;-&gt;% + framework-ref autocomplete) ([#813](https://github.com/moag1000/Little-ISMS-Helper/issues/813)) ([dca5af2](https://github.com/moag1000/Little-ISMS-Helper/commit/dca5af26405ba0ffa15e01ff00d05a1184d90418))


### Fixed

* **admin:** loader-fixer 500 — EntityManager::clear() detached the whole identity map ([#808](https://github.com/moag1000/Little-ISMS-Helper/issues/808)) ([ba76f53](https://github.com/moag1000/Little-ISMS-Helper/commit/ba76f53502dd62ea61874dbc48c8b678c6f1d7c8))
* **audits:** empty-state for finding/CAPA forms when no parent exists ([#816](https://github.com/moag1000/Little-ISMS-Helper/issues/816)) ([063d458](https://github.com/moag1000/Little-ISMS-Helper/commit/063d458cef8332e6487632e1731f375be7b17417))
* **compliance:** expand DORA mapping IDs to catalogue sub-articles (de-orphan) ([#815](https://github.com/moag1000/Little-ISMS-Helper/issues/815)) ([c98b6f1](https://github.com/moag1000/Little-ISMS-Helper/commit/c98b6f150e77fc14eb96301f3a946bd13aa60aee))
* **policy-wizard:** Bestandsaufnahme "Weiter" silently blocked by empty required select ([#810](https://github.com/moag1000/Little-ISMS-Helper/issues/810)) ([b3774c5](https://github.com/moag1000/Little-ISMS-Helper/commit/b3774c5970651e58b04dda465be71f5e3c6623cf))
* **wizard:** exclude not-applicable controls from coverage + render %count% gap params ([#809](https://github.com/moag1000/Little-ISMS-Helper/issues/809)) ([bf963ce](https://github.com/moag1000/Little-ISMS-Helper/commit/bf963ce9b8318541d6e78ce9e1e7bf5ac73163ae))
* **wizard:** TISAX readiness scores imported Reifegrad (maturity_coverage) ([#812](https://github.com/moag1000/Little-ISMS-Helper/issues/812)) ([c8ecaa0](https://github.com/moag1000/Little-ISMS-Helper/commit/c8ecaa0a3eaa01bb37ef5a127d1b639fb8cc940e))


### Documentation

* **testing:** 3 complete E2E ISMS workflows as reusable test scenarios ([#817](https://github.com/moag1000/Little-ISMS-Helper/issues/817)) ([e3742a1](https://github.com/moag1000/Little-ISMS-Helper/commit/e3742a1030950f9c6585ef6db66fd778d98b1a01))

## [3.9.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.8.0...v3.9.0) (2026-05-31)


### Added

* **alva-hint:** coverage expansion to 30 rules ([#521](https://github.com/moag1000/Little-ISMS-Helper/issues/521)) ([b04d7be](https://github.com/moag1000/Little-ISMS-Helper/commit/b04d7be9c792a26c896e1d4edea0502848b11d8a))
* **alva:** bc_exercise.target_missed AlvaHint rule (Closes K-07) ([#583](https://github.com/moag1000/Little-ISMS-Helper/issues/583)) ([84aa793](https://github.com/moag1000/Little-ISMS-Helper/commit/84aa793958c2c01e8c7c004f46acb9c1d201ea67))
* **alva:** expand Form-Step-Inline-Hint coverage to 15+ rules across 9 FormTypes ([#644](https://github.com/moag1000/Little-ISMS-Helper/issues/644)) ([57eff17](https://github.com/moag1000/Little-ISMS-Helper/commit/57eff172ce05a0dba4b89a64bc32802282d1a90f))
* **alva:** Form-Step-Inline-Hint Pattern (P-19 expansion) ([#620](https://github.com/moag1000/Little-ISMS-Helper/issues/620)) ([34d1194](https://github.com/moag1000/Little-ISMS-Helper/commit/34d1194d1acf556490f0a17707dece1a29f1864a))
* **analytics:** resize tab-pane charts on reveal (H-12, the bounded slice) ([#797](https://github.com/moag1000/Little-ISMS-Helper/issues/797)) ([5248f6b](https://github.com/moag1000/Little-ISMS-Helper/commit/5248f6b600f6875062fff4e2bf35c873905cd752))
* **asset:** remove dead monetaryValue field (S14+ §15) ([#656](https://github.com/moag1000/Little-ISMS-Helper/issues/656)) ([b9d58a3](https://github.com/moag1000/Little-ISMS-Helper/commit/b9d58a37d6d6245b023f60e609830c6e0ab8b1c5))
* **asset:** tenant-konfigurierbarer Sub-Type Layer + Branchen-Seeds (S18 B2) ([#684](https://github.com/moag1000/Little-ISMS-Helper/issues/684)) ([d521530](https://github.com/moag1000/Little-ISMS-Helper/commit/d521530060fced3df1097bea27b736e8fd3ab1ca))
* **audit:** AuditProgram entity Phase 2.5 (ISO 19011 §5.4) ([a4bd8ae](https://github.com/moag1000/Little-ISMS-Helper/commit/a4bd8ae20876c898add8fe18c9e93453be3ab1a7))
* **audit:** C4-B4 cross-framework coverage analysis for multi-framework audits ([da8766d](https://github.com/moag1000/Little-ISMS-Helper/commit/da8766d489fa9a511050ca7da89ec1002eaaa5b8))
* **audit:** C5 cluster — correlation-help + scoped-asset toggle + audit templates (S14) ([#606](https://github.com/moag1000/Little-ISMS-Helper/issues/606)) ([9a1a950](https://github.com/moag1000/Little-ISMS-Helper/commit/9a1a950a7c3402bf02bd5739787fac97aee512cf))
* **audit:** CAPA Builder Stimulus controller for nonconformityDetails (S17 B4 follow-up) ([#682](https://github.com/moag1000/Little-ISMS-Helper/issues/682)) ([a93b8b6](https://github.com/moag1000/Little-ISMS-Helper/commit/a93b8b6ed9d3b07af139f67f9023e17d3c0b412c))
* **audit:** persona-driven browser-console audit (Stufe 1, capture-only) ([#570](https://github.com/moag1000/Little-ISMS-Helper/issues/570)) ([7563de6](https://github.com/moag1000/Little-ISMS-Helper/commit/7563de60a9cef08da8b906d21547a1d402b3315c))
* **audit:** structured NC details via Hybrid JSON (S17 B4) ([#680](https://github.com/moag1000/Little-ISMS-Helper/issues/680)) ([eedbcbc](https://github.com/moag1000/Little-ISMS-Helper/commit/eedbcbc4f81fa9506abd17c452f1207c889aad2d))
* **aurora+menu:** Aurora v4 Welle 2/3/4 foundation + Mega-Menu Phase 1+2 ([#732](https://github.com/moag1000/Little-ISMS-Helper/issues/732)) ([0719f1d](https://github.com/moag1000/Little-ISMS-Helper/commit/0719f1d88b3988d320da1853879bb4d3769628fb))
* **aurora:** bucket-3 — fa-matrix-table/fa-settings-table/fa-action-bar extensions + 4 migrations ([#700](https://github.com/moag1000/Little-ISMS-Helper/issues/700)) ([6e68737](https://github.com/moag1000/Little-ISMS-Helper/commit/6e687374f51ec17788d3c2f36909a6b69f43086d))
* **aurora:** fa-modal foundation — unified modal library (confirm/settings/wizard) ([#547](https://github.com/moag1000/Little-ISMS-Helper/issues/547)) ([c9c36e8](https://github.com/moag1000/Little-ISMS-Helper/commit/c9c36e88a03372aca96a90851a8bb0e790d08de4))
* **aurora:** icon-migration sweep — close 8 TODO(aurora-*) ([#698](https://github.com/moag1000/Little-ISMS-Helper/issues/698)) ([0ce2c2b](https://github.com/moag1000/Little-ISMS-Helper/commit/0ce2c2b572ce4cc4f491e5931d5658b64f892ae3))
* **aurora:** modal sweep wave 1 — shared partials + workflow macro (sweep 2.1 + 2.2) ([#551](https://github.com/moag1000/Little-ISMS-Helper/issues/551)) ([7a438fd](https://github.com/moag1000/Little-ISMS-Helper/commit/7a438fd8bc854c224403f4d2f6314f31eb6d002a))
* **aurora:** modal sweep wave 2 — regulatory + workflow + delete page modals (batch A/B/C) ([#555](https://github.com/moag1000/Little-ISMS-Helper/issues/555)) ([f175975](https://github.com/moag1000/Little-ISMS-Helper/commit/f175975c1311012ddb73f9ce2f1022bcba1047d9))
* **aurora:** modal sweep wave 3 — admin/export/info modals + Bootstrap.Modal() cleanup ([#558](https://github.com/moag1000/Little-ISMS-Helper/issues/558)) ([823551a](https://github.com/moag1000/Little-ISMS-Helper/commit/823551adde8284c1cf10a23e597d2a04d59a88bc))
* **aurora:** sweep wave 4 — migrate backup.html.twig custom shells to fa-modal ([#559](https://github.com/moag1000/Little-ISMS-Helper/issues/559)) ([ba0a3c1](https://github.com/moag1000/Little-ISMS-Helper/commit/ba0a3c1fc7a00af6fab1f2fc65459cae1ada8156))
* **awareness:** Cluster C — Training-Workflow + Document-Review (S14) ([#608](https://github.com/moag1000/Little-ISMS-Helper/issues/608)) ([f24566a](https://github.com/moag1000/Little-ISMS-Helper/commit/f24566aa90f4fe6160b6b567aa4edcef6cce1334))
* **bcm:** crisisTeams + businessProcess Quick-Create in BCP-form (S15 A1+A2) ([#670](https://github.com/moag1000/Little-ISMS-Helper/issues/670)) ([d4bb1a1](https://github.com/moag1000/Little-ISMS-Helper/commit/d4bb1a1b1cbf4f8fab7eb0aba2e34f8288201a5d))
* **bcm:** typed M2M for BC-Exercise observers (S15 A3) ([#669](https://github.com/moag1000/Little-ISMS-Helper/issues/669)) ([04b73da](https://github.com/moag1000/Little-ISMS-Helper/commit/04b73da630a000b247bd5b16f467bc1db3ff63a5))
* **bcm:** typed M2M for BusinessProcess dependencies (S14+ §17) ([#664](https://github.com/moag1000/Little-ISMS-Helper/issues/664)) ([3bb21f3](https://github.com/moag1000/Little-ISMS-Helper/commit/3bb21f3b8cc11514373773570124956e27ac2a78))
* **bcm:** validate RPO ≤ RTO ≤ MTPD recovery chain (S11 M-01) ([#658](https://github.com/moag1000/Little-ISMS-Helper/issues/658)) ([a0a3082](https://github.com/moag1000/Little-ISMS-Helper/commit/a0a3082cae387ae121931ed9891791322ef01cdb))
* **bcm:** wire regulatory + operational impact tooltips into BP help drawer (S14+ §17) ([#660](https://github.com/moag1000/Little-ISMS-Helper/issues/660)) ([0b00834](https://github.com/moag1000/Little-ISMS-Helper/commit/0b008349a2468f175b7723916769f879f67ebccd))
* **bp:** server-validate recovery chain RPO ≤ RTO ≤ MTPD ([#586](https://github.com/moag1000/Little-ISMS-Helper/issues/586)) ([4e1da05](https://github.com/moag1000/Little-ISMS-Helper/commit/4e1da05e3408928816ad31e18887e74d4b323a49))
* **bp:** tooltip drawer pattern (S14 [#17](https://github.com/moag1000/Little-ISMS-Helper/issues/17) - PR [#607](https://github.com/moag1000/Little-ISMS-Helper/issues/607) follow-up) ([#624](https://github.com/moag1000/Little-ISMS-Helper/issues/624)) ([3d04cde](https://github.com/moag1000/Little-ISMS-Helper/commit/3d04cdeb0d6308abc37e390d16a6d6e7e261eebd))
* **bsi:** expand IT-Grundschutz Baustein catalogue (106→117 Bausteine) ([1f2160c](https://github.com/moag1000/Little-ISMS-Helper/commit/1f2160ca99998bea8e2cc366c3a41d1820e89e80))
* **bulk:** bulk-delete-check for all 20 entities (real deps for top-5 + stubs for rest) ([#575](https://github.com/moag1000/Little-ISMS-Helper/issues/575)) ([433f54a](https://github.com/moag1000/Little-ISMS-Helper/commit/433f54aea7e837d3d20324c1a7f36f6ea07bcd56))
* **bulk:** full bulk-action endpoint rollout (audit C-2/C-3/CC-5) ([#534](https://github.com/moag1000/Little-ISMS-Helper/issues/534)) ([32577c5](https://github.com/moag1000/Little-ISMS-Helper/commit/32577c56f999fa99a91d7ed77761437bea722dd7))
* **capa:** auto-create CorrectiveAction from high-severity Incident with root-cause ([#597](https://github.com/moag1000/Little-ISMS-Helper/issues/597)) ([b0a0e05](https://github.com/moag1000/Little-ISMS-Helper/commit/b0a0e059fcc09ac58b856a5236aced358659e46d))
* **capa:** C4 cluster — re-loop, multi-control, lineage, due-hint (S13) ([#602](https://github.com/moag1000/Little-ISMS-Helper/issues/602)) ([0fbb8b6](https://github.com/moag1000/Little-ISMS-Helper/commit/0fbb8b6f2431560077844524050e83627bee1720))
* **capa:** M-07 Phase 1 — schema + backfill + UI filter ([#637](https://github.com/moag1000/Little-ISMS-Helper/issues/637)) ([f7ebb73](https://github.com/moag1000/Little-ISMS-Helper/commit/f7ebb73390166dafb8d35e7d930d4ef0fdf17007))
* **ci:** 3 new quality gates — disabled+mapped, enum→JSON, Twig unsupported tags ([#714](https://github.com/moag1000/Little-ISMS-Helper/issues/714)) ([0363a7f](https://github.com/moag1000/Little-ISMS-Helper/commit/0363a7f997465fcd906839135315253f47975c20))
* **ci:** 3 new quality gates encoding recent bug patterns ([#713](https://github.com/moag1000/Little-ISMS-Helper/issues/713)) ([34ce427](https://github.com/moag1000/Little-ISMS-Helper/commit/34ce427ad27eaad9f016b5bd9ea3f07621f704d0))
* **clone:** C4-C1 Klon-Funktionen — 8 entities + EntityClonerInterface ([77ce129](https://github.com/moag1000/Little-ISMS-Helper/commit/77ce129829093ef45391efa3a9576c8d1041e0d3))
* **compliance:** add CrossFrameworkLookupService for bidirectional + transitive lookup ([a94e35f](https://github.com/moag1000/Little-ISMS-Helper/commit/a94e35f7fa674dbbf5f8f1734a90e7d4707575e3))
* **compliance:** EU AI Act → full Art.X catalogue + AIACT re-key (Welle 3) ([#803](https://github.com/moag1000/Little-ISMS-Helper/issues/803)) ([53aee50](https://github.com/moag1000/Little-ISMS-Helper/commit/53aee50f69a83a0d056ffe548d0455fb7f1140ff))
* **compliance:** EU framework mapping audit toolchain + evidence-backed findings ([#756](https://github.com/moag1000/Little-ISMS-Helper/issues/756)) ([d652584](https://github.com/moag1000/Little-ISMS-Helper/commit/d652584c6d886955949da551cdabfbd2f32f75a0))
* **compliance:** EU-mapping audit Wave 1 — provenance + verified fixes ([#761](https://github.com/moag1000/Little-ISMS-Helper/issues/761)) ([d2b1aa2](https://github.com/moag1000/Little-ISMS-Helper/commit/d2b1aa229da99c46e65a7ab8d348fa22a193933d))
* **compliance:** EU-mapping Phase C — audit library YAML crosswalks ([#773](https://github.com/moag1000/Little-ISMS-Helper/issues/773)) ([32dfd5c](https://github.com/moag1000/Little-ISMS-Helper/commit/32dfd5c11becb9026d75c06c74e45c81b28b2efe))
* **compliance:** EU-mapping Wave 4+5 — audit all remaining EU frameworks + apply fixes ([#771](https://github.com/moag1000/Little-ISMS-Helper/issues/771)) ([ef1f2c1](https://github.com/moag1000/Little-ISMS-Helper/commit/ef1f2c165463e50143602e13822b38cabfc461e2))
* **compliance:** expand ISO 27005, ISO 22301 + fill GDPR DPO/consent gaps ([#800](https://github.com/moag1000/Little-ISMS-Helper/issues/800)) ([805a80d](https://github.com/moag1000/Little-ISMS-Helper/commit/805a80d93b382946f73ca20afe4002835fd5b4a9))
* **compliance:** full BSI IT-Grundschutz catalogue (360 vs 32 Anforderungen) ([#802](https://github.com/moag1000/Little-ISMS-Helper/issues/802)) ([f7a90c0](https://github.com/moag1000/Little-ISMS-Helper/commit/f7a90c0e5de0c2401f53fcc728124f786be287b5))
* **compliance:** i18n CSV/Excel headers + CsvSanitizer extraction + export smoke tests ([fdc436a](https://github.com/moag1000/Little-ISMS-Helper/commit/fdc436ae0739c88747f91b054bedf6d709c74369))
* **compliance:** mapping audit Wave 6 — full-corpus coverage + cross-regime fixes ([#775](https://github.com/moag1000/Little-ISMS-Helper/issues/775)) ([68abfdb](https://github.com/moag1000/Little-ISMS-Helper/commit/68abfdb855c637613d54975ea7b3575285c6b961))
* **compliance:** optional decompositions + mapping-quality dashboard fixes (charts/status/MQS) ([#783](https://github.com/moag1000/Little-ISMS-Helper/issues/783)) ([71cbf0a](https://github.com/moag1000/Little-ISMS-Helper/commit/71cbf0a3aa0e95a5540b3c0e370b46883591e30b))
* **compliance:** sub-requirement-level mapping decomposition (32 crosswalks, 4845 rows) + app integration ([#780](https://github.com/moag1000/Little-ISMS-Helper/issues/780)) ([448e425](https://github.com/moag1000/Little-ISMS-Helper/commit/448e425b98893530e3e1221351ad2489d152b726))
* **compliance:** wire ISO 42001 + 4 ready catalogues into framework loader ([#793](https://github.com/moag1000/Little-ISMS-Helper/issues/793)) ([6642ff8](https://github.com/moag1000/Little-ISMS-Helper/commit/6642ff8b5b184d2f63b32bd7a61d4ca8fe816b12))
* **controls:** add Wirksamkeits-Monitor route + service (ISO 27001 §9.1) ([485cef3](https://github.com/moag1000/Little-ISMS-Helper/commit/485cef3e869f99930cf2324ece4b60645ab1703b))
* **controls:** add Wirksamkeits-Monitor route + service (ISO 27001 §9.1) ([529183b](https://github.com/moag1000/Little-ISMS-Helper/commit/529183b9878cef6dda14370c23021f710ba82320))
* **controls:** add Wirksamkeits-Monitor route + service (ISO 27001 §9.1) ([87ad538](https://github.com/moag1000/Little-ISMS-Helper/commit/87ad538de6657d732d039603c054df2798baec0a))
* **controls:** merge Wirksamkeits-Monitor route + service (ISO 27001 §9.1) ([0547d06](https://github.com/moag1000/Little-ISMS-Helper/commit/0547d063127c8e8dac36e5cf02c0d1b6363dde90))
* **databreach:** migrate to fa-modal--wizard per design-system spec ([#543](https://github.com/moag1000/Little-ISMS-Helper/issues/543)) ([9c64ab5](https://github.com/moag1000/Little-ISMS-Helper/commit/9c64ab506429e2bfa608a1e46269d45ed65e6190))
* **department:** foundation entity + ProcessingActivity FK (S18 B3) ([#685](https://github.com/moag1000/Little-ISMS-Helper/issues/685)) ([370fac4](https://github.com/moag1000/Little-ISMS-Helper/commit/370fac41d5c7e723c4ede27d57b0b08f014a4d12))
* **dora:** close RT_03 data-flow ESA-taxonomy element (Bucket 6) ([#725](https://github.com/moag1000/Little-ISMS-Helper/issues/725)) ([fbd06f6](https://github.com/moag1000/Little-ISMS-Helper/commit/fbd06f63068d52b11276d04fa3f99df4df518775))
* **dora:** close RT_04 subcontractor-chain — DoraSubcontractor entity + recursive XBRL chain-walker ([#726](https://github.com/moag1000/Little-ISMS-Helper/issues/726)) ([22d751e](https://github.com/moag1000/Little-ISMS-Helper/commit/22d751eb7a0d5c0de1921327020f33d82d9aa2b7))
* **dora:** close RT_05 asset-dependency-graph in RoI XBRL exporter (Bucket 6) ([#724](https://github.com/moag1000/Little-ISMS-Helper/issues/724)) ([0fc6e16](https://github.com/moag1000/Little-ISMS-Helper/commit/0fc6e165db45b9e1df610d40f6d17131d535b56b))
* **dora:** close RT_06 decommission-plan deferred-marker (Bucket 6) ([#727](https://github.com/moag1000/Little-ISMS-Helper/issues/727)) ([788467d](https://github.com/moag1000/Little-ISMS-Helper/commit/788467dda9eaa766edfa0662fdffdbe0ad099448))
* **dora:** RoI XBRL Sprint 9 — LEI fields + ESA-taxonomy B_01/B_02/B_03 wiring ([#701](https://github.com/moag1000/Little-ISMS-Helper/issues/701)) ([c15f0f9](https://github.com/moag1000/Little-ISMS-Helper/commit/c15f0f98553bf0bab88bc38b0122b061c446cacf))
* **dora:** wire B_02.02.0140-0180 supplier SLA + audit fields in RoI XBRL ([ea8a78a](https://github.com/moag1000/Little-ISMS-Helper/commit/ea8a78aaad23718ed7c332f4d6a05c623ebdb6e3))
* **e2e:** Playwright test suite foundation (15 tests) ([#645](https://github.com/moag1000/Little-ISMS-Helper/issues/645)) ([f8a2521](https://github.com/moag1000/Little-ISMS-Helper/commit/f8a252110aa312809576968730a8aba97aa448a6))
* **form-layout:** _auto_form integration with fa-form-layout (P-2) ([#538](https://github.com/moag1000/Little-ISMS-Helper/issues/538)) ([260a50f](https://github.com/moag1000/Little-ISMS-Helper/commit/260a50f60f34eb35b77deeebc38e0bc3f1fccff7))
* **form-layout:** actually wire templates to outline-rail (post-review H-3 followup) ([#549](https://github.com/moag1000/Little-ISMS-Helper/issues/549)) ([a568284](https://github.com/moag1000/Little-ISMS-Helper/commit/a5682840b98d87f97a19517679db038fb581b78a))
* **form-layout:** Aurora outline-rail + section-cards foundation (P-1) ([#536](https://github.com/moag1000/Little-ISMS-Helper/issues/536)) ([082f6aa](https://github.com/moag1000/Little-ISMS-Helper/commit/082f6aa6cf21dbd6de065457df1dbc73c202b7fe))
* **form-layout:** migrate Settings FormTypes to fa-tabs (Tenant/User) ([#554](https://github.com/moag1000/Little-ISMS-Helper/issues/554)) ([f3083bd](https://github.com/moag1000/Little-ISMS-Helper/commit/f3083bd81db81daca7097180039398ac46bc8dee))
* **form-layout:** Sprint-A — migrate 5 fa-form-layout targets (DPIA/Risk/Audit/Policy/Control) ([#540](https://github.com/moag1000/Little-ISMS-Helper/issues/540)) ([20c8598](https://github.com/moag1000/Little-ISMS-Helper/commit/20c8598ba13f0899c2ed649ddc6781d59eedf392))
* **form-layout:** Sprint-B — migrate Supplier/ProcessingActivity/ManagementReview to outline-rail ([#541](https://github.com/moag1000/Little-ISMS-Helper/issues/541)) ([3a16b23](https://github.com/moag1000/Little-ISMS-Helper/commit/3a16b23d4048016fcba8f35ddfe61fcfb91902b1))
* **form-layout:** Sprint-C — re-enable Supplier + migrate 5 medium FormTypes (CrisisTeam/ChangeRequest/Asset/ThreatIntel/Patch) ([#544](https://github.com/moag1000/Little-ISMS-Helper/issues/544)) ([d2b166d](https://github.com/moag1000/Little-ISMS-Helper/commit/d2b166d7933755d4f553bd81a4fc84d3a142cc7c))
* **form-layout:** Sprint-D — migrate 10 medium FormTypes to outline-rail ([#553](https://github.com/moag1000/Little-ISMS-Helper/issues/553)) ([b4218de](https://github.com/moag1000/Little-ISMS-Helper/commit/b4218de0fa73181e89bc16a8e50af7fdd04b2cf9))
* **form:** close Bucket-5 deferred — SuccessCriteria + FrameworkReferences proper FormTypes ([#723](https://github.com/moag1000/Little-ISMS-Helper/issues/723)) ([3495015](https://github.com/moag1000/Little-ISMS-Helper/commit/3495015348b161a8a2a277a3f46b9fb0d85a2b02))
* **forms:** fa-form-layout coverage sweep — 6 FormTypes ([#642](https://github.com/moag1000/Little-ISMS-Helper/issues/642)) ([21fb595](https://github.com/moag1000/Little-ISMS-Helper/commit/21fb595242b9d05937b908f198baf02d90007ab1))
* **forms:** JsonStructuredType → CollectionType + EntryType (S5 Bucket 5) ([#699](https://github.com/moag1000/Little-ISMS-Helper/issues/699)) ([70afe44](https://github.com/moag1000/Little-ISMS-Helper/commit/70afe4434ce4c048bb0dd0272ea7b3d95c711d09))
* **form:** Sprint-E — SectionMap on 9 medium FormTypes (10-14 fields, flat layout retained) ([#557](https://github.com/moag1000/Little-ISMS-Helper/issues/557)) ([b31990d](https://github.com/moag1000/Little-ISMS-Helper/commit/b31990d307f19eb6f61b3a3dd885b38f2cf27b53))
* **forms:** Quick-Create foundation + 5 picker-fixes (S14 Cluster A) ([#605](https://github.com/moag1000/Little-ISMS-Helper/issues/605)) ([c99f065](https://github.com/moag1000/Little-ISMS-Helper/commit/c99f065842d7d1a0fce3e43d13c08d0986a73e67))
* **glossary:** inline ISMS-acronym tooltips for junior-ISB onboarding ([#785](https://github.com/moag1000/Little-ISMS-Helper/issues/785)) ([f88c1e3](https://github.com/moag1000/Little-ISMS-Helper/commit/f88c1e39b161d10babb020603b61493779064b1e))
* **i18n:** A4 Supplier-Norm-Bridge + A5 Lifecycle-Status-Disable-Hint (S15 bundle) ([#671](https://github.com/moag1000/Little-ISMS-Helper/issues/671)) ([1431f2c](https://github.com/moag1000/Little-ISMS-Helper/commit/1431f2ccc5c0fab563872fdb40930330a1e1e153))
* **i18n:** backfill 75 missing translation keys (Closes K-03) ([#592](https://github.com/moag1000/Little-ISMS-Helper/issues/592)) ([df1ffbb](https://github.com/moag1000/Little-ISMS-Helper/commit/df1ffbbc2773b6d4d58ff6a26eaf0d3e49b672fc))
* **i18n:** backfill 75+ missing translation keys (S12 §4-8 DoD) ([#655](https://github.com/moag1000/Little-ISMS-Helper/issues/655)) ([b429f02](https://github.com/moag1000/Little-ISMS-Helper/commit/b429f02ea5553338ea6e3b6e07b5c23331f9ffbb))
* **i18n:** backfill user/tenant/training validator keys + fix ai_agent flash domain ([#639](https://github.com/moag1000/Little-ISMS-Helper/issues/639)) ([4a4d081](https://github.com/moag1000/Little-ISMS-Helper/commit/4a4d081cd9b7ce12210863e7a44d280a3538c497))
* **i18n:** convert hardcoded EN validator messages to translation keys ([#601](https://github.com/moag1000/Little-ISMS-Helper/issues/601)) ([66ec6e3](https://github.com/moag1000/Little-ISMS-Helper/commit/66ec6e3ad935787e983ed9813d7ca219cde88234))
* **i18n:** EN-in-DE labels, placeholders, setup-9, locale help-link (S12) ([#599](https://github.com/moag1000/Little-ISMS-Helper/issues/599)) ([df0f658](https://github.com/moag1000/Little-ISMS-Helper/commit/df0f6584c5eeb5f71e02b286d4b2a83d05b956db))
* **i18n:** rename Mandant→Organisation in UI (S17 B1 Welle 1) ([#681](https://github.com/moag1000/Little-ISMS-Helper/issues/681)) ([0912cdf](https://github.com/moag1000/Little-ISMS-Helper/commit/0912cdf4dc084f7ea6788d73f8f851f945e2abde))
* **i18n:** translate audit_log/statistics + compliance/framework_dashboard headings ([#622](https://github.com/moag1000/Little-ISMS-Helper/issues/622)) ([dda715a](https://github.com/moag1000/Little-ISMS-Helper/commit/dda715ad6fe9ae12e0c71573c928b9ad23ace9ab))
* **i18n:** unify UI term to "Organisation"/"Organization" — System keeps "Tenant" ([ca5fc74](https://github.com/moag1000/Little-ISMS-Helper/commit/ca5fc74130a94f0ae90fb0ea1ddbfaaaa636e9ea))
* **i18n:** wave 12 — Training entity validators + risk-forecast anomaly labels ([#641](https://github.com/moag1000/Little-ISMS-Helper/issues/641)) ([81692ed](https://github.com/moag1000/Little-ISMS-Helper/commit/81692ed1988d6d8b7d74c53a3047fec26ee372a3))
* **i18n:** wave 13 — AI-Agent show + Compliance/BCM table headers (18 keys) ([#643](https://github.com/moag1000/Little-ISMS-Helper/issues/643)) ([7d85145](https://github.com/moag1000/Little-ISMS-Helper/commit/7d8514514f20f544a2d3644c2884c9aa647ae179))
* **i18n:** wave 9 — data_breach dashboard full i18n + remaining hero sections ([#633](https://github.com/moag1000/Little-ISMS-Helper/issues/633)) ([135fdb6](https://github.com/moag1000/Little-ISMS-Helper/commit/135fdb6f2f8e6c04f2d7c37afaa43ee40cde2147))
* **job:** P-16 AsyncJobDispatcher facade (S11/S13) ([#618](https://github.com/moag1000/Little-ISMS-Helper/issues/618)) ([199aad6](https://github.com/moag1000/Little-ISMS-Helper/commit/199aad693e90fef02b8e1e454737775095e78f3c))
* **library:** extract VDA-ISA 6 cross-framework mappings from ENX workbook ([c2b41c3](https://github.com/moag1000/Little-ISMS-Helper/commit/c2b41c3d62a6c77bb5f96920886797b977930563))
* **library:** extract VDA-ISA 6 cross-framework mappings from ENX workbook ([c994898](https://github.com/moag1000/Little-ISMS-Helper/commit/c994898cf8ee586a7ac83b43d592830cf06bf566))
* **library:** extract VDA-ISA 6 cross-framework mappings from ENX workbook ([eda736b](https://github.com/moag1000/Little-ISMS-Helper/commit/eda736bd5d6bf3dd084353692eb73487685ffaf0))
* **lifecycle:** InterestedParty (S-01) + CorrectiveAction forced-verify transition ([#603](https://github.com/moag1000/Little-ISMS-Helper/issues/603)) ([0e4c37c](https://github.com/moag1000/Little-ISMS-Helper/commit/0e4c37cb28ac195766db5c51ead2838cd7d00040))
* **lifecycle:** Phase 2 — NotificationDelivery (6 stages); Tenant deferred ([#635](https://github.com/moag1000/Little-ISMS-Helper/issues/635)) ([f5a2d3a](https://github.com/moag1000/Little-ISMS-Helper/commit/f5a2d3a920fc56ff27f041c7e98eb42424652275))
* **lifecycle:** Phase 2 — Tenant (5 stages, 4-eyes guards, derived isActive) ([#640](https://github.com/moag1000/Little-ISMS-Helper/issues/640)) ([1274c72](https://github.com/moag1000/Little-ISMS-Helper/commit/1274c721593f2bce9feaa066edd2eacc4be00d27))
* **lifecycle:** Phase 2 RBAC — Permission + Role entities ([#634](https://github.com/moag1000/Little-ISMS-Helper/issues/634)) ([2300026](https://github.com/moag1000/Little-ISMS-Helper/commit/23000262a54b4b935dcbe4a3f447146c448c6c79))
* **menu:** Wave 5 sidebar mega-menu + flyout panels + density toggle ([#738](https://github.com/moag1000/Little-ISMS-Helper/issues/738)) ([c3b5390](https://github.com/moag1000/Little-ISMS-Helper/commit/c3b53905248f66487f46a9232a10b4f21cf6177b))
* **modal-wizard:** Aurora high-stakes linear-flow modal foundation ([#537](https://github.com/moag1000/Little-ISMS-Helper/issues/537)) ([d4bb5e7](https://github.com/moag1000/Little-ISMS-Helper/commit/d4bb5e7d61804b0d3271fcebec81e6f4099f0124))
* **nis2:** add Art. 21(2) discoverability — dashboard link + mega-menu entry ([c31f92f](https://github.com/moag1000/Little-ISMS-Helper/commit/c31f92fb930930093d4710df56b88ff31e4e9f7a))
* **nis2:** add Art. 21(2) YAML fixture + idempotent loader command ([6c84b2f](https://github.com/moag1000/Little-ISMS-Helper/commit/6c84b2f7718b89307cc70e97e81d7ab2148c105e))
* **nis2:** Art. 21(2) requirements catalogue template ([9b6a297](https://github.com/moag1000/Little-ISMS-Helper/commit/9b6a297e7b3b69bcaf75b5822590205c2f6751d9))
* **nis2:** i18n keys for Art. 21(2) catalogue (DE + EN) ([9e892d9](https://github.com/moag1000/Little-ISMS-Helper/commit/9e892d9b47f2b788358045b1901c38c112bde83e))
* **nis2:** NIS2 Art. 21(2) first-class ComplianceRequirement catalogue ([b588b7d](https://github.com/moag1000/Little-ISMS-Helper/commit/b588b7d733f10016b4b7cd519a45e865e9af7dd6))
* **nis2:** Nis2Art21CoverageService + art21Requirements route ([58ee165](https://github.com/moag1000/Little-ISMS-Helper/commit/58ee1659bc2a6ae7e207e6ac5dea797a1e35ffa8))
* **norm-bridge:** P-12 rollout to BP/Document/BCM forms — ISO 9001 + 22301 references ([#614](https://github.com/moag1000/Little-ISMS-Helper/issues/614)) ([e3da7ac](https://github.com/moag1000/Little-ISMS-Helper/commit/e3da7ac3a6fae027f483c5d335872e30c8f00e4f))
* **norm-bridge:** show-page rollout for BP/Document/BCM (P-12 follow-up to [#614](https://github.com/moag1000/Little-ISMS-Helper/issues/614)) ([#617](https://github.com/moag1000/Little-ISMS-Helper/issues/617)) ([1770da9](https://github.com/moag1000/Little-ISMS-Helper/commit/1770da94bec995a0e8464a5eace15ac1487a8608))
* **norm-help:** ISO 27005 reference in Risk-Form + A.5.30 ICT-Continuity in BP-Form ([#630](https://github.com/moag1000/Little-ISMS-Helper/issues/630)) ([422d47e](https://github.com/moag1000/Little-ISMS-Helper/commit/422d47e34c7e83555e9c2f15c257da021988aa38))
* **onboarding:** ISB-tour risk step + info-tier risk-score explainer hint ([#786](https://github.com/moag1000/Little-ISMS-Helper/issues/786)) ([f4ba35b](https://github.com/moag1000/Little-ISMS-Helper/commit/f4ba35bc9432960a9d4e25fc49e05d079f1a6619))
* **owner-picker:** default to current user on new (4.11) ([#631](https://github.com/moag1000/Little-ISMS-Helper/issues/631)) ([14018fd](https://github.com/moag1000/Little-ISMS-Helper/commit/14018fd4519d8b771527a83a92e822685f49d1e1))
* **policy-gen:** append binding-parameters annex to generated policies ([#772](https://github.com/moag1000/Little-ISMS-Helper/issues/772)) ([3f53ec4](https://github.com/moag1000/Little-ISMS-Helper/commit/3f53ec473738b8809fc7b71bf8675c45cfe3ed11))
* **policy-gen:** wire policy-parameter values into document generation ([#767](https://github.com/moag1000/Little-ISMS-Helper/issues/767)) ([da19c7c](https://github.com/moag1000/Little-ISMS-Helper/commit/da19c7c39624101169ee57f04800953f50b58f02))
* **policy-params:** ParameterRegisterBuilder (cross-framework audit register) ([#765](https://github.com/moag1000/Little-ISMS-Helper/issues/765)) ([be651e9](https://github.com/moag1000/Little-ISMS-Helper/commit/be651e9ddd006cdc034bd64fb387e8dfc31d7cd4))
* **policy-params:** plan 1/6 — parameter catalog foundation ([#757](https://github.com/moag1000/Little-ISMS-Helper/issues/757)) ([b1ce8e1](https://github.com/moag1000/Little-ISMS-Helper/commit/b1ce8e12f2054036b1b0222f7b878dcdd2222bae))
* **policy-params:** plan 2/6 — industry baselines (4 sectors) ([#759](https://github.com/moag1000/Little-ISMS-Helper/issues/759)) ([7ec0dee](https://github.com/moag1000/Little-ISMS-Helper/commit/7ec0dee4b77de5a6cf0c7af21106a7424cc547b7))
* **policy-params:** plan 3/6 — framework constraints + coverage engine ([#762](https://github.com/moag1000/Little-ISMS-Helper/issues/762)) ([c38cbda](https://github.com/moag1000/Little-ISMS-Helper/commit/c38cbda8934d3ed0d2089ff989e2a310a9ceb63c))
* **policy-params:** plan 4/6 — PolicyProfileManager orchestration facade ([#763](https://github.com/moag1000/Little-ISMS-Helper/issues/763)) ([38ccd92](https://github.com/moag1000/Little-ISMS-Helper/commit/38ccd9255580e0ab598dfdad8a6eee3289407d55))
* **policy-params:** plan 5/6 — generation logic (interpolation + sections) ([#764](https://github.com/moag1000/Little-ISMS-Helper/issues/764)) ([c0cee6f](https://github.com/moag1000/Little-ISMS-Helper/commit/c0cee6f16a648c2ad0d61e1d07465646e3957f8f))
* **policy-profile:** user-facing UI — sector → params + coverage + register ([#766](https://github.com/moag1000/Little-ISMS-Helper/issues/766)) ([16a4cdd](https://github.com/moag1000/Little-ISMS-Helper/commit/16a4cdd76c9a12ac29bc2e48f264866c86496295))
* **quality:** Gate 53 — forbid renamed entity getters in templates (+ fixes) ([#779](https://github.com/moag1000/Little-ISMS-Helper/issues/779)) ([980ad4a](https://github.com/moag1000/Little-ISMS-Helper/commit/980ad4a8dda9a113c19bc46fba04a5e2c086aa8d))
* **quick-fix:** always-visible phantom-migration-skip option on pending screen ([#735](https://github.com/moag1000/Little-ISMS-Helper/issues/735)) ([c61de22](https://github.com/moag1000/Little-ISMS-Helper/commit/c61de223bae9f4bb27f5f5f04c76f2738b697a4e))
* **risk+soa:** treatmentStrategy pflicht (S-02) + applicability-toggle visual required (S-07) ([#604](https://github.com/moag1000/Little-ISMS-Helper/issues/604)) ([e6c1dea](https://github.com/moag1000/Little-ISMS-Helper/commit/e6c1deab1c37d43554e78b2e97038916cf50b701))
* **risk:** Aurora-rework Risk-Heatmap — tokens + fa-drawer + fa-empty-state ([#621](https://github.com/moag1000/Little-ISMS-Helper/issues/621)) ([7e79764](https://github.com/moag1000/Little-ISMS-Helper/commit/7e79764943d79173fa91b866b17cab2ac3db2ef6))
* **risk:** inline 5×5 mini-heatmap in Risk-Form with live-update ([#619](https://github.com/moag1000/Little-ISMS-Helper/issues/619)) ([325cd66](https://github.com/moag1000/Little-ISMS-Helper/commit/325cd66e4f3b57cb3c538952fdf28c75dba713a0))
* **risk:** live mini-heatmap in form — T6.8 UX-P1 ([#610](https://github.com/moag1000/Little-ISMS-Helper/issues/610)) ([fcc4bf3](https://github.com/moag1000/Little-ISMS-Helper/commit/fcc4bf3cd2e6b29247578c8e508342e7db725130))
* **risk:** S10 K-05/K-06 + S11 M-02/M-03 Risk-Form audit-trail + validators + threshold SSoT ([#588](https://github.com/moag1000/Little-ISMS-Helper/issues/588)) ([1633aa9](https://github.com/moag1000/Little-ISMS-Helper/commit/1633aa9104111dcf630d643f93c49fdf5f13fe49))
* **search:** add navigation aliases + expand admin/config route coverage ([ac1d1d9](https://github.com/moag1000/Little-ISMS-Helper/commit/ac1d1d968b71a3b3d64b45b652989a3c6a9b8366))
* **search:** gate entity + navigation results by active modules ([491f5f8](https://github.com/moag1000/Little-ISMS-Helper/commit/491f5f8b6c440e3547c9c274bd88b69f03d264ed))
* **search:** make global-search truly global — 25 new entity categories + navigation targets ([5cda004](https://github.com/moag1000/Little-ISMS-Helper/commit/5cda00442e759b4bfe1551d2688d485cb136ab05))
* **security:** re-auth challenge as fa-modal (multi-provider — password/SSO/SAML) ([#574](https://github.com/moag1000/Little-ISMS-Helper/issues/574)) ([b15a140](https://github.com/moag1000/Little-ISMS-Helper/commit/b15a140728cac3b785cd1ebd92ee9990a041f958))
* **soa:** gate MRIS filter behind module + tenant setting (S14+ §14) ([#657](https://github.com/moag1000/Little-ISMS-Helper/issues/657)) ([b971dc0](https://github.com/moag1000/Little-ISMS-Helper/commit/b971dc0052642cb0e5e92844e733de73f0edfa9b))
* **supplier:** LEI/NACE inline format-hint via HTML5 pattern + title (S14+ §19) ([#659](https://github.com/moag1000/Little-ISMS-Helper/issues/659)) ([60a3be8](https://github.com/moag1000/Little-ISMS-Helper/commit/60a3be87f1ff23a23d9c9b582d121db8017c356e))
* **supplier:** Wave Y.6 Symfony Workflow lifecycle ([#585](https://github.com/moag1000/Little-ISMS-Helper/issues/585)) ([f996c7c](https://github.com/moag1000/Little-ISMS-Helper/commit/f996c7c11d1348f34b2a25ccf84dac69f0d7fd01))
* **table+bce:** row-click → show as default + BCE facilitator validator ([#722](https://github.com/moag1000/Little-ISMS-Helper/issues/722)) ([26c364e](https://github.com/moag1000/Little-ISMS-Helper/commit/26c364eafc51d2d071d0f689aef325e0694d61d0))
* **table:** row-click → show as default also in legacy `_table.html.twig` ([#728](https://github.com/moag1000/Little-ISMS-Helper/issues/728)) ([b6da3f5](https://github.com/moag1000/Little-ISMS-Helper/commit/b6da3f5afcfe997b17a5e856c0a77c2fb3d802f7))
* **tabs:** Aurora settings-form tab-group foundation ([#539](https://github.com/moag1000/Little-ISMS-Helper/issues/539)) ([f00d090](https://github.com/moag1000/Little-ISMS-Helper/commit/f00d090a7535ebba05354cedd8fde02aa3658aba))
* **testing:** L1 persona-driven browser-coverage smoke ([#678](https://github.com/moag1000/Little-ISMS-Helper/issues/678)) ([332ee22](https://github.com/moag1000/Little-ISMS-Helper/commit/332ee2251cfea4003a5722f35d85614b6540a291))
* **tisax:** extract BSI IT-Grundschutz + NIST SP800-53r5 from VDA-ISA col Q ([004bd42](https://github.com/moag1000/Little-ISMS-Helper/commit/004bd423f92f4b5b77676cc938cb39583aa5a66a))
* **tisax:** extract pre-filled Reifegrad from VDA-ISA workbook into ComplianceRequirement.maturityCurrent ([#746](https://github.com/moag1000/Little-ISMS-Helper/issues/746)) ([e9abbb0](https://github.com/moag1000/Little-ISMS-Helper/commit/e9abbb0404fd3abe90f990c5df809baced546d6a))
* **tisax:** organisation-mismatch warning + Reifegrad diff/selective-overwrite, fix pre-filled Reifegrad import ([#749](https://github.com/moag1000/Little-ISMS-Helper/issues/749)) ([fb9cb25](https://github.com/moag1000/Little-ISMS-Helper/commit/fb9cb25336512a7c0850460854fc1cf7f52440ce))
* **tisax:** per-tier assessment models — IS=Reifegrad, PP=binary, DP=GDPR ([e2cbdc3](https://github.com/moag1000/Little-ISMS-Helper/commit/e2cbdc37b7ef9fc28b5f5dfa89a09a93bde00aa9))
* **tisax:** propagate per-tier assessment stats to all persona dashboards + KPI snapshots ([e32e665](https://github.com/moag1000/Little-ISMS-Helper/commit/e32e665a1442b266f7524f95d6044b95b56c3cf0))
* **tisax:** TISAX BYO VDA-ISA import wizard with Reifegrad 0-5 assessment ([7c0ab60](https://github.com/moag1000/Little-ISMS-Helper/commit/7c0ab608a8067c46d38d4234b6353c778724863f))
* **tisax:** upgrade VDA-ISA→ISO 27001:2022 mapping to authoritative 83-control coverage ([f32ab9f](https://github.com/moag1000/Little-ISMS-Helper/commit/f32ab9fc1993d9d5ae309a1409b5176f8254e878))
* **tisax:** upgrade VDA-ISA→ISO 27001:2022 mapping to authoritative 83-control coverage ([b837161](https://github.com/moag1000/Little-ISMS-Helper/commit/b837161e930605f185d2a5a5ade0ab5722da13d9))
* **tisax:** VDA-ISA 6 requirement-level metadata extraction + Schutzbedarf cascade ([819184f](https://github.com/moag1000/Little-ISMS-Helper/commit/819184f8d2c3cd063a77fa739873edd2c40e3a67))
* **training:** materials File-Upload + attendeeCount auto-sync ([#632](https://github.com/moag1000/Little-ISMS-Helper/issues/632)) ([b64f760](https://github.com/moag1000/Little-ISMS-Helper/commit/b64f76004f0d37649a95a5d776b9e77105d8e35c))
* **ui:** Aurora-refactor global-search — cyber-frame, fa-kbd, accent highlights, brand-bar ([4981b1d](https://github.com/moag1000/Little-ISMS-Helper/commit/4981b1dd417de885b8b06a9d64c1ebca9af52af6))
* **ux:** P-13 SeverityDefinitions — read-only severity-stage legend below form fields ([#609](https://github.com/moag1000/Little-ISMS-Helper/issues/609)) ([423b871](https://github.com/moag1000/Little-ISMS-Helper/commit/423b871f4b19e32ddd81700f0bd9712684ba0db5))
* **ux:** Phase 3.1 + 3.4 — menu-density persist + persona quick-switcher ([5c41e85](https://github.com/moag1000/Little-ISMS-Helper/commit/5c41e8562f175476c5e0a41a749fa98b079faaf6))
* **ux:** T6.3 — section-intro alerts for Brutto/Netto on Risk-form ([#612](https://github.com/moag1000/Little-ISMS-Helper/issues/612)) ([5b877db](https://github.com/moag1000/Little-ISMS-Helper/commit/5b877db8ab5cf35ae337055f98b851a3ca3763b8))
* **ux:** UX_SCORING sweep — T4.11/T9.10/T10.10/T2.13 quick polish ([#611](https://github.com/moag1000/Little-ISMS-Helper/issues/611)) ([77de12d](https://github.com/moag1000/Little-ISMS-Helper/commit/77de12d64a84b4a536d72e844a0b4adee0e641d5))
* **ux:** wave 10 bundle — BCP RTO/RPO context + Tenant wording + Holding-Gate ([#636](https://github.com/moag1000/Little-ISMS-Helper/issues/636)) ([e1572c2](https://github.com/moag1000/Little-ISMS-Helper/commit/e1572c226b489b41e34499380d5db978deea6513))
* **ux:** wave 11 bundle — T7.5 + monetaryValue deprecation + T17 tooltip compress ([#638](https://github.com/moag1000/Little-ISMS-Helper/issues/638)) ([aaf1a0c](https://github.com/moag1000/Little-ISMS-Helper/commit/aaf1a0c7498cfc943893796b2e54ebb73a745186))
* **ux:** wave 14 — Norm-Bridge P-12 rollout to Incident/AuditFinding/CAPA/Training/Asset ([#646](https://github.com/moag1000/Little-ISMS-Helper/issues/646)) ([429dc7d](https://github.com/moag1000/Little-ISMS-Helper/commit/429dc7df5e80165714b25b54f735b0f73b1be941))
* **ux:** wave 15 — solve remaining open UX_SCORING items (T4.2 first, more incoming) ([#647](https://github.com/moag1000/Little-ISMS-Helper/issues/647)) ([12e1ac8](https://github.com/moag1000/Little-ISMS-Helper/commit/12e1ac8c8e98c4182d9f6275e55b92e5e0eeb952))
* **ux:** wave 7 — section-intros, dashboards i18n, Junior-ISB-Audit polish (10+ items) ([#627](https://github.com/moag1000/Little-ISMS-Helper/issues/627)) ([2df2750](https://github.com/moag1000/Little-ISMS-Helper/commit/2df2750017534dc52731834aecc2c6a4ce15fa1a))
* **ux:** wave 8 — responsible_person clarity + asset-type dropdown hints ([#628](https://github.com/moag1000/Little-ISMS-Helper/issues/628)) ([4c2011e](https://github.com/moag1000/Little-ISMS-Helper/commit/4c2011ea4bdcc2ae84861063871cdea782f6635f))
* **vvt:** expose processorSuppliers in ProcessingActivityType (Closes K-02) ([#584](https://github.com/moag1000/Little-ISMS-Helper/issues/584)) ([05a538a](https://github.com/moag1000/Little-ISMS-Helper/commit/05a538ae888ce3e39b70b89289a4e6ae83a1cd1c))
* **vvt:** Joint Controller selection conditional on isJointController (Closes M-08) ([#590](https://github.com/moag1000/Little-ISMS-Helper/issues/590)) ([b4829de](https://github.com/moag1000/Little-ISMS-Helper/commit/b4829de1719d637361da26883d0733b4abd74f4a))
* **wcag+live-badges:** Phase 4.1 WCAG 2.2 AA keyboard-nav + Phase 4.4 live-badge polling ([d4c7021](https://github.com/moag1000/Little-ISMS-Helper/commit/d4c702101b7f15a216fbcd40eed54c3a0e80d65f))
* **wizard:** seed M-04/M-05/M-06 templates + wire selector on new forms ([#593](https://github.com/moag1000/Little-ISMS-Helper/issues/593)) ([2b112b9](https://github.com/moag1000/Little-ISMS-Helper/commit/2b112b9d7a4cea07441df1635688d7013085f120))


### Fixed

* **admin-hub:** 3 dead links (500/404/404) on hover-prefetch ([#692](https://github.com/moag1000/Little-ISMS-Helper/issues/692)) ([87a230f](https://github.com/moag1000/Little-ISMS-Helper/commit/87a230fb521b91d18b9f5ea4a095989e39b14130))
* **admin+email:** 4 server-500s from pre-release browser sweep + mapfile tooling ([#750](https://github.com/moag1000/Little-ISMS-Helper/issues/750)) ([44fa3ae](https://github.com/moag1000/Little-ISMS-Helper/commit/44fa3aefbe5d41068b679fe5c1e58a8d760a13a9))
* **admin:** resolveAdminScope falls back to current tenant for SUPER_ADMIN ([#719](https://github.com/moag1000/Little-ISMS-Helper/issues/719)) ([75ff462](https://github.com/moag1000/Little-ISMS-Helper/commit/75ff462b1859bfc7565f029f451d29d729159c19))
* **admin:** return 422 not 200 when re-rendering a submitted form ([#752](https://github.com/moag1000/Little-ISMS-Helper/issues/752)) ([317cc60](https://github.com/moag1000/Little-ISMS-Helper/commit/317cc60c3aaefc2be1140897136d12117d2b4793))
* **alva:** align LifecycleStuckInStatusRule keys to alva_hint.* (was global.*) ([eb3a099](https://github.com/moag1000/Little-ISMS-Helper/commit/eb3a0990ee2b6ac83529342f730405335f8b6af2))
* **alva:** pass bodyTranslationParams to titleTranslationKey ([abdc1da](https://github.com/moag1000/Little-ISMS-Helper/commit/abdc1da5f2486ec9c830590b4bf8e7e72a47a3e1))
* **analytics:** readable KPI numbers in compliance roadmap tiles ([#796](https://github.com/moag1000/Little-ISMS-Helper/issues/796)) ([b6fdc4d](https://github.com/moag1000/Little-ISMS-Helper/commit/b6fdc4dcd26839ee7e272969eecf49bfe16b044b))
* **asset:** validateOwnerSlot parity in AssetQuickType (S13) ([#623](https://github.com/moag1000/Little-ISMS-Helper/issues/623)) ([3bc2fe8](https://github.com/moag1000/Little-ISMS-Helper/commit/3bc2fe87170cc2235eee2368a249765a3ced7ef4))
* **audit-program:** remove duplicate _locale prefix from class-Route ([8d90277](https://github.com/moag1000/Little-ISMS-Helper/commit/8d9027700e14d3979089a2b706714eec3270700e))
* **audit,dora:** close 3 gaps surfaced by post-merge review ([0faeb17](https://github.com/moag1000/Little-ISMS-Helper/commit/0faeb17e0cad179b185190e8059b82c4d4589d82))
* **audit:** bulk follow-up — PII RBAC + Stimulus icons + tabs template (H-1/H-2/H-4) ([#545](https://github.com/moag1000/Little-ISMS-Helper/issues/545)) ([81cecca](https://github.com/moag1000/Little-ISMS-Helper/commit/81cecca66cae5717ca9a94ae491b831ebb68dd82))
* **audit:** render scopedAssets in audit new/edit basic_info ([#691](https://github.com/moag1000/Little-ISMS-Helper/issues/691)) ([050766b](https://github.com/moag1000/Little-ISMS-Helper/commit/050766b7d120d4def4b091167bcf50ab1c3b7675))
* **aurora:** align CSS with canonical design-system spec ([#535](https://github.com/moag1000/Little-ISMS-Helper/issues/535)) ([06b7fab](https://github.com/moag1000/Little-ISMS-Helper/commit/06b7fab69424ad11dfa7842b63aeb7444423a4dc))
* **aurora:** fa-modal.confirm() — no &lt;form&gt; when formAction omitted ([#562](https://github.com/moag1000/Little-ISMS-Helper/issues/562)) ([a5f9a85](https://github.com/moag1000/Little-ISMS-Helper/commit/a5f9a8544d47a4153fc214c5769f1014728d97dc))
* **browser:** dashboard 404 + bulkDeleteModal a11y + console-noise cleanup ([#563](https://github.com/moag1000/Little-ISMS-Helper/issues/563)) ([32e46e8](https://github.com/moag1000/Little-ISMS-Helper/commit/32e46e81764d2faa59d1015374a84696e5f97df5))
* **bulk-actions:** bar clicks broken after teleport — switch to CSS-based stacking-context escape ([#564](https://github.com/moag1000/Little-ISMS-Helper/issues/564)) ([d31f3c1](https://github.com/moag1000/Little-ISMS-Helper/commit/d31f3c13148aa3a8bbe4eb2cd0e9792dd96f7e07))
* **business-process:** make process_owner nullable to support Pattern A owners ([#704](https://github.com/moag1000/Little-ISMS-Helper/issues/704)) ([01c99e2](https://github.com/moag1000/Little-ISMS-Helper/commit/01c99e26ab2c4813b1877a644e882240248a460e))
* **charts:** drop public Chart.js CDN, use the registered app.js global ([#792](https://github.com/moag1000/Little-ISMS-Helper/issues/792)) ([b587b82](https://github.com/moag1000/Little-ISMS-Helper/commit/b587b824573cb3db96bfc24f252f55df3db2e321))
* **ci:** auto-dispatch ci.yml on release-please tag creation ([#679](https://github.com/moag1000/Little-ISMS-Helper/issues/679)) ([178d15f](https://github.com/moag1000/Little-ISMS-Helper/commit/178d15feb2fbb291219c53a8e23f09779eed553b))
* **ci:** bump Gate-23 dynamic-key prefix registry (parallel-agent drift) ([99e7520](https://github.com/moag1000/Little-ISMS-Helper/commit/99e75209ab183f79d0dcdb12294cf0b9af272477))
* **ci:** clear Gate-16 bi-* regressions + PHPUnit failures from parallel agents ([5912a0c](https://github.com/moag1000/Little-ISMS-Helper/commit/5912a0cd24cdd52dc93989c6f03c22ace2482020))
* **ci:** Gate 43 backup coverage + LifecycleStuckInStatusRule test keys ([8ae3502](https://github.com/moag1000/Little-ISMS-Helper/commit/8ae350214de804e70c9aa9e0fb6b1f43f54fcfb0))
* **ci:** grant actions:write to release-please-auto-merge ([#675](https://github.com/moag1000/Little-ISMS-Helper/issues/675)) ([8669a85](https://github.com/moag1000/Little-ISMS-Helper/commit/8669a85a107143028e8eb892182ce69ae3c77e80))
* **ci:** persist APP_SECRET to .env.dev.local for E2E ([#677](https://github.com/moag1000/Little-ISMS-Helper/issues/677)) ([074ddcf](https://github.com/moag1000/Little-ISMS-Helper/commit/074ddcfc6ba670612dfe4dd4f893f233289716d1))
* **ci:** refresh god-class baseline + voter test factory for new requestStack arg ([8e0657a](https://github.com/moag1000/Little-ISMS-Helper/commit/8e0657ab6bb155a88ac20f16432717d43cd47d38))
* **ci:** update god-class baseline after DataIntegrityService split ([5aaf8c4](https://github.com/moag1000/Little-ISMS-Helper/commit/5aaf8c417dc6f515f09dc583ea1999c80c43c88f))
* **clone:** preserve NOT NULL fields on Document + Training clones; add L2 scenarios ([e7aa29d](https://github.com/moag1000/Little-ISMS-Helper/commit/e7aa29de4e48d05e15cc86415ea3bf4cd4648e16))
* **cloners:** [@phpstan-ignore](https://github.com/phpstan-ignore) lifecycle.directSetStatus on 8 clone setStatus calls ([#731](https://github.com/moag1000/Little-ISMS-Helper/issues/731)) ([85e4fcf](https://github.com/moag1000/Little-ISMS-Helper/commit/85e4fcf9fb121d05a516ff7a3b9ee306caa4c9d8))
* **compliance-wizard:** gap-report 500 — pass effort_table + summary vars ([#754](https://github.com/moag1000/Little-ISMS-Helper/issues/754)) ([38a9f82](https://github.com/moag1000/Little-ISMS-Helper/commit/38a9f820cbac737fc3d423dcd431282b6a479e5e))
* **compliance-wizard:** proper fix for consent-coverage test (unskip) ([#548](https://github.com/moag1000/Little-ISMS-Helper/issues/548)) ([f36f64d](https://github.com/moag1000/Little-ISMS-Helper/commit/f36f64d2262676627c38d05e09be99f4d48eb789))
* **compliance:** correct NIS2 Art.21(2) sub-letters + NIS2UmsuCG §-citations ([#794](https://github.com/moag1000/Little-ISMS-Helper/issues/794)) ([be44bec](https://github.com/moag1000/Little-ISMS-Helper/commit/be44bec13fbabb6c930d7140e93e15272fbf5c60))
* **compliance:** EU-mapping Wave 2 — re-target GDPR data-subject-rights to correct ISO 27701 controls ([#768](https://github.com/moag1000/Little-ISMS-Helper/issues/768)) ([9e2f872](https://github.com/moag1000/Little-ISMS-Helper/commit/9e2f872ee22e6a3d0706408f475063e43b9946ca))
* **compliance:** EU-mapping Wave 3 — de-overstate + re-pair NIS2/DORA ([#769](https://github.com/moag1000/Little-ISMS-Helper/issues/769)) ([e119e83](https://github.com/moag1000/Little-ISMS-Helper/commit/e119e830a9112084b1eb41c99bf89d67dec24ee3))
* **compliance:** make ISO 27001 Clauses 4-10 reachable + fix C5:2026 GC criteria loss ([#798](https://github.com/moag1000/Little-ISMS-Helper/issues/798)) ([965f076](https://github.com/moag1000/Little-ISMS-Helper/commit/965f07645368892cf3eb80923bb62052c31719a5))
* **compliance:** privacy-audit corrections + resolve UNVERIFIED sub-clauses ([#781](https://github.com/moag1000/Little-ISMS-Helper/issues/781)) ([88a176f](https://github.com/moag1000/Little-ISMS-Helper/commit/88a176f888ca9e3143dfd9272ebd4e782d18d0a8))
* **compliance:** reconcile GDPR mapping IDs to catalogue scheme (de-orphan) ([#805](https://github.com/moag1000/Little-ISMS-Helper/issues/805)) ([9b29489](https://github.com/moag1000/Little-ISMS-Helper/commit/9b29489dac94682f5eebb2a4b7797fad5adb0501))
* **cs-p0:** salvage 3 fixes from quick-wins worktree ([#674](https://github.com/moag1000/Little-ISMS-Helper/issues/674)) ([8c062fa](https://github.com/moag1000/Little-ISMS-Helper/commit/8c062fafc400819e2b1b147b388337c4482f5290))
* **dashboard:** customizer modal toggles didn't persist widget on/off ([#565](https://github.com/moag1000/Little-ISMS-Helper/issues/565)) ([cd983c5](https://github.com/moag1000/Little-ISMS-Helper/commit/cd983c564dc2ef85b5f545487375246e97de0481))
* **document:** resolve /document/new GET 500 — L1+L2 sweep ([#716](https://github.com/moag1000/Little-ISMS-Helper/issues/716)) ([80dc227](https://github.com/moag1000/Little-ISMS-Helper/commit/80dc227145933786abda281518be711cb3338bb1))
* **e2e:** repair stale L2 scenarios — align field selectors with current forms ([bd66c89](https://github.com/moag1000/Little-ISMS-Helper/commit/bd66c899d23a63d888838ef62219bdc5c4135998))
* **entity:** add __toString() to Tenant to fix DoctrineType form errors ([bde1c53](https://github.com/moag1000/Little-ISMS-Helper/commit/bde1c53c1d255c48482b746339e6bcd38b6461a7))
* **entity:** add inversedBy on TrainingParticipation.training ([4525bdf](https://github.com/moag1000/Little-ISMS-Helper/commit/4525bdf6e6972f6f492302c7ab3a9b8a815195ad))
* **entity:** relax 55 DateTime setters to accept null (match nullable property) ([#706](https://github.com/moag1000/Little-ISMS-Helper/issues/706)) ([439f0e5](https://github.com/moag1000/Little-ISMS-Helper/commit/439f0e5ccb53165fe777cd72b38f351d220f4130))
* **form-layout:** always render section bodies — collapse is visual-only ([#542](https://github.com/moag1000/Little-ISMS-Helper/issues/542)) ([def9867](https://github.com/moag1000/Little-ISMS-Helper/commit/def98672c5a9a2d86a394a655025001b2b8ca880))
* **form-layout:** emit sectionsState as object, not array of single-key objects ([#561](https://github.com/moag1000/Little-ISMS-Helper/issues/561)) ([58df506](https://github.com/moag1000/Little-ISMS-Helper/commit/58df506a524d7b2edcbc94f0354f3c4e93787f14))
* **form-validation:** reveal collapsed sections + inactive tabs before focus ([#718](https://github.com/moag1000/Little-ISMS-Helper/issues/718)) ([4567431](https://github.com/moag1000/Little-ISMS-Helper/commit/4567431617e98c76661630d4074a9a56794b8235))
* **forms+console:** translations + regex + wizard targets + doc 500 + notifications ([#693](https://github.com/moag1000/Little-ISMS-Helper/issues/693)) ([3645796](https://github.com/moag1000/Little-ISMS-Helper/commit/364579661d7ffded758be4c74c0f38674a5f9dd7))
* **forms+ux:** disabled-status validation 422, purposes focusable, activity-feed empty ([#707](https://github.com/moag1000/Little-ISMS-Helper/issues/707)) ([075c934](https://github.com/moag1000/Little-ISMS-Helper/commit/075c93473dcad4ee5f391f7c319afd84ea1fe17c))
* **forms:** label-raw, risk-heatmap-extras, bc-targets/owner/sdm i18n ([#690](https://github.com/moag1000/Little-ISMS-Helper/issues/690)) ([8d4892c](https://github.com/moag1000/Little-ISMS-Helper/commit/8d4892ca65ce4d4bf7b568c758dc2c58bd479f38))
* **forms:** skip phantom sections with all module-gated-away fields ([#689](https://github.com/moag1000/Little-ISMS-Helper/issues/689)) ([ccf504b](https://github.com/moag1000/Little-ISMS-Helper/commit/ccf504b2b408b630959e0cb1168590fad1506db2))
* **forms:** unmapped fields no longer escape after submit/cancel ([#683](https://github.com/moag1000/Little-ISMS-Helper/issues/683)) ([048201c](https://github.com/moag1000/Little-ISMS-Helper/commit/048201c9092c545cfd1751ed74f656ac52fcc3ff))
* **fte-chart:** use global window.Chart instead of unmapped chart.js/auto ([#770](https://github.com/moag1000/Little-ISMS-Helper/issues/770)) ([bbace4d](https://github.com/moag1000/Little-ISMS-Helper/commit/bbace4d2e0b09607527e41311c329542faa17e25))
* **i18n+tisax:** add library.import_super_admin_only + ENX-notice keys ([dafa123](https://github.com/moag1000/Little-ISMS-Helper/commit/dafa123d72242ba766c4ea7bc8221605e5840125))
* **i18n:** add 30 missing validator translations (6 entity clusters) ([b8b452e](https://github.com/moag1000/Little-ISMS-Helper/commit/b8b452e411ca7c9f6b1b7ac93cfe573c0983ba1b))
* **i18n:** add missing web-profiler keys + remove double-translation in CoverageCheckService ([dc88209](https://github.com/moag1000/Little-ISMS-Helper/commit/dc882092c8fcd2ac172cbfcddd7549bd6a9ede0c))
* **i18n:** align validator tone to terse imperative + use English enum labels ([fd3e26b](https://github.com/moag1000/Little-ISMS-Helper/commit/fd3e26b461f56056c9411f86cb72ab91140d92e1))
* **i18n:** align validator tone to terse imperative + use English enum labels ([a371f2f](https://github.com/moag1000/Little-ISMS-Helper/commit/a371f2f5f11f50f903f2195fa00b0a3fa8c60c3a))
* **i18n:** apply DE tone + enum-label fix (companion to a371f2f5f) ([1a0cb27](https://github.com/moag1000/Little-ISMS-Helper/commit/1a0cb27f3b6235268edee0100f97951bf2dcd3a8))
* **i18n:** apply DE tone + enum-label fix (companion to a371f2f5f) ([32eb7fb](https://github.com/moag1000/Little-ISMS-Helper/commit/32eb7fb4d6d81c5cb63a7eff58ff76647d847978))
* **i18n:** asset.help.status_readonly translation ([#703](https://github.com/moag1000/Little-ISMS-Helper/issues/703)) ([b957dcd](https://github.com/moag1000/Little-ISMS-Helper/commit/b957dcd188537dee79df6acb5212494a2592d674))
* **i18n:** audit + fix awkward German translations — ISO-27001-DE wording ([5f2cbb1](https://github.com/moag1000/Little-ISMS-Helper/commit/5f2cbb1aa071389e310b06e10faee6e95d292923))
* **i18n:** audit + fix awkward German translations — ISO-27001-DE wording ([e2a025c](https://github.com/moag1000/Little-ISMS-Helper/commit/e2a025cd3bb9b3b6dbbf747d39b13e04c11f48b1))
* **i18n:** comprehensive wizard translation audit + backfill ([#702](https://github.com/moag1000/Little-ISMS-Helper/issues/702)) ([9cf641e](https://github.com/moag1000/Little-ISMS-Helper/commit/9cf641ef40e8945cb8563e55b7c88a82e13e3f2b))
* **i18n:** inline 6 GDPR Art. 6(1) legal_basis values in help text ([#662](https://github.com/moag1000/Little-ISMS-Helper/issues/662)) ([0ae96c9](https://github.com/moag1000/Little-ISMS-Helper/commit/0ae96c9603eb35149654f4569af3356088adea8b))
* **i18n:** IP communication + feedback fields — 'what if empty' help ([#663](https://github.com/moag1000/Little-ISMS-Helper/issues/663)) ([b73aa4d](https://github.com/moag1000/Little-ISMS-Helper/commit/b73aa4d79aaa026eaaf3feee565a33a8bd13a4a4))
* **i18n:** make Stimulus controllers locale-aware (audit C-4 + H-1) ([#530](https://github.com/moag1000/Little-ISMS-Helper/issues/530)) ([bd24653](https://github.com/moag1000/Little-ISMS-Helper/commit/bd246534e4d70aadade30b603a49476470c32aba))
* **i18n:** merge duplicate 'col:' blocks in tisax_isa.de.yaml assess: section ([aed5537](https://github.com/moag1000/Little-ISMS-Helper/commit/aed5537f3760241a1784b505f578e2906a14aba8))
* **i18n:** point global-search aria-label to leaf key ui.keyboard.shortcuts.title ([2914368](https://github.com/moag1000/Little-ISMS-Helper/commit/2914368eadb75140f776e63ae4ffc6e750919f75))
* **i18n:** residual_probability/impact help — empty-vs-KPI behavior ([#666](https://github.com/moag1000/Little-ISMS-Helper/issues/666)) ([aa2e05d](https://github.com/moag1000/Little-ISMS-Helper/commit/aa2e05d910ed15bbb7f6dd1cd5e2b5aa20c0bc40))
* **i18n:** route flash messages through dedicated translation domains (H-06) ([#801](https://github.com/moag1000/Little-ISMS-Helper/issues/801)) ([ff13c6b](https://github.com/moag1000/Little-ISMS-Helper/commit/ff13c6b6e693d945bc0b1d08e69beec58b653639))
* **i18n:** translate top-level 'Shareholder' EN-in-DE leftover ([#661](https://github.com/moag1000/Little-ISMS-Helper/issues/661)) ([c2993e1](https://github.com/moag1000/Little-ISMS-Helper/commit/c2993e1c936a670d281d499f75ff10538608a16f))
* **i18n:** UX Wave A — add 54 missing translation keys + fix wrong-domain refs ([#578](https://github.com/moag1000/Little-ISMS-Helper/issues/578)) ([3db57bd](https://github.com/moag1000/Little-ISMS-Helper/commit/3db57bd0b01f7cd1ec73cbaa985c7ae491a1ee94))
* **incident:** default detectedAt to now() (Closes K-01) ([#587](https://github.com/moag1000/Little-ISMS-Helper/issues/587)) ([f6da29e](https://github.com/moag1000/Little-ISMS-Helper/commit/f6da29e11678a7a4ecb97de09ff4b43c00352d8e))
* **incident:** restore &lt;form&gt; wrapper in incident/new — L2-sweep found 55 orphan inputs ([#715](https://github.com/moag1000/Little-ISMS-Helper/issues/715)) ([0aaba7d](https://github.com/moag1000/Little-ISMS-Helper/commit/0aaba7d9740b4c5d794eecdce593e8e8f6b1bc60))
* **jobs:** 7 async exports stuck at 'pending' — route through JobDispatcher (+ Gate 57) ([#806](https://github.com/moag1000/Little-ISMS-Helper/issues/806)) ([2d31a94](https://github.com/moag1000/Little-ISMS-Helper/commit/2d31a9460e76810194ceaedb3ca2d01110705e41))
* **kpi:** add missing kpi_threshold.flash.no_tenant translation + confirm tenant-gate intent ([#717](https://github.com/moag1000/Little-ISMS-Helper/issues/717)) ([12ad665](https://github.com/moag1000/Little-ISMS-Helper/commit/12ad6659b81707b6c688bc41dc275168c49911c5))
* **library-ui:** TISAX uses BYO-Wizard instead of YAML-Library-Import ([3ee115c](https://github.com/moag1000/Little-ISMS-Helper/commit/3ee115c37c54e208240dc5ada500a2c18a6ec51b))
* **library:** BYO-Wizard CTA route — was self-loop, now → app_tisax_import_disclaimer ([d999caf](https://github.com/moag1000/Little-ISMS-Helper/commit/d999caf7996a80c66c6da9c0ef88454951b26d62))
* **lifecycle:** YAML auto-progression field-name corrections (audit C-1) ([#532](https://github.com/moag1000/Little-ISMS-Helper/issues/532)) ([f660d12](https://github.com/moag1000/Little-ISMS-Helper/commit/f660d12d3e42d5125733e4dee279df8665444c72))
* **logs:** clear dev.log critical + deprecation warnings ([f1a00a5](https://github.com/moag1000/Little-ISMS-Helper/commit/f1a00a579e90e5575b750044a53039b30e8eda6a))
* **menu:** add isPartOfCorporateStructure guard to Portfolio L1 + Konzern-Reports links ([#734](https://github.com/moag1000/Little-ISMS-Helper/issues/734)) ([0e6ca7a](https://github.com/moag1000/Little-ISMS-Helper/commit/0e6ca7a7c45f9167cf9b70442dc876b6dfdf9a8c))
* **menu:** add Wave 5 missing translation keys (Bug 1) ([7ab7987](https://github.com/moag1000/Little-ISMS-Helper/commit/7ab7987e94d17b9ff30a66893101703e229a6f39))
* **menu:** flyout z-index + responsive sidebar-offset ([5458523](https://github.com/moag1000/Little-ISMS-Helper/commit/54585233289f53a3678680ee68a993dce996e216))
* **menu:** persona-followup — tree-holding-gate + tour-module-aware + MRIS-gate + CM-board ([#736](https://github.com/moag1000/Little-ISMS-Helper/issues/736)) ([1ed8dce](https://github.com/moag1000/Little-ISMS-Helper/commit/1ed8dced620aa0ac3059e7a93d434ae49528d107))
* **menu:** sb-link dark-mode background + flyout position alignment (Bug 2+3) ([acb51b8](https://github.com/moag1000/Little-ISMS-Helper/commit/acb51b8276ff23afb70d4a87206cd1138363f245))
* **modules:** mark objectives as required + remove phantom module gates ([#665](https://github.com/moag1000/Little-ISMS-Helper/issues/665)) ([6162f3c](https://github.com/moag1000/Little-ISMS-Helper/commit/6162f3c3c2de4c3d394d2bb4aa3d3a67483a1d62))
* **nav:** correct main-area highlight via single ordered nav-active resolver ([#788](https://github.com/moag1000/Little-ISMS-Helper/issues/788)) ([a5c8572](https://github.com/moag1000/Little-ISMS-Helper/commit/a5c8572460d811fb6ae652b12382db1755ed3748))
* **nav:** repair 54 breadcrumbs — dead-link keys + wrong main-area roots ([#789](https://github.com/moag1000/Little-ISMS-Helper/issues/789)) ([f44c05a](https://github.com/moag1000/Little-ISMS-Helper/commit/f44c05a4807c5e809339894402a96d6e254a3121))
* **nis2:** add ModuleGatedControllerTrait + checkModuleActive('nis2_dora') guard ([c6e8af9](https://github.com/moag1000/Little-ISMS-Helper/commit/c6e8af913a0bdc3c0195a366bb34652eb39abc4a))
* **nis2:** align Art. 21(2)(a)-(j) clauseRefs + ISO anchors to directive ([5c1b14c](https://github.com/moag1000/Little-ISMS-Helper/commit/5c1b14c30aee15c8348624d8002ec9b483e3075b))
* **nis2:** directive-correct Art. 21(2)(a)-(j) 10-letter alignment ([ae72526](https://github.com/moag1000/Little-ISMS-Helper/commit/ae7252663e3909de910d0ac85ad51c18c27b4c8b))
* **nis2:** re-align nis2-art21_to_iso27001-2022 YAML to directive-correct letters (v2) ([ee8666f](https://github.com/moag1000/Little-ISMS-Helper/commit/ee8666f99ec3e13a1f71e1451bc1df9050f134f7))
* **nis2:** re-align nis2-art21_to_iso27001-2022 YAML to directive-correct letters (v2) ([0f393c0](https://github.com/moag1000/Little-ISMS-Helper/commit/0f393c077449a0a0a2db6cc08c60a60ad7d11f55))
* **nis2:** re-align Nis2Art21CoverageService LETTER_KEY_MAP to directive-correct 10-letter grid ([411a381](https://github.com/moag1000/Little-ISMS-Helper/commit/411a3814c7f9ade99509a3f6b5ab1ad8ff3145d8))
* **nis2:** re-align Nis2Art21CoverageService LETTER_KEY_MAP to directive-correct 10-letter grid ([f5000e7](https://github.com/moag1000/Little-ISMS-Helper/commit/f5000e75454479ea374b7f04e2bc803c3bae9b26))
* **nis2:** re-key getDashboardPayload to directive-correct Art. 21(2)(a)-(j) ([64da8a1](https://github.com/moag1000/Little-ISMS-Helper/commit/64da8a175cc5760fd2125b28d37e89a3e58fb4d6))
* **nis2:** re-key getDashboardPayload to directive-correct Art. 21(2)(a)-(j) ([516deeb](https://github.com/moag1000/Little-ISMS-Helper/commit/516deeb6d56d52185a1f5bce34c8248090a2d4f6))
* **nis2:** re-key getDashboardPayload to directive-correct Art. 21(2)(a)-(j) ([6922683](https://github.com/moag1000/Little-ISMS-Helper/commit/692268342c653014e2bce04df9672b50dbb1743a))
* **nis2:** update entity Art. 21.2 comments to directive-correct letters ([d08a961](https://github.com/moag1000/Little-ISMS-Helper/commit/d08a9619077f816aac031e8fce58d9e114416379))
* **nis2:** update entity Art. 21.2 comments to directive-correct letters ([9cc8ea4](https://github.com/moag1000/Little-ISMS-Helper/commit/9cc8ea4b944adb5e9df641c69099db8e3a26cf23))
* **patch:** NotBlank validation on 5 NOT-NULL columns (prevent flush-time 500) ([#709](https://github.com/moag1000/Little-ISMS-Helper/issues/709)) ([2b7430b](https://github.com/moag1000/Little-ISMS-Helper/commit/2b7430b36759def441bbd3b02db1c85f0a52f76b))
* **patterns:** cross-codebase sweep of known bug patterns (A/B/C/H) ([#712](https://github.com/moag1000/Little-ISMS-Helper/issues/712)) ([4d3ed1b](https://github.com/moag1000/Little-ISMS-Helper/commit/4d3ed1b90ed917ca062e8594f29edbd8626f2bd2))
* **privacy:** Aurora-conform GDPR data-breach wizard modal ([#531](https://github.com/moag1000/Little-ISMS-Helper/issues/531)) ([175f2e5](https://github.com/moag1000/Little-ISMS-Helper/commit/175f2e5baaa4f9c9b5f98c612a4e96b2a87fc7a2))
* **quality:** annotate 3 generic throws with [@intentional-assertion](https://github.com/intentional-assertion) ([8d6068f](https://github.com/moag1000/Little-ISMS-Helper/commit/8d6068f8736ee79acdb5512169a1b4587f8bfcb5))
* **quality:** foundation tripped Gate 22 + Gate 43 (merged red via [#757](https://github.com/moag1000/Little-ISMS-Helper/issues/757)) ([#760](https://github.com/moag1000/Little-ISMS-Helper/issues/760)) ([84d5ac1](https://github.com/moag1000/Little-ISMS-Helper/commit/84d5ac1b74c4798db3d43c3b37e552449339f07c))
* **quick-fix:** CIDR support + validation for the Quick-Fix IP allowlist ([#777](https://github.com/moag1000/Little-ISMS-Helper/issues/777)) ([57fbed3](https://github.com/moag1000/Little-ISMS-Helper/commit/57fbed35e6a920c0bc82ef1135f5453e2dfd3045))
* **quick-fix:** make markAllPhantomDiff actually mark phantom migrations ([#776](https://github.com/moag1000/Little-ISMS-Helper/issues/776)) ([2e18666](https://github.com/moag1000/Little-ISMS-Helper/commit/2e186664caccf414c3bda2748451f3aaf1dc7ca0))
* **quick-fix:** restore phantom-diff recovery after async-job split ([#729](https://github.com/moag1000/Little-ISMS-Helper/issues/729)) ([a77e565](https://github.com/moag1000/Little-ISMS-Helper/commit/a77e56581d2ab282c8a213dc404ef4bbebf92100))
* **quick-fix:** vanilla-JS progress page appends ?failed_job_id to back-link ([#733](https://github.com/moag1000/Little-ISMS-Helper/issues/733)) ([174f5d6](https://github.com/moag1000/Little-ISMS-Helper/commit/174f5d6a860f2c033143bbe3968fe0faad44b203))
* **report+asset:** widget 500s + default asset sub-types per tenant ([#705](https://github.com/moag1000/Little-ISMS-Helper/issues/705)) ([3228410](https://github.com/moag1000/Little-ISMS-Helper/commit/3228410948b4d93a732bca7308c6ac787308d114))
* **reports:** correct stale entity field names in PDF report templates ([#774](https://github.com/moag1000/Little-ISMS-Helper/issues/774)) ([62167a6](https://github.com/moag1000/Little-ISMS-Helper/commit/62167a60b335d4d341366580e4a5e76b358d9aeb))
* **risk:** drop blanket NotNull on riskOwner — either-or with riskOwnerPerson (K-05) ([#589](https://github.com/moag1000/Little-ISMS-Helper/issues/589)) ([8b88ef4](https://github.com/moag1000/Little-ISMS-Helper/commit/8b88ef452a7c2cf8d07bcc09207a702c4db5bbf0))
* **routes:** 2 dead path() refs in production templates ([#710](https://github.com/moag1000/Little-ISMS-Helper/issues/710)) ([c7d6bb3](https://github.com/moag1000/Little-ISMS-Helper/commit/c7d6bb314d47c1dda2f98c7e821716c740c11805))
* **routes:** repair 8 dead route references found by repo-wide sweep ([6e23cca](https://github.com/moag1000/Little-ISMS-Helper/commit/6e23cca02de683c2f68aaa2278529dd70e047107))
* **routing:** explicit methods + drop trailing-slash (50+ routes) ([#516](https://github.com/moag1000/Little-ISMS-Helper/issues/516)) ([d25eed5](https://github.com/moag1000/Little-ISMS-Helper/commit/d25eed5b3b71d8625a8236a48a79f5eb4b521d31))
* **search:** render all 30 result categories (was: 5 hardcoded) ([f57e37f](https://github.com/moag1000/Little-ISMS-Helper/commit/f57e37f9e34ac4e7bb45b70fda7ed50dc8515248))
* **search:** replace invalid Aurora icon classes (32 in nav-map, 9 in JS) ([9d79d3e](https://github.com/moag1000/Little-ISMS-Helper/commit/9d79d3e8fe8706a155b5f12181ae5f815894b7ab))
* **search:** stronger ISMS icon semantics for control items ([30f37e4](https://github.com/moag1000/Little-ISMS-Helper/commit/30f37e49b04fdf4261eab7d0795fcd2ea5ef045f))
* **security:** audit pre-cert critical+high — 1C/5H/3M ([#529](https://github.com/moag1000/Little-ISMS-Helper/issues/529)) ([fbb4320](https://github.com/moag1000/Little-ISMS-Helper/commit/fbb43200acdd9cd95e76b34142aa1bf5c33f2c8c))
* **security:** CSRF + role-gating on POST forms ([403ef2c](https://github.com/moag1000/Little-ISMS-Helper/commit/403ef2cb7ef73157d2a6233daee5a82050fc1a95))
* **security:** CSRF protection for all bulk-action endpoints (audit C-1) ([#546](https://github.com/moag1000/Little-ISMS-Helper/issues/546)) ([26e946d](https://github.com/moag1000/Little-ISMS-Helper/commit/26e946d63ae7c6d77e0a58c217c583f625f5125f))
* **security:** M-4 module-gating Show-Template audit ([#523](https://github.com/moag1000/Little-ISMS-Helper/issues/523)) ([01897f8](https://github.com/moag1000/Little-ISMS-Helper/commit/01897f819914f883ff1febc4fcff69d2d1d26328))
* **security:** re-auth via entry_point — actually intercept RememberMe redirects ([#577](https://github.com/moag1000/Little-ISMS-Helper/issues/577)) ([635a627](https://github.com/moag1000/Little-ISMS-Helper/commit/635a627cbb572771c583c849aa120cbbf8a77e36))
* **security:** restore isActingAs() method body in TenantScopedAdminVoter ([4364511](https://github.com/moag1000/Little-ISMS-Helper/commit/4364511ebb3998493704cd37b2cbdf3f80dd789f))
* **security:** RiskAcceptanceVoter honors role_hierarchy ([#582](https://github.com/moag1000/Little-ISMS-Helper/issues/582) follow-up) ([#613](https://github.com/moag1000/Little-ISMS-Helper/issues/613)) ([2581c73](https://github.com/moag1000/Little-ISMS-Helper/commit/2581c731f6d791744b086c68de5931d88f62716c))
* **smoke:** controls/pdf 500 + L1 download-catch + sub-resource fail detection ([#688](https://github.com/moag1000/Little-ISMS-Helper/issues/688)) ([3ba3f36](https://github.com/moag1000/Little-ISMS-Helper/commit/3ba3f361497f6a96e76d220a314a4c5368ad5490))
* **soa:** index hang + extreme memory (root-cause + fix) ([#566](https://github.com/moag1000/Little-ISMS-Helper/issues/566)) ([1e732dd](https://github.com/moag1000/Little-ISMS-Helper/commit/1e732dd0465c23fb2310259a8d304cd93b19c50a))
* **soa:** sticky-header — migrate table to fa-table Aurora component ([#576](https://github.com/moag1000/Little-ISMS-Helper/issues/576)) ([a84d332](https://github.com/moag1000/Little-ISMS-Helper/commit/a84d3321b9a3a8cc279b054ca9981585bfdb4e98))
* **stimulus:** restore 4 false-positive deleted controllers from [#567](https://github.com/moag1000/Little-ISMS-Helper/issues/567) ([#572](https://github.com/moag1000/Little-ISMS-Helper/issues/572)) ([6baca9f](https://github.com/moag1000/Little-ISMS-Helper/commit/6baca9f6105ae6b48952dac64de9f6ad4694ebfa))
* **stimulus:** surface 4xx/5xx errors via toast (9 fetch-sites) ([#568](https://github.com/moag1000/Little-ISMS-Helper/issues/568)) ([10d119e](https://github.com/moag1000/Little-ISMS-Helper/commit/10d119e5279ad827dfb6513393374d15b1d362a3))
* **templates:** correct stale entity-getter references in email + PDF templates ([#778](https://github.com/moag1000/Little-ISMS-Helper/issues/778)) ([dc4e019](https://github.com/moag1000/Little-ISMS-Helper/commit/dc4e019b3892fc27f9a7c0d8f2e717ca2d9e539d))
* **tests:** AuditProgram 33/33 — worktree bootstrap, module-gate, YAML errors ([0a490a5](https://github.com/moag1000/Little-ISMS-Helper/commit/0a490a5e01aa2c95ab0adc5ba800e7693afa8903))
* **tests:** case-correct fixture path 'tests/fixtures' → 'tests/Fixtures' ([ce06b20](https://github.com/moag1000/Little-ISMS-Helper/commit/ce06b203dea714ad68e02ea0103c4d6c1f057be9))
* **tests:** satisfy setup_complete.lock gate in ComplianceWizardController tests ([#552](https://github.com/moag1000/Little-ISMS-Helper/issues/552)) ([d55989e](https://github.com/moag1000/Little-ISMS-Helper/commit/d55989edcd4d11490897f35de35e8693ef6b0700))
* **test:** TenantScopedAdminVoter constructor now takes 4 args (RequestStack) ([a90d98b](https://github.com/moag1000/Little-ISMS-Helper/commit/a90d98b8439a9aa39688ca997f291f5190b915c3))
* **threat-intelligence:** rename references column (reserved MySQL keyword) ([#708](https://github.com/moag1000/Little-ISMS-Helper/issues/708)) ([96b4c11](https://github.com/moag1000/Little-ISMS-Helper/commit/96b4c1137be590649ed807ed8120a99c1c63cc4c))
* **tisax+test:** fa-table headers as objects + sla-route test alignment ([25e9428](https://github.com/moag1000/Little-ISMS-Helper/commit/25e94286987d77a73b464a7e7f85aff1f0c16163))
* **tisax:** add 'Bitte wählen' placeholder + skip empty saves in Reifegrad-select ([#744](https://github.com/moag1000/Little-ISMS-Helper/issues/744)) ([dd57970](https://github.com/moag1000/Little-ISMS-Helper/commit/dd57970100836705de0284d7089fea0387204c9a))
* **tisax:** add nav entry + fix 65 missing translation keys ([2b22935](https://github.com/moag1000/Little-ISMS-Helper/commit/2b22935de0e5cfc8d81c669933b815fa2b9862c2))
* **tisax:** align extraction script + YAML to real ENX ISA 6 workbook (80 controls) ([f8d0600](https://github.com/moag1000/Little-ISMS-Helper/commit/f8d060077aca0da30d41a989cb848ea94657d4c4))
* **tisax:** correct PP tier to Reifegrad 0-5 — drop binary model remnants ([97c1b9c](https://github.com/moag1000/Little-ISMS-Helper/commit/97c1b9ceb7979f532294ee33073ab7a0a87044d0))
* **tisax:** correct VDA-ISA 6.x tier mapping, add CSRF to wizard steps, add security tests ([a6db238](https://github.com/moag1000/Little-ISMS-Helper/commit/a6db2385696d6f2b479bbab5b03577bd966e5834))
* **tisax:** correct VDA-ISA 6.x tier mapping, add CSRF to wizard steps, add security tests ([422d35b](https://github.com/moag1000/Little-ISMS-Helper/commit/422d35b3673c6e856a74986bc9b1000a8d4fe45d))
* **tisax:** correct VDA-ISA DP tier to tristate compliance (NA/OK/Nicht OK) ([da31e1a](https://github.com/moag1000/Little-ISMS-Helper/commit/da31e1aeadb3d325e6409d9eaf086f66c6557d85))
* **tisax:** critical security + important review followups ([a0be557](https://github.com/moag1000/Little-ISMS-Helper/commit/a0be5570040efa4353e6ba1ac08c8e71bffdd7e9))
* **tisax:** E2E wizard test, mapper unit tests, GDPR IP-retention purge command ([75d2fcf](https://github.com/moag1000/Little-ISMS-Helper/commit/75d2fcff1f30e779e593a128cf80b8c04cf6b512))
* **tisax:** inject CsrfTokenManagerInterface (replace nonexistent generateCsrfToken) ([b019ea6](https://github.com/moag1000/Little-ISMS-Helper/commit/b019ea6c2463dc170e427e9526bc63385cac6a63))
* **tisax:** inject CsrfTokenManagerInterface (replace nonexistent generateCsrfToken) ([21d07ce](https://github.com/moag1000/Little-ISMS-Helper/commit/21d07ce459a225c3d8615b98ae0d66fb13ad8e3e))
* **tisax:** inject CsrfTokenManagerInterface (replace nonexistent generateCsrfToken) ([451adb8](https://github.com/moag1000/Little-ISMS-Helper/commit/451adb85dcff368db98725681203e8ce26b54681))
* **tisax:** make VDA-ISA parser handle real ENX ISA 6 workbooks ([7927ad2](https://github.com/moag1000/Little-ISMS-Helper/commit/7927ad295209f3ae97dca8b732b311a449c817c0))
* **tisax:** make VDA-ISA parser handle real ENX ISA 6 workbooks ([300151e](https://github.com/moag1000/Little-ISMS-Helper/commit/300151e521a2d1cc4d60df71d50a324c9b8dc21a))
* **tisax:** promote TTL to container parameter app.tisax.license_ttl_hours ([15840d5](https://github.com/moag1000/Little-ISMS-Helper/commit/15840d55747d8c9b57546ec110f599a825f2d6e5))
* **tisax:** strip ENX-licensed content from VDA-ISA skeleton fixture (OQ-1) ([463e42d](https://github.com/moag1000/Little-ISMS-Helper/commit/463e42dcc7a75ba6c7a0ebe696bdf03af3c29fac))
* **tisax:** strip ENX-licensed content from VDA-ISA skeleton fixture (OQ-1) ([43ccd5e](https://github.com/moag1000/Little-ISMS-Helper/commit/43ccd5eba4abbbaa5b8b6fbfab65fc0f4d3b9b14))
* **tisax:** strip ENX-licensed content from VDA-ISA skeleton fixture (OQ-1) ([3b2c7a5](https://github.com/moag1000/Little-ISMS-Helper/commit/3b2c7a5b2e7ae4d543f83c4043481565e8d150bb))
* **tisax:** use valid Aurora icon names in commit diff/mismatch UI ([72ceba5](https://github.com/moag1000/Little-ISMS-Helper/commit/72ceba516d5913e6bf59ea1ea119388b43a7ce2e))
* **tour:** auto-scroll target into view before popover positioning ([#737](https://github.com/moag1000/Little-ISMS-Helper/issues/737)) ([93d0084](https://github.com/moag1000/Little-ISMS-Helper/commit/93d00847f5f285a0eab60ea79340730dccc684e5))
* **translations+security:** add 14 missing DE+EN keys + VDA-ISA DDE sanitization ([ab67435](https://github.com/moag1000/Little-ISMS-Helper/commit/ab674350f29358d067996173c95ced5f39295185))
* **turbo:** HTTP 422 on form-validation error — Admin controllers batch 1 (14 files) ([3174446](https://github.com/moag1000/Little-ISMS-Helper/commit/31744467e26dc36516a9c03b8ecf8453dea6dd5b))
* **turbo:** HTTP 422 on form-validation error — Admin controllers batch 1 (14 files) ([924846b](https://github.com/moag1000/Little-ISMS-Helper/commit/924846bc2ed9b8acc9bf2eb56f551aa74eae56e1))
* **turbo:** HTTP 422 on form-validation error — Admin controllers batch 1 (14 files) ([d2c608c](https://github.com/moag1000/Little-ISMS-Helper/commit/d2c608cc430c523a47aaca55ce7970a85c21570b))
* **turbo:** HTTP 422 on form-validation error — Admin+Core controllers batch 2 (14 files) ([1f2ae1b](https://github.com/moag1000/Little-ISMS-Helper/commit/1f2ae1bce7747a8256543c07588ae94abb06d29b))
* **turbo:** HTTP 422 on form-validation error — Admin+Core controllers batch 2 (14 files) ([c1a80da](https://github.com/moag1000/Little-ISMS-Helper/commit/c1a80da6535684892f9f8e1df59697b50dc38792))
* **turbo:** HTTP 422 on form-validation error — Admin+Core controllers batch 2 (14 files) ([efce4ee](https://github.com/moag1000/Little-ISMS-Helper/commit/efce4ee588cfa5a6aa77d98be011ff941414d7c2))
* **turbo:** HTTP 422 on form-validation error — AuditProgramController (new + edit) ([9231b47](https://github.com/moag1000/Little-ISMS-Helper/commit/9231b47e2ad1841e481d2f5e90e74b6cbeab3501))
* **turbo:** HTTP 422 on form-validation error — Compliance+Core controllers batch 3 (14 files) ([64b010c](https://github.com/moag1000/Little-ISMS-Helper/commit/64b010c80fd007428a885a2bbd246a08ef8000e4))
* **turbo:** HTTP 422 on form-validation error — Compliance+Core controllers batch 3 (14 files) ([a6922f9](https://github.com/moag1000/Little-ISMS-Helper/commit/a6922f9f13b0fddcce8ba20118457712b11931d2))
* **turbo:** HTTP 422 on form-validation error — Core+Import controllers batch 4 (14 files) ([6c43fbb](https://github.com/moag1000/Little-ISMS-Helper/commit/6c43fbbee9fb81ed2f18b152e090ab54d353d06f))
* **turbo:** HTTP 422 on form-validation error — Core+Import controllers batch 4 (14 files) ([987fdf6](https://github.com/moag1000/Little-ISMS-Helper/commit/987fdf6bcd02bd1f847a93087194e35e61054cbd))
* **turbo:** HTTP 422 on form-validation error — Risk/Settings/Misc controllers batch 5 (13 files) ([15105cd](https://github.com/moag1000/Little-ISMS-Helper/commit/15105cdcaa4fd2344670b57461106fffabe699db))
* **turbo:** HTTP 422 on form-validation error — Risk/Settings/Misc controllers batch 5 (13 files) ([53e3954](https://github.com/moag1000/Little-ISMS-Helper/commit/53e3954a29c5c456acc7afeb103185a050b5dd09))
* **turbo:** HTTP 422 on form-validation error — SsoProviderController private handleForm + JSON-error path ([6b507b7](https://github.com/moag1000/Little-ISMS-Helper/commit/6b507b73a528a4afba3a96184f0ee4d9cda13080))
* **turbo:** HTTP 422 on form-validation error — SsoProviderController private handleForm + JSON-error path ([11eb7e7](https://github.com/moag1000/Little-ISMS-Helper/commit/11eb7e7ea4d5608b35738a5a1730026c35210ec1))
* **turbo:** HTTP 422 on form-validation error — UserManagementController (new + edit) ([2cc378c](https://github.com/moag1000/Little-ISMS-Helper/commit/2cc378c0e7f84d3708efc3e95d037c5038ce1fa3))
* **twig:** correct 'not starts with' syntax in mega_menu_panel_only ([6995ce3](https://github.com/moag1000/Little-ISMS-Helper/commit/6995ce352df250762aac13a62dc54318237e4507))
* **twig:** escape nested {# #} in _auto_form docstring (leaked to UI) ([#560](https://github.com/moag1000/Little-ISMS-Helper/issues/560)) ([561c11f](https://github.com/moag1000/Little-ISMS-Helper/commit/561c11f5204a6958c5a6560ce4864598abac2b68))
* **twig:** render mfa_required_roles as joined string, not array ([5a4b58b](https://github.com/moag1000/Little-ISMS-Helper/commit/5a4b58bcfa08368b45c286c675ef77117d1f0c02))
* **ui+tisax:** flash trans, preview rows, second-import reset, register dropdown/preferences ([3e8f903](https://github.com/moag1000/Little-ISMS-Helper/commit/3e8f903a5e250c05fe727ef33e689800a9cd5e8b))
* **ui+upload:** register MegaMenuController + accept zip-MIME for xlsx ([c0e99b8](https://github.com/moag1000/Little-ISMS-Helper/commit/c0e99b88c7cdb05f30230c3a5f374fae7be7b903))
* **ui:** browser-console error cleanup (3 errors) ([#687](https://github.com/moag1000/Little-ISMS-Helper/issues/687)) ([6d9896f](https://github.com/moag1000/Little-ISMS-Helper/commit/6d9896f5fe7efa99eb1101536668db12de96c4ac))
* **ui:** eliminate FOUC by loading Aurora CSS as parallel links ([#795](https://github.com/moag1000/Little-ISMS-Helper/issues/795)) ([61afa94](https://github.com/moag1000/Little-ISMS-Helper/commit/61afa947ff572445714ac6dc67e487ed998fb77c))
* **ui:** IIFE-harden 13 in-body inline scripts against Turbo re-declare crash ([#791](https://github.com/moag1000/Little-ISMS-Helper/issues/791)) ([3f5dd5c](https://github.com/moag1000/Little-ISMS-Helper/commit/3f5dd5ca7f27790716ae589e75c24689a310f369))
* **ui:** M-6 training/show Aurora conformance (8 .card-header utility mixes) ([#519](https://github.com/moag1000/Little-ISMS-Helper/issues/519)) ([1618ecf](https://github.com/moag1000/Little-ISMS-Helper/commit/1618ecf981672c6530e28a2baa6d42d8affd1421))
* **ui:** persona quick-switcher buttons did nothing (missing controller) ([#784](https://github.com/moag1000/Little-ISMS-Helper/issues/784)) ([b23a5da](https://github.com/moag1000/Little-ISMS-Helper/commit/b23a5dad1cd48dbaba3fe22d1095461efa67a63f))
* **ui:** preferences modal opened invisibly (legacy modal-manager conflict) ([#782](https://github.com/moag1000/Little-ISMS-Helper/issues/782)) ([106afe9](https://github.com/moag1000/Little-ISMS-Helper/commit/106afe983090edda86dd99eb6aed1b3058545dfb))
* **ui:** Turbo redeclare crash + Chart.js tick explosion on mapping-quality hub ([#787](https://github.com/moag1000/Little-ISMS-Helper/issues/787)) ([4ee7a4a](https://github.com/moag1000/Little-ISMS-Helper/commit/4ee7a4adc43d3a1e76a461da61288e140fbfe8a3))
* use for-loop accumulator with object-merge to build a single ([58df506](https://github.com/moag1000/Little-ISMS-Helper/commit/58df506a524d7b2edcbc94f0354f3c4e93787f14))
* **ux-p0:** BIA-draft survival + i18n locale-mix cleanup ([#581](https://github.com/moag1000/Little-ISMS-Helper/issues/581)) ([ea7cbaf](https://github.com/moag1000/Little-ISMS-Helper/commit/ea7cbaf1dadcfe54ab7f8a7082e0ca1a1c51bd01))
* **ux-p0:** MTPD&gt;RTO validator, Risk-Decision audit-fields, score-band vocab align ([#579](https://github.com/moag1000/Little-ISMS-Helper/issues/579)) ([ed6c16e](https://github.com/moag1000/Little-ISMS-Helper/commit/ed6c16e65293700427fcb6be62d9c5f54a039545))
* **ux:** T5.2 risk-category tooltip alignment + T13.3 audit clause i18n ([#616](https://github.com/moag1000/Little-ISMS-Helper/issues/616)) ([492e088](https://github.com/moag1000/Little-ISMS-Helper/commit/492e088122b4f1be8f516c7f7d6af18338354660))
* **workflow:** remove broken create-definition CTA (route + policy violation) ([#711](https://github.com/moag1000/Little-ISMS-Helper/issues/711)) ([4727b75](https://github.com/moag1000/Little-ISMS-Helper/commit/4727b756ef5538e6accf6c5b31dc3d0f46a6a87f))


### Performance

* **base:** preload Aurora bundle to eliminate FOUC ([788ce6b](https://github.com/moag1000/Little-ISMS-Helper/commit/788ce6ba980050e5049a175e92d738c652af1c2f))
* **data-integrity:** cache findAll() in ReferenceIntegrityChecker ([b68cd74](https://github.com/moag1000/Little-ISMS-Helper/commit/b68cd74d120aecd65f3397a3a2733f0e37430466))


### Changed

* **arch:** extract SetupBaselineApplier + EntityCountAggregator, cache ReferenceIntegrityChecker findAll() ([1254813](https://github.com/moag1000/Little-ISMS-Helper/commit/12548138ea82d8ca5f43b6624607a51c9ea89dcf))
* **arch:** extract SetupBaselineApplier + EntityCountAggregator, cache ReferenceIntegrityChecker findAll() ([fb1ee11](https://github.com/moag1000/Little-ISMS-Helper/commit/fb1ee115a090e69150cd07cb834a22c106adf9f4))
* **compliance-wizard:** decompose god-class (6046 → 489 LOC, extract 5 sub-services) ([#556](https://github.com/moag1000/Little-ISMS-Helper/issues/556)) ([09bb643](https://github.com/moag1000/Little-ISMS-Helper/commit/09bb6435d631b0eee39edd9b7f4dd85c9b7c0d2a))
* **compliance:** address review followups from ComplianceController split ([023e300](https://github.com/moag1000/Little-ISMS-Helper/commit/023e3009d86e458d1cd57e091705eb46e00fc1a3))
* **compliance:** split ComplianceController god-class (2629 LOC → 3 controllers) ([c0f3668](https://github.com/moag1000/Little-ISMS-Helper/commit/c0f36682810131f925b8ee796e8320419d1ad4ec))
* **data-integrity:** address review followups ([a8adbee](https://github.com/moag1000/Little-ISMS-Helper/commit/a8adbee682dcc2525f6218462a4a7042f7b51be5))
* **data-integrity:** address review followups ([95fa65d](https://github.com/moag1000/Little-ISMS-Helper/commit/95fa65dabd1ba2184ca3f4b80d36dce5a9679f94))
* **data-integrity:** extract DuplicateFinder collaborator from DataIntegrityService ([d6866b4](https://github.com/moag1000/Little-ISMS-Helper/commit/d6866b4140e2b6c1b9b859f35d20860644dc3997))
* **data-integrity:** extract DuplicateFinder collaborator from DataIntegrityService ([3634a6e](https://github.com/moag1000/Little-ISMS-Helper/commit/3634a6e4838e3ca546244add66870e1248a0067b))
* **data-integrity:** extract EntityCountAggregator from facade ([d2fae0a](https://github.com/moag1000/Little-ISMS-Helper/commit/d2fae0a12b81f82b30a4fd19dc8c773992b51da2))
* **data-integrity:** extract HealthIssueAggregator collaborator ([b718ae3](https://github.com/moag1000/Little-ISMS-Helper/commit/b718ae330f944a1024211eb755e8ed7358e38127))
* **data-integrity:** extract OrphanFinder collaborator from DataIntegrityService ([38d7554](https://github.com/moag1000/Little-ISMS-Helper/commit/38d755425df8c8995a761e24f9ed53fdc5c80201))
* **data-integrity:** extract ReferenceIntegrityChecker collaborator ([b3af268](https://github.com/moag1000/Little-ISMS-Helper/commit/b3af26842a0e26a46b84bb86daf87aee1ec0b25b))
* **data-integrity:** extract SchemaDriftChecker collaborator ([949fd38](https://github.com/moag1000/Little-ISMS-Helper/commit/949fd38a09adc656dab674fc27b6bca734df1fb5))
* **data-integrity:** facade cleanup — replace inline fallbacks with pure delegates ([f155312](https://github.com/moag1000/Little-ISMS-Helper/commit/f155312cab3711acd5684de945ae6f01ecf6f5e8))
* **data-integrity:** split DataIntegrityService god-class into 5 collaborators ([90f8f49](https://github.com/moag1000/Little-ISMS-Helper/commit/90f8f4925c8ec3f5cfe724031dd39d228c1de6be))
* **data-integrity:** wire OrphanFinder + DuplicateFinder into DataIntegrityService facade ([f6094ca](https://github.com/moag1000/Little-ISMS-Helper/commit/f6094ca6556e1acced313c1e1522f93277980954))
* **entity:** drop 3 deprecated-since-v4 columns ([#696](https://github.com/moag1000/Little-ISMS-Helper/issues/696)) ([17be1f0](https://github.com/moag1000/Little-ISMS-Helper/commit/17be1f0c48b80fefb95d9f88c69d8748afdea4f8))
* **forms:** comprehensive sweep — sections-map parity + console-error cleanup ([#686](https://github.com/moag1000/Little-ISMS-Helper/issues/686)) ([f7c3053](https://github.com/moag1000/Little-ISMS-Helper/commit/f7c3053ca8212f5e09e592bc618ac7b07b8d74a3))
* **m-07:** god-class small-decomposition + baseline reduce (1 file) ([#527](https://github.com/moag1000/Little-ISMS-Helper/issues/527)) ([9b5ea50](https://github.com/moag1000/Little-ISMS-Helper/commit/9b5ea504882ad08aad5ed28f8a10edeae6ed06a0))
* **restore:** address review followups ([0b2a107](https://github.com/moag1000/Little-ISMS-Helper/commit/0b2a1078c8c2caaeb810b58c7a21a3fd51c8b26f))
* **restore:** address review followups ([9ab929d](https://github.com/moag1000/Little-ISMS-Helper/commit/9ab929db45c59e334f432993a1ec21260a518c98))
* **restore:** extract EntityWriter + SecretsHandler; slim facade to ~649 LOC ([e2bf6bb](https://github.com/moag1000/Little-ISMS-Helper/commit/e2bf6bbf09274cea5c4c0a1ade580572e6bcf02e))
* **restore:** extract EntityWriter + SecretsHandler; slim facade to ~649 LOC ([fcab7f0](https://github.com/moag1000/Little-ISMS-Helper/commit/fcab7f0811f1d6290681165d31818c467ff31ad7))
* **restore:** extract RestoreDataPurger + wire both collaborators (~390 LOC) ([47c2c92](https://github.com/moag1000/Little-ISMS-Helper/commit/47c2c9214fc212e8c185d5c065a2928b3afa59f5))
* **restore:** extract RestoreDataPurger + wire both collaborators (~390 LOC) ([0175a1b](https://github.com/moag1000/Little-ISMS-Helper/commit/0175a1b3a80fbbdaab4205947f6ccc28ea57b338))
* **restore:** extract RestoreValidator collaborator (~250 LOC) ([947787c](https://github.com/moag1000/Little-ISMS-Helper/commit/947787cfb07dfa870e43bbca3581cc8370cf9a25))
* **restore:** extract RestoreValidator collaborator (~250 LOC) ([52f0ee1](https://github.com/moag1000/Little-ISMS-Helper/commit/52f0ee10350f96162fda98b75933c7649f01e181))
* **restore:** split RestoreEntityWriter + dedup resetManager + export test coverage ([b98517d](https://github.com/moag1000/Little-ISMS-Helper/commit/b98517dbef30ed346228c41f56e7a97881f18125))
* **restore:** split RestoreService god-class into 5 collaborators ([abe9aee](https://github.com/moag1000/Little-ISMS-Helper/commit/abe9aee3dc87d0fa86af0045f81fc0c300538acb))
* **setup:** address DeploymentWizard split review followups ([3eb76cd](https://github.com/moag1000/Little-ISMS-Helper/commit/3eb76cd23a04db01d3f8f9d9978329e22ba35a73))
* **setup:** address DeploymentWizard split review followups ([edfb693](https://github.com/moag1000/Little-ISMS-Helper/commit/edfb6936714723dcb563edc78f7e2e9d2705ee38))
* **setup:** extract SetupBaselineApplier from SetupRecommendationEngine ([5839ad1](https://github.com/moag1000/Little-ISMS-Helper/commit/5839ad12e57603e8d963cba77ba2027105e070c7))
* **setup:** make single-industry helper methods private in SetupRecommendationEngine ([e432b34](https://github.com/moag1000/Little-ISMS-Helper/commit/e432b3439631ef363f8501d1a09c58dacb764e82))
* **setup:** split DeploymentWizardController god-class (2694→1745 LOC) ([ea07922](https://github.com/moag1000/Little-ISMS-Helper/commit/ea07922fccdffcb492adeaa2db61ab569777ba09))
* **tisax:** extract import-wizard support logic into services (god-class gate) ([c8ef39c](https://github.com/moag1000/Little-ISMS-Helper/commit/c8ef39c3b8aa492a0009fa1d8c177806842e20a0))
* **tisax:** extract TisaxConfirmationService — move em-writes out of controller ([133feeb](https://github.com/moag1000/Little-ISMS-Helper/commit/133feebd5cfb6103176382b6cc2c4f5fb309b468))


### Documentation

* add 12 ADRs, first-PR walkthrough, maintainer-handoff, and Day-1/7/30 progression guide ([851c5d1](https://github.com/moag1000/Little-ISMS-Helper/commit/851c5d16cd2950b2bafa11ff99db765513ea54c9))
* add ONBOARDING.md pointers to README and CONTRIBUTING ([9468164](https://github.com/moag1000/Little-ISMS-Helper/commit/9468164653ca73355c845239a4f90a151a435ecc))
* **adr:** accept hybrid Nonconformity-modeling — no separate entity needed ([1eb68fb](https://github.com/moag1000/Little-ISMS-Helper/commit/1eb68fbbd75baa7abbc7ab6b5897bfa82b1d91d6))
* **adr:** CAPA-Canonical-Process — consolidation plan (M-07) ([#591](https://github.com/moag1000/Little-ISMS-Helper/issues/591)) ([97918d2](https://github.com/moag1000/Little-ISMS-Helper/commit/97918d22e53a4be4591a6c7ad85973244db8af1c))
* design — policy parameter catalog + industry baselines ([#755](https://github.com/moag1000/Little-ISMS-Helper/issues/755)) ([19f88e5](https://github.com/moag1000/Little-ISMS-Helper/commit/19f88e5d8524b725017e65216d4fd3f633f59c20))
* **forms:** close H-03 — section-policy dev-warning is a standing aid, not a todo ([#804](https://github.com/moag1000/Little-ISMS-Helper/issues/804)) ([b9f3b4e](https://github.com/moag1000/Little-ISMS-Helper/commit/b9f3b4e931e678d03e169593701fe4ddc05849fe))
* multi-tenant user assignment spec (sister-org CISO case) ([#720](https://github.com/moag1000/Little-ISMS-Helper/issues/720)) ([6443f07](https://github.com/moag1000/Little-ISMS-Helper/commit/6443f079b9ea3cb4d18c8c06641e16c0a98373d1))
* **onboarding:** add co-maintainer onboarding guide set (11 files) ([a08e992](https://github.com/moag1000/Little-ISMS-Helper/commit/a08e9927d8febb3b66611c83ed27f297c8fcecc2))
* **plans:** purge completed plans, strip person-rollout + feature-roadmap ([#672](https://github.com/moag1000/Little-ISMS-Helper/issues/672)) ([d31991d](https://github.com/moag1000/Little-ISMS-Helper/commit/d31991d7db577531191b2493ed185a1c3fc37a7a))
* **release:** prep 3.9.0 — README Docker pull + version badges + 3.8 withdrawn note ([#807](https://github.com/moag1000/Little-ISMS-Helper/issues/807)) ([c34e210](https://github.com/moag1000/Little-ISMS-Helper/commit/c34e2109665312a8fba6cd06e8d635776f31c388))
* **tisax:** add ENX VDA-ISA licensing analysis + onboarding pointers ([5ae693f](https://github.com/moag1000/Little-ISMS-Helper/commit/5ae693fc489c62648d3c7b5d9e245ef9becd44d2))
* TODO-remediation-plan (42 TODOs in 7 buckets / 3 sprints) ([#694](https://github.com/moag1000/Little-ISMS-Helper/issues/694)) ([c805ecd](https://github.com/moag1000/Little-ISMS-Helper/commit/c805ecdf48dc92baed4cbdaf43caf870385c217a))

## [3.8.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.7.0...v3.8.0) (2026-05-25)

> **Zurueckgezogen.** 3.8.0 wurde als defekt zurueckgezogen (kein `v3.8.0`-Tag).
> Die hier gelisteten Aenderungen sind kumulativ in 3.9.0 enthalten -- bitte
> 3.9.0 oder neuer verwenden.


### Added

* **admin-hub:** Role-Scope Phase 2 — requiredAttribute filter + module annotations ([#462](https://github.com/moag1000/Little-ISMS-Helper/issues/462)) ([371f3da](https://github.com/moag1000/Little-ISMS-Helper/commit/371f3dab72da53eb3f7bb377f69abd03ad49db12))
* **admin:** async admin jobs via Symfony Messenger (pilot: fix-all-orphans) ([#499](https://github.com/moag1000/Little-ISMS-Helper/issues/499)) ([92ed47a](https://github.com/moag1000/Little-ISMS-Helper/commit/92ed47a156aa57bca98f4e40bf9337e90c4052f9))
* **admin:** data-repair async index + repair-POSTs + PRG-fix consolidated ([#512](https://github.com/moag1000/Little-ISMS-Helper/issues/512)) ([7f5b478](https://github.com/moag1000/Little-ISMS-Helper/commit/7f5b47825863db6e9b229dd216f6b935fd7766d3))
* **admin:** Phase 2 async admin jobs rollout ([#501](https://github.com/moag1000/Little-ISMS-Helper/issues/501)) ([0b88fad](https://github.com/moag1000/Little-ISMS-Helper/commit/0b88fad5948ca6f0bfd882ae2aedddf27b1e0997))
* **admin:** Phase 2.5 async-rollout for integrity-check + CSV exports ([#503](https://github.com/moag1000/Little-ISMS-Helper/issues/503)) ([9528f5c](https://github.com/moag1000/Little-ISMS-Helper/commit/9528f5c9678efc171fb5dfbcb619736ebb639e8e))
* **admin:** Phase 3 async-rollout for remaining export operations ([#504](https://github.com/moag1000/Little-ISMS-Helper/issues/504)) ([6be48e7](https://github.com/moag1000/Little-ISMS-Helper/commit/6be48e7415157de80e9f48744da14c19daa9f49b))
* **admin:** Symfony-native worker for shared hosting (cron + manual + health-UI) ([#505](https://github.com/moag1000/Little-ISMS-Helper/issues/505)) ([ed974a5](https://github.com/moag1000/Little-ISMS-Helper/commit/ed974a5d9705db2fddf0469593501809eae91ccf))
* **alva-hint:** coverage expansion to 30 rules ([#521](https://github.com/moag1000/Little-ISMS-Helper/issues/521)) ([b04d7be](https://github.com/moag1000/Little-ISMS-Helper/commit/b04d7be9c792a26c896e1d4edea0502848b11d8a))
* **alva:** bc_exercise.target_missed AlvaHint rule (Closes K-07) ([#583](https://github.com/moag1000/Little-ISMS-Helper/issues/583)) ([84aa793](https://github.com/moag1000/Little-ISMS-Helper/commit/84aa793958c2c01e8c7c004f46acb9c1d201ea67))
* **alva:** expand Form-Step-Inline-Hint coverage to 15+ rules across 9 FormTypes ([#644](https://github.com/moag1000/Little-ISMS-Helper/issues/644)) ([57eff17](https://github.com/moag1000/Little-ISMS-Helper/commit/57eff172ce05a0dba4b89a64bc32802282d1a90f))
* **alva:** Form-Step-Inline-Hint Pattern (P-19 expansion) ([#620](https://github.com/moag1000/Little-ISMS-Helper/issues/620)) ([34d1194](https://github.com/moag1000/Little-ISMS-Helper/commit/34d1194d1acf556490f0a17707dece1a29f1864a))
* **asset:** remove dead monetaryValue field (S14+ §15) ([#656](https://github.com/moag1000/Little-ISMS-Helper/issues/656)) ([b9d58a3](https://github.com/moag1000/Little-ISMS-Helper/commit/b9d58a37d6d6245b023f60e609830c6e0ab8b1c5))
* **audit:** C5 cluster — correlation-help + scoped-asset toggle + audit templates (S14) ([#606](https://github.com/moag1000/Little-ISMS-Helper/issues/606)) ([9a1a950](https://github.com/moag1000/Little-ISMS-Helper/commit/9a1a950a7c3402bf02bd5739787fac97aee512cf))
* **audit:** persona-driven browser-console audit (Stufe 1, capture-only) ([#570](https://github.com/moag1000/Little-ISMS-Helper/issues/570)) ([7563de6](https://github.com/moag1000/Little-ISMS-Helper/commit/7563de60a9cef08da8b906d21547a1d402b3315c))
* **aurora:** fa-modal foundation — unified modal library (confirm/settings/wizard) ([#547](https://github.com/moag1000/Little-ISMS-Helper/issues/547)) ([c9c36e8](https://github.com/moag1000/Little-ISMS-Helper/commit/c9c36e88a03372aca96a90851a8bb0e790d08de4))
* **aurora:** modal sweep wave 1 — shared partials + workflow macro (sweep 2.1 + 2.2) ([#551](https://github.com/moag1000/Little-ISMS-Helper/issues/551)) ([7a438fd](https://github.com/moag1000/Little-ISMS-Helper/commit/7a438fd8bc854c224403f4d2f6314f31eb6d002a))
* **aurora:** modal sweep wave 2 — regulatory + workflow + delete page modals (batch A/B/C) ([#555](https://github.com/moag1000/Little-ISMS-Helper/issues/555)) ([f175975](https://github.com/moag1000/Little-ISMS-Helper/commit/f175975c1311012ddb73f9ce2f1022bcba1047d9))
* **aurora:** modal sweep wave 3 — admin/export/info modals + Bootstrap.Modal() cleanup ([#558](https://github.com/moag1000/Little-ISMS-Helper/issues/558)) ([823551a](https://github.com/moag1000/Little-ISMS-Helper/commit/823551adde8284c1cf10a23e597d2a04d59a88bc))
* **aurora:** sweep wave 4 — migrate backup.html.twig custom shells to fa-modal ([#559](https://github.com/moag1000/Little-ISMS-Helper/issues/559)) ([ba0a3c1](https://github.com/moag1000/Little-ISMS-Helper/commit/ba0a3c1fc7a00af6fab1f2fc65459cae1ada8156))
* **awareness:** Cluster C — Training-Workflow + Document-Review (S14) ([#608](https://github.com/moag1000/Little-ISMS-Helper/issues/608)) ([f24566a](https://github.com/moag1000/Little-ISMS-Helper/commit/f24566aa90f4fe6160b6b567aa4edcef6cce1334))
* **bcm:** typed M2M for BusinessProcess dependencies (S14+ §17) ([#664](https://github.com/moag1000/Little-ISMS-Helper/issues/664)) ([3bb21f3](https://github.com/moag1000/Little-ISMS-Helper/commit/3bb21f3b8cc11514373773570124956e27ac2a78))
* **bcm:** validate RPO ≤ RTO ≤ MTPD recovery chain (S11 M-01) ([#658](https://github.com/moag1000/Little-ISMS-Helper/issues/658)) ([a0a3082](https://github.com/moag1000/Little-ISMS-Helper/commit/a0a3082cae387ae121931ed9891791322ef01cdb))
* **bcm:** wire regulatory + operational impact tooltips into BP help drawer (S14+ §17) ([#660](https://github.com/moag1000/Little-ISMS-Helper/issues/660)) ([0b00834](https://github.com/moag1000/Little-ISMS-Helper/commit/0b008349a2468f175b7723916769f879f67ebccd))
* **bp:** server-validate recovery chain RPO ≤ RTO ≤ MTPD ([#586](https://github.com/moag1000/Little-ISMS-Helper/issues/586)) ([4e1da05](https://github.com/moag1000/Little-ISMS-Helper/commit/4e1da05e3408928816ad31e18887e74d4b323a49))
* **bp:** tooltip drawer pattern (S14 [#17](https://github.com/moag1000/Little-ISMS-Helper/issues/17) - PR [#607](https://github.com/moag1000/Little-ISMS-Helper/issues/607) follow-up) ([#624](https://github.com/moag1000/Little-ISMS-Helper/issues/624)) ([3d04cde](https://github.com/moag1000/Little-ISMS-Helper/commit/3d04cdeb0d6308abc37e390d16a6d6e7e261eebd))
* **bulk-bar:** expand coverage to 12 additional entity lists ([#491](https://github.com/moag1000/Little-ISMS-Helper/issues/491)) ([c0a6584](https://github.com/moag1000/Little-ISMS-Helper/commit/c0a658450a836175c0589bd2779e40b4f9a9374d))
* **bulk:** bulk-delete-check for all 20 entities (real deps for top-5 + stubs for rest) ([#575](https://github.com/moag1000/Little-ISMS-Helper/issues/575)) ([433f54a](https://github.com/moag1000/Little-ISMS-Helper/commit/433f54aea7e837d3d20324c1a7f36f6ea07bcd56))
* **bulk:** full bulk-action endpoint rollout (audit C-2/C-3/CC-5) ([#534](https://github.com/moag1000/Little-ISMS-Helper/issues/534)) ([32577c5](https://github.com/moag1000/Little-ISMS-Helper/commit/32577c56f999fa99a91d7ed77761437bea722dd7))
* **capa:** auto-create CorrectiveAction from high-severity Incident with root-cause ([#597](https://github.com/moag1000/Little-ISMS-Helper/issues/597)) ([b0a0e05](https://github.com/moag1000/Little-ISMS-Helper/commit/b0a0e059fcc09ac58b856a5236aced358659e46d))
* **capa:** C4 cluster — re-loop, multi-control, lineage, due-hint (S13) ([#602](https://github.com/moag1000/Little-ISMS-Helper/issues/602)) ([0fbb8b6](https://github.com/moag1000/Little-ISMS-Helper/commit/0fbb8b6f2431560077844524050e83627bee1720))
* **capa:** M-07 Phase 1 — schema + backfill + UI filter ([#637](https://github.com/moag1000/Little-ISMS-Helper/issues/637)) ([f7ebb73](https://github.com/moag1000/Little-ISMS-Helper/commit/f7ebb73390166dafb8d35e7d930d4ef0fdf17007))
* **ci:** Gate 41 — admin controllers declare consistent role-scope guard ([#465](https://github.com/moag1000/Little-ISMS-Helper/issues/465)) ([0bd78b3](https://github.com/moag1000/Little-ISMS-Helper/commit/0bd78b3fab5be181fac6dce1be7e77f242ed81df))
* **databreach:** migrate to fa-modal--wizard per design-system spec ([#543](https://github.com/moag1000/Little-ISMS-Helper/issues/543)) ([9c64ab5](https://github.com/moag1000/Little-ISMS-Helper/commit/9c64ab506429e2bfa608a1e46269d45ed65e6190))
* **e2e:** Playwright test suite foundation (15 tests) ([#645](https://github.com/moag1000/Little-ISMS-Helper/issues/645)) ([f8a2521](https://github.com/moag1000/Little-ISMS-Helper/commit/f8a252110aa312809576968730a8aba97aa448a6))
* **form-layout:** _auto_form integration with fa-form-layout (P-2) ([#538](https://github.com/moag1000/Little-ISMS-Helper/issues/538)) ([260a50f](https://github.com/moag1000/Little-ISMS-Helper/commit/260a50f60f34eb35b77deeebc38e0bc3f1fccff7))
* **form-layout:** actually wire templates to outline-rail (post-review H-3 followup) ([#549](https://github.com/moag1000/Little-ISMS-Helper/issues/549)) ([a568284](https://github.com/moag1000/Little-ISMS-Helper/commit/a5682840b98d87f97a19517679db038fb581b78a))
* **form-layout:** Aurora outline-rail + section-cards foundation (P-1) ([#536](https://github.com/moag1000/Little-ISMS-Helper/issues/536)) ([082f6aa](https://github.com/moag1000/Little-ISMS-Helper/commit/082f6aa6cf21dbd6de065457df1dbc73c202b7fe))
* **form-layout:** migrate Settings FormTypes to fa-tabs (Tenant/User) ([#554](https://github.com/moag1000/Little-ISMS-Helper/issues/554)) ([f3083bd](https://github.com/moag1000/Little-ISMS-Helper/commit/f3083bd81db81daca7097180039398ac46bc8dee))
* **form-layout:** Sprint-A — migrate 5 fa-form-layout targets (DPIA/Risk/Audit/Policy/Control) ([#540](https://github.com/moag1000/Little-ISMS-Helper/issues/540)) ([20c8598](https://github.com/moag1000/Little-ISMS-Helper/commit/20c8598ba13f0899c2ed649ddc6781d59eedf392))
* **form-layout:** Sprint-B — migrate Supplier/ProcessingActivity/ManagementReview to outline-rail ([#541](https://github.com/moag1000/Little-ISMS-Helper/issues/541)) ([3a16b23](https://github.com/moag1000/Little-ISMS-Helper/commit/3a16b23d4048016fcba8f35ddfe61fcfb91902b1))
* **form-layout:** Sprint-C — re-enable Supplier + migrate 5 medium FormTypes (CrisisTeam/ChangeRequest/Asset/ThreatIntel/Patch) ([#544](https://github.com/moag1000/Little-ISMS-Helper/issues/544)) ([d2b166d](https://github.com/moag1000/Little-ISMS-Helper/commit/d2b166d7933755d4f553bd81a4fc84d3a142cc7c))
* **form-layout:** Sprint-D — migrate 10 medium FormTypes to outline-rail ([#553](https://github.com/moag1000/Little-ISMS-Helper/issues/553)) ([b4218de](https://github.com/moag1000/Little-ISMS-Helper/commit/b4218de0fa73181e89bc16a8e50af7fdd04b2cf9))
* **forms:** fa-form-layout coverage sweep — 6 FormTypes ([#642](https://github.com/moag1000/Little-ISMS-Helper/issues/642)) ([21fb595](https://github.com/moag1000/Little-ISMS-Helper/commit/21fb595242b9d05937b908f198baf02d90007ab1))
* **form:** Sprint-E — SectionMap on 9 medium FormTypes (10-14 fields, flat layout retained) ([#557](https://github.com/moag1000/Little-ISMS-Helper/issues/557)) ([b31990d](https://github.com/moag1000/Little-ISMS-Helper/commit/b31990d307f19eb6f61b3a3dd885b38f2cf27b53))
* **forms:** Quick-Create foundation + 5 picker-fixes (S14 Cluster A) ([#605](https://github.com/moag1000/Little-ISMS-Helper/issues/605)) ([c99f065](https://github.com/moag1000/Little-ISMS-Helper/commit/c99f065842d7d1a0fce3e43d13c08d0986a73e67))
* **i18n:** backfill 75 missing translation keys (Closes K-03) ([#592](https://github.com/moag1000/Little-ISMS-Helper/issues/592)) ([df1ffbb](https://github.com/moag1000/Little-ISMS-Helper/commit/df1ffbbc2773b6d4d58ff6a26eaf0d3e49b672fc))
* **i18n:** backfill 75+ missing translation keys (S12 §4-8 DoD) ([#655](https://github.com/moag1000/Little-ISMS-Helper/issues/655)) ([b429f02](https://github.com/moag1000/Little-ISMS-Helper/commit/b429f02ea5553338ea6e3b6e07b5c23331f9ffbb))
* **i18n:** backfill user/tenant/training validator keys + fix ai_agent flash domain ([#639](https://github.com/moag1000/Little-ISMS-Helper/issues/639)) ([4a4d081](https://github.com/moag1000/Little-ISMS-Helper/commit/4a4d081cd9b7ce12210863e7a44d280a3538c497))
* **i18n:** convert hardcoded EN validator messages to translation keys ([#601](https://github.com/moag1000/Little-ISMS-Helper/issues/601)) ([66ec6e3](https://github.com/moag1000/Little-ISMS-Helper/commit/66ec6e3ad935787e983ed9813d7ca219cde88234))
* **i18n:** EN-in-DE labels, placeholders, setup-9, locale help-link (S12) ([#599](https://github.com/moag1000/Little-ISMS-Helper/issues/599)) ([df0f658](https://github.com/moag1000/Little-ISMS-Helper/commit/df0f6584c5eeb5f71e02b286d4b2a83d05b956db))
* **i18n:** translate audit_log/statistics + compliance/framework_dashboard headings ([#622](https://github.com/moag1000/Little-ISMS-Helper/issues/622)) ([dda715a](https://github.com/moag1000/Little-ISMS-Helper/commit/dda715ad6fe9ae12e0c71573c928b9ad23ace9ab))
* **i18n:** wave 12 — Training entity validators + risk-forecast anomaly labels ([#641](https://github.com/moag1000/Little-ISMS-Helper/issues/641)) ([81692ed](https://github.com/moag1000/Little-ISMS-Helper/commit/81692ed1988d6d8b7d74c53a3047fec26ee372a3))
* **i18n:** wave 13 — AI-Agent show + Compliance/BCM table headers (18 keys) ([#643](https://github.com/moag1000/Little-ISMS-Helper/issues/643)) ([7d85145](https://github.com/moag1000/Little-ISMS-Helper/commit/7d8514514f20f544a2d3644c2884c9aa647ae179))
* **i18n:** wave 9 — data_breach dashboard full i18n + remaining hero sections ([#633](https://github.com/moag1000/Little-ISMS-Helper/issues/633)) ([135fdb6](https://github.com/moag1000/Little-ISMS-Helper/commit/135fdb6f2f8e6c04f2d7c37afaa43ee40cde2147))
* **job:** P-16 AsyncJobDispatcher facade (S11/S13) ([#618](https://github.com/moag1000/Little-ISMS-Helper/issues/618)) ([199aad6](https://github.com/moag1000/Little-ISMS-Helper/commit/199aad693e90fef02b8e1e454737775095e78f3c))
* **lifecycle-overrides:** add description columns to admin tables ([#450](https://github.com/moag1000/Little-ISMS-Helper/issues/450)) ([840f0c4](https://github.com/moag1000/Little-ISMS-Helper/commit/840f0c461f05612ca8600401de7946dac9490001))
* **lifecycle:** extend Symfony-Workflow to 10 more entities (Sprint Y.5, closes Status-Hijack surface) ([#487](https://github.com/moag1000/Little-ISMS-Helper/issues/487)) ([2b667b2](https://github.com/moag1000/Little-ISMS-Helper/commit/2b667b2b59f9c7a31517f61119dc305087bcd8e6))
* **lifecycle:** InterestedParty (S-01) + CorrectiveAction forced-verify transition ([#603](https://github.com/moag1000/Little-ISMS-Helper/issues/603)) ([0e4c37c](https://github.com/moag1000/Little-ISMS-Helper/commit/0e4c37cb28ac195766db5c51ead2838cd7d00040))
* **lifecycle:** Phase 2 — NotificationDelivery (6 stages); Tenant deferred ([#635](https://github.com/moag1000/Little-ISMS-Helper/issues/635)) ([f5a2d3a](https://github.com/moag1000/Little-ISMS-Helper/commit/f5a2d3a920fc56ff27f041c7e98eb42424652275))
* **lifecycle:** Phase 2 — Tenant (5 stages, 4-eyes guards, derived isActive) ([#640](https://github.com/moag1000/Little-ISMS-Helper/issues/640)) ([1274c72](https://github.com/moag1000/Little-ISMS-Helper/commit/1274c721593f2bce9feaa066edd2eacc4be00d27))
* **lifecycle:** Phase 2 RBAC — Permission + Role entities ([#634](https://github.com/moag1000/Little-ISMS-Helper/issues/634)) ([2300026](https://github.com/moag1000/Little-ISMS-Helper/commit/23000262a54b4b935dcbe4a3f447146c448c6c79))
* **lifecycle:** X.6 complete — migrate 3 remaining DataBreachService setStatus calls ([#451](https://github.com/moag1000/Little-ISMS-Helper/issues/451)) ([06d2503](https://github.com/moag1000/Little-ISMS-Helper/commit/06d25034ff1031447612b3248d76b2ef375f3fbe))
* **lifecycle:** Y.1 extract FieldCompletionAutoTransitionInterface ([#452](https://github.com/moag1000/Little-ISMS-Helper/issues/452)) ([d3ff664](https://github.com/moag1000/Little-ISMS-Helper/commit/d3ff664e4310e90e22df5905c7fb4794dcd8a2e2))
* **modal-wizard:** Aurora high-stakes linear-flow modal foundation ([#537](https://github.com/moag1000/Little-ISMS-Helper/issues/537)) ([d4bb5e7](https://github.com/moag1000/Little-ISMS-Helper/commit/d4bb5e7d61804b0d3271fcebec81e6f4099f0124))
* **norm-bridge:** P-12 rollout to BP/Document/BCM forms — ISO 9001 + 22301 references ([#614](https://github.com/moag1000/Little-ISMS-Helper/issues/614)) ([e3da7ac](https://github.com/moag1000/Little-ISMS-Helper/commit/e3da7ac3a6fae027f483c5d335872e30c8f00e4f))
* **norm-bridge:** show-page rollout for BP/Document/BCM (P-12 follow-up to [#614](https://github.com/moag1000/Little-ISMS-Helper/issues/614)) ([#617](https://github.com/moag1000/Little-ISMS-Helper/issues/617)) ([1770da9](https://github.com/moag1000/Little-ISMS-Helper/commit/1770da94bec995a0e8464a5eace15ac1487a8608))
* **norm-help:** ISO 27005 reference in Risk-Form + A.5.30 ICT-Continuity in BP-Form ([#630](https://github.com/moag1000/Little-ISMS-Helper/issues/630)) ([422d47e](https://github.com/moag1000/Little-ISMS-Helper/commit/422d47e34c7e83555e9c2f15c257da021988aa38))
* **owner-picker:** default to current user on new (4.11) ([#631](https://github.com/moag1000/Little-ISMS-Helper/issues/631)) ([14018fd](https://github.com/moag1000/Little-ISMS-Helper/commit/14018fd4519d8b771527a83a92e822685f49d1e1))
* **risk+soa:** treatmentStrategy pflicht (S-02) + applicability-toggle visual required (S-07) ([#604](https://github.com/moag1000/Little-ISMS-Helper/issues/604)) ([e6c1dea](https://github.com/moag1000/Little-ISMS-Helper/commit/e6c1deab1c37d43554e78b2e97038916cf50b701))
* **risk:** Aurora-rework Risk-Heatmap — tokens + fa-drawer + fa-empty-state ([#621](https://github.com/moag1000/Little-ISMS-Helper/issues/621)) ([7e79764](https://github.com/moag1000/Little-ISMS-Helper/commit/7e79764943d79173fa91b866b17cab2ac3db2ef6))
* **risk:** inline 5×5 mini-heatmap in Risk-Form with live-update ([#619](https://github.com/moag1000/Little-ISMS-Helper/issues/619)) ([325cd66](https://github.com/moag1000/Little-ISMS-Helper/commit/325cd66e4f3b57cb3c538952fdf28c75dba713a0))
* **risk:** live mini-heatmap in form — T6.8 UX-P1 ([#610](https://github.com/moag1000/Little-ISMS-Helper/issues/610)) ([fcc4bf3](https://github.com/moag1000/Little-ISMS-Helper/commit/fcc4bf3cd2e6b29247578c8e508342e7db725130))
* **risk:** S10 K-05/K-06 + S11 M-02/M-03 Risk-Form audit-trail + validators + threshold SSoT ([#588](https://github.com/moag1000/Little-ISMS-Helper/issues/588)) ([1633aa9](https://github.com/moag1000/Little-ISMS-Helper/commit/1633aa9104111dcf630d643f93c49fdf5f13fe49))
* **security:** Phase 5 — service-layer tenant filter for backups ([#472](https://github.com/moag1000/Little-ISMS-Helper/issues/472)) ([0dacfbd](https://github.com/moag1000/Little-ISMS-Helper/commit/0dacfbd1cc2cae6569cefe62846c9532fe152351))
* **security:** Phase 6 — persona-role module visibility ([#470](https://github.com/moag1000/Little-ISMS-Helper/issues/470)) ([34af07b](https://github.com/moag1000/Little-ISMS-Helper/commit/34af07be5bcf522e3c0a7cb5641ed1aff1d8e99d))
* **security:** re-auth challenge as fa-modal (multi-provider — password/SSO/SAML) ([#574](https://github.com/moag1000/Little-ISMS-Helper/issues/574)) ([b15a140](https://github.com/moag1000/Little-ISMS-Helper/commit/b15a140728cac3b785cd1ebd92ee9990a041f958))
* **security:** Role-Scope Phase 1 - TenantScopedAdminVoter foundation ([#458](https://github.com/moag1000/Little-ISMS-Helper/issues/458)) ([33ac4e3](https://github.com/moag1000/Little-ISMS-Helper/commit/33ac4e3b0c8ccc8d86f549bf0f831127e819626d))
* **security:** Role-Scope Phase 3 — AdminBackupController uses TenantScopedAdminVoter ([#463](https://github.com/moag1000/Little-ISMS-Helper/issues/463)) ([87913eb](https://github.com/moag1000/Little-ISMS-Helper/commit/87913eb80088379cd6e4cab1d549d2ec08870bbb))
* **soa:** gate MRIS filter behind module + tenant setting (S14+ §14) ([#657](https://github.com/moag1000/Little-ISMS-Helper/issues/657)) ([b971dc0](https://github.com/moag1000/Little-ISMS-Helper/commit/b971dc0052642cb0e5e92844e733de73f0edfa9b))
* **supplier:** LEI/NACE inline format-hint via HTML5 pattern + title (S14+ §19) ([#659](https://github.com/moag1000/Little-ISMS-Helper/issues/659)) ([60a3be8](https://github.com/moag1000/Little-ISMS-Helper/commit/60a3be87f1ff23a23d9c9b582d121db8017c356e))
* **supplier:** Wave Y.6 Symfony Workflow lifecycle ([#585](https://github.com/moag1000/Little-ISMS-Helper/issues/585)) ([f996c7c](https://github.com/moag1000/Little-ISMS-Helper/commit/f996c7c11d1348f34b2a25ccf84dac69f0d7fd01))
* **tabs:** Aurora settings-form tab-group foundation ([#539](https://github.com/moag1000/Little-ISMS-Helper/issues/539)) ([f00d090](https://github.com/moag1000/Little-ISMS-Helper/commit/f00d090a7535ebba05354cedd8fde02aa3658aba))
* **training:** materials File-Upload + attendeeCount auto-sync ([#632](https://github.com/moag1000/Little-ISMS-Helper/issues/632)) ([b64f760](https://github.com/moag1000/Little-ISMS-Helper/commit/b64f76004f0d37649a95a5d776b9e77105d8e35c))
* **ux:** P-13 SeverityDefinitions — read-only severity-stage legend below form fields ([#609](https://github.com/moag1000/Little-ISMS-Helper/issues/609)) ([423b871](https://github.com/moag1000/Little-ISMS-Helper/commit/423b871f4b19e32ddd81700f0bd9712684ba0db5))
* **ux:** T6.3 — section-intro alerts for Brutto/Netto on Risk-form ([#612](https://github.com/moag1000/Little-ISMS-Helper/issues/612)) ([5b877db](https://github.com/moag1000/Little-ISMS-Helper/commit/5b877db8ab5cf35ae337055f98b851a3ca3763b8))
* **ux:** UX_SCORING sweep — T4.11/T9.10/T10.10/T2.13 quick polish ([#611](https://github.com/moag1000/Little-ISMS-Helper/issues/611)) ([77de12d](https://github.com/moag1000/Little-ISMS-Helper/commit/77de12d64a84b4a536d72e844a0b4adee0e641d5))
* **ux:** wave 10 bundle — BCP RTO/RPO context + Tenant wording + Holding-Gate ([#636](https://github.com/moag1000/Little-ISMS-Helper/issues/636)) ([e1572c2](https://github.com/moag1000/Little-ISMS-Helper/commit/e1572c226b489b41e34499380d5db978deea6513))
* **ux:** wave 11 bundle — T7.5 + monetaryValue deprecation + T17 tooltip compress ([#638](https://github.com/moag1000/Little-ISMS-Helper/issues/638)) ([aaf1a0c](https://github.com/moag1000/Little-ISMS-Helper/commit/aaf1a0c7498cfc943893796b2e54ebb73a745186))
* **ux:** wave 14 — Norm-Bridge P-12 rollout to Incident/AuditFinding/CAPA/Training/Asset ([#646](https://github.com/moag1000/Little-ISMS-Helper/issues/646)) ([429dc7d](https://github.com/moag1000/Little-ISMS-Helper/commit/429dc7df5e80165714b25b54f735b0f73b1be941))
* **ux:** wave 15 — solve remaining open UX_SCORING items (T4.2 first, more incoming) ([#647](https://github.com/moag1000/Little-ISMS-Helper/issues/647)) ([12e1ac8](https://github.com/moag1000/Little-ISMS-Helper/commit/12e1ac8c8e98c4182d9f6275e55b92e5e0eeb952))
* **ux:** wave 7 — section-intros, dashboards i18n, Junior-ISB-Audit polish (10+ items) ([#627](https://github.com/moag1000/Little-ISMS-Helper/issues/627)) ([2df2750](https://github.com/moag1000/Little-ISMS-Helper/commit/2df2750017534dc52731834aecc2c6a4ce15fa1a))
* **ux:** wave 8 — responsible_person clarity + asset-type dropdown hints ([#628](https://github.com/moag1000/Little-ISMS-Helper/issues/628)) ([4c2011e](https://github.com/moag1000/Little-ISMS-Helper/commit/4c2011ea4bdcc2ae84861063871cdea782f6635f))
* **vvt:** expose processorSuppliers in ProcessingActivityType (Closes K-02) ([#584](https://github.com/moag1000/Little-ISMS-Helper/issues/584)) ([05a538a](https://github.com/moag1000/Little-ISMS-Helper/commit/05a538ae888ce3e39b70b89289a4e6ae83a1cd1c))
* **vvt:** Joint Controller selection conditional on isJointController (Closes M-08) ([#590](https://github.com/moag1000/Little-ISMS-Helper/issues/590)) ([b4829de](https://github.com/moag1000/Little-ISMS-Helper/commit/b4829de1719d637361da26883d0733b4abd74f4a))
* **wizard:** seed M-04/M-05/M-06 templates + wire selector on new forms ([#593](https://github.com/moag1000/Little-ISMS-Helper/issues/593)) ([2b112b9](https://github.com/moag1000/Little-ISMS-Helper/commit/2b112b9d7a4cea07441df1635688d7013085f120))


### Fixed

* **admin:** backup index visible to ROLE_ADMIN (was SUPER_ADMIN) ([#446](https://github.com/moag1000/Little-ISMS-Helper/issues/446)) ([e8cc296](https://github.com/moag1000/Little-ISMS-Helper/commit/e8cc296bc251b17ab98e89df0b1eee3cc569a56e))
* **asset:** validateOwnerSlot parity in AssetQuickType (S13) ([#623](https://github.com/moag1000/Little-ISMS-Helper/issues/623)) ([3bc2fe8](https://github.com/moag1000/Little-ISMS-Helper/commit/3bc2fe87170cc2235eee2368a249765a3ced7ef4))
* **audit:** bulk follow-up — PII RBAC + Stimulus icons + tabs template (H-1/H-2/H-4) ([#545](https://github.com/moag1000/Little-ISMS-Helper/issues/545)) ([81cecca](https://github.com/moag1000/Little-ISMS-Helper/commit/81cecca66cae5717ca9a94ae491b831ebb68dd82))
* **aurora-icons:** 23 alias rules for broken icons (5 lifecycle + 18 dynamic) ([#483](https://github.com/moag1000/Little-ISMS-Helper/issues/483)) ([c98a204](https://github.com/moag1000/Little-ISMS-Helper/commit/c98a204ca2ca913e2c6008eb7cbe443ff003bb1e))
* **aurora:** align CSS with canonical design-system spec ([#535](https://github.com/moag1000/Little-ISMS-Helper/issues/535)) ([06b7fab](https://github.com/moag1000/Little-ISMS-Helper/commit/06b7fab69424ad11dfa7842b63aeb7444423a4dc))
* **aurora:** fa-modal.confirm() — no &lt;form&gt; when formAction omitted ([#562](https://github.com/moag1000/Little-ISMS-Helper/issues/562)) ([a5f9a85](https://github.com/moag1000/Little-ISMS-Helper/commit/a5f9a8544d47a4153fc214c5769f1014728d97dc))
* **backup-ui:** JS syntax error blocked submit listener ([#502](https://github.com/moag1000/Little-ISMS-Helper/issues/502)) ([c6f5f3b](https://github.com/moag1000/Little-ISMS-Helper/commit/c6f5f3b625533730490ad3fdece17dac96f5be37))
* **backup:** entity-coverage completeness + Gate 43 CI guardrail ([#494](https://github.com/moag1000/Little-ISMS-Helper/issues/494)) ([d8000d1](https://github.com/moag1000/Little-ISMS-Helper/commit/d8000d1729dc3422ed60966c2e5044f3a477303c))
* **browser:** dashboard 404 + bulkDeleteModal a11y + console-noise cleanup ([#563](https://github.com/moag1000/Little-ISMS-Helper/issues/563)) ([32e46e8](https://github.com/moag1000/Little-ISMS-Helper/commit/32e46e81764d2faa59d1015374a84696e5f97df5))
* **bulk-actions:** bar clicks broken after teleport — switch to CSS-based stacking-context escape ([#564](https://github.com/moag1000/Little-ISMS-Helper/issues/564)) ([d31f3c1](https://github.com/moag1000/Little-ISMS-Helper/commit/d31f3c13148aa3a8bbe4eb2cd0e9792dd96f7e07))
* **bulk-bar:** cache bar element ref before body-teleport (Stimulus scope bug) ([#492](https://github.com/moag1000/Little-ISMS-Helper/issues/492)) ([afea5a2](https://github.com/moag1000/Little-ISMS-Helper/commit/afea5a23fa3fe1bf4b8f5ec53827141515ecfa46))
* **bulk-bar:** teleport to &lt;body&gt; on connect to escape ancestor stacking-context ([#485](https://github.com/moag1000/Little-ISMS-Helper/issues/485)) ([0b68009](https://github.com/moag1000/Little-ISMS-Helper/commit/0b68009168f51380c41182b488d90ad86fbeb232))
* **compliance-wizard:** proper fix for consent-coverage test (unskip) ([#548](https://github.com/moag1000/Little-ISMS-Helper/issues/548)) ([f36f64d](https://github.com/moag1000/Little-ISMS-Helper/commit/f36f64d2262676627c38d05e09be99f4d48eb789))
* **criticals:** batch A — route guard + form unwrap + workflow boundary + schema NULL-backfill ([#508](https://github.com/moag1000/Little-ISMS-Helper/issues/508)) ([21183f1](https://github.com/moag1000/Little-ISMS-Helper/commit/21183f13a009996c48c052dfaaa19754e7fd7b74))
* **criticals:** batch C — JSON-form safety + lifecycle fallback removal ([#509](https://github.com/moag1000/Little-ISMS-Helper/issues/509)) ([bd17520](https://github.com/moag1000/Little-ISMS-Helper/commit/bd175204c09e144636934984f360e5340b3de02f))
* **dashboard:** customizer modal toggles didn't persist widget on/off ([#565](https://github.com/moag1000/Little-ISMS-Helper/issues/565)) ([cd983c5](https://github.com/moag1000/Little-ISMS-Helper/commit/cd983c564dc2ef85b5f545487375246e97de0481))
* **data-repair:** per-iteration flush + EM-reset (rebased) ([#498](https://github.com/moag1000/Little-ISMS-Helper/issues/498)) ([a4f635d](https://github.com/moag1000/Little-ISMS-Helper/commit/a4f635d140b2e6df9f0203538c11edee7f42d629))
* **data-repair:** use Aurora _fa_feature_card for health-score KPI tiles ([#497](https://github.com/moag1000/Little-ISMS-Helper/issues/497)) ([0f80ed6](https://github.com/moag1000/Little-ISMS-Helper/commit/0f80ed61359c64d902d1ffb583ecf025c7f4c1a1))
* **form-layout:** always render section bodies — collapse is visual-only ([#542](https://github.com/moag1000/Little-ISMS-Helper/issues/542)) ([def9867](https://github.com/moag1000/Little-ISMS-Helper/commit/def98672c5a9a2d86a394a655025001b2b8ca880))
* **form-layout:** emit sectionsState as object, not array of single-key objects ([#561](https://github.com/moag1000/Little-ISMS-Helper/issues/561)) ([58df506](https://github.com/moag1000/Little-ISMS-Helper/commit/58df506a524d7b2edcbc94f0354f3c4e93787f14))
* **i18n:** inline 6 GDPR Art. 6(1) legal_basis values in help text ([#662](https://github.com/moag1000/Little-ISMS-Helper/issues/662)) ([0ae96c9](https://github.com/moag1000/Little-ISMS-Helper/commit/0ae96c9603eb35149654f4569af3356088adea8b))
* **i18n:** IP communication + feedback fields — 'what if empty' help ([#663](https://github.com/moag1000/Little-ISMS-Helper/issues/663)) ([b73aa4d](https://github.com/moag1000/Little-ISMS-Helper/commit/b73aa4d79aaa026eaaf3feee565a33a8bd13a4a4))
* **i18n:** make Stimulus controllers locale-aware (audit C-4 + H-1) ([#530](https://github.com/moag1000/Little-ISMS-Helper/issues/530)) ([bd24653](https://github.com/moag1000/Little-ISMS-Helper/commit/bd246534e4d70aadade30b603a49476470c32aba))
* **i18n:** translate top-level 'Shareholder' EN-in-DE leftover ([#661](https://github.com/moag1000/Little-ISMS-Helper/issues/661)) ([c2993e1](https://github.com/moag1000/Little-ISMS-Helper/commit/c2993e1c936a670d281d499f75ff10538608a16f))
* **i18n:** UX Wave A — add 54 missing translation keys + fix wrong-domain refs ([#578](https://github.com/moag1000/Little-ISMS-Helper/issues/578)) ([3db57bd](https://github.com/moag1000/Little-ISMS-Helper/commit/3db57bd0b01f7cd1ec73cbaa985c7ae491a1ee94))
* **incident:** default detectedAt to now() (Closes K-01) ([#587](https://github.com/moag1000/Little-ISMS-Helper/issues/587)) ([f6da29e](https://github.com/moag1000/Little-ISMS-Helper/commit/f6da29e11678a7a4ecb97de09ff4b43c00352d8e))
* **lifecycle:** close FormType Status-Hijack + add FourEyesValidator (incl. KMU single-user escape) ([#481](https://github.com/moag1000/Little-ISMS-Helper/issues/481)) ([fecc3bd](https://github.com/moag1000/Little-ISMS-Helper/commit/fecc3bd07f5556936a9e6b65471271b91f976fd3))
* **lifecycle:** YAML auto-progression field-name corrections (audit C-1) ([#532](https://github.com/moag1000/Little-ISMS-Helper/issues/532)) ([f660d12](https://github.com/moag1000/Little-ISMS-Helper/commit/f660d12d3e42d5125733e4dee279df8665444c72))
* **modules:** mark objectives as required + remove phantom module gates ([#665](https://github.com/moag1000/Little-ISMS-Helper/issues/665)) ([6162f3c](https://github.com/moag1000/Little-ISMS-Helper/commit/6162f3c3c2de4c3d394d2bb4aa3d3a67483a1d62))
* **privacy:** Aurora-conform GDPR data-breach wizard modal ([#531](https://github.com/moag1000/Little-ISMS-Helper/issues/531)) ([175f2e5](https://github.com/moag1000/Little-ISMS-Helper/commit/175f2e5baaa4f9c9b5f98c612a4e96b2a87fc7a2))
* **privacy:** redact filesystem paths + PII in monitoring/health + screenshots ([#500](https://github.com/moag1000/Little-ISMS-Helper/issues/500)) ([ea2bcaa](https://github.com/moag1000/Little-ISMS-Helper/commit/ea2bcaa903b9003822a5887192add2ae7ab6b275))
* **risk:** drop blanket NotNull on riskOwner — either-or with riskOwnerPerson (K-05) ([#589](https://github.com/moag1000/Little-ISMS-Helper/issues/589)) ([8b88ef4](https://github.com/moag1000/Little-ISMS-Helper/commit/8b88ef452a7c2cf8d07bcc09207a702c4db5bbf0))
* **routing:** explicit methods + drop trailing-slash (50+ routes) ([#516](https://github.com/moag1000/Little-ISMS-Helper/issues/516)) ([d25eed5](https://github.com/moag1000/Little-ISMS-Helper/commit/d25eed5b3b71d8625a8236a48a79f5eb4b521d31))
* **schema-reconcile:** disable FK checks during batch (release blocker) ([#460](https://github.com/moag1000/Little-ISMS-Helper/issues/460)) ([f5121cc](https://github.com/moag1000/Little-ISMS-Helper/commit/f5121cc2111d10a2012c9d120b5cc2bfe26bee1f))
* **schema-reconcile:** errno 150/1822 swallow + multi-pass convergence ([#461](https://github.com/moag1000/Little-ISMS-Helper/issues/461)) ([60a9549](https://github.com/moag1000/Little-ISMS-Helper/commit/60a9549b9216e3a88630346c3e5716ccdd3ad5ae))
* **schema-reconcile:** phantom-drift detection + auto-marked visibility ([#464](https://github.com/moag1000/Little-ISMS-Helper/issues/464)) ([cc5e8ca](https://github.com/moag1000/Little-ISMS-Helper/commit/cc5e8cab1605921feebd25f0138e8836fe998bfd))
* **schema-reconcile:** swallow MySQL 1091/1176 'FK/INDEX already absent' errors ([#459](https://github.com/moag1000/Little-ISMS-Helper/issues/459)) ([24aebde](https://github.com/moag1000/Little-ISMS-Helper/commit/24aebde8ac0dcd9d427eebbb5a1fccac059ed8b8))
* **schema-reconcile:** widen DBAL exception catch + expose auto-mark failures ([#484](https://github.com/moag1000/Little-ISMS-Helper/issues/484)) ([3cdb0be](https://github.com/moag1000/Little-ISMS-Helper/commit/3cdb0be29a6a7ac5903dd77f1f554023f1cdc552))
* **security:** audit pre-cert critical+high — 1C/5H/3M ([#529](https://github.com/moag1000/Little-ISMS-Helper/issues/529)) ([fbb4320](https://github.com/moag1000/Little-ISMS-Helper/commit/fbb43200acdd9cd95e76b34142aa1bf5c33f2c8c))
* **security:** CSRF coverage on 18 mutation endpoints (C-04 batch B) ([#510](https://github.com/moag1000/Little-ISMS-Helper/issues/510)) ([d1642a8](https://github.com/moag1000/Little-ISMS-Helper/commit/d1642a8381a82a4c41eeae7b70283940a81c461f))
* **security:** CSRF protection for all bulk-action endpoints (audit C-1) ([#546](https://github.com/moag1000/Little-ISMS-Helper/issues/546)) ([26e946d](https://github.com/moag1000/Little-ISMS-Helper/commit/26e946d63ae7c6d77e0a58c217c583f625f5125f))
* **security:** downgrade IS_AUTHENTICATED_FULLY → REMEMBERED for token-auth users ([#493](https://github.com/moag1000/Little-ISMS-Helper/issues/493)) ([9110d93](https://github.com/moag1000/Little-ISMS-Helper/commit/9110d9363ee5e731255c55b28ec25fae8c22be26))
* **security:** H-03 auto-form whitelist (71 templates → 11 fixed, dev-warn rest) ([#515](https://github.com/moag1000/Little-ISMS-Helper/issues/515)) ([5a0aed0](https://github.com/moag1000/Little-ISMS-Helper/commit/5a0aed02944678f3153188962e3d15b0071b1913))
* **security:** M-4 module-gating Show-Template audit ([#523](https://github.com/moag1000/Little-ISMS-Helper/issues/523)) ([01897f8](https://github.com/moag1000/Little-ISMS-Helper/commit/01897f819914f883ff1febc4fcff69d2d1d26328))
* **security:** re-auth via entry_point — actually intercept RememberMe redirects ([#577](https://github.com/moag1000/Little-ISMS-Helper/issues/577)) ([635a627](https://github.com/moag1000/Little-ISMS-Helper/commit/635a627cbb572771c583c849aa120cbbf8a77e36))
* **security:** RiskAcceptanceVoter honors role_hierarchy ([#582](https://github.com/moag1000/Little-ISMS-Helper/issues/582) follow-up) ([#613](https://github.com/moag1000/Little-ISMS-Helper/issues/613)) ([2581c73](https://github.com/moag1000/Little-ISMS-Helper/commit/2581c731f6d791744b086c68de5931d88f62716c))
* **soa:** index hang + extreme memory (root-cause + fix) ([#566](https://github.com/moag1000/Little-ISMS-Helper/issues/566)) ([1e732dd](https://github.com/moag1000/Little-ISMS-Helper/commit/1e732dd0465c23fb2310259a8d304cd93b19c50a))
* **soa:** sticky-header — migrate table to fa-table Aurora component ([#576](https://github.com/moag1000/Little-ISMS-Helper/issues/576)) ([a84d332](https://github.com/moag1000/Little-ISMS-Helper/commit/a84d3321b9a3a8cc279b054ca9981585bfdb4e98))
* **status-enum:** YAML ↔ Form ↔ Enum drift reconciliation (7 entities) ([#466](https://github.com/moag1000/Little-ISMS-Helper/issues/466)) ([cefae03](https://github.com/moag1000/Little-ISMS-Helper/commit/cefae03488f91701a1e0483165c4b37b1e97add3))
* **stimulus:** restore 4 false-positive deleted controllers from [#567](https://github.com/moag1000/Little-ISMS-Helper/issues/567) ([#572](https://github.com/moag1000/Little-ISMS-Helper/issues/572)) ([6baca9f](https://github.com/moag1000/Little-ISMS-Helper/commit/6baca9f6105ae6b48952dac64de9f6ad4694ebfa))
* **stimulus:** surface 4xx/5xx errors via toast (9 fetch-sites) ([#568](https://github.com/moag1000/Little-ISMS-Helper/issues/568)) ([10d119e](https://github.com/moag1000/Little-ISMS-Helper/commit/10d119e5279ad827dfb6513393374d15b1d362a3))
* **tests:** satisfy setup_complete.lock gate in ComplianceWizardController tests ([#552](https://github.com/moag1000/Little-ISMS-Helper/issues/552)) ([d55989e](https://github.com/moag1000/Little-ISMS-Helper/commit/d55989edcd4d11490897f35de35e8693ef6b0700))
* **twig:** escape nested {# #} in _auto_form docstring (leaked to UI) ([#560](https://github.com/moag1000/Little-ISMS-Helper/issues/560)) ([561c11f](https://github.com/moag1000/Little-ISMS-Helper/commit/561c11f5204a6958c5a6560ce4864598abac2b68))
* **ui:** H-02 replace Aurora+BS utility-mixes with proper Aurora components (3 templates) ([#518](https://github.com/moag1000/Little-ISMS-Helper/issues/518)) ([9a363b6](https://github.com/moag1000/Little-ISMS-Helper/commit/9a363b62e2e090ce581551d0186fef625da3b5ab))
* **ui:** H-quickwins — Aurora icons + flash domains + Stimulus cleanup ([#513](https://github.com/moag1000/Little-ISMS-Helper/issues/513)) ([943b481](https://github.com/moag1000/Little-ISMS-Helper/commit/943b481c6deb43b556bbe9de7e58ee4f008760c1))
* **ui:** M-6 training/show Aurora conformance (8 .card-header utility mixes) ([#519](https://github.com/moag1000/Little-ISMS-Helper/issues/519)) ([1618ecf](https://github.com/moag1000/Little-ISMS-Helper/commit/1618ecf981672c6530e28a2baa6d42d8affd1421))
* use for-loop accumulator with object-merge to build a single ([58df506](https://github.com/moag1000/Little-ISMS-Helper/commit/58df506a524d7b2edcbc94f0354f3c4e93787f14))
* **ux-p0:** BIA-draft survival + i18n locale-mix cleanup ([#581](https://github.com/moag1000/Little-ISMS-Helper/issues/581)) ([ea7cbaf](https://github.com/moag1000/Little-ISMS-Helper/commit/ea7cbaf1dadcfe54ab7f8a7082e0ca1a1c51bd01))
* **ux-p0:** MTPD&gt;RTO validator, Risk-Decision audit-fields, score-band vocab align ([#579](https://github.com/moag1000/Little-ISMS-Helper/issues/579)) ([ed6c16e](https://github.com/moag1000/Little-ISMS-Helper/commit/ed6c16e65293700427fcb6be62d9c5f54a039545))
* **ux:** T5.2 risk-category tooltip alignment + T13.3 audit clause i18n ([#616](https://github.com/moag1000/Little-ISMS-Helper/issues/616)) ([492e088](https://github.com/moag1000/Little-ISMS-Helper/commit/492e088122b4f1be8f516c7f7d6af18338354660))


### Changed

* **audit-log:** migrate 3 audit_log/* feature pages to .fa-audit-feed canonical ([#482](https://github.com/moag1000/Little-ISMS-Helper/issues/482)) ([3d78bbc](https://github.com/moag1000/Little-ISMS-Helper/commit/3d78bbc3911b8e4c67f4905398a31b18f2c2a64d))
* **audit-log:** migrate templates to .fa-audit-feed/.fa-audit-row flat-grid canonical ([#480](https://github.com/moag1000/Little-ISMS-Helper/issues/480)) ([b8ed126](https://github.com/moag1000/Little-ISMS-Helper/commit/b8ed1261fd25410d9e2067d3ec1147616bd4e604))
* **compliance-wizard:** decompose god-class (6046 → 489 LOC, extract 5 sub-services) ([#556](https://github.com/moag1000/Little-ISMS-Helper/issues/556)) ([09bb643](https://github.com/moag1000/Little-ISMS-Helper/commit/09bb6435d631b0eee39edd9b7f4dd85c9b7c0d2a))
* **di:** M-5 migrate TaggedLocator → AutowireLocator (Symfony 8.0 prep) ([#517](https://github.com/moag1000/Little-ISMS-Helper/issues/517)) ([8468487](https://github.com/moag1000/Little-ISMS-Helper/commit/84684871d59cd1504dd3dae2a13768df6eaca4b9))
* **m-07:** god-class small-decomposition + baseline reduce (1 file) ([#527](https://github.com/moag1000/Little-ISMS-Helper/issues/527)) ([9b5ea50](https://github.com/moag1000/Little-ISMS-Helper/commit/9b5ea504882ad08aad5ed28f8a10edeae6ed06a0))
* **security:** Gate 41 zero-baseline (ImportHistoryController → ADMIN_OWN_TENANT) ([#474](https://github.com/moag1000/Little-ISMS-Helper/issues/474)) ([d96048f](https://github.com/moag1000/Little-ISMS-Helper/commit/d96048fb528dddb0972034ca6095d2b9a6e3106e))
* **security:** Phase 4a — SSO controllers role-scope migration ([#467](https://github.com/moag1000/Little-ISMS-Helper/issues/467)) ([f9c414d](https://github.com/moag1000/Little-ISMS-Helper/commit/f9c414db0168d34b6483d492a81e20fcfd4ec1bf))
* **security:** Phase 4b — import controllers role-scope migration ([#469](https://github.com/moag1000/Little-ISMS-Helper/issues/469)) ([ba938c8](https://github.com/moag1000/Little-ISMS-Helper/commit/ba938c8513aa5687084c5dceecefc4f7846ce18d))
* **security:** Phase 4c — per-tenant config controllers role-scope migration ([#471](https://github.com/moag1000/Little-ISMS-Helper/issues/471)) ([9b0c77d](https://github.com/moag1000/Little-ISMS-Helper/commit/9b0c77dc883a47ffe50de113a6d3bdcfeb8680d5))
* **security:** Phase 4d — notification controllers role-scope migration ([#468](https://github.com/moag1000/Little-ISMS-Helper/issues/468)) ([e62230d](https://github.com/moag1000/Little-ISMS-Helper/commit/e62230d719cefcb68ab40d5f838372441417fd3b))
* **security:** Phase 4e — system-settings controllers role-scope migration ([#473](https://github.com/moag1000/Little-ISMS-Helper/issues/473)) ([05f6750](https://github.com/moag1000/Little-ISMS-Helper/commit/05f6750e91786fdd4b26503eb8586bfe9f575423))
* **status-enum:** caller-sweep batch A — privacy/policy (7 entities) ([#454](https://github.com/moag1000/Little-ISMS-Helper/issues/454)) ([e41e390](https://github.com/moag1000/Little-ISMS-Helper/commit/e41e3901a57c2e82f29cb21553d2faab03119783))
* **status-enum:** caller-sweep batch B — ISMS-core + BCM (8 entities) ([#457](https://github.com/moag1000/Little-ISMS-Helper/issues/457)) ([aa790d1](https://github.com/moag1000/Little-ISMS-Helper/commit/aa790d1578bdc90f9f97f3585ce2d4ceda8823ce))
* **status-enum:** caller-sweep batch C — remediation/security/assets (10 entities) ([#456](https://github.com/moag1000/Little-ISMS-Helper/issues/456)) ([713a9ae](https://github.com/moag1000/Little-ISMS-Helper/commit/713a9ae0d898b289e803d07017a60d64772d3408))
* **status-enum:** caller-sweep batch D — workflow/wizard/training/rest (15 entities) ([#455](https://github.com/moag1000/Little-ISMS-Helper/issues/455)) ([7b40ab0](https://github.com/moag1000/Little-ISMS-Helper/commit/7b40ab0e61f8f02c38adec6f910aac26519a2426))
* **workflow:** drop deprecated AutoProgressionService — listener-only ([#514](https://github.com/moag1000/Little-ISMS-Helper/issues/514)) ([4a5e494](https://github.com/moag1000/Little-ISMS-Helper/commit/4a5e494be0bfea598f1363498a82f01eb5e76559))


### Documentation

* **adr:** CAPA-Canonical-Process — consolidation plan (M-07) ([#591](https://github.com/moag1000/Little-ISMS-Helper/issues/591)) ([97918d2](https://github.com/moag1000/Little-ISMS-Helper/commit/97918d22e53a4be4591a6c7ad85973244db8af1c))
* **readme:** refresh stack versions + feature list (v3.8 state) ([#478](https://github.com/moag1000/Little-ISMS-Helper/issues/478)) ([7d92cdf](https://github.com/moag1000/Little-ISMS-Helper/commit/7d92cdf5d1881c2bcd55cab65b0590be8e224608))
* **security:** mark Role-Scope Architecture rollout as complete ([#475](https://github.com/moag1000/Little-ISMS-Helper/issues/475)) ([75847bb](https://github.com/moag1000/Little-ISMS-Helper/commit/75847bbd7486a17769516287322d92dcf1d028a3))
* **sichtwechsel:** refresh 71 screenshots against current v3.7 state ([#496](https://github.com/moag1000/Little-ISMS-Helper/issues/496)) ([54e3c44](https://github.com/moag1000/Little-ISMS-Helper/commit/54e3c44b15f0ed86626ddee135c3dd1fd74217d7))
* **spec:** role-scope architecture + persona-role plan (7 phases, 11 PRs) ([#448](https://github.com/moag1000/Little-ISMS-Helper/issues/448)) ([651ee08](https://github.com/moag1000/Little-ISMS-Helper/commit/651ee0883a9c6a3c0ef0da94c162f4481ed7c7d5))

## [3.7.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.6.0...v3.7.0) (2026-05-18)


### Added

* **admin-settings:** implement 6 deferred settings pages (Notifications/API/Backups/FiscalYear/DataRetention/WorkflowSLAs) ([#350](https://github.com/moag1000/Little-ISMS-Helper/issues/350)) ([f7c5b87](https://github.com/moag1000/Little-ISMS-Helper/commit/f7c5b876cba25291df215160624d6459314508c6))
* **admin-settings:** link missing setting pages from main settings index ([#349](https://github.com/moag1000/Little-ISMS-Helper/issues/349)) ([68dfea5](https://github.com/moag1000/Little-ISMS-Helper/commit/68dfea5044378ecc1ae08429a00ac8f181bb6f10))
* **admin:** LifecycleOverridesController + repository extension + form ([6b617d4](https://github.com/moag1000/Little-ISMS-Helper/commit/6b617d40d4faccaf4f6a2e8884c52f1712096b21))
* **admin:** templates + AdminHub entry + translations DE/EN ([4ac0f95](https://github.com/moag1000/Little-ISMS-Helper/commit/4ac0f95cd3913c85aa12484b15a963c52256349a))
* **audit-finding:** multi-control relatedControls (M:N) ([588dc9a](https://github.com/moag1000/Little-ISMS-Helper/commit/588dc9a82150f36839847c523171ce3655b18cca))
* **audit-log:** add tenant_id FK + drop brittle string-JOIN scoping ([6d8a208](https://github.com/moag1000/Little-ISMS-Helper/commit/6d8a208fccdc712bc6b96552b134f56fd346c8a9))
* **audit-log:** add tenant_id FK + drop brittle string-JOIN scoping ([8f4b1ad](https://github.com/moag1000/Little-ISMS-Helper/commit/8f4b1ad70c577b4fb4cfb5cd20e7afb5f83bfb2f))
* **audit-s5:** _fa_escalation_chain Aurora macro + Stimulus + BCPlan adoption (P-9) ([4fe7a76](https://github.com/moag1000/Little-ISMS-Helper/commit/4fe7a7616bdd2f17a150789b94d175ed8d937189))
* **audit-s5:** _fa_resource_list Aurora macro + Stimulus + BCPlan adoption (P-9) ([86626e6](https://github.com/moag1000/Little-ISMS-Helper/commit/86626e6f89184667269975af2d729e3763b521b3))
* **audit-s5:** _fa_subcontractor_chain Aurora macro + Stimulus + Supplier adoption (P-9) ([bd9a995](https://github.com/moag1000/Little-ISMS-Helper/commit/bd9a99582226dc82de52b805fb6d2a8fcdf04bc3))
* **audit-s5:** _fa_success_criteria Aurora macro + Stimulus + BCExercise adoption (P-9) ([dab407c](https://github.com/moag1000/Little-ISMS-Helper/commit/dab407c207bb5be990f31e0a1feb6de4aa61a740))
* **audit-s5:** _fa_team_role_builder Aurora macro + Stimulus + BCPlan adoption (P-9) ([b2aafb0](https://github.com/moag1000/Little-ISMS-Helper/commit/b2aafb0fc3e7aeff078402ca26284473495eb4ff))
* **aurora:** fa-matrix-table + fa-settings-table macros + skipped tables ([85791ad](https://github.com/moag1000/Little-ISMS-Helper/commit/85791ad3966c1ad6f2671d239fdc5acab0ac9e69))
* **aurora:** mass-sweep round 2 — 35 badges + 90 buttons migrated ([1df6e5c](https://github.com/moag1000/Little-ISMS-Helper/commit/1df6e5c24ae0d4fa3c2f9d9b8e4251365ab693f9))
* **aurora:** mass-sweep round 3 — 9 tables + 26 page-headers migrated ([7b043dc](https://github.com/moag1000/Little-ISMS-Helper/commit/7b043dc68ae6ce2c87b2577bc5b05dbf806548fd))
* **data-repair:** extend coverage — file orphans, cascade cleanup, JSON schema, audit-log integrity, status-enum drift ([#434](https://github.com/moag1000/Little-ISMS-Helper/issues/434)) ([810149b](https://github.com/moag1000/Little-ISMS-Helper/commit/810149b98ac3c8ee4ea6fdf5327e88a6ddcdbd00))
* **dora:** Phase-1 entity-flag scope for RoI + Phase-2 roadmap doc ([#372](https://github.com/moag1000/Little-ISMS-Helper/issues/372)) ([36443a9](https://github.com/moag1000/Little-ISMS-Helper/commit/36443a96041a4651bdf243904a49ea5f838352d9))
* **dora:** tenant-level doraEntityCategory + tool-wide UX threading ([#373](https://github.com/moag1000/Little-ISMS-Helper/issues/373)) ([4c74b00](https://github.com/moag1000/Little-ISMS-Helper/commit/4c74b006c458683b9feee88b4bdcc7127e4178c6))
* **exception:** introduce App\Exception hierarchy (Symfony BP item [#10](https://github.com/moag1000/Little-ISMS-Helper/issues/10)) ([8f47704](https://github.com/moag1000/Little-ISMS-Helper/commit/8f47704dd0c62ce3b76cec375566aafb26c8d2fc))
* **exception:** regulatory + status-transition follow-ups ([d2a85f5](https://github.com/moag1000/Little-ISMS-Helper/commit/d2a85f5215ddf8ee887a5022126429a15dd34f33))
* **exception:** replace tenant + status-transition throws with domain types ([1f04614](https://github.com/moag1000/Little-ISMS-Helper/commit/1f04614f41d3317181805c04dc4072c8d88efc65))
* **exception:** wire bulk-import throws to ImportFailedException ([f5869f2](https://github.com/moag1000/Little-ISMS-Helper/commit/f5869f24d9757b34030c2d9b778e66df95120ed8))
* **exception:** wire DPIA status guards to InvalidStatusTransitionException ([3ccb683](https://github.com/moag1000/Little-ISMS-Helper/commit/3ccb6831b4bb81b5090dc4c797a3035d7f57527c))
* **forms:** JsonTagsType chip-input + Gate 34 raw-JSON-textarea audit ([#422](https://github.com/moag1000/Little-ISMS-Helper/issues/422)) ([e822e34](https://github.com/moag1000/Little-ISMS-Helper/commit/e822e347863b1cfd6b1f29cca37fbb533ad2513d))
* **icons:** wire 39 new Aurora icons, 0 Gate 11 violations, drop Bootstrap-icons CSS ([#368](https://github.com/moag1000/Little-ISMS-Helper/issues/368)) ([5147ede](https://github.com/moag1000/Little-ISMS-Helper/commit/5147edecc96ff2d8b0def23c9e99d44e29cc07bf))
* implement /dashboards/dpo route referenced by E2E audit but returning 404 ([#354](https://github.com/moag1000/Little-ISMS-Helper/issues/354)) ([eca3323](https://github.com/moag1000/Little-ISMS-Helper/commit/eca33233e2d2a204a5e11842d40538d59ce27ffe))
* **lifecycle-ui:** _lifecycle_history_tab + GET history endpoint ([155d810](https://github.com/moag1000/Little-ISMS-Helper/commit/155d81008010adb5155f3caf198a42c4c8b155ef))
* **lifecycle-ui:** add lifecycle_can Twig function to LifecycleExtension ([34aeb6f](https://github.com/moag1000/Little-ISMS-Helper/commit/34aeb6fbd3e84883479f70e48817a7749717a920))
* **lifecycle-ui:** LifecycleChoiceType + Twig lifecycle_can helper ([868426b](https://github.com/moag1000/Little-ISMS-Helper/commit/868426be06a1699c332601791b9ccd90b6ad175f))
* **lifecycle:** add @Version column to Document for optimistic locking ([c21481d](https://github.com/moag1000/Little-ISMS-Helper/commit/c21481d2b89a972bed8888da6326c915ff3ebe70))
* **lifecycle:** apply state-machine to ISMSObjective ([ba64493](https://github.com/moag1000/Little-ISMS-Helper/commit/ba64493baa1b58c3f968f335e2a033021ac9c91e))
* **lifecycle:** apply state-machine to ProcessingActivity ([e55fdbe](https://github.com/moag1000/Little-ISMS-Helper/commit/e55fdbe37a13807c62e5e97f1b741a58a4949119))
* **lifecycle:** consolidated lock_version migration for 2 entities ([a439041](https://github.com/moag1000/Little-ISMS-Helper/commit/a439041afb4ffc52a0b20cdc99195d5f9abcf16c))
* **lifecycle:** document state-machine config (YAML) ([dc34199](https://github.com/moag1000/Little-ISMS-Helper/commit/dc3419908ea29153bd81e708ef7b9e3d9205197a))
* **lifecycle:** Foundation Pilot — Symfony Workflow for Document ([#398](https://github.com/moag1000/Little-ISMS-Helper/issues/398)) ([5c45825](https://github.com/moag1000/Little-ISMS-Helper/commit/5c45825c08c6ebaa4a3ba0af5fbc4375d9be7f0f))
* **lifecycle:** LifecycleController + bulk + allowed-transitions endpoints ([713750a](https://github.com/moag1000/Little-ISMS-Helper/commit/713750ae926382ca6a6fb0a9ef286981717aa55a))
* **lifecycle:** register 2 new entity-slugs in EntityTypeRegistry ([8c69158](https://github.com/moag1000/Little-ISMS-Helper/commit/8c69158758918a7c9f261dfab1ea4b3492b4cf6f))
* **lifecycle:** unblock Asset — custom physical-lifecycle state-machine (7 places, 9 transitions) ([#409](https://github.com/moag1000/Little-ISMS-Helper/issues/409)) ([438d546](https://github.com/moag1000/Little-ISMS-Helper/commit/438d546aa8b4a2537dbc6b4ca6a547326b223077))
* **lifecycle:** X.2 — apply state-machine to 10 custom-stage entities ([#414](https://github.com/moag1000/Little-ISMS-Helper/issues/414)) ([18696c4](https://github.com/moag1000/Little-ISMS-Helper/commit/18696c4697c981b30c377675deb7cfb9a2ef6487))
* **lifecycle:** X.3 — UI layer (transition dropdown / status pill / history tab) ([#405](https://github.com/moag1000/Little-ISMS-Helper/issues/405)) ([f9cbe3b](https://github.com/moag1000/Little-ISMS-Helper/commit/f9cbe3bb08b474365d55a6bbeca5213d21ac9b2d))
* **lifecycle:** X.3b — sweep lifecycle UI macros into 11 entity show-pages ([#415](https://github.com/moag1000/Little-ISMS-Helper/issues/415)) ([168e04e](https://github.com/moag1000/Little-ISMS-Helper/commit/168e04eeef9ee2283b440a179da5ca7af8863463))
* **lifecycle:** X.4 minimal automation — field-completion + AlvaHint-stuck + workflow-bridge ([#413](https://github.com/moag1000/Little-ISMS-Helper/issues/413)) ([f823ae7](https://github.com/moag1000/Little-ISMS-Helper/commit/f823ae78576b9dc79d689c6f85a6d67fdfdc50ec))
* **lifecycle:** X.6 — migrate 10 deferred setStatus calls to LifecycleService ([#440](https://github.com/moag1000/Little-ISMS-Helper/issues/440)) ([930c0c7](https://github.com/moag1000/Little-ISMS-Helper/commit/930c0c7f58a8660898ce7cc0413b46a2488f797d))
* **lifecycle:** Y.0 — WorkflowInstance.status as Symfony state-machine ([#416](https://github.com/moag1000/Little-ISMS-Helper/issues/416)) ([8349a0f](https://github.com/moag1000/Little-ISMS-Helper/commit/8349a0f81be9e3a60554ac7e95cce254de600db9))
* **lifecycle:** Y.1 — merge WAPS into FieldCompletionAutoTransition (deprecate WAPS) ([#417](https://github.com/moag1000/Little-ISMS-Helper/issues/417)) ([2c36566](https://github.com/moag1000/Little-ISMS-Helper/commit/2c36566b3c3df23ebb2dfab9939e6a6e5066e338))
* **lifecycle:** Y.2 — regulatory workflows YAML migration ([#424](https://github.com/moag1000/Little-ISMS-Helper/issues/424)) ([95d7ccb](https://github.com/moag1000/Little-ISMS-Helper/commit/95d7ccbe72480dcba8850fff4f0f2b4def1d9899))
* **lifecycle:** Y.3 — admin workflow-overlay editor UI ([#425](https://github.com/moag1000/Little-ISMS-Helper/issues/425)) ([ac4f4b0](https://github.com/moag1000/Little-ISMS-Helper/commit/ac4f4b0577abf3375bcba5bd60a9ed1b9c75b8d1))
* **lifecycle:** Y.4 — Workflow entity deprecation + data preservation ([#432](https://github.com/moag1000/Little-ISMS-Helper/issues/432)) ([e4ac453](https://github.com/moag1000/Little-ISMS-Helper/commit/e4ac4531d5ea28e37b787d8e8fb64284a5c66aa8))
* **monitoring:** multi-dimensional filtering for errors page ([#444](https://github.com/moag1000/Little-ISMS-Helper/issues/444)) ([5af2dbb](https://github.com/moag1000/Little-ISMS-Helper/commit/5af2dbb59afc096f9326a33711c997ed590f795c))
* **p-12:** roll out _fa_norm_bridge + _fa_status_chip into 5 templates ([7e4e256](https://github.com/moag1000/Little-ISMS-Helper/commit/7e4e2564410509aa1b2a3e2421a4e0ff1cb3fe5a))
* **quality:** X.5b — PHPStan no-direct-setStatus rule + cleanup 23 FIXMEs ([#419](https://github.com/moag1000/Little-ISMS-Helper/issues/419)) ([bf816be](https://github.com/moag1000/Little-ISMS-Helper/commit/bf816be26f1e08f16169d70ccf6f63bc9bea217e))
* **quick-fix:** FK-aware reconcile + schema-update-force fallback button ([#393](https://github.com/moag1000/Little-ISMS-Helper/issues/393)) ([cd3d8b6](https://github.com/moag1000/Little-ISMS-Helper/commit/cd3d8b6f6450e3ed6a9b9a37229ba591697e19fb))
* **quick-fix:** mark-all phantom-diff recovery (no more N clicks) ([#387](https://github.com/moag1000/Little-ISMS-Helper/issues/387)) ([be9324c](https://github.com/moag1000/Little-ISMS-Helper/commit/be9324c8a762e76ffa0f6123f3e0140fde377d0d))
* **quick-fix:** self-serve recovery for phantom_diff migration errors ([#383](https://github.com/moag1000/Little-ISMS-Helper/issues/383)) ([893665a](https://github.com/moag1000/Little-ISMS-Helper/commit/893665afbe2428cb37fe1e376c423e8c00d7b053))
* **quick-fix:** universal recovery card for ANY apply failure (not just phantom-diff) ([#397](https://github.com/moag1000/Little-ISMS-Helper/issues/397)) ([5da184a](https://github.com/moag1000/Little-ISMS-Helper/commit/5da184a2164b9e20bbd5fb4506361a3ae825abe5))
* **rbac:** enrich role-creation permission table with module + framework context ([#341](https://github.com/moag1000/Little-ISMS-Helper/issues/341)) ([7b1afc7](https://github.com/moag1000/Little-ISMS-Helper/commit/7b1afc7e50cae50fd2100ece8064bd029a774c7e))
* **rbac:** seed 6 persona + holding system-roles ([#336](https://github.com/moag1000/Little-ISMS-Helper/issues/336)) ([e42a5db](https://github.com/moag1000/Little-ISMS-Helper/commit/e42a5db3f4cc4befc38e9207441c2be8faa4cec5))
* **risk:** P0-02 — risk subject required (asset/person/location/supplier) ([65303b8](https://github.com/moag1000/Little-ISMS-Helper/commit/65303b8fa90e61e3836878fee16696a894c85841))
* **screenshot-user:** add ROLE_DPO to seed roles ([c54888a](https://github.com/moag1000/Little-ISMS-Helper/commit/c54888a1c35def0d1f754a6ed6925778fa27fcae))
* **soa:** P0-01 — justification required when control is not applicable ([32728ba](https://github.com/moag1000/Little-ISMS-Helper/commit/32728bacf1e3fde9dd6f60da7bc0338797e418af))
* Sprint 10A — F5b Wave 1 BSI/TISAX Library + Roundtrip ([#381](https://github.com/moag1000/Little-ISMS-Helper/issues/381)) ([bf9a251](https://github.com/moag1000/Little-ISMS-Helper/commit/bf9a2511d68dbec958c853b106a03007f20ff805))
* Sprint 10B — F27 BSI 200-4 Übungs-Logbuch ([#380](https://github.com/moag1000/Little-ISMS-Helper/issues/380)) ([93cb263](https://github.com/moag1000/Little-ISMS-Helper/commit/93cb26352c079405b98f98d5bafa46df06a86528))
* Sprint 3 — EU-Behörden-Templates + Filter-Export + NC-Linking ([#331](https://github.com/moag1000/Little-ISMS-Helper/issues/331)) ([bec8740](https://github.com/moag1000/Little-ISMS-Helper/commit/bec8740aa13bb09ece69e97aa8d734db99288397))
* Sprint 4 — F1 SSO Wave 1 (3-Step-Wizard + JIT-Provisioning) ([#333](https://github.com/moag1000/Little-ISMS-Helper/issues/333)) ([91b1f30](https://github.com/moag1000/Little-ISMS-Helper/commit/91b1f3059e9db9aab28e2b689bed7ba63f5296ec))
* Sprint 5A — F4 Evidence-Versioning + Cross-Framework-Cascade ([#334](https://github.com/moag1000/Little-ISMS-Helper/issues/334)) ([f8ee6df](https://github.com/moag1000/Little-ISMS-Helper/commit/f8ee6df30032d642facc44b4aa51cc1079390328))
* Sprint 5B — F1 SSO Wave 2 (RoleMapping + 6 HMAC-Audit-Events + Voters) ([#335](https://github.com/moag1000/Little-ISMS-Helper/issues/335)) ([3f10f36](https://github.com/moag1000/Little-ISMS-Helper/commit/3f10f36e80182332ec012773ea8c1c1e6470e7cf))
* Sprint 6a — F3 Notifications backend (entities + services + migration) ([#342](https://github.com/moag1000/Little-ISMS-Helper/issues/342)) ([9895348](https://github.com/moag1000/Little-ISMS-Helper/commit/989534821ca8c71e70203bc1f3c2e827d1adfcc7))
* Sprint 6b — F3 Notifications UI (rules + channels + templates + bell + center) ([#351](https://github.com/moag1000/Little-ISMS-Helper/issues/351)) ([946a5a9](https://github.com/moag1000/Little-ISMS-Helper/commit/946a5a94d106c6bc4ffb50af69b7b35b0083d4ac))
* Sprint 7A — F3 Notifications Wave 2 (SLA Deadline Monitor + Watcher) ([#355](https://github.com/moag1000/Little-ISMS-Helper/issues/355)) ([a5d95e5](https://github.com/moag1000/Little-ISMS-Helper/commit/a5d95e5b854d12c971704a5bba4c1c8bb8bddc2c))
* Sprint 7B — F29 NIS-2-BSI-Portal-Datensatz (yearly re-registration) ([#356](https://github.com/moag1000/Little-ISMS-Helper/issues/356)) ([c34bcd1](https://github.com/moag1000/Little-ISMS-Helper/commit/c34bcd1b8bd727f9f7ab445c63ff718548141353))
* Sprint 8 — F36 EU-Authority-Hub + F30 DORA-RoI-XBRL-Export ([#358](https://github.com/moag1000/Little-ISMS-Helper/issues/358)) ([b2bbfdb](https://github.com/moag1000/Little-ISMS-Helper/commit/b2bbfdbe4a9cc2da4df5809a8b1caad7f193f0da))
* Sprint 9A — F11 FTE-Tracking-Dashboard ([#365](https://github.com/moag1000/Little-ISMS-Helper/issues/365)) ([c9d3f24](https://github.com/moag1000/Little-ISMS-Helper/commit/c9d3f24886c0c3cb54f5e489587172d597da809c))
* Sprint 9B — F16 Risk-Incident-Link (cross-link risks ↔ incidents) ([#364](https://github.com/moag1000/Little-ISMS-Helper/issues/364)) ([99731c1](https://github.com/moag1000/Little-ISMS-Helper/commit/99731c1c8fd4330d442dd8664bbad77709b84583))
* **tenant-admin:** orphan-user banner with CTA ([59fe7c6](https://github.com/moag1000/Little-ISMS-Helper/commit/59fe7c6676125c03a394347aa995be83c60681fb))
* **tests:** install DAMA DoctrineTestBundle (extension disabled by default) ([#403](https://github.com/moag1000/Little-ISMS-Helper/issues/403)) ([70b4687](https://github.com/moag1000/Little-ISMS-Helper/commit/70b4687d88a37c83aaca8ba9521e8a864250e87e))
* **transparency:** Z.0 — workflow transparency for personas ([#436](https://github.com/moag1000/Little-ISMS-Helper/issues/436)) ([74049fb](https://github.com/moag1000/Little-ISMS-Helper/commit/74049fb15bd56dbfcfde304e0b3b181332385442))
* **wizard:** AnnexAApplicabilityApplier service propagates map to Control.applicable ([e648593](https://github.com/moag1000/Little-ISMS-Helper/commit/e64859313c0abee3b034a7d3846298a1a91e75af))
* **wizard:** hook AnnexAApplicabilityApplier into RiskClassificationStep validate-success ([9a6b55c](https://github.com/moag1000/Little-ISMS-Helper/commit/9a6b55c20ac1e90ccb10ef565c7b5634c66cddd1))
* **wizard:** multi-select industry presets with later-wins merge ([#377](https://github.com/moag1000/Little-ISMS-Helper/issues/377)) ([05a2ab8](https://github.com/moag1000/Little-ISMS-Helper/commit/05a2ab859d5b6dc9f82f8a32c652b8c617b2d7ef))
* **workflow:** seamless new→builder flow + clearer step-management entry-points ([#346](https://github.com/moag1000/Little-ISMS-Helper/issues/346)) ([46dcf65](https://github.com/moag1000/Little-ISMS-Helper/commit/46dcf658cc36438d4d5cafc731b9938ad8de34e3))


### Fixed

* 4 BLOCKER 500-errors + embed-scope macro sweep from E2E audit ([#352](https://github.com/moag1000/Little-ISMS-Helper/issues/352)) ([009b4ba](https://github.com/moag1000/Little-ISMS-Helper/commit/009b4ba4acb063ba620266f1b33b201ff9b1ba5b))
* **admin-hub:** migrate icons to Aurora (Bootstrap-icons removed in PR [#368](https://github.com/moag1000/Little-ISMS-Helper/issues/368)) ([#374](https://github.com/moag1000/Little-ISMS-Helper/issues/374)) ([b43ac56](https://github.com/moag1000/Little-ISMS-Helper/commit/b43ac564aac23b25b41ee7fb1c8a647f7a83e17f))
* **admin-hub:** wire 3 missing pages + dynamic mega-menu count ([#433](https://github.com/moag1000/Little-ISMS-Helper/issues/433)) ([348964f](https://github.com/moag1000/Little-ISMS-Helper/commit/348964f1cf4a732c82326c923eb2af749e758bb4))
* **admin,soa:** EntityManagerClosed + no-tenant-assigned UX ([f8e7194](https://github.com/moag1000/Little-ISMS-Helper/commit/f8e71948a064204696dad729fc1ceda1d2426085))
* **admin:** header overlaps in stepper-based admin pages ([#339](https://github.com/moag1000/Little-ISMS-Helper/issues/339)) ([c5ca37b](https://github.com/moag1000/Little-ISMS-Helper/commit/c5ca37b853fbad22f641436b463ef306f757a73d))
* **admin:** user-form prefill + role-compare entry-points ([#337](https://github.com/moag1000/Little-ISMS-Helper/issues/337)) ([8297976](https://github.com/moag1000/Little-ISMS-Helper/commit/8297976beec9755b54d1e4f93d3b2cc0e977acee))
* **alva-hint:** MEDIUM-1 — move/add 10 translation keys to global: section ([f32d883](https://github.com/moag1000/Little-ISMS-Helper/commit/f32d883a3ef47ea98950fcafa6ec89943670683e))
* **audit-s5:** BCPlan controller tests submit required RTO/RPO fields ([005d761](https://github.com/moag1000/Little-ISMS-Helper/commit/005d76122141c28aa563b6b89efefb82db9c9849))
* **audit-s5:** re-import macros inside embed-blocks (CLAUDE.md Pitfall [#10](https://github.com/moag1000/Little-ISMS-Helper/issues/10)) ([cc3406c](https://github.com/moag1000/Little-ISMS-Helper/commit/cc3406c9dfd38f54fbac66c671ab4983c50c8cf2))
* **audit-s5:** re-import pill macro inside audit-workbook embed-block (CLAUDE.md Pitfall [#10](https://github.com/moag1000/Little-ISMS-Helper/issues/10)) ([0648935](https://github.com/moag1000/Little-ISMS-Helper/commit/0648935ef805e954c2897b294546f369f0e8c289))
* **aurora:** -subtle variant cleanup + chore(audit-log): tenant_id FK ([7482312](https://github.com/moag1000/Little-ISMS-Helper/commit/7482312d772c1e9bf7d00ac03d5d8fc2bacaab5b))
* **aurora:** bump dashboard count-pills to size:lg for visibility ([529f33b](https://github.com/moag1000/Little-ISMS-Helper/commit/529f33b156ddf6c0473ae0572d70d320fff180af))
* **aurora:** drop fs-* / size-override misuse on .fa-status-pill + .fa-alert ([f0c180c](https://github.com/moag1000/Little-ISMS-Helper/commit/f0c180c22a05af1153dbb16da104ec76db4a9d61))
* **aurora:** drop fs-* / size-override misuse on .fa-status-pill + .fa-alert ([54b45c6](https://github.com/moag1000/Little-ISMS-Helper/commit/54b45c6d52637a95625ee66abe6a49bd804ccfe6))
* **aurora:** drop fs-* size-overrides via _badge include class: param ([e0f5e70](https://github.com/moag1000/Little-ISMS-Helper/commit/e0f5e70c23eadd580bf5938c0302ea722ac21239))
* **aurora:** drop fs-*/size-override misuse on .fa-status-pill + .fa-alert ([2f2f142](https://github.com/moag1000/Little-ISMS-Helper/commit/2f2f14259a7aff63ae8966576fce86d9f4b288f5))
* **aurora:** pitfall-[#11](https://github.com/moag1000/Little-ISMS-Helper/issues/11) info-card bg-* override + admin-panel token cleanup ([3a99a40](https://github.com/moag1000/Little-ISMS-Helper/commit/3a99a4074a43578ec17cd756c57ca636bc289470))
* **aurora:** resolve CSS-vars at runtime for Chart.js backgroundColors ([1a7f560](https://github.com/moag1000/Little-ISMS-Helper/commit/1a7f56068c465842156a470b35f6eaff344318ba))
* **aurora:** resolve CSS-vars at runtime for Chart.js backgroundColors ([df47e2a](https://github.com/moag1000/Little-ISMS-Helper/commit/df47e2a2746bd7457879e3e7fea2c7314178a48b))
* **authority:** handle null NIS-2 contact in template ([528210b](https://github.com/moag1000/Little-ISMS-Helper/commit/528210b48e3194fc3a8d0e870a13096604ee3e86))
* **authority:** handle null NIS-2 contact in template (is not null instead of is defined) ([20cd209](https://github.com/moag1000/Little-ISMS-Helper/commit/20cd20933d8fce68843e1497f4aaceb05e58a246))
* **authority:** make NIS-2 registration contact columns nullable + validate at form-submit ([4619b2d](https://github.com/moag1000/Little-ISMS-Helper/commit/4619b2d997e8b23bd9102e8ccbce373d322bae1f))
* **autoload:** exclude .claude/worktrees/ from composer classmap ([815fef9](https://github.com/moag1000/Little-ISMS-Helper/commit/815fef9dd74e56844f68fef67c11d5e87a8fc9b4))
* **autoload:** exclude worktrees from composer classmap ([ed8152a](https://github.com/moag1000/Little-ISMS-Helper/commit/ed8152ab6b3aa5da09583e0fd1af061fc6897916))
* **badge,pills:** Aurora-render in _badge + sync .fa-status-pill padding to spec ([f1d1b99](https://github.com/moag1000/Little-ISMS-Helper/commit/f1d1b996ac7a42fece271969f0b6cde3d8623d07))
* **bcm:** replace nested &lt;form&gt; with &lt;div&gt; in _fa_resource_list ([5826efe](https://github.com/moag1000/Little-ISMS-Helper/commit/5826efe4724484a53081a2fac64151b6e90d9069))
* **ci:** refresh flash_domain baseline + align SoA-no-tenant test ([a52c188](https://github.com/moag1000/Little-ISMS-Helper/commit/a52c188f581a83fc204b01a070f31594e3727814))
* **ci:** refresh flash_domain baseline after #[CurrentUser] refactor ([5d23388](https://github.com/moag1000/Little-ISMS-Helper/commit/5d23388ea0c558973166eafbc792e8aa0a936eb0))
* **compliance-loader:** invocable load-commands break framework UI ([#340](https://github.com/moag1000/Little-ISMS-Helper/issues/340)) ([f76add9](https://github.com/moag1000/Little-ISMS-Helper/commit/f76add90c31a1ae8fa2fe426c800d467e8e43d76))
* **compliance:** re-import _fa_progress macro inside similarity-scores embed ([64e79cd](https://github.com/moag1000/Little-ISMS-Helper/commit/64e79cd27419f9f3860be7aeda99088ed1954747))
* **compliance:** re-import _fa_progress macro inside similarity-scores embed ([8602a84](https://github.com/moag1000/Little-ISMS-Helper/commit/8602a84dfda7610d8b66c497a538bc44c5413f74))
* **control:** accept ISO 27001/27701/27017/27018 control-ID formats ([7d832b3](https://github.com/moag1000/Little-ISMS-Helper/commit/7d832b3327f392533c0bfe7a03b1523cc3ea3716))
* **control:** accept ISO 27001/27701/27017/27018 control-ID formats + YAML validator fix ([54aa2e4](https://github.com/moag1000/Little-ISMS-Helper/commit/54aa2e488c55fdbd7c8a0655aef79e652a022ae9))
* **css:** restore .badge padding + font-size after pill regression ([ecef22f](https://github.com/moag1000/Little-ISMS-Helper/commit/ecef22f3fdb798d66aae1a30fc60b8e7b80f0a19))
* **css:** set --alva-z to 9500 — Alva must outrank Modal/Toast/Command ([df3dee2](https://github.com/moag1000/Little-ISMS-Helper/commit/df3dee297e5e5d984100816f7860f709de05c823))
* **dashboard:** prevent urgent-alert from overlapping page-header ([#338](https://github.com/moag1000/Little-ISMS-Helper/issues/338)) ([801c521](https://github.com/moag1000/Little-ISMS-Helper/commit/801c521720a58e46faf66ee0a81262684c0a240f))
* **data-breach:** use DateTimeImmutable for notifiedAt fields ([5d62346](https://github.com/moag1000/Little-ISMS-Helper/commit/5d62346b50b2daa54b006a07a4d4f75e2235c646))
* **data-breach:** use DateTimeImmutable for supervisoryAuthority + dataSubjects notifiedAt ([ef65d77](https://github.com/moag1000/Little-ISMS-Helper/commit/ef65d77dba1bcd03c9978e1d832b66f513d13229))
* **deps:** restore symfony/workflow in composer.json require section ([e619e52](https://github.com/moag1000/Little-ISMS-Helper/commit/e619e52ab434883f97f8efb5abadbe5c74807486))
* **dora:** replace unsupported YEAR() DQL with date-range comparison ([2171982](https://github.com/moag1000/Little-ISMS-Helper/commit/21719828d4b0e80649b5fa62cf1a6cb33d3d427c))
* **dora:** YEAR DQL → date-range ([46f3c3b](https://github.com/moag1000/Little-ISMS-Helper/commit/46f3c3be33bdb9ea86ff467a3700f11d3d111e35))
* E2E round-2 BLOCKERS — 5 missing TranslatorInterface + NIS-2 auto-init + notification-center route ([#362](https://github.com/moag1000/Little-ISMS-Helper/issues/362)) ([1968877](https://github.com/moag1000/Little-ISMS-Helper/commit/196887783ef120c0defdc3a378f55eb70156682b))
* E2E runtime-audit BLOCKERS + HIGH + icons — 3 atomic commits ([#382](https://github.com/moag1000/Little-ISMS-Helper/issues/382)) ([2cbe091](https://github.com/moag1000/Little-ISMS-Helper/commit/2cbe0913f88f16935e8bdf407d0fa4ed905f4c3a))
* **entities:** add explicit type/name to @Version columns ([37a3ad4](https://github.com/moag1000/Little-ISMS-Helper/commit/37a3ad45e1f04e1272ce4f44c80b910aa4cf558b))
* **evidence:** add explicit preview-button (eye icon) next to download ([5991997](https://github.com/moag1000/Little-ISMS-Helper/commit/5991997e780ebe8763f2b5f764c155d6ab8ba55e))
* **i18n:** add 4 missing DE labels for risk.modern.category.* ([e85e82c](https://github.com/moag1000/Little-ISMS-Helper/commit/e85e82c62e61784ac2eb86de0ee3eb371ebfec33))
* **i18n:** add trans_default_domain to lifecycle_overrides embed blocks ([f665043](https://github.com/moag1000/Little-ISMS-Helper/commit/f6650432d342705b089d9c7cead1fe5f71e2fe55))
* **i18n:** admin.policy_style + sibling blocks mis-nested in admin.{de,en}.yaml ([#375](https://github.com/moag1000/Little-ISMS-Helper/issues/375)) ([5ea0074](https://github.com/moag1000/Little-ISMS-Helper/commit/5ea00743fea6a0ed839858196a403accc705afec))
* **i18n:** missing translations under Datenschutz + EU-Behörden mega-menu ([#370](https://github.com/moag1000/Little-ISMS-Helper/issues/370)) ([671e0ee](https://github.com/moag1000/Little-ISMS-Helper/commit/671e0eeef13b2f41cf4fac3a40ff11124ee491de))
* **icons:** map bare Bootstrap-Icon names to Aurora namespaced classes ([a9645c6](https://github.com/moag1000/Little-ISMS-Helper/commit/a9645c645ddb83b14a547f33a278e28eaf5bbd40))
* **icons:** map ImplementationJourneyService phase icons to Aurora classes ([97ff06d](https://github.com/moag1000/Little-ISMS-Helper/commit/97ff06d73e132f44184d45e733a6f7fe433e694d))
* **icons:** portfolio-report cell icons use Aurora status-* names ([d3f04d7](https://github.com/moag1000/Little-ISMS-Helper/commit/d3f04d7f6e917cfb3f912ab36b840c217ba59276))
* **icons:** rename bi-* PHP icon literals to Aurora canonical names (round 2, controllers) ([c31adb1](https://github.com/moag1000/Little-ISMS-Helper/commit/c31adb14ee5c3e103014bb30b88026b56881deec))
* **icons:** rename bi-* PHP icon literals to Aurora canonical names (round 2, services) ([523a990](https://github.com/moag1000/Little-ISMS-Helper/commit/523a990f11058d564a6339cbd47192c36f384de8))
* **icons:** round 3 — remaining bi-* literals in templates + bare bootstrap names ([38de1fb](https://github.com/moag1000/Little-ISMS-Helper/commit/38de1fb553d4e69afad164b38677eb133a9590c8))
* **icons:** round 4 — convert inline &lt;i class="bi …"&gt; tags to Aurora fa-icon ([126244c](https://github.com/moag1000/Little-ISMS-Helper/commit/126244c257ca066e51b9abe89f5bcf6369b7379b))
* **lifecycle:** add route requirements on workflow/transition wildcards (Gate 10) ([4176437](https://github.com/moag1000/Little-ISMS-Helper/commit/4176437c96ad13494b4fdbdfbeabfb3796c99190))
* **lifecycle:** critical post-deploy fixes (login, lock_version tables, translations, anon-access) ([#407](https://github.com/moag1000/Little-ISMS-Helper/issues/407)) ([df6f366](https://github.com/moag1000/Little-ISMS-Helper/commit/df6f366ef397f3629110e14e9def44dace6b1ef1))
* **lifecycle:** defensive guards in lock_version migration ([c53cb1e](https://github.com/moag1000/Little-ISMS-Helper/commit/c53cb1e3076e0a8d0c4e340ba2ad7d473690836c))
* **lifecycle:** translations for all X.1+X.2 statuses + transitions ([#418](https://github.com/moag1000/Little-ISMS-Helper/issues/418)) ([c5c962f](https://github.com/moag1000/Little-ISMS-Helper/commit/c5c962f10ec9e74dbfbdce2beda2415e6051af99))
* **megamenu:** MRIS-report prefetch downloads + evidence-reverification trailing slash ([#366](https://github.com/moag1000/Little-ISMS-Helper/issues/366)) ([22f72ec](https://github.com/moag1000/Little-ISMS-Helper/commit/22f72ec989b3ed3e84cdcebf1a425aa62eb38147))
* **migrations:** add isTransactional()=false to 47 DDL migrations (CLAUDE.md Pitfall [#6](https://github.com/moag1000/Little-ISMS-Helper/issues/6)) ([6993dfe](https://github.com/moag1000/Little-ISMS-Helper/commit/6993dfea7ce6541cf4fa2af505c7684fe0f7d0eb))
* **migrations:** consolidate 74-statement entity-vs-DB drift ([#400](https://github.com/moag1000/Little-ISMS-Helper/issues/400)) ([0f1a58c](https://github.com/moag1000/Little-ISMS-Helper/commit/0f1a58cfd0b15ece4889def9878f5f210d8a61db))
* **migrations:** restore lifecycle_config CREATE + drop DROP-clause in drift-consolidation ([005ee4b](https://github.com/moag1000/Little-ISMS-Helper/commit/005ee4b439341534f01c5db5b7e6342e86ccd2ae))
* **migrations:** restore lifecycle_config CREATE + drop DROP-clause in drift-consolidation ([#402](https://github.com/moag1000/Little-ISMS-Helper/issues/402)) ([c6dd833](https://github.com/moag1000/Little-ISMS-Helper/commit/c6dd8338c4118e441f293db54c41c12ff7d6aaba))
* **policy-doc:** force light-theme on preview wrapper for WYSIWYG print readability ([#378](https://github.com/moag1000/Little-ISMS-Helper/issues/378)) ([a08aa83](https://github.com/moag1000/Little-ISMS-Helper/commit/a08aa83e88cb90ac931804ca57fec2a44d3d7b09))
* **quality:** Gate 28 skip comments + lifecycleService receivers ([#420](https://github.com/moag1000/Little-ISMS-Helper/issues/420)) ([75e1303](https://github.com/moag1000/Little-ISMS-Helper/commit/75e1303da4b47fb49be4b58750db0c4e797b1c24))
* **quick-fix:** bulletproof index + auto-detect entity-vs-DB drift ([#396](https://github.com/moag1000/Little-ISMS-Helper/issues/396)) ([295a26b](https://github.com/moag1000/Little-ISMS-Helper/commit/295a26b084294312fa93fdaca4cad1c216f07ddf))
* **quick-fix:** catch phantom-diff schema state (marked executed, DDL never ran) ([#343](https://github.com/moag1000/Little-ISMS-Helper/issues/343)) ([3c59e77](https://github.com/moag1000/Little-ISMS-Helper/commit/3c59e773a477484fe2dd142544936a73d94fd93c))
* **quick-fix:** exempt global-catalogue entities from orphan repair (NotificationTemplate) ([#344](https://github.com/moag1000/Little-ISMS-Helper/issues/344)) ([2fc4631](https://github.com/moag1000/Little-ISMS-Helper/commit/2fc46318313c06af59808508492f151f32ff4610))
* **quick-fix:** FK-aware reconcile drops+readds blocking FK for ALTER COLUMN ([def2d06](https://github.com/moag1000/Little-ISMS-Helper/commit/def2d068f859bcd76adef71702e28db076af34f1))
* **quick-fix:** FK-aware reconcile drops+readds blocking FK for ALTER COLUMN ([#399](https://github.com/moag1000/Little-ISMS-Helper/issues/399)) ([6016846](https://github.com/moag1000/Little-ISMS-Helper/commit/6016846a51e4b485b2c9df6d9de58b77226b611a))
* **quick-fix:** mark-all per-version isolated loop (Approach C) ([#389](https://github.com/moag1000/Little-ISMS-Helper/issues/389)) ([896fc94](https://github.com/moag1000/Little-ISMS-Helper/commit/896fc946896541bdfc03c5d4ddf7e98d57c6f061))
* **quick-fix:** reset closed EM between mark-all-phantom-diff iterations ([#390](https://github.com/moag1000/Little-ISMS-Helper/issues/390)) ([63dd765](https://github.com/moag1000/Little-ISMS-Helper/commit/63dd765a5bdb6439e19a6073d5bab54e5ae97bbd))
* **quick-fix:** surface phantom-diff recovery card outside error-only branch ([#384](https://github.com/moag1000/Little-ISMS-Helper/issues/384)) ([a609a4a](https://github.com/moag1000/Little-ISMS-Helper/commit/a609a4ac9b5be1b08bae0e18f15d3bac316d397f))
* **report-style:** cast nullable opacity value before multiply ([1f27f05](https://github.com/moag1000/Little-ISMS-Helper/commit/1f27f05eefcb2a289fccb373f3bd4bca2a087b07))
* **report-style:** cast nullable opacity value before multiply in twig ([481e960](https://github.com/moag1000/Little-ISMS-Helper/commit/481e9601846c66da14397842042bfd93e309000c))
* **role-management:** suppress legacy auto-form rendering of permissions field ([#360](https://github.com/moag1000/Little-ISMS-Helper/issues/360)) ([a8bdf35](https://github.com/moag1000/Little-ISMS-Helper/commit/a8bdf3527d743876a7ee4d7bde322e0127798cff))
* **routes:** declare GET methods on 259 read-only routes (Symfony BP item [#3](https://github.com/moag1000/Little-ISMS-Helper/issues/3)) ([81703e1](https://github.com/moag1000/Little-ISMS-Helper/commit/81703e12cc0c2d23448753dea69688b6cee453f1))
* **routes:** declare GET+POST methods on 55 form-handle routes (Symfony BP item [#3](https://github.com/moag1000/Little-ISMS-Helper/issues/3)) ([8162f56](https://github.com/moag1000/Little-ISMS-Helper/commit/8162f56a8b2ae4fc95b11722b00af5bed89b1fd0))
* **routes:** declare POST methods on 2 state-changing routes (Symfony BP item [#3](https://github.com/moag1000/Little-ISMS-Helper/issues/3)) ([eb85778](https://github.com/moag1000/Little-ISMS-Helper/commit/eb85778197379dcd5d1bc00ffde093f6c5b97763))
* **soa:** dedicated no-tenant landing page with actionable CTAs ([ebde3e3](https://github.com/moag1000/Little-ISMS-Helper/commit/ebde3e375c9b3ea48c12b081205aa0e8941a9fe5))
* **soa:** nest no_tenant: keys under top-level soa: block ([b183c49](https://github.com/moag1000/Little-ISMS-Helper/commit/b183c49160f7daa40b075f16ac838b6950c757c8))
* **soa:** sticky header overlap + bulk-applicability quick action ([#376](https://github.com/moag1000/Little-ISMS-Helper/issues/376)) ([4b49c19](https://github.com/moag1000/Little-ISMS-Helper/commit/4b49c19e700e41c686b04cde7b3b5806150a4776))
* **soa:** use isApplicable() not getApplicable() on Control entity ([c0f79d9](https://github.com/moag1000/Little-ISMS-Helper/commit/c0f79d9e0997b1c829547b73bec22696f2e017ca))
* **tenant-context:** re-initialize when cached tenant=null but user logged in ([d11ed35](https://github.com/moag1000/Little-ISMS-Helper/commit/d11ed35f9522359d24cb6f587a4008e75bfdc3c9))
* **tests:** align expectExceptions to App\Exception\* domain types ([ffc7171](https://github.com/moag1000/Little-ISMS-Helper/commit/ffc71715d7e201664e90cfea46abc14aa0c6fe5c))
* **tests:** align form-crawler selectors + baseline freetext annotation ([d33ecfa](https://github.com/moag1000/Little-ISMS-Helper/commit/d33ecfada91b086b871e531667c8f4504e54c84a))
* **tests:** pass \$user to AdminDashboardController::index() after #[CurrentUser] ([7da4599](https://github.com/moag1000/Little-ISMS-Helper/commit/7da45997c8ce7e2d6413edd563260855d9ef7338))
* **tests:** purge double-transformer + enum-stringify after Phase-1 rollout ([#442](https://github.com/moag1000/Little-ISMS-Helper/issues/442)) ([db6102c](https://github.com/moag1000/Little-ISMS-Helper/commit/db6102c272d19e87b19f60b4ecda63820890d43e))
* **tests:** repair 3 upstream test failures after main's routes-refactor + i18n sweep ([#401](https://github.com/moag1000/Little-ISMS-Helper/issues/401)) ([38e621f](https://github.com/moag1000/Little-ISMS-Helper/commit/38e621fdf6626ee54307a88658cb43e3d5ce779d))
* **workflow:** allow ROLE_MANAGER (ISB) to create/edit workflow definitions and steps ([#345](https://github.com/moag1000/Little-ISMS-Helper/issues/345)) ([b00d193](https://github.com/moag1000/Little-ISMS-Helper/commit/b00d193159d368345cab288aa51eefb4ec21641d))


### Performance

* **ci:** replace shell-wrapped debug:translation with pure-Python YAML diff ([0000c66](https://github.com/moag1000/Little-ISMS-Helper/commit/0000c66ca61b0c9c07dc80c86bd5a1b3cbda2197))


### Changed

* **AdminDashboardController:** adopt #[CurrentUser] in index action ([7be2bce](https://github.com/moag1000/Little-ISMS-Helper/commit/7be2bce6e6eac23323118d1003a9a334c0676354))
* **admin:** slim mega-menu + add back-links from sub-pages to Hub ([#347](https://github.com/moag1000/Little-ISMS-Helper/issues/347)) ([082fceb](https://github.com/moag1000/Little-ISMS-Helper/commit/082fcebfbed41da0c1434e320ea1889ce0402b41))
* **controllers:** adopt #[CurrentUser] in 2 actions (Symfony BP item [#8](https://github.com/moag1000/Little-ISMS-Helper/issues/8)) ([f246acb](https://github.com/moag1000/Little-ISMS-Helper/commit/f246acbac8b17a4f35ef93341787202727a41da2))
* **controllers:** adopt #[CurrentUser] in 3 actions (Symfony BP item [#8](https://github.com/moag1000/Little-ISMS-Helper/issues/8)) ([cb7983f](https://github.com/moag1000/Little-ISMS-Helper/commit/cb7983f36a104f3a23570b0a3cd169ff0152f4e3))
* **controllers:** adopt #[CurrentUser] in 3 actions (Symfony BP item [#8](https://github.com/moag1000/Little-ISMS-Helper/issues/8)) ([bf8250d](https://github.com/moag1000/Little-ISMS-Helper/commit/bf8250d9132d4c818c293eb5e75d873905275aa3))
* **controllers:** adopt #[CurrentUser] in 7 actions (Symfony BP item [#8](https://github.com/moag1000/Little-ISMS-Helper/issues/8)) ([c764a8f](https://github.com/moag1000/Little-ISMS-Helper/commit/c764a8fd6aa7b7673b2a15100d4c03495583663f))
* **controllers:** adopt #[CurrentUser] in 9 actions (Symfony BP item [#8](https://github.com/moag1000/Little-ISMS-Helper/issues/8)) ([baa0747](https://github.com/moag1000/Little-ISMS-Helper/commit/baa0747ca835ffd345f21007ba446b6910271a83))
* **controllers:** adopt #[IsCsrfTokenValid] in 3 actions (Symfony 7.1+ BP) ([33ab841](https://github.com/moag1000/Little-ISMS-Helper/commit/33ab841c158e955340ee89c4521ee4fc4309f012))
* **enum:** Document status — phase 1 foundation (Item 5 sweep) ([#423](https://github.com/moag1000/Little-ISMS-Helper/issues/423)) ([7a01d70](https://github.com/moag1000/Little-ISMS-Helper/commit/7a01d708684d5bc478572926fc1aad2cc75a4842))
* **enum:** Status-Enums batch A — privacy/policy (10 entities) ([#428](https://github.com/moag1000/Little-ISMS-Helper/issues/428)) ([54d8537](https://github.com/moag1000/Little-ISMS-Helper/commit/54d8537cd95f4facc4032852e13429cc8405a0d9))
* **enum:** Status-Enums batch B — ISMS-core + BCM (10 entities) ([#430](https://github.com/moag1000/Little-ISMS-Helper/issues/430)) ([51b3466](https://github.com/moag1000/Little-ISMS-Helper/commit/51b3466cb99b8f21583df3cbd045cfd35398b76b))
* **enum:** Status-Enums batch C — remediation + security + assets (10 entities) ([#427](https://github.com/moag1000/Little-ISMS-Helper/issues/427)) ([ca76cb7](https://github.com/moag1000/Little-ISMS-Helper/commit/ca76cb7e5f9828a95dc5eace87da2debc4f9dddf))
* **enum:** Status-Enums batch D — workflow + wizard + training (9 entities) ([#429](https://github.com/moag1000/Little-ISMS-Helper/issues/429)) ([844b862](https://github.com/moag1000/Little-ISMS-Helper/commit/844b8626fbbe9ec7b0246367377446f0c693f384))
* **forms:** mark 74 form types as final (Symfony BP item [#9](https://github.com/moag1000/Little-ISMS-Helper/issues/9)) ([26ade45](https://github.com/moag1000/Little-ISMS-Helper/commit/26ade45214d2c4ccbfd45a1aa13d45bb28661703))
* **listeners,twig,validator:** mark 41 classes as final (Symfony BP [#9](https://github.com/moag1000/Little-ISMS-Helper/issues/9)) ([5cec4e2](https://github.com/moag1000/Little-ISMS-Helper/commit/5cec4e267dba6449d56d649d9b100b711bfca82a))
* **routes:** migrate 11 controllers from Annotation\Route to Attribute\Route ([cbc590a](https://github.com/moag1000/Little-ISMS-Helper/commit/cbc590ae877646dd3b0532b90fd3615903678733))
* **services:** mark 92 services as final (Symfony BP item [#9](https://github.com/moag1000/Little-ISMS-Helper/issues/9)) ([220291f](https://github.com/moag1000/Little-ISMS-Helper/commit/220291f141d6efd07213581d4888f3ac5f915b0b))
* **voters:** mark 25 voters as final (Symfony BP item [#9](https://github.com/moag1000/Little-ISMS-Helper/issues/9)) ([c788b3d](https://github.com/moag1000/Little-ISMS-Helper/commit/c788b3d62e1e71ff434d9bc783f7b596496ff089))


### Reverted

* **i18n:** restore 175 translation files to pre-sweep state ([831c6ba](https://github.com/moag1000/Little-ISMS-Helper/commit/831c6ba9af2ffa33ec34690a8e6c52aa529333de))
* **i18n:** unstage 175 translation files erroneously included in 5cec4e26 ([e188be4](https://github.com/moag1000/Little-ISMS-Helper/commit/e188be41bbcfab4cb93ac1ddbdf8a27d2c290846))


### Documentation

* **design-system:** align token-table with current fairy-aurora.css ([5f5dbbb](https://github.com/moag1000/Little-ISMS-Helper/commit/5f5dbbb92109887cf29d0f31514bf58d6b8d4684))
* **lifecycle:** X.5 — ADR + user-guide + CLAUDE.md ([#411](https://github.com/moag1000/Little-ISMS-Helper/issues/411)) ([dadd3fc](https://github.com/moag1000/Little-ISMS-Helper/commit/dadd3fc70ce7fbbc51d8a938581da4017297c576))
* **plan:** add Sprint Y.2b — entity show-page lifecycle UI sweep ([3ec858f](https://github.com/moag1000/Little-ISMS-Helper/commit/3ec858f92f7f67081bd5fa8c988db7161f883941))
* **plan:** lifecycle foundation pilot — 16 parallelizable tasks ([8fdbf1a](https://github.com/moag1000/Little-ISMS-Helper/commit/8fdbf1ac3731fae5a8ee551a8584b164e84c4ca1))
* **plan:** workflow-system unification (Y.0-Y.4 migration) ([5567cd6](https://github.com/moag1000/Little-ISMS-Helper/commit/5567cd6af2f4969886dd54e8cd0f47411aae6b95))
* **spec:** lifecycle foundation pilot — Symfony Workflow adoption ([6a74395](https://github.com/moag1000/Little-ISMS-Helper/commit/6a743956b2fd809bfbe74f13ce2151c8634a33e9))

## [3.6.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.5.2...v3.6.0) (2026-05-12)


### Added

* 3.6.0 — Sprint 2 — Bulk-Import for Risk + BusinessProcess + VVT-BfDI-Export + Alva-Hints ([cde7842](https://github.com/moag1000/Little-ISMS-Helper/commit/cde7842909cc0d4d0680404011daeb37510b6165))


### Fixed

* **alva-hint:** 6 action-routes mismatch with HTTP-method (405 fix) ([4957dc8](https://github.com/moag1000/Little-ISMS-Helper/commit/4957dc8e57fe7d5e92d0ed35b12a2b672f3f8d99))
* **alva-hint:** register missing Stimulus controller so hint buttons work ([b4bc844](https://github.com/moag1000/Little-ISMS-Helper/commit/b4bc844fb54f07ee44666f776454b64573b756da))
* **ui:** duplicate-header sweep — admin-templates + inline h1 fixes ([d72ca3d](https://github.com/moag1000/Little-ISMS-Helper/commit/d72ca3dec25d21d8376129dc6c9d81430736e0b8))

## [3.5.2](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.5.1...v3.5.2) (2026-05-11)


### Fixed

* 3.5.2 — bulk-import wizard + audit-xlsx + aurora-sweep + quality-gates ([e9e1918](https://github.com/moag1000/Little-ISMS-Helper/commit/e9e19181787647a97aa9844b33da66c04faff137))
* **policy-wizard:** bestandsaufnahme — embed-block domain-propagation + Aurora pill replacement ([a2d40a5](https://github.com/moag1000/Little-ISMS-Helper/commit/a2d40a59c1400cb972b68abcb610cc810c17fcfb))
* **scheduled-report:** tenantContext method getTenantId() → getCurrentTenantId() ([8f309c2](https://github.com/moag1000/Little-ISMS-Helper/commit/8f309c2da53a1ed74643d1be9748f7e324bc40ba))

## [3.5.1](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.5.0...v3.5.1) (2026-05-11)


### Documentation

* **plan:** roadmap v5 — DACH refocus + UX-specialist DS-integration patches ([85e0a81](https://github.com/moag1000/Little-ISMS-Helper/commit/85e0a81dd544fef07a0c176c40954c37f5f77edc))
* **plan:** roadmap v6 — sprint sequencing redesign for CM-value-maximization ([4fb143c](https://github.com/moag1000/Little-ISMS-Helper/commit/4fb143c8bfdb30eddcadf109508e2be7ce8c21e4))

## [3.5.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.4.0...v3.5.0) (2026-05-11)


### Added

* **activity:** user activity-feed service + widget (V3 C6) ([e9454a4](https://github.com/moag1000/Little-ISMS-Helper/commit/e9454a4639c83221dfdef65e35bf4ac7b9e6904f))
* **admin-hub:** card-grid landing for /admin/hub (Sprint 1) ([ddabab5](https://github.com/moag1000/Little-ISMS-Helper/commit/ddabab5edbc2f186d2ba4a81ccf814de239358fb))
* **admin-hub:** cover 5 missing critical admin areas ([b24bb6e](https://github.com/moag1000/Little-ISMS-Helper/commit/b24bb6e2ac60a7dc28f3efa96b55f0340ae6054c))
* **admin-hub:** promote /admin/hub to primary entry-point ([d0ba022](https://github.com/moag1000/Little-ISMS-Helper/commit/d0ba022d911653c22d0d5db1e2b1ab646ca4c4ec))
* **admin:** integrate compliance settings into hub + tenant detail ([d37d1e0](https://github.com/moag1000/Little-ISMS-Helper/commit/d37d1e0a28e299bba7fa030a3a02df6f14d6e197))
* **admin:** per-tenant policy-doc style configurator + live preview ([7ec9808](https://github.com/moag1000/Little-ISMS-Helper/commit/7ec980805fd517e3f64f1b91b8deedbccf424b2d))
* **admin:** per-tenant report-doc style configurator (audience-aware) + live preview ([09e73a9](https://github.com/moag1000/Little-ISMS-Helper/commit/09e73a9fc9ba6f0e1501385306f121f9ad757adb))
* **alva-hint:** 10 new cross-module global rules (asset-ohne-risk, approved-doc-ohne-ack, open-incident-sla, risk-ohne-owner, overdue-audit-finding, missing-dpo, missing-bc-exercise, vuln-without-patch, missing-data-breach-proc, konzern-drift) ([be60a86](https://github.com/moag1000/Little-ISMS-Helper/commit/be60a86565c6d97a1e4a7fc1debdb39959e04f02))
* **alva-hint:** five tier-2 audit-gap-closer rules ([805dbc9](https://github.com/moag1000/Little-ISMS-Helper/commit/805dbc97fdcd197579759349c0af01c5336c6f74))
* **alva-hint:** five tier-3 strategic data-reuse rules ([d253113](https://github.com/moag1000/Little-ISMS-Helper/commit/d253113a39d998a8eda908ffe8b3f7d6e2b6b3bc))
* **alva-hint:** foundation for proactive in-app hint cards ([38c84a5](https://github.com/moag1000/Little-ISMS-Helper/commit/38c84a5ce36e689d24de3a2e4402c3a6ef68788f))
* **alva-hint:** four tier-1 regulatory hint rules ([397d1a7](https://github.com/moag1000/Little-ISMS-Helper/commit/397d1a772b0e4751cbd0ce1fcf7c3ba158e45270))
* **alva-hint:** global /alva-hints inbox page + nav link ([354ed22](https://github.com/moag1000/Little-ISMS-Helper/commit/354ed220b95fbe0e7d0b2d86ddc15a7d4f369666))
* **alva-hint:** render hint-slot on 30+ index pages, 5 dashboards, wizards + admin ([e419b4c](https://github.com/moag1000/Little-ISMS-Helper/commit/e419b4cea854dfabe498bff1d3b3b82723e2ffb8))
* **alva-hint:** render telemetry and dismiss-rate dashboard ([0323c28](https://github.com/moag1000/Little-ISMS-Helper/commit/0323c28fa3beae360bea5e5530a7ee09e2f39d30))
* **alva-hint:** telemetry, controller test, hint versioning ([a5d3a97](https://github.com/moag1000/Little-ISMS-Helper/commit/a5d3a9774a48b75f8e17f215f579f6eb900caf40))
* **alva-hint:** tenant-global hints fn + AlvaHintService cross-module extension ([4e6d258](https://github.com/moag1000/Little-ISMS-Helper/commit/4e6d2582df35aaa5826c19440dc0370f8da05f33))
* **alva-hint:** three cross-domain rules ([385a358](https://github.com/moag1000/Little-ISMS-Helper/commit/385a358a4560ce11739857bc79f359a1c2dc0d0c))
* **approval:** business-summary block + clarification button + deadline + step name humanisation ([db7b8eb](https://github.com/moag1000/Little-ISMS-Helper/commit/db7b8ebaf18f2f5254fe8563c18348876fe8dc20))
* **asset:** AI-Agent gating + EU AI Act Art. 5 prohibited-validation (T31.2.3) ([07c8358](https://github.com/moag1000/Little-ISMS-Helper/commit/07c83580cc0354d52a174d59be3c7c0300e4c66c))
* **asset:** processing-activity M2M relation (V3 W2-Bug3) ([aa1e35f](https://github.com/moag1000/Little-ISMS-Helper/commit/aa1e35f702c093e35f734af2bb79dbbb177a5f45))
* **audit-log:** compact-view tab using _fa_audit_row macro (Sprint 7) ([6dbb65b](https://github.com/moag1000/Little-ISMS-Helper/commit/6dbb65b69e9e1c81a3f590fa8449aa2135618867))
* **audit:** add AuditLogger::logBulk() hybrid pattern (Sprint 0 Task 0.3) ([bcd9be2](https://github.com/moag1000/Little-ISMS-Helper/commit/bcd9be2db9ef3be45ce2a487f82e5c1489757cd2))
* **audit:** add AuditLogger::logBulk() hybrid pattern (Sprint 0 Task 0.3) ([0bc2dec](https://github.com/moag1000/Little-ISMS-Helper/commit/0bc2dece8cd5bfc6e7a1624078a6abe8f81026f4))
* **audits:** Cross-Cutting Klassifikatoren — AuditFinding source + CorrectiveAction actionType + ChangeRequest clauseReference (T31.3.1) ([4c3a994](https://github.com/moag1000/Little-ISMS-Helper/commit/4c3a994ab2fefc9135153cbb85b4e84d797e51e5))
* **audit:** wire dead saveProgress button + dashboard widget-actions ([84ecc3d](https://github.com/moag1000/Little-ISMS-Helper/commit/84ecc3dafaa21fc05db3e3151f5185f41b69eeae))
* **aurora-components:** admin-panel macros + Stimulus controllers (Sprint 3) ([3d811d3](https://github.com/moag1000/Little-ISMS-Helper/commit/3d811d309cc3833f78fc5327bb5782667e4ae9c2))
* **aurora:** 4 new core UI components — toast, table, action-bar, bulk-action-bar (V3 W3-UX) ([51bdca0](https://github.com/moag1000/Little-ISMS-Helper/commit/51bdca0036942b4254f59ccb1c067dfbafa62cfd))
* **aurora:** add 3 v4 macros for upcoming wizard/diff/condition UIs (Sprint 0 Task 0.4) ([6360d4c](https://github.com/moag1000/Little-ISMS-Helper/commit/6360d4cc33202019f9d2423ce96c2ffba110063c))
* **aurora:** add 3 v4 macros for upcoming wizard/diff/condition UIs (Sprint 0 Task 0.4) ([5469fcb](https://github.com/moag1000/Little-ISMS-Helper/commit/5469fcb5824805ad6d7b966f419d74aea0a6b112))
* **automation:** V1-Backlog UF-3 audit-log verify + WS-2 acceptance-expiry cron (V3 W2-M8) ([c30243b](https://github.com/moag1000/Little-ISMS-Helper/commit/c30243b5b82d531e41eeb281cba663febc5c499a))
* **bcm:** Person-Rollout Phase B1 — BCM cluster owner-fields use Person ([7c8a858](https://github.com/moag1000/Little-ISMS-Helper/commit/7c8a858c8dd3e51bec0e2c4990fc21340b3a3f34))
* **bcm:** structured JSON fields per BCM-Specialist (T31.2.4) ([8bd1677](https://github.com/moag1000/Little-ISMS-Helper/commit/8bd167771143126c2ccbc2e3774114da5d082220))
* **bsi-mapping:** expand IT-Grundschutz coverage from 15 → 106 Bausteine ([9807e9c](https://github.com/moag1000/Little-ISMS-Helper/commit/9807e9c27706b298db6e72c06c70e6de15ddf8e2))
* **bsi:** canonical catalogue tree for IT-Grundschutz-Kompendium 2023 ([67bb14b](https://github.com/moag1000/Little-ISMS-Helper/commit/67bb14ba094adec21ed810aa71ead041074ff073))
* **bsi:** single canonical loader + deprecate 5 old loaders ([b1a6249](https://github.com/moag1000/Little-ISMS-Helper/commit/b1a624939ee39b1201e54ab2b629daea273733a3))
* **bulk:** canonical bulk-action-bar CSS + Stimulus per design-system spec ([90d04cb](https://github.com/moag1000/Little-ISMS-Helper/commit/90d04cb94c21117772435901ec6437cefbdeaad7))
* **catalogues:** add ISO 27017/18/27701/42001/PCI-DSS + BSI-C5:2020 full + Grundschutz variants ([aa443c3](https://github.com/moag1000/Little-ISMS-Helper/commit/aa443c36dd0fd5de66a9ace9c3d2178f93be0b7e))
* **catalogues:** bundle NIST CSF 2.0 active subcategories as JSON ([d17bd42](https://github.com/moag1000/Little-ISMS-Helper/commit/d17bd42bdbf32d1124ae529717c3fe005f912718))
* **catalogues:** DORA Level-2 RTS/ITS expansion (131 new requirements) ([b4976ac](https://github.com/moag1000/Little-ISMS-Helper/commit/b4976ace57992a1b33308b5473a90e1826411787))
* **catalogues:** EU AI Act + NIS2UmsuCG full + ISO 27017/18 expansion ([d8d2ca3](https://github.com/moag1000/Little-ISMS-Helper/commit/d8d2ca3cc846494fa284db1937a9417ccda6add7))
* **catalogues:** GDPR (99 Articles) + EU CRA (50 entries) + NIS2 (70 entries) full ([7183f23](https://github.com/moag1000/Little-ISMS-Helper/commit/7183f235815a16d0557de82dba9316d0096b6338))
* **cert-bundle:** enrich INDEX.csv with approver/sha256/run_id + multi-framework support ([9f2fea2](https://github.com/moag1000/Little-ISMS-Helper/commit/9f2fea2667de30357d9865bf15f753db90cab6e7))
* **cert-bundle:** konzern-scoped multi-tenant export with aggregated INDEX + RACI ([a5b3ec5](https://github.com/moag1000/Little-ISMS-Helper/commit/a5b3ec5334b998350536b4fc4e884d5fbf5c2515))
* **cert-bundle:** multi-framework parameter (Audit-V3 A3) ([3660dc9](https://github.com/moag1000/Little-ISMS-Helper/commit/3660dc97919edb3f7ceb26eaab082833f87e0ce0))
* **comments:** adopt _isms_comment_thread in 3 more show-pages (V3 W3-Aurora comments) ([99941d5](https://github.com/moag1000/Little-ISMS-Helper/commit/99941d585305232c2788072df6574a2ba8335c2c))
* **comments:** adopt _isms_comment_thread in 3 show-pages (V3 W2-H3) ([8c2b140](https://github.com/moag1000/Little-ISMS-Helper/commit/8c2b140c5a5e8420f3d0b32da1cf495c20f5bbec))
* **compliance-wizard:** add BSI C5:2026 readiness wizard ([21bf0e3](https://github.com/moag1000/Little-ISMS-Helper/commit/21bf0e3f23608b31177838a5857af9271ea7fd96))
* **compliance-wizard:** add EU AI Act, EUCS and CRA readiness wizards ([4d76cc9](https://github.com/moag1000/Little-ISMS-Helper/commit/4d76cc9cd5948d52eb1ef5037355c8999f427953))
* **compliance-wizard:** add NIS2 maturity ladders (Baseline / Enhanced) ([c20345f](https://github.com/moag1000/Little-ISMS-Helper/commit/c20345f3a04f60604d840fe2a055339c3566016b))
* **compliance-wizard:** add PCI-DSS v4.0.1 and SOC 2 Type II readiness wizards ([4b1913c](https://github.com/moag1000/Little-ISMS-Helper/commit/4b1913c013f3ec7a51e4e38bd54456ac5ffabe27))
* **compliance-wizard:** Alva-fairy import for shipped mapping libraries ([14ce2a3](https://github.com/moag1000/Little-ISMS-Helper/commit/14ce2a3500c4de4c86d306e24e653a9aa63c5258))
* **compliance-wizard:** on-demand data takeover from mapped frameworks ([da01d4c](https://github.com/moag1000/Little-ISMS-Helper/commit/da01d4c2d9b837b6bd570f3e6501344913e666ed))
* **compliance-wizard:** V4-EF-3 — Wizard-History Diff-View ([9be64ed](https://github.com/moag1000/Little-ISMS-Helper/commit/9be64ed436ab67e331c12a55e9b55988637ae357))
* **compliance:** V4-EF-5 + V4-EF-8 — CM-Heatmap-Drill + Cert-Bundle-Preflight ([32f9b94](https://github.com/moag1000/Little-ISMS-Helper/commit/32f9b94e3140debaefa024f09ac7d3128ee59e48))
* **consent:** GDPR Art. 7(3) Widerruf-Tracking — withdrawnAt + reason + channel (T31.1.3) ([c582188](https://github.com/moag1000/Little-ISMS-Helper/commit/c582188d88c0b0af3fb5fe4cb3d4f5f7af1dec55))
* **content:** author 8 BSI policy bodies — awareness/cloud/deletion/detection/emergency/travel/iam/incident_response ([9b2e4fc](https://github.com/moag1000/Little-ISMS-Helper/commit/9b2e4fcefd3aa050265cf3d663aad0777971d9bc))
* **content:** consolidate 25 BSI + 7 ISO policy bodies into batch4/batch5 ([1196846](https://github.com/moag1000/Little-ISMS-Helper/commit/1196846846b75cc545e28b5169a34670f8cc4d90))
* **content:** re-author 13 thin ISO 27001 policy bodies to specialist depth (6-11K chars each) ([98d768c](https://github.com/moag1000/Little-ISMS-Helper/commit/98d768cbd1205774b2a83403fccea271609c70c7))
* **content:** seed + author 10 ISO 27701:2025 PIMS policy templates ([440ec44](https://github.com/moag1000/Little-ISMS-Helper/commit/440ec4476c063c627e59fdddb84b4eb9211a7943))
* **content:** seed + author 10 SOC 2 Trust Services Criteria policy templates ([f5ca42a](https://github.com/moag1000/Little-ISMS-Helper/commit/f5ca42aec3b495645dbd0a0d9271fbe3cc018049))
* **content:** seed + author 10 TISAX policy templates (VDA ISA + PSx + DSx) ([5cb15a7](https://github.com/moag1000/Little-ISMS-Helper/commit/5cb15a7e2610b9e0a877581539f7a5a26394df30))
* **content:** seed + author 12 BSI C5:2026 cloud security policy templates ([88ec018](https://github.com/moag1000/Little-ISMS-Helper/commit/88ec0182b933bd2da620c5787b121d427c1e7e54))
* **content:** seed + author 12 NIS2 policy templates (Art. 21 measures + Art. 23 reporting) ([f957a15](https://github.com/moag1000/Little-ISMS-Helper/commit/f957a155ebf6d3da2b29ece5ee356b6c2689956a))
* **content:** seed + author 15 additional BSI Bausteine (APP/SYS/NET/INF/IND) ([926a065](https://github.com/moag1000/Little-ISMS-Helper/commit/926a06589caf49d2687f4d0c8e2b451d49734196))
* **content:** seed + author 8 KRITIS sector-specific B3S policy templates ([8781452](https://github.com/moag1000/Little-ISMS-Helper/commit/8781452a102d6efc72e3616eabb1764d25ad56c8))
* **controls+risk+supplier:** Sprint 6-7 — Control effectiveness/cloud + RiskType DORA-ICT + Supplier MaRisk (T31.5+) ([5b84a28](https://github.com/moag1000/Little-ISMS-Helper/commit/5b84a28858ad041cd31181562fc42403cc63a669))
* **coverage:** inverse-impact for control/asset/risk (V3 B6) ([95cc1dd](https://github.com/moag1000/Little-ISMS-Helper/commit/95cc1ddd2aad0024f2cc0a94d2f8833608f8ef76))
* **dashboard:** compliance-manager dashboard (V3 C2) ([a860d97](https://github.com/moag1000/Little-ISMS-Helper/commit/a860d97a46558b5e5ac0ad8d37a46faf35d1c9eb))
* **de-fitness:** BAFA LkSG annual-report CSV export and DPIA PDF SDM block ([bca70e9](https://github.com/moag1000/Little-ISMS-Helper/commit/bca70e937b1cc7e608190109aa556c3452d1e774))
* **de-fitness:** wire UI for NIS2 MUS, LkSG, and SDM 3.1 ([ef8df47](https://github.com/moag1000/Little-ISMS-Helper/commit/ef8df4732fc71b9b695bf934a1d4f0f15a946882))
* **design-system:** apply ISMS Audit-Trail to workflow instance approval history (S2-extension) ([af1fef4](https://github.com/moag1000/Little-ISMS-Helper/commit/af1fef4657bab58742715e5a8bfa8cd203530c3f))
* **design-system:** implement ISMS Audit-Trail Aurora pattern (S2) ([5f1be20](https://github.com/moag1000/Little-ISMS-Helper/commit/5f1be204f292cd052efa98e6677a91fb20140feb))
* **design-system:** implement ISMS Risk-Matrix Aurora pattern (S1) ([1cd665a](https://github.com/moag1000/Little-ISMS-Helper/commit/1cd665ae8373d17ad58cb8d861c5d5fb2c10fec9))
* **document:** effectiveness review workflow + warning-acknowledgement audit + step-7 explicit confirmation ([724308c](https://github.com/moag1000/Little-ISMS-Helper/commit/724308c43933bad1c8505a9000ca5ee9c04da911))
* **document:** policy body preview on show + junior-friendly drift wording ([88c5ad3](https://github.com/moag1000/Little-ISMS-Helper/commit/88c5ad3997db9b0db50f08d22e301a9c111b7b7a))
* **document:** review-cycle auto-set on approval (V3 W2-LB-8 + WS-9) ([5c4f13e](https://github.com/moag1000/Little-ISMS-Helper/commit/5c4f13ed9ca2177a36bcfea195cf8d9b7a6f851d))
* **dpia:** map SDM 3.1 protection goals onto DSFA ([5220e37](https://github.com/moag1000/Little-ISMS-Helper/commit/5220e370b1a309a39639dbead5b88cf5b90f1958))
* **dpia:** review-cycle reminder cron (V3 W2-FV-7) ([72021e1](https://github.com/moag1000/Little-ISMS-Helper/commit/72021e108b0f40bb96f2278bb12027620501dec7))
* **dsr:** GDPR Art. 12(3) Frist-Tracking — responseAt + extendedDeadline + reason + document + method + rejection (T31.1.4) ([26a2108](https://github.com/moag1000/Little-ISMS-Helper/commit/26a21086be7888206d9f5db2ad0831d22fe519b5))
* **events:** 5 auto-reactions (DPIA/Training/Risk/CA/Ack) (V3 C3) ([f5e46dd](https://github.com/moag1000/Little-ISMS-Helper/commit/f5e46dd79b004dc4d419e65d5d9771a1babc365d))
* **events:** asset-schutzbedarf DPIA-check listener (V3 W2-WS-10) ([f517546](https://github.com/moag1000/Little-ISMS-Helper/commit/f51754613dda4b061456eb3980e33361c6443a97))
* **events:** expand DPIA-trigger to Asset.dataClassification + vulnerable-categories (V3 W2-H5) ([8a8ee3c](https://github.com/moag1000/Little-ISMS-Helper/commit/8a8ee3cec72ab5986a1bea0ddc60065c06080b98))
* **events:** framework-import auto-coverage-check (V3 W2-WS-12) ([e196314](https://github.com/moag1000/Little-ISMS-Helper/commit/e1963145f2bd318c878a5f1786efba2acedd0f6d))
* **events:** notifications for auto-reactions (V3 W2-H4) ([27fdd98](https://github.com/moag1000/Little-ISMS-Helper/commit/27fdd98062f50d53f188ea6d8bafbf9b41628e5f))
* **events:** severity-based CA-due-days config (V3 W2-WS-7) ([5be7245](https://github.com/moag1000/Little-ISMS-Helper/commit/5be7245a649536b92f1682b13edf9f51141925ab))
* **form-theme:** file/range/date/time/datetime widgets im Aurora cyber-input ([96826d0](https://github.com/moag1000/Little-ISMS-Helper/commit/96826d0b444cdf37dc21ae8e6d8d0757e3c22d94))
* **forms:** add _fa_cyber_field macro for hand-rolled Aurora-Frame inputs ([f48cf1c](https://github.com/moag1000/Little-ISMS-Helper/commit/f48cf1c4c3f29b212a98e0da54f8009e347cf5d9))
* **i18n:** make management-report + cert-bundle PDF templates fully translatable (DE+EN) ([251055d](https://github.com/moag1000/Little-ISMS-Helper/commit/251055d87dbf2aba79bb284af85b8f80d925a0b7))
* **i18n:** make MRIS audit-report PDF fully translatable (DE+EN) ([444bfc4](https://github.com/moag1000/Little-ISMS-Helper/commit/444bfc4081cb0129d92399b7455c60cb9512d060))
* **incident:** ISO A.5.28 evidence + DORA Art. 17-19 ICT-incident-fields (T31.2.2) ([57b5ac3](https://github.com/moag1000/Little-ISMS-Helper/commit/57b5ac3a29e67cd6ccc2485f240cfb3968b8c0d2))
* **incident:** linked-risk update-button + audit-trail (V3 W2-FV-5) ([04bb60f](https://github.com/moag1000/Little-ISMS-Helper/commit/04bb60f2a25d10fe7f0f6e3216efd7b6e142ea3c))
* **isms:** approval-stages + comment-thread aurora-patterns (V3 C7) ([851fe55](https://github.com/moag1000/Little-ISMS-Helper/commit/851fe5513876822fdaec08413db8212fc522d60b))
* **konzern-rollup:** quarterly trend sparkline + one-pager pdf export skeleton ([19c806f](https://github.com/moag1000/Little-ISMS-Helper/commit/19c806fea5d59aaa37904c258e012872b53590eb))
* **management-review:** ISO 27001 §9.3 norm-fields (T31.2.5) ([daccc7e](https://github.com/moag1000/Little-ISMS-Helper/commit/daccc7eb4fa22987fa9d90a7401698177bf06796))
* **mappings:** add BSI C5:2020 ↔ C5:2026 cross-framework mapping (pilot) ([aaa47dd](https://github.com/moag1000/Little-ISMS-Helper/commit/aaa47ddd8c54f28dcc289371a386ecd17d8d888e))
* **mappings:** BSI C5:2026 ↔ NIS2 Art. 21 cross-framework mapping ([c737edb](https://github.com/moag1000/Little-ISMS-Helper/commit/c737edb96974fb285ca865bf6f48c5294f74e793))
* **mappings:** bundle BSI C5:2026 catalogue + redo C5:2020↔2026 with real IDs ([e784d48](https://github.com/moag1000/Little-ISMS-Helper/commit/e784d48bd6744d2528a93985af7bd2e9a5a7eb41))
* **mappings:** C5:2026 ↔ ISO27001 + ISO27001 ↔ NIST CSF 2.0 sweep ([db516e5](https://github.com/moag1000/Little-ISMS-Helper/commit/db516e5e4f1d26832ae87cbaadc1f7b3e2a5e482))
* **mappings:** DORA ↔ NIS2 lex-specialis mapping (Article 4(1) NIS2) ([aa376c7](https://github.com/moag1000/Little-ISMS-Helper/commit/aa376c70a073fb699b55dedc4b842af065cd32f9))
* **mappings:** EUCS / CRA / NIS2 / ISO27001 cross-framework sweep + SIM/OIS fix ([6c32730](https://github.com/moag1000/Little-ISMS-Helper/commit/6c3273078f62a27e30e31580bee569e9f16caf2b))
* **mappings:** full catalogues + working bidirectional import (2755 mappings live) ([2a3eda7](https://github.com/moag1000/Little-ISMS-Helper/commit/2a3eda7005b68cbe39cd56f9015be7751c212f24))
* **mappings:** seven new cross-framework pairs (705 mappings, +DB total 3543) ([129906e](https://github.com/moag1000/Little-ISMS-Helper/commit/129906ed36915b58c72f3c6a3cc406aa3cd5012b))
* **menu:** expose 12 hidden modules via mega-menu (Audit-V3 A2) ([fa22570](https://github.com/moag1000/Little-ISMS-Helper/commit/fa2257032604b906424604daf4a5c3bcefd11f2b))
* **mgmt-review:** auto-collect from §9.3 sources (V3 B4) ([986c947](https://github.com/moag1000/Little-ISMS-Helper/commit/986c94751e78ee0cc41df3945cf076801cd65e84))
* **migration:** Sprint-1 norm-fields — Risk justifikation, Consent withdrawal, DSR frist-tracking (T31.1.7) ([3af1d49](https://github.com/moag1000/Little-ISMS-Helper/commit/3af1d4928e8912b12382f447a9f6a64d01db54e1))
* **migration:** Sprint-2 norm-fields — Incident DORA + BCM JSON + ManagementReview (T31.2.6) ([e327d02](https://github.com/moag1000/Little-ISMS-Helper/commit/e327d02b213d707876cf8acde6a8f53190bc43ee))
* **modules:** 8 konsolidierte Module-Keys + ModuleAwareFormTrait für FormType-Gating ([2f21e01](https://github.com/moag1000/Little-ISMS-Helper/commit/2f21e01c6fc990db6324d4d30ca35f99bced7e8c))
* **modules:** add 6 new module-keys for v4-roadmap features (Sprint 0 Task 0.2) ([a8c38fa](https://github.com/moag1000/Little-ISMS-Helper/commit/a8c38fac1e296a8d8a0e12662f7d05c709661f5d))
* **modules:** add 6 new module-keys for v4-roadmap features (Sprint 0 Task 0.2) ([02817ed](https://github.com/moag1000/Little-ISMS-Helper/commit/02817edeb7629f5c96e21cde33ee4159a4a46f01))
* **modules:** whole-form-gating 8 GDPR+BCM controllers (T31.2.1) ([e13edce](https://github.com/moag1000/Little-ISMS-Helper/commit/e13edce2354dce025317a91db49c874852c7990f))
* **my-day:** central inbox aggregator (V3 C1) ([e8138f7](https://github.com/moag1000/Little-ISMS-Helper/commit/e8138f7a136da50f93444ef12d4f065844794817))
* **nav:** cm-dashboard in mega-menu (V3 W2-H2) ([9346b50](https://github.com/moag1000/Little-ISMS-Helper/commit/9346b50b4d145577287fd63e623d867a5f589bc1))
* **nav:** item-level module-gating for Operations + Compliance panels ([ccbcb0b](https://github.com/moag1000/Little-ISMS-Helper/commit/ccbcb0b1cbe5fe542b4786993e965129283d4dd4))
* **nav:** item-level module-gating for Operations + Compliance panels ([ecfa11e](https://github.com/moag1000/Little-ISMS-Helper/commit/ecfa11e2ab8912727c635e54efbe06bf9e9b1f9a))
* **nis2:** BSI MUS export for Article 23 incident reporting ([c8932ad](https://github.com/moag1000/Little-ISMS-Helper/commit/c8932ad9d212171f80c87181898645603738f75b))
* **objective+aurora:** close T31.5.1 + Plan-2 alva-z fallback gaps ([4923198](https://github.com/moag1000/Little-ISMS-Helper/commit/492319851d60f28e7d53f3c98bae51dd877edaf4))
* **objective+aurora:** close T31.5.1 + Plan-2 alva-z fallback gaps ([0765dfc](https://github.com/moag1000/Little-ISMS-Helper/commit/0765dfc3aa6873fa40fa913c07a774fb96980a9d))
* **policy-doc:** adopt design-system 5-slot template (cover/toc/history/body/signature) for PDF + show-view ([0818608](https://github.com/moag1000/Little-ISMS-Helper/commit/081860832d22fdb24680e885e050376bea2ba95c))
* **policy-wizard:** 93 Annex-A control titles + Junior-friendly descriptions ([4b1b4df](https://github.com/moag1000/Little-ISMS-Helper/commit/4b1b4dfb9a576a83bfa5434313bf9cbb32d57023))
* **policy-wizard:** add ISO 27001 PolicyTemplate seed (25 templates) ([7e5a48c](https://github.com/moag1000/Little-ISMS-Helper/commit/7e5a48c9303d8ced1f4fc5d9465a778de1300c77))
* **policy-wizard:** approver-role validation per topic + audit-trail of role match/mismatch ([bd3fa60](https://github.com/moag1000/Little-ISMS-Helper/commit/bd3fa603728d156176ad8238b196083514096b7e))
* **policy-wizard:** auto-route approval to ROLE_TOP_MGMT user when present ([0735c79](https://github.com/moag1000/Little-ISMS-Helper/commit/0735c79f50106ca00786edd8528166c230f07380))
* **policy-wizard:** auto-update SoA implementation_status on document generation ([704a159](https://github.com/moag1000/Little-ISMS-Helper/commit/704a1599ab53c270ec3abf453810fed7ef852536))
* **policy-wizard:** close 16 Junior-ISB wishes + NIS-2/DORA lex specialis ([ea1d487](https://github.com/moag1000/Little-ISMS-Helper/commit/ea1d48706ee37c15e07a5b32a805a320603a8bd8))
* **policy-wizard:** cross-framework coverage matrix + workflow/soa/approval links on result page ([b783203](https://github.com/moag1000/Little-ISMS-Helper/commit/b783203617c60c2410c9bfb451340e734a838942))
* **policy-wizard:** editable policy bodies post-generation (drift-aware) ([b362810](https://github.com/moag1000/Little-ISMS-Helper/commit/b3628108f16105e643581576425067bb2c490ec5))
* **policy-wizard:** expose NIS2/TISAX/SOC2/C5 in standard picker + 3 new industry presets ([8e286cb](https://github.com/moag1000/Little-ISMS-Helper/commit/8e286cbc84000d21cdec36b12d5b94b3dec2f27f))
* **policy-wizard:** junior-friendly annex-a klartext + dora q-preview + crypto algo explanations ([4065534](https://github.com/moag1000/Little-ISMS-Helper/commit/40655344c2bbc93d7a23b2e675e0b927289a821b))
* **policy-wizard:** Junior-ISB UX rollout + 5 Bestandsaufnahme MUST-have items ([0e39c54](https://github.com/moag1000/Little-ISMS-Helper/commit/0e39c5411342547d6dad5ccfe03c06843e2d141e))
* **policy-wizard:** Person-Rollout Phase A — Step-4 Roles person-pickers ([0c94d38](https://github.com/moag1000/Little-ISMS-Helper/commit/0c94d38d4487b87b5c9d5c765927bc0a472bc22d))
* **policy-wizard:** Policy-Wizard W1-W7 + GDPR/DORA/BSI/BCM/PIMS + DPO veto + 4 industry presets ([d3ffa63](https://github.com/moag1000/Little-ISMS-Helper/commit/d3ffa6399ed80a3d84968cf4e698e51b14da60ad))
* **policy-wizard:** prominent norm-anker header + bsi 200-2 interval guidance + dora-validity + climate-change badge ([30b2f97](https://github.com/moag1000/Little-ISMS-Helper/commit/30b2f97818d3b1801530b4b3e3640892e00931cc))
* **policy-wizard:** replace step 7 raw JSON blob with readable review summary ([3fc2049](https://github.com/moag1000/Little-ISMS-Helper/commit/3fc20494447b7497953ff20b5c6eef9bba2643d3))
* **policy-wizard:** Step 2 prefill + Location-MultiSelect + AuditFinding picker + Aurora form-theme cleanup ([b8737c6](https://github.com/moag1000/Little-ISMS-Helper/commit/b8737c60cba6491a9704cce0f1c856736571eb91))
* **policy-wizard:** W1: Domain + audit-readiness baseline (39 files, 5539 LOC) ([0a483d2](https://github.com/moag1000/Little-ISMS-Helper/commit/0a483d2e4a66755ea514491a7896c5e056ea9560))
* **policy-wizard:** W2: 7-step Wizard core + Sandbox + Targeted re-run (50 files, 5816 LOC) ([392f8d7](https://github.com/moag1000/Little-ISMS-Helper/commit/392f8d70dc89e7e00c411f78f742f7602c88dc40))
* **policy-wizard:** W3 content refinements — agent post-commit polish ([268b809](https://github.com/moag1000/Little-ISMS-Helper/commit/268b809504060de93c120507bedba497a8023bbd))
* **policy-wizard:** W3: DocumentGenerator + SoA + Konzern push-down + DPO veto + content (55 files, 11583 LOC) ([91befe9](https://github.com/moag1000/Little-ISMS-Helper/commit/91befe9bdeac9463a4246acfa55101ae122aa60a))
* **policy-wizard:** W3.5: close 4 integration gaps + production triggers (37 files) ([b1ec20d](https://github.com/moag1000/Little-ISMS-Helper/commit/b1ec20db80375fc5b234c6bc420d8b0caf5c587f))
* **policy-wizard:** W4: DORA addon + IndustryPresetBundle + Bestandsaufnahme + DORA Compliance-Checks (59 files, 8989 LOC) ([ccec18b](https://github.com/moag1000/Little-ISMS-Helper/commit/ccec18b312833d44401669ced3bb5b7acd70d313))
* **policy-wizard:** W5: BSI Grundschutz + BCM (62 files, 17316 LOC) ([1f64b50](https://github.com/moag1000/Little-ISMS-Helper/commit/1f64b5013f4bde87714d7d10e38fb07753fab011))
* **policy-wizard:** W6: DPO Phase + GDPR-section pattern (53 files, 10316 LOC) ([893bfe0](https://github.com/moag1000/Little-ISMS-Helper/commit/893bfe0fa8023c01192d52e00cabf2e98364daca))
* **policy-wizard:** W7: PDF + ZIP exports + Konzern rollup + diff UX + Alva-Hints + dashboard widgets (63 files, 9994 LOC) ([ef90598](https://github.com/moag1000/Little-ISMS-Helper/commit/ef905982b9fabdf7ef8e2adddb0be3de16068a5a))
* **presets:** industry presets de-mittelstand/kritis/health/saas (V3 C4) ([491a666](https://github.com/moag1000/Little-ISMS-Helper/commit/491a66665bb781b3f9a87d2a448e6bb548be73fb))
* **presets:** real industry-preset loader + admin UI (V3 W2-M3) ([1064f25](https://github.com/moag1000/Little-ISMS-Helper/commit/1064f25eb20839768487b8f2a5b6ff62e5096c06))
* **privacy+incident:** Person-Rollout Phase B2 — privacy/incident/audit owner-fields use Person ([37ea530](https://github.com/moag1000/Little-ISMS-Helper/commit/37ea530ea4a61235e951a60e7876e9538789bfba))
* **profile:** clearer password rules + always-on length validation ([2fa09d3](https://github.com/moag1000/Little-ISMS-Helper/commit/2fa09d3b6e8f888c36e9a2fcb3b224412df7738c))
* **quick-fix:** all-in-one Operator-UI — DataRepair-Operations integriert ([7d8dce4](https://github.com/moag1000/Little-ISMS-Helper/commit/7d8dce427e85baaf3bb782e1336a40ce17948104))
* **quick-fix:** auto-reconcile additive schema drift on runtime exception ([1eb2b47](https://github.com/moag1000/Little-ISMS-Helper/commit/1eb2b478650f1efad9dc8fc0930e38171632a978))
* **quick-fix:** auto-reconcile additive schema drift on runtime exception ([14b6683](https://github.com/moag1000/Little-ISMS-Helper/commit/14b6683a67aaa1fda44e9a5184f02c05e73eecbf))
* **report-doc:** design-system 5-slot report template ([e041cd0](https://github.com/moag1000/Little-ISMS-Helper/commit/e041cd0593dc99a903cbae0643461313f912e576))
* **reports:** locale-override for PDF routes (?locale=de|en) ([194b839](https://github.com/moag1000/Little-ISMS-Helper/commit/194b839c602a5d2c5e7fc797de23ac7a64a3229c))
* **reports:** migrate 10 management_reports PDF templates to _fa_report_doc 5-slot macro (Wave 1) ([8014268](https://github.com/moag1000/Little-ISMS-Helper/commit/8014268b00de1b2c090a456c2c26e07d7d02262f))
* **reports:** UI locale-switch link below each PDF download button ([d37a5f9](https://github.com/moag1000/Little-ISMS-Helper/commit/d37a5f983940636e1b83456513105430bc1a79e2))
* **reports:** Wave 2 — migrate group_report (7) + portfolio_report (2) to fa-report-doc macro ([27e00b5](https://github.com/moag1000/Little-ISMS-Helper/commit/27e00b5a99fd3d5e20f32f7cf87e918f2e8fbafe))
* **reports:** Wave 3 — migrate reports/ PDF templates to Aurora-token CSS ([2738875](https://github.com/moag1000/Little-ISMS-Helper/commit/27388759b288dd5dac93789a99d447e833b86767))
* **reports:** Wave 4 — soa/audit/audit_freeze PDFs to Aurora tokens + remove raw hex ([2516537](https://github.com/moag1000/Little-ISMS-Helper/commit/2516537ec528d3abf3286741deca545a9d15b538))
* **reports:** Wave 5 — pdf/ analysis + certification_bundle templates, Aurora tokens ([b033340](https://github.com/moag1000/Little-ISMS-Helper/commit/b0333404802db9f0a1a448c2a8c0e3278cab45a9))
* **reports:** Wave 6 — compliance_wizard gap_report macro + pdf Aurora tokens ([cab4d51](https://github.com/moag1000/Little-ISMS-Helper/commit/cab4d51840c10157c6e615781e48f2ca82e2b27d))
* **reports:** Wave 7 — incident/privacy/DORA PDF templates to Aurora tokens ([917d31d](https://github.com/moag1000/Little-ISMS-Helper/commit/917d31d107969e6ec3ea9cab5e7565dae9871aaa))
* **reports:** Wave 8 — mris/prototype_protection/management_review/report_builder PDFs ([44d98ad](https://github.com/moag1000/Little-ISMS-Helper/commit/44d98ad82e1acbb6b3c6e0b926877ad14cb43e39))
* **risk:** add acceptance-expiry-date for ISO Cl.8.3 (Audit-V3 A6) ([bf603d2](https://github.com/moag1000/Little-ISMS-Helper/commit/bf603d268d83a0dcd9c08e06abde05222ff90542))
* **risk:** justifikation-fields + GDPR-subset gating + RiskAcceptanceVoter (T31.1.2) ([66ad361](https://github.com/moag1000/Little-ISMS-Helper/commit/66ad361f2510b95a4ac3ba90c8ce9af64f0c60fd))
* **samples:** add Vulnerability + Patch + ChangeRequest + CorrectiveAction sample fixtures ([27b4692](https://github.com/moag1000/Little-ISMS-Helper/commit/27b4692b915e22777f9e939bf1ba9679b9a57f55))
* **schema-maintenance:** diagnose migration failures with actionable repair suggestions ([89962de](https://github.com/moag1000/Little-ISMS-Helper/commit/89962deb4d56449ffc2ee0a7d582d8e51bad89fa))
* **settings:** Tier-1 compliance settings — locale, audit window, DPO, TLP, retention + global security defaults ([36cd6af](https://github.com/moag1000/Little-ISMS-Helper/commit/36cd6aff8167ce73ee5ae7b844ae4a34d2fe6799))
* **settings:** Tier-2 operational settings — risk methodology + matrix size + wizard maturity target ([d876715](https://github.com/moag1000/Little-ISMS-Helper/commit/d876715dcfabcad09d0f7095c07269a6cf590488))
* **settings:** Tier-2 operational settings — risk methodology + matrix size + wizard maturity target ([8087adf](https://github.com/moag1000/Little-ISMS-Helper/commit/8087adf821b2ea9669e5c0868a364a2fbafbffc7))
* **settings:** Tier-3 globals + JSON sub-form-UI on tenant compliance settings ([9ac2767](https://github.com/moag1000/Little-ISMS-Helper/commit/9ac276790ea6ce952da92c91efb97277aa34c638))
* **setup-wizard:** V4-EF-1 — Industry-Preset Express-Path im Setup-Wizard ([3e91916](https://github.com/moag1000/Little-ISMS-Helper/commit/3e91916250fa9960200f223b30954614981f5003))
* **show:** risk + audit show with full collections (V3 B3) ([20145e1](https://github.com/moag1000/Little-ISMS-Helper/commit/20145e12f72756c24e8556c5b2a5df59e22af249))
* **show:** risk show with linked-assets section (V3 W2-FV-2) ([d1257d7](https://github.com/moag1000/Little-ISMS-Helper/commit/d1257d7e2b0b4ca12aa83c74b8793b602788cefe))
* **soa:** point-in-time snapshot service + as-of-date cert bundle export ([a5890b8](https://github.com/moag1000/Little-ISMS-Helper/commit/a5890b8bc6b0861c2ae8c57c70f0b07e0fa1bab8))
* **stylelint:** ban raw numeric z-index values ≥6 + fix 7 T2-misses ([5140804](https://github.com/moag1000/Little-ISMS-Helper/commit/51408044caa50ed933892a307b2cebe75eccfa2b))
* **supplier:** LkSG due-diligence fields and reporting query ([5684a58](https://github.com/moag1000/Little-ISMS-Helper/commit/5684a5809cd6e3463b87c7ac6c414ab190d275eb))
* **support-clauses:** ISO 27001 §7.2 Competence + §7.3 Awareness + §7.4 Communication (T31.4.1) ([b4062ca](https://github.com/moag1000/Little-ISMS-Helper/commit/b4062ca31179badd8a9d40db46635074d310f6cb))
* **threat-intel + fair:** Sprint-8 ThreatIntel TLP/MITRE + Quantitative-Risk FAIR (T31.8.1) ([4c8e153](https://github.com/moag1000/Little-ISMS-Helper/commit/4c8e15363416e66e081f568be6940cfaf17bfabf))
* **threat-intelligence:** full CRUD web controller + templates + tests ([dc81ee9](https://github.com/moag1000/Little-ISMS-Helper/commit/dc81ee96893cc2286b3d1f7aef49620f75605d3e))
* **tokens:** consolidate z-index stack + add --r-icon/--shadow-overlay/--surface-translucent ([1ef0637](https://github.com/moag1000/Little-ISMS-Helper/commit/1ef0637e124210e10e50b6daddb56cd2af0c7ca7))
* **translations:** add 8 translation-domain skeletons for v4-roadmap (Sprint 0 Task 0.1) ([dc0b55b](https://github.com/moag1000/Little-ISMS-Helper/commit/dc0b55bc1f35410ba859253d86ad4b85fb8f2831))
* **translations:** add 8 translation-domain skeletons for v4-roadmap (Sprint 0 Task 0.1) ([f4c1664](https://github.com/moag1000/Little-ISMS-Helper/commit/f4c166462e40a4927cdf7b3279d75e4447ac92bd))
* **twig:** _badge severity-mapping + bridge doku (Audit H2 + ROADMAP Phase 5) ([5ee583e](https://github.com/moag1000/Little-ISMS-Helper/commit/5ee583e48efe5df670bc703fa792d44b93b1c7c6))
* **twig:** complete _card macro Aurora bridge (Audit H1) ([66fdce8](https://github.com/moag1000/Little-ISMS-Helper/commit/66fdce8cfe301554d6422f0d959a6879f316c961))
* **ui:** _fa_progress Macro — Aurora Progress-Bar ([a6232ff](https://github.com/moag1000/Little-ISMS-Helper/commit/a6232ff4cbf5c78a7af9f3acbc88f6a97f468233))
* **ui:** Aurora toast + confirm helpers replacing native alert/confirm ([5145b43](https://github.com/moag1000/Little-ISMS-Helper/commit/5145b4380efde50ab65c547639b97c9bf7aed0aa))
* **ux:** V4-EF-7 + V4-EF-6 — MyDay CM-Buckets + ActivityFeed Compliance-Scope ([97f5689](https://github.com/moag1000/Little-ISMS-Helper/commit/97f56894335249aa9c94fc9d9c7ff08b7dbf6608))
* **ux:** V4-LB-1 Round-2 — MyDay +6 Buckets (Incident/Breach/Vuln/Checklist/Change/MgmtReview) ([169dc5a](https://github.com/moag1000/Little-ISMS-Helper/commit/169dc5abf684866ef77612fb69611995904631e4))
* **ux:** V4-LB-4 — Comment-Thread auf Asset/Control/CA/DSR Show-Pages ([38378f2](https://github.com/moag1000/Little-ISMS-Helper/commit/38378f251fbd0d06f5a505b5348126ca0a3f5be2))
* **wizard:** compliance-wizard snapshots + history (V3 B5) ([25fc036](https://github.com/moag1000/Little-ISMS-Helper/commit/25fc0366e37b58ec5fddeff35fde3f04aaf64067))
* **wizards:** catalogue-coverage KPI + Baseline/Enhanced maturity rollout to all 22 wizards ([eb98298](https://github.com/moag1000/Little-ISMS-Helper/commit/eb98298593765566d933f03c1a4bdbe016e67523))
* **wizards:** roll out Baseline/Enhanced maturity ladders to DORA + GDPR + AI Act ([d5fb60d](https://github.com/moag1000/Little-ISMS-Helper/commit/d5fb60def1e896e3cb0a1556d6d68f1c4b682f69))


### Fixed

* **a11y:** remove duplicate skip-link in base.html.twig (Audit-V3 A4) ([8f0275a](https://github.com/moag1000/Little-ISMS-Helper/commit/8f0275a4a3b82f248c8dcbb36a69a817568d431a))
* **activity-feed:** Document has no getTitle() — use getOriginalFilename() ([3afdabb](https://github.com/moag1000/Little-ISMS-Helper/commit/3afdabb27a46128f7f5fe6abbb98b0f86a1bd937))
* **admin-hub:** missing CSS for hub layout / search / groups ([aa10b4f](https://github.com/moag1000/Little-ISMS-Helper/commit/aa10b4f0aef9fdf77d2b84732a33bc87d71934af))
* **admin-settings:** Tier-1-aware security card + KernelTestCase coverage ([7293736](https://github.com/moag1000/Little-ISMS-Helper/commit/7293736df6986a17b2526fd2215d342bdfcf168c))
* **admin/modules:** add missing CSRF _token to activate/deactivate forms ([8b7adb2](https://github.com/moag1000/Little-ISMS-Helper/commit/8b7adb29654f0a6a711ef226d314f5db617b04cd))
* **admin:** tenant_compliance_settings breadcrumb i18n + admin.tenant_management.title (V3 W3-i18n-90) ([1dd881a](https://github.com/moag1000/Little-ISMS-Helper/commit/1dd881a47e2e1b5deb8605c1840f4317005d8db2))
* **alva-hint:** import macro at template scope + drop phantom DQL field ([6af73d6](https://github.com/moag1000/Little-ISMS-Helper/commit/6af73d68933bb4f5438610e88f1c30f36eb89c4b))
* **alva-hint:** tenant scope, snooze, role gating, and request cache ([cf139ab](https://github.com/moag1000/Little-ISMS-Helper/commit/cf139ab568d65bba0f2ce3bc2e11151bb452275e))
* **asset:** re-add AssetOwnerSyncListener (V3 W2-LB-6 follow-up) ([302bb26](https://github.com/moag1000/Little-ISMS-Helper/commit/302bb26b992f27816b71b3e71e3b1fdeca06d03c))
* **bcm:** missing _fa_empty_state import in bc_exercise/index.html.twig ([82e0238](https://github.com/moag1000/Little-ISMS-Helper/commit/82e02389c453b9e73b0d7b73beb2ae511dcc39cb))
* **bcm:** missing _fa_empty_state import in bc_exercise/index.html.twig ([925b473](https://github.com/moag1000/Little-ISMS-Helper/commit/925b473efdde37a874e793c66da599d10673c5c8))
* **bsi:** consolidate framework code BSI-Grundschutz → BSI_GRUNDSCHUTZ ([73c06dc](https://github.com/moag1000/Little-ISMS-Helper/commit/73c06dc4b3d0c0f417ea50bf71b11ff74b1fa128))
* **certification-bundle:** controls_applicable formula + Turbo-disable + 100%% escape ([80612ee](https://github.com/moag1000/Little-ISMS-Helper/commit/80612ee4def8ecd9fb42223e37ee8d4ed5a5c5cb))
* **certification-bundle:** include wizard-generated policies + skip archived legacy docs ([12ae37a](https://github.com/moag1000/Little-ISMS-Helper/commit/12ae37a66ed35fae562655fa6396cb0784aa6f9f))
* **ci+docs:** Sprint-0 readiness — phpunit deprecation policy + CLAUDE.md updates ([4ad85a7](https://github.com/moag1000/Little-ISMS-Helper/commit/4ad85a717439985bf758487f4eabdaf27c8ac149))
* **ci+docs:** Sprint-0 readiness — phpunit deprecation policy + CLAUDE.md updates ([3fb36f7](https://github.com/moag1000/Little-ISMS-Helper/commit/3fb36f7aa239af7084a538745e91f947ab61803e))
* **ci:** add untracked SetupIndustryPresetService + template + test ([3972ff7](https://github.com/moag1000/Little-ISMS-Helper/commit/3972ff7049a49807c9ceaf57e2e3d26363bce737))
* **ci:** post-merge-wave test repairs + CI schema reconcile ([cd5e2d5](https://github.com/moag1000/Little-ISMS-Helper/commit/cd5e2d5da29ce23e2fe65cb36ca3f3aa5a6f6ed3))
* **ci:** unblock CI Code-Quality stage (DQL scanner + PHPStan) ([b3d5e23](https://github.com/moag1000/Little-ISMS-Helper/commit/b3d5e235aaa47076ea80836ed8e56c055f6509cf))
* **compliance:** correct getComplianceFramework() → getFramework() / getScopedFramework() ([e8954f8](https://github.com/moag1000/Little-ISMS-Helper/commit/e8954f808baa3be3a952da46841359e60dc6abc5))
* **csrf:** add missing _token inputs to 16 raw POST-forms (CSRF-audit) ([2b72b11](https://github.com/moag1000/Little-ISMS-Helper/commit/2b72b115bc5e874864dafdb9f70d88355ccfd871))
* **dashboard:** aurora-tone progress-bars in cm-dashboard (V3 W3-Aurora dashboard) ([58669f0](https://github.com/moag1000/Little-ISMS-Helper/commit/58669f0cbc2a5c6bc8f4084eb2f5164aa7097337))
* **dashboard:** close Super-Admin tenant-less KPI inconsistency ([4d1227f](https://github.com/moag1000/Little-ISMS-Helper/commit/4d1227fe33c2c479a4cde61c39679da01dcb1290))
* **dashboard:** cm-dashboard field-naming + summary fields (V3 W2-M2) ([c072a42](https://github.com/moag1000/Little-ISMS-Helper/commit/c072a42fcf7ed418cb35988e4c1f25af961aafbb))
* **document/edit:** exclude policyBody from auto-form catch-all ([e3a2c53](https://github.com/moag1000/Little-ISMS-Helper/commit/e3a2c539b67e3c88c68a8a0a0d8bf9c69906e9d7))
* **document+nav:** close 3 policy-wizard discoverability gaps reported by user ([7e2664b](https://github.com/moag1000/Little-ISMS-Helper/commit/7e2664bea1d6512f3be28ff39054eb6785b28a2c))
* **document+wizard:** PDF preview drawer broken — inline disposition + 4 missing translations ([a488818](https://github.com/moag1000/Little-ISMS-Helper/commit/a4888185f98cf3096bdbfa45bcf75ac9eb6d2a72))
* **document:** add /document/bulk-delete-check endpoint (was 404) ([5d76835](https://github.com/moag1000/Little-ISMS-Helper/commit/5d76835f7a6fa0b050f3b7cde5c927698dffcdd6))
* **document:** add /document/bulk-export endpoint streaming a ZIP ([88d529d](https://github.com/moag1000/Little-ISMS-Helper/commit/88d529d3bddebb2cea99305325c3c415616cf673))
* **dora:** 7 further undefined-method calls in DoraComplianceController ([8938599](https://github.com/moag1000/Little-ISMS-Helper/commit/8938599ff71e639302aeba8d31869dafc0dc4af6))
* **dora:** Asset+Incident undefined-method calls ([d2dd3a9](https://github.com/moag1000/Little-ISMS-Helper/commit/d2dd3a959d9c458bd5e16881deb86ba1219d7b29))
* **dora:** Risk::getName() existiert nicht — auf getTitle() umgestellt ([7c03024](https://github.com/moag1000/Little-ISMS-Helper/commit/7c0302446d4880d33c4335caca6637961d28d3ad))
* **entity:** cascade persist on TrainingParticipation.training (CI fix) ([2da9459](https://github.com/moag1000/Little-ISMS-Helper/commit/2da945962ccae1a3f7fa3405e2e036ff5c3f2ca9))
* **fa-alert:** make {% embed %} pattern actually render output ([8b1c1e3](https://github.com/moag1000/Little-ISMS-Helper/commit/8b1c1e30dca3ef6eea71a6fbb52eb4b0a3840222))
* **form-theme:** file_widget — use form_widget_simple block instead of parent() ([10379fc](https://github.com/moag1000/Little-ISMS-Helper/commit/10379fc4f3900b47a49a2cc692a224b68f81b3bd))
* **form/consent:** Document choice_label 'title' → 'originalFilename' ([663436e](https://github.com/moag1000/Little-ISMS-Helper/commit/663436e3e5981157c4c4925653edd781197d3bd8))
* **forms:** _auto_form catch-all + asset/new field-coverage (Aurora v4 split-form bug) ([9e64f4e](https://github.com/moag1000/Little-ISMS-Helper/commit/9e64f4e891f21c5abb8672a6424771a751b08e23))
* **forms:** _auto_form catch-all + asset/new field-coverage (Aurora v4 split-form bug) ([7f085b6](https://github.com/moag1000/Little-ISMS-Helper/commit/7f085b68b6895346e23b6599f80601817189139c))
* **forms:** _form_field.html.twig auf Aurora-cyber-input umstellen (DESIGN_SYSTEM v4) ([559622c](https://github.com/moag1000/Little-ISMS-Helper/commit/559622cafd1df51c2c4e4661074fa784439d7f63))
* **forms+twig:** bc_exercise empty-state import scope + Url-deprecation defense-in-depth ([1b37cf6](https://github.com/moag1000/Little-ISMS-Helper/commit/1b37cf61db4172a6733cf794b54c29688532887c))
* **forms+twig:** bc_exercise empty-state import scope + Url-deprecation defense-in-depth ([6f83547](https://github.com/moag1000/Little-ISMS-Helper/commit/6f8354777d4fdca3257fda92eefefb4435618947))
* **forms:** re-apply Aurora delegation in _form_field.html.twig (war reverted) ([d010835](https://github.com/moag1000/Little-ISMS-Helper/commit/d0108355a0c28ab6d448f43164c154ec6f8de317))
* **i18n:** close ISO 27701 maturity translation gaps + correct plan spec ([8170d7b](https://github.com/moag1000/Little-ISMS-Helper/commit/8170d7b2d009f949b3e0a596c9ca3f79eea78f35))
* **i18n:** move tenant_settings block from kpi_threshold to admin namespace ([0a8cf24](https://github.com/moag1000/Little-ISMS-Helper/commit/0a8cf24308dc9fc0fe4395e62f3eef08fc00f804))
* **i18n:** translate my_day + activity_feed (V3 W3-i18n-90) ([7c3da78](https://github.com/moag1000/Little-ISMS-Helper/commit/7c3da783a3bf1106780a290f876727321ba8e879))
* **mappings:** align Framework codes with wizard registry + normalise fixtures ([9d88697](https://github.com/moag1000/Little-ISMS-Helper/commit/9d886977347db20605b74a51dd443c4bccb134ac))
* **mappings:** correct semantic mismatches in C5:2020 ↔ 2026 pilot ([b3b58bb](https://github.com/moag1000/Little-ISMS-Helper/commit/b3b58bbf2a4ced39859d817af85f877ba50a8acd))
* **mappings:** EUCS A16 → ISO A.5.35 instead of A.5.31 ([8e0f466](https://github.com/moag1000/Little-ISMS-Helper/commit/8e0f46664aaad67e7e5b5b46ce1c404d6b0fcac6))
* **mappings:** normalise C5:2020 prefixes against authoritative BSI catalogue ([0bcb1f2](https://github.com/moag1000/Little-ISMS-Helper/commit/0bcb1f237925ac55cbb55de24c0d061d024b43de))
* **mappings:** tighten C5:2026 ↔ NIS2 semantics post audit ([263c328](https://github.com/moag1000/Little-ISMS-Helper/commit/263c32893a1e668c222816b3808cd2364befec51))
* **merge:** dedupe duplicate 'bsi' key in DOMAINS_BY_STANDARD ([f3b4ba8](https://github.com/moag1000/Little-ISMS-Helper/commit/f3b4ba8204896d5b6a6143fe4024c66b6b2d01d3))
* **merge:** post-merge wave repairs ([b45d826](https://github.com/moag1000/Little-ISMS-Helper/commit/b45d8266e2bf89cf7d5b40cb256eb24d90cd9dd8))
* **migration:** bc_exercise.exercise_leader_user_id FK references users (plural) not user ([eecaea6](https://github.com/moag1000/Little-ISMS-Helper/commit/eecaea66af634efc78038858cda79032bd596e25))
* **migration:** defensive RENAME INDEX in Version20260502114544 + subscriber log ([13c0ae9](https://github.com/moag1000/Little-ISMS-Helper/commit/13c0ae9a91aa7c0e9744a4da32f80d82b3ace371))
* **migration:** defensive RENAME INDEX in Version20260502114544 + subscriber log ([90dc373](https://github.com/moag1000/Little-ISMS-Helper/commit/90dc373e7803aeee27b4a77e52b5d6f3003f08c5))
* **migrations:** make Alva-Hint migrations idempotent for upgrades ([38624fb](https://github.com/moag1000/Little-ISMS-Helper/commit/38624fb14443a95a6bdb94494d4749df3df3d71d))
* **modules+wizards:** commit untracked SetupIndustryPresetService + map wizard module-keys to canonical config-keys ([3464f7c](https://github.com/moag1000/Little-ISMS-Helper/commit/3464f7cc73416be948483f0a4b466264dc275099))
* **modules:** add 14 missing operational modules to config + wizard-dependency mapping ([b2d7de8](https://github.com/moag1000/Little-ISMS-Helper/commit/b2d7de8ea5cb6be22314d3bc514ca3b244b9c465))
* **modules:** re-add 8 norm-gating module-keys (parallel-agent revert recovery) ([144de67](https://github.com/moag1000/Little-ISMS-Helper/commit/144de67f2ebdb0421fe6701d42620c0eea0c3838))
* **modules:** re-apply BCM module-gating reverted by parallel-agent (T31.2.1-redo) ([78c4fdf](https://github.com/moag1000/Little-ISMS-Helper/commit/78c4fdf223159f6497119c6b28b5c408508d0381))
* **orm:** pin policy_doc_show_annex_a_refs column-name to match migration ([7ef3af2](https://github.com/moag1000/Little-ISMS-Helper/commit/7ef3af261f069673c2050b666adc98760a56f6b9))
* **policy-wizard:** 4 critical runtime bugs blocking the Generate flow ([d560c37](https://github.com/moag1000/Little-ISMS-Helper/commit/d560c37c09c237486cc9865e2d83308d3a9af3db))
* **policy-wizard:** 4 surface bugs from user testing — sane defaults + readable labels ([1d4d5bb](https://github.com/moag1000/Little-ISMS-Helper/commit/1d4d5bb31a52f9fb53108cdd35bda91877d7f7ff))
* **policy-wizard:** Bestandsaufnahme UX baseline — translations + topic labels + conditional pickers ([9401bbe](https://github.com/moag1000/Little-ISMS-Helper/commit/9401bbe871af0976c1c56a3561b796d8515fb50a))
* **policy-wizard:** close 4 deep template-validate mismatches in wizard steps ([5b20bf6](https://github.com/moag1000/Little-ISMS-Helper/commit/5b20bf67084f573f470b8a4d8cb21d7e77c66030))
* **policy-wizard:** close 8 W1-W6 plan-conformance gaps (29 files, 2951 LOC) ([ad5c1ca](https://github.com/moag1000/Little-ISMS-Helper/commit/ad5c1ca30ae2fd1fa003e1e531d3cd93b51bb750))
* **policy-wizard:** drop broken errors._warnings nesting in RolesStep ([1c8e9cd](https://github.com/moag1000/Little-ISMS-Helper/commit/1c8e9cd7027ad5530f417cb642b0bef2d481a559))
* **policy-wizard:** embed-block trans_default_domain — 10 step partials ([c9cfa90](https://github.com/moag1000/Little-ISMS-Helper/commit/c9cfa905e98b34abfc2ce392941926e430927b0a))
* **policy-wizard:** explicit name on PolicyTemplate.linkedAnnexAControls column ([1326ab5](https://github.com/moag1000/Little-ISMS-Helper/commit/1326ab58e74152e6c928796c426f342cafc5f692))
* **policy-wizard:** legal_name no longer trips 30-char tailoring min_length ([79057eb](https://github.com/moag1000/Little-ISMS-Helper/commit/79057eb78525a0ac51a53ca0ef01db5fb74f3ec5))
* **policy-wizard:** Lifecycle per-policy overrides accept empty (= use default) ([ce3739e](https://github.com/moag1000/Little-ISMS-Helper/commit/ce3739e707d1c479868157179a717dc30b4ef6a9))
* **policy-wizard:** register policy-wizard-targeted-pick Stimulus controller ([afc95dc](https://github.com/moag1000/Little-ISMS-Helper/commit/afc95dc957e417628528679b2e2a7f2e5dd91369))
* **policy-wizard:** replace native window.confirm() with Aurora window.faConfirm() in bulk action bar ([1a78b6e](https://github.com/moag1000/Little-ISMS-Helper/commit/1a78b6eda6d1db74c3cd0cd023b3ab1c7d471589))
* **policy-wizard:** resolve cross-domain policy-titles in Lifecycle table + Person-link in Step 4 ([cb4981f](https://github.com/moag1000/Little-ISMS-Helper/commit/cb4981fb7a3bb8d4beca44fcf888fec46f61703f))
* **policy-wizard:** set trans_default_domain inside embed blocks ([0e89109](https://github.com/moag1000/Little-ISMS-Helper/commit/0e89109fd253610c4f6d80ec41c7afc2632e2b8f))
* **policy-wizard:** single-user-tenant bypass in PolicySectionApprovalService ([241b7f1](https://github.com/moag1000/Little-ISMS-Helper/commit/241b7f10d55be84457f40495bb9faaa8ab474024))
* **policy-wizard:** single-user-tenant exception for self-approval prohibition ([b0cd502](https://github.com/moag1000/Little-ISMS-Helper/commit/b0cd50286d1bb752c31fb1d9de9a1a8d841c3db1))
* **policy-wizard:** step.html re-render preserves available_locations + prefilled hints ([759e989](https://github.com/moag1000/Little-ISMS-Helper/commit/759e9894aaa822d2bc86c27ff4a0f499ebc1858b))
* **policy-wizard:** translation key collisions blocking Step 2 + diff/drift UI ([e5c1c7e](https://github.com/moag1000/Little-ISMS-Helper/commit/e5c1c7e800973778d7e2b4dd57b2ac3e8b32dd26))
* **policy-wizard:** unauthored-template guard + backfill command ([18b1533](https://github.com/moag1000/Little-ISMS-Helper/commit/18b153301df542aa0f43ff639ab72c104fb8cca9))
* **policy-wizard:** use -message-param for ui-actions confirm dialog ([e5e768a](https://github.com/moag1000/Little-ISMS-Helper/commit/e5e768accb85dddfe0297d5d8e6a8b7b6f21ec79))
* **quality:** macro-scope checker v3 — stack-based embed-scope tracking ([962ff8d](https://github.com/moag1000/Little-ISMS-Helper/commit/962ff8dc56c9363a076ebd2301c284a6f5265659))
* **quality:** rewrite macro-scope checker to detect only embed-block issues ([6a94f17](https://github.com/moag1000/Little-ISMS-Helper/commit/6a94f17387a6a7892a4e06f67eec855a675a302a))
* **quick-fix:** auto-chain reconcile after migrations apply ([98db972](https://github.com/moag1000/Little-ISMS-Helper/commit/98db9724a81150816e5be0a3b7d92f00dd34132b))
* **quick-fix:** auto-reconcile also on /quick-fix path ([dbb84f3](https://github.com/moag1000/Little-ISMS-Helper/commit/dbb84f3075144f2dd036f1c3c051f8da41687eb1))
* **quick-fix:** auto-reconcile also on /quick-fix path ([f7c1ff9](https://github.com/moag1000/Little-ISMS-Helper/commit/f7c1ff97a21eb984f020668a27e0d3a564f3152a))
* **quick-fix:** destructive reconcile via UI mit Risk-Acceptance-Checkbox ([92379db](https://github.com/moag1000/Little-ISMS-Helper/commit/92379db3956d3e8ce4242fe3dda3534c0e8d7444))
* **quick-fix:** drain pending migrations before reconcile in auto-fix path ([c1ed378](https://github.com/moag1000/Little-ISMS-Helper/commit/c1ed37814f2cae2c921255d3bd6ff155f4dde561))
* **quick-fix:** pending-migrations FS-source sichtbar + auto-recovery bei Block ([426356d](https://github.com/moag1000/Little-ISMS-Helper/commit/426356dd33445cfe27b43bc112516953bf0f8498))
* **reports:** _fa_progress macro-import-scope in executive one-pager ([04e3d8a](https://github.com/moag1000/Little-ISMS-Helper/commit/04e3d8a9b0c0117763fba56fe79b55da148543ed))
* **reports:** convert _fa_pdf_locale_switch macro→include for nested-block scope ([c9f5883](https://github.com/moag1000/Little-ISMS-Helper/commit/c9f5883c2bc8a3f7d9da2289b7f019a8a09b06e3))
* **reports:** risk-trend PDF templates use correct service-shape keys ([48053df](https://github.com/moag1000/Little-ISMS-Helper/commit/48053dfe1c72c90809ae7c98e38bd803b818d1be))
* **runtime:** 4 production bugs found post-3.5 polish ([bbaaeba](https://github.com/moag1000/Little-ISMS-Helper/commit/bbaaeba4c6db18f49f1a015c7093cb98795842ac))
* **security:** File-Upload-Hardening alle 5 FileTypes — MIME+Size+SecurityService (T31.1.6) ([7709bba](https://github.com/moag1000/Little-ISMS-Helper/commit/7709bba42f4f83efeec3a5eb5219cff7fe6c31c4))
* **security:** SSRF-protection NoInternalIp constraint for URL fields (T31.1.5) ([8740412](https://github.com/moag1000/Little-ISMS-Helper/commit/8740412b8c562a3e3aaf5765d37c146c31157e8b))
* **security:** structured-entity for Training-Auto-Listener (V3 W2-C3) ([627c21a](https://github.com/moag1000/Little-ISMS-Helper/commit/627c21a4469470628b838c5087698ba3e2f904cd))
* **security:** tenant-scope + DSR-PII restriction in MyDayAggregator (V3 W2-C2) ([845af6b](https://github.com/moag1000/Little-ISMS-Helper/commit/845af6b0cf4d9e2ed30e9ab596125e58dbc0c198))
* **security:** tenant-scope ActivityFeed + repos (V3 W2-C1) ([3e22388](https://github.com/moag1000/Little-ISMS-Helper/commit/3e223880a1f695daf81baf6330b6e1140641712e))
* **security:** V4-LB-9 — CommentController Entity-Existence + Tenant-Validation ([27aed58](https://github.com/moag1000/Little-ISMS-Helper/commit/27aed58a6102b6eed0c090be7cbde260f1415bf2))
* **setup:** unify existing_frameworks layout to setup/_layout (Audit-V3 A7) ([2b27227](https://github.com/moag1000/Little-ISMS-Helper/commit/2b272276dba9ecab5b442205fb8c6b0bdbb6a4fe))
* **stimulus:** register Sprint 1+3 controllers explicitly ([34da7d1](https://github.com/moag1000/Little-ISMS-Helper/commit/34da7d1e00ca410bdcb4b25ad81df6f5be0a4944))
* **test:** AdminPolicyStyleControllerTest assert structure not localized title ([cd000e9](https://github.com/moag1000/Little-ISMS-Helper/commit/cd000e96597788936759cbbbe5dddd95593bac72))
* **test:** AdminPolicyStyleControllerTest CI-resilience ([e5e1e70](https://github.com/moag1000/Little-ISMS-Helper/commit/e5e1e70a4c2d5949d6b27db870fee08c57d479b4))
* **test:** CertificationBundleControllerKonzernTest CSRF + role fixture ([2e0a713](https://github.com/moag1000/Little-ISMS-Helper/commit/2e0a713dad17c3137909e73c8b61ecc928fa0641))
* **tests:** add UrlGenerator mock to ActivityFeedTest setUp (CI-fix) ([6c5bfa0](https://github.com/moag1000/Little-ISMS-Helper/commit/6c5bfa0beb5da80ff8840122feff89ee1d9b79c4))
* **tests:** close 3 CI failures from PR [#319](https://github.com/moag1000/Little-ISMS-Helper/issues/319) merge ([de2a9c5](https://github.com/moag1000/Little-ISMS-Helper/commit/de2a9c54038da850b1f8db2a1366efb10a3171e4))
* **tests:** drop second unreachable form-field 'impactJustification' in RiskControllerTest ([15ecf8b](https://github.com/moag1000/Little-ISMS-Helper/commit/15ecf8badba3f3eec5d4615ef984f2797730e839))
* **tests:** repair CI failures from T31 module-gating + audit-tests (T31.CI) ([d913238](https://github.com/moag1000/Little-ISMS-Helper/commit/d9132384ced18c91ab5d77ca5278a86a2bc22263))
* **tests:** repair CI failures from T31 module-gating + audit-tests (T31.CI) ([b71df5a](https://github.com/moag1000/Little-ISMS-Helper/commit/b71df5a69c9d01f80c7e9ba59331bac311b81610))
* **tests:** resolve 2 CI failures from run 25570470688 ([1921b3c](https://github.com/moag1000/Little-ISMS-Helper/commit/1921b3c4dca35685afa977d720a00c0fe1643c1a))
* **tests:** resolve 2 CI failures from run 25570470688 ([c6579be](https://github.com/moag1000/Little-ISMS-Helper/commit/c6579be72e16232391843b5fc4e9ca7604c8a33f))
* **translations:** add 49 missing keys + fix 32 quality issues ([48afd68](https://github.com/moag1000/Little-ISMS-Helper/commit/48afd689ba301c0e83826802139c5f44439128d7))
* **translations:** certification_bundle DE — '100 %%' → '100 %' (followup zu 80612ee4) ([0b92a62](https://github.com/moag1000/Little-ISMS-Helper/commit/0b92a62e4316b324682beafb5d95cd69ac8b5329))
* **translations:** close all 90 missing translation keys (V3 W3-i18n-90) ([2d20240](https://github.com/moag1000/Little-ISMS-Helper/commit/2d202401f7e7c1e3a1ce9e3b1921b4e0e98ff527))
* **translations:** quote YAML 1.1 boolean keys in monitoring.{de,en}.yaml ([150f26f](https://github.com/moag1000/Little-ISMS-Helper/commit/150f26f220e5a4b8865e458da6110c4ee1fc0a0d))
* **translations:** replace hardcoded text in user-facing templates ([22692ab](https://github.com/moag1000/Little-ISMS-Helper/commit/22692abccf85905d69b8e6735a7dbc825c986d0c))
* **translations:** T31 validator-keys in 'validators' domain (Self-Review-Fix) ([80dfed8](https://github.com/moag1000/Little-ISMS-Helper/commit/80dfed8d6d5310c2ced24b63d6a3eda2ab6a24a2))
* **turbo:** clear progress bar after Content-Disposition: attachment ([688e433](https://github.com/moag1000/Little-ISMS-Helper/commit/688e4339973eddcef91ad96e6365dba3a9a3598e))
* Twig nested-comment leak in _fa_table macro + consent form translations ([290dfe5](https://github.com/moag1000/Little-ISMS-Helper/commit/290dfe5f0819e9ed3da42ee389512235d13f9dd3))
* **ui:** _fa_progress import in dpia/index nested embed-table-body ([b361a80](https://github.com/moag1000/Little-ISMS-Helper/commit/b361a80e98ea960e5d1d1393b880b5db53b9c3e8))
* **ui:** _fa_progress import in soa/index embed-table-body ([8797122](https://github.com/moag1000/Little-ISMS-Helper/commit/8797122cda4bf7586764715c8ca2a9f83fb73893))
* **ui:** _fa_progress import-scope — move into block fuer extends-templates ([075e36a](https://github.com/moag1000/Little-ISMS-Helper/commit/075e36a4a1998c596d511355bdb9c87821b4451c))
* **ui:** Aurora token tiles — number contrast in dashboards/analytics ([c499642](https://github.com/moag1000/Little-ISMS-Helper/commit/c49964295dee5e0c8d23f42ab8696676ad16e8ff))
* **ui:** cap mapping-strength bar at 100% — show actual % via text+tooltip ([b2c16f2](https://github.com/moag1000/Little-ISMS-Helper/commit/b2c16f216fca315706307929087b5fc7e311cc67))
* **ui:** macro import-scope — embed-block fixes fuer _fa_progress + _isms_approval_stages ([765849b](https://github.com/moag1000/Little-ISMS-Helper/commit/765849b728cac305939f8528766e30ae84074b94))
* **ui:** macro-imports in nested/sibling-embed-blocks — Bulk-Sweep 4 Templates ([be18e96](https://github.com/moag1000/Little-ISMS-Helper/commit/be18e96eac729ee401ae10cca91714d6e69f6a13))
* **ui:** page-header gradient line strikethrough + 2nd bait-bug ([04606a7](https://github.com/moag1000/Little-ISMS-Helper/commit/04606a747b3da3b490f9d00f97a77d64c9b60b31))
* **ui:** page-header gradient stripe behind content via isolation+z-index ([26e7b94](https://github.com/moag1000/Little-ISMS-Helper/commit/26e7b943b03e6cee28b4e930b61fc94d6c823446))
* **ui:** V4 release-blockers — risk/show card-header anti-pattern + mega-menu gating ([7aefb59](https://github.com/moag1000/Little-ISMS-Helper/commit/7aefb598151e078003fb565ba133693d66a3fbf0))
* **ui:** V4-FP-1 — Toast-System Migration auf canonical _fa_toast ([61c0903](https://github.com/moag1000/Little-ISMS-Helper/commit/61c090387d328216fbafdbedb5ce0ce480290af3))
* **ui:** V4-LB-2 + V4-FP-2 — 4 Persona-Dashboards in Mega-Menu + i18n-Lücken ([47f3f13](https://github.com/moag1000/Little-ISMS-Helper/commit/47f3f134110cba9cdc121be82d167d4d3fa9f8a1))
* **validator:** add requireTld to Url assertions on CrisisTeam + Patch ([637144c](https://github.com/moag1000/Little-ISMS-Helper/commit/637144c0eef09035599c7a55713770142d4b6c42))
* **validator:** add requireTld to Url assertions on CrisisTeam + Patch ([85d74e7](https://github.com/moag1000/Little-ISMS-Helper/commit/85d74e7c222c07e3cf63f184deee3a0b00fa37dc))
* **wizard-result + dashboards:** body-snippet on result page + Document.getTitle() callsites ([63bf8fe](https://github.com/moag1000/Little-ISMS-Helper/commit/63bf8feb1cfda1c2f7aaf29eb67b0ceeb4348549))
* **wizard:** per-wizard slot for snapshots + dynamic compare-FW + real PDF (V3 W2-M1/M6/M7) ([f8c08b4](https://github.com/moag1000/Little-ISMS-Helper/commit/f8c08b4d336c6d7e88ff4fabd4a114bf97bc740c))
* zusaetzlicher import direkt im table_body-block. ([8797122](https://github.com/moag1000/Little-ISMS-Helper/commit/8797122cda4bf7586764715c8ca2a9f83fb73893))


### Changed

* **admin:** Aurora-V4 migration of remaining 15 sub-templates (Sprint 4) ([b8eca59](https://github.com/moag1000/Little-ISMS-Helper/commit/b8eca59a45760f6c1223927b5a58b6230efd8b20))
* **admin:** Aurora-V4 migration of top-frequented subs (Sprint 2) ([51270b3](https://github.com/moag1000/Little-ISMS-Helper/commit/51270b3487175769f6129097d51345047b39401c))
* **admin:** finish FairyAurora v4 migration of admin sub-templates (Sprint 6) ([4c1164d](https://github.com/moag1000/Little-ISMS-Helper/commit/4c1164d76cd1ad9dc26c67bd8c13506ff9f1bab3))
* **admin:** migrate 2 straggler templates to Aurora v4 ([12a4ff2](https://github.com/moag1000/Little-ISMS-Helper/commit/12a4ff2ad097d01d9d572c29f427ed69cb0b5459))
* **bulk:** mass-migrate 8 list-templates to canonical bulk-action-bar markup ([a4feba8](https://github.com/moag1000/Little-ISMS-Helper/commit/a4feba8f833ca046a1dbf665b875e869f2491452))
* **cert-bundle:** aurora UI + multi-FW dropdown (V3 W2-H1) ([12c7961](https://github.com/moag1000/Little-ISMS-Helper/commit/12c7961ba6012a5a5d623588d501c4415cdca3a0))
* **cert-bundle:** variant:'kpi' → _fa_feature_card finally (V3 W3-Aurora cert-bundle) ([8d48dc0](https://github.com/moag1000/Little-ISMS-Helper/commit/8d48dc09fdc8b0c2c0fe1e4d2dab712a7b667e2e))
* **compliance-wizard:** aurora-pattern for 4 wizard pages (V3 B2) ([6a69dd5](https://github.com/moag1000/Little-ISMS-Helper/commit/6a69dd5feea644ee01e4ebe467db03ab35853435))
* **design-system:** R1 follow-up — migrate 21 show-pages to _fa_page_header ([58d97ed](https://github.com/moag1000/Little-ISMS-Helper/commit/58d97ed0662a632204f50e47920738b0fc50519a))
* **design-system:** R1 migrate 12 show templates to _fa_page_header ([7fce5b1](https://github.com/moag1000/Little-ISMS-Helper/commit/7fce5b11025a7503ede3c8ddedd6818a73ee109f))
* **design-system:** R2 mass-replace bootstrap badge bg-* with fa-status-pill ([647f123](https://github.com/moag1000/Little-ISMS-Helper/commit/647f12325e16ef2af6b9c1c6d9769be57f64dc0d))
* **design-system:** R5 migrate raw bootstrap alerts to fa-alert ([395bced](https://github.com/moag1000/Little-ISMS-Helper/commit/395bced5bb614ebbc0733713a67f1233a125c879))
* **design-system:** R6 migrate raw bootstrap btn-* to fa-cyber-btn ([7a7a1e4](https://github.com/moag1000/Little-ISMS-Helper/commit/7a7a1e4c9d70eb70b80354d09941259791b9db20))
* **design-system:** R8+R9 admin-layout cleanup + command-palette icon-migration ([20439c4](https://github.com/moag1000/Little-ISMS-Helper/commit/20439c4496e25085c8a9f1594c829fc10680ae6e))
* **design-system:** Tier-1 Quick-Wins from Audit V2 (Q1-Q8) ([1ff064e](https://github.com/moag1000/Little-ISMS-Helper/commit/1ff064ef0ffbbdc4958849d0948bdef232daf05d))
* **design-system:** Tier-1 Quick-Wins from Audit V2 (Q1-Q8) ([bfa5feb](https://github.com/moag1000/Little-ISMS-Helper/commit/bfa5feb965532882ee5732796fd1f04ae5e89895))
* **design-system:** Tier-2 Foundation — F1+F2+F5+F6+F7 ([967a71a](https://github.com/moag1000/Little-ISMS-Helper/commit/967a71ad301bd055b15d6afe3c63fe6d14f30536))
* **filters:** aurora filter-chips in 5 list-pages (V3 C5) ([7edd10b](https://github.com/moag1000/Little-ISMS-Helper/commit/7edd10b3f120b006960d95135eb42b2a25be134e))
* **forms:** add fa-cyber-input__field class to hand-rolled filter inputs ([2f4fcfe](https://github.com/moag1000/Little-ISMS-Helper/commit/2f4fcfe65b08032a7bde685a7b3a5d26c04466b5))
* **forms:** convert per-field form_widget to form_row for Aurora-frame coverage ([17edd2a](https://github.com/moag1000/Little-ISMS-Helper/commit/17edd2a8bd7a38c36d6d407a3e0b81441f43082e))
* **forms:** drop bootstrap-theme overrides, route via Aurora cyber-input ([27b8608](https://github.com/moag1000/Little-ISMS-Helper/commit/27b8608175c797779f0251620aabc8cb218d590f))
* **forms:** migrate 71 edit/new templates to _fa_page_header (V3 B1) ([c40214f](https://github.com/moag1000/Little-ISMS-Helper/commit/c40214fcd44ff605d3328ea0d8d148001cbaf691))
* **forms:** re-apply Tier-1 Q3+Q5 cleanup after parallel-agent revert ([e5a3fba](https://github.com/moag1000/Little-ISMS-Helper/commit/e5a3fbaae9cd29213ff0860a76162ed9fac436fa))
* **forms:** wrap hand-rolled inputs in fa-cyber-field macro (Phase 2) ([fc6e13a](https://github.com/moag1000/Little-ISMS-Helper/commit/fc6e13af00342216dd38e39f55e3d06d41efd80f))
* **home:** aurora hero + first-hour-checklist (V3 W2-M9) ([8f3126a](https://github.com/moag1000/Little-ISMS-Helper/commit/8f3126ae70e561b85c7ec0f84a10621560b6ea50))
* **icons:** unify bi-* → fa-icon--* (Tier-4 D.H1) ([e71c038](https://github.com/moag1000/Little-ISMS-Helper/commit/e71c0380772a3ade8b59c4f0f08168051e8c5f2d))
* **industry-preset:** aurora cards (V3 W3-Aurora industry-preset) ([49ef54d](https://github.com/moag1000/Little-ISMS-Helper/commit/49ef54d2a7ffcc59a411c4292f22fc0c5e255d86))
* **isms:** extract approval-stages to macro (V3 W2-M4) ([d520130](https://github.com/moag1000/Little-ISMS-Helper/commit/d520130de0900190027d81b4c63dc58047dbe7d8))
* **layout:** remove header-alva (V3 W2-H7) ([693491a](https://github.com/moag1000/Little-ISMS-Helper/commit/693491a97a197f0e8f009ea6f98ec8156c14dbb0))
* **lists:** migrate 9 list-pages to fa-table Aurora pattern (V3 W3-UX-Rollout) ([034ad00](https://github.com/moag1000/Little-ISMS-Helper/commit/034ad00609e18daf0ac7a774ad38d42b7a9d662c))
* **nav:** admin mega-menu IA-restructure (V3 W2-H6) ([6d09514](https://github.com/moag1000/Little-ISMS-Helper/commit/6d095144a4d57584bdf49adf1295200f7a2b22a0))
* **nav:** mega-menu IA restructure compliance panel (V3 B7) ([6e31900](https://github.com/moag1000/Little-ISMS-Helper/commit/6e31900549e8668eea554fa5ec0a99ac93de7b75))
* **nav:** mega-menu item-level module-gating coverage 8 → 64/82 ([4f265ed](https://github.com/moag1000/Little-ISMS-Helper/commit/4f265ed09ef2fbbc6a6514af04263e38093f32a3))
* **policy_wizard:** wrap hand-rolled inputs in fa-cyber-field macro (Phase 1) ([fdd79d7](https://github.com/moag1000/Little-ISMS-Helper/commit/fdd79d7f4e214b24b188097ff10fe55ea3586b0f))
* **policy-wizard:** full DS-compliance audit on 12 wizard step partials ([61afb85](https://github.com/moag1000/Little-ISMS-Helper/commit/61afb85a0a0b35564443b0ac1ed5ac405e6eb4c8))
* **risk:** V4-LB-3 — RiskSkeletonListener Idempotenz via FK statt Title-Match ([8b8aae9](https://github.com/moag1000/Little-ISMS-Helper/commit/8b8aae939aa5faec8ee434fc73047cdd7d4ee642))
* **role-mgmt:** Aurora-V4 migration of role_management templates (Sprint 5) ([bad24f1](https://github.com/moag1000/Little-ISMS-Helper/commit/bad24f1d6490c5ff22f40cf467dffc20c3da614c))
* **styles:** drop Bootstrap-hex-fallback in policy-wizard-mobile.css ([02d10f0](https://github.com/moag1000/Little-ISMS-Helper/commit/02d10f008b95ac527254a7aae2eda0a1ce179699))
* **styles:** map all hardcoded z-index to tokens ([4f0ec3c](https://github.com/moag1000/Little-ISMS-Helper/commit/4f0ec3ca73bfc7cebe4baa90bef6be68373103e7))
* **styles:** map black-rgba shadows to --shadow-* tokens (Audit M1+M2) ([6898fe7](https://github.com/moag1000/Little-ISMS-Helper/commit/6898fe7495d37624ba9fc9935f53310d83837414))
* **styles:** map hardcoded border-radius to --r-* tokens (C8 Audit M3-extended) ([fb9d965](https://github.com/moag1000/Little-ISMS-Helper/commit/fb9d965fb3a900a0617410d09ec9a711443d7b31))
* **styles:** replace 'color: white' with --on-* tokens (Audit M3-extended) ([65dab12](https://github.com/moag1000/Little-ISMS-Helper/commit/65dab12d29a77cc0b98abf26697c96152df13969))
* **styles:** rgba() raw colors → Aurora token references ([8f093bb](https://github.com/moag1000/Little-ISMS-Helper/commit/8f093bba3ae46ea890373217f60ccf333c146dd1))
* **tables:** migrate asset/show, management_reports, compliance_wizard/compare to fa-table ([f1f33b5](https://github.com/moag1000/Little-ISMS-Helper/commit/f1f33b5e7c7b21a02e723e2cb6674c24fe2a7153))
* **tables:** migrate bsi_grundschutz_check/index to fa-table Aurora API ([b84070e](https://github.com/moag1000/Little-ISMS-Helper/commit/b84070e0a45ec92d8699be60c618ef21f2327324))
* **tables:** migrate compliance/* to fa-table Aurora API ([f441aae](https://github.com/moag1000/Little-ISMS-Helper/commit/f441aae5e80a505b4fded28afd0318f76ef9b92e))
* **tables:** migrate dashboards/compliance_manager and cm_heatmap_drill to fa-table ([f238d0d](https://github.com/moag1000/Little-ISMS-Helper/commit/f238d0d481759ec55a7214b098e1461b3fa48d35))
* **tables:** migrate management_reports/{compliance,risk} and compliance_wizard/{history,_gap_report_body} to fa-table ([35b1f12](https://github.com/moag1000/Little-ISMS-Helper/commit/35b1f1260ab0593a27fc8beb6f8cba406b27eab9))
* **tables:** migrate policy_wizard/konzern_rollup and compliance_wizard/category to fa-table ([051a551](https://github.com/moag1000/Little-ISMS-Helper/commit/051a55166424c2db4da1b35ea8d9d9b7bc639b6f))
* **tables:** migrate soa_snapshot, industry_baseline, bcm_insights, mris, supplier to fa-table ([e7bb465](https://github.com/moag1000/Little-ISMS-Helper/commit/e7bb465ead2ac63c7b1eaf1a7ae6752fe7be70a5))
* **templates:** migrate dashboards to Aurora-first patterns (Audit M6) ([073385f](https://github.com/moag1000/Little-ISMS-Helper/commit/073385fd54e5bbab12b2f519867ba2fb16aa7de1))
* **ui:** _fa_progress Adoption Batch 1 — 13 templates migriert ([7cabb9a](https://github.com/moag1000/Little-ISMS-Helper/commit/7cabb9abb8f0b77a090b223e4ec91245cb124a35))
* **ui:** _fa_progress Adoption Batch 2 — 14 templates migriert ([f5eec0d](https://github.com/moag1000/Little-ISMS-Helper/commit/f5eec0dc0c5691b0669c5e09403e3620a15dd4e6))
* **ui:** _fa_progress Adoption Batch 3 — 28 templates migriert ([43c71a0](https://github.com/moag1000/Little-ISMS-Helper/commit/43c71a075ca7c38073bb03f058344b98a20ea320))
* **ui:** _fa_table Adoption Batch 1 — 17 templates migriert ([d95063f](https://github.com/moag1000/Little-ISMS-Helper/commit/d95063fabc9c16875a52be9453148b163e894a52))
* **ui:** card-header bg-* Anti-Pattern Cleanup Batch 1 ([0fd5c9e](https://github.com/moag1000/Little-ISMS-Helper/commit/0fd5c9ebe73b3d035570918cd8390fb111402e25))
* **ui:** card-header bg-* Anti-Pattern Cleanup Batch 2 ([3458ccc](https://github.com/moag1000/Little-ISMS-Helper/commit/3458ccce3abecf7e2d84ee17564436475784eb06))
* **ui:** card-header bg-* Anti-Pattern Cleanup Batch 3 ([d330956](https://github.com/moag1000/Little-ISMS-Helper/commit/d330956070f4eda07a7c4f2b8f03465400818139))
* **ui:** card-header bg-* Anti-Pattern Cleanup Batch 4 ([c63cb29](https://github.com/moag1000/Little-ISMS-Helper/commit/c63cb295fec894d4377769bc09fa9774e167d2ed))
* **ui:** Phase-3 fa-table migration — Batch 2 (admin tenant/import/preset) ([042a512](https://github.com/moag1000/Little-ISMS-Helper/commit/042a512577195a3e40ab785b69b9e3013fc3ec96))
* **ui:** Phase-3 fa-table migration — Batch 3 (analytics, help, bcm, ai-agent) ([9740be4](https://github.com/moag1000/Little-ISMS-Helper/commit/9740be4c10855066434d25157545d740914d5a6d))
* **ui:** replace native alert/confirm with Aurora helpers across 31 files ([682bea6](https://github.com/moag1000/Little-ISMS-Helper/commit/682bea6a39fb02d620bb1ac612ab8f6f363c6bbc))
* **ux:** polish KL-6 help-section + alert/btn cleanup (V3 W2-L1+L3) ([b816605](https://github.com/moag1000/Little-ISMS-Helper/commit/b816605dced552ba6d33c2e4d5fa82d273799dc5))


### Documentation

* add CITATION.cff + SECURITY.md for academic + responsible-disclosure discoverability ([b085bc8](https://github.com/moag1000/Little-ISMS-Helper/commit/b085bc8ca079b9f56c49bc04149fa4130d57cfe9))
* add CITATION.cff + SECURITY.md for academic + responsible-disclosure discoverability ([b2e4c90](https://github.com/moag1000/Little-ISMS-Helper/commit/b2e4c90b01cd67c5fdadaefdbbb422b615442b39))
* **claude.md:** drop obsolete Policy-Wizard Branch Protocol section ([fc535d8](https://github.com/moag1000/Little-ISMS-Helper/commit/fc535d8e12c4584bce88c985f3fa22db4f260a7d))
* **claude.md:** v3.5 update — Persona-Roles + Aurora macros + Twig embed-scope pitfall + QuickFix-UI ([30c3648](https://github.com/moag1000/Little-ISMS-Helper/commit/30c3648ff896bbc432fee5996e0e1f495e9a28df))
* **compliance:** v3.5 update — GDPR/DORA/NIS2/BSI normative Aenderungen ([463dc33](https://github.com/moag1000/Little-ISMS-Helper/commit/463dc336c3caf74f3b691a52f46988fbd286a690))
* **design:** cheatsheet update — actual r-token values + new tokens + Z-Index-Stack ([224320a](https://github.com/moag1000/Little-ISMS-Helper/commit/224320a773a2ac236fa219c193afa22c8fe8bf10))
* **form-theme:** refresh fa_cyber_input.html.twig docblock post audit ([fa9ccf3](https://github.com/moag1000/Little-ISMS-Helper/commit/fa9ccf354808da22f46c2f0f02f33dbc337e8696))
* **forms:** standards section in CONTRIBUTING.md + comment in twig.yaml ([f7dc3c2](https://github.com/moag1000/Little-ISMS-Helper/commit/f7dc3c2b5d0a77c27fd98197287dcaa4c3f01041))
* **my-day:** retroactive attribution — V4-LB-1 MyDayAggregator buckets ([d7e912d](https://github.com/moag1000/Little-ISMS-Helper/commit/d7e912dbf669bdda3a3ed93b8f8b9f7d37bdb840))
* **plan:** aurora v4 + z-index big-bang implementation plan ([15dc0a7](https://github.com/moag1000/Little-ISMS-Helper/commit/15dc0a7fa0eaa268201206b38aa24a40bc1eaa10))
* **plan:** feature-roadmap v2 — UX + CM + ISMS specialist reviews integrated ([8f9f539](https://github.com/moag1000/Little-ISMS-Helper/commit/8f9f539e5d00c4daabaf8a442e559eb6584e7aef))
* **plan:** feature-roadmap v2 — UX + CM + ISMS specialist reviews integrated ([20da9df](https://github.com/moag1000/Little-ISMS-Helper/commit/20da9df2cc02b84934ea3d5926921ac6398063b4))
* **plan:** feature-roadmap v3 — integration-completeness checklist per feature ([93087cb](https://github.com/moag1000/Little-ISMS-Helper/commit/93087cb6e3684278a57bcc11967d8dc1476d66dd))
* **plan:** feature-roadmap v3 — integration-completeness checklist per feature ([a678693](https://github.com/moag1000/Little-ISMS-Helper/commit/a678693f50dd71c3898e9d0be00901473079791c))
* **plan:** feature-roadmap v4 — EU/DACH competitor scan integration ([da9fcb9](https://github.com/moag1000/Little-ISMS-Helper/commit/da9fcb93f9855f4224e0cbccc3895e2d698a1e72))
* **plan:** feature-roadmap v4 — EU/DACH competitor scan integration ([f6fc48e](https://github.com/moag1000/Little-ISMS-Helper/commit/f6fc48e1a1a06a2ac1c7dff4af895b857cccbaf0))
* **plan:** formtype norm-gating rollout — 6 specialists konsolidiert ([31cd821](https://github.com/moag1000/Little-ISMS-Helper/commit/31cd821308f5d36582f58f05a79c3b046a0c7f23))
* **plan:** formtype norm-gating rollout — 6 specialists konsolidiert ([995f3da](https://github.com/moag1000/Little-ISMS-Helper/commit/995f3da3c636a0b847676b92e8133a715f2eec18))
* **plan:** plan v2 — Task 0.5 stylelint-cleanup, slate-overlay no-touch, severity-mapping ([465abb0](https://github.com/moag1000/Little-ISMS-Helper/commit/465abb04a99153382b1f66bb2a9272e8f726ef9d))
* **policy-wizard:** expand approval workflow — bulk + review-fast-path ([d7ef7f1](https://github.com/moag1000/Little-ISMS-Helper/commit/d7ef7f1b317bcef4eb1bffe4355e5cede6fe6fe9))
* **policy-wizard:** expand approval workflow — bulk + review-fast-path ([e7addfa](https://github.com/moag1000/Little-ISMS-Helper/commit/e7addfa352c7470bb345aa84a4f021cd4a997e93))
* **policy-wizard:** Phase 1 specialist input — ISO/BSI/DORA/BCM (3795 lines) ([d69e1c6](https://github.com/moag1000/Little-ISMS-Helper/commit/d69e1c6e0c8c845fa2a96fa073a59a7128049b25))
* **policy-wizard:** Phase 1 specialist input — ISO/BSI/DORA/BCM (3795 lines) ([d7fe1ed](https://github.com/moag1000/Little-ISMS-Helper/commit/d7fe1ed3f4ebb83cc41cf5652b7ce1753c635ab3))
* **policy-wizard:** Phase 1-E DPO input + section-vs-standalone rework ([ab2990a](https://github.com/moag1000/Little-ISMS-Helper/commit/ab2990aaa11e944af826df1e1067412da7e4465c))
* **policy-wizard:** Phase 1-E DPO input + section-vs-standalone rework ([db702b6](https://github.com/moag1000/Little-ISMS-Helper/commit/db702b6f8e3a0b8d3393303c2213c9308a79057f))
* **policy-wizard:** Phase 2 architectural synthesis (589 lines) ([d9e7879](https://github.com/moag1000/Little-ISMS-Helper/commit/d9e7879930046113d2b0485eac66ade0db23a146))
* **policy-wizard:** Phase 2 architectural synthesis (589 lines) ([5677b9d](https://github.com/moag1000/Little-ISMS-Helper/commit/5677b9d824e1166607f77e72b14c4c18f082fbfc))
* **policy-wizard:** Phase 3 — 9 persona reviews (2902 lines) ([7b24341](https://github.com/moag1000/Little-ISMS-Helper/commit/7b2434190356631bb8a49b7b39553f76f23b5917))
* **policy-wizard:** Phase 3 — 9 persona reviews (2902 lines) ([e30b46b](https://github.com/moag1000/Little-ISMS-Helper/commit/e30b46b2dbfff2c01f8b3edcabc3feab55d32eaa))
* **policy-wizard:** Phase 4-A + 4-B — architecture P1 fixes + DPO Matrix v2 ([0e9b62b](https://github.com/moag1000/Little-ISMS-Helper/commit/0e9b62b2ed1879d25b8759da82e2f3c405232fd2))
* **policy-wizard:** Phase 4-A + 4-B — architecture P1 fixes + DPO Matrix v2 ([b58ecf6](https://github.com/moag1000/Little-ISMS-Helper/commit/b58ecf6d50bb55c20e3453e186ac6660d7b5ee70))
* **policy-wizard:** Phase 4-C sprint reconciliation (707 lines) ([44c9f57](https://github.com/moag1000/Little-ISMS-Helper/commit/44c9f5707aa49af32cb04dd80589927a8aa1cf09))
* **policy-wizard:** Phase 4-C sprint reconciliation (707 lines) ([9a69247](https://github.com/moag1000/Little-ISMS-Helper/commit/9a69247d078fee410eeb1585a2e3b094e8d13481))
* **policy-wizard:** Phase 4-D — sign-off block + doc-count cross-walk + CLAUDE.md updates ([0a15852](https://github.com/moag1000/Little-ISMS-Helper/commit/0a158527cd8ce33b5dded791f17dcc2a2ea43c6c))
* **policy-wizard:** Phase 4-D — sign-off block + doc-count cross-walk + CLAUDE.md updates ([bb43c6e](https://github.com/moag1000/Little-ISMS-Helper/commit/bb43c6e87ad00ad644ab7ed0ebddbede7dbf89aa))
* **policy-wizard:** Phase 5 — plan index + executive summary ([ff90e77](https://github.com/moag1000/Little-ISMS-Helper/commit/ff90e77c0ca93bf984778ee9046e64eeabf776cf))
* **policy-wizard:** Phase 5 — plan index + executive summary ([ff82166](https://github.com/moag1000/Little-ISMS-Helper/commit/ff821664bf9ee1387e5b07d167ea42540736803a))
* **readme:** add Honorable Mentions section for OSS ISMS landscape ([830318c](https://github.com/moag1000/Little-ISMS-Helper/commit/830318c1a8956ea20b43aa5d1b2be22ccdca737e))
* **readme:** update setup-wizard step count + my-day inbox (V3 W2-L5) ([317316e](https://github.com/moag1000/Little-ISMS-Helper/commit/317316e8ffc35631862a0ff509db8125f98ab98b))
* **sichtwechsel:** expand catalog with Audit-V3 + policy-wizard screens ([2eb7778](https://github.com/moag1000/Little-ISMS-Helper/commit/2eb7778d036bbe5e44f4014a4abf58600b01ff2c))
* **sichtwechsel:** hide Symfony web debug toolbar in screenshots ([4462c03](https://github.com/moag1000/Little-ISMS-Helper/commit/4462c033d04ae1f2b13559be892fc64201dc54ea))
* **sichtwechsel:** persona walkthroughs absorb V3/policy-wizard screens ([cde8147](https://github.com/moag1000/Little-ISMS-Helper/commit/cde81475869ee9470e6430d49ee9829ddec8a308))
* **sichtwechsel:** persona-driven screenshot walkthroughs + Quickstart ([fac8ca6](https://github.com/moag1000/Little-ISMS-Helper/commit/fac8ca6a0297f81f2ac6649c8e3216f22df65c09))
* **sichtwechsel:** re-capture screenshots with sample data ([84672e2](https://github.com/moag1000/Little-ISMS-Helper/commit/84672e205a6deaa5c2b25eaddace1a3513c8062c))
* **sichtwechsel:** redact DB user, dedupe per persona, expand catalog ([c4e44e0](https://github.com/moag1000/Little-ISMS-Helper/commit/c4e44e00c1490ac28f78dd411ece887224887cf7))
* **spec:** aurora v4 + z-index big-bang refactor design ([ccea358](https://github.com/moag1000/Little-ISMS-Helper/commit/ccea358f9162fddfd1c5bebb86894dd841d486ab))
* **spec:** aurora v4 spec v3 — slate-overlay exclusion + severity-mapping + C0.5 ([75bca9e](https://github.com/moag1000/Little-ISMS-Helper/commit/75bca9e9b7a72b45bd1b04fd690b0a6b3dbf76f4))
* **spec:** tighten aurora v4 big-bang spec (v2) ([0eacab8](https://github.com/moag1000/Little-ISMS-Helper/commit/0eacab8bd8b9b4016454e2586c8b360e084bd0a5))
* **t31:** FormType-Norm-Gating-Rollout — comprehensive documentation (T31.D) ([3a95410](https://github.com/moag1000/Little-ISMS-Helper/commit/3a95410c75666c3f5221ed61f3e99f3ec620e7dd))
* **v3.5:** user-guide + audit-trail docs update fuer v3.5 release ([ccd3774](https://github.com/moag1000/Little-ISMS-Helper/commit/ccd377473fb9824d63237f4905c68f110d72726f))

## [3.4.0](https://github.com/moag1000/Little-ISMS-Helper/compare/v3.3.2...v3.4.0) (2026-05-04)


### Added

* **asset:** add 'orphaned' + 'all tenants' view filters (admin only) ([11d85b3](https://github.com/moag1000/Little-ISMS-Helper/commit/11d85b36f2a7d935f129f1db63b77663c69efe96))
* **asset:** add ownerPerson tri-state — User → Person → legacy ([4fed1f8](https://github.com/moag1000/Little-ISMS-Helper/commit/4fed1f86d3baecb3874af97979071e9e8b1be4a4))
* **asset:** tri-state Person ownership + n-deputies ([ecdc717](https://github.com/moag1000/Little-ISMS-Helper/commit/ecdc71711f0f35140fc2f48b99368b5f01a856e7))
* **audit-finding:** tri-state Person ownership + n-deputies for assignedTo + reportedBy ([2ecace6](https://github.com/moag1000/Little-ISMS-Helper/commit/2ecace611de37b18944e15eeca8a66a5f475938c))
* **bc-plan:** tri-state Person ownership + n-deputies ([60bb2fd](https://github.com/moag1000/Little-ISMS-Helper/commit/60bb2fd224ac3f3e6d82f78c44e0d376c5b243e4))
* **business-process:** tri-state Person ownership + n-deputies ([8017b8c](https://github.com/moag1000/Little-ISMS-Helper/commit/8017b8cfa792eb42641ee90853f907ebb8fe92f5))
* **compliance-requirement-fulfillment:** expose Person fields in quick-update form ([cd688c8](https://github.com/moag1000/Little-ISMS-Helper/commit/cd688c8d345b7a0c19b43f70b89e7b24a3f43659))
* **compliance-requirement-fulfillment:** tri-state Person ownership + n-deputies (with rename) ([c5465ee](https://github.com/moag1000/Little-ISMS-Helper/commit/c5465ee006acddfee6c9a836672dc907bcaae707))
* **compliance-wizard:** add BSI IT-Grundschutz Basis-Absicherung readiness wizard ([1718407](https://github.com/moag1000/Little-ISMS-Helper/commit/17184079b2186c29e2c44f9b4d4c03628002462b))
* **compliance-wizard:** add BSI IT-Grundschutz Kern-Absicherung readiness wizard ([1469876](https://github.com/moag1000/Little-ISMS-Helper/commit/14698767e6e7e28a35907e7e57e5f2a99d417c5a))
* **compliance-wizard:** add BSI IT-Grundschutz Standard-Absicherung readiness wizard ([7f22f2f](https://github.com/moag1000/Little-ISMS-Helper/commit/7f22f2f2dfe3f2e614ac4b5f51df057898d291f5))
* **compliance-wizard:** add consent_coverage check type ([ad559a3](https://github.com/moag1000/Little-ISMS-Helper/commit/ad559a34250fd4e4fec85ffc57b3f7a9fe4dc927))
* **compliance-wizard:** add dpia_coverage check type ([f111288](https://github.com/moag1000/Little-ISMS-Helper/commit/f111288b9d27a521f0308af6224a53ad2577caf8))
* **compliance-wizard:** add dsr_coverage check type ([592c6d3](https://github.com/moag1000/Little-ISMS-Helper/commit/592c6d3f461dde98a6bb644b63c33a8cc6091f6f))
* **compliance-wizard:** add ISO 22301 BCM readiness wizard ([51b59dd](https://github.com/moag1000/Little-ISMS-Helper/commit/51b59dd0b5a1ba4b1f7acff45371bd82f9e63d47))
* **compliance-wizard:** add ISO 27017 cloud security readiness wizard ([589ad80](https://github.com/moag1000/Little-ISMS-Helper/commit/589ad8052d8534a5b90ff456dfff84a6b676be57))
* **compliance-wizard:** add ISO 27018 cloud privacy readiness wizard ([5aeb348](https://github.com/moag1000/Little-ISMS-Helper/commit/5aeb348cecc01a916fd3d009b3ac2e74f2b12aed))
* **compliance-wizard:** add ISO 27701 PIMS readiness wizard ([b2cd1ca](https://github.com/moag1000/Little-ISMS-Helper/commit/b2cd1cae0a484860bfb409d4484328dd5b128475))
* **compliance-wizard:** add ISO 42001 AI management readiness wizard ([47c9e71](https://github.com/moag1000/Little-ISMS-Helper/commit/47c9e71146d648168d13fa0cedc7e3fc5680a89e))
* **compliance-wizard:** add KRITIS / NIS2-DE-Umsetzung readiness wizard ([81ded94](https://github.com/moag1000/Little-ISMS-Helper/commit/81ded94f08f7ed268f07de7a68309890dedf5065))
* **compliance-wizard:** add NIST Cybersecurity Framework 2.0 readiness wizard ([c456fb9](https://github.com/moag1000/Little-ISMS-Helper/commit/c456fb9be4aca3fb7e51c402c160c4a4188a90cd))
* **compliance-wizard:** wire ISO 22301 wizard route + translations ([293611c](https://github.com/moag1000/Little-ISMS-Helper/commit/293611ce2d09e4f9ec453dc47a36d041bb45df15))
* **compliance-wizard:** wire ISO 27701 wizard route + translations ([1e920b5](https://github.com/moag1000/Little-ISMS-Helper/commit/1e920b5620638e86ee743e60ab1cbbac9132257e))
* **control:** tri-state Person ownership + n-deputies ([93249f1](https://github.com/moag1000/Little-ISMS-Helper/commit/93249f1e31a02899ed716061d3867368c9cdf75b))
* **corrective-action:** tri-state Person ownership + n-deputies (with rename) ([ab7a330](https://github.com/moag1000/Little-ISMS-Helper/commit/ab7a330f5294aa1ec9312ce16baec9fc22ddcd92))
* **crisis-team:** tri-state Person ownership + n-deputies for teamLeader + deputyLeader ([0d7d47d](https://github.com/moag1000/Little-ISMS-Helper/commit/0d7d47dc6540866b26c9c45cab24939901ba4459))
* **custom-report:** add Tri-State owner form + settings_edit route ([8057524](https://github.com/moag1000/Little-ISMS-Helper/commit/8057524ddac797aa38cc441493da412cfbdf8d3a))
* **custom-report:** tri-state Person ownership + n-deputies for owner (form skipped: no CustomReportType exists) ([660e8c7](https://github.com/moag1000/Little-ISMS-Helper/commit/660e8c7c4136d1c1e896e7e84daf4939a0220e88))
* **data-breach:** tri-state Person ownership + n-deputies ([b2da6c2](https://github.com/moag1000/Little-ISMS-Helper/commit/b2da6c23459f7d0546e1a2c6b4a2a950223df2ff))
* **data-subject-request:** tri-state Person ownership + n-deputies for assignedTo ([2dd760b](https://github.com/moag1000/Little-ISMS-Helper/commit/2dd760b1887dc41b04dd6256110098e668fa7c31))
* **dpia:** tri-state Person ownership + n-deputies (3 slots) ([87f32f7](https://github.com/moag1000/Little-ISMS-Helper/commit/87f32f7cb13cbfe0155f3727ffe40a3cecf08721))
* **entity:** add signed days helpers for review/target dates ([7191374](https://github.com/moag1000/Little-ISMS-Helper/commit/719137451f91d9a02fd81ecde2812703d64e67bb))
* **forms:** at-least-one(User|Person) Callback validator across Tri-State forms ([008783a](https://github.com/moag1000/Little-ISMS-Helper/commit/008783a633cb127f573c5ecf46d6e781295bb1a1))
* **four-eyes-approval:** tri-state Person ownership + n-deputies for requestedApprover (form skipped: no FourEyesApprovalRequestType) ([7559fc0](https://github.com/moag1000/Little-ISMS-Helper/commit/7559fc058392a0a7d92938baeaaacc2615415a29))
* **four-eyes:** add approver Tri-State form + app_four_eyes_edit route ([214f4d9](https://github.com/moag1000/Little-ISMS-Helper/commit/214f4d935491248e7c34852e938be425b01efdb3))
* **incident:** add 'orphaned' + 'all tenants' view filters (admin only) ([78fd319](https://github.com/moag1000/Little-ISMS-Helper/commit/78fd31997cbaf5256ab7128df3972b3c8425e566))
* **incident:** tri-state Person ownership + n-deputies ([a955c66](https://github.com/moag1000/Little-ISMS-Helper/commit/a955c668a00a5a14f4437f000ff829c9fdf1e0b5))
* **management-review:** tri-state Person ownership + n-deputies for reviewedBy ([b1db738](https://github.com/moag1000/Little-ISMS-Helper/commit/b1db738b4c8f466f2b6108a61045578b9593959d))
* **owner-resolver:** centralize Tri-State Person resolution ([b9468c4](https://github.com/moag1000/Little-ISMS-Helper/commit/b9468c4d65107a8d1f8ed0c527c714a2a75941ba))
* **person:** allow creating Person from existing User account ([d1e59b7](https://github.com/moag1000/Little-ISMS-Helper/commit/d1e59b76123938ee4073889009961a9806d78138))
* **processing-activity:** tri-state Person ownership + n-deputies + contactPerson rename ([004002e](https://github.com/moag1000/Little-ISMS-Helper/commit/004002ee79becfb8311778722ad6ac59c8a7b3b3))
* **prototype-protection:** tri-state Person ownership + n-deputies for assessor ([42da5b1](https://github.com/moag1000/Little-ISMS-Helper/commit/42da5b138d250599f9a5a50b450dfee9ed0b3706))
* **risk-treatment-plan:** tri-state Person ownership + n-deputies (with rename) ([8e47793](https://github.com/moag1000/Little-ISMS-Helper/commit/8e477930cea2dc12cd8e967071d6b6a2b99d39b5))
* **risk:** add 'orphaned' + 'all tenants' view filters (admin only) ([c246865](https://github.com/moag1000/Little-ISMS-Helper/commit/c246865e4e14d3cc3ed0569aed39b792c7815ccc))
* **risk:** tri-state Person ownership + n-deputies ([a973c97](https://github.com/moag1000/Little-ISMS-Helper/commit/a973c97f08e2f2739d8efa3db6f337da5de8f754))
* **threat-intelligence:** add ThreatIntelligenceType with Tri-State assignee fields ([2825a5c](https://github.com/moag1000/Little-ISMS-Helper/commit/2825a5cfb2ed67c2de1e62c55f0a24aa94a5440c))
* **threat-intelligence:** tri-state Person ownership + n-deputies for assignedTo (form skipped: API-only, no ThreatIntelligenceType) ([bd81f94](https://github.com/moag1000/Little-ISMS-Helper/commit/bd81f940e40a16daf01652cc56431dbc4a5640c5))
* **training:** tri-state Person ownership + n-deputies for trainerUser (extends Pattern A dual-state) ([cfff5dc](https://github.com/moag1000/Little-ISMS-Helper/commit/cfff5dc717a9f6366c04fa277fcfa415ad7fc477))
* **twig:** generic filter-select macro and enum_cases() function ([5ad058c](https://github.com/moag1000/Little-ISMS-Helper/commit/5ad058c78854228d696cd9c1cd178eb134beef1f))


### Fixed

* **admin:** data-repair Dropdowns zeigen jetzt Orphans + Cross-Tenant ([a360317](https://github.com/moag1000/Little-ISMS-Helper/commit/a36031788d06d83b0d3ad1ac93c2f19c7ad2d515))
* **api:** add Groups annotations to new Person fields on 6 API-exposed entities ([091a240](https://github.com/moag1000/Little-ISMS-Helper/commit/091a240bfbb6686a13a5a7f0ba34b571a8ca1460))
* **asset:** expose all six lifecycle states in status filter ([7bac6df](https://github.com/moag1000/Little-ISMS-Helper/commit/7bac6dfdaae64a29508c444a625c00bb2f4e7064))
* **asset:** guard type-distribution chart against empty assets list ([61e7d8c](https://github.com/moag1000/Little-ISMS-Helper/commit/61e7d8c0d53c3fe90dc46b688b84d109a382bceb))
* **asset:** stop hiding non-active assets from the index ([c6ce2e5](https://github.com/moag1000/Little-ISMS-Helper/commit/c6ce2e5ed9a9585ee462c3a2bb20d4a83608ff88))
* **business-process:** review fixes — imports, static OwnerResolver, drop NotBlank ([ea9ddb9](https://github.com/moag1000/Little-ISMS-Helper/commit/ea9ddb928dbced99bd97e5374f7903127cf2c73a))
* **compliance-wizard:** correct route names in ISO 22301 categories ([04c26dd](https://github.com/moag1000/Little-ISMS-Helper/commit/04c26ddd2d5577da7bdeb1e004150f7260b0f04e))
* **compliance-wizard:** translate consent_coverage gaps, round score, add partial gap ([acb07ae](https://github.com/moag1000/Little-ISMS-Helper/commit/acb07aea62a500854acdf975a85c2852ae0a3383))
* **context:** correct sign for daysUntilReview/daysSinceReview KPI ([3c5d606](https://github.com/moag1000/Little-ISMS-Helper/commit/3c5d606690ecf65669ec85cd85ee1953f3d0afd9))
* **control:** rename responsiblePersonContact → responsiblePersonRef ([57a57b7](https://github.com/moag1000/Little-ISMS-Helper/commit/57a57b744bb7fa831fe232aa35e2302d97d3b774))
* **dashboard:** count operationally active assets, not just status='active' ([23e9619](https://github.com/moag1000/Little-ISMS-Helper/commit/23e96190c527ffd7c296da6491d029723603eeed))
* **date-math:** use entity helpers / invert flag in remaining call sites ([b4a6066](https://github.com/moag1000/Little-ISMS-Helper/commit/b4a6066fe0e5ff7952823d77ba730a460ba4e854))
* **document:** hide soft-deleted/archived documents via isOperational() ([3c17f75](https://github.com/moag1000/Little-ISMS-Helper/commit/3c17f759115c0b52458b6fef836084f1333e5d3f))
* **entities:** add InverseJoinColumn onDelete CASCADE to Person ManyToMany joins ([14e3601](https://github.com/moag1000/Little-ISMS-Helper/commit/14e3601e85f88ea481cbacc96161357bb9ba372a))
* **filters:** align dropdowns with form/entity choices, drop hardcoded active filters ([758fb1a](https://github.com/moag1000/Little-ISMS-Helper/commit/758fb1a2f96d1a68b614d1e4aba2b2d2c81f2ea0))
* **filters:** re-import filter macro inside embed blocks ([aea3be5](https://github.com/moag1000/Little-ISMS-Helper/commit/aea3be5bb6922075f0490e776221a0ee3d8e8b87))
* **migrations:** isTransactional()=false on 22 Tri-State migrations ([0a98504](https://github.com/moag1000/Little-ISMS-Helper/commit/0a985043ef67e8a5d3fd8d9aef4ff8439062a76e))
* **migrations:** isTransactional()=false on NotBlank-cleanup migration ([0748826](https://github.com/moag1000/Little-ISMS-Helper/commit/07488260d959060e5111b9dbbc824bddc7b3cb90))
* **schema:** add --mark-migrations-executed to reconcile command ([1a3f02d](https://github.com/moag1000/Little-ISMS-Helper/commit/1a3f02de9d65d90815562d48f9a557788ec5e6eb))
* **schema:** detect DBAL phantom drift in reconcile command ([7d6a83c](https://github.com/moag1000/Little-ISMS-Helper/commit/7d6a83c51e8e031e72dc4ed185e3a5d9f9d57572))
* **setup:** seed ISMSContext from wizard step 6 ([1654391](https://github.com/moag1000/Little-ISMS-Helper/commit/165439161a562fb3c997a5ca1a83846135a0663d))
* **stats:** use entity helpers for sign-correct days math ([fe09a0e](https://github.com/moag1000/Little-ISMS-Helper/commit/fe09a0e70302896a193b662c41e4052900f39ad1))
* **templates:** add missing processOwnerUser/Person/Deputy fields to BusinessProcess edit+new forms ([dc92bbe](https://github.com/moag1000/Little-ISMS-Helper/commit/dc92bbe8fa01cd14401188651a6e090ab13f080e))
* **templates:** expose tri-state Person fields in form templates for 16 entities ([f7d311f](https://github.com/moag1000/Little-ISMS-Helper/commit/f7d311fbfd21a045066f4d0f8206da674b4373f9))
* **templates:** replace asset.owner.email with asset.effectiveOwner in reports ([580a5b1](https://github.com/moag1000/Little-ISMS-Helper/commit/580a5b1aa81a41aa74f67bd405be1da8fafc51b1))
* **templates:** use effectiveRiskOwner/effectivePlanOwner in display contexts ([63dc1a1](https://github.com/moag1000/Little-ISMS-Helper/commit/63dc1a169408b828bd449959c86b63527f8c0c7d))
* **tests:** update controller tests for at-least-one(User|Person) validator ([51721d8](https://github.com/moag1000/Little-ISMS-Helper/commit/51721d85fed07aa8b7dd54a1d8aa34d2f76b751b))
* **tri-state:** drop NotBlank on legacy string fields across Tri-State entities ([2d5fd7e](https://github.com/moag1000/Little-ISMS-Helper/commit/2d5fd7eec982bdb389082e6bcd35e708ec5fdcda))


### Changed

* **context:** move days-since-review math out of template ([8816879](https://github.com/moag1000/Little-ISMS-Helper/commit/881687970bba311e456be7de64b1fdeede8597f6))


### Documentation

* **audit:** map all entity Person-slots for Tri-State rollout ([8cdf266](https://github.com/moag1000/Little-ISMS-Helper/commit/8cdf2660bc1fac239886d2dedd6cd490e64f5211))
* **changelog:** note ISO 22301 + ISO 27701 wizards in [Unreleased] ([5d4fd41](https://github.com/moag1000/Little-ISMS-Helper/commit/5d4fd4129572516cc95df8b162c073780713d911))
* **changelog:** note Tri-State Person complete rollout ([7d90a19](https://github.com/moag1000/Little-ISMS-Helper/commit/7d90a192f4ebad8b462ff77a38bdbd110317c989))
* **changelog:** note Tri-State Person Foundation in [Unreleased] ([d5ea20d](https://github.com/moag1000/Little-ISMS-Helper/commit/d5ea20db0c86d5c444f268274e9432a59ec12124))
* **claude:** document isTransactional() requirement for DDL migrations ([5728c9d](https://github.com/moag1000/Little-ISMS-Helper/commit/5728c9d03071fcb143a8a82d5ab49affb26d8da7))
* **claude:** document release-please workflow + cadence rules ([96338b7](https://github.com/moag1000/Little-ISMS-Helper/commit/96338b7c900276e621716c74cc27489f0a516caf))
* **claude:** emphasize migrations:diff requires manual isTransactional override ([835ba01](https://github.com/moag1000/Little-ISMS-Helper/commit/835ba01a24c475c77f63257c7febd731179ed12b))
* **filter-select:** note embed-scope import requirement ([6fe2497](https://github.com/moag1000/Little-ISMS-Helper/commit/6fe2497405f6b5e30c079d40519eb740f1e88c13))
* **supplier:** add isOperational() symmetric to Asset/Document ([bebd70a](https://github.com/moag1000/Little-ISMS-Helper/commit/bebd70a1456b11bc16ce5eda4b54c054bf49df56))

## [Unreleased]

### Added
- **Compliance-Wizard ISO 22301 (BCM)** — 7-Klausel-Readiness-Check (Context, Leadership, Planning, Support, Operation, Evaluation, Improvement). Wiederverwendet vorhandene Check-Types `bcm_coverage`, `audit_status`, `document_review`, `training_coverage`, `risk_coverage`, `treatment_plan`, `manual`. Erscheint im Wizard-Index sobald das `bcm`-Modul aktiv ist.
- **Compliance-Wizard ISO 27701 (PIMS)** — 8-Bereich-Readiness-Check (PIMS-Kontext, Privacy-Policy, Betroffenenrechte, Privacy-Risikomanagement, Verarbeitungsverzeichnis, Datenschutzvorfälle, Privacy by Design, Auftragsverarbeiter). Neue Check-Types `consent_coverage`, `dsr_coverage`, `dpia_coverage` lesen `Consent`, `DataSubjectRequest` und `ProcessingActivity`-Entities mit gerundeten Prozent-Scores + Partial-Coverage-Gaps + Translator-wrapped Gap-Texte.
- **Tri-State Person Foundation** — neuer Service `OwnerResolver` (statisch, pure-function) zentralisiert die `User → Person → Legacy-String`-Aufloesung quer ueber Entities mit Person-Slots. BusinessProcess ist der Reference-Rollout: `processOwnerPerson` (ManyToOne) + `processOwnerDeputyPersons` (ManyToMany, Vertretung) + `getAllProcessOwners()` Liste fuer mehrfache Verantwortliche. Audit-Doc `docs/audit/person-slots.md` mappt alle 27 Owner-Slots (12 Plan B + 14 Plan C) fuer den Folge-Rollout.
- **Tri-State Person Rollout — komplett** — Pattern auf alle 18 Owner-/Responsible-Entities ausgerollt: Asset, BusinessProcess (Sample), Risk, Control, Incident, BusinessContinuityPlan, DataBreach (DPO + Assessor), DataProtectionImpactAssessment (DPO + Conductor + Approver), ProcessingActivity (ContactPerson + DPO, mit Rename), AuditFinding (Assignee + Reporter), CrisisTeam (TeamLeader + DeputyLeader), CustomReport, DataSubjectRequest, ManagementReview, PrototypeProtectionAssessment, ThreatIntelligence, FourEyesApprovalRequest, Training. Insgesamt 27 Person-Slots: pro Slot existiert jetzt eine `*Person` ManyToOne (Stammdaten-Person ohne System-Login, z.B. externe Stakeholder, Berater, Shared-Mailbox-Inhaber) plus `*DeputyPersons` ManyToMany (Vertretung / mehrfache Verantwortliche). Effective-Accessoren delegieren via `OwnerResolver::resolveEffective` an die User → Person → Legacy-Kette, neue `getAll*Owners()` liefern die komplette Liste fuer Reports/Listen. Form-Templates haben Person-Dropdown + TomSelect-Multi-Select fuer Deputies. CustomReport, ThreatIntelligence und FourEyesApprovalRequest haben kein Form-File (API-only) — Entity-Schema dort vorbereitet, Form on-demand nachruestbar. Renames in ProcessingActivity, ComplianceRequirementFulfillment, CorrectiveAction und RiskTreatmentPlan: bestehende `?User responsiblePerson|contactPerson` zu `*User`-Suffix umbenannt; Caller (Controller, Templates, Services, Monitor-Commands) durchgaengig auf `getEffective*` (Display) bzw. `*User` (Audit-Trail, E-Mail-Recipients) umgestellt.

## [3.3.2] — 2026-04-30

### Fixed
- **HTTP-Deployments hinter Reverse-Proxy**: prod-Config `cookie_secure: true` (hardcoded) brach Sessions ueber HTTP — jeder Request neue Session, CSRF-Token immer fail, Setup-Wizard-POST→302→Loop. Jetzt `'auto'` + trusted_proxies-Config fuer X-Forwarded-Proto.
- **Skip-Restore Race-Condition**: Symfony-Messenger Doctrine-Transport (`auto_setup: true`) legte parallel `messenger_messages` an waehrend `runFreshSchemaInstall` lief → Bulk-Batch crash "already exists". Idempotenter Batch via `CREATE TABLE IF NOT EXISTS` Munging.
- **Async-Job-Pattern**: `detachAndContinue()` Helper mit explizitem `ob_end_flush + flush` vor `fastcgi_finish_request()`. 5 Call-Sites umgestellt — POST-Hang gegen `output_buffering=4096` default behoben.
- **Step 8 Compliance-Frameworks**: Mandatory-Frameworks jetzt korrekt `disabled` gerendert + force-included server-side (DOM-Tampering-safe). Recommended bleibt pre-checked aber abwaehlbar.
- **`::placeholder` Ueberlagerung in Floating-Labels**: Aurora-Override hatte Bootstrap-Default ueberschrieben → Placeholder + Label uebereinander unleserlich. Jetzt transparent in `.form-floating`-Wrappern.
- **Schema-Drift Detection**: `SchemaExceptionSubscriber` redirected jetzt auch bei Schema-Drift ohne pending Migration (Column-Mismatch nach fehlgeschlagener Migration zeigte vorher 500).

### Added
- **Quick-Fix Reconcile-UI**: Drift-Branch mit SQL-Preview + Apply-Button (nur additive Statements; destructive blockiert mit CLI-Hinweis). Neuer Endpoint `/quick-fix/reconcile`.
- **ISMSContext Wizard-Seeding**: Step-6-Daten werden jetzt in den ISMS-Kontext (Clause 4) uebernommen — Organisationsname identisch zum Tenant, Scope-Starter aus Branchen/Land/Mitarbeiterzahl, Beschreibung in `internalIssues`. Idempotent — User-Edits werden nicht ueberschrieben.

### Changed
- nginx `fastcgi_read_timeout 1800s` + `fastcgi_buffering off` als Safety net fuer langsame Hardware (Pi/SD-Card-I/O).

## [3.3.1] — 2026-04-30

### Fix: Docker-Build wieder auf PHP 8.5 + Setup-Wizard ~36 % schneller

`v3.2.8` hatte das Docker-Image vorübergehend auf PHP 8.4 zurückgerollt,
weil der `docker-php-ext-install`-Pfad auf Debian Trixie + 8.5 brach
(`cp: modules/* No such file or directory`). Lösung: Build-Pfad auf das
gepflegte `mlocati/install-php-extensions:2`-Helper-Image umgestellt; das
löst die apt-Build-Deps + Cleanup automatisch und kommt mit PHP 8.5 klar.

Gleichzeitig wurde der Setup-Wizard-Pfad „Step 3 → Option 2 (Skip / Neu-
Installation)" merklich beschleunigt — aus ~62 Sekunden wurden ~40 Sek.
Die verbleibenden 40 s sind disk-bound (`innodb_flush_log_at_trx_commit=1`
des MariaDB-Defaults); ein DB-User mit SUPER-Recht halbiert das nochmals
(best-effort `SET GLOBAL innodb_flush_log_at_trx_commit=2`).

#### Docker

- **PHP 8.4 → 8.5.5** (`php:8.5-fpm-trixie@sha256:7d1586e8…`).
- **`docker-php-ext-install` → `mlocati/install-php-extensions:2`**: ein
  COPY + ein RUN, statt zerbrechlicher Configure-Compile-Cleanup-Dance.
- **Apt-Liste -8 Pakete**: `libzip-dev`, `libonig-dev`, `libpng-dev`,
  `libfreetype6-dev`, `libjpeg62-turbo-dev`, `libxml2-dev`, `libicu-dev`,
  `libmariadb-dev` werden vom Installer transient gezogen und nach
  Compile wieder entfernt → Image bleibt kompakt.
- **Dev-Stage**: `pecl install xdebug` + `linux-headers-generic` raus,
  `install-php-extensions xdebug` rein.
- Lokal verifiziert: `docker build --target production` 4 m 17 s,
  Container startet `healthy` in 6 s, Symfony 7.4.8 prod-boot OK.

#### Setup-Wizard Step 3 / Option 2

- **Redundanter `dropAndRecreateDatabase`-Call** (per-Table-Loop auf
  separater PDO-Verbindung, ~125 RTTs) entfernt — `runFreshSchemaInstall`
  macht den Drop bereits batched.
- **DROP DATABASE / CREATE DATABASE** statt 125 × `DROP TABLE` (Drop-
  Phase: 14.9 s → 8.2 s). Fallback auf per-Table-Loop, falls dem Setup-
  User die `DROP/CREATE DATABASE`-Privilegien fehlen.
- **`SET UNIQUE_CHECKS = 0`** während des CREATE-Bulks (Create-Exec-
  Phase: 46.0 s → 28.4 s).
- **Best-effort `SET GLOBAL innodb_flush_log_at_trx_commit = 2`** für die
  Dauer des Bulks; greift nur, wenn der Setup-User SUPER hat. Ohne SUPER
  kein Schaden.
- **Timing-Diagnose**: `runFreshSchemaInstall` schreibt jetzt eine
  `timings`-Map ins Resultat (metadata, drop, create_sql_gen, create_exec,
  migrations_register, total) — Logger-Eintrag in beiden Pfaden
  (`step3CreateSchema`, `step3RestoreBackupSkip`).
- **Alva-Hilfetext** kommuniziert jetzt offen die ~40 Sekunden Wartezeit
  und den SUPER-Recht-Tipp (DE + EN).

#### Tooling

- Neuer Konsolenbefehl `app:bench-schema-install` benchmarkt den exakt
  gleichen Code-Pfad gegen die aktuelle DB und gibt die Per-Phasen-
  Timings aus (DESTRUCTIVE — Test-DB only).

## [3.3.0] — 2026-04-29

Erstes Minor-Release nach `3.2.x` — bringt zwei substantielle neue Module
(Generic-SSO, Framework-Baselines), den GSTOOL-XML-Import-Pfad sowie i18n
für die MRIS-Baselines. Keine Breaking-Changes, alle Migrationen sind
additiv und idempotent.

### Feature: Generic SSO (OIDC/OAuth2)

Multi-IdP-Login mit Admin-Modul. Login-Seite zeigt Buttons nur für
aktive Provider; Tenant-scoped + globale IdPs koexistieren; Domain-
Bindung filtert Sichtbarkeit per E-Mail-Domain.

- OAuth2 Authorization-Code-Flow mit PKCE (S256), `state`-Schutz via
  `hash_equals`, Session-gestützte Nonce-Verwaltung.
- ID-Token-Verifikation gegen JWKS via `web-token/jwt-library`
  (RS256/RS384/RS512/PS256/ES256), Issuer/Audience/Exp/Iat-Checks.
- Discovery-Doc + JWKS-Cache (1h, Auto-Refresh bei unbekanntem `kid`).
- Client-Secret AEAD-verschlüsselt at-rest (XChaCha20-Poly1305-IETF mit
  BLAKE2b-abgeleitetem Schlüssel aus `kernel.secret`).
- JIT-Provisioning mit Approval-Queue (Default: Admin freigibt; opt-in
  Auto-Approve), domain-bound Account-Linking, Default-Rollen-Vergabe.
- Admin-UI `/{locale}/admin/sso` (CRUD, Toggle, Discovery-Test, Delete)
  + `/admin/sso/approvals` (Approve/Reject mit Begründung).
- ROLE_ADMIN für Tenant-IdPs, ROLE_SUPER_ADMIN für globale IdPs.
- Migration `Version20260429210000_generic_sso` legt
  `identity_provider`, `sso_user_approval` und
  `users.sso_external_id`/`users.sso_provider_id` an.

### Feature: Framework-Baselines (Industry-Maturity-Targets)

35 vorkonfigurierte Reife-Soll-Pakete pro Branche × Framework. Anwenden
setzt nur `maturityTarget` — Self-Assessments (Ist-Werte) bleiben
unangetastet.

| Framework | KRITIS | Finance | SaaS | Manufacturing | Healthcare |
|-----------|--------|---------|------|---------------|------------|
| ISO 27001:2022 (47 Annex-A) | ✓ | ✓ | ✓ | ✓ | ✓ |
| BSI IT-Grundschutz (113 Anf.) | ✓ | ✓ | ✓ | ✓ | ✓ |
| BSI C5:2020 (24 Kriterien) | ✓ | ✓ | ✓ | ✓ | ✓ |
| NIS2 Art. 21.2 (10 Maßnahmen) | ✓ | ✓ | ✓ | ✓ | ✓ |
| DORA (15 Artikel) | ✓ | ✓ | ✓ | ✓ | ✓ |
| TISAX/VDA-ISA (99 Controls) | ✓ | ✓ | ✓ | ✓ | ✓ |
| GDPR (16 Artikel) | ✓ | ✓ | ✓ | ✓ | ✓ |

Reasons referenzieren konkrete Aufsichtserwartungen: BSIG §8a/§8b,
KRITIS-Verordnung, BAIT, MaRisk, B3S-Gesundheit, KHZG (§ 75c SGB V),
MDR (EU 2017/745), DSGVO Art. 9, IEC 62443, TISAX VDA-ISA, BSI
TR-02102.

- Service `IndustryBaselineService` framework-agnostisch, locale-aware
  (DE/EN via `*_en`-Suffix), path-traversal-geschützt.
- Admin-UI `/{locale}/admin/industry-baselines` mit Framework-Listing,
  Per-Framework-Detail, Manager-gated Apply mit Dry-Run-Vorschau und
  Audit-Log-Eintrag (`compliance.baseline.apply`).
- 7 Unit-Tests (Loader, Locale, Dry-Run, Path-Traversal, alle 35
  YAMLs gegen Schema).

### Feature: GSTOOL-XML-Import (5 Phasen + Admin-UI)

Vollständiger Migrationspfad für GSTOOL/Verinice-Profile (Edition 2023).

- **Phase 1**: Zielobjekte → `Asset` (mit Schutzbedarf-Mapping
  vernachlässigbar/normal/hoch/sehr-hoch → 1..5).
- **Phase 2**: Modellierung → `Asset.dependsOn` (Abhängigkeitsgraph für
  BSI-3.6-Maximumprinzip).
- **Phase 3+4**: Bausteine + Maßnahmen → `ComplianceRequirement` +
  `Control` mit ISO-27001-Mapping.
- **Phase 5**: Risikoanalyse (BSI 200-3) → `Risk` mit
  Eintrittshäufigkeit/Schadenshöhe-Mapping (4-stufig BSI → 5-stufig
  Tool, Wert 3 übersprungen).
- Admin-UI `/admin/gstool-import` mit Upload + Tabbed-Preview (Bausteine/
  Maßnahmen/Risiken) + Commit-Button.
- XSLT-Wrapper für reale Verinice-Exporte (decoupling von Schema-
  Varianten).
- 1 neuer XML-Import-Command + Importer-Service + Tests.

### Feature: MRIS-Baselines i18n + 11 neue Branchen

19 MRIS-Branchen-Baselines bilingual (DE/EN via `*_en`-Suffix-Felder),
`MrisBaselineService` jetzt locale-aware via `RequestStack`.

Neue Branchen (zu den 8 bestehenden): Pharma, Telekommunikation,
Manufacturing-OT, Logistics, Retail, Education, Legal/Tax, Defense,
MSP, IT-Systemhaus, Software-Developer.

Hilfetext "Was tut eine MRIS-Baseline?" als Collapse-Element auf der
Baselines-Seite (DE/EN).

### Feature: Audit-Certification-Bundle-Export

`CertificationBundleExporter`-Service + Controller exportiert ein
Audit-fertiges Beweis-Bundle (Evidence-Collection inkl. Dokumente,
Audit-Logs, Compliance-Status) für externe Prüfer.

### Feature: Small-Business-Accessibility (<50 FTE)

7 vereinfachte Maßnahmen-Sets für KMUs unter 50 Mitarbeitenden — runtime-
gehärtet gegen `null` Tenant-Settings in `resolveCompanySize`.

### Feature: Onboarding-Journey + Community-Profile

- Unified Guidance-System: ISMS-Journey-Widget + reichere Empty-States
  in allen ISMS-Modulen.
- GitHub-Community-Profile auf 100 % (SECURITY.md, CODE_OF_CONDUCT.md,
  Issue-Forms, PR-Template) — `SECURITY.md` unter `.github/` für
  Auto-Detection.

### Fix: SSO-Hardening (Post-Audit)

- `users.created_at` jetzt in JIT-User-Provision gesetzt (NOT-NULL-
  Constraint hätte `INSERT` zerlegt).
- Anonyme Login-Visitor sehen tenant-scoped IdPs nur über matching
  Email-Domain (kein IdP-Leak); Slug-Resolution fällt auf
  `findOneBySlugAnywhere` zurück.
- BLAKE2b-Key-Derivation korrigiert (CTX-Tag war kürzer als
  16 Bytes — `sodium_crypto_generichash` lehnte ab).

### Fix: Composer-Pin web-token/jwt-library

`web-token/jwt-library` war im `composer.lock` aber nicht in
`composer.json require` → PHPStan/Code-Quality-Job meldete jede
`Jose\Component\*`-Klasse als "not found". Jetzt explizit auf `^4.0`
gepinnt.

### Fix: MRIS-Baseline-Service-Test

`MrisBaselineService::__construct` bekam in 3.2.x einen `RequestStack`-
Parameter vor `$projectDir` — der Test rief das alte Signatur-Layout
auf. Test injiziert jetzt `new RequestStack()` an Position 5.

## [3.2.8] — 2026-04-29

### Fix: PHP 8.4 base image (revert) für Docker-Build

v3.2.7 ist getaggt, hat aber **kein Docker-Image** — Docker-Build brach an
`docker-php-ext-install` (gd/pdo/mysqli-Extension-Chain) auf dem PHP-8.5-
fpm-Base. Fehler: `cp: cannot stat 'modules/*': No such file or directory`.
Upstream-`docker-php-ext` Helper-Skripte unterstützen den 8.5er Module-Build
noch nicht zuverlässig.

Zurück auf `php:8.4-fpm-trixie@sha256:eec2a132…` für jetzt. Tests, Code-Quality,
Security-Checks waren auf v3.2.7 alle grün — der Code selbst läuft mit beiden
PHP-Versionen. v3.2.8 ist v3.2.7 mit funktionierendem Docker-Build.

PHP-8.5-Bump wird in eigenem Sprint nach `php:8.5.5+` Image-Release nachgeholt.

## [3.2.7] — 2026-04-29

### Refactor: Property/Getter-Alignment in 17 Entities

17 latente Landminen behoben — Properties die nicht zum Getter-Namen passten
(z.B. `private $user` mit `getUploadedBy()`). Twig-Magic-Resolution braucht
`entity.foo` → `getFoo()` Korrespondenz; Mismatches werfen "Neither the
property X nor methods getX/isX/hasX exist". Eines davon (`complianceFramework`)
hatte uns zur Laufzeit getroffen, der Audit hat 16 weitere gefunden.

JoinColumn-`name=` ist überall gepinnt → keine DB-Migration nötig.

In drei Tiers gemerged:

* **Tier A** (8 isolierte Entities): RiskAppetite/Document/ManagementReview/
  CorporateGovernance/MappingGapItem/RiskTreatmentPlan/AuditChecklist/
  ComplianceRequirementFulfillment
* **Tier B** (DQL-touched): WorkflowInstance.workflowStep→currentStep,
  ComplianceRequirement.complianceFramework→framework + parent self-ref
* **Tier C** (high-fanout): InternalAudit, Incident.threatIntelligence,
  ThreatIntelligence.user, Risk.user

Folge-Fixes nach erstem CI-Lauf:

* 3 inverse `mappedBy`-Refs auf Owning-Side angepasst
  (ComplianceFramework→requirements, ComplianceMapping→gapItems,
  ThreatIntelligence→resultingIncidents)
* `findBy()`-Criteria-Arrays in src/ + tests/ massweise umbenannt
  (`'complianceRequirement' => …` etc.)
* BsiProfileXmlImporter-Test Bracket-Access aktualisiert

### Fix: Post-v3.2.6 Stabilisierung (PHP 8.5 + Templates + Setup)

13 Folge-Fixes nach dem v3.2.6-Tag, allesamt punktuelle Laufzeit- und
Template-Reparaturen aus den Spezialisten-Reviews. Kein Schema-Bruch,
keine API-Änderungen.

#### PHP 8.5 strict type-coercion (Fortsetzung von v3.2.6)

* **Repository-Scalars an der Quelle gecastet** — Aggregations-Queries
  (`COUNT`, `SUM`, `AVG`) lieferten je nach Treiber `int|string`. Statt an
  jeder Aufrufstelle zu casten, normalisieren die Repositories jetzt direkt
  auf `int`/`float` zurück. Schließt eine Klasse von TypeError-Restbügeln,
  die nur unter PHP 8.5 sichtbar wurden.
* **`SupplierType::finishView` + Repository-Scalars** — analoge
  Coercion-Bügel im Form-Layer (Form-Type liest gecastete Werte direkt).
* **Vier Template-Runtime-Issues aus dev.log** — implizite Float→Int-Casts
  in vier Twig-Aufrufpfaden (Render-Layer, nicht Service-Layer).

#### Templates / UI

* **`fix(charts+batch-analysis)`** — Chart.js 4 Colors-Plugin korrekt
  registriert (war v3-API-Stub). `.d-none`-Visibility für Empty-State auf
  Batch-Analysis-Karten + ein Offset-Off-by-One in der Pagination.
* **`fix(mapping-quality)`** — Twig referenzierte `complianceFramework`,
  Entity-Property heißt seit v3.2.0 nur noch `framework`. Drei Templates
  angepasst.
* **`fix(role-management)`** — `~`-Concat-Operator in Twig ist
  string-only; Array-Merge braucht den `|merge`-Filter.
* **`fix(data-breach)`** — `followUpActions` ist ein strukturiertes
  Array (Action + Owner + Due-Date), Template hatte es als String
  ausgegeben (`Array to string conversion`-Notice).

#### Setup / MRIS

* **`fix(mris+quick-fix)`** — `bc_exercise` heißt im Schema so, nicht
  `bc_exercises`. Der Quick-Fix-Subscriber prüfte den Plural-Tabellennamen
  und leitete deshalb auch auf intakten Schemata zur Quick-Fix-Seite um.
* **`fix(mris)`** — analoger Tabellennamen-Bug für `mfa_tokens` (heißt
  `mfa_token`) und `users` (heißt `user`) in Raw-SQL-Konstanten.

#### Industry Baselines

* **`feat(industry-baseline)`** — One-Click-Seed-Button auf der
  Baseline-Übersicht, wenn der Katalog leer ist. Erspart frischen
  Installationen den Konsolen-Befehl.

#### Repo-Hygiene

* **`chore(git)`** — `node_modules/` in `.gitignore` (war seit
  stylelint-Einführung untracked aber nicht ignored).
* **`chore(deps)`** — `package-lock.json`-Name auf Lower-Case normalisiert
  (npm flippte ihn bei jedem Install hin und her).

### Schema-Reconciliation (post-Migrations-4.0)

`doctrine:schema:validate` zeigte nach dem Bundle-4-Bump drei harmlose
Pre-Existing-Inkonsistenzen — alle in einer reversiblen Migration
behoben:

* `RiskAppetite#reviewBufferMultiplier`: `DECIMAL(4,2)` → `FLOAT`. PHP-Property war `float`, DBAL liefert für `DECIMAL` aber `string` — implizite Casts in Arithmetik. Werte 1.0–3.0 mit 2 Nachkommastellen sind FP32-präzise.
* `incident.severity`: nullable enforce (matched ORM-Mapping).
* DPIA: Index-Rename auf Doctrine-Convention (rein kosmetisch).

`migrations/Version20260429110455.php`. `schema:validate` jetzt grün auf
beiden Sektionen.

### Tests

* **DeploymentWizardControllerTest setUp/tearDown** — Lock-Backup +
  Restore. Vorher entfernte das setUp den `setup_complete.lock` global
  im PHPUnit-Prozess; Folge-Tests in anderen Klassen wurden danach von
  `SetupRequiredSubscriber` zur Setup-Seite redirected (CI: 3 → 193
  Failures-Spike). Backup im setUp, Wiederherstellung im tearDown.
* **CSRF-Token via Session-Save** — `bulk-delete`-Tests brauchen aktive
  Session bevor `getToken()` aufgerufen wird (`security.csrf.token_manager`
  schreibt in die Session, ohne Save-Call greift der Submit-Read den Token
  nicht).

### Skills

* `pentester-specialist`-Skill für OWASP/PTES/NIST-800-115/OSSTMM-aligned
  Security-Reviews. Treiber für PT-001 (MFA-Bypass) und PT-003
  (TOTP-Klartext) während der v3.2.5-Welle.

## [3.2.6] — 2026-04-29

### Fix: PHP 8.5 strict type-coercion auf Dashboard-KPIs

PHP 8.5 enforces stricter type-coercion: `round()` returnt `float`, kann
nicht mehr implizit in einen `int`-typed Parameter gecastet werden. Mit dem
Base-Image-Bump auf `php:8.5-fpm-trixie` in v3.2.5 (Tag-Build wurde wegen
genau dieses Bugs vor Docker-Push gecancelt — **v3.2.5 hat kein
Docker-Image**) brach `DashboardStatisticsService::getStatus()` zur Laufzeit
beim Aufruf mit `round()`-Argumenten:

```
TypeError: getStatus(): Argument #1 ($value) must be of type int, float given
```

Fünf Call-Sites in `DashboardStatisticsService` mit explizitem `(int)` Cast
versehen:

* `$treatmentRate` (Zeile 1134) — Risk-Treatment-Rate-KPI
* `$classificationRate` (Zeile 1240) — Asset-Classification-KPI
* `$biaCoverage` (Zeile 1377) — BIA-Coverage-KPI
* `$completionRate` (Zeile 1444) — Training-Completion-KPI
* `$assessmentRate` (Zeile 1534) — Supplier-Assessment-KPI
* `$reportingCompliance` (Zeile 1718) — Incident-4h-Reporting-KPI

Audit über die gesamte `src/`-Codebase (96 Dateien mit `round(`, 344
Vorkommen): **keine weiteren akuten PHP-8.5-strict-coercion-Bugs**. Die
Codebase nutzt durchgängig diszipliniertes `(int) round(...)`-Pattern an
allen kritischen int-Boundaries (Entity-Setter, Method-Returns mit `: int`,
KPI-Threshold-Vergleiche).

### Hinweis zu v3.2.5

Tag `v3.2.5` existiert auf GitHub aber **wurde nicht released** — der
Docker-Build wurde gecancelt, sobald der Bug auffiel. Kein gepushtes
Docker-Image, keine GitHub-Release-Seite. v3.2.6 enthält alle v3.2.5
Inhalte plus diesen Fix. Der Tag bleibt als historischer Marker bestehen.

Alle v3.2.5-Inhalte (TOTP-Encryption, PHP-8.5, Doctrine-Migrations-4.0,
PHPUnit-13.1, Turbo-8, Chart.js-4, stylelint-17, GitHub-Actions-Bumps,
Aurora-T3-Sprint, Dependabot/Pre-commit/Codecov-Config, Hadolint-Smell-Fixes,
Repo-Cleanup) gelten in v3.2.6 weiterhin.

## [3.2.5] — 2026-04-29

### Security

* **TOTP-Secrets at-rest verschlüsselt** (CVSS 6.5, T1-7) — MFA-Tokens
  speichern Geheimnisse jetzt verschlüsselt in der DB. Alte Plaintext-Secrets
  werden beim ersten Zugriff transparent migriert (Auto-Heal-Pattern, kein
  User-Action nötig). Verhindert Disclosure bei DB-Backup-Diebstahl.
  **Deployment-Hinweis:** Optional `MFA_ENCRYPTION_KEY` in `.env` setzen für
  unabhängige Key-Rotation (Fallback: APP_SECRET). Bulk-Migration aller Secrets:
  `php bin/console app:encrypt-mfa-secrets --dry-run` dann
  `php bin/console app:encrypt-mfa-secrets`.
* **CSRF-Token-Persistierung in Tests** — `generateCsrfToken()` ruft jetzt
  `$session->save()` auf, weshalb die 4 zuvor `SessionNotFoundException`-
  betroffenen `AssetControllerTest::testBulkDelete*` jetzt grün laufen.
  Test-seitig — keine Produktions-Auswirkung.

### Dependencies (Major-Bumps)

Major-Bumps in der Liste — alle CI-validiert (Tests + Code-Quality + Docker):

* **PHP 8.4 → 8.5** Base-Image (`php:8.5-fpm-trixie@sha256:7d1586e8…`).
  Extension-Build-Issues aus früheren 8.5-Versionen sind in 8.5.4+ resolved.
* **Doctrine Migrations Bundle** 3.7 → 4.0
* **PHPUnit** 12.5 → 13.1
* **Hotwired Turbo** 7.3.0 → 8.0.23 (CVE-Fix)
* **Chart.js** 3.9.1 → 4.5.1
* **stylelint** 16.26.1 → 17.9.1
* **stylelint-config-standard** 36.0.1 → 40.0.0
* **GitHub Actions**: docker/setup-qemu 3→4, docker/build-push 5→7,
  actions/cache 4→5, actions/setup-node 4→6, actions/upload-artifact 4→7

### UX (Aurora-Sprint T3)

* `feat(ux)` T3-10: locale-aware date formatting via Twig extension
* `refactor(ux)` T3-2 + T3-6: KPI cards migrated + empty states consolidated
* `refactor(ux)` T3-3: 5 modules standardized on `_search_filter_form`
* `fix(ux)` T3-8: client-side search added to 4 index pages

### CI/CD-Workflow

* **Dependabot** aktiviert (`/.github/dependabot.yml`) — wöchentliche
  Auto-PRs für composer, npm, github-actions, docker. Gruppiert
  symfony/* und doctrine/* zu Sammel-PRs.
* **Pre-commit-Hooks** (`/.pre-commit-config.yaml`) — trailing-whitespace,
  large-file-guard, JSON/YAML-Lint, PHP -l, Hadolint, Symfony Twig-Lint,
  Symfony YAML-Lint, GitLeaks Secret-Scan. Install via
  `pip install pre-commit && pre-commit install`.
* **Codecov-Config** (`/.codecov.yml`) — Coverage-Trend-Range 60-90%, Tests
  + Vendor + Migrations ignored, project + patch status informational.
  Codecov-Action war bereits gewired; jetzt mit Repo-Config-Datei auswertbar.
* **Hadolint Dockerfile-Smells** behoben — DL3059 (consecutive RUN) +
  2× SC2015 (`A && B || C`-Pattern). Lint-clean lokal.
* **Repo-Labels** angelegt (`dependencies`, `composer`, `javascript`,
  `docker`, `github-actions`) — Dependabot kann Labels auf PRs nun setzen
  ohne Fehler-Comment.

### Repository-Cleanup

3 obsolete Branches gelöscht:

* `claude/symfony-best-practices-review-…` (PR #264 längst gemerged)
* `feat/mris-integration` (Integration-Plan-Doc; MRIS-Schema längst in main)
* `feat/phase10-workflows` (10 regulatory Workflows längst in main via
  andere Routen)

## [3.2.4] — 2026-04-29

### Docker-Hardening + Source-Updates

#### Supply-Chain-Transparenz (ISO 27001 A.5.21 / BSI C5 DEV-08)

* **SBOM (SPDX) als OCI-Attestation** — `docker/build-push-action` ruft jetzt mit `sbom: true` ein. Jeder gepushte Image-Tag bringt eine signierte Software-Bill-of-Materials in den Manifest-Index. Audit-Nachweis aller eingebauten Pakete (PHP-Extensions, Debian-Packages, Composer-Deps, NPM-Importmap) ohne `docker run --rm IMAGE list-packages`.
* **SLSA-Build-Provenance** — `provenance: mode=max` erzeugt eine signierte Attestation, die belegt: *welcher* GitHub-Actions-Workflow hat das Image aus *welchem* Commit gebaut. Schließt typische Supply-Chain-Angriffsvektoren (CI-Übernahme, Tag-Hijacking).

#### Build-Performance

* **BuildKit Cache-Mounts** im Dockerfile für `apt-get` (`/var/cache/apt` + `/var/lib/apt`) und `composer install` (`/root/.composer/cache`). Warmer Build: 40-60% schneller. Cache landet nicht im finalen Image-Layer.
* **`# syntax=docker/dockerfile:1.7`** als Frontline-Direktive aktiviert die für Cache-Mounts nötige Frontend-Version.

#### Reproducible Builds

* **Pinned Base-Image-Digest**: `php:8.4-fpm-trixie@sha256:eec2a132…` statt nur Tag. Schützt gegen Tag-Rollover (z.B. wenn Upstream das Tag während eines Builds neu pusht). Kommentar im Dockerfile dokumentiert wie der Digest aktualisiert wird.

#### Code-Quality-Gates

* **Hadolint** als CI-Job — Dockerfile-Linter, der typische Smells fängt (`apt install` ohne `--no-install-recommends`, fehlende Pinning-Versionen, root-as-default-User). Aktuelle Konfiguration: `failure-threshold: error`, `continue-on-error: true` — Warnings werden gemeldet aber blocken Build noch nicht (Soft-Launch). Drei Regeln auf Allowlist (DL3008/DL3015/DL3018) — Stable-Distro-Pakete und Pip-Setup-Pattern den unsere Setup explizit nutzt.

#### Source-Updates

* **PHPStan** 2.1.51 → 2.1.53 (Patch).
* **Bootstrap** 5.3.3 → 5.3.8 (Minor — Bug-Fixes, kein API-Bruch).
* **SortableJS** 1.15.3 → 1.15.7 (Patch).
* **Keine Security-Advisories** im aktuellen Composer-Tree.

#### Bewusst nicht aktualisiert (eigener Sprint nötig)

* **`@hotwired/turbo` 7.3.0 → 8.0.23** — Major-Bump mit potentiellen Stimulus/Turbo-Convention-Änderungen, eigene QA-Phase nötig.
* **`chart.js` 3.9.1 → 4.5.1** — Major-Bump mit substantiellen Konfigurations-API-Änderungen.

Beide für v3.3.0 vorgesehen.

#### Bekannte Test-Failures aus v3.2.3 weiter offen

Die 4 `AssetControllerTest::testBulkDelete*` Errors (`SessionNotFoundException`) sind weiter offen — Test-seitig, nicht produktions-seitig. Wird parallel adressiert.

## [3.2.3] — 2026-04-28

### Quick-Fix-Fallback für Schema-Mismatch nach Composer-Upgrade

Nach `composer install` / `git pull` ohne Container-Neustart konnte ein
fehlendes Schema-Update (`Doctrine\DBAL\Exception\TableNotFoundException`,
`MappingException`, `Unknown column …`) nur einen 500er produzieren — auf
shared-hosting Setups ohne SSH-Zugriff praktisch nicht behebbar ohne
Anleitungen, die User händisch befolgen.

Neuer Fallback:

* **SchemaExceptionSubscriber** (`kernel.exception`, priority 64) fängt
  TableNotFound / Mapping-Exceptions ab und leitet auf `/quick-fix` statt
  500 — locale-prefix-frei, weil der Schema-Fehler den Locale-Resolver
  selbst brechen kann.
* **Quick-Fix-UI** (`/quick-fix`) zeigt minimalen Diagnostic-Output (nur
  Anzahl pending Migrationen, keine Tabellen-/Spalten-Namen) + Button
  "Migrationen jetzt anwenden" → POST `/quick-fix/apply` ruft den
  bestehenden `SchemaMaintenanceService::executePendingMigrations()`. UI
  ist standalone (keine `base.html.twig`-Abhängigkeiten), funktioniert
  auch wenn Sidebar/Locale-Resolver kaputt sind.
* **QuickFixGuard** mit 4 Settings unter `quick_fix.*` Kategorie:
  - `fallback_ui_enabled` (default true) — Master-Schalter, off → Standard-500
  - `require_installer_token` — Token-Match gegen `var/setup-token`
  - `allow_in_dev_only` — nur erreichbar wenn `APP_ENV=dev`
  - `ip_allowlist` — Komma-Liste erlaubter Client-IPs
  Defaults sind Docker-Self-Hosting-tauglich (alle Toggles aus).
  Composer-Installs schreiben automatisch via post-install-cmd ein
  64-Hex-Token nach `var/setup-token` für späteres Aktivieren.
* **Admin-Settings-UI** unter `/admin/quick-fix-settings` (ROLE_ADMIN) +
  Eintrag im Admin-Dashboard-Quick-Actions.
* **Locked-Page** (Token-Mode + Guard-Block) mit Inline-Token-Eingabe-Form
  und Cookie-Persist (sodass POST-Apply nicht erneut Token braucht).

### Aurora-Error-Pages für 429 + 503

Bisher fielen `429 Too Many Requests` und `503 Service Unavailable` auf
das generische `error.html.twig` Template. Jetzt eigene Aurora-Templates
mit `Retry-After`-Anzeige (wenn vom Listener mitgegeben), Alva-Mood
`warning`, Reload + Home-Buttons. Pattern matcht 403/404/500.

### Test-Coverage

* `QuickFixGuardTest` — 10 Tests (default-open, 3 Toggles, fail-closed bei
  fehlender Settings-Tabelle, Token-Cookie + Query-Param)
* `SchemaExceptionSubscriberTest` — 6 Tests (TableNotFound, MappingException,
  Recursion-Guard, Disabled-Mode, Previous-Chain-Unwrap)

### Versionsanzeige

`composer.json` Version-Feld auf `3.2.3` gebumpt — wurde bei v3.2.2 vergessen,
sodass Footer-Branding (`AppVersionExtension`) und Email-Templates noch
v3.2.1 anzeigten.

## [3.2.2] — 2026-04-28

### Patch-Release: Test-Suite grün nach Enum-Migration

v3.2.1 wurde von kaputtem CI-Lauf getaggt — 3 Errors + 4 Failures aus laufender
String→BackedEnum-Migration für `IncidentStatus` / `RiskStatus`. v3.2.2 bringt
genau diese Fixes nach.

#### Enum-Vergleiche in Service-Layer

* `DashboardStatisticsService::computeDashboardStatistics()` — Open-Incident-
  Filter verglich `getStatus() === 'open'`. `Incident::getStatus()` liefert
  jetzt `IncidentStatus`-Enum, nie String → Filter immer false. Ersetzt durch
  `in_array($i->getStatus(), [Reported, InInvestigation, InResolution], true)`.
  Zweite Stelle in der Backlog-Score-Komponente identisch gefixt.
* `ReviewReminderService::getOverdueRiskReviews()` /
  `getUpcomingReviews()` — Closed/Accepted-Ausschluss verglich
  `in_array($risk->getStatus(), ['closed','accepted'], true)`. Risk liefert
  `RiskStatus`-Enum → Vergleich nie wahr → akzeptierte/geschlossene Risiken
  sind als overdue durchgerutscht. Auf `[RiskStatus::Closed,
  RiskStatus::Accepted]` umgestellt.

#### Route-Namen korrigiert

Drei Stellen referenzierten den nicht-existenten Routen-Namen
`app_business_continuity_plan_edit/_show`. BC-Plan-Routen heißen
`app_bc_plan_*`. Betroffen:

* `templates/admin/data_repair/index.html.twig` (Edit-Link in BC-untested-Tabelle)
* `templates/home/_overdue_reviews_widget.html.twig` (Show-Link im Widget)
* `src/Service/ReviewReminderService::generateUpcomingReviewLinks()` (E-Mail-Reminder)

DataRepairController-Test-Render brach an Stelle 1, die anderen warfen erst zur
Laufzeit beim Rendering der jeweiligen View.

#### Integration-Test-Helpers an Enum-Schema angepasst

* `IncidentRepositoryIntegrationTest::createIncidentRaw()` schrieb status via
  raw DBAL-`UPDATE`-Statement mit Legacy-Strings (`'open'`, `'investigating'`,
  `'in_progress'`). Nach Enum-Migration warf `IncidentStatus::from('open')`
  beim Rehydrate `ValueError`. Durch sauberes Mapping legacy → enum-case
  ersetzt — keine raw-DBAL-Update mehr nötig.
* `RiskRepositoryIntegrationTest`: fehlender `use DateTime;` Import.

#### Test-Daten-Bereinigung

* `DashboardStatisticsServiceTest` + `SiemExportServiceTest`:
  `IncidentStatus::tryFrom('open')` (lieferte `null`) → `IncidentStatus::Reported`.

**Lokale Suite:** 4155 Tests, 12185 Assertions, 0 Errors, 0 Failures.

## [3.2.1] — 2026-04-27

### Patch-Release: Sample-Data-Import komplett überarbeitet + kritischer TenantFilter-Bug behoben

v3.2.0 hatte zwei strukturelle Issues, die das Sample-Data-Modul für reale Nutzer
unbenutzbar machten und potentiell andere tenant-gefilterte Bereiche beeinflussten.
v3.2.1 bringt 47 Folge-Commits aus einem ausgedehnten Diagnose- und Fix-Sprint zusammen.

**v3.2.0 ist als kaputt markiert und wurde aus den Releases entfernt.**

#### TenantFilter — kritischer SQL-Filter-Bug (5cd4ab5f)

`Doctrine\ORM\Query\Filter\SQLFilter::getParameter()` liefert den Wert bereits
quotiert vom Connection-`quote()`. Der Sentinel-String `'null'` (vom
`TenantFilterSubscriber` für super-admins ohne Tenant gesetzt) kam darum als
SQL-Fragment `'null'` zurück, nicht als nackter String. Der bisherige Vergleich
`=== 'null'` schlug fehl, der Filter generierte:

```sql
WHERE tenant_id = 'null'
```

Das matcht nie eine Integer-Spalte. Konsequenz: jeder authentifizierte User
ohne explizites Tenant (oder im Default-Tenant-Fallback) bekam Tenant-gefilterte
Tabellen leer zurück — nicht nur Sample-Data, sondern potentiell auch
Risiken/Audits/Schulungen-Listen je nach User-Setup. Im Sample-Data-Index hieß
das: alles als „nicht importiert" markiert, Aktionen-Spalte leer.

Fix: outer Quotes vor der Sentinel-Prüfung trimmen, leeren String als zweite
Bypass-Form akzeptieren. CLI war nie betroffen (kein Subscriber → kein
Parameter → InvalidArgumentException-Branch greift sauber).

#### Sample-Data-Import — vollständig überarbeitet

Der ursprüngliche Import-Service hatte mehrere stille Failure-Modes, die in
unterschiedlichen Kombinationen sichtbar wurden. Alle gefixt:

* **Date-Type-Detection** (55c7cdef): Setter-Reflection allein reicht nicht —
  Doctrine-Column-Type wird jetzt aus `ClassMetadata::fieldMappings` gelesen.
  `DATE_MUTABLE` → `DateTime`, `*_immutable` → `DateTimeImmutable`. Brach
  Sample 8 (Schulungen).
* **Enum-String-Konversion** (71461740): YAML liefert Strings (`'high'`,
  `'critical'`), Setter erwartet `BackedEnum`. Reflection auf Setter, dann
  `$enumClass::tryFrom($value)`. Brach Sample 5 (Incidents).
* **Idempotenz: Merge statt Skip** (4782cca2): Bestehende Entities mit gleichem
  Natural-Key werden jetzt mit YAML-Daten gemerged statt verworfen. Verhindert
  „orphan-with-NULL-asset"-Szenarien aus früher fehlgeschlagenen Imports.
* **Singular-Aliase + Plural→Singular-Map** (b88a56d9): YAML-Top-Level-Keys
  sind plural (`data_breaches`, `people`, `processing_activities`),
  `referenceNaturalKeys()` keys singular. `rtrim('s')` brach bei irregulären
  Plurals → Idempotenz-Check fehlte → Duplicate-Key-Constraint. Brach Sample 11
  (Datenschutzverletzungen) und 20 (Personen).
* **EM-Reset zwischen Samples** (71461740): `ManagerRegistry::resetManager()`
  nach Constraint-Violation, Tenant + User auf frischem EM neu binden.
  Verhindert Cascade-Failure nach einem fehlgeschlagenen Sample.
* **Idempotente Tracking-Rows** (429fe47f): Re-Import des selben Samples
  erzeugt nicht mehr neue Tracking-Records pro Klick (vorher: 130 Rows für
  10 Assets). Lookup vor `persist`.
* **Backfill-Pass für Refs** (cd487aa5): Nach jedem `importSampleData()`
  iteriert alle bisherigen Tracking-Rows, lädt das zugehörige YAML, setzt
  vorher unauflösbare `ref:`-Felder jetzt auf, falls Ziel-Entity inzwischen
  importiert wurde. User kann Samples in beliebiger Reihenfolge importieren
  und Beziehungen werden nachträglich geknüpft.
* **Unresolved-Refs im Flash** (169471c3): Wenn `ref:asset:X` nicht aufgelöst
  werden kann, taucht das jetzt explizit im Result-Message auf statt still
  in der Log-Datei.

#### Sample-Data-Purge — robuste Cleanup-Pipeline

Der Purge-Pfad hatte ähnliche Cascade-Issues + FK-Order-Probleme:

* **Reverse-Index-Reihenfolge** (c7e75a68): BCPlans (Sample 15) vor
  BusinessProcess (Sample 2) löschen, sonst FK-Violation.
* **Per-Entity-Flush + EM-Reset auf Remove** (283e0fad): Single FK-Failure
  reißt nicht mehr alle übrigen Entities mit.
* **Cascade-Delete für Orphan-FK-Blocker** (da465f3d): FK-Violation-Message
  wird geparst, das blockierende Child-Row direkt per raw-SQL gelöscht,
  dann Retry. Mehrstufige FK-Ketten werden in bis zu 3 Iterationen abgebaut.
* **Orphan-Tracking-Cleanup** (ce40005c): Tracking-Rows die auf nicht mehr
  existierende Entities zeigen, werden nach jeder Purge-Pass entfernt.
  Verhindert die Sample 2 = 15-statt-10 Inflation aus mehrfachen Purge-Läufen.
* **Retry-Pass** (94fe6f27): Failed `Class#Id` aus den Per-Sample-Errors
  parsen, am Ende erneut versuchen wenn alle Dependencies durchgelaufen sind.

Neuer Console-Command `app:sample-data:purge` exposiert die komplette Pipeline
mit Dry-Run-Option. Hidden Diagnose-Command `app:debug:sample-data-status`
zeigt die UI-Sicht aus Repository-Perspektive zur Verifikation.

#### TISAX/DORA — Status + UI-Removal

Command-basierte Sample-Loader (`app:load-tisax-requirements`,
`app:load-dora-requirements`) schreiben keine Tracking-Rows. Die UI zeigte
sie darum permanent als „nicht importiert", auch wenn 114 TISAX- + 131
DORA-Anforderungen längst geladen waren.

Fix:

* Status (f24fd051, c1c273b3): Command-Sample → Framework-Code-Lookup
  (`'TISAX'`, `'DORA'`) → ComplianceRequirement-Count → Badge zeigt
  „114 importiert".
* Removal (d19666a1): UI-Entfernen-Button für Command-Samples, Action-Route
  cascade-deletet das Framework (`cascade: ['remove']` auf der OneToMany).

#### UI-Hilfsmittel

* **Select-All-Checkbox** (92686b86): Master-Checkbox in der ersten Spalte
  toggelt alle aktiven Sample-Checkboxen. Eigener Stimulus-Controller
  `select_all_controller.js` mit defensiv resolvierter `this.element`-Referenz
  (umgeht eine Stimulus-Build-Quirk in dieser App).
* **Entfernen-Button bei jedem Sample mit Tracking-Rows** (17592146): Vorher
  nur sichtbar wenn `imported=true` — das versteckte den Button bei
  Status-Drift-Szenarien. Jetzt: Button erscheint sobald `count > 0`.
* **Turbo-Cache disabled** (b30e2d6e): Status-Badges hängen vom Live-DB-Stand
  ab, nicht von Turbo-Snapshot vor dem Import.
* **Defensive Int-vs-String-Lookup** (b71dcb1e): Doppelte Lookup-Tabellen
  für `$importedCounts` (int- und string-keyed) damit DB-Driver-Quirks
  keine UI-„nicht importiert"-Fehlanzeige produzieren.

#### Admin Health-Checks

`b229bc70a` und `fb5cb724` bringen 8 weitere Health-Checks ins Data-Repair-
Modul (Duplicate-Merge, Risk-Health, GDPR/ISO Compliance-Checks). `e2549576`
ergänzt Tier 2+3 Checks und räumt offene TODOs auf.

#### Bug-Fixes (kleinere)

* `5cd4ab5f` TenantFilter: siehe oben (kritisch)
* `c6848b44`, `ee46bd05`, `3dfc40d3`, `f8dcddd6`: temporäre Diagnose-
  error_logs zur Bug-Hunt — wieder entfernt.
* `303347c2`, `6c05ab0e`: zwei i18n-Tippfehler im `admin.de.yaml`,
  YAML-Parse-Fehler verursacht.
* `b0a7a44f`: Patch-Show + Help-Sidebars + RiskStatus-Enum-Cases
  re-apply nach Linter-Revert.
* `d3599cad`: 27 Templates für PHP-Enum-Integration aktualisiert.

#### Verifikation

End-to-End Test gegen frische dev-DB (Mordor Inc.):

| Sample | YAML | DB |
|---|---|---|
| Beispiel-Assets | 10 | 10 ✓ |
| Beispiel-Risiken | 10 | 10 ✓ |
| Beispiel-Geschäftsprozesse | 10 | 10 ✓ |
| TISAX Requirements | — | 114 ✓ |
| DORA Requirements | — | 131 ✓ |
| Beispiel-Incidents | 7 | 7 ✓ |
| Beispiel-Dokumente | 9 | 9 ✓ |
| Beispiel-Schulungen | 8 | 8 ✓ |
| Beispiel-Management-Reviews | 4 | 4 ✓ |
| Beispiel-Verarbeitungstätigkeiten | 8 | 8 ✓ |
| Beispiel-Datenschutzverletzungen | 5 | 5 ✓ |
| Beispiel-Einwilligungen | 6 | 6 ✓ |
| Beispiel-DPIAs | 4 | 4 ✓ |
| Beispiel-Betroffenenanfragen | 6 | 6 ✓ |
| Beispiel-BC-Pläne | 5 | 5 ✓ |
| Beispiel-BC-Übungen | 6 | 6 ✓ |
| Beispiel-Krisenstäbe | 3 | 3 ✓ |
| Beispiel-Lieferanten | 10 | 10 ✓ |
| Beispiel-Standorte | 5 | 5 ✓ |
| Beispiel-Personen | 8 | 8 ✓ |
| Beispiel-Interessierte Parteien | 8 | 8 ✓ |
| Beispiel-ISMS-Ziele | 6 | 6 ✓ |
| Beispiel-Risikoappetit | 4 | 4 ✓ |

Risk → Asset Verknüpfungen: 9/10 (1 Risk ist semantisch person-basiert).

## [3.2.0] — 2026-04-26

### Headline-Feature: MRIS-Integration v1.5 — Gen-AI-Bedrohungslage im ISMS

Out-of-the-box-MRIS-Klassifikation aller 93 ISO-Annex-A-Controls + 13 Mythos-
Härtungs-Controls (MHC) als zweite Control-Schicht im Statement of Applicability.
Macht Gen-AI-getriebene Wirksamkeitsverluste bestehender Controls sichtbar und
schließt sie über einen priorisierten Zusatzkatalog.

**Wirtschaftlicher Hebel** (laut CM- + Senior-Consultant-Persona-Review):
- **Compliance-Manager intern:** ~11 FTE-Tage Quartal-Ersparnis bei 27001+NIS2-Bestand
- **Senior-Berater extern:** 22–34 Tage Ersparnis pro Kundenprojekt
- **Zusätzliche EU-AI-Act-Compliance:** AI-Agent-Inventar erfüllt gleichzeitig
  AI Act Art. 6/9-16 + ISO 42001 + MRIS MHC-13 + ISO 27001 A.5.16/A.8.27
  (eine Datenbasis, vier Frameworks)

### MRIS-Integration v1.5 (CC-BY-4.0-Ableitung Peddi 2026)

Komplette Integration des MRIS-Frameworks (Mythos-resistente Informationssicherheit
v1.5 von Richard Peddi, CC BY 4.0) in 5 Phasen + Plan-Vollerfüllung-Batch +
zusätzliche Erweiterungen.

**Plan-Erweiterungen (vom Ursprungs-Plan ausgenommen, aber priorisiert eingebaut):**

- **Mythos-Resilience-Indikator (MRI)** — aggregierter Score aus 5 gewichteten
  Dimensionen (Standfest 25 % / Reifegrad 30 % / Reibung-Inverse 20 % / Manual-KPIs
  15 % / AI-Doku 10 %). Prominent als „internes Management-Indikator" mit
  Audit-Disclaimer ausgewiesen — MRIS v1.5 selbst definiert kein Aggregat.
  Dekomposition pro Dimension immer sichtbar (kein Black-Box).

- **Auto-Re-Mapping bei MRIS-Versions-Updates** —
  `app:mris:migrate-version --from=v1.5 --to=v1.6 --apply` zeigt Diff
  (added/removed/renamed/maturity_changed), Soft-Delete via `dataSourceMapping`-
  JSON-Marker (`lifecycle_state=deprecated`), Audit-Log via `AuditLogger::logCustom`.
  Dry-Run als Default-Sicherung, `--apply` explizit erforderlich.

- **MRIS-Glossar** unter `/mris/glossar` — lädt `fixtures/mris/help-texts.yaml`
  und zeigt 20 Glossar-Einträge mit Definition + 9001-Analogie + Norm-Quelle.
  Sortier- und filterbar via Stimulus-Controller.

- **3 MRIS-Wizards:**
  - `/mris/wizard/pure-friction` — 5-Schritt-Routine für Reine-Reibung-Controls
  - `/mris/wizard/maturity-evidence` — Evidence-Checklist pro MHC (alle 13)
  - `/mris/wizard/ai-risk-class` — 12-Tools-Tabelle + 4-Step-Decision-Flow

- **AI-Agent-Form-Variante** — `AssetType` um 9 AI-Felder erweitert,
  `assetType=ai_agent` triggert dynamische Sichtbarkeit via
  `conditional_fields_controller`. Stimulus `asset_form_controller.js`
  schlägt Risikoklasse aus 12-Tools-Matrix vor (Provider-Match,
  case-insensitive, nur wenn Klasse leer).

- **Branchen-Baseline-UI** unter `/mris/baselines` — Card-Grid mit Anwenden-Button,
  Dry-Run-Vorschau, ROLE_MANAGER + CSRF.

- **Tenant-Settings-UI** für `mris_kpis_enabled` — Checkbox in
  `admin/tenants/form.html.twig`, persistiert via Settings-Merge.

- **KPI-Trend-Sparklines** — `KpiSnapshotRepository::findRecentByTenant(90)`
  liefert Trend-Daten, Inline-SVG-Polylines an jeder auto-KPI-Tile.

- **Mega-Menu-Erweiterung** — MRIS-KPIs + AI-Agent-Inventar +
  MRIS-Baselines + MRIS-Glossar im Compliance-Panel.



**Neue Module:**

- **MRIS-Library** (Phase 1): ComplianceFramework `MRIS-v1.5` mit 13 MHCs +
  Forward/Reverse-Mappings auf ISO 27001:2022 (44 Pairs je Richtung, 100 % Reciprocity).
- **Annex-A-Klassifikation** (Phase 1): 4 Kategorien (Standfest/Degradiert/Reibung/
  Nicht-betroffen) auf allen 93 ISO-Annex-A-Controls (S=29/T=37/R=4/N=23).
  Schema-Migration + Seed-CSV + Console-Command `app:mris:seed-classification`.
- **Reifegrad-Tracking** (Phase 2): MaturityService mit Soll/Ist-Delta-Berechnung,
  Audit-Log bei jeder Stufen-Änderung. UI: SoA-Filter + MRIS-Spalte + Reibung-
  Warning + MHC-Detail-Page mit Reifegrad-Tabelle + interaktivem Setzen.
- **Mythos-KPI-Block** (Phase 3): 8 KPIs aus MRIS Kap. 10.6 unter `/mris/kpis`.
  3 automatisch berechnet (MTTC, Phishing-MFA, Restore-Test), 5 manuell mit
  Eingabeformular. Tenant-Featureflag `mris_kpis_enabled`.
- **AI-Agent-Inventar** (Phase 4): Asset-Subtyp `ai_agent` mit 9 Pflichtfeldern
  für EU AI Act Art. 6/9-16 + ISO 42001 Annex A + MRIS MHC-13 + ISO 27001
  A.5.16/A.8.27. Inventar-Seite `/ai-agents` mit Compliance-Vollständigkeit
  pro Agent + Hochrisiko-Audit-Helfer.
- **Branchen-Baselines** (Phase 5): 4 vorkonfigurierte Soll-Stufen-Profile
  (KRITIS, Finance/DORA, Automotive/TISAX AL3, SaaS/CRA).
  Console-Command `app:mris:apply-baseline --tenant=X --baseline=NAME`.

**Persona-Reviews & Hilfetexte:**

- Junior-ISB-Persona-Befragung: 20 Verwirrungspunkte + 3 Top-Blocker
  (`docs/MRIS_HELP_TEXTS_JUNIOR_REQUEST.md`)
- Senior-Consultant-Persona lieferte `fixtures/mris/help-texts.yaml`:
  20 Items mit Tooltip + Inline-Help + Glossar (DE+EN, 9001-Analogien)
  + Pure-Friction-Decision-Routine + Reifegrad-Evidence-Checklist pro MHC
  + AI-Risiko-Entscheidungsmatrix für 12 typische Tools
- CM- + Senior-Consultant-Doppelreview als Plan-Validation
  (`docs/MRIS_INTEGRATION_PLAN.md`)

**Schema-Änderungen:**

- `control.mythos_resilience` VARCHAR(20) NULL + `mythos_flanking_mhcs` JSON NULL
  (Migration Version20260426132821)
- `compliance_requirement.maturity_current/target/reviewed_at`
  (Migration Version20260426145831)
- `asset` + 9 nullable AI-Agent-Felder
  (Migration Version20260426153940)
- Tenant-Settings: `settings.mris.kpis_enabled` + `settings.mris.manual_kpis[id]`

**KPI-Trendlinien:** `KpiSnapshotCommand` snapshot't 3 MRIS-auto-KPIs daily —
Trendlinien-Daten für künftige Sparklines.

**SoA-PDF-Export:** Neue Spalte „MRIS" mit Mythos-Kategorie + flankierenden
MHCs + CC-BY-4.0-Quellenangabe.

**Permissions:** ROLE_MANAGER auf Reifegrad-Set-Endpoint + Manual-KPI-Save.

**Navigation:** Mega-Menu-Compliance-Panel zeigt MRIS-KPIs + AI-Agent-Inventar.

**Tests:** 43+ neue PHPUnit-Test-Cases (Maturity 8 + KPI 8 + Classification 9 +
AI-Agent-Inventory 7 + Baseline 13). Alle grün.

**Quellenangabe (CC-BY-4.0) durchgängig:**

  Peddi, R. (2026). MRIS — Mythos-resistente Informationssicherheit, v1.5.
  Lizenz: Creative Commons Attribution 4.0 International (CC BY 4.0).
  Original-Whitepaper: `docs/MRIS- mythos-resistente infosec.pdf`

### Aurora v4 — flächendeckende Migration finalisiert (Wellen 1–8, ~3000 Site-Konvertierungen)

**Audit-Endstand** (gemessen via `scripts/quality/check_aurora_v4.sh`):

| Aurora-Komponente | Verwendungen | Bootstrap-Restbestand | Reduktion |
|---|---:|---:|---:|
| `fa-icon--*` | 729 | bi bi-* = 398 (alles generic UI) | -1700 ISMS-Domain-Icons |
| `fa-cyber-btn` | 356 | btn btn-* = 20 (setup/security/qr) | -658 |
| `fa-status-pill` | 56 | badge bg-* = 51 (Stimulus-controlled BC) | -87 |
| `fa-aurora-surface` | 55 | — | flächendeckend auf `<main>` |
| `fa-section` | 43 | — | via `_card`-Macro + Markup |
| `fa-alert` | 33 | alert alert-* = 15 (Modal-Forms) | -203 |
| `fa-empty-state` | 28 | — | mit Alva-Mood + CTA |
| `fa-rag-card` | 11 | — | Dashboard-RAG-Pattern |
| Hardcoded Hex in CSS | **0** | — | komplett auf Aurora-Tokens |

**Token-Layer komplettiert** (`fairy-aurora.css`):
- Tints: `--success-tint`, `--warning-tint`, `--danger-tint`, `--info-tint` (light + dark)
- RGB-Komponenten: `--primary-rgb`, `--accent-rgb`, `--success-rgb`, `--warning-rgb`, `--danger-rgb` (für rgba()-Komposition)
- Shadows: `--shadow-sm`, `--shadow-md`, `--shadow-lg`, `--shadow-up-sm`, `--shadow-up-md` (light + dark mit primary-Aura)
- Print-Tokens: `--print-fg`, `--print-bg`
- `--surface-translucent` für Overlay-on-Gradient

**Neue Aurora-Komponenten:**
- `.fa-rag-card` mit `--green/--amber/--red` Modifiern für RAG-Status-Kacheln
- `.fa-data-table` Aurora-themed Tabelle (ersetzt `.table.table-bordered`)
- `.fa-issue-list` semantisch statt `<ul><li class="text-warning">`-Pattern
- `.fa-trend` mit `--up/--up-bad/--down/--down-bad/--flat` für KPI-Trends
- `.fa-glyph-size-{sm,md,lg,xl}` Bootstrap-Icon-Größen-Utilities (kein Konflikt mit `.fa-icon` Mask-Base)
- `.progress-h-{4,5,10,18,24,25}` ergänzt (Reihe komplett: 4/5/6/8/10/18/20/24/25/30/40)

**Neue Macros:**
- `_fa_icon.html.twig` (Aurora-Mask-Icons, 77 ISMS-Domain-Icons)
- `_fa_kpi_card.html.twig` (Dashboard-KPI-Tile mit Trend-Indicator)
- `_fa_rag_card.html.twig` (R/A/G-Status-Tile)
- `_fa_btn.html.twig` (Aurora-Native-Button-Macro)
- `_fa_alert.html.twig` (Aurora-Native-Alert-Macro)
- 77 SVG-Icons in `assets/icons/` + `fairy-aurora-icons.css`

**`.fa-cyber-btn` Default-Sizing**: Base-Klasse hat jetzt padding/font-size/border-radius wie `--md` Default, plus `:where()`-Safety-Net (zero-specificity-defaults für variant-lose Buttons).

**TomSelect-Override mit `!important`**: Tom-Select-Lib lädt CSS via Stimulus-Controller-Import (Source-Order-Konflikt). Aurora-Tokens werden durchgesetzt.

**Bug-Fixes während Migration:**
- Twig-3 Macro-Scope (`_fa_empty_state`, `_fa_hero`): file-top `{% import '_alva' as alva %}` propagiert nicht in eigene macros → ersetzt durch `{% include %}`-Pattern + file-body in `_alva.html.twig`.
- Embed-Block-Scope: 50 Sites in 39 Templates wo `_fa_*`-Macro-Calls inside `{% block %}` von `{% embed %}` ohne block-Import → Imports inline ergänzt.
- `_fa_alert.body` mit Twig-im-String-Literal (132 Sites): String-literal Twig wird nicht interpoliert → konvertiert zu `{% embed %}` mit `{% block alert_body %}`.
- `fa-cyber-btn--block` (BS-Naming-Carry-Over) → `fa-cyber-btn--full` (Aurora-Spec-Name).
- 3 fehlende CSS-Klassen ergänzt: `.fa-status-pill--lg`, `.fa-alert--dismissible`, `.fa-alert--with-alva`.
- GDPR-Wizard `.gdpr-wizard .form-check-label`: `var(--text-primary, var(--surface))` (dead-token-fallback → unsichtbar) → `var(--fg)`.
- Aurora-Klassen-Audit-Skript `scripts/quality/check_aurora_v4.sh` als Living-Audit + Stylelint-Hex-Verbot via `declaration-property-value-disallowed-list`.

**Skip-Kategorien (intentional Bootstrap):**
- `templates/setup/`, `templates/setup_wizard/`, `templates/security/` (eigener Style)
- Email/PDF/QR/Print-Templates
- `.btn-close`, `.dropdown-toggle`, `.btn-link`-Patterns wo kein Aurora-Pendant
- Modal-Footer-Buttons in einigen komplexen Stimulus-Containern
- 5 TODO-Kommentare für PHP/JS-driven dynamic icon switches

**Welle-Übersicht:**
- Welle 1-3: Token-Layer + Macro-Bridges + Dashboard-Primitives
- Welle 4: Lead-Pages-Buttons (E4) + Alert-Migration (E5) + Hex-Cleanup (E6)
- Welle 5: Badges (J1) + Detail-Page-Buttons (J2) + Inline-Style-Cleanup (J3)
- Welle 6-7: Admin/Profile-Buttons (K1) + Alert-Round-2 (K2) + _macros/-Library (N1) + Restmodule (N2)
- Welle 8: Final btn-* (P1, 579 Buttons) + bi-* Domain-Audit (P2, 449 Icons)

## [3.1.0] - 2026-04-26

### Mapping-Quality-Library: 24 Files / 314 Pairs / 100% Reciprocity

Cross-Framework-Mapping-Qualität messbar gemacht. Komplette DE/EU-Coverage mit 12 reziproken Mapping-Paaren und CISO-Coverage-View.

**Schema (Migration 20260425145800):**
- `compliance_mapping` erweitert um `lifecycle_state`, `provenance_source/url`, `methodology_type/description`, `relationship` (equivalent/subset/superset/related/partial_overlap), `gap_warning`, `audit_evidence_hint`, `mqs_breakdown` (JSON)

**Services:**
- `MappingQualityScoreService` — MQS (0-100) aus 6 gewichteten Dimensionen: Provenance 25 % / Methodology 20 % / Confidence 15 % / Coverage 15 % / Bidirectional 15 % / Lifecycle 10 %
- `MappingValidatorService` — YAML-Library-Validation (Schema, Provenance-Pflicht, Methodology-Pflicht, Coverage-Warnung, Source/Target-Existenz)
- `MappingLifecycleService` — State-Machine draft → review → approved → published; 4-Augen-Review für approved, ROLE_CISO-Sign-Off für published; Audit-Log pro Transition
- `MappingLibraryLoader` — lädt `fixtures/library/mappings/*.yaml` mit Validation + MQS-Compute
- `ComplianceMappingRepository::coverageBetweenFrameworks()` und `reciprocityCoherence()`

**Console-Commands:**
- `app:mapping:check-reciprocity` — Bidirectional-Coherence-Audit (CI-fähig)
- `app:mapping:library:import` — YAML-Library-Import
- `app:mapping:library:smoke-test` — End-to-End-Test mit Stub-Frameworks und MQS-Übersicht

**Admin-UI `/admin/mapping-quality`:**
- Liste mit Filter (state, min_score), Stats-Cards, Recompute-Button
- Detail mit 6-Dimensionen-Aufschlüsselung
- Lifecycle-Transition-Buttons mit Reason-Feld + 4-Augen/CISO-Berechtigungs-Checks
- Coverage-View `/admin/mapping-quality/coverage/all` (CISO-Aggregat-Tabelle pro Framework-Paar mit Coverage % und Confidence-Verteilung)
- Mega-Menu-Eintrag

**24 Mapping-Library-Files (12 Forward/Reverse-Paare, 314 Pairs total):**

DE national:
- BSI IT-Grundschutz ↔ ISO 27001:2022 (15+15)
- BSI C5:2020 ↔ ISO 27001:2022 (15+15)
- BSI C5:2020 ↔ BSI IT-Grundschutz (15+15)
- BSI IT-Grundschutz ↔ NIS2 Art. 21 (11+10)
- KRITIS-DachG ↔ NIS2-UmsuCG (8+7)

EU regulatorisch:
- ISO 27001:2022 ↔ NIS2 Art. 21 (12+10)
- ISO 27001:2022 ↔ DORA (15+14)
- BAIT ↔ DORA (15+13)
- NIS2 Art. 21 ↔ DORA (10+8)
- ISO 27001:2022 ↔ TISAX VDA-ISA-6 (15+15)
- GDPR ↔ ISO 27701:2025 (16+16, ISO Annex D offiziell)
- EU AI Act ↔ ISO 42001 (10+9, lifecycle review)

**Reciprocity:** 24 von 24 Directions = 100 % Coherence. Forward/Reverse-Paare mirroring jede Source/Target-Beziehung mit invertierten Relationships (subset↔superset, equivalent↔equivalent, partial_overlap↔partial_overlap, related↔related).

**Top-MQS-Scores:** iso27701→gdpr 99.7, tisax→iso 99.0, nis2→bsi 97.3, nis2→dora 97.0, nis2→iso 95.9, iso→bsi 93.0, bsi→bsi-c5 91.7, iso→bsi-c5 91.7.

**Lifecycle-State:** 22× published, 2× review (eu-ai-act ↔ iso42001 noch reifend).

**Tests:** 27 neue Test-Cases (MQS-Service 6 + Validator 7 + Lifecycle 7 + Loader 7).

**Dokumentation:** `LIBRARY_FORMAT_VISION.md` + `MAPPING_QUALITY_VISION.md` + `MAPPING_QUALITY_ANALYSIS.md` + `QUICKSTART_MAPPING_QUALITY.md`.

### Aurora v4.1 Final-Wellen — Sprints D, E1-E6, F, G, H, J1-J3, K1-K3, M1-M2, N1-N2, P1-P2, Q + Icon-System

**v4.1-Compliance app-weit erreicht — null Bootstrap-Color-Utilities, null bi-* Icons, null hardgecodete Hex-Farben außerhalb der Token-SoT.**

Mehrwöchige Mass-Migration aller noch verbliebenen Bootstrap-/Bootstrap-Icons-/Inline-Style-Reste auf Aurora-Native-Komponenten. Über 600 Templates angefasst, 18 Sprints (D bis Q) abgeschlossen. Aurora ist damit nicht mehr „Bridge auf Bootstrap", sondern eigenständige UI-DNA.

**Icon-System (Sprint A + Sprint Q + Folge-Wellen):**

- **89 neue Icons** aus design_system v4.1 in App-Tree gezogen (Sprint Q): `nav/`, `ui/`, `util/` Domains
- **20 weitere Icons** in Folge-Welle: `clock`, `calendar`, `lightbulb`, `flag`, `shield-check`, `arrow-*`, etc. — **186 SVGs total** im Aurora-Icon-Set
- **Mass-Migration `bi-*` → `fa-icon--{nav,ui,util}-*`** über ~380 Sites (Sprint Q + Folge)
- **39 broken Icon-Refs** repariert, mass-mapped auf existierende Klassen
- **21 ungenutzte Compliance-Icons adoptiert** (Δ `bi-*` 431→394) — kein toter Code mehr
- Icon-Size-Utilities (.fa-icon--xs/sm/md/lg/xl) ersetzen alle inline `font-size`-Styles auf `bi-*` Glyphen

**Komponenten-Robustheit (Sprint E + N + P):**

- **`_fa_alert` embed-block-scope-Fix** — 29 Templates: `render(body: '{{ … }}')` funktionierte in Twig 3 nicht zuverlässig, jetzt durchgängig auf `embed` mit `block body` umgestellt
- **`_fa_empty_state` + `_fa_hero` Twig-3 macro-scope-Fix** für Alva-Render — Macro-internes `{% set %}` mit `props is defined`-Guard
- **`fa-cyber-btn` safety-net via `:where()`** — variantless Buttons (ohne `--md`/`--ghost`-Modifier) bekommen jetzt brauchbares Default-Padding/Size, statt unsichtbar zu rendern
- **TomSelect-Override mit `!important`** — Aurora-Tokens schlagen jetzt zuverlässig die Lib-CSS der TomSelect-Library
- **2 unfertige Twig-Conditionals beim P1-Migrate** repariert

**Mass-Migrationen (Sprint K2 + J + M + N + P):**

- **`alert alert-*` → `_fa_alert` / `fa-alert`** über **100 Templates** (Sprint K2)
- **`btn-*` / `btn-outline-*` / `btn-link` → `fa-cyber-btn`** in mehreren Wellen (Sprint J2, K1, M1, M2, P1 final, plus `btn-link` → `fa-cyber-btn--ghost`)
- **`bi-*` → `fa-icon--*`** in Domain-Audits (Sprint E1-E5, P2 final): home/dashboards/admin, asset/incident/document, ISMS-Domain
- **Badge-Mass-Migration** → `_badge` / `fa-status-pill` (Sprint J1)
- **`.kpi-card` / `variant: 'kpi'`** auf CISO-Dashboard durch `_fa_feature_card` mit Icon-Chip ersetzt
- **Inline-Style-Cleanup + Hex-Cleanup Round 2** (Sprint J3, E6) — Hex-Farben außerhalb Token-SoT eliminiert
- **`fa-aurora-surface` flächendeckend** als Opt-in-Page-Atmosphäre (Sprint C)
- **Card-Konsolidierung Round 2 + 3** (Sprint G, K3) — duplizierte Card-Header-Regeln entfernt, Aurora-Spec gewinnt durchgehend per Source-Order

**Governance / CI:**

- **Stylelint-Hex-Verbot in 14 Color-Properties** app-weit (Sprint H, Phase 11) + Audit-Tooling
- **Allow-List**: `fairy-aurora.css` (Token-SoT), `alva.css` (SVG-Brand-Fills), Vendor-Bootstrap.css

### fa-entity-card + fa-entity-badge Komponente — NEU

**Wiederverwendbare Listen-Item-Card für 7 Entity-Types als Aurora-Native-Alternative zu Ad-hoc-Card-Markup.**

Listen-Item-Card-Component mit Entity-Icon (links), Title, Meta-Zeile, Status-Pill (rechts) für die häufigsten Listenseiten. Spezifische Varianten für **finding** / **nonconformity** / **risk** / **control** / **evidence** / **incident** / **audit** mit semantisch passenden Icons + Border-Akzenten. Plus **10 Entity-Badge-Variants** (zusätzlich `asset`, `policy`, `training`).

- **171 CSS-Zeilen** aus Aurora-v4.1-Spec in `fairy-aurora-components.css` portiert
- **2 neue Twig-Macros**: `templates/_components/_fa_entity_card.html.twig` + `_fa_entity_badge.html.twig`
- **Adoption**: `audit_finding/index` + `corrective_action/index` migriert (2 Listen-Pages)
- **Showcase** unter `/dev/design-system` (Live-Preview + Copy-Paste-Snippets)

### Schema- / Migration-Maintenance-UI im Data-Repair — NEU

**Always-on-buttons für Schema-Drift-Recovery aus dem Browser, ohne SSH/CLI.**

Im Data-Repair-Bereich des Admin-Moduls neuer **3-Card-Grid**: Migrations | Schema-Drift | Aktionen. Status-Pills (success / warning / danger) zeigen Drift-Stand auf einen Blick, Buttons sind „always-clickable" auch wenn alles grün ist. Wrappt Doctrine `MigrationStatusCalculator` und reused den existierenden `SchemaHealthService`.

- Neuer **`SchemaMaintenanceService`** wrappt Doctrine + reused `SchemaHealthService`
- **2 neue POST-Routes** (CSRF-guarded, `ROLE_ADMIN`): `app:schema:run-migrations`, `app:schema:reconcile`
- **Destructive-statement-detection** — `DROP TABLE` / `ALTER … DROP COLUMN` werden vor Ausführung markiert und brauchen explizite Bestätigung
- **20 neue Translation-Keys** (DE + EN) im `data_repair`-Domain

### Mapping-Quality-System — NEU

**MQS-Score 0-100, Lifecycle-Tracking, Reciprocity-Check und Provenance-Felder für alle 24 Cross-Framework-Mappings.**

Mapping-Qualität wird ab v3.2.0 nicht mehr „nach Bauchgefühl" bewertet, sondern numerisch über den **Mapping-Quality-Score (MQS)** aus 5 gewichteten Sub-Scores (Coverage, Granularity, Reciprocity, Provenance, Validation). Jedes Mapping hat einen **Lifecycle-State** (draft / review / published / deprecated) und einen Reverse-Mapping-Check, der sicherstellt, dass A→B und B→A sich nicht widersprechen.

- **39 Engineering-Tests grün** (MQS-Service 6 + Validator 7 + Lifecycle 7 + Loader 7 + sonstige)
- **13 Library-Files** mit MQS-Range **71.6–95.9** — NIS2 ↔ ISO **100 % reziprok**
- **Loader-Tests + 3 Reverse-Mappings + CISO-Coverage-View** als ergänzende Wellen
- **Standard-Mappings + 2 weitere Default-Sets** ausgeliefert
- Reciprocity 24/24 = 100 % Coherence (siehe Mapping-Library-Sektion oben)

### 38-Finding UX-Improvement-Sprint

**Sammel-Sprint, der 38 individuelle UX-Findings aus dem Persona-Audit über 27 Module adressiert.**

Findings reichten von „Filter-Chip nicht sichtbar bei aktivem Filter" über „Modal verliert Fokus bei Turbo-Navigation" bis zu „Empty-State zeigt CTA, aber User hat kein Schreibrecht". Commit `b2422287` listet alle 38 Items mit Modul-Bezug.

### Workflow Phase 10 Roadmap

- **14 neue regulatorische Workflows** aus Persona-Audit identifiziert und in `docs/WORKFLOW_REQUIREMENTS.md` Phase 10 dokumentiert
- **Supplier-Workflow auf 5 Steps erweitert** + Reject-Loops zwischen Step 2/3 und Step 4/5

### Compliance-Manager-Audit v2.3 — Score 99/100

**Alle 10 Frameworks erreichen Tool-Status 🟢 (vorher v2.2: 98/100).**

Compliance-Manager-Persona-Audit nach v3.2.0-Featureset re-evaluiert. Fortschritt v2.2 → v2.3:

- **32 FTE-Tage realisiert in 5 Tagen** (durch konsistente Data-Reuse-Architektur über alle neuen Features hinweg)
- **3 genuine Markt-Differenzierung** unter den 10 Frameworks: **EU AI Act**, **ISO 42001**, **MRIS** (kein Wettbewerber hat alle drei out-of-the-box)
- **Top-3 Reuse-Hebel** identifiziert: **MQS** (Mapping-Quality-Score), **MRIS-Reifegrad-Tracking**, **AI-Agent-Inventar** (eine Datenbasis → vier Frameworks)

### Setup-Wizard Performance

**Async-Job-Pattern auf alle Long-Running-Routes ausgeweitet — Wizard fühlt sich auch bei 30s-Schema-Create flüssig an.**

Der Setup-Wizard ist out-of-the-box Erstkontakt mit dem Tool. Lange Spinner ohne Feedback waren ein Ausstiegsfaktor. Mehrere Performance- + UX-Fixes ausgerollt:

- **Async-Job-Pattern** auf allen Long-Running-Routes (`schema-create`, `skip-restore`, `module-save`, etc.) mit Stimulus-Polling-Controller
- **Schema-Create**: transaction-wrap + multi-VALUES-Insert für Migrations-Metadata (~10× schneller bei 80+ Migrations)
- **Bypass Doctrine-Wrapper für DDL** — fixt „no active transaction"-Fehler bei `CREATE TABLE` in MariaDB
- **File-based async-job-status** (Session-Writes nach `fastcgi_finish_request` gehen sonst verloren)
- **`wizard-busy` nutzt `readonly` (nicht `disabled`)** auf Inputs, damit POST-Werte erhalten bleiben
- **Alva-Wait-Animation** auf allen Wizard-Forms (kein blanker Spinner mehr)
- **Stimulus explicit registration** für `async-job` + `wizard-busy` + `alva-dock` (statt nur Auto-Discovery)

### Bug-Fixes

- **`DataIntegrityService`**: `Document.getTitle()` → `getOriginalFilename()` (Title-Property existiert nicht mehr nach Document-Refactor)
- **Sample-Data-YAML-Audit** + snake_case-Resolver für 22 Samples — fixt Inkonsistenz zwischen Fixture-YAML und Entity-Setter-Naming
- **Smart-Setter-Resolver** im Sample-Data-Loader + DateTimeImmutable-Preference (statt mutable `\DateTime`)
- **Compliance-Import**: `form`-Variable an Card-Embed durchgereicht (Twig-Scope-Bug)
- **Docker**: `var/sessions` + `public/uploads` werden jetzt beim Build und Runtime erzeugt — fixt 500er bei frischem Container-Start

## [3.0.0] - 2026-04-25

### Highlights

- FairyAurora v3.0 Design System mit Alva-Charakter (9 Moods)
- **FairyAurora v4.0 Rollout — Aurora-DNA app-weit** (Page-Header, Section, Feature-Card, Empty-State, Hero, Filter-Chip, Alva-Companion-Dock, Form-Theme, Bootstrap-Bridges fuer Buttons/Alerts/Badges/Pagination/Tom-Select)
- 23 Compliance-Frameworks mit Cross-Framework-Mapping und transitiver Compliance
- Konzernstruktur mit Holding/Tochter-Governance und Vererbung
- 171-Begriff ISMS-Glossar mit ISO 9001 Analogien
- OWASP 2025 Final Security Audit (Score: 7.55/10)
- Backup/Restore mit Verschluesselung, Tenant-Scoping, Best-Effort-Mode und Repair-Tool
- 0 fehlende Uebersetzungen in DE und EN (87 Domains)

### FairyAurora v4.0 — Onboarding-DNA app-weit

- 6 neue Aurora-Primitive (Twig-Macros): `fa-page-header`, `fa-section`, `fa-feature-card`, `fa-empty-state`, `fa-hero`, `fa-filter-chip`
- `fa-aurora-surface` Opt-in-Utility bringt die Setup-Wizard-Atmosphaere auf jede Modul-Seite (4 Varianten: default/subtle/hero/dots)
- **Phase-6-Rollout**: 48 Modul-Index-Seiten migriert auf `fa-page-header` + `fa-aurora-surface` Wrapper
- **Alva-Companion-Dock**: site-wide kontextueller Helper via `window.alvaBus` Event-System, 9 Moods, User-Setting fuer on/off/size/position, Hooks auf Upload + Turbo-Submit + Empty-State
- **fa-cyber-input Form-Theme** als Symfony-Default: monospace-uppercase Label ausserhalb Frame, 4-Corner-Tick-Marks, Focus-Glow. Login, Auth und alle FormBuilder-Forms visuell unified.
- **Aurora-Bridges** fuer Bootstrap-Utility-Klassen: `.btn.btn-*` / `.btn-outline-*` → fa-cyber-btn Visual, `.alert.alert-*` → fa-alert, `.badge.bg-*` → fa-status-pill, `.pagination`, `.dropdown-menu`, Tom-Select `.ts-*`. Templates unveraendert, Bootstrap-Klassen bekommen Aurora-Tokens.
- **Legacy-Hex-Cleanup**: 179 Hex-Hardcodes reduziert auf 3 (alle in SVG-Brand-Fills legitim)
- **Stylelint-Hex-Ban**: `npm run stylelint` blockt Hex in 14 Color-Props, Governance-CI-Hook vorbereitet
- **Living-Styleguide** `/dev/design-system` rendert alle 6 fa-* Komponenten + Alva-9-Mood-Matrix + 15 Token-Swatches mit Copy-Paste-Snippets (dev-env only)
- **Legacy-Cleanup**: 487 Zeilen redundante `.btn-*`/`.alert-*`/`.badge-*` Color-Overrides entfernt aus `app.css` / `dark-mode.css` / `components.css`. `dark-mode.css` reduziert auf echte Dark-Effekte (Icon-Glow), keine Color-Swaps mehr
- Neue Design-Tokens: `--pattern-opacity-*`, `--brand-gradient-soft/line`, `--alva-dock-offset-*`, `--alva-z`
- Disaster-Recovery-Runbook (DE) + Backup-Architecture-Reference (EN) in `docs/operations/`

### FairyAurora v3.0 Design System

- Komplett neues Token-basiertes CSS-Design-System (Aurora-Tokens)
- Alva-Charakter mit 9 Stimmungen (idle, thinking, happy, alert, ...)
- Dark Mode: 108+ Templates migriert, alle hardcoded Farben entfernt
- Bootstrap vor Aurora geladen (Cascade-Reihenfolge korrigiert)
- Card-Header-Farben normalisiert (keine kosmetischen bg-primary/success mehr)
- Chart.js Farben auf Aurora-Tokens
- WCAG 2.2 AA Kontraste durchgehend
- Print-Stylesheet mit neutralen Farben
- Responsive Breakpoint-Overrides
- 20+ neue Twig-Macros (Brand, CyberButton, StatusPill, KpiCard, Sparkline, ...)
- 4 neue Stimulus-Controller (aurora_alert, aurora_mode, aurora_banner, typewriter)
- Legacy-Bridge mappt 14 000 bestehende CSS-Zeilen automatisch auf Aurora-Tokens
- Self-hosted Fonts: Inter + JetBrains Mono (SIL OFL)
- Theme-Init 3-State (Light/Dark/System) mit localStorage-Persistenz

### Multi-Framework Compliance

- 23 Compliance-Frameworks im Admin-Katalog
- 8 Cross-Framework Seed-Kataloge (NIS2, DORA, TISAX, BSI, SOC2, C5:2026, GDPR<>ISO27001, GDPR<>ISO27701)
- Transitive Compliance-Berechnung (A->B->C)
- Mapping-Qualitaetsanalyse mit Konfidenzwerten
- Seed-Review-Queue mit Vier-Augen-Prinzip
- CSV-Import mit Dry-Run-Preview
- Mapping-Hub als zentraler Einstieg
- Data-Reuse-Hub mit FTE-Einsparungsberechnung
- Reuse-Heatmap zur Erkennung von Monokultur-Risiken
- Framework-Versions-Migration (z.B. C5:2020 -> C5:2026)
- Gap-Analyse (automatisiert, 5 Lueckentypen)
- Reifegrad-Portfolio (CMMI Level 0-5 pro Framework)
- Compliance-Vererbung mit Review-Queue und 4-Augen-Workflow
- Auto-Mapping-Vorschlaege (Jaccard-Token-Overlap, Klartext-Confidence)
- Audit-Paket-Export als ZIP mit Evidence-Dateien und SHA-256 im Audit-Log
- Bulk-Applicability-Editor mit Begruendungspflicht fuer N/A
- Multi-Framework-Audit (N Frameworks gleichzeitig abdecken)
- InternalAudit-Clone mit Title-Override
- Inverse-Coverage-Widget ("wo wird dieses Dokument referenziert?")
- Reuse-Trend-Chart mit dualer Y-Achse (FTE-Tage + Inheritance-Rate)
- 3-State Applicability-Badge (universal/conditional/voluntary)
- FrameworkApplicabilityService klassifiziert pro Tenant-Kontext

### Konzernstruktur (Holding / Tochtergesellschaften)

- ROLE_GROUP_CISO und ROLE_KONZERN_AUDITOR
- 5 Konfigurationsvererbungs-Resolver (Risk Approval, Incident SLA, KPI Thresholds, Password Policy, E-Mail Branding)
- Holding-Ceiling-Merge und Floor-Merge Strategien
- Konzern-Reports (7 Tabs: Uebersicht, Risk, Compliance, BCM, Incidents, Training, Audits)
- NIS2-Registrierungsmatrix fuer Konzernstruktur
- Compliance-Vererbung mit Review-Queue
- Sichtbarkeit-Steuerung (visibleToHolding)
- Cross-Tenant-Lieferantenverzeichnis mit LEI-Deduplizierung
- Incident-Cross-Posting mit Opt-out (vertrauliche Faelle)
- Holding-Policy-Vererbung (inheritable + overrideAllowed)
- Konzern-Audit-Programm mit Derivation fuer Toechter
- Tenant-NIS2-Felder (Klassifikation, Sektor, NACE, Registrierung)
- Tenant-Hierarchie-Sicherung gegen Zyklen und Self-Reference
- Baseline-Vererbung read-only mit Ahnenketten-Scan
- applyRecursive Propagation fuer Industry-Baselines
- HoldingTreeAccessTrait in 5 Votern (strikt downward-only)

### Glossar und Onboarding

- ISMS-Glossar von 20 auf 171 Begriffe erweitert (8 Kategorien)
- ISO 9001 Analogien fuer Umsteiger
- Suchfunktion und Kategorie-Filter
- Gefuehrte Touren pro Rolle (Junior, ISB, CISO, Auditor, Compliance Manager)
- Per-Step Icons und Resume-after-Navigation
- Hilfe-Menue im Mega-Menu (ISO 9001 Bruecke, Glossar, Tastenkuerzel)
- First-Steps Onboarding-Checkliste auf dem Dashboard
- Tour-Content-Override pro Tenant (4-Augen via SUPER_ADMIN)
- Admin-Report Tour-Completion mit User-Matrix und CSV-Export
- Rollenbasierter Tour-Launcher im User-Dropdown

### Backup und Disaster Recovery

- ZIP-Backup mit Schema-Version und Round-Trip-Test
- AES-256-GCM Verschluesselung mit Key-Derivation
- Tenant-scoped Backup und Restore (Multi-Tenant-Isolation)
- Best-Effort Restore mit Row-Level Failure Tracking
- Backup Repair Command (Salvage-Semantik)
- Backup Prune, Scheduled Create und Notifier Commands
- ManyToMany-Collection-Restore
- Disaster-Recovery-Runbook Dokumentation

### Setup Wizard

- 12-Schritte Wizard (Welcome -> Requirements -> DB -> Restore -> Admin -> Email -> Organisation -> Module -> Compliance -> Base Data -> Sample Data -> Complete)
- Framework-Auswahl mit Pflicht/Empfohlen/Optional-Klassifikation
- Branchen-Baselines (9 Starter-Pakete)
- Alva Busy-Indicator waehrend Datenimport
- Beispieldaten-Modul (Import + Entfernen)
- 8 Bug-Fixes fuer Step 8 Framework-Auswahl

### Incident-Modul

- Status-Filter-Bug behoben (Open-KPI zeigte immer 0)
- 5 Status-Karten statt 4 (alle Entity-Statuses abgedeckt)
- Hardcoded English Strings -> Uebersetzungsschluessel (~20 Strings)
- Emojis durch Bootstrap Icons ersetzt
- Escalation-Preview Stimulus Controller mit i18n
- NIS2 Compliance-Statuses in EN ergaenzt
- Dark-Mode-Support fuer Status-/Severity-Cards

### Internationalisierung

- 0 fehlende Uebersetzungen in DE und EN
- 87 Translation-Domains x 2 Sprachen = 174 YAML-Dateien
- Explizite Domain-Parameter in 7 Templates (~70 |trans Calls)
- Dynamische Translation-Keys gegen YAML verifiziert
- Consent-Enum-Aliases fuer Entity-Werte
- 36 Dashboard-KPI-Labels ergaenzt
- SoA-Message- und Compliance-Industry-Uebersetzungen

### Tenant-Konfiguration

- Risikomatrix-Labels im Translation-System
- Risk-Appetite Review-Buffer-Multiplier konfigurierbar
- Dokument-Klassifizierungs-Default per SystemSetting
- Lieferanten-Kritikalitaetslevel pro Tenant
- Incident-SLAs pro Tenant und Severity
- Genehmigungsschwellwerte pro Tenant
- Audit-Log-Retention editierbar im Admin-Panel
- E-Mail-Branding pro Tenant mit Holding-Fallback

### Security

- OWASP 2025 Final Audit-Script (Score 7.55/10)
- Dual-Report (2021 Legacy + 2025 Primary)
- Cookie samesite auf 'lax' korrigiert
- 11 Security Voters (von 5)
- MFA vollstaendig implementiert (TOTP)
- PasswordPolicyResolver mit Holding-Floor-Merge
- Schema-Reconcile Command fuer fehlgeschlagene Migrationen
- HMAC-SHA256-Chain fuer Audit-Log (NIS2 Art. 21.2 Tamper-Evidence)
- TOTP-Secret Base32-Encoding (RFC 6238, behebt MySQL-Insert-Fehler)

### Datenintegritaet

- Dynamische Orphan-Erkennung fuer alle Tenant-Entities
- Generische Reassign-Route fuer Orphan-Reparatur
- TenantFilter und confirm_hash Fixes
- DataIntegrityService: 15 Entity-Typen, Status-Validierung
- Audit-Freeze mit SHA-256-versiegeltem JSON-Payload (unveraenderlich)
- Schema-Update UI mit 2-Phasen-Flow und Backup-Pflicht-Checkbox

### KPI-System

- ISMS Health Score (Composite: Compliance 40% / Risk 25% / Incidents 20% / Assets 15%)
- Per-Framework Compliance-Prozent
- Risk-Appetite-Compliance, Residual Risk Exposure
- MTTR nach Severity (kritisch/hoch), korrigierter Divisor
- Control-Reuse-Ratio, Days Since Last Management Review
- Gewichtete Control-Compliance (implemented=1.0, partial=0.5)
- KpiThresholdConfig Entity + Admin-UI fuer tenant-spezifische Schwellen
- KpiSnapshot mit taegl. Retention + monatl. Aggregation
- Trend-Pfeile auf allen KPIs
- FTE-saved-KPI als Exec-Summary-Card auf Portfolio-Report

### Compliance-Kataloge

- 3 neue Frameworks: NIS2UmsuCG (15 Req), BDSG (12 Req), EU AI Act (10 Req)
- GDPR +15 Artikel (vollstaendig)
- BSI IT-Grundschutz Kompendium 2023: 1 868 Anforderungen, 121 Bausteine
- BSI Absicherungsstufen-Filter (basis/standard/kern) mit Anforderungstyp
- NIS2 Compliance Dashboard mit 11 Art.-21.2-Letters + Art.-23-Timer
- DORA Register-of-Information-Importer + Sub-Outsourcing-Editor
- TISAX Info-Classification-Schicht + Prototype-Protection-Flow (VDA Kap. 8)
- ISO 27001 Clauses 4-10 als ComplianceRequirements (28 Stueck)
- Industry-Baselines (4 Starter-Pakete: Production, Finance, KRITIS-Health, Generic)
- Seeder-Idempotenz fuer 7 Load-Commands mit --update Flag

### Risk- und Vulnerability-Management

- Incident <> Vulnerability ManyToMany mit idempotenter FK-Migration
- Risk.threatIntelligence und Risk.linkedVulnerability im FormType
- Schutzbedarfsvererbung (BSI 3.6 Maximumprinzip) via Asset.dependsOn
- AssetDependencyService (BFS-Traversierung, zyklensicher)
- RiskAggregationService (Portfolio-View, korrelierte Risiken, Heatmap)
- Incident <> Risk <> Vulnerability 1-Klick-Verknuepfung

### BCM

- BCMService (BIA-Analyse, Plan-Readiness, Exercise-Schedule)
- BC-Plan-Templates-Seeder mit 5 Standard-Szenarien
- BCM-Templates komplett uebersetzt
- Incident <> BusinessProcess Verknuepfung

### Form-UX

- Pattern A: Dual-State Owner fuer 7 Entities (Asset, BC-Plan, BusinessProcess, Control, Incident, Risk, Training)
- Pattern B: TomSelect fuer 6 Native-Multi-Selects
- Pattern C: Help-Texte fuer BCPlanType + 13 DORA/GDPR-Felder
- Pattern D: Progressive Disclosure mit Negation und Select-Trigger
- 90+ Felder mit ISO-Referenz-Help-Texten versehen
- CIA-Skala bei Asset-Labels inline sichtbar
- ISO-Reference-Label-Komponente (Control-ID + Klartext + Tooltip)

### Admin-Panel

- Mega-Menue umstrukturiert: Platform-Admin + Compliance-Admin
- Data-Repair Safety-Banner mit Audit-Log-Hinweis
- Dashboard-KPIs neu kuratiert (Framework-Ladezustand, ungepruefte Seed-Mappings)
- Dynamic Quick Actions (kontextabhaengig)
- Admin-scoped Command Palette (21 neue Commands per Cmd+P)
- Breadcrumb-Konsistenz in 12 Admin-Templates
- Beispieldaten-Modul (Import + Entfernen)
- Loader-Fixer idempotent Pattern
- Compliance-Policy-Einstellungen (13 Laufzeit-Parameter)
- Framework Loader-Fixer UI

### Navigation und UX

- Filter-State in URL (7 Index-Seiten, Links teilbar und bookmarkbar)
- Skeleton-Wrapper fuer Management-KPI-Widget (350 ms Perceived-Performance)
- Cmd+K-Chip im Global-Search-Button ab md-Viewport
- Bulk-Action-Bar konsolidiert
- Breadcrumb Home -> nav.home Translation

### Management-Reports

- Board One-Pager PDF (RAG-Status + Top-Risiken + Framework-Compliance)
- Management-Review-PDF mit Signatur-Block (eIDAS-Hinweis)
- Prototype-Protection PDF-Export (VDA Kap. 8)
- Delta-Assessment-Excel (3-Sheet-Layout)
- Portfolio-Report-Trend mit Drill-Down und echtem Delta

### CSS und Dark Mode

- Alle hardcoded `background: white` durch CSS-Variablen ersetzt (8 Dateien)
- Bootstrap-Subtle-Varianten fuer Alert-Farben
- bg-body / bg-body-secondary statt bg-white
- Fairy-Emoji durch Alva SVG ersetzt

### Dokumentation

- README komplett neu geschrieben (290 Zeilen, alle 23 Frameworks)
- 15 Dokumentationsdateien inhaltlich korrigiert
- ROADMAP-Metriken aktualisiert
- CLAUDE.md Domain-Liste auf 87 erweitert
- Disaster-Recovery-Runbook
- docs/ Cleanup: 115 -> 73 aktive Docs (38 geloescht, 21 archiviert)

### Tests

- 3 919 Tests, 10 827 Assertions, 0 Fehler, 0 Failures
- PHP 8.5 Deprecation-Fixes (failOnDeprecation=true, exit 0)
- Voter-Tests: 6 neue (Document x 3, Incident x 3)
- 21 Unit-Tests fuer Guided Tour (199 Assertions)

### Datenbank

- 47 Doctrine-Migrationen zu einer Squash-Migration konsolidiert
- Idempotente Helpers: safeAddColumn, safeAddFK, safeDropFK, safeModifyColumn
- Legacy-Migrationen archiviert in migrations/legacy/

---

## Fruehere Versionen

### [2.7.0] - 2026-04-17
- Phase 8J: 67+ Massnahmen ueber 7 Sprints (Standards Compliance und UX)
- 3 neue Frameworks (NIS2UmsuCG, BDSG, EU AI Act), GDPR/NIST/GxP erweitert
- DataSubjectRequest Entity (GDPR Art. 15-22), ElementaryThreat (BSI 200-3)
- First Steps Checklist, ISO 9001 Bridge Page, ISMS Glossar (20 Begriffe)
- KPI-Berechnungen korrigiert (MTTR, Control-Compliance, Risk-Treatment-Rate)

### [2.6.0] - 2025-12-20
- PWA Advanced Features: Push Notifications, Background Sync, Share Target API
- Service Worker mit IndexedDB-basierter Offline-Queue
- Web App Manifest mit File/Protocol Handlers

### [2.5.2] - 2025-12-19
- Role Help Component mit visueller Hierarchie-Kette
- Progressive Web App Basis (Manifest, Service Worker, Offline Page)
- Role Tooltips auf User-Form Checkboxen

### [2.5.1] - 2025-12-15
- DateTime/DateTimeImmutable Type-Mismatch in 5 Forms behoben
- PHPStan-Fixes in 6 Console Commands
- ComplianceController Variable-Initialisierung

### [2.5.0] - 2025-12-15
- Phase 7: Management Dashboard und Compliance Wizard
- Compliance-Wizards fuer ISO 27001, TISAX AL2/AL3, BSI IT-Grundschutz
- 8 Management-Reports mit PDF/Excel-Export
- DORA Compliance Dashboard

### [2.2.4] - 2025-12-10
- Internationalisierung: 56 Domain-Korrekturen, 5 Templates uebersetzt
- 21 hardcoded aria-labels durch trans() ersetzt
- Translation-Issues von 215 auf 70 reduziert

### [2.2.3] - 2025-12-09
- PDF/Email/Setup-Templates vollstaendig internationalisiert
- window.translations in base.html.twig fuer JavaScript i18n

### [2.2.2] - 2025-12-08
- CI/CD Pipeline Fixes (PHPUnit, Test-DB, Environment)
- Dependency Updates

### [2.2.1] - 2025-11-29
- ReviewReminderService + SendReviewRemindersCommand
- Risk Slider Component (interaktive 5x5 Matrix)

### [2.2.0] - 2025-11-29
- Automatische Review-Reminders (GDPR Art. 33, ISO 27001 Clause 6.1.3.d, ISO 22301)
- Interaktiver Risk Slider mit Presets und Farbkodierung
- Symfony 7.4 Kompatibilitaets-Fixes

### [2.1.1] - 2025-11-28
- Code Quality (Rector): PHP 8.4 und Symfony 7.4 Best Practices
- Internationalisierung ~95% abgeschlossen (49 Domains x 2 Sprachen)
- Doctrine Entity Mapping Fixes nach Rector-Renames

### [2.1.0] - 2025-11-27
- GDPR Breach Wizard mit 72h-Countdown
- Incident Escalation Workflows mit Auto-Escalation
- Approval Workflows (Risk Treatment Plan, Document)
- Auto-Form Component mit Bootstrap 5.3 Floating Labels

### [2.0.0] - 2025-11-26
- Komplettes UI/UX-Redesign: Mega-Menu, Breadcrumbs, Dark Mode
- 97 Translation-Domains, 3 290+ Keys (DE/EN)
- Bootstrap 5.3 Floating Labels, WCAG 2.1 AA

### [1.10.1] - 2025-11-21
- Hotfix: Admin-Login nach Database-Reset (Tenant-Deadlock behoben)
- CSRF-Token Auto-Clear nach composer update

### [1.10.0] - 2025-11-20
- 6 Risk-Management-Prioritaeten (Owner, Review, Acceptance, GDPR, Guidance, Monitoring)
- ProcessingActivity (VVT/ROPA Art. 30), DPIA, DataBreach (72h)
- Badge-Standardisierung (32 Tabellen), WCAG 2.1 AA Forms

### [1.7.1] - 2025-11-17
- Hotfix: FK-Constraints, Entity-ID-Preservation, DateTime-Fixes beim Restore

### [1.7.0] - 2025-11-17
- Backup/Restore-System Overhaul mit Setup-Wizard-Integration
- ManyToOne Relation Support, Unique-Constraint-Detection, 30+ Entity-Ordering

### [1.6.4] - 2025-11-16
- Compliance Framework CRUD, Workflow Builder (Drag-and-Drop)
- 16 neue Service-Tests (~5 000 Testzeilen)

### [1.6.2] - 2025-11-15
- ARM64/ARM Support (Multi-Architecture Docker Builds)

### [1.6.0] - 2025-11-15
- Multi-Tenancy System mit Corporate Structure
- Unified Admin Panel, MFA/TOTP, 100+ Permissions
- 7 deutsche Compliance-Frameworks (BSI, BaFin, DSGVO, KRITIS, NIS2, TISAX, DORA)

### [1.5.0] - 2025-11-07
- PDF/Excel Reports, REST API (30 Endpoints), Notification Scheduler
- Global Search (Cmd+K), Quick View, Dark Mode, Drag-and-Drop

### [1.4.0] - 2025-11-06
- CRUD und Workflows, Risk Assessment Matrix, 5 FormTypes, 30+ Templates

### [1.3.0] - 2025-11-05
- Authentication (Local, Azure OAuth/SAML), RBAC mit 5 Rollen, Audit Logging

### [1.2.0] - 2025-11-05
- BCM mit BIA, Multi-Framework Compliance (TISAX, DORA), Cross-Framework Mappings

### [1.1.0] - 2025-11-04
- Core ISMS: 9 Entities (Asset, Risk, Control, Incident, Audit, Training, ...)
- 93 ISO 27001:2022 Annex A Controls

### [1.0.0] - 2025-11-01
- Projekt-Initialisierung, Symfony 7.3 Setup
