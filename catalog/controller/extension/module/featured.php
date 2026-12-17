<?php
class ControllerExtensionModuleFeatured extends Controller {
	public function index($setting) {
		$this->load->language('extension/module/featured');

		$this->load->model('catalog/product');

		$this->load->model('tool/image');

		$data['products'] = array();

		if (!$setting['limit']) {
			$setting['limit'] = 4;
		}

		if (!empty($setting['product'])) {
			$products = array_slice($setting['product'], 0, (int)$setting['limit']);

			$results = array();

			foreach ($products as $product_id) {
				$results[] = $this->model_catalog_product->getProduct($product_id);
			}

			$data['products'] = $this->load->controller('product/thumb', array(
				'products' => $results,
				'width' => $setting['width'],
				'height' => $setting['height']
			));
		}

		if ($data['products']) {
			return $this->load->view('extension/module/featured', $data);
		}
	}
}