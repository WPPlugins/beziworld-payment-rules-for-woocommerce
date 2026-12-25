<?php
/**
 * Rule evaluation.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine;

use Beziworld\PaymentRules\Compliance\SurchargePolicy;
use Beziworld\PaymentRules\Engine\Condition\ConditionRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * The single decision maker used by every checkout surface.
 *
 * Stages always run in the same order:
 *
 * 1. visibility: hide, show only, disable with a notice;
 * 2. limits: minimum and maximum order amount per gateway;
 * 3. fallback: one gateway offered when nothing is left;
 * 4. presentation: badges, titles, descriptions, order, default gateway;
 * 5. fees: fees and discounts for the gateway the customer chose.
 *
 * Rules run in priority order; a matched rule with "stop" ends evaluation
 * of the rules after it. Action types this class does not know are handed
 * to the extension callback with their stage, so an extension can add new
 * actions without replacing the evaluator.
 */
final class Evaluator implements EvaluatorInterface {

	public const STAGES = array( 'visibility', 'limits', 'presentation', 'fees' );

	/**
	 * Stage of each built-in action type.
	 */
	public const BUILT_IN_ACTIONS = array(
		'hide'      => 'visibility',
		'show_only' => 'visibility',
		'disable'   => 'visibility',
		'limit'     => 'limits',
		'highlight' => 'presentation',
		'position'  => 'presentation',
		'default'   => 'presentation',
		'rename'    => 'presentation',
		'fee'       => 'fees',
	);

	/**
	 * Settings: fallback_gateway, fallback_overrides_deny, fee_label, discount_label.
	 *
	 * @var array<string, mixed>
	 */
	private $settings;

	/**
	 * Surcharge restriction policy.
	 *
	 * @var SurchargePolicy
	 */
	private $policy;

	/**
	 * Stage of action types added by extensions: type => stage.
	 *
	 * @var array<string, string>
	 */
	private $custom_stages;

	/**
	 * Handler for extension action types.
	 *
	 * Signature: function ( string $stage, array $action, array $rule, Context $context, Result $result ): void.
	 *
	 * @var callable|null
	 */
	private $custom_handler;

	/**
	 * Creates the evaluator.
	 *
	 * @param array<string, mixed>  $settings       Evaluator settings.
	 * @param SurchargePolicy       $policy         Surcharge policy.
	 * @param array<string, string> $custom_stages  Stage of each extension action type.
	 * @param callable|null         $custom_handler Handler for extension action types.
	 */
	public function __construct( array $settings, SurchargePolicy $policy, array $custom_stages = array(), ?callable $custom_handler = null ) {
		$this->settings       = $settings;
		$this->policy         = $policy;
		$this->custom_stages  = $custom_stages;
		$this->custom_handler = $custom_handler;
	}

	/**
	 * Evaluates the rules for a context.
	 *
	 * @param Context                          $context   Purchase context.
	 * @param array<int, array<string, mixed>> $rules     Sanitised rules sorted by priority.
	 * @param array<int, string>               $available Gateway ids WooCommerce considers available, in display order.
	 */
	public function evaluate( Context $context, array $rules, array $available ): Result {
		$result          = new Result();
		$result->allowed = array_values( array_map( 'strval', $available ) );
		$matched         = $this->match( $context, $rules, $result );
		$explicit        = array();

		$this->visibility( $context, $matched, $result, $explicit );
		$this->limits( $context, $matched, $result, $explicit );
		$this->fallback( $available, $result, $explicit );
		$this->presentation( $context, $matched, $result );
		$this->fees( $context, $matched, $result );

		return $result;
	}

	/**
	 * Stage of an action type, or an empty string when unknown.
	 *
	 * @param string $type Action type.
	 */
	public function stage_of( string $type ): string {
		if ( isset( self::BUILT_IN_ACTIONS[ $type ] ) ) {
			return self::BUILT_IN_ACTIONS[ $type ];
		}
		return isset( $this->custom_stages[ $type ] ) && in_array( $this->custom_stages[ $type ], self::STAGES, true ) ? $this->custom_stages[ $type ] : '';
	}

