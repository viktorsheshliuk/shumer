<?php
class ModelExtensionModuleSeoTemplates extends Model {
	private function catList(array $category_ids) {
		$ids = array_map('intval', $category_ids);
		return $ids ? implode(',', $ids) : '0';
	}

	public function getTotal(array $category_ids) {
		$query = $this->db->query("SELECT COUNT(DISTINCT product_id) AS total FROM " . DB_PREFIX . "product_to_category WHERE category_id IN (" . $this->catList($category_ids) . ")");

		return (int)$query->row['total'];
	}

	// Пакет товарів з курсором за product_id
	public function getProducts(array $category_ids, $last_id, $limit) {
		$sql = "SELECT p.product_id, p.model, p.sku, p.isbn, p.price, m.name AS manufacturer FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "manufacturer m ON (m.manufacturer_id = p.manufacturer_id) WHERE p.product_id > '" . (int)$last_id . "' AND p.product_id IN (SELECT product_id FROM " . DB_PREFIX . "product_to_category WHERE category_id IN (" . $this->catList($category_ids) . ")) ORDER BY p.product_id ASC LIMIT " . (int)$limit;

		$products = array();

		foreach ($this->db->query($sql)->rows as $row) {
			$products[(int)$row['product_id']] = $row;
		}

		return $products;
	}

	// Описи за мовами + назва першої обраної категорії товару
	public function getDescriptions(array $product_ids, array $category_ids) {
		if (!$product_ids) {
			return array();
		}

		$ids = implode(',', array_map('intval', $product_ids));

		$sql = "SELECT pd.product_id, pd.language_id, pd.name, pd.meta_title, pd.meta_h1, pd.meta_description, pd.meta_keyword, (SELECT cd.name FROM " . DB_PREFIX . "product_to_category p2c JOIN " . DB_PREFIX . "category_description cd ON (cd.category_id = p2c.category_id AND cd.language_id = pd.language_id) WHERE p2c.product_id = pd.product_id AND p2c.category_id IN (" . $this->catList($category_ids) . ") ORDER BY p2c.category_id ASC LIMIT 1) AS category FROM " . DB_PREFIX . "product_description pd WHERE pd.product_id IN (" . $ids . ")";

		return $this->db->query($sql)->rows;
	}

	public function updateDescription($product_id, $language_id, array $fields) {
		$set = array();

		foreach ($fields as $field => $value) {
			$set[] = "`" . $field . "` = '" . $this->db->escape($value) . "'";
		}

		if ($set) {
			$this->db->query("UPDATE " . DB_PREFIX . "product_description SET " . implode(', ', $set) . " WHERE product_id = '" . (int)$product_id . "' AND language_id = '" . (int)$language_id . "'");
		}
	}
}
