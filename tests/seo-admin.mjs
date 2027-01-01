import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { execFileSync } from "node:child_process";
import { chromium } from "playwright";

const wp = (...args) => execFileSync("docker", ["exec", "ministore-unified-cli-1", "wp", ...args], {encoding:"utf8"}).trim();
const baseURL = "https://ministore.local";
const browser = await chromium.launch({channel:"chrome"});
const errors = [];
const screen = "/wp-admin/admin.php?page=ministore-seo";
const option = "ministore_seo_v1";

async function login(role) {
  const page = await browser.newPage({ baseURL, ignoreHTTPSErrors: true, viewport: {width: 1440, height: 990} });
  page.on("pageerror", e => errors.push(e.message));
  page.on("console", m => { if (m.type() === "error") errors.push([m.text(),m.location().url.split("?")[0]]); });
  await page.goto("/wp-login.php");
  await page.fill("#user_login", role === "admin" ? "admin" : "store-editor");
  await page.fill("#user_pass", readFileSync(".data/unified/" + role + "-password", "utf8").trim());
  await page.click("#wp-submit");
  await page.waitForURL("**/wp-admin/**");
  return page;
}

try {
  const editor = await login("editor");
  assert.equal((await editor.request.get(screen)).status(), 403);
  assert.equal(await editor.locator('a[href*="ministore-seo"]').count(), 0);
  const page = await login("admin");
  const snapshot = async name => page.screenshot({path: ".data/stage3/" + name + ".png", fullPage:true});
  const seo = async () => (await page.request.get("/wp-json/ministore/v1/seo")).json();
  const original = await seo();
  await page.locator('#toplevel_page_sme-business').hover();
  await page.locator('#toplevel_page_sme-business a[href*="ministore-seo"]').click();
  for (const section of ["overview", "general", "shop", "help"]) {
    await page.goto(screen + "&section=" + section);
    await page.getByRole("heading", {name:"Storefront SEO"}).waitFor();
    await snapshot(section);
    await page.addScriptTag({path:"node_modules/axe-core/axe.min.js"});
    const violations = await page.evaluate(async () => (await window.axe.run(document.querySelector("#wpbody-content .wrap"), {
      runOnly: {type:"tag", values:["wcag2a","wcag2aa","wcag21aa"]},
    })).violations.map(v => [v.id,v.nodes[0].target]));
    assert.deepEqual(violations, []);
  }
  console.log("SEO screens, accessibility and editor restrictions passed");
  await page.goto(screen + "&section=general");
  await page.setViewportSize({width:390,height:840});
  await snapshot("mobile");
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
  await page.setViewportSize({width:1440,height:990});
  await page.click("#mini-image-choose");
  await page.locator(".media-modal:visible").getByText("Media Library", {exact:true}).click();
  await page.locator(".media-modal:visible .attachment").first().click();
  await page.locator(".media-modal:visible .media-button-select").click();
  assert.ok(Number(await page.inputValue("#mini-image")) > 0);
  await page.locator(".mini-clear").first().click();
  assert.equal(await page.inputValue("#mini-image"), "");
  const save = async () => {
    await page.click("#submit");
    await page.getByText("Settings saved.", {exact:true}).waitFor();
  };
  // Only run temporary saves on a fresh, unconfigured local fixture.
  if (wp("option","list","--search=" + option,"--field=option_name") === "") {
    const marker = "Stage three test";
    try {
      await page.fill("#mini-site", marker);
      await page.fill("#mini-categoryTemplate", "%category_name% %separator% %site_name%");
      await save();
      assert.equal((await seo()).global.site, marker);
      assert.match(await (await page.request.get("/")).text(), /<title>Stage three test/);
      await page.fill("#mini-site", "");
      await page.fill("#mini-categoryTemplate", "");
      await save();
      assert.deepEqual(await seo(), original);
      console.log("Saved, rendered and cleared defaults");
    } finally {
      const data = await seo();
      if (data.global.site === marker || JSON.stringify(data) === JSON.stringify(original)) {
        if (wp("option","list","--search=" + option,"--field=option_name") === option) wp("option","delete",option);
      }
      assert.deepEqual(await seo(), original);
    }
  }
  const product = (await (await page.request.get("/wp-json/wc/store/v1/products?catalog_visibility=visible&per_page=1")).json())[0];
  for (const [name, path] of [
    ["product","post.php?action=edit&post=" + product.id],
    ["category","term.php?taxonomy=product_cat&post_type=product&tag_ID=" + product.categories[0].id],
  ]) {
    await page.goto("/wp-admin/" + path);
    await page.locator("#mini-title").scrollIntoViewIfNeeded();
    await page.locator("#mini-title").fill("Temporary title");
    await page.screenshot({path: ".data/stage3/" + name + ".png"});
  }
  for (const [message, source] of errors) {
    // Classic Woo editing loads core TinyMCE, which still registers unload in Chrome.
    assert.equal(source, baseURL + "/wp-includes/js/tinymce/tinymce.min.js");
    assert.equal(message, "Permissions policy violation: unload is not allowed in this document.");
  }
  console.log("Existing TinyMCE unload reports:", errors.length);
} finally { await browser.close(); }