	/**
	 * Fee amount in the active currency: fixed, percent, per item or tiered, clamped by magnitude.
	 *
	 * The sign comes from the configured amount, never from the computed value,
	 * and a configured or computed zero is no fee at all (a minimum never turns
	 * a zero into a fee). Amounts are net: WooCommerce adds tax to taxable fees
	 * and always splits tax over negative fees. A percentage of a base that
	 * includes tax would therefore be taxed twice, so for taxable fees and for
	 * discounts the percentage is taken from the same base without tax.
	 *
	 * @param array<string, mixed> $action  Fee action.
	 * @param Context              $context Context.
	 */
	public function fee_amount( array $action, Context $context ): float {
		$options = isset( $action['base'] ) ? (array) $action['base'] : array();
		$mode    = (string) ( $action['mode'] ?? 'fixed' );

		$percent    = 'percent' === $mode;
		$configured = (float) ( $action['amount'] ?? 0 );
		if ( 'tiered' === $mode ) {
			$tier = $this->tier( $action, $context, $context->base_amount( $options ) );
			if ( null === $tier ) {
				return 0.0;
			}
			$configured = (float) ( $tier['amount'] ?? 0 );
			$percent    = 'percent' === ( $tier['mode'] ?? 'fixed' );
		}
		if ( 0.0 === $configured ) {
			return 0.0;
		}
		$sign  = $configured < 0 ? -1.0 : 1.0;
		$taxed = $sign < 0 || self::fee_tax( $action, $context )['taxable'];

		if ( $percent ) {
			if ( $taxed ) {
				$options['tax'] = 'excl';
			}
			$amount = $context->base_amount( $options ) * $configured / 100;
		} elseif ( 'per_item' === $mode ) {
			$amount = $this->money_value( $action, $context ) * $context->quantity();
		} elseif ( 'tiered' === $mode ) {
			$amount = $context->convert( $configured );
		} else {
			$amount = $this->money_value( $action, $context );
		}

		$magnitude = abs( $amount );
		if ( 0.0 === round( $magnitude, $context->decimals ) ) {
			return 0.0;
		}
		if ( isset( $action['min'] ) && '' !== $action['min'] ) {
			$magnitude = max( $magnitude, abs( $context->convert( (float) $action['min'] ) ) );
		}
		if ( isset( $action['max'] ) && '' !== $action['max'] ) {
			$magnitude = min( $magnitude, abs( $context->convert( (float) $action['max'] ) ) );
		}
		if ( $sign < 0 ) {
			// A discount (a net amount) can never exceed the net value of products and shipping.
			$magnitude = min(
				$magnitude,
				max(
					0.0,
					$context->base_amount(
						array(
							'shipping' => 'incl',
							'tax'      => 'excl',
						)
					)
				)
			);
		}

		return round( $sign * $magnitude, $context->decimals );
	}

	/**
	 * Tier of a tiered fee reached by the base, or null.
	 *
	 * @param array<string, mixed> $action  Fee action.
	 * @param Context              $context Context.
	 * @param float                $base    Base amount used for the thresholds.
	 * @return array<string, mixed>|null
	 */
	private function tier( array $action, Context $context, float $base ): ?array {
		$tiers = isset( $action['tiers'] ) && is_array( $action['tiers'] ) ? $action['tiers'] : array();
		usort(
			$tiers,
			static function ( $a, $b ): int {
				return (float) ( $a['from'] ?? 0 ) <=> (float) ( $b['from'] ?? 0 );
			}
		);
		$reached = null;
		foreach ( $tiers as $tier ) {
			if ( is_array( $tier ) && round( $base, $context->decimals ) >= round( $context->convert( (float) ( $tier['from'] ?? 0 ) ), $context->decimals ) ) {
				$reached = $tier;
			}
		}
		return $reached;
	}

