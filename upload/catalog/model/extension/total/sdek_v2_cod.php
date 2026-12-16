<?php
class ModelExtensionTotalSdekV2Cod extends Model {
	public function getTotal($total) {
		if (!isset($this->session->data['payment_method']['code']) || $this->session->data['payment_method']['code'] != 'sdek_v2_cod') {
			return;
		}

		$type = $this->config->get('payment_sdek_v2_cod_fee_type');
		$value = (float)$this->config->get('payment_sdek_v2_cod_fee');

		if ($value <= 0) {
			return;
		}

		if ($type == 'fixed') {
			$fee = $value;
		} elseif ($type == 'percent') {
			$fee = $total['total'] * $value / 100;
		} else {
			return;
		}

		$fee = round($fee, 2);

		if ($fee <= 0) {
			return;
		}

		$this->load->language('extension/total/sdek_v2_cod');

		$total['totals'][] = array(
			'code'       => 'sdek_v2_cod',
			'title'      => $this->language->get('text_sdek_v2_cod'),
			'value'      => $fee,
			'sort_order' => $this->config->get('total_sdek_v2_cod_sort_order')
		);

		$total['total'] += $fee;
	}
}
