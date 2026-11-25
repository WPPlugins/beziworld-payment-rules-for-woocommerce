<?php
/**
 * Quick matrix storage.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Payment methods hidden per shipping method, edited as a grid of switches.
 *
 * The matrix is a deny list: a payment method is visible unless its cell is
 * switched off, so a gateway added later stays visible until the merchant
 * decides otherwise. It is never written as rules; it becomes in-memory rules
 * evaluated before the merchant's own rules.
 */
final class Matrix {

	public const OPTION = 'bwpr_matrix';

	/**
	 * Stored matrix.
	 *
	 * @return array{schema_version: int, cells: array<string, array<int, string>>}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return Sanitizer::matrix( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Saves the matrix.
	 *
	 * @param array{schema_version: int, cells: array<string, array<int, string>>} $matrix Sanitised matrix.
	 */
	public static function save( array $matrix ): void {
		update_option( self::OPTION, $matrix, false );
		Revision::bump();

		/**
		 * Fires after the quick matrix was saved.
		 *
		 * @param array{schema_version: int, cells: array<string, array<int, string>>} $matrix Saved matrix.
		 */
		do_action( 'bwpr_matrix_saved', $matrix );
	}

	/**
	 * In-memory rules equivalent to the matrix.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function as_rules(): array {
		$rules = array();
		foreach ( self::get()['cells'] as $shipping => $gateways ) {
			$rules[] = array(
				'id'       => 'm:' . $shipping,
				'name'     => 'matrix',
				'enabled'  => true,
				'priority' => -100000,
				'stop'     => false,
				'groups'   => array(
					array(
						array(
							'type'     => 'shipping_method',
							'operator' => 'in',
							'value'    => array( $shipping ),
							'match'    => 'any',
						),
					),
				),
				'actions'  => array(
					array(
						'type'     => 'hide',
						'gateways' => $gateways,
					),
				),
			);
		}
		return $rules;
	}
}
