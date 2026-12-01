<?php
function ensureDeceasedCustomItemsTable(PDO $pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS deceased_custom_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        deceased_registry_id INT NOT NULL,
        item_name VARCHAR(255) NOT NULL,
        description TEXT NULL,
        quantity INT UNSIGNED NOT NULL DEFAULT 1,
        unit VARCHAR(50) NOT NULL DEFAULT 'pcs',
        price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY deceased_custom_items_registry (deceased_registry_id),
        CONSTRAINT fk_deceased_custom_items_registry
            FOREIGN KEY (deceased_registry_id) REFERENCES deceased_registry(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function replaceDeceasedCustomItems(PDO $pdo, $registryId, $items) {
    $pdo->prepare('DELETE FROM deceased_custom_items WHERE deceased_registry_id = ?')->execute([(int)$registryId]);
    $insert = $pdo->prepare('
        INSERT INTO deceased_custom_items (deceased_registry_id, item_name, description, quantity, unit, price)
        VALUES (?, ?, ?, ?, ?, ?)
    ');
    foreach ($items as $item) {
        $insert->execute([
            (int)$registryId,
            $item['item_name'],
            $item['description'],
            $item['quantity'],
            $item['unit'],
            $item['price'],
        ]);
    }
}
