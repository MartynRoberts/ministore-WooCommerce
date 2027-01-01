import { spawn } from "node:child_process";
import { createHmac, randomBytes, timingSafeEqual } from "node:crypto";
import { chownSync, readFileSync, renameSync, rmSync, writeFileSync } from "node:fs";
import { createServer } from "node:http";
import { parseEnv } from "node:util";

// A previous listener may have crashed while the storefront kept the volume mounted.
const card = "/run/card/access";
rmSync(card, { force: true });
const { STRIPE_SECRET_KEY: secret, STRIPE_PUBLISHABLE_KEY: publishable } =
  parseEnv(readFileSync("/run/secrets/stripe", "utf8"));
if (!/^sk_test_[a-zA-Z0-9]+$/.test(secret) || !/^pk_test_[a-zA-Z0-9]+$/.test(publishable)) {
  throw Error("Only Stripe sandbox keys are accepted");
}

const session = randomBytes(32).toString("hex");
const gateway = "/run/gateway/ministore-" + session;
const types = ["payment_intent.succeeded", "payment_intent.payment_failed", "charge.refunded"];
let webhook, renewal;
function publish(path, data) {
  writeFileSync(path + ".new", JSON.stringify(data), { mode: 0o600 });
  if (path === gateway) chownSync(path + ".new", 33, 33);
  renameSync(path + ".new", path);
}
function renew() {
  const expires = Math.floor(Date.now() / 1000) + 60;
  publish(gateway, { secret, publishable, webhook, expires });
  publish(card, { session, key: publishable, expires: expires * 1000 });
}

const server = createServer(async (req, res) => {
  try {
    const signature = req.headers["stripe-signature"];
    if (!webhook || !signature || req.method !== "POST") return res.writeHead(403).end();
    const parts = signature.split(",");
    const timestamp = parts.find(p => /^t=\d+$/.test(p))?.slice(2);
    if (!timestamp || Math.abs(Date.now()/1000 - Number(timestamp)) > 300) return res.writeHead(403).end();
    const chunks = [];
    for await (const chunk of req) chunks.push(chunk);
    const body = Buffer.concat(chunks);
    const expected = createHmac("sha256", webhook).update(timestamp + ".").update(body).digest();
    if (!parts.some(p => /^v1=[a-f0-9]{64}$/.test(p) && timingSafeEqual(expected, Buffer.from(p.slice(3), "hex")))) {
      return res.writeHead(403).end();
    }
    const event = JSON.parse(body);
    if (event.livemode !== false || !types.includes(event.type)) return res.writeHead(403).end();
    const response = await fetch("http://wordpress/?wc-api=wc_stripe", {
      method: "POST", redirect: "error", signal: AbortSignal.timeout(30000), body,
      headers: { "Content-Type": "application/json", "Stripe-Signature": signature, "X-Ministore-Sandbox": session },
    });
    await response.body?.cancel();
    console.log(event.type, "Woo status", response.status);
    res.writeHead(response.status).end();
  } catch { res.writeHead(502).end(); }
});
await new Promise(resolve => server.listen(4242, "127.0.0.1", resolve));
const cli = spawn("/bin/stripe", ["listen", "--events", types.join(","), "--forward-to", "http://127.0.0.1:4242"], {
  env: { ...process.env, STRIPE_API_KEY: secret }, stdio: ["ignore", "pipe", "pipe"],
});
// Keep CLI diagnostics (including the signing secret) out of Docker logs.
let output = "";
function collect(chunk) {
  output = (output + chunk).slice(-4096);
  const match = /whsec_[a-zA-Z0-9]+(?=\s|\x1b)/.exec(output);
  if (!match || webhook === match[0]) return;
  webhook = match[0];
  renew();
  renewal ??= setInterval(renew, 20000);
  console.log("Stripe sandbox forwarding ready");
}
cli.stdout.on("data", collect);
cli.stderr.on("data", collect);
function stop(code) {
  rmSync(card, { force: true });
  rmSync(gateway, { force: true });
  cli.kill();
  process.exit(code);
}
cli.on("exit", () => {
  const reason = ["x509", "authentication", "connection refused", "timeout", "no such host", "invalid api key"]
    .find(text => output.toLowerCase().includes(text));
  console.error("Stripe listener exited", reason ?? "before shutdown");
  stop(1);
});
process.on("SIGTERM", () => stop(0));
process.on("SIGINT", () => stop(0));
