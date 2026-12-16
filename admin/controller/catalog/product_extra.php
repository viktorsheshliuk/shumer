<?php
/**
 * Менеджер товарів: редагування товарів прямо в таблиці.
 * Успадковує стандартний контролер товарів заради validateForm().
 */
include_once(modification(DIR_APPLICATION . 'controller/catalog/product.php'));

class ControllerCatalogProductExtra extends ControllerCatalogProduct {
	private $filters = array(
		'filter_id', 'filter_name', 'filter_meta_title', 'filter_model', 'filter_category', 'filter_manufacturer',
		'filter_store', 'filter_price', 'filter_quantity', 'filter_status', 'filter_subtract', 'filter_sku',
		'filter_upc', 'filter_location', 'filter_date_available', 'filter_weight', 'filter_weight_class',
		'filter_tax_class', 'filter_stock_status', 'filter_length_class', 'filter_sort_order', 'filter_ean',
		'filter_jan', 'filter_mpn', 'filter_isbn'
	);

	public function index() {
		$this->load->language('catalog/product');
		$this->load->language('catalog/product_extra');
		$this->load->model('catalog/product_extra');

		// Фрагмент для AJAX: лише таблиця з пагінацією
		if (isset($this->request->get['ajaxed'])) {
			$this->response->setOutput($this->getProductTable());

			return;
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$this->document->addStyle('view/stylesheet/product_extra.css?v=' . filemtime(DIR_APPLICATION . 'view/stylesheet/product_extra.css'));
		$this->document->addScript('view/javascript/product_extra.js?v=' . filemtime(DIR_APPLICATION . 'view/javascript/product_extra.js'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data = $this->load->language('catalog/product_extra');

		$data['breadcrumbs'] = array(
			array(
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/dashboard', $token, true)
			),
			array(
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link('catalog/product_extra', $token, true)
			)
		);

		$data['product_table'] = $this->getProductTable();

		$data['languages'] = $this->getActiveLanguages();
		$data['language_id'] = $this->getLanguageId();
		$data['language_name'] = isset($data['languages'][$data['language_id']]) ? $data['languages'][$data['language_id']]['name'] : '';

		foreach ($data['languages'] as $language_id => $language) {
			$data['languages'][$language_id]['href'] = $this->url->link('catalog/product_extra', $token . '&language=' . $language_id, true);
		}

		$data['categories'] = $this->getCategoryOptions();

		$data['switchers'] = array();

		foreach ($this->getColumns('') as $column) {
			if ($column['switch'] && !isset($data['switchers'][$column['class']])) {
				$data['switchers'][$column['class']] = array(
					'title'   => $column['switch'],
					'checked' => !$this->isHidden($column['class'])
				);
			}
		}

		foreach (array('edit-column' => 'switch_edit', 'view-column' => 'switch_view', 'discounts-column' => 'switch_discounts', 'specials-column' => 'switch_specials', 'featured-column' => 'switch_featured') as $class => $key) {
			$data['switchers'][$class] = array(
				'title'   => $this->language->get($key),
				'checked' => !$this->isHidden($class)
			);
		}

		$data['show_switchers'] = isset($this->request->cookie['show-column-checkboxes']) && $this->request->cookie['show-column-checkboxes'] == 1;
		$data['popup_edit'] = !$this->isHidden('popup-edit');
		$data['remove_confirm'] = isset($this->request->cookie['remove-delete-confirmation']) && $this->request->cookie['remove-delete-confirmation'] == 1;

		$data['insert'] = $this->url->link('catalog/product/add', $token, true);

		$config = array(
			'token'       => $this->session->data['user_token'],
			'list'        => 'index.php?route=catalog/product_extra&' . $token,
			'update'      => 'index.php?route=catalog/product_extra/update&' . $token,
			'add'         => 'index.php?route=catalog/product_extra/add&' . $token,
			'edit'        => 'index.php?route=catalog/product_extra/edit&' . $token,
			'action'      => 'index.php?route=catalog/product/{action}&' . $token,
			'iframeStyle' => 'view/stylesheet/product_extra_iframe.css',
			'text'        => array(
				'confirm'      => $this->language->get('text_confirm'),
				'confirmImage' => $this->language->get('text_confirm_image'),
				'bulkEmpty'    => $this->language->get('error_bulk'),
				'error'        => $this->language->get('error_save'),
				'ok'           => $this->language->get('button_ok'),
				'cancel'       => $this->language->get('button_close')
			)
		);

		$data['config'] = json_encode($config, JSON_HEX_TAG | JSON_HEX_APOS);

		$data['warning'] = $this->user->hasPermission('modify', 'catalog/product_extra') ? '' : $this->language->get('error_permission');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/product_extra', $data));
	}

	// Зміна одного поля товару
	public function update() {
		$this->load->language('catalog/product_extra');
		$this->load->model('catalog/product_extra');

		$post = $this->request->post;

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !isset($post['product_id'], $post['field'])) {
			return $this->json(array('error' => $this->language->get('error_save')));
		}

		if (!$this->user->hasPermission('modify', 'catalog/product_extra')) {
			return $this->json(array('error' => $this->language->get('error_permission')));
		}

		$product_id = (int)$post['product_id'];
		$field = $post['field'];
		$value = (isset($post['value']) && !is_array($post['value'])) ? trim($post['value']) : '';
		$language_id = $this->getLanguageId();
		$model = $this->model_catalog_product_extra;

		if ($model->getProductValue($product_id, 'product_id') === null) {
			return $this->json(array('error' => $this->language->get('error_save')));
		}

		$integer = array('quantity', 'sort_order', 'manufacturer_id', 'tax_class_id', 'stock_status_id', 'weight_class_id', 'length_class_id');
		$decimal = array('price', 'weight', 'length', 'width', 'height');
		$string = array('model', 'sku', 'upc', 'ean', 'jan', 'mpn', 'isbn', 'location', 'date_available', 'image');

		if (in_array($field, $integer) || in_array($field, $decimal) || in_array($field, $string)) {
			if ($field == 'model' && $value === '') {
				return $this->json(array('error' => $this->language->get('error_model')));
			}

			if ($field == 'date_available' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
				return $this->json(array('error' => $this->language->get('error_date')));
			}

			if (in_array($field, $integer)) {
				$value = (int)$value;
			} elseif (in_array($field, $decimal)) {
				$value = (float)str_replace(',', '.', $value);
			}

			$model->setProductValue($product_id, $field, $value);

			return $this->json(array('value' => $this->decode($model->getProductValue($product_id, $field))));
		}

		switch ($field) {
			case 'status':
			case 'subtract':
				$model->toggleProductValue($product_id, $field);
				break;
			case 'name':
			case 'meta_title':
				if ($field == 'name' && (utf8_strlen($value) < 1 || utf8_strlen($value) > 255)) {
					return $this->json(array('error' => $this->language->get('error_name')));
				}

				$model->setDescriptionValue($product_id, $language_id, $field, $value);

				return $this->json(array('value' => $this->decode($value)));
			case 'keyword':
				if ($value !== '') {
					$this->load->model('design/seo_url');

					foreach ($this->model_design_seo_url->getSeoUrlsByKeyword($value) as $seo_url) {
						if ($seo_url['store_id'] == 0 && $seo_url['query'] != 'product_id=' . $product_id) {
							return $this->json(array('error' => $this->language->get('error_keyword')));
						}
					}
				}

				$model->setKeyword($product_id, $language_id, $value);

				return $this->json(array('value' => $this->decode($value)));
			case 'special':
			case 'discount':
				$value = str_replace(',', '.', $value);

				$model->setPrice($product_id, $field, $value, $this->config->get('config_customer_group_id'));

				$row = $model->getPriceRow($product_id, $field);

				return $this->json(array('value' => $row ? $row['price'] : ''));
			case 'category':
				$model->setCategories($product_id, isset($post['value']) ? (array)$post['value'] : array());
				break;
			case 'store':
				$model->toggleStore($product_id, (int)$value);
				break;
			case 'featured':
				if (!$this->toggleFeatured($product_id)) {
					return $this->json(array('error' => $this->language->get('error_featured')));
				}
				break;
			default:
				return $this->json(array('error' => $this->language->get('error_save')));
		}

		$this->json(array('success' => true));
	}

	// Вікно знижок та акцій: GET показує форму, POST зберігає
	public function special() {
		$this->load->language('catalog/product');
		$this->load->language('catalog/product_extra');
		$this->load->model('catalog/product');
		$this->load->model('catalog/product_extra');

		$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!$this->user->hasPermission('modify', 'catalog/product_extra')) {
				return $this->json(array('error' => $this->language->get('error_permission')));
			}

			$this->model_catalog_product_extra->setDiscountsAndSpecials($product_id, $this->request->post);

			return $this->json(array('success' => true));
		}

		$data = $this->load->language('catalog/product_extra');

		foreach (array('entry_customer_group', 'entry_quantity', 'entry_priority', 'entry_price', 'entry_date_start', 'entry_date_end', 'button_remove') as $key) {
			$data[$key] = $this->language->get($key);
		}

		$this->load->model('customer/customer_group');
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$data['type'] = (isset($this->request->get['type']) && $this->request->get['type'] == 'special') ? 'special' : 'discount';
		$data['product_discounts'] = $this->model_catalog_product->getProductDiscounts($product_id);
		$data['product_specials'] = $this->model_catalog_product->getProductSpecials($product_id);

		$this->response->setOutput($this->load->view('catalog/product_extra_special', $data));
	}

