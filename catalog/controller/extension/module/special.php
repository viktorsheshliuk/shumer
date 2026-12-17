<?php
class ControllerExtensionModuleSpecial extends Controller {
	public function index($setting) {
		$this->load->language('extension/module/special');

		$this->load->model('catalog/product');

		$this->load->model('tool/image');

		$data['products'] = array();

		$filter_data = array(
			'sort'  => 'pd.name',
			'order' => 'ASC',
			'start' => 0,
			'limit' => $setting['limit']
		);

		$results = $this->model_catalog_product->getProductSpecials($filter_data);

		if ($results) {
			$data['products'] = $this->load->controller('product/thumb', array(
				'products' => $results,
				'width' => $setting['width'],
				'height' => $setting['height']
			));

			return $this->load->view('extension/module/special', $data);
		}
	}
}