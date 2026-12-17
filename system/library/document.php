<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Document class
*/
class Document {
	private $title;
	private $robots;
	private $description;
	private $keywords;

	private $links = array();
	private $styles = array();
	private $scripts = array();
	private $og_image;
	private $og_type;
	private $json_ld = array();

	/**
     * 
     *
     * @param	string	$title
     */
	public function setTitle($title) {
		$this->title = $title;
	}

	/**
     * 
	 * 
	 * @return	string
     */
	public function getTitle() {
		return $this->title;
	}
	
	public function setRobots($robots) {
		$this->robots = $robots;
	}
	
	public function getRobots() {
		return $this->robots;
	}

	/**
     * 
     *
     * @param	string	$description
     */
	public function setDescription($description) {
		$this->description = $description;
	}

	/**
     * 
     *
     * @param	string	$description
	 * 
	 * @return	string
     */
	public function getDescription() {
		return $this->description;
	}

	/**
     * 
     *
     * @param	string	$keywords
     */
	public function setKeywords($keywords) {
		$this->keywords = $keywords;
	}

	/**
     *
	 * 
	 * @return	string
     */
	public function getKeywords() {
		return $this->keywords;
	}
	
	/**
     * 
     *
     * @param	string	$href
	 * @param	string	$rel
     */
	public function addLink($href, $rel) {
		$this->links[$href] = array(
			'href' => $href,
			'rel'  => $rel
		);
	}

	/**
     * 
	 * 
	 * @return	array
     */
	public function getLinks() {
		return $this->links;
	}

	/**
     * 
     *
     * @param	string	$href
	 * @param	string	$rel
	 * @param	string	$media
     */
	public function addStyle($href, $rel = 'stylesheet', $media = 'screen', $position = 'header') {
		$this->styles[$position][$href] = array(
			'href'  => $href,
			'rel'   => $rel,
			'media' => $media
		);
	}

	/**
     * 
	 * 
	 * @return	array
     */
	public function getStyles($position = 'header') {
		if (isset($this->styles[$position])) {
			return $this->styles[$position];
		} else {
			return array();
		}
	}

	/**
     * 
     *
     * @param	string	$href
	 * @param	string	$position
     */
	public function addScript($href, $position = 'header') {
		$this->scripts[$position][$href] = $href;
	}

	/**
     * 
     *
     * @param	string	$position
	 * 
	 * @return	array
     */
	public function getScripts($position = 'header') {
		if (isset($this->scripts[$position])) {
			return $this->scripts[$position];
		} else {
			return array();
		}
	}
	
	public function setOgImage($image) {
		$this->og_image = $image;
	}

	public function getOgImage() {
		return $this->og_image;
	}

	public function setOgType($type) {
		$this->og_type = $type;
	}

	public function getOgType() {
		return $this->og_type;
	}

	// Мікророзмітка schema.org, виводиться в <head>
	public function addJsonLd($data) {
		$this->json_ld[] = array_merge(array('@context' => 'https://schema.org'), $data);
	}

	public function getJsonLd() {
		$output = array();

		foreach ($this->json_ld as $data) {
			// JSON_HEX_TAG не дає тексту закрити тег <script>
			$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);

			if ($json) {
				$output[] = $json;
			}
		}

		return $output;
	}

	public function addBreadcrumbsJsonLd($breadcrumbs) {
		$items = array();

		foreach (array_values($breadcrumbs) as $key => $breadcrumb) {
			$name = $this->plainText($breadcrumb['text']);

			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $key + 1,
				// Перша крихта в шаблоні - лише іконка
				'name'     => $name !== '' ? $name : 'Головна',
				'item'     => html_entity_decode($breadcrumb['href'], ENT_QUOTES, 'UTF-8')
			);
		}

		$this->addJsonLd(array('@type' => 'BreadcrumbList', 'itemListElement' => $items));
	}

	// Простий текст без HTML та сутностей
	public function plainText($text) {
		$text = html_entity_decode((string)$text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text);
		$text = preg_replace('#<(br|/p|/div|/li|/tr|/td|/h[1-6])\b[^>]*>#i', ' ', $text);
		$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return trim(preg_replace('/[\s\x{A0}]+/u', ' ', $text));
	}
}