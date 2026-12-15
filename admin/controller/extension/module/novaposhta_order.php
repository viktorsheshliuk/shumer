<?php
// Блок «ТТН Нової Пошти» у картці замовлення (підключається з sale/order.info)
class ControllerExtensionModuleNovaposhtaOrder extends Controller {
    public function index() {
        $order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;

        if (!$order_id) {
            return '';
        }

        $this->load->model('sale/order');
        $this->load->model('extension/shipping/novaposhta');

        $order_info = $this->model_sale_order->getOrder($order_id);

        if (!$order_info) {
            return '';
        }

        $data = array();
        $data['order_id'] = $order_id;
        $data['user_token'] = $this->session->data['user_token'];

        // Місто та відділення, які клієнт вибрав на чекауті
        $data['novaposhta_cn_ref'] = '';
        $data['city_ref'] = '';
        $data['city_name'] = '';
        $data['warehouse_name'] = '';

        $cn_ref = isset($order_info['novaposhta_cn_ref']) ? $order_info['novaposhta_cn_ref'] : '';
        $city_ref = isset($order_info['novaposhta_city_ref']) ? $order_info['novaposhta_city_ref'] : '';

        if ($cn_ref) {
            $warehouse = $this->model_extension_shipping_novaposhta->getWarehouseByRef($cn_ref);

            if ($warehouse) {
                $data['novaposhta_cn_ref'] = $cn_ref;
                $data['warehouse_name'] = $warehouse['Description'];
                $city_ref = $warehouse['CityRef'];
            }
        }

        if ($city_ref) {
            $city = $this->model_extension_shipping_novaposhta->getCityByRef($city_ref);

            if ($city) {
                $data['city_ref'] = $city['ref'];
                $data['city_name'] = $city['description'];
            }
        }

        $data['courier'] = (isset($order_info['shipping_code']) && $order_info['shipping_code'] == 'novaposhta.courier');
        $data['shipping_address'] = html_entity_decode(trim($order_info['shipping_address_1'] . ' ' . $order_info['shipping_address_2']), ENT_QUOTES, 'UTF-8');

        $data['customer_name'] = html_entity_decode(trim($order_info['lastname'] . ' ' . $order_info['firstname']), ENT_QUOTES, 'UTF-8');
        $data['customer_phone'] = html_entity_decode($order_info['telephone'], ENT_QUOTES, 'UTF-8');

        $data['ttns'] = $this->model_extension_shipping_novaposhta->getTtns($order_id);

        $data['cost'] = (float)$order_info['total'];
        $data['seats_amount'] = 1;

        // Накладений платіж — якщо замовлення оплачується обраним у налаштуваннях способом
        $nalogka_code = $this->config->get('shipping_novaposhta_payment_nalogka_code');
        $data['cash_on_delivery'] = ($nalogka_code && $order_info['payment_code'] == $nalogka_code) ? (float)$order_info['total'] : '';

        // Тип доставки за замовчуванням залежно від способу доставки замовлення
        $data['service_type'] = $data['courier'] ? 'WarehouseDoors' : 'WarehouseWarehouse';

        return $this->load->view('extension/module/novaposhta_order', $data);
    }

    public function searchCities() {
        $json = array();

        if ($this->hasAccess() && isset($this->request->get['search'])) {
            $this->load->model('extension/shipping/novaposhta');

            foreach ($this->model_extension_shipping_novaposhta->searchCities(trim($this->request->get['search'])) as $city) {
                $json[] = array(
                    'name' => $city['description'] . ($city['area'] ? ' (' . $city['area'] . ' обл.)' : ''),
                    'city' => $city['description'],
                    'ref'  => $city['ref']
                );
            }
        }

        $this->jsonOutput($json);
    }

    public function searchWarehouses() {
        $json = array();

        if ($this->hasAccess() && isset($this->request->get['city_ref'])) {
            $this->load->model('extension/shipping/novaposhta');

            $search = isset($this->request->get['search']) ? trim($this->request->get['search']) : '';

            foreach ($this->model_extension_shipping_novaposhta->getWarehousesByCityRef($this->request->get['city_ref'], $search, 50) as $warehouse) {
                $json[] = array('name' => $warehouse['description'], 'ref' => $warehouse['ref']);
            }
        }

        $this->jsonOutput($json);
    }

