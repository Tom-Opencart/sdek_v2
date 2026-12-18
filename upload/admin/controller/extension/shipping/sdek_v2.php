<?php
class ControllerExtensionShippingSdekV2 extends Controller {
	private $code = false;
	private $statics = false;
	private $sdek = false;
	private $api = false;
	private $error = [];

	public function __construct($registry) {
		$this->registry = $registry;

		$this->code = basename(__FILE__, '.php');

		$this->statics = new \Config();
		$this->statics->load($this->code);

		$this->sdek = new SdekV2\Core($this->registry, $this->code, $this->statics->get('type'));
		$this->api = new SdekV2\Api($this->sdek);
	}

	public function index() {
		$this->load->language($this->sdek->getRoute());

		$this->document->setTitle($this->language->get('heading_title'));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->sdek->validate()) {
			$this->load->model('setting/setting');

			$prefix = $this->sdek->getPrefix();
			$post = $this->request->post;

			foreach (['services', 'stores', 'update_statuses', 'list_order_status', 'admin_status'] as $name) {
				$key = $prefix . '_' . $name;

				if (isset($post[$key]) && is_array($post[$key])) {
					$post[$key] = array_values(array_filter(array_map('strval', $post[$key]), function ($value) {
						return $value !== '';
					}));
				} else {
					$post[$key] = [];
				}
			}

			$trackings_key = $prefix . '_trackings';

			if (isset($post[$trackings_key]) && is_array($post[$trackings_key])) {
				$post[$trackings_key] = array_values(array_filter($post[$trackings_key], function ($row) {
					return is_array($row) && isset($row['shipping_status']) && (string)$row['shipping_status'] !== '';
				}));
			} else {
				$post[$trackings_key] = [];
			}

			$this->model_setting_setting->editSetting($prefix, $post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->sdek->getLinkExtension());
		}

		if (!$this->sdek->validate()) {
			$this->session->data['warning'] = $this->language->get('error_permission');
		}

		$models = [
			$this->sdek->getRoute(),
			'localisation/currency',
			'localisation/weight_class',
			'localisation/length_class',
			'localisation/tax_class',
			'localisation/geo_zone',
			'localisation/order_status',
			'localisation/language',
		];

		foreach($models as $model) {
			$this->load->model($model);
		}

		$translations = [
			'heading_title',
			'button_shipping',
			'button_cancel',
			'button_save',
			'button_add',
			'button_load',
			'button_download',
			'button_clear',
			'button_edit',
			'button_update',
			'button_clear_cache',
			'text_cache_cities',
			'text_cache_points',
			'text_cache_cached',
			'text_cache_oldest',
			'text_cache_help',
			'entry_points_ttl',
			'help_points_ttl',
			'button_copy',
			'tab_log',
			'tab_group_main',
			'tab_group_send',
			'tab_group_more',
			'tab_api',
			'tab_data',
			'tab_geo',
			'tab_general',
			'tab_delivery',
			'tab_stop',
			'tab_cost',
			'tab_price',
			'entry_advanced',
			'entry_add_days',
			'entry_send_days',
			'entry_stores',
			'help_advanced',
			'help_add_days',
			'help_send_days',
			'help_stores',
			'entry_price_pvz',
			'entry_price_courier',
			'entry_free_pvz',
			'entry_free_courier',
			'help_price_pvz',
			'help_price_courier',
			'help_free',
			'text_price_help',
			'tab_map',
			'tab_cap',
			'tab_admin',
			'tab_support',
			'text_log',
			'text_enabled',
			'text_disabled',
			'text_all_zones',
			'text_none',
			'text_delivery',
			'text_api_docs',
			'text_module_docs',
			'text_kg',
			'text_sm',
			'text_rub',
			'text_dni',
			'text_product_one',
			'text_product_all',
			'text_if_null',
			'text_always',
			'text_width',
			'text_length',
			'text_height',
			'text_region_shipping',
			'text_region_opencart',
			'text_order',
			'text_product',
			'text_shipping',
			'text_from',
			'text_to',
			'text_only_from',
			'text_only_exclude',
			'text_percent_order',
			'text_percent_product',
			'text_percent_shipping',
			'text_per_kg',
			'text_dostavka',
			'text_total',
			'text_guest',
			'text_tab_setting',
			'text_and',
			'text_or',
			'column_order_status',
			'entry_api_login',
			'entry_api_key',
			'entry_timezone',
			'entry_currency',
			'entry_round',
			'entry_daymodifier',
			'entry_service',
			'entry_cache',
			'entry_timeout',
			'entry_logging',
			'entry_pickup_city',
			'entry_consider',
			'entry_title',
			'entry_sort_order',
			'entry_weight_class',
			'entry_length_class',
			'entry_default_type',
			'entry_default_weight',
			'entry_default_dimension',
			'entry_default_length',
			'entry_default_width',
			'entry_default_height',
			'entry_box_weight',
			'entry_box_dimension',
			'entry_calc_type',
			'entry_tax_class',
			'entry_status',
			'entry_cheep',
			'entry_code',
			'entry_description',
			'entry_add_day',
			'entry_name',
			'entry_variant',
			'entry_logic',
			'entry_stop_mode',
			'text_stop_hide',
			'text_stop_show',
			'text_stop_help',
			'entry_weight',
			'entry_cost_order',
			'entry_cost',
			'entry_customer',
			'entry_geo_zone',
			'entry_city',
			'entry_mod',
			'entry_position',
			'entry_map_key',
			'text_map_howto',
			'entry_map_button',
			'entry_map_class',
			'entry_map_style',
			'entry_map_select',
			'entry_cap_code',
			'entry_cap_error',
			'entry_cap_cost',
			'entry_cron_key',
			'entry_update_statuses',
			'entry_update_day',
			'entry_update_url',
			'entry_points_url',
			'entry_admin_menu',
			'entry_log_extend',
			'entry_admin_status',
			'help_admin_status',
			'text_select_all',
			'text_unselect_all',
			'text_filter_enabled',
			'text_filter_all',
			'text_filter_courier',
			'text_filter_pvz',
			'text_filter_postamat',
			'text_filter_warehouse',
			'text_filter_door',
			'text_filter_search',
			'text_filter_shown',
			'text_filter_empty',
			'entry_list_order_status',
			'entry_simple',
		];

		if (version_compare(VERSION, '3.0', '<')) {
			foreach ($translations as $translation) {
				$data[$translation] = $this->language->get($translation);
			}
		}

		$variables = [
			'logging'                               => '',
			'api_login'                             => '',
			'api_key'                               => '',
			'timezone'                              => 'Europe/Moscow',
			'currency'                              => 'RUB',
			'services'                              => [],
			'cache'                                 => '',
			'timeout'                               => 10,
			'points_ttl'                            => 24,
			'pickup_city'                           => '',
			'consider'                              => '',
			'title'                                 => 'СДЭК',
			'sort_order'                            => '',
			'round'                                 => '',
			'advanced'                              => '',
			'add_days'                              => '',
			'send_days'                             => '',
			'stores'                                => [],
			'price_pvz'                             => '',
			'price_courier'                         => '',
			'free_pvz'                              => '',
			'free_courier'                          => '',
			'cheep'                                 => '',
			'daymodifier'                           => '',
			'weight_class_id'                       => '',
			'length_class_id'                       => '',
			'default_type'                          => '',
			'default_weight_type'                   => '',
			'default_weight'                        => 1,
			'default_dimension_type'                => '',
			'default_length'                        => 10,
			'default_width'                         => 10,
			'default_height'                        => 10,
			'box_weight_type'                       => '',
			'box_weight'                            => '',
			'box_length'                            => '',
			'box_width'                             => '',
			'box_height'                            => '',
			'calc_type'                             => '',
			'tax_class_id'                          => '',
			'status'                                => '',
			'stops'                                 => [],
			'costs'                                 => [],
			'map_key'                               => '',
			'map_status'                            => '',
			'map_class'                             => 'btn btn-primary btn-xs',
			'map_style'                             => '',
			'map_select'                            => 'form-control',
			'cap_status'                            => '',
			'cap_error'                             => '',
			'cap_title'                             => '{{logo}} Выберите город, чтобы увидеть стоимость доставки',
			'cap_cost'                              => 0,
			'default_order_number'                  => '{{order_id}}',
			'default_order_comment'                 => '',
			'default_comment'                       => '',
			'default_firstname'                     => '',
			'default_lastname'                      => '',
			'default_address'                       => '',
			'default_sender_company'                => '',
			'default_sender_name'                   => '',
			'default_sender_email'                  => '',
			'default_sender_number'                 => '',
			'default_sender_additional'             => '',
			'merge_cost'                            => '',
			'merge_cost_type'                       => '',
			'merge_from_model'                      => '',
			'default_services'                      => [],
			'trackings'                   => [],
			'alerts'                      => [],
			'cron_key'                    => $this->generate_cron_key(),
			'update_statuses'             => [],
			'update_day'                  => 30,
			'admin_menu'                  => 1,
			'log_extend'                  => 0,
			'list_order_status'           => [],
			'order_type'                 => 1,
			'shipment_point'              => '',
			'from_address'                => '',
			'sender_name'                 => '',
			'sender_phone'                => '',
			'cod_codes'                   => 'cod,sdek_v2_cod',
			'copy_count'                  => 2,
			'barcode_format'              => 'A4',
		];

