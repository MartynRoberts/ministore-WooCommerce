import { chromium } from "playwright";
import sharp from "sharp";
import assert from "node:assert/strict";
import { mkdirSync, readFileSync, writeFileSync } from "node:fs";

const dir = ".data/stage2/";
const phase = process.argv[2];
assert.ok(["before", "after"].includes(phase), "Specify before or after");
mkdirSync(dir, { recursive: true });
const browser = await chromium.launch({ channel: "chrome" });
try {
  for (const width of [320, 375, 768, 1024, 1440, 1920]) {
    const page = await browser.newPage({
      baseURL: "https://ministore.local", ignoreHTTPSErrors: true,
      viewport: { width, height: 900 }, reducedMotion: "reduce",
    });
    await page.goto("/", { waitUntil: "networkidle" });
    await page.locator("main h1").waitFor();
    await page.evaluate(async () => {
      await document.fonts.ready;
      await Promise.all([...document.images].map(image => {
        image.loading = "eager";
        return image.decode();
      }));
    });
    await page.waitForTimeout(500);
    const file = dir + phase + width;
    const png = await page.screenshot({ fullPage: true, animations: "disabled", path: file + ".png" });
    const data = await page.locator("main").evaluate(el => [
      el.innerText, ...Array.from(el.querySelectorAll("a"), a => a.getAttribute("href")),
    ]);
    writeFileSync(file + ".json", JSON.stringify(data));
    if (phase === "after") {
      const baseline = dir + "before" + width;
      assert.equal(JSON.stringify(data), readFileSync(baseline + ".json", "utf8"));
      const pixels = await sharp(png).raw().toBuffer();
      assert.ok(pixels.equals(await sharp(baseline + ".png").raw().toBuffer()), width + "px changed");
      console.log(width, "identical");
    }
    if (width === 375) {
      await page.getByLabel("Open menu").press("Enter");
      await page.getByLabel("Close menu").waitFor();
      await page.keyboard.press("Escape");
      await page.getByLabel("Open menu").waitFor();
      await page.locator('main a[data-umami-event="category_select"]').first().click();
      await page.waitForURL(url => url.pathname === "/products" && url.searchParams.has("category"));
      await page.goto("/");
      await page.locator('main a[href^="/products/"]').first().click();
      await page.getByRole("button", { name: "Add to favourites" }).first().click();
      await page.getByText(/added to favourites/i).first().waitFor();
      await page.goto("/favourites");
      await page.locator('main a[href^="/products/"]').first().waitFor();
    }
    await page.close();
  }
} finally {
  await browser.close();
}
