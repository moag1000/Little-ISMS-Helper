-- Musterwerk GmbH: the demo organisation of the persona walkthroughs (docs/sichtwechsel).
--
-- Runs after the sample data import (scripts/screenshots/demo/load.php) on a throwaway database. The
-- samples carry fixed dates from 2024/25; here every date is set relative to today, so the pictures never
-- show an organisation that has been overdue for years. Story: machine builder and automotive supplier,
-- about 240 people, ISO 27001 certified, TISAX, NIS-2 "important". Yesterday a phishing mail led to
-- stolen credentials; the NIS-2 and GDPR deadlines are running.
SET NAMES utf8mb4;
SET @d = CURDATE();
SET @t = (SELECT id FROM tenant WHERE code = 'demo');
SET @pw = (SELECT password FROM users WHERE email = 'screenshots@local.test');

-- ── Organisation ──────────────────────────────────────────────────────────────────────────────────────
UPDATE tenant SET nis2_classification = 'important', nis2_sector = 'Verarbeitendes Gewerbe: Maschinenbau',
    nace_code = '28.41', legal_name = 'Musterwerk GmbH', legal_form = 'GmbH', nis2_registered_at = @d - INTERVAL 260 DAY,
    nis2_contact_point = 'isb@musterwerk.example.com', dora_entity_category = 'none', locale = 'de',
    timezone = 'Europe/Berlin', dpo_contact_name = 'Prof. Dr. Andrea Kleinschmidt',
    dpo_contact_email = 'a.kleinschmidt@example.com', address_street = 'Industriestraße 12',
    address_postal_code = '80939', address_city = 'München', address_country = 'DE', legal_representative = 'Claudia Brandt'
WHERE id = @t;
UPDATE compliance_framework SET active = code IN ('ISO27001', 'NIS2', 'GDPR', 'TISAX', 'ISO-22301');

-- ── People: one account per role ──────────────────────────────────────────────────────────────────────
UPDATE person SET company = 'Musterwerk GmbH' WHERE company = 'Muster GmbH';
UPDATE person SET access_valid_until = @d + INTERVAL 400 DAY WHERE access_valid_until < @d + INTERVAL 60 DAY;
INSERT INTO person (full_name, person_type, company, email, department, job_title, active, created_at, tenant_id, isms_availability_pct, lock_version) VALUES
    ('Claudia Brandt', 'employee', 'Musterwerk GmbH', 'c.brandt@example.com', 'Geschäftsführung', 'Geschäftsführerin', 1, NOW(), @t, 1, 0),
    ('Nina Albrecht', 'employee', 'Musterwerk GmbH', 'n.albrecht@example.com', 'Informationssicherheit', 'Compliance-Managerin', 1, NOW(), @t, 1, 0),
    ('Jonas Keller', 'employee', 'Musterwerk GmbH', 'j.keller@example.com', 'Qualität', 'Qualitätsmanagement-Beauftragter', 1, NOW(), @t, 1, 0),
    ('Dr. Renate Vogel', 'contractor', 'Zertifizierungsstelle', 'r.vogel@example.com', 'extern', 'Leitende Auditorin', 1, NOW(), @t, 1, 0),
    ('Mira Lindner', 'employee', 'Musterwerk GmbH', 'm.lindner@example.com', 'IT', 'Anwendungsbetreuung', 1, NOW(), @t, 1, 0);
INSERT INTO users (email, roles, password, first_name, last_name, is_active, is_verified, auth_provider, created_at,
    department, job_title, language, timezone, tenant_id, skip_welcome_page, alva_companion_enabled, reminder_digest_enabled, lock_version)
SELECT p.email, r.roles, @pw, SUBSTRING_INDEX(p.full_name, ' ', -2), '', 1, 1, 'local', NOW() - INTERVAL 400 DAY,
    p.department, p.job_title, 'de', 'Europe/Berlin', @t, 1, 0, 1, 0
FROM person p JOIN (
    SELECT 'm.hoffmann@example.com' AS email, '["ROLE_CISO"]' AS roles
    UNION SELECT 's.wagner@example.com', '["ROLE_ISB"]'
    UNION SELECT 'a.kleinschmidt@example.com', '["ROLE_DPO"]'
    UNION SELECT 't.becker@example.com', '["ROLE_MANAGER"]'
    UNION SELECT 'p.neumann@example.com', '["ROLE_USER"]'
    UNION SELECT 'm.schweiger@example.com', '["ROLE_FUNCTION_OWNER"]'
    UNION SELECT 'j.breitenstein@example.com', '["ROLE_FUNCTION_OWNER"]'
    UNION SELECT 'c.brandt@example.com', '["ROLE_TOP_MGMT"]'
    UNION SELECT 'n.albrecht@example.com', '["ROLE_COMPLIANCE_MANAGER"]'
    UNION SELECT 'j.keller@example.com', '["ROLE_USER"]'
    UNION SELECT 'r.vogel@example.com', '["ROLE_AUDITOR"]'
    UNION SELECT 'm.lindner@example.com', '["ROLE_ADMIN"]'
) r ON r.email = p.email;
UPDATE users u JOIN person p ON p.email = u.email SET
    u.first_name = TRIM(SUBSTRING(p.full_name, 1, CHAR_LENGTH(p.full_name) - CHAR_LENGTH(SUBSTRING_INDEX(p.full_name, ' ', -1)))),
    u.last_name = SUBSTRING_INDEX(p.full_name, ' ', -1), p.linked_user_id = u.id;
SET @ciso = (SELECT id FROM users WHERE email = 'm.hoffmann@example.com');
SET @isb = (SELECT id FROM users WHERE email = 's.wagner@example.com');
SET @dpo = (SELECT id FROM users WHERE email = 'a.kleinschmidt@example.com');
SET @it = (SELECT id FROM users WHERE email = 't.becker@example.com');
SET @hr = (SELECT id FROM users WHERE email = 'p.neumann@example.com');
SET @cfo = (SELECT id FROM users WHERE email = 'm.schweiger@example.com');
SET @hrp = (SELECT id FROM users WHERE email = 'j.breitenstein@example.com');
SET @gf = (SELECT id FROM users WHERE email = 'c.brandt@example.com');
SET @cm = (SELECT id FROM users WHERE email = 'n.albrecht@example.com');
SET @jun = (SELECT id FROM users WHERE email = 'j.keller@example.com');
SET @aud = (SELECT id FROM users WHERE email = 'r.vogel@example.com');
SET @qa = (SELECT id FROM users WHERE email = 'm.lindner@example.com');

-- ── Scope and context (clause 4) ──────────────────────────────────────────────────────────────────────
INSERT INTO ismscontext (organization_name, isms_scope, scope_exclusions, external_issues, internal_issues, legal_requirements,
    regulatory_requirements, contractual_obligations, last_review_date, next_review_date, created_at, tenant_id, lock_version) VALUES
    ('Musterwerk GmbH', 'Entwicklung, Fertigung und Service von Werkzeugmaschinen an den Standorten München und Frankfurt, einschließlich der zentralen IT und der Cloud-Dienste für Vertrieb und Kundenservice.',
     'Vertriebsbüros im Ausland ohne eigene IT.', 'Lieferketten-Angriffe auf Zulieferer, NIS-2-Pflichten, TISAX-Forderung der Automobilkunden.',
     'Fertigungssteuerung mit langen Lebenszyklen, knappe IT-Personaldecke.', 'DSGVO, BDSG, GeschGehG', 'NIS-2-Umsetzungsgesetz (wichtige Einrichtung)',
     'TISAX AL 3 für zwei Automobilkunden, Geheimhaltungsvereinbarungen', @d - INTERVAL 85 DAY, @d + INTERVAL 280 DAY, NOW(), @t, 0);
