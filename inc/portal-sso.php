<?php
declare(strict_types=1);

function portal_sso_enabled(): bool
{
    return request_uses_https()
        && defined('PORTAL_SSO_CONFIG')
        && is_string(PORTAL_SSO_CONFIG)
        && is_file(PORTAL_SSO_CONFIG)
        && is_readable(PORTAL_SSO_CONFIG);
}
