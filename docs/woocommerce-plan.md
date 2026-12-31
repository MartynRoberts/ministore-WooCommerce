# MiniStore WooCommerce implementation spec

## Start here for Codex

Work in `C:\Users\marty\Desktop\dev\repos\ministore-woocommerce`. Read this file, README.md and any applicable AGENTS.md. Check Git status and preserve existing work. The local clone is complete. **All ten phases have local acceptance evidence. See [sandbox scope and limitations](woocommerce-progress.md). The customer storefront still uses COD. The delivery plan is complete. No further phase is scheduled.** Do not clone again. Follow the scope requested in the new chat.

The source is sibling repo `ministore`, clean main at `8c3604a02ffc482ed405b7e6436dceb56bf4bf2d`. The clone initially matched that commit and has no remote. No local environment files, databases, dependencies or deployment links were copied. The inherited GitHub workflow deploys on pushes to main. Review it and the existing Chromatic script before connecting any remote or external service. Keep this work local. Do not use source project credentials, push, deploy or run publishing scripts.

Use sibling `wordpress-ai-sme-starter` as a read-only reference for Docker, wp-env, WP-CLI, demo isolation, mail capture and SME Core. Keep changes in this clone unless separately asked to modify the starter. Leave the original MiniStore, existing demos and their databases untouched.

## Outcome and design decisions

Preserve MiniStore's Next.js App Router, TypeScript, responsive design, accessibility and customer interactions. WooCommerce becomes authoritative for the catalogue, variation availability, prices, discounts, cart totals, inventory, orders, payment status and refunds. Keep favourites and UI preferences in MiniStore where useful. Retain the existing demo as a baseline through Git history and the original repo.

