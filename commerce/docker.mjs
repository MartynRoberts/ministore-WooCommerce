import { existsSync } from "node:fs";
import { createRequire } from "node:module";
import { resolve, dirname } from "node:path";
import { readFile, writeFile } from "node:fs/promises";
import dns from "node:dns/promises";

// wp-env's connectivity probe can miss the Windows system resolver.
if (process.platform === "win32") {
  const original = dns.resolve;
  dns.resolve = async (host, ...args) => {
    try { return await original.call(dns, host, ...args); }
    catch (error) {
      if (host !== "wordpress.org" || args.length || error.code !== "ECONNREFUSED") throw error;
      return (await dns.lookup(host, { family: 4, all: true })).map(entry => entry.address);
    }
  };
}

// Adapt the pinned wp-env generator before it writes any Compose files.
const require = createRequire(import.meta.url);
const runtime = resolve(dirname(require.resolve("@wordpress/env/package.json")), "lib/runtime/docker");
// wp-env re-extracts every ZIP on config changes, deleting the bind-mounted
// WordPress uploads with the old core. Reuse our already installed pins.
const downloads = require(resolve(runtime, "../../download-sources.js"));
const download = downloads.downloadSource;
downloads.downloadSource = async (source, options) => {
  const entry = {
    "https://wordpress.org/wordpress-7.2.zip": ["wp-includes/version.php", "$wp_version = '7.2';"],
    "https://downloads.wordpress.org/plugin/woocommerce.11.4.2.zip": ["woocommerce.php", "* Version: 11.4.2"],
    "https://downloads.wordpress.org/plugin/woocommerce-gateway-stripe.11.3.0.zip": ["woocommerce-gateway-stripe.php", "* Version: 11.3.0"],
  }[source.url];
  if (entry && existsSync(resolve(source.path, entry[0]))) {
    const installed = await readFile(resolve(source.path, entry[0]), "utf8");
    if (!installed.split(/\r?\n/).some(line => line.trim() === entry[1])) {
      throw Error("Unexpected installed version. Check " + entry[0]);
    }
    options.onProgress(1);
    return;
  }
  if (existsSync(resolve(source.path, "wp-content/uploads"))) {
    throw Error("Refusing to replace installed WordPress uploads.");
  }
  return download(source, options);
};

const generator = require.resolve(resolve(runtime, "build-docker-compose-config.js"));
const generate = require(generator);
require.cache[generator].exports = config => {
  const compose = generate(config);
  const { wordpress, mysql, cli } = compose.services;
  if (Object.keys(compose.services).length !== 3 || wordpress.ports.join() !== "${WP_ENV_PORT:-8898}:80") {
    throw Error("Review the wp-env services and ports before starting.");
  }
  wordpress.ports = ["127.0.0.1:8898:80"];
  delete mysql.ports;
  mysql.image = "mariadb@sha256:b34e1f2b9d369e43e98f3345357ad009bbbe05ccba97c83f1ee616b6f614d021";
  for (const service of [wordpress, cli]) {
    service.volumes = [
      ...service.volumes,
      resolve(".data/commerce/mail") + ":/ministore-mail",
      resolve("commerce/local.ini") + ":/usr/local/etc/php/conf.d/zz-ministore.ini:ro",
    ];
  }
  cli.volumes.push(resolve("public") + ":/ministore-public:ro");
  cli.volumes.push(resolve("commerce/cli") + ":/ministore-cli:ro");
  return compose;
};

const docker = require(resolve(runtime, "docker-config.js"));
const writeFiles = docker.writeDockerFiles;
docker.writeDockerFiles = async config => {
  await writeFiles(config);
  for (const [name, base, digest] of [
    ["WordPress", "wordpress:php8.3", "02ef7e6591ddaf2d34d17412c4b2119a49097a125739e59ff4cac4c7866e47e8"],
    ["CLI", "wordpress:cli-php8.3", "50ab25a2d8495c847057edad73787e26b8246c984d238090efe0cc001e93897c"],
  ]) {
    const path = resolve(config.workDirectoryPath, name + ".Dockerfile");
    const source = await readFile(path, "utf8");
    if (!source.startsWith("FROM " + base + "\n")) throw Error("Unexpected PHP image");
    await writeFile(path, source.replace(base, base + "@sha256:" + digest));
  }
  return config;
};
