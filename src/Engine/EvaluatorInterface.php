<?php
/**
 * Contract of the evaluator.
 *
 * @package Beziworld\PaymentRules
 */

namespace Beziworld\PaymentRules\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * An evaluator turns a context and rules into a Result.
 *
 * The bwpr_evaluator filter may replace the built-in evaluator with any
 * implementation of this interface, for example one that wraps it and
 * post-processes the result.
 */
interface EvaluatorInterface {

	/**
	 * Evaluates the rules for a context.
	 *
	 * @param Context                          $context   Purchase context.
	 * @param array<int, array<string, mixed>> $rules     Sanitised rules sorted by priority.
	 * @param array<int, string>               $available Gateway ids available before the rules, in display order.
	 */
	public function evaluate( Context $context, array $rules, array $available ): Result;
}
