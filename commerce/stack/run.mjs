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
if (action === "stop") {
  compose(["--profile", "sandbox", "stop"]);
} else if (action === "start" || action === "stripe") {
  if (action === "stripe" && !existsSync(".data/commerce/stripe.env")) throw Error("Missing private stripe.env");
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
  }
  compose(["up", "-d", "--wait", "caddy"]);
  if (action === "stripe") compose(["up", "-d", "--build", "--wait", "stripe"]);
  compose(["cp", "caddy:/data/caddy/pki/authorities/local/root.crt", state + "/root.crt"]);
  const addresses = await lookup("ministore.local", { all: true }).catch(() => []);
  if (!addresses.length || addresses.some(({ address }) => address !== "127.0.0.1")) {
    console.warn("Docker is running, but ministore.local must resolve to 127.0.0.1. Check your hosts file.");
  }
  console.log("For first-time DNS and HTTPS certificate setup, see docs/local-stack.md.");
  console.log("https://ministore.local and https://ministore.local/wp-admin/");
} else throw Error("Use start, stop or stripe");