		foreach ($variables as $variable => $default) {
			$data[$this->sdek->getPrefix() . '_' . $variable] = $this->sdek->getValue($variable, $default);
		}

		$data[$this->sdek->getPrefix() . '_pickup_city_name'] = $this->{$this->sdek->getModel()}->getCityName($data[$this->sdek->getPrefix() . '_pickup_city']);

		foreach ($this->statics->get('variants') as $key => $variant) {
			if (isset($this->request->post[$this->sdek->getPrefix() . '_quote_title_' . $variant['code']])) {
				$data[$this->sdek->getPrefix() . '_quote_title_' . $variant['code']] = $this->request->post[$this->sdek->getPrefix() . '_quote_title_' . $variant['code']];
			} elseif ($this->config->has($this->sdek->getPrefix() . '_quote_title_' . $variant['code'])) {
				$data[$this->sdek->getPrefix() . '_quote_title_' . $variant['code']] = $this->config->get($this->sdek->getPrefix() . '_quote_title_' . $variant['code']);
			} else {
				if (in_array($variant['code'], $this->statics->get('variants_postamat'))) {
					$data[$this->sdek->getPrefix() . '_quote_title_' . $variant['code']] = '{{logo}} Самовывоз из постамата ({{days}}) <span class="sdek-pvz">{{button}} {{address}}</span>';
				} elseif (in_array($variant['code'], $this->statics->get('variants_map'))) {
					$data[$this->sdek->getPrefix() . '_quote_title_' . $variant['code']] = '{{logo}} Самовывоз из ПВЗ ({{days}}) <span class="sdek-pvz">{{button}} {{address}}</span>';
				} else {
					$data[$this->sdek->getPrefix() . '_quote_title_' . $variant['code']] = '{{logo}} Курьером в {{to_city}} ({{days}})';
				}
			}

			if (isset($this->request->post[$this->sdek->getPrefix() . '_quote_description_' . $variant['code']])) {
				$data[$this->sdek->getPrefix() . '_quote_description_' . $variant['code']] = $this->request->post[$this->sdek->getPrefix() . '_quote_description_' . $variant['code']];
			} elseif ($this->config->has($this->sdek->getPrefix() . '_quote_description_' . $variant['code'])) {
				$data[$this->sdek->getPrefix() . '_quote_description_' . $variant['code']] = $this->config->get($this->sdek->getPrefix() . '_quote_description_' . $variant['code']);
			} else {
				$data[$this->sdek->getPrefix() . '_quote_description_' . $variant['code']] = '';
			}

			if (isset($this->request->post[$this->sdek->getPrefix() . '_add_day_' . $variant['code']])) {
				$data[$this->sdek->getPrefix() . '_add_day_' . $variant['code']] = $this->request->post[$this->sdek->getPrefix() . '_add_day_' . $variant['code']];
			} else {
				$data[$this->sdek->getPrefix() . '_add_day_' . $variant['code']] = $this->config->get($this->sdek->getPrefix() . '_add_day_' . $variant['code']);
			}

			if (isset($this->request->post[$this->sdek->getPrefix() . '_sort_order_' . $variant['code']])) {
				$data[$this->sdek->getPrefix() . '_sort_order_' . $variant['code']] = $this->request->post[$this->sdek->getPrefix() . '_sort_order_' . $variant['code']];
			} else {
				$data[$this->sdek->getPrefix() . '_sort_order_' . $variant['code']] = $this->config->get($this->sdek->getPrefix() . '_sort_order_' . $variant['code']);
			}

			if (isset($this->request->post[$this->sdek->getPrefix() . '_status_' . $variant['code']])) {
				$data[$this->sdek->getPrefix() . '_status_' . $variant['code']] = $this->request->post[$this->sdek->getPrefix() . '_status_' . $variant['code']];
			} else {
				$data[$this->sdek->getPrefix() . '_status_' . $variant['code']] = $this->config->get($this->sdek->getPrefix() . '_status_' . $variant['code']);
			}
		}

		if (isset($this->request->post[$this->sdek->getPrefix() . '_map_button'])) {
			$data[$this->sdek->getPrefix() . '_map_button'] = $this->request->post[$this->sdek->getPrefix() . '_map_button'];
		} elseif ($this->config->has($this->sdek->getPrefix(). '_map_button')) {
			$data[$this->sdek->getPrefix() . '_map_button'] = $this->config->get($this->sdek->getPrefix() . '_map_button');
		} else {
			$data[$this->sdek->getPrefix() . '_map_button'][$this->config->get('config_language_id')] = 'Выбрать пункт на карте';
		}

		if (isset($this->request->post[$this->sdek->getPrefix() . '_admin_status'])) {
			$data[$this->sdek->getPrefix() . '_admin_status'] = $this->request->post[$this->sdek->getPrefix() . '_admin_status'];
		} elseif ($this->config->has($this->sdek->getPrefix() . '_admin_status')) {
			$data[$this->sdek->getPrefix() . '_admin_status'] = $this->config->get($this->sdek->getPrefix() . '_admin_status');
		} else {
			$data[$this->sdek->getPrefix() . '_admin_status'] = $this->statics->get('variants_default');
		}

		if (version_compare(VERSION, '2.1', '<')) {
			$this->load->model('sale/customer_group');

			$data['customer_groups'] = $this->model_sale_customer_group->getCustomerGroups();
		} else {
			$this->load->model('customer/customer_group');

			$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();
		}

		$data['breadcrumbs'] = $this->sdek->getBreadcrumbs();
		$data['success'] = $this->sdek->getSuccess();
		$data['error_warning'] = $this->sdek->getWarning();
		$data['action'] = $this->sdek->getLinkExtension();
		$data['payment'] = $this->sdek->getLinkExtension('payment');
		$data['order'] = $this->sdek->getLinkExtension('order');
		$data['cancel'] = $this->sdek->getLinkExtensions();
		$data['load_log'] = $this->sdek->getLinkExtension('load_log');
		$data['download_log'] = $this->sdek->getLinkExtension('download_log');
		$data['clear_log'] = $this->sdek->getLinkExtension('clear_log');
		$data['get_cities'] = $this->sdek->getLinkExtension('getCities');
		$data['clear_cache'] = $this->sdek->getLinkExtension('clearCache');
		$data['timezones'] = DateTimeZone::listIdentifiers();
		$data['currencies'] = $this->model_localisation_currency->getCurrencies();
		$data['services'] = $this->statics->get('services');
		$data['weight_classes'] = $this->model_localisation_weight_class->getWeightClasses();
		$data['length_classes'] = $this->model_localisation_length_class->getLengthClasses();
		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();
		$this->load->model('setting/store');

