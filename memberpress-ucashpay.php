<?php
/**
 * Plugin Name: U.CASH Pay for MemberPress
 * Plugin URI: https://pay.u.cash
 * Description: Accept crypto + cards via U.CASH Pay as a MemberPress gateway. Non-custodial.
 * Version: 0.1.0
 * Author: UdotCASH
 * License: GPL2
 *
 * Status: integration scaffold. MemberPress gateway base-class method names and the
 * $txn object shape can vary by version - confirm against your installed MemberPress
 * and adjust process_payment()/record_payment() if needed.
 */

if (!defined('ABSPATH')) {
	exit;
}

define('UCASHPAY_MP_VERSION', '0.1.0');
require_once __DIR__ . '/includes/ucashpay-integration.php';

/* ---- Register the gateway path so MemberPress discovers the class ---- */
add_filter('mepr-gateway-paths', function ($paths) {
	$paths[] = __DIR__ . '/includes';
	return $paths;
});

/* ---- Webhook -> record a successful payment ---- */
add_action('rest_api_init', function () {
	register_rest_route('ucashpay-mp/v1', '/webhook', [
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function (WP_REST_Request $request) {
			$sdk = new UcashPayIntegration(get_option('ucashpay_mp_cloud_token'), get_option('ucashpay_mp_base_url', 'https://pay.u.cash'));
			$sig = $request->get_header('x-webhook-signature') ?: $request->get_header('x_webhook_signature');
			$r = $sdk->verifyWebhook($request->get_body(), $sig, get_option('ucashpay_mp_webhook_secret'));
			if (empty($r['verified'])) {
				return new WP_REST_Response(['error' => $r['error'] ?? 'failed'], 401);
			}
			$payload = $r['transaction'] ?? [];
			$tx      = $payload['transaction'] ?? $payload;
			$txn_id  = $tx['external_reference'] ?? 0;
			if ($txn_id && class_exists('MeprTransaction')) {
				$txn = new MeprTransaction((int) $txn_id);
				if (isset($txn->id) && $txn->id > 0) {
					$txn->status = MeprTransaction::$complete_str;
					$txn->transnum = $tx['id'] ?? $txn->transnum;
					$txn->store();
				}
			}
			return ['ok' => true];
		},
	]);
});
