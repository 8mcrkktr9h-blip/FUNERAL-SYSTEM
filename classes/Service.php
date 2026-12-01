<?php
require_once __DIR__ . '/../config/datastore.php';

class Service {
    private $db;

    public function __construct() {
        $this->db = DataStore::getInstance();
    }

    public function create($data) {
        try {
            $serviceData = [
                'name' => $data['name'],
                'description' => $data['description'] ?? '',
                'base_price' => $data['base_price']
            ];

            return $this->db->insert('service_types', $serviceData) !== false;
        } catch(Exception $e) {
            error_log("Create service error: " . $e->getMessage());
            return false;
        }
    }

    public function update($id, $data) {
        try {
            $updateData = [
                'name' => $data['name'],
                'description' => $data['description'],
                'base_price' => $data['base_price']
            ];

            return $this->db->update('service_types', $id, $updateData);
        } catch(Exception $e) {
            error_log("Update service error: " . $e->getMessage());
            return false;
        }
    }

    public function getById($id) {
        return $this->db->findOne('service_types', ['id' => $id]);
    }

    public function getAll() {
        $services = $this->db->read('service_types');
        usort($services, function($a, $b) {
            return strcmp($a['name'], $b['name']);
        });
        return $services;
    }

    public function delete($id) {
        try {
            return $this->db->delete('service_types', $id);
        } catch(Exception $e) {
            error_log("Delete service error: " . $e->getMessage());
            return false;
        }
    }

    public function getPopularServices($limit = 5) {
        $services = $this->db->read('service_types');
        $reservations = $this->db->read('reservations');
        
        // Count usage for each service
        $usage = [];
        foreach ($services as $service) {
            $count = 0;
            foreach ($reservations as $reservation) {
                if ($reservation['service_type_id'] == $service['id']) {
                    $count++;
                }
            }
            $service['usage_count'] = $count;
            $usage[] = $service;
        }
        
        // Sort by usage count descending
        usort($usage, function($a, $b) {
            return $b['usage_count'] - $a['usage_count'];
        });
        
        return array_slice($usage, 0, $limit);
    }
}
