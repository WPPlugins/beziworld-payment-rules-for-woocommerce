<?php
/**
 * Request-level access to the evaluator.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules;

use Beziworld\PaymentRules\Compliance\SurchargePolicy;
use Beziworld\PaymentRules\Engine\ActionTypes;
use Beziworld\PaymentRules\Engine\Context;
use Beziworld\PaymentRules\Engine\Evaluator;
use Beziworld\PaymentRules\Engine\EvaluatorInterface;
use Beziworld\PaymentRules\Engine\Result;
use Beziworld\PaymentRules\Integration\Gateways;
use Beziworld\PaymentRules\Storage\Matrix;
use Beziworld\PaymentRules\Storage\Rules;
use Beziworld\PaymentRules\Storage\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Memoised evaluation with a re-entrancy guard.
 *
 * WooCommerce asks for the available gateways many times per request (cart
 * totals, Store API responses, the mini-cart). Each distinct context is
 * evaluated once per request. Nothing is cached between requests, so a
 * decision can never be served for a customer it was not made for.
 */
final class Decisions {

	/**
	 * Results by context signature and gateway list.
	 *
	 * @var array<string, Result>
	 */
	private static $memo = array();

	/**
	 * Compiled rules for the request.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $rules = null;

	/**
	 * Depth of code running with the rules switched off.
	 *
	 * @var int
	 */
	private static $bypass = 0;

	/**
	 * Depth of running evaluations.
	 *
	 * @var int
	 */
	private static $busy = 0;

	/**
	 * Last result evaluated for the cart.
	 *
	 * @var Result|null
	 */
	private static $last_cart = null;

