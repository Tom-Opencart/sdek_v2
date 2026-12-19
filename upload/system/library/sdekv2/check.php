<?php
namespace SdekV2;

class Check {
	protected $sdek;
	protected $config;
	protected $statics;

	public function __construct($sdek) {
		$this->sdek = $sdek;
		$this->config = $this->sdek->config;

		$this->statics = new \Config();
		$this->statics->load('sdek_v2');
	}

	public function run($stand, $action, $params = []) {
		$stand = ($stand === 'test') ? 'test' : 'prod';

		$base = ($stand === 'test') ? $this->statics->get('api_url_test') : $this->statics->get('api_url');
		$login = trim((string)$this->config->get($this->sdek->getPrefix() . '_api_login'));
		$secret = trim((string)$this->config->get($this->sdek->getPrefix() . '_api_key'));

		if ($login === '' || $secret === '') {
			return [
				'action'     => $action,
				'stand'      => $stand,
				'http'       => 0,
				'time_ms'    => 0,
				'request'    => ['method' => '', 'url' => '', 'body' => null],
				'response'   => null,
				'curl_error' => 'API login or key is empty',
			];
		}

		if ($action === 'auth') {
			return $this->runAuth($base, $stand, $login, $secret);
		}

		$token = $this->fetchToken($base, $login, $secret, $stand, $action);

		if (empty($token['token'])) {
			return $token['result'];
		}

		if ($action === 'cities') {
			$query = [
				'city' => isset($params['city']) ? (string)$params['city'] : '',
				'size' => 10,
				'page' => 0,
			];

			if (!empty($params['country'])) {
				$query['country_codes'] = (string)$params['country'];
			}

			$query = http_build_query($query);

			$url = $base . 'location/cities?' . $query;

			return $this->runRequest($stand, $action, 'GET', $url, null, null, $token['token']);
		}

		if ($action === 'pvz') {
			$query = http_build_query([
				'city_code' => isset($params['city_code']) ? (int)$params['city_code'] : 0,
				'size'      => 20,
				'page'      => 0,
			]);

			$url = $base . 'deliverypoints?' . $query;

			return $this->runRequest($stand, $action, 'GET', $url, null, null, $token['token']);
		}

		if ($action === 'calculator') {
			$body = [
				'currency'      => 1,
				'lang'          => 'rus',
				'from_location' => ['code' => isset($params['from']) ? (int)$params['from'] : 0],
				'to_location'   => ['code' => isset($params['to']) ? (int)$params['to'] : 0],
				'packages'      => [[
					'weight' => (int)round((isset($params['weight']) ? (float)$params['weight'] : 0) * 1000),
					'length' => isset($params['length']) ? (int)$params['length'] : 10,
					'width'  => isset($params['width']) ? (int)$params['width'] : 10,
					'height' => isset($params['height']) ? (int)$params['height'] : 10,
				]],
			];

			$url = $base . 'calculator/tarifflist';

			return $this->runRequest($stand, $action, 'POST', $url, ['Content-Type: application/json'], json_encode($body, JSON_UNESCAPED_UNICODE), $token['token']);
		}

		if ($action === 'status') {
			$url = $base . 'orders/' . rawurlencode(isset($params['uuid']) ? (string)$params['uuid'] : '');

			return $this->runRequest($stand, $action, 'GET', $url, null, null, $token['token']);
		}

		return [
			'action'     => $action,
			'stand'      => $stand,
			'http'       => 0,
			'time_ms'    => 0,
			'request'    => ['method' => '', 'url' => '', 'body' => null],
			'response'   => null,
			'curl_error' => 'Unknown action',
		];
	}

	protected function runAuth($base, $stand, $login, $secret) {
		$url = $base . 'oauth/token';
		$body = [
			'grant_type'    => 'client_credentials',
			'client_id'     => $login,
			'client_secret' => $secret,
		];

		$result = $this->request('POST', $url, ['Content-Type: application/x-www-form-urlencoded'], http_build_query($body), 20);

		return [
			'action'     => 'auth',
			'stand'      => $stand,
			'http'       => $result['http'],
			'time_ms'    => $result['time_ms'],
			'request'    => [
				'method' => 'POST',
				'url'    => $url,
				'body'   => $this->mask($body),
			],
			'response'   => $this->mask($result['response']),
			'curl_error' => $result['curl_error'],
		];
	}

	protected function fetchToken($base, $login, $secret, $stand, $action) {
		$url = $base . 'oauth/token';
		$body = [
			'grant_type'    => 'client_credentials',
			'client_id'     => $login,
			'client_secret' => $secret,
		];

		$result = $this->request('POST', $url, ['Content-Type: application/x-www-form-urlencoded'], http_build_query($body), 20);

		$token = (is_array($result['response']) && isset($result['response']['access_token'])) ? (string)$result['response']['access_token'] : '';

		if ($token === '') {
			return [
				'token'  => '',
				'result' => [
					'action'     => $action,
					'stage'      => 'auth',
					'stand'      => $stand,
					'http'       => $result['http'],
					'time_ms'    => $result['time_ms'],
					'request'    => [
						'method' => 'POST',
						'url'    => $url,
						'body'   => $this->mask($body),
					],
					'response'   => $this->mask($result['response']),
					'curl_error' => $result['curl_error'],
				],
			];
		}

		return ['token' => $token, 'result' => null];
	}

	protected function runRequest($stand, $action, $method, $url, $headers, $body, $token) {
		$headers = array_merge((array)$headers, [
			'Authorization: Bearer ' . $token,
			'Accept: application/json',
		]);

		$result = $this->request($method, $url, $headers, $body, 20);

		$request = ['method' => $method, 'url' => $url, 'body' => null];

		if ($body !== null) {
			$decoded = json_decode($body, true);
			$request['body'] = $this->mask(is_array($decoded) ? $decoded : $body);
		}

		return [
			'action'     => $action,
			'stand'      => $stand,
			'http'       => $result['http'],
			'time_ms'    => $result['time_ms'],
			'request'    => $request,
			'response'   => $this->mask($result['response']),
			'curl_error' => $result['curl_error'],
		];
	}

	protected function request($method, $url, $headers = [], $body = null, $timeout = 20) {
		$start = microtime(true);

		$ch = curl_init();

		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_TIMEOUT, (int)$timeout);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

		if ($headers) {
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		}

		if ($body !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		}

		$raw = curl_exec($ch);
		$info = curl_getinfo($ch);
		$errno = curl_errno($ch);
		$error = curl_error($ch);

		curl_close($ch);

		$time_ms = (int)round((microtime(true) - $start) * 1000);

		$response = $raw;

		if (is_string($raw) && $raw !== '') {
			$decoded = json_decode($raw, true);

			if (json_last_error() === JSON_ERROR_NONE) {
				$response = $decoded;
			}
		}

		$http = isset($info['http_code']) ? (int)$info['http_code'] : 0;

		return [
			'http'       => $http,
			'time_ms'    => $time_ms,
			'response'   => ($raw === false && $http === 0) ? null : $response,
			'curl_error' => $errno ? $error : '',
		];
	}

	protected function mask($data) {
		if (is_array($data)) {
			$masked = [];

			foreach ($data as $key => $value) {
				if (is_string($key) && preg_match('/^(access_token|refresh_token|token|secret|password|api[_-]?key|api[_-]?login|client[_-]?id|client[_-]?secret|login)$/i', $key)) {
					$masked[$key] = '***';
				} else {
					$masked[$key] = $this->mask($value);
				}
			}

			return $masked;
		}

		if (is_object($data)) {
			return $this->mask((array)$data);
		}

		return $data;
	}
}
