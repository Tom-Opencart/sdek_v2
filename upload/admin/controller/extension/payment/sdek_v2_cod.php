<?php
class ControllerExtensionPaymentSdekV2Cod extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/payment/sdek_v2_cod');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('payment_sdek_v2_cod', $this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true));
		}

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/payment/sdek_v2_cod', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/payment/sdek_v2_cod', 'user_token=' . $this->session->data['user_token'], true);

		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true);

		if (isset($this->request->post['payment_sdek_v2_cod_total'])) {
			$data['payment_sdek_v2_cod_total'] = $this->request->post['payment_sdek_v2_cod_total'];
		} else {
			$data['payment_sdek_v2_cod_total'] = $this->config->get('payment_sdek_v2_cod_total');
		}

		if (isset($this->request->post['payment_sdek_v2_cod_order_status_id'])) {
			$data['payment_sdek_v2_cod_order_status_id'] = $this->request->post['payment_sdek_v2_cod_order_status_id'];
		} else {
			$data['payment_sdek_v2_cod_order_status_id'] = $this->config->get('payment_sdek_v2_cod_order_status_id');
		}

		if (isset($this->request->post['payment_sdek_v2_cod_geo_zone_id'])) {
			$data['payment_sdek_v2_cod_geo_zone_id'] = $this->request->post['payment_sdek_v2_cod_geo_zone_id'];
		} else {
			$data['payment_sdek_v2_cod_geo_zone_id'] = $this->config->get('payment_sdek_v2_cod_geo_zone_id');
		}

		if (isset($this->request->post['payment_sdek_v2_cod_status'])) {
			$data['payment_sdek_v2_cod_status'] = $this->request->post['payment_sdek_v2_cod_status'];
		} else {
			$data['payment_sdek_v2_cod_status'] = $this->config->get('payment_sdek_v2_cod_status');
		}

		if (isset($this->request->post['payment_sdek_v2_cod_sort_order'])) {
			$data['payment_sdek_v2_cod_sort_order'] = $this->request->post['payment_sdek_v2_cod_sort_order'];
		} else {
			$data['payment_sdek_v2_cod_sort_order'] = $this->config->get('payment_sdek_v2_cod_sort_order');
		}

		if (isset($this->request->post['payment_sdek_v2_cod_max_total'])) {
			$data['payment_sdek_v2_cod_max_total'] = $this->request->post['payment_sdek_v2_cod_max_total'];
		} else {
			$data['payment_sdek_v2_cod_max_total'] = $this->config->get('payment_sdek_v2_cod_max_total');
		}

		if (isset($this->request->post['payment_sdek_v2_cod_fee_type'])) {
			$data['payment_sdek_v2_cod_fee_type'] = $this->request->post['payment_sdek_v2_cod_fee_type'];
		} else {
			$data['payment_sdek_v2_cod_fee_type'] = $this->config->get('payment_sdek_v2_cod_fee_type');
		}

		if (isset($this->request->post['payment_sdek_v2_cod_fee'])) {
			$data['payment_sdek_v2_cod_fee'] = $this->request->post['payment_sdek_v2_cod_fee'];
		} else {
			$data['payment_sdek_v2_cod_fee'] = $this->config->get('payment_sdek_v2_cod_fee');
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('localisation/geo_zone');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data = array_merge($this->language->all(), $data);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/payment/sdek_v2_cod', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/payment/sdek_v2_cod')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
