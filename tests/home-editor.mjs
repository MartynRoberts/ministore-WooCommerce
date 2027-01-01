import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { execFileSync } from "node:child_process";
import defaults from "../src/data/home.json" with { type: "json" };

export async function edit(browser, baseURL, output, setOffline) {
  const url = "http://localhost:8898";
  const endpoint = url + "/wp-json/ministore/v1/content";
  const read = async () => (await fetch(endpoint)).json();
  const original = await read();
  const { home } = original;
  const images = [home.hero, ...home.tiles.map((tile) => tile.image)];
  const sources = [defaults.hero, ...defaults.tiles.map((tile) => tile.image)];
  for (const [i, path] of images.entries()) {
    assert.match(path, /^\/woo-media\//);
    const response = await fetch(
      url + path.replace("/woo-media/", "/wp-content/uploads/"),
    );
    assert(
      Buffer.from(await response.arrayBuffer()).equals(
        await readFile("public" + sources[i]),
      ),
    );
  }
  assert.deepEqual(
    {
      ...home,
      hero: defaults.hero,
      tiles: home.tiles.map((tile, i) => ({ ...tile, image: sources[i + 1] })),
    },
    defaults,
  );
  console.log("Original images, links, selections and copy verified");
  const admin = await browser.newPage();
  admin.setDefaultTimeout(60000);
  await admin.route("**/*", (route) =>
    new URL(route.request().url()).origin === url
      ? route.continue()
      : route.abort(),
  );
  await admin.goto(url + "/wp-login.php");
  await admin.fill("#user_login", "store-editor");
  await admin.fill(
    "#user_pass",
    (await readFile(".data/commerce/editor-password", "utf8")).trim(),
  );
  await admin.click("#wp-submit");
  await admin.waitForURL("**/wp-admin/**");
  const settings = await admin.goto(url + "/wp-admin/options-general.php");
  assert.equal(settings.status(), 403);
  await admin.goto(url + "/wp-admin/");
  await admin.locator('#adminmenu > li > a[href^="post.php?post="]').click();
  await admin.waitForLoadState("load");
  const field = admin.frameLocator('iframe[name="editor-canvas"]').getByLabel("Hero tagline");
  await field.waitFor();
  await admin.keyboard.press("Escape");
  assert.equal(await field.inputValue(), defaults.tagline);
  const page = await browser.newPage({
    baseURL,
    viewport: { width: 1440, height: 900 },
    reducedMotion: "reduce",
    locale: "en-GB",
  });
  page.setDefaultTimeout(60000);
  const capture = async (name, tagline) => {
    await page.goto("/", { waitUntil: "networkidle" });
    assert.equal(
      await page.locator("main section").first().locator("p").innerText(),
      tagline,
    );
    await page.evaluate(async () => {
      await document.fonts.ready;
      await Promise.all(
        [...document.images].map((img) => {
          img.loading = "eager";
          return img.decode();
        }),
      );
    });
    const png = await page.screenshot({
      path: output + "/" + name + ".png",
      fullPage: true,
      animations: "disabled",
    });
    const baseline = await readFile(output + "/1440.png");
    assert.equal(png.equals(baseline), tagline === defaults.tagline);
    console.log(name);
  };
  const publish = async (value) => {
    await field.fill(value);
    await admin.evaluate(() => window.wp.data.dispatch("core/editor").savePost());
    assert.equal((await read()).home.tagline, value);
    assert.equal(await field.inputValue(), value);
  };
  const changed = "Discover the collection";
  try {
    await publish(changed);
    await capture("edited", changed);
    execFileSync(process.execPath, ["commerce/run.mjs", "seed"], {
      stdio: "inherit",
    });
    assert.deepEqual(await read(), {
      ...original,
      home: { ...home, tagline: changed },
    });
    setOffline(true);
    await capture("original-control", defaults.tagline);
  } finally {
    setOffline(false);
    await admin.reload();
    await admin.keyboard.press("Escape");
    if ((await field.inputValue()) === changed) await publish(defaults.tagline);
    assert.deepEqual(await read(), original);
    await capture("restored", defaults.tagline);
  }
}
