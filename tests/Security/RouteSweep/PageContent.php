<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

/**
 * What a rendered HTML page must never show a person, whatever data it holds: a raw translation key (as text or
 * as a tooltip), a PHP array printed as text, an unrendered template tag. A 200 with such text is a page that
 * "works" and reads wrong; the route sweeps fetch every page anyway, so this costs no extra request.
 */
final class PageContent
{
    /**
     * Pages that list codes as data on purpose (an audit action, a permission), shaped like a key, and which of them
     * depends on what the database holds. route => why it is fine
     */
    public const array CODE_LISTING_ROUTES = [
        'monitoring_performance' => 'lists audit action codes',
        'app_audit_log_index' => 'lists audit action codes',
        'app_audit_index' => 'lists audit action codes',
        'permission_index' => 'lists permission codes',
        'role_management_new' => 'lists permission codes',
        'role_management_edit' => 'lists permission codes',
    ];

    /** @return list<string> */
    public static function faults(string $html, bool $listsCodes = false): array
    {
        if (!preg_match('~<html\b|<!doctype html~i', $html)) {
            return []; // JSON, PDF, CSV, a fragment: not a page
        }
        $text = preg_replace(['~<(script|style)\b.*?</\1>~si', '~<!--.*?-->~s'], '', $html) ?? $html;
        preg_match_all('~\b(?:title|placeholder|aria-label|alt)="([^"]*)"~', $text, $attributes);
        $visible = trim((string) preg_replace('~\s+~', ' ', strip_tags(str_replace('>', '> ', $text))));
        $faults = [];

        if (!$listsCodes && preg_match_all('~(?<![\w./@-])([a-z][a-z0-9_]*(?:\.[a-z0-9_]+){2,})(?![\w./@-])~', $visible . ' ' . implode(' ', $attributes[1]), $keys)) {
            foreach (array_unique($keys[1]) as $key) {
                // A stored value the test invented (`….c6f3a9…`) has no label by design: StoredValuesHaveLabelsTest owns that.
                if (preg_match('~\.c[0-9a-f]{8,}$~', $key) || preg_match('~\.(?:php|twig|ya?ml|json|css|js|md|txt|csv|xlsx|pdf|png|svg|com|de|org|eu|net|gov)$~', $key) || preg_match('~^v?\d+\.\d+~', $key)) {
                    continue;
                }
                $faults[] = 'raw key ' . $key;
            }
        }
        if (preg_match('~(Array to string conversion|Object of class \S+ could not be converted|\{\{|\{%)~', $visible, $m)) {
            $faults[] = 'unrendered ' . $m[1];
        }
        if (preg_match('~(?:^|[ >])Array(?:[ <]|$)~', $visible)) {
            $faults[] = 'printed array';
        }

        return $faults;
    }
}
