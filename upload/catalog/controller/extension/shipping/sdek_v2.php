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
		if ($this->config->get($this->sdek->getPrefix() . '_status') && isset($this->request->get['route']) && in_array((string)$this->request->get['route'], $this->statics->get('checkouts'))) {
			if ($this->config->get($this->sdek->getPrefix() . '_map_status')) {
				$this->document->addScript($this->statics->get('map') . $this->config->get($this->sdek->getPrefix() . '_map_key'));
			}

			$this->document->addScript('catalog/view/javascript/' . $this->code . '/' . $this->code . '.js');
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
		if (isset($this->request->post['id']) && isset($this->request->post['type'])) {
			if (isset($this->request->get['token'])) {
				if (version_compare(VERSION, '2.3', '>=')){
					$this->db->query("DELETE FROM `" . DB_PREFIX . "api_session` WHERE TIMESTAMPADD(HOUR, 1, date_modified) < NOW()");

					$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "api` `a` LEFT JOIN `" . DB_PREFIX . "api_session` `as` ON (a.api_id = as.api_id) LEFT JOIN " . DB_PREFIX . "api_ip `ai` ON (as.api_id = ai.api_id) WHERE a.status = '1' AND as.token = '" . $this->db->escape($this->request->get['token']) . "' AND ai.ip = '" . $this->db->escape($this->request->server['REMOTE_ADDR']) . "'");

					if ($query->num_rows) {
						$this->session->start('api', $query->row['session_id']);

						$this->db->query("UPDATE `" . DB_PREFIX . "api_session` SET date_modified = NOW() WHERE api_session_id = '" . (int)$query->row['api_session_id'] . "'");
					}
				} elseif (version_compare(VERSION, '2.2', '>=') && version_compare(VERSION, '2.3', '<')){
					$this->db->query("DELETE FROM `" . DB_PREFIX . "api_session` WHERE TIMESTAMPADD(HOUR, 1, date_modified) < NOW()");

					$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "api` `a` LEFT JOIN `" . DB_PREFIX . "api_session` `as` ON (a.api_id = as.api_id) LEFT JOIN " . DB_PREFIX . "api_ip `ai` ON (as.api_id = ai.api_id) WHERE a.status = '1' AND as.token = '" . $this->db->escape($this->request->get['token']) . "' AND ai.ip = '" . $this->db->escape($this->request->server['REMOTE_ADDR']) . "'");

					if ($query->num_rows) {
						$this->session->start($query->row['session_id'], $query->row['session_name']);

						$this->db->query("UPDATE `" . DB_PREFIX . "api_session` SET date_modified = NOW() WHERE api_session_id = '" . (int)$query->row['api_session_id'] . "'");
					}
				} else {
					$this->db->query("DELETE FROM `" . DB_PREFIX . "api_session` WHERE TIMESTAMPADD(HOUR, 1, date_modified) < NOW()");

					$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "api` `a` LEFT JOIN `" . DB_PREFIX . "api_session` `as` ON (a.api_id = as.api_id) LEFT JOIN " . DB_PREFIX . "api_ip `ai` ON (as.api_id = ai.api_id) WHERE a.status = '1' AND as.token = '" . $this->db->escape($this->request->get['token']) . "' AND ai.ip = '" . $this->db->escape($this->request->server['REMOTE_ADDR']) . "'");

					if ($query->num_rows) {
						$this->session = new Session($query->row['session_id'], $query->row['session_name']);
						$this->registry->set('session', $this->session);

						$this->db->query("UPDATE `" . DB_PREFIX . "api_session` SET date_modified = NOW() WHERE api_session_id = '" . $query->row['api_session_id'] . "'");
					}
				}
			}

			if (isset($this->request->get['api_token'])) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "api_session` WHERE TIMESTAMPADD(HOUR, 1, date_modified) < NOW()");

				$api_query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "api` `a` LEFT JOIN `" . DB_PREFIX . "api_session` `as` ON (a.api_id = as.api_id) LEFT JOIN " . DB_PREFIX . "api_ip `ai` ON (a.api_id = ai.api_id) WHERE a.status = '1' AND `as`.`session_id` = '" . $this->db->escape($this->request->get['api_token']) . "' AND ai.ip = '" . $this->db->escape($this->request->server['REMOTE_ADDR']) . "'");

				if ($api_query->num_rows) {
					$this->session->start($this->request->get['api_token']);

					$this->db->query("UPDATE `" . DB_PREFIX . "api_session` SET `date_modified` = NOW() WHERE `api_session_id` = '" . (int)$api_query->row['api_session_id'] . "'");
				}
			}

			$this->session->data[$this->code][$this->request->post['type']] = $this->request->post['id'];
		}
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

				$hintContent = $title;
				$balloonContentHeader = $title;
				$balloonContentBody = '<a class="btn btn-primary btn-block sdek_set_point" onclick="' . $this->code . '_set_pickup_id(\'' . $id . '\', \'' . $type . '\');">' . $this->language->get('text_choose_pickup') . '</a>';
				$balloonContentBody .= '<i class="fa fa-map-marker fa-fw" style="color: green;"></i> ' . $point['address'];
				$balloonContentBody .= $point['number'] == '' ? '' : '<br><i class="fa fa-phone fa-fw" style="color: green;"></i> ' . $point['number'];
				$balloonContentBody .= $point['work_time'] == '' ? '' : '<br><i class="fa fa-clock-o fa-fw" style="color: green;"></i>' . $point['work_time'];
				$balloonContentBody .= '<br>' . ($point['allowed_cod'] ? '<i class="fa fa-rub fa-fw" style="color: green;"></i> ' . $this->language->get('text_cod') : '<i class="fa fa-money fa-fw" style="color: red;"></i> ' . $this->language->get('text_cod_no'));
				$balloonContentBody .= '<br>' . ($point['have_cash'] ? '<i class="fa fa-money fa-fw" style="color: green;"></i> ' . $this->language->get('text_pay') : '<i class="fa fa-money fa-fw" style="color: red;"></i> ' . $this->language->get('text_pay_no'));
				$balloonContentBody .= '<br>' . ($point['have_cashless'] ? '<i class="fa fa-credit-card fa-fw" style="color: green;"></i> ' . $this->language->get('text_card') : '<i class="fa fa-credit-card fa-fw" style="color: red;"></i> ' . $this->language->get('text_card_no'));
				$balloonContentBody .= '<br>' . ($point['is_dressing_room'] ? '<i class="fa fa-female fa-fw" style="color: green;"></i> ' . $this->language->get('text_dressing_room') : '<i class="fa fa-credit-card fa-fw" style="color: red;"></i> ' . $this->language->get('text_dressing_room_no'));
				$balloonContentBody .= $point['nearest_metro_station'] == '' ? '' : '<br><i class="fa fa-subway fa-fw" style="color: green;"></i> ' . $point['nearest_metro_station'];
				$balloonContentBody .= $point['nearest_station'] == '' ? '' : '<br><i class="fa fa-bus fa-fw" style="color: green;"></i> ' . $point['nearest_station'];
				$balloonContentBody .= $point['address_comment'] == '' ? '' : '<br><i class="fa fa-map-o fa-fw" style="color: green;"></i> ' . $point['address_comment'];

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
						'hintContent'          => $hintContent,
						'balloonContentHeader' => $balloonContentHeader,
						'balloonContentBody'   => $balloonContentBody,
					],
					'options' => [
						'preset' => $point['code'] == $this->session->data[$this->code][$type] ? 'islands#darkgreenDotIcon' : 'islands#darkgreenIcon',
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

		$this->load->model('checkout/order');

		foreach ($model->getUnappliedStatuses($order_id) as $status) {
			if (is_array($rules)) {
				foreach ($rules as $rule) {
					if (isset($rule['shipping_status']) && $rule['shipping_status'] === $status['code'] && !empty($rule['order_status'])) {
						$comment = strtr((string)(isset($rule['comment']) ? $rule['comment'] : ''), [
							'{order_id}'    => $order_id,
							'{cdek_number}' => $row ? $row['cdek_number'] : '',
							'{status}'      => $status['description'] !== '' ? $status['description'] : (isset($names[$status['code']]) ? $names[$status['code']] : $status['code']),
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

	public function addOrderAfter($route, $data = null, $order_id = null) {
		if ($order_id && isset($data[0]['shipping_code'])) {
			$this->syncExportOrder((int)$order_id, $data[0]['shipping_code']);
		}
	}

	public function editOrderAfter($route, $data = null) {
		if (isset($data[0]) && isset($data[1]['shipping_code'])) {
			$this->syncExportOrder((int)$data[0], $data[1]['shipping_code']);
		}
	}

}
