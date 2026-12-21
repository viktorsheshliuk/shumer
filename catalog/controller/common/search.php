<?php
class ControllerCommonSearch extends Controller {
	public function index() {
		$this->load->language('common/search');

		$data['text_search'] = $this->language->get('text_search');

		if (isset($this->request->get['search'])) {
			$data['search'] = $this->request->get['search'];
		} else {
			$data['search'] = '';
		}

		return $this->load->view('common/search', $data);
	}

	public function autocomplete() {
		$this->load->language('common/search');
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');
		$this->load->model('tool/image');

		$json = array(
			'categories' => array(),
			'products'   => array(),
			'total'      => 0,
			'all_href'   => '',
			'text'       => array(
				'categories'  => $this->language->get('text_categories'),
				'products'    => $this->language->get('text_products'),
				'no_results'  => $this->language->get('text_no_results'),
				'all_results' => ''
			)
		);

		$q = isset($this->request->get['q']) ? trim((string)$this->request->get['q']) : '';
		$q = utf8_substr(preg_replace('/\s+/u', ' ', $q), 0, 50);

		if (utf8_strlen($q) >= 2) {
			// Categories
			foreach ($this->model_catalog_category->getCategoriesByName($q, 3) as $category) {
				$name = $category['name'];

				if ($category['parent_id']) {
					$parent = $this->model_catalog_category->getCategory($category['parent_id']);

					if ($parent) {
						$name = $parent['name'] . ' › ' . $name;
					}
				}

				$path = $category['parent_id'] ? $this->getCategoryPath($category['category_id']) : $category['category_id'];

				$json['categories'][] = array(
					'name' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
					'href' => str_replace('&amp;', '&', $this->url->link('product/category', 'path=' . $path))
				);
			}

			// Products
			$filter_data = array(
				'filter_name' => $q,
				'sort'        => 'p.sort_order',
				'order'       => 'ASC',
				'start'       => 0,
				'limit'       => 6
			);

			$results = $this->model_catalog_product->getProducts($filter_data);
			$total   = $this->model_catalog_product->getTotalProducts($filter_data);

			foreach ($results as $result) {
				$price = $special = false;

				if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
					$price = $this->currency->format($this->tax->calculate($result['price'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

					if ((float)$result['special']) {
						$special = $this->currency->format($this->tax->calculate($result['special'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
					}
				}

				$json['products'][] = array(
					'name'    => htmlspecialchars(strip_tags(html_entity_decode($result['name'], ENT_QUOTES, 'UTF-8')), ENT_QUOTES, 'UTF-8'),
					'image'   => $this->model_tool_image->resize($result['image'] ? $result['image'] : 'placeholder.png', 80, 80),
					'price'   => $price,
					'special' => $special,
					'href'    => str_replace('&amp;', '&', $this->url->link('product/product', 'product_id=' . $result['product_id']))
				);
			}

			$json['total']               = (int)$total;
			$json['all_href']            = str_replace('&amp;', '&', $this->url->link('product/search', 'search=' . rawurlencode($q)));
			$json['text']['all_results'] = sprintf($this->language->get('text_all_results'), $total);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function getCategoryPath($category_id) {
		$query = $this->db->query("SELECT GROUP_CONCAT(path_id ORDER BY level SEPARATOR '_') AS path FROM " . DB_PREFIX . "category_path WHERE category_id = '" . (int)$category_id . "'");

		return !empty($query->row['path']) ? $query->row['path'] : (int)$category_id;
	}
}
