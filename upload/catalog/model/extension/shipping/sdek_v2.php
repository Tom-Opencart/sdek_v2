<?php
class ModelExtensionShippingSdekV2 extends Model {
	private $code = false;
	private $statics = false;
	private $sdek = false;
	private $api = false;

	private $total = 0;
	private $sub_total = 0;
	private $weight_total = 0;

	private $address = null;
	private $locator = null;
	private $pickup_city = null;
	private $pickup_city_name = null;
	private $shipping_city = null;

	private $params = null;
	private $points = [];
	private $active = null;

	public function __construct($registry) {
		$this->registry = $registry;

		$this->code = basename(__FILE__, '.php');

		$this->statics = new \Config();
		$this->statics->load($this->code);

		$this->sdek = new SdekV2\Core($this->registry, $this->code, $this->statics->get('type'));
		$this->api = new SdekV2\Api($this->sdek);
		$this->locator = new SdekV2\Locator($this->sdek, $this->api);
	}

	public function getQuote($address) {
		$method_data = [];
		$this->total = $this->cart->getTotal();
		$this->sub_total = $this->cart->getSubTotal();
		$weight = $this->cart->getWeight();
		$this->weight_total = $this->weight->convert($weight, $this->config->get('config_weight_class_id'), $this->config->get($this->sdek->getPrefix() . '_weight_class_id'));

		$stores = $this->config->get($this->sdek->getPrefix() . '_stores');

		if (!empty($stores) && is_array($stores) && !in_array((string)$this->config->get('config_store_id'), array_map('strval', $stores), true)) {
			return $method_data;
		}

		if (!$this->isAllowed($address)) {
			return $this->sdek->getShippingCap();
		}

		if ($this->config->get($this->sdek->getPrefix() . '_api_login') != ''
			&& $this->config->get($this->sdek->getPrefix() . '_api_key') != ''
			&& $this->config->get($this->sdek->getPrefix() . '_pickup_city') != ''
			&& isset($address['city'])
			&& $address['city'] != ''
		) {
			$this->address = $address;
			$this->pickup_city = $this->config->get($this->sdek->getPrefix() . '_pickup_city');
			$this->pickup_city_name = $this->config->get($this->sdek->getPrefix() . '_pickup_city_name');
			$this->shipping_city = $this->getShippingCity();

			$dimensions = $this->sdek->getShippingDimensions($this->cart->getProducts());
			$dimensions['weight'] *= 1000;

			$this->params = [
				'type'           => (int)$this->config->get($this->sdek->getPrefix() . '_order_type') == 2 ? 2 : 1,
				'currency'       => 1,
				'lang'           => 'rus',
				'from_location'  => [
					'code'       => $this->pickup_city,
				],
				'to_location'    => [
					'code'       => $this->shipping_city,
				],
				'packages'       => [
					[
						'weight' => (int)round($dimensions['weight']),
						'length' => (int)ceil($dimensions['length']),
						'width'  => (int)ceil($dimensions['width']),
						'height' => (int)ceil($dimensions['height']),
					]
				],
			];

			$send_days = (int)$this->config->get($this->sdek->getPrefix() . '_send_days');

			if ($send_days > 0) {
				$this->params['date'] = date('Y-m-d\T00:00:00O', strtotime('+' . $send_days . ' day'));
			}

			$this->session->data[$this->code]['from_city'] = $this->params['from_location']['code'];
			$this->session->data[$this->code]['to_city'] = $this->params['to_location']['code'];
			$this->session->data[$this->code]['weight'] = $this->params['packages'][0]['weight'];

			$results = (int)$this->shipping_city > 0 ? $this->getCost() : [];

			if (!empty($results)) {
				$method_data = $this->sdek->getShippingQuote($results, $this->points, $this->active);
			}
		}

		if (empty($method_data)) {
			$method_data = $this->sdek->getShippingCap();
		}

		return $method_data;
	}

	protected function isAllowed($address) {
		$prefix = $this->sdek->getPrefix();
		$min_weight = (float)$this->config->get($prefix . '_min_weight');
		$max_weight = (float)$this->config->get($prefix . '_max_weight');
		$min_total = (float)$this->config->get($prefix . '_min_total');
		$max_total = (float)$this->config->get($prefix . '_max_total');

		if ($min_weight > 0 && $this->weight_total < $min_weight) {
			return false;
		}

		if ($max_weight > 0 && $this->weight_total > $max_weight) {
			return false;
		}

		if ($min_total > 0 && $this->total < $min_total) {
			return false;
		}

		if ($max_total > 0 && $this->total > $max_total) {
			return false;
		}

		$excluded = (string)$this->config->get($prefix . '_excluded_cities');

		if ($excluded !== '' && isset($address['city'])) {
			if (in_array($this->sdek->normalizeCityName($address['city']), $this->sdek->parseCityList($excluded), true)) {
				return false;
			}
		}

		return true;
	}

