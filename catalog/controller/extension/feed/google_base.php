<?php
/**
 * Фід товарів для Google Merchant Center (RSS 2.0).
 * Специфікація: https://support.google.com/merchants/answer/7052112
 */
class ControllerExtensionFeedGoogleBase extends Controller {
	public function index() {
		if (!$this->config->get('feed_google_base_status')) {
			return;
		}

		$this->load->model('extension/feed/google_base');
		$this->load->model('catalog/category');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		// Відповідність категорій магазину категоріям Google (необов'язкова)
		$google_categories = array();

		foreach ($this->model_extension_feed_google_base->getCategories() as $result) {
			$google_categories[$result['category_id']] = $result['google_base_category_id'];
		}

		$output  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$output .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n";
		$output .= '<channel>' . "\n";
		$output .= $this->tag('title', $this->clean($this->config->get('config_name')));
		$output .= $this->tag('link', $this->config->get('config_url'));
		$output .= $this->tag('description', $this->clean($this->config->get('config_meta_description')));

		foreach ($this->model_catalog_product->getProducts() as $product) {
			// Google не приймає товари без фото або ціни
			if (!$product || (float)$product['price'] <= 0) {
				continue;
			}

			$image = $this->getImage($product['image']);

			if (!$image) {
				continue;
			}

			$output .= $this->getItem($product, $image, $google_categories);
		}

		$output .= '</channel>' . "\n";
		$output .= '</rss>';

		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->setOutput($output);
	}

	private function getItem($product, $image, $google_categories) {
		$title = $this->clean($product['name']);
		$description = $this->clean($product['description']);

		$output  = '<item>' . "\n";
		$output .= $this->tag('g:id', $product['product_id']);
		$output .= $this->tag('g:title', utf8_substr($title, 0, 150));
		$output .= $this->tag('g:description', utf8_substr($description !== '' ? $description : $title, 0, 5000));
		// url->link() повертає адресу з &amp;, tag() екранує її повторно
		$output .= $this->tag('g:link', html_entity_decode($this->url->link('product/product', 'product_id=' . $product['product_id']), ENT_QUOTES, 'UTF-8'));
		$output .= $this->tag('g:image_link', $image);

		$count = 0;

		foreach ($this->model_catalog_product->getProductImages($product['product_id']) as $result) {
			$additional = $this->getImage($result['image']);

			if ($additional && $additional != $image) {
				$output .= $this->tag('g:additional_image_link', $additional);

				if (++$count == 10) {
					break;
				}
			}
		}

		$output .= $this->tag('g:availability', $product['quantity'] > 0 ? 'in_stock' : 'out_of_stock');
		$output .= $this->tag('g:condition', 'new');
		$output .= $this->tag('g:price', $this->getPrice($product['price'], $product['tax_class_id']));

		if ((float)$product['special'] > 0 && (float)$product['special'] < (float)$product['price']) {
			$output .= $this->tag('g:sale_price', $this->getPrice($product['special'], $product['tax_class_id']));
			$output .= $this->getSaleDates($product['product_id']);
		}

		$output .= $this->getIdentifiers($product);
		$output .= $this->getCategoryTags($product['product_id'], $google_categories);
		$output .= $this->getShippingWeight($product);
		$output .= $this->getDetails($product['product_id']);
		$output .= '</item>' . "\n";

		return $output;
	}

	private function getImage($filename) {
		if (!$filename) {
			return '';
		}

		$url = $this->model_tool_image->resize($filename, 800, 800);

		return $url ? str_replace(' ', '%20', $url) : '';
	}

	private function getPrice($price, $tax_class_id) {
		$currency = $this->config->get('config_currency');

		$value = $this->currency->format($this->tax->calculate($price, $tax_class_id, $this->config->get('config_tax')), $currency, '', false);

		return number_format($value, 2, '.', '') . ' ' . $currency;
	}

	private function getSaleDates($product_id) {
		$special = $this->model_extension_feed_google_base->getSpecialDates($product_id);

		// Google вимагає обидві межі періоду
		if (!$special || $special['date_start'] == '0000-00-00' || $special['date_end'] == '0000-00-00') {
			return '';
		}

		$start = date('Y-m-d\TH:iO', strtotime($special['date_start']));
		$end = date('Y-m-d\TH:iO', strtotime($special['date_end']));

		return $this->tag('g:sale_price_effective_date', $start . '/' . $end);
	}

