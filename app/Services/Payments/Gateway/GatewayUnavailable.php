<?php

namespace App\Services\Payments\Gateway;

use RuntimeException;

/**
 * The gateway could not be reached or refused a request. The message never
 * contains credentials.
 */
final class GatewayUnavailable extends RuntimeException {}
