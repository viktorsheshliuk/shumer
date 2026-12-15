<?php
class ControllerExtensionShippingNovaposhta extends Controller {
    private $error = array();

    private $methods = array('department', 'parcelbox', 'courier');

    public function install() {
        $this->load->model('extension/shipping/novaposhta');
        $this->model_extension_shipping_novaposhta->install();

        // Права на блок ТТН в картці замовлення
        $this->load->model('user/user_group');
        $this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/module/novaposhta_order');
        $this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/module/novaposhta_order');
    }

    public function uninstall() {
        $this->load->model('extension/shipping/novaposhta');
        $this->model_extension_shipping_novaposhta->uninstall();
    }

    public function index() {
        $this->load->language('extension/shipping/novaposhta');

        $this->document->setTitle($this->language->get('heading_title'));

        $this->load->model('setting/setting');
        $this->load->model('extension/shipping/novaposhta');

        if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
            $setting_data = $this->request->post;

            $setting_data['shipping_novaposhta_status_map'] = $this->normalizeStatusMap(isset($this->request->post['shipping_novaposhta_status_map']) ? $this->request->post['shipping_novaposhta_status_map'] : array());

            $tracking_statuses = isset($this->request->post['shipping_novaposhta_tracking_statuses']) ? (array)$this->request->post['shipping_novaposhta_tracking_statuses'] : array();
            $setting_data['shipping_novaposhta_tracking_statuses'] = array_values(array_filter(array_unique(array_map('intval', $tracking_statuses))));

            if (empty($setting_data['shipping_novaposhta_cron_key'])) {
                $setting_data['shipping_novaposhta_cron_key'] = bin2hex(random_bytes(8));
            }

            $this->model_setting_setting->editSetting('shipping_novaposhta', $setting_data);

            $this->session->data['success'] = $this->language->get('text_success');

            $this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=shipping', true));
        }

        $data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
        $data['error_api_key'] = isset($this->error['api_key']) ? $this->error['api_key'] : '';

