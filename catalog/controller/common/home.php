<?php
class ControllerCommonHome extends Controller {
	public function index() {
		$this->document->setTitle($this->config->get('config_meta_title'));
		$this->document->setDescription($this->config->get('config_meta_description'));
		$this->document->setKeywords($this->config->get('config_meta_keyword'));

		if (isset($this->request->get['route'])) {
			$canonical = $this->url->link('common/home');
			if ($this->config->get('config_seo_pro') && !$this->config->get('config_seopro_addslash')) {
				$canonical = rtrim($canonical, '/');
			}
			$this->document->addLink($canonical, 'canonical');
		}

		$this->addStructuredData();

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('common/home', $data));
	}

	private function addStructuredData() {
		$server = $this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$name = $this->document->plainText($this->config->get('config_name'));

		$organization = array(
			'@type' => 'Organization',
			'name'  => $name,
			'url'   => $server
		);

		if (is_file(DIR_IMAGE . $this->config->get('config_logo'))) {
			$organization['logo'] = $server . 'image/' . str_replace(' ', '%20', $this->config->get('config_logo'));
		}

		if ($this->config->get('config_telephone')) {
			$organization['telephone'] = $this->config->get('config_telephone');
		}

		$this->document->addJsonLd($organization);

		$search = html_entity_decode($this->url->link('product/search'), ENT_QUOTES, 'UTF-8');

		$this->document->addJsonLd(array(
			'@type'           => 'WebSite',
			'name'            => $name,
			'url'             => $server,
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $search . (strpos($search, '?') === false ? '?' : '&') . 'search={search_term_string}',
				'query-input' => 'required name=search_term_string'
			)
		));
	}
}