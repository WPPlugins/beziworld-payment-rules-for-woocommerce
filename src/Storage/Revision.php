<?php
/**
 * Configuration revision.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Monotonic number bumped on every change of rules, matrix or settings.
 *
 * It is recorded on orders so a support request can tell which configuration
 * produced a decision.
 */
final class Revision {

	public const OPTION = 'bwpr_revision';

	/**
	 * Current revision.
	 */
	public static function current(): int {
		return (int) get_option( self::OPTION, 0 );
	}

	/**
	 * Increments the revision.
	 */
	public static function bump(): int {
		$next = self::current() + 1;
		update_option( self::OPTION, $next, false );
		return $next;
	}
}
