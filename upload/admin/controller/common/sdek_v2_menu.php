<?php
class ControllerCommonSdekV2Menu extends Controller {
	public function addMenu(&$route, &$data = null, &$output = null) {
		if (!$this->config->get('shipping_sdek_v2_status') || !$this->config->get('shipping_sdek_v2_admin_menu') || !$this->user->hasPermission('access', 'extension/shipping/sdek_v2')) {
			return;
		}

		$this->load->language('common/sdek_v2_menu');

		if (!isset($data['menus']) || !is_array($data['menus'])) {
			$data['menus'] = array();
		}

		$user_token = isset($this->session->data['user_token']) ? $this->session->data['user_token'] : '';

		$children = array();

		$target = '<script>var a=document.currentScript.parentNode;a.target="_blank";a.rel="noopener";</script>';

		$children[] = array(
			'name'     => '<span class="fa fa-truck fa-fw"></span> ' . $this->language->get('text_sdek_v2_settings'),
			'href'     => $this->url->link('extension/shipping/sdek_v2', 'user_token=' . $user_token, true),
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-shopping-cart fa-fw"></span> ' . $this->language->get('text_sdek_v2_orders'),
			'href'     => $this->url->link('extension/shipping/sdek_v2/order', 'user_token=' . $user_token, true),
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-file-text-o fa-fw"></span> ' . $this->language->get('text_sdek_v2_docs') . $target,
			'href'     => 'https://tom-opencart.github.io/sdek_v2/',
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-book fa-fw"></span> ' . $this->language->get('text_sdek_v2_api_docs') . $target,
			'href'     => 'https://apidoc.cdek.ru/',
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-user fa-fw"></span> ' . $this->language->get('text_sdek_v2_account') . $target,
			'href'     => 'https://lk.cdek.ru',
			'children' => array()
		);

		$data['menus'][] = array(
			'id'       => 'menu-sdek-v2',
			'icon'     => 'fa-cube',
			'name'     => $this->language->get('text_sdek_v2'),
			'href'     => '',
			'children' => $children
		);
	}
}
