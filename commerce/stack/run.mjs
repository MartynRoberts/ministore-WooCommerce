import { spawnSync } from "node:child_process";
import { randomBytes } from "node:crypto";
import { lookup } from "node:dns/promises";
import { existsSync, mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { rows } from "../catalogue.mjs";

const state = ".data/unified";
const action = process.argv[2] || "start";
const env = Object.fromEntries(Object.entries(process.env).filter(([k]) => !/^COMPOSE_/i.test(k)));
function compose(args, input, capture = false, allowFailure = false) {
  const result = spawnSync("docker", ["compose", "-p", "ministore-unified", "-f", "compose.yaml", ...args], {
    env, input, encoding: "utf8", stdio: ["pipe", capture ? "pipe" : "inherit", "inherit"],
  });
  if (result.error) throw result.error;
  if (allowFailure) return result.status;
  if (result.status !== 0) throw Error("Compose " + args[0] + " failed");
  return result.stdout;
}
const wp = (...args) => ["exec", "-T", "cli", "wp", ...args];
function fixture(name, input, capture) {
  return compose(wp("eval-file", "/ministore-cli/" + name + ".php"), input, capture);
}
function password(name) {
  const file = state + "/" + name;
  if (!existsSync(file)) writeFileSync(file, randomBytes(24).toString("hex"), { mode: 0o600, flag: "wx" });
  return readFileSync(file, "utf8").trim();
}
async function importPhotos() {
  // Use the storefront's Linux dependencies for WebP validation, even on a clean host.
  mkdirSync("commerce/cli/media", { recursive: true });
  compose(["run", "--rm", "--no-deps", "-T",
    "-v", "./commerce:/app/commerce:ro", "-v", "./commerce/cli/media:/app/commerce/cli/media",
    "storefront", "node", "commerce/stack/photos.mjs"]);
  const report = JSON.parse(fixture("catalogue", JSON.stringify({ rows, seed: false, photos: true }), true));
  const remaining = report.products.filter(p => p.images[0] === report.placeholder);
  console.log(report.products.length, "products checked,", remaining.length, "featured placeholders remaining.");
  compose(wp("option", "update", "ministore_stack_photos_v1", "1"));
}
if (action === "photos") {
  await importPhotos();
} else if (action === "stop") {
  compose(["--profile", "sandbox", "stop"]);
} else if (["start", "stripe", "cod"].includes(action)) {
  const tryStripe = action !== "cod" && existsSync(".data/commerce/stripe.env");
  if (action === "stripe" && !tryStripe) throw Error("Missing private stripe.env");
  compose(["--profile", "sandbox", "stop", "stripe"]);
  mkdirSync(state + "/mail", { recursive: true });
  password("database");
  password("root");
  const admin = password("admin-password");
  compose(["up", "-d", "--build", "--wait", "cli", "storefront"]);
  if (compose(wp("core", "is-installed"), undefined, false, true) === 1) {
    compose(wp("core", "install", "--url=https://ministore.local", "--title=MiniStore", "--admin_user=admin",
      "--admin_email=admin@example.invalid", "--skip-email", "--prompt=admin_password"), admin + "\n");
  }
  if (compose(wp("option", "get", "ministore_stack_ready"), undefined, true, true) !== 0) {
    compose(wp("plugin", "activate", "woocommerce", "woocommerce-gateway-stripe", "sme-core"));
    compose(wp("rewrite", "structure", "/%postname%/"));
    fixture("seed", admin);
    const report = JSON.parse(fixture("catalogue", JSON.stringify({ rows, seed: true, photos: false }), true));
    JSON.parse(fixture("trading", "seed", true));
    fixture("content", JSON.stringify({
      password: password("editor-password"),
      home: JSON.parse(readFileSync("src/data/home.json", "utf8")),
      ids: Object.fromEntries(report.products.map(p => [p.source, p.id])),
    }));
    compose(wp("option", "add", "ministore_stack_ready", "1"));
  } else {
    fixture("home");
  }
  if (compose(wp("option", "get", "ministore_stack_photos_v1"), undefined, true, true) !== 0) {
    await importPhotos();
  }
  compose(["up", "-d", "--wait", "caddy"]);
  // Only the listener reads the keys. Wait for it to authenticate before advertising cards.
  const cards = tryStripe && compose(["up", "-d", "--build", "--wait", "stripe"], undefined, false, true) === 0;
  if (tryStripe && !cards) {
    compose(["--profile", "sandbox", "stop", "stripe"]);
    if (action === "stripe") throw Error("Stripe sandbox failed to start");
    console.warn("Stripe sandbox unavailable. Check test keys and connectivity. Run npm run stack to retry.");
  }
  console.log(cards ? "Checkout supports cash on delivery and Stripe test cards." : "Checkout supports cash on delivery only.");
  compose(["cp", "caddy:/data/caddy/pki/authorities/local/root.crt", state + "/root.crt"]);
  const addresses = await lookup("ministore.local", { all: true }).catch(() => []);
  if (!addresses.length || addresses.some(({ address }) => address !== "127.0.0.1")) {
    console.warn("Docker is running, but ministore.local must resolve to 127.0.0.1. Check your hosts file.");
  }
  console.log("For first-time DNS and HTTPS certificate setup, see docs/local-stack.md.");
  console.log("https://ministore.local and https://ministore.local/wp-admin/");
} else throw Error("Use start, stripe, cod, photos or stop");
