<?php
/**
 * Activation.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Install;

use Beziworld\PaymentRules\Storage\Matrix;
use Beziworld\PaymentRules\Storage\Revision;
use Beziworld\PaymentRules\Storage\Rules;
use Beziworld\PaymentRules\Storage\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the options without autoloading, so they never slow down other pages.
 */
final class Installer {

	public const VERSION_OPTION = 'bwpr_version';

	/**
	 * Runs on activation and after an update.
	 */
	public static function activate(): void {
		add_option(
			Rules::OPTION,
			array(
				'schema_version' => Rules::SCHEMA_VERSION,
				'revision'       => 0,
				'rules'          => array(),
			),
			'',
			false
		);
		add_option(
			Matrix::OPTION,
			array(
				'schema_version' => 1,
				'cells'          => array(),
			),
			'',
			false
		);
		add_option( Settings::OPTION, Settings::defaults(), '', false );
		add_option( Revision::OPTION, 0, '', false );
		update_option( self::VERSION_OPTION, BWPR_VERSION, false );
	}

	/**
	 * Re-runs activation after a plugin update.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) !== BWPR_VERSION ) {
			self::activate();
		}
	}
}
