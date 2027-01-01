import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { chromium } from "playwright";

const browser = await chromium.launch({ channel: "chrome" });
const errors = [];
const shop = ["WooCommerce", "Products", "Payments", "Analytics", "Marketing"];
const shot = (page, name, width = 165) => page.screenshot({
  path: ".data/stage1-" + name + ".png",
  animations: "disabled",
  clip: { x: 0, y: 0, width, height: page.viewportSize().height },
});

async function check(role) {
  const admin = role === "admin";
  const page = await browser.newPage({
    baseURL: "https://ministore.local", ignoreHTTPSErrors: true,
    viewport: { width: 1400, height: 1060 },
  });
  page.setDefaultTimeout(15000);
  page.on("pageerror", error => errors.push(error.message));
  page.on("response", response => {
    if (response.status() >= 500) errors.push(response.url());
  });
  await page.goto("/wp-login.php");
  await page.fill("#user_login", admin ? "admin" : "store-editor");
  await page.fill("#user_pass", readFileSync(".data/unified/" + role + "-password", "utf8").trim());
  await page.click("#wp-submit");
  await page.waitForURL("**/wp-admin/**");
  const dashboard = page.locator("#menu-dashboard > a");
  await dashboard.click();
  await page.waitForURL("**/index.php?page=sme-website");
  assert.equal(await page.locator('#menu-dashboard a[href*="sme-website"]').count(), 0);
  const menu = page.locator("#adminmenu");
  const labels = await menu.locator(":scope > li:not(#collapse-menu)").evaluateAll(rows =>
    rows.map(row => row.querySelector(".wp-menu-name")?.firstChild.textContent.trim() ?? "|"));
  assert.deepEqual(labels, [
    "Dashboard", "|", "Home", "Pages", "Posts", "Comments", "|", "FAQs", "|",
    "Media", "|", "Business details", "|", ...(admin ? shop : ["Products"]), "|",
    ...(admin ? ["Appearance", "Plugins", "Users", "Tools", "Settings"] : ["Profile", "Tools"]),
  ]);
  const collapse = page.locator("#collapse-button");
  assert.ok((await collapse.boundingBox()).y > 990);
  await shot(page, role);
  await dashboard.focus();
  const home = menu.getByRole("link", { name: "Home", exact: true });
  const editURL = await page.getByRole("link", { name: "Edit homepage" }).getAttribute("href");
  assert.match(editURL, /\/wp-admin\/post\.php\?post=\d+&action=edit$/);
  assert.equal(await home.evaluate(a => a.href), editURL);
  for (let i = 0; i < 8 && !(await home.evaluate(a => a === document.activeElement)); i++) {
    await page.keyboard.press("Tab");
  }
  assert.ok(await home.evaluate(a => a === document.activeElement));
  await page.keyboard.press("Enter");
  await page.waitForURL(editURL);
  await page.frameLocator('iframe[name="editor-canvas"]').getByLabel("Hero tagline").waitFor();
  await page.waitForLoadState("load");
  await shot(page, role + "-home", 520);
  for (const name of admin ? shop : ["Products"]) {
    await page.goto("/wp-admin/");
    const link = menu.locator("li.menu-top > a").filter({ hasText: name });
    const target = await link.getAttribute("href");
    if (!admin) assert.equal(target, "admin.php?page=product-reviews");
    await link.click();
    await page.waitForLoadState("load");
    // Unfinished WooCommerce onboarding takes over the entire screen.
    if (name === "WooCommerce" && page.url().includes("setup-wizard")) {
      await page.locator(".woocommerce-layout").waitFor();
      continue;
    }
    const active = menu.locator("li.menu-top.current > a, li.wp-has-current-submenu > a");
    assert.ok((await active.innerText()).includes(name === "Payments" ? "WooCommerce" : name));
    assert.equal(await page.locator("#error-page").count(), 0);
    await shot(page, role + "-" + name, 350);
  }
  if (!admin) {
    const products = await page.request.get("/wp-admin/edit.php?post_type=product");
    assert.equal(products.status(), 403);
  } else {
    await page.goto("/wp-admin/");
    await collapse.click();
    try {
      await page.locator("body.folded").waitFor();
      await shot(page, "folded", 135);
      assert.ok((await menu.boundingBox()).width < 50);
    } finally {
      await collapse.click();
    }
    await page.setViewportSize({ width: 1300, height: 490 });
    await page.goto("/wp-admin/");
    await shot(page, "short");
    await page.mouse.move(90, 350);
    await page.mouse.wheel(0, 900);
    await page.waitForFunction(() =>
      document.querySelector("#collapse-button").getBoundingClientRect().bottom <= innerHeight);
    await collapse.focus();
    await shot(page, "short-bottom");
    const box = await collapse.boundingBox();
    assert.ok(box.y > 0 && box.y + box.height <= 490);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto("/wp-admin/");
    await page.click("#wp-admin-bar-menu-toggle a");
    await home.waitFor();
    await shot(page, "mobile", 390);
    await home.click();
    await page.waitForURL(editURL);
  }
  await page.close();
  console.log(role, "sidebar checks passed");
}
try {
  for (const role of ["admin", "editor"]) await check(role);
  assert.deepEqual(errors, []);
} finally {
  await browser.close();
}
