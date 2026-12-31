import { chromium } from "playwright";
import { card, authenticate } from "./sandbox-card.mjs";
import assert from "node:assert/strict";
import { randomBytes, createHash } from "node:crypto";
import { spawn, execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { createServer } from "node:http";
import { parseEnv } from "node:util";
import { setTimeout as sleep } from "node:timers/promises";

const origin = "http://localhost:8898";
const cli = ".data/commerce/stripe-cli/stripe.exe";

export async function sandbox(compose, php) {
  const { STRIPE_SECRET_KEY: secret, STRIPE_PUBLISHABLE_KEY: publishable } =
    parseEnv(readFileSync(".data/commerce/stripe.env", "utf8"));
  assert(/^sk_test_[a-zA-Z0-9]+$/.test(secret) && /^pk_test_[a-zA-Z0-9]+$/.test(publishable), "Test keys required");
  assert.equal(createHash("sha256").update(readFileSync(cli)).digest("hex"),
    "dca96b8885298468f6f6c75513a7e5d59fef01856d70d43fe4ce0b376621bd19");
  async function stripe(path, params) {
    const response = await fetch("https://api.stripe.com/v1/" + path, {
      headers: { Authorization: "Bearer " + secret }, redirect: "error", signal: AbortSignal.timeout(20000),
      method: params ? "POST" : "GET", body: params && new URLSearchParams(params),
    });
    const data = await response.json();
    assert(response.ok, path.split("/")[0] + " " + response.status + " " + data.error?.code);
    if (data.object !== "refund") assert.equal(data.livemode, false);
    else assert.equal(data.payment_intent, params.payment_intent);
    return data;
  }
  await stripe("balance");
  const scenario = process.argv[3] || "retry";
  assert(["retry","authenticate","abandon","storefront","storefront-test"].includes(scenario));
  const session = randomBytes(32).toString("hex");
  const headers = { "X-Ministore-Sandbox": session, "Content-Type": "application/json" };
  const file = "/tmp/ministore-" + session;
  const user = execFileSync("docker", ["compose", "-f", compose, "exec", "-T", "wordpress", "ps", "-C", "apache2", "-o", "uid="], { encoding: "utf8" }).trim().split(/\s+/).find(uid => Number(uid) > 0);
  assert(user, "Apache worker required");
  function configure(input) {
    execFileSync("docker", ["compose", "-f", compose, "exec", "-T", "-u", user, "wordpress",
      "php", "-r", input ? 'umask(0077); $data=stream_get_contents(STDIN); if(!json_decode($data,true)) exit(2); fwrite(fopen($argv[1],"x"),$data);' :
      'if(is_file($argv[1])) unlink($argv[1]);', file], { input, stdio: ["pipe","ignore","inherit"] });
  }
  const storefront = scenario.startsWith("storefront");
  const events = [];
  const server = createServer(async (req, res) => {
    const chunks = [];
    for await (const chunk of req) chunks.push(chunk);
    const body = Buffer.concat(chunks);
    try {
      const event = JSON.parse(body);
      if (event.livemode === false && req.headers["stripe-signature"]) {
        if (storefront) {
          const response = await fetch(origin + "/?wc-api=wc_stripe", {
            method: "POST", redirect: "error", signal: AbortSignal.timeout(30000),
            headers: { ...headers, "Stripe-Signature": req.headers["stripe-signature"] }, body,
          });
          await response.body.cancel();
          if (!response.ok) console.warn("Woo webhook returned", response.status);
          res.writeHead(response.status).end();
          return;
        }
        events.push({ body, signature: req.headers["stripe-signature"], type: event.type, object: event.data.object });
      }
      res.end();
    } catch { res.writeHead(400).end(); }
  });
  await new Promise(resolve => server.listen(0, "127.0.0.1", resolve));
  const listener = spawn(cli, ["listen", "--events", "payment_intent.succeeded,payment_intent.payment_failed,charge.refunded",
    "--forward-to", "http://127.0.0.1:" + server.address().port], {
    windowsHide: true, env: { ...process.env, STRIPE_API_KEY: secret }, stdio: ["ignore","pipe","pipe"],
  });
  let browser;
  try {
    let output = "";
    const collect = chunk => { output = (output + chunk).slice(-4096); };
    listener.stdout.on("data", collect);
    listener.stderr.on("data", collect);
    for (let i = 0; i < 100 && listener.exitCode === null && !output.includes("whsec_"); i++) await sleep(200);
    const webhook = output.match(/whsec_[a-zA-Z0-9]+/)?.[0];
    assert(/^whsec_[a-zA-Z0-9]+$/.test(webhook), "Stripe CLI listener unavailable, exit " + listener.exitCode);
    const expires = Math.floor(Date.now()/1000) + 900;
    configure(JSON.stringify({ secret, publishable, webhook, expires }));
    if (storefront) {
      const { serve } = await import("./storefront.mjs");
      return await serve({ session, publishable, expires, listener, test: scenario === "storefront-test", php, stripe });
    }
    console.log("Stripe test account and CLI listener ready.");
    async function deliver(type, intent) {
      const match = e => e.type === type && (e.object.id === intent || e.object.payment_intent === intent);
      for (let i = 0; i < 100 && !events.some(match); i++) await sleep(200);
      const event = events.find(match);
      assert(event, "Missing " + type);
      for (let i = 0; i < 2; i++) {
        const response = await fetch(origin + "/?wc-api=wc_stripe", { method: "POST", redirect: "error",
          headers: { "Content-Type": "application/json", "X-Ministore-Sandbox": session, "Stripe-Signature": event.signature }, body: event.body });
        await response.body.cancel();
        assert.equal(response.status, 200);
      }
      console.log(type, "delivered and replayed");
    }
    let page, method;
    if (scenario !== "retry") {
      browser = await chromium.launch();
      page = await browser.newPage();
      method = await card(page, publishable);
    }
    const email = "sandbox-" + randomBytes(8).toString("hex") + "@example.invalid";
    const state = () => JSON.parse(php("sandbox", email, true));
    const initial = state();
    const address = { first_name: "Sandbox", last_name: "Test", address_1: "1 Fictional Lane",
      city: "London", postcode: "SW1A 1AA", country: "GB" };
    const customer = { billing_address: { ...address, email, phone: "07700900123" }, shipping_address: address };
    async function store(route, data) {
      const r = await fetch(origin + "/wp-json/wc/store/v1/" + route, {
        headers, method: data ? "POST" : "GET", body: JSON.stringify(data), redirect: "error", signal: AbortSignal.timeout(60000),
      });
      if (page) {
        headers.Nonce = r.headers.get("nonce") || headers.Nonce;
        const cookie = r.headers.getSetCookie().find(c => c.startsWith("wp_woocommerce_session_"));
        if (cookie) headers.Cookie = cookie.split(";")[0];
      } else headers["Cart-Token"] ??= r.headers.get("cart-token");
      const result = await r.json();
      if (!r.ok) console.log(route, r.status, result.code);
      assert(r.ok || route === "checkout");
      return result;
    }
    await store("cart");
    await store("cart/update-customer", customer);
    const cart = await store("cart/add-item", { id: initial.id, quantity: 1 });
    assert(cart.payment_methods.includes("cod"));
    assert(cart.payment_methods.includes("stripe"));
    assert.equal(cart.totals.total_price, "450");
    async function checkout(method) {
      const result = await store("checkout", { ...customer, payment_method: "stripe", payment_data: [
        { key: "payment_method", value: "stripe" },
        { key: "wc-stripe-payment-method", value: method },
        { key: "wc_stripe_selected_upe_payment_type", value: "card" },
      ] });
      if (result.payment_result) console.log("Woo order", result.order_id, result.status, "Store API", result.payment_result.payment_status);
      return result;
    }
    if (page) {
      const result = await checkout(method);
      const pending = state();
      console.log("Pending order", pending.orders[0].id, "held", pending.held);
      assert.equal(pending.orders[0].paid, false);
      const details = Object.fromEntries(result.payment_result.payment_details.map(({ key, value }) => [key,value]));
      const [kind, id, secretValue, nonce] = details.redirect.split(":");
      assert(kind === "#wc-stripe-confirm-pi" && Number(id) === pending.orders[0].id);
      const intent = pending.orders[0].intent;
      assert(secretValue.startsWith(intent + "_secret_"));
      assert.equal((await stripe("payment_intents/" + intent)).status, "requires_action");
      assert.equal(pending.held, initial.held + 1);
      assert.equal(pending.stock, initial.stock);
      if (!await authenticate(page, secretValue, scenario === "abandon")) {
        const abandoned = state();
        assert.equal(abandoned.orders[0].status, "pending");
        assert.equal(abandoned.held, pending.held);
        const cancelled = await stripe("payment_intents/" + intent + "/cancel", { cancellation_reason: "abandoned" });
        assert.equal(cancelled.status, "canceled");
        php("sandbox", email + "|" + intent, true);
        const released = state();
        assert.equal(released.orders[0].status, "cancelled");
        assert.equal(released.held, initial.held);
        assert.equal(released.stock, initial.stock);
        console.log("Abandoned challenge remained unpaid. Explicit cancellation released the hold.");
        return;
      }
      const redirect = await fetch(origin + "/?wc-ajax=wc_stripe_update_order_status", {
        method: "POST", redirect: "error", headers: { "X-Ministore-Sandbox": session, Cookie: headers.Cookie },
        body: new URLSearchParams({ order_id: id, intent_id: intent, _ajax_nonce: nonce }),
      });
      const json = await redirect.json();
      console.log("Verification", redirect.status, json.success);
      assert(json.success && json.data.return_url.startsWith(origin + "/checkout/order-received/" + id + "/"));
    } else {
      const failed = await checkout("pm_card_chargeDeclined");
      assert(failed.code && /declin/i.test(failed.message));
      console.log("Expected decline received. Checking payment and reservation.");
      const declined = state();
      assert.equal(declined.orders[0].paid, false);
      assert.equal(declined.stock, initial.stock);
      assert.equal(declined.held, initial.held);
      const retry = await checkout("pm_card_visa");
      assert.equal(retry.order_id, declined.orders[0].id);
    }
    const paid = state();
    assert.equal(paid.orders.length, 1);
    assert.equal(paid.held, initial.held);
    const order = paid.orders[0];
    assert.equal(order.total, "4.50");
    assert.equal(order.status, "processing");
    assert(order.paid);
    await deliver("payment_intent.succeeded", order.intent);
    const payment = await stripe("payment_intents/" + order.intent);
    assert.equal(payment.status, "succeeded");
    assert.equal(payment.amount_received, 450);
    assert.equal(payment.currency, "gbp");
    const replayed = state();
    assert.equal(replayed.orders.length, 1);
    assert.equal(replayed.orders[0].paid, true);
    assert.equal(replayed.stock, initial.stock - 1);
    const refund = await stripe("refunds", { payment_intent: order.intent });
    assert.equal(refund.status, "succeeded");
    await deliver("charge.refunded", order.intent);
    const final = state();

    assert.equal(final.orders.length, 1);
    assert.equal(final.orders[0].id, order.id);
    assert.equal(refund.amount, 450);
    assert.equal(final.orders[0].status, "refunded");
    assert.equal(Number(final.orders[0].refunded), 4.5);
    assert.equal(final.stock, initial.stock - 1);
    console.log("Refunded order", order.id, "stock", final.stock);
  } finally {
    listener.kill();
    server.close();
    try { configure(); } finally { await browser?.close(); }
  }
}
