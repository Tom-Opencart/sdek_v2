<?php
class ModelExtensionShippingSdekV2 extends Model {
	protected $code = false;
	protected $statics = false;
	protected $sdek = false;
	protected $locator = false;

	public function __construct($registry) {
		$this->registry = $registry;

		$this->code = basename(__FILE__, '.php');

		$this->statics = new \Config();
		$this->statics->load($this->code);

		$this->sdek = new SdekV2\Core($this->registry, $this->code, $this->statics->get('type'));
		$this->locator = new SdekV2\Locator($this->sdek, new SdekV2\Api($this->sdek));
	}

	public function getCityName($city_code) {
		return $this->locator->getCityName($city_code);
	}

	public function findCityCode($city, $zone_id = 0, $country_id = 0) {
		$city = trim((string)$city);

		if ($city === '') {
			return 0;
		}

		$iso_code_2 = '';

		if ($country_id) {
			$query = $this->db->query("SELECT iso_code_2 FROM `" . DB_PREFIX . "country` WHERE country_id = '" . (int)$country_id . "'");

			if ($query->num_rows) {
				$iso_code_2 = (string)$query->row['iso_code_2'];
			}
		}

		return (int)$this->locator->findCity($city, (int)$zone_id, $iso_code_2, false);
	}

	public function getPoints($city_code) {
		$ttl = (int)$this->config->get($this->sdek->getPrefix() . '_points_ttl');
		$points = $this->locator->getPoints((int)$city_code, $ttl > 0 ? $ttl : 24);
		$data = [];

		foreach ($points as $point) {
			$data[] = [
				'code'     => $point['code'],
				'address'  => $point['address'],
				'type'     => $point['type'],
				'work_time' => $point['work_time'],
			];
		}

		return $data;
	}

