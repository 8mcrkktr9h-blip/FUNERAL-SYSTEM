FIX: Select Package dropdown shows no packages

Root cause: The latest FIS code queried service_packages.casket_type even
when the optional SQL migration was not yet imported. The SQL error was caught
silently, resulting in an empty package list.

This fix:
- Detects whether casket_type exists.
- Loads all active packages regardless of whether the optional migration ran.
- Logs unexpected SQL failures in the PHP error log.
- Uses a safe fallback for package price lookup during registration.
- Keeps the existing FIS UI unchanged.

IMPORTANT:
To enable automatic Casket Type, import FIS_main/SQL_AUTO_CASKET_TYPE.sql
once, then configure each package's casket type in Package Management.
Without that migration, packages can be selected but Casket Type remains blank.

Install:
1. Back up your database and project.
2. Replace FIS_main/pages/deceased_registry.php from the patch,
   or deploy the full system ZIP.
3. Refresh browser (Ctrl+F5).
4. Verify active packages appear in the dropdown.
5. Test saving an At-Need registration.

Validation: PHP syntax checked, live database not tested.
