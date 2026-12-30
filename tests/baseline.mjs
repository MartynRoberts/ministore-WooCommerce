import assert from "node:assert/strict";
import { mkdir, mkdtemp, writeFile } from "node:fs/promises";
import { createServer } from "node:http";
import { once } from "node:events";
import { chromium } from "playwright";
import next from "next";
import snapshot from "../src/data/products.json" with { type: "json" };

await mkdir(".data", { recursive: true });
const output = await mkdtemp(".data/baseline-");
console.log(output);
Object.assign(process.env, {
  NODE_ENV: "production",
  DATABASE_URL: "",
  MINISTORE_DB_PATH: output + "/shop.sqlite",
  MINISTORE_ADMIN_PASSWORD: "baseline-only",
  NEXT_TELEMETRY_DISABLED: "1",
});

// Only the test process supplies synthetic stock, including fresh checkout reads.
const products = snapshot.products.map(product => ({ ...product, stock: 20 }));
const originalFetch = globalThis.fetch;
let freshReads = 0;
globalThis.fetch = async (input, init) => {
  const url = new URL(input.url ?? input);
  if (url.origin !== "https://dummyjson.com") return originalFetch(input, init);
  if (url.pathname === "/products") {
    if (init?.cache === "no-store" || input.cache === "no-store") freshReads++;
    return Response.json({ ...snapshot, products });
  }
  const product = products.find(item => url.pathname === "/products/" + item.id);
  return product ? Response.json(product) : new Response(null, { status: 404 });
};

const server = createServer().listen(0, "127.0.0.1");
await once(server, "listening");
const baseURL = "http://127.0.0.1:" + server.address().port;
const app = next({ dev: false, hostname: "127.0.0.1", port: server.address().port });
await app.prepare();
server.on("request", app.getRequestHandler());
const results = [];

async function journey(browser, width) {
  const page = await browser.newPage({
    baseURL, viewport: { width, height: width === 1440 ? 900 : 844 },
    reducedMotion: "reduce", locale: "en-GB",
  });
  page.setDefaultTimeout(8000);
  const errors = [];
  page.on("pageerror", error => errors.push(error.name));
  // Preserve layout and gallery length without relying on the remote image CDN.
  await page.route("**/*", route => {
    const url = new URL(route.request().url());
    const image = url.searchParams.get("url") ?? url.href;
    if (image.startsWith("https://cdn.dummyjson.com/")) {
      return route.fulfill({ contentType: "image/svg+xml", body:
        '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="400"><rect width="400" height="400" fill="#edf1f5"/><path fill="#8294a6" d="M100 270l80-120 50 70 30-40 50 90Z"/></svg>' });
    }
    return url.origin === baseURL ? route.continue() : route.abort();
  });

  const button = name => page.getByRole("button", { name, exact: true }).first();
  const main = page.locator("main");
  async function visit(path) {
    assert.equal((await page.goto(path)).status(), 200);
    await page.waitForLoadState("networkidle");
  }
  async function capture(name, target) {
    await target.waitFor();
    await page.evaluate(async () => {
      window.scrollTo(0, 0);
      await document.fonts.ready;
      await Promise.all([...document.images].map(img => {
        img.loading = "eager";
        return img.decode();
      }));
    });
    const file = width + "-" + name + ".png";
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    const mask = [
      main.locator("address"),
      main.getByText(/^Thanks,/),
      main.getByText(/^[a-f0-9-]{36}$/),
      main.getByText(/^\d{1,2} [A-Za-z]+ \d{4},/),
    ];
    // Hide only the date in the history row, keeping status and total visible.
    if (name === "history") {
      await target.locator("p").last().evaluate(row => {
        row.textContent = row.textContent.replace(/^[^·]+/, "01/01/2026 ");
      });
    }
    await page.screenshot({
      mask, maskColor: "#cbd5e1", path: output + "/" + file,
      fullPage: name !== "drawer", animations: "disabled",
    });
    results.push({ file, overflow });
    console.log(file, overflow);
  }

  const reads = freshReads;
  await visit("/");
  await capture("home", page.getByRole("searchbox"));
  await page.getByRole("searchbox").fill("mascara");
  await capture("suggestions", page.locator('#product-suggestions a[href="/products/1"]'));
  await visit("/products?category=beauty&sort=low-high");
  assert.equal(await page.getByLabel("Category", { exact: true }).inputValue(), "beauty");
  await capture("filtered", main.locator('a[href="/products/1"]').first());
  await visit("/products/1");
  await capture("simple", main.getByRole("heading", { name: products[0].title }));
  await button("Add to favourites").click();
  await page.getByText(/added to favourites/i).first().waitFor();
  await visit("/favourites");
  await capture("favourites", main.locator('a[href="/products/1"]').first());
  await visit("/products/83");
  assert(await button("Add to basket").isDisabled());
  await button("M").click();
  await capture("clothing", button("M"));
  await button("Add to basket").click();
  const basketLink = page.locator('dialog a[href="/basket"]');
  await page.locator("dialog").getByText("Size M", { exact: true }).waitFor();
  await capture("drawer", basketLink);
  await basketLink.click();
  await page.waitForURL("**/basket");
  await capture("basket", button("Continue to checkout"));
  await button("Continue to checkout").click();
  await capture("checkout", page.locator('input[name="name"]'));
  for (const [field, value] of Object.entries({
    name: "Test Shopper", email: "test@example.com", address: "1 Example Road",
    city: "London", postcode: "SW1A 1AA",
  })) await page.locator('input[name="' + field + '"]').fill(value);
  await button("Place demo order").click();
  await capture("confirmation", main.getByRole("heading", { name: "Order confirmed", level: 1 }));
  const orderPath = new URL(page.url()).pathname;
  await visit("/orders");
  await capture("history", main.locator('a[href="' + orderPath + '"]').filter({ hasText: "paid · £33.49" }));
  assert.equal(await main.locator('a[href^="/orders/"]').count(), 1);
  assert.equal(freshReads - reads, 2);
  assert.deepEqual(errors, []);
  await page.close();
}

let browser;
try {
  browser = await chromium.launch();
  for (const width of [1440, 390, 320]) await journey(browser, width);
  await writeFile(output + "/results.json", JSON.stringify({ freshReads, results }, null, 2));
} catch (error) {
  console.error(error);
  process.exitCode = 1;
} finally {
  await browser?.close();
  server.close();
  await app.close();
}
