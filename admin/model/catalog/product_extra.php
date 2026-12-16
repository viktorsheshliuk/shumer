<?php
/**
 * Менеджер товарів: вибірка для таблиці та точкові зміни полів товару.
 */
class ModelCatalogProductExtra extends Model {
	private $sort_data = array(
		'p.product_id', 'pd.name', 'pd.meta_title', 'p.model', 'p.price', 'p.quantity', 'p.status', 'p.subtract',
		'p.sku', 'p.upc', 'p.location', 'p.date_available', 'p.weight', 'p.sort_order', 'p.ean', 'p.jan', 'p.mpn',
		'p.isbn', 'm.name', 'tc.title'
	);

	public function getProducts($data, $language_id) {
		$sql = "SELECT p.*, pd.name, pd.meta_title FROM " . DB_PREFIX . "product p
			LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id)
			LEFT JOIN " . DB_PREFIX . "manufacturer m ON (p.manufacturer_id = m.manufacturer_id)
			LEFT JOIN " . DB_PREFIX . "tax_class tc ON (p.tax_class_id = tc.tax_class_id)"
			. $this->getWhere($data, $language_id);

		$sort = in_array($data['sort'], $this->sort_data) ? $data['sort'] : 'p.product_id';
		$order = ($data['order'] == 'ASC') ? 'ASC' : 'DESC';

		$sql .= " ORDER BY " . $sort . " " . $order . " LIMIT " . max(0, (int)$data['start']) . "," . max(1, (int)$data['limit']);

