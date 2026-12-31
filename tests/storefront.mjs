import { chromium } from "playwright";
import { randomBytes } from "node:crypto";
import assert from "node:assert/strict";
import { challenge, fillCard } from "../commerce/sandbox-card.mjs";

export async function journey(baseURL, php, stripe) {
  const browser = await chromium.launch();
  const email = "sandbox-" + randomBytes(8).toString("hex") + "@example.invalid";
  const orders = () => JSON.parse(php("sandbox", email, true)).orders;
  const page = await browser.newPage({ baseURL });
  page.setDefaultTimeout(90000);
  const pay = page.getByRole("button", { name: /with test card/ });
  try {
    await page.goto("/products/1");
    await page.getByRole("button", { name: "Add to basket", exact: true }).first().click();
    await page.locator('dialog a[href="/basket"]').click();
    await page.getByRole("button", { name: "Continue to checkout" }).click();
    for (const [field, value] of Object.entries({
      name: "Example Shopper", email, address: "1 Fictional Lane", city: "London", postcode: "SW1A 1AA",
    })) await page.locator("#" + field).fill(value);
    await page.getByLabel("Stripe test card").check();
    await fillCard(page, "main", "4000000000000002");
    console.log("Submitting test decline");
    await pay.click();
    await page.locator("main [role=alert]").first().waitFor({ timeout: 90000 });
    assert.match(await page.locator("main [role=alert]").first().innerText(), /Card payment failed/);
    const [failed] = orders();
    assert.equal(failed.status, "failed");
    console.log("Decline confirmed on order", failed.id);
    await page.getByLabel("Cash on delivery").check();
    await page.getByLabel("Stripe test card").check();
    await fillCard(page, "main", "4000000000003220");
    await Promise.all([
      page.waitForResponse(response => response.url() === baseURL + "/checkout" && response.request().method() === "POST"),
      pay.click(),
    ]);
    await challenge(page);
    await page.waitForURL("**/orders/" + failed.id);
    await page.getByText("Stripe test card - Paid").waitFor();
    const paid = orders();
    assert.equal(paid.length, 1);
    assert.equal(paid[0].paid, true);
    const other = await browser.newPage({ baseURL });
    assert.equal((await other.goto("/orders/" + failed.id)).status(), 404);
    await page.goto("/basket");
    await page.getByText("Your basket is empty").waitFor({ timeout: 15000 });
    console.log("Paid same order, isolated history and empty basket verified.");
    const refund = await stripe("refunds", { payment_intent: paid[0].intent });
    assert.equal(refund.status, "succeeded");
    for (let i = 0; i < 15; i++) {
      if (orders()[0].status === "refunded") break;
      await page.waitForTimeout(1000);
    }
    await page.goto("/orders/" + failed.id);
    await page.getByText("Stripe test card - Refunded").waitFor();
    console.log("Refund confirmed.");
  } catch (error) {
    console.log("Checkout state", new URL(page.url()).pathname, await page.locator("main h1").allTextContents(), await page.locator("main [role=alert]").allTextContents(),
      orders().map(o => [o.id, o.status, o.paid]));
    throw error;
  } finally {
    await browser.close();
  }
}
