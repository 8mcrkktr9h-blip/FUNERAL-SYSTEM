FIS AUTOMATIC AT-NEED FIELDS

1. Back up your existing database and project.
2. Import SQL_AUTO_CASKET_TYPE.sql in phpMyAdmin for fis_main.
3. Replace the project files (or the three changed PHP files).
4. In Package Management, EDIT each package and set the verified Casket Type (e.g. Wood, Metal Casket). Save.
5. During Deceased Registry registration, selecting a package fills the read-only Casket Type and calculated contract price.
6. Contract Number is automatically generated when registration is successfully saved, and preserved on edit.
7. Contract price is recalculated on the server; existing package, chapel and custom items billing logic is preserved.

NOTES:
- Casket types are NOT inferred from package names or automatically populated; the administrator must configure them once.
- This migration does not overwrite existing service package records or historical deceased records.
- Registration requires a configured casket type for At-Need packages.
- This code passed PHP syntax checks but has not been tested against a live database.
- Review the existing chapel rate preview and package approval workflow before production use.
