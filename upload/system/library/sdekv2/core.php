<?php
namespace SdekV2;

class Core extends \Controller {
	protected $config;
	public $code;
	public $type;

	public function __construct($registry, $code, $type = false) {
		parent::__construct($registry);

		$this->config = $registry->get('config');
		$this->code = $code;
		$this->type = $type;
	}

	public function getVersion($level = 2) {
		$version = str_replace('.', '', VERSION);

		return mb_substr($version, 0, $level);
	}

	public function getPrefix($code = false, $type = false) {
		if (!$code) {
			$code = $this->code;
		}

		if (!$type) {
			$type = $this->type;
		}

		if (version_compare($this->getVersion(), '30', '<') && $type != 'dashboard') {
			return $code;
		} else {
			return $type . '_' . $code;
		}
	}

	public function getFolder() {
		if (version_compare($this->getVersion(), '23', '>=')) {
			return 'extension/';
		} else {
			return '';
		}
	}

	public function getRoute($path = false) {
		if ($path) {
		} elseif (version_compare($this->getVersion(), '23', '<')) {
			return $this->type . '/' . $this->code;
		} else {
			return $this->getFolder() . $this->type . '/' . $this->code;
		}
	}

	public function getModel($path = false) {
		return 'model_' . str_replace('/', '_', $this->getRoute($path));
	}

	private function cleanUrl($route, $params, $ssl) {
		return str_replace('&amp;', '&', $this->url->link($route, $params, $ssl));
	}



	public function getLink($route, $params = '') {
		if (version_compare($this->getVersion(), '22', '<')) {
			return $this->cleanUrl($route, 'token=' . $this->getToken() . $params, 'SSL');
		} elseif (version_compare($this->getVersion(), '30', '<')) {
			return $this->cleanUrl($route, 'token=' . $this->getToken() . $params, true);
		} else {
			return $this->cleanUrl($route, 'user_token=' . $this->getToken() . $params, true);
		}
	}

	public function getLinkExtension($add = false, $params = '', $path = false) {
		$route = $this->getRoute($path) . ($add ? '/' . $add : '');

		if (version_compare($this->getVersion(), '22', '<')) {
			return $this->cleanUrl($route, 'token=' . $this->getToken() . $params, 'SSL');
		} elseif (version_compare($this->getVersion(), '30', '<')) {
			return $this->cleanUrl($route, 'token=' . $this->getToken() . $params, true);
		} else {
			return $this->cleanUrl($route, 'user_token=' . $this->getToken() . $params, true);
		}
	}

	public function getLinkExtensions() {
		if (version_compare($this->getVersion(), '22', '<')) {
			return $this->cleanUrl('extension/module', 'token=' . $this->getToken(), 'SSL');
		} elseif (version_compare($this->getVersion(), '23', '<')) {
			return $this->cleanUrl('extension/module', 'token=' . $this->getToken(), true);
		} elseif (version_compare($this->getVersion(), '30', '<')) {
			return $this->cleanUrl('extension/extension', 'token=' . $this->getToken() . '&type=' . $this->type, true);
		} else {
			return $this->cleanUrl('marketplace/extension', 'user_token=' . $this->getToken() . '&type=' . $this->type, true);
		}
	}

	public function getTokenName() {
		if (version_compare($this->getVersion(), '30', '>=')) {
			return 'user_token';
		} else {
			return 'token';
		}
	}

	public function getToken() {
		return $this->session->data[$this->getTokenName()];
	}

	public function getValue($variable, $default) {
		if (isset($this->request->post[$this->getPrefix() . '_' . $variable])) {
			return $this->request->post[$this->getPrefix() . '_' . $variable];
		} elseif ($this->config->has($this->getPrefix() . '_' . $variable)) {
			return $this->config->get($this->getPrefix() . '_' . $variable);
		} else {
			return $default;
		}
	}

	public function getBreadcrumbs($path = false, $add = false) {
		$breadcrumbs[] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->getLink('common/dashboard'),
		];

		if (!$path) {
			$breadcrumbs[] = [
				'text' => $this->language->get('text_extension'),
				'href' => $this->getLinkExtensions(),
			];
		}

