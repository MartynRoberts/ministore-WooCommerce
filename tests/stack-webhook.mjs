// Run inside the optional listener. No external API call or real payment object.
import { readFileSync } from "node:fs";
import { createHmac, randomUUID } from "node:crypto";
import assert from "node:assert/strict";

const { session } = JSON.parse(readFileSync("/run/card/access"));
const { webhook } = JSON.parse(readFileSync("/run/gateway/ministore-" + session));
const now = Math.floor(Date.now()/1000);
const event = { id: "evt_" + randomUUID(), object: "event", created: now, livemode: false,
  type: "payment_intent.payment_failed", data: { object: { id: "pi_offline", object: "payment_intent", metadata: {} } } };
async function send(event, tamper, status) {
  const body = JSON.stringify(event);
  const signature = createHmac("sha256", webhook).update(now + "." + body).digest("hex");
  const response = await fetch("http://127.0.0.1:4242", { method: "POST", body: body + tamper,
    headers: { "Stripe-Signature": "t=" + now + ",v1=" + signature } });
  assert.equal(response.status, status);
}
await send(event, " ", 403);
await send({ ...event, livemode: true }, "", 403);
await send(event, "", 200);
console.log("Rejected altered and live events. Woo acknowledged signed synthetic failure.");
