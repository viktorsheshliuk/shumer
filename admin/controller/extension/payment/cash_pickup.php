<?php
class ControllerExtensionPaymentCashPickup extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/payment/cash_pickup');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('payment_cash_pickup', $this->request->post);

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
			'href' => $this->url->link('extension/payment/cash_pickup', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/payment/cash_pickup', 'user_token=' . $this->session->data['user_token'], true);

		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true);

		if (isset($this->request->post['payment_cash_pickup_total'])) {
			$data['payment_cash_pickup_total'] = $this->request->post['payment_cash_pickup_total'];
		} else {
			$data['payment_cash_pickup_total'] = $this->config->get('payment_cash_pickup_total');
		}

		if (isset($this->request->post['payment_cash_pickup_order_status_id'])) {
			$data['payment_cash_pickup_order_status_id'] = $this->request->post['payment_cash_pickup_order_status_id'];
		} else {
			$data['payment_cash_pickup_order_status_id'] = $this->config->get('payment_cash_pickup_order_status_id');
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		if (isset($this->request->post['payment_cash_pickup_geo_zone_id'])) {
			$data['payment_cash_pickup_geo_zone_id'] = $this->request->post['payment_cash_pickup_geo_zone_id'];
		} else {
			$data['payment_cash_pickup_geo_zone_id'] = $this->config->get('payment_cash_pickup_geo_zone_id');
		}

		$this->load->model('localisation/geo_zone');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		if (isset($this->request->post['payment_cash_pickup_status'])) {
			$data['payment_cash_pickup_status'] = $this->request->post['payment_cash_pickup_status'];
		} else {
			$data['payment_cash_pickup_status'] = $this->config->get('payment_cash_pickup_status');
		}

		if (isset($this->request->post['payment_cash_pickup_sort_order'])) {
			$data['payment_cash_pickup_sort_order'] = $this->request->post['payment_cash_pickup_sort_order'];
		} else {
			$data['payment_cash_pickup_sort_order'] = $this->config->get('payment_cash_pickup_sort_order');
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/payment/cash_pickup', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/payment/cash_pickup')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}