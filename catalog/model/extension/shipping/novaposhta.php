<?php
class ModelExtensionShippingNovaposhta extends Model {
    private $methods = array('department', 'parcelbox', 'courier');

    public function getQuote($address) {
        $this->load->language('extension/shipping/novaposhta');

        $method_data = array();
        $quote_data = array();

        if (!$this->config->get('shipping_novaposhta_status')) {
            return $method_data;
        }

        $language_id = (int)$this->config->get('config_language_id');
        $subtotal = $this->cart->getSubTotal();

        foreach ($this->methods as $method) {
            $quote = $this->getMethodQuote($method, $address, $subtotal, $language_id);

            if ($quote) {
                $quote_data[$method] = $quote;
            }
        }

        if ($quote_data) {
            $method_data = array(
                'code'       => 'novaposhta',
                'title'      => $this->language->get('text_title'),
                'quote'      => $quote_data,
                'sort_order' => $this->config->get('shipping_novaposhta_sort_order'),
                'error'      => false
            );
        }

        return $method_data;
    }

    private function getMethodQuote($method, $address, $subtotal, $language_id) {
        $prefix = 'shipping_novaposhta_' . $method . '_';

        if (!$this->config->get($prefix . 'status')) {
            return null;
        }

        if (!$this->checkGeoZone($this->config->get($prefix . 'geo_zone_id'), $address)) {
            return null;
        }

        $min_sum = (float)$this->config->get($prefix . 'min_sum');
        $max_sum = (float)$this->config->get($prefix . 'max_sum');

        if (($min_sum && $subtotal < $min_sum) || ($max_sum && $subtotal > $max_sum)) {
            return null;
        }

        $cost = (float)$this->config->get($prefix . 'cost');
        $free_sum = (float)$this->config->get($prefix . 'free_sum');
        $tax_class_id = (int)$this->config->get($prefix . 'tax_class_id');

        $is_free = ($free_sum && $subtotal >= $free_sum);

        if ($is_free) {
            $cost = 0;
            $text = $this->language->get('text_free');
        } elseif ($cost > 0) {
            $text = $this->currency->format($this->tax->calculate($cost, $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency']);
        } else {
            $text = $this->language->get('text_cost');
        }

        $titles = $this->config->get($prefix . 'title');
        $title = (is_array($titles) && !empty($titles[$language_id])) ? $titles[$language_id] : $this->language->get('text_' . $method . '_title');

        return array(
            'code'         => 'novaposhta.' . $method,
            'title'        => $title,
            'cost'         => $cost,
            'tax_class_id' => $tax_class_id,
            'text'         => $text
        );
    }

    private function checkGeoZone($geo_zone_id, $address) {
        if (!$geo_zone_id) {
            return true;
        }

        $query = $this->db->query("SELECT * FROM " . DB_PREFIX . "zone_to_geo_zone WHERE geo_zone_id = '" . (int)$geo_zone_id . "' AND country_id = '" . (int)$address['country_id'] . "' AND (zone_id = '" . (int)$address['zone_id'] . "' OR zone_id = '0')");

        return $query->num_rows > 0;
    }

    /* ---- Довідники (для крону) ---- */

    public function getRegionsTotal() {
        return (int)$this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "novaposhta_regions")->row['total'];
    }

    public function getCitiesTotal() {
        return (int)$this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "novaposhta_cities")->row['total'];
    }

