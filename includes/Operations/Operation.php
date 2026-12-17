<?php
/** Contract for one sweep.
 *
 * @package WP-Sweep
 */

declare(strict_types=1);

namespace LesterChan\WPSweep\Operations;

interface Operation {
	/**
	 * Count items to sweep.
	 *
	 * @return mixed Count returned by the database.
	 */
	public function count();

	/**
	 * Return a sample of items.
	 *
	 * @param int $limit Maximum number of preview items.
	 * @return array<mixed> Preview items.
	 */
	public function details( $limit );

	/**
	 * Execute the sweep.
	 *
	 * @return string Result message.
	 */
	public function sweep();
}