	protected function getShippingCity() {
		$city = trim($this->address['city']);
		$zone = (int)$this->address['zone_id'];
		$iso_code_2 = isset($this->address['iso_code_2']) ? $this->address['iso_code_2'] : '';

		if ($iso_code_2 == '' && !empty($this->address['country_id'])) {
			$query = $this->db->query("SELECT iso_code_2 FROM `" . DB_PREFIX . "country` WHERE country_id = '" . (int)$this->address['country_id'] . "'");

			$iso_code_2 = $query->num_rows ? $query->row['iso_code_2'] : '';
		}

		$cache_key = $city . '_' . $zone . '_' . $iso_code_2 . '_' . (int)$this->config->get($this->sdek->getPrefix() . '_consider');
		$data = $this->sdek->getCache('city', $cache_key);

		if ($data === -1) {
			return 0;
		}

		if (!$data) {
			$data = $this->locator->findCity($city, $zone, $iso_code_2, (bool)$this->config->get($this->sdek->getPrefix() . '_consider'));

			if ($data) {
				$this->sdek->sendLog(1, 'city', ['city' => $city, 'zone_id' => $zone], $data);

				$this->sdek->setCache('city', $cache_key, $data);
			} else {
				$this->sdek->sendLog(0, 'city', ['city' => $city, 'zone_id' => $zone]);

				if ($data !== false) {
					$this->sdek->setCache('city', $cache_key, -1);
				}
			}
		}

		return (int)$data;
	}

	protected function getCost() {
		if ($this->sdek->isCalcDisabled()) {
			return $this->getShippingVariants($this->getUncalculatedTariffs());
		}

		$data = $this->sdek->getCache('calculate' . $this->getCacheName());

		if (!$data) {
			$data = $this->api->getCalculator($this->params);

			if ($data) {
				$this->sdek->setCache('calculate' . $this->getCacheName(), '', $data);
			}
		}

		if ($data) {
			return $this->getShippingVariants($data);
		}
	}

	protected function getUncalculatedTariffs() {
		$results = [];

		foreach ((array)$this->statics->get('variants') as $variant) {
			$results[] = [
				'tariff_code'  => (int)$variant['code'],
				'delivery_sum' => 0,
				'period_min'   => null,
				'period_max'   => null,
			];
		}

		return $results;
	}

	protected function getShippingVariants($results) {
		$data = [];
		$pvzs = [];
		$postamats = [];
		$points = [];
		$this->points = [];
		$this->active = [];

		foreach ($results as $result) {
			$type = '';
			$points = [];

			if (!$this->sdek->getShippingStatus($result['tariff_code'], $this->weight_total, $this->total, $this->address)) {
				continue;
			}

			if (in_array((string)$result['tariff_code'], $this->statics->get('variants_map'))) {
				$this->points = $this->getPoints($this->shipping_city);

				if (empty($this->points)) {
					continue;
				}

				if (empty($pvzs) && empty($postamats)) {
					foreach ($this->points as $point) {
						if ($point['type'] == 'PVZ') {
							$pvzs[] = $point;
						} elseif ($point['type'] == 'POSTAMAT') {
							$postamats[] = $point;
						}
					}
				}

				if (in_array((string)$result['tariff_code'], $this->statics->get('variants_pvz'))) {
					if (empty($pvzs)) {
						continue;
					}

					$type = 'pvz';
					$points = $pvzs;
				} else {
					if (empty($postamats)) {
						continue;
					}

					$type = 'postamat';
					$points = $postamats;
				}

				if (isset($this->session->data[$this->code][$type])) {
					foreach ($points as $point) {
						if ($point['code'] == $this->session->data[$this->code][$type]) {
							$this->active[$type]['code'] = $point['code'];
							$this->active[$type]['address'] = $point['address'];
							$this->active[$type]['address_full'] = $point['address_full'];
							$this->active[$type]['phone'] = $point['number'];
							$this->active[$type]['shedule'] = $point['work_time'];
						}
					}
				}

				if (!isset($this->active[$type]['code']) && count($points) == 1) {
					$this->active[$type]['code'] = $this->session->data[$this->code][$type] = $points[0]['code'];
					$this->active[$type]['address'] = $points[0]['address'];
					$this->active[$type]['address_full'] = $points[0]['address_full'];
					$this->active[$type]['phone'] = $points[0]['number'];
					$this->active[$type]['shedule'] = $points[0]['work_time'];
				}

				if (!isset($this->active[$type]['code'])) {
					$this->active[$type]['code'] = $this->session->data[$this->code][$type] = false;
					$this->active[$type]['address'] = false;
					$this->active[$type]['address_full'] = false;
					$this->active[$type]['phone'] = false;
					$this->active[$type]['shedule'] = false;
				}
			}

			$cost = $this->sdek->isCalcDisabled() ? ['cost' => 0] : $this->sdek->getShippingCost($result['tariff_code'], $result['delivery_sum'], $this->total, $this->sub_total, $this->weight_total, $this->address);

			$range = isset($result['delivery_date_range']) && is_array($result['delivery_date_range']) ? $result['delivery_date_range'] : [];

			$data[] = [
				'code'        => $result['tariff_code'],
				'title'       => $this->sdek->getShippingTitle($result['tariff_code'], $this->address['city'], $this->shipping_city, $result['period_min'], $result['period_max'], $type = 'title', $this->active, $this->statics->get('title_inputs'), $this->statics->get('point_fields'), $points, $range),
				'description' => $this->sdek->getShippingTitle($result['tariff_code'], $this->address['city'], $this->shipping_city, $result['period_min'], $result['period_max'], $type = 'description', $this->active, $this->statics->get('title_inputs'), $this->statics->get('point_fields'), $points, $range),
				'cost'        => $cost['cost'],
				'sort'        => $this->config->get($this->sdek->getPrefix() . '_sort_order_' . $result['tariff_code']),
			];
		}

		$keys = array_column($data, 'sort');
		array_multisort($keys, SORT_ASC, $data);

		return $this->sdek->getCheepShipping($data);
	}

