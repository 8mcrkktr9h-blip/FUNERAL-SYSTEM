FIS Conditional Chapel Accommodation — Integrated Update

1. BACK UP the original project and fis_main database.
2. Import FIS_dynamic_chapel_rules.sql if not previously installed.
3. Import sql/optional_updates/FIS_dynamic_chapel_senior_rate.sql.
4. Use the included FIS_main folder in a staging environment first.
5. In Package Management, configure multiple rooms individually. Each room gets a rate type and benefit days; prices are read from Rooms Management.
6. During registration, selecting a chapel activates the matching configured rule. Senior room-rate classification is read from registration; extension days use senior daily rate for senior selection, otherwise regular daily rate.

IMPORTANT: Senior pricing requires independent verification of legal eligibility. This patch does not validate senior IDs or legal eligibility. Do not deploy to production without testing the complete registration/reservation/invoice workflow, including package charge_mode included vs additional and historical price snapshots.
