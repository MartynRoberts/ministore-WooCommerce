import assert from "node:assert/strict";
import { request } from "playwright";
import { readFileSync } from "node:fs";

export async function trading(ids, placeOrder = false) {
  const client = await request.newContext({ baseURL: "http://localhost:8898/wp-json/wc/store/v1/" });
  const address = {
    first_name: "Example", last_name: "Control", address_1: "1 Fictional Lane",
    city: "London", postcode: "SW1A 1AA", country: "GB",
  };
  const customer = {
    shipping_address: address,
    billing_address: { ...address, email: "control@example.invalid", phone: "07700900123" },
  };
  try {
    const cart = await client.get("cart");
    const token = cart.headers()["cart-token"];
    assert(token, "Missing cart token");
    async function post(path, data, rejected) {
      const response = await client.post(path, { headers: { "Cart-Token": token }, data });
      const body = await response.json();
      if (rejected) {
        assert.equal(response.status(), 400, body.code);
        assert(rejected.test(body.message), body.code);
      } else {
        assert(response.ok(), path + " " + body.code);
      }
      return body;
    }
    function check(body, standard, total) {
      const rates = body.shipping_rates[0].shipping_rates;
      assert.deepEqual(Object.fromEntries(rates.map(r => [r.name, r.price])),
        { Standard: standard, Premium: "450", "Next-day": "500" });
      assert.equal(body.totals.total_price, total);
      assert.equal(body.totals.total_tax, "0");
      assert(body.payment_methods.includes("cod"));
      assert(!body.payment_methods.some(id => id.startsWith("stripe")), "Stripe must stay offline");
      return rates;
    }
    await post("cart/update-customer", customer);
    const below = await post("cart/add-item", { id: ids.boundary, quantity: 1 });
    const rates = check(below, "350", "10349");
    for (const rate of rates) {
      const selected = await post("cart/select-shipping-rate", { package_id: 0, rate_id: rate.rate_id });
      check(selected, "350", String(9999 + Number(rate.price)));
    }
    await post("cart/select-shipping-rate", { package_id: 0, rate_id: rates.find(r => r.name === "Standard").rate_id });
    if (placeOrder) {
      const result = await post("checkout", { ...customer, payment_method: "cod" });
      assert.equal(result.payment_method, "cod");
      assert.equal(result.status, "processing");
      console.log("Native COD order", result.order_id, "processing, £103.49 due on delivery.");
      const mail = readFileSync(".data/commerce/mail/messages.jsonl", "utf8").trim().split("\n").map(line => JSON.parse(line));
      assert(mail.some(m => m.to === customer.billing_address.email && m.message.includes(String(result.order_id))), "Control mail missing");
      return result.order_id;
    }
    await post("cart/apply-coupon", { code: "mini-expired" }, /expired/i);
    await post("cart/apply-coupon", { code: "mini-hundred" }, /minimum/i);
    check(await post("cart/add-item", { id: ids.penny, quantity: 1 }), "0", "10000");
    for (const code of ["mini-five", "mini-hundred"]) {
      const discounted = await post("cart/apply-coupon", { code });
      assert.equal(discounted.totals.total_discount, "500");
      check(discounted, "350", "9850");
      check(await post("cart/remove-coupon", { code }), "0", "10000");
    }
    console.log("UK rates, COD, £99.99/£100, tax and three coupon scenarios OK.");
  } finally {
    await client.dispose();
  }
}
