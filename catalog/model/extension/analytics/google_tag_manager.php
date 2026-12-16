<?php
// Дані для dataLayer (GA4 ecommerce)
class ModelExtensionAnalyticsGoogleTagManager extends Model {
	private $categories = array();

	public function getViewItem($product_id) {
		$this->load->model('catalog/product');

		$product = $this->model_catalog_product->getProduct($product_id);

		if (!$product) {
			return array();
		}

		$price = (float)$product['special'] ? $product['special'] : $product['price'];
		$price = $this->convert($this->tax->calculate($price, $product['tax_class_id'], $this->config->get('config_tax')));

		$item = $this->getItem($product_id, $product['name'], $product['manufacturer'], $price);

		return $this->buildEvent('view_item', array($item), $this->session->data['currency']);
	}

	// Поточний склад кошика: JS порівнює його з попереднім і визначає, що додали або прибрали
	public function getCartState() {
		$items = array();

		foreach ($this->cart->getProducts() as $product) {
			$variant = $this->getVariant($product['option']);
			$key = $product['product_id'] . '|' . $variant;

			if (isset($items[$key])) {
				$items[$key]['quantity'] += (int)$product['quantity'];

				continue;
			}

			$price = $this->convert($this->tax->calculate($product['price'], $product['tax_class_id'], $this->config->get('config_tax')));

			$items[$key] = $this->getItem($product['product_id'], $product['name'], $this->getBrand($product['product_id']), $price, $variant);
			$items[$key]['quantity'] = (int)$product['quantity'];
		}

		return array(
			// кошик гостя та клієнта різний: при зміні власника події не надсилаються
			'owner'    => md5($this->session->getId() . '|' . (int)$this->customer->getId()),
			// захист від застарілих даних (сторінка з кешу браузера, відповіді не по порядку)
			'stamp'    => microtime(true),
			'currency' => $this->session->data['currency'],
			'items'    => (object)$items
		);
	}

	public function getBeginCheckout($state) {
		$items = array_values((array)$state['items']);

		return $items ? $this->buildEvent('begin_checkout', $items, $state['currency']) : array();
	}

	public function getPurchase($order_id) {
		$this->load->model('checkout/order');

		$order = $this->model_checkout_order->getOrder($order_id);

		// order_status_id = 0 - замовлення не підтверджене
		if (!$order || !$order['order_status_id']) {
			return array();
		}

		$code = $order['currency_code'];
		$rate = $order['currency_value'];

		$items = array();

		foreach ($this->model_checkout_order->getOrderProducts($order_id) as $product) {
			$variant = $this->getVariant($this->model_checkout_order->getOrderOptions($order_id, $product['order_product_id']));

			$item = $this->getItem($product['product_id'], $product['name'], $this->getBrand($product['product_id']), $this->convert($product['price'], $code, $rate), $variant);
			$item['quantity'] = (int)$product['quantity'];

			$items[] = $item;
		}

		$shipping = 0;
		$tax = 0;
		$discount = 0;
		$coupon = '';

		foreach ($this->model_checkout_order->getOrderTotals($order_id) as $total) {
			if ($total['code'] == 'shipping') {
				$shipping += $total['value'];
			} elseif ($total['code'] == 'tax') {
				$tax += $total['value'];
			} elseif ($total['code'] == 'coupon' || $total['code'] == 'reward') {
				// знижки зберігаються від'ємними; подарунковий сертифікат - це оплата, а не знижка
				$discount += $total['value'];

				if ($total['code'] == 'coupon' && preg_match('/\((.+)\)/u', $total['title'], $match)) {
					$coupon = $match[1];
				}
			}
		}

		// GA4: value - лише товари (з урахуванням знижок), без доставки та податку
		$value = $this->convert($discount, $code, $rate);

		foreach ($items as $item) {
			$value += $item['price'] * $item['quantity'];
		}

		$ecommerce = array(
			'transaction_id' => (string)$order_id,
			'affiliation'    => $this->decode($this->config->get('config_name')),
			'currency'       => $code,
			'value'          => round(max(0, $value), 2),
			'tax'            => $this->convert($tax, $code, $rate),
			'shipping'       => $this->convert($shipping, $code, $rate),
			'items'          => $items
		);

		if ($coupon) {
			$ecommerce['coupon'] = $coupon;
		}

		return array(
			array('ecommerce' => null),
			array('event' => 'purchase', 'ecommerce' => $ecommerce)
		);
	}

	private function buildEvent($name, $items, $currency) {
		$value = 0;

		foreach ($items as $item) {
			$value += $item['price'] * (isset($item['quantity']) ? $item['quantity'] : 1);
		}

		return array(
			array('ecommerce' => null),
			array(
				'event'     => $name,
				'ecommerce' => array(
					'currency' => $currency,
					'value'    => round($value, 2),
					'items'    => $items
				)
			)
		);
	}

	private function getItem($product_id, $name, $brand, $price, $variant = '') {
		$item = array(
			'item_id'                  => (string)$product_id,
			'item_name'                => $this->decode($name),
			'item_brand'               => $this->decode($brand),
			'item_variant'             => $variant,
			'price'                    => $price,
			'google_business_vertical' => 'retail'
		);

		foreach ($this->getCategories($product_id) as $index => $category) {
			$item['item_category' . ($index ? $index + 1 : '')] = $category;
		}

		return $item;
	}

	private function convert($value, $code = '', $rate = '') {
		return (float)$this->currency->format($value, $code ? $code : $this->session->data['currency'], $rate, false);
	}

	private function decode($text) {
		return html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');
	}

	private function getVariant($options) {
		$values = array();

		foreach ($options as $option) {
			if ($option['type'] != 'file') {
				$values[] = $this->decode($option['value']);
			}
		}

		return implode(', ', $values);
	}

	private function getBrand($product_id) {
		$query = $this->db->query("SELECT m.name FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "manufacturer m ON (p.manufacturer_id = m.manufacturer_id) WHERE p.product_id = '" . (int)$product_id . "'");

		return $query->num_rows ? $query->row['name'] : '';
	}

	// Назви від кореневої категорії до головної категорії товару (GA4 приймає до 5 рівнів)
	private function getCategories($product_id) {
		if (!isset($this->categories[$product_id])) {
			$query = $this->db->query("SELECT category_id FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int)$product_id . "' ORDER BY main_category DESC, category_id LIMIT 1");

			$category_id = $query->num_rows ? (int)$query->row['category_id'] : 0;
			$names = array();

			while ($category_id && count($names) < 5) {
				$query = $this->db->query("SELECT c.parent_id, cd.name FROM " . DB_PREFIX . "category c JOIN " . DB_PREFIX . "category_description cd ON (c.category_id = cd.category_id) WHERE c.category_id = '" . $category_id . "' AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "'");

				if (!$query->num_rows) {
					break;
				}

				array_unshift($names, $this->decode($query->row['name']));

				$category_id = (int)$query->row['parent_id'];
			}

			$this->categories[$product_id] = $names;
		}

		return $this->categories[$product_id];
	}
}