		$breadcrumbs[] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->getLinkExtension($path),
		];

		if (is_array($add)) {
			foreach ($add as $breadcrumb) {
				$breadcrumbs[] = [
					'text' => $breadcrumb['text'],
					'href' => $breadcrumb['href'],
				];
			}
		}

		return $breadcrumbs;
	}

	public function getSuccess() {
		$success = '';

		if (isset($this->session->data['success'])) {
			$success = $this->session->data['success'];

			unset($this->session->data['success']);
		}

		return $success;
	}

	public function getWarning() {
		$warning = '';

		if (isset($this->session->data['warning'])) {
			$warning = $this->session->data['warning'];

			unset($this->session->data['warning']);
		}

		return $warning;
	}

	public function getView($add = false) {
		$route = $this->getRoute() . ($add ? '_' . $add : '');

		if (version_compare($this->getVersion(), '22', '<')) {
			return $route . '.tpl';
		} else {
			return $route;
		}
	}

	public function getPagination($total, $page, $url) {
		$pagination = new \Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $this->config->get('config_limit_admin');
		$pagination->url = $url;

		return $pagination->render();
	}

	public function getPaginationText($total, $page, $text) {
		return sprintf($text, ($total) ? (($page - 1) * $this->config->get('config_limit_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_limit_admin')) > ($total - $this->config->get('config_limit_admin'))) ? $total : ((($page - 1) * $this->config->get('config_limit_admin')) + $this->config->get('config_limit_admin')), $total, ceil($total / $this->config->get('config_limit_admin')));
	}

	public function getExtensionModel() {
		if (version_compare($this->getVersion(), '30', '<')) {
			return 'extension';
		} else {
			return 'setting';
		}
	}

	public function sendCurl($method = '', $url = '', $params = [], $header = 'json', $post = false, $put = false, $timeout = 0) {
		switch ($header) {
			case 'json':
				$header = ['Content-Type: application/json'];
				break;
			case 'xml':
				$header = ['Content-Type: text/xml'];
				break;
			case 'form':
				$header = ['Content-Type: application/x-www-form-urlencoded'];
				break;
		}

		$ch = curl_init();

		if ($header) {
			curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
		}

		$statics = new \Config();
		$statics->load($this->code);

		curl_setopt($ch, CURLOPT_HEADER, false);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($ch, CURLOPT_TIMEOUT, $timeout > 0 ? (int)$timeout : max(5, (int)$this->config->get($this->getPrefix() . '_timeout')));

		if ($post) {
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_POST, $post);
			curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
		} elseif ($put) {
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
		} else {
			curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
		}

		$result = curl_exec($ch);
		$info = curl_getinfo($ch);

		curl_close($ch);

		if ($info['content_type'] != 'application/pdf') {
			$result = json_decode($result, true);
		}

		if ($info['http_code'] < 200 || $info['http_code'] >= 300) {
			$this->sendLog(0, $method, $params, [$result, $info]);
		} else {
			if ($this->config->get($this->getPrefix() . '_log_extend')) {
				$log_data = $result;
			} else {
				$log_data = is_array($result) ? count($result) : true;
			}

			$this->sendLog(1, $method, $params, ($info['content_type'] == 'application/pdf' ? true : $log_data));
		}

		return $result;
	}

	public function parseXML($xml) {
		$json = json_encode(simplexml_load_string($xml));

		return json_decode($json, true);
	}

	public function setCache($method, $postfix, $data, $ignore = false) {
		if ($this->config->get($this->getPrefix() . '_cache') || $ignore) {
			$this->cache->set($this->code . '.' . $method . '.' . base64_encode($postfix), $data);
		}
	}

	public function getCache($method, $postfix = '', $ignore = false) {
		if ($this->config->get($this->getPrefix() . '_cache') || $ignore) {
			return $this->cache->get($this->code . '.' . $method . '.' . base64_encode($postfix));
		}
	}

	public function sendLog($type, $method, $request, $response = [], $file = false, $code = false) {
		if ($file) {
			$response = 'Result file loaded';
		}

		if ($this->config->get($this->getPrefix() . '_logging')) {
			$module = new \Config();
			$module->load($this->code);

			$statics = new \Config();
			$statics->load('sdek_v2_base');

			$types = $statics->get('log');

			$log = new \Log($this->code . '.log');

			$log->write('[' . $types[$type]['code'] . '] Модуль: ' . ($code ? $code : $this->code));
			$log->write('[' . $types[$type]['code'] . '] Версия модуля: ' . $module->get('version'));
			$log->write('[' . $types[$type]['code'] . '] Версия движка: ' . VERSION);
			$log->write('[' . $types[$type]['code'] . '] Метод: ' . $method);
			$log->write('[' . $types[$type]['code'] . '] Запрос:');
			$log->write($request);
			$log->write('[' . $types[$type]['code'] . '] Ответ:');
			$log->write($response);
			$log->write('-----------------------------------------------------------------');
		}
	}

	public function sendMail($email, $subject, $message) {
		$html  = '<!DOCTYPE html PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/1999/REC-html401-19991224/strict.dtd">' . "\n";
		$html .= '<html>' . "\n";
		$html .= '  <head>' . "\n";
		$html .= '    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . "\n";
		$html .= '    <title>' . $subject . '</title>' . "\n";
		$html .= '  </head>' . "\n";
		$html .= '  <body>' . $message . '</body>' . "\n";
		$html .= '</html>' . "\n";

		$mail = new \Mail();
		$mail->protocol = $this->config->get('config_mail_protocol');
		$mail->parameter = $this->config->get('config_mail_parameter');
		$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
		$mail->smtp_username = $this->config->get('config_mail_smtp_username');
		$mail->smtp_password = html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
		$mail->smtp_port = $this->config->get('config_mail_smtp_port');
		$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');

		$mail->setTo($email);
		$mail->setFrom($this->config->get('config_email'));
		$mail->setSender(html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
		$mail->setSubject(html_entity_decode($subject, ENT_QUOTES, 'UTF-8'));
		$mail->setHtml($html);
		$mail->send();
	}

	public function validate($route = '') {
		$error = [];

		if (!$this->user->hasPermission('modify', ($route == '' ? $this->getRoute() : $route))) {
			$error = $this->language->get('error_permission');
		}

		return !$error;
	}


	public function getShippingQuote($results, $points, $active) {
		$pvzs = [];
		$postamats = [];
		$pts = [];

		if (isset($this->session->data['api_id']) && !empty($points)) {
			foreach ($points as $point) {
				if ($point['type'] == 'PVZ') {
					$pvzs[] = $point;
				} elseif ($point['type'] == 'POSTAMAT') {
					$postamats[] = $point;
				}
			}
		}

		foreach ($results as $result) {
			if (isset($this->session->data['api_id'])) {
				$result['description'] = '';

				$statics = new \Config();
				$statics->load($this->code);

				if (in_array((string)$result['code'], $statics->get('variants_pvz'))) {
					$type = 'pvz';
					$pts = $pvzs;
				} elseif (in_array((string)$result['code'], $statics->get('variants_postamat'))) {
					$type = 'postamat';
					$pts = $postamats;
				}

				if (!empty($pts) && in_array((string)$result['code'], $statics->get('variants_map'))) {
					$result['description'] .= '<div class="input-group hidden sdek_v2" data-shipping="' . $this->code . '.' . $this->code . '_' . $result['code'] . '"><div class="input-group-addon">Выбрать ПВЗ</div><select class="form-control" onchange="sdek_v2_set_pickup_id(this.value, \'' . $type . '\');">';

					foreach ($pts as $pt) {
						$result['description'] .= '<option value="' . $pt['code'] . '" ' . (isset($active[$type]['code']) && $pt['code'] == $active[$type]['code'] ? 'selected="selected"' : '') . '>' . $pt['address'] . '</option>';
					}

					$result['description'] .= '</select></div>';
				}
			}

			$quote_data[$this->code . '_' . $result['code']] = [
				'code'         => $this->code . '.' . $this->code . '_' . $result['code'],
				'title'        => $result['title'],
				'cost'         => $this->config->get($this->getPrefix('sdek_total', 'total') . '_status') ? $result['cost_total'] : $result['cost'],
				'cost_total'   => $this->config->get($this->getPrefix('sdek_total', 'total') . '_status') ? $result['cost'] : $result['cost_total'],
				'tax_class_id' => $this->config->get($this->getPrefix() . '_tax_class_id'),
				'text'         => $this->currency->format($this->tax->calculate($result['cost_total'], $this->config->get($this->getPrefix() . '_tax_class_id'), $this->config->get('config_tax')), $this->session->data['currency']),
				'description'  => $result['description'],
			];

			if (!isset($this->session->data['shipping_method']['code']) && isset($this->session->data['sdek_shipping_widget_active']) && $this->session->data['sdek_shipping_widget_active'] == $quote_data[$this->code . '_' . $result['code']]['code']) {
				$this->session->data['shipping_method']['code'] = $quote_data[$this->code . '_' . $result['code']]['code'];
				$this->session->data['shipping_method']['title'] = $quote_data[$this->code . '_' . $result['code']]['title'];
				$this->session->data['shipping_method']['cost'] = $quote_data[$this->code . '_' . $result['code']]['cost'];
				$this->session->data['shipping_method']['tax_class_id'] = $quote_data[$this->code . '_' . $result['code']]['tax_class_id'];
				$this->session->data['shipping_method']['text'] = $quote_data[$this->code . '_' . $result['code']]['text'];
			}
		}

		$method_data = [
			'code'       => $this->code,
			'title'      => isset($this->session->data['api_id']) ? 'СДЭК' : $this->setShippingTitle($this->config->get($this->getPrefix() . '_title')),
			'quote'      => $quote_data,
			'sort_order' => $this->config->get($this->getPrefix() . '_sort_order'),
			'error'      => false,
		];

		return $method_data;
	}

	public function getShippingCap() {
		if ($this->config->get($this->getPrefix() . '_cap_status')) {
			$cost = $this->config->get($this->getPrefix() . '_cap_cost') > 0 ? $this->config->get($this->getPrefix() . '_cap_cost') : 0;

			$quote_data[$this->code . '_empty'] = [
				'code'         => $this->code . '.' . $this->code . '_empty',
				'title'        => $this->setShippingTitle($this->config->get($this->getPrefix() . '_cap_title')),
				'cost'         => $cost,
				'tax_class_id' => $this->config->get($this->getPrefix() . '_tax_class_id'),
				'text'         => $this->currency->format($this->tax->calculate($cost, $this->config->get($this->getPrefix() . '_tax_class_id'), $this->config->get('config_tax')), $this->session->data['currency']),
			];

			$method_data = [
				'code'       => $this->code,
				'title'      => $this->setShippingTitle($this->config->get($this->getPrefix() . '_title')),
				'quote'      => $quote_data,
				'sort_order' => $this->config->get($this->getPrefix() . '_sort_order'),
				'error'      => $this->config->get($this->getPrefix() . '_cap_error') ? $this->setShippingTitle($this->config->get($this->getPrefix() . '_cap_title')) : false,
			];

			return $method_data;
		}

		return [];
	}

	public function getShippingDimensions($products) {
		$prefix = $this->getPrefix();
		$settings = [
			'weight_class_id'        => $this->config->get($prefix . '_weight_class_id'),
			'length_class_id'        => $this->config->get($prefix . '_length_class_id'),
			'default_type'           => (bool)$this->config->get($prefix . '_default_type'),
			'default_weight'         => (float)$this->getValue('default_weight', 1),
			'default_length'         => (float)$this->config->get($prefix . '_default_length'),
			'default_width'          => (float)$this->config->get($prefix . '_default_width'),
			'default_height'         => (float)$this->config->get($prefix . '_default_height'),
			'default_weight_type'    => (bool)$this->config->get($prefix . '_default_weight_type'),
			'default_dimension_type' => (bool)$this->config->get($prefix . '_default_dimension_type'),
			'calc_type'              => (int)$this->config->get($prefix . '_calc_type'),
			'box_weight'             => (float)$this->config->get($prefix . '_box_weight'),
			'box_weight_type'        => (int)$this->config->get($prefix . '_box_weight_type'),
			'box_length'             => (float)$this->config->get($prefix . '_box_length'),
			'box_width'              => (float)$this->config->get($prefix . '_box_width'),
			'box_height'             => (float)$this->config->get($prefix . '_box_height'),
		];

		$total = [
			'weight' => 0.0,
			'length' => 0.0,
			'width'  => 0.0,
			'height' => 0.0,
		];

		foreach ($products as $product) {
			if (empty($product['shipping'])) {
				continue;
			}

			$quantity = (int)$product['quantity'];
			$weight = $this->weight->convert($product['weight'], $product['weight_class_id'], $settings['weight_class_id']);

			if (!$settings['default_type'] && ($weight == 0 || $settings['default_weight_type'])) {
				$weight = $settings['default_weight'] * $quantity;
			}

			$total['weight'] += $weight;

			$sizes = [
				'length' => (float)$product['length'],
				'width'  => (float)$product['width'],
				'height' => (float)$product['height'],
			];

			foreach ($sizes as $name => $value) {
				$size = (float)$this->length->convert($value, $product['length_class_id'], $settings['length_class_id']);

				if (!$settings['default_type'] && ($size == 0 || $settings['default_dimension_type'])) {
					$size = (float)$settings['default_' . $name];
				}

				$sizes[$name] = $size;
			}

			switch ($settings['calc_type']) {
				case 1:
					$total['length'] += $sizes['length'] * $quantity;
					$total['width'] = max($total['width'], $sizes['width']);
					$total['height'] = max($total['height'], $sizes['height']);
					break;
				case 2:
					$total['length'] = max($total['length'], $sizes['length']);
					$total['width'] = max($total['width'], $sizes['width']);
					$total['height'] += $sizes['height'] * $quantity;
					break;
				default:
					$total['length'] = max($total['length'], $sizes['length']);
					$total['width'] += $sizes['width'] * $quantity;
					$total['height'] = max($total['height'], $sizes['height']);
					break;
			}
		}

		if ($settings['default_type']) {
			foreach (['weight', 'length', 'width', 'height'] as $name) {
				if ($total[$name] == 0) {
					$total[$name] = (float)$settings['default_' . $name];
				}
			}

			if ($settings['default_weight_type']) {
				$total['weight'] = (float)$settings['default_weight'];
			}

			if ($settings['default_dimension_type']) {
				$total['length'] = (float)$settings['default_length'];
				$total['width'] = (float)$settings['default_width'];
				$total['height'] = (float)$settings['default_height'];
			}
		}

		if ($settings['box_weight'] > 0) {
			$total['weight'] += $settings['box_weight_type'] > 0 ? $total['weight'] * $settings['box_weight'] / 100 : $settings['box_weight'];
		}

		foreach (['length', 'width', 'height'] as $axis) {
			if ($settings['box_' . $axis] > 0) {
				$total[$axis] += $settings['box_' . $axis];
			}
		}

		return $total;
	}

	public function getShippingStatus($variant, $weight, $total, $address) {
		$status = true;

		if (!$this->config->get($this->getPrefix() . '_status_' . $variant)) {
			$status = false;
		}

		if ($status && !empty($this->config->get($this->getPrefix() . '_stops'))) {
			foreach ($this->config->get($this->getPrefix() . '_stops') as $stop) {
				if (!empty($stop['variant']) && in_array($variant, $stop['variant'])) {
					$city = $this->getLowerCase($address['city']);
					$stop_counter = 0;
					$status_counter = 0;

					if (!empty($stop['customer_group'])) {
						$stop_counter++;

						if ((!$this->customer->isLogged() && in_array(0, $stop['customer_group'])) || ($this->customer->isLogged() && in_array($this->customer->getGroupId(), $stop['customer_group']))) {
							$status_counter++;
						}
					}

					if (!empty($stop['geo_zone'])) {
						$stop_counter++;
						$zone_match = false;

						foreach ($stop['geo_zone'] as $geo_zone_id) {
							$zone_query = $this->db->query("SELECT zone_id FROM " . DB_PREFIX . "zone_to_geo_zone WHERE geo_zone_id = '" . (int)$geo_zone_id . "' AND country_id = '" . (int)$address['country_id'] . "' AND (zone_id = '" . (int)$address['zone_id'] . "' OR zone_id = '0')");

							if ($zone_query->num_rows) {
								$zone_match = true;
								break;
							}
						}

						if ($zone_match) {
							$status_counter++;
						}
					}

					if ($stop['city_only'] != '') {
						$stop_counter++;

						if (in_array($city, $this->parseCityList($stop['city_only']))) {
							$status_counter++;
						}
					}

					if ($stop['city_exclude'] != '') {
						$stop_counter++;

						if (!in_array($city, $this->parseCityList($stop['city_exclude']))) {
							$status_counter++;
						}
					}

					if ($stop['weight_min'] != '') {
						$stop_counter++;

						if ($stop['weight_min'] >= 0 && (float)$weight >= (float)$stop['weight_min']) {
							$status_counter++;
						}
					}

					if ($stop['weight_max'] != '') {
						$stop_counter++;

						if ($stop['weight_max'] >= 0 && (float)$weight <= (float)$stop['weight_max']) {
							$status_counter++;
						}
					}

					if ($stop['total_min'] != '') {
						$stop_counter++;

						if ($stop['total_min'] >= 0 && (float)$total >= (float)$stop['total_min']) {
							$status_counter++;
						}
					}

					if ($stop['total_max'] != '') {
						$stop_counter++;

						if ($stop['total_max'] >= 0 && (float)$total <= (float)$stop['total_max']) {
							$status_counter++;
						}
					}

					if ($stop_counter == 0) {
						continue;
					}

					if (!isset($stop['logic']) || $stop['logic'] > 0) {
						$matched = $status_counter > 0;
					} else {
						$matched = $stop_counter == $status_counter;
					}

					if (empty($stop['mode'])) {
						$hide = $matched;
					} else {
						$hide = !$matched;
					}

					if ($hide) {
						$status = false;
						break;
					}
				}
			}
		}

		return $status;
	}

	public function isPickupVariant($variant) {
		$statics = new \Config();
		$statics->load($this->code);

		return in_array((string)$variant, array_merge((array)$statics->get('variants_pvz'), (array)$statics->get('variants_postamat')), true);
	}

	public function getShippingCost($variant, $price, $total, $sub_total, $weight, $address) {
		$sub_total_cost = $sub_total;
		$total_cost = $total;
		$shipping_cost = $this->config->get('config_currency') == 'RUB' ? $price : $this->currency->convert($price, $this->config->get($this->getPrefix() . '_currency'), $this->config->get('config_currency'));
		$price = $shipping_cost;
		$price_total = $shipping_cost;
		$costs = $this->config->get($this->getPrefix() . '_costs');
		$group = $this->isPickupVariant($variant) ? 'pvz' : 'courier';
		$markup = (float)$this->config->get($this->getPrefix() . '_price_' . $group);
		$free_from = (float)$this->config->get($this->getPrefix() . '_free_' . $group);

		if ($markup != 0) {
			$price += $markup;
			$price_total += $markup;
		}

		if (!empty($costs)) {
			foreach ($costs as $cost) {
				if (empty($cost['variant']) || !in_array($variant, $cost['variant'])) {
					continue;
				}

				$cost_type = isset($cost['cost_type']) ? (int)$cost['cost_type'] : 0;

				switch ($cost_type) {
					case 0:
						$mod_price = $total_cost;
						break;
					case 1:
						$mod_price = $sub_total_cost;
						break;
					case 2:
						$mod_price = $shipping_cost;
						break;
					default:
						$mod_price = $total_cost;
						break;
				}

				$cost_from = isset($cost['cost_from']) ? (float)$cost['cost_from'] : 0;
				$cost_to = isset($cost['cost_to']) ? (float)$cost['cost_to'] : 0;

				if ($cost_from > 0 && $mod_price < $cost_from) {
					continue;
				}

				if ($cost_to > 0 && $mod_price > $cost_to) {
					continue;
				}

				if (!empty($cost['customer_group']) && !in_array($this->customer->isLogged() ? (int)$this->customer->getGroupId() : 0, array_map('intval', $cost['customer_group']), true)) {
					continue;
				}

				if (!empty($cost['geo_zone'])) {
					$zone_match = false;

					foreach ($cost['geo_zone'] as $geo_zone_id) {
						$zone_query = $this->db->query("SELECT zone_id FROM " . DB_PREFIX . "zone_to_geo_zone WHERE geo_zone_id = '" . (int)$geo_zone_id . "' AND country_id = '" . (int)$address['country_id'] . "' AND (zone_id = '" . (int)$address['zone_id'] . "' OR zone_id = '0')");

						if ($zone_query->num_rows) {
							$zone_match = true;
							break;
						}
					}

					if (!$zone_match) {
						continue;
					}
				}

				$city = $this->getLowerCase($address['city']);

				if (!empty($cost['city_only']) && !in_array($city, $this->parseCityList($cost['city_only']))) {
					continue;
				}

				if (!empty($cost['city_exclude']) && in_array($city, $this->parseCityList($cost['city_exclude']))) {
					continue;
				}

				$weight_min = isset($cost['weight_min']) && $cost['weight_min'] !== '' ? (float)$cost['weight_min'] : null;
				$weight_max = isset($cost['weight_max']) && $cost['weight_max'] !== '' ? (float)$cost['weight_max'] : null;

				if ($weight_min !== null && $weight_min >= 0 && (float)$weight < $weight_min) {
					continue;
				}

				if ($weight_max !== null && $weight_max >= 0 && (float)$weight > $weight_max) {
					continue;
				}

				$source = isset($cost['source']) ? (int)$cost['source'] : 0;
				$cost_value = isset($cost['value']) ? (float)$cost['value'] : 0;

				switch ($source) {
					case 0:
						$value = $cost_value;
						break;
					case 1:
						$value = $total_cost * $cost_value / 100;
						break;
					case 2:
						$value = $sub_total_cost * $cost_value / 100;
						break;
					case 3:
						$value = $shipping_cost * $cost_value / 100;
						break;
					case 4:
						$value = $weight * $cost_value;
						break;
					default:
						$value = $cost_value;
						break;
				}

				$action = isset($cost['action']) ? $cost['action'] : '+';

				if ($action == '-') {
					$price -= $value;
				} elseif ($action == '=') {
					$price = $value;
				} else {
					$price += $value;
				}

				if (empty($cost['position'])) {
					$price_total = $price;
				}
			}
		}

		if ($free_from > 0 && $sub_total_cost >= $free_from) {
			$price = 0;
			$price_total = 0;
		}

		$price = $this->config->get($this->getPrefix() . '_round') ? round($price, 0) : $price;
		$price_total = $this->config->get($this->getPrefix() . '_round') ? round($price_total, 0) : $price_total;

		$shipping_cost = [
			'cost'       => $price < 0 ? 0 : $price,
			'cost_total' => $price_total < 0 ? 0 : $price_total,
		];

		return $shipping_cost;
	}

	public function getCheepShipping($data) {
		if (!$this->config->get($this->getPrefix() . '_cheep')) {
			return $data;
		}

		$statics = new \Config();
		$statics->load($this->code);

		$postamat_codes = (array)$statics->get('variants_postamat');
		$map_codes = (array)$statics->get('variants_map');
		$groups = ['pvz' => [], 'postamat' => [], 'courier' => []];

		foreach ($data as $shipping) {
			$tariff = (string)$shipping['code'];

			if (in_array($tariff, $postamat_codes, true)) {
				$groups['postamat'][] = $shipping;
			} elseif (in_array($tariff, $map_codes, true)) {
				$groups['pvz'][] = $shipping;
			} else {
				$groups['courier'][] = $shipping;
			}
		}

		$result = [];

		foreach ($groups as $items) {
			$cheapest = null;

			foreach ($items as $item) {
				if ($cheapest === null || $item['cost'] <= $cheapest['cost']) {
					$cheapest = $item;
				}
			}

			if ($cheapest !== null) {
				$result[] = $cheapest;
			}
		}

		return $result;
	}

	public function getShippingTitle($variant, $city, $city_code, $min, $max, $type, $active, $title_inputs, $point_fields, $points) {
		$statics = new \Config();
		$statics->load($this->code);

		if (in_array((string)$variant, $statics->get('variants_pvz'))) {
			$address = isset($active['pvz']['address']) ? $active['pvz']['address'] : null;
			$address_full = isset($active['pvz']['address_full']) ? $active['pvz']['address_full'] : null;
			$phone = isset($active['pvz']['phone']) ? $active['pvz']['phone'] : null;
			$shedule = isset($active['pvz']['shedule']) ? $active['pvz']['shedule'] : null;
			$code = isset($active['pvz']['code']) ? $active['pvz']['code'] : null;
			$select = $this->getShippingSelect('pvz', $variant, isset($active['pvz']['code']) ? $active['pvz']['code'] : '', $points);
			$button = $this->getShippingButton($city_code, $variant, 'pvz');
		} elseif (in_array((string)$variant, $statics->get('variants_postamat'))) {
			$address = isset($active['postamat']['address']) ? $active['postamat']['address'] : null;
			$address_full = isset($active['postamat']['address_full']) ? $active['postamat']['address_full'] : null;
			$phone = isset($active['postamat']['phone']) ? $active['postamat']['phone'] : null;
			$shedule = isset($active['postamat']['shedule']) ? $active['postamat']['shedule'] : null;
			$code = isset($active['postamat']['code']) ? $active['postamat']['code'] : null;
			$select = $this->getShippingSelect('postamat', $variant, isset($active['postamat']['code']) ? $active['postamat']['code'] : '', $points);
			$button = $this->getShippingButton($city_code, $variant, 'postamat');
		} else {
			$address = null;
			$address_full = null;
			$phone = null;
			$shedule = null;
			$code = null;
			$select = null;
			$button = null;
		}

		$template = $this->config->get($this->getPrefix() . '_quote_' . $type . '_' . $variant);
		$hide_address = !$this->config->get($this->getPrefix() . '_map_status') && strpos((string)$template, '{{button}}') !== false;

		$title_outputs = [
			'logo'         => $this->getShippingLogo(),
			'from_city'    => $this->config->get($this->getPrefix() . '_pickup_city_name'),
			'to_city'      => $this->getUpperFirst($city),
			'days'         => $this->getShippingDays($variant, $min, $max),
			'date'         => $this->getShippingDate($variant, $min, $max),
			'address'      => $hide_address ? '' : $address,
			'address_full' => $address_full,
			'phone'        => $phone,
			'shedule'      => $shedule,
			'code'         => $code,
			'select'       => $select,
			'button'       => $this->config->get($this->getPrefix() . '_map_status') ? $button : $select,
		];

		return html_entity_decode(str_replace($title_inputs, $title_outputs, $template));
	}

	public function getShippingDays($variant, $min, $max, $separator = '-') {
		$add = (int)$this->config->get($this->getPrefix() . '_add_day_' . $variant) + (int)$this->config->get($this->getPrefix() . '_add_days');
		$min = (int)$min;
		$max = (int)$max;
		$numbers = null;

		if ($min != $max) {
			$numbers = [$min, $max];
		} elseif ($this->config->get($this->getPrefix() . '_daymodifier')) {
			$numbers = [$min, $min + 1];
		}

		if ($numbers !== null) {
			if ($add > 0) {
				$numbers[0] += $add;
				$numbers[1] += $add;
			}

			$days = $numbers[0] == $numbers[1] ? (string)$numbers[0] : $numbers[0] . $separator . $numbers[1];
			$last = $numbers[1];
		} else {
			$days = $min + ($add > 0 ? $add : 0);
			$last = $days;
		}

		return $days . $this->getNumericСases($last);
	}

	public function getNumericСases($num, $word = [' раб. день', ' раб. дня', ' раб. дней']) {
		return $word[ ($num%100>4 && $num%100<20)? 2: [2, 0, 1, 1, 1, 2][min($num%10, 5)] ];
	}

	public function getShippingDate($variant, $min, $max, $separator = '-') {
		$add = (int)$this->config->get($this->getPrefix() . '_add_day_' . $variant) + (int)$this->config->get($this->getPrefix() . '_add_days');
		$timezone = (string)$this->config->get($this->getPrefix() . '_timezone');

		try {
			$zone = new \DateTimeZone($timezone !== '' ? $timezone : date_default_timezone_get());
		} catch (\Exception $e) {
			$zone = new \DateTimeZone(date_default_timezone_get());
		}

		$now = new \DateTime('now', $zone);
		$min_date = (clone $now)->modify('+' . ((int)$min + $add) . ' days');
		$max_date = (clone $now)->modify('+' . ((int)$max + $add) . ' days');
		$months = [1 => 'янв', 'фев', 'мар', 'апр', 'мая', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];

		$min = $min_date->format('d') . ' ' . $months[(int)$min_date->format('n')];
		$max = $max_date->format('d') . ' ' . $months[(int)$max_date->format('n')];

		return $min == $max ? $min : $min . $separator . $max;
	}

	public function getUpperFirst($str) {
		return mb_strtoupper(mb_substr($str, 0, 1)) . mb_substr($str, 1, mb_strlen($str));
	}

	public function getLowerCase($str) {
		return mb_strtolower(trim($str));
	}

	public function parseCityList($value) {
		$cities = [];

		foreach (explode(',', $this->getLowerCase((string)$value)) as $city) {
			$city = trim($city);

			if ($city !== '') {
				$cities[] = $city;
			}
		}

		return $cities;
	}

	public function getShippingSelect($type, $variant, $active, $points) {
		$data = '<select class="' . $this->config->get($this->getPrefix() . '_map_select') . ' sdek_change_point" data-onchange="reloadAll" onchange="' . $this->code . '_set_pickup_id(this.value, \'' . $type . '\', \'' . $variant . '\');">';

		foreach ($points as $point) {
			$data .= '<option value="' . $point['code'] . '" ' . ($point['code'] == $active ? 'selected="selected"' : '') . '>' . $point['address'] . '</option>';
		}

		$data .= '</select>';

		return $data;
	}

	public function getShippingButton($city_code, $variant, $type = false) {
		$buttons = $this->config->get($this->getPrefix() . '_map_button');
		$language_id = $this->config->get('config_language_id');
		$label = is_array($buttons) && isset($buttons[$language_id]) ? $buttons[$language_id] : '';

		return '<a class="' . $this->config->get($this->getPrefix() . '_map_class') . ' sdek_open_map"' . ($this->config->get($this->getPrefix() . '_map_style') ? ' style="' . $this->config->get($this->getPrefix() . '_map_style') . '"' : '') . ' onclick="' . $this->code . '_show_map(\'' . $city_code . '\', \'' . $variant . '\', \'' . $type . '\'); return false;">' . html_entity_decode($label) . '</a>';
	}

	public function setShippingTitle($title) {
		$input = [
			'{{logo}}',
		];

		$output = [
			'logo'   => $this->getShippingLogo(),
		];

		return html_entity_decode(str_replace($input, $output, $title));
	}

	public function getShippingLogo() {
		return '<img src="' . ($this->request->server['HTTPS'] ? HTTPS_SERVER : HTTP_SERVER) . 'image/catalog/' . $this->code . '/logo.png" / >';
	}

	public function getShippingLogoShort() {
		return '<img src="' . ($this->request->server['HTTPS'] ? HTTPS_SERVER : HTTP_SERVER) . 'image/catalog/' . $this->code . '/logo_short.png" / >';
	}

}
