<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Thrown by KeyAssignment::issue() when the key lost the race to another
 * concurrent issue request, or was otherwise no longer available at the
 * moment of the atomic claim. The API layer maps this to HTTP 409 per
 * Module 03 §10 ("This key is already assigned").
 */
class AlreadyAssignedException extends \RuntimeException
{
}