    public function getDepartmentsTotal() {
        return (int)$this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "novaposhta_departments")->row['total'];
    }

    public function truncateRegionsTable() {
        $this->db->query("TRUNCATE TABLE " . DB_PREFIX . "novaposhta_regions");
    }

    public function truncateCitiesTable() {
        $this->db->query("TRUNCATE TABLE " . DB_PREFIX . "novaposhta_cities");
    }

    public function truncateDepartmentsTable() {
        $this->db->query("TRUNCATE TABLE " . DB_PREFIX . "novaposhta_departments");
    }

    public function addRegionsBatch($regions) {
        $inserted = 0;

        foreach ($regions as $region) {
            $this->db->query("INSERT INTO " . DB_PREFIX . "novaposhta_regions SET
                Ref = '" . $this->db->escape($region['Ref']) . "',
                AreasCenter = '" . $this->db->escape(isset($region['AreasCenter']) ? $region['AreasCenter'] : '') . "',
                DescriptionRu = '" . $this->db->escape(isset($region['DescriptionRu']) ? $region['DescriptionRu'] : '') . "',
                Description = '" . $this->db->escape($region['Description']) . "'");
            $inserted++;
        }

        return $inserted;
    }

    public function addCitiesBatch($cities) {
        $fields = array('DescriptionRu', 'Description', 'Ref', 'Delivery1', 'Delivery2', 'Delivery3', 'Delivery4', 'Delivery5', 'Delivery6', 'Delivery7', 'SettlementType', 'IsBranch', 'PreventEntryNewStreetsUser', 'CityID', 'SettlementTypeDescription', 'SettlementTypeDescriptionRu', 'SpecialCashCheck', 'AreaDescription', 'AreaDescriptionRu', 'Area');
        $inserted = 0;

        foreach ($cities as $city) {
            $set = array();

            foreach ($fields as $field) {
                $value = isset($city[$field]) ? $city[$field] : '';

                if (is_array($value)) {
                    $value = json_encode($value);
                }

                $set[] = "`" . $field . "` = '" . $this->db->escape($value) . "'";
            }

            $this->db->query("INSERT INTO " . DB_PREFIX . "novaposhta_cities SET " . implode(', ', $set));
            $inserted++;
        }

        return $inserted;
    }

    public function addDepartmentsBatch($departments) {
        $fields = array(
            'Ref', 'TypeOfWarehouse', 'CityRef', 'SiteKey', 'Description', 'DescriptionRu',
            'ShortAddress', 'ShortAddressRu', 'Phone', 'Number', 'CityDescription', 'CityDescriptionRu',
            'SettlementRef', 'SettlementDescription', 'SettlementAreaDescription', 'SettlementRegionsDescription',
            'SettlementTypeDescription', 'SettlementTypeDescriptionRu', 'Longitude', 'Latitude',
            'PostFinance', 'BicycleParking', 'PaymentAccess', 'POSTerminal', 'InternationalShipping',
            'SelfServiceWorkplacesCount', 'TotalMaxWeightAllowed', 'PlaceMaxWeightAllowed',
            'SendingLimitationsOnDimensions', 'ReceivingLimitationsOnDimensions', 'Reception', 'Delivery',
            'Schedule', 'DistrictCode', 'WarehouseStatus', 'WarehouseStatusDate', 'WarehouseIllusha',
            'CategoryOfWarehouse', 'Direct', 'RegionCity', 'WarehouseForAgent', 'GeneratorEnabled',
            'MaxDeclaredCost', 'WorkInMobileAwis', 'DenyToSelect', 'CanGetMoneyTransfer', 'HasMirror',
            'HasFittingRoom', 'OnlyReceivingParcel', 'PostMachineType', 'PostalCodeUA', 'WarehouseIndex',
            'BeaconCode', 'PostomatFor', 'Location'
        );
        $inserted = 0;

        foreach ($departments as $department) {
            $set = array();

            foreach ($fields as $field) {
                $value = isset($department[$field]) ? $department[$field] : '';

                if (is_array($value)) {
                    $value = json_encode($value);
                }

                $set[] = "`" . $field . "` = '" . $this->db->escape($value) . "'";
            }

            $this->db->query("INSERT INTO " . DB_PREFIX . "novaposhta_departments SET " . implode(', ', $set));
            $inserted++;
        }

        return $inserted;
    }

    /* ---- Трекінг ---- */

    public function getOrdersForTracking() {
        $statuses = $this->config->get('shipping_novaposhta_tracking_statuses');

        if (!is_array($statuses) || !$statuses) {
            return array();
        }

        $statuses = array_filter(array_map('intval', $statuses));

        if (!$statuses) {
            return array();
        }

        $query = $this->db->query("
            SELECT nttn.ttn AS ttn, o.order_status_id AS order_status_id, nttn.order_id AS order_id
            FROM `" . DB_PREFIX . "novaposhta_ttn` nttn
            LEFT JOIN `" . DB_PREFIX . "order` o ON (nttn.order_id = o.order_id)
            WHERE o.order_status_id IN (" . implode(',', $statuses) . ")
            AND o.shipping_code IN ('novaposhta.department', 'novaposhta.parcelbox', 'novaposhta.courier')
            AND nttn.ttn != ''
            AND o.date_added >= NOW() - INTERVAL 50 DAY
        ");

        return $query->rows;
    }

    public function getOrderStatusMap() {
        $status_map = $this->config->get('shipping_novaposhta_status_map');
        $result = array();

        if (!is_array($status_map)) {
            return $result;
        }

        foreach ($status_map as $row) {
            if (empty($row['order_status_id']) || empty($row['statuses']) || !is_array($row['statuses'])) {
                continue;
            }

            foreach ($row['statuses'] as $status_code) {
                $status_code = (int)$status_code;

                if ($status_code && !isset($result[$status_code])) {
                    $result[$status_code] = (int)$row['order_status_id'];
                }
            }
        }

        return $result;
    }

    public function setOrderStatus($order_id, $order_status_id) {
        $this->db->query("UPDATE `" . DB_PREFIX . "order` SET order_status_id = '" . (int)$order_status_id . "', date_modified = NOW() WHERE order_id = '" . (int)$order_id . "'");

        $this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET order_id = '" . (int)$order_id . "', order_status_id = '" . (int)$order_status_id . "', notify = '0', comment = 'Автоматичне оновлення за ТТН', date_added = NOW()");
    }
}
