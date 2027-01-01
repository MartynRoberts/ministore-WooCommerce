import assert from "node:assert/strict";
import { existsSync, readFileSync } from "node:fs";
import { execFileSync } from "node:child_process";
import { connect } from "node:tls";
import { once } from "node:events";
import { createHash } from "node:crypto";
import { chromium } from "playwright";

const baseURL = "https://ministore.local";
const mode = process.argv.includes("--cod") ? "cod" : process.argv.includes("--stripe") ? "stripe" : "start";
const expectCards = mode === "stripe" || (mode === "start" && existsSync(".data/commerce/stripe.env"));
// An unrelated fixture order used to trigger the duplicate checkout guard.
execFileSync("docker", ["compose", "-p", "ministore-unified", "-f", "compose.yaml",
  "exec", "-T", "cli", "wp", "eval", `
    $owner = hash('sha256', wp_generate_uuid4());
    if (ministore_orders($owner) || ministore_orders($owner, wp_generate_uuid4())) {
      WP_CLI::error('Unrelated orders matched a new guest checkout');
    }
  `]);
const socket = connect({ host: "127.0.0.1", port: 443, servername: "ministore.local",
  ca: readFileSync(".data/unified/root.crt") });
await once(socket, "secureConnect");
const pin = createHash("sha256").update(socket.getPeerX509Certificate().publicKey.export({
  type: "spki", format: "der",
})).digest("base64");
socket.end();
const browser = await chromium.launch({ args: [
  "--host-resolver-rules=MAP ministore.local 127.0.0.1", "--ignore-certificate-errors-spki-list=" + pin,
] });
try {
  const page = await browser.newPage({ baseURL });
  page.setDefaultTimeout(60000);
  await page.goto("/products/1");
  const photo = page.locator("main img").first();
  await photo.evaluate(image => image.decode());
  const source = decodeURIComponent(await photo.evaluate(image => image.currentSrc));
  assert.match(source, /\/woo-media\//);
  assert.doesNotMatch(source, /placeholder/i);
  await page.getByRole("button", { name: "Add to basket", exact: true }).first().click();
  await page.locator('dialog a[href="/basket"]').click();
  await page.waitForURL("**/basket");
  const checkout = page.getByRole("button", { name: "Continue to checkout" });
  await checkout.click();
  await page.locator("#name").waitFor();
  assert.equal(await page.getByLabel("Stripe test card").count(), Number(expectCards));
  console.log("Trusted HTTPS, basket and checkout methods OK");
  const staff = await browser.newPage({ baseURL });
  await staff.goto("/wp-admin/");
  await staff.fill("#user_login", "admin");
  await staff.fill("#user_pass", readFileSync(".data/unified/admin-password", "utf8").trim());
  await staff.click("#wp-submit");
  await staff.locator("#wpadminbar").waitFor();
  console.log("WordPress admin login OK");
  if (process.argv.includes("--restart")) {
    const snapshot = () => execFileSync("docker", ["compose", "-p", "ministore-unified", "-f", "compose.yaml",
      "exec", "-T", "cli", "wp", "eval", `
        $ids = get_option('ministore_trading_ids');
        $order = wc_get_order($ids['completed']);
        $file = get_attached_file(get_option('woocommerce_placeholder_image'));
        if (!$order || !is_file($file)) WP_CLI::error('Missing order or upload');
        echo wp_json_encode([$order->get_id(), $order->get_status(), hash_file('sha256', $file)]);
      `], { encoding: "utf8" });
    const before = snapshot();
    const run = (...args) => execFileSync(process.execPath, ["commerce/stack/run.mjs", ...args], { stdio: "inherit" });
    run("stop");
    run(mode);
    assert.equal(snapshot(), before);
    await page.goto("/basket");
    await checkout.waitFor();
    await staff.goto("/wp-admin/");
    await staff.locator("#wpadminbar").waitFor();
    console.log("Basket and administrator sessions survived stop/start");
  }
} finally {
  await browser.close();
}
