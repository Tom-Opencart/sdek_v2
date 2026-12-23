<?php
class ControllerExtensionShippingSdekV2 extends Controller {
	private $code = false;
	private $statics = false;
	private $sdek = false;

	public function __construct($registry) {
		$this->registry = $registry;

		$this->code = basename(__FILE__, '.php');

		$this->statics = new \Config();
		$this->statics->load($this->code);

		$this->sdek = new SdekV2\Core($this->registry, $this->code, $this->statics->get('type'));
	}

	public function addCheckoutJs(&$route, &$data = null, &$output = null) {
		$prefix = $this->sdek->getPrefix();

		if (!$this->config->get($prefix . '_status')) {
			return;
		}

		$current_route = isset($this->request->get['route']) ? (string)$this->request->get['route'] : '';

		if (!$this->isCheckoutRoute($current_route)) {
			return;
		}

		$this->document->addScript($this->statics->get('map') . $this->config->get($prefix . '_map_key'));

		$relative = 'catalog/view/javascript/' . $this->code . '/' . $this->code . '.js';
		$absolute = DIR_APPLICATION . 'view/javascript/' . $this->code . '/' . $this->code . '.js';
		$revision = is_file($absolute) ? filemtime($absolute) : $this->statics->get('version');

		$this->document->addScript($relative . '?v=' . $revision);
	}

	protected function isCheckoutRoute($route) {
		if ($route === '') {
			return false;
		}

		foreach ((array)$this->statics->get('checkout_routes') as $pattern) {
			if (preg_match($pattern, $route)) {
				return true;
			}
		}

		return false;
	}

	public function shippingMethodDescription(&$route, &$data, &$output) {
		if (!$this->config->get($this->sdek->getPrefix() . '_status') || empty($data['shipping_methods']) || !is_array($data['shipping_methods'])) {
			return;
		}

		foreach ($data['shipping_methods'] as $method) {
			if (empty($method['quote']) || !is_array($method['quote'])) {
				continue;
			}

			foreach ($method['quote'] as $quote) {
				if (empty($quote['description']) || empty($quote['code']) || strpos($quote['code'], $this->code . '.') !== 0) {
					continue;
				}

				$needle = $quote['title'] . ' - ' . $quote['text'] . '</label>';

				if (strpos($output, $needle) !== false) {
					$replace = $quote['title'] . ' - ' . $quote['text'] . '<br /><small>' . $quote['description'] . '</small></label>';

					$output = str_replace($needle, $replace, $output);
				}
			}
		}
	}

