<?php
/**
 * Registry of action types.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Action types and the stage each runs in.
 *
 * Extensions add types through the bwpr_action_types filter:
 *
 *     add_filter( 'bwpr_action_types', function ( $types ) {
 *         $types['my_action'] = array(
 *             'stage'    => 'presentation',
 *             'sanitize' => 'my_sanitize_callback', // receives the raw action, returns the stored one or null.
 *         );
 *         return $types;
 *     } );
 *
 * and handle them on the bwpr_apply_action action.
 */
final class ActionTypes {

	/**
	 * Registered types cached for the request.
	 *
	 * @var array<string, array{stage: string, sanitize: callable|null}>|null
	 */
	private static $types = null;

	/**
	 * All action types: type => array{stage, sanitize}.
	 *
	 * @return array<string, array{stage: string, sanitize: callable|null}>
	 */
	public static function all(): array {
		if ( null === self::$types ) {
			$types = array();
			foreach ( Evaluator::BUILT_IN_ACTIONS as $type => $stage ) {
				$types[ $type ] = array(
					'stage'    => $stage,
					'sanitize' => null,
				);
			}
			if ( function_exists( 'apply_filters' ) ) {
				/**
				 * Filters the action types: type => array{stage: string, sanitize: callable|null}.
				 *
				 * @param array<string, array<string, mixed>> $types Action types.
				 */
				$types = (array) apply_filters( 'bwpr_action_types', $types );
			}
			self::$types = array();
			foreach ( $types as $type => $definition ) {
				$stage = is_array( $definition ) ? (string) ( $definition['stage'] ?? '' ) : '';
				if ( in_array( $stage, Evaluator::STAGES, true ) ) {
					self::$types[ (string) $type ] = array(
						'stage'    => $stage,
						'sanitize' => isset( $definition['sanitize'] ) && is_callable( $definition['sanitize'] ) ? $definition['sanitize'] : null,
					);
				}
			}
		}
		return self::$types;
	}

	/**
	 * Stage of every extension action type (built-ins excluded).
	 *
	 * @return array<string, string>
	 */
	public static function custom_stages(): array {
		$stages = array();
		foreach ( self::all() as $type => $definition ) {
			if ( ! isset( Evaluator::BUILT_IN_ACTIONS[ $type ] ) ) {
				$stages[ $type ] = $definition['stage'];
			}
		}
		return $stages;
	}

	/**
	 * Forgets the cached types.
	 */
	public static function reset(): void {
		self::$types = null;
	}
}
