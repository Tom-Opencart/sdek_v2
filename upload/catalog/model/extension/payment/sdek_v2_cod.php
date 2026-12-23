<?php
class ModelExtensionPaymentSdekV2Cod extends Model {
	public function getMethod($address, $total) {
		$this->load->language('extension/payment/sdek_v2_cod');

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "zone_to_geo_zone WHERE geo_zone_id = '" . (int)$this->config->get('payment_sdek_v2_cod_geo_zone_id') . "' AND country_id = '" . (int)$address['country_id'] . "' AND (zone_id = '" . (int)$address['zone_id'] . "' OR zone_id = '0')");

		if (!isset($this->session->data['shipping_method']['code']) || strpos($this->session->data['shipping_method']['code'], 'sdek_v2.') !== 0) {
			$status = false;
		} elseif ($this->config->get('payment_sdek_v2_cod_total') > 0 && $this->config->get('payment_sdek_v2_cod_total') > $total) {
			$status = false;
		} elseif ($this->config->get('payment_sdek_v2_cod_max_total') > 0 && $this->config->get('payment_sdek_v2_cod_max_total') < $total) {
			$status = false;
		} elseif (!$this->cart->hasShipping() || !$this->isPointAllowed()) {
			$status = false;
		} elseif (!$this->config->get('payment_sdek_v2_cod_geo_zone_id')) {
			$status = true;
		} elseif ($query->num_rows) {
			$status = true;
		} else {
			$status = false;
		}

		$method_data = array();

		if ($status) {
			$method_data = array(
				'code'       => 'sdek_v2_cod',
				'title'      => $this->language->get('text_title'),
				'terms'      => '',
				'sort_order' => $this->config->get('payment_sdek_v2_cod_sort_order')
			);
		}

		return $method_data;
	}

	protected function isPointAllowed() {
		$tariff = (string)(int)substr(strrchr($this->session->data['shipping_method']['code'], '_'), 1);
		$statics = new \Config();
		$statics->load('sdek_v2');
		$type = '';

		if (in_array($tariff, (array)$statics->get('variants_pvz'), true)) {
			$type = 'pvz';
		} elseif (in_array($tariff, (array)$statics->get('variants_postamat'), true)) {
			$type = 'postamat';
		}

		if ($type === '' || empty($this->session->data['sdek_v2'][$type])) {
			return true;
		}

		$query = $this->db->query("SELECT allowed_cod FROM `" . DB_PREFIX . "sdek_v2_point` WHERE code = '" . $this->db->escape((string)$this->session->data['sdek_v2'][$type]) . "'");

		return !$query->num_rows || (int)$query->row['allowed_cod'] == 1;
	}
}
