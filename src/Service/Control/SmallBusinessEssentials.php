<?php

declare(strict_types=1);

namespace App\Service\Control;

/**
 * The Annex A controls marked "essential for small organisations" (SoA filter "Nur wesentliche Controls (KMU)",
 * recommended below about 50 people). The one place of the list: a control is essential by its id, it is not a
 * flag somebody has to set per organisation — so every organisation, new or old, has the filter filled.
 *
 * 31 of the 93 Annex A controls: the core of the generic starter baseline plus those recommended for small
 * organisations in addition (A.5.29, A.5.36, A.6.1, A.7.2, A.8.9, A.8.11, A.8.16, A.8.20, A.8.24, A.8.25, A.8.32).
 */
final class SmallBusinessEssentials
{
    /** @var list<string> */
    public const array CONTROL_IDS = [
        // Organizational controls
        'A.5.1',   // Policies for information security
        'A.5.2',   // Information security roles and responsibilities
        'A.5.10',  // Acceptable use of information and other associated assets
        'A.5.15',  // Access control
        'A.5.17',  // Authentication information
        'A.5.23',  // Information security for use of cloud services
        'A.5.24',  // Information security incident management planning and preparation
        'A.5.29',  // Information security during disruption (BCM/ICT)
        'A.5.36',  // Compliance with policies, rules and standards

        // People controls
        'A.6.1',   // Screening
        'A.6.3',   // Information security awareness, education and training
        'A.6.5',   // Responsibilities after termination or change of employment

        // Physical controls
        'A.7.1',   // Physical security perimeters
        'A.7.2',   // Physical entry

        // Technological controls
        'A.8.1',   // User endpoint devices
        'A.8.2',   // Privileged access rights
        'A.8.5',   // Secure authentication
        'A.8.7',   // Protection against malware
        'A.8.8',   // Management of technical vulnerabilities
        'A.8.9',   // Configuration management
        'A.8.11',  // Data masking
        'A.8.12',  // Data leakage prevention
        'A.8.13',  // Information backup
        'A.8.15',  // Logging
        'A.8.16',  // Monitoring activities
        'A.8.20',  // Networks security
        'A.8.23',  // Web filtering
        'A.8.24',  // Use of cryptography
        'A.8.25',  // Secure development life cycle
        'A.8.28',  // Secure coding
        'A.8.32',  // Change management
    ];

    public static function includes(?string $controlId): bool
    {
        return $controlId !== null && in_array($controlId, self::CONTROL_IDS, true);
    }
}
