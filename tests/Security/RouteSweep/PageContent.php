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
    /** Codes that are data a page lists on purpose, shaped like a key. code => why it is fine */
    public const array DATA_CODES = [
        'privacy.report.export' => 'permission code in the permission and role lists',
        'notification.sla.deadline_missed' => 'audit action code in the audit log and the monitoring list',
        'audit_freeze.flash.verify_failed' => 'audit action code in the audit overview',
    ];

    /** @return list<string> */
    public static function faults(string $html): array
    {
        if (!preg_match('~<html\b|<!doctype html~i', $html)) {
            return []; // JSON, PDF, CSV, a fragment: not a page
        }
        $text = preg_replace(['~<(script|style)\b.*?</\1>~si', '~<!--.*?-->~s'], '', $html) ?? $html;
        preg_match_all('~\b(?:title|placeholder|aria-label|alt)="([^"]*)"~', $text, $attributes);
        $visible = trim((string) preg_replace('~\s+~', ' ', strip_tags(str_replace('>', '> ', $text))));
        $faults = [];

        if (preg_match_all('~(?<![\w./@-])([a-z][a-z0-9_]*(?:\.[a-z0-9_]+){2,})(?![\w./@-])~', $visible . ' ' . implode(' ', $attributes[1]), $keys)) {
            foreach (array_unique($keys[1]) as $key) {
                // A stored value the test invented (`….c6f3a9…`) has no label by design: StoredValuesHaveLabelsTest owns that.
                if (isset(self::DATA_CODES[$key]) || preg_match('~\.c[0-9a-f]{8,}$~', $key) || preg_match('~\.(?:php|twig|ya?ml|json|css|js|md|txt|csv|xlsx|pdf|png|svg|com|de|org|eu|net|gov)$~', $key) || preg_match('~^v?\d+\.\d+~', $key)) {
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
