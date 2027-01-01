import assert from "node:assert/strict";
import { chromium, request } from "playwright";
import { JSDOM } from "jsdom";

const baseURL = "https://ministore.local";
const options = { baseURL, ignoreHTTPSErrors: true };
const http = await request.newContext(options);
const browser = await chromium.launch({channel:"chrome"});
try {
  const get = async path => {
    const response = await http.get(path);
    assert.ok(response.ok(), path + " " + response.status());
    return response;
  };
  assert.match(await (await get("/robots.txt")).text(), /Disallow: \/\s*$/);
  assert.doesNotMatch(await (await get("/sitemap.xml")).text(), /<loc>/);
  const read = async (path, canonical, product) => {
    const response = await http.get(path, {headers: {"User-Agent":"Twitterbot/1.0"}});
    assert.ok(response.status() < 500);
    const document = new JSDOM(await response.text()).window.document;
    const one = selector => {
      const found = document.querySelectorAll(selector);
      assert.equal(found.length, 1, path + " " + selector + " " + found.length);
      return found[0];
    };
    const robots = [...document.querySelectorAll('meta[name="robots"]')].map(m => m.content);
    assert.ok(robots.length && robots.every(r => r.includes("noindex")), path + " " + robots);
    assert.equal(robots.length, 1, path);
    console.log(path, response.status(), document.title, robots.join("/"));
    if (!canonical) {
      assert.equal(document.querySelectorAll('script[type="application/ld+json"]').length, 0);
      return;
    }
    one("title");
    assert.equal(one('link[rel="canonical"]').href, baseURL + canonical);
    assert.equal(new URL(one('meta[property="og:url"]').content).href, baseURL + canonical);
    for (const selector of ['name="description"', 'property="og:title"', 'property="og:description"', 'name="twitter:title"', 'name="twitter:description"']) {
      assert.ok(one("meta[" + selector + "]").content);
    }
    for (const selector of ['property="og:image"','name="twitter:image"']) {
      assert.ok(one("meta[" + selector + "]").content.startsWith(baseURL + "/"));
    }
    if (path.includes("q=") || path.includes("sort=") || path.includes("favs=")) return;
    const graph = JSON.parse(one('script[type="application/ld+json"]').textContent)["@graph"];
    const node = type => graph.find(n => n["@type"] === type);
    assert.equal(node("WebSite").publisher["@id"], node("OnlineStore")["@id"]);
    assert.ok(!node("LocalBusiness"));
    assert.equal(new Set(graph.map(n => n["@id"])).size, graph.length);
    if (path !== "/") assert.equal(node("BreadcrumbList").itemListElement.at(-1).item, baseURL + canonical);
    if (!product) return;
    const mini = product.extensions.ministore;
    const item = node("Product") || node("ProductGroup");
    assert.equal(graph.filter(n => ["Product","ProductGroup"].includes(n["@type"])).length, 1);
    assert.equal(item.url, baseURL + canonical);
    assert.equal(item.review?.length ?? 0, product.review_count);
    assert.equal(item.aggregateRating?.reviewCount ?? 0, product.review_count);
    assert.equal(node("BreadcrumbList").itemListElement[2].item, baseURL + "/products?category=" + product.categories[0].slug);
    document.querySelectorAll("script").forEach(script => script.remove());
    assert.ok(document.body.textContent.includes("£" + (Number(product.prices.price)/100).toFixed(2)));
    const check = (offer, amount, stock) => {
      assert.equal(offer.priceCurrency, product.prices.currency_code);
      assert.equal(offer.price, (Number(amount)/100).toFixed(2));
      assert.equal(offer.availability, "https://schema.org/" + (stock ? "InStock" : "OutOfStock"));
      assert.equal(offer.shippingDetails, undefined);
    };
    if (mini.sizes.length) {
      assert.equal(item.hasVariant.length, mini.sizes.length);
      for (const size of mini.sizes) check(item.hasVariant.find(v => v.size === size.label).offers, size.price, size.stock);
    } else check(item.offers, product.prices.price, mini.stock);
  };
  for (const path of ["/","/products","/products?category=beauty","/products?page=2","/products?q=lip","/products?favs=true","/help"]) await read(path,path);
  await read("/products?sort=low-high&utm_source=test","/products?sort=low-high");
  for (const path of ["/basket","/checkout","/orders","/orders/missing","/favourites","/admin","/products/9999999","/missing-route","/home-preview"]) await read(path);
  const products = [];
  for (let page = 1; ; page++) {
    const response = await get("/wp-json/wc/store/v1/products?catalog_visibility=visible&per_page=100&page=" + page + "&orderby=id&order=asc");
    products.push(...await response.json());
    if (products.length >= Number(response.headers()["x-wp-total"])) break;
  }
  const examples = { simple:p=>p.type==="simple", variable:p=>p.type==="variable", sale:p=>p.on_sale,
    unavailable:p=>!p.is_in_stock, reviews:p=>p.review_count, unrated:p=>!p.review_count };
  const seen = new Set();
  for (const [name,predicate] of Object.entries(examples)) {
    const product = products.find(predicate);
    if (!product) { console.log("No live example",name); continue; }
    const path = "/products/" + product.extensions.ministore.source;
    console.log(name, path);
    if (!seen.has(path)) await read(path + "?utm_source=demo", path, product);
    seen.add(path);
  }
  const page = await browser.newPage(options);
  const variable = products.find(examples.variable);
  const size = variable.extensions.ministore.sizes.find(s => s.stock);
  await page.goto("/products/" + variable.extensions.ministore.source + "?size=" + size.label);
  const button = page.getByRole("button",{ name:size.label, exact:true });
  await button.waitFor();
  assert.equal(await button.getAttribute("aria-pressed"), "true");
  await page.addScriptTag({path:"node_modules/axe-core/axe.min.js"});
  const report = await page.evaluate(async () => ({
    violations: (await window.axe.run(document.querySelector("main"), {
      runOnly:{type:"tag",values:["wcag2a","wcag2aa","wcag21aa"]},
    })).violations.map(v=>[v.id,v.nodes[0].target]),
    timing: performance.getEntriesByType("navigation")[0].responseStart,
  }));
  console.log("Product accessibility and local TTFB (ms)",report);
  assert.deepEqual(report.violations, []);
} finally {
  await browser.close();
  await http.dispose();
}
