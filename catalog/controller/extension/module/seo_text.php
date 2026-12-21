<?php
class ControllerExtensionModuleSeoText extends Controller {
	public function index($setting) {
		$language_id = $this->config->get('config_language_id');

		if (isset($setting['module_description'][$language_id])) {
			$this->load->language('extension/module/seo_text');

			$data['heading_title'] = html_entity_decode($setting['module_description'][$language_id]['title'], ENT_QUOTES, 'UTF-8');
			$data['html'] = html_entity_decode($setting['module_description'][$language_id]['description'], ENT_QUOTES, 'UTF-8');
			$data['text_expand'] = $this->language->get('text_expand');
			$data['text_collapse'] = $this->language->get('text_collapse');

			return $this->load->view('extension/module/seo_text', $data);
		}
	}
}
