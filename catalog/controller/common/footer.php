<?php
class ControllerCommonFooter extends Controller {
	public function index() {
		$this->load->language('common/footer');

		$this->load->model('catalog/information');

		$data['informations'] = array();

		foreach ($this->model_catalog_information->getInformations() as $result) {
			if ($result['bottom']) {
				$data['informations'][] = array(
					'title' => $result['title'],
					'href'  => $this->url->link('information/information', 'information_id=' . $result['information_id'])
				);
			}
		}

		$this->load->model('catalog/category');

		$data['categories'] = array();

		foreach ($this->model_catalog_category->getCategories(0) as $category) {
			$data['categories'][] = array(
				'name' => $category['name'],
				'href' => $this->url->link('product/category', 'path=' . $category['category_id'])
			);
		}

		$data['home'] = $this->url->link('common/home');
		$data['contact'] = $this->url->link('information/contact');

		if ($this->request->server['HTTPS']) {
			$server = $this->config->get('config_ssl');
		} else {
			$server = $this->config->get('config_url');
		}

		// SVG cannot be uploaded through the image manager, so it lives in the theme
		$svg = 'view/theme/default/image/shumer-logo.svg';

		if (is_file(DIR_APPLICATION . $svg)) {
			$data['logo'] = $server . 'catalog/' . $svg;
		} elseif (is_file(DIR_IMAGE . $this->config->get('config_logo'))) {
			$data['logo'] = $server . 'image/' . $this->config->get('config_logo');
		} else {
			$data['logo'] = '';
		}

		// Settings are already HTML-escaped when saved in admin
		$data['name'] = $this->config->get('config_name');
		$data['telephone'] = $this->config->get('config_telephone');
		$data['telephone_href'] = preg_replace('/[^0-9+]/', '', $data['telephone']);
		$data['email'] = $this->config->get('config_email');
		$data['address'] = nl2br($this->config->get('config_address'));
		$data['open'] = nl2br($this->config->get('config_open'));

		$data['copyright'] = sprintf($this->language->get('text_copyright'), date('Y'), $data['name']);

		// Whos Online
		if ($this->config->get('config_customer_online')) {
			$this->load->model('tool/online');

			if (isset($this->request->server['REMOTE_ADDR'])) {
				$ip = $this->request->server['REMOTE_ADDR'];
			} else {
				$ip = '';
			}

			if (isset($this->request->server['HTTP_HOST']) && isset($this->request->server['REQUEST_URI'])) {
				$url = ($this->request->server['HTTPS'] ? 'https://' : 'http://') . $this->request->server['HTTP_HOST'] . $this->request->server['REQUEST_URI'];
			} else {
				$url = '';
			}

			if (isset($this->request->server['HTTP_REFERER'])) {
				$referer = $this->request->server['HTTP_REFERER'];
			} else {
				$referer = '';
			}

			$this->model_tool_online->addOnline($ip, $this->customer->getId(), $url, $referer);
		}

		$data['scripts'] = $this->document->getScripts('footer');
		$data['styles'] = $this->document->getStyles('footer');
		
		return $this->load->view('common/footer', $data);
	}
}
