<?php
class ControllerCommonSdekV2Menu extends Controller {
	public function addMenu(&$route, &$data, &$code = null) {
		if (!$this->config->get('shipping_sdek_v2_status') || !$this->config->get('shipping_sdek_v2_admin_menu') || !$this->user->hasPermission('access', 'extension/shipping/sdek_v2')) {
			return;
		}

		if (!isset($data['menus']) || !is_array($data['menus'])) {
			$data['menus'] = array();
		}

		$user_token = isset($this->session->data['user_token']) ? $this->session->data['user_token'] : '';

		$children = array();

		$children[] = array(
			'name'     => '<span class="fa fa-truck fa-fw"></span> Настройки',
			'href'     => $this->url->link('extension/shipping/sdek_v2', 'user_token=' . $user_token, true),
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-shopping-cart fa-fw"></span> Заказы',
			'href'     => $this->url->link('extension/shipping/sdek_v2/order', 'user_token=' . $user_token, true),
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-file-text-o fa-fw"></span> Документация<script>var s=document.currentScript.parentNode;s.target="_blank";s.rel="noopener";</script>',
			'href'     => 'https://tom-opencart.github.io/sdek_v2/',
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-book fa-fw"></span> Документация API<script>var s=document.currentScript.parentNode;s.target="_blank";s.rel="noopener";</script>',
			'href'     => 'https://apidoc.cdek.ru/',
			'children' => array()
		);

		$children[] = array(
			'name'     => '<span class="fa fa-user fa-fw"></span> Кабинет СДЭК<script>var s=document.currentScript.parentNode;s.target="_blank";s.rel="noopener";</script>',
			'href'     => 'https://lk.cdek.ru',
			'children' => array()
		);

		$data['menus'][] = array(
			'id'       => 'menu-sdek-v2',
			'icon'     => 'fa-cube',
			'name'     => 'СДЭК',
			'href'     => '',
			'children' => $children
		);
	}
}
