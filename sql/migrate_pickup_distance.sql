-- Pick-up distance from Google Maps (README_PICKUP_DISTANCE.md). Additive; back up first.
-- distance_km already exists on pickup_contracts (mileage pricing); the IF NOT EXISTS keeps this safe.
-- The same columns are also added automatically by includes/pickup_contract_schema.php.
ALTER TABLE pickup_contracts
    ADD COLUMN IF NOT EXISTS pickup_lat DECIMAL(10,7) NULL,
    ADD COLUMN IF NOT EXISTS pickup_lng DECIMAL(10,7) NULL,
    ADD COLUMN IF NOT EXISTS address_details VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS distance_km DECIMAL(8,2) NULL;
