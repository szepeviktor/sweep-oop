<?php
/**
 * Plugin Name: WP-Sweep
 * Plugin URI: https://lesterchan.net/portfolio/programming/php/
 * Description: WP-Sweep cleans up unused, orphaned and duplicated data in your WordPress site and optimizes your database tables.
 * Version: 2.0.1
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: Lester 'GaMerZ' Chan
 * Author URI: https://lesterchan.net
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-sweep
 * Domain Path: /languages
 *
 * @package WP-Sweep
 */

/*
	Copyright 2026  Lester Chan  (email : lesterchan@gmail.com)

	This program is free software; you can redistribute it and/or modify
	it under the terms of the GNU General Public License as published by
	the Free Software Foundation; either version 2 of the License, or
	(at your option) any later version.

	This program is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	GNU General Public License for more details.

	You should have received a copy of the GNU General Public License
	along with this program; if not, write to the Free Software
	Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301  USA
*/

declare(strict_types=1);

namespace LesterChan\WPSweep;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( Config::class ) ) {
	require_once __DIR__ . '/autoload/autoload.php';
}

Config::init(
	array(
		'version'   => '2.0.1',
		'file'      => __FILE__,
		'directory' => plugin_dir_path( __FILE__ ),
		'url'       => plugin_dir_url( __FILE__ ),
		'slug'      => 'wp-sweep',
	)
);

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ), 0, 0 );
