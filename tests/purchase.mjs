import assert from "node:assert/strict";
import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
import { request } from "playwright";
import { audit } from "./audit.mjs";

const woo = "http://127.0.0.1:8898";
const email = "checkout@example.invalid";
const button = (page, name) => page.getByRole("button", { name, exact: true }).first();

async function prepare(page) {
  page.setDefaultTimeout(120000);
  await page.goto("/products/83");
  await button(page, "M").click();
  await button(page, "Add to basket").click();
  await page.locator('dialog a[href="/basket"]').click();
  await button(page, "Continue to checkout").click();
  for (const [field, value] of Object.entries({
    name: "Example Shopper", email, address: "1 Fictional Lane", city: "London", postcode: "SW1A 1AA",
  })) await page.locator("#" + field).fill(value);
  await page.locator("main").getByText("£33.49", { exact: true }).waitFor();
}

async function stock() {
  const catalogue = JSON.parse(readFileSync(".data/commerce/catalogue.json"));
  const product = catalogue.products.find(p => p.source === 83);
  const response = await fetch(woo + "/wp-json/wc/store/v1/products/" + product.id);
  return (await response.json()).extensions.ministore.sizes.find(size => size.label === "M").stock;
}

async function verifyAdmin(id) {
  const client = await request.newContext({ baseURL: "http://localhost:8898" });
  try {
    await client.get("/wp-login.php");
    const pwd = readFileSync(".data/commerce/admin-password", "utf8").trim();
    await client.post("/wp-login.php", { form: { log: "admin", pwd, testcookie: "1" }, maxRedirects: 0 });
    const html = await (await client.get("/wp-admin/admin.php?page=wc-orders&action=edit&id=" + id)).text();
    assert(html.includes(id) && html.includes("33.49") && html.includes("Stock levels reduced"));
    console.log("Woo admin", id, html.match(/Stock hold of \d+ minutes/)?.[0]);
    const mail = readFileSync(".data/commerce/mail/messages.jsonl", "utf8").trim().split("\n").map(JSON.parse);
    assert(mail.some(m => m.to === email && m.message.includes(id) && m.message.includes("33.49")));
  } finally {
    await client.dispose();
  }
}

export async function purchaseJourney(browser, baseURL, output) {
  const pages = await Promise.all([1440, 390].map(width =>
    browser.newPage({ baseURL, viewport: { width, height: 900 }, reducedMotion: "reduce" })));
  assert.equal(await stock(), 1);
  await Promise.all(pages.map(prepare));
  assert.equal(await stock(), 1);

  // Race two buyers. Replay the winning POST, then lose the original response.
  const original = globalThis.fetch;
  let replay;
  globalThis.fetch = async (input, init) => {
    const response = await original(input, init);
    if (String(input).endsWith("/v1/checkout") && response.ok) {
      replay = await original(input, { ...init, signal: AbortSignal.timeout(30000) });
      throw new Error("Lost checkout response");
    }
    return response;
  };
  try {
    await Promise.all(pages.map(async page => {
      await button(page, "Place order").click();
      await page.locator('main h1:text("Order confirmed"), main [role=alert], main h1:text("Check your basket")').first().waitFor();
    }));
  } finally {
    globalThis.fetch = original;
  }
  const winners = pages.filter(page => page.url().includes("/orders/"));
  assert.equal(winners.length, 1);
  const [winner] = winners;
  const results = [];
  const other = pages.find(page => page !== winner);
  const id = winner.url().split("/").pop();
  console.log("Winning order", id, "replay", replay?.status);
  const main = winner.locator("main");
  try {
    assert.equal(replay?.status, 409);
    await main.getByText("£33.49", { exact: true }).waitFor();
    await main.getByText(/Payment due on delivery/).waitFor();
    assert.equal(await stock(), 0);
    await verifyAdmin(id);
    await other.goto("/orders/" + id);
    assert.equal(await button(other, "Cancel order").count(), 0);
    assert(!(await other.content()).includes(email));
    await other.goto("/orders");
    await other.getByText("You have no orders in this session.").waitFor();
    const session = (await other.context().cookies()).find(cookie => cookie.name === "ministore_session_v2");
    const denied = await original(woo + "/wp-json/ministore/v1/orders", {
      method: "POST", headers: { "Content-Type": "application/json",
        "X-Mini-Owner": createHash("sha256").update("ministore-orders:" + session.value).digest("hex") },
      body: JSON.stringify({ cancel: id }),
    });
    assert.deepEqual(await denied.json(), []);
    for (const width of [1440, 390, 320]) {
      await winner.setViewportSize({ width, height: 900 });
      const overflow = await winner.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      assert.equal(overflow, 0);
      results.push({ file: width + "-confirmation.png", overflow, violations: await audit(winner) });
      await winner.screenshot({ path: output + "/" + width + "-confirmation.png", fullPage: true,
        maskColor: "#cbd5e1", mask: [main.locator("address"), main.getByText(/^Thanks,/)] });
    }
    await winner.goto("/basket");
    await main.getByText("Your basket is empty").waitFor();
    await winner.goto("/orders");
    assert.equal(await main.locator('a[href^="/orders/"]').count(), 1);
    await main.getByText(/processing.*33.49/).waitFor();
    for (const width of [1440, 390, 320]) {
      await winner.setViewportSize({ width, height: 900 });
      const overflow = await winner.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      const file = width + "-history.png";
      results.push({ file, overflow, violations: await audit(winner) });
      await winner.screenshot({ path: output + "/" + file, fullPage: true });
    }
    return results;
  } finally {
    await winner.goto("/orders/" + id);
    await button(winner, "Cancel order").click();
    await main.getByRole("heading", { level: 1, name: "Order cancelled" }).waitFor();
    assert.equal(await stock(), 1);
    console.log("Cancelled and restored last M");
    await Promise.all(pages.map(page => page.close()));
  }
}
