<?php
/** Sweep operation.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

use LesterChan\WPSweep\Queries;

/** Shared query and protection helpers for sweep operations. */
abstract class AbstractOperation implements Operation {
	use Queries;
}
