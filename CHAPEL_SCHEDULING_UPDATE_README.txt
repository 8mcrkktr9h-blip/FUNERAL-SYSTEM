Chapel Scheduling and Occupancy Monitoring Update

This update enhances the existing Scheduling page and retains its current
navigation, layout, styles, and modal components.

Database migration
------------------
The Scheduling page and chapel APIs add the two nullable schedule interval
columns and the additive extension-history table when first used. Existing
schedule intervals are backfilled using the reservation time and registered
chapel duration. The equivalent safe SQL migration is:

  sql/migrate_chapel_scheduling_monitoring.sql

Back up the database before deployment and test the migration against a copy.
No existing tables or records are deleted.

Changed files
-------------
pages/scheduling.php
  Adds schedule start/end controls, live availability warnings, monitoring
  details, calendar event filtering, lightweight status polling, and a clickable
  chapel map with a live room-details modal and duration progress display.
  The monthly calendar uses compact Room A/Room B occupancy markers, date-range
  coverage, filters for every configured room plus All Rooms, and a scrollable
  selected-date schedule list with a complete schedule-details modal. Room A
  stays green and Room B blue; other configured rooms receive distinct marker
  colors.
classes/Schedule.php
  Checks interval overlaps and serializes direct schedule updates.
classes/Chapel.php
  Computes occupancy from check-in/check-out records, flags overdue occupancy,
  stores extension history, and reports the next/most recent schedule including
  the time range and extension metadata required for completed room details.
api/schedules.php
  Validates schedule ranges, prevents conflicts during creation and editing,
  and requires authentication for schedule reads.
api/chapel_action.php
  Validates occupancy actions and records approved extensions with audit data.
api/chapel_monitor.php
  Authenticated JSON endpoint for chapel status polling and month-overlapping
  schedule intervals; canceled bookings are excluded from occupancy dates.
api/chapel_details.php
  Authenticated room-specific data endpoint for occupancy, check-in/out,
  upcoming reservation, and Asia/Manila time monitoring details. Database
  DATETIME values are interpreted as Asia/Manila without changing the global
  application timezone.
api/schedule_availability.php
  Authenticated date/time conflict and existing-reservation lookup.
includes/chapel_schedule_schema.php
  Additive runtime schema upgrade and datetime validation helper.
sql/migrate_chapel_scheduling_monitoring.sql
  Safe standalone database migration.
tests/chapel_schedule_validation.php
  Datetime input validation test.
tests/chapel_schedule_database.php
  Temporary-table MariaDB overlap, occupancy, extension, and approval test.

Testing
-------
Run:
  C:\xampp\php\php.exe tests\chapel_schedule_validation.php
  C:\xampp\php\php.exe tests\chapel_pricing.php
  C:\xampp\php\php.exe tests\chapel_schedule_database.php

The database overlap test uses connection-local temporary tables and does not
modify persisted application records.

Create/edit/cancel/check-in/check-out/extension and concurrent booking scenarios
must still be verified end-to-end against a staging MySQL/MariaDB database.
Admin and Head Manager extensions are applied directly; other authorized
reservation staff submit extension requests through the existing schedule
approval workflow. Approved extensions update the expected checkout time and append to
the extension history.