	private function getIdentifiers($product) {
		$output = '';

		$brand = $this->clean($product['manufacturer']);
		$mpn = $this->clean($product['mpn']);
		$gtin = '';

		foreach (array('ean', 'upc', 'isbn') as $field) {
			$value = preg_replace('/[\s-]+/', '', (string)$product[$field]);

			if (preg_match('/^(\d{8}|\d{12,14})$/', $value)) {
				$gtin = $value;

				break;
			}
		}

		if ($brand !== '') {
			$output .= $this->tag('g:brand', utf8_substr($brand, 0, 70));
		}

		if ($gtin !== '') {
			$output .= $this->tag('g:gtin', $gtin);
		}

		if ($mpn !== '') {
			$output .= $this->tag('g:mpn', utf8_substr($mpn, 0, 70));
		}

		if ($gtin === '' && ($brand === '' || $mpn === '')) {
			$output .= $this->tag('g:identifier_exists', 'no');
		}

		return $output;
	}

	private function getCategoryTags($product_id, $google_categories) {
		$output = '';
		$google_category = '';
		$count = 0;

		foreach ($this->model_catalog_product->getCategories($product_id) as $category) {
			$names = array();
			$mapped = '';
			$category_id = $category['category_id'];
			$visited = array();

			// Від категорії товару вгору до кореневої
			while ($category_id && !isset($visited[$category_id])) {
				$visited[$category_id] = true;

				$category_info = $this->model_catalog_category->getCategory($category_id);

				if (!$category_info) {
					break;
				}

				array_unshift($names, $this->clean($category_info['name']));

				if (!$mapped && isset($google_categories[$category_id])) {
					$mapped = $google_categories[$category_id];
				}

				$category_id = $category_info['parent_id'];
			}

			if (!$google_category) {
				$google_category = $mapped;
			}

			if ($names && $count < 5) {
				$output .= $this->tag('g:product_type', utf8_substr(implode(' > ', $names), 0, 750));
				$count++;
			}
		}

		if ($google_category) {
			$output .= $this->tag('g:google_product_category', $google_category);
		}

		return $output;
	}

	private function getShippingWeight($product) {
		if ((float)$product['weight'] <= 0) {
			return '';
		}

		$units = array(
			'кг' => 'kg',
			'kg' => 'kg',
			'г'  => 'g',
			'g'  => 'g',
			'lb' => 'lb',
			'oz' => 'oz'
		);

		$unit = $this->weight->getUnit($product['weight_class_id']);

		if (!isset($units[$unit])) {
			return '';
		}

		return $this->tag('g:shipping_weight', round($product['weight'], 3) . ' ' . $units[$unit]);
	}

	private function getDetails($product_id) {
		$output = '';
		$count = 0;

		foreach ($this->model_catalog_product->getProductAttributes($product_id) as $group) {
			foreach ($group['attribute'] as $attribute) {
				$name = $this->clean($attribute['name']);
				$value = $this->clean($attribute['text']);

				if ($name === '' || $value === '' || $count == 100) {
					continue;
				}

				$output .= '<g:product_detail>' . "\n";
				$output .= $this->tag('g:section_name', utf8_substr($this->clean($group['name']), 0, 140));
				$output .= $this->tag('g:attribute_name', utf8_substr($name, 0, 140));
				$output .= $this->tag('g:attribute_value', utf8_substr($value, 0, 1000));
				$output .= '</g:product_detail>' . "\n";

				$count++;
			}
		}

		return $output;
	}

	// Простий текст без HTML, сутностей та недопустимих в XML символів
	private function clean($text) {
		$text = html_entity_decode((string)$text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text);
		$text = preg_replace('#<(br|/p|/div|/li|/tr|/td|/h[1-6])\b[^>]*>#i', ' ', $text);
		$text = strip_tags($text);
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

		return trim(preg_replace('/[\s\x{A0}]+/u', ' ', $text));
	}

	private function tag($name, $value) {
		return '<' . $name . '>' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '</' . $name . '>' . "\n";
	}
}
