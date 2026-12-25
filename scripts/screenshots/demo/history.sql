-- Twelve months of key figures behind today's snapshot, so trends have something to show.
SET @d = CURDATE();
SET @t = (SELECT id FROM tenant WHERE code = 'demo');
INSERT IGNORE INTO kpi_snapshot (tenant_id, snapshot_date, kpi_data, created_at)
SELECT k.tenant_id, @d - INTERVAL m.n MONTH, JSON_SET(k.kpi_data,
    '$.control_compliance', GREATEST(0, JSON_VALUE(k.kpi_data, '$.control_compliance') - m.n * 3),
    '$.average_compliance', GREATEST(0, JSON_VALUE(k.kpi_data, '$.average_compliance') - m.n * 2.5),
    '$.high_risks', JSON_VALUE(k.kpi_data, '$.high_risks') + (m.n + 1) DIV 3,
    '$.critical_risks', JSON_VALUE(k.kpi_data, '$.critical_risks') + (m.n > 5),
    '$.total_risks', JSON_VALUE(k.kpi_data, '$.total_risks') - (m.n + 2) DIV 4,
    '$.training_completion', GREATEST(0, JSON_VALUE(k.kpi_data, '$.training_completion') - m.n * 2),
    '$.isms_health_score', GREATEST(0, JSON_VALUE(k.kpi_data, '$.isms_health_score') - m.n * 2)), NOW()
FROM kpi_snapshot k JOIN (SELECT CAST(seq AS SIGNED) AS n FROM seq_1_to_12) m WHERE k.tenant_id = @t AND k.snapshot_date = @d;
INSERT IGNORE INTO portfolio_snapshot (tenant_id, snapshot_date, framework_code, nist_csf_category, fulfillment_percentage, requirement_count, gap_count, created_at)
SELECT p.tenant_id, @d - INTERVAL m.n MONTH, p.framework_code, p.nist_csf_category, GREATEST(0, CAST(p.fulfillment_percentage AS SIGNED) - CAST(m.n AS SIGNED) * 3), p.requirement_count, LEAST(p.requirement_count, p.gap_count + m.n), NOW()
FROM portfolio_snapshot p JOIN (SELECT CAST(seq AS SIGNED) AS n FROM seq_1_to_12) m WHERE p.tenant_id = @t AND p.snapshot_date = @d;

-- The last three days of work: spread over the time in which people did it.
SET @n = (SELECT MAX(id) FROM audit_log);
UPDATE audit_log SET created_at = NOW() - INTERVAL (12 + (@n - id) * 53) MINUTE;
-- The snapshot shows its own creation time next to its log entry.
UPDATE audit_log SET created_at = (SELECT MAX(created_at) FROM audit_freeze) WHERE entity_type LIKE '%AuditFreeze';
UPDATE comments SET created_at = NOW() - INTERVAL (190 - id * 35) MINUTE;
-- Nobody runs a queue worker behind the pictures.
DELETE FROM messenger_messages;
