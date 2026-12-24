<?php
class ControllerExtensionModuleViewed extends Controller {
	public function index($setting) {
		if (empty($this->request->cookie['viewed_products'])) {
			return;
		}

		$this->load->language('extension/module/viewed');

		$this->load->model('catalog/product');

		$current = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;

		$ids = array_filter(array_map('intval', explode(',', $this->request->cookie['viewed_products'])));

		$limit = !empty($setting['limit']) ? (int)$setting['limit'] : 10;

		$results = array();

		foreach ($ids as $product_id) {
			if ($product_id == $current) {
				continue;
			}

			$info = $this->model_catalog_product->getProduct($product_id);

			if ($info) {
				$results[] = $info;
			}

			if (count($results) >= $limit) {
				break;
			}
		}

		if (!$results) {
			return;
		}

		$this->document->addStyle('catalog/view/javascript/jquery/swiper/css/swiper.min.css');
		$this->document->addScript('catalog/view/javascript/jquery/swiper/js/swiper.jquery.min.js');

		static $instance = 0;
		$data['slider_id'] = 'product-slider-viewed-' . $instance++;

		$data['products'] = $this->load->controller('product/thumb', array(
			'products' => $results,
			'width'    => $setting['width'],
			'height'   => $setting['height']
		));

		return $this->load->view('extension/module/viewed', $data);
	}
}
