<?php
class ControllerExtensionModuleLatest extends Controller {
	public function index($setting) {
		$this->load->language('extension/module/latest');

		$this->load->model('catalog/product');

		$this->load->model('tool/image');

		$this->document->addStyle('catalog/view/javascript/jquery/swiper/css/swiper.min.css');
		$this->document->addScript('catalog/view/javascript/jquery/swiper/js/swiper.jquery.min.js');

		static $instance = 0;
		$data['slider_id'] = 'product-slider-latest-' . $instance++;

		$data['products'] = array();

		$results = $this->model_catalog_product->getLatestProducts($setting['limit']);

		if ($results) {
			$data['products'] = $this->load->controller('product/thumb', array(
				'products' => $results,
				'width' => $setting['width'],
				'height' => $setting['height']
			));

			return $this->load->view('extension/module/latest', $data);
		}
	}
}
