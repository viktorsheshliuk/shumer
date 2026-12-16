<?php
class ControllerExtensionAnalyticsGoogleTagManager extends Controller {
	// Код вставляється подією після рендеру header, тут виводити нічого
	public function index() {
		return '';
	}

	// Подія catalog/view/common/header/after
	public function init(&$route, &$args, &$output) {
		$container_id = (string)$this->config->get('analytics_google_tag_manager_container_id');

		if (!$this->config->get('analytics_google_tag_manager_status') || !preg_match('/^GTM-[A-Z0-9]+$/', $container_id)) {
			return;
		}

		$head = $this->getGtmHeadCode($container_id) . $this->getEventsCode();
		$body = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $container_id . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';

		$output = str_replace('</head>', $head . '</head>', $output);
		$output = preg_replace('/(<body[^>]*>)/', '$1' . "\n" . $body, $output, 1);
	}

	// AJAX: склад кошика після його зміни
	public function getCart() {
		$json = array();

		if ($this->config->get('analytics_google_tag_manager_status')) {
			$this->load->model('extension/analytics/google_tag_manager');

			$json = $this->model_extension_analytics_google_tag_manager->getCartState();
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}

	private function getGtmHeadCode($container_id) {
		return "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':\n"
			. "new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],\n"
			. "j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=\n"
			. "'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);\n"
			. "})(window,document,'script','dataLayer','" . $container_id . "');</script>\n";
	}

	private function getEventsCode() {
		$this->load->model('extension/analytics/google_tag_manager');

		$model = $this->model_extension_analytics_google_tag_manager;
		$route = isset($this->request->get['route']) ? (string)$this->request->get['route'] : '';
		$state = $model->getCartState();
		$events = array();
		$purchase = array();

		if ($route == 'product/product' && isset($this->request->get['product_id']) && $this->isEnabled('view_item')) {
			$events = $model->getViewItem((int)$this->request->get['product_id']);
		} elseif ($route == 'product/search' && !empty($this->request->get['search']) && $this->isEnabled('view_search_results')) {
			$events[] = array(
				'event'       => 'view_search_results',
				'search_term' => trim(html_entity_decode($this->request->get['search'], ENT_QUOTES, 'UTF-8'))
			);
		} elseif (($route == 'checkout/checkout' || $route == 'checkout/oct_smartcheckout') && $this->isEnabled('begin_checkout')) {
			$events = $model->getBeginCheckout($state);
		} elseif ($route == 'checkout/success' && $this->isEnabled('purchase')) {
			$purchase = $this->getPurchaseEvents();
		}

		$data = array(
			'events'   => $events,
			'purchase' => $purchase,
			'cart'     => $state,
			// після оформлення замовлення кошик очищено - це не видалення товарів
			'reset'    => $route == 'checkout/success',
			'add'      => $this->isEnabled('add_to_cart'),
			'remove'   => $this->isEnabled('remove_from_cart'),
			'view'     => $this->isEnabled('view_cart')
		);

		return "<script>\n(function(data) {\n" . $this->getScript() . "})(" . $this->jsonEncode($data) . ");\n</script>\n";
	}

	// purchase віддається один раз на замовлення
	private function getPurchaseEvents() {
		if (empty($this->session->data['last_order_id'])) {
			return array();
		}

		$order_id = (int)$this->session->data['last_order_id'];

		if (!empty($this->session->data['gtm_purchased'][$order_id])) {
			return array();
		}

		$events = $this->model_extension_analytics_google_tag_manager->getPurchase($order_id);

		if ($events) {
			$this->session->data['gtm_purchased'][$order_id] = true;

			$log = new Log('gtm_purchase.log');
			$log->write('order_id=' . $order_id . ' ' . json_encode($events[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		}

		return $events;
	}

	private function isEnabled($event) {
		return (bool)$this->config->get('analytics_google_tag_manager_' . $event);
	}

	// JSON_HEX_TAG не дає даним (пошуковий запит, назви) закрити тег <script>
	private function jsonEncode($data) {
		return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
	}

	private function getScript() {
		return <<<'JS'
	var CART_KEY = 'gtm_cart';
	var ORDERS_KEY = 'gtm_orders';
	var memory = {};

	window.dataLayer = window.dataLayer || [];

	// localStorage може бути недоступним (приватний режим)
	function load(key) {
		try {
			return JSON.parse(window.localStorage.getItem(key));
		} catch (e) {
			return memory[key] || null;
		}
	}

	function save(key, value) {
		memory[key] = value;

		try {
			window.localStorage.setItem(key, JSON.stringify(value));
		} catch (e) {}
	}

	function push(events) {
		for (var i = 0; i < events.length; i++) {
			window.dataLayer.push(events[i]);
		}
	}

	function pushEcommerce(name, currency, items) {
		var value = 0;

		for (var i = 0; i < items.length; i++) {
			value += items[i].price * items[i].quantity;
		}

		push([{ecommerce: null}, {event: name, ecommerce: {currency: currency, value: Math.round(value * 100) / 100, items: items}}]);
	}

	// Товари, яких у from більше, ніж у to, з кількістю, що дорівнює різниці
	function diff(from, to) {
		var result = [];

		$.each(from, function(key, item) {
			var quantity = item.quantity - (to[key] ? to[key].quantity : 0);

			if (quantity > 0) {
				result.push($.extend({}, item, {quantity: quantity}));
			}
		});

		return result;
	}

	function sync(state, silent) {
		var previous = load(CART_KEY);

		if (previous && previous.stamp >= state.stamp) {
			return;
		}

		save(CART_KEY, state);

		if (silent || !previous || previous.owner !== state.owner) {
			return;
		}

		var added = diff(state.items, previous.items);
		var removed = diff(previous.items, state.items);

		if (data.add && added.length) {
			pushEcommerce('add_to_cart', state.currency, added);
		}

		if (data.remove && removed.length) {
			pushEcommerce('remove_from_cart', state.currency, removed);
		}
	}

	sync(data.cart, data.reset);
	push(data.events);

	if (data.purchase.length) {
		var id = data.purchase[1].ecommerce.transaction_id;
		var orders = load(ORDERS_KEY) || [];

		if (orders.indexOf(id) === -1) {
			orders.push(id);
			save(ORDERS_KEY, orders.slice(-20));
			push(data.purchase);
		}
	}

	var request = null;

	$(document).ajaxSuccess(function(event, xhr, settings) {
		if (!/route=(checkout\/cart\/(add|remove|edit)|common\/cart\/update|checkout\/oct_smartcheckout\/shoppingCart)/.test(settings.url)) {
			return;
		}

		if (request) {
			request.abort();
		}

		request = $.ajax({
			url: 'index.php?route=extension/analytics/google_tag_manager/getCart',
			dataType: 'json',
			cache: false,
			success: function(state) {
				if (state.items) {
					sync(state, false);
				}
			}
		});
	});

	// Окремої сторінки кошика немає: view_cart - це відкриття бічної панелі
	$(document).on('click', '.sh-cart-toggle', function() {
		var state = load(CART_KEY);

		if (!data.view || !state) {
			return;
		}

		var items = diff(state.items, {});

		if (items.length) {
			pushEcommerce('view_cart', state.currency, items);
		}
	});
JS;
	}
}
