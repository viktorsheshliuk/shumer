<?php
/**
 * Storefront pagination: « 1 … 3 4 5 … 9 »
 * Separate from Pagination, which is shared with the admin panel.
 */
class CatalogPagination extends Pagination {
	public $text_prev = '&laquo;';
	public $text_next = '&raquo;';

	public function render() {
		$limit = (int)$this->limit ? (int)$this->limit : 10;
		$num_pages = (int)ceil($this->total / $limit);

		if ($num_pages <= 1) {
			return '';
		}

		$page = max(1, min((int)$this->page, $num_pages));
		$url = str_replace('%7Bpage%7D', '{page}', $this->url);
		$first = str_replace(array('&amp;page={page}', '?page={page}', '&page={page}'), '', $url);

		$link = function ($i) use ($url, $first) {
			return $i === 1 ? $first : str_replace('{page}', $i, $url);
		};

		$pages = array(1, $num_pages);
		for ($i = $page - 1; $i <= $page + 1; $i++) {
			if ($i > 1 && $i < $num_pages) {
				$pages[] = $i;
			}
		}
		$pages = array_unique($pages);
		sort($pages);

		$output = '<ul class="pagination">';

		if ($page > 1) {
			$output .= '<li><a href="' . $link($page - 1) . '" rel="prev">' . $this->text_prev . '</a></li>';
		}

		$prev = 0;
		foreach ($pages as $i) {
			if ($prev && $i - $prev > 1) {
				$output .= '<li class="disabled"><span>&hellip;</span></li>';
			}

			if ($i == $page) {
				$output .= '<li class="active"><span>' . $i . '</span></li>';
			} else {
				$output .= '<li><a href="' . $link($i) . '">' . $i . '</a></li>';
			}

			$prev = $i;
		}

		if ($page < $num_pages) {
			$output .= '<li><a href="' . $link($page + 1) . '" rel="next">' . $this->text_next . '</a></li>';
		}

		return $output . '</ul>';
	}
}