		$data['stores'] = array_merge([['store_id' => 0, 'name' => $this->config->get('config_name')]], $this->model_setting_store->getStores());
		$data['variants'] = [];

		foreach ($this->statics->get('variants') as $key => $variant) {
			$parts = explode('-', trim(mb_substr($variant['name'], mb_strrpos($variant['name'], ' ') + 1)));
			$to = count($parts) == 2 ? $parts[1] : '';
			$variant['to'] = $to == 'дверь' ? 'courier' : ($to == 'постамат' ? 'postamat' : ($to == 'склад' ? 'pvz' : 'other'));
			$variant['from'] = count($parts) == 2 && $parts[0] == 'дверь' ? 'door' : 'warehouse';
			$data['variants'][$key] = $variant;
		}

		$data['variants_map'] = $this->statics->get('variants_map');
		$data['firstname_fields'] = $this->statics->get('firstname_fields');
		$data['lastname_fields'] = $this->statics->get('lastname_fields');
		$data['address_fields'] = $this->statics->get('address_fields');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
		$data['get_cron_key'] = $this->sdek->getLinkExtension('get_cron_key');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$data['statuses'] = $this->statics->get('statuses');
		$data['languages'] = $this->model_localisation_language->getLanguages();
		$cron_key = $data[$this->sdek->getPrefix() . '_cron_key'];
		$data['update_url'] = (isset($this->request->server['HTTPS']) && (($this->request->server['HTTPS'] == 'on') || ($this->request->server['HTTPS'] == '1')) ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=' . $this->sdek->getRoute() . '/trackOrderStatus&cron_key=' . $cron_key;
		$data['points_url'] = (isset($this->request->server['HTTPS']) && (($this->request->server['HTTPS'] == 'on') || ($this->request->server['HTTPS'] == '1')) ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=' . $this->sdek->getRoute() . '/refreshPoints&cron_key=' . $cron_key;
		$data['webhook_url'] = (isset($this->request->server['HTTPS']) && (($this->request->server['HTTPS'] == 'on') || ($this->request->server['HTTPS'] == '1')) ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=' . $this->sdek->getRoute() . '/webhook&cron_key=' . $cron_key;
		$data['webhook_subscribe'] = $this->sdek->getLinkExtension('webhook_subscribe');
		$data['cdek_statuses'] = $this->statics->get('order_statuses');
		$data['version'] = $this->statics->get('version');
		$data['api_service'] = $this->statics->get('api_service');
		$data['api_docs'] = $this->statics->get('api_docs');
		$data['module_docs'] = $this->statics->get('module_docs');

		$data['cache_stats'] = $this->{$this->sdek->getModel()}->getCacheStats();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->sdek->getView(), $data));
	}

