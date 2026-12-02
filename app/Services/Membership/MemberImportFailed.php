<?php

namespace App\Services\Membership;

use RuntimeException;

/**
 * The import file was refused as a whole (not an Excel file, wrong columns,
 * too large, ...). $message is already translated.
 */
final class MemberImportFailed extends RuntimeException {}
