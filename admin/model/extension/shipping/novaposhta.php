<?php
class ModelExtensionShippingNovaposhta extends Model {
    public function install() {
        $this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "novaposhta_ttn` (
            `ttn_id` INT(11) NOT NULL AUTO_INCREMENT,
            `order_id` INT(11) NOT NULL,
            `ref` VARCHAR(255) NOT NULL,
            `ttn` VARCHAR(255) NOT NULL,
            `city_ref` VARCHAR(255) NOT NULL,
            `city_name` VARCHAR(255) NOT NULL,
            `warehouse_ref` VARCHAR(255) NOT NULL,
            `warehouse_name` VARCHAR(255) NOT NULL,
            `service_type` VARCHAR(50) DEFAULT 'WarehouseWarehouse',
            `payer_type` VARCHAR(50) DEFAULT 'Recipient',
            `payment_method` VARCHAR(50) DEFAULT 'Cash',
            `cargo_type` VARCHAR(50) DEFAULT 'Cargo',
            `volume_general` VARCHAR(20) DEFAULT '0.01',
            `weight` VARCHAR(20) DEFAULT '1',
            `cost` DECIMAL(15,2) DEFAULT '0.00',
            `seats_amount` INT(5) DEFAULT '1',
            `description` TEXT,
            `recipient_name` VARCHAR(255),
            `recipient_phone` VARCHAR(50),
            `date_added` DATETIME NOT NULL,
            `date_modified` DATETIME DEFAULT NULL,
            PRIMARY KEY (`ttn_id`),
            KEY `order_id` (`order_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8;");

        $columns = array();
        foreach ($this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "order`")->rows as $row) {
            $columns[] = $row['Field'];
        }

        foreach (array('novaposhta_city_ref', 'novaposhta_cn_ref', 'novaposhta_cn_number') as $column) {
            if (!in_array($column, $columns)) {
                $this->db->query("ALTER TABLE `" . DB_PREFIX . "order` ADD COLUMN `" . $column . "` VARCHAR(64) NOT NULL DEFAULT ''");
            }
        }
    }

    public function uninstall() {
        // Таблиці та колонки навмисно не видаляємо, щоб не втратити ТТН та довідники
    }

    /* ---- Пошук для адмінки (відправник, ТТН) ---- */