	public function searchShipmentPoints($city_code, $search, $limit = 15) {
		$ttl = (int)$this->config->get($this->sdek->getPrefix() . '_points_ttl');
		$words = preg_split('/[\s,]+/u', mb_strtolower($this->decode($search), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
		$data = [];

		foreach ($this->locator->getShipmentPoints((int)$city_code, $ttl > 0 ? $ttl : 24) as $point) {
			$name = $this->getShipmentPointName($point);
			$haystack = mb_strtolower($name . ' ' . $point['name'] . ' ' . $point['nearest_metro_station'], 'UTF-8');

			foreach ((array)$words as $word) {
				if (mb_strpos($haystack, $word, 0, 'UTF-8') === false) {
					continue 2;
				}
			}

			$data[] = [
				'code' => $point['code'],
				'name' => $name,
			];

			if (count($data) >= (int)$limit) {
				break;
			}
		}

		return $data;
	}

	public function getShipmentPointLabel($code) {
		$code = $this->decode($code);

		if ($code === '') {
			return '';
		}

		$point = $this->locator->getPointByCode($code);

		return $point ? $this->getShipmentPointName($point) : $code;
	}

	protected function getShipmentPointName($point) {
		return $point['code'] . ($point['address'] !== '' ? ', ' . $point['address'] : '');
	}

	public function searchCities($name, $country_code = '', $region = '') {
		return $this->locator->searchCities($name, $country_code, 10, $region);
	}

	public function getCacheStats() {
		return $this->locator->getStats();
	}

	public function clearCache() {
		$this->locator->clear();
	}

	public function refreshCache($offset = 0) {
		$ttl = (int)$this->config->get($this->sdek->getPrefix() . '_points_ttl');
		$ttl = $ttl > 0 ? $ttl : 24;
		$offset = max(0, (int)$offset);
		$cities = $this->locator->getCachedCities();
		$total = count($cities);
		$updated = 0;
		$failed = 0;
		$processed = 0;
		$start = microtime(true);

		foreach (array_slice($cities, $offset) as $city_code) {
			if ($processed >= 3 || ($processed > 0 && microtime(true) - $start >= 10)) {
				break;
			}

			if ($this->locator->refreshPoints($city_code, $ttl, 10) !== false) {
				$updated++;
			} else {
				$failed++;
			}

			$processed++;
		}

		$next = $offset + $processed;

		return ['updated' => $updated, 'failed' => $failed, 'total' => $total, 'next' => $next, 'done' => $next >= $total];
	}

	public function getExportOrder($order_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->code . "_order` WHERE order_id = '" . (int)$order_id . "'");

		return $query->row;
	}

	public function getOrderInfo($order_id) {
		$query = $this->db->query("SELECT e.*, o.firstname, o.lastname, o.email, o.telephone, o.total, o.currency_code, o.currency_value, o.language_id, o.order_status_id, o.date_added, o.shipping_firstname, o.shipping_lastname, o.shipping_city, o.shipping_address_1, o.shipping_address_2, o.shipping_postcode, o.comment AS order_comment FROM `" . DB_PREFIX . $this->code . "_order` e LEFT JOIN `" . DB_PREFIX . "order` o ON e.order_id = o.order_id WHERE e.order_id = '" . (int)$order_id . "'");

		return $query->row;
	}

	protected function getOrdersWhere($data) {
		$prefix = $this->sdek->getPrefix();
		$implode = [];

		if (!empty($data['filter_order_status'])) {
			foreach (explode(',', $data['filter_order_status']) as $order_status_id) {
				$implode[] = "o.order_status_id = '" . (int)$order_status_id . "'";
			}
		} elseif ($this->config->get($prefix . '_list_order_status')) {
			foreach ($this->config->get($prefix . '_list_order_status') as $order_status_id) {
				$implode[] = "o.order_status_id = '" . (int)$order_status_id . "'";
			}
		}

		$sql = $implode ? " WHERE (" . implode(" OR ", $implode) . ")" : " WHERE o.order_status_id > '0'";

		if (!empty($data['filter_order_id'])) {
			$sql .= " AND o.order_id = '" . (int)$data['filter_order_id'] . "'";
		}

		if (!empty($data['filter_to'])) {
			$sql .= " AND e.to_location_code = '" . (int)$data['filter_to'] . "'";
		}

		if (!empty($data['filter_pvz'])) {
			$sql .= " AND e.delivery_point LIKE '%" . $this->db->escape($data['filter_pvz']) . "%'";
		}

		if (!empty($data['filter_total'])) {
			$sql .= " AND o.total = '" . (float)$data['filter_total'] . "'";
		}

		if (!empty($data['filter_tariff'])) {
			$sql .= " AND e.tariff_code = '" . (int)$data['filter_tariff'] . "'";
		}

		if (!empty($data['filter_number'])) {
			$sql .= " AND e.number LIKE '%" . $this->db->escape($data['filter_number']) . "%'";
		}

		if (!empty($data['filter_dispatch'])) {
			$sql .= " AND (e.uuid LIKE '%" . $this->db->escape($data['filter_dispatch']) . "%' OR e.cdek_number LIKE '%" . $this->db->escape($data['filter_dispatch']) . "%')";
		}

		if (!empty($data['filter_customer'])) {
			$sql .= " AND CONCAT(o.firstname, ' ', o.lastname) LIKE '%" . $this->db->escape($data['filter_customer']) . "%'";
		}

		if (!empty($data['filter_date_added'])) {
			$sql .= " AND DATE(o.date_added) = DATE('" . $this->db->escape($data['filter_date_added']) . "')";
		}

		if (isset($data['filter_cdek_status']) && $data['filter_cdek_status'] !== '') {
			if ($data['filter_cdek_status'] == 'NEW') {
				$sql .= " AND (e.uuid IS NULL OR e.uuid = '')";
			} else {
				$sql .= " AND e.status = '" . $this->db->escape($data['filter_cdek_status']) . "'";
			}
		}

		return $sql;
	}

	public function getOrders($data) {
		$sql = "SELECT e.*, CONCAT(o.firstname, ' ', o.lastname) AS customer, o.customer_id, o.telephone, o.total, o.currency_code, o.currency_value, o.date_added, (SELECT os.name FROM `" . DB_PREFIX . "order_status` os WHERE os.order_status_id = o.order_status_id AND os.language_id = '" . (int)$this->config->get('config_language_id') . "') AS order_status, (SELECT s.description FROM `" . DB_PREFIX . $this->code . "_order_status` s WHERE s.order_id = e.order_id ORDER BY s.date DESC, s.state_id DESC LIMIT 1) AS status_name FROM `" . DB_PREFIX . $this->code . "_order` e LEFT JOIN `" . DB_PREFIX . "order` o ON e.order_id = o.order_id";

		$sql .= $this->getOrdersWhere($data);

		$sql .= " ORDER BY e.order_id DESC LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];

		return $this->db->query($sql)->rows;
	}

	public function getTotalOrders($data) {
		$sql = "SELECT COUNT(*) AS total FROM `" . DB_PREFIX . $this->code . "_order` e LEFT JOIN `" . DB_PREFIX . "order` o ON e.order_id = o.order_id";

		$sql .= $this->getOrdersWhere($data);

		return $this->db->query($sql)->row['total'];
	}

	public function getUsedStatuses() {
		$query = $this->db->query("SELECT e.status, (SELECT s.description FROM `" . DB_PREFIX . $this->code . "_order_status` s WHERE s.code = e.status LIMIT 1) AS name FROM `" . DB_PREFIX . $this->code . "_order` e WHERE e.status != '' GROUP BY e.status ORDER BY e.status");

		return $query->rows;
	}

	public function setDeliveryPoint($order_id, $delivery_point) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET delivery_point = '" . $this->db->escape(trim((string)$delivery_point)) . "' WHERE order_id = '" . (int)$order_id . "'");
	}

