<?php
class ControllerExtensionModuleCategoryWall extends Controller {
	const ICON_DIR = 'catalog/category_wall/';
	const ICON_MAX_SIZE = 524288;

	private $error = array();

	public function index() {
		$this->load->language('extension/module/category_wall');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/module');
		$this->load->model('extension/module/category_wall');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;

			$post['category'] = isset($post['category']) ? array_map('intval', $post['category']) : array();
			$post['icon'] = isset($post['icon']) ? array_filter($post['icon'], array($this, 'isIcon')) : array();

			if (!isset($this->request->get['module_id'])) {
				$this->model_setting_module->addModule('category_wall', $post);
			} else {
				$this->model_setting_module->editModule($this->request->get['module_id'], $post);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		foreach (array('warning', 'name', 'width', 'height', 'background') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		$url = 'user_token=' . $this->session->data['user_token'];

		if (isset($this->request->get['module_id'])) {
			$url .= '&module_id=' . (int)$this->request->get['module_id'];
		}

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
			'href' => $this->url->link('extension/module/category_wall', $url, true)
		);

		$data['action'] = $this->url->link('extension/module/category_wall', $url, true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		$data['user_token'] = $this->session->data['user_token'];

		$module_info = array();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$module_info = $this->request->post;
		} elseif (isset($this->request->get['module_id'])) {
			$module_info = $this->model_setting_module->getModule($this->request->get['module_id']);
		}

		$defaults = array(
			'name'       => '',
			'title'      => 'Категорії продукції',
			'background' => '#faece5',
			'width'      => 120,
			'height'     => 90,
			'status'     => ''
		);

		foreach ($defaults as $key => $value) {
			$data[$key] = isset($module_info[$key]) ? $module_info[$key] : $value;
		}

		$selected = isset($module_info['category']) ? $module_info['category'] : array();
		$icons = isset($module_info['icon']) ? $module_info['icon'] : array();

		$data['categories'] = array();

		foreach ($this->model_extension_module_category_wall->getCategoryTree() as $category) {
			$category_id = $category['category_id'];

			$icon = isset($icons[$category_id]) && $this->isIcon($icons[$category_id]) ? $icons[$category_id] : '';

			$data['categories'][] = array(
				'category_id' => $category_id,
				'name'        => $category['name'],
				'level'       => $category['level'],
				'status'      => $category['status'],
				'checked'     => in_array($category_id, $selected),
				'icon'        => $icon,
				'thumb'       => $icon ? $this->getImageUrl($icon) : ''
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/category_wall', $data));
	}

	public function upload() {
		$this->load->language('extension/module/category_wall');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/category_wall')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$file = isset($this->request->files['file']) ? $this->request->files['file'] : array();

		if (!$json && (empty($file['tmp_name']) || $file['error'] != UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))) {
			$json['error'] = $this->language->get('error_upload');
		}

		if (!$json) {
			$filename = basename(html_entity_decode($file['name'], ENT_QUOTES, 'UTF-8'));

			if (utf8_strtolower(pathinfo($filename, PATHINFO_EXTENSION)) != 'svg') {
				$json['error'] = $this->language->get('error_filetype');
			} elseif ($file['size'] > self::ICON_MAX_SIZE) {
				$json['error'] = $this->language->get('error_filesize');
			}
		}

		if (!$json) {
			$content = file_get_contents($file['tmp_name']);

			if (!$this->isSafeSvg($content)) {
				$json['error'] = $this->language->get('error_unsafe');
			}
		}

		if (!$json) {
			if (!is_dir(DIR_IMAGE . self::ICON_DIR)) {
				mkdir(DIR_IMAGE . self::ICON_DIR, 0755, true);
			}

			$name = trim(preg_replace('/[^a-z0-9_-]+/', '-', strtolower(pathinfo($filename, PATHINFO_FILENAME))), '-');

			// Хеш вмісту в назві: різні файли не перезаписують один одного, а браузер не тримає стару іконку.
			$path = self::ICON_DIR . ($name ? $name . '-' : '') . substr(md5($content), 0, 8) . '.svg';

			if (file_put_contents(DIR_IMAGE . $path, $content) === false) {
				$json['error'] = $this->language->get('error_upload');
			} else {
				$json['path'] = $path;
				$json['url'] = $this->getImageUrl($path);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function isSafeSvg($content) {
		if (!$content || stripos($content, '<!ENTITY') !== false) {
			return false;
		}

		$previous = libxml_use_internal_errors(true);

		$dom = new DOMDocument();
		$loaded = $dom->loadXML($content, LIBXML_NONET);

		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if (!$loaded || !$dom->documentElement || $dom->documentElement->localName != 'svg') {
			return false;
		}

		$xpath = new DOMXPath($dom);

		if ($xpath->query('//processing-instruction()')->length) {
			return false;
		}

		foreach ($dom->getElementsByTagName('*') as $element) {
			$tag = strtolower($element->localName);

			if (in_array($tag, array('script', 'foreignobject', 'iframe', 'embed', 'object', 'handler'))) {
				return false;
			}

			if ($tag == 'style' && preg_match('/@import|javascript:|url\(\s*[\'"]?(?!\s|#|data:|[\'"])/i', $element->textContent)) {
				return false;
			}

			foreach ($element->attributes as $attribute) {
				$attr = strtolower($attribute->localName);
				$value = preg_replace('/[\x00-\x20]+/', '', $attribute->value);

				if (strpos($attr, 'on') === 0 || stripos($value, 'javascript:') !== false) {
					return false;
				}

				// Посилання лише всередині файлу або на вбудовані растрові дані.
				if ($attr == 'href' && $value !== '' && !preg_match('/^(#|data:image\/(png|jpe?g|gif|webp);)/i', $value)) {
					return false;
				}

				if (preg_match('/url\([\'"]?(?!#|data:|[\'"])/i', $value)) {
					return false;
				}
			}
		}

		return true;
	}

	public function isIcon($path) {
		return preg_match('#^' . self::ICON_DIR . '[a-z0-9_-]+\.svg$#', $path) && is_file(DIR_IMAGE . $path);
	}

	protected function getImageUrl($path) {
		return ($this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG) . 'image/' . $path;
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/category_wall')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		if ((utf8_strlen($this->request->post['name']) < 3) || (utf8_strlen($this->request->post['name']) > 64)) {
			$this->error['name'] = $this->language->get('error_name');
		}

		if ((int)$this->request->post['width'] < 1) {
			$this->error['width'] = $this->language->get('error_width');
		}

		if ((int)$this->request->post['height'] < 1) {
			$this->error['height'] = $this->language->get('error_height');
		}

		if (!preg_match('/^(#[0-9a-f]{3}([0-9a-f]{3})?)?$/i', $this->request->post['background'])) {
			$this->error['background'] = $this->language->get('error_background');
		}

		return !$this->error;
	}
}
