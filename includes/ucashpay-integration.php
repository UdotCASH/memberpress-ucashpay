<?php

if (!defined('ABSPATH')) {
	exit;
}

/** Zero-dependency U.CASH Pay SDK (PHP 7.2+). Mirrors the shared PayUCashIntegration. */
class UcashPayIntegration {

	private $cloud_token;
	private $base_url;
	private $timeout = 25;

	public function __construct($cloud_token, $base_url = 'https://pay.u.cash') {
		$this->cloud_token = $cloud_token;
		$url = rtrim(trim((string) $base_url), '/');
		$url = preg_replace('#/(admin|ajax|api)\.php$#i', '', $url);
		$this->base_url = $url !== '' ? $url : 'https://pay.u.cash';
	}

	public function createCheckout($amount, $currency, $external_reference, $title = '', $redirect_url = '') {
		$post = http_build_query([
			'function'            => 'create-transaction',
			'amount'              => $amount,
			'currency_code'       => $currency,
			'cryptocurrency_code' => '',
			'external_reference'  => $external_reference,
			'title'               => $title,
			'redirect'            => $redirect_url,
			'cloud'               => $this->cloud_token,
			'idempotent'          => 1,
		]);
		$resp = $this->post('/payment/ajax.php', $post);
		if (!is_array($resp)) {
			return ['ok' => false, 'payment_url' => '', 'transaction_id' => 0];
		}
		$link = '';
		$txn  = 0;
		if (isset($resp['response']) && is_array($resp['response'])) {
			foreach ($resp['response'] as $v) {
				if ($link === '' && is_string($v) && (strpos($v, 'https://') === 0 || strpos($v, 'http://') === 0)) {
					$link = $v;
				}
				if ($txn === 0 && (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v > 0) {
					$txn = (int) $v;
				}
			}
		}
		return ['ok' => !empty($resp['success']), 'payment_url' => $link, 'transaction_id' => $txn];
	}

	public function verifyWebhook($raw_body, $signature_header, $webhook_secret) {
		$parts = [];
		foreach (explode(',', (string) $signature_header) as $chunk) {
			$kv = explode('=', $chunk, 2);
			if (count($kv) === 2) {
				$parts[$kv[0]] = $kv[1];
			}
		}
		if (!isset($parts['t'], $parts['v1']) || abs(time() - (int) $parts['t']) > 300) {
			return ['verified' => false, 'error' => 'signature timestamp missing or expired (>300s)'];
		}
		$expected = hash_hmac('sha256', $parts['t'] . '.' . $raw_body, $webhook_secret);
		if (!hash_equals($expected, $parts['v1'])) {
			return ['verified' => false, 'error' => 'invalid HMAC signature'];
		}
		return ['verified' => true, 'transaction' => json_decode($raw_body, true)];
	}

	private function post($path, $post_data) {
		$ch = curl_init($this->base_url . $path);
		curl_setopt_array($ch, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $post_data,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => $this->timeout,
			CURLOPT_SSL_VERIFYPEER => true,
		]);
		$res = curl_exec($ch);
		curl_close($ch);
		return $res ? json_decode($res, true) : null;
	}
}
