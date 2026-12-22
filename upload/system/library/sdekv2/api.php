<?php
namespace SdekV2;

class Api {
	protected $sdek;
	protected $config;
	protected $statics;

	public function __construct($sdek) {
		$this->sdek = $sdek;
		$this->config = $this->sdek->config;

		$this->statics = new \Config();
		$this->statics->load('sdek_v2');
	}

	private function getClientId() {
		return trim($this->config->get($this->sdek->getPrefix() . '_api_login'));
	}

	private function getClientSecret() {
		return trim($this->config->get($this->sdek->getPrefix() . '_api_key'));
	}

	private function isTest() {
		return $this->getClientId() == 'wqGwiQx0gg8mLtiEKsUinjVSICCjtTEP' && $this->getClientSecret() == 'RmAmgvSgSl1yirlz9QupbzOJVqhCxcP5' ? true : false;
	}

	public function isTestMode() {
		return $this->isTest();
	}

	private function getUrl($method) {
		return $this->isTest() ? $this->statics->get('api_url_test') . $method : $this->statics->get('api_url') . $method;
	}

	private function isList($result) {
		return is_array($result) && ($result === [] || array_keys($result) === range(0, count($result) - 1));
	}

	private function getToken() {
		$token_key = $this->getUrl('') . '|' . $this->getClientId() . '|' . $this->getClientSecret();
		$data = $this->sdek->getCache('token', $token_key, true);

		if (is_array($data) && isset($data['token'], $data['expire']) && $data['expire'] > date('Y-m-d H:i:s')) {
			$token = $data['token'];
		} else {
			$params = [
				'grant_type'    => 'client_credentials',
				'client_id'     => $this->getClientId(),
				'client_secret' => $this->getClientSecret(),
			];

			$ch = curl_init();

			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
			curl_setopt($ch, CURLOPT_URL, ($this->isTest() ? $this->statics->get('api_url_test') : $this->statics->get('api_url')) . 'oauth/token');
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
			curl_setopt($ch, CURLOPT_TIMEOUT, 20);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
			curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

			$raw = curl_exec($ch);
			$result = is_string($raw) ? json_decode($raw, true) : null;
			$curl_error = curl_error($ch);
			$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

			curl_close($ch);

			if (isset($result['access_token'])) {
				$token = $result['access_token'];
				$expires_in = isset($result['expires_in']) ? (int)$result['expires_in'] : 3600;
				$date = new \DateTime('+' . max(60, $expires_in - 60) . ' seconds');
				$expire = $date->format('Y-m-d H:i:s');

				$this->sdek->sendLog(1, 'token', ['grant_type' => 'client_credentials'], 'Успешное получение токена api');

				$this->sdek->setCache('token', $token_key, ['token' => $token, 'expire' => $expire], true);
			} else {
				$this->sdek->sendLog(0, 'token', ['grant_type' => 'client_credentials'], ['http' => $http, 'curl' => $curl_error, 'body' => $result]);

				return;
			}
		}

		return $token;
	}

	public function getCities($params, $timeout = 0) {
		$method = 'location/cities';
		$url = $this->getUrl($method);
		$header = ['Authorization: Bearer ' . $this->getToken(), 'Accept: application/json'];

		$result = $this->sdek->sendCurl($method, $url, $params, $header, false, false, $timeout);

		if (!$this->isList($result)) {
			$result = false;
		}

		return $result;
	}

	public function suggestCities($name, $country_code = '', $timeout = 0) {
		$method = 'location/suggest/cities';
		$url = $this->getUrl($method);
		$header = ['Authorization: Bearer ' . $this->getToken(), 'Accept: application/json'];
		$params = ['name' => $name];

		if ($country_code != '') {
			$params['country_code'] = $country_code;
		}

		$result = $this->sdek->sendCurl($method, $url, $params, $header, false, false, $timeout);

		if (!$this->isList($result)) {
			$result = false;
		}

		return $result;
	}

	public function getPVZs($params, $timeout = 0) {
		$method = 'deliverypoints';
		$url = $this->getUrl($method);
		$header = ['Authorization: Bearer ' . $this->getToken(), 'Accept: application/json'];

		$result = $this->sdek->sendCurl($method, $url, $params, $header, false, false, $timeout);

		if (!$this->isList($result)) {
			$result = false;
		}

		return $result;
	}

