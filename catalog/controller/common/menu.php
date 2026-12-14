<?php
class ControllerCommonMenu extends Controller {
	public function index() {
		$this->load->language('common/menu');

		// Menu
		$this->load->model('catalog/category');

		$this->load->model('catalog/product');

		$data['categories'] = array();

		$categories = $this->model_catalog_category->getCategories(0);

		foreach ($categories as $category) {
			if ($category['top']) {
				// Level 2
				$children_data = array();

				$children = $this->model_catalog_category->getCategories($category['category_id']);

				foreach ($children as $child) {
					$filter_data = array(
						'filter_category_id'  => $child['category_id'],
						'filter_sub_category' => true
					);

					$children_data[] = array(
						'name'  => $child['name'] . ($this->config->get('config_product_count') ? ' (' . $this->model_catalog_product->getTotalProducts($filter_data) . ')' : ''),
						'href'  => $this->url->link('product/category', 'path=' . $category['category_id'] . '_' . $child['category_id'])
					);
				}

				// Level 1
				$data['categories'][] = array(
					'name'     => $category['name'],
					'children' => $children_data,
					'column'   => $category['column'] ? $category['column'] : 1,
					'href'     => $this->url->link('product/category', 'path=' . $category['category_id'])
				);
			}
		}

		$route = isset($this->request->get['route']) ? $this->request->get['route'] : 'common/home';
		$information_id = isset($this->request->get['information_id']) ? (int)$this->request->get['information_id'] : 0;

		$data['catalog_active'] = ($route == 'product/category');

		// Information pages shown in the header: delivery, suppliers
		$this->load->model('catalog/information');

		$data['links'] = array();

		foreach (array(6, 7) as $id) {
			$information = $this->model_catalog_information->getInformation($id);

			if ($information) {
				$data['links'][] = array(
					'name'   => $information['title'],
					'href'   => $this->url->link('information/information', 'information_id=' . $id),
					'active' => ($route == 'information/information' && $information_id == $id)
				);
			}
		}

		$data['links'][] = array(
			'name'   => $this->language->get('text_contact'),
			'href'   => $this->url->link('information/contact'),
			'active' => ($route == 'information/contact')
		);

		return $this->load->view('common/menu', $data);
	}
}
