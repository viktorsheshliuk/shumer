<?php
class ModelExtensionModuleNotificationTelegram extends Model {
	// Ліміт Telegram - 4096 символів, залишаємо запас
	const MESSAGE_LIMIT = 4000;

	// Текст має бути вже підготовлений для parse_mode=HTML
	public function sendMessage($message) {
		$token = trim((string)$this->config->get('module_notificationTelegram_boot_token'));
		$chat_ids = array_filter(array_map('trim', (array)$this->config->get('module_notificationTelegram_chat_ids')), 'strlen');

		if (!$token || !$chat_ids) {
			$this->log->write('Telegram: не вказано BOT_TOKEN або Chat ID');

			return;
		}

		$parts = $this->splitMessage($message);

		foreach ($chat_ids as $chat_id) {
			foreach ($parts as $part) {
				// Якщо Telegram недоступний, не затримуємо покупця спробами для інших чатів
				if (!$this->request_send($token, $chat_id, $part)) {
					return;
				}
			}
		}
	}

	// Кількість записів історії замовлення зі статусом (незалежно від мови)
	public function getTotalOrderStatuses($order_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order_history` WHERE order_id = '" . (int)$order_id . "' AND order_status_id > '0'");

		return (int)$query->row['total'];
	}

	// getOrder() ядра не повертає групу покупця
	public function getOrderCustomerGroupId($order_id) {
		$query = $this->db->query("SELECT customer_group_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'");

		return $query->num_rows ? (int)$query->row['customer_group_id'] : 0;
	}

	// false - тільки якщо немає зв'язку з Telegram
	private function request_send($token, $chat_id, $text) {
		$curl = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');

		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_POST, true);
		curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 3);
		curl_setopt($curl, CURLOPT_TIMEOUT, 5);
		curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(array(
			'chat_id'                  => $chat_id,
			'text'                     => $text,
			'parse_mode'               => 'HTML',
			'disable_web_page_preview' => 'true'
		), '', '&'));

		$response = curl_exec($curl);
		$error = curl_error($curl);

		curl_close($curl);

		if ($response === false) {
			$this->log->write('Telegram: помилка з\'єднання: ' . str_replace($token, '***', $error));

			return false;
		}

		$result = json_decode($response, true);

		if (empty($result['ok'])) {
			$this->log->write('Telegram: чат ' . $chat_id . ': ' . (isset($result['description']) ? $result['description'] : 'невідома відповідь'));
		}

		return true;
	}

	// Ділимо по рядках, щоб не розірвати HTML-теги
	private function splitMessage($message) {
		$parts = array();
		$part = '';

		foreach (explode("\n", $message) as $line) {
			// Наддовгий рядок ріжемо як звичайний текст
			if (utf8_strlen($line) > self::MESSAGE_LIMIT) {
				$plain = html_entity_decode(strip_tags($line), ENT_QUOTES, 'UTF-8');
				$line = htmlspecialchars(utf8_substr($plain, 0, self::MESSAGE_LIMIT / 2), ENT_NOQUOTES, 'UTF-8') . '…';
			}

			if ($part !== '' && utf8_strlen($part . "\n" . $line) > self::MESSAGE_LIMIT) {
				$parts[] = $part;
				$part = $line;
			} else {
				$part = $part === '' ? $line : $part . "\n" . $line;
			}
		}

		if (trim($part) !== '') {
			$parts[] = $part;
		}

		return $parts;
	}
}
