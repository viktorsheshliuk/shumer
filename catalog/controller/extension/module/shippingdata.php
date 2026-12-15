<?php
// AJAX-довідники Нової Пошти для чекауту: міста, відділення, поштомати (тільки українська)
class ControllerExtensionModuleShippingData extends Controller {
    const POSTOMAT_TYPE = 'f9316480-5f2d-425d-bc2c-ac7cd29decf0';

    public function getShippingData() {
        $json = array();

        $action = isset($this->request->get['action']) ? $this->request->get['action'] : '';
        $search = isset($this->request->get['search']) ? trim($this->request->get['search']) : '';
        $filter = isset($this->request->get['filter']) ? trim($this->request->get['filter']) : '';

        if ($action == 'getCities') {
            $json = $this->getCities($search);
        } elseif ($action == 'getDepartments' || $action == 'getPoshtomats') {
            $json = $this->getDepartments($filter, $search, $action == 'getPoshtomats');
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
    }

    private function getCities($search) {
        $json = array();

        if (utf8_strlen($search) < 2) {
            return $json;
        }

        $s = $this->db->escape($search);

        // Спочатку точний збіг, потім за префіксом; великі міста (області) вище
        $query = $this->db->query("SELECT Ref AS ref, Description AS description, SettlementTypeDescription AS st_desc, AreaDescription AS area
            FROM " . DB_PREFIX . "novaposhta_cities
            WHERE Description LIKE '" . $s . "%'
            ORDER BY (Description = '" . $s . "') DESC, CHAR_LENGTH(Description) ASC, Description ASC
            LIMIT 30");

        foreach ($query->rows as $row) {
            $json[] = array(
                'id'          => $row['ref'],
                'description' => $row['description'],
                'area'        => $row['area'],
                'type'        => $row['st_desc']
            );
        }

        return $json;
    }

    private function getDepartments($city_ref, $search, $parcelbox) {
        $json = array();

        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $city_ref)) {
            return $json;
        }

        $where = array("CityRef = '" . $this->db->escape($city_ref) . "'");

        if ($parcelbox) {
            $where[] = "TypeOfWarehouse = '" . self::POSTOMAT_TYPE . "'";
        } else {
            $where[] = "TypeOfWarehouse <> '" . self::POSTOMAT_TYPE . "'";
        }

        if ($search !== '') {
            $where[] = "Description LIKE '%" . $this->db->escape($search) . "%'";
        }

        $query = $this->db->query("SELECT Ref AS ref, Description AS description, PostalCodeUA AS postcode
            FROM " . DB_PREFIX . "novaposhta_departments
            WHERE " . implode(' AND ', $where) . "
            ORDER BY CAST(Number AS UNSIGNED) ASC, Description ASC
            LIMIT 300");

        foreach ($query->rows as $row) {
            $json[] = array(
                'id'          => $row['ref'],
                'description' => $row['description'],
                'postcode'    => $row['postcode']
            );
        }

        return $json;
    }
}
