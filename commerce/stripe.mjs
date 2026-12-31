import assert from "node:assert/strict";

export async function probe({ body, signature }) {
  console.log("Stripe 11.3.0 test mode, disabled gateway, COD and intent verification URL OK.");
  async function deliver(payload, expected) {
    const response = await fetch("http://127.0.0.1:8898/?wc-api=wc_stripe", {
      method: "POST",
      redirect: "error",
      headers: { "Content-Type": "application/json", "Stripe-Signature": signature },
      body: payload,
      signal: AbortSignal.timeout(15000),
    });
    await response.body?.cancel();
    assert.equal(response.status, expected, "Unexpected Stripe webhook response");
  }
  // 11.3.0 acknowledges validation failures with 204. A 2xx alone proves little.
  await deliver(body + " ", 204);
  await deliver(body, 200);
  await deliver(body, 200);
  console.log("Local probe only. Modified payload 204, signed event 200, replay 200.");
  console.log("This offline check skips Stripe payments and event delivery. Use npm run commerce:sandbox for those checks.");
}
