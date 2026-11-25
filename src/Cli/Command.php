<?php
/**
 * WP-CLI commands.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Cli;

use Beziworld\PaymentRules\Rest\Controller;
use Beziworld\PaymentRules\Storage\Rules;
use Beziworld\PaymentRules\Storage\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Manages payment rules from the command line.
 *
 * Every command goes through the same code as the admin REST API, so input
 * is sanitised and saved the same way.
 */
final class Command {

	/**
	 * Registers the command.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'bwpr', self::class );
		}
	}

	/**
	 * Lists the rules.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function list_rules( array $args, array $assoc_args ): void {
		unset( $args );
		$rows = array();
		foreach ( Rules::sorted() as $rule ) {
			$rows[] = array(
				'id'         => $rule['id'],
				'name'       => $rule['name'],
				'enabled'    => $rule['enabled'] ? 'yes' : 'no',
				'priority'   => $rule['priority'],
				'conditions' => array_sum( array_map( 'count', (array) $rule['groups'] ) ),
				'actions'    => implode( ',', array_column( (array) $rule['actions'], 'type' ) ),
			);
		}
		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'id', 'name', 'enabled', 'priority', 'conditions', 'actions' ) );
	}

	/**
	 * Exports rules, matrix and settings as JSON.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Write to this file instead of the standard output.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function export( array $args, array $assoc_args ): void {
		unset( $assoc_args );
		$json = (string) wp_json_encode( Controller::export()->get_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( empty( $args[0] ) ) {
			\WP_CLI::line( $json );
			return;
		}
		if ( false === file_put_contents( $args[0], $json ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI writes to a path chosen by the operator.
			\WP_CLI::error( 'Could not write the file.' );
		}
		\WP_CLI::success( 'Exported to ' . $args[0] );
	}

	/**
	 * Imports a JSON export, replacing rules, matrix and settings.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Export file.
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function import( array $args, array $assoc_args ): void {
		$raw  = is_readable( $args[0] ) ? file_get_contents( $args[0] ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file chosen by the operator.
		$data = false !== $raw ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) {
			\WP_CLI::error( 'The file is not valid JSON.' );
		}
		\WP_CLI::confirm( 'Replace the current payment rules configuration?', $assoc_args );

		$request = new \WP_REST_Request( 'POST' );
		$request->set_param( 'data', $data );
		$request->set_param( 'revision', Rules::revision() );
		$response = Controller::import( $request );
		if ( is_wp_error( $response ) ) {
			\WP_CLI::error( $response->get_error_message() );
		}
		foreach ( (array) $response->get_data()['warnings'] as $warning ) {
			\WP_CLI::warning( (string) $warning );
		}
		\WP_CLI::success( 'Imported. Revision ' . (int) $response->get_data()['revision'] . '.' );
	}

	/**
	 * Checks the configuration for rules that cannot work as expected.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function diagnose( array $args, array $assoc_args ): void {
		unset( $args );
		$issues = (array) Controller::diagnostics()->get_data();
		if ( array() === $issues ) {
			\WP_CLI::success( 'No problems found.' );
			return;
		}
		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $issues, array( 'level', 'code', 'rule', 'message' ) );
	}

	/**
	 * Shows which payment methods and fees an example basket gets.
	 *
	 * ## OPTIONS
	 *
	 * [--shipping=<rate>]
	 * : Shipping method or rate id, for example flat_rate or flat_rate:3.
	 *
	 * [--country=<code>]
	 * : Billing and shipping country.
	 *
	 * [--total=<amount>]
	 * : Products total.
	 *
	 * [--shipping-total=<amount>]
	 * : Shipping cost.
	 *
	 * [--gateway=<id>]
	 * : Payment method the customer chose, to see its fees.
	 *
	 * [--products=<ids>]
	 * : Comma separated product ids.
	 *
	 * [--business]
	 * : The buyer gave a VAT number.
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function simulate( array $args, array $assoc_args ): void {
		unset( $args );
		$country = strtoupper( (string) ( $assoc_args['country'] ?? '' ) );
		$request = new \WP_REST_Request( 'POST' );
		$request->set_param(
			'basket',
			array(
				'shipping_rate'    => (string) ( $assoc_args['shipping'] ?? '' ),
				'billing_country'  => $country,
				'shipping_country' => $country,
				'cart_total'       => (string) ( $assoc_args['total'] ?? '0' ),
				'shipping_total'   => (string) ( $assoc_args['shipping-total'] ?? '0' ),
				'gateway'          => (string) ( $assoc_args['gateway'] ?? '' ),
				'products'         => array_filter( array_map( 'absint', explode( ',', (string) ( $assoc_args['products'] ?? '' ) ) ) ),
				'is_business'      => isset( $assoc_args['business'] ),
			)
		);
		$data = Controller::preview( $request )->get_data();
		if ( 'json' === ( $assoc_args['format'] ?? '' ) ) {
			\WP_CLI::line( (string) wp_json_encode( $data, JSON_PRETTY_PRINT ) );
			return;
		}

		$result = $data['result'];
		$rows   = array();
		foreach ( $result['allowed'] as $gateway ) {
			$rows[] = array(
				'gateway' => $gateway,
				'state'   => isset( $result['disabled'][ $gateway ] ) ? 'disabled' : 'available',
				'note'    => (string) ( $result['disabled'][ $gateway ] ?? ( $result['badges'][ $gateway ] ?? '' ) ),
			);
		}
		foreach ( $result['removed'] as $gateway => $removal ) {
			$rows[] = array(
				'gateway' => $gateway,
				'state'   => 'hidden',
				'note'    => $data['rule_names'][ $removal['rule'] ] ?? $removal['rule'],
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'gateway', 'state', 'note' ) );
		foreach ( $result['fees'] as $fee ) {
			\WP_CLI::line( sprintf( 'Fee %s: %s (%s)', $fee['label'], $fee['amount'], $fee['gateway'] ) );
		}
		foreach ( $result['blocked_fees'] as $fee ) {
			\WP_CLI::line( sprintf( 'Fee not charged for %s: %s', $fee['gateway'], $fee['reason'] ) );
		}
	}

	/**
	 * Shows orders, revenue and fees per payment method.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Period in days.
	 * ---
	 * default: 30
	 * ---
	 *
	 * [--reset]
	 * : Clear the counters instead.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function report( array $args, array $assoc_args ): void {
		unset( $args );
		if ( isset( $assoc_args['reset'] ) ) {
			\WP_CLI::confirm( 'Clear the report counters?', $assoc_args );
			Stats::reset();
			\WP_CLI::success( 'Report counters cleared.' );
			return;
		}
		$summary = Stats::summary( (int) ( $assoc_args['days'] ?? 30 ) );
		$rows    = array();
		foreach ( $summary['gateways'] as $gateway => $entry ) {
			$rows[] = array(
				'gateway' => $gateway,
				'orders'  => $entry['orders'],
				'revenue' => wc_format_decimal( $entry['revenue'], wc_get_price_decimals() ),
				'fees'    => wc_format_decimal( $entry['fees'], wc_get_price_decimals() ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'gateway', 'orders', 'revenue', 'fees' ) );
	}
}
