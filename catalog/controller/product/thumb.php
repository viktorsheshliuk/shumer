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
			'width'              => 400,
			'height'             => 400,
			'description_length' => $this->config->get($theme . '_product_description_length'),
			'route_args'         => '',
			'url'                => '',
			'review_status'      => $this->config->get('config_review_status')
		), $setting);

		$products = array();

		$ids = array();

		foreach ($setting['products'] as $result) {
			if ($result) {
				$ids[] = $result['product_id'];
			}
		}

		$this->load->model('catalog/product_card');

		$extra_images = $this->model_catalog_product_card->getProductImagesBatch($ids, 3);
		$attributes = $this->model_catalog_product_card->getProductAttributesBatch($ids, 6);

		// товари, вже додані до списку бажаних
		$wishlist = array();

		if ($this->customer->isLogged()) {
			$this->load->model('account/wishlist');

			foreach ($this->model_account_wishlist->getWishlist() as $row) {
				$wishlist[(int)$row['product_id']] = true;
			}
		} elseif (!empty($this->session->data['wishlist'])) {
			foreach ($this->session->data['wishlist'] as $id) {
				$wishlist[(int)$id] = true;
			}
		}

		$index = 0;

		foreach ($setting['products'] as $result) {
			if (!$result) {
				continue;
			}

			$product = $this->prepare($result, $setting);

			$product['images'] = array();

			if (!empty($extra_images[$result['product_id']])) {
				foreach ($extra_images[$result['product_id']] as $extra_image) {
					$product['images'][] = $this->model_tool_image->resize($extra_image, $setting['width'], $setting['height']);
				}
			}

			$product['attributes'] = array();

			if (!empty($attributes[$result['product_id']])) {
				foreach ($attributes[$result['product_id']] as $attribute) {
					$product['attributes'][] = array(
						'name' => htmlspecialchars($attribute['name'], ENT_QUOTES, 'UTF-8', false),
						'text' => htmlspecialchars(utf8_substr(trim(strip_tags(html_entity_decode($attribute['text'], ENT_QUOTES, 'UTF-8'))), 0, 60), ENT_QUOTES, 'UTF-8')
					);
				}
			}

			// перші 4 картки - над згином, їх не відкладаємо
			$product['in_wishlist'] = isset($wishlist[(int)$result['product_id']]);

			$product['eager'] = ($index++ < 4);

			$product['card'] = $this->load->view('product/thumb', array(
				'product'         => $product,
				'button_cart'     => $this->language->get('button_cart'),
				'button_wishlist' => $this->language->get('button_wishlist'),
					'button_buy'      => $this->language->get('button_buy'),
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

		return array(
			'product_id'  => $result['product_id'],
			'thumb'       => $this->model_tool_image->resize($image, $setting['width'], $setting['height']),
			'name'        => htmlspecialchars($result['name'], ENT_QUOTES, 'UTF-8', false),
						'price'       => $price,
			'special'     => $special,
			'tax'         => $tax,
			'minimum'     => $result['minimum'] > 0 ? $result['minimum'] : 1,
			'href'        => $this->url->link('product/product', $setting['route_args'] . 'product_id=' . $result['product_id'] . $setting['url'])
		);
	}
}
