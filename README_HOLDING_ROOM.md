# Holding room and wake-end lock

A **holding room** is a temporary room where a family waits for a chapel. It is never booked like a chapel.
It is used only when:

- **All chapels are full** when the deceased arrives (`reason = all_full`). The family waits for the chapel that frees up first.
- **The family wants a specific chapel that is occupied** and chooses to wait for it, even though other chapels are free (`reason = preferred_occupied`).

If the wanted chapel is free, or the family accepts another free chapel, staff book it directly as before.

## Setup

1. **Back up the database** (phpMyAdmin → Export, or `mysqldump -u root fis_main > backup.sql`). Test on a copy first if you have one.
2. Run `sql/migrate_holding_room.sql` (phpMyAdmin → SQL). It only adds columns, a table and two billing enum values; no existing rows change.
   The same steps also run automatically the first time Scheduling, the Deceased Registry or Service Management loads.
3. Create the holding room(s): **Service Management → Chapel Rooms → Add Room**, set **Room Type = Holding room**.
   An existing room can be switched in **Edit** (not while it has bookings, or while a family waits in it).
4. Optional: change the settings in `config/config.php`:

| Setting | Default | Meaning |
|---|---|---|
| `HOLDING_CLEANING_BUFFER_MINUTES` | 60 | Turnover time between the current wake's end and the transfer |
| `HOLDING_MAX_HOURS` | 48 | Longest allowed wait; a longer wait is not offered |
| `WAKE_END_LOCK_HOURS` | 48 | With a family waiting, the current wake's end locks this close to it |
| `HOLDING_RATE_MODE` | `free` | `free`, `hourly`, or `daily` (per started 24 hours) |
| `HOLDING_RATE_AMOUNT` | 0 | Pesos per hour / day when not free |

5. Schedule the finalizer every 15–30 minutes (it also runs every time the chapel monitor refreshes):

   **Windows Task Scheduler**: Action = *Start a program*
   - Program: `C:\xampp\php\php.exe`
   - Arguments: `C:\xampp\htdocs\FIS_main\tools\finalize_wake_ends.php`
   - Trigger: daily, repeat every 15 minutes indefinitely

   **Linux cron**: `*/15 * * * * php /path/to/FIS_main/tools/finalize_wake_ends.php`

## How it works

**Registering** (Deceased Registry, Chapel and Chapel Only): after the chapel and dates are chosen, if the chapel is taken the form shows:
- *Choose*: the other free chapels, **or** "Wait in holding for Room A", with the current wake's end, whether it is **FINAL** or **TENTATIVE**, the expected transfer time and the wait.
- *All full*: the next available start, **or** "Wait in holding for <the chapel that frees first>".
- If the current wake ends within 2 days, a warning asks staff to confirm first: *"Kung i-hold ninyo ang Room A, ma-lock na ang end sa kasamtangang pamilya (…) ug dili na sila maka-extend."*

Saving creates a `holding_assignments` row. Expected transfer = the current wake's end + cleaning buffer.

**Status**: `holding` → `confirmed` (the current wake's end is locked; the family's own chapel booking is created) → `transferred` (staff press **Mark transferred**; the family is checked in). `holding` or `confirmed` can become `cancelled`.

**Chapel monitor** (Scheduling → Chapel availability): holding rooms appear under the chapels with the waiting family, the chapel they wait for, the expected transfer and FINAL/TENTATIVE, plus **Mark transferred**, **Switch to available chapel** and **Cancel hold**.

**Extending a wake** (the 2-day lock):
- Nobody waiting for that chapel: extensions work as before (only the next-booking conflict check).
- A family waiting and **more than 2 days** left: allowed; their transfer time moves and staff are notified.
- A family waiting and **2 days or less** left, or the end already finalized: refused with *"Dili na ma-extend: naay pamilya nga naghulat ug finalized na ang wake end."*
- An **Admin** can override in an emergency with a required reason. The waiting family's booking moves by the same amount, and the extension is logged with `is_override = 1`.

**Finalizer** (`tools/finalize_wake_ends.php`, safe to run repeatedly):
1. Locks (`end_finalized = 1`) only wakes that a family waits on and that end within 2 days. Wakes nobody waits on are never locked.
2. Books the waiting family's chapel from that end + buffer, sets the hold to `confirmed`, and notifies staff: *"Confirmed na ang Room A para sa pamilya X, transfer …"*.

**Billing**: with `HOLDING_RATE_MODE` = `hourly` or `daily`, holding time (arrival → transfer, switch or cancel) posts to the case's account as a *Holding room* line, the same way extensions post.

## Files

- `sql/migrate_holding_room.sql`, `includes/holding_schema.php`: schema
- `classes/HoldingAssignment.php`: holds, wake-end lock, finalizer, billing
- `classes/Chapel.php`: `decidePlacement()`, holding rooms skipped by `getAvailable()` / `countBookable()` / `getNextAvailableStart()`, holding slots in `findConflicts()`, lock rule in `extendSchedule()`
- `classes/Schedule.php`: the lock rule for approved or edited extensions
- `api/holding.php`: `decide`, `list`, `transfer`, `cancel`, `switch`
- `tools/finalize_wake_ends.php`: cron job
- `tests/holding_room.php`: `php tests/holding_room.php` (uses temporary tables only)