	/**
	 * Collects matched rules, honouring the stop flag.
	 *
	 * @param Context                          $context Context.
	 * @param array<int, array<string, mixed>> $rules   Rules.
	 * @param Result                           $result  Result receiving the trace.
	 * @return array<int, array<string, mixed>>
	 */
	private function match( Context $context, array $rules, Result $result ): array {
		$matched = array();
		foreach ( $rules as $rule ) {
			if ( empty( $rule['enabled'] ) || ! $this->rule_matches( $rule, $context ) ) {
				continue;
			}
			$matched[]         = $rule;
			$result->matched[] = (string) $rule['id'];
			$result->trace[]   = array(
				'code' => 'matched',
				'rule' => (string) $rule['id'],
			);
			if ( ! empty( $rule['stop'] ) ) {
				$result->trace[] = array(
					'code' => 'stopped',
					'rule' => (string) $rule['id'],
				);
				break;
			}
		}
		return $matched;
	}

	/**
	 * Groups are alternatives (OR); conditions inside a group must all hold (AND).
	 *
	 * @param array<string, mixed> $rule    Rule.
	 * @param Context              $context Context.
	 */
	private function rule_matches( array $rule, Context $context ): bool {
		$groups = isset( $rule['groups'] ) && is_array( $rule['groups'] ) ? $rule['groups'] : array();
		if ( array() === $groups ) {
			return true;
		}
		foreach ( $groups as $group ) {
			$ok = true;
			foreach ( ( is_array( $group ) ? $group : array() ) as $condition ) {
				if ( ! is_array( $condition ) || ! ConditionRegistry::matches( $condition, $context ) ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Stage 1: hide, show only and disable.
	 *
	 * @param Context                          $context  Context.
	 * @param array<int, array<string, mixed>> $matched  Matched rules.
	 * @param Result                           $result   Result.
	 * @param array<string, bool>              $explicit Gateways hidden or disabled by name, filled here.
	 */
	private function visibility( Context $context, array $matched, Result $result, array &$explicit ): void {
		foreach ( $this->actions( $matched, 'visibility' ) as $entry ) {
			list( $rule, $action ) = $entry;
			$type                  = (string) $action['type'];
			$gateways              = self::gateways( $action );
			$notice                = (string) ( $action['notice'] ?? '' );

			if ( 'hide' === $type ) {
				foreach ( $gateways as $gateway ) {
					$explicit[ $gateway ] = true;
					$this->remove( $result, $gateway, (string) $rule['id'], 'hide', $notice );
				}
			} elseif ( 'show_only' === $type ) {
				foreach ( $result->allowed as $gateway ) {
					if ( ! in_array( $gateway, $gateways, true ) ) {
						$this->remove( $result, $gateway, (string) $rule['id'], 'show_only', $notice );
					}
				}
			} elseif ( 'disable' === $type ) {
				foreach ( $gateways as $gateway ) {
					if ( in_array( $gateway, $result->allowed, true ) ) {
						$explicit[ $gateway ]         = true;
						$result->disabled[ $gateway ] = $notice;
						$this->remove( $result, $gateway, (string) $rule['id'], 'disable', $notice );
					}
				}
			} else {
				$this->custom( 'visibility', $action, $rule, $context, $result );
			}
		}
	}

	/**
	 * Stage 2: minimum and maximum order amount per gateway.
	 *
	 * @param Context                          $context Context.
	 * @param array<int, array<string, mixed>> $matched Matched rules.
	 * @param Result                           $result   Result.
	 * @param array<string, bool>              $explicit Gateways removed by name, filled here: a gateway outside its own limit is never brought back as the fallback.
	 */
	private function limits( Context $context, array $matched, Result $result, array &$explicit ): void {
		foreach ( $this->actions( $matched, 'limits' ) as $entry ) {
			list( $rule, $action ) = $entry;
			if ( 'limit' !== $action['type'] ) {
				$this->custom( 'limits', $action, $rule, $context, $result );
				continue;
			}
			$base = round( $context->base_amount( isset( $action['base'] ) ? (array) $action['base'] : array() ), $context->decimals );
			$min  = isset( $action['min'] ) && '' !== $action['min'] ? round( $context->convert( (float) $action['min'] ), $context->decimals ) : null;
			$max  = isset( $action['max'] ) && '' !== $action['max'] ? round( $context->convert( (float) $action['max'] ), $context->decimals ) : null;
			if ( ( null !== $min && $base < $min ) || ( null !== $max && $base > $max ) ) {
				foreach ( self::gateways( $action ) as $gateway ) {
					$explicit[ $gateway ] = true;
					$this->remove( $result, $gateway, (string) $rule['id'], 'limit', (string) ( $action['notice'] ?? '' ) );
				}
			}
		}
	}

	/**
	 * Stage 3: fallback when the rules removed everything.
	 *
	 * @param array<int, string>  $available Gateways before the rules.
	 * @param Result              $result    Result.
	 * @param array<string, bool> $explicit  Gateways hidden or disabled by name.
	 */
	private function fallback( array $available, Result $result, array $explicit ): void {
		if ( array() !== $result->allowed || array() === $available ) {
			return;
		}
		$fallback  = isset( $this->settings['fallback_gateway'] ) ? (string) $this->settings['fallback_gateway'] : '';
		$overrides = ! empty( $this->settings['fallback_overrides_deny'] );
		if ( '' !== $fallback && in_array( $fallback, $available, true ) && ( $overrides || ! isset( $explicit[ $fallback ] ) ) ) {
			$result->allowed  = array( $fallback );
			$result->fallback = $fallback;
			unset( $result->removed[ $fallback ], $result->disabled[ $fallback ] );
			$result->trace[] = array(
				'code'    => 'fallback',
				'gateway' => $fallback,
			);
			return;
		}
		$result->trace[] = array( 'code' => 'none_available' );
	}

	/**
	 * Stage 4: badges, titles, descriptions, order and the default gateway.
	 *
	 * @param Context                          $context Context.
	 * @param array<int, array<string, mixed>> $matched Matched rules.
	 * @param Result                           $result  Result.
	 */
	private function presentation( Context $context, array $matched, Result $result ): void {
		foreach ( $this->actions( $matched, 'presentation' ) as $entry ) {
			list( $rule, $action ) = $entry;
			$gateways              = self::gateways( $action );
			switch ( $action['type'] ) {
				case 'highlight':
					foreach ( $gateways as $gateway ) {
						if ( ! isset( $result->badges[ $gateway ] ) ) {
							$result->badges[ $gateway ] = (string) ( $action['badge'] ?? '' );
						}
					}
					break;
				case 'position':
					foreach ( $gateways as $offset => $gateway ) {
						if ( ! isset( $result->positions[ $gateway ] ) ) {
							$result->positions[ $gateway ] = (int) ( $action['position'] ?? 0 ) + (int) $offset;
						}
					}
					break;
				case 'default':
					foreach ( $gateways as $gateway ) {
						if ( null === $result->default && in_array( $gateway, $result->allowed, true ) ) {
							$result->default = $gateway;
						}
					}
					break;
				case 'rename':
					foreach ( $gateways as $gateway ) {
						if ( '' !== (string) ( $action['title'] ?? '' ) && ! isset( $result->titles[ $gateway ] ) ) {
							$result->titles[ $gateway ] = (string) $action['title'];
						}
						if ( '' !== (string) ( $action['description'] ?? '' ) && ! isset( $result->descriptions[ $gateway ] ) ) {
							$result->descriptions[ $gateway ] = (string) $action['description'];
						}
					}
					break;
				default:
					$this->custom( 'presentation', $action, $rule, $context, $result );
			}
		}

		if ( array() !== $result->positions ) {
			$order    = array_flip( $result->allowed );
			$position = $result->positions;
			usort(
				$result->allowed,
				static function ( string $a, string $b ) use ( $order, $position ): int {
					$pa = $position[ $a ] ?? 100000 + $order[ $a ];
					$pb = $position[ $b ] ?? 100000 + $order[ $b ];
					return $pa <=> $pb;
				}
			);
		}
	}

	/**
	 * Stage 5: fees and discounts for the explicitly chosen gateway.
	 *
	 * @param Context                          $context Context.
	 * @param array<int, array<string, mixed>> $matched Matched rules.
	 * @param Result                           $result  Result.
	 */
	private function fees( Context $context, array $matched, Result $result ): void {
		$gateway = $context->chosen_gateway;
		if ( null === $gateway || ! in_array( $gateway, $result->allowed, true ) ) {
			return;
		}
		if ( $context->is_express ) {
			$result->trace[] = array(
				'code'    => 'express_no_fee',
				'gateway' => $gateway,
			);
			return;
		}

		$charged = 0.0;
		foreach ( $this->actions( $matched, 'fees' ) as $entry ) {
			list( $rule, $action, $index ) = $entry;
			if ( 'fee' !== $action['type'] ) {
				$this->custom( 'fees', $action, $rule, $context, $result );
				continue;
			}
			if ( ! in_array( $gateway, self::gateways( $action ), true ) ) {
				continue;
			}
			$amount = $this->fee_amount( $action, $context );
			if ( 0.0 === $amount ) {
				continue;
			}
			$decision = $this->policy->apply( $gateway, $amount, $context->is_business, $context->currency_rate, $charged );
			if ( '' !== $decision['reason'] ) {
				$result->blocked_fees[] = array(
					'rule'    => (string) $rule['id'],
					'gateway' => $gateway,
					'amount'  => $amount,
					'reason'  => $decision['reason'],
				);
				$result->trace[]        = array(
					'code'    => 'fee_' . $decision['reason'],
					'rule'    => (string) $rule['id'],
					'gateway' => $gateway,
				);
			}
			$amount = round( $decision['amount'], $context->decimals );
			if ( 0.0 === $amount ) {
				continue;
			}
			if ( $amount > 0 ) {
				$charged += $amount;
			}
			$tax             = self::fee_tax( $action, $context );
			$result->fees[]  = array(
				'id'        => 'bwpr-' . self::key( (string) $rule['id'] ) . '-' . (int) $index,
				'rule'      => (string) $rule['id'],
				'label'     => $this->fee_label( $action, $amount ),
				'amount'    => $amount,
				'taxable'   => $tax['taxable'],
				'tax_class' => $tax['tax_class'],
				'gateway'   => $gateway,
			);
			$result->trace[] = array(
				'code'    => 'fee',
				'rule'    => (string) $rule['id'],
				'gateway' => $gateway,
				'amount'  => $amount,
			);
		}
	}

	/**
	 * Whether a fee is taxed, and with which tax class.
	 *
	 * With the "cart" tax mode the fee follows the products. When none of them
	 * is taxable, the fee is not taxed either.
	 *
	 * @param array<string, mixed> $action  Fee action.
	 * @param Context              $context Context.
	 * @return array{taxable: bool, tax_class: string}
	 */
	private static function fee_tax( array $action, Context $context ): array {
		$taxable = ! empty( $action['taxable'] );
		if ( 'cart' === ( $action['tax_mode'] ?? 'class' ) ) {
			return array(
				'taxable'   => $taxable && null !== $context->products_tax_class,
				'tax_class' => (string) $context->products_tax_class,
			);
		}
		return array(
			'taxable'   => $taxable,
			'tax_class' => isset( $action['tax_class'] ) ? (string) $action['tax_class'] : '',
		);
	}

	/**
	 * Label of a fee line.
	 *
	 * The tiers of one action may mix fees and discounts, so without a label
	 * chosen by the merchant the text follows the sign of the amount.
	 *
	 * @param array<string, mixed> $action Fee action.
	 * @param float                $amount Amount charged.
	 */
	private function fee_label( array $action, float $amount ): string {
		$label    = isset( $action['label'] ) ? (string) $action['label'] : '';
		$defaults = array(
			(string) ( $this->settings['fee_label'] ?? 'Payment fee' ),
			(string) ( $this->settings['discount_label'] ?? 'Payment discount' ),
		);
		$tiered   = 'tiered' === ( $action['mode'] ?? '' );
		if ( '' === $label || ( $tiered && in_array( $label, array_merge( $defaults, array( 'Payment fee', 'Payment discount' ) ), true ) ) ) {
			return $defaults[ $amount < 0 ? 1 : 0 ];
		}
		return $label;
	}

	/**
	 * A fixed amount in the active currency: a per-currency override wins over conversion.
	 *
	 * @param array<string, mixed> $action  Action.
	 * @param Context              $context Context.
	 */
	private function money_value( array $action, Context $context ): float {
		$overrides = isset( $action['currency_amounts'] ) && is_array( $action['currency_amounts'] ) ? $action['currency_amounts'] : array();
		if ( '' !== $context->currency && isset( $overrides[ $context->currency ] ) && '' !== (string) $overrides[ $context->currency ] ) {
			return (float) $overrides[ $context->currency ];
		}
		return $context->convert( (float) ( $action['amount'] ?? 0 ) );
	}

	/**
	 * Actions of one stage from the matched rules, in order, with their index in the rule.
	 *
	 * @param array<int, array<string, mixed>> $matched Matched rules.
	 * @param string                           $stage   Stage.
	 * @return array<int, array{0: array<string, mixed>, 1: array<string, mixed>, 2: int}>
	 */
	private function actions( array $matched, string $stage ): array {
		$list = array();
		foreach ( $matched as $rule ) {
			foreach ( (array) ( $rule['actions'] ?? array() ) as $index => $action ) {
				if ( is_array( $action ) && isset( $action['type'] ) && $stage === $this->stage_of( (string) $action['type'] ) ) {
					$list[] = array( $rule, $action, (int) $index );
				}
			}
		}
		return $list;
	}

	/**
	 * Hands an extension action to its handler.
	 *
	 * @param string               $stage   Stage.
	 * @param array<string, mixed> $action  Action.
	 * @param array<string, mixed> $rule    Rule.
	 * @param Context              $context Context.
	 * @param Result               $result  Result.
	 */
	private function custom( string $stage, array $action, array $rule, Context $context, Result $result ): void {
		if ( null !== $this->custom_handler ) {
			call_user_func( $this->custom_handler, $stage, $action, $rule, $context, $result );
		}
	}

	/**
	 * Gateway ids of an action.
	 *
	 * @param array<string, mixed> $action Action.
	 * @return array<int, string>
	 */
	private static function gateways( array $action ): array {
		return array_values( array_map( 'strval', (array) ( $action['gateways'] ?? array() ) ) );
	}

	/**
	 * Lowercase alphanumeric key, usable without WordPress loaded.
	 *
	 * @param string $value Raw value.
	 */
	private static function key( string $value ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
	}

	/**
	 * Removes a gateway from the allowed list and records why; the first reason wins.
	 *
	 * @param Result $result  Result.
	 * @param string $gateway Gateway.
	 * @param string $rule    Rule id.
	 * @param string $stage   Stage name.
	 * @param string $notice  Message for the customer, may be empty.
	 */
	private function remove( Result $result, string $gateway, string $rule, string $stage, string $notice = '' ): void {
		if ( ! in_array( $gateway, $result->allowed, true ) ) {
			return;
		}
		$result->allowed = array_values( array_diff( $result->allowed, array( $gateway ) ) );
		if ( ! isset( $result->removed[ $gateway ] ) ) {
			$result->removed[ $gateway ] = array(
				'rule'   => $rule,
				'stage'  => $stage,
				'notice' => $notice,
			);
			$result->trace[]             = array(
				'code'    => 'removed_' . $stage,
				'rule'    => $rule,
				'gateway' => $gateway,
			);
		}
	}
}
