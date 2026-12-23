<?php
namespace SdekV2;

class Locator {
	protected $sdek;
	protected $api;
	protected $db;
	protected $code;
	private $zones = [];

	public function __construct($sdek, $api) {
		$this->sdek = $sdek;
		$this->api = $api;
		$this->db = $sdek->db;
		$this->code = $sdek->code;
	}

	private function table($name) {
		return '`' . DB_PREFIX . $this->code . '_' . $name . '`';
	}

	public function findCity($city, $zone_id, $iso_code_2, $strict) {
		$city = trim(html_entity_decode((string)$city, ENT_QUOTES, 'UTF-8'));
		$zone_id = (int)$zone_id;
		$iso_code_2 = trim((string)$iso_code_2);
		$strict = (bool)$strict;

		if ($city === '' || ($zone_id <= 0 && $strict)) {
			return 0;
		}

		$name = $this->sdek->cleanCityName($city);
		$rows = [];
		$failed = false;

		foreach (array_unique([$city, $name]) as $query) {
			$list = $this->requestCities($query, $iso_code_2, $query === $name);

			if ($list === false) {
				$failed = true;
				$rows = $this->getCachedByName($name);
			} else {
				$rows = $this->saveCities($list);
			}

			if ($rows || $failed) {
				break;
			}
		}

		if (!$rows && !$failed) {
			$suggest = $this->api->suggestCities($name, $iso_code_2);
			$failed = $suggest === false;
			$code = $suggest ? $this->selectSuggest($suggest, $name, $zone_id, $iso_code_2) : 0;

			if ($code > 0) {
				$found = $this->api->getCities(['code' => $code]);
				$failed = $found === false;

				if ($found) {
					$rows = $this->saveCities($found);
				}
			}
		}

		$code = $this->selectCity($rows, $name, (int)$zone_id, $strict, $iso_code_2);

		return $code == 0 && $failed ? false : $code;
	}

	protected function requestCities($name, $iso_code_2, $retry = true) {
		$params = ['city' => $name, 'size' => 100];

		if ($iso_code_2 != '') {
			$params['country_codes'] = $iso_code_2;
		}

		$list = $this->api->getCities($params);

		if ($list !== [] || $iso_code_2 == '' || !$retry) {
			return $list;
		}

		unset($params['country_codes']);

		$list = $this->api->getCities($params);

		if (!$list) {
			return $list;
		}

		return array_values(array_filter($list, function ($item) use ($iso_code_2) {
			return isset($item['country_code']) && strtoupper($item['country_code']) === strtoupper($iso_code_2);
		}));
	}

	protected function selectSuggest($suggest, $name, $zone_id, $iso_code_2) {
		$wanted = $this->sdek->normalizeCityName($name);
		$code = 0;

		foreach ($suggest as $item) {
			if (!isset($item['code']) || !isset($item['full_name'])) {
				continue;
			}

			$parts = array_map('trim', explode(',', (string)$item['full_name']));
			$names = array_map([$this->sdek, 'normalizeCityName'], preg_split('/[()]/u', $parts[0], -1, PREG_SPLIT_NO_EMPTY));

			if (!in_array($wanted, $names, true)) {
				continue;
			}

			$region = count($parts) > 1 ? $parts[count($parts) - 2] : '';

			if ($zone_id > 0 && $this->getZoneId($region, $iso_code_2) == $zone_id) {
				return (int)$item['code'];
			}

			if ($code == 0) {
				$code = (int)$item['code'];
			}
		}

		return $code;
	}

	protected function selectCity($rows, $city, $zone_id, $strict, $country_code = '') {
		if (!$rows) {
			return 0;
		}

		$candidates = $rows;

		if ($country_code != '') {
			$by_country = [];

			foreach ($rows as $row) {
				if (!empty($row['country_code']) && strtoupper($row['country_code']) === strtoupper($country_code)) {
					$by_country[] = $row;
				}
			}

			if ($by_country) {
				$candidates = $by_country;
			}
		}

		if ($zone_id > 0) {
			$by_zone = [];

			foreach ($rows as $row) {
				if ((int)$row['zone_id'] == $zone_id) {
					$by_zone[] = $row;
				}
			}

			if ($by_zone) {
				$candidates = $by_zone;
			} elseif ($strict) {
				return 0;
			}
		}

		$exact = [];
		$wanted = $this->sdek->normalizeCityName($city);

		foreach ($candidates as $row) {
			if ($this->sdek->normalizeCityName($row['name']) === $wanted) {
				$exact[] = $row;
			}
		}

		if ($exact) {
			$candidates = $exact;
		}

		$code = 0;

		foreach ($candidates as $row) {
			if ($code == 0 || (int)$row['code'] < $code) {
				$code = (int)$row['code'];
			}
		}

		return $code;
	}

