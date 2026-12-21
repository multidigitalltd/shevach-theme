<?php
/**
 * A migration step stopped with an error (admin screen).
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Migration step failed.
 */
final class Failed extends \RuntimeException {}
