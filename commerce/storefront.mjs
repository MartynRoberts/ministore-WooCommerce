import { createServer } from "node:http";
import { once } from "node:events";

export async function serve({ session, publishable, expires, listener, test, php, stripe }) {
  Object.assign(process.env, {
    NODE_ENV: "production", DATABASE_URL: "", NEXT_TELEMETRY_DISABLED: "1",
    MINISTORE_DB_PATH: ".data/commerce/storefront.sqlite",
    MINISTORE_STRIPE_SESSION: session, MINISTORE_STRIPE_PUBLIC: publishable,
    MINISTORE_STRIPE_EXPIRES: String(expires * 1000),
  });
  const { default: next } = await import("next");
  const hostname = "127.0.0.1";
  const port = test ? 3099 : 3000;
  const app = next({ dev: false, hostname, port });
  await app.prepare();
  const server = createServer(app.getRequestHandler());
  let timer;
  try {
    server.listen(port, hostname);
    await once(server, "listening");
    const baseURL = "http://" + hostname + ":" + port;
    console.log("Stripe test checkout at", baseURL, "until", new Date(expires * 1000).toLocaleTimeString());
    if (test) {
      const { journey } = await import("../tests/storefront.mjs");
      await journey(baseURL, php, stripe);
    } else {
      await new Promise(resolve => {
        timer = setTimeout(resolve, expires * 1000 - Date.now());
        process.once("SIGINT", resolve);
        process.once("SIGTERM", resolve);
        listener.once("exit", resolve);
      });
    }
  } finally {
    clearTimeout(timer);
    server.close();
    await app.close();
  }
}
