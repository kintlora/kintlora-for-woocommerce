<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kintlora_Return_Policy {
	public static function auto_approve_enabled() {
		return (bool) get_option( 'kintlora_auto_approve_enabled', 0 );
	}

	public static function instant_credit_enabled() {
		return self::auto_approve_enabled() && (bool) get_option( 'kintlora_allow_instant_credit', 1 );
	}

	public static function can_auto_approve( WC_Order $order, $return_amount ) {
		return self::auto_approve_enabled() && $order->is_paid() && $return_amount > 0
			&& $return_amount <= (float) get_option( 'kintlora_max_auto_amount', 50 );
	}
}
