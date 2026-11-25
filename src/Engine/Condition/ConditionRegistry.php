<?php
/**
 * Registry of condition types.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of condition types.
 *
 * Built-in types come from BuiltIn::classes(). Extensions add or replace
 * types through the bwpr_condition_types filter, returning either a class
 * name or an instance implementing ConditionInterface for each type key.
 */
final class ConditionRegistry {

	/**
	 * Instances by type.
	 *
	 * @var array<string, ConditionInterface>|null
	 */
	private static $instances = null;

	/**
	 * All registered condition types.
	 *
	 * @return array<string, ConditionInterface>
	 */
	public static function all(): array {
		if ( null === self::$instances ) {
			$classes = BuiltIn::classes();
			if ( function_exists( 'apply_filters' ) ) {
				/**
				 * Filters the condition types: type key => class name or instance.
				 *
				 * @param array<string, string|ConditionInterface> $classes Condition types.
				 */
				$classes = (array) apply_filters( 'bwpr_condition_types', $classes );
			}
			self::$instances = array();
			foreach ( $classes as $type => $class ) {
				$instance = is_object( $class ) ? $class : ( is_string( $class ) && class_exists( $class ) ? new $class() : null );
				if ( $instance instanceof ConditionInterface ) {
					self::$instances[ (string) $type ] = $instance;
				}
			}
		}
		return self::$instances;
	}

	/**
	 * One condition type, or null when it is not registered.
	 *
	 * @param string $type Type key.
	 */
	public static function get( string $type ): ?ConditionInterface {
		$all = self::all();
		return $all[ $type ] ?? null;
	}

	/**
	 * Registered type keys.
	 *
	 * @return array<int, string>
	 */
	public static function types(): array {
		return array_keys( self::all() );
	}

	/**
	 * Whether a condition holds; unknown types never match.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @param Context              $context   Context.
	 */
	public static function matches( array $condition, Context $context ): bool {
		$type     = isset( $condition['type'] ) ? (string) $condition['type'] : '';
		$instance = self::get( $type );
		return null !== $instance && $instance->matches( $condition, $context );
	}

	/**
	 * Forgets the instances, for example after an extension registered late.
	 */
	public static function reset(): void {
		self::$instances = null;
	}
}
