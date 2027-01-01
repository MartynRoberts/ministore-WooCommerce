import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { execFileSync } from "node:child_process";
import { chromium } from "playwright";

const wp = (...args) => execFileSync("docker", [
  "exec", "ministore-unified-cli-1", "wp", ...args,
], { encoding: "utf8" }).trim();
const id = Number(wp("option", "get", "ministore_home_page"));
assert.ok(id > 0);
const original = wp("post", "get", String(id), "--field=post_content");
const revisions = JSON.parse(wp("post", "list", "--post_type=revision",
  "--post_parent=" + id, "--fields=ID,post_name,post_content", "--format=json"));
const revision = revisions.find(r => !r.post_name.includes("autosave") && r.post_content === original);
assert.ok(revision, "Save a revision of the current homepage before testing");
const browser = await chromium.launch({ channel: "chrome" });
const options = {
  baseURL: "https://ministore.local", ignoreHTTPSErrors: true,
  viewport: { width: 1500, height: 980 },
};
const page = await browser.newPage(options);
const visitor = await browser.newPage(options);
const errors = [];
page.on("pageerror", error => errors.push(error.message));
page.on("console", message => {
  if (message.type() === "error") errors.push(message.text());
});
page.setDefaultTimeout(45000);
const read = async () => (await visitor.request.get("/wp-json/ministore/v1/content")).json();
const before = await read();
const marker = "Gutenberg temporary preview";
let publishing = false;
try {
  await page.goto("/wp-login.php");
  await page.fill("#user_login", "store-editor");
  await page.fill("#user_pass", readFileSync(".data/unified/editor-password", "utf8").trim());
  await page.click("#wp-submit");
  await page.waitForURL("**/wp-admin/**");
  await page.click("#menu-dashboard > a");
  await page.getByRole("link", { name: "Edit homepage" }).click();
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const tag = canvas.getByLabel("Hero tagline");
  await tag.waitFor();
  await page.keyboard.press("Escape");
  assert.equal(await tag.inputValue(), before.home.tagline);
  const attributes = () => page.evaluate(() => window.wp.data.select("core/block-editor")
    .getBlocks().map(b => b.attributes));
  const initial = await attributes();
  assert.equal(initial.length, 4);
  assert.ok(await page.evaluate(() => {
    const store = window.wp.data.select("core/block-editor");
    return store.getSettings().templateLock === "all" &&
      !store.canInsertBlockType("core/paragraph") &&
      store.getBlocks().every(b => b.isValid && !store.canRemoveBlock(b.clientId) && !store.canMoveBlock(b.clientId));
  }));
  const shot = async (name, selector) => {
    await canvas.locator(selector).evaluate(el => el.scrollIntoView({ block: "center" }));
    await page.waitForTimeout(800);
    await page.screenshot({ path: ".data/stage2/" + name + ".png" });
  };
  await tag.click();
  await shot("hero", ".mini-hero");
  await canvas.locator(".mini-hero .mini-replace").click();
  await page.locator(".media-modal:visible").getByText("Media Library", { exact: true }).click();
  await page.locator('.media-modal:visible .attachment:not([data-id="' + initial[0].hero + '"])').first().click();
  await page.locator(".media-modal:visible .media-button-select").click();
  assert.notEqual((await attributes())[0].hero, initial[0].hero);
  console.log("Layout and Media Library passed");
  for (const [field, heading, index, singular] of [
    ["categories", "Popular categories", 1, "category"],
    ["products", "Featured products", 3, "product"],
  ]) {
    await canvas.getByLabel(heading + " heading").click();
    await shot(field, ".wp-block-ministore-" + (index === 1 ? "categories" : "featured"));
    const rows = page.locator(".mini-row");
    const first = await rows.first().locator("span").first().innerText();
    await rows.first().getByRole("button", { name: /later$/ }).click();
    assert.equal((await attributes())[index][field][1], initial[index][field][0]);
    await rows.nth(1).getByRole("button", { name: /^Remove/ }).click();
    const combo = page.getByRole("combobox", { name: "Add " + singular });
    await combo.fill(first);
    await page.getByRole("option", { name: first, exact: true }).click();
    assert.equal((await attributes())[index][field].at(-1), initial[index][field][0]);
    console.log(field, "search and ordering passed");
  }
  await canvas.getByLabel("Tile 2 title").click();
  await shot("tiles", ".mini-grid");
  await canvas.getByLabel("Tile 2 title").fill("Temporary promotion");
  await page.getByRole("button", { name: "Move Temporary promotion earlier" }).click();
  assert.equal((await attributes())[2].tiles[0].title, "Temporary promotion");
  await tag.fill(marker);
  await tag.blur();
  await page.evaluate(() => window.wp.data.dispatch("core/editor").undo());
  assert.equal(await tag.inputValue(), before.home.tagline);
  await page.evaluate(() => window.wp.data.dispatch("core/editor").redo());
  assert.equal(await tag.inputValue(), marker);
  await page.getByRole("button", { name: "View", exact: true }).click();
  const popup = page.waitForEvent("popup");
  await page.getByText("Preview", { exact: true }).click();
  const preview = await popup;
  await preview.waitForURL("**/home-preview");
  await preview.getByText(marker, { exact: true }).waitFor();
  await preview.getByText("Temporary promotion", { exact: true }).waitFor();
  assert.match((await preview.reload()).headers()["cache-control"], /no-store/);
  assert.match(await preview.locator('meta[name="robots"]').getAttribute("content"), /noindex/);
  assert.equal((await visitor.request.get("/home-preview")).status(), 404);
  assert.ok([401, 403].includes((await visitor.request.post("/wp-json/ministore/v1/home-preview")).status()));
  assert.deepEqual(await read(), before);
  console.log("Preview and draft isolation passed");
  publishing = true;
  await page.evaluate(() => window.wp.data.dispatch("core/editor").savePost());
  assert.equal((await read()).home.tagline, marker);
  await visitor.goto("/");
  await visitor.getByText(marker, { exact: true }).waitFor();
  wp("eval-file", "/ministore-cli/home.php");
  assert.equal((await read()).home.tagline, marker);
  assert.deepEqual(errors, []);
  console.log("Publishing and repeat migration passed");
} finally {
  try {
    if (publishing && wp("post", "get", String(id), "--field=post_content").includes(marker)) {
      wp("eval", "echo wp_restore_post_revision(" + Number(revision.ID) + ");");
      assert.equal(wp("post", "get", String(id), "--field=post_content"), original);
      assert.deepEqual(await read(), before);
      console.log("Original revision restored");
    }
  } finally {
    await browser.close();
  }
}