	/**
	 * Matrix rules followed by the merchant's rules in priority order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function rules(): array {
		if ( null === self::$rules ) {
			/**
			 * Filters the rules evaluated in this request: quick matrix rules first, then the merchant's rules by priority.
			 *
			 * @param array<int, array<string, mixed>> $rules Rules.
			 */
			self::$rules = (array) apply_filters( 'bwpr_rules', array_merge( Matrix::as_rules(), Rules::sorted() ) );
		}
		return self::$rules;
	}

	/**
	 * Whether any enabled rule uses a condition type.
	 *
	 * @param string $type Condition type.
	 */
	public static function uses_condition( string $type ): bool {
		foreach ( self::rules() as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			foreach ( (array) ( $rule['groups'] ?? array() ) as $group ) {
				foreach ( (array) $group as $condition ) {
					if ( is_array( $condition ) && $type === ( $condition['type'] ?? '' ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Surcharge policy built from the settings.
	 */
	public static function policy(): SurchargePolicy {
		/**
		 * Filters the surcharge restriction settings.
		 *
		 * @param array<string, mixed> $settings Keys: enabled, types, restricted, caps.
		 */
		$settings = (array) apply_filters(
			'bwpr_surcharge_policy_settings',
			array(
				'enabled'    => (bool) Settings::get( 'restriction_enabled' ),
				'types'      => Settings::gateway_types( array_keys( Gateways::installed() ) ),
				'restricted' => (array) Settings::get( 'restricted_types' ),
				'caps'       => (array) Settings::get( 'fee_caps' ),
			)
		);
		return new SurchargePolicy( $settings );
	}

	/**
	 * Evaluator built from the settings.
	 */
	public static function evaluator(): EvaluatorInterface {
		$evaluator = new Evaluator(
			array(
				'fallback_gateway'        => (string) Settings::get( 'fallback_gateway' ),
				'fallback_overrides_deny' => (bool) Settings::get( 'fallback_overrides_deny' ),
				'fee_label'               => __( 'Payment fee', 'beziworld-payment-rules-for-woocommerce' ),
				'discount_label'          => __( 'Payment discount', 'beziworld-payment-rules-for-woocommerce' ),
			),
			self::policy(),
			ActionTypes::custom_stages(),
			static function ( string $stage, array $action, array $rule, Context $context, Result $result ): void {
				/**
				 * Applies an action type registered by an extension.
				 *
				 * @param string               $stage   Stage: visibility, limits, presentation or fees.
				 * @param array<string, mixed> $action  Stored action.
				 * @param array<string, mixed> $rule    Rule the action belongs to.
				 * @param Context              $context Purchase context.
				 * @param Result               $result  Result being built; extensions modify it in place.
				 */
				do_action( 'bwpr_apply_action', $stage, $action, $rule, $context, $result );
			}
		);

		/**
		 * Filters the evaluator, so an extension can wrap or replace it.
		 *
		 * @param EvaluatorInterface $evaluator Evaluator.
		 */
		$filtered = apply_filters( 'bwpr_evaluator', $evaluator );
		return $filtered instanceof EvaluatorInterface ? $filtered : $evaluator;
	}

	/**
	 * Evaluates a context against the gateways WooCommerce made available.
	 *
	 * @param Context            $context   Context.
	 * @param array<int, string> $available Gateway ids.
	 * @param bool               $remember  False for previews and simulations, which must not become the cart decision of the request.
	 */
	public static function evaluate( Context $context, array $available, bool $remember = true ): Result {
		$key = $context->signature() . '|' . implode( ',', $available );
		if ( isset( self::$memo[ $key ] ) ) {
			if ( $remember && Context::TYPE_CART === $context->type ) {
				self::$last_cart = self::$memo[ $key ];
			}
			return self::$memo[ $key ];
		}

		++self::$busy;
		try {
			/**
			 * Short-circuits the evaluation when a Result is returned.
			 *
			 * @param Result|null        $result    Null to evaluate normally.
			 * @param Context            $context   Context.
			 * @param array<int, string> $available Available gateways.
			 */
			$result = apply_filters( 'bwpr_pre_evaluate', null, $context, $available );
			if ( ! $result instanceof Result ) {
				$result = self::evaluator()->evaluate( $context, self::rules(), $available );
			}

			/**
			 * Filters the result of an evaluation.
			 *
			 * @param Result             $result    Result.
			 * @param Context            $context   Context.
			 * @param array<int, string> $available Available gateways.
			 */
			$filtered = apply_filters( 'bwpr_evaluation_result', $result, $context, $available );
			$result   = $filtered instanceof Result ? $filtered : $result;
		} finally {
			--self::$busy;
		}

		self::$memo[ $key ] = $result;
		if ( $remember && Context::TYPE_CART === $context->type ) {
			self::$last_cart = $result;
		}
		self::log( $context, $result );

		return $result;
	}

	/**
	 * Runs code with the rules switched off, to read WooCommerce's own decision.
	 *
	 * @param callable $callback Code to run.
	 * @return mixed
	 */
	public static function without_rules( callable $callback ) {
		++self::$bypass;
		try {
			return $callback();
		} finally {
			--self::$bypass;
		}
	}

	/**
	 * Whether the rules are switched off for the current call.
	 */
	public static function bypassed(): bool {
		return self::$bypass > 0;
	}

	/**
	 * Whether an evaluation is running.
	 */
	public static function busy(): bool {
		return self::$busy > 0;
	}

	/**
	 * Last cart result in this request.
	 */
	public static function last_cart(): ?Result {
		return self::$last_cart;
	}

	/**
	 * Forgets everything memoised, after a configuration change.
	 */
	public static function flush(): void {
		self::$memo      = array();
		self::$rules     = null;
		self::$last_cart = null;
		Rules::flush();
		Settings::flush();
		ActionTypes::reset();
		\Beziworld\PaymentRules\Engine\Condition\ConditionRegistry::reset();
	}

	/**
	 * Writes the decision to the WooCommerce log when debugging is on.
	 *
	 * @param Context $context Context.
	 * @param Result  $result  Result.
	 */
	private static function log( Context $context, Result $result ): void {
		if ( ! Settings::get( 'debug' ) || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		wc_get_logger()->debug(
			(string) wp_json_encode(
				array(
					'context' => $context->type,
					'gateway' => $context->chosen_gateway,
					'result'  => $result->to_array(),
				)
			),
			array( 'source' => 'beziworld-payment-rules' )
		);
	}
}