	public function refreshStalePoints($limit) {
		$ttl = (int)$this->config->get($this->sdek->getPrefix() . '_points_ttl');
		$ttl = $ttl > 0 ? $ttl : 24;
		$count = 0;

		foreach ($this->locator->getStaleCities($ttl, (int)$limit) as $city_code) {
			if ($this->locator->refreshPoints($city_code, $ttl, 60) !== false) {
				$count++;
			}
		}

		return $count;
	}

	public function getPointAddress($city_code, $point_code, $type = '') {
		$point_code = trim((string)$point_code);

		if ($point_code === '') {
			return '';
		}

		$ttl = (int)$this->config->get($this->sdek->getPrefix() . '_points_ttl');
		$points = $this->locator->getPoints((int)$city_code, $ttl > 0 ? $ttl : 24);

		foreach ($points as $point) {
			if ((string)$point['code'] === $point_code && ($type === '' || strtolower((string)$point['type']) === $type)) {
				return (string)$point['address'];
			}
		}

		return '';
	}

	public function getPoints($shipping_city) {
		$data = [];

		$ttl = (int)$this->config->get($this->sdek->getPrefix() . '_points_ttl');

		$points = $this->locator->getPoints($shipping_city, $ttl > 0 ? $ttl : 24);

		$package = isset($this->params['packages'][0]) ? $this->params['packages'][0] : $this->getCartPackage();

		foreach ($points as $point) {
			if ((float)$point['weight_min'] > 0 && ($point['weight_min'] * 1000) > $package['weight']) {
				continue;
			}

			if ((float)$point['weight_max'] > 0 && ($point['weight_max'] * 1000) < $package['weight']) {
				continue;
			}

			if (!$this->isPackageFit($point, $package)) {
				continue;
			}

			$data[] = $point;
		}

		$this->sdek->sendLog($data ? 1 : 2, 'points', ['city_code' => $shipping_city], count($data));

		return $data;
	}

	protected function isPackageFit($point, $package) {
		$cell = [(float)$point['width'], (float)$point['height'], (float)$point['depth']];
		$size = [(float)$package['width'], (float)$package['height'], (float)$package['length']];

		if (min($cell) <= 0) {
			return true;
		}

		sort($cell);
		sort($size);

		return $size[0] <= $cell[0] && $size[1] <= $cell[1] && $size[2] <= $cell[2];
	}

	protected function getCartPackage() {
		$dimensions = $this->sdek->getShippingDimensions($this->cart->getProducts());

		return [
			'weight' => (int)round($dimensions['weight'] * 1000),
			'length' => (int)ceil($dimensions['length']),
			'width'  => (int)ceil($dimensions['width']),
			'height' => (int)ceil($dimensions['height']),
		];
	}

	protected function getCacheName() {
		$prefix = $this->sdek->getPrefix();
		$setting_keys = [
			'currency', 'round', 'cheep', 'daymodifier', 'add_days', 'consider', 'title', 'sort_order',
			'weight_class_id', 'length_class_id', 'default_type', 'default_weight', 'default_length',
			'default_width', 'default_height', 'box_weight', 'box_length', 'box_width', 'box_height',
			'calc_type', 'tax_class_id', 'stops', 'costs', 'cap_status', 'api_login', 'api_key',
		];
		$state = [$this->config->get('config_store_id')];

		foreach ($setting_keys as $key) {
			$state[] = $this->config->get($prefix . '_' . $key);
		}

		$state = array_merge($state, $this->params);

		return '.' . md5(json_encode($state));
	}

