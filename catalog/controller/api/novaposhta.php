<?php
// Крон-ендпоїнти: оновлення довідників Нової Пошти (області, міста, відділення) та трекінг ТТН.
// Виклик: index.php?route=api/novaposhta/updateCities&api_key=КЛЮЧ
class ControllerApiNovaposhta extends Controller {
    private function validateApiKey() {
        $cron_key = (string)$this->config->get('shipping_novaposhta_cron_key');
        $api_key = isset($this->request->get['api_key']) ? (string)$this->request->get['api_key'] : '';

        if ($cron_key === '' || !hash_equals($cron_key, $api_key)) {
            $this->output(array('error' => 'Invalid API key'));

            return false;
        }

        return true;
    }

    private function output($json) {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
    }

    public function updateRegions() {
        $this->updateDirectory('Regions');
    }

    public function updateCities() {
        $this->updateDirectory('Cities');
    }

    public function updateDepartments() {
        $this->updateDirectory('Departments');
    }

    private function updateDirectory($name) {
        if (!$this->validateApiKey()) {
            return;
        }

        @set_time_limit(0);

        $this->load->model('extension/shipping/novaposhta');
        $this->load->library('novaposhta');

        $model = $this->model_extension_shipping_novaposhta;
        $json = array('old_total' => 0, 'new_total' => 0);

        try {
            $json['old_total'] = $model->{'get' . $name . 'Total'}();

            $total_processed = 0;
            $first_batch_loaded = false;

            // Таблицю очищаємо лише після отримання першої порції даних з API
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
                throw new Exception('Failed to retrieve ' . strtolower($name) . ' from API - no data received');
            }

            $json['new_total'] = $total_processed;
        } catch (Exception $e) {
            $json['error'] = $e->getMessage();
        }

        $this->output($json);
    }

    public function tracking() {
        if (!$this->validateApiKey()) {
            return;
        }

        $this->load->model('extension/shipping/novaposhta');
        $this->load->library('novaposhta');

        $json = array('processed' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array());

        try {
            if (!$this->config->get('shipping_novaposhta_tracking_enabled')) {
                throw new Exception('Tracking is disabled');
            }

            $orders = $this->model_extension_shipping_novaposhta->getOrdersForTracking();

            if (!$orders) {
                throw new Exception('No orders for tracking');
            }

            $status_map = $this->model_extension_shipping_novaposhta->getOrderStatusMap();

            $json = $this->novaposhta->syncOrderStatuses($orders, $status_map, function ($order_id, $order_status_id) {
                $this->model_extension_shipping_novaposhta->setOrderStatus($order_id, $order_status_id);
            });
        } catch (Exception $e) {
            $json['errors'][] = $e->getMessage();
        }

        $this->output($json);
    }
}
