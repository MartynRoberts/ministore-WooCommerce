import { chromium } from "playwright";
import assert from "node:assert/strict";

const browser = await chromium.launch();
try {
  const page = await browser.newPage({baseURL:"https://ministore.local",ignoreHTTPSErrors:true});
  const events = [];
  await page.exposeFunction("recordEvent", (name,data) => events.push([name,data]));
  await page.addInitScript(() => { window.umami = {track:window.recordEvent}; });
  await page.route("**/*",route=>route.request().url().startsWith("https://ministore.local/") ? route.continue() : route.abort());
  for (const path of ["/","/products","/products?q=mascara","/help","/products/1"]) {
    const response = await page.goto(path,{timeout:90000});
    assert.equal(response.status(),200,path);
    assert.ok(await page.title());
  }
  await page.getByRole("button",{name:"Add to favourites",exact:true}).first().click();
  await page.getByRole("button",{name:"Remove from favourites",exact:true}).first().waitFor();
  const waitEvent = async name => {
    for(let i=0; i<100; i++) {
      if(events.some(([key])=>key===name)) return;
      await page.waitForTimeout(100);
    }
    throw Error("Missing "+name);
  };
  await waitEvent("favourite_add");
  await page.getByRole("button",{name:"Add to basket",exact:true}).first().click();
  await waitEvent("basket_add");
  await page.goto("/basket");
  await waitEvent("basket_view");
  await page.goto("/checkout");
  await page.locator("form").first().waitFor();
  await waitEvent("checkout_started");
  await page.addScriptTag({url:"/analytics-privacy.js"});
  const payload=await page.evaluate(()=>window.miniStoreBeforeSend("event",{
    url:"/orders/private-id?contact=private",title:"private",referrer:"https://example.test/private?private"
  }));
  assert.equal(payload.url,"/orders/confirmation");
  assert.doesNotMatch(JSON.stringify(payload),/private/);
  assert.equal(await page.evaluate(()=>window.miniStoreBeforeSend("event",{url:"/home-preview"})),false);
  console.log(events.map(([name])=>name));
  for (const name of ["product_view","favourite_add","basket_add","basket_view","checkout_started"]) {
    assert.equal(events.filter(([event])=>event===name).length,1,name);
  }
  assert.equal(events.find(([name])=>name==="product_view")[1].product_id,1);
  assert.doesNotMatch(JSON.stringify(events),/mascara|payment_confirmed|order_placed/);
} finally { await browser.close(); }
