<?php
/**
 * Пакетні запити для картки товару (окремо від catalog/product, бо той патчиться OCMOD).
 */
class ModelCatalogProductCard extends Model {
	/**
	 * Додаткові фото для кількох товарів одним запитом: [product_id => [image, ...]]
	 */
	public function getProductImagesBatch(array $product_ids, $limit = 3) {
		$result = array();

		$product_ids = array_values(array_unique(array_map('intval', $product_ids)));

		if (!$product_ids) {
			return $result;
		}

		$query = $this->db->query("SELECT product_id, image FROM " . DB_PREFIX . "product_image WHERE product_id IN (" . implode(',', $product_ids) . ") AND image <> '' ORDER BY sort_order ASC, product_image_id ASC");

		foreach ($query->rows as $row) {
			if (!isset($result[$row['product_id']])) {
				$result[$row['product_id']] = array();
			}

			if (count($result[$row['product_id']]) < $limit) {
				$result[$row['product_id']][] = $row['image'];
			}
		}

		return $result;
	}

	/**
	 * Атрибути для кількох товарів одним запитом: [product_id => [['name' => , 'text' => ], ...]]
	 */
	public function getProductAttributesBatch(array $product_ids, $limit = 6) {
		$result = array();

		$product_ids = array_values(array_unique(array_map('intval', $product_ids)));

		if (!$product_ids) {
			return $result;
		}

		$language_id = (int)$this->config->get('config_language_id');

		$query = $this->db->query("SELECT pa.product_id, ad.name, pa.text FROM " . DB_PREFIX . "product_attribute pa LEFT JOIN " . DB_PREFIX . "attribute a ON (pa.attribute_id = a.attribute_id) LEFT JOIN " . DB_PREFIX . "attribute_description ad ON (a.attribute_id = ad.attribute_id AND ad.language_id = '" . $language_id . "') WHERE pa.product_id IN (" . implode(',', $product_ids) . ") AND pa.language_id = '" . $language_id . "' AND pa.text <> '' ORDER BY a.sort_order, ad.name");

		foreach ($query->rows as $row) {
			if (!isset($result[$row['product_id']])) {
				$result[$row['product_id']] = array();
			}

			if (count($result[$row['product_id']]) < $limit) {
				$result[$row['product_id']][] = array(
					'name' => $row['name'],
					'text' => $row['text']
				);
			}
		}

		return $result;
	}
}