	// Збереження форми товару з popup-вікна
	public function add() {
		$this->saveProduct(0);
	}

	public function edit() {
		$this->saveProduct(isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0);
	}

	private function saveProduct($product_id) {
		$this->load->language('catalog/product');
		$this->load->model('catalog/product');

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !isset($this->request->post['product_description']) || !$this->validateForm()) {
			return $this->json(array('error' => $this->language->get('error_warning')));
		}

		if ($product_id) {
			$this->model_catalog_product->editProduct($product_id, $this->request->post);
		} else {
			$this->model_catalog_product->addProduct($this->request->post);
		}

		$this->json(array('success' => true));
	}

	private function getProductTable() {
		$get = $this->request->get;
		$token = 'user_token=' . $this->session->data['user_token'];
		$language_id = $this->getLanguageId();

		$filter = array();
		$url = '';

		foreach ($this->filters as $key) {
			if (isset($get[$key]) && $get[$key] !== '' && $get[$key] !== '*') {
				$filter[$key] = $get[$key];
				$url .= '&' . $key . '=' . urlencode(html_entity_decode($get[$key], ENT_QUOTES, 'UTF-8'));
			}
		}

		$sort = isset($get['sort']) ? $get['sort'] : 'p.product_id';
		$order = (isset($get['order']) && $get['order'] == 'ASC') ? 'ASC' : 'DESC';
		$page = isset($get['page']) ? max(1, (int)$get['page']) : 1;

		$page_rows = array(20, 50, 100);

		if (isset($get['rows']) && in_array((int)$get['rows'], $page_rows)) {
			$this->session->data['product_extra_rows'] = (int)$get['rows'];
		}

		$limit = isset($this->session->data['product_extra_rows']) ? $this->session->data['product_extra_rows'] : (int)$this->config->get('config_limit_admin');

		$filter_data = array(
			'filter' => $filter,
			'sort'   => $sort,
			'order'  => $order,
			'start'  => ($page - 1) * $limit,
			'limit'  => $limit
		);

		$data = $this->load->language('catalog/product_extra');

		$columns = $this->getColumns($language_id);

		// Посилання сортування та значення фільтрів
		foreach ($columns as $key => $column) {
			$columns[$key]['hidden'] = $this->isHidden($column['class']);
			$columns[$key]['href'] = '';

			if ($column['sort']) {
				$new_order = ($sort == $column['sort'] && $order == 'ASC') ? 'DESC' : 'ASC';

				$columns[$key]['href'] = $this->url->link('catalog/product_extra', $token . $url . '&sort=' . $column['sort'] . '&order=' . $new_order, true);
				$columns[$key]['direction'] = ($sort == $column['sort']) ? strtolower($order) : '';
			}

			$columns[$key]['value'] = ($column['filter'] && isset($filter[$column['filter']])) ? $filter[$column['filter']] : '';
		}

		$data['columns'] = $columns;

		$this->load->model('tool/image');
		$this->load->model('setting/store');

		$data['stores'] = $this->model_setting_store->getStores();

		$featured = $this->getFeatured();

		$tax = new Cart\Tax($this->registry);
		$tax->setStoreAddress($this->config->get('config_country_id'), $this->config->get('config_zone_id'));
		$tax->setShippingAddress($this->config->get('config_country_id'), $this->config->get('config_zone_id'));

		$categories = $this->getCategoryOptions();
		$placeholder = $this->model_tool_image->resize('no_image.png', 100, 100);
		$model = $this->model_catalog_product_extra;
		$this->load->model('catalog/product');

		$total = $model->getTotalProducts($filter_data, $language_id);

		$data['products'] = array();

		foreach ($model->getProducts($filter_data, $language_id) as $result) {
			$product_id = $result['product_id'];

			if ($result['image'] && is_file(DIR_IMAGE . html_entity_decode($result['image'], ENT_QUOTES, 'UTF-8'))) {
				$thumb = $this->model_tool_image->resize($result['image'], 100, 100);
			} else {
				$thumb = $placeholder;
			}

			$special = $model->getPriceRow($product_id, 'special');
			$discount = $model->getPriceRow($product_id, 'discount');
			$net = $model->getFinalPrice($product_id, $result['price'], $this->config->get('config_customer_group_id'));

			$product_categories = array();

			foreach ($this->model_catalog_product->getProductCategories($product_id) as $category_id) {
				if (isset($categories[$category_id])) {
					$product_categories[$category_id] = $categories[$category_id];
				}
			}

			$values = array();

			foreach ($columns as $column) {
				if ($column['field'] && isset($result[$column['field']])) {
					$values[$column['field']] = $this->escape($result[$column['field']]);
				}
			}

			$values['keyword'] = $this->escape($model->getKeyword($product_id, $language_id));
			$values['special'] = isset($special['price']) ? $special['price'] : '';
			$values['discount'] = isset($discount['price']) ? $discount['price'] : '';

			if ($result['quantity'] <= 0) {
				$quantity_class = 'red';
			} elseif ($result['quantity'] <= 5) {
				$quantity_class = 'yellow';
			} else {
				$quantity_class = 'green';
			}

			$data['products'][] = array(
				'product_id'     => $product_id,
				'values'         => $values,
				'thumb'          => $thumb,
				'image'          => $this->escape($result['image']),
				'quantity_class' => $quantity_class,
				'categories'     => $product_categories,
				'stores'         => $this->model_catalog_product->getProductStores($product_id),
				'price_net'      => number_format((float)$net, 2, '.', ''),
				'price_gross'    => number_format((float)$tax->calculate($net, $result['tax_class_id'], $this->config->get('config_tax')), 2, '.', ''),
				'has_special'    => (bool)$special,
				'has_discount'   => (bool)$discount,
				'featured'       => in_array($product_id, $featured),
				'edit'           => $this->url->link('catalog/product/edit', $token . '&product_id=' . $product_id, true),
				'view'           => HTTPS_CATALOG . 'index.php?route=product/product&product_id=' . $product_id,
				'special_href'   => $this->url->link('catalog/product_extra/special', $token . '&product_id=' . $product_id . '&type=special', true),
				'discount_href'  => $this->url->link('catalog/product_extra/special', $token . '&product_id=' . $product_id . '&type=discount', true)
			);
		}

		$data['placeholder'] = $placeholder;

		$data['edit_hidden'] = $this->isHidden('edit-column');
		$data['view_hidden'] = $this->isHidden('view-column');
		$data['discounts_hidden'] = $this->isHidden('discounts-column');
		$data['specials_hidden'] = $this->isHidden('specials-column');
		$data['featured_hidden'] = $this->isHidden('featured-column');

		$list_url = $url . '&sort=' . urlencode($sort) . '&order=' . $order;

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link('catalog/product_extra', $token . $list_url . '&page={page}', true);

		$data['pagination'] = $pagination->render();
		$data['results'] = sprintf($this->language->get('text_pagination'), ($total) ? (($page - 1) * $limit) + 1 : 0, min($page * $limit, $total), $total, ceil($total / $limit));

		$data['page_rows'] = $page_rows;
		$data['limit'] = $limit;
		$data['current'] = $this->url->link('catalog/product_extra', $token . $list_url . '&page=' . $page, true);

		return $this->load->view('catalog/product_extra_table', $data);
	}

	/**
	 * Опис колонок таблиці в порядку виводу.
	 * class  - CSS-клас колонки та назва cookie її видимості
	 * type   - як малювати комірку
	 */
	private function getColumns($language_id) {
		$this->load->language('catalog/product');
		$this->load->language('catalog/product_extra');

		$defaults = array('title' => '', 'switch' => '', 'field' => '', 'sort' => '', 'filter' => '', 'options' => array(), 'text' => '', 'css' => '');

		$yes_no = array('1' => $this->language->get('text_enabled'), '0' => $this->language->get('text_disabled'));

		$options = array(
			'categories'     => array(),
			'manufacturers'  => array(),
			'weight_classes' => array(),
			'tax_classes'    => array(),
			'stock_statuses' => array(),
			'length_classes' => array(),
			'stores'         => array()
		);

		// Списки потрібні лише для таблиці, не для перемикачів колонок
		$this->load->model('setting/store');
		$stores = $this->model_setting_store->getStores();

		if ($language_id) {
			$options['categories'] = $this->getCategoryOptions();

			$this->load->model('catalog/manufacturer');

			foreach ($this->model_catalog_manufacturer->getManufacturers() as $result) {
				$options['manufacturers'][$result['manufacturer_id']] = $result['name'];
			}

			$this->load->model('localisation/tax_class');

			foreach ($this->model_localisation_tax_class->getTaxClasses() as $result) {
				$options['tax_classes'][$result['tax_class_id']] = $result['title'];
			}

			$query = $this->db->query("SELECT weight_class_id, title FROM " . DB_PREFIX . "weight_class_description WHERE language_id = '" . (int)$language_id . "' ORDER BY title");

			foreach ($query->rows as $result) {
				$options['weight_classes'][$result['weight_class_id']] = $result['title'];
			}

			$query = $this->db->query("SELECT length_class_id, title FROM " . DB_PREFIX . "length_class_description WHERE language_id = '" . (int)$language_id . "' ORDER BY title");

			foreach ($query->rows as $result) {
				$options['length_classes'][$result['length_class_id']] = $result['title'];
			}

			$query = $this->db->query("SELECT stock_status_id, name FROM " . DB_PREFIX . "stock_status WHERE language_id = '" . (int)$language_id . "' ORDER BY name");

			foreach ($query->rows as $result) {
				$options['stock_statuses'][$result['stock_status_id']] = $result['name'];
			}

			$options['stores'][0] = $this->language->get('text_default');

			foreach ($stores as $store) {
				$options['stores'][$store['store_id']] = $store['name'];
			}
		}

		$l = $this->language;

		$columns = array(
			array('class' => 'id-column', 'type' => 'id', 'title' => $l->get('column_id'), 'switch' => $l->get('column_id'), 'sort' => 'p.product_id', 'filter' => 'filter_id'),
			array('class' => 'image-column', 'type' => 'image', 'title' => $l->get('column_image'), 'switch' => $l->get('column_image')),
			array('class' => 'product-column', 'type' => 'popup', 'field' => 'name', 'title' => $l->get('column_name'), 'switch' => $l->get('column_name'), 'sort' => 'pd.name', 'filter' => 'filter_name'),
			array('class' => 'model-column', 'type' => 'input', 'field' => 'model', 'title' => $l->get('column_model'), 'switch' => $l->get('column_model'), 'sort' => 'p.model', 'filter' => 'filter_model', 'css' => 'text-left-input'),
			array('class' => 'product-meta-title-column', 'type' => 'popup', 'field' => 'meta_title', 'title' => $l->get('column_meta_title'), 'switch' => $l->get('column_meta_title'), 'sort' => 'pd.meta_title', 'filter' => 'filter_meta_title'),
			array('class' => 'category-column', 'type' => 'category', 'title' => $l->get('column_category'), 'switch' => $l->get('column_category'), 'filter' => 'filter_category', 'options' => $options['categories']),
			array('class' => 'manufacturer-column', 'type' => 'select', 'field' => 'manufacturer_id', 'title' => $l->get('column_manufacturer'), 'switch' => $l->get('column_manufacturer'), 'sort' => 'm.name', 'filter' => 'filter_manufacturer', 'options' => $options['manufacturers'])
		);

		if ($stores) {
			$columns[] = array('class' => 'stores-column', 'type' => 'stores', 'title' => $l->get('column_store'), 'switch' => $l->get('column_store'), 'filter' => 'filter_store', 'options' => $options['stores']);
			$columns[] = array('class' => 'stores-column', 'type' => 'store_links', 'title' => $l->get('column_storefront'), 'switch' => $l->get('column_store'), 'options' => $options['stores']);
		}

		$columns = array_merge($columns, array(
			array('class' => 'price-column', 'type' => 'input', 'field' => 'price', 'title' => $l->get('column_price'), 'switch' => $l->get('column_price'), 'sort' => 'p.price', 'filter' => 'filter_price'),
			array('class' => 'frontend-price-column', 'type' => 'frontend', 'title' => $l->get('column_frontend_price'), 'switch' => $l->get('column_frontend_price'), 'text' => '<span class="gross">' . $l->get('text_gross') . '</span><br/><span class="net">' . $l->get('text_net') . '</span>'),
			array('class' => 'qty-column', 'type' => 'input', 'field' => 'quantity', 'title' => $l->get('column_quantity'), 'switch' => $l->get('column_quantity'), 'sort' => 'p.quantity', 'filter' => 'filter_quantity'),
			array('class' => 'status-column', 'type' => 'toggle', 'field' => 'status', 'title' => $l->get('column_status'), 'switch' => $l->get('column_status'), 'sort' => 'p.status', 'filter' => 'filter_status', 'options' => $yes_no),
			array('class' => 'subtract-column', 'type' => 'toggle', 'field' => 'subtract', 'title' => $l->get('column_subtract'), 'switch' => $l->get('column_subtract'), 'sort' => 'p.subtract', 'filter' => 'filter_subtract', 'options' => array('1' => $l->get('text_yes'), '0' => $l->get('text_no'))),
			array('class' => 'sku-column', 'type' => 'input', 'field' => 'sku', 'title' => 'SKU', 'switch' => 'SKU', 'sort' => 'p.sku', 'filter' => 'filter_sku'),
			array('class' => 'upc-column', 'type' => 'input', 'field' => 'upc', 'title' => 'UPC', 'switch' => 'UPC', 'sort' => 'p.upc', 'filter' => 'filter_upc'),
			array('class' => 'location-column', 'type' => 'input', 'field' => 'location', 'title' => $l->get('column_location'), 'switch' => $l->get('column_location'), 'sort' => 'p.location', 'filter' => 'filter_location'),
			array('class' => 'date-available-column', 'type' => 'input', 'field' => 'date_available', 'title' => $l->get('column_date_available'), 'switch' => $l->get('column_date_available'), 'sort' => 'p.date_available', 'filter' => 'filter_date_available', 'css' => 'datepicker'),
			array('class' => 'seo-column', 'type' => 'input', 'field' => 'keyword', 'title' => 'SEO URL', 'switch' => 'SEO URL'),
			array('class' => 'weight-column', 'type' => 'input', 'field' => 'weight', 'title' => $l->get('column_weight'), 'switch' => $l->get('column_weight'), 'sort' => 'p.weight', 'filter' => 'filter_weight'),
			array('class' => 'weight-class-column', 'type' => 'select', 'field' => 'weight_class_id', 'title' => $l->get('column_weight_class'), 'switch' => $l->get('column_weight_class'), 'filter' => 'filter_weight_class', 'options' => $options['weight_classes']),
			array('class' => 'tax-class-column', 'type' => 'select', 'field' => 'tax_class_id', 'title' => $l->get('column_tax_class'), 'switch' => $l->get('column_tax_class'), 'sort' => 'tc.title', 'filter' => 'filter_tax_class', 'options' => $options['tax_classes']),
			array('class' => 'stock-status-column', 'type' => 'select', 'field' => 'stock_status_id', 'title' => $l->get('column_stock_status'), 'switch' => $l->get('column_stock_status'), 'filter' => 'filter_stock_status', 'options' => $options['stock_statuses']),
			array('class' => 'dimensions-column', 'type' => 'input', 'field' => 'length', 'title' => $l->get('column_length'), 'switch' => $l->get('switch_dimensions')),
			array('class' => 'dimensions-column', 'type' => 'input', 'field' => 'width', 'title' => $l->get('column_width'), 'switch' => $l->get('switch_dimensions')),
			array('class' => 'dimensions-column', 'type' => 'input', 'field' => 'height', 'title' => $l->get('column_height'), 'switch' => $l->get('switch_dimensions')),
			array('class' => 'length-class-column', 'type' => 'select', 'field' => 'length_class_id', 'title' => $l->get('column_length_class'), 'switch' => $l->get('column_length_class'), 'filter' => 'filter_length_class', 'options' => $options['length_classes']),
			array('class' => 'order-column', 'type' => 'input', 'field' => 'sort_order', 'title' => $l->get('column_sort_order'), 'switch' => $l->get('column_sort_order'), 'sort' => 'p.sort_order', 'filter' => 'filter_sort_order'),
			array('class' => 'ean-column', 'type' => 'input', 'field' => 'ean', 'title' => 'EAN', 'switch' => 'EAN', 'sort' => 'p.ean', 'filter' => 'filter_ean'),
			array('class' => 'jan-column', 'type' => 'input', 'field' => 'jan', 'title' => 'JAN', 'switch' => 'JAN', 'sort' => 'p.jan', 'filter' => 'filter_jan'),
			array('class' => 'mpn-column', 'type' => 'input', 'field' => 'mpn', 'title' => 'MPN', 'switch' => 'MPN', 'sort' => 'p.mpn', 'filter' => 'filter_mpn'),
			array('class' => 'isbn-column', 'type' => 'input', 'field' => 'isbn', 'title' => 'ISBN', 'switch' => 'ISBN', 'sort' => 'p.isbn', 'filter' => 'filter_isbn'),
			array('class' => 'discount-price-column', 'type' => 'input', 'field' => 'discount', 'title' => $l->get('column_discount_price'), 'switch' => $l->get('column_discount_price'), 'text' => $l->get('text_max_priority')),
			array('class' => 'special-price-column', 'type' => 'input', 'field' => 'special', 'title' => $l->get('column_special_price'), 'switch' => $l->get('column_special_price'), 'text' => $l->get('text_max_priority'))
		));

		foreach ($columns as $key => $column) {
			$columns[$key] = array_merge($defaults, $column);
		}

		return $columns;
	}

	// Доки користувач не налаштовував колонки (немає cookie), показуються всі
	private function isHidden($name) {
		$cookie = $this->request->cookie;

		return isset($cookie['show-column-checkboxes']) && (!isset($cookie[$name]) || $cookie[$name] != 1);
	}

	private function getCategoryOptions() {
		$this->load->model('catalog/category');

		$categories = array();

		foreach ($this->model_catalog_category->getCategories(array('sort' => 'name')) as $result) {
			$categories[$result['category_id']] = $result['name'];
		}

		return $categories;
	}

	private function getActiveLanguages() {
		$this->load->model('localisation/language');

		$languages = array();

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if ($language['status']) {
				$languages[$language['language_id']] = $language;
			}
		}

		return $languages;
	}

	// Мова назв товарів у таблиці
	private function getLanguageId() {
		$languages = $this->getActiveLanguages();

		if (isset($this->request->get['language']) && isset($languages[(int)$this->request->get['language']])) {
			$this->session->data['product_extra_language'] = (int)$this->request->get['language'];
		}

		if (isset($this->session->data['product_extra_language']) && isset($languages[$this->session->data['product_extra_language']])) {
			return $this->session->data['product_extra_language'];
		}

		return (int)$this->config->get('config_language_id');
	}

	// "Рекомендовані" - товари першого модуля featured
	private function getFeatured() {
		$this->load->model('setting/module');

		$modules = $this->model_setting_module->getModulesByCode('featured');

		if (!$modules) {
			return array();
		}

		$setting = json_decode($modules[0]['setting'], true);

		return isset($setting['product']) ? (array)$setting['product'] : array();
	}

	private function toggleFeatured($product_id) {
		$this->load->model('setting/module');

		$modules = $this->model_setting_module->getModulesByCode('featured');

		if (!$modules) {
			return false;
		}

		$setting = json_decode($modules[0]['setting'], true);
		$products = $this->getFeatured();

		if (in_array($product_id, $products)) {
			$products = array_diff($products, array($product_id));
		} else {
			$products[] = (string)$product_id;
		}

		$setting['product'] = array_values($products);

		$this->model_setting_module->editModule($modules[0]['module_id'], $setting);

		return true;
	}

	private function escape($value) {
		return htmlspecialchars((string)$value, ENT_COMPAT, 'UTF-8', false);
	}

	private function decode($value) {
		return html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
	}

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
