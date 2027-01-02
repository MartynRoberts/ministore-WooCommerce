# WooCommerce migration progress

## Phase 1 completed on 30 December 2026

The isolated clone at `32d12b6` has no remote. Its application matches
`8c3604a02ffc482ed405b7e6436dceb56bf4bf2d`. Only the README and migration plan
differed at HEAD. Next.js generated the root AGENTS.md during development.
No storefront code, styling, dependencies or original repositories changed.

### Local acceptance checks

Used Node 24.15.0, npm 12.2.1 and the locked Next.js 16.4.6 on Windows.
For a clean replay, use this clone without inherited environment files.
Unset `DATABASE_URL` and `NEXT_PUBLIC_UMAMI_WEBSITE_ID`, set a throwaway
`MINISTORE_ADMIN_PASSWORD`, use a fresh `MINISTORE_DB_PATH` under `.data/`
and set `NEXT_PUBLIC_SITE_URL` to `http://localhost:3000`. Set
`NEXT_TELEMETRY_DISABLED` and `STORYBOOK_DISABLE_TELEMETRY` to 1.

| Command | Observed result |
| --- | --- |
| `npm ci --no-audit --no-fund` | 902 packages installed. npm skipped install hooks for esbuild and @parcel/watcher. |
| `npm run lint` | Passed, including a rerun with the replay script. |
| `npm run test:ci` | 42 server and 31 Jest tests passed. Coverage in `coverage/`. |
| `npm run build` | Compiled, type checked and generated 19 static pages. |
| `npm run dev -- --hostname 127.0.0.1 --port 3000` | Homepage GET returned HTTP 200. Stopped after the check. |
| `npm run storybook -- --ci --host 127.0.0.1 --no-open --smoke-test` | Storybook 10.6.7 passed startup on port 6006. |
| `npm run test:storybook` | 9 Chromium tests passed in 3 files. |
| `node tests/baseline.mjs` | 3 isolated sessions, 33 PNGs, no page exceptions or document overflow. |

### Replay and evidence

Run the build first. If Chromium is missing, run `npx playwright install chromium`.
The replay starts its own production server on an ephemeral loopback port,
creates a new SQLite database and prints its unique output directory.
Keep the database and logs local. The accepted run is in
`.data/baseline-SFylr1/` with `results.json` and `<width>-<scenario>.png`.
The previous complete run in `.data/baseline-eQBUE2/` preceded date masking
and the extra size, order count and supplier request assertions.

Each of 1440×900, 390×844 and 320×844 covers the following sequence.
Screenshots are full page except for the open drawer.

1. `home`, `suggestions` for mascara and `filtered` for beauty sorted low to high.
2. `simple` product 1, then `favourites` after saving it and navigating.
3. `clothing` product 83 with size M selected, `drawer` confirming M and `basket`.
4. `checkout`, `confirmation` and `history`. Each session made two uncached
   supplier reads and saw exactly one matching simulated paid order for
   £33.49 (£29.99 plus £3.50 standard delivery).

The test process serves the 194-product snapshot with 20 synthetic units per
product. Browser routing supplies a fixed SVG for CDN images. Local hero and
category images remain intact. Screenshots mask delivery details, greetings,
references and event timestamps. The history screenshot substitutes a fixed
display date after verifying the row. Actual order records are unchanged.

### Baseline limitations and failed attempts

- The sandbox denied live DummyJSON requests. Build and dev used the existing
  fallback. The replay verifies simulated checkout against a controlled supplier.
  Live supplier availability and remote image fidelity remain unverified.
- Dev warned that hero quality 70 is outside the configured image qualities.
  Vite warned about future native config loading. Neither blocked these checks.
- The initial Storybook UI launch failed when esbuild could not read a parent
  directory. The smoke test passed outside the sandbox. The interaction suite
  ran separately. No manual Storybook visual review was performed.
- The first replay used the wrong internal redirect port and an ambiguous
  confirmation heading. The runner now passes the bound port to Next and
  checks the level-one heading. Both subsequent journeys passed at all widths.

## Phase 2 completed on 30 December 2026

