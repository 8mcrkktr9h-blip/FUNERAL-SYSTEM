FIS COMPLETE PROJECT BUNDLE — 2026-10-21

SOURCE: Existing FIS_main(2).zip project plus previously generated PHP changes.

UPDATED FILES:
- pages/service_packages.php (chapel-rule configuration patch)
- pages/deceased_registry.php (conditional chapel integration patch)
- includes/dynamic_chapel_benefits.php (chapel rate calculation helper)
- pages/inventory.php (consumable / non-consumable tabs)

OPTIONAL SQL (NOT automatically executed):
- sql/optional_updates/FIS_dynamic_chapel_rules.sql
- sql/optional_updates/FIS_viewing_equipment_combined_30_with_control_numbers.sql
- sql/optional_updates/FIS_13_packages_hearse.sql

INSTALL:
1. BACK UP current PHP project and database.
2. Extract the ZIP into a NEW testing folder, not over production.
3. Configure database settings to match the test environment.
4. Review SQL migrations and import only the ones needed on a test database.
5. Test registration, package editing, chapel eligibility, billing and inventory.

LIMITATIONS:
- This is a complete project-file bundle, NOT a fully validated or production-ready system.
- Earlier patch only implements some dynamic chapel behavior; not all general conditional service configurations.
- PHP lint verifies syntax, not runtime/database correctness.
- Existing database is not included; existing project SQL scripts remain in the project.
- Do not assume the optional SQL files are safe to run twice without checking the actual schema.
