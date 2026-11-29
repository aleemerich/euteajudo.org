<?php
/**
 * Helpers.
 *
 * @package EuTeAjudo
 */

declare(strict_types=1);

namespace EuTeAjudo\Helpers;

/**
 * What makes an account a Helper (ADR 0011): the capability given by the eta_helper role.
 */
final class Helpers {

	public const CAP = 'eta_help';
}
