<?php

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('MeprBaseRealGateway')) {
	return; // MemberPress not active.
}

/**
 * MemberPress gateway for U.CASH Pay.
 * Scaffold - confirm method signatures against your MemberPress version.
 */
class MeprUcashPayGateway extends MeprBaseRealGateway {

	public static $gateway_id = 'ucashpay';

	public function __construct() {
		$this->name         = __('U.CASH Pay', 'memberpress-ucashpay');
		$this->description  = __('Pay with crypto or card via U.CASH Pay (non-custodial).', 'memberpress-ucashpay');
		$this->set_defaults();
		$this->capabilities = ['process-payments', 'process-refunds'];
	}

	public function load_settings() {
		$this->settings = (object) [
			'cloud_token'     => get_option('ucashpay_mp_cloud_token'),
			'webhook_secret'  => get_option('ucashpay_mp_webhook_secret'),
			'base_url'        => get_option('ucashpay_mp_base_url', 'https://pay.u.cash'),
		];
	}

	// Redirect the member to the hosted U.CASH Pay checkout.
	public function process_payment($txn) {
		$this->load_settings();
		$sdk = new UcashPayIntegration($this->settings->cloud_token, $this->settings->base_url);

		$r = $sdk->createCheckout(
			isset($txn->amount) ? $txn->amount : '',
			isset($txn->currency_code) ? $txn->currency_code : 'USD',
			isset($txn->id) ? $txn->id : 0,
			'Membership',
			isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : ''
		);

		if (!empty($r['ok']) && !empty($r['payment_url'])) {
			if (isset($txn->id)) {
				$txn->transnum = $r['transaction_id'] ?: $txn->transnum;
				$txn->store();
			}
			mepr_redirect($r['payment_url']);
		}

		throw new MeprGatewayException(__('Could not start U.CASH Pay checkout.', 'memberpress-ucashpay'));
	}

	// Settlement is confirmed by the webhook (see memberpress-ucashpay.php).
	public function record_payment() {
		return true;
	}

	public function process_refund($txn, $amount = null) {
		// Refunds are manual (on-chain); record a note.
		return true;
	}
}
