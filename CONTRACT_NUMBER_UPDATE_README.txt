Automatic Contract Number update

UPDATED FILE: FIS_main/pages/deceased_registry.php

- Generates CNT-YYYY-000001 from the saved deceased_registry primary key after successful creation.
- Generation occurs inside the registration transaction; no duplicate-prone MAX()+1.
- Existing contract number preserved on edit.
- Existing package/chapel/custom-item contract price calculation retained.
- Does not guess casket type: service_packages table has no casket_type column.
- Existing historical records left unchanged.

INSTALL:
1. Back up current files and fis_main database.
2. Replace project folder or just the updated PHP file.
3. Test new registration and editing, including two concurrent registrations.
4. No SQL migration required for contract number generation.

VALIDATION: PHP syntax check passed. Live database workflow not tested.