	public function get_cron_key() {
		if ($this->sdek->validate()) {
			$json['success']['cron_key'] = $this->generate_cron_key();
			$json['success']['update_url'] = (isset($this->request->server['HTTPS']) && (($this->request->server['HTTPS'] == 'on') || ($this->request->server['HTTPS'] == '1')) ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=' . $this->sdek->getRoute() . '/trackOrderStatus&cron_key=' . $json['success']['cron_key'];
			$json['success']['points_url'] = (isset($this->request->server['HTTPS']) && (($this->request->server['HTTPS'] == 'on') || ($this->request->server['HTTPS'] == '1')) ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=' . $this->sdek->getRoute() . '/refreshPoints&cron_key=' . $json['success']['cron_key'];
			$json['success']['webhook_url'] = (isset($this->request->server['HTTPS']) && (($this->request->server['HTTPS'] == 'on') || ($this->request->server['HTTPS'] == '1')) ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=' . $this->sdek->getRoute() . '/webhook&cron_key=' . $json['success']['cron_key'];
		} else {
			$this->load->language($this->sdek->getRoute());

			$json['error'] = $this->language->get('error_permission');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function webhook_subscribe() {
		$this->load->language($this->sdek->getRoute());

		$json = [];

		$key = (string)$this->config->get($this->sdek->getPrefix() . '_cron_key');

		if (!$this->sdek->validate()) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($key === '') {
			$json['error'] = $this->language->get('error_webhook_key');
		} else {
			$url = (isset($this->request->server['HTTPS']) && (($this->request->server['HTTPS'] == 'on') || ($this->request->server['HTTPS'] == '1')) ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=' . $this->sdek->getRoute() . '/webhook&cron_key=' . $key;

			$result = $this->api->createWebhook('ORDER_STATUS', $url);

			if ($result['http'] >= 200 && $result['http'] < 300 && !$result['errors']) {
				$json['success'] = $this->language->get('text_webhook_success');
			} else {
				$json['error'] = sprintf($this->language->get('error_webhook'), $result['errors'] ? implode('; ', $result['errors']) : 'HTTP ' . $result['http']);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function generate_cron_key() {
		if ($this->sdek->validate()) {
			return bin2hex(random_bytes(16));
		}
	}

	public function load_log() {
		$this->load->language($this->sdek->getRoute());

		if ($this->sdek->validate()) {
			$file = DIR_LOGS . $this->code . '.log';

			if (file_exists($file)) {
				$size = filesize($file);

				if ($size >= 5242880) {
					$json['error'] = $this->language->get('error_log_weight');
				} else {
					$log = file_get_contents($file, FILE_USE_INCLUDE_PATH, null);

					if ($log == '') {
						$json['error'] = $this->language->get('error_log_file');
					} else {
						$json['success'] = file_get_contents($file, FILE_USE_INCLUDE_PATH, null);
					}
				}
			} else {
				$json['error'] = $this->language->get('error_log_file');
			}
		} else {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function download_log() {
		$this->load->language($this->sdek->getRoute());

		if ($this->sdek->validate()) {
			$file = DIR_LOGS . $this->code . '.log';

			if (file_exists($file) && filesize($file) > 0) {
				$json['success'] = $this->sdek->getLinkExtension('download_log_file');
			} else {
				$json['error'] = $this->language->get('error_log_file');
			}
		} else {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function download_log_file() {
		if ($this->sdek->validate()) {
			$file = DIR_LOGS . $this->code . '.log';

			if (file_exists($file) && filesize($file) > 0) {
				$this->response->addheader('Pragma: public');
				$this->response->addheader('Expires: 0');
				$this->response->addheader('Content-Description: File Transfer');
				$this->response->addheader('Content-Type: application/octet-stream');
				$this->response->addheader('Content-Disposition: attachment; filename="' . $this->sdek->getPrefix() . '_' . date('Y-m-d_H-i-s', time()) . '.log"');
				$this->response->addheader('Content-Transfer-Encoding: binary');

				$this->response->setOutput(file_get_contents($file, FILE_USE_INCLUDE_PATH, null));
			}
		}
	}

	public function clear_log() {
		$this->load->language($this->sdek->getRoute());

		if ($this->sdek->validate()) {
			$file = DIR_LOGS . $this->code . '.log';

			$handle = fopen($file, 'w+');

			fclose($handle);

			$json['success'] = $this->language->get('text_success_clear');
		} else {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function getCities() {
		if ($this->sdek->validate() && isset($this->request->get['filter_name']) && $this->request->get['filter_name'] != '') {
			$this->load->model($this->sdek->getRoute());

			$this->load->model('localisation/country');
			$this->load->model('localisation/zone');

			$country = $this->model_localisation_country->getCountry((int)$this->config->get('config_country_id'));
			$zone = $this->model_localisation_zone->getZone((int)$this->config->get('config_zone_id'));

			$json = $this->{$this->sdek->getModel()}->searchCities(
				$this->request->get['filter_name'],
				$country ? $country['iso_code_2'] : '',
				$zone ? $zone['name'] : ''
			);

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode($json));
		}
	}

	public function clearCache() {
		$json = [];

		if ($this->sdek->validate()) {
			$this->load->language($this->sdek->getRoute());
			$this->load->model($this->sdek->getRoute());

			$this->{$this->sdek->getModel()}->clearCache();

			$json['success'] = $this->language->get('text_success_clear_cache');
		} else {
			$this->load->language($this->sdek->getRoute());

			$json['error'] = $this->language->get('error_permission');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function order() {
		$this->load->language($this->sdek->getRoute());

		$this->document->setTitle($this->language->get('heading_title_order'));

		$this->load->model($this->sdek->getRoute());
		$this->load->model('localisation/order_status');

		$filter_keys = ['filter_order_id', 'filter_customer', 'filter_order_status', 'filter_cdek_status', 'filter_dispatch', 'filter_total', 'filter_date_added'];

		$filter = [];
		$url = '';

		foreach ($filter_keys as $key) {
			$filter[$key] = isset($this->request->get[$key]) ? (string)$this->request->get[$key] : '';

			if ($filter[$key] !== '') {
				$url .= '&' . $key . '=' . urlencode(html_entity_decode($filter[$key], ENT_QUOTES, 'UTF-8'));
			}
		}

		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = (int)$this->config->get('config_limit_admin');

		$filter['start'] = ($page - 1) * $limit;
		$filter['limit'] = $limit;

		$total = $this->{$this->sdek->getModel()}->getTotalOrders($filter);

		$data['orders'] = [];

		foreach ($this->{$this->sdek->getModel()}->getOrders($filter) as $row) {
			$data['orders'][] = [
				'order_id'     => $row['order_id'],
				'customer'     => $row['customer'],
				'order_status' => $row['order_status'],
				'total'        => $this->currency->format($row['total'], $row['currency_code'], $row['currency_value']),
				'date_added'   => date($this->language->get('date_format_short'), strtotime($row['date_added'])),
				'tariff_code'  => $row['tariff_code'],
				'point'        => $row['delivery_point'],
				'uuid'         => $row['uuid'],
				'cdek_number'  => $row['cdek_number'],
				'status'       => $row['status'],
				'status_name'  => $row['status_name'],
				'intake'       => $row['intake_uuid'],
				'edit'         => $this->sdek->getLink('sale/order/edit', '&order_id=' . $row['order_id']),
				'info'         => $this->sdek->getLink('sale/order/info', '&order_id=' . $row['order_id']),
				'update'       => $this->sdek->getLinkExtension('update', '&order_id=' . $row['order_id']),
				'invoice'      => $this->sdek->getLinkExtension('invoice', '&order_id=' . $row['order_id']),
				'sticker'      => $this->sdek->getLinkExtension('sticker', '&order_id=' . $row['order_id']),
				'courier'      => $this->sdek->getLinkExtension('courier', '&order_id=' . $row['order_id']),
				'remove'       => $this->sdek->getLinkExtension('remove', '&order_id=' . $row['order_id']),
				'remove_db'    => $this->sdek->getLinkExtension('remove_db', '&order_id=' . $row['order_id']),
			];
		}

		$data['breadcrumbs'] = $this->sdek->getBreadcrumbs(false, [[
			'text' => $this->language->get('heading_title_order'),
			'href' => $this->sdek->getLinkExtension('order'),
		]]);

		$data['success'] = $this->sdek->getSuccess();
		$data['error_warning'] = $this->sdek->getWarning();
		$data['send'] = $this->sdek->getLinkExtension('send');
		$data['update'] = $this->sdek->getLinkExtension('update');
		$data['invoice'] = $this->sdek->getLinkExtension('invoice');
		$data['sticker'] = $this->sdek->getLinkExtension('sticker');
		$data['settings'] = $this->sdek->getLinkExtension();
		$data['filter_action'] = $this->sdek->getLinkExtension('order');
		$data['token'] = $this->sdek->getToken();
		$data['token_name'] = $this->sdek->getTokenName();
		$data['route'] = $this->sdek->getRoute() . '/order';
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$data['cdek_statuses'] = $this->{$this->sdek->getModel()}->getUsedStatuses();
		$data['filter'] = $filter;
		$data['pagination'] = $this->sdek->getPagination($total, $page, $this->sdek->getLinkExtension('order', $url . '&page={page}'));
		$data['results'] = $this->sdek->getPaginationText($total, $page, $this->language->get('text_pagination'));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->sdek->getView('order'), $data));
	}

	public function send() {
		$this->load->language($this->sdek->getRoute());

		$this->document->setTitle($this->language->get('heading_title_send'));

		$this->load->model($this->sdek->getRoute());

		$ids = $this->sdek->validate() ? $this->getSelectedOrders() : [];

		$orders = [];

		foreach ($ids as $order_id) {
			$row = $this->{$this->sdek->getModel()}->getOrderInfo($order_id);

			if (!$row || $row['uuid']) {
				continue;
			}

			$payload = $this->{$this->sdek->getModel()}->buildOrder($order_id);

			$recipient_name = trim((string)$row['shipping_firstname'] . ' ' . (string)$row['shipping_lastname']);

			if ($recipient_name === '') {
				$recipient_name = trim((string)$row['firstname'] . ' ' . (string)$row['lastname']);
			}

			$to_city = trim((string)$row['shipping_city']);

			if ($to_city === '' && !empty($row['to_location_city'])) {
				$to_city = trim((string)$row['to_location_city']);
			}

			$products = [];

			foreach ($this->{$this->sdek->getModel()}->getOrderItems($order_id) as $item) {
				$products[] = [
					'order_product_id' => $item['order_product_id'],
					'name'             => $item['name'],
					'comment'          => $item['name'],
					'ware_key'         => $item['ware_key'],
					'quantity'         => $item['quantity'],
					'weight'           => $item['weight'],
					'price'            => $item['price'],
					'payment'          => $item['payment'],
					'vat_rate'         => $item['vat_rate'],
					'vat_sum'          => $item['vat_sum'],
					'length'           => max(1, (int)ceil($item['length'])),
					'width'            => max(1, (int)ceil($item['width'])),
					'height'           => max(1, (int)ceil($item['height'])),
				];
			}

			$orders[] = [
				'order_id'         => $order_id,
				'customer'         => trim($row['firstname'] . ' ' . $row['lastname']),
				'tariff_code'      => $row['tariff_code'],
				'point'            => $row['delivery_point'],
				'recipient_name'   => $recipient_name,
				'recipient_phone'  => (string)$row['telephone'],
				'recipient_email'  => (string)$row['email'],
				'to_city'          => $to_city,
				'to_city_code'     => !empty($row['to_location_code']) ? (string)(int)$row['to_location_code'] : '',
				'to_address'       => trim(trim((string)$row['shipping_address_1']) . ' ' . trim((string)$row['shipping_address_2'])),
				'comment'          => isset($row['order_comment']) ? (string)$row['order_comment'] : '',
				'delivery_cost'    => $payload && isset($payload['delivery_recipient_cost']['value']) ? $payload['delivery_recipient_cost']['value'] : 0,
				'delivery_vat_rate' => '',
				'delivery_vat_sum' => '',
				'seller_name'      => '',
				'seller_inn'       => '',
				'seller_phone'     => '',
				'seller_address'   => '',
				'seller_ownership' => '',
				'weight'           => $payload ? array_sum(array_column($payload['packages'], 'weight')) : $row['weight'],
				'products'         => $products,
				'payload'          => $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '',
				'edit'             => $this->sdek->getLink('sale/order/edit', '&order_id=' . $order_id),
			];
		}

		if (!$orders) {
			$this->backToList('', $this->language->get('error_send'));
		}

		$data['breadcrumbs'] = $this->sdek->getBreadcrumbs(false, [[
			'text' => $this->language->get('heading_title_order'),
			'href' => $this->sdek->getLinkExtension('order'),
		], [
			'text' => $this->language->get('heading_title_send'),
			'href' => $this->sdek->getLinkExtension('send'),
		]]);

		$data['services'] = [];

		foreach ((array)$this->statics->get('services') as $service) {
			if (in_array($service['code'], (array)$this->statics->get('order_service_codes'), true)) {
				$data['services'][] = $service;
			}
		}

		$data['orders'] = $orders;
		$data['action'] = $this->sdek->getLinkExtension('export');
		$data['get_cities'] = $this->sdek->getLinkExtension('getCities');
		$data['cancel'] = $this->sdek->getLinkExtension('order');
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->sdek->getView('send'), $data));
	}

	public function export() {
		$this->load->language($this->sdek->getRoute());

		$this->load->model($this->sdek->getRoute());
		$this->load->model('sale/order');

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !$this->sdek->validate() || empty($this->request->post['order']) || !is_array($this->request->post['order'])) {
			$this->backToList('', $this->language->get('error_permission'));
		}

		$success = [];
		$errors = [];

		foreach ($this->request->post['order'] as $order_id => $fields) {
			$order_id = (int)$order_id;
			$row = $this->{$this->sdek->getModel()}->getExportOrder($order_id);

			if (!$row || $row['uuid']) {
				continue;
			}

			$order = $this->model_sale_order->getOrder($order_id);

			if (!$order || !is_array($fields)) {
				$errors[] = sprintf($this->language->get('error_build'), $order_id);

				continue;
			}

			$places = [];
			$assign = [];
			$services = [];
			$overrides = [];
			$tariff_code = 0;
			$delivery_point = '';

			$validate_errors = $this->validateExportOrder($order_id, $order, $row, $fields, $places, $assign, $services, $tariff_code, $delivery_point, $overrides);

			if ($validate_errors) {
				$errors[] = sprintf($this->language->get('error_order'), $order_id, implode(' ', $validate_errors));

				continue;
			}

			$total_weight = $places ? array_sum(array_column($places, 'weight')) : (!empty($overrides['total_weight']) ? (int)$overrides['total_weight'] : (int)$row['weight']);

			$this->{$this->sdek->getModel()}->setExportFields($order_id, $tariff_code, $delivery_point, $total_weight);

			$payload = $this->{$this->sdek->getModel()}->buildOrder($order_id, $places, $assign, $services, $overrides);

			if (!$payload) {
				$errors[] = sprintf($this->language->get('error_build'), $order_id);

				continue;
			}

			$result = $this->api->createOrder($payload);

			if ($result['http'] == 202 && !$result['errors'] && isset($result['body']['entity']['uuid'])) {
				$uuid = $result['body']['entity']['uuid'];

				$this->{$this->sdek->getModel()}->setCreated($order_id, $uuid, $payload['number']);

				$refresh = $this->refreshOrder($order_id, $uuid);

				if ($refresh) {
					$errors[] = sprintf($this->language->get('error_order'), $order_id, implode('; ', $refresh));
				} else {
					$success[] = sprintf($this->language->get('text_export_success'), $order_id);
				}
			} else {
				$errors[] = sprintf($this->language->get('error_order'), $order_id, $result['errors'] ? implode('; ', $result['errors']) : 'HTTP ' . $result['http']);
			}
		}

		$this->backToList(implode('<br>', $success), implode('<br>', $errors));
	}

	public function update() {
		$this->load->language($this->sdek->getRoute());

		$this->load->model($this->sdek->getRoute());

		$success = 0;
		$errors = [];

		if ($this->sdek->validate()) {
			foreach ($this->getSelectedOrders() as $order_id) {
				$row = $this->{$this->sdek->getModel()}->getExportOrder($order_id);

				if (!$row || !$row['uuid']) {
					continue;
				}

				$refresh = $this->refreshOrder($order_id, $row['uuid']);

				if ($refresh) {
					$errors[] = sprintf($this->language->get('error_order'), $order_id, implode('; ', $refresh));
				} else {
					$success++;
				}
			}
		} else {
			$errors[] = $this->language->get('error_permission');
		}

		$this->backToList($success ? sprintf($this->language->get('text_update_success'), $success) : '', implode('<br>', $errors));
	}

	protected function validateExportOrder($order_id, $order, $row, $fields, &$places, &$assign, &$services, &$tariff_code, &$delivery_point, &$overrides) {
		$errors = [];

		$tariff_code = (int)$this->postedText($fields, 'tariff_code', (string)$row['tariff_code']);
		$delivery_point = $this->postedText($fields, 'delivery_point', (string)$row['delivery_point']);

		$default_name = trim((string)$order['shipping_firstname'] . ' ' . (string)$order['shipping_lastname']);

		if ($default_name === '') {
			$default_name = trim((string)$order['firstname'] . ' ' . (string)$order['lastname']);
		}

		$default_city = trim((string)$order['shipping_city']);

		if ($default_city === '' && !empty($row['to_location_city'])) {
			$default_city = trim((string)$row['to_location_city']);
		}

		$default_address = trim(trim((string)$order['shipping_address_1']) . ' ' . trim((string)$order['shipping_address_2']));

		$recipient_name = $this->postedText($fields, 'recipient_name', $default_name);
		$recipient_phone = $this->postedText($fields, 'recipient_phone', isset($order['telephone']) ? $order['telephone'] : '');
		$recipient_email = $this->postedText($fields, 'recipient_email', isset($order['email']) ? $order['email'] : '');
		$to_city = $this->postedText($fields, 'to_city', $default_city);
		$to_address = $this->postedText($fields, 'to_address', $default_address);
		$comment = $this->postedText($fields, 'comment', isset($order['comment']) ? $order['comment'] : '');

		if (is_array($fields) && array_key_exists('to_city_code', $fields) && !is_array($fields['to_city_code']) && !is_object($fields['to_city_code'])) {
			$to_city_code = (int)$fields['to_city_code'];
		} else {
			$to_city_code = (int)$row['to_location_code'];
		}

		if ($recipient_name === '') {
			$errors[] = $this->language->get('error_recipient_name');
		} elseif (mb_strlen($recipient_name, 'UTF-8') > 255) {
			$errors[] = $this->language->get('error_recipient_name_length');
		}

		$phone = preg_replace('/\D+/', '', $recipient_phone);

		if (strlen($phone) < 5) {
			$errors[] = $this->language->get('error_recipient_phone');
		} elseif (mb_strlen($recipient_phone, 'UTF-8') > 255) {
			$errors[] = $this->language->get('error_recipient_phone_length');
		}

		if ($recipient_email !== '' && !filter_var($recipient_email, FILTER_VALIDATE_EMAIL)) {
			$errors[] = $this->language->get('error_recipient_email');
		} elseif (mb_strlen($recipient_email, 'UTF-8') > 255) {
			$errors[] = $this->language->get('error_recipient_email_length');
		}

		if ($to_city_code <= 0 && $to_city === '') {
			$errors[] = $this->language->get('error_recipient_city');
		} elseif (mb_strlen($to_city, 'UTF-8') > 255) {
			$errors[] = $this->language->get('error_recipient_city_length');
		}

		if (mb_strlen($to_address, 'UTF-8') > 255) {
			$errors[] = $this->language->get('error_recipient_address_length');
		}

		if (mb_strlen($delivery_point, 'UTF-8') > 255) {
			$errors[] = $this->language->get('error_delivery_point_length');
		}

		if (mb_strlen($comment, 'UTF-8') > 255) {
			$errors[] = $this->language->get('error_comment');
		}

		$seller_fields = [
			'seller_name'      => $this->language->get('entry_seller_name'),
			'seller_inn'       => $this->language->get('entry_seller_inn'),
			'seller_phone'     => $this->language->get('entry_seller_phone'),
			'seller_address'   => $this->language->get('entry_seller_address'),
			'seller_ownership' => $this->language->get('entry_seller_ownership'),
		];

		foreach ($seller_fields as $seller_key => $seller_label) {
			if (mb_strlen($this->postedText($fields, $seller_key, ''), 'UTF-8') > 255) {
				$errors[] = sprintf($this->language->get('error_seller_length'), $seller_label);
			}
		}

		$delivery_cost_text = $this->postedText($fields, 'delivery_cost', '0');
		$delivery_cost = $this->nonNegativeNumber($delivery_cost_text === '' ? '0' : $delivery_cost_text);

		if ($delivery_cost === null) {
			$errors[] = $this->language->get('error_delivery_cost');
		}

		$delivery_vat_rate_text = $this->postedText($fields, 'delivery_vat_rate', '');

		if ($delivery_vat_rate_text !== '' && $this->nonNegativeNumber($delivery_vat_rate_text) === null) {
			$errors[] = $this->language->get('error_delivery_vat_rate');
			$delivery_vat_rate_text = '';
		}

		$delivery_vat_sum_text = $this->postedText($fields, 'delivery_vat_sum', '');

		if ($delivery_vat_sum_text !== '' && $this->nonNegativeNumber($delivery_vat_sum_text) === null) {
			$errors[] = $this->language->get('error_delivery_vat_sum');
			$delivery_vat_sum_text = '';
		}

		$pack_mode = $this->postedText($fields, 'pack_mode', 'single');

		if (!in_array($pack_mode, ['single', 'separate'], true)) {
			$pack_mode = 'single';
		}

		$base_items = $this->{$this->sdek->getModel()}->getOrderItems($order_id, $order);
		$items_fields = isset($fields['items']) && is_array($fields['items']) ? $fields['items'] : [];
		$item_overrides = [];
		$total_weight = 0;

		if (!$base_items) {
			$errors[] = $this->language->get('error_items');
		}

		foreach ($base_items as $base_item) {
			$op_id = (int)$base_item['order_product_id'];
			$item_fields = isset($items_fields[$op_id]) && is_array($items_fields[$op_id]) ? $items_fields[$op_id] : [];

			$weight = $this->positiveInt($this->postedText($item_fields, 'weight', (string)$base_item['weight']));

			if ($weight === null) {
				$errors[] = sprintf($this->language->get('error_item_weight'), $base_item['name']);
			}

			$quantity = $this->positiveInt($this->postedText($item_fields, 'quantity', (string)$base_item['quantity']));

			if ($quantity === null) {
				$errors[] = sprintf($this->language->get('error_item_quantity'), $base_item['name']);
			}

			$ware_key = $this->postedText($item_fields, 'ware_key', (string)$base_item['ware_key']);

			if ($ware_key === '' || mb_strlen($ware_key, 'UTF-8') > 20) {
				$errors[] = sprintf($this->language->get('error_item_ware_key'), $base_item['name']);
			}

			$item_comment = $this->postedText($item_fields, 'comment', (string)$base_item['name']);

			if ($item_comment === '') {
				$item_comment = (string)$base_item['name'];
			}

			if (mb_strlen($item_comment, 'UTF-8') > 255) {
				$errors[] = sprintf($this->language->get('error_item_comment'), $base_item['name']);
				$item_comment = mb_substr($item_comment, 0, 255);
			}

			$price_text = $this->postedText($item_fields, 'price', (string)$base_item['price']);
			$price = $price_text === '' ? null : $this->nonNegativeNumber($price_text);

			if ($price === null) {
				$errors[] = sprintf($this->language->get('error_item_price'), $base_item['name']);
			}

			$payment_text = $this->postedText($item_fields, 'payment', (string)$base_item['payment']);
			$payment = $payment_text === '' ? 0.0 : $this->nonNegativeNumber($payment_text);

			if ($payment === null) {
				$errors[] = sprintf($this->language->get('error_item_payment'), $base_item['name']);
			}

			$vat_rate_text = $this->postedText($item_fields, 'vat_rate', '');

			if ($vat_rate_text !== '' && $this->nonNegativeNumber($vat_rate_text) === null) {
				$errors[] = sprintf($this->language->get('error_item_vat_rate'), $base_item['name']);
				$vat_rate_text = '';
			}

			$vat_sum_text = $this->postedText($item_fields, 'vat_sum', '');

			if ($vat_sum_text !== '' && $this->nonNegativeNumber($vat_sum_text) === null) {
				$errors[] = sprintf($this->language->get('error_item_vat_sum'), $base_item['name']);
				$vat_sum_text = '';
			}

			$length = null;
			$width = null;
			$height = null;

			if ($pack_mode === 'separate') {
				$length = $this->positiveInt($this->postedText($item_fields, 'length', (string)max(1, (int)ceil($base_item['length']))));
				$width = $this->positiveInt($this->postedText($item_fields, 'width', (string)max(1, (int)ceil($base_item['width']))));
				$height = $this->positiveInt($this->postedText($item_fields, 'height', (string)max(1, (int)ceil($base_item['height']))));

				if ($length === null || $width === null || $height === null) {
					$errors[] = sprintf($this->language->get('error_item_dimensions'), $base_item['name']);
				}

				$length = $length !== null ? $length : max(1, (int)ceil($base_item['length']));
				$width = $width !== null ? $width : max(1, (int)ceil($base_item['width']));
				$height = $height !== null ? $height : max(1, (int)ceil($base_item['height']));
			}

			$item_weight = $weight !== null ? $weight : (int)$base_item['weight'];
			$item_quantity = $quantity !== null ? $quantity : (int)$base_item['quantity'];

			$item_overrides[$op_id] = [
				'weight'   => $item_weight,
				'quantity' => $item_quantity,
				'ware_key' => $ware_key !== '' ? $ware_key : (string)$base_item['ware_key'],
				'comment'  => $item_comment,
				'price'    => $price !== null ? $price : (float)$base_item['price'],
				'payment'  => $payment !== null ? $payment : (float)$base_item['payment'],
				'vat_rate' => $vat_rate_text,
				'vat_sum'  => $vat_sum_text,
			];

			if ($pack_mode === 'separate') {
				$item_overrides[$op_id]['length'] = $length;
				$item_overrides[$op_id]['width'] = $width;
				$item_overrides[$op_id]['height'] = $height;
			}

			$total_weight += $item_weight * $item_quantity;
		}

		if ($tariff_code <= 0) {
			$errors[] = $this->language->get('error_tariff');
		} else {
			$known_tariffs = array_map('strval', (array)$this->statics->get('variants_map'));

			foreach ((array)$this->statics->get('variants') as $variant_key => $variant) {
				$known_tariffs[] = isset($variant['code']) ? (string)$variant['code'] : (string)$variant_key;
			}

			if (!in_array((string)$tariff_code, $known_tariffs, true)) {
				$errors[] = sprintf($this->language->get('error_tariff_exists'), $tariff_code);
			}

			$pickup_tariffs = array_map('strval', (array)$this->statics->get('variants_map'));
			$is_pickup = in_array((string)$tariff_code, $pickup_tariffs, true);

			if ($is_pickup) {
				if ($delivery_point === '') {
					$errors[] = $this->language->get('error_pvz_required');
				}
			} else {
				if ($delivery_point !== '') {
					$errors[] = $this->language->get('error_pvz_not_allowed');
				}

				if ($to_address === '') {
					$errors[] = $this->language->get('error_address_required');
				}
			}
		}

		if (isset($fields['assign']) && is_array($fields['assign'])) {
			foreach ($fields['assign'] as $op_id => $number) {
				$assign[(int)$op_id] = (int)$number;
			}
		}

		if (isset($fields['services']) && is_array($fields['services'])) {
			$services = array_map('strval', $fields['services']);
		}

		if ($pack_mode === 'single') {
			$raw_places = isset($fields['places']) && is_array($fields['places']) ? $fields['places'] : [];
			$raw_count = 0;

			foreach ($raw_places as $number => $place) {
				$number = (int)$number;

				if ($number < 1 || $number > 50 || !is_array($place)) {
					continue;
				}

				$raw_count++;

				$weight = $this->positiveInt(isset($place['weight']) ? $place['weight'] : null);
				$length = $this->positiveInt(isset($place['length']) ? $place['length'] : null);
				$width = $this->positiveInt(isset($place['width']) ? $place['width'] : null);
				$height = $this->positiveInt(isset($place['height']) ? $place['height'] : null);

				if ($weight === null) {
					$errors[] = sprintf($this->language->get('error_place_weight'), $number);
				}

				if ($length === null || $width === null || $height === null) {
					$errors[] = sprintf($this->language->get('error_place_dimensions'), $number);
				}

				if ($weight !== null && $length !== null && $width !== null && $height !== null) {
					$places[$number] = [
						'weight' => $weight,
						'length' => $length,
						'width'  => $width,
						'height' => $height,
					];
				}
			}

			if (!$raw_count) {
				$errors[] = $this->language->get('error_places');
			}
		}

		$overrides = [
			'recipient_name'   => $recipient_name,
			'recipient_phone'  => $recipient_phone,
			'recipient_email'  => $recipient_email,
			'to_city'          => $to_city,
			'to_city_code'     => $to_city_code,
			'to_address'       => $to_address,
			'comment'          => $comment,
			'delivery_cost'    => $delivery_cost !== null ? $delivery_cost : 0,
			'delivery_vat_rate' => $delivery_vat_rate_text,
			'delivery_vat_sum' => $delivery_vat_sum_text,
			'seller_name'      => $this->postedText($fields, 'seller_name', ''),
			'seller_inn'       => $this->postedText($fields, 'seller_inn', ''),
			'seller_phone'     => $this->postedText($fields, 'seller_phone', ''),
			'seller_address'   => $this->postedText($fields, 'seller_address', ''),
			'seller_ownership' => $this->postedText($fields, 'seller_ownership', ''),
			'pack_mode'        => $pack_mode,
			'items'            => $item_overrides,
			'total_weight'     => $total_weight,
		];

		return $errors;
	}

	protected function postedText($fields, $key, $default = '') {
		if (!is_array($fields) || !array_key_exists($key, $fields)) {
			return trim((string)$default);
		}

		if (is_array($fields[$key]) || is_object($fields[$key])) {
			return trim((string)$default);
		}

		return trim((string)$fields[$key]);
	}

	protected function positiveInt($value) {
		if (is_array($value) || is_object($value)) {
			return null;
		}

		$value = trim((string)$value);

		if ($value === '' || !is_numeric($value) || (float)$value <= 0) {
			return null;
		}

		return max(1, (int)round((float)$value));
	}

	protected function nonNegativeNumber($value) {
		if (is_array($value) || is_object($value)) {
			return null;
		}

		$value = trim((string)$value);

		if ($value === '' || !is_numeric($value) || (float)$value < 0) {
			return null;
		}

		return (float)$value;
	}

	protected function getSelectedOrders() {
		$ids = [];

		if (isset($this->request->post['selected']) && is_array($this->request->post['selected'])) {
			$ids = $this->request->post['selected'];
		} elseif (isset($this->request->get['order_id'])) {
			$ids = [$this->request->get['order_id']];
		}

		return array_values(array_unique(array_filter(array_map('intval', $ids))));
	}

	protected function backToList($success = '', $warning = '') {
		if ($success !== '') {
			$this->session->data['success'] = $success;
		}

		if ($warning !== '') {
			$this->session->data['warning'] = $warning;
		}

		$this->response->redirect($this->sdek->getLinkExtension('order'));
	}

	protected function refreshOrder($order_id, $uuid) {
		$result = $this->api->getOrder($uuid);

		if ($result['http'] != 200 || !isset($result['body']['entity'])) {
			return $result['errors'] ? $result['errors'] : ['HTTP ' . $result['http']];
		}

		$entity = $result['body']['entity'];

		if (!empty($entity['cdek_number'])) {
			$this->{$this->sdek->getModel()}->setCdekNumber($order_id, $entity['cdek_number']);
		}

		if (!empty($entity['statuses'])) {
			foreach ($entity['statuses'] as $status) {
				if (isset($status['code']) && isset($status['date_time'])) {
					$this->{$this->sdek->getModel()}->addOrderStatus($order_id, $status);
				}
			}
		}

		return [];
	}

	protected function printForm($kind) {
		$this->load->language($this->sdek->getRoute());

		$this->load->model($this->sdek->getRoute());

		$uuids = [];

		foreach ($this->getSelectedOrders() as $order_id) {
			$row = $this->{$this->sdek->getModel()}->getExportOrder($order_id);

			if ($row && $row['uuid']) {
				$uuids[] = $row['uuid'];
			}
		}

		if (!$uuids || count($uuids) > 100) {
			$this->backToList('', $this->language->get('error_print'));
		}

		$prefix = $this->sdek->getPrefix();
		$copy = (int)$this->config->get($prefix . '_copy_count');
		$format = $this->config->get($prefix . '_barcode_format');

		$result = $this->api->createPrint($kind, $uuids, $copy > 0 ? $copy : 2, in_array($format, ['A4', 'A5', 'A6', 'A7']) ? $format : 'A4');

		if ($result['http'] != 202 || $result['errors'] || !isset($result['body']['entity']['uuid'])) {
			$this->backToList('', sprintf($this->language->get('error_print_request'), $result['errors'] ? implode('; ', $result['errors']) : 'HTTP ' . $result['http']));
		}

		$print_uuid = $result['body']['entity']['uuid'];
		$ready = false;

		for ($i = 0; $i < 20 && !$ready; $i++) {
			usleep(500000);

			$state = $this->api->getPrint($kind, $print_uuid);

			if ($state['http'] == 200 && !empty($state['body']['entity']['statuses'])) {
				foreach ($state['body']['entity']['statuses'] as $status) {
					if (isset($status['code']) && $status['code'] == 'READY') {
						$ready = true;
					}
				}
			}
		}

		$file = $ready ? $this->api->downloadPrint($kind, $print_uuid) : false;

		if (!$file || !$file['pdf']) {
			$this->backToList('', $this->language->get('error_print_ready'));
		}

		$this->response->addHeader('Content-Type: application/pdf');
		$this->response->addHeader('Content-Disposition: inline; filename="' . $this->code . '_' . $kind . '.pdf"');
		$this->response->setOutput($file['body']);
	}

	public function invoice() {
		$this->printForm('orders');
	}

	public function sticker() {
		$this->printForm('barcodes');
	}

	public function courier() {
		$this->load->language($this->sdek->getRoute());

		$this->document->setTitle($this->language->get('heading_title_courier'));

		$this->load->model($this->sdek->getRoute());

		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
		$row = $this->{$this->sdek->getModel()}->getExportOrder($order_id);

		if (!$row || !$row['uuid']) {
			$this->backToList('', $this->language->get('error_courier_order'));
		}

		$data['breadcrumbs'] = $this->sdek->getBreadcrumbs(false, [[
			'text' => $this->language->get('heading_title_order'),
			'href' => $this->sdek->getLinkExtension('order'),
		], [
			'text' => $this->language->get('heading_title_courier'),
			'href' => $this->sdek->getLinkExtension('courier', '&order_id=' . $order_id),
		]]);

		$data['order_id'] = $order_id;
		$data['cdek_number'] = $row['cdek_number'];
		$data['intake_date'] = date('Y-m-d', strtotime('+1 day'));
		$data['time_from'] = '10:00';
		$data['time_to'] = '18:00';
		$data['action'] = $this->sdek->getLinkExtension('exportCourier');
		$data['cancel'] = $this->sdek->getLinkExtension('order');
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->sdek->getView('courier'), $data));
	}

	public function exportCourier() {
		$this->load->language($this->sdek->getRoute());

		$this->load->model($this->sdek->getRoute());

		$post = $this->request->post;
		$order_id = isset($post['order_id']) ? (int)$post['order_id'] : 0;
		$row = $this->{$this->sdek->getModel()}->getExportOrder($order_id);

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !$this->sdek->validate() || !$row || !$row['uuid']) {
			$this->backToList('', $this->language->get('error_permission'));
		}

		$payload = [
			'order_uuid'       => $row['uuid'],
			'intake_date'      => isset($post['intake_date']) ? $post['intake_date'] : '',
			'intake_time_from' => isset($post['time_from']) ? $post['time_from'] : '',
			'intake_time_to'   => isset($post['time_to']) ? $post['time_to'] : '',
			'need_call'        => !empty($post['need_call']),
		];

		if (!empty($post['comment'])) {
			$payload['comment'] = mb_substr($post['comment'], 0, 255);
		}

		$result = $this->api->createIntake($payload);

		if ($result['http'] == 202 && !$result['errors'] && isset($result['body']['entity']['uuid'])) {
			$this->{$this->sdek->getModel()}->setIntake($order_id, $result['body']['entity']['uuid']);

			$this->backToList(sprintf($this->language->get('text_courier_success'), $order_id));
		}

		$this->backToList('', sprintf($this->language->get('error_order'), $order_id, $result['errors'] ? implode('; ', $result['errors']) : 'HTTP ' . $result['http']));
	}

	public function remove() {
		$this->load->language($this->sdek->getRoute());

		$this->load->model($this->sdek->getRoute());

		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
		$row = $this->{$this->sdek->getModel()}->getExportOrder($order_id);

		if (!$this->sdek->validate() || !$row || !$row['uuid']) {
			$this->backToList('', $this->language->get('error_permission'));
		}

		$result = $this->api->deleteOrder($row['uuid']);

		if ($result['http'] == 202 && !$result['errors']) {
			$this->{$this->sdek->getModel()}->cleanOrder($order_id);

			$this->backToList(sprintf($this->language->get('text_remove_success'), $order_id));
		}

		$this->backToList('', sprintf($this->language->get('error_order'), $order_id, $result['errors'] ? implode('; ', $result['errors']) : 'HTTP ' . $result['http']));
	}

	public function remove_db() {
		$this->load->language($this->sdek->getRoute());

		$this->load->model($this->sdek->getRoute());

		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;

		if (!$this->sdek->validate()) {
			$this->backToList('', $this->language->get('error_permission'));
		}

		$this->{$this->sdek->getModel()}->removeOrderFromModule($order_id);

		$this->backToList(sprintf($this->language->get('text_remove_db_success'), $order_id));
	}

	public function orderFormJs(&$route, &$data, &$output) {
		if (!$this->config->get($this->sdek->getPrefix() . '_status')) {
			return;
		}

		$search = <<<'JS'
if (json['shipping_methods']) {
JS;

		if (strpos($output, $search) !== false && strpos($output, '$(\'.sdek_v2\').remove();') === false) {
			$output = str_replace($search, $search . "\n" . '$(\'.sdek_v2\').remove();' . "\n", $output);
		}

		$search = <<<'JS'
for (j in json['shipping_methods'][i]['quote']) {
JS;

		$add = <<<'JS'
if (json['shipping_methods'][i]['quote'][j]['code'][0] == 'sdek_v2') {
  $('select[name=\'shipping_method\']').parent().after(json['shipping_methods'][i]['quote'][j]['description']);
}
JS;

		if (strpos($output, $search) !== false && strpos($output, "quote'][j]['code'][0] == 'sdek_v2'") === false) {
			$output = str_replace($search, $search . "\n" . $add, $output);
		}

		$search = <<<'JS'
$('select[name=\'shipping_method\']').html(html);
JS;

		$add = <<<'JS'
$('div[data-shipping="' + $('select[name=\'shipping_method\'] option:selected').val() + '"]').removeClass('hidden');
JS;

		if (strpos($output, $search) !== false && strpos($output, 'div[data-shipping="') === false) {
			$output = str_replace($search, $search . "\n" . $add, $output);
		}

		$search = <<<'JS'
$('#button-shipping-method').on('click', function() {
JS;

		if (strpos($output, $search) !== false && strpos($output, 'function sdek_v2_set_pickup_id') === false) {
			$catalog = isset($data['catalog']) ? (string)$data['catalog'] : '';
			$api_token = isset($data['api_token']) ? (string)$data['api_token'] : '';
			$catalog = str_replace(array('\\', "'"), array('\\\\', "\\'"), $catalog);
			$api_token = str_replace(array('\\', "'"), array('\\\\', "\\'"), $api_token);

			$add = <<<'JS'
function sdek_v2_set_pickup_id(id, type) {
  $.ajax({
    url: '{{CATALOG}}index.php?route=extension/shipping/' + $('select[name=\'shipping_method\'] option:selected').val().split('.')[0] + '/setPickupId&api_token={{API_TOKEN}}&store_id=' + $('select[name=\'store_id\'] option:selected').val(),
    type: 'post',
    data: 'id=' + id + '&type=' + type,
    dataType: 'json',
    crossDomain: true,
    beforeSend: function() {
      $('#button-shipping-method').button('loading');
      $('.sdek_v2 > div').append(' <i class="fa fa-circle-o-notch fa-spin"></i>');
    },
    complete: function() {
      $('#button-shipping-address').click();
      $('#button-shipping-method').button('reset');
      $('.sdek_v2 .fa-spin').remove();
    }
  });
};

$('#input-shipping-method').on('change', function() {
  $('.sdek_v2').addClass('hidden');
  $('div[data-shipping="' + $(this).val() + '"]').removeClass('hidden');
});
JS;

			$add = str_replace(array('{{CATALOG}}', '{{API_TOKEN}}'), array($catalog, $api_token), $add);

			$output = str_replace($search, $add . "\n" . $search, $output);
		}
	}

	public function install() {
		if (!$this->user->hasPermission('modify', 'extension/extension/shipping')) {
			return;
		}

		$legacy_menu = DIR_APPLICATION . 'controller/extension/shipping/' . $this->code . '_menu.php';

		if (is_file($legacy_menu)) {
			@unlink($legacy_menu);
		}

		$this->load->model('setting/event');

		foreach (['checkout_js', 'validate_pickup', 'order_add', 'order_edit', 'admin_menu', 'order_form', 'shipping_view'] as $event) {
			$this->model_setting_event->deleteEventByCode($this->code . '_' . $event);
		}

		$this->model_setting_event->addEvent($this->code . '_checkout_js', 'catalog/controller/common/header/before', 'extension/shipping/' . $this->code . '/addCheckoutJs');
		$this->model_setting_event->addEvent($this->code . '_validate_pickup', 'catalog/controller/checkout/shipping_method/save/before', 'extension/shipping/' . $this->code . '/validatePickup');
		$this->model_setting_event->addEvent($this->code . '_order_add', 'catalog/model/checkout/order/addOrder/after', 'extension/shipping/' . $this->code . '/addOrderAfter');
		$this->model_setting_event->addEvent($this->code . '_order_edit', 'catalog/model/checkout/order/editOrder/after', 'extension/shipping/' . $this->code . '/editOrderAfter');
		$this->model_setting_event->addEvent($this->code . '_admin_menu', 'admin/view/common/column_left/before', 'common/' . $this->code . '_menu/addMenu');
		$this->model_setting_event->addEvent($this->code . '_order_form', 'admin/view/sale/order_form/after', 'extension/shipping/' . $this->code . '/orderFormJs');
		$this->model_setting_event->addEvent($this->code . '_shipping_view', 'catalog/view/checkout/shipping_method/after', 'extension/shipping/' . $this->code . '/shippingMethodDescription');

		$this->load->model($this->sdek->getRoute());

		$this->{$this->sdek->getModel()}->install();
	}

	public function uninstall() {
		if (!$this->user->hasPermission('modify', 'extension/extension/shipping')) {
			return;
		}

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode($this->code . '_checkout_js');
		$this->model_setting_event->deleteEventByCode($this->code . '_validate_pickup');
		$this->model_setting_event->deleteEventByCode($this->code . '_order_add');
		$this->model_setting_event->deleteEventByCode($this->code . '_order_edit');
		$this->model_setting_event->deleteEventByCode($this->code . '_admin_menu');
		$this->model_setting_event->deleteEventByCode($this->code . '_order_form');
		$this->model_setting_event->deleteEventByCode($this->code . '_shipping_view');

		$this->load->model($this->sdek->getRoute());

		$this->{$this->sdek->getModel()}->uninstall();
	}
}