        $data['breadcrumbs'] = array();
        $data['breadcrumbs'][] = array(
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
        );
        $data['breadcrumbs'][] = array(
            'text' => $this->language->get('text_extension'),
            'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=shipping', true)
        );
        $data['breadcrumbs'][] = array(
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link('extension/shipping/novaposhta', 'user_token=' . $this->session->data['user_token'], true)
        );

        $data['action'] = $this->url->link('extension/shipping/novaposhta', 'user_token=' . $this->session->data['user_token'], true);
        $data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=shipping', true);
        $data['user_token'] = $this->session->data['user_token'];

        // Прості поля: POST має пріоритет над збереженим значенням
        $fields = array(
            'shipping_novaposhta_api_key', 'shipping_novaposhta_status', 'shipping_novaposhta_sort_order',
            'shipping_novaposhta_sender_name', 'shipping_novaposhta_sender_phone',
            'shipping_novaposhta_sender_city_ref', 'shipping_novaposhta_sender_city_name',
            'shipping_novaposhta_sender_warehouse_ref', 'shipping_novaposhta_sender_warehouse_name',
            'shipping_novaposhta_sender_counterparty_ref', 'shipping_novaposhta_sender_contact_ref',
            'shipping_novaposhta_payment_nalogka_code',
            'shipping_novaposhta_tracking_enabled', 'shipping_novaposhta_cron_key'
        );

        foreach ($this->methods as $method) {
            foreach (array('status', 'title', 'cost', 'min_sum', 'max_sum', 'free_sum', 'tax_class_id', 'geo_zone_id') as $suffix) {
                $fields[] = 'shipping_novaposhta_' . $method . '_' . $suffix;
            }
        }

        foreach ($fields as $field) {
            if (isset($this->request->post[$field])) {
                $data[$field] = $this->request->post[$field];
            } else {
                $data[$field] = $this->config->get($field);
            }
        }

        if (!$data['shipping_novaposhta_cron_key']) {
            $data['shipping_novaposhta_cron_key'] = bin2hex(random_bytes(8));
        }

        $data['methods'] = $this->methods;

        $this->load->model('localisation/language');
        $data['languages'] = $this->model_localisation_language->getLanguages();

        $this->load->model('localisation/tax_class');
        $data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

        $this->load->model('localisation/geo_zone');
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

        // Способи оплати (для вибору «накладений платіж»)
        $this->load->model('setting/extension');
        $data['payment_methods'] = array();

        foreach ($this->model_setting_extension->getInstalled('payment') as $code) {
            if ($this->config->get('payment_' . $code . '_status')) {
                $this->load->language('extension/payment/' . $code);
                $data['payment_methods'][$code] = $this->language->get('heading_title');
            }
        }

        $this->load->language('extension/shipping/novaposhta');

        $data['regions_total'] = $this->model_extension_shipping_novaposhta->getRegionsTotal();
        $data['cities_total'] = $this->model_extension_shipping_novaposhta->getCitiesTotal();
        $data['departments_total'] = $this->model_extension_shipping_novaposhta->getDepartmentsTotal();

        // Відстеження статусів
        $data['novaposhta_statuses'] = $this->model_extension_shipping_novaposhta->getNovaposhtaStatuses();

        if (isset($this->request->post['shipping_novaposhta_tracking_statuses'])) {
            $data['shipping_novaposhta_tracking_statuses'] = array_map('intval', (array)$this->request->post['shipping_novaposhta_tracking_statuses']);
        } else {
            $tracking_statuses = $this->config->get('shipping_novaposhta_tracking_statuses');
            $data['shipping_novaposhta_tracking_statuses'] = is_array($tracking_statuses) ? array_map('intval', $tracking_statuses) : array();
        }

        if (isset($this->request->post['shipping_novaposhta_status_map'])) {
            $data['shipping_novaposhta_status_map'] = $this->normalizeStatusMap($this->request->post['shipping_novaposhta_status_map']);
        } else {
            $data['shipping_novaposhta_status_map'] = $this->normalizeStatusMap($this->config->get('shipping_novaposhta_status_map'));
        }

        $key = urlencode($data['shipping_novaposhta_cron_key']);
        $data['cron_urls'] = array(
            'regions'     => HTTP_CATALOG . 'index.php?route=api/novaposhta/updateRegions&api_key=' . $key,
            'cities'      => HTTP_CATALOG . 'index.php?route=api/novaposhta/updateCities&api_key=' . $key,
            'departments' => HTTP_CATALOG . 'index.php?route=api/novaposhta/updateDepartments&api_key=' . $key,
            'tracking'    => HTTP_CATALOG . 'index.php?route=api/novaposhta/tracking&api_key=' . $key
        );

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/shipping/novaposhta', $data));
    }

    protected function validate() {
        if (!$this->user->hasPermission('modify', 'extension/shipping/novaposhta')) {
            $this->error['warning'] = $this->language->get('error_permission');
        }

        if (empty($this->request->post['shipping_novaposhta_api_key'])) {
            $this->error['api_key'] = $this->language->get('error_api_key');
        }

        if ($this->error && !isset($this->error['warning'])) {
            $this->error['warning'] = $this->language->get('error_warning');
        }

        return !$this->error;
    }

    /* ---- AJAX: пошук міста / відділень для відправника ---- */

    public function searchSenderCities() {
        $json = array();

        if (isset($this->request->get['search']) && $this->user->hasPermission('access', 'extension/shipping/novaposhta')) {
            $this->load->model('extension/shipping/novaposhta');

            foreach ($this->model_extension_shipping_novaposhta->searchCities(trim($this->request->get['search'])) as $city) {
                $json[] = array(
                    'name' => $city['description'] . ($city['area'] ? ' (' . $city['area'] . ' обл.)' : ''),
                    'ref'  => $city['ref']
                );
            }
        }

        $this->jsonOutput($json);
    }

    public function getSenderWarehouses() {
        $json = array();

        if (isset($this->request->get['city_ref']) && $this->user->hasPermission('access', 'extension/shipping/novaposhta')) {
            $this->load->model('extension/shipping/novaposhta');

            foreach ($this->model_extension_shipping_novaposhta->getWarehousesByCityRef($this->request->get['city_ref']) as $warehouse) {
                $json[] = array('name' => $warehouse['description'], 'ref' => $warehouse['ref']);
            }
        }

        $this->jsonOutput($json);
    }

    /* ---- AJAX: оновлення довідників (кнопки) ---- */

    public function updateDepartments() {
        $this->updateDirectory('Departments');
    }

    public function updateCities() {
        $this->updateDirectory('Cities');
    }

    public function updateRegions() {
        $this->updateDirectory('Regions');
    }

    private function updateDirectory($name) {
        $json = array('old_total' => 0, 'new_total' => 0);

        if (!$this->user->hasPermission('modify', 'extension/shipping/novaposhta')) {
            $json['error'] = 'Permission denied';
            $this->jsonOutput($json);

            return;
        }

        @set_time_limit(0);

        $this->load->model('extension/shipping/novaposhta');
        $this->load->library('novaposhta');

        $model = $this->model_extension_shipping_novaposhta;

        try {
            $json['old_total'] = $model->{'get' . $name . 'Total'}();

            $total_processed = 0;
            $first_batch_loaded = false;

            // Таблицю очищаємо тільки після отримання першої порції даних з API
            $callback = function ($chunk) use (&$total_processed, &$first_batch_loaded, $model, $name) {
                if (!$first_batch_loaded) {
                    $model->{'truncate' . $name . 'Table'}();
                    $first_batch_loaded = true;
                }

                $processed = $model->{'add' . $name . 'Batch'}($chunk);
                $total_processed += $processed;

                return $processed;
            };

            $this->novaposhta->{'get' . $name . 'Chunked'}($callback);

            if ($total_processed === 0) {
                throw new Exception('Не вдалося отримати дані з API (перевірте API-ключ та лог помилок)');
            }

            $json['new_total'] = $total_processed;
        } catch (Exception $e) {
            $json['error'] = $e->getMessage();
        }

        $this->jsonOutput($json);
    }

    /**
     * Ручний запуск оновлення статусів замовлень (кнопка «Оновити статуси зараз»)
     */
    public function runTracking() {
        $this->load->language('extension/shipping/novaposhta');
        $this->load->model('extension/shipping/novaposhta');
        $this->load->library('novaposhta');

        $json = array('processed' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array());

        try {
            if (!$this->user->hasPermission('modify', 'extension/shipping/novaposhta')) {
                throw new Exception($this->language->get('error_permission'));
            }

            if (!$this->config->get('shipping_novaposhta_tracking_enabled')) {
                throw new Exception($this->language->get('error_np_tracking_disabled'));
            }

            $orders = $this->model_extension_shipping_novaposhta->getOrdersForTracking();

            if (!$orders) {
                throw new Exception($this->language->get('error_np_no_orders'));
            }

            $json = $this->novaposhta->syncOrderStatuses($orders, $this->model_extension_shipping_novaposhta->getOrderStatusMap(), function ($order_id, $order_status_id) {
                $this->model_extension_shipping_novaposhta->setOrderStatus($order_id, $order_status_id);
            });
        } catch (Exception $e) {
            $json['errors'][] = $e->getMessage();
        }

        $this->jsonOutput($json);
    }

    protected function normalizeStatusMap($status_map) {
        $result = array();

        if (!is_array($status_map)) {
            return $result;
        }

        $used_codes = array();

        foreach ($status_map as $row) {
            if (!is_array($row) || empty($row['order_status_id'])) {
                continue;
            }

            $statuses = array();

            if (isset($row['statuses']) && is_array($row['statuses'])) {
                foreach ($row['statuses'] as $status_code) {
                    $status_code = (int)$status_code;

                    if ($status_code && !isset($used_codes[$status_code])) {
                        $used_codes[$status_code] = true;
                        $statuses[] = $status_code;
                    }
                }
            }

            if ($statuses) {
                $result[] = array(
                    'statuses'        => $statuses,
                    'order_status_id' => (int)$row['order_status_id']
                );
            }
        }

        return $result;
    }

    private function jsonOutput($json) {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
    }
}
