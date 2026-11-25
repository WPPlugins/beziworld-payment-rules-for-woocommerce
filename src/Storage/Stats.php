<?php
/**
 * Report counters.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Daily counters kept in one non-autoloaded option.
 *
 * Counting happens once, when an order is created, so the report never has
 * to load orders. Only the last 400 days are kept. The counters hold no
 * personal data: per day, per gateway and per rule, numbers only.
 */
final class Stats {

	public const OPTION   = 'bwpr_stats';
	public const MAX_DAYS = 400;

	/**
	 * Records one placed order.
	 *
	 * @param string             $gateway  Gateway id.
	 * @param float              $total    Order total in the store base currency.
	 * @param float              $fees     Fees and discounts added by the plugin, base currency.
	 * @param array<int, string> $matched  Matched rule ids.
	 * @param string             $date     Day, Y-m-d.
	 */
	public static function record( string $gateway, float $total, float $fees, array $matched, string $date ): void {
		$stats = self::all();
		$day   = $stats[ $date ] ?? array(
			'gateways' => array(),
			'rules'    => array(),
		);

		if ( '' !== $gateway ) {
			$entry                       = $day['gateways'][ $gateway ] ?? array(
				'orders'  => 0,
				'revenue' => 0.0,
				'fees'    => 0.0,
			);
			$entry['orders']            += 1;
			$entry['revenue']           += $total;
			$entry['fees']              += $fees;
			$day['gateways'][ $gateway ] = $entry;
		}

		foreach ( $matched as $rule ) {
			$rule                   = (string) $rule;
			$day['rules'][ $rule ] = ( $day['rules'][ $rule ] ?? 0 ) + 1;
		}

		$stats[ $date ] = $day;
		ksort( $stats );
		if ( count( $stats ) > self::MAX_DAYS ) {
			$stats = array_slice( $stats, -self::MAX_DAYS, null, true );
		}
		update_option( self::OPTION, $stats, false );
	}

	/**
	 * Totals for the last number of days.
	 *
	 * @param int $days Number of days including today.
	 * @return array{days: int, gateways: array<string, array{orders: int, revenue: float, fees: float}>, rules: array<string, int>, orders: int}
	 */
	public static function summary( int $days ): array {
		$days     = max( 1, min( self::MAX_DAYS, $days ) );
		$since    = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$gateways = array();
		$rules    = array();
		$orders   = 0;

		foreach ( self::all() as $date => $day ) {
			if ( (string) $date < $since ) {
				continue;
			}
			foreach ( (array) ( $day['gateways'] ?? array() ) as $gateway => $entry ) {
				$current             = $gateways[ $gateway ] ?? array(
					'orders'  => 0,
					'revenue' => 0.0,
					'fees'    => 0.0,
				);
				$current['orders']  += (int) $entry['orders'];
				$current['revenue'] += (float) $entry['revenue'];
				$current['fees']    += (float) $entry['fees'];
				$gateways[ $gateway ] = $current;
				$orders              += (int) $entry['orders'];
			}
			foreach ( (array) ( $day['rules'] ?? array() ) as $rule => $count ) {
				$rules[ $rule ] = ( $rules[ $rule ] ?? 0 ) + (int) $count;
			}
		}

		arsort( $rules );

		return array(
			'days'     => $days,
			'gateways' => $gateways,
			'rules'    => $rules,
			'orders'   => $orders,
		);
	}

	/**
	 * Clears the counters.
	 */
	public static function reset(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Stored counters by day.
	 *
	 * @return array<string, array{gateways: array<string, array{orders: int, revenue: float, fees: float}>, rules: array<string, int>}>
	 */
	private static function all(): array {
		$stats = get_option( self::OPTION, array() );
		return is_array( $stats ) ? $stats : array();
	}
}
