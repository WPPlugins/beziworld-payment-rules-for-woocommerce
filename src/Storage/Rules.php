<?php
/**
 * Rule storage.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Rules kept in one non-autoloaded option.
 *
 * Every write must carry the revision the editor started from. A write made
 * from an outdated screen is refused instead of silently overwriting a rule
 * another administrator saved in the meantime.
 */
final class Rules {

	public const OPTION         = 'bwpr_rules';
	public const SCHEMA_VERSION = 1;

	/**
	 * Stored document cached for the request.
	 *
	 * @var array{schema_version: int, revision: int, rules: array<int, array<string, mixed>>}|null
	 */
	private static $cache = null;

	/**
	 * The stored document.
	 *
	 * @return array{schema_version: int, revision: int, rules: array<int, array<string, mixed>>}
	 */
	public static function document(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			self::$cache = array(
				'schema_version' => isset( $stored['schema_version'] ) ? (int) $stored['schema_version'] : self::SCHEMA_VERSION,
				'revision'       => isset( $stored['revision'] ) ? (int) $stored['revision'] : 0,
				'rules'          => isset( $stored['rules'] ) && is_array( $stored['rules'] ) ? array_values( $stored['rules'] ) : array(),
			);
		}
		return self::$cache;
	}

	/**
	 * Rules in stored order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		return self::document()['rules'];
	}

	/**
	 * Current revision of the rule list.
	 */
	public static function revision(): int {
		return self::document()['revision'];
	}

	/**
	 * Replaces the whole list when the revision matches.
	 *
	 * @param array<int, array<string, mixed>> $rules    Sanitised rules.
	 * @param int                              $expected Revision the editor started from.
	 * @return int|\WP_Error New revision or a conflict error.
	 */
	public static function replace( array $rules, int $expected ) {
		if ( $expected !== self::revision() ) {
			return new \WP_Error(
				'bwpr_revision_conflict',
				__( 'The rules were changed in another window. Reload the page and apply your change again.', 'beziworld-payment-rules-for-woocommerce' ),
				array( 'status' => 409 )
			);
		}

		$document = array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $expected + 1,
			'rules'          => array_values( array_slice( $rules, 0, Sanitizer::MAX_RULES ) ),
		);
		update_option( self::OPTION, $document, false );
		self::$cache = $document;
		Revision::bump();

		/**
		 * Fires after the rules were saved.
		 *
		 * @param array<int, array<string, mixed>> $rules    Saved rules.
		 * @param int                              $revision New revision.
		 */
		do_action( 'bwpr_rules_saved', $document['rules'], $document['revision'] );

		return $document['revision'];
	}

	/**
	 * Rules ready for evaluation: sorted by priority, then by stored position.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function sorted(): array {
		$rules = self::all();
		foreach ( $rules as $position => $rule ) {
			$rules[ $position ]['_position'] = $position;
		}
		usort(
			$rules,
			static function ( array $a, array $b ): int {
				$priority = (int) ( $a['priority'] ?? 10 ) <=> (int) ( $b['priority'] ?? 10 );
				return 0 !== $priority ? $priority : ( $a['_position'] <=> $b['_position'] );
			}
		);
		return $rules;
	}

	/**
	 * Forgets the request cache.
	 */
	public static function flush(): void {
		self::$cache = null;
	}
}
