import { spawnSync } from "node:child_process";
import { createHash, randomBytes } from "node:crypto";
import { existsSync, mkdirSync, writeFileSync, readFileSync } from "node:fs";
import { basename, resolve } from "node:path";
import { fileURLToPath } from "node:url";

process.chdir(fileURLToPath(new URL("../", import.meta.url)));
const state = resolve(".data/commerce");
const env = { ...process.env };
for (const key of Object.keys(env)) {
  if (/^(WP_ENV_|COMPOSE_)/i.test(key)) delete env[key];
}
env.WP_ENV_HOME = resolve(state, "wp-env");
env.WP_ENV_PORT = "8898";
const hash = createHash("md5").update(resolve(".wp-env.json")).digest("hex").slice(0, 8);
const project = "wp-env-" + basename(process.cwd()) + "-" + hash;
const compose = resolve(env.WP_ENV_HOME, project, "docker-compose.yml");
function run(command, args, input, capture = false) {
  const result = spawnSync(command, args, {
    env, input, stdio: [input ? "pipe" : "inherit", capture ? "pipe" : "inherit", "inherit"],
  });
  if (result.error) throw result.error;
  if (result.status !== 0) {
    if (action === "sandbox") throw Error("Sandbox command failed");
    process.exit(result.status ?? 1);
  }
  return result.stdout;
}
function wpEnv(action) {
  run(process.execPath, ["--import", "./commerce/docker.mjs", "node_modules/@wordpress/env/bin/wp-env", action, "--runtime=docker"]);
}
function php(file, input, capture) {
  return run("docker", ["compose", "-f", compose, "exec", "-T", "cli", "wp", "eval-file", "/ministore-cli/" + file + ".php"], input, capture);
}
const action = process.argv[2];
if (existsSync(".wp-env.override.json")) throw Error("Remove local wp-env overrides before running.");
mkdirSync(resolve(state, "mail"), { recursive: true });
const credentials = resolve(state, "admin-password");
if (action === "stop") {
  wpEnv("stop");
} else if (action === "sandbox") {
  php("verify");
  const { sandbox } = await import("./sandbox.mjs");
  try {
    await sandbox(compose, php);
  } catch (error) {
    // Browser errors may contain iframe URLs and Stripe identifiers.
    const message = error.message.split("\n")[0].replace(/[A-Za-z0-9_-]{20,}/g, "[redacted]");
    console.error("Sandbox stopped.", message, "Check Woo and Stripe before retrying.");
    process.exitCode = 1;
  }
} else if (action === "stripe") {
  php("verify");
  const { probe } = await import("./stripe.mjs");
  await probe(JSON.parse(php("stripe", undefined, true)));
} else if (action === "expiry") {
  php("verify");
  php("expiry");
} else if (action === "control") {
  php("verify");
  const fixtures = JSON.parse(php("trading", "verify", true));
  const { trading } = await import("./trading.mjs");
  const id = await trading(fixtures, true);
  php("control", String(id));
} else if (["setup", "start", "seed", "verify", "photos"].includes(action)) {
  if (action === "setup" || action === "start") {
    if (!existsSync(credentials)) {
      writeFileSync(credentials, randomBytes(24).toString("hex"), { flag: "wx", mode: 0o600 });
    }
    wpEnv("start");
  }
  if (action === "verify") {
    php("verify");
  } else if (action !== "photos") {
    php("seed", readFileSync(credentials, "utf8"));
  }
  const { rows, urls } = await import("./catalogue.mjs");
  const photos = action === "photos";
  if (photos) {
    const { download } = await import("./media.mjs");
    await download(urls);
  }
  const report = JSON.parse(php("catalogue", JSON.stringify({ rows, photos, seed: !photos && action !== "verify" }), true));
  const media = {
    placeholders: report.products.filter(p => p.images[0] === report.placeholder).length,
    photos: report.products.flatMap(p => p.images).filter(id => id !== report.placeholder).length,
  };
  writeFileSync(resolve(state, "catalogue.json"), JSON.stringify({ ...report, media }, null, 2));
  console.log(report.products.length, "source products,", report.created, "new records,", media.photos, "photos,", media.placeholders, "placeholders.");
  if (!photos) {
    const fixtures = JSON.parse(php("trading", action === "verify" ? "verify" : "seed", true));
    console.log("Local trading fixture IDs", fixtures);
    if (action !== "verify") {
      const editor = resolve(state, "editor-password");
      if (!existsSync(editor)) {
        writeFileSync(editor, randomBytes(24).toString("hex"), { flag: "wx", mode: 0o600 });
      }
      php("content", JSON.stringify({
        password: readFileSync(editor, "utf8").trim(),
        home: JSON.parse(readFileSync("src/data/home.json", "utf8")),
        ids: Object.fromEntries(report.products.map(p => [p.source, p.id])),
      }));
    }
    if (action === "verify") {
      php("check-content");
      const { verify } = await import("./verify.mjs");
      await verify(readFileSync(credentials, "utf8").trim(), report, fixtures);
    }
  }
} else throw Error("Unknown commerce command");
