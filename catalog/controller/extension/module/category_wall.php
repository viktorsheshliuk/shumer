<?php
class ControllerExtensionModuleCategoryWall extends Controller {
	public function index($setting) {
		if (empty($setting['category'])) {
			return '';
		}

		$this->load->model('catalog/category');
		$this->load->model('tool/image');

		$selected = array_flip($setting['category']);

		$categories = array();

		$this->collect(0, '', $selected, $categories);

		if (!$categories) {
			return '';
		}

		$width = max(1, (int)$setting['width']);
		$height = max(1, (int)$setting['height']);

		$base = ($this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url')) . 'image/';

		$data['categories'] = array();

		foreach ($categories as $category) {
			$icon = isset($setting['icon'][$category['category_id']]) ? $setting['icon'][$category['category_id']] : '';

			if ($icon && is_file(DIR_IMAGE . $icon)) {
				$image = $base . $icon;
			} elseif (!empty($category['image']) && is_file(DIR_IMAGE . $category['image'])) {
				$image = $this->model_tool_image->resize($category['image'], $width, $height);
			} else {
				$image = '';
			}

			$data['categories'][] = array(
				'name'  => $this->escape($category['name']),
				'image' => $image,
				'href'  => $this->url->link('product/category', 'path=' . $category['path'])
			);
		}

		$data['title'] = isset($setting['title']) ? $this->escape($setting['title']) : '';
		$data['background'] = isset($setting['background']) && preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $setting['background']) ? $setting['background'] : '';
		$data['width'] = $width;
		$data['height'] = $height;

		$this->document->addStyle('catalog/view/theme/default/stylesheet/category_wall.css');

		return $this->load->view('extension/module/category_wall', $data);
	}

	// Обходить дерево в порядку сортування, поки не знайде всі вибрані категорії.
	private function collect($parent_id, $path, &$selected, &$result) {
		foreach ($this->model_catalog_category->getCategories($parent_id) as $category) {
			if (!$selected) {
				return;
			}

			$category['path'] = ($path ? $path . '_' : '') . $category['category_id'];

			if (isset($selected[$category['category_id']])) {
				unset($selected[$category['category_id']]);

				$result[] = $category;
			}

			$this->collect($category['category_id'], $category['path'], $selected, $result);
		}
	}

	// Значення в базі вже можуть бути екрановані, тому спершу декодуємо.
	private function escape($text) {
		return htmlspecialchars(html_entity_decode($text, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
	}
}