    public function searchCities($search, $limit = 20) {
        $s = $this->db->escape($search);

        return $this->db->query("SELECT Ref AS ref, Description AS description, AreaDescription AS area
            FROM " . DB_PREFIX . "novaposhta_cities
            WHERE Description LIKE '" . $s . "%'
            ORDER BY (Description = '" . $s . "') DESC, CHAR_LENGTH(Description) ASC, Description ASC
            LIMIT " . (int)$limit)->rows;
    }

    public function getCityByRef($city_ref) {
        return $this->db->query("SELECT Ref AS ref, Description AS description, AreaDescription AS area FROM " . DB_PREFIX . "novaposhta_cities WHERE Ref = '" . $this->db->escape($city_ref) . "' LIMIT 1")->row;
    }

    public function getWarehouseByRef($ref) {
        return $this->db->query("SELECT * FROM " . DB_PREFIX . "novaposhta_departments WHERE Ref = '" . $this->db->escape($ref) . "' LIMIT 1")->row;
    }

    public function getWarehousesByCityRef($city_ref, $search = '', $limit = 300) {
        $sql = "SELECT Ref AS ref, Description AS description, Number FROM " . DB_PREFIX . "novaposhta_departments WHERE CityRef = '" . $this->db->escape($city_ref) . "'";

        if ($search !== '') {
            $sql .= " AND (Description LIKE '%" . $this->db->escape($search) . "%' OR Number = '" . $this->db->escape($search) . "')";
        }

        $sql .= " ORDER BY CAST(Number AS UNSIGNED) ASC, Description ASC LIMIT " . (int)$limit;

        return $this->db->query($sql)->rows;
    }

    /* ---- ТТН ---- */

    public function addTtn($order_id, $data) {
        $this->db->query("INSERT INTO " . DB_PREFIX . "novaposhta_ttn SET
            ref = '" . $this->db->escape($data['ref']) . "',
            order_id = '" . (int)$order_id . "',
            ttn = '" . $this->db->escape($data['ttn']) . "',
            city_ref = '" . $this->db->escape($data['city_ref']) . "',
            city_name = '" . $this->db->escape($data['city_name']) . "',
            warehouse_ref = '" . $this->db->escape($data['warehouse_ref']) . "',
            warehouse_name = '" . $this->db->escape($data['warehouse_name']) . "',
            service_type = '" . $this->db->escape($data['service_type']) . "',
            payer_type = '" . $this->db->escape($data['payer_type']) . "',
            payment_method = '" . $this->db->escape($data['payment_method']) . "',
            cargo_type = '" . $this->db->escape($data['cargo_type']) . "',
            volume_general = '" . $this->db->escape($data['volume_general']) . "',
            weight = '" . $this->db->escape($data['weight']) . "',
            cost = '" . (float)$data['cost'] . "',
            seats_amount = '" . (int)$data['seats_amount'] . "',
            description = '" . $this->db->escape($data['description']) . "',
            recipient_name = '" . $this->db->escape($data['recipient_name']) . "',
            recipient_phone = '" . $this->db->escape($data['recipient_phone']) . "',
            date_added = NOW()");

        $ttn_id = $this->db->getLastId();

        $this->syncOrderTtnNumber($order_id);

        return $ttn_id;
    }

    public function getTtns($order_id) {
        return $this->db->query("SELECT * FROM " . DB_PREFIX . "novaposhta_ttn WHERE order_id = '" . (int)$order_id . "' ORDER BY date_added DESC")->rows;
    }

    public function getTtn($ttn_id) {
        return $this->db->query("SELECT * FROM " . DB_PREFIX . "novaposhta_ttn WHERE ttn_id = '" . (int)$ttn_id . "'")->row;
    }

    public function deleteTtn($ttn_id) {
        $ttn = $this->getTtn($ttn_id);

        $this->db->query("DELETE FROM " . DB_PREFIX . "novaposhta_ttn WHERE ttn_id = '" . (int)$ttn_id . "'");

        if ($ttn) {
            $this->syncOrderTtnNumber($ttn['order_id']);
        }
    }

    // oc_order.novaposhta_cn_number читає OCMOD oct_shippingdata_ttn (показ ТТН клієнту, SMS)
    private function syncOrderTtnNumber($order_id) {
        $row = $this->db->query("SELECT ttn FROM " . DB_PREFIX . "novaposhta_ttn WHERE order_id = '" . (int)$order_id . "' AND ttn != '' ORDER BY date_added DESC, ttn_id DESC LIMIT 1")->row;

        $this->db->query("UPDATE `" . DB_PREFIX . "order` SET novaposhta_cn_number = '" . $this->db->escape($row ? $row['ttn'] : '') . "' WHERE order_id = '" . (int)$order_id . "'");
    }

    /* ---- Довідники ---- */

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

    /**
     * Довідник статусів Нової Пошти (код => назва)
     */
    public function getNovaposhtaStatuses() {
        return array(
            1   => 'Відправник самостійно створив цю накладну, але ще не надав до відправки',
            2   => 'Видалено',
            3   => 'Номер не знайдено',
            4   => 'Відправлення у місті ХХXХ (статус для міжобласних відправлень)',
            41  => 'Відправлення у місті ХХXХ (статус для послуг «Локал стандарт» і «Локал експрес» - доставка в межах міста)',
            5   => 'Відправлення прямує до міста YYYY',
            6   => 'Відправлення у місті YYYY, орієнтовна доставка до ВІДДІЛЕННЯ-XXX dd-mm. Очікуйте додаткове повідомлення про прибуття',
            7   => 'Прибув на відділення',
            8   => 'Прибув на відділення (завантажено в Поштомат)',
            9   => 'Відправлення отримано',
            10  => 'Відправлення отримано %DateReceived%. Протягом доби ви одержите SMS-повідомлення про надходження грошового переказу та зможете отримати його в касі відділення «Нова пошта»',
            11  => 'Відправлення отримано %DateReceived%. Грошовий переказ видано одержувачу',
            12  => 'Нова пошта комплектує ваше відправлення',
            15  => 'Відправлення вже в дорозі до України',
            101 => 'На шляху до одержувача',
            102 => 'Відмова від отримання (відправником створено замовлення на повернення)',
            103 => 'Відмова від отримання',
            104 => 'Змінено адресу',
            105 => 'Припинено зберігання',
            106 => 'Одержано і створено ЕН зворотної доставки',
            107 => 'Відправлення переміщено з пункту видачі замовлень (PUDO) до основного відділення, яке його обслуговує',
            111 => 'Невдала спроба доставки через відсутність одержувача на адресі або зв\'язку з ним',
            112 => 'Дата доставки перенесена одержувачем',
            124 => 'Знищено внаслідок ворожої атаки'
        );
    }
}
