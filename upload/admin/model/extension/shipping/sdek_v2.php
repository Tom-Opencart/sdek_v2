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

	public function searchCities($name, $country_code = '', $region = '') {
		return $this->locator->searchCities($name, $country_code, 10, $region);
	}

	public function getCacheStats() {
		return $this->locator->getStats();
	}

	public function clearCache() {
		$this->locator->clear();
	}

	public function getExportOrder($order_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . $this->code . "_order` WHERE order_id = '" . (int)$order_id . "'");

		return $query->row;
	}

	public function getOrderInfo($order_id) {
		$query = $this->db->query("SELECT e.*, o.firstname, o.lastname, o.email, o.telephone, o.total, o.currency_code, o.currency_value, o.language_id, o.order_status_id, o.date_added FROM `" . DB_PREFIX . $this->code . "_order` e LEFT JOIN `" . DB_PREFIX . "order` o ON e.order_id = o.order_id WHERE e.order_id = '" . (int)$order_id . "'");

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
		$this->db->query("UPDATE `" . DB_PREFIX . $this->code . "_order` SET number = NULL, uuid = NULL, cdek_number = NULL, intake_uuid = NULL, date = NOW(), status = '' WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "'");
	}

	public function removeOrderFromModule($order_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order` WHERE order_id = '" . (int)$order_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . $this->code . "_order_status` WHERE order_id = '" . (int)$order_id . "'");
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

	public function buildOrder($order_id, $places = [], $assign = [], $services = []) {
		$prefix = $this->sdek->getPrefix();

		$this->load->model('sale/order');

		$order = $this->model_sale_order->getOrder($order_id);
		$row = $this->getExportOrder($order_id);

		if (!$order || !$row) {
			return false;
		}

		$weight_class_id = $this->config->get($prefix . '_weight_class_id');
		$length_class_id = $this->config->get($prefix . '_length_class_id');
		$contract_currency = $this->config->get($prefix . '_currency');

		$cod_codes = array_filter(array_map('trim', explode(',', (string)$this->config->get($prefix . '_cod_codes'))));
		$is_cod = in_array($order['payment_code'], $cod_codes);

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

			$weight = (int)round($this->toNumber($weight, (float)$this->config->get($prefix . '_default_weight') * 1000));
			$weight = max(1, $weight);

			$length = $this->toNumber($length, (float)$this->config->get($prefix . '_default_length'));
			$width = $this->toNumber($width, (float)$this->config->get($prefix . '_default_width'));
			$height = $this->toNumber($height, (float)$this->config->get($prefix . '_default_height'));

			$quantity = max(1, (int)$product['quantity']);

			$price = $product['price'] + $product['tax'];

			if ($contract_currency) {
				$price = $this->currency->convert($price, $this->config->get('config_currency'), $contract_currency);
			}

			$price = round($price, 2);

			$sku = $info && $info['sku'] !== '' ? $info['sku'] : $product['model'];

			$items[] = [
				'op'       => (int)$product['order_product_id'],
				'qty'      => $quantity,
				'dim'      => [$length, $width, $height],
				'name'     => mb_substr($product['name'], 0, 255),
				'ware_key' => mb_substr((string)($sku !== '' ? $sku : $product['product_id']), 0, 20),
				'payment'  => ['value' => $is_cod ? $price : 0],
				'cost'     => $price,
				'weight'   => $weight,
				'amount'   => $quantity,
			];
		}

		if (!$items) {
			return false;
		}

		$cod_sum = 0;

		if ($is_cod) {
			foreach ($this->model_sale_order->getOrderTotals($order_id) as $total) {
				if ($total['code'] == 'shipping' || $total['code'] == 'sdek_v2_cod') {
					$cod_sum += $total['value'];
				}
			}

			$goods_sum = 0;

			foreach ($items as $item) {
				$goods_sum += $item['payment']['value'] * $item['qty'];
			}

			$order_total = (float)$order['total'];

			if ($contract_currency) {
				$cod_sum = $this->currency->convert($cod_sum, $this->config->get('config_currency'), $contract_currency);
				$order_total = $this->currency->convert($order_total, $this->config->get('config_currency'), $contract_currency);
			}

			$goods_target = max(0, $order_total - $cod_sum);

			if ($goods_sum > 0 && abs($goods_sum - $goods_target) > 0.01) {
				$ratio = $goods_target / $goods_sum;

				foreach ($items as $key => $item) {
					$items[$key]['payment']['value'] = round($item['payment']['value'] * $ratio, 2);
				}
			}
		}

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

		$phone = preg_replace('/[^0-9+]/', '', (string)$order['telephone']);

		$recipient = [
			'name'   => trim($order['shipping_firstname'] . ' ' . $order['shipping_lastname']) !== '' ? trim($order['shipping_firstname'] . ' ' . $order['shipping_lastname']) : trim($order['firstname'] . ' ' . $order['lastname']),
			'phones' => [['number' => $phone]],
		];

		if ($order['email']) {
			$recipient['email'] = $order['email'];
		}

		$payload = [
			'type'                    => (int)$this->config->get($prefix . '_order_type') == 2 ? 2 : 1,
			'number'                  => (string)$order_id,
			'tariff_code'             => (int)$row['tariff_code'],
			'comment'                 => mb_substr((string)$order['comment'], 0, 255),
			'recipient'               => $recipient,
			'packages'                => $packages,
			'delivery_recipient_cost' => ['value' => round($cod_sum, 2)],
		];

		$allowed = (array)$this->statics->get('order_service_codes');
		$service_list = [];

		foreach ((array)$services as $code) {
			if (in_array($code, $allowed, true) && !in_array(['code' => $code], $service_list, true)) {
				$service_list[] = ['code' => $code];
			}
		}

		if ($service_list) {
			$payload['services'] = $service_list;
		}

		if ($row['delivery_point']) {
			$payload['delivery_point'] = $row['delivery_point'];
		} else {
			$to = ['address' => trim($order['shipping_address_1'] . ' ' . $order['shipping_address_2'])];

			if ($row['to_location_code']) {
				$to['code'] = (int)$row['to_location_code'];
			} else {
				$to['city'] = $order['shipping_city'];
			}

			if ($order['shipping_postcode']) {
				$to['postal_code'] = $order['shipping_postcode'];
			}

			$payload['to_location'] = $to;
		}

		$shipment_point = trim((string)$this->config->get($prefix . '_shipment_point'));

		if ($shipment_point !== '') {
			$payload['shipment_point'] = $shipment_point;
		} else {
			$payload['from_location'] = [
				'code'    => (int)$this->config->get($prefix . '_pickup_city'),
				'address' => (string)$this->config->get($prefix . '_from_address'),
			];
		}

		if ($payload['type'] == 2) {
			$payload['sender'] = [
				'name'   => (string)$this->config->get($prefix . '_sender_name'),
				'phones' => [['number' => (string)$this->config->get($prefix . '_sender_phone')]],
			];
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

		$this->db->query("ALTER TABLE `" . DB_PREFIX . "order_total` MODIFY `title` VARCHAR(255);");
	}

	public function uninstall() {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . $this->code . "_city`;");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . $this->code . "_point`;");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . $this->code . "_point_city`;");
	}
}
