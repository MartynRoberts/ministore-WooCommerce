# MiniStore WooCommerce

Start with the [ten-phase implementation spec and Codex handoff](docs/woocommerce-plan.md).
See [acceptance evidence](docs/woocommerce-progress.md) for completed phases.
Next.js reads products, images and private baskets from the isolated
WooCommerce shop. Favourites stay in MiniStore. The React checkout submits
guest orders to WooCommerce. Cash on delivery is the default. The unified
stack automatically enables [Stripe test cards](docs/local-stack.md#optional-stripe-sandbox)
when the sandbox is configured and ready. No money is taken or goods
shipped. Use fictional delivery details only.

## Storefront SEO

Use **Business details ? SEO** in WordPress. Next.js owns storefront metadata, structured data, robots and the sitemap. See the [administrator guide](docs/seo-guide.md) and [architecture, tests and rollback](docs/seo.md). Local indexing stays disabled.

## Unified HTTPS development

Run `npm run stack` to build and start a separate, persistent Compose shop.
See [local DNS, certificate trust, sandbox checkout and tests](docs/local-stack.md).
This leaves the existing wp-env shop on 8898 available.

## Local WooCommerce development

Use this clone only, Docker Desktop with Linux containers and Compose, Node
24.18+ and npm 11.16+ (some wp-env dependencies require these versions).
Use a local Docker context. Check that port 8898 is free before first setup.
Reserve 3000 for the separate Next.js app. From this directory run

```sh
npm ci
npm run commerce:setup
npm run commerce:verify
```

The first run needs registry and WordPress download access. The checked-in
[wp-env configuration](.wp-env.json) is a working example with no secrets.
Use the npm wrappers to apply [loopback bindings and image pins](commerce/docker.mjs).
Raw wp-env commands bypass these protections. WordPress 7.2, WooCommerce
11.4.2, PHP 8.3 and wp-env 12.4.1 run with a private MariaDB service.
The Compose project name includes the checkout directory and a path hash.
Keep the folder in place so it continues to use the same Docker volumes.

| Command | Behaviour |
| --- | --- |
| `npm run commerce:setup` | Start the isolated stack and initialise the UK shop once. Safe to repeat. |
| `npm run commerce:start` | Start or resume the same fixture, including first-run setup if needed. |
| `npm run commerce:seed` | Initialise defaults, catalogue and trading fixtures. Existing records keep admin edits. |
| `npm run commerce:control` | Place one new local guest COD order per run. Check the order and captured mail. |
| `npm run commerce:stripe` | Check the offline Stripe adapter and loopback webhook with an inert event. |
| `npm run commerce:sandbox` | Opt in to a Stripe test decline, retry, event replay and refund. See [setup](#opt-in-stripe-sandbox-checks). |
| `npm run commerce:expiry` | Measure a default hold and a one-minute expiry on a new MINI-194 draft. |
| `npm run commerce:photos` | Copy the MiniStore photos into the local shop after setup. Requires CDN access on first run. |
| `npm run commerce:verify` | Check settings, isolation, mail, catalogue, Store API and authenticated admin against the seeded baseline. Appends a synthetic mail probe. |
| `npm run commerce:test` | Run the local regression suite including a COD purchase and cancellation. |
| `npm run commerce:stop` | Stop this project and retain data. There is no reset command. |

Open [WordPress admin](http://localhost:8898/wp-admin/) as `admin` using
the generated password in `.data/commerce/admin-password`. Keep the entire
ignored `.data/commerce/` directory private. Changing the password in admin
also requires updating this file for verification. Use synthetic data only.
The shop has pretty permalinks, GBP, GB address fields, London time, guest
checkout and published shop, basket, checkout and account pages.

The local must-use plugin intercepts WordPress mail in
`.data/commerce/mail/messages.jsonl` outside the web root, blocks WordPress
HTTP requests and Woo webhook delivery, and disables Woo tracking.
The default shop runs without external payment, fulfilment or analytics services. This is an
application-level restriction. Keep the fixture local and avoid adding
external integrations. If startup fails, check Docker, available memory
and port conflicts before rerunning setup. Never delete volumes to retry.

### Reproduce the local regression suite

Use a fresh checkout of **ministore-woocommerce** with a short lowercase
folder name. Leave environment files, databases and credentials behind.
Only one checkout can use port 8898 at a time. Stop the previous shop
from its own directory with `npm run commerce:stop`. From the new root run

```sh
npm ci
npx playwright install chromium
npm run commerce:setup
npm run commerce:seed
npm run commerce:test
```

Setup includes the first seed. The second should report zero new catalogue
records and reuse the trading fixtures. WordPress owns public copy, FAQs
and business details. Woo owns products, stock, rates, coupons and orders.
The seed adds one store editor and two public FAQs alongside the shop
fixtures below. Use the default content and stock for tests. For a full
gallery replay run `npm run commerce:photos` before testing. The default
placeholder run needs no product CDN or payment account.

The suite checks the running fixture, lint, server and component tests,
Storybook interactions in Chromium, the Next production build and the
home, basket and competing checkout journeys. Browser servers use temporary
loopback ports. Stop concurrent Next builds and avoid purchases or editor
changes during the run. The test leaves a cancelled COD order and captured
mail. Stripe probes and sandbox transactions are separate commands.

Inspect the printed `.data/woo-*/results.json` files for overflow and axe
violations and the PNGs alongside them for visual review. When the original
local `.data/baseline-SFylr1/` captures exist, matching filenames also
report height changes and changed pixels in the shared area. Differences
require review. Homepage controls and captures use `.data/home-managed/`.
Automated checks cover selected states and cannot establish WCAG compliance.
Keep the output private, especially SQLite files and captured mail.

If a stage fails the suite stops there. Install the locked Chromium build
with the command above for browser launch errors. For fixture mismatches
check Woo Orders and MINI-83 size M before retrying. Cancel an interrupted
test order through Woo admin if appropriate and verify one M is available.
Reseeding preserves edits. To start clean, stop the shop and use a new
checkout path with separate volumes. Never remove shared Docker data.

### Local catalogue

Setup and start also run the seed. The WP-CLI importer reads
`src/data/products.json` via Node and creates 179 simple products and 15
variable products with four sizes each. The ignored
`.data/commerce/catalogue.json` maps each MiniStore URL and source ID to
its Woo permalink, ID, SKU and size IDs. Keep the private source ID and
size metadata intact. Verification reports differences from the original
fixture after edits. Seeding does not reset those edits.

Stock is synthetic. Each purchasable SKU starts with ten units except
MINI-2 (sold out), MINI-3 (one) and MINI-83 (S/M/L/XL have 0/1/5/8).
MINI-4 has a synthetic £9.99 sale price against its £12.99 regular price.
Setup uses a shared placeholder. Run `npm run commerce:photos` once to
populate featured images and galleries. The command caches all 668 WebPs
under ignored `commerce/cli/media/` and imports 474 full-size photos.
WooCommerce creates its own thumbnails. Existing custom images and galleries
are preserved. Rerun after an interruption to resume. The Next.js catalogue
uses the same media through the local `/woo-media/` rewrite. See the [media review](docs/woocommerce-progress.md)
before publishing or distributing the images.

### Local orders and delivery

Setup creates two fictional customer accounts and four historical orders
(pending, processing, completed and cancelled). Find them in WordPress
under WooCommerce → Customers and WooCommerce → Orders. The hidden products
`FIXTURE-history`, `FIXTURE-boundary` and `FIXTURE-penny` have no stock
tracking. Exclude these products from the Next.js catalogue. The option
`ministore_trading_ids` records seed IDs so reruns preserve edits.
Verification expects the original fixture values. Investigate differences
in admin before rerunning. Initial setup expects no existing shipping zones.

The GB zone has three flat rates. Standard costs £3.50 below £100 and
is free from £100 on the discounted merchandise total. The local plugin
changes the cost while retaining the same rate ID. Premium is £4.50 and
Next-day is £5.00. All three accept cash on delivery. Demo prices are
final GBP amounts with tax calculation disabled and no VAT breakdown.
Each fixed basket coupon takes £5 off when eligible. Try `mini-five`
(valid), `mini-expired` (expired) and `mini-hundred` (£100 minimum).

`commerce:verify` exercises disposable carts without submitting orders.
Run `npm run commerce:control` separately to test Woo's own Store API
checkout without Next.js. It creates a £99.99 item order with £3.50
Standard delivery. Processing means £103.49 is due on delivery. No money
is collected or goods shipped. Check Orders before retrying an interrupted
control run as each submission creates a new order.

### Run the migrated storefront

After setup or `npm run commerce:start`, run `npm run dev` in this clone
and open [MiniStore](http://localhost:3000). Leave `DATABASE_URL` and
analytics settings unset for local SQLite. Avoid copying any original
environment files. For a repeatable browser check, load the photos, run
`npm run build` and then `node tests/baseline.mjs` with Chromium installed.
The replay uses a disposable SQLite database and writes screenshots and
results under an ignored `.data/woo-*` directory.

The server reads visible Store API products in pages of 100. The local
[plugin](commerce/mu-plugins/catalogue.php) exposes only the source ID,
available stock and size options in the MiniStore product extension.
Keep the imported identity, tracked stock, GBP with two decimal places
and clothing size labels intact. Unexpected catalogue data fails validation.
The product snapshot is seed and test input only. The original URL IDs and
saved favourites survive SKU and title edits.

The public catalogue can be reused in memory for up to 60 seconds.
Next checks a public revision file in WordPress uploads before reuse.
Woo product and stock saves change that file. Reload to see admin edits.
A stopped shop shows a retry screen. If only PHP or the database is
unavailable while Apache still serves the file, previously validated public
results can remain visible until expiry. Basket reads and checkout review always request fresh
Woo cart data. A cold read can take several seconds on Docker Desktop.

### Private Woo baskets

Add a product and open the drawer or basket. Choose sizes separately on
the product page. Use the quantity buttons or remove a size and add another.
Continue to checkout to select delivery and apply or remove one coupon.
Use the codes listed above. Prices and shipping come from Woo. If the
price or quantity changes before checkout, review the updated basket and
continue again. No stock is held while you review the form.

The opaque 30-day session cookie identifies a server-side record containing
favourites and a Woo Cart-Token. Treat SQLite files and backups as private.
The token goes only to the local Store API in a request header. A lost
or expired Woo cart starts empty and keeps favourites while the MiniStore
session is valid. Pre-migration simulated lines are ignored. A failed
write triggers a cart read. If the shop remains unavailable, reload after
recovery to check the basket before trying again.

The local fixture supports one GB shipping package with Standard, Premium
and Next-day labels. Rate IDs come from the current package. Keep these
labels and the fixture currency and tax settings intact. The default
browser replay stops before submitting a purchase.

### Local cash on delivery

Use a first and last name, an example.invalid email and a fictional GB
address with a UK postcode. Review the delivery rate and discount and
choose Place order. WooCommerce checks the live cart, reserves stock at
submission and normally changes the order to processing. The total is due
on delivery. Stock falls immediately. View the order in /orders or follow
the confirmation link. Losing the session cookie loses access to this
guest history. Staff use /admin to open WooCommerce Orders and manage
stock under Products with the local WordPress login.

If submission is interrupted, check /orders before retrying. MiniStore
looks up the current attempt before posting again. If the outcome stays
unclear, check Woo admin before creating a fresh basket. Cancel an unpaid
pending or processing COD order from its detail page to restore stock.
Use the fixture's high-performance order storage (HPOS) and keep the
[orders plugin](commerce/mu-plugins/orders.php) mounted.

After a build, run `node tests/baseline.mjs --purchase` for a separate
two-browser purchase test. It needs the last M of MINI-83 and creates
a real local COD order, checks captured mail, then cancels the order.
Check Woo admin after any interruption. Run it separately from the default
replay and commerce:verify because they expect the original stock.
Run the expiry probe separately as well. It creates a temporary draft
for normal Woo cleanup and lowers available MINI-194 by one for a minute.
It changes no global stock settings.

### Offline Stripe compatibility checks

Run `npm run commerce:start` to install WooCommerce Stripe Gateway 11.3.0,
then `npm run commerce:stripe` and `npm run commerce:verify` separately.
The [offline settings](commerce/mu-plugins/stripe.php) force test mode,
ignore saved gateway credentials and keep card payments disabled.
Leave the network blocks in place. Do not enter keys in WordPress.
The probe checks a verification URL for an unsaved order, sends a
modified event, a signed event and a replay to loopback, and updates
the extension's webhook diagnostics. Its local signing secret expires
after one minute. A mail probe stays in the local capture file.
No Stripe service is contacted. COD remains available.

### Opt-in Stripe sandbox checks

Start the local stack first. Use a dedicated Stripe sandbox. Put
STRIPE_PUBLISHABLE_KEY and STRIPE_SECRET_KEY in the ignored
`.data/commerce/stripe.env` file as plain KEY=value lines. Only pk_test_ and
sk_test_ keys are accepted. Keep these private. Extract the official
[Stripe CLI 1.57.0 Windows x64 release](https://github.com/stripe/stripe-cli/releases/tag/v1.57.0)
to .data/commerce/stripe-cli/stripe.exe. The runner checks its SHA-256.
Browser tests require Playwright Chromium.

#### Stripe test cards at checkout

After the setup above, leave port 3000 free and run these commands.

    npm run build
    npm run commerce:sandbox -- storefront

Open http://127.0.0.1:3000 and add an item. At checkout, use fictional UK
details and select **Stripe test card**. The hosted field sends card details
to Stripe. Try 4000 0000 0000 0002 for a decline, then retry with
4000 0000 0000 3220 for 3D Secure or 4242 4242 4242 4242 for a simple
payment. Use a future expiry and any three-digit CVC.
See [Stripe test cards](https://docs.stripe.com/testing).

The local server runs for 15 minutes. It uses a separate SQLite session
store and the same Woo catalogue and stock as the normal app. The CLI
forwards signed sandbox payment and refund events to the Woo extension.
Keep the runner open through confirmation. Check /orders after any
interruption. A pending challenge can hold stock. Never assume payment
from the challenge result alone. Card orders cannot use the COD cancel
button. Manual test purchases reduce stock and are not auto-refunded.

Run `npm run commerce:sandbox -- storefront-test` after building for the
Chromium checkout test on port 3099. It buys product 1, retries a decline,
completes authentication and refunds the test payment without restocking.
Use a dedicated sandbox and run one scenario at a time.

#### Isolated gateway checks

Each of the following creates a real local guest order with
synthetic details and a GBP 4.50 sandbox intent on a hidden stock fixture.

    npm run commerce:sandbox
    npm run commerce:sandbox -- authenticate
    npm run commerce:sandbox -- abandon

The default exercises a decline and retry with a Cart-Token. Authentication
uses a Stripe-hosted field in an isolated Chromium page, Woo session cookies
and a nonce. Successful runs refund through Stripe without restocking.
Abandonment closes the challenge, then explicitly cancels the test intent
and local order. It does not simulate automatic expiry.

The CLI listener buffers signed test events on loopback and forwards only
the matching success and refund to Woo twice. No saved webhook secret is
needed. Only runner requests can use a short-lived container key file.
Normal admin, storefront, COD and offline commands stay isolated. If
interrupted, check Stripe and Woo before retrying. A test payment or stock
hold can remain. The session expires after 15 minutes. The runner removes
the key file on normal exit. Recreating the web container clears any
orphaned files. Never use live credentials or real customer data.

The [Phase 8 evidence](docs/woocommerce-progress.md) records the sandbox
results before storefront integration. For upgrades,
back up the local WordPress directory including uploads and the database.
Use the npm wrappers so configuration changes reuse installed versions.

### WordPress content

Run `npm run commerce:start` after upgrading an existing fixture. This mounts
the [SME Core copy](commerce/sme-core/) pinned to [starter afc8172](https://github.com/MartynRoberts/Wordpress-AI-SME-starter/commit/afc8172361d9ea9dd1d2c235f701140d75895137470e73133c89125682948f04) and the CLI's read-only
homepage image source. The first seed imports five original photos into
Media, resolves the [original selections](src/data/home.json) to Woo IDs
and creates the local business profile, two FAQs and an Editor. Later seeds
preserve published changes. Keep the content options and fixture markers.

The WordPress sidebar uses the same order for all roles. To open the overview
directly from **Dashboard**, enable **Website overview** under
**Settings → Content modules**. With it off, use **Dashboard → Website overview**.

Sign in at [WordPress](http://localhost:8898/wp-admin/) as `store-editor`
using the generated password in ignored `.data/commerce/editor-password`.

- Open **Home** or **Edit homepage** in Website overview. Edit the four
  locked Gutenberg blocks in place. Use the Block sidebar for destinations
  and selection order. **View → Preview** opens the private Next.js preview.
  **Save** updates the published page. See the [Home guide](docs/homepage.md)
  for migration, recovery, wp-env preview and maintenance.
- **Business details** and **FAQs** supply the footer Help links at `/help`.
  Publish a question with an answer and display order. Only unprotected
  published answers appear. Use fictional public details.
- Refresh to read changes. Next fetches `/wp-json/ministore/v1/content`
  without caching. Missing copy or images use the bundled originals.
  Empty selections fall back to available Woo records. If the content
  endpoint fails the homepage still needs the Woo catalogue. Next owns
  public metadata, canonical URLs, sitemap and product JSON-LD.

After loading photos and building, run `node tests/home.mjs` on the original
fixture. It writes screenshots under `.data/home-managed/` and compares
local references when present. Then optionally run
`node tests/home.mjs --edit` with Docker access. It publishes a temporary
tagline, repeats the seed and restores the original. Avoid concurrent edits.
If interrupted, restore the tagline from `src/data/home.json` and check
the homepage. `npm run commerce:verify` now also creates and removes three
temporary FAQ visibility probes. See the [Phase 9 evidence](docs/woocommerce-progress.md).

## Original MiniStore

The remaining sections describe the original application at the Phase 1
baseline. Follow the setup above for this local migration. The original
supplier, deployment instructions and historical test counts below apply
to the source project.

MiniStore is a full-stack ecommerce demonstration built to show how I approach
production-style frontend architecture, server-side business rules, data
normalization, persistence, accessibility, and automated testing.

The storefront uses DummyJSON as its supplier feed, but the application owns a
stable product contract and all transactional state. Browsing can fall back to a
local product snapshot, while checkout always validates current supplier data,
server-calculated prices, and shared inventory before creating an order.

> This is a portfolio project. Payments, fulfilment, emails, and customer
> accounts are simulated; no money is charged and no goods are shipped.

## What the application demonstrates

- A responsive storefront with a sticky header, fixed hero treatment, category
  discovery, product recommendations, favourites, and a persistent basket.
- Server-driven catalogue search with debounced suggestions, category facets,
  sorting, pagination, bookmarkable URLs, and cancellation of stale requests.
- A provider adapter that validates and normalizes DummyJSON payloads before
  they reach the UI.
- Rich product pages with image galleries, ratings and reviews, availability,
  delivery, returns, warranty, dimensions, and product identifiers.
- Tag- and brand-aware catalogue search, with related products ranked by shared
  tags, category, brand, availability, and rating.
- Server-authoritative basket pricing, delivery calculations, product variants,
  inventory checks, and quantity limits.
- Transactional stock reservations with expiry, protection against overselling,
  and exactly-once stock release or commitment during order transitions.
- A simulated checkout with validated UK delivery details, approved, declined,
  and pending payment outcomes, immutable order snapshots, and idempotent retry
  handling.
- Session-scoped order history and cancellation controls.
- A protected admin workspace for order lifecycle management and editable stock
  scenarios, including sold-out and low-stock demonstrations.
- A reusable design system based on semantic CSS theme variables and shared
  React primitives for buttons, fields, cards, status messages, loading states,
  and layouts.
- Automated domain, persistence, API, security, and component tests.

## Technology

| Area | Implementation |
| --- | --- |
| Framework | Next.js 16 App Router and React 19 |
| Language | TypeScript, with a small amount of legacy JavaScript |
| Styling | Tailwind CSS 4 and semantic CSS custom properties |
| Persistence | Neon Postgres in production, with Node SQLite for local development and tests |
| Product feed | Normalized DummyJSON with a local fallback |
| Mutations | Next.js Server Actions |
| Component tests | Jest, JSDOM, and React Testing Library |
| Domain tests | Node's built-in test runner |
| Deployment | Vercel through GitHub Actions |

## Customer experience

The homepage introduces the store through a responsive hero, category cards,
and a horizontally scrollable Top Sellers collection. All product cards share
the same hover and keyboard-focus treatment and expose direct basket and
favourite actions.

The catalogue is rendered from normalized server data. Search terms, category,
sort order, favourites-only mode, and page number are stored in the URL. This
makes result pages shareable and keeps filtering compatible with browser
navigation. The header suggestion endpoint returns up to four lightweight
matches after a 300 ms debounce; short searches do not issue a request.

Product pages display the normalized product record and related products.
Clothing categories expose MiniStore-owned S, M, L, and XL variants; other
products use a Standard variant. Each variant is stored as an independent basket
line.

Basket data, favourites, and delivery preference persist in Postgres behind an
opaque 30-day HTTP-only session cookie. The server recalculates every quote from
the current catalogue. Monetary values are stored as integer pence, with GBP as
the display currency. Standard delivery is £3.50 and becomes free at £100;
premium is £4.50 and next-day is £5.00.

Continuing from the basket reserves shared stock for 15 minutes and opens the
checkout directly. The final submission
revalidates the session, basket fingerprint, current price, inventory, delivery
details, and simulated payment outcome. A unique checkout identifier makes
retries idempotent. Orders are visible only to the session that created them.

## Admin demonstration

`/admin` redirects to `/admin/orders`. After signing in, a reviewer can:

- inspect the 200 most recent demo orders;
- move orders through valid lifecycle transitions;
- review status history;
- edit shared on-hand inventory;
- create sold-out and low-stock scenarios; and
- observe how active reservations constrain stock changes.

Order transitions are explicit:

```text
pending → paid → processing → shipped
    └──────────────→ cancelled
```

The admin password is configured through `MINISTORE_ADMIN_PASSWORD`. For the
portfolio demo it can intentionally be set to `password`. Login attempts are
rate-limited in memory, password comparison uses constant-time comparison, and
the signed admin cookie is HTTP-only, SameSite Strict, secure in production, and
expires after eight hours.

## Architecture

```mermaid
flowchart LR
    Browser[Next.js UI] --> Pages[Server Components]
    Browser --> Actions[Server Actions]
    Browser --> Routes[Catalogue API routes]
    Pages --> Catalogue[Catalogue service]
    Routes --> Catalogue
    Catalogue --> Adapter[DummyJSON adapter]
    Adapter --> DummyJSON[(DummyJSON)]
    Adapter --> Snapshot[(Local snapshot)]
    Actions --> Store[Shop store]
    Actions --> Checkout[Checkout rules]
    Checkout --> Supplier[Uncached supplier validation]
    Store --> SQLite[(Local SQLite)]
    Store --> Neon[(Neon Postgres)]
```

### Project structure

```text
.github/                       Deployment workflow
.storybook/                    Story discovery, preview and Storybook mocks
public/                        Static assets
src/
  app/
    _components/               Storefront shell
    admin/orders/              Admin route
    api/products/suggestions/ Catalogue API and suggestions
    basket/ checkout/          Purchase journey routes
    favourites/ orders/[id]/  Session-scoped customer routes
    products/[slug]/           Catalogue and product details
  components/
    ui/                        Design system and loading primitives
  data/                        Offline catalogue snapshot
  features/
    admin/                     Actions, controls and authentication
    basket/                    Basket management, drawer and quote rules
    checkout/                  Form, actions, fresh supplier feed and discounts
    favourites/                Favourite controls, saved products and feedback
    orders/                    Order actions, summaries and status rules
    products/                  Discovery, search, product UI and recommendations
    shop/                      Session actions and shared shop provider
  hooks/                       Shared React hooks
  lib/
    database/                  SQLite and Neon Postgres stores
  types/                       Shared product contracts
  utils/                       Shared money formatting
tests/                         Node server and integration tests
```

### Ownership and imports

- `src/app` owns URLs, metadata, loading and error boundaries, and composition.
  The root layout mounts the shop provider and basket drawer. The basket route
  combines product cards and shop state for its empty-basket recommendations.
- Features own business-specific components, rules and actions. Tests, stories
  and styles sit beside the components they cover. As an example,
  `src/features/products/components/ProductCard.tsx` belongs to products even
  when another route uses it.
- Use `@/` for imports across source areas and relative imports for nearby
  files. Keep dependencies flowing from routes to features and from shared
  consumers to their underlying utilities. ESLint prevents feature and shared
  code from importing routes, and keeps shared components, hooks, libraries,
  types and utilities independent of features.
- Features can use a specific component, action or utility from another feature
  where the behaviour is shared. Checkout uses basket quotes and order
  summaries, and products and favourites use the shop provider. Keep these
  imports direct and avoid cycles between modules.
- Shop keeps basket and favourites mutations together because both use the same
  session cookie, persisted state and mutation sequencing. The database stores
  are the narrow shared-library exception. They use basket and checkout
  contracts and order transition rules to keep each operation transactional.
  Customer cancellation and authorised admin updates share one order transition
  path. Admin sign-in and stock controls own their actions under `admin`.
- `src/lib/api.ts` owns cached supplier requests and catalogue fallback.
  `src/lib/products.ts` normalises the supplier payloads for both browsing and
  checkout, while `src/types` defines the application-owned product contract.
  Database modules, admin authentication, and the fresh checkout feed and
  rules are marked server-only. Client components can call Server Actions
  through their exported action functions.
- Design tokens live in `src/app/globals.css`. Tailwind discovers classes in
  the colocated components and stories. Money formatting uses a single module
  in `src/utils` with separate functions for supplier prices and integer-pence
  basket totals.

### Adding a feature

Start with the nearest existing feature. Add components, hooks or actions
there as needed and colocate their tests and stories. For a new URL, add the
Next.js route under `src/app` and compose the feature from that route. Put
cross-feature server scenarios in `tests`. Promote code to a shared directory
when it has a reusable, feature-independent responsibility.

## Routes and APIs

| Route | Purpose |
| --- | --- |
| `/` | Homepage, categories, and Top Sellers |
| `/products` | Searchable and filterable catalogue |
| `/products/[id]` | Product details, variants, and recommendations |
| `/favourites` | Products saved by the current session |
| `/basket` | Basket editing, delivery selection, and totals |
| `/checkout` | Validated delivery form, order summary, and simulated payment submission |
| `/orders` | Current session's order history |
| `/orders/[id]` | Order details and valid customer controls |
| `/admin/orders` | Protected order and inventory management |

`GET /api/products` accepts `q` or `search`, `category`, `sort`, `page`,
`pageSize`, and `favs=true`. It returns normalized items, total counts, safe page
metadata, and category facets. Responses are private and not shared by caches.

`GET /api/products/suggestions?q=...` returns at most four normalized summaries.
Queries shorter than two characters return an empty result. Successful responses
may be cached publicly for 60 seconds.

## Local development

Requirements:

- Node.js 24 or newer
- npm

Clone the repository and install dependencies:

```bash
git clone https://github.com/MartynRoberts/ministore.git
cd ministore
npm ci
```

Create `.env.local`:

```dotenv
MINISTORE_ADMIN_PASSWORD=password
# Use Neon Postgres when set. Prefer Neon's pooled connection string.
DATABASE_URL=postgresql://user:password@host/database?sslmode=require
# Optional SQLite fallback when DATABASE_URL is omitted
MINISTORE_DB_PATH=.data/ministore.sqlite
# Optional locally; set to the public origin for canonical and sitemap URLs
NEXT_PUBLIC_SITE_URL=https://example.com
# Umami website ID; analytics remains disabled when omitted
NEXT_PUBLIC_UMAMI_WEBSITE_ID=00000000-0000-0000-0000-000000000000
# Optional for self-hosted Umami; defaults to Umami Cloud
NEXT_PUBLIC_UMAMI_SCRIPT_URL=https://cloud.umami.is/script.js
```

Start the development server:

```bash
npm run dev
```

Open [http://localhost:3000](http://localhost:3000). Database tables are created
lazily. Omit `DATABASE_URL` to use the local SQLite fallback.

## Neon production database

Create a Neon project and copy its pooled connection string. In Vercel, add it
as a sensitive `DATABASE_URL` environment variable for Production (and Preview
if desired), then redeploy. The application creates its tables and indexes on
the first database-backed request; no separate migration command is required.

Do not configure `MINISTORE_DB_PATH` on Vercel. The deployed application
filesystem is read-only and `/tmp` storage is ephemeral, while Neon provides
persistent state shared by all serverless instances.

## Testing and quality checks

MiniStore has two complementary test layers:

- **42 Node tests** cover API normalisation and failure handling, catalogue
  queries, server actions, basket rules, SQLite persistence, checkout security,
  competing stock reservations, order transitions, and admin authorization.
- **31 Jest and React Testing Library tests** cover shared UI primitives,
  accessible form behaviour, pagination, product-card interactions, and the
  admin password experience.

Run the complete suite and generate frontend coverage:

```bash
npm run test:ci
```

Additional commands:

| Command | Purpose |
| --- | --- |
| `npm test` | Run component tests once |
| `npm run test:watch` | Run relevant component tests while developing |
| `npm run test:coverage` | Generate terminal and HTML Jest coverage |
| `npm run test:server` | Run the domain and server suite |
| `npm run lint` | Run ESLint |
| `npx tsc --noEmit` | Type-check source and tests |
| `npm run build` | Create and validate the production build |
| `npm run build-storybook` | Build the component stories |
| `npm run test:storybook` | Run Storybook interaction tests in headless Chromium |

Component tests query accessible roles, labels, and visible text and use
`user-event` for interaction. Domain tests exercise authoritative rules and real
SQLite transactions. Jest coverage measures the configured frontend source;
the separate Node suite is not included in the Jest percentage.

## Data, resilience, and security decisions

- Browsing uses a cached DummyJSON feed with one-hour revalidation. Network,
  HTTP, JSON, and schema failures fall back to `src/data/products.json`.
- Checkout deliberately bypasses that fallback and fetches uncached supplier
  data. An order cannot be approved when current price and stock cannot be
  verified.
- All mutation inputs are validated on the server. Product IDs, variants,
  quantities, delivery methods, checkout ownership, and order transitions are
  treated as untrusted.
- Basket and order cookies contain opaque identifiers or signed tokens rather
  than customer or commerce data.
- SQLite transactions coordinate inventory across connections and roll back
  failed order operations without losing reservations or basket contents.
- Product images remain remote DummyJSON assets and therefore require network
  access even when catalogue text uses the local snapshot.

## Accessibility

Mini Store targets WCAG 2.2 Level AA. The shared design system provides visible
keyboard focus, labelled controls, accessible loading and error announcements,
minimum control sizes, semantic page landmarks, a skip link, responsive reflow,
and reduced-motion behaviour. Mobile navigation moves focus as users enter and
leave menu levels, and Escape closes open navigation and restores trigger focus.

Representative homepage, catalogue, product, basket, favourites, checkout,
orders, and admin routes score 100 in Lighthouse accessibility audits. Automated
results do not establish WCAG conformance on their own; releases should also be
checked with keyboard-only navigation, browser zoom and a representative screen
reader on supported browsers.

## Deployment

Pull requests run lint, type checks, server tests, Jest tests, Storybook
interaction tests in Chromium, and a production build. Pushes to `main` rerun
the same checks and use the Vercel build before production deployment.

Pushes to `main` trigger `.github/workflows/deploy.yml`, which builds and deploys
the project to Vercel. The workflow requires these GitHub repository secrets:

- `VERCEL_TOKEN`
- `VERCEL_ORG_ID`
- `VERCEL_PROJECT_ID`

The production environment must also define `MINISTORE_ADMIN_PASSWORD` and
should define `NEXT_PUBLIC_SITE_URL` as its public origin. Vercel deployment
URLs are detected automatically when the latter is omitted. The
default SQLite store is appropriate for this single-instance demonstration. A
multi-instance or serverless production commerce system would use a shared
managed database, durable job processing, account-based identity, a real payment
provider with verified webhooks, and integrations for fulfilment and customer
communications.

## Scope

MiniStore is intentionally a focused commerce simulator. It demonstrates the
application boundaries and failure handling expected in a larger ecommerce
platform without pretending that a portfolio deployment provides live payment,
warehouse, identity, tax, or fulfilment services.

## Website Insights

Open **Website Insights** under Dashboard for visitor, shop and search reports. The approved local fixtures show labelled simulated traffic alongside real local WooCommerce records. See the [owner guide](docs/insights-guide.md) and [setup, calculations and screenshots](docs/website-insights.md).