	public function getExportOrder($order_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->code . "_order` WHERE order_id = '" . (int)$order_id . "'");

		return $query->row;
	}

	public function addExportOrder($data) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . $this->code . "_order` SET
			order_id = '" . (int)$data['order_id'] . "',
			from_location_code = '" .  (int)$data['from_city'] . "',
			to_location_code = '" .  (int)$data['to_city'] . "',
			tariff_code = '" .  (int)$data['tariff'] . "',
			delivery_point = '" . $this->db->escape((string)$data['pvz']) . "',
			weight = '" .  (int)$data['weight'] . "'
		");
	}

	public function getTrackingOrders($statuses, $days, $limit, $hours = 6) {
		$sql = "SELECT e.order_id, e.uuid FROM `" . DB_PREFIX . $this->code . "_order` e LEFT JOIN `" . DB_PREFIX . "order` o ON e.order_id = o.order_id WHERE e.uuid IS NOT NULL AND e.uuid != '' AND o.date_added > DATE_SUB(NOW(), INTERVAL " . (int)$days . " DAY) AND ((e.status NOT IN ('DELIVERED', 'NOT_DELIVERED', 'REMOVED') AND (e.tracked_at IS NULL OR e.tracked_at < DATE_SUB(NOW(), INTERVAL " . (int)$hours . " HOUR))) OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . $this->code . "_order_status` s WHERE s.order_id = e.order_id AND s.applied = 0))";

		if ($statuses) {
			$implode = [];

			foreach ($statuses as $order_status_id) {
				$implode[] = "o.order_status_id = '" . (int)$order_status_id . "'";
			}

			$sql .= " AND (" . implode(" OR ", $implode) . ")";
		}

		$sql .= " ORDER BY e.tracked_at ASC, e.date ASC LIMIT " . (int)$limit;

		return $this->db->query($sql)->rows;
	}

	public function findOrderByEvent($uuid, $number, $cdek_number) {
		$conditions = [];

		if ($uuid !== '') {
			$conditions[] = "uuid = '" . $this->db->escape($uuid) . "'";
		} elseif ($number !== '') {
			$conditions[] = "number = '" . $this->db->escape($number) . "'";
		}

		if ($cdek_number !== '') {
			$conditions[] = "cdek_number = '" . $this->db->escape($cdek_number) . "'";
		}

		if (!$conditions) {
			return [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->code . "_order` WHERE uuid IS NOT NULL AND uuid != '' AND (" . implode(" OR ", $conditions) . ") LIMIT 1");

		return $query->row;
	}

	public function setTracked($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET tracked_at = NOW() WHERE order_id = '" . (int)$order_id . "'");
	}

	public function setCdekNumber($order_id, $cdek_number) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET cdek_number = '" . $this->db->escape($cdek_number) . "' WHERE order_id = '" . (int)$order_id . "'");
	}

	public function cleanOrder($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET number = NULL, uuid = NULL, cdek_number = NULL, intake_uuid = NULL, tracked_at = NULL, date = NOW(), status = '' WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "'");
	}

	public function addOrderStatus($order_id, $status) {
		$date = date('Y-m-d H:i:s', strtotime($status['date_time']));

		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . $this->code . "_order_status` SET order_id = '" . (int)$order_id . "', date = '" . $this->db->escape($date) . "', code = '" . $this->db->escape($status['code']) . "', description = '" . $this->db->escape(isset($status['name']) ? $status['name'] : '') . "', city_name = '" . $this->db->escape(isset($status['city']) ? $status['city'] : '') . "'");

		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET status = COALESCE((SELECT s.code FROM `" . DB_PREFIX . $this->code . "_order_status` s WHERE s.order_id = '" . (int)$order_id . "' ORDER BY s.date DESC, s.state_id DESC LIMIT 1), status), date = '" . $this->db->escape($date) . "' WHERE order_id = '" . (int)$order_id . "'");
	}

	public function getUnappliedStatuses($order_id) {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "' AND applied = 0 ORDER BY date ASC, state_id ASC")->rows;
	}

	public function markStatusApplied($state_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order_status` SET applied = 1 WHERE state_id = '" . (int)$state_id . "'");
	}

	public function deleteExportOrder($order_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order` WHERE order_id = '" . (int)$order_id . "' AND (uuid IS NULL OR uuid = '')");
	}

	public function updateExportOrder($data) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET
			from_location_code = '" .  (int)$data['from_city'] . "',
			to_location_code = '" .  (int)$data['to_city'] . "',
			tariff_code = '" .  (int)$data['tariff'] . "',
			delivery_point = '" . $this->db->escape((string)$data['pvz']) . "',
			weight = '" .  (int)$data['weight'] . "'
			WHERE order_id = '" . (int)$data['order_id'] . "' AND (uuid IS NULL OR uuid = '')
		");
	}
}
