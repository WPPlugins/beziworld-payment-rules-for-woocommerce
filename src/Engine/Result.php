<?php
/**
 * Outcome of one evaluation.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Allowed gateways, fees, presentation and the trace explaining every decision.
 */
final class Result {

	/**
	 * Gateways the customer may pay with, in display order.
	 *
	 * @var array<int, string>
	 */
	public $allowed = array();

	/**
	 * Removed gateways: id => array{rule: string, stage: string, notice: string}.
	 *
	 * @var array<string, array{rule: string, stage: string, notice: string}>
	 */
	public $removed = array();

	/**
	 * Gateways shown but not selectable: id => notice.
	 *
	 * @var array<string, string>
	 */
	public $disabled = array();

	/**
	 * Gateway restored as the fallback, or null.
	 *
	 * @var string|null
	 */
	public $fallback = null;

	/**
	 * Fees for the chosen gateway.
	 *
	 * @var array<int, array{id: string, rule: string, label: string, amount: float, taxable: bool, tax_class: string, gateway: string}>
	 */
	public $fees = array();

	/**
	 * Surcharges that were not applied or were reduced.
	 *
	 * @var array<int, array{rule: string, gateway: string, amount: float, reason: string}>
	 */
	public $blocked_fees = array();

	/**
	 * Badges shown next to gateway titles: id => text.
	 *
	 * @var array<string, string>
	 */
	public $badges = array();

	/**
	 * Replacement titles: id => title.
	 *
	 * @var array<string, string>
	 */
	public $titles = array();

	/**
	 * Replacement descriptions: id => description.
	 *
	 * @var array<string, string>
	 */
	public $descriptions = array();

	/**
	 * Display positions: id => position (lower first).
	 *
	 * @var array<string, int>
	 */
	public $positions = array();

	/**
	 * Gateway preselected when the customer has not chosen yet.
	 *
	 * @var string|null
	 */
	public $default = null;

	/**
	 * Ids of the rules whose conditions matched, in evaluation order.
	 *
	 * @var array<int, string>
	 */
	public $matched = array();

	/**
	 * Machine readable decision log for the admin preview and the debug log.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $trace = array();

	/**
	 * Data added by extensions.
	 *
	 * @var array<string, mixed>
	 */
	public $extra = array();

	/**
	 * Total of all fees, rounded.
	 *
	 * @param int $decimals Money decimals.
	 */
	public function fee_total( int $decimals ): float {
		$total = 0.0;
		foreach ( $this->fees as $fee ) {
			$total += $fee['amount'];
		}
		return round( $total, $decimals );
	}

	/**
	 * Plain array form for REST responses and the debug log.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}
}
