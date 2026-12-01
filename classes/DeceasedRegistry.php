<?php
require_once __DIR__ . '/../config/datastore.php';

class DeceasedRegistry {
    private $db;

    public function __construct($ensureTable = true) {
        $this->db = DataStore::getInstance();
        if ($ensureTable) {
            $this->ensureTableExists();
        }
    }

    public function create($data) {
        try {
            $payload = [
                'reservation_id' => $this->nullableInt($data['reservation_id'] ?? null),
                'service_package_id' => $this->nullableInt($data['service_package_id'] ?? null),
                'service_scope' => self::normalizeServiceScope($data['service_scope'] ?? 'travel'),
                'chapel_id' => $this->nullableInt($data['chapel_id'] ?? null),
                'chapel_other_name' => trim($data['chapel_other_name'] ?? ''),
                'chapel_days' => $this->nullableInt($data['chapel_days'] ?? null),
                'chapel_rate' => $data['chapel_rate'] ?? null,
                'room_rate_type' => in_array(($data['room_rate_type'] ?? 'standard'), ['standard', 'senior'], true) ? ($data['room_rate_type'] ?? 'standard') : 'standard',
                'chapel_subtotal' => $data['chapel_subtotal'] ?? null,
                'travel_location' => trim($data['travel_location'] ?? ''),
                'interment_location' => trim($data['interment_location'] ?? ''),
                'interment_date' => $this->nullableString($data['interment_date'] ?? null),
                'interment_time' => $this->nullableString($data['interment_time'] ?? null),
                'arrangement_type' => trim($data['arrangement_type'] ?? ''),
                'casket_type' => trim($data['casket_type'] ?? ''),
                'contract_number' => trim($data['contract_number'] ?? ''),
                'contract_price' => $data['contract_price'] ?? null,
                'lgu_type' => trim($data['lgu_type'] ?? ''),
                'upgrade_to' => trim($data['upgrade_to'] ?? ''),
                'requirements_checklist' => $data['requirements_checklist'] ?? null,
                'splpi_lpa_number' => trim($data['splpi_lpa_number'] ?? ''),
                'plan_holder_name' => trim($data['plan_holder_name'] ?? ''),
                'plan_holder_dob' => $this->nullableString($data['plan_holder_dob'] ?? null),
                'plan_type' => trim($data['plan_type'] ?? ''),
                'first_name' => trim($data['first_name'] ?? ''),
                'middle_name' => trim($data['middle_name'] ?? ''),
                'last_name' => trim($data['last_name'] ?? ''),
                'suffix' => trim($data['suffix'] ?? ''),
                'age' => $this->nullableInt($data['age'] ?? null),
                'gender' => trim($data['gender'] ?? ''),
                'civil_status' => trim($data['civil_status'] ?? ''),
                'nationality' => trim($data['nationality'] ?? ''),
                'religion' => trim($data['religion'] ?? ''),
                'occupation' => trim($data['occupation'] ?? ''),
                'address' => trim($data['address'] ?? ''),
                'date_of_birth' => $this->nullableString($data['date_of_birth'] ?? null),
                'date_of_death' => $this->nullableString($data['date_of_death'] ?? null),
                'time_of_death' => $this->nullableString($data['time_of_death'] ?? null),
                'place_of_death' => trim($data['place_of_death'] ?? ''),
                'cause_of_death' => trim($data['cause_of_death'] ?? ''),
                'spouse_name' => trim($data['spouse_name'] ?? ''),
                'father_name' => trim($data['father_name'] ?? ''),
                'mother_maiden_name' => trim($data['mother_maiden_name'] ?? ''),
                'notes' => trim($data['notes'] ?? ''),
            ] + $this->registrationFields($data) + $this->equipmentHandlingFields($data) + [
                'created_by' => $_SESSION['user_id'] ?? null
            ];

            return $this->db->insert('deceased_registry', $payload);
        } catch (Exception $e) {
            error_log('Create deceased record error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Equipment "Handled by" + location (handled_by is set on the server, never from the form).
     * Only keys present in $data are written, so older callers / approval requests leave them untouched.
     */
    private function equipmentHandlingFields(array $data) {
        $fields = [];
        if (array_key_exists('handled_by', $data)) {
            $fields['handled_by'] = $this->nullableInt($data['handled_by']);
        }
        foreach (['location_name' => 150, 'location_address' => 255] as $key => $max) {
            if (array_key_exists($key, $data)) {
                $value = mb_substr(trim((string)$data[$key]), 0, $max);
                $fields[$key] = $value !== '' ? $value : null;
            }
        }
        return $fields;
    }

    public function update($id, $data) {
        try {
            $payload = [
                'reservation_id' => $this->nullableInt($data['reservation_id'] ?? null),
                'service_package_id' => $this->nullableInt($data['service_package_id'] ?? null),
                'service_scope' => self::normalizeServiceScope($data['service_scope'] ?? 'travel'),
                'chapel_id' => $this->nullableInt($data['chapel_id'] ?? null),
                'chapel_other_name' => trim($data['chapel_other_name'] ?? ''),
                'chapel_days' => $this->nullableInt($data['chapel_days'] ?? null),
                'chapel_rate' => $data['chapel_rate'] ?? null,
                'room_rate_type' => in_array(($data['room_rate_type'] ?? 'standard'), ['standard', 'senior'], true) ? ($data['room_rate_type'] ?? 'standard') : 'standard',
                'chapel_subtotal' => $data['chapel_subtotal'] ?? null,
                'travel_location' => trim($data['travel_location'] ?? ''),
                'interment_location' => trim($data['interment_location'] ?? ''),
                'interment_date' => $this->nullableString($data['interment_date'] ?? null),
                'interment_time' => $this->nullableString($data['interment_time'] ?? null),
                'arrangement_type' => trim($data['arrangement_type'] ?? ''),
                'casket_type' => trim($data['casket_type'] ?? ''),
                'contract_number' => trim($data['contract_number'] ?? ''),
                'contract_price' => $data['contract_price'] ?? null,
                'lgu_type' => trim($data['lgu_type'] ?? ''),
                'upgrade_to' => trim($data['upgrade_to'] ?? ''),
                'requirements_checklist' => $data['requirements_checklist'] ?? null,
                'splpi_lpa_number' => trim($data['splpi_lpa_number'] ?? ''),
                'plan_holder_name' => trim($data['plan_holder_name'] ?? ''),
                'plan_holder_dob' => $this->nullableString($data['plan_holder_dob'] ?? null),
                'plan_type' => trim($data['plan_type'] ?? ''),
                'first_name' => trim($data['first_name'] ?? ''),
                'middle_name' => trim($data['middle_name'] ?? ''),
                'last_name' => trim($data['last_name'] ?? ''),
                'suffix' => trim($data['suffix'] ?? ''),
                'age' => $this->nullableInt($data['age'] ?? null),
                'gender' => trim($data['gender'] ?? ''),
                'civil_status' => trim($data['civil_status'] ?? ''),
                'nationality' => trim($data['nationality'] ?? ''),
                'religion' => trim($data['religion'] ?? ''),
                'occupation' => trim($data['occupation'] ?? ''),
                'address' => trim($data['address'] ?? ''),
                'date_of_birth' => $this->nullableString($data['date_of_birth'] ?? null),
                'date_of_death' => $this->nullableString($data['date_of_death'] ?? null),
                'time_of_death' => $this->nullableString($data['time_of_death'] ?? null),
                'place_of_death' => trim($data['place_of_death'] ?? ''),
                'cause_of_death' => trim($data['cause_of_death'] ?? ''),
                'spouse_name' => trim($data['spouse_name'] ?? ''),
                'father_name' => trim($data['father_name'] ?? ''),
                'mother_maiden_name' => trim($data['mother_maiden_name'] ?? ''),
                'notes' => trim($data['notes'] ?? '')
            ] + $this->registrationFields($data) + $this->equipmentHandlingFields($data);

            return $this->db->update('deceased_registry', (int)$id, $payload);
        } catch (Exception $e) {
            error_log('Update deceased record error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Deletes the registry record and everything linked to it: its reservation (unless another registry
     * record still uses it), schedules, billing, equipment, fleet, pickup and notification rows.
     * Callers release equipment stock first (releaseDeceasedServiceEquipment) inside their transaction.
     */
    public function delete($id) {
        try {
            require_once __DIR__ . '/../config/database.php';
            $this->deleteLinkedRecords(Database::getInstance()->getConnection(), (int)$id);
            return $this->db->delete('deceased_registry', (int)$id);
        } catch (Exception $e) {
            error_log('Delete deceased record error: ' . $e->getMessage());
            return false;
        }
    }

    private function deleteLinkedRecords(PDO $pdo, $id) {
        $stmt = $pdo->prepare('SELECT reservation_id FROM deceased_registry WHERE id = ?');
        $stmt->execute([$id]);
        $reservationId = (int)$stmt->fetchColumn();
        if ($reservationId) {
            $shared = $pdo->prepare('SELECT COUNT(*) FROM deceased_registry WHERE reservation_id = ? AND id <> ?');
            $shared->execute([$reservationId, $id]);
            if ((int)$shared->fetchColumn() > 0) $reservationId = 0;
        }
        // 0 never matches a real reservation, so the reservation_id conditions are skipped when it isn't ours.
        $p = [$id, $reservationId];
        $run = static function ($sql, array $params) use ($pdo) { $pdo->prepare($sql)->execute($params); };

        $schedules = "SELECT id FROM schedules WHERE registry_id = ? OR reservation_id = ?";
        $run("DELETE FROM chapel_schedule_extensions WHERE schedule_id IN ($schedules)", $p);
        $run("DELETE FROM schedule_change_requests WHERE schedule_id IN ($schedules)", $p);
        $run("DELETE FROM schedules WHERE registry_id = ? OR reservation_id = ?", $p);

        $billing = "SELECT id FROM billing_transactions WHERE deceased_registry_id = ? OR reservation_id = ?";
        $run("DELETE FROM billing_audit_log WHERE billing_transaction_id IN ($billing)", $p);
        $run("DELETE FROM billing_payments WHERE billing_transaction_id IN ($billing)", $p);
        $run("DELETE FROM billing_transactions WHERE deceased_registry_id = ? OR reservation_id = ?", $p);

        $movements = "SELECT id FROM equipment_movements WHERE deceased_registry_id = ? OR reservation_id = ?";
        $run("DELETE FROM equipment_condition_recoveries WHERE inspection_id IN (
                SELECT id FROM equipment_return_inspections WHERE movement_id IN ($movements))", $p);
        $run("DELETE FROM equipment_return_inspections WHERE movement_id IN ($movements)", $p);
        $run("DELETE FROM equipment_movements WHERE deceased_registry_id = ? OR reservation_id = ?", $p);
        $packages = "SELECT id FROM equipment_movement_packages WHERE deceased_registry_id = ? OR reservation_id = ?";
        $run("DELETE FROM equipment_movement_package_items WHERE package_id IN ($packages)", $p);
        $run("DELETE FROM equipment_movement_package_events WHERE package_id IN ($packages)", $p);
        $run("DELETE FROM equipment_movement_packages WHERE deceased_registry_id = ? OR reservation_id = ?", $p);
        $run("DELETE FROM equipment_pickup_assignments WHERE deceased_registry_id = ?", [$id]);
        $run("DELETE FROM equipment_return_pickup_assignments WHERE deceased_registry_id = ?", [$id]);
        $run("DELETE FROM deceased_service_equipment WHERE deceased_registry_id = ?", [$id]);
        $run("DELETE FROM deceased_custom_items WHERE deceased_registry_id = ?", [$id]);

        // Trip crew, stops and inspections cascade; fuel logs keep their row with trip_id cleared.
        $run("DELETE FROM fleet_trips WHERE deceased_id = ? OR reservation_id = ?", $p);
        $run("DELETE FROM pickup_contracts WHERE registry_id = ? OR reservation_id = ?", $p);

        if ($reservationId) {
            $r = [$reservationId];
            $run("DELETE FROM notification_reads WHERE notification_id IN (SELECT id FROM notifications WHERE reservation_id = ?)", $r);
            foreach (['notifications', 'chapel_time_records', 'reservation_acknowledgments', 'reservation_change_requests',
                      'reservation_history', 'revenue_records'] as $table) {
                $run("DELETE FROM {$table} WHERE reservation_id = ?", $r);
            }
            // Unlink first so the reservation can go (deceased_registry.reservation_id is SET NULL anyway).
            $run("UPDATE deceased_registry SET reservation_id = NULL WHERE id = ?", [$id]);
            $run("DELETE FROM reservations WHERE id = ?", $r);
        }
    }

    public function getById($id) {
        try {
            $record = $this->db->findOne('deceased_registry', ['id' => (int)$id]);
        } catch (Exception $e) {
            error_log('Get deceased record error: ' . $e->getMessage());
            return null;
        }

        if (!$record) {
            return null;
        }
        return $this->enrichRecord($record);
    }

    public function getAll($filters = []) {
        try {
            $records = $this->db->read('deceased_registry');
        } catch (Exception $e) {
            error_log('Get deceased records error: ' . $e->getMessage());
            return [];
        }

        if (!empty($filters['reservation_id'])) {
            $reservationId = (int)$filters['reservation_id'];
            $records = array_filter($records, function($row) use ($reservationId) {
                return (int)($row['reservation_id'] ?? 0) === $reservationId;
            });
        }

        if (!empty($filters['search'])) {
            $search = strtolower(trim($filters['search']));
            $records = array_filter($records, function($row) use ($search) {
                $haystack = strtolower(
                    ($row['first_name'] ?? '') . ' ' .
                    ($row['middle_name'] ?? '') . ' ' .
                    ($row['last_name'] ?? '') . ' ' .
                    ($row['suffix'] ?? '') . ' ' .
                    ($row['place_of_death'] ?? '') . ' ' .
                    ($row['cause_of_death'] ?? '')
                );
                return strpos($haystack, $search) !== false;
            });
        }

        // Reload once per list so saves earlier in this request show up.
        $this->billingAccounts = null;
        $this->equipmentByRegistry = null;
        $enriched = [];
        foreach ($records as $row) {
            $enriched[] = $this->enrichRecord($row);
        }

        usort($enriched, function($a, $b) {
            $deathA = $a['date_of_death'] ?? '';
            $deathB = $b['date_of_death'] ?? '';
            $deathCmp = strcmp($deathB, $deathA);
            if ($deathCmp !== 0) {
                return $deathCmp;
            }
            return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
        });

        return array_values($enriched);
    }

    private function enrichRecord($record) {
        $record['full_name'] = $this->composeFullName($record);
        // Leave missing legacy scopes unset; the edit form infers Chapel from its room.
        if (!empty($record['service_scope'])) {
            $record['service_scope'] = self::normalizeServiceScope($record['service_scope']);
        }

        $chapelId = (int)($record['chapel_id'] ?? 0);
        if (!empty($record['chapel_other_name'])) {
            $record['chapel_name'] = $record['chapel_other_name'];
        } elseif ($chapelId > 0) {
            $chapel = $this->db->findOne('chapels', ['id' => $chapelId]);
            $record['chapel_name'] = $chapel['name'] ?? '';
        }

        $reservationId = (int)($record['reservation_id'] ?? 0);
        if ($reservationId > 0) {
            $reservation = $this->db->findOne('reservations', ['id' => $reservationId]);
            if ($reservation) {
                $record['reservation_family_name'] = $reservation['family_name'] ?? '';
                $record['reservation_phone'] = $reservation['phone_number'] ?? '';
                $record['reservation_relationship'] = $reservation['informant_relationship'] ?? '';
                $record['reservation_address'] = $reservation['informant_address'] ?? '';
                $record['reservation_date'] = $reservation['reservation_date'] ?? null;
                $record['reservation_deceased_name'] = $reservation['deceased_name'] ?? '';

                $serviceTypeId = (int)($reservation['service_type_id'] ?? 0);
                if ($serviceTypeId > 0) {
                    $service = $this->db->findOne('service_types', ['id' => $serviceTypeId]);
                    if ($service) {
                        $record['reservation_service_name'] = $service['name'] ?? '';
                    }
                }
                if (!empty($record['service_package_id'])) {
                    $package = $this->db->findOne('service_packages', ['id' => (int)$record['service_package_id']]);
                    if ($package) {
                        $record['service_package_name'] = $package['name'] ?? '';
                        $record['service_package_price'] = (float)($package['base_price'] ?? 0);
                    }
                }
            }
        }

        $record['progress'] = $this->computeProgress($record);
        return $record;
    }

    // Billing accounts loaded once per request (registry id and reservation id maps).
    private $billingAccounts = null;

    private function billingAccountFor(array $record) {
        if ($this->billingAccounts === null) {
            $this->billingAccounts = ['registry' => [], 'reservation' => []];
            try {
                $pdo = Database::getInstance()->getConnection();
                $rows = $pdo->query("SELECT id, reservation_id, deceased_registry_id, balance, amount_paid, account_status,
                                            total_amount - discount_amount AS total
                                     FROM billing_transactions")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    if (!empty($row['deceased_registry_id'])) $this->billingAccounts['registry'][(int)$row['deceased_registry_id']] = $row;
                    if (!empty($row['reservation_id'])) $this->billingAccounts['reservation'][(int)$row['reservation_id']] = $row;
                }
            } catch (Exception $e) {
                error_log('Load billing accounts error: ' . $e->getMessage());
            }
        }
        return $this->billingAccounts['registry'][(int)($record['id'] ?? 0)]
            ?? $this->billingAccounts['reservation'][(int)($record['reservation_id'] ?? 0)]
            ?? null;
    }

    // Equipment movements (existing equipment_movements workflow) loaded once per request, keyed by registry id.
    private $equipmentByRegistry = null;
    private $packagesWithEquipment = [];

    private function equipmentFor(array $record) {
        if ($this->equipmentByRegistry === null) {
            $this->equipmentByRegistry = [];
            try {
                $pdo = Database::getInstance()->getConnection();
                $this->packagesWithEquipment = array_fill_keys(array_map('intval', $pdo->query("
                    SELECT DISTINCT pe.package_id FROM package_equipment pe
                    JOIN inventory_items i ON i.id = pe.inventory_id AND i.item_type = 'equipment'
                ")->fetchAll(PDO::FETCH_COLUMN)), true);
                // Same scope as pages/equipment_movements.php: package/Chapel Only equipment going out.
                $rows = $pdo->query("
                    SELECT em.id, em.deceased_registry_id, em.quantity, em.status, em.returned_at,
                           i.item_name,
                           pa.assigned_at AS released_at,
                           rpa.return_due_at,
                           (SELECT COALESCE(SUM(eri.returned_quantity), 0) FROM equipment_return_inspections eri
                             WHERE eri.movement_id = em.id AND eri.condition_status = 'missing') AS missing_qty,
                           (SELECT GROUP_CONCAT(CONCAT(REPLACE(eri.condition_status, '_', ' '), IF(eri.remarks IS NULL, '', CONCAT(': ', eri.remarks))) SEPARATOR '; ')
                              FROM equipment_return_inspections eri
                             WHERE eri.movement_id = em.id AND eri.condition_status <> 'good') AS condition_notes
                    FROM equipment_movements em
                    JOIN inventory_items i ON i.id = em.inventory_id AND i.item_type = 'equipment'
                    JOIN deceased_service_equipment dse
                      ON dse.deceased_registry_id = em.deceased_registry_id AND dse.inventory_id = em.inventory_id
                    LEFT JOIN equipment_pickup_assignments pa ON pa.deceased_registry_id = em.deceased_registry_id
                    LEFT JOIN equipment_return_pickup_assignments rpa ON rpa.deceased_registry_id = em.deceased_registry_id
                    WHERE em.service_scope IN ('chapel', 'home')
                    ORDER BY em.id
                ")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    if ($row['status'] === 'reserved') $status = 'reserved';
                    elseif ($row['status'] !== 'returned') $status = 'delivered';
                    else $status = (int)$row['missing_qty'] > 0 ? 'missing' : 'retrieved';
                    $this->equipmentByRegistry[(int)$row['deceased_registry_id']][] = [
                        'name' => $row['item_name'],
                        'quantity' => (int)$row['quantity'],
                        'status' => $status,
                        'delivered_at' => $row['released_at'],
                        'pickup_scheduled_at' => $row['return_due_at'],
                        'retrieved_at' => $row['returned_at'],
                        'condition_notes' => $row['condition_notes'],
                    ];
                }
            } catch (Exception $e) {
                error_log('Load equipment movements error: ' . $e->getMessage());
            }
        }
        return $this->equipmentByRegistry[(int)($record['id'] ?? 0)] ?? [];
    }

    private function equipmentSteps(array $record, array $items) {
        $id = (int)$record['id'];
        $isChapelOnly = ($record['registration_type'] ?? '') === 'chapel_only';
        $movementsUrl = 'equipment_movements.php?search=' . rawurlencode($this->composeFullName($record));
        $count = count($items);
        $byStatus = ['reserved' => 0, 'delivered' => 0, 'retrieved' => 0, 'missing' => 0];
        foreach ($items as $item) $byStatus[$item['status']]++;
        $out = $byStatus['delivered'];

        if ($count === 0) {
            $deliveredStep = [
                'key' => 'equipment_delivered', 'label' => 'Equipment delivered', 'done' => false,
                'detail' => 'No equipment assigned',
                'action_label' => 'Add equipment',
                'action_url' => '#edit:' . $id . ':' . ($isChapelOnly ? 'Equipment' : 'Package Equipment'),
            ];
        } else {
            $deliveredStep = [
                'key' => 'equipment_delivered', 'label' => 'Equipment delivered',
                'done' => $byStatus['reserved'] === 0,
                'detail' => ($count - $byStatus['reserved']) . ' of ' . $count . ' item' . ($count === 1 ? '' : 's') . ' delivered',
                'action_label' => 'Mark delivered',
                'action_url' => $movementsUrl,
            ];
        }

        // Due back once the interment/burial is over; flag items still out after that.
        $endAt = $isChapelOnly
            ? ($record['burial_datetime'] ?? null)
            : (!empty($record['interment_date']) ? $record['interment_date'] . ' ' . ($record['interment_time'] ?: '23:59:59') : null);
        $overdue = $out > 0 && $endAt && strtotime($endAt) < time();
        $pickupAt = $items[0]['pickup_scheduled_at'] ?? null;
        $retrievedDone = $count > 0 && $byStatus['reserved'] === 0 && $out === 0;
        if ($retrievedDone) {
            $detail = $byStatus['missing'] ? 'Returned · ' . $byStatus['missing'] . ' item' . ($byStatus['missing'] === 1 ? '' : 's') . ' missing' : 'All items returned';
        } elseif ($out > 0) {
            $detail = ($overdue ? 'Overdue · ' : '') . $out . ' item' . ($out === 1 ? '' : 's') . ' still out'
                . ($pickupAt ? ' · Pick-up: ' . date('M j, g:i A', strtotime($pickupAt)) : '');
        } else {
            $detail = 'Not delivered yet';
        }
        $retrievedStep = [
            'key' => 'equipment_retrieved', 'label' => 'Equipment retrieved',
            'done' => $retrievedDone,
            'detail' => $detail,
            'overdue' => $overdue,
            'action_label' => $out === 0 ? 'Retrieve equipment'
                : (!$pickupAt ? 'Schedule pick-up' : 'Retrieve ' . $out . ' item' . ($out === 1 ? '' : 's')),
            'action_url' => $movementsUrl,
        ];

        return [$deliveredStep, $retrievedStep];
    }

    public static function missingDeceasedDetails(array $record) {
        $labels = ['first_name' => 'first name', 'last_name' => 'last name', 'date_of_death' => 'date of death', 'gender' => 'gender', 'age' => 'age'];
        $missing = [];
        foreach ($labels as $field => $label) {
            if (trim((string)($record[$field] ?? '')) === '') $missing[] = $label;
        }
        return $missing;
    }

    public static function hasDeceasedDetails(array $record) {
        return !self::missingDeceasedDetails($record);
    }

    // Required documents not yet ticked in the checklist (same rules as hasAllRequiredDocumentChecklistItems).
    public static function getMissingDocuments($checklist, $arrangement, $lguType, $causeOfDeath) {
        if (is_string($checklist)) $checklist = json_decode($checklist, true);
        $submitted = [];
        foreach (is_array($checklist) ? $checklist : [] as $item) {
            $value = is_array($item) ? ($item['value'] ?? '') : $item;
            if (!is_string($value)) continue;
            $value = trim($value);
            if (strcasecmp($value, 'Death Certificate') === 0) $value = 'Death Cert';
            $submitted[] = $value;
        }
        $required = self::getRequiredDocumentChecklist($arrangement, $lguType, $causeOfDeath);
        return array_values(array_diff($required, $submitted));
    }

    public function computeProgress(array $record) {
        $isChapelOnly = ($record['registration_type'] ?? '') === 'chape l_only';
        $id = (int)($record['id'] ?? 0);
        $filled = static function ($key) use ($record) { return trim((string)($record[$key] ?? '')) !== ''; };
        $peso = static function ($n) { return '₱' . number_format((float)$n, 2); };

        // Payment summary from the billing account (no extra query per row).
        $account = $this->billingAccountFor($record);
        $total = $account ? round((float)$account['total'], 2) : 0.0;
        $paid = $account ? round((float)$account['amount_paid'], 2) : 0.0;
        $balance = $account ? round((float)$account['balance'], 2) : 0.0;
        if (!$account || $total <= 0) {
            $payStatus = 'none';
        } elseif ($balance <= 0.009) {
            $payStatus = 'paid';
        } elseif ($paid > 0) {
            $payStatus = 'partial';
        } else {
            $payStatus = 'unpaid';
        }
        $payment = [
            'account_id' => $account ? (int)$account['id'] : null,
            'total' => $total, 'paid' => $paid, 'balance' => max(0, $balance), 'status' => $payStatus,
        ];
        $paymentUrl = $account ? 'billing.php?soa=' . (int)$account['id'] : '';
        $paymentStep = [
            'key' => 'payment',
            'label' => 'Payment',
            'done' => $payStatus === 'paid',
            'detail' => $payStatus === 'none' ? 'No charges yet'
                : ($payStatus === 'paid' ? 'Fully paid (' . $peso($total) . ')'
                : 'Balance ' . $peso($balance) . ' of ' . $peso($total)),
            'action_label' => $payStatus === 'none' ? 'Set up services' : 'Collect balance ' . $peso($balance),
            'action_url' => $payStatus === 'none' ? '#edit:' . $id . ':Service Options' : $paymentUrl,
        ];

        $detailsStep = [
            'key' => 'details',
            'label' => 'Deceased details',
            'done' => self::hasDeceasedDetails($record),
            'detail' => self::hasDeceasedDetails($record) ? 'Name, date of death, gender and age recorded' : 'Missing: ' . implode(', ', self::missingDeceasedDetails($record)),
            'action_label' => 'Complete deceased details',
            'action_url' => '#edit:' . $id . ':Deceased Information',
        ];

        if ($isChapelOnly) {
            $hasRoom = !empty($record['chapel_id']) || $filled('chapel_other_name');
            $hasWake = ($filled('wake_start') && $filled('wake_end')) || ($filled('chapel_start') && !empty($record['chapel_days']));
            $steps = [
                $detailsStep,
                [
                    'key' => 'informant', 'label' => 'Informant',
                    'done' => $filled('informant_name') && $filled('informant_contact'),
                    'detail' => $filled('informant_name') ? trim($record['informant_name'] . ' · ' . ($record['informant_contact'] ?? ''), ' ·') : 'No informant recorded',
                    'action_label' => 'Add informant contact',
                    'action_url' => '#edit:' . $id . ':Informant / Family Contact',
                ],
                [
                    'key' => 'room', 'label' => 'Room & wake',
                    'done' => $hasRoom && $hasWake,
                    'detail' => $hasRoom ? (($record['chapel_name'] ?? 'Room set') . ($hasWake ? '' : ' · wake dates missing')) : 'No room assigned',
                    'action_label' => 'Assign room and wake dates',
                    'action_url' => '#edit:' . $id . ':Chapel Details',
                ],
                $paymentStep,
                [
                    'key' => 'burial', 'label' => 'Burial schedule',
                    'done' => $filled('burial_place') && $filled('burial_datetime'),
                    'detail' => $filled('burial_datetime') ? date('M j, Y g:i A', strtotime($record['burial_datetime'])) . ($filled('burial_place') ? ' · ' . $record['burial_place'] : '') : 'Not scheduled',
                    'action_label' => 'Set burial schedule',
                    'action_url' => '#edit:' . $id . ':Interment',
                ],
            ];
        } else {
            $hasReservation = !empty($record['reservation_id']) && array_key_exists('reservation_family_name', $record);
            $hasService = !empty($record['service_package_id']);
            if (($record['service_scope'] ?? '') === 'chapel') {
                $hasService = $hasService && (!empty($record['chapel_id']) || $filled('chapel_other_name')) && !empty($record['chapel_days']);
            }
            $required = self::getRequiredDocumentChecklist($record['arrangement_type'] ?? '', $record['lgu_type'] ?? '', $record['cause_of_death'] ?? '');
            $missing = self::getMissingDocuments($record['requirements_checklist'] ?? null, $record['arrangement_type'] ?? '', $record['lgu_type'] ?? '', $record['cause_of_death'] ?? '');
            $docsDone = self::hasAllRequiredDocumentChecklistItems($record['requirements_checklist'] ?? null, $record['arrangement_type'] ?? '', $record['lgu_type'] ?? '', $record['cause_of_death'] ?? '');
            $steps = [
                $detailsStep,
                [
                    'key' => 'reservation', 'label' => 'Reservation linked',
                    'done' => $hasReservation,
                    'detail' => $hasReservation ? 'Reservation #' . (int)$record['reservation_id'] : 'Not linked to a reservation',
                    'action_label' => 'Link a reservation',
                    'action_url' => '#edit:' . $id . ':Linked Reservation',
                ],
                [
                    'key' => 'service', 'label' => 'Service & room',
                    'done' => $hasService,
                    'detail' => $hasService ? implode(' · ', array_filter([$record['service_package_name'] ?? 'Package set', $record['chapel_name'] ?? ''])) : 'Package or room not set',
                    'action_label' => 'Choose service package',
                    'action_url' => '#edit:' . $id . ':Service Details',
                ],
                [
                    'key' => 'documents', 'label' => 'Documents',
                    'done' => $docsDone,
                    'detail' => (count($required) - count($missing)) . ' of ' . count($required) . ' submitted',
                    'action_label' => $missing ? 'Submit ' . count($missing) . ' document' . (count($missing) === 1 ? '' : 's') : 'Review documents',
                    'action_url' => '#edit:' . $id . ':Requirements Checklist',
                    'missing' => $missing,
                ],
                $paymentStep,
                [
                    'key' => 'interment', 'label' => 'Interment schedule',
                    'done' => $filled('interment_date') && $filled('interment_location'),
                    'detail' => $filled('interment_date') ? date('M j, Y', strtotime($record['interment_date'])) . ($filled('interment_location') ? ' · ' . $record['interment_location'] : '') : 'Not scheduled',
                    'action_label' => 'Set interment schedule',
                    'action_url' => '#edit:' . $id . ':Service Options',
                ],
            ];
        }

        // Equipment steps go after the interment/burial step, so the record is not done until items are back.
        $equipment = $this->equipmentFor($record);
        $scope = $record['service_scope'] ?? '';
        $packageId = (int)($isChapelOnly ? ($record['equipment_package_id'] ?? 0) : ($record['service_package_id'] ?? 0));
        $usesEquipment = $equipment
            || ($scope !== 'travel' && empty($record['equipment_opt_out'])
                && ($scope === 'home' || isset($this->packagesWithEquipment[$packageId])));
        if ($usesEquipment) {
            $steps = array_merge($steps, $this->equipmentSteps($record, $equipment));
        }

        $doneCount = 0;
        $next = null;
        foreach ($steps as $step) {
            if ($step['done']) $doneCount++;
            elseif ($next === null) $next = $step;
        }

        return [
            'steps' => $steps,
            'done_count' => $doneCount,
            'total' => count($steps),
            'next_step' => $next,
            'payment' => $payment,
            'equipment' => $usesEquipment ? [
                'items' => $equipment,
                'out' => count(array_filter($equipment, static function ($i) { return $i['status'] === 'delivered'; })),
                'movements_url' => 'equipment_movements.php?search=' . rawurlencode($this->composeFullName($record)),
            ] : null,
        ];
    }

    // Chapel Only registrations store wake dates, informant and burial details.
    private function registrationFields($data) {
        return [
            'registration_type' => self::normalizeRegistrationType($data['registration_type'] ?? 'full_service'),
            'wake_start' => $this->nullableString($data['wake_start'] ?? null),
            'wake_end' => $this->nullableString($data['wake_end'] ?? null),
            'informant_name' => trim($data['informant_name'] ?? ''),
            'informant_relationship' => trim($data['informant_relationship'] ?? ''),
            'informant_contact' => trim($data['informant_contact'] ?? ''),
            'informant_address' => trim($data['informant_address'] ?? ''),
            'burial_place' => trim($data['burial_place'] ?? ''),
            'burial_datetime' => $this->nullableString($data['burial_datetime'] ?? null),
            'chapel_start' => $this->nullableString($data['chapel_start'] ?? null),
        ];
    }

    public static function normalizeRegistrationType($type) {
        return $type === 'chapel_only' ? 'chapel_only' : 'full_service';
    }

    public static function normalizeServiceScope($scope) {
        $legacyScopes = [
            'chapel_only' => 'chapel',
            'equipment_only' => 'home',
            'chapel_equipment' => 'chapel',
        ];
        if (!is_string($scope)) return 'travel';
        $scope = $legacyScopes[$scope] ?? $scope;
        return in_array($scope, ['travel', 'chapel', 'home'], true) ? $scope : 'travel';
    }

    public static function getRequiredDocumentChecklist($arrangement, $lguType, $causeOfDeath) {
        $requirements = [
            'BHERT',
            'Valid ID',
            'Endo Letter',
            'Indigency Certificate',
            'Death Cert',
            'Cash Deposit',
            'Cash Refund',
            'Guarantee Letter',
        ];

        if (is_string($causeOfDeath) && preg_match('/\b(accident(?:al)?|vehicular|crash)\b/i', $causeOfDeath)) {
            $requirements[] = 'Autopsy Report';
        }

        $lguRequirements = [
            'LGU Opol Service' => [
                "Mayor's Office (2 copies)",
                'MSWD Guarantee Letter (2 copies)',
                'Registered Death Certificate (photocopy, 2 copies)',
                'Brgy. Certificate of Indigency / Burial Assistance (2 copies)',
                'Valid ID (of processor) (2 copies)',
                'Eligibility Intake (2 copies)',
            ],
            'CSWD Service (Mayor Klarex Uy)' => [
                'Funeral Service Contract (2 copies)',
                'Barangay Certificate of Indigency for Burial Assistance (2 copies)',
                'Photocopy of Valid ID (Family Representative) (2 copies)',
                'Death Certificate, Registered (Photocopy) (2 copies)',
                "Guaranteed Letter from Mayor's Office (2 copies)",
            ],
            'LGU Service (Capitan Kikang Uy)' => [
                'Barangay Certificate of Indigency (2 copies)',
                'Photocopy of Valid ID (Family Representative) (2 copies)',
                'Death Certificate, Registered (Photocopy) (2 copies)',
                'Acknowledgment from Brgy. Carmen (2 copies)',
            ],
        ];
        if ($arrangement === 'LGU' && isset($lguRequirements[$lguType])) {
            $requirements = array_merge($requirements, $lguRequirements[$lguType]);
        } elseif ($arrangement === 'Pre-Need') {
            $requirements = array_merge($requirements, [
                'LPA',
                'COFP',
                'Call Slip',
                'Ass. Fee',
                'Interment and Guest Book',
                'Affidavit',
                'Valid ID',
                'Photo for Tarp (max 60 pics)',
                'Flower',
                'Tribute',
            ]);
        }

        $requirements[] = 'Embalming Consent';
        return array_values(array_unique($requirements));
    }

    public static function hasAllRequiredDocumentChecklistItems($checklist, $arrangement, $lguType, $causeOfDeath) {
        if ($arrangement === 'LGU' && !in_array($lguType, [
            'LGU Opol Service',
            'CSWD Service (Mayor Klarex Uy)',
            'LGU Service (Capitan Kikang Uy)',
        ], true)) {
            return false;
        }
        if (is_string($checklist)) {
            $checklist = json_decode($checklist, true);
        }
        if (!is_array($checklist)) return false;

        $submitted = [];
        foreach ($checklist as $item) {
            $value = is_array($item) ? ($item['value'] ?? '') : $item;
            if (!is_string($value)) continue;
            $value = trim($value);
            if (strcasecmp($value, 'Death Certificate') === 0) $value = 'Death Cert';
            $submitted[] = $value;
        }

        return count(array_diff(
            self::getRequiredDocumentChecklist($arrangement, $lguType, $causeOfDeath),
            array_unique($submitted)
        )) === 0;
    }

    private function composeFullName($record) {
        $parts = [
            trim($record['first_name'] ?? ''),
            trim($record['middle_name'] ?? ''),
            trim($record['last_name'] ?? '')
        ];

        $name = trim(implode(' ', array_filter($parts)));
        $suffix = trim($record['suffix'] ?? '');
        if ($suffix !== '') {
            $name .= ', ' . $suffix;
        }

        return $name;
    }

    private function nullableString($value) {
        $v = trim((string)$value);
        return $v === '' ? null : $v;
    }

    private function nullableInt($value) {
        if ($value === null || $value === '') {
            return null;
        }
        return (int)$value;
    }

    private function ensureTableExists() {
        try {
            $pdo = Database::getInstance()->getConnection();
            $pdo->exec("CREATE TABLE IF NOT EXISTS deceased_registry (
                id INT AUTO_INCREMENT PRIMARY KEY,
                reservation_id INT NULL,
                service_package_id INT NULL,
                service_scope VARCHAR(20) NULL,
                registration_type VARCHAR(20) NOT NULL DEFAULT 'full_service',
                chapel_id INT NULL,
                wake_start DATETIME NULL,
                wake_end DATETIME NULL,
                informant_name VARCHAR(150) NULL,
                informant_relationship VARCHAR(30) NULL,
                informant_contact VARCHAR(50) NULL,
                informant_address TEXT NULL,
                burial_place VARCHAR(255) NULL,
                burial_datetime DATETIME NULL,
                chapel_other_name VARCHAR(255) NULL,
                chapel_days INT NULL,
                chapel_rate DECIMAL(12,2) NULL,
                room_rate_type VARCHAR(20) NOT NULL DEFAULT 'standard',
                chapel_subtotal DECIMAL(12,2) NULL,
                travel_location TEXT NULL,
                interment_location TEXT NULL,
                interment_date DATE NULL,
                interment_time TIME NULL,
                arrangement_type VARCHAR(30) NULL,
                casket_type VARCHAR(150) NULL,
                contract_number VARCHAR(100) NULL,
                contract_price DECIMAL(12,2) NULL,
                lgu_type VARCHAR(150) NULL,
                upgrade_to VARCHAR(150) NULL,
                requirements_checklist TEXT NULL,
                splpi_lpa_number VARCHAR(100) NULL,
                plan_holder_name VARCHAR(150) NULL,
                plan_holder_dob DATE NULL,
                plan_type VARCHAR(100) NULL,
                first_name VARCHAR(100) NOT NULL,
                middle_name VARCHAR(100) NULL,
                last_name VARCHAR(100) NOT NULL,
                suffix VARCHAR(30) NULL,
                age INT NULL,
                gender VARCHAR(20) NULL,
                civil_status VARCHAR(50) NULL,
                nationality VARCHAR(100) NULL,
                religion VARCHAR(100) NULL,
                occupation VARCHAR(150) NULL,
                address TEXT NULL,
                date_of_birth DATE NULL,
                date_of_death DATE NOT NULL,
                time_of_death TIME NULL,
                place_of_death VARCHAR(255) NULL,
                cause_of_death VARCHAR(255) NULL,
                spouse_name VARCHAR(150) NULL,
                father_name VARCHAR(150) NULL,
                mother_maiden_name VARCHAR(150) NULL,
                notes TEXT NULL,
                created_by INT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("ALTER TABLE deceased_registry
                ADD COLUMN IF NOT EXISTS service_scope VARCHAR(20) NULL AFTER service_package_id,
                ADD COLUMN IF NOT EXISTS chapel_id INT NULL,
                ADD COLUMN IF NOT EXISTS chapel_other_name VARCHAR(255) NULL,
                ADD COLUMN IF NOT EXISTS chapel_days INT NULL,
                ADD COLUMN IF NOT EXISTS chapel_start DATETIME NULL,
                ADD COLUMN IF NOT EXISTS chapel_rate DECIMAL(12,2) NULL,
                ADD COLUMN IF NOT EXISTS room_rate_type VARCHAR(20) NOT NULL DEFAULT 'standard',
                ADD COLUMN IF NOT EXISTS chapel_subtotal DECIMAL(12,2) NULL,
                ADD COLUMN IF NOT EXISTS travel_location TEXT NULL,
                ADD COLUMN IF NOT EXISTS interment_location TEXT NULL,
                ADD COLUMN IF NOT EXISTS interment_date DATE NULL,
                ADD COLUMN IF NOT EXISTS interment_time TIME NULL,
                ADD COLUMN IF NOT EXISTS age INT NULL AFTER suffix,
                ADD COLUMN IF NOT EXISTS occupation VARCHAR(150) NULL AFTER religion,
                ADD COLUMN IF NOT EXISTS time_of_death TIME NULL AFTER date_of_death,
                ADD COLUMN IF NOT EXISTS spouse_name VARCHAR(150) NULL AFTER cause_of_death,
                ADD COLUMN IF NOT EXISTS father_name VARCHAR(150) NULL AFTER spouse_name,
                ADD COLUMN IF NOT EXISTS mother_maiden_name VARCHAR(150) NULL AFTER father_name,
                ADD COLUMN IF NOT EXISTS registration_type VARCHAR(20) NOT NULL DEFAULT 'full_service' AFTER service_scope,
                ADD COLUMN IF NOT EXISTS wake_start DATETIME NULL,
                ADD COLUMN IF NOT EXISTS wake_end DATETIME NULL,
                ADD COLUMN IF NOT EXISTS informant_name VARCHAR(150) NULL,
                ADD COLUMN IF NOT EXISTS informant_relationship VARCHAR(30) NULL,
                ADD COLUMN IF NOT EXISTS informant_contact VARCHAR(50) NULL,
                ADD COLUMN IF NOT EXISTS informant_address TEXT NULL,
                ADD COLUMN IF NOT EXISTS burial_place VARCHAR(255) NULL,
                ADD COLUMN IF NOT EXISTS burial_datetime DATETIME NULL");
        } catch (Exception $e) {
            error_log('Ensure deceased_registry table error: ' . $e->getMessage());
        }
    }
}
