# MiniStore on local HTTPS

Use a local Docker Desktop Linux context with Compose v2 or newer, Node 24
and npm. Free loopback ports 80 and 443. The first build needs Docker Hub,
npm and WordPress plugin downloads. Only one checkout should own the fixed
Compose project `ministore-unified` on this Docker engine.

## First start

1. In an elevated editor add `127.0.0.1 ministore.local` once to
   `C:\Windows\System32\drivers\etc\hosts` (or `/etc/hosts`). Avoid
   conflicting IPv6 or mDNS entries.
2. From the repository root run `npm run stack`. The wrapper builds the
   Linux dependencies, waits for MariaDB and WordPress, installs the UK
   fixture once and exports Caddy's public root to `.data/unified/root.crt`.
   Host npm dependencies are unnecessary for startup. Use the wrapper for
   initialization. Plain Compose up skips password generation and seeding.
3. Trust only the root from this local Caddy instance. Compare the two
   SHA-256 file hashes below before importing it into the current Windows
   user's trusted roots. Trust gives this CA authority over other names too.
   Keep the certificates volume private. Record the printed thumbprint
   so you can remove this exact certificate in certmgr.msc when finished.

```powershell
docker compose -p ministore-unified exec -T caddy sha256sum /data/caddy/pki/authorities/local/root.crt
Get-FileHash .data/unified/root.crt
Import-Certificate -FilePath .data/unified/root.crt -CertStoreLocation Cert:\CurrentUser\Root
```

On other systems import the same public certificate into the user or
browser trust store. Restart the browser. Open [MiniStore](https://ministore.local/)
and [WordPress](https://ministore.local/wp-admin/). Use `admin` and the
password in `.data/unified/admin-password`, or `store-editor` and
`.data/unified/editor-password`. Use fictional GB details only.

## WordPress sidebar

The MiniStore navigation MU plugin orders the links WordPress permits for
each account. **Home** and **Edit homepage** open the same static
[Gutenberg Home page](homepage.md) for users who can edit it. **Settings → Content modules** controls the
Dashboard overview, Posts, Comments and optional modules. Enabled modules
follow FAQs. WooCommerce and other plugin links follow Business details,
before administration. Editors with review moderation access can see
**Products → Reviews** even when they cannot edit products.

With the HTTPS stack running, host npm dependencies installed and Chrome
available, run `node tests/admin-sidebar.mjs`. It checks the local admin and
editor accounts with the overview, Posts, Comments and FAQs enabled and
other optional modules off. It saves screenshots to `.data/stage1-*.png`.
It does not seed the site or submit editor forms. The local stack disables
plugin installation, so WooCommerce's optional marketing recommendations
request can return 403.

## Everyday use

- `npm run stack` starts or resumes the shop with cash on delivery and
  automatically enables Stripe test cards when the sandbox is ready.
  Source and public files are mounted read-only into Next dev. Webpack polls
  for host edits and Caddy proxies Fast Refresh. Repeat startup after
  dependency or image changes.
- `npm run stack -- stop` stops this project including any Stripe listener.
  Keep the named database, shop (including uploads), sessions and certificates
  volumes and the ignored `.data/unified` directory together. The database
  holds Woo orders and carts. SQLite holds favourites, order ownership and
  cart tokens. Keep browser cookies to retain guest access. Never prune
  volumes, run down with -v or delete credentials to retry startup.
- `docker compose -p ministore-unified ps` shows service health. Only Caddy
  publishes ports. Check port conflicts and Docker resources before retrying.
  Mail is captured in `.data/unified/mail/messages.jsonl`.
- On the first start or upgrade, the shop imports 474 photos for the 194
  source products. Missing originals are downloaded from `cdn.dummyjson.com`
  into `commerce/cli/media/`. Allow several minutes for WordPress to generate
  thumbnails. Rerun `npm run stack` after an interrupted import. To retry on
  a running shop, use `npm run stack -- photos`. Products with custom featured
  images or galleries are skipped. See the [media review](woocommerce-progress.md)
  before distributing photos.
- The shop also seeds homepage uploads and trading fixtures. It does not import existing wp-env
  data. Continue using `npm run commerce:start` and `npm run dev` for that shop.
  Next reads `WOO_INTERNAL_URL` for server requests and media rewrites,
  `WOO_PUBLIC_URL` for admin links and trusted Woo images, and
  `NEXT_PUBLIC_SITE_URL` for storefront metadata. Use origins without paths.
  Compose supplies `http://wordpress` and `https://ministore.local`.
  Without overrides the original 8898 and 3000 defaults apply.

## Optional Stripe sandbox

Use a dedicated sandbox. Put only the following two lines with your own test
values in the ignored `.data/commerce/stripe.env`. The existing sandbox file
can be reused. Do not enter keys in admin, shell arguments or source files.

```dotenv
STRIPE_PUBLISHABLE_KEY=pk_test_REPLACE
STRIPE_SECRET_KEY=sk_test_REPLACE
```

Run `npm run stack`. If the file is missing, checkout offers cash on delivery
only. If the file exists but the listener fails to start, the wrapper warns
and keeps cash on delivery available. Correct the keys or connection and
rerun the command. Use `npm run stack -- stripe` to require a working sandbox
and fail startup checks if it is unavailable.

The containerized CLI listens until stopped.
There is no 15-minute storefront timer. The listener checks test prefixes,
verifies signed test events and forwards the original bytes and signature
for payment success, failure and refunds to Woo. Only the listener mounts
the key file. It provides Woo with temporary gateway settings and Next with
a separate short-lived capability and publishable key on memory volumes.
These renew every 20 seconds and expire within one minute of a crash.
Rerun the command if the listener exits. Keep it running through payment
confirmation and refunds. Avoid using the older sandbox runner concurrently.

Choose **Stripe test card** at checkout. Use 4242 4242 4242 4242 with a
future expiry and fictional CVC. Sandbox purchases affect local stock.
Check Orders and Stripe before retrying an interrupted transaction.
Run `npm run stack -- cod` to turn cards off for this run. The original timed wp-env runner
remains available separately.

## Verification

Install host dependencies with `npm ci` and `npx playwright install chromium`.
Run `node tests/stack.mjs`. It expects cards when the test key file exists.
Append `--cod` for cash-only or fallback mode, or `--stripe` to require cards.
The browser test checks Caddy's certificate against the exported CA,
maps the hostname for Chromium, checks that product 1 displays a decoded
WooCommerce photo, adds it to the basket and opens checkout and admin.
Append `--restart` to stop and restart this stack in the selected mode and check the
basket, admin session, seeded completed order and placeholder file. Avoid
concurrent edits during that test. No purchase is submitted.

With the listener running, test altered, live-flagged and signed synthetic
events in PowerShell using the following command.

```powershell
Get-Content tests/stack-webhook.mjs -Raw | docker compose -p ministore-unified exec -T stripe node --input-type=module
```

## Search visibility

Local WordPress and Next remain excluded. An empty /sitemap.xml is expected. Use [the SEO checks](seo.md) to verify the public response and [the editor guide](seo-guide.md) to review settings. No plugin installation or seed is required.

## Reporting

The existing MU plugin mount includes Website Insights. After startup open [Overview](https://ministore.local/wp-admin/admin.php?page=website-insights) to populate dashboard caches. Local HTTP blocks and captured mail remain enabled. See [simulation, permissions and checks](website-insights.md).
