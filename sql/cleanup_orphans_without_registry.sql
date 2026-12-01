-- Removes everything that is no longer connected to a deceased_registry record.
-- Backup taken first: sql/backup_before_orphan_cleanup_2026-10-23.sql
START TRANSACTION;

-- Reservations with no registry record.
CREATE TEMPORARY TABLE orphan_res AS
SELECT r.id FROM reservations r
WHERE NOT EXISTS (SELECT 1 FROM deceased_registry dr WHERE dr.reservation_id = r.id);

-- Billing accounts whose registry is gone and whose reservation (if any) is orphaned.
CREATE TEMPORARY TABLE orphan_bill AS
SELECT b.id FROM billing_transactions b
WHERE NOT EXISTS (SELECT 1 FROM deceased_registry dr WHERE dr.id = b.deceased_registry_id)
  AND (b.reservation_id IS NULL OR b.reservation_id IN (SELECT id FROM orphan_res));

CREATE TEMPORARY TABLE orphan_sched AS
SELECT s.id FROM schedules s
WHERE NOT EXISTS (SELECT 1 FROM deceased_registry dr WHERE dr.id = s.registry_id)
  AND (s.reservation_id IS NULL OR s.reservation_id IN (SELECT id FROM orphan_res));

CREATE TEMPORARY TABLE orphan_mov AS
SELECT m.id FROM equipment_movements m
WHERE NOT EXISTS (SELECT 1 FROM deceased_registry dr WHERE dr.id = m.deceased_registry_id)
  AND (m.reservation_id IS NULL OR m.reservation_id IN (SELECT id FROM orphan_res));

CREATE TEMPORARY TABLE orphan_pkg AS
SELECT p.id FROM equipment_movement_packages p
WHERE NOT EXISTS (SELECT 1 FROM deceased_registry dr WHERE dr.id = p.deceased_registry_id)
  AND (p.reservation_id IS NULL OR p.reservation_id IN (SELECT id FROM orphan_res));

-- Put equipment that is still out back into stock before its movements go.
UPDATE inventory_items i
JOIN (SELECT m.inventory_id, SUM(m.quantity) qty FROM equipment_movements m
      WHERE m.id IN (SELECT id FROM orphan_mov) AND m.status <> 'returned'
      GROUP BY m.inventory_id) o ON o.inventory_id = i.id
SET i.quantity = i.quantity + o.qty;

DELETE FROM chapel_schedule_extensions WHERE schedule_id IN (SELECT id FROM orphan_sched);
DELETE FROM schedule_change_requests  WHERE schedule_id IN (SELECT id FROM orphan_sched);
DELETE FROM schedules                 WHERE id IN (SELECT id FROM orphan_sched);

DELETE FROM billing_audit_log   WHERE billing_transaction_id IN (SELECT id FROM orphan_bill);
DELETE FROM billing_payments    WHERE billing_transaction_id IN (SELECT id FROM orphan_bill);
DELETE FROM billing_transactions WHERE id IN (SELECT id FROM orphan_bill);

DELETE FROM equipment_condition_recoveries WHERE inspection_id IN
    (SELECT id FROM equipment_return_inspections WHERE movement_id IN (SELECT id FROM orphan_mov));
DELETE FROM equipment_return_inspections WHERE movement_id IN (SELECT id FROM orphan_mov);
DELETE FROM equipment_movements          WHERE id IN (SELECT id FROM orphan_mov);
DELETE FROM equipment_movement_package_items  WHERE package_id IN (SELECT id FROM orphan_pkg);
DELETE FROM equipment_movement_package_events WHERE package_id IN (SELECT id FROM orphan_pkg);
DELETE FROM equipment_movement_packages       WHERE id IN (SELECT id FROM orphan_pkg);

DELETE FROM equipment_pickup_assignments        WHERE deceased_registry_id NOT IN (SELECT id FROM deceased_registry);
DELETE FROM equipment_return_pickup_assignments WHERE deceased_registry_id NOT IN (SELECT id FROM deceased_registry);
DELETE FROM deceased_service_equipment WHERE deceased_registry_id NOT IN (SELECT id FROM deceased_registry);
DELETE FROM deceased_custom_items      WHERE deceased_registry_id NOT IN (SELECT id FROM deceased_registry);

DELETE FROM fleet_trips WHERE NOT EXISTS (SELECT 1 FROM deceased_registry dr WHERE dr.id = fleet_trips.deceased_id)
  AND (reservation_id IS NULL OR reservation_id IN (SELECT id FROM orphan_res));
DELETE FROM pickup_contracts WHERE NOT EXISTS (SELECT 1 FROM deceased_registry dr WHERE dr.id = pickup_contracts.registry_id)
  AND (reservation_id IS NULL OR reservation_id IN (SELECT id FROM orphan_res));

DELETE FROM notification_reads WHERE notification_id IN
    (SELECT id FROM notifications WHERE reservation_id IN (SELECT id FROM orphan_res));
DELETE FROM notifications                WHERE reservation_id IN (SELECT id FROM orphan_res);
DELETE FROM chapel_time_records          WHERE reservation_id IN (SELECT id FROM orphan_res);
DELETE FROM reservation_acknowledgments  WHERE reservation_id IN (SELECT id FROM orphan_res);
DELETE FROM reservation_change_requests  WHERE reservation_id IN (SELECT id FROM orphan_res);
DELETE FROM reservation_history          WHERE reservation_id IN (SELECT id FROM orphan_res);
DELETE FROM revenue_records              WHERE reservation_id IN (SELECT id FROM orphan_res);
DELETE FROM reservations                 WHERE id IN (SELECT id FROM orphan_res);

COMMIT;