The [local setup instructions](../README.md#local-woocommerce-development)
apply to the WooCommerce clone only. No Next.js routes, shopping logic,
components, styles or source repositories changed.

### Environment and isolation

Ports 3000 and 8898 were free before provisioning. Started Docker Desktop
and checked existing containers and volumes before setup. Docker Engine
29.6.1 and Compose 5.3.0 used project `wp-env-ministore-woocommerce-d89e43d9`
with its own `_mysql` and `_user-home` volumes. Only this project's three
services were running after restart. Docker reported `127.0.0.1:8898->80/tcp`
and no published database or CLI ports. Next.js keeps port 3000.

Pinned wp-env 12.4.1 in the npm lockfile and WordPress 7.2 and WooCommerce
11.4.2 in `.wp-env.json`. The image digests in `commerce/docker.mjs` yielded
PHP 8.3.38, WP-CLI 3.0.1 and MariaDB 12.3.4. Generated Compose files live in
`.data/commerce/wp-env/<project>/`. Git ignores local credentials, mail and
generated files. No reset command, payment service or fulfilment service
was introduced.

### Acceptance checks

| Command or check | Observed result |
| --- | --- |
| `npm run commerce:setup` | Fresh project and volumes, UK shop initialised and local administrator password generated. |
| `wp plugin list --skip-update-check` in the project CLI | WooCommerce 11.4.2 active, local isolation must-use plugin loaded, Akismet and Hello inactive. |
| `npm run commerce:verify` before and after restart | Authenticated admin Plugins page HTTP 200. Store API v1 products HTTP 200 with zero products, cart HTTP 200 with zero items and GBP total 0. |
| Same verification | Pretty permalinks and published Shop 5, Cart 6, Checkout 7 and My account 8. GB base, required postcode, optional county, GBP with two decimals and guest checkout passed. |
| Same verification | WordPress HTTP probe intercepted locally, tracking and webhook delivery disabled. Synthetic mail read back from ignored local capture outside the document root. |
| `npm run commerce:stop` then `npm run commerce:start` | No project containers running after stop. Start resumed the existing shop. |
| `npm run commerce:setup` again then `npm run commerce:seed` | Both preserved the shop. A draft page created via WP-CLI before stop retained ID 10, title and draft status. No duplicate required pages. Moved only the test draft to trash afterwards. |
| `npm run lint`, `npx tsc --noEmit`, `npm run test:ci` | Passed. 42 server and 31 Jest tests. Local test output in `.data/commerce/tests.log`. |

### Troubleshooting and limits

- The first draft creation exhausted the default 128 MB PHP limit. Both
  fixture PHP services now mount `commerce/local.ini` with 384 MB. Retest passed.
- First installation logged a WooCommerce early translation notice. The
  admin, settings and API checks passed. Mail and HTTP interception apply to
  WordPress APIs. This is not a network firewall.
- Node 24.15.0 and npm 12.2.1 ran these checks. npm warned that transitive
  Playground packages require Node 24.18+. Use the README version for new
  installs. Only the Docker runtime was exercised.
- The storefront remains on the Phase 1 provider. No visual changes were made
  and screenshots were not recaptured. The empty catalogue is intentional.

## Phase 3 completed on 30 December 2026

The local WP-CLI importer uses WooCommerce CRUD. It matches existing records
by `_mini_source_id` and `_mini_size`, checks parentage and refuses duplicate
identities or conflicting new SKUs. The original route is in `_mini_path`.
Decimal strings are padded to two places and checked against Store API pence.
The synthetic stock and sale cases live in `commerce/catalogue.mjs`. No
brands, tags, reviews or warranties were added. No storefront code changed.

### Acceptance checks

| Command or check | Observed result |
| --- | --- |
| `npm run commerce:seed` on the Phase 2 shop | 194 distinct source products, 179 simple and 15 variable, plus 60 genuine variations. 254 records created. |
| WP-CLI `wp post update 12 --post_title=MiniStore-Edit-Probe`, second seed, then `wp post get 12 --field=post_title` | Zero new records. Probe title survived. Deep comparison of the two product maps passed. Restored Essence Mascara Lash Princess before verification. |
| `npm run commerce:verify` | All 194 source products and 60 size IDs reconciled across paginated Store API results. Zero additional records. SKUs, permalinks, categories, regular and effective GBP amounts and stock checks passed. Empty cart, isolation and mail checks passed. |
| Same command, synthetic availability | MINI-2 unavailable, MINI-3 maximum one. MINI-83 (Woo 94) sizes S/M/L/XL mapped to 95–98, unavailable/one/five/eight respectively. |
| Same command, authenticated product edit forms | MINI-4 Red Lipstick £12.99 regular and £9.99 sale matched API 1299/999. MINI-83 Blue & Black Check Shirt matched title, SKU and four sizes. Initial comparison failed on equivalent HTML encodings of the ampersand. Normalised both and reran successfully. |
| `npm run lint`, `npx tsc --noEmit`, `npm run test:ci` | Passed, 42 server and 31 Jest tests. Local log in `.data/commerce/phase3-tests.log`. |

### Media review and local evidence

The [DummyJSON licence](https://github.com/Ovi/DummyJSON/blob/master/LICENSE)
covers software. The [product database](https://github.com/Ovi/DummyJSON/blob/master/database/products.json)
links to CDN photos. Redistribution rights for those photos remain unverified.
The original seed used the local WooCommerce placeholder (attachment 4).
The separate `npm run commerce:photos` command copies the photos for local
development. The cache is excluded from Git. WordPress outbound HTTP
remains blocked.

The MiniStore repositories have byte-identical product snapshots. The cache
holds 194 source thumbnails and 474 full-size WebPs. The first full-size
photo is the featured image and subsequent photos follow the source order.
Attachments store the original URL in `_mini_photo_url` for reuse.
Verification checks the Store API image IDs and local responses, comparing
the bytes with the source cache when available.

Ignored report `.data/commerce/first-import.json` preserves the original
identity map. Seed, photo import and verification refresh
`.data/commerce/catalogue.json` with product and attachment IDs.

## Phase 4 completed on 30 December 2026

Used the existing local Phase 3 shop. No Next.js, styling, original
MiniStore or starter changes. See the README for fixture ownership,
delivery and tax assumptions. Run the control separately because it
creates an order on every invocation.

| Command | Observed result |
| --- | --- |
| `npm run commerce:seed` and reruns | Two fictional customers, three hidden products without stock tracking, three coupons and four historical orders. Reruns retained all IDs and created zero new source records. |
| `npm run commerce:control` | Native Woo Store API guest checkout created #750, processing. Woo CRUD confirmed one £99.99 boundary item plus £3.50 Standard, £103.49 due on delivery, COD and no transaction ID. Captured order and customer messages showed the total and the customer message included payment instructions. |
| `npm run commerce:verify` after reseeding | Authenticated admin Orders list showed #746–749. CRUD checked pending, processing, completed and cancelled, each £20 plus £3.50 Standard. Woo Customers report showed one reportable order worth £23.50 per account. Mail probe, HTTP and webhook interception passed. All 194 products, 60 variations, baseline stock and 474 images still matched. Three additional hidden products accounted for separately. |
| `npm run lint`, `npx tsc --noEmit`, `npm run test:ci` | Passed. 42 server and 31 component tests. Ignored log at `.data/commerce/phase4-tests.log`. |

Store API cart checks selected each rate at £99.99 and returned £103.49,
£104.49 and £104.99 respectively. At £100 Standard became free and
Premium and Next-day stayed £4.50 and £5.00. Tax was zero. The expired
coupon and the £100 minimum at £99.99 were rejected. Both valid £5
discounts tested separately at £100 produced £95 plus £3.50 Standard.
Removing each restored free delivery.

The first seed stopped on an unsupported customer setter. Using individual
Woo address setters allowed it to resume. The Customers report initially
showed zero orders until the seed explicitly synced Woo order statistics.
Mail stays in ignored `.data/commerce/mail/messages.jsonl`. No external
payment or fulfilment service was used. The control exercises Woo directly.
The React checkout still uses the original simulator.

## Phase 5 completed on 30 December 2026

The Next.js server now uses Woo Store API products and WordPress media.
The public extension in `commerce/mu-plugins/catalogue.php` maps the
importer's immutable source ID to each Woo product, with tracked stock,
size IDs and prices. Favourites and product paths retain the source ID.
Existing basket line strings remain compatible with saved sessions.
The adapter validates GBP pence, decodes formatted text and rejects
duplicate identities, partial pages and invalid responses. Product
reviews use public display fields only. No ratings were invented for
the unrated fixtures.

### Acceptance checks

Ran in this clone using Node 24.15.0, the existing isolated shop on 8898
with photos imported, and disposable SQLite. npm warned about newer Node
requirements for wp-env dependencies. The shop was already running.

| Command | Observed result |
| --- | --- |
| `npm run lint`, `npm run test:ci` | Passed, 45 server and 31 Jest tests. Includes stock limits, sale prices, HTML, review fields, pagination, admin invalidation and failed reads. |
| `npm run test:storybook` | 9 Chromium tests passed in 3 files. |
| `npm run build` | Compiled, type checked and generated 19 static pages. Catalogue routes and sitemap are dynamic. |
| `node tests/baseline.mjs` | 33 journey screenshots at 1440, 390 and 320 CSS pixels plus an outage screenshot. No page exceptions in the journeys, no document overflow and zero DummyJSON requests with both server and browser access blocked. |
| `node .data/admin5.mjs` (ignored local probe) | Authenticated Woo admin REST edit of MINI-194 appeared in the running Next API. Restored and verified the original title. See `.data/admin5.log`. |

The two public Store API pages returned 100 and 94 visible records.
Five Next API pages at 48 per page reproduced all 194 source IDs in order,
60 sizes and no hidden trading fixtures. Products 2 and 3 had zero and one
unit. Product 4 cost £9.99 against £12.99 regular. Product 83 mapped to
Woo ID 94 and size IDs 95–98 with 0/1/5/8 units. Each session exercised
mascara suggestions, sorted beauty products, a saved favourite, gallery
switching, disabled S, selected M, drawer, basket and a £33.49 simulated
order through history. Checkout now reads Woo afresh, with local
reservations and simulated orders retained until Phase 7.

To repeat the edit, change the title of MINI-194 in Woo admin, reload
`/api/products?page=5&pageSize=48`, check ID 194, restore the original
and reload again. The first probe detected WordPress's curly apostrophe
before making any edit. The comparison and search now handle that
typography. The outage test intercepted server requests to port 8898.
The catalogue API returned 503 and the detail route showed a retry
screen without a price. Restoring access and pressing Try again
returned the original product. The expected error appears in the replay log.

### Visual review and limitations

Compared `.data/woo-lDHSv1/compare-{1440,390,320}.png` with the Phase 1
captures in `.data/baseline-SFylr1/`. Local photos replace the baseline
image stubs. The sale changed the beauty sort order, unavailable options
are disabled and detail pages show stock and SKU. The existing information
card adds 130 pixels to the simple and clothing pages on both mobile
widths. The other 29 page heights matched. No CSS changes were needed.
The expanded replay and machine-readable results are in `.data/woo-fGYzuQ/`.
Keep all SQLite files, credentials and local logs private.

A cold read took about eight seconds locally. The first replay timed out
on a missing revision file. Woo now initialises it on startup, and Next
allows 15 seconds per request. Public products can be reused for 60 seconds
after checking that file. An API-only failure with static files still
reachable can take up to that interval to surface. Checkout bypasses this
cache. The fixture expects tracked stock, mapped products and GBP.
Live reviews were absent, so rating and review mapping used test payloads.

## Phase 6 completed on 30 December 2026

The server-side adapter in `src/features/shop/cart.ts` stores Woo's cart
token in the private session record. The browser receives an opaque
MiniStore cookie, favourites and a validated GBP quote. Cart requests
use no-store and send the token only in a header. Item keys and shipping
rate IDs are resolved from the current cart. Quantities and drawer
feedback update optimistically. Totals wait for Woo. Rejected writes
read back the cart without replaying the mutation.

### Acceptance checks

Used Node 24.15.0, the running isolated fixture on 8898 with photos,
production Next.js on loopback and disposable SQLite.

| Command | Observed result |
| --- | --- |
| `npm run lint`, `npm run test:ci` | Passed. 46 server and 31 component tests, including private token handling, rejection recovery, changed quotes and drawer rollback. |
| `npm run test:storybook` | All 9 Chromium tests passed in 3 files. Vite warned about loading the TypeScript config as CommonJS. |
| `npm run build` | Compiled and type checked. Generated 19 static pages. |
| `node tests/baseline.mjs` | 28 journey screenshots plus outage capture and results.json under `.data/woo-IBhQ3B/`. Zero horizontal overflow, page exceptions or DummyJSON requests. The expected simulated outage recovered on retry. |
| `node .data/admin6.mjs` (ignored local probe) | Changed MINI-194 through authenticated Woo admin REST. Checkout paused for review. Restored and verified both fields. See `.data/admin6.log`. |

The desktop replay kept a £9.99 simple item in a second browser context
while the first held separate M and L lines for MINI-83 after refresh.
Woo rejected an extra M. The subtotal stayed at £59.98. Increasing L and
removing M produced £89.97 then £59.98. Premium gave £64.48. An expired
coupon failed, mini-five gave £59.48 across refresh, and removal restored
£64.48. Replacing the private token with an invalid value in the test
database emptied only that cart. Favourites survived and a new £9.99
basket persisted. This exercised token loss without waiting for expiry.

To repeat the admin check, add two MINI-194 units, record the original
price and stock, then set the regular price to £17.23 and stock to one.
Continue from the unchanged basket. Woo automatically reduced the
quantity to one in this fixture. The first probe expected an unavailable
line, which missed that correction. The storefront now compares the
displayed quote with a fresh read and pauses on changes. The second
click showed £20.73 with Standard delivery. Restore both fields afterwards.

### Visual review and limitations

Compared decoded screenshots against `.data/woo-fGYzuQ/` at 1440, 390
and 320 CSS pixels. Basket pages matched exactly. Outside checkout, the
only differences were the small second gallery thumbnail on desktop
(including behind the drawer) and 12 pixels around the 390 suggestion
panel. No CSS changed. Checkout is shorter by 150, 174 and 218 pixels
respectively because the reservation and payment simulator were replaced
by review and availability messages. Delivery fields and the order
summary retain their existing layout.

The adapter supports the fixture's single GB package, three rate labels,
one coupon at a time and tax-free GBP calculations. Old simulated basket
lines are ignored. The simulator remains server-only for historical tests.
No order was submitted, no local inventory was reserved and confirmation
and history are excluded from this replay. Keep SQLite and local logs private.

## Phase 7 completed on 31 December 2026

The React form keeps the existing delivery, coupon and summary components.
It validates a first and last name, email, street, town and UK postcode
format and uses the same GB address for billing and shipping. There is
no address lookup. Next rechecks the private cart, selected rate, COD
eligibility and reviewed quote. The Store API receives the cart token,
COD method and expected total. The local plugin checks the lines, shipping,
coupon codes and total again before Woo processes the order.

The session record keeps an attempt ID alongside the cart token. A fresh
basket starts a new attempt. The private orders endpoint accepts a
session-derived value in a header and checks its hash against Woo order
metadata. It excludes drafts, other sessions and non-guest or non-COD
orders. Reads bypass shared caches. The fixture uses HPOS and a MariaDB
connection lock to serialise submissions and cancellation for that guest.
Next looks up the attempt before submission and again after a response or
timeout. Only Woo writes orders and inventory. The original simulator is
still available to historical tests. Staff routes lead to Woo admin.

### Acceptance checks

Ran against the isolated shop on port 8898 with Node 24.15.0, local
Chromium, production Next.js on loopback and disposable SQLite.

| Command | Observed result |
| --- | --- |
| `npm run commerce:start` | Existing shop preserved, 194 products, 474 photos and no new catalogue records. |
| `npm run lint`, `npx tsc --noEmit`, `npm run build` | Passed. Next generated 19 static pages. |
| `npm run test:ci` | 47 server and 31 Jest tests passed. Includes invalid details, changed totals, unavailable COD, a lost response and retry. |
| `npm run test:storybook` | Nine Chromium tests passed in three files. Vite emitted its config loading warning. |
| `node tests/baseline.mjs --purchase` | Passed. See `.data/woo-P6Cd8H/results.json` and six confirmation/history PNGs at 1440, 390 and 320 CSS pixels. Zero horizontal overflow. |
| `node tests/baseline.mjs` | Passed. 28 journey screenshots, an outage capture and results under `.data/woo-kBroxg/`. All 194 products, no DummyJSON requests, no page exceptions or horizontal overflow and successful outage recovery. |
| `npm run commerce:expiry` | Draft #758 measured 3,600 seconds for the default hold and zero held after release. The shortened hold fell from one to zero in 60 seconds. |
| `npm run commerce:verify` | Passed after expiry. 194 products, 60 variations, 474 local images, admin, mail, UK rates, COD and coupons matched. Running during the probe correctly showed nine available MINI-194 units instead of ten. Run these checks sequentially. |

Compared decoded RGB pixels with Phase 6 in `.data/woo-IBhQ3B/`.
24 of 29 screenshots were identical. The 390 suggestion panel differed
by 12 pixels as in Phase 6. Checkout and the open coupon panel gained
24 pixels at desktop and checkout gained 24 at 390 and 44 at 320.
The name hint and COD text wrap at narrow widths. No CSS changed.
The final 320 confirmation and history retain the cards, status timeline,
order summary and cancellation button. Delivery details and the greeting
are masked in the confirmation captures.

### Order, stock and recovery

The initial purchase #752 showed a GBP 29.99 shirt and GBP 3.50
Standard delivery. Woo admin and the captured customer message matched
GBP 33.49. Woo recorded pending then processing three seconds later.
The buyer owes cash on delivery. The local shop took no payment and
sent no external mail. Cancellation restored the M variation.

Two independent browser contexts then checked out the last M of MINI-83.
Both could review it. One purchase succeeded per run (#754 and final
replay #756). The replay repeated the winning POST and got HTTP 409,
then discarded the original success response. Next recovered the matching
order, displayed one history row and showed an empty basket. Woo admin,
the confirmation, captured email and history agreed on GBP 33.49. The
other browser had empty history, no access to the detail or customer
email and no matching order when it tried to cancel. Available M went
from one to zero, then back to one after the owner cancelled. The local
plugin permits cancellation only for unpaid pending or processing guest
COD orders. The cancelled orders remain in Woo for inspection.

### Reservation timing and limitations

The demo's 15-minute local hold is gone. The storefront only reads the
cart during review. Woo 11.4.2 reserves on checkout POST and releases
the hold when it reduces stock. The order notes recorded a 60-minute
hold. Draft #753 held one MINI-194 unit for a one-minute test and
Woo counted zero after 60 seconds. This checks expiry using a shortened
per-order duration, without waiting an hour or changing shop settings.

This is a single local GB fixture. The checkout uses postcode syntax
validation and requires a positive total. The private order list depends
on the original guest cookie. After an unresolved outage check order
history and Woo admin before starting another basket. Keep the ignored
SQLite files, credentials and mail private.

## Phase 8 offline baseline on 31 December 2026

Initially no dedicated test account configuration, gateway settings, Stripe CLI
login or authorised forwarding session was available. No card UI or
native checkout handover has been selected. COD and the React storefront
remain unchanged. No payment or refund was submitted.

### Local results

- `npm run commerce:start` installed the [official extension](https://wordpress.org/plugins/woocommerce-gateway-stripe/)
  11.3.0 alongside Woo 11.4.2, WordPress 7.2 and PHP 8.3.38.
  The extension header lists Woo testing through 11.3. Keep testing
  this combination. The importer found 194 products and created none.
- On the first run wp-env replaced the mounted WordPress files during
  the config change and Windows blocked the final rename. Stopped only
  this project's CLI and web services and restarted with the existing
  database. Restored all 474 originals by attachment URL hash from
  the local cache and the placeholder from Woo. All 475 matched their
  sources byte for byte. WordPress regenerated the sizes, with zero
  missing paths against the previous metadata. The wrapper now checks
  installed version headers before reusing the three pinned packages
  and refuses to replace a core directory containing uploads. Directly
  exercised all three reuse paths. Local WordPress sessions may need
  a fresh login after core recovery.
- `npm run commerce:stripe` passed with test mode forced and the gateway
  disabled. The extension registered both the inbound webhook and
  verification handlers. Its Blocks adapter produced a local
  `wc_stripe_verify_intent` URL with a valid nonce, matching synthetic
  intent ID and checkout return URL for an unsaved order. The Store
  API payment result can require further customer action. Never treat
  its success flag or the browser return as proof of payment.
- The loopback endpoint `/?wc-api=wc_stripe` returned 204 on a changed
  body, 200 on the locally signed inert event and 200 on replay.
  A 204 here signals failed validation. These responses establish local
  routing and signature handling only. They give no evidence of Stripe
  delivery or duplicate payment processing.
- `npm run commerce:verify` passed for 194 products, 60 variations,
  474 images, empty GBP cart, admin access, customer and historical
  order fixtures, mail capture, outbound blocks, delivery thresholds,
  tax and coupons. COD remained available without Stripe in the cart.
  `node node_modules/eslint/bin/eslint.js commerce/*.mjs` passed.
  No React or style files changed.

### Phase 8 sandbox results on 31 December 2026

The [opt-in runner](../README.md#opt-in-stripe-sandbox-checks) exercised
WooCommerce Stripe Gateway 11.3.0 on the pinned local stack. A Stripe API
balance check returned livemode false. The web container accepted
short-lived test settings only on requests with a random session header.
The admin connection screen remains offline. The runner uses a separate
hidden GBP 1.00 product and standard GBP 3.50 shipping.

| Scenario | Observed result |
| --- | --- |
| Decline and retry | Order #763 failed with a card decline, zero holds and unchanged stock. A Cart-Token retry reused the same Woo order and Stripe intent. Stripe received 450 pence and Woo marked the order processing. |
| Authentication | Order #770 used a card field hosted by Stripe in a Playwright-only document, with a Woo guest session and nonce. The order was pending with one unit held even though the Store API reported success. Stripe required action. Completing the 3D Secure challenge and submitting the guest status update returned HTTP 200 with the matching order-received URL. Woo confirmed payment before the buffered event arrived. |
| Abandonment | Closing the challenge for #772 left one hold and an unpaid order. Explicit cancellation of the Stripe intent and Woo order released the hold without reducing stock. Natural expiry was not tested here. |
| Delivery and refund | The CLI forwarded signed test events to a local buffer. Sending the original payment success and refund bodies twice to Woo returned 200 each time. Orders #763 and #770 each deducted one unit, ended refunded for GBP 4.50 and did not restock. No public endpoint was tested. |

The actual deferred card flow needed payment_method inside payment_data,
a Stripe payment method ID, and the extension's confirmation fragment.
The sandbox decoded the fragment in memory, completed Stripe.js
handleNextAction and posted the returned nonce and matching IDs to
wc_stripe_update_order_status in the same guest session. The synthetic
verification_endpoint from the offline Blocks probe did not occur here.
Do not store fragments or client secrets. Treat Woo order state as the
payment result.

Development runs left test records. #761 failed before payment. The
first refund on #762 was verified at Stripe and recorded manually in
Woo after an interrupted listener. Challenges #766 and #767 were
cancelled. #768 was completed separately, refunded and reconciled
manually with restocking. These runs are excluded from automated proof.

The browser test validates the guest return URL without navigating a
customer storefront. It does not transfer a Next basket to native Woo.
The existing MiniStore ownership and review checks still permit only
COD. Integrating Stripe into that path needs its own review, retry,
session and order-history tests. No storefront card UI was added.

## Phase 9 completed on 31 December 2026

### Content ownership and visibility

Exported the 45 tracked files of `plugins/sme-core` from the read-only
starter at `6c68e1ac97ff23f1aa7eb98caf987b37f05b2da2612a19206982a12266e86857`
(tree `c71eb435223e86884277365097630d40e63ddee5e9ce2463d0374c6c14f10dd2`)
and included its GPL licence. The local wp-env mount loads 0.2.0-dev.
Reviewed business storage and capabilities, module registration and
shared FAQ eligibility. Business data lives in options. The shared FAQ
type is non-public with REST-hidden metadata. Only FAQs were enabled.
No shared database, live plugin path or original repo edits were used.

The GET adapter at `/wp-json/ministore/v1/content` exposes business name,
summary, public phone/email, eligible question/answer pairs and the
homepage display fields. It uses SME Core's shared projection, resolves
attachments to local paths and maps Woo IDs to category slugs and stable
product IDs. Next validates the response, reads it without caching and
joins selections to the visible catalogue. Pricing and availability remain
in Woo. Next owns page metadata, canonical URLs, sitemap and product
JSON-LD. The local WordPress site discourages indexing, removes the core
canonical tag and suppresses Woo product markup. Footer Help links now
lead to the public details and FAQs on `/help`. Other demo links are unchanged.

### Local checks

| Command | Observed result |
| --- | --- |
| `npm run commerce:start`, `npm run commerce:seed` | Mounted SME Core and imported the original hero, four tile images, labels, eight ordered categories and ten featured products. Two FAQs, synthetic business details and one Editor. Repeated seed preserved edits and created zero new products. |
| `npm run commerce:verify` | Passed. Anonymous settings, Woo customers and orders returned 401. Core FAQ collection returned 404. Temporary draft, private and password-protected FAQs and injected extra option fields left the public response unchanged. Probes removed. Catalogue, stock, 474 photos, admin, captured mail, shipping and coupon checks passed. |
| `npm run lint`, `npm run test:ci`, `npm run build` | Passed. 48 server and 31 component tests, TypeScript and production build. Adapter tests cover invalid paths, blank text, invalid destinations, missing categories, duplicate and unknown product IDs, malformed FAQs and private fields. |
| `node tests/home.mjs` | Chromium decoded all images at each width. No document overflow. All 24 main links and text matched the pre-change capture. Enter advanced and Space reversed both scrollers. Touch swipes advanced both at 390 and 320. Help rendered the public email and two answers. |
| `node tests/home.mjs --edit` | Editor denied General Settings (403). All five photo files matched the originals byte for byte. All default labels, links, ordered categories and product selections matched the source fixture. Published a tagline, checked the page and repeated the seed while changed. Restored through WordPress and compared the whole public response. |

The initial FAQ seed omitted the empty category key required by SME
Core. The first projection returned no answers. Corrected the seed and
repaired the two local records with category Help. That optional grouping
is excluded from the adapter. A fresh seed uses an empty category.

### Paired evidence captured before publishing edits

Full-page PNGs at scroll position zero, fresh sessions, empty basket,
en-GB, reduced motion and loaded fonts and images. Files are local and
ignored. The Phase 1 originals used image stubs. The second reference
captures the original hard-coded homepage in this clone with the same
Woo data immediately before integration.

| Viewport | Phase 1 original | Pre-change Woo | WordPress managed | Changed RGB pixels vs Woo |
| --- | --- | --- | --- | --- |
| 1440×900 | `.data/baseline-SFylr1/1440-home.png` | `.data/home-before/1440.png` | `.data/home-managed/1440.png` | 0 |
| 390×844 | `.data/baseline-SFylr1/390-home.png` | `.data/home-before/390.png` | `.data/home-managed/390.png` | 0 |
| 320×844 | `.data/baseline-SFylr1/320-home.png` | `.data/home-before/320.png` | `.data/home-managed/320.png` | 0 |

Against Phase 1 the respective counts were 391,026, 85,988 and 59,466.
Differences were confined to category and product imagery from the earlier
local photo import and the visible MINI-4 £9.99 sale price on desktop.
Section order, hero, type, spacing and tile proportions were preserved.
Adjacent width JSON files record text, links and overflow.

At 1440×900 compare `.data/home-managed/1440.png` with
`.data/home-managed/edited.png` after publishing “Discover the collection”
as store-editor. While that edit was live, blocking only the content
request rendered the bundled original in `.data/home-managed/original-control.png`.
The control and `.data/home-managed/restored.png` both matched the
pre-change PNG byte for byte. This control used the clone's original
defaults. The original MiniStore repository was never started or edited.
The local comparison images are optional on a fresh checkout.

## Phase 10 local regression checks on 31 December 2026

Used Windows, Node 24.24.0 and npm 11.21.3. Created a fresh local
`git clone --no-hardlinks . ../mini-phase10` from this migration checkout,
removed its local remote and overlaid the pending source changes including
Phase 9. The first install preceded the explicit axe dependency declaration.
The lockfile already included axe-core 4.11.1 via Storybook. No local
credentials, uploads, databases, dependency folders or environment files
were copied. Playwright Chromium was already installed on this machine.
See the [reproduction steps](../README.md#reproduce-the-local-regression-suite).

| Command | Fresh checkout result |
| --- | --- |
| `npm ci --no-audit --no-fund` | Installed 1,216 packages. npm reported deprecations and install script warnings. |
| `npm run commerce:stop` in the existing Woo checkout, then `npm run commerce:setup` in the new one | Project `wp-env-mini-phase10-fc5e3b8c` on 8898 initialised the UK shop. 194 products, 60 variations, 254 new records, 194 placeholders. |
| `npm run commerce:seed` | Existing shop preserved. Zero new catalogue records. Same three hidden product IDs, three coupon IDs, two customer IDs and four historical order IDs. |
| `npm run commerce:test` | Exit 0. Verified WordPress 7.2, Woo 11.4.2, PHP 8.3.38, admin, content visibility, mail capture, rates and coupons. Lint, 48 Node tests, 31 Jest tests, 9 Chromium Storybook tests and the production build passed. Vite warned about config loading. |

Fresh checkout evidence is relative to `../mini-phase10/`. See
`.data/regression.log`, `.data/home-managed/`, `.data/woo-SDycf0/` for
28 browsing states and `.data/woo-JVlpFG/` for six order states. Both
journey directories include PNGs, outage evidence and `results.json`.
All 34 states at 1440, 390 and 320 had zero overflow and zero axe-core
4.11.1 violations under the WCAG 2 A/AA, 2.1 A/AA and 2.2 AA tags.
Keyboard skip link, Enter and Space scroller controls, mobile swipes,
session isolation, invalid cart recovery and retry after the deliberately
logged Woo offline error passed. No DummyJSON calls. Home references
were absent as expected. The placeholder run skipped the four-photo gallery.

Two browser sessions competed for the last M. Only order #285 succeeded.
Woo admin and captured mail matched £33.49 due on delivery. Woo reported
a 60-minute stock hold and rejected the replay with HTTP 409. Recovery
after the dropped response, empty winner basket, denial of access and
cancellation by the other session, and cancellation by the owner passed.
Stock went from one to zero and back to one. No Stripe credentials,
external payment calls or real customer details were required.

### Photo replay and visual review

Stopped the fresh shop with `npm run commerce:stop` and retained its
isolated volumes. Ran `npm run commerce:start` in the migration checkout.
All 474 photos and existing trading IDs remained. Against the existing
Phase 9 build, `node tests/baseline.mjs` and
`node tests/baseline.mjs --purchase` exited 0, including gallery changes,
34 clean axe scans, zero overflow and cancellation of COD order #787
after the same 409 replay. See `.data/woo-0nmbDq/` and `.data/woo-tOpthQ/`
respectively, including each directory's `results.json`.

Compared all 33 matching screenshots with `.data/baseline-SFylr1/`.
The extra desktop coupon state has no Phase 1 counterpart. The reports
count changed RGB pixels in the shared area and record height deltas.
Photos replace stubs, the sale changes beauty ordering and the inventory
and SKU details add 130 px to both mobile product pages. Checkout lost
126, 150 and 174 px respectively at 1440, 390 and 320 as COD replaced
the simulated payment choices and reservation copy. Confirmation and
history now show Woo references, processing status, payment due, order
progress and variation details. The order replay uses 900 px viewport
height even on mobile, affecting short history pages.

Cross-checked against Phase 7 runs `.data/woo-kBroxg/` and
`.data/woo-P6Cd8H/`. 27 of 28 browsing images matched exactly. Only
11 pixels along the 320 suggestion panel edge changed (rows 314–318).
Order numbers and times varied. The earlier 390 confirmation and history
had 184 and 53 extra blank pixels below the footer and the old confirmation
mask was offset after resizing. Both new runs had matching confirmation
dimensions and mask areas at each width. No storefront or CSS changes
were needed.

All ten phases now have local evidence. Visual review still requires
the ignored references. Automated accessibility scans cover Chromium
and selected states only. The customer checkout remains COD. Stripe
uses the separate sandbox workflow described in Phase 8. No further
phase, deployment or live payment work is scheduled.

## Customer Stripe sandbox checkout on 31 December 2026

The [opt-in storefront](../README.md#stripe-test-cards-at-checkout) now
runs the built Next app against the local Woo shop for 15 minutes.
Normal startup still offers COD alone. The runner passes a short-lived
gateway capability to Next and forwards signed test events to Woo.
The browser uses Stripe Elements. The order page reads payment state
from the session-owned Woo order.

The Chromium storefront-test run on order #792 used product 1 and a
GBP 13.49 total. A declined test card left the basket available for
retry. The 3D Secure retry paid the same order. An unrelated session
received a 404. The original basket was empty and the order page showed
the refund after Stripe delivered the event.

Earlier runs left failed order #788 and cancelled challenge #789.
Order #790 was paid and refunded during investigation of the stale
Cart-Token after authentication. MiniStore now detaches the submitted
cart while retaining the attempt for reconciliation. The two refunds
did not restock product 1. Interrupted authentication can still leave
a pending order and stock hold. Check Woo and Stripe before retrying.

## Unified local Compose stack on 1 January 2027

The [HTTPS setup](local-stack.md) ran alongside the original wp-env shop.
WordPress 7.2, PHP 8.3.38 and WooCommerce 11.4.2 passed the local fixture,
mail and isolation checks. Chromium used the exported Caddy CA and a test
hostname mapping. Both COD-only and Stripe-enabled runs reached checkout
and authenticated in WordPress. A stop/start retained the browser basket,
admin login, completed fixture order ID and status, and upload checksum.
A temporary basket text change appeared through Fast Refresh without a
page navigation and was restored.

Stripe CLI 1.57.0 connected to the sandbox. The relay rejected a modified
body and a signed live-flagged event. Woo returned 200 for a signed
synthetic payment failure. No card transaction, 3DS or refund was submitted
in this stack. The earlier wp-env payment results above are separate.
The stack was returned to COD mode. Lint, TypeScript, 50 server tests and
31 component tests passed.

### SME Core sidebar update · 2027-01-01

Updated the pinned copy to starter main at `afc8172361d9ea9dd1d2c235f701140d75895137470e73133c89125682948f04`.
All 45 files match the upstream plugin tree `72f0844ee31eb6819b2a28290f253c0ddea6a60835113cfe9e97a289ede5cbdc`.
The GPL licence is unchanged. Only `includes/dashboard.php` changed.

PHP syntax checks and authenticated admin HTML checks passed on wp-env and
the unified stack. Both showed Pages before Media and retained WooCommerce,
Settings and the separate Website overview link. Both sites kept their
existing standard dashboard setting.

### Stage 2 Gutenberg Home · 2027-01-01

Migrated the saved option to four locked blocks on the static Home page
using Stage 1 commit `336f673`. SME Core stayed unchanged. The unified
stack created page 757 and wp-env created page 795. Each retained its own
five image attachments, eight category IDs, four tile destinations and
ten product IDs. Public JSON matched each pre-migration response byte for
byte. See the [editing and recovery guide](homepage.md).

- Chrome on https://ministore.local matched text, links and every pixel at
  320, 375, 768, 1024, 1440 and 1920 pixels. Captures are local under
  `.data/stage2/`. Manual review covered the responsive hero, carousels,
  tile order and footer. Axe reported no violations at 375 and 1440.
- Both roles passed the sidebar suite. Editor checks covered Media Library,
  selection search and ordering, tile changes, locks, undo and redo, private
  Next preview, public isolation, save, repeat provisioning and restoration
  of the original revision. The HTTPS basket and checkout entry, mobile
  navigation, category, product and favourites checks passed.
- wp-env matched all three Phase 9 pre-migration screenshots, including
  keyboard and touch carousel checks. A temporary publication survived
  seed with zero new catalogue rows. Offline and restored captures passed.
  Production Next served an authenticated preview on localhost:3000.
- Lint, TypeScript, production build, 50 server tests and 31 Jest tests
  passed. The content and permissions checks passed. The full
  `npm run commerce:verify` stopped on the existing wp-env MINI-1 stock
  of 8 against the fixture expectation of 10. The product was last modified
  on 31 December. The prior refund runs above explain the difference.
  Stock and assertions were left unchanged.
- One repeat capture varied within the 375 px Men's shirts image only
  (22,971 pixels, maximum channel difference 6/255). The saved crops
  showed no visible layout change. A full rerun matched all six widths
  exactly without changing code or comparison thresholds.

### Stage 3 Headless SEO · 2027-01-01

- Based on e86e2ac with both earlier stages verified. [Architecture and rollback](seo.md) and [administrator guide with screenshots](seo-guide.md). No starter or vendored SME Core edits.
- Local checks passed for sidebar roles, Home preview, publishing, revisions, global save and clearing, Media Library, product and category save handlers, permissions and server-rendered routes. Restored the original Home and removed temporary overrides. Both local WordPress origins retain blog_public=0. Verified a local production Next build with wp-env on 8898. No reseed or checkout changes.
- Lint, TypeScript, production build, 50 server and 37 Jest tests passed. No automated WCAG A/AA violations detected in the four tested SEO panels or product main region. One development sample measured 178 ms to first byte on the variable detail page. This is not a field performance benchmark. Chrome reported six legacy unload messages from WordPress TinyMCE.
- Live checks used source IDs 1, 83, 4 and 2 for simple, size, sale and unavailable cases. The local catalogue had no reviewed products. Reviews, positive indexing, location and policy output were checked with isolated fixtures. Public validators and real crawler behaviour await an authorised public deployment.

## Stage 4 - Website Insights

Added the [embedded reporting integration](website-insights.md) and [owner guide](insights-guide.md) on top of Stage 3. Tested on 2 January 2027 using the existing HTTPS Compose store and the separate HPOS-enabled wp-env fixture. No live reporting credentials, new orders or payments were used.

- WooCommerce Analytics order stats and HPOS reads both showed four January 2025 creation records, one each pending, processing, completed and cancelled. Each had GBP 20 product value and GBP 3.50 shipping. None had a January 2025 paid date. This report attributes sales by payment, even for historic orders.
- The HTTPS store's preceding 30 completed days showed one creation, two payments, three items and GBP 3,128.48 including GBP 8.50 shipping. One GBP 23.50 COD order was created in 2025 and paid on 1 January 2027. The other GBP 3,104.98 Stripe order was absent from the local wc_order_stats lookup at review time. No Analytics tables were rebuilt. Check the existing Action Scheduler backlog before relying on that lookup.
- Isolated arithmetic checks covered three units at GBP 36 subtotal, GBP 6 discount, GBP 4 shipping and GBP 6 tax. The GBP 40 payment became GBP 28 after a GBP 12 item and tax refund, or zero after full refund. Both kept the original GBP 40 paid-order average.
- Tested a local capture marker with no business figures, no real recipient and no external delivery. End-to-end delivery, provider quotas, tracking consent and large-volume performance need staging checks. The local site retains its existing scheduled-action warning and Next image quality warning.