Use a server-side TypeScript adapter between the existing UI and the [WooCommerce Store API](https://developer.woocommerce.com/docs/apis/store-api/). Prefer the existing React checkout for the first offline order. This proves the complete headless path without a cross-site basket transfer. Reassess the card payment UI in Phase 8 against the chosen gateway. Native WooCommerce checkout is a fallback with its own handover and styling tests.

Use one commerce provider per session. Never combine a Woo cart with local pricing, inventory or simulated success. Keep private administration APIs and credentials server-side. Use public product data for browsing. Keep cart, account and checkout responses out of shared caches. Document intentional differences from the demo and show evidence before marking a phase complete.

## Delivery plan

### 1. Clone MiniStore and preserve the existing application

- [x] Create an independent local clone with main history and verify the source commit before adding handoff docs.
- [x] Use Node 24+, install from the lockfile with npm ci, then run npm run lint, npm run test:ci and npm run build. Read the original README for local configuration. Use disposable local SQLite and synthetic settings. Check npm run dev and Storybook locally.
- [x] Record repeatable desktop and mobile baselines at 1440, 390 and 320 CSS pixels. Cover home, suggestions, filtered catalogue, simple and clothing products, favourites, drawer, basket, checkout, confirmation and order history. Use fixed data and capture failures separately from migration changes.

**Pass when** the original app runs in isolation, baseline results are recorded and the same scenarios can be replayed. The clone alone does not establish runtime parity.

### 2. Provision an isolated WooCommerce development environment

- [x] Pin compatible WordPress, PHP, WooCommerce and tooling versions. Use Docker and wp-env with dedicated project names, volumes and ports. Reserve 3000 for Next.js and bind WordPress to loopback on 8898. Check availability first. Capture email locally and disable outbound notifications, fulfilment and tracking integrations.
- [x] Add documented npm scripts for commerce:setup, commerce:start, commerce:stop and commerce:seed. Use commerce:verify for local acceptance checks. Setup should configure permalinks, required Woo pages, GBP, UK address formats and guest checkout. Keep credentials outside Git. Provide a safe example config.
- [x] Verify the WP admin, active plugin versions, Store API products and empty cart. Test stop/start and a second setup. If providing commerce:reset, require explicit confirmation and verify a local fixture marker, host and project identity before touching any data.

**Pass when** a clean setup and rerun work without changing other environments or losing edits.

### 3. Populate WooCommerce using MiniStore's existing product data

- [x] Use src/data/products.json as the deterministic source. At handoff it contains 194 unique IDs with title, description, price, category, thumbnail and images. Image URLs reference a remote CDN. Check reuse rights, import permitted images once into local media, deduplicate them and report failures. Provide a local placeholder for missing images.
- [x] Create a repeatable importer using WooCommerce product APIs via WP-CLI. Retain source IDs in metadata and stable generated SKUs such as MINI-42. Map IDs, URLs and variations explicitly. Preserve original GBP display amounts with exact pence conversion. Keep simple products and model existing clothing sizes S, M, L and XL as genuine variations.
- [x] Stock, brands, tags, reviews, discounts and warranty details are absent from the snapshot. Use clearly identified synthetic fixture overrides for test scenarios. Do not invent public claims. Exercise sold-out, last-unit, mixed-size availability, sale and missing-image cases.

**Pass when** all 194 source products reconcile separately from added fixtures, a second run creates no duplicates, manual edits survive and representative products match in Woo admin and the Store API.

### 4. Configure dummy orders, customers, shipping and offline payments

- [x] Seed deterministic fictional customers and orders in representative statuses using WooCommerce CRUD. Use reserved example addresses, captured mail and isolated fixture products for historical orders. Avoid changing the stock used for purchase tests on reruns.
- [x] Match existing delivery rules first. Standard costs £3.50 below £100 and is free from £100, premium costs £4.50 and next-day costs £5.00. Verify £99.99 and £100. Document demo tax assumptions. Add valid, expired and minimum-spend coupons.
- [x] Enable [cash on delivery](https://woocommerce.com/document/cash-on-delivery/) for eligible test shipping methods. Place a native Woo test order as a control. COD proves order creation and leaves payment to be collected. Never present it as a successful card charge.

**Pass when** orders and customers are visible in Woo admin, totals agree with the fixture rules, only local mail is captured and no real funds or shipments are involved.

### 5. Replace MiniStore's product feed with WooCommerce

- [x] Start with src/lib/api.ts, src/lib/products.ts, src/types and src/app/api/products. Map validated Woo responses into the existing product contract. Handle pagination beyond the first page, currency minor units, sale prices, media, stock and variation IDs. Preserve bookmarkable product URLs and map favourites by stable identity.
- [x] Preserve category facets, search debounce and cancellation, sorting, pagination, recommendations, galleries, ratings and useful empty states. Keep existing React components, CSS modules, Tailwind and Storybook. Verify catalogue refresh after an admin edit.

**Pass when** browsing works with DummyJSON blocked, screenshot differences are reviewed and a Woo outage shows a recoverable state without substituting demo stock or prices.

### 6. Connect the existing basket to WooCommerce

- [x] Adapt src/features/shop/providers/ShopProvider.tsx, shop actions and basket utilities. Preserve drawer feedback, optimistic updates, favourites and delivery selection. Reconcile every write against Woo totals and restore the correct UI after rejected changes.
- [x] Associate each private MiniStore session with its own [Woo cart token](https://developer.woocommerce.com/docs/apis/store-api/cart-tokens/). Keep tokens out of URLs, logs and shared caches. Handle expiry, returning visits, cart line keys, variation changes, coupons and shipping rate IDs.

**Pass when** two browser sessions stay isolated, refresh preserves a basket, sizes remain separate, and price or stock changes are reconciled before purchase.

### 7. Complete an end-to-end test purchase

- [x] Connect the React form and server actions in src/features/checkout to the [Checkout API](https://developer.woocommerce.com/docs/apis/store-api/resources-endpoints/checkout/) using the same cart and eligible COD method. Validate UK addresses and surface actionable errors. Reconcile timeouts before retrying to prevent duplicate orders.
- [x] Replace the demo's local 15-minute reservation and order writes with Woo-managed behaviour. Measure reservation timing, expiry and release. Record any difference. Test competing buyers for the last item, double submit, cancellation and recovery. Preserve session-authorised order history, detail and permitted cancellation. Route staff to Woo admin instead of maintaining a second stock editor.

**Pass when** one order appears in Woo admin, totals and stock agree, confirmation and captured mail are correct, the completed cart clears and another session cannot view or cancel the order.

### 8. Integrate Stripe test payments

The [sandbox results](woocommerce-progress.md) cover test-mode payments and callbacks through the Store API. The diagnostic browser page is isolated from the React storefront.

- [x] Use the [official Stripe extension in test mode](https://woocommerce.com/document/stripe/customer-experience/testing/). Verify gateway-specific headless support, authentication redirects and webhook delivery before committing to a UI. Use provider-hosted card fields and test credentials only. Do not send raw card data through MiniStore.
- Native checkout was not required for the Store API checks. If selected later, prove transfer of the same Woo session, items, coupons and shipping before redirecting. A Store API token alone does not establish a browser checkout session. Match branding and preserve the return journey.
- [x] Exercise approval, decline, retry, authentication, pending payment, duplicate notifications and a test refund. Reconcile Woo order state and stock against gateway events. Keep COD available for offline tests.

**Pass when** test-mode transactions and callbacks are verified. Record missing test account access as blocked and continue independent work. A simulated UI is insufficient evidence.

### 9. Connect SME Core and WordPress-managed content

- [x] Mount a reviewed, pinned local copy of SME Core in the isolated fixture. Start with business details, then FAQs and editable homepage copy. Check existing REST visibility. Implement a narrow, versioned public adapter in this repo where necessary. Explicitly allowlist public fields and exclude drafts, private settings, recipients and customer data.
- [x] Map content into existing React components with runtime validation, missing-content fallbacks and cache invalidation. Keep product data in WooCommerce. Establish one public owner for metadata, canonical URLs and product schema.

#### Homepage acceptance criteria

- [x] Preserve the original MiniStore homepage's visual appearance, including section order, imagery, typography, spacing and promotional tile proportions.
- [x] Import the original homepage content into WordPress on first setup. Verify that the initial copy, images, links and category and product selections match the original. Repeat imports must preserve editor changes.
- [x] Make all meaningful homepage marketing content editable in WordPress without code changes. Include the hero image and tagline, button text and destination, section headings, popular category order, promotional tile images, titles and links, and featured product selection. Use WooCommerce records for categories and products.
- [x] Preserve responsive layouts and interactions. Check desktop and mobile layouts, scrollers, touch and keyboard controls, and links to the same destinations as the original.
- [x] Test missing or invalid content. Use a sensible default or omit the affected optional element without leaving broken images, empty links or unusable sections.
- [x] Before demonstrating edits, capture paired screenshots of the original and WordPress-managed homepages at the Phase 1 widths of 1440, 390 and 320 CSS pixels. Match viewport heights, content and interaction states. Record the screenshot paths and explain any intentional differences in `docs/woocommerce-progress.md`.
- [x] Demonstrate the editing workflow using a non-administrator WordPress account. Publish a visible change to the hero or a promotional tile, refresh the Next.js homepage and show that only the WordPress-managed version changes. Record before-and-after evidence and restore the baseline content.

**Pass when** all seven homepage criteria are verified, a non-admin editor can update public content in WordPress and see it in Next.js without code changes, private fields remain inaccessible and missing optional content degrades gracefully.

### 10. Automate regression testing and document the reusable setup

- [x] Add tests with each phase. Consolidate adapter and component tests, local Storybook checks, Playwright purchase journeys, mobile and desktop screenshots, keyboard checks and axe scans. Compare against Phase 1 and investigate unexplained changes.
- [x] Provide commerce:test for deterministic local tests without external payment credentials. Keep Stripe sandbox checks separate. Document setup, ports, versions, fixture ownership, seed counts, reset safeguards, troubleshooting, checkout decisions and known limitations.
- [x] Verify a fresh clone can start, seed twice and complete a COD order. Record commands, actual results, screenshots or artifact paths and remaining gaps in docs/woocommerce-progress.md as work proceeds. Keep credentials and customer data out of evidence.

**Pass when** a second developer can reproduce the local shop and purchase journey from the documentation. Production deployment, live payments and publication are outside this scope.
