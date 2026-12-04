<?php

declare(strict_types=1);

namespace App\Validator;

/**
 * Fixed value sets of entity fields whose entity file is at its size limit (Gate 25): the entity names the set in its
 * `#[Assert\Choice]`, the form offers the same values; `tests/Contract/FixedValueFieldsValidatedTest` fails when they drift.
 */
final class FixedValues
{
    public const array PROCESSING_ACTIVITY_TRANSFER_SAFEGUARDS = [
        'adequacy_decision', 'standard_contractual_clauses', 'binding_corporate_rules', 'certification',
        'codes_of_conduct', 'explicit_consent', 'contract_necessity', 'public_interest', 'legal_claims',
        'vital_interests',
    ];

    public const array PROCESSING_ACTIVITY_LEGAL_BASIS_SPECIAL_CATEGORIES = [
        'explicit_consent', 'employment_law', 'vital_interests', 'legitimate_activities', 'made_public',
        'legal_claims', 'substantial_public_interest', 'health_care', 'public_health', 'research_statistics',
    ];

    public const array DATA_PROTECTION_IMPACT_ASSESSMENT_LEGAL_BASIS = [
        'consent', 'contract', 'legal_obligation', 'vital_interests', 'public_task', 'legitimate_interests',
    ];

    public const array INCIDENT_CATEGORY = [
        'data_breach', 'security_incident', 'system_outage', 'compliance_violation', 'physical_security', 'other',
    ];

    public const array INCIDENT_ICT_INCIDENT_CLASSIFICATION = [
        'major_ict_incident', 'significant_cyber_threat',
    ];

    public const array COMPLIANCE_REQUIREMENT_PRIORITY = [
        'critical', 'high', 'medium', 'low',
    ];

    public const array COMPLIANCE_REQUIREMENT_REQUIREMENT_TYPE = [
        'core', 'detailed', 'sub_requirement',
    ];

    public const array SUPPLIER_CRITICALITY = [
        'critical', 'high', 'medium', 'low',
    ];

    public const array SUPPLIER_GDPR_PROCESSOR_STATUS = [
        'controller', 'processor', 'joint_controller', 'none',
    ];

    public const array SUPPLIER_TRANSFER_SAFEGUARDS = [
        'adequacy_decision', 'scc', 'bcr', 'certification', 'derogation', 'none',
    ];
}
