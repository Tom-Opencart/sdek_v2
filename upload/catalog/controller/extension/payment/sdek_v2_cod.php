<?php
class ControllerExtensionPaymentSdekV2Cod extends Controller {
	public function index() {
		$this->load->language('extension/payment/sdek_v2_cod');

		$data = [];

		$data['button_confirm'] = $this->language->get('button_confirm');
		$data['text_loading'] = $this->language->get('text_loading');

		return $this->load->view('extension/payment/sdek_v2_cod', $data);
	}

	public function confirm() {
		$json = array();

		if (isset($this->session->data['payment_method']['code']) && $this->session->data['payment_method']['code'] == 'sdek_v2_cod' && isset($this->session->data['order_id'])) {
			$this->load->model('checkout/order');

			$this->model_checkout_order->addOrderHistory($this->session->data['order_id'], $this->config->get('payment_sdek_v2_cod_order_status_id'));

			$json['redirect'] = $this->url->link('checkout/success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