UPDATE interested_party SET last_communication = @d - INTERVAL (20 + id * 9) DAY, next_communication = @d + INTERVAL (id * 17 - 21) DAY, contact_person_user_id = @isb;
UPDATE ismsobjective SET target_date = @d + INTERVAL (40 + id * 35) DAY, status = IF(id = 3, 'delayed', 'in_progress'), responsible_person_user_id = IF(id IN (1, 2, 5), @it, @isb), last_measured_at = @d - INTERVAL 12 DAY;

-- ── Assets ────────────────────────────────────────────────────────────────────────────────────────────
INSERT INTO asset (name, description, asset_type, confidentiality_value, integrity_value, availability_value, data_classification, status, created_at, tenant_id, in_isms_scope, is_dora_relevant, lock_version,
    ai_agent_classification, ai_agent_purpose, ai_agent_provider, ai_agent_oversight_mechanism, ai_agent_data_sources, ai_agent_model_version, ai_agent_capability_scope) VALUES
    ('Fertigungssteuerung MES', 'Steuert und protokolliert die Fertigungslinien 1 bis 4', 'Software', 3, 5, 5, 'confidential', 'active', NOW(), @t, 1, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
    ('CAD-/PLM-System', 'Konstruktionsdaten einschließlich Kundenprojekten mit TISAX-Schutzbedarf', 'Software', 5, 4, 3, 'restricted', 'active', NOW(), @t, 1, 0, 0, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
    ('Service-Assistent Kundenportal', 'Beantwortet Standardfragen zu Ersatzteilen und Wartung', 'ai_agent', 3, 3, 2, 'internal', 'active', NOW(), @t, 1, 0, 0, 'limited_risk', 'Erste Antwort auf Serviceanfragen, Übergabe an den Kundenservice bei Unsicherheit', 'Hosted-LLM über Cloud-Vertrag', 'Kundenservice prüft täglich eine Stichprobe von 20 Antworten', 'Handbücher, Ersatzteilkatalog', '2026-10', '["Lesen: Handbücher","Schreiben: Entwurf im Ticket"]'),
    ('Coding-Assistent Entwicklung', 'Unterstützt die Softwareentwicklung der Maschinensteuerung', 'ai_agent', 4, 4, 2, 'confidential', 'active', NOW(), @t, 1, 0, 0, 'minimal_risk', 'Codevorschläge und Testfälle', 'Hosted-LLM über Cloud-Vertrag', 'Jeder Vorschlag geht durch das Code-Review', 'Quellcode ohne Kundenprojekte', '2026-11', '["Lesen: Repository","Schreiben: Merge-Request"]');
UPDATE asset SET owner_user_id = CASE WHEN name LIKE 'CRM%' OR name LIKE 'Kunden%' OR name LIKE 'ERP%' THEN @cfo WHEN name LIKE 'Personal%' THEN @hr ELSE @it END,
    data_classification = COALESCE(data_classification, IF(confidentiality_value >= 4, 'confidential', 'internal')),
    acquisition_value = COALESCE(acquisition_value, 8000 + id * 3100), current_value = COALESCE(current_value, 5000 + id * 1900), created_at = @d - INTERVAL (420 - id * 11) DAY;

-- ── Processes ─────────────────────────────────────────────────────────────────────────────────────────
UPDATE business_process SET name = 'Liquiditätsplanung und Zahlungsverkehr' WHERE name = 'Buchhaltung & Finanzen';
UPDATE business_process SET name = 'Ersatzteil-Shop' WHERE name = 'Online-Shop Betrieb';
UPDATE business_process SET process_owner_user_id = CASE WHEN name LIKE 'Gehalt%' THEN @hrp WHEN name LIKE 'Datenschutz%' THEN @dpo
    WHEN name LIKE 'IT-%' OR name LIKE 'E-Mail%' OR name LIKE 'Backup%' THEN @it ELSE @cfo END;
UPDATE business_process SET financial_impact_per_hour = 26000, financial_impact_per_day = 210000 WHERE name LIKE 'Kundenauftrag%';
UPDATE business_process SET financial_impact_per_hour = 1500, financial_impact_per_day = 12000 WHERE name LIKE 'Ersatzteil%';
UPDATE business_process SET financial_impact_per_hour = 2500, financial_impact_per_day = 20000 WHERE name LIKE 'Liqui%';
INSERT IGNORE INTO business_process_asset (business_process_id, asset_id)
SELECT b.id, a.id FROM business_process b JOIN asset a ON
    (b.name LIKE 'Kundenauftrag%' AND (a.name LIKE 'ERP%' OR a.name LIKE 'CRM%' OR a.name LIKE 'Fertigung%')) OR (b.name LIKE 'E-Mail%' AND a.name LIKE '%Mail%')
    OR (b.name LIKE 'Gehalt%' AND a.name LIKE 'Personal%') OR (b.name LIKE 'Ersatzteil%' AND (a.name LIKE 'Webserver%' OR a.name LIKE 'Datenbank%'))
    OR ((b.name LIKE 'Buchhaltung%' OR b.name LIKE 'Liqui%') AND a.name LIKE 'ERP%') OR (b.name LIKE 'Produktentw%' AND (a.name LIKE 'CAD%' OR a.name LIKE 'Coding%'))
    OR (b.name LIKE 'Backup%' AND a.name LIKE 'Backup%') OR (b.name LIKE 'Kundenservice%' AND (a.name LIKE 'CRM%' OR a.name LIKE 'Service-Ass%')) OR (b.name LIKE 'IT-Support%' AND a.name LIKE 'Active%');

-- ── Risks: owners, reasons, euro values, reviews ──────────────────────────────────────────────────────
UPDATE risk SET risk_owner_id = CASE WHEN title LIKE '%Finanz%' OR title LIKE '%Kundendaten%' OR title LIKE '%Cloud%' THEN @cfo WHEN title LIKE '%Mitarbeiters' THEN @hrp ELSE @it END,
    risk_owner_person_id = NULL, created_at = @d - INTERVAL (400 - id * 24) DAY, updated_at = @d - INTERVAL (id * 5) DAY,
    review_date = @d + INTERVAL (id * 23 - 30) DAY, review_interval_days = 180,
    single_loss_expectancy = ELT(1 + id % 6, 60000, 85000, 240000, 140000, 95000, 35000), annual_rate_of_occurrence = ELT(1 + id % 4, 0.2, 0.5, 0.33, 0.1);
UPDATE risk SET title = 'Ransomware verschlüsselt Fertigungs- und Dateiserver', status = 'in_treatment', threat = 'Erpressungssoftware über Phishing oder verwundbare Dienste', vulnerability = 'Flaches Netz zwischen Büro und Fertigung',
    single_loss_expectancy = 850000, annual_rate_of_occurrence = 0.25, impact_justification = 'Vier Tage Stillstand der Linien 1 bis 4, rund 210.000 € je Tag', likelihood_justification = 'Zwei abgewehrte Versuche in zwölf Monaten',
    asset_id = (SELECT id FROM asset WHERE name LIKE 'Fertigung%') WHERE title = 'Ransomware-Angriff';
UPDATE risk SET status = 'in_treatment', single_loss_expectancy = 120000, annual_rate_of_occurrence = 1.0, threat = 'Gefälschte Anmeldeseiten', vulnerability = 'Webmail noch ohne zweiten Faktor für alle', risk_owner_id = @it WHERE title LIKE 'Phishing%';
UPDATE risk SET risk_owner_id = @cfo, asset_id = (SELECT id FROM asset WHERE name = 'Kundendatenbank'), involves_personal_data = 1 WHERE title = 'Unbefugter Zugriff auf Kundendaten';
UPDATE risk SET formally_accepted = 1, acceptance_approved_by = 'Claudia Brandt', acceptance_approved_by_user_id = @gf, acceptance_approved_at = @d - INTERVAL 120 DAY, acceptance_expiry_date = @d + INTERVAL 245 DAY,
    acceptance_justification = 'Vertretung und Dokumentation sind geregelt. Eine weitere Stelle kostet mehr als der erwartete Schaden.' WHERE status = 'accepted';
UPDATE risk SET review_date = @d + INTERVAL 4 DAY, single_loss_expectancy = 180000, annual_rate_of_occurrence = 0.2, impact_justification = 'Eine umgeleitete Sammelzahlung liegt bei rund 180.000 €',
    likelihood_justification = 'Zwei gefälschte Zahlungsaufforderungen im letzten Jahr, beide erkannt' WHERE title LIKE 'Unbefugter Zugriff auf Finanz%';
INSERT IGNORE INTO business_process_risk (business_process_id, risk_id)
SELECT b.id, r.id FROM business_process b JOIN risk r ON (b.name LIKE 'Kundenauftrag%' AND r.title LIKE 'Ransomware%') OR (b.name LIKE 'Ersatzteil%' AND (r.title LIKE 'DDoS%' OR r.title LIKE 'SQL%'))
    OR (b.name LIKE 'Liqui%' AND r.title LIKE '%Finanz%') OR (b.name LIKE 'Kundenservice%' AND r.title LIKE '%Kundendaten%');

-- ── Controls: status, people, links ───────────────────────────────────────────────────────────────────
UPDATE control SET applicable = 1, implementation_status = CASE WHEN id % 17 = 0 THEN 'planned' WHEN id % 8 = 0 THEN 'in_progress' WHEN id % 5 = 0 THEN 'verified' ELSE 'implemented' END;
UPDATE control SET implementation_percentage = CASE implementation_status WHEN 'planned' THEN 10 WHEN 'in_progress' THEN 40 + (id % 5) * 10 ELSE 100 END,
    last_review_date = @d - INTERVAL (15 + id * 3) DAY, next_review_date = @d + INTERVAL (350 - id * 3) DAY,
    target_date = IF(implementation_status IN ('planned', 'in_progress'), @d + INTERVAL (30 + id) DAY, NULL),
    control_maturity = IF(implementation_status IN ('implemented', 'verified'), 3 + (id % 3 = 0), 2), effectiveness = IF(implementation_status IN ('implemented', 'verified') AND id % 7 <> 0, 'effective', 'not_assessed'),
    last_effectiveness_test = IF(implementation_status = 'verified', @d - INTERVAL (id * 2) DAY, NULL),
    responsible_person_user_id = CASE WHEN control_id LIKE 'A.6%' THEN @hr WHEN control_id = 'A.5.34' THEN @dpo WHEN control_id LIKE 'A.7%' OR control_id LIKE 'A.8%' THEN @it ELSE @isb END;
UPDATE control SET applicable = 0, implementation_status = 'not_started', implementation_percentage = 0, target_date = NULL, effectiveness = 'not_assessed',
    justification = 'Software wird nicht außer Haus entwickelt.' WHERE control_id = 'A.8.30';
UPDATE control SET implementation_status = 'in_progress', implementation_percentage = 70, target_date = @d + INTERVAL 38 DAY, effectiveness = 'not_assessed',
    implementation_notes = 'MFA für Administratoren und VPN aktiv. Webmail folgt bis Ende Januar.' WHERE control_id = 'A.8.5';
UPDATE control SET justification = CONCAT('Behandelt Risiken aus dem Register und Kundenforderungen (TISAX).') WHERE applicable = 1 AND justification IS NULL;
INSERT IGNORE INTO control_risk (control_id, risk_id)
SELECT c.id, r.id FROM control c JOIN risk r ON
    (r.title LIKE 'Ausfall des Datenbank%' AND c.control_id IN ('A.8.13', 'A.8.14', 'A.5.30')) OR (r.title LIKE 'Ransomware%' AND c.control_id IN ('A.8.7', 'A.8.8', 'A.8.13', 'A.8.22', 'A.6.3'))
    OR (r.title LIKE 'Datenverlust%' AND c.control_id IN ('A.8.13', 'A.8.10')) OR (r.title LIKE 'Unbefugter%' AND c.control_id IN ('A.5.15', 'A.5.18', 'A.8.2', 'A.8.3', 'A.8.5'))
    OR (r.title LIKE 'DDoS%' AND c.control_id IN ('A.8.20', 'A.8.21')) OR (r.title LIKE 'Phishing%' AND c.control_id IN ('A.6.3', 'A.6.8', 'A.8.5', 'A.8.7', 'A.8.23'))
    OR (r.title LIKE 'Stromausfall%' AND c.control_id IN ('A.7.11', 'A.7.5')) OR (r.title LIKE 'Datenpanne%' AND c.control_id IN ('A.5.19', 'A.5.20', 'A.5.22', 'A.5.23'))
    OR (r.title LIKE 'SQL%' AND c.control_id IN ('A.8.25', 'A.8.26', 'A.8.28', 'A.8.29')) OR (r.title LIKE '%Mitarbeiters' AND c.control_id IN ('A.5.2', 'A.5.37'));
INSERT IGNORE INTO control_asset (control_id, asset_id) SELECT DISTINCT cr.control_id, r.asset_id FROM control_risk cr JOIN risk r ON r.id = cr.risk_id WHERE r.asset_id IS NOT NULL;
INSERT IGNORE INTO control_asset (control_id, asset_id) SELECT c.id, a.id FROM control c JOIN asset a ON a.name LIKE 'Mailserver%' WHERE c.control_id = 'A.8.5';
INSERT INTO risk_treatment_plan (title, description, status, priority, start_date, target_completion_date, budget, completion_percentage, implementation_notes, created_at, tenant_id, risk_id, responsible_person_id, lock_version)
SELECT 'Netz zwischen Büro und Fertigung trennen', 'Firewall-Zonen für die Linien 1 bis 4, Fernwartung nur über Sprungserver.', 'in_progress', 'critical', @d - INTERVAL 75 DAY, @d + INTERVAL 62 DAY, 48000, 60, 'Linien 1 und 2 umgestellt. Für die Linien 3 und 4 fehlen die Firewalls, Bestellung nach Freigabe des Budgets.', NOW(), @t, id, @it, 0 FROM risk WHERE title LIKE 'Ransomware verschl%'
UNION ALL SELECT 'Zweiter Faktor für alle Postfächer', 'MFA für Webmail, danach Abschaltung der alten Protokolle.', 'in_progress', 'high', @d - INTERVAL 40 DAY, @d + INTERVAL 38 DAY, 9000, 45, 'Pilot in der IT abgeschlossen.', NOW(), @t, id, @it, 0 FROM risk WHERE title LIKE 'Phishing%'
UNION ALL SELECT 'Berechtigungen im ERP neu schneiden', 'Trennung von Bestellung, Freigabe und Zahlung.', 'planned', 'medium', @d + INTERVAL 14 DAY, @d + INTERVAL 120 DAY, 15000, 0, NULL, NOW(), @t, id, @cfo, 0 FROM risk WHERE title LIKE '%Finanzdaten'
UNION ALL SELECT 'Halbjährlicher Restore-Test', 'Wiederherstellung der Kundendatenbank unter Zeitmessung.', 'completed', 'high', @d - INTERVAL 200 DAY, @d - INTERVAL 90 DAY, 4000, 100, 'Wiederherstellung in 3 Stunden 10 Minuten.', NOW(), @t, id, @it, 0 FROM risk WHERE title LIKE 'Datenverlust%';

-- ── Incidents: six closed ones over the year, one since yesterday ─────────────────────────────────────
UPDATE incident SET status = 'closed', detected_at = TIMESTAMP(@d - INTERVAL (24 + id * 31) DAY, '08:40:00'), occurred_at = TIMESTAMP(@d - INTERVAL (24 + id * 31) DAY, '07:55:00'),
    resolved_at = TIMESTAMP(@d - INTERVAL (21 + id * 31) DAY, '16:00:00'), closed_at = TIMESTAMP(@d - INTERVAL (14 + id * 31) DAY, '10:00:00'), reported_by_user_id = @it, responsible_person_id = @isb WHERE tenant_id = @t;
UPDATE incident SET title = 'Phishing: Zugangsdaten aus dem Vertrieb abgegriffen', status = 'in_investigation', severity = 'high', detected_at = TIMESTAMP(@d - INTERVAL 1 DAY, '14:20:00'), occurred_at = TIMESTAMP(@d - INTERVAL 1 DAY, '11:05:00'),
    description = 'Eine Mitarbeiterin im Vertrieb hat ihre Zugangsdaten auf einer nachgebauten Anmeldeseite eingegeben. Über das Postfach waren Kundenkontakte erreichbar.',
    immediate_actions = 'Konto gesperrt, Sitzungen beendet, Passwort zurückgesetzt. Absender und Zielseite blockiert.', root_cause = NULL, lessons_learned = NULL, corrective_actions = NULL, preventive_actions = NULL,
    resolved_at = NULL, closed_at = NULL, data_breach_occurred = 1, notification_required = 1, affected_users_count = 1, estimated_financial_impact = 12000, nis2_suspected_malicious = 1, reported_by_user_id = @it, responsible_person_id = @isb,
    early_warning_reported_at = NULL, detailed_notification_reported_at = NULL, final_report_submitted_at = NULL
WHERE id = (SELECT MIN(id) FROM (SELECT id FROM incident WHERE title LIKE 'Phishing%') x);
SET @inc = (SELECT id FROM incident WHERE title LIKE 'Phishing: Zugang%');
UPDATE incident SET incident_number = CONCAT('INC-', YEAR(detected_at), '-', LPAD(120 - DATEDIFF(@d, detected_at) DIV 3, 3, '0'));
INSERT IGNORE INTO incident_asset (incident_id, asset_id) SELECT @inc, id FROM asset WHERE name LIKE '%Mail%' OR name LIKE 'CRM%';
INSERT INTO risk_incident_link (tenant_id, risk_id, incident_id, link_type, linked_at, linked_by_id, lock_version) SELECT @t, id, @inc, 'materialized', NOW(), @isb, 0 FROM risk WHERE title LIKE 'Phishing%';
DELETE FROM workflow_instances WHERE entity_type = 'Incident' AND entity_id <> @inc;
UPDATE workflow_instances SET started_at = TIMESTAMP(@d - INTERVAL 1 DAY, '14:30:00') WHERE entity_type = 'Incident' AND entity_id = @inc;

-- ── Privacy ───────────────────────────────────────────────────────────────────────────────────────────
UPDATE data_breach SET detected_at = TIMESTAMP(@d - INTERVAL (40 + id * 45) DAY, '09:15:00'), status = 'closed', data_protection_officer_id = @dpo, created_by_id = @dpo;
UPDATE data_breach SET supervisory_authority_notified_at = IF(supervisory_authority_notified_at IS NULL, NULL, detected_at + INTERVAL 2 DAY), data_subjects_notified_at = IF(data_subjects_notified_at IS NULL, NULL, detected_at + INTERVAL 5 DAY);
UPDATE data_breach SET title = 'Zugriff auf ein Vertriebspostfach nach Phishing', status = 'under_assessment', detected_at = TIMESTAMP(@d - INTERVAL 1 DAY, '14:20:00'), supervisory_authority_notified_at = NULL, data_subjects_notified_at = NULL,
    affected_data_subjects = 310, data_categories = '["contact_information"]', data_subject_categories = '["customers"]', requires_authority_notification = 1 WHERE incident_id = @inc;
UPDATE data_breach SET reference_number = CONCAT('DS-', YEAR(detected_at), '-', LPAD(20 - DATEDIFF(@d, detected_at) DIV 30, 3, '0'));
DELETE FROM sla_deadline_monitor WHERE entity_id <> (SELECT id FROM data_breach WHERE incident_id = @inc);
UPDATE sla_deadline_monitor SET triggered_at = TIMESTAMP(@d - INTERVAL 1 DAY, '14:20:00'), deadline_at = TIMESTAMP(@d + INTERVAL 2 DAY, '14:20:00'), status = 'active', satisfied_at = NULL;
UPDATE data_subject_request SET received_at = @d - INTERVAL (30 + id * 28) DAY, deadline_at = @d - INTERVAL (id * 28) DAY, completed_at = @d - INTERVAL (12 + id * 28) DAY, status = 'completed', identity_verified_at = @d - INTERVAL (29 + id * 28) DAY, extended_deadline_at = NULL, assigned_to_id = @dpo;
UPDATE data_subject_request SET received_at = TIMESTAMP(@d - INTERVAL 19 DAY, '10:30:00'), deadline_at = TIMESTAMP(@d + INTERVAL 11 DAY, '10:30:00'), completed_at = NULL, status = 'in_progress' WHERE request_type = 'portability';
UPDATE data_subject_request SET received_at = TIMESTAMP(@d - INTERVAL 3 DAY, '16:20:00'), deadline_at = TIMESTAMP(@d + INTERVAL 28 DAY, '16:20:00'), completed_at = NULL, status = 'received', identity_verified = 0, identity_verified_at = NULL, extension_reason = NULL WHERE request_type = 'access' AND data_subject_name LIKE 'Andreas%';
UPDATE processing_activity SET last_review_date = @d - INTERVAL (30 + id * 25) DAY, next_review_date = @d + INTERVAL (335 - id * 25) DAY, dpia_date = IF(dpia_date IS NULL, NULL, @d - INTERVAL 200 DAY), data_protection_officer_id = @dpo;
DELETE FROM data_protection_impact_assessment WHERE title LIKE 'DPIA: %' AND title NOT LIKE '%Video%';
UPDATE data_protection_impact_assessment SET title = 'DSFA: Videoüberwachung Betriebsgelände' WHERE title LIKE '%Video%';
UPDATE data_protection_impact_assessment SET data_protection_officer_id = @dpo, last_review_date = @d - INTERVAL 40 DAY, next_review_date = @d + INTERVAL 325 DAY, dpo_consultation_date = @d - INTERVAL 45 DAY;
UPDATE consent SET granted_at = @d - INTERVAL (60 + id * 40) DAY, documented_at = @d - INTERVAL (60 + id * 40) DAY, verified_at = IF(verified_at IS NULL, NULL, @d - INTERVAL (58 + id * 40) DAY), revoked_at = IF(revoked_at IS NULL, NULL, @d - INTERVAL 33 DAY), expires_at = IF(expires_at IS NULL, NULL, @d + INTERVAL (500 + id * 60) DAY);
-- The sample data marks consents as verified without naming who did it.
UPDATE consent SET verified_by_id = @dpo WHERE is_verified_by_dpo = 1;

-- ── Audits, findings, corrective actions ──────────────────────────────────────────────────────────────
UPDATE internal_audit SET planned_date = @d + INTERVAL CASE RIGHT(audit_number, 1) WHEN 1 THEN -310 WHEN 2 THEN -215 WHEN 3 THEN -120 WHEN 4 THEN -45 WHEN 5 THEN 33 ELSE 82 END DAY, lead_auditor_user_id = @cm;
UPDATE internal_audit SET title = 'Zugriffsrechte und Lieferantenzugänge (ISO 27001 A.5, A.8)' WHERE audit_number LIKE '%4';
UPDATE internal_audit SET status = IF(planned_date < @d, 'closed', 'planned'), actual_date = IF(planned_date < @d, planned_date + INTERVAL 2 DAY, NULL), report_date = IF(planned_date < @d, planned_date + INTERVAL 14 DAY, NULL),
    reported_at = IF(planned_date < @d, planned_date + INTERVAL 14 DAY, NULL), reported_by_id = IF(planned_date < @d, @cm, NULL), approved_at = IF(planned_date < @d, planned_date + INTERVAL 18 DAY, NULL), approved_by_id = IF(planned_date < @d, @ciso, NULL);
UPDATE internal_audit SET status = 'reported', approved_at = NULL, approved_by_id = NULL WHERE audit_number LIKE '%4';
UPDATE internal_audit SET audit_number = CONCAT('IA-', YEAR(planned_date), '-', RIGHT(audit_number, 3));
SET @ia = (SELECT id FROM internal_audit WHERE title LIKE 'Zugriffsrechte%');
INSERT INTO internal_audit (audit_number, title, scope, scope_type, planned_date, status, created_at, tenant_id, lead_auditor_user_id, lock_version) VALUES
    (CONCAT('EA-', YEAR(@d + INTERVAL 19 DAY), '-001'), 'Überwachungsaudit ISO 27001 durch die Zertifizierungsstelle', 'Gesamtes ISMS, Schwerpunkt Zugriffssteuerung, Lieferanten und Vorfallbehandlung', 'full_isms', @d + INTERVAL 19 DAY, 'planned', NOW(), @t, @aud, 0);
INSERT INTO audit_findings (tenant_id, audit_id, related_control_id, reported_by_id, assigned_to_id, finding_number, title, description, type, severity, status, clause_reference, evidence, due_date, created_at, closed_at, source, nonconformity_details, nc_root_cause_summary, lock_version)
SELECT @t, @ia, (SELECT id FROM control WHERE control_id = v.c), @cm, v.a, v.n, v.t, v.x, v.ty, v.s, v.st, v.c, v.e, @d + INTERVAL v.due DAY, @d - INTERVAL 31 DAY, IF(v.st = 'closed', @d - INTERVAL 6 DAY, NULL), 'internal_audit', IF(v.nc IS NULL, NULL, JSON_OBJECT('requirement', v.nc)), v.rc, 0 FROM (
    SELECT 'A.5.18' c, @it a, 'F-01' n, 'Konten ausgeschiedener Mitarbeitender noch aktiv' t, 'Zwei von 25 geprüften Konten waren 19 und 34 Tage nach dem Austritt noch aktiv.' x, 'minor_nc' ty, 'medium' s, 'in_progress' st, 'Austrittsliste HR gegen Active Directory, Stichprobe 25' e, 21 due, 'Vorgabe: Sperrung am letzten Arbeitstag.' nc, 'Austritte kamen per E-Mail statt über das Ticketsystem in die IT.' rc
    UNION ALL SELECT 'A.5.22', @cm, 'F-02', 'Jahresbewertung eines kritischen Lieferanten fehlt', 'Für einen von fünf kritischen Lieferanten lag keine Bewertung der letzten zwölf Monate vor.', 'minor_nc', 'medium', 'open', 'Lieferantenregister, Stichprobe 5', 12, 'Vorgabe: jährliche Bewertung kritischer Lieferanten.', NULL
    UNION ALL SELECT 'A.8.5', @it, 'F-03', 'Webmail ohne zweiten Faktor', 'Anmeldung am Webmail war mit Passwort allein möglich. Die Einführung läuft.', 'observation', 'high', 'in_progress', 'Vorführung am System', 38, NULL, NULL
    UNION ALL SELECT 'A.8.15', @it, 'F-04', 'Protokolle der Fertigungssteuerung zentral sammeln', 'Die Protokolle liegen nur lokal vor. Eine zentrale Sammlung würde die Auswertung bei Vorfällen beschleunigen.', 'opportunity', 'low', 'open', 'Gespräch mit dem Linienverantwortlichen', 90, NULL, NULL
    UNION ALL SELECT 'A.6.3', @hr, 'F-05', 'Schulungsnachweis für zwei Neueinstellungen nachgereicht', 'Nachweise lagen am Audittag nicht vor und wurden binnen einer Woche vorgelegt.', 'observation', 'low', 'closed', 'Teilnahmelisten', -8, NULL, NULL) v;
DELETE FROM corrective_actions WHERE title LIKE 'CAPA f_r Incident%';
UPDATE corrective_actions SET title = REPLACE(REPLACE(title, ' 2024', ''), 'fuer', 'für'), planned_completion_date = @d - INTERVAL (30 + id * 14) DAY, actual_completion_date = @d - INTERVAL (34 + id * 14) DAY, effectiveness_review_date = @d - INTERVAL (id * 9 - 30) DAY, status = 'verified_effective', responsible_person_id = @it;
UPDATE corrective_actions SET status = 'in_progress', actual_completion_date = NULL, planned_completion_date = @d + INTERVAL 45 DAY, effectiveness_review_date = NULL WHERE title LIKE 'Threat-Intel%';
INSERT INTO corrective_actions (tenant_id, finding_id, responsible_person_id, title, description, root_cause_analysis, status, planned_completion_date, created_at, action_type, source_type, lock_version)
SELECT @t, f.id, @it, 'Austritte nur noch über das Ticketsystem', 'HR legt bei jeder Kündigung ein Ticket mit Austrittsdatum an, die Sperrung läuft am letzten Arbeitstag automatisch.', 'Kein festgelegter Meldeweg zwischen HR und IT.', 'in_progress', @d + INTERVAL 21 DAY, @d - INTERVAL 25 DAY, 'corrective', 'audit_finding', 0 FROM audit_findings f WHERE f.finding_number = 'F-01'
UNION ALL SELECT @t, f.id, @cm, 'Bewertung des Hosting-Dienstleisters nachholen', 'Fragebogen versenden, Zertifikat und Bericht prüfen, Ergebnis im Lieferantenregister ablegen.', NULL, 'planned', @d + INTERVAL 12 DAY, @d - INTERVAL 25 DAY, 'corrective', 'audit_finding', 0 FROM audit_findings f WHERE f.finding_number = 'F-02';

-- ── Management review and decisions ───────────────────────────────────────────────────────────────────
UPDATE management_review SET review_date = @d - INTERVAL (370 - id * 90) DAY, status = 'completed', reviewed_by_id = @gf, top_management_attended = 1, next_review_date = @d - INTERVAL (280 - id * 90) DAY;
UPDATE management_review SET title = CONCAT('Managementbewertung ', QUARTER(review_date), '. Quartal ', YEAR(review_date));
-- The review the pictures show. The texts name what the other records of the story hold.
UPDATE management_review SET
    previous_review_actions = 'Schwelle „kritisch“ ab 20 festgelegt und angewendet. Internes Audit zu Zugriffsrechten und Lieferanten durchgeführt.',
    changes_relevant_to_isms = 'NIS-2-Pflichten gelten für die Musterwerk GmbH. TISAX wird von Automobilkunden verlangt.',
    interested_party_needs_changes = 'Kunden fordern einen Nachweis nach TISAX.',
    feedback_from_interested_parties = 'Zwei Kundenfragebögen beantwortet, keine offenen Rückfragen.',
    audit_results = 'Internes Audit Zugriffsrechte und Lieferantenzugänge: fünf Feststellungen, davon zwei geringfügige Nichtkonformitäten.',
    non_conformities_status = 'Konten ausgeschiedener Mitarbeitender und fehlende Jahresbewertung eines Lieferanten: beide mit Verantwortlichen und Frist.',
    corrective_actions_status = 'Austritte laufen künftig nur noch über das Ticketsystem.',
    performance_evaluation = 'Zwei Drittel der 93 Maßnahmen sind umgesetzt.',
    incidents_review = 'Kein meldepflichtiger Vorfall im Berichtszeitraum.',
    risks_review = 'Ransomware in der Fertigung bleibt das teuerste Risiko.',
    objectives_review = 'Informationssicherheitsziele für zwölf Monate gebilligt.',
    opportunities_for_improvement = 'Protokolle der Fertigungssteuerung zentral sammeln.',
    resource_needs = 'Budget für die Netztrennung zwischen Büro und Fertigung.',
    decisions = 'Der CISO legt die Netztrennung als Leitungsentscheidung vor.',
    action_items = 'Entscheidungsvorlage Netztrennung erstellen (CISO). Überwachungsaudit vorbereiten (ISB).',
    summary = 'Das ISMS ist geeignet, angemessen und wirksam. Schwerpunkt bis zum Überwachungsaudit: Zugriffsrechte und Lieferantenbewertung.'
WHERE review_date = (SELECT m FROM (SELECT MAX(review_date) m FROM management_review) x);
UPDATE data_protection_impact_assessment SET reference_number = CONCAT('DPIA-', YEAR(@d), RIGHT(reference_number, 4));
INSERT INTO management_decision (decision_type, title, proposal, status, requested_at, due_date, decided_at, decision_comment, valid_until, created_at, tenant_id, requested_by_id, decided_by_id, lock_version) VALUES
    ('policy', 'Informationssicherheitsleitlinie 3.0', 'Neufassung mit NIS-2-Pflichten der Leitung.', 'approved', @d - INTERVAL 150 DAY, @d - INTERVAL 130 DAY, @d - INTERVAL 138 DAY, 'Freigegeben, bitte in der Betriebsversammlung vorstellen.', @d + INTERVAL 227 DAY, NOW(), @t, @ciso, @gf, 0),
    ('soa', 'Erklärung zur Anwendbarkeit', '92 von 93 Maßnahmen anwendbar, A.8.30 begründet ausgeschlossen.', 'approved', @d - INTERVAL 100 DAY, @d - INTERVAL 88 DAY, @d - INTERVAL 92 DAY, NULL, @d + INTERVAL 273 DAY, NOW(), @t, @isb, @gf, 0),
    ('nis2_measures', 'Risikomanagementmaßnahmen nach NIS-2 Art. 21', 'Maßnahmenpaket für das kommende Jahr: MFA für alle Postfächer, Netztrennung der Fertigung, Lieferantenbewertung.', 'pending', @d - INTERVAL 4 DAY, @d + INTERVAL 10 DAY, NULL, NULL, NULL, NOW(), @t, @ciso, NULL, 0),
    ('resources', 'Budget Netztrennung Fertigung: 48.000 €', 'Senkt den erwarteten Jahresschaden durch Ransomware (212.500 €) deutlich. Umsetzung bis Ende Februar.', 'pending', @d - INTERVAL 2 DAY, @d + INTERVAL 7 DAY, NULL, NULL, NULL, NOW(), @t, @ciso, NULL, 0);

-- ── Documents ─────────────────────────────────────────────────────────────────────────────────────────
UPDATE document SET status = CASE WHEN original_filename LIKE '%Lieferanten%' THEN 'draft' WHEN original_filename LIKE '%REVIEW%' THEN 'in_review' ELSE 'published' END, uploaded_at = @d - INTERVAL (40 + id * 27) DAY, uploaded_by_id = @isb,
    review_interval_months = 12, next_review_date = @d + INTERVAL (325 - id * 27) DAY, version = COALESCE(NULLIF(REGEXP_REPLACE(original_filename, '.*_v([0-9]+\\.[0-9]+).*', '\\1'), original_filename), '1.0'),
    original_filename = REPLACE(REPLACE(original_filename, '_REVIEW', ''), '_DRAFT', ''), requires_acknowledgement = category = 'policy' AND original_filename LIKE 'ISMS%';
UPDATE document SET owner_person_id = (SELECT id FROM person WHERE email = 's.wagner@example.com');
INSERT IGNORE INTO control_evidence (control_id, document_id)
SELECT c.id, d.id FROM control c JOIN document d ON (d.original_filename LIKE 'ISMS%' AND c.control_id IN ('A.5.1', 'A.5.2', 'A.5.4')) OR (d.original_filename LIKE '%Zugang%' AND c.control_id IN ('A.5.15', 'A.5.16', 'A.5.17', 'A.5.18', 'A.8.2', 'A.8.3'))
    OR (d.original_filename LIKE '%Krypto%' AND c.control_id = 'A.8.24') OR (d.original_filename LIKE '%Incident%' AND c.control_id IN ('A.5.24', 'A.5.25', 'A.5.26', 'A.5.27')) OR (d.original_filename LIKE '%Clean%' AND c.control_id = 'A.7.7')
    OR (d.original_filename LIKE '%Backup%' AND c.control_id = 'A.8.13') OR (d.original_filename LIKE '%Awareness%' AND c.control_id = 'A.6.3') OR (d.original_filename LIKE '%Risiko%' AND c.control_id = 'A.5.7');
INSERT INTO policy_acknowledgement (tenant_id, document_id, user_id, acknowledged_at, acknowledgement_method, document_version, status, requested_at)
SELECT @t, d.id, u.id, IF(u.id IN (@jun, @hrp), NULL, @d - INTERVAL (90 + u.id) DAY), IF(u.id IN (@jun, @hrp), NULL, 'click'), LEFT(COALESCE(d.sha256_hash, DATE_FORMAT(d.uploaded_at, '%Y%m%d%H%i%s')), 16), IF(u.id IN (@jun, @hrp), 'pending', 'acknowledged'), @d - INTERVAL 130 DAY
FROM document d JOIN users u ON u.email LIKE '%@example.com' AND u.id <> @aud WHERE d.original_filename LIKE 'ISMS%';

-- ── Suppliers ─────────────────────────────────────────────────────────────────────────────────────────
UPDATE supplier SET last_security_assessment = @d - INTERVAL (60 + id * 24) DAY, next_assessment_date = @d + INTERVAL (305 - id * 24) DAY, contract_start_date = @d - INTERVAL (700 + id * 90) DAY, contract_end_date = @d + INTERVAL (90 + id * 70) DAY,
    dpa_signed_date = IF(dpa_signed_date IS NULL, NULL, @d - INTERVAL (700 + id * 90) DAY), bcm_assessment_date = @d - INTERVAL (60 + id * 24) DAY, last_dora_audit_date = NULL, contact_person_user_id = IF(id % 3 = 0, @cfo, @it);
UPDATE supplier SET last_security_assessment = @d - INTERVAL 392 DAY, next_assessment_date = @d - INTERVAL 27 DAY, contact_person_user_id = @cm WHERE name LIKE 'Equinix%';
UPDATE supplier SET name = 'Mainkontor Rechenzentren GmbH', email = 'info@example.com' WHERE name LIKE 'Equinix%';

-- ── Awareness ─────────────────────────────────────────────────────────────────────────────────────────
UPDATE training SET title = REGEXP_REPLACE(title, ' Q1/2025', ''), scheduled_date = @d + INTERVAL (id * 42 - 310) DAY, status = IF(id * 42 - 310 < 0, 'completed', 'planned'), completion_date = IF(id * 42 - 310 < 0, scheduled_date, NULL), trainer_user_id = @isb, recurrence_months = 12;
DELETE FROM training_participation;
INSERT INTO training_participation (tenant_id, training_id, user_id, status, assigned_at, completed_at, assignment_source, score)
SELECT @t, t.id, u.id, IF(t.status = 'completed' AND (t.id + u.id) % 9 <> 0, 'completed', 'pending'), t.scheduled_date - INTERVAL 30 DAY, IF(t.status = 'completed' AND (t.id + u.id) % 9 <> 0, t.scheduled_date, NULL), 'role', NULL
FROM training t JOIN users u ON u.email LIKE '%@example.com' AND u.id <> @aud WHERE t.title NOT LIKE '%HR%' AND t.title NOT LIKE 'F_hrung%' AND t.title NOT LIKE 'Sicheres%';

-- ── Continuity ────────────────────────────────────────────────────────────────────────────────────────
UPDATE business_continuity_plan SET last_tested = @d - INTERVAL (50 + id * 45) DAY, next_test_date = @d + INTERVAL (315 - id * 45) DAY, last_review_date = @d - INTERVAL (30 + id * 40) DAY, next_review_date = @d + INTERVAL (335 - id * 40) DAY, plan_owner_user_id = @it;
UPDATE bc_exercise SET name = REGEXP_REPLACE(name, ' 202[56]-Q[1-4]', ''), exercise_date = IF(status = 'planned', @d + INTERVAL 49 DAY, @d - INTERVAL (15 + id * 52) DAY), report_date = IF(status = 'planned', NULL, exercise_date + INTERVAL 14 DAY), exercise_leader_user_id = @it;
UPDATE crisis_teams SET last_activated_at = IF(last_activated_at IS NULL, NULL, @d - INTERVAL 230 DAY), last_training_at = @d - INTERVAL 67 DAY, next_training_at = @d + INTERVAL 115 DAY, team_leader_id = @it, deputy_leader_id = @isb;
UPDATE recurring_duty SET owner_id = @isb, last_done_at = @d - INTERVAL (id * 19) DAY, last_done_by_id = @isb, next_due_at = @d - INTERVAL (id * 19) DAY + INTERVAL interval_months MONTH;

-- ── Vulnerabilities, patches, changes ─────────────────────────────────────────────────────────────────
UPDATE vulnerabilities SET discovered_date = @d - INTERVAL (12 + id * 14) DAY, published_date = @d - INTERVAL (13 + id * 14) DAY, remediation_deadline = @d - INTERVAL (id * 14 - 18) DAY, remediated_date = @d - INTERVAL (5 + id * 14) DAY, status = 'remediated', responsible_person_user_id = @it;
UPDATE vulnerabilities SET status = 'in_progress', remediated_date = NULL, discovered_date = @d - INTERVAL 6 DAY, published_date = @d - INTERVAL 7 DAY, remediation_deadline = @d + INTERVAL 8 DAY WHERE cve_id = 'CVE-2024-21413';
UPDATE patches SET release_date = @d - INTERVAL (10 + id * 14) DAY, deployment_deadline = @d - INTERVAL (id * 14 - 20) DAY, deployed_date = IF(status = 'deployed', @d - INTERVAL (4 + id * 14) DAY, NULL), responsible_person_user_id = @it;
UPDATE patches SET status = 'deployed', deployed_date = @d - INTERVAL (4 + id * 14) DAY WHERE deployment_deadline < @d;
UPDATE change_request SET requested_date = @d - INTERVAL (90 - id * 11) DAY, planned_implementation_date = @d + INTERVAL (id * 12 - 8) DAY, approved_date = IF(approved_date IS NULL, NULL, @d - INTERVAL (80 - id * 11) DAY), title = REPLACE(title, 'fuer', 'für');
UPDATE change_request SET planned_implementation_date = @d - INTERVAL (20 + id) DAY, actual_implementation_date = @d - INTERVAL (20 + id) DAY, verified_date = @d - INTERVAL 15 DAY, status = 'closed', closed_date = @d - INTERVAL 14 DAY WHERE status = 'implemented';
UPDATE change_request SET change_number = CONCAT('CR-', YEAR(requested_date), '-', RIGHT(change_number, 3));

-- ── Mapping catalogue: reviewed, some still open ──────────────────────────────────────────────────────
UPDATE compliance_mapping SET lifecycle_state = IF(id % 13 = 0, 'review', 'published'), review_status = IF(id % 13 = 0, 'unreviewed', 'approved'), requires_review = id % 13 = 0, reviewed_by = IF(id % 13 = 0, NULL, 'Nina Albrecht'), reviewed_at = IF(id % 13 = 0, NULL, @d - INTERVAL 60 DAY);

-- ── Frameworks in use: one row each, app:compliance:refresh-fulfillments derives the rest ─────────────
INSERT INTO compliance_requirement_fulfillment (applicable, fulfillment_percentage, status, created_at, tenant_id, requirement_id, responsible_person_id)
SELECT 1, 0, 'not_started', NOW(), @t, MIN(r.id), @cm FROM compliance_requirement r JOIN compliance_framework f ON f.id = r.framework_id WHERE f.code IN ('NIS2', 'GDPR', 'TISAX', 'ISO-22301') GROUP BY f.id;

-- ── What would otherwise fill everybody's list ────────────────────────────────────────────────────────
UPDATE risk SET residual_probability = LEAST(residual_probability, probability), residual_impact = LEAST(residual_impact, impact);
UPDATE data_breach SET supervisory_authority_notified_at = detected_at + INTERVAL 2 DAY WHERE status = 'closed' AND requires_authority_notification = 1 AND supervisory_authority_notified_at IS NULL;
UPDATE data_breach SET data_subjects_notified_at = detected_at + INTERVAL 5 DAY WHERE status = 'closed' AND requires_subject_notification = 1 AND data_subjects_notified_at IS NULL;
UPDATE training_participation p JOIN training t ON t.id = p.training_id SET p.status = 'completed', p.completed_at = t.scheduled_date, p.assigned_at = t.scheduled_date - INTERVAL 30 DAY WHERE t.status = 'completed';
UPDATE users SET completed_tours = '["junior","cm","ciso","isb","risk_owner","auditor","dpo","board","mris"]' WHERE id <> @jun;
UPDATE system_settings SET value = '[]' WHERE setting_key = 'mfa_required_roles';

-- ── Jonas Keller, quality management, second week in the ISMS: his part of the work ───────────────────────────────────────────────────
INSERT INTO training (title, description, training_type, scheduled_date, duration_minutes, status, created_at, tenant_id, trainer_user_id, mandatory, lock_version)
SELECT 'Einstieg ins ISMS für neue Mitarbeitende', 'Richtlinien, Meldewege, Umgang mit Kundendaten.', training_type, @d + INTERVAL 6 DAY, 60, 'planned', NOW(), @t, @isb, 1, 0 FROM training WHERE title LIKE 'Security-Awareness%';
INSERT INTO training_participation (tenant_id, training_id, user_id, status, assigned_at, assignment_source)
SELECT @t, id, @jun, 'pending', @d - INTERVAL 8 DAY, 'role' FROM training WHERE title LIKE 'Einstieg ins ISMS%';
UPDATE corrective_actions SET responsible_person_id = @jun WHERE title LIKE 'Austritte nur noch%';
UPDATE control SET responsible_person_user_id = @jun, implementation_status = 'in_progress', implementation_percentage = 60, target_date = @d + INTERVAL 25 DAY, effectiveness = 'not_assessed',
    implementation_notes = 'Arbeitsanweisungen aus dem QM-Handbuch übernommen. Es fehlen: Austritt von Mitarbeitenden, Rücksicherung, Wechsel der Rufbereitschaft.' WHERE control_id = 'A.5.37';

-- The running incident is always 20 hours old, so its 24-hour early warning is still open in the pictures.
SET @seen = FROM_UNIXTIME(UNIX_TIMESTAMP(NOW() - INTERVAL 20 HOUR) DIV 600 * 600);
UPDATE incident SET detected_at = @seen, occurred_at = @seen - INTERVAL 3 HOUR WHERE id = @inc;
UPDATE data_breach SET detected_at = @seen WHERE incident_id = @inc;
UPDATE sla_deadline_monitor SET triggered_at = @seen, deadline_at = @seen + INTERVAL 72 HOUR;
UPDATE workflow_instances SET started_at = @seen + INTERVAL 10 MINUTE WHERE entity_type = 'Incident' AND entity_id = @inc;
UPDATE data_breach SET likely_consequences = COALESCE(NULLIF(likely_consequences, ''), 'Geringe Folgen, Zugriff nur aus dem internen Netz.'), measures_taken = COALESCE(NULLIF(measures_taken, ''), 'Freigabe korrigiert, Berechtigungen geprüft.'),
    breach_nature = COALESCE(NULLIF(breach_nature, ''), 'Vertraulichkeit'), title = REPLACE(REPLACE(REPLACE(title, 'Data Breach: ', ''), 'Empfaenger', 'Empfänger'), 'waehrend', 'während') WHERE status = 'closed';
UPDATE data_protection_impact_assessment SET title = REPLACE(title, 'KI-gestuetztes', 'KI-gestütztes');
-- The sample files use states the lifecycle does not know.
UPDATE vulnerabilities SET status = IF(remediated_date IS NULL, 'in_remediation', 'closed');
UPDATE change_request SET status = 'under_review' WHERE status = 'in_review';
UPDATE internal_audit SET planned_date = @d + INTERVAL 12 DAY WHERE audit_number LIKE 'EA-%';
INSERT INTO management_decision (decision_type, title, proposal, status, requested_at, due_date, decided_at, valid_until, created_at, tenant_id, requested_by_id, decided_by_id, lock_version) VALUES
    ('objectives', 'Informationssicherheitsziele für zwölf Monate', 'Sechs Ziele mit Messgröße, Zieltermin und Verantwortlichen.', 'approved', @d - INTERVAL 100 DAY, @d - INTERVAL 88 DAY, @d - INTERVAL 92 DAY, @d + INTERVAL 273 DAY, NOW(), @t, @isb, @gf, 0);
INSERT INTO notification_channel (tenant_id, name, type, config, is_active, verified_at, created_at, updated_at, lock_version) VALUES (@t, 'Sicherheitsteam (E-Mail)', 'email', '{"recipients":["isb@musterwerk.example.com"]}', 1, NOW(), NOW(), NOW(), 0);
-- Critical assets have a risk.
UPDATE risk SET asset_id = (SELECT id FROM asset WHERE name LIKE 'Active Directory%') WHERE title LIKE 'Phishing%';
INSERT INTO risk (title, description, category, probability, impact, residual_probability, residual_impact, treatment_strategy, status, review_date, review_interval_days, created_at, tenant_id, asset_id, risk_owner_id, single_loss_expectancy, annual_rate_of_occurrence,
    involves_personal_data, involves_special_category_data, requires_dpia, formally_accepted, critical_or_important_function, ict_third_party_concentration, tlpt_scope, regulatory_reporting_required, board_escalation_required, lessons_learned_documented, lock_version)
SELECT v.t, v.x, v.c, v.p, v.i, v.rp, v.ri, 'mitigate', v.s, @d + INTERVAL 95 DAY, 180, @d - INTERVAL 160 DAY, @t, (SELECT MIN(id) FROM asset WHERE name LIKE v.a), v.o, v.e, v.f, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0 FROM (
    SELECT 'Abfluss von Konstruktionsdaten' t, 'Kundenprojekte mit TISAX-Schutzbedarf gelangen an Wettbewerber.' x, 'confidentiality' c, 2 p, 5 i, 1 rp, 4 ri, 'in_treatment' s, 'CAD%' a, @it o, 320000 e, 0.1 f
    UNION ALL SELECT 'Einsicht Unbefugter in Personalakten', 'Zu weite Rechte in der Personalakte.', 'confidentiality', 2, 4, 1, 3, 'mitigated', 'Personalakten%', @hrp, 45000, 0.2
    UNION ALL SELECT 'Ausfall des ERP-Systems', 'Keine Auftragserfassung und kein Versand.', 'availability', 2, 5, 1, 4, 'mitigated', 'ERP%', @cfo, 160000, 0.2
    UNION ALL SELECT 'Fehlkonfiguration der Firewall', 'Eine falsche Regel öffnet interne Dienste.', 'security', 2, 4, 1, 3, 'mitigated', 'Firewall%', @it, 70000, 0.2
    UNION ALL SELECT 'Verschlüsselte Sicherungen nach einem Angriff', 'Angreifer erreichen auch die Sicherungskopien.', 'availability', 2, 5, 1, 4, 'in_treatment', 'Backup%', @it, 400000, 0.05) v;
UPDATE internal_audit SET scope = 'Vergabe, Änderung und Entzug von Zugriffsrechten, Zugänge externer Dienstleister, Anmeldung an Systemen mit Kundendaten.' WHERE id = @ia;
UPDATE training SET delivery_method = 'in_person' WHERE delivery_method IS NULL;
UPDATE users SET first_name = 'System', last_name = 'Verwaltung' WHERE email = 'screenshots@local.test';
UPDATE users SET last_login_at = NOW() - INTERVAL (id * 7) HOUR;
UPDATE data_subject_request SET description = 'Frau Fischer möchte ihre Daten nach Art. 20 DSGVO in einem gängigen, maschinenlesbaren Format erhalten: Profil, Bestellungen und Adressen aus dem Ersatzteil-Shop.' WHERE request_type = 'portability';
-- The plan to separate the networks stands at 60 %, so the control does too.
UPDATE control SET implementation_status = 'in_progress', implementation_percentage = 60, target_date = @d + INTERVAL 62 DAY, implementation_notes = 'Büro und Gäste sind getrennt. Die Fertigung folgt mit dem Budget der Leitung.' WHERE control_id = 'A.8.22' AND tenant_id = @t;
INSERT IGNORE INTO vulnerability_asset (vulnerability_id, asset_id) SELECT v.id, a.id FROM vulnerabilities v JOIN asset a ON a.name LIKE 'Mitarbeiter-Laptop%' WHERE v.cve_id = 'CVE-2024-21413';
-- Left 34 days ago, account still open: the second account of finding F-01, for the administration walkthrough.
INSERT INTO users (email, roles, password, first_name, last_name, is_active, is_verified, auth_provider, created_at,
    department, job_title, language, timezone, tenant_id, skip_welcome_page, alva_companion_enabled, reminder_digest_enabled, lock_version, last_login_at)
VALUES ('d.pohl@example.com', '["ROLE_USER"]', @pw, 'Dirk', 'Pohl', 1, 1, 'local', @d - INTERVAL 380 DAY, 'Einkauf', 'Einkäufer', 'de', 'Europe/Berlin', @t, 1, 0, 0, 0, @d - INTERVAL 69 DAY);

-- ── Crypto inventory: what the move to quantum-safe methods has to cover (IT lead walkthrough) ─────────
INSERT INTO isms_register_entry (tenant_id, owner_user_id, register_type, title, description, category, rating, reference, effective_from, next_review_date, origin, created_at, lock_version)
SELECT @t, @it, 'crypto_object', v.title, v.description, v.category, v.rating, v.reference, @d - INTERVAL v.age DAY, @d + INTERVAL 170 DAY, NULL, @d - INTERVAL 40 DAY, 0 FROM (
    SELECT 'Fernzugriff auf das CAD-/PLM-System' AS title, 'Zugang für Konstruktion und Kunden. Der Hersteller nennt den Zeitplan für hybride Verfahren im Frühjahr.' AS description, 'protocol' AS category, NULL AS rating, 'TLS 1.3, X25519, ECDSA P-256' AS reference, 900 AS age
    UNION ALL SELECT 'VPN für die Fernwartung der Anlagen', 'Zugang der Wartungsfirmen zu den Fertigungslinien.', 'protocol', 3, 'IPsec IKEv2, ECDH P-256', 1400
    UNION ALL SELECT 'Signatur der Steuerungssoftware', 'Maschinen prüfen damit, ob ein Update von uns kommt.', 'key', 3, 'ECDSA P-256', 1100
    UNION ALL SELECT 'Ersatzteil-Shop', 'Der Hoster hat den hybriden Schlüsselaustausch im Herbst eingeschaltet.', 'protocol', NULL, 'TLS 1.3, X25519MLKEM768', 700
    UNION ALL SELECT 'Datensicherung', 'Verschlüsselte Sicherung am zweiten Standort.', 'storage', NULL, 'AES-256-GCM', 1600
    UNION ALL SELECT 'E-Mail-Gateway', 'Auskunft beim Anbieter angefragt.', 'protocol', NULL, 'TLS 1.2', 1300
) v;
INSERT INTO isms_register_link (entry_id, field, ref_id)
SELECT e.id, 'asset', a.id FROM isms_register_entry e JOIN asset a ON a.tenant_id = @t AND a.name = 'CAD-/PLM-System' WHERE e.tenant_id = @t AND e.title = 'Fernzugriff auf das CAD-/PLM-System';
