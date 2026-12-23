<?php
class ControllerExtensionModuleSeoTemplates extends Controller {
	private $error = array();
	private $fields = array('meta_title', 'meta_h1', 'meta_description', 'meta_keyword');
	private $batch_size = 200;

	public function index() {
		$this->load->language('extension/module/seo_templates');
		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');
		$this->load->model('localisation/language');
		$this->load->model('catalog/category');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('module_seo_templates', $this->collectSettings());

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/seo_templates', 'user_token=' . $this->session->data['user_token'], true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/seo_templates', 'user_token=' . $this->session->data['user_token'], true))
		);

		$data['action'] = $this->url->link('extension/module/seo_templates', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		$data['save_url'] = html_entity_decode($this->url->link('extension/module/seo_templates/save', 'user_token=' . $this->session->data['user_token'], true), ENT_QUOTES, 'UTF-8');
		$data['process_url'] = html_entity_decode($this->url->link('extension/module/seo_templates/process', 'user_token=' . $this->session->data['user_token'], true), ENT_QUOTES, 'UTF-8');

		$data['languages'] = $this->model_localisation_language->getLanguages();
		$data['fields'] = $this->fields;

		$templates = $this->config->get('module_seo_templates_templates');
		$data['templates'] = is_array($templates) ? $templates : array();

		$selected = $this->config->get('module_seo_templates_categories');
		$data['selected_categories'] = is_array($selected) ? array_map('intval', $selected) : array();

		$mode = $this->config->get('module_seo_templates_mode');
		$data['mode'] = ($mode == 'all') ? 'all' : 'empty';

		// Повний список категорій (зі шляхами), включно з дочірніми
		$categories = $this->model_catalog_category->getCategories(array('sort' => 'name', 'order' => 'ASC'));

		$parents = array();
		foreach ($categories as $category) {
			$parents[(int)$category['category_id']] = (int)$category['parent_id'];
		}

		$with_children = array();
		foreach ($parents as $parent_id) {
			$with_children[$parent_id] = true;
		}

		foreach ($categories as &$category) {
			$level = 0;
			$id = (int)$category['parent_id'];
			while ($id && isset($parents[$id]) && $level < 20) {
				$level++;
				$id = $parents[$id];
			}

			$parts = explode('&nbsp;&nbsp;&gt;&nbsp;&nbsp;', $category['name']);

			$category['level'] = $level;
			$category['short_name'] = end($parts);
			$category['has_children'] = isset($with_children[(int)$category['category_id']]);
		}
		unset($category);

		$data['categories'] = $categories;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/seo_templates', $data));
	}

	// AJAX: автозбереження налаштувань форми
	public function save() {
		$this->load->language('extension/module/seo_templates');
		$this->load->model('setting/setting');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/seo_templates')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model_setting_setting->editSetting('module_seo_templates', $this->collectSettings());
			$json['success'] = true;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * AJAX: step=count | preview | run (+ dry=1 для пробного прогону)
	 * Дані форми (шаблони, категорії, режим) приходять у самому запиті.
	 */
	public function process() {
		$this->load->language('extension/module/seo_templates');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/seo_templates')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$settings = $this->collectSettings();
		$category_ids = $settings['module_seo_templates_categories'];

		if (!$json && !$category_ids) {
			$json['error'] = $this->language->get('error_no_categories');
		}

		if (!$json) {
			$this->load->model('extension/module/seo_templates');

			$step = isset($this->request->post['step']) ? $this->request->post['step'] : 'count';

			try {
				if ($step == 'count') {
					$json['total'] = $this->model_extension_module_seo_templates->getTotal($category_ids);
				} elseif ($step == 'preview') {
					$json = $this->preview($settings);
				} else {
					if (empty($this->request->post['dry']) && empty($this->request->post['last_id'])) {
						$this->load->model('setting/setting');
						$this->model_setting_setting->editSetting('module_seo_templates', $settings);
					}

					$json = $this->runBatch($settings, !empty($this->request->post['dry']));
				}
			} catch (\Throwable $e) {
				$json['error'] = $e->getMessage();
				$this->log('FATAL: ' . $e->getMessage());
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function preview($settings) {
		$products = $this->model_extension_module_seo_templates->getProducts($settings['module_seo_templates_categories'], 0, 3);
		$rows = $this->model_extension_module_seo_templates->getDescriptions(array_keys($products), $settings['module_seo_templates_categories']);

		$items = array();

		foreach ($rows as $row) {
			$new = $this->build($settings['module_seo_templates_templates'], $products[$row['product_id']], $row);
			$items[] = array(
				'product_id' => (int)$row['product_id'],
				'language_id' => (int)$row['language_id'],
				'name' => $row['name'],
				'fields' => $new
			);
		}

		return array('items' => $items);
	}

	private function runBatch($settings, $dry) {
		$last_id = isset($this->request->post['last_id']) ? (int)$this->request->post['last_id'] : 0;
		$only_empty = ($settings['module_seo_templates_mode'] != 'all');
		$cats = $settings['module_seo_templates_categories'];

		$products = $this->model_extension_module_seo_templates->getProducts($cats, $last_id, $this->batch_size);
		$rows = $this->model_extension_module_seo_templates->getDescriptions(array_keys($products), $cats);

		$by_product = array();
		foreach ($rows as $row) {
			$by_product[$row['product_id']][] = $row;
		}

		$result = array('processed' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array(), 'last_id' => $last_id, 'done' => false);

		foreach ($products as $product_id => $product) {
			$result['processed']++;
			$result['last_id'] = $product_id;
			$changed = false;

			try {
				$descs = isset($by_product[$product_id]) ? $by_product[$product_id] : array();

				foreach ($descs as $row) {
					$new = $this->build($settings['module_seo_templates_templates'], $product, $row);
					$update = array();

					foreach ($new as $field => $value) {
						if ($value === '') {
							continue;
						}
						if ($only_empty && trim($row[$field]) !== '') {
							continue;
						}
						if ($row[$field] === $value) {
							continue;
						}
						$update[$field] = $value;
					}

					if ($update) {
						$changed = true;

						if (!$dry) {
							$this->model_extension_module_seo_templates->updateDescription($product_id, $row['language_id'], $update);
						}
					}
				}
			} catch (\Throwable $e) {
				$msg = 'product_id ' . $product_id . ': ' . $e->getMessage();
				$result['errors'][] = $msg;
				$this->log($msg);
				continue;
			}

			if ($changed) {
				$result['updated']++;
			} else {
				$result['skipped']++;
			}
		}

		if (count($products) < $this->batch_size) {
			$result['done'] = true;
		}

		if ($result['done'] && !$dry) {
			$this->cache->delete('product');
		}

		return $result;
	}

	// Підстановка змінних. Повертає [поле => значення] (у вигляді HTML-сутностей, як зберігає OpenCart)
	private function build($templates, $product, $desc) {
		$h = function ($s) {
			return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8', false);
		};

		$price = number_format((float)$product['price'], 2, '.', '');
		$price = preg_replace('/\.00$/', '', $price);

		$map = array(
			'[name]' => $desc['name'],
			'[model]' => $h($product['model']),
			'[ціна]' => $price,
			'[цена]' => $price,
			'[price]' => $price,
			'[manufacturer]' => $h($product['manufacturer']),
			'[author]' => $h($product['manufacturer']),
			'[category]' => $desc['category'],
			'[isbn]' => $h($product['isbn']),
			'[sku]' => $h($product['sku'])
		);

		$lang = (int)$desc['language_id'];
		$out = array();

		foreach ($this->fields as $field) {
			$tpl = isset($templates[$lang][$field]) ? trim($templates[$lang][$field]) : '';

			if ($tpl === '') {
				$out[$field] = '';
				continue;
			}

			$text = str_ireplace(array_keys($map), array_values($map), $h($tpl));
			$text = preg_replace('/\s*,(\s*,)+/u', ',', $text);
			$text = preg_replace('/\s{2,}/u', ' ', $text);
			$out[$field] = trim($text, " ,");
		}

		return $out;
	}

	private function collectSettings() {
		$post = $this->request->post;

		$templates = array();
		if (!empty($post['templates']) && is_array($post['templates'])) {
			foreach ($post['templates'] as $language_id => $values) {
				foreach ($this->fields as $field) {
					$templates[(int)$language_id][$field] = isset($values[$field]) ? (string)$values[$field] : '';
				}
			}
		}

		$categories = array();
		if (!empty($post['categories']) && is_array($post['categories'])) {
			$categories = array_values(array_unique(array_map('intval', $post['categories'])));
		}

		return array(
			'module_seo_templates_templates' => $templates,
			'module_seo_templates_categories' => $categories,
			'module_seo_templates_mode' => (isset($post['mode']) && $post['mode'] == 'all') ? 'all' : 'empty'
		);
	}

	private function log($message) {
		$log = new Log('seo_templates.log');
		$log->write($message);
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/seo_templates')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function install() {
		$this->load->model('user/user_group');

		$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/module/seo_templates');
		$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/module/seo_templates');
	}

	public function uninstall() {
		$this->load->model('user/user_group');

		$this->model_user_user_group->removePermission($this->user->getGroupId(), 'access', 'extension/module/seo_templates');
		$this->model_user_user_group->removePermission($this->user->getGroupId(), 'modify', 'extension/module/seo_templates');
	}
}
