-- Requirements no rule derives (no control, mapping or record behind them) were assessed by hand.
-- Runs after app:compliance:refresh-fulfillments, which writes everything that can be derived.
SET @t = (SELECT id FROM tenant WHERE code = 'demo');
SET @it = (SELECT id FROM users WHERE email = 't.becker@example.com');
SET @cm = (SELECT id FROM users WHERE email = 'n.albrecht@example.com');
INSERT IGNORE INTO compliance_requirement_fulfillment (applicable, fulfillment_percentage, status, created_at, tenant_id, requirement_id, responsible_person_id)
SELECT 1, IF(r.id % 4 = 0, 60, 100), IF(r.id % 4 = 0, 'in_progress', 'implemented'), NOW(), @t, r.id, @it
FROM compliance_requirement r JOIN compliance_framework f ON f.id = r.framework_id WHERE f.code = 'ISO-22301'
ON DUPLICATE KEY UPDATE fulfillment_percentage = VALUES(fulfillment_percentage), status = VALUES(status);
INSERT IGNORE INTO compliance_requirement_fulfillment (applicable, fulfillment_percentage, status, created_at, tenant_id, requirement_id, responsible_person_id)
SELECT 1, IF(f.code = 'TISAX', IF(r.id % 3 = 0, 100, 20 + (r.id % 6) * 15), IF(r.id % 6 = 0, 70, 100)), 'in_progress', NOW(), @t, r.id, @cm
FROM compliance_requirement r JOIN compliance_framework f ON f.id = r.framework_id WHERE f.code IN ('NIS2', 'GDPR', 'TISAX', 'ISO27001')
    AND NOT EXISTS (SELECT 1 FROM compliance_requirement_fulfillment x WHERE x.requirement_id = r.id AND x.tenant_id = @t);
