<?php
class ControllerExtensionFeedGoogleSitemap extends Controller {
	public function index() {
		if ($this->config->get('feed_google_sitemap_status')) {
			$output  = '<?xml version="1.0" encoding="UTF-8"?>';
			$output .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';

			$output .= $this->getUrl($this->url->link('common/home'));

			$this->load->model('catalog/product');
			$this->load->model('tool/image');

			$products = $this->model_catalog_product->getProducts();

			foreach ($products as $product) {
				if ($this->isNoindex($product)) {
					continue;
				}

				$image = '';

				if ($product['image']) {
					$image = $this->model_tool_image->resize($product['image'], $this->config->get('theme_' . $this->config->get('config_theme') . '_image_popup_width'), $this->config->get('theme_' . $this->config->get('config_theme') . '_image_popup_height'));
				}

				$output .= $this->getUrl($this->url->link('product/product', 'product_id=' . $product['product_id']), $product['date_modified'], $image);
			}

			$this->load->model('catalog/category');

			$output .= $this->getCategories(0);

			$this->load->model('catalog/manufacturer');

			$manufacturers = $this->model_catalog_manufacturer->getManufacturers();

			foreach ($manufacturers as $manufacturer) {
				if (!$this->isNoindex($manufacturer)) {
					$output .= $this->getUrl($this->url->link('product/manufacturer/info', 'manufacturer_id=' . $manufacturer['manufacturer_id']));
				}
			}

			$this->load->model('catalog/information');

			$informations = $this->model_catalog_information->getInformations();

			foreach ($informations as $information) {
				if (!$this->isNoindex($information)) {
					$output .= $this->getUrl($this->url->link('information/information', 'information_id=' . $information['information_id']));
				}
			}

			$this->load->model('blog/category');

			$output .= $this->getBlogCategories(0);

			$this->load->model('blog/article');

			$articles = $this->model_blog_article->getArticles();

			foreach ($articles as $article) {
				if ($article && !$this->isNoindex($article)) {
					$output .= $this->getUrl($this->url->link('blog/article', 'article_id=' . $article['article_id']), $article['date_modified']);
				}
			}

			$output .= '</urlset>';

			$this->response->addHeader('Content-Type: application/xml');
			$this->response->setOutput($output);
		}
	}

	protected function getCategories($parent_id) {
		$output = '';

		$results = $this->model_catalog_category->getCategories($parent_id);

		foreach ($results as $result) {
			if (!$this->isNoindex($result)) {
				$output .= $this->getUrl($this->url->link('product/category', 'path=' . $result['category_id']), $result['date_modified']);
			}

			$output .= $this->getCategories($result['category_id']);
		}

		return $output;
	}

	protected function getBlogCategories($parent_id, $path = '') {
		$output = '';

		$results = $this->model_blog_category->getCategories($parent_id);

		foreach ($results as $result) {
			$category_path = ($path ? $path . '_' : '') . $result['blog_category_id'];

			if (!$this->isNoindex($result)) {
				$output .= $this->getUrl($this->url->link('blog/category', 'blog_category_id=' . $category_path), $result['date_modified']);
			}

			$output .= $this->getBlogCategories($result['blog_category_id'], $category_path);
		}

		return $output;
	}

	// The page controllers send "noindex" when the flag is <= 0, so such pages stay out of the sitemap.
	protected function isNoindex($data) {
		return isset($data['noindex']) && $data['noindex'] <= 0;
	}

	// $loc comes from Url::link(), where "&" is already escaped.
	protected function getUrl($loc, $date_modified = '', $image = '') {
		$output = '<url><loc>' . $loc . '</loc>';

		if ((int)$date_modified) {
			$output .= '<lastmod>' . date('Y-m-d\TH:i:sP', strtotime($date_modified)) . '</lastmod>';
		}

		if ($image) {
			$output .= '<image:image><image:loc>' . htmlspecialchars($image, ENT_COMPAT, 'UTF-8', false) . '</image:loc></image:image>';
		}

		$output .= '</url>';

		return $output;
	}
}