	public function validatePickup(&$route, &$args = null) {
		if (!$this->config->get($this->sdek->getPrefix() . '_status') || !isset($this->request->post['shipping_method'])) {
			return null;
		}

		$parts = explode('.', (string)$this->request->post['shipping_method']);

		if ($parts[0] != $this->code || !isset($parts[1])) {
			return null;
		}

		$segments = explode('_', $parts[1]);
		$tariff = isset($segments[2]) ? (string)(int)$segments[2] : '';
		$type = '';

		if (in_array($tariff, (array)$this->statics->get('variants_pvz'), true)) {
			$type = 'pvz';
		} elseif (in_array($tariff, (array)$this->statics->get('variants_postamat'), true)) {
			$type = 'postamat';
		}

		if ($type == '' || !empty($this->session->data[$this->code][$type])) {
			return null;
		}

		$this->load->language($this->sdek->getRoute());

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['error' => ['warning' => $this->language->get('error_pickup')]]));

		return false;
	}

	public function cleanConfirmTitle(&$route, &$args = null) {
		if (empty($this->session->data['shipping_method']['title']) || empty($this->session->data['shipping_method']['code'])) {
			return;
		}

		if (strpos((string)$this->session->data['shipping_method']['code'], $this->code . '.') !== 0) {
			return;
		}

		$cost = isset($this->session->data['shipping_method']['cost']) ? $this->session->data['shipping_method']['cost'] : 0;
		$plain = $this->sdek->getOrderShippingTitle($this->session->data['shipping_method']['title'], $this->session->data['shipping_method']['code'], $cost);

		if ($plain !== '') {
			$this->session->data['shipping_method']['title'] = $plain;
		}
	}

	public function setPickupId() {
		if (!$this->config->get($this->sdek->getPrefix() . '_status') || !isset($this->request->post['id']) || !isset($this->request->post['type'])) {
			return;
		}

		$type = (string)$this->request->post['type'];

		if (!in_array($type, ['pvz', 'postamat'], true) || !is_scalar($this->request->post['id'])) {
			return;
		}

		$this->resumeApiSession();

		$old = isset($this->session->data[$this->code][$type]) ? (string)$this->session->data[$this->code][$type] : '';
		$new = trim((string)$this->request->post['id']);
		$city_code = isset($this->session->data[$this->code]['to_city']) ? (int)$this->session->data[$this->code]['to_city'] : 0;

		if ($new === '') {
			$this->session->data[$this->code][$type] = false;

			return;
		}

		if (!preg_match('/^[\w-]{1,40}$/u', $new)) {
			return;
		}

		if ($city_code <= 0) {
			$this->session->data[$this->code][$type] = $new;

			return;
		}

		$this->load->model($this->sdek->getRoute());

		$model = $this->{$this->sdek->getModel()};
		$new_address = $model->getPointAddress($city_code, $new, $type);

		if ($new_address === '') {
			return;
		}

		$this->session->data[$this->code][$type] = $new;

		if ($old !== $new) {
			$this->updateSessionTitles($type, $old !== '' ? $model->getPointAddress($city_code, $old) : '', $new_address);
		}
	}

	protected function updateSessionTitles($type, $old_address, $new_address) {
		if (isset($this->session->data['shipping_method']['code'], $this->session->data['shipping_method']['title'])) {
			$this->session->data['shipping_method']['title'] = $this->getTitleWithPoint($this->session->data['shipping_method'], $type, $old_address, $new_address);
		}

		if (empty($this->session->data['shipping_methods'][$this->code]['quote']) || !is_array($this->session->data['shipping_methods'][$this->code]['quote'])) {
			return;
		}

		foreach ($this->session->data['shipping_methods'][$this->code]['quote'] as $key => $quote) {
			if (isset($quote['code'], $quote['title'])) {
				$this->session->data['shipping_methods'][$this->code]['quote'][$key]['title'] = $this->getTitleWithPoint($quote, $type, $old_address, $new_address);
			}
		}
	}

	protected function getTitleWithPoint($quote, $type, $old_address, $new_address) {
		$title = (string)$quote['title'];
		$prefix = $this->code . '.' . $this->code . '_';

		if (strpos((string)$quote['code'], $prefix) !== 0) {
			return $title;
		}

		$variant = substr((string)$quote['code'], strlen($prefix));

		if (!in_array($variant, (array)$this->statics->get('variants_' . $type), true)) {
			return $title;
		}

		if ($old_address !== '' && strpos($title, $old_address) !== false) {
			return str_replace($old_address, $new_address, $title);
		}

		if (strpos($title, $new_address) !== false || strpos((string)$this->config->get($this->sdek->getPrefix() . '_quote_title_' . $variant), '{{address') === false) {
			return $title;
		}

		return $title . ' ' . $new_address;
	}

	public function pickupState() {
		$json = ['html' => '', 'code' => '', 'type' => '', 'active' => '', 'address' => '', 'city_code' => 0];

		$this->response->addHeader('Content-Type: application/json');

		if (!$this->config->get($this->sdek->getPrefix() . '_status') || empty($this->request->post['code'])) {
			$this->response->setOutput(json_encode($json));

			return;
		}

		$code = (string)$this->request->post['code'];
		$parts = explode('.', $code);

		if (!isset($parts[1]) || $parts[0] !== $this->code) {
			$this->response->setOutput(json_encode($json));

			return;
		}

		$segments = explode('_', $parts[1]);
		$variant = isset($segments[2]) ? (string)(int)$segments[2] : '';
		$type = '';

		if ($variant !== '' && in_array($variant, (array)$this->statics->get('variants_pvz'), true)) {
			$type = 'pvz';
		} elseif ($variant !== '' && in_array($variant, (array)$this->statics->get('variants_postamat'), true)) {
			$type = 'postamat';
		}

		if ($type === '') {
			$this->response->setOutput(json_encode($json));

			return;
		}

		$json['code'] = $code;
		$json['type'] = $type;

		$city_code = isset($this->session->data[$this->code]['to_city']) ? (int)$this->session->data[$this->code]['to_city'] : 0;

		if ($city_code <= 0) {
			$this->response->setOutput(json_encode($json));

			return;
		}

		$this->load->language($this->sdek->getRoute());
		$this->load->model($this->sdek->getRoute());

		$model = $this->{$this->sdek->getModel()};
		$points = $model->getPoints($city_code);
		$active = isset($this->session->data[$this->code][$type]) ? (string)$this->session->data[$this->code][$type] : '';
		$address = $active !== '' ? (string)$model->getPointAddress($city_code, $active) : '';

		$json['city_code'] = $city_code;
		$json['active'] = $active;
		$json['address'] = $address;

		if (empty($points)) {
			$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));

			return;
		}

		$label = $this->language->get('text_pickup_point');
		$select = $this->sdek->getShippingSelect($type, $variant, $active, $points);
		$button = $this->sdek->getShippingButton($city_code, $variant, $type);

		$json['html'] = '<label>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</label>'
			. '<div class="sdek_v2_ocheckout_controls" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">' . $select . ' ' . $button . '</div>'
			. ($address !== '' ? '<div class="sdek_v2_ocheckout_address" style="margin-top:6px;">' . htmlspecialchars($address, ENT_QUOTES, 'UTF-8') . '</div>' : '');

		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	protected function resumeApiSession() {
		$legacy_token = isset($this->request->get['token']) ? (string)$this->request->get['token'] : '';
		$api_token = isset($this->request->get['api_token']) ? (string)$this->request->get['api_token'] : '';

		if ($legacy_token === '' && $api_token === '') {
			return;
		}

		$client_ip = isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '';

		$this->db->query("DELETE FROM `" . DB_PREFIX . "api_session` WHERE date_modified < DATE_SUB(NOW(), INTERVAL 1 HOUR)");

		if ($api_token !== '') {
			$session = $this->findApiSession('session_id', $api_token, $client_ip);

			if ($session) {
				$this->session->start($api_token);
				$this->markApiSession($session['api_session_id']);
			}

			return;
		}

		$session = $this->findApiSession('token', $legacy_token, $client_ip);

		if (!$session) {
			return;
		}

		if (version_compare(VERSION, '2.3', '>=')) {
			$this->session->start('api', $session['session_id']);
		} elseif (version_compare(VERSION, '2.2', '>=')) {
			$this->session->start($session['session_id'], $session['session_name']);
		} else {
			$this->session = new \Session($session['session_id'], $session['session_name']);
			$this->registry->set('session', $this->session);
		}

		$this->markApiSession($session['api_session_id']);
	}

	protected function findApiSession($token_field, $token, $client_ip) {
		$field = $token_field === 'token' ? 's.token' : 's.session_id';

		$query = $this->db->query("SELECT s.* FROM `" . DB_PREFIX . "api_session` s INNER JOIN `" . DB_PREFIX . "api` a ON a.api_id = s.api_id INNER JOIN `" . DB_PREFIX . "api_ip` i ON i.api_id = a.api_id WHERE a.status = '1' AND " . $field . " = '" . $this->db->escape($token) . "' AND i.ip = '" . $this->db->escape($client_ip) . "' LIMIT 1");

		if (!$query->num_rows) {
			return null;
		}

		$row = $query->row;

		if (!isset($row['session_name'])) {
			$row['session_name'] = '';
		}

		return $row;
	}

	protected function markApiSession($api_session_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . "api_session` SET date_modified = NOW() WHERE api_session_id = '" . (int)$api_session_id . "'");
	}

	public function getMap() {
		if (!$this->config->get($this->sdek->getPrefix() . '_status') || !isset($this->request->post['variants']) || !isset($this->request->post['city_code']) || !is_scalar($this->request->post['variants']) || !is_scalar($this->request->post['city_code'])) {
			return;
		}

		$variants = explode(',', (string)$this->request->post['variants']);
		$city_code = (int)$this->request->post['city_code'];

		if ($city_code <= 0) {
			return;
		}

		$pvz_status = false;
		$postamat_status = false;
		$map = [
			'data' => [
				'type'     => 'FeatureCollection',
				'features' => [],
			],
			'controls' => ['zoomControl', 'fullscreenControl'],
			'delivery' => [],
		];

		$this->load->language($this->sdek->getRoute());
		$this->load->model($this->sdek->getRoute());

		foreach ($variants as $variant) {
			$variant_part = explode('.', (string)$variant);
			$variant_segments = isset($variant_part[1]) ? explode('_', $variant_part[1]) : [];
			$variant_code = isset($variant_segments[2]) ? (string)(int)$variant_segments[2] : '';

			if ($variant_code !== '' && in_array($variant_code, (array)$this->statics->get('variants_pvz'), true)) {
				$pvz_status = true;
			} elseif ($variant_code !== '' && in_array($variant_code, (array)$this->statics->get('variants_postamat'), true)) {
				$postamat_status = true;
			}
		}

		if (!$pvz_status && !$postamat_status) {
			return;
		}

		$points = $this->{$this->sdek->getModel()}->getPoints($city_code);

		if (empty($points)) {
			return;
		}

		foreach ($points as $point) {
			$type = '';
			$icon = '';

			if ($point['type'] == 'PVZ') {
				$type = 'pvz';
				$icon = 'home';
			} elseif ($point['type'] == 'POSTAMAT') {
				$type = 'postamat';
				$icon = 'cubes';
			}

			if ($type === '') {
				continue;
			}

			$raw_id = (string)$point['code'];
			$id = htmlspecialchars($raw_id, ENT_QUOTES, 'UTF-8');
			$address = htmlspecialchars((string)$point['address'], ENT_QUOTES, 'UTF-8');
			$id_js = htmlspecialchars(addslashes($raw_id), ENT_QUOTES, 'UTF-8');
			$title = '<i class="fa fa-' . $icon . '" aria-hidden="true"></i> ' . $address . ' <span class="label label-default">' . $id . '</span>';
			$link = '<a class="btn btn-primary btn-block sdek_set_point" onclick="' . $this->code . '_set_pickup_id(\'' . $id_js . '\', \'' . $type . '\');">' . $this->language->get('text_choose_pickup') . '</a>';
			$address_line = '<i class="fa fa-map-marker fa-fw" style="color: green;"></i> ' . $address;
			$details = [];

			if (!empty($point['number'])) {
				$details[] = '<i class="fa fa-phone fa-fw" style="color: green;"></i> ' . htmlspecialchars((string)$point['number'], ENT_QUOTES, 'UTF-8');
			}

			if (!empty($point['work_time'])) {
				$details[] = '<i class="fa fa-clock-o fa-fw" style="color: green;"></i>' . htmlspecialchars((string)$point['work_time'], ENT_QUOTES, 'UTF-8');
			}

			$details[] = $this->getPointFlag('rub', $point['allowed_cod'], $this->language->get('text_cod'), $this->language->get('text_cod_no'));
			$details[] = $this->getPointFlag('money', $point['have_cash'], $this->language->get('text_pay'), $this->language->get('text_pay_no'));
			$details[] = $this->getPointFlag('credit-card', $point['have_cashless'], $this->language->get('text_card'), $this->language->get('text_card_no'));
			$details[] = $point['is_dressing_room']
				? '<i class="fa fa-female fa-fw" style="color: green;"></i> ' . $this->language->get('text_dressing_room')
				: '<i class="fa fa-credit-card fa-fw" style="color: red;"></i> ' . $this->language->get('text_dressing_room_no');

			if (!empty($point['nearest_metro_station'])) {
				$details[] = '<i class="fa fa-subway fa-fw" style="color: green;"></i> ' . htmlspecialchars((string)$point['nearest_metro_station'], ENT_QUOTES, 'UTF-8');
			}

			if (!empty($point['nearest_station'])) {
				$details[] = '<i class="fa fa-bus fa-fw" style="color: green;"></i> ' . htmlspecialchars((string)$point['nearest_station'], ENT_QUOTES, 'UTF-8');
			}

			if (!empty($point['address_comment'])) {
				$details[] = '<i class="fa fa-map-o fa-fw" style="color: green;"></i> ' . htmlspecialchars((string)$point['address_comment'], ENT_QUOTES, 'UTF-8');
			}

			$balloonContentBody = $link . $address_line . '<br>' . implode('<br>', $details);
			$selected = isset($this->session->data[$this->code][$type]) ? (string)$this->session->data[$this->code][$type] : '';

			$map['data']['features'][] = [
				'type'     => 'Feature',
				'id'       => $raw_id,
				'geometry' => [
					'type'        => 'Point',
					'coordinates' => [
						(float)$point['latitude'],
						(float)$point['longitude'],
					],
				],
				'properties' => [
					'hintContent'          => $title,
					'balloonContentHeader' => $title,
					'balloonContentBody'   => $balloonContentBody,
				],
				'options' => [
					'preset' => $raw_id == $selected ? 'islands#darkgreenDotIcon' : 'islands#darkgreenIcon',
				],
				'params' => [
					'code' => $type,
				],
			];

			$map['delivery'][$type] = [
				'code'    => $type,
				'content' => '<i class="fa fa-' . $icon . '" aria-hidden="true" id="' . $this->code . '_filter_' . $type . '"></i> ' . $this->language->get('text_filter_' . $type),
				'title'   => $this->language->get('text_filter_' . $type),
			];
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($map, JSON_UNESCAPED_UNICODE));
	}

	protected function getPointFlag($icon, $enabled, $enabled_text, $disabled_text) {
		$color = $enabled ? 'green' : 'red';

		return '<i class="fa fa-' . $icon . ' fa-fw" style="color: ' . $color . ';"></i> ' . ($enabled ? $enabled_text : $disabled_text);
	}

	protected function syncExportOrder($order_id, $shipping_code) {
		$code = explode('.', (string)$shipping_code);

		$this->load->model($this->sdek->getRoute());

		$model = $this->{$this->sdek->getModel()};

		if ($code[0] != $this->code) {
			$model->deleteExportOrder($order_id);

			return;
		}

		$segments = isset($code[1]) ? explode('_', $code[1]) : [];
		$tariff = isset($segments[2]) ? (int)$segments[2] : 0;
		$point = in_array((string)$tariff, (array)$this->statics->get('variants_pvz'), true) ? 'pvz' : (in_array((string)$tariff, (array)$this->statics->get('variants_postamat'), true) ? 'postamat' : '');
		$session = isset($this->session->data[$this->code]) ? $this->session->data[$this->code] : [];

		$export = [
			'order_id'  => $order_id,
			'from_city' => isset($session['from_city']) ? $session['from_city'] : null,
			'to_city'   => isset($session['to_city']) ? $session['to_city'] : null,
			'tariff'    => $tariff,
			'pvz'       => $point !== '' && isset($session[$point]) ? $session[$point] : null,
			'weight'    => isset($session['weight']) ? (int)$session['weight'] : null,
		];

		$row = $model->getExportOrder($order_id);

		if ($row) {
			foreach (['from_city' => 'from_location_code', 'to_city' => 'to_location_code', 'weight' => 'weight'] as $key => $column) {
				if (empty($export[$key])) {
					$export[$key] = $row[$column];
				}
			}

			if ($point !== '' && empty($export['pvz']) && (int)$row['tariff_code'] === $tariff && (int)$row['to_location_code'] === (int)$export['to_city']) {
				$export['pvz'] = $row['delivery_point'];
			}

			$model->updateExportOrder($export);
		} else {
			$model->addExportOrder($export);
		}
	}

	protected function checkCronKey() {
		$key = (string)$this->config->get($this->sdek->getPrefix() . '_cron_key');

		return $key !== '' && isset($this->request->get['cron_key']) && is_scalar($this->request->get['cron_key']) && hash_equals($key, (string)$this->request->get['cron_key']);
	}

	protected function deleteCdekOrder($api, $uuid) {
		$uuid = trim((string)$uuid);

		if ($uuid === '') {
			return '';
		}

		$result = $api->deleteOrder($uuid);

		if ($this->sdek->isEntityNotFound($result)) {
			return '';
		}

		if (($result['http'] < 200 || $result['http'] >= 300) && $result['http'] != 404) {
			return $result['errors'] ? implode('; ', $result['errors']) : 'HTTP ' . $result['http'];
		}

		if ($result['http'] == 404) {
			return '';
		}

		$last_error = '';

		for ($i = 0; $i < 20; $i++) {
			if ($i > 0) {
				usleep(500000);
			}

			$check = $api->getOrder($uuid);

			if ($this->sdek->isEntityNotFound($check) || $check['http'] == 404) {
				return '';
			}

			if (!empty($check['errors'])) {
				$last_error = implode('; ', $check['errors']);
			} elseif ($check['http'] != 200) {
				$last_error = 'HTTP ' . $check['http'];
			} else {
				$last_error = '';
			}
		}

		$wait_error = (string)$this->language->get('error_order_delete_wait');

		return $last_error !== '' ? $last_error : ($wait_error !== '' ? $wait_error : 'CDEK order deletion timeout');
	}

	protected function applyStatuses($order_id) {
		$prefix = $this->sdek->getPrefix();
		$model = $this->{$this->sdek->getModel()};
		$rules = $this->config->get($prefix . '_trackings');
		$names = $this->statics->get('order_statuses');
		$row = $model->getExportOrder($order_id);
		$cdek_number = $row ? trim((string)$row['cdek_number']) : '';
		$pvz_code = $row ? trim((string)$row['delivery_point']) : '';
		$tracking_url = $cdek_number !== '' ? 'https://www.cdek.ru/ru/tracking/?order_id=' . rawurlencode($cdek_number) : '';
		$pvz_address = $pvz_code !== '' ? trim($model->getPointAddress((int)$row['to_location_code'], $pvz_code)) : '';

		$this->load->model('checkout/order');

		foreach ($model->getUnappliedStatuses($order_id) as $status) {
			if (is_array($rules)) {
				foreach ($rules as $rule) {
					if (isset($rule['shipping_status']) && $rule['shipping_status'] === $status['code'] && !empty($rule['order_status'])) {
						$comment = strtr((string)(isset($rule['comment']) ? $rule['comment'] : ''), [
							'{order_id}'     => $order_id,
							'{cdek_number}'  => $cdek_number,
							'{tracking_url}' => $tracking_url,
							'{pvz_code}'     => $pvz_code,
							'{pvz_address}'  => $pvz_address,
							'{status}'       => $status['description'] !== '' ? $status['description'] : (isset($names[$status['code']]) ? $names[$status['code']] : $status['code']),
							'{city}'         => $status['city_name'],
							'{date}'         => $status['date'],
						]);

						$this->model_checkout_order->addOrderHistory($order_id, (int)$rule['order_status'], $comment, !empty($rule['notify']));
					}
				}
			}

			$model->markStatusApplied($status['state_id']);
		}
	}

	public function trackOrderStatus() {
		if (!$this->checkCronKey()) {
			return;
		}

		$this->load->language($this->sdek->getRoute());

		$prefix = $this->sdek->getPrefix();
		$days = (int)$this->config->get($prefix . '_update_day');

		$this->load->model($this->sdek->getRoute());

		$model = $this->{$this->sdek->getModel()};
		$api = new SdekV2\Api($this->sdek);
		$names = $this->statics->get('order_statuses');
		$count = 0;
		$errors = [];

		foreach ($model->getTrackingOrders($this->config->get($prefix . '_update_statuses'), $days > 0 ? $days : 30, 100, (int)$this->statics->get('track_interval_hours')) as $row) {
			$result = $api->getOrder($row['uuid']);
			$creation_errors = $this->sdek->getCreationErrors($result);

			if ($creation_errors) {
				$delete_error = $this->deleteCdekOrder($api, $row['uuid']);

				if ($delete_error === '') {
					$model->cleanOrder($row['order_id']);
					$errors[] = sprintf($this->language->get('error_order'), $row['order_id'], implode('; ', $creation_errors));
				} else {
					$creation_errors[] = sprintf($this->language->get('error_order_delete'), $delete_error);
					$errors[] = sprintf($this->language->get('error_order'), $row['order_id'], implode('; ', $creation_errors));
				}

				$this->sdek->sendLog(0, 'orders/get', ['order_id' => $row['order_id'], 'uuid' => $row['uuid']], $creation_errors);
				continue;
			}

			if ($result['http'] == 200 && isset($result['body']['entity'])) {
				$entity = $result['body']['entity'];

				if (!empty($entity['cdek_number'])) {
					$model->setCdekNumber($row['order_id'], $entity['cdek_number']);
				}

				if (!empty($entity['statuses']) && is_array($entity['statuses'])) {
					foreach ($entity['statuses'] as $status) {
						if (isset($status['code']) && isset($status['date_time']) && empty($status['deleted'])) {
							if (!isset($status['name']) && isset($names[$status['code']])) {
								$status['name'] = $names[$status['code']];
							}

							$model->addOrderStatus($row['order_id'], $status);
						}
					}
				}
			}

			$model->setTracked($row['order_id']);

			$this->applyStatuses($row['order_id']);

			$count++;
		}

		$output = 'OK ' . $count;

		if ($errors) {
			$output .= "\nERROR: " . implode("\nERROR: ", $errors);
		}

		$this->response->setOutput($output);
	}

	public function refreshPoints() {
		if (!$this->checkCronKey()) {
			return;
		}

		$this->load->model($this->sdek->getRoute());

		$count = $this->{$this->sdek->getModel()}->refreshStalePoints(20);

		$this->response->setOutput('OK ' . $count);
	}

	public function webhook() {
		if (!$this->checkCronKey()) {
			return;
		}

		$event = json_decode(file_get_contents('php://input'), true);

		if (is_array($event) && isset($event['attributes']) && is_array($event['attributes'])) {
			$event['attributes'] = array_filter($event['attributes'], 'is_scalar');
		}

		if (!is_array($event) || !isset($event['type']) || $event['type'] != 'ORDER_STATUS' || empty($event['attributes']['code']) || !empty($event['attributes']['deleted'])) {
			return;
		}

		$this->load->language($this->sdek->getRoute());

		$attributes = $event['attributes'];

		$this->load->model($this->sdek->getRoute());

		$model = $this->{$this->sdek->getModel()};
		$row = $model->findOrderByEvent(isset($event['uuid']) && is_scalar($event['uuid']) ? (string)$event['uuid'] : '', isset($attributes['number']) ? (string)$attributes['number'] : '', isset($attributes['cdek_number']) ? (string)$attributes['cdek_number'] : '');

		if (!$row) {
			return;
		}

		$names = $this->statics->get('order_statuses');
		$code = strtoupper(trim((string)$attributes['code']));

		if ($code === 'INVALID' && empty($row['cdek_number']) && empty($attributes['cdek_number'])) {
			$uuid = !empty($row['uuid']) ? (string)$row['uuid'] : (isset($attributes['uuid']) ? (string)$attributes['uuid'] : '');

			if ($uuid !== '') {
				$api = new SdekV2\Api($this->sdek);
				$delete_error = $this->deleteCdekOrder($api, $uuid);

				if ($delete_error !== '') {
					$message = sprintf($this->language->get('error_order'), $row['order_id'], sprintf($this->language->get('error_order_delete'), $delete_error));
					$this->sdek->sendLog(0, 'webhook', $event, $message);
					$this->response->setOutput('ERROR: ' . $message);
					return;
				}
			}

			$model->cleanOrder($row['order_id']);

			$error = isset($names['INVALID']) ? $names['INVALID'] : 'INVALID';

			foreach (['reason', 'error'] as $key) {
				if (!empty($attributes[$key]) && is_scalar($attributes[$key])) {
					$value = trim((string)$attributes[$key]);

					if ($value !== '') {
						$error = $value;
						break;
					}
				}
			}

			$message = sprintf($this->language->get('error_order'), $row['order_id'], $error);

			$this->sdek->sendLog(0, 'webhook', $event, $error);

			$this->response->setOutput('ERROR: ' . $message);

			return;
		}

		if (!empty($attributes['cdek_number'])) {
			$model->setCdekNumber($row['order_id'], $attributes['cdek_number']);
		}

		$model->addOrderStatus($row['order_id'], [
			'code'      => $code,
			'name'      => isset($names[$code]) ? $names[$code] : '',
			'date_time' => $this->getEventDate($attributes, $event),
			'city'      => isset($attributes['city_name']) ? $attributes['city_name'] : '',
		]);

		$this->applyStatuses($row['order_id']);

		$this->response->setOutput('OK');
	}

	protected function getEventDate($attributes, $event) {
		foreach ([isset($attributes['status_date_time']) ? $attributes['status_date_time'] : '', isset($event['date_time']) ? $event['date_time'] : ''] as $date) {
			if (is_string($date) && $date !== '' && strtotime($date) !== false) {
				return $date;
			}
		}

		return 'now';
	}

	protected function cleanOrderShippingTitle($order_id, $data) {
		$shipping_code = isset($data['shipping_code']) ? (string)$data['shipping_code'] : '';
		$title = isset($data['shipping_method']) ? (string)$data['shipping_method'] : '';

		if (strpos($shipping_code, $this->code . '.') !== 0 && strpos($title, 'image/catalog/' . $this->code . '/') === false) {
			return;
		}

		$cost = 0;

		if (!empty($data['totals']) && is_array($data['totals'])) {
			foreach ($data['totals'] as $total) {
				if (isset($total['code']) && $total['code'] === 'shipping' && isset($total['value'])) {
					$cost += (float)$total['value'];
				}
			}
		}

		$plain = $this->sdek->getOrderShippingTitle($title, $shipping_code, $cost);

		if ($plain !== '' && $plain !== $title) {
			$this->db->query("UPDATE `" . DB_PREFIX . "order` SET shipping_method = '" . $this->db->escape($plain) . "' WHERE order_id = '" . (int)$order_id . "'");
		}

		if (!empty($data['totals']) && is_array($data['totals'])) {
			foreach ($data['totals'] as $total) {
				if (!isset($total['code']) || $total['code'] !== 'shipping' || empty($total['title'])) {
					continue;
				}

				$total_title = (string)$total['title'];
				$total_plain = $this->sdek->getOrderShippingTitle($total_title, $shipping_code, $cost);

				if ($total_plain !== '' && $total_plain !== $total_title) {
					$this->db->query("UPDATE `" . DB_PREFIX . "order_total` SET title = '" . $this->db->escape($total_plain) . "' WHERE order_id = '" . (int)$order_id . "' AND code = 'shipping'");
				}
			}
		}
	}

	public function addOrderAfter($route, $data = null, $order_id = null) {
		if ($order_id && isset($data[0]) && is_array($data[0])) {
			$this->cleanOrderShippingTitle((int)$order_id, $data[0]);

			if (isset($data[0]['shipping_code'])) {
				$this->syncExportOrder((int)$order_id, $data[0]['shipping_code']);
			}
		}
	}

	public function editOrderAfter($route, $data = null) {
		if (isset($data[0]) && isset($data[1]['shipping_code'])) {
			$this->cleanOrderShippingTitle((int)$data[0], $data[1]);
			$this->syncExportOrder((int)$data[0], $data[1]['shipping_code']);
		}
	}

}