	protected function getCachedByName($city) {
		$query = $this->db->query("SELECT code, name, zone_id, country_code FROM " . $this->table('city') . " WHERE name = '" . $this->db->escape($city) . "'");

		return $query->rows;
	}

	protected function saveCities($list) {
		$rows = [];

		foreach ($list as $item) {
			if (!isset($item['code']) || !isset($item['city'])) {
				continue;
			}

			$region = isset($item['region']) ? $item['region'] : '';
			$country_code = isset($item['country_code']) ? $item['country_code'] : '';
			$zone_id = $this->getZoneId($region, $country_code);

			$this->db->query("REPLACE INTO " . $this->table('city') . " SET
				code = '" . (int)$item['code'] . "',
				name = '" . $this->db->escape($item['city']) . "',
				region_code = '" . (int)(isset($item['region_code']) ? $item['region_code'] : 0) . "',
				region = '" . $this->db->escape($region) . "',
				sub_region = '" . $this->db->escape(isset($item['sub_region']) ? $item['sub_region'] : '') . "',
				country_code = '" . $this->db->escape($country_code) . "',
				zone_id = '" . (int)$zone_id . "',
				longitude = '" . $this->db->escape(isset($item['longitude']) ? $item['longitude'] : '') . "',
				latitude = '" . $this->db->escape(isset($item['latitude']) ? $item['latitude'] : '') . "',
				time_zone = '" . $this->db->escape(isset($item['time_zone']) ? $item['time_zone'] : '') . "',
				date_added = NOW()
			");

			$rows[] = [
				'code'         => (int)$item['code'],
				'name'         => $item['city'],
				'zone_id'      => $zone_id,
				'country_code' => $country_code,
			];
		}

		return $rows;
	}

	public function searchCities($name, $country_code = '', $limit = 10, $region = '') {
		$result = [];
		$name = trim((string)$name);
		$country_code = trim((string)$country_code);
		$suggest = $this->api->suggestCities($name, $country_code);

		if ($suggest) {
			$region = mb_strtolower(trim((string)$region), 'UTF-8');
			$first = [];
			$rest = [];

			foreach ($suggest as $item) {
				if (isset($item['code']) && isset($item['full_name'])) {
					$row = ['code' => (int)$item['code'], 'name' => $item['full_name']];

					if ($region !== '' && mb_strpos(mb_strtolower($item['full_name'], 'UTF-8'), $region) !== false) {
						$first[] = $row;
					} else {
						$rest[] = $row;
					}
				}
			}

			$result = array_slice(array_merge($first, $rest), 0, (int)$limit);
		}

		return $result;
	}

	public function getCityName($code) {
		$code = (int)$code;

		if ($code <= 0) {
			return '';
		}

		$query = $this->db->query("SELECT name FROM " . $this->table('city') . " WHERE code = '" . (int)$code . "'");

		if ($query->num_rows) {
			return $query->row['name'];
		}

		$found = $this->api->getCities(['code' => $code]);

		if ($found) {
			$rows = $this->saveCities($found);

			if ($rows) {
				return $rows[0]['name'];
			}
		}

		return '';
	}

	public function getZoneId($region, $country_code) {
		$region = trim((string)$region);
		$country_code = trim((string)$country_code);

		if ($region === '' || $country_code === '') {
			return 0;
		}

		if (!isset($this->zones[$country_code])) {
			$query = $this->db->query("SELECT z.zone_id, z.name FROM `" . DB_PREFIX . "zone` z LEFT JOIN `" . DB_PREFIX . "country` c ON (c.country_id = z.country_id) WHERE c.iso_code_2 = '" . $this->db->escape($country_code) . "' AND z.status = '1'");

			$this->zones[$country_code] = [];

			foreach ($query->rows as $row) {
				$this->zones[$country_code][] = ['zone_id' => (int)$row['zone_id'], 'tokens' => $this->tokenize($row['name'])];
			}
		}

		$wanted = $this->tokenize($region);

		if (!$wanted) {
			return 0;
		}

		foreach ($this->zones[$country_code] as $zone) {
			if ($zone['tokens'] && $this->sameTokens($wanted, $zone['tokens'])) {
				return $zone['zone_id'];
			}
		}

		return 0;
	}

	protected function tokenize($name) {
		$name = mb_strtolower(trim((string)$name));
		$name = str_replace('ё', 'е', $name);
		$name = preg_replace('/\(.*?\)/u', ' ', $name);
		$name = preg_replace('/(?<![\p{L}])(республика|респ|область|обл|край|автономный|автономная|округ|ао|аобл|город|г)(?![\p{L}])/u', ' ', $name);
		$name = preg_replace('/[^\p{L}\d]+/u', ' ', $name);

		$tokens = [];

		foreach (explode(' ', trim($name)) as $word) {
			if ($word !== '') {
				$tokens[] = mb_substr($word, 0, 5);
			}
		}

		return $tokens;
	}

	protected function sameTokens($a, $b) {
		$length = min(count($a), count($b));

		return $length > 0 && array_slice($a, 0, $length) == array_slice($b, 0, $length);
	}

	protected function loadPoints($city_code, $ttl_hours, $timeout = 0) {
		$city_code = (int)$city_code;
		$ttl_hours = (int)$ttl_hours;

		$query = $this->db->query("SELECT date_fetched FROM " . $this->table('point_city') . " WHERE city_code = '" . (int)$city_code . "'");

		$fresh = $query->num_rows && strtotime($query->row['date_fetched']) > time() - (int)$ttl_hours * 3600;

		if (!$fresh) {
			$this->refreshPoints($city_code, $ttl_hours, $timeout);
		}
	}

	public function getPoints($city_code, $ttl_hours, $timeout = 0) {
		$this->loadPoints($city_code, $ttl_hours, $timeout);

		$query = $this->db->query("SELECT * FROM " . $this->table('point') . " WHERE city_code = '" . (int)$city_code . "' AND is_handout = 1 ORDER BY address ASC");

		return $query->rows;
	}

	public function getShipmentPoints($city_code, $ttl_hours, $timeout = 0) {
		$this->loadPoints($city_code, $ttl_hours, $timeout);

		$query = $this->db->query("SELECT * FROM " . $this->table('point') . " WHERE city_code = '" . (int)$city_code . "' AND is_reception = 1 AND take_only = 0 AND type = 'PVZ' ORDER BY address ASC");

		return $query->rows;
	}

	public function getPointByCode($code) {
		$query = $this->db->query("SELECT * FROM " . $this->table('point') . " WHERE code = '" . $this->db->escape((string)$code) . "'");

		return $query->row;
	}

	public function refreshPoints($city_code, $ttl_hours, $timeout = 0) {
		$city_code = (int)$city_code;
		$ttl_hours = (int)$ttl_hours;
		$size = 500;
		$page = 0;
		$points = [];

		do {
			$list = $this->api->getPVZs(['city_code' => $city_code, 'size' => $size, 'page' => $page], $timeout);

			if ($list === false) {
				$retry = time() - (int)$ttl_hours * 3600 + 300;
				$known = $this->db->query("SELECT total FROM " . $this->table('point_city') . " WHERE city_code = '" . (int)$city_code . "'");

				$this->db->query("REPLACE INTO " . $this->table('point_city') . " SET city_code = '" . (int)$city_code . "', date_fetched = '" . date('Y-m-d H:i:s', $retry) . "', total = '" . (int)($known->num_rows ? $known->row['total'] : 0) . "'");

				return false;
			}

			foreach ($list as $point) {
				if (!isset($point['status']) || strtoupper((string)$point['status']) !== 'CLOSED') {
					$points[] = $point;
				}
			}

			$page++;
		} while (count($list) >= $size && $page < 20);

		$this->db->query("DELETE FROM " . $this->table('point') . " WHERE city_code = '" . (int)$city_code . "'");

		foreach ($points as $point) {
			$this->savePoint($point);
		}

		$this->db->query("REPLACE INTO " . $this->table('point_city') . " SET city_code = '" . (int)$city_code . "', date_fetched = '" . date('Y-m-d H:i:s') . "', total = '" . count($points) . "'");

		return count($points);
	}

	protected function val($data, $keys, $default = '') {
		foreach ($keys as $key) {
			if (!is_array($data) || !isset($data[$key])) {
				return $default;
			}

			$data = $data[$key];
		}

		return $data;
	}

	protected function getLargestCell($data) {
		$largest = ['width' => 0, 'height' => 0, 'depth' => 0];
		$volume = 0;

		if (empty($data['dimensions']) || !is_array($data['dimensions'])) {
			return $largest;
		}

		foreach ($data['dimensions'] as $cell) {
			$size = [
				'width'  => (float)$this->val($cell, ['width'], 0),
				'height' => (float)$this->val($cell, ['height'], 0),
				'depth'  => (float)$this->val($cell, ['depth'], 0),
			];

			if ($size['width'] * $size['height'] * $size['depth'] > $volume) {
				$volume = $size['width'] * $size['height'] * $size['depth'];
				$largest = $size;
			}
		}

		return $largest;
	}

	protected function savePoint($data) {
		if (!isset($data['code'])) {
			return;
		}

		$cell = $this->getLargestCell($data);

		$this->db->query("REPLACE INTO " . $this->table('point') . " SET
			region_code = '" . (int)$this->val($data, ['location', 'region_code'], 0) . "',
			city_code = '" . (int)$this->val($data, ['location', 'city_code'], 0) . "',
			code = '" . $this->db->escape($data['code']) . "',
			name = '" . $this->db->escape($this->val($data, ['name'])) . "',
			longitude = '" . $this->db->escape($this->val($data, ['location', 'longitude'])) . "',
			latitude = '" . $this->db->escape($this->val($data, ['location', 'latitude'])) . "',
			address = '" . $this->db->escape($this->val($data, ['location', 'address'])) . "',
			address_full = '" . $this->db->escape($this->val($data, ['location', 'address_full'])) . "',
			address_comment = '" . $this->db->escape($this->val($data, ['address_comment'])) . "',
			nearest_station = '" . $this->db->escape($this->val($data, ['nearest_station'])) . "',
			nearest_metro_station = '" . $this->db->escape($this->val($data, ['nearest_metro_station'])) . "',
			work_time = '" . $this->db->escape($this->val($data, ['work_time'])) . "',
			number = '" . $this->db->escape($this->val($data, ['phones', 0, 'number'])) . "',
			email = '" . $this->db->escape($this->val($data, ['email'])) . "',
			note = '" . $this->db->escape($this->val($data, ['note'])) . "',
			type = '" . $this->db->escape($this->val($data, ['type'])) . "',
			owner_code = '" . $this->db->escape($this->val($data, ['owner_code'])) . "',
			take_only = '" . (int)$this->val($data, ['take_only'], 0) . "',
			is_handout = '" . (int)$this->val($data, ['is_handout'], 0) . "',
			is_reception = '" . (int)$this->val($data, ['is_reception'], 0) . "',
			is_dressing_room = '" . (int)$this->val($data, ['is_dressing_room'], 0) . "',
			have_cashless = '" . (int)$this->val($data, ['have_cashless'], 0) . "',
			have_cash = '" . (int)$this->val($data, ['have_cash'], 0) . "',
			allowed_cod = '" . (int)$this->val($data, ['allowed_cod'], 0) . "',
			site = '" . $this->db->escape($this->val($data, ['site'])) . "',
			weight_min = '" . (float)$this->val($data, ['weight_min'], 0) . "',
			weight_max = '" . (float)$this->val($data, ['weight_max'], 0) . "',
			width = '" . (float)$cell['width'] . "',
			height = '" . (float)$cell['height'] . "',
			depth = '" . (float)$cell['depth'] . "',
			fulfillment = '" . (int)$this->val($data, ['fulfillment'], 0) . "'
		");
	}

	public function getStats() {
		$cities = $this->db->query("SELECT COUNT(*) AS total FROM " . $this->table('city'))->row['total'];
		$points = $this->db->query("SELECT COUNT(*) AS total FROM " . $this->table('point'))->row['total'];
		$cached = $this->db->query("SELECT COUNT(*) AS total FROM " . $this->table('point_city'))->row['total'];
		$oldest = $this->db->query("SELECT MIN(date_fetched) AS oldest FROM " . $this->table('point_city'))->row['oldest'];

		return ['cities' => (int)$cities, 'points' => (int)$points, 'cached_cities' => (int)$cached, 'oldest' => $oldest];
	}

	public function getCachedCities() {
		$query = $this->db->query("SELECT city_code FROM " . $this->table('point_city') . " ORDER BY city_code ASC");

		return array_column($query->rows, 'city_code');
	}

	public function getStaleCities($ttl_hours, $limit) {
		$query = $this->db->query("SELECT city_code FROM " . $this->table('point_city') . " WHERE date_fetched < '" . date('Y-m-d H:i:s', time() - (int)$ttl_hours * 3600) . "' ORDER BY date_fetched ASC LIMIT " . (int)$limit);

		return array_column($query->rows, 'city_code');
	}

	public function clear() {
		$this->db->query("TRUNCATE TABLE " . $this->table('city'));
		$this->db->query("TRUNCATE TABLE " . $this->table('point'));
		$this->db->query("TRUNCATE TABLE " . $this->table('point_city'));
	}
}