    public function createTtn() {
        $json = array();

        if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->hasAccess(true)) {
            $this->load->model('extension/shipping/novaposhta');

            // OpenCart кодує POST у HTML-сутності (&quot;) — для API НП і БД потрібен чистий текст
            $post = array_map(function ($v) {
                return is_string($v) ? html_entity_decode($v, ENT_QUOTES, 'UTF-8') : $v;
            }, $this->request->post);
            $order_id = (int)$post['order_id'];

            try {
                require_once DIR_SYSTEM . 'library/novaposhta_sdk/autoload.php';

                $api_key = $this->config->get('shipping_novaposhta_api_key');

                if (empty($api_key)) {
                    throw new Exception('API-ключ Нової Пошти не налаштований');
                }

                $sender_city_ref = $this->config->get('shipping_novaposhta_sender_city_ref');
                $sender_warehouse_ref = $this->config->get('shipping_novaposhta_sender_warehouse_ref');
                $sender_phone = preg_replace('/[^0-9]/', '', (string)$this->config->get('shipping_novaposhta_sender_phone'));
                $sender_counterparty_ref = $this->config->get('shipping_novaposhta_sender_counterparty_ref');
                $sender_contact_ref = $this->config->get('shipping_novaposhta_sender_contact_ref');

                if (!$sender_city_ref || !$sender_warehouse_ref || !$sender_phone || !$sender_counterparty_ref) {
                    throw new Exception('Заповніть дані відправника в налаштуваннях доставки «Нова Пошта» (місто, відділення, телефон, Ref контрагента)');
                }

                $sdk = new \AUnhurian\NovaPoshta\SDK\NovaPoshtaSDK($api_key);

                // Контактна особа відправника: з налаштувань або перша у контрагента
                if (!$sender_contact_ref) {
                    $sender_contacts = $sdk->counterparty()->getCounterpartyContactPersons($sender_counterparty_ref, 'Sender');

                    if (isset($sender_contacts[0]['Ref'])) {
                        $sender_contact_ref = $sender_contacts[0]['Ref'];
                    } else {
                        throw new Exception('Не вдалося визначити контактну особу відправника — вкажіть її Ref в налаштуваннях');
                    }
                }

                // Одержувач
                $recipient_name = trim(preg_replace('/\s+/', ' ', $post['recipient_name']));
                $recipient_phone = preg_replace('/[^0-9]/', '', $post['recipient_phone']);

                if ($recipient_name === '') {
                    throw new Exception('Не вказано одержувача');
                }

                $name_parts = explode(' ', $recipient_name);
                $last_name = $name_parts[0];
                $first_name = isset($name_parts[1]) ? $name_parts[1] : $name_parts[0];
                $middle_name = isset($name_parts[2]) ? $name_parts[2] : '';

                $recipient_result = $sdk->counterparty()->save('PrivatePerson', $first_name, $last_name, $middle_name, $recipient_phone);

                $recipient_ref = null;
                $recipient_contact_ref = null;

                $recipient_row = isset($recipient_result[0]) ? $recipient_result[0] : (isset($recipient_result['data'][0]) ? $recipient_result['data'][0] : null);

                if ($recipient_row && isset($recipient_row['Ref'])) {
                    $recipient_ref = $recipient_row['Ref'];

                    if (isset($recipient_row['ContactPerson']['data'][0]['Ref'])) {
                        $recipient_contact_ref = $recipient_row['ContactPerson']['data'][0]['Ref'];
                    }
                }

                if (!$recipient_ref || !$recipient_contact_ref) {
                    throw new Exception('Не вдалося створити одержувача в Новій Пошті');
                }

                $service_type = $post['service_type'];
                $to_doors = in_array($service_type, array('WarehouseDoors', 'DoorsDoors'));
                $cost = (isset($post['cost']) && $post['cost'] !== '') ? (float)$post['cost'] : 0;
                $cash_on_delivery = isset($post['cash_on_delivery']) ? (float)$post['cash_on_delivery'] : 0;
                $weight = (float)str_replace(',', '.', $post['weight']);
                $seats = max(1, (int)$post['seats_amount']);

                $length = !empty($post['length']) ? $post['length'] : '20';
                $width = !empty($post['width']) ? $post['width'] : '20';
                $height = !empty($post['height']) ? $post['height'] : '20';
                $volume_general = number_format(((float)$length * (float)$width * (float)$height) / 1000000, 4, '.', '');

                if ((float)$volume_general < 0.0004) {
                    $volume_general = '0.0004';
                }

                $ttn_data = array(
                    'Sender'          => $sender_counterparty_ref,
                    'CitySender'      => $sender_city_ref,
                    'SenderAddress'   => $sender_warehouse_ref,
                    'ContactSender'   => $sender_contact_ref,
                    'SendersPhone'    => $sender_phone,
                    'Recipient'       => $recipient_ref,
                    'CityRecipient'   => $post['city_ref'],
                    'ContactRecipient' => $recipient_contact_ref,
                    'RecipientsPhone' => $recipient_phone,
                    'CargoType'       => 'Cargo',
                    'Weight'          => $weight,
                    'SeatsAmount'     => $seats,
                    'Cost'            => $cost,
                    'Description'     => $post['description'],
                    'ServiceType'     => $service_type,
                    'PayerType'       => $post['payer_type'],
                    'PaymentMethod'   => 'Cash',
                    'OptionsSeat'     => array(array(
                        'volumetricVolume' => $volume_general,
                        'volumetricWidth'  => $width,
                        'volumetricHeight' => $height,
                        'volumetricLength' => $length,
                        'weight'           => $weight
                    )),
                    'DateTime'        => date('d.m.Y', time() + 3600)
                );

                if ($to_doors) {
                    // Адресна доставка: адреса за назвами (вулиця/будинок/квартира)
                    if (empty($post['street']) || empty($post['house'])) {
                        throw new Exception('Для адресної доставки вкажіть вулицю та будинок');
                    }

                    $ttn_data['RecipientCityName'] = $post['city_name'];
                    $ttn_data['RecipientAddressName'] = $post['street'];
                    $ttn_data['RecipientHouse'] = $post['house'];
                    $ttn_data['RecipientFlat'] = isset($post['flat']) ? $post['flat'] : '';
                } else {
                    $ttn_data['RecipientAddress'] = $post['warehouse_ref'];
                }

                if ($cash_on_delivery > 0) {
                    $ttn_data['AfterpaymentOnGoodsCost'] = (string)$cash_on_delivery;
                }

                $response = $sdk->document()->save($ttn_data);

                if (isset($response[0]['IntDocNumber'])) {
                    $this->model_extension_shipping_novaposhta->addTtn($order_id, array(
                        'ref'            => $response[0]['Ref'],
                        'ttn'            => $response[0]['IntDocNumber'],
                        'city_ref'       => $post['city_ref'],
                        'city_name'      => $post['city_name'],
                        'warehouse_ref'  => $to_doors ? '' : $post['warehouse_ref'],
                        'warehouse_name' => $to_doors ? trim($post['street'] . ' ' . $post['house'] . (!empty($post['flat']) ? ', кв. ' . $post['flat'] : '')) : $post['warehouse_name'],
                        'service_type'   => $service_type,
                        'payer_type'     => $post['payer_type'],
                        'payment_method' => 'Cash',
                        'cargo_type'     => 'Cargo',
                        'volume_general' => $volume_general,
                        'weight'         => $weight,
                        'cost'           => $cost,
                        'seats_amount'   => $seats,
                        'description'    => $post['description'],
                        'recipient_name' => $recipient_name,
                        'recipient_phone' => $post['recipient_phone']
                    ));

                    $json['success'] = 'ТТН створено: ' . $response[0]['IntDocNumber'];
                } else {
                    $json['error'] = 'Помилка створення ТТН' . (isset($response['errors']) ? ': ' . implode(', ', (array)$response['errors']) : '');
                    $json['debug'] = $response;
                }
            } catch (Exception $e) {
                $json['error'] = $e->getMessage();
            }
        } elseif (!$json) {
            $json['error'] = 'Недостатньо прав';
        }

