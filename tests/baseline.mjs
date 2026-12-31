import assert from "node:assert/strict";
import { mkdir, mkdtemp, writeFile } from "node:fs/promises";
import { createServer } from "node:http";
import { once } from "node:events";
import { DatabaseSync } from "node:sqlite";
import { chromium } from "playwright";
import next from "next";
import { audit } from "./audit.mjs";
import { existsSync, readFileSync } from "node:fs";
import sharp from "sharp";
import snapshot from "../src/data/products.json" with { type: "json" };

await mkdir(".data", { recursive: true });
const output = await mkdtemp(".data/woo-");
console.log(output);
Object.assign(process.env, {
  NODE_ENV: "production",
  DATABASE_URL: "",
  MINISTORE_DB_PATH: output + "/shop.sqlite",
  MINISTORE_ADMIN_PASSWORD: "baseline-only",
  NEXT_TELEMETRY_DISABLED: "1",
  NEXT_PUBLIC_UMAMI_WEBSITE_ID: "",
});

const originalFetch = globalThis.fetch;
let offline = false;
let freshReads = 0;
let dummyRequests = 0;
globalThis.fetch = async (input, init) => {
  const url = new URL(input.url ?? input);
  if (url.hostname.endsWith("dummyjson.com")) {
    dummyRequests++;
    throw Error("DummyJSON blocked");
  }
  if (url.port === "8898") {
    if (offline) throw Error("Woo offline");
    if (url.pathname.endsWith("/products") && url.searchParams.get("page") === "1") {
      assert.equal(init?.cache ?? input.cache, "no-store");
      freshReads++;
    }
  }
  return originalFetch(input, init);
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
  page.setDefaultTimeout(45000);
  const errors = [];
  page.on("pageerror", error => errors.push(error.name));
  await page.route("**/*", route => {
    const url = new URL(route.request().url());
    if (url.href.includes("dummyjson.com")) dummyRequests++;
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
    results.push({ file, overflow, violations: await audit(page) });
    console.log(file, overflow);
  }


  await visit("/");
  await capture("home", page.getByRole("searchbox"));
  await page.keyboard.press("Tab");
  assert.equal(await page.locator(":focus").getAttribute("href"), "#main-content");
  await page.keyboard.press("Enter");
  await page.waitForURL("**/#main-content");
  await visit("/");
  await page.getByRole("searchbox").fill("mascara");
  await capture("suggestions", page.locator('#product-suggestions a[href="/products/1"]'));
  await visit("/products?category=beauty&sort=low-high");
  assert.equal(await page.getByLabel("Category", { exact: true }).inputValue(), "beauty");
  await capture("filtered", main.locator('a[href="/products/1"]').first());
  await visit("/products/1");
  await capture("simple", main.getByRole("heading", { name: snapshot.products[0].title }));
  await button("Add to favourites").click();
  await page.getByText(/added to favourites/i).first().waitFor();
  await visit("/favourites");
  await capture("favourites", main.locator('a[href="/products/1"]').first());
  await visit("/products/83");
  assert(await button("Add to basket").isDisabled());
  assert(await button("S").isDisabled());
  const { media } = JSON.parse(readFileSync(".data/commerce/catalogue.json"));
  if (media.photos) {
    const second = button("View image 2 of 4");
    await second.click();
    assert.equal(await second.getAttribute("aria-pressed"), "true");
    await button("View image 1 of 4").click();
  } else {
    assert.equal(media.placeholders, 194);
    console.log("Placeholder catalogue, no multi-image gallery");
  }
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
  assert(await button("Place order").isEnabled());
  await main.getByText("£33.49", { exact: true }).waitFor();

  if (width === 1440) {
    const other = await browser.newPage({ baseURL });
    await other.goto("/basket");
    await other.getByText("Your basket is empty").waitFor();
    await other.goto("/products/1");
    await other.getByRole("button", { name: "Add to basket", exact: true }).first().click();
    await other.locator('dialog a[href="/basket"]').click();
    await other.locator("main").getByText("£9.99", { exact: true }).first().waitFor();
    await visit("/products/83");
    await button("L").click();
    await button("Add to basket").click();
    await basketLink.click();
    await main.locator("aside").getByText("£59.98", { exact: true }).waitFor();
    await visit("/basket");
    await main.getByText("M", { exact: true }).waitFor();
    await main.getByText("L", { exact: true }).waitFor();
    await main.getByRole("button", { name: /Increase quantity of .*M$/ }).click();
    await page.getByRole("alert").first().waitFor();
    await main.locator("aside").getByText("£59.98", { exact: true }).waitFor();
    await main.getByRole("button", { name: /Increase quantity of .*L$/ }).click();
    await main.getByText("£89.97", { exact: true }).waitFor();
    await main.getByRole("button", { name: /Decrease quantity of .*M$/ }).click();
    await main.locator("aside").getByText("£59.98", { exact: true }).waitFor();
    await button("Continue to checkout").click();
    await page.locator("#deliveryMethod").selectOption("premium");
    await main.getByText("£64.48", { exact: true }).waitFor();
    await button("Have a discount code?").click();
    await page.locator("#discountCodeInput").fill("mini-expired");
    await button("Apply").click();
    await page.getByText(/Check the code, expiry/).waitFor();
    await page.locator("#discountCodeInput").fill("mini-five");
    await button("Apply").click();
    await main.getByText("£59.48", { exact: true }).waitFor();
    await visit("/checkout");
    await main.getByText("£59.48", { exact: true }).waitFor();
    assert.equal(await page.locator("#deliveryMethod").inputValue(), "premium");
    await button("Discount code mini-five").click();
    await capture("coupon", button("Remove"));
    await button("Remove").click();
    await main.getByText("£64.48", { exact: true }).waitFor();
    await other.reload();
    await other.locator("main").getByText("£9.99", { exact: true }).first().waitFor();
    assert.equal(await other.locator("main").getByText("L", { exact: true }).count(), 0);
    await other.close();

    // Simulate a token Woo no longer recognises in this disposable session.
    const cookies = await page.context().cookies();
    const session = cookies.find(cookie => cookie.name === "ministore_session_v2");
    assert(session?.httpOnly);
    const db = new DatabaseSync(process.env.MINISTORE_DB_PATH);
    try {
      const row = JSON.parse(db.prepare("SELECT data FROM shop_sessions WHERE id=?").get(session.value).data);
      assert(row.cartToken && !(await page.content()).includes(row.cartToken));
      row.cartToken = "invalid";
      db.prepare("UPDATE shop_sessions SET data=? WHERE id=?").run(JSON.stringify(row), session.value);
    } finally { db.close(); }
    await visit("/basket");
    await main.getByText("Your basket is empty").waitFor();
    await visit("/favourites");
    await main.locator('a[href="/products/1"]').first().waitFor();
    await visit("/products/1");
    await button("Add to basket").click();
    await basketLink.click();
    await visit("/basket");
    await main.locator("aside").getByText("£9.99", { exact: true }).waitFor();
    console.log("Invalidated cart recovered with favourites intact");
    console.log("Independent sessions, size edits, rejection, shipping and coupons passed");
  }
  assert.deepEqual(errors, []);
  await page.close();
}

let browser;
try {
  browser = await chromium.launch();
  if (process.argv.includes("--purchase")) {
    const { purchaseJourney } = await import("./purchase.mjs");
    results.push(...await purchaseJourney(browser, baseURL, output));
  } else for (const width of [1440, 390, 320]) await journey(browser, width);
  const page = await browser.newPage({ baseURL });
  const items = [];
  for (let i = 1; i <= 5; i++) {
    const response = await fetch(baseURL + "/api/products?pageSize=48&page=" + i);
    assert.equal(response.status, 200);
    const body = await response.json();
    assert.equal(body.total, 194);
    items.push(...body.items);
  }
  assert.deepEqual(items.map(p => p.id), snapshot.products.map(p => p.id));
  assert.equal(items.flatMap(p => p.sizes).length, 60);
  assert.equal(items[1].stock, 0);
  assert.equal(items[2].stock, 1);
  assert.equal(items[3].price, 9.99);
  assert.equal(items[3].regularPrice, 12.99);
  assert.deepEqual(items[82].sizes.map(size => size.stock), [0, 1, 5, 8]);
  assert(items.every(p => p.images.every(image => image.startsWith("/woo-media/"))));
  offline = true;
  assert.equal((await fetch(baseURL + "/api/products")).status, 503);
  await page.goto("/products/1");
  await page.getByText("Unable to load the shop").waitFor();
  assert.equal(await page.getByText(/£/).count(), 0);
  await page.screenshot({ path: output + "/outage.png" });
  offline = false;
  await page.getByRole("button", { name: "Try again" }).click();
  await page.getByRole("heading", { name: snapshot.products[0].title }).waitFor();
  await page.close();
  assert.equal(dummyRequests, 0);
  assert(results.every(result => result.overflow === 0));
  // Phase 1 used stub images and simulated orders. Report differences for
  // review without treating those intentional changes as pixel failures.
  for (const result of results) {
    const reference = ".data/baseline-SFylr1/" + result.file;
    if (!existsSync(reference)) continue;
    const [before, after] = await Promise.all(
      [reference, output + "/" + result.file].map(path =>
        sharp(path).removeAlpha().raw().toBuffer({ resolveWithObject: true })),
    );
    assert.equal(before.info.width, after.info.width);
    let changed = 0;
    const length = Math.min(before.data.length, after.data.length);
    for (let i = 0; i < length; i += 3) {
      if (before.data.readUIntBE(i, 3) !== after.data.readUIntBE(i, 3)) changed++;
    }
    result.phase1 = {
      heightDelta: after.info.height - before.info.height,
      changedPixelsInOverlap: changed,
    };
  }
  await writeFile(output + "/results.json", JSON.stringify({ freshReads, dummyRequests, products: items.length, recovered: true, results }, null, 2));
  assert.deepEqual(results.filter(result => result.violations.length), []);
} catch (error) {
  console.error(error);
  process.exitCode = 1;
} finally {
  await browser?.close();
  server.close();
  await app.close();
}
