<?php
class ControllerExtensionAnalyticsGoogleTagManager extends Controller {
	private $error = array();

	private $events = array('view_item', 'view_search_results', 'add_to_cart', 'remove_from_cart', 'view_cart', 'begin_checkout', 'purchase');

	public function index() {
		$this->load->language('extension/analytics/google_tag_manager');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('analytics_google_tag_manager', $this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=analytics', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_container_id'] = isset($this->error['container_id']) ? $this->error['container_id'] : '';

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=analytics', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/analytics/google_tag_manager', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/analytics/google_tag_manager', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=analytics', true);

		foreach (array('status', 'container_id') as $key) {
			$name = 'analytics_google_tag_manager_' . $key;

			$data[$name] = isset($this->request->post[$name]) ? $this->request->post[$name] : $this->config->get($name);
		}

		$data['events'] = array();

		foreach ($this->events as $event) {
			$name = 'analytics_google_tag_manager_' . $event;

			$data['events'][] = array(
				'code'  => $event,
				'name'  => $name,
				'title' => $this->language->get('entry_' . $event),
				'help'  => $this->language->get('help_' . $event),
				'value' => isset($this->request->post[$name]) ? $this->request->post[$name] : $this->config->get($name)
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/analytics/google_tag_manager', $data));
	}

	public function install() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('analytics_google_tag_manager');
		$this->model_setting_event->addEvent('analytics_google_tag_manager', 'catalog/view/common/header/after', 'extension/analytics/google_tag_manager/init');

		$setting = array(
			'analytics_google_tag_manager_status'       => 0,
			'analytics_google_tag_manager_container_id' => ''
		);

		foreach ($this->events as $event) {
			$setting['analytics_google_tag_manager_' . $event] = 1;
		}

		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('analytics_google_tag_manager', $setting);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('analytics_google_tag_manager');

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('analytics_google_tag_manager');
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/analytics/google_tag_manager')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		if (isset($this->request->post['analytics_google_tag_manager_container_id'])) {
			$this->request->post['analytics_google_tag_manager_container_id'] = strtoupper(trim($this->request->post['analytics_google_tag_manager_container_id']));
		}

		if (!isset($this->request->post['analytics_google_tag_manager_container_id']) || !preg_match('/^GTM-[A-Z0-9]+$/', $this->request->post['analytics_google_tag_manager_container_id'])) {
			$this->error['container_id'] = $this->language->get('error_container_id');
		}

		return !$this->error;
	}
}
