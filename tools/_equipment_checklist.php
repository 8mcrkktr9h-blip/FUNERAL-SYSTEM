<section class="dr-equipment-package">
    <h4>Equipment Checklist <span>(optional)</span></h4>
    <?php if ($isEdit): ?><div id="editEquipmentPackageExisting" class="dr-equipment-existing" style="display:none;"></div><?php endif; ?>
    <fieldset id="<?php echo $isEdit ? 'editEquipmentPackageForm' : 'equipmentPackageForm'; ?>" class="dr-equipment-fields">
        <p class="dr-equipment-help">Check the equipment needed. Saving this record automatically adds the selected equipment and interment details to Equipment Movement.</p>
        <div id="<?php echo $prefix; ?>equipment_checklist" class="dr-equipment-checklist">
            <?php foreach ($formEquipmentItems as $equipmentItem):
                $equipmentId = (int)$equipmentItem['id'];
                $stock = max(0, (int)($equipmentItem['quantity'] ?? 0));
            ?>
                <div class="dr-equipment-row">
                    <label class="dr-equipment-choice" for="<?php echo $prefix; ?>equipment_check_<?php echo $equipmentId; ?>">
                        <input type="checkbox" id="<?php echo $prefix; ?>equipment_check_<?php echo $equipmentId; ?>" name="equipment_ids[]" value="<?php echo $equipmentId; ?>" onchange="syncEquipmentChecklist('<?php echo $prefix; ?>')" <?php echo $stock === 0 ? 'disabled' : ''; ?>>
                        <span><strong><?php echo htmlspecialchars($equipmentItem['item_name'], ENT_QUOTES, 'UTF-8'); ?></strong><small><?php echo $stock > 0 ? $stock . ' unit(s) in inventory' : 'Out of stock'; ?></small></span>
                    </label>
                    <div class="dr-equipment-quantity">
                        <label for="<?php echo $prefix; ?>equipment_quantity_<?php echo $equipmentId; ?>">Quantity</label>
                        <input class="form-control" type="number" id="<?php echo $prefix; ?>equipment_quantity_<?php echo $equipmentId; ?>" name="equipment_quantities[<?php echo $equipmentId; ?>]" min="1" max="<?php echo max(1, $stock); ?>" step="1" value="1" disabled oninput="syncEquipmentChecklist('<?php echo $prefix; ?>')">
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!$formEquipmentItems): ?><p class="dr-equipment-help">No equipment registered yet. Add equipment in Inventory to make it available here.</p><?php endif; ?>
        </div>
        <p id="<?php echo $prefix; ?>equipment_selection_summary" class="dr-equipment-help" aria-live="polite">No equipment selected.</p>
        <div class="dr-grid">
            <div class="form-group">
                <label for="<?php echo $prefix; ?>interment_start">Interment Start</label>
                <input class="form-control" type="datetime-local" name="interment_start" id="<?php echo $prefix; ?>interment_start" onchange="syncEquipmentChecklist('<?php echo $prefix; ?>')">
            </div>
            <div class="form-group">
                <label for="<?php echo $prefix; ?>interment_end">Interment End</label>
                <input class="form-control" type="datetime-local" name="interment_end" id="<?php echo $prefix; ?>interment_end" onchange="syncEquipmentChecklist('<?php echo $prefix; ?>')">
            </div>
        </div>
        <div class="form-group">
            <label for="<?php echo $prefix; ?>equipment_delivery_location">Interment Location</label>
            <input class="form-control" type="text" name="equipment_delivery_location" id="<?php echo $prefix; ?>equipment_delivery_location" maxlength="255" placeholder="Cemetery, chapel, or complete venue address">
        </div>
        <p class="dr-equipment-help">Start, end, and location are required when equipment is selected. Times are local (Philippines).</p>
    </fieldset>
</section>
