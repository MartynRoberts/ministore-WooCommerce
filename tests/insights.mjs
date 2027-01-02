import {chromium} from "playwright";
import {readFileSync,mkdirSync} from "node:fs";
import assert from "node:assert/strict";
import {createRequire} from "node:module";

const baseURL = "https://ministore.local";
const path = "/wp-admin/admin.php?page=website-insights&tab=";
const dir = ".data/insights-screens";
mkdirSync(dir,{recursive:true});
const browser = await chromium.launch();
const page = await browser.newPage({baseURL,ignoreHTTPSErrors:true,viewport:{width:1440,height:1000}});
const errors = [];
page.on("pageerror",e=>errors.push(e.message));
page.on("console",m=>{ if(m.type()==="error") errors.push(m.text().slice(0,140)); });
await page.route("**/*",route=>route.request().url().startsWith(baseURL) ? route.continue() : route.fulfill({status:204}));
async function login(user) {
  await page.goto("/wp-login.php");
  await page.fill("#user_login",user==="editor"?"store-editor":user);
  await page.fill("#user_pass",readFileSync(".data/unified/"+user+"-password","utf8").trim());
  await Promise.all([page.waitForNavigation(),page.click("#wp-submit")]);
}
async function capture(name) {
  await page.screenshot({path:dir+"/"+name+".png",fullPage:true});
  const info = await page.evaluate(()=>[document.title,document.documentElement.scrollWidth-innerWidth,document.querySelector(".wi [role=status]")?.textContent]);
  console.log(name,...info);
  assert.equal(info[1],0);
  assert.ok(!/Fatal error|Warning:|critical error/i.test(await page.innerText("body")));
}
try {
  await login("admin");
  for (const tab of ["overview","dashboard","visitors","traffic","pages","ecommerce","products","journey","search","reports","settings"]) {
    await page.goto(tab==="dashboard"?"/wp-admin/index.php?page=sme-website":path+tab);
    await capture(tab);
    if(tab==="dashboard") {
      assert.ok(await page.locator(".sme-performance").count());
      continue;
    }
    assert.equal(await page.locator(".wi .sme-nav [aria-current]").innerText(),({overview:"Overview",visitors:"Visitors",traffic:"Traffic sources",pages:"Pages",ecommerce:"Ecommerce",products:"Products",journey:"Customer journey",search:"Search performance",reports:"Reports",settings:"Settings"})[tab]);
    if(tab==="products") {
      await page.fill("#mi-filter","outofstock");
      assert.ok(await page.locator("#mi-pages").isVisible());
      await page.fill("#mi-filter","");
      await page.getByRole("button",{name:"Next",exact:true}).click();
      assert.match(await page.innerText("#mi-pages"),/Page 2/);
    }
    if(tab==="overview") {
      const menu=await page.locator("#adminmenu>li").evaluateAll(nodes=>nodes.slice(0,7).map(n=>n.querySelector(".wp-menu-name")?.textContent.trim() || "-"));
      assert.deepEqual(menu.slice(0,6),["Dashboard","Website Insights","-","Home","Pages","Posts"]);
      assert.match(menu[6],/^Comments/);
      const slider=page.locator(".sme-plot input").first();
      await slider.hover();
      await slider.press("ArrowLeft");
      assert.ok(await slider.getAttribute("aria-valuetext"));
      await page.locator(".wi-chart summary").first().click();
      assert.ok(await page.locator(".wi-chart table").first().isVisible());
      const result=await page.request.get(await page.locator(".wi-export").getAttribute("href"));
      assert.match(await result.text(),/Metric,Current,Previous/);
    }
    await page.addScriptTag({path:createRequire(import.meta.url).resolve("axe-core/axe.min.js")});
    const issues=await page.evaluate(async()=> (await window.axe.run(".wi",{runOnly:{type:"tag",values:["wcag2a","wcag2aa","wcag21aa"]}})).violations.map(v=>[v.id,v.nodes[0].target]));
    assert.deepEqual(issues,[]);
  }
  await page.goto(path+"ecommerce&range=custom&from=2025-01-01&to=2025-01-31&group=week");
  assert.match(await page.innerText(".wi-meta"),/2025-01-01/);
  assert.match(await page.innerText(".wi-chart"),/week starting/);
  for (const width of [320,375,768,1024,1440,1920]) {
    await page.setViewportSize({width,height:900});
    await page.goto(path+"overview&range=28&compare=year");
    await capture("overview-"+width);
    if(width===320 || width===375) {
      await page.goto(path+"products");
      await capture("products-"+width);
    }
  }
  await page.goto(path+"products");
  await capture("products-wide");
  if (process.argv.includes("--scenarios")) {
    for (const [name,provider,scenario] of [["empty","demo","empty"],["failure","demo","failure"],["disconnected","off","normal"],["restored","demo","normal"]]) {
      await page.goto(path+"settings");
      await page.selectOption('[name=provider]',provider);
      await page.selectOption('[name=scenario]',scenario);
      await Promise.all([page.waitForNavigation(),page.getByRole("button",{name:"Save and test"}).click()]);
      assert.equal(await page.inputValue('[name=provider]'),provider);
      await page.goto(path+"visitors");
      await capture(name);
    }
  }
  assert.deepEqual(errors,[]);
  await page.context().clearCookies();
  await login("editor");
  const restricted=await page.goto(path+"ecommerce");
  assert.equal(restricted.status(),403);
  assert.deepEqual(errors,["Failed to load resource: the server responded with a status of 403 ()"]);
} finally {await browser.close();}
