import assert from "node:assert/strict";
import { existsSync } from "node:fs";
import defaults from "../src/data/home.json" with { type: "json" };
import sharp from "sharp";
import { mkdir, readFile, writeFile } from "node:fs/promises";
import { createServer } from "node:http";
import { once } from "node:events";
import { chromium } from "playwright";
import next from "next";

const output = ".data/home-managed";
await mkdir(output, { recursive: true });
Object.assign(process.env, {
  NODE_ENV: "production",
  DATABASE_URL: "",
  MINISTORE_DB_PATH: output + "/shop.sqlite",
  NEXT_TELEMETRY_DISABLED: "1",
  NEXT_PUBLIC_UMAMI_WEBSITE_ID: "",
});
let offline = false;
const originalFetch = globalThis.fetch;
globalThis.fetch = (input, init) => {
  if (
    offline &&
    String(input.url ?? input).endsWith("/wp-json/ministore/v1/content")
  ) {
    throw Error("Content offline");
  }
  return originalFetch(input, init);
};
const server = createServer().listen(0, "127.0.0.1");
await once(server, "listening");
const baseURL = "http://127.0.0.1:" + server.address().port;
const app = next({
  dev: false,
  hostname: "127.0.0.1",
  port: server.address().port,
});
await app.prepare();
server.on("request", app.getRequestHandler());
const browser = await chromium.launch();
try {
  if (process.argv.includes("--edit")) {
    const { edit } = await import("./home-editor.mjs");
    await edit(browser, baseURL, output, (value) => {
      offline = value;
    });
  } else {
    for (const width of [1440, 390, 320]) {
      const page = await browser.newPage({
        baseURL,
        viewport: { width, height: width === 1440 ? 900 : 844 },
        reducedMotion: "reduce",
        locale: "en-GB",
        hasTouch: width < 500,
      });
      page.setDefaultTimeout(60000);
      await page.goto("/", { waitUntil: "networkidle" });
      await page.locator("main h1").waitFor();
      await page.evaluate(async () => {
        await document.fonts.ready;
        await Promise.all(
          [...document.images].map((img) => {
            img.loading = "eager";
            return img.decode();
          }),
        );
      });
      const file = output + "/" + width;
      await page.screenshot({
        path: file + ".png",
        fullPage: true,
        animations: "disabled",
      });
      const content = await page.locator("main").evaluate((el) => ({
        text: el.innerText,
        links: Array.from(el.querySelectorAll("a"), (a) =>
          a.getAttribute("href"),
        ),
        overflow: document.documentElement.scrollWidth - innerWidth,
      }));
      assert.equal(content.overflow, 0);
      assert(content.text.includes(defaults.tagline));
      assert.deepEqual(content.links, [
        "/products",
        ...[
          ...defaults.categories,
          ...defaults.tiles.map((tile) => tile.category),
        ].map((slug) => "/products?category=" + slug),
        "/products",
        ...defaults.products.map((id) => "/products/" + id),
      ]);
      await writeFile(file + ".json", JSON.stringify(content, null, 2));
      console.log(file);
      assert.match(
        await page.locator("main img").first().getAttribute("src"),
        /woo-media/,
      );
      for (const reference of [
        ".data/home-before/" + width,
        ".data/baseline-SFylr1/" + width + "-home",
      ]) {
        if (!existsSync(reference + ".png")) {
          console.log("No local comparison image for", reference);
          continue;
        }
        const [a, b] = await Promise.all(
          [file, reference].map((f) =>
            sharp(f + ".png")
              .raw()
              .toBuffer(),
          ),
        );
        assert.equal(a.length, b.length);
        let pixels = 0;
        for (let i = 0; i < a.length; i += 3) {
          if (a[i] !== b[i] || a[i + 1] !== b[i + 1] || a[i + 2] !== b[i + 2])
            pixels++;
        }
        console.log(reference, pixels, "changed pixels");
        if (reference.includes("home-before")) {
          assert.deepEqual(
            content,
            JSON.parse(await readFile(reference + ".json", "utf8")),
          );
          assert.equal(pixels, 0);
        }
      }
      for (const name of ["categories", "top sellers"]) {
        const button = (direction) =>
          page.getByRole("button", {
            name: direction + " " + name,
            exact: true,
          });
        const track = button("Next")
          .locator("xpath=ancestor::section[1]")
          .locator(".overflow-x-auto");
        await button("Next").press("Enter");
        await page.waitForFunction(
          (el) => el.scrollLeft > 10,
          await track.elementHandle(),
        );
        await page.waitForTimeout(700);
        await button("Previous").press("Space");
        await page.waitForFunction(
          (el) => el.scrollLeft === 0,
          await track.elementHandle(),
        );
        if (width < 500) {
          await track.scrollIntoViewIfNeeded();
          const box = await track.boundingBox();
          const cdp = await page.context().newCDPSession(page);
          for (const type of [
            "touchStart",
            "touchMove",
            "touchMove",
            "touchEnd",
          ]) {
            const x = type === "touchStart" ? width - 40 : 40;
            await cdp.send("Input.dispatchTouchEvent", {
              type,
              touchPoints: type === "touchEnd" ? [] : [{ x, y: box.y + 60 }],
            });
          }
          await page.waitForFunction(
            (el) => el.scrollLeft > 10,
            await track.elementHandle(),
          );
        }
        console.log(name, "controls passed");
      }
      if (width === 1440) {
        await page.goto("/help");
        await page.getByText("help@example.invalid").waitFor();
        assert.equal(await page.locator("main details").count(), 2);
      }
      await page.close();
    }
  }
} finally {
  await browser.close();
  server.close();
  await app.close();
}
