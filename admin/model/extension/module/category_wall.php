<?php
class ModelExtensionModuleCategoryWall extends Model {
	// Плоский список усього дерева категорій: батьки перед дітьми, level — глибина вкладеності.
	public function getCategoryTree() {
		$query = $this->db->query("SELECT c.category_id, c.parent_id, c.status, cd.name FROM " . DB_PREFIX . "category c LEFT JOIN " . DB_PREFIX . "category_description cd ON (c.category_id = cd.category_id) WHERE cd.language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY c.sort_order, LCASE(cd.name)");

		$children = array();

		foreach ($query->rows as $row) {
			$children[$row['parent_id']][] = $row;
		}

		$tree = array();

		$this->addBranch($tree, $children, 0, 0);

		return $tree;
	}

	private function addBranch(&$tree, $children, $parent_id, $level) {
		if (!isset($children[$parent_id])) {
			return;
		}

		foreach ($children[$parent_id] as $category) {
			$category['level'] = $level;

			$tree[] = $category;

			$this->addBranch($tree, $children, $category['category_id'], $level + 1);
		}
	}
}
