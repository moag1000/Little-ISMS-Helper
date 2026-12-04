<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Security\CspNonce;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Security Headers Subscriber
 *
 * Automatically adds security-related HTTP headers to all responses to prevent common attacks.
 * Implements multiple OWASP Top 10 mitigations through HTTP security headers.
 *
 * Security Headers:
 * - X-Content-Type-Options: Prevents MIME-type sniffing (OWASP A3: Injection prevention)
 * - X-Frame-Options: Prevents clickjacking attacks (OWASP A1: Broken Access Control)
 * - X-XSS-Protection: Legacy XSS protection for older browsers
 * - Referrer-Policy: Controls referrer information leakage
 * - Content-Security-Policy: Restricts resource loading (OWASP A3: XSS prevention)
 * - Permissions-Policy: Disables unnecessary browser features
 * - Strict-Transport-Security (HSTS): Enforces HTTPS (OWASP A2: Cryptographic Failures)
 *
 * Environment Behavior:
 * - Production (and test, so functional tests see the real policy): all headers enabled
 * - Development: Headers disabled to avoid interfering with debugging tools
 *
 * CSP Configuration:
 * - script-src: 'self' + per-request nonce (App\Security\CspNonce) — no
 *   'unsafe-inline', no 'unsafe-eval', no data:. Inline <script> blocks carry
 *   nonce="{{ csp_nonce() }}"; inline on*= handlers and javascript: URLs are
 *   banned (Gate 67, scripts/quality/check_native_dialogs.py).
 * - style-src still allows 'unsafe-inline' (style attributes are widespread).
 *
 * HSTS Configuration:
 * - max-age: 15768000 seconds (6 months)
 * - Only enabled on HTTPS requests
 * - Note: Consider includeSubDomains after testing all subdomains support HTTPS
 */
#[AsEventListener(event: KernelEvents::RESPONSE, method: 'onKernelResponse', priority: -10)]
final class SecurityHeadersSubscriber
{
    /**
     * Request attribute: one extra origin the page's forms may lead to. Set only by the OAuth
     * consent page, whose approval redirects the browser to the client's registered redirect
     * URI (a redirect after a form POST is checked against form-action).
     */
    public const string FORM_ACTION_ATTRIBUTE = '_csp_form_action_origin';

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        private readonly CspNonce $cspNonce,
    ) {
    }

    public function onKernelResponse(ResponseEvent $responseEvent): void
    {
        // Not in dev: the profiler toolbar and debug tooling inject inline scripts.
        if ($this->environment === 'dev') {
            return;
        }

        $response = $responseEvent->getResponse();

        // Security: X-Content-Type-Options
        // Prevents MIME-type sniffing attacks
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Security: X-Frame-Options
        // Prevents clickjacking attacks
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // Security: Referrer-Policy
        // Controls how much referrer information is shared
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Security: X-XSS-Protection (legacy browsers)
        // Modern browsers use CSP instead
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        // Security: Content-Security-Policy
        // Restricts resource loading to prevent XSS attacks. Inline scripts run
        // only with the per-request nonce; no data: (JS modules must not import
        // CSS — AssetMapper would map such an import to a data: URL).
        $formAction = $responseEvent->getRequest()->attributes->get(self::FORM_ACTION_ATTRIBUTE);
        $formAction = is_string($formAction) && preg_match('#^https?://[A-Za-z0-9.\-\[\]:]+$#', $formAction) === 1
            ? " " . $formAction
            : '';
        $csp = implode('; ', [
            "default-src 'self'",
            // All JS/CSS/fonts are served locally (AssetMapper, public/vendor) — no CDN host.
            sprintf("script-src 'self' 'nonce-%s'", $this->cspNonce->get()),
            "style-src 'self' 'unsafe-inline'", // style attributes
            "img-src 'self' data: https: blob:", // Allow images from any HTTPS source and data URIs
            "font-src 'self' data:", // self-hosted fonts (public/fonts)
            "connect-src 'self'", // API calls
            "frame-ancestors 'self'", // Prevent embedding in iframes (clickjacking protection)
            "base-uri 'self'", // Prevent base tag injection
            "form-action 'self'" . $formAction, // Forms can only submit to same origin
            "object-src 'none'", // Block plugins (Flash, Java, etc.)
            // Note: upgrade-insecure-requests removed - breaks localhost/HTTP deployments
            // Add it back for production HTTPS-only deployments if needed
        ]);
        $response->headers->set('Content-Security-Policy', $csp);

        // Security: Permissions-Policy
        // Restricts browser features
        $permissionsPolicy = implode(', ', [
            'geolocation=()',
            'microphone=()',
            'camera=()',
            'payment=()',
            'usb=()',
        ]);
        $response->headers->set('Permissions-Policy', $permissionsPolicy);

        // Security: Strict-Transport-Security (HSTS)
        // Forces HTTPS connections (only if request is HTTPS)
        // WARNING: This header tells browsers to ONLY use HTTPS for this domain
        // - max-age: How long browsers should remember (in seconds)
        // - includeSubDomains: Also applies to all subdomains (can break dev/staging!)
        // - preload: For inclusion in browser HSTS preload lists (use with extreme caution!)
        if ($responseEvent->getRequest()->isSecure()) {
            // Use shorter max-age initially (6 months), increase to 2 years after testing
            // Remove includeSubDomains if you have HTTP-only subdomains (dev, staging, etc.)
            $response->headers->set('Strict-Transport-Security', 'max-age=15768000');
        }
    }
}
