-- Billing line items that use stock now tag their inventory_log rows with the billing account,
-- so Reports can tell whether the usage still belongs to a deceased registry record.
DELIMITER $$

DROP TRIGGER IF EXISTS trg_item_after_insert$$
CREATE TRIGGER trg_item_after_insert AFTER INSERT ON billing_transaction_items FOR EACH ROW
BEGIN
  IF NEW.inventory_item_id IS NOT NULL THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` - NEW.quantity
      WHERE `id` = NEW.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `reference_type`, `reference_id`, `created_at`)
      VALUES (
        NEW.inventory_item_id,
        'order',
        -NEW.quantity,
        (SELECT `processed_by` FROM `billing_transactions` WHERE `id` = NEW.billing_transaction_id),
        CONCAT('Auto-deducted for Billing Transaction #', NEW.billing_transaction_id),
        'billing_transaction',
        NEW.billing_transaction_id,
        NOW()
      );
  END IF;

  UPDATE `billing_transactions`
    SET `total_amount` = (
      SELECT COALESCE(SUM(`subtotal`), 0)
      FROM `billing_transaction_items`
      WHERE `billing_transaction_id` = NEW.billing_transaction_id
    )
    WHERE `id` = NEW.billing_transaction_id;
END$$

DROP TRIGGER IF EXISTS trg_item_after_update$$
CREATE TRIGGER trg_item_after_update AFTER UPDATE ON billing_transaction_items FOR EACH ROW
BEGIN
  IF OLD.inventory_item_id IS NOT NULL AND NEW.inventory_item_id = OLD.inventory_item_id THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` + (OLD.quantity - NEW.quantity)
      WHERE `id` = NEW.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `reference_type`, `reference_id`, `created_at`)
      VALUES (
        NEW.inventory_item_id,
        'adjustment',
        (OLD.quantity - NEW.quantity),
        (SELECT `processed_by` FROM `billing_transactions` WHERE `id` = NEW.billing_transaction_id),
        CONCAT('Quantity adjusted on Billing Transaction #', NEW.billing_transaction_id),
        'billing_transaction',
        NEW.billing_transaction_id,
        NOW()
      );
  END IF;

  UPDATE `billing_transactions`
    SET `total_amount` = (
      SELECT COALESCE(SUM(`subtotal`), 0)
      FROM `billing_transaction_items`
      WHERE `billing_transaction_id` = NEW.billing_transaction_id
    )
    WHERE `id` = NEW.billing_transaction_id;
END$$

DROP TRIGGER IF EXISTS trg_item_after_delete$$
CREATE TRIGGER trg_item_after_delete AFTER DELETE ON billing_transaction_items FOR EACH ROW
BEGIN
  IF OLD.inventory_item_id IS NOT NULL THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` + OLD.quantity
      WHERE `id` = OLD.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `reference_type`, `reference_id`, `created_at`)
      VALUES (
        OLD.inventory_item_id,
        'adjustment',
        OLD.quantity,
        NULL,
        CONCAT('Stock restored — line item removed from Billing Transaction #', OLD.billing_transaction_id),
        'billing_transaction',
        OLD.billing_transaction_id,
        NOW()
      );
  END IF;

  UPDATE `billing_transactions`
    SET `total_amount` = (
      SELECT COALESCE(SUM(`subtotal`), 0)
      FROM `billing_transaction_items`
      WHERE `billing_transaction_id` = OLD.billing_transaction_id
    )
    WHERE `id` = OLD.billing_transaction_id;
END$$

DELIMITER ;

-- Tag the rows the old triggers already wrote (the account number is in the note).
UPDATE inventory_log
SET reference_type = 'billing_transaction',
    reference_id = CAST(SUBSTRING_INDEX(notes, '#', -1) AS UNSIGNED)
WHERE reference_type IS NULL AND notes LIKE '%Billing Transaction #%';
