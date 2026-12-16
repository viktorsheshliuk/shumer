<?php
class ControllerExtensionModuleNotificationTelegram extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/notificationTelegram');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('module_notificationTelegram', $this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$data['error_warning'] = implode('<br>', $this->error);

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/module/notificationTelegram', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/module/notificationTelegram', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		$data['test_url'] = html_entity_decode($this->url->link('extension/module/notificationTelegram/testToken', 'user_token=' . $this->session->data['user_token'], true), ENT_QUOTES, 'UTF-8');

		$fields = array('boot_token', 'chat_ids', 'order_alert', 'customer_alert', 'return_alert', 'meassage', 'new_account_meassage', 'status');

		foreach ($fields as $field) {
			$key = 'module_notificationTelegram_' . $field;

			// Після невдалого збереження показуємо надіслане (знятий прапорець у POST відсутній)
			if ($this->request->server['REQUEST_METHOD'] == 'POST') {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : '';
			} else {
				$data[$key] = $this->config->get($key);
			}
		}

		$data['module_notificationTelegram_chat_ids'] = $data['module_notificationTelegram_chat_ids'] ? (array)$data['module_notificationTelegram_chat_ids'] : array('');

		if (!$data['module_notificationTelegram_meassage']) {
			$data['module_notificationTelegram_meassage'] = $this->language->get('text_order_template');
		}

		if (!$data['module_notificationTelegram_new_account_meassage']) {
			$data['module_notificationTelegram_new_account_meassage'] = $this->language->get('text_account_template');
		}

		$data['order_placeholders'] = array('order_id', 'date_added', 'firstname', 'lastname', 'customer_group', 'telephone', 'email', 'total', 'products', 'comment', 'payment_method', 'shipping_method', 'shipping_city', 'shipping_address_1', 'shipping_zone', 'shipping_postcode', 'shipping_firstname', 'shipping_lastname', 'order_status', 'store_name');
		$data['account_placeholders'] = array('firstname', 'lastname', 'telephone', 'email', 'customer_group');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/notificationTelegram', $data));
	}

	public function install() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('notificationTelegram');

		$this->model_setting_event->addEvent('notificationTelegram', 'catalog/model/checkout/order/addOrderHistory/after', 'extension/module/notificationTelegram/sendOrderAlert');
		$this->model_setting_event->addEvent('notificationTelegram', 'catalog/model/account/customer/addCustomer/after', 'extension/module/notificationTelegram/sendAccountAlert');
		$this->model_setting_event->addEvent('notificationTelegram', 'catalog/model/account/return/addReturn/after', 'extension/module/notificationTelegram/sendReturnProductAlert');
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('notificationTelegram');

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_notificationTelegram');
	}

	// Тестове повідомлення з ще не збереженими токеном і Chat ID
	public function testToken() {
		$this->load->language('extension/module/notificationTelegram');

		$json = array();

		$token = isset($this->request->post['token']) ? trim($this->request->post['token']) : '';
		$chat_id = isset($this->request->post['chat_id']) ? trim($this->request->post['chat_id']) : '';

		if (!$this->user->hasPermission('modify', 'extension/module/notificationTelegram')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($this->request->server['REQUEST_METHOD'] != 'POST') {
			$json['error'] = $this->language->get('error_request');
		} elseif (!$this->isToken($token)) {
			$json['error'] = $this->language->get('error_token');
		} elseif (!$this->isChatId($chat_id)) {
			$json['error'] = $this->language->get('error_chat_id');
		} else {
			$curl = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');

			curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($curl, CURLOPT_POST, true);
			curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 3);
			curl_setopt($curl, CURLOPT_TIMEOUT, 5);
			curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(array(
				'chat_id' => $chat_id,
				'text'    => $this->language->get('text_test_message') . ' ' . html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8')
			), '', '&'));

			$response = curl_exec($curl);
			$error = curl_error($curl);

			curl_close($curl);

			$result = json_decode((string)$response, true);

			if (!empty($result['ok'])) {
				$json['success'] = $this->language->get('text_sent_success');
			} elseif (isset($result['description'])) {
				$json['error'] = $result['description'];
			} else {
				$json['error'] = $this->language->get('error_request') . ($error ? ': ' . str_replace($token, '***', $error) : '');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/notificationTelegram')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$token = isset($this->request->post['module_notificationTelegram_boot_token']) ? trim($this->request->post['module_notificationTelegram_boot_token']) : '';
		$chat_ids = isset($this->request->post['module_notificationTelegram_chat_ids']) ? (array)$this->request->post['module_notificationTelegram_chat_ids'] : array();
		$chat_ids = array_values(array_filter(array_map('trim', $chat_ids), 'strlen'));

		$this->request->post['module_notificationTelegram_boot_token'] = $token;
		$this->request->post['module_notificationTelegram_chat_ids'] = $chat_ids;

		// Порожні дані дозволені лише для вимкненого модуля
		$enabled = !empty($this->request->post['module_notificationTelegram_status']);

		if (($enabled || $token !== '') && !$this->isToken($token)) {
			$this->error['token'] = $this->language->get('error_token');
		}

		if ($enabled && !$chat_ids) {
			$this->error['chat_empty'] = $this->language->get('error_chat_empty');
		}

		foreach ($chat_ids as $chat_id) {
			if (!$this->isChatId($chat_id)) {
				$this->error['chat_id'] = $this->language->get('error_chat_id');
			}
		}

		return !$this->error;
	}

	private function isToken($token) {
		return (bool)preg_match('/^\d+:[\w-]+$/D', $token);
	}

	private function isChatId($chat_id) {
		return (bool)preg_match('/^(-?\d+|@\w+)$/D', $chat_id);
	}
}
