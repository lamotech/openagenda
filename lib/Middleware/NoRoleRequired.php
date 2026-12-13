<?php

declare(strict_types=1);

namespace OCA\OpenAgenda\Middleware;

use Attribute;

/**
 * Opens a controller method to every logged-in user, also without an OpenAgenda
 * role (see AppAccessMiddleware). The method must do its own access control.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class NoRoleRequired {
}
