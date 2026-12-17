<?php
/**
 * Єдина картка товару для категорії, пошуку, виробника, акцій, модулів тощо.
 */
class ControllerProductThumb extends Controller {
	/**
	 * $setting:
	 *   products           - рядки товарів із моделі
	 *   width, height      - розмір фото
	 *   description_length - довжина опису
	 *   route_args         - параметри посилання перед product_id ('path=1&')
	 *   url                - параметри посилання після product_id ('&sort=...')
	 *   review_status      - чи показувати рейтинг
	 *
	 * Повертає масив даних товарів, у ключі 'card' - готовий HTML картки.
	 */
	public function index($setting = array()) {
		$this->load->language('product/thumb');

		$this->load->model('tool/image');

		$theme = 'theme_' . $this->config->get('config_theme');

		$setting = array_merge(array(
			'products'           => array(),
			'width'              => $this->config->get($theme . '_image_product_width'),
			'height'             => $this->config->get($theme . '_image_product_height'),
			'description_length' => $this->config->get($theme . '_product_description_length'),
			'route_args'         => '',
			'url'                => '',
			'review_status'      => $this->config->get('config_review_status')
		), $setting);

		$products = array();

		foreach ($setting['products'] as $result) {
			if (!$result) {
				continue;
			}

			$product = $this->prepare($result, $setting);

			$product['card'] = $this->load->view('product/thumb', array(
				'product'         => $product,
				'button_cart'     => $this->language->get('button_cart'),
				'button_wishlist' => $this->language->get('button_wishlist'),
				'button_compare'  => $this->language->get('button_compare'),
				'text_tax'        => $this->language->get('text_tax')
			));

			$products[] = $product;
		}

		return $products;
	}

	private function prepare($result, $setting) {
		$image = $result['image'] ? $result['image'] : 'placeholder.png';

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			$price = $this->currency->format($this->tax->calculate($result['price'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		} else {
			$price = false;
		}

		if (!is_null($result['special']) && (float)$result['special'] >= 0) {
			$special = $this->currency->format($this->tax->calculate($result['special'], $result['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
			$tax_price = (float)$result['special'];
		} else {
			$special = false;
			$tax_price = (float)$result['price'];
		}

		if ($this->config->get('config_tax')) {
			$tax = $this->currency->format($tax_price, $this->session->data['currency']);
		} else {
			$tax = false;
		}

		$description = trim(strip_tags(html_entity_decode($result['description'], ENT_QUOTES, 'UTF-8')));

		return array(
			'product_id'  => $result['product_id'],
			'thumb'       => $this->model_tool_image->resize($image, $setting['width'], $setting['height']),
			'name'        => $result['name'],
			'description' => utf8_substr($description, 0, $setting['description_length']) . '..',
			'price'       => $price,
			'special'     => $special,
			'tax'         => $tax,
			'minimum'     => $result['minimum'] > 0 ? $result['minimum'] : 1,
			'rating'      => $setting['review_status'] ? (int)$result['rating'] : false,
			'href'        => $this->url->link('product/product', $setting['route_args'] . 'product_id=' . $result['product_id'] . $setting['url'])
		);
	}
}