	public function getCalculator($params) {
		$method = 'calculator/tarifflist';
		$url = $this->getUrl($method);
		$header = ['Authorization: Bearer ' . $this->getToken(), 'Accept: application/json', 'Content-Type: application/json'];

		$result = $this->sdek->sendCurl($method, $url, $params, $header, true);

		if (isset($result['error']) || empty($result['tariff_codes'])) {
			$result = false;
		} else {
			$result = $result['tariff_codes'];
		}

		return $result;
	}

	private function request($method, $http, $path, $body = null) {
		$token = $this->getToken();

		if (!$token) {
			return ['http' => 0, 'body' => null, 'errors' => ['token']];
		}

		$header = ['Authorization: Bearer ' . $token, 'Accept: application/json'];

		$ch = curl_init();

		curl_setopt($ch, CURLOPT_URL, $this->getUrl($path));
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $http);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

		if ($body !== null) {
			$header[] = 'Content-Type: application/json';

			curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
		}

		curl_setopt($ch, CURLOPT_HTTPHEADER, $header);

		$raw = curl_exec($ch);
		$info = curl_getinfo($ch);

		curl_close($ch);

		$pdf = isset($info['content_type']) && strpos($info['content_type'], 'application/pdf') === 0;
		$decoded = $pdf ? null : json_decode((string)$raw, true);
		$ok = $info['http_code'] >= 200 && $info['http_code'] < 300;

		$errors = [];

		if (is_array($decoded) && isset($decoded['requests'])) {
			foreach ($decoded['requests'] as $r) {
				if (!empty($r['errors'])) {
					foreach ($r['errors'] as $e) {
						$errors[] = isset($e['message']) ? $e['message'] : (isset($e['code']) ? $e['code'] : '');
					}
				}
			}
		}

		if (is_array($decoded) && isset($decoded['errors']) && is_array($decoded['errors'])) {
			foreach ($decoded['errors'] as $e) {
				$errors[] = is_array($e) ? (isset($e['message']) ? $e['message'] : (isset($e['code']) ? $e['code'] : '')) : (string)$e;
			}
		}

		$this->sdek->sendLog($ok && !$errors ? 1 : 0, $method, $body ? $body : [], $pdf ? true : ($decoded ? $decoded : (string)$raw));

		return ['http' => $info['http_code'], 'body' => $pdf ? $raw : $decoded, 'pdf' => $pdf, 'errors' => $errors];
	}

	public function createOrder($payload) {
		return $this->request('orders', 'POST', 'orders', $payload);
	}

	public function updateOrder($payload) {
		return $this->request('orders/update', 'PATCH', 'orders', $payload);
	}

	public function getOrder($uuid) {
		return $this->request('orders/get', 'GET', 'orders/' . rawurlencode($uuid));
	}

	public function deleteOrder($uuid) {
		return $this->request('orders/delete', 'DELETE', 'orders/' . rawurlencode($uuid));
	}

	public function createPrint($kind, $uuids, $copy_count, $format = 'A4') {
		$orders = [];

		foreach ($uuids as $uuid) {
			$orders[] = ['order_uuid' => $uuid];
		}

		$body = ['orders' => $orders, 'copy_count' => (int)$copy_count];

		if ($kind == 'barcodes') {
			$body['format'] = $format;
		}

		return $this->request('print/' . $kind, 'POST', 'print/' . $kind, $body);
	}

	public function getPrint($kind, $print_uuid) {
		return $this->request('print/' . $kind . '/get', 'GET', 'print/' . $kind . '/' . rawurlencode($print_uuid));
	}

	public function downloadPrint($kind, $print_uuid) {
		return $this->request('print/' . $kind . '/pdf', 'GET', 'print/' . $kind . '/' . rawurlencode($print_uuid) . '.pdf');
	}

	public function createIntake($payload) {
		return $this->request('intakes', 'POST', 'intakes', $payload);
	}

	public function getIntake($uuid) {
		return $this->request('intakes/get', 'GET', 'intakes/' . rawurlencode($uuid));
	}

	public function deleteIntake($uuid) {
		return $this->request('intakes/delete', 'DELETE', 'intakes/' . rawurlencode($uuid));
	}

	public function createWebhook($type, $url) {
		return $this->request('webhooks', 'POST', 'webhooks', ['type' => $type, 'url' => $url]);
	}

	public function getWebhooks() {
		return $this->request('webhooks/list', 'GET', 'webhooks');
	}

	public function deleteWebhook($uuid) {
		return $this->request('webhooks/delete', 'DELETE', 'webhooks/' . rawurlencode($uuid));
	}

}
