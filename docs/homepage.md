# Editing MiniStore Home

Open **Home** in the WordPress sidebar or **Edit homepage** in the Website overview.
Both use SME Core's shortcut to the same static page. Administrators and editors
with permission to edit the page can use Gutenberg. Use List View to jump between
sections. Click text to change it. Open **Settings → Block** for additional controls.

- **MiniStore Hero** — Replace image opens the Media Library. Use JPEG, PNG or
  WebP. Edit the tagline and button on the image. Search for a destination
  category or choose All products. The wordmark stays fixed.
- **Popular Categories** — Edit the heading and shared button text. Use the
  arrows to order categories. Remove one with × to make room at the eight-item
  limit, then search by name in Add category.
- **Promotional Content Tiles** — Edit each image and title. All four share
  a shopping label. The heading is for screen readers on the public site.
  Move a tile with the sidebar arrows to move its image, copy and destination
  together. On desktop the first two tiles form the left column.
- **Featured Products** — Choose up to ten products and use the same add,
  remove and order controls. Edit the heading, View all label and destination.
  Manage product details, photos, prices and availability in WooCommerce.

Text fields accept 80 characters. Blank text or missing pictures use the
original storefront fallbacks. Empty lists use available catalogue defaults.
Unavailable selections are skipped. A missing hero or View all destination
opens all products. A tile first falls back to its original category.

## Preview, publish and recover

Use **View → Preview** to open Next.js in a new tab. The editor canvas shows
representative cards. Check responsive cropping, fallback items, carousels,
prices and hover behaviour in the actual preview. Use the same signed-in browser.
For wp-env open WordPress on `http://localhost:8898` and run Next on
`http://localhost:3000` using the same hostname. The unified stack uses
`https://ministore.local` for both.

On an already published Home page **Save** publishes your changes. Use
Preview for work in progress. Switching the whole page to Draft removes
its published content from the public endpoint and the storefront falls back
to defaults. Use **Publish** to make a draft public. WordPress provides
autosave recovery and **Page → Revisions**. Compare the saved versions,
restore the one you want and reload the store. Restoring a revision changes
the published page immediately. Avoid editing the same page in two sessions.

Gutenberg saves an autosave for the current user. WordPress checks edit access
and issues a five-minute, HttpOnly preview cookie scoped to `/home-preview`.
Next forwards the ticket and WordPress login cookie server-side to the private
POST endpoint. WordPress validates the login, session, expiry and capability
and reads that user's current autosave or the saved page. The preview uses
the shared StoreHome component, no-store responses and noindex. Reopen Preview
after expiry. A copied URL alone gives no access. Normal navigation leaves
preview. Media Library files retain their usual public upload URLs.

## Provisioning and rollback

Run `npm run stack` for the unified stack or `npm run commerce:setup` for
a fresh wp-env installation. Fresh setup imports the five originals and maps
fixture category slugs and source products to local WooCommerce IDs. On an
existing installation the saved `ministore_home_v1` option takes precedence.
To migrate just the running unified site without restarting services, run

```sh
docker compose -p ministore-unified exec -T cli wp eval-file /ministore-cli/home.php
```

For an existing wp-env use `npm run commerce:start`. The same CLI file runs
after the content fixture. It records the previous front page options in
`ministore_previous_front`, creates a separate published Home page, records its
ID in `ministore_home_page` and sets the static front page. Existing pages,
posts page, Woo page assignments, attachments and original option stay in
place. Repeated provisioning reasserts the front page assignment and leaves
the page content and publication status alone. Restore a trashed Home from
Pages before running setup again.

For a full rollback, back up the database and export any Gutenberg edits
you need. Inspect `wp option get ministore_previous_front --format=json`
in the appropriate CLI container. Restore its values with
`wp option update page_on_front <previous-id>` and
`wp option update show_on_front <previous-mode>`. Return the application
and mounted plugins to Stage 1 commit `336f673`. The previous editor reads
the untouched original option. Keep the Home page and marker to resume
Stage 2 with its edits. Changes made in either editor do not synchronise
with the other. Choose which version to retain before switching back.

## Developer notes

The MU plugin under `commerce/mu-plugins/home/` registers four dynamic blocks
from block.json. Only Home loads the scripts, canvas styles, catalogue choices
and template lock. Native MediaUpload, InspectorControls and ComboboxControl
handle media and selection. This local catalogue is small enough to preload
published, visible, mapped product summaries once in the editor. For a large
catalogue use paginated authenticated search. The canvas omits live commerce
interactions and uses representative images. The storefront resolves category
images from the first matching product as before.

The blocks store attributes in post content. The REST save filter checks the
ordered structure and normalises the allowed fields. The public GET
`/wp-json/ministore/v1/content` reads only the published, unprotected page,
maps public products to source IDs, terms to slugs and uploads to local
`/woo-media/` paths. Next fetches without caching, validates with Zod in
`src/lib/content.ts` and combines the result with the Woo catalogue. No block
HTML enters React. No rebuild is needed for editorial changes.

Administrators use the same locked layout. To extend it, add metadata with
content roles, update SECTIONS, the editor, sanitisation and projection,
then the typed adapter, defaults and shared StoreHome component. Prepare a
versioned migration for existing pages and revisions before requiring a new
structure. Test against a backup. Keep the vendored SME Core unchanged.

## Verification

- Run `node tests/admin-sidebar.mjs` for both roles on HTTPS.
- Run `node tests/home-parity.mjs before` before migration and repeat with
  `after` on the same machine. Chrome checks six widths, exact pixels, text,
  links, mobile menu and favourites. Captures go under `.data/stage2/`.
- On an idle local fixture with a current revision, `node tests/gutenberg.mjs`
  temporarily publishes an edit, repeats migration and restores the revision.
  Avoid concurrent edits. If interrupted, restore the pre-test revision.
- Run `npm run commerce:verify` on wp-env. With the original photos and
  production build run `node tests/home.mjs` then `node tests/home.mjs --edit`
  to check the wp-env seed, offline fallback and restoration.
