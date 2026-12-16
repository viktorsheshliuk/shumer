<?php
// Обробники подій; реєструються під час встановлення модуля в адмінці.
// Помилки перехоплюються, щоб сповіщення не зламало оформлення замовлення.
class ControllerExtensionModuleNotificationTelegram extends Controller {
	private $order_fields = array(
		'order_id', 'date_added', 'store_name', 'order_status', 'customer_id', 'firstname', 'lastname', 'email', 'telephone',
		'payment_firstname', 'payment_lastname', 'payment_company', 'payment_address_1', 'payment_address_2', 'payment_city', 'payment_postcode', 'payment_zone', 'payment_country', 'payment_method',
		'shipping_firstname', 'shipping_lastname', 'shipping_company', 'shipping_address_1', 'shipping_address_2', 'shipping_city', 'shipping_postcode', 'shipping_zone', 'shipping_country', 'shipping_method',
		'comment', 'currency_code'
	);

	// catalog/model/checkout/order/addOrderHistory/after
	public function sendOrderAlert(&$route, &$args, &$output) {
		if (!$this->isEnabled('order_alert') || empty($args[1])) {
			return;
		}

		try {
			$order_id = (int)$args[0];

			$this->load->model('extension/module/notificationTelegram');

			// Повідомляємо лише про нове замовлення, а не про зміну статусу
			if ($this->model_extension_module_notificationTelegram->getTotalOrderStatuses($order_id) != 1) {
				return;
			}

			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder($order_id);

			if (!$order_info) {
				return;
			}

			$this->load->language('extension/module/notificationTelegram');

			$values = array();

			foreach ($this->order_fields as $field) {
				$values[$field] = $this->escape(isset($order_info[$field]) ? $order_info[$field] : '');
			}

			$values['total'] = $this->escape($this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value']));
			$values['customer_group'] = $this->getCustomerGroupName($this->model_extension_module_notificationTelegram->getOrderCustomerGroupId($order_id));
			$values['date_added'] = date('d.m.Y H:i', strtotime($order_info['date_added']));

			$template = (string)$this->config->get('module_notificationTelegram_meassage');
			$products = $this->buildProducts($order_info);

			if (strpos($template, '{products}') === false) {
				$template .= "\n{products}";
			}

			$values['products'] = "\n" . $products;

			$this->model_extension_module_notificationTelegram->sendMessage($this->replacePlaceholders($template, $values));
		} catch (\Throwable $e) {
			$this->log->write('Telegram: ' . $e->getMessage());
		}
	}

	// catalog/model/account/customer/addCustomer/after
	public function sendAccountAlert(&$route, &$args, &$output) {
		if (!$this->isEnabled('customer_alert')) {
			return;
		}

		try {
			$values = array();

			// Тільки ці поля: у даних реєстрації є й пароль
			foreach (array('firstname', 'lastname', 'email', 'telephone') as $field) {
				$values[$field] = $this->escape(isset($args[0][$field]) ? $args[0][$field] : '');
			}

			$this->load->model('account/customer');
			$customer_info = $this->model_account_customer->getCustomer($output);
			$values['customer_group'] = $this->getCustomerGroupName($customer_info ? $customer_info['customer_group_id'] : 0);

			$this->load->model('extension/module/notificationTelegram');
			$this->model_extension_module_notificationTelegram->sendMessage($this->replacePlaceholders((string)$this->config->get('module_notificationTelegram_new_account_meassage'), $values));
		} catch (\Throwable $e) {
			$this->log->write('Telegram: ' . $e->getMessage());
		}
	}

	// catalog/model/account/return/addReturn/after
	public function sendReturnProductAlert(&$route, &$args, &$output) {
		if (!$this->isEnabled('return_alert')) {
			return;
		}

		try {
			$this->load->language('extension/module/notificationTelegram');

			$data = $args[0];

			$lines = array(sprintf($this->language->get('text_tg_return'), (int)$output));

			$rows = array(
				'text_tg_order'     => $data['order_id'],
				'text_tg_customer'  => trim($data['firstname'] . ' ' . $data['lastname']),
				'text_tg_telephone' => $data['telephone'],
				'text_tg_product'   => $data['product'],
				'text_tg_model'     => $data['model'],
				'text_tg_quantity'  => $data['quantity'],
				'text_tg_comment'   => $data['comment']
			);

			foreach ($rows as $key => $value) {
				if ($value !== '') {
					$lines[] = $this->language->get($key) . ': ' . $this->escape($value);
				}
			}

			$this->load->model('extension/module/notificationTelegram');
			$this->model_extension_module_notificationTelegram->sendMessage(implode("\n", $lines));
		} catch (\Throwable $e) {
			$this->log->write('Telegram: ' . $e->getMessage());
		}
	}

	private function getCustomerGroupName($customer_group_id) {
		$this->load->model('account/customer_group');

		$customer_group = $this->model_account_customer_group->getCustomerGroup($customer_group_id);

		return $this->escape(isset($customer_group['name']) ? $customer_group['name'] : '');
	}

	private function isEnabled($alert) {
		return $this->config->get('module_notificationTelegram_status') && $this->config->get('module_notificationTelegram_' . $alert);
	}

	// Значення з БД та форм уже частково екрановані, тому спочатку декодуємо
	private function escape($value) {
		return htmlspecialchars(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'), ENT_COMPAT, 'UTF-8');
	}

	// Невідомі {поля} замінюються порожнім рядком
	private function replacePlaceholders($template, $values) {
		$parts = preg_split('/\{(\w+)\}/', str_replace("\r", '', $template), -1, PREG_SPLIT_DELIM_CAPTURE);

		$message = '';

		foreach ($parts as $i => $part) {
			if ($i % 2) {
				$message .= isset($values[$part]) ? $values[$part] : '';
			} else {
				$message .= $this->escape($part);
			}
		}

		return $message;
	}

	private function buildProducts($order_info) {
		$this->load->model('checkout/order');
		$this->load->model('catalog/product');

		// Статуси, при переході в які залишок списується зі складу
		$subtract_statuses = array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status'));
		$subtracted = in_array($order_info['order_status_id'], $subtract_statuses);

		$lines = array();
		$number = 1;

		foreach ($this->model_checkout_order->getOrderProducts($order_info['order_id']) as $product) {
			$link = html_entity_decode($this->url->link('product/product', 'product_id=' . (int)$product['product_id']), ENT_QUOTES, 'UTF-8');

			$lines[] = $number++ . '. <a href="' . $this->escape($link) . '">' . $this->escape($product['name']) . '</a>';

			foreach ($this->model_checkout_order->getOrderOptions($order_info['order_id'], $product['order_product_id']) as $option) {
				$lines[] = '- ' . $this->escape($option['name']) . ': ' . $this->escape($option['value']);
			}

			$price = $product['price'] + ($this->config->get('config_tax') ? $product['tax'] : 0);

			$lines[] = $this->language->get('text_tg_price') . ': ' . $this->escape($this->currency->format($price, $order_info['currency_code'], $order_info['currency_value']));

			$quantity = $this->language->get('text_tg_quantity') . ': ' . (int)$product['quantity'];

			$product_info = $this->model_catalog_product->getProduct($product['product_id']);

			if ($product_info) {
				// Залишок до замовлення
				$stock = (int)$product_info['quantity'];

				if ($subtracted && !empty($product_info['subtract'])) {
					$stock += (int)$product['quantity'];
				}

				$quantity .= sprintf($this->language->get('text_tg_stock'), $stock);
			}

			$lines[] = $quantity;
		}

		return implode("\n", $lines);
	}
}
