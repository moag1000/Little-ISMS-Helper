<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Http\PublicUrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The WWW-Authenticate value of a 401 on /mcp. It points an OAuth client (claude.ai) to the
 * protected-resource metadata (RFC 9728), which is how the connector flow starts; a client
 * with a hand-made token ignores the parameter.
 */
final class McpAuthChallenge
{
    public function __construct(private readonly PublicUrlGenerator $urls)
    {
    }

    public function header(): string
    {
        return sprintf(
            'Bearer realm="little-isms-helper", resource_metadata="%s", scope="mcp:read"',
            $this->url('app_oauth_resource_metadata'),
        );
    }

    /** Public absolute URL of a route (DEFAULT_URI, never the Host header). */
    public function url(string $route): string
    {
        return $this->urls->generate($route, [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** The MCP endpoint exactly as a client enters it; the protected-resource metadata names it. */
    public function mcpUrl(): string
    {
        return $this->url('app_mcp_endpoint');
    }

    /** Issuer of the authorization server: the bare public address. */
    public function issuer(): string
    {
        return substr($this->mcpUrl(), 0, -strlen('/mcp'));
    }
}
