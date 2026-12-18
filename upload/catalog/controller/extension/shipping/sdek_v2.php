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

		if ($this->config->get($prefix . '_map_status')) {
			$this->document->addScript($this->statics->get('map') . $this->config->get($prefix . '_map_key'));
		}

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

	public function setPickupId() {
		if (!isset($this->request->post['id']) || !isset($this->request->post['type'])) {
			return;
		}

		$this->resumeApiSession();

		$type = (string)$this->request->post['type'];

		$this->session->data[$this->code][$type] = $this->request->post['id'];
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

		$query = $this->db->query("SELECT s.api_session_id, s.session_id, s.session_name FROM `" . DB_PREFIX . "api_session` s INNER JOIN `" . DB_PREFIX . "api` a ON a.api_id = s.api_id INNER JOIN `" . DB_PREFIX . "api_ip` i ON i.api_id = a.api_id WHERE a.status = '1' AND " . $field . " = '" . $this->db->escape($token) . "' AND i.ip = '" . $this->db->escape($client_ip) . "' LIMIT 1");

		return $query->num_rows ? $query->row : null;
	}

	protected function markApiSession($api_session_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . "api_session` SET date_modified = NOW() WHERE api_session_id = '" . (int)$api_session_id . "'");
	}

	public function getMap() {
		if (isset($this->request->post['variants']) && isset($this->request->post['city_code'])) {
			$variants = explode(',', $this->request->post['variants']);
			$pvz_status = false;
			$postamat_status = false;
			$pvzs = [];
			$postamats = [];
			$map['data']['type'] = 'FeatureCollection';
			$map['controls'] = ['zoomControl', 'fullscreenControl'];

			$this->load->language($this->sdek->getRoute());
			$this->load->model($this->sdek->getRoute());

			foreach ($variants as $variant) {
				$variant_part = explode('.', $variant);
				$variant_part = explode('_', $variant_part[1]);

				if (in_array((string)$variant_part[2], $this->statics->get('variants_pvz'))) {
					$pvz_status = true;
				} elseif (in_array((string)$variant_part[2], $this->statics->get('variants_postamat'))) {
					$postamat_status = true;
				}
			}

			if (!$pvz_status && !$postamat_status) {
				return;
			}

			$points = $this->{$this->sdek->getModel()}->getPoints($this->request->post['city_code']);

			if (empty($points)) {
				return;
			}

			foreach ($points as $point) {
				if ($point['type'] == 'PVZ') {
					$type = 'pvz';
					$icon = 'home';
				} elseif ($point['type'] == 'POSTAMAT') {
					$type = 'postamat';
					$icon = 'cubes';
				}

				$id = $point['code'];
				$title = '<i class="fa fa-' . $icon . '" aria-hidden="true"></i> ' . $point['address'] . ' <span class="label label-default">' . $id . '</span>';

				$link = '<a class="btn btn-primary btn-block sdek_set_point" onclick="' . $this->code . '_set_pickup_id(\'' . $id . '\', \'' . $type . '\');">' . $this->language->get('text_choose_pickup') . '</a>';
				$address_line = '<i class="fa fa-map-marker fa-fw" style="color: green;"></i> ' . $point['address'];
				$details = [];

				if (!empty($point['number'])) {
					$details[] = '<i class="fa fa-phone fa-fw" style="color: green;"></i> ' . $point['number'];
				}

				if (!empty($point['work_time'])) {
					$details[] = '<i class="fa fa-clock-o fa-fw" style="color: green;"></i>' . $point['work_time'];
				}

				$details[] = $this->getPointFlag('rub', $point['allowed_cod'], $this->language->get('text_cod'), $this->language->get('text_cod_no'));
				$details[] = $this->getPointFlag('money', $point['have_cash'], $this->language->get('text_pay'), $this->language->get('text_pay_no'));
				$details[] = $this->getPointFlag('credit-card', $point['have_cashless'], $this->language->get('text_card'), $this->language->get('text_card_no'));
				$details[] = $point['is_dressing_room']
					? '<i class="fa fa-female fa-fw" style="color: green;"></i> ' . $this->language->get('text_dressing_room')
					: '<i class="fa fa-credit-card fa-fw" style="color: red;"></i> ' . $this->language->get('text_dressing_room_no');

				if (!empty($point['nearest_metro_station'])) {
					$details[] = '<i class="fa fa-subway fa-fw" style="color: green;"></i> ' . $point['nearest_metro_station'];
				}

				if (!empty($point['nearest_station'])) {
					$details[] = '<i class="fa fa-bus fa-fw" style="color: green;"></i> ' . $point['nearest_station'];
				}

				if (!empty($point['address_comment'])) {
					$details[] = '<i class="fa fa-map-o fa-fw" style="color: green;"></i> ' . $point['address_comment'];
				}

				$balloonContentBody = $link . $address_line . '<br>' . implode('<br>', $details);

				$selected = isset($this->session->data[$this->code][$type]) ? $this->session->data[$this->code][$type] : '';

				$map['data']['features'][] = [
					'type'     => 'Feature',
					'id'       => $id,
					'geometry' => [
						'type'        => 'Point',
						'coordinates' => [
							(float)$point['latitude'],
							(float)$point['longitude'],
						]
					],
					'properties' => [
						'hintContent'          => $title,
						'balloonContentHeader' => $title,
						'balloonContentBody'   => $balloonContentBody,
					],
					'options' => [
						'preset' => $point['code'] == $selected ? 'islands#darkgreenDotIcon' : 'islands#darkgreenIcon',
					],
					'params' => [
						'code' => $type,
					]
				];

				$map['delivery'][$type] = [
					'code'    => $type,
					'content' => '<i class="fa fa-' . $icon . '" aria-hidden="true" id="' . $this->code . '_filter_' . $type . '"></i> ' . $this->language->get('text_filter_' . $type),
					'title'   => $this->language->get('text_filter_' . $type),
				];
			}

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($map));
		}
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

		$tariff = isset($code[1]) ? (int)explode('_', $code[1])[2] : 0;
		$point = in_array((string)$tariff, $this->statics->get('variants_pvz')) ? 'pvz' : 'postamat';
		$session = isset($this->session->data[$this->code]) ? $this->session->data[$this->code] : [];

		$export = [
			'order_id'  => $order_id,
			'from_city' => isset($session['from_city']) ? $session['from_city'] : null,
			'to_city'   => isset($session['to_city']) ? $session['to_city'] : null,
			'tariff'    => $tariff,
			'pvz'       => isset($session[$point]) ? $session[$point] : null,
			'weight'    => isset($session['weight']) ? (int)$session['weight'] : null,
		];

		if ($model->getExportOrder($order_id)) {
			$model->updateExportOrder($export);
		} else {
			$model->addExportOrder($export);
		}
	}

	protected function checkCronKey() {
		$key = (string)$this->config->get($this->sdek->getPrefix() . '_cron_key');

		return $key !== '' && isset($this->request->get['cron_key']) && hash_equals($key, (string)$this->request->get['cron_key']);
	}

	protected function applyStatuses($order_id) {
		$prefix = $this->sdek->getPrefix();
		$model = $this->{$this->sdek->getModel()};
		$rules = $this->config->get($prefix . '_trackings');
		$names = $this->statics->get('order_statuses');
		$row = $model->getExportOrder($order_id);
		$cdek_number = $row ? trim((string)$row['cdek_number']) : '';
		$tracking_url = $cdek_number !== '' ? 'https://www.cdek.ru/ru/tracking/?order_id=' . rawurlencode($cdek_number) : '';
		$pvz_code = $row ? trim((string)$row['delivery_point']) : '';
		$pvz_address = ($row && $pvz_code !== '') ? trim((string)$model->getPointAddress((int)$row['to_location_code'], $pvz_code)) : '';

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
							'{city}'        => $status['city_name'],
							'{date}'        => $status['date'],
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

		$prefix = $this->sdek->getPrefix();
		$days = (int)$this->config->get($prefix . '_update_day');

		$this->load->model($this->sdek->getRoute());

		$model = $this->{$this->sdek->getModel()};
		$api = new SdekV2\Api($this->sdek);
		$names = $this->statics->get('order_statuses');
		$count = 0;

		foreach ($model->getTrackingOrders($this->config->get($prefix . '_update_statuses'), $days > 0 ? $days : 30, 100, (int)$this->statics->get('track_interval_hours')) as $row) {
			$result = $api->getOrder($row['uuid']);

			if ($result['http'] == 200 && isset($result['body']['entity'])) {
				$entity = $result['body']['entity'];

				if (!empty($entity['cdek_number'])) {
					$model->setCdekNumber($row['order_id'], $entity['cdek_number']);
				}

				if (!empty($entity['statuses'])) {
					foreach ($entity['statuses'] as $status) {
						if (isset($status['code']) && isset($status['date_time'])) {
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

		$this->response->setOutput('OK ' . $count);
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

		if (!is_array($event) || !isset($event['type']) || $event['type'] != 'ORDER_STATUS' || empty($event['attributes']['code'])) {
			return;
		}

		$attributes = $event['attributes'];

		$this->load->model($this->sdek->getRoute());

		$model = $this->{$this->sdek->getModel()};
		$row = $model->findOrderByEvent(isset($attributes['number']) ? (string)$attributes['number'] : '', isset($attributes['cdek_number']) ? (string)$attributes['cdek_number'] : '');

		if (!$row) {
			return;
		}

		$names = $this->statics->get('order_statuses');

		if (!empty($attributes['cdek_number'])) {
			$model->setCdekNumber($row['order_id'], $attributes['cdek_number']);
		}

		$model->addOrderStatus($row['order_id'], [
			'code'      => $attributes['code'],
			'name'      => isset($names[$attributes['code']]) ? $names[$attributes['code']] : '',
			'date_time' => isset($attributes['status_date_time']) ? $attributes['status_date_time'] : (isset($event['date_time']) ? $event['date_time'] : 'now'),
			'city'      => isset($attributes['city_name']) ? $attributes['city_name'] : '',
		]);

		$this->applyStatuses($row['order_id']);

		$this->response->setOutput('OK');
	}

	protected function getPlainShippingTitle($title) {
		$title = (string)$title;

		if (strpos($title, '<') === false) {
			return $title;
		}

		$title = preg_replace('/<select\b[^>]*>.*?<\/select>/is', ' ', $title);
		$title = preg_replace('/<a\b[^>]*>.*?<\/a>/is', ' ', $title);
		$title = preg_replace('/<img\b[^>]*>/i', ' ', $title);
		$title = strip_tags($title);
		$title = html_entity_decode($title, ENT_QUOTES, 'UTF-8');
		$title = preg_replace('/[\s\x{00A0}]+/u', ' ', $title);

		return trim($title);
	}

	protected function cleanOrderShippingTitle($order_id, $data) {
		$shipping_code = isset($data['shipping_code']) ? (string)$data['shipping_code'] : '';
		$title = isset($data['shipping_method']) ? (string)$data['shipping_method'] : '';

		if (strpos($shipping_code, $this->code . '.') !== 0 && strpos($title, 'image/catalog/' . $this->code . '/') === false) {
			return;
		}

		$plain = $this->getPlainShippingTitle($title);

		if ($plain !== '' && $plain !== $title) {
			$this->db->query("UPDATE `" . DB_PREFIX . "order` SET shipping_method = '" . $this->db->escape($plain) . "' WHERE order_id = '" . (int)$order_id . "'");
		}

		if (!empty($data['totals']) && is_array($data['totals'])) {
			foreach ($data['totals'] as $total) {
				if (!isset($total['code']) || $total['code'] !== 'shipping' || empty($total['title'])) {
					continue;
				}

				$total_title = (string)$total['title'];
				$total_plain = $this->getPlainShippingTitle($total_title);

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
			$this->syncExportOrder((int)$data[0], $data[1]['shipping_code']);
		}
	}

}