	public function updateOrderShippingTitle($order_id, $title) {
		$title = trim((string)$title);

		if ($title === '') {
			return;
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "order` SET shipping_method = '" . $this->db->escape($title) . "', date_modified = NOW() WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("UPDATE `" . DB_PREFIX . "order_total` SET title = '" . $this->db->escape($title) . "' WHERE order_id = '" . (int)$order_id . "' AND code = 'shipping'");
	}

	public function setExportFields($order_id, $tariff_code, $delivery_point, $weight) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET tariff_code = '" . (int)$tariff_code . "', delivery_point = '" . $this->db->escape(trim((string)$delivery_point)) . "', weight = '" . max(0, (int)$weight) . "' WHERE order_id = '" . (int)$order_id . "'");
	}

	public function getOrderStatuses($order_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "' ORDER BY date DESC");

		return $query->rows;
	}

	public function hasOrderStatus($order_id, $code) {
		$query = $this->db->query("SELECT state_id FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "' AND code = '" . $this->db->escape($code) . "'");

		return $query->num_rows > 0;
	}

	public function lockExportOrder($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET status = 'SENDING', date = NOW() WHERE order_id = '" . (int)$order_id . "' AND (uuid IS NULL OR uuid = '') AND (status != 'SENDING' OR date IS NULL OR date < DATE_SUB(NOW(), INTERVAL 5 MINUTE))");

		return $this->db->countAffected() > 0;
	}

	public function unlockExportOrder($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET status = '', date = NOW() WHERE order_id = '" . (int)$order_id . "' AND (uuid IS NULL OR uuid = '') AND status = 'SENDING'");
	}

	public function setCreated($order_id, $uuid, $number) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET uuid = '" . $this->db->escape($uuid) . "', number = '" . $this->db->escape($number) . "', status = 'CREATED', date = NOW() WHERE order_id = '" . (int)$order_id . "'");
	}

	public function setCdekNumber($order_id, $cdek_number) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET cdek_number = '" . $this->db->escape($cdek_number) . "' WHERE order_id = '" . (int)$order_id . "'");
	}

	public function setIntake($order_id, $intake_uuid) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET intake_uuid = '" . $this->db->escape($intake_uuid) . "' WHERE order_id = '" . (int)$order_id . "'");
	}

	public function addOrderStatus($order_id, $status) {
		$date = date('Y-m-d H:i:s', strtotime($status['date_time']));

		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . $this->code . "_order_status` SET order_id = '" . (int)$order_id . "', date = '" . $this->db->escape($date) . "', code = '" . $this->db->escape($status['code']) . "', description = '" . $this->db->escape(isset($status['name']) ? $status['name'] : '') . "', city_name = '" . $this->db->escape(isset($status['city']) ? $status['city'] : '') . "'");

		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET status = COALESCE((SELECT s.code FROM `" . DB_PREFIX . $this->code . "_order_status` s WHERE s.order_id = '" . (int)$order_id . "' ORDER BY s.date DESC, s.state_id DESC LIMIT 1), status), date = '" . $this->db->escape($date) . "' WHERE order_id = '" . (int)$order_id . "'");
	}

	public function cleanOrder($order_id) {
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET number = NULL, uuid = NULL, cdek_number = NULL, intake_uuid = NULL, tracked_at = NULL, date = NOW(), status = '' WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "'");
	}

	public function removeOrderFromModule($order_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "'");
	}

	protected function decode($value) {
		return trim(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'));
	}

	protected function buildMoney($value, $vat_rate, $vat_sum) {
		$data = ['value' => $value];

		if ($vat_rate !== '') {
			$rate = (float)$vat_rate;
			$data['vat_rate'] = $rate;
			$data['vat_sum'] = $vat_sum !== '' ? round((float)$vat_sum, 2) : round($value * $rate / (100 + $rate), 2);
		}

		return $data;
	}

	protected function toNumber($value, $default = 0) {
		return $value > 0 ? $value : $default;
	}

	public function getOrderProductList($order_id) {
		$this->load->model('sale/order');

		$products = [];

		foreach ($this->model_sale_order->getOrderProducts($order_id) as $product) {
			$products[] = [
				'order_product_id' => (int)$product['order_product_id'],
				'name'             => $product['name'],
				'quantity'         => (int)$product['quantity'],
			];
		}

		return $products;
	}

	public function getOrderItems($order_id, $order = null) {
		$prefix = $this->sdek->getPrefix();

		$this->load->model('sale/order');

		if (!$order) {
			$order = $this->model_sale_order->getOrder($order_id);
		}

		if (!$order) {
			return [];
		}

		$weight_class_id = $this->config->get($prefix . '_weight_class_id');
		$length_class_id = $this->config->get($prefix . '_length_class_id');
		$contract_currency = $this->config->get($prefix . '_currency');
		$is_cod = $this->isCodOrder($order);
		$items = [];

		foreach ($this->model_sale_order->getOrderProducts($order_id) as $product) {
			$info = $this->db->query("SELECT sku, shipping, weight, weight_class_id, length, width, height, length_class_id FROM `" . DB_PREFIX . "product` WHERE product_id = '" . (int)$product['product_id'] . "'")->row;

			if ($info && !(int)$info['shipping']) {
				continue;
			}

			$weight = 0;
			$length = 0;
			$width = 0;
			$height = 0;

			if ($info) {
				$weight = $weight_class_id ? $this->weight->convert($info['weight'], $info['weight_class_id'], $weight_class_id) * 1000 : $info['weight'];
				$length = $length_class_id ? $this->length->convert($info['length'], $info['length_class_id'], $length_class_id) : $info['length'];
				$width = $length_class_id ? $this->length->convert($info['width'], $info['length_class_id'], $length_class_id) : $info['width'];
				$height = $length_class_id ? $this->length->convert($info['height'], $info['length_class_id'], $length_class_id) : $info['height'];
			}

			$options = $this->db->query("SELECT pov.weight, pov.weight_prefix FROM `" . DB_PREFIX . "order_option` oo LEFT JOIN `" . DB_PREFIX . "product_option_value` pov ON (oo.product_option_value_id = pov.product_option_value_id) WHERE oo.order_id = '" . (int)$order_id . "' AND oo.order_product_id = '" . (int)$product['order_product_id'] . "'")->rows;
			$option_weight_class_id = (int)$this->config->get('config_weight_class_id');

			foreach ($options as $option) {
				if (empty($option['weight'])) {
					continue;
				}

				if ($weight_class_id && $option_weight_class_id) {
					$option_weight = $this->weight->convert($option['weight'], $option_weight_class_id, $weight_class_id) * 1000;
				} else {
					$option_weight = (float)$option['weight'] * 1000;
				}

				if (isset($option['weight_prefix']) && $option['weight_prefix'] == '-') {
					$weight -= $option_weight;
				} else {
					$weight += $option_weight;
				}
			}

			if ($weight <= 0) {
				$weight = (float)$this->config->get($prefix . '_default_weight') * 1000;
			}

			$weight = max(1, (int)round($weight));

			$length = $this->toNumber($length, (float)$this->config->get($prefix . '_default_length'));
			$width = $this->toNumber($width, (float)$this->config->get($prefix . '_default_width'));
			$height = $this->toNumber($height, (float)$this->config->get($prefix . '_default_height'));

			$quantity = max(1, (int)$product['quantity']);

			$price = $product['price'] + $product['tax'];

			if ($contract_currency) {
				$price = $this->currency->convert($price, $this->config->get('config_currency'), $contract_currency);
			}

			$price = round($price, 2);

			$sku = $this->decode($info && $info['sku'] !== '' ? $info['sku'] : $product['model']);

			$items[] = [
				'order_product_id' => (int)$product['order_product_id'],
				'product_id'       => (int)$product['product_id'],
				'name'             => mb_substr($this->decode($product['name']), 0, 255),
				'ware_key'         => mb_substr((string)($sku !== '' ? $sku : $product['product_id']), 0, 50),
				'quantity'         => $quantity,
				'weight'           => $weight,
				'length'           => $length,
				'width'            => $width,
				'height'           => $height,
				'price'            => $price,
				'payment'          => $is_cod ? $price : 0,
				'vat_rate'         => '',
				'vat_sum'          => '',
			];
		}

		if ($items && $is_cod) {
			$goods_sum = 0;

			foreach ($items as $item) {
				$goods_sum += $item['payment'] * $item['quantity'];
			}

			$cod_sum = $this->getOrderCodSum($order_id, $order);
			$goods_target = max(0, $this->getOrderTotalSum($order) - $cod_sum);

			if ($goods_sum > 0 && abs($goods_sum - $goods_target) > 0.01) {
				$ratio = $goods_target / $goods_sum;

				foreach ($items as $key => $item) {
					$items[$key]['payment'] = floor(round($item['payment'] * $ratio * 100, 4)) / 100;
				}
			}
		}

		return $items;
	}

	protected function getOrderTotalSum($order) {
		$total = (float)$order['total'];
		$contract_currency = $this->config->get($this->sdek->getPrefix() . '_currency');

		return $contract_currency ? (float)$this->currency->convert($total, $this->config->get('config_currency'), $contract_currency) : $total;
	}

	protected function isCodOrder($order) {
		$prefix = $this->sdek->getPrefix();
		$cod_codes = array_filter(array_map('trim', explode(',', (string)$this->config->get($prefix . '_cod_codes'))));
		$payment_code = isset($order['payment_code']) ? (string)$order['payment_code'] : '';

		foreach ($cod_codes as $cod_code) {
			$pattern = '/^' . str_replace('\*', '.*', preg_quote($cod_code, '/')) . '$/';

			if (preg_match($pattern, $payment_code)) {
				return true;
			}
		}

		return false;
	}

	protected function getOrderCodSum($order_id, $order) {
		$prefix = $this->sdek->getPrefix();
		$cod_sum = 0;

		if (!$this->isCodOrder($order)) {
			return 0;
		}

		foreach ($this->model_sale_order->getOrderTotals($order_id) as $total) {
			if ($total['code'] == 'shipping' || $total['code'] == 'sdek_v2_cod') {
				$cod_sum += $total['value'];
			}
		}

		$contract_currency = $this->config->get($prefix . '_currency');

		if ($contract_currency) {
			$cod_sum = $this->currency->convert($cod_sum, $this->config->get('config_currency'), $contract_currency);
		}

		return $cod_sum;
	}

	public function getOrderNumber($order_id, $overrides = []) {
		$prefix = $this->sdek->getPrefix();
		$number = '';

		if (is_array($overrides) && isset($overrides['number']) && !is_array($overrides['number']) && !is_object($overrides['number'])) {
			$number = trim((string)$overrides['number']);
		}

		if ($number === '') {
			$number_prefix = $this->decode($this->config->get($prefix . '_order_number_prefix'));
			$number = $number_prefix . (string)(int)$order_id;
		}

		$number = trim(preg_replace('/[^\x20-\x7E]/', '', $number));

		if ($number === '') {
			$number = (string)(int)$order_id;
		}

		return mb_substr($number, 0, 40);
	}

	public function buildOrder($order_id, $places = [], $assign = [], $services = [], $overrides = []) {
		$prefix = $this->sdek->getPrefix();

		$this->load->model('sale/order');

		$order = $this->model_sale_order->getOrder($order_id);
		$row = $this->getExportOrder($order_id);

		if (!$order || !$row) {
			return false;
		}

		$overrides = is_array($overrides) ? $overrides : [];

		$contract_currency = $this->config->get($prefix . '_currency');
		$no_cod = !empty($overrides['no_cod']);
		$is_cod = $no_cod ? false : $this->isCodOrder($order);
		$base_items = $this->getOrderItems($order_id, $order);

		if (!$base_items) {
			return false;
		}

		$cod_sum = 0;

		if ($is_cod) {
			$cod_sum = $this->getOrderTotalSum($order);

			foreach ($base_items as $base_item) {
				$cod_sum -= $base_item['payment'] * $base_item['quantity'];
			}

			$cod_sum = max(0, $cod_sum);
		}

		$pack_mode = isset($overrides['pack_mode']) && $overrides['pack_mode'] === 'separate' ? 'separate' : 'single';

		if ($no_cod) {
			$delivery_cost = 0;
			$delivery_vat_rate = '';
			$delivery_vat_sum = '';
		} else {
			$delivery_cost = isset($overrides['delivery_cost']) && $overrides['delivery_cost'] !== '' ? round((float)$overrides['delivery_cost'], 2) : round($cod_sum, 2);
			$delivery_vat_rate = isset($overrides['delivery_vat_rate']) ? trim((string)$overrides['delivery_vat_rate']) : '';
			$delivery_vat_sum = isset($overrides['delivery_vat_sum']) ? trim((string)$overrides['delivery_vat_sum']) : '';
		}
		$items = [];

		foreach ($base_items as $base_item) {
			$op = (int)$base_item['order_product_id'];
			$item_overrides = isset($overrides['items'][$op]) && is_array($overrides['items'][$op]) ? $overrides['items'][$op] : [];

			$weight = isset($item_overrides['weight']) ? max(1, (int)$item_overrides['weight']) : (int)$base_item['weight'];
			$price = isset($item_overrides['price']) ? round((float)$item_overrides['price'], 2) : (float)$base_item['price'];
			$payment = $no_cod ? 0.0 : (isset($item_overrides['payment']) ? round((float)$item_overrides['payment'], 2) : (float)$base_item['payment']);
			$vat_rate = isset($item_overrides['vat_rate']) ? trim((string)$item_overrides['vat_rate']) : '';
			$vat_sum = isset($item_overrides['vat_sum']) ? trim((string)$item_overrides['vat_sum']) : '';
			$length = isset($item_overrides['length']) ? (float)$item_overrides['length'] : (float)$base_item['length'];
			$width = isset($item_overrides['width']) ? (float)$item_overrides['width'] : (float)$base_item['width'];
			$quantity = isset($item_overrides['quantity']) ? max(1, (int)$item_overrides['quantity']) : (int)$base_item['quantity'];
			$height = isset($item_overrides['height']) ? (float)$item_overrides['height'] : (float)$base_item['height'] * ($pack_mode === 'separate' ? $quantity : 1);
			$ware_key = isset($item_overrides['ware_key']) && trim((string)$item_overrides['ware_key']) !== '' ? mb_substr(trim((string)$item_overrides['ware_key']), 0, 50) : $base_item['ware_key'];
			$item_name = isset($item_overrides['comment']) && trim((string)$item_overrides['comment']) !== '' ? mb_substr(trim((string)$item_overrides['comment']), 0, 255) : $base_item['name'];

			$payment_data = $this->buildMoney($payment, $vat_rate, $vat_sum);

			$items[] = [
				'op'       => $op,
				'qty'      => $quantity,
				'dim'      => [$length, $width, $height],
				'name'     => $item_name,
				'ware_key' => $ware_key,
				'payment'  => $payment_data,
				'cost'     => $price,
				'weight'   => $weight,
				'amount'   => $quantity,
			];
		}

		if ($pack_mode === 'separate') {
			$packages = [];
			$number = 0;

			foreach ($items as $item) {
				$number++;

				$package_item = $item;
				unset($package_item['op'], $package_item['qty'], $package_item['dim']);

				$packages[] = [
					'number'  => (string)$number,
					'weight'  => max(1, (int)round($item['weight'] * $item['qty'])),
					'length'  => max(1, (int)ceil($item['dim'][0])),
					'width'   => max(1, (int)ceil($item['dim'][1])),
					'height'  => max(1, (int)ceil($item['dim'][2])),
					'comment' => 'Заказ ' . (int)$order_id . ', место ' . $number,
					'items'   => [$package_item],
				];
			}
		} else {
			$places = is_array($places) && $places ? $places : [1 => []];

			$first = (int)min(array_keys($places));

			$grouped = [];

			foreach ($items as $item) {
				$place = isset($assign[$item['op']]) ? (int)$assign[$item['op']] : $first;

				if (!isset($places[$place])) {
					$place = $first;
				}

				$grouped[$place][] = $item;
			}

			ksort($grouped);

			$packages = [];

			foreach ($grouped as $place => $place_items) {
				$weight = 0;
				$max_length = 0;
				$max_width = 0;
				$sum_height = 0;

				foreach ($place_items as $item) {
					$weight += $item['weight'] * $item['qty'];
					$max_length = max($max_length, $item['dim'][0]);
					$max_width = max($max_width, $item['dim'][1]);
					$sum_height += $item['dim'][2] * $item['qty'];
				}

				$set = $places[$place];

				if (!$set && count($places) == 1 && $row['weight'] > 0) {
					$set = ['weight' => (int)$row['weight']];
				}

				foreach ($place_items as $key => $item) {
					unset($place_items[$key]['op'], $place_items[$key]['qty'], $place_items[$key]['dim']);
				}

				$packages[] = [
					'number'  => (string)$place,
					'weight'  => max(1, (int)(!empty($set['weight']) ? $set['weight'] : $weight)),
					'length'  => max(1, (int)(!empty($set['length']) ? $set['length'] : ceil($max_length))),
					'width'   => max(1, (int)(!empty($set['width']) ? $set['width'] : ceil($max_width))),
					'height'  => max(1, (int)(!empty($set['height']) ? $set['height'] : ceil($sum_height))),
					'comment' => 'Заказ ' . (int)$order_id . ', место ' . (int)$place,
					'items'   => array_values($place_items),
				];
			}
		}

		$recipient_name = isset($overrides['recipient_name'])
			? trim((string)$overrides['recipient_name'])
			: $this->decode((string)$order['shipping_firstname'] . ' ' . (string)$order['shipping_lastname']);

		if ($recipient_name === '') {
			$recipient_name = $this->decode((string)$order['firstname'] . ' ' . (string)$order['lastname']);
		}

		$recipient_phone = isset($overrides['recipient_phone'])
			? trim((string)$overrides['recipient_phone'])
			: $this->decode($order['telephone']);

		$phone = preg_replace('/[^0-9+]/', '', $recipient_phone);

		$recipient = [
			'name'   => $recipient_name,
			'phones' => [['number' => $phone]],
		];

		$recipient_email = isset($overrides['recipient_email'])
			? trim((string)$overrides['recipient_email'])
			: $this->decode($order['email']);

		if ($recipient_email !== '') {
			$recipient['email'] = $recipient_email;
		}

		$comment = isset($overrides['comment']) ? trim((string)$overrides['comment']) : $this->decode($order['comment']);

		$type = (int)$this->config->get($prefix . '_order_type') == 2 ? 2 : 1;

		if ($type == 2) {
			foreach ($packages as $key => $package) {
				unset($packages[$key]['items']);
			}
		}

		$payload = [
			'type'        => $type,
			'number'      => $this->getOrderNumber($order_id, $overrides),
			'tariff_code' => (int)$row['tariff_code'],
			'comment'     => mb_substr($comment, 0, 255),
			'recipient'   => $recipient,
			'packages'    => $packages,
		];

		if ($type == 1) {
			$payload['delivery_recipient_cost'] = $this->buildMoney($delivery_cost, $delivery_vat_rate, $delivery_vat_sum);
		}

		$allowed = [];

		foreach ((array)$this->statics->get('services') as $service) {
			if (isset($service['code'])) {
				$allowed[$service['code']] = $service;
			}
		}

		$service_list = [];

		foreach (array_unique(array_merge((array)$this->config->get($prefix . '_services'), (array)$services)) as $code) {
			if (!isset($allowed[$code])) {
				continue;
			}

			if ($code === 'REVERSE') {
				$payload['has_reverse_order'] = true;
			} elseif (isset($allowed[$code]['parameter'])) {
				$service_list[] = ['code' => $code, 'parameter' => $allowed[$code]['parameter']];
			} else {
				$service_list[] = ['code' => $code];
			}
		}

		if ($service_list) {
			$payload['services'] = $service_list;
		}

		if ($row['delivery_point']) {
			$payload['delivery_point'] = $row['delivery_point'];
		} else {
			$to_address = isset($overrides['to_address'])
				? trim((string)$overrides['to_address'])
				: $this->decode((string)$order['shipping_address_1'] . ' ' . (string)$order['shipping_address_2']);

			$to_city = isset($overrides['to_city'])
				? trim((string)$overrides['to_city'])
				: $this->decode($order['shipping_city']);

			$to_city_code = isset($overrides['to_city_code'])
				? (int)$overrides['to_city_code']
				: (int)$row['to_location_code'];

			$to = ['address' => $to_address];

			if ($to_city_code > 0) {
				$to['code'] = $to_city_code;
			} else {
				$to['city'] = $to_city;
			}

			if ($order['shipping_postcode']) {
				$to['postal_code'] = $this->decode($order['shipping_postcode']);
			}

			$payload['to_location'] = $to;
		}

		$shipment_point = $this->decode($this->config->get($prefix . '_shipment_point'));

		if ($shipment_point !== '' && $this->sdek->isWarehouseVariant($row['tariff_code'])) {
			$payload['shipment_point'] = $shipment_point;
		} else {
			$payload['from_location'] = ['code' => (int)$this->config->get($prefix . '_pickup_city')];
			$from_address = $this->decode($this->config->get($prefix . '_from_address'));

			if ($from_address !== '') {
				$payload['from_location']['address'] = $from_address;
			}
		}

		if ($payload['type'] == 2) {
			$sender_name = $this->decode($this->config->get($prefix . '_sender_name'));

			$payload['sender'] = [
				'company' => $sender_name,
				'name'    => $sender_name,
				'phones'  => [['number' => preg_replace('/[^0-9+]/', '', (string)$this->config->get($prefix . '_sender_phone'))]],
			];
		}

		$seller = [];

		$seller_fields = [
			'seller_name'      => 'name',
			'seller_inn'       => 'inn',
			'seller_phone'     => 'phone',
			'seller_address'   => 'address',
			'seller_ownership' => 'ownership_form',
		];

		foreach ($seller_fields as $override_key => $api_key) {
			if (!isset($overrides[$override_key])) {
				continue;
			}

			$value = trim((string)$overrides[$override_key]);

			if ($value !== '') {
				$seller[$api_key] = mb_substr($value, 0, $api_key === 'inn' ? 12 : 255);
			}
		}

		if ($seller) {
			$payload['seller'] = $seller;
		}

		return $payload;
	}

	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . $this->code . "_city` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`code` int(11) NOT NULL UNIQUE,
			`name` varchar(255) NOT NULL,
			`region_code` int(11),
			`region` varchar(255),
			`sub_region` varchar(255),
			`country_code` varchar(8),
			`zone_id` int(11) NOT NULL DEFAULT 0,
			`longitude` varchar(255),
			`latitude` varchar(255),
			`time_zone` varchar(255),
			`date_added` datetime,
			PRIMARY KEY (`id`),
			KEY `name` (`name`)
			) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci"
		);

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . $this->code . "_point_city` (
			`city_code` int(11) NOT NULL,
			`date_fetched` datetime NOT NULL,
			`total` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`city_code`)
			) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci"
		);

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . $this->code . "_point` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`region_code` int(11) NOT NULL,
			`city_code` int(11) NOT NULL,
			`code` varchar(255) UNIQUE,
			`name` varchar(255) NOT NULL,
			`postal_code` varchar(255),
			`longitude` varchar(255) NOT NULL,
			`latitude` varchar(255) NOT NULL,
			`address` varchar(255) NOT NULL,
			`address_full` varchar(255) NOT NULL,
			`address_comment` varchar(255),
			`nearest_station` varchar(255),
			`nearest_metro_station` varchar(255),
			`work_time` varchar(255) NOT NULL,
			`number` varchar(255) NOT NULL,
			`email` varchar(255),
			`note` varchar(255),
			`type` varchar(255) NOT NULL,
			`owner_code` varchar(255) NOT NULL,
			`take_only` tinyint(1) NOT NULL,
			`is_handout` tinyint(1) NOT NULL,
			`is_reception` tinyint(1) NOT NULL,
			`is_dressing_room` tinyint(1) NOT NULL,
			`have_cashless` tinyint(1) NOT NULL,
			`have_cash` tinyint(1) NOT NULL,
			`allowed_cod` tinyint(1) NOT NULL,
			`site` varchar(255),
			`weight_min` decimal(15,4),
			`weight_max` decimal(15,4),
			`width` decimal(15,4),
			`height` decimal(15,4),
			`depth` decimal(15,4),
			`fulfillment` tinyint(1) NOT NULL,
			PRIMARY KEY (`id`),
			KEY `city_code` (`city_code`)
			) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci"
		);

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . $this->code . "_order` (
			`order_id` int(11) NOT NULL,
			`uuid` varchar(36),
			`cdek_number` varchar(40),
			`intake_uuid` varchar(36),
			`date` datetime,
			`status` varchar(50) NOT NULL DEFAULT '',
			`tracked_at` datetime,
			`type` int(11) NOT NULL DEFAULT '1',
			`additional_order_types` varchar(255),
			`number` varchar(255),
			`tariff_code` int(11) NOT NULL,
			`comment` varchar(255),
			`shipment_point` varchar(255),
			`delivery_point` varchar(255),
			`date_invoice` datetime,
			`delivery_recipient_cost_value` decimal(15,4),
			`delivery_recipient_cost_vat_sum` decimal(15,4),
			`delivery_recipient_cost_vat_rate` int(11),
			`sender_company` varchar(255),
			`sender_name` varchar(255),
			`sender_email` varchar(255),
			`sender_phones_number` varchar(255),
			`sender_phones_additional` varchar(255),
			`recipient_company` varchar(255),
			`recipient_name` varchar(255),
			`recipient_email` varchar(255),
			`recipient_phones_number` varchar(255),
			`recipient_phones_additional` varchar(255),
			`from_location_code` int(11),
			`from_location_fias_guid` varchar(255),
			`from_location_postal_code` varchar(255),
			`from_location_longitude` varchar(255),
			`from_location_latitude` varchar(255),
			`from_location_country_code` varchar(255),
			`from_location_region` varchar(255),
			`from_location_region_code` int(11),
			`from_location_sub_region` varchar(255),
			`from_location_city` varchar(255),
			`from_location_kladr_code` varchar(255),
			`from_location_address` varchar(255),
			`to_location_code` int(11),
			`to_location_fias_guid` varchar(255),
			`to_location_postal_code` varchar(255),
			`to_location_longitude` varchar(255),
			`to_location_latitude` varchar(255),
			`to_location_country_code` varchar(255),
			`to_location_region` varchar(255),
			`to_location_region_code` int(11),
			`to_location_sub_region` varchar(255),
			`to_location_city` varchar(255),
			`to_location_kladr_code` varchar(255),
			`to_location_address` varchar(255),
			`print` varchar(255),
			`is_client_return` tinyint(1),
			`weight` int(11) NOT NULL,
			PRIMARY KEY (`order_id`)
			) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci"
		);


		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . $this->code . "_order_status` (
			`state_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`date` datetime NOT NULL,
			`code` varchar(50) NOT NULL,
			`description` varchar(255) NOT NULL DEFAULT '',
			`city_code` int(11) NOT NULL DEFAULT '0',
			`city_name` varchar(255) NOT NULL DEFAULT '',
			`applied` tinyint(1) NOT NULL DEFAULT '0',
			PRIMARY KEY (`state_id`),
			KEY `order_id` (`order_id`),
			UNIQUE KEY `order_id_date_code` (`order_id`, `date`, `code`)
			) ENGINE=MyISAM DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci"
		);

	}

	public function uninstall() {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . $this->code . "_city`;");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . $this->code . "_point`;");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . $this->code . "_point_city`;");
	}
}