		return $this->db->query($sql)->rows;
	}

	public function getTotalProducts($data, $language_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "product p
			LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id)"
			. $this->getWhere($data, $language_id));

		return (int)$query->row['total'];
	}

	private function getWhere($data, $language_id) {
		$filter = $data['filter'];
		$sql = " WHERE pd.language_id = '" . (int)$language_id . "'";

		// Пошук за входженням
		$like = array(
			'filter_name'           => 'pd.name',
			'filter_meta_title'     => 'pd.meta_title',
			'filter_model'          => 'p.model',
			'filter_sku'            => 'p.sku',
			'filter_upc'            => 'p.upc',
			'filter_location'       => 'p.location',
			'filter_date_available' => 'p.date_available',
			'filter_ean'            => 'p.ean',
			'filter_jan'            => 'p.jan',
			'filter_mpn'            => 'p.mpn',
			'filter_isbn'           => 'p.isbn'
		);

		foreach ($like as $key => $column) {
			if (isset($filter[$key])) {
				$sql .= " AND " . $column . " LIKE '%" . $this->db->escape($filter[$key]) . "%'";
			}
		}

		// Числа: точне значення або діапазон (5<10, 5>10, <10, 10>)
		$range = array(
			'filter_id'         => 'p.product_id',
			'filter_price'      => 'p.price',
			'filter_quantity'   => 'p.quantity',
			'filter_weight'     => 'p.weight',
			'filter_sort_order' => 'p.sort_order'
		);

		foreach ($range as $key => $column) {
			if (!isset($filter[$key])) {
				continue;
			}

			$value = str_replace(',', '.', html_entity_decode($filter[$key], ENT_QUOTES, 'UTF-8'));

			if (strpos($value, '>') !== false) {
				list($from, $to) = explode('>', $value, 2);

				if (trim($to) === '') {
					$sql .= " AND " . $column . " >= " . (float)$from;
				} else {
					$sql .= " AND " . $column . " BETWEEN " . (float)$from . " AND " . (float)$to;
				}
			} elseif (strpos($value, '<') !== false) {
				list($from, $to) = explode('<', $value, 2);

				if (trim($from) === '') {
					$sql .= " AND " . $column . " <= " . (float)$to;
				} else {
					$sql .= " AND " . $column . " BETWEEN " . (float)$from . " AND " . (float)$to;
				}
			} else {
				$sql .= " AND " . $column . " = '" . (float)$value . "'";
			}
		}

		// Точний збіг
		$equal = array(
			'filter_status'       => 'p.status',
			'filter_subtract'     => 'p.subtract',
			'filter_manufacturer' => 'p.manufacturer_id',
			'filter_weight_class' => 'p.weight_class_id',
			'filter_tax_class'    => 'p.tax_class_id',
			'filter_length_class' => 'p.length_class_id',
			'filter_stock_status' => 'p.stock_status_id'
		);

		foreach ($equal as $key => $column) {
			if (isset($filter[$key])) {
				$sql .= " AND " . $column . " = '" . (int)$filter[$key] . "'";
			}
		}

		if (isset($filter['filter_category'])) {
			$sql .= " AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_to_category p2c WHERE p2c.product_id = p.product_id AND p2c.category_id = '" . (int)$filter['filter_category'] . "')";
		}

		if (isset($filter['filter_store'])) {
			$sql .= " AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_to_store p2s WHERE p2s.product_id = p.product_id AND p2s.store_id = '" . (int)$filter['filter_store'] . "')";
		}

		return $sql;
	}

	public function getProductValue($product_id, $field) {
		$query = $this->db->query("SELECT `" . $this->db->escape($field) . "` AS value FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$product_id . "'");

		return $query->num_rows ? $query->row['value'] : null;
	}

	// $field приходить лише з білого списку контролера
	public function setProductValue($product_id, $field, $value) {
		$this->db->query("UPDATE " . DB_PREFIX . "product SET `" . $this->db->escape($field) . "` = '" . $this->db->escape($value) . "', date_modified = NOW() WHERE product_id = '" . (int)$product_id . "'");

		$this->cache->delete('product');
	}

	public function toggleProductValue($product_id, $field) {
		$this->setProductValue($product_id, $field, $this->getProductValue($product_id, $field) ? 0 : 1);
	}

	public function setDescriptionValue($product_id, $language_id, $field, $value) {
		$this->db->query("UPDATE " . DB_PREFIX . "product_description SET `" . $this->db->escape($field) . "` = '" . $this->db->escape($value) . "' WHERE product_id = '" . (int)$product_id . "' AND language_id = '" . (int)$language_id . "'");

		$this->db->query("UPDATE " . DB_PREFIX . "product SET date_modified = NOW() WHERE product_id = '" . (int)$product_id . "'");

		$this->cache->delete('product');
	}

	public function toggleStore($product_id, $store_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "product_to_store WHERE product_id = '" . (int)$product_id . "' AND store_id = '" . (int)$store_id . "'");

		if ($query->num_rows) {
			$this->db->query("DELETE FROM " . DB_PREFIX . "product_to_store WHERE product_id = '" . (int)$product_id . "' AND store_id = '" . (int)$store_id . "'");
		} else {
			$this->db->query("INSERT INTO " . DB_PREFIX . "product_to_store SET product_id = '" . (int)$product_id . "', store_id = '" . (int)$store_id . "'");
		}

		$this->cache->delete('product');
	}

	public function setCategories($product_id, $categories) {
		$categories = array_unique(array_filter(array_map('intval', $categories)));

		$query = $this->db->query("SELECT category_id FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int)$product_id . "' AND main_category = '1'");

		// Головна категорія (хлібні крихти SeoPro) лишається, якщо вона серед обраних
		$main_category_id = ($query->num_rows && in_array($query->row['category_id'], $categories)) ? (int)$query->row['category_id'] : (int)reset($categories);

		$this->db->query("DELETE FROM " . DB_PREFIX . "product_to_category WHERE product_id = '" . (int)$product_id . "'");

		foreach ($categories as $category_id) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "product_to_category SET product_id = '" . (int)$product_id . "', category_id = '" . (int)$category_id . "', main_category = '" . (int)($category_id == $main_category_id) . "'");
		}

		$this->cache->delete('product');
		$this->cache->delete('seopro');
	}

	public function getKeyword($product_id, $language_id) {
		$query = $this->db->query("SELECT keyword FROM " . DB_PREFIX . "seo_url WHERE query = 'product_id=" . (int)$product_id . "' AND store_id = '0' AND language_id = '" . (int)$language_id . "'");

		return $query->num_rows ? $query->row['keyword'] : '';
	}

	public function setKeyword($product_id, $language_id, $keyword) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "seo_url WHERE query = 'product_id=" . (int)$product_id . "' AND store_id = '0' AND language_id = '" . (int)$language_id . "'");

		if ($keyword !== '') {
			$this->db->query("INSERT INTO " . DB_PREFIX . "seo_url SET store_id = '0', language_id = '" . (int)$language_id . "', query = 'product_id=" . (int)$product_id . "', keyword = '" . $this->db->escape($keyword) . "'");
		}

		$this->cache->delete('product');
		$this->cache->delete('seopro');
	}

	// Ціна на вітрині: акція має пріоритет над знижкою на 1 шт.
	public function getFinalPrice($product_id, $price, $customer_group_id) {
		$date = "(date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW())";

		$query = $this->db->query("SELECT price FROM " . DB_PREFIX . "product_special WHERE product_id = '" . (int)$product_id . "' AND customer_group_id = '" . (int)$customer_group_id . "' AND " . $date . " ORDER BY priority ASC, price ASC LIMIT 1");

		if ($query->num_rows) {
			return $query->row['price'];
		}

		$query = $this->db->query("SELECT price FROM " . DB_PREFIX . "product_discount WHERE product_id = '" . (int)$product_id . "' AND customer_group_id = '" . (int)$customer_group_id . "' AND quantity = '1' AND " . $date . " ORDER BY priority ASC, price ASC LIMIT 1");

		return $query->num_rows ? $query->row['price'] : $price;
	}

	// $type: special | discount. Повертає рядок з найбільшим пріоритетом.
	public function getPriceRow($product_id, $type) {
		$table = ($type == 'special') ? 'product_special' : 'product_discount';

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . $table . " WHERE product_id = '" . (int)$product_id . "' ORDER BY priority DESC, " . $table . "_id ASC LIMIT 1");

		return $query->row;
	}

	// Порожнє значення видаляє рядок, а не робить ціну нульовою
	public function setPrice($product_id, $type, $price, $customer_group_id) {
		$table = ($type == 'special') ? 'product_special' : 'product_discount';
		$row = $this->getPriceRow($product_id, $type);

		if ($row) {
			$id = (int)$row[$table . '_id'];

			if ($price === '') {
				$this->db->query("DELETE FROM " . DB_PREFIX . $table . " WHERE " . $table . "_id = '" . $id . "'");
			} else {
				$this->db->query("UPDATE " . DB_PREFIX . $table . " SET price = '" . (float)$price . "' WHERE " . $table . "_id = '" . $id . "'");
			}
		} elseif ($price !== '') {
			$sql = "INSERT INTO " . DB_PREFIX . $table . " SET product_id = '" . (int)$product_id . "', customer_group_id = '" . (int)$customer_group_id . "', priority = '0', price = '" . (float)$price . "', date_start = '0000-00-00', date_end = '0000-00-00'";

			if ($type == 'discount') {
				$sql .= ", quantity = '1'";
			}

			$this->db->query($sql);
		}

		$this->cache->delete('product');
	}

	public function setDiscountsAndSpecials($product_id, $data) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "product_discount WHERE product_id = '" . (int)$product_id . "'");

		if (isset($data['product_discount'])) {
			foreach ($data['product_discount'] as $value) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "product_discount SET product_id = '" . (int)$product_id . "', customer_group_id = '" . (int)$value['customer_group_id'] . "', quantity = '" . (int)$value['quantity'] . "', priority = '" . (int)$value['priority'] . "', price = '" . (float)$value['price'] . "', date_start = '" . $this->db->escape($value['date_start'] ?: '0000-00-00') . "', date_end = '" . $this->db->escape($value['date_end'] ?: '0000-00-00') . "'");
			}
		}

		$this->db->query("DELETE FROM " . DB_PREFIX . "product_special WHERE product_id = '" . (int)$product_id . "'");

		if (isset($data['product_special'])) {
			foreach ($data['product_special'] as $value) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "product_special SET product_id = '" . (int)$product_id . "', customer_group_id = '" . (int)$value['customer_group_id'] . "', priority = '" . (int)$value['priority'] . "', price = '" . (float)$value['price'] . "', date_start = '" . $this->db->escape($value['date_start'] ?: '0000-00-00') . "', date_end = '" . $this->db->escape($value['date_end'] ?: '0000-00-00') . "'");
			}
		}

		$this->cache->delete('product');
	}
}