        $this->jsonOutput($json);
    }

    public function deleteTtn() {
        $json = array();

        if (isset($this->request->post['ttn_id']) && $this->hasAccess(true)) {
            $this->load->model('extension/shipping/novaposhta');

            $ttn = $this->model_extension_shipping_novaposhta->getTtn((int)$this->request->post['ttn_id']);

            if ($ttn) {
                // Видаляємо в Новій Пошті; локально — лише якщо вдалося (або накладної там вже немає)
                $removed_remote = true;

                if ($ttn['ref']) {
                    try {
                        require_once DIR_SYSTEM . 'library/novaposhta_sdk/autoload.php';

                        $sdk = new \AUnhurian\NovaPoshta\SDK\NovaPoshtaSDK($this->config->get('shipping_novaposhta_api_key'));
                        $response = $sdk->document()->delete($ttn['ref']);

                        if (!isset($response[0]['Ref'])) {
                            $removed_remote = false;
                            $json['error'] = 'Нова Пошта не підтвердила видалення ТТН';
                        }
                    } catch (Exception $e) {
                        $removed_remote = false;
                        $json['error'] = $e->getMessage();
                    }
                }

                if ($removed_remote) {
                    $this->model_extension_shipping_novaposhta->deleteTtn($ttn['ttn_id']);
                    $json['success'] = 'ТТН видалено';
                }
            }
        } else {
            $json['error'] = 'Недостатньо прав';
        }

        $this->jsonOutput($json);
    }

    private function hasAccess($modify = false) {
        return $this->user->hasPermission($modify ? 'modify' : 'access', 'extension/module/novaposhta_order');
    }

    private function jsonOutput($json) {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
    }
}
