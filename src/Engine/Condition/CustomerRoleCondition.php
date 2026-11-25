<?php
/**
 * Roles of the customer; visitors have the role "guest".
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine\Condition;

use Beziworld\PaymentRules\Engine\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Roles of the customer; visitors have the role "guest".
 */
final class CustomerRoleCondition extends SetCondition {

	/**
	 * Type key.
	 */
	public function type(): string {
		return 'customer_role';
	}

	/**
	 * Format of the stored values.
	 */
	public function value_format(): string {
		return 'lower';
	}

	/**
	 * Values of the context.
	 *
	 * @param Context $context Context.
	 * @return array<int, string>|null
	 */
	protected function input( Context $context ): ?array {
		return array() === $context->roles ? array( 'guest' ) : $context->roles;
	}
}
