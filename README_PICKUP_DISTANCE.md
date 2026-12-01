# Pick-up distance and retrieval fee (free maps)

In **Pick-up Reservation → Deceased Pick-up Details**, staff search the address or pin it on the map. The one-way
driving distance from St. Peter Chapel is computed automatically, and the retrieval fee follows from it.
All services are free, and none needs a credit card:

| Part | Service | Key |
|---|---|---|
| Map and pin | OpenStreetMap tiles + Leaflet | none |
| Address search (Philippines) | OpenStreetMap Nominatim, via `api/geocode.php` | none |
| Driving distance | OpenRouteService, via `api/get_distance.php` | free key |

## Setup (3 steps)

1. **Chapel location.** In `config/config.php`, set `CHAPEL_LAT` and `CHAPEL_LNG`.
   Right-click the chapel in Google Maps; the first line of the menu is the coordinates (click it to copy).

2. **Free OpenRouteService key.**
   1. Go to <https://openrouteservice.org/dev/#/signup> and sign up with an email (no card).
   2. Confirm the email, log in, open **Dashboard → Tokens**, choose the **Standard** (free) token type,
      give it a name (e.g. `FIS`) and click **Create Token**.
   3. Copy the key.

3. **Save the key.** Copy `config/secrets.example.php` to `config/secrets.php` and set:

   ```php
   define('ORS_API_KEY', 'paste-the-openrouteservice-key-here');
   ```

   The key is used only by PHP and never sent to the browser. Don't share `secrets.php`.

Free limits: OpenRouteService allows about 2,000 distance checks per day. Address search is kept to one request per second
(Nominatim's rule), and repeat searches are reused.

## How the form behaves

- Type the address: after a short pause, Philippine suggestions appear. Choose one with the mouse or with ↑ ↓ Enter.
  It fills the address, drops the pin and computes the km.
- **Not found?** OpenStreetMap doesn't know many puroks or sitios. Click the map or drag the pin to the exact spot.
  The km is computed from the pin.
- **Address Details / Landmark** is free text for the record (purok, sitio, house, landmark).
- **Distance** fills in automatically but stays editable. Typing a value recomputes the fee at once.
  Moving the pin again replaces it with the computed km.
- **Retrieval Fee** is read-only, with a breakdown (base fee, excess km × rate, total).
- If anything fails, the status line says "Couldn't compute distance. Enter km manually." and the km can be typed.
  A pin dropped far from any road says so ("Move it closer to a road").

## Fee rule

**Management → Pick-up Contract Settings**: flat fee (₱3,500), included km (25), excess rate per km (₱200),
optional minimum, and round trip. Excess km rounds **up**: 31.4 km gives 7 excess km, so ₱3,500 + 7 × ₱200 = **₱4,900**.
The same rule (`computePickupFee()` in `includes/pickup_contract_schema.php`) runs in the form, in `api/get_distance.php`,
and again when the reservation is saved. The fee sent by the browser is never used.

## Database

`sql/migrate_pickup_distance.sql` adds `pickup_lat`, `pickup_lng` and `address_details` to `pickup_contracts`
(`distance_km` already existed). These are also added automatically on first use.
