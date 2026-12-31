import assert from "node:assert/strict";
import { existsSync, readFileSync } from "node:fs";
import { request } from "playwright";
import { filename } from "./media.mjs";
import { rows } from "./catalogue.mjs";

async function catalogue(client, report) {
  const items = new Map();
  for (const suffix of ["", "&type=variation"]) {
    let pages = 1;
    for (let page = 1; page <= pages; page++) {
      const response = await client.get("/wp-json/wc/store/v1/products?per_page=100&page=" + page + suffix);
      assert.equal(response.status(), 200);
      pages = Number(response.headers()["x-wp-totalpages"]);
      for (const product of await response.json()) items.set(product.id, product);
    }
  }
  const expected = new Set();
  const photos = [];
  const local = "http://localhost:8898";
  for (const row of rows) {
    const entry = report.products.find(p => p.source === row.id);
    assert.equal(entry.path, "/products/" + row.id);
    const parent = items.get(entry.id);
    assert.equal(parent.permalink, entry.url);
    assert.equal(parent.type, row.sizes.length ? "variable" : "simple");
    assert(parent.categories.some(category => category.slug === row.category), entry.sku);
    assert.deepEqual(parent.images.map(image => image.id), entry.images, entry.sku);
    if (entry.images[0] !== report.placeholder) {
      assert.equal(parent.images.length, row.images.length, entry.sku);
      parent.images.forEach((image, index) => {
        assert.equal(new URL(image.src).origin, local);
        photos.push({ src: image.src, original: row.images[index], sku: entry.sku });
      });
    }
    assert.equal(parent.variations.length, row.sizes.length);
    for (const size of ["", ...row.sizes]) {
      const item = size ? items.get(entry.variations[size]) : parent;
      const sku = "MINI-" + row.id + (size ? "-" + size : "");
      assert.equal(item?.sku, sku);
      expected.add(item.id);
      if (size) {
        const child = parent.variations.find(v => v.id === item.id);
        assert.deepEqual(child.attributes, [{ name: "Size", value: size }]);
      }
      assert.equal(item.prices.currency_code, "GBP");
      assert.equal(item.prices.currency_minor_unit, 2);
      assert.equal(item.prices.regular_price, String(Number(row.regular.replace(".", ""))), sku);
      assert.equal(item.prices.price, String(Number((row.sale || row.regular).replace(".", ""))), sku);
      if (item.type !== "variable") {
        const stock = row.stock[size || "Standard"];
        assert.equal(item.is_in_stock, stock > 0, sku);
        if (stock) assert.equal(item.add_to_cart.maximum, stock, sku);
      }
    }
  }
  assert.equal(expected.size, 254);
  console.log("194 products and 60 variations matched.", items.size - expected.size, "other records.");
  assert.equal((await client.get(items.get(report.products[0].id).images[0].src)).status(), 200);
  if (photos.length) {
    assert.equal(photos.length, rows.flatMap(row => row.images).length);
    const remaining = [...photos];
    async function checkPhoto() {
      while (remaining.length) {
        const { src, original, sku } = remaining.pop();
        const response = await client.get(src);
        assert.equal(response.status(), 200, src);
        assert.equal(response.headers()["content-type"], "image/webp", src);
        const path = "commerce/cli/media/" + filename(original);
        if (existsSync(path)) assert((await response.body()).equals(readFileSync(path)), sku + " " + src);
        await response.dispose();
      }
    }
    await Promise.all(Array.from({ length: 5 }, checkPhoto));
    console.log(photos.length, "local product images verified.");
  }
  return items;
}

export async function verify(password, report, fixtures) {
  const baseURL = "http://localhost:8898";
  const client = await request.newContext({ baseURL });
  try {
    const items = await catalogue(client, report);
    const cart = await client.get("/wp-json/wc/store/v1/cart");
    assert.equal(cart.status(), 200);
    const body = await cart.json();
    assert.deepEqual(body.items, []);
    assert.equal(body.totals.currency_code, "GBP");
    assert.equal(body.totals.total_price, "0");
    console.log("Empty GBP cart OK.");
    await client.get("/wp-login.php");
    const login = await client.post("/wp-login.php", {
      form: { log: "admin", pwd: password, testcookie: "1" },
      maxRedirects: 0,
    });
    assert.equal(login.status(), 302);
    const admin = await client.get("/wp-admin/plugins.php");
    assert.equal(admin.status(), 200);
    assert.match(await admin.text(), /data-plugin="woocommerce\/woocommerce.php"/);
    console.log("Authenticated WP admin OK.");
    const nonce = await client.get("/wp-admin/admin-ajax.php?action=rest-nonce");
    const response = await client.get("/wp-json/wc-analytics/customers?per_page=100", {
      headers: { "X-WP-Nonce": await nonce.text() },
    });
    assert.equal(response.status(), 200);
    const customers = await response.json();
    for (const id of [fixtures.one, fixtures.two]) {
      const row = customers.find(customer => customer.user_id === id);
      assert(row, "WooCommerce Customers report row");
      assert(row.orders_count >= 1, "Expected a reportable order for each fixture customer");
    }
    const orders = await client.get("/wp-admin/admin.php?page=wc-orders");
    const html = await orders.text();
    for (const status of ["pending", "processing", "completed", "cancelled"]) {
      assert(html.includes("id=" + fixtures[status] + '"') || html.includes("order-" + fixtures[status] + '"'), status + " admin row");
    }
    console.log("Admin customers and four historical orders OK.");
    for (const source of [4, 83]) {
      const item = items.get(report.products.find(p => p.source === source).id);
      const edit = await client.get("/wp-admin/post.php?post=" + item.id + "&action=edit");
      assert.equal(edit.status(), 200);
      const html = await edit.text();
      const value = name => html.match(new RegExp('<input[^>]*name="' + name + '"[^>]*>'))?.[0]
        .match(/value="([^"]*)"/)?.[1];
      const title = rows.find(row => row.id === source).title;
      assert.equal(value("post_title")?.replaceAll("&amp;", "&"), title);
      assert.equal(item.name.replaceAll("&#38;", "&"), title);
      assert.equal(value("_sku"), item.sku);
      if (source === 4) {
        assert.equal(value("_regular_price"), "12.99");
        assert.equal(value("_sale_price"), "9.99");
      } else {
        assert(/S\s*\|\s*M\s*\|\s*L\s*\|\s*XL/.test(html), "Admin Size options");
      }
      console.log("Admin edit form matched", item.sku, title);
    }
  } finally {
    await client.dispose();
  }
  const last = readFileSync(".data/commerce/mail/messages.jsonl", "utf8").trim().split("\n").at(-1);
  assert.equal(JSON.parse(last).subject, "MiniStore capture check");
  console.log("Mail found outside the web root.");
  const { trading } = await import("./trading.mjs");
  await trading(fixtures);
}
