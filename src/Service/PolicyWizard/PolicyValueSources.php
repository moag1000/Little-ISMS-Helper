<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

/**
 * Where a value in a policy text comes from, when it is not a policy parameter of the
 * security profile ({@see \App\Service\PolicyParameter\PolicyParameterCatalog}). One list
 * for the variable collector (which fills the value) and the "Festgelegte Werte" section
 * (which names the place to change it), so a policy never states a number nobody set.
 *
 * - DUTY_VARIABLES: an interval the duty calendar keeps per organisation (recurring duty
 *   key). The text states the interval "Mein Tag" reminds on; the catalogue default
 *   stands until the organisation changes it in the calendar.
 * - REVIEW_INTERVAL: the review interval of the document itself.
 */
final class PolicyValueSources
{
    /** @var array<string, string> variable => recurring duty key */
    public const array DUTY_VARIABLES = [
        'access.review_months' => 'access_review_campaign',
        'access.privileged_review_months' => 'privileged_access_review',
        'crypto.key_rotation_months' => 'crypto_key_rotation',
        'crypto.agility_review_months' => 'crypto_agility_review',
        'backup.restore_test_months' => 'backup_restore_test',
        'continuity.test_months' => 'ict_continuity_test',
    ];

    public const string REVIEW_INTERVAL = 'review.interval_months';

    /** Whether the raw template text uses the variable. */
    public static function uses(string $templateBody, string $variable): bool
    {
        return preg_match('/\{\{\s*' . preg_quote($variable, '/') . '\s*\}\}/', $templateBody) === 1;
    }
}
